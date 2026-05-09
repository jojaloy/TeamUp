<?php
/**
 * TeamUp – Group Detail Page
 * Shows all members, their roles, and group info.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();

$db     = getDB();
$me     = currentUser();
$gid    = (int)($_GET['id'] ?? 0);
$pageTitle = 'Group Detail';

if (!$gid) redirect('groups.php');

// Fetch group
$stmt = $db->prepare('
    SELECT g.*, p.title AS project_title, p.description AS project_desc,
           p.deadline, p.max_size, u.full_name AS creator_name
    FROM groups g
    JOIN projects p ON g.project_id = p.id
    JOIN users   u  ON g.created_by = u.id
    WHERE g.id = ?');
$stmt->execute([$gid]);
$group = $stmt->fetch();

if (!$group) {
    setFlash('error', 'Group not found.');
    redirect('groups.php');
}

// Members
$stmt = $db->prepare('
    SELECT gm.role, gm.joined_at, u.id, u.full_name, u.student_id,
           p.major, p.year_level, p.preferred_role
    FROM group_members gm
    JOIN users   u ON gm.user_id = u.id
    LEFT JOIN profiles p ON p.user_id = u.id
    WHERE gm.group_id = ?
    ORDER BY gm.joined_at ASC');
$stmt->execute([$gid]);
$members = $stmt->fetchAll();

$isMember = in_array($me['id'], array_column($members, 'id'));

// ── Change role (for own membership) ────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'change_role' && $isMember) {
        $newRole = trim($_POST['role'] ?? 'Member');
        $validRoles = ['Leader','Developer','Designer','Analyst','QA','Member'];
        if (in_array($newRole, $validRoles)) {
            $db->prepare('UPDATE group_members SET role = ? WHERE group_id = ? AND user_id = ?')
               ->execute([$newRole, $gid, $me['id']]);
            setFlash('success', 'Role updated!');
        }
        redirect("group_detail.php?id=$gid");
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="flex-between mb-16">
    <a href="groups.php" class="btn btn-ghost">← Back to Groups</a>
    <?php if ($isMember): ?>
    <form method="POST" action="groups.php" onsubmit="return confirmAction('Are you sure you want to leave this group?')">
        <input type="hidden" name="action"   value="leave">
        <input type="hidden" name="group_id" value="<?= $gid ?>">
        <button type="submit" class="btn btn-danger btn-sm">Leave Group</button>
    </form>
    <?php endif; ?>
</div>

<!-- Group Header Card -->
<div class="card mb-24">
    <div class="flex-between">
        <div>
            <h1 style="font-size:1.5rem;font-weight:800;color:var(--red);"><?= sanitize($group['group_name']) ?></h1>
            <p style="color:var(--text-muted);margin-top:4px;">📁 <?= sanitize($group['project_title']) ?></p>
        </div>
        <div style="text-align:right;">
            <div class="stat-number" style="font-size:1.6rem;"><?= count($members) ?>/<?= $group['max_size'] ?></div>
            <div class="stat-label">Members</div>
        </div>
    </div>
    <?php if ($group['project_desc']): ?>
    <p style="margin-top:14px;font-size:0.9rem;color:var(--text);"><?= sanitize($group['project_desc']) ?></p>
    <?php endif; ?>
    <div style="margin-top:12px;display:flex;gap:16px;flex-wrap:wrap;font-size:0.85rem;color:var(--text-muted);">
        <?php if ($group['deadline']): ?>
        <span>📅 Deadline: <strong><?= date('M j, Y', strtotime($group['deadline'])) ?></strong></span>
        <?php endif; ?>
        <span>👤 Created by: <strong><?= sanitize($group['creator_name']) ?></strong></span>
    </div>

    <?php if ($isMember): ?>
    <!-- Change my role -->
    <form method="POST" action="group_detail.php?id=<?= $gid ?>" style="display:flex;gap:10px;align-items:flex-end;margin-top:16px;padding-top:16px;border-top:1px solid var(--border);">
        <input type="hidden" name="action" value="change_role">
        <div class="form-group" style="margin:0;flex:1;max-width:200px;">
            <label class="form-label">My Role in this Group</label>
            <select name="role" class="form-control">
                <?php foreach (['Leader','Developer','Designer','Analyst','QA','Member'] as $r):
                    $current = '';
                    foreach ($members as $m) { if ($m['id'] == $me['id']) { $current = $m['role']; break; } }
                ?>
                <option value="<?= $r ?>" <?= $current === $r ? 'selected' : '' ?>><?= $r ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-orange btn-sm">Update Role</button>
    </form>
    <?php endif; ?>
</div>

<!-- Members List -->
<div class="card">
    <h2 class="card-title mb-16">👥 Group Members</h2>
    <?php foreach ($members as $m):
        $initials = strtoupper(implode('', array_map(fn($w) => $w[0], array_slice(explode(' ', $m['full_name']), 0, 2))));
    ?>
    <div style="display:flex;align-items:center;gap:14px;padding:14px 0;border-bottom:1px solid var(--border);">
        <div class="avatar"><?= $initials ?></div>
        <div style="flex:1;">
            <div style="font-weight:600;">
                <a href="profile.php?id=<?= $m['id'] ?>" style="color:inherit;"><?= sanitize($m['full_name']) ?></a>
                <?php if ($m['id'] == $me['id']): ?>
                <span class="badge badge-blue" style="margin-left:6px;">You</span>
                <?php endif; ?>
            </div>
            <div style="font-size:0.82rem;color:var(--text-muted);">
                <?= sanitize($m['major'] ?: 'No major') ?>
                <?= $m['year_level'] ? '· ' . sanitize($m['year_level']) : '' ?>
                · Joined <?= date('M j', strtotime($m['joined_at'])) ?>
            </div>
        </div>
        <span class="badge badge-orange"><?= sanitize($m['role']) ?></span>
    </div>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
