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
$query=$pdo->prepare('SELECT * FROM order_utensils WHERE order_id=?'); $query->execute([$id]); $utensils=$query->fetchAll();
// Historical discounts retain their stored amount and explicit source.
$hasDiscount = admin_cents($order['discount_amount']) > 0;
$memberDiscountCents = admin_cents((string)($order['member_discount_amount'] ?? '0.00'));
$pointsDiscountCents = admin_cents((string)($order['points_discount_amount'] ?? '0.00'));
$pointsSpent = (int)($order['points_spent'] ?? 0);
$pointsEarned = (int)($order['points_earned'] ?? 0);
$isMemberOrder = ($order['member_id'] ?? null) !== null;
$isLegacyDiscount = $hasDiscount && $order['discount_type'] === 'legacy';
$pageTitle = 'Order #' . $id;
require dirname(__DIR__) . '/includes/header.php';
?>
<a class="back-link" href="<?= e(admin_url('orders/index.php')) ?>">← Orders</a>
<div class="page-heading"><div><p class="eyebrow">A little joy, on record</p><h1>Order #<?= e($id) ?></h1><p class="muted"><?= e(admin_order_time($order['created_at'])) ?> · Asia/Taipei (UTC+08:00)</p></div><span class="deck-chip">Order details · View only</span></div>
<div class="order-detail-grid">
<section class="panel"><div class="panel-heading"><span class="section-number">01</span><h2>Delivery details</h2></div><dl class="delivery-facts"><div><dt>Order Type</dt><dd><span class="order-type-badge <?= $isMemberOrder ? 'is-member' : 'is-guest' ?>"><?= $isMemberOrder ? 'Member Order' : 'Guest Order' ?></span></dd></div><div><dt>Customer Name</dt><dd><?= e(admin_optional($order['customer_name'])) ?></dd></div><div><dt>Phone</dt><dd><?= e(admin_optional($order['phone'])) ?></dd></div><div><dt>Delivery Location</dt><dd><?= e($order['delivery_location']) ?></dd></div><div><dt>Pickup Time · Taipei</dt><dd><?= e(admin_pickup_time($order['pickup_time'])) ?></dd></div><div><dt>Order Notes</dt><dd class="order-notes"><?= e($order['notes'] === null || trim($order['notes']) === '' ? 'No notes provided.' : $order['notes']) ?></dd></div></dl></section>
<section class="panel"><div class="panel-heading"><span class="section-number">02</span><div><h2>On the order</h2><p>Names and prices saved at checkout.</p></div></div>
<div class="order-items"><?php foreach ($items as $item): ?><article class="order-line"><div><h3><?= e($item['food_name']) ?><?php if($item['drink_choice']!==null): ?> + <?= e($item['drink_name']??'No Drink') ?> (upgrade <?= e(admin_money(admin_cents($item['drink_upgrade_unit_price']))) ?> each)<?php endif; ?></h3><p><?= e(admin_money((admin_cents($item['unit_price'])+admin_cents($item['drink_upgrade_unit_price'])))) ?> × <?= e($item['quantity']) ?></p></div><strong><?= e(admin_money((admin_cents($item['unit_price'])+admin_cents($item['drink_upgrade_unit_price'])) * (int)$item['quantity'])) ?></strong></article><?php endforeach; ?><?php if (!$items): ?><p>No order items recorded.</p><?php endif; ?></div>
<?php foreach($utensils as $u): ?><p><?= e($u['name']) ?> × <?= e($u['quantity']) ?> — <?= e(admin_money(admin_cents($u['unit_price'])*(int)$u['quantity'])) ?></p><?php endforeach; ?>
<p>Drink upgrades: <?= e(admin_money(admin_cents($order['drink_upgrade_amount']))) ?> · Utensils: <?= e(admin_money(admin_cents($order['utensil_amount']))) ?></p>
<dl class="order-totals"><div><dt>Subtotal</dt><dd><?= e(admin_money(admin_cents($order['subtotal']))) ?></dd></div><?php if ($isLegacyDiscount): ?><div><dt>Historical student discount</dt><dd>−<?= e(admin_money(admin_cents($order['discount_amount']))) ?></dd></div><?php else: ?><?php if ($memberDiscountCents > 0): ?><div><dt>Member Discount (10%)</dt><dd>−<?= e(admin_money($memberDiscountCents)) ?></dd></div><?php endif; ?><?php if ($pointsDiscountCents > 0): ?><div><dt>Points Redeemed (<?= e($pointsSpent) ?> pts)</dt><dd>−<?= e(admin_money($pointsDiscountCents)) ?></dd></div><?php endif; ?><?php if ($hasDiscount && $memberDiscountCents === 0 && $pointsDiscountCents === 0): ?><div><dt>Discount (<?= e($order['discount_type']) ?>)</dt><dd>−<?= e(admin_money(admin_cents($order['discount_amount']))) ?></dd></div><?php endif; ?><?php endif; ?><div class="grand-total"><dt>Total</dt><dd><?= e(admin_money(admin_cents($order['total_amount']))) ?></dd></div><?php if ($isMemberOrder && ((int)($order['pricing_version'] ?? 1) >= 3 || $pointsEarned > 0)): ?><div><dt>Reward Points Earned</dt><dd>+<?= e($pointsEarned) ?> <?= $pointsEarned === 1 ? 'pt' : 'pts' ?></dd></div><?php endif; ?></dl></section>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
