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
    ob_clean();
    header('Content-Type: application/json');

    /* ---- ADD BATCH ---- */
    if ($_POST['action'] === 'add') {
        $name = trim($_POST['batch_name']);
        $date = $_POST['start_date'];

        if (empty($name) || empty($date)) {
            echo json_encode(["status"=>"error","message"=>"All fields required"]);
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO batches (batch_name, start_date) VALUES (?, ?)");
        $stmt->bind_param("ss", $name, $date);

        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error","message"=>$conn->error]);
        exit;
    }

    /* ---- DELETE BATCH ---- */
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("DELETE FROM batches WHERE id=?");
        $stmt->bind_param("i", $id);
        echo $stmt->execute() ? json_encode(["status"=>"success"]) : json_encode(["status"=>"error"]);
        exit;
    }
    exit;
}

/* =============================
   FETCH DATA
============================= */
// Fetch batches with student count
$sql = "SELECT b.*, (SELECT COUNT(*) FROM students s WHERE s.batch_id = b.id) as student_count 
        FROM batches b 
        ORDER BY start_date DESC";
$batches = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Batch Management | Ionoxe LMS</title>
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
            <a href="admins.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="shield" class="w-5 h-5"></i> Admins
            </a>
            <a href="batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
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
                <h1 class="text-lg font-semibold text-slate-800">Batches</h1>
            </div>
            <button onclick="openAdd()" class="p-2 text-indigo-600 bg-indigo-50 rounded-full active:bg-indigo-100">
                <i data-lucide="plus" class="w-5 h-5"></i>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 pb-24 md:p-8 no-scrollbar">
            
            <div class="hidden md:flex justify-between items-center mb-6">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">Batch Management</h1>
                    <p class="text-sm text-slate-500">Create and manage student batches.</p>
                </div>
                <button onclick="openAdd()" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium shadow-sm transition">
                    <i data-lucide="plus" class="w-4 h-4"></i> Add Batch
                </button>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase font-semibold text-slate-500">
                            <tr>
                                <th class="px-6 py-4">Batch Name</th>
                                <th class="px-6 py-4">Start Date</th>
                                <th class="px-6 py-4">Students</th>
                                <th class="px-6 py-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($batches->num_rows > 0): ?>
                                <?php while ($b = $batches->fetch_assoc()): ?>
                                <tr class="hover:bg-slate-50 transition">
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-xs font-bold text-blue-700">
                                                <i data-lucide="layers" class="w-4 h-4"></i>
                                            </div>
                                            <span class="font-medium text-slate-900"><?= htmlspecialchars($b['batch_name']) ?></span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-slate-600">
                                        <?= date("M d, Y", strtotime($b['start_date'])) ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-800">
                                            <?= $b['student_count'] ?> Enrolled
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right space-x-2">
                                        <button onclick="deleteBatch(<?= $b['id'] ?>)" class="text-red-600 hover:text-red-800 text-sm font-medium">Delete</button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="px-6 py-12 text-center text-slate-400">
                                        <i data-lucide="layers" class="w-8 h-8 opacity-40 mx-auto mb-2"></i>
                                        <p>No batches found.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="home" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="courses.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="layers" class="w-6 h-6"></i>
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
                <h3 class="text-lg font-bold text-slate-900">Add New Batch</h3>
                <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <form id="form">
                <input type="hidden" name="action" value="add">

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Batch Name</label>
                        <input type="text" name="batch_name" placeholder="e.g. Java Morning Batch" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Start Date</label>
                        <input type="date" name="start_date" required class="w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-3 py-2 border">
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" onclick="closeModal()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 shadow-sm">Create Batch</button>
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
        modal.classList.remove('hidden');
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

    function deleteBatch(id){
        if(!confirm('Delete this batch? All assigned students will lose their batch assignment.')) return;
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