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

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

// STUDENT
$student = $conn->query("SELECT * FROM students WHERE id = $student_id LIMIT 1")->fetch_assoc();

// NOTIFICATIONS
$notif_res   = $conn->query("SELECT COUNT(*) FROM notifications WHERE (recipient_type='all' OR (recipient_type='student' AND FIND_IN_SET($student_id,student_ids))) AND is_read=0");
$notif_count = $notif_res ? (int)$notif_res->fetch_row()[0] : 0;

// ASSIGNMENTS PENDING (bottom nav badge)
$assignments_pending = 0;
$assign_table = $conn->query("SHOW TABLES LIKE 'assignments'");
if ($assign_table && $assign_table->num_rows > 0) {
    $ar = $conn->query("SELECT COUNT(*) FROM assignments a JOIN enrollments e ON a.course_id=e.course_id WHERE e.student_id=$student_id AND a.due_date>NOW()");
    $assignments_pending = $ar ? (int)$ar->fetch_row()[0] : 0;
}

// CERTIFICATES
$cert_res = $conn->query("
    SELECT cert.*, c.title AS course_title
    FROM certificates cert
    LEFT JOIN courses c ON cert.course_id = c.id
    WHERE cert.student_id = $student_id
    ORDER BY cert.issued_at DESC
");
$certificates = [];
if ($cert_res) while ($row = $cert_res->fetch_assoc()) $certificates[] = $row;

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Certificates | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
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
  display: flex; flex-direction: column;
  -webkit-tap-highlight-color: transparent;
  line-height: 1.5;
}
::-webkit-scrollbar { width: 5px; height: 5px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--border); border-radius: 10px; }

/* ── MOBILE HEADER ── */
.mobile-header {
  display: none;
  background: var(--bg-card); border-bottom: 1px solid var(--border);
  height: 58px; padding: 0 16px;
  align-items: center; justify-content: space-between;
  position: sticky; top: 0; z-index: 50; flex-shrink: 0;
}
.notif-btn {
  position: relative; background: none; border: none; cursor: pointer;
  padding: 4px; color: var(--muted); text-decoration: none;
  display: inline-flex; align-items: center;
}
.notif-dot {
  position: absolute; top: 2px; right: 2px;
  width: 8px; height: 8px; background: var(--orange); border-radius: 50%; border: 2px solid #fff;
}

/* ── LAYOUT ── */
.app-layout { display: flex; flex: 1; overflow: hidden; }

/* ── SIDEBAR ── */
.sidebar {
  width: var(--sidebar-w); background: var(--bg-card); border-right: 1px solid var(--border);
  display: flex; flex-direction: column; flex-shrink: 0; overflow-y: auto;
}
.sidebar-brand { padding: 20px 20px 16px; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 10px; }
.sidebar-brand img { height: 32px; width: auto; object-fit: contain; }
.sidebar-student { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 10px; }
.student-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border); flex-shrink: 0; }
.student-name { font-size: 13px; font-weight: 600; color: var(--navy); line-height: 1.2; }
.student-id   { font-size: 10px; color: var(--light); margin-top: 2px; }
.sidebar-nav { flex: 1; padding: 12px; }
.nav-section-label {
  font-size: 9px; font-weight: 700; color: var(--light);
  text-transform: uppercase; letter-spacing: 0.8px; padding: 0 8px; margin: 14px 0 6px;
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
  display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 8px;
  font-size: 13px; font-weight: 500; color: var(--light); text-decoration: none; transition: background 0.15s, color 0.15s;
}
.sidebar-footer a:hover { background: #fef2f2; color: #dc2626; }

/* ── MAIN ── */
.main-content { flex: 1; overflow-y: auto; overflow-x: hidden; display: flex; flex-direction: column; }

/* ── TOPBAR ── */
.topbar {
  background: var(--bg-card); border-bottom: 1px solid var(--border);
  height: 60px; padding: 0 32px;
  display: flex; align-items: center; justify-content: space-between;
  flex-shrink: 0; position: sticky; top: 0; z-index: 40;
}
.topbar-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 18px; font-weight: 700; color: var(--navy); }
.topbar-right { display: flex; align-items: center; gap: 12px; }
.topbar-time { font-size: 12px; color: var(--light); background: var(--bg-soft); border: 1px solid var(--border); border-radius: 6px; padding: 5px 10px; }
.topbar-notif {
  position: relative; background: none; border: 1px solid var(--border); border-radius: 8px;
  width: 34px; height: 34px; display: flex; align-items: center; justify-content: center;
  cursor: pointer; color: var(--muted); text-decoration: none; transition: background 0.15s, border-color 0.15s;
}
.topbar-notif:hover { background: var(--bg-soft); border-color: var(--orange-border); color: var(--orange); }
.topbar-notif .dot { position: absolute; top: 6px; right: 6px; width: 7px; height: 7px; background: var(--orange); border-radius: 50%; border: 2px solid #fff; }

/* ── PAGE BODY ── */
.page-body {
  padding: 28px 32px 48px; max-width: 1200px; width: 100%;
  margin: 0 auto; display: flex; flex-direction: column; gap: 28px;
}

/* ── BANNER STRIP ── */
.banner-strip {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px;
  padding: 22px 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px;
  position: relative; overflow: hidden;
}
.banner-strip::after {
  content: ''; position: absolute; right: 0; top: 0; bottom: 0; width: 180px;
  background: linear-gradient(90deg, transparent, var(--orange-bg)); pointer-events: none;
}
.banner-icon {
  width: 46px; height: 46px; border-radius: 12px;
  background: var(--orange-bg); border: 1px solid var(--orange-border);
  display: flex; align-items: center; justify-content: center;
  font-size: 18px; color: var(--orange); flex-shrink: 0;
}
.banner-text h2 { font-family: 'IBM Plex Sans', sans-serif; font-size: 18px; font-weight: 700; color: var(--navy); margin-bottom: 4px; }
.banner-text p  { font-size: 12px; color: var(--muted); }
.banner-count {
  display: inline-flex; align-items: center; gap: 6px;
  background: var(--green-bg); border: 1px solid var(--green-border);
  border-radius: 100px; padding: 5px 14px;
  font-size: 12px; font-weight: 700; color: var(--green); flex-shrink: 0;
}

/* ── SECTION HEADER ── */
.section-head { display: flex; align-items: flex-end; justify-content: space-between; margin-bottom: 14px; }
.section-head h3 { font-family: 'IBM Plex Sans', sans-serif; font-size: 16px; font-weight: 700; color: var(--navy); }
.section-head p  { font-size: 11px; color: var(--light); margin-top: 2px; }

/* ── CERT GRID ── */
.cert-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }

