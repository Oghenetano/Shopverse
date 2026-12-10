<?php
/** ShopVerse - search-results.php?q=term : full search results with the same filters */
require_once __DIR__ . '/includes/listing.php';

$data = listing_run();
if (listing_is_ajax()) {
    listing_ajax_exit($data);
}

$q               = $data['filters']['q'];
$pageTitle       = $q !== '' ? 'Search: ' . $q : 'Search';
$metaDescription = 'Search results at ShopVerse.';
$bodyClass       = 'page-listing page-search';
$extraCss        = ['pages.css'];
$extraJs         = ['products.js'];

require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <ul class="breadcrumb"><li><a href="<?= e(url()) ?>">Home</a></li><li>Search</li></ul>
    <?php if ($q === ''): ?>
        <h1 class="page-title">What are you looking for?</h1>
        <p>Type a product, brand or category in the search box above.</p>
    <?php else: ?>
        <h1 class="page-title">Results for &ldquo;<?= e($q) ?>&rdquo;</h1>
    <?php endif; ?>
</div>
<?php
if ($q !== '') {
    listing_render_page($data, [
        'action'         => url('search-results.php'),
        'hidden'         => ['q' => $q],
        'show_cat_facet' => true,
        'keep'           => 'q=' . urlencode($q),
    ]);
    if ($data['total'] === 0) {
        $suggest = get_products('1=1', [], 'p.sold_count DESC', 4);
        echo '<section class="section"><div class="container"><div class="section-head"><h2>Popular right now</h2></div><div class="grid grid-products">';
        foreach ($suggest as $p) echo render_product_card($p);
        echo '</div></div></section>';
    }
}
require_once __DIR__ . '/includes/footer.php';
