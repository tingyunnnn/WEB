<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/order-options.php';

const TB_MEMBER_DISCOUNT_PERCENT = 10;
const TB_POINTS_EARN_UNIT_NTD = 100;
const TB_POINTS_EARN_PER_UNIT = 1;
const TB_POINTS_REDEEM_COST = 10;
const TB_POINTS_REDEEM_VALUE_NTD = 30;
const TB_POINTS_MAX_REDEMPTIONS_PER_ORDER = 1;

function tb_rewards_rules(): array
{
    return [
        'discount_percent' => TB_MEMBER_DISCOUNT_PERCENT,
        'earn_unit_ntd' => TB_POINTS_EARN_UNIT_NTD,
        'earn_points_per_unit' => TB_POINTS_EARN_PER_UNIT,
        'redeem_points_cost' => TB_POINTS_REDEEM_COST,
        'redeem_discount_ntd' => TB_POINTS_REDEEM_VALUE_NTD,
        'max_redemptions_per_order' => TB_POINTS_MAX_REDEMPTIONS_PER_ORDER,
        'utensils_eligible' => false,
        'points_expire' => false,
    ];
}

function tb_order_options(PDO $pdo, bool $lock = false): array
{
    $suffix = $lock ? ' FOR UPDATE' : '';
    $drinks = $pdo->query(
        "SELECT f.id,f.name,d.upgrade_price,d.is_default
         FROM food_items f
         JOIN drink_options d ON d.food_item_id=f.id
         WHERE f.category='drinks' AND f.is_active=1 AND d.is_active=1
         ORDER BY f.id" . $suffix
    )->fetchAll();
    foreach ($drinks as &$d) {
        $d['id'] = (int)$d['id'];
        $d['upgrade_price'] = tb_whole_price($d['upgrade_price']);
        $d['is_default'] = (bool)$d['is_default'];
    }
    unset($d);

    $utensils = $pdo->query(
        'SELECT code,name,price,max_quantity FROM utensils WHERE is_active=1 ORDER BY code' . ($lock ? ' FOR SHARE' : '')
    )->fetchAll();
    foreach ($utensils as &$u) {
        $u['price'] = tb_whole_price($u['price']);
        $u['max_quantity'] = (int)$u['max_quantity'];
    }
    unset($u);

    return [
        'drink_options' => $drinks,
        'utensils' => $utensils,
        'pricing_version' => 3,
        'rewards_rules' => tb_rewards_rules(),
    ];
}

function tb_whole_price(mixed $v): int
{
    if (!preg_match('/\A\d+(?:\.00)?\z/', (string)$v) || (float)$v > 99999999) {
        throw new RuntimeException('Invalid price configuration.');
    }
    return (int)$v;
}

class TbOrderError extends RuntimeException
{
    public function __construct(string $message, public string $reason = 'INVALID_ORDER', public int $status = 422)
    {
        parent::__construct($message);
    }
}

function tb_parse_redeem_flag(array $data): bool
{
    if (!array_key_exists('redeem_points', $data) || $data['redeem_points'] === null) {
        return false;
    }
    if (!is_bool($data['redeem_points'])) {
        throw new TbOrderError('Invalid points redemption option.', 'INVALID_REDEEM', 422);
    }
    return $data['redeem_points'];
}

function tb_parse_request_token(array $data): ?string
{
    if (!array_key_exists('request_token', $data) || $data['request_token'] === null || $data['request_token'] === '') {
        return null;
    }
    if (!is_string($data['request_token']) || !preg_match('/\A[A-Za-z0-9_-]{16,64}\z/', $data['request_token'])) {
        throw new TbOrderError('Invalid order submission token.', 'INVALID_REQUEST_TOKEN', 422);
    }
    return $data['request_token'];
}

