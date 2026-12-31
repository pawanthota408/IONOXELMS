<?php
/* =============================
   CONFIG & ERROR HANDLING
============================= */
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";
require_once __DIR__ . '/../../includes/meet.php';
date_default_timezone_set('Asia/Kolkata');

/* =============================
   PHPMailer Includes
============================= */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../../phpmailer/src/PHPMailer.php';
require '../../phpmailer/src/SMTP.php';
require '../../phpmailer/src/Exception.php';

/* =============================
   AUTH CHECK
============================= */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    header("Location: index.php");
    exit;
}

/* =============================
   FETCH DROPDOWNS
============================= */
$batch_options = $conn->query("SELECT id, batch_name FROM batches ORDER BY start_date DESC")->fetch_all(MYSQLI_ASSOC);
$course_options = $conn->query("SELECT id, title FROM courses ORDER BY title ASC")->fetch_all(MYSQLI_ASSOC);
$trainer_options = $conn->query("SELECT id, name FROM trainers ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

/* =============================
   AJAX REQUESTS
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    ob_clean();
    header('Content-Type: application/json');

    $action = $_POST['action'];

    /* =============================
       ADD NEW SCHEDULE
    ============================== */
    if ($action === 'add') {
        $batch_id   = intval($_POST['batch_id']);
        $course_id  = intval($_POST['course_id']);
        $trainer_id = intval($_POST['trainer_id']);
        $start_date = $_POST['start_date'];
        $start_time = $_POST['start_time'] . ":00";
        $end_time   = !empty($_POST['end_time']) ? $_POST['end_time'] . ":00" : NULL;

        $room_type = ($_POST['room_type'] ?? 'external') === 'internal' ? 'internal' : 'external';
        $link      = trim($_POST['meeting_link'] ?? '');
        if ($room_type === 'internal') {
            $link = ''; // empty link = built-in Ionoxe Meet room
        } elseif ($link === '') {
            echo json_encode(["status"=>"error","message"=>"Meeting link is required for external classes"]);
            exit;
        }

        if (!$batch_id || !$course_id || !$trainer_id || !$start_date || !$start_time) {
            echo json_encode(["status"=>"error","message"=>"All fields required"]);
            exit;
        }

        $stmt = $conn->prepare("
            INSERT INTO training_schedules 
            (batch_id, course_id, trainer_id, start_date, start_time, end_time, meeting_link, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("iiissss", $batch_id, $course_id, $trainer_id, $start_date, $start_time, $end_time, $link);

        if ($stmt->execute()) {
            $new_schedule_id = (int) $conn->insert_id;
            $join_link       = meet_schedule_url($new_schedule_id, $link);

            /* =============================
               FETCH STUDENTS FOR EMAIL
            ============================== */
            $stu = $conn->prepare("
                SELECT s.name, s.email 
                FROM enrollments e 
                JOIN students s ON e.student_id = s.id
                WHERE e.course_id=? AND e.batch_id=?
            ");
            $stu->bind_param("ii", $course_id, $batch_id);
            $stu->execute();
            $students = $stu->get_result();

            /* =============================
               FETCH LABELS
            ============================== */
            $batch_name   = array_column($batch_options, 'batch_name', 'id')[$batch_id];
            $course_name  = array_column($course_options, 'title', 'id')[$course_id];
            $trainer_name = array_column($trainer_options, 'name', 'id')[$trainer_id];

            /* =============================
               SEND STUDENT EMAIL NOTIFICATION
            ============================== */
            while($s = $students->fetch_assoc()) {
                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'ionoxtech@gmail.com';
                    $mail->Password   = 'abfrweqbwsmjjwru'; // App Password
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom('ionoxtech@gmail.com', 'IONOXE LMS');
                    $mail->addAddress($s['email'], $s['name']);
                    $mail->isHTML(true);

                    $mail->Subject = "IoNoxe Tech Today's Class Scheduled - $course_name";

                    $mail->Body = "
                        <h3>Hello {$s['name']} 👋</h3>
                        <p>Your Today's class has been scheduled!</p>

                        <p>
                        <strong>Course:</strong> $course_name<br>
                        <strong>Trainer:</strong> $trainer_name<br>
                        <strong>Date:</strong> $start_date<br>
                        <strong>Time:</strong> ".date('h:i A', strtotime($start_time))."
                        </p>
                    ";

                    if (!empty($join_link)) {
                        $safe_link = htmlspecialchars($join_link, ENT_QUOTES, 'UTF-8');
                        $mail->Body .= "<p><strong>Join Class:</strong> <a href='$safe_link'>Open Ionoxe Meet</a></p>";
                    }

                    $mail->Body .= "<br><p>Regards,<br>IONOXE TECH TEAM</p>";
                    $mail->send();

                } catch (Exception $e) {}
            }

            /* =============================
               NOTIFY TRAINER
            ============================== */
            $trainer_info = $conn->query("SELECT name, email FROM trainers WHERE id=$trainer_id")->fetch_assoc();

            if ($trainer_info && !empty($trainer_info['email'])) {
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
                    $mail->addAddress($trainer_info['email'], $trainer_info['name']);
                    $mail->isHTML(true);

                    $mail->Subject = "You Have a Class Scheduled - $course_name";

                    $mail->Body = "
                        <h3>Hello {$trainer_info['name']} 👋</h3>
                        <p>A new class session has been scheduled.</p>
                        <p>
                        <strong>Course:</strong> $course_name<br>
                        <strong>Date:</strong> $start_date<br>
                        <strong>Time:</strong> ".date('h:i A', strtotime($start_time))."
                        </p>
                    ";

                    if (!empty($join_link)) {
                        $safe_link = htmlspecialchars($join_link, ENT_QUOTES, 'UTF-8');
                        $mail->Body .= "<p><strong>Join Class:</strong> <a href='$safe_link'>Open Ionoxe Meet</a></p>";
                    }

                    $mail->Body .= "<br><p>Regards,<br>IONOXE TECH TEAM</p>";
                    $mail->send();

                } catch (Exception $e) {}
            }

            echo json_encode(["status"=>"success"]);
        } else {
            echo json_encode(["status"=>"error","message"=>$conn->error]);
        }
        exit;
    }
    
    /* =============================
       UPDATE SCHEDULE
    ============================== */
    if ($action === 'update') {
        $id         = intval($_POST['id']);
        $batch_id   = intval($_POST['batch_id']);
        $course_id  = intval($_POST['course_id']);
        $trainer_id = intval($_POST['trainer_id']);
        $start_date = $_POST['start_date'];
        $start_time = $_POST['start_time'] . ":00";
        $end_time   = !empty($_POST['end_time']) ? $_POST['end_time'] . ":00" : NULL;

        $room_type = ($_POST['room_type'] ?? 'external') === 'internal' ? 'internal' : 'external';
        $link      = trim($_POST['meeting_link'] ?? '');
        if ($room_type === 'internal') {
            $link = '';
        } elseif ($link === '') {
            echo json_encode(["status"=>"error","message"=>"Meeting link is required for external classes"]);
            exit;
        }

        $stmt = $conn->prepare("
            UPDATE training_schedules 
            SET batch_id=?, course_id=?, trainer_id=?, start_date=?, start_time=?, end_time=?, meeting_link=? 
            WHERE id=?
        ");
        $stmt->bind_param("iiissssi", $batch_id, $course_id, $trainer_id, $start_date, $start_time, $end_time, $link, $id);

        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error"]);
        exit;
    }

    /* =============================
       DELETE SCHEDULE
    ============================== */
    if ($action === 'delete') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("DELETE FROM training_schedules WHERE id=?");
        $stmt->bind_param("i", $id);

        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error"]);
        exit;
    }

    exit;
}

/* =============================
   FETCH SCHEDULES FOR UI
============================= */
$query = "
    SELECT ts.*, b.batch_name, c.title AS course_title, t.name AS trainer_name
    FROM training_schedules ts
    LEFT JOIN batches b ON ts.batch_id=b.id
    LEFT JOIN courses c ON ts.course_id=c.id
    LEFT JOIN trainers t ON ts.trainer_id=t.id
    ORDER BY ts.start_date ASC, ts.start_time ASC
";

$result = $conn->query($query);
$schedules = $result->fetch_all(MYSQLI_ASSOC);

/* =============================
   CATEGORIZE SCHEDULES
============================= */
$today_schedules = [];
$upcoming_schedules = [];
$history_schedules = [];

$current_date = date('Y-m-d');

foreach ($schedules as $row) {
    $row['start_time_input'] = date('H:i', strtotime($row['start_time']));
    $row['end_time_input'] = ($row['end_time'] && $row['end_time']!='00:00:00') ? date('H:i', strtotime($row['end_time'])) : '';

    $date_only = date('Y-m-d', strtotime($row['start_date']));

    if ($date_only == $current_date) {
        $today_schedules[] = $row;
    } elseif ($date_only > $current_date) {
        $upcoming_schedules[] = $row;
    } else {
        $history_schedules[] = $row;
    }
}

/* Sort history DESC */
usort($history_schedules, function($a, $b) {
    return strtotime($b['start_date'].$b['start_time']) - strtotime($a['start_date'].$a['start_time']);
});

?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Schedules | Ionoxe LMS</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Inter', sans-serif; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    .tab-btn.active { background-color: #e0e7ff; color: #4338ca; border-color: #6366f1; }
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
        <nav class="flex-1 overflow-y-auto no-scrollbar py-4 px-3 space-y-1">
            <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard
            </a>
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Management</p>
            <a href="admins.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="shield" class="w-5 h-5"></i> Admins
            </a>
            <a href="batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layers" class="w-5 h-5"></i> Batches
            </a>
            <a href="trainers.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="briefcase" class="w-5 h-5"></i> Trainers
            </a>
            <a href="courses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="book-open" class="w-5 h-5"></i> Courses
            </a>
            <a href="schedules.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
                <i data-lucide="calendar" class="w-5 h-5"></i> Schedules
            </a>
            <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="users" class="w-5 h-5"></i> Students
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i> Sign Out
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        
        <header class="md:hidden bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Schedules</h1>
            </div>
            <button onclick="openAdd()" class="p-2 text-indigo-600 bg-indigo-50 rounded-full active:bg-indigo-100">
                <i data-lucide="plus" class="w-5 h-5"></i>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 pb-24 md:p-8 no-scrollbar">
            
            <div class="hidden md:flex justify-between items-center mb-6">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">Training Schedules</h1>
                    <p class="text-sm text-slate-500">Manage class timings and links.</p>
                </div>
                <button onclick="openAdd()" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium shadow-sm transition">
                    <i data-lucide="plus" class="w-4 h-4"></i> Add Schedule
                </button>
            </div>

            <div class="flex space-x-1 bg-slate-100 p-1 rounded-xl mb-6 w-full md:w-fit">
                <button onclick="switchTab('today')" id="tab-today" class="tab-btn active flex-1 md:flex-none px-4 py-2 rounded-lg text-sm font-medium text-slate-600 transition-all border border-transparent relative">
                    Today <span class="bg-indigo-600 text-white text-[10px] px-1.5 py-0.5 rounded-full ml-1"><?= count($today_schedules) ?></span>
                </button>
                <button onclick="switchTab('upcoming')" id="tab-upcoming" class="tab-btn flex-1 md:flex-none px-4 py-2 rounded-lg text-sm font-medium text-slate-600 transition-all border border-transparent">
                    Upcoming <span class="bg-slate-200 text-slate-600 text-[10px] px-1.5 py-0.5 rounded-full ml-1"><?= count($upcoming_schedules) ?></span>
                </button>
                <button onclick="switchTab('history')" id="tab-history" class="tab-btn flex-1 md:flex-none px-4 py-2 rounded-lg text-sm font-medium text-slate-600 transition-all border border-transparent">
                    History
                </button>
            </div>

            <div id="tab-content-container">
                
                <div id="view-today" class="view-section">
                    <?php if (count($today_schedules) > 0): ?>
                        <div class="grid gap-4">
                            <?php foreach ($today_schedules as $s): echo renderScheduleCard($s, true); endforeach; ?>
                        </div>
                    <?php else: ?>
                        <?php echo renderEmptyState("No classes scheduled for today."); ?>
                    <?php endif; ?>
                </div>

                <div id="view-upcoming" class="view-section hidden">
                    <?php if (count($upcoming_schedules) > 0): ?>
                        <div class="grid gap-4">
                            <?php foreach ($upcoming_schedules as $s): echo renderScheduleCard($s, false); endforeach; ?>
                        </div>
                    <?php else: ?>
                        <?php echo renderEmptyState("No upcoming classes."); ?>
                    <?php endif; ?>
                </div>

                <div id="view-history" class="view-section hidden">
                    <?php if (count($history_schedules) > 0): ?>
                        <div class="grid gap-4">
                            <?php foreach ($history_schedules as $s): echo renderScheduleCard($s, false, true); endforeach; ?>
                        </div>
                    <?php else: ?>
                        <?php echo renderEmptyState("No past classes found."); ?>
                    <?php endif; ?>
                </div>

            </div>

        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="home" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="schedules.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="calendar" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Schedule</span>
            </a>
            <div class="relative -top-5">
                <button onclick="openAdd()" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                    <i data-lucide="plus" class="w-6 h-6"></i>
                </button>
            </div>
            <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Students</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="user" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <div id="modal" class="fixed inset-0 z-[60] hidden bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-lg transform scale-100 transition-transform max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-5">
                <h3 id="modalTitle" class="text-lg font-bold text-slate-900">Add Schedule</h3>
                <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <form id="form">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="id">

                <div class="grid grid-cols-1 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Batch</label>
                        <select name="batch_id" id="batch_id" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                            <option value="">-- Select Batch --</option>
                            <?php foreach($batch_options as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['batch_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Trainer</label>
                        <select name="trainer_id" id="trainer_id" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                            <option value="">-- Select Trainer --</option>
                            <?php foreach($trainer_options as $t): ?>
                                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Course</label>
                        <select name="course_id" id="course_id" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                            <option value="">-- Select Course --</option>
                            <?php foreach($course_options as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div class="col-span-2 sm:col-span-1">
                        <label class="block text-sm font-medium text-slate-700 mb-1">Date</label>
                        <input type="date" name="start_date" id="start_date" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>
                    <div class="col-span-1">
                        <label class="block text-sm font-medium text-slate-700 mb-1">Start Time</label>
                        <input type="time" name="start_time" id="start_time" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>
                    <div class="col-span-1">
                        <label class="block text-sm font-medium text-slate-700 mb-1">End Time</label>
                        <input type="time" name="end_time" id="end_time" class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-slate-700 mb-2">Class Platform</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm cursor-pointer">
                            <input type="radio" name="room_type" value="internal" checked onchange="syncRoomType()">
                            <span><strong>Ionoxe Meet</strong> <span class="text-slate-500">(built-in WebRTC)</span></span>
                        </label>
                        <label class="flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm cursor-pointer">
                            <input type="radio" name="room_type" value="external" onchange="syncRoomType()">
                            <span><strong>External link</strong> <span class="text-slate-500">(Zoom / Google Meet)</span></span>
                        </label>
                    </div>
                </div>

                <div class="mb-6 hidden" id="linkWrap">
                    <label class="block text-sm font-medium text-slate-700 mb-1">Meeting Link</label>
                    <input type="url" name="meeting_link" id="meeting_link" placeholder="https://zoom.us/..." class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                </div>

                <div class="flex justify-end gap-3 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 shadow-sm">Save Schedule</button>
                </div>
            </form>
        </div>
    </div>

<script>
    lucide.createIcons();

    const modal = document.getElementById('modal');
    const form = document.getElementById('form');

    function syncRoomType() {
        const type = (form.querySelector('input[name="room_type"]:checked') || {}).value || 'internal';
        const wrap = document.getElementById('linkWrap');
        const input = document.getElementById('meeting_link');
        if (type === 'internal') {
            wrap.classList.add('hidden');
            input.value = '';
            input.required = false;
        } else {
            wrap.classList.remove('hidden');
            input.required = true;
        }
    }
    
    function switchTab(tabName) {
        document.querySelectorAll('.view-section').forEach(el => el.classList.add('hidden'));
        document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
        document.getElementById('view-' + tabName).classList.remove('hidden');
        document.getElementById('tab-' + tabName).classList.add('active');
    }

    function openAdd(){
        form.reset();
        document.getElementById('action').value = 'add';
        document.getElementById('id').value = '';
        document.getElementById('modalTitle').innerText = 'Schedule New Class';
        const internal = form.querySelector('input[name="room_type"][value="internal"]');
        if (internal) internal.checked = true;
        syncRoomType();
        modal.classList.remove('hidden');
    }

    function openEdit(d){
        openAdd(); 
        document.getElementById('modalTitle').innerText = 'Edit Schedule';
        document.getElementById('action').value = 'update';
        document.getElementById('id').value = d.id;
        document.getElementById('batch_id').value = d.batch_id;
        document.getElementById('course_id').value = d.course_id;
        document.getElementById('trainer_id').value = d.trainer_id;
        document.getElementById('start_date').value = d.start_date;
        document.getElementById('start_time').value = d.start_time_input;
        document.getElementById('end_time').value = d.end_time_input;
        const selectedType = d.room_type === 'internal' ? 'internal' : 'external';
        const radio = form.querySelector('input[name="room_type"][value="' + selectedType + '"]');
        if (radio) radio.checked = true;
        syncRoomType();
        if (selectedType === 'external') {
            document.getElementById('meeting_link').value = d.meeting_link || '';
        }
    }

    function closeModal(){ modal.classList.add('hidden'); }

    form.onsubmit = e => {
        e.preventDefault();
        fetch('', { method: 'POST', body: new FormData(form) })
        .then(r => r.json())
        .then(d => {
            if(d.status === 'success') location.reload();
            else alert(d.message);
        });
    }

    function deleteSchedule(id){
        if(!confirm('Delete this schedule?')) return;
        const fd = new FormData();
        fd.append('action', 'delete');
        fd.append('id', id);
        fetch('', { method: 'POST', body: fd }).then(() => location.reload());
    }
</script>

<?php
// PHP HELPER: Render Card HTML
function renderScheduleCard($s, $isToday = false, $isHistory = false) {
    $s['room_type'] = meet_is_internal_link($s['meeting_link'] ?? '') ? 'internal' : 'external';
    $joinUrl = meet_schedule_url($s['id'], $s['meeting_link'] ?? '');
    $json = htmlspecialchars(json_encode($s), ENT_QUOTES);
    $dateStr = date('M d, Y', strtotime($s['start_date']));
    $timeStr = date('h:i A', strtotime($s['start_time']));
    if (!empty($s['end_time'])) $timeStr .= ' - ' . date('h:i A', strtotime($s['end_time']));
    
    // Check if Live Now
    $isLive = false;
    if ($isToday) {
        $now = date('H:i:s');
        if ($now >= $s['start_time'] && (!$s['end_time'] || $now <= $s['end_time'])) {
            $isLive = true;
        }
    }

    $borderClass = $isLive ? 'border-l-4 border-l-red-500' : ($isToday ? 'border-l-4 border-l-green-500' : 'border-l-4 border-l-indigo-500');
    if ($isHistory) $borderClass = 'border-l-4 border-l-slate-300 opacity-75';

    $liveBadge = $isLive ? '<span class="animate-pulse bg-red-100 text-red-600 text-[10px] font-bold px-2 py-0.5 rounded border border-red-200 ml-2">● LIVE NOW</span>' : '';

    $html = '
    <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-200 hover:shadow-md transition-all '.$borderClass.' flex flex-col md:flex-row gap-4 justify-between items-start md:items-center">
        <div class="flex-1">
            <div class="flex items-center gap-2 mb-1">
                <span class="bg-slate-100 text-slate-600 text-[10px] font-bold px-2 py-0.5 rounded border border-slate-200 uppercase">'.$s['batch_name'].'</span>
                '.($s['room_type'] === 'internal' ? '<span class="bg-emerald-50 text-emerald-700 text-[10px] font-bold px-2 py-0.5 rounded border border-emerald-200">IONOXE MEET</span>' : '').'
                '.$liveBadge.'
            </div>
            <h3 class="font-bold text-slate-900 text-lg">'.htmlspecialchars($s['course_title']).'</h3>
            <p class="text-sm text-slate-500">Trainer: <span class="font-medium text-slate-700">'.htmlspecialchars($s['trainer_name']).'</span></p>
            <div class="flex items-center gap-4 mt-2 text-sm text-slate-600">
                <span class="flex items-center gap-1"><i data-lucide="calendar" class="w-4 h-4"></i> '.$dateStr.'</span>
                <span class="flex items-center gap-1"><i data-lucide="clock" class="w-4 h-4"></i> '.$timeStr.'</span>
            </div>
        </div>
        
        <div class="flex flex-row md:flex-col gap-2 w-full md:w-auto border-t md:border-t-0 pt-3 md:pt-0 border-slate-100">
            '.($joinUrl !== '' && !$isHistory ? '
            <a href="'.htmlspecialchars($joinUrl, ENT_QUOTES, 'UTF-8').'" target="_blank" rel="noopener" class="flex-1 md:flex-none flex items-center justify-center gap-2 bg-indigo-50 text-indigo-700 px-4 py-2 rounded-lg text-sm font-bold hover:bg-indigo-100 transition">
                <i data-lucide="video" class="w-4 h-4"></i> '.($s['room_type'] === 'internal' ? 'Join on Ionoxe Meet' : 'Join Class').'
            </a>
            ' : '').'
            <div class="flex gap-2">
                <button onclick="openEdit('.$json.')" class="flex-1 md:flex-none px-3 py-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm font-medium">Edit</button>
                <button onclick="deleteSchedule('.$s['id'].')" class="flex-1 md:flex-none px-3 py-2 rounded-lg border border-slate-200 text-red-600 hover:bg-red-50 text-sm font-medium">Delete</button>
            </div>
        </div>
    </div>';
    return $html;
}

function renderEmptyState($msg) {
    return '
    <div class="flex flex-col items-center justify-center py-12 text-slate-400 bg-white rounded-xl border border-slate-200 border-dashed">
        <i data-lucide="calendar-off" class="w-12 h-12 opacity-30 mb-2"></i>
        <p>'.$msg.'</p>
    </div>';
}
?>

</body>
</html>