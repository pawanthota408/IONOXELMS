<?php
define('ACCESS', true); // This allows included files to run
session_start();
require_once "config.php";

error_reporting(E_ALL);
ini_set('display_errors', 1);

$show_form = false;
$error = '';
$success = '';

if (isset($_GET['token'])) {
    $token = trim($_GET['token']);

    // Look up user by token
    $stmt = $conn->prepare("SELECT id, password_reset_expires FROM students WHERE password_reset_token=? LIMIT 1");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user) {
        $expires = strtotime($user['password_reset_expires']);
        if ($expires && $expires > time()) {
            $show_form = true;

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $new_password = $_POST['new_password'] ?? '';
                $confirm_password = $_POST['confirm_password'] ?? '';

                if (empty($new_password) || strlen($new_password) < 8) {
                    $error = "Password must be at least 8 characters long.";
                } elseif ($new_password !== $confirm_password) {
                    $error = "Passwords do not match.";
                } else {
                    $password_hash = password_hash($new_password, PASSWORD_DEFAULT);

                    $stmt = $conn->prepare("UPDATE students SET password=?, password_reset_token=NULL, password_reset_expires=NULL WHERE id=?");
                    $stmt->bind_param("si", $password_hash, $user['id']);
                    $stmt->execute();
                    $stmt->close();

                    $success = "Your password has been reset successfully. You can now <a href='index.php' class='underline text-indigo-700 hover:text-indigo-900'>log in</a>.";
                    $show_form = false;
                }
            }
        } else {
            $error = "This password reset link has expired. Please request a new one.";
        }
    } else {
        $error = "Invalid password reset token.";
    }
} else {
    $error = "No password reset token provided.";
}
?>

<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Reset Password | Ionoxe Tech Solutions</title>

  <script src="https://cdn.tailwindcss.com"></script>

  <style>
    body, html {
      height: 100%;
    }
    .container {
      max-width: 400px;
      margin: auto;
      background: white;
      padding: 2.5rem 2rem;
      border-radius: 1rem;
      box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }
    input:focus {
      outline: none;
      border-color: #4f46e5;
      box-shadow: 0 0 0 3px rgba(79,70,229,0.3);
    }
    .btn-primary {
      background-color: #4f46e5;
      color: white;
      font-weight: 600;
      width: 100%;
      padding: 0.75rem 1rem;
      border-radius: 0.5rem;
      border: none;
      transition: background-color 0.3s ease;
    }
    .btn-primary:hover {
      background-color: #4338ca;
    }
    .alert-error {
      background-color: #fee2e2;
      color: #b91c1c;
      padding: 1rem;
      border-radius: 0.5rem;
      margin-bottom: 1rem;
      font-weight: 600;
    }
    .alert-success {
      background-color: #d1fae5;
      color: #166534;
      padding: 1rem;
      border-radius: 0.5rem;
      margin-bottom: 1rem;
      font-weight: 600;
    }
  </style>
</head>
<body class="flex items-center justify-center min-h-full">

  <main class="container" role="main" aria-labelledby="pageTitle">

    <h1 id="pageTitle" class="text-3xl font-bold text-gray-800 mb-6 text-center">Reset Your Password</h1>

    <?php if ($error): ?>
      <div class="alert-error" role="alert" tabindex="0"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="alert-success" role="alert"><?= $success ?></div>
    <?php endif; ?>

    <?php if ($show_form): ?>
      <form method="POST" novalidate class="space-y-6" aria-describedby="passwordHelp">
        <div>
          <label for="new_password" class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
          <input type="password" id="new_password" name="new_password" required minlength="8"
            class="w-full border px-4 py-3 rounded-lg text-gray-700" aria-describedby="passwordHelp" aria-required="true" />
          <p id="passwordHelp" class="mt-1 text-xs text-gray-500">Password must be at least 8 characters.</p>
        </div>
        <div>
          <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password</label>
          <input type="password" id="confirm_password" name="confirm_password" required minlength="8"
            class="w-full border px-4 py-3 rounded-lg text-gray-700" aria-required="true" />
        </div>

        <button type="submit" class="btn-primary" aria-label="Reset Password">Reset Password</button>
      </form>
    <?php endif; ?>

  </main>

</body>
</html>
