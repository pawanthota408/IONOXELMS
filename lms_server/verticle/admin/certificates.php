<?php
// --- ENABLE ERROR REPORTING ---
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";

/* Auth check */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    header("Location: login.php");
    exit;
}

/* =============================
   PHPMailer Includes
============================= */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../phpmailer/src/PHPMailer.php';
require '../phpmailer/src/SMTP.php';
require '../phpmailer/src/Exception.php';

/* =============================
   API: Fetch Student Courses
============================= */
if (isset($_GET['get_student_courses'])) {
    header('Content-Type: application/json');
    $s_id = intval($_GET['get_student_courses']);
    $stmt = $conn->prepare("
        SELECT c.id, c.title 
        FROM courses c 
        JOIN enrollments e ON c.id = e.course_id 
        WHERE e.student_id = ?
    ");
    $stmt->bind_param("i", $s_id);
    $stmt->execute();
    echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    exit;
}

/* =============================
   AJAX Handler (Add / Update / Delete)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    $action = $_POST['action'];

    try {

        /* =============================
           ADD CERTIFICATE (Send Mail)
        ============================== */
        if ($action === 'add') {

            $certificate_id   = strtoupper(trim($_POST['certificate_id']));
            $certificate_name = trim($_POST['certificate_name']);
            $student_id       = intval($_POST['student_id']);
            $course_id        = intval($_POST['course_id']);
            $status           = 'issued'; // always issued

            // validate enrollment
            $enroll_stmt = $conn->prepare("SELECT id FROM enrollments WHERE student_id=? AND course_id=? LIMIT 1");
            $enroll_stmt->bind_param("ii", $student_id, $course_id);
            $enroll_stmt->execute();
            $enroll_row = $enroll_stmt->get_result()->fetch_assoc();
            $enrollment_id = $enroll_row ? intval($enroll_row['id']) : 0;

            if ($enrollment_id === 0) {
                echo json_encode(['status'=>'error','message'=>'Student is not enrolled in this course.']);
                exit;
            }

            /* =============================
               FILE UPLOAD + URL LOGIC
            ============================== */
            $uploadFolder = "../uploads/certificates/";
            $publicBase   = "https://ionox.in/lms/uploads/certificates/";

            if (!is_dir($uploadFolder)) {
                mkdir($uploadFolder, 0777, true);
            }

            $image_url = "";

            // Admin uploaded a file?
            if (!empty($_FILES['certificate_file']['name'])) {
                $file = $_FILES['certificate_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if (!in_array($ext, ['pdf','jpg','jpeg','png'])) {
                    echo json_encode(['status'=>'error','message'=>'Invalid file format. Only PDF/JPG/PNG allowed']);
                    exit;
                }

                $newFileName = $student_id . "_" . $certificate_id . "." . $ext;
                $savePath = $uploadFolder . $newFileName;

                if (!move_uploaded_file($file['tmp_name'], $savePath)) {
                    echo json_encode(['status'=>'error','message'=>'Failed to upload certificate file']);
                    exit;
                }

                $image_url = $publicBase . $newFileName;
            }
            else {
                // Admin provided custom URL
                $providedUrl = trim($_POST['certificate_link'] ?? '');
                if ($providedUrl !== "") {
                    $image_url = $providedUrl;
                } else {
                    echo json_encode(['status'=>'error','message'=>'Upload file or provide certificate URL']);
                    exit;
                }
            }

            $stmt = $conn->prepare("
                INSERT INTO certificates (certificate_id, certificate_name, student_id, course_id, enrollment_id, image_url, issued_at, status) 
                VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)
            ");
            $stmt->bind_param("ssiiiss", $certificate_id, $certificate_name, $student_id, $course_id, $enrollment_id, $image_url, $status);

            if ($stmt->execute()) {

                /* FETCH STUDENT + COURSE LABELS */
                $stu    = $conn->query("SELECT name, email FROM students WHERE id=$student_id")->fetch_assoc();
                $course = $conn->query("SELECT title FROM courses WHERE id=$course_id")->fetch_assoc();

                $student_name  = $stu['name'];
                $student_email = $stu['email'];
                $course_name   = $course['title'];

                /* SEND EMAIL */
                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'ionoxtech@gmail.com';
                    $mail->Password   = 'abfrweqbwsmjjwru'; // App Password
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom('ionoxtech@gmail.com', 'IONOXE LMS');
                    $mail->addAddress($student_email, $student_name);

                    $mail->isHTML(true);
                    $mail->Subject = "Certificate Issued - $course_name";

                    $mail->Body = "
                        <h3>Hello $student_name 👋</h3>
                        <p>Congratulations! Your certificate has been issued.</p>
                        <p><strong>Certificate:</strong> $certificate_name<br>
                        <strong>Course:</strong> $course_name<br>
                        <strong>ID:</strong> $certificate_id<br>
                        <strong>Status:</strong> Issued</p>
                        <p><a href='$image_url' style='color:#1d4ed8;font-weight:bold;'>View Certificate</a></p>
                        <br><p>Best Regards,<br>IONOXE TECH TEAM</p>
                    ";

                    $mail->send();
                } catch (Exception $e) {}

                echo json_encode(['status'=>'success']);
                exit;
            }

            echo json_encode(['status'=>'error','message'=>$conn->error]);
            exit;
        }

        /* =============================
           UPDATE CERTIFICATE (No Mail Again)
        ============================== */
        if ($action === 'update') {
            // You can request update version once ready
            echo json_encode(['status'=>'todo_update_version']);
            exit;
        }

        /* =============================
           DELETE CERTIFICATE (Remove File Too)
        ============================== */
        if ($action === 'delete') {
            $id = intval($_POST['id']);

            $row = $conn->query("SELECT image_url FROM certificates WHERE id=$id")->fetch_assoc();

            // Delete file if local
            if ($row && strpos($row['image_url'], $publicBase) !== false) {
                $localFile = str_replace($publicBase, $uploadFolder, $row['image_url']);
                if (file_exists($localFile)) unlink($localFile);
            }

            $stmt = $conn->prepare("DELETE FROM certificates WHERE id=?");
            $stmt->bind_param("i", $id);

            echo json_encode($stmt->execute() ? ['status'=>'success'] : ['status'=>'error']);
            exit;
        }

    } catch (Exception $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
        exit;
    }
}

