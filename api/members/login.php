<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/member-auth.php';
member_api_headers();
member_require_method('POST');

try {
    member_start_session();
    $data = member_read_json();
    member_require_csrf($data);

    if ((isset($data['email']) && !is_string($data['email'])) || (isset($data['password']) && !is_string($data['password']))) {
        member_json(422, ['error' => 'Enter your email and password.', 'code' => 'VALIDATION_ERROR']);
    }

    $email = member_normalize_email((string)($data['email'] ?? ''));
    $password = (string)($data['password'] ?? '');

    $fields = [];
    if ($email === '' || !member_valid_email($email)) {
        $fields['email'] = 'Enter a valid email address.';
    }
    if ($password === '') {
        $fields['password'] = 'Password is required.';
    }
    if ($fields) {
        member_json(422, [
            'error' => implode(' ', array_values($fields)),
            'code' => 'VALIDATION_ERROR',
            'fields' => $fields,
        ]);
    }

    if (!member_rate_limit('login', $email, 5, 30, 900)) {
        member_json(429, [
            'error' => 'Too many sign-in attempts. Please wait a few minutes and try again.',
            'code' => 'RATE_LIMITED',
        ]);
    }

    $pdo = tidebites_pdo();
    $stmt = $pdo->prepare(
        'SELECT m.id, m.name, m.email, m.phone, m.password_hash, m.created_at,
                COALESCE(p.balance, 0) AS points_balance
         FROM members m
         LEFT JOIN member_points_accounts p ON p.member_id = m.id
         WHERE m.email = ?'
    );
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    // Keep absent emails on the same bcrypt verification path.
    $hash = $row ? (string)$row['password_hash'] : '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $valid = !str_contains($password, "\0") && strlen($password) <= 72 && password_verify($password, $hash);

    if (!$row || !$valid) {
        member_json(401, [
            'error' => 'Incorrect email or password.',
            'code' => 'INVALID_CREDENTIALS',
        ]);
    }

    member_login_session($row);
    member_json(200, [
        'authenticated' => true,
        'csrf_token' => member_csrf_token(),
        'member' => member_format_public($row),
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to sign in right now. Please try again.', 'code' => 'SERVICE_UNAVAILABLE']);
}
