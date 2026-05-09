<?php
/**
 * TeamUp – Dashboard
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/app.php';

requireLogin();

$db      = getDB();
$user    = currentUser();
$pageTitle = 'Dashboard';

// ── Fetch summary stats depending on role ──────────────────
if ($user['role'] === 'student') {

    // Projects assigned to groups this student is in
    $stmt = $db->prepare('
        SELECT COUNT(DISTINCT p.id) AS cnt
        FROM projects p
        JOIN groups g    ON g.project_id = p.id
        JOIN group_members gm ON gm.group_id = g.id
        WHERE gm.user_id = ?');
    $stmt->execute([$user['id']]);
    $totalProjects = $stmt->fetchColumn();

    // Groups this student is in
    $stmt = $db->prepare('SELECT COUNT(*) AS cnt FROM group_members WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    $totalGroups = $stmt->fetchColumn();

    // Mutual matches
    $stmt = $db->prepare('
        SELECT COUNT(*) AS cnt
        FROM matches m1
        JOIN matches m2 ON m1.from_user = m2.to_user AND m1.to_user = m2.from_user
        WHERE m1.from_user = ? AND m1.status = "interested" AND m2.status = "interested"');
    $stmt->execute([$user['id']]);
    $totalMatches = $stmt->fetchColumn();

    // Recent activity
    $stmt = $db->prepare('SELECT action, details, logged_at FROM activity_log WHERE user_id = ? ORDER BY logged_at DESC LIMIT 5');
    $stmt->execute([$user['id']]);
    $recentActivity = $stmt->fetchAll();

} elseif ($user['role'] === 'instructor') {
    $stmt = $db->prepare('SELECT COUNT(*) FROM projects WHERE instructor_id = ?');
    $stmt->execute([$user['id']]);
    $totalProjects = $stmt->fetchColumn();

    $stmt = $db->prepare('SELECT COUNT(*) FROM groups g JOIN projects p ON g.project_id = p.id WHERE p.instructor_id = ?');
    $stmt->execute([$user['id']]);
    $totalGroups = $stmt->fetchColumn();
    $totalMatches = '-';

    $stmt = $db->prepare('SELECT action, details, logged_at FROM activity_log WHERE user_id = ? ORDER BY logged_at DESC LIMIT 5');
    $stmt->execute([$user['id']]);
    $recentActivity = $stmt->fetchAll();

} else {
    // Admin
    $totalProjects = $db->query('SELECT COUNT(*) FROM projects')->fetchColumn();
    $totalGroups   = $db->query('SELECT COUNT(*) FROM `groups`')->fetchColumn();
    $stmt = $db->query('SELECT COUNT(*) FROM matches m1 JOIN matches m2 ON m1.from_user=m2.to_user AND m1.to_user=m2.from_user WHERE m1.status="interested" AND m2.status="interested"');
    $totalMatches  = $stmt->fetchColumn() / 2; // divide by 2 (both directions counted)
    $recentActivity = $db->query('SELECT al.action, al.details, al.logged_at, u.full_name FROM activity_log al LEFT JOIN users u ON al.user_id=u.id ORDER BY logged_at DESC LIMIT 10')->fetchAll();
}

// ── Profile completeness alert (students) ──────────────────
$profileComplete = true;
if ($user['role'] === 'student') {
    $stmt = $db->prepare('SELECT major, preferred_role FROM profiles WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    $profile = $stmt->fetch();
    if (!$profile || empty($profile['major']) || empty($profile['preferred_role'])) {
        $profileComplete = false;
    }
    $stmt = $db->prepare('SELECT COUNT(*) FROM skills WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    if ($stmt->fetchColumn() == 0) $profileComplete = false;
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-header flex-between">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="page-sub">Welcome back, <?= sanitize($user['name']) ?> 👋</p>
    </div>
    <?php if ($user['role'] === 'student'): ?>
    <a href="pages/profile.php" class="btn btn-outline">My Profile</a>
    <?php endif; ?>
</div>

<?php if (!$profileComplete && $user['role'] === 'student'): ?>
<div style="background:#fef3c7;border:1px solid #fcd34d;border-radius:10px;padding:14px 18px;margin-bottom:24px;display:flex;align-items:center;gap:12px;">
    <span style="font-size:1.3rem;">⚠️</span>
    <div>
        <strong>Complete your profile</strong> to get better matches!
        <a href="pages/edit_profile.php" style="color:var(--orange);font-weight:700;margin-left:6px;">Edit Profile →</a>
    </div>
</div>
<?php endif; ?>

<!-- ── Stats ── -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-number"><?= $totalProjects ?></div>
        <div class="stat-label"><?= $user['role'] === 'instructor' ? 'Projects Created' : 'Projects Assigned' ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-number"><?= $totalGroups ?></div>
        <div class="stat-label">Groups Joined</div>
    </div>
    <div class="stat-card">
        <div class="stat-number"><?= $totalMatches ?></div>
        <div class="stat-label">Matches Found</div>
    </div>
</div>

<!-- ── Quick Actions ── -->
<?php if ($user['role'] === 'student'): ?>
<div class="action-grid">
    <a href="pages/find_members.php" class="action-btn action-red">🔍 Find Project Members</a>
    <a href="pages/groups.php"       class="action-btn action-orange">👥 View Groups</a>
    <a href="pages/matches.php"      class="action-btn action-orange">💚 View Matches</a>
    <a href="pages/profile.php"      class="action-btn action-red">👤 My Profile</a>
</div>

<?php elseif ($user['role'] === 'instructor'): ?>
<div class="action-grid">
    <a href="pages/instructor.php"        class="action-btn action-red">📋 My Projects</a>
    <a href="pages/instructor.php?action=create" class="action-btn action-orange">➕ Create Project</a>
</div>

<?php else: /* admin */ ?>
<div class="action-grid">
    <a href="pages/admin.php"             class="action-btn action-red">🛠️ Admin Panel</a>
    <a href="pages/admin.php?tab=users"   class="action-btn action-orange">👤 Manage Users</a>
    <a href="pages/admin.php?tab=logs"    class="action-btn action-orange">📊 Activity Logs</a>
    <a href="pages/admin.php?tab=projects" class="action-btn action-red">📁 All Projects</a>
</div>
<?php endif; ?>

<!-- ── Recent Activity ── -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">📋 Recent Activity</h2>
    </div>
    <?php if (!empty($recentActivity)): ?>
    <ul style="list-style:none;padding:0;">
        <?php foreach ($recentActivity as $log): ?>
        <li style="padding:10px 0;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
            <span style="font-size:0.9rem;">
                <?php if ($user['role'] === 'admin' && isset($log['full_name'])): ?>
                    <strong><?= sanitize($log['full_name'] ?? 'System') ?></strong> –
                <?php endif; ?>
                <?= sanitize(ucfirst($log['action'])) ?>
                <?php if (!empty($log['details'])): ?>
                    <span class="text-muted">· <?= sanitize($log['details']) ?></span>
                <?php endif; ?>
            </span>
            <span style="font-size:0.78rem;color:var(--text-muted);white-space:nowrap;margin-left:12px;">
                <?= date('M j, g:i a', strtotime($log['logged_at'])) ?>
            </span>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <div class="empty-state">
        <div class="empty-state-icon">📭</div>
        <div class="empty-state-text">No recent activity yet.</div>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
