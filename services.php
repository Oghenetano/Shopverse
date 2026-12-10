<?php
/**
 * ShopVerse - services.php
 * Delivery info (live from the shipping_zones table), returns & refunds, customer support,
 * bulk/wholesale enquiry form. EDIT the returns text to match your own policy.
 */
require_once __DIR__ . '/includes/functions.php';

$zones = db()->query('SELECT * FROM shipping_zones WHERE is_active = 1 ORDER BY zone_code')->fetchAll();
$cats  = array_map(fn($c) => $c['name'], get_category_tree());

$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => '', 'company' => '', 'interest' => '', 'quantity' => '', 'message' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    foreach ($old as $k => $_) $old[$k] = trim((string)($_POST[$k] ?? ''));
    $old['email'] = mb_strtolower($old['email']);
    $old['phone'] = preg_replace('/[\s-]/', '', $old['phone']);
    if (!empty($_POST['website'])) { redirect('services.php'); }          // honeypot

    if (mb_strlen($old['name']) < 2)                                    $errors['name'] = 'Please enter your name.';
    if (!valid_email($old['email']))                                    $errors['email'] = 'Enter a valid email address.';
    if (!valid_ng_phone($old['phone']))                                 $errors['phone'] = 'Enter a valid Nigerian phone number.';
    if (!in_array($old['interest'], $cats, true))                       $errors['interest'] = 'Choose a category.';
    if (!ctype_digit($old['quantity']) || (int)$old['quantity'] < 10 || (int)$old['quantity'] > 100000) $errors['quantity'] = 'Enter a quantity of 10 or more.';
    if (mb_strlen($old['message']) > 1500)                              $errors['message'] = 'Please keep your message under 1500 characters.';
    if (!$errors && rate_limited('bulk', 3, 900))                       $errors['general'] = 'You have sent several requests recently. Please try again later.';

    if (!$errors) {
        $body = "Bulk / wholesale enquiry\nCompany: " . ($old['company'] ?: 'n/a') . "\nCategory: {$old['interest']}\nQuantity: {$old['quantity']}\n\n" . ($old['message'] ?: '(no extra details)');
        if (save_contact_message($old['name'], $old['email'], $old['phone'], 'Bulk/wholesale enquiry', $body)) {
            flash_set('success', 'Thank you! Our sales team will send you a quote within one working day.');
            redirect('services.php#bulk');
        }
        $errors['general'] = 'Sorry, we could not send your request. Please try again or message us on WhatsApp.';
    }
}
$f   = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$pageTitle       = 'Services: delivery, returns & support';
$metaDescription = 'Delivery fees and times by state, returns and refunds, customer support and bulk orders at ShopVerse.';
$bodyClass       = 'page-static page-services';
$extraCss        = ['account.css'];
require_once __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container"><h1>Our services</h1><p>Delivery, returns, support and bulk orders, explained simply.</p></div></section>

