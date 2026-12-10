<?php
/**
 * ShopVerse - faq.php : accordion FAQ. Answers use the live settings from config.php
 * (free-shipping threshold, COD fee) so they never go out of date. EDIT THE TEXT to match your policies.
 */
require_once __DIR__ . '/includes/functions.php';

$zones = db()->query('SELECT zone_name, base_fee, fee_per_kg, estimated_days FROM shipping_zones WHERE is_active = 1 ORDER BY zone_code')->fetchAll();
$minDays = 99; $maxDays = 0;
foreach (db()->query('SELECT est_days_min, est_days_max FROM shipping_zones WHERE is_active = 1')->fetchAll() as $z) {
    $minDays = min($minDays, (int)$z['est_days_min']); $maxDays = max($maxDays, (int)$z['est_days_max']);
}

$groups = [
    'Orders & payment' => [
        ['How do I place an order?', 'Add items to your cart, then go to checkout. You will need to be logged in so we can save your order and let you track it. Enter your delivery address, choose a payment method and review your order before paying.'],
        ['Which payment methods do you accept?', 'You can pay online with Paystack (cards, bank transfer or USSD), pay by direct bank transfer, or choose Cash on Delivery' . (COD_SURCHARGE > 0 ? ' (a ' . naira(COD_SURCHARGE) . ' handling fee applies)' : '') . '.'],
        ['Is it safe to pay online?', 'Yes. Card payments are handled on Paystack\'s secure page. We never see or store your card details, and every payment is verified on our server before your order is confirmed.'],
        ['I was debited but my order still shows pending. What should I do?', 'Do not pay again. Payments are confirmed automatically, usually within a few minutes. Open your order and press "Check payment status". If it is still pending after 30 minutes, contact us with your order number or payment reference.'],
        ['How do promo codes work?', 'Enter your code in the cart before checkout. Some codes have a minimum order value. New customers can use the welcome code ' . 'WELCOME' . (int)WELCOME_DISCOUNT_PERCENT . ' for ' . (int)WELCOME_DISCOUNT_PERCENT . '% off.'],
    ],
    'Delivery' => [
        ['How much does delivery cost?', 'Delivery is calculated by state: a base fee for your delivery zone plus a small charge per kilogram of your order. Orders above ' . naira(FREE_SHIPPING_THRESHOLD) . ' ship free. You see the exact fee at checkout as soon as you pick your state.'],
        ['How long will delivery take?', "Between $minDays and $maxDays days depending on your state. Lagos and Ogun are fastest, and the far North East takes longest. The estimate appears next to the fee at checkout."],
        ['Do you deliver to every state?', 'Yes, all 36 states and the FCT. See the delivery table on our Services page for the fee and time in each zone.'],
        ['How can I track my order?', 'Log in and open My account, then My orders. A live progress bar shows when your order is Pending, Processing, Shipped and Delivered. We also email you when it ships and when it is delivered.'],
    ],
    'Returns & refunds' => [
        ['What is your return policy?', 'You can return most items within 7 days of delivery if they are unused, in their original packaging and with tags attached. Faulty or wrong items can always be returned within that period. See the Returns section on our Services page.'],
        ['How do I start a return?', 'Contact us with your order number and photos of the item, or message us on WhatsApp. We will tell you how to send it back.'],
        ['When will I get my refund?', 'Once we receive and inspect the item, refunds go back to your original payment method within 5 to 7 working days. Cash on Delivery refunds are sent to your bank account.'],
    ],
    'Your account' => [
        ['I forgot my password.', 'Use "Forgot your password?" on the login page. We will email you a link that works for one hour.'],
        ['Who can write product reviews?', 'Only customers with a delivered order for that product. This keeps reviews honest.'],
        ['Can I order in bulk or for resale?', 'Yes. Use the bulk and wholesale form on our Services page and we will send you a quote.'],
    ],
];

// SEO: FAQPage structured data
$ldItems = [];
foreach ($groups as $qs) foreach ($qs as [$q, $a]) $ldItems[] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]];
$extraHead = '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $ldItems], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';

$pageTitle       = 'FAQs';
$metaDescription = 'Answers about ordering, payment, delivery, returns and your ShopVerse account.';
$bodyClass       = 'page-static page-faq';
$extraCss        = ['account.css'];
require_once __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container"><h1>Frequently asked questions</h1><p>Quick answers about ordering, delivery and returns.</p></div></section>

<div class="container narrow-page">
    <?php $n = 0; foreach ($groups as $title => $qs): ?>
        <h2 class="faq-group"><?= e($title) ?></h2>
        <?php foreach ($qs as [$q, $a]): $n++; ?>
            <div class="accordion-item">
                <button class="accordion-btn" type="button" aria-expanded="false" aria-controls="faq<?= $n ?>"><?= e($q) ?> <i class="fa-solid fa-plus"></i></button>
                <div class="accordion-panel" id="faq<?= $n ?>"><?= e($a) ?></div>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>

    <div class="card cta-card">
        <h2>Still need help?</h2>
        <p>Our team replies within one working day.</p>
        <p><a class="btn btn-primary" href="<?= e(url('contact.php')) ?>">Contact us</a> <a class="btn btn-outline" href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a></p>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
