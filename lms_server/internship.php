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

// --- 2. Helper Functions ---
function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

// --- 3. Fetch Student Info ---
$student = $conn->query("SELECT id, student_id, name FROM students WHERE id = $student_id")->fetch_assoc();

// --- 4. Fetch Assigned Companies ---
$sql_companies = "
    SELECT c.*, co.title AS course_title
    FROM companies c
    JOIN company_assignments ca ON c.id = ca.company_id
    LEFT JOIN courses co ON ca.course_id = co.id
    WHERE ca.student_id = $student_id
    ORDER BY c.name ASC
";
$companies = $conn->query($sql_companies);
$has_companies = $companies->num_rows > 0;

// --- 5. Notifications ---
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
<title>Internship | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Inter', sans-serif; background-color: #f1f3f6; -webkit-tap-highlight-color: transparent; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    
    /* Animation */
    @keyframes fadeInUp { 
        from { opacity: 0; transform: translateY(10px); } 
        to { opacity: 1; transform: translateY(0); } 
    }
    .animate-card { animation: fadeInUp 0.4s ease-out forwards; opacity: 0; }
</style>
</head>

<body class="text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <?php include 'header.php'; ?>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden bg-[#f1f3f6]">
        
        <header class="md:hidden bg-white shadow-sm h-14 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-medium text-slate-800">Internship</h1>
            </div>
            <div class="relative">
                <i data-lucide="bell" class="w-6 h-6 text-slate-600"></i>
                <?php if($notifications_count > 0): ?>
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 bg-red-500 rounded-full border-2 border-white"></span>
                <?php endif; ?>
            </div>
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-800">Assigned Companies</h1>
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

                <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                    <div>
                        <h2 class="text-2xl font-bold text-slate-800 tracking-tight">Your Organizations</h2>
                        <p class="text-sm text-slate-500 mt-1">Manage your assigned projects and company details.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php if ($has_companies): ?>
                        <?php 
                        $delay = 0;
                        while ($comp = $companies->fetch_assoc()): 
                            $delay += 100;
                        ?>
                        <div class="animate-card bg-white rounded-2xl border border-slate-200 shadow-sm hover:shadow-lg transition-all duration-300 hover:-translate-y-1 flex flex-col h-full overflow-hidden group" style="animation-delay: <?= $delay ?>ms">
                            
                            <div class="p-6 pb-4 flex items-start gap-4">
                                <div class="w-14 h-14 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-center p-2 shrink-0">
                                    <?php if (!empty($comp['logo'])): ?>
                                        <img src="<?= esc($comp['logo']) ?>" alt="Logo" class="w-full h-full object-contain mix-blend-multiply">
                                    <?php else: ?>
                                        <i data-lucide="building-2" class="w-8 h-8 text-slate-400"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-lg font-bold text-slate-800 leading-tight truncate group-hover:text-indigo-600 transition-colors">
                                        <?= esc($comp['name']) ?>
                                    </h3>
                                    <span class="inline-flex mt-1 items-center px-2 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200 uppercase tracking-wide">
                                        <?= esc($comp['industry']) ?>
                                    </span>
                                </div>
                            </div>

                            <div class="px-6 mb-4">
                                <div class="bg-orange-50 border border-orange-100 rounded-lg p-3 flex items-center gap-3">
                                    <div class="bg-white p-1.5 rounded-md shadow-sm text-orange-500">
                                        <i data-lucide="book-open" class="w-4 h-4"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[10px] text-orange-600 font-bold uppercase tracking-wider">Assigned Course</p>
                                        <p class="text-xs font-semibold text-slate-700 truncate">
                                            <?= esc($comp['course_title'] ?? 'General Internship') ?>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="px-6 flex-grow">
                                <p class="text-xs text-slate-500 line-clamp-3 leading-relaxed">
                                    <?= esc($comp['description']) ?>
                                </p>
                            </div>

                            <div class="p-6 pt-4 mt-4 border-t border-slate-50 flex items-center justify-between">
                                <div class="flex items-center gap-1 text-slate-400 text-xs">
                                    <i data-lucide="map-pin" class="w-3 h-3"></i>
                                    <?= esc($comp['location']) ?>
                                </div>
                                
                                <a href="view-projects.php?id=<?= intval($comp['id']) ?>" class="flex items-center gap-1.5 text-xs font-bold text-indigo-600 hover:text-indigo-700 bg-indigo-50 hover:bg-indigo-100 px-3 py-1.5 rounded-lg transition-colors">
                                    View Projects <i data-lucide="arrow-right" class="w-3 h-3"></i>
                                </a>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-span-full py-20 text-center bg-white rounded-2xl border border-dashed border-slate-300">
                            <div class="inline-flex p-4 bg-slate-50 rounded-full mb-4">
                                <i data-lucide="briefcase" class="w-10 h-10 text-slate-300"></i>
                            </div>
                            <h3 class="text-lg font-bold text-slate-800">No Assignments Yet</h3>
                            <p class="text-slate-500 text-sm mt-1 max-w-sm mx-auto">You haven't been assigned to any companies for internship yet. Please check back later.</p>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </main>

<script>
    lucide.createIcons();
</script>

</body>
</html>