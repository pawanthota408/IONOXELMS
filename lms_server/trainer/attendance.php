<?php
// ================================
// CONFIG + INIT
// ================================
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";
date_default_timezone_set('Asia/Kolkata');

// Auth check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: index.php");
    exit;
}

$trainer_id = $_SESSION['user_id'];
$students = [];

// ================================
// PHPMailer Setup
// ================================
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../phpmailer/src/PHPMailer.php';
require '../phpmailer/src/SMTP.php';
require '../phpmailer/src/Exception.php';

// ================================
// SAVE ATTENDANCE
// ================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {

    $batch_id  = intval($_POST['batch_id']);
    $course_id = intval($_POST['course_id']);
    $date      = $_POST['date'];
    $statuses  = $_POST['status'] ?? [];

    if ($batch_id && $course_id && $date && !empty($statuses)) {

        // Insert or Update Attendance
        $stmt = $conn->prepare("
            INSERT INTO attendance (student_id, course_id, date, status, created_at)
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE status = VALUES(status)
        ");

        foreach ($statuses as $student_id => $status) {
            $stmt->bind_param("iiss", $student_id, $course_id, $date, $status);
            $stmt->execute();
        }

        // ================================
        // SEND EMAIL TO STUDENTS
        // ================================
        foreach ($statuses as $student_id => $status) {

            $info = $conn->query("
                SELECT s.name, s.email, b.batch_name, c.title AS course_name
                FROM students s
                JOIN batches b ON s.batch_id = b.id
                JOIN courses c ON c.id = $course_id
                WHERE s.id = $student_id
            ")->fetch_assoc();

            if ($info && !empty($info['email'])) {

                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'ionoxtech@gmail.com';
                    $mail->Password   = 'abfrweqbwsmjjwru'; 
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom('ionoxtech@gmail.com', 'IONOXE LMS');
                    $mail->addAddress($info['email'], $info['name']);
                    $mail->isHTML(true);

                    $mail->Subject = "Attendance Update - {$info['course_name']} ($date)";

                    $color = ($status == 'Absent') ? 'red' : (($status == 'Present') ? 'green' : 'orange');

                    $mail->Body = "
                        <h3>Hello {$info['name']},</h3>
                        <p>Your attendance status has been updated:</p>
                        <p>
                            <strong>Course:</strong> {$info['course_name']}<br>
                            <strong>Batch:</strong> {$info['batch_name']}<br>
                            <strong>Date:</strong> {$date}<br>
                            <strong>Status:</strong> <span style='color:$color; font-weight:bold;'>$status</span>
                        </p>
                        <p>— IONOXE LMS Team</p>
                    ";

                    $mail->send();

                } catch (Exception $e) {
                    // optional: log $e->getMessage();
                }
            }
        }

        $_SESSION['flash_msg'] = "
        <div class='flex items-center gap-3 p-4 mb-6 text-emerald-700 bg-emerald-50 border border-emerald-100 rounded-xl'>
            <b>Success:</b> Attendance saved & mails sent.
        </div>";

    } else {
        $_SESSION['flash_msg'] = "
        <div class='flex items-center gap-3 p-4 mb-6 text-rose-700 bg-rose-50 border border-rose-100 rounded-xl'>
            <b>Error:</b> No students were marked.
        </div>";
    }

    header("Location: attendance.php?batch_id=$batch_id&course_id=$course_id&date=$date");
    exit;
}

