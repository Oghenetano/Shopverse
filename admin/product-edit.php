<?php
/**
 * ShopVerse - admin/product-edit.php[?id=]  : add / edit a product, with secure image upload.
 */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$product = null;
if ($id) {
    $st = $pdo->prepare('SELECT * FROM products WHERE id = ?'); $st->execute([$id]);
    $product = $st->fetch();
    if (!$product) { flash_set('error', 'Product not found.'); redirect('admin/products.php'); }
}

$errors = []; $imgErrors = [];
$cats = $pdo->query('SELECT id, name FROM categories WHERE parent_id IS NULL ORDER BY sort_order')->fetchAll();
$subs = $pdo->query('SELECT id, parent_id, name FROM categories WHERE parent_id IS NOT NULL ORDER BY sort_order')->fetchAll();

/* ------------------ actions ------------------ */
if (admin_is_post()) {
    $action = (string)($_POST['action'] ?? 'save');

    if ($product && $action === 'image_primary') {
        $pdo->prepare('UPDATE product_images SET is_primary = (id = ?) WHERE product_id = ?')->execute([(int)($_POST['image_id'] ?? 0), $id]);
        flash_set('success', 'Main image updated.');
        redirect('admin/product-edit.php?id=' . $id);
    }
    if ($product && $action === 'image_delete') {
        flash_set(admin_delete_image((int)($_POST['image_id'] ?? 0), $id) ? 'success' : 'error', 'Image removed.');
        redirect('admin/product-edit.php?id=' . $id);
    }

    // ---- save product ----
    [$savedId, $errors] = admin_product_save($id ?: null, $_POST);
    if (!$errors && $savedId) {
        $files = admin_normalize_files($_FILES['images'] ?? null);
        $slug = (string)$pdo->query('SELECT slug FROM products WHERE id = ' . (int)$savedId)->fetchColumn();
        [$n, $imgErrors] = $files ? admin_save_uploaded_images($savedId, $slug, $files) : [0, []];
        flash_set('success', ($id ? 'Product updated.' : 'Product created.') . ($n ? " $n image" . ($n > 1 ? 's' : '') . ' uploaded.' : ''));
        foreach ($imgErrors as $m) flash_set('warning', $m);
        redirect('admin/product-edit.php?id=' . $savedId);
    }
}

/* ------------------ form values ------------------ */
$v = $product ?: ['name' => '', 'brand' => '', 'description' => '', 'specifications' => '', 'category_id' => '', 'subcategory_id' => '', 'price' => '', 'old_price' => '',
                  'stock' => 0, 'weight_kg' => '0.50', 'sizes' => '', 'colors' => '', 'is_flash_sale' => 0, 'flash_sale_ends' => '', 'is_best_seller' => 0, 'is_new' => 1, 'is_featured' => 0, 'is_active' => 1];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $errors) {              // redisplay what the admin typed
    foreach (['name', 'brand', 'description', 'category_id', 'subcategory_id', 'price', 'old_price', 'stock', 'weight_kg', 'sizes', 'colors', 'flash_sale_ends'] as $k) $v[$k] = $_POST[$k] ?? '';
    $v['specifications'] = admin_parse_specs((string)($_POST['specifications'] ?? '')) ? json_encode(admin_parse_specs((string)$_POST['specifications'])) : '';
    foreach (['is_flash_sale', 'is_best_seller', 'is_new', 'is_featured', 'is_active'] as $k) $v[$k] = !empty($_POST[$k]) ? 1 : 0;
}
$specsText = ($_SERVER['REQUEST_METHOD'] === 'POST' && $errors) ? (string)($_POST['specifications'] ?? '') : admin_specs_to_text($v['specifications'] ?? '');
$flashVal = !empty($v['flash_sale_ends']) ? date('Y-m-d\TH:i', strtotime((string)$v['flash_sale_ends'])) : '';
$images = [];
if ($product) {
    $st = $pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order'); $st->execute([$id]);
    $images = $st->fetchAll();
}
$f   = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$adminTitle = $product ? 'Edit product' : 'Add product'; $adminActive = 'products';
$adminActions = '<a class="btn btn-outline btn-sm" href="' . e(url('admin/products.php')) . '"><i class="fa-solid fa-arrow-left"></i> All products</a>'
    . ($product ? ' <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="' . e(url('product-details.php?slug=' . urlencode($product['slug']))) . '">View in store</a>' : '');
