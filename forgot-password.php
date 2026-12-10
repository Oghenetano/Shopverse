<?php
/**
 * ShopVerse - forgot-password.php
 * Emails a one-hour reset link. The token is random; only its SHA-256 hash is stored.
 * The response is identical whether or not the email exists (no account enumeration).
 */
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect('account.php');
}

$sent = false;
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));

    if (!valid_email($email)) {
        $error = 'Enter a valid email address.';
    } elseif (rate_limited('forgot', 4, 900)) {
        $error = 'Too many requests. Please wait a few minutes and try again.';
    } else {
        $st = db()->prepare('SELECT id, first_name, email FROM users WHERE email = ? AND is_active = 1');
        $st->execute([$email]);
        if ($u = $st->fetch()) {
            $token = bin2hex(random_bytes(32));
            db()->prepare('UPDATE users SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?')
                ->execute([hash('sha256', $token), $u['id']]);
            $link = url('reset-password.php?token=' . $token);

            $mailed = false;
            try {
                load_mailer();
                if (function_exists('send_password_reset_email')) $mailed = (bool)send_password_reset_email($u, $link);
            } catch (Throwable $e) { error_log('Reset email failed: ' . $e->getMessage()); }

            // Local development convenience ONLY: show the link when no email could be sent. Never in production.
            if (!$mailed && APP_ENV === 'development') {
                flash_set('info', 'DEV MODE (email not sent). Reset link: ' . $link);
            }
        }
        $sent = true;      // same answer for known and unknown emails
    }
}

$pageTitle = 'Forgot password';
$bodyClass = 'page-auth';
$extraCss  = ['account.css'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <div class="auth-wrap auth-single">
        <section class="auth-card card" aria-labelledby="fpTitle">
            <h1 id="fpTitle">Reset your password</h1>
            <?php if ($sent): ?>
                <div class="alert alert-success" role="status">If an account exists for that email, we have sent a link to reset your password. It expires in 1 hour.</div>
                <p class="auth-alt"><a href="<?= e(url('login.php')) ?>">Back to log in</a></p>
            <?php else: ?>
                <p class="muted">Enter your email and we will send you a reset link.</p>
                <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <form method="post" action="<?= e(url('forgot-password.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="form-group"><label for="email">Email address</label>
                        <input class="form-control" type="email" id="email" name="email" autocomplete="email" required autofocus></div>
                    <button type="submit" class="btn btn-primary btn-lg btn-block">Send reset link</button>
                </form>
                <p class="auth-alt"><a href="<?= e(url('login.php')) ?>">Back to log in</a></p>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
