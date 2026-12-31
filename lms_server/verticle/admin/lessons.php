<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";

/* Auth check */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    header("Location: index.php");
    exit;
}

/* AJAX handler (Add, Update, Delete) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    ini_set('display_errors', 0); 
    if (ob_get_length()) ob_clean(); 
    header('Content-Type: application/json');

    $action = $_POST['action'];

    try {
        if ($action === 'add') {
            $course_id = intval($_POST['course_id']);
            $batch_id = !empty($_POST['batch_id']) ? intval($_POST['batch_id']) : null;
            $title = trim($_POST['title']);
            $description = trim($_POST['description']);
            $video_url = trim($_POST['video_url']);
            $lesson_order = intval($_POST['lesson_order']);

            if (empty($title) || empty($course_id)) {
                echo json_encode(['status'=>'error','message'=>'Course and Title are required']);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO lessons (course_id, title, description, video_url, lesson_order, batch_id) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssii", $course_id, $title, $description, $video_url, $lesson_order, $batch_id);
            if($stmt->execute()) {
                echo json_encode(['status'=>'success']);
            } else {
                echo json_encode(['status'=>'error','message'=>$conn->error]);
            }
            exit;
        }

        if ($action === 'update') {
            $id = intval($_POST['id']);
            $course_id = intval($_POST['course_id']);
            $batch_id = !empty($_POST['batch_id']) ? intval($_POST['batch_id']) : null;
            $title = trim($_POST['title']);
            $description = trim($_POST['description']);
            $video_url = trim($_POST['video_url']);
            $lesson_order = intval($_POST['lesson_order']);

            $stmt = $conn->prepare("UPDATE lessons SET course_id=?, title=?, description=?, video_url=?, lesson_order=?, batch_id=? WHERE id=?");
            $stmt->bind_param("isssiii", $course_id, $title, $description, $video_url, $lesson_order, $batch_id, $id);
            echo json_encode($stmt->execute() ? ['status'=>'success'] : ['status'=>'error','message'=>$conn->error]);
            exit;
        }

        if ($action === 'delete') {
            $id = intval($_POST['id']);
            $stmt = $conn->prepare("DELETE FROM lessons WHERE id=?");
            $stmt->bind_param("i", $id);
            echo json_encode($stmt->execute() ? ['status'=>'success'] : ['status'=>'error','message'=>$conn->error]);
            exit;
        }
    } catch (Exception $e) {
        echo json_encode(['status'=>'error', 'message'=>$e->getMessage()]);
        exit;
    }
}

/* Page Data */
$courses = $conn->query("SELECT id, title FROM courses ORDER BY title ASC");
$course_options = $courses ? $courses->fetch_all(MYSQLI_ASSOC) : [];

$batches = $conn->query("SELECT id, batch_name FROM batches ORDER BY start_date DESC");
$batch_options = $batches ? $batches->fetch_all(MYSQLI_ASSOC) : [];

