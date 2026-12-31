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
function time_ago($dt) {
    $d = time() - strtotime($dt);
    if ($d < 60)    return 'Just now';
    if ($d < 3600)  return floor($d/60).' min ago';
    if ($d < 86400) return floor($d/3600).' hr ago';
    if ($d < 604800)return floor($d/86400).' day'.( floor($d/86400)>1?'s':'').' ago';
    return date('d M Y', strtotime($dt));
}

// ── STUDENT ───────────────────────────────────────────────
$student = $conn->query("SELECT id, student_id, name FROM students WHERE id = $student_id LIMIT 1")->fetch_assoc();

// ── NOTIFICATIONS ─────────────────────────────────────────
$notif_count = 0;
$nr = $conn->query("SELECT COUNT(*) FROM notifications
    WHERE (recipient_type='all' OR (recipient_type='student' AND FIND_IN_SET($student_id,student_ids)))
    AND is_read=0");
if ($nr) $notif_count = (int)$nr->fetch_row()[0];

// ── PENDING ASSIGNMENTS (nav badge) ──────────────────────
$assignments_pending = 0;
$at = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($at && $at->num_rows > 0) {
    $apr = $conn->query("SELECT COUNT(*) FROM assignments a
        JOIN enrollments e ON a.course_id=e.course_id
        WHERE e.student_id=$student_id AND a.due_date>NOW()");
    if ($apr) $assignments_pending = (int)$apr->fetch_row()[0];
}

// ── JOBS ──────────────────────────────────────────────────
$search = trim($_GET['q'] ?? '');
$filter_type = trim($_GET['type'] ?? '');

// Detect available columns
$col_type   = $conn->query("SHOW COLUMNS FROM jobs LIKE 'type'");
$col_salary = $conn->query("SHOW COLUMNS FROM jobs LIKE 'salary'");
$col_status = $conn->query("SHOW COLUMNS FROM jobs LIKE 'status'");
$has_type   = $col_type   && $col_type->num_rows > 0;
$has_salary = $col_salary && $col_salary->num_rows > 0;
$has_status = $col_status && $col_status->num_rows > 0;

$where = [];
if ($has_status) $where[] = "(status = 'active' OR status IS NULL)";
if ($search !== '') {
    $s = $conn->real_escape_string($search);
    $where[] = "(title LIKE '%$s%' OR company LIKE '%$s%' OR location LIKE '%$s%')";
}
if ($filter_type !== '' && $has_type) {
    $ft = $conn->real_escape_string($filter_type);
    $where[] = "type = '$ft'";
}
$where_sql = $where ? 'WHERE '.implode(' AND ', $where) : '';
$jobs_res  = $conn->query("SELECT * FROM jobs $where_sql ORDER BY posted_date DESC");
$jobs_all  = [];
if ($jobs_res) while ($r = $jobs_res->fetch_assoc()) $jobs_all[] = $r;

// job types for filter pills
$types_res = $has_type ? $conn->query("SELECT DISTINCT type FROM jobs WHERE type IS NOT NULL AND type!='' ORDER BY type") : null;
$job_types = [];
if ($types_res) while ($r=$types_res->fetch_assoc()) $job_types[] = $r['type'];

$total_jobs = count($jobs_all);

$current_page = basename($_SERVER['PHP_SELF']);
function nav_link($href,$icon,$label,$cur,$badge=0){
    $active=basename($href)===$cur?' active':'';
    echo "<a href='$href' class='nav-link$active'><i class='$icon'></i> $label";
    if($badge>0) echo "<span class='nav-badge'>$badge</span>";
    echo "</a>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Job Board | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --orange:#f97316;--orange-dark:#ea580c;
  --orange-bg:#fff7ed;--orange-border:rgba(249,115,22,.2);
  --green:#16a34a;--green-dark:#15803d;
  --green-bg:#f0fdf4;--green-border:rgba(22,163,74,.18);
  --cyan:#0891b2;--cyan-bg:#f0f9ff;
  --purple:#7c3aed;--purple-bg:#f5f3ff;--purple-border:rgba(124,58,237,.2);
  --red:#dc2626;--red-bg:#fef2f2;--red-border:rgba(220,38,38,.18);
  --navy:#1a1f2e;--body:#2a3142;--muted:#536275;
  --light:#7a8ba5;--border:#e8ecf4;
  --bg-page:#f1f3f8;--bg-card:#fff;--bg-soft:#f8f9fc;
  --sidebar-w:240px;--bnav-h:64px;
}
html,body{height:100%}
body{font-family:'Inter',sans-serif;background:var(--bg-page);color:var(--body);
  display:flex;flex-direction:column;-webkit-tap-highlight-color:transparent;line-height:1.5}
::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:var(--border);border-radius:10px}

/* mobile header */
.mobile-header{display:none;background:var(--bg-card);border-bottom:1px solid var(--border);
  height:58px;padding:0 16px;align-items:center;justify-content:space-between;
  position:sticky;top:0;z-index:50;flex-shrink:0}
.mobile-header img.logo{height:28px;object-fit:contain}
.notif-btn{position:relative;background:none;border:none;cursor:pointer;
  padding:4px;color:var(--muted);text-decoration:none;display:inline-flex;align-items:center}
.notif-dot{position:absolute;top:2px;right:2px;width:8px;height:8px;
  background:var(--orange);border-radius:50%;border:2px solid #fff}

/* layout */
.app-layout{display:flex;flex:1;overflow:hidden}

/* sidebar */
.sidebar{width:var(--sidebar-w);background:var(--bg-card);border-right:1px solid var(--border);
  display:flex;flex-direction:column;flex-shrink:0;overflow-y:auto}
.sidebar-brand{padding:20px 20px 16px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;gap:10px}
.sidebar-brand img{height:32px;object-fit:contain}
.sidebar-student{padding:16px 20px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;gap:10px}
.student-avatar{width:36px;height:36px;border-radius:50%;object-fit:cover;
  border:2px solid var(--border);flex-shrink:0}
.student-name{font-size:13px;font-weight:600;color:var(--navy);line-height:1.2}
.student-id{font-size:10px;color:var(--light);margin-top:2px}
.sidebar-nav{flex:1;padding:12px}
.nav-section-label{font-size:9px;font-weight:700;color:var(--light);
  text-transform:uppercase;letter-spacing:.8px;padding:0 8px;margin:14px 0 6px}
.nav-link{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:8px;
  font-size:13px;font-weight:500;color:var(--muted);text-decoration:none;
  transition:background .15s,color .15s;margin-bottom:2px}
.nav-link i{width:16px;text-align:center;font-size:13px;flex-shrink:0}
.nav-link:hover{background:var(--bg-soft);color:var(--navy)}
.nav-link.active{background:var(--orange-bg);color:var(--orange);font-weight:600}
.nav-link.active i{color:var(--orange)}
.nav-badge{margin-left:auto;background:var(--orange);color:#fff;font-size:9px;
  font-weight:700;padding:2px 6px;border-radius:100px;min-width:18px;
  text-align:center;line-height:1.4}
.sidebar-footer{padding:14px 12px;border-top:1px solid var(--border)}
.sidebar-footer a{display:flex;align-items:center;gap:10px;padding:9px 10px;
  border-radius:8px;font-size:13px;font-weight:500;color:var(--light);
  text-decoration:none;transition:background .15s,color .15s}
.sidebar-footer a:hover{background:#fef2f2;color:#dc2626}

/* main */
.main-content{flex:1;overflow-y:auto;overflow-x:hidden;display:flex;flex-direction:column}

/* topbar */
.topbar{background:var(--bg-card);border-bottom:1px solid var(--border);
  height:60px;padding:0 32px;display:flex;align-items:center;
  justify-content:space-between;flex-shrink:0;position:sticky;top:0;z-index:40}
.topbar-title{font-family:'IBM Plex Sans',sans-serif;font-size:18px;font-weight:700;color:var(--navy)}
.topbar-right{display:flex;align-items:center;gap:12px}
.topbar-time{font-size:12px;color:var(--light);background:var(--bg-soft);
  border:1px solid var(--border);border-radius:6px;padding:5px 10px}
.topbar-notif{position:relative;background:none;border:1px solid var(--border);
  border-radius:8px;width:34px;height:34px;display:flex;align-items:center;
  justify-content:center;cursor:pointer;color:var(--muted);text-decoration:none;
  transition:background .15s,border-color .15s}
.topbar-notif:hover{background:var(--bg-soft);border-color:var(--orange-border);color:var(--orange)}
.topbar-notif .dot{position:absolute;top:6px;right:6px;width:7px;height:7px;
  background:var(--orange);border-radius:50%;border:2px solid #fff}

/* page body */
.page-body{padding:28px 32px 48px;max-width:1200px;width:100%;margin:0 auto;
  display:flex;flex-direction:column;gap:24px}

/* title strip */
.title-strip{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;
  padding:22px 24px;display:flex;align-items:center;justify-content:space-between;
  gap:16px;position:relative;overflow:hidden}
.title-strip::after{content:'';position:absolute;right:0;top:0;bottom:0;width:200px;
  background:linear-gradient(90deg,transparent,var(--green-bg));pointer-events:none}
.title-strip h2{font-family:'IBM Plex Sans',sans-serif;font-size:20px;font-weight:700;
  color:var(--navy);margin-bottom:4px}
.title-strip p{font-size:13px;color:var(--muted)}
.strip-badge{display:inline-flex;align-items:center;gap:6px;border-radius:100px;
  padding:5px 12px;font-size:11px;font-weight:600;flex-shrink:0}

/* search + filter bar */
.search-bar{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.search-wrap{position:relative;flex:1;min-width:200px}
.search-wrap i{position:absolute;left:12px;top:50%;transform:translateY(-50%);
  font-size:13px;color:var(--light);pointer-events:none}
.search-input{width:100%;padding:9px 14px 9px 36px;font-family:'Inter',sans-serif;
  font-size:13px;color:var(--navy);background:var(--bg-card);
  border:1.5px solid var(--border);border-radius:9px;outline:none;
  transition:border-color .15s,box-shadow .15s}
.search-input::placeholder{color:var(--light)}
.search-input:focus{border-color:var(--orange);box-shadow:0 0 0 3px rgba(249,115,22,.1)}
.filter-pills{display:flex;gap:6px;flex-wrap:wrap}
.filter-pill{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;
  border-radius:8px;font-size:12px;font-weight:600;border:1.5px solid var(--border);
  background:var(--bg-card);color:var(--muted);text-decoration:none;
  transition:all .15s;cursor:pointer;white-space:nowrap;font-family:'Inter',sans-serif}
.filter-pill:hover{background:var(--bg-soft);color:var(--navy);border-color:#d0d9e8}
.filter-pill.active{background:var(--orange-bg);color:var(--orange);
  border-color:var(--orange-border);box-shadow:0 2px 8px rgba(249,115,22,.12)}

/* stats */
.stats-row{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.stat-card{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;
  padding:18px 20px;display:flex;align-items:center;gap:14px;
  transition:box-shadow .2s,border-color .2s}
.stat-card:hover{box-shadow:0 4px 16px rgba(0,0,0,.06);border-color:#d9e2ee}
.stat-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;
  justify-content:center;font-size:16px;flex-shrink:0}
.si-green {background:var(--green-bg); color:var(--green); border:1px solid var(--green-border)}
.si-orange{background:var(--orange-bg);color:var(--orange);border:1px solid var(--orange-border)}
.si-cyan  {background:var(--cyan-bg);  color:var(--cyan);  border:1px solid rgba(8,145,178,.15)}
.stat-val{font-family:'IBM Plex Sans',sans-serif;font-size:24px;font-weight:700;
  color:var(--navy);line-height:1}
.stat-lbl{font-size:11px;color:var(--light);margin-top:3px;font-weight:500}

/* section head */
.sec-head{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:16px}
.sec-head h3{font-family:'IBM Plex Sans',sans-serif;font-size:16px;font-weight:700;color:var(--navy)}
.sec-head p{font-size:11px;color:var(--light);margin-top:2px}

/* jobs grid */
.jobs-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:16px}

/* job card */
.job-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  display:flex;flex-direction:column;overflow:hidden;
  transition:box-shadow .2s,border-color .2s,transform .2s;position:relative}
.job-card:hover{box-shadow:0 8px 28px rgba(0,0,0,.09);border-color:#d9e2ee;transform:translateY(-2px)}
.job-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;
  background:linear-gradient(90deg,var(--green),var(--cyan))}

/* NEW badge */
.new-badge{position:absolute;top:14px;right:14px;
  background:var(--green);color:#fff;font-size:8px;font-weight:800;
  padding:3px 8px;border-radius:100px;letter-spacing:.5px;text-transform:uppercase;
  box-shadow:0 2px 6px rgba(22,163,74,.3)}

/* company logo placeholder */
.company-logo{width:46px;height:46px;border-radius:11px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  font-family:'IBM Plex Sans',sans-serif;font-size:18px;font-weight:800;
  border:1px solid var(--border)}

.card-top{padding:20px 20px 0;display:flex;align-items:flex-start;gap:14px}
.card-top-info{flex:1;min-width:0}
.job-title{font-family:'IBM Plex Sans',sans-serif;font-size:15px;font-weight:700;
  color:var(--navy);line-height:1.3;margin-bottom:3px;
  display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.job-company{font-size:12px;font-weight:600;color:var(--muted);
  display:flex;align-items:center;gap:5px}
.job-company i{font-size:10px;color:var(--light)}

.card-body{padding:14px 20px;flex:1;display:flex;flex-direction:column;gap:10px}
.tag-row{display:flex;gap:6px;flex-wrap:wrap}
.tag{display:inline-flex;align-items:center;gap:4px;font-size:10px;font-weight:700;
  padding:3px 9px;border-radius:100px;text-transform:uppercase;letter-spacing:.4px}
.tag-location{background:var(--bg-soft);color:var(--muted);border:1px solid var(--border)}
.tag-type    {background:var(--cyan-bg); color:var(--cyan); border:1px solid rgba(8,145,178,.18)}
.tag-time    {background:var(--orange-bg);color:var(--orange);border:1px solid var(--orange-border)}

.job-desc{font-size:11.5px;color:var(--light);line-height:1.65;
  display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}

.card-footer{padding:14px 20px 18px;border-top:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between;gap:10px}
.salary-wrap{display:flex;flex-direction:column}
.salary-lbl{font-size:9px;font-weight:700;color:var(--light);text-transform:uppercase;
  letter-spacing:.5px;margin-bottom:2px}
.salary-val{font-family:'IBM Plex Sans',sans-serif;font-size:14px;font-weight:700;color:var(--navy)}
.btn-view{display:inline-flex;align-items:center;gap:6px;
  background:var(--green);color:#fff;padding:9px 18px;border-radius:8px;
  font-size:12px;font-weight:700;text-decoration:none;
  box-shadow:0 3px 10px rgba(22,163,74,.2);
  transition:background .15s,box-shadow .15s}
.btn-view:hover{background:var(--green-dark);box-shadow:0 4px 14px rgba(22,163,74,.3)}
.btn-view i{font-size:11px}

/* empty state */
.empty-state{grid-column:1/-1;background:var(--bg-card);border:1px dashed var(--border);
  border-radius:14px;padding:60px;text-align:center}
.empty-state i{font-size:42px;color:var(--border);display:block;margin-bottom:14px}
.empty-state h4{font-family:'IBM Plex Sans',sans-serif;font-size:16px;font-weight:700;
  color:var(--navy);margin-bottom:6px}
.empty-state p{font-size:13px;color:var(--light)}

/* bottom nav */
.bottom-nav{display:none;position:fixed;bottom:0;left:0;right:0;background:var(--bg-card);
  border-top:1px solid var(--border);padding-bottom:env(safe-area-inset-bottom,0px);
  z-index:60;box-shadow:0 -4px 20px rgba(0,0,0,.06)}
.bnav-inner{display:flex;height:var(--bnav-h)}
.bnav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;
  gap:4px;text-decoration:none;padding:8px 4px;font-size:9.5px;font-weight:600;
  color:var(--light);text-transform:uppercase;letter-spacing:.4px;
  transition:color .15s;position:relative;-webkit-tap-highlight-color:transparent}
.bnav-item i{font-size:18px;transition:transform .15s}
.bnav-item:active i{transform:scale(.88)}
.bnav-item.active{color:var(--orange)}
.bnav-item.active::before{content:'';position:absolute;top:0;left:20%;right:20%;
  height:2.5px;background:var(--orange);border-radius:0 0 4px 4px}
.bnav-badge{position:absolute;top:6px;right:calc(50% - 20px);background:var(--orange);
  color:#fff;font-size:8px;font-weight:800;min-width:15px;height:15px;
  border-radius:100px;padding:0 4px;display:flex;align-items:center;
  justify-content:center;border:2px solid var(--bg-card);line-height:1}

/* card entrance */
.job-card{animation:fadeup .35s ease both}
@keyframes fadeup{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}

/* responsive */
@media(max-width:960px){
  .mobile-header{display:flex}.sidebar{display:none}.topbar{display:none}
  .page-body{padding:16px 16px calc(var(--bnav-h) + env(safe-area-inset-bottom,0px) + 24px)}
  .stats-row{grid-template-columns:repeat(3,1fr);gap:8px}
  .stat-card{padding:14px 12px;gap:10px}
  .stat-icon{width:34px;height:34px;font-size:13px;border-radius:8px}
  .stat-val{font-size:20px}
  .bottom-nav{display:flex;flex-direction:column}
  .jobs-grid{grid-template-columns:1fr}
  .title-strip{flex-direction:column;align-items:flex-start}
}
@media(max-width:600px){
  .stats-row{grid-template-columns:repeat(3,1fr);gap:6px}
  .stat-lbl{font-size:9px}
  .stat-val{font-size:18px}
  .stat-icon{width:30px;height:30px;font-size:12px}
  .stat-card{gap:8px;padding:12px 10px}
}
</style>
</head>
<body>

<!-- MOBILE HEADER -->
<header class="mobile-header">
  <div style="display:flex;align-items:center;gap:10px;">
    <img src="../IN-LOGO.png" alt="Ionoxe" class="logo">
    <span style="font-family:'IBM Plex Sans',sans-serif;font-weight:800;color:#1a1f2e;">
      IONOXE <span style="color:#16a34a;">TECH</span>
    </span>
  </div>
  <div style="display:flex;align-items:center;gap:10px;">
    <a href="notifications.php" class="notif-btn">
      <i class="fa-regular fa-bell" style="font-size:18px;"></i>
      <?php if($notif_count>0):?><span class="notif-dot"></span><?php endif;?>
    </a>
    <img src="https://ui-avatars.com/api/?name=<?=urlencode($student['name'])?>&background=f97316&color=fff&size=64"
         style="width:32px;height:32px;border-radius:50%;border:2px solid var(--border);" alt="">
  </div>
</header>

<div class="app-layout">

<!-- SIDEBAR -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <img src="../IN-LOGO.png" alt="Ionoxe">
    <span style="font-family:'IBM Plex Sans',sans-serif;font-weight:800;color:#1a1f2e;">
      IONOXE <span style="color:#16a34a;">TECH</span>
    </span>
  </div>
  <div class="sidebar-student">
    <img src="https://ui-avatars.com/api/?name=<?=urlencode($student['name'])?>&background=f97316&color=fff&size=64"
         class="student-avatar" alt="">
    <div>
      <div class="student-name"><?=esc($student['name'])?></div>
      <div class="student-id">ID: <?=esc($student['student_id'])?></div>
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
    nav_link('internship.php',    'fa-solid fa-briefcase', 'Job Board',     $current_page);
    nav_link('notifications.php', 'fa-regular fa-bell',    'Notifications', $current_page, $notif_count);
    nav_link('profile.php',       'fa-regular fa-user',    'Profile',       $current_page);
    ?>
  </nav>
  <div class="sidebar-footer">
    <a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
  </div>
</aside>

<!-- MAIN -->
<main class="main-content">

  <div class="topbar">
    <span class="topbar-title">Job Board</span>
    <div class="topbar-right">
      <span class="topbar-time" id="live-time"></span>
      <a href="notifications.php" class="topbar-notif">
        <i class="fa-regular fa-bell" style="font-size:14px;"></i>
        <?php if($notif_count>0):?><span class="dot"></span><?php endif;?>
      </a>
    </div>
  </div>

  <div class="page-body">

    <!-- TITLE STRIP -->
    <div class="title-strip">
      <div>
        <h2>Career Opportunities 💼</h2>
        <p>Exclusive job openings hand-picked for Ionoxe students.</p>
      </div>
      <span class="strip-badge" style="background:var(--green-bg);color:var(--green);border:1px solid var(--green-border);">
        <i class="fa-solid fa-briefcase" style="font-size:10px;"></i>
        <?=$total_jobs?> Opening<?=$total_jobs!=1?'s':''?>
      </span>
    </div>

    <!-- STATS -->
    <?php
      $new_jobs = 0;
      foreach($jobs_all as $j) {
          if(strtotime($j['posted_date']) >= strtotime('-7 days')) $new_jobs++;
      }
      $types_count = count($job_types);
    ?>
    <div class="stats-row">
      <div class="stat-card">
        <div class="stat-icon si-green"><i class="fa-solid fa-briefcase"></i></div>
        <div><div class="stat-val"><?=$total_jobs?></div><div class="stat-lbl">Total Openings</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-orange"><i class="fa-solid fa-fire"></i></div>
        <div><div class="stat-val"><?=$new_jobs?></div><div class="stat-lbl">This Week</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-cyan"><i class="fa-solid fa-layer-group"></i></div>
        <div><div class="stat-val"><?=$types_count?></div><div class="stat-lbl">Categories</div></div>
      </div>
    </div>

    <!-- SEARCH + FILTER -->
    <form method="GET" class="search-bar">
      <div class="search-wrap">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" name="q" value="<?=esc($search)?>"
               class="search-input" placeholder="Search jobs, companies, locations…">
      </div>
      <?php if(!empty($job_types)): ?>
      <div class="filter-pills">
        <a href="internship.php<?=$search?'?q='.urlencode($search):''?>"
           class="filter-pill <?=$filter_type===''?'active':''?>">
          All
        </a>
        <?php foreach($job_types as $jt): ?>
        <a href="internship.php?<?=$search?'q='.urlencode($search).'&':''?>type=<?=urlencode($jt)?>"
           class="filter-pill <?=$filter_type===$jt?'active':''?>">
          <?=esc($jt)?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </form>

    <!-- JOBS GRID -->
    <section>
      <div class="sec-head">
        <div>
          <h3>
            <?php if($search||$filter_type): ?>
              Results
              <?php if($search): ?> for "<?=esc($search)?>"<?php endif; ?>
              <?php if($filter_type): ?> · <?=esc($filter_type)?><?php endif; ?>
            <?php else: ?>
              All Openings
            <?php endif; ?>
          </h3>
          <p><?=$total_jobs?> job<?=$total_jobs!=1?'s':''?> found</p>
        </div>
        <?php if($search||$filter_type): ?>
        <a href="internship.php" style="font-size:12px;font-weight:600;color:var(--orange);
           text-decoration:none;display:flex;align-items:center;gap:5px;">
          <i class="fa-solid fa-xmark" style="font-size:11px;"></i> Clear filters
        </a>
        <?php endif; ?>
      </div>

      <div class="jobs-grid">
        <?php if(empty($jobs_all)): ?>
        <div class="empty-state">
          <i class="fa-solid fa-magnifying-glass"></i>
          <h4><?=$search||$filter_type ? 'No results found' : 'No openings yet'?></h4>
          <p><?=$search||$filter_type
            ? 'Try a different search or remove filters.'
            : 'New opportunities will appear here when posted by your placement team.'?></p>
        </div>

        <?php else:
          foreach($jobs_all as $idx => $job):
            $logo_letter = strtoupper(mb_substr($job['company'] ?? 'C', 0, 1));
            $is_new = strtotime($job['posted_date']) >= strtotime('-3 days');
            // logo colour cycling
            $colours = [
              ['#fff7ed','#f97316'],['#f0fdf4','#16a34a'],
              ['#f0f9ff','#0891b2'],['#f5f3ff','#7c3aed'],
              ['#fef2f2','#dc2626'],['#fffbeb','#d97706'],
            ];
            [$cbg,$cfg] = $colours[$idx % count($colours)];
        ?>
        <div class="job-card" style="animation-delay:<?=$idx*60?>ms">

          <?php if($is_new): ?><div class="new-badge">New</div><?php endif; ?>

          <div class="card-top">
            <div class="company-logo" style="background:<?=$cbg?>;color:<?=$cfg?>;border-color:<?=$cbg?>;">
              <?=$logo_letter?>
            </div>
            <div class="card-top-info">
              <div class="job-title"><?=esc($job['title'])?></div>
              <div class="job-company">
                <i class="fa-solid fa-building"></i>
                <?=esc($job['company'] ?? '—')?>
              </div>
            </div>
          </div>

          <div class="card-body">
            <div class="tag-row">
              <?php if(!empty($job['location'])): ?>
              <span class="tag tag-location">
                <i class="fa-solid fa-location-dot" style="font-size:9px;"></i>
                <?=esc($job['location'])?>
              </span>
              <?php endif; ?>
              <?php if($has_type && !empty($job['type'])): ?>
              <span class="tag tag-type"><?=esc($job['type'])?></span>
              <?php endif; ?>
              <?php if(!empty($job['posted_date'])): ?>
              <span class="tag tag-time">
                <i class="fa-regular fa-clock" style="font-size:9px;"></i>
                <?=time_ago($job['posted_date'])?>
              </span>
              <?php endif; ?>
            </div>

            <?php if(!empty($job['description'])): ?>
            <div class="job-desc"><?=esc($job['description'])?></div>
            <?php endif; ?>
          </div>

          <div class="card-footer">
            <div class="salary-wrap">
              <span class="salary-lbl">Salary / Package</span>
              <span class="salary-val">
                <?=$has_salary && !empty($job['salary']) ? esc($job['salary']) : 'Not Disclosed'?>
              </span>
            </div>
            <a href="job_detail.php?id=<?=(int)$job['id']?>" class="btn-view">
              <i class="fa-solid fa-arrow-right"></i> Apply
            </a>
          </div>

        </div>
        <?php endforeach; endif; ?>
      </div>
    </section>

  </div><!-- /page-body -->
</main>
</div><!-- /app-layout -->

<!-- BOTTOM NAV -->
<?php
$bnav_map=['dashboard.php'=>0,'mycourses.php'=>1,'assignments.php'=>2,
           'quizzes.php'=>2,'internship.php'=>3,'jobs.php'=>3,'profile.php'=>4];
$active_tab=$bnav_map[$current_page]??-1;
?>
<nav class="bottom-nav">
  <div class="bnav-inner">
    <a href="dashboard.php"   class="bnav-item <?=$active_tab===0?'active':''?>"><i class="fa-solid fa-house"></i><span>Home</span></a>
    <a href="mycourses.php"   class="bnav-item <?=$active_tab===1?'active':''?>"><i class="fa-solid fa-book-open"></i><span>Courses</span></a>
    <a href="assignments.php" class="bnav-item <?=$active_tab===2?'active':''?>">
      <i class="fa-solid fa-file-lines"></i><span>Tasks</span>
      <?php if($assignments_pending>0):?><span class="bnav-badge"><?=$assignments_pending>9?'9+':$assignments_pending?></span><?php endif;?>
    </a>
    <a href="internship.php"  class="bnav-item <?=$active_tab===3?'active':''?>"><i class="fa-solid fa-briefcase"></i><span>Jobs</span></a>
    <a href="profile.php"     class="bnav-item <?=$active_tab===4?'active':''?>"><i class="fa-regular fa-user"></i><span>Profile</span></a>
  </div>
</nav>

<script>
function updateTime(){
  var el=document.getElementById('live-time');if(!el)return;
  var n=new Date();
  el.textContent=n.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit',hour12:true})
    +' · '+n.toLocaleDateString('en-IN',{weekday:'short',day:'numeric',month:'short'});
}
updateTime();setInterval(updateTime,60000);
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='visible')updateTime();});

// Live search — submit on typing (debounced)
var si=document.querySelector('.search-input');
if(si){
  var tid;
  si.addEventListener('input',function(){
    clearTimeout(tid);
    tid=setTimeout(function(){ si.closest('form').submit(); },400);
  });
}
</script>
</body>
</html>