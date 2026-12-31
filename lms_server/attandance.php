<?php
define('ACCESS', true);
session_start();
require_once "config.php";
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function short_desc($text, $max = 80) {
    $text = $text ?? '';
    return mb_strlen($text) > $max
        ? htmlspecialchars(mb_substr($text, 0, $max), ENT_QUOTES, 'UTF-8') . '...'
        : htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// ── STUDENT ──────────────────────────────────────────────────────────────────
$student_res = $conn->query("SELECT * FROM students WHERE id = $student_id LIMIT 1");
if (!$student_res || $student_res->num_rows === 0) die("Student not found.");
$student = $student_res->fetch_assoc();

// ── NOTIFICATIONS ─────────────────────────────────────────────────────────────
$notif_res   = $conn->query("
    SELECT COUNT(*) FROM notifications
    WHERE (recipient_type = 'all'
        OR (recipient_type = 'student' AND FIND_IN_SET($student_id, student_ids)))
      AND is_read = 0
");
$notif_count = $notif_res ? (int)$notif_res->fetch_row()[0] : 0;

// ── PENDING ASSIGNMENTS COUNT (for sidebar badge) ─────────────────────────────
$assignments_pending = 0;
$assign_table = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($assign_table && $assign_table->num_rows > 0) {
    $ap_res = $conn->query("
        SELECT COUNT(*) FROM assignments a
        JOIN enrollments e ON a.course_id = e.course_id
        WHERE e.student_id = $student_id AND a.due_date > NOW()
    ");
    $assignments_pending = $ap_res ? (int)$ap_res->fetch_row()[0] : 0;
}

// ── ALL ASSIGNMENTS ───────────────────────────────────────────────────────────
$assignments = [];
$has_assign  = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($has_assign && $has_assign->num_rows > 0) {
    // Check if submission table exists
    $has_sub = $conn->query("SHOW TABLES LIKE 'assignment_submissions'");
    $sub_join = ($has_sub && $has_sub->num_rows > 0)
        ? "LEFT JOIN assignment_submissions asub ON asub.assignment_id = a.id AND asub.student_id = $student_id"
        : "";
    $sub_cols = ($has_sub && $has_sub->num_rows > 0)
        ? ", asub.id AS submission_id, asub.submitted_at, asub.grade, asub.feedback"
        : ", NULL AS submission_id, NULL AS submitted_at, NULL AS grade, NULL AS feedback";

    $res = $conn->query("
        SELECT a.*, c.title AS course_title $sub_cols
        FROM assignments a
        JOIN enrollments e ON a.course_id = e.course_id
        JOIN courses c ON c.id = a.course_id
        $sub_join
        WHERE e.student_id = $student_id
        ORDER BY a.due_date ASC
    ");
    if ($res) {
        while ($row = $res->fetch_assoc()) $assignments[] = $row;
    }
}

// ── SPLIT BY STATUS ───────────────────────────────────────────────────────────
$pending   = [];
$submitted = [];
$overdue   = [];

foreach ($assignments as $a) {
    if (!empty($a['submission_id'])) {
        $submitted[] = $a;
    } elseif (strtotime($a['due_date']) < time()) {
        $overdue[] = $a;
    } else {
        $pending[] = $a;
    }
}

$total_count     = count($assignments);
$pending_count   = count($pending);
$submitted_count = count($submitted);
$overdue_count   = count($overdue);

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Assignments | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ══ RESET & BASE ══ */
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
  --red:           #dc2626;
  --red-bg:        #fef2f2;
  --red-border:    rgba(220,38,38,0.18);
  --yellow:        #d97706;
  --yellow-bg:     #fffbeb;
  --yellow-border: rgba(217,119,6,0.2);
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

::-webkit-scrollbar { width: 5px; height: 5px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--border); border-radius: 10px; }

/* ══ MOBILE HEADER ══ */
.mobile-header {
  display: none;
  background: var(--bg-card); border-bottom: 1px solid var(--border);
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
  width: 8px; height: 8px; background: var(--orange);
  border-radius: 50%; border: 2px solid #fff;
}

/* ══ LAYOUT ══ */
.app-layout { display: flex; flex: 1; overflow: hidden; }

/* ══ SIDEBAR ══ */
.sidebar {
  width: var(--sidebar-w); background: var(--bg-card);
  border-right: 1px solid var(--border);
  display: flex; flex-direction: column;
  flex-shrink: 0; overflow-y: auto;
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
.student-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border); flex-shrink: 0; }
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

/* ══ MAIN CONTENT ══ */
.main-content { flex: 1; overflow-y: auto; overflow-x: hidden; display: flex; flex-direction: column; }

/* ══ TOPBAR (desktop) ══ */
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

/* ══ PAGE BODY ══ */
.page-body {
  padding: 28px 32px 48px;
  max-width: 1200px; width: 100%;
  margin: 0 auto;
  display: flex; flex-direction: column; gap: 28px;
}

/* ══ SECTION HEADER ══ */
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

/* ══ PAGE HEADER STRIP ══ */
.page-strip {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px;
  padding: 22px 24px;
  display: flex; align-items: center; justify-content: space-between; gap: 16px;
  position: relative; overflow: hidden;
}
.page-strip::after {
  content: ''; position: absolute; right: 0; top: 0; bottom: 0; width: 200px;
  background: linear-gradient(90deg, transparent, var(--orange-bg));
  pointer-events: none;
}
.page-strip-text h2 {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 20px; font-weight: 700; color: var(--navy); margin-bottom: 4px;
}
.page-strip-text p { font-size: 13px; color: var(--muted); }

/* ══ STAT CARDS ══ */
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

/* ══ FILTER TABS ══ */
.filter-tabs {
  display: flex; align-items: center; gap: 6px;
  background: var(--bg-card); border: 1px solid var(--border);
  border-radius: 10px; padding: 5px;
  width: fit-content;
}
.filter-tab {
  padding: 7px 16px; border-radius: 7px;
  font-size: 12px; font-weight: 600; color: var(--muted);
  cursor: pointer; border: none; background: none;
  transition: background 0.15s, color 0.15s;
  display: flex; align-items: center; gap: 6px;
}
.filter-tab .tab-count {
  font-size: 9px; font-weight: 800;
  background: var(--border); color: var(--muted);
  padding: 1px 6px; border-radius: 100px; min-width: 18px; text-align: center;
  transition: background 0.15s, color 0.15s;
}
.filter-tab:hover { background: var(--bg-soft); color: var(--navy); }
.filter-tab.active { background: var(--orange); color: #fff; }
.filter-tab.active .tab-count { background: rgba(255,255,255,0.25); color: #fff; }

/* ══ ASSIGNMENT GRID ══ */
.assignments-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
  gap: 16px;
}

/* ══ ASSIGNMENT CARD ══ */
.asgn-card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px;
  padding: 0; overflow: hidden;
  display: flex; flex-direction: column;
  transition: box-shadow 0.2s, border-color 0.2s, transform 0.2s;
  position: relative;
}
.asgn-card:hover { box-shadow: 0 8px 24px rgba(0,0,0,0.08); border-color: #d9e2ee; transform: translateY(-2px); }
.asgn-card-accent {
  height: 4px; width: 100%;
}
.asgn-card-accent.pending   { background: linear-gradient(90deg, var(--orange), #fb923c); }
.asgn-card-accent.submitted { background: linear-gradient(90deg, var(--green), #4ade80); }
.asgn-card-accent.overdue   { background: linear-gradient(90deg, var(--red), #f87171); }

.asgn-card-body { padding: 18px 20px; flex: 1; display: flex; flex-direction: column; gap: 10px; }

.asgn-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.asgn-course-chip {
  font-size: 10px; font-weight: 700; color: var(--cyan);
  background: var(--cyan-bg); border: 1px solid rgba(8,145,178,0.15);
  padding: 3px 9px; border-radius: 100px;
  text-transform: uppercase; letter-spacing: 0.4px;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 160px;
}

.status-badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 9px; border-radius: 100px;
  font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;
  white-space: nowrap; flex-shrink: 0;
}
.status-badge.pending   { background: var(--orange-bg); color: var(--orange); border: 1px solid var(--orange-border); }
.status-badge.submitted { background: var(--green-bg);  color: var(--green);  border: 1px solid var(--green-border); }
.status-badge.overdue   { background: var(--red-bg);    color: var(--red);    border: 1px solid var(--red-border); }
.status-dot { width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
.status-dot.blink { animation: blink 1.3s ease infinite; }
@keyframes blink { 0%,100%{opacity:1} 50%{opacity:0.3} }

.asgn-title {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 14px; font-weight: 700; color: var(--navy); line-height: 1.4;
}
.asgn-desc { font-size: 12px; color: var(--light); line-height: 1.7; }

.asgn-meta {
  display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
  padding-top: 10px; border-top: 1px solid var(--border);
}
.asgn-meta-item { display: flex; align-items: center; gap: 5px; font-size: 11px; color: var(--muted); }
.asgn-meta-item i { font-size: 10px; color: var(--light); }
.asgn-meta-item.danger i,
.asgn-meta-item.danger { color: var(--red); font-weight: 600; }
.asgn-meta-item.success i,
.asgn-meta-item.success { color: var(--green); font-weight: 600; }

.asgn-footer {
  padding: 12px 20px;
  border-top: 1px solid var(--border);
  background: var(--bg-soft);
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
}

/* Grade chip */
.grade-chip {
  display: inline-flex; align-items: center; gap: 5px;
  background: var(--green-bg); border: 1px solid var(--green-border);
  color: var(--green); font-size: 11px; font-weight: 700;
  padding: 4px 10px; border-radius: 7px;
}

/* Action buttons */
.btn-submit {
  display: inline-flex; align-items: center; gap: 6px;
  background: var(--orange); color: #fff;
  padding: 7px 16px; border-radius: 7px;
  font-size: 11px; font-weight: 700;
  text-decoration: none; border: none; cursor: pointer;
  transition: background 0.15s, box-shadow 0.15s; white-space: nowrap;
}
.btn-submit:hover { background: var(--orange-dark); box-shadow: 0 4px 12px rgba(249,115,22,0.25); }

.btn-view {
  display: inline-flex; align-items: center; gap: 6px;
  background: none; color: var(--green);
  padding: 7px 14px; border-radius: 7px;
  font-size: 11px; font-weight: 700;
  text-decoration: none; border: 1px solid var(--green-border);
  transition: background 0.15s; white-space: nowrap;
}
.btn-view:hover { background: var(--green-bg); }

.btn-overdue {
  display: inline-flex; align-items: center; gap: 6px;
  background: none; color: var(--red);
  padding: 7px 14px; border-radius: 7px;
  font-size: 11px; font-weight: 700;
  text-decoration: none; border: 1px solid var(--red-border);
  white-space: nowrap;
}

/* Due soon warning */
.due-soon-bar {
  display: flex; align-items: center; gap: 6px;
  background: var(--yellow-bg); border: 1px solid var(--yellow-border);
  border-radius: 8px; padding: 8px 12px;
  font-size: 11px; font-weight: 600; color: var(--yellow);
}
.due-soon-bar i { font-size: 11px; }

/* ══ EMPTY STATE ══ */
.empty-state {
  grid-column: 1 / -1;
  background: var(--bg-card); border: 1px dashed var(--border); border-radius: 12px;
  padding: 60px 40px; text-align: center; color: var(--light);
}
.empty-state i { font-size: 40px; opacity: 0.2; display: block; margin-bottom: 14px; }
.empty-state p { font-size: 14px; font-weight: 500; }
.empty-state small { font-size: 12px; display: block; margin-top: 4px; opacity: 0.75; }

/* ══ BOTTOM NAV ══ */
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
  gap: 4px; text-decoration: none;
  padding: 8px 4px;
  font-size: 9.5px; font-weight: 600; color: var(--light);
  text-transform: uppercase; letter-spacing: 0.4px;
  transition: color 0.15s; position: relative;
  -webkit-tap-highlight-color: transparent; cursor: pointer;
}
.bnav-item i { font-size: 18px; transition: transform 0.15s; }
.bnav-item:active i { transform: scale(0.88); }
.bnav-item.active { color: var(--orange); }
.bnav-item.active::before {
  content: ''; position: absolute;
  top: 0; left: 20%; right: 20%;
  height: 2.5px; background: var(--orange);
  border-radius: 0 0 4px 4px;
}
.bnav-badge {
  position: absolute; top: 6px; right: calc(50% - 20px);
  background: var(--orange); color: #fff;
  font-size: 8px; font-weight: 800;
  min-width: 15px; height: 15px; border-radius: 100px; padding: 0 4px;
  display: flex; align-items: center; justify-content: center;
  border: 2px solid var(--bg-card); line-height: 1;
}

/* ══ RESPONSIVE ══ */
@media (max-width: 960px) {
  .mobile-header { display: flex; }
  .sidebar       { display: none; }
  .topbar        { display: none; }
  .page-body     { padding: 16px 16px calc(var(--bnav-h) + env(safe-area-inset-bottom, 0px) + 16px); }
  .stats-row     { grid-template-columns: repeat(2, 1fr); gap: 8px; }
  .stat-card     { padding: 14px 12px; gap: 10px; }
  .stat-icon     { width: 34px; height: 34px; font-size: 13px; border-radius: 8px; }
  .stat-val      { font-size: 20px; }
  .assignments-grid { grid-template-columns: 1fr; }
  .bottom-nav    { display: flex; flex-direction: column; }
  .filter-tabs   { overflow-x: auto; width: 100%; }
}
@media (max-width: 600px) {
  .stats-row     { grid-template-columns: repeat(2, 1fr); gap: 6px; }
  .stat-lbl      { font-size: 9px; }
  .stat-val      { font-size: 18px; }
  .stat-icon     { width: 30px; height: 30px; font-size: 12px; }
  .stat-card     { gap: 8px; padding: 12px 10px; }
}
</style>
</head>
<body>

<!-- ══ MOBILE TOP HEADER ══ -->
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

  <!-- ══ SIDEBAR ══ -->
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
        class="student-avatar" alt="<?= esc($student['name']) ?>">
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
      nav_link('notifications.php', 'fa-regular fa-bell',   'Notifications', $current_page, $notif_count);
      nav_link('profile.php',       'fa-regular fa-user',   'Profile',       $current_page);
      ?>
    </nav>

    <div class="sidebar-footer">
      <a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
    </div>
  </aside>

  <!-- ══ MAIN ══ -->
  <main class="main-content">

    <!-- Desktop Topbar -->
    <div class="topbar">
      <span class="topbar-title">Assignments</span>
      <div class="topbar-right">
        <span class="topbar-time" id="live-time"></span>
        <a href="notifications.php" class="topbar-notif" aria-label="Notifications">
          <i class="fa-regular fa-bell" style="font-size:14px;"></i>
          <?php if ($notif_count > 0): ?><span class="dot"></span><?php endif; ?>
        </a>
      </div>
    </div>

    <div class="page-body">

      <!-- ── PAGE STRIP ── -->
      <div class="page-strip">
        <div class="page-strip-text">
          <h2>📋 Assignments</h2>
          <p>Track, submit, and review all your tasks in one place.</p>
        </div>
        <?php if ($pending_count > 0): ?>
          <span style="display:inline-flex;align-items:center;gap:6px;background:var(--orange-bg);border:1px solid var(--orange-border);border-radius:100px;padding:6px 14px;font-size:11px;font-weight:700;color:var(--orange);flex-shrink:0;">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= $pending_count ?> task<?= $pending_count > 1 ? 's' : '' ?> pending
          </span>
        <?php else: ?>
          <span style="display:inline-flex;align-items:center;gap:6px;background:var(--green-bg);border:1px solid var(--green-border);border-radius:100px;padding:6px 14px;font-size:11px;font-weight:700;color:var(--green);flex-shrink:0;">
            <i class="fa-solid fa-circle-check"></i> All caught up!
          </span>
        <?php endif; ?>
      </div>

      <!-- ── STATS ── -->
      <div class="stats-row">
        <div class="stat-card">
          <div class="stat-icon cyan"><i class="fa-solid fa-layer-group"></i></div>
          <div>
            <div class="stat-val"><?= $total_count ?></div>
            <div class="stat-lbl">Total Assignments</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
          <div>
            <div class="stat-val"><?= $pending_count ?></div>
            <div class="stat-lbl">Pending</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i class="fa-solid fa-circle-check"></i></div>
          <div>
            <div class="stat-val"><?= $submitted_count ?></div>
            <div class="stat-lbl">Submitted</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon red"><i class="fa-solid fa-triangle-exclamation"></i></div>
          <div>
            <div class="stat-val"><?= $overdue_count ?></div>
            <div class="stat-lbl">Overdue</div>
          </div>
        </div>
      </div>

      <!-- ── TABS + GRID ── -->
      <section>
        <div class="section-head">
          <div>
            <div class="filter-tabs" id="filterTabs">
              <button class="filter-tab active" data-filter="all">
                All <span class="tab-count"><?= $total_count ?></span>
              </button>
              <button class="filter-tab" data-filter="pending">
                Pending <span class="tab-count"><?= $pending_count ?></span>
              </button>
              <button class="filter-tab" data-filter="submitted">
                Submitted <span class="tab-count"><?= $submitted_count ?></span>
              </button>
              <button class="filter-tab" data-filter="overdue">
                Overdue <span class="tab-count"><?= $overdue_count ?></span>
              </button>
            </div>
          </div>
        </div>

        <div class="assignments-grid" id="assignmentsGrid">

          <?php if (empty($assignments)): ?>
            <div class="empty-state">
              <i class="fa-solid fa-file-lines"></i>
              <p>No assignments yet.</p>
              <small>Check back once your courses have assignments published.</small>
            </div>

          <?php else: ?>
            <?php foreach ($assignments as $a):
              $is_submitted = !empty($a['submission_id']);
              $is_overdue   = !$is_submitted && strtotime($a['due_date']) < time();
              $status       = $is_submitted ? 'submitted' : ($is_overdue ? 'overdue' : 'pending');

              $due_ts     = strtotime($a['due_date']);
              $now        = time();
              $diff_secs  = $due_ts - $now;
              $due_soon   = !$is_submitted && !$is_overdue && $diff_secs > 0 && $diff_secs < 86400 * 2;

              $due_label  = date('d M Y, h:i A', $due_ts);
              $sub_label  = !empty($a['submitted_at']) ? date('d M Y, h:i A', strtotime($a['submitted_at'])) : null;

              // Relative due
              if ($is_overdue) {
                  $days_over = ceil(abs($diff_secs) / 86400);
                  $due_rel   = $days_over . 'd overdue';
              } elseif ($diff_secs < 3600) {
                  $due_rel = 'Due in <1h';
              } elseif ($diff_secs < 86400) {
                  $due_rel = 'Due in ' . round($diff_secs / 3600) . 'h';
              } else {
                  $due_rel = 'Due in ' . round($diff_secs / 86400) . 'd';
              }
            ?>
            <div class="asgn-card" data-status="<?= $status ?>">
              <div class="asgn-card-accent <?= $status ?>"></div>
              <div class="asgn-card-body">

                <!-- TOP ROW -->
                <div class="asgn-top">
                  <span class="asgn-course-chip" title="<?= esc($a['course_title']) ?>">
                    <?= esc($a['course_title']) ?>
                  </span>
                  <span class="status-badge <?= $status ?>">
                    <span class="status-dot <?= $status === 'pending' ? 'blink' : '' ?>"></span>
                    <?= ucfirst($status) ?>
                  </span>
                </div>

                <!-- TITLE + DESC -->
                <div>
                  <div class="asgn-title"><?= esc($a['title'] ?? 'Assignment') ?></div>
                  <?php if (!empty($a['description'])): ?>
                    <div class="asgn-desc"><?= short_desc($a['description'], 90) ?></div>
                  <?php endif; ?>
                </div>

                <!-- DUE SOON WARNING -->
                <?php if ($due_soon): ?>
                  <div class="due-soon-bar">
                    <i class="fa-solid fa-clock"></i>
                    Heads up — this is due soon!
                  </div>
                <?php endif; ?>

                <!-- META -->
                <div class="asgn-meta">
                  <div class="asgn-meta-item <?= $is_overdue ? 'danger' : ($is_submitted ? 'success' : '') ?>">
                    <i class="fa-regular fa-calendar<?= $is_overdue ? '-xmark' : '' ?>"></i>
                    <?php if ($is_submitted): ?>
                      Submitted <?= $sub_label ?>
                    <?php else: ?>
                      Due <?= $due_label ?>
                    <?php endif; ?>
                  </div>
                  <?php if (!$is_submitted): ?>
                    <div class="asgn-meta-item <?= $is_overdue ? 'danger' : '' ?>">
                      <i class="fa-solid fa-hourglass<?= $is_overdue ? '-end' : '-half' ?>"></i>
                      <?= $due_rel ?>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($a['max_marks'])): ?>
                    <div class="asgn-meta-item">
                      <i class="fa-solid fa-star"></i>
                      <?= (int)$a['max_marks'] ?> marks
                    </div>
                  <?php endif; ?>
                </div>

              </div>

              <!-- FOOTER -->
              <div class="asgn-footer">
                <?php if ($is_submitted): ?>
                  <?php if (!empty($a['grade'])): ?>
                    <span class="grade-chip">
                      <i class="fa-solid fa-star" style="font-size:10px;"></i>
                      Grade: <?= esc($a['grade']) ?><?= !empty($a['max_marks']) ? '/' . (int)$a['max_marks'] : '' ?>
                    </span>
                  <?php else: ?>
                    <span style="font-size:11px;color:var(--light);font-style:italic;">Awaiting grade</span>
                  <?php endif; ?>
                  <a href="assignment_detail.php?id=<?= (int)$a['id'] ?>" class="btn-view">
                    <i class="fa-regular fa-eye" style="font-size:10px;"></i> View
                  </a>

                <?php elseif ($is_overdue): ?>
                  <span style="font-size:11px;color:var(--red);font-weight:600;">
                    <i class="fa-solid fa-lock" style="font-size:10px;"></i> Deadline passed
                  </span>
                  <a href="assignment_detail.php?id=<?= (int)$a['id'] ?>" class="btn-overdue">
                    <i class="fa-regular fa-eye" style="font-size:10px;"></i> Details
                  </a>

                <?php else: ?>
                  <span style="font-size:11px;color:var(--muted);">
                    <?php if (!empty($a['file_path'])): ?>
                      <i class="fa-solid fa-paperclip" style="font-size:10px;"></i> Has attachment
                    <?php else: ?>
                      &nbsp;
                    <?php endif; ?>
                  </span>
                  <a href="assignment_detail.php?id=<?= (int)$a['id'] ?>" class="btn-submit">
                    <i class="fa-solid fa-arrow-up-from-bracket" style="font-size:10px;"></i> Submit
                  </a>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>

        </div><!-- /assignments-grid -->
      </section>

    </div><!-- /page-body -->
  </main>

</div><!-- /app-layout -->

<!-- ══ BOTTOM NAV ══ -->
<?php
$bnav_map = [
  'dashboard.php'   => 0,
  'mycourses.php'   => 1,
  'assignments.php' => 2,
  'quizzes.php'     => 2,
  'internship.php'  => 3,
  'jobs.php'        => 3,
  'profile.php'     => 4,
];
$active_tab = $bnav_map[$current_page] ?? -1;
?>
<nav class="bottom-nav" aria-label="Main navigation">
  <div class="bottom-nav-inner">
    <a href="dashboard.php" class="bnav-item <?= $active_tab === 0 ? 'active' : '' ?>">
      <i class="fa-solid fa-house"></i><span>Home</span>
    </a>
    <a href="mycourses.php" class="bnav-item <?= $active_tab === 1 ? 'active' : '' ?>">
      <i class="fa-solid fa-book-open"></i><span>Courses</span>
    </a>
    <a href="assignments.php" class="bnav-item <?= $active_tab === 2 ? 'active' : '' ?>">
      <i class="fa-solid fa-file-lines"></i><span>Tasks</span>
      <?php if ($assignments_pending > 0): ?>
        <span class="bnav-badge"><?= $assignments_pending > 9 ? '9+' : $assignments_pending ?></span>
      <?php endif; ?>
    </a>
    <a href="jobs.php" class="bnav-item <?= $active_tab === 3 ? 'active' : '' ?>">
      <i class="fa-solid fa-briefcase"></i><span>Jobs</span>
    </a>
    <a href="profile.php" class="bnav-item <?= $active_tab === 4 ? 'active' : '' ?>">
      <i class="fa-regular fa-user"></i><span>Profile</span>
    </a>
  </div>
</nav>

<script>
// ── FILTER TABS ──────────────────────────────────────────────────────────────
document.getElementById('filterTabs').addEventListener('click', function(e) {
    var btn = e.target.closest('.filter-tab');
    if (!btn) return;

    document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
    btn.classList.add('active');

    var filter = btn.dataset.filter;
    var cards  = document.querySelectorAll('.asgn-card');

    cards.forEach(function(card) {
        if (filter === 'all' || card.dataset.status === filter) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });

    // Show empty state if no cards visible
    var grid = document.getElementById('assignmentsGrid');
    var visible = Array.from(cards).filter(c => c.style.display !== 'none');
    var existingEmpty = grid.querySelector('.filter-empty');
    if (existingEmpty) existingEmpty.remove();

    if (visible.length === 0) {
        var labels = {pending:'pending',submitted:'submitted',overdue:'overdue'};
        var el = document.createElement('div');
        el.className = 'empty-state filter-empty';
        el.innerHTML = '<i class="fa-solid fa-filter-circle-xmark"></i>' +
                       '<p>No ' + (labels[filter] || '') + ' assignments.</p>' +
                       '<small>Great job keeping up!</small>';
        grid.appendChild(el);
    }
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
document.addEventListener('visibilitychange', function() {
    if (document.visibilityState === 'visible') updateTime();
});
</script>
</body>
</html>