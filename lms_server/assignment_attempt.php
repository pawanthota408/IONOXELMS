<?php
define('ACCESS', true);
session_start();
require_once "config.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php"); exit();
}
$student_id = intval($_SESSION['student_id']);

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

/* ═══════════════════════════════════════════════════
   SUBMISSION HANDLER
═══════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $assignment_id = intval($_POST['assignment_id'] ?? 0);
    $answers       = $_POST['answers'] ?? [];
    $cheat_count   = intval($_POST['cheat_log'] ?? 0);

    if ($assignment_id === 0) die("Invalid assignment.");

    // Block double submit
    $chk = $conn->prepare("SELECT id FROM assignment_results WHERE assignment_id=? AND student_id=?");
    $chk->bind_param("ii", $assignment_id, $student_id);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) {
        header("Location: assignment_view.php?id=$assignment_id"); exit();
    }

    // Deadline guard
    $dl = $conn->query("SELECT due_date FROM assignments WHERE id=$assignment_id")->fetch_assoc();
    if ($dl && strtotime($dl['due_date']) < time()) {
        die("<div style='font-family:sans-serif;text-align:center;padding:80px;color:#dc2626'>
             <h2>⛔ Deadline Over</h2><p>This assignment is no longer accepting submissions.</p>
             <a href='assignments.php' style='color:#f97316'>← Back</a></div>");
    }

    // Handle file uploads (descriptive)
    $upload_dir = "uploads/assignments/";
    if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
    foreach ($_FILES['answers']['name'] ?? [] as $q_id => $fname) {
        $files_for_q = [];
        if (is_array($fname)) {
            foreach ($fname as $k => $filename) {
                if (!empty($filename) && $_FILES['answers']['error'][$q_id][$k] === 0) {
                    $tmp   = $_FILES['answers']['tmp_name'][$q_id][$k];
                    $clean = preg_replace('/[^a-zA-Z0-9\._-]/', '', basename($filename));
                    $dest  = time()."_{$student_id}_{$q_id}_{$k}_{$clean}";
                    if (move_uploaded_file($tmp, $upload_dir.$dest))
                        $files_for_q[] = "FILE:".$dest;
                }
            }
        } else {
            if (!empty($fname) && $_FILES['answers']['error'][$q_id] === 0) {
                $tmp   = $_FILES['answers']['tmp_name'][$q_id];
                $clean = preg_replace('/[^a-zA-Z0-9\._-]/', '', basename($fname));
                $dest  = time()."_{$student_id}_{$q_id}_{$clean}";
                if (move_uploaded_file($tmp, $upload_dir.$dest))
                    $files_for_q[] = "FILE:".$dest;
            }
        }
        if ($files_for_q) $answers[$q_id] = implode(' | ', $files_for_q);
    }

    // MCQ auto-score
    $qst = $conn->prepare("SELECT id, type, correct_option, marks FROM assignment_questions WHERE assignment_id=?");
    $qst->bind_param("i", $assignment_id);
    $qst->execute();
    $qr = $qst->get_result();
    $total_score = 0; $max_score = 0;
    while ($q = $qr->fetch_assoc()) {
        $max_score += $q['marks'];
        if (strtolower($q['type']) === 'mcq' && isset($answers[$q['id']])) {
            if (strcasecmp(trim($answers[$q['id']]), trim($q['correct_option'])) === 0)
                $total_score += $q['marks'];
        }
    }

    $answers_json = json_encode($answers);
    $ins = $conn->prepare("INSERT INTO assignment_results (assignment_id, student_id, obtained_marks, total_marks, answers, submitted_at) VALUES (?,?,?,?,?,NOW())");
    $ins->bind_param("iiiis", $assignment_id, $student_id, $total_score, $max_score, $answers_json);
    $ins->execute();

    header("Location: assignment_view.php?id={$assignment_id}&success=1"); exit();
}

/* ═══════════════════════════════════════════════════
   DISPLAY LOGIC
═══════════════════════════════════════════════════ */
$assignment_id = intval($_GET['id'] ?? 0);
if (!$assignment_id) { header("Location: assignments.php"); exit(); }

// Double-submit check
$chk2 = $conn->prepare("SELECT id FROM assignment_results WHERE assignment_id=? AND student_id=?");
$chk2->bind_param("ii", $assignment_id, $student_id);
$chk2->execute();
if ($chk2->get_result()->num_rows > 0) {
    header("Location: assignment_view.php?id=$assignment_id"); exit();
}

$ast = $conn->prepare("SELECT a.*, c.title AS course_title FROM assignments a JOIN courses c ON a.course_id=c.id WHERE a.id=?");
$ast->bind_param("i", $assignment_id);
$ast->execute();
$assignment = $ast->get_result()->fetch_assoc();
if (!$assignment) die("Assignment not found.");

// Deadline check for display
$due_ts = (!empty($assignment['due_date']) && $assignment['due_date'] !== '0000-00-00 00:00:00')
          ? strtotime($assignment['due_date']) : null;
