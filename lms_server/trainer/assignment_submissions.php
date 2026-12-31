<?php
// --- CONFIGURATION & DEBUGGING ---
ini_set('display_errors', 1);
error_reporting(E_ALL);
define('ACCESS', true);
session_start();
require_once "config.php";

// 1. Security Check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: ../index.php");
    exit;
}

$assignment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$cur = basename($_SERVER['PHP_SELF']);

// 2. Fetch Assignment Details
$stmt = $conn->prepare("SELECT a.*, c.title as course_title FROM assignments a LEFT JOIN courses c ON a.course_id = c.id WHERE a.id = ?");
$stmt->bind_param("i", $assignment_id);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();

if (!$assignment) die("Assignment not found.");

// 3. Fetch Submissions
$sql = "
    SELECT r.*, s.name as student_name, s.email, s.student_id as roll_number
    FROM assignment_results r 
    JOIN students s ON r.student_id = s.id 
    WHERE r.assignment_id = ? 
    ORDER BY r.submitted_at DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $assignment_id);
$stmt->execute();
$submissions = $stmt->get_result();

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Submissions | Ionoxe LMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style> 
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; } 
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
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
        
        <header class="bg-white border-b border-gray-200 h-14 flex items-center justify-between px-4 md:px-8 shrink-0 z-20">
            <div class="flex items-center gap-3">
                <a href="assignments.php" class="p-2 hover:bg-gray-100 rounded-full text-gray-500 transition">
                    <i data-lucide="arrow-left" class="w-5 h-5"></i>
                </a>
                <h1 class="text-sm font-semibold text-slate-800">Review Submissions</h1>
            </div>
            <div class="flex items-center gap-4">
                <div class="hidden md:block text-right">
                    <p class="text-sm font-medium text-slate-700 leading-tight"><?= esc($_SESSION['name'] ?? 'Trainer') ?></p>
                    <p class="text-[10px] text-slate-500 uppercase">Instructor</p>
                </div>
                <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-700 font-bold border border-indigo-200 text-xs">
                    <?= strtoupper(substr($_SESSION['name'] ?? 'T', 0, 1)) ?>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 no-scrollbar pb-32">
            <div class="max-w-6xl mx-auto space-y-6">

                
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2 mb-1">
                                <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-600 text-[10px] font-bold uppercase tracking-wider border border-indigo-100">
                                    <?= esc($assignment['course_title'] ?? 'LMS Course') ?>
                                </span>
                            </div>
                            <h2 class="text-xl font-bold text-gray-900"><?= esc($assignment['title']) ?></h2>
                            <p class="text-xs text-gray-400 mt-1 flex items-center gap-1">
                                <i data-lucide="info" class="w-3 h-3"></i> Total marks for this task: <?= $assignment['total_marks'] ?>
                            </p>
                        </div>
                        <div class="flex items-center gap-6 border-t md:border-t-0 md:border-l border-gray-100 pt-4 md:pt-0 md:pl-6">
                            <div class="text-center">
                                <p class="text-[10px] font-bold text-gray-400 uppercase">Submissions</p>
                                <p class="text-lg font-bold text-indigo-600"><?= $submissions->num_rows ?></p>
                            </div>
                            <div class="text-center">
                                <p class="text-[10px] font-bold text-gray-400 uppercase">Status</p>
                                <span class="text-xs font-bold text-emerald-600">Collecting</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-gray-50/50 border-b border-gray-100">
                                    <th class="px-6 py-4 text-[11px] font-bold text-gray-400 uppercase tracking-wider">Student</th>
                                    <th class="px-6 py-4 text-[11px] font-bold text-gray-400 uppercase tracking-wider">Submitted On</th>
                                    <th class="px-6 py-4 text-[11px] font-bold text-gray-400 uppercase tracking-wider">Proctoring</th>
                                    <th class="px-6 py-4 text-[11px] font-bold text-gray-400 uppercase tracking-wider text-center">Score</th>
                                    <th class="px-6 py-4 text-[11px] font-bold text-gray-400 uppercase tracking-wider text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <?php if($submissions->num_rows > 0): ?>
                                    <?php while($row = $submissions->fetch_assoc()): 
                                        $is_graded = ($row['obtained_marks'] > 0 || $row['score'] > 0);
                                    ?>
                                    <tr class="hover:bg-gray-50/50 transition-colors">
                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-lg bg-gray-100 flex items-center justify-center text-gray-500 font-bold text-xs uppercase shrink-0">
                                                    <?= substr($row['student_name'], 0, 1) ?>
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="text-sm font-semibold text-gray-800 truncate"><?= esc($row['student_name']) ?></p>
                                                    <p class="text-[10px] text-gray-400 truncate"><?= esc($row['roll_number']) ?></p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <p class="text-xs text-gray-600"><?= date('M d, Y', strtotime($row['submitted_at'])) ?></p>
                                            <p class="text-[10px] text-gray-400 mt-0.5"><?= date('h:i A', strtotime($row['submitted_at'])) ?></p>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if($row['violations'] > 0): ?>
                                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-red-600 bg-red-50 px-2 py-0.5 rounded-full border border-red-100">
                                                    <i data-lucide="alert-circle" class="w-3 h-3"></i> <?= $row['violations'] ?> Flags
                                                </span>
                                            <?php else: ?>
                                                <span class="text-[10px] font-bold text-emerald-600 flex items-center gap-1">
                                                    <i data-lucide="shield-check" class="w-3 h-3"></i> Secure
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-center">
    <?php 
    // Logic to determine grading state
    $obtained = (float)($row['obtained_marks'] ?? 0);
    $total = (float)($assignment['total_marks'] ?? 0);
    $percentage = ($total > 0) ? round(($obtained / $total) * 100) : 0;
    
    // Check if the assignment contains descriptive/file questions that need manual review
    // Note: You can pass a 'has_manual' flag from your previous query for better performance
    $needs_review = ($obtained == 0 && !$is_graded); 
    ?>

    <?php if ($is_graded): ?>
        <div class="inline-block text-center">
            <p class="text-sm font-bold text-gray-800">
                <?= $obtained ?> <span class="text-gray-400 font-normal">/ <?= $total ?></span>
            </p>
            <div class="flex items-center justify-center gap-1 mt-0.5">
                <span class="text-[9px] px-1.5 py-0.5 rounded-full font-bold uppercase tracking-tighter <?= $percentage >= 50 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600' ?>">
                    <?= $percentage ?>% Score
                </span>
            </div>
        </div>
    <?php elseif ($row['violations'] > 5): ?>
        <span class="text-[10px] font-bold text-red-600 bg-red-50 px-2 py-0.5 rounded-md border border-red-100 uppercase">Review Required</span>
    <?php else: ?>
        <span class="text-[10px] font-bold text-amber-500 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-100 uppercase tracking-tight italic">
            Waiting for Grade
        </span>
    <?php endif; ?>
</td>
                 
                                        <td class="px-6 py-4 text-right">
                                            <a href="grade_submission.php?id=<?= $row['id'] ?>" class="inline-flex items-center gap-2 bg-white border border-gray-200 hover:border-indigo-500 hover:text-indigo-600 text-gray-700 text-xs font-bold py-2 px-4 rounded-lg transition shadow-sm">
                                                <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Review
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="px-6 py-16 text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="w-12 h-12 bg-gray-50 rounded-full flex items-center justify-center mb-3">
                                                    <i data-lucide="inbox" class="w-6 h-6 text-gray-300"></i>
                                                </div>
                                                <p class="text-sm text-gray-400 font-medium">No submissions found for this task yet.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-gray-400 transition">
                <i data-lucide="layout-dashboard" class="w-6 h-6"></i>
            </a>
            <a href="my_batches.php" class="flex flex-col items-center justify-center w-full h-full text-gray-400 transition">
                <i data-lucide="users" class="w-6 h-6"></i>
            </a>
            <a href="assignments.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600 transition">
                <i data-lucide="file-text" class="w-6 h-6"></i>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-gray-400 transition">
                <i data-lucide="user" class="w-6 h-6"></i>
            </a>
        </div>
    </nav>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>