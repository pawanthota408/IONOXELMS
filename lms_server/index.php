<?php
// ===================================
// CONFIGURATION & SESSION
// ===================================

define('ACCESS', true);
session_start();
require_once "config.php";
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'phpmailer/src/Exception.php';
require 'phpmailer/src/PHPMailer.php';
require 'phpmailer/src/SMTP.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['email'], $_POST['password'])) {
        $email = trim($_POST['email']);
        $password = trim($_POST['password']);
        $login_success = false;

        if ($conn) {
            $stmt = $conn->prepare("SELECT id, name, password FROM students WHERE email=? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();
                $student = $result->fetch_assoc();
                $stmt->close();
                if ($student && password_verify($password, $student['password'])) {
                    $_SESSION['student_id'] = $student['id'];
                    $_SESSION['name'] = $student['name'];
                    $_SESSION['role'] = 'student';
                    $login_success = true;
                }
            }
        }

        if (!$login_success && $email === 'demo@ionox.in' && $password === 'demo') {
            $_SESSION['student_id'] = 999;
            $_SESSION['name'] = "Demo Student";
            $_SESSION['role'] = "student";
            $login_success = true;
        }

        if ($login_success) {
            header("Location: dashboard.php");
            exit();
        } else {
            $_SESSION['error'] = "Invalid email or password.";
        }
    }

    elseif (isset($_POST['reset_email'])) {
        $reset_email = trim($_POST['reset_email']);
        if (filter_var($reset_email, FILTER_VALIDATE_EMAIL)) {
            $stmt = $conn->prepare("SELECT id, name FROM students WHERE email=? LIMIT 1");
            $stmt->bind_param("s", $reset_email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($user) {
                $token = bin2hex(random_bytes(16));
                $hashedToken = password_hash($token, PASSWORD_DEFAULT);
                $expires = date("Y-m-d H:i:s", strtotime('+1 hour'));
                $stmt = $conn->prepare("UPDATE students SET password_reset_token=?, password_reset_expires=? WHERE id=?");
                $stmt->bind_param("ssi", $hashedToken, $expires, $user['id']);
                $stmt->execute();
                $stmt->close();

                $reset_link = "https://yourdomain.com/lms/reset_password.php?token=$token";
                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = 'ionoxetech@gmail.com';
                    $mail->Password = 'hsewiqwlatefgcpc';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port = 587;
                    $mail->setFrom('ionoxetech@gmail.com', 'IONOXE LMS');
                    $mail->addAddress($reset_email, $user['name']);
                    $mail->isHTML(true);
                    $mail->Subject = "Password Reset — Ionoxe LMS";
                    $mail->Body = "Hello {$user['name']},<br><br>Click to reset your password (valid for 1 hour):<br><a href='$reset_link'>$reset_link</a><br><br>Regards,<br><b>IONOXE TECH SOLUTIONS</b>";
                    $mail->send();
                } catch (Exception $e) {
                    error_log("Email Error: " . $mail->ErrorInfo);
                }
            }
            $_SESSION['message'] = "If this email exists, a reset link has been sent.";
        } else {
            $_SESSION['error'] = "Please enter a valid email address.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Portal Login | Ionoxe Tech Solutions</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

body {
  font-family: 'Inter', sans-serif;
  background: #f8f9fc;
  color: #2a3142;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
}

/* ── HEADER ── */
header {
  background: #ffffff;
  border-bottom: 1px solid #e8ecf4;
  padding: 0 24px;
  height: 64px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-shrink: 0;
  gap: 12px;
}

.logo-wrap {
  display: flex;
  align-items: center;
  text-decoration: none;
  flex-shrink: 0;
}
.logo-wrap img {
  height: 36px;
  width: auto;
  display: block;
  object-fit: contain;
}

.header-right {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  color: #536275;
  white-space: nowrap;
}
.header-right a {
  color: #16a34a;
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
}
.header-right a:hover { text-decoration: underline; }

/* Mobile: stack "Need help?" label on top of the number */
@media (max-width: 480px) {
  header { padding: 0 16px; height: auto; min-height: 60px; }
  .header-right {
    flex-direction: column;
    align-items: flex-end;
    gap: 1px;
    font-size: 11px;
    line-height: 1.4;
  }
  .header-right span { display: block; }
  .header-right a { font-size: 12px; }
  .logo-wrap img { height: 30px; }
}

/* ── MAIN GRID ── */
.page-main {
  flex: 1;
  display: grid;
  grid-template-columns: 1fr 480px;
  min-height: calc(100vh - 64px);
}

/* ── LEFT PANEL ── */
.left-panel {
  background: #ffffff;
  border-right: 1px solid #e8ecf4;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 56px 64px;
  position: relative;
  overflow: hidden;
}

/* Subtle dot-pattern background */
.left-panel::before {
  content: '';
  position: absolute; inset: 0;
  background-image: radial-gradient(circle, #d9e2ee 1px, transparent 1px);
  background-size: 28px 28px;
  opacity: 0.5;
  pointer-events: none;
}

/* Orange glow blob bottom-left */
.left-panel::after {
  content: '';
  position: absolute;
  width: 500px; height: 500px; border-radius: 50%;
  background: radial-gradient(circle, rgba(249,115,22,0.07) 0%, transparent 65%);
  bottom: -160px; left: -100px;
  pointer-events: none;
}

/* Green glow blob top-right */
.left-blob2 {
  position: absolute;
  width: 340px; height: 340px; border-radius: 50%;
  background: radial-gradient(circle, rgba(22,163,74,0.06) 0%, transparent 65%);
  top: -80px; right: -60px;
  pointer-events: none;
}

.left-content { position: relative; z-index: 1; }

.eyebrow-tag {
  display: inline-flex; align-items: center; gap: 7px;
  background: #fff7ed;
  border: 1px solid rgba(249,115,22,0.25);
  border-radius: 100px;
  padding: 5px 14px;
  font-size: 11px; font-weight: 600;
  color: #ea580c;
  letter-spacing: 0.8px;
  text-transform: uppercase;
  margin-bottom: 28px;
}
.eyebrow-dot {
  width: 6px; height: 6px; border-radius: 50%;
  background: #f97316;
  animation: blink 2s ease-in-out infinite;
}
@keyframes blink { 0%,100%{opacity:1} 50%{opacity:0.3} }

.hero-heading {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: clamp(26px, 2.6vw, 38px);
  font-weight: 700;
  line-height: 1.22;
  letter-spacing: -1px;
  color: #1a1f2e;
  margin-bottom: 18px;
}
.hero-heading .accent-orange { color: #f97316; }
.hero-heading .accent-green  { color: #16a34a; }

.hero-sub {
  font-size: 14px; line-height: 1.8;
  color: #7a8ba5;
  font-weight: 300;
  max-width: 420px;
  margin-bottom: 40px;
}

/* Stats grid — now on light bg */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 1px;
  background: #e8ecf4;
  border: 1px solid #e8ecf4;
  border-radius: 10px;
  overflow: hidden;
  margin-bottom: 36px;
}
.stat-cell {
  background: #f8f9fc;
  padding: 18px 16px;
  text-align: center;
  transition: background 0.2s;
}
.stat-cell:hover { background: #ffffff; }
.stat-val {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 24px; font-weight: 700; line-height: 1;
  margin-bottom: 4px;
}
.stat-val.orange { color: #f97316; }
.stat-val.green  { color: #16a34a; }
.stat-val.cyan   { color: #0891b2; }
.stat-lbl {
  font-size: 10px;
  color: #a1b4cc;
  text-transform: uppercase; letter-spacing: 0.7px; font-weight: 500;
}

.feature-list { display: flex; flex-direction: column; gap: 11px; }
.feature-item {
  display: flex; align-items: center; gap: 10px;
  font-size: 13px; color: #536275;
}
.feat-icon {
  width: 26px; height: 26px; border-radius: 7px;
  display: flex; align-items: center; justify-content: center;
  font-size: 11px; flex-shrink: 0;
}
.feat-icon.orange { background: #fff7ed; color: #f97316; border: 1px solid rgba(249,115,22,0.15); }
.feat-icon.green  { background: #f0fdf4; color: #16a34a; border: 1px solid rgba(22,163,74,0.15); }
.feat-icon.cyan   { background: #f0f9ff; color: #0891b2; border: 1px solid rgba(8,145,178,0.15); }
.feat-icon.purple { background: #faf5ff; color: #9333ea; border: 1px solid rgba(147,51,234,0.12); }

.left-footer {
  position: relative; z-index: 1;
  font-size: 11.5px; color: #bcc8dd;
}
.left-footer a { color: #bcc8dd; text-decoration: none; }
.left-footer a:hover { color: #536275; }

/* ── RIGHT PANEL ── */
.right-panel {
  background: #ffffff;
  border-left: 1px solid #e8ecf4;
  display: flex; align-items: center; justify-content: center;
  padding: 48px 40px;
}
.login-box { width: 100%; max-width: 360px; }

.form-header { margin-bottom: 28px; }
.form-eyebrow {
  font-size: 11px; font-weight: 600;
  color: #a1b4cc; text-transform: uppercase;
  letter-spacing: 0.8px; margin-bottom: 8px;
}
.form-title {
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 24px; font-weight: 700;
  color: #1a1f2e; letter-spacing: -0.5px; margin-bottom: 5px;
}
.form-sub { font-size: 13px; color: #7a8ba5; font-weight: 300; }

/* ALERTS */
.alert {
  display: flex; align-items: flex-start; gap: 9px;
  padding: 11px 14px; border-radius: 8px;
  font-size: 13px; margin-bottom: 18px; border: 1px solid;
}
.alert-error  { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
.alert-success{ background: #f0fdf4; border-color: #bbf7d0; color: #15803d; }

/* FORM */
.form-group { margin-bottom: 16px; }
.form-label {
  display: block; font-size: 11.5px; font-weight: 600;
  color: #536275; text-transform: uppercase;
  letter-spacing: 0.5px; margin-bottom: 7px;
}
.input-wrap { position: relative; }
.input-icon {
  position: absolute; left: 13px; top: 50%; transform: translateY(-50%);
  color: #bcc8dd; pointer-events: none; font-size: 13px;
}
.form-input {
  width: 100%;
  background: #f8f9fc;
  border: 1px solid #e8ecf4;
  border-radius: 8px;
  padding: 11px 13px 11px 38px;
  font-family: 'Inter', sans-serif;
  font-size: 13.5px; color: #2a3142; outline: none;
  transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
}
.form-input::placeholder { color: #bcc8dd; }
.form-input:focus {
  border-color: #16a34a;
  background: #ffffff;
  box-shadow: 0 0 0 3px rgba(22,163,74,0.08);
}
.pwd-toggle {
  position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
  background: none; border: none; cursor: pointer;
  color: #bcc8dd; font-size: 13px; padding: 0;
  transition: color 0.2s;
}
.pwd-toggle:hover { color: #16a34a; }

.form-row { display: flex; justify-content: flex-end; margin-top: 6px; }
.forgot-link {
  font-size: 12px; color: #16a34a; font-weight: 600;
  text-decoration: none; transition: opacity 0.2s;
}
.forgot-link:hover { opacity: 0.7; }

.btn-primary {
  width: 100%;
  background: #f97316; color: #fff;
  border: 1px solid #f97316; border-radius: 8px;
  padding: 12px;
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 14px; font-weight: 600; cursor: pointer;
  display: flex; align-items: center; justify-content: center; gap: 8px;
  margin-top: 4px;
  transition: background 0.2s, box-shadow 0.2s, transform 0.15s;
  box-shadow: 0 4px 14px rgba(249,115,22,0.22);
}
.btn-primary:hover {
  background: #ea580c; border-color: #ea580c;
  box-shadow: 0 6px 20px rgba(249,115,22,0.28);
  transform: translateY(-1px);
}
.btn-primary:active { transform: translateY(0); }

.btn-reset-send {
  width: 100%;
  background: #16a34a; color: #fff;
  border: 1px solid #16a34a; border-radius: 8px;
  padding: 12px;
  font-family: 'IBM Plex Sans', sans-serif;
  font-size: 14px; font-weight: 600; cursor: pointer;
  display: flex; align-items: center; justify-content: center; gap: 8px;
  margin-top: 4px;
  transition: background 0.2s, box-shadow 0.2s, transform 0.15s;
  box-shadow: 0 4px 14px rgba(22,163,74,0.18);
}
.btn-reset-send:hover {
  background: #15803d;
  box-shadow: 0 6px 20px rgba(22,163,74,0.25);
  transform: translateY(-1px);
}

.btn-back {
  width: 100%;
  background: transparent; color: #536275;
  border: 1px solid #e8ecf4; border-radius: 8px;
  padding: 11px;
  font-family: 'Inter', sans-serif;
  font-size: 13.5px; font-weight: 500; cursor: pointer;
  transition: border-color 0.2s, color 0.2s, background 0.2s;
  margin-top: 10px;
}
.btn-back:hover { border-color: #bcc8dd; color: #2a3142; background: #f8f9fc; }

.trust-strip {
  display: flex; align-items: center; justify-content: center; gap: 14px;
  padding: 12px 14px;
  background: #f8f9fc;
  border: 1px solid #e8ecf4;
  border-radius: 8px;
  margin-top: 18px;
}
.trust-item { display: flex; align-items: center; gap: 5px; font-size: 11px; color: #7a8ba5; font-weight: 500; }
.trust-item i { color: #16a34a; font-size: 10px; }
.trust-sep { width: 1px; height: 14px; background: #e8ecf4; }

.form-footer {
  margin-top: 20px; text-align: center;
  font-size: 11.5px; color: #a1b4cc;
}
.form-footer a { color: #7a8ba5; text-decoration: none; }
.form-footer a:hover { color: #2a3142; }

#resetPasswordForm { display: none; }

/* ── RESPONSIVE ── */
@media (max-width: 960px) {
  .page-main { grid-template-columns: 1fr; }
  .left-panel { display: none; }
  .right-panel { border-left: none; min-height: calc(100vh - 60px); }
}
</style>
</head>
<body>

<!-- ══ HEADER ══ -->
<header>
  <a href="/" class="logo-wrap  gap-2">
    <img src="../IN-LOGO.png" alt="Ionoxe Tech Solutions">
       <span style="font-family:'IBM Plex Sans',sans-serif; font-weight:700; color:#1a1f2e;">
    IONOXE <span style="color:#16a34a;">TECH</span>
</span>
  </a>
  <div class="header-right">
    <span>Need help?</span>
    <a href="tel:+919603029971">+91 96030 29971</a>
  </div>
</header>

<div class="page-main">

  <!-- ══ LEFT PANEL ══ -->
  <div class="left-panel">
    <div class="left-blob2"></div>

    <div class="left-content">
      <div class="eyebrow-tag">
        <span class="eyebrow-dot"></span>
        Student Learning Portal
      </div>

      <h1 class="hero-heading">
        Your <span class="accent-orange">Career</span><br>
        Starts Here.<br>
        <span class="accent-green">Learn. Build. Grow.</span>
      </h1>

      <p class="hero-sub">
        Access live classes, track your progress, submit projects, and connect with expert mentors — all in one platform built for professionals.
      </p>

      <div class="stats-grid">
        <div class="stat-cell">
          <div class="stat-val orange">2.4K+</div>
          <div class="stat-lbl">Active Students</div>
        </div>
        <div class="stat-cell">
          <div class="stat-val green">98%</div>
          <div class="stat-lbl">Completion</div>
        </div>
        <div class="stat-cell">
          <div class="stat-val cyan">50+</div>
          <div class="stat-lbl">Live Courses</div>
        </div>
      </div>

      <div class="feature-list">
        <div class="feature-item">
          <span class="feat-icon orange"><i class="fa-solid fa-video"></i></span>
          Live &amp; recorded classes with expert instructors
        </div>
        <div class="feature-item">
          <span class="feat-icon green"><i class="fa-solid fa-chart-line"></i></span>
          Real-time progress tracking &amp; analytics
        </div>
        <div class="feature-item">
          <span class="feat-icon cyan"><i class="fa-solid fa-certificate"></i></span>
          Industry-recognised certificates
        </div>
        <div class="feature-item">
          <span class="feat-icon purple"><i class="fa-solid fa-headset"></i></span>
          Dedicated mentor support &amp; career guidance
        </div>
      </div>
    </div>

    <div class="left-footer">
      &copy; 2025 Ionoxe Tech Solutions &nbsp;&middot;&nbsp;
      <a href="#">Privacy</a> &nbsp;&middot;&nbsp; <a href="#">Terms</a>
    </div>
  </div>

  <!-- ══ RIGHT PANEL ══ -->
  <div class="right-panel">
    <div class="login-box">

      <?php if (!empty($_SESSION['error'])): ?>
        <div class="alert alert-error">
          <i class="fa-solid fa-circle-exclamation" style="margin-top:1px;flex-shrink:0"></i>
          <?= htmlspecialchars($_SESSION['error']); ?>
        </div>
        <?php unset($_SESSION['error']); ?>
      <?php endif; ?>

      <?php if (!empty($_SESSION['message'])): ?>
        <div class="alert alert-success">
          <i class="fa-solid fa-circle-check" style="margin-top:1px;flex-shrink:0"></i>
          <?= htmlspecialchars($_SESSION['message']); ?>
        </div>
        <?php unset($_SESSION['message']); ?>
      <?php endif; ?>

      <!-- LOGIN FORM -->
      <form method="POST" id="loginForm">
        <div class="form-header">
          <p class="form-eyebrow">Student Access</p>
          <h2 class="form-title">Sign In</h2>
          <p class="form-sub">Welcome back — enter your credentials below.</p>
        </div>

        <div class="form-group">
          <label class="form-label" for="email">Email Address</label>
          <div class="input-wrap">
            <i class="fa-solid fa-envelope input-icon"></i>
            <input type="email" name="email" id="email" class="form-input"
              placeholder="you@example.com" required autocomplete="email"/>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <div class="input-wrap">
            <i class="fa-solid fa-lock input-icon"></i>
            <input type="password" name="password" id="password" class="form-input"
              placeholder="Enter your password" required autocomplete="current-password"/>
            <button type="button" class="pwd-toggle" id="togglePwd" aria-label="Toggle visibility">
              <i class="fa-solid fa-eye" id="eye-show"></i>
              <i class="fa-solid fa-eye-slash" id="eye-hide" style="display:none"></i>
            </button>
          </div>
          <div class="form-row">
            <a href="#" class="forgot-link" id="forgotPasswordLink">Forgot password?</a>
          </div>
        </div>

        <button type="submit" class="btn-primary">
          Access Dashboard &nbsp;<i class="fa-solid fa-arrow-right" style="font-size:11px"></i>
        </button>

        <div class="trust-strip">
          <div class="trust-item"><i class="fa-solid fa-shield-halved"></i> Secure Login</div>
          <div class="trust-sep"></div>
          <div class="trust-item"><i class="fa-solid fa-lock"></i> Encrypted</div>
          <div class="trust-sep"></div>
          <div class="trust-item"><i class="fa-solid fa-circle-check"></i> Verified</div>
        </div>
      </form>

      <!-- RESET FORM -->
      <form method="POST" id="resetPasswordForm">
        <div class="form-header">
          <p class="form-eyebrow">Account Recovery</p>
          <h2 class="form-title">Reset Password</h2>
          <p class="form-sub">Enter your registered email — we'll send a secure reset link.</p>
        </div>

        <div class="form-group">
          <label class="form-label" for="reset_email">Registered Email</label>
          <div class="input-wrap">
            <i class="fa-solid fa-envelope input-icon"></i>
            <input type="email" name="reset_email" id="reset_email" class="form-input"
              placeholder="you@example.com" required/>
          </div>
        </div>

        <button type="submit" class="btn-reset-send">
          <i class="fa-solid fa-paper-plane" style="font-size:11px"></i> Send Reset Link
        </button>
        <button type="button" id="backToLogin" class="btn-back">
          <i class="fa-solid fa-arrow-left" style="font-size:11px"></i> &nbsp;Back to Sign In
        </button>
      </form>

      <div class="form-footer">
        Powered by <strong style="color:#536275">Ionoxe Tech Solutions</strong>
        &nbsp;&middot;&nbsp; <a href="#">Support</a> &nbsp;&middot;&nbsp; <a href="#">Help</a>
      </div>

    </div>
  </div>

</div>

<script>
const loginForm  = document.getElementById('loginForm');
const resetForm  = document.getElementById('resetPasswordForm');
const forgotLink = document.getElementById('forgotPasswordLink');
const backLink   = document.getElementById('backToLogin');
const pwdInput   = document.getElementById('password');
const togglePwd  = document.getElementById('togglePwd');
const eyeShow    = document.getElementById('eye-show');
const eyeHide    = document.getElementById('eye-hide');

forgotLink.addEventListener('click', (e) => {
    e.preventDefault();
    loginForm.style.display = 'none';
    resetForm.style.display = 'block';
});
backLink.addEventListener('click', () => {
    resetForm.style.display = 'none';
    loginForm.style.display = 'block';
});
togglePwd.addEventListener('click', () => {
    const isText = pwdInput.type === 'text';
    pwdInput.type = isText ? 'password' : 'text';
    eyeShow.style.display = isText ? 'inline' : 'none';
    eyeHide.style.display = isText ? 'none' : 'inline';
});
</script>
</body>
</html>