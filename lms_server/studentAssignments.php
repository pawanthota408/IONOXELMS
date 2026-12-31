<?php
// assignments.php (Student Assignments Page with Dashboard UI)
define('ACCESS', true);
session_start();
require_once "config.php";

// Security check
if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

// Fetch student
$student = $conn->query("SELECT id, student_id, name FROM students WHERE id = $student_id")->fetch_assoc();

// Fetch assignments
$sql = "
SELECT 
  a.id AS assignment_id,
  a.title,
  a.type,
  a.total_marks,
  a.due_date,
  c.title AS course_title,
  s.score,
  COALESCE(s.status,
    CASE WHEN a.due_date < NOW() THEN 'overdue' ELSE 'not_started' END
  ) AS status
FROM assignments a
JOIN courses c ON c.id = a.course_id
JOIN enrollments e ON e.course_id = c.id AND e.student_id = $student_id
LEFT JOIN submissions s ON s.assignment_id = a.id AND s.student_id = $student_id
ORDER BY a.due_date ASC
";
$assignments = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en" class="bg-[#f8fafc] h-full">
<head>
  <meta charset="UTF-8" />
  <title>Assignments | Ionoxe LMS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <script src="https://cdn.tailwindcss.com"></script>
  <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Plus Jakarta Sans', sans-serif; }
    [x-cloak] { display: none !important; }
  </style>
</head>
<body class="min-h-screen text-slate-800" x-data="{ sidebarOpen:false }">

<!-- HEADER -->
<header class="flex items-center justify-between bg-white/80 backdrop-blur-xl px-4 py-3 border-b border-slate-200/60 md:hidden sticky top-0 z-30">
  <button @click="sidebarOpen = !sidebarOpen" class="p-2 rounded-xl hover:bg-slate-100">
    <img src="https://img.icons8.com/ios-filled/24/3b82f6/menu--v1.png" />
  </button>
  <span class="font-extrabold">ASSIGNMENTS</span>
  <div class="rounded-full bg-blue-600 w-9 h-9 flex items-center justify-center text-white font-bold">
    <?= strtoupper(substr($student['name'],0,1)) ?>
  </div>
</header>

<!-- SIDEBAR -->
<aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'" class="fixed left-0 top-0 h-full w-64 bg-white border-r border-slate-100 z-50 transition-transform md:flex flex-col px-5 py-8">
  <div class="flex items-center gap-3 mb-10">
    <div class="bg-blue-600 w-10 h-10 rounded-xl flex items-center justify-center text-white font-bold">
      <?= strtoupper(substr($student['name'],0,1)) ?>
    </div>
    <div>
      <div class="font-bold text-sm"><?= esc($student['name']) ?></div>
      <div class="text-xs text-slate-400">ID: <?= esc($student['student_id']) ?></div>
    </div>
  </div>

  <nav class="flex flex-col gap-2 text-sm font-medium">
    <a href="dashboard.php" class="py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50">Dashboard</a>
    <a href="mycourses.php" class="py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50">My Courses</a>
    <a href="assignments.php" class="py-3 px-4 rounded-xl bg-blue-50 text-blue-700 font-bold">Assignments</a>
    <a href="quizzes.php" class="py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50">Quizzes</a>
    <a href="profile.php" class="py-3 px-4 rounded-xl text-slate-500 hover:bg-slate-50">Profile</a>
    <a href="logout.php" class="mt-auto py-3 px-4 rounded-xl text-rose-500 hover:bg-rose-50">Logout</a>
  </nav>
</aside>

<!-- MAIN -->
<main class="md:ml-64 px-4 sm:px-8 py-8">
  <div class="max-w-7xl mx-auto">

    <div class="mb-8">
      <h1 class="text-2xl font-extrabold">My Assignments</h1>
      <p class="text-sm text-slate-500">Track and submit your course assignments</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
      <?php if ($assignments->num_rows > 0): ?>
        <?php while($a = $assignments->fetch_assoc()): ?>
          <div class="bg-white rounded-2xl border border-slate-100 shadow-sm hover:shadow-md transition p-6 flex flex-col">
            <div class="flex justify-between items-start mb-2">
              <h3 class="font-bold text-lg text-slate-800 leading-snug line-clamp-1"><?= esc($a['title']) ?></h3>
              <span class="text-[10px] font-bold px-3 py-1 rounded-full 
                <?= $a['status']=='evaluated'?'bg-emerald-50 text-emerald-600':($a['status']=='submitted'?'bg-amber-50 text-amber-600':($a['status']=='overdue'?'bg-rose-50 text-rose-600':'bg-slate-100 text-slate-600')) ?>">
                <?= strtoupper(str_replace('_',' ',$a['status'])) ?>
              </span>
            </div>

            <p class="text-xs text-slate-500 mb-1"><b>Course:</b> <?= esc($a['course_title']) ?></p>
            <p class="text-xs text-slate-500 mb-4"><b>Due:</b> <?= date('M d, Y', strtotime($a['due_date'])) ?></p>

            <div class="flex justify-between text-sm font-medium mb-4">
              <span>Total: <b><?= $a['total_marks'] ?></b></span>
              <span>Score: <b><?= $a['score'] ?? '--' ?></b></span>
            </div>

            <a href="assignment_view.php?id=<?= $a['assignment_id'] ?>" class="mt-auto w-full text-center bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold py-3 rounded-xl transition">
              View Assignment
            </a>
          </div>
        <?php endwhile; ?>
      <?php else: ?>
        <div class="col-span-full py-16 text-center bg-white rounded-2xl border border-dashed">
          <p class="text-slate-500">No assignments available.</p>
        </div>
      <?php endif; ?>
    </div>

  </div>
</main>

</body>
</html>