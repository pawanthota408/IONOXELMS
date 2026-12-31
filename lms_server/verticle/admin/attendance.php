<?php
session_start();
require_once "config.php";

/* =============================
   SESSION CHECK
============================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'DIRECTOR') {
    header("Location: login.php");
    exit;
}

$message = "";
$msgType = "";

// Get Filters
$selected_course_id = isset($_GET['course_id']) ? intval($_GET['course_id']) : 0;
$selected_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

/* =============================
   HANDLE SUBMISSION
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {
    $course_id = intval($_POST['course_id']);
    $date = $_POST['date'];
    $statuses = $_POST['status'] ?? [];

    if ($course_id > 0 && !empty($statuses)) {
        // Use Insert/Update on Duplicate Key (Standard Approach)
        $stmt = $conn->prepare("INSERT INTO attendance (student_id, course_id, date, status, created_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE status = VALUES(status), created_at = NOW()");

        foreach ($statuses as $student_id => $status) {
            $stmt->bind_param("iiss", $student_id, $course_id, $date, $status);
            $stmt->execute();
        }
        $stmt->close();
        $message = "Attendance saved successfully for $date";
        $msgType = "success";
    } else {
        $message = "No students selected to save.";
        $msgType = "error";
    }
}

/* =============================
   FETCH DATA
============================= */
$courses = $conn->query("SELECT id, title FROM courses ORDER BY title ASC");

