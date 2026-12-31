<?php
define('ACCESS', true);
session_start();
require_once "config.php";
date_default_timezone_set('Asia/Kolkata');

// SECURITY
if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);

function esc($str) { return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

// STUDENT
$student = $conn->query("SELECT * FROM students WHERE id=$student_id LIMIT 1")->fetch_assoc();

// ATTENDANCE LIST
$stmt = $conn->prepare("
    SELECT a.*, c.title AS course_name
    FROM attendance a
    JOIN courses c ON a.course_id = c.id
    WHERE a.student_id = ?
    ORDER BY a.date DESC
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();
$attendance_records = [];
while ($row = $res->fetch_assoc()) $attendance_records[] = $row;

// TOTAL CLASSES
$stmt = $conn->prepare("
    SELECT COUNT(ts.id) AS total
    FROM training_schedules ts
    JOIN enrollments e ON ts.course_id = e.course_id
    WHERE e.student_id = ?
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$total_classes = $stmt->get_result()->fetch_assoc()['total'] ?? 0;

// PRESENT
$stmt = $conn->prepare("SELECT COUNT(*) AS present FROM attendance WHERE student_id=? AND status='present'");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$attended_classes = $stmt->get_result()->fetch_assoc()['present'] ?? 0;

// ABSENT
$absent_classes = max(0, $total_classes - $attended_classes);

// %
$attendance_percentage = $total_classes > 0 ? round(($attended_classes / $total_classes) * 100) : 0;
$is_compliant = $attendance_percentage >= 75;

// NOTIFICATIONS
$notif_res   = $conn->query("
    SELECT COUNT(*) FROM notifications
    WHERE (recipient_type = 'all'
        OR (recipient_type = 'student' AND FIND_IN_SET($student_id, student_ids)))
      AND is_read = 0
");
$notif_count = $notif_res ? (int)$notif_res->fetch_row()[0] : 0;

// ASSIGNMENTS PENDING (for bottom nav badge)
$assignments_pending = 0;
$assign_table = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($assign_table && $assign_table->num_rows > 0) {
    $assign_res = $conn->query("
        SELECT COUNT(*) FROM assignments a
        JOIN enrollments e ON a.course_id = e.course_id
        WHERE e.student_id = $student_id AND a.due_date > NOW()
    ");
    $assignments_pending = $assign_res ? (int)$assign_res->fetch_row()[0] : 0;
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Attendance | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
  --red:           #dc2626;
  --red-bg:        #fef2f2;
  --red-border:    rgba(220,38,38,0.18);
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
  display: flex; flex-direction: column;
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
  height: 58px; padding: 0 16px;
  align-items: center; justify-content: space-between;
  position: sticky; top: 0; z-index: 50; flex-shrink: 0;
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
  background: var(--bg-card); border-right: 1px solid var(--border);
  display: flex; flex-direction: column; flex-shrink: 0; overflow-y: auto;
}
.sidebar-brand {
  padding: 20px 20px 16px; border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 10px;
}
.sidebar-brand img { height: 32px; width: auto; object-fit: contain; }
.sidebar-student {
  padding: 16px 20px; border-bottom: 1px solid var(--border);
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
  text-decoration: none; transition: background 0.15s, color 0.15s; margin-bottom: 2px;
}
.nav-link i { width: 16px; text-align: center; font-size: 13px; flex-shrink: 0; }
.nav-link:hover { background: var(--bg-soft); color: var(--navy); }
.nav-link.active { background: var(--orange-bg); color: var(--orange); font-weight: 600; }
.nav-link.active i { color: var(--orange); }
.nav-badge {
  margin-left: auto; background: var(--orange); color: #fff;
  font-size: 9px; font-weight: 700; padding: 2px 6px;
  border-radius: 100px; min-width: 18px; text-align: center; line-height: 1.4;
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

/* ── TOP BAR ── */
.topbar {
  background: var(--bg-card); border-bottom: 1px solid var(--border);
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
  display: flex; align-items: flex-end; justify-content: space-between; margin-bottom: 14px;
}
.section-head h3 { font-family: 'IBM Plex Sans', sans-serif; font-size: 16px; font-weight: 700; color: var(--navy); }
.section-head p  { font-size: 11px; color: var(--light); margin-top: 2px; }
.section-link {
  display: inline-flex; align-items: center; gap: 5px;
  font-size: 12px; font-weight: 600; color: var(--green);
  text-decoration: none; transition: opacity 0.15s; white-space: nowrap;
}
.section-link:hover { opacity: 0.7; }

/* ── STAT CARDS ── */
.stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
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
.stat-icon.red    { background: var(--red-bg);    color: var(--red);    border: 1px solid var(--red-border); }
.stat-icon.cyan   { background: var(--cyan-bg);   color: var(--cyan);   border: 1px solid rgba(8,145,178,0.15); }
.stat-val { font-family: 'IBM Plex Sans', sans-serif; font-size: 24px; font-weight: 700; color: var(--navy); line-height: 1; }
.stat-lbl { font-size: 11px; color: var(--light); margin-top: 3px; font-weight: 500; }

/* ── MIDDLE GRID: chart + status ── */
.mid-grid { display: grid; grid-template-columns: 1fr 320px; gap: 16px; }

/* ── CARD ── */
.card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; overflow: hidden;
}
.card-header {
  padding: 18px 20px 14px;
  border-bottom: 1px solid var(--border);
  display: flex; align-items: center; justify-content: space-between;
}
.card-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 14px; font-weight: 700; color: var(--navy); }
.card-body  { padding: 20px; }

/* ── CHART ── */
.chart-wrap { height: 220px; position: relative; }

/* ── STATUS CARD ── */
.status-card { display: flex; flex-direction: column; gap: 20px; }

.status-badge {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 10px 16px; border-radius: 10px;
  font-family: 'IBM Plex Sans', sans-serif; font-size: 16px; font-weight: 700;
}
.status-badge.eligible     { background: var(--green-bg); color: var(--green); border: 1px solid var(--green-border); }
.status-badge.not-eligible { background: var(--red-bg);   color: var(--red);   border: 1px solid var(--red-border); }

.progress-wrap { display: flex; flex-direction: column; gap: 8px; }
.progress-labels {
  display: flex; justify-content: space-between;
  font-size: 11px; font-weight: 600; color: var(--light);
}
.progress-track {
  width: 100%; height: 8px; background: var(--border); border-radius: 100px; overflow: hidden;
}
.progress-fill {
  height: 100%; border-radius: 100px;
  transition: width 1s cubic-bezier(.4,0,.2,1);
}
.progress-fill.green { background: linear-gradient(90deg, var(--green), #4ade80); }
.progress-fill.red   { background: linear-gradient(90deg, var(--red), #f87171); }

.threshold-row {
  display: flex; align-items: center; gap: 6px;
  font-size: 10px; color: var(--light);
}
.threshold-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--orange); flex-shrink: 0; }

/* ── CLASSES NEEDED ── */
.info-pill {
  display: flex; align-items: center; gap: 10px;
  background: var(--bg-soft); border: 1px solid var(--border); border-radius: 8px;
  padding: 10px 14px; font-size: 12px; color: var(--muted);
}
.info-pill i { color: var(--orange); font-size: 13px; flex-shrink: 0; }
.info-pill strong { color: var(--navy); font-weight: 700; }

/* ── TABLE ── */
.table-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
.table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
table { width: 100%; border-collapse: collapse; min-width: 380px; }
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
tbody td { padding: 13px 16px; vertical-align: middle; font-size: 13px; }

.status-pill {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 4px 12px; border-radius: 100px;
  font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;
}
.status-pill.present { background: var(--green-bg); color: var(--green); border: 1px solid var(--green-border); }
.status-pill.absent  { background: var(--red-bg);   color: var(--red);   border: 1px solid var(--red-border); }
.status-dot { width: 5px; height: 5px; border-radius: 50%; flex-shrink: 0; }
.status-dot.g { background: var(--green); }
.status-dot.r { background: var(--red); }

.course-chip {
  display: inline-block;
  background: var(--orange-bg); color: var(--orange);
  border: 1px solid var(--orange-border);
  border-radius: 6px; padding: 2px 8px;
  font-size: 10px; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.4px;
  margin-bottom: 4px;
}

.empty-state { padding: 50px 20px; text-align: center; color: var(--light); }
.empty-state i { font-size: 36px; opacity: 0.2; display: block; margin-bottom: 10px; }
.empty-state p { font-size: 13px; }

/* ── BOTTOM NAV (mobile) ── */
.bottom-nav {
  display: none; position: fixed;
  bottom: 0; left: 0; right: 0;
  background: var(--bg-card); border-top: 1px solid var(--border);
  padding-bottom: env(safe-area-inset-bottom, 0px);
  z-index: 60; box-shadow: 0 -4px 20px rgba(0,0,0,0.06);
}
.bottom-nav-inner { display: flex; height: var(--bnav-h); }
.bnav-item {
  flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center;
  gap: 4px; text-decoration: none; padding: 8px 4px;
  font-size: 9.5px; font-weight: 600; color: var(--light);
  text-transform: uppercase; letter-spacing: 0.4px;
  transition: color 0.15s; position: relative;
  -webkit-tap-highlight-color: transparent;
}
.bnav-item i { font-size: 18px; transition: transform 0.15s; }
.bnav-item:active i { transform: scale(0.88); }
.bnav-item.active { color: var(--orange); }
.bnav-item.active::before {
  content: ''; position: absolute; top: 0; left: 20%; right: 20%;
  height: 2.5px; background: var(--orange); border-radius: 0 0 4px 4px;
}
.bnav-badge {
  position: absolute; top: 6px; right: calc(50% - 20px);
  background: var(--orange); color: #fff;
  font-size: 8px; font-weight: 800;
  min-width: 15px; height: 15px; border-radius: 100px; padding: 0 4px;
  display: flex; align-items: center; justify-content: center;
  border: 2px solid var(--bg-card); line-height: 1;
}

/* ── RESPONSIVE ── */
@media (max-width: 960px) {
  .mobile-header { display: flex; }
  .sidebar       { display: none; }
  .topbar        { display: none; }
  .page-body     { padding: 16px 16px calc(var(--bnav-h) + env(safe-area-inset-bottom,0px) + 16px); }
  .stats-row     { grid-template-columns: repeat(2, 1fr); gap: 8px; }
  .stat-card     { padding: 14px 12px; gap: 10px; }
  .stat-icon     { width: 34px; height: 34px; font-size: 13px; border-radius: 8px; }
  .stat-val      { font-size: 20px; }
  .mid-grid      { grid-template-columns: 1fr; }
  .bottom-nav    { display: flex; flex-direction: column; }
}
@media (max-width: 600px) {
  .stats-row { grid-template-columns: repeat(2, 1fr); gap: 6px; }
  .stat-lbl  { font-size: 9px; }
  .stat-val  { font-size: 18px; }
  .stat-icon { width: 30px; height: 30px; font-size: 12px; }
  .stat-card { gap: 8px; padding: 12px 10px; }
}
</style>
</head>
<body>

<!-- ── MOBILE HEADER ── -->
<header class="mobile-header">
  <div style="display:flex;align-items:center;gap:10px;">
    <img src="../IN-LOGO.png" alt="Ionoxe" class="logo">
    <span style="font-family:'IBM Plex Sans',sans-serif;font-weight:800;color:#1a1f2e;">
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

  <!-- ── SIDEBAR ── -->
  <aside class="sidebar">
    <div class="sidebar-brand">
      <img src="../IN-LOGO.png" alt="Ionoxe">
      <span style="font-family:'IBM Plex Sans',sans-serif;font-weight:800;color:#1a1f2e;">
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
      nav_link('dashboard.php',   'fa-solid fa-house',           'Dashboard',   $current_page);
      nav_link('mycourses.php',   'fa-solid fa-book-open',       'My Courses',  $current_page);
      nav_link('attendance.php',  'fa-solid fa-calendar-check',  'Attendance',  $current_page);
      nav_link('assignments.php', 'fa-solid fa-file-lines',      'Assignments', $current_page, $assignments_pending);
      nav_link('quizzes.php',     'fa-solid fa-circle-question', 'Quizzes',     $current_page);
      ?>

      <div class="nav-section-label">Resources</div>
      <?php
      nav_link('internship.php',    'fa-solid fa-briefcase', 'Job Board',     $current_page);
      nav_link('notifications.php', 'fa-regular fa-bell',    'Notifications', $current_page, $notif_count);
      nav_link('profile.php',       'fa-regular fa-user',    'Profile',       $current_page);
      ?>
    </nav>

    <div class="sidebar-footer">
      <a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
    </div>
  </aside>

  <!-- ── MAIN ── -->
  <main class="main-content">

    <div class="topbar">
      <span class="topbar-title">Attendance</span>
      <div class="topbar-right">
        <span class="topbar-time" id="live-time"></span>
        <a href="notifications.php" class="topbar-notif" aria-label="Notifications">
          <i class="fa-regular fa-bell" style="font-size:14px;"></i>
          <?php if ($notif_count > 0): ?><span class="dot"></span><?php endif; ?>
        </a>
      </div>
    </div>

    <div class="page-body">

      <!-- ── STAT CARDS ── -->
      <div class="stats-row">

        <div class="stat-card">
          <div class="stat-icon orange"><i class="fa-solid fa-calendar-days"></i></div>
          <div>
            <div class="stat-val"><?= $total_classes ?></div>
            <div class="stat-lbl">Total Classes</div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon green"><i class="fa-solid fa-circle-check"></i></div>
          <div>
            <div class="stat-val"><?= $attended_classes ?></div>
            <div class="stat-lbl">Present</div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon red"><i class="fa-solid fa-circle-xmark"></i></div>
          <div>
            <div class="stat-val"><?= $absent_classes ?></div>
            <div class="stat-lbl">Absent</div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon cyan"><i class="fa-solid fa-chart-pie"></i></div>
          <div>
            <div class="stat-val"><?= $attendance_percentage ?>%</div>
            <div class="stat-lbl">Attendance Rate</div>
          </div>
        </div>

      </div>

      <!-- ── CHART + STATUS ── -->
      <div class="mid-grid">

        <!-- Chart -->
        <div class="card">
          <div class="card-header">
            <span class="card-title">Attendance Overview</span>
            <span style="font-size:11px;color:var(--light);"><?= count($attendance_records) ?> records</span>
          </div>
          <div class="card-body">
            <div class="chart-wrap">
              <canvas id="attendanceChart"></canvas>
            </div>
          </div>
        </div>

        <!-- Status -->
        <div class="card">
          <div class="card-header">
            <span class="card-title">Eligibility Status</span>
          </div>
          <div class="card-body">
            <div class="status-card">

              <div class="status-badge <?= $is_compliant ? 'eligible' : 'not-eligible' ?>">
                <i class="fa-solid <?= $is_compliant ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                <?= $is_compliant ? 'Eligible' : 'Not Eligible' ?>
              </div>

              <div class="progress-wrap">
                <div class="progress-labels">
                  <span>Your attendance</span>
                  <span style="color:var(--navy);font-weight:700;"><?= $attendance_percentage ?>%</span>
                </div>
                <div class="progress-track">
                  <div class="progress-fill <?= $is_compliant ? 'green' : 'red' ?>"
                       style="width:<?= min(100, $attendance_percentage) ?>%"></div>
                </div>
                <div class="threshold-row">
                  <span class="threshold-dot"></span>
                  Minimum required: 75%
                </div>
              </div>

              <?php if (!$is_compliant && $total_classes > 0):
                // How many more classes to attend to reach 75%
                // (attended + x) / (total + x) = 0.75  =>  x = (0.75*total - attended) / 0.25
                $classes_needed = max(0, (int)ceil((0.75 * $total_classes - $attended_classes) / 0.25));
              ?>
              <div class="info-pill">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Attend <strong><?= $classes_needed ?> more</strong> class<?= $classes_needed !== 1 ? 'es' : '' ?> to become eligible
              </div>
              <?php elseif ($is_compliant): ?>
              <div class="info-pill">
                <i class="fa-solid fa-shield-check" style="color:var(--green);"></i>
                You meet the attendance requirement. Keep it up!
              </div>
              <?php endif; ?>

            </div>
          </div>
        </div>

      </div>

      <!-- ── ATTENDANCE TABLE ── -->
      <section>
        <div class="section-head">
          <div>
            <h3>Attendance Records</h3>
            <p>Full history sorted by latest date</p>
          </div>
        </div>

        <div class="table-card">
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Course</th>
                  <th>Date</th>
                  <th>Day</th>
                  <th style="text-align:right;">Status</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!empty($attendance_records)): ?>
                  <?php foreach ($attendance_records as $row): ?>
                  <tr>
                    <td>
                      <div style="font-weight:600;color:var(--navy);"><?= esc($row['course_name']) ?></div>
                    </td>
                    <td style="color:var(--muted);"><?= date('d M Y', strtotime($row['date'])) ?></td>
                    <td style="font-size:11px;color:var(--light);"><?= date('l', strtotime($row['date'])) ?></td>
                    <td style="text-align:right;">
                      <span class="status-pill <?= $row['status'] === 'present' ? 'present' : 'absent' ?>">
                        <span class="status-dot <?= $row['status'] === 'present' ? 'g' : 'r' ?>"></span>
                        <?= ucfirst($row['status']) ?>
                      </span>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="4">
                      <div class="empty-state">
                        <i class="fa-regular fa-calendar-xmark"></i>
                        <p>No attendance records found.</p>
                      </div>
                    </td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>

    </div><!-- /page-body -->
  </main>

</div><!-- /app-layout -->

<!-- ── BOTTOM NAV (mobile) ── -->
<?php
$bnav_map = [
  'dashboard.php'   => 0,
  'mycourses.php'   => 1,
  'attendance.php'  => 1,
  'assignments.php' => 2,
  'quizzes.php'     => 2,
  'internship.php'  => 3,
  'jobs.php'        => 3,
  'profile.php'     => 4,
  'notifications.php' => 4,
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

<script>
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

// ── CHART ────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    var ctx = document.getElementById('attendanceChart');
    if (!ctx) return;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Present', 'Absent'],
            datasets: [{
                data: [<?= $attended_classes ?>, <?= $absent_classes ?>],
                backgroundColor: [
                    'rgba(22,163,74,0.15)',
                    'rgba(220,38,38,0.12)'
                ],
                borderColor: [
                    '#16a34a',
                    '#dc2626'
                ],
                borderWidth: 2,
                borderRadius: 10,
                borderSkipped: false,
                barThickness: window.innerWidth < 640 ? 40 : 64
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#1a1f2e',
                    titleColor: '#7a8ba5',
                    bodyColor: '#fff',
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(ctx) {
                            var total = <?= $total_classes ?>;
                            var pct = total > 0 ? Math.round(ctx.raw / total * 100) : 0;
                            return ' ' + ctx.raw + ' classes (' + pct + '%)';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(232,236,244,0.6)', drawBorder: false },
                    ticks: {
                        font: { size: 11, family: 'Inter' },
                        color: '#7a8ba5',
                        stepSize: 1
                    }
                },
                x: {
                    grid: { display: false },
                    ticks: {
                        font: { size: 12, family: 'IBM Plex Sans', weight: '600' },
                        color: '#536275'
                    }
                }
            }
        }
    });
});
</script>

</body>
</html>