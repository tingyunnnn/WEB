<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/database/tools.php';
require_once dirname(__DIR__) . '/config/ordering.php';

$input = json_decode((string)stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$root = tb_admin_connection($input);
$suffix = bin2hex(random_bytes(4));
$migDb = 'tbb3mig' . $suffix;

function assert_true(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo "PASS $label\n";
}

try {
    // 1. Test incremental upgrade from B-2 schema (commit d973cd9) with legacy student discount + B-2 member order.
    $root->exec("CREATE DATABASE `$migDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    $b2Sql = str_replace('`tidebites`', "`$migDb`", (string)$input['b2_sql']);
    foreach (preg_split('/^-- statement\s*$/m', $b2Sql) as $stmt) {
        if (trim($stmt) !== '') $root->exec(trim($stmt));
    }
    $root->exec("USE `$migDb`");
    $root->exec("INSERT INTO admins (username, password_hash) VALUES ('b2_admin', '" . password_hash('LegacyAdminPass123!', PASSWORD_DEFAULT) . "')");
    $root->exec("INSERT INTO members (name, email, phone, password_hash) VALUES ('B2 Member', 'b2@gmail.com', '0912-345-678', '" . password_hash('MemberPass123!', PASSWORD_DEFAULT) . "')");
    $mId = (int)$root->lastInsertId();
    // Legacy v1 student discount order
    $root->exec("INSERT INTO orders (member_id, customer_name, phone, delivery_location, subtotal, discount_amount, total_amount, discount_type, pricing_version) VALUES (NULL, 'Legacy Student', '0911-222-333', 'Campus Main Gate', 129.00, 13.00, 116.00, 'legacy', 1)");
    $legacyId = (int)$root->lastInsertId();
    // B-2 member order
    $root->exec("INSERT INTO orders (member_id, customer_name, phone, delivery_location, subtotal, discount_amount, total_amount, discount_type, pricing_version) VALUES ($mId, 'B2 Member', '0912-345-678', 'Student Center', 149.00, 0.00, 149.00, 'none', 2)");
    $b2OrderId = (int)$root->lastInsertId();

    $first = tb_migrate($root, $migDb);
    assert_true(($first['b3'] ?? '') === 'READY' && ($first['food_items.promo_tag'] ?? '') === 'ADDED' && ($first['orders.request_token'] ?? '') === 'ADDED', 'first_b3_migration_adds_tables_and_columns');
    $second = tb_migrate($root, $migDb);
    assert_true(($second['b3'] ?? '') === 'READY' && ($second['food_items.promo_tag'] ?? '') === 'EXISTS' && ($second['orders.request_token'] ?? '') === 'EXISTS', 'second_b3_migration_idempotent');

    $root->exec("USE `$migDb`");
    $leg = $root->query("SELECT discount_type, discount_amount, total_amount, pricing_version FROM orders WHERE id=$legacyId")->fetch();
    assert_true($leg['discount_type'] === 'legacy' && $leg['discount_amount'] === '13.00' && $leg['total_amount'] === '116.00' && (int)$leg['pricing_version'] === 1, 'migration_preserves_legacy_student_discount');
    $b2o = $root->query("SELECT member_id, total_amount, pricing_version, points_earned FROM orders WHERE id=$b2OrderId")->fetch();
    assert_true((int)$b2o['member_id'] === $mId && $b2o['total_amount'] === '149.00' && (int)$b2o['pricing_version'] === 2 && (int)$b2o['points_earned'] === 0, 'migration_preserves_b2_member_order');

    // 2. Pure B-3 math & boundary verification.
    // Guest order: eligible 149 + utensils 15 = 164, 0 discount, 0 pts.
    $g = tb_calculate_rewards(['eligible_subtotal' => 149, 'utensil_amount' => 15, 'subtotal' => 164], false, 0, false);
    assert_true($g['member_discount_amount'] === 0 && $g['points_earned'] === 0 && $g['total_amount'] === 164, 'guest_no_discount_no_points');

    $guestRedeemBlocked = false;
    try { tb_calculate_rewards(['eligible_subtotal' => 149, 'utensil_amount' => 0, 'subtotal' => 149], false, 10, true); }
    catch (TbOrderError $e) { $guestRedeemBlocked = ($e->reason === 'MEMBER_ONLY_REWARD'); }
    assert_true($guestRedeemBlocked, 'guest_redemption_rejected');

    // Member order without redemption: eligible 149 -> 10% = 15 -> 134 -> earns 1 pt; + utensils 15 -> total 149.
    $m1 = tb_calculate_rewards(['eligible_subtotal' => 149, 'utensil_amount' => 15, 'subtotal' => 164], true, 0, false);
    assert_true($m1['member_discount_amount'] === 15 && $m1['points_earned'] === 1 && $m1['total_amount'] === 149 && $m1['discount_type'] === 'member', 'member_10pct_and_utensils_excluded');

    // Earning floor boundary: eligible 110 -> 10% = 11 -> 99 -> earns 0 pts; eligible 112 -> 10% = 11 -> 101 -> earns 1 pt; eligible 222 -> 10% = 22 -> 200 -> earns 2 pts.
    $e0 = tb_calculate_rewards(['eligible_subtotal' => 110, 'utensil_amount' => 50, 'subtotal' => 160], true, 0, false);
    $e1 = tb_calculate_rewards(['eligible_subtotal' => 112, 'utensil_amount' => 0, 'subtotal' => 112], true, 0, false);
    $e2 = tb_calculate_rewards(['eligible_subtotal' => 222, 'utensil_amount' => 0, 'subtotal' => 222], true, 0, false);
    assert_true($e0['points_earned'] === 0 && $e1['points_earned'] === 1 && $e2['points_earned'] === 2, 'earning_floor_boundaries_99_101_200');

    // Combined 10% + 10 pts (-30): eligible 150 -> -15 = 135 -> -30 = 105 -> earns 1 pt; + utensils 10 -> total 115.
    $comb = tb_calculate_rewards(['eligible_subtotal' => 150, 'utensil_amount' => 10, 'subtotal' => 160], true, 10, true);
    assert_true($comb['member_discount_amount'] === 15 && $comb['points_discount_amount'] === 30 && $comb['points_spent'] === 10 && $comb['points_earned'] === 1 && $comb['total_amount'] === 115 && $comb['discount_type'] === 'member_and_points', 'combined_discount_and_redemption_math');

    // Minimum eligible after discount = NT$30 check: eligible 33 -> 10% = 3 -> 30 (OK, total 0); eligible 32 -> 10% = 3 -> 29 (REJECTED).
    $minOk = tb_calculate_rewards(['eligible_subtotal' => 33, 'utensil_amount' => 5, 'subtotal' => 38], true, 10, true);
    assert_true($minOk['points_discount_amount'] === 30 && $minOk['total_amount'] === 5 && $minOk['points_earned'] === 0, 'redemption_exact_min_30_allowed');
    $minFail = false;
    try { tb_calculate_rewards(['eligible_subtotal' => 32, 'utensil_amount' => 50, 'subtotal' => 82], true, 10, true); }
    catch (TbOrderError $e) { $minFail = ($e->reason === 'REDEMPTION_MIN_NOT_MET'); }
    assert_true($minFail, 'redemption_below_30_rejected_even_with_utensils');

    // Insufficient points: balance 9 -> REJECTED.
    $insuff = false;
    try { tb_calculate_rewards(['eligible_subtotal' => 150, 'utensil_amount' => 0, 'subtotal' => 150], true, 9, true); }
    catch (TbOrderError $e) { $insuff = ($e->reason === 'INSUFFICIENT_POINTS'); }
    assert_true($insuff, 'redemption_insufficient_points_rejected');
} finally {
    $root->exec("DROP DATABASE IF EXISTS `$migDb`");
}
