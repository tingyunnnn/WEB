<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['GET']);
admin_require();
require dirname(__DIR__) . '/includes/orders.php';

$search = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 150)) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
if (!in_array($statusFilter, ['', 'placed', 'preorder', 'completed', 'cancelled'], true)) {
    $statusFilter = '';
}
$pageInput = $_GET['page'] ?? '1';
$page = is_string($pageInput) && preg_match('/\A[1-9][0-9]{0,6}\z/', $pageInput) ? (int)$pageInput : 1;

$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = "(id=? OR customer_name LIKE ? ESCAPE '!' OR phone LIKE ? ESCAPE '!' OR delivery_location LIKE ? ESCAPE '!')";
    $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
    $params = array_merge($params, [ctype_digit($search) && strlen($search) <= 10 && (int)$search <= 4294967295 ? (int)$search : 0, $pattern, $pattern, $pattern]);
}
if ($statusFilter === 'preorder') {
    $conditions[] = "is_preorder = 1 AND order_status = 'placed'";
} elseif ($statusFilter !== '') {
    $conditions[] = 'order_status = ?';
    $params[] = $statusFilter;
}
$where = $conditions ? (' WHERE ' . implode(' AND ', $conditions)) : '';

$pdo = tidebites_pdo();
$count = $pdo->prepare('SELECT COUNT(*) FROM orders' . $where);
$count->execute($params);
$total = (int)$count->fetchColumn();
$pages = max(1, (int)ceil($total / 20));
$page = min($page, $pages);

$query = $pdo->prepare(
    'SELECT id, member_id, customer_name, phone, delivery_location, pickup_time,
            is_preorder, order_status, points_earned, points_credited,
            discount_amount, discount_type, total_amount, created_at, cancelled_at, completed_at
     FROM orders' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 20 OFFSET ' . (($page - 1) * 20)
);
$query->execute($params);
$orders = $query->fetchAll();

$pageTitle = 'Orders';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-heading">
  <div>
    <p class="eyebrow">Fresh from campus</p>
    <h1>Orders</h1>
    <p class="muted">Track same-day pickups, member advance preorders, completed pickups, and cancelled orders.</p>
  </div>
  <span class="deck-chip">Pickup confirmation enabled</span>
</div>
<section class="menu-panel orders-panel">
  <form method="get" action="<?= e(admin_url('orders/index.php')) ?>" class="order-search">
    <div class="field">
      <label for="q">Search orders</label>
      <input type="search" id="q" name="q" maxlength="150" value="<?= e($search) ?>" placeholder="Order ID, name, phone or delivery location">
    </div>
    <div class="field order-status-filter">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value=""<?= $statusFilter === '' ? ' selected' : '' ?>>All orders</option>
        <option value="placed"<?= $statusFilter === 'placed' ? ' selected' : '' ?>>Active (Placed)</option>
        <option value="preorder"<?= $statusFilter === 'preorder' ? ' selected' : '' ?>>Active Preorders</option>
        <option value="completed"<?= $statusFilter === 'completed' ? ' selected' : '' ?>>Completed</option>
        <option value="cancelled"<?= $statusFilter === 'cancelled' ? ' selected' : '' ?>>Cancelled</option>
      </select>
    </div>
    <button type="submit" class="button primary">Filter</button>
    <a href="<?= e(admin_url('orders/index.php')) ?>">Reset</a>
  </form>
  <div class="list-caption">
    <p><strong><?= $total ?></strong> <?= $total === 1 ? 'order' : 'orders' ?><?= ($search !== '' || $statusFilter !== '') ? ' found' : '' ?></p>
    <span>Newest first · Asia/Taipei (UTC+08:00)</span>
  </div>
<?php if (!$orders): ?>
  <div class="empty-state ocean-empty">
    <img src="<?= e(admin_base()) ?>assets/images/submarine1.png" alt="">
    <p class="eyebrow">All quiet on the coast</p>
    <h2><?= ($search === '' && $statusFilter === '') ? 'No orders yet' : 'No matching orders' ?></h2>
    <p><?= ($search === '' && $statusFilter === '') ? 'When a campus order arrives, you will find it here.' : 'Try a different filter, name, phone number or order ID.' ?></p>
  </div>
