<?php
/**
 * ShopVerse - tools/create-admin.php   (command line only)
 * Create a new admin or reset an admin's password. Use this to replace the demo admin before launch.
 *
 *   php tools/create-admin.php you@yourdomain.com "Your Name"            (prompts for the password)
 *   php tools/create-admin.php you@yourdomain.com "Your Name" 'Pass1234!x'
 *
 * Password rules: 10+ characters with letters and numbers. DELETE the tools/ folder when your site is live.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../includes/functions.php';

[$script, $email, $name, $pass] = array_pad($argv, 4, null);
$email = mb_strtolower(trim((string)$email));
if (!valid_email($email) || !$name) {
    fwrite(STDERR, "Usage: php tools/create-admin.php email \"Full Name\" [password]\n");
    exit(1);
}
if ($pass === null) {
    echo 'Password (10+ chars, letters and numbers): ';
    if (strncasecmp(PHP_OS, 'WIN', 3) !== 0) system('stty -echo');
    $pass = trim((string)fgets(STDIN));
    if (strncasecmp(PHP_OS, 'WIN', 3) !== 0) { system('stty echo'); echo "\n"; }
}
if (strlen($pass) < 10 || strlen($pass) > 72 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass) || $pass === 'Admin@12345') {
    fwrite(STDERR, "Password must be 10-72 characters with letters and numbers (and not the demo password).\n");
    exit(1);
}
$hash = password_hash($pass, PASSWORD_DEFAULT);
$st = db()->prepare('SELECT id FROM admins WHERE email = ?');
$st->execute([$email]);
if ($id = $st->fetchColumn()) {
    db()->prepare('UPDATE admins SET password_hash = ?, name = ?, is_active = 1 WHERE id = ?')->execute([$hash, $name, $id]);
    echo "Updated admin #$id ($email). Password reset.\n";
} else {
    db()->prepare("INSERT INTO admins (name, email, password_hash, role) VALUES (?, ?, ?, 'superadmin')")->execute([$name, $email, $hash]);
    echo "Created admin $email.\n";
}
echo "Tip: you can now disable the demo admin (admin@shopverse.ng) from the database or by resetting its password.\n";