/* ── CERT CARD ── */
.cert-card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px;
  overflow: hidden; display: flex; flex-direction: column;
  transition: box-shadow 0.2s, border-color 0.2s, transform 0.2s;
  position: relative;
}
.cert-card::before {
  content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, var(--orange), var(--green));
  opacity: 0; transition: opacity 0.2s;
}
.cert-card:hover { box-shadow: 0 8px 24px rgba(0,0,0,0.08); border-color: #d9e2ee; transform: translateY(-2px); }
.cert-card:hover::before { opacity: 1; }

/* ── CERT THUMBNAIL ── */
.cert-thumb {
  aspect-ratio: 16/9; background: var(--navy); position: relative; overflow: hidden;
}
.cert-thumb img { width: 100%; height: 100%; object-fit: cover; opacity: 0.85; transition: opacity 0.3s, transform 0.4s; }
.cert-card:hover .cert-thumb img { opacity: 1; transform: scale(1.03); }
.cert-thumb-empty {
  width: 100%; height: 100%; display: flex; flex-direction: column;
  align-items: center; justify-content: center; gap: 8px; color: #3a4256;
}
.cert-thumb-empty i { font-size: 32px; opacity: 0.25; }
.cert-thumb-empty span { font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; opacity: 0.3; }

.verified-badge {
  position: absolute; top: 12px; right: 12px;
  display: inline-flex; align-items: center; gap: 5px;
  background: var(--green); color: #fff;
  font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;
  padding: 4px 10px; border-radius: 100px;
  box-shadow: 0 2px 8px rgba(22,163,74,0.3);
}
.verified-badge i { font-size: 9px; }

/* ── CERT BODY ── */
.cert-body { padding: 20px; flex: 1; display: flex; flex-direction: column; gap: 14px; }

.cert-ref {
  font-size: 9px; font-weight: 700; color: var(--orange);
  text-transform: uppercase; letter-spacing: 0.8px;
}
.cert-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 15px; font-weight: 700; color: var(--navy); line-height: 1.35; margin-top: 3px; }
.cert-course { font-size: 11px; color: var(--light); margin-top: 2px; }

.cert-meta {
  display: flex; align-items: center; gap: 6px;
  font-size: 11px; color: var(--muted);
}
.cert-meta i { font-size: 11px; color: var(--light); }

.cert-footer {
  display: flex; align-items: center; justify-content: space-between;
  padding-top: 14px; border-top: 1px solid var(--border);
}
.cert-actions { display: flex; align-items: center; gap: 6px; }

.btn-icon {
  width: 32px; height: 32px; border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  background: var(--bg-soft); border: 1px solid var(--border);
  color: var(--light); cursor: pointer; text-decoration: none;
  transition: background 0.15s, color 0.15s, border-color 0.15s;
  font-size: 13px;
}
.btn-icon:hover { background: var(--orange-bg); border-color: var(--orange-border); color: var(--orange); }

