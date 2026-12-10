<?php
/** Template: order delivered. Data: $d = email_order_context(). */
$o = $d['order']; $items = $d['items'];
$subject   = 'Delivered: your order ' . $o['order_number'];
$preheader = 'Your order has arrived. How did we do?';

$reviewable = array_slice(array_values(array_filter($items, fn($i) => !empty($i['slug']))), 0, 3);

$t = ['Hi ' . $d['first_name'] . ',', '', 'Your order ' . $o['order_number'] . ' has been delivered. We hope you love it!', ''];
if ($reviewable) {
    $t[] = 'Tell other shoppers what you think:';
    foreach ($reviewable as $it) $t[] = '- ' . $it['product_name'] . ': ' . url('product-details.php?slug=' . urlencode($it['slug']) . '#reviews');
    $t[] = '';
}
$t[] = 'Something not right? You can return items within 7 days of delivery. Contact us: ' . CONTACT_EMAIL . ' or WhatsApp https://wa.me/' . CONTACT_WHATSAPP;
$text = implode("\n", $t);
?>
<h1 style="margin:0 0 6px 0;font-family:<?= EMAIL_FONT ?>;font-size:24px;line-height:1.25;color:#1F1F2B;">Your order has been delivered</h1>
<p style="margin:0 0 18px 0;">Hi <?= e($d['first_name']) ?>,</p>
<p style="margin:0 0 20px 0;">Order <strong><?= e($o['order_number']) ?></strong> has arrived. We hope you love your purchase!</p>

<?= email_items_table($items) ?>

<?php if ($reviewable): ?>
<p style="margin:28px 0 8px 0;font-size:17px;font-weight:bold;">How did we do?</p>
<p style="margin:0 0 14px 0;color:#6B6B7B;">Your review helps other shoppers. It only takes a minute.</p>
<?php foreach ($reviewable as $it): ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:8px;border:1px solid #E6E6EC;border-radius:8px;">
  <tr>
    <td style="padding:10px 14px;font-family:<?= EMAIL_FONT ?>;font-size:14px;"><?= e($it['product_name']) ?></td>
    <td align="right" style="padding:10px 14px;"><a href="<?= e(url('product-details.php?slug=' . urlencode($it['slug']) . '#reviews')) ?>" style="font-family:<?= EMAIL_FONT ?>;font-size:14px;font-weight:bold;color:#C2410C;">Write a review</a></td>
  </tr>
</table>
<?php endforeach; ?>
<?php endif; ?>

<p style="margin:24px 0 0 0;padding:12px 16px;background:#F5F5F7;border-radius:8px;font-size:13px;color:#6B6B7B;">Something not right? You can return items within 7 days of delivery. Reply to this email or message us on WhatsApp and we will sort it out.</p>
<p style="margin:26px 0 0 0;"><?= email_button(url('products.php'), 'Continue Shopping') ?></p>
