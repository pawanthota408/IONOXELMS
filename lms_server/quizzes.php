<?php
define('ACCESS', true); // This allows included files to run
session_start();
require_once "config.php";

// Error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 1. Security Check
if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);

// 2. Helper Functions
function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

// 3. Fetch Student Info
$student = $conn->query("SELECT id, student_id, name FROM students WHERE id = $student_id")->fetch_assoc();

// 4. Fetch Notifications
$notifications = [];
$notifications_count = 0;
$sql_notif = "SELECT id, title, message, created_at, is_read FROM notifications 
              WHERE recipient_type = 'all' OR (recipient_type = 'student' AND FIND_IN_SET($student_id, student_ids)) 
              ORDER BY created_at DESC LIMIT 10";
$res_notif = $conn->query($sql_notif);
while ($row = $res_notif->fetch_assoc()) {
    $notifications[] = $row;
    if ($row['is_read'] == 0) $notifications_count++;
}

// 5. Get Enrolled Course IDs
$course_ids = [];
$c_res = $conn->query("SELECT course_id FROM enrollments WHERE student_id = $student_id");
while ($r = $c_res->fetch_assoc()) {
    $course_ids[] = $r['course_id'];
}
$in_clause = $course_ids ? implode(',', array_map('intval', $course_ids)) : '0';

// --- QUIZ DATA LOGIC ---

// A. Stats
$total_quizzes = 0;
$attempted = 0;
$not_attempted = 0;

if (!empty($course_ids)) {
    $q_total = $conn->query("SELECT COUNT(*) as cnt FROM quizzes WHERE course_id IN ($in_clause)");
    $total_quizzes = $q_total->fetch_assoc()['cnt'];

    $q_att = $conn->query("SELECT COUNT(DISTINCT quiz_id) as cnt FROM quiz_results WHERE student_id = $student_id AND quiz_id IN (SELECT id FROM quizzes WHERE course_id IN ($in_clause))");
    $attempted = $q_att->fetch_assoc()['cnt'];

    $not_attempted = $total_quizzes - $attempted;
}

// B. Upcoming Quizzes
$upcoming = [];
if (!empty($course_ids)) {
    $sql_up = "SELECT q.*, c.title AS course_title
               FROM quizzes q
               JOIN courses c ON c.id = q.course_id
               WHERE q.course_id IN ($in_clause)
               AND q.due_date > NOW()
               AND NOT EXISTS (
                   SELECT 1 FROM quiz_results r WHERE r.quiz_id = q.id AND r.student_id = $student_id
               )
               ORDER BY q.due_date ASC";
    $res_up = $conn->query($sql_up);
    while ($row = $res_up->fetch_assoc()) $upcoming[] = $row;
}

