<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * B-3 incremental migration:
 * - member_points_accounts & member_points_ledger
 * - orders B-3 discount/points snapshot & idempotency columns
 * - food_items optional limited-time promo_tag
 * Safe to run repeatedly; preserves all historical orders, legacy discounts, admins, members, and food items.
 */
function tb_b3_migrate(PDO $pdo, string $database): array
{
    $pdo->exec('USE `' . tb_database_name($database) . '`');
    $status = [];

    $sql = file_get_contents(__DIR__ . '/b3.sql');
    if ($sql === false) throw new RuntimeException('Cannot read B-3 migration SQL.');
    foreach (preg_split('/^-- statement\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec(trim($statement));
    }
    $status['member_points_accounts'] = 'READY';
    $status['member_points_ledger'] = 'READY';

    $columns = [
        'orders' => [
            'eligible_subtotal' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
            'member_discount_amount' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
            'points_discount_amount' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
            'points_spent' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'points_earned' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'request_token' => 'VARCHAR(64) NULL',
            'request_hash' => 'CHAR(64) NULL',
        ],
        'food_items' => [
            'promo_tag' => 'VARCHAR(50) NULL DEFAULT NULL',
        ],
    ];

    $colQuery = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?');
    foreach ($columns as $table => $fields) {
        foreach ($fields as $col => $def) {
            $colQuery->execute([$database, $table, $col]);
            if ((int)$colQuery->fetchColumn() === 0) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
                $status["$table.$col"] = 'ADDED';
            } else {
                $status["$table.$col"] = 'EXISTS';
            }
        }
    }

    $idxQuery = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?');
    $idxQuery->execute([$database, 'orders', 'uq_orders_request_token']);
    if ((int)$idxQuery->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE orders ADD UNIQUE KEY uq_orders_request_token (request_token)');
        $status['orders.uq_orders_request_token'] = 'ADDED';
    } else {
        $status['orders.uq_orders_request_token'] = 'EXISTS';
    }

    $status['b3'] = 'READY';
    return $status;
}
