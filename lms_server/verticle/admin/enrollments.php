<?php
session_start();
require_once "config.php";

/* =============================
   ERROR REPORTING (DEV ONLY)
============================= */
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =============================
   SESSION CHECK
============================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'DIRECTOR') {
    header("Location: login.php");
    exit;
}

$message = "";
$msgType = ""; // success or error

/* =============================
   HANDLE ACTIONS
============================= */

// 1. Enroll Student
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enroll'])) {
    $student_id = $_POST['student_id'];
    $course_id = $_POST['course_id'];

    // Check if already enrolled
    $check = $conn->prepare("SELECT id FROM enrollments WHERE student_id = ? AND course_id = ?");
    $check->bind_param("ii", $student_id, $course_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $message = "Student is already enrolled in this course.";
        $msgType = "error";
    } else {
        $stmt = $conn->prepare("INSERT INTO enrollments (student_id, course_id, enrolled_at) VALUES (?, ?, NOW())");
        $stmt->bind_param("ii", $student_id, $course_id);
        if ($stmt->execute()) {
            $message = "Student successfully enrolled.";
            $msgType = "success";
        } else {
            $message = "Enrollment failed.";
            $msgType = "error";
        }
    }
}

// 2. Unenroll (Delete)
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($conn->query("DELETE FROM enrollments WHERE id = $id")) {
        $message = "Enrollment removed successfully.";
        $msgType = "success";
    } else {
        $message = "Failed to remove enrollment.";
        $msgType = "error";
    }
}

// 3. Fetch Data
$students = $conn->query("SELECT id, name FROM students ORDER BY name ASC");
$courses = $conn->query("SELECT id, title FROM courses ORDER BY title ASC");

