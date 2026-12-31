<?php
// --- CONFIGURATION ---
ini_set('display_errors', 1);
error_reporting(E_ALL);
define('ACCESS', true);
session_start();
require_once "config.php";

// Security Check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: ../index.php");
    exit;
}

$trainer_id = $_SESSION['user_id'];
$error_msg = "";

// --- HANDLE FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_assignment'])) {

    $title        = trim($_POST['title']);
    $course_id    = intval($_POST['course_id']);
    $batch_id     = intval($_POST['batch_id']);
    $duration     = intval($_POST['duration_minutes']);
    $total_marks  = intval($_POST['total_marks']);
    $due_date     = $_POST['due_date'];

    if (!empty($title) && $course_id > 0 && $batch_id > 0) {

        $stmt = $conn->prepare("
            INSERT INTO assignments (course_id, batch_id, title, duration_minutes, total_marks, due_date)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param("iisiis", $course_id, $batch_id, $title, $duration, $total_marks, $due_date);

        if ($stmt->execute()) {
            $new_id = $stmt->insert_id;
            header("Location: add_questions.php?assignment_id=$new_id");
            exit;
        } else {
            $error_msg = "Database error: Unable to create assignment.";
        }
        $stmt->close();
    } else {
        $error_msg = "Please fill all required fields.";
    }
}

// Fetch Courses for dropdown
$courses = $conn->query("SELECT id, title FROM courses ORDER BY title ASC");

// Fetch Batches for dropdown
$batches = $conn->query("SELECT id, batch_name FROM batches ORDER BY id DESC");

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Assignment | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style> body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; } </style>
</head>

<body class="text-gray-900 h-[100dvh] flex flex-col md:flex-row overflow-hidden">

<!-- Sidebar -->
<aside class="hidden md:flex flex-col w-64 bg-white border-r border-gray-200 h-full z-20">
    <div class="h-16 flex items-center px-6 border-b border-slate-100">
        <div class="flex items-center gap-2.5">
            <img src="https://ionox.ct.ws/red-logo.png" class="w-7 h-7 rounded" alt="Logo">
            <span class="text-base font-bold text-slate-900 tracking-tight">Ionoxe LMS</span>
        </div>
    </div>
    <nav class="flex-1 py-6 px-3 space-y-1">
        <a href="trainer_dashboard.php" class="flex items-center gap-3 px-3 py-2 text-sm rounded-lg text-gray-600 hover:bg-gray-50"><i data-lucide="layout-dashboard" class="w-4 h-4"></i> Dashboard</a>
        <a href="assignments.php" class="flex items-center gap-3 px-3 py-2 text-sm rounded-lg bg-gray-100 text-indigo-600 shadow-sm"><i data-lucide="file-text" class="w-4 h-4"></i> Assignments</a>
    </nav>
</aside>

<main class="flex-1 flex flex-col h-full bg-gray-50">
    
    <header class="bg-white border-b border-gray-200 h-14 flex items-center justify-between px-8">
        <h1 class="text-sm font-bold text-gray-800">New Assignment</h1>
    </header>

    <div class="flex-1 overflow-y-auto p-4 md:p-8">

        <div class="max-w-3xl mx-auto">
            
            <h2 class="text-2xl font-bold mb-2">Create Assignment</h2>
            <p class="text-sm text-slate-500 mb-6">Fill the fields & proceed to add questions.</p>

            <?php if($error_msg): ?>
            <div class="mb-6 p-4 bg-rose-50 border border-rose-100 text-rose-600 rounded-xl text-sm">
                <?= $error_msg ?>
            </div>
            <?php endif; ?>

            <form method="POST" class="space-y-6">
                <div class="bg-white rounded-2xl border p-6 shadow-sm space-y-5">
                    
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase mb-2">Assignment Title</label>
                        <input type="text" name="title" required placeholder="Python Assessment" class="w-full px-4 py-2.5 bg-gray-50 border rounded-xl">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase mb-2">Course</label>
                        <select name="course_id" required class="w-full px-4 py-2.5 bg-gray-50 border rounded-xl">
                            <option value="">Select Course...</option>
                            <?php while($c = $courses->fetch_assoc()): ?>
                                <option value="<?= $c['id'] ?>"><?= esc($c['title']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase mb-2">Batch</label>
                        <select name="batch_id" required class="w-full px-4 py-2.5 bg-gray-50 border rounded-xl">
                            <option value="">Select Batch...</option>
                            <?php while($b = $batches->fetch_assoc()): ?>
                                <option value="<?= $b['id'] ?>"><?= esc($b['batch_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-xs font-bold text-gray-400 uppercase mb-2">Total Marks</label>
                            <input type="number" name="total_marks" value="100" class="w-full px-4 py-2.5 bg-gray-50 border rounded-xl">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-400 uppercase mb-2">Duration (Minutes)</label>
                            <input type="number" name="duration_minutes" value="60" class="w-full px-4 py-2.5 bg-gray-50 border rounded-xl">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase mb-2">Submission Deadline</label>
                        <input type="datetime-local" name="due_date" required class="w-full px-4 py-2.5 bg-gray-50 border rounded-xl">
                    </div>

                </div>

                <div class="flex justify-end gap-3">
                    <a href="assignments.php" class="px-6 py-2.5 rounded-xl text-sm font-bold text-gray-500">Cancel</a>
                    <button type="submit" name="create_assignment" class="bg-indigo-600 text-white px-8 py-2.5 rounded-xl text-sm font-bold shadow">
                        Save & Add Questions →
                    </button>
                </div>
            </form>

        </div>

    </div>
</main>

<script> lucide.createIcons(); </script>
</body>
</html>
