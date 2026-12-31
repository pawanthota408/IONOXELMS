<?php
session_start();
require_once "config.php";

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'DIRECTOR') {
    header("Location: ../login.php");
    exit;
}

function seoSlug($string) {
    $string = strtolower(trim($string));
    $string = preg_replace('/[^a-z0-9\s-]/', '', $string);
    $string = preg_replace('/\s+/', '-', $string);
    return trim($string, '-');
}

/* ===== ADD COURSE ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_course'])) {
    $slug=$title=$description=$full_description=$duration=$mode=$eligibility=$certification=$curriculum=$outcomes=$careers=$thumbnail=$brochure_link='';
    $total_lessons=0; $status='inactive';

    $slug             = seoSlug($_POST['slug'] ?: $_POST['title']);
    $title            = trim($_POST['title']);
    $description      = trim($_POST['description']);
    $full_description = trim($_POST['full_description']);
    $duration         = trim($_POST['duration']);
    $mode             = trim($_POST['mode']);
    $eligibility      = trim($_POST['eligibility']);
    $certification    = trim($_POST['certification']);
    $curriculum       = trim($_POST['curriculum'] ?? '');
    $outcomes         = trim($_POST['outcomes']);
    $careers          = trim($_POST['careers']);
    $thumbnail        = trim($_POST['thumbnail']);
    $brochure_link    = trim($_POST['brochure_link']);
    $total_lessons    = (int)($_POST['total_lessons'] ?? 0);
    $status           = $_POST['status'] ?? 'inactive';

    if ($title !== '' && $slug !== '') {
        $stmt = $conn->prepare("INSERT INTO courses (slug,title,description,full_description,duration,mode,eligibility,certification,curriculum,outcomes,careers,thumbnail,brochure_link,total_lessons,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param("sssssssssssssis",$slug,$title,$description,$full_description,$duration,$mode,$eligibility,$certification,$curriculum,$outcomes,$careers,$thumbnail,$brochure_link,$total_lessons,$status);
        $stmt->execute();
        $cid = $stmt->insert_id;
        $stmt->close();

        if (!empty($_POST['highlight_title'])) {
            foreach ($_POST['highlight_title'] as $i=>$ht) {
                $ic=$_POST['highlight_icon'][$i]??'';
                if(trim($ht)!==''){$s=$conn->prepare("INSERT INTO course_highlights (course_id,highlight_title,icon) VALUES (?,?,?)");$s->bind_param("iss",$cid,$ht,$ic);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['skill_name'])) {
            foreach ($_POST['skill_name'] as $sk) {
                if(trim($sk)!==''){$s=$conn->prepare("INSERT INTO course_skills (course_id,skill_name) VALUES (?,?)");$s->bind_param("is",$cid,$sk);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['tool_name'])) {
            foreach ($_POST['tool_name'] as $i=>$tn) {
                $ti=$_POST['tool_icon'][$i]??'';
                if(trim($tn)!==''){$s=$conn->prepare("INSERT INTO course_tools (course_id,tool_name,tool_icon) VALUES (?,?,?)");$s->bind_param("iss",$cid,$tn,$ti);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['module_title'])) {
            foreach ($_POST['module_title'] as $i=>$mt) {
                $mc=$_POST['module_content'][$i]??'';
                if(trim($mt)!==''){$s=$conn->prepare("INSERT INTO course_curriculum (course_id,module_title,module_content) VALUES (?,?,?)");$s->bind_param("iss",$cid,$mt,$mc);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['faq_question'])) {
            foreach ($_POST['faq_question'] as $i=>$q) {
                $a=$_POST['faq_answer'][$i]??'';
                if(trim($q)!==''){$s=$conn->prepare("INSERT INTO course_faq (course_id,question,answer) VALUES (?,?,?)");$s->bind_param("iss",$cid,$q,$a);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['career_service'])) {
            foreach ($_POST['career_service'] as $sv) {
                if(trim($sv)!==''){$s=$conn->prepare("INSERT INTO course_career_services (course_id,service) VALUES (?,?)");$s->bind_param("is",$cid,$sv);$s->execute();$s->close();}
            }
        }
        header("Location: courses.php?msg=added"); exit;
    }
}

/* ===== UPDATE COURSE ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_course'])) {
    $id=(int)$_POST['course_id'];
    $slug             = seoSlug($_POST['slug'] ?: $_POST['title']);
    $title            = trim($_POST['title']);
    $description      = trim($_POST['description']);
    $full_description = trim($_POST['full_description']);
    $duration         = trim($_POST['duration']);
    $mode             = trim($_POST['mode']);
    $eligibility      = trim($_POST['eligibility']);
    $certification    = trim($_POST['certification']);
    $curriculum       = trim($_POST['curriculum'] ?? '');
    $outcomes         = trim($_POST['outcomes']);
    $careers          = trim($_POST['careers']);
    $thumbnail        = trim($_POST['thumbnail']);
    $brochure_link    = trim($_POST['brochure_link']);
    $total_lessons    = (int)($_POST['total_lessons']??0);
    $status           = $_POST['status'];

    if ($id>0 && $title!=='') {
        $stmt=$conn->prepare("UPDATE courses SET slug=?,title=?,description=?,full_description=?,duration=?,mode=?,eligibility=?,certification=?,curriculum=?,outcomes=?,careers=?,thumbnail=?,brochure_link=?,total_lessons=?,status=? WHERE id=?");
        $stmt->bind_param("ssssssssssssssii",$slug,$title,$description,$full_description,$duration,$mode,$eligibility,$certification,$curriculum,$outcomes,$careers,$thumbnail,$brochure_link,$total_lessons,$status,$id);
        $stmt->execute(); $stmt->close();

        $conn->query("DELETE FROM course_highlights WHERE course_id=$id");
        $conn->query("DELETE FROM course_skills WHERE course_id=$id");
        $conn->query("DELETE FROM course_tools WHERE course_id=$id");
        $conn->query("DELETE FROM course_curriculum WHERE course_id=$id");
        $conn->query("DELETE FROM course_faq WHERE course_id=$id");
        $conn->query("DELETE FROM course_career_services WHERE course_id=$id");

        if (!empty($_POST['highlight_title'])) {
            foreach ($_POST['highlight_title'] as $i=>$ht) {
                $ic=$_POST['highlight_icon'][$i]??'';
                if(trim($ht)!==''){$s=$conn->prepare("INSERT INTO course_highlights (course_id,highlight_title,icon) VALUES (?,?,?)");$s->bind_param("iss",$id,$ht,$ic);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['skill_name'])) {
            foreach ($_POST['skill_name'] as $sk) {
                if(trim($sk)!==''){$s=$conn->prepare("INSERT INTO course_skills (course_id,skill_name) VALUES (?,?)");$s->bind_param("is",$id,$sk);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['tool_name'])) {
            foreach ($_POST['tool_name'] as $i=>$tn) {
                $ti=$_POST['tool_icon'][$i]??'';
                if(trim($tn)!==''){$s=$conn->prepare("INSERT INTO course_tools (course_id,tool_name,tool_icon) VALUES (?,?,?)");$s->bind_param("iss",$id,$tn,$ti);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['module_title'])) {
            foreach ($_POST['module_title'] as $i=>$mt) {
                $mc=$_POST['module_content'][$i]??'';
                if(trim($mt)!==''){$s=$conn->prepare("INSERT INTO course_curriculum (course_id,module_title,module_content) VALUES (?,?,?)");$s->bind_param("iss",$id,$mt,$mc);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['faq_question'])) {
            foreach ($_POST['faq_question'] as $i=>$q) {
                $a=$_POST['faq_answer'][$i]??'';
                if(trim($q)!==''){$s=$conn->prepare("INSERT INTO course_faq (course_id,question,answer) VALUES (?,?,?)");$s->bind_param("iss",$id,$q,$a);$s->execute();$s->close();}
            }
        }
        if (!empty($_POST['career_service'])) {
            foreach ($_POST['career_service'] as $sv) {
                if(trim($sv)!==''){$s=$conn->prepare("INSERT INTO course_career_services (course_id,service) VALUES (?,?)");$s->bind_param("is",$id,$sv);$s->execute();$s->close();}
            }
        }
        header("Location: courses.php?msg=updated"); exit;
    }
}

/* ===== DELETE ===== */
if (isset($_GET['delete'])) {
    $id=(int)$_GET['delete'];
    $conn->query("UPDATE courses SET status='inactive' WHERE id=$id");
    header("Location: courses.php?msg=deleted"); exit;
}

