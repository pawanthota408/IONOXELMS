<?php
/* =========================
   ERROR REPORTING
========================= */
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";

/* =========================
   AUTH CHECK
========================= */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    header("Location: index.php");
    exit;
}

/* =========================
   AJAX HANDLER
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    ob_clean();
    header('Content-Type: application/json');

    /* ---- ADD TRAINER ---- */
    if ($_POST['action'] === 'add') {
        $name     = trim($_POST['name']);
        $email    = strtolower(trim($_POST['email']));
        $password = $_POST['password'];
        $course_ids = $_POST['course_ids'] ?? [];
        $status   = 1;

        if (!$name || !$email || !$password) {
            echo json_encode(["status"=>"error","message"=>"Name, Email and Password required"]);
            exit;
        }

        $check = $conn->prepare("SELECT id FROM trainers WHERE email=?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            echo json_encode(["status"=>"error","message"=>"Email already exists"]);
            exit;
        }

        $hashed = md5($password); 
        $stmt = $conn->prepare("INSERT INTO trainers (name, email, password, status, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssi", $name, $email, $hashed, $status);

        if ($stmt->execute()) {
            $new_id = $conn->insert_id;
            if (!empty($course_ids)) {
                $sql_c = "INSERT INTO trainer_courses (trainer_id, course_id) VALUES (?, ?)";
                $stmt_c = $conn->prepare($sql_c);
                foreach ($course_ids as $cid) {
                    $stmt_c->bind_param("ii", $new_id, $cid);
                    $stmt_c->execute();
                }
            }
            echo json_encode(["status"=>"success"]);
        } else {
            echo json_encode(["status"=>"error","message"=>"DB Error"]);
        }
        exit;
    }

    /* ---- UPDATE TRAINER ---- */
    if ($_POST['action'] === 'update') {
        $id    = intval($_POST['id']);
        $name  = trim($_POST['name']);
        $email = strtolower(trim($_POST['email']));
        $password = $_POST['password'] ?? '';
        $course_ids = $_POST['course_ids'] ?? [];

        if ($password !== '') {
            $hashed = md5($password);
            $stmt = $conn->prepare("UPDATE trainers SET name=?, email=?, password=? WHERE id=?");
            $stmt->bind_param("sssi", $name, $email, $hashed, $id);
        } else {
            $stmt = $conn->prepare("UPDATE trainers SET name=?, email=? WHERE id=?");
            $stmt->bind_param("ssi", $name, $email, $id);
        }
        
        if ($stmt->execute()) {
            $conn->query("DELETE FROM trainer_courses WHERE trainer_id=$id");
            if (!empty($course_ids)) {
                $stmt_c = $conn->prepare("INSERT INTO trainer_courses (trainer_id, course_id) VALUES (?, ?)");
                foreach ($course_ids as $cid) {
                    $stmt_c->bind_param("ii", $id, $cid);
                    $stmt_c->execute();
                }
            }
            echo json_encode(["status"=>"success"]);
        } else {
            echo json_encode(["status"=>"error"]);
        }
        exit;
    }

    /* ---- DELETE TRAINER ---- */
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("DELETE FROM trainers WHERE id=?");
        $stmt->bind_param("i", $id);
        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error"]);
        exit;
    }
    exit;
}

/* =========================
   FETCH DATA
========================= */
// 1. Get Trainers + Courses
$sql = "SELECT t.id, t.name, t.email, t.status, 
        GROUP_CONCAT(c.title SEPARATOR ', ') as course_names,
        GROUP_CONCAT(c.id) as course_ids
        FROM trainers t
        LEFT JOIN trainer_courses tc ON t.id = tc.trainer_id
        LEFT JOIN courses c ON tc.course_id = c.id
        GROUP BY t.id
        ORDER BY t.created_at DESC";
$trainers = $conn->query($sql);

