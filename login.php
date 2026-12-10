<?php
/** ShopVerse - login.php : email + password login (password_verify, sessions, throttled). */
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect('account.php');
}

$error = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $pass  = (string)($_POST['password'] ?? '');

    if (rate_limited('login', 6, 300)) {
        $error = 'Too many login attempts. Please wait a few minutes and try again.';
    } elseif (!valid_email($email) || $pass === '') {
        $error = 'Enter your email and password.';
    } else {
        $st = db()->prepare('SELECT id, password_hash, is_active FROM users WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();

        // Always run password_verify (against a dummy hash if no user) so timing doesn't reveal which emails exist
        $dummy = '$2y$10$FN.lJrADJkSF678djUoycO9cQPb8AzXMiKlxhDeQIu5/K7fh96CIi';
        $ok = password_verify($pass, $u['password_hash'] ?? $dummy);

        if ($u && $ok && (int)$u['is_active'] === 1) {
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            unset($_SESSION['rl']['login']);
            login_user((int)$u['id']);                         // regenerates session id + merges saved cart

            $target = safe_local_path($_SESSION['redirect_after_login'] ?? null);
            unset($_SESSION['redirect_after_login']);
            if ($target) {
                header('Location: ' . $target);
                exit;
            }
            redirect('account.php');
        }
        $error = 'Invalid email or password.';
    }
}

$pageTitle       = 'Log in';
$metaDescription = 'Log in to your ShopVerse account to track orders and manage your wishlist.';
$bodyClass       = 'page-auth';
$extraCss        = ['account.css'];
$extraJs         = ['auth.js'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <div class="auth-wrap">
        <section class="auth-card card" aria-labelledby="loginTitle">
            <h1 id="loginTitle">Welcome back</h1>
            <p class="muted">Log in to track orders and checkout faster.</p>

            <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

            <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="email">Email address</label>
                    <input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="pw-field">
                        <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
                        <button type="button" class="pw-toggle" data-toggle-password aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                    </div>
                </div>
                <p class="auth-row"><a href="<?= e(url('forgot-password.php')) ?>">Forgot your password?</a></p>
                <button type="submit" class="btn btn-primary btn-lg btn-block">Log in</button>
            </form>
            <p class="auth-alt">New to <?= e(SITE_NAME) ?>? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
        </section>
        <aside class="auth-side" aria-hidden="true">
            <i class="fa-solid fa-bag-shopping"></i>
            <h2>Shop with confidence</h2>
            <ul>
                <li><i class="fa-solid fa-truck-fast"></i> Track every order live</li>
                <li><i class="fa-regular fa-heart"></i> Save favourites to your wishlist</li>
                <li><i class="fa-solid fa-tag"></i> Get <?= (int)WELCOME_DISCOUNT_PERCENT ?>% off your first order</li>
            </ul>
        </aside>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
