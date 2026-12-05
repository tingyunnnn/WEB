<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';

function admin_reorder_json(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    admin_reorder_json(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

if (!admin_current()) {
    admin_reorder_json(401, ['ok' => false, 'error' => 'Admin login required.']);
}

if (!hash_equals(admin_csrf(), admin_post('csrf'))) {
    admin_reorder_json(403, ['ok' => false, 'error' => 'Your session expired. Reload the page and try again.']);
}

$rawIds = $_POST['ids'] ?? null;
if (!is_array($rawIds) || count($rawIds) < 2 || count($rawIds) > 500) {
    admin_reorder_json(422, ['ok' => false, 'error' => 'Provide at least two food items to reorder.']);
}

$submittedIds = [];
$seen = [];
foreach ($rawIds as $raw) {
    if (!is_string($raw) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $raw)) {
        admin_reorder_json(422, ['ok' => false, 'error' => 'Invalid food item ID.']);
    }
    $id = (int)$raw;
    if ($id > 4294967295 || isset($seen[$id])) {
        admin_reorder_json(422, ['ok' => false, 'error' => 'Duplicate or invalid food item ID.']);
    }
    $seen[$id] = true;
    $submittedIds[] = $id;
}

$pdo = tidebites_pdo();
try {
    $pdo->beginTransaction();

    $rows = $pdo->query('SELECT id, sort_order FROM food_items ORDER BY sort_order ASC, id ASC FOR UPDATE')->fetchAll();
    $existingIds = array_map(static fn(array $r): int => (int)$r['id'], $rows);
    $existingSet = array_flip($existingIds);

    foreach ($submittedIds as $id) {
        if (!isset($existingSet[$id])) {
            $pdo->rollBack();
            admin_reorder_json(404, ['ok' => false, 'error' => 'One or more food items could not be found.']);
        }
    }

    // Preserve positions of any filtered-out items while applying the new relative order to submitted items.
    $submittedSet = array_flip($submittedIds);
    $mergedIds = [];
    $cursor = 0;
    foreach ($existingIds as $id) {
        if (isset($submittedSet[$id])) {
            $mergedIds[] = $submittedIds[$cursor++];
        } else {
            $mergedIds[] = $id;
        }
    }

    $currentOrderById = [];
    foreach ($rows as $row) {
        $currentOrderById[(int)$row['id']] = (int)$row['sort_order'];
    }

    $updateStmt = $pdo->prepare('UPDATE food_items SET sort_order = ? WHERE id = ?');
    $ordersOut = [];
    foreach ($mergedIds as $index => $id) {
        $newOrder = min(65535, $index + 1);
        if (($currentOrderById[$id] ?? -1) !== $newOrder) {
            $updateStmt->execute([$newOrder, $id]);
        }
        if (isset($submittedSet[$id])) {
            $ordersOut[(string)$id] = $newOrder;
        }
    }

    $pdo->commit();
    admin_reorder_json(200, ['ok' => true, 'orders' => $ordersOut]);
} catch (Throwable) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    admin_reorder_json(503, ['ok' => false, 'error' => 'Unable to save the new menu order right now.']);
}
