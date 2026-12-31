<?php
session_start();
require_once "config.php";

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}

$student_id = intval($_SESSION['student_id']);

function esc($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}

// Fetch student info
$student = $conn->query("SELECT id, student_id, name FROM students WHERE id = $student_id")->fetch_assoc();

// Fetch overall progress data
$total_lessons = $conn->query("
    SELECT COUNT(*) AS total 
    FROM lessons l 
    JOIN enrollments e ON l.course_id = e.course_id 
    WHERE e.student_id = $student_id
")->fetch_assoc()['total'];

$completed_lessons = $conn->query("
    SELECT COUNT(*) AS completed 
    FROM lesson_progress 
    WHERE student_id = $student_id AND completed = 1
")->fetch_assoc()['completed'];

$overall_pct = $total_lessons > 0 ? round(($completed_lessons / $total_lessons)*100) : 0;

// Fetch announcements (latest 4)
$announcements = [];
if ($conn->query("SHOW TABLES LIKE 'announcements'")->num_rows) {
    $announcements_result = $conn->query("
        SELECT id, title, message, created_at 
        FROM announcements 
        ORDER BY created_at DESC LIMIT 4
    ");
    while ($row = $announcements_result->fetch_assoc()) {
        $announcements[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>Dashboard | IONOXE LMS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="font-sans bg-gray-50 min-h-screen p-6">

  <header class="mb-8 flex justify-between items-center max-w-7xl mx-auto">
    <h1 class="text-3xl font-bold">Welcome back, <?= esc($student['name']) ?> 👋</h1>
    <nav class="space-x-4 text-indigo-600 font-semibold">
      <a href="dashboard.php" class="underline">Dashboard</a>
      <a href="mycourses.php">My Courses</a>
      <a href="quizzes.php">Quizzes</a>
      <a href="profile.php">Profile</a>
      <a href="logout.php" class="text-red-600">Logout</a>
    </nav>
  </header>

  <main class="max-w-7xl mx-auto bg-white p-8 rounded-lg shadow space-y-8">

    <section>
      <h2 class="text-xl font-semibold mb-4">Overall Progress</h2>
      <div class="text-indigo-700 font-bold text-4xl mb-2"><?= $overall_pct; ?>%</div>
      <progress max="100" value="<?= $overall_pct; ?>" class="w-full h-5 rounded"></progress>
    </section>

    <section>
      <h2 class="text-xl font-semibold mb-4">Announcements</h2>
      <?php if ($announcements): ?>
        <ul class="space-y-4">
          <?php foreach ($announcements as $a): ?>
            <li class="border-l-4 border-indigo-600 bg-indigo-50 p-4 rounded">
              <h3 class="font-bold"><?= esc($a['title']); ?></h3>
              <time class="block text-xs text-gray-500"><?= date('M j, Y', strtotime($a['created_at'])); ?></time>
              <p class="mt-2"><?= esc($a['message']); ?></p>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="text-gray-500 italic">No announcements yet.</p>
      <?php endif; ?>
    </section>

  </main>

</body>
</html>
