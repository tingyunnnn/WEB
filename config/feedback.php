<?php
declare(strict_types=1);

// Shared Feedback validation and category definitions.
// Library only — never directly web-accessible.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/member-auth.php';

const TB_FEEDBACK_MAX_NAME_LENGTH = 100;
const TB_FEEDBACK_MAX_MESSAGE_LENGTH = 1000;

function tidebites_feedback_categories(): array
{
    return [
        'Food Quality',
        'Delivery Service',
        'Website Experience',
        'Suggestions',
        'Others',
    ];
}

function tidebites_feedback_validate(array $data): array
{
    $fields = [];

    foreach (['name', 'email', 'category', 'message', 'request_token'] as $key) {
        if (array_key_exists($key, $data) && $data[$key] !== null && !is_string($data[$key])) {
            $fields[$key] = 'Invalid input format.';
        }
    }
    if ($fields) {
        return [
            'valid' => false,
            'error' => 'Please check the highlighted fields.',
            'fields' => $fields,
            'clean' => null,
        ];
    }

    $nameRaw = trim((string)($data['name'] ?? ''));
    $emailRaw = trim((string)($data['email'] ?? ''));
    $category = trim((string)($data['category'] ?? ''));
    $message = trim((string)($data['message'] ?? ''));
    $tokenRaw = trim((string)($data['request_token'] ?? ''));

    $name = $nameRaw !== '' ? $nameRaw : null;
    if ($name !== null && mb_strlen($name, 'UTF-8') > TB_FEEDBACK_MAX_NAME_LENGTH) {
        $fields['name'] = 'Name must be 100 characters or fewer.';
    }

    $email = null;
    if ($emailRaw !== '') {
        $normalized = member_normalize_email($emailRaw);
        if (!member_valid_email($normalized)) {
            $fields['email'] = 'Please enter a valid email address.';
        } else {
            $email = $normalized;
        }
    }

    if ($category === '') {
        $fields['category'] = 'Please choose a feedback category.';
    } elseif (!in_array($category, tidebites_feedback_categories(), true)) {
        $fields['category'] = 'Please select one of the available feedback categories.';
    }

    if ($message === '') {
        $fields['message'] = 'Please enter your feedback message.';
    } elseif (mb_strlen($message, 'UTF-8') > TB_FEEDBACK_MAX_MESSAGE_LENGTH) {
        $fields['message'] = 'Feedback message must be 1000 characters or fewer.';
    }

    $requestToken = null;
    if ($tokenRaw !== '') {
        if (!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/', $tokenRaw)) {
            $fields['request_token'] = 'Invalid submission token.';
        } else {
            $requestToken = $tokenRaw;
        }
    }

    if ($fields) {
        $firstError = reset($fields);
        return [
            'valid' => false,
            'error' => is_string($firstError) ? $firstError : 'Please check your feedback entries.',
            'fields' => $fields,
            'clean' => null,
        ];
    }

    return [
        'valid' => true,
        'error' => '',
        'fields' => [],
        'clean' => [
            'name' => $name,
            'email' => $email,
            'category' => $category,
            'message' => $message,
            'request_token' => $requestToken,
        ],
    ];
}

function tidebites_feedback_request_hash(?int $memberId, array $clean): string
{
    return hash('sha256', json_encode([
        'member_id' => $memberId,
        'name' => $clean['name'],
        'email' => $clean['email'],
        'category' => $clean['category'],
        'message' => $clean['message'],
    ], JSON_UNESCAPED_UNICODE));
}
