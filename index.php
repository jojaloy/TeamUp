<?php
/**
 * TeamUp – Login / Register page  (index.php)
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/app.php';

startSession();

// Redirect already-logged-in users
if (isLoggedIn()) {
    redirect('dashboard.php');
}

$errors = [];
$mode   = $_GET['mode'] ?? 'login';  // login | register

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = getDB();

    if (isset($_POST['action']) && $_POST['action'] === 'login') {
        // ── LOGIN ──
        $studentId = trim($_POST['student_id'] ?? '');
        $password  = $_POST['password'] ?? '';

        if (empty($studentId)) $errors[] = 'Student ID is required.';
        if (empty($password))  $errors[] = 'Password is required.';

        if (empty($errors)) {
            $stmt = $db->prepare('SELECT id, full_name, password, role, is_active FROM users WHERE student_id = ?');
            $stmt->execute([$studentId]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password'])) {
                $errors[] = 'Invalid Student ID or password.';
            } elseif (!$user['is_active']) {
                $errors[] = 'Your account has been deactivated. Please contact admin.';
            } else {
                // Successful login – set session
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['role'];
                logActivity($user['id'], 'login', 'User logged in');
                redirect('dashboard.php');
            }
        }
        $mode = 'login';

    } elseif (isset($_POST['action']) && $_POST['action'] === 'register') {
        // ── REGISTER ──
        $fullName  = trim($_POST['full_name']  ?? '');
        $studentId = trim($_POST['student_id'] ?? '');
        $email     = trim($_POST['email']      ?? '');
        $password  = $_POST['password']  ?? '';
        $confirm   = $_POST['confirm_pw'] ?? '';

        if (empty($fullName))  $errors[] = 'Full name is required.';
        if (empty($studentId)) $errors[] = 'Student ID is required.';
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
        if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
        if ($password !== $confirm) $errors[] = 'Passwords do not match.';

        if (empty($errors)) {
            // Check uniqueness
            $stmt = $db->prepare('SELECT id FROM users WHERE student_id = ? OR email = ?');
            $stmt->execute([$studentId, $email]);
            if ($stmt->fetch()) {
                $errors[] = 'Student ID or email is already registered.';
            } else {
                // Insert user
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $db->prepare('INSERT INTO users (student_id, full_name, email, password, role) VALUES (?, ?, ?, ?, "student")');
                $stmt->execute([$studentId, $fullName, $email, $hash]);
                $newId = $db->lastInsertId();

                // Create empty profile
                $db->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$newId]);

                logActivity($newId, 'register', 'New student account created');
                setFlash('success', 'Account created! Please log in.');
                redirect('index.php');
            }
        }
        $mode = 'register';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TeamUp – Login</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<?php $flash = getFlash(); if ($flash): ?>
<div class="flash flash-<?= $flash['type'] ?>">
    <?= sanitize($flash['message']) ?>
    <button class="flash-close" onclick="this.parentElement.remove()">×</button>
</div>
<?php endif; ?>

<div class="login-wrap">
    <div class="login-box">
        <!-- Logo -->
        <div class="login-logo">&#9651;</div>
        <div class="login-title">TeamUp</div>
        <div class="login-tagline">CIT-U Group Matcher</div>

        <!-- Error messages -->
        <?php if (!empty($errors)): ?>
        <div style="background:#fee2e2;border-radius:8px;padding:12px;margin-bottom:16px;text-align:left;">
            <?php foreach ($errors as $e): ?>
                <p style="color:#7f1d1d;font-size:0.85rem;margin:2px 0;">• <?= sanitize($e) ?></p>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ── LOGIN FORM ── -->
        <?php if ($mode === 'login'): ?>
        <form method="POST" action="index.php">
            <input type="hidden" name="action" value="login">
            <div class="form-group" style="text-align:left;">
                <label class="form-label">Student ID Number</label>
                <input type="text" name="student_id" class="form-control"
                       placeholder="Enter your Student ID (e.g. 2021-00123)"
                       value="<?= sanitize($_POST['student_id'] ?? '') ?>">
            </div>
            <div class="form-group" style="text-align:left;">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" placeholder="Enter your password">
            </div>
            <div style="display:flex;gap:12px;margin-top:8px;">
                <button type="submit" class="btn btn-red btn-block btn-lg">Login</button>
                <a href="index.php?mode=register" class="btn btn-orange btn-block btn-lg">Register</a>
            </div>
        </form>

        <!-- ── REGISTER FORM ── -->
        <?php else: ?>
        <form method="POST" action="index.php?mode=register">
            <input type="hidden" name="action" value="register">
            <div class="form-group" style="text-align:left;">
                <label class="form-label">Full Name</label>
                <input type="text" name="full_name" class="form-control" placeholder="Your full name"
                       value="<?= sanitize($_POST['full_name'] ?? '') ?>">
            </div>
            <div class="form-group" style="text-align:left;">
                <label class="form-label">Student ID Number</label>
                <input type="text" name="student_id" class="form-control" placeholder="e.g. 2024-00123"
                       value="<?= sanitize($_POST['student_id'] ?? '') ?>">
            </div>
            <div class="form-group" style="text-align:left;">
                <label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-control" placeholder="your@email.edu"
                       value="<?= sanitize($_POST['email'] ?? '') ?>">
            </div>
            <div class="form-group" style="text-align:left;">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" placeholder="Min. 6 characters">
            </div>
            <div class="form-group" style="text-align:left;">
                <label class="form-label">Confirm Password</label>
                <input type="password" name="confirm_pw" class="form-control" placeholder="Repeat password">
            </div>
            <div style="display:flex;gap:12px;margin-top:8px;">
                <button type="submit" class="btn btn-orange btn-block btn-lg">Create Account</button>
                <a href="index.php" class="btn btn-outline btn-block btn-lg">Back to Login</a>
            </div>
        </form>
        <?php endif; ?>

        <p style="margin-top:20px;font-size:0.75rem;color:#9ca3af;">
            Demo logins: Student <strong>2021-00101</strong> · Instructor <strong>INST-001</strong> · Admin <strong>ADMIN-001</strong><br>
            Password for all: <strong>password</strong>
        </p>
    </div>
</div>
</body>
</html>
