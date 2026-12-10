<?php
/**
 * ShopVerse - api/review.php  (POST)
 * Verified-purchase reviews only: the user must have a DELIVERED order containing the product.
 * Fields: product_id, rating (1-5), title, comment
 */
require_once __DIR__ . '/../includes/functions.php';
require_ajax_post();

if (!is_logged_in()) {
    json_out(['success' => false, 'message' => 'Please log in to leave a review.'], 401);
}

$pid     = (int)input('product_id');
$rating  = (int)input('rating');
$title   = mb_substr(input('title'), 0, 120);
$comment = mb_substr(input('comment'), 0, 1000);

if ($rating < 1 || $rating > 5) {
    json_out(['success' => false, 'message' => 'Please choose a star rating.'], 422);
}
if (mb_strlen($comment) < 10) {
    json_out(['success' => false, 'message' => 'Please write at least 10 characters.'], 422);
}

$pdo = db();

// Verified purchase: delivered order for this user containing the product
$st = $pdo->prepare("SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id = o.id
                     WHERE o.user_id = ? AND oi.product_id = ? AND o.status = 'delivered' ORDER BY o.id DESC LIMIT 1");
$st->execute([current_user_id(), $pid]);
$orderId = $st->fetchColumn();
if (!$orderId) {
    json_out(['success' => false, 'message' => 'Only customers with a delivered order for this product can review it.'], 403);
}

$st = $pdo->prepare('SELECT 1 FROM reviews WHERE user_id = ? AND product_id = ?');
$st->execute([current_user_id(), $pid]);
if ($st->fetchColumn()) {
    json_out(['success' => false, 'message' => 'You have already reviewed this product.'], 409);
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO reviews (product_id, user_id, order_id, rating, title, comment, is_approved) VALUES (?,?,?,?,?,?,1)')
        ->execute([$pid, current_user_id(), (int)$orderId, $rating, $title !== '' ? $title : null, $comment]);

    // Incremental update keeps the seeded rating history instead of resetting it
    $pdo->prepare('UPDATE products SET rating_avg = ROUND((rating_avg * rating_count + ?) / (rating_count + 1), 1), rating_count = rating_count + 1 WHERE id = ?')
        ->execute([$rating, $pid]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Review insert failed: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Could not save your review. Please try again.'], 500);
}

json_out(['success' => true, 'message' => 'Thank you! Your review has been published.']);
