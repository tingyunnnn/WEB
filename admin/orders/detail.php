<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['GET']);
admin_require();
require dirname(__DIR__) . '/includes/orders.php';

$id = admin_order_id($_GET['id'] ?? null);
$pdo = tidebites_pdo();
$query = $pdo->prepare('SELECT * FROM orders WHERE id=?');
$query->execute([$id]);
$order = $query->fetch();
if (!$order) admin_fail(404, 'This order could not be found.');

$query = $pdo->prepare('SELECT food_name,unit_price,quantity,drink_name,drink_choice,drink_upgrade_unit_price FROM order_items WHERE order_id=? ORDER BY id');
$query->execute([$id]);
$items = $query->fetchAll();

$query = $pdo->prepare('SELECT * FROM order_utensils WHERE order_id=?');
$query->execute([$id]);
$utensils = $query->fetchAll();

// Historical discounts retain their stored amount and explicit source.
$hasDiscount = admin_cents($order['discount_amount']) > 0;
$memberDiscountCents = admin_cents((string)($order['member_discount_amount'] ?? '0.00'));
$pointsDiscountCents = admin_cents((string)($order['points_discount_amount'] ?? '0.00'));
$pointsSpent = (int)($order['points_spent'] ?? 0);
$pointsEarned = (int)($order['points_earned'] ?? 0);
$pointsCredited = (int)($order['points_credited'] ?? 1) === 1;
$isMemberOrder = ($order['member_id'] ?? null) !== null;
$isPreorder = (int)($order['is_preorder'] ?? 0) === 1;
$orderStatus = (string)($order['order_status'] ?? 'placed');
$isCancelled = $orderStatus === 'cancelled';
$isCompleted = $orderStatus === 'completed';
$isNoShow = $orderStatus === 'no_show';
$isLegacyDiscount = $hasDiscount && $order['discount_type'] === 'legacy';

$flashError = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_error']);

$confirmMessage = $isMemberOrder && !$pointsCredited && $pointsEarned > 0
    ? 'Confirm pickup is completed for Order #' . $id . '? This will mark the order as Completed and credit +' . $pointsEarned . ($pointsEarned === 1 ? ' reward point' : ' reward points') . ' to the member.'
    : 'Confirm pickup is completed for Order #' . $id . '? This will mark the order as Completed.';

$pageTitle = 'Order #' . $id;
require dirname(__DIR__) . '/includes/header.php';
?>
<a class="back-link" href="<?= e(admin_url('orders/index.php')) ?>">← Orders</a>
<?php if ($flashError): ?>
<div class="notice error" role="alert"><?= e($flashError) ?></div>
<?php endif; ?>
<?php if ($isCancelled): ?>
<div class="notice error order-cancelled-alert" role="status">
  <strong>Cancelled Order — Do Not Prepare</strong>
  <p>This order was cancelled by the member<?= !empty($order['cancelled_at']) ? ' on ' . e(admin_order_time((string)$order['cancelled_at'])) . ' (Taipei)' : '' ?>.<?php if ($pointsSpent > 0): ?> <?= e($pointsSpent) ?> redeemed points were refunded to the member.<?php endif; ?> It cannot be marked as completed.</p>
</div>
<?php endif; ?>
<div class="page-heading">
  <div>
    <h1>Order #<?= e($id) ?></h1>
    <p class="muted">Placed <?= e(admin_order_time($order['created_at'])) ?> · Asia/Taipei (UTC+08:00)</p>
  </div>
  <div class="order-detail-actions">
    <?php if ($isCancelled): ?>
      <span class="order-status-badge is-cancelled">Cancelled</span>
    <?php elseif ($isNoShow): ?>
      <span class="order-status-badge is-no-show">No Show</span>
    <?php elseif ($isCompleted): ?>
      <span class="order-status-badge is-completed">Completed<?= !empty($order['completed_at']) ? ' · ' . e(admin_order_time((string)$order['completed_at'])) : '' ?></span>
    <?php elseif ($orderStatus === 'placed'):
        $returnFields = [];
        require dirname(__DIR__) . '/includes/order-actions.php';
    endif; ?>
  </div>
