<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/database/tools.php';
require_once dirname(__DIR__) . '/config/recommendations.php';
require_once dirname(__DIR__) . '/config/feedback.php';

$input = json_decode((string)stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$root = tb_admin_connection($input);
$suffix = bin2hex(random_bytes(4));
$migDb = 'tbb4mig' . $suffix;

function assert_true(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo "PASS $label\n";
}

try {
    // 1. Incremental migration from B-3 schema (commit 8c39d2b) preserves all existing data & is idempotent.
    $root->exec("CREATE DATABASE `$migDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    $b3Sql = str_replace('`tidebites`', "`$migDb`", (string)$input['b3_sql']);
    foreach (preg_split('/^-- statement\s*$/m', $b3Sql) as $stmt) {
        if (trim($stmt) !== '') $root->exec(trim($stmt));
    }
    $root->exec("USE `$migDb`");
    $root->exec("INSERT INTO admins (username, password_hash) VALUES ('b3_admin', '" . password_hash('LegacyAdminPass123!', PASSWORD_DEFAULT) . "')");
    $root->exec("INSERT INTO members (name, email, phone, password_hash) VALUES ('B3 Member', 'b3@gmail.com', '0912-345-678', '" . password_hash('MemberPass123!', PASSWORD_DEFAULT) . "')");
    $mId = (int)$root->lastInsertId();
    $root->exec("INSERT INTO member_points_accounts (member_id, balance) VALUES ($mId, 15)");
    $root->exec("INSERT INTO orders (member_id, customer_name, phone, delivery_location, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, subtotal, discount_amount, total_amount, discount_type, pricing_version) VALUES ($mId, 'B3 Member', '0912-345-678', 'Campus Main Gate', 150.00, 15.00, 0.00, 0, 1, 150.00, 15.00, 135.00, 'member', 3)");
    $b3OrderId = (int)$root->lastInsertId();

    $first = tb_migrate($root, $migDb);
    assert_true(($first['b4'] ?? '') === 'READY' && ($first['feedback'] ?? '') === 'READY', 'first_b4_migration_creates_feedback_table');
    $second = tb_migrate($root, $migDb);
    assert_true(($second['b4'] ?? '') === 'READY' && ($second['feedback'] ?? '') === 'READY', 'second_b4_migration_idempotent');

    $root->exec("USE `$migDb`");
    $b3Order = $root->query("SELECT member_id, total_amount, points_earned FROM orders WHERE id=$b3OrderId")->fetch();
    $b3Pts = (int)$root->query("SELECT balance FROM member_points_accounts WHERE member_id=$mId")->fetchColumn();
    assert_true((int)$b3Order['member_id'] === $mId && $b3Order['total_amount'] === '135.00' && $b3Pts === 15, 'b4_migration_preserves_b3_orders_and_points');

    // 2. Today's Recommendations: Taiwan-time same-day stability & midnight rollover.
    $morning = new DateTimeImmutable('2026-12-02 00:00:01', new DateTimeZone('Asia/Taipei'));
    $night = new DateTimeImmutable('2026-12-02 23:59:59', new DateTimeZone('Asia/Taipei'));
    $utcBeforeMidnightTpe = new DateTimeImmutable('2026-12-02 15:59:59', new DateTimeZone('UTC'));
    $utcAtMidnightTpe = new DateTimeImmutable('2026-12-02 16:00:00', new DateTimeZone('UTC'));

    $recMorning = tidebites_fetch_daily_recommendations($root, $morning);
    $recNight = tidebites_fetch_daily_recommendations($root, $night);
    $recBefore = tidebites_fetch_daily_recommendations($root, $utcBeforeMidnightTpe);
    $recNextDay = tidebites_fetch_daily_recommendations($root, $utcAtMidnightTpe);

    assert_true(
        $recMorning['date'] === '2026-12-02'
        && $recNight['date'] === '2026-12-02'
        && $recBefore['date'] === '2026-12-02'
        && $recNextDay['date'] === '2026-12-03',
        'recommendations_taipei_date_rollover'
    );
    assert_true(
        $recMorning['count'] === 3
        && array_column($recMorning['items'], 'id') === array_column($recNight['items'], 'id')
        && array_column($recMorning['items'], 'id') === array_column($recBefore['items'], 'id'),
        'recommendations_same_day_identical'
    );
    $categories = array_column($recMorning['items'], 'category');
    assert_true(!in_array('drinks', $categories, true) && count(array_unique(array_column($recMorning['items'], 'id'))) === 3, 'recommendations_only_unique_meals_and_desserts');

    // Verify a future date produces a different selection on a 20-dish menu.
    $differentDay = false;
    $baseIds = array_column($recMorning['items'], 'id');
    for ($d = 1; $d <= 7; $d++) {
        $probe = tidebites_fetch_daily_recommendations($root, $morning->modify("+$d days"));
        if (array_column($probe['items'], 'id') !== $baseIds) {
            $differentDay = true;
            break;
        }
    }
    assert_true($differentDay, 'recommendations_rotate_across_taipei_days');

    // Deactivate all meals/desserts except 2 -> must return exactly 2 and never include inactive or drinks.
    $pickedFirstId = $baseIds[0];
    $root->exec("UPDATE food_items SET is_active = 0 WHERE id = $pickedFirstId");
    $afterDeactivate = tidebites_fetch_daily_recommendations($root, $morning);
    assert_true(!in_array($pickedFirstId, array_column($afterDeactivate['items'], 'id'), true), 'recommendations_exclude_inactive_dishes');

    $root->exec("UPDATE food_items SET is_active = 0 WHERE category IN ('meals', 'desserts')");
    $emptyRec = tidebites_fetch_daily_recommendations($root, $morning);
    assert_true($emptyRec['count'] === 0 && $emptyRec['items'] === [], 'recommendations_zero_when_only_drinks_active');

    $root->exec('UPDATE food_items SET is_active = 1 WHERE id IN (2, 8)');
    $twoRec = tidebites_fetch_daily_recommendations($root, $morning);
    $twoIds = array_column($twoRec['items'], 'id');
    sort($twoIds);
    assert_true($twoRec['count'] === 2 && $twoIds === [2, 8], 'recommendations_actual_count_when_under_three');

    // 3. Feedback validation rules.
    $v1 = tidebites_feedback_validate(['name' => '', 'email' => '', 'category' => 'Food Quality', 'message' => 'Delicious!']);
    assert_true($v1['valid'] && $v1['clean']['name'] === null && $v1['clean']['email'] === null, 'feedback_optional_name_email_allowed');

    $v2 = tidebites_feedback_validate(['email' => 'not-an-email', 'category' => 'Food Quality', 'message' => 'Test']);
    assert_true(!$v2['valid'] && isset($v2['fields']['email']), 'feedback_invalid_email_rejected');

    $v3 = tidebites_feedback_validate(['email' => 'USER@GMAIL.COM', 'category' => 'Delivery Service', 'message' => str_repeat('x', 1000)]);
    assert_true($v3['valid'] && $v3['clean']['email'] === 'user@gmail.com', 'feedback_1000_chars_and_email_normalization');

    $v4 = tidebites_feedback_validate(['category' => 'Website Experience', 'message' => str_repeat('x', 1001)]);
    assert_true(!$v4['valid'] && isset($v4['fields']['message']), 'feedback_1001_chars_rejected');

    $v5 = tidebites_feedback_validate(['category' => 'Unknown Cat', 'message' => 'Hello']);
    assert_true(!$v5['valid'] && isset($v5['fields']['category']), 'feedback_unknown_category_rejected');

    $allCatsValid = true;
    foreach (['Food Quality', 'Delivery Service', 'Website Experience', 'Suggestions', 'Others'] as $cat) {
        $vc = tidebites_feedback_validate(['category' => $cat, 'message' => 'Check ' . $cat]);
        if (!$vc['valid']) $allCatsValid = false;
    }
    assert_true($allCatsValid, 'feedback_all_five_categories_accepted');
} finally {
    $root->exec("DROP DATABASE IF EXISTS `$migDb`");
}
