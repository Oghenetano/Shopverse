<?php
/**
 * ShopVerse - includes/footer.php
 * Closes <main>, outputs footer + global scripts.
 * Optional before include: $extraJs = ['product.js'];  $inlineJs = 'console.log(1)';
 */
$extraJs = $extraJs ?? [];
$categories = $categories ?? get_category_tree();
?>
</main>

<!-- ============ NEWSLETTER ============ -->
<section class="newsletter" aria-labelledby="nl-title">
    <div class="container newsletter-inner">
        <div>
            <h2 id="nl-title">Get <?= (int)WELCOME_DISCOUNT_PERCENT ?>% off your first order</h2>
            <p>Join our list for flash-sale alerts and new arrivals. No spam.</p>
        </div>
        <form class="newsletter-form" id="newsletterForm" method="post" novalidate>
            <?= csrf_field() ?>
            <label class="sr-only" for="nlEmail">Email address</label>
            <input type="email" id="nlEmail" name="email" placeholder="Enter your email address" required maxlength="150">
            <button type="submit" class="btn btn-dark">Subscribe</button>
            <p class="form-msg" id="newsletterMsg" role="status"></p>
        </form>
    </div>
</section>

<!-- ============ FOOTER ============ -->
<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <img src="<?= e(asset('images/logo.svg')) ?>" alt="<?= e(SITE_NAME) ?>" width="150" height="35" class="footer-logo">
            <p>Quality fashion, watches and accessories delivered to your door anywhere in Nigeria.</p>
            <ul class="contact-list">
                <li><i class="fa-solid fa-location-dot"></i> <?= e(CONTACT_ADDRESS) ?></li>
                <li><i class="fa-solid fa-phone"></i> <a href="tel:<?= e(preg_replace('/\s+/', '', CONTACT_PHONE)) ?>"><?= e(CONTACT_PHONE) ?></a></li>
                <li><i class="fa-brands fa-whatsapp"></i> <a href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" target="_blank" rel="noopener">Chat on WhatsApp</a></li>
                <li><i class="fa-regular fa-envelope"></i> <a href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a></li>
            </ul>
        </div>

        <nav class="footer-col" aria-label="Quick links">
            <h3>Quick links</h3>
            <ul>
                <li><a href="<?= e(url('about.php')) ?>">About us</a></li>
                <li><a href="<?= e(url('products.php')) ?>">All products</a></li>
                <li><a href="<?= e(url('products.php?flash=1')) ?>">Flash sales</a></li>
                <li><a href="<?= e(url('contact.php')) ?>">Contact us</a></li>
                <li><a href="<?= e(url('faq.php')) ?>">FAQs</a></li>
            </ul>
        </nav>

        <nav class="footer-col" aria-label="Customer service">
            <h3>Customer service</h3>
            <ul>
                <li><a href="<?= e(url('account.php#orders')) ?>">Track your order</a></li>
                <li><a href="<?= e(url('services.php#delivery')) ?>">Delivery information</a></li>
                <li><a href="<?= e(url('services.php#returns')) ?>">Returns &amp; refunds</a></li>
                <li><a href="<?= e(url('services.php#bulk')) ?>">Bulk &amp; wholesale orders</a></li>
                <li><a href="<?= e(url('services.php#support')) ?>">Customer support</a></li>
            </ul>
        </nav>

        <nav class="footer-col" aria-label="Shop by category">
            <h3>Shop by category</h3>
            <ul>
                <?php foreach ($categories as $cat): ?>
                    <li><a href="<?= e(url('category.php?slug=' . $cat['slug'])) ?>"><?= e($cat['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </div>

    <div class="footer-pay">
        <div class="container footer-pay-inner">
            <div class="pay-icons" aria-label="Accepted payment methods">
                <span class="pay-chip" title="Visa"><i class="fa-brands fa-cc-visa"></i></span>
                <span class="pay-chip" title="Mastercard"><i class="fa-brands fa-cc-mastercard"></i></span>
                <span class="pay-chip pay-text" title="Verve">Verve</span>
                <span class="pay-chip pay-text pay-paystack" title="Paystack">Paystack</span>
                <span class="pay-chip pay-text" title="Bank transfer"><i class="fa-solid fa-building-columns"></i> Bank transfer</span>
                <span class="pay-chip pay-text" title="Pay on delivery"><i class="fa-solid fa-money-bill-wave"></i> Pay on delivery</span>
            </div>
            <ul class="socials" aria-label="Social media">
                <li><a href="<?= e(SOCIAL_FACEBOOK) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a></li>
                <li><a href="<?= e(SOCIAL_INSTAGRAM) ?>" target="_blank" rel="noopener" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a></li>
                <li><a href="<?= e(SOCIAL_X) ?>" target="_blank" rel="noopener" aria-label="X"><i class="fa-brands fa-x-twitter"></i></a></li>
                <li><a href="<?= e(SOCIAL_TIKTOK) ?>" target="_blank" rel="noopener" aria-label="TikTok"><i class="fa-brands fa-tiktok"></i></a></li>
            </ul>
        </div>
    </div>

    <div class="footer-bottom">
        <div class="container">
            <p>&copy; <?= date('Y') ?> <?= e(SITE_NAME) ?>. All rights reserved. Prices are in Nigerian Naira (<?= e(SV_CURRENCY_SYMBOL) ?>).</p>
        </div>
    </div>
</footer>

<a class="whatsapp-fab" href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
<button class="to-top" id="toTop" aria-label="Back to top" hidden><i class="fa-solid fa-chevron-up"></i></button>
<div class="toast-wrap" id="toastWrap" aria-live="polite" aria-atomic="true"></div>

<script>
    // Global config for assets/js/main.js (no secrets here, only public values)
    window.SV = {
        baseUrl: <?= json_encode(SITE_URL) ?>,
        loggedIn: <?= is_logged_in() ? 'true' : 'false' ?>,
        currency: <?= json_encode(SV_CURRENCY_SYMBOL) ?>,
        freeShipping: <?= (int)FREE_SHIPPING_THRESHOLD ?>
    };
</script>
<script src="<?= e(asset('js/main.js')) ?>" defer></script>
<?php foreach ($extraJs as $js): ?>
    <script src="<?= e(asset('js/' . $js)) ?>" defer></script>
<?php endforeach; ?>
<?php if (!empty($inlineJs)): ?>
    <script><?= $inlineJs ?></script>
<?php endif; ?>
</body>
</html>
