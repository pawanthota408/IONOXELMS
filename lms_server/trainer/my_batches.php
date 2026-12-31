<?php
// --- CONFIGURATION ---
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once "config.php";
date_default_timezone_set('Asia/Kolkata');

// --- AUTH CHECK ---
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: index.php");
    exit;
}

$trainer_id = $_SESSION['user_id'];

// --- FETCH BATCHES & COURSES ---
// Logic: Group by Batch AND Course so we know exactly what the trainer is teaching
$sql = "SELECT 
            b.id as batch_id, 
            b.batch_name, 
            b.start_date, 
            c.id as course_id,
            c.title as course_title,
            (
                SELECT COUNT(*) 
                FROM students s 
                JOIN enrollments e ON s.id = e.student_id 
                WHERE s.batch_id = b.id AND e.course_id = c.id
            ) as student_count
        FROM training_schedules ts
        JOIN batches b ON ts.batch_id = b.id
        JOIN courses c ON ts.course_id = c.id
        WHERE ts.trainer_id = ?
        GROUP BY b.id, c.id
        ORDER BY b.start_date DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $trainer_id);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Batches | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style> body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; } </style>
</head>

<body class="bg-slate-50 text-slate-900 h-screen flex flex-col md:flex-row overflow-hidden">

   <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800">
        <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-semibold tracking-tight text-white">Ionoxe LMS</span>
            </div>
        </div>
        
        <nav class="flex-1 py-6 px-3 space-y-1">
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Menu</p>
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white transition shadow-lg shadow-indigo-900/50">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Dashboard</span>
            </a>
            <a href="my_batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="users" class="w-5 h-5"></i>
                <span class="font-medium text-sm">My Batches</span>
            </a>
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="check-square" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Mark Attendance</span>
            </a>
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

    <div class="md:hidden fixed top-0 w-full bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 z-50">
        <div class="flex items-center gap-2">
            <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
            <span class="font-bold text-slate-800">Trainer Panel</span>
        </div>
        <button class="text-slate-500 p-2"><i data-lucide="menu" class="w-6 h-6"></i></button>
    </div>

    <main class="flex-1 flex flex-col h-full relative overflow-y-auto md:pt-0 pt-16">
        
        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8 sticky top-0 z-40">
            <h1 class="text-xl font-bold text-slate-800">Trainer Dashboard</h1>
            <div class="flex items-center gap-3">
                <div class="text-right">
                    <p class="text-sm font-medium text-slate-700"><?= htmlspecialchars($_SESSION['name'] ?? 'Trainer') ?></p>
                    <p class="text-xs text-slate-500">Instructor</p>
                </div>
                <div class="w-9 h-9 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-700 font-bold border border-indigo-200 shadow-sm">
                    <?= strtoupper(substr($_SESSION['name'] ?? 'T', 0, 1)) ?>
                </div>
            </div>
        </header>

        <div class="p-4 md:p-8 max-w-7xl mx-auto w-full">

            <?php if ($result->num_rows > 0): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php while ($row = $result->fetch_assoc()): ?>
                    <?php 
                        $start = strtotime($row['start_date']);
                        $now = time();
                        $status = ($now < $start) ? "Upcoming" : "Active";
                        $statusClass = ($now < $start) ? "bg-yellow-100 text-yellow-700 border-yellow-200" : "bg-green-100 text-green-700 border-green-200";
                    ?>
                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm hover:shadow-md transition-shadow flex flex-col">
                        <div class="p-5 flex-1">
                            <div class="flex justify-between items-start mb-4">
                                <span class="bg-indigo-50 text-indigo-700 text-xs font-bold px-2 py-1 rounded border border-indigo-100 uppercase tracking-wide">
                                    <?= htmlspecialchars($row['course_title']) ?>
                                </span>
                                <span class="px-2.5 py-1 rounded text-xs font-bold border <?= $statusClass ?>">
                                    <?= $status ?>
                                </span>
                            </div>
                            
                            <h3 class="text-lg font-bold text-slate-900 mb-1"><?= htmlspecialchars($row['batch_name']) ?></h3>
                            <p class="text-sm text-slate-500 mb-4 flex items-center gap-1">
                                <i data-lucide="calendar" class="w-3 h-3"></i>
                                Starts: <?= date("M d, Y", $start) ?>
                            </p>

                            <div class="flex items-center gap-2 text-sm text-slate-600 bg-slate-50 p-2 rounded-lg border border-slate-100">
                                <i data-lucide="users" class="w-4 h-4"></i>
                                <span class="font-bold"><?= $row['student_count'] ?></span> Students Enrolled
                            </div>
                        </div>

                        <div class="p-4 border-t border-slate-100 grid grid-cols-2 gap-3 bg-slate-50/50 rounded-b-xl">
                            <button onclick="viewStudents(<?= $row['batch_id'] ?>, <?= $row['course_id'] ?>, '<?= htmlspecialchars($row['batch_name']) ?>', '<?= htmlspecialchars($row['course_title']) ?>')" class="flex items-center justify-center gap-2 w-full py-2 text-sm font-medium text-slate-700 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 transition">
                                <i data-lucide="eye" class="w-4 h-4"></i> Students
                            </button>
                            
                            <a href="attendance.php?batch_id=<?= $row['batch_id'] ?>&course_id=<?= $row['course_id'] ?>" class="flex items-center justify-center gap-2 w-full py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition shadow-sm">
                                <i data-lucide="check-circle" class="w-4 h-4"></i> Attendance
                            </a>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="flex flex-col items-center justify-center py-20">
                    <div class="bg-slate-100 p-4 rounded-full mb-4">
                        <i data-lucide="layers" class="w-10 h-10 text-slate-400"></i>
                    </div>
                    <h3 class="text-lg font-semibold text-slate-700">No Batches Assigned</h3>
                    <p class="text-slate-500 text-sm mt-1">You haven't been scheduled for any classes yet.</p>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="home" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="my_batches.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Batches</span>
            </a>
            <a href="attendance.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="check-square" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Attendance</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <div id="studentModal" class="fixed inset-0 z-[60] hidden bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-md max-h-[80vh] flex flex-col">
            <div class="p-5 border-b border-slate-200 flex justify-between items-center bg-slate-50 rounded-t-xl">
                <div>
                    <h3 class="font-bold text-slate-800 text-lg" id="modalBatchName">Students</h3>
                    <p class="text-xs text-indigo-600 font-semibold uppercase tracking-wide" id="modalCourseTitle"></p>
                </div>
                <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600 bg-white p-1 rounded-full border border-slate-200 hover:shadow-sm transition">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="p-0 overflow-y-auto flex-1" id="modalContent">
                <div class="p-8 text-center text-slate-400">
                    <i data-lucide="loader-2" class="w-8 h-8 animate-spin mx-auto mb-2"></i>
                    Loading...
                </div>
            </div>
            <div class="p-4 border-t border-slate-200 bg-slate-50 rounded-b-xl text-right">
                <button onclick="closeModal()" class="px-4 py-2 text-sm font-medium text-slate-600 hover:bg-white hover:shadow-sm border border-transparent hover:border-slate-200 rounded-lg transition">Close</button>
            </div>
        </div>
    </div>

    <script>
        lucide.createIcons();
        const modal = document.getElementById('studentModal');
        const modalContent = document.getElementById('modalContent');
        const modalBatchName = document.getElementById('modalBatchName');
        const modalCourseTitle = document.getElementById('modalCourseTitle');

        function viewStudents(batchId, courseId, batchName, courseName) {
            modalBatchName.innerText = batchName;
            modalCourseTitle.innerText = courseName;
            modal.classList.remove('hidden');
            
            modalContent.innerHTML = '<div class="p-8 text-center text-slate-400"><i data-lucide="loader-2" class="w-8 h-8 animate-spin mx-auto mb-2"></i>Loading...</div>';
            lucide.createIcons();

            // Pass both Batch ID and Course ID to the API
            fetch(`get_students_api.php?batch_id=${batchId}&course_id=${courseId}`)
                .then(response => response.text())
                .then(html => {
                    modalContent.innerHTML = html;
                    lucide.createIcons();
                })
                .catch(err => {
                    modalContent.innerHTML = '<div class="p-4 text-red-500 text-center">Failed to load data.</div>';
                });
        }

        function closeModal() {
            modal.classList.add('hidden');
        }
    </script>
</body>
</html>