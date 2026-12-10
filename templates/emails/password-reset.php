<?php
/** Template: password reset link. Data: first_name, link. */
$subject   = 'Reset your ' . SITE_NAME . ' password';
$preheader = 'This link expires in 1 hour.';
$text = implode("\n", [
    'Hi ' . $d['first_name'] . ',', '',
    'We received a request to reset your ' . SITE_NAME . ' password. Use the link below. It expires in 1 hour and works once:', '',
    $d['link'], '',
    'If you did not ask for this, you can ignore this email. Your password will not change.',
]);
?>
<h1 style="margin:0 0 6px 0;font-family:<?= EMAIL_FONT ?>;font-size:24px;line-height:1.25;color:#1F1F2B;">Reset your password</h1>
<p style="margin:0 0 18px 0;">Hi <?= e($d['first_name']) ?>,</p>
<p style="margin:0 0 24px 0;">We received a request to reset the password on your <?= e(SITE_NAME) ?> account. This link expires in <strong>1 hour</strong> and can be used once.</p>
<p style="margin:0 0 24px 0;"><?= email_button($d['link'], 'Choose a New Password') ?></p>
<p style="margin:0 0 6px 0;font-size:13px;color:#6B6B7B;">Button not working? Copy this link into your browser:</p>
<p style="margin:0 0 22px 0;font-size:12px;word-break:break-all;"><a href="<?= e($d['link']) ?>"><?= e($d['link']) ?></a></p>
<p style="margin:0;padding:12px 16px;background:#F5F5F7;border-radius:8px;font-size:13px;color:#6B6B7B;">If you did not request this, you can safely ignore this email. Your password will not change.</p>
