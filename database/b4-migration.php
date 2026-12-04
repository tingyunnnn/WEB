<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * B-4 incremental migration:
 * - feedback table (guest & member feedback with read/unread tracking and idempotency token)
 * Safe to run repeatedly; preserves all existing food items, admins, members, points, and orders.
 */
function tb_b4_migrate(PDO $pdo, string $database): array
{
    $pdo->exec('USE `' . tb_database_name($database) . '`');
    $status = [];

    $sql = file_get_contents(__DIR__ . '/b4.sql');
    if ($sql === false) throw new RuntimeException('Cannot read B-4 migration SQL.');
    foreach (preg_split('/^-- statement\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec(trim($statement));
    }
    $status['feedback'] = 'READY';
    $status['b4'] = 'READY';
    return $status;
}
