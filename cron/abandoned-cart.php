<?php
/**
 * ShopVerse - cron/abandoned-cart.php
 * Sends ONE reminder email to customers whose saved cart has been idle for
 * ABANDONED_CART_HOURS (default 24h) and who have not ordered since.
 *
 * cPanel > Cron Jobs (run every hour):
 *   0 * * * *  /usr/local/bin/php /home/CPANELUSER/public_html/cron/abandoned-cart.php
 * (Check the PHP path in cPanel > Cron Jobs; it may be /usr/bin/php or /opt/cpanel/ea-php82/root/usr/bin/php.)
 *
 * Or via URL (set a long random CRON_KEY in includes/config.php first):
 *   https://yourdomain.com/cron/abandoned-cart.php?key=YOUR_CRON_KEY
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    $key = (string)($_GET['key'] ?? '');
    if (CRON_KEY === 'change-this-to-a-long-random-string' || !hash_equals(CRON_KEY, $key)) {
        http_response_code(403);
        exit("Forbidden\n");
    }
}
@set_time_limit(120);

$hours = max(1, (int)ABANDONED_CART_HOURS);
$pdo   = db();

// Customers whose newest cart activity is older than $hours (but not older than 7 days)
$st = $pdo->prepare(
    'SELECT ci.user_id, MAX(ci.updated_at) AS last_update
       FROM cart_items ci
       JOIN users u ON u.id = ci.user_id AND u.is_active = 1
      WHERE ci.user_id IS NOT NULL AND ci.reminder_sent = 0
      GROUP BY ci.user_id
     HAVING last_update <= DATE_SUB(NOW(), INTERVAL ? HOUR) AND last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY)
      LIMIT 50'
);
$st->execute([$hours]);
$candidates = $st->fetchAll();

$ordered = $pdo->prepare('SELECT 1 FROM orders WHERE user_id = ? AND created_at >= ? LIMIT 1');
$mark    = $pdo->prepare('UPDATE cart_items SET reminder_sent = 1 WHERE user_id = ?');
$sent = 0; $skipped = 0; $failed = 0;

foreach ($candidates as $c) {
    $uid = (int)$c['user_id'];

    $ordered->execute([$uid, $c['last_update']]);
    if ($ordered->fetchColumn()) {          // they bought something after leaving the cart: no nagging
        $mark->execute([$uid]); $skipped++; continue;
    }
    if (!email_cart_context($uid)) {        // nothing in stock to remind about
        $mark->execute([$uid]); $skipped++; continue;
    }
    if (send_abandoned_cart_email($uid)) {
        $mark->execute([$uid]); $sent++;
    } else {
        $failed++;                           // not marked: it will be retried on the next run
    }
}

echo date('Y-m-d H:i:s') . " abandoned-cart: sent=$sent skipped=$skipped failed=$failed (checked " . count($candidates) . ")\n";
