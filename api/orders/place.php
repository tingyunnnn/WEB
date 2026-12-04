<?php
declare(strict_types=1);

// B: Order placement endpoint.
// Re-validates prices, member discount, points redemption/earning, and idempotency inside a single transaction.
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
$raw = (string)file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request body.']);
    exit;
}

foreach (['customer_name', 'phone', 'delivery_location', 'notes'] as $field) {
    if (isset($data[$field]) && !is_string($data[$field])) {
        http_response_code(422);
        echo json_encode(['error' => 'Invalid contact information.']);
        exit;
    }
}

// ── Validate fields ─────────────────────────────────────────────────────────
$customerName     = trim((string)($data['customer_name']     ?? ''));
$phone            = trim((string)($data['phone']             ?? ''));
$deliveryLocation = trim((string)($data['delivery_location'] ?? ''));
$notes            = trim((string)($data['notes']             ?? ''));
$pickupTime       = is_string($data['pickup_time'] ?? null) ? trim($data['pickup_time']) : '';
$items            = $data['items'] ?? [];
$utensilsInput    = $data['utensils'] ?? [];

$errors = [];
if ($customerName === '')                 $errors[] = 'Customer name is required.';
elseif (mb_strlen($customerName) > 100)   $errors[] = 'Customer name is too long (max 100 characters).';

if ($phone === '')                        $errors[] = 'Phone number is required.';
elseif (strlen($phone) > 32)              $errors[] = 'Phone number is too long (max 32 characters).';
elseif (!tidebites_valid_phone($phone))   $errors[] = 'Enter a valid phone number (8-15 digits; spaces, hyphens, parentheses and a leading + are allowed).';

if ($deliveryLocation === '')             $errors[] = 'Delivery location is required.';
elseif (!in_array($deliveryLocation, tidebites_pickup_locations(), true))
                                          $errors[] = 'Invalid delivery location.';

if ($pickupTime === '')                   $errors[] = 'Pickup time is required.';
if (mb_strlen($notes) > 500)              $errors[] = 'Notes are too long (max 500 characters).';
if (!is_array($items) || count($items) === 0)
                                          $errors[] = 'Your cart is empty.';

if ($errors) {
    http_response_code(422);
    echo json_encode(['error' => implode(' ', $errors)]);
    exit;
}

