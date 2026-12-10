<?php
/** ShopVerse - reset-password.php?token=... : set a new password from the emailed link (valid 1 hour, single use). */
require_once __DIR__ . '/includes/functions.php';

$token = (string)($_GET['token'] ?? ($_POST['token'] ?? ''));
$valid = false;
$user  = null;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $st = db()->prepare('SELECT id, email FROM users WHERE reset_token = ? AND reset_expires > NOW() AND is_active = 1');
    $st->execute([hash('sha256', $token)]);
    $user  = $st->fetch() ?: null;
    $valid = (bool)$user;
}

$error = '';
if ($valid && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password_confirm'] ?? '');
    if (!valid_password($pass) || strlen($pass) > 72) {
        $error = 'Use 8-72 characters with at least one letter and one number.';
    } elseif ($pass !== $pass2) {
        $error = 'Passwords do not match.';
    } else {
        db()->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?')
            ->execute([password_hash($pass, PASSWORD_DEFAULT), $user['id']]);
        flash_set('success', 'Your password has been updated. Please log in.');
        redirect('login.php');
    }
}

$pageTitle = 'Choose a new password';
$bodyClass = 'page-auth';
$extraCss  = ['account.css'];
$extraJs   = ['auth.js'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <div class="auth-wrap auth-single">
        <section class="auth-card card" aria-labelledby="rpTitle">
            <h1 id="rpTitle">Choose a new password</h1>
            <?php if (!$valid): ?>
                <div class="alert alert-error" role="alert">This reset link is invalid or has expired.</div>
                <p class="auth-alt"><a href="<?= e(url('forgot-password.php')) ?>">Request a new link</a></p>
            <?php else: ?>
                <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <form method="post" action="<?= e(url('reset-password.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="token" value="<?= e($token) ?>">
                    <div class="form-group"><label for="password">New password</label>
                        <div class="pw-field">
                            <input class="form-control" type="password" id="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required data-pw-meter autofocus>
                            <button type="button" class="pw-toggle" data-toggle-password aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                        </div>
                        <div class="pw-strength" id="pwStrength" aria-live="polite"></div></div>
                    <div class="form-group"><label for="password_confirm">Confirm new password</label>
                        <input class="form-control" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required></div>
                    <button type="submit" class="btn btn-primary btn-lg btn-block">Update password</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
