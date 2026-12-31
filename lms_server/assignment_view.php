<?php
define('ACCESS', true);
session_start();
require_once "config.php";

ini_set('display_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit;
}

$student_id    = (int)$_SESSION['student_id'];
$assignment_id = (int)($_GET['id'] ?? 0);

if (!$assignment_id) {
    header("Location: assignments.php");
    exit;
}

function esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// ── Fetch assignment + result ─────────────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT a.*, c.title AS course_name,
           r.obtained_marks, r.total_marks AS result_total,
           r.submitted_at, r.answers, r.file_path,
           r.per_question_marks
    FROM assignments a
    JOIN   courses c ON c.id = a.course_id
    LEFT JOIN assignment_results r
           ON r.assignment_id = a.id AND r.student_id = ?
    WHERE  a.id = ?
    LIMIT  1
");

$assignment = null;
if ($stmt) {
    $stmt->bind_param("ii", $student_id, $assignment_id);
    $stmt->execute();
    $assignment = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$assignment) {
    die("<div style='font-family:sans-serif;text-align:center;padding:60px'>
            <h2>Assignment Not Found</h2><a href='assignments.php'>← Back</a>
         </div>");
}

$submitted       = !empty($assignment['submitted_at']);
$student_answers = json_decode($assignment['answers'] ?? '[]', true) ?: [];

// per_question_marks: JSON map of question_id => marks_awarded (set by teacher)
$pq_marks = json_decode($assignment['per_question_marks'] ?? '{}', true) ?: [];

// Submitted file (descriptive upload)
$submitted_file = $assignment['file_path'] ?? null;

// ── Detect type ───────────────────────────────────────────────────────────────
$resolved_type = 'mcq';
$type_check = $conn->prepare("SELECT type FROM assignment_questions WHERE assignment_id = ? LIMIT 1");
if ($type_check) {
    $type_check->bind_param("i", $assignment_id);
    $type_check->execute();
    $type_row = $type_check->get_result()->fetch_assoc();
    $type_check->close();
    if ($type_row) {
        $resolved_type = strtolower(trim($type_row['type'])) === 'descriptive' ? 'descriptive' : 'mcq';
    }
}

// ── Fetch questions ───────────────────────────────────────────────────────────
$questions = [];
$q_stmt = $conn->prepare("SELECT * FROM assignment_questions WHERE assignment_id = ? ORDER BY id ASC");
if ($q_stmt) {
    $q_stmt->bind_param("i", $assignment_id);
    $q_stmt->execute();
    $q_res = $q_stmt->get_result();
    while ($r = $q_res->fetch_assoc()) { $questions[] = $r; }
    $q_stmt->close();
}

// ── Score ─────────────────────────────────────────────────────────────────────
$percentage = ($submitted && !empty($assignment['result_total']) && $assignment['result_total'] > 0)
    ? round(($assignment['obtained_marks'] / $assignment['result_total']) * 100)
    : null;

// ── MCQ breakdown using MARKS logic, not string comparison ───────────────────
// A question is "correct" only if awarded marks > 0 (or matches correct option)
// For descriptive, we rely solely on per_question_marks set by teacher
$correct_count = $wrong_count = $skipped_count = 0;
if ($submitted && $resolved_type === 'mcq') {
    foreach ($questions as $q) {
        $qid     = $q['id'];
        $correct = trim((string)($q['correct_option'] ?? ''));
        $ans     = $student_answers[$qid] ?? null;

        if ($ans === null || $ans === '') {
            $skipped_count++;
        } elseif (strcasecmp($ans, $correct) === 0) {
            $correct_count++;
        } else {
            $wrong_count++;
        }
    }
}

// ── Helper: get per-question state ───────────────────────────────────────────
// For MCQ  → compare answer to correct_option (string match)
// For DESC → check per_question_marks: >0 = correct, 0 = wrong, null = pending
function get_q_state($q, $type, $submitted, $student_answers, $pq_marks) {
    $qid = $q['id'];
    if (!$submitted) return 'none';

    $ans = $student_answers[$qid] ?? null;

    if ($type === 'mcq') {
        $correct = trim((string)($q['correct_option'] ?? ''));
        if ($ans === null || $ans === '') return 'skipped';
        return (strcasecmp($ans, $correct) === 0) ? 'correct' : 'wrong';
    }

    // Descriptive: use per_question_marks if available
    if (array_key_exists($qid, $pq_marks)) {
        $awarded = (float)$pq_marks[$qid];
        if ($awarded > 0)  return 'correct';
        if ($awarded === 0.0) return 'wrong';
    }

    // No marks entry yet → pending review
    if ($ans === null || $ans === '') return 'skipped';
    return 'pending'; // submitted but not yet graded
}

// Detect file type for preview
function file_icon($path) {
    $ext = strtolower(pathinfo($path ?? '', PATHINFO_EXTENSION));
    $map = [
        'pdf'  => ['fa-file-pdf',   '#dc2626'],
        'doc'  => ['fa-file-word',  '#2563eb'],
        'docx' => ['fa-file-word',  '#2563eb'],
        'ppt'  => ['fa-file-powerpoint', '#d97706'],
        'pptx' => ['fa-file-powerpoint', '#d97706'],
        'xls'  => ['fa-file-excel', '#16a34a'],
        'xlsx' => ['fa-file-excel', '#16a34a'],
        'zip'  => ['fa-file-zipper','#7c3aed'],
        'rar'  => ['fa-file-zipper','#7c3aed'],
        'jpg'  => ['fa-file-image', '#0891b2'],
        'jpeg' => ['fa-file-image', '#0891b2'],
        'png'  => ['fa-file-image', '#0891b2'],
        'gif'  => ['fa-file-image', '#0891b2'],
    ];
    return $map[$ext] ?? ['fa-file', '#7a8ba5'];
}

function is_image($path) {
    $ext = strtolower(pathinfo($path ?? '', PATHINFO_EXTENSION));
    return in_array($ext, ['jpg','jpeg','png','gif','webp']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Review: <?= esc($assignment['title']) ?> | Ionoxe LMS</title>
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
  --red:           #dc2626;
  --red-bg:        #fef2f2;
  --red-border:    rgba(220,38,38,0.18);
  --amber:         #d97706;
  --amber-bg:      #fffbeb;
  --amber-border:  rgba(217,119,6,0.2);
  --purple:        #7c3aed;
  --purple-bg:     #f5f3ff;
  --purple-border: rgba(124,58,237,0.18);
  --navy:          #1a1f2e;
  --body:          #2a3142;
  --muted:         #536275;
  --light:         #7a8ba5;
  --border:        #e8ecf4;
  --bg-page:       #f1f3f8;
  --bg-card:       #ffffff;
  --bg-soft:       #f8f9fc;
}
html { -webkit-text-size-adjust: 100%; }
body {
  font-family: 'Inter', sans-serif;
  background: var(--bg-page);
  color: var(--body);
  line-height: 1.5;
  min-height: 100vh;
  -webkit-tap-highlight-color: transparent;
}

/* ── TOPBAR ── */
.topbar {
  background: var(--bg-card);
  border-bottom: 1px solid var(--border);
  height: 56px;
  display: flex; align-items: center; justify-content: space-between;
  padding: 0 16px;
  position: sticky; top: 0; z-index: 50;
  gap: 10px;
}
.topbar-left { display: flex; align-items: center; gap: 10px; min-width: 0; flex: 1; }
.back-btn {
  display: flex; align-items: center; justify-content: center;
  width: 34px; height: 34px; border-radius: 8px;
  border: 1px solid var(--border); background: var(--bg-soft);
  text-decoration: none; color: var(--muted); flex-shrink: 0;
  transition: background 0.15s, color 0.15s;
}
.back-btn:hover { background: var(--bg-card); color: var(--navy); }
.back-btn i { font-size: 13px; }
.topbar-meta { min-width: 0; flex: 1; }
.topbar-label { font-size: 9px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.7px; display: block; margin-bottom: 1px; }
.topbar-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 13px; font-weight: 700; color: var(--navy); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
.print-btn {
  display: flex; align-items: center; gap: 6px;
  background: var(--bg-soft); border: 1px solid var(--border);
  border-radius: 8px; padding: 7px 12px;
  font-size: 12px; font-weight: 600; color: var(--muted);
  cursor: pointer; text-decoration: none; white-space: nowrap; flex-shrink: 0;
  transition: background 0.15s, color 0.15s;
}
.print-btn:hover { background: var(--bg-card); color: var(--navy); }
.print-btn i { font-size: 11px; }

/* ── MOBILE SCORE CARD ── */
.score-hero {
  background: var(--navy); margin: 12px 12px 0;
  border-radius: 14px; padding: 20px; color: #fff;
  position: relative; overflow: hidden;
}
.score-hero::before {
  content: ''; position: absolute; top: -50px; right: -50px;
  width: 160px; height: 160px; border-radius: 50%;
  background: radial-gradient(circle, rgba(249,115,22,0.18), transparent 70%);
  pointer-events: none;
}
.score-hero::after {
  content: ''; position: absolute; bottom: -40px; left: -30px;
  width: 120px; height: 120px; border-radius: 50%;
  background: radial-gradient(circle, rgba(22,163,74,0.12), transparent 70%);
  pointer-events: none;
}
.score-inner { position: relative; z-index: 1; }
.score-eyebrow { font-size: 9px; font-weight: 700; color: rgba(255,255,255,0.4); text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 6px; }
.score-number { font-family: 'IBM Plex Sans', sans-serif; font-size: 52px; font-weight: 700; line-height: 1; color: #fff; margin-bottom: 4px; }
.score-number span { font-size: 22px; opacity: 0.45; margin-left: 1px; }
.score-msg { font-size: 11px; color: rgba(255,255,255,0.45); margin-bottom: 14px; }
.score-arc { width: 100%; height: 5px; background: rgba(255,255,255,0.08); border-radius: 100px; overflow: hidden; margin-bottom: 16px; }
.score-arc-fill { height: 100%; border-radius: 100px; background: linear-gradient(90deg, var(--orange), var(--green)); }
.score-divider { border: none; border-top: 1px solid rgba(255,255,255,0.08); margin-bottom: 14px; }
.score-rows { display: flex; flex-direction: column; gap: 8px; }
.score-row { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.score-row-label { font-size: 9px; font-weight: 700; color: rgba(255,255,255,0.32); text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; }
.score-row-val { font-size: 12px; font-weight: 700; color: rgba(255,255,255,0.82); text-align: right; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 65%; }

/* ── BREAKDOWN PILLS ── */
.breakdown-row { display: grid; grid-template-columns: repeat(3,1fr); gap: 8px; margin: 10px 12px 0; }
.bk-cell { border-radius: 10px; padding: 12px 8px; text-align: center; border: 1px solid; }
.bk-num { font-family: 'IBM Plex Sans', sans-serif; font-size: 22px; font-weight: 700; line-height: 1; }
.bk-label { font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 4px; opacity: 0.7; }
.bk-correct { background: var(--green-bg); border-color: var(--green-border); color: var(--green); }
.bk-wrong   { background: var(--red-bg);   border-color: var(--red-border);   color: var(--red); }
.bk-skipped { background: var(--amber-bg); border-color: var(--amber-border); color: var(--amber); }

/* ── NOT-YET CARD ── */
.notyet-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 14px; padding: 18px; margin: 12px 12px 0; }
.notyet-icon { width: 40px; height: 40px; border-radius: 10px; background: var(--amber-bg); border: 1px solid var(--amber-border); display: flex; align-items: center; justify-content: center; font-size: 17px; color: var(--amber); margin-bottom: 12px; }
.notyet-title { font-family: 'IBM Plex Sans', sans-serif; font-size: 14px; font-weight: 700; color: var(--navy); margin-bottom: 3px; }
.notyet-sub { font-size: 12px; color: var(--light); margin-bottom: 14px; }
.notyet-rows { display: flex; flex-direction: column; gap: 8px; border-top: 1px solid var(--border); padding-top: 12px; }
.notyet-row { display: flex; justify-content: space-between; align-items: center; }
.notyet-row-label { font-size: 10px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.5px; }
.notyet-row-val { font-size: 12px; font-weight: 700; color: var(--navy); text-align: right; max-width: 60%; overflow: hidden; text-overflow: ellipsis; }

/* ── INFO NOTE ── */
.info-note { border-radius: 10px; padding: 11px 14px; display: flex; align-items: flex-start; gap: 9px; font-size: 12px; font-weight: 500; line-height: 1.6; border: 1px solid; margin: 10px 12px 0; }
.info-note i { font-size: 12px; flex-shrink: 0; margin-top: 1px; }
.info-amber { background: var(--amber-bg); border-color: var(--amber-border); color: #92400e; }
.info-amber i { color: var(--amber); }
.info-slate { background: var(--bg-soft); border-color: var(--border); color: var(--muted); }
.info-slate i { color: var(--light); }

/* ── SUBMITTED FILE CARD ── */
.file-submit-card {
  background: var(--bg-card); border: 1px solid var(--border);
  border-radius: 12px; padding: 16px; margin: 10px 12px 0;
}
.file-submit-label { font-size: 9px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.7px; margin-bottom: 12px; display: flex; align-items: center; gap: 6px; }
.file-submit-label i { font-size: 11px; color: var(--orange); }

.file-preview-img { width: 100%; max-height: 180px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border); margin-bottom: 10px; cursor: pointer; }

.file-row {
  display: flex; align-items: center; gap: 12px;
  background: var(--bg-soft); border: 1px solid var(--border);
  border-radius: 10px; padding: 12px;
}
.file-icon-wrap {
  width: 40px; height: 40px; border-radius: 9px;
  display: flex; align-items: center; justify-content: center;
  background: var(--bg-card); border: 1px solid var(--border);
  font-size: 18px; flex-shrink: 0;
}
.file-info { flex: 1; min-width: 0; }
.file-name { font-size: 12px; font-weight: 700; color: var(--navy); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.file-ext  { font-size: 10px; color: var(--light); text-transform: uppercase; margin-top: 2px; }
.file-actions { display: flex; gap: 6px; flex-shrink: 0; }
.file-btn {
  display: flex; align-items: center; gap: 5px;
  padding: 7px 12px; border-radius: 7px;
  font-size: 11px; font-weight: 700;
  text-decoration: none; border: 1px solid;
  transition: opacity 0.15s, transform 0.1s; cursor: pointer;
}
.file-btn:hover { opacity: 0.85; transform: translateY(-1px); }
.file-btn-view { background: var(--orange-bg); border-color: var(--orange-border); color: var(--orange-dark); }
.file-btn-dl   { background: var(--green-bg); border-color: var(--green-border); color: var(--green-dark); }
.file-btn i { font-size: 10px; }

/* ── BACK CARD ── */
.back-card { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 13px; border-radius: 10px; background: var(--bg-card); border: 1px solid var(--border); font-size: 13px; font-weight: 600; color: var(--muted); text-decoration: none; margin: 10px 12px 0; transition: background 0.15s, color 0.15s; }
.back-card:hover { background: var(--bg-soft); color: var(--navy); }
.back-card i { font-size: 12px; }

/* ── QUESTIONS ── */
.questions-wrap { padding: 14px 12px 32px; display: flex; flex-direction: column; gap: 12px; }
.section-label { font-size: 10px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.7px; padding: 0 2px; margin-bottom: -4px; }

.q-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; border-left-width: 3px; }
.q-card.state-correct { border-left-color: var(--green); }
.q-card.state-wrong   { border-left-color: var(--red); }
.q-card.state-skipped { border-left-color: var(--amber); }
.q-card.state-pending { border-left-color: var(--purple); }
.q-card.state-none    { border-left-color: var(--border); }

.q-header { padding: 10px 16px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border); background: var(--bg-soft); gap: 8px; }
.q-header-left { display: flex; align-items: center; gap: 8px; min-width: 0; flex-wrap: wrap; }
.q-num { font-size: 9px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.6px; white-space: nowrap; }
.q-state-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 9px; font-weight: 700; padding: 3px 8px; border-radius: 100px; border: 1px solid; text-transform: uppercase; letter-spacing: 0.4px; white-space: nowrap; }

.badge-correct { background: var(--green-bg);   border-color: var(--green-border);  color: var(--green); }
.badge-wrong   { background: var(--red-bg);      border-color: var(--red-border);    color: var(--red); }
.badge-skipped { background: var(--amber-bg);    border-color: var(--amber-border);  color: var(--amber); }
.badge-pending { background: var(--purple-bg);   border-color: var(--purple-border); color: var(--purple); }
.badge-none    { background: var(--bg-soft);     border-color: var(--border);        color: var(--light); }

/* Per-question marks badge */
.q-marks-badge {
  display: inline-flex; align-items: center; gap: 4px;
  font-size: 9px; font-weight: 700; padding: 3px 8px;
  border-radius: 100px; border: 1px solid;
  background: var(--orange-bg); border-color: var(--orange-border); color: var(--orange-dark);
  white-space: nowrap;
}

.q-pts { font-size: 10px; font-weight: 700; color: var(--light); background: var(--bg-card); border: 1px solid var(--border); padding: 3px 8px; border-radius: 6px; white-space: nowrap; flex-shrink: 0; }

.q-body { padding: 16px; }
.q-text { font-size: 14px; font-weight: 600; color: var(--navy); line-height: 1.65; margin-bottom: 16px; word-break: break-word; }

/* Options */
.options { display: flex; flex-direction: column; gap: 8px; }
.option { display: flex; align-items: center; gap: 10px; padding: 11px 13px; border-radius: 9px; border: 1px solid var(--border); font-size: 13px; font-weight: 500; color: var(--body); background: var(--bg-soft); }
.option-key { width: 26px; height: 26px; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; background: var(--bg-card); border: 1px solid var(--border); color: var(--light); flex-shrink: 0; }
.option-text { flex: 1; line-height: 1.45; word-break: break-word; }
.option-icon { font-size: 13px; flex-shrink: 0; }

.option.opt-correct-selected   { background: var(--green-bg); border-color: var(--green); color: var(--green-dark); }
.option.opt-correct-selected .option-key { background: var(--green); color: #fff; border-color: var(--green); }
.option.opt-wrong-selected     { background: var(--red-bg); border-color: var(--red); color: var(--red); }
.option.opt-wrong-selected .option-key { background: var(--red); color: #fff; border-color: var(--red); }
.option.opt-correct-unselected { background: var(--green-bg); border-color: rgba(22,163,74,0.35); border-style: dashed; color: var(--green-dark); }
.option.opt-correct-unselected .option-key { background: var(--green-bg); color: var(--green); border-color: var(--green-border); }
.option.opt-highlight          { background: var(--green-bg); border-color: var(--green); color: var(--green-dark); }
.option.opt-highlight .option-key { background: var(--green); color: #fff; border-color: var(--green); }

.correct-callout { display: flex; align-items: center; gap: 8px; margin-top: 12px; background: var(--green-bg); border: 1px solid var(--green-border); border-radius: 8px; padding: 10px 13px; font-size: 12px; font-weight: 600; color: var(--green-dark); }
.correct-callout i { font-size: 11px; color: var(--green); }

/* Descriptive */
.desc-box { background: var(--bg-soft); border: 1px solid var(--border); border-radius: 10px; padding: 14px; }
.desc-box-label { font-size: 9px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 9px; }
.desc-box-text { font-size: 13px; font-weight: 500; color: var(--body); line-height: 1.7; word-break: break-word; }
.desc-empty { color: var(--light); font-style: italic; }
.desc-placeholder { border: 1px dashed var(--border); border-radius: 10px; padding: 20px 16px; text-align: center; color: var(--light); }
.desc-placeholder i { font-size: 22px; display: block; margin-bottom: 8px; opacity: 0.4; }
.desc-placeholder p { font-size: 12px; font-weight: 600; }
.desc-placeholder span { font-size: 11px; opacity: 0.6; display: block; margin-top: 3px; }

/* Inline file inside q-body (desc per-question file) */
.q-file-row {
  margin-top: 12px; display: flex; align-items: center; gap: 10px;
  background: var(--bg-soft); border: 1px solid var(--border);
  border-radius: 9px; padding: 11px 13px;
}
.q-file-icon { font-size: 20px; flex-shrink: 0; }
.q-file-info { flex: 1; min-width: 0; }
.q-file-name { font-size: 12px; font-weight: 700; color: var(--navy); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.q-file-ext  { font-size: 10px; color: var(--light); text-transform: uppercase; margin-top: 1px; }
.q-file-actions { display: flex; gap: 6px; }

/* Pending grading notice */
.pending-notice { margin-top: 12px; display: flex; align-items: center; gap: 8px; background: var(--purple-bg); border: 1px solid var(--purple-border); border-radius: 8px; padding: 10px 13px; font-size: 12px; font-weight: 600; color: var(--purple); }
.pending-notice i { font-size: 11px; }

/* Per-question marks row */
.pq-marks-row { margin-top: 10px; display: flex; align-items: center; justify-content: space-between; padding: 10px 13px; background: var(--bg-soft); border: 1px solid var(--border); border-radius: 8px; }
.pq-marks-label { font-size: 11px; font-weight: 600; color: var(--muted); }
.pq-marks-val { font-family: 'IBM Plex Sans', sans-serif; font-size: 14px; font-weight: 700; }
.pq-marks-val.good { color: var(--green); }
.pq-marks-val.bad  { color: var(--red); }
.pq-marks-val.pend { color: var(--purple); }

/* Empty state */
.empty-state { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 40px 20px; text-align: center; color: var(--light); }
.empty-state i { font-size: 28px; opacity: 0.25; display: block; margin-bottom: 10px; }
.empty-state p { font-size: 13px; font-weight: 600; }

/* Image lightbox */
.lightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 999; align-items: center; justify-content: center; padding: 16px; }
.lightbox.open { display: flex; }
.lightbox img { max-width: 100%; max-height: 90vh; border-radius: 10px; object-fit: contain; }
.lightbox-close { position: absolute; top: 16px; right: 16px; background: rgba(255,255,255,0.1); border: none; color: #fff; width: 36px; height: 36px; border-radius: 50%; font-size: 18px; cursor: pointer; display: flex; align-items: center; justify-content: center; }

/* ── DESKTOP ── */
@media (min-width: 860px) {
  .score-hero, .breakdown-row, .notyet-card, .info-note, .back-card, .file-submit-card { display: none !important; }

  .page-wrap { max-width: 1100px; margin: 0 auto; padding: 28px 24px 60px; display: grid; grid-template-columns: 290px 1fr; gap: 24px; align-items: start; }
  .desktop-sidebar { display: flex !important; flex-direction: column; gap: 14px; position: sticky; top: 72px; }
  .questions-wrap { padding: 0; }

  .ds-score-card { display: block !important; background: var(--navy); border-radius: 14px; padding: 22px; color: #fff; position: relative; overflow: hidden; }
  .ds-score-card::before { content: ''; position: absolute; top: -50px; right: -50px; width: 160px; height: 160px; border-radius: 50%; background: radial-gradient(circle, rgba(249,115,22,0.16), transparent 70%); pointer-events: none; }
  .ds-score-card::after  { content: ''; position: absolute; bottom: -40px; left: -30px; width: 120px; height: 120px; border-radius: 50%; background: radial-gradient(circle, rgba(22,163,74,0.10), transparent 70%); pointer-events: none; }

  .ds-breakdown { display: block !important; background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 16px; }
  .ds-breakdown-title { font-size: 10px; font-weight: 700; color: var(--light); text-transform: uppercase; letter-spacing: 0.7px; margin-bottom: 12px; }
  .ds-breakdown-grid { display: grid; grid-template-columns: repeat(3,1fr); gap: 8px; }

  .ds-notyet { display: block !important; background: var(--bg-card); border: 1px solid var(--border); border-radius: 14px; padding: 20px; }
  .ds-file-card { display: block !important; background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 16px; }

  .ds-info-amber, .ds-info-slate { display: flex !important; margin: 0; }
  .ds-back { display: flex !important; align-items: center; justify-content: center; gap: 8px; padding: 11px; border-radius: 10px; background: var(--bg-soft); border: 1px solid var(--border); font-size: 13px; font-weight: 600; color: var(--muted); text-decoration: none; transition: background 0.15s, color 0.15s; }
  .ds-back:hover { background: var(--bg-card); color: var(--navy); }
  .ds-back i { font-size: 12px; }
  .section-label { display: none; }
}

.desktop-sidebar { display: none; }
.ds-score-card, .ds-breakdown, .ds-notyet, .ds-info-amber, .ds-info-slate, .ds-back, .ds-file-card { display: none; }

@media print {
  .topbar, .print-btn, .back-btn, .back-card, .ds-back, .lightbox { display: none !important; }
  body { background: #fff; }
  .q-card { break-inside: avoid; }
}
</style>
</head>
<body>

<!-- ══ TOPBAR ══ -->
<nav class="topbar">
  <div class="topbar-left">
    <a href="assignments.php" class="back-btn"><i class="fa-solid fa-arrow-left"></i></a>
    <div class="topbar-meta">
      <span class="topbar-label"><?= $submitted ? 'Assignment Review' : 'Assignment Preview' ?></span>
      <span class="topbar-title"><?= esc($assignment['title']) ?></span>
    </div>
  </div>
  <?php if($submitted): ?>
  <button onclick="window.print()" class="print-btn"><i class="fa-solid fa-print"></i> Print</button>
  <?php endif; ?>
</nav>

<!-- ══ MOBILE BLOCKS ══ -->
<?php if($submitted): ?>
<div class="score-hero">
  <div class="score-inner">
    <div class="score-eyebrow">Your Score</div>
    <div class="score-number"><?= $percentage ?? '—' ?><span>%</span></div>
    <div class="score-msg"><?= $percentage >= 80 ? '🎉 Excellent work!' : ($percentage >= 50 ? '👍 Good effort!' : ($percentage !== null ? '📚 Keep practising!' : '⏳ Awaiting grading')) ?></div>
    <div class="score-arc"><div class="score-arc-fill" style="width:<?= $percentage ?? 0 ?>%"></div></div>
    <hr class="score-divider">
    <div class="score-rows">
      <div class="score-row"><span class="score-row-label">Points</span><span class="score-row-val"><?= $assignment['obtained_marks'] ?? '—' ?> / <?= $assignment['result_total'] ?? $assignment['total_marks'] ?></span></div>
      <div class="score-row"><span class="score-row-label">Course</span><span class="score-row-val"><?= esc($assignment['course_name']) ?></span></div>
      <div class="score-row"><span class="score-row-label">Submitted</span><span class="score-row-val"><?= date('d M, h:i A', strtotime($assignment['submitted_at'])) ?></span></div>
    </div>
  </div>
</div>
<?php if($resolved_type === 'mcq'): ?>
<div class="breakdown-row">
  <div class="bk-cell bk-correct"><div class="bk-num"><?= $correct_count ?></div><div class="bk-label">Correct</div></div>
  <div class="bk-cell bk-wrong">  <div class="bk-num"><?= $wrong_count ?></div>  <div class="bk-label">Wrong</div></div>
  <div class="bk-cell bk-skipped"><div class="bk-num"><?= $skipped_count ?></div><div class="bk-label">Skipped</div></div>
</div>
<?php endif; ?>

<?php if($submitted_file): ?>
<?php [$ficon, $fcolor] = file_icon($submitted_file); ?>
<div class="file-submit-card">
  <div class="file-submit-label"><i class="fa-solid fa-paperclip"></i> Submitted File</div>
  <?php if(is_image($submitted_file)): ?>
  <img src="<?= esc($submitted_file) ?>" class="file-preview-img" onclick="openLightbox('<?= esc($submitted_file) ?>')" alt="Submitted file">
  <?php endif; ?>
  <div class="file-row">
    <div class="file-icon-wrap"><i class="fa-solid <?= $ficon ?>" style="color:<?= $fcolor ?>"></i></div>
    <div class="file-info">
      <div class="file-name"><?= esc(basename($submitted_file)) ?></div>
      <div class="file-ext"><?= strtoupper(pathinfo($submitted_file, PATHINFO_EXTENSION)) ?> File</div>
    </div>
    <div class="file-actions">
      <?php if(is_image($submitted_file)): ?>
      <button class="file-btn file-btn-view" onclick="openLightbox('<?= esc($submitted_file) ?>')"><i class="fa-solid fa-eye"></i> View</button>
      <?php else: ?>
      <a href="<?= esc($submitted_file) ?>" target="_blank" class="file-btn file-btn-view"><i class="fa-solid fa-eye"></i> View</a>
      <?php endif; ?>
      <a href="<?= esc($submitted_file) ?>" download class="file-btn file-btn-dl"><i class="fa-solid fa-download"></i> Save</a>
    </div>
  </div>
</div>
<?php endif; ?>

<?php else: ?>
<div class="notyet-card">
  <div class="notyet-icon"><i class="fa-solid fa-<?= $resolved_type === 'descriptive' ? 'file-lines' : 'list-check' ?>"></i></div>
  <div class="notyet-title"><?= esc($assignment['title']) ?></div>
  <div class="notyet-sub">This assignment was not submitted.</div>
  <div class="notyet-rows">
    <div class="notyet-row"><span class="notyet-row-label">Course</span><span class="notyet-row-val"><?= esc($assignment['course_name']) ?></span></div>
    <div class="notyet-row"><span class="notyet-row-label">Total Marks</span><span class="notyet-row-val"><?= (int)$assignment['total_marks'] ?></span></div>
    <div class="notyet-row"><span class="notyet-row-label">Questions</span><span class="notyet-row-val"><?= count($questions) ?></span></div>
  </div>
</div>
<?php if($resolved_type === 'mcq'): ?>
<div class="info-note info-amber"><i class="fa-solid fa-circle-info"></i><span>You did not attempt this assignment. Correct answers are highlighted below.</span></div>
<?php else: ?>
<div class="info-note info-slate"><i class="fa-regular fa-eye"></i><span>Questions shown for reference. No submission recorded.</span></div>
<?php endif; ?>
<?php endif; ?>

<a href="assignments.php" class="back-card"><i class="fa-solid fa-arrow-left"></i> Back to Assignments</a>

<!-- ══ DESKTOP LAYOUT ══ -->
<div class="page-wrap">
  <aside class="desktop-sidebar">

    <?php if($submitted): ?>
    <div class="ds-score-card">
      <div style="position:relative;z-index:1;">
        <div class="score-eyebrow">Your Score</div>
        <div class="score-number" style="font-family:'IBM Plex Sans',sans-serif;font-size:52px;font-weight:700;line-height:1;color:#fff;margin-bottom:4px;"><?= $percentage ?? '—' ?><span style="font-size:22px;opacity:0.45;margin-left:1px;">%</span></div>
        <div class="score-msg"><?= $percentage >= 80 ? '🎉 Excellent work!' : ($percentage >= 50 ? '👍 Good effort!' : ($percentage !== null ? '📚 Keep practising!' : '⏳ Awaiting grading')) ?></div>
        <div class="score-arc" style="margin-bottom:16px;"><div class="score-arc-fill" style="width:<?= $percentage ?? 0 ?>%"></div></div>
        <hr class="score-divider">
        <div class="score-rows">
          <div class="score-row"><span class="score-row-label">Points</span><span class="score-row-val"><?= $assignment['obtained_marks'] ?? '—' ?> / <?= $assignment['result_total'] ?? $assignment['total_marks'] ?></span></div>
          <div class="score-row"><span class="score-row-label">Course</span><span class="score-row-val"><?= esc($assignment['course_name']) ?></span></div>
          <div class="score-row"><span class="score-row-label">Submitted</span><span class="score-row-val"><?= date('d M, h:i A', strtotime($assignment['submitted_at'])) ?></span></div>
        </div>
      </div>
    </div>

    <?php if($resolved_type === 'mcq'): ?>
    <div class="ds-breakdown">
      <div class="ds-breakdown-title">Question Breakdown</div>
      <div class="ds-breakdown-grid">
        <div class="bk-cell bk-correct"><div class="bk-num"><?= $correct_count ?></div><div class="bk-label">Correct</div></div>
        <div class="bk-cell bk-wrong">  <div class="bk-num"><?= $wrong_count ?></div>  <div class="bk-label">Wrong</div></div>
        <div class="bk-cell bk-skipped"><div class="bk-num"><?= $skipped_count ?></div><div class="bk-label">Skipped</div></div>
      </div>
    </div>
    <?php endif; ?>

    <?php if($submitted_file): ?>
    <?php [$ficon2, $fcolor2] = file_icon($submitted_file); ?>
    <div class="ds-file-card">
      <div class="file-submit-label"><i class="fa-solid fa-paperclip"></i> Submitted File</div>
      <?php if(is_image($submitted_file)): ?>
      <img src="<?= esc($submitted_file) ?>" class="file-preview-img" onclick="openLightbox('<?= esc($submitted_file) ?>')" alt="Preview" style="margin-bottom:10px;">
      <?php endif; ?>
      <div class="file-row">
        <div class="file-icon-wrap"><i class="fa-solid <?= $ficon2 ?>" style="color:<?= $fcolor2 ?>"></i></div>
        <div class="file-info">
          <div class="file-name"><?= esc(basename($submitted_file)) ?></div>
          <div class="file-ext"><?= strtoupper(pathinfo($submitted_file, PATHINFO_EXTENSION)) ?> File</div>
        </div>
        <div class="file-actions" style="flex-direction:column;">
          <?php if(is_image($submitted_file)): ?>
          <button class="file-btn file-btn-view" onclick="openLightbox('<?= esc($submitted_file) ?>')"><i class="fa-solid fa-eye"></i> View</button>
          <?php else: ?>
          <a href="<?= esc($submitted_file) ?>" target="_blank" class="file-btn file-btn-view"><i class="fa-solid fa-eye"></i> View</a>
          <?php endif; ?>
          <a href="<?= esc($submitted_file) ?>" download class="file-btn file-btn-dl"><i class="fa-solid fa-download"></i> Download</a>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <div class="ds-notyet">
      <div class="notyet-icon"><i class="fa-solid fa-<?= $resolved_type === 'descriptive' ? 'file-lines' : 'list-check' ?>"></i></div>
      <div class="notyet-title"><?= esc($assignment['title']) ?></div>
      <div class="notyet-sub">This assignment was not submitted.</div>
      <div class="notyet-rows">
        <div class="notyet-row"><span class="notyet-row-label">Course</span><span class="notyet-row-val"><?= esc($assignment['course_name']) ?></span></div>
        <div class="notyet-row"><span class="notyet-row-label">Total Marks</span><span class="notyet-row-val"><?= (int)$assignment['total_marks'] ?></span></div>
        <div class="notyet-row"><span class="notyet-row-label">Questions</span><span class="notyet-row-val"><?= count($questions) ?></span></div>
      </div>
    </div>
    <?php if($resolved_type === 'mcq'): ?>
    <div class="info-note info-amber ds-info-amber"><i class="fa-solid fa-circle-info"></i><span>You did not attempt this assignment. Correct answers are highlighted below.</span></div>
    <?php else: ?>
    <div class="info-note info-slate ds-info-slate"><i class="fa-regular fa-eye"></i><span>Questions shown for reference. No submission recorded.</span></div>
    <?php endif; ?>
    <?php endif; ?>

    <a href="assignments.php" class="ds-back"><i class="fa-solid fa-arrow-left"></i> Back to Assignments</a>
  </aside>

  <!-- ══ QUESTIONS ══ -->
  <div class="questions-wrap">
    <div class="section-label">Questions — <?= count($questions) ?> Total</div>

    <?php if(empty($questions)): ?>
    <div class="empty-state"><i class="fa-regular fa-file-circle-question"></i><p>No questions found for this assignment.</p></div>
    <?php endif; ?>

    <?php foreach($questions as $i => $q):
      $qid         = $q['id'];
      $type        = strtolower(trim($q['type'] ?? 'mcq'));
      $options     = json_decode($q['options'] ?? '[]', true) ?: [];
      $correct     = trim((string)($q['correct_option'] ?? ''));
      $student_ans = $submitted ? ($student_answers[$qid] ?? null) : null;

      // Per-question file (if stored individually)
      $q_file      = $student_answers['file_'.$qid] ?? null; // optional per-q file key

      // ── CORRECT STATE LOGIC ──────────────────────────────────────────────────
      // MCQ:         string match against correct_option
      // Descriptive: per_question_marks[qid] → > 0 = correct, 0 = wrong, absent = pending
      // Never rely on total obtained_marks === 0 to mark ALL questions wrong
      $q_state = get_q_state($q, $type, $submitted, $student_answers, $pq_marks);

      // Per-question awarded marks (for display)
      $q_awarded   = array_key_exists($qid, $pq_marks) ? (float)$pq_marks[$qid] : null;
      $q_max       = (int)$q['marks'];

      $badge_map = [
        'correct' => ['badge-correct','fa-circle-check','Correct'],
        'wrong'   => ['badge-wrong',  'fa-circle-xmark','Wrong'],
        'skipped' => ['badge-skipped','fa-minus-circle','Skipped'],
        'pending' => ['badge-pending','fa-clock',       'Pending Review'],
        'none'    => ['badge-none',   'fa-circle',      'Not Attempted'],
      ];
      [$b_class, $b_icon, $b_label] = $badge_map[$q_state];
    ?>
    <div class="q-card state-<?= $q_state ?>">

      <div class="q-header">
        <div class="q-header-left">
          <span class="q-num">Q<?= $i + 1 ?></span>
          <span class="q-state-badge <?= $b_class ?>">
            <i class="fa-solid <?= $b_icon ?>"></i> <?= $b_label ?>
          </span>
          <?php if($submitted && $q_awarded !== null): ?>
          <span class="q-marks-badge">
            <i class="fa-solid fa-star"></i>
            <?= $q_awarded ?>/<?= $q_max ?> marks
          </span>
          <?php endif; ?>
        </div>
        <span class="q-pts"><?= $q_max ?> pts</span>
      </div>

      <div class="q-body">
        <div class="q-text"><?= nl2br(esc($q['question'])) ?></div>

        <?php if($type === 'mcq'): ?>
        <!-- ── MCQ ── -->
        <div class="options">
          <?php foreach($options as $k => $v):
            $is_correct  = (strcasecmp($k, $correct) === 0);
            $is_selected = ($student_ans !== null && strcasecmp($k, $student_ans) === 0);
            if ($submitted) {
              if ($is_selected && $is_correct)      $opt_class = 'opt-correct-selected';
              elseif ($is_selected && !$is_correct) $opt_class = 'opt-wrong-selected';
              elseif ($is_correct)                  $opt_class = 'opt-correct-unselected';
              else                                  $opt_class = '';
            } else {
              $opt_class = $is_correct ? 'opt-highlight' : '';
            }
            $icon = '';
            if ($submitted) {
              if ($is_selected && $is_correct)      $icon = '<i class="fa-solid fa-check option-icon" style="color:var(--green)"></i>';
              elseif ($is_selected && !$is_correct) $icon = '<i class="fa-solid fa-xmark option-icon" style="color:var(--red)"></i>';
              elseif ($is_correct)                  $icon = '<i class="fa-regular fa-circle-check option-icon" style="color:var(--green)"></i>';
            } else {
              if ($is_correct) $icon = '<i class="fa-solid fa-check option-icon" style="color:var(--green)"></i>';
            }
          ?>
          <div class="option <?= $opt_class ?>">
            <span class="option-key"><?= esc($k) ?></span>
            <span class="option-text"><?= esc($v) ?></span>
            <?= $icon ?>
          </div>
          <?php endforeach; ?>
        </div>
        <?php if(!$submitted): ?>
        <div class="correct-callout"><i class="fa-solid fa-lightbulb"></i> Correct Answer: <strong><?= esc($correct) ?></strong></div>
        <?php endif; ?>

        <?php elseif($type === 'descriptive'): ?>
        <!-- ── DESCRIPTIVE ── -->
        <?php if($submitted && ($student_ans || $q_file)): ?>
          <?php if($student_ans): ?>
          <div class="desc-box">
            <div class="desc-box-label">Your Answer</div>
            <div class="desc-box-text"><?= nl2br(esc($student_ans)) ?></div>
          </div>
          <?php endif; ?>

          <?php if($q_file): ?>
          <?php [$qficon, $qfcolor] = file_icon($q_file); ?>
          <div class="q-file-row">
            <i class="fa-solid <?= $qficon ?> q-file-icon" style="color:<?= $qfcolor ?>"></i>
            <div class="q-file-info">
              <div class="q-file-name"><?= esc(basename($q_file)) ?></div>
              <div class="q-file-ext"><?= strtoupper(pathinfo($q_file, PATHINFO_EXTENSION)) ?> attachment</div>
            </div>
            <div class="q-file-actions">
              <?php if(is_image($q_file)): ?>
              <button class="file-btn file-btn-view" onclick="openLightbox('<?= esc($q_file) ?>')"><i class="fa-solid fa-eye"></i></button>
              <?php else: ?>
              <a href="<?= esc($q_file) ?>" target="_blank" class="file-btn file-btn-view"><i class="fa-solid fa-eye"></i></a>
              <?php endif; ?>
              <a href="<?= esc($q_file) ?>" download class="file-btn file-btn-dl"><i class="fa-solid fa-download"></i></a>
            </div>
          </div>
          <?php endif; ?>

          <?php if($q_state === 'pending'): ?>
          <div class="pending-notice"><i class="fa-solid fa-clock"></i> Awaiting teacher review &amp; grading</div>
          <?php elseif($q_awarded !== null): ?>
          <div class="pq-marks-row">
            <span class="pq-marks-label">Marks Awarded</span>
            <span class="pq-marks-val <?= $q_awarded > 0 ? 'good' : 'bad' ?>"><?= $q_awarded ?> / <?= $q_max ?></span>
          </div>
          <?php endif; ?>

        <?php elseif($submitted): ?>
          <div class="desc-box">
            <div class="desc-box-label">Your Submission</div>
            <div class="desc-box-text desc-empty">No answer was recorded.</div>
          </div>
        <?php else: ?>
          <div class="desc-placeholder">
            <i class="fa-regular fa-file-lines"></i>
            <p>Descriptive Question</p>
            <span>You did not submit an answer for this assignment.</span>
          </div>
        <?php endif; ?>

        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ── LIGHTBOX ── -->
<div class="lightbox" id="lightbox" onclick="closeLightbox()">
  <button class="lightbox-close" onclick="closeLightbox()"><i class="fa-solid fa-xmark"></i></button>
  <img id="lightbox-img" src="" alt="Preview">
</div>

<script>
function openLightbox(src) {
    document.getElementById('lightbox-img').src = src;
    document.getElementById('lightbox').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeLightbox() {
    document.getElementById('lightbox').classList.remove('open');
    document.getElementById('lightbox-img').src = '';
    document.body.style.overflow = '';
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeLightbox();
});
</script>
</body>
</html>