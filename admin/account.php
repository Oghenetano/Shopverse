<?php
/** ShopVerse - admin/account.php : change your admin name and password. */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$errors = [];

if (admin_is_post()) {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'profile') {
        $name = trim((string)($_POST['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors['name'] = 'Enter your name.';
        else {
            db()->prepare('UPDATE admins SET name = ? WHERE id = ?')->execute([$name, $admin['id']]);
            flash_set('success', 'Profile updated.');
            redirect('admin/account.php');
        }
    } elseif ($action === 'password') {
        $cur = (string)($_POST['current_password'] ?? ''); $new = (string)($_POST['new_password'] ?? ''); $conf = (string)($_POST['new_password_confirm'] ?? '');
        if (rate_limited('admin_pw', 6, 600))               $errors['pw'] = 'Too many attempts. Please wait a few minutes.';
        elseif (!password_verify($cur, $admin['password_hash'])) $errors['current_password'] = 'Your current password is incorrect.';
        elseif (strlen($new) < 10 || strlen($new) > 72 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) $errors['new_password'] = 'Use 10-72 characters with letters and numbers.';
        elseif ($new === ADMIN_DEFAULT_PASSWORD)            $errors['new_password'] = 'Please choose a different password.';
        elseif ($new !== $conf)                             $errors['new_password_confirm'] = 'Passwords do not match.';
        else {
            db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
            session_regenerate_id(true);
            flash_set('success', 'Password changed.');
            redirect('admin/account.php');
        }
    }
}
$f = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';

$adminTitle = 'My account'; $adminActive = 'account';
require __DIR__ . '/_header.php';
?>
<div class="two-col">
    <form class="card" method="post" action="<?= e(url('admin/account.php')) ?>" novalidate>
        <h2>Profile</h2><?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <div class="form-group"><label for="a_name">Name</label><input class="form-control" id="a_name" name="name" value="<?= e($admin['name']) ?>" required><?= $f('name') ?></div>
        <div class="form-group"><label>Email</label><input class="form-control" value="<?= e($admin['email']) ?>" disabled></div>
        <p class="muted small">Role: <?= e($admin['role']) ?></p>
        <button class="btn btn-primary" type="submit">Save</button>
    </form>
    <form class="card" method="post" action="<?= e(url('admin/account.php')) ?>" novalidate>
        <h2>Change password</h2><?= csrf_field() ?><input type="hidden" name="action" value="password"><?= $f('pw') ?>
        <div class="form-group"><label for="a_cur">Current password</label><input class="form-control" type="password" id="a_cur" name="current_password" autocomplete="current-password" required><?= $f('current_password') ?></div>
        <div class="form-group"><label for="a_new">New password</label><input class="form-control" type="password" id="a_new" name="new_password" autocomplete="new-password" minlength="10" required><?= $f('new_password') ?></div>
        <div class="form-group"><label for="a_new2">Confirm new password</label><input class="form-control" type="password" id="a_new2" name="new_password_confirm" autocomplete="new-password" required><?= $f('new_password_confirm') ?></div>
        <button class="btn btn-dark" type="submit">Update password</button>
    </form>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
