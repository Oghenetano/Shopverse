<?php
/**
 * Template: order confirmation / receipt.
 * Data: $d = email_order_context(). Sets $subject, $preheader, $text; echoes the HTML body.
 */
$o = $d['order']; $items = $d['items'];
$method = $o['payment_method'];

$subject   = $d['paid'] ? 'Order confirmed: ' . $o['order_number'] : 'We received your order ' . $o['order_number'];
$preheader = $d['paid'] ? 'Payment received. Total ' . naira($o['total']) . '. We are preparing your order.' : 'Order ' . $o['order_number'] . ' received. Total ' . naira($o['total']) . '.';

if ($d['paid']) {
    $intro = 'Thank you for shopping with us! Your payment has been confirmed and we are now preparing your order.';
} elseif ($method === 'cod') {
    $intro = 'Thank you! Your order is confirmed. Please have ' . naira($o['total']) . ' ready to pay in cash when it arrives.';
} elseif ($method === 'bank_transfer') {
    $intro = 'Thank you! We have received your order. Please transfer ' . naira($o['total']) . ' to the account below, using ' . $o['order_number'] . ' as the payment reference. We will start processing as soon as we confirm your payment.';
} else {
    $intro = 'Thank you! We have received your order and are waiting for your payment to be confirmed.';
}

// ---- plain-text version ----
$t = [];
$t[] = 'Hi ' . $d['first_name'] . ',';
$t[] = '';
$t[] = $intro;
$t[] = '';
$t[] = 'ORDER ' . $o['order_number'] . ' (' . $d['date'] . ')';
$t[] = 'Status: ' . $d['badge_text'];
$t[] = '';
$t[] = email_items_text($items);
$t[] = '';
$t[] = email_totals_text($o);
$t[] = '';
$t[] = 'Payment: ' . $d['payment'] . ($o['paystack_reference'] ? ' (reference ' . $o['paystack_reference'] . ')' : '');
if (!$d['paid'] && $method === 'bank_transfer') {
    $t[] = 'Transfer to: ' . BANK_ACCOUNT_NAME . ', ' . BANK_NAME . ', account ' . BANK_ACCOUNT_NUMBER;
}
$t[] = '';
$t[] = 'DELIVERY';
$t[] = $o['customer_name'] . ', ' . $o['shipping_address'] . ', ' . $o['shipping_city'] . ', ' . $o['shipping_state'];
$t[] = 'Zone ' . $o['delivery_zone'] . ' - estimated delivery: ' . $o['estimated_delivery'];
$t[] = '';
$t[] = 'Track your order: ' . $d['track_url'];
$text = implode("\n", $t);

$cell = 'font-family:' . EMAIL_FONT . ';font-size:14px;line-height:1.55;color:#1F1F2B;';
?>
<h1 style="margin:0 0 6px 0;font-family:<?= EMAIL_FONT ?>;font-size:24px;line-height:1.25;color:#1F1F2B;">Order confirmation</h1>
<p style="margin:0 0 18px 0;">Hi <?= e($d['first_name']) ?>,</p>
<p style="margin:0 0 20px 0;"><?= e($intro) ?></p>

<!-- order meta -->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F5F5F7" style="background:#F5F5F7;border-radius:10px;margin-bottom:22px;">
  <tr><td style="padding:16px 18px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
      <tr>
        <td class="stack stack-gap" valign="top" style="<?= $cell ?>padding-right:16px;"><?= email_label('Order number') ?><strong style="font-size:16px;"><?= e($o['order_number']) ?></strong></td>
        <td class="stack stack-gap" valign="top" style="<?= $cell ?>padding-right:16px;"><?= email_label('Order date') ?><?= e($d['date']) ?></td>
        <td class="stack" valign="top" style="<?= $cell ?>"><?= email_label('Status') ?>
          <span style="display:inline-block;padding:5px 13px;border-radius:999px;background:<?= e($d['badge_color']) ?>;color:#FFFFFF;font-size:13px;font-weight:bold;"><?= e($d['badge_text']) ?></span></td>
      </tr>
    </table>
  </td></tr>
</table>

<?= email_items_table($items) ?>
<?= email_totals_table($o) ?>

<?php if (!$d['paid'] && $method === 'bank_transfer'): ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:22px;border:2px dashed #F68B1E;border-radius:10px;" bgcolor="#FFF8F0">
  <tr><td style="padding:16px 18px;<?= $cell ?>">
    <strong>Bank transfer details</strong><br>
    Bank: <?= e(BANK_NAME) ?><br>Account name: <?= e(BANK_ACCOUNT_NAME) ?><br>Account number: <strong><?= e(BANK_ACCOUNT_NUMBER) ?></strong><br>
    Amount: <strong><?= e(naira($o['total'])) ?></strong> &middot; Reference: <strong><?= e($o['order_number']) ?></strong>
  </td></tr>
</table>
<?php endif; ?>

<!-- payment + delivery -->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:26px;">
  <tr>
    <td class="stack stack-gap" width="50%" valign="top" style="<?= $cell ?>padding-right:12px;">
      <?= email_label('Payment') ?>
      <?= e($d['payment']) ?><br>
      <?php if ($o['paystack_reference']): ?><span style="font-size:12px;color:#6B6B7B;word-break:break-all;">Ref: <?= e($o['paystack_reference']) ?></span><?php endif; ?>
    </td>
    <td class="stack" width="50%" valign="top" style="<?= $cell ?>">
      <?= email_label('Delivery') ?>
      <?= e($o['customer_name']) ?><br>
      <?= e($o['shipping_address']) ?><br>
      <?= e($o['shipping_city']) ?>, <?= e($o['shipping_state']) ?><br>
      <span style="color:#6B6B7B;">Zone <?= e($o['delivery_zone']) ?> &middot; Delivered in <?= e($o['estimated_delivery']) ?></span>
    </td>
  </tr>
</table>

<p style="margin:30px 0 0 0;"><?= email_button($d['track_url'], 'Track Your Order') ?></p>
<p style="margin:22px 0 0 0;font-size:13px;color:#6B6B7B;text-align:center;">Questions? Just reply to this email or message us on WhatsApp.</p>
