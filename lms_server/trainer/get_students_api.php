<?php
// --- CONFIGURATION ---
require_once "config.php";

// 1. Validate Input
if (!isset($_GET['batch_id']) || !isset($_GET['course_id'])) {
    echo '<div class="p-6 text-center text-red-500">Invalid Request: Missing parameters.</div>';
    exit;
}

$batch_id = intval($_GET['batch_id']);
$course_id = intval($_GET['course_id']);

// 2. Fetch Students
// Logic: Select students where batch_id matches AND they have an entry in enrollments table for this course
$sql = "SELECT s.name, s.email, s.student_id 
        FROM students s 
        JOIN enrollments e ON s.id = e.student_id 
        WHERE s.batch_id = ? AND e.course_id = ? 
        ORDER BY s.name ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $batch_id, $course_id);
$stmt->execute();
$result = $stmt->get_result();

// 3. Output HTML
if ($result->num_rows > 0) {
    echo '<ul class="divide-y divide-slate-100">';
    while ($row = $result->fetch_assoc()) {
        $initial = strtoupper(substr($row['name'], 0, 1));
        $name = htmlspecialchars($row['name']);
        $email = htmlspecialchars($row['email']);
        $sid = htmlspecialchars($row['student_id']);
        
        echo <<<HTML
        <li class="p-4 hover:bg-slate-50 flex items-center gap-3 transition">
            <div class="w-10 h-10 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-700 font-bold text-sm shadow-sm border border-indigo-200">
                $initial
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-slate-900 truncate">$name</p>
                <p class="text-xs text-slate-500 truncate">$email</p>
                <div class="flex items-center gap-1 mt-0.5">
                    <span class="bg-slate-100 text-slate-500 text-[10px] px-1.5 py-0.5 rounded border border-slate-200 font-mono">ID: $sid</span>
                </div>
            </div>
        </li>
HTML;
    }
    echo '</ul>';
} else {
    // Empty State
    echo <<<HTML
    <div class="p-10 text-center flex flex-col items-center justify-center">
        <div class="bg-slate-50 w-16 h-16 rounded-full flex items-center justify-center mb-3">
            <i data-lucide="user-x" class="w-8 h-8 text-slate-400"></i>
        </div>
        <h3 class="text-slate-900 font-medium text-sm">No Students Found</h3>
        <p class="text-xs text-slate-500 mt-1 max-w-[200px]">
            No students in this batch are enrolled in this specific course.
        </p>
    </div>
HTML;
}
?>