<?php
// --- CONFIGURATION ---
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";
date_default_timezone_set('Asia/Kolkata');

// --- AUTH CHECK ---
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: index.php");
    exit;
}

$trainer_id = $_SESSION['user_id'];
$message = "";
$msgType = "";

// --- HANDLE FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
    $batch_id = intval($_POST['batch_id']);
    $course_id = intval($_POST['course_id']);
    $date = $_POST['note_date'];
    $title = trim($_POST['title']);
    
    // Get HTML Content from the hidden input (Populated by Quill JS)
    $desc = $_POST['description']; 
    
    $file_path = NULL;

    // Handle Optional Attachment (PDF/DOC)
    if (isset($_FILES['note_file']) && $_FILES['note_file']['error'] === 0) {
        $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt'];
        $filename = $_FILES['note_file']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (in_array($ext, $allowed)) {
            $upload_dir = 'uploads/notes/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            $new_name = uniqid() . "." . $ext;
            $dest = $upload_dir . $new_name;
            
            if (move_uploaded_file($_FILES['note_file']['tmp_name'], $dest)) {
                $file_path = $dest;
            }
        } else {
            $message = "Invalid file type. Only docs (PDF, DOCX, PPT) allowed as attachments.";
            $msgType = "error";
        }
    }

    if (empty($message)) {
        // Insert into DB (Note: description handles HTML)
        $stmt = $conn->prepare("INSERT INTO course_notes (trainer_id, batch_id, course_id, note_date, title, description, file_path) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iiissss", $trainer_id, $batch_id, $course_id, $date, $title, $desc, $file_path);
        
        if ($stmt->execute()) {
            $message = "Note published successfully!";
            $msgType = "success";
        } else {
            $message = "Database Error: " . $conn->error;
            $msgType = "error";
        }
    }
}

// --- DELETE NOTE ---
if (isset($_GET['delete'])) {
    $del_id = intval($_GET['delete']);
    // Optional: Delete physical file if exists
    $check = $conn->query("SELECT file_path FROM course_notes WHERE id=$del_id AND trainer_id=$trainer_id");
    if($row = $check->fetch_assoc()){
        if($row['file_path'] && file_exists($row['file_path'])) unlink($row['file_path']);
    }
    
    $stmt = $conn->prepare("DELETE FROM course_notes WHERE id=? AND trainer_id=?");
    $stmt->bind_param("ii", $del_id, $trainer_id);
    $stmt->execute();
    header("Location: manage_notes.php");
    exit;
}