require __DIR__ . '/_header.php';
?>
<?php if ($errors): ?><div class="alert alert-error" role="alert">Please fix the highlighted fields below.</div><?php endif; ?>

<div class="grid-main">
    <form class="card" id="productForm" method="post" enctype="multipart/form-data" action="<?= e(url('admin/product-edit.php' . ($id ? '?id=' . $id : ''))) ?>" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int)UPLOAD_MAX_BYTES ?>">

        <h2>Details</h2>
        <div class="form-group"><label for="name">Product name</label><input class="form-control<?= $inv('name') ?>" id="name" name="name" value="<?= e($v['name']) ?>" maxlength="200" required><?= $f('name') ?></div>
        <div class="form-row">
            <div class="form-group"><label for="brand">Brand</label><input class="form-control<?= $inv('brand') ?>" id="brand" name="brand" value="<?= e($v['brand']) ?>" maxlength="100" required><?= $f('brand') ?></div>
            <div class="form-group"><label for="weight_kg">Weight (kg)</label><input class="form-control<?= $inv('weight_kg') ?>" id="weight_kg" name="weight_kg" type="number" step="0.01" min="0.01" value="<?= e($v['weight_kg']) ?>" required><?= $f('weight_kg') ?>
                <small class="muted">Used to calculate delivery fees.</small></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label for="category_id">Category</label>
                <select class="form-control<?= $inv('category_id') ?>" id="category_id" name="category_id" required>
                    <option value="">Choose category</option>
                    <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$v['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                </select><?= $f('category_id') ?></div>
            <div class="form-group"><label for="subcategory_id">Subcategory</label>
                <select class="form-control<?= $inv('subcategory_id') ?>" id="subcategory_id" name="subcategory_id">
                    <option value="">None</option>
                    <?php foreach ($subs as $s): ?><option value="<?= (int)$s['id'] ?>" data-parent="<?= (int)$s['parent_id'] ?>" <?= (int)$v['subcategory_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
                </select><?= $f('subcategory_id') ?></div>
        </div>
        <div class="form-group"><label for="description">Description</label><textarea class="form-control<?= $inv('description') ?>" id="description" name="description" rows="5" required><?= e($v['description']) ?></textarea><?= $f('description') ?></div>
        <div class="form-group"><label for="specifications">Specifications <span class="muted">(one per line, as <code>Material: Cotton</code>)</span></label>
            <textarea class="form-control" id="specifications" name="specifications" rows="5" placeholder="Material: 100% Cotton&#10;Fit: Regular"><?= e($specsText) ?></textarea></div>

        <h2>Pricing &amp; stock</h2>
        <div class="form-row">
            <div class="form-group"><label for="price">Price (<?= e(SV_CURRENCY_SYMBOL) ?>)</label><input class="form-control<?= $inv('price') ?>" id="price" name="price" type="number" step="0.01" min="0" value="<?= e($v['price']) ?>" required><?= $f('price') ?></div>
            <div class="form-group"><label for="old_price">Old price <span class="muted">(optional)</span></label><input class="form-control<?= $inv('old_price') ?>" id="old_price" name="old_price" type="number" step="0.01" min="0" value="<?= e($v['old_price']) ?>"><?= $f('old_price') ?>
                <small class="muted" id="discountHint">The discount badge is calculated automatically.</small></div>
            <div class="form-group"><label for="stock">Stock</label><input class="form-control<?= $inv('stock') ?>" id="stock" name="stock" type="number" min="0" step="1" value="<?= e($v['stock']) ?>" required><?= $f('stock') ?></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label for="sizes">Sizes / options <span class="muted">(comma separated)</span></label><input class="form-control" id="sizes" name="sizes" value="<?= e($v['sizes']) ?>" placeholder="S,M,L,XL"></div>
            <div class="form-group"><label for="colors">Colours <span class="muted">(comma separated)</span></label><input class="form-control" id="colors" name="colors" value="<?= e($v['colors']) ?>" placeholder="Black,White,Navy"></div>
        </div>

        <h2>Badges &amp; visibility</h2>
        <div class="check-grid">
            <label class="check"><input type="checkbox" name="is_best_seller" value="1" <?= $v['is_best_seller'] ? 'checked' : '' ?>> <span>Best Seller badge</span></label>
            <label class="check"><input type="checkbox" name="is_new" value="1" <?= $v['is_new'] ? 'checked' : '' ?>> <span>New arrival</span></label>
            <label class="check"><input type="checkbox" name="is_featured" value="1" <?= $v['is_featured'] ? 'checked' : '' ?>> <span>Featured on home page</span></label>
            <label class="check"><input type="checkbox" name="is_active" value="1" <?= $v['is_active'] ? 'checked' : '' ?>> <span>Visible in store</span></label>
        </div>
        <div class="form-row flash-row">
            <label class="check"><input type="checkbox" name="is_flash_sale" value="1" id="is_flash_sale" <?= $v['is_flash_sale'] ? 'checked' : '' ?>> <span>Flash sale</span></label>
            <div class="form-group"><label for="flash_sale_ends">Flash sale ends</label><input class="form-control<?= $inv('flash_sale_ends') ?>" id="flash_sale_ends" name="flash_sale_ends" type="datetime-local" value="<?= e($flashVal) ?>"><?= $f('flash_sale_ends') ?></div>
        </div>

        <h2>Images</h2>
        <div class="form-group">
            <label for="images">Upload images <span class="muted">(JPG, PNG or WebP, up to <?= round(UPLOAD_MAX_BYTES / 1048576) ?> MB each, up to 8 per product)</span></label>
            <input class="form-control" id="images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
            <div class="img-previews" id="imgPreviews"></div>
        </div>

        <div class="form-actions">
            <button class="btn btn-primary btn-lg" type="submit"><?= $product ? 'Save changes' : 'Create product' ?></button>
            <a class="btn btn-outline btn-lg" href="<?= e(url('admin/products.php')) ?>">Cancel</a>
        </div>
    </form>

    <aside>
        <?php if ($product): ?>
        <section class="card">
            <h2>Current images</h2>
            <?php if (!$images): ?><p class="muted">No images yet. Upload some using the form.</p><?php endif; ?>
            <div class="img-grid">
                <?php foreach ($images as $im): $exists = is_file(BASE_PATH . '/' . $im['image_path']); ?>
                    <figure class="img-tile<?= $im['is_primary'] ? ' primary' : '' ?>">
                        <img src="<?= e(img_url($im['image_path'])) ?>" alt="" width="120" height="120" loading="lazy">
                        <?php if (!$exists): ?><span class="missing">File missing</span><?php endif; ?>
                        <figcaption>
                            <?php if ($im['is_primary']): ?><span class="badge badge-best">Main</span><?php else: ?>
                                <form method="post" action="<?= e(url('admin/product-edit.php?id=' . $id)) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="image_primary"><input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>"><button class="link-btn">Make main</button></form>
                            <?php endif; ?>
                            <form method="post" action="<?= e(url('admin/product-edit.php?id=' . $id)) ?>" data-confirm="Remove this image?"><?= csrf_field() ?><input type="hidden" name="action" value="image_delete"><input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>"><button class="link-btn danger">Remove</button></form>
                        </figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="card">
            <h2>Store info</h2>
            <p class="small muted">URL slug: <code><?= e($product['slug']) ?></code><br>Sold so far: <?= (int)$product['sold_count'] ?><br>Rating: <?= e($product['rating_avg']) ?> (<?= (int)$product['rating_count'] ?>)<br>Created: <?= e(date('j M Y', strtotime($product['created_at']))) ?></p>
        </section>
        <?php else: ?>
        <section class="card"><h2>Tips</h2><ul class="check-list small">
            <li>Weight drives the delivery fee, so keep it accurate.</li>
            <li>Leave <em>Sizes</em> empty for items without options (watches, bags).</li>
            <li>Use square photos, at least 800&times;800 px, for the best look.</li>
        </ul></section>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
