<?php
define('ACCESS', true);
session_start();
require_once "config.php";

// --- 1. Security Check ---
if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['student_id']);
$company_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($company_id === 0) {
    header("Location: internship.php");
    exit();
}

// --- 2. Helper Functions ---
function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

// --- 3. Fetch Student Info ---
$student = $conn->query("SELECT id, student_id, name FROM students WHERE id = $student_id")->fetch_assoc();

// --- 4. Verify Company Assignment ---
$sql_company = "
    SELECT c.* FROM companies c
    JOIN company_assignments ca ON c.id = ca.company_id
    WHERE c.id = $company_id AND ca.student_id = $student_id
";
$company_res = $conn->query($sql_company);

if ($company_res->num_rows === 0) {
    header("Location: internship.php");
    exit();
}
$company = $company_res->fetch_assoc();

// --- 5. Fetch Projects ---
$sql_projects = "
    SELECT p.*, 
           COALESCE(ps.status, 'New') as student_status,
           ps.grade
    FROM projects p
    LEFT JOIN project_submissions ps ON p.id = ps.project_id AND ps.student_id = $student_id
    WHERE p.company_id = $company_id
    ORDER BY p.deadline ASC
";
$projects = $conn->query($sql_projects);
$has_projects = $projects->num_rows > 0;

// --- 6. Notifications ---
$notifications_count = 0;
$sql = "SELECT COUNT(*) FROM notifications 
        WHERE (recipient_type = 'all' OR (recipient_type = 'student' AND FIND_IN_SET($student_id, student_ids))) 
        AND is_read = 0";
$notifications_count = $conn->query($sql)->fetch_row()[0];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title><?= esc($company['name']) ?> Projects | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Inter', sans-serif; background-color: #f1f3f6; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    [x-cloak] { display: none !important; }
    
    /* Animation */
    @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    .animate-card { animation: fadeInUp 0.4s ease-out forwards; opacity: 0; }
</style>
</head>

