<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/member-auth.php';
member_api_headers();
member_require_method('GET');

try {
    member_start_session();
    $member = member_current();
    // If expired session was destroyed by member_current(), start a clean anonymous session for CSRF.
    if (session_status() !== PHP_SESSION_ACTIVE) {
        member_start_session();
    }
    member_json(200, [
        'authenticated' => $member !== null,
        'csrf_token' => member_csrf_token(),
        'member' => $member,
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Member service is temporarily unavailable.', 'code' => 'SERVICE_UNAVAILABLE']);
}