if ($due_ts && $due_ts < time()) {
    die("<div style='font-family:sans-serif;text-align:center;padding:80px;color:#dc2626'>
         <h2>⛔ Assignment Closed</h2><p>The due date has passed.</p>
         <a href='assignments.php' style='color:#f97316'>← Back to Assignments</a></div>");
}

// Schedule gate
$sched_col = $conn->query("SHOW COLUMNS FROM assignments LIKE 'schedule_time'");
$sched_ts  = null;
if ($sched_col && $sched_col->num_rows > 0) {
    $sr = $conn->query("SELECT schedule_time FROM assignments WHERE id=$assignment_id")->fetch_assoc();
    if (!empty($sr['schedule_time']) && $sr['schedule_time'] !== '0000-00-00 00:00:00') {
        $sched_ts = strtotime($sr['schedule_time']);
    }
}
if ($sched_ts && $sched_ts > time()) {
    die("<div style='font-family:sans-serif;text-align:center;padding:80px;color:#d97706'>
         <h2>🔒 Not Open Yet</h2>
         <p>This assignment opens on <strong>".date('D, d M Y · h:i A', $sched_ts)."</strong></p>
         <a href='assignments.php' style='color:#f97316'>← Back</a></div>");
}

// Fetch questions
$qst2 = $conn->prepare("SELECT * FROM assignment_questions WHERE assignment_id=? ORDER BY id ASC");
$qst2->bind_param("i", $assignment_id);
$qst2->execute();
$questions = $qst2->get_result()->fetch_all(MYSQLI_ASSOC);
if (empty($questions)) die("No questions found for this assignment.");

// Determine assignment type (MCQ or Descriptive)
$resolved_type = 'mcq';
foreach ($questions as $q) {
    if (strtolower(trim($q['type'])) === 'descriptive') { $resolved_type = 'descriptive'; break; }
}

$duration_seconds = ($assignment['duration_minutes'] ?? 60) * 60;
$q_types_json     = json_encode(array_map(fn($q) => strtolower(trim($q['type'])), $questions));
$total_questions  = count($questions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Exam: <?=esc($assignment['title'])?> | Ionoxe LMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --orange:#f97316;--orange-dark:#ea580c;--orange-bg:#fff7ed;--orange-border:rgba(249,115,22,.2);
  --green:#16a34a;--green-bg:#f0fdf4;--green-border:rgba(22,163,74,.18);
  --red:#dc2626;--red-bg:#fef2f2;--red-border:rgba(220,38,38,.18);
  --amber:#d97706;--amber-bg:#fffbeb;--amber-border:rgba(217,119,6,.2);
  --purple:#7c3aed;--purple-bg:#f5f3ff;--purple-border:rgba(124,58,237,.2);
  --navy:#1a1f2e;--body:#2a3142;--muted:#536275;--light:#7a8ba5;--border:#e8ecf4;
  --bg-page:#f1f3f8;--bg-card:#fff;--bg-soft:#f8f9fc;
}
html,body{height:100%;overflow:hidden}
body{font-family:'Inter',sans-serif;background:var(--bg-page);color:var(--body);
  display:flex;flex-direction:column;-webkit-tap-highlight-color:transparent;
  user-select:none;-webkit-user-select:none;}
/* Allow selection ONLY in answer textareas and code editor */
textarea,input[type=text],.code-editor-inner{user-select:text;-webkit-user-select:text;}
::-webkit-scrollbar{width:4px;height:4px}
::-webkit-scrollbar-thumb{background:var(--border);border-radius:10px}

/* ── FULLSCREEN GATE ── */
.fs-gate{
  position:fixed;inset:0;z-index:9999;
  background:var(--navy);
  display:flex;align-items:center;justify-content:center;
  flex-direction:column;gap:0;
  text-align:center;padding:24px;
}
.fs-gate-card{
  background:var(--bg-card);border-radius:20px;padding:40px 36px;
  max-width:440px;width:100%;box-shadow:0 24px 64px rgba(0,0,0,.3);
}
.fs-gate-icon{width:64px;height:64px;border-radius:50%;background:var(--orange-bg);
  border:2px solid var(--orange-border);display:flex;align-items:center;
  justify-content:center;font-size:26px;color:var(--orange);margin:0 auto 20px;}
.fs-gate h2{font-family:'IBM Plex Sans',sans-serif;font-size:20px;font-weight:700;
  color:var(--navy);margin-bottom:10px;}
.fs-gate p{font-size:13px;color:var(--muted);line-height:1.7;margin-bottom:24px;}
.fs-gate ul{text-align:left;margin-bottom:28px;display:flex;flex-direction:column;gap:8px;}
.fs-gate ul li{display:flex;align-items:flex-start;gap:10px;font-size:12px;color:var(--body);}
.fs-gate ul li i{font-size:11px;color:var(--red);margin-top:2px;flex-shrink:0;}
.btn-enter-exam{
  width:100%;padding:15px;background:var(--navy);color:#fff;border:none;border-radius:12px;
  font-family:'IBM Plex Sans',sans-serif;font-size:15px;font-weight:700;cursor:pointer;
  transition:background .15s,transform .12s;
}
.btn-enter-exam:hover{background:#2a3142;transform:translateY(-1px);}
.btn-enter-exam:active{transform:scale(.98);}

/* ── CHEAT WARNING MODAL ── */
.cheat-modal{
  position:fixed;inset:0;z-index:8888;
  background:rgba(220,38,38,.95);backdrop-filter:blur(4px);
  display:flex;align-items:center;justify-content:center;padding:20px;
}
.cheat-modal-inner{
  background:#fff;border-radius:16px;padding:32px;max-width:380px;
  width:100%;text-align:center;
}
.cheat-modal-inner .icon{font-size:40px;margin-bottom:12px;color:var(--red);}
.cheat-modal-inner h3{font-family:'IBM Plex Sans',sans-serif;font-size:18px;
  font-weight:700;color:var(--red);margin-bottom:8px;}
.cheat-modal-inner p{font-size:13px;color:var(--muted);margin-bottom:20px;line-height:1.6;}
.cheat-modal-inner .warn-count{font-size:28px;font-weight:700;color:var(--red);margin-bottom:16px;}
.btn-cheat-ok{
  width:100%;padding:12px;background:var(--red);color:#fff;border:none;border-radius:10px;
  font-weight:700;font-size:14px;cursor:pointer;transition:background .15s;
}
.btn-cheat-ok:hover{background:#b91c1c;}

/* ── HEADER ── */
.exam-header{
  background:var(--bg-card);border-bottom:1px solid var(--border);
  height:58px;padding:0 20px;display:flex;align-items:center;
  justify-content:space-between;flex-shrink:0;gap:12px;
}
.header-left{display:flex;flex-direction:column;min-width:0;}
.header-title{font-family:'IBM Plex Sans',sans-serif;font-size:13px;font-weight:700;
  color:var(--navy);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.header-sub{font-size:10px;color:var(--light);margin-top:1px;}
.header-center{display:flex;align-items:center;gap:10px;}
.timer-wrap{display:flex;align-items:center;gap:7px;background:var(--bg-soft);
  border:1px solid var(--border);border-radius:8px;padding:7px 12px;}
.timer-icon{font-size:12px;color:var(--orange);}
.timer-val{font-family:'IBM Plex Mono',monospace;font-size:15px;font-weight:500;
  color:var(--navy);letter-spacing:.04em;}
.timer-val.urgent{color:var(--red)!important;animation:urgentBlink .6s ease-in-out infinite;}
@keyframes urgentBlink{0%,100%{opacity:1}50%{opacity:.5}}
.btn-finish{display:inline-flex;align-items:center;gap:6px;background:var(--green);
  color:#fff;padding:8px 18px;border-radius:8px;font-weight:700;font-size:12px;
  border:none;cursor:pointer;transition:background .15s,box-shadow .15s;
  box-shadow:0 2px 8px rgba(22,163,74,.25);}
.btn-finish:hover{background:var(--green);box-shadow:0 4px 16px rgba(22,163,74,.3);}

/* ── PROGRESS BAR ── */
.progress-bar-wrap{height:3px;background:var(--border);flex-shrink:0;}
.progress-bar-fill{height:100%;background:linear-gradient(90deg,var(--orange),var(--green));
  transition:width .3s ease;}

/* ── MAIN AREA ── */
.exam-main{flex:1;overflow:hidden;display:flex;}

/* ── SIDEBAR (question palette) ── */
.q-palette{
  width:200px;flex-shrink:0;background:var(--bg-card);border-right:1px solid var(--border);
  display:flex;flex-direction:column;overflow:hidden;
}
.palette-header{padding:12px 14px 8px;border-bottom:1px solid var(--border);}
.palette-label{font-size:9px;font-weight:700;color:var(--light);text-transform:uppercase;
  letter-spacing:.7px;margin-bottom:10px;display:block;}
.palette-legend{display:flex;flex-wrap:wrap;gap:6px;}
.legend-item{display:flex;align-items:center;gap:4px;font-size:9px;color:var(--muted);font-weight:600;}
.legend-dot{width:7px;height:7px;border-radius:50%;}
.ld-answered{background:var(--green);}
.ld-current{background:var(--orange);}
.ld-unanswered{background:var(--border);}
.palette-grid{flex:1;overflow-y:auto;padding:10px;}
.palette-grid-inner{display:grid;grid-template-columns:repeat(4,1fr);gap:5px;}
.q-dot{
  aspect-ratio:1;border-radius:7px;border:1.5px solid var(--border);
  display:flex;align-items:center;justify-content:center;
  font-size:10px;font-weight:700;color:var(--muted);cursor:pointer;
  transition:all .15s;background:var(--bg-soft);
}
.q-dot:hover{border-color:#c9d2e0;color:var(--navy);}
.q-dot.current{background:var(--orange);color:#fff;border-color:var(--orange);
  box-shadow:0 2px 8px rgba(249,115,22,.3);}
.q-dot.answered{background:var(--green-bg);color:var(--green);border-color:var(--green-border);}
.q-dot.current.answered{background:var(--orange);color:#fff;}

/* ── QUESTION AREA ── */
.q-scroll{flex:1;overflow-y:auto;display:flex;flex-direction:column;}
.q-inner{max-width:760px;width:100%;margin:0 auto;padding:24px 20px 32px;}

/* question card */
.q-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
  overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.04);}
.q-card-header{
  padding:16px 20px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between;gap:10px;
  background:var(--bg-soft);
}
.q-num-badge{display:inline-flex;align-items:center;gap:7px;}
.q-num-text{font-size:10px;font-weight:700;color:var(--light);text-transform:uppercase;letter-spacing:.7px;}
.q-type-chip{
  display:inline-flex;align-items:center;gap:4px;
  padding:3px 9px;border-radius:100px;font-size:9px;font-weight:700;
  text-transform:uppercase;letter-spacing:.4px;border:1px solid;
}
.tc-mcq {background:var(--orange-bg);color:var(--orange);border-color:var(--orange-border);}
.tc-desc{background:var(--purple-bg);color:var(--purple);border-color:var(--purple-border);}
.q-marks-badge{
  background:var(--bg-card);border:1px solid var(--border);
  border-radius:6px;padding:3px 9px;font-size:10px;font-weight:700;color:var(--muted);
}
.q-card-body{padding:24px 20px;}
.q-text{font-size:16px;font-weight:600;color:var(--navy);line-height:1.65;
  margin-bottom:24px;word-break:break-word;}

/* MCQ options */
.options-list{display:flex;flex-direction:column;gap:10px;}
.option-label{
  display:flex;align-items:flex-start;gap:14px;
  padding:14px 16px;border:2px solid var(--border);border-radius:12px;
  cursor:pointer;transition:border-color .15s,background .15s,box-shadow .15s;
  background:var(--bg-soft);
}
.option-label:hover{border-color:#c9d2e0;background:var(--bg-card);}
.option-label.selected{
  border-color:var(--orange);background:var(--orange-bg);
  box-shadow:0 0 0 3px rgba(249,115,22,.12);
}
.option-label input[type=radio]{display:none;}
.option-key{
  width:30px;height:30px;border-radius:8px;flex-shrink:0;
  background:var(--bg-card);border:1.5px solid var(--border);
  display:flex;align-items:center;justify-content:center;
  font-size:11px;font-weight:700;color:var(--muted);
  transition:background .15s,border-color .15s,color .15s;
}
.option-label.selected .option-key{
  background:var(--orange);border-color:var(--orange);color:#fff;
}
.option-text{font-size:14px;font-weight:500;color:var(--body);line-height:1.55;padding-top:4px;}

/* Descriptive area */
.desc-tabs{display:flex;gap:4px;background:var(--bg-soft);border:1px solid var(--border);
  border-radius:8px;padding:3px;margin-bottom:14px;width:fit-content;}
.desc-tab{padding:6px 14px;border-radius:6px;font-size:12px;font-weight:600;
  color:var(--muted);cursor:pointer;border:none;background:none;
  transition:background .15s,color .15s;font-family:'Inter',sans-serif;}
.desc-tab.active{background:var(--bg-card);color:var(--navy);
  box-shadow:0 1px 4px rgba(0,0,0,.08);}

.desc-text-wrap{display:block;}
.desc-text-wrap textarea{
  width:100%;min-height:200px;padding:14px;border:2px solid var(--border);border-radius:10px;
  font-family:'Inter',sans-serif;font-size:14px;line-height:1.65;color:var(--body);
  background:var(--bg-soft);resize:vertical;transition:border-color .15s;
  user-select:text;-webkit-user-select:text;outline:none;
}
.desc-text-wrap textarea:focus{border-color:var(--purple);background:var(--bg-card);}

/* Code editor */
.code-editor-wrap{display:none;}
.code-editor-wrap.show{display:block;}
.code-lang-select{
  width:100%;padding:8px 12px;border:1px solid var(--border);border-radius:8px;
  font-family:'Inter',sans-serif;font-size:13px;color:var(--navy);
  background:var(--bg-card);margin-bottom:10px;outline:none;
}
.code-editor-box{
  border:2px solid var(--border);border-radius:10px;overflow:hidden;
  font-family:'IBM Plex Mono',monospace;transition:border-color .15s;
}
.code-editor-box:focus-within{border-color:var(--purple);}
.code-editor-topbar{
  background:#1e293b;padding:8px 14px;display:flex;align-items:center;
  justify-content:space-between;gap:10px;
}
.code-editor-lang-label{font-size:11px;font-weight:600;color:rgba(255,255,255,.5);
  font-family:'IBM Plex Mono',monospace;}
.code-run-btn{display:inline-flex;align-items:center;gap:5px;background:var(--green);
  color:#fff;border:none;padding:5px 12px;border-radius:6px;font-size:11px;
  font-weight:700;cursor:pointer;transition:background .15s;}
.code-run-btn:hover{background:var(--green);}
.code-editor-inner{
  min-height:200px;background:#0f172a;padding:16px;
  font-size:13px;line-height:1.7;color:#e2e8f0;
  white-space:pre;overflow:auto;outline:none;
  user-select:text;-webkit-user-select:text;
  tab-size:4;
}
.code-output-box{
  background:#0f172a;border-top:1px solid rgba(255,255,255,.08);
  padding:12px 16px;font-family:'IBM Plex Mono',monospace;font-size:12px;
  color:#86efac;max-height:140px;overflow-y:auto;display:none;
}
.code-output-box.show{display:block;}
.code-output-label{font-size:9px;color:rgba(255,255,255,.3);text-transform:uppercase;
  letter-spacing:.6px;margin-bottom:6px;font-family:'Inter',sans-serif;}

/* File upload zone */
.file-upload-wrap{display:none;}
.file-upload-wrap.show{display:block;}
.file-drop-zone{
  border:2px dashed var(--border);border-radius:10px;padding:32px 20px;
  text-align:center;cursor:pointer;background:var(--bg-soft);
  transition:border-color .15s,background .15s;
}
.file-drop-zone:hover,.file-drop-zone.dragover{
  border-color:var(--purple);background:var(--purple-bg);
}
.file-drop-zone i{font-size:28px;color:var(--light);display:block;margin-bottom:10px;}
.file-drop-zone h4{font-size:14px;font-weight:700;color:var(--navy);margin-bottom:4px;}
.file-drop-zone p{font-size:12px;color:var(--light);}
.file-drop-zone input[type=file]{display:none;}
.file-preview-list{margin-top:10px;display:flex;flex-direction:column;gap:6px;}
.file-preview-item{
  display:flex;align-items:center;gap:10px;background:var(--bg-card);
  border:1px solid var(--border);border-radius:8px;padding:10px 12px;
}
.fpi-icon{font-size:18px;color:var(--purple);flex-shrink:0;}
.fpi-name{font-size:12px;font-weight:600;color:var(--navy);flex:1;overflow:hidden;
  text-overflow:ellipsis;white-space:nowrap;}
.fpi-size{font-size:10px;color:var(--light);}
.fpi-remove{background:none;border:none;cursor:pointer;color:var(--light);
  font-size:13px;transition:color .15s;padding:2px;}
.fpi-remove:hover{color:var(--red);}

/* ── FOOTER NAV ── */
.exam-footer{
  background:var(--bg-card);border-top:1px solid var(--border);
  padding:12px 20px;display:flex;align-items:center;justify-content:space-between;
  gap:10px;flex-shrink:0;
}
.footer-progress{font-size:11px;font-weight:600;color:var(--muted);
  display:flex;align-items:center;gap:6px;}
.footer-progress i{font-size:10px;color:var(--light);}
.footer-btns{display:flex;gap:8px;}
.btn-nav{
  display:inline-flex;align-items:center;gap:6px;
  padding:9px 20px;border-radius:8px;font-size:12px;font-weight:700;
  border:none;cursor:pointer;transition:background .15s,box-shadow .15s;
  font-family:'Inter',sans-serif;
}
.btn-prev{background:var(--bg-soft);color:var(--muted);border:1px solid var(--border);}
.btn-prev:hover{background:var(--bg-card);color:var(--navy);}
.btn-prev:disabled{opacity:.35;cursor:not-allowed;}
.btn-next{background:var(--orange);color:#fff;box-shadow:0 2px 8px rgba(249,115,22,.2);}
.btn-next:hover{background:var(--orange-dark);}
.btn-submit-final{background:var(--green);color:#fff;
  box-shadow:0 2px 8px rgba(22,163,74,.25);}
.btn-submit-final:hover{box-shadow:0 4px 14px rgba(22,163,74,.3);}

/* ── CONFIRM MODAL ── */
.confirm-modal{
  position:fixed;inset:0;z-index:7777;background:rgba(26,31,46,.7);
  backdrop-filter:blur(4px);display:flex;align-items:center;
  justify-content:center;padding:20px;
}
.confirm-inner{
  background:var(--bg-card);border-radius:16px;padding:28px;
  max-width:380px;width:100%;box-shadow:0 16px 48px rgba(0,0,0,.2);
}
.confirm-inner h3{font-family:'IBM Plex Sans',sans-serif;font-size:17px;font-weight:700;
  color:var(--navy);margin-bottom:8px;}
.confirm-inner p{font-size:13px;color:var(--muted);margin-bottom:20px;line-height:1.6;}
.confirm-summary{
  display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:20px;
}
.cs-cell{background:var(--bg-soft);border:1px solid var(--border);border-radius:8px;
  padding:10px;text-align:center;}
.cs-num{font-family:'IBM Plex Sans',sans-serif;font-size:20px;font-weight:700;
  color:var(--navy);line-height:1;}
.cs-label{font-size:9px;font-weight:700;color:var(--light);text-transform:uppercase;
  letter-spacing:.5px;margin-top:3px;}
.confirm-btns{display:flex;gap:8px;}
.btn-cancel{flex:1;padding:11px;background:var(--bg-soft);color:var(--muted);
  border:1px solid var(--border);border-radius:8px;font-weight:600;font-size:13px;
  cursor:pointer;transition:background .15s;}
.btn-cancel:hover{background:var(--bg-card);}
.btn-confirm-submit{flex:1;padding:11px;background:var(--green);color:#fff;
  border:none;border-radius:8px;font-weight:700;font-size:13px;cursor:pointer;
  transition:background .15s,box-shadow .15s;
  box-shadow:0 2px 8px rgba(22,163,74,.25);}
.btn-confirm-submit:hover{box-shadow:0 4px 14px rgba(22,163,74,.3);}

/* Mobile: hide palette on small screens */
@media(max-width:720px){
  .q-palette{display:none;}
  .q-inner{padding:16px;}
  .q-text{font-size:15px;}
}
@media(max-width:480px){
  .exam-header{padding:0 14px;height:52px;}
  .header-title{font-size:12px;}
  .timer-val{font-size:14px;}
  .btn-finish{padding:7px 14px;font-size:11px;}
}
</style>
</head>
<body>

<!-- ═══ FULLSCREEN GATE (shown until student enters exam) ═══ -->
<div class="fs-gate" id="fsGate">
  <div class="fs-gate-card">
    <div class="fs-gate-icon"><i class="fa-solid fa-shield-halved"></i></div>
    <h2>Secure Exam Mode</h2>
    <p>Before you begin, read the exam rules carefully. Violations are logged and may result in automatic submission.</p>
    <ul>
      <li><i class="fa-solid fa-ban"></i> Tab switching and window changes are <strong>not allowed</strong></li>
      <li><i class="fa-solid fa-ban"></i> Copy &amp; paste shortcuts are <strong>disabled</strong></li>
      <li><i class="fa-solid fa-ban"></i> Right-click context menu is <strong>blocked</strong></li>
      <li><i class="fa-solid fa-ban"></i> Screen recording &amp; DevTools trigger a warning</li>
      <li><i class="fa-solid fa-check" style="color:var(--green)"></i> <strong>3 violations</strong> → automatic submission</li>
      <?php if($resolved_type === 'descriptive'): ?>
      <li><i class="fa-solid fa-check" style="color:var(--green)"></i> File upload mode <strong>temporarily unlocks</strong> restrictions</li>
      <?php endif; ?>
    </ul>
    <div style="background:var(--bg-soft);border:1px solid var(--border);border-radius:10px;
         padding:12px 14px;margin-bottom:24px;text-align:left;">
      <div style="font-size:11px;font-weight:700;color:var(--navy);margin-bottom:6px;">
        <i class="fa-solid fa-clock" style="color:var(--orange);margin-right:6px;"></i>
        <?=esc($assignment['title'])?>
      </div>
      <div style="font-size:11px;color:var(--muted);">
        Duration: <strong><?=$assignment['duration_minutes'] ?? 60?> minutes</strong> &nbsp;·&nbsp;
        <?=$total_questions?> Questions &nbsp;·&nbsp;
        <?=esc($assignment['course_title'])?>
      </div>
    </div>
    <button class="btn-enter-exam" onclick="startExam()">
      <i class="fa-solid fa-lock" style="margin-right:8px;"></i>Enter Secure Exam
    </button>
  </div>
</div>

<!-- ═══ CHEAT WARNING MODAL ═══ -->
<div class="cheat-modal" id="cheatModal" style="display:none;">
  <div class="cheat-modal-inner">
    <div class="icon">⚠️</div>
    <h3>Violation Detected!</h3>
    <p id="cheatMsg">You switched tabs or windows. This is not allowed during a proctored exam.</p>
    <div class="warn-count" id="cheatCount">Warning 1 / 3</div>
    <button class="btn-cheat-ok" onclick="dismissCheatModal()">I Understand — Return to Exam</button>
  </div>
</div>

<!-- ═══ CONFIRM SUBMIT MODAL ═══ -->
<div class="confirm-modal" id="confirmModal" style="display:none;">
  <div class="confirm-inner">
    <h3>Submit Exam?</h3>
    <p>Once submitted you cannot change your answers. Make sure you've reviewed all questions.</p>
    <div class="confirm-summary">
      <div class="cs-cell">
        <div class="cs-num" id="cs-answered">0</div>
        <div class="cs-label">Answered</div>
      </div>
      <div class="cs-cell">
        <div class="cs-num" id="cs-unanswered">0</div>
        <div class="cs-label">Skipped</div>
      </div>
      <div class="cs-cell">
        <div class="cs-num"><?=$total_questions?></div>
        <div class="cs-label">Total</div>
      </div>
    </div>
    <div class="confirm-btns">
      <button class="btn-cancel" onclick="closeConfirm()">Review Again</button>
      <button class="btn-confirm-submit" onclick="doSubmit()">
        <i class="fa-solid fa-paper-plane" style="margin-right:6px;"></i>Submit Now
      </button>
    </div>
  </div>
</div>

<!-- ═══ ACTUAL EXAM FORM ═══ -->
<form id="examForm" method="POST" enctype="multipart/form-data" style="display:flex;flex-direction:column;height:100%;visibility:hidden;" id="examForm">
  <input type="hidden" name="assignment_id" value="<?=$assignment_id?>">
  <input type="hidden" name="cheat_log" id="cheatLogInput" value="0">

  <!-- HEADER -->
  <header class="exam-header">
    <div class="header-left">
      <span class="header-title"><?=esc($assignment['title'])?></span>
      <span class="header-sub"><?=esc($assignment['course_title'])?> &nbsp;·&nbsp; <?=$total_questions?> Questions</span>
    </div>
    <div class="header-center">
      <div class="timer-wrap">
        <i class="fa-regular fa-clock timer-icon"></i>
        <span class="timer-val" id="timerDisplay">--:--:--</span>
      </div>
      <button type="button" class="btn-finish" onclick="openConfirm()">
        <i class="fa-solid fa-paper-plane fa-sm"></i> Finish
      </button>
    </div>
  </header>

  <!-- PROGRESS BAR -->
  <div class="progress-bar-wrap">
    <div class="progress-bar-fill" id="progressFill" style="width:0%"></div>
  </div>

  <!-- MAIN -->
  <div class="exam-main">

    <!-- QUESTION PALETTE (MCQ only) -->
    <?php if($resolved_type === 'mcq'): ?>
    <aside class="q-palette">
      <div class="palette-header">
        <span class="palette-label">Questions</span>
        <div class="palette-legend">
          <div class="legend-item"><div class="legend-dot ld-answered"></div>Answered</div>
          <div class="legend-item"><div class="legend-dot ld-current"></div>Current</div>
          <div class="legend-item"><div class="legend-dot ld-unanswered"></div>Pending</div>
        </div>
      </div>
      <div class="palette-grid">
        <div class="palette-grid-inner" id="paletteDots">
          <?php foreach($questions as $i => $q): ?>
          <div class="q-dot <?=$i===0?'current':''?>" id="dot<?=$i?>" onclick="goToQ(<?=$i?>)"><?=$i+1?></div>
          <?php endforeach; ?>
        </div>
      </div>
    </aside>
    <?php endif; ?>

    <!-- QUESTION SCROLL AREA -->
    <div class="q-scroll">
      <div class="q-inner">

        <?php foreach($questions as $i => $q):
          $type    = strtolower(trim($q['type']));
          $options = json_decode($q['options'] ?? '[]', true) ?: [];
          $qid     = $q['id'];
        ?>
        <div class="q-card" id="qcard<?=$i?>" style="<?=$i===0?'':'display:none;'?>">

          <div class="q-card-header">
            <div class="q-num-badge">
              <span class="q-num-text">Question <?=$i+1?> of <?=$total_questions?></span>
              <span class="q-type-chip <?=$type==='mcq'?'tc-mcq':'tc-desc'?>">
                <i class="fa-solid fa-<?=$type==='mcq'?'list-ul':'pen-nib'?> fa-xs"></i>
                <?=$type==='mcq'?'MCQ':'Descriptive'?>
              </span>
            </div>
            <span class="q-marks-badge"><?=(int)$q['marks']?> pts</span>
          </div>

          <div class="q-card-body">
            <!-- Question image -->
            <?php if(!empty($q['question_image'])): ?>
            <div style="margin-bottom:16px;">
              <img src="<?=esc($q['question_image'])?>" alt="Question image"
                   style="max-width:100%;border-radius:8px;border:1px solid var(--border);">
            </div>
            <?php endif; ?>

            <div class="q-text"><?=nl2br(esc($q['question']))?></div>

            <?php if($type === 'mcq'): ?>
            <!-- ── MCQ OPTIONS ── -->
            <div class="options-list" id="opts<?=$i?>">
              <?php foreach($options as $k => $v): ?>
              <label class="option-label" id="opt-<?=$i?>-<?=$k?>" onclick="selectOption(<?=$i?>,'<?=$k?>')">
                <input type="radio" name="answers[<?=$qid?>]" value="<?=esc($k)?>" id="radio-<?=$qid?>-<?=$k?>">
                <div class="option-key"><?=esc($k)?></div>
                <div class="option-text"><?=esc($v)?></div>
              </label>
              <?php endforeach; ?>
            </div>

            <?php elseif($type === 'descriptive'): ?>
            <!-- ── DESCRIPTIVE ── -->
            <!-- Tab switcher -->
            <div class="desc-tabs">
              <button type="button" class="desc-tab active" id="tab-text-<?=$i?>" onclick="switchDescTab(<?=$i?>,'text')">
                <i class="fa-solid fa-pen fa-xs"></i> Write Answer
              </button>
              <button type="button" class="desc-tab" id="tab-code-<?=$i?>" onclick="switchDescTab(<?=$i?>,'code')">
                <i class="fa-solid fa-code fa-xs"></i> Code
              </button>
              <button type="button" class="desc-tab" id="tab-file-<?=$i?>" onclick="switchDescTab(<?=$i?>,'file')">
                <i class="fa-solid fa-upload fa-xs"></i> Upload
              </button>
            </div>

            <!-- Text answer -->
            <div class="desc-text-wrap" id="desc-text-<?=$i?>">
              <textarea name="answers[<?=$qid?>]" placeholder="Type your detailed answer here..."
                        oninput="markAnswered(<?=$i?>)"
                        style="width:100%;min-height:180px;"
                        onpaste="return allowPasteInDesc(event)"></textarea>
            </div>

            <!-- Code editor -->
            <div class="code-editor-wrap" id="desc-code-<?=$i?>">
              <select class="code-lang-select" id="langSelect<?=$i?>" onchange="updateLangLabel(<?=$i?>)">
                <option value="javascript">JavaScript</option>
                <option value="python">Python</option>
                <option value="java">Java</option>
                <option value="cpp">C++</option>
                <option value="c">C</option>
                <option value="php">PHP</option>
                <option value="html">HTML</option>
                <option value="sql">SQL</option>
                <option value="other">Other</option>
              </select>
              <input type="hidden" name="answers[<?=$qid?>]" id="codeAnswer<?=$i?>" value="">
              <div class="code-editor-box">
                <div class="code-editor-topbar">
                  <span class="code-editor-lang-label" id="langLabel<?=$i?>">javascript</span>
                  <button type="button" class="code-run-btn" onclick="runCode(<?=$i?>)">
                    <i class="fa-solid fa-play fa-xs"></i> Run
                  </button>
                </div>
                <div class="code-editor-inner" id="codeEditor<?=$i?>"
                     contenteditable="true"
                     spellcheck="false"
                     onkeydown="handleCodeKey(event,<?=$i?>)"
                     oninput="saveCode(<?=$i?>);markAnswered(<?=$i?>)"
                     data-idx="<?=$i?>">// Write your code here
</div>
                <div class="code-output-box" id="codeOutput<?=$i?>">
                  <div class="code-output-label">Output</div>
                  <div id="codeOutputText<?=$i?>"></div>
                </div>
              </div>
            </div>

            <!-- File upload -->
            <div class="file-upload-wrap" id="desc-file-<?=$i?>">
              <div class="file-drop-zone" id="dropZone<?=$i?>"
                   onclick="document.getElementById('fileInput<?=$i?>').click()"
                   ondragover="handleDragOver(event,<?=$i?>)"
                   ondragleave="handleDragLeave(event,<?=$i?>)"
                   ondrop="handleDrop(event,<?=$i?>,<?=$qid?>)">
                <i class="fa-solid fa-cloud-arrow-up"></i>
                <h4>Drop files here or click to browse</h4>
                <p>PDF, DOC, DOCX, ZIP, JPG, PNG — Max 20MB per file</p>
                <input type="file" id="fileInput<?=$i?>" name="answers[<?=$qid?>][]" multiple
                       accept=".pdf,.doc,.docx,.zip,.rar,.jpg,.jpeg,.png,.txt,.py,.js,.java,.cpp,.c"
                       onchange="previewFiles(<?=$i?>)">
              </div>
              <div class="file-preview-list" id="filePreview<?=$i?>"></div>
            </div>

            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>

      </div><!-- /q-inner -->
    </div><!-- /q-scroll -->

  </div><!-- /exam-main -->

  <!-- FOOTER -->
  <footer class="exam-footer">
    <div class="footer-progress">
      <i class="fa-solid fa-circle-check"></i>
      <span id="answeredCount">0</span> / <?=$total_questions?> answered
    </div>
    <div class="footer-btns">
      <button type="button" class="btn-nav btn-prev" id="btnPrev" onclick="prevQ()" disabled>
        <i class="fa-solid fa-arrow-left fa-sm"></i> Back
      </button>
      <button type="button" class="btn-nav btn-next" id="btnNext" onclick="nextQ()">
        Next <i class="fa-solid fa-arrow-right fa-sm"></i>
      </button>
      <button type="button" class="btn-nav btn-submit-final" id="btnSubmitFinal" style="display:none;" onclick="openConfirm()">
        <i class="fa-solid fa-paper-plane fa-sm"></i> Submit Exam
      </button>
    </div>
  </footer>

</form>

<script>
/* ═══════════════════════════════════════════════
   CONSTANTS
═══════════════════════════════════════════════ */
const TOTAL     = <?=$total_questions?>;
const DURATION  = <?=$duration_seconds?>;
const Q_TYPES   = <?=$q_types_json?>;
const IS_DESC   = <?=json_encode($resolved_type === 'descriptive')?>;

/* ═══════════════════════════════════════════════
   STATE
═══════════════════════════════════════════════ */
let current      = 0;
let answered     = new Array(TOTAL).fill(false);
let cheatCount   = 0;
let timerSeconds = DURATION;
let timerHandle  = null;
let examStarted  = false;
let isDescUpload = false; // true when on file upload tab (desc)

/* ═══════════════════════════════════════════════
   START EXAM
═══════════════════════════════════════════════ */
function startExam() {
    // Enter fullscreen
    document.documentElement.requestFullscreen().catch(() => {});
    document.getElementById('fsGate').style.display = 'none';
    document.getElementById('examForm').style.visibility = 'visible';
    examStarted = true;
    startTimer();
    updateUI();
}

/* ═══════════════════════════════════════════════
   TIMER
═══════════════════════════════════════════════ */
function startTimer() {
    timerHandle = setInterval(() => {
        timerSeconds--;
        if (timerSeconds <= 0) { clearInterval(timerHandle); autoSubmit(); return; }
        renderTimer();
    }, 1000);
    renderTimer();
}

function renderTimer() {
    const h  = Math.floor(timerSeconds / 3600);
    const m  = Math.floor((timerSeconds % 3600) / 60);
    const s  = timerSeconds % 60;
    const el = document.getElementById('timerDisplay');
    el.textContent = [h,m,s].map(n => String(n).padStart(2,'0')).join(':');
    el.classList.toggle('urgent', timerSeconds <= 300);
}

/* ═══════════════════════════════════════════════
   NAVIGATION
═══════════════════════════════════════════════ */
function goToQ(idx) {
    if (idx < 0 || idx >= TOTAL) return;
    document.getElementById('qcard'+current).style.display = 'none';
    if (document.getElementById('dot'+current))
        document.getElementById('dot'+current).classList.remove('current');

    current = idx;
    document.getElementById('qcard'+current).style.display = 'block';
    if (document.getElementById('dot'+current))
        document.getElementById('dot'+current).classList.add('current');

    updateUI();
    document.querySelector('.q-scroll').scrollTop = 0;
}

function nextQ() { if (current < TOTAL-1) goToQ(current+1); }
function prevQ() { if (current > 0) goToQ(current-1); }

function updateUI() {
    document.getElementById('btnPrev').disabled = (current === 0);
    const isLast = (current === TOTAL-1);
    document.getElementById('btnNext').style.display      = isLast ? 'none'  : '';
    document.getElementById('btnSubmitFinal').style.display = isLast ? '' : 'none';

    // Progress bar
    const pct = ((current+1) / TOTAL) * 100;
    document.getElementById('progressFill').style.width = pct+'%';

    // Answered count
    const cnt = answered.filter(Boolean).length;
    document.getElementById('answeredCount').textContent = cnt;
}

/* ═══════════════════════════════════════════════
   MCQ OPTION SELECTION
═══════════════════════════════════════════════ */
function selectOption(qIdx, key) {
    document.querySelectorAll('#opts'+qIdx+' .option-label').forEach(l => l.classList.remove('selected'));
    const lbl = document.getElementById('opt-'+qIdx+'-'+key);
    if (lbl) lbl.classList.add('selected');
    markAnswered(qIdx);
}

function markAnswered(qIdx) {
    answered[qIdx] = true;
    const dot = document.getElementById('dot'+qIdx);
    if (dot) {
        dot.classList.add('answered');
        // keep current class
        if (qIdx === current) dot.classList.add('current');
    }
    document.getElementById('answeredCount').textContent = answered.filter(Boolean).length;
}

/* ═══════════════════════════════════════════════
   DESCRIPTIVE TAB SWITCHER
═══════════════════════════════════════════════ */
function switchDescTab(qIdx, tab) {
    ['text','code','file'].forEach(t => {
        const panel = document.getElementById('desc-'+t+'-'+qIdx);
        const btn   = document.getElementById('tab-'+t+'-'+qIdx);
        if (panel) panel.classList.toggle('show', t === tab);
        if (btn)   btn.classList.toggle('active', t === tab);
        if (t === 'text') { if (panel) panel.style.display = (tab==='text'?'block':'none'); }
    });

    // File upload → temporarily relax proctoring
    isDescUpload = (tab === 'file');
    if (tab === 'file' && document.fullscreenElement) {
        document.exitFullscreen();
    } else if (tab !== 'file' && !document.fullscreenElement && examStarted) {
        document.documentElement.requestFullscreen().catch(() => {});
    }
}

/* ═══════════════════════════════════════════════
   CODE EDITOR
═══════════════════════════════════════════════ */
function handleCodeKey(e, qIdx) {
    if (e.key === 'Tab') {
        e.preventDefault();
        document.execCommand('insertText', false, '    ');
    }
}

function saveCode(qIdx) {
    const editor = document.getElementById('codeEditor'+qIdx);
    const hidden = document.getElementById('codeAnswer'+qIdx);
    if (editor && hidden) hidden.value = editor.innerText;
}

function updateLangLabel(qIdx) {
    const sel = document.getElementById('langSelect'+qIdx);
    const lbl = document.getElementById('langLabel'+qIdx);
    if (sel && lbl) lbl.textContent = sel.value;
}

function runCode(qIdx) {
    const editor = document.getElementById('codeEditor'+qIdx);
    const output = document.getElementById('codeOutput'+qIdx);
    const outTxt = document.getElementById('codeOutputText'+qIdx);
    const lang   = document.getElementById('langSelect'+qIdx)?.value;
    if (!editor || !output || !outTxt) return;
    const code = editor.innerText;
    output.classList.add('show');
    if (lang === 'javascript') {
        try {
            let logs = [];
            const origLog = console.log;
            console.log = (...a) => { logs.push(a.map(String).join(' ')); origLog(...a); };
            eval(code); // safe eval for sandbox env
            console.log = origLog;
            outTxt.textContent = logs.length ? logs.join('\n') : '(no console output)';
            outTxt.style.color = '#86efac';
        } catch(err) {
            outTxt.textContent = 'Error: '+err.message;
            outTxt.style.color = '#fca5a5';
        }
    } else {
        outTxt.textContent = '[Code preview only — server-side execution not available for '+lang+']';
        outTxt.style.color = '#fcd34d';
    }
}

/* ═══════════════════════════════════════════════
   FILE UPLOAD HELPERS
═══════════════════════════════════════════════ */
function previewFiles(qIdx) {
    const input   = document.getElementById('fileInput'+qIdx);
    const preview = document.getElementById('filePreview'+qIdx);
    if (!input || !preview) return;
    preview.innerHTML = '';
    Array.from(input.files).forEach(f => {
        const item = document.createElement('div');
        item.className = 'file-preview-item';
        const ext = f.name.split('.').pop().toLowerCase();
        const icon = ['pdf'].includes(ext) ? 'fa-file-pdf' :
                     ['doc','docx'].includes(ext) ? 'fa-file-word' :
                     ['jpg','jpeg','png','gif'].includes(ext) ? 'fa-file-image' :
                     ['zip','rar'].includes(ext) ? 'fa-file-zipper' : 'fa-file';
        item.innerHTML = `<i class="fa-solid ${icon} fpi-icon"></i>
            <div class="fpi-info"><div class="fpi-name">${f.name}</div>
            <div class="fpi-size">${(f.size/1024).toFixed(1)} KB</div></div>`;
        preview.appendChild(item);
    });
    if (input.files.length) markAnswered(qIdx);
}

function allowPasteInDesc(e) { return true; } // allow paste in descriptive text

function handleDragOver(e, qIdx) {
    e.preventDefault();
    document.getElementById('dropZone'+qIdx)?.classList.add('dragover');
}
function handleDragLeave(e, qIdx) {
    document.getElementById('dropZone'+qIdx)?.classList.remove('dragover');
}
function handleDrop(e, qIdx, qid) {
    e.preventDefault();
    document.getElementById('dropZone'+qIdx)?.classList.remove('dragover');
    const dt = e.dataTransfer;
    const input = document.getElementById('fileInput'+qIdx);
    if (input && dt.files.length) {
        // DataTransfer trick to set files
        const dta = new DataTransfer();
        Array.from(dt.files).forEach(f => dta.items.add(f));
        input.files = dta.files;
        previewFiles(qIdx);
    }
}

/* ═══════════════════════════════════════════════
   SUBMIT
═══════════════════════════════════════════════ */
function openConfirm() {
    const cnt = answered.filter(Boolean).length;
    document.getElementById('cs-answered').textContent   = cnt;
    document.getElementById('cs-unanswered').textContent = TOTAL - cnt;
    document.getElementById('confirmModal').style.display = 'flex';
}
function closeConfirm() {
    document.getElementById('confirmModal').style.display = 'none';
}
function doSubmit() {
    clearInterval(timerHandle);
    document.getElementById('cheatLogInput').value = cheatCount;
    document.getElementById('examForm').submit();
}
function autoSubmit() {
    alert('⏰ Time is up! Your exam is being submitted automatically.');
    doSubmit();
}

/* ═══════════════════════════════════════════════
   STRICT PROCTORING
═══════════════════════════════════════════════ */
function triggerViolation(msg) {
    if (!examStarted) return;
    if (isDescUpload) return; // relaxed during file upload
    cheatCount++;
    document.getElementById('cheatMsg').textContent   = msg;
    document.getElementById('cheatCount').textContent = `Warning ${cheatCount} / 3`;
    document.getElementById('cheatModal').style.display = 'flex';
    if (cheatCount >= 3) {
        setTimeout(() => {
            alert('Maximum violations reached. Exam is being submitted.');
            doSubmit();
        }, 1000);
    }
}

function dismissCheatModal() {
    document.getElementById('cheatModal').style.display = 'none';
    // Re-enter fullscreen
    if (!isDescUpload) document.documentElement.requestFullscreen().catch(() => {});
}

// Tab / window blur
window.addEventListener('blur', () => {
    if (!examStarted || isDescUpload) return;
    triggerViolation('You switched tabs or moved to another window. This is not allowed during the exam.');
});

// Fullscreen exit
document.addEventListener('fullscreenchange', () => {
    if (!examStarted || isDescUpload) return;
    if (!document.fullscreenElement) {
        triggerViolation('You exited fullscreen mode. The exam requires fullscreen at all times.');
    }
});

// Keyboard shortcuts disable
document.addEventListener('keydown', e => {
    if (!examStarted || isDescUpload) return;
    // Allow: arrow keys, tab (handled in code editor), enter, backspace, normal typing
    const blocked = ['F12','F5','F11'] ;
    const ctrlBlocked = ['c','v','u','s','p','a','i','j'];
    if (blocked.includes(e.key)) { e.preventDefault(); return; }
    if ((e.ctrlKey || e.metaKey) && ctrlBlocked.includes(e.key.toLowerCase())) {
        e.preventDefault();
        triggerViolation(`Keyboard shortcut Ctrl+${e.key.toUpperCase()} is disabled during the exam.`);
    }
});

// Right-click
document.addEventListener('contextmenu', e => {
    if (!examStarted || isDescUpload) { return true; }
    e.preventDefault();
    triggerViolation('Right-click is disabled during a proctored exam.');
});

// Copy / Cut
document.addEventListener('copy',  e => { if(examStarted && !isDescUpload) e.preventDefault(); });
document.addEventListener('cut',   e => { if(examStarted && !isDescUpload) e.preventDefault(); });
// Allow paste ONLY in descriptive text area
document.addEventListener('paste', e => {
    if (!examStarted) return;
    const tag = e.target.tagName.toLowerCase();
    if (tag === 'textarea') return; // allow in textarea
    e.preventDefault();
});

// DevTools detection
let devToolsOpen = false;
setInterval(() => {
    const threshold = 160;
    if (window.outerWidth - window.innerWidth > threshold || window.outerHeight - window.innerHeight > threshold) {
        if (!devToolsOpen && examStarted && !isDescUpload) {
            devToolsOpen = true;
            triggerViolation('Developer tools were detected. This is not allowed during the exam.');
        }
    } else { devToolsOpen = false; }
}, 1000);

/* ═══════════════════════════════════════════════
   INIT UI (desc tabs initial state)
═══════════════════════════════════════════════ */
document.querySelectorAll('.desc-text-wrap').forEach(el => el.style.display = 'block');
document.querySelectorAll('.code-editor-wrap').forEach(el => el.style.display = 'none');
document.querySelectorAll('.file-upload-wrap').forEach(el => el.style.display = 'none');
</script>
</body>
</html>