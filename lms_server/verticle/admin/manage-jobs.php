<?php
session_start();
require_once "config.php";

/* =============================
   ERROR REPORTING & SECURITY
============================= */
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'DIRECTOR') {
    header("Location: ../login.php");
    exit;
}

$message = "";
$edit_job = null;

/* =============================
   1. HANDLE DELETE
============================= */
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM jobs WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) { $message = "deleted"; }
    $stmt->close();
}

/* =============================
   2. HANDLE STATUS TOGGLE
============================= */
if (isset($_GET['toggle_status']) && isset($_GET['current'])) {
    $id = intval($_GET['toggle_status']);
    $new_status = ($_GET['current'] === 'active') ? 'inactive' : 'active';
    $stmt = $conn->prepare("UPDATE jobs SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $id);
    $stmt->execute();
    $stmt->close();
}

/* =============================
   3. HANDLE EDIT FETCH
============================= */
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    $res = $conn->query("SELECT * FROM jobs WHERE id = $id");
    $edit_job = $res->fetch_assoc();
}

/* =============================
   4. HANDLE POST (CREATE/UPDATE)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title          = $_POST['title'];
    $company        = $_POST['company'];
    $location       = $_POST['location'];
    $posted_date    = $_POST['posted_date'];
    $description    = $_POST['description'];
    $required_skill = $_POST['required_skill'];
    $url            = $_POST['url'];
    $status         = $_POST['status'];

    if (isset($_POST['job_id']) && !empty($_POST['job_id'])) {
        $id = intval($_POST['job_id']);
        $stmt = $conn->prepare("UPDATE jobs SET title=?, company=?, location=?, posted_date=?, description=?, required_skill=?, url=?, status=? WHERE id=?");
        $stmt->bind_param("ssssssssi", $title, $company, $location, $posted_date, $description, $required_skill, $url, $status, $id);
        $message = $stmt->execute() ? "updated" : "error";
    } else {
        $stmt = $conn->prepare("INSERT INTO jobs (title, company, location, posted_date, description, required_skill, url, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssss", $title, $company, $location, $posted_date, $description, $required_skill, $url, $status);
        $message = $stmt->execute() ? "success" : "error";
    }
    $stmt->close();
}

// FETCH ALL JOBS
$all_jobs = $conn->query("SELECT * FROM jobs ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manage Jobs | Ionoxe Director</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f1f3f6; -webkit-tap-highlight-color: transparent; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
        <div class="h-16 flex items-center px-6 border-b border-slate-800">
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
            <a href="manage_jobs.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm transition">
                <i data-lucide="briefcase" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Job Openings</span>
            </a>

            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Account</p>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="user" class="w-5 h-5"></i>
                <span class="font-medium text-sm">My Profile</span>
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="../logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Sign Out</span>
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        
        <header class="md:hidden bg-white/90 backdrop-blur-md border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40 pt-safe">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Jobs CRUD</h1>
            </div>
            <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name'] ?? 'Admin') ?>&background=4f46e5&color=fff" class="w-8 h-8 rounded-full border border-slate-200">
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8 min-h-[64px]">
            <h1 class="text-xl font-semibold text-slate-800">Manage Recruitment</h1>
            <div class="flex items-center gap-6">
                <div class="text-right">
                    <p class="text-sm font-medium text-slate-700"><?= htmlspecialchars($_SESSION['name'] ?? 'Director') ?></p>
                    <p class="text-[10px] font-bold text-indigo-600 uppercase tracking-widest leading-none mt-1">LMS Director</p>
                </div>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name'] ?? 'Admin') ?>&background=4f46e5&color=fff" class="w-9 h-9 rounded-full border shadow-sm">
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 pb-32 no-scrollbar bg-[#f1f3f6]">
            <div class="max-w-4xl mx-auto space-y-8">
                
                <?php if($message): ?>
                <div class="p-4 rounded-xl border flex items-center gap-3 shadow-sm bg-white border-slate-200 animate-in fade-in slide-in-from-top-4 duration-300">
                    <i data-lucide="info" class="w-5 h-5 text-indigo-600"></i>
                    <span class="text-sm font-medium text-slate-700 uppercase tracking-tight">System: <?= ucfirst($message) ?></span>
                </div>
                <?php endif; ?>

                <section>
                    <div class="mb-4 flex justify-between items-center">
                        <h2 class="text-lg font-bold text-slate-800"><?= $edit_job ? 'Edit Job Listing' : 'Add New Opening' ?></h2>
                        <?php if($edit_job): ?><a href="manage_jobs.php" class="text-[10px] font-bold text-red-500 hover:underline tracking-widest">CANCEL EDIT</a><?php endif; ?>
                    </div>
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden">
                        <form method="POST" class="p-6 space-y-5">
                            <input type="hidden" name="job_id" value="<?= $edit_job['id'] ?? '' ?>">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div class="md:col-span-2">
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Position Title</label>
                                    <input type="text" name="title" required value="<?= $edit_job['title'] ?? '' ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-indigo-600 outline-none text-sm">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Company</label>
                                    <input type="text" name="company" required value="<?= $edit_job['company'] ?? '' ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-indigo-600 outline-none text-sm">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Location</label>
                                    <input type="text" name="location" value="<?= $edit_job['location'] ?? '' ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-indigo-600 outline-none text-sm">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Posted Date</label>
                                    <input type="date" name="posted_date" value="<?= $edit_job['posted_date'] ?? date('Y-m-d') ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-indigo-600 outline-none text-sm">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Status</label>
                                    <select name="status" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-indigo-600 outline-none text-sm">
                                        <option value="active" <?= (isset($edit_job['status']) && $edit_job['status'] == 'active') ? 'selected' : '' ?>>Active</option>
                                        <option value="inactive" <?= (isset($edit_job['status']) && $edit_job['status'] == 'inactive') ? 'selected' : '' ?>>Inactive</option>
                                    </select>
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Application URL</label>
                                    <input type="url" name="url" value="<?= $edit_job['url'] ?? '' ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-indigo-600 outline-none text-sm">
                                </div>
                                <div class="md:col-span-2 text-right">
                                    <button type="submit" class="bg-indigo-600 text-white font-bold px-8 py-3 rounded-xl hover:bg-indigo-700 transition shadow-lg shadow-indigo-100 flex items-center gap-2 ml-auto">
                                        <i data-lucide="check" class="w-4 h-4"></i> <?= $edit_job ? 'Update' : 'Publish' ?>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </section>

                <section>
                    <h3 class="text-lg font-bold text-slate-800 mb-4 tracking-tight">Current Listings</h3>
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                        <div class="overflow-x-auto no-scrollbar">
                            <table class="w-full text-left border-collapse">
                                <tbody class="divide-y divide-slate-100">
                                    <?php while($row = $all_jobs->fetch_assoc()): ?>
                                    <tr class="hover:bg-slate-50 transition-colors group">
                                        <td class="px-6 py-4">
                                            <p class="text-sm font-bold text-slate-800"><?= htmlspecialchars($row['title']) ?></p>
                                            <p class="text-[10px] text-slate-400 font-medium uppercase tracking-tighter"><?= htmlspecialchars($row['company']) ?> • <?= htmlspecialchars($row['location']) ?></p>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <a href="?toggle_status=<?= $row['id'] ?>&current=<?= $row['status'] ?>" class="text-[9px] font-extrabold px-2 py-1 rounded border <?= $row['status'] == 'active' ? 'border-emerald-200 text-emerald-600 bg-emerald-50' : 'border-slate-200 text-slate-400' ?>">
                                                <?= strtoupper($row['status']) ?>
                                            </a>
                                        </td>
                                        <td class="px-6 py-4 text-right whitespace-nowrap">
                                            <div class="flex items-center justify-end gap-2">
                                                <a href="?edit=<?= $row['id'] ?>" class="p-2 text-slate-400 hover:text-indigo-600 transition"><i data-lucide="edit" class="w-4 h-4"></i></a>
                                                <a href="?delete=<?= $row['id'] ?>" onclick="return confirm('Confirm delete?')" class="p-2 text-slate-400 hover:text-red-500 transition"><i data-lucide="trash-2" class="w-4 h-4"></i></a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>
        </div>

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

            <a href="../logout.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-red-500 active:text-red-600">
                <i data-lucide="log-out" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Logout</span>
            </a>

        </div>
    </nav>


    </main>

    <script>lucide.createIcons();</script>
</body>
</html>