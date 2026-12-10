<?php
/** ShopVerse - admin/login.php : admin sign-in (separate from customer accounts). */
require_once __DIR__ . '/../includes/admin.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (admin_current()) {
    redirect('admin/index.php');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $pass  = (string)($_POST['password'] ?? '');

    if (rate_limited('admin_login', 5, 600)) {
        $error = 'Too many attempts. Please wait 10 minutes.';
    } else {
        $st = db()->prepare('SELECT id, password_hash FROM admins WHERE email = ? AND is_active = 1');
        $st->execute([$email]);
        $a = $st->fetch();
        $dummy = '$2y$10$FN.lJrADJkSF678djUoycO9cQPb8AzXMiKlxhDeQIu5/K7fh96CIi';     // constant-time for unknown emails
        $ok = password_verify($pass, $a['password_hash'] ?? $dummy);
        if ($a && $ok) {
            unset($_SESSION['rl']['admin_login']);
            admin_login((int)$a['id']);
            redirect('admin/index.php');
        }
        $error = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin login | <?= e(SITE_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('images/favicon.svg')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&family=Sora:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin admin-login">
<main class="login-box card">
    <img src="<?= e(asset('images/logo.svg')) ?>" alt="<?= e(SITE_NAME) ?>" width="170" height="39">
    <h1>Admin sign in</h1>
    <?= flash_render() ?>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('admin/login.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-group"><label for="email">Email</label><input class="form-control" type="email" id="email" name="email" autocomplete="username" required autofocus></div>
        <div class="form-group"><label for="password">Password</label><input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required></div>
        <button class="btn btn-primary btn-lg btn-block" type="submit">Sign in</button>
    </form>
    <p class="muted small center"><a href="<?= e(url()) ?>">&larr; Back to store</a></p>
</main>
</body>
</html>
