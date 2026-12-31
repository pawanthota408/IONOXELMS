<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
define('ACCESS', true);
session_start();
require_once "config.php";
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);
$message = "";
$msgType = "";

// ── HANDLE UPDATE ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name    = trim($_POST['name']);
    $email   = trim($_POST['email']);
    $password = $_POST['password'];
    $phone   = trim($_POST['phone']);
    $address = trim($_POST['address']);

    if ($name && $email) {
        if (!empty($password)) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE students SET name=?,email=?,password=?,phone=?,address=? WHERE id=?");
            $stmt->bind_param("sssssi", $name, $email, $hashed, $phone, $address, $student_id);
        } else {
            $stmt = $conn->prepare("UPDATE students SET name=?,email=?,phone=?,address=? WHERE id=?");
            $stmt->bind_param("ssssi", $name, $email, $phone, $address, $student_id);
        }
        if ($stmt->execute()) {
            $_SESSION['student_name'] = $name;
            header("Location: profile.php?success=1");
            exit;
        } else {
            $message = "Database Error: " . $stmt->error;
            $msgType = "error";
        }
        $stmt->close();
    } else {
        $message = "Name and Email are required.";
        $msgType = "error";
    }
}
if (isset($_GET['success'])) { $message = "Profile updated successfully!"; $msgType = "success"; }