// ================================
// FETCH FILTER OPTIONS
// ================================
$stmt = $conn->prepare("
    SELECT DISTINCT ts.batch_id, b.batch_name, ts.course_id, c.title
    FROM training_schedules ts
    JOIN batches b ON ts.batch_id = b.id
    JOIN courses c ON ts.course_id = c.id
    WHERE ts.trainer_id = ?
");
$stmt->bind_param("i", $trainer_id);
$stmt->execute();
$options = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ================================
// FETCH STUDENTS IF FILTER SELECTED
// ================================
$selected_batch  = $_GET['batch_id'] ?? '';
$selected_course = $_GET['course_id'] ?? '';
$selected_date   = $_GET['date'] ?? date('Y-m-d');

if ($selected_batch && $selected_course) {
    $stmt = $conn->prepare("
        SELECT s.id, s.name, s.student_id, a.status
        FROM students s
        JOIN enrollments e ON s.id = e.student_id
        LEFT JOIN attendance a ON s.id = a.student_id AND a.course_id = ? AND a.date = ?
        WHERE s.batch_id = ? AND e.course_id = ?
        ORDER BY s.name ASC
    ");
    $stmt->bind_param("isii", $selected_course, $selected_date, $selected_batch, $selected_course);
    $stmt->execute();
    $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Mark Attendance | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style> 
    body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; } 
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    
    /* Animation */
    @keyframes fadeInDown {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .animate-fade-in-down { animation: fadeInDown 0.3s ease-out; }

    /* Custom Radio Styles */
    .status-input:checked + div { font-weight: 700; transform: scale(1.05); }
    
    /* Present: Green */
    input[value="Present"]:checked + div {
        background-color: #d1fae5; color: #047857; border-color: #10b981; box-shadow: 0 4px 6px -1px rgba(16, 185, 129, 0.2);
    }
    /* Absent: Red */
    input[value="Absent"]:checked + div {
        background-color: #ffe4e6; color: #be123c; border-color: #f43f5e; box-shadow: 0 4px 6px -1px rgba(244, 63, 94, 0.2);
    }
    /* Late: Orange */
    input[value="Late"]:checked + div {
        background-color: #fef3c7; color: #b45309; border-color: #f59e0b; box-shadow: 0 4px 6px -1px rgba(245, 158, 11, 0.2);
    }
</style>
</head>

<body class="bg-slate-50 text-slate-900 h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
        <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-semibold tracking-tight text-white">Ionoxe LMS</span>
            </div>
        </div>
        <nav class="flex-1 py-6 px-3 space-y-1">
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard
            </a>
            <a href="my_batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="users" class="w-5 h-5"></i> My Batches
            </a>
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-lg shadow-indigo-900/50">
                <i data-lucide="check-square" class="w-5 h-5"></i> Mark Attendance
            </a>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="user" class="w-5 h-5"></i> My Profile
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i> Sign Out
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        
        <header class="md:hidden bg-white/80 backdrop-blur-md border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-bold text-slate-800 tracking-tight">Attendance</h1>
            </div>
            <div class="w-9 h-9 rounded-full bg-gradient-to-br from-indigo-500 to-violet-600 flex items-center justify-center text-white font-bold text-sm shadow-md shadow-indigo-200">
                <?= strtoupper(substr($_SESSION['name'] ?? 'T', 0, 1)) ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 pb-32 md:p-8 no-scrollbar">
            
            <div class="hidden md:flex justify-between items-end mb-8">
                <div>
                    <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight">Mark Attendance</h1>
                    <p class="text-slate-500 mt-1">Record and track daily student presence.</p>
                </div>
                <div class="flex items-center gap-3 bg-white px-4 py-2 rounded-full border border-slate-200 shadow-sm">
                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-indigo-500 to-violet-600 flex items-center justify-center text-white font-bold text-xs">
                        <?= strtoupper(substr($_SESSION['name'] ?? 'T', 0, 1)) ?>
                    </div>
                    <div class="text-left">
                        <p class="text-xs font-bold text-slate-800"><?= htmlspecialchars($_SESSION['name'] ?? 'Trainer') ?></p>
                        <p class="text-[10px] text-slate-500 font-semibold uppercase">Instructor</p>
                    </div>
                </div>
            </div>

            <?php if (isset($_SESSION['flash_msg'])): ?>
                <?= $_SESSION['flash_msg'] ?>
                <?php unset($_SESSION['flash_msg']); ?>
            <?php endif; ?>

            <div class="bg-white p-1 rounded-2xl shadow-sm border border-slate-200 mb-8">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-2 p-4">
                    <div class="md:col-span-5">
                        <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5 ml-1">Class</label>
                        <div class="relative group">
                            <i data-lucide="layers" class="absolute left-3.5 top-3.5 w-4 h-4 text-slate-400 group-focus-within:text-indigo-500 transition-colors"></i>
                            <select name="combo" id="comboSelector" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-3 text-sm font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition appearance-none cursor-pointer hover:bg-white" required onchange="updateFields(this)">
                                <option value="">Select Batch & Course</option>
                                <?php foreach ($options as $opt): ?>
                                    <?php 
                                        $val = $opt['batch_id'] . '|' . $opt['course_id']; 
                                        $isSelected = ($selected_batch == $opt['batch_id'] && $selected_course == $opt['course_id']) ? 'selected' : '';
                                    ?>
                                    <option value="<?= $val ?>" <?= $isSelected ?>>
                                        <?= htmlspecialchars($opt['batch_name'] . " — " . $opt['title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <i data-lucide="chevron-down" class="absolute right-3.5 top-3.5 w-4 h-4 text-slate-400 pointer-events-none"></i>
                        </div>
                        <input type="hidden" name="batch_id" id="h_batch" value="<?= $selected_batch ?>">
                        <input type="hidden" name="course_id" id="h_course" value="<?= $selected_course ?>">
                    </div>

                    <div class="md:col-span-4">
                        <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5 ml-1">Date</label>
                        <div class="relative group">
                            <i data-lucide="calendar" class="absolute left-3.5 top-3.5 w-4 h-4 text-slate-400 group-focus-within:text-indigo-500 transition-colors"></i>
                            <input type="date" name="date" value="<?= $selected_date ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-3 text-sm font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition hover:bg-white" required>
                        </div>
                    </div>

                    <div class="md:col-span-3">
                        <label class="block text-xs font-bold text-transparent uppercase tracking-wider mb-1.5 select-none">Action</label>
                        <button type="submit" class="w-full bg-slate-900 text-white font-bold py-3 rounded-xl hover:bg-slate-800 active:scale-95 transition-all shadow-lg shadow-slate-200 flex items-center justify-center gap-2">
                            Load List <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        </button>
                    </div>
                </form>
            </div>

            <?php if (!empty($students)): ?>
            <form method="POST">
                <input type="hidden" name="batch_id" value="<?= $selected_batch ?>">
                <input type="hidden" name="course_id" value="<?= $selected_course ?>">
                <input type="hidden" name="date" value="<?= $selected_date ?>">
                <input type="hidden" name="save_attendance" value="1">

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden mb-20">
                    <div class="bg-white px-6 py-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between sm:items-center gap-4">
                        <div>
                            <h3 class="font-bold text-slate-800 text-lg flex items-center gap-2">
                                Students
                                <span class="bg-slate-100 text-slate-600 text-xs px-2.5 py-0.5 rounded-full border border-slate-200 font-bold"><?= count($students) ?></span>
                            </h3>
                            <p class="text-xs text-slate-500 font-medium mt-0.5">
                                <?= date("l, F jS Y", strtotime($selected_date)) ?>
                            </p>
                        </div>
                        
                        <div class="flex gap-2 items-center">
                            <button type="button" onclick="markAll('Present')" class="text-[10px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-100 px-3 py-2 rounded-lg transition uppercase tracking-wide">
                                All Present
                            </button>
                            <button type="button" onclick="markAll('Absent')" class="text-[10px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-100 px-3 py-2 rounded-lg transition uppercase tracking-wide">
                                All Absent
                            </button>
                            <button type="submit" class="bg-indigo-600 text-white font-bold px-4 py-2 rounded-lg text-xs shadow-md hover:bg-indigo-700 transition flex items-center gap-1.5 ml-2">
                                <i data-lucide="save" class="w-3.5 h-3.5"></i> Save Now
                            </button>
                        </div>
                    </div>
                    
                    <div class="divide-y divide-slate-100">
                        <?php foreach ($students as $s): ?>
                        <div class="p-4 sm:px-6 hover:bg-slate-50 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-4 group">
                            
                            <div class="flex items-center gap-4">
                                <div class="w-10 h-10 rounded-full bg-gradient-to-br from-slate-100 to-slate-200 flex items-center justify-center text-slate-600 font-bold text-sm border border-slate-200 shadow-sm group-hover:from-indigo-100 group-hover:to-indigo-200 group-hover:text-indigo-700 group-hover:border-indigo-200 transition-all">
                                    <?= strtoupper(substr($s['name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <p class="font-bold text-slate-900 text-sm group-hover:text-indigo-700 transition-colors"><?= htmlspecialchars($s['name']) ?></p>
                                    <p class="text-xs text-slate-400 font-mono mt-0.5">ID: <?= htmlspecialchars($s['student_id']) ?></p>
                                </div>
                            </div>

                            <div class="flex bg-slate-50 p-1 rounded-xl border border-slate-200 w-full sm:w-auto">
                                <label class="cursor-pointer relative flex-1 sm:flex-none">
                                    <input type="radio" name="status[<?= $s['id'] ?>]" value="Present" class="status-input peer sr-only" <?= ($s['status'] === 'Present') ? 'checked' : '' ?>>
                                    <div class="w-full sm:w-16 h-9 flex items-center justify-center rounded-lg text-xs font-medium text-slate-500 border border-transparent transition-all hover:bg-white hover:text-slate-700 hover:shadow-sm">
                                        Present
                                    </div>
                                </label>

                                <label class="cursor-pointer relative flex-1 sm:flex-none">
                                    <input type="radio" name="status[<?= $s['id'] ?>]" value="Absent" class="status-input peer sr-only" <?= ($s['status'] === 'Absent') ? 'checked' : '' ?>>
                                    <div class="w-full sm:w-16 h-9 flex items-center justify-center rounded-lg text-xs font-medium text-slate-500 border border-transparent transition-all hover:bg-white hover:text-slate-700 hover:shadow-sm">
                                        Absent
                                    </div>
                                </label>

                                <label class="cursor-pointer relative flex-1 sm:flex-none">
                                    <input type="radio" name="status[<?= $s['id'] ?>]" value="Late" class="status-input peer sr-only" <?= ($s['status'] === 'Late') ? 'checked' : '' ?>>
                                    <div class="w-full sm:w-16 h-9 flex items-center justify-center rounded-lg text-xs font-medium text-slate-500 border border-transparent transition-all hover:bg-white hover:text-slate-700 hover:shadow-sm">
                                        Late
                                    </div>
                                </label>
                            </div>

                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="fixed bottom-0 left-0 md:left-64 right-0 p-4 bg-white/80 backdrop-blur-md border-t border-slate-200 z-30 flex justify-end items-center gap-4">
                        <span class="text-xs text-slate-400 hidden sm:inline-block">Ensure all students are marked before saving.</span>
                        <button type="submit" class="w-full sm:w-auto bg-indigo-600 text-white font-bold px-8 py-3 rounded-xl shadow-lg shadow-indigo-200 hover:bg-indigo-700 hover:shadow-indigo-300 hover:-translate-y-0.5 active:scale-95 transition-all flex items-center justify-center gap-2">
                            <i data-lucide="save" class="w-4 h-4"></i> Save Attendance
                        </button>
                    </div>
                </div>
            </form>

            <?php elseif ($selected_batch && $selected_course): ?>
                <div class="flex flex-col items-center justify-center py-20 px-4 bg-white rounded-2xl border border-slate-200 border-dashed animate-fade-in-down">
                    <div class="w-20 h-20 bg-indigo-50 rounded-full flex items-center justify-center mb-4">
                        <i data-lucide="users" class="w-10 h-10 text-indigo-300"></i>
                    </div>
                    <h3 class="text-lg font-bold text-slate-800">No Students Found</h3>
                    <p class="text-slate-500 text-sm mt-1 text-center max-w-xs">There are no students enrolled in this batch for the selected course.</p>
                </div>

            <?php else: ?>
                <div class="flex flex-col items-center justify-center py-20 px-4 bg-white rounded-2xl border border-slate-200 border-dashed animate-fade-in-down">
                    <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mb-4">
                        <i data-lucide="mouse-pointer-click" class="w-10 h-10 text-slate-300"></i>
                    </div>
                    <h3 class="text-lg font-bold text-slate-800">Ready to Mark?</h3>
                    <p class="text-slate-500 text-sm mt-1 text-center max-w-xs">Select a Class and Date from the filters above to load the student list.</p>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-[100] shadow-lg">
        <div class="flex justify-around items-center h-16">
            <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="layout-dashboard" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="my_batches.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Batches</span>
            </a>
            <a href="attendance.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600 transition">
                <i data-lucide="check-square" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Mark</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="user" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <script>
        lucide.createIcons();
        
        function updateFields(select) {
            const val = select.value;
            if(val) {
                const parts = val.split('|');
                document.getElementById('h_batch').value = parts[0];
                document.getElementById('h_course').value = parts[1];
            } else {
                document.getElementById('h_batch').value = '';
                document.getElementById('h_course').value = '';
            }
        }

        // Quick Mark Logic
        function markAll(status) {
            const radios = document.querySelectorAll(`input[value="${status}"]`);
            radios.forEach(r => r.checked = true);
        }
    </script>
</body>
</html>