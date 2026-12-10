<?php
/**
 * ShopVerse - tools/mail-test.php   (command line only)
 * Sends one sample of every email template to YOUR address so you can check SMTP settings
 * and how each email looks in a real inbox.
 *
 *   php tools/mail-test.php you@example.com
 *
 * Uses the most recent order and a demo cart for the sample data. DELETE the tools/ folder when live.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

$to = $argv[1] ?? '';
if (!valid_email($to)) { fwrite(STDERR, "Usage: php tools/mail-test.php you@example.com\n"); exit(1); }
if (!MAIL_ENABLED) { fwrite(STDERR, "MAIL_ENABLED is false in includes/config.php\n"); exit(1); }

echo 'SMTP: ' . MAIL_HOST . ':' . MAIL_PORT . ' (' . (MAIL_ENCRYPTION ?: 'no encryption') . ') as ' . MAIL_USERNAME . "\n\n";
$results = [];
$send = function (string $label, string $template, array $data) use ($to, &$results) {
    try {
        $ok = email_send_template($template, $data, $to, 'Test Recipient', ['order_id' => $data['order']['id'] ?? null]);
    } catch (Throwable $e) { $ok = false; echo '  error: ' . $e->getMessage() . "\n"; }
    $results[] = $ok;
    echo ($ok ? '  SENT    ' : '  FAILED  ') . $label . "\n";
};

$orderId = (int)db()->query('SELECT id FROM orders ORDER BY id DESC LIMIT 1')->fetchColumn();
if ($orderId && ($ctx = email_order_context($orderId))) {
    foreach (['order-confirmation', 'order-shipped', 'order-delivered'] as $tpl) $send($tpl, $tpl, $ctx);
} else {
    echo "  (no orders in the database: skipping order emails)\n";
}
$send('welcome', 'welcome', ['first_name' => 'Chiamaka', 'code' => 'WELCOME' . (int)WELCOME_DISCOUNT_PERCENT, 'percent' => (int)WELCOME_DISCOUNT_PERCENT, 'shop_url' => url('products.php')]);
$send('password-reset', 'password-reset', ['first_name' => 'Chiamaka', 'link' => url('reset-password.php?token=' . str_repeat('a1', 32))]);
$demo = db()->query('SELECT p.name, p.slug, p.price, (SELECT image_path FROM product_images WHERE product_id = p.id LIMIT 1) image FROM products p WHERE p.is_active = 1 ORDER BY p.id LIMIT 2')->fetchAll();
$items = []; $total = 0;
foreach ($demo as $p) { $items[] = ['name' => $p['name'], 'slug' => $p['slug'], 'image' => $p['image'], 'size' => null, 'color' => null, 'qty' => 1, 'line' => (float)$p['price']]; $total += $p['price']; }
$send('abandoned-cart', 'abandoned-cart', ['first_name' => 'Chiamaka', 'items' => $items, 'total' => $total, 'cart_url' => url('cart.php')]);

echo "\n" . (in_array(false, $results, true) ? "Some emails failed. Check the mail_log table and your PHP error log.\n" : "All sent. Check your inbox (and spam folder).\n");
