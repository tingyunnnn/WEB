<?php
declare(strict_types=1);

// Shared member authentication, session, CSRF, rate-limit, and formatting helpers.
// Library only — never directly web-accessible.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/order-options.php';

const TB_MEMBER_SESSION_NAME = 'TIDEBITES_MEMBER';
const TB_MEMBER_IDLE_SECONDS = 7200;
const TB_MEMBER_ABSOLUTE_SECONDS = 86400;

function member_api_headers(): void
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

function member_json(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function member_require_method(string $expected): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $expected) {
        header('Allow: ' . $expected);
        member_json(405, ['error' => 'Method not allowed.', 'code' => 'METHOD_NOT_ALLOWED']);
    }
}

function member_read_json(): array
{
    $raw = (string)file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        member_json(400, ['error' => 'Invalid JSON request body.', 'code' => 'INVALID_JSON']);
    }
    return $data;
}

function member_runtime(): string
{
    static $directory;
    if (isset($directory)) return $directory;
    $config = tidebites_external_config_path(tidebites_config_path());
    $path = getenv('TIDEBITES_MEMBER_RUNTIME')
        ?: dirname($config) . '/member-runtime-' . substr(hash('sha256', dirname(__DIR__)), 0, 12);
    $path = tidebites_external_config_path($path, true);
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Member runtime unavailable.');
    }
    if (!is_writable($path)) {
        throw new RuntimeException('Member runtime unavailable.');
    }
    return $directory = $path;
}

function member_cookie_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    $pos = strrpos($script, '/api/');
    $base = $pos === false ? '' : substr($script, 0, $pos);
    return '/' . ltrim($base . '/', '/');
}

function member_is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
}

function member_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() === TB_MEMBER_SESSION_NAME) return;
        throw new RuntimeException('Conflicting session already active.');
    }
    $directory = member_runtime() . '/sessions';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Member session storage unavailable.');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string)TB_MEMBER_IDLE_SECONDS);
    session_save_path($directory);
    session_name(TB_MEMBER_SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => member_cookie_path(),
        'secure' => member_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Could not start member session.');
    }
}

function member_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) member_start_session();
    if (!isset($_SESSION['member_csrf']) || !is_string($_SESSION['member_csrf']) || strlen($_SESSION['member_csrf']) < 32) {
        $_SESSION['member_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['member_csrf'];
}

function member_require_csrf(?array $body = null): void
{
    $expected = member_csrf_token();
    $provided = '';
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $provided = trim($_SERVER['HTTP_X_CSRF_TOKEN']);
    } elseif ($body !== null && isset($body['csrf_token']) && is_string($body['csrf_token'])) {
        $provided = trim($body['csrf_token']);
    }
    if ($provided === '' || !hash_equals($expected, $provided)) {
        member_json(403, [
            'error' => 'Your security token has expired. Please try again.',
            'code' => 'CSRF_INVALID',
            'csrf_token' => $expected,
        ]);
    }
}

function member_logout_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $cookie['path'],
        'secure' => $cookie['secure'],
        'httponly' => true,
        'samesite' => $cookie['samesite'] ?: 'Lax',
    ]);
    session_destroy();
}

function member_login_session(array $memberRow): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) member_start_session();
    $_SESSION = [];
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Session regeneration failed.');
    }
    $now = time();
    $_SESSION['member_id'] = (int)$memberRow['id'];
    $_SESSION['member_cred'] = hash('sha256', (string)$memberRow['password_hash']);
    $_SESSION['member_signed_in'] = $now;
    $_SESSION['member_last_seen'] = $now;
    $_SESSION['member_csrf'] = bin2hex(random_bytes(32));
}

function member_format_taipei(?string $utc): ?string
{
    if ($utc === null || trim($utc) === '') return null;
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone(TIDEBITES_TIMEZONE))
        ->format('Y-m-d H:i');
}

function member_points_summary(int $balance): array
{
    $balance = max(0, $balance);
    $threshold = 10;
    $canRedeem = $balance >= $threshold;
    $pointsToNext = $canRedeem ? 0 : ($threshold - $balance);
    $progressPoints = $canRedeem ? $threshold : $balance;
    return [
        'enabled' => true,
        'status' => 'active',
        'points_balance' => $balance,
        'can_redeem' => $canRedeem,
        'redeem_threshold' => $threshold,
        'redeem_value_ntd' => 30,
        'points_to_next_reward' => $pointsToNext,
        'progress_points' => $progressPoints,
    ];
}

