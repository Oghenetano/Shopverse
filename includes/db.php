<?php
/**
 * ShopVerse - includes/db.php
 * PDO connection. Update these credentials for your environment.
 *
 *  LOCAL (XAMPP): host localhost, user root, password '' (empty), db shopverse
 *  LIVE  (cPanel): cPanel prefixes names, e.g. DB  = cpuser_shopverse
 *                                              USER = cpuser_svuser
 */
require_once __DIR__ . '/config.php';

define('DB_HOST', 'localhost');
define('DB_NAME', 'shopverse');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a shared PDO instance (created on first call).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+01:00'"); // Africa/Lagos (WAT)
    } catch (PDOException $e) {
        error_log('DB connection failed: ' . $e->getMessage());
        http_response_code(500);
        if (APP_ENV === 'development') {
            exit('Database connection failed: ' . htmlspecialchars($e->getMessage()));
        }
        exit('We are having technical difficulties. Please try again shortly.');
    }
    return $pdo;
}