function tb_member_points_balance(PDO $pdo, int $memberId, bool $lock = false): int
{
    if ($lock) {
        $pdo->prepare('INSERT IGNORE INTO member_points_accounts (member_id, balance) VALUES (?, 0)')->execute([$memberId]);
        $stmt = $pdo->prepare('SELECT balance FROM member_points_accounts WHERE member_id = ? FOR UPDATE');
        $stmt->execute([$memberId]);
        return (int)$stmt->fetchColumn();
    }
    $stmt = $pdo->prepare('SELECT balance FROM member_points_accounts WHERE member_id = ?');
    $stmt->execute([$memberId]);
    $val = $stmt->fetchColumn();
    return $val === false ? 0 : (int)$val;
}

function tb_quote(PDO $pdo, array $data, bool $lock = true): array
{
    if (array_key_exists('student_discount', $data)) {
        throw new TbOrderError('Student discounts are no longer available. Please refresh and review your order.', 'STUDENT_DISCOUNT_REMOVED');
    }
    $items = $data['items'] ?? null;
    $utensils = $data['utensils'] ?? [];
    if (!is_array($items) || !array_is_list($items) || !count($items) || count($items) > 300 || !is_array($utensils) || !array_is_list($utensils)) {
        throw new TbOrderError('Invalid order items.');
    }
    $options = tb_order_options($pdo, $lock);
    $drinks = array_column($options['drink_options'], null, 'id');
    $tools = array_column($options['utensils'], null, 'code');
    $lookup = $pdo->prepare('SELECT id,name,price,category FROM food_items WHERE id=? AND is_active=1' . ($lock ? ' FOR UPDATE' : ''));
    $seen = $counts = $lines = $toolLines = [];
    $eligibleSubtotal = $upgrades = $toolTotal = 0;

    foreach ($items as $i) {
        if (!is_array($i) || !is_int($i['id'] ?? null) || $i['id'] < 1 || !is_int($i['quantity'] ?? null) || $i['quantity'] < 1 || $i['quantity'] > 99 || !is_int($i['expected_price'] ?? null)) {
            throw new TbOrderError('Invalid item quantity or price.');
        }
        if (!array_key_exists('drink_id', $i)) {
            throw new TbOrderError('Please confirm drink choices.', 'ORDER_OPTIONS_CHANGED', 409);
        }
        $drink = $i['drink_id'];
        if ($drink !== null && (!is_int($drink) || $drink < 1)) {
            throw new TbOrderError('Invalid drink.');
        }
        $key = $i['id'] . ':' . ($drink ?? 'none');
        $counts[$i['id']] = ($counts[$i['id']] ?? 0) + $i['quantity'];
        if (isset($seen[$key]) || $counts[$i['id']] > 99) {
            throw new TbOrderError('Duplicate combination or excessive quantity.');
        }
        $seen[$key] = true;
        $lookup->execute([$i['id']]);
        $food = $lookup->fetch();
        if (!$food) {
            throw new TbOrderError('An item is unavailable. Please update your cart.', 'ITEM_UNAVAILABLE');
        }
        if ($drink !== null && ($food['category'] !== 'meals' || !isset($drinks[$drink]))) {
            throw new TbOrderError('Your selected drink is unavailable. Please choose again.', 'DRINK_UNAVAILABLE');
        }
        $price = tb_whole_price($food['price']);
        $upgrade = $drink === null ? 0 : $drinks[$drink]['upgrade_price'];
        if ($price !== $i['expected_price'] || !is_int($i['expected_drink_upgrade_price'] ?? null) || $upgrade !== $i['expected_drink_upgrade_price']) {
            throw new TbOrderError('Prices have changed. Please refresh and review your order.', 'ORDER_OPTIONS_CHANGED', 409);
        }
        $qty = $i['quantity'];
        $eligibleSubtotal += ($price + $upgrade) * $qty;
        $upgrades += $upgrade * $qty;
        $lines[] = [
            'id' => $i['id'],
            'name' => $food['name'],
            'unit_price' => $price,
            'quantity' => $qty,
            'drink_id' => $drink,
            'drink_name' => $drink === null ? null : $drinks[$drink]['name'],
            'drink_upgrade_unit_price' => $upgrade,
            'drink_choice' => $food['category'] === 'meals' ? ($drink === null ? 'none' : 'drink') : null,
        ];
    }

    $seen = [];
    foreach ($utensils as $u) {
        if (!is_array($u) || !is_string($u['code'] ?? null) || !isset($tools[$u['code']]) || isset($seen[$u['code']]) || !is_int($u['quantity'] ?? null) || $u['quantity'] < 0 || $u['quantity'] > min(10, $tools[$u['code']]['max_quantity'])) {
            throw new TbOrderError('Invalid or unavailable utensil.');
        }
        $seen[$u['code']] = true;
        $tool = $tools[$u['code']];
        if (!is_int($u['expected_price'] ?? null) || $u['expected_price'] !== $tool['price']) {
            throw new TbOrderError('Utensil prices changed. Please review again.', 'ORDER_OPTIONS_CHANGED', 409);
        }
        if (!$u['quantity']) continue;
        $toolTotal += $tool['price'] * $u['quantity'];
        $toolLines[] = [
            'code' => $u['code'],
            'name' => $tool['name'],
            'unit_price' => $tool['price'],
            'quantity' => $u['quantity'],
        ];
    }

    $subtotal = $eligibleSubtotal + $toolTotal;
    if ($subtotal > 99999999) {
        throw new TbOrderError('Order total exceeds the supported limit.');
    }

    return [
        'items' => $lines,
        'utensils' => $toolLines,
        'eligible_subtotal' => $eligibleSubtotal,
        'subtotal' => $subtotal,
        'drink_upgrade_amount' => $upgrades,
        'utensil_amount' => $toolTotal,
        'total_amount' => $subtotal,
    ];
}

