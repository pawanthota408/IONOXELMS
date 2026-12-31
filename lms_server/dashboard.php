<?php
// --- ENABLE ERROR REPORTING ---
ini_set('display_errors', 1);
error_reporting(E_ALL);
define('ACCESS', true);
session_start();
require_once "config.php";
require_once __DIR__ . '/includes/meet.php';
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);

// ── HELPERS ──────────────────────────────────────────────────────────────────
function esc($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}
function short_desc($text, $max = 60) {
    $text = $text ?? '';
    return mb_strlen($text) > $max
        ? htmlspecialchars(mb_substr($text, 0, $max), ENT_QUOTES, 'UTF-8') . '...'
        : htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// ── STUDENT ───────────────────────────────────────────────────────────────────
$student_res = $conn->query("SELECT * FROM students WHERE id = $student_id LIMIT 1");
if (!$student_res || $student_res->num_rows === 0) die("Student not found.");
$student  = $student_res->fetch_assoc();
$batch_id = $conn->real_escape_string($student['batch_id'] ?? '');

// ── SCHEDULE TABLE CHECKS ─────────────────────────────────────────────────────
$schedules_check = $conn->query("SHOW TABLES LIKE 'training_schedules'");
$has_schedules   = ($schedules_check && $schedules_check->num_rows > 0);
$has_student_col = false;
if ($has_schedules) {
    $col_check       = $conn->query("SHOW COLUMNS FROM training_schedules LIKE 'student_id'");
    $has_student_col = ($col_check && $col_check->num_rows > 0);
}
$sched_where = $has_student_col
    ? "(ts.student_id = $student_id OR ts.batch_id = '$batch_id')"
    : "ts.batch_id = '$batch_id'";

// ── NEXT CLASS ────────────────────────────────────────────────────────────────
$next_class = null;
if ($has_schedules) {
    $nc_res = $conn->query("
        SELECT ts.id AS schedule_id, ts.start_date, ts.start_time, ts.end_time, ts.meeting_link,
               c.title AS course_title, t.name AS trainer_name
        FROM training_schedules ts
        JOIN courses c ON ts.course_id = c.id
        LEFT JOIN trainers t ON ts.trainer_id = t.id
        WHERE $sched_where
          AND (
                ts.start_date > CURDATE()
                OR (ts.start_date = CURDATE()
                    AND COALESCE(NULLIF(ts.end_time, '00:00:00'), ADDTIME(ts.start_time, '01:00:00')) >= CURTIME())
              )
        ORDER BY ts.start_date ASC, ts.start_time ASC
        LIMIT 1
    ");
    if ($nc_res && $nc_res->num_rows > 0) {
        $next_class = $nc_res->fetch_assoc();
    }
}

// ── COUNTS ────────────────────────────────────────────────────────────────────
$enrolled_res   = $conn->query("SELECT COUNT(*) FROM enrollments WHERE student_id = $student_id");
$enrolled_count = $enrolled_res ? (int)$enrolled_res->fetch_row()[0] : 0;

$quiz_count = 0;
$quiz_table = $conn->query("SHOW TABLES LIKE 'quizzes'");
if ($quiz_table && $quiz_table->num_rows > 0) {
    $quiz_res   = $conn->query("
        SELECT COUNT(*) FROM quizzes q
        JOIN enrollments e ON q.course_id = e.course_id
        WHERE e.student_id = $student_id
    ");
    $quiz_count = $quiz_res ? (int)$quiz_res->fetch_row()[0] : 0;
}

$assignments_pending = 0;
$assign_table        = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($assign_table && $assign_table->num_rows > 0) {
    $assign_res          = $conn->query("
        SELECT COUNT(*) FROM assignments a
        JOIN enrollments e ON a.course_id = e.course_id
        WHERE e.student_id = $student_id AND a.due_date > NOW()
    ");
    $assignments_pending = $assign_res ? (int)$assign_res->fetch_row()[0] : 0;
}

// ── JOBS ──────────────────────────────────────────────────────────────────────
$latest_jobs = [];
$job_table   = $conn->query("SHOW TABLES LIKE 'jobs'");
if ($job_table && $job_table->num_rows > 0) {
    $jobs_res = $conn->query("
        SELECT * FROM jobs
        WHERE status = 'active' OR status IS NULL
        ORDER BY id DESC LIMIT 3
    ");
    if ($jobs_res) {
        while ($row = $jobs_res->fetch_assoc()) {
            $latest_jobs[] = $row;
        }
    }
}

// ── COURSES ───────────────────────────────────────────────────────────────────
$courses_arr = [];
$courses_res = $conn->query("
    SELECT c.id, c.title, c.thumbnail, c.description
    FROM courses c
    JOIN enrollments e ON c.id = e.course_id
    WHERE e.student_id = $student_id
    LIMIT 3
");
if ($courses_res) {
    while ($row = $courses_res->fetch_assoc()) {
        $courses_arr[] = $row;
    }
}

// ── NOTIFICATIONS ─────────────────────────────────────────────────────────────
$notif_res   = $conn->query("
    SELECT COUNT(*) FROM notifications
    WHERE (recipient_type = 'all'
        OR (recipient_type = 'student' AND FIND_IN_SET($student_id, student_ids)))
      AND is_read = 0
");
$notif_count = $notif_res ? (int)$notif_res->fetch_row()[0] : 0;

// ── WEEKLY SCHEDULE ───────────────────────────────────────────────────────────
$weekly_schedules = [];
if ($has_schedules) {
    $ws_res = $conn->query("
        SELECT ts.*, c.title AS course_title, t.name AS trainer_name
        FROM training_schedules ts
        JOIN courses c ON ts.course_id = c.id
        LEFT JOIN trainers t ON ts.trainer_id = t.id
        WHERE $sched_where
          AND ts.start_date >= CURDATE()
          AND ts.start_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        ORDER BY ts.start_date ASC, ts.start_time ASC
    ");
    if ($ws_res) {
        while ($row = $ws_res->fetch_assoc()) {
            $weekly_schedules[] = $row;
        }
    }
}

// ── CURRENT PAGE (for nav highlighting) ──────────────────────────────────────
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Dashboard | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ── RESET & BASE ── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --orange:        #f97316;
  --orange-dark:   #ea580c;
  --orange-bg:     #fff7ed;
  --orange-border: rgba(249,115,22,0.2);
  --green:         #16a34a;
  --green-dark:    #15803d;
  --green-bg:      #f0fdf4;
  --green-border:  rgba(22,163,74,0.18);
  --cyan:          #0891b2;
  --cyan-bg:       #f0f9ff;
  --purple:        #9333ea;
  --purple-bg:     #faf5ff;
  --navy:          #1a1f2e;
  --body:          #2a3142;
  --muted:         #536275;
  --light:         #7a8ba5;
  --border:        #e8ecf4;
  --bg-page:       #f1f3f8;
  --bg-card:       #ffffff;
  --bg-soft:       #f8f9fc;
  --sidebar-w:     240px;
  --bnav-h:        64px;
}
html, body { height: 100%; }
body {
  font-family: 'Inter', sans-serif;
  background: var(--bg-page);
  color: var(--body);
  display: flex;
  flex-direction: column;
  -webkit-tap-highlight-color: transparent;
  line-height: 1.5;
}

/* ── SCROLLBAR ── */
::-webkit-scrollbar { width: 5px; height: 5px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--border); border-radius: 10px; }

/* ── MOBILE TOP HEADER ── */
.mobile-header {
  display: none;
  background: var(--bg-card);
  border-bottom: 1px solid var(--border);
  height: 58px;
  padding: 0 16px;
  align-items: center;
  justify-content: space-between;
  position: sticky; top: 0; z-index: 50;
  flex-shrink: 0;
}
.mobile-header img.logo { height: 28px; width: auto; object-fit: contain; }
.notif-btn {
  position: relative; background: none; border: none; cursor: pointer;
  padding: 4px; color: var(--muted); text-decoration: none;
  display: inline-flex; align-items: center;
}
.notif-dot {
  position: absolute; top: 2px; right: 2px;
  width: 8px; height: 8px;
  background: var(--orange); border-radius: 50%; border: 2px solid #fff;
}

/* ── LAYOUT ── */
.app-layout { display: flex; flex: 1; overflow: hidden; }

/* ── SIDEBAR ── */
.sidebar {
  width: var(--sidebar-w);
  background: var(--bg-card);
  border-right: 1px solid var(--border);
  display: flex; flex-direction: column;
  flex-shrink: 0; overflow-y: auto;
}
.sidebar-brand {
  padding: 20px 20px 16px;
  border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 10px;
}
.sidebar-brand img { height: 32px; width: auto; object-fit: contain; }
.sidebar-student {
  padding: 16px 20px;
  border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 10px;
}
.student-avatar {
  width: 36px; height: 36px; border-radius: 50%;
  object-fit: cover; border: 2px solid var(--border); flex-shrink: 0;
}
.student-name { font-size: 13px; font-weight: 600; color: var(--navy); line-height: 1.2; }
.student-id   { font-size: 10px; color: var(--light); margin-top: 2px; }

.sidebar-nav { flex: 1; padding: 12px; }
.nav-section-label {
  font-size: 9px; font-weight: 700; color: var(--light);
  text-transform: uppercase; letter-spacing: 0.8px;
  padding: 0 8px; margin: 14px 0 6px;
}
.nav-link {
  display: flex; align-items: center; gap: 10px;
  padding: 9px 10px; border-radius: 8px;
  font-size: 13px; font-weight: 500; color: var(--muted);
  text-decoration: none;
  transition: background 0.15s, color 0.15s;
  margin-bottom: 2px;
}
.nav-link i { width: 16px; text-align: center; font-size: 13px; flex-shrink: 0; }
.nav-link:hover { background: var(--bg-soft); color: var(--navy); }
.nav-link.active { background: var(--orange-bg); color: var(--orange); font-weight: 600; }
.nav-link.active i { color: var(--orange); }
.nav-badge {
  margin-left: auto;
  background: var(--orange); color: #fff;
  font-size: 9px; font-weight: 700;
  padding: 2px 6px; border-radius: 100px;
  min-width: 18px; text-align: center;
  line-height: 1.4;
}

.sidebar-footer { padding: 14px 12px; border-top: 1px solid var(--border); }
.sidebar-footer a {
  display: flex; align-items: center; gap: 10px;
  padding: 9px 10px; border-radius: 8px;
  font-size: 13px; font-weight: 500; color: var(--light);
  text-decoration: none; transition: background 0.15s, color 0.15s;
}
.sidebar-footer a:hover { background: #fef2f2; color: #dc2626; }

/* ── MAIN CONTENT ── */
.main-content { flex: 1; overflow-y: auto; overflow-x: hidden; display: flex; flex-direction: column; }

/* ── TOP BAR (desktop) ── */
.topbar {
  background: var(--bg-card);
  border-bottom: 1px solid var(--border);
  height: 60px; padding: 0 32px;
  display: flex; align-items: center; justify-content: space-between;
  flex-shrink: 0; position: sticky; top: 0; z-index: 40;
}
.topbar-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 18px; font-weight: 700; color: var(--navy); }
.topbar-right { display: flex; align-items: center; gap: 12px; }
.topbar-time {
  font-size: 12px; color: var(--light);
  background: var(--bg-soft); border: 1px solid var(--border);
  border-radius: 6px; padding: 5px 10px;
}
.topbar-notif {
  position: relative; background: none; border: 1px solid var(--border);
  border-radius: 8px; width: 34px; height: 34px;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer; color: var(--muted); text-decoration: none;
  transition: background 0.15s, border-color 0.15s;
}
.topbar-notif:hover { background: var(--bg-soft); border-color: var(--orange-border); color: var(--orange); }
.topbar-notif .dot {
  position: absolute; top: 6px; right: 6px;
  width: 7px; height: 7px; background: var(--orange);
  border-radius: 50%; border: 2px solid #fff;
}

/* ── PAGE BODY ── */
.page-body {
  padding: 28px 32px 48px;
  max-width: 1200px; width: 100%;
  margin: 0 auto;
  display: flex; flex-direction: column; gap: 28px;
}

/* ── SECTION HEADER ── */
.section-head {
  display: flex; align-items: flex-end; justify-content: space-between;
  margin-bottom: 14px;
}
.section-head h3 { font-family: 'IBM Plex Sans', sans-serif; font-size: 16px; font-weight: 700; color: var(--navy); }
.section-head p  { font-size: 11px; color: var(--light); margin-top: 2px; }
.section-link {
  display: inline-flex; align-items: center; gap: 5px;
  font-size: 12px; font-weight: 600; color: var(--green);
  text-decoration: none; transition: opacity 0.15s; white-space: nowrap;
}
.section-link:hover { opacity: 0.7; }
.section-link i { font-size: 11px; }

/* ── WELCOME STRIP ── */
.welcome-strip {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: 12px;
  padding: 22px 24px;
  display: flex; align-items: center; justify-content: space-between; gap: 16px;
  position: relative; overflow: hidden;
}
.welcome-strip::after {
  content: '';
  position: absolute; right: 0; top: 0; bottom: 0; width: 180px;
  background: linear-gradient(90deg, transparent, var(--orange-bg));
  pointer-events: none;
}
.welcome-text h2 { font-family: 'IBM Plex Sans', sans-serif; font-size: 20px; font-weight: 700; color: var(--navy); margin-bottom: 4px; }
.welcome-text p  { font-size: 13px; color: var(--muted); }
.welcome-badge {
  display: inline-flex; align-items: center; gap: 6px;
  background: var(--green-bg); border: 1px solid var(--green-border);
  border-radius: 100px; padding: 5px 12px;
  font-size: 11px; font-weight: 600; color: var(--green);
  margin-top: 8px; flex-shrink: 0;
}
.welcome-badge i { font-size: 10px; }

/* ── STAT CARDS ── */
.stats-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
.stat-card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px;
  padding: 18px 20px; display: flex; align-items: center; gap: 14px;
  transition: box-shadow 0.2s, border-color 0.2s;
}
.stat-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.06); border-color: #d9e2ee; }
.stat-icon {
  width: 42px; height: 42px; border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  font-size: 16px; flex-shrink: 0;
}
.stat-icon.orange { background: var(--orange-bg); color: var(--orange); border: 1px solid var(--orange-border); }
.stat-icon.green  { background: var(--green-bg);  color: var(--green);  border: 1px solid var(--green-border); }
.stat-icon.cyan   { background: var(--cyan-bg);   color: var(--cyan);   border: 1px solid rgba(8,145,178,0.15); }
.stat-val { font-family: 'IBM Plex Sans', sans-serif; font-size: 24px; font-weight: 700; color: var(--navy); line-height: 1; }
.stat-lbl { font-size: 11px; color: var(--light); margin-top: 3px; font-weight: 500; }

/* ── NEXT CLASS BANNER ── */
.next-class-banner {
  background: var(--orange-bg); border: 1px solid var(--orange-border); border-radius: 12px;
  padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px;
  flex-wrap: wrap;
}
.next-class-info { display: flex; align-items: center; gap: 14px; }
.next-class-dot {
  width: 10px; height: 10px; border-radius: 50%;
  background: var(--orange); flex-shrink: 0;
  box-shadow: 0 0 0 3px rgba(249,115,22,0.15);
  animation: pulse-ring 2s ease infinite;
}
@keyframes pulse-ring {
  0%   { box-shadow: 0 0 0 0   rgba(249,115,22,0.3); }
  70%  { box-shadow: 0 0 0 8px rgba(249,115,22,0);   }
  100% { box-shadow: 0 0 0 0   rgba(249,115,22,0);   }
}
.next-class-label { font-size: 10px; font-weight: 700; color: var(--orange); text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 3px; }
.next-class-title { font-size: 14px; font-weight: 700; color: var(--navy); }
.next-class-meta  { font-size: 11px; color: var(--muted); margin-top: 2px; }

/* ── TABLE (schedule) ── */
.table-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
.table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
table { width: 100%; border-collapse: collapse; min-width: 480px; }
thead tr { background: var(--bg-soft); border-bottom: 1px solid var(--border); }
thead th {
  padding: 11px 16px;
  font-size: 9.5px; font-weight: 700; color: var(--light);
  text-transform: uppercase; letter-spacing: 0.7px;
  text-align: left; white-space: nowrap;
}
thead th:last-child { text-align: right; }
tbody tr { border-bottom: 1px solid var(--border); transition: background 0.15s; }
tbody tr:last-child { border-bottom: none; }
tbody tr:hover { background: var(--bg-soft); }
tbody tr.row-live  { background: rgba(22,163,74,0.04); }
tbody tr.row-today { background: rgba(249,115,22,0.03); }
tbody td { padding: 14px 16px; vertical-align: middle; }

.date-chip {
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  width: 38px; height: 38px; border-radius: 8px; border: 1px solid var(--border);
  background: var(--bg-soft); flex-shrink: 0;
}
.date-chip.today { background: var(--orange); border-color: var(--orange); color: #fff; }
.date-chip span  { line-height: 1; }
.date-chip .mon  { font-size: 8px;  font-weight: 700; text-transform: uppercase; opacity: 0.75; }
.date-chip .day  { font-size: 14px; font-weight: 700; }

.badge-live {
  display: inline-flex; align-items: center; gap: 4px;
  background: var(--green-bg); border: 1px solid var(--green-border);
  color: var(--green); font-size: 9px; font-weight: 700;
  padding: 2px 8px; border-radius: 100px;
  text-transform: uppercase; letter-spacing: 0.4px;
}
.live-dot { width: 5px; height: 5px; border-radius: 50%; background: var(--green); animation: blink 1.2s ease infinite; }
@keyframes blink { 0%,100%{opacity:1} 50%{opacity:0.3} }

.btn-join {
  display: inline-flex; align-items: center; gap: 6px;
  background: var(--green); color: #fff;
  padding: 7px 14px; border-radius: 7px;
  font-size: 11px; font-weight: 700;
  text-decoration: none; border: 1px solid var(--green);
  transition: background 0.15s, box-shadow 0.15s; white-space: nowrap;
}
.btn-join:hover       { background: var(--green-dark); box-shadow: 0 4px 12px rgba(22,163,74,0.2); }
.btn-join.live        { background: var(--orange); border-color: var(--orange); }
.btn-join.live:hover  { background: var(--orange-dark); box-shadow: 0 4px 12px rgba(249,115,22,0.25); }
.btn-join i { font-size: 10px; }
.pending-chip {
  font-size: 9px; font-weight: 700; color: var(--light);
  border: 1px solid var(--border); padding: 4px 10px;
  border-radius: 6px; text-transform: uppercase; letter-spacing: 0.4px;
  white-space: nowrap;
}

.empty-state { padding: 40px 20px; text-align: center; color: var(--light); }
.empty-state i { font-size: 32px; opacity: 0.25; display: block; margin-bottom: 10px; }
.empty-state p { font-size: 13px; }

/* ── COURSE CARDS ── */
.courses-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
.course-card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px;
  overflow: hidden; text-decoration: none;
  display: flex; flex-direction: column;
  transition: box-shadow 0.2s, border-color 0.2s, transform 0.2s;
  position: relative;
}
.course-card::before {
  content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, var(--orange), var(--green));
  opacity: 0; transition: opacity 0.2s;
}
.course-card:hover { box-shadow: 0 8px 24px rgba(0,0,0,0.08); border-color: #d9e2ee; transform: translateY(-2px); }
.course-card:hover::before { opacity: 1; }
.course-thumb { height: 130px; background: var(--bg-soft); overflow: hidden; position: relative; }
.course-thumb img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s; }
.course-card:hover .course-thumb img { transform: scale(1.04); }
.course-thumb-empty { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: var(--border); font-size: 28px; }
.course-body { padding: 16px; flex: 1; display: flex; flex-direction: column; }
.course-title {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 13px; font-weight: 700; color: var(--navy);
  margin-bottom: 5px; line-height: 1.35;
  display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.course-desc   { font-size: 11px; color: var(--light); line-height: 1.6; flex: 1; margin-bottom: 12px; }
.course-footer {
  display: flex; align-items: center; justify-content: space-between;
  padding-top: 10px; border-top: 1px solid var(--border);
}
.course-resume { font-size: 10px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.5px; }
.course-arrow  { font-size: 13px; color: var(--orange); transition: transform 0.2s; }
.course-card:hover .course-arrow { transform: translateX(3px); }

/* ── NO COURSES STATE ── */
.no-courses {
  grid-column: 1 / -1;
  background: var(--bg-card); border: 1px dashed var(--border); border-radius: 12px;
  padding: 40px; text-align: center; color: var(--light);
}
.no-courses i { font-size: 36px; opacity: 0.2; display: block; margin-bottom: 10px; }
.no-courses p { font-size: 13px; }

/* ── JOB CARDS ── */
.jobs-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
.job-card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px;
  padding: 18px; transition: box-shadow 0.2s, border-color 0.2s;
  display: flex; flex-direction: column; gap: 10px;
}
.job-card:hover { box-shadow: 0 6px 20px rgba(0,0,0,0.07); border-color: #d9e2ee; }
.job-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.job-logo {
  width: 38px; height: 38px; border-radius: 8px;
  background: var(--orange-bg); border: 1px solid var(--orange-border);
  display: flex; align-items: center; justify-content: center;
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 14px; font-weight: 700; color: var(--orange); flex-shrink: 0;
}
.job-date { font-size: 10px; font-weight: 600; color: var(--light); background: var(--bg-soft); border: 1px solid var(--border); border-radius: 5px; padding: 3px 8px; white-space: nowrap; }
.job-title    { font-family: 'IBM Plex Sans', sans-serif; font-size: 14px; font-weight: 700; color: var(--navy); line-height: 1.3; }
.job-company  { font-size: 12px; font-weight: 600; color: var(--muted); }
.job-location { font-size: 10px; color: var(--light); text-transform: uppercase; letter-spacing: 0.4px; }
.job-desc     { font-size: 11px; color: var(--light); line-height: 1.65; flex: 1; }
.job-footer   { display: flex; align-items: center; justify-content: space-between; padding-top: 10px; border-top: 1px solid var(--border); }
.job-new-badge {
  font-size: 9px; font-weight: 700; color: var(--green);
  background: var(--green-bg); border: 1px solid var(--green-border);
  border-radius: 100px; padding: 3px 9px;
  text-transform: uppercase; letter-spacing: 0.4px;
}
.job-apply {
  font-size: 12px; font-weight: 700; color: var(--orange);
  text-decoration: none; transition: opacity 0.15s;
  display: flex; align-items: center; gap: 4px;
}
.job-apply:hover { opacity: 0.7; }

/* ── MAINTENANCE MODAL ── */
.modal-overlay {
  position: fixed; inset: 0;
  background: rgba(26,31,46,0.55);
  display: flex; align-items: center; justify-content: center;
  z-index: 999; padding: 16px;
  transition: opacity 0.25s, visibility 0.25s;
}
.modal-overlay.hidden { opacity: 0; visibility: hidden; pointer-events: none; }
.modal-box {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 16px;
  padding: 28px 24px; max-width: 420px; width: 100%; text-align: center;
  box-shadow: 0 20px 60px rgba(0,0,0,0.15);
  transform: translateY(0); transition: transform 0.25s;
}
.modal-overlay.hidden .modal-box { transform: translateY(12px); }
.modal-icon {
  width: 52px; height: 52px; border-radius: 14px;
  background: var(--orange-bg); border: 1px solid var(--orange-border);
  display: flex; align-items: center; justify-content: center;
  font-size: 22px; margin: 0 auto 16px;
}
.modal-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 18px; font-weight: 700; color: var(--navy); margin-bottom: 10px; }
.modal-body  { font-size: 13px; color: var(--muted); line-height: 1.75; margin-bottom: 20px; }
.modal-body strong { color: var(--navy); font-weight: 600; }
.modal-dates {
  display: flex; flex-direction: column; gap: 6px;
  background: var(--bg-soft); border: 1px solid var(--border);
  border-radius: 8px; padding: 12px 16px;
  margin-bottom: 20px; text-align: left;
}
.modal-date-row { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--muted); }
.modal-date-row i { color: var(--orange); font-size: 11px; width: 14px; }
.modal-date-row strong { color: var(--navy); }
.modal-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  background: var(--orange); color: #fff; border: none; border-radius: 8px;
  padding: 11px 28px;
  font-family: 'IBM Plex Sans', sans-serif; font-size: 14px; font-weight: 600;
  cursor: pointer; transition: background 0.15s, box-shadow 0.15s;
  box-shadow: 0 4px 12px rgba(249,115,22,0.2);
}
.modal-btn:hover { background: var(--orange-dark); box-shadow: 0 6px 18px rgba(249,115,22,0.3); }

/* ── BOTTOM NAV (mobile) ── */
.bottom-nav {
  display: none;
  position: fixed;
  bottom: 0; left: 0; right: 0;
  background: var(--bg-card);
  border-top: 1px solid var(--border);
  /* Safe area for iPhone home indicator */
  padding-bottom: env(safe-area-inset-bottom, 0px);
  z-index: 60;
  box-shadow: 0 -4px 20px rgba(0,0,0,0.06);
}
.bottom-nav-inner {
  display: flex;
  height: var(--bnav-h);
}
.bnav-item {
  flex: 1;
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  gap: 4px;
  text-decoration: none;
  padding: 8px 4px;
  font-size: 9.5px; font-weight: 600; color: var(--light);
  text-transform: uppercase; letter-spacing: 0.4px;
  transition: color 0.15s, background 0.15s;
  position: relative;
  -webkit-tap-highlight-color: transparent;
  border-radius: 0;
  cursor: pointer;
}
.bnav-item i {
  font-size: 18px;
  transition: transform 0.15s;
}
.bnav-item:active i { transform: scale(0.88); }
/* Active state — matches current page */
.bnav-item.active {
  color: var(--orange);
}
.bnav-item.active::before {
  content: '';
  position: absolute;
  top: 0; left: 20%; right: 20%;
  height: 2.5px;
  background: var(--orange);
  border-radius: 0 0 4px 4px;
}
/* Notification badge on bottom nav */
.bnav-badge {
  position: absolute;
  top: 6px; right: calc(50% - 20px);
  background: var(--orange); color: #fff;
  font-size: 8px; font-weight: 800;
  min-width: 15px; height: 15px;
  border-radius: 100px; padding: 0 4px;
  display: flex; align-items: center; justify-content: center;
  border: 2px solid var(--bg-card);
  line-height: 1;
}

/* ── RESPONSIVE ── */
@media (max-width: 960px) {
  .mobile-header { display: flex; }
  .sidebar       { display: none; }
  .topbar        { display: none; }
  /* Extra bottom padding so content isn't hidden behind bottom nav */
  .page-body     { padding: 16px 16px calc(var(--bnav-h) + env(safe-area-inset-bottom, 0px) + 16px); }
  .stats-row     { grid-template-columns: repeat(3, 1fr); gap: 8px; }
  .stat-card     { padding: 14px 12px; gap: 10px; }
  .stat-icon     { width: 34px; height: 34px; font-size: 13px; border-radius: 8px; }
  .stat-val      { font-size: 20px; }
  .courses-grid  { grid-template-columns: 1fr; }
  .jobs-grid     { grid-template-columns: 1fr; }
  .bottom-nav    { display: flex; flex-direction: column; }
  .welcome-strip { padding: 16px; }
  .welcome-text h2 { font-size: 16px; }
  .next-class-banner { gap: 12px; }
}
@media (max-width: 600px) {
  .stats-row { grid-template-columns: repeat(3, 1fr); gap: 6px; }
  .stat-lbl  { font-size: 9px; }
  .stat-val  { font-size: 18px; }
  .stat-icon { width: 30px; height: 30px; font-size: 12px; }
  .stat-card { gap: 8px; padding: 12px 10px; }
}
</style>
</head>
<body>

<!-- ══ MOBILE TOP HEADER ══ -->
<header class="mobile-header">
  <div style="display:flex;align-items:center;gap:10px;">
    <img src="../IN-LOGO.png" alt="Ionoxe" class="logo">
       <span style="font-family:'IBM Plex Sans',sans-serif; font-weight:800; color:#1a1f2e;">
    IONOXE <span style="color:#16a34a;">TECH</span>
</span>
  </div>
  <div style="display:flex;align-items:center;gap:10px;">
    <a href="notifications.php" class="notif-btn" aria-label="Notifications">
      <i class="fa-regular fa-bell" style="font-size:18px;"></i>
      <?php if ($notif_count > 0): ?><span class="notif-dot"></span><?php endif; ?>
    </a>
    <img
      src="https://ui-avatars.com/api/?name=<?= urlencode($student['name']) ?>&background=f97316&color=fff&size=64"
      style="width:32px;height:32px;border-radius:50%;border:2px solid var(--border);"
      alt="<?= esc($student['name']) ?>">
  </div>
</header>

<div class="app-layout">

  <!-- ══ SIDEBAR ══ -->
  <aside class="sidebar">
    <div class="sidebar-brand">
      <img src="../IN-LOGO.png" alt="Ionoxe">
         <span style="font-family:'IBM Plex Sans',sans-serif; font-weight:800; color:#1a1f2e;">
    IONOXE <span style="color:#16a34a;">TECH</span>
</span>
    </div>
    <div class="sidebar-student">
      <img
        src="https://ui-avatars.com/api/?name=<?= urlencode($student['name']) ?>&background=f97316&color=fff&size=64"
        class="student-avatar"
        alt="<?= esc($student['name']) ?>">
      <div>
        <div class="student-name"><?= esc($student['name']) ?></div>
        <div class="student-id">ID: <?= esc($student['student_id']) ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section-label">Main</div>
      <?php
      function nav_link($href, $icon, $label, $current, $badge = 0) {
          $page   = basename($href);
          $active = ($current === $page) ? ' active' : '';
          echo '<a href="' . $href . '" class="nav-link' . $active . '">';
          echo '<i class="' . $icon . '"></i> ' . $label;
          if ($badge > 0) echo '<span class="nav-badge">' . $badge . '</span>';
          echo '</a>';
      }
      nav_link('dashboard.php',   'fa-solid fa-house',           'Dashboard',     $current_page);
      nav_link('mycourses.php',   'fa-solid fa-book-open',       'My Courses',    $current_page);
      nav_link('attendance.php',  'fa-solid fa-calendar-check',  'Attendance',    $current_page);
      nav_link('assignments.php', 'fa-solid fa-file-lines',      'Assignments',   $current_page, $assignments_pending);
      nav_link('quizzes.php',     'fa-solid fa-circle-question', 'Quizzes',       $current_page);
      ?>

      <div class="nav-section-label">Resources</div>
      <?php
      nav_link('internship.php',    'fa-solid fa-briefcase',   'Job Board',     $current_page);
      nav_link('notifications.php', 'fa-regular fa-bell',      'Notifications', $current_page, $notif_count);
      nav_link('profile.php',       'fa-regular fa-user',      'Profile',       $current_page);
      ?>
    </nav>

    <div class="sidebar-footer">
      <a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
    </div>
  </aside>

  <!-- ══ MAIN ══ -->
  <main class="main-content">

    <!-- Desktop topbar -->
    <div class="topbar">
      <span class="topbar-title">Student Dashboard</span>
      <div class="topbar-right">
        <span class="topbar-time" id="live-time"></span>
        <a href="notifications.php" class="topbar-notif" aria-label="Notifications">
          <i class="fa-regular fa-bell" style="font-size:14px;"></i>
          <?php if ($notif_count > 0): ?><span class="dot"></span><?php endif; ?>
        </a>
      </div>
    </div>

    <div class="page-body">

      <!-- ── WELCOME STRIP ── -->
      <div class="welcome-strip">
        <div class="welcome-text">
          <h2>Hi, <?= esc(explode(' ', $student['name'])[0]) ?>! 👋</h2>
          <p>Welcome back to your learning portal.</p>
          <?php if ($assignments_pending > 0): ?>
          <span class="welcome-badge" style="color:var(--orange);background:var(--orange-bg);border-color:var(--orange-border);">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= $assignments_pending ?> pending task<?= $assignments_pending > 1 ? 's' : '' ?>
          </span>
          <?php else: ?>
          <span class="welcome-badge">
            <i class="fa-solid fa-circle-check"></i> All caught up!
          </span>
          <?php endif; ?>
        </div>
      </div>

      <!-- ── STATS ── -->
      <div class="stats-row">
        <div class="stat-card">
          <div class="stat-icon orange"><i class="fa-solid fa-book-open"></i></div>
          <div>
            <div class="stat-val"><?= $enrolled_count ?></div>
            <div class="stat-lbl">Enrolled Courses</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i class="fa-solid fa-circle-question"></i></div>
          <div>
            <div class="stat-val"><?= $quiz_count ?></div>
            <div class="stat-lbl">Quizzes Available</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon cyan"><i class="fa-solid fa-file-lines"></i></div>
          <div>
            <div class="stat-val"><?= $assignments_pending ?></div>
            <div class="stat-lbl">Pending Tasks</div>
          </div>
        </div>
      </div>

      <!-- ── NEXT CLASS BANNER ── -->
      <?php if ($next_class): ?>
      <div class="next-class-banner">
        <div class="next-class-info">
          <div class="next-class-dot"></div>
          <div>
            <div class="next-class-label">Next Class</div>
            <div class="next-class-title"><?= esc($next_class['course_title']) ?></div>
            <div class="next-class-meta">
              <?= date('D, d M', strtotime($next_class['start_date'])) ?>
              &nbsp;·&nbsp;
              <?= date('h:i A', strtotime('1970-01-01 ' . $next_class['start_time'])) ?>
              <?php if (!empty($next_class['trainer_name'])): ?>
              &nbsp;·&nbsp; <?= esc($next_class['trainer_name']) ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php $next_join = meet_schedule_url($next_class['schedule_id'], $next_class['meeting_link'] ?? ''); ?>
        <?php if ($next_join !== ''): ?>
        <a href="<?= esc($next_join) ?>" target="_blank" rel="noopener noreferrer" class="btn-join" style="flex-shrink:0;">
          <i class="fa-solid fa-video"></i> Join Class
        </a>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- ── CLASS SCHEDULE ── -->
      <section>
        <div class="section-head">
          <div>
            <h3>Class Schedule</h3>
            <p>Upcoming sessions this week</p>
          </div>
          <a href="attendance.php" class="section-link">History <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="table-card">
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Date &amp; Time</th>
                  <th>Subject</th>
                  <th>Instructor</th>
                  <th style="text-align:right;">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!empty($weekly_schedules)): ?>
                  <?php foreach ($weekly_schedules as $sched):
                    $today_str  = date('Y-m-d');
                    $is_today   = ($sched['start_date'] === $today_str);
                    $class_ts   = strtotime($sched['start_date'] . ' ' . $sched['start_time']);
                    $class_end  = !empty($sched['end_time']) && $sched['end_time'] !== '00:00:00'
                        ? strtotime($sched['start_date'] . ' ' . $sched['end_time'])
                        : ($class_ts + 3600);
                    $is_live    = ($is_today && time() >= $class_ts && time() <= $class_end);
                    $row_class  = $is_live ? 'row-live' : ($is_today ? 'row-today' : '');
                    $sched_join = meet_schedule_url($sched['id'], $sched['meeting_link'] ?? '');
                  ?>
                  <tr class="<?= $row_class ?>">
                    <td>
                      <div style="display:flex;align-items:center;gap:12px;">
                        <div class="date-chip <?= $is_today ? 'today' : '' ?>">
                          <span class="mon"><?= date('M', strtotime($sched['start_date'])) ?></span>
                          <span class="day"><?= date('d',  strtotime($sched['start_date'])) ?></span>
                        </div>
                        <div>
                          <div style="font-size:12px;font-weight:700;color:var(--navy);"><?= date('h:i A', $class_ts) ?></div>
                          <div style="font-size:10px;color:var(--light);"><?= date('l', strtotime($sched['start_date'])) ?></div>
                        </div>
                      </div>
                    </td>
                    <td>
                      <div style="font-size:13px;font-weight:600;color:var(--navy);margin-bottom:3px;"><?= esc($sched['course_title']) ?></div>
                      <?php if ($is_live): ?>
                        <span class="badge-live"><span class="live-dot"></span> Live Now</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div style="display:flex;align-items:center;gap:8px;">
                        <img
                          src="https://ui-avatars.com/api/?name=<?= urlencode($sched['trainer_name'] ?? 'T') ?>&size=32&background=random&color=fff"
                          style="width:26px;height:26px;border-radius:50%;border:1px solid var(--border);"
                          alt="<?= esc($sched['trainer_name'] ?? '') ?>">
                        <span style="font-size:12px;color:var(--muted);"><?= esc($sched['trainer_name'] ?? '—') ?></span>
                      </div>
                    </td>
                    <td style="text-align:right;">
                      <?php if ($sched_join !== ''): ?>
                        <a href="<?= esc($sched_join) ?>" target="_blank" rel="noopener noreferrer"
                           class="btn-join <?= $is_live ? 'live' : '' ?>">
                          <i class="fa-solid fa-video"></i> <?= $is_live ? 'JOIN NOW' : 'JOIN' ?>
                        </a>
                      <?php else: ?>
                        <span class="pending-chip">Pending</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="4">
                      <div class="empty-state">
                        <i class="fa-regular fa-calendar"></i>
                        <p>No sessions scheduled for this week.</p>
                      </div>
                    </td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ── MY COURSES ── -->
      <section>
        <div class="section-head">
          <div><h3>My Courses</h3></div>
          <a href="mycourses.php" class="section-link">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="courses-grid">
          <?php if (!empty($courses_arr)): ?>
            <?php foreach ($courses_arr as $c): ?>
            <a href="course_lessons.php?id=<?= (int)$c['id'] ?>" class="course-card">
              <div class="course-thumb">
                <?php if (!empty($c['thumbnail'])): ?>
                  <img src="<?= esc($c['thumbnail']) ?>" alt="<?= esc($c['title']) ?>">
                <?php else: ?>
                  <div class="course-thumb-empty"><i class="fa-regular fa-image"></i></div>
                <?php endif; ?>
              </div>
              <div class="course-body">
                <div class="course-title"><?= esc($c['title']) ?></div>
                <div class="course-desc"><?= short_desc($c['description'], 70) ?></div>
                <div class="course-footer">
                  <span class="course-resume">Resume</span>
                  <span class="course-arrow"><i class="fa-solid fa-arrow-right"></i></span>
                </div>
              </div>
            </a>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="no-courses">
              <i class="fa-solid fa-book-open"></i>
              <p>You are not enrolled in any courses yet.</p>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- ── JOB BOARD ── -->
      <?php if (!empty($latest_jobs)): ?>
      <section>
        <div class="section-head">
          <div>
            <h3>Latest Opportunities</h3>
            <p>Hand-picked openings for you</p>
          </div>
          <a href="jobs.php" class="section-link">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="jobs-grid">
          <?php foreach ($latest_jobs as $job): ?>
          <div class="job-card">
            <div class="job-top">
              <div class="job-logo"><?= strtoupper(mb_substr($job['company'] ?? 'C', 0, 1)) ?></div>
              <span class="job-date">
                <?= !empty($job['posted_date']) ? date('d M', strtotime($job['posted_date'])) : 'New' ?>
              </span>
            </div>
            <div>
              <div class="job-title"><?= esc($job['title']    ?? 'Job Title') ?></div>
              <div class="job-company">
                <?= esc($job['company'] ?? 'Company') ?>
                <span class="job-location">· <?= esc($job['location'] ?? 'Remote') ?></span>
              </div>
            </div>
            <div class="job-desc"><?= short_desc($job['description'] ?? '', 90) ?></div>
            <div class="job-footer">
              <span class="job-new-badge">New Posting</span>
              <a href="job_detail.php?id=<?= (int)($job['id'] ?? 0) ?>" class="job-apply">
                Apply <i class="fa-solid fa-arrow-right" style="font-size:10px;"></i>
              </a>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

    </div><!-- /page-body -->
  </main>