<?php else: ?>
  <div class="order-list">
<?php foreach ($orders as $order): ?>
<?php
$hasDiscount = admin_cents($order['discount_amount']) > 0;
$isLegacyDiscount = $hasDiscount && $order['discount_type'] === 'legacy';
$isMemberOrder = $order['member_id'] !== null;
$isPreorder = (int)($order['is_preorder'] ?? 0) === 1;
$orderStatus = (string)($order['order_status'] ?? 'placed');
$isCancelled = $orderStatus === 'cancelled';
$isCompleted = $orderStatus === 'completed';
$discountLabels = [
    'legacy' => 'Historical student discount',
    'member' => 'Member 10% off',
    'points' => 'Points redeemed',
    'member_and_points' => 'Member 10% + Points',
];
$discountBadgeText = $discountLabels[$order['discount_type']] ?? ('Discount (' . $order['discount_type'] . ')');
$cardClasses = 'order-card';
if ($isCancelled) $cardClasses .= ' is-cancelled';
elseif ($isCompleted) $cardClasses .= ' is-completed';
elseif ($isPreorder) $cardClasses .= ' is-preorder';
if ($isLegacyDiscount && !$isCancelled) $cardClasses .= ' needs-id-check';
?>
    <article class="<?= e($cardClasses) ?>" data-order-id="<?= e($order['id']) ?>" data-order-status="<?= e($orderStatus) ?>">
      <div class="order-card-heading">
        <h2>Order #<?= e($order['id']) ?></h2>
        <div class="order-badges">
          <?php if ($isCancelled): ?>
            <span class="order-status-badge is-cancelled">Cancelled · Do not prepare</span>
          <?php elseif ($isCompleted): ?>
            <span class="order-status-badge is-completed">Completed</span>
          <?php else: ?>
            <span class="order-status-badge is-placed">Placed</span>
          <?php endif; ?>
          <?php if ($isPreorder): ?>
            <span class="order-status-badge is-preorder">Advance Preorder</span>
          <?php endif; ?>
          <span class="order-type-badge <?= $isMemberOrder ? 'is-member' : 'is-guest' ?>"><?= $isMemberOrder ? 'Member Order' : 'Guest Order' ?></span>
          <?php if ($isLegacyDiscount): ?>
            <span class="id-check-badge is-required"><?= e($discountBadgeText) ?></span>
          <?php elseif ($hasDiscount): ?>
            <span class="id-check-badge is-member-discount"><?= e($discountBadgeText) ?></span>
          <?php endif; ?>
        </div>
        <span class="order-amount"><?= e(admin_money(admin_cents($order['total_amount']))) ?></span>
      </div>
      <dl class="order-facts">
        <div><dt>Customer</dt><dd><?= e(admin_optional($order['customer_name'])) ?></dd></div>
        <div><dt>Phone</dt><dd><?= e(admin_optional($order['phone'])) ?></dd></div>
        <div><dt>Delivery Location</dt><dd><?= e($order['delivery_location']) ?></dd></div>
        <div><dt>Pickup Date &amp; Time · Taipei</dt><dd><strong><?= e(admin_pickup_time($order['pickup_time'])) ?></strong></dd></div>
        <div><dt>Order Date · Taipei</dt><dd><?= e(admin_order_time($order['created_at'])) ?></dd></div>
      </dl>
      <a class="button" href="<?= e(admin_url('orders/detail.php?id=' . $order['id'])) ?>" aria-label="View details for order <?= e($order['id']) ?>">View Details <span aria-hidden="true">→</span></a>
    </article>
<?php endforeach; ?>
  </div>
  <nav class="order-pagination" aria-label="Order pages">
    <?php if ($page > 1): ?><a class="button" href="?<?= e(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="button" href="?<?= e(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?>
  </nav>
<?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
