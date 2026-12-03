<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * B-2 incremental migration: member accounts and nullable order-member linkage.
 * Safe to run repeatedly; preserves all existing food items, admins, and orders.
 */
function tb_b2_migrate(PDO $pdo, string $database): array
{
    $pdo->exec('USE `' . tb_database_name($database) . '`');
    $status = [];

    $sql = file_get_contents(__DIR__ . '/b2.sql');
    if ($sql === false) throw new RuntimeException('Cannot read B-2 migration SQL.');
    foreach (preg_split('/^-- statement\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec(trim($statement));
    }
    $status['members'] = 'READY';

    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?');
    $q->execute([$database, 'orders', 'member_id']);
    if ((int)$q->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN member_id INT UNSIGNED NULL AFTER id');
        $status['orders.member_id'] = 'ADDED';
    } else {
        $status['orders.member_id'] = 'EXISTS';
    }

    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?');
    $q->execute([$database, 'orders', 'idx_orders_member']);
    if ((int)$q->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE orders ADD KEY idx_orders_member (member_id, created_at, id)');
        $status['orders.idx_orders_member'] = 'ADDED';
    } else {
        $status['orders.idx_orders_member'] = 'EXISTS';
    }

    $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = ? AND table_name = ? AND constraint_name = 'fk_orders_member'");
    $q->execute([$database, 'orders']);
    if ((int)$q->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE orders ADD CONSTRAINT fk_orders_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE SET NULL');
        $status['orders.fk_orders_member'] = 'ADDED';
    } else {
        $status['orders.fk_orders_member'] = 'EXISTS';
    }

    $status['b2'] = 'READY';
    return $status;
}
