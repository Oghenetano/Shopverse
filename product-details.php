<?php
/**
 * ShopVerse - product-details.php?slug=...
 * Gallery with zoom, size/colour selectors, quantity stepper, stock status,
 * tabs (Description | Specifications | Reviews | Related products).
 */
require_once __DIR__ . '/includes/functions.php';

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['slug'] ?? '')));
$st = db()->prepare(product_select_sql() . ' WHERE p.slug = ? AND p.is_active = 1');
$st->execute([$slug]);
$p = $st->fetch();
if (!$p) {
    not_found();
}
$pid = (int)$p['id'];

// ---- images ----
$st = db()->prepare('SELECT image_path, alt_text FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order');
$st->execute([$pid]);
$images = $st->fetchAll() ?: [['image_path' => '', 'alt_text' => $p['name']]];

// ---- options ----
$sizes  = $p['sizes']  ? array_map('trim', explode(',', $p['sizes']))  : [];
$colors = $p['colors'] ? array_map('trim', explode(',', $p['colors'])) : [];
$sizeLabel = ($sizes && preg_match('/iPhone|Galaxy/', $sizes[0])) ? 'Phone model' : 'Size';

[$stockText, $stockClass] = stock_label((int)$p['stock']);
$maxQty = max(1, min(CART_MAX_QTY, (int)$p['stock']));
$specs  = json_decode((string)$p['specifications'], true) ?: [];

// ---- reviews ----
$st = db()->prepare('SELECT r.rating, r.title, r.comment, r.created_at, u.first_name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.product_id = ? AND r.is_approved = 1 ORDER BY r.created_at DESC LIMIT 50');
$st->execute([$pid]);
$reviews = $st->fetchAll();
$dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach ($reviews as $r) { $dist[(int)$r['rating']]++; }

// Verified-purchase check: delivered order containing this product, and no review yet
$canReview = false;
if (is_logged_in()) {
    $st = db()->prepare("SELECT 1 FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE o.user_id = ? AND oi.product_id = ? AND o.status = 'delivered' LIMIT 1");
    $st->execute([current_user_id(), $pid]);
    $bought = (bool)$st->fetchColumn();
    $st = db()->prepare('SELECT 1 FROM reviews WHERE user_id = ? AND product_id = ?');
    $st->execute([current_user_id(), $pid]);
    $canReview = $bought && !$st->fetchColumn();
}

// ---- related ----
$related = get_products('p.category_id = ? AND p.id <> ?', [(int)$p['category_id'], $pid], 'p.sold_count DESC', 10);

$wished = in_array($pid, wishlist_ids(), true);
$pageTitle       = $p['name'];
$metaDescription = mb_substr($p['description'], 0, 155);
$bodyClass       = 'page-product';
$extraCss        = ['pages.css'];
$extraJs         = ['product.js'];

// SEO: schema.org Product markup
$ld = [
    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'brand' => ['@type' => 'Brand', 'name' => $p['brand']],
    'description' => $p['description'], 'image' => [img_url($images[0]['image_path'])],
    'offers' => ['@type' => 'Offer', 'priceCurrency' => 'NGN', 'price' => (float)$p['price'],
        'availability' => $p['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', 'url' => url('product-details.php?slug=' . $p['slug'])],
];
if ($p['rating_count'] > 0) {
    $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => (float)$p['rating_avg'], 'reviewCount' => (int)$p['rating_count']];
}
$extraHead = '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';

