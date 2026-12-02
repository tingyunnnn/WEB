<?php
declare(strict_types=1);

// B: Order placement endpoint.
// Accepts a JSON POST, re-validates prices from the DB, writes orders + order_items.
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/order-options.php';
require_once dirname(__DIR__, 2) . '/config/ordering.php';
require_once dirname(__DIR__, 2) . '/config/member-auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

// ── Parse body ──────────────────────────────────────────────────────────────
$raw  = (string) file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request body.']);
    exit;
}

foreach (['customer_name','phone','delivery_location','notes'] as $field) {
    if(isset($data[$field]) && !is_string($data[$field])) { http_response_code(422); echo json_encode(['error'=>'Invalid contact information.']); exit; }
}
// ── Validate fields ─────────────────────────────────────────────────────────
$customerName     = trim((string) ($data['customer_name']     ?? ''));
$phone            = trim((string) ($data['phone']             ?? ''));
$deliveryLocation = trim((string) ($data['delivery_location'] ?? ''));
$notes            = trim((string) ($data['notes']             ?? ''));
$pickupTime       = is_string($data['pickup_time'] ?? null) ? trim($data['pickup_time']) : '';
$items            = $data['items'] ?? [];

$errors = [];

if ($customerName === '')          $errors[] = 'Customer name is required.';
elseif (mb_strlen($customerName) > 100) $errors[] = 'Customer name is too long (max 100 characters).';

if ($phone === '')                 $errors[] = 'Phone number is required.';
elseif (strlen($phone) > 32)      $errors[] = 'Phone number is too long (max 32 characters).';
elseif (!tidebites_valid_phone($phone))
                                   $errors[] = 'Enter a valid phone number (8-15 digits; spaces, hyphens, parentheses and a leading + are allowed).';

if ($deliveryLocation === '')      $errors[] = 'Delivery location is required.';
elseif (!in_array($deliveryLocation, tidebites_pickup_locations(), true))
                                   $errors[] = 'Invalid delivery location.';

if ($pickupTime === '')            $errors[] = 'Pickup time is required.';

if (mb_strlen($notes) > 500)      $errors[] = 'Notes are too long (max 500 characters).';

if (!is_array($items) || count($items) === 0)
                                   $errors[] = 'Your cart is empty.';

if ($errors) {
    http_response_code(422);
    echo json_encode(['error' => implode(' ', $errors)]);
    exit;
}

// Pickup time must be one of the slots bookable right now (see config/order-options.php).
$pickupTimeUtc = tidebites_pickup_time_utc($pickupTime);
if ($pickupTimeUtc === null) {
    $schedule = tidebites_pickup_schedule();
    http_response_code(422);
    echo json_encode([
        'error' => $schedule['accepting']
            ? 'The selected pickup time is no longer available. Please choose another pickup time.'
            : $schedule['message'],
        'code' => 'PICKUP_TIME_UNAVAILABLE',
        'pickup_schedule' => $schedule]);
    exit;
}

$pdo = null;
try {
    $pdo = tidebites_pdo();
    // Server-side member identity only; never trust any client-supplied member_id.
    $member = member_optional_current($pdo);
    if ($member !== null) {
        member_require_csrf($data);
    }
    $memberId = $member !== null ? $member['id'] : null;

    $pdo->beginTransaction();
    $quote=tb_quote($pdo,$data);
    $orderItems=$quote['items']; $subtotal=$quote['subtotal']; $discountAmount=0; $totalAmount=$subtotal;

    // Insert order.
    $stmtOrder = $pdo->prepare(
        'INSERT INTO orders
             (member_id, customer_name, phone, delivery_location, notes, pickup_time,
              subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtOrder->execute([
        $memberId,
        $customerName,
        $phone,
        $deliveryLocation,
        $notes !== '' ? $notes : null,
        $pickupTimeUtc,
        $subtotal,
        $discountAmount,
        $totalAmount, $quote['drink_upgrade_amount'], $quote['utensil_amount'], 'none', 2,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    // Insert order_items (snapshot of name + unit price at time of order).
    $stmtItem = $pdo->prepare(
        'INSERT INTO order_items
             (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($orderItems as $oi) {
        $stmtItem->execute([
            $orderId,
            $oi['id'],
            $oi['name'],
            $oi['unit_price'],
            $oi['quantity'], $oi['drink_id'], $oi['drink_name'], $oi['drink_upgrade_unit_price'], $oi['drink_choice'],
        ]);
    }

    $stmtTool=$pdo->prepare('INSERT INTO order_utensils(order_id,code,name,unit_price,quantity) VALUES (?,?,?,?,?)');
    foreach($quote['utensils'] as $u) $stmtTool->execute([$orderId,$u['code'],$u['name'],$u['unit_price'],$u['quantity']]);
    $pdo->commit();

    echo json_encode([
        'order_id' => $orderId,
        'customer_name' => $customerName,
        'phone' => $phone,
        'delivery_location' => $deliveryLocation,
        'notes' => $notes,
        'pickup_time' => $pickupTime, // Asia/Taipei, "YYYY-MM-DD HH:MM"
        'items' => $orderItems,
        'subtotal' => $subtotal,
        'utensils' => $quote['utensils'],
        'drink_upgrade_amount' => $quote['drink_upgrade_amount'],
        'utensil_amount' => $quote['utensil_amount'],
        'discount_amount' => $discountAmount,
        'total_amount' => $totalAmount,
        'order_type' => $memberId !== null ? 'member' : 'guest'
    ], JSON_UNESCAPED_UNICODE);
} catch (TbOrderError $e) {
    if($pdo && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code($e->status);
    echo json_encode(['error'=>$e->getMessage(),'code'=>$e->reason]);
} catch (Throwable $e) {
    if ($pdo !== null) {
        try { if ($pdo->inTransaction()) $pdo->rollBack(); } catch (Throwable $re) {}
    }
    http_response_code(503);
    echo json_encode(['error' => 'Order could not be saved. Please try again.']);
}

