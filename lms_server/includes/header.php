<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
  header("Location: index.php");
  exit();
}
$student_id = intval($_SESSION['student_id']);
$student = $conn->query("SELECT id, student_id, name, email FROM students WHERE id = $student_id")->fetch_assoc();

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en" class="bg-gray-50 h-full">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>IONOXE LMS</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="font-sans min-h-full text-gray-700">
  <aside class="hidden md:flex md:flex-col md:w-72 md:h-screen md:fixed md:bg-white md:border-r md:p-6 shadow-lg">
    <div class="mb-8 flex items-center gap-3">
      <div class="bg-indigo-600 w-12 h-12 rounded-full flex items-center justify-center text-white text-2xl font-bold select-none">
        <?= strtoupper(substr(esc($student['name']),0,1)) ?>
      </div>
      <div>
        <div class="font-semibold text-lg"><?= esc($student['name']); ?></div>
        <div class="text-gray-500 text-sm">Student ID: <?= esc($student['student_id']); ?></div>
      </div>
    </div>

    <nav class="space-y-3">
      <a href="dashboard.php" class="block px-3 py-2 rounded-md hover:bg-indigo-50 font-semibold text-indigo-700">Dashboard</a>
      <a href="courses.php" class="block px-3 py-2 rounded-md hover:bg-indigo-50">Courses</a>
      <a href="quizzes.php" class="block px-3 py-2 rounded-md hover:bg-indigo-50">Quizzes</a>
      <a href="profile.php" class="block px-3 py-2 rounded-md hover:bg-indigo-50">Profile</a>
      <a href="logout.php" class="block px-3 py-2 rounded-md hover:bg-red-100 text-red-600 font-semibold">Logout</a>
    </nav>
  </aside>

  <main class="md:ml-72 p-6 min-h-screen">