</div>
<div class="order-detail-grid">
  <section class="panel">
    <div class="panel-heading"><span class="section-number">01</span><h2>Delivery details</h2></div>
    <dl class="delivery-facts">
      <div>
        <dt>Order Status</dt>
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
        </dd>
      </div>
      <div>
        <dt>Order Type</dt>
        <dd><span class="order-type-badge <?= $isMemberOrder ? 'is-member' : 'is-guest' ?>"><?= $isMemberOrder ? 'Member Order' : 'Guest Order' ?></span></dd>
      </div>
      <div><dt>Customer Name</dt><dd><?= e(admin_optional($order['customer_name'])) ?></dd></div>
      <div><dt>Phone</dt><dd><?= e(admin_optional($order['phone'])) ?></dd></div>
      <div><dt>Delivery Location</dt><dd><?= e($order['delivery_location']) ?></dd></div>
      <div><dt>Pickup Date &amp; Time · Taipei</dt><dd><strong><?= e(admin_pickup_time($order['pickup_time'])) ?></strong></dd></div>
      <?php if ($isCompleted && !empty($order['completed_at'])): ?>
      <div><dt>Completed At · Taipei</dt><dd><?= e(admin_order_time((string)$order['completed_at'])) ?></dd></div>
      <?php endif; ?>
      <?php if ($isNoShow && !empty($order['no_show_at'])): ?>
      <div><dt>No Show At (Taipei)</dt><dd><?= e(admin_order_time((string)$order['no_show_at'])) ?></dd></div>
      <?php endif; ?>
      <?php if ($isCancelled && !empty($order['cancelled_at'])): ?>
      <div><dt>Cancelled At · Taipei</dt><dd><?= e(admin_order_time((string)$order['cancelled_at'])) ?></dd></div>
      <?php endif; ?>
      <div><dt>Order Notes</dt><dd class="order-notes"><?= e($order['notes'] === null || trim($order['notes']) === '' ? 'No notes provided.' : $order['notes']) ?></dd></div>
    </dl>
  </section>
  <section class="panel">
    <div class="panel-heading"><span class="section-number">02</span><div><h2>On the order</h2><p>Names and prices saved at checkout.</p></div></div>
    <div class="order-items">
      <?php foreach ($items as $item): ?>
      <article class="order-line">
        <div>
          <h3><?= e($item['food_name']) ?><?php if ($item['drink_choice'] !== null): ?> + <?= e($item['drink_name'] ?? 'No Drink') ?> (upgrade <?= e(admin_money(admin_cents($item['drink_upgrade_unit_price']))) ?> each)<?php endif; ?></h3>
          <p><?= e(admin_money((admin_cents($item['unit_price']) + admin_cents($item['drink_upgrade_unit_price'])))) ?> × <?= e($item['quantity']) ?></p>
        </div>
        <strong><?= e(admin_money((admin_cents($item['unit_price']) + admin_cents($item['drink_upgrade_unit_price'])) * (int)$item['quantity'])) ?></strong>
      </article>
      <?php endforeach; ?>
      <?php if (!$items): ?><p>No order items recorded.</p><?php endif; ?>
    </div>
    <?php foreach ($utensils as $u): ?>
      <p><?= e($u['name']) ?> × <?= e($u['quantity']) ?> — <?= e(admin_money(admin_cents($u['unit_price']) * (int)$u['quantity'])) ?></p>
    <?php endforeach; ?>
    <p>Drink upgrades: <?= e(admin_money(admin_cents($order['drink_upgrade_amount']))) ?> · Utensils: <?= e(admin_money(admin_cents($order['utensil_amount']))) ?></p>
    <dl class="order-totals">
      <div><dt>Subtotal</dt><dd><?= e(admin_money(admin_cents($order['subtotal']))) ?></dd></div>
      <?php if ($isLegacyDiscount): ?>
        <div><dt>Historical student discount</dt><dd>−<?= e(admin_money(admin_cents($order['discount_amount']))) ?></dd></div>
      <?php else: ?>
        <?php if ($memberDiscountCents > 0): ?>
          <div><dt>Member Discount (10%)</dt><dd>−<?= e(admin_money($memberDiscountCents)) ?></dd></div>
        <?php endif; ?>
        <?php if ($pointsDiscountCents > 0): ?>
          <div><dt>Points Redeemed (<?= e($pointsSpent) ?> pts<?= ($isCancelled || $isNoShow) ? ' · Refunded' : '' ?>)</dt><dd>−<?= e(admin_money($pointsDiscountCents)) ?></dd></div>
        <?php endif; ?>
        <?php if ($hasDiscount && $memberDiscountCents === 0 && $pointsDiscountCents === 0): ?>
          <div><dt>Discount (<?= e($order['discount_type']) ?>)</dt><dd>−<?= e(admin_money(admin_cents($order['discount_amount']))) ?></dd></div>
        <?php endif; ?>
      <?php endif; ?>
      <div class="grand-total"><dt>Total</dt><dd><?= e(admin_money(admin_cents($order['total_amount']))) ?></dd></div>
      <?php if ($isMemberOrder && ((int)($order['pricing_version'] ?? 1) >= 3 || $pointsEarned > 0)): ?>
      <div>
        <dt>Reward Points</dt>
        <dd>
          <?php if ($isCancelled): ?>
            Not earned (order cancelled)
          <?php elseif ($isNoShow): ?>
            <?= $pointsCredited && $pointsEarned > 0 ? 'Awarded points adjusted (No Show)' : 'Not awarded (No Show)' ?>
          <?php elseif (!$pointsCredited): ?>
            +<?= e($pointsEarned) ?> <?= $pointsEarned === 1 ? 'pt' : 'pts' ?> (Pending pickup confirmation)
          <?php else: ?>
            +<?= e($pointsEarned) ?> <?= $pointsEarned === 1 ? 'pt' : 'pts' ?> (Credited)
          <?php endif; ?>
        </dd>
      </div>
      <?php endif; ?>
    </dl>
  </section>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
