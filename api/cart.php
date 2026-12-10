<?php
/**
 * ShopVerse - api/cart.php (POST)
 * action=add    product_id, qty, size, color
 * action=update key, qty
 * action=remove key
 * action=summary
 */
require_once __DIR__ . '/_summary.php';
require_ajax_post();

$action = input('action');
switch ($action) {
    case 'add':
        [$ok, $msg] = cart_add((int)input('product_id'), max(1, (int)input('qty', '1')), input('size') ?: null, input('color') ?: null);
        break;
    case 'update':
        [$ok, $msg] = cart_set_qty(input('key'), (int)input('qty'));
        break;
    case 'remove':
        [$ok, $msg] = cart_remove(input('key'));
        break;
    case 'summary':
        [$ok, $msg] = [true, 'OK'];
        break;
    default:
        json_out(['success' => false, 'message' => 'Unknown action.'], 400);
}

json_out([
    'success'    => $ok,
    'message'    => $msg,
    'cart_count' => cart_count(),
    'summary'    => $action === 'add' ? null : api_summary(),
], $ok ? 200 : 422);
