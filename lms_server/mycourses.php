<?php
define('ACCESS', true);
session_start();
require_once "config.php";

// --- Security Check ---
if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);

// --- Helper Functions ---
function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function short_desc($text, $max = 90) {
    $text = $text ?? '';
    return mb_strlen($text) > $max
        ? htmlspecialchars(mb_substr($text, 0, $max), ENT_QUOTES, 'UTF-8') . '...'
        : htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// --- Fetch Student ---
$student_res = $conn->query("SELECT id, student_id, name, batch_id FROM students WHERE id = $student_id LIMIT 1");
if (!$student_res || $student_res->num_rows === 0) die("Student not found.");
$student  = $student_res->fetch_assoc();
$batch_id = $conn->real_escape_string($student['batch_id'] ?? '');

// --- Fetch Courses ---
$courses_arr = [];
$courses_res = $conn->query("
    SELECT c.id, c.title, c.description, c.thumbnail
    FROM courses c
    JOIN enrollments e ON c.id = e.course_id
    WHERE e.student_id = $student_id
    ORDER BY c.title ASC
");
if ($courses_res) {
    while ($row = $courses_res->fetch_assoc()) {
        $courses_arr[] = $row;
    }
}
$total_courses = count($courses_arr);

// --- Assignments Pending ---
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

// --- Notifications ---
$notif_res   = $conn->query("
    SELECT COUNT(*) FROM notifications
    WHERE (recipient_type = 'all'
        OR (recipient_type = 'student' AND FIND_IN_SET($student_id, student_ids)))
      AND is_read = 0
");
$notif_count = $notif_res ? (int)$notif_res->fetch_row()[0] : 0;

// --- Current page (for nav) ---
$current_page = basename($_SERVER['PHP_SELF']);

// --- Nav helper ---
function nav_link($href, $icon, $label, $current, $badge = 0) {
    $active = (basename($href) === $current) ? ' active' : '';
    echo '<a href="' . $href . '" class="nav-link' . $active . '">';
    echo '<i class="' . $icon . '"></i> ' . $label;
    if ($badge > 0) echo '<span class="nav-badge">' . (int)$badge . '</span>';
    echo '</a>';
}

// --- Bottom nav tab map ---
$bnav_map = [
    'dashboard.php'     => 0,
    'mycourses.php'     => 1,
    'assignments.php'   => 2,
    'quizzes.php'       => 2,
    'internship.php'    => 3,
    'job_detail.php'    => 3,
    'profile.php'       => 4,
    'notifications.php' => 4,
];
$active_tab = $bnav_map[$current_page] ?? -1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>My Courses | Ionoxe LMS</title>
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

/* ── MOBILE HEADER ── */
.mobile-header {
  display: none;
  background: var(--bg-card);
  border-bottom: 1px solid var(--border);
  height: 58px; padding: 0 16px;
  align-items: center; justify-content: space-between;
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
  min-width: 18px; text-align: center; line-height: 1.4;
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

/* ── TOPBAR (desktop) ── */
.topbar {
  background: var(--bg-card);
  border-bottom: 1px solid var(--border);
  height: 60px; padding: 0 32px;
  display: flex; align-items: center; justify-content: space-between;
  flex-shrink: 0; position: sticky; top: 0; z-index: 40;
}
.topbar-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 18px; font-weight: 700; color: var(--navy); }
.topbar-right { display: flex; align-items: center; gap: 12px; }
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
.topbar-student { display: flex; align-items: center; gap: 10px; }
.topbar-student img { width: 32px; height: 32px; border-radius: 50%; border: 2px solid var(--border); }
.topbar-student-name { font-size: 13px; font-weight: 600; color: var(--navy); }
.topbar-student-id   { font-size: 11px; color: var(--light); }

/* ── PAGE BODY ── */
.page-body {
  padding: 28px 32px 48px;
  max-width: 1200px; width: 100%; margin: 0 auto;
  display: flex; flex-direction: column; gap: 24px;
}

/* ── PAGE HEADER ── */
.page-header {
  display: flex; align-items: flex-end; justify-content: space-between;
  gap: 16px; flex-wrap: wrap;
}
.page-header-left h2 {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 22px; font-weight: 700; color: var(--navy);
}
.page-header-left p { font-size: 13px; color: var(--light); margin-top: 3px; }
.page-header-left strong { color: var(--orange); font-weight: 700; }

/* ── SEARCH ── */
.search-wrap {
  position: relative;
}
.search-wrap i {
  position: absolute; left: 12px; top: 50%;
  transform: translateY(-50%);
  font-size: 13px; color: var(--light); pointer-events: none;
}
.search-input {
  width: 240px; padding: 9px 14px 9px 36px;
  background: var(--bg-card); border: 1px solid var(--border);
  border-radius: 10px; font-size: 13px; color: var(--body);
  font-family: 'Inter', sans-serif;
  transition: border-color 0.15s, box-shadow 0.15s;
  outline: none;
}
.search-input:focus {
  border-color: var(--orange);
  box-shadow: 0 0 0 3px rgba(249,115,22,0.08);
}
.search-input::placeholder { color: var(--light); }

/* ── STATS STRIP ── */
.stats-strip {
  display: flex; gap: 12px; flex-wrap: wrap;
}
.strip-card {
  display: flex; align-items: center; gap: 10px;
  background: var(--bg-card); border: 1px solid var(--border);
  border-radius: 10px; padding: 12px 16px;
}
.strip-icon {
  width: 34px; height: 34px; border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  font-size: 14px; flex-shrink: 0;
}
.strip-icon.orange { background: var(--orange-bg); color: var(--orange); border: 1px solid var(--orange-border); }
.strip-icon.green  { background: var(--green-bg);  color: var(--green);  border: 1px solid var(--green-border); }
.strip-val { font-family: 'IBM Plex Sans', sans-serif; font-size: 18px; font-weight: 700; color: var(--navy); line-height: 1; }
.strip-lbl { font-size: 10px; color: var(--light); margin-top: 2px; font-weight: 500; }

/* ── COURSE GRID ── */
.courses-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 20px;
}

/* ── COURSE CARD ── */
.course-card {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: 14px;
  overflow: hidden;
  display: flex; flex-direction: column;
  text-decoration: none;
  position: relative;
  transition: box-shadow 0.25s, border-color 0.25s, transform 0.25s;
  /* stagger animation applied via inline style */
  opacity: 0;
  animation: fadeUp 0.4s ease-out forwards;
}
@keyframes fadeUp {
  from { opacity: 0; transform: translateY(12px); }
  to   { opacity: 1; transform: translateY(0); }
}
.course-card:hover {
  box-shadow: 0 10px 30px rgba(0,0,0,0.09);
  border-color: #d1dae9;
  transform: translateY(-3px);
}
/* Top accent bar */
.course-card::before {
  content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, var(--orange), #fbbf24);
  opacity: 0; transition: opacity 0.25s;
}
.course-card:hover::before { opacity: 1; }

/* Thumbnail */
.course-thumb {
  position: relative; height: 152px;
  background: var(--bg-soft); overflow: hidden;
}
.course-thumb img {
  width: 100%; height: 100%; object-fit: cover;
  transition: transform 0.5s ease;
}
.course-card:hover .course-thumb img { transform: scale(1.06); }

/* Hover play overlay */
.thumb-overlay {
  position: absolute; inset: 0;
  background: rgba(26,31,46,0.42);
  display: flex; align-items: center; justify-content: center;
  opacity: 0; transition: opacity 0.25s;
}
.course-card:hover .thumb-overlay { opacity: 1; }
.play-btn {
  display: inline-flex; align-items: center; gap: 6px;
  background: #fff; color: var(--navy);
  padding: 8px 18px; border-radius: 100px;
  font-size: 12px; font-weight: 700;
  box-shadow: 0 4px 16px rgba(0,0,0,0.2);
  transition: transform 0.15s;
}
.course-card:hover .play-btn { transform: scale(1.04); }

/* Placeholder thumbnail */
.thumb-placeholder {
  width: 100%; height: 100%;
  display: flex; align-items: center; justify-content: center;
  background: linear-gradient(135deg, var(--orange-bg), var(--bg-soft));
}
.thumb-placeholder i { font-size: 36px; color: var(--orange); opacity: 0.35; }

/* Card body */
.course-body { padding: 16px 18px; flex: 1; display: flex; flex-direction: column; gap: 8px; }

.course-badge {
  display: inline-flex; align-items: center; gap: 5px;
  background: var(--orange-bg); color: var(--orange);
  border: 1px solid var(--orange-border);
  border-radius: 100px; padding: 2px 10px;
  font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;
  width: fit-content;
}

.course-title {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 14px; font-weight: 700; color: var(--navy);
  line-height: 1.4;
  display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  transition: color 0.15s;
}
.course-card:hover .course-title { color: var(--orange); }

.course-desc {
  font-size: 11.5px; color: var(--light);
  line-height: 1.65; flex: 1;
  display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}

/* Card footer CTA */
.course-footer {
  display: flex; align-items: center; justify-content: space-between;
  padding-top: 12px; margin-top: auto;
  border-top: 1px solid var(--border);
}
.btn-continue {
  display: inline-flex; align-items: center; gap: 6px;
  background: var(--orange-bg); color: var(--orange);
  border: 1px solid var(--orange-border);
  border-radius: 8px; padding: 7px 14px;
  font-size: 11px; font-weight: 700;
  text-decoration: none;
  transition: background 0.15s, box-shadow 0.15s;
  white-space: nowrap;
}
.btn-continue:hover {
  background: var(--orange); color: #fff;
  box-shadow: 0 4px 14px rgba(249,115,22,0.22);
}
.btn-continue i { font-size: 10px; }
.card-arrow { font-size: 14px; color: var(--border); transition: color 0.15s, transform 0.15s; }
.course-card:hover .card-arrow { color: var(--orange); transform: translateX(3px); }

/* ── EMPTY STATE ── */
.empty-state-wrap {
  grid-column: 1 / -1;
  background: var(--bg-card);
  border: 1.5px dashed var(--border);
  border-radius: 16px;
  padding: 60px 20px; text-align: center;
  display: flex; flex-direction: column; align-items: center; gap: 12px;
}
.empty-icon-ring {
  width: 72px; height: 72px; border-radius: 50%;
  background: var(--bg-soft); border: 1.5px dashed var(--border);
  display: flex; align-items: center; justify-content: center;
  font-size: 28px; color: var(--border);
}
.empty-state-wrap h3 { font-family: 'IBM Plex Sans', sans-serif; font-size: 18px; font-weight: 700; color: var(--navy); }
.empty-state-wrap p  { font-size: 13px; color: var(--light); max-width: 320px; }

/* ── HIDDEN (search filter) ── */
.course-card.hidden-card { display: none !important; }

/* ── BOTTOM NAV ── */
.bottom-nav {
  display: none;
  position: fixed; bottom: 0; left: 0; right: 0;
  background: var(--bg-card);
  border-top: 1px solid var(--border);
  padding-bottom: env(safe-area-inset-bottom, 0px);
  z-index: 60;
  box-shadow: 0 -4px 20px rgba(0,0,0,0.06);
}
.bottom-nav-inner { display: flex; height: var(--bnav-h); }
.bnav-item {
  flex: 1; display: flex; flex-direction: column;
  align-items: center; justify-content: center;
  gap: 4px; text-decoration: none; padding: 8px 4px;
  font-size: 9.5px; font-weight: 600; color: var(--light);
  text-transform: uppercase; letter-spacing: 0.4px;
  transition: color 0.15s;
  position: relative; cursor: pointer;
  -webkit-tap-highlight-color: transparent;
}
.bnav-item i { font-size: 18px; transition: transform 0.15s; }
.bnav-item:active i { transform: scale(0.88); }
.bnav-item.active { color: var(--orange); }
.bnav-item.active::before {
  content: '';
  position: absolute; top: 0; left: 20%; right: 20%;
  height: 2.5px; background: var(--orange);
  border-radius: 0 0 4px 4px;
}
.bnav-badge {
  position: absolute; top: 6px; right: calc(50% - 20px);
  background: var(--orange); color: #fff;
  font-size: 8px; font-weight: 800;
  min-width: 15px; height: 15px;
  border-radius: 100px; padding: 0 4px;
  display: flex; align-items: center; justify-content: center;
  border: 2px solid var(--bg-card); line-height: 1;
}

/* ── RESPONSIVE ── */
@media (max-width: 960px) {
  .mobile-header { display: flex; }
  .sidebar       { display: none; }
  .topbar        { display: none; }
  .page-body     { padding: 16px 16px calc(var(--bnav-h) + env(safe-area-inset-bottom, 0px) + 16px); }
  .bottom-nav    { display: flex; flex-direction: column; }
  .search-input  { width: 100%; }
  .search-wrap   { width: 100%; }
  .page-header   { flex-direction: column; align-items: flex-start; }
  .courses-grid  { grid-template-columns: 1fr; gap: 14px; }
  .stats-strip   { gap: 8px; }
}
@media (min-width: 961px) and (max-width: 1200px) {
  .courses-grid { grid-template-columns: repeat(2, 1fr); }
}
</style>
</head>
<body>

<!-- ══ MOBILE HEADER ══ -->
<header class="mobile-header">
  <div style="display:flex;align-items:center;gap:10px;">
    <img src="../IN-LOGO.png" alt="Ionoxe" class="logo">
    <span style="font-family:'IBM Plex Sans',sans-serif;font-size:15px;font-weight:700;color:var(--navy);">My Courses</span>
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
        class="student-avatar" alt="<?= esc($student['name']) ?>">
      <div>
        <div class="student-name"><?= esc($student['name']) ?></div>
        <div class="student-id">ID: <?= esc($student['student_id']) ?></div>
      </div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-label">Main</div>
      <?php
      nav_link('dashboard.php',   'fa-solid fa-house',           'Dashboard',   $current_page);
      nav_link('mycourses.php',   'fa-solid fa-book-open',       'My Courses',  $current_page);
      nav_link('attendance.php',  'fa-solid fa-calendar-check',  'Attendance',  $current_page);
      nav_link('assignments.php', 'fa-solid fa-file-lines',      'Assignments', $current_page, $assignments_pending);
      nav_link('quizzes.php',     'fa-solid fa-circle-question', 'Quizzes',     $current_page);
      ?>
      <div class="nav-section-label">Resources</div>
      <?php
      nav_link('internship.php',   'fa-solid fa-briefcase', 'Job Board',     $current_page);
      nav_link('notifications.php','fa-regular fa-bell',    'Notifications', $current_page, $notif_count);
      nav_link('profile.php',      'fa-regular fa-user',    'Profile',       $current_page);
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
      <span class="topbar-title">My Courses</span>
      <div class="topbar-right">
        <div class="topbar-student">
          <div style="text-align:right;">
            <div class="topbar-student-name"><?= esc($student['name']) ?></div>
            <div class="topbar-student-id">ID: <?= esc($student['student_id']) ?></div>
          </div>
          <img
            src="https://ui-avatars.com/api/?name=<?= urlencode($student['name']) ?>&background=f97316&color=fff&size=64"
            alt="<?= esc($student['name']) ?>">
        </div>
        <a href="notifications.php" class="topbar-notif" aria-label="Notifications">
          <i class="fa-regular fa-bell" style="font-size:14px;"></i>
          <?php if ($notif_count > 0): ?><span class="dot"></span><?php endif; ?>
        </a>
      </div>
    </div>

    <div class="page-body">

      <!-- ── PAGE HEADER ── -->
      <div class="page-header">
        <div class="page-header-left">
          <h2>Course Library</h2>
          <p>
            You are enrolled in <strong><?= $total_courses ?></strong>
            course<?= $total_courses !== 1 ? 's' : '' ?>.
          </p>
        </div>
        <div class="search-wrap">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input
            type="text"
            class="search-input"
            id="courseSearch"
            placeholder="Search courses…"
            autocomplete="off"
            oninput="filterCourses(this.value)">
        </div>
      </div>

      <!-- ── STATS STRIP ── -->
      <div class="stats-strip">
        <div class="strip-card">
          <div class="strip-icon orange"><i class="fa-solid fa-book-open"></i></div>
          <div>
            <div class="strip-val"><?= $total_courses ?></div>
            <div class="strip-lbl">Enrolled Courses</div>
          </div>
        </div>
        <?php if ($assignments_pending > 0): ?>
        <div class="strip-card">
          <div class="strip-icon green"><i class="fa-solid fa-file-lines"></i></div>
          <div>
            <div class="strip-val"><?= $assignments_pending ?></div>
            <div class="strip-lbl">Pending Tasks</div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- ── COURSES GRID ── -->
      <div class="courses-grid" id="coursesGrid">

        <?php if (!empty($courses_arr)): ?>
          <?php foreach ($courses_arr as $i => $c):
            $delay = ($i * 80) + 60; // stagger delay in ms
            $thumb = !empty($c['thumbnail']) ? $c['thumbnail'] : '';
          ?>
          <a
            href="course_lessons.php?course_id=<?= (int)$c['id'] ?>"
            class="course-card"
            data-title="<?= strtolower(esc($c['title'])) ?>"
            style="animation-delay: <?= $delay ?>ms;"
          >
            <!-- Thumbnail -->
            <div class="course-thumb">
              <?php if ($thumb): ?>
                <img src="<?= esc($thumb) ?>" alt="<?= esc($c['title']) ?>" loading="lazy">
              <?php else: ?>
                <div class="thumb-placeholder">
                  <i class="fa-solid fa-book-open"></i>
                </div>
              <?php endif; ?>
              <div class="thumb-overlay">
                <span class="play-btn">
                  <i class="fa-solid fa-play" style="font-size:10px;"></i> Continue
                </span>
              </div>
            </div>

            <!-- Body -->
            <div class="course-body">
              <span class="course-badge">
                <i class="fa-solid fa-circle-check" style="font-size:8px;"></i> Enrolled
              </span>
              <div class="course-title"><?= esc($c['title']) ?></div>
              <div class="course-desc"><?= short_desc($c['description'] ?? '', 90) ?></div>
              <div class="course-footer">
                <span class="btn-continue">
                  <i class="fa-solid fa-play"></i> Continue
                </span>
                <i class="fa-solid fa-arrow-right card-arrow"></i>
              </div>
            </div>
          </a>
          <?php endforeach; ?>

        <?php else: ?>
          <div class="empty-state-wrap">
            <div class="empty-icon-ring">
              <i class="fa-solid fa-book-open"></i>
            </div>
            <h3>Your library is empty</h3>
            <p>You haven't been enrolled in any courses yet. Check back soon!</p>
          </div>
        <?php endif; ?>

        <!-- No search results (hidden by default) -->
        <div class="empty-state-wrap" id="noResults" style="display:none;">
          <div class="empty-icon-ring">
            <i class="fa-solid fa-magnifying-glass"></i>
          </div>
          <h3>No courses found</h3>
          <p>Try a different search term.</p>
        </div>

      </div><!-- /courses-grid -->

    </div><!-- /page-body -->
  </main>

</div><!-- /app-layout -->

<!-- ══ BOTTOM NAV ══ -->
<nav class="bottom-nav" aria-label="Main navigation">
  <div class="bottom-nav-inner">

    <a href="dashboard.php" class="bnav-item <?= $active_tab === 0 ? 'active' : '' ?>" aria-label="Home">
      <i class="fa-solid fa-house"></i><span>Home</span>
    </a>

    <a href="mycourses.php" class="bnav-item <?= $active_tab === 1 ? 'active' : '' ?>" aria-label="Courses">
      <i class="fa-solid fa-book-open"></i><span>Courses</span>
    </a>

    <a href="assignments.php" class="bnav-item <?= $active_tab === 2 ? 'active' : '' ?>" aria-label="Tasks">
      <i class="fa-solid fa-file-lines"></i><span>Tasks</span>
      <?php if ($assignments_pending > 0): ?>
        <span class="bnav-badge"><?= $assignments_pending > 9 ? '9+' : $assignments_pending ?></span>
      <?php endif; ?>
    </a>

    <a href="internship.php" class="bnav-item <?= $active_tab === 3 ? 'active' : '' ?>" aria-label="Jobs">
      <i class="fa-solid fa-briefcase"></i><span>Jobs</span>
    </a>

    <a href="profile.php" class="bnav-item <?= $active_tab === 4 ? 'active' : '' ?>" aria-label="Profile">
      <i class="fa-regular fa-user"></i><span>Profile</span>
    </a>

  </div>
</nav>

<script>
// ── Course search filter ────────────────────────────────────────────────────
function filterCourses(query) {
    var cards    = document.querySelectorAll('.course-card');
    var noResult = document.getElementById('noResults');
    var q        = query.trim().toLowerCase();
    var visible  = 0;

    cards.forEach(function(card) {
        var title = card.getAttribute('data-title') || '';
        if (!q || title.indexOf(q) !== -1) {
            card.classList.remove('hidden-card');
            visible++;
        } else {
            card.classList.add('hidden-card');
        }
    });

    noResult.style.display = (visible === 0 && q.length > 0) ? 'flex' : 'none';
}
</script>
</body>
</html>