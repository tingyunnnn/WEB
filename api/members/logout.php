<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/member-auth.php';
member_api_headers();
member_require_method('POST');

try {
    member_start_session();
    $raw = trim((string)file_get_contents('php://input'));
    $data = $raw === '' ? [] : json_decode($raw, true);
    member_require_csrf(is_array($data) ? $data : null);

    member_logout_session();
    member_start_session();

    member_json(200, [
        'authenticated' => false,
        'csrf_token' => member_csrf_token(),
        'member' => null,
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to sign out right now. Please try again.', 'code' => 'SERVICE_UNAVAILABLE']);
}