/**
 * Official B-3 calculation order:
 * 1. Eligible food & drinks subtotal (meals, desserts, standalone drinks, drink upgrades; excludes utensils)
 * 2. Member 10% discount (rounded half-up to whole NT$)
 * 3. Optional points redemption (10 pts = NT$30 off, max once/order, requires balance >= 10 and post-discount eligible >= NT$30)
 * 4. Points earned = floor(eligible_after_discounts / 100)
 * 5. Add utensils to get final payable total_amount
 */
function tb_calculate_rewards(array $quote, bool $isMember, int $availablePoints, bool $redeemPoints): array
{
    $eligibleSubtotal = (int)$quote['eligible_subtotal'];
    $utensilAmount = (int)$quote['utensil_amount'];
    $subtotal = (int)$quote['subtotal'];

    if (!$isMember) {
        if ($redeemPoints) {
            throw new TbOrderError('Only signed-in members can redeem reward points.', 'MEMBER_ONLY_REWARD', 422);
        }
        return [
            'eligible_subtotal' => $eligibleSubtotal,
            'utensil_amount' => $utensilAmount,
            'subtotal' => $subtotal,
            'member_discount_amount' => 0,
            'after_member_discount' => $eligibleSubtotal,
            'available_points' => 0,
            'can_redeem' => false,
            'redeem_applied' => false,
            'points_spent' => 0,
            'points_discount_amount' => 0,
            'eligible_payable' => $eligibleSubtotal,
            'points_earned' => 0,
            'discount_amount' => 0,
            'discount_type' => 'none',
            'total_amount' => $subtotal,
            'pricing_version' => 3,
        ];
    }

    $memberDiscount = intdiv($eligibleSubtotal + 5, 10);
    $afterMemberDiscount = $eligibleSubtotal - $memberDiscount;
    $canRedeem = ($availablePoints >= TB_POINTS_REDEEM_COST && $afterMemberDiscount >= TB_POINTS_REDEEM_VALUE_NTD);

    $pointsSpent = 0;
    $pointsDiscount = 0;
    if ($redeemPoints) {
        if ($availablePoints < TB_POINTS_REDEEM_COST) {
            throw new TbOrderError('Not enough reward points. You need at least 10 points to redeem NT$30 off.', 'INSUFFICIENT_POINTS', 422);
        }
        if ($afterMemberDiscount < TB_POINTS_REDEEM_VALUE_NTD) {
            throw new TbOrderError('Eligible food and drinks subtotal after member discount must be at least NT$30 to redeem points.', 'REDEMPTION_MIN_NOT_MET', 422);
        }
        $pointsSpent = TB_POINTS_REDEEM_COST;
        $pointsDiscount = TB_POINTS_REDEEM_VALUE_NTD;
    }

    $eligiblePayable = $afterMemberDiscount - $pointsDiscount;
    $pointsEarned = intdiv($eligiblePayable, TB_POINTS_EARN_UNIT_NTD) * TB_POINTS_EARN_PER_UNIT;
    $discountAmount = $memberDiscount + $pointsDiscount;
    $totalAmount = $eligiblePayable + $utensilAmount;

    if ($memberDiscount > 0 && $pointsDiscount > 0) {
        $discountType = 'member_and_points';
    } elseif ($memberDiscount > 0) {
        $discountType = 'member';
    } elseif ($pointsDiscount > 0) {
        $discountType = 'points';
    } else {
        $discountType = 'none';
    }

    return [
        'eligible_subtotal' => $eligibleSubtotal,
        'utensil_amount' => $utensilAmount,
        'subtotal' => $subtotal,
        'member_discount_amount' => $memberDiscount,
        'after_member_discount' => $afterMemberDiscount,
        'available_points' => $availablePoints,
        'can_redeem' => $canRedeem,
        'redeem_applied' => $pointsSpent > 0,
        'points_spent' => $pointsSpent,
        'points_discount_amount' => $pointsDiscount,
        'eligible_payable' => $eligiblePayable,
        'points_earned' => $pointsEarned,
        'discount_amount' => $discountAmount,
        'discount_type' => $discountType,
        'total_amount' => $totalAmount,
        'pricing_version' => 3,
    ];
}