// 2. Get Courses List
$courses = $conn->query("SELECT id, title FROM courses ORDER BY title ASC");
$course_options = [];
while($c = $courses->fetch_assoc()) { $course_options[] = $c; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manage Trainers | Ionoxe LMS</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Inter', sans-serif; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    /* Checkbox Styling */
    .course-checkbox:checked + div { background-color: #e0e7ff; border-color: #6366f1; color: #4338ca; }
</style>
</head>

<body class="bg-slate-50 text-slate-900 h-[100dvh] flex flex-col md:flex-row overflow-hidden">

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
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="calendar-check" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Attendance</span>
            </a>

            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Account</p>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
                <i data-lucide="user" class="w-5 h-5"></i>
                <span class="font-medium text-sm">My Profile</span>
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
        
        <header class="md:hidden bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Trainers</h1>
            </div>
            <button onclick="openAdd()" class="p-2 text-indigo-600 bg-indigo-50 rounded-full active:bg-indigo-100">
                <i data-lucide="plus" class="w-5 h-5"></i>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 pb-24 md:p-8 no-scrollbar">
            
            <div class="hidden md:flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold text-slate-800">Trainer Management</h1>
                <button onclick="openAdd()" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium shadow-sm transition">
                    <i data-lucide="plus" class="w-4 h-4"></i> Add Trainer
                </button>
            </div>

            <?php if ($trainers->num_rows > 0): ?>
                
                <div class="md:hidden space-y-4">
                    <?php 
                    $trainers->data_seek(0);
                    while ($t = $trainers->fetch_assoc()): 
                        $json = htmlspecialchars(json_encode($t), ENT_QUOTES);
                    ?>
                    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col gap-3">
                        <div class="flex justify-between items-start">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-indigo-100 flex items-center justify-center text-sm font-bold text-indigo-700">
                                    <?= strtoupper(substr($t['name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-slate-900"><?= htmlspecialchars($t['name']) ?></h3>
                                    <p class="text-xs text-slate-500"><?= htmlspecialchars($t['email']) ?></p>
                                </div>
                            </div>
                            <span class="px-2 py-1 rounded text-[10px] font-bold border <?= $t['status'] ? 'bg-green-50 text-green-700 border-green-200' : 'bg-red-50 text-red-700 border-red-200' ?>">
                                <?= $t['status'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>
                        
                        <div class="mt-1">
                            <p class="text-[10px] uppercase font-bold text-slate-400 mb-1.5">Assigned Courses</p>
                            <div class="flex flex-wrap gap-1.5">
                                <?php if($t['course_names']): ?>
                                    <?php foreach(explode(', ', $t['course_names']) as $cn): ?>
                                        <span class="bg-slate-100 text-slate-600 px-2 py-1 rounded text-[10px] border border-slate-200 font-medium">
                                            <?= htmlspecialchars($cn) ?>
                                        </span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400 italic">No courses assigned</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="flex gap-2 mt-1 pt-3 border-t border-slate-100">
                            <button onclick="openEdit(<?= $json ?>)" class="flex-1 py-2 text-sm font-medium text-indigo-600 bg-indigo-50 rounded-lg hover:bg-indigo-100 transition text-center">Edit</button>
                            <button onclick="removeTrainer(<?= $t['id'] ?>)" class="flex-1 py-2 text-sm font-medium text-red-600 bg-red-50 rounded-lg hover:bg-red-100 transition text-center">Delete</button>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>

                <div class="hidden md:block bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                    <table class="w-full text-left">
                        <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase font-semibold text-slate-500">
                            <tr>
                                <th class="px-6 py-4">Trainer Name</th>
                                <th class="px-6 py-4">Email</th>
                                <th class="px-6 py-4">Assigned Courses</th>
                                <th class="px-6 py-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php $trainers->data_seek(0); while ($t = $trainers->fetch_assoc()): 
                                $json = htmlspecialchars(json_encode($t), ENT_QUOTES);
                            ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-xs font-bold text-indigo-700">
                                            <?= strtoupper(substr($t['name'], 0, 1)) ?>
                                        </div>
                                        <span class="font-medium text-slate-900"><?= htmlspecialchars($t['name']) ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-600"><?= htmlspecialchars($t['email']) ?></td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap gap-1">
                                        <?php if($t['course_names']): ?>
                                            <?php foreach(explode(', ', $t['course_names']) as $cn): ?>
                                                <span class="bg-indigo-50 text-indigo-700 px-2 py-1 rounded text-xs border border-indigo-100"><?= htmlspecialchars($cn) ?></span>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <span class="text-slate-400 text-sm">-</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-right space-x-2">
                                    <button onclick="openEdit(<?= $json ?>)" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium">Edit</button>
                                    <button onclick="removeTrainer(<?= $t['id'] ?>)" class="text-red-600 hover:text-red-800 text-sm font-medium">Delete</button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>
                <div class="flex flex-col items-center justify-center py-12 text-slate-400">
                    <i data-lucide="users" class="w-12 h-12 opacity-20 mb-3"></i>
                    <p>No trainers found.</p>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            
            <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="home" class="w-6 h-6 fill-current"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>

            <a href="courses.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 active:text-indigo-600">
                <i data-lucide="book-open" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Courses</span>
            </a>

            <div class="relative -top-5">
                <a href="profile.php" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                    <i data-lucide="circle-user" class="w-6 h-6"></i>
                </a>
            </div>

            <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 active:text-indigo-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Students</span>
            </a>

            <a href="logout.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-red-500 active:text-red-600">
                <i data-lucide="log-out" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Logout</span>
            </a>

        </div>
    </nav>

    <div id="modal" class="fixed inset-0 z-[60] hidden bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-md max-h-[85vh] overflow-y-auto">
            <h3 id="title" class="text-lg font-bold text-slate-900 mb-4">Add Trainer</h3>
            
            <form id="form">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="id">

                <div class="space-y-3 mb-4">
                    <input type="text" name="name" id="name" required placeholder="Full Name" 
                           class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 text-sm p-2.5 border">
                    
                    <input type="email" name="email" id="email" required placeholder="Email" 
                           class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 text-sm p-2.5 border">
                    
                    <input type="password" name="password" id="password" placeholder="Password" 
                           class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 text-sm p-2.5 border">
                </div>

                <div class="mb-6">
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2 tracking-wide">Assign Courses</label>
                    <div class="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto border p-2 rounded-lg bg-slate-50">
                        <?php foreach($course_options as $c): ?>
                        <label class="cursor-pointer relative">
                            <input type="checkbox" name="course_ids[]" value="<?= $c['id'] ?>" class="course-checkbox peer sr-only">
                            <div class="p-2 rounded border border-slate-200 bg-white text-xs font-medium text-slate-600 hover:bg-slate-100 transition text-center peer-checked:ring-2 peer-checked:ring-indigo-500 peer-checked:border-indigo-500 peer-checked:text-indigo-600 peer-checked:bg-indigo-50">
                                <?= htmlspecialchars($c['title']) ?>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal()" class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow-sm">Save Trainer</button>
                </div>
            </form>
        </div>
    </div>

<script>
    lucide.createIcons();
    const modal = document.getElementById('modal');
    const form = document.getElementById('form');
    
    function openAdd(){
        form.reset();
        document.getElementById('action').value = 'add';
        document.getElementById('id').value = '';
        document.getElementById('title').innerText = 'Add New Trainer';
        document.getElementById('password').required = true;
        document.getElementById('password').placeholder = "Enter Password";
        
        // Reset checkboxes
        document.querySelectorAll('input[type="checkbox"]').forEach(c => c.checked = false);
        
        modal.classList.remove('hidden');
    }

    function openEdit(d){
        openAdd();
        document.getElementById('title').innerText = 'Edit Trainer';
        document.getElementById('action').value = 'update';
        document.getElementById('id').value = d.id;
        document.getElementById('name').value = d.name;
        document.getElementById('email').value = d.email;
        document.getElementById('password').required = false;
        document.getElementById('password').placeholder = "Leave empty to keep current";

        // Check assigned courses
        if(d.course_ids) {
            const ids = d.course_ids.split(',');
            ids.forEach(id => {
                const cb = document.querySelector(`input[value="${id}"]`);
                if(cb) cb.checked = true;
            });
        }
    }

    function closeModal(){ modal.classList.add('hidden'); }

    form.onsubmit = e => {
        e.preventDefault();
        fetch('', { method: 'POST', body: new FormData(form) })
        .then(r => r.json())
        .then(d => {
            if(d.status === 'success') location.reload();
            else alert(d.message);
        });
    }

    function removeTrainer(id){
        if(!confirm('Delete trainer?')) return;
        const f = new FormData();
        f.append('action', 'delete');
        f.append('id', id);
        fetch('', { method: 'POST', body: f }).then(() => location.reload());
    }
</script>
</body>
</html>