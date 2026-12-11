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
    $action = $_POST['order_action'] ?? 'complete';
    if ($action === 'no_show') {
        $res = tb_admin_mark_no_show($pdo, $id);
        $message = 'Order #' . $id . ' marked as No Show.';
        if ($res['points_refunded'] || $res['points_recovered'] || $res['points_unrecovered']) {
            $message .= ' Points refunded: ' . $res['points_refunded'] . '. Points recovered: ' . $res['points_recovered'] . '.';
            if ($res['points_unrecovered']) $message .= ' Points not recovered: ' . $res['points_unrecovered'] . '.';
        }
        $_SESSION['flash'] = $message;
    } elseif ($action !== 'complete') {
        throw new TbOrderError('Invalid order action.', 'INVALID_ORDER_ACTION', 422);
    } else {
        $res = tb_admin_complete_order($pdo, $id);
        if ($res['already_completed']) {
            $_SESSION['flash'] = 'Order #' . $id . ' is already marked as completed.';
        } elseif ($res['points_credited_now'] > 0) {
            $pts = $res['points_credited_now'];
            $_SESSION['flash'] = 'Order #' . $id . ' marked as completed. +' . $pts . ($pts === 1 ? ' reward point' : ' reward points') . ' credited to the member.';
        } else {
            $_SESSION['flash'] = 'Order #' . $id . ' marked as completed.';
        }
    }
} catch (TbOrderError $e) {
    $_SESSION['flash_error'] = $e->getMessage();
} catch (Throwable) {
    $_SESSION['flash_error'] = 'Could not update order status right now. Please try again.';
}

if (($_POST['return_to'] ?? '') === 'list') {
    $q = is_string($_POST['return_q'] ?? null) ? trim(mb_substr($_POST['return_q'], 0, 150)) : '';
    $status = is_string($_POST['return_status'] ?? null) ? trim($_POST['return_status']) : '';
    if (!in_array($status, ['placed', 'preorder', 'completed', 'cancelled', 'no_show'], true)) {
        $status = '';
    }
    $pageRaw = is_string($_POST['return_page'] ?? null) ? trim($_POST['return_page']) : '';
    $page = preg_match('/\A[1-9][0-9]{0,6}\z/', $pageRaw) ? $pageRaw : '';
    $query = http_build_query(array_filter([
        'q' => $q,
        'status' => $status,
        'page' => $page !== '' && $page !== '1' ? $page : '',
    ], static fn($v) => $v !== ''));
    admin_redirect('orders/index.php' . ($query !== '' ? '?' . $query : ''));
}

admin_redirect('orders/detail.php?id=' . $id);
