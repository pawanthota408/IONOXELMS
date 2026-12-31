<?php
define('ACCESS', true); // This allows included files to run
session_start();
require_once "config.php";

// 1. Security Check
if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);

// 2. Helper Functions
function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function short_desc($text, $max=68) {
    return mb_strlen($text) > $max ? esc(mb_substr($text,0,$max)).'...' : esc($text);
}
$sql = "
SELECT 
  a.id AS assignment_id,
  a.title,
  c.title AS course_title,
  a.due_date,
  a.total_marks,
  s.score,
  CASE
    WHEN s.status IS NOT NULL THEN s.status
    WHEN a.due_date < NOW() THEN 'overdue'
    ELSE 'not_started'
  END AS status
FROM assignments a
JOIN courses c ON c.id = a.course_id
LEFT JOIN submissions s 
  ON s.assignment_id = a.id AND s.student_id = $student_id
ORDER BY a.due_date DESC
";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html>
<head>
  <title>My Assignments</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f5f7fa; }
    .container { padding: 30px; }
    h1 { margin-bottom: 20px; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
    .card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
    .card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
    .title { font-size: 18px; font-weight: bold; }
    .course, .due { font-size: 14px; color: #555; margin-top: 5px; }
    .marks { display: flex; justify-content: space-between; margin-top: 15px; }
    .btn { display: block; margin-top: 15px; text-align: center; background: #2563eb; color: #fff; padding: 10px; border-radius: 6px; text-decoration: none; }
    .btn:hover { background: #1d4ed8; }
    .badge { padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: bold; }
    .not_started { background: #e5e7eb; color: #374151; }
    .submitted { background: #fef3c7; color: #92400e; }
    .evaluated { background: #d1fae5; color: #065f46; }
    .overdue { background: #fee2e2; color: #991b1b; }
  </style>
</head>
<body>

<div class="container">
  <h1>My Assignments</h1>

  <div class="grid">
    <?php if ($result->num_rows > 0): ?>
      <?php while($row = $result->fetch_assoc()): ?>
        <div class="card">
          <div style="display:flex; justify-content:space-between;">
            <div class="title"><?php echo $row['title']; ?></div>
            <span class="badge <?php echo $row['status']; ?>">
              <?php echo strtoupper(str_replace('_',' ', $row['status'])); ?>
            </span>
          </div>

          <div class="course"><b>Course:</b> <?php echo $row['course_title']; ?></div>
          <div class="due"><b>Due:</b> <?php echo date('d M Y', strtotime($row['due_date'])); ?></div>

          <div class="marks">
            <span>Total: <b><?php echo $row['total_marks']; ?></b></span>
            <span>Score: <b><?php echo $row['score'] ?? '--'; ?></b></span>
          </div>

          <a class="btn" href="assignment_view.php?id=<?php echo $row['assignment_id']; ?>">
            View Assignment
          </a>
        </div>
      <?php endwhile; ?>
    <?php else: ?>
      <p>No assignments available.</p>
    <?php endif; ?>
  </div>
</div>

</body>
</html>
