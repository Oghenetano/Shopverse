<?php
/** Template: abandoned-cart reminder (sent ~24h later by cron). Data: first_name, items[], total, cart_url. */
$items = array_slice($d['items'], 0, 5);
$more  = count($d['items']) - count($items);
$subject   = $d['first_name'] . ', you left something in your cart';
$preheader = 'Your items are waiting. Total ' . naira($d['total']) . '.';
$d['footer_note'] = 'You are receiving this because you have items in your ' . SITE_NAME . ' cart. Reply to this email if you would rather not get reminders.';

$t = ['Hi ' . $d['first_name'] . ',', '', 'You left these items in your cart:', ''];
foreach ($items as $it) {
    $opt = trim(implode(', ', array_filter([$it['size'] ?? '', $it['color'] ?? ''])));
    $t[] = '- ' . $it['name'] . ($opt !== '' ? " ($opt)" : '') . ' x' . $it['qty'] . '  ' . naira($it['line']);
}
if ($more > 0) $t[] = "...and $more more";
$t[] = ''; $t[] = 'Cart total: ' . naira($d['total']); $t[] = '';
$t[] = 'Return to your cart: ' . $d['cart_url'];
$t[] = '(Log in if asked. Your items are saved to your account.)';
$text = implode("\n", $t);
$td = 'padding:12px 0;border-bottom:1px solid #E6E6EC;font-family:' . EMAIL_FONT . ';color:#1F1F2B;';
?>
<h1 style="margin:0 0 6px 0;font-family:<?= EMAIL_FONT ?>;font-size:24px;line-height:1.25;color:#1F1F2B;">Still thinking it over?</h1>
<p style="margin:0 0 18px 0;">Hi <?= e($d['first_name']) ?>,</p>
<p style="margin:0 0 20px 0;">You left these items in your cart. We have saved them for you.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
<?php foreach ($items as $it): $opt = trim(implode(' · ', array_filter([$it['size'] ?? '', $it['color'] ?? ''])));
      $link = url('product-details.php?slug=' . urlencode($it['slug'])); ?>
  <tr>
    <td width="72" valign="top" style="<?= $td ?>"><a href="<?= e($link) ?>"><img src="<?= e(email_img_url($it['image'] ?? null)) ?>" width="64" height="64" alt="" style="display:block;width:64px;height:64px;border-radius:8px;background:#ECECEF;"></a></td>
    <td valign="top" style="<?= $td ?>padding-left:12px;font-size:14px;line-height:1.4;"><a href="<?= e($link) ?>" style="color:#1F1F2B;text-decoration:none;font-weight:bold;"><?= e($it['name']) ?></a>
      <?php if ($opt !== ''): ?><br><span style="font-size:13px;color:#6B6B7B;"><?= e($opt) ?></span><?php endif; ?>
      <br><span style="font-size:13px;color:#6B6B7B;">Qty <?= (int)$it['qty'] ?></span></td>
    <td valign="top" align="right" style="<?= $td ?>font-size:14px;font-weight:bold;white-space:nowrap;"><?= e(naira($it['line'])) ?></td>
  </tr>
<?php endforeach; ?>
<?php if ($more > 0): ?>
  <tr><td colspan="3" style="padding:12px 0;font-family:<?= EMAIL_FONT ?>;font-size:14px;color:#6B6B7B;">&hellip;and <?= (int)$more ?> more <?= $more === 1 ? 'item' : 'items' ?></td></tr>
<?php endif; ?>
  <tr><td colspan="2" style="padding:14px 0 0 0;font-family:<?= EMAIL_FONT ?>;font-size:18px;font-weight:bold;">Cart total</td>
      <td align="right" style="padding:14px 0 0 0;font-family:<?= EMAIL_FONT ?>;font-size:18px;font-weight:bold;white-space:nowrap;"><?= e(naira($d['total'])) ?></td></tr>
</table>

<p style="margin:30px 0 0 0;"><?= email_button($d['cart_url'], 'Return to Your Cart') ?></p>
<p style="margin:20px 0 0 0;font-size:13px;color:#6B6B7B;text-align:center;">Popular items can sell out, and we cannot hold stock for unpaid carts.</p>
