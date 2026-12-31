<aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50 shrink-0">
    <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
        <div class="flex items-center gap-3">
            <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
            <span class="text-lg font-semibold tracking-tight text-white">Ionoxe LMS</span>
        </div>
    </div>

    <nav class="flex-1 overflow-y-auto no-scrollbar py-4 px-3 space-y-1">
        <p class="px-3 text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2">Main Menu</p>
        
        <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition text-sm">
            <i data-lucide="layout-dashboard" class="w-5 h-5"></i> <span>Dashboard</span>
        </a>
        
        <a href="mycourses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition text-sm">
            <i data-lucide="book-open" class="w-5 h-5"></i> <span>My Courses</span>
        </a>
    
    <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition text-sm">
            <i data-lucide="calendar-check" class="w-5 h-5"></i> <span>Attendance</span>
        </a>
    
    <a href="assignments.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition text-sm">
            <i data-lucide="file-text" class="w-5 h-5"></i> <span>Assignments</span>
        </a>
    
     <a href="internship.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition text-sm">
            <i data-lucide="briefcase" class="w-5 h-5"></i> <span>Internship</span>
        </a>
        
        <a href="certificates.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition text-sm">
            <i data-lucide="award" class="w-5 h-5"></i> <span>Certificates</span>
        </a>
        
        

        <p class="px-3 text-[10px] font-bold text-slate-500 uppercase tracking-widest mt-6 mb-2">Account</p>
        
        <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition text-sm">
            <i data-lucide="user" class="w-5 h-5"></i> <span>My Profile</span>
        </a>
    </nav>

    <div class="border-t border-slate-800 p-4">
        <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-red-500/10 transition text-slate-400 hover:text-red-400">
            <i data-lucide="log-out" class="w-5 h-5"></i> <span class="text-sm font-medium">Sign Out</span>
        </a>
    </div>
</aside>


<nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50 flex justify-around items-center h-16 shadow-[0_-4px_12px_rgba(0,0,0,0.05)]">
    
    <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 transition-colors">
        <i data-lucide="layout-dashboard" class="w-6 h-6"></i>
        <span class="text-[9px] font-bold uppercase mt-1">Home</span>
    </a>
    
    <a href="mycourses.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 transition-colors">
        <i data-lucide="book-open" class="w-6 h-6"></i>
        <span class="text-[9px] font-bold uppercase mt-1">Courses</span>
    </a>
    
    <a href="attendance.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 transition-colors">
        <i data-lucide="calendar-check" class="w-6 h-6"></i>
        <span class="text-[9px] font-bold uppercase mt-1">Attendance</span>
    </a>
    
    <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 transition-colors">
        <i data-lucide="user" class="w-6 h-6"></i>
        <span class="text-[9px] font-bold uppercase mt-1">Me</span>
    </a>
    
</nav>

<script src="https://unpkg.com/lucide@latest"></script>
<script>lucide.createIcons();</script>