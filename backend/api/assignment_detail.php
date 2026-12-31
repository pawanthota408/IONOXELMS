<?php
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/config.php';

$student_id    = intval($_GET['student_id'] ?? $_POST['student_id'] ?? 0);
$assignment_id = intval($_GET['assignment_id'] ?? $_POST['assignment_id'] ?? 0);

if ($assignment_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid assignment_id']);
    exit;
}

$a_stmt = $conn->prepare("
    SELECT a.id, a.title, a.total_marks, a.due_date, c.title AS course_name
    FROM assignments a
    LEFT JOIN courses c ON c.id = a.course_id
    WHERE a.id = ?
    LIMIT 1
");
$a_stmt->bind_param('i', $assignment_id);
$a_stmt->execute();
$a_row = $a_stmt->get_result()->fetch_assoc();
$a_stmt->close();

if (!$a_row) {
    echo json_encode(['status' => 'error', 'message' => 'Assignment not found']);
    exit;
}

$questions = [];
$resolved_type = 'mcq';
$q_stmt = $conn->prepare("SELECT * FROM assignment_questions WHERE assignment_id = ? ORDER BY id ASC");
if ($q_stmt) {
    $q_stmt->bind_param('i', $assignment_id);
    $q_stmt->execute();
    $q_res = $q_stmt->get_result();
    while ($q = $q_res->fetch_assoc()) {
        $q_type = strtolower(trim($q['type'] ?? 'mcq'));
        if ($q_type !== '') $resolved_type = $q_type;
        $opts = [];
        if (!empty($q['options'])) {
            $decoded = is_string($q['options']) ? json_decode($q['options'], true) : $q['options'];
            if (is_array($decoded)) $opts = $decoded;
        }
        if (empty($opts)) {
            $map = [
                'A' => ['option_a', 'opt_a', 'a'],
                'B' => ['option_b', 'opt_b', 'b'],
                'C' => ['option_c', 'opt_c', 'c'],
                'D' => ['option_d', 'opt_d', 'd']
            ];
            foreach ($map as $k => $cols) {
                foreach ($cols as $col) {
                    if (!empty($q[$col])) { $opts[$k] = $q[$col]; break; }
                }
            }
        }
        $questions[] = [
            'id'             => (int)$q['id'],
            'question'       => $q['question_text'] ?? $q['question'] ?? '',
            'type'           => $q_type,
            'marks'          => (int)($q['marks'] ?? $q['points'] ?? 10),
            'options'        => $opts,
            'correct_option' => $q['correct_option'] ?? ''
        ];
    }
    $q_stmt->close();
}

$submitted = false;
$obtained_marks = 0;
$student_answers_map = [];
if ($student_id > 0) {
    $r_stmt = $conn->prepare("SELECT * FROM assignment_results WHERE assignment_id = ? AND student_id = ? LIMIT 1");
    if ($r_stmt) {
        $r_stmt->bind_param('ii', $assignment_id, $student_id);
        $r_stmt->execute();
        $r_row = $r_stmt->get_result()->fetch_assoc();
        if ($r_row) {
            $submitted = true;
            $obtained_marks = (int)($r_row['obtained_marks'] ?? $r_row['marks'] ?? $r_row['score'] ?? 0);
            $raw_ans = $r_row['answers'] ?? $r_row['student_answers'] ?? '';
            if (is_string($raw_ans) && $raw_ans !== '') {
                $dec = json_decode($raw_ans, true);
                if (is_array($dec)) $student_answers_map = $dec;
            }
        }
        $r_stmt->close();
    }
}

foreach ($questions as &$q_item) {
    $qid = (string)$q_item['id'];
    $q_item['student_answer'] = $student_answers_map[$qid] ?? '';
}
unset($q_item);

$total_marks = (int)($a_row['total_marks'] ?? 0);
$percentage  = ($total_marks > 0) ? (int)round(($obtained_marks / $total_marks) * 100) : 0;
$q_count     = count($questions);
$correct_cnt = ($submitted && $total_marks > 0) ? (int)round(($obtained_marks / $total_marks) * $q_count) : 0;
$skipped_cnt = (!$submitted) ? $q_count : 0;
$wrong_cnt   = ($submitted) ? max(0, $q_count - $correct_cnt) : 0;

echo json_encode([
    'status'         => 'success',
    'assignment_id'  => (int)$a_row['id'],
    'title'          => $a_row['title'] ?? '',
    'course_name'    => $a_row['course_name'] ?? '',
    'total_marks'    => $total_marks,
    'obtained_marks' => $obtained_marks,
    'percentage'     => $percentage,
    'correct_count'  => $correct_cnt,
    'wrong_count'    => $wrong_cnt,
    'skipped_count'  => $skipped_cnt,
    'resolved_type'  => $resolved_type,
    'submitted'      => $submitted,
    'questions'      => $questions
]);