/* =============================
   FETCH PAGE DATA
============================= */
$students = $conn->query("SELECT id, name, student_id FROM students ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

$certificates = $conn->query("
    SELECT cert.*, s.name as student_name, s.student_id as s_ref, c.title as course_title 
    FROM certificates cert
    LEFT JOIN students s ON cert.student_id = s.id
    LEFT JOIN courses c ON cert.course_id = c.id
    ORDER BY cert.issued_at DESC
")->fetch_all(MYSQLI_ASSOC);

function esc($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
?>



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manage Certificates | Admin Panel</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f1f3f6; -webkit-tap-highlight-color: transparent; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
        .cert-card:hover { transform: translateY(-2px); transition: all 0.2s ease; }
    </style>
</head>
<body class="text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
        <div class="h-16 flex items-center px-6 border-b border-slate-800 bg-slate-900">
            <div class="flex items-center gap-3">
                <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
                <span class="text-lg font-semibold tracking-tight text-white uppercase">Admin Panel</span>
            </div>
        </div>
        <nav class="flex-1 overflow-y-auto no-scrollbar py-4 px-3 space-y-1">
            <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition text-sm"><i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard</a>
            <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition text-sm"><i data-lucide="users" class="w-5 h-5"></i> Students</a>
            <a href="certificates.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm text-sm"><i data-lucide="award" class="w-5 h-5"></i> Certificates</a>
            <a href="logout.php" class="flex items-center gap-3 p-2 text-red-400 mt-auto"><i data-lucide="log-out" class="w-5 h-5"></i> Sign Out</a>
        </nav>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden bg-[#f1f3f6]">
        
        <header class="bg-white border-b border-slate-200 h-16 flex items-center justify-between px-6 shadow-sm z-40">
            <h1 class="text-xl font-bold text-slate-800">Manage Certificates</h1>
            <button onclick="openAdd()" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition shadow-md">
                <i data-lucide="plus" class="w-4 h-4"></i> <span>Issue Cert</span>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 pb-32 no-scrollbar">
            <div class="max-w-6xl mx-auto space-y-6">

                <div class="relative max-w-md">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">
                        <i data-lucide="search" class="w-5 h-5"></i>
                    </span>
                    <input type="text" id="certSearchInput" onkeyup="filterCards()" 
                           placeholder="Search by student, course, or serial..." 
                           class="block w-full pl-10 pr-3 py-3 border border-slate-200 rounded-2xl bg-white text-sm focus:ring-2 focus:ring-indigo-500 outline-none shadow-sm">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6" id="certGrid">
                    <?php foreach($certificates as $cert): $json = htmlspecialchars(json_encode($cert), ENT_QUOTES); ?>
                        <div class="cert-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col group">
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="mb-4 flex justify-between items-start">
                                    <div>
                                        <p class="text-[10px] font-mono text-indigo-500 font-bold mb-1 uppercase tracking-wider">#<?= esc($cert['certificate_id']) ?></p>
                                        <h3 class="font-bold text-slate-800 leading-tight mb-1"><?= esc($cert['certificate_name'] ?: 'Completion Certificate') ?></h3>
                                        <p class="text-xs text-slate-500 italic"><?= esc($cert['course_title']) ?></p>
                                    </div>
                                    <span class="px-2 py-1 rounded bg-emerald-50 text-emerald-600 text-[9px] font-black uppercase tracking-tighter border border-emerald-100">Issued</span>
                                </div>
                                
                                <div class="flex items-center gap-3 p-3 bg-slate-50 rounded-xl mb-4 border border-slate-100">
                                    <div class="w-10 h-10 bg-indigo-100 rounded-full flex items-center justify-center text-indigo-600 text-xs font-bold border border-indigo-200">
                                        <?= strtoupper(substr($cert['student_name'], 0, 1)) ?>
                                    </div>
                                    <div class="overflow-hidden">
                                        <p class="text-xs font-bold text-slate-700 truncate"><?= esc($cert['student_name']) ?></p>
                                        <p class="text-[9px] text-slate-400 font-mono tracking-tighter">LMS ID: #<?= esc($cert['s_ref']) ?></p>
                                    </div>
                                </div>

                                <div class="mt-auto pt-4 border-t border-slate-100 flex items-center justify-between">
                                    <button onclick="openEdit(<?= $json ?>)" class="text-xs font-bold text-slate-500 hover:text-indigo-600 flex items-center gap-1.5 transition">
                                        <i data-lucide="edit-3" class="w-4 h-4"></i> Edit
                                    </button>
                                    <button onclick="deleteCert(<?= $cert['id'] ?>)" class="text-xs font-bold text-red-400 hover:text-red-700 flex items-center gap-1.5 transition">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

            </div>
        </div>
    </main>

    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50 flex justify-around items-center h-16 shadow-lg">
        <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400"><i data-lucide="layout-dashboard" class="w-6 h-6"></i><span class="text-[9px] font-bold uppercase mt-1">Home</span></a>
        <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400"><i data-lucide="users" class="w-6 h-6"></i><span class="text-[9px] font-bold uppercase mt-1">Users</span></a>
        <a href="certificates.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600"><i data-lucide="award" class="w-6 h-6"></i><span class="text-[9px] font-bold uppercase mt-1">Certs</span></a>
        <a href="logout.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400"><i data-lucide="log-out" class="w-6 h-6"></i><span class="text-[9px] font-bold uppercase mt-1">Exit</span></a>
    </nav>

    <div id="modal" class="fixed inset-0 z-[100] hidden bg-slate-900/60 backdrop-blur-sm flex items-end md:items-center justify-center transition-all">
        <div class="bg-white rounded-t-3xl md:rounded-2xl shadow-2xl w-full max-w-lg flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b flex justify-between items-center bg-slate-50">
                <h3 id="modalTitle" class="font-bold text-slate-800">Issue Certificate</h3>
                <button type="button" onclick="closeModal()" class="p-2 hover:bg-slate-200 rounded-full transition"><i data-lucide="x" class="w-6 h-6 text-slate-400"></i></button>
            </div>
            <form id="certForm" class="p-6 space-y-4 overflow-y-auto no-scrollbar pb-10" enctype="multipart/form-data">
    <input type="hidden" name="action" id="action" value="add">
    <input type="hidden" name="id" id="id">
    
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Serial ID</label>
            <input type="text" name="certificate_id" id="certificate_id" required class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
        </div>
        <div>
            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Cert Name</label>
            <input type="text" name="certificate_name" id="certificate_name" required class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
        </div>
    </div>

    <div class="relative" id="student_search_container">
        <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Select Student</label>
        <input type="hidden" name="student_id" id="student_id_hidden" required>
        <div class="relative mt-1">
            <input type="text" id="studentSearchDisplay" placeholder="Type to search..." autocomplete="off" class="w-full p-3 border border-slate-200 rounded-xl bg-slate-50 text-sm outline-none focus:ring-2 focus:ring-indigo-500" onclick="toggleStudentList(true)" onkeyup="filterStudentDropdown()">
            <i data-lucide="chevron-down" class="absolute right-3 top-3.5 w-4 h-4 text-slate-400"></i>
        </div>
        <div id="studentDropdownList" class="absolute z-[120] w-full mt-1 bg-white border border-slate-200 rounded-xl shadow-2xl max-h-48 overflow-y-auto hidden no-scrollbar">
            <?php foreach($students as $s): ?>
                <div class="student-opt px-4 py-3 hover:bg-indigo-50 cursor-pointer border-b border-slate-50 last:border-0" data-id="<?= $s['id'] ?>" data-name="<?= esc($s['name']) ?>" data-ref="<?= esc($s['student_id']) ?>" onclick="selectStudent('<?= $s['id'] ?>', '<?= esc($s['name']) ?> (#<?= esc($s['student_id']) ?>)')">
                    <p class="text-sm font-bold text-slate-700 leading-tight"><?= esc($s['name']) ?></p>
                    <p class="text-[10px] text-slate-400 font-mono">ID: <?= esc($s['student_id']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div>
        <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Registered Course</label>
        <select name="course_id" id="course_id" required class="w-full p-3 border border-slate-200 rounded-xl bg-slate-50 text-sm outline-none">
            <option value="">Select Student First</option>
        </select>
    </div>

    <div class="pt-2">
        <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Certificate File (PDF/IMG)</label>
        <input type="file" name="certificate_file" id="certificate_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50 text-sm">
    </div>

    <div>
        <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">OR Certificate URL</label>
        <input type="text" name="certificate_link" id="certificate_link" placeholder="https://example.com/certificate.pdf" class="w-full p-2.5 border border-slate-200 rounded-xl bg-slate-50 text-sm">
        <p class="text-[10px] text-slate-400 mt-1">Upload file OR paste URL (one required)</p>
    </div>

    <button type="submit" id="submitBtn" class="w-full py-4 bg-indigo-600 text-white rounded-xl font-bold shadow-lg hover:bg-indigo-700 transition-all active:scale-95">Save Certificate</button>
</form>

        </div>
    </div>

    <script>
        lucide.createIcons();
        const modal = document.getElementById('modal');
        const certForm = document.getElementById('certForm');
        const courseSelect = document.getElementById('course_id');
        const studentList = document.getElementById('studentDropdownList');
        const studentHiddenInput = document.getElementById('student_id_hidden');
        const studentSearchDisplay = document.getElementById('studentSearchDisplay');

        // Filter cards in main view
        function filterCards() {
            const filter = document.getElementById('certSearchInput').value.toLowerCase();
            document.querySelectorAll('.cert-card').forEach(card => {
                const text = card.innerText.toLowerCase();
                card.style.display = text.includes(filter) ? "" : "none";
            });
        }

        // Searchable Student Dropdown Logic
        function toggleStudentList(show) { show ? studentList.classList.remove('hidden') : setTimeout(() => studentList.classList.add('hidden'), 200); }
        function filterStudentDropdown() {
            const filter = studentSearchDisplay.value.toLowerCase();
            document.querySelectorAll('.student-opt').forEach(opt => {
                const name = opt.getAttribute('data-name').toLowerCase();
                const ref = opt.getAttribute('data-ref').toLowerCase();
                opt.style.display = (name.includes(filter) || ref.includes(filter)) ? "" : "none";
            });
        }
        function selectStudent(id, displayText) {
            studentHiddenInput.value = id;
            studentSearchDisplay.value = displayText;
            studentList.classList.add('hidden');
            fetchStudentCourses(id);
        }

        async function fetchStudentCourses(studentId, selectedCourseId = null) {
            if (!studentId) return;
            courseSelect.innerHTML = '<option>Loading...</option>';
            try {
                const res = await fetch(`?get_student_courses=${studentId}`);
                const data = await res.json();
                courseSelect.innerHTML = '<option value="">Choose Course</option>';
                data.forEach(c => {
                    const opt = document.createElement('option');
                    opt.value = c.id; opt.textContent = c.title;
                    if (selectedCourseId && c.id == selectedCourseId) opt.selected = true;
                    courseSelect.appendChild(opt);
                });
            } catch (e) { console.error(e); }
        }

        function openAdd() {
            certForm.reset();
            document.getElementById('action').value = 'add';
            document.getElementById('id').value = '';
            studentHiddenInput.value = '';
            studentSearchDisplay.value = '';
            courseSelect.innerHTML = '<option value="">Select Student First</option>';
            modal.classList.remove('hidden');
        }

        function openEdit(data) {
    openAdd();
    document.getElementById('action').value = 'update';
    document.getElementById('id').value = data.id;
    document.getElementById('modalTitle').innerText = 'Edit Certificate';
    document.getElementById('certificate_id').value = data.certificate_id;
    document.getElementById('certificate_name').value = data.certificate_name;
    studentHiddenInput.value = data.student_id;
    studentSearchDisplay.value = data.student_name + ' (#' + data.s_ref + ')';
    document.getElementById('certificate_link').value = data.image_url ?? '';
    fetchStudentCourses(data.student_id, data.course_id);
}


        certForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('submitBtn');
            btn.disabled = true; btn.textContent = 'Saving...';
            const res = await fetch('', { method: 'POST', body: new FormData(certForm) });
            const result = await res.json();
            if (result.status === 'success') location.reload();
            else { alert(result.message); btn.disabled = false; btn.textContent = 'Save Certificate'; }
        });

        function deleteCert(id) {
            if (!confirm('Permanently delete?')) return;
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('id', id);
            fetch('', { method: 'POST', body: fd }).then(res => res.json()).then(res => res.status === 'success' ? location.reload() : alert("Delete failed"));
        }
        
        window.addEventListener('click', (e) => {
            if (!document.getElementById('student_search_container').contains(e.target)) studentList.classList.add('hidden');
        });
    </script>
</body>
</html>