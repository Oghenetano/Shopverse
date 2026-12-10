<?php
/** ShopVerse - admin/logout.php?t=<csrf> */
require_once __DIR__ . '/../includes/admin.php';
$t = (string)($_GET['t'] ?? '');
if (!empty($_SESSION['admin_id']) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $t)) {
    unset($_SESSION['admin_id'], $_SESSION['admin_last']);
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    flash_set('info', 'You have been signed out.');
}
redirect('admin/login.php');
