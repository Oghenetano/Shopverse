<?php
/**
 * ShopVerse - index.php (Home)
 * Hero carousel, trust strip, category grid, flash sales, featured, new arrivals,
 * best sellers, testimonials.
 */
require_once __DIR__ . '/includes/functions.php';

$pageTitle       = 'Online Shopping in Nigeria';
$metaDescription = 'Shop fashion, shoes, watches, jerseys, phone accessories and more at ShopVerse. Flash sales, nationwide delivery and secure payment in Naira.';
$bodyClass       = 'page-home';
$extraCss        = ['pages.css'];

// ---- data ----
$flash     = get_products('p.is_flash_sale = 1 AND p.stock > 0 AND (p.flash_sale_ends IS NULL OR p.flash_sale_ends > NOW())', [], 'p.flash_sale_ends ASC, p.discount_percent DESC', 8);
$flashEnds = null;
foreach ($flash as $fp) {
    if (!empty($fp['flash_sale_ends'])) { $flashEnds = strtotime($fp['flash_sale_ends']); break; }
}
$featured  = get_products('p.is_featured = 1', [], 'p.sold_count DESC', 8);
$newItems  = get_products('p.is_new = 1', [], 'p.id DESC', 10);
$bestItems = get_products('p.is_best_seller = 1', [], 'p.sold_count DESC', 8);

