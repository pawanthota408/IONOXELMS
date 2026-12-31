<?php
/* =============================
   CONFIG & ERROR HANDLING
============================= */
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";

/* =============================
   AUTH CHECK
============================= */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    header("Location: index.php");
    exit;
}

/* =============================
   AJAX HANDLER
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    ob_clean(); // Prevent HTML leakage
    header('Content-Type: application/json');

    /* ---- ADD ADMIN ---- */
    if ($_POST['action'] === 'add') {
        $name     = trim($_POST['name']);
        $email    = trim($_POST['email']);
        $password = $_POST['password'];
        $role     = 'admin';
        $status   = 1;

        if (!$name || !$email || !$password) {
            echo json_encode(["status"=>"error","message"=>"All fields required"]);
            exit;
        }

        // Check Duplicate
        $check = $conn->prepare("SELECT id FROM users WHERE email=?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            echo json_encode(["status"=>"error","message"=>"Email already exists"]);
            exit;
        }

        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssssi", $name, $email, $hashed, $role, $status);

        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error","message"=>$conn->error]);
        exit;
    }

    /* ---- UPDATE ADMIN ---- */
    if ($_POST['action'] === 'update') {
        $id    = intval($_POST['id']);
        $name  = trim($_POST['name']);
        $email = trim($_POST['email']);
        $pass  = $_POST['password'] ?? '';

        if ($pass) {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET name=?, email=?, password=? WHERE id=?");
            $stmt->bind_param("sssi", $name, $email, $hash, $id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET name=?, email=? WHERE id=?");
            $stmt->bind_param("ssi", $name, $email, $id);
        }

        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error","message"=>$conn->error]);
        exit;
    }

    /* ---- DELETE ADMIN ---- */
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['id']);

        if ($id == $_SESSION['user_id']) {
            echo json_encode(["status"=>"error","message"=>"You cannot delete your own account"]);
            exit;
        }

        $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
        $stmt->bind_param("i", $id);
        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error"]);
        exit;
    }
    exit;
}

