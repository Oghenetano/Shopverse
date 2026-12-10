<?php
/** ShopVerse - wishlist.php : saved products (login required). Hearts are toggled via api/wishlist.php. */
require_once __DIR__ . '/includes/functions.php';

require_login();
$uid   = current_user_id();
$items = get_products(
    'p.id IN (SELECT product_id FROM wishlist WHERE user_id = ' . (int)$uid . ')',
    [],
    '(SELECT w.created_at FROM wishlist w WHERE w.product_id = p.id AND w.user_id = ' . (int)$uid . ') DESC',
    60
);

$pageTitle = 'My wishlist';
$bodyClass = 'page-wishlist';
$extraCss  = ['account.css'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <ul class="breadcrumb"><li><a href="<?= e(url()) ?>">Home</a></li><li>Wishlist</li></ul>
    <h1 class="page-title">My wishlist <?php if ($items): ?><small class="muted">(<?= count($items) ?>)</small><?php endif; ?></h1>

    <?php if (!$items): ?>
        <div class="card empty-state">
            <i class="fa-regular fa-heart"></i>
            <h2>Your wishlist is empty</h2>
            <p>Tap the heart on any product to save it for later.</p>
            <a class="btn btn-primary btn-lg" href="<?= e(url('products.php')) ?>">Browse products</a>
        </div>
    <?php else: ?>
        <div class="grid grid-products"><?php foreach ($items as $p) echo render_product_card($p); ?></div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
