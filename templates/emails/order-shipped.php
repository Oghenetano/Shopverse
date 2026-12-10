<?php
/** Template: order shipped. Data: $d = email_order_context(). */
$o = $d['order']; $items = $d['items'];
$subject   = 'Your order ' . $o['order_number'] . ' is on its way';
$preheader = 'Good news! Estimated delivery: ' . $o['estimated_delivery'] . '.';

$text = implode("\n", [
    'Hi ' . $d['first_name'] . ',', '',
    'Good news! Your order ' . $o['order_number'] . ' has shipped and is on its way to you.', '',
    'Estimated delivery: ' . $o['estimated_delivery'],
    'Delivering to: ' . $o['customer_name'] . ', ' . $o['shipping_address'] . ', ' . $o['shipping_city'] . ', ' . $o['shipping_state'],
    $o['payment_method'] === 'cod' ? 'Please have ' . naira($o['total']) . ' ready to pay in cash on delivery.' : '', '',
    'IN THIS PACKAGE', email_items_text($items), '',
    'Track your order: ' . $d['track_url'],
]);
$cell = 'font-family:' . EMAIL_FONT . ';font-size:14px;line-height:1.55;color:#1F1F2B;';
?>
<h1 style="margin:0 0 6px 0;font-family:<?= EMAIL_FONT ?>;font-size:24px;line-height:1.25;color:#1F1F2B;">Your order is on its way</h1>
<p style="margin:0 0 18px 0;">Hi <?= e($d['first_name']) ?>,</p>
<p style="margin:0 0 20px 0;">Good news! Order <strong><?= e($o['order_number']) ?></strong> has shipped and is heading to you.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F5F5F7" style="background:#F5F5F7;border-radius:10px;margin-bottom:22px;">
  <tr><td style="padding:16px 18px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
      <td class="stack stack-gap" valign="top" style="<?= $cell ?>padding-right:16px;"><?= email_label('Estimated delivery') ?><strong style="font-size:16px;"><?= e($o['estimated_delivery']) ?></strong></td>
      <td class="stack" valign="top" style="<?= $cell ?>"><?= email_label('Delivering to') ?><?= e($o['customer_name']) ?><br><?= e($o['shipping_address']) ?>, <?= e($o['shipping_city']) ?>, <?= e($o['shipping_state']) ?></td>
    </tr></table>
  </td></tr>
</table>

<?php if ($o['payment_method'] === 'cod'): ?>
<p style="margin:0 0 20px 0;padding:12px 16px;background:#FFF4E5;border-radius:8px;"><strong>Pay on delivery:</strong> please have <?= e(naira($o['total'])) ?> ready in cash for the rider.</p>
<?php endif; ?>

<?= email_label('In this package') ?>
<?= email_items_table($items) ?>

<p style="margin:30px 0 0 0;"><?= email_button($d['track_url'], 'Track Your Order') ?></p>
