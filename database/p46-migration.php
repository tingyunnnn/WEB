<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** Per-table atomic DDL. Safe to resume if a previous migration stopped between tables. */
function tb_p46_migrate(PDO $pdo, string $database, ?string $appUser = null): array
{
    $db = tb_database_name($database);
    $pdo->exec("USE `$db`");
    $checks = $pdo->prepare("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_TYPE = 'CHECK'");
    $checks->execute([$db, 'orders']);
    $orders = $checks->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('chk_order_status_p46', $orders, true)) {
        $pdo->exec("ALTER TABLE orders
            DROP CHECK chk_order_status,
            ADD COLUMN no_show_at DATETIME NULL DEFAULT NULL AFTER completed_at,
            ADD CONSTRAINT chk_order_status_p46 CHECK (order_status COLLATE utf8mb4_0900_as_cs
                IN ('placed', 'completed', 'cancelled', 'no_show'))");
    }

    $checks->execute([$db, 'member_points_ledger']);
    $ledger = $checks->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('chk_points_delta_p46', $ledger, true)) {
        $pdo->exec("ALTER TABLE member_points_ledger
            DROP CHECK chk_points_event_type, DROP CHECK chk_points_delta_nonzero,
            ADD COLUMN unrecovered_points INT UNSIGNED NOT NULL DEFAULT 0 AFTER event_type,
            ADD CONSTRAINT chk_points_event_type_p46 CHECK (event_type COLLATE utf8mb4_0900_as_cs
                IN ('earn', 'redeem', 'reversal', 'clawback')),
            ADD CONSTRAINT chk_points_delta_p46 CHECK (
                (event_type = 'clawback' AND points_delta <= 0 AND (points_delta < 0 OR unrecovered_points > 0))
                OR (event_type <> 'clawback' AND points_delta <> 0 AND unrecovered_points = 0)
            )");
    }

    if ($appUser !== null && trim($appUser) !== '') {
        $user = tb_account_name($appUser);
        $account = $pdo->prepare("SELECT COUNT(*) FROM mysql.user WHERE user = ? AND host = 'localhost'");
        $account->execute([$user]);
        if ((int)$account->fetchColumn() === 1) {
            $pdo->exec("GRANT UPDATE (no_show_at) ON `$db`.orders TO '$user'@'localhost'");
        }
    }
    return ['p46' => 'READY'];
}
