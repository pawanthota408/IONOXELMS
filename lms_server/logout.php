<?php
session_start();

// ✅ Destroy all session data
$_SESSION = [];
session_unset();
session_destroy();

// ✅ Optionally clear cookies (if you used "remember me")
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 36000, '/');
}

// ✅ Redirect to login page
header("Location: index.php");
exit();
?>
