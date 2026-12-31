<?php
session_start();
require_once "config.php";

/* =============================
   SESSION CHECK
============================= */
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = "";
$msgType = "";

/* =============================
   HANDLE PROFILE UPDATE
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if ($name && $email) {
        if (!empty($password)) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, password = ? WHERE id = ?");
            $stmt->bind_param("sssi", $name, $email, $hashed, $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET name = ?, email = ? WHERE id = ?");
            $stmt->bind_param("ssi", $name, $email, $user_id);
        }

        if ($stmt->execute()) {
            $_SESSION['name'] = $name;
            $message = "Profile updated successfully!";
            $msgType = "success";
        } else {
            $message = "Failed to update profile.";
            $msgType = "error";
        }
    } else {
        $message = "Name and Email are required.";
        $msgType = "error";
    }
}

/* =============================
   FETCH USER DETAILS
============================= */
$stmt = $conn->prepare("SELECT name, email, role, created_at FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
<title>My Profile | Ionoxe LMS</title>

<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="theme-color" content="#ffffff">

<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
    body { font-family: 'Inter', sans-serif; background-color: #f1f3f6; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    .pt-safe { padding-top: env(safe-area-inset-top); }
</style>
</head>

<body class="text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden">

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
            
            <a href="lessons.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="calendar-check" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Lessons</span>
            </a>
            
            <a href="certificates.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="calendar-check" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Certificates</span>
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

    <main class="flex-1 flex flex-col h-full relative overflow-hidden bg-[#f1f3f6]">
        
        <header class="md:hidden bg-white shadow-sm h-14 flex items-center justify-between px-4 sticky top-0 z-40 pt-safe">
            <h1 class="text-lg font-medium text-slate-800">My Profile</h1>
            <img src="https://ionox.ct.ws/red-logo.png" class="w-6 h-6 rounded" alt="Logo">
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-800">Account Settings</h1>
            <div class="flex items-center gap-3">
                <p class="text-sm font-medium text-slate-700"><?= htmlspecialchars($user['name']) ?></p>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['name']) ?>&background=4f46e5&color=fff" class="w-9 h-9 rounded-full border shadow-sm">
            </div>
        </header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden pb-36 md:p-8 no-scrollbar">
            <div class="max-w-4xl mx-auto space-y-4">

                <?php if ($message): ?>
                <div class="m-4 md:mx-0 p-4 rounded-lg text-sm font-medium <?= $msgType === 'success' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                    <?= $message ?>
                </div>
                <?php endif; ?>

                <div class="bg-white p-4 md:rounded-lg shadow-sm flex items-center gap-4">
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['name']) ?>&background=4f46e5&color=fff&size=128" 
                         class="w-14 h-14 md:w-16 md:h-16 rounded-full border-2 border-slate-100">
                    <div class="flex-1">
                        <p class="text-xs text-slate-500 font-medium uppercase tracking-wide">Hello,</p>
                        <h2 class="text-lg font-bold text-slate-900"><?= htmlspecialchars($user['name']) ?></h2>
                        <p class="text-xs text-slate-400"><?= htmlspecialchars($user['email']) ?></p>
                    </div>
                    <button onclick="toggleEditModal()" class="text-xs font-medium text-indigo-600 bg-indigo-50 px-3 py-1.5 rounded-full">Edit</button>
                </div>

                <div class="bg-white md:rounded-lg shadow-sm overflow-hidden">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                        <p class="text-xs font-semibold text-slate-500 uppercase">Academics</p>
                    </div>

                    <a href="admin_dashboard.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="home" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Home</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>

                    <a href="courses.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="book-open" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Courses</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>

                    <a href="students.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="users" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Students</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>
                    
                    
                    <a href="attendance.php" class="flex items-center gap-4 p-4 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="calendar-check" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Attendance</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>
                
                
                <a href="schedules.php" class="flex items-center gap-4 p-4 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="calendar-sync" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Schedules</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>
                
            
            <a href="batches.php" class="flex items-center gap-4 p-4 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="swatch-book" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Batches</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>
                    
                    <a href="lessons.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="users" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Lessons</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>
                    
                    <a href="certificates.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="users" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Certificates</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>
                    
                    <a href="manage-jobs.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="users" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Carrer Hub</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>

                </div>

                <div class="bg-white md:rounded-lg shadow-sm overflow-hidden">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                        <p class="text-xs font-semibold text-slate-500 uppercase">Staff & Admin</p>
                    </div>

                    <a href="trainers.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="briefcase" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Trainers</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>

                    <a href="trainers_attendance.php" class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="clock" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Trainers Attendance</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>

                    <a href="admin.php" class="flex items-center gap-4 p-4 hover:bg-slate-50 transition">
                        <div class="text-indigo-600"><i data-lucide="shield-check" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Admins</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </a>
                </div>

                <div class="bg-white md:rounded-lg shadow-sm overflow-hidden mb-6">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                        <p class="text-xs font-semibold text-slate-500 uppercase">Account</p>
                    </div>

                    <div class="flex items-center gap-4 p-4 border-b border-slate-100 hover:bg-slate-50 transition cursor-pointer" onclick="toggleEditModal()">
                        <div class="text-indigo-600"><i data-lucide="user-cog" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-slate-800">Profile Settings</h3></div>
                        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-400"></i>
                    </div>

                    <a href="logout.php" class="flex items-center gap-4 p-4 hover:bg-red-50 transition group">
                        <div class="text-red-500"><i data-lucide="log-out" class="w-5 h-5"></i></div>
                        <div class="flex-1"><h3 class="font-medium text-red-600">Log Out</h3></div>
                    </a>
                </div>

                <div class="text-center text-xs text-slate-400 pb-4">
                    Ionoxe LMS v1.2 • Joined <?= date('M Y', strtotime($user['created_at'])) ?>
                </div>

            </div>
        </div>
    </main>

    <div id="editModal" class="fixed inset-0 z-[60] hidden" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" onclick="toggleEditModal()"></div>
        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-md">
                    <form method="POST" class="p-6">
                        <div class="flex items-center justify-between mb-5">
                            <h3 class="text-lg font-bold text-slate-900">Edit Profile</h3>
                            <button type="button" onclick="toggleEditModal()" class="text-slate-400 hover:text-slate-600">
                                <i data-lucide="x" class="w-6 h-6"></i>
                            </button>
                        </div>
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Full Name</label>
                                <input type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 border">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Email Address</label>
                                <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 border">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Change Password</label>
                                <input type="password" name="password" placeholder="Leave blank to keep current" class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 border">
                            </div>
                        </div>
                        <div class="mt-8 flex justify-end gap-3">
                            <button type="button" onclick="toggleEditModal()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50">Cancel</button>
                            <button type="submit" name="update_profile" class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 shadow-lg shadow-indigo-200">Save Changes</button>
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
                <button onclick="toggleEditModal()" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                    <i data-lucide="plus" class="w-6 h-6"></i>
                </button>
            </div>

            <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Students</span>
            </a>

            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
                <i data-lucide="user-circle" class="w-6 h-6 fill-current"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>

        </div>
    </nav>

<script>
    lucide.createIcons();
    function toggleEditModal() {
        const modal = document.getElementById('editModal');
        modal.classList.toggle('hidden');
    }
</script>

</body>
</html>