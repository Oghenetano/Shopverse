<?php
/**
 * Shared by api/cart.php, api/promo.php, api/shipping.php: builds the JSON "summary" block
 * the cart/checkout JS uses to refresh totals without reloading.
 */
require_once __DIR__ . '/../includes/orders.php';

function api_summary(): array
{
    $state  = $_SESSION['ship_state'] ?? null;
    $method = $_SESSION['ship_method'] ?? '';
    $s = cart_summary($state, $method);

    $items = [];
    foreach ($s['cart']['items'] as $it) {
        $items[] = ['key' => $it['key'], 'qty' => $it['qty'], 'line_total' => naira($it['line_total'])];
    }
    return [
        'count'      => $s['count'],
        'promo'      => $s['promo'],
        'has_state'  => $s['shipping'] !== null,
        'is_free'    => $s['shipping']['is_free'] ?? false,
        'estimated'  => $s['shipping']['estimated_text'] ?? null,
        'zone'       => $s['shipping']['zone_name'] ?? null,
        'progress'   => $s['progress'],
        'to_free'    => $s['to_free'],
        'fmt'        => $s['fmt'],
        'items'      => $items,
    ];
}
