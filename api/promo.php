<?php
/**
 * ShopVerse - api/promo.php (POST)
 * action=apply code=WELCOME10 | action=remove
 */
require_once __DIR__ . '/_summary.php';
require_ajax_post();

$action = input('action');
if ($action === 'remove') {
    unset($_SESSION['promo_code']);
    json_out(['success' => true, 'message' => 'Promo code removed.', 'summary' => api_summary()]);
}

$code = strtoupper(input('code'));
if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $code)) {
    json_out(['success' => false, 'message' => 'Enter a valid promo code.'], 422);
}
if (rate_limited('promo', 10, 600)) {
    json_out(['success' => false, 'message' => 'Too many attempts. Please wait a few minutes.'], 429);
}

$cart = cart_details();
[$disc, $err] = promo_apply($code, $cart['subtotal']);
if ($err || $disc <= 0) {
    json_out(['success' => false, 'message' => $err ?: 'This code gives no discount on your cart.'], 422);
}
$_SESSION['promo_code'] = $code;
json_out(['success' => true, 'message' => 'Promo code applied: you save ' . naira($disc), 'summary' => api_summary()]);
