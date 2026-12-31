<?php
// ============================
// ALLOW SAFE ACCESS (FIXED)
// ============================
if (!defined('ACCESS')) {
    define('ACCESS', true);
}

// ============================
// ERROR HANDLING (IMPORTANT FOR WHATSAPP)
// ============================
error_reporting(0);
ini_set('display_errors', 0);
http_response_code(200);

// ============================
// DATABASE CONFIGURATION
// ============================
define('DB_HOST', 'localhost');
define('DB_USER', 'u588459601_ionoxe');
define('DB_PASS', 'Saidurga@43');
define('DB_NAME', 'u588459601_ionoxe');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);

    // ❌ DO NOT STOP PAGE (important)
    $conn = null;
} else {
    $conn->set_charset("utf8mb4");
}

// ============================
// SMTP CONFIGURATION
// ============================
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_USER', 'ionoxetech@gmail.com');
define('SMTP_PASS', 'hsewiqwlatefgcpc');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls');

// ============================
// SITE CONFIGURATION
// ============================
define('SITE_NAME', 'IONOXE TECH SOLUTIONS LMS');
define('SITE_URL', 'https://ionox.in/lms/');
define('RESET_TOKEN_EXPIRY', '+1 hour');

// ============================
// SECURITY SETTINGS
// ============================
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);
    session_start();
}
?>