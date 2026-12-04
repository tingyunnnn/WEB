<?php
declare(strict_types=1);

// Customer Feedback submission API (POST, JSON).
// Accepts both guest and signed-in member submissions with validation,
// server-side member binding, duplicate-submission prevention, and rate limiting.
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/member-auth.php';
require_once dirname(__DIR__, 2) . '/config/feedback.php';

member_api_headers();
member_require_method('POST');
$data = member_read_json();

$validation = tidebites_feedback_validate($data);
if (!$validation['valid']) {
    member_json(422, [
        'error' => $validation['error'],
        'code' => 'VALIDATION_ERROR',
        'fields' => $validation['fields'],
    ]);
}
$clean = $validation['clean'];

try {
    $pdo = tidebites_pdo();
    // Server-side member identity only; ignore any client-supplied member_id.
    $member = member_optional_current($pdo);
    if ($member !== null) {
        member_require_csrf($data);
    }
    $memberId = $member !== null ? (int)$member['id'] : null;

    $requestToken = $clean['request_token'];
    $requestHash = $requestToken !== null ? tidebites_feedback_request_hash($memberId, $clean) : null;

    // 1. Idempotency replay for matching request_token.
    if ($requestToken !== null) {
        $existingStmt = $pdo->prepare('SELECT id, member_id, category, request_hash, created_at FROM feedback WHERE request_token = ?');
        $existingStmt->execute([$requestToken]);
        $existing = $existingStmt->fetch();
        if ($existing) {
            $existingMemberId = $existing['member_id'] !== null ? (int)$existing['member_id'] : null;
            if ($existingMemberId === $memberId && is_string($existing['request_hash']) && hash_equals($existing['request_hash'], (string)$requestHash)) {
                member_json(200, [
                    'feedback_id' => (int)$existing['id'],
                    'category' => (string)$existing['category'],
                    'is_member' => $existingMemberId !== null,
                    'created_at' => member_format_taipei((string)$existing['created_at']),
                    'idempotent_replay' => true,
                    'message' => 'Thank you for your feedback! Our team has received your message.',
                ]);
            }
            member_json(409, [
                'error' => 'This feedback submission token was already used for a different message.',
                'code' => 'IDEMPOTENCY_CONFLICT',
            ]);
        }
    }

    // 2. Basic duplicate-submission cooldown (identical category + message within 60s).
    $dupStmt = $pdo->prepare(
        'SELECT id FROM feedback
         WHERE category = ? AND message = ?
           AND member_id <=> ? AND email <=> ?
           AND created_at >= (UTC_TIMESTAMP() - INTERVAL 60 SECOND)
         LIMIT 1'
    );
    $dupStmt->execute([$clean['category'], $clean['message'], $memberId, $clean['email']]);
    if ($dupStmt->fetch()) {
        member_json(409, [
            'error' => 'You already submitted this feedback recently. Thank you for sharing!',
            'code' => 'DUPLICATE_FEEDBACK',
        ]);
    }

    // 3. Rate limit (5 submissions per 15 minutes per IP / member / email).
    $rateKey = $memberId !== null
        ? 'member:' . $memberId
        : ($clean['email'] !== null ? 'email:' . $clean['email'] : '');
    if (!member_rate_limit('feedback_submit', $rateKey, 5, 5, 900)) {
        member_json(429, [
            'error' => 'Too many feedback submissions in a short time. Please try again in a few minutes.',
            'code' => 'RATE_LIMITED',
        ]);
    }

    try {
        $insert = $pdo->prepare(
            'INSERT INTO feedback (member_id, name, email, category, message, request_token, request_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $memberId,
            $clean['name'],
            $clean['email'],
            $clean['category'],
            $clean['message'],
            $requestToken,
            $requestHash,
        ]);
        $feedbackId = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        // Handle concurrent duplicate request_token race cleanly.
        if ((int)($e->errorInfo[1] ?? 0) === 1062 && $requestToken !== null) {
            $raceStmt = $pdo->prepare('SELECT id, member_id, category, request_hash, created_at FROM feedback WHERE request_token = ?');
            $raceStmt->execute([$requestToken]);
            $existing = $raceStmt->fetch();
            if ($existing) {
                $existingMemberId = $existing['member_id'] !== null ? (int)$existing['member_id'] : null;
                if ($existingMemberId === $memberId && is_string($existing['request_hash']) && hash_equals($existing['request_hash'], (string)$requestHash)) {
                    member_json(200, [
                        'feedback_id' => (int)$existing['id'],
                        'category' => (string)$existing['category'],
                        'is_member' => $existingMemberId !== null,
                        'created_at' => member_format_taipei((string)$existing['created_at']),
                        'idempotent_replay' => true,
                        'message' => 'Thank you for your feedback! Our team has received your message.',
                    ]);
                }
                member_json(409, [
                    'error' => 'This feedback submission token was already used for a different message.',
                    'code' => 'IDEMPOTENCY_CONFLICT',
                ]);
            }
        }
        throw $e;
    }

    $rowStmt = $pdo->prepare('SELECT created_at FROM feedback WHERE id = ?');
    $rowStmt->execute([$feedbackId]);
    $createdAt = (string)$rowStmt->fetchColumn();

    member_json(201, [
        'feedback_id' => $feedbackId,
        'category' => $clean['category'],
        'is_member' => $memberId !== null,
        'created_at' => member_format_taipei($createdAt),
        'idempotent_replay' => false,
        'message' => 'Thank you for your feedback! Our team has received your message.',
    ]);
} catch (RuntimeException | PDOException $e) {
    member_json(503, [
        'error' => 'Feedback service is temporarily unavailable. Please try again later.',
        'code' => 'SERVICE_UNAVAILABLE',
    ]);
}
