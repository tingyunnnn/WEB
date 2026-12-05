<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['GET']);
admin_require();
require dirname(__DIR__) . '/includes/feedback.php';

$categories = tidebites_feedback_categories();
$categoryInput = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
$category = in_array($categoryInput, $categories, true) ? $categoryInput : '';

$statusInput = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
$status = in_array($statusInput, ['unread', 'read'], true) ? $statusInput : '';

$pageInput = $_GET['page'] ?? '1';
$page = is_string($pageInput) && preg_match('/\A[1-9][0-9]{0,6}\z/', $pageInput) ? (int)$pageInput : 1;

$pdo = tidebites_pdo();
$summaryRow = $pdo->query(
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0) AS unread_count,
            COALESCE(SUM(CASE WHEN is_read = 1 THEN 1 ELSE 0 END), 0) AS read_count
     FROM feedback'
)->fetch();
$totalAll = (int)($summaryRow['total'] ?? 0);
$unreadAll = (int)($summaryRow['unread_count'] ?? 0);
$readAll = (int)($summaryRow['read_count'] ?? 0);

$conditions = [];
$params = [];
if ($category !== '') {
    $conditions[] = 'category = ?';
    $params[] = $category;
}
if ($status === 'unread') {
    $conditions[] = 'is_read = 0';
} elseif ($status === 'read') {
    $conditions[] = 'is_read = 1';
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM feedback' . $where);
$countStmt->execute($params);
$totalFiltered = (int)$countStmt->fetchColumn();
$perPage = 20;
$pages = max(1, (int)ceil($totalFiltered / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$listStmt = $pdo->prepare(
    'SELECT id, member_id, name, email, category, message, is_read, read_at, created_at
     FROM feedback' . $where . '
     ORDER BY created_at DESC, id DESC
     LIMIT ' . $perPage . ' OFFSET ' . $offset
);
$listStmt->execute($params);
$entries = $listStmt->fetchAll();

$hasFilters = ($category !== '' || $status !== '');
$pageTitle = 'Feedback';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-heading">
  <div>
    <h1>Feedback</h1>
  </div>
</div>

<section class="stats" aria-label="Feedback summary">
  <div><span>Total Feedback</span><strong><?= $totalAll ?></strong></div>
  <div class="stat-unread"><span><i class="dot unread" aria-hidden="true"></i> Unread</span><strong><?= $unreadAll ?></strong></div>
  <div class="stat-read"><span><i class="dot active" aria-hidden="true"></i> Read</span><strong><?= $readAll ?></strong></div>
</section>

<section class="menu-panel feedback-panel" aria-label="Feedback list">
  <form method="get" action="<?= e(admin_url('feedback/index.php')) ?>" class="filters feedback-filters">
    <div class="field">
      <label for="fb-category">Category</label>
      <select id="fb-category" name="category">
        <option value="">All categories</option>
        <?php foreach ($categories as $cat): ?>
        <option value="<?= e($cat) ?>"<?= $category === $cat ? ' selected' : '' ?>><?= e($cat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="fb-status">Status</label>
      <select id="fb-status" name="status">
        <option value="">All statuses</option>
        <option value="unread"<?= $status === 'unread' ? ' selected' : '' ?>>Unread</option>
        <option value="read"<?= $status === 'read' ? ' selected' : '' ?>>Read</option>
      </select>
    </div>
    <button type="submit" class="button">Apply Filters</button>
    <a class="clear-filters" href="<?= e(admin_url('feedback/index.php')) ?>">Reset</a>
  </form>

  <?php if (!$entries): ?>
  <div class="empty-state ocean-empty">
    <img src="<?= e(admin_base()) ?>assets/images/submarine1.png" alt="">
    <h2><?= $hasFilters ? 'No matching feedback' : 'No feedback yet' ?></h2>
    <p><?= $hasFilters ? 'Try clearing or changing your filters.' : 'Customer feedback submitted on the website will appear here.' ?></p>
  </div>
  <?php else: ?>
  <div class="table-labels feedback-table-labels" aria-hidden="true">
    <span>Date</span>
    <span>Customer</span>
    <span>Category</span>
    <span>Status</span>
    <span></span>
  </div>
  <div class="deck-list feedback-table-list">
    <?php foreach ($entries as $entry): ?>
    <?php
      $fid = (int)$entry['id'];
      $isRead = (int)$entry['is_read'] === 1;
      $isMember = $entry['member_id'] !== null;
      $detailId = 'feedback-detail-' . $fid;
    ?>
    <article class="deck-list-item feedback-item<?= $isRead ? ' is-read' : ' is-unread' ?>" data-feedback-id="<?= e((string)$fid) ?>" data-read-state="<?= $isRead ? 'read' : 'unread' ?>">
      <div class="deck-row feedback-row">
        <div class="fb-col-date">
          <span class="mobile-label">Date</span>
          <time class="row-primary-text"><?= e(admin_feedback_time((string)$entry['created_at'])) ?></time>
        </div>
        <div class="fb-col-customer">
          <span class="mobile-label">Customer</span>
          <span class="row-primary-text"><?= e(admin_feedback_optional($entry['name'])) ?></span>
          <small class="row-sub-text"><?= $isMember ? 'Member' : 'Guest' ?></small>
        </div>
        <div class="fb-col-category">
          <span class="mobile-label">Category</span>
          <span class="feedback-category-badge"><?= e($entry['category']) ?></span>
        </div>
        <div class="fb-col-status">
          <span class="mobile-label">Status</span>
          <span class="feedback-status-badge <?= $isRead ? 'is-read' : 'is-unread' ?>"><?= $isRead ? 'Read' : 'Unread' ?></span>
        </div>
        <div class="fb-col-actions">
          <form method="post" action="<?= e(admin_url('feedback/status.php')) ?>" class="feedback-toggle-form">
            <?php admin_csrf_field(); ?>
            <input type="hidden" name="id" value="<?= e((string)$fid) ?>">
            <input type="hidden" name="is_read" value="<?= $isRead ? '0' : '1' ?>">
            <input type="hidden" name="return_category" value="<?= e($category) ?>">
            <input type="hidden" name="return_status" value="<?= e($status) ?>">
            <input type="hidden" name="return_page" value="<?= e((string)$page) ?>">
            <button type="submit" class="button compact<?= $isRead ? ' quiet' : ' primary' ?>">
              <?= $isRead ? 'Mark Unread' : 'Mark Read' ?>
            </button>
          </form>
          <button type="button" class="deck-triangle-btn" data-expand-target="<?= e($detailId) ?>" aria-expanded="false" aria-controls="<?= e($detailId) ?>" aria-label="Toggle feedback #<?= e((string)$fid) ?> message">
            <span class="expand-chevron" aria-hidden="true">▾</span>
          </button>
        </div>
      </div>

      <div id="<?= e($detailId) ?>" class="deck-row-detail" hidden>
        <div class="inline-detail-block feedback-detail-card">
          <dl class="inline-facts feedback-inline-facts">
            <div><dt>Feedback ID</dt><dd>#<?= e((string)$fid) ?></dd></div>
            <div><dt>Name</dt><dd><?= e(admin_feedback_optional($entry['name'])) ?></dd></div>
            <div><dt>Email</dt><dd><?= e(admin_feedback_optional($entry['email'])) ?></dd></div>
            <div><dt>Review Status</dt><dd><?= $isRead && $entry['read_at'] !== null ? ('Marked read · ' . e(admin_feedback_time((string)$entry['read_at']))) : 'Awaiting review' ?></dd></div>
          </dl>
          <div class="feedback-message-box">
            <p class="feedback-message-label">Message</p>
            <p class="feedback-message-body"><?= e($entry['message']) ?></p>
          </div>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
  <nav class="order-pagination" aria-label="Feedback pages">
    <?php if ($page > 1): ?>
    <a class="button" href="?<?= e(http_build_query(array_filter(['category' => $category, 'status' => $status, 'page' => $page - 1], static fn($v) => $v !== ''))) ?>">← Previous</a>
    <?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?>
    <a class="button" href="?<?= e(http_build_query(array_filter(['category' => $category, 'status' => $status, 'page' => $page + 1], static fn($v) => $v !== ''))) ?>">Next →</a>
    <?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
