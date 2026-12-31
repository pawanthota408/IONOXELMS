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

if (empty($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: internship.php");
    exit();
}
$job_id = intval($_GET['id']);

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

// ── JOB ───────────────────────────────────────────────────
$stmt = $conn->prepare("SELECT * FROM jobs WHERE id = ?");
$stmt->bind_param('i', $job_id);
$stmt->execute();
$job = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$job) { header("Location: internship.php"); exit(); }

// ── NOTIFICATIONS ─────────────────────────────────────────
$notif_count = 0;
$nr = $conn->query("SELECT COUNT(*) FROM notifications
    WHERE (recipient_type='all' OR (recipient_type='student' AND FIND_IN_SET($student_id,student_ids)))
    AND is_read=0");
if ($nr) $notif_count = (int)$nr->fetch_row()[0];

// ── PENDING ASSIGNMENTS ───────────────────────────────────
$assignments_pending = 0;
$at = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($at && $at->num_rows > 0) {
    $apr = $conn->query("SELECT COUNT(*) FROM assignments a
        JOIN enrollments e ON a.course_id=e.course_id
        WHERE e.student_id=$student_id AND a.due_date>NOW()");
    if ($apr) $assignments_pending = (int)$apr->fetch_row()[0];
}

// ── RELATED JOBS ──────────────────────────────────────────
$related = [];
$rr = $conn->query("SELECT id, title, company, location FROM jobs
    WHERE id != $job_id ORDER BY posted_date DESC LIMIT 3");
if ($rr) while ($r = $rr->fetch_assoc()) $related[] = $r;

$apply_url = !empty($job['url']) ? $job['url'] : "apply.php?job_id=$job_id";
$is_new    = strtotime($job['posted_date']) >= strtotime('-3 days');

// skills
$skills = [];
if (!empty($job['required_skill'])) {
    $skills = array_filter(array_map('trim', explode(',', $job['required_skill'])));
}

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
<title><?=esc($job['title'])?> | Ionoxe LMS</title>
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
  --amber:#d97706;--amber-bg:#fffbeb;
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
.back-btn{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;
  color:var(--muted);text-decoration:none;transition:color .15s}
.back-btn:hover{color:var(--navy)}
.back-btn i{font-size:12px}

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
.topbar-left{display:flex;align-items:center;gap:14px}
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
.page-body{padding:28px 32px 48px;max-width:1100px;width:100%;margin:0 auto;
  display:flex;flex-direction:column;gap:22px}

/* breadcrumb */
.breadcrumb{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--light)}
.breadcrumb a{color:var(--light);text-decoration:none;font-weight:500;transition:color .15s}
.breadcrumb a:hover{color:var(--orange)}
.breadcrumb i{font-size:10px}

/* two-col layout */
.detail-grid{display:grid;grid-template-columns:1fr 300px;gap:20px;align-items:start}

/* ── MAIN CARD ── */
.job-hero{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  overflow:hidden;position:relative}
.job-hero::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;
  background:linear-gradient(90deg,var(--green),var(--cyan))}

.hero-top{padding:28px 28px 22px}
.hero-row{display:flex;align-items:flex-start;gap:18px}
.company-logo{width:56px;height:56px;border-radius:13px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  font-family:'IBM Plex Sans',sans-serif;font-size:22px;font-weight:800;
  border:1px solid var(--border)}
.hero-info{flex:1;min-width:0}
.hero-title{font-family:'IBM Plex Sans',sans-serif;font-size:22px;font-weight:800;
  color:var(--navy);line-height:1.25;margin-bottom:6px}
.hero-company{font-size:14px;font-weight:600;color:var(--muted);
  display:flex;align-items:center;gap:6px;margin-bottom:4px}
.hero-company i{font-size:12px;color:var(--light)}
.hero-meta{font-size:11px;color:var(--light);display:flex;align-items:center;gap:8px}
.hero-meta span{display:flex;align-items:center;gap:4px}
.hero-meta i{font-size:10px}

/* new badge */
.new-badge-hero{display:inline-flex;align-items:center;gap:5px;
  background:var(--green-bg);color:var(--green);border:1px solid var(--green-border);
  border-radius:100px;padding:4px 10px;font-size:10px;font-weight:700;
  text-transform:uppercase;letter-spacing:.5px}

/* tags */
.tag-row{display:flex;gap:8px;flex-wrap:wrap;padding:0 28px 22px}
.tag{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;
  border-radius:8px;font-size:11px;font-weight:700;border:1px solid;
  text-transform:uppercase;letter-spacing:.4px}
.tag-type    {background:var(--cyan-bg);color:var(--cyan);border-color:rgba(8,145,178,.2)}
.tag-loc     {background:var(--bg-soft);color:var(--muted);border-color:var(--border)}
.tag-salary  {background:var(--green-bg);color:var(--green);border-color:var(--green-border)}
.tag-exp     {background:var(--orange-bg);color:var(--orange);border-color:var(--orange-border)}

/* apply strip */
.apply-strip{padding:18px 28px;border-top:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between;gap:14px;
  background:var(--bg-soft);flex-wrap:wrap}
.apply-strip-text{font-size:13px;color:var(--muted)}
.apply-strip-text strong{color:var(--navy);font-weight:700}
.apply-btns{display:flex;gap:10px;flex-shrink:0}
.btn-apply{display:inline-flex;align-items:center;gap:7px;
  background:var(--green);color:#fff;padding:11px 24px;border-radius:9px;
  font-size:13px;font-weight:700;text-decoration:none;
  box-shadow:0 4px 14px rgba(22,163,74,.25);
  transition:background .15s,box-shadow .15s}
.btn-apply:hover{background:var(--green-dark);box-shadow:0 5px 18px rgba(22,163,74,.35)}
.btn-apply i{font-size:12px}
.btn-share{display:inline-flex;align-items:center;gap:6px;
  background:var(--bg-card);color:var(--muted);padding:11px 16px;border-radius:9px;
  font-size:13px;font-weight:600;border:1.5px solid var(--border);
  cursor:pointer;transition:background .15s,color .15s,border-color .15s}
.btn-share:hover{background:var(--bg-soft);color:var(--navy);border-color:#d0d9e8}

/* description */
.desc-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  padding:26px 28px;margin-top:0}
.section-title{font-family:'IBM Plex Sans',sans-serif;font-size:15px;font-weight:700;
  color:var(--navy);margin-bottom:16px;display:flex;align-items:center;gap:8px}
.section-title i{font-size:14px;color:var(--orange)}
.job-description{font-size:13px;color:var(--muted);line-height:1.85;
  white-space:pre-wrap;word-break:break-word}
.job-description p{margin-bottom:10px}

/* ── SIDEBAR CARDS ── */
.side-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  padding:20px;display:flex;flex-direction:column;gap:14px}

