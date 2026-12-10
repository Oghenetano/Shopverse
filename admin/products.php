<?php
/** ShopVerse - admin/products.php : product list (search, filters, quick toggles, delete). */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

if (admin_is_post()) {
    $pid = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'toggle') {
        $pdo->prepare('UPDATE products SET is_active = 1 - is_active WHERE id = ?')->execute([$pid]);
        flash_set('success', 'Product visibility updated.');
    } elseif ($action === 'delete') {
        $imgs = $pdo->prepare('SELECT id FROM product_images WHERE product_id = ?'); $imgs->execute([$pid]);
        foreach ($imgs->fetchAll(PDO::FETCH_COLUMN) as $iid) admin_delete_image((int)$iid, $pid);
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$pid]);        // order history keeps its own copy of name/price
        flash_set('success', 'Product deleted.');
    }
    redirect('admin/products.php?' . http_build_query(array_filter(['q' => $_POST['q'] ?? '', 'cat' => $_POST['cat'] ?? '', 'stock' => $_POST['stock'] ?? '', 'page' => $_POST['page'] ?? ''])));
}

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$cat = (int)($_GET['cat'] ?? 0);
$stockF = (string)($_GET['stock'] ?? '');
$W = ['1=1']; $P = [];
if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $W[] = '(p.name LIKE ? OR p.brand LIKE ?)'; array_push($P, $like, $like); }
if ($cat) { $W[] = 'p.category_id = ?'; $P[] = $cat; }
if ($stockF === 'low') $W[] = 'p.stock <= 5';
if ($stockF === 'hidden') $W[] = 'p.is_active = 0';
$where = implode(' AND ', $W);

$st = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $where"); $st->execute($P);
$pg = paginate((int)$st->fetchColumn(), 20);
$st = $pdo->prepare("SELECT p.*, c.name cat_name,
        (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order LIMIT 1) image
        FROM products p JOIN categories c ON c.id = p.category_id WHERE $where ORDER BY p.id DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}");
$st->execute($P);
$products = $st->fetchAll();
$cats = $pdo->query('SELECT id, name FROM categories WHERE parent_id IS NULL ORDER BY sort_order')->fetchAll();

$adminTitle = 'Products'; $adminActive = 'products';
$adminActions = '<a class="btn btn-primary btn-sm" href="' . e(url('admin/product-edit.php')) . '"><i class="fa-solid fa-plus"></i> Add product</a>';
require __DIR__ . '/_header.php';
?>
<form class="filter-bar card" method="get" action="<?= e(url('admin/products.php')) ?>">
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or brand" aria-label="Search products">
    <select class="form-control" name="cat" aria-label="Category"><option value="">All categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <select class="form-control" name="stock" aria-label="Stock filter">
        <option value="">All products</option><option value="low" <?= $stockF === 'low' ? 'selected' : '' ?>>Low / out of stock</option><option value="hidden" <?= $stockF === 'hidden' ? 'selected' : '' ?>>Hidden from store</option></select>
    <button class="btn btn-dark" type="submit">Filter</button>
    <a class="btn btn-outline" href="<?= e(url('admin/products.php')) ?>">Reset</a>
</form>

<section class="card">
    <p class="muted small"><?= (int)$pg['total'] ?> product<?= $pg['total'] === 1 ? '' : 's' ?></p>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Flags</th><th>Visible</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($products as $p): ?>
                <tr class="<?= $p['is_active'] ? '' : 'is-hidden' ?>">
                    <td class="td-prod"><img src="<?= e(img_url($p['image'])) ?>" alt="" width="48" height="48">
                        <span><a href="<?= e(url('admin/product-edit.php?id=' . (int)$p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a><small><?= e($p['brand']) ?></small></span></td>
                    <td><?= e($p['cat_name']) ?></td>
                    <td><?= e(naira($p['price'])) ?><?php if ($p['old_price'] > $p['price']): ?><br><del class="small"><?= e(naira($p['old_price'])) ?></del><?php endif; ?></td>
                    <td><span class="stock-pill <?= (int)$p['stock'] === 0 ? 'out' : ((int)$p['stock'] <= 5 ? 'low' : 'ok') ?>"><?= (int)$p['stock'] ?></span></td>
                    <td class="flags">
                        <?= $p['is_flash_sale'] ? '<span class="badge badge-flash">Flash</span> ' : '' ?><?= $p['is_best_seller'] ? '<span class="badge badge-best">Best</span> ' : '' ?><?= $p['is_new'] ? '<span class="badge badge-new">New</span> ' : '' ?><?= $p['is_featured'] ? '<span class="badge badge-outline">Featured</span>' : '' ?>
                    </td>
                    <td>
                        <form method="post" action="<?= e(url('admin/products.php')) ?>"><?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="cat" value="<?= $cat ?: '' ?>"><input type="hidden" name="stock" value="<?= e($stockF) ?>"><input type="hidden" name="page" value="<?= (int)$pg['page'] ?>">
                            <button class="switch <?= $p['is_active'] ? 'on' : '' ?>" type="submit" aria-label="<?= $p['is_active'] ? 'Hide from store' : 'Show in store' ?>" title="<?= $p['is_active'] ? 'Visible: click to hide' : 'Hidden: click to show' ?>"><i></i></button>
                        </form>
                    </td>
                    <td class="right nowrap">
                        <a class="btn btn-outline btn-sm" href="<?= e(url('admin/product-edit.php?id=' . (int)$p['id'])) ?>">Edit</a>
                        <form method="post" action="<?= e(url('admin/products.php')) ?>" class="inline" data-confirm="Delete &quot;<?= e($p['name']) ?>&quot; permanently? This cannot be undone.">
                            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <button class="btn btn-outline btn-sm danger" type="submit" aria-label="Delete <?= e($p['name']) ?>"><i class="fa-regular fa-trash-can"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$products): ?><tr><td colspan="7" class="muted center">No products found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pagination_html($pg) ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