function tb_fetch_order_receipt(PDO $pdo, int $orderId, bool $idempotentReplay = false): array
{
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        throw new RuntimeException('Order receipt not found.');
    }

    $itemStmt = $pdo->prepare(
        'SELECT food_item_id AS id, food_name AS name, unit_price, quantity,
                drink_food_item_id AS drink_id, drink_name, drink_upgrade_unit_price, drink_choice
         FROM order_items WHERE order_id = ? ORDER BY id ASC'
    );
    $itemStmt->execute([$orderId]);
    $items = [];
    foreach ($itemStmt->fetchAll() as $oi) {
        $items[] = [
            'id' => $oi['id'] !== null ? (int)$oi['id'] : null,
            'name' => (string)$oi['name'],
            'unit_price' => tb_whole_price($oi['unit_price']),
            'quantity' => (int)$oi['quantity'],
            'drink_id' => $oi['drink_id'] !== null ? (int)$oi['drink_id'] : null,
            'drink_name' => $oi['drink_name'],
            'drink_upgrade_unit_price' => tb_whole_price($oi['drink_upgrade_unit_price']),
            'drink_choice' => $oi['drink_choice'],
        ];
    }

    $toolStmt = $pdo->prepare('SELECT code, name, unit_price, quantity FROM order_utensils WHERE order_id = ? ORDER BY code ASC');
    $toolStmt->execute([$orderId]);
    $utensils = [];
    foreach ($toolStmt->fetchAll() as $u) {
        $utensils[] = [
            'code' => (string)$u['code'],
            'name' => (string)$u['name'],
            'unit_price' => tb_whole_price($u['unit_price']),
            'quantity' => (int)$u['quantity'],
        ];
    }

    $pickupLocal = '';
    if (!empty($order['pickup_time'])) {
        $pickupLocal = (new DateTimeImmutable((string)$order['pickup_time'], new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(TIDEBITES_TIMEZONE))
            ->format('Y-m-d H:i');
    }

    $memberId = $order['member_id'] !== null ? (int)$order['member_id'] : null;
    $pointsAfter = $memberId !== null ? tb_member_points_balance($pdo, $memberId, false) : null;
    $cancelMeta = tidebites_order_cancel_meta($order);

    return [
        'order_id' => (int)$order['id'],
        'customer_name' => (string)($order['customer_name'] ?? ''),
        'phone' => (string)($order['phone'] ?? ''),
        'delivery_location' => (string)$order['delivery_location'],
        'notes' => (string)($order['notes'] ?? ''),
        'pickup_time' => $pickupLocal,
        'is_preorder' => $cancelMeta['is_preorder'],
        'order_status' => $cancelMeta['order_status'],
        'points_credited' => (int)($order['points_credited'] ?? 1) === 1,
        'can_cancel' => $cancelMeta['can_cancel'],
        'cancel_deadline' => $cancelMeta['cancel_deadline'],
        'items' => $items,
        'utensils' => $utensils,
        'eligible_subtotal' => tb_whole_price($order['eligible_subtotal']),
        'subtotal' => tb_whole_price($order['subtotal']),
        'drink_upgrade_amount' => tb_whole_price($order['drink_upgrade_amount']),
        'utensil_amount' => tb_whole_price($order['utensil_amount']),
        'member_discount_amount' => tb_whole_price($order['member_discount_amount']),
        'points_discount_amount' => tb_whole_price($order['points_discount_amount']),
        'points_spent' => (int)$order['points_spent'],
        'points_earned' => (int)$order['points_earned'],
        'discount_amount' => tb_whole_price($order['discount_amount']),
        'discount_type' => (string)$order['discount_type'],
        'total_amount' => tb_whole_price($order['total_amount']),
        'pricing_version' => (int)$order['pricing_version'],
        'order_type' => $memberId !== null ? 'member' : 'guest',
        'points_balance_after' => $pointsAfter,
        'idempotent_replay' => $idempotentReplay,
    ];
}

