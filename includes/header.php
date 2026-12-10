<?php
/**
 * ShopVerse - includes/header.php
 * Usage (top of every page):
 *   $pageTitle = 'Home'; $metaDescription = '...'; $bodyClass = 'page-home';
 *   require_once __DIR__ . '/includes/functions.php';
 *   require_once __DIR__ . '/includes/header.php';
 * Optional: $extraCss = ['pages.css'];  $extraHead = '<link ...>';
 */
require_once __DIR__ . '/functions.php';

$pageTitle       = $pageTitle ?? 'Online Shopping in Nigeria';
$metaDescription = $metaDescription ?? 'Shop clothes, shoes, watches, caps, jerseys, phone accessories, bags and glasses at ShopVerse. Fast delivery across Nigeria. Pay with Paystack, transfer or on delivery.';
$bodyClass       = $bodyClass ?? '';
$extraCss        = $extraCss ?? [];

$categories = get_category_tree();
$cartCount  = cart_count();
$wishCount  = wishlist_count();
$user       = current_user();

// One featured deal per category for the mega-menu (single query, not one per category)
$featuredByCat = [];
foreach (get_products('1=1', [], 'p.is_flash_sale DESC, p.discount_percent DESC, p.sold_count DESC', 60) as $fp) {
    $featuredByCat[$fp['category_id']] ??= $fp;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | <?= e(SITE_NAME) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#F68B1E">
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('images/favicon.svg')) ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <?php foreach ($extraCss as $css): ?>
        <link rel="stylesheet" href="<?= e(asset('css/' . $css)) ?>">
    <?php endforeach; ?>
    <?= $extraHead ?? '' ?>
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<!-- ============ TOP BAR ============ -->
<div class="topbar">
    <div class="container topbar-inner">
        <p class="topbar-promo"><i class="fa-solid fa-truck-fast"></i> Free delivery on orders above <?= e(naira(FREE_SHIPPING_THRESHOLD)) ?></p>
        <ul class="topbar-links">
            <li><a href="tel:<?= e(preg_replace('/\s+/', '', CONTACT_PHONE)) ?>"><i class="fa-solid fa-phone"></i> <?= e(CONTACT_PHONE) ?></a></li>
            <li><a href="<?= e(url('account.php')) ?>">Track order</a></li>
            <li><a href="<?= e(url('services.php')) ?>">Services</a></li>
            <li><a href="<?= e(url('faq.php')) ?>">Help</a></li>
        </ul>
    </div>
</div>

