<?php
session_start();
require_once "config.php";

/* =============================
   ERROR REPORTING (DEV ONLY)
============================= */
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =============================
   SESSION + ROLE CHECK
============================= */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'DIRECTOR'
) {
    header("Location: ../login.php");
    exit;
}

/* =============================
   FETCH DASHBOARD DATA
============================= */
$totalStudents = 0;
$totalCourses = 0;
$totalEnrollments = 0;

try {
    if (isset($conn)) {
        $res1 = $conn->query("SELECT COUNT(*) AS total FROM students");
        if ($res1) $totalStudents = (int)$res1->fetch_assoc()['total'];

        $res2 = $conn->query("SELECT COUNT(*) AS total FROM courses");
        if ($res2) $totalCourses = (int)$res2->fetch_assoc()['total'];

        $res3 = $conn->query("SELECT COUNT(*) AS total FROM enrollments");
        if ($res3) $totalEnrollments = (int)$res3->fetch_assoc()['total'];
    }
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
<title>Dashboard | Ionoxe LMS</title>

<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="theme-color" content="#ffffff">

<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
    body { font-family: 'Inter', sans-serif; background-color: #f8fafc; -webkit-tap-highlight-color: transparent; }
    
    /* Hide Scrollbar */
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

    /* Safe Area Padding for Mobile */
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    .pt-safe { padding-top: env(safe-area-inset-top); }
</style>
</head>

<body class="bg-slate-50 text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
        <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-semibold tracking-tight text-white">Ionoxe LMS</span>
            </div>
        </div>
        <nav class="flex-1 overflow-y-auto no-scrollbar py-4 px-3 space-y-1">
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Overview</p>
            <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Dashboard</span>
            </a>
            
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Management</p>
            <a href="courses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="book-open" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Courses</span>
            </a>
            <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="users" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Students</span>
            </a>
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="calendar-check" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Attendance</span>
            </a>

            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Account</p>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
                <i data-lucide="user" class="w-5 h-5"></i>
                <span class="font-medium text-sm">My Profile</span>
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="../logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Sign Out</span>
            </a>
        </div>
    </aside>



    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        
        <header class="md:hidden bg-white/90 backdrop-blur-md border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40 pt-safe">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Overview</h1>
            </div>
            
            <div class="flex items-center gap-3">
                <button class="p-2 text-slate-500 active:bg-slate-100 rounded-full">
                    <i data-lucide="bell" class="w-6 h-6"></i>
                </button>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name'] ?? 'Admin') ?>&background=4f46e5&color=fff" 
                     class="w-8 h-8 rounded-full border border-slate-200" alt="Profile">
            </div>
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8">
            <h1 class="text-xl font-semibold text-slate-800">Dashboard Overview</h1>
            <div class="flex items-center gap-6">
                <div class="relative">
                    <i data-lucide="search" class="absolute left-3 top-2.5 w-4 h-4 text-slate-400"></i>
                    <input type="text" placeholder="Search..." class="pl-9 pr-4 py-2 border border-slate-300 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 w-64">
                </div>
                <button class="relative text-slate-500 hover:text-slate-700 transition">
                    <i data-lucide="bell" class="w-5 h-5"></i>
                    <span class="absolute top-0 right-0 block h-2 w-2 rounded-full bg-red-500 ring-2 ring-white"></span>
                </button>
                <div class="flex items-center gap-3 pl-6 border-l border-slate-200">
                    <div class="text-right">
                        <p class="text-sm font-medium text-slate-700"><?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></p>
                        <p class="text-xs text-slate-500">Super Admin</p>
                    </div>
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name'] ?? 'Admin') ?>&background=4f46e5&color=fff" class="w-9 h-9 rounded-full border shadow-sm">
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-4 pb-36 md:p-8 md:pb-8 no-scrollbar">
            
            <div class="max-w-7xl mx-auto space-y-6">
                
                <?php if (isset($dbError)): ?>
                <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl text-sm">
                    <strong>Error:</strong> <?= htmlspecialchars($dbError) ?>
                </div>
                <?php endif; ?>

                <div>
                    <h2 class="text-2xl font-bold text-slate-900">Hello, <?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?> 👋</h2>
                    <p class="text-slate-500 text-sm mt-1">Here is your daily activity update.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    
                    <div class="relative bg-white rounded-2xl p-5 shadow-sm border border-slate-200 hover:shadow-md transition">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Total Students</p>
                                <p class="text-3xl font-bold text-slate-900 mt-2"><?= $totalStudents ?></p>
                            </div>
                            <div class="p-3 bg-indigo-50 rounded-xl text-indigo-600">
                                <i data-lucide="users" class="w-6 h-6"></i>
                            </div>
                        </div>
                        <a href="students.php" class="absolute inset-0 z-10"></a>
                    </div>

                    <div class="relative bg-white rounded-2xl p-5 shadow-sm border border-slate-200 hover:shadow-md transition">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Active Courses</p>
                                <p class="text-3xl font-bold text-slate-900 mt-2"><?= $totalCourses ?></p>
                            </div>
                            <div class="p-3 bg-blue-50 rounded-xl text-blue-600">
                                <i data-lucide="book-open" class="w-6 h-6"></i>
                            </div>
                        </div>
                        <a href="courses.php" class="absolute inset-0 z-10"></a>
                    </div>

                    <div class="relative bg-white rounded-2xl p-5 shadow-sm border border-slate-200 hover:shadow-md transition">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Enrollments</p>
                                <p class="text-3xl font-bold text-slate-900 mt-2"><?= $totalEnrollments ?></p>
                            </div>
                            <div class="p-3 bg-emerald-50 rounded-xl text-emerald-600">
                                <i data-lucide="bar-chart-2" class="w-6 h-6"></i>
                            </div>
                        </div>
                        <a href="enrollments.php" class="absolute inset-0 z-10"></a>
                    </div>

                </div>

                <div class="md:hidden">
                    <h3 class="text-lg font-bold text-slate-900 mb-3">Quick Actions</h3>
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 divide-y divide-slate-100">
                        <a href="courses.php?action=create" class="flex items-center justify-between p-4 active:bg-slate-50 transition">
                            <div class="flex items-center gap-4">
                                <div class="p-2 bg-indigo-100 text-indigo-600 rounded-lg">
                                    <i data-lucide="plus-circle" class="w-5 h-5"></i>
                                </div>
                                <span class="font-medium text-slate-700">Add New Course</span>
                            </div>
                            <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                        </a>

                        <a href="students.php?action=add" class="flex items-center justify-between p-4 active:bg-slate-50 transition">
                            <div class="flex items-center gap-4">
                                <div class="p-2 bg-purple-100 text-purple-600 rounded-lg">
                                    <i data-lucide="user-plus" class="w-5 h-5"></i>
                                </div>
                                <span class="font-medium text-slate-700">Register Student</span>
                            </div>
                            <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                        </a>
                    </div>
                </div>

                <div class="hidden md:block mt-8">
                    <div class="bg-white border border-slate-200 rounded-xl shadow-sm">
                        <div class="px-6 py-4 border-b border-slate-200">
                            <h3 class="font-semibold text-slate-800">Quick Actions</h3>
                        </div>
                        <div class="p-6 grid grid-cols-4 gap-4">
                             <a href="courses.php?action=create" class="flex flex-col items-center justify-center p-6 border border-dashed border-slate-300 rounded-xl hover:bg-slate-50 hover:border-indigo-500 hover:text-indigo-600 transition group cursor-pointer">
                                <i data-lucide="plus-circle" class="w-8 h-8 text-slate-400 group-hover:text-indigo-600 mb-2"></i>
                                <span class="text-sm font-medium text-slate-600 group-hover:text-indigo-600">Add New Course</span>
                             </a>
                             <a href="students.php?action=add" class="flex flex-col items-center justify-center p-6 border border-dashed border-slate-300 rounded-xl hover:bg-slate-50 hover:border-indigo-500 hover:text-indigo-600 transition group cursor-pointer">
                                <i data-lucide="user-plus" class="w-8 h-8 text-slate-400 group-hover:text-indigo-600 mb-2"></i>
                                <span class="text-sm font-medium text-slate-600 group-hover:text-indigo-600">Register Student</span>
                             </a>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            
            <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="home" class="w-6 h-6 fill-current"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>

            <a href="courses.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 active:text-indigo-600">
                <i data-lucide="book-open" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Courses</span>
            </a>

            <div class="relative -top-5">
                <a href="profile.php" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                    <i data-lucide="circle-user" class="w-6 h-6"></i>
                </a>
            </div>

            <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 active:text-indigo-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Students</span>
            </a>

            <a href="../logout.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-red-500 active:text-red-600">
                <i data-lucide="log-out" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Logout</span>
            </a>

        </div>
    </nav>

<script>
    lucide.createIcons();
</script>

</body>
</html>