// ── FETCH STUDENT ─────────────────────────────────────────────────────────────
$stmt = $conn->prepare("SELECT s.*, b.batch_name FROM students s LEFT JOIN batches b ON s.batch_id=b.id WHERE s.id=?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ── NOTIFICATIONS ─────────────────────────────────────────────────────────────
$notif_count = 0;
$chk = $conn->query("SHOW TABLES LIKE 'notifications'");
if ($chk && $chk->num_rows > 0) {
    $nr = $conn->query("SELECT COUNT(*) FROM notifications
        WHERE (recipient_type='all' OR (recipient_type='student' AND FIND_IN_SET($student_id, student_ids)))
        AND is_read=0");
    if ($nr) $notif_count = (int)$nr->fetch_row()[0];
}

// ── PENDING ASSIGNMENTS BADGE ─────────────────────────────────────────────────
$assignments_pending = 0;
$at = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($at && $at->num_rows > 0) {
    $apr = $conn->query("SELECT COUNT(*) FROM assignments a
        JOIN enrollments e ON a.course_id=e.course_id
        WHERE e.student_id=$student_id AND a.due_date > NOW()");
    if ($apr) $assignments_pending = (int)$apr->fetch_row()[0];
}

function esc($v){ return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

$current_page = basename($_SERVER['PHP_SELF']);
function nav_link($href, $icon, $label, $cur, $badge = 0) {
    $active = (basename($href) === $cur) ? ' active' : '';
    echo "<a href='$href' class='nav-link$active'><i class='$icon'></i> $label";
    if ($badge > 0) echo "<span class='nav-badge'>$badge</span>";
    echo "</a>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Profile | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ══ DESIGN TOKENS ══ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --orange:#f97316;--orange-dark:#ea580c;--orange-light:#fb923c;
  --orange-bg:#fff7ed;--orange-border:rgba(249,115,22,.18);
  --green:#16a34a;--green-dark:#15803d;
  --green-bg:#f0fdf4;--green-border:rgba(22,163,74,.2);
  --cyan:#0891b2;--cyan-bg:#ecfeff;--cyan-border:rgba(8,145,178,.18);
  --red:#dc2626;--red-bg:#fef2f2;--red-border:rgba(220,38,38,.2);
  --amber:#d97706;--amber-bg:#fffbeb;--amber-border:rgba(217,119,6,.2);
  --purple:#7c3aed;--purple-bg:#f5f3ff;--purple-border:rgba(124,58,237,.2);
  --navy:#0f172a;--body:#1e293b;--muted:#475569;
  --light:#94a3b8;--border:#e2e8f0;--border-soft:#f1f5f9;
  --bg-page:#f0f4f8;--bg-card:#ffffff;--bg-soft:#f8fafc;
  --bg-glass:rgba(255,255,255,.72);
  --sidebar-w:242px;--bnav-h:64px;
  --shadow-xs:0 1px 2px rgba(15,23,42,.06);
  --shadow-sm:0 2px 8px rgba(15,23,42,.08);
  --shadow-md:0 4px 20px rgba(15,23,42,.1);
  --shadow-lg:0 12px 40px rgba(15,23,42,.14);
  --r-sm:8px;--r-md:12px;--r-lg:16px;--r-xl:20px;
}

html,body{height:100%}
body{font-family:'Inter',sans-serif;background:var(--bg-page);color:var(--body);
     display:flex;flex-direction:column;-webkit-tap-highlight-color:transparent;
     line-height:1.5;font-feature-settings:'cv02','cv03','cv04','cv11'}
::-webkit-scrollbar{width:4px;height:4px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:10px}
::-webkit-scrollbar-thumb:hover{background:#94a3b8}

/* ── MOBILE HEADER ── */
.mobile-header{display:none;background:var(--bg-glass);backdrop-filter:blur(16px);
  -webkit-backdrop-filter:blur(16px);border-bottom:1px solid var(--border);
  height:58px;padding:0 16px;align-items:center;justify-content:space-between;
  position:sticky;top:0;z-index:50;flex-shrink:0}
.notif-btn{position:relative;background:none;border:none;cursor:pointer;
  padding:6px;color:var(--muted);text-decoration:none;display:inline-flex;
  align-items:center;border-radius:var(--r-sm);transition:background .15s,color .15s}
.notif-btn:hover{background:var(--bg-soft);color:var(--navy)}
.notif-dot{position:absolute;top:4px;right:4px;width:7px;height:7px;
  background:var(--orange);border-radius:50%;border:2px solid var(--bg-card);
  animation:pulse 2s ease infinite}
@keyframes pulse{0%,100%{box-shadow:0 0 0 0 rgba(249,115,22,.4)}
  50%{box-shadow:0 0 0 4px rgba(249,115,22,0)}}

/* ── LAYOUT ── */
.app-layout{display:flex;flex:1;overflow:hidden}

/* ── SIDEBAR ── */
.sidebar{width:var(--sidebar-w);background:var(--bg-card);
  border-right:1px solid var(--border);
  display:flex;flex-direction:column;flex-shrink:0;overflow-y:auto;
  box-shadow:var(--shadow-xs)}
.sidebar-brand{padding:20px;border-bottom:1px solid var(--border-soft);
  display:flex;align-items:center;gap:10px}
.sidebar-brand img{height:30px;object-fit:contain}
.sidebar-student{padding:14px 20px;border-bottom:1px solid var(--border-soft);
  display:flex;align-items:center;gap:11px;
  background:linear-gradient(135deg,#fafbfc 0%,#f8fafc 100%)}
.student-avatar{width:36px;height:36px;border-radius:50%;object-fit:cover;
  border:2px solid var(--border);flex-shrink:0;
  box-shadow:0 0 0 3px rgba(249,115,22,.1)}
.student-name{font-size:13px;font-weight:600;color:var(--navy);line-height:1.25;
  letter-spacing:-.01em}
.student-id{font-size:10px;color:var(--light);margin-top:1px;font-weight:500}
.sidebar-nav{flex:1;padding:10px 10px 6px}
.nav-section-label{font-size:9px;font-weight:700;color:var(--light);
  text-transform:uppercase;letter-spacing:1px;padding:0 10px;margin:16px 0 5px}
.nav-link{display:flex;align-items:center;gap:9px;padding:9px 10px;border-radius:var(--r-sm);
  font-size:12.5px;font-weight:500;color:var(--muted);text-decoration:none;
  transition:all .18s;margin-bottom:1px;letter-spacing:-.01em}
.nav-link i{width:16px;text-align:center;font-size:12px;flex-shrink:0;opacity:.8}
.nav-link:hover{background:var(--bg-soft);color:var(--navy)}
.nav-link:hover i{opacity:1}
.nav-link.active{background:linear-gradient(135deg,var(--orange-bg),#fff7ed);
  color:var(--orange);font-weight:600;
  box-shadow:inset 0 0 0 1px var(--orange-border)}
.nav-link.active i{color:var(--orange);opacity:1}
.nav-badge{margin-left:auto;background:var(--orange);color:#fff;font-size:9px;
  font-weight:700;padding:2px 6px;border-radius:100px;min-width:18px;
  text-align:center;line-height:1.5;box-shadow:0 2px 6px rgba(249,115,22,.35)}
.sidebar-footer{padding:12px 10px;border-top:1px solid var(--border-soft)}
.sidebar-footer a{display:flex;align-items:center;gap:9px;padding:9px 10px;
  border-radius:var(--r-sm);font-size:12.5px;font-weight:500;color:var(--light);
  text-decoration:none;transition:all .18s}
.sidebar-footer a:hover{background:#fef2f2;color:#dc2626}

/* ── MAIN ── */
.main-content{flex:1;overflow-y:auto;overflow-x:hidden;display:flex;flex-direction:column}

/* ── TOPBAR ── */
.topbar{background:var(--bg-glass);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);
  border-bottom:1px solid var(--border);
  height:60px;padding:0 28px;display:flex;align-items:center;
  justify-content:space-between;flex-shrink:0;position:sticky;top:0;z-index:40;
  box-shadow:var(--shadow-xs)}
.topbar-title{font-family:'IBM Plex Sans',sans-serif;font-size:17px;font-weight:700;
  color:var(--navy);letter-spacing:-.02em}
.topbar-right{display:flex;align-items:center;gap:10px}
.topbar-time{font-size:11.5px;color:var(--light);background:var(--bg-soft);
  border:1px solid var(--border);border-radius:var(--r-sm);padding:5px 10px;
  font-variant-numeric:tabular-nums}
.topbar-notif{position:relative;background:var(--bg-soft);border:1px solid var(--border);
  border-radius:var(--r-sm);width:34px;height:34px;display:flex;align-items:center;
  justify-content:center;cursor:pointer;color:var(--muted);text-decoration:none;
  transition:all .18s;box-shadow:var(--shadow-xs)}
.topbar-notif:hover{background:var(--orange-bg);border-color:var(--orange-border);
  color:var(--orange);box-shadow:0 2px 8px rgba(249,115,22,.12)}
.topbar-notif .dot{position:absolute;top:7px;right:7px;width:6px;height:6px;
  background:var(--orange);border-radius:50%;border:2px solid var(--bg-card)}

/* ── PAGE BODY ── */
.page-body{padding:26px 28px 60px;max-width:960px;width:100%;margin:0 auto;
  display:flex;flex-direction:column;gap:18px}

/* ── ALERT ── */
.alert{padding:12px 16px;border-radius:var(--r-sm);font-size:12px;font-weight:600;
  display:flex;align-items:center;gap:8px;box-shadow:var(--shadow-xs)}
.alert i{font-size:13px;flex-shrink:0}
.alert.success{background:linear-gradient(135deg,var(--green-bg),#dcfce7);
  border:1px solid var(--green-border);color:#166534}
.alert.error{background:linear-gradient(135deg,var(--red-bg),#fee2e2);
  border:1px solid var(--red-border);color:#991b1b}

/* ── HERO CARD ── */
.hero-card{background:var(--bg-card);border:1px solid var(--border);
  border-radius:var(--r-xl);padding:26px;
  display:flex;align-items:center;gap:20px;
  position:relative;overflow:hidden;box-shadow:var(--shadow-sm)}
.hero-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;
  background:linear-gradient(180deg,var(--orange),var(--orange-light));
  border-radius:0 2px 2px 0}
.hero-card::after{content:'';position:absolute;right:-20px;top:-20px;
  width:200px;height:200px;border-radius:50%;
  background:radial-gradient(circle,rgba(249,115,22,.06) 0%,transparent 70%);
  pointer-events:none}
.hero-avatar{width:68px;height:68px;border-radius:50%;border:3px solid var(--border);
  object-fit:cover;flex-shrink:0;
  box-shadow:0 0 0 4px rgba(249,115,22,.1),var(--shadow-sm)}
.hero-info{flex:1;min-width:0}
.hero-label{font-size:9px;font-weight:700;color:var(--light);
  text-transform:uppercase;letter-spacing:1px;margin-bottom:4px}
.hero-name{font-family:'IBM Plex Sans',sans-serif;font-size:21px;font-weight:700;
  color:var(--navy);margin-bottom:2px;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;letter-spacing:-.02em}
.hero-email{font-size:12px;color:var(--light);font-weight:500}
.hero-meta{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}
.hero-tag{display:inline-flex;align-items:center;gap:5px;font-size:10px;font-weight:700;
  padding:3px 10px;border-radius:100px;background:var(--orange-bg);
  color:var(--orange);border:1px solid var(--orange-border);
  box-shadow:var(--shadow-xs)}
.btn-edit{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;
  border-radius:var(--r-sm);font-size:12px;font-weight:700;border:none;cursor:pointer;
  background:linear-gradient(135deg,var(--orange),var(--orange-dark));
  color:#fff;box-shadow:0 4px 12px rgba(249,115,22,.3);
  transition:all .2s;font-family:'Inter',sans-serif;flex-shrink:0;
  letter-spacing:.01em}
.btn-edit:hover{transform:translateY(-1px);
  box-shadow:0 6px 18px rgba(249,115,22,.4)}
.btn-edit:active{transform:translateY(0)}
.btn-edit i{font-size:11px}

/* ── INFO GRID ── */
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.info-card{background:var(--bg-card);border:1px solid var(--border);
  border-radius:var(--r-lg);padding:20px;
  display:flex;flex-direction:column;gap:14px;box-shadow:var(--shadow-sm)}
.info-card-title{font-family:'IBM Plex Sans',sans-serif;font-size:13px;font-weight:700;
  color:var(--navy);padding-bottom:12px;border-bottom:1px solid var(--border-soft);
  display:flex;align-items:center;gap:8px;letter-spacing:-.01em}
.info-row{display:flex;flex-direction:column;gap:3px}
.info-row-label{font-size:9px;font-weight:700;color:var(--light);
  text-transform:uppercase;letter-spacing:.7px}
.info-row-val{font-size:13px;font-weight:600;color:var(--navy);letter-spacing:-.01em}
.info-row-val.empty{color:var(--light);font-style:italic;font-weight:400}

/* ── NAV LIST CARD ── */
.nav-list-card{background:var(--bg-card);border:1px solid var(--border);
  border-radius:var(--r-lg);overflow:hidden;box-shadow:var(--shadow-sm)}
.nav-list-head{padding:11px 18px;
  background:linear-gradient(135deg,var(--bg-soft),var(--bg-card));
  border-bottom:1px solid var(--border-soft);
  font-size:9px;font-weight:700;color:var(--light);
  text-transform:uppercase;letter-spacing:1px}
.nav-list-item{display:flex;align-items:center;gap:13px;padding:13px 18px;
  border-bottom:1px solid var(--border-soft);text-decoration:none;
  color:var(--body);transition:all .18s;position:relative}
.nav-list-item:last-child{border-bottom:none}
.nav-list-item:hover{background:var(--bg-soft);padding-left:22px}
.nav-list-item:hover .nli-arrow{color:var(--orange);transform:translateX(2px)}
.nli-icon{width:36px;height:36px;border-radius:var(--r-sm);display:flex;align-items:center;
  justify-content:center;font-size:14px;flex-shrink:0;box-shadow:var(--shadow-xs)}
.nli-label{flex:1;font-size:13px;font-weight:600;color:var(--navy);letter-spacing:-.01em}
.nli-arrow{font-size:10px;color:var(--border);transition:all .18s}

.nli-orange{background:linear-gradient(135deg,var(--orange-bg),#fed7aa);
  color:var(--orange);border:1px solid var(--orange-border)}
.nli-green {background:linear-gradient(135deg,var(--green-bg),#bbf7d0);
  color:var(--green); border:1px solid var(--green-border)}
.nli-cyan  {background:linear-gradient(135deg,var(--cyan-bg),#a5f3fc);
  color:var(--cyan);  border:1px solid var(--cyan-border)}
.nli-purple{background:linear-gradient(135deg,var(--purple-bg),#ddd6fe);
  color:var(--purple);border:1px solid var(--purple-border)}
.nli-amber {background:linear-gradient(135deg,var(--amber-bg),#fde68a);
  color:var(--amber); border:1px solid var(--amber-border)}
.nli-red   {background:linear-gradient(135deg,var(--red-bg),#fecaca);
  color:var(--red);   border:1px solid var(--red-border)}
.nli-navy  {background:linear-gradient(135deg,#f1f5f9,#e2e8f0);
  color:var(--navy);  border:1px solid var(--border)}

/* Signout */
.nav-list-item.signout .nli-label{color:var(--red)}
.nav-list-item.signout:hover{background:#fff5f5}

/* ── FOOTER NOTE ── */
.footer-note{text-align:center;font-size:11px;color:var(--light);font-weight:500}

/* ── MODAL ── */
.modal-bg{position:fixed;inset:0;background:rgba(15,23,42,.55);
  backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
  z-index:80;display:none;align-items:center;justify-content:center;padding:16px}
.modal-bg.open{display:flex}
.modal{background:var(--bg-card);border-radius:var(--r-xl);width:100%;max-width:460px;
  box-shadow:var(--shadow-lg);overflow:hidden;
  animation:slideUp .22s cubic-bezier(.22,1,.36,1)}
@keyframes slideUp{from{opacity:0;transform:translateY(24px) scale(.98)}
  to{opacity:1;transform:translateY(0) scale(1)}}
.modal-head{padding:18px 20px;
  border-bottom:1px solid var(--border-soft);
  display:flex;align-items:center;justify-content:space-between;
  background:linear-gradient(135deg,var(--bg-soft),var(--bg-card))}
.modal-head h3{font-family:'IBM Plex Sans',sans-serif;font-size:15px;font-weight:700;
  color:var(--navy);display:flex;align-items:center;gap:8px;letter-spacing:-.01em}
.modal-close{background:var(--bg-soft);border:1px solid var(--border);border-radius:var(--r-sm);
  width:30px;height:30px;display:flex;align-items:center;justify-content:center;
  cursor:pointer;color:var(--light);transition:all .18s}
.modal-close:hover{background:var(--red-bg);border-color:var(--red-border);color:var(--red)}
.modal-body{padding:20px;display:flex;flex-direction:column;gap:14px}
.form-group{display:flex;flex-direction:column;gap:5px}
.form-label{font-size:10px;font-weight:700;color:var(--muted);
  text-transform:uppercase;letter-spacing:.6px}
.form-input{padding:10px 13px;border-radius:var(--r-sm);border:1px solid var(--border);
  font-size:13px;font-family:'Inter',sans-serif;color:var(--navy);
  background:var(--bg-soft);transition:border-color .18s,box-shadow .18s,background .18s;
  width:100%;letter-spacing:-.01em}
.form-input:focus{outline:none;border-color:var(--orange);
  background:var(--bg-card);
  box-shadow:0 0 0 3px rgba(249,115,22,.12)}
.form-input::placeholder{color:var(--light)}
textarea.form-input{resize:vertical;min-height:80px;line-height:1.6}
.modal-foot{padding:14px 20px;border-top:1px solid var(--border-soft);
  display:flex;gap:10px;justify-content:flex-end;
  background:linear-gradient(135deg,var(--bg-soft),var(--bg-card))}
.btn-cancel{padding:9px 16px;border-radius:var(--r-sm);font-size:12px;font-weight:700;
  border:1px solid var(--border);background:var(--bg-card);color:var(--muted);
  cursor:pointer;font-family:'Inter',sans-serif;transition:all .18s}
.btn-cancel:hover{background:var(--bg-soft);border-color:#cbd5e1}
.btn-save{padding:9px 18px;border-radius:var(--r-sm);font-size:12px;font-weight:700;
  border:none;background:linear-gradient(135deg,var(--orange),var(--orange-dark));
  color:#fff;cursor:pointer;font-family:'Inter',sans-serif;
  box-shadow:0 4px 12px rgba(249,115,22,.3);
  transition:all .2s;letter-spacing:.01em}
.btn-save:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(249,115,22,.4)}
.btn-save:active{transform:translateY(0)}

/* ── BOTTOM NAV ── */
.bottom-nav{display:none;position:fixed;bottom:0;left:0;right:0;
  background:var(--bg-glass);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);
  border-top:1px solid var(--border);
  padding-bottom:env(safe-area-inset-bottom,0px);
  z-index:60;box-shadow:0 -4px 24px rgba(15,23,42,.08)}
.bnav-inner{display:flex;height:var(--bnav-h)}
.bnav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;
  gap:4px;text-decoration:none;padding:8px 4px;font-size:9px;font-weight:600;
  color:var(--light);text-transform:uppercase;letter-spacing:.5px;transition:color .15s;
  position:relative;-webkit-tap-highlight-color:transparent}
.bnav-item i{font-size:18px;transition:transform .18s}
.bnav-item:active i{transform:scale(.84)}
.bnav-item.active{color:var(--orange)}
.bnav-item.active::before{content:'';position:absolute;top:0;left:22%;right:22%;
  height:2px;background:linear-gradient(90deg,transparent,var(--orange),transparent);
  border-radius:0 0 4px 4px}
.bnav-badge{position:absolute;top:6px;right:calc(50% - 20px);background:var(--orange);
  color:#fff;font-size:8px;font-weight:800;min-width:15px;height:15px;
  border-radius:100px;padding:0 4px;display:flex;align-items:center;
  justify-content:center;border:2px solid var(--bg-card);line-height:1;
  box-shadow:0 2px 6px rgba(249,115,22,.4)}

/* ── RESPONSIVE ── */
@media(max-width:960px){
  .mobile-header{display:flex}
  .sidebar{display:none}
  .topbar{display:none}
  .page-body{padding:14px 14px calc(var(--bnav-h) + env(safe-area-inset-bottom,0px) + 20px)}
  .bottom-nav{display:flex;flex-direction:column}
  .info-grid{grid-template-columns:1fr}
  .hero-card{flex-wrap:wrap;border-radius:var(--r-lg);padding:20px}
}
@media(max-width:600px){
  .hero-avatar{width:54px;height:54px}
  .hero-name{font-size:18px}
  .btn-edit{padding:8px 14px}
}
</style>
</head>
<body>

<!-- ══ MOBILE HEADER ══ -->
<header class="mobile-header">
  <div style="display:flex;align-items:center;gap:10px;">
    <img src="../IN-LOGO.png" alt="Ionoxe" style="height:28px;object-fit:contain;">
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
         style="width:32px;height:32px;border-radius:50%;border:2px solid var(--border);"
         alt="<?=esc($student['name'])?>">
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
    <img src="https://ui-avatars.com/api/?name=<?=urlencode($student['name'])?>&background=f97316&color=fff&size=64"
         class="student-avatar" alt="<?=esc($student['name'])?>">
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

<!-- ══ MAIN ══ -->
<main class="main-content">
  <div class="topbar">
    <span class="topbar-title">My Profile</span>
    <div class="topbar-right">
      <span class="topbar-time" id="live-time"></span>
      <a href="notifications.php" class="topbar-notif">
        <i class="fa-regular fa-bell" style="font-size:14px;"></i>
        <?php if($notif_count>0):?><span class="dot"></span><?php endif;?>
      </a>
    </div>
  </div>

  <div class="page-body">

    <!-- ALERT -->
    <?php if($message): ?>
    <div class="alert <?= $msgType ?>">
      <i class="fa-solid fa-<?= $msgType==='success' ? 'circle-check' : 'circle-xmark' ?>"></i>
      <?= esc($message) ?>
    </div>
    <?php endif; ?>

    <!-- HERO CARD -->
    <div class="hero-card">
      <img src="https://ui-avatars.com/api/?name=<?=urlencode($student['name'])?>&background=f97316&color=fff&size=128"
           class="hero-avatar" alt="<?=esc($student['name'])?>">
      <div class="hero-info">
        <div class="hero-label">Student Account</div>
        <div class="hero-name"><?=esc($student['name'])?></div>
        <div class="hero-email"><?=esc($student['email'])?></div>
        <div class="hero-meta">
          <span class="hero-tag"><i class="fa-solid fa-id-badge" style="font-size:9px;"></i> <?=esc($student['student_id'])?></span>
          <?php if(!empty($student['batch_name'])): ?>
          <span class="hero-tag" style="background:var(--green-bg);color:var(--green);border-color:var(--green-border);">
            <i class="fa-solid fa-users" style="font-size:9px;"></i> <?=esc($student['batch_name'])?>
          </span>
          <?php endif; ?>
          
        </div>
      </div>
      <button class="btn-edit" onclick="openModal()">
        <i class="fa-solid fa-pen"></i> Edit Profile
      </button>
    </div>

    <!-- INFO GRID -->
    <div class="info-grid">

      <!-- Personal Info -->
      <div class="info-card">
        <div class="info-card-title"><i class="fa-solid fa-user" style="color:var(--orange);margin-right:8px;"></i>Personal Information</div>
        <div class="info-row">
          <span class="info-row-label">Full Name</span>
          <span class="info-row-val"><?=esc($student['name'])?></span>
        </div>
        <div class="info-row">
          <span class="info-row-label">Email Address</span>
          <span class="info-row-val"><?=esc($student['email'])?></span>
        </div>
        <div class="info-row">
          <span class="info-row-label">Phone</span>
          <span class="info-row-val <?= empty($student['phone']) ? 'empty' : '' ?>">
            <?= !empty($student['phone']) ? esc($student['phone']) : 'Not provided' ?>
          </span>
        </div>
        <div class="info-row">
          <span class="info-row-label">Address</span>
          <span class="info-row-val <?= empty($student['address']) ? 'empty' : '' ?>">
            <?= !empty($student['address']) ? esc($student['address']) : 'Not provided' ?>
          </span>
        </div>
      </div>

      <!-- Academic Info -->
      <div class="info-card">
        <div class="info-card-title"><i class="fa-solid fa-graduation-cap" style="color:var(--green);margin-right:8px;"></i>Academic Details</div>
        <div class="info-row">
          <span class="info-row-label">Student ID</span>
          <span class="info-row-val"><?=esc($student['student_id'])?></span>
        </div>
        <div class="info-row">
          <span class="info-row-label">Batch</span>
          <span class="info-row-val <?= empty($student['batch_name']) ? 'empty' : '' ?>">
            <?= !empty($student['batch_name']) ? esc($student['batch_name']) : 'Not assigned' ?>
          </span>
        </div>
        <div class="info-row">
          <span class="info-row-label">Account Created</span>
          <span class="info-row-val"><?= date('d M Y', strtotime($student['created_at'] ?? 'now')) ?></span>
        </div>
        <div class="info-row">
          <span class="info-row-label">Account Status</span>
          <span class="info-row-val" style="color:var(--green);">
            <i class="fa-solid fa-circle-check" style="font-size:11px;"></i> Active
          </span>
        </div>
      </div>
    </div>

    <!-- NAVIGATION LINKS -->
    <div class="nav-list-card">
      <div class="nav-list-head">Quick Navigation</div>
      <a href="dashboard.php" class="nav-list-item">
        <span class="nli-icon nli-orange"><i class="fa-solid fa-house"></i></span>
        <span class="nli-label">Dashboard</span>
        <i class="fa-solid fa-chevron-right nli-arrow"></i>
      </a>
      <a href="mycourses.php" class="nav-list-item">
        <span class="nli-icon nli-green"><i class="fa-solid fa-book-open"></i></span>
        <span class="nli-label">My Courses</span>
        <i class="fa-solid fa-chevron-right nli-arrow"></i>
      </a>
      <a href="attendance.php" class="nav-list-item">
        <span class="nli-icon nli-cyan"><i class="fa-solid fa-calendar-check"></i></span>
        <span class="nli-label">Attendance</span>
        <i class="fa-solid fa-chevron-right nli-arrow"></i>
      </a>
      <a href="assignments.php" class="nav-list-item">
        <span class="nli-icon nli-amber"><i class="fa-solid fa-file-lines"></i></span>
        <span class="nli-label">Assignments &amp; Projects</span>
        <?php if($assignments_pending>0): ?>
        <span style="background:var(--orange);color:#fff;font-size:9px;font-weight:800;
              padding:2px 7px;border-radius:100px;margin-right:6px;"><?=$assignments_pending?></span>
        <?php endif; ?>
        <i class="fa-solid fa-chevron-right nli-arrow"></i>
      </a>
      
      <a href="internship.php" class="nav-list-item">
        <span class="nli-icon nli-navy"><i class="fa-solid fa-briefcase"></i></span>
        <span class="nli-label">Internship Project</span>
        <i class="fa-solid fa-chevron-right nli-arrow"></i>
      </a>
      <a href="certificates.php" class="nav-list-item">
        <span class="nli-icon nli-cyan"><i class="fa-regular fa-bell"></i></span>
        <span class="nli-label">Certifications</span>
        <?php if($notif_count>0): ?>
        <span style="background:var(--orange);color:#fff;font-size:9px;font-weight:800;
              padding:2px 7px;border-radius:100px;margin-right:6px;"><?=$notif_count?></span>
        <?php endif; ?>
        <i class="fa-solid fa-chevron-right nli-arrow"></i>
      </a>
      <a href="logout.php" class="nav-list-item signout">
        <span class="nli-icon nli-red"><i class="fa-solid fa-right-from-bracket"></i></span>
        <span class="nli-label">Sign Out</span>
        <i class="fa-solid fa-chevron-right nli-arrow"></i>
      </a>
    </div>

    <div class="footer-note">Ionoxe LMS &middot; v1.2 &middot; Joined <?= date('M Y', strtotime($student['created_at'] ?? 'now')) ?></div>

  </div><!-- /page-body -->
</main>
</div><!-- /app-layout -->

<!-- ══ BOTTOM NAV ══ -->
<?php
$bnav_map=['dashboard.php'=>0,'mycourses.php'=>1,'assignments.php'=>2,
           'quizzes.php'=>2,'internship.php'=>3,'jobs.php'=>3,'profile.php'=>4];
$active_tab = $bnav_map[$current_page] ?? -1;
?>
<nav class="bottom-nav">
  <div class="bnav-inner">
    <a href="dashboard.php"   class="bnav-item <?=$active_tab===0?'active':''?>"><i class="fa-solid fa-house"></i><span>Home</span></a>
    <a href="mycourses.php"   class="bnav-item <?=$active_tab===1?'active':''?>"><i class="fa-solid fa-book-open"></i><span>Courses</span></a>
    <a href="assignments.php" class="bnav-item <?=$active_tab===2?'active':''?>">
      <i class="fa-solid fa-file-lines"></i><span>Tasks</span>
      <?php if($assignments_pending>0):?><span class="bnav-badge"><?=$assignments_pending>9?'9+':$assignments_pending?></span><?php endif;?>
    </a>
    <a href="jobs.php"    class="bnav-item <?=$active_tab===3?'active':''?>"><i class="fa-solid fa-briefcase"></i><span>Jobs</span></a>
    <a href="profile.php" class="bnav-item <?=$active_tab===4?'active':''?>"><i class="fa-regular fa-user"></i><span>Profile</span></a>
  </div>
</nav>

<!-- ══ EDIT MODAL ══ -->
<div class="modal-bg" id="editModal">
  <div class="modal">
    <div class="modal-head">
      <h3><i class="fa-solid fa-pen" style="color:var(--orange);margin-right:8px;font-size:13px;"></i>Edit Profile</h3>
      <button class="modal-close" onclick="closeModal()">
        <i class="fa-solid fa-xmark" style="font-size:13px;"></i>
      </button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Full Name *</label>
          <input type="text" name="name" class="form-input" value="<?=esc($student['name'])?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Email Address *</label>
          <input type="email" name="email" class="form-input" value="<?=esc($student['email'])?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Phone</label>
          <input type="text" name="phone" class="form-input" value="<?=esc($student['phone']??'')?>" placeholder="e.g. +91 98765 43210">
        </div>
        <div class="form-group">
          <label class="form-label">Address</label>
          <textarea name="address" class="form-input"><?=esc($student['address']??'')?></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">New Password</label>
          <input type="password" name="password" class="form-input" placeholder="Leave blank to keep current password">
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-cancel" onclick="closeModal()">Cancel</button>
        <button type="submit" name="update_profile" class="btn-save">
          <i class="fa-solid fa-check" style="font-size:11px;margin-right:4px;"></i> Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function updateTime() {
    var el = document.getElementById('live-time');
    if (!el) return;
    var n = new Date();
    el.textContent = n.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit',hour12:true})
        + ' · ' + n.toLocaleDateString('en-IN',{weekday:'short',day:'numeric',month:'short'});
}
updateTime();
setInterval(updateTime, 60000);

function openModal() {
    document.getElementById('editModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeModal() {
    document.getElementById('editModal').classList.remove('open');
    document.body.style.overflow = '';
}
document.getElementById('editModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
});
<?php if($message && $msgType === 'error'): ?>
openModal(); // re-open modal on validation error
<?php endif; ?>
</script>
</body>
</html>