<?php
session_start();
require_once "config.php";

// Security Check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action   = $_POST['action'] ?? '';
$table    = $_POST['table'] ?? '';
$course_id = (int) ($_POST['course_id'] ?? 0);

if ($course_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid Course ID']);
    exit;
}

// Fetch Rows
if ($action === 'fetch') {
    $stmt = $conn->prepare("SELECT * FROM $table WHERE course_id = ? ORDER BY id DESC");
    $stmt->bind_param("i", $course_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'rows' => $rows]);
    exit;
}

// Add Row
if ($action === 'add') {
    if ($table === 'course_highlights') {
        $stmt = $conn->prepare("INSERT INTO $table (course_id, highlight) VALUES (?, ?)");
        $stmt->bind_param("is", $course_id, $_POST['highlight']);
    } elseif ($table === 'course_skills') {
        $stmt = $conn->prepare("INSERT INTO $table (course_id, skill) VALUES (?, ?)");
        $stmt->bind_param("is", $course_id, $_POST['skill']);
    } elseif ($table === 'course_tools') {
        $stmt = $conn->prepare("INSERT INTO $table (course_id, tool, icon_url) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $course_id, $_POST['tool'], $_POST['icon_url']);
    } elseif ($table === 'course_curriculum') {
        $stmt = $conn->prepare("INSERT INTO $table (course_id, week_label, topic) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $course_id, $_POST['week_label'], $_POST['topic']);
    } elseif ($table === 'course_faq') {
        $stmt = $conn->prepare("INSERT INTO $table (course_id, question, answer) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $course_id, $_POST['question'], $_POST['answer']);
    }
    
    $success = $stmt->execute();
    echo json_encode(['success' => $success]);
    exit;
}

// Update Row
if ($action === 'update') {
    $id = (int)$_POST['id'];
    if ($table === 'course_highlights') {
        $stmt = $conn->prepare("UPDATE $table SET highlight=? WHERE id=? AND course_id=?");
        $stmt->bind_param("sii", $_POST['highlight'], $id, $course_id);
    } 
    // ... repeat logic for other tables similar to "add" ...
    $success = $stmt->execute();
    echo json_encode(['success' => $success]);
    exit;
}

// Delete Row
if ($action === 'delete') {
    $id = (int)$_POST['id'];
    $stmt = $conn->prepare("DELETE FROM $table WHERE id=? AND course_id=?");
    $stmt->bind_param("ii", $id, $course_id);
    $success = $stmt->execute();
    echo json_encode(['success' => $success]);
    exit;
}