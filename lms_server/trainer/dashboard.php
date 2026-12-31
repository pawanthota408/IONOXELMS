<?php
// --- CONFIGURATION ---
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";
require_once __DIR__ . '/../includes/meet.php';
date_default_timezone_set('Asia/Kolkata');

// --- AUTH CHECK ---
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: index.php");
    exit;
}

$trainer_id = $_SESSION['user_id'];
$trainer_name = $_SESSION['name'] ?? 'Trainer';
$today = date('Y-m-d');
$now_time = date('H:i:s');

// --- 1. FETCH STATS ---
$total_batches = 0;
$classes_today_count = 0;
$total_assignments = 0;

try {
    $stmt = $conn->prepare("SELECT COUNT(DISTINCT batch_id) FROM training_schedules WHERE trainer_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $trainer_id);
        $stmt->execute();
        $total_batches = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
    }
} catch (Throwable $e) {
    $total_batches = 0;
}

try {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM training_schedules WHERE trainer_id = ? AND DATE(start_date) = ?");
    if ($stmt) {
        $stmt->bind_param("is", $trainer_id, $today);
        $stmt->execute();
        $classes_today_count = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
    }
} catch (Throwable $e) {
    $classes_today_count = 0;
}

try {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM assignments WHERE trainer_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $trainer_id);
        $stmt->execute();
        $total_assignments = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
    }
} catch (Throwable $e) {
    $total_assignments = 0;
}

// --- 2. FETCH SCHEDULES ---
$sql = "SELECT ts.*, b.batch_name, c.title as course_title 
        FROM training_schedules ts 
        LEFT JOIN batches b ON ts.batch_id = b.id 
        LEFT JOIN courses c ON ts.course_id = c.id 
        WHERE ts.trainer_id = ? AND DATE(ts.start_date) >= ?
        ORDER BY ts.start_date ASC, ts.start_time ASC";

$today_schedules = [];
$upcoming_schedules = [];

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("is", $trainer_id, $today);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $db_date = date('Y-m-d', strtotime($row['start_date']));
        $is_today = ($db_date === $today);

        $is_live = false;
        if ($is_today) {
            $start = $row['start_time'];
            $end = (!empty($row['end_time']) && $row['end_time'] != '00:00:00') ? $row['end_time'] : date('H:i:s', strtotime($start) + 3600);
            if ($now_time >= $start && $now_time <= $end) $is_live = true;

            $row['is_live'] = $is_live;
            $today_schedules[] = $row;
        } else {
            $upcoming_schedules[] = $row;
        }
    }
}
$upcoming_count = count($upcoming_schedules);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Trainer Dashboard | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
</style>
</head>

