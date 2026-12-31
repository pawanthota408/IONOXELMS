<?php
/* =============================
   CONFIG & ERROR HANDLING
============================= */
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once "config.php";

/* =============================
   PHPMailer Includes
============================= */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../../phpmailer/src/PHPMailer.php';
require '../../phpmailer/src/SMTP.php';
require '../../phpmailer/src/Exception.php';

/* =============================
   AUTH CHECK
============================= */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    header("Location: ../login.php");
    exit;
}

/* =============================
   FETCH BATCHES AND COURSES
============================= */
$batches = $conn->query("SELECT id, batch_name FROM batches ORDER BY start_date DESC");
$batch_options = $batches ? $batches->fetch_all(MYSQLI_ASSOC) : [];

$courses = $conn->query("SELECT id, title FROM courses ORDER BY title ASC");
$course_options = $courses ? $courses->fetch_all(MYSQLI_ASSOC) : [];

/* =============================
   AJAX HANDLER
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    ob_clean();
    header('Content-Type: application/json');

    $action = $_POST['action'];

    /* --- ADD STUDENT --- */
    if ($action === 'add') {
        $student_id = trim($_POST['student_id']);
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $batch_id = !empty($_POST['batch_id']) ? intval($_POST['batch_id']) : null;
        $course_ids = $_POST['course_ids'] ?? [];

        if (empty($student_id) || empty($name) || empty($email) || empty($password)) {
            echo json_encode(['status'=>'error','message'=>'All fields are required']);
            exit;
        }

        $conn->begin_transaction();
        try {
            $check = $conn->prepare("SELECT id FROM students WHERE email=? OR student_id=?");
            $check->bind_param("ss", $email, $student_id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) throw new Exception("Student ID or Email already exists");

            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO students (student_id, name, email, password, batch_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("ssssi", $student_id, $name, $email, $hashed, $batch_id);
            $stmt->execute();
            $new_student_id = $conn->insert_id;

            if (!empty($course_ids)) {
                $enroll = $conn->prepare("INSERT INTO enrollments (student_id, course_id, batch_id) VALUES (?, ?, ?)");
                foreach ($course_ids as $cid) {
                    $enroll->bind_param("iii", $new_student_id, $cid, $batch_id);
                    $enroll->execute();
                }
            }

            $conn->commit();

            // SEND EMAIL
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'ionoxtech@gmail.com'; 
                $mail->Password = 'abfrweqbwsmjjwru'; // Use App Password
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = 587;

                $mail->setFrom('ionoxtech@gmail.com', 'IONOXE LMS');
                $mail->addAddress($email, $name);
                $mail->isHTML(true);
                $mail->Subject = '🎓 Welcome to IONOXE LMS – Your Account is Ready!';

$mail->Body = "
<div style='font-family: Arial, sans-serif; line-height:1.6; color:#333;'>

<h2 style='color:#4F46E5;'>Welcome to IONOXE TECH SOLUTIONS LMS</h2>

<p>Hello <strong>$name</strong>,</p>

<p>We are excited to welcome you to <strong>IONOXE TECH SOLUTIONS</strong>! Your student account has been successfully created, and you are now ready to begin your learning journey with us.</p>

<hr>

<h3 style='color:#111;'>🔐 Your Login Credentials</h3>

<p>
<b>Student ID:</b> $student_id <br>
<b>Email:</b> $email <br>
<b>Password:</b> $password
</p>

<p style='color:red; font-size:13px;'>
⚠️ For security reasons, please change your password after your first login.
</p>

<hr>

<h3>🚀 What You Can Do Now</h3>
<ul>
<li>Access your enrolled courses</li>
<li>Attend live training sessions</li>
<li>Track your learning progress</li>
<li>Download certificates after completion</li>
<li>Interact with trainers & support team</li>
</ul>

<hr>

<h3>🔗 Login to Your LMS</h3>

<p>
<a href='https://ionox.in/lms/' 
style='background:#4F46E5; color:#fff; padding:10px 20px; text-decoration:none; border-radius:6px;'>
Login to LMS
</a>
</p>

<hr>

<h3>📞 Need Help?</h3>

<p>
If you face any issues accessing your account or courses, feel free to contact our support team.
</p>

<p>
📧 Email: support@ionox.in <br>
📱 WhatsApp: +91-XXXXXXXXXX
</p>

<hr>

<p>
We wish you all the best in your learning journey 🚀<br><br>

<strong>Regards,</strong><br>
IONOXE TECH SOLUTIONS PVT LTD<br>
</p>

</div>
";
                $mail->send();
            } catch (Exception $e) {}

            echo json_encode(['status'=>'success']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
        }
        exit;
    }

    /* --- UPDATE STUDENT --- */
    if ($action === 'update') {
        $id = intval($_POST['id']);
        $student_id = trim($_POST['student_id']);
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $password = $_POST['password'] ?? '';
        $batch_id = !empty($_POST['batch_id']) ? intval($_POST['batch_id']) : null;
        $course_ids = $_POST['course_ids'] ?? [];

        $conn->begin_transaction();
        try {
            if ($password !== '') {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE students SET student_id=?, name=?, email=?, password=?, batch_id=? WHERE id=?");
                $stmt->bind_param("ssssii", $student_id, $name, $email, $hashed, $batch_id, $id);
            } else {
                $stmt = $conn->prepare("UPDATE students SET student_id=?, name=?, email=?, batch_id=? WHERE id=?");
                $stmt->bind_param("sssii", $student_id, $name, $email, $batch_id, $id);
            }
            $stmt->execute();

            $conn->query("DELETE FROM enrollments WHERE student_id=$id");
            if (!empty($course_ids)) {
                $enroll = $conn->prepare("INSERT INTO enrollments (student_id, course_id, batch_id) VALUES (?, ?, ?)");
                foreach ($course_ids as $cid) {
                    $enroll->bind_param("iii", $id, $cid, $batch_id);
                    $enroll->execute();
                }
            }
            $conn->commit();
            echo json_encode(['status'=>'success']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
        }
        exit;
    }

    /* --- DELETE STUDENT --- */
    if ($action === 'delete') {
        $id = intval($_POST['id']);
        $conn->query("DELETE FROM enrollments WHERE student_id=$id");
        $conn->query("DELETE FROM students WHERE id=$id");
        echo json_encode(['status'=>'success']);
        exit;
    }
}

/* --- FETCH STUDENTS --- */
$students_res = $conn->query("
    SELECT s.*, b.batch_name, 
    (SELECT GROUP_CONCAT(course_id) FROM enrollments WHERE student_id=s.id) AS enrolled_courses 
    FROM students s 
    LEFT JOIN batches b ON s.batch_id=b.id 
    ORDER BY s.created_at DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manage Students | Ionoxe LMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; -webkit-tap-highlight-color: transparent; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        @media (max-width: 768px) { .main-content { padding-bottom: 80px; } }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 shrink-0">
        <div class="h-16 flex items-center px-6 border-b border-slate-800">
            <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded mr-3" alt="Logo">
            <span class="text-lg font-bold text-white uppercase tracking-tight">Admin Panel</span>
        </div>
        <nav class="flex-1 p-4 space-y-1 overflow-y-auto no-scrollbar">
            <p class="px-3 text-[10px] font-black uppercase text-slate-500 tracking-widest mb-2">Main Menu</p>
            <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition"><i data-lucide="layout-dashboard" class="w-5 h-5"></i> Dashboard</a>
            <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-lg"><i data-lucide="users" class="w-5 h-5"></i> Students</a>
            <a href="batches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition"><i data-lucide="layers" class="w-5 h-5"></i> Batches</a>
            <a href="courses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 transition"><i data-lucide="book-open" class="w-5 h-5"></i> Courses</a>
        </nav>
        <div class="p-4 border-t border-slate-800">
            <a href="logout.php" class="flex items-center gap-3 p-2 text-red-400 hover:bg-red-500/10 rounded-lg transition"><i data-lucide="log-out" class="w-5 h-5"></i> Sign Out</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden main-content">
        <header class="bg-white border-b border-slate-200 h-16 flex items-center justify-between px-4 md:px-8 shrink-0 z-30 shadow-sm">
            <div class="flex items-center gap-2">
                <div class="md:hidden p-1.5 bg-slate-900 rounded-lg mr-1"><img src="https://ionox.ct.ws/red-logo.png" class="w-6 h-6"></div>
                <h1 class="text-lg md:text-xl font-bold text-slate-800">Students</h1>
            </div>
            <button onclick="openAdd()" class="bg-indigo-600 hover:bg-indigo-700 text-white p-2 md:px-4 md:py-2 rounded-lg text-sm font-bold transition shadow-md flex items-center gap-2">
                <i data-lucide="plus" class="w-5 h-5"></i> <span class="hidden md:inline">Add Student</span>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 no-scrollbar">
            <div class="flex flex-col md:flex-row gap-3 mb-6">
                <div class="relative flex-1">
                    <i data-lucide="search" class="absolute left-3 top-2.5 w-5 h-5 text-slate-400"></i>
                    <input type="text" id="searchInput" placeholder="Search students..." class="w-full pl-10 pr-4 py-2.5 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none shadow-sm transition">
                </div>
                <select id="batchFilter" class="bg-white px-4 py-2.5 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-indigo-500 shadow-sm text-sm">
                    <option value="">All Batches</option>
                    <?php foreach($batch_options as $b): ?>
                        <option value="<?= htmlspecialchars($b['batch_name']) ?>"><?= htmlspecialchars($b['batch_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="md:hidden space-y-4">
                <?php while ($s = $students_res->fetch_assoc()): 
                    $json = htmlspecialchars(json_encode($s), ENT_QUOTES); ?>
                    <div class="student-item bg-white p-4 rounded-2xl border border-slate-200 shadow-sm"
                         data-search="<?= strtolower($s['name'].' '.$s['email'].' '.$s['student_id']) ?>"
                         data-batch="<?= htmlspecialchars($s['batch_name'] ?? '') ?>">
                        <div class="flex justify-between items-start mb-3">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-indigo-50 flex items-center justify-center font-bold text-indigo-600 border border-indigo-100"><?= strtoupper(substr($s['name'], 0, 1)) ?></div>
                                <div>
                                    <p class="font-bold text-slate-800 leading-tight"><?= htmlspecialchars($s['name']) ?></p>
                                    <p class="text-[11px] font-mono text-indigo-500"><?= htmlspecialchars($s['student_id']) ?></p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase border <?= $s['batch_name'] ? 'bg-blue-50 text-blue-600 border-blue-200' : 'bg-slate-50 text-slate-400 border-slate-200' ?>">
                                <?= $s['batch_name'] ?? 'No Batch' ?>
                            </span>
                        </div>
                        <div class="flex gap-2">
                            <button onclick="openEdit(<?= $json ?>)" class="flex-1 py-2 bg-slate-100 text-slate-700 rounded-lg text-xs font-bold active:bg-slate-200 transition">Edit</button>
                            <button onclick="deleteStudent(<?= $s['id'] ?>)" class="flex-1 py-2 bg-red-50 text-red-600 rounded-lg text-xs font-bold active:bg-red-100 transition">Delete</button>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

            <div class="hidden md:block bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase font-black text-slate-400 tracking-widest">
                        <tr>
                            <th class="px-6 py-4">Student</th>
                            <th class="px-6 py-4">ID / Email</th>
                            <th class="px-6 py-4">Batch</th>
                            <th class="px-6 py-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php $students_res->data_seek(0); while ($s = $students_res->fetch_assoc()): 
                            $json = htmlspecialchars(json_encode($s), ENT_QUOTES); ?>
                            <tr class="student-item hover:bg-slate-50/50 transition" 
                                data-search="<?= strtolower($s['name'].' '.$s['email'].' '.$s['student_id']) ?>"
                                data-batch="<?= htmlspecialchars($s['batch_name'] ?? '') ?>">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-indigo-100 flex items-center justify-center font-bold text-indigo-700"><?= strtoupper(substr($s['name'], 0, 1)) ?></div>
                                        <p class="font-bold text-slate-800"><?= htmlspecialchars($s['name']) ?></p>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm font-mono text-indigo-600"><?= htmlspecialchars($s['student_id']) ?></div>
                                    <div class="text-[10px] text-slate-400"><?= htmlspecialchars($s['email']) ?></div>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold <?= $s['batch_name'] ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-400' ?>">
                                        <?= $s['batch_name'] ?? 'Unassigned' ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex justify-end gap-2">
                                        <button onclick="openEdit(<?= $json ?>)" class="p-2 text-slate-400 hover:text-indigo-600"><i data-lucide="edit-3" class="w-4 h-4"></i></button>
                                        <button onclick="deleteStudent(<?= $s['id'] ?>)" class="p-2 text-slate-400 hover:text-red-600"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 h-16 flex items-center justify-around px-2 z-[40]">
            <a href="admin_dashboard.php" class="flex flex-col items-center gap-1 text-slate-400"><i data-lucide="layout-dashboard" class="w-5 h-5"></i><span class="text-[10px] font-bold">Home</span></a>
            <a href="students.php" class="flex flex-col items-center gap-1 text-indigo-600"><i data-lucide="users" class="w-5 h-5"></i><span class="text-[10px] font-bold">Students</span></a>
            <a href="batches.php" class="flex flex-col items-center gap-1 text-slate-400"><i data-lucide="layers" class="w-5 h-5"></i><span class="text-[10px] font-bold">Batches</span></a>
            <a href="logout.php" class="flex flex-col items-center gap-1 text-red-400"><i data-lucide="log-out" class="w-5 h-5"></i><span class="text-[10px] font-bold">Exit</span></a>
        </nav>
    </main>

    <div id="modal" class="fixed inset-0 z-[100] hidden bg-slate-900/60 backdrop-blur-sm flex items-end md:items-center justify-center">
        <div class="bg-white rounded-t-3xl md:rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b flex justify-between items-center bg-slate-50">
                <h3 id="modalTitle" class="font-bold text-slate-800 text-lg">Add Student</h3>
                <button onclick="closeModal()" class="p-2 hover:bg-slate-200 rounded-full"><i data-lucide="x" class="w-6 h-6 text-slate-400"></i></button>
            </div>
            
            <form id="form" class="p-6 space-y-4 overflow-y-auto no-scrollbar pb-10">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="id">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-1">
                        <label class="text-[11px] font-bold text-slate-500 uppercase">Student ID</label>
                        <input type="text" name="student_id" id="student_id" required class="w-full px-4 py-2.5 border border-slate-200 rounded-xl outline-none bg-slate-50 focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] font-bold text-slate-500 uppercase">Full Name</label>
                        <input type="text" name="name" id="name" required class="w-full px-4 py-2.5 border border-slate-200 rounded-xl outline-none bg-slate-50 focus:ring-2 focus:ring-indigo-500">
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Email Address</label>
                    <input type="email" name="email" id="email" required class="w-full px-4 py-2.5 border border-slate-200 rounded-xl outline-none bg-slate-50 focus:ring-2 focus:ring-indigo-500">
                </div>

                <div class="space-y-1">
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Password <span id="passHint" class="text-[10px] text-slate-400 font-normal"></span></label>
                    <input type="password" name="password" id="password" class="w-full px-4 py-2.5 border border-slate-200 rounded-xl outline-none bg-slate-50 focus:ring-2 focus:ring-indigo-500">
                </div>

                <div class="space-y-1">
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Assign Batch</label>
                    <select name="batch_id" id="batch_id" class="w-full px-4 py-2.5 border border-slate-200 rounded-xl outline-none bg-slate-50 focus:ring-2 focus:ring-indigo-500">
                        <option value="">No Batch Assigned</option>
                        <?php foreach($batch_options as $b): ?>
                            <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="space-y-2">
                    <label class="text-[11px] font-bold text-slate-500 uppercase">Assign Courses</label>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 p-3 bg-slate-50 border border-slate-200 rounded-2xl max-h-40 overflow-y-auto">
                        <?php foreach($course_options as $c): ?>
                            <label class="flex items-center gap-3 p-2 hover:bg-white rounded-xl cursor-pointer transition">
                                <input type="checkbox" name="course_ids[]" value="<?= $c['id'] ?>" class="course-checkbox w-4 h-4 rounded text-indigo-600">
                                <span class="text-sm font-medium text-slate-700"><?= htmlspecialchars($c['title']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="w-full py-3 bg-indigo-600 text-white rounded-xl font-bold shadow-lg hover:bg-indigo-700 transition active:scale-95">Save Student</button>
            </form>
        </div>
    </div>

    <script>
        lucide.createIcons();
        const modal = document.getElementById('modal');
        const form = document.getElementById('form');
        const passwordInput = document.getElementById('password');

        function openAdd() {
            form.reset();
            document.querySelectorAll('.course-checkbox').forEach(cb => cb.checked = false);
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'New Student';
            passwordInput.required = true;
            document.getElementById('passHint').innerText = "";
            modal.classList.remove('hidden');
        }

        function openEdit(data) {
            openAdd();
            document.getElementById('action').value = 'update';
            document.getElementById('modalTitle').innerText = 'Update Student';
            document.getElementById('id').value = data.id;
            document.getElementById('student_id').value = data.student_id;
            document.getElementById('name').value = data.name;
            document.getElementById('email').value = data.email;
            document.getElementById('batch_id').value = data.batch_id || "";
            passwordInput.required = false;
            document.getElementById('passHint').innerText = "(Leave blank to keep current)";

            if (data.enrolled_courses) {
                data.enrolled_courses.split(',').forEach(id => {
                    let cb = document.querySelector(`.course-checkbox[value="${id}"]`);
                    if (cb) cb.checked = true;
                });
            }
        }

        function closeModal() { modal.classList.add('hidden'); }

        form.onsubmit = async (e) => {
            e.preventDefault();
            const btn = form.querySelector('button[type="submit"]');
            btn.disabled = true; btn.innerText = "Processing...";
            
            const res = await fetch('', { method: 'POST', body: new FormData(form) });
            const data = await res.json();
            if (data.status === 'success') location.reload();
            else { alert(data.message); btn.disabled = false; btn.innerText = "Save Student"; }
        };

        function deleteStudent(id) {
            if (!confirm('Delete this student?')) return;
            const fd = new FormData(); fd.append('action', 'delete'); fd.append('id', id);
            fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(d => d.status === 'success' ? location.reload() : alert("Error"));
        }

        // Filtering
        function filter() {
            const search = document.getElementById('searchInput').value.toLowerCase();
            const batch = document.getElementById('batchFilter').value;
            document.querySelectorAll('.student-item').forEach(item => {
                const sMatch = item.getAttribute('data-search').includes(search);
                const bMatch = !batch || item.getAttribute('data-batch') === batch;
                item.style.display = (sMatch && bMatch) ? '' : 'none';
            });
        }
        document.getElementById('searchInput').oninput = filter;
        document.getElementById('batchFilter').onchange = filter;
    </script>
</body>
</html>