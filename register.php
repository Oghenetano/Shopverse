<?php
/** ShopVerse - register.php : create account (password_hash), auto-login, welcome email + discount code. */
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect('account.php');
}

$errors = [];
$old = ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'newsletter' => true];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $old = [
        'first_name' => trim((string)($_POST['first_name'] ?? '')),
        'last_name'  => trim((string)($_POST['last_name'] ?? '')),
        'email'      => mb_strtolower(trim((string)($_POST['email'] ?? ''))),
        'phone'      => preg_replace('/[\s-]/', '', trim((string)($_POST['phone'] ?? ''))),
        'newsletter' => !empty($_POST['newsletter']),
    ];
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password_confirm'] ?? '');

    // Honeypot: real users never fill this hidden field
    if (!empty($_POST['website'])) {
        redirect('register.php');
    }
    if (mb_strlen($old['first_name']) < 2 || mb_strlen($old['first_name']) > 60) $errors['first_name'] = 'Enter your first name.';
    if (mb_strlen($old['last_name'])  < 2 || mb_strlen($old['last_name'])  > 60) $errors['last_name']  = 'Enter your last name.';
    if (!valid_email($old['email']) || mb_strlen($old['email']) > 150)          $errors['email']      = 'Enter a valid email address.';
    if ($old['phone'] !== '' && !valid_ng_phone($old['phone']))                 $errors['phone']      = 'Enter a valid Nigerian phone number, e.g. 08031234567.';
    if (!valid_password($pass) || strlen($pass) > 72)                           $errors['password']   = 'Use 8-72 characters with at least one letter and one number.';
    if ($pass !== $pass2)                                                        $errors['password_confirm'] = 'Passwords do not match.';
    if (empty($_POST['terms']))                                                  $errors['terms']      = 'Please accept the terms to continue.';

    if (!$errors && rate_limited('register', 5, 3600)) {
        $errors['general'] = 'Too many sign-up attempts. Please try again later.';
    }
    if (!$errors) {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $st->execute([$old['email']]);
        if ($st->fetchColumn()) {
            $errors['email'] = 'An account with this email already exists. Try logging in.';
        }
    }

    if (!$errors) {
        try {
            db()->prepare('INSERT INTO users (first_name, last_name, email, phone, password_hash, welcome_code) VALUES (?,?,?,?,?,?)')
                ->execute([$old['first_name'], $old['last_name'], $old['email'], $old['phone'] ?: null, password_hash($pass, PASSWORD_DEFAULT), 'WELCOME' . (int)WELCOME_DISCOUNT_PERCENT]);
            $uid = (int)db()->lastInsertId();

            if ($old['newsletter']) {
                db()->prepare('INSERT INTO newsletter_subscribers (email) VALUES (?) ON DUPLICATE KEY UPDATE is_active = 1')->execute([$old['email']]);
            }
            login_user($uid);

            // Welcome email must never block sign-up
            try {
                load_mailer();
                if (function_exists('send_welcome_email')) send_welcome_email($uid);
            } catch (Throwable $e) { error_log('Welcome email failed: ' . $e->getMessage()); }

            flash_set('success', 'Welcome to ' . SITE_NAME . '! Use code WELCOME' . (int)WELCOME_DISCOUNT_PERCENT . ' for ' . (int)WELCOME_DISCOUNT_PERCENT . '% off your first order.');
            $target = safe_local_path($_SESSION['redirect_after_login'] ?? null);
            unset($_SESSION['redirect_after_login']);
            if ($target) { header('Location: ' . $target); exit; }
            redirect('account.php');
        } catch (Throwable $e) {
            error_log('Register failed: ' . $e->getMessage());
            $errors['general'] = 'We could not create your account. Please try again.';
        }
    }
}
$f   = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$pageTitle       = 'Create account';
$metaDescription = 'Create your ShopVerse account and get ' . (int)WELCOME_DISCOUNT_PERCENT . '% off your first order.';
$bodyClass       = 'page-auth';
$extraCss        = ['account.css'];
$extraJs         = ['auth.js'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <div class="auth-wrap">
        <section class="auth-card card" aria-labelledby="regTitle">
            <h1 id="regTitle">Create your account</h1>
            <p class="muted">Get <?= (int)WELCOME_DISCOUNT_PERCENT ?>% off your first order.</p>
            <?php if (isset($errors['general'])): ?><div class="alert alert-error" role="alert"><?= e($errors['general']) ?></div><?php endif; ?>

            <form method="post" action="<?= e(url('register.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="form-row">
                    <div class="form-group"><label for="first_name">First name</label>
                        <input class="form-control<?= $inv('first_name') ?>" id="first_name" name="first_name" value="<?= e($old['first_name']) ?>" autocomplete="given-name" required><?= $f('first_name') ?></div>
                    <div class="form-group"><label for="last_name">Last name</label>
                        <input class="form-control<?= $inv('last_name') ?>" id="last_name" name="last_name" value="<?= e($old['last_name']) ?>" autocomplete="family-name" required><?= $f('last_name') ?></div>
                </div>
                <div class="form-group"><label for="email">Email address</label>
                    <input class="form-control<?= $inv('email') ?>" type="email" id="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" required><?= $f('email') ?></div>
                <div class="form-group"><label for="phone">Phone <span class="muted">(optional)</span></label>
                    <input class="form-control<?= $inv('phone') ?>" type="tel" id="phone" name="phone" value="<?= e($old['phone']) ?>" placeholder="08031234567" autocomplete="tel"><?= $f('phone') ?></div>
                <div class="form-group"><label for="password">Password</label>
                    <div class="pw-field">
                        <input class="form-control<?= $inv('password') ?>" type="password" id="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required data-pw-meter>
                        <button type="button" class="pw-toggle" data-toggle-password aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                    </div>
                    <div class="pw-strength" id="pwStrength" aria-live="polite"></div>
                    <?= $f('password') ?></div>
                <div class="form-group"><label for="password_confirm">Confirm password</label>
                    <input class="form-control<?= $inv('password_confirm') ?>" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required><?= $f('password_confirm') ?></div>

                <label class="check"><input type="checkbox" name="newsletter" value="1" <?= $old['newsletter'] ? 'checked' : '' ?>> <span>Email me deals and new arrivals</span></label>
                <label class="check terms-row"><input type="checkbox" name="terms" value="1" required> <span>I agree to the <a href="<?= e(url('services.php#returns')) ?>" target="_blank">returns policy</a> and terms of use.</span></label>
                <?= $f('terms') ?>

                <button type="submit" class="btn btn-primary btn-lg btn-block">Create account</button>
            </form>
            <p class="auth-alt">Already registered? <a href="<?= e(url('login.php')) ?>">Log in</a></p>
        </section>
        <aside class="auth-side" aria-hidden="true">
            <i class="fa-solid fa-gift"></i>
            <h2>Your first order, cheaper</h2>
            <ul>
                <li><i class="fa-solid fa-tag"></i> <?= (int)WELCOME_DISCOUNT_PERCENT ?>% welcome discount</li>
                <li><i class="fa-solid fa-box"></i> Live order tracking</li>
                <li><i class="fa-solid fa-location-dot"></i> Saved delivery addresses</li>
            </ul>
        </aside>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
