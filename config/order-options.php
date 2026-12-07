<?php
declare(strict_types=1);

// Library only: shared order options for api/orders/*. Never a public endpoint.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

/** Single source of truth for campus pickup locations (stored in orders.delivery_location). */
function tidebites_pickup_locations(): array
{
    return ['Campus Main Gate', 'Student Center', 'Library Entrance'];
}

const TIDEBITES_TIMEZONE = 'Asia/Taipei';
const TIDEBITES_MEMBER_MAX_PREORDER_DAYS = 7;
const TIDEBITES_CANCEL_MIN_HOURS = 24;

/** Business hours as [first slot hour, last slot hour], by ISO weekday (1 = Monday ... 7 = Sunday). */
function tidebites_business_hours(int $isoWeekday): array
{
    if ($isoWeekday <= 5) return [11, 21]; // Monday - Friday 11:00 - 21:00
    if ($isoWeekday === 6) return [12, 21]; // Saturday 12:00 - 21:00
    return [12, 20];                        // Sunday 12:00 - 20:00
}

/** Generate hourly slots for a given Asia/Taipei calendar day, optionally filtered by an earliest DateTimeImmutable. */
function tidebites_slots_for_day(DateTimeImmutable $dayMidnight, ?DateTimeImmutable $earliest = null): array
{
    [$open, $close] = tidebites_business_hours((int)$dayMidnight->format('N'));
    $slots = [];
    for ($h = $open; $h <= $close; $h++) {
        $slot = $dayMidnight->setTime($h, 0);
        if ($earliest === null || $slot >= $earliest) {
            $slots[] = $slot->format('H:i');
        }
    }
    return $slots;
}

/**
 * Pickup schedule in Asia/Taipei (P18 & P19):
 * - Same-day (today, offset 0):
 *   - before 10:00: any business-hour slot today;
 *   - 10:00-19:59: today, no earlier than now + 1 hour rounded up to the next whole hour;
 *   - 20:00-20:59: same-day ordering paused;
 *   - from 21:00: same-day ordering ended for today.
 * - Guests ($isMember = false): ONLY today's remaining valid slots. Never tomorrow or future dates.
 * - Signed-in members ($isMember = true): today (if slots remain) through today + 7 days inclusive.
 */
function tidebites_pickup_schedule(bool $isMember = false, ?DateTimeImmutable $now = null): array
{
    $zone = new DateTimeZone(TIDEBITES_TIMEZONE);
    $now = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone);
    $todayMidnight = $now->setTime(0, 0);
    $todayDate = $todayMidnight->format('Y-m-d');
    $hour = (int)$now->format('G');

    $todaySlots = [];
    $todayMessage = '';
    if ($hour === 20) {
        $todayMessage = 'Same-day ordering is paused between 20:00 and 21:00.';
    } elseif ($hour >= 21) {
        $todayMessage = "Today's same-day pickup times have ended.";
    } else {
        $earliest = null;
        if ($hour >= 10) {
            $plusHour = $now->modify('+1 hour');
            $earliest = $plusHour->setTime((int)$plusHour->format('G'), 0);
            if ($earliest < $plusHour) {
                $earliest = $earliest->modify('+1 hour');
            }
        }
        $todaySlots = tidebites_slots_for_day($todayMidnight, $earliest);
        if (!$todaySlots) {
            $todayMessage = 'No same-day pickup times are left today.';
        }
    }

    $dates = [];
    if ($todaySlots) {
        $dates[] = [
            'date' => $todayDate,
            'day_kind' => 'today',
            'day_offset' => 0,
            'is_preorder' => false,
            'label' => 'Today · ' . $todayMidnight->format('D, M j') . ' (' . $todayDate . ')',
            'short_label' => 'Today · ' . $todayDate,
            'slots' => $todaySlots,
        ];
    }

    if ($isMember) {
        for ($offset = 1; $offset <= TIDEBITES_MEMBER_MAX_PREORDER_DAYS; $offset++) {
            $d = $todayMidnight->modify('+' . $offset . ' days');
            $dStr = $d->format('Y-m-d');
            $dSlots = tidebites_slots_for_day($d, null);
            if (!$dSlots) continue;
            $prefix = $offset === 1 ? 'Tomorrow · ' : '';
            $dates[] = [
                'date' => $dStr,
                'day_kind' => $offset === 1 ? 'tomorrow' : 'future',
                'day_offset' => $offset,
                'is_preorder' => true,
                'label' => $prefix . $d->format('D, M j') . ' (' . $dStr . ')',
                'short_label' => ($offset === 1 ? 'Tomorrow · ' : $d->format('D') . ' · ') . $dStr,
                'slots' => $dSlots,
            ];
        }
    }

    $accepting = count($dates) > 0;
    $first = $accepting ? $dates[0] : null;
    $message = '';
    if (!$accepting) {
        $message = $todayMessage . ' Sign in or join TideBites Rewards to preorder up to 7 days in advance.';
    } elseif ($isMember && !$todaySlots && $todayMessage !== '') {
        $message = $todayMessage . ' You can preorder for tomorrow or up to 7 days ahead.';
    }

    return [
        'accepting' => $accepting,
        'is_member' => $isMember,
        'today_date' => $todayDate,
        'max_advance_days' => $isMember ? TIDEBITES_MEMBER_MAX_PREORDER_DAYS : 0,
        'day' => $first ? $first['day_kind'] : null,
        'date' => $first ? $first['date'] : null,
        'slots' => $first ? $first['slots'] : [],
        'dates' => $dates,
        'today_available' => count($todaySlots) > 0,
        'today_message' => $todayMessage,
        'message' => $message,
    ];
}