// --- FETCH ASSIGNED CLASSES ---
$assignments = $conn->query("SELECT DISTINCT ts.batch_id, b.batch_name, ts.course_id, c.title 
                             FROM training_schedules ts
                             JOIN batches b ON ts.batch_id = b.id
                             JOIN courses c ON ts.course_id = c.id
                             WHERE ts.trainer_id = $trainer_id");

// --- FETCH NOTES ---
$selected_batch = $_GET['batch_id'] ?? '';
$selected_course = $_GET['course_id'] ?? '';
$notes = [];

if ($selected_batch && $selected_course) {
    $stmt = $conn->prepare("SELECT * FROM course_notes WHERE trainer_id=? AND batch_id=? AND course_id=? ORDER BY note_date DESC, created_at DESC");
    $stmt->bind_param("iii", $trainer_id, $selected_batch, $selected_course);
    $stmt->execute();
    $res = $stmt->get_result();
    while($row = $res->fetch_assoc()) $notes[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Class Notes | Ionoxe LMS</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style> 
    body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; } 
    .no-scrollbar::-webkit-scrollbar { display: none; }
    
    /* Quill Editor Customization */
    .ql-editor { min-height: 180px; font-size: 1rem; color: #374151; font-family: inherit; }
    .ql-toolbar { border-top-left-radius: 0.75rem; border-top-right-radius: 0.75rem; background-color: #f8fafc; border-color: #e2e8f0; }
    .ql-container { border-bottom-left-radius: 0.75rem; border-bottom-right-radius: 0.75rem; background-color: white; border-color: #e2e8f0; }
    
    /* Rendered Content Styling */
    .note-content img { max-width: 100%; border-radius: 8px; margin: 12px 0; border: 1px solid #e2e8f0; }
    .note-content ul { list-style-type: disc; padding-left: 1.5rem; margin: 0.5rem 0; }
    .note-content ol { list-style-type: decimal; padding-left: 1.5rem; margin: 0.5rem 0; }
    .note-content p { margin-bottom: 0.75rem; line-height: 1.6; }
    .note-content h1 { font-size: 1.5rem; font-weight: 700; margin-top: 1rem; }
    .note-content h2 { font-size: 1.25rem; font-weight: 600; margin-top: 1rem; }
</style>
</head>

<body class="text-slate-900 h-screen flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
        <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-semibold tracking-tight text-white">Ionoxe LMS</span>
            </div>
        </div>
        <nav class="flex-1 py-6 px-3 space-y-1">
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard
            </a>
            <a href="my_batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="users" class="w-5 h-5"></i> My Batches
            </a>
            <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="check-square" class="w-5 h-5"></i> Mark Attendance
            </a>
            <a href="manage_notes.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-lg shadow-indigo-900/50">
                <i data-lucide="file-text" class="w-5 h-5"></i> Class Notes
            </a>
            <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
                <i data-lucide="user" class="w-5 h-5"></i> My Profile
            </a>
        </nav>
        <div class="border-t border-slate-800 p-4">
            <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
                <i data-lucide="log-out" class="w-5 h-5"></i> Sign Out
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden bg-slate-50">
        
        <header class="md:hidden bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <h1 class="text-lg font-semibold text-slate-800">Class Notes</h1>
            </div>
            <button onclick="openModal()" class="bg-indigo-600 text-white p-2 rounded-full shadow-lg active:scale-95 transition">
                <i data-lucide="plus" class="w-5 h-5"></i>
            </button>
        </header>

        <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8 sticky top-0 z-30">
            <div>
                <h1 class="text-xl font-bold text-slate-800">Class Notes</h1>
                <p class="text-xs text-slate-500">Share study material and daily logs.</p>
            </div>
            <button onclick="openModal()" class="bg-indigo-600 text-white px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-indigo-700 flex items-center gap-2 shadow-lg shadow-indigo-200 transition transform hover:-translate-y-0.5">
                <i data-lucide="plus" class="w-4 h-4"></i> Add New Note
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 no-scrollbar">
            
            <div class="max-w-5xl mx-auto">
                
                <?php if($message): ?>
                    <div class="flex items-center gap-3 p-4 mb-6 rounded-xl text-sm font-medium border shadow-sm animate-fade-in-down <?= $msgType == 'success' ? 'bg-emerald-50 text-emerald-700 border-emerald-100' : 'bg-rose-50 text-rose-700 border-rose-100' ?>">
                        <div class="p-1 rounded-full <?= $msgType == 'success' ? 'bg-emerald-100' : 'bg-rose-100' ?>">
                            <i data-lucide="<?= $msgType == 'success' ? 'check' : 'alert-circle' ?>" class="w-4 h-4"></i>
                        </div>
                        <?= $message ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm mb-8">
                    <form method="GET" class="flex flex-col md:flex-row gap-4 items-end">
                        <div class="flex-1 w-full">
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-2 ml-1">Select Batch & Course</label>
                            <div class="relative group">
                                <i data-lucide="layers" class="absolute left-3.5 top-3.5 w-4 h-4 text-slate-400 group-focus-within:text-indigo-500 transition-colors"></i>
                                <select name="combo" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-10 py-3 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none appearance-none cursor-pointer transition hover:bg-white" onchange="updateFilters(this)">
                                    <option value="">-- Select Class Context --</option>
                                    <?php 
                                    $assignments->data_seek(0);
                                    while($row = $assignments->fetch_assoc()): 
                                        $val = $row['batch_id'].'|'.$row['course_id']; 
                                    ?>
                                    <option value="<?= $val ?>" <?= ($selected_batch == $row['batch_id'] && $selected_course == $row['course_id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($row['batch_name'] . ' — ' . $row['title']) ?>
                                    </option>
                                    <?php endwhile; ?>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-3.5 top-3.5 w-4 h-4 text-slate-400 pointer-events-none"></i>
                            </div>
                            <input type="hidden" name="batch_id" id="f_batch" value="<?= $selected_batch ?>">
                            <input type="hidden" name="course_id" id="f_course" value="<?= $selected_course ?>">
                        </div>
                        <button type="submit" class="w-full md:w-auto bg-slate-900 text-white px-8 py-3 rounded-xl text-sm font-bold hover:bg-slate-800 transition shadow-lg shadow-slate-200 flex items-center justify-center gap-2">
                            Load Notes <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        </button>
                    </form>
                </div>

                <?php if(!empty($notes)): ?>
                    <div class="relative space-y-8 pl-6 md:pl-0 before:absolute before:inset-0 before:ml-6 before:-translate-x-px md:before:mx-auto md:before:translate-x-0 before:h-full before:w-0.5 before:bg-slate-200">
                        <?php foreach($notes as $n): ?>
                            <div class="relative flex items-start md:justify-center group">
                                
                                <div class="absolute left-0 md:left-1/2 md:-ml-3 w-6 h-6 rounded-full border-4 border-white bg-indigo-500 shadow-sm z-10 mt-6 md:mt-6"></div>
                                
                                <div class="w-full md:w-[45%] ml-8 md:ml-0 md:mr-auto md:pr-10 group-even:md:ml-auto group-even:md:pl-10 group-even:md:mr-0">
                                    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm hover:shadow-md transition-all duration-300 relative group-hover:border-indigo-200">
                                        
                                        <div class="flex justify-between items-start mb-4 pb-4 border-b border-slate-50">
                                            <div class="flex items-center gap-3">
                                                <div class="bg-indigo-50 p-2 rounded-lg text-indigo-600">
                                                    <i data-lucide="calendar" class="w-4 h-4"></i>
                                                </div>
                                                <div>
                                                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wide">Date</p>
                                                    <p class="text-sm font-bold text-slate-800"><?= date("d M, Y", strtotime($n['note_date'])) ?></p>
                                                </div>
                                            </div>
                                            <a href="?delete=<?= $n['id'] ?>" onclick="return confirm('Permanently delete this note?')" class="text-slate-300 hover:text-rose-500 hover:bg-rose-50 p-1.5 rounded-lg transition">
                                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                                            </a>
                                        </div>

                                        <h3 class="text-xl font-bold text-slate-900 mb-3 leading-tight"><?= htmlspecialchars($n['title']) ?></h3>
                                        
                                        <div class="note-content text-sm text-slate-600 leading-relaxed mb-5">
                                            <?= $n['description'] // Output raw HTML ?>
                                        </div>
                                        
                                        <?php if($n['file_path']): ?>
                                            <a href="<?= htmlspecialchars($n['file_path']) ?>" download class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200 hover:bg-indigo-50 hover:border-indigo-100 hover:text-indigo-700 transition group/file">
                                                <div class="bg-white p-2 rounded-lg border border-slate-100 group-hover/file:border-indigo-100 shadow-sm text-slate-400 group-hover/file:text-indigo-500">
                                                    <i data-lucide="file-text" class="w-5 h-5"></i>
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p class="text-xs font-bold text-slate-700 group-hover/file:text-indigo-900 truncate">Attached Document</p>
                                                    <p class="text-[10px] text-slate-400 font-medium group-hover/file:text-indigo-400">Click to download</p>
                                                </div>
                                                <i data-lucide="download" class="w-4 h-4 text-slate-300 group-hover/file:text-indigo-400"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php elseif($selected_batch): ?>
                    <div class="flex flex-col items-center justify-center py-24 bg-white rounded-2xl border border-dashed border-slate-300">
                        <div class="bg-indigo-50 p-6 rounded-full mb-4 animate-bounce">
                            <i data-lucide="file-plus" class="w-8 h-8 text-indigo-500"></i>
                        </div>
                        <h3 class="text-lg font-bold text-slate-800">No Notes Yet</h3>
                        <p class="text-slate-500 text-sm mt-1 max-w-xs text-center">Get started by adding the first note for this class using the button above.</p>
                    </div>
                <?php else: ?>
                    <div class="flex flex-col items-center justify-center py-24 bg-white rounded-2xl border border-dashed border-slate-300">
                        <div class="bg-slate-50 p-6 rounded-full mb-4">
                            <i data-lucide="mouse-pointer-click" class="w-8 h-8 text-slate-400"></i>
                        </div>
                        <h3 class="text-lg font-bold text-slate-800">Ready to View?</h3>
                        <p class="text-slate-500 text-sm mt-1">Select a Batch & Course from the dropdown to load notes.</p>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </main>

    <div id="noteModal" class="fixed inset-0 z-[60] hidden" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" onclick="closeModal()"></div>
        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-2xl w-full flex flex-col max-h-[90vh]">
                    
                    <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-white sticky top-0 z-20">
                        <h3 class="text-lg font-bold text-slate-900">Create New Note</h3>
                        <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600 bg-slate-50 hover:bg-slate-100 p-2 rounded-full transition">
                            <i data-lucide="x" class="w-5 h-5"></i>
                        </button>
                    </div>
                    
                    <div class="overflow-y-auto p-6 flex-1">
                        <form method="POST" enctype="multipart/form-data" id="noteForm" class="space-y-6">
                            <input type="hidden" name="add_note" value="1">
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Select Class</label>
                                    <select id="modalSelector" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition" required onchange="updateModalHidden(this)">
                                        <option value="">-- Choose Batch & Course --</option>
                                        <?php 
                                        $assignments->data_seek(0);
                                        while($row = $assignments->fetch_assoc()): 
                                            $val = $row['batch_id'].'|'.$row['course_id'];
                                        ?>
                                        <option value="<?= $val ?>"><?= htmlspecialchars($row['batch_name'] . ' - ' . $row['title']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                    <input type="hidden" name="batch_id" id="m_batch">
                                    <input type="hidden" name="course_id" id="m_course">
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Note Date</label>
                                    <input type="date" name="note_date" value="<?= date('Y-m-d') ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition" required>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Title / Topic</label>
                                <input type="text" name="title" placeholder="e.g. React Hooks Deep Dive" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition placeholder:text-slate-400" required>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Detailed Notes</label>
                                <div class="border border-slate-200 rounded-xl overflow-hidden shadow-sm">
                                    <div id="editor-container" class="bg-white"></div>
                                </div>
                                <input type="hidden" name="description" id="hiddenDesc">
                                <p class="text-[10px] text-slate-400 mt-1.5 font-medium">* You can paste images directly into the editor.</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Attachment (Optional)</label>
                                <label class="flex flex-col items-center justify-center w-full h-24 border-2 border-slate-200 border-dashed rounded-xl cursor-pointer bg-slate-50 hover:bg-slate-100 transition group">
                                    <div class="flex flex-col items-center justify-center pt-5 pb-6">
                                        <i data-lucide="upload-cloud" class="w-6 h-6 mb-2 text-slate-400 group-hover:text-indigo-500 transition-colors"></i>
                                        <p class="text-xs text-slate-500 font-medium group-hover:text-indigo-600 transition-colors">Click to upload PDF, DOCX, or PPT</p>
                                    </div>
                                    <input type="file" name="note_file" class="hidden" />
                                </label>
                            </div>

                            <div class="pt-4 border-t border-slate-100 flex justify-end gap-3 sticky bottom-0 bg-white">
                                <button type="button" onclick="closeModal()" class="px-6 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm font-bold hover:bg-slate-50 transition">Cancel</button>
                                <button type="submit" class="px-6 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-bold hover:bg-indigo-700 shadow-lg shadow-indigo-200 transition transform active:scale-95">Publish Note</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
        <div class="flex justify-around items-center h-16">
            <a href="dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="layout-dashboard" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Home</span>
            </a>
            <a href="my_batches.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="users" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Batches</span>
            </a>
            <a href="attendance.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="check-square" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Mark</span>
            </a>
            <a href="manage_notes.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600 transition">
                <i data-lucide="file-text" class="w-6 h-6 fill-current"></i>
                <span class="text-[10px] font-medium mt-1">Notes</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-slate-600 transition">
                <i data-lucide="user" class="w-6 h-6"></i>
                <span class="text-[10px] font-medium mt-1">Profile</span>
            </a>
        </div>
    </nav>

    <script>
        lucide.createIcons();
        
        // --- 1. Filter Logic ---
        function updateFilters(select) {
            if(!select.value) return;
            const [batch, course] = select.value.split('|');
            document.getElementById('f_batch').value = batch;
            document.getElementById('f_course').value = course;
        }

        // --- 2. Modal Logic ---
        function openModal() {
            const currentBatch = document.getElementById('f_batch').value;
            const currentCourse = document.getElementById('f_course').value;
            
            if(currentBatch && currentCourse) {
                const selector = document.getElementById('modalSelector');
                selector.value = currentBatch + '|' + currentCourse;
                updateModalHidden(selector);
            }
            
            document.getElementById('noteModal').classList.remove('hidden');
        }
        
        function closeModal() {
            document.getElementById('noteModal').classList.add('hidden');
        }
        
        function updateModalHidden(select) {
             const [batch, course] = select.value.split('|');
             document.getElementById('m_batch').value = batch;
             document.getElementById('m_course').value = course;
        }

        // --- 3. Quill Editor Setup ---
        var quill = new Quill('#editor-container', {
            theme: 'snow',
            placeholder: 'Type your notes here... You can paste images directly!',
            modules: {
                toolbar: [
                    [{ 'header': [1, 2, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'color': [] }, { 'background': [] }],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['link', 'image', 'code-block']
                ]
            }
        });

        // Sync Quill HTML to Hidden Input
        document.getElementById('noteForm').onsubmit = function() {
            if(!document.getElementById('m_batch').value) {
                alert("Please select a class context.");
                return false;
            }
            var html = document.querySelector('.ql-editor').innerHTML;
            document.getElementById('hiddenDesc').value = html;
        };
    </script>
</body>
</html>