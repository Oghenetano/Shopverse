<?php
/**
 * ShopVerse - api/shipping.php?state=Lagos&method=cod   (GET, read-only)
 * Looks up the zone for a state and returns the live order summary.
 * Fee = zone base_fee + (fee_per_kg x cart weight), FREE above FREE_SHIPPING_THRESHOLD.
 * Weight and prices come from the server-side cart, never from the browser.
 */
require_once __DIR__ . '/_summary.php';
header('Cache-Control: no-store');

$state  = trim((string)($_GET['state'] ?? ''));
$method = (string)($_GET['method'] ?? '');
if (!array_key_exists($method, checkout_methods())) {
    $method = '';
}

if ($state === '') {
    unset($_SESSION['ship_state']);
    $_SESSION['ship_method'] = $method;
    json_out(['success' => true, 'zone' => null, 'summary' => api_summary()]);
}

$cart = cart_details();
$ship = calc_shipping($state, $cart['weight'], $cart['subtotal'], $method);
if (!$ship) {
    json_out(['success' => false, 'message' => 'We do not deliver to that state yet.'], 422);
}
$_SESSION['ship_state']  = $state;
$_SESSION['ship_method'] = $method;

json_out([
    'success' => true,
    'zone'    => [
        'code' => $ship['zone_code'], 'name' => $ship['zone_name'], 'days' => $ship['estimated_days'],
        'text' => $ship['estimated_text'], 'is_free' => $ship['is_free'],
        'fee'  => naira($ship['shipping_fee']), 'fee_before_free' => naira($ship['fee_before_free']),
    ],
    'summary' => api_summary(),
]);
