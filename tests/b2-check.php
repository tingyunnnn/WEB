<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/database/tools.php';

$input = json_decode((string)stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$root = tb_admin_connection($input);
$suffix = bin2hex(random_bytes(4));
$legacyDb = 'tbb2mig' . $suffix;

function assert_true(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo "PASS $label\n";
}

try {
    // 1. Create a B-1 schema database (from git commit e5a15b7) with existing admin + historical guest order.
    $root->exec("CREATE DATABASE `$legacyDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    $b1Sql = str_replace('`tidebites`', "`$legacyDb`", (string)$input['b1_sql']);
    foreach (preg_split('/^-- statement\s*$/m', $b1Sql) as $stmt) {
        if (trim($stmt) !== '') $root->exec(trim($stmt));
    }
    $root->exec("USE `$legacyDb`");
    $root->exec("INSERT INTO admins (username, password_hash) VALUES ('legacy_admin', '" . password_hash('LegacyAdminPass123!', PASSWORD_DEFAULT) . "')");
    $root->exec("INSERT INTO orders (customer_name, phone, delivery_location, notes, pickup_time, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version) VALUES ('Historical Guest', '0911-222-333', 'Campus Main Gate', 'Before B-2', '2026-12-01 04:00:00', 155.00, 0.00, 155.00, 20.00, 5.00, 'none', 2)");
    $legacyOrderId = (int)$root->lastInsertId();
    $foodCountBefore = (int)$root->query('SELECT COUNT(*) FROM food_items')->fetchColumn();

    // 2. Run incremental tb_migrate() twice to verify idempotency.
    $first = tb_migrate($root, $legacyDb);
    assert_true(($first['b2'] ?? '') === 'READY' && ($first['orders.member_id'] ?? '') === 'ADDED', 'first_b2_migration_adds_members_and_order_link');
    $second = tb_migrate($root, $legacyDb);
    assert_true(($second['b2'] ?? '') === 'READY' && ($second['orders.member_id'] ?? '') === 'EXISTS', 'second_b2_migration_idempotent');

    // 3. Verify existing data preserved intact.
    $root->exec("USE `$legacyDb`");
    assert_true((int)$root->query('SELECT COUNT(*) FROM food_items')->fetchColumn() === $foodCountBefore, 'migration_preserves_food_items');
    assert_true((int)$root->query("SELECT COUNT(*) FROM admins WHERE username='legacy_admin'")->fetchColumn() === 1, 'migration_preserves_admins');
    $order = $root->query("SELECT member_id, customer_name, total_amount FROM orders WHERE id=$legacyOrderId")->fetch();
    assert_true($order['member_id'] === null && $order['customer_name'] === 'Historical Guest' && $order['total_amount'] === '155.00', 'migration_preserves_historical_guest_order');

    // 4. Verify FK SET NULL on member deletion.
    $hash = password_hash('TestMemberPass123!', PASSWORD_DEFAULT);
    $stmt = $root->prepare('INSERT INTO members (name, email, phone, password_hash) VALUES (?, ?, ?, ?)');
    $stmt->execute(['Ocean Tester', 'ocean@gmail.com', '0912-345-678', $hash]);
    $mId = (int)$root->lastInsertId();
    $root->exec("INSERT INTO orders (member_id, customer_name, phone, delivery_location, subtotal, discount_amount, total_amount) VALUES ($mId, 'Ocean Tester', '0912-345-678', 'Student Center', 129.00, 0.00, 129.00)");
    $mOrderId = (int)$root->lastInsertId();
    $root->exec("DELETE FROM members WHERE id=$mId");
    assert_true($root->query("SELECT member_id FROM orders WHERE id=$mOrderId")->fetchColumn() === null, 'fk_member_delete_sets_null_preserving_order');
} finally {
    $root->exec("DROP DATABASE IF EXISTS `$legacyDb`");
}