/* info rows */
.info-row{display:flex;flex-direction:column;gap:4px;padding-bottom:12px;
  border-bottom:1px solid var(--border)}
.info-row:last-child{border-bottom:none;padding-bottom:0}
.info-row-label{font-size:9.5px;font-weight:700;color:var(--light);
  text-transform:uppercase;letter-spacing:.6px}
.info-row-value{font-size:13px;font-weight:600;color:var(--navy);
  display:flex;align-items:center;gap:6px}
.info-row-value i{font-size:12px;color:var(--light)}

/* skills */
.skills-wrap{display:flex;flex-wrap:wrap;gap:6px}
.skill-tag{display:inline-flex;align-items:center;padding:5px 11px;
  border-radius:7px;font-size:11px;font-weight:700;
  background:var(--purple-bg);color:var(--purple);border:1px solid var(--purple-border)}

/* safety tip */
.safety-card{background:var(--amber-bg);border:1px solid rgba(217,119,6,.2);border-radius:12px;
  padding:14px 16px;display:flex;gap:10px}
.safety-card i{font-size:15px;color:var(--amber);flex-shrink:0;margin-top:1px}
.safety-title{font-size:11px;font-weight:700;color:#92400e;margin-bottom:3px}
.safety-text{font-size:11px;color:#92400e;opacity:.8;line-height:1.55}

/* related */
.related-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  padding:18px 20px}
.related-item{display:flex;align-items:center;gap:12px;padding:10px 0;
  border-bottom:1px solid var(--border);text-decoration:none;
  transition:background .15s;border-radius:8px}
.related-item:last-child{border-bottom:none;padding-bottom:0}
.related-item:hover .related-title{color:var(--green)}
.related-logo{width:34px;height:34px;border-radius:8px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  font-family:'IBM Plex Sans',sans-serif;font-size:13px;font-weight:800;
  background:var(--bg-soft);border:1px solid var(--border);color:var(--muted)}
.related-title{font-size:12px;font-weight:700;color:var(--navy);line-height:1.3;
  transition:color .15s}
.related-co{font-size:11px;color:var(--light);margin-top:1px}

/* mobile apply bar */
.mobile-apply-bar{display:none;position:fixed;bottom:0;left:0;right:0;
  background:var(--bg-card);border-top:1px solid var(--border);
  padding:12px 16px;padding-bottom:calc(12px + env(safe-area-inset-bottom,0px));
  z-index:60;box-shadow:0 -4px 20px rgba(0,0,0,.06)}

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

/* responsive */
@media(max-width:960px){
  .mobile-header{display:flex}.sidebar{display:none}.topbar{display:none}
  .page-body{padding:16px 16px calc(var(--bnav-h) + env(safe-area-inset-bottom,0px) + 72px)}
  .detail-grid{grid-template-columns:1fr}
  .bottom-nav{display:none}
  .mobile-apply-bar{display:block}
  /* reorder: description before sidebar on mobile */
  .side-col{order:2}
  .main-col{order:1}
}
@media(min-width:961px){
  .mobile-apply-bar{display:none}
  .bottom-nav{display:none}
}
</style>
</head>
<body>

<!-- MOBILE HEADER -->
<header class="mobile-header">
  <div style="display:flex;align-items:center;gap:10px;">
    <a href="internship.php" class="back-btn">
      <i class="fa-solid fa-arrow-left"></i> Jobs
    </a>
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
    <div class="topbar-left">
      <a href="internship.php" class="back-btn">
        <i class="fa-solid fa-arrow-left"></i> Job Board
      </a>
      <span style="color:var(--border);">|</span>
      <span class="topbar-title" style="font-size:15px;">Job Detail</span>
    </div>
    <div class="topbar-right">
      <span class="topbar-time" id="live-time"></span>
      <a href="notifications.php" class="topbar-notif">
        <i class="fa-regular fa-bell" style="font-size:14px;"></i>
        <?php if($notif_count>0):?><span class="dot"></span><?php endif;?>
      </a>
    </div>
  </div>

  <div class="page-body">

    <!-- BREADCRUMB -->
    <div class="breadcrumb">
      <a href="dashboard.php">Dashboard</a>
      <i class="fa-solid fa-chevron-right"></i>
      <a href="internship.php">Job Board</a>
      <i class="fa-solid fa-chevron-right"></i>
      <span style="color:var(--muted);font-weight:600;"><?=esc(mb_strimwidth($job['title'],0,40,'…'))?></span>
    </div>

    <!-- DETAIL GRID -->
    <div class="detail-grid">

      <!-- LEFT / MAIN -->
      <div class="main-col" style="display:flex;flex-direction:column;gap:16px;">

        <!-- HERO CARD -->
        <div class="job-hero">

          <div class="hero-top">
            <div class="hero-row">
              <?php
                $letter = strtoupper(mb_substr($job['company'] ?? 'C', 0, 1));
                $colours = [['#fff7ed','#f97316'],['#f0fdf4','#16a34a'],
                            ['#f0f9ff','#0891b2'],['#f5f3ff','#7c3aed']];
                [$cbg,$cfg] = $colours[$job_id % count($colours)];
              ?>
              <div class="company-logo" style="background:<?=$cbg?>;color:<?=$cfg?>;border-color:<?=$cbg?>;">
                <?=$letter?>
              </div>
              <div class="hero-info">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                  <h1 class="hero-title" style="margin-bottom:0;"><?=esc($job['title'])?></h1>
                  <?php if($is_new): ?>
                  <span class="new-badge-hero">
                    <i class="fa-solid fa-bolt" style="font-size:9px;"></i> New
                  </span>
                  <?php endif; ?>
                </div>
                <div class="hero-company">
                  <i class="fa-solid fa-building"></i>
                  <?=esc($job['company'] ?? '—')?>
                </div>
                <div class="hero-meta">
                  <?php if(!empty($job['location'])): ?>
                  <span><i class="fa-solid fa-location-dot"></i> <?=esc($job['location'])?></span>
                  <?php endif; ?>
                  <?php if(!empty($job['posted_date'])): ?>
                  <span><i class="fa-regular fa-clock"></i> <?=time_ago($job['posted_date'])?></span>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <!-- TAGS -->
          <div class="tag-row">
            <?php if(!empty($job['type'])): ?>
            <span class="tag tag-type"><i class="fa-solid fa-briefcase" style="font-size:9px;"></i> <?=esc($job['type'])?></span>
            <?php endif; ?>
            <?php if(!empty($job['location'])): ?>
            <span class="tag tag-loc"><i class="fa-solid fa-map-pin" style="font-size:9px;"></i> <?=esc($job['location'])?></span>
            <?php endif; ?>
            <?php if(!empty($job['salary'])): ?>
            <span class="tag tag-salary"><i class="fa-solid fa-indian-rupee-sign" style="font-size:9px;"></i> <?=esc($job['salary'])?></span>
            <?php else: ?>
            <span class="tag tag-loc">Salary: Not Disclosed</span>
            <?php endif; ?>
            <span class="tag tag-exp"><i class="fa-solid fa-graduation-cap" style="font-size:9px;"></i> Fresher</span>
          </div>

          <!-- APPLY STRIP -->
          <div class="apply-strip">
            <div class="apply-strip-text">
              Ready to apply? <strong>Click the button to proceed.</strong>
            </div>
            <div class="apply-btns">
              <button class="btn-share" onclick="shareJob()">
                <i class="fa-solid fa-share-nodes"></i> Share
              </button>
              <a href="<?=esc($apply_url)?>" target="_blank" rel="noopener noreferrer" class="btn-apply">
                <i class="fa-solid fa-paper-plane"></i> Apply Now
              </a>
            </div>
          </div>
        </div>

        <!-- DESCRIPTION -->
        <div class="desc-card">
          <div class="section-title">
            <i class="fa-solid fa-align-left"></i>
            About this Role
          </div>
          <div class="job-description">
            <?php
              $desc = $job['description'] ?? 'No description provided.';
              // Convert simple newlines to readable format
              echo nl2br(esc($desc));
            ?>
          </div>
        </div>

      </div><!-- /main-col -->

      <!-- RIGHT / SIDEBAR -->
      <div class="side-col" style="display:flex;flex-direction:column;gap:16px;">

        <!-- JOB OVERVIEW -->
        <div class="side-card">
          <div class="section-title" style="margin-bottom:4px;">
            <i class="fa-solid fa-circle-info"></i>
            Job Overview
          </div>

          <?php
          $overview = [
            ['fa-solid fa-briefcase',          'Job Type',    $job['type']        ?? 'Full Time'],
            ['fa-solid fa-location-dot',        'Location',    $job['location']    ?? '—'],
            ['fa-solid fa-indian-rupee-sign',   'Salary',      $job['salary']      ?? 'Not Disclosed'],
            ['fa-regular fa-calendar-plus',     'Posted',      !empty($job['posted_date']) ? date('d M Y', strtotime($job['posted_date'])) : '—'],
          ];
          if (!empty($job['deadline'])): ?>
          <?php $overview[] = ['fa-regular fa-calendar-xmark','Deadline', date('d M Y', strtotime($job['deadline']))]; endif; ?>

          <?php foreach($overview as $row): ?>
          <div class="info-row">
            <span class="info-row-label"><?=$row[1]?></span>
            <span class="info-row-value">
              <i class="<?=$row[0]?>"></i>
              <?=esc($row[2])?>
            </span>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- SKILLS -->
        <?php if(!empty($skills)): ?>
        <div class="side-card">
          <div class="section-title" style="margin-bottom:4px;">
            <i class="fa-solid fa-wand-magic-sparkles"></i>
            Required Skills
          </div>
          <div class="skills-wrap">
            <?php foreach($skills as $sk): ?>
            <span class="skill-tag"><?=esc($sk)?></span>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <!-- SAFETY TIP -->
        <div class="safety-card">
          <i class="fa-solid fa-shield-halved"></i>
          <div>
            <div class="safety-title">Safety Reminder</div>
            <p class="safety-text">Ionoxe never charges students for job applications. If anyone asks for payment, report it immediately.</p>
          </div>
        </div>

        <!-- RELATED JOBS -->
        <?php if(!empty($related)): ?>
        <div class="related-card">
          <div class="section-title" style="margin-bottom:10px;">
            <i class="fa-solid fa-layer-group"></i>
            More Opportunities
          </div>
          <?php foreach($related as $ri => $rj):
            $rl = strtoupper(mb_substr($rj['company'] ?? 'C', 0, 1));
          ?>
          <a href="job_detail.php?id=<?=(int)$rj['id']?>" class="related-item">
            <div class="related-logo"><?=$rl?></div>
            <div>
              <div class="related-title"><?=esc(mb_strimwidth($rj['title'],0,40,'…'))?></div>
              <div class="related-co"><?=esc($rj['company'])?> · <?=esc($rj['location']??'—')?></div>
            </div>
            <i class="fa-solid fa-arrow-right" style="font-size:11px;color:var(--light);margin-left:auto;"></i>
          </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

      </div><!-- /side-col -->
    </div><!-- /detail-grid -->

  </div><!-- /page-body -->
</main>
</div><!-- /app-layout -->

<!-- MOBILE APPLY BAR -->
<div class="mobile-apply-bar">
  <a href="<?=esc($apply_url)?>" target="_blank" rel="noopener noreferrer"
     style="display:flex;align-items:center;justify-content:center;gap:8px;
            background:var(--green);color:#fff;padding:14px;border-radius:10px;
            font-size:14px;font-weight:700;text-decoration:none;
            box-shadow:0 4px 14px rgba(22,163,74,.3);">
    <i class="fa-solid fa-paper-plane"></i> Apply Now
  </a>
</div>

<!-- BOTTOM NAV (desktop only pages that need it) -->

<script>
function updateTime(){
  var el=document.getElementById('live-time');if(!el)return;
  var n=new Date();
  el.textContent=n.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit',hour12:true})
    +' · '+n.toLocaleDateString('en-IN',{weekday:'short',day:'numeric',month:'short'});
}
updateTime();setInterval(updateTime,60000);
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='visible')updateTime();});

function shareJob(){
  var url = window.location.href;
  if(navigator.share){
    navigator.share({title:'<?=esc(addslashes($job['title']))?> at <?=esc(addslashes($job['company'] ?? ''))?>',url:url});
  } else {
    navigator.clipboard.writeText(url).then(function(){
      var b=document.querySelector('.btn-share');
      b.innerHTML='<i class="fa-solid fa-check"></i> Copied!';
      b.style.color='var(--green)';
      setTimeout(function(){b.innerHTML='<i class="fa-solid fa-share-nodes"></i> Share';b.style.color='';},2000);
    });
  }
}
</script>
</body>
</html>