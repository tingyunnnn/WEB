<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * B-5.3 incremental migration (P18-P21):
 * - orders.is_preorder (0 = same-day, 1 = advance member preorder)
 * - orders.order_status ('placed', 'completed', 'cancelled')
 * - orders.points_credited (1 = already credited or historical/guest, 0 = preorder pending pickup completion)
 * - orders.cancelled_at, orders.completed_at, orders.points_credited_at
 * - idx_orders_status_pickup index & CHECK constraints
 *
 * Safe to run repeatedly; preserves all historical orders, amounts, discounts, and points balances.
 */
function tb_b5_migrate(PDO $pdo, string $database, ?string $appUser = null): array
{
    $db = tb_database_name($database);
    $pdo->exec('USE `' . $db . '`');
    $status = [];

    $columns = [
        'is_preorder' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER pickup_time',
        'order_status' => "VARCHAR(20) NOT NULL DEFAULT 'placed' AFTER is_preorder",
        'points_credited' => 'TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER points_earned',
        'cancelled_at' => 'DATETIME NULL DEFAULT NULL AFTER created_at',
        'completed_at' => 'DATETIME NULL DEFAULT NULL AFTER cancelled_at',
        'points_credited_at' => 'DATETIME NULL DEFAULT NULL AFTER completed_at',
    ];

    $colQuery = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?'
    );
    foreach ($columns as $col => $def) {
        $colQuery->execute([$db, 'orders', $col]);
        if ((int)$colQuery->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `orders` ADD COLUMN `$col` $def");
            $status["orders.$col"] = 'ADDED';
        } else {
            $status["orders.$col"] = 'EXISTS';
        }
    }

    $checks = [
        'chk_order_preorder' => 'CHECK (is_preorder IN (0, 1))',
        'chk_order_status' => "CHECK (order_status COLLATE utf8mb4_0900_as_cs IN ('placed', 'completed', 'cancelled'))",
        'chk_order_points_credited' => 'CHECK (points_credited IN (0, 1))',
    ];
    $chkQuery = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = ? AND table_name = ? AND constraint_name = ?'
    );
    foreach ($checks as $name => $expr) {
        if ($name === 'chk_order_status') {
            $chkQuery->execute([$db, 'orders', 'chk_order_status_p46']);
            if ((int)$chkQuery->fetchColumn() > 0) {
                $status['orders.chk_order_status'] = 'SUPERSEDED';
                continue;
            }
        }
        $chkQuery->execute([$db, 'orders', $name]);
        if ((int)$chkQuery->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `orders` ADD CONSTRAINT `$name` $expr");
            $status["orders.$name"] = 'ADDED';
        } else {
            $status["orders.$name"] = 'EXISTS';
        }
    }

    $idxQuery = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?'
    );
    $idxQuery->execute([$db, 'orders', 'idx_orders_status_pickup']);
    if ((int)$idxQuery->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE `orders` ADD KEY idx_orders_status_pickup (order_status, pickup_time)');
        $status['orders.idx_orders_status_pickup'] = 'ADDED';
    } else {
        $status['orders.idx_orders_status_pickup'] = 'EXISTS';
    }

    if ($appUser !== null && trim($appUser) !== '') {
        $user = tb_account_name($appUser);
        $uQuery = $pdo->prepare("SELECT COUNT(*) FROM mysql.user WHERE user = ? AND host = 'localhost'");
        $uQuery->execute([$user]);
        if ((int)$uQuery->fetchColumn() === 1) {
            $pdo->exec("GRANT UPDATE (order_status, cancelled_at, completed_at, points_credited, points_credited_at) ON `$db`.orders TO '$user'@'localhost'");
            $status['orders.app_update_grant'] = 'GRANTED';
        }
    }

    // P26: Upgrade placeholder drink images only (never overwrites admin-uploaded custom images or other columns).
    $drinkUpdates = [
        ['Black Tea', 'assets/images/black-tea.png', 'A cup of black tea.', 'food_items.black_tea_image'],
        ['Fresh Milk Tea', 'assets/images/fresh-milk-tea.png', 'A cup of fresh milk tea.', 'food_items.fresh_milk_tea_image'],
    ];
    $drinkStmt = $pdo->prepare(
        "UPDATE `food_items`
         SET image_path = ?, image_alt = ?
         WHERE category = 'drinks' AND name = ? AND image_path = 'assets/images/icon.png'"
    );
    foreach ($drinkUpdates as [$drinkName, $imgPath, $imgAlt, $statusKey]) {
        $drinkStmt->execute([$imgPath, $imgAlt, $drinkName]);
        $status[$statusKey] = $drinkStmt->rowCount() > 0 ? 'UPDATED' : 'UNCHANGED';
    }

    $status['b5'] = 'READY';
    return $status;
}
