<?php
/**
 * TeamUp – Page Header / HTML head + nav
 * Include at the top of every authenticated page.
 *
 * @param string $pageTitle  Title shown in <title> tag
 */
require_once __DIR__ . '/../config/app.php';
startSession();

$flash     = getFlash();
$curUser   = currentUser();
$pageTitle = $pageTitle ?? APP_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= sanitize($pageTitle) ?> – <?= APP_NAME ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>

<!-- ── Top Navigation Bar ── -->
<?php if (isLoggedIn()): ?>
<nav class="topnav">
    <div class="nav-brand">
        <span class="nav-logo">&#9651;</span>
        <span class="nav-title"><?= APP_NAME ?></span>
    </div>
    <div class="nav-links">
        <a href="<?= BASE_URL ?>dashboard.php"          class="nav-link">Dashboard</a>
        <?php if ($curUser['role'] === 'student'): ?>
        <a href="<?= BASE_URL ?>pages/find_members.php"  class="nav-link">Find Members</a>
        <a href="<?= BASE_URL ?>pages/groups.php"        class="nav-link">Groups</a>
        <a href="<?= BASE_URL ?>pages/matches.php"       class="nav-link">Matches</a>
        <a href="<?= BASE_URL ?>pages/profile.php"       class="nav-link">Profile</a>
        <?php elseif ($curUser['role'] === 'instructor'): ?>
        <a href="<?= BASE_URL ?>pages/instructor.php"    class="nav-link">My Projects</a>
        <?php elseif ($curUser['role'] === 'admin'): ?>
        <a href="<?= BASE_URL ?>pages/admin.php"         class="nav-link">Admin Panel</a>
        <?php endif; ?>
    </div>
    <div class="nav-right">
        <span class="nav-username">👤 <?= sanitize($curUser['name']) ?></span>
        <a href="<?= BASE_URL ?>pages/logout.php" class="btn btn-sm btn-outline">Logout</a>
    </div>
</nav>
<?php endif; ?>

<!-- ── Flash Message ── -->
<?php if ($flash): ?>
<div class="flash flash-<?= sanitize($flash['type']) ?>">
    <?= sanitize($flash['message']) ?>
    <button class="flash-close" onclick="this.parentElement.remove()">×</button>
</div>
<?php endif; ?>

<main class="main-content">