$lessons = $conn->query("
    SELECT l.*, c.title AS course_title, b.batch_name
    FROM lessons l
    LEFT JOIN courses c ON l.course_id = c.id
    LEFT JOIN batches b ON l.batch_id = b.id
    ORDER BY l.lesson_order ASC
");
$lessons_list = $lessons ? $lessons->fetch_all(MYSQLI_ASSOC) : [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manage Lessons | Ionoxe LMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; -webkit-tap-highlight-color: transparent; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        @media (max-width: 768px) { .main-content { padding-bottom: 80px; } }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 shrink-0">
        <div class="h-16 flex items-center px-6 border-b border-slate-800">
            <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded mr-3" alt="Logo">
            <span class="text-lg font-bold text-white uppercase tracking-tight">Admin Panel</span>
        </div>
        <nav class="flex-1 p-4 space-y-1 overflow-y-auto no-scrollbar">
            <p class="px-3 text-[10px] font-black uppercase text-slate-500 tracking-widest mb-2">Main Menu</p>
            <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition"><i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard</a>
            <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition"><i data-lucide="users" class="w-5 h-5"></i> Students</a>
            <a href="lessons.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-lg"><i data-lucide="video" class="w-5 h-5"></i> Lessons</a>
            <a href="batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition"><i data-lucide="layers" class="w-5 h-5"></i> Batches</a>
            <a href="courses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition"><i data-lucide="book-open" class="w-5 h-5"></i> Courses</a>
        </nav>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden main-content">
        <header class="bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 md:px-8 shrink-0 z-30 shadow-sm">
            <div class="flex items-center gap-2">
                <div class="md:hidden p-1.5 bg-slate-900 rounded-lg mr-1"><img src="https://ionox.ct.ws/red-logo.png" class="w-6 h-6"></div>
                <h1 class="text-lg md:text-xl font-bold text-slate-800">Lessons</h1>
            </div>
            <button onclick="openAdd()" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-bold flex items-center gap-2 transition shadow-md">
                <i data-lucide="plus" class="w-5 h-5"></i> <span>Add Lesson</span>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 no-scrollbar">
            <div class="flex flex-col md:flex-row gap-3 mb-6">
                <div class="relative flex-1">
                    <i data-lucide="search" class="absolute left-3 top-2.5 w-5 h-5 text-slate-400"></i>
                    <input type="text" id="searchInput" placeholder="Search lessons..." class="w-full pl-10 pr-4 py-2.5 bg-white border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-indigo-500 transition">
                </div>
                <select id="courseFilter" onchange="runFilters()" class="bg-white px-4 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">All Courses</option>
                    <?php foreach($course_options as $c): ?>
                        <option value="<?= htmlspecialchars($c['title']) ?>"><?= htmlspecialchars($c['title']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="batchFilter" onchange="runFilters()" class="bg-white px-4 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">All Batches</option>
                    <?php foreach($batch_options as $b): ?>
                        <option value="<?= htmlspecialchars($b['batch_name']) ?>"><?= htmlspecialchars($b['batch_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="lessonsContainer">
                <?php if (!empty($lessons_list)): ?>
                    <div class="md:hidden space-y-4">
                        <?php foreach($lessons_list as $l): 
                            $json = htmlspecialchars(json_encode($l), ENT_QUOTES); ?>
                            <div class="lesson-item bg-white p-4 rounded-2xl border border-slate-200 shadow-sm"
                                 data-search="<?= strtolower($l['title']) ?>" 
                                 data-batch="<?= htmlspecialchars($l['batch_name'] ?? '') ?>" 
                                 data-course="<?= strtolower(htmlspecialchars($l['course_title'])) ?>">
                                
                                <div class="flex justify-between items-start mb-3">
                                    <div>
                                        <p class="font-bold text-slate-800 leading-tight"><?= htmlspecialchars($l['title']) ?></p>
                                        <p class="text-[11px] text-slate-400 mt-1">
                                            <?= htmlspecialchars($l['course_title']) ?> • Order: <?= $l['lesson_order'] ?>
                                        </p>
                                    </div>
                                    <span class="px-2 py-1 rounded bg-blue-50 text-blue-600 text-[10px] font-bold uppercase tracking-wide border border-blue-100">
                                        <?= $l['batch_name'] ?? 'General' ?>
                                    </span>
                                </div>

                                <div class="flex gap-2 pt-3 border-t border-slate-50">
                                    <button onclick="openEdit(<?= $json ?>)" class="flex-1 py-2 bg-slate-100 text-slate-700 rounded-lg text-xs font-bold transition active:scale-95">Edit</button>
                                    <button onclick="deleteLesson(<?= $l['id'] ?>)" class="flex-1 py-2 bg-red-50 text-red-600 rounded-lg text-xs font-bold transition active:scale-95">Delete</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="hidden md:block bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase font-black text-slate-400">
                                <tr>
                                    <th class="px-6 py-4">Lesson</th>
                                    <th class="px-6 py-4">Course</th>
                                    <th class="px-6 py-4">Batch</th>
                                    <th class="px-6 py-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach($lessons_list as $l): $json = htmlspecialchars(json_encode($l), ENT_QUOTES); ?>
                                <tr class="lesson-item" 
                                    data-search="<?= strtolower($l['title']) ?>" 
                                    data-batch="<?= htmlspecialchars($l['batch_name'] ?? '') ?>" 
                                    data-course="<?= strtolower(htmlspecialchars($l['course_title'])) ?>">
                                    <td class="px-6 py-4 font-bold text-slate-800"><?= htmlspecialchars($l['title']) ?></td>
                                    <td class="px-6 py-4 text-slate-600"><?= htmlspecialchars($l['course_title']) ?></td>
                                    <td class="px-6 py-4"><span class="px-2 py-1 rounded bg-blue-50 text-blue-600 text-xs font-bold"><?= $l['batch_name'] ?? 'General' ?></span></td>
                                    <td class="px-6 py-4 text-right">
                                        <button onclick="openEdit(<?= $json ?>)" class="text-slate-400 hover:text-indigo-600 px-2"><i data-lucide="edit-3" class="w-4 h-4"></i></button>
                                        <button onclick="deleteLesson(<?= $l['id'] ?>)" class="text-slate-400 hover:text-red-600 px-2"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-center py-20 text-slate-400">No lessons found.</p>
                <?php endif; ?>
            </div>
        </div>

        <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 h-16 flex items-center justify-around z-40">
            <a href="admin_dashboard.php" class="flex flex-col items-center text-slate-400"><i data-lucide="layout-dashboard" class="w-5 h-5"></i><span class="text-[10px] font-bold">Home</span></a>
            <a href="students.php" class="flex flex-col items-center text-slate-400"><i data-lucide="users" class="w-5 h-5"></i><span class="text-[10px] font-bold">Students</span></a>
            <a href="lessons.php" class="flex flex-col items-center text-indigo-600"><i data-lucide="video" class="w-5 h-5"></i><span class="text-[10px] font-bold">Lessons</span></a>
            <a href="batches.php" class="flex flex-col items-center text-slate-400"><i data-lucide="layers" class="w-5 h-5"></i><span class="text-[10px] font-bold">Batches</span></a>
        </nav>
    </main>

    <div id="modal" class="fixed inset-0 z-[100] hidden bg-slate-900/60 backdrop-blur-sm flex items-end md:items-center justify-center">
        <div class="bg-white rounded-t-3xl md:rounded-2xl shadow-2xl w-full max-w-lg flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b flex justify-between items-center bg-slate-50">
                <h3 id="modalTitle" class="font-bold text-slate-800">Add Lesson</h3>
                <button type="button" onclick="closeModal()" class="p-2 rounded-full hover:bg-slate-200"><i data-lucide="x" class="w-6 h-6 text-slate-400"></i></button>
            </div>
            <form id="lessonForm" class="p-6 space-y-4 overflow-y-auto no-scrollbar">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="id">
                <div>
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Lesson Title</label>
                    <input type="text" name="title" id="title" required class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50">
                </div>
                <div>
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Description</label>
                    <textarea name="description" id="description" rows="3" class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50"></textarea>
                </div>
                <div>
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Video URL</label>
                    <input type="text" name="video_url" id="video_url" class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 uppercase">Order</label>
                        <input type="number" name="lesson_order" id="lesson_order" value="1" class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50">
                    </div>
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 uppercase">Course</label>
                        <select name="course_id" id="course_id" required class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50">
                            <option value="">Select Course</option>
                            <?php foreach($course_options as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Batch</label>
                    <select name="batch_id" id="batch_id" class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50">
                        <option value="">No Batch</option>
                        <?php foreach($batch_options as $b): ?>
                            <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="w-full py-3 bg-indigo-600 text-white rounded-xl font-bold shadow-lg shadow-indigo-200">Save Lesson</button>
            </form>
        </div>
    </div>

    <script>
        lucide.createIcons();
        const modal = document.getElementById('modal');
        const lessonForm = document.getElementById('lessonForm');

        function openAdd() {
            lessonForm.reset();
            document.getElementById('action').value = 'add';
            document.getElementById('id').value = '';
            document.getElementById('modalTitle').innerText = 'Add Lesson';
            modal.classList.remove('hidden');
        }

        function closeModal() { modal.classList.add('hidden'); }

        function openEdit(data) {
            openAdd();
            document.getElementById('action').value = 'update';
            document.getElementById('id').value = data.id;
            document.getElementById('modalTitle').innerText = 'Edit Lesson';
            document.getElementById('title').value = data.title;
            document.getElementById('description').value = data.description || '';
            document.getElementById('video_url').value = data.video_url || '';
            document.getElementById('lesson_order').value = data.lesson_order;
            document.getElementById('course_id').value = data.course_id;
            document.getElementById('batch_id').value = data.batch_id || "";
        }

        function runFilters() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const selectedBatch = document.getElementById('batchFilter').value;
            const selectedCourse = document.getElementById('courseFilter').value.toLowerCase();
            document.querySelectorAll('.lesson-item').forEach(item => {
                const s = item.getAttribute('data-search').includes(searchTerm);
                const b = (selectedBatch === "") || (item.getAttribute('data-batch') === selectedBatch);
                const c = (selectedCourse === "") || (item.getAttribute('data-course').includes(selectedCourse));
                item.style.display = (s && b && c) ? '' : 'none';
            });
        }
        document.getElementById('searchInput').addEventListener('input', runFilters);

        lessonForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = e.target.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerText = 'Saving...';

            try {
                const response = await fetch('', { method: 'POST', body: new FormData(lessonForm) });
                const rawText = await response.text();
                const result = JSON.parse(rawText);
                if (result.status === 'success') {
                    location.reload();
                } else {
                    alert("Error: " + result.message);
                    btn.disabled = false;
                    btn.innerText = 'Save Lesson';
                }
            } catch (err) {
                alert("Server Error. Ensure your database 'id' column is set to AUTO_INCREMENT.");
                btn.disabled = false;
                btn.innerText = 'Save Lesson';
            }
        });

        function deleteLesson(id) {
            if (!confirm('Delete this lesson?')) return;
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('id', id);
            fetch('', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(res => res.status === 'success' ? location.reload() : alert("Delete failed"));
        }
    </script>
</body>
</html>