$pdo = null;
try {
    $redeemPoints = tb_parse_redeem_flag($data);
    $requestToken = tb_parse_request_token($data);

    $pdo = tidebites_pdo();
    // Server-side member identity only; never trust any client-supplied member_id, discount, or points.
    $member = member_optional_current($pdo);
    if ($member !== null) {
        member_require_csrf($data);
    }
    $memberId = $member !== null ? $member['id'] : null;

    $requestHash = $requestToken !== null ? hash('sha256', json_encode([
        'member_id' => $memberId,
        'customer_name' => $customerName,
        'phone' => $phone,
        'delivery_location' => $deliveryLocation,
        'notes' => $notes,
        'pickup_time' => $pickupTime,
        'redeem_points' => $redeemPoints,
        'items' => $items,
        'utensils' => $utensilsInput,
    ], JSON_UNESCAPED_UNICODE)) : null;

    // Fast-path idempotency replay check before slot/stock checks.
    if ($requestToken !== null) {
        $existingStmt = $pdo->prepare('SELECT id, member_id, request_hash FROM orders WHERE request_token = ?');
        $existingStmt->execute([$requestToken]);
        $existing = $existingStmt->fetch();
        if ($existing) {
            $existingMemberId = $existing['member_id'] !== null ? (int)$existing['member_id'] : null;
            if ($existingMemberId === $memberId && is_string($existing['request_hash']) && hash_equals($existing['request_hash'], $requestHash)) {
                echo json_encode(tb_fetch_order_receipt($pdo, (int)$existing['id'], true), JSON_UNESCAPED_UNICODE);
                exit;
            }
            http_response_code(409);
            echo json_encode([
                'error' => 'This order submission token was already used for a different order.',
                'code' => 'IDEMPOTENCY_CONFLICT',
            ]);
            exit;
        }
    }

    // Pickup date & time must satisfy Asia/Taipei rules & server-verified member status (P18 & P19).
    $isMember = $memberId !== null;
    $pickupCheck = tidebites_validate_pickup_time($pickupTime, $isMember);
    if (!$pickupCheck['valid']) {
        http_response_code(422);
        echo json_encode([
            'error' => $pickupCheck['error'],
            'code' => $pickupCheck['code'],
            'pickup_schedule' => $pickupCheck['schedule'],
        ]);
        exit;
    }
    $pickupTimeUtc = $pickupCheck['utc'];
    $isPreorder = (bool)$pickupCheck['is_preorder'];
    // Same-day member orders credit points immediately; advance preorders defer earning until admin marks completed.
    $creditPointsNow = ($isMember && !$isPreorder);
    $pointsCreditedFlag = $isMember ? ($creditPointsNow ? 1 : 0) : 1;

    $pdo->beginTransaction();

    // Fixed lock order: 1) member_points_accounts FOR UPDATE -> 2) drink_options / utensils / food_items.
    $availablePoints = $memberId !== null ? tb_member_points_balance($pdo, $memberId, true) : 0;
    $quote = tb_quote($pdo, $data, true);
    $rewards = tb_calculate_rewards($quote, $isMember, $availablePoints, $redeemPoints);
    $orderItems = $quote['items'];

    try {
        $stmtOrder = $pdo->prepare(
            'INSERT INTO orders
                 (member_id, customer_name, phone, delivery_location, notes, pickup_time,
                  is_preorder, order_status,
                  eligible_subtotal, member_discount_amount, points_discount_amount,
                  points_spent, points_earned, points_credited, points_credited_at,
                  request_token, request_hash,
                  subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount,
                  discount_type, pricing_version)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $creditedAtUtc = ($creditPointsNow && $rewards['points_earned'] > 0)
            ? (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s')
            : null;
        $stmtOrder->execute([
            $memberId,
            $customerName,
            $phone,
            $deliveryLocation,
            $notes !== '' ? $notes : null,
            $pickupTimeUtc,
            $isPreorder ? 1 : 0,
            'placed',
            $rewards['eligible_subtotal'],
            $rewards['member_discount_amount'],
            $rewards['points_discount_amount'],
            $rewards['points_spent'],
            $rewards['points_earned'],
            $pointsCreditedFlag,
            $creditedAtUtc,
            $requestToken,
            $requestHash,
            $rewards['subtotal'],
            $rewards['discount_amount'],
            $rewards['total_amount'],
            $quote['drink_upgrade_amount'],
            $quote['utensil_amount'],
            $rewards['discount_type'],
            $rewards['pricing_version'],
        ]);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062 && $requestToken !== null) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $existingStmt = $pdo->prepare('SELECT id, member_id, request_hash FROM orders WHERE request_token = ?');
            $existingStmt->execute([$requestToken]);
            $existing = $existingStmt->fetch();
            if ($existing) {
                $existingMemberId = $existing['member_id'] !== null ? (int)$existing['member_id'] : null;
                if ($existingMemberId === $memberId && is_string($existing['request_hash']) && hash_equals($existing['request_hash'], $requestHash)) {
                    echo json_encode(tb_fetch_order_receipt($pdo, (int)$existing['id'], true), JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
            http_response_code(409);
            echo json_encode([
                'error' => 'This order submission token was already used for a different order.',
                'code' => 'IDEMPOTENCY_CONFLICT',
            ]);
            exit;
        }
        throw $e;
    }

    $orderId = (int)$pdo->lastInsertId();

    // Insert order_items snapshot.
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
            $oi['quantity'],
            $oi['drink_id'],
            $oi['drink_name'],
            $oi['drink_upgrade_unit_price'],
            $oi['drink_choice'],
        ]);
    }

    // Insert order_utensils snapshot.
    $stmtTool = $pdo->prepare('INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) VALUES (?, ?, ?, ?, ?)');
    foreach ($quote['utensils'] as $u) {
        $stmtTool->execute([$orderId, $u['code'], $u['name'], $u['unit_price'], $u['quantity']]);
    }

    // Atomic member points deduction (always immediate if redeemed) and earning (immediate for same-day only; deferred for preorders).
    $pointsBalanceAfter = null;
    if ($memberId !== null) {
        $runningBalance = $availablePoints;
        $ledgerStmt = $pdo->prepare(
            'INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $balanceChanged = false;
        if ($rewards['points_spent'] > 0) {
            $runningBalance -= $rewards['points_spent'];
            $ledgerStmt->execute([
                $memberId,
                $orderId,
                'redeem',
                -$rewards['points_spent'],
                $runningBalance,
                'Redeemed ' . $rewards['points_spent'] . ' pts for NT$' . $rewards['points_discount_amount'] . ' off on Order #' . $orderId,
            ]);
            $balanceChanged = true;
        }
        if ($creditPointsNow && $rewards['points_earned'] > 0) {
            $runningBalance += $rewards['points_earned'];
            $ledgerStmt->execute([
                $memberId,
                $orderId,
                'earn',
                $rewards['points_earned'],
                $runningBalance,
                'Earned ' . $rewards['points_earned'] . ($rewards['points_earned'] === 1 ? ' pt' : ' pts') . ' from Order #' . $orderId,
            ]);
            $balanceChanged = true;
        }
        if ($balanceChanged) {
            $updPoints = $pdo->prepare('UPDATE member_points_accounts SET balance = ? WHERE member_id = ?');
            $updPoints->execute([$runningBalance, $memberId]);
        }
        $pointsBalanceAfter = $runningBalance;
    }

    $pdo->commit();

    $cancelMeta = tidebites_order_cancel_meta([
        'order_status' => 'placed',
        'is_preorder' => $isPreorder ? 1 : 0,
        'pickup_time' => $pickupTimeUtc,
    ]);

    echo json_encode([
        'order_id' => $orderId,
        'customer_name' => $customerName,
        'phone' => $phone,
        'delivery_location' => $deliveryLocation,
        'notes' => $notes,
        'pickup_time' => $pickupTime,
        'is_preorder' => $isPreorder,
        'order_status' => 'placed',
        'points_credited' => $pointsCreditedFlag === 1,
        'can_cancel' => $cancelMeta['can_cancel'],
        'cancel_deadline' => $cancelMeta['cancel_deadline'],
        'items' => $orderItems,
        'utensils' => $quote['utensils'],
        'eligible_subtotal' => $rewards['eligible_subtotal'],
        'subtotal' => $rewards['subtotal'],
        'drink_upgrade_amount' => $quote['drink_upgrade_amount'],
        'utensil_amount' => $quote['utensil_amount'],
        'member_discount_amount' => $rewards['member_discount_amount'],
        'points_discount_amount' => $rewards['points_discount_amount'],
        'points_spent' => $rewards['points_spent'],
        'points_earned' => $rewards['points_earned'],
        'discount_amount' => $rewards['discount_amount'],
        'discount_type' => $rewards['discount_type'],
        'total_amount' => $rewards['total_amount'],
        'pricing_version' => $rewards['pricing_version'],
        'order_type' => $isMember ? 'member' : 'guest',
        'points_balance_after' => $pointsBalanceAfter,
        'idempotent_replay' => false,
    ], JSON_UNESCAPED_UNICODE);
} catch (TbOrderError $e) {
    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code($e->status);
    echo json_encode(['error' => $e->getMessage(), 'code' => $e->reason]);
} catch (Throwable) {
    if ($pdo !== null) {
        try {
            if ($pdo->inTransaction()) $pdo->rollBack();
        } catch (Throwable) {
        }
    }
    http_response_code(503);
    echo json_encode(['error' => 'Order could not be saved. Please try again.']);
}
