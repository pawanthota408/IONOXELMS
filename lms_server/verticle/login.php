<?php
session_start();
require_once "config.php";

/* =============================
   ERROR REPORTING (DEV ONLY)
============================= */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$error = "";

/* =============================
   LOGIN HANDLER
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = trim($_POST['email'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = "Email and password are required";
    } else {

        $stmt = $conn->prepare("
            SELECT 
                id,
                emp_id,
                name,
                email,
                password,
                role
            FROM users
            WHERE email = ?
              AND status = 1
              AND active = 1
            LIMIT 1
        ");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res && $res->num_rows === 1) {

            $user       = $res->fetch_assoc();
            $dbPassword = $user['password'];
            $loginOK    = false;

            /* =============================
               PASSWORD VERIFICATION
            ============================== */

            // ✅ Secure password (password_hash)
            if (password_verify($password, $dbPassword)) {
                $loginOK = true;

                // Rehash if needed
                if (password_needs_rehash($dbPassword, PASSWORD_DEFAULT)) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $up = $conn->prepare("UPDATE users SET password=? WHERE id=?");
                    $up->bind_param("si", $newHash, $user['id']);
                    $up->execute();
                }
            }

            // 🔁 Old MD5 password → auto upgrade
            elseif (strlen($dbPassword) === 32 && md5($password) === $dbPassword) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $up = $conn->prepare("UPDATE users SET password=? WHERE id=?");
                $up->bind_param("si", $newHash, $user['id']);
                $up->execute();

                $loginOK = true;
            }

            /* =============================
               LOGIN SUCCESS
            ============================== */
            if ($loginOK) {

                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['emp_id']  = $user['emp_id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = $user['role'];

                /* =============================
                   ROLE-BASED REDIRECT
                ============================== */

                $roleRedirect = [
                    'DIRECTOR'     => 'admin/admin_dashboard.php',
                    'CEO'          => 'admin/admin_dashboard.php',
                    'COO'          => 'admin/admin_dashboard.php',
                    'HR'           => '../hr_dashboard.php',
                    'MANAGER'      => 'manager/manager_dashboard.php',
                    'TEAM LEADER'  => '../teamleader_dashboard.php',
                    'EMPLOYEE'     => '../employee_dashboard.php'
                ];

                $redirect = $roleRedirect[$user['role']] ?? 'login.php';

                header("Location: " . $redirect);
                exit;
            }
        }

        $error = "Invalid email or password";
    }
}
?>

<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
<meta charset="UTF-8">
<title>Sign In | Ionoxe LMS</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">

<style>
    body { font-family: 'Inter', sans-serif; }
</style>
</head>

<body class="h-full flex flex-col justify-center py-12 sm:px-6 lg:px-8">

<div class="sm:mx-auto sm:w-full sm:max-w-md">
    <div class="flex justify-center">
        <img src="https://ionox.ct.ws/red-logo.png" class="h-10 w-auto rounded" alt="Ionoxe LMS">
    </div>

    <h2 class="mt-6 text-center text-2xl font-bold text-slate-900">
        Sign in to your account
    </h2>
    <p class="mt-2 text-center text-sm text-slate-600">
        Secure login with encrypted passwords
    </p>
</div>

<div class="mt-10 sm:mx-auto sm:w-full sm:max-w-[480px]">
    <div class="bg-white px-6 py-12 shadow-sm border border-slate-200 sm:rounded-xl sm:px-12">

        <form class="space-y-6" method="POST">

            <?php if ($error): ?>
            <div class="rounded-md bg-red-50 p-4 border border-red-200">
                <p class="text-sm text-red-700 font-medium">
                    <?= htmlspecialchars($error) ?>
                </p>
            </div>
            <?php endif; ?>

            <div>
                <label class="block text-sm font-medium text-slate-900">Email</label>
                <input name="email" type="email" required
                       class="mt-2 block w-full rounded-md border-0 py-2 px-3 text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600 sm:text-sm"
                       placeholder="admin@demo.com">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-900">Password</label>
                <input name="password" type="password" required
                       class="mt-2 block w-full rounded-md border-0 py-2 px-3 text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600 sm:text-sm">
            </div>

            <button type="submit"
                class="flex w-full justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow hover:bg-indigo-500 transition">
                Sign in
            </button>

        </form>
    </div>

    <p class="mt-10 text-center text-xs text-slate-500">
        &copy; <?= date('Y') ?> Ionoxe Tech Solutions. All rights reserved.
    </p>
</div>

</body>
</html>