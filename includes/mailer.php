<?php
/**
 * ShopVerse - includes/mailer.php
 * Transactional email system (PHPMailer over SMTP).
 *
 *   mail_send()                       low-level send: SMTP, HTML + plain-text, ALWAYS logs to mail_log, NEVER throws
 *   email_render($template, $data)    renders templates/emails/<template>.php inside the branded layout
 *   send_order_confirmation_email()   after payment (payment-callback/webhook) and after COD/bank-transfer checkout
 *   send_order_shipped_email() / send_order_delivered_email() / send_order_status_email()   called by the admin panel
 *   send_welcome_email()              after registration (includes the 10% code)
 *   send_password_reset_email()       from forgot-password.php
 *   send_abandoned_cart_email()       from cron/abandoned-cart.php
 *
 * Email failure must never break checkout: every public send_* function catches everything and returns bool.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

/* =====================================================================
 | 1. LOW-LEVEL SEND + LOG
 ===================================================================== */

/** Writes one row to mail_log. Logging problems are swallowed (they must not affect the caller). */
function mail_log_write(string $to, string $subject, ?string $template, ?int $orderId, string $status, ?string $error = null): void
{
    try {
        db()->prepare('INSERT INTO mail_log (recipient, subject, template, order_id, status, error_message) VALUES (?,?,?,?,?,?)')
            ->execute([mb_substr($to, 0, 150), mb_substr($subject, 0, 255), $template, $orderId, $status, $error !== null ? mb_substr($error, 0, 2000) : null]);
    } catch (Throwable $e) {
        error_log('mail_log write failed: ' . $e->getMessage());
    }
}

/**
 * Sends one email. $meta = ['template' => 'order-confirmation', 'order_id' => 12].
 * Returns true on success, false on any failure. Never throws.
 */
function mail_send(string $to, string $toName, string $subject, string $html, string $text, array $meta = []): bool
{
    $template = $meta['template'] ?? null;
    $orderId  = isset($meta['order_id']) ? (int)$meta['order_id'] : null;

    if (!MAIL_ENABLED) {
        mail_log_write($to, $subject, $template, $orderId, 'failed', 'Email is disabled (MAIL_ENABLED is false in config.php)');
        return false;
    }
    if (!valid_email($to)) {
        mail_log_write($to, $subject, $template, $orderId, 'failed', 'Invalid recipient address');
        return false;
    }

    try {
        $m = new PHPMailer(true);                       // true = throw exceptions (caught below)
        $m->isSMTP();
        $m->Host     = MAIL_HOST;
        $m->Port     = MAIL_PORT;
        $m->SMTPAuth = MAIL_USERNAME !== '';
        $m->Username = MAIL_USERNAME;
        $m->Password = MAIL_PASSWORD;
        if (MAIL_ENCRYPTION === 'ssl') {
            $m->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;      // port 465
        } elseif (MAIL_ENCRYPTION === 'tls') {
            $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;   // port 587
        } else {
            $m->SMTPSecure  = '';
            $m->SMTPAutoTLS = false;                            // plain SMTP (local testing only)
        }
        $m->Timeout   = MAIL_TIMEOUT;
        $m->CharSet   = 'UTF-8';
        $m->Encoding  = 'quoted-printable';
        $m->XMailer   = ' ';                                    // do not advertise the library version

        $m->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        if (MAIL_REPLY_TO !== '') $m->addReplyTo(MAIL_REPLY_TO, MAIL_FROM_NAME);
        $m->addAddress($to, preg_replace('/[\r\n]+/', ' ', $toName));   // strip newlines: header-injection guard
        $m->isHTML(true);
        $m->Subject = preg_replace('/[\r\n]+/', ' ', $subject);
        $m->Body    = $html;
        $m->AltBody = $text;                                    // plain-text fallback

        $m->send();
        mail_log_write($to, $subject, $template, $orderId, 'sent');
        return true;
    } catch (Throwable $e) {
        error_log('Email to ' . $to . ' failed: ' . $e->getMessage());
        mail_log_write($to, $subject, $template, $orderId, 'failed', $e->getMessage());
        return false;
    }
}

/* =====================================================================
 | 2. TEMPLATE RENDERING
 ===================================================================== */

/** Absolute, email-safe image URL (PNG/JPG only: Gmail and Outlook do not show SVG). */
function email_img_url(?string $path): string
{
    if ($path && is_file(BASE_PATH . '/' . ltrim($path, '/'))) {
        return url($path);
    }
    return asset('images/placeholder.png');
}

/** First word of a full name, for the greeting. */
function email_first_name(string $fullName): string
{
    $first = trim(explode(' ', trim($fullName))[0] ?? '');
    return $first !== '' ? $first : 'there';
}

