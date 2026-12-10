<?php
/** ShopVerse - api/newsletter.php (POST email): stores a newsletter subscriber. */
require_once __DIR__ . '/../includes/functions.php';
require_ajax_post();

$email = mb_strtolower(input('email'));
if (!valid_email($email) || mb_strlen($email) > 150) {
    json_out(['success' => false, 'message' => 'Enter a valid email address.'], 422);
}
if (rate_limited('newsletter', 5, 600)) {
    json_out(['success' => false, 'message' => 'Too many attempts. Please try again later.'], 429);
}

$st = db()->prepare('INSERT INTO newsletter_subscribers (email) VALUES (?) ON DUPLICATE KEY UPDATE is_active = 1');
$st->execute([$email]);
json_out(['success' => true, 'message' => 'Thanks for subscribing! Watch your inbox for deals.']);
