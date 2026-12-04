<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/order-options.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/ordering.php';
require_once dirname(__DIR__, 2) . '/config/member-auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}
try {
    $pdo = tidebites_pdo();
    // Server-side session check only; never trust client-supplied member status.
    $member = member_optional_current($pdo);
    $isMember = $member !== null;
    echo json_encode([
        'pickup_locations' => tidebites_pickup_locations(),
        'pickup_schedule' => tidebites_pickup_schedule($isMember),
    ] + tb_order_options($pdo), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['error' => 'Order options unavailable.']);
}
