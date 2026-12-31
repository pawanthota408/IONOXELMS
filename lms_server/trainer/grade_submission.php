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

$result_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$cur = basename($_SERVER['PHP_SELF']);

// 2. Handle Score Update Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $marks = intval($_POST['marks']);
    $total = intval($_POST['total_marks']);
    $score_percentage = ($total > 0) ? round(($marks / $total) * 100) : 0;

    $stmt = $conn->prepare("UPDATE assignment_results SET obtained_marks = ?, score = ? WHERE id = ?");
    $stmt->bind_param("iii", $marks, $score_percentage, $result_id);
    
    if ($stmt->execute()) {
        header("Location: grade_submission.php?id=" . $result_id . "&success=1");
        exit();
    }
}

// 3. Fetch Data (Result + Student + Assignment)
$query = "
    SELECT r.*, s.name as student_name, a.title, a.total_marks as max_marks, a.id as assignment_id
    FROM assignment_results r
    JOIN students s ON r.student_id = s.id
    JOIN assignments a ON r.assignment_id = a.id
    WHERE r.id = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $result_id);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();

if (!$data) die("Submission not found.");

// 4. Fetch Questions
$q_stmt = $conn->prepare("SELECT * FROM assignment_questions WHERE assignment_id = ? ORDER BY id ASC");
$q_stmt->bind_param("i", $data['assignment_id']);
$q_stmt->execute();
$questions = $q_stmt->get_result();

// 5. Decode Answers
$student_answers = json_decode($data['answers'] ?? '[]', true) ?: [];

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Review: <?= esc($data['student_name']) ?> | Ionoxe LMS</title>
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
        
        <header class="bg-white border-b border-gray-200 px-4 md:px-8 py-3 flex flex-col md:flex-row md:items-center justify-between gap-4 sticky top-0 z-30 shadow-sm">
            <div class="flex items-center gap-3">
                <a href="assignment_submissions.php?id=<?= $data['assignment_id'] ?>" class="p-2 hover:bg-gray-100 rounded-full text-gray-500 transition">
                    <i data-lucide="arrow-left" class="w-5 h-5"></i>
                </a>
                <div>
                    <h1 class="font-bold text-gray-900 leading-tight"><?= esc($data['student_name']) ?></h1>
                    <p class="text-[11px] font-medium text-gray-400 uppercase tracking-wider"><?= esc($data['title']) ?></p>
                </div>
            </div>

            <form method="POST" class="flex items-center gap-3 bg-gray-50 md:bg-transparent p-2 md:p-0 rounded-lg">
                <div class="flex items-center gap-2 px-3 py-1.5 bg-white border border-gray-200 rounded-lg shadow-sm">
                    <span class="text-[10px] font-bold text-gray-400 uppercase">Score:</span>
                    <input type="number" name="marks" value="<?= $data['obtained_marks'] ?>" max="<?= $data['max_marks'] ?>" class="w-12 text-center font-bold text-indigo-600 outline-none">
                    <span class="text-gray-300">/</span>
                    <span class="text-sm font-semibold text-gray-500"><?= $data['max_marks'] ?></span>
                    <input type="hidden" name="total_marks" value="<?= $data['max_marks'] ?>">
                </div>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-xs font-bold transition shadow-sm flex items-center gap-2">
                    <i data-lucide="save" class="w-3.5 h-3.5"></i> Update Grade
                </button>
            </form>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 no-scrollbar pb-32">
            <div class="max-w-4xl mx-auto space-y-6">

                <?php if(isset($_GET['success'])): ?>
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl flex items-center gap-2 animate-pulse">
                        <i data-lucide="check-circle" class="w-5 h-5"></i> <span class="text-sm font-medium">Grade updated successfully!</span>
                    </div>
                <?php endif; ?>

                <?php if($data['violations'] > 0): ?>
                    <div class="bg-red-50 border border-red-100 p-4 rounded-2xl flex items-start gap-4 shadow-sm">
                        <div class="bg-red-100 p-2 rounded-xl text-red-600 shrink-0">
                            <i data-lucide="shield-alert" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-red-900 text-sm">Suspicious Activity</h3>
                            <p class="text-xs text-red-700 mt-1 leading-relaxed">The student triggered <strong><?= $data['violations'] ?> violations</strong> (tab switches) during the attempt.</p>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="space-y-4">
                    <?php 
                    $i = 1;
                    while($q = $questions->fetch_assoc()): 
                        $q_id = $q['id'];
                        $type = strtolower($q['type']);
                        $answer = $student_answers[$q_id] ?? null;
                        $correct_ans = trim($q['correct_answer']);
                    ?>
                    <div class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden transition-all hover:border-gray-300">
                        <div class="bg-gray-50/50 px-6 py-3 border-b border-gray-100 flex justify-between items-center text-gray-500 font-bold uppercase tracking-widest text-[10px]">
                            <span>Question <?= $i++ ?></span>
                            <span class="bg-white border border-gray-200 px-2 py-0.5 rounded"><?= $q['marks'] ?> Pts</span>
                        </div>

                        <div class="p-6">
                            <p class="text-sm md:text-base font-semibold text-gray-800 mb-6 leading-relaxed"><?= nl2br(htmlspecialchars($q['question'])) ?></p>

                            <?php if($type === 'mcq'): 
    $options = json_decode($q['options'], true) ?: [];
    
    // 1. Normalize both for comparison
    // Use the correct column name from your DB (likely 'correct_option' or 'correct_answer')
    $actual_correct = trim((string)($q['correct_option'] ?? $q['correct_answer'] ?? ''));
    $student_choice = trim((string)($answer ?? ''));
    
    $is_correct = (strcasecmp($student_choice, $actual_correct) === 0 && $student_choice !== '');
