<?php
// ============================
// ENVIRONMENT
// ============================
define('APP_DEBUG', false);

// ============================
// DATABASE CONFIGURATION
// ============================
define('DB_HOST', 'localhost');
define('DB_USER', 'u588459601_ionoxe');
define('DB_PASS', 'Saidurga@43');           // <-- rotate this — it was exposed
define('DB_NAME', 'u588459601_ionoxe');
define('DB_CHARSET', 'utf8mb4');

// ============================
// DATABASE CONNECTION (mysqli)
// ============================
mysqli_report(MYSQLI_REPORT_OFF);           // Handle errors ourselves

$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_errno) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        "status"  => "error",
        "message" => APP_DEBUG
            ? "Database connection failed: " . $conn->connect_error
            : "Database connection failed"
    ]);
    exit;
}

$conn->set_charset(DB_CHARSET);

// ============================
// SESSION SECURITY
// ============================
if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite', 'Lax');
    if ($secure) {
        ini_set('session.cookie_secure', 1);
    }

    session_start();
}