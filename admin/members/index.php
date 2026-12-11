<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['GET']);
admin_require();
require dirname(__DIR__) . '/includes/orders.php';

function admin_member_points_label(int $points): string
{
    return number_format($points, 0, '.', ',') . ($points === 1 ? ' pt' : ' pts');
}

function admin_point_event_label(string $eventType): string
{
    return match ($eventType) {
        'earn' => 'Points Earned',
        'redeem' => 'Points Redeemed',
        'reversal' => 'Points Refunded',
        'clawback' => 'Awarded Points Recovered',
        default => ucfirst($eventType),
    };
}

$search = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 150)) : '';
$pageInput = $_GET['page'] ?? '1';
$page = is_string($pageInput) && preg_match('/\A[1-9][0-9]{0,5}\z/', $pageInput) ? (int)$pageInput : 1;
$perPage = 20;

$where = [];
$params = [];
if ($search !== '') {
    $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
    $where[] = "(m.name LIKE ? ESCAPE '!' OR m.email LIKE ? ESCAPE '!')";
    $params[] = $pattern;
    $params[] = $pattern;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$pdo = tidebites_pdo();
$totalMembersAll = (int)$pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM members m' . $whereSql);
$countStmt->execute($params);
$matchedTotal = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($matchedTotal / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

// Single aggregated query avoids Cartesian multiplication between orders and points accounts.
$listSql = 'SELECT
    m.id,
    m.name,
    m.email,
    m.phone,
    m.created_at,
    COALESCE(p.balance, 0) AS points_balance,
    COALESCE(o.order_count, 0) AS total_orders
FROM members m
LEFT JOIN member_points_accounts p ON p.member_id = m.id
LEFT JOIN (
    SELECT member_id, COUNT(*) AS order_count
    FROM orders
    WHERE member_id IS NOT NULL
    GROUP BY member_id
) o ON o.member_id = m.id'
. $whereSql
. ' ORDER BY m.created_at DESC, m.id DESC LIMIT ? OFFSET ?';

$listStmt = $pdo->prepare($listSql);
foreach ($params as $index => $value) {
    $listStmt->bindValue($index + 1, $value, PDO::PARAM_STR);
}
$listStmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
$listStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$listStmt->execute();
$members = $listStmt->fetchAll();

// Batch-fetch Order History and Point History for displayed members (zero N+1 queries).
$ordersByMember = [];
$pointsByMember = [];
if ($members) {
    $memberIds = array_map(static fn(array $m): int => (int)$m['id'], $members);
    $placeholders = implode(',', array_fill(0, count($memberIds), '?'));

    $ordersStmt = $pdo->prepare(
        'SELECT id, member_id, pickup_time, order_status, is_preorder, total_amount, created_at
         FROM orders
         WHERE member_id IN (' . $placeholders . ')
         ORDER BY created_at DESC, id DESC'
    );
    $ordersStmt->execute($memberIds);
    foreach ($ordersStmt->fetchAll() as $ord) {
        $ordersByMember[(int)$ord['member_id']][] = $ord;
    }

    $pointsStmt = $pdo->prepare(
        'SELECT id, member_id, order_id, event_type, points_delta, balance_after, note, created_at
         FROM member_points_ledger
         WHERE member_id IN (' . $placeholders . ')
         ORDER BY created_at DESC, id DESC'
    );
    $pointsStmt->execute($memberIds);
    foreach ($pointsStmt->fetchAll() as $entry) {
        $pointsByMember[(int)$entry['member_id']][] = $entry;
    }
}

$pageLink = static function (int $target) use ($search): string {
    $query = ['page' => $target];
    if ($search !== '') $query['q'] = $search;
    return admin_url('members/index.php?' . http_build_query($query));
};

$pageTitle = 'Members';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-heading">
  <div><h1>Members</h1></div>
</div>

<section class="stats members-stats" aria-label="Member statistics">
  <div><span>Total Members</span><strong><?= e((string)$totalMembersAll) ?></strong></div>
</section>

<section class="menu-panel members-panel" aria-label="Members list">
  <form method="get" action="<?= e(admin_url('members/index.php')) ?>" class="filters members-filters">
    <div class="field search-field">
      <label for="q">Search members</label>
      <input type="search" id="q" name="q" maxlength="150" value="<?= e($search) ?>" placeholder="Search by name or email">
    </div>
    <button type="submit" class="button">Apply Filters</button>
    <a class="clear-filters" href="<?= e(admin_url('members/index.php')) ?>">Reset</a>
  </form>

<?php if (!$members): ?>
  <div class="empty-state ocean-empty">
    <img src="<?= e(admin_base()) ?>assets/images/submarine1.png" alt="">
    <h2><?= $search !== '' ? 'No matching members' : 'No members yet' ?></h2>
    <p><?= $search !== '' ? 'Try another name or email, or reset your search.' : 'Registered campus members will appear here.' ?></p>
    <?php if ($search !== ''): ?>
      <a href="<?= e(admin_url('members/index.php')) ?>">Show all members →</a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-labels members-table-labels" aria-hidden="true">
    <span>Member Name</span>
    <span>Email</span>
    <span>Joined Date</span>
    <span>Available Points</span>
    <span>Total Orders</span>
    <span></span>
  </div>

  <div class="deck-list members-list">
    <?php foreach ($members as $member):
      $mid = (int)$member['id'];
      $pointsBalance = (int)$member['points_balance'];
      $totalOrders = (int)$member['total_orders'];
      $memberOrders = $ordersByMember[$mid] ?? [];
      $memberPoints = $pointsByMember[$mid] ?? [];
      $detailId = 'member-detail-' . $mid;
    ?>
    <article class="deck-list-item member-item" data-member-id="<?= e((string)$mid) ?>">
      <div class="deck-row member-row">
        <div class="member-col-name">
          <span class="mobile-label">Member Name</span>
          <span class="row-primary-text"><?= e($member['name']) ?></span>
        </div>
        <div class="member-col-email">
          <span class="mobile-label">Email</span>
          <span class="member-email-text"><?= e($member['email']) ?></span>
        </div>
        <div class="member-col-joined">
          <span class="mobile-label">Joined Date</span>
          <span class="row-primary-text"><?= e(admin_order_time((string)$member['created_at'])) ?></span>
        </div>
        <div class="member-col-points">
          <span class="mobile-label">Available Points</span>
          <span class="member-points-pill"><?= e(admin_member_points_label($pointsBalance)) ?></span>
        </div>
        <div class="member-col-orders">
          <span class="mobile-label">Total Orders</span>
          <strong class="member-orders-count"><?= e((string)$totalOrders) ?></strong>
        </div>
        <div class="member-col-toggle">
          <button type="button" class="deck-triangle-btn" data-expand-target="<?= e($detailId) ?>" aria-expanded="false" aria-controls="<?= e($detailId) ?>" aria-label="View details for <?= e($member['name']) ?>" title="View Details">
            <span class="expand-chevron" aria-hidden="true">▾</span>
          </button>
        </div>
      </div>

      <div id="<?= e($detailId) ?>" class="deck-row-detail" hidden>
        <div class="inline-detail-block member-info-block">
          <h3 class="inline-detail-title">Member Information</h3>
          <dl class="inline-facts member-info-facts">
            <div><dt>Member Name</dt><dd><?= e($member['name']) ?></dd></div>
            <div><dt>Email</dt><dd><?= e($member['email']) ?></dd></div>
            <div><dt>Phone</dt><dd><?= e(admin_optional($member['phone'])) ?></dd></div>
            <div><dt>Joined Date (Taipei)</dt><dd><?= e(admin_order_time((string)$member['created_at'])) ?></dd></div>
            <div><dt>Available Points</dt><dd><strong><?= e(admin_member_points_label($pointsBalance)) ?></strong></dd></div>
          </dl>
        </div>

        <div class="inline-detail-grid member-history-grid">
          <div class="inline-detail-block">
            <h3 class="inline-detail-title">Order History</h3>
            <?php if (!$memberOrders): ?>
              <p class="muted member-empty-note">No orders yet.</p>
            <?php else: ?>
              <div class="member-history-list">
                <?php foreach ($memberOrders as $ord):
                  $oid = (int)$ord['id'];
                  $ordStatus = (string)($ord['order_status'] ?? 'placed');
                  $ordPreorder = (int)($ord['is_preorder'] ?? 0) === 1;
                ?>
                <div class="member-history-row member-order-history-row">
                  <div class="member-history-main">
                    <div class="member-history-top">
                      <a class="member-order-link" href="<?= e(admin_url('orders/detail.php?id=' . $oid)) ?>">#<?= e((string)$oid) ?></a>
                      <div class="row-status-stack">
                        <?php if ($ordStatus === 'cancelled'): ?>
                          <span class="order-status-badge is-cancelled is-compact">Cancelled</span>
                        <?php elseif ($ordStatus === 'no_show'): ?>
                          <span class="order-status-badge is-no-show is-compact">No Show</span>
                        <?php elseif ($ordStatus === 'completed'): ?>
                          <span class="order-status-badge is-completed is-compact">Completed</span>
                        <?php else: ?>
                          <span class="order-status-badge is-placed is-compact">Placed</span>
                        <?php endif; ?>
                        <?php if ($ordPreorder && $ordStatus !== 'cancelled'): ?>
                          <span class="order-status-badge is-preorder is-compact">Preorder</span>
                        <?php endif; ?>
                      </div>
                    </div>
                    <small class="member-history-sub">Pickup: <?= e(admin_pickup_time($ord['pickup_time'])) ?></small>
                  </div>
                  <strong class="member-history-amount<?= $ordStatus === 'cancelled' ? ' is-cancelled' : '' ?>"><?= e(admin_money(admin_cents((string)$ord['total_amount']))) ?></strong>
                </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="inline-detail-block">
            <h3 class="inline-detail-title">Point History</h3>
            <?php if (!$memberPoints): ?>
              <p class="muted member-empty-note">No point history yet.</p>
            <?php else: ?>
              <div class="member-history-list">
                <?php foreach ($memberPoints as $pt):
                  $delta = (int)$pt['points_delta'];
                  $balanceAfter = (int)$pt['balance_after'];
                  $isPositive = $delta > 0;
                  $absDelta = abs($delta);
                  $deltaText = ($isPositive ? '+' : ($delta < 0 ? '−' : '')) . $absDelta . ($absDelta === 1 ? ' pt' : ' pts');
                ?>
                <div class="member-history-row member-point-history-row">
                  <div class="member-history-main">
                    <strong class="member-point-type"><?= e(admin_point_event_label((string)$pt['event_type'])) ?><?php if ((int)$pt['order_id'] > 0): ?> · Order #<?= e((string)$pt['order_id']) ?><?php endif; ?></strong>
                    <small class="member-history-sub"><?= e(admin_order_time((string)$pt['created_at'])) ?></small>
                    <?php if ($pt['event_type'] === 'clawback' || ($pt['event_type'] === 'reversal' && str_contains((string)$pt['note'], 'No Show Order'))): ?>
                      <small class="member-history-sub"><?= e((string)$pt['note']) ?></small>
                    <?php endif; ?>
                  </div>
                  <div class="member-point-metrics">
                    <span class="member-point-delta <?= $isPositive ? 'is-positive' : 'is-negative' ?>"><?= e($deltaText) ?></span>
                    <small class="member-point-balance">Bal: <?= e(admin_member_points_label($balanceAfter)) ?></small>
                  </div>
                </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
  <nav class="order-pagination" aria-label="Members pages">
    <?php if ($page > 1): ?>
      <a class="button compact" href="<?= e($pageLink($page - 1)) ?>">← Previous</a>
    <?php endif; ?>
    <span>Page <?= e((string)$page) ?> of <?= e((string)$pages) ?></span>
    <?php if ($page < $pages): ?>
      <a class="button compact" href="<?= e($pageLink($page + 1)) ?>">Next →</a>
    <?php endif; ?>
  </nav>
  <?php endif; ?>
<?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
