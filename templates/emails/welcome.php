<?php
/** Template: welcome + discount code. Data: first_name, code, percent, shop_url. */
$subject   = 'Welcome to ' . SITE_NAME . ': here is ' . (int)$d['percent'] . '% off your first order';
$preheader = 'Use code ' . $d['code'] . ' at checkout.';
$d['footer_note'] = 'You are receiving this because you created an account at ' . SITE_NAME . '.';

$text = implode("\n", [
    'Hi ' . $d['first_name'] . ',', '',
    'Welcome to ' . SITE_NAME . '! Thanks for creating an account.', '',
    'Here is ' . (int)$d['percent'] . '% off your first order. Enter this code in your cart:', '',
    '    ' . $d['code'], '',
    'Start shopping: ' . $d['shop_url'], '',
    '- Free delivery on orders above ' . naira(FREE_SHIPPING_THRESHOLD),
    '- Track every order live from your account',
    '- Pay securely with Paystack, bank transfer or on delivery',
]);
$perk = 'font-family:' . EMAIL_FONT . ';font-size:14px;line-height:1.5;color:#1F1F2B;padding:6px 0;';
?>
<h1 style="margin:0 0 6px 0;font-family:<?= EMAIL_FONT ?>;font-size:26px;line-height:1.25;color:#1F1F2B;">Welcome, <?= e($d['first_name']) ?>!</h1>
<p style="margin:0 0 22px 0;">Thanks for joining <?= e(SITE_NAME) ?>. Here is a little something to get you started.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#FFF1E0" style="background:#FFF1E0;border-radius:12px;">
  <tr><td align="center" style="padding:26px 20px;">
    <p style="margin:0 0 4px 0;font-family:<?= EMAIL_FONT ?>;font-size:34px;font-weight:bold;color:#C2410C;"><?= (int)$d['percent'] ?>% OFF</p>
    <p style="margin:0 0 14px 0;color:#6B6B7B;">your first order</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="border:2px dashed #F68B1E;border-radius:8px;" bgcolor="#FFFFFF">
      <tr><td style="padding:10px 26px;font-family:'Courier New',monospace;font-size:24px;font-weight:bold;letter-spacing:3px;color:#1F1F2B;"><?= e($d['code']) ?></td></tr>
    </table>
    <p style="margin:12px 0 0 0;font-size:13px;color:#6B6B7B;">Enter it in your cart before checkout.</p>
  </td></tr>
</table>

<p style="margin:28px 0 0 0;"><?= email_button($d['shop_url'], 'Start Shopping') ?></p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;">
  <tr><td style="<?= $perk ?>">&#10003;&nbsp; Free delivery on orders above <?= e(naira(FREE_SHIPPING_THRESHOLD)) ?></td></tr>
  <tr><td style="<?= $perk ?>">&#10003;&nbsp; Track every order live from your account</td></tr>
  <tr><td style="<?= $perk ?>">&#10003;&nbsp; Pay securely with Paystack, bank transfer or on delivery</td></tr>
</table>
