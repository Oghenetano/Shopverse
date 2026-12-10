<?php
/** ShopVerse - logout.php?t=<csrf> : the token in the link stops other sites from logging users out. */
require_once __DIR__ . '/includes/functions.php';

$t = (string)($_GET['t'] ?? '');
if (is_logged_in() && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $t)) {
    foreach (['user_id', 'cart', 'promo_code', 'ship_state', 'ship_method', 'redirect_after_login'] as $k) {
        unset($_SESSION[$k]);                     // the cart stays saved in cart_items for next login
    }
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    flash_set('info', 'You have been logged out.');
}
redirect('');
