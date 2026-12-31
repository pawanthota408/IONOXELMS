<?php
define('ACCESS', true); // This allows included files to run
session_start();
require_once "config.php";

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);
function esc($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

$detail_result_id = $_GET['result_id'] ?? null;
if (!$detail_result_id) {
    // No quiz attempt specified - show message or redirect
    echo "<p class='p-6 text-center text-red-600'>No quiz selected. Please go back to quizzes page and select a quiz to view details.</p>";
    echo "<p class='text-center'><a href='quizzes.php' class='text-indigo-600 hover:underline'>Back to Quiz List</a></p>";
    exit();
}

$detail_result_id = intval($detail_result_id);

// Verify this quiz result belongs to logged-in user
$stmt = $conn->prepare("
    SELECT qr.id FROM quiz_results qr WHERE qr.id = ? AND qr.student_id = ?
");
$stmt->bind_param('ii', $detail_result_id, $student_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    echo "<p class='p-6 text-center text-red-600'>Unauthorized access or quiz attempt not found.</p>";
    echo "<p class='text-center'><a href='quizzes.php' class='text-indigo-600 hover:underline'>Back to Quiz List</a></p>";
    exit();
}
$stmt->close();

// Fetch quiz title for header
$stmt = $conn->prepare("
    SELECT q.title FROM quiz_results qr
    JOIN quizzes q ON qr.quiz_id = q.id
    WHERE qr.id = ?
");
$stmt->bind_param('i', $detail_result_id);
$stmt->execute();
$quiz_title_res = $stmt->get_result()->fetch_assoc();
$stmt->close();
$quiz_title = $quiz_title_res['title'] ?? 'Quiz';

// Fetch questions and answers
$stmt = $conn->prepare("
    SELECT qq.question, qq.option_a, qq.option_b, qq.option_c, qq.option_d, qq.correct_option, qa.selected_option
    FROM quiz_answers qa
    JOIN quiz_questions qq ON qa.question_id = qq.id
    WHERE qa.quiz_result_id = ?
    ORDER BY qq.id ASC
");
$stmt->bind_param('i', $detail_result_id);
$stmt->execute();
$answers_res = $stmt->get_result();

$answers_data = [];
while ($row = $answers_res->fetch_assoc()) {
    $answers_data[] = $row;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>Past Quiz Results - <?= esc($quiz_title) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
    .correct { font-weight: bold; color: green; }
    .wrong { background-color: #fbb6b6; }
</style>
</head>
<body class="bg-gray-100 p-6">

<h1 class="text-3xl font-bold mb-6"><?= esc($quiz_title) ?> - Detailed Result</h1>
<a href="quizzes.php" class="inline-block bg-indigo-600 text-white px-4 py-2 rounded mb-6 hover:bg-indigo-700">Back to Quiz List</a>

<?php foreach ($answers_data as $index => $ans): 
    $qnum = $index + 1;
?>
    <div class="bg-white p-4 rounded shadow mb-4">
        <p class="font-semibold mb-2"><?= $qnum ?>. <?= esc($ans['question']) ?></p>
        <ul class="pl-6 list-disc space-y-1">
            <?php foreach (['a','b','c','d'] as $opt):
                $opt_text = $ans["option_$opt"];
                if (!$opt_text) continue;
                $is_correct = ($ans['correct_option'] === $opt);
                $is_selected = ($ans['selected_option'] === $opt);
                $classes = $is_selected ? ($is_correct ? 'correct' : 'wrong') : '';
            ?>
            <li class="<?= $classes ?>">
                <?= esc($opt_text) ?>
                <?php if ($is_selected): ?><span class="italic">(Your Answer)</span><?php endif; ?>
                <?php if ($is_correct && !$is_selected): ?><span class="italic">(Correct Answer)</span><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endforeach; ?>

</body>
</html>
