<?php
session_start();

/* =============================
   AUTH CHECK
============================= */
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

/* =============================
   ROLE CHECK
============================= */
if ($_SESSION['role'] !== 'MANAGER') {
    echo "Access Denied";
    exit;
}

$name = $_SESSION['name'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manager Dashboard</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<script src="https://cdn.tailwindcss.com"></script>

</head>

<body class="bg-gray-100">

<!-- HEADER -->
<div class="bg-indigo-600 text-white p-4 flex justify-between items-center">
    <h1 class="text-lg font-semibold">Manager Dashboard</h1>

    <div class="flex items-center gap-4">
        <span>Welcome, <?= htmlspecialchars($name) ?></span>

        <a href="logout.php"
           class="bg-white text-indigo-600 px-3 py-1 rounded text-sm font-medium hover:bg-gray-200">
           Logout
        </a>
    </div>
</div>

<!-- MAIN CONTENT -->
<div class="p-6">

    <!-- STATS -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

        <div class="bg-white p-5 rounded shadow">
            <h2 class="text-sm text-gray-500">Total Employees</h2>
            <p class="text-2xl font-bold mt-2">120</p>
        </div>

        <div class="bg-white p-5 rounded shadow">
            <h2 class="text-sm text-gray-500">Active Projects</h2>
            <p class="text-2xl font-bold mt-2">8</p>
        </div>

        <div class="bg-white p-5 rounded shadow">
            <h2 class="text-sm text-gray-500">Pending Tasks</h2>
            <p class="text-2xl font-bold mt-2">23</p>
        </div>

    </div>

    <!-- QUICK ACTIONS -->
    <div class="mt-8">
        <h2 class="text-lg font-semibold mb-4">Quick Actions</h2>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

            <a href="#" class="bg-indigo-500 text-white p-4 rounded shadow hover:bg-indigo-600">
                Manage Team
            </a>

            <a href="#" class="bg-green-500 text-white p-4 rounded shadow hover:bg-green-600">
                Assign Tasks
            </a>

            <a href="#" class="bg-yellow-500 text-white p-4 rounded shadow hover:bg-yellow-600">
                View Reports
            </a>

        </div>
    </div>

</div>

</body>
</html>