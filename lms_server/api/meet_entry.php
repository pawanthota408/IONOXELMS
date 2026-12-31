<?php
/**
 * meet_entry.php — returns a fresh, signed join URL for the Android app.
 *
 * The app authenticates by student_id (same model as the other mobile APIs).
 * This endpoint validates that the student is enrolled in the class and then
 * mints a short-lived room-entry token so the WebView can open Ionoxe Meet
 * without a pre-existing PHP session.
 *
 * GET ?student_id=..&schedule_id=..
 * GET ?student_id=..&room=..&course_id=..
 */

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

if (($_SERVER["REQUEST_METHOD"] ?? "") === "OPTIONS") {
    http_response_code(200);
    exit;
}

date_default_timezone_set("Asia/Kolkata");

$configPaths = [
    __DIR__ . "/../config.php",
    __DIR__ . "/config.php",
    dirname(__DIR__) . "/config.php",
];

foreach ($configPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        break;
    }
}
if (file_exists(__DIR__ . "/../includes/meet.php")) {
    require_once __DIR__ . "/../includes/meet.php";
}

function meet_entry_out($code, array $data)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    meet_entry_out(503, ["status" => "error", "message" => "Database unavailable"]);
}
if (!function_exists("meet_make_entry_token")) {
    meet_entry_out(503, ["status" => "error", "message" => "Meet helpers unavailable"]);
}

$student_id  = isset($_GET["student_id"]) ? intval($_GET["student_id"]) : (isset($_POST["student_id"]) ? intval($_POST["student_id"]) : 0);
$schedule_id = isset($_GET["schedule_id"]) ? intval($_GET["schedule_id"]) : 0;
$room        = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET["room"] ?? ""));
$room        = substr($room, 0, 100);
$course_id   = isset($_GET["course_id"]) ? intval($_GET["course_id"]) : 0;

if ($student_id <= 0) {
    meet_entry_out(400, ["status" => "error", "message" => "student_id is required"]);
}

// Load the student (also used for the display name in the entry token).
$st = $conn->prepare("SELECT id, name FROM students WHERE id = ? LIMIT 1");
$student = null;
if ($st) {
    $st->bind_param("i", $student_id);
    $st->execute();
    $student = $st->get_result()->fetch_assoc();
    $st->close();
}
if (!$student) {
    meet_entry_out(404, ["status" => "error", "message" => "Student not found"]);
}
$student_name = trim((string) ($student["name"] ?? "")) !== "" ? $student["name"] : "Student";

$link = "";

if ($schedule_id > 0) {
    $st = $conn->prepare("SELECT id, course_id, meeting_link FROM training_schedules WHERE id = ? LIMIT 1");
    $schedule = null;
    if ($st) {
        $st->bind_param("i", $schedule_id);
        $st->execute();
        $schedule = $st->get_result()->fetch_assoc();
        $st->close();
    }
    if (!$schedule) {
        meet_entry_out(404, ["status" => "error", "message" => "Class not found"]);
    }
    $course_id = (int) $schedule["course_id"];
    $link      = (string) ($schedule["meeting_link"] ?? "");
    $room      = meet_schedule_room($schedule_id);
} elseif ($room === "") {
    meet_entry_out(400, ["status" => "error", "message" => "schedule_id or room is required"]);
}

// Students must belong to the class they are joining.
if ($course_id > 0) {
    $en = $conn->prepare("SELECT 1 FROM enrollments WHERE student_id = ? AND course_id = ? LIMIT 1");
    $allowed = false;
    if ($en) {
        $en->bind_param("ii", $student_id, $course_id);
        $en->execute();
        $en->store_result();
        $allowed = $en->num_rows > 0;
        $en->close();
    }
    if (!$allowed) {
        meet_entry_out(403, ["status" => "error", "message" => "You are not enrolled in this class"]);
    }
}

// External classes keep their real meeting link.
if (!meet_is_internal_link($link)) {
    meet_entry_out(200, [
        "status" => "success",
        "room"   => $room,
        "url"    => $link,
        "kind"   => "external",
    ]);
}

$token = meet_make_entry_token($student_id, $student_name, $room, 43200);
if ($token === "") {
    meet_entry_out(500, ["status" => "error", "message" => "Could not create entry token"]);
}

meet_entry_out(200, [
    "status"     => "success",
    "room"       => $room,
    "url"        => meet_room_url($room) . "&entry=" . urlencode($token),
    "kind"       => "internal",
    "expires_in" => 43200,
]);
