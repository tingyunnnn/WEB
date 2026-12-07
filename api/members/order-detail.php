<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/member-auth.php';
require_once dirname(__DIR__, 2) . '/config/order-options.php';
member_api_headers();
member_require_method('GET');

try {
    member_start_session();
    $pdo = tidebites_pdo();
    $member = member_require_auth($pdo);

    $idInput = $_GET['id'] ?? null;
    if (!is_string($idInput) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $idInput) || (int)$idInput > 4294967295) {
        member_json(404, ['error' => 'Order not found.', 'code' => 'ORDER_NOT_FOUND']);
    }
    $orderId = (int)$idInput;

    // Strictly enforce ownership by session member_id; never disclose another user's or guest's order.
    $stmt = $pdo->prepare(
        'SELECT id, customer_name, phone, delivery_location, notes, pickup_time,
                is_preorder, order_status, points_credited,
                cancelled_at, completed_at, no_show_at, points_credited_at,
                eligible_subtotal, subtotal, member_discount_amount, points_discount_amount,
                points_spent, points_earned, discount_amount, discount_type, total_amount,
                drink_upgrade_amount, utensil_amount, pricing_version, created_at
         FROM orders
         WHERE id = ? AND member_id = ?'
    );
    $stmt->execute([$orderId, $member['id']]);
    $order = $stmt->fetch();
    if (!$order) {
        member_json(404, ['error' => 'Order not found.', 'code' => 'ORDER_NOT_FOUND']);
    }

    $itemStmt = $pdo->prepare(
        'SELECT food_name, unit_price, quantity, drink_name, drink_choice, drink_upgrade_unit_price
         FROM order_items
         WHERE order_id = ?
         ORDER BY id ASC'
    );
    $itemStmt->execute([$orderId]);
    $items = [];
    foreach ($itemStmt->fetchAll() as $item) {
        $unitPrice = member_ntd_amount($item['unit_price']);
        $upgradePrice = member_ntd_amount($item['drink_upgrade_unit_price']);
        $qty = (int)$item['quantity'];
        $items[] = [
            'food_name' => (string)$item['food_name'],
            'unit_price' => $unitPrice,
            'quantity' => $qty,
            'drink_choice' => $item['drink_choice'],
            'drink_name' => $item['drink_name'],
            'drink_upgrade_unit_price' => $upgradePrice,
            'line_total' => ($unitPrice + $upgradePrice) * $qty,
        ];
    }

    $utensilStmt = $pdo->prepare(
        'SELECT code, name, unit_price, quantity
         FROM order_utensils
         WHERE order_id = ?
         ORDER BY code ASC'
    );
    $utensilStmt->execute([$orderId]);
    $utensils = [];
    foreach ($utensilStmt->fetchAll() as $u) {
        $unitPrice = member_ntd_amount($u['unit_price']);
        $qty = (int)$u['quantity'];
        $utensils[] = [
            'code' => (string)$u['code'],
            'name' => (string)$u['name'],
            'unit_price' => $unitPrice,
            'quantity' => $qty,
            'line_total' => $unitPrice * $qty,
        ];
    }

    $cancelMeta = tidebites_order_cancel_meta($order);

    member_json(200, [
        'order' => [
            'id' => (int)$order['id'],
            'customer_name' => $order['customer_name'],
            'phone' => $order['phone'],
            'delivery_location' => (string)$order['delivery_location'],
            'pickup_time' => member_format_taipei($order['pickup_time']),
            'is_preorder' => $cancelMeta['is_preorder'],
            'order_status' => $cancelMeta['order_status'],
            'points_credited' => (int)($order['points_credited'] ?? 1) === 1,
            'cancelled_at' => member_format_taipei($order['cancelled_at'] ?? null),
            'completed_at' => member_format_taipei($order['completed_at'] ?? null),
            'no_show_at' => member_format_taipei($order['no_show_at'] ?? null),
            'points_credited_at' => member_format_taipei($order['points_credited_at'] ?? null),
            'can_cancel' => $cancelMeta['can_cancel'],
            'cancel_deadline' => $cancelMeta['cancel_deadline'],
            'cancel_reason' => $cancelMeta['cancel_reason'],
            'notes' => $order['notes'] ?? '',
            'created_at' => member_format_taipei((string)$order['created_at']),
            'items' => $items,
            'utensils' => $utensils,
            'eligible_subtotal' => member_ntd_amount($order['eligible_subtotal']),
            'drink_upgrade_amount' => member_ntd_amount($order['drink_upgrade_amount']),
            'utensil_amount' => member_ntd_amount($order['utensil_amount']),
            'subtotal' => member_ntd_amount($order['subtotal']),
            'member_discount_amount' => member_ntd_amount($order['member_discount_amount']),
            'points_discount_amount' => member_ntd_amount($order['points_discount_amount']),
            'points_spent' => (int)$order['points_spent'],
            'points_earned' => (int)$order['points_earned'],
            'discount_amount' => member_ntd_amount($order['discount_amount']),
            'discount_type' => (string)$order['discount_type'],
            'total_amount' => member_ntd_amount($order['total_amount']),
            'pricing_version' => (int)$order['pricing_version'],
        ],
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to load order details right now.', 'code' => 'SERVICE_UNAVAILABLE']);
}
