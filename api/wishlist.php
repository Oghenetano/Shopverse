<?php
/** ShopVerse - api/wishlist.php (POST product_id): toggles a product in the logged-in user's wishlist. */
require_once __DIR__ . '/../includes/functions.php';
require_ajax_post();

if (!is_logged_in()) {
    json_out(['success' => false, 'message' => 'Please log in to use your wishlist.', 'login' => true], 401);
}
$pid = (int)input('product_id');
$pdo = db();
$st = $pdo->prepare('SELECT 1 FROM products WHERE id = ? AND is_active = 1');
$st->execute([$pid]);
if (!$st->fetchColumn()) {
    json_out(['success' => false, 'message' => 'Product not found.'], 404);
}

$uid = current_user_id();
$st = $pdo->prepare('SELECT id FROM wishlist WHERE user_id = ? AND product_id = ?');
$st->execute([$uid, $pid]);
if ($id = $st->fetchColumn()) {
    $pdo->prepare('DELETE FROM wishlist WHERE id = ?')->execute([$id]);
    $added = false;
} else {
    $pdo->prepare('INSERT IGNORE INTO wishlist (user_id, product_id) VALUES (?, ?)')->execute([$uid, $pid]);
    $added = true;
}
$st = $pdo->prepare('SELECT COUNT(*) FROM wishlist WHERE user_id = ?');
$st->execute([$uid]);
json_out(['success' => true, 'added' => $added, 'wishlist_count' => (int)$st->fetchColumn()]);
