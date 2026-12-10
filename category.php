<?php
/** ShopVerse - category.php?slug=shoes[&sub=sneakers] : one of the 8 category pages */
require_once __DIR__ . '/includes/listing.php';

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['slug'] ?? '')));
$st = db()->prepare('SELECT * FROM categories WHERE slug = ? AND parent_id IS NULL AND is_active = 1');
$st->execute([$slug]);
$category = $st->fetch();
if (!$category) {
    not_found();
}

$tree = get_category_tree();
$subs = $tree[$category['id']]['children'] ?? [];

$data = listing_run(['where' => 'p.category_id = ?', 'params' => [(int)$category['id']]]);
if (listing_is_ajax()) {
    listing_ajax_exit($data);
}

$activeSub       = $data['filters']['sub'];
$pageTitle       = $category['name'];
$metaDescription = ($category['description'] ?: 'Shop ' . $category['name']) . ' at ShopVerse. Fast delivery across Nigeria.';
$bodyClass       = 'page-listing page-category';
$extraCss        = ['pages.css'];
$extraJs         = ['products.js'];

require_once __DIR__ . '/includes/header.php';
?>
<section class="cat-banner">
    <div class="container">
        <ul class="breadcrumb"><li><a href="<?= e(url()) ?>">Home</a></li><li><a href="<?= e(url('products.php')) ?>">Products</a></li><li><?= e($category['name']) ?></li></ul>
        <div class="cat-banner-row">
            <span class="cat-banner-ico"><i class="fa-solid <?= e($category['icon'] ?: 'fa-tag') ?>"></i></span>
            <div>
                <h1><?= e($category['name']) ?></h1>
                <p><?= e($category['description']) ?></p>
            </div>
        </div>
        <?php if ($subs): ?>
            <div class="chips" role="navigation" aria-label="Subcategories">
                <a class="chip<?= $activeSub === '' ? ' active' : '' ?>" href="<?= e(url('category.php?slug=' . $category['slug'])) ?>">All</a>
                <?php foreach ($subs as $s): ?>
                    <a class="chip<?= $activeSub === $s['slug'] ? ' active' : '' ?>" href="<?= e(url('category.php?slug=' . $category['slug'] . '&sub=' . $s['slug'])) ?>"><?= e($s['name']) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php
listing_render_page($data, [
    'action'         => url('category.php'),
    'hidden'         => ['slug' => $category['slug'], 'sub' => $activeSub],
    'show_cat_facet' => false,
    'keep'           => 'slug=' . urlencode($category['slug']),
]);
require_once __DIR__ . '/includes/footer.php';