/**
 * Validate a requested "YYYY-MM-DD HH:MM" pickup time against Asia/Taipei rules & member privilege.
 * Returns ['valid' => true, 'utc', 'local', 'date', 'time', 'day_offset', 'is_preorder']
 * or ['valid' => false, 'code', 'error', 'schedule'].
 */
function tidebites_validate_pickup_time(string $requested, bool $isMember = false, ?DateTimeImmutable $now = null): array
{
    $zone = new DateTimeZone(TIDEBITES_TIMEZONE);
    $now = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone);
    $schedule = tidebites_pickup_schedule($isMember, $now);

    if (!preg_match('/\A(\d{4}-\d{2}-\d{2}) (\d{2}:00)\z/', $requested, $m)) {
        return [
            'valid' => false,
            'code' => 'PICKUP_TIME_UNAVAILABLE',
            'error' => 'Please choose a valid pickup date and hourly pickup time.',
            'schedule' => $schedule,
        ];
    }

    $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $requested, $zone);
    if ($local === false || $local->format('Y-m-d H:i') !== $requested) {
        return [
            'valid' => false,
            'code' => 'PICKUP_TIME_UNAVAILABLE',
            'error' => 'The selected pickup date is invalid.',
            'schedule' => $schedule,
        ];
    }

    $todayMidnight = $now->setTime(0, 0);
    $reqMidnight = $local->setTime(0, 0);
    $dayOffset = (int)$todayMidnight->diff($reqMidnight)->format('%r%a');

    if ($dayOffset < 0) {
        return [
            'valid' => false,
            'code' => 'PICKUP_TIME_UNAVAILABLE',
            'error' => 'The selected pickup date has already passed. Please choose an available date.',
            'schedule' => $schedule,
        ];
    }

    if ($dayOffset > 0 && !$isMember) {
        return [
            'valid' => false,
            'code' => 'MEMBER_PREORDER_REQUIRED',
            'error' => 'Advance preorders for future dates are available to signed-in members only. Guests can book same-day pickup times.',
            'schedule' => $schedule,
        ];
    }

    if ($dayOffset > TIDEBITES_MEMBER_MAX_PREORDER_DAYS) {
        return [
            'valid' => false,
            'code' => 'PICKUP_DATE_OUT_OF_RANGE',
            'error' => 'Members can preorder up to ' . TIDEBITES_MEMBER_MAX_PREORDER_DAYS . ' days in advance.',
            'schedule' => $schedule,
        ];
    }

    foreach ($schedule['dates'] as $entry) {
        if ($entry['date'] === $m[1]) {
            if (in_array($m[2], $entry['slots'], true)) {
                return [
                    'valid' => true,
                    'utc' => $local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                    'local' => $requested,
                    'date' => $m[1],
                    'time' => $m[2],
                    'day_offset' => $dayOffset,
                    'is_preorder' => $dayOffset > 0,
                ];
            }
            return [
                'valid' => false,
                'code' => 'PICKUP_TIME_UNAVAILABLE',
                'error' => 'The selected pickup time is not available for ' . $m[1] . '. Please choose another slot.',
                'schedule' => $schedule,
            ];
        }
    }

    $fallbackError = $schedule['accepting']
        ? ($dayOffset === 0 && $schedule['today_message'] !== ''
            ? $schedule['today_message'] . ' Please select another available date.'
            : 'The selected pickup time is no longer available. Please choose another pickup time.')
        : $schedule['message'];

    return [
        'valid' => false,
        'code' => 'PICKUP_TIME_UNAVAILABLE',
        'error' => $fallbackError,
        'schedule' => $schedule,
    ];
}

