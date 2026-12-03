<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['POST']);
admin_require();
admin_check_csrf();
require dirname(__DIR__) . '/includes/feedback.php';

$id = admin_feedback_id($_POST['id'] ?? null);
$status = admin_post('is_read');
if (!in_array($status, ['0', '1'], true)) {
    admin_fail(422, 'Choose a valid read status.');
}

$pdo = tidebites_pdo();
try {
    $pdo->beginTransaction();
    $check = $pdo->prepare('SELECT id FROM feedback WHERE id = ? FOR UPDATE');
    $check->execute([$id]);
    if (!$check->fetch()) {
        $pdo->rollBack();
        admin_fail(404, 'This feedback entry could not be found.');
    }
    $isReadInt = (int)$status;
    $update = $pdo->prepare(
        'UPDATE feedback
         SET is_read = ?, read_at = CASE WHEN ? = 1 THEN UTC_TIMESTAMP() ELSE NULL END
         WHERE id = ?'
    );
    $update->execute([$isReadInt, $isReadInt, $id]);
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}

admin_flash($status === '1' ? "Feedback #$id marked as read." : "Feedback #$id marked as unread.");

$query = [];
$returnCategory = trim(admin_post('return_category'));
if (in_array($returnCategory, tidebites_feedback_categories(), true)) {
    $query['category'] = $returnCategory;
}
$returnStatus = trim(admin_post('return_status'));
if (in_array($returnStatus, ['unread', 'read'], true)) {
    $query['status'] = $returnStatus;
}
$returnPage = trim(admin_post('return_page'));
if (preg_match('/\A[1-9][0-9]{0,6}\z/', $returnPage) && (int)$returnPage > 1) {
    $query['page'] = (int)$returnPage;
}

admin_redirect('feedback/index.php' . ($query ? '?' . http_build_query($query) : ''));
