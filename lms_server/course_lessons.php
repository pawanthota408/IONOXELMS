<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

define('ACCESS', true);
session_start();
require_once "config.php";
require_once __DIR__ . '/includes/meet.php';

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}

$student_id = intval($_SESSION['student_id']);
$course_id  = isset($_GET['course_id']) ? intval($_GET['course_id']) : 0;
if ($course_id === 0) { header("Location: mycourses.php"); exit(); }

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

$student_res = $conn->query("SELECT id, student_id, name, batch_id FROM students WHERE id = $student_id LIMIT 1");
if (!$student_res || $student_res->num_rows === 0) die("Student not found.");
$student  = $student_res->fetch_assoc();
$batch_id = (int)($student['batch_id'] ?? 0);

$stmt = $conn->prepare("SELECT id, title, description, thumbnail FROM courses WHERE id = ?");
$stmt->bind_param('i', $course_id);
$stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$course) { header("Location: mycourses.php"); exit(); }

$live_class        = null;
$class_status      = 'none';
$seconds_remaining = 0;

if ($batch_id) {
    $stmt_s = $conn->prepare("SELECT * FROM training_schedules WHERE batch_id = ? AND course_id = ? ORDER BY start_date ASC, start_time ASC");
    $stmt_s->bind_param('ii', $batch_id, $course_id);
    $stmt_s->execute();
    $all_schedules = $stmt_s->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_s->close();
    $now_ts = time();
    foreach ($all_schedules as $sched) {
        $start_ts = strtotime($sched['start_date'] . ' ' . $sched['start_time']);
        $end_ts   = (!empty($sched['end_time']) && $sched['end_time'] !== '00:00:00')
            ? strtotime($sched['start_date'] . ' ' . $sched['end_time'])
            : ($start_ts + 3600);
        if (empty($sched['end_time']) || $sched['end_time'] === '00:00:00') {
            $sched['end_time'] = date('H:i:s', $end_ts);
        }
        if ($now_ts >= $start_ts && $now_ts <= $end_ts) {
            $live_class = $sched; $class_status = 'live'; break;
        }
        if ($start_ts > $now_ts) {
            $live_class = $sched; $class_status = 'upcoming';
            $seconds_remaining = $start_ts - $now_ts; break;
        }
    }
}

$lessons = [];
if ($batch_id) {
    $stmt_l = $conn->prepare("SELECT id, title, video_url, description FROM lessons WHERE course_id = ? AND (batch_id = ? OR batch_id IS NULL) ORDER BY id ASC");
    $stmt_l->bind_param('ii', $course_id, $batch_id);
} else {
    $stmt_l = $conn->prepare("SELECT id, title, video_url, description FROM lessons WHERE course_id = ? ORDER BY id ASC");
    $stmt_l->bind_param('i', $course_id);
}
$stmt_l->execute();
$res_l = $stmt_l->get_result();
while ($row = $res_l->fetch_assoc()) { $lessons[] = $row; }
$stmt_l->close();

$assignments_pending = 0;
$at = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($at && $at->num_rows > 0) {
    $ar = $conn->query("SELECT COUNT(*) FROM assignments a JOIN enrollments e ON a.course_id = e.course_id WHERE e.student_id = $student_id AND a.due_date > NOW()");
    $assignments_pending = $ar ? (int)$ar->fetch_row()[0] : 0;
}

$nr = $conn->query("SELECT COUNT(*) FROM notifications WHERE (recipient_type='all' OR (recipient_type='student' AND FIND_IN_SET($student_id,student_ids))) AND is_read=0");
$notif_count = $nr ? (int)$nr->fetch_row()[0] : 0;

$current_page = basename($_SERVER['PHP_SELF']);
$bnav_map = [
    'dashboard.php' => 0, 'mycourses.php' => 1, 'course_lessons.php' => 1,
    'assignments.php' => 2, 'quizzes.php' => 2,
    'internship.php' => 3, 'job_detail.php' => 3,
    'profile.php' => 4, 'notifications.php' => 4,
];
$active_tab = $bnav_map[$current_page] ?? -1;

function nav_link($href, $icon, $label, $current, $badge = 0) {
    $active = (basename($href) === $current) ? ' active' : '';
    echo '<a href="' . $href . '" class="nav-link' . $active . '">';
    echo '<span class="nav-link-icon"><i class="' . $icon . '"></i></span>';
    echo '<span class="nav-link-label">' . $label . '</span>';
    if ($badge > 0) echo '<span class="nav-badge">' . (int)$badge . '</span>';
    echo '</a>';
}

$total_lessons = count($lessons);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title><?= esc($course['title']) ?> | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --primary:#4f46e5;--primary-dark:#3730a3;--primary-light:#6366f1;
  --primary-glow:rgba(79,70,229,0.18);--primary-soft:#eef2ff;
  --accent:#06b6d4;--accent-soft:#ecfeff;
  --success:#10b981;--success-soft:#d1fae5;
  --warning:#f59e0b;--warning-soft:#fef3c7;
  --danger:#ef4444;--live-red:#dc2626;
  --navy:#0f172a;--slate:#1e293b;--body:#334155;
  --muted:#64748b;--light:#94a3b8;
  --border:#e2e8f0;--border-soft:#f1f5f9;
  --bg-page:#f8faff;--bg-card:#ffffff;--bg-soft:#f1f5f9;
  --sidebar-bg:#0f172a;--sidebar-w:256px;--bnav-h:68px;
  --r-sm:8px;--r-md:12px;--r-lg:16px;--r-xl:20px;
  --shadow-sm:0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.04);
  --shadow-md:0 4px 16px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04);
  --shadow-lg:0 10px 40px rgba(0,0,0,.12),0 4px 12px rgba(0,0,0,.06);
  --shadow-vid:0 20px 60px rgba(15,23,42,.4);
}
html,body{height:100%}
body{
  font-family:'Plus Jakarta Sans',sans-serif;
  background:var(--bg-page);color:var(--body);
  display:flex;flex-direction:column;
  -webkit-tap-highlight-color:transparent;line-height:1.5;
}

