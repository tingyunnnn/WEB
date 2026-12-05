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
 * Fetch 30-day completed pickup sales quantities for active meals and desserts.
 * Uses orders.completed_at (stored in UTC) and sums order_items.quantity.
 * Excludes cancelled, uncompleted, out-of-window orders, inactive items, and drinks.
 *
 * @return array<int, int> Map of food_item_id => total quantity ordered
 */
function tidebites_fetch_recent_sales_counts(PDO $pdo, ?DateTimeImmutable $now = null, int $windowDays = 30): array
{
    $windowDays = max(1, $windowDays);
    $utc = new DateTimeZone('UTC');
    $nowUtc = ($now ?? new DateTimeImmutable('now', new DateTimeZone(TIDEBITES_TIMEZONE)))->setTimezone($utc);
    $windowStart = $nowUtc->modify('-' . $windowDays . ' days')->format('Y-m-d H:i:s');
    $windowEnd = $nowUtc->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        "SELECT oi.food_item_id, SUM(oi.quantity) AS total_qty
         FROM order_items oi
         INNER JOIN orders o ON o.id = oi.order_id
         INNER JOIN food_items f ON f.id = oi.food_item_id
         WHERE o.order_status = 'completed'
           AND o.completed_at IS NOT NULL
           AND o.completed_at >= :window_start
           AND o.completed_at <= :window_end
           AND f.is_active = 1
           AND f.category IN ('meals', 'desserts')
         GROUP BY oi.food_item_id"
    );
    $stmt->execute([
        ':window_start' => $windowStart,
        ':window_end' => $windowEnd,
    ]);

    $counts = [];
    foreach ($stmt->fetchAll() as $row) {
        $foodId = (int)($row['food_item_id'] ?? 0);
        $qty = (int)($row['total_qty'] ?? 0);
        if ($foodId > 0 && $qty > 0) {
            $counts[$foodId] = $qty;
        }
    }
    return $counts;
}

/**
 * Deterministically select up to $limit active meals/desserts combining recent sales
 * popularity with daily rotation for a given Asia/Taipei date:
 *   1. Popular Pick  — highest-selling meal in the past 30 days (fallback: daily meal, DAILY PICK)
 *   2. Sweet Favorite — highest-selling dessert in the past 30 days (fallback: daily dessert, DAILY PICK)
 *   3. Daily Pick    — another active meal via deterministic daily rotation
 * Backfills across active meals/desserts if one category is short. Never includes drinks or inactive items.
 *
 * @param array<int, array<string, mixed>> $activeItems
 * @param array<int, int> $salesByFoodId Map of food_item_id => completed quantity sold
 */
function tidebites_pick_daily_recommendations(
    array $activeItems,
    string $taipeiDate,
    int $limit = 3,
    array $salesByFoodId = []
): array {
    $limit = max(0, $limit);
    if ($limit === 0 || !$activeItems) {
        return [];
    }

    $meals = [];
    $desserts = [];
    foreach ($activeItems as $row) {
        if (array_key_exists('is_active', $row) && (int)$row['is_active'] !== 1) {
            continue;
        }
        $category = (string)($row['category'] ?? '');
        if ($category === 'meals') {
            $meals[] = $row;
        } elseif ($category === 'desserts') {
            $desserts[] = $row;
        }
    }

    $dailyCompare = static function (array $a, array $b) use ($taipeiDate): int {
        $idA = (int)$a['id'];
        $idB = (int)$b['id'];
        $hashA = hash('sha256', 'tidebites-daily-rec-v1:' . $taipeiDate . ':' . $idA);
        $hashB = hash('sha256', 'tidebites-daily-rec-v1:' . $taipeiDate . ':' . $idB);
        $cmp = strcmp($hashA, $hashB);
        return $cmp !== 0 ? $cmp : ($idA <=> $idB);
    };

    $sortDeterministic = static function (array &$rows) use ($dailyCompare): void {
        usort($rows, $dailyCompare);
    };

    $sortDeterministic($meals);
    $sortDeterministic($desserts);

    $picked = [];
    $usedIds = [];
    $addPick = static function (?array $row, string $label, string $source) use (&$picked, &$usedIds): void {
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
            'source' => $source,
        ];
    };

    $pickTopSold = static function (array $candidates) use (&$usedIds, $salesByFoodId, $dailyCompare): ?array {
        $sold = [];
        foreach ($candidates as $row) {
            $id = (int)$row['id'];
            if (isset($usedIds[$id])) continue;
            $qty = (int)($salesByFoodId[$id] ?? 0);
            if ($qty > 0) {
                $sold[] = $row;
            }
        }
        if (!$sold) {
            return null;
        }
        usort($sold, static function (array $a, array $b) use ($salesByFoodId, $dailyCompare): int {
            $qtyA = (int)($salesByFoodId[(int)$a['id']] ?? 0);
            $qtyB = (int)($salesByFoodId[(int)$b['id']] ?? 0);
            if ($qtyA !== $qtyB) {
                return $qtyB <=> $qtyA;
            }
            return $dailyCompare($a, $b);
        });
        return $sold[0];
    };

    $pickFirstDaily = static function (array $candidates) use (&$usedIds): ?array {
        foreach ($candidates as $row) {
            if (!isset($usedIds[(int)$row['id']])) {
                return $row;
            }
        }
        return null;
    };

    // Slot 1: Popular Pick (top-selling meal) or daily meal fallback
    if (count($picked) < $limit && $meals) {
        $topMeal = $pickTopSold($meals);
        if ($topMeal !== null) {
            $addPick($topMeal, 'POPULAR PICK', 'popular');
        } else {
            $addPick($pickFirstDaily($meals), 'DAILY PICK', 'daily');
        }
    }

    // Slot 2: Sweet Favorite (top-selling dessert) or daily dessert fallback
    if (count($picked) < $limit && $desserts) {
        $topDessert = $pickTopSold($desserts);
        if ($topDessert !== null) {
            $addPick($topDessert, 'SWEET FAVORITE', 'popular');
        } else {
            $addPick($pickFirstDaily($desserts), 'DAILY PICK', 'daily');
        }
    }

    // Slot 3: Daily Pick (another active meal via deterministic daily rotation)
    if (count($picked) < $limit && $meals) {
        $dailyMeal = $pickFirstDaily($meals);
        if ($dailyMeal !== null) {
            $addPick($dailyMeal, 'DAILY PICK', 'daily');
        }
    }

    // Backfill across remaining active meals/desserts in deterministic order if fewer than $limit.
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
            $addPick($row, 'DAILY PICK', 'daily');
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
    $salesByFoodId = tidebites_fetch_recent_sales_counts($pdo, $now, 30);
    $items = tidebites_pick_daily_recommendations($rows, $taipeiDate, $limit, $salesByFoodId);

    return [
        'date' => $taipeiDate,
        'timezone' => TIDEBITES_TIMEZONE,
        'window_days' => 30,
        'count' => count($items),
        'items' => $items,
    ];
}