require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <ul class="breadcrumb">
        <li><a href="<?= e(url()) ?>">Home</a></li>
        <li><a href="<?= e(url('category.php?slug=' . $p['category_slug'])) ?>"><?= e($p['category_name']) ?></a></li>
        <li><?= e($p['name']) ?></li>
    </ul>

    <div class="pd" data-product="<?= $pid ?>" data-need-size="<?= $sizes ? '1' : '0' ?>" data-need-color="<?= $colors ? '1' : '0' ?>" data-stock="<?= (int)$p['stock'] ?>">
        <!-- ===== Gallery ===== -->
        <div class="pd-gallery">
            <div class="pd-main skeleton" id="pdMain">
                <?php if ((int)$p['discount_percent'] > 0): ?><span class="badge badge-discount pd-disc">-<?= (int)$p['discount_percent'] ?>%</span><?php endif; ?>
                <img id="pdMainImg" src="<?= e(img_url($images[0]['image_path'])) ?>" alt="<?= e($p['name']) ?>" width="640" height="640">
            </div>
            <?php if (count($images) > 1): ?>
            <div class="pd-thumbs" role="tablist" aria-label="Product images">
                <?php foreach ($images as $i => $img): ?>
                    <button type="button" class="pd-thumb<?= $i === 0 ? ' active' : '' ?>" data-src="<?= e(img_url($img['image_path'])) ?>" aria-label="Image <?= $i + 1 ?>">
                        <img src="<?= e(img_url($img['image_path'])) ?>" alt="" width="80" height="80" loading="lazy">
                    </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- ===== Info ===== -->
        <div class="pd-info">
            <p class="pd-brand">Brand: <a href="<?= e(url('search-results.php?q=' . urlencode($p['brand']))) ?>"><?= e($p['brand']) ?></a></p>
            <h1 class="pd-title"><?= e($p['name']) ?></h1>
            <div class="pd-rate">
                <?= stars_html((float)$p['rating_avg']) ?>
                <a href="#reviews" data-open-tab="tab-reviews"><?= number_format((float)$p['rating_avg'], 1) ?> (<?= (int)$p['rating_count'] ?> reviews)</a>
                <span class="sep"></span><span><?= (int)$p['sold_count'] ?> sold</span>
            </div>

            <div class="pd-price">
                <strong><?= e(naira($p['price'])) ?></strong>
                <?php if ($p['old_price'] > $p['price']): ?>
                    <del><?= e(naira($p['old_price'])) ?></del>
                    <span class="save">You save <?= e(naira($p['old_price'] - $p['price'])) ?></span>
                <?php endif; ?>
            </div>
            <?php if (!empty($p['is_flash_sale']) && !empty($p['flash_sale_ends']) && strtotime($p['flash_sale_ends']) > time()): ?>
                <p class="pd-flash"><i class="fa-solid fa-bolt"></i> Flash sale ends in <span data-countdown="<?= (int)strtotime($p['flash_sale_ends']) ?>" data-countdown-compact></span></p>
            <?php endif; ?>

            <p class="stock stock-<?= e($stockClass) ?>"><i class="fa-solid <?= $stockClass === 'out' ? 'fa-circle-xmark' : 'fa-circle-check' ?>"></i> <?= e($stockText) ?></p>

            <?php if ($colors): ?>
            <div class="opt-group" id="colorGroup">
                <p class="opt-label">Colour: <strong id="colorLabel">Select</strong></p>
                <div class="opts">
                    <?php foreach ($colors as $c): ?>
                        <button type="button" class="swatch" data-color="<?= e($c) ?>" title="<?= e($c) ?>" aria-label="<?= e($c) ?>"><span style="background:<?= e(color_hex($c)) ?>"></span></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($sizes): ?>
            <div class="opt-group" id="sizeGroup">
                <p class="opt-label"><?= e($sizeLabel) ?>: <strong id="sizeLabel"><?= count($sizes) === 1 ? e($sizes[0]) : 'Select' ?></strong></p>
                <div class="opts">
                    <?php foreach ($sizes as $s): ?>
                        <button type="button" class="opt<?= count($sizes) === 1 ? ' selected' : '' ?>" data-size="<?= e($s) ?>"><?= e($s) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($p['stock'] > 0): ?>
            <div class="pd-buy">
                <div class="qty">
                    <button type="button" data-qty-step="-1" aria-label="Decrease quantity">&minus;</button>
                    <input type="number" id="productQty" value="1" min="1" max="<?= $maxQty ?>" aria-label="Quantity">
                    <button type="button" data-qty-step="1" aria-label="Increase quantity">+</button>
                </div>
                <button type="button" class="btn btn-primary btn-lg pd-add" data-pd-add><i class="fa-solid fa-cart-plus"></i> Add to cart</button>
                <button type="button" class="pd-heart<?= $wished ? ' active' : '' ?> pc-wish" data-wishlist="<?= $pid ?>" aria-label="Add to wishlist" aria-pressed="<?= $wished ? 'true' : 'false' ?>"><i class="<?= $wished ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i></button>
            </div>
            <button type="button" class="btn btn-dark btn-block pd-buynow" data-pd-buy>Buy now</button>
            <?php else: ?>
                <button class="btn btn-disabled btn-block btn-lg" disabled>Out of stock</button>
            <?php endif; ?>

            <ul class="pd-perks">
                <li><i class="fa-solid fa-truck-fast"></i> Free delivery on orders above <?= e(naira(FREE_SHIPPING_THRESHOLD)) ?>. Otherwise the fee is calculated by state at checkout.</li>
                <li><i class="fa-solid fa-rotate-left"></i> 7-day returns. <a href="<?= e(url('services.php#returns')) ?>">See policy</a></li>
                <li><i class="fa-solid fa-shield-halved"></i> Secure payment with Paystack, bank transfer or pay on delivery</li>
            </ul>
        </div>
    </div>

    <!-- ===== Tabs ===== -->
    <div class="pd-tabs" data-tabs>
        <div class="tabs-nav" role="tablist">
            <button type="button" data-tab="tab-desc" role="tab">Description</button>
            <button type="button" data-tab="tab-specs" role="tab">Specifications</button>
            <button type="button" data-tab="tab-reviews" role="tab" id="reviews">Reviews (<?= count($reviews) ?>)</button>
            <button type="button" data-tab="tab-related" role="tab">Related products</button>
        </div>

        <div class="tab-panel" id="tab-desc" role="tabpanel">
            <p class="prose"><?= nl2br(e($p['description'])) ?></p>
            <p class="prose">Delivery weight: <?= e(rtrim(rtrim(number_format((float)$p['weight_kg'], 2), '0'), '.')) ?> kg. Estimated delivery depends on your state: 1-2 days in Lagos and Ogun, up to 5-7 days in the North East.</p>
        </div>

        <div class="tab-panel" id="tab-specs" role="tabpanel">
            <div class="table-wrap">
                <table class="table specs">
                    <tbody>
                    <?php foreach ($specs as $k => $v): ?>
                        <tr><th scope="row"><?= e($k) ?></th><td><?= e($v) ?></td></tr>
                    <?php endforeach; ?>
                    <tr><th scope="row">Category</th><td><?= e($p['category_name']) ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tab-panel" id="tab-reviews" role="tabpanel">
            <div class="rev-layout">
                <div class="rev-summary">
                    <p class="rev-big"><?= number_format((float)$p['rating_avg'], 1) ?><small>/5</small></p>
                    <?= stars_html((float)$p['rating_avg']) ?>
                    <p class="muted"><?= (int)$p['rating_count'] ?> ratings</p>
                    <?php $totalRev = max(1, array_sum($dist)); foreach ($dist as $star => $n): ?>
                        <div class="bar-row"><span><?= $star ?> <i class="fa-solid fa-star"></i></span><div class="bar"><i style="width:<?= round($n / $totalRev * 100) ?>%"></i></div><span><?= $n ?></span></div>
                    <?php endforeach; ?>
                </div>
                <div class="rev-list">
                    <?php if ($canReview): ?>
                    <form class="rev-form card" id="reviewForm" novalidate>
                        <h3>Write a review</h3>
                        <div class="star-input" role="radiogroup" aria-label="Your rating">
                            <?php for ($i = 5; $i >= 1; $i--): ?>
                                <input type="radio" name="rating" id="rs<?= $i ?>" value="<?= $i ?>"><label for="rs<?= $i ?>" title="<?= $i ?> stars"><i class="fa-solid fa-star"></i></label>
                            <?php endfor; ?>
                        </div>
                        <div class="form-group"><label for="rvTitle">Title</label><input class="form-control" id="rvTitle" name="title" maxlength="120"></div>
                        <div class="form-group"><label for="rvText">Your review</label><textarea class="form-control" id="rvText" name="comment" rows="4" minlength="10" maxlength="1000" required></textarea></div>
                        <button class="btn btn-primary" type="submit">Submit review</button>
                        <p class="form-msg" id="reviewMsg" role="status"></p>
                    </form>
                    <?php elseif (!is_logged_in()): ?>
                        <p class="note"><a href="<?= e(url('login.php')) ?>">Log in</a> to review products you have bought.</p>
                    <?php else: ?>
                        <p class="note">Only customers with a delivered order for this product can leave a review.</p>
                    <?php endif; ?>

                    <?php if (!$reviews): ?>
                        <p class="muted">No reviews yet.</p>
                    <?php endif; ?>
                    <?php foreach ($reviews as $r): ?>
                        <article class="review">
                            <header>
                                <?= stars_html((float)$r['rating']) ?>
                                <strong><?= e($r['title'] ?: 'Review') ?></strong>
                            </header>
                            <p><?= nl2br(e($r['comment'])) ?></p>
                            <footer><?= e($r['first_name']) ?> &middot; <?= e(date('j M Y', strtotime($r['created_at']))) ?> &middot; <span class="verified"><i class="fa-solid fa-circle-check"></i> Verified purchase</span></footer>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="tab-panel" id="tab-related" role="tabpanel">
            <?php if ($related): ?>
                <div class="scroller-wrap" data-scroller>
                    <button class="scroller-btn prev" aria-label="Scroll left"><i class="fa-solid fa-chevron-left"></i></button>
                    <div class="scroller"><?php foreach ($related as $rp) echo render_product_card($rp); ?></div>
                    <button class="scroller-btn next" aria-label="Scroll right"><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            <?php else: ?>
                <p class="muted">No related products yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
