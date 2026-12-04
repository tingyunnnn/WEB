<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/member-auth.php';
require_once dirname(__DIR__, 2) . '/config/ordering.php';
member_api_headers();
member_require_method('GET');

try {
    member_start_session();
    $pdo = tidebites_pdo();
    $member = member_require_auth($pdo);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE member_id = ?');
    $countStmt->execute([$member['id']]);
    $orderCount = (int)$countStmt->fetchColumn();

    $balance = tb_member_points_balance($pdo, $member['id'], false);
    $member['points_balance'] = $balance;

    member_json(200, [
        'member' => $member,
        'order_count' => $orderCount,
        'rewards' => member_points_summary($balance) + ['rules' => tb_rewards_rules()],
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to load your profile right now.', 'code' => 'SERVICE_UNAVAILABLE']);
}
