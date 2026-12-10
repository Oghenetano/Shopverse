<?php
/** ShopVerse - contact.php : validated contact form (saved to DB for the admin panel) + map. */
require_once __DIR__ . '/includes/functions.php';

$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => ''];
$subjects = ['Order enquiry', 'Delivery question', 'Returns & refunds', 'Payment issue', 'Product question', 'Partnership', 'Other'];

if (is_logged_in()) {
    $u = current_user();
    $old['name'] = trim($u['first_name'] . ' ' . $u['last_name']);
    $old['email'] = $u['email'];
    $old['phone'] = (string)($u['phone'] ?? '');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $old = [
        'name'    => trim((string)($_POST['name'] ?? '')),
        'email'   => mb_strtolower(trim((string)($_POST['email'] ?? ''))),
        'phone'   => preg_replace('/[\s-]/', '', trim((string)($_POST['phone'] ?? ''))),
        'subject' => trim((string)($_POST['subject'] ?? '')),
        'message' => trim((string)($_POST['message'] ?? '')),
    ];
    if (!empty($_POST['website'])) { redirect('contact.php'); }     // honeypot

    if (mb_strlen($old['name']) < 2 || mb_strlen($old['name']) > 100)  $errors['name'] = 'Please enter your name.';
    if (!valid_email($old['email']))                                   $errors['email'] = 'Enter a valid email address.';
    if ($old['phone'] !== '' && !valid_ng_phone($old['phone']))        $errors['phone'] = 'Enter a valid Nigerian phone number.';
    if (!in_array($old['subject'], $subjects, true))                   $errors['subject'] = 'Choose a subject.';
    if (mb_strlen($old['message']) < 10 || mb_strlen($old['message']) > 2000) $errors['message'] = 'Write a message of 10 to 2000 characters.';
    if (!$errors && rate_limited('contact', 4, 900))                   $errors['general'] = 'You have sent several messages recently. Please try again in a few minutes.';

    if (!$errors) {
        if (save_contact_message($old['name'], $old['email'], $old['phone'] ?: null, $old['subject'], $old['message'])) {
            flash_set('success', 'Thank you! We have received your message and will reply within one working day.');
            redirect('contact.php');
        }
        $errors['general'] = 'Sorry, we could not send your message. Please try again or message us on WhatsApp.';
    }
}
$f   = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$lat = (float)CONTACT_MAP_LAT; $lng = (float)CONTACT_MAP_LNG;
$mapSrc = 'https://www.openstreetmap.org/export/embed.html?bbox=' . ($lng - 0.012) . '%2C' . ($lat - 0.007) . '%2C' . ($lng + 0.012) . '%2C' . ($lat + 0.007) . '&layer=mapnik&marker=' . $lat . '%2C' . $lng;

$pageTitle       = 'Contact us';
$metaDescription = 'Contact ShopVerse support by form, phone or WhatsApp.';
$bodyClass       = 'page-static page-contact';
$extraCss        = ['account.css'];
require_once __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container"><h1>Contact us</h1><p>Questions about an order, delivery or a product? We usually reply within one working day.</p></div></section>

<div class="container">
    <div class="contact-layout">
        <section class="card" aria-labelledby="cfTitle">
            <h2 id="cfTitle">Send us a message</h2>
            <?php if (isset($errors['general'])): ?><div class="alert alert-error" role="alert"><?= e($errors['general']) ?></div><?php endif; ?>
            <form method="post" action="<?= e(url('contact.php')) ?>" id="contactForm" novalidate>
                <?= csrf_field() ?>
                <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="form-row">
                    <div class="form-group"><label for="c_name">Your name</label><input class="form-control<?= $inv('name') ?>" id="c_name" name="name" value="<?= e($old['name']) ?>" autocomplete="name" required><?= $f('name') ?></div>
                    <div class="form-group"><label for="c_email">Email</label><input class="form-control<?= $inv('email') ?>" id="c_email" name="email" type="email" value="<?= e($old['email']) ?>" autocomplete="email" required><?= $f('email') ?></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label for="c_phone">Phone <span class="muted">(optional)</span></label><input class="form-control<?= $inv('phone') ?>" id="c_phone" name="phone" type="tel" value="<?= e($old['phone']) ?>" placeholder="08031234567"><?= $f('phone') ?></div>
                    <div class="form-group"><label for="c_subject">Subject</label>
                        <select class="form-control<?= $inv('subject') ?>" id="c_subject" name="subject" required>
                            <option value="">Choose a subject</option>
                            <?php foreach ($subjects as $s): ?><option <?= $old['subject'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                        </select><?= $f('subject') ?></div>
                </div>
                <div class="form-group"><label for="c_msg">Message</label><textarea class="form-control<?= $inv('message') ?>" id="c_msg" name="message" rows="6" maxlength="2000" required><?= e($old['message']) ?></textarea><?= $f('message') ?></div>
                <button class="btn btn-primary btn-lg" type="submit">Send message</button>
            </form>
        </section>

        <aside class="contact-info">
            <div class="card">
                <h2>Reach us directly</h2>
                <ul class="contact-list dark">
                    <li><i class="fa-solid fa-phone"></i><span><a href="tel:<?= e(preg_replace('/\s+/', '', CONTACT_PHONE)) ?>"><?= e(CONTACT_PHONE) ?></a><small><?= e(CONTACT_HOURS) ?></small></span></li>
                    <li><i class="fa-brands fa-whatsapp"></i><span><a href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" target="_blank" rel="noopener">Chat on WhatsApp</a><small>Fastest way to reach us</small></span></li>
                    <li><i class="fa-regular fa-envelope"></i><span><a href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a></span></li>
                    <li><i class="fa-solid fa-location-dot"></i><span><?= e(CONTACT_ADDRESS) ?></span></li>
                </ul>
            </div>
            <div class="map-card">
                <iframe title="Map showing the ShopVerse office" src="<?= e($mapSrc) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                <a class="btn btn-outline btn-block" href="https://www.google.com/maps?q=<?= e($lat . ',' . $lng) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-diamond-turn-right"></i> Get directions</a>
            </div>
        </aside>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
