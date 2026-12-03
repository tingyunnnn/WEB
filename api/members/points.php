<?php
declare(strict_types=1);

// Authenticated member's reward points balance and paginated point history.
require_once dirname(__DIR__, 2) . '/config/member-auth.php';
require_once dirname(__DIR__, 2) . '/config/ordering.php';

member_api_headers();
member_require_method('GET');

try {
    member_start_session();
    $pdo = tidebites_pdo();
    $member = member_require_auth($pdo);

    $balance = tb_member_points_balance($pdo, $member['id'], false);
    $perPage = 15;
    $pageInput = $_GET['page'] ?? '1';
    $page = is_string($pageInput) && preg_match('/\A[1-9][0-9]{0,5}\z/', $pageInput) ? (int)$pageInput : 1;

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM member_points_ledger WHERE member_id = ?');
    $countStmt->execute([$member['id']]);
    $total = (int)$countStmt->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        'SELECT id, order_id, event_type, points_delta, balance_after, note, created_at
         FROM member_points_ledger
         WHERE member_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT ? OFFSET ?'
    );
    $stmt->bindValue(1, $member['id'], PDO::PARAM_INT);
    $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
    $stmt->execute();

    $history = [];
    foreach ($stmt->fetchAll() as $row) {
        $history[] = [
            'id' => (int)$row['id'],
            'order_id' => (int)$row['order_id'],
            'event_type' => (string)$row['event_type'],
            'points_delta' => (int)$row['points_delta'],
            'balance_after' => (int)$row['balance_after'],
            'note' => (string)($row['note'] ?? ''),
            'created_at' => member_format_taipei((string)$row['created_at']),
        ];
    }

    member_json(200, [
        'rewards' => member_points_summary($balance),
        'rules' => tb_rewards_rules(),
        'history' => $history,
        'page' => $page,
        'pages' => $pages,
        'total' => $total,
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to load your reward points right now.', 'code' => 'SERVICE_UNAVAILABLE']);
}