</div><!-- /app-layout -->

<!-- ══ BOTTOM NAV (mobile) ══ -->
<?php
// Map each page to its bottom-nav tab so active highlight is always correct
$bnav_map = [
  'dashboard.php'      => 0,
  'mycourses.php'      => 1,
  'assignments.php'    => 2,
  'quizzes.php'        => 2, // Tasks tab covers both
  'internship.php'     => 3,
  'job_detail.php'     => 3,
  'profile.php'        => 4,
  'notifications.php'  => 4, // profile tab fallback
];
$active_tab = $bnav_map[$current_page] ?? -1;
?>
<nav class="bottom-nav" aria-label="Main navigation">
  <div class="bottom-nav-inner">

    <a href="dashboard.php" class="bnav-item <?= $active_tab === 0 ? 'active' : '' ?>" aria-label="Home">
      <i class="fa-solid fa-house"></i>
      <span>Home</span>
    </a>

    <a href="mycourses.php" class="bnav-item <?= $active_tab === 1 ? 'active' : '' ?>" aria-label="Courses">
      <i class="fa-solid fa-book-open"></i>
      <span>Courses</span>
    </a>

    <a href="assignments.php" class="bnav-item <?= $active_tab === 2 ? 'active' : '' ?>" aria-label="Tasks">
      <i class="fa-solid fa-file-lines"></i>
      <span>Tasks</span>
      <?php if ($assignments_pending > 0): ?>
        <span class="bnav-badge"><?= $assignments_pending > 9 ? '9+' : $assignments_pending ?></span>
      <?php endif; ?>
    </a>

    <a href="jobs.php" class="bnav-item <?= $active_tab === 3 ? 'active' : '' ?>" aria-label="Jobs">
      <i class="fa-solid fa-briefcase"></i>
      <span>Jobs</span>
    </a>

    <a href="profile.php" class="bnav-item <?= $active_tab === 4 ? 'active' : '' ?>" aria-label="Profile">
      <i class="fa-regular fa-user"></i>
      <span>Profile</span>
    </a>

  </div>
