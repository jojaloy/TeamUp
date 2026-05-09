<?php
/**
 * TeamUp – Match Action Handler
 * Processes Interested / Maybe / Not Interested button clicks.
 * POST: to_user, status, redirect (URL to go back to)
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();
if (currentUser()['role'] !== 'student') redirect('dashboard.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('find_members.php');
}

$db      = getDB();
$me      = currentUser();
$toUser  = (int)($_POST['to_user'] ?? 0);
$status  = $_POST['status'] ?? '';
$backUrl = $_POST['redirect'] ?? 'find_members.php';

$allowed = ['interested', 'maybe', 'not_interested'];

if (!$toUser || !in_array($status, $allowed)) {
    setFlash('error', 'Invalid action.');
    redirect($backUrl);
}

// Cannot mark yourself
if ($toUser === $me['id']) {
    setFlash('error', 'You cannot mark interest in yourself.');
    redirect($backUrl);
}

// Verify target is a student
$stmt = $db->prepare('SELECT id FROM users WHERE id = ? AND role = "student"');
$stmt->execute([$toUser]);
if (!$stmt->fetch()) {
    setFlash('error', 'Target user not found.');
    redirect($backUrl);
}

// UPSERT match record
$db->prepare('
    INSERT INTO matches (from_user, to_user, status)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE status = VALUES(status), created_at = CURRENT_TIMESTAMP')
    ->execute([$me['id'], $toUser, $status]);

// Check for mutual match
if ($status === 'interested') {
    $stmt = $db->prepare('
        SELECT id FROM matches
        WHERE from_user = ? AND to_user = ? AND status = "interested"');
    $stmt->execute([$toUser, $me['id']]);
    if ($stmt->fetch()) {
        setFlash('success', '🎉 It\'s a mutual match! You can now collaborate.');
        logActivity($me['id'], 'mutual_match', "Mutual match with user #$toUser");
    } else {
        setFlash('info', 'Interest marked! Waiting for them to match back.');
    }
} else {
    setFlash('success', 'Interest updated.');
}

logActivity($me['id'], 'match_action', "Marked user #$toUser as '$status'");
redirect($backUrl);