<body class="text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden" x-data="{ modalOpen: false, currentProject: {} }">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
        <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-semibold tracking-tight text-white">Ionoxe LMS</span>
            </div>
        </div>
        <nav class="flex-1 overflow-y-auto no-scrollbar py-4 px-3 space-y-1">
            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Menu</p>
            
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Dashboard</span>
            </a>
            <a href="mycourses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="book-open" class="w-5 h-5"></i>
                <span class="font-medium text-sm">My Courses</span>
            </a>
            <a href="assignments.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="file-text" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Assignments</span>
            </a>
            <a href="quizzes.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="check-circle" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Quizzes</span>
            </a>
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="calendar-check" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Attendance</span>
            </a>
            <a href="internship.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm transition">
                <i data-lucide="briefcase" class="w-5 h-5"></i>
                <span class="font-medium text-sm">Internship</span>
            </a>

            <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Account</p>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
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
        
        <header class="md:hidden bg-white shadow-sm h-14 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-medium text-slate-800">Projects</h1>
            </div>
            <div class="relative">
                <i data-lucide="bell" class="w-6 h-6 text-slate-600"></i>
                <?php if($notifications_count > 0): ?>
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 bg-red-500 rounded-full border-2 border-white"></span>
                <?php endif; ?>
            </div>
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-800">Assigned Projects</h1>
            <div class="flex items-center gap-3">
                <div class="text-right hidden lg:block">
                    <p class="text-sm font-medium text-slate-700"><?= esc($student['name']) ?></p>
                    <p class="text-xs text-slate-500">Student ID: <?= esc($student['student_id']) ?></p>
                </div>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($student['name']) ?>&background=4f46e5&color=fff" class="w-9 h-9 rounded-full border shadow-sm">
            </div>
        </header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-4 md:p-8 pb-32 no-scrollbar">
            <div class="max-w-7xl mx-auto space-y-8">

                <div>
                    <a href="internship.php" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-indigo-600 transition-colors">
                        <i data-lucide="arrow-left" class="w-4 h-4"></i> Back to Organizations
                    </a>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-6 md:p-8 shadow-sm flex flex-col md:flex-row items-center md:items-start gap-6 relative overflow-hidden">
                    <div class="absolute top-0 left-0 w-full h-1 bg-indigo-600"></div>
                    
                    <div class="w-20 h-20 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-center p-2 shrink-0">
                        <?php if (!empty($company['logo'])): ?>
                            <img src="<?= esc($company['logo']) ?>" alt="Logo" class="w-full h-full object-contain mix-blend-multiply">
                        <?php else: ?>
                            <i data-lucide="building-2" class="w-10 h-10 text-slate-400"></i>
                        <?php endif; ?>
                    </div>
                    
                    <div class="flex-1 text-center md:text-left">
                        <h1 class="text-2xl font-bold text-slate-900"><?= esc($company['name']) ?></h1>
                        <div class="flex flex-wrap justify-center md:justify-start gap-2 mt-2">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-100">
                                <?= esc($company['industry']) ?>
                            </span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                <i data-lucide="map-pin" class="w-3 h-3"></i> <?= esc($company['location']) ?>
                            </span>
                        </div>
                        <p class="text-slate-500 text-sm mt-4 max-w-3xl leading-relaxed">
                            <?= esc($company['description']) ?>
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php if ($has_projects): ?>
                        <?php 
                        $delay = 0;
                        while ($proj = $projects->fetch_assoc()): 
                            $delay += 100;
                            // Status Logic
                            $status = $proj['student_status'];
                            $statusClass = 'bg-blue-50 text-blue-700 border-blue-100'; // Default New
                            if($status === 'In Progress') $statusClass = 'bg-orange-50 text-orange-700 border-orange-100';
                            if($status === 'Submitted') $statusClass = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                            if($status === 'Graded') $statusClass = 'bg-purple-50 text-purple-700 border-purple-100';
                        ?>
                        <div @click="modalOpen = true; currentProject = {
                                id: '<?= $proj['id'] ?>',
                                title: `<?= addslashes(esc($proj['title'])) ?>`,
                                desc: `<?= addslashes(esc($proj['description'])) ?>`,
                                status: '<?= $status ?>',
                                deadline: '<?= date('M j, Y', strtotime($proj['deadline'])) ?>',
                                stack: '<?= addslashes(esc($proj['tech_stack'])) ?>'
                            }"
                             class="animate-card bg-white rounded-2xl border border-slate-200 shadow-sm hover:shadow-lg transition-all duration-300 hover:-translate-y-1 p-6 cursor-pointer group flex flex-col h-full"
                             style="animation-delay: <?= $delay ?>ms">
                            
                            <div class="flex justify-between items-start mb-4">
                                <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full border <?= $statusClass ?>">
                                    <?= $status ?>
                                </span>
                                <span class="text-xs font-bold text-slate-400 uppercase tracking-wide">
                                    <?= esc($proj['difficulty']) ?>
                                </span>
                            </div>

                            <h3 class="text-lg font-bold text-slate-800 mb-2 leading-tight group-hover:text-indigo-600 transition-colors">
                                <?= esc($proj['title']) ?>
                            </h3>
                            
                            <p class="text-xs text-slate-500 mb-6 font-mono bg-slate-50 inline-block px-2 py-1 rounded border border-slate-100 truncate w-full">
                                <?= esc($proj['tech_stack']) ?>
                            </p>

                            <div class="mt-auto pt-4 border-t border-slate-50 flex justify-between items-end">
                                <div>
                                    <p class="text-[10px] uppercase font-bold text-slate-400 mb-0.5">Deadline</p>
                                    <p class="text-xs font-bold text-rose-600 bg-rose-50 px-2 py-0.5 rounded">
                                        <?= date('M j, Y', strtotime($proj['deadline'])) ?>
                                    </p>
                                </div>
                                <span class="text-indigo-600 text-xs font-bold flex items-center gap-1 group-hover:gap-2 transition-all">
                                    Details <i data-lucide="arrow-right" class="w-3 h-3"></i>
                                </span>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-span-full py-20 text-center bg-white rounded-2xl border border-dashed border-slate-300">
                            <div class="inline-flex p-4 bg-slate-50 rounded-full mb-4">
                                <i data-lucide="folder-open" class="w-10 h-10 text-slate-300"></i>
                            </div>
                            <h3 class="text-lg font-bold text-slate-800">No Projects Found</h3>
                            <p class="text-slate-500 text-sm mt-1">There are no projects assigned for this company yet.</p>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="layout-dashboard" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="mycourses.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="book-open" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Courses</span>
            </a>
            <a href="assignments.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="file-text" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Tasks</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="user" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <div x-show="modalOpen" class="fixed inset-0 z-[60] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true" x-cloak>
        <div x-show="modalOpen" 
             x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" 
             x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" 
             class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" @click="modalOpen = false"></div>

        <div class="flex items-center justify-center min-h-screen p-4 text-center sm:p-0">
            <div x-show="modalOpen" 
                 x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" 
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200" 
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" 
                 class="relative inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg w-full border border-slate-100">
                
                <div class="bg-white px-6 pt-6 pb-4">
                    <div class="flex justify-between items-start mb-4 pb-4 border-b border-slate-100">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-100 mb-2 inline-block" x-text="currentProject.status"></span>
                            <h3 class="text-xl font-bold text-slate-900 leading-tight" x-text="currentProject.title"></h3>
                        </div>
                        <button @click="modalOpen = false" class="text-slate-400 hover:text-slate-600 transition">
                            <i data-lucide="x" class="w-5 h-5"></i>
                        </button>
                    </div>
                    
                    <div class="space-y-4">
                        <p class="text-sm text-slate-600 leading-relaxed whitespace-pre-wrap" x-text="currentProject.desc"></p>
                        
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-100 space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-slate-500 font-medium">Tech Stack</span>
                                <span class="font-mono text-slate-800 bg-white px-2 py-0.5 rounded border border-slate-200 text-xs" x-text="currentProject.stack"></span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-slate-500 font-medium">Deadline</span>
                                <span class="font-bold text-rose-600" x-text="currentProject.deadline"></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-slate-50 px-6 py-4 sm:flex sm:flex-row-reverse gap-3 border-t border-slate-100">
                    <button type="button" class="w-full inline-flex justify-center rounded-xl border border-transparent shadow-sm px-5 py-2.5 bg-indigo-600 text-sm font-bold text-white hover:bg-indigo-700 focus:outline-none transition-all sm:w-auto shadow-indigo-200">
                        Open Workspace
                    </button>
                    <button type="button" class="mt-3 w-full inline-flex justify-center rounded-xl border border-slate-300 shadow-sm px-5 py-2.5 bg-white text-sm font-bold text-slate-700 hover:bg-slate-50 focus:outline-none transition-all sm:mt-0 sm:w-auto" @click="modalOpen = false">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

<script>
    lucide.createIcons();
</script>

</body>
</html>