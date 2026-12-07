<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['GET']);
admin_require();
require dirname(__DIR__) . '/includes/orders.php';

$search = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 150)) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
if (!in_array($statusFilter, ['', 'placed', 'preorder', 'completed', 'cancelled', 'no_show'], true)) {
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
$statsRow = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(order_status = 'placed'), 0) AS active_count,
            COALESCE(SUM(order_status = 'completed'), 0) AS completed_count,
            COALESCE(SUM(order_status = 'no_show'), 0) AS no_show_count
     FROM orders"
)->fetch();
$totalAll = (int)($statsRow['total'] ?? 0);
$activeAll = (int)($statsRow['active_count'] ?? 0);
$completedAll = (int)($statsRow['completed_count'] ?? 0);
$noShowAll = (int)($statsRow['no_show_count'] ?? 0);

$count = $pdo->prepare('SELECT COUNT(*) FROM orders' . $where);
$count->execute($params);
$total = (int)$count->fetchColumn();
$pages = max(1, (int)ceil($total / 20));
$page = min($page, $pages);

$query = $pdo->prepare(
    'SELECT id, member_id, customer_name, phone, delivery_location, notes, pickup_time,
            is_preorder, order_status,
            subtotal, discount_amount, member_discount_amount, points_discount_amount,
            drink_upgrade_amount, utensil_amount, total_amount,
            points_spent, points_earned, points_credited,
            discount_type, pricing_version,
            created_at, cancelled_at, completed_at, no_show_at
     FROM orders' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 20 OFFSET ' . (($page - 1) * 20)
);
$query->execute($params);
$orders = $query->fetchAll();

