<?php
/** ShopVerse - products.php : all products, sidebar filters, sorting, pagination (AJAX-enhanced) */
require_once __DIR__ . '/includes/listing.php';

$data = listing_run();
if (listing_is_ajax()) {
    listing_ajax_exit($data);
}

$isFlash         = $data['filters']['flash'];
$pageTitle       = $isFlash ? 'Flash Sales' : 'All Products';
$metaDescription = $isFlash ? 'Limited-time flash sale prices on fashion, watches and accessories at ShopVerse.' : 'Browse every product at ShopVerse: clothes, shoes, watches, caps, jerseys, phone accessories, bags and glasses.';
$bodyClass       = 'page-listing';
$extraCss        = ['pages.css'];
$extraJs         = ['products.js'];

require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <ul class="breadcrumb"><li><a href="<?= e(url()) ?>">Home</a></li><li><?= e($pageTitle) ?></li></ul>
    <h1 class="page-title"><?= $isFlash ? '<i class="fa-solid fa-bolt flash-ico"></i> ' : '' ?><?= e($pageTitle) ?></h1>
</div>
<?php
listing_render_page($data, [
    'action'         => url('products.php'),
    'hidden'         => ['flash' => $isFlash ? '1' : ''],
    'show_cat_facet' => true,
    'keep'           => $isFlash ? 'flash=1' : '',
]);
require_once __DIR__ . '/includes/footer.php';
