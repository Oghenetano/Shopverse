<?php
/** ShopVerse - 404.php : friendly "not found" page. Also used as the Apache ErrorDocument and by not_found(). */
require_once __DIR__ . '/includes/functions.php';
http_response_code(404);

$pageTitle = 'Page not found';
$bodyClass = 'page-404';
$extraCss  = ['account.css'];
$popular   = get_products('1=1', [], 'p.sold_count DESC', 4);
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <section class="nf">
        <p class="nf-code" aria-hidden="true">404</p>
        <h1>We couldn't find that page</h1>
        <p class="muted">The link may be broken or the product may no longer be available.</p>
        <form class="nf-search" action="<?= e(url('search-results.php')) ?>" method="get" role="search">
            <input class="form-control" type="search" name="q" placeholder="Search for products" aria-label="Search" maxlength="80">
            <button class="btn btn-primary" type="submit">Search</button>
        </form>
        <p class="chips-row">
            <?php foreach (get_category_tree() as $c): ?><a class="chip" href="<?= e(url('category.php?slug=' . $c['slug'])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
        </p>
        <p><a class="btn btn-outline" href="<?= e(url()) ?>">Back to home</a></p>
    </section>

    <?php if ($popular): ?>
        <section class="section">
            <div class="section-head"><h2>Popular right now</h2></div>
            <div class="grid grid-products"><?php foreach ($popular as $p) echo render_product_card($p); ?></div>
        </section>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
