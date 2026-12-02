<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/member-auth.php';
member_api_headers();
member_require_method('GET');

try {
    member_start_session();
    $pdo = tidebites_pdo();
    $member = member_require_auth($pdo);

    $perPage = 10;
    $pageInput = $_GET['page'] ?? '1';
    $page = is_string($pageInput) && preg_match('/\A[1-9][0-9]{0,5}\z/', $pageInput) ? (int)$pageInput : 1;

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE member_id = ?');
    $countStmt->execute([$member['id']]);
    $total = (int)$countStmt->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        'SELECT o.id, o.customer_name, o.phone, o.delivery_location, o.pickup_time,
                o.eligible_subtotal, o.subtotal, o.member_discount_amount, o.points_discount_amount,
                o.points_spent, o.points_earned, o.discount_amount, o.discount_type, o.total_amount,
                o.drink_upgrade_amount, o.utensil_amount, o.pricing_version, o.created_at,
                COALESCE(SUM(oi.quantity), 0) AS item_count
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.id
         WHERE o.member_id = ?
         GROUP BY o.id
         ORDER BY o.created_at DESC, o.id DESC
         LIMIT ? OFFSET ?'
    );
    $stmt->bindValue(1, $member['id'], PDO::PARAM_INT);
    $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $orders = [];
    foreach ($rows as $row) {
        $orders[] = [
            'id' => (int)$row['id'],
            'customer_name' => $row['customer_name'],
            'phone' => $row['phone'],
            'delivery_location' => (string)$row['delivery_location'],
            'pickup_time' => member_format_taipei($row['pickup_time']),
            'created_at' => member_format_taipei((string)$row['created_at']),
            'item_count' => (int)$row['item_count'],
            'eligible_subtotal' => member_ntd_amount($row['eligible_subtotal']),
            'subtotal' => member_ntd_amount($row['subtotal']),
            'drink_upgrade_amount' => member_ntd_amount($row['drink_upgrade_amount']),
            'utensil_amount' => member_ntd_amount($row['utensil_amount']),
            'member_discount_amount' => member_ntd_amount($row['member_discount_amount']),
            'points_discount_amount' => member_ntd_amount($row['points_discount_amount']),
            'points_spent' => (int)$row['points_spent'],
            'points_earned' => (int)$row['points_earned'],
            'discount_amount' => member_ntd_amount($row['discount_amount']),
            'discount_type' => (string)$row['discount_type'],
            'total_amount' => member_ntd_amount($row['total_amount']),
            'pricing_version' => (int)$row['pricing_version'],
        ];
    }

    member_json(200, [
        'orders' => $orders,
        'page' => $page,
        'pages' => $pages,
        'total' => $total,
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to load your order history right now.', 'code' => 'SERVICE_UNAVAILABLE']);
}