/* =============================
   FETCH ADMINS
============================= */
$admins = $conn->query("SELECT id, name, email, status, created_at FROM users WHERE role='admin' ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admin Management | Ionoxe LMS</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Inter', sans-serif; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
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
            <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard
            </a>
            
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Management</p>
            <a href="admins.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
                <i data-lucide="shield" class="w-5 h-5"></i> Admins
            </a>
            <a href="batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layers" class="w-5 h-5"></i> Batches
            </a>
            <a href="trainers.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="briefcase" class="w-5 h-5"></i> Trainers
            </a>
            <a href="courses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="book-open" class="w-5 h-5"></i> Courses
            </a>
            <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="users" class="w-5 h-5"></i> Students
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i> Sign Out
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        
        <header class="md:hidden bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Admins</h1>
            </div>
            <button onclick="openAdd()" class="p-2 text-indigo-600 bg-indigo-50 rounded-full active:bg-indigo-100">
                <i data-lucide="plus" class="w-5 h-5"></i>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 pb-24 md:p-8 no-scrollbar">
            
            <div class="hidden md:flex justify-between items-center mb-6">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">Admin Management</h1>
                    <p class="text-sm text-slate-500">Manage system administrators and access.</p>
                </div>
                <button onclick="openAdd()" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium shadow-sm transition">
                    <i data-lucide="plus" class="w-4 h-4"></i> Add Admin
                </button>
            </div>

            <?php if ($admins->num_rows > 0): ?>
                
                <div class="md:hidden space-y-4">
                    <?php 
                    $admins->data_seek(0); 
                    while ($a = $admins->fetch_assoc()): 
                        $json = htmlspecialchars(json_encode($a), ENT_QUOTES);
                    ?>
                    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col gap-3">
                        <div class="flex justify-between items-start">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-indigo-100 flex items-center justify-center text-sm font-bold text-indigo-700">
                                    <?= strtoupper(substr($a['name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-slate-900"><?= htmlspecialchars($a['name']) ?></h3>
                                    <p class="text-xs text-slate-500"><?= htmlspecialchars($a['email']) ?></p>
                                </div>
                            </div>
                            <span class="px-2 py-1 rounded text-[10px] font-bold border <?= $a['status'] ? 'bg-green-50 text-green-700 border-green-200' : 'bg-red-50 text-red-700 border-red-200' ?>">
                                <?= $a['status'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>

                        <div class="flex gap-2 mt-1 pt-3 border-t border-slate-100">
                            <button onclick="openEdit(<?= $json ?>)" class="flex-1 py-2 text-sm font-medium text-indigo-600 bg-indigo-50 rounded-lg hover:bg-indigo-100 transition text-center">
                                Edit
                            </button>
                            <?php if($a['id'] != $_SESSION['user_id']): ?>
                                <button onclick="deleteAdmin(<?= $a['id'] ?>)" class="flex-1 py-2 text-sm font-medium text-red-600 bg-red-50 rounded-lg hover:bg-red-100 transition text-center">
                                    Delete
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>

                <div class="hidden md:block bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase font-semibold text-slate-500">
                            <tr>
                                <th class="px-6 py-4">Name</th>
                                <th class="px-6 py-4">Email</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php 
                            $admins->data_seek(0);
                            while ($a = $admins->fetch_assoc()): 
                                $json = htmlspecialchars(json_encode($a), ENT_QUOTES);
                            ?>
                            <tr class="hover:bg-slate-50 transition">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-xs font-bold text-indigo-700">
                                            <?= strtoupper(substr($a['name'], 0, 1)) ?>
                                        </div>
                                        <span class="font-medium text-slate-900"><?= htmlspecialchars($a['name']) ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-600">
                                    <?= htmlspecialchars($a['email']) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium <?= $a['status'] ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                                        <span class="w-1.5 h-1.5 rounded-full mr-1.5 <?= $a['status'] ? 'bg-green-600' : 'bg-red-600' ?>"></span>
                                        <?= $a['status'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right space-x-2">
                                    <button onclick="openEdit(<?= $json ?>)" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium">Edit</button>
                                    
                                    <?php if($a['id'] != $_SESSION['user_id']): ?>
                                        <span class="text-slate-300">|</span>
                                        <button onclick="deleteAdmin(<?= $a['id'] ?>)" class="text-red-600 hover:text-red-800 text-sm font-medium">Delete</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>
                <div class="flex flex-col items-center justify-center py-12 text-slate-400">
                    <i data-lucide="shield-alert" class="w-12 h-12 opacity-20 mb-2"></i>
                    <p>No admins found.</p>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="home" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="courses.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="book-open" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Courses</span>
            </a>
            <div class="relative -top-5">
                <button onclick="openAdd()" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                    <i data-lucide="plus" class="w-6 h-6"></i>
                </button>
            </div>
            <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Students</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="user" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <div id="modal" class="fixed inset-0 z-[60] hidden bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-md transform scale-100 transition-transform">
            <div class="flex justify-between items-center mb-5">
                <h3 id="modalTitle" class="text-lg font-bold text-slate-900">Add Admin</h3>
                <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <form id="form">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="id">

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Full Name</label>
                        <input type="text" name="name" id="name" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Email Address</label>
                        <input type="email" name="email" id="email" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Password <span class="text-xs font-normal text-slate-400" id="passHint"></span></label>
                        <input type="password" name="password" id="password" class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" onclick="closeModal()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 shadow-sm">Save</button>
                </div>
            </form>
        </div>
    </div>

<script>
    lucide.createIcons();

    const modal = document.getElementById('modal');
    const form = document.getElementById('form');
    
    // Inputs
    const titleEl = document.getElementById('modalTitle');
    const actionEl = document.getElementById('action');
    const idEl = document.getElementById('id');
    const nameEl = document.getElementById('name');
    const emailEl = document.getElementById('email');
    const passEl = document.getElementById('password');
    const passHintEl = document.getElementById('passHint');

    function openAdd(){
        form.reset();
        actionEl.value = 'add';
        idEl.value = '';
        titleEl.innerText = 'Add Admin';
        passEl.required = true;
        passEl.placeholder = "Enter password";
        passHintEl.innerText = "";
        modal.classList.remove('hidden');
    }

    function openEdit(d){
        openAdd(); 
        titleEl.innerText = 'Edit Admin';
        actionEl.value = 'update';
        idEl.value = d.id;
        nameEl.value = d.name;
        emailEl.value = d.email;
        passEl.required = false;
        passEl.placeholder = "Leave empty to keep current";
        passHintEl.innerText = "(Optional)";
    }

    function closeModal(){ 
        modal.classList.add('hidden'); 
    }

    form.onsubmit = e => {
        e.preventDefault();
        const fd = new FormData(form);
        fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.status === 'success') location.reload();
            else alert(d.message);
        })
        .catch(err => alert("Network error"));
    }

    function deleteAdmin(id){
        if(!confirm('Are you sure you want to delete this admin? This cannot be undone.')) return;
        const fd = new FormData();
        fd.append('action', 'delete');
        fd.append('id', id);
        fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.status === 'success') location.reload();
            else alert(d.message);
        });
    }
</script>

</body>
</html>