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

function esc($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}

//
// ──────────────────────────────────────────────────────────
// STUDENT DETAILS
// ──────────────────────────────────────────────────────────
//

$student_res = $conn->query("
    SELECT * 
    FROM students 
    WHERE id = $student_id 
    LIMIT 1
");

if (!$student_res || $student_res->num_rows === 0) {
    die("Student not found.");
}

$student = $student_res->fetch_assoc();

//
// ──────────────────────────────────────────────────────────
// NOTIFICATION COUNT
// ──────────────────────────────────────────────────────────
//

$notif_count = 0;

$nr = $conn->query("
    SELECT COUNT(*)
    FROM notifications
    WHERE
    (
        recipient_type = 'all'
        OR
        (
            recipient_type = 'student'
            AND FIND_IN_SET($student_id, student_ids)
        )
    )
    AND is_read = 0
");

if ($nr) {
    $notif_count = (int)$nr->fetch_row()[0];
}

//
// ──────────────────────────────────────────────────────────
// ASSIGNMENT PENDING COUNT (BATCH WISE)
// ──────────────────────────────────────────────────────────
//

$assignments_pending = 0;

$at = $conn->query("SHOW TABLES LIKE 'assignments'");

if ($at && $at->num_rows > 0) {

    $apr = $conn->query("
        SELECT COUNT(*)

        FROM assignments a

        INNER JOIN enrollments e
            ON a.course_id = e.course_id
            AND a.batch_id = e.batch_id

        WHERE e.student_id = $student_id
        AND a.due_date > NOW()
    ");

    if ($apr) {
        $assignments_pending = (int)$apr->fetch_row()[0];
    }
}

//
// ──────────────────────────────────────────────────────────
// SAFE COLUMN CHECKER
// ──────────────────────────────────────────────────────────
//

function col_exists($conn, $table, $col) {

    $r = $conn->query("
        SHOW COLUMNS 
        FROM `$table`
        LIKE '$col'
    ");

    return ($r && $r->num_rows > 0);
}

//
// ──────────────────────────────────────────────────────────
// QUESTION TYPE DETECTOR
// ──────────────────────────────────────────────────────────
//

function get_assignment_question_type($conn, $assignment_id) {

    $aid = intval($assignment_id);

    $tbl = $conn->query("
        SHOW TABLES LIKE 'assignment_questions'
    ");

    if (!$tbl || $tbl->num_rows === 0) {
        return null;
    }

    $r = $conn->query("
        SELECT type
        FROM assignment_questions
        WHERE assignment_id = $aid
        LIMIT 1
    ");

    if ($r && $r->num_rows > 0) {

        $row = $r->fetch_assoc();

        return strtolower(trim($row['type'] ?? 'mcq'));
    }

    return null;
}

//
// ──────────────────────────────────────────────────────────
// FETCH ASSIGNMENTS (BATCH WISE)
// ──────────────────────────────────────────────────────────
//

$mcq_list  = [];
$proj_list = [];

$tbl_check = $conn->query("
    SHOW TABLES LIKE 'assignments'
");

if ($tbl_check && $tbl_check->num_rows > 0) {

    $has_scheduled = col_exists($conn, 'assignments', 'schedule_time');
    $has_type      = col_exists($conn, 'assignments', 'type');
    $has_file_url  = col_exists($conn, 'assignments', 'file_url');
    $has_desc      = col_exists($conn, 'assignments', 'description');

    $has_file_path = col_exists(
        $conn,
        'assignment_results',
        'file_path'
    );

    $sel_scheduled = $has_scheduled
        ? "a.schedule_time AS scheduled_at"
        : "NULL AS scheduled_at";

    $sel_type = $has_type
        ? "a.type"
        : "NULL AS type";

    $sel_file_url = $has_file_url
        ? "a.file_url"
        : "NULL AS file_url";

    $sel_desc = $has_desc
        ? "a.description"
        : "NULL AS description";

    $sel_file_path = $has_file_path
        ? "ar.file_path"
        : "NULL AS file_path";

    //
    // MAIN QUERY
    //

    $sql = "

        SELECT

            a.id,
            a.title,
            a.due_date,
            a.total_marks,
            a.batch_id,

            $sel_scheduled,
            $sel_type,
            $sel_file_url,
            $sel_desc,

            c.title AS course_name,

            ar.obtained_marks,
            ar.submitted_at,

            $sel_file_path

        FROM enrollments e

        INNER JOIN assignments a
            ON a.course_id = e.course_id
            AND a.batch_id = e.batch_id

        INNER JOIN courses c
            ON c.id = a.course_id

        LEFT JOIN assignment_results ar
            ON ar.assignment_id = a.id
            AND ar.student_id = e.student_id

        WHERE e.student_id = ?

        GROUP BY a.id

        ORDER BY a.id DESC
    ";

    $stmt = $conn->prepare($sql);

    if ($stmt) {

        $stmt->bind_param("i", $student_id);

        $stmt->execute();

        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {

            $q_type = get_assignment_question_type(
                $conn,
                $row['id']
            );

            if ($q_type !== null) {

                if ($q_type === 'descriptive') {

                    $row['resolved_type'] = 'project';

                    $proj_list[] = $row;

                } else {

                    $row['resolved_type'] = 'mcq';

                    $mcq_list[] = $row;
                }

            } else {

                $fallback = strtolower(
                    trim($row['type'] ?? 'mcq')
                );

                if (
                    $fallback === 'project'
                    ||
                    $fallback === 'descriptive'
                ) {

                    $row['resolved_type'] = 'project';

                    $proj_list[] = $row;

                } else {

                    $row['resolved_type'] = 'mcq';

                    $mcq_list[] = $row;
                }
            }
        }

        $stmt->close();
    }
}

//
// ──────────────────────────────────────────────────────────
// CARD STATUS
// ──────────────────────────────────────────────────────────
//

function card_state(array $row): string {

    $now = time();

    $sched_ts = (
        !empty($row['scheduled_at'])
        &&
        $row['scheduled_at'] !== '0000-00-00 00:00:00'
    )
        ? strtotime($row['scheduled_at'])
        : null;

    $due_ts = (
        !empty($row['due_date'])
        &&
        $row['due_date'] !== '0000-00-00 00:00:00'
    )
        ? strtotime($row['due_date'])
        : null;

    //
    // SUBMITTED
    //

    if (!empty($row['submitted_at'])) {
        return 'submitted';
    }

    //
    // LOCKED
    //

    if ($sched_ts !== null && $sched_ts > $now) {

        $diff = $sched_ts - $now;

        return ($diff > 86400)
            ? 'locked'
            : 'countdown';
    }

    //
    // EXPIRED
    //

    if ($due_ts !== null && $due_ts < $now) {
        return 'overdue';
    }

    //
    // OPEN
    //

    return 'open';
}

//
// ──────────────────────────────────────────────────────────
// SUMMARY
// ──────────────────────────────────────────────────────────
//

$all_items = array_merge($mcq_list, $proj_list);

$total_n     = count($all_items);
$submitted_n = 0;
$open_n      = 0;
$overdue_n   = 0;

foreach ($all_items as $r) {

    $s = card_state($r);

    if ($s === 'submitted') {

        $submitted_n++;

    } elseif ($s === 'open') {

        $open_n++;

    } elseif ($s === 'overdue') {

        $overdue_n++;
    }
}

//
// ──────────────────────────────────────────────────────────
// NAVIGATION HELPER
// ──────────────────────────────────────────────────────────
//

$current_page = basename($_SERVER['PHP_SELF']);

function nav_link(
    $href,
    $icon,
    $label,
    $cur,
    $badge = 0
) {

    $active = (
        basename($href) === $cur
    )
        ? ' active'
        : '';

    echo "
        <a href='$href' class='nav-link$active'>
            <i class='$icon'></i>
            $label
    ";

    if ($badge > 0) {
        echo "<span class='nav-badge'>$badge</span>";
    }

    echo "</a>";
}

//
// ──────────────────────────────────────────────────────────
// STATUS CHIP
// ──────────────────────────────────────────────────────────
//

$chip_map = [

    'open' => [
        'chip-open',
        'dot-orange',
        'Live Now'
    ],

    'submitted' => [
        'chip-submitted',
        'dot-green',
        'Submitted'
    ],

    'overdue' => [
        'chip-overdue',
        'dot-red',
        'Expired'
    ],

    'locked' => [
        'chip-locked',
        'dot-gray',
        'Locked'
    ],

    'countdown' => [
        'chip-countdown',
        'dot-amber',
        'Opening Soon'
    ]
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Assignments &amp; Projects | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ══ TOKENS ══ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --orange:#f97316;--orange-dark:#ea580c;
  --orange-bg:#fff7ed;--orange-border:rgba(249,115,22,.2);
  --green:#16a34a;--green-dark:#15803d;
  --green-bg:#f0fdf4;--green-border:rgba(22,163,74,.18);
  --cyan:#0891b2;--cyan-bg:#f0f9ff;
  --red:#dc2626;--red-bg:#fef2f2;--red-border:rgba(220,38,38,.18);
  --amber:#d97706;--amber-bg:#fffbeb;--amber-border:rgba(217,119,6,.2);
  --purple:#7c3aed;--purple-bg:#f5f3ff;--purple-border:rgba(124,58,237,.2);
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

/* ── mobile header ── */
.mobile-header{display:none;background:var(--bg-card);border-bottom:1px solid var(--border);
  height:58px;padding:0 16px;align-items:center;justify-content:space-between;
  position:sticky;top:0;z-index:50;flex-shrink:0}
.mobile-header img.logo{height:28px;object-fit:contain}
.notif-btn{position:relative;background:none;border:none;cursor:pointer;
  padding:4px;color:var(--muted);text-decoration:none;display:inline-flex;align-items:center}
.notif-dot{position:absolute;top:2px;right:2px;width:8px;height:8px;
  background:var(--orange);border-radius:50%;border:2px solid #fff}

/* ── layout ── */
.app-layout{display:flex;flex:1;overflow:hidden}

/* ── sidebar ── */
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

/* ── main ── */
.main-content{flex:1;overflow-y:auto;overflow-x:hidden;display:flex;flex-direction:column}

/* ── topbar ── */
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

/* ── page body ── */
.page-body{padding:28px 32px 48px;max-width:1200px;width:100%;margin:0 auto;
  display:flex;flex-direction:column;gap:24px}

/* ── title strip ── */
.title-strip{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  padding:22px 24px;display:flex;align-items:center;justify-content:space-between;
  gap:16px;position:relative;overflow:hidden}
.title-strip::after{content:'';position:absolute;right:0;top:0;bottom:0;width:200px;
  background:linear-gradient(90deg,transparent,var(--orange-bg));pointer-events:none}
.title-strip h2{font-family:'IBM Plex Sans',sans-serif;font-size:20px;font-weight:700;
  color:var(--navy);margin-bottom:4px}
.title-strip p{font-size:13px;color:var(--muted)}
.strip-badges{display:flex;gap:8px;flex-wrap:wrap;flex-shrink:0}
.strip-badge{display:inline-flex;align-items:center;gap:6px;border-radius:100px;
  padding:5px 12px;font-size:11px;font-weight:600}

/* ── stats ── */
.stats-row{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
.stat-card{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;
  padding:18px 20px;display:flex;align-items:center;gap:14px;
  transition:box-shadow .2s,border-color .2s,transform .18s}
.stat-card:hover{box-shadow:0 4px 18px rgba(0,0,0,.07);border-color:#d9e2ee;transform:translateY(-1px)}
.stat-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;
  justify-content:center;font-size:16px;flex-shrink:0}
.si-orange{background:var(--orange-bg);color:var(--orange);border:1px solid var(--orange-border)}
.si-green {background:var(--green-bg); color:var(--green); border:1px solid var(--green-border)}
.si-cyan  {background:var(--cyan-bg);  color:var(--cyan);  border:1px solid rgba(8,145,178,.15)}
.si-red   {background:var(--red-bg);   color:var(--red);   border:1px solid var(--red-border)}
.stat-val{font-family:'IBM Plex Sans',sans-serif;font-size:24px;font-weight:700;
  color:var(--navy);line-height:1}
.stat-lbl{font-size:11px;color:var(--light);margin-top:3px;font-weight:500}

/* ── tab bar ── */
.tab-bar{display:flex;gap:4px;background:var(--bg-soft);border:1px solid var(--border);
  border-radius:10px;padding:4px;width:fit-content}
.tab-btn{display:flex;align-items:center;gap:7px;padding:9px 20px;border-radius:7px;
  font-size:13px;font-weight:600;color:var(--muted);cursor:pointer;border:none;
  background:none;transition:background .15s,color .15s,box-shadow .15s;white-space:nowrap;
  font-family:'Inter',sans-serif}
.tab-btn i{font-size:12px}
.tab-count{background:var(--border);color:var(--muted);font-size:9px;font-weight:700;
  padding:2px 6px;border-radius:100px;line-height:1.4;transition:background .15s,color .15s}
.tab-btn.active{background:var(--bg-card);box-shadow:0 1px 4px rgba(0,0,0,.08)}
.tab-btn.active.t-assign{color:var(--orange)}
.tab-btn.active.t-assign .tab-count{background:var(--orange-bg);color:var(--orange)}
.tab-btn.active.t-proj{color:var(--purple)}
.tab-btn.active.t-proj .tab-count{background:var(--purple-bg);color:var(--purple)}

/* ── logic notice ── */
.logic-notice{
  background:var(--bg-soft);border:1px solid var(--border);
  border-radius:10px;padding:12px 16px;
  display:flex;align-items:flex-start;gap:10px;font-size:12px;color:var(--muted)
}
.logic-notice i{font-size:13px;color:var(--orange);margin-top:1px;flex-shrink:0}
.logic-notice strong{color:var(--navy)}

/* ── section header ── */
.sec-head{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:18px}
.sec-head h3{font-family:'IBM Plex Sans',sans-serif;font-size:16px;font-weight:700;color:var(--navy)}
.sec-head p{font-size:11px;color:var(--light);margin-top:2px}

/* ── tab panels ── */
.tab-panel{display:none}
.tab-panel.active{display:block}

/* ── cards grid ── */
.cards-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px}

/* ── item card ── */
.item-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  display:flex;flex-direction:column;overflow:hidden;position:relative;
  transition:box-shadow .2s,border-color .2s,transform .2s}
.item-card:hover{box-shadow:0 6px 22px rgba(0,0,0,.08);border-color:#d9e2ee;transform:translateY(-2px)}
.item-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px}
.s-open::before     {background:linear-gradient(90deg,var(--orange),var(--green))}
.s-submitted::before{background:var(--green)}
.s-overdue::before  {background:var(--red)}
.s-overdue          {background:#fff8f8;border-color:rgba(220,38,38,.15)!important}
.s-locked::before   {background:var(--border)}
.s-countdown::before{background:linear-gradient(90deg,var(--orange),var(--amber));animation:shimmer 2s ease infinite}
@keyframes shimmer{0%,100%{opacity:1}50%{opacity:.4}}

/* NEW badge */
.new-badge{
  position:absolute;top:10px;left:50%;transform:translateX(-50%);
  background:var(--green);color:#fff;font-size:8px;font-weight:800;
  padding:2px 8px;border-radius:100px;letter-spacing:.06em;text-transform:uppercase;
  pointer-events:none;z-index:4;white-space:nowrap;box-shadow:0 2px 6px rgba(22,163,74,.3);
}

/* ── lock overlay ── */
.lock-overlay{position:absolute;inset:0;background:rgba(248,249,252,.88);
  backdrop-filter:blur(3px);border-radius:14px;display:flex;flex-direction:column;
  align-items:center;justify-content:center;gap:10px;z-index:5;pointer-events:none}
.lock-icon{width:54px;height:54px;border-radius:50%;background:var(--bg-card);
  border:2px solid var(--border);display:flex;align-items:center;justify-content:center;
  color:var(--light);font-size:20px;box-shadow:0 4px 12px rgba(0,0,0,.08)}
.lock-label{font-size:11px;font-weight:600;color:var(--muted)}
.lock-date-line{text-align:center}
.lock-date{font-size:12px;font-weight:700;color:var(--orange);display:block}
.lock-sub{font-size:10px;color:var(--light);margin-top:2px;display:block}

/* expired overlay removed — state shown only in footer */

/* ── card parts ── */
.card-top{padding:18px 18px 0;display:flex;align-items:flex-start;
  justify-content:space-between;gap:8px}
.course-tag{font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;
  border-radius:100px;padding:3px 9px;white-space:nowrap;overflow:hidden;
  text-overflow:ellipsis;max-width:180px}
.ct-assign{color:var(--orange);background:var(--orange-bg);border:1px solid var(--orange-border)}
.ct-proj  {color:var(--purple);background:var(--purple-bg);border:1px solid var(--purple-border)}

/* state chip */
.state-chip{display:inline-flex;align-items:center;gap:4px;font-size:9px;font-weight:700;
  padding:3px 9px;border-radius:100px;text-transform:uppercase;letter-spacing:.4px;
  white-space:nowrap;flex-shrink:0}
.chip-open     {background:var(--orange-bg);color:var(--orange);border:1px solid var(--orange-border)}
.chip-submitted{background:var(--green-bg); color:var(--green); border:1px solid var(--green-border)}
.chip-overdue  {background:var(--red-bg);   color:var(--red);   border:1px solid var(--red-border)}
.chip-locked   {background:var(--bg-soft);  color:var(--light); border:1px solid var(--border)}
.chip-countdown{background:var(--amber-bg); color:var(--amber); border:1px solid var(--amber-border)}
.chip-dot{width:5px;height:5px;border-radius:50%;flex-shrink:0}
.dot-orange{background:var(--orange)}
.dot-green {background:var(--green);animation:blink 1.2s ease infinite}
.dot-red   {background:var(--red)}
.dot-gray  {background:var(--light)}
.dot-amber {background:var(--amber);animation:blink .8s ease infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.2}}

.card-body{padding:14px 18px 16px;flex:1;display:flex;flex-direction:column}
.card-title{font-family:'IBM Plex Sans',sans-serif;font-size:14px;font-weight:700;
  color:var(--navy);line-height:1.35;margin-bottom:6px}
.card-desc{font-size:11.5px;color:var(--light);line-height:1.65;flex:1;margin-bottom:14px;
  display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.card-meta{display:flex;align-items:center;gap:14px;font-size:11px;color:var(--muted);flex-wrap:wrap}
.card-meta span{display:flex;align-items:center;gap:5px}
.card-meta i{font-size:10px;color:var(--light)}

/* schedule info row */
.schedule-row{display:flex;align-items:center;gap:6px;margin-top:10px;font-size:11px;
  color:var(--muted);background:var(--bg-soft);border:1px solid var(--border);
  border-radius:8px;padding:7px 10px}
.schedule-row i{font-size:11px;color:var(--orange)}
.schedule-row.expired-row{border-color:var(--red-border);background:var(--red-bg)}
.schedule-row.expired-row i{color:var(--red)}

/* question type line */
.q-type-row{display:flex;align-items:center;gap:6px;margin-top:10px;font-size:11px;
  color:var(--muted);background:var(--bg-soft);border:1px solid var(--border);
  border-radius:8px;padding:7px 10px}
.q-type-row i{font-size:11px;color:var(--orange)}
.q-type-row.desc{border-color:var(--purple-border);background:var(--purple-bg)}
.q-type-row.desc i{color:var(--purple)}

/* score bar */
.score-wrap{margin-top:12px}
.score-labels{display:flex;justify-content:space-between;font-size:10px;font-weight:700;margin-bottom:5px}
.score-labels .sl{color:var(--light)}
.score-labels .sv{color:var(--green)}
.score-track{height:5px;background:var(--border);border-radius:100px;overflow:hidden}
.score-fill{height:100%;border-radius:100px;background:linear-gradient(90deg,var(--green),#4ade80);
  transition:width .6s ease}

/* info box */
.info-box{margin-top:12px;padding:10px 12px;border-radius:8px;
  display:flex;align-items:center;gap:8px}
.ib-green{background:var(--green-bg);border:1px solid var(--green-border)}
.ib-cyan {background:var(--cyan-bg); border:1px solid rgba(8,145,178,.15)}
.info-box i{font-size:14px;flex-shrink:0}
.ib-body .ib-title{font-size:11px;font-weight:700;line-height:1.2}
.ib-body .ib-sub  {font-size:10px;color:var(--light);margin-top:1px}
.ib-link{margin-left:auto;font-size:10px;font-weight:700;text-decoration:none;
  display:flex;align-items:center;gap:4px}

/* countdown banner */
.cd-banner{background:var(--amber-bg);border-top:1px solid var(--amber-border);
  padding:10px 18px;display:flex;align-items:center;gap:10px}
.cd-banner>i{color:var(--amber);font-size:12px}
.cd-lbl{font-size:11px;font-weight:600;color:#92400e}
.cd-timer{margin-left:auto;display:flex;gap:5px}
.cd-seg{display:flex;flex-direction:column;align-items:center;background:var(--bg-card);
  border:1px solid var(--amber-border);border-radius:6px;padding:4px 8px;min-width:34px}
.cd-num{font-family:'IBM Plex Sans',sans-serif;font-size:13px;font-weight:700;
  color:var(--amber);line-height:1}
.cd-unit{font-size:7.5px;font-weight:700;color:var(--amber);opacity:.65;
  text-transform:uppercase;letter-spacing:.4px;margin-top:1px}

/* card footer */
.card-footer{padding:12px 18px 16px;border-top:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between;gap:10px}
.btn-act{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;
  border-radius:8px;font-size:12px;font-weight:700;text-decoration:none;
  border:none;cursor:pointer;transition:background .15s,box-shadow .15s;
  white-space:nowrap;font-family:'Inter',sans-serif}
.btn-act i{font-size:11px}
.btn-orange {background:var(--orange);color:#fff;box-shadow:0 3px 10px rgba(249,115,22,.2)}
.btn-orange:hover{background:var(--orange-dark);box-shadow:0 4px 14px rgba(249,115,22,.3)}
.btn-green  {background:var(--green); color:#fff;box-shadow:0 3px 10px rgba(22,163,74,.2)}
.btn-green:hover{background:var(--green-dark)}
.btn-purple {background:var(--purple);color:#fff;box-shadow:0 3px 10px rgba(124,58,237,.2)}
.btn-purple:hover{background:#6d28d9}
.btn-ghost  {background:var(--bg-soft);color:var(--light);border:1px solid var(--border);cursor:default}
.btn-danger {background:var(--red-bg);color:var(--red);border:1px solid var(--red-border);cursor:default}
.btn-view-expired{background:var(--bg-soft);color:var(--muted);border:1px solid var(--border);
  transition:background .15s,color .15s,border-color .15s}
.btn-view-expired:hover{background:var(--navy);color:#fff;border-color:var(--navy)}

/* Due date completed — left side of expired footer */
.due-completed{display:flex;flex-direction:column;gap:3px}
.due-completed-label{display:flex;align-items:center;gap:5px;font-size:11px;
  font-weight:700;color:var(--red)}
.due-completed-label i{font-size:10px}
.due-completed-date{font-size:10px;color:var(--light);padding-left:15px;font-weight:500}
.marks-info{display:flex;flex-direction:column;align-items:flex-end}
.marks-val{font-family:'IBM Plex Sans',sans-serif;font-size:15px;font-weight:700;
  color:var(--navy);line-height:1}
.marks-lbl{font-size:9.5px;color:var(--light);font-weight:500;margin-top:2px}
.foot-note{font-size:11px;color:var(--light);display:flex;align-items:center;gap:5px}
.foot-note.danger{color:var(--red);font-weight:600}
.foot-note.live{color:var(--green);font-weight:600}
.foot-note i{font-size:10px}

/* empty state */
.empty-state{grid-column:1/-1;background:var(--bg-card);border:1px dashed var(--border);
  border-radius:14px;padding:52px;text-align:center}
.empty-state i{font-size:38px;color:var(--border);display:block;margin-bottom:14px}
.empty-state h4{font-family:'IBM Plex Sans',sans-serif;font-size:15px;font-weight:700;
  color:var(--navy);margin-bottom:6px}
.empty-state p{font-size:13px;color:var(--light)}

/* bottom nav */
.bottom-nav{display:none;position:fixed;bottom:0;left:0;right:0;background:var(--bg-card);
  border-top:1px solid var(--border);padding-bottom:env(safe-area-inset-bottom,0px);
  z-index:60;box-shadow:0 -4px 20px rgba(0,0,0,.06)}
.bnav-inner{display:flex;height:var(--bnav-h)}
.bnav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;
  gap:4px;text-decoration:none;padding:8px 4px;font-size:9.5px;font-weight:600;
  color:var(--light);text-transform:uppercase;letter-spacing:.4px;transition:color .15s;
  position:relative;-webkit-tap-highlight-color:transparent;cursor:pointer}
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
  .mobile-header{display:flex}
  .sidebar{display:none}
  .topbar{display:none}
  .page-body{padding:16px 16px calc(var(--bnav-h) + env(safe-area-inset-bottom,0px) + 24px)}
  .stats-row{grid-template-columns:repeat(2,1fr);gap:8px}
  .stat-card{padding:14px 12px;gap:10px}
  .stat-icon{width:34px;height:34px;font-size:13px;border-radius:8px}
  .stat-val{font-size:20px}
  .bottom-nav{display:flex;flex-direction:column}
  .cards-grid{grid-template-columns:1fr}
  .title-strip{flex-direction:column;align-items:flex-start}
}
@media(max-width:600px){
  .stats-row{gap:6px}
  .stat-lbl{font-size:9.5px}
  .stat-val{font-size:18px}
  .stat-icon{width:30px;height:30px;font-size:12px}
  .stat-card{gap:8px;padding:12px 10px}
  .tab-btn{padding:9px 14px;font-size:12px}
}
</style>
</head>
<body>

<!-- ══ MOBILE HEADER ══ -->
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
    <span class="topbar-title">Assignments &amp; Projects</span>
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
        <h2>Assignments &amp; Projects</h2>
        <p>Sorted newest first &middot; Schedule-gated &middot; Auto-expires after due date</p>
      </div>
      <div class="strip-badges">
        <span class="strip-badge" style="background:var(--orange-bg);color:var(--orange);border:1px solid var(--orange-border);">
          <i class="fa-solid fa-list-ol" style="font-size:10px;"></i>
          <?=count($mcq_list)?> MCQ<?=count($mcq_list)!=1?'s':''?>
        </span>
        <span class="strip-badge" style="background:var(--purple-bg);color:var(--purple);border:1px solid var(--purple-border);">
          <i class="fa-solid fa-pen-nib" style="font-size:10px;"></i>
          <?=count($proj_list)?> Descriptive<?=count($proj_list)!=1?'s':''?>
        </span>
      </div>
    </div>

    <!-- NOTICE -->
    <div class="logic-notice">
      <i class="fa-solid fa-circle-info"></i>
      <div>
        <strong>How it works:</strong>
        Cards are <strong>Locked</strong> until <code>schedule_time</code> arrives.
        Once live, they stay <strong>Open</strong> until <code>due_date</code> passes — then they become <strong>Expired</strong> and stop accepting responses.
        Submitted work is always visible.
      </div>
    </div>

    <!-- STATS -->
    <div class="stats-row">
      <div class="stat-card">
        <div class="stat-icon si-orange"><i class="fa-solid fa-list-check"></i></div>
        <div><div class="stat-val"><?=$total_n?></div><div class="stat-lbl">Total Tasks</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-green"><i class="fa-solid fa-circle-check"></i></div>
        <div><div class="stat-val"><?=$submitted_n?></div><div class="stat-lbl">Submitted</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-cyan"><i class="fa-solid fa-bolt"></i></div>
        <div><div class="stat-val"><?=$open_n?></div><div class="stat-lbl">Live Now</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-red"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <div><div class="stat-val"><?=$overdue_n?></div><div class="stat-lbl">Expired</div></div>
      </div>
    </div>

    <!-- TAB BAR -->
    <div class="tab-bar" role="tablist">
      <button class="tab-btn t-assign active" role="tab" aria-selected="true"
              aria-controls="panel-assign" onclick="switchTab('assign',this)">
        <i class="fa-solid fa-list-ol"></i>
        Assignments (MCQ)
        <span class="tab-count"><?=count($mcq_list)?></span>
      </button>
      <button class="tab-btn t-proj" role="tab" aria-selected="false"
              aria-controls="panel-proj" onclick="switchTab('proj',this)">
        <i class="fa-solid fa-pen-nib"></i>
        Projects (Descriptive)
        <span class="tab-count"><?=count($proj_list)?></span>
      </button>
    </div>

    <!-- ══ ASSIGNMENTS PANEL (MCQ) ══ -->
    <div class="tab-panel active" id="panel-assign">
      <div class="sec-head">
        <div>
          <h3>MCQ Assignments</h3>
          <p>Attempt directly in the portal — newest first</p>
        </div>
      </div>
      <div class="cards-grid">
      <?php if(empty($mcq_list)):?>
        <div class="empty-state">
          <i class="fa-solid fa-list-ol"></i>
          <h4>No MCQ Assignments Yet</h4>
          <p>When your instructor posts MCQ-type questions, they'll appear here automatically.</p>
        </div>
      <?php else:
        foreach($mcq_list as $idx => $a):
          $st       = card_state($a);
          $sched_ts = (!empty($a['scheduled_at']) && $a['scheduled_at'] !== '0000-00-00 00:00:00') ? strtotime($a['scheduled_at']) : null;
          $due_ts   = (!empty($a['due_date'])     && $a['due_date']     !== '0000-00-00 00:00:00') ? strtotime($a['due_date'])     : null;
          $pct      = ($a['total_marks']>0 && $st==='submitted') ? round(($a['obtained_marks']/$a['total_marks'])*100) : 0;
          list($cclass,$cdot,$clabel) = $chip_map[$st];
          $cd_id  = 'cda'.$a['id'];
          $is_new = ($idx < 3 && $st === 'open');
      ?>
        <div class="item-card s-<?=$st?>">

          <?php if($is_new):?>
          <div class="new-badge">New</div>
          <?php endif;?>

          <!-- LOCKED OVERLAY -->
          <?php if($st==='locked'):?>
          <div class="lock-overlay">
            <div class="lock-icon"><i class="fa-solid fa-lock"></i></div>
            <div class="lock-label">Not available yet</div>
            <div class="lock-date-line">
              <span class="lock-date"><?=date('D, d M Y',$sched_ts)?></span>
              <span class="lock-sub"><?=date('h:i A',$sched_ts)?> IST</span>
            </div>
          </div>
          <?php endif;?>

          <div class="card-top">
            <span class="course-tag ct-assign" title="<?=esc($a['course_name'])?>">
              <?=esc($a['course_name'])?>
            </span>
            <span class="state-chip <?=$cclass?>">
              <span class="chip-dot <?=$cdot?>"></span><?=$clabel?>
            </span>
          </div>

          <div class="card-body">
            <div class="card-title"><?=esc($a['title'])?></div>

            <div class="q-type-row">
              <i class="fa-solid fa-list-ul"></i>
              <span><strong>MCQ</strong> — Multiple Choice · Select the correct option</span>
            </div>

            <?php if(!empty($a['description'])):?>
            <div class="card-desc" style="margin-top:10px;"><?=esc($a['description'])?></div>
            <?php endif;?>

            <!-- Schedule info row -->
            <?php if($sched_ts && $st !== 'submitted'):?>
            <div class="schedule-row" style="margin-top:10px;">
              <i class="fa-solid fa-calendar-day"></i>
              <span>Opens: <strong><?=date('d M Y · h:i A',$sched_ts)?></strong></span>
            </div>
            <?php endif;?>

            <div class="card-meta" style="margin-top:10px;">
              <?php if($due_ts):?>
              <span>
                <i class="fa-regular fa-calendar-xmark"></i>
                <?php if($st==='overdue'): ?>
                  <span style="color:var(--red);font-weight:600;">Expired <?=date('d M, Y',$due_ts)?></span>
                <?php else: ?>
                  Due <?=date('d M, Y',$due_ts)?>
                <?php endif; ?>
              </span>
              <?php endif;?>
              <span><i class="fa-solid fa-star"></i> <?=(int)$a['total_marks']?> Marks</span>
              <span><i class="fa-solid fa-hashtag"></i> #<?=$a['id']?></span>
            </div>

            <?php if($st==='submitted'):?>
            <div class="score-wrap">
              <div class="score-labels">
                <span class="sl">Score</span>
                <span class="sv"><?=(int)$a['obtained_marks']?> / <?=(int)$a['total_marks']?> (<?=$pct?>%)</span>
              </div>
              <div class="score-track"><div class="score-fill" style="width:<?=$pct?>%"></div></div>
            </div>
            <?php endif;?>
          </div>

          <!-- COUNTDOWN BANNER -->
          <?php if($st==='countdown'):?>
          <div class="cd-banner">
            <i class="fa-solid fa-clock"></i>
            <span class="cd-lbl">Opens in</span>
            <div class="cd-timer" id="<?=$cd_id?>" data-target="<?=$sched_ts?>">
              <div class="cd-seg"><span class="cd-num" data-part="h">--</span><span class="cd-unit">hr</span></div>
              <div class="cd-seg"><span class="cd-num" data-part="m">--</span><span class="cd-unit">min</span></div>
              <div class="cd-seg"><span class="cd-num" data-part="s">--</span><span class="cd-unit">sec</span></div>
            </div>
          </div>
          <?php endif;?>

          <div class="card-footer">
            <?php if($st==='submitted'):?>
              <div class="marks-info">
                <span class="marks-val"><?=(int)$a['obtained_marks']?> / <?=(int)$a['total_marks']?></span>
                <span class="marks-lbl">Submitted <?=date('d M · h:i A',strtotime($a['submitted_at']))?></span>
              </div>
              <a href="assignment_view.php?id=<?=$a['id']?>" class="btn-act btn-green">
                <i class="fa-solid fa-eye"></i> View Result
              </a>

            <?php elseif($st==='open'):?>
              <span class="foot-note live"><i class="fa-solid fa-circle-dot"></i> Live — attempt now</span>
              <a href="assignment_attempt.php?id=<?=$a['id']?>" class="btn-act btn-orange">
                <i class="fa-solid fa-pen-to-square"></i> Attempt Now
              </a>

            <?php elseif($st==='overdue'):?>
              <div class="due-completed">
                <span class="due-completed-label"><i class="fa-solid fa-circle-check"></i> Due Date Completed</span>
                <span class="due-completed-date"><?=$due_ts ? date('d M Y · h:i A', $due_ts) : 'N/A'?></span>
              </div>
              <a href="assignment_view.php?id=<?=$a['id']?>" class="btn-act btn-view-expired">
                <i class="fa-solid fa-eye"></i> View
              </a>

            <?php elseif($st==='countdown'):?>
              <span class="foot-note"><i class="fa-solid fa-hourglass-half"></i> Opening soon</span>
              <span class="btn-act btn-ghost"><i class="fa-solid fa-lock"></i> Not Yet Open</span>

            <?php else:/* locked */?>
              <span class="foot-note">
                <?=$sched_ts ? 'Unlocks '.date('d M · h:i A',$sched_ts) : 'Scheduled'?>
              </span>
              <span class="btn-act btn-ghost"><i class="fa-solid fa-lock"></i> Locked</span>
            <?php endif;?>
          </div>

        </div>
      <?php endforeach; endif;?>
      </div>
    </div><!-- /panel-assign -->

    <!-- ══ PROJECTS PANEL (Descriptive) ══ -->
    <div class="tab-panel" id="panel-proj">
      <div class="sec-head">
        <div>
          <h3>Descriptive Projects</h3>
          <p>Write detailed answers or upload your work — newest first</p>
        </div>
      </div>
      <div class="cards-grid">
      <?php if(empty($proj_list)):?>
        <div class="empty-state">
          <i class="fa-solid fa-pen-nib"></i>
          <h4>No Descriptive Projects Yet</h4>
          <p>When your instructor posts descriptive-type questions, they'll appear here automatically.</p>
        </div>
      <?php else:
        foreach($proj_list as $idx => $a):
          $st       = card_state($a);
          $sched_ts = (!empty($a['scheduled_at']) && $a['scheduled_at'] !== '0000-00-00 00:00:00') ? strtotime($a['scheduled_at']) : null;
          $due_ts   = (!empty($a['due_date'])     && $a['due_date']     !== '0000-00-00 00:00:00') ? strtotime($a['due_date'])     : null;
          list($cclass,$cdot,$clabel) = $chip_map[$st];
          $cd_id  = 'cdp'.$a['id'];
          $is_new = ($idx < 3 && $st === 'open');
      ?>
        <div class="item-card s-<?=$st?>">

          <?php if($is_new):?>
          <div class="new-badge">New</div>
          <?php endif;?>

          <!-- LOCKED OVERLAY -->
          <?php if($st==='locked'):?>
          <div class="lock-overlay">
            <div class="lock-icon"><i class="fa-solid fa-lock"></i></div>
            <div class="lock-label">Not available yet</div>
            <div class="lock-date-line">
              <span class="lock-date"><?=date('D, d M Y',$sched_ts)?></span>
              <span class="lock-sub"><?=date('h:i A',$sched_ts)?> IST</span>
            </div>
          </div>
          <?php endif;?>

          <div class="card-top">
            <span class="course-tag ct-proj" title="<?=esc($a['course_name'])?>">
              <?=esc($a['course_name'])?>
            </span>
            <span class="state-chip <?=$cclass?>">
              <span class="chip-dot <?=$cdot?>"></span><?=$clabel?>
            </span>
          </div>

          <div class="card-body">
            <div class="card-title"><?=esc($a['title'])?></div>

            <div class="q-type-row desc">
              <i class="fa-solid fa-pen-nib" style="color:var(--purple)"></i>
              <span><strong>Descriptive</strong> — Write a detailed answer or upload your file</span>
            </div>

            <?php if(!empty($a['description'])):?>
            <div class="card-desc" style="margin-top:10px;"><?=esc($a['description'])?></div>
            <?php endif;?>

            <!-- Schedule info row -->
            <?php if($sched_ts && $st !== 'submitted'):?>
            <div class="schedule-row" style="margin-top:10px;">
              <i class="fa-solid fa-calendar-day"></i>
              <span>Opens: <strong><?=date('d M Y · h:i A',$sched_ts)?></strong></span>
            </div>
            <?php endif;?>

            <div class="card-meta" style="margin-top:10px;">
              <?php if($due_ts):?>
              <span>
                <i class="fa-regular fa-calendar-xmark"></i>
                <?php if($st==='overdue'): ?>
                  <span style="color:var(--red);font-weight:600;">Expired <?=date('d M, Y',$due_ts)?></span>
                <?php else: ?>
                  Due <?=date('d M, Y',$due_ts)?>
                <?php endif; ?>
              </span>
              <?php endif;?>
              <span><i class="fa-solid fa-star"></i> <?=(int)$a['total_marks']?> Marks</span>
              <span><i class="fa-solid fa-upload"></i> File Upload</span>
              <span><i class="fa-solid fa-hashtag"></i> #<?=$a['id']?></span>
            </div>

            <?php if($st==='submitted' && !empty($a['file_path'])):?>
            <div class="info-box ib-green">
              <i class="fa-solid fa-file-circle-check" style="color:var(--green);"></i>
              <div class="ib-body">
                <div class="ib-title" style="color:var(--green);">File Submitted</div>
                <div class="ib-sub"><?=date('d M Y · h:i A',strtotime($a['submitted_at']))?></div>
              </div>
              <a href="<?=esc($a['file_path'])?>" target="_blank" class="ib-link" style="color:var(--green);">
                <i class="fa-solid fa-arrow-down-to-line"></i> View
              </a>
            </div>
            <?php endif;?>

            <?php if(!empty($a['file_url']) && $st==='open'):?>
            <div class="info-box ib-cyan">
              <i class="fa-solid fa-file-arrow-down" style="color:var(--cyan);"></i>
              <div class="ib-body">
                <div class="ib-title" style="color:var(--cyan);">Reference File</div>
                <div class="ib-sub">Download the brief / question sheet</div>
              </div>
              <a href="<?=esc($a['file_url'])?>" target="_blank" class="ib-link" style="color:var(--cyan);">
                <i class="fa-solid fa-download"></i> Download
              </a>
            </div>
            <?php endif;?>
          </div>

          <!-- COUNTDOWN BANNER -->
          <?php if($st==='countdown'):?>
          <div class="cd-banner">
            <i class="fa-solid fa-clock"></i>
            <span class="cd-lbl">Opens in</span>
            <div class="cd-timer" id="<?=$cd_id?>" data-target="<?=$sched_ts?>">
              <div class="cd-seg"><span class="cd-num" data-part="h">--</span><span class="cd-unit">hr</span></div>
              <div class="cd-seg"><span class="cd-num" data-part="m">--</span><span class="cd-unit">min</span></div>
              <div class="cd-seg"><span class="cd-num" data-part="s">--</span><span class="cd-unit">sec</span></div>
            </div>
          </div>
          <?php endif;?>

          <div class="card-footer">
            <?php if($st==='submitted'):?>
              <div class="marks-info">
                <?php if($a['obtained_marks'] !== null):?>
                  <span class="marks-val"><?=(int)$a['obtained_marks']?> / <?=(int)$a['total_marks']?></span>
                  <span class="marks-lbl">Graded · <?=date('d M',strtotime($a['submitted_at']))?></span>
                <?php else:?>
                  <span class="marks-val" style="font-size:12px;color:var(--light);">Awaiting grade</span>
                  <span class="marks-lbl">Submitted <?=date('d M',strtotime($a['submitted_at']))?></span>
                <?php endif;?>
              </div>
              <a href="assignment_view.php?id=<?=$a['id']?>" class="btn-act btn-green">
                <i class="fa-solid fa-eye"></i> View Submission
              </a>

            <?php elseif($st==='open'):?>
              <span class="foot-note live"><i class="fa-solid fa-upload"></i> Upload or write your answer</span>
              <a href="assignment_attempt.php?id=<?=$a['id']?>" class="btn-act btn-purple">
                <i class="fa-solid fa-upload"></i> Submit Project
              </a>

            <?php elseif($st==='overdue'):?>
              <div class="due-completed">
                <span class="due-completed-label"><i class="fa-solid fa-circle-check"></i> Due Date Completed</span>
                <span class="due-completed-date"><?=$due_ts ? date('d M Y · h:i A', $due_ts) : 'N/A'?></span>
              </div>
              <a href="assignment_view.php?id=<?=$a['id']?>" class="btn-act btn-view-expired">
                <i class="fa-solid fa-eye"></i> View
              </a>

            <?php elseif($st==='countdown'):?>
              <span class="foot-note"><i class="fa-solid fa-hourglass-half"></i> Opening soon</span>
              <span class="btn-act btn-ghost"><i class="fa-solid fa-lock"></i> Not Yet Open</span>

            <?php else:/* locked */?>
              <span class="foot-note">
                <?=$sched_ts ? 'Unlocks '.date('d M · h:i A',$sched_ts) : 'Scheduled'?>
              </span>
              <span class="btn-act btn-ghost"><i class="fa-solid fa-lock"></i> Locked</span>
            <?php endif;?>
          </div>

        </div>
      <?php endforeach; endif;?>
      </div>
    </div><!-- /panel-proj -->

  </div><!-- /page-body -->
</main>
</div><!-- /app-layout -->

<!-- ══ BOTTOM NAV ══ -->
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
    <a href="jobs.php"    class="bnav-item <?=$active_tab===3?'active':''?>"><i class="fa-solid fa-briefcase"></i><span>Jobs</span></a>
    <a href="profile.php" class="bnav-item <?=$active_tab===4?'active':''?>"><i class="fa-regular fa-user"></i><span>Profile</span></a>
  </div>
</nav>

<script>
// ── Tab switcher ──
function switchTab(name, btn) {
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    document.getElementById('panel-' + name).classList.add('active');
    document.querySelectorAll('.tab-btn').forEach(b => {
        b.classList.remove('active');
        b.setAttribute('aria-selected', 'false');
    });
    btn.classList.add('active');
    btn.setAttribute('aria-selected', 'true');
}

// ── Live clock ──
function updateTime() {
    var el = document.getElementById('live-time');
    if (!el) return;
    var n = new Date();
    el.textContent = n.toLocaleTimeString('en-IN', {hour:'2-digit',minute:'2-digit',hour12:true})
        + ' · ' + n.toLocaleDateString('en-IN', {weekday:'short',day:'numeric',month:'short'});
}
updateTime();
setInterval(updateTime, 60000);
document.addEventListener('visibilitychange', function() {
    if (document.visibilityState === 'visible') updateTime();
});

// ── Countdown timers ──
function pad(n) { return String(n).padStart(2, '0'); }
function startCountdown(el) {
    var targetMs = parseInt(el.dataset.target, 10) * 1000;
    function tick() {
        var diff = Math.max(0, targetMs - Date.now());
        if (diff === 0) { location.reload(); return; }
        var h = Math.floor(diff / 3600000),
            m = Math.floor(diff % 3600000 / 60000),
            s = Math.floor(diff % 60000 / 1000);
        el.querySelector('[data-part="h"]').textContent = pad(h);
        el.querySelector('[data-part="m"]').textContent = pad(m);
        el.querySelector('[data-part="s"]').textContent = pad(s);
    }
    tick();
    setInterval(tick, 1000);
}
document.querySelectorAll('.cd-timer[data-target]').forEach(startCountdown);
</script>
</body>
</html>