/* ===== FETCH ALL COURSES + RELATED DATA ===== */
$courses_raw=$conn->query("SELECT * FROM courses ORDER BY created_at DESC");
$courses_data=[];
while ($row=$courses_raw->fetch_assoc()) {
    $id=(int)$row['id'];

    $row['highlights']=[];
    $r=$conn->query("SELECT highlight_title,icon FROM course_highlights WHERE course_id=$id");
    if($r) while($h=$r->fetch_assoc()) $row['highlights'][]=$h;

    $row['skills']=[];
    $r=$conn->query("SELECT skill_name FROM course_skills WHERE course_id=$id");
    if($r) while($s=$r->fetch_assoc()) $row['skills'][]=$s['skill_name'];

    $row['tools']=[];
    $r=$conn->query("SELECT tool_name,tool_icon FROM course_tools WHERE course_id=$id");
    if($r) while($t=$r->fetch_assoc()) $row['tools'][]=$t;

    $row['curriculum_list']=[];
    $r=$conn->query("SELECT module_title,module_content FROM course_curriculum WHERE course_id=$id");
    if($r) while($c=$r->fetch_assoc()) $row['curriculum_list'][]=$c;

    $row['faq']=[];
    $r=$conn->query("SELECT question,answer FROM course_faq WHERE course_id=$id");
    if($r) while($f=$r->fetch_assoc()) $row['faq'][]=$f;

    $row['career_services']=[];
    $r=$conn->query("SELECT service FROM course_career_services WHERE course_id=$id");
    if($r) while($cs=$r->fetch_assoc()) $row['career_services'][]=$cs['service'];

    $courses_data[]=$row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
<title>Manage Courses | Ionoxe LMS</title>
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="theme-color" content="#ffffff">
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
body{font-family:'Inter',sans-serif;background:#f8fafc;-webkit-tap-highlight-color:transparent}
.no-scrollbar::-webkit-scrollbar{display:none}
.pb-safe{padding-bottom:env(safe-area-inset-bottom)}
.pt-safe{padding-top:env(safe-area-inset-top)}
</style>
</head>
<body class="bg-slate-50 text-slate-900 antialiased h-[100dvh] flex flex-col md:flex-row overflow-hidden">

<!-- SIDEBAR -->
<aside class="hidden md:flex flex-col w-64 bg-slate-900 text-slate-300 border-r border-slate-800 z-50">
    <div class="h-16 flex items-center px-6 border-b border-slate-800">
        <div class="flex items-center gap-3">
            <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
            <span class="text-lg font-semibold text-white">Ionoxe LMS</span>
        </div>
    </div>
    <nav class="flex-1 overflow-y-auto no-scrollbar py-4 px-3 space-y-1">
        <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Overview</p>
        <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
            <i data-lucide="layout-dashboard" class="w-5 h-5"></i><span class="font-medium text-sm">Dashboard</span>
        </a>
        <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Management</p>
        <a href="courses.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg bg-indigo-600 text-white shadow-sm">
            <i data-lucide="book-open" class="w-5 h-5"></i><span class="font-medium text-sm">Courses</span>
        </a>
        <a href="students.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
            <i data-lucide="users" class="w-5 h-5"></i><span class="font-medium text-sm">Students</span>
        </a>
        <a href="enrollments.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
            <i data-lucide="bar-chart-2" class="w-5 h-5"></i><span class="font-medium text-sm">Reports</span>
        </a>
        <p class="px-3 text-xs font-semibold text-slate-500 uppercase tracking-wider mt-6 mb-2">Account</p>
        <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 hover:text-white transition">
            <i data-lucide="user" class="w-5 h-5"></i><span class="font-medium text-sm">My Profile</span>
        </a>
    </nav>
    <div class="border-t border-slate-800 p-4">
        <a href="logout.php" class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-800 transition text-slate-400 hover:text-red-400">
            <i data-lucide="log-out" class="w-5 h-5"></i><span class="font-medium text-sm">Sign Out</span>
        </a>
    </div>
</aside>

<!-- MAIN -->
<main class="flex-1 flex flex-col h-full relative overflow-hidden">

    <!-- Mobile Header -->
    <header class="md:hidden bg-white/90 backdrop-blur-md border-b border-slate-200 h-16 flex items-center justify-between px-4 sticky top-0 z-40 pt-safe">
        <div class="flex items-center gap-3">
            <img src="https://ionox.ct.ws/red-logo.png" class="w-8 h-8 rounded" alt="Logo">
            <h1 class="text-lg font-semibold text-slate-800">Courses</h1>
        </div>
        <button onclick="toggleAddModal()" class="p-2 text-indigo-600 bg-indigo-50 rounded-full active:bg-indigo-100">
            <i data-lucide="plus" class="w-5 h-5"></i>
        </button>
    </header>

    <!-- Desktop Header -->
    <header class="hidden md:flex bg-white border-b border-slate-200 h-16 items-center justify-between px-8">
        <h1 class="text-xl font-semibold text-slate-800">Course Management</h1>
        <div class="flex items-center gap-6">
            <button onclick="toggleAddModal()" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition shadow-sm">
                <i data-lucide="plus" class="w-4 h-4"></i> Add Course
            </button>
            <div class="h-8 w-px bg-slate-200"></div>
            <div class="flex items-center gap-3">
                <p class="text-sm font-medium text-slate-700"><?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></p>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name'] ?? 'Admin') ?>&background=4f46e5&color=fff" class="w-9 h-9 rounded-full border shadow-sm">
            </div>
        </div>
    </header>

    <!-- Content -->
    <div class="flex-1 overflow-y-auto overflow-x-hidden p-4 pb-36 md:p-8 md:pb-8 no-scrollbar">
        <div class="max-w-7xl mx-auto">

            <?php if (isset($_GET['msg'])): ?>
            <div class="mb-4 px-4 py-3 rounded-lg text-sm font-medium <?= $_GET['msg']==='added'?'bg-green-50 text-green-700 border border-green-200':($_GET['msg']==='updated'?'bg-blue-50 text-blue-700 border border-blue-200':'bg-red-50 text-red-700 border border-red-200') ?>">
                <?= $_GET['msg']==='added'?'✅ Course added successfully.':($_GET['msg']==='updated'?'✏️ Course updated successfully.':'🚫 Course deactivated.') ?>
            </div>
            <?php endif; ?>

            <!-- MOBILE CARDS -->
            <div class="md:hidden space-y-4">
                <?php if (!empty($courses_data)): ?>
                    <?php foreach ($courses_data as $row): ?>
                    <?php $cd = htmlspecialchars(json_encode($row, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>
                    <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-100 flex gap-4">
                        <img src="<?= htmlspecialchars($row['thumbnail']?:'https://placehold.co/80x80?text=No+Img') ?>" class="w-20 h-20 object-cover rounded-lg bg-slate-100">
                        <div class="flex-1 min-w-0">
                            <h3 class="font-semibold text-slate-900 truncate"><?= htmlspecialchars($row['title']) ?></h3>
                            <p class="text-xs text-slate-500 mt-1 line-clamp-2"><?= htmlspecialchars($row['description']) ?></p>
                            <div class="mt-2 flex flex-wrap gap-2 text-xs">
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600"><?= htmlspecialchars($row['duration']) ?></span>
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600"><?= htmlspecialchars($row['mode']) ?></span>
                                <span class="px-2 py-0.5 rounded <?= $row['status']==='active'?'bg-green-100 text-green-700':'bg-red-100 text-red-700' ?>"><?= ucfirst($row['status']??'inactive') ?></span>
                            </div>
                            <div class="mt-3 flex items-center gap-3">
                                <button onclick='openEditModal(<?= $cd ?>)' class="text-xs font-medium text-indigo-600 bg-indigo-50 px-2 py-1 rounded">Edit</button>
                                <a href="courses.php?delete=<?= $row['id'] ?>" onclick="return confirm('Deactivate this course?')" class="text-xs font-medium text-red-600 bg-red-50 px-2 py-1 rounded">Deactivate</a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-10 text-slate-400">No courses found.</div>
                <?php endif; ?>
            </div>

            <!-- DESKTOP TABLE -->
            <div class="hidden md:block bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200">
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase w-12">#</th>
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase w-28">Thumbnail</th>
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase">Course</th>
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase">Duration</th>
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase">Mode</th>
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase">Status</th>
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase">Created</th>
                            <th class="py-4 px-6 text-xs font-semibold text-slate-500 uppercase text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (!empty($courses_data)): $i=1; foreach ($courses_data as $row): ?>
                        <?php $cd = htmlspecialchars(json_encode($row, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-4 px-6 text-sm text-slate-500"><?= $i++ ?></td>
                            <td class="py-4 px-6"><img src="<?= htmlspecialchars($row['thumbnail']?:'https://placehold.co/100x60?text=No+Img') ?>" class="w-16 h-10 object-cover rounded border"></td>
                            <td class="py-4 px-6">
                                <p class="font-medium text-slate-900"><?= htmlspecialchars($row['title']) ?></p>
                                <p class="text-xs text-slate-500 truncate max-w-xs"><?= htmlspecialchars($row['description']) ?></p>
                            </td>
                            <td class="py-4 px-6 text-sm text-slate-600"><?= htmlspecialchars($row['duration']) ?></td>
                            <td class="py-4 px-6 text-sm text-slate-600"><?= htmlspecialchars($row['mode']) ?></td>
                            <td class="py-4 px-6">
                                <span class="px-2 py-1 rounded text-xs <?= $row['status']==='active'?'bg-green-100 text-green-700':'bg-red-100 text-red-700' ?>"><?= ucfirst($row['status']??'inactive') ?></span>
                            </td>
                            <td class="py-4 px-6 text-sm text-slate-500"><?= date("M d, Y", strtotime($row['created_at'])) ?></td>
                            <td class="py-4 px-6 text-right space-x-2">
                                <button onclick='openEditModal(<?= $cd ?>)' class="text-indigo-600 hover:text-indigo-900 text-sm font-medium">Edit</button>
                                <span class="text-slate-300">|</span>
                                <a href="courses.php?delete=<?= $row['id'] ?>" onclick="return confirm('Deactivate this course?')" class="text-red-600 hover:text-red-900 text-sm font-medium">Deactivate</a>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="8" class="py-8 text-center text-slate-500">No courses available.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</main>

<!-- ===== ADD MODAL ===== -->
<div id="addModal" class="fixed inset-0 z-[60] hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="toggleAddModal()"></div>
    <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-2xl bg-white rounded-2xl shadow-xl border border-slate-200">
                <form method="POST" class="p-6 space-y-5">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-slate-900">Create New Course</h3>
                        <button type="button" onclick="toggleAddModal()" class="text-slate-400 hover:text-slate-500"><i data-lucide="x" class="w-5 h-5"></i></button>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="text-sm font-medium">Course Slug</label><input name="slug" placeholder="java-fullstack" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Course Title</label><input name="title" required class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Duration</label><input name="duration" placeholder="3 Months" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Mode</label><select name="mode" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"><option>Online</option><option>Offline</option><option>Hybrid</option></select></div>
                        <div><label class="text-sm font-medium">Eligibility</label><input name="eligibility" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Certification</label><input name="certification" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Total Lessons</label><input type="number" name="total_lessons" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Status</label><select name="status" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                    </div>
                    <div><label class="text-sm font-medium">Short Description</label><textarea name="description" rows="2" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div><label class="text-sm font-medium">Full Description</label><textarea name="full_description" rows="3" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div><label class="text-sm font-medium">Outcomes</label><textarea name="outcomes" rows="2" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div><label class="text-sm font-medium">Careers (summary)</label><textarea name="careers" rows="2" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div>
                        <label class="text-sm font-medium">Highlights</label>
                        <div id="highlightsWrapper" class="space-y-2 mt-1">
                            <div class="grid grid-cols-2 gap-2">
                                <input name="highlight_title[]" class="border rounded px-3 py-2 text-sm" placeholder="Title">
                                <input name="highlight_icon[]" class="border rounded px-3 py-2 text-sm" placeholder="Icon (emoji/url)">
                            </div>
                        </div>
                        <button type="button" onclick="addHighlight('highlightsWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Highlight</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Skills</label>
                        <div id="skillsWrapper" class="space-y-2 mt-1"><input name="skill_name[]" class="w-full border rounded px-3 py-2 text-sm" placeholder="Skill name"></div>
                        <button type="button" onclick="addSkill('skillsWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Skill</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Tools</label>
                        <div id="toolsWrapper" class="space-y-2 mt-1">
                            <div class="grid grid-cols-2 gap-2">
                                <input name="tool_name[]" class="border rounded px-3 py-2 text-sm" placeholder="Tool name">
                                <input name="tool_icon[]" class="border rounded px-3 py-2 text-sm" placeholder="Icon (emoji/url)">
                            </div>
                        </div>
                        <button type="button" onclick="addTool('toolsWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Tool</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Curriculum Modules</label>
                        <div id="curriculumWrapper" class="space-y-2 mt-1">
                            <div class="grid grid-cols-2 gap-2">
                                <input name="module_title[]" class="border rounded px-3 py-2 text-sm" placeholder="Module title">
                                <input name="module_content[]" class="border rounded px-3 py-2 text-sm" placeholder="Module content">
                            </div>
                        </div>
                        <button type="button" onclick="addCurriculum('curriculumWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Module</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">FAQ</label>
                        <div id="faqWrapper" class="space-y-2 mt-1">
                            <div class="grid grid-cols-2 gap-2">
                                <input name="faq_question[]" class="border rounded px-3 py-2 text-sm" placeholder="Question">
                                <input name="faq_answer[]" class="border rounded px-3 py-2 text-sm" placeholder="Answer">
                            </div>
                        </div>
                        <button type="button" onclick="addFAQ('faqWrapper')" class="text-xs text-indigo-600 mt-1">+ Add FAQ</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Career Services</label>
                        <div id="careerWrapper" class="space-y-2 mt-1"><input name="career_service[]" class="w-full border rounded px-3 py-2 text-sm" placeholder="e.g. Resume Building"></div>
                        <button type="button" onclick="addCareer('careerWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Service</button>
                    </div>
                    <div><label class="text-sm font-medium">Thumbnail URL</label><input name="thumbnail" placeholder="https://..." class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                    <div><label class="text-sm font-medium">Brochure Link</label><input name="brochure_link" placeholder="https://...pdf" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                    <div class="flex justify-end gap-3 pt-4">
                        <button type="button" onclick="toggleAddModal()" class="px-4 py-2 text-sm rounded-md border">Cancel</button>
                        <button type="submit" name="add_course" class="px-4 py-2 text-sm rounded-md bg-indigo-600 text-white hover:bg-indigo-500">Create Course</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- ===== EDIT MODAL ===== -->
<div id="editModal" class="fixed inset-0 z-[60] hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="toggleEditModal()"></div>
    <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-2xl bg-white rounded-2xl shadow-xl border border-slate-200">
                <form method="POST" class="p-6 space-y-5">
                    <input type="hidden" name="course_id" id="edit_course_id">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-slate-900">Edit Course</h3>
                        <button type="button" onclick="toggleEditModal()" class="text-slate-400 hover:text-slate-500"><i data-lucide="x" class="w-5 h-5"></i></button>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="text-sm font-medium">Course Slug</label><input name="slug" id="edit_slug" required class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Course Title</label><input name="title" id="edit_title" required class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Duration</label><input name="duration" id="edit_duration" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Mode</label><select name="mode" id="edit_mode" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"><option>Online</option><option>Offline</option><option>Hybrid</option></select></div>
                        <div><label class="text-sm font-medium">Eligibility</label><input name="eligibility" id="edit_eligibility" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Certification</label><input name="certification" id="edit_certification" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Total Lessons</label><input type="number" name="total_lessons" id="edit_total_lessons" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                        <div><label class="text-sm font-medium">Status</label><select name="status" id="edit_status" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                    </div>
                    <div><label class="text-sm font-medium">Short Description</label><textarea name="description" id="edit_description" rows="2" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div><label class="text-sm font-medium">Full Description</label><textarea name="full_description" id="edit_full_description" rows="3" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div><label class="text-sm font-medium">Outcomes</label><textarea name="outcomes" id="edit_outcomes" rows="2" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div><label class="text-sm font-medium">Careers (summary)</label><textarea name="careers" id="edit_careers" rows="2" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></textarea></div>
                    <div>
                        <label class="text-sm font-medium">Highlights</label>
                        <div id="editHighlightsWrapper" class="space-y-2 mt-1"></div>
                        <button type="button" onclick="addHighlight('editHighlightsWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Highlight</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Skills</label>
                        <div id="editSkillsWrapper" class="space-y-2 mt-1"></div>
                        <button type="button" onclick="addSkill('editSkillsWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Skill</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Tools</label>
                        <div id="editToolsWrapper" class="space-y-2 mt-1"></div>
                        <button type="button" onclick="addTool('editToolsWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Tool</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Curriculum Modules</label>
                        <div id="editCurriculumWrapper" class="space-y-2 mt-1"></div>
                        <button type="button" onclick="addCurriculum('editCurriculumWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Module</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">FAQ</label>
                        <div id="editFaqWrapper" class="space-y-2 mt-1"></div>
                        <button type="button" onclick="addFAQ('editFaqWrapper')" class="text-xs text-indigo-600 mt-1">+ Add FAQ</button>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Career Services</label>
                        <div id="editCareerWrapper" class="space-y-2 mt-1"></div>
                        <button type="button" onclick="addCareer('editCareerWrapper')" class="text-xs text-indigo-600 mt-1">+ Add Service</button>
                    </div>
                    <div><label class="text-sm font-medium">Thumbnail URL</label><input name="thumbnail" id="edit_thumbnail" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                    <div><label class="text-sm font-medium">Brochure Link</label><input name="brochure_link" id="edit_brochure_link" class="mt-1 w-full rounded-md border py-2 px-3 text-sm"></div>
                    <div class="flex justify-end gap-3 pt-4">
                        <button type="button" onclick="toggleEditModal()" class="px-4 py-2 text-sm rounded-md border">Cancel</button>
                        <button type="submit" name="update_course" class="px-4 py-2 text-sm rounded-md bg-indigo-600 text-white hover:bg-indigo-500">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- MOBILE NAV -->
<nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 pb-safe z-50">
    <div class="flex justify-around items-center h-16">
        <a href="admin_dashboard.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-indigo-600">
            <i data-lucide="home" class="w-6 h-6"></i><span class="text-[10px] font-medium mt-1">Home</span>
        </a>
        <a href="courses.php" class="flex flex-col items-center justify-center w-full h-full text-indigo-600">
            <i data-lucide="book-open" class="w-6 h-6"></i><span class="text-[10px] font-medium mt-1">Courses</span>
        </a>
        <div class="relative -top-5">
            <a href="profile.php" class="flex items-center justify-center w-12 h-12 bg-indigo-600 rounded-full shadow-lg text-white active:scale-95 transition-transform">
                <i data-lucide="circle-user" class="w-6 h-6"></i>
            </a>
        </div>
        <a href="students.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-indigo-600">
            <i data-lucide="users" class="w-6 h-6"></i><span class="text-[10px] font-medium mt-1">Students</span>
        </a>
        <a href="../logout.php" class="flex flex-col items-center justify-center w-full h-full text-slate-400 hover:text-red-500">
            <i data-lucide="log-out" class="w-6 h-6"></i><span class="text-[10px] font-medium mt-1">Logout</span>
        </a>
    </div>
</nav>

<script>
lucide.createIcons();

function toggleAddModal()  { document.getElementById('addModal').classList.toggle('hidden'); }
function toggleEditModal() { document.getElementById('editModal').classList.toggle('hidden'); }

/* Escape helper for injecting values into HTML attribute strings */
function esc(v) {
    return String(v||'').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/'/g,'&#39;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function addHighlight(wid, title, icon) {
    title=title||''; icon=icon||'';
    const d=document.createElement('div'); d.className='grid grid-cols-2 gap-2';
    d.innerHTML='<input name="highlight_title[]" value="'+esc(title)+'" class="border rounded px-3 py-2 text-sm" placeholder="Title"><input name="highlight_icon[]" value="'+esc(icon)+'" class="border rounded px-3 py-2 text-sm" placeholder="Icon (emoji/url)">';
    document.getElementById(wid).appendChild(d);
}

function addSkill(wid, val) {
    val=val||'';
    const inp=document.createElement('input');
    inp.name='skill_name[]'; inp.value=val; inp.placeholder='Skill name';
    inp.className='w-full border rounded px-3 py-2 text-sm';
    document.getElementById(wid).appendChild(inp);
}

function addTool(wid, name, icon) {
    name=name||''; icon=icon||'';
    const d=document.createElement('div'); d.className='grid grid-cols-2 gap-2';
    d.innerHTML='<input name="tool_name[]" value="'+esc(name)+'" class="border rounded px-3 py-2 text-sm" placeholder="Tool name"><input name="tool_icon[]" value="'+esc(icon)+'" class="border rounded px-3 py-2 text-sm" placeholder="Icon (emoji/url)">';
    document.getElementById(wid).appendChild(d);
}

function addCurriculum(wid, title, content) {
    title=title||''; content=content||'';
    const d=document.createElement('div'); d.className='grid grid-cols-2 gap-2';
    d.innerHTML='<input name="module_title[]" value="'+esc(title)+'" class="border rounded px-3 py-2 text-sm" placeholder="Module title"><input name="module_content[]" value="'+esc(content)+'" class="border rounded px-3 py-2 text-sm" placeholder="Module content">';
    document.getElementById(wid).appendChild(d);
}

function addFAQ(wid, q, a) {
    q=q||''; a=a||'';
    const d=document.createElement('div'); d.className='grid grid-cols-2 gap-2';
    d.innerHTML='<input name="faq_question[]" value="'+esc(q)+'" class="border rounded px-3 py-2 text-sm" placeholder="Question"><input name="faq_answer[]" value="'+esc(a)+'" class="border rounded px-3 py-2 text-sm" placeholder="Answer">';
    document.getElementById(wid).appendChild(d);
}

function addCareer(wid, val) {
    val=val||'';
    const inp=document.createElement('input');
    inp.name='career_service[]'; inp.value=val; inp.placeholder='e.g. Resume Building';
    inp.className='w-full border rounded px-3 py-2 text-sm';
    document.getElementById(wid).appendChild(inp);
}

function openEditModal(course) {
    /* Scalar fields */
    const map={id:'edit_course_id',slug:'edit_slug',title:'edit_title',duration:'edit_duration',
               mode:'edit_mode',eligibility:'edit_eligibility',certification:'edit_certification',
               total_lessons:'edit_total_lessons',status:'edit_status',description:'edit_description',
               full_description:'edit_full_description',outcomes:'edit_outcomes',careers:'edit_careers',
               thumbnail:'edit_thumbnail',brochure_link:'edit_brochure_link'};
    Object.keys(map).forEach(k=>{ const el=document.getElementById(map[k]); if(el) el.value=course[k]||''; });

    /* Clear wrappers */
    ['editHighlightsWrapper','editSkillsWrapper','editToolsWrapper',
     'editCurriculumWrapper','editFaqWrapper','editCareerWrapper']
        .forEach(id=>document.getElementById(id).innerHTML='');

    /* highlights: [{highlight_title, icon}] */
    if(course.highlights && course.highlights.length)
        course.highlights.forEach(h=>addHighlight('editHighlightsWrapper', h.highlight_title, h.icon));
    else addHighlight('editHighlightsWrapper');

    /* skills: ['string', ...] */
    if(course.skills && course.skills.length)
        course.skills.forEach(s=>addSkill('editSkillsWrapper', s));
    else addSkill('editSkillsWrapper');

    /* tools: [{tool_name, tool_icon}] */
    if(course.tools && course.tools.length)
        course.tools.forEach(t=>addTool('editToolsWrapper', t.tool_name, t.tool_icon));
    else addTool('editToolsWrapper');

    /* curriculum_list: [{module_title, module_content}] */
    if(course.curriculum_list && course.curriculum_list.length)
        course.curriculum_list.forEach(c=>addCurriculum('editCurriculumWrapper', c.module_title, c.module_content));
    else addCurriculum('editCurriculumWrapper');

    /* faq: [{question, answer}] */
    if(course.faq && course.faq.length)
        course.faq.forEach(f=>addFAQ('editFaqWrapper', f.question, f.answer));
    else addFAQ('editFaqWrapper');

    /* career_services: ['string', ...] */
    if(course.career_services && course.career_services.length)
        course.career_services.forEach(s=>addCareer('editCareerWrapper', s));
    else addCareer('editCareerWrapper');

    toggleEditModal();
}
</script>
</body>
</html>