/**
 * Renders templates/emails/<template>.php wrapped in templates/emails/_layout.php.
 * Each template sets $subject, $preheader, $text and echoes its HTML body.
 * Returns ['subject' => , 'html' => , 'text' => ].
 */
function email_render(string $template, array $d): array
{
    if (!preg_match('/^[a-z0-9-]+$/', $template)) {
        throw new InvalidArgumentException('Bad template name');
    }
    $dir  = BASE_PATH . '/templates/emails/';
    $file = $dir . $template . '.php';
    if (!is_file($file)) {
        throw new RuntimeException("Email template not found: $template");
    }

    $run = static function (string $file, array $d): array {
        $subject = ''; $preheader = ''; $text = '';
        ob_start();
        include $file;                          // template: sets $subject/$preheader/$text, echoes HTML
        $content = (string)ob_get_clean();
        return [$subject, $preheader, $content, $text, $d];   // $d returned: templates may add e.g. footer_note
    };
    [$subject, $preheader, $content, $text, $d] = $run($file, $d);

    $layout = static function (string $dir, string $subject, string $preheader, string $content, array $d): string {
        ob_start();
        include $dir . '_layout.php';
        return (string)ob_get_clean();
    };
    $html = $layout($dir, $subject, $preheader, $content, $d);

    $text = trim($text) . "\n\n--\n" . SITE_NAME . "\n"
          . 'Phone: ' . CONTACT_PHONE . ' | WhatsApp: https://wa.me/' . CONTACT_WHATSAPP . "\n"
          . 'Email: ' . CONTACT_EMAIL . "\n" . CONTACT_ADDRESS . "\n";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =====================================================================
 | 3. CONTEXT BUILDERS (data for the templates)
 ===================================================================== */

function email_payment_label(string $method): string
{
    return ['paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'bank_transfer' => 'Bank transfer', 'cod' => 'Cash on delivery'][$method] ?? ucfirst($method);
}

/** Everything the order emails need, or null if the order does not exist. */
function email_order_context(int $orderId): ?array
{
    $st = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $order = $st->fetch();
    if (!$order) return null;

    $st = db()->prepare('SELECT oi.*, p.slug FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? ORDER BY oi.id');
    $st->execute([$orderId]);
    $items = $st->fetchAll();

    $paid = $order['payment_status'] === 'success';
    if ($paid) {
        $badge = ['Payment Confirmed', '#15803D'];
    } elseif ($order['payment_method'] === 'cod') {
        $badge = ['Pay on Delivery', '#175CD3'];
    } elseif ($order['payment_method'] === 'bank_transfer') {
        $badge = ['Awaiting Payment', '#B54708'];
    } else {
        $badge = ['Payment Pending', '#B54708'];
    }

    return [
        'order'       => $order,
        'items'       => $items,
        'first_name'  => email_first_name($order['customer_name']),
        'date'        => date('j F Y, g:ia', strtotime($order['created_at'])),
        'paid'        => $paid,
        'badge_text'  => $badge[0],
        'badge_color' => $badge[1],
        'payment'     => email_payment_label($order['payment_method']),
        'track_url'   => url('account.php#orders'),
    ];
}

/* =====================================================================
 | 4. PUBLIC SEND FUNCTIONS (all safe: catch everything, return bool)
 ===================================================================== */

function email_send_template(string $template, array $d, string $to, string $toName, array $meta = []): bool
{
    $r = email_render($template, $d);
    return mail_send($to, $toName, $r['subject'], $r['html'], $r['text'], $meta + ['template' => $template]);
}

/** Order confirmation / receipt. Sent after payment, and after COD / bank-transfer checkout. */
function send_order_confirmation_email(int $orderId): bool
{
    try {
        $ctx = email_order_context($orderId);
        if (!$ctx) return false;
        $o = $ctx['order'];
        return email_send_template('order-confirmation', $ctx, $o['customer_email'], $o['customer_name'], ['order_id' => $orderId]);
    } catch (Throwable $e) {
        error_log('send_order_confirmation_email failed: ' . $e->getMessage());
        return false;
    }
}

function send_order_shipped_email(int $orderId): bool
{
    try {
        $ctx = email_order_context($orderId);
        if (!$ctx) return false;
        $o = $ctx['order'];
        return email_send_template('order-shipped', $ctx, $o['customer_email'], $o['customer_name'], ['order_id' => $orderId]);
    } catch (Throwable $e) {
        error_log('send_order_shipped_email failed: ' . $e->getMessage());
        return false;
    }
}

function send_order_delivered_email(int $orderId): bool
{
    try {
        $ctx = email_order_context($orderId);
        if (!$ctx) return false;
        $o = $ctx['order'];
        return email_send_template('order-delivered', $ctx, $o['customer_email'], $o['customer_name'], ['order_id' => $orderId]);
    } catch (Throwable $e) {
        error_log('send_order_delivered_email failed: ' . $e->getMessage());
        return false;
    }
}

/** For the admin panel: call after changing an order's status. Only shipped/delivered send an email. */
function send_order_status_email(int $orderId, string $status): bool
{
    if ($status === 'shipped')   return send_order_shipped_email($orderId);
    if ($status === 'delivered') return send_order_delivered_email($orderId);
    return false;
}

/** Welcome email with the discount code. $userId must exist. */
function send_welcome_email(int $userId): bool
{
    try {
        $st = db()->prepare('SELECT id, first_name, last_name, email, welcome_code FROM users WHERE id = ?');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) return false;
        $d = [
            'first_name' => $u['first_name'],
            'code'       => $u['welcome_code'] ?: 'WELCOME' . (int)WELCOME_DISCOUNT_PERCENT,
            'percent'    => (int)WELCOME_DISCOUNT_PERCENT,
            'shop_url'   => url('products.php'),
        ];
        return email_send_template('welcome', $d, $u['email'], $u['first_name'] . ' ' . $u['last_name']);
    } catch (Throwable $e) {
        error_log('send_welcome_email failed: ' . $e->getMessage());
        return false;
    }
}

/** $user = ['first_name','email', ...]; $link = full reset URL. Returns true only if actually sent. */
function send_password_reset_email(array $user, string $link): bool
{
    try {
        return email_send_template('password-reset', ['first_name' => $user['first_name'] ?? 'there', 'link' => $link],
            $user['email'], (string)($user['first_name'] ?? ''));
    } catch (Throwable $e) {
        error_log('send_password_reset_email failed: ' . $e->getMessage());
        return false;
    }
}

/** Items still available in a user's saved cart, for the reminder. Returns null when there is nothing to remind about. */
function email_cart_context(int $userId): ?array
{
    $st = db()->prepare('SELECT id, first_name, last_name, email FROM users WHERE id = ? AND is_active = 1');
    $st->execute([$userId]);
    $u = $st->fetch();
    if (!$u) return null;

    $st = db()->prepare(
        'SELECT ci.quantity, ci.size, ci.color, p.name, p.slug, p.price, p.stock,
                (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order LIMIT 1) AS image
         FROM cart_items ci JOIN products p ON p.id = ci.product_id
         WHERE ci.user_id = ? AND p.is_active = 1 AND p.stock > 0 ORDER BY ci.id'
    );
    $st->execute([$userId]);
    $rows = $st->fetchAll();
    if (!$rows) return null;

    $total = 0.0;
    foreach ($rows as &$r) {
        $r['qty']  = min((int)$r['quantity'], (int)$r['stock']);
        $r['line'] = (float)$r['price'] * $r['qty'];
        $total    += $r['line'];
    }
    unset($r);
    return ['user' => $u, 'first_name' => $u['first_name'], 'items' => $rows, 'total' => $total, 'cart_url' => url('cart.php')];
}

/** Abandoned-cart reminder (called by cron/abandoned-cart.php). Returns true if an email was sent. */
function send_abandoned_cart_email(int $userId): bool
{
    try {
        $ctx = email_cart_context($userId);
        if (!$ctx) return false;
        return email_send_template('abandoned-cart', $ctx, $ctx['user']['email'], $ctx['user']['first_name'] . ' ' . $ctx['user']['last_name']);
    } catch (Throwable $e) {
        error_log('send_abandoned_cart_email failed: ' . $e->getMessage());
        return false;
    }
}

/* =====================================================================
 | 5. HTML BUILDING BLOCKS (table-based + inline CSS = works in Gmail, Outlook, Apple Mail)
 ===================================================================== */
const EMAIL_FONT = "Arial, Helvetica, sans-serif";

/** Bulletproof button (a link inside a coloured table cell). */
function email_button(string $href, string $label, string $bg = '#F68B1E', string $fg = '#1F1F2B'): string
{
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto;"><tr>'
         . '<td align="center" bgcolor="' . e($bg) . '" style="border-radius:8px;">'
         . '<a href="' . e($href) . '" target="_blank" style="display:inline-block;padding:14px 30px;font-family:' . EMAIL_FONT . ';font-size:16px;font-weight:bold;color:' . e($fg) . ';text-decoration:none;border-radius:8px;">'
         . e($label) . '</a></td></tr></table>';
}

/** Itemised table: image | name + size/colour + unit price | qty | line total. */
function email_items_table(array $items): string
{
    $th = 'padding:0 0 8px 0;font-family:' . EMAIL_FONT . ';font-size:12px;color:#6B6B7B;border-bottom:2px solid #E6E6EC;';
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">'
       . '<tr><td colspan="2" style="' . $th . '">ITEM</td><td align="center" style="' . $th . '">QTY</td><td align="right" style="' . $th . '">TOTAL</td></tr>';
    foreach ($items as $it) {
        $opt = trim(implode(' · ', array_filter([$it['size'] ?? '', $it['color'] ?? ''])));
        $td  = 'padding:14px 0;border-bottom:1px solid #E6E6EC;font-family:' . EMAIL_FONT . ';color:#1F1F2B;';
        $h .= '<tr>'
            . '<td width="72" valign="top" style="' . $td . '"><img src="' . e(email_img_url($it['product_image'] ?? null)) . '" width="64" height="64" alt="" style="display:block;width:64px;height:64px;border-radius:8px;border:0;background:#ECECEF;"></td>'
            . '<td valign="top" style="' . $td . 'padding-left:12px;padding-right:8px;font-size:14px;line-height:1.4;"><strong>' . e($it['product_name']) . '</strong>'
            . ($opt !== '' ? '<br><span style="font-size:13px;color:#6B6B7B;">' . e($opt) . '</span>' : '')
            . '<br><span style="font-size:13px;color:#6B6B7B;">' . e(naira($it['unit_price'])) . ' each</span></td>'
            . '<td valign="top" align="center" width="44" style="' . $td . 'font-size:14px;">&times;' . (int)$it['quantity'] . '</td>'
            . '<td valign="top" align="right" width="92" style="' . $td . 'font-size:14px;font-weight:bold;white-space:nowrap;">' . e(naira($it['line_total'])) . '</td>'
            . '</tr>';
    }
    return $h . '</table>';
}

/** Subtotal / Shipping / Discount / COD fee / TOTAL. */
function email_totals_table(array $o): string
{
    $row = function (string $label, string $value, bool $bold = false, string $color = '#1F1F2B') {
        $s = 'padding:5px 0;font-family:' . EMAIL_FONT . ';font-size:' . ($bold ? '18' : '14') . 'px;color:' . $color . ';' . ($bold ? 'font-weight:bold;' : '');
        return '<tr><td style="' . $s . '">' . e($label) . '</td><td align="right" style="' . $s . 'white-space:nowrap;">' . e($value) . '</td></tr>';
    };
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin-top:6px;">';
    $h .= $row('Subtotal', naira($o['subtotal']));
    $h .= $row('Shipping', $o['shipping_fee'] > 0 ? naira($o['shipping_fee']) : 'FREE');
    if ($o['discount'] > 0) $h .= $row('Discount' . ($o['promo_code'] ? ' (' . $o['promo_code'] . ')' : ''), '-' . naira($o['discount']), false, '#15803D');
    if ($o['cod_fee'] > 0)  $h .= $row('Cash on delivery fee', naira($o['cod_fee']));
    $h .= '<tr><td colspan="2" style="border-top:2px solid #1F1F2B;font-size:0;line-height:0;height:8px;">&nbsp;</td></tr>';
    $h .= $row('TOTAL', naira($o['total']), true);
    return $h . '</table>';
}

/** Plain-text version of the item list. */
function email_items_text(array $items): string
{
    $out = [];
    foreach ($items as $it) {
        $opt = trim(implode(', ', array_filter([$it['size'] ?? '', $it['color'] ?? ''])));
        $out[] = '- ' . $it['product_name'] . ($opt !== '' ? " ($opt)" : '') . ' x' . (int)$it['quantity'] . '  ' . naira($it['line_total']);
    }
    return implode("\n", $out);
}

function email_totals_text(array $o): string
{
    $l = ['Subtotal: ' . naira($o['subtotal']), 'Shipping: ' . ($o['shipping_fee'] > 0 ? naira($o['shipping_fee']) : 'FREE')];
    if ($o['discount'] > 0) $l[] = 'Discount: -' . naira($o['discount']);
    if ($o['cod_fee'] > 0)  $l[] = 'Cash on delivery fee: ' . naira($o['cod_fee']);
    $l[] = 'TOTAL: ' . naira($o['total']);
    return implode("\n", $l);
}

/** Small grey section title used inside templates. */
function email_label(string $text): string
{
    return '<p style="margin:0 0 6px 0;font-family:' . EMAIL_FONT . ';font-size:12px;font-weight:bold;letter-spacing:.5px;color:#6B6B7B;text-transform:uppercase;">' . e($text) . '</p>';
}