<body class="text-slate-900 h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <!-- Desktop Sidebar -->
    <aside class="hidden md:flex flex-col w-64 bg-white border-r border-slate-200 h-full z-20 shrink-0">
        <div class="h-16 flex items-center px-6 border-b border-slate-200">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded-lg shadow-sm" alt="Logo">
                <div>
                    <span class="text-base font-bold text-slate-900 block leading-tight">Ionoxe LMS</span>
                    <span class="text-[11px] font-semibold text-indigo-600 uppercase tracking-wider">Trainer Portal</span>
                </div>
            </div>
        </div>

        <nav class="flex-1 py-5 px-3 space-y-1 overflow-y-auto no-scrollbar">
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-100">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard
            </a>
            <a href="my_batches.php" class="flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition">
                <i data-lucide="users" class="w-5 h-5"></i> My Batches
            </a>
            <a href="assignments.php" class="flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition">
                <i data-lucide="clipboard-list" class="w-5 h-5"></i> Assignments
            </a>
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition">
                <i data-lucide="check-square" class="w-5 h-5"></i> Attendance
            </a>
            <a href="notes.php" class="flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition">
                <i data-lucide="file-text" class="w-5 h-5"></i> Study Notes
            </a>
            <a href="../meet/room.php?role=host&room=ionoxe-live-1" target="_blank" rel="noopener" class="flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-xl text-emerald-700 bg-emerald-50/70 hover:bg-emerald-100/80 border border-emerald-100 transition mt-2">
                <i data-lucide="video" class="w-5 h-5"></i> Ionoxe Meet
            </a>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition">
                <i data-lucide="user" class="w-5 h-5"></i> Profile
            </a>
        </nav>

        <div class="border-t border-slate-200 p-4">
            <a href="logout.php" class="flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-xl text-red-600 hover:bg-red-50 transition">
                <i data-lucide="log-out" class="w-5 h-5"></i> Sign Out
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col h-full relative overflow-hidden bg-slate-50">

        <!-- Mobile Header -->
        <header class="md:hidden bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40 shrink-0">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded-lg" alt="Logo">
                <div>
                    <h1 class="text-base font-bold text-slate-900 leading-tight">Trainer Dashboard</h1>
                    <p class="text-[11px] text-slate-500"><?= htmlspecialchars($trainer_name) ?></p>
                </div>
            </div>
            <a href="profile.php" class="w-9 h-9 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-700 font-bold border border-indigo-200">
                <?= strtoupper(substr($trainer_name, 0, 1)) ?>
            </a>
        </header>

        <div class="flex-1 overflow-y-auto p-4 pb-28 md:p-8 no-scrollbar space-y-6">

            <!-- Hero Welcome Banner -->
            <div class="bg-gradient-to-r from-indigo-600 via-violet-600 to-orange-500 rounded-2xl p-6 text-white shadow-md flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider bg-white/20 px-3 py-1 rounded-full mb-2">
                        <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Instructor Workspace
                    </span>
                    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight">Welcome back, <?= htmlspecialchars($trainer_name) ?></h1>
                    <p class="text-sm text-white/85 mt-1">Manage your live classes, assignments, attendance, and batches from one place.</p>
                </div>
                <div class="flex flex-wrap gap-2.5">
                    <a href="../meet/room.php?role=host&room=ionoxe-live-1" target="_blank" rel="noopener" class="inline-flex items-center gap-2 bg-white text-indigo-700 font-semibold text-sm px-4 py-2.5 rounded-xl shadow-sm hover:bg-indigo-50 transition">
                        <i data-lucide="video" class="w-4 h-4"></i> Start Ionoxe Meet
                    </a>
                    <a href="create_assignment.php" class="inline-flex items-center gap-2 bg-slate-900/30 hover:bg-slate-900/45 text-white border border-white/25 font-semibold text-sm px-4 py-2.5 rounded-xl transition">
                        <i data-lucide="plus-circle" class="w-4 h-4"></i> New Assignment
                    </a>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Today's Classes</p>
                        <p class="text-3xl font-extrabold text-indigo-600 mt-1"><?= $classes_today_count ?></p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                        <i data-lucide="calendar-clock" class="w-6 h-6"></i>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Active Batches</p>
                        <p class="text-3xl font-extrabold text-slate-900 mt-1"><?= $total_batches ?></p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center">
                        <i data-lucide="users" class="w-6 h-6"></i>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Assignments</p>
                        <p class="text-3xl font-extrabold text-orange-600 mt-1"><?= $total_assignments ?></p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center">
                        <i data-lucide="clipboard-list" class="w-6 h-6"></i>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Upcoming</p>
                        <p class="text-3xl font-extrabold text-emerald-600 mt-1"><?= $upcoming_count ?></p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                        <i data-lucide="calendar-days" class="w-6 h-6"></i>
                    </div>
                </div>
            </div>

            <!-- Quick Access Menu -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <a href="assignments.php" class="bg-white hover:border-indigo-300 border border-slate-200 rounded-xl p-4 flex items-center gap-3 shadow-sm transition">
                    <div class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                        <i data-lucide="clipboard-check" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">Assignments</p>
                        <p class="text-xs text-slate-500 truncate">Create &amp; grade</p>
                    </div>
                </a>
                <a href="attendance.php" class="bg-white hover:border-emerald-300 border border-slate-200 rounded-xl p-4 flex items-center gap-3 shadow-sm transition">
                    <div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <i data-lucide="check-square" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">Attendance</p>
                        <p class="text-xs text-slate-500 truncate">Mark daily log</p>
                    </div>
                </a>
                <a href="my_batches.php" class="bg-white hover:border-violet-300 border border-slate-200 rounded-xl p-4 flex items-center gap-3 shadow-sm transition">
                    <div class="w-9 h-9 rounded-lg bg-violet-50 text-violet-600 flex items-center justify-center shrink-0">
                        <i data-lucide="layers" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">My Batches</p>
                        <p class="text-xs text-slate-500 truncate">View students</p>
                    </div>
                </a>
                <a href="notes.php" class="bg-white hover:border-orange-300 border border-slate-200 rounded-xl p-4 flex items-center gap-3 shadow-sm transition">
                    <div class="w-9 h-9 rounded-lg bg-orange-50 text-orange-600 flex items-center justify-center shrink-0">
                        <i data-lucide="file-text" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">Study Notes</p>
                        <p class="text-xs text-slate-500 truncate">Share materials</p>
                    </div>
                </a>
            </div>

            <!-- Today's Schedule -->
            <div>
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-slate-900">Today's Schedule</h3>
                    <span class="text-xs font-semibold text-slate-500 bg-white px-3 py-1 rounded-full border border-slate-200"><?= date("l, d M Y") ?></span>
                </div>

                <?php if (!empty($today_schedules)): ?>
                    <div class="grid gap-4">
                        <?php foreach ($today_schedules as $s): ?>
                            <?php
                                $startStr = date('h:i A', strtotime($s['start_time']));
                                $endStr = (!empty($s['end_time']) && $s['end_time'] != '00:00:00') ? date('h:i A', strtotime($s['end_time'])) : '';
                                $timeDisplay = $startStr . ($endStr ? " - $endStr" : "");
                                $isLive = $s['is_live'];
                            ?>
                            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col md:flex-row gap-5 items-start md:items-center relative overflow-hidden group hover:border-indigo-300 transition-colors">
                                <?php if($isLive): ?>
                                    <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-red-500 animate-pulse"></div>
                                <?php else: ?>
                                    <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-indigo-500"></div>
                                <?php endif; ?>

                                <div class="flex-1 pl-2">
                                    <div class="flex items-center gap-2 mb-1.5">
                                        <span class="text-xs font-bold text-indigo-700 bg-indigo-50 px-2.5 py-0.5 rounded-md border border-indigo-100">
                                            <?= htmlspecialchars($s['batch_name'] ?? 'Batch') ?>
                                        </span>
                                        <?php if($isLive): ?>
                                            <span class="text-[10px] font-bold text-red-600 bg-red-50 px-2 py-0.5 rounded-md border border-red-100 flex items-center gap-1">
                                                <span class="w-1.5 h-1.5 bg-red-500 rounded-full animate-pulse"></span> LIVE NOW
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <h4 class="text-lg font-bold text-slate-900"><?= htmlspecialchars($s['course_title'] ?? 'Course Session') ?></h4>
                                    <p class="text-sm text-slate-500 mt-1 flex items-center gap-1.5">
                                        <i data-lucide="clock" class="w-4 h-4 text-slate-400"></i> <?= $timeDisplay ?>
                                    </p>
                                </div>

                                <div class="flex gap-3 w-full md:w-auto">
                                    <?php $s_join = meet_schedule_url($s['id'], $s['meeting_link'] ?? ''); ?>
                                    <?php if($s_join !== ''): ?>
                                        <a href="<?= htmlspecialchars($s_join, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="flex-1 md:flex-none flex items-center justify-center gap-2 bg-indigo-600 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-indigo-700 transition shadow-sm">
                                            <i data-lucide="video" class="w-4 h-4"></i>
                                            <?= $isLive ? 'Start Live Class' : 'Open Class Room' ?>
                                        </a>
                                    <?php else: ?>
                                        <button disabled class="flex-1 md:flex-none px-4 py-2.5 rounded-xl bg-slate-100 text-slate-400 text-sm font-medium cursor-not-allowed">No Link</button>
                                    <?php endif; ?>

                                    <a href="attendance.php?batch_id=<?= $s['batch_id'] ?>&course_id=<?= $s['course_id'] ?>" class="flex-1 md:flex-none flex items-center justify-center gap-2 bg-white border border-slate-300 text-slate-700 px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-50 transition">
                                        Attendance
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-8 text-center">
                        <p class="text-sm font-medium text-slate-500">No classes scheduled for today.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Upcoming Schedule -->
            <div>
                <h3 class="text-lg font-bold text-slate-900 mb-4">Upcoming Schedule</h3>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase font-semibold text-slate-500">
                                <tr>
                                    <th class="px-6 py-3.5 whitespace-nowrap">Date</th>
                                    <th class="px-6 py-3.5 whitespace-nowrap">Batch</th>
                                    <th class="px-6 py-3.5 whitespace-nowrap">Course</th>
                                    <th class="px-6 py-3.5 whitespace-nowrap text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (!empty($upcoming_schedules)): ?>
                                    <?php foreach ($upcoming_schedules as $s): ?>
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="px-6 py-4 text-sm font-medium text-slate-900 whitespace-nowrap">
                                            <?= date('M d', strtotime($s['start_date'])) ?> <span class="text-slate-400 font-normal"><?= date('D', strtotime($s['start_date'])) ?></span>
                                            <div class="text-xs text-slate-500 mt-0.5"><?= date('h:i A', strtotime($s['start_time'])) ?></div>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-slate-700">
                                            <span class="inline-block bg-slate-100 border border-slate-200 px-2.5 py-0.5 rounded-md text-xs font-semibold"><?= htmlspecialchars($s['batch_name'] ?? 'Batch') ?></span>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-semibold text-indigo-600">
                                            <?= htmlspecialchars($s['course_title'] ?? 'Course') ?>
                                        </td>
                                        <td class="px-6 py-4 text-right">
                                            <?php if(!meet_is_internal_link($s['meeting_link'] ?? '')): ?>
                                                <span class="text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-md border border-emerald-100">Scheduled</span>
                                            <?php else: ?>
                                                <span class="text-xs font-bold text-indigo-700 bg-indigo-50 px-2.5 py-1 rounded-md border border-indigo-100">Ionoxe Meet</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="px-6 py-8 text-center text-sm text-slate-500">No upcoming classes found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- Mobile Bottom Navigation -->
    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                <span class="text-[10px] font-semibold mt-1">Home</span>
            </a>
            <a href="my_batches.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-900">
                <i data-lucide="users" class="w-5 h-5"></i>
                <span class="text-[10px] font-medium mt-1">Batches</span>
            </a>
            <a href="assignments.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-900">
                <i data-lucide="clipboard-list" class="w-5 h-5"></i>
                <span class="text-[10px] font-medium mt-1">Tasks</span>
            </a>
            <a href="attendance.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-900">
                <i data-lucide="check-square" class="w-5 h-5"></i>
                <span class="text-[10px] font-medium mt-1">Mark</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-900">
                <i data-lucide="user" class="w-5 h-5"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
