<?php
/**
 * TeamUp – Project View (Instructor)
 * Shows all groups within a project.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();

$db  = getDB();
$me  = currentUser();
$pid = (int)($_GET['id'] ?? 0);
$pageTitle = 'Project View';

$stmt = $db->prepare('SELECT * FROM projects WHERE id = ?');
$stmt->execute([$pid]);
$project = $stmt->fetch();

if (!$project) { setFlash('error', 'Project not found.'); redirect('instructor.php'); }

// Groups with member counts
$stmt = $db->prepare('
    SELECT g.id, g.group_name, g.created_at,
           (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) AS member_count
    FROM groups g
    WHERE g.project_id = ?
    ORDER BY g.created_at');
$stmt->execute([$pid]);
$groups = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<div class="mb-16">
    <a href="instructor.php" class="btn btn-ghost">← Back to Projects</a>
</div>

<div class="page-header">
    <h1 class="page-title"><?= sanitize($project['title']) ?></h1>
    <p class="page-sub">
        Max group size: <?= $project['max_size'] ?>
        <?= $project['deadline'] ? ' · Deadline: ' . date('M j, Y', strtotime($project['deadline'])) : '' ?>
    </p>
</div>

<?php if ($project['description']): ?>
<div class="card mb-24" style="background:#fef3c7;">
    <p><?= sanitize($project['description']) ?></p>
</div>
<?php endif; ?>

<h2 class="section-title">👥 Groups (<?= count($groups) ?>)</h2>

<?php if ($groups): ?>
<?php foreach ($groups as $g): ?>
<div class="card mb-12">
    <div class="flex-between">
        <div>
            <div style="font-weight:700;"><?= sanitize($g['group_name']) ?></div>
            <div class="text-muted">Created <?= date('M j, Y', strtotime($g['created_at'])) ?></div>
        </div>
        <div style="text-align:right;">
            <span class="badge badge-blue">👤 <?= $g['member_count'] ?>/<?= $project['max_size'] ?> members</span>
        </div>
    </div>

    <?php
    // Members of this group
    $mstmt = $db->prepare('
        SELECT gm.role, u.full_name, u.student_id, p.major
        FROM group_members gm
        JOIN users u ON gm.user_id = u.id
        LEFT JOIN profiles p ON p.user_id = u.id
        WHERE gm.group_id = ?');
    $mstmt->execute([$g['id']]);
    $mlist = $mstmt->fetchAll();
    ?>
    <?php if ($mlist): ?>
    <div style="margin-top:12px;display:flex;flex-wrap:wrap;gap:8px;">
        <?php foreach ($mlist as $member): ?>
        <div style="background:var(--bg);border-radius:8px;padding:6px 12px;font-size:0.82rem;">
            <strong><?= sanitize($member['full_name']) ?></strong>
            <span class="badge badge-orange" style="margin-left:4px;"><?= sanitize($member['role']) ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
<?php else: ?>
<div class="card"><div class="empty-state">
    <div class="empty-state-icon">👥</div>
    <div class="empty-state-text">No groups have been created for this project yet.</div>
</div></div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