<!-- ============ STICKY HEADER ============ -->
<header class="site-header" id="siteHeader">
    <div class="container header-inner">
        <button class="icon-btn nav-toggle" id="navToggle" aria-label="Open menu" aria-controls="mobileDrawer" aria-expanded="false">
            <i class="fa-solid fa-bars"></i>
        </button>

        <a class="logo" href="<?= e(url()) ?>" aria-label="<?= e(SITE_NAME) ?> home">
            <img src="<?= e(asset('images/logo.svg')) ?>" alt="<?= e(SITE_NAME) ?>" width="150" height="35">
        </a>

        <form class="search" id="searchForm" action="<?= e(url('search-results.php')) ?>" method="get" role="search" autocomplete="off">
            <input type="search" name="q" id="searchInput" placeholder="Search products, brands and categories"
                   value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search" aria-autocomplete="list" aria-controls="searchSuggest" maxlength="80">
            <button type="submit" class="search-btn" aria-label="Search"><i class="fa-solid fa-magnifying-glass"></i></button>
            <div class="search-suggest" id="searchSuggest" role="listbox" hidden></div>
        </form>

        <div class="header-actions">
            <div class="dropdown account-dd">
                <button class="header-action" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                    <i class="fa-regular fa-user"></i>
                    <span class="ha-label"><?= $user ? e($user['first_name']) : 'Account' ?> <i class="fa-solid fa-chevron-down ha-caret"></i></span>
                </button>
                <div class="dropdown-menu">
                    <?php if ($user): ?>
                        <p class="dd-hello">Hi, <?= e($user['first_name']) ?></p>
                        <a href="<?= e(url('account.php')) ?>"><i class="fa-regular fa-user"></i> My account</a>
                        <a href="<?= e(url('account.php#orders')) ?>"><i class="fa-solid fa-box"></i> My orders</a>
                        <a href="<?= e(url('wishlist.php')) ?>"><i class="fa-regular fa-heart"></i> Wishlist</a>
                        <a href="<?= e(url('logout.php?t=' . csrf_token())) ?>"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log out</a>
                    <?php else: ?>
                        <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Log in</a>
                        <a href="<?= e(url('register.php')) ?>"><i class="fa-solid fa-user-plus"></i> Create account</a>
                        <a href="<?= e(url('account.php#orders')) ?>"><i class="fa-solid fa-box"></i> Track my order</a>
                    <?php endif; ?>
                </div>
            </div>

            <a class="header-action" href="<?= e(url('wishlist.php')) ?>" aria-label="Wishlist">
                <i class="fa-regular fa-heart"></i>
                <span class="counter" data-wishlist-count <?= $wishCount ? '' : 'hidden' ?>><?= (int)$wishCount ?></span>
                <span class="ha-label">Wishlist</span>
            </a>
            <a class="header-action" href="<?= e(url('cart.php')) ?>" aria-label="Cart">
                <i class="fa-solid fa-cart-shopping"></i>
                <span class="counter" data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= (int)$cartCount ?></span>
                <span class="ha-label">Cart</span>
            </a>
        </div>
    </div>

    <!-- ============ CATEGORY MEGA MENU (desktop) ============ -->
    <nav class="mainnav" aria-label="Product categories">
        <ul class="container mainnav-list">
            <li><a href="<?= e(url('products.php')) ?>" class="nav-all"><i class="fa-solid fa-border-all"></i> All products</a></li>
            <?php foreach ($categories as $cat): $feat = $featuredByCat[$cat['id']] ?? null; ?>
                <li class="has-mega">
                    <a href="<?= e(url('category.php?slug=' . $cat['slug'])) ?>"><?= e($cat['name']) ?> <i class="fa-solid fa-chevron-down"></i></a>
                    <div class="mega" role="region" aria-label="<?= e($cat['name']) ?> menu">
                        <div class="mega-cols">
                            <div class="mega-links">
                                <h4><?= e($cat['name']) ?></h4>
                                <ul>
                                    <?php foreach ($cat['children'] as $child): ?>
                                        <li><a href="<?= e(url('category.php?slug=' . $cat['slug'] . '&sub=' . $child['slug'])) ?>"><?= e($child['name']) ?></a></li>
                                    <?php endforeach; ?>
                                    <li><a class="mega-all" href="<?= e(url('category.php?slug=' . $cat['slug'])) ?>">Shop all <?= e(strtolower($cat['name'])) ?></a></li>
                                </ul>
                            </div>
                            <?php if ($feat): ?>
                                <a class="mega-feature" href="<?= e(url('product-details.php?slug=' . urlencode($feat['slug']))) ?>">
                                    <span class="badge badge-discount">-<?= (int)$feat['discount_percent'] ?>%</span>
                                    <img src="<?= e(img_url($feat['image'])) ?>" alt="<?= e($feat['name']) ?>" loading="lazy" width="140" height="140">
                                    <span class="mf-title"><?= e($feat['name']) ?></span>
                                    <span class="mf-price"><?= e(naira($feat['price'])) ?> <del><?= e(naira($feat['old_price'])) ?></del></span>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
            <li class="nav-deal"><a href="<?= e(url('products.php?flash=1')) ?>"><i class="fa-solid fa-bolt"></i> Flash sales</a></li>
        </ul>
    </nav>
</header>

<!-- ============ MOBILE DRAWER ============ -->
<div class="drawer-overlay" id="drawerOverlay" hidden></div>
<aside class="drawer" id="mobileDrawer" aria-label="Menu" aria-hidden="true">
    <div class="drawer-head">
        <img src="<?= e(asset('images/logo.svg')) ?>" alt="<?= e(SITE_NAME) ?>" width="130" height="30">
        <button class="icon-btn" id="drawerClose" aria-label="Close menu"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <ul class="drawer-list">
        <li><a href="<?= e(url('products.php?flash=1')) ?>" class="drawer-deal"><i class="fa-solid fa-bolt"></i> Flash sales</a></li>
        <li><a href="<?= e(url('products.php')) ?>">All products</a></li>
        <?php foreach ($categories as $cat): ?>
            <li class="drawer-group">
                <button type="button" class="drawer-acc" aria-expanded="false"><?= e($cat['name']) ?> <i class="fa-solid fa-chevron-down"></i></button>
                <ul>
                    <?php foreach ($cat['children'] as $child): ?>
                        <li><a href="<?= e(url('category.php?slug=' . $cat['slug'] . '&sub=' . $child['slug'])) ?>"><?= e($child['name']) ?></a></li>
                    <?php endforeach; ?>
                    <li><a href="<?= e(url('category.php?slug=' . $cat['slug'])) ?>"><strong>Shop all <?= e($cat['name']) ?></strong></a></li>
                </ul>
            </li>
        <?php endforeach; ?>
    </ul>
    <ul class="drawer-list drawer-secondary">
        <li><a href="<?= e(url($user ? 'account.php' : 'login.php')) ?>"><i class="fa-regular fa-user"></i> <?= $user ? 'My account' : 'Log in / Register' ?></a></li>
        <li><a href="<?= e(url('services.php')) ?>"><i class="fa-solid fa-truck-fast"></i> Delivery &amp; returns</a></li>
        <li><a href="<?= e(url('contact.php')) ?>"><i class="fa-regular fa-envelope"></i> Contact us</a></li>
        <li><a href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp support</a></li>
    </ul>
</aside>

<?= flash_render() ?>
<main id="main">