// Batch-load items and utensils for orders on the current page so rows expand inline without N+1 queries.
$itemsByOrder = [];
$utensilsByOrder = [];
if ($orders) {
    $orderIds = array_map(static fn(array $o): int => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $itemStmt = $pdo->prepare(
        "SELECT order_id, food_name, unit_price, quantity, drink_name, drink_choice, drink_upgrade_unit_price
         FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC"
    );
    $itemStmt->execute($orderIds);
    foreach ($itemStmt->fetchAll() as $row) {
        $itemsByOrder[(int)$row['order_id']][] = $row;
    }

    $toolStmt = $pdo->prepare(
        "SELECT order_id, name, unit_price, quantity
         FROM order_utensils WHERE order_id IN ($placeholders) ORDER BY code ASC"
    );
    $toolStmt->execute($orderIds);
    foreach ($toolStmt->fetchAll() as $row) {
        $utensilsByOrder[(int)$row['order_id']][] = $row;
    }
}

$flashError = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_error']);

$hasFilters = ($search !== '' || $statusFilter !== '');
$pageTitle = 'Orders';
require dirname(__DIR__) . '/includes/header.php';
?>
<?php if ($flashError): ?>
<div class="notice error" role="alert"><?= e($flashError) ?></div>
<?php endif; ?>

<div class="page-heading">
  <div>
    <h1>Orders</h1>
  </div>
</div>

<section class="stats order-stats" aria-label="Order statistics">
  <div><span>Total Orders</span><strong><?= e((string)$totalAll) ?></strong></div>
  <div class="stat-order-active"><span><i class="dot pending" aria-hidden="true"></i> Active</span><strong><?= e((string)$activeAll) ?></strong></div>
  <div class="stat-order-completed"><span><i class="dot active" aria-hidden="true"></i> Completed</span><strong><?= e((string)$completedAll) ?></strong></div>
  <div class="stat-order-no-show"><span><i class="dot no-show" aria-hidden="true"></i> No Show</span><strong><?= e((string)$noShowAll) ?></strong></div>
</section>

<section class="menu-panel orders-panel" aria-label="Orders list">
  <form method="get" action="<?= e(admin_url('orders/index.php')) ?>" class="filters orders-filters">
    <div class="field search-field">
      <label for="q">Search orders</label>
      <input type="search" id="q" name="q" maxlength="150" value="<?= e($search) ?>" placeholder="Order ID, customer, phone or location">
    </div>
    <div class="field">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value=""<?= $statusFilter === '' ? ' selected' : '' ?>>All orders</option>
        <option value="placed"<?= $statusFilter === 'placed' ? ' selected' : '' ?>>Active (Placed)</option>
        <option value="preorder"<?= $statusFilter === 'preorder' ? ' selected' : '' ?>>Active Preorders</option>
        <option value="completed"<?= $statusFilter === 'completed' ? ' selected' : '' ?>>Completed</option>
        <option value="cancelled"<?= $statusFilter === 'cancelled' ? ' selected' : '' ?>>Cancelled</option>
        <option value="no_show"<?= $statusFilter === 'no_show' ? ' selected' : '' ?>>No Show</option>
      </select>
    </div>
    <button type="submit" class="button">Apply Filters</button>
    <a class="clear-filters" href="<?= e(admin_url('orders/index.php')) ?>">Reset</a>
  </form>

<?php if (!$orders): ?>
  <div class="empty-state ocean-empty">
    <img src="<?= e(admin_base()) ?>assets/images/submarine1.png" alt="">
    <h2><?= $hasFilters ? 'No matching orders' : 'No orders yet' ?></h2>
    <p><?= $hasFilters ? 'Try another search term or clear your filters.' : 'Incoming campus orders will appear here.' ?></p>
  </div>
<?php else: ?>
  <div class="table-labels orders-table-labels" aria-hidden="true">
    <span>Order</span>
    <span>Customer</span>
    <span>Pickup Time</span>
    <span>Total</span>
    <span>Status</span>
    <span></span>
  </div>
  <div class="deck-list orders-table-list">
<?php foreach ($orders as $order): ?>
<?php
$oid = (int)$order['id'];
$hasDiscount = admin_cents($order['discount_amount']) > 0;
$memberDiscountCents = admin_cents((string)($order['member_discount_amount'] ?? '0.00'));
$pointsDiscountCents = admin_cents((string)($order['points_discount_amount'] ?? '0.00'));
$pointsSpent = (int)($order['points_spent'] ?? 0);
$pointsEarned = (int)($order['points_earned'] ?? 0);
$pointsCredited = (int)($order['points_credited'] ?? 1) === 1;
$isLegacyDiscount = $hasDiscount && $order['discount_type'] === 'legacy';
$isMemberOrder = $order['member_id'] !== null;
$isPreorder = (int)($order['is_preorder'] ?? 0) === 1;
$orderStatus = (string)($order['order_status'] ?? 'placed');
$isCancelled = $orderStatus === 'cancelled';
$isCompleted = $orderStatus === 'completed';
$isNoShow = $orderStatus === 'no_show';
$items = $itemsByOrder[$oid] ?? [];
$utensils = $utensilsByOrder[$oid] ?? [];

$confirmMessage = $isMemberOrder && !$pointsCredited && $pointsEarned > 0
    ? 'Confirm pickup is completed for Order #' . $oid . '? This will mark the order as Completed and credit +' . $pointsEarned . ($pointsEarned === 1 ? ' reward point' : ' reward points') . ' to the member.'
    : 'Confirm pickup is completed for Order #' . $oid . '? This will mark the order as Completed.';

$rowClasses = 'deck-list-item order-item';
if ($isCancelled) $rowClasses .= ' is-cancelled';
elseif ($isCompleted) $rowClasses .= ' is-completed';
elseif ($isNoShow) $rowClasses .= ' is-no-show';
elseif ($isPreorder) $rowClasses .= ' is-preorder';
if ($isLegacyDiscount && !$isCancelled) $rowClasses .= ' needs-id-check';
$detailId = 'order-detail-' . $oid;
?>
    <article class="<?= e($rowClasses) ?>" data-order-id="<?= e((string)$oid) ?>" data-order-status="<?= e($orderStatus) ?>">
      <div class="deck-row order-row">
        <div class="order-col-id">
          <span class="mobile-label">Order</span>
          <strong>#<?= e((string)$oid) ?></strong>
        </div>
        <div class="order-col-customer">
          <span class="mobile-label">Customer</span>
          <span class="row-primary-text"><?= e(admin_optional($order['customer_name'])) ?></span>
          <small class="row-sub-text"><?= $isMemberOrder ? 'Member' : 'Guest' ?></small>
        </div>
        <div class="order-col-pickup">
          <span class="mobile-label">Pickup Time</span>
          <span class="row-primary-text"><?= e(admin_pickup_time($order['pickup_time'])) ?></span>
        </div>
        <div class="order-col-amount">
          <span class="mobile-label">Total</span>
          <strong class="order-amount-cell"><?= e(admin_money(admin_cents($order['total_amount']))) ?></strong>
        </div>
        <div class="order-col-status">
          <span class="mobile-label">Status</span>
          <div class="row-status-stack">
            <?php if ($isCancelled): ?>
              <span class="order-status-badge is-cancelled">Cancelled</span>
            <?php elseif ($isNoShow): ?>
              <span class="order-status-badge is-no-show">No Show</span>
            <?php elseif ($isCompleted): ?>
              <span class="order-status-badge is-completed">Completed</span>
            <?php else: ?>
              <span class="order-status-badge is-placed">Placed</span>
            <?php endif; ?>
            <?php if ($isPreorder && !$isCancelled): ?>
              <span class="order-status-badge is-preorder">Preorder</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="order-col-toggle">
          <button type="button" class="deck-triangle-btn" data-expand-target="<?= e($detailId) ?>" aria-expanded="false" aria-controls="<?= e($detailId) ?>" aria-label="Toggle details for order #<?= e((string)$oid) ?>">
            <span class="expand-chevron" aria-hidden="true">▾</span>
          </button>
        </div>
      </div>

      <div id="<?= e($detailId) ?>" class="deck-row-detail" hidden>
        <?php if ($isCancelled): ?>
        <div class="notice error order-cancelled-alert" role="status">
          <strong>Cancelled Order — Do Not Prepare</strong>
          <p>Cancelled by member<?= !empty($order['cancelled_at']) ? ' on ' . e(admin_order_time((string)$order['cancelled_at'])) . ' (Taipei)' : '' ?>.<?php if ($pointsSpent > 0): ?> <?= e((string)$pointsSpent) ?> redeemed points were refunded.<?php endif; ?> Cannot be marked as completed.</p>
        </div>
        <?php endif; ?>

        <div class="inline-detail-grid">
          <div class="inline-detail-block">
            <h3 class="inline-detail-title">Order Information</h3>
            <dl class="inline-facts">
              <div>
                <dt>Status &amp; Type</dt>
                <dd class="order-badges">
                  <?php if ($isCancelled): ?>
                    <span class="order-status-badge is-cancelled">Cancelled · Do not prepare</span>
                  <?php elseif ($isNoShow): ?>
                    <span class="order-status-badge is-no-show">No Show</span>
                  <?php elseif ($isCompleted): ?>
                    <span class="order-status-badge is-completed">Completed</span>
                  <?php else: ?>
                    <span class="order-status-badge is-placed">Placed</span>
                  <?php endif; ?>
                  <?php if ($isPreorder): ?>
                    <span class="order-status-badge is-preorder">Advance Preorder</span>
                  <?php endif; ?>
                  <span class="order-type-badge <?= $isMemberOrder ? 'is-member' : 'is-guest' ?>"><?= $isMemberOrder ? 'Member Order' : 'Guest Order' ?></span>
                </dd>
              </div>
              <div><dt>Customer</dt><dd><?= e(admin_optional($order['customer_name'])) ?></dd></div>
              <div><dt>Phone</dt><dd><?= e(admin_optional($order['phone'])) ?></dd></div>
              <div><dt>Pickup Location</dt><dd><?= e($order['delivery_location']) ?></dd></div>
              <div><dt>Pickup Time (Taipei)</dt><dd><strong><?= e(admin_pickup_time($order['pickup_time'])) ?></strong></dd></div>
              <div><dt>Ordered At (Taipei)</dt><dd><?= e(admin_order_time($order['created_at'])) ?></dd></div>
              <?php if ($isCompleted && !empty($order['completed_at'])): ?>
              <div><dt>Completed At (Taipei)</dt><dd><?= e(admin_order_time((string)$order['completed_at'])) ?></dd></div>
              <?php endif; ?>
              <?php if ($isNoShow && !empty($order['no_show_at'])): ?>
              <div><dt>No Show At (Taipei)</dt><dd><?= e(admin_order_time((string)$order['no_show_at'])) ?></dd></div>
              <?php endif; ?>
              <?php if ($isCancelled && !empty($order['cancelled_at'])): ?>
              <div><dt>Cancelled At (Taipei)</dt><dd><?= e(admin_order_time((string)$order['cancelled_at'])) ?></dd></div>
              <?php endif; ?>
              <div><dt>Notes</dt><dd class="order-notes"><?= e($order['notes'] === null || trim((string)$order['notes']) === '' ? 'No notes provided.' : (string)$order['notes']) ?></dd></div>
            </dl>
          </div>

          <div class="inline-detail-block">
            <h3 class="inline-detail-title">Items &amp; Totals</h3>
            <div class="inline-order-items">
              <?php foreach ($items as $item): ?>
              <div class="inline-order-line">
                <div>
                  <strong><?= e($item['food_name']) ?> × <?= e((string)$item['quantity']) ?></strong>
                  <?php if ($item['drink_choice'] !== null): ?>
                  <small>Drink: <?= e($item['drink_name'] ?? 'No Drink') ?><?= admin_cents($item['drink_upgrade_unit_price']) > 0 ? ' (+' . e(admin_money(admin_cents($item['drink_upgrade_unit_price']))) . ' each)' : '' ?></small>
                  <?php endif; ?>
                </div>
                <span><?= e(admin_money((admin_cents($item['unit_price']) + admin_cents($item['drink_upgrade_unit_price'])) * (int)$item['quantity'])) ?></span>
              </div>
              <?php endforeach; ?>
              <?php foreach ($utensils as $u): ?>
              <div class="inline-order-line is-utensil">
                <div><strong><?= e($u['name']) ?> × <?= e((string)$u['quantity']) ?></strong><small>Utensil</small></div>
                <span><?= e(admin_money(admin_cents($u['unit_price']) * (int)$u['quantity'])) ?></span>
              </div>
              <?php endforeach; ?>
              <?php if (!$items): ?><p class="muted">No order items recorded.</p><?php endif; ?>
            </div>

            <dl class="inline-totals">
              <div><dt>Subtotal</dt><dd><?= e(admin_money(admin_cents($order['subtotal']))) ?></dd></div>
              <?php if ($isLegacyDiscount): ?>
                <div><dt>Historical student discount</dt><dd>−<?= e(admin_money(admin_cents($order['discount_amount']))) ?></dd></div>
              <?php else: ?>
                <?php if ($memberDiscountCents > 0): ?>
                  <div><dt>Member Discount (10%)</dt><dd>−<?= e(admin_money($memberDiscountCents)) ?></dd></div>
                <?php endif; ?>
                <?php if ($pointsDiscountCents > 0): ?>
                  <div><dt>Points Redeemed (<?= e((string)$pointsSpent) ?> pts<?= ($isCancelled || $isNoShow) ? ' · Refunded' : '' ?>)</dt><dd>−<?= e(admin_money($pointsDiscountCents)) ?></dd></div>
                <?php endif; ?>
                <?php if ($hasDiscount && $memberDiscountCents === 0 && $pointsDiscountCents === 0): ?>
                  <div><dt>Discount (<?= e($order['discount_type']) ?>)</dt><dd>−<?= e(admin_money(admin_cents($order['discount_amount']))) ?></dd></div>
                <?php endif; ?>
              <?php endif; ?>
              <div class="is-grand"><dt>Total</dt><dd><?= e(admin_money(admin_cents($order['total_amount']))) ?></dd></div>
              <?php if ($isMemberOrder && ((int)($order['pricing_version'] ?? 1) >= 3 || $pointsEarned > 0)): ?>
              <div>
                <dt>Reward Points</dt>
                <dd>
                  <?php if ($isCancelled): ?>
                    Not earned (cancelled)
                  <?php elseif ($isNoShow): ?>
                    <?= $pointsCredited && $pointsEarned > 0 ? 'Awarded points adjusted (No Show)' : 'Not awarded (No Show)' ?>
                  <?php elseif (!$pointsCredited): ?>
                    +<?= e((string)$pointsEarned) ?> <?= $pointsEarned === 1 ? 'pt' : 'pts' ?> (Pending pickup confirmation)
                  <?php else: ?>
                    +<?= e((string)$pointsEarned) ?> <?= $pointsEarned === 1 ? 'pt' : 'pts' ?> (Credited)
                  <?php endif; ?>
                </dd>
              </div>
              <?php endif; ?>
            </dl>
          </div>
        </div>

        <div class="inline-detail-actions">
          <?php if ($orderStatus === 'placed'):
              $returnFields = ['return_to' => 'list', 'return_q' => $search, 'return_status' => $statusFilter, 'return_page' => $page];
              require dirname(__DIR__) . '/includes/order-actions.php';
          endif; ?>
          <a class="button compact quiet" href="<?= e(admin_url('orders/detail.php?id=' . $oid)) ?>">Open Full Page →</a>
        </div>
      </div>
    </article>
<?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?>
  <nav class="order-pagination" aria-label="Order pages">
    <?php if ($page > 1): ?><a class="button" href="?<?= e(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="button" href="?<?= e(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?>
  </nav>
  <?php endif; ?>
<?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