.btn-download {
  display: inline-flex; align-items: center; gap: 6px;
  background: var(--navy); color: #fff;
  padding: 7px 14px; border-radius: 8px;
  font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;
  text-decoration: none; transition: background 0.15s, box-shadow 0.15s;
}
.btn-download:hover { background: var(--orange); box-shadow: 0 4px 12px rgba(249,115,22,0.25); }
.btn-download i { font-size: 10px; }

/* ── EMPTY STATE ── */
.empty-state {
  background: var(--bg-card); border: 1px dashed var(--border); border-radius: 12px;
  padding: 60px 20px; text-align: center; color: var(--light);
}
.empty-state i { font-size: 40px; opacity: 0.2; display: block; margin-bottom: 12px; }
.empty-state h3 { font-family: 'IBM Plex Sans', sans-serif; font-size: 15px; font-weight: 700; color: var(--navy); margin-bottom: 6px; }
.empty-state p  { font-size: 12px; }

/* ── BOTTOM NAV ── */
.bottom-nav {
  display: none; position: fixed; bottom: 0; left: 0; right: 0;
  background: var(--bg-card); border-top: 1px solid var(--border);
  padding-bottom: env(safe-area-inset-bottom,0px);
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
  .cert-grid     { grid-template-columns: 1fr; }
  .bottom-nav    { display: flex; flex-direction: column; }
}
</style>
</head>
<body>

<!-- ── MOBILE HEADER ── -->
<header class="mobile-header">
  <div style="display:flex;align-items:center;gap:10px;">
    <img src="../IN-LOGO.png" alt="Ionoxe" style="height:28px;width:auto;object-fit:contain;">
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
          $active = (basename($href) === $current) ? ' active' : '';
          echo '<a href="'.$href.'" class="nav-link'.$active.'">';
          echo '<i class="'.$icon.'"></i> '.$label;
          if ($badge > 0) echo '<span class="nav-badge">'.$badge.'</span>';
          echo '</a>';
      }
      nav_link('dashboard.php',   'fa-solid fa-house',           'Dashboard',    $current_page);
      nav_link('mycourses.php',   'fa-solid fa-book-open',       'My Courses',   $current_page);
      nav_link('attendance.php',  'fa-solid fa-calendar-check',  'Attendance',   $current_page);
      nav_link('assignments.php', 'fa-solid fa-file-lines',      'Assignments',  $current_page, $assignments_pending);
      nav_link('quizzes.php',     'fa-solid fa-circle-question', 'Quizzes',      $current_page);
      ?>
      <div class="nav-section-label">Resources</div>
      <?php
      nav_link('certificates.php',  'fa-solid fa-certificate',  'Certificates',  $current_page);
      nav_link('internship.php',    'fa-solid fa-briefcase',    'Job Board',     $current_page);
      nav_link('notifications.php', 'fa-regular fa-bell',       'Notifications', $current_page, $notif_count);
      nav_link('profile.php',       'fa-regular fa-user',       'Profile',       $current_page);
      ?>
    </nav>

    <div class="sidebar-footer">
      <a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
    </div>
  </aside>

  <!-- ── MAIN ── -->
  <main class="main-content">

    <div class="topbar">
      <span class="topbar-title">My Certificates</span>
      <div class="topbar-right">
        <span class="topbar-time" id="live-time"></span>
        <a href="notifications.php" class="topbar-notif" aria-label="Notifications">
          <i class="fa-regular fa-bell" style="font-size:14px;"></i>
          <?php if ($notif_count > 0): ?><span class="dot"></span><?php endif; ?>
        </a>
      </div>
    </div>

    <div class="page-body">

      <!-- ── BANNER ── -->
      <div class="banner-strip">
        <div style="display:flex;align-items:center;gap:16px;">
          <div class="banner-icon"><i class="fa-solid fa-award"></i></div>
          <div class="banner-text">
            <h2>Professional Credentials</h2>
            <p>Access and share your verified course completion certificates.</p>
          </div>
        </div>
        <?php if (!empty($certificates)): ?>
        <span class="banner-count">
          <i class="fa-solid fa-circle-check" style="font-size:11px;"></i>
          <?= count($certificates) ?> Certificate<?= count($certificates) !== 1 ? 's' : '' ?>
        </span>
        <?php endif; ?>
      </div>

      <!-- ── GRID ── -->
      <?php if (empty($certificates)): ?>
        <div class="empty-state">
          <i class="fa-solid fa-certificate"></i>
          <h3>No Certificates Yet</h3>
          <p>Complete your courses and assessments to earn verified certificates.</p>
        </div>

      <?php else: ?>
        <section>
          <div class="section-head">
            <div>
              <h3>Issued Certificates</h3>
              <p>Click download to save or share to send your credential</p>
            </div>
          </div>

          <div class="cert-grid">
            <?php foreach ($certificates as $cert):
              $c_name = $cert['certificate_name'] ?: $cert['course_title'];
            ?>
            <div class="cert-card">

              <!-- Thumbnail -->
              <div class="cert-thumb">
                <?php if (!empty($cert['image_url'])): ?>
                  <img src="<?= esc($cert['image_url']) ?>" alt="<?= esc($c_name) ?>">
                <?php else: ?>
                  <div class="cert-thumb-empty">
                    <i class="fa-regular fa-file-certificate"></i>
                    <span>No Preview</span>
                  </div>
                <?php endif; ?>
                <span class="verified-badge">
                  <i class="fa-solid fa-circle-check"></i> Verified
                </span>
              </div>

              <!-- Body -->
              <div class="cert-body">
                <div>
                  <div class="cert-ref">Ref ID: <?= esc($cert['certificate_id']) ?></div>
                  <div class="cert-title"><?= esc($c_name) ?></div>
                  <?php if (!empty($cert['course_title'])): ?>
                    <div class="cert-course"><?= esc($cert['course_title']) ?></div>
                  <?php endif; ?>
                </div>

                <div class="cert-meta">
                  <i class="fa-regular fa-calendar"></i>
                  Issued <?= date('d M Y', strtotime($cert['issued_at'])) ?>
                </div>

                <div class="cert-footer">
                  <div class="cert-actions">
                    <!-- Share -->
                    <button
                      class="btn-icon"
                      onclick="shareCert('<?= esc($cert['certificate_id']) ?>', '<?= esc(addslashes($c_name)) ?>')"
                      title="Share">
                      <i class="fa-solid fa-share-nodes"></i>
                    </button>
                    <!-- View full screen -->
                    <?php if (!empty($cert['image_url'])): ?>
                    <a href="<?= esc($cert['image_url']) ?>" target="_blank" rel="noopener noreferrer"
                       class="btn-icon" title="View Full Screen">
                      <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    </a>
                    <?php endif; ?>
                  </div>

                  <?php if (!empty($cert['image_url'])): ?>
                  <a href="<?= esc($cert['image_url']) ?>" download class="btn-download">
                    <i class="fa-solid fa-download"></i> Download
                  </a>
                  <?php endif; ?>
                </div>
              </div>

            </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

    </div><!-- /page-body -->
  </main>

