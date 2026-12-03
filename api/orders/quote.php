<?php
declare(strict_types=1);

// Read-only order pricing & rewards preview endpoint.
// Never deducts points or creates an order; place.php re-validates everything inside a transaction.
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/order-options.php';
require_once dirname(__DIR__, 2) . '/config/ordering.php';
require_once dirname(__DIR__, 2) . '/config/member-auth.php';

member_api_headers();
member_require_method('POST');

try {
    $data = member_read_json();
    $redeemPoints = tb_parse_redeem_flag($data);
    $pdo = tidebites_pdo();
    $member = member_optional_current($pdo);
    $isMember = $member !== null;
    $availablePoints = $isMember ? tb_member_points_balance($pdo, $member['id'], false) : 0;

    $quote = tb_quote($pdo, $data, false);
    $rewards = tb_calculate_rewards($quote, $isMember, $availablePoints, $redeemPoints);

    member_json(200, [
        'authenticated' => $isMember,
        'rules' => tb_rewards_rules(),
        'quote' => $rewards,
    ]);
} catch (TbOrderError $e) {
    member_json($e->status, ['error' => $e->getMessage(), 'code' => $e->reason]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to calculate order quote right now.', 'code' => 'SERVICE_UNAVAILABLE']);
}
