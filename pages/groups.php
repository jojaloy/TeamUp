<?php
/**
 * TeamUp – My Groups Page
 * List groups, join, create, leave, and view group details.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();
if (currentUser()['role'] !== 'student') redirect('dashboard.php');

$db     = getDB();
$me     = currentUser();
$pageTitle = 'My Groups';

// ── Actions ──────────────────────────────────────────────────
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Leave a group
if ($action === 'leave' && isset($_POST['group_id'])) {
    $gid = (int)$_POST['group_id'];
    $db->prepare('DELETE FROM group_members WHERE group_id = ? AND user_id = ?')->execute([$gid, $me['id']]);
    logActivity($me['id'], 'left_group', "Left group #$gid");
    setFlash('success', 'You have left the group.');
    redirect('groups.php');
}

// Join a group
if ($action === 'join' && isset($_POST['group_id'])) {
    $gid  = (int)$_POST['group_id'];
    $role = trim($_POST['role'] ?? 'Member');

    // Check max size
    $stmt = $db->prepare('
        SELECT g.id, p.max_size,
               (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) AS member_count
        FROM groups g JOIN projects p ON g.project_id = p.id
        WHERE g.id = ?');
    $stmt->execute([$gid]);
    $group = $stmt->fetch();

    if (!$group) {
        setFlash('error', 'Group not found.');
    } elseif ($group['member_count'] >= $group['max_size']) {
        setFlash('error', 'This group is full.');
    } else {
        $db->prepare('INSERT IGNORE INTO group_members (group_id, user_id, role) VALUES (?, ?, ?)')->execute([$gid, $me['id'], $role]);
        logActivity($me['id'], 'joined_group', "Joined group #$gid as $role");
        setFlash('success', 'You joined the group!');
    }
    redirect('groups.php');
}

// Create a group
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $groupName = trim($_POST['group_name'] ?? '');
    $projectId = (int)($_POST['project_id'] ?? 0);
    $role      = trim($_POST['role'] ?? 'Leader');

    if (empty($groupName) || !$projectId) {
        setFlash('error', 'Group name and project are required.');
    } else {
        $db->prepare('INSERT INTO groups (project_id, group_name, created_by) VALUES (?, ?, ?)')->execute([$projectId, $groupName, $me['id']]);
        $gid = $db->lastInsertId();
        $db->prepare('INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, ?)')->execute([$gid, $me['id'], $role]);
        logActivity($me['id'], 'created_group', "Created group '$groupName'");
        setFlash('success', "Group '$groupName' created!");
    }
    redirect('groups.php');
}

// ── Fetch MY groups ──────────────────────────────────────────
$stmt = $db->prepare('
    SELECT g.id, g.group_name, p.title AS project_title, p.deadline, gm.role,
           (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) AS member_count,
           p.max_size,
           g.created_by
    FROM group_members gm
    JOIN groups   g ON gm.group_id   = g.id
    JOIN projects p ON g.project_id  = p.id
    WHERE gm.user_id = ?
    ORDER BY g.created_at DESC');
$stmt->execute([$me['id']]);
$myGroups = $stmt->fetchAll();

// ── All AVAILABLE groups (not already joined, not full) ──────
$stmt = $db->prepare('
    SELECT g.id, g.group_name, p.title AS project_title, p.max_size, p.deadline,
           (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) AS member_count
    FROM groups g
    JOIN projects p ON g.project_id = p.id
    WHERE g.id NOT IN (
        SELECT group_id FROM group_members WHERE user_id = ?
    )
    ORDER BY g.created_at DESC
    LIMIT 20');
$stmt->execute([$me['id']]);
$availableGroups = $stmt->fetchAll();

// Projects for "Create Group" dropdown
$projects = $db->query('SELECT id, title FROM projects WHERE is_active = 1 ORDER BY title')->fetchAll();

$memberRoles = ['Leader','Developer','Designer','Analyst','QA','Member'];

include __DIR__ . '/../includes/header.php';
?>

<div class="flex-between mb-16">
    <a href="../dashboard.php" class="btn btn-ghost">← Back to Dashboard</a>
    <button class="btn btn-green" onclick="openModal('modal-create')">+ Create New Group</button>
</div>

<div class="page-header">
    <h1 class="page-title">👥 My Groups</h1>
    <p class="page-sub">You are currently an active member of <strong><?= count($myGroups) ?></strong> project team<?= count($myGroups) !== 1 ? 's' : '' ?>.</p>
</div>

<!-- ── My Groups ── -->
<?php if ($myGroups): ?>
    <?php foreach ($myGroups as $g): ?>
    <div class="card group-card">
        <div class="flex-between">
            <div>
                <div class="group-name"><?= sanitize($g['group_name']) ?></div>
                <div class="group-project">📁 <?= sanitize($g['project_title']) ?></div>
            </div>
            <div style="text-align:right;">
                <span class="badge badge-blue"><?= sanitize($g['role']) ?></span>
                <div class="group-meta" style="margin-top:4px;">
                    👤 <?= $g['member_count'] ?>/<?= $g['max_size'] ?> members
                </div>
                <?php if ($g['deadline']): ?>
                <div class="group-meta">📅 Due <?= date('M j, Y', strtotime($g['deadline'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="group-actions">
            <a href="group_detail.php?id=<?= $g['id'] ?>" class="btn btn-sm btn-orange">View Group</a>
            <form method="POST" action="groups.php" style="display:inline;" onsubmit="return confirmAction('Leave this group?')">
                <input type="hidden" name="action"   value="leave">
                <input type="hidden" name="group_id" value="<?= $g['id'] ?>">
                <button type="submit" class="btn btn-sm btn-danger">Leave Group</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
<?php else: ?>
<div class="card mb-24">
    <div class="empty-state">
        <div class="empty-state-icon">👥</div>
        <div class="empty-state-text">You haven't joined any groups yet. Create one or join below!</div>
    </div>
</div>
<?php endif; ?>

<!-- ── Available Groups ── -->
<?php if ($availableGroups): ?>
<div class="page-header mt-24">
    <h2 class="page-title" style="font-size:1.2rem;">🔓 Available Groups to Join</h2>
</div>
<?php foreach ($availableGroups as $g): ?>
<div class="card group-card">
    <div class="flex-between">
        <div>
            <div class="group-name"><?= sanitize($g['group_name']) ?></div>
            <div class="group-project">📁 <?= sanitize($g['project_title']) ?></div>
        </div>
        <div style="text-align:right;">
            <div class="group-meta">👤 <?= $g['member_count'] ?>/<?= $g['max_size'] ?> members</div>
            <?php if ($g['deadline']): ?>
            <div class="group-meta">📅 Due <?= date('M j, Y', strtotime($g['deadline'])) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($g['member_count'] < $g['max_size']): ?>
    <form method="POST" action="groups.php" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-top:12px;">
        <input type="hidden" name="action"   value="join">
        <input type="hidden" name="group_id" value="<?= $g['id'] ?>">
        <div class="form-group" style="margin:0;flex:1;min-width:140px;">
            <label class="form-label" style="font-size:0.78rem;">Join as role</label>
            <select name="role" class="form-control">
                <?php foreach ($memberRoles as $r): ?>
                <option value="<?= $r ?>"><?= $r ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-orange btn-sm">Join Group</button>
    </form>
    <?php else: ?>
    <span class="badge badge-red" style="margin-top:12px;display:inline-block;">Group Full</span>
    <?php endif; ?>
</div>
<?php endforeach; ?>
<?php endif; ?>

<!-- ── Create Group Modal ── -->
<div class="modal-overlay" id="modal-create">
    <div class="modal-box">
        <button class="modal-close" onclick="closeModal('modal-create')">×</button>
        <h3 class="modal-title">+ Create New Group</h3>
        <form method="POST" action="groups.php">
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label class="form-label">Group Name *</label>
                <input type="text" name="group_name" class="form-control" placeholder="e.g. CS Project Team A" required>
            </div>
            <div class="form-group">
                <label class="form-label">Project *</label>
                <select name="project_id" class="form-control" required>
                    <option value="">-- Select a project --</option>
                    <?php foreach ($projects as $proj): ?>
                    <option value="<?= $proj['id'] ?>"><?= sanitize($proj['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Your Role</label>
                <select name="role" class="form-control">
                    <?php foreach ($memberRoles as $r): ?>
                    <option value="<?= $r ?>"><?= $r ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;">
                <button type="button" class="btn btn-ghost" onclick="closeModal('modal-create')">Cancel</button>
                <button type="submit" class="btn btn-green">Create Group</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
