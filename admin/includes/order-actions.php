<?php
declare(strict_types=1);
if (!defined('TB_ADMIN_ENTRY')) { http_response_code(404); exit; }

$actions = [['complete', 'Confirm Pickup Completed', 'primary', $confirmMessage]];
if (tidebites_order_can_mark_no_show($order)) {
    $actions[] = ['no_show', 'Mark as No Show', 'danger secondary',
        'Mark Order #' . $order['id'] . ' as No Show? This cannot be undone. Any redeemed points will be refunded and awarded points recovered up to the available balance.'];
}
?>
<?php foreach ($actions as [$action, $label, $style, $message]): ?>
<form method="post" action="<?= e(admin_url('orders/complete.php')) ?>" class="order-complete-form" data-confirm="<?= e($message) ?>">
  <?php admin_csrf_field(); ?>
  <input type="hidden" name="order_id" value="<?= e((string)$order['id']) ?>">
  <input type="hidden" name="order_action" value="<?= e($action) ?>">
  <?php foreach ($returnFields as $field => $value): ?>
  <input type="hidden" name="<?= e($field) ?>" value="<?= e((string)$value) ?>">
  <?php endforeach; ?>
  <button type="submit" class="button <?= e($style) ?><?= $returnFields ? ' compact' : '' ?>"><?= e($label) ?></button>
</form>
<?php endforeach; ?>