/**
 * Backward-compatible wrapper returning UTC DATETIME string or null when not bookable.
 */
function tidebites_pickup_time_utc(string $requested, ?DateTimeImmutable $now = null, bool $isMember = false): ?string
{
    $res = tidebites_validate_pickup_time($requested, $isMember, $now);
    return $res['valid'] ? $res['utc'] : null;
}

/**
 * Compute cancellation eligibility and Asia/Taipei deadline for an order row (P20).
 * Eligible only when order_status === 'placed' and pickup_time - now >= 24 hours.
 */
function tidebites_order_cancel_meta(array $order, ?DateTimeImmutable $now = null): array
{
    $status = (string)($order['order_status'] ?? 'placed');
    $isPreorder = (int)($order['is_preorder'] ?? 0) === 1;
    $pickupRaw = $order['pickup_time'] ?? null;

    $utcZone = new DateTimeZone('UTC');
    $taipeiZone = new DateTimeZone(TIDEBITES_TIMEZONE);
    $nowUtc = ($now ?? new DateTimeImmutable('now', $utcZone))->setTimezone($utcZone);

    $deadlineUtc = null;
    $deadlineTaipei = null;
    if (is_string($pickupRaw) && trim($pickupRaw) !== '') {
        try {
            $pickupUtc = new DateTimeImmutable($pickupRaw, $utcZone);
            $deadlineUtc = $pickupUtc->modify('-' . TIDEBITES_CANCEL_MIN_HOURS . ' hours');
            $deadlineTaipei = $deadlineUtc->setTimezone($taipeiZone)->format('Y-m-d H:i');
        } catch (Throwable) {
            $deadlineUtc = null;
            $deadlineTaipei = null;
        }
    }

    $canCancel = false;
    $reason = '';
    if ($status === 'cancelled') {
        $reason = 'This order has already been cancelled.';
    } elseif ($status === 'completed') {
        $reason = 'Completed orders cannot be cancelled.';
    } elseif ($status === 'no_show') {
        $reason = 'No Show orders cannot be cancelled.';
    } elseif ($status !== 'placed') {
        $reason = 'This order is no longer eligible for cancellation.';
    } elseif ($deadlineUtc === null) {
        $reason = 'Orders without a scheduled pickup time cannot be cancelled.';
    } elseif ($nowUtc->getTimestamp() > $deadlineUtc->getTimestamp()) {
        $reason = 'Orders can only be cancelled at least ' . TIDEBITES_CANCEL_MIN_HOURS . ' hours before pickup time.';
    } else {
        $canCancel = true;
    }

    return [
        'order_status' => $status,
        'is_preorder' => $isPreorder,
        'can_cancel' => $canCancel,
        'cancel_deadline' => $deadlineTaipei,
        'cancel_reason' => $reason,
    ];
}

/** Pickup timestamps are stored in UTC to the second. */
function tidebites_order_can_mark_no_show(array $order, ?DateTimeImmutable $now = null): bool
{
    if (($order['order_status'] ?? '') !== 'placed' || empty($order['pickup_time'])) return false;
    $utc = new DateTimeZone('UTC');
    return (new DateTimeImmutable($order['pickup_time'], $utc))->getTimestamp()
        < ($now ?? new DateTimeImmutable('now', $utc))->getTimestamp();
}

/** Phone: digits with optional leading +, spaces, hyphens or parentheses; 8-15 digits in total. */
function tidebites_valid_phone(string $phone): bool
{
    if (!preg_match('/\A\+?[0-9 ()\-]+\z/', $phone)) return false;
    $digits = strlen(preg_replace('/\D/', '', $phone));
    return $digits >= 8 && $digits <= 15;
}
