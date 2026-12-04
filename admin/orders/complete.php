<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['POST']);
admin_require();
admin_check_csrf();
require dirname(__DIR__) . '/includes/orders.php';
require_once dirname(__DIR__, 2) . '/config/order-options.php';
require_once dirname(__DIR__, 2) . '/config/ordering.php';

$id = admin_order_id($_POST['order_id'] ?? null);
$pdo = tidebites_pdo();

try {
    $res = tb_admin_complete_order($pdo, $id);
    if ($res['already_completed']) {
        $_SESSION['flash'] = 'Order #' . $id . ' is already marked as completed.';
    } elseif ($res['points_credited_now'] > 0) {
        $pts = $res['points_credited_now'];
        $_SESSION['flash'] = 'Order #' . $id . ' marked as completed. +' . $pts . ($pts === 1 ? ' reward point' : ' reward points') . ' credited to the member.';
    } else {
        $_SESSION['flash'] = 'Order #' . $id . ' marked as completed.';
    }
} catch (TbOrderError $e) {
    $_SESSION['flash_error'] = $e->getMessage();
} catch (Throwable) {
    $_SESSION['flash_error'] = 'Could not update order status right now. Please try again.';
}

admin_redirect('orders/detail.php?id=' . $id);