$counts = db()->query('SELECT category_id, COUNT(*) n FROM products WHERE is_active = 1 GROUP BY category_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$tree   = get_category_tree();

$slides = [
    ['cls' => 'hs-1', 'icon' => 'fa-bolt',       'title' => 'Flash sales are live',            'text' => 'Up to 40% off watches, sneakers and phone gear while the timer runs.', 'cta' => 'Shop flash sales', 'href' => 'products.php?flash=1'],
    ['cls' => 'hs-2', 'icon' => 'fa-shoe-prints', 'title' => 'Fresh pairs for every step',      'text' => 'Sneakers, loafers, heels and runners from ₦15,000.',                    'cta' => 'Shop shoes',       'href' => 'category.php?slug=shoes'],
    ['cls' => 'hs-3', 'icon' => 'fa-futbol',      'title' => 'Match day starts here',           'text' => 'Club, national team and basketball jerseys, ready to ship.',            'cta' => 'Shop jerseys',     'href' => 'category.php?slug=jerseys'],
    ['cls' => 'hs-4', 'icon' => 'fa-truck-fast',  'title' => 'Free delivery over ' . naira(FREE_SHIPPING_THRESHOLD), 'text' => 'Lagos to Maiduguri. We deliver to all 36 states and the FCT.',  'cta' => 'Start shopping',   'href' => 'products.php'],
];

$testimonials = [
    ['name' => 'Chiamaka O.', 'city' => 'Lagos',       'rating' => 5, 'text' => 'My Oxford shirt arrived in two days and fits perfectly. Tracking in my account was easy to follow.'],
    ['name' => 'Tunde A.',    'city' => 'Ede, Osun',   'rating' => 5, 'text' => 'Paid with my card on Paystack and it went through without stress. The jersey is exactly like the photos.'],
    ['name' => 'Aisha B.',    'city' => 'Kano',        'rating' => 4, 'text' => 'Ordered earbuds and a watch to Kano. Delivery took five days, and support on WhatsApp kept me updated.'],
    ['name' => 'Emeka N.',    'city' => 'Enugu',       'rating' => 5, 'text' => 'Good prices and the delivery fee was clear before I paid. I will order again.'],
];

require_once __DIR__ . '/includes/header.php';
?>

<!-- ============ HERO CAROUSEL ============ -->
<section class="hero" data-carousel aria-roledescription="carousel" aria-label="Promotions">
    <div class="hero-track">
        <?php foreach ($slides as $i => $s): ?>
            <div class="hero-slide <?= e($s['cls']) ?>" role="group" aria-roledescription="slide" aria-label="<?= $i + 1 ?> of <?= count($slides) ?>">
                <div class="container">
                    <div class="hero-copy">
                        <h<?= $i === 0 ? 1 : 2 ?>><?= e($s['title']) ?></h<?= $i === 0 ? 1 : 2 ?>>
                        <p><?= e($s['text']) ?></p>
                        <a class="btn btn-light btn-lg" href="<?= e(url($s['href'])) ?>"><?= e($s['cta']) ?></a>
                    </div>
                    <div class="hero-art" aria-hidden="true"><i class="fa-solid <?= e($s['icon']) ?>"></i></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <button class="hero-arrow prev" aria-label="Previous slide"><i class="fa-solid fa-chevron-left"></i></button>
    <button class="hero-arrow next" aria-label="Next slide"><i class="fa-solid fa-chevron-right"></i></button>
    <div class="hero-dots"></div>
</section>

<!-- ============ TRUST STRIP ============ -->
<section class="trust">
    <div class="container trust-grid">
        <div><i class="fa-solid fa-truck-fast"></i><p><strong>Nationwide delivery</strong><span>All 36 states and FCT</span></p></div>
        <div><i class="fa-solid fa-shield-halved"></i><p><strong>Secure payment</strong><span>Paystack, transfer or on delivery</span></p></div>
        <div><i class="fa-solid fa-rotate-left"></i><p><strong>Easy returns</strong><span>Within 7 days of delivery</span></p></div>
        <div><i class="fa-brands fa-whatsapp"></i><p><strong>Human support</strong><span>Chat with us on WhatsApp</span></p></div>
    </div>
</section>

<!-- ============ CATEGORY GRID ============ -->
<section class="section">
    <div class="container">
        <div class="section-head"><h2>Shop by category</h2><a class="link-more" href="<?= e(url('products.php')) ?>">See all products</a></div>
        <div class="cat-grid">
            <?php foreach ($tree as $c): ?>
                <a class="cat-tile" href="<?= e(url('category.php?slug=' . $c['slug'])) ?>">
                    <span class="cat-ico"><i class="fa-solid <?= e($c['icon'] ?: 'fa-tag') ?>"></i></span>
                    <strong><?= e($c['name']) ?></strong>
                    <small><?= (int)($counts[$c['id']] ?? 0) ?> items</small>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ FLASH SALES ============ -->
<?php if ($flash): ?>
<section class="section section-flash flash-section">
    <div class="container">
        <div class="section-head flash-head">
            <div class="flash-title">
                <h2><i class="fa-solid fa-bolt flash-ico"></i> Flash sales</h2>
                <?php if ($flashEnds): ?>
                    <span class="flash-ends">Ends in</span>
                    <div class="countdown" data-countdown="<?= (int)$flashEnds ?>" aria-live="off"></div>
                <?php endif; ?>
            </div>
            <a class="link-more" href="<?= e(url('products.php?flash=1')) ?>">See all deals</a>
        </div>
        <div class="grid grid-products">
            <?php foreach ($flash as $p) echo render_product_card($p, true); ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ============ FEATURED ============ -->
<?php if ($featured): ?>
<section class="section">
    <div class="container">
        <div class="section-head"><div><h2>Featured products</h2><p>Hand-picked by our team</p></div><a class="link-more" href="<?= e(url('products.php')) ?>">View all</a></div>
        <div class="grid grid-products">
            <?php foreach ($featured as $p) echo render_product_card($p); ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ============ PROMO BANNERS ============ -->
<section class="container promo-row">
    <a class="promo promo-a" href="<?= e(url('category.php?slug=watches')) ?>">
        <span>Watches</span><strong>From ₦12,000</strong><em>Analog, digital and smartwatches</em>
    </a>
    <a class="promo promo-b" href="<?= e(url('category.php?slug=phone-accessories')) ?>">
        <span>Phone accessories</span><strong>From ₦2,500</strong><em>Cases, chargers, earbuds, power banks</em>
    </a>
</section>

<!-- ============ NEW ARRIVALS ============ -->
<?php if ($newItems): ?>
<section class="section section-cream">
    <div class="container">
        <div class="section-head"><div><h2>New arrivals</h2><p>Just landed this week</p></div><a class="link-more" href="<?= e(url('products.php?sort=newest')) ?>">View all</a></div>
        <div class="scroller-wrap" data-scroller>
            <button class="scroller-btn prev" aria-label="Scroll left"><i class="fa-solid fa-chevron-left"></i></button>
            <div class="scroller">
                <?php foreach ($newItems as $p) echo render_product_card($p); ?>
            </div>
            <button class="scroller-btn next" aria-label="Scroll right"><i class="fa-solid fa-chevron-right"></i></button>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ============ BEST SELLERS ============ -->
<?php if ($bestItems): ?>
<section class="section">
    <div class="container">
        <div class="section-head"><div><h2>Best sellers</h2><p>What Nigeria is buying</p></div><a class="link-more" href="<?= e(url('products.php?sort=best')) ?>">View all</a></div>
        <div class="grid grid-products">
            <?php foreach ($bestItems as $p) echo render_product_card($p); ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ============ TESTIMONIALS ============ -->
<section class="section section-cream">
    <div class="container">
        <div class="section-head"><h2>What our customers say</h2></div>
        <div class="testi-grid">
            <?php foreach ($testimonials as $t): ?>
                <figure class="testi">
                    <?= stars_html((float)$t['rating']) ?>
                    <blockquote><?= e($t['text']) ?></blockquote>
                    <figcaption><span class="avatar" aria-hidden="true"><?= e(mb_substr($t['name'], 0, 1)) ?></span><span><strong><?= e($t['name']) ?></strong><small><?= e($t['city']) ?></small></span></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