?>
    <div class="grid gap-2">
        <?php foreach($options as $key => $val): 
            $current_key = trim((string)$key);
            $rowClass = 'border-gray-100 bg-white text-gray-600';
            $icon = '';

            // 2. Logic for highlighting choices
            if ($student_choice === $current_key) {
                if ($is_correct) {
                    // Student picked this and it is CORRECT
                    $rowClass = 'border-emerald-200 bg-emerald-50/30 text-emerald-800 font-medium';
                    $icon = '<i data-lucide="check-circle-2" class="text-emerald-600 w-4 h-4"></i>';
                } else {
                    // Student picked this and it is WRONG
                    $rowClass = 'border-red-200 bg-red-50/30 text-red-800';
                    $icon = '<i data-lucide="x-circle" class="text-red-600 w-4 h-4"></i>';
                }
            } elseif ($current_key === $actual_correct) {
                // This is the correct answer, but the student didn't pick it
                $rowClass = 'border-indigo-200 bg-indigo-50/20 border-dashed text-indigo-700 font-medium';
                $icon = '<i data-lucide="check" class="text-indigo-400 w-4 h-4"></i>';
            }
        ?>
        <div class="flex items-center justify-between p-3 border rounded-xl text-xs <?= $rowClass ?>">
            <div class="flex items-center gap-3">
                <span class="w-6 h-6 flex items-center justify-center rounded-lg bg-white border border-gray-100 text-[10px] font-bold shadow-sm"><?= esc($key) ?></span>
                <span><?= esc($val) ?></span>
            </div>
            <?= $icon ?>
        </div>
        <?php endforeach; ?>
    </div>
                            <?php elseif($type === 'descriptive' || strpos($answer, 'FILE:') !== false): ?>
                                <div class="p-4 bg-gray-50 border border-gray-100 rounded-xl space-y-3">
                                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Submitted Files</p>
                                    <?php if($answer): 
                                        $files = explode(' | ', $answer);
                                        foreach($files as $f):
                                            $path = str_replace('FILE:', '', $f);
                                            $url = "../uploads/assignments/" . trim($path);
                                    ?>
                                        <a href="<?= $url ?>" target="_blank" class="flex items-center gap-3 p-3 bg-white border border-gray-200 rounded-xl hover:border-indigo-400 transition group shadow-sm">
                                            <div class="w-9 h-9 bg-indigo-50 text-indigo-600 rounded-lg flex items-center justify-center shrink-0">
                                                <i data-lucide="file" class="w-4 h-4"></i>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-xs font-bold text-gray-700 truncate"><?= esc($path) ?></p>
                                                <p class="text-[10px] text-indigo-500 font-medium">Click to Preview</p>
                                            </div>
                                            <i data-lucide="external-link" class="w-4 h-4 text-gray-300 group-hover:text-indigo-400"></i>
                                        </a>
                                    <?php endforeach; else: ?>
                                        <p class="text-xs text-gray-400 italic">No files provided.</p>
                                    <?php endif; ?>
                                </div>

                            <?php else: ?>
                                <div class="p-4 bg-gray-50 border border-gray-100 rounded-xl">
                                    <p class="text-[10px] font-bold text-gray-400 uppercase mb-2 tracking-wider">Student Response</p>
                                    <div class="text-xs text-gray-700 whitespace-pre-wrap font-mono leading-relaxed bg-white p-3 border border-gray-100 rounded-lg">
                                        <?= esc($answer ?: 'Empty submission') ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>

            </div>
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


    <script>
        lucide.createIcons();
    </script>
</body>
</html>