</nav>

<!-- ══ MAINTENANCE MODAL ══ -->
<div id="maintenanceModal" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="modal-title">
  <div class="modal-box">
    <div class="modal-icon">🛠️</div>
    <div class="modal-title" id="modal-title">Scheduled Maintenance</div>
    <p class="modal-body">We have scheduled maintenance to improve your experience. Please complete your pending work before the maintenance window.</p>
    <div class="modal-dates">
      <div class="modal-date-row"><i class="fa-solid fa-circle-play"></i> <strong>From:</strong>&nbsp; 21st — 9:00 PM</div>
      <div class="modal-date-row"><i class="fa-solid fa-circle-stop"></i> <strong>To:</strong>&nbsp; 24th — 2:00 PM</div>
    </div>
    <button class="modal-btn" onclick="dismissModal()">
      <i class="fa-solid fa-check" style="font-size:12px;"></i> Got it, thanks
    </button>
  </div>
</div>

<script>
// ── MODAL: show once per session ──────────────────────────────────────────────
(function () {
    var modal = document.getElementById('maintenanceModal');
    if (!sessionStorage.getItem('maint_dismissed_v2')) {
        modal.classList.remove('hidden');
    }
})();

function dismissModal() {
    sessionStorage.setItem('maint_dismissed_v2', '1');
    document.getElementById('maintenanceModal').classList.add('hidden');
}

// Close modal when clicking the backdrop (outside the box)
document.getElementById('maintenanceModal').addEventListener('click', function (e) {
    if (e.target === this) dismissModal();
});

// ── LIVE CLOCK ────────────────────────────────────────────────────────────────
function updateTime() {
    var el = document.getElementById('live-time');
    if (!el) return;
    var now = new Date();
    el.textContent =
        now.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', hour12: true }) +
        ' · ' +
        now.toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });
}
updateTime();
setInterval(updateTime, 60000);
document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') updateTime();
});
</script>
</body>
</html>