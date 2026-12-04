<?php
declare(strict_types=1);
if (!defined('TB_ADMIN_ENTRY')) { http_response_code(404); exit; }

require_once dirname(__DIR__, 2) . '/config/feedback.php';

function admin_feedback_id(mixed $id): int
{
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id) || (int)$id > 4294967295) {
        admin_fail(404, 'This feedback entry could not be found.');
    }
    return (int)$id;
}

function admin_feedback_time(?string $utc): string
{
    if ($utc === null || trim($utc) === '') return '—';
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Taipei'))
        ->format('M j, Y · H:i');
}

function admin_feedback_optional(?string $value): string
{
    return $value === null || trim($value) === '' ? 'Not provided' : $value;
}
