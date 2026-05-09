<?php
/**
 * TeamUp – Logout
 */
require_once __DIR__ . '/../config/app.php';

startSession();

if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../config/db.php';
    logActivity($_SESSION['user_id'], 'logout', 'User logged out');
}

// Destroy session completely
session_unset();
session_destroy();

// Redirect to login
header('Location: ../index.php');
exit;