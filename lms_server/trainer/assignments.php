<?php
// --- CONFIGURATION ---
ini_set('display_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

define('ACCESS', true);
session_start();
require_once "config.php";

// Auth Check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: ../index.php");
    exit;
}

$trainer_id = $_SESSION['user_id'];

// --- HANDLE DELETE ASSIGNMENT ---
if (isset($_GET['delete_assignment_id'])) {
    $del_id = intval($_GET['delete_assignment_id']);
    
    // 1. Delete questions first (Foreign Key constraint safety)
    $conn->query("DELETE FROM assignment_questions WHERE assignment_id = $del_id");
    // 2. Delete results
    $conn->query("DELETE FROM assignment_results WHERE assignment_id = $del_id");
    // 3. Delete the assignment itself
    $conn->query("DELETE FROM assignments WHERE id = $del_id");
    
    header("Location: assignments.php?msg=deleted");
    exit;
}

// Fetch Assignments
$sql = "
    SELECT a.*, c.title as course_title,
           (SELECT COUNT(*) FROM assignment_results WHERE assignment_id = a.id) as submission_count
    FROM assignments a
    LEFT JOIN courses c ON a.course_id = c.id
    ORDER BY a.id DESC 
";
$result = $conn->query($sql);
?> 

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Assignments | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style> 
    body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; } 
    .no-scrollbar::-webkit-scrollbar { display: none; }
</style>
</head>