<div class="container narrow-page">
    <nav class="anchor-nav" aria-label="On this page">
        <a href="#delivery"><i class="fa-solid fa-truck-fast"></i> Delivery</a>
        <a href="#returns"><i class="fa-solid fa-rotate-left"></i> Returns &amp; refunds</a>
        <a href="#support"><i class="fa-solid fa-headset"></i> Support</a>
        <a href="#bulk"><i class="fa-solid fa-boxes-stacked"></i> Bulk orders</a>
    </nav>

    <!-- ============ DELIVERY ============ -->
    <section class="card prose-card" id="delivery">
        <h2><i class="fa-solid fa-truck-fast"></i> Delivery information</h2>
        <p>We deliver to all 36 states and the FCT. Your delivery fee is the zone base fee plus a charge per kilogram of your order. <strong>Orders above <?= e(naira(FREE_SHIPPING_THRESHOLD)) ?> ship free.</strong><?= COD_SURCHARGE > 0 ? ' Cash on Delivery adds a ' . e(naira(COD_SURCHARGE)) . ' handling fee.' : '' ?></p>
        <div class="table-wrap">
            <table class="table zone-table">
                <thead><tr><th>Zone</th><th>States</th><th>Base fee</th><th>Per kg</th><th>Delivery time</th></tr></thead>
                <tbody>
                <?php foreach ($zones as $z): ?>
                    <tr>
                        <td data-label="Zone"><strong><?= e($z['zone_name']) ?></strong></td>
                        <td data-label="States"><?= e(str_replace(',', ', ', $z['states'])) ?></td>
                        <td data-label="Base fee"><?= e(naira($z['base_fee'])) ?></td>
                        <td data-label="Per kg"><?= e(naira($z['fee_per_kg'])) ?></td>
                        <td data-label="Delivery time"><?= e($z['estimated_days']) ?> days</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="muted small">Example: a 1 kg order to Lagos costs <?= e(naira(($zones[0]['base_fee'] ?? 0) + ($zones[0]['fee_per_kg'] ?? 0))) ?> to deliver. Delivery times count from the day your order is confirmed, excluding Sundays and public holidays.</p>
    </section>

    <!-- ============ RETURNS ============ -->
    <section class="card prose-card" id="returns">
        <h2><i class="fa-solid fa-rotate-left"></i> Returns &amp; refunds</h2>
        <ul class="check-list">
            <li>You have <strong>7 days from delivery</strong> to return an item.</li>
            <li>Items must be unused, in original packaging, with tags attached.</li>
            <li>Faulty, damaged or wrong items are always eligible. Send us photos and your order number.</li>
            <li>For hygiene reasons, opened earbuds and screen protectors can only be returned if faulty.</li>
            <li>Refunds go to your original payment method within 5 to 7 working days of us receiving the item. Cash on Delivery refunds are paid to your bank account.</li>
            <li>Delivery fees are refunded only when the return is due to our error.</li>
        </ul>
        <p>To start a return, <a href="<?= e(url('contact.php')) ?>">contact us</a> or message us on <a href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" target="_blank" rel="noopener">WhatsApp</a>.</p>
    </section>

    <!-- ============ SUPPORT ============ -->
    <section class="card prose-card" id="support">
        <h2><i class="fa-solid fa-headset"></i> Customer support</h2>
        <div class="support-grid">
            <a class="support-item" href="tel:<?= e(preg_replace('/\s+/', '', CONTACT_PHONE)) ?>"><i class="fa-solid fa-phone"></i><strong>Call</strong><span><?= e(CONTACT_PHONE) ?></span></a>
            <a class="support-item" href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><strong>WhatsApp</strong><span>Fastest replies</span></a>
            <a class="support-item" href="mailto:<?= e(CONTACT_EMAIL) ?>"><i class="fa-regular fa-envelope"></i><strong>Email</strong><span><?= e(CONTACT_EMAIL) ?></span></a>
        </div>
        <p class="muted">Support hours: <?= e(CONTACT_HOURS) ?>. Looking for quick answers? See the <a href="<?= e(url('faq.php')) ?>">FAQs</a>.</p>
    </section>

    <!-- ============ BULK ============ -->
    <section class="card prose-card" id="bulk">
        <h2><i class="fa-solid fa-boxes-stacked"></i> Bulk &amp; wholesale orders</h2>
        <p>Buying 10 or more of an item for your team, event or shop? Tell us what you need and we will send a quote.</p>
        <?php if (isset($errors['general'])): ?><div class="alert alert-error" role="alert"><?= e($errors['general']) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url('services.php#bulk')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="form-row">
                <div class="form-group"><label for="b_name">Your name</label><input class="form-control<?= $inv('name') ?>" id="b_name" name="name" value="<?= e($old['name']) ?>" autocomplete="name" required><?= $f('name') ?></div>
                <div class="form-group"><label for="b_company">Company / shop <span class="muted">(optional)</span></label><input class="form-control" id="b_company" name="company" value="<?= e($old['company']) ?>" autocomplete="organization"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label for="b_email">Email</label><input class="form-control<?= $inv('email') ?>" id="b_email" name="email" type="email" value="<?= e($old['email']) ?>" autocomplete="email" required><?= $f('email') ?></div>
                <div class="form-group"><label for="b_phone">Phone</label><input class="form-control<?= $inv('phone') ?>" id="b_phone" name="phone" type="tel" value="<?= e($old['phone']) ?>" placeholder="08031234567" autocomplete="tel" required><?= $f('phone') ?></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label for="b_interest">Category</label>
                    <select class="form-control<?= $inv('interest') ?>" id="b_interest" name="interest" required>
                        <option value="">Choose a category</option>
                        <?php foreach ($cats as $c): ?><option <?= $old['interest'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
                    </select><?= $f('interest') ?></div>
                <div class="form-group"><label for="b_qty">Approximate quantity</label><input class="form-control<?= $inv('quantity') ?>" id="b_qty" name="quantity" type="number" min="10" value="<?= e($old['quantity']) ?>" required><?= $f('quantity') ?></div>
            </div>
            <div class="form-group"><label for="b_msg">Details <span class="muted">(products, sizes, deadline)</span></label><textarea class="form-control<?= $inv('message') ?>" id="b_msg" name="message" rows="4" maxlength="1500"><?= e($old['message']) ?></textarea><?= $f('message') ?></div>
            <button class="btn btn-primary btn-lg" type="submit">Request a quote</button>
        </form>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