$students = [];
if ($selected_course_id > 0) {
    // Left Join ensures we get NULL status if not marked yet
    $sql = "
        SELECT s.id, s.name, s.student_id, 
               a.status,
               CASE WHEN a.id IS NOT NULL THEN 1 ELSE 0 END AS is_marked
        FROM enrollments e
        JOIN students s ON e.student_id = s.id
        LEFT JOIN attendance a 
            ON s.id = a.student_id 
           AND a.course_id = e.course_id 
           AND a.date = ?
        WHERE e.course_id = ?
        ORDER BY s.name ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $selected_date, $selected_course_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Attendance | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
    body { font-family: 'Inter', sans-serif; background-color: #f8fafc; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    
    /* Custom Radio Logic */
    .status-radio:checked + div {
        color: white;
        border-color: transparent;
    }
    /* Present */
    .status-radio[value="Present"]:checked + div { background-color: #22c55e; } /* Green-500 */
    /* Absent */
    .status-radio[value="Absent"]:checked + div { background-color: #ef4444; } /* Red-500 */
    /* Late */
    .status-radio[value="Late"]:checked + div { background-color: #eab308; } /* Yellow-500 */
</style>
</head>

<body class="bg-slate-50 text-slate-900 h-screen flex flex-col md:flex-row overflow-hidden">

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
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
                <i data-lucide="calendar-check" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Attendance</span>
            </a>
            
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Account</p>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="user" class="w-5 h-5"></i>
                <span class="font-medium text-sm">My Profile</span>
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Sign Out</span>
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        
        <header class="md:hidden bg-white/90 backdrop-blur-md border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Attendance</h1>
            </div>
            <button type="submit" form="attendanceForm" class="text-indigo-600 font-semibold text-sm">
                Save
            </button>
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8">
            <h1 class="text-xl font-semibold text-slate-800">Mark Attendance</h1>
            <div class="flex items-center gap-3">
                <p class="text-sm font-medium text-slate-700"><?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></p>
                <div class="w-9 h-9 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-700 font-bold border border-indigo-200">
                    <?= strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1)) ?>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-4 pb-36 md:p-8 no-scrollbar">
            <div class="max-w-5xl mx-auto">

                <?php if ($message): ?>
                <div class="mb-6 rounded-lg p-4 text-sm font-medium <?= $msgType === 'success' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                    <?= $message ?>
                </div>
                <?php endif; ?>

                <form method="GET" class="bg-white p-5 rounded-xl shadow-sm border border-slate-200 mb-6 flex flex-col md:flex-row gap-4 items-end">
                    <div class="w-full md:w-1/2">
                        <label class="block text-xs font-semibold text-slate-500 uppercase mb-1.5">Select Course</label>
                        <select name="course_id" onchange="this.form.submit()" class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 focus:border-indigo-500 text-sm py-2.5">
                            <option value="">-- Choose Course --</option>
                            <?php 
                            $courses->data_seek(0);
                            while ($c = $courses->fetch_assoc()): 
                            ?>
                                <option value="<?= $c['id'] ?>" <?= $selected_course_id == $c['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['title']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="w-full md:w-1/2">
                        <label class="block text-xs font-semibold text-slate-500 uppercase mb-1.5">Select Date</label>
                        <input type="date" name="date" value="<?= $selected_date ?>" onchange="this.form.submit()" class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 focus:border-indigo-500 text-sm py-2.5">
                    </div>
                </form>

                <?php if ($selected_course_id > 0 && !empty($students)): ?>
                    
                    <form id="attendanceForm" method="POST" class="space-y-4">
                        <input type="hidden" name="save_attendance" value="1">
                        <input type="hidden" name="course_id" value="<?= $selected_course_id ?>">
                        <input type="hidden" name="date" value="<?= $selected_date ?>">

                        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                            <div class="hidden md:grid grid-cols-12 gap-4 bg-slate-50 border-b border-slate-200 px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">
                                <div class="col-span-1">#</div>
                                <div class="col-span-5">Student Name</div>
                                <div class="col-span-6 text-center">Status</div>
                            </div>

                            <div class="divide-y divide-slate-100">
                                <?php foreach ($students as $index => $s): ?>
                                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 px-6 py-4 items-center hover:bg-slate-50 transition-colors">
                                    
                                    <div class="col-span-1 hidden md:block text-sm text-slate-400 font-mono"><?= str_pad($index + 1, 2, '0', STR_PAD_LEFT) ?></div>
                                    
                                    <div class="col-span-11 md:col-span-5 flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-indigo-50 flex items-center justify-center text-indigo-600 font-bold text-sm">
                                            <?= strtoupper(substr($s['name'], 0, 2)) ?>
                                        </div>
                                        <div>
                                            <p class="font-medium text-slate-900"><?= htmlspecialchars($s['name']) ?></p>
                                            <p class="text-xs text-slate-500">ID: <?= htmlspecialchars($s['student_id']) ?></p>
                                        </div>
                                    </div>

                                    <div class="col-span-12 md:col-span-6 flex justify-center gap-3 mt-2 md:mt-0">
                                        <label class="cursor-pointer flex-1 md:flex-none">
                                            <input type="radio" name="status[<?= $s['id'] ?>]" value="Present" class="status-radio peer sr-only" <?= $s['status'] === 'Present' ? 'checked' : '' ?>>
                                            <div class="px-4 py-2 rounded-lg border border-slate-200 text-sm font-medium text-slate-600 hover:bg-slate-50 flex items-center justify-center gap-2 transition-all">
                                                Present
                                            </div>
                                        </label>
                                        
                                        <label class="cursor-pointer flex-1 md:flex-none">
                                            <input type="radio" name="status[<?= $s['id'] ?>]" value="Absent" class="status-radio peer sr-only" <?= $s['status'] === 'Absent' ? 'checked' : '' ?>>
                                            <div class="px-4 py-2 rounded-lg border border-slate-200 text-sm font-medium text-slate-600 hover:bg-slate-50 flex items-center justify-center gap-2 transition-all">
                                                Absent
                                            </div>
                                        </label>
                                        
                                        <label class="cursor-pointer flex-1 md:flex-none">
                                            <input type="radio" name="status[<?= $s['id'] ?>]" value="Late" class="status-radio peer sr-only" <?= $s['status'] === 'Late' ? 'checked' : '' ?>>
                                            <div class="px-4 py-2 rounded-lg border border-slate-200 text-sm font-medium text-slate-600 hover:bg-slate-50 flex items-center justify-center gap-2 transition-all">
                                                Late
                                            </div>
                                        </label>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="hidden md:flex justify-end pt-4">
                            <button type="submit" class="bg-indigo-600 text-white px-8 py-3 rounded-xl font-semibold hover:bg-indigo-700 shadow-lg shadow-indigo-200 transition transform active:scale-95">
                                Save Attendance
                            </button>
                        </div>
                    </form>

                <?php elseif ($selected_course_id > 0): ?>
                    <div class="text-center py-16 text-slate-400 bg-white rounded-xl border border-slate-200">
                        <div class="bg-slate-50 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-3">
                            <i data-lucide="users" class="w-8 h-8 opacity-40"></i>
                        </div>
                        <p class="font-medium text-slate-600">No students enrolled in this course.</p>
                    </div>
                <?php else: ?>
                    <div class="text-center py-16 text-slate-400 bg-white rounded-xl border border-slate-200">
                        <div class="bg-slate-50 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-3">
                            <i data-lucide="mouse-pointer-2" class="w-8 h-8 opacity-40"></i>
                        </div>
                        <p class="font-medium text-slate-600">Please select a course to start.</p>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="home" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="courses.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="book-open" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Courses</span>
            </a>
            <div class="relative -top-5">
                <button type="submit" form="attendanceForm" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                    <i data-lucide="save" class="w-6 h-6"></i>
                </button>
            </div>
            <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Students</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="user" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <script>
        lucide.createIcons();
    </script>

</body>
</html>