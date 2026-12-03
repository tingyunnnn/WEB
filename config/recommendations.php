<?php
declare(strict_types=1);

// Shared daily recommendation selection helper (Asia/Taipei calendar day).
// Library only — never directly web-accessible.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/order-options.php';

function tidebites_daily_recommendation_date(?DateTimeImmutable $now = null): string
{
    $zone = new DateTimeZone(TIDEBITES_TIMEZONE);
    return ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->format('Y-m-d');
}

/**
 * Deterministically select up to $limit active meals/desserts for a given Asia/Taipei date.
 * Prefers a balanced mix of 2 meals + 1 dessert when available and backfills from the other
 * eligible category if one is short. Never includes drinks or inactive items.
 */
function tidebites_pick_daily_recommendations(array $activeItems, string $taipeiDate, int $limit = 3): array
{
    $limit = max(0, $limit);
    if ($limit === 0 || !$activeItems) {
        return [];
    }

    $meals = [];
    $desserts = [];
    foreach ($activeItems as $row) {
        $category = (string)($row['category'] ?? '');
        if ($category === 'meals') {
            $meals[] = $row;
        } elseif ($category === 'desserts') {
            $desserts[] = $row;
        }
    }

    $sortDeterministic = static function (array &$rows) use ($taipeiDate): void {
        usort($rows, static function (array $a, array $b) use ($taipeiDate): int {
            $idA = (int)$a['id'];
            $idB = (int)$b['id'];
            $hashA = hash('sha256', 'tidebites-daily-rec-v1:' . $taipeiDate . ':' . $idA);
            $hashB = hash('sha256', 'tidebites-daily-rec-v1:' . $taipeiDate . ':' . $idB);
            $cmp = strcmp($hashA, $hashB);
            return $cmp !== 0 ? $cmp : ($idA <=> $idB);
        });
    };

    $sortDeterministic($meals);
    $sortDeterministic($desserts);

    $picked = [];
    $usedIds = [];
    $addPick = static function (?array $row, string $label) use (&$picked, &$usedIds): void {
        if ($row === null) return;
        $id = (int)$row['id'];
        if (isset($usedIds[$id])) return;
        $usedIds[$id] = true;
        $picked[] = [
            'id' => $id,
            'name' => (string)$row['name'],
            'description' => (string)$row['description'],
            'price' => (float)$row['price'],
            'category' => (string)$row['category'],
            'image_path' => (string)$row['image_path'],
            'image_alt' => (string)$row['image_alt'],
            'promo_tag' => ($row['promo_tag'] !== null && trim((string)$row['promo_tag']) !== '') ? (string)$row['promo_tag'] : null,
            'includes_drink' => (string)$row['category'] === 'meals',
            'sort_order' => (int)($row['sort_order'] ?? 0),
            'badge_label' => $label,
        ];
    };

    // Preferred balanced slots: 2 meals + 1 dessert (matching the existing carousel cadence).
    if (count($picked) < $limit && isset($meals[0])) {
        $addPick($meals[0], 'LUNCH BREAK');
    }
    if (count($picked) < $limit && isset($desserts[0])) {
        $addPick($desserts[0], 'SWEET BREAK');
    }
    if (count($picked) < $limit && isset($meals[1])) {
        $addPick($meals[1], 'COMFORT FOOD');
    }

    // Backfill from remaining active meals/desserts in deterministic order if fewer than $limit.
    if (count($picked) < $limit) {
        $remaining = [];
        foreach (array_merge($meals, $desserts) as $row) {
            if (!isset($usedIds[(int)$row['id']])) {
                $remaining[] = $row;
            }
        }
        $sortDeterministic($remaining);
        foreach ($remaining as $row) {
            if (count($picked) >= $limit) break;
            $fallbackLabel = (string)$row['category'] === 'desserts' ? 'SWEET BREAK' : 'DAILY PICK';
            $addPick($row, $fallbackLabel);
        }
    }

    return $picked;
}

function tidebites_fetch_daily_recommendations(PDO $pdo, ?DateTimeImmutable $now = null, int $limit = 3): array
{
    $taipeiDate = tidebites_daily_recommendation_date($now);
    $stmt = $pdo->prepare(
        "SELECT id, name, description, price, category, image_path, image_alt, promo_tag, sort_order
         FROM food_items
         WHERE is_active = 1 AND category IN ('meals', 'desserts')
         ORDER BY id ASC"
    );
    $stmt->execute();
    $rows = $stmt->fetchAll();
    $items = tidebites_pick_daily_recommendations($rows, $taipeiDate, $limit);

    return [
        'date' => $taipeiDate,
        'timezone' => TIDEBITES_TIMEZONE,
        'count' => count($items),
        'items' => $items,
    ];
}
