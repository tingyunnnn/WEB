<?php
declare(strict_types=1);
if (!defined('TB_ADMIN_ENTRY')) { http_response_code(404); exit; }
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/upload.php';
function admin_food(PDO $pdo, int $id, bool $lock = false): array
{
    $query = $pdo->prepare('SELECT * FROM food_items WHERE id=?' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$id]);
    $food = $query->fetch();
    if (!$food) throw new OutOfBoundsException('Food not found.');
    $q=$pdo->prepare('SELECT upgrade_price,is_active AS drink_enabled,is_default AS drink_default FROM drink_options WHERE food_item_id=?');
    $q->execute([$id]); $settings=$q->fetch();
    return $food + ($settings ?: ['upgrade_price'=>0,'drink_enabled'=>0,'drink_default'=>0]);
}
function admin_get_food(int $id): array
{
    try { return admin_food(tidebites_pdo(), $id); }
    catch (OutOfBoundsException) { admin_fail(404, 'This food item could not be found. It may have been deleted.'); }
}
/** A single transaction owns each data change. New files are cleaned only after rollback. */
function admin_save_food(PDO $pdo, ?int $id, array $values, ?string $newImage): bool
{
    $old = null;
    try {
        $pdo->beginTransaction();
        if ($id !== null) $old = admin_food($pdo, $id, true);
        $image = $newImage ?? ($old['image_path'] ?? null);
        if($values['category']==='drinks' && $image===null) $image='assets/images/icon.png';
        if ($image === null || ($values['category']!=='drinks' && $image==='assets/images/icon.png')) throw new InvalidArgumentException('Image required for meals and desserts.');
        $promoTag = trim((string)($values['promo_tag'] ?? ''));
        $params = [$values['name'], $values['description'], $values['price'], $values['category'], $image,
            $values['image_alt'], $promoTag !== '' ? $promoTag : null, (int)$values['sort_order'], (int)$values['is_active']];
        if ($id === null) {
            $query = $pdo->prepare('INSERT INTO food_items (name,description,price,category,image_path,image_alt,promo_tag,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,?)');
        } else {
            $query = $pdo->prepare('UPDATE food_items SET name=?,description=?,price=?,category=?,image_path=?,image_alt=?,promo_tag=?,sort_order=?,is_active=? WHERE id=?');
            $params[] = $id;
        }
        $query->execute($params);
        $foodId=$id ?? (int)$pdo->lastInsertId();
        if($values['category']==='drinks') {
            // Serialize default selection; unique generated slot also prevents two defaults.
            $pdo->query('SELECT food_item_id FROM drink_options ORDER BY food_item_id FOR UPDATE')->fetchAll();
            if($values['drink_default']) $pdo->exec('UPDATE drink_options SET is_default=0 WHERE is_default=1');
            $q=$pdo->prepare('INSERT INTO drink_options(food_item_id,upgrade_price,is_active,is_default) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE upgrade_price=VALUES(upgrade_price),is_active=VALUES(is_active),is_default=VALUES(is_default)');
            $q->execute([$foodId,$values['upgrade_price'],$values['drink_enabled'],$values['drink_default']]);
        } else { $q=$pdo->prepare('DELETE FROM drink_options WHERE food_item_id=?'); $q->execute([$foodId]); }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (!admin_cleanup_image($pdo, $newImage)) error_log('TideBites: an unused upload needs local cleanup.');
        throw $error;
    }
    return $newImage !== null && $old !== null ? admin_cleanup_image($pdo, $old['image_path']) : true;
}