/* ── MOBILE HEADER ── */
.mobile-header{
  display:none;background:var(--sidebar-bg);
  height:56px;padding:0 16px;
  align-items:center;justify-content:space-between;
  position:sticky;top:0;z-index:100;flex-shrink:0;
}
.mobile-header-left{display:flex;align-items:center;gap:10px;}
.mobile-back{
  width:34px;height:34px;border-radius:var(--r-sm);
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.1);color:#fff;text-decoration:none;transition:background .2s;
}
.mobile-back:hover{background:rgba(255,255,255,.2);}
.mobile-course-title{
  font-family:'Nunito',sans-serif;font-size:14px;font-weight:800;color:#fff;
  max-width:170px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
}
.mobile-actions{display:flex;align-items:center;gap:8px;}
.mobile-notif-btn{
  position:relative;width:34px;height:34px;border-radius:var(--r-sm);
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.1);color:#fff;text-decoration:none;
}
.mobile-notif-dot{
  position:absolute;top:6px;right:6px;width:8px;height:8px;
  background:#f59e0b;border-radius:50%;border:2px solid var(--sidebar-bg);
}
.mobile-avatar{width:34px;height:34px;border-radius:50%;border:2px solid rgba(255,255,255,.2);object-fit:cover;}

/* ── LAYOUT ── */
.app-layout{display:flex;flex:1;overflow:hidden;}

