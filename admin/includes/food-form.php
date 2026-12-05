<?php if (!defined('TB_ADMIN_ENTRY')) { http_response_code(404); exit; } ?>
<a class="back-link" href="<?= e(admin_url('foods/index.php')) ?>">← Food Management</a>
<div class="page-heading"><div><h1><?= e($pageTitle) ?></h1></div><?php if ($editing): ?><span class="item-id">Item #<?= e($id) ?></span><?php endif; ?></div>
<?php if ($errors): ?><div class="notice error" role="alert"><strong><?= e($errors['form'] ?? 'Please check the highlighted fields.') ?></strong><p>Your text has been kept. If you selected a new image, choose it again before saving.</p></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" action="<?= e(admin_url($editing ? 'foods/edit.php?id=' . $id : 'foods/create.php')) ?>" class="food-form">
  <?php admin_csrf_field(); ?>
  <?php if (!$editing): ?><input type="hidden" name="form_token" value="<?= e($formToken) ?>"><?php endif; ?>
  <div class="form-grid">
    <section class="panel details-panel"><div class="panel-heading is-compact"><span class="section-number">01</span><h2>Food details</h2></div>
      <div class="field"><label for="name">Food Name <span class="required">*</span></label><input id="name" name="name" value="<?= e($values['name']) ?>" maxlength="150" required<?= admin_field_attributes('name', $errors) ?>><?php admin_field_error('name', $errors); ?></div>
      <div class="field"><label for="description">Description <span class="required">*</span></label><textarea id="description" name="description" rows="5" required<?= admin_field_attributes('description', $errors) ?>><?= e($values['description']) ?></textarea><?php admin_field_error('description', $errors); ?></div>
      <div class="field-pair"><div class="field"><label for="price">Price (NT$) <span class="required">*</span></label><input id="price" name="price" type="number" min="0" max="99999999" step="1" inputmode="numeric" value="<?= e($values['price']) ?>" required<?= admin_field_attributes('price', $errors) ?>><p class="hint">Whole NT dollars. Zero is allowed.</p><?php admin_field_error('price', $errors); ?></div>
      <div class="field"><label for="category">Category <span class="required">*</span></label><select id="category" name="category" required<?= admin_field_attributes('category', $errors) ?>><?php foreach (['meals' => 'Meals', 'desserts' => 'Desserts', 'drinks'=>'Drinks'] as $value => $label): ?><option value="<?= $value ?>"<?= $values['category'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select><?php admin_field_error('category', $errors); ?></div></div>
      <div class="field"><label for="promo_tag">Limited-Time Campaign Tag <span class="hint">(Optional)</span></label><input id="promo_tag" name="promo_tag" list="promo-tag-presets" maxlength="50" value="<?= e($values['promo_tag'] ?? '') ?>" placeholder="e.g. Midterm Special, Finals Special, Limited Edition"<?= admin_field_attributes('promo_tag', $errors) ?>><datalist id="promo-tag-presets"><option value="Midterm Special"></option><option value="Finals Special"></option><option value="Limited Edition"></option><option value="Seasonal Pick"></option></datalist><p class="hint">Shown on customer menu cards &amp; dish details. Leave blank to remove; use Availability Status to turn supply on or off.</p><?php admin_field_error('promo_tag', $errors); ?></div>
    </section>
    <section class="panel image-panel"><div class="panel-heading is-compact"><span class="section-number">02</span><h2>Food image</h2></div>
      <div class="image-preview"><img id="image-preview" src="<?= e(admin_image_url($food['image_path'] ?? 'assets/images/icon.png')) ?>" alt="<?= $editing ? e($food['image_alt']) : 'Food image preview' ?>" class="<?= $editing ? '' : 'placeholder-image' ?>"><span id="preview-label"><?= $editing ? 'Current image' : 'Your image will appear here' ?></span></div>
      <div class="field"><label for="image"><?= $editing ? 'Replace Food Image' : 'Food Image *' ?></label><div class="file-control"><input id="image" name="image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"<?= $editing || $values['category']==='drinks' ? '' : ' required' ?> data-new-food="<?= $editing ? '0' : '1' ?>" aria-describedby="image-hint<?= isset($errors['image']) ? ' error-image' : '' ?>"<?= isset($errors['image']) ? ' aria-invalid="true"' : '' ?>><span class="file-button" aria-hidden="true">Choose Image</span><span id="file-name" aria-hidden="true">JPG, PNG or WebP</span></div><p class="hint" id="image-hint">JPG, PNG or WebP · Up to 2 MiB<br>Up to 6,000 px per side and 16 megapixels.<?= $editing ? ' Leave empty to keep the current image.' : '' ?></p><?php admin_field_error('image', $errors); ?><p id="preview-error" class="field-error" role="status"></p></div>
      <div class="field"><label for="image_alt">Image Alt Text <span class="required">*</span></label><input id="image_alt" name="image_alt" value="<?= e($values['image_alt']) ?>" maxlength="500" required<?= admin_field_attributes('image_alt', $errors) ?>><?php admin_field_error('image_alt', $errors); ?></div>
    </section>
    <section class="panel availability-panel"><div class="panel-heading is-compact"><span class="section-number">03</span><h2>Menu settings</h2></div>
      <div class="field-pair"><div class="field"><label for="sort_order">Display Order <span class="required">*</span></label><input id="sort_order" name="sort_order" type="number" min="0" max="65535" step="1" value="<?= e($values['sort_order']) ?>" required<?= admin_field_attributes('sort_order', $errors) ?>><p class="hint">Lower numbers appear first.</p><?php admin_field_error('sort_order', $errors); ?></div><div class="field"><label for="is_active">Availability Status <span class="required">*</span></label><select id="is_active" name="is_active" required<?= admin_field_attributes('is_active', $errors) ?>><option value="1"<?= (string)$values['is_active'] === '1' ? ' selected' : '' ?>>Active — available on the menu</option><option value="0"<?= (string)$values['is_active'] === '0' ? ' selected' : '' ?>>Inactive — keep off the menu</option></select><?php admin_field_error('is_active', $errors); ?></div></div>
    </section>
    <section class="panel drink-settings-panel" id="drink-settings">
      <div class="panel-heading is-compact"><span class="section-number">04</span><h2>Meal drink settings</h2></div>
      <p class="hint drink-settings-lead">For Drinks only. Meals include the available default drink. No Drink is always available.</p>
      <div class="drink-settings-grid">
        <div class="drink-checks">
          <label class="drink-check-option"><input type="checkbox" name="drink_enabled" value="1" <?= !empty($values['drink_enabled']) ? 'checked' : '' ?>><span>Available with meals</span></label>
          <label class="drink-check-option"><input type="checkbox" name="drink_default" value="1" <?= !empty($values['drink_default']) ? 'checked' : '' ?>><span>Included default drink</span></label>
        </div>
        <div class="field">
          <label for="upgrade_price">Meal upgrade price (NT$)</label>
          <input id="upgrade_price" name="upgrade_price" type="number" min="0" max="99999999" step="1" inputmode="numeric" value="<?= e(preg_replace('/\.00\z/', '', (string)($values['upgrade_price'] ?? '0'))) ?>">
          <?php admin_field_error('upgrade_price', $errors); ?>
        </div>
      </div>
      <p class="hint drink-settings-note">Drinks may use the brand placeholder until a photo is uploaded.</p>
    </section>
  </div>
  <div class="form-actions is-end"><div><a class="button" href="<?= e(admin_url('foods/index.php')) ?>">Cancel</a><button class="button primary" type="submit"><?= $editing ? 'Save Changes' : 'Save Food Item' ?></button></div></div>
</form>