// Fetch enrollments with joined details
$enrollments = $conn->query("
  SELECT e.id, s.name AS student_name, c.title AS course_title, e.enrolled_at, s.email
  FROM enrollments e
  JOIN students s ON e.student_id = s.id
  JOIN courses c ON e.course_id = c.id
  ORDER BY e.enrolled_at DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
<title>Enrollments | Ionoxe LMS</title>

<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="theme-color" content="#ffffff">

<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
    body { font-family: 'Inter', sans-serif; background-color: #f8fafc; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    .pt-safe { padding-top: env(safe-area-inset-top); }
</style>
</head>

<body class="bg-slate-50 text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
        <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-semibold tracking-tight text-white">Ionoxe LMS</span>
            </div>
        </div>
        <nav class="flex-1 overflow-y-auto no-scrollbar py-4 px-3 space-y-1">
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Overview</p>
            <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Dashboard</span>
            </a>
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Management</p>
            <a href="courses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="book-open" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Courses</span>
            </a>
            <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="users" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Students</span>
            </a>
            <a href="enrollments.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
                <i data-lucide="bar-chart-2" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Reports</span>
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Sign Out</span>
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        
        <header class="md:hidden bg-white/90 backdrop-blur-md border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40 pt-safe">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Enrollments</h1>
            </div>
            <button onclick="toggleModal()" class="p-2 text-indigo-600 bg-indigo-50 rounded-full active:bg-indigo-100">
                <i data-lucide="plus" class="w-5 h-5"></i>
            </button>
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8">
            <h1 class="text-xl font-semibold text-slate-800">Enrollment Management</h1>
            <div class="flex items-center gap-6">
                 <button onclick="toggleModal()" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition shadow-sm">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Enroll Student
                </button>
                <div class="h-8 w-px bg-slate-200"></div>
                <div class="flex items-center gap-3">
                    <p class="text-sm font-medium text-slate-700"><?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></p>
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name'] ?? 'Admin') ?>&background=4f46e5&color=fff" class="w-9 h-9 rounded-full border shadow-sm">
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-4 pb-36 md:p-8 md:pb-8 no-scrollbar">
            <div class="max-w-7xl mx-auto">

                <?php if ($message): ?>
                <div class="mb-6 rounded-lg p-4 text-sm font-medium <?= $msgType === 'success' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                    <?= $message ?>
                </div>
                <?php endif; ?>

                <div class="mb-6 relative">
                    <i data-lucide="search" class="absolute left-3 top-2.5 w-5 h-5 text-slate-400"></i>
                    <input type="text" id="searchInput" placeholder="Search student or course..." 
                           class="w-full md:w-96 pl-10 pr-4 py-2 bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none shadow-sm">
                </div>

                <div class="md:hidden space-y-4" id="mobileList">
                    <?php if ($enrollments->num_rows > 0): ?>
                        <?php $enrollments->data_seek(0); ?>
                        <?php while ($row = $enrollments->fetch_assoc()): ?>
                        <?php $initials = strtoupper(substr($row['student_name'], 0, 2)); ?>
                        
                        <div class="enrollment-item bg-white p-4 rounded-xl shadow-sm border border-slate-100 flex gap-4 items-center"
                             data-search="<?= strtolower($row['student_name'] . ' ' . $row['course_title']) ?>">
                            
                            <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-blue-700 font-bold text-xs">
                                <?= $initials ?>
                            </div>

                            <div class="flex-1 min-w-0">
                                <h3 class="font-semibold text-slate-900 truncate"><?= htmlspecialchars($row['student_name']) ?></h3>
                                <p class="text-xs text-slate-500 truncate"><?= htmlspecialchars($row['course_title']) ?></p>
                                <p class="text-[10px] text-slate-400 mt-1"><?= date('M d, Y', strtotime($row['enrolled_at'])) ?></p>
                            </div>

                            <a href="?delete=<?= $row['id'] ?>" onclick="return confirm('Remove enrollment?')" class="p-2 text-slate-400 hover:text-red-500">
                                <i data-lucide="trash-2" class="w-5 h-5"></i>
                            </a>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="text-center py-10 text-slate-400">No enrollments found.</div>
                    <?php endif; ?>
                </div>

                <div class="hidden md:block bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200">
                                <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase tracking-wider w-16">#</th>
                                <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase tracking-wider">Student</th>
                                <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase tracking-wider">Enrolled Course</th>
                                <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase tracking-wider">Date</th>
                                <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase tracking-wider text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($enrollments->num_rows > 0): ?>
                                <?php $enrollments->data_seek(0); $i = 1; ?>
                                <?php while ($row = $enrollments->fetch_assoc()): ?>
                                <?php $initials = strtoupper(substr($row['student_name'], 0, 2)); ?>
                                <tr class="enrollment-item hover:bg-slate-50 transition" 
                                    data-search="<?= strtolower($row['student_name'] . ' ' . $row['course_title']) ?>">
                                    <td class="py-4 px-6 text-sm text-slate-500"><?= $i++ ?></td>
                                    <td class="py-4 px-6">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-xs font-bold text-blue-700">
                                                <?= $initials ?>
                                            </div>
                                            <span class="font-medium text-slate-900"><?= htmlspecialchars($row['student_name']) ?></span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700">
                                            <?= htmlspecialchars($row['course_title']) ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-6 text-sm text-slate-500">
                                        <?= date('M d, Y', strtotime($row['enrolled_at'])) ?>
                                    </td>
                                    <td class="py-4 px-6 text-right">
                                        <a href="?delete=<?= $row['id'] ?>" onclick="return confirm('Are you sure you want to remove this enrollment?')" class="text-red-600 hover:text-red-900 text-sm font-medium">Remove</a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="py-8 text-center text-slate-500">No enrollments found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    </main>

    <div id="modal" class="fixed inset-0 z-[60] hidden" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm transition-opacity" onclick="toggleModal()"></div>
        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg border border-slate-200">
                    
                    <form method="POST" class="p-6">
                        <div class="flex items-center justify-between mb-5">
                            <h3 class="text-lg font-semibold leading-6 text-slate-900">Enroll New Student</h3>
                            <button type="button" onclick="toggleModal()" class="text-slate-400 hover:text-slate-500">
                                <i data-lucide="x" class="w-5 h-5"></i>
                            </button>
                        </div>

                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Select Student</label>
                                <select name="student_id" required class="mt-1 block w-full rounded-md border-0 py-2 pl-3 pr-10 text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600 sm:text-sm sm:leading-6">
                                    <option value="">-- Choose Student --</option>
                                    <?php $students->data_seek(0); ?>
                                    <?php while ($s = $students->fetch_assoc()): ?>
                                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-700">Select Course</label>
                                <select name="course_id" required class="mt-1 block w-full rounded-md border-0 py-2 pl-3 pr-10 text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600 sm:text-sm sm:leading-6">
                                    <option value="">-- Choose Course --</option>
                                    <?php $courses->data_seek(0); ?>
                                    <?php while ($c = $courses->fetch_assoc()): ?>
                                        <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['title']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                        </div>

                        <div class="mt-6 flex justify-end gap-3">
                            <button type="button" onclick="toggleModal()" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50">Cancel</button>
                            <button type="submit" name="enroll" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">Enroll Student</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="home" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="courses.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="book-open" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Courses</span>
            </a>
            <div class="relative -top-5">
                <button onclick="toggleModal()" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                    <i data-lucide="plus" class="w-6 h-6"></i>
                </button>
            </div>
            <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Students</span>
            </a>
            <a href="enrollments.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="bar-chart-2" class="w-6 h-6 fill-current"></i>
                <span class="text-[10px] font-medium mt-1">Reports</span>
            </a>
        </div>
    </nav>

<script>
    lucide.createIcons();
    
    function toggleModal() {
        const modal = document.getElementById('modal');
        modal.classList.toggle('hidden');
    }

    // Live Search Logic
    const searchInput = document.getElementById('searchInput');
    const items = document.querySelectorAll('.enrollment-item');

    searchInput.addEventListener('input', function(e) {
        const term = e.target.value.toLowerCase();
        
        items.forEach(item => {
            const searchData = item.dataset.search;
            if (searchData.includes(term)) {
                item.classList.remove('hidden');
            } else {
                item.classList.add('hidden');
            }
        });
    });
</script>

</body>
</html>