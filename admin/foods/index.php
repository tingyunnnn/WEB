<?php
declare(strict_types=1);
define('TB_ADMIN_ENTRY', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
admin_method(['GET']);
$admin = admin_require();
$search = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 150)) : '';
$category = is_string($_GET['category'] ?? null) && in_array($_GET['category'], ['meals', 'desserts', 'drinks'], true) ? $_GET['category'] : '';
$status = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['0', '1'], true) ? $_GET['status'] : '';
$where = $params = [];
if ($search !== '') {
    $where[] = "(name LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!')";
    $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
    $params[] = $pattern; $params[] = $pattern;
}
if ($category !== '') { $where[] = 'category=?'; $params[] = $category; }
if ($status !== '') { $where[] = 'is_active=?'; $params[] = (int)$status; }
$pdo = tidebites_pdo();
$query = $pdo->prepare('SELECT * FROM food_items' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY sort_order,id');
$query->execute($params);
$foods = $query->fetchAll();
$stats = $pdo->query('SELECT COUNT(*) AS total,COALESCE(SUM(is_active=1),0) AS active,COALESCE(SUM(is_active=0),0) AS inactive FROM food_items')->fetch();
$pageTitle = 'Food Management';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Food Management</h1></div><a class="button primary" href="<?= e(admin_url('foods/create.php')) ?>"><span aria-hidden="true">＋</span> Add Food Item</a></div>
<section class="stats" aria-label="Menu statistics">
  <div><span>Total Items</span><strong><?= e($stats['total']) ?></strong></div>
  <div><span><i class="dot active" aria-hidden="true"></i> Active Items</span><strong><?= e($stats['active']) ?></strong></div>
  <div><span><i class="dot" aria-hidden="true"></i> Inactive Items</span><strong><?= e($stats['inactive']) ?></strong></div>
</section>
<section class="menu-panel" aria-label="Food items">
  <form class="filters" method="get" action="<?= e(admin_url('foods/index.php')) ?>">
    <div class="field search-field"><label for="q">Search food</label><input type="search" id="q" name="q" placeholder="Search by name or description" value="<?= e($search) ?>" maxlength="150"></div>
    <div class="field"><label for="category">Category</label><select id="category" name="category"><option value="">All categories</option><?php foreach (['meals' => 'Meals', 'desserts' => 'Desserts', 'drinks'=>'Drinks'] as $value => $label): ?><option value="<?= $value ?>"<?= $category === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="status">Status</label><select id="status" name="status"><option value="">All statuses</option><option value="1"<?= $status === '1' ? ' selected' : '' ?>>Active</option><option value="0"<?= $status === '0' ? ' selected' : '' ?>>Inactive</option></select></div>
    <button class="button" type="submit">Apply Filters</button><a class="clear-filters" href="<?= e(admin_url('foods/index.php')) ?>">Reset</a>
  </form>
  <div class="table-labels food-table-labels" aria-hidden="true"><span>Order</span><span>Food item</span><span>Price</span><span>Category</span><span>Status</span><span>Actions</span><span></span></div>
  <div class="food-list" data-reorder-url="<?= e(admin_url('foods/reorder.php')) ?>" data-reorder-csrf="<?= e(admin_csrf()) ?>">
    <?php foreach ($foods as $food): ?>
    <article class="food-row" data-food-id="<?= e($food['id']) ?>" draggable="true">
      <div class="food-order">
        <button type="button" class="drag-handle" aria-label="Drag to reorder <?= e($food['name']) ?> (or press Alt + Up/Down)" title="Drag to reorder">
          <svg viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true"><circle cx="5.5" cy="3.5" r="1.35"/><circle cx="10.5" cy="3.5" r="1.35"/><circle cx="5.5" cy="8" r="1.35"/><circle cx="10.5" cy="8" r="1.35"/><circle cx="5.5" cy="12.5" r="1.35"/><circle cx="10.5" cy="12.5" r="1.35"/></svg>
        </button>
        <span class="food-order-num"><?= e($food['sort_order']) ?></span>
      </div>
      <div class="food-info"><img src="<?= e(admin_image_url($food['image_path'])) ?>" alt="<?= e($food['image_alt']) ?>" width="88" height="76" loading="lazy"><div><h2><?= e($food['name']) ?><?php if (!empty($food['promo_tag'])): ?> <span class="promo-tag-badge"><?= e($food['promo_tag']) ?></span><?php endif; ?></h2></div></div>
      <div class="food-price"><span class="mobile-label">Price</span><strong>NT$<?= e(number_format((float)$food['price'], 0, '.', ',')) ?></strong></div>
      <div class="food-category"><span><?= e(ucfirst($food['category'])) ?></span></div>
      <div class="food-status"><form method="post" action="<?= e(admin_url('foods/status.php')) ?>" class="status-switch-form"><?php admin_csrf_field(); ?><input type="hidden" name="id" value="<?= e($food['id']) ?>"><input type="hidden" name="is_active" value="<?= $food['is_active'] ? '0' : '1' ?>"><button class="status-switch <?= $food['is_active'] ? 'is-active' : 'is-inactive' ?>" type="submit" role="switch" aria-checked="<?= $food['is_active'] ? 'true' : 'false' ?>" aria-label="<?= $food['is_active'] ? 'Active, click to deactivate ' : 'Inactive, click to activate ' ?><?= e($food['name']) ?>" title="<?= $food['is_active'] ? 'Click to deactivate' : 'Click to activate' ?>"><span class="status-switch-label"><?= $food['is_active'] ? 'Active' : 'Inactive' ?></span><span class="status-switch-knob" aria-hidden="true"></span></button></form></div>
      <div class="food-actions"><a class="button compact" href="<?= e(admin_url('foods/edit.php?id=' . $food['id'])) ?>" aria-label="Edit <?= e($food['name']) ?>">Edit</a></div>
      <div class="food-delete"><a class="delete-icon-btn" href="<?= e(admin_url('foods/delete.php?id=' . $food['id'])) ?>" aria-label="Delete <?= e($food['name']) ?>" title="Delete"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg></a></div>
    </article>
    <?php endforeach; ?>
    <?php if (!$foods): ?><div class="empty-state"><h2>No food items found</h2><p>Try another search or clear your filters.</p><a href="<?= e(admin_url('foods/create.php')) ?>">Add your next food item →</a></div><?php endif; ?>
  </div>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
