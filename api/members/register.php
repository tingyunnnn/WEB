<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/member-auth.php';
member_api_headers();
member_require_method('POST');

try {
    member_start_session();
    $data = member_read_json();
    member_require_csrf($data);

    foreach (['name', 'email', 'phone', 'password', 'confirm_password'] as $field) {
        if (isset($data[$field]) && !is_string($data[$field])) {
            member_json(422, ['error' => 'Please enter valid account information.', 'code' => 'VALIDATION_ERROR']);
        }
    }

    $name = trim((string)($data['name'] ?? ''));
    $email = member_normalize_email((string)($data['email'] ?? ''));
    $phone = trim((string)($data['phone'] ?? ''));
    $password = (string)($data['password'] ?? '');
    $confirmPassword = (string)($data['confirm_password'] ?? '');

    $fields = [];
    if ($name === '') {
        $fields['name'] = 'Full name is required.';
    } elseif (mb_strlen($name, 'UTF-8') > 100) {
        $fields['name'] = 'Full name must be 100 characters or fewer.';
    }

    if ($email === '') {
        $fields['email'] = 'Email address is required.';
    } elseif (!member_valid_email($email)) {
        $fields['email'] = 'Enter a valid email address (e.g. alex@gmail.com).';
    }

    if ($phone === '') {
        $fields['phone'] = 'Phone number is required.';
    } elseif (strlen($phone) > 32 || !tidebites_valid_phone($phone)) {
        $fields['phone'] = 'Enter a valid phone number with 8–15 digits.';
    }

    if ($password === '') {
        $fields['password'] = 'Password is required.';
    } elseif (str_contains($password, "\0")) {
        $fields['password'] = 'Password contains an unsupported character.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $fields['password'] = 'Password must be 8–72 characters.';
    }

    if ($confirmPassword === '') {
        $fields['confirm_password'] = 'Please confirm your password.';
    } elseif ($password !== $confirmPassword) {
        $fields['confirm_password'] = 'Passwords do not match.';
    }

    if ($fields) {
        member_json(422, [
            'error' => implode(' ', array_values($fields)),
            'code' => 'VALIDATION_ERROR',
            'fields' => $fields,
        ]);
    }

    if (!member_rate_limit('register', '', 20, 20, 900)) {
        member_json(429, [
            'error' => 'Too many registration attempts. Please wait a few minutes and try again.',
            'code' => 'RATE_LIMITED',
        ]);
    }

    $pdo = tidebites_pdo();
    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare('INSERT INTO members (name, email, phone, password_hash) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $email, $phone, $hash]);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            member_json(409, [
                'error' => 'An account with this email already exists. Try signing in instead.',
                'code' => 'EMAIL_TAKEN',
                'fields' => ['email' => 'This email is already registered.'],
            ]);
        }
        throw $e;
    }

    $memberId = (int)$pdo->lastInsertId();
    $fetch = $pdo->prepare('SELECT id, name, email, phone, password_hash, created_at FROM members WHERE id = ?');
    $fetch->execute([$memberId]);
    $memberRow = $fetch->fetch();
    if (!$memberRow) {
        throw new RuntimeException('Newly created member could not be loaded.');
    }

    member_login_session($memberRow);
    member_json(201, [
        'authenticated' => true,
        'csrf_token' => member_csrf_token(),
        'member' => member_format_public($memberRow),
    ]);
} catch (Throwable) {
    member_json(503, ['error' => 'Unable to create your account right now. Please try again.', 'code' => 'SERVICE_UNAVAILABLE']);
}