// C. Past Results
$prev = [];
if (!empty($course_ids)) {
    $sql_prev = "SELECT r.*, q.title AS quiz_title, c.title AS course_title, q.total_marks
                 FROM quiz_results r
                 JOIN quizzes q ON q.id = r.quiz_id
                 JOIN courses c ON c.id = q.course_id
                 WHERE r.student_id = $student_id
                 ORDER BY r.completed_at DESC";
    $res_prev = $conn->query($sql_prev);
    while ($row = $res_prev->fetch_assoc()) $prev[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en" class="bg-[#f8fafc] h-full">
<head>
  <meta charset="UTF-8" />
  <title>My Quizzes | Ionoxe LMS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <script src="https://cdn.tailwindcss.com"></script>
  <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Plus Jakarta Sans', sans-serif; }
    [x-cloak] { display: none !important; }
    
    /* Animation */
    @keyframes slideUpFade { 
        from { opacity: 0; transform: translateY(10px); } 
        to { opacity: 1; transform: translateY(0); } 
    }
    .animate-enter { animation: slideUpFade 0.5s ease-out forwards; }
    
    /* Hide Scrollbar */
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
  </style>
</head>
<body class="h-full min-h-screen text-slate-800" x-data="{ sidebarOpen: false }">

<header class="flex items-center justify-between bg-white/80 backdrop-blur-xl px-4 py-3 border-b border-slate-200/60 md:hidden sticky top-0 z-30">
  <button @click="sidebarOpen = !sidebarOpen" class="focus:outline-none p-2 rounded-xl hover:bg-slate-100 transition-colors">
    <img src="https://img.icons8.com/ios-filled/24/3b82f6/menu--v1.png" alt="menu" />
  </button>
  <span class="font-extrabold text-slate-800 tracking-tight text-lg">QUIZZES</span>
  <div class="flex items-center gap-3">
    <div class="relative" x-data="{ open: false }">
        <button @click="open = !open">
            <img src="https://img.icons8.com/fluency-systems-regular/26/3b82f6/bell.png" />
            <?php if($notifications_count > 0): ?>
              <span class="absolute -top-1 -right-1 bg-rose-500 text-white text-[9px] rounded-full w-4 h-4 flex items-center justify-center font-bold border-2 border-white"><?= $notifications_count ?></span>
            <?php endif; ?>
        </button>
        <div x-show="open" @click.outside="open = false" x-transition x-cloak class="absolute z-50 right-0 mt-3 w-72 max-h-80 bg-white shadow-xl rounded-xl border border-slate-100 p-0 overflow-hidden">
            <div class="p-4 bg-slate-50 border-b border-slate-100 font-bold text-slate-800">Notifications</div>
            <div class="overflow-y-auto max-h-64">
               <?php foreach($notifications as $note): ?>
                  <div class="p-4 border-b border-slate-50 hover:bg-slate-50 text-xs">
                      <span class="font-semibold block mb-1"><?= esc($note['title']); ?></span>
                      <span class="text-slate-500"><?= esc($note['message']); ?></span>
                  </div>
               <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="rounded-full bg-gradient-to-br from-blue-600 to-indigo-600 w-9 h-9 flex items-center justify-center text-white text-sm font-bold shadow-lg shadow-blue-200">
      <?= strtoupper(mb_substr($student['name'],0,1)) ?>
    </div>
  </div>
</header>

<div x-show="sidebarOpen" @click="sidebarOpen = false" x-transition.opacity class="fixed inset-0 bg-slate-900/40 z-40 md:hidden backdrop-blur-sm" x-cloak></div>

<aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'" class="fixed left-0 top-0 h-full w-64 bg-white border-r border-slate-100 shadow-[4px_0_24px_rgba(0,0,0,0.02)] flex flex-col px-5 py-8 z-50 transition-transform duration-300 ease-in-out md:flex">
  <div class="flex items-center gap-3.5 mb-10 pl-2">
    <div class="rounded-xl bg-blue-600 w-10 h-10 flex items-center justify-center text-white text-lg font-bold shadow-lg shadow-blue-200">
        <?= strtoupper(mb_substr($student['name'],0,1)) ?>
    </div>
    <div class="overflow-hidden">
      <div class="font-bold text-slate-900 text-sm truncate"><?= esc($student['name']) ?></div>
      <div class="text-slate-400 text-xs font-medium mt-0.5">ID: <?= esc($student['student_id']) ?></div>
    </div>
  </div>
  
  <nav class="flex flex-col gap-2 text-sm font-medium">
    
    <a href="dashboard.php" class="flex items-center gap-3 py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50 hover:text-blue-600 transition-all duration-200 group">
        <img src="https://img.icons8.com/fluency-systems-regular/22/94a3b8/dashboard-layout.png" class="group-hover:grayscale-0 grayscale transition-all">
        Dashboard
    </a>
    
    <a href="mycourses.php" class="flex items-center gap-3 py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50 hover:text-blue-600 transition-all duration-200 group">
        <img src="https://img.icons8.com/fluency-systems-regular/22/94a3b8/education.png" class="group-hover:grayscale-0 grayscale transition-all">
        My Courses
    </a>

    <a href="quizzes.php" class="flex items-center gap-3 py-3 px-4 rounded-xl bg-blue-50 text-blue-700 shadow-sm border border-blue-100 relative overflow-hidden">
        <div class="absolute left-0 top-0 h-full w-1 bg-blue-600 rounded-l-md"></div>
        <img src="https://img.icons8.com/fluency-systems-filled/22/2563eb/test-passed.png">
        Quiz
    </a>

    <a href="attandance.php" class="flex items-center gap-3 py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50 hover:text-blue-600 transition-all duration-200 group">
        <img src="https://img.icons8.com/fluency-systems-regular/22/94a3b8/attendance-mark.png" class="group-hover:grayscale-0 grayscale transition-all">
        Attendance
    </a>

    <a href="internship.php" class="flex items-center gap-3 py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50 hover:text-blue-600 transition-all duration-200 group">
        <img src="https://img.icons8.com/fluency-systems-regular/22/94a3b8/briefcase.png" class="group-hover:grayscale-0 grayscale transition-all">
        Internship
    </a>

   

    <a href="profile.php" class="flex items-center gap-3 py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50 hover:text-blue-600 transition-all duration-200 group">
        <img src="https://img.icons8.com/fluency-systems-regular/22/94a3b8/user.png" class="group-hover:grayscale-0 grayscale transition-all">
        Profile
    </a>
    
    <div class="mt-auto pt-6 border-t border-slate-50">
        <a href="logout.php" class="flex items-center gap-3 py-3 px-4 rounded-xl text-rose-500 hover:bg-rose-50 transition-all duration-200">
            <img src="https://img.icons8.com/fluency-systems-regular/22/f43f5e/exit.png">
            Logout
        </a>
    </div>
  </nav>
</aside>

<main class="md:ml-64 min-h-screen px-4 sm:px-8 py-8 transition-all duration-300">
  <div class="max-w-7xl mx-auto">

    <div class="hidden md:flex justify-between items-center mb-8 animate-enter">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Assessments & Quizzes</h1>
            <p class="text-sm text-slate-500 mt-1">Manage your assignments and track your performance.</p>
        </div>
        
        <div class="flex items-center gap-4">
            <div x-data="{ open: false }" class="relative">
                <button @click="open = !open" class="p-2 rounded-full hover:bg-slate-100 transition-colors relative">
                    <img src="https://img.icons8.com/fluency-systems-regular/24/64748b/bell.png" />
                    <?php if($notifications_count > 0): ?>
                        <span class="absolute top-0 right-0 bg-rose-500 w-2.5 h-2.5 rounded-full border-2 border-white"></span>
                    <?php endif; ?>
                </button>
                <div x-show="open" @click.outside="open = false" x-transition x-cloak class="absolute z-50 right-0 mt-2 w-80 bg-white shadow-xl rounded-xl border border-slate-100 p-0 overflow-hidden">
                    <div class="p-4 border-b border-slate-100 font-bold text-slate-800 text-sm">Notifications</div>
                    <div class="overflow-y-auto max-h-64">
                        <?php foreach($notifications as $note): ?>
                            <div class="p-3 border-b border-slate-50 hover:bg-slate-50 text-xs transition">
                                <span class="font-semibold block mb-0.5"><?= esc($note['title']); ?></span>
                                <span class="text-slate-500"><?= esc($note['message']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <div class="h-8 w-[1px] bg-slate-200"></div>

            <div class="flex items-center gap-3 pl-2">
                <span class="text-sm font-semibold text-slate-700"><?= esc($student['name']) ?></span>
                <div class="rounded-lg bg-blue-50 text-blue-700 w-9 h-9 flex items-center justify-center text-xs font-extrabold border border-blue-100">
                    <?= strtoupper(mb_substr($student['name'],0,1)) ?>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-10 animate-enter" style="animation-delay: 100ms;">
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.1)] flex items-center justify-between hover:shadow-md transition-shadow">
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Assigned</p>
                <p class="text-3xl font-extrabold text-slate-800 mt-1"><?= $total_quizzes ?></p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600">
                <img src="https://img.icons8.com/fluency/32/test-passed.png"/>
            </div>
        </div>
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.1)] flex items-center justify-between hover:shadow-md transition-shadow">
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Completed</p>
                <p class="text-3xl font-extrabold text-emerald-600 mt-1"><?= $attempted ?></p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600">
                <img src="https://img.icons8.com/fluency/32/checked-checkbox.png"/>
            </div>
        </div>
        <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.1)] flex items-center justify-between hover:shadow-md transition-shadow">
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Pending</p>
                <p class="text-3xl font-extrabold text-orange-500 mt-1"><?= $not_attempted ?></p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-orange-50 flex items-center justify-center text-orange-500">
                <img src="https://img.icons8.com/fluency/32/time.png"/>
            </div>
        </div>
    </div>

    <div class="mb-12 animate-enter" style="animation-delay: 200ms;">
        <div class="flex items-center gap-2 mb-5">
            <h2 class="text-lg font-bold text-slate-800">Pending Quizzes</h2>
            <span class="bg-blue-100 text-blue-700 text-xs font-bold px-2 py-0.5 rounded-full"><?= count($upcoming) ?></span>
        </div>
        
        <?php if (!empty($upcoming)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <?php foreach ($upcoming as $quiz): ?>
                    <div class="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm hover:shadow-lg transition-all duration-300 hover:-translate-y-1 relative group overflow-hidden">
                        <div class="absolute left-0 top-0 h-full w-1.5 bg-blue-500 rounded-l-2xl"></div>
                        
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="text-[10px] font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded-md border border-blue-100 uppercase tracking-wide">Quiz</span>
                                </div>
                                <h3 class="font-bold text-slate-800 text-lg group-hover:text-blue-600 transition-colors"><?= esc($quiz['title']) ?></h3>
                                <p class="text-xs text-slate-500 mt-1 font-medium bg-slate-50 inline-block px-2 py-1 rounded">
                                    Course: <?= esc($quiz['course_title']) ?>
                                </p>
                            </div>
                            <div class="bg-red-50 text-red-600 p-2 rounded-lg">
                                <img src="https://img.icons8.com/material-rounded/20/ef4444/alarm-clock--v1.png" />
                            </div>
                        </div>
                        
                        <div class="flex items-center justify-between pt-4 border-t border-slate-50">
                            <div class="text-xs text-slate-500 font-medium">
                                Due: <span class="text-slate-700"><?= date('M d, Y • h:i A', strtotime($quiz['due_date'])) ?></span>
                            </div>
                            <a href="take_quiz.php?course_id=<?= $quiz['course_id'] ?>&quiz_id=<?= $quiz['id'] ?>" class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-5 py-2.5 rounded-xl shadow-md shadow-blue-200 transition-all flex items-center gap-2">
                                Start Now <span>&rarr;</span>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="bg-white border border-dashed border-slate-300 rounded-2xl p-10 text-center">
                <div class="inline-block p-4 bg-slate-50 rounded-full mb-3">
                    <img src="https://img.icons8.com/fluency/48/ok.png" class="opacity-80">
                </div>
                <h3 class="text-slate-800 font-bold text-lg">You are all caught up!</h3>
                <p class="text-slate-500 text-sm mt-1">No pending quizzes at the moment. Good job!</p>
            </div>
        <?php endif; ?>
    </div>

    <div class="animate-enter" style="animation-delay: 300ms;">
        <h2 class="text-lg font-bold text-slate-800 mb-5">Recent History</h2>

        <?php if (!empty($prev)): ?>
            <div class="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/80 border-b border-slate-100 text-xs uppercase text-slate-500 font-semibold tracking-wider">
                                <th class="px-6 py-4">Quiz Title</th>
                                <th class="px-6 py-4">Course</th>
                                <th class="px-6 py-4">Submitted On</th>
                                <th class="px-6 py-4 text-center">Score</th>
                                <th class="px-6 py-4 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm divide-y divide-slate-50">
                            <?php foreach ($prev as $r): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="px-6 py-4 font-bold text-slate-700"><?= esc($r['quiz_title']) ?></td>
                                    <td class="px-6 py-4 text-slate-500 font-medium"><?= esc($r['course_title']) ?></td>
                                    <td class="px-6 py-4 text-slate-400 text-xs"><?= date('M j, Y', strtotime($r['completed_at'])) ?></td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-block font-bold text-slate-800 text-base"><?= (int)$r['score'] ?></span>
                                        <span class="text-slate-400 text-xs">/ <?= (int)$r['total_marks'] ?></span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-100">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Completed
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="bg-white border border-dashed border-slate-300 rounded-2xl p-8 text-center">
                <p class="text-slate-400 text-sm">No history available.</p>
            </div>
        <?php endif; ?>
    </div>

  </div>
</main>

</body>
</html>