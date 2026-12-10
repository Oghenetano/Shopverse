<?php
/**
 * ShopVerse - templates/emails/_layout.php
 * Branded 600px email shell: header (logo), content, footer (support, address, socials).
 * Available: $subject, $preheader, $content (HTML from the template), $d (template data).
 * Table-based layout + inline CSS so it renders in Gmail, Outlook and Apple Mail.
 * Mobile: the <style> block below collapses it to full width on small screens.
 */
$font = EMAIL_FONT;
$footerNote = $d['footer_note'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<title><?= e($subject) ?></title>
<style>
  body { margin:0; padding:0; -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%; }
  table { border-collapse:collapse; }
  img { border:0; line-height:100%; outline:none; text-decoration:none; -ms-interpolation-mode:bicubic; }
  a { color:#C2410C; }
  @media only screen and (max-width:620px) {
    .wrap { width:100% !important; max-width:100% !important; }
    .px   { padding-left:18px !important; padding-right:18px !important; }
    .stack { display:block !important; width:100% !important; padding-left:0 !important; padding-right:0 !important; }
    .stack-gap { padding-bottom:16px !important; }
    .hide-sm { display:none !important; }
  }
</style>
</head>
<body style="margin:0;padding:0;background:#F5F5F7;">
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;"><?= e($preheader) ?><?= str_repeat('&nbsp;&zwnj;', 40) ?></div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F5F5F7">
<tr><td align="center" style="padding:24px 10px;">

  <table role="presentation" class="wrap" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;">
    <!-- header -->
    <tr><td class="px" bgcolor="#FFFFFF" style="padding:22px 28px;border-radius:12px 12px 0 0;">
      <a href="<?= e(url()) ?>" target="_blank"><img src="<?= e(asset('images/email-logo.png')) ?>" width="170" height="39" alt="<?= e(SITE_NAME) ?>" style="display:block;width:170px;height:39px;"></a>
    </td></tr>
    <tr><td bgcolor="#F68B1E" style="height:4px;font-size:0;line-height:0;">&nbsp;</td></tr>

    <!-- body -->
    <tr><td class="px" bgcolor="#FFFFFF" style="padding:30px 28px 34px 28px;font-family:<?= $font ?>;font-size:15px;line-height:1.55;color:#1F1F2B;">
      <?= $content ?>
    </td></tr>

    <!-- footer -->
    <tr><td class="px" bgcolor="#1F1F2B" style="padding:26px 28px;border-radius:0 0 12px 12px;font-family:<?= $font ?>;font-size:13px;line-height:1.6;color:#C9C9D4;">
      <p style="margin:0 0 10px 0;color:#FFFFFF;font-size:15px;font-weight:bold;">Need help?</p>
      <p style="margin:0 0 12px 0;">
        Call <a href="tel:<?= e(preg_replace('/\s+/', '', CONTACT_PHONE)) ?>" style="color:#F68B1E;text-decoration:none;"><?= e(CONTACT_PHONE) ?></a><br>
        WhatsApp <a href="https://wa.me/<?= e(CONTACT_WHATSAPP) ?>" style="color:#F68B1E;text-decoration:none;">chat with us</a><br>
        Email <a href="mailto:<?= e(CONTACT_EMAIL) ?>" style="color:#F68B1E;text-decoration:none;"><?= e(CONTACT_EMAIL) ?></a><br>
        <?= e(CONTACT_HOURS) ?>
      </p>
      <p style="margin:0 0 12px 0;">
        <a href="<?= e(SOCIAL_FACEBOOK) ?>" style="color:#FFFFFF;text-decoration:underline;">Facebook</a> &nbsp;&bull;&nbsp;
        <a href="<?= e(SOCIAL_INSTAGRAM) ?>" style="color:#FFFFFF;text-decoration:underline;">Instagram</a> &nbsp;&bull;&nbsp;
        <a href="<?= e(SOCIAL_X) ?>" style="color:#FFFFFF;text-decoration:underline;">X</a> &nbsp;&bull;&nbsp;
        <a href="<?= e(SOCIAL_TIKTOK) ?>" style="color:#FFFFFF;text-decoration:underline;">TikTok</a>
      </p>
      <p style="margin:0;font-size:12px;color:#9A9AAA;"><?= e(SITE_NAME) ?> &middot; <?= e(CONTACT_ADDRESS) ?><?php if ($footerNote !== ''): ?><br><?= e($footerNote) ?><?php endif; ?></p>
    </td></tr>
  </table>

</td></tr>
</table>
</body>
</html>