/**
 * Atomically cancel a member's own order (P20 & P21):
 * - Fixed lock order: 1) member_points_accounts FOR UPDATE -> 2) orders FOR UPDATE.
 * - Verifies ownership, 'placed' status, and >= 24 hours before pickup time.
 * - Refunds any points_spent with a single 'reversal' ledger entry (guarded by UNIQUE(order_id, event_type)).
 * - Never credits pending preorder points_earned.
 */
function tb_cancel_member_order(PDO $pdo, int $memberId, int $orderId, ?DateTimeImmutable $now = null): array
{
    $pdo->beginTransaction();
    try {
        $currentBalance = tb_member_points_balance($pdo, $memberId, true);

        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND member_id = ? FOR UPDATE');
        $stmt->execute([$orderId, $memberId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new TbOrderError('Order not found.', 'ORDER_NOT_FOUND', 404);
        }

        $status = (string)($order['order_status'] ?? 'placed');
        if ($status === 'cancelled') {
            throw new TbOrderError('This order has already been cancelled.', 'ORDER_ALREADY_CANCELLED', 409);
        }
        if ($status === 'completed') {
            throw new TbOrderError('Completed orders cannot be cancelled.', 'ORDER_ALREADY_COMPLETED', 409);
        }
        if ($status === 'no_show') {
            throw new TbOrderError('No Show orders cannot be cancelled.', 'ORDER_NO_SHOW', 409);
        }

        $cancelMeta = tidebites_order_cancel_meta($order, $now);
        if (!$cancelMeta['can_cancel']) {
            throw new TbOrderError(
                $cancelMeta['cancel_reason'] ?: 'This order can no longer be cancelled.',
                'CANCEL_DEADLINE_PASSED',
                422
            );
        }

        $upd = $pdo->prepare(
            "UPDATE orders
             SET order_status = 'cancelled', cancelled_at = UTC_TIMESTAMP()
             WHERE id = ? AND member_id = ? AND order_status = 'placed'"
        );
        $upd->execute([$orderId, $memberId]);
        if ($upd->rowCount() !== 1) {
            throw new TbOrderError('This order can no longer be cancelled.', 'ORDER_STATUS_CONFLICT', 409);
        }

        $pointsSpent = (int)($order['points_spent'] ?? 0);
        $pointsRefunded = 0;
        $newBalance = $currentBalance;

        if ($pointsSpent > 0) {
            $checkRev = $pdo->prepare(
                "SELECT COUNT(*) FROM member_points_ledger WHERE order_id = ? AND event_type = 'reversal'"
            );
            $checkRev->execute([$orderId]);
            if ((int)$checkRev->fetchColumn() === 0) {
                $newBalance = $currentBalance + $pointsSpent;
                $ledger = $pdo->prepare(
                    'INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $ledger->execute([
                    $memberId,
                    $orderId,
                    'reversal',
                    $pointsSpent,
                    $newBalance,
                    'Refunded ' . $pointsSpent . ' pts from cancelled Order #' . $orderId,
                ]);
                $updPts = $pdo->prepare('UPDATE member_points_accounts SET balance = ? WHERE member_id = ?');
                $updPts->execute([$newBalance, $memberId]);
                $pointsRefunded = $pointsSpent;
            }
        }

        $pdo->commit();

        return [
            'order_id' => $orderId,
            'order_status' => 'cancelled',
            'points_refunded' => $pointsRefunded,
            'points_balance_after' => $newBalance,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Lock the points account before the order, matching the member cancellation path. */
function tb_admin_lock_order(PDO $pdo, int $orderId): array
{
    $peek = $pdo->prepare('SELECT member_id FROM orders WHERE id = ?');
    $peek->execute([$orderId]);
    $row = $peek->fetch();
    if (!$row) throw new TbOrderError('Order not found.', 'ORDER_NOT_FOUND', 404);

    $memberId = $row['member_id'] === null ? null : (int)$row['member_id'];
    $balance = $memberId !== null ? tb_member_points_balance($pdo, $memberId, true) : null;
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) throw new TbOrderError('Order not found.', 'ORDER_NOT_FOUND', 404);
    if ($order['member_id'] !== $row['member_id']) {
        throw new TbOrderError('Order changed concurrently. Please refresh and try again.', 'ORDER_STATUS_CONFLICT', 409);
    }
    return [$order, $memberId, $balance];
}

function tb_admin_mark_no_show(PDO $pdo, int $orderId): array
{
    $pdo->beginTransaction();
    try {
        [$order, $memberId, $balance] = tb_admin_lock_order($pdo, $orderId);
        if ($order['order_status'] !== 'placed') {
            throw new TbOrderError('Only Placed orders can be marked as No Show.', 'ORDER_STATUS_CONFLICT', 409);
        }

        $update = $pdo->prepare("UPDATE orders SET order_status = 'no_show', no_show_at = UTC_TIMESTAMP()
            WHERE id = ? AND order_status = 'placed' AND pickup_time < UTC_TIMESTAMP()");
        $update->execute([$orderId]);
        if ($update->rowCount() !== 1) {
            throw new TbOrderError('The scheduled pickup time must have passed before marking No Show.', 'PICKUP_NOT_PASSED', 422);
        }

        $refunded = $recovered = $shortfall = 0;
        if ($memberId !== null) {
            $refunded = (int)$order['points_spent'];
            $credited = (int)$order['points_credited'] === 1 ? (int)$order['points_earned'] : 0;
            $ledger = $pdo->prepare('INSERT INTO member_points_ledger
                (member_id, order_id, event_type, points_delta, balance_after, note, unrecovered_points)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            if ($refunded > 0) {
                $balance += $refunded;
                $ledger->execute([$memberId, $orderId, 'reversal', $refunded, $balance,
                    "Refunded $refunded redeemed pts from No Show Order #$orderId", 0]);
            }
            if ($credited > 0) {
                $recovered = min($credited, $balance);
                $shortfall = $credited - $recovered;
                $balance -= $recovered;
                $note = "Recovered $recovered of $credited awarded pts from No Show Order #$orderId";
                if ($shortfall > 0) $note .= " ($shortfall pts could not be recovered)";
                $ledger->execute([$memberId, $orderId, 'clawback', -$recovered, $balance, $note, $shortfall]);
            }
            if ($refunded > 0 || $recovered > 0) {
                $points = $pdo->prepare('UPDATE member_points_accounts SET balance = ? WHERE member_id = ?');
                $points->execute([$balance, $memberId]);
            }
        }

        $pdo->commit();
        return ['points_refunded' => $refunded, 'points_recovered' => $recovered, 'points_unrecovered' => $shortfall];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Atomically mark an order as manually completed by an admin (P20 & P21 addendum):
 * - Never completes a cancelled order.
 * - Idempotent if already completed (never double-credits points).
 * - If member preorder has pending points (points_credited = 0 && points_earned > 0),
 *   credits member_points_accounts and inserts 'earn' into member_points_ledger in the same transaction.
 */
function tb_admin_complete_order(PDO $pdo, int $orderId): array
{
    $pdo->beginTransaction();
    try {
        [$order, $memberId, $currentBalance] = tb_admin_lock_order($pdo, $orderId);

        $status = (string)($order['order_status'] ?? 'placed');
        if ($status === 'cancelled') {
            throw new TbOrderError('Cancelled orders cannot be marked as completed.', 'ORDER_CANCELLED', 409);
        }
        if ($status === 'no_show') {
            throw new TbOrderError('No Show orders cannot be marked as completed.', 'ORDER_NO_SHOW', 409);
        }
        if ($status === 'completed') {
            $pdo->commit();
            return [
                'order_id' => $orderId,
                'order_status' => 'completed',
                'already_completed' => true,
                'points_credited_now' => 0,
                'points_balance_after' => $currentBalance,
            ];
        }

        $pointsEarned = (int)($order['points_earned'] ?? 0);
        $alreadyCredited = (int)($order['points_credited'] ?? 1) === 1;
        $shouldCredit = ($memberId !== null && !$alreadyCredited && $pointsEarned > 0);
        $pointsCreditedNow = 0;
        $newBalance = $currentBalance;

        $upd = $pdo->prepare(
            "UPDATE orders
             SET order_status = 'completed',
                 completed_at = UTC_TIMESTAMP(),
                 points_credited = 1,
                 points_credited_at = CASE WHEN points_credited = 0 AND points_earned > 0 THEN UTC_TIMESTAMP() ELSE points_credited_at END
             WHERE id = ? AND order_status = 'placed'"
        );
        $upd->execute([$orderId]);
        if ($upd->rowCount() !== 1) {
            throw new TbOrderError('Order status changed concurrently. Please refresh and try again.', 'ORDER_STATUS_CONFLICT', 409);
        }

        if ($shouldCredit) {
            $checkEarn = $pdo->prepare(
                "SELECT COUNT(*) FROM member_points_ledger WHERE order_id = ? AND event_type = 'earn'"
            );
            $checkEarn->execute([$orderId]);
            if ((int)$checkEarn->fetchColumn() === 0) {
                $newBalance = (int)$currentBalance + $pointsEarned;
                $ledger = $pdo->prepare(
                    'INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $ledger->execute([
                    $memberId,
                    $orderId,
                    'earn',
                    $pointsEarned,
                    $newBalance,
                    'Earned ' . $pointsEarned . ($pointsEarned === 1 ? ' pt' : ' pts') . ' from completed Preorder #' . $orderId,
                ]);
                $updPts = $pdo->prepare('UPDATE member_points_accounts SET balance = ? WHERE member_id = ?');
                $updPts->execute([$newBalance, $memberId]);
                $pointsCreditedNow = $pointsEarned;
            }
        }

        $pdo->commit();

        return [
            'order_id' => $orderId,
            'order_status' => 'completed',
            'already_completed' => false,
            'points_credited_now' => $pointsCreditedNow,
            'points_balance_after' => $newBalance,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
