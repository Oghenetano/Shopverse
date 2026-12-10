<?php
/**
 * ShopVerse - api/order-status.php (GET)
 * Powers the live tracking bar on account.php (polled every 30s). Returns the logged-in
 * customer's recent orders with status and the time each stage was reached.
 */
require_once __DIR__ . '/../includes/functions.php';
header('Cache-Control: no-store');

if (!is_logged_in()) {
    json_out(['success' => false, 'message' => 'Please log in.'], 401);
}

$pdo = db();
$st = $pdo->prepare('SELECT id, order_number, status, payment_status FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 20');
$st->execute([current_user_id()]);
$orders = $st->fetchAll();

$labels = ['pending' => 'Pending', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered',
           'cancelled' => 'Cancelled', 'abandoned' => 'Payment not completed'];
$out = [];
if ($orders) {
    $ids = array_map(fn($o) => (int)$o['id'], $orders);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $q = $pdo->prepare("SELECT order_id, status, MIN(created_at) t FROM order_status_history WHERE order_id IN ($in) GROUP BY order_id, status");
    $q->execute($ids);
    $times = [];
    foreach ($q->fetchAll() as $r) $times[$r['order_id']][$r['status']] = date('j M, g:ia', strtotime($r['t']));

    foreach ($orders as $o) {
        $out[] = [
            'number' => $o['order_number'],
            'status' => $o['status'],
            'label'  => $labels[$o['status']] ?? ucfirst($o['status']),
            'times'  => $times[$o['id']] ?? new stdClass(),
        ];
    }
}
json_out(['success' => true, 'orders' => $out]);
