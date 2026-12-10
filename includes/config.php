<?php
/**
 * ShopVerse - includes/config.php
 * Central configuration. EDIT THIS FILE for local vs live hosting.
 * Never commit real secret keys to a public repository.
 */

if (!defined('SHOPVERSE')) {
    define('SHOPVERSE', true);
}

/* ------------------------------------------------------------------
 | ENVIRONMENT
 | 'development' shows errors on screen; 'production' hides them and logs.
 ------------------------------------------------------------------ */
define('APP_ENV', 'development');          // change to 'production' when live

/* ------------------------------------------------------------------
 | SITE
 | SITE_URL has NO trailing slash.
 |   Local (XAMPP):  http://localhost/shopverse
 |   Live  (cPanel): https://yourdomain.com
 ------------------------------------------------------------------ */
define('SITE_NAME', 'ShopVerse');
define('SITE_URL', 'http://localhost/shopverse');
define('BASE_PATH', dirname(__DIR__));      // filesystem path to project root
define('CURRENCY', 'NGN');
define('SV_CURRENCY_SYMBOL', '₦');
define('TIMEZONE', 'Africa/Lagos');

/* ------------------------------------------------------------------
 | PAYSTACK (primary gateway)
 | Get keys: Paystack Dashboard > Settings > API Keys & Webhooks
 | Replace the placeholders below with your own keys. Never commit real keys.
 ------------------------------------------------------------------ */
define('PAYSTACK_PUBLIC_KEY', 'YOUR_PAYSTACK_PUBLIC_KEY_HERE');
define('PAYSTACK_SECRET_KEY', 'YOUR_PAYSTACK_SECRET_KEY_HERE');
// ---- LIVE KEYS (swap in your live keys when launching) ----
// define('PAYSTACK_PUBLIC_KEY', 'YOUR_PAYSTACK_LIVE_PUBLIC_KEY_HERE');
// define('PAYSTACK_SECRET_KEY', 'YOUR_PAYSTACK_LIVE_SECRET_KEY_HERE');
define('PAYSTACK_BASE_URL', 'https://api.paystack.co');
define('PAYSTACK_CALLBACK_URL', SITE_URL . '/payment-callback.php');

/* ------------------------------------------------------------------
 | FLUTTERWAVE (fallback gateway)
 ------------------------------------------------------------------ */
define('FLUTTERWAVE_ENABLED', false);       // set true to show as fallback
define('FLUTTERWAVE_PUBLIC_KEY', 'YOUR_FLUTTERWAVE_PUBLIC_KEY_HERE');
define('FLUTTERWAVE_SECRET_KEY', 'YOUR_FLUTTERWAVE_SECRET_KEY_HERE');
define('FLUTTERWAVE_BASE_URL', 'https://api.flutterwave.com/v3');

/* ------------------------------------------------------------------
 | SHIPPING & CHECKOUT RULES
 ------------------------------------------------------------------ */
define('FREE_SHIPPING_THRESHOLD', 50000);   // ₦ - orders ABOVE this ship free
define('COD_SURCHARGE', 500);               // ₦ - added for Cash on Delivery (0 to disable)
define('WELCOME_DISCOUNT_PERCENT', 10);     // welcome email code value
define('ABANDONED_CART_HOURS', 24);         // cron sends reminder after this many hours
define('ITEMS_PER_PAGE', 12);

/* ------------------------------------------------------------------
 | BANK TRANSFER DETAILS (shown at checkout when "Bank Transfer" chosen)
 ------------------------------------------------------------------ */
define('BANK_NAME', 'Your Bank Name');
define('BANK_ACCOUNT_NAME', 'ShopVerse Nigeria Ltd');
define('BANK_ACCOUNT_NUMBER', '0123456789');

/* ------------------------------------------------------------------
 | EMAIL (PHPMailer SMTP)
 | Local/testing: Gmail SMTP with an "App Password" (Google Account >
 |   Security > 2-Step Verification > App passwords).
 | Live cPanel : create orders@yourdomain.com and use
 |   host = mail.yourdomain.com, port 465, encryption 'ssl'.
 ------------------------------------------------------------------ */
define('MAIL_ENABLED', true);
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_ENCRYPTION', 'tls');           // 'tls' (587) or 'ssl' (465)
define('MAIL_USERNAME', 'YOUR_GMAIL_ADDRESS_HERE');
define('MAIL_PASSWORD', 'YOUR_GMAIL_APP_PASSWORD_HERE');
define('MAIL_FROM_EMAIL', 'orders@shopverse.ng');
define('MAIL_FROM_NAME', 'ShopVerse');
define('MAIL_REPLY_TO', 'support@shopverse.ng');
define('MAIL_TIMEOUT', 10);                // seconds to wait for the SMTP server, so a mail problem never stalls checkout

/* ------------------------------------------------------------------
 | CONTACT INFO (header, footer, emails, contact page)
 ------------------------------------------------------------------ */
define('CONTACT_PHONE', '+234 800 000 0000');
define('CONTACT_WHATSAPP', '2348000000000'); // digits only, with country code
define('CONTACT_EMAIL', 'support@shopverse.ng');
define('CONTACT_ADDRESS', '12 Allen Avenue, Ikeja, Lagos, Nigeria');
define('CONTACT_HOURS', 'Mon-Sat, 8am - 6pm (WAT)');
// Map on contact.php (OpenStreetMap, no API key). Find your coordinates at openstreetmap.org (right-click > Show address).
define('CONTACT_MAP_LAT', 6.6018);
define('CONTACT_MAP_LNG', 3.3515);
define('SOCIAL_FACEBOOK', 'https://facebook.com/shopverse');
define('SOCIAL_INSTAGRAM', 'https://instagram.com/shopverse');
define('SOCIAL_X', 'https://x.com/shopverse');
define('SOCIAL_TIKTOK', 'https://tiktok.com/@shopverse');

/* ------------------------------------------------------------------
 | UPLOADS (admin product images)
 ------------------------------------------------------------------ */
define('UPLOAD_DIR', BASE_PATH . '/assets/images/products/');
define('UPLOAD_MAX_BYTES', 3 * 1024 * 1024); // 3 MB
define('UPLOAD_ALLOWED_MIME', ['image/jpeg', 'image/png', 'image/webp']);

/* ------------------------------------------------------------------
 | SECURITY
 | CRON_KEY protects cron endpoints (abandoned-cart reminders).
 | Generate a long random string for live use.
 ------------------------------------------------------------------ */
define('CRON_KEY', 'YOUR_CRON_KEY_HERE');

/* ------------------------------------------------------------------
 | PHP RUNTIME SETTINGS
 ------------------------------------------------------------------ */
date_default_timezone_set(TIMEZONE);
mb_internal_encoding('UTF-8');

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', BASE_PATH . '/error_log.txt');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}