function member_format_public(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'name' => (string)$row['name'],
        'email' => (string)$row['email'],
        'phone' => (string)$row['phone'],
        'points_balance' => (int)($row['points_balance'] ?? 0),
        'created_at' => member_format_taipei((string)$row['created_at']),
    ];
}

function member_current(?PDO $pdo = null): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) member_start_session();
    if (!isset($_SESSION['member_id'])) return null;
    $now = time();
    if (!is_int($_SESSION['member_id']) || $_SESSION['member_id'] < 1
        || !is_int($_SESSION['member_signed_in'] ?? null)
        || !is_int($_SESSION['member_last_seen'] ?? null)
        || ($now - $_SESSION['member_last_seen']) > TB_MEMBER_IDLE_SECONDS
        || ($now - $_SESSION['member_signed_in']) > TB_MEMBER_ABSOLUTE_SECONDS) {
        member_logout_session();
        return null;
    }
    $pdo ??= tidebites_pdo();
    $q = $pdo->prepare(
        'SELECT m.id, m.name, m.email, m.phone, m.password_hash, m.created_at,
                COALESCE(p.balance, 0) AS points_balance
         FROM members m
         LEFT JOIN member_points_accounts p ON p.member_id = m.id
         WHERE m.id = ?'
    );
    $q->execute([$_SESSION['member_id']]);
    $row = $q->fetch();
    if (!$row || !hash_equals(hash('sha256', (string)$row['password_hash']), (string)($_SESSION['member_cred'] ?? ''))) {
        member_logout_session();
        return null;
    }
    $_SESSION['member_last_seen'] = $now;
    return member_format_public($row);
}

/**
 * Resolve current member only if a member session cookie is present.
 * Leaves pure guests without creating an unnecessary session cookie.
 */
function member_optional_current(?PDO $pdo = null): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (empty($_COOKIE[TB_MEMBER_SESSION_NAME])) return null;
        member_start_session();
    }
    return member_current($pdo);
}

function member_require_auth(?PDO $pdo = null): array
{
    $member = member_current($pdo);
    if ($member !== null) return $member;
    member_json(401, [
        'error' => 'Please sign in to access your Member Center.',
        'code' => 'UNAUTHENTICATED',
    ]);
}

function member_normalize_email(string $email): string
{
    return mb_strtolower(trim($email), 'UTF-8');
}

function member_valid_email(string $email): bool
{
    if ($email === '' || strlen($email) > 254 || preg_match('/\s/', $email)) return false;
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) return false;
    $parts = explode('@', $email);
    if (count($parts) !== 2) return false;
    $domain = $parts[1];
    return str_contains($domain, '.') && !str_starts_with($domain, '.') && !str_ends_with($domain, '.');
}

/**
 * Atomic file-locked rate limiter, independent of client cookies.
 * Never trusts forwarded IP headers.
 */
function member_rate_limit(string $bucket, string $key, int $keyLimit, int $ipLimit, int $windowSeconds = 900): bool
{
    $path = member_runtime() . '/rate-limits.json';
    $handle = @fopen($path, 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        throw new RuntimeException('Rate limiter unavailable.');
    }
    try {
        $contents = stream_get_contents($handle);
        $records = ($contents === '' || $contents === false)
            ? []
            : json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($records)) $records = [];
        $now = time();
        $records = array_filter($records, static fn($r): bool => is_array($r) && (int)($r['until'] ?? 0) > $now);
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $keys = [
            hash('sha256', $bucket . ':ip:' . $ip) => $ipLimit,
        ];
        if ($key !== '') {
            $keys[hash('sha256', $bucket . ':key:' . $key)] = $keyLimit;
        }
        $allowed = count($records) < 20000;
        foreach ($keys as $k => $limit) {
            if (((int)($records[$k]['count'] ?? 0)) >= $limit) {
                $allowed = false;
            }
        }
        if ($allowed) {
            foreach ($keys as $k => $limit) {
                $records[$k] ??= ['until' => $now + $windowSeconds, 'count' => 0];
                $records[$k]['count'] = (int)$records[$k]['count'] + 1;
            }
        }
        $json = json_encode($records, JSON_THROW_ON_ERROR);
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
            throw new RuntimeException('Rate limiter write failed.');
        }
        return $allowed;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function member_ntd_amount(string|int|float $amount): int
{
    $text = (string)$amount;
    [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '00');
    $cents = (int)$whole * 100 + (int)str_pad(substr($fraction, 0, 2), 2, '0');
    return intdiv($cents + 50, 100);
}
