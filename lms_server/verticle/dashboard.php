<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['verticle_id']) && !isset($_SESSION['admin_id']) && !isset($_SESSION['user_id'])) {
    // Allow viewing if session is active, otherwise redirect to login
    if (empty($_SESSION)) {
        header("Location: login.php");
        exit;
    }
}

$studentsCount = 0;
$trainersCount = 0;
$coursesCount  = 0;
$batchesCount  = 0;

if (isset($conn) && $conn instanceof mysqli) {
    $r1 = $conn->query("SELECT COUNT(*) AS c FROM students");
    if ($r1) $studentsCount = (int)($r1->fetch_assoc()['c'] ?? 0);
    $r2 = $conn->query("SELECT COUNT(*) AS c FROM trainers");
    if ($r2) $trainersCount = (int)($r2->fetch_assoc()['c'] ?? 0);
    $r3 = $conn->query("SELECT COUNT(*) AS c FROM courses");
    if ($r3) $coursesCount = (int)($r3->fetch_assoc()['c'] ?? 0);
    $r4 = $conn->query("SELECT COUNT(*) AS c FROM batches");
    if ($r4) $batchesCount = (int)($r4->fetch_assoc()['c'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ionoxe LMS — Vertical Head Dashboard</title>
    <style>
        body { margin: 0; font-family: 'Segoe UI', system-ui, sans-serif; background: #F8FAFC; color: #0F172A; }
        .topbar { background: #FFFFFF; border-bottom: 1px solid #E2E8F0; padding: 16px 28px; display: flex; justify-content: space-between; align-items: center; }
        .brand { font-size: 20px; font-weight: 700; color: #4338CA; }
        .btn { background: #4F46E5; color: #FFF; padding: 10px 18px; border-radius: 10px; text-decoration: none; font-weight: 600; font-size: 14px; }
        .btn-orange { background: #F97316; }
        .container { max-width: 1180px; margin: 28px auto; padding: 0 20px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 28px; }
        .card { background: #FFF; border: 1px solid #E2E8F0; border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04); }
        .kpi-val { font-size: 30px; font-weight: 800; color: #0F172A; margin-top: 6px; }
        .kpi-lbl { font-size: 13px; color: #64748B; font-weight: 600; }
        .hero { background: linear-gradient(135deg, #4338CA, #7C3AED, #F97316); color: #FFF; border-radius: 18px; padding: 26px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="brand">IONOXE LMS • Vertical Portal</div>
        <div style="display:flex; gap:12px;">
            <a href="../meet/room.php?role=host&room=ionoxe-live-1" class="btn btn-orange">Start Ionoxe Meet (WebRTC)</a>
            <a href="logout.php" class="btn" style="background:#0F172A;">Logout</a>
        </div>
    </div>
    <div class="container">
        <div class="hero">
            <div>
                <div style="font-size:12px; font-weight:700; letter-spacing:1px; opacity:0.9;">VERTICAL OPERATIONS</div>
                <h1 style="margin:6px 0 4px; font-size:24px;">Executive Overview</h1>
                <div style="font-size:14px; opacity:0.9;">Monitor students, trainers, courses, and live WebRTC classes.</div>
            </div>
            <a href="../meet/room.php?role=host&room=ionoxe-live-1" class="btn" style="background:#0F172A;">Launch Live Class →</a>
        </div>
        <div class="grid">
            <div class="card"><div class="kpi-lbl">Total Students</div><div class="kpi-val"><?= $studentsCount ?></div></div>
            <div class="card"><div class="kpi-lbl">Active Trainers</div><div class="kpi-val"><?= $trainersCount ?></div></div>
            <div class="card"><div class="kpi-lbl">Courses</div><div class="kpi-val"><?= $coursesCount ?></div></div>
            <div class="card"><div class="kpi-lbl">Batches</div><div class="kpi-val"><?= $batchesCount ?></div></div>
        </div>
    </div>
</body>
</html>
