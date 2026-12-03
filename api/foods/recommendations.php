<?php
declare(strict_types=1);

// Customer-facing Today's Recommendations API (GET, JSON).
// Returns up to 3 active meals/desserts deterministically selected per Asia/Taipei calendar day.
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/recommendations.php';

ini_set('display_errors', '0');
ini_set('log_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.', 'code' => 'METHOD_NOT_ALLOWED']);
    exit;
}

try {
    $pdo = tidebites_pdo();
    $payload = tidebites_fetch_daily_recommendations($pdo);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (RuntimeException | PDOException $e) {
    http_response_code(503);
    echo json_encode([
        'error' => 'Recommendations are temporarily unavailable. Please try again later.',
        'code' => 'SERVICE_UNAVAILABLE',
    ]);
}
