<?php
declare(strict_types=1);

// Authenticated member order cancellation endpoint (P20 & P21).
// Enforces ownership, CSRF, status ('placed'), 24-hour pickup deadline, and atomic points refund.
require_once dirname(__DIR__, 2) . '/config/member-auth.php';
require_once dirname(__DIR__, 2) . '/config/order-options.php';
require_once dirname(__DIR__, 2) . '/config/ordering.php';

member_api_headers();
member_require_method('POST');

try {
    member_start_session();
    $data = member_read_json();
    $pdo = tidebites_pdo();
    $member = member_require_auth($pdo);
    member_require_csrf($data);

    $rawId = $data['order_id'] ?? null;
    if (is_int($rawId)) {
        $orderId = $rawId;
    } elseif (is_string($rawId) && preg_match('/\A[1-9][0-9]{0,9}\z/', $rawId)) {
        $orderId = (int)$rawId;
    } else {
        member_json(422, ['error' => 'A valid order ID is required.', 'code' => 'INVALID_ORDER_ID']);
    }
    if ($orderId < 1 || $orderId > 4294967295) {
        member_json(404, ['error' => 'Order not found.', 'code' => 'ORDER_NOT_FOUND']);
    }

    $result = tb_cancel_member_order($pdo, $member['id'], $orderId);

    member_json(200, [
        'order_id' => $result['order_id'],
        'order_status' => $result['order_status'],
        'points_refunded' => $result['points_refunded'],
        'points_balance_after' => $result['points_balance_after'],
        'rewards' => member_points_summary($result['points_balance_after']),
        'message' => $result['points_refunded'] > 0
            ? 'Order #' . $orderId . ' has been cancelled and ' . $result['points_refunded'] . ' redeemed points have been refunded.'
            : 'Order #' . $orderId . ' has been cancelled.',
    ]);
} catch (TbOrderError $e) {
    member_json($e->status, ['error' => $e->getMessage(), 'code' => $e->reason]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to cancel this order right now. Please try again.', 'code' => 'SERVICE_UNAVAILABLE']);
}
