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

$conn->query("CREATE TABLE IF NOT EXISTS student_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    note_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $sid = intval($data['student_id'] ?? 0);
    $txt = trim($data['note_text'] ?? '');
    if ($sid > 0 && $txt !== '') {
        $st = $conn->prepare('INSERT INTO student_notes (student_id, note_text) VALUES (?, ?)');
        $st->bind_param('is', $sid, $txt);
        $st->execute();
        $st->close();
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid input']);
    }
    exit;
}

$sid = intval($_GET['student_id'] ?? 0);
$notes = [];
if ($sid > 0) {
    $st = $conn->prepare('SELECT id, note_text, created_at FROM student_notes WHERE student_id = ? ORDER BY id DESC');
    $st->bind_param('i', $sid);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $notes[] = $r;
    }
    $st->close();
}
echo json_encode(['status' => 'success', 'notes' => $notes]);