/* ── SIDEBAR ── */
.sidebar{
  width:var(--sidebar-w);background:var(--sidebar-bg);
  display:flex;flex-direction:column;flex-shrink:0;overflow-y:auto;position:relative;
}
.sidebar::after{
  content:'';position:absolute;top:0;right:0;width:1px;height:100%;
  background:linear-gradient(to bottom,transparent,rgba(99,102,241,.3) 30%,rgba(99,102,241,.3) 70%,transparent);
}
.sidebar-brand{
  padding:22px 20px 18px;border-bottom:1px solid rgba(255,255,255,.06);
  display:flex;align-items:center;gap:10px;
}
.brand-logo-wrap{
  width:36px;height:36px;border-radius:10px;
  background:linear-gradient(135deg,var(--primary),var(--accent));
  display:flex;align-items:center;justify-content:center;
  font-family:'Nunito',sans-serif;font-weight:900;color:#fff;font-size:18px;
}
.brand-name{font-family:'Nunito',sans-serif;font-weight:900;font-size:18px;color:#fff;letter-spacing:-.3px;}
.brand-name span{color:var(--accent);}
.sidebar-student{
  margin:14px 14px;background:rgba(255,255,255,.05);
  border:1px solid rgba(255,255,255,.08);border-radius:var(--r-md);
  padding:12px;display:flex;align-items:center;gap:10px;
}
.student-avatar{width:38px;height:38px;border-radius:50%;object-fit:cover;border:2px solid rgba(99,102,241,.5);flex-shrink:0;}
.student-name{font-size:12.5px;font-weight:700;color:#f1f5f9;line-height:1.2;}
.student-id{font-size:10px;color:var(--light);margin-top:2px;}
.sidebar-nav{flex:1;padding:8px 12px;}
.nav-section-label{
  font-size:9px;font-weight:800;color:rgba(148,163,184,.6);
  text-transform:uppercase;letter-spacing:1.2px;padding:0 10px;margin:16px 0 6px;
}
.nav-link{
  display:flex;align-items:center;gap:10px;padding:10px;border-radius:var(--r-sm);
  font-size:13px;font-weight:600;color:rgba(148,163,184,.85);
  text-decoration:none;transition:all .2s;margin-bottom:2px;position:relative;
}
.nav-link-icon{
  width:32px;height:32px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.05);flex-shrink:0;transition:all .2s;font-size:13px;
}
.nav-link-label{flex:1;}
.nav-link:hover{color:#fff;background:rgba(255,255,255,.06);}
.nav-link:hover .nav-link-icon{background:rgba(255,255,255,.1);}
.nav-link.active{color:#fff;background:rgba(99,102,241,.15);}
.nav-link.active .nav-link-icon{
  background:linear-gradient(135deg,var(--primary),var(--primary-light));
  box-shadow:0 4px 12px rgba(79,70,229,.4);color:#fff;
}
.nav-link.active::before{
  content:'';position:absolute;left:0;top:50%;transform:translateY(-50%);
  width:3px;height:60%;background:var(--primary-light);border-radius:0 4px 4px 0;
}
.nav-badge{
  background:var(--warning);color:#fff;font-size:9px;font-weight:800;
  padding:2px 6px;border-radius:100px;min-width:18px;text-align:center;
}
.sidebar-footer{padding:14px 12px;border-top:1px solid rgba(255,255,255,.06);}
.sidebar-footer a{
  display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:var(--r-sm);
  font-size:13px;font-weight:600;color:rgba(148,163,184,.7);
  text-decoration:none;transition:all .2s;
}
.sidebar-footer a .nav-link-icon{background:rgba(239,68,68,.1);color:#ef4444;}
.sidebar-footer a:hover{color:#ef4444;background:rgba(239,68,68,.08);}

/* ── MAIN ── */
.main-content{flex:1;overflow-y:auto;overflow-x:hidden;display:flex;flex-direction:column;}

/* ── TOPBAR ── */
.topbar{
  background:#fff;border-bottom:1px solid var(--border);
  height:60px;padding:0 28px;
  display:flex;align-items:center;justify-content:space-between;
  flex-shrink:0;position:sticky;top:0;z-index:40;
}
.topbar-left{display:flex;align-items:center;gap:12px;}
.topbar-back{
  display:flex;align-items:center;justify-content:center;
  width:34px;height:34px;border-radius:var(--r-sm);
  background:var(--bg-soft);border:1px solid var(--border);
  color:var(--muted);text-decoration:none;font-size:13px;transition:all .2s;
}
.topbar-back:hover{background:var(--primary-soft);color:var(--primary);border-color:rgba(99,102,241,.3);}
.topbar-breadcrumb{display:flex;align-items:center;gap:6px;}
.topbar-breadcrumb .crumb{font-size:12px;color:var(--muted);text-decoration:none;}
.topbar-breadcrumb .crumb:hover{color:var(--primary);}
.topbar-breadcrumb .sep{font-size:12px;color:var(--light);}
.topbar-breadcrumb .current{font-size:14px;font-weight:700;color:var(--navy);}
.topbar-right{display:flex;align-items:center;gap:10px;}
.topbar-btn{
  position:relative;background:var(--bg-soft);border:1px solid var(--border);
  border-radius:var(--r-sm);width:36px;height:36px;
  display:flex;align-items:center;justify-content:center;
  color:var(--muted);text-decoration:none;transition:all .2s;
}
.topbar-btn:hover{background:var(--primary-soft);border-color:rgba(99,102,241,.3);color:var(--primary);}
.topbar-btn .dot{
  position:absolute;top:6px;right:6px;width:7px;height:7px;
  background:var(--warning);border-radius:50%;border:2px solid #fff;
}
.topbar-progress-wrap{display:flex;align-items:center;gap:10px;}
.progress-text{font-size:12px;font-weight:600;color:var(--muted);}
.progress-text span{color:var(--primary);font-weight:800;}
.topbar-progress-bar{width:100px;height:6px;background:var(--bg-soft);border-radius:100px;overflow:hidden;}
.topbar-progress-fill{height:100%;border-radius:100px;background:linear-gradient(90deg,var(--primary),var(--accent));transition:width .4s ease;}

/* ── PAGE BODY ── */
.page-body{
  padding:22px 28px 48px;max-width:1380px;width:100%;margin:0 auto;
  display:flex;flex-direction:column;gap:18px;flex:1;
}

/* ── LIVE/UPCOMING BANNER ── */
.class-banner{
  border-radius:var(--r-lg);padding:14px 20px;
  display:flex;align-items:center;justify-content:space-between;gap:14px;
  flex-wrap:wrap;position:relative;overflow:hidden;
}
.class-banner.live{background:linear-gradient(135deg,#065f46,#047857);box-shadow:0 4px 20px rgba(5,150,105,.3);}
.class-banner.upcoming{background:linear-gradient(135deg,#312e81,#4338ca);box-shadow:0 4px 20px rgba(67,56,202,.3);}
.banner-left{display:flex;align-items:center;gap:14px;}
.banner-icon-wrap{
  width:44px;height:44px;border-radius:var(--r-md);
  background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;flex-shrink:0;
}
.banner-icon-wrap i{font-size:18px;color:#fff;}
.banner-label{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.8px;color:rgba(255,255,255,.7);margin-bottom:3px;}
.banner-title{font-size:15px;font-weight:800;color:#fff;font-family:'Nunito',sans-serif;}
.banner-meta{font-size:11px;color:rgba(255,255,255,.65);margin-top:2px;}
.live-pulse{display:inline-flex;align-items:center;gap:5px;background:rgba(255,255,255,.15);border-radius:100px;padding:3px 8px;margin-bottom:4px;}
.live-dot{width:7px;height:7px;background:#4ade80;border-radius:50%;animation:live-blink 1.5s ease infinite;}
@keyframes live-blink{0%,100%{opacity:1}50%{opacity:.3}}
.live-text{font-size:10px;font-weight:800;color:#4ade80;letter-spacing:.5px;}
.countdown-wrap{
  font-family:'Nunito',sans-serif;font-size:26px;font-weight:900;
  color:#fff;letter-spacing:2px;white-space:nowrap;text-shadow:0 2px 8px rgba(0,0,0,.2);
}
.btn-join{
  display:inline-flex;align-items:center;gap:8px;padding:10px 22px;
  border-radius:var(--r-sm);font-size:13px;font-weight:800;text-decoration:none;
  background:#fff;color:var(--primary);transition:all .2s;white-space:nowrap;
  box-shadow:0 4px 14px rgba(0,0,0,.15);
}
.btn-join:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(0,0,0,.2);}
.btn-join i{font-size:12px;}

/* ── CONTENT GRID ── */
.content-grid{display:grid;grid-template-columns:1fr 340px;gap:18px;align-items:start;}

/* ── VIDEO PLAYER CARD ── */
.player-card{border-radius:var(--r-xl);background:var(--navy);overflow:hidden;box-shadow:var(--shadow-vid);position:relative;}
.player-ratio{position:relative;width:100%;padding-top:56.25%;}
.player-ratio>*{position:absolute;inset:0;width:100%;height:100%;}
iframe,video{border:none;display:block;}

/* Placeholder */
.player-placeholder{
  position:absolute;inset:0;
  display:flex;flex-direction:column;align-items:center;justify-content:center;
  background:linear-gradient(135deg,#0f172a 0%,#1e1b4b 100%);cursor:pointer;overflow:hidden;
}
.placeholder-grid{
  position:absolute;inset:0;
  background-image:linear-gradient(rgba(99,102,241,.05) 1px,transparent 1px),
                   linear-gradient(90deg,rgba(99,102,241,.05) 1px,transparent 1px);
  background-size:40px 40px;
}
.placeholder-glow{
  position:absolute;width:300px;height:300px;border-radius:50%;
  background:radial-gradient(circle,rgba(79,70,229,.25) 0%,transparent 70%);
  top:50%;left:50%;transform:translate(-50%,-50%);
}
.play-btn-wrap{position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;gap:18px;}
.play-btn{
  width:72px;height:72px;border-radius:50%;
  background:linear-gradient(135deg,var(--primary),var(--accent));
  display:flex;align-items:center;justify-content:center;
  box-shadow:0 8px 30px rgba(79,70,229,.5),0 0 0 12px rgba(79,70,229,.12);transition:all .3s;
}
.player-placeholder:hover .play-btn{transform:scale(1.1);box-shadow:0 12px 40px rgba(79,70,229,.6),0 0 0 16px rgba(79,70,229,.15);}
.play-btn i{font-size:26px;color:#fff;margin-left:4px;}
.placeholder-text{font-family:'Nunito',sans-serif;font-size:15px;font-weight:800;color:rgba(255,255,255,.6);letter-spacing:.3px;}
.placeholder-sub{font-size:12px;font-weight:500;color:rgba(255,255,255,.35);margin-top:4px;}

/* ── LESSON INFO CARD ── */
.info-card{
  background:#fff;border:1px solid var(--border);border-radius:var(--r-lg);
  padding:20px 24px;box-shadow:var(--shadow-sm);
  animation:fadeUp .3s ease;margin-top:14px;
}
@keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
.info-card-top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:14px;}
.lesson-chip{
  display:inline-flex;align-items:center;gap:5px;background:var(--primary-soft);color:var(--primary);
  border-radius:100px;padding:3px 10px;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px;
}
.lesson-chip i{font-size:9px;}
.info-card-title{font-family:'Nunito',sans-serif;font-size:19px;font-weight:900;color:var(--navy);line-height:1.3;}
.info-actions{display:flex;align-items:center;gap:8px;flex-shrink:0;}
.action-btn{
  display:flex;align-items:center;gap:5px;padding:7px 12px;border-radius:var(--r-sm);
  font-size:12px;font-weight:700;text-decoration:none;cursor:pointer;
  border:1px solid var(--border);background:var(--bg-soft);color:var(--muted);transition:all .2s;
}
.action-btn:hover{background:var(--primary-soft);color:var(--primary);border-color:rgba(99,102,241,.3);}
.action-btn i{font-size:11px;}
.info-divider{height:1px;background:var(--border-soft);margin:14px 0;}

/* ── DESCRIPTION SECTION — collapsed by default ── */
.desc-outer{position:relative;}
.info-card-desc{
  font-size:13.5px;color:var(--muted);line-height:1.8;
  /* Clamp to ~3 lines initially */
  display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;
  transition:none;
}
.info-card-desc.expanded{
  display:block;overflow:visible;-webkit-line-clamp:unset;
}
/* Fade overlay on collapsed state */
.desc-fade{
  position:absolute;bottom:0;left:0;right:0;height:40px;
  background:linear-gradient(to bottom,transparent,#fff);
  pointer-events:none;transition:opacity .2s;
}
.desc-outer.expanded .desc-fade{opacity:0;pointer-events:none;}
/* Read more / less button */
.desc-toggle{
  display:inline-flex;align-items:center;gap:5px;
  margin-top:8px;font-size:12px;font-weight:700;color:var(--primary);
  background:none;border:none;cursor:pointer;padding:0;
  transition:color .15s;
}
.desc-toggle:hover{color:var(--primary-dark);}
.desc-toggle i{font-size:10px;transition:transform .2s;}
.desc-outer.expanded .desc-toggle i{transform:rotate(180deg);}

/* ── MODULES PANEL ── */
.modules-card{
  background:#fff;border:1px solid var(--border);border-radius:var(--r-xl);
  overflow:hidden;display:flex;flex-direction:column;
  position:sticky;top:20px;max-height:calc(100vh - 100px);box-shadow:var(--shadow-md);
}
.modules-header{
  padding:16px 18px 14px;background:linear-gradient(135deg,var(--navy) 0%,#1e1b4b 100%);flex-shrink:0;
}
.modules-header-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;}
.modules-header h3{font-family:'Nunito',sans-serif;font-size:14px;font-weight:900;color:#fff;}
.modules-count-pill{background:rgba(255,255,255,.12);color:rgba(255,255,255,.8);border-radius:100px;padding:2px 10px;font-size:10px;font-weight:700;}
.modules-progress-label{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;}
.modules-progress-label span{font-size:10px;font-weight:600;color:rgba(255,255,255,.5);}
.modules-progress-label .val{color:var(--accent);font-weight:800;}
.modules-progress-bar{height:5px;background:rgba(255,255,255,.1);border-radius:100px;overflow:hidden;}
.modules-progress-fill{height:100%;border-radius:100px;background:linear-gradient(90deg,var(--primary-light),var(--accent));width:0%;transition:width .5s ease;}
.modules-list{overflow-y:auto;flex:1;padding:10px;}
.modules-list::-webkit-scrollbar{width:4px;}
.modules-list::-webkit-scrollbar-thumb{background:var(--border);border-radius:10px;}

.module-item{
  display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:var(--r-md);
  border:1px solid transparent;cursor:pointer;transition:all .18s;margin-bottom:4px;
  text-align:left;width:100%;background:none;font-family:'Plus Jakarta Sans',sans-serif;position:relative;
}
.module-item:hover{background:var(--bg-soft);border-color:var(--border);}
.module-item.active{background:var(--primary-soft);border-color:rgba(99,102,241,.3);}
.module-num-wrap{position:relative;flex-shrink:0;}
.module-num{
  width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;
  font-size:12px;font-weight:800;background:var(--bg-soft);color:var(--light);
  border:1px solid var(--border);transition:all .18s;
}
.module-item.active .module-num{background:linear-gradient(135deg,var(--primary),var(--primary-light));color:#fff;border-color:transparent;box-shadow:0 4px 12px rgba(79,70,229,.35);}
.module-item.completed .module-num{background:var(--success);color:#fff;border-color:transparent;}
.active-num-box{
  width:34px;height:34px;border-radius:10px;
  background:var(--primary-soft);border:1px solid rgba(99,102,241,.3);
  display:none;align-items:center;justify-content:center;
}
.module-item.active .module-num{display:none;}
.module-item.active .active-num-box{display:flex;}
.module-playing-wave{display:flex;gap:2px;align-items:flex-end;height:14px;}
.wave-bar{width:3px;background:var(--primary);border-radius:2px;animation:wave .8s ease infinite;}
.wave-bar:nth-child(1){animation-delay:0s;height:8px;}
.wave-bar:nth-child(2){animation-delay:.15s;height:14px;}
.wave-bar:nth-child(3){animation-delay:.3s;height:6px;}
.wave-bar:nth-child(4){animation-delay:.45s;height:12px;}
@keyframes wave{0%,100%{transform:scaleY(.4);opacity:.6}50%{transform:scaleY(1);opacity:1}}
.module-info{flex:1;min-width:0;}
.module-title{
  font-size:12.5px;font-weight:600;color:var(--body);
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.3;transition:color .15s;
}
.module-item.active .module-title{color:var(--primary);font-weight:800;}
.module-item:hover .module-title{color:var(--navy);}
.module-duration{font-size:10px;color:var(--light);margin-top:2px;font-weight:600;}
.module-item.active .module-duration{color:rgba(99,102,241,.7);}
.module-status{flex-shrink:0;}
.module-status i{font-size:12px;color:var(--light);}
.module-item.active .module-status i{color:var(--primary);}
.module-item.completed .module-status i{color:var(--success);}
.modules-empty{padding:40px 16px;text-align:center;}
.modules-empty-icon{width:60px;height:60px;border-radius:var(--r-lg);background:var(--bg-soft);margin:0 auto 12px;display:flex;align-items:center;justify-content:center;font-size:24px;color:var(--light);}
.modules-empty p{font-size:13px;color:var(--muted);font-weight:600;}
.modules-empty small{font-size:11px;color:var(--light);}

/* ── BOTTOM NAV ── */
.bottom-nav{
  display:none;position:fixed;bottom:0;left:0;right:0;
  background:#fff;border-top:1px solid var(--border);
  padding-bottom:env(safe-area-inset-bottom,0px);z-index:60;
  box-shadow:0 -8px 24px rgba(15,23,42,.08);
}
.bottom-nav-inner{display:flex;height:var(--bnav-h);}
.bnav-item{
  flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;
  gap:4px;text-decoration:none;padding:8px 4px;font-size:9px;font-weight:800;
  color:var(--light);text-transform:uppercase;letter-spacing:.5px;transition:color .2s;
  position:relative;cursor:pointer;
}
.bnav-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.bnav-item i{font-size:17px;}
.bnav-item.active{color:var(--primary);}
.bnav-item.active .bnav-icon{background:var(--primary-soft);box-shadow:0 4px 12px rgba(99,102,241,.2);}
.bnav-badge{
  position:absolute;top:4px;right:calc(50% - 22px);
  background:var(--danger);color:#fff;font-size:8px;font-weight:800;
  min-width:15px;height:15px;border-radius:100px;padding:0 4px;
  display:flex;align-items:center;justify-content:center;border:2px solid #fff;
}

/* ── RESPONSIVE ── */
@media(max-width:1100px){
  .content-grid{grid-template-columns:1fr;}
  .modules-card{position:static;max-height:400px;}
}
@media(max-width:960px){
  .mobile-header{display:flex;}
  .sidebar{display:none;}
  .topbar{display:none;}
  .page-body{padding:12px 12px calc(var(--bnav-h) + env(safe-area-inset-bottom,0px) + 16px);gap:12px;}
  .bottom-nav{display:flex;flex-direction:column;}
  .info-card{padding:16px;}
  .info-card-title{font-size:16px;}
}
@media(max-width:480px){
  .page-body{padding:10px 10px calc(var(--bnav-h) + 16px);}
}
</style>
</head>
<body>

<!-- ══ MOBILE HEADER ══ -->
<header class="mobile-header">
  <div class="mobile-header-left">
    <a href="mycourses.php" class="mobile-back" aria-label="Back">
      <i class="fa-solid fa-arrow-left" style="font-size:12px;"></i>
    </a>
    <span class="mobile-course-title"><?= esc($course['title']) ?></span>
  </div>
  <div class="mobile-actions">
    <a href="notifications.php" class="mobile-notif-btn" aria-label="Notifications">
      <i class="fa-regular fa-bell" style="font-size:16px;"></i>
      <?php if ($notif_count > 0): ?><span class="mobile-notif-dot"></span><?php endif; ?>
    </a>
    <img src="https://ui-avatars.com/api/?name=<?= urlencode($student['name']) ?>&background=4f46e5&color=fff&size=64"
         class="mobile-avatar" alt="<?= esc($student['name']) ?>">
  </div>
</header>

<div class="app-layout">

  <!-- ══ SIDEBAR ══ -->
  <aside class="sidebar">
    <div class="sidebar-brand">
      <div class="brand-logo-wrap">I</div>
      <div class="brand-name">Ion<span>oxe</span></div>
    </div>
    <div class="sidebar-student">
      <img src="https://ui-avatars.com/api/?name=<?= urlencode($student['name']) ?>&background=4f46e5&color=fff&size=64"
           class="student-avatar" alt="<?= esc($student['name']) ?>">
      <div>
        <div class="student-name"><?= esc($student['name']) ?></div>
        <div class="student-id">ID: <?= esc($student['student_id']) ?></div>
      </div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-label">Main Menu</div>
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
      <a href="../logout.php">
        <span class="nav-link-icon"><i class="fa-solid fa-right-from-bracket"></i></span>
        <span>Sign Out</span>
      </a>
    </div>
  </aside>

  <!-- ══ MAIN ══ -->
  <main class="main-content">

    <!-- Desktop topbar -->
    <div class="topbar">
      <div class="topbar-left">
        <a href="mycourses.php" class="topbar-back" aria-label="Back">
          <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div class="topbar-breadcrumb">
          <a href="mycourses.php" class="crumb">My Courses</a>
          <span class="sep"><i class="fa-solid fa-chevron-right" style="font-size:9px;"></i></span>
          <span class="current"><?= esc($course['title']) ?></span>
        </div>
      </div>
      <div class="topbar-right">
        <?php if ($total_lessons > 0): ?>
        <div class="topbar-progress-wrap">
          <span class="progress-text"><span id="completedCount">0</span> / <?= $total_lessons ?> Lessons</span>
          <div class="topbar-progress-bar">
            <div class="topbar-progress-fill" id="topProgressFill"></div>
          </div>
        </div>
        <?php endif; ?>
        <a href="notifications.php" class="topbar-btn" aria-label="Notifications">
          <i class="fa-regular fa-bell" style="font-size:14px;"></i>
          <?php if ($notif_count > 0): ?><span class="dot"></span><?php endif; ?>
        </a>
      </div>
    </div>

    <div class="page-body">

      <!-- ── LIVE / UPCOMING BANNER ── -->
      <?php if ($live_class): ?>
      <div class="class-banner <?= $class_status ?>">
        <div class="banner-left">
          <div class="banner-icon-wrap">
            <i class="fa-solid <?= $class_status === 'live' ? 'fa-signal-stream' : 'fa-video' ?>"></i>
          </div>
          <div>
            <?php if ($class_status === 'live'): ?>
            <div class="live-pulse"><div class="live-dot"></div><span class="live-text">LIVE NOW</span></div>
            <?php else: ?>
            <div class="banner-label">⏰ Upcoming Class</div>
            <?php endif; ?>
            <div class="banner-title"><?= esc($course['title']) ?></div>
            <div class="banner-meta">
              <?= date('D, d M Y', strtotime($live_class['start_date'])) ?>
              &nbsp;·&nbsp;
              <?= date('h:i A', strtotime('1970-01-01 '.$live_class['start_time'])) ?>
              &nbsp;–&nbsp;
              <?= date('h:i A', strtotime('1970-01-01 '.$live_class['end_time'])) ?>
            </div>
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
          <?php if ($class_status === 'upcoming'): ?>
          <div class="countdown-wrap" id="countdown" data-seconds="<?= $seconds_remaining ?>">--:--:--</div>
          <?php endif; ?>
          <?php $live_join = meet_schedule_url($live_class['id'], $live_class['meeting_link'] ?? ''); ?>
          <?php if ($live_join !== ''): ?>
          <a href="<?= esc($live_join) ?>" target="_blank" rel="noopener noreferrer" class="btn-join">
            <i class="fa-solid fa-video"></i>
            <?= $class_status === 'live' ? 'Join Live Class' : 'Get Join Link' ?>
          </a>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- ── CONTENT GRID ── -->
      <div class="content-grid">

        <!-- LEFT: Player + Info -->
        <div>
          <div class="player-card">
            <div class="player-ratio">
              <div class="player-placeholder" id="playerPlaceholder">
                <div class="placeholder-grid"></div>
                <div class="placeholder-glow"></div>
                <div class="play-btn-wrap">
                  <div class="play-btn"><i class="fa-solid fa-play"></i></div>
                  <div>
                    <div class="placeholder-text">Select a lesson to start</div>
                    <div class="placeholder-sub"><?= $total_lessons ?> lessons available in this course</div>
                  </div>
                </div>
              </div>
              <iframe id="playerIframe" src="" frameborder="0"
                      allowfullscreen allow="autoplay; encrypted-media; picture-in-picture"
                      style="display:none;"></iframe>
              <video id="playerVideo" controls autoplay playsinline
                     controlsList="nodownload" preload="auto"
                     style="display:none;background:#000;width:100%;height:100%;"></video>
            </div>
          </div>

          <!-- Lesson info card (hidden until a lesson is selected) -->
          <div class="info-card" id="lessonInfo" style="display:none;">
            <div class="info-card-top">
              <div style="flex:1;min-width:0;">
                <div class="lesson-chip"><i class="fa-solid fa-play-circle"></i> Now Playing</div>
                <div class="info-card-title" id="lessonTitle"></div>
              </div>
              <div class="info-actions">
                <button class="action-btn" onclick="markComplete()" id="markCompleteBtn" title="Mark as complete">
                  <i class="fa-regular fa-circle-check"></i> Mark Done
                </button>
              </div>
            </div>

            <div class="info-divider"></div>

            <!-- ── DESCRIPTION — collapsed/expanded ── -->
            <div class="desc-outer" id="descOuter">
              <div class="info-card-desc" id="lessonDesc"></div>
              <div class="desc-fade" id="descFade"></div>
              <button class="desc-toggle" id="descToggle" onclick="toggleDesc()">
                Read more <i class="fa-solid fa-chevron-down"></i>
              </button>
            </div>

          </div>
        </div><!-- /left -->

        <!-- RIGHT: Modules -->
        <div class="modules-card">
          <div class="modules-header">
            <div class="modules-header-top">
              <h3><i class="fa-solid fa-list-ul" style="margin-right:7px;opacity:.7;"></i>Course Content</h3>
              <span class="modules-count-pill"><?= $total_lessons ?> Lessons</span>
            </div>
            <div class="modules-progress-wrap">
              <div class="modules-progress-label">
                <span>Progress</span><span class="val" id="progressPct">0%</span>
              </div>
              <div class="modules-progress-bar">
                <div class="modules-progress-fill" id="moduleProgressFill"></div>
              </div>
            </div>
          </div>

          <div class="modules-list" id="modulesList">
            <?php if (!empty($lessons)): ?>
              <?php foreach ($lessons as $i => $lesson): ?>
              <button
                class="module-item"
                data-id="<?= (int)$lesson['id'] ?>"
                data-url="<?= esc($lesson['video_url'] ?? '') ?>"
                data-title="<?= esc($lesson['title']) ?>"
                data-desc="<?= esc($lesson['description'] ?? '') ?>"
                onclick="playLesson(this)"
              >
                <div class="module-num-wrap">
                  <div class="module-num"><?= $i + 1 ?></div>
                  <div class="active-num-box">
                    <div class="module-playing-wave">
                      <div class="wave-bar"></div><div class="wave-bar"></div>
                      <div class="wave-bar"></div><div class="wave-bar"></div>
                    </div>
                  </div>
                </div>
                <div class="module-info">
                  <div class="module-title"><?= esc($lesson['title']) ?></div>
                  <div class="module-duration"><i class="fa-regular fa-clock" style="font-size:9px;"></i> Video Lesson</div>
                </div>
                <div class="module-status"><i class="fa-regular fa-circle-play"></i></div>
              </button>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="modules-empty">
                <div class="modules-empty-icon"><i class="fa-solid fa-film"></i></div>
                <p>No lessons yet</p>
                <small>Content will be added soon</small>
              </div>
            <?php endif; ?>
          </div>
        </div>

      </div><!-- /content-grid -->
    </div><!-- /page-body -->
  </main>
</div><!-- /app-layout -->

<!-- ══ BOTTOM NAV ══ -->
<nav class="bottom-nav">
  <div class="bottom-nav-inner">
    <a href="dashboard.php" class="bnav-item <?= $active_tab===0?'active':'' ?>">
      <div class="bnav-icon"><i class="fa-solid fa-house"></i></div><span>Home</span>
    </a>
    <a href="mycourses.php" class="bnav-item <?= $active_tab===1?'active':'' ?>">
      <div class="bnav-icon"><i class="fa-solid fa-book-open"></i></div><span>Courses</span>
    </a>
    <a href="assignments.php" class="bnav-item <?= $active_tab===2?'active':'' ?>">
      <div class="bnav-icon"><i class="fa-solid fa-file-lines"></i></div><span>Tasks</span>
      <?php if ($assignments_pending > 0): ?>
      <span class="bnav-badge"><?= $assignments_pending > 9 ? '9+' : $assignments_pending ?></span>
      <?php endif; ?>
    </a>
    <a href="internship.php" class="bnav-item <?= $active_tab===3?'active':'' ?>">
      <div class="bnav-icon"><i class="fa-solid fa-briefcase"></i></div><span>Jobs</span>
    </a>
    <a href="profile.php" class="bnav-item <?= $active_tab===4?'active':'' ?>">
      <div class="bnav-icon"><i class="fa-regular fa-user"></i></div><span>Profile</span>
    </a>
  </div>
</nav>

<script>
/* ═══════════════════════════════════════════════
   ELEMENTS
═══════════════════════════════════════════════ */
var iframe       = document.getElementById('playerIframe');
var videoEl      = document.getElementById('playerVideo');
var placeholder  = document.getElementById('playerPlaceholder');
var lessonInfo   = document.getElementById('lessonInfo');
var lessonTitle  = document.getElementById('lessonTitle');
var lessonDescEl = document.getElementById('lessonDesc');
var descOuter    = document.getElementById('descOuter');
var descFade     = document.getElementById('descFade');
var descToggle   = document.getElementById('descToggle');
var totalLessons = <?= $total_lessons ?>;
var completedSet = new Set();

/* ═══════════════════════════════════════════════
   VIDEO URL DETECTION & EMBEDDING
   Handles: YouTube, YouTube Shorts, Vimeo,
            Google Drive, direct mp4/webm/ogg/mov
═══════════════════════════════════════════════ */
function detectVideoType(url) {
    if (!url || url.trim() === '') return 'empty';
    if (/youtube\.com|youtu\.be/i.test(url))        return 'youtube';
    if (/vimeo\.com/i.test(url))                     return 'vimeo';
    if (/drive\.google\.com/i.test(url))             return 'gdrive';
    if (/\.(mp4|webm|ogg|mov|m4v)(\?|$)/i.test(url)) return 'direct';
    // If it's any other http/https URL, try it as direct first
    if (/^https?:\/\//i.test(url))                   return 'direct';
    return 'empty';
}

function buildEmbedUrl(url, type) {
    switch (type) {
        case 'youtube': {
            // Standard: youtube.com/watch?v=ID
            // Short:    youtu.be/ID
            // Shorts:   youtube.com/shorts/ID
            // Embed:    youtube.com/embed/ID  (already embed)
            var id = null;
            var m;
            m = url.match(/[?&]v=([^&]+)/);            if (m) id = m[1];
            m = url.match(/youtu\.be\/([^?&]+)/);       if (!id && m) id = m[1];
            m = url.match(/\/shorts\/([^?&]+)/);        if (!id && m) id = m[1];
            m = url.match(/\/embed\/([^?&]+)/);         if (!id && m) id = m[1];
            if (!id) return url; // fallback: use as-is
            return 'https://www.youtube-nocookie.com/embed/' + id +
                   '?autoplay=1&rel=0&modestbranding=1&enablejsapi=1';
        }
        case 'vimeo': {
            var vm = url.match(/vimeo\.com\/(\d+)/);
            if (vm) return 'https://player.vimeo.com/video/' + vm[1] + '?autoplay=1&dnt=1';
            return url;
        }
        case 'gdrive': {
            // https://drive.google.com/file/d/FILE_ID/view
            // https://drive.google.com/open?id=FILE_ID
            var gm = url.match(/\/file\/d\/([^\/\?]+)/);
            if (gm) return 'https://drive.google.com/file/d/' + gm[1] + '/preview';
            var qm = url.match(/[?&]id=([^&]+)/);
            if (qm) return 'https://drive.google.com/file/d/' + qm[1] + '/preview';
            return url;
        }
        default: return url;
    }
}

/* ═══════════════════════════════════════════════
   PLAY LESSON
═══════════════════════════════════════════════ */
function playLesson(btn) {
    // Update active state in sidebar
    document.querySelectorAll('.module-item').forEach(function(el) { el.classList.remove('active'); });
    btn.classList.add('active');

    var url   = (btn.getAttribute('data-url') || '').trim();
    var title = btn.getAttribute('data-title') || '';
    var desc  = btn.getAttribute('data-desc')  || '';
    var id    = btn.getAttribute('data-id');
    var type  = detectVideoType(url);

    // Hide placeholder
    placeholder.style.display = 'none';

    if (type === 'empty') {
        // No video — show placeholder again with message
        iframe.style.display  = 'none'; iframe.src  = '';
        videoEl.style.display = 'none'; videoEl.src = '';
        placeholder.style.display = 'flex';
        placeholder.querySelector('.placeholder-text').textContent = 'No video available for this lesson';
        placeholder.querySelector('.placeholder-sub').textContent  = title;
    } else if (type === 'direct') {
        // Direct video file — use <video> element
        iframe.style.display  = 'none'; iframe.src = '';
        videoEl.style.display = 'block';
        videoEl.src = url;
        videoEl.load();
        videoEl.play().catch(function(e) {
            console.warn('Autoplay blocked, user interaction required:', e.message);
        });
    } else {
        // Embed in iframe (YouTube, Vimeo, Drive)
        videoEl.pause();
        videoEl.style.display = 'none'; videoEl.src = '';
        iframe.style.display  = 'block';
        iframe.src = buildEmbedUrl(url, type);
    }

    // ── Title ──
    lessonTitle.textContent = title;

    // ── Description: reset to collapsed then set text ──
    var descText = desc || 'No additional notes provided for this lesson.';
    lessonDescEl.textContent = descText;
    resetDescCollapsed(descText);

    // ── Mark complete button state ──
    resetMarkCompleteBtn(id);

    // Show info card
    lessonInfo.style.display = 'block';
    lessonInfo.style.animation = 'none';
    void lessonInfo.offsetHeight; // reflow
    lessonInfo.style.animation = '';

    // Scroll to player on mobile
    if (window.innerWidth < 1024) {
        setTimeout(function() {
            document.querySelector('.player-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 80);
    }
}

/* ═══════════════════════════════════════════════
   DESCRIPTION TOGGLE
═══════════════════════════════════════════════ */
var DESC_LINE_HEIGHT = 24; // px, approx
var DESC_CLAMP       = 3;  // lines to show collapsed

function resetDescCollapsed(text) {
    // Remove expanded state
    descOuter.classList.remove('expanded');
    lessonDescEl.classList.remove('expanded');

    // Check if content is long enough to need truncation
    // We do this after paint using a timeout
    setTimeout(function() {
        var fullHeight    = lessonDescEl.scrollHeight;
        var clampedHeight = DESC_LINE_HEIGHT * DESC_CLAMP;

        if (fullHeight > clampedHeight + 8) {
            // Needs truncation
            descFade.style.display   = 'block';
            descToggle.style.display = 'inline-flex';
            descToggle.innerHTML     = 'Read more <i class="fa-solid fa-chevron-down"></i>';
        } else {
            // Short text — no need to truncate
            descFade.style.display   = 'none';
            descToggle.style.display = 'none';
            // Make sure it's fully visible
            lessonDescEl.classList.add('expanded');
        }
    }, 20);
}

function toggleDesc() {
    var isExpanded = descOuter.classList.contains('expanded');
    if (isExpanded) {
        // Collapse
        descOuter.classList.remove('expanded');
        lessonDescEl.classList.remove('expanded');
        descFade.style.display   = 'block';
        descToggle.innerHTML     = 'Read more <i class="fa-solid fa-chevron-down"></i>';
        // Scroll to info card so the user doesn't get lost
        lessonInfo.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else {
        // Expand
        descOuter.classList.add('expanded');
        lessonDescEl.classList.add('expanded');
        descFade.style.display   = 'none';
        descToggle.innerHTML     = 'Show less <i class="fa-solid fa-chevron-up"></i>';
    }
}

/* ═══════════════════════════════════════════════
   MARK COMPLETE
═══════════════════════════════════════════════ */
function resetMarkCompleteBtn(lessonId) {
    var btn = document.getElementById('markCompleteBtn');
    if (!btn) return;
    if (completedSet.has(lessonId)) {
        btn.innerHTML = '<i class="fa-solid fa-circle-check"></i> Completed';
        btn.style.background   = '#d1fae5';
        btn.style.color        = '#065f46';
        btn.style.borderColor  = '#6ee7b7';
    } else {
        btn.innerHTML = '<i class="fa-regular fa-circle-check"></i> Mark Done';
        btn.style.background   = '';
        btn.style.color        = '';
        btn.style.borderColor  = '';
    }
}

function markComplete() {
    var activeItem = document.querySelector('.module-item.active');
    if (!activeItem) return;
    var id = activeItem.getAttribute('data-id');
    if (completedSet.has(id)) return;
    completedSet.add(id);
    activeItem.classList.add('completed');
    var statusIcon = activeItem.querySelector('.module-status i');
    if (statusIcon) {
        statusIcon.className = 'fa-solid fa-circle-check';
        statusIcon.style.color = '#10b981';
    }
    resetMarkCompleteBtn(id);
    updateProgress();
}

/* ═══════════════════════════════════════════════
   PROGRESS
═══════════════════════════════════════════════ */
function updateProgress() {
    var pct      = totalLessons > 0 ? Math.round((completedSet.size / totalLessons) * 100) : 0;
    var fill     = document.getElementById('moduleProgressFill');
    var topFill  = document.getElementById('topProgressFill');
    var pctEl    = document.getElementById('progressPct');
    var countEl  = document.getElementById('completedCount');
    if (fill)    fill.style.width   = pct + '%';
    if (topFill) topFill.style.width = pct + '%';
    if (pctEl)   pctEl.textContent  = pct + '%';
    if (countEl) countEl.textContent = completedSet.size;
}

/* ═══════════════════════════════════════════════
   COUNTDOWN TIMER
═══════════════════════════════════════════════ */
var cdEl = document.getElementById('countdown');
if (cdEl) {
    var secs = parseInt(cdEl.getAttribute('data-seconds'), 10) || 0;
    function fmtTime(s) {
        if (s <= 0) return '00:00:00';
        var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sc = s % 60;
        return [h, m, sc].map(function(n) { return String(n).padStart(2, '0'); }).join(':');
    }
    cdEl.textContent = fmtTime(secs);
    var cdTimer = setInterval(function() {
        secs--;
        if (secs <= 0) { clearInterval(cdTimer); secs = 0; }
        cdEl.textContent = fmtTime(secs);
    }, 1000);
}

/* ═══════════════════════════════════════════════
   INIT
═══════════════════════════════════════════════ */
updateProgress();
</script>
</body>
</html>