<body class="text-gray-900 h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-white border-r border-gray-200 h-full z-20">
        <div class="h-16 flex items-center px-6 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-bold text-gray-800">Ionoxe LMS</span>
            </div>
        </div>
         <nav class="flex-1 py-6 px-3 space-y-1">
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2 text-sm font-medium rounded-lg bg-gray-100 text-indigo-600">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard
            </a>
            <a href="my_batches.php" class="flex items-center gap-3 px-3 py-2 text-sm font-medium rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 transition">
                <i data-lucide="users" class="w-5 h-5"></i> My Batches
            </a>
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2 text-sm font-medium rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 transition">
                <i data-lucide="check-square" class="w-5 h-5"></i> Attendance
            </a>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2 text-sm font-medium rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 transition">
                <i data-lucide="user" class="w-5 h-5"></i> Profile
            </a>
        </nav>
        
         <div class="border-t border-gray-200 p-4">
            <a href="logout.php" class="flex items-center gap-3 px-3 py-2 text-sm font-medium rounded-lg text-red-600 hover:bg-red-50 transition">
                <i data-lucide="log-out" class="w-5 h-5"></i> Sign Out
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden bg-gray-50">
        
        <header class="md:hidden bg-white border-b border-gray-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40">
            <h1 class="text-lg font-bold text-gray-900">Assignments</h1>
            <a href="create_assignment.php" class="p-2 text-indigo-600 bg-indigo-50 rounded-lg">
                <i data-lucide="plus" class="w-5 h-5"></i>
            </a>
        </header>

        <div class="flex-1 overflow-y-auto p-4 pb-32 md:p-8 no-scrollbar">
            
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Assignments</h1>
                    <p class="text-sm text-gray-500 mt-1">Manage tasks and evaluate submissions.</p>
                </div>
                <a href="create_assignment.php" class="hidden md:flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-lg text-sm font-bold shadow-md transition">
                    <i data-lucide="plus-circle" class="w-4 h-4"></i> Create Assignment
                </a>
            </div>

            <?php if(isset($_GET['msg']) && $_GET['msg'] == 'deleted'): ?>
                <div class="mb-6 p-4 bg-red-50 border border-red-100 text-red-600 rounded-xl text-sm font-bold flex items-center gap-2">
                    <i data-lucide="trash-2" class="w-4 h-4"></i> Assignment deleted successfully.
                </div>
            <?php endif; ?>

            <?php if ($result->num_rows > 0): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php while($row = $result->fetch_assoc()): 
                        $is_expired = (!empty($row['due_date']) && strtotime($row['due_date']) < time());
                    ?>
                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm hover:shadow-md transition-all flex flex-col h-full overflow-hidden group">
                        
                        <div class="p-5 flex-1 relative">
                            <div class="absolute top-5 right-5 flex gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                <a href="add_questions.php?assignment_id=<?= $row['id'] ?>" class="p-1.5 bg-white border border-gray-200 rounded-lg text-gray-400 hover:text-indigo-600 hover:border-indigo-200 shadow-sm transition" title="Edit Questions">
                                    <i data-lucide="edit-3" class="w-4 h-4"></i>
                                </a>
                                <a href="assignments.php?delete_assignment_id=<?= $row['id'] ?>" onclick="return confirm('Careful! This will delete all questions and student results for this assignment. Continue?')" class="p-1.5 bg-white border border-gray-200 rounded-lg text-gray-400 hover:text-red-600 hover:border-red-200 shadow-sm transition" title="Delete Assignment">
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </a>
                            </div>

                            <div class="mb-3">
                                <?php if($is_expired): ?>
                                    <span class="text-[10px] font-bold text-red-600 bg-red-50 px-2 py-0.5 rounded uppercase border border-red-100">Closed</span>
                                <?php else: ?>
                                    <span class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded uppercase border border-emerald-100">Active</span>
                                <?php endif; ?>
                            </div>

                            <h3 class="text-lg font-bold text-gray-900 group-hover:text-indigo-600 transition-colors pr-10">
                                <?= htmlspecialchars($row['title']) ?>
                            </h3>
                            <p class="text-xs text-gray-400 font-medium mt-1 uppercase tracking-wider"><?= htmlspecialchars($row['course_title'] ?? 'Batch Course') ?></p>
                            
                            <div class="flex items-center gap-4 mt-4 text-xs font-semibold text-gray-500">
                                <span class="flex items-center gap-1.5"><i data-lucide="clock" class="w-3.5 h-3.5 text-gray-400"></i> <?= $row['duration_minutes'] ?>m</span>
                                <span class="flex items-center gap-1.5"><i data-lucide="award" class="w-3.5 h-3.5 text-gray-400"></i> <?= $row['total_marks'] ?> Pts</span>
                            </div>
                        </div>

                        <div class="px-5 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between">
                            <div class="flex flex-col">
                                <span class="text-[10px] font-bold text-gray-400 uppercase">Submissions</span>
                                <span class="text-sm font-bold text-gray-900"><?= $row['submission_count'] ?></span>
                            </div>
                            <a href="assignment_submissions.php?id=<?= $row['id'] ?>" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-xl text-xs font-bold transition shadow-sm flex items-center gap-2">
                                Review <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                            </a>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="flex flex-col items-center justify-center py-24 bg-white rounded-3xl border-2 border-dashed border-gray-200">
                    <div class="w-16 h-16 bg-gray-50 rounded-full flex items-center justify-center mb-4">
                        <i data-lucide="clipboard-list" class="w-8 h-8 text-gray-300"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-900">Your clipboard is empty</h3>
                    <p class="text-sm text-gray-400 mt-1 mb-6">Start by creating your first assignment for your batches.</p>
                    <a href="create_assignment.php" class="bg-indigo-600 text-white px-6 py-3 rounded-2xl font-bold text-sm shadow-lg shadow-indigo-100 transition hover:bg-indigo-700">Create Assignment</a>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="layout-dashboard" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="my_batches.php" class="flex flex-col items-center justify-center w-full h-full text-gray-400 hover:text-gray-900">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Batches</span>
            </a>
            <a href="attendance.php" class="flex flex-col items-center justify-center w-full h-full text-gray-400 hover:text-gray-900">
                <i data-lucide="check-square" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Mark</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-gray-400 hover:text-gray-900">
                <i data-lucide="user" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>


    <script> lucide.createIcons(); </script>
</body>
</html>