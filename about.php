<?php
/** ShopVerse - about.php : EDIT this copy to tell your own story (kept free of made-up statistics on purpose). */
require_once __DIR__ . '/includes/functions.php';

$pageTitle       = 'About us';
$metaDescription = 'ShopVerse is a Nigerian online store for fashion, watches and accessories with nationwide delivery.';
$bodyClass       = 'page-static page-about';
$extraCss        = ['account.css'];
require_once __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container"><h1>About <?= e(SITE_NAME) ?></h1><p>Quality fashion, watches and accessories, delivered across Nigeria.</p></div></section>

<div class="container narrow-page">
    <section class="card prose-card">
        <h2>Our story</h2>
        <p><?= e(SITE_NAME) ?> started with a simple idea: shopping online in Nigeria should be easy to trust. Clear prices in naira, honest delivery fees you can see before you pay, and real people to talk to when you need help.</p>
        <p>We stock clothes, shoes, watches, caps, jerseys, phone accessories, bags and glasses from brands we are happy to put our name to, and we deliver to all 36 states and the FCT.</p>
    </section>

    <div class="value-grid">
        <div class="card value"><i class="fa-solid fa-tag"></i><h3>Fair prices</h3><p>Everything is priced in naira with no surprise charges at checkout.</p></div>
        <div class="card value"><i class="fa-solid fa-truck-fast"></i><h3>Delivery you can plan around</h3><p>See your fee and delivery time by state before you pay, with free delivery above <?= e(naira(FREE_SHIPPING_THRESHOLD)) ?>.</p></div>
        <div class="card value"><i class="fa-solid fa-shield-halved"></i><h3>Safe payments</h3><p>Pay with Paystack, by transfer or on delivery. Card details never touch our servers.</p></div>
        <div class="card value"><i class="fa-solid fa-headset"></i><h3>Real support</h3><p>Reach us by phone, email or WhatsApp. <?= e(CONTACT_HOURS) ?>.</p></div>
    </div>

    <section class="card prose-card">
        <h2>How it works</h2>
        <ol class="how-list">
            <li><strong>Choose</strong> from our eight categories and add items to your cart.</li>
            <li><strong>Check out</strong> with your address, and pick how you want to pay.</li>
            <li><strong>Track</strong> your order live from your account until it arrives.</li>
        </ol>
        <p class="center"><a class="btn btn-primary btn-lg" href="<?= e(url('products.php')) ?>">Start shopping</a></p>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
