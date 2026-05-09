<?php
/**
 * TeamUp – Instructor Panel
 * Create and manage projects.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();
requireRole('instructor');

$db     = getDB();
$me     = currentUser();
$pageTitle = 'Instructor Panel';

// ── Create Project ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $title    = trim($_POST['title']       ?? '');
    $desc     = trim($_POST['description'] ?? '');
    $deadline = trim($_POST['deadline']    ?? '');
    $maxSize  = (int)($_POST['max_size']   ?? 5);
    $errors   = [];

    if (empty($title))    $errors[] = 'Project title is required.';
    if ($maxSize < 2 || $maxSize > 20) $errors[] = 'Max group size must be between 2 and 20.';

    if (empty($errors)) {
        $db->prepare('INSERT INTO projects (instructor_id, title, description, deadline, max_size) VALUES (?, ?, ?, ?, ?)')
           ->execute([$me['id'], $title, $desc, $deadline ?: null, $maxSize]);
        logActivity($me['id'], 'created_project', "Created project: $title");
        setFlash('success', "Project '$title' created!");
        redirect('pages/instructor.php');
    } else {
        foreach ($errors as $e) setFlash('error', $e);
    }
}

// ── Toggle active ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle') {
    $pid    = (int)$_POST['project_id'];
    $active = (int)$_POST['is_active'];
    $db->prepare('UPDATE projects SET is_active = ? WHERE id = ? AND instructor_id = ?')->execute([$active, $pid, $me['id']]);
    setFlash('success', 'Project status updated.');
    redirect('pages/instructor.php');
}

// ── Delete project ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $pid = (int)$_POST['project_id'];
    $db->prepare('DELETE FROM projects WHERE id = ? AND instructor_id = ?')->execute([$pid, $me['id']]);
    logActivity($me['id'], 'deleted_project', "Deleted project #$pid");
    setFlash('success', 'Project deleted.');
    redirect('pages/instructor.php');
}

// ── Fetch my projects ────────────────────────────────────────
$stmt = $db->prepare('
    SELECT p.*,
           (SELECT COUNT(DISTINCT g.id) FROM groups g WHERE g.project_id = p.id) AS group_count,
           (SELECT COUNT(*) FROM group_members gm JOIN groups g ON gm.group_id = g.id WHERE g.project_id = p.id) AS student_count
    FROM projects p
    WHERE p.instructor_id = ?
    ORDER BY p.created_at DESC');
$stmt->execute([$me['id']]);
$projects = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="flex-between mb-16">
    <a href="../dashboard.php" class="btn btn-ghost">← Dashboard</a>
    <button class="btn btn-red" onclick="openModal('modal-create')">+ New Project</button>
</div>

<div class="page-header">
    <h1 class="page-title">📋 My Projects</h1>
    <p class="page-sub">Manage your assigned projects and monitor student groups.</p>
</div>

<!-- ── Projects ── -->
<?php if ($projects): ?>
    <?php foreach ($projects as $p): ?>
    <div class="card mb-16">
        <div class="flex-between">
            <div>
                <div style="font-size:1.1rem;font-weight:700;">
                    <?= sanitize($p['title']) ?>
                    <span class="badge <?= $p['is_active'] ? 'badge-green' : 'badge-gray' ?>" style="margin-left:8px;">
                        <?= $p['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                </div>
                <?php if ($p['description']): ?>
                <p style="font-size:0.87rem;color:var(--text-muted);margin-top:4px;"><?= sanitize($p['description']) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <div style="display:flex;gap:20px;margin-top:12px;flex-wrap:wrap;font-size:0.85rem;color:var(--text-muted);">
            <?php if ($p['deadline']): ?>
            <span>📅 Deadline: <strong><?= date('M j, Y', strtotime($p['deadline'])) ?></strong></span>
            <?php endif; ?>
            <span>👥 Max Group Size: <strong><?= $p['max_size'] ?></strong></span>
            <span>🏠 Groups: <strong><?= $p['group_count'] ?></strong></span>
            <span>🎓 Students Enrolled: <strong><?= $p['student_count'] ?></strong></span>
        </div>
        <div style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap;">
            <a href="project_view.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-orange">View Groups</a>
            <!-- Toggle active/inactive -->
            <form method="POST" action="instructor.php" style="display:inline;">
                <input type="hidden" name="action"     value="toggle">
                <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                <input type="hidden" name="is_active"  value="<?= $p['is_active'] ? 0 : 1 ?>">
                <button type="submit" class="btn btn-sm btn-ghost">
                    <?= $p['is_active'] ? '⏸ Deactivate' : '▶ Activate' ?>
                </button>
            </form>
            <form method="POST" action="instructor.php" style="display:inline;"
                  onsubmit="return confirmAction('Delete this project and all its groups?')">
                <input type="hidden" name="action"     value="delete">
                <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                <button type="submit" class="btn btn-sm btn-danger">🗑 Delete</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
<?php else: ?>
<div class="card"><div class="empty-state">
    <div class="empty-state-icon">📋</div>
    <div class="empty-state-text">No projects yet. Create your first project!</div>
</div></div>
<?php endif; ?>

<!-- ── Create Project Modal ── -->
<div class="modal-overlay" id="modal-create">
    <div class="modal-box">
        <button class="modal-close" onclick="closeModal('modal-create')">×</button>
        <h3 class="modal-title">➕ Create New Project</h3>
        <form method="POST" action="instructor.php">
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label class="form-label">Project Title *</label>
                <input type="text" name="title" class="form-control" placeholder="e.g. E-Commerce Platform" required>
            </div>
            <div class="form-group">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-control" rows="3" placeholder="Describe the project goals..."></textarea>
            </div>
            <div class="grid-2 gap-16">
                <div class="form-group">
                    <label class="form-label">Deadline</label>
                    <input type="date" name="deadline" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Max Group Size *</label>
                    <input type="number" name="max_size" class="form-control" value="5" min="2" max="20" required>
                </div>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px;">
                <button type="button" class="btn btn-ghost" onclick="closeModal('modal-create')">Cancel</button>
                <button type="submit" class="btn btn-red">Create Project</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