</div><!-- /app-layout -->

<!-- ── BOTTOM NAV ── -->
<?php
$bnav_map = [
  'dashboard.php'   => 0,
  'mycourses.php'   => 1,
  'assignments.php' => 2,
  'quizzes.php'     => 2,
  'internship.php'  => 3,
  'jobs.php'        => 3,
  'profile.php'     => 4,
  'notifications.php' => 4,
  'certificates.php'  => 4,
];
$active_tab = $bnav_map[$current_page] ?? -1;
?>
<nav class="bottom-nav" aria-label="Main navigation">
  <div class="bottom-nav-inner">
    <a href="dashboard.php"   class="bnav-item <?= $active_tab===0?'active':'' ?>"><i class="fa-solid fa-house"></i><span>Home</span></a>
    <a href="mycourses.php"   class="bnav-item <?= $active_tab===1?'active':'' ?>"><i class="fa-solid fa-book-open"></i><span>Courses</span></a>
    <a href="assignments.php" class="bnav-item <?= $active_tab===2?'active':'' ?>">
      <i class="fa-solid fa-file-lines"></i><span>Tasks</span>
      <?php if ($assignments_pending > 0): ?>
        <span class="bnav-badge"><?= $assignments_pending > 9 ? '9+' : $assignments_pending ?></span>
      <?php endif; ?>
    </a>
    <a href="jobs.php"    class="bnav-item <?= $active_tab===3?'active':'' ?>"><i class="fa-solid fa-briefcase"></i><span>Jobs</span></a>
    <a href="profile.php" class="bnav-item <?= $active_tab===4?'active':'' ?>"><i class="fa-regular fa-user"></i><span>Profile</span></a>
  </div>
</nav>

<script>
// Live clock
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

// Share
function shareCert(id, name) {
    var verifyUrl = 'https://ionox.in/verify';
    var shareText = name + '\nView my professional certificate from IoNoxe Tech Solutions.\n\nCertificate ID: ' + id + '\n\nURL: ';
    if (navigator.share) {
        navigator.share({ title: 'Professional Certificate | IoNoxe', text: shareText + verifyUrl, url: verifyUrl })
            .catch(function(err) { console.log('Share cancelled', err); });
    } else {
        var ta = document.createElement('textarea');
        ta.value = shareText + verifyUrl;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        alert('Certificate details and verification link copied to clipboard!');
    }
}
</script>

</body>
</html>