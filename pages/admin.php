<?php
/**
 * TeamUp – Admin Panel
 * Manage users, view logs, monitor system.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();
requireRole('admin');

$db  = getDB();
$me  = currentUser();
$tab = $_GET['tab'] ?? 'overview';
$pageTitle = 'Admin Panel';

// ── Actions ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    // Toggle user active status
    if ($act === 'toggle_user') {
        $uid     = (int)$_POST['user_id'];
        $active  = (int)$_POST['is_active'];
        if ($uid !== $me['id']) { // Prevent admin from deactivating themselves
            $db->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active, $uid]);
            setFlash('success', 'User status updated.');
        }
        redirect('pages/admin.php?tab=users');
    }

    // Delete user
    if ($act === 'delete_user') {
        $uid = (int)$_POST['user_id'];
        if ($uid !== $me['id']) {
            $db->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
            setFlash('success', 'User deleted.');
        }
        redirect('pages/admin.php?tab=users');
    }

    // Create user
    if ($act === 'create_user') {
        $fullName  = trim($_POST['full_name']  ?? '');
        $studentId = trim($_POST['student_id'] ?? '');
        $email     = trim($_POST['email']      ?? '');
        $role      = $_POST['role'] ?? 'student';
        $password  = $_POST['password'] ?? 'password';

        if ($fullName && $studentId && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $db->prepare('INSERT INTO users (student_id, full_name, email, password, role) VALUES (?, ?, ?, ?, ?)')
               ->execute([$studentId, $fullName, $email, $hash, $role]);
            $nid = $db->lastInsertId();
            $db->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$nid]);
            setFlash('success', "User '$fullName' created.");
        } else {
            setFlash('error', 'Please fill all required fields with valid data.');
        }
        redirect('pages/admin.php?tab=users');
    }
}

// ── System Overview ──────────────────────────────────────────
$stats = [
    'total_users'     => $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'total_students'  => $db->query('SELECT COUNT(*) FROM users WHERE role="student"')->fetchColumn(),
    'total_projects'  => $db->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
    'total_groups'    => $db->query('SELECT COUNT(*) FROM `groups`')->fetchColumn(),
    'total_matches'   => $db->query('SELECT COUNT(*) FROM matches WHERE status="interested"')->fetchColumn(),
    'mutual_matches'  => (int)($db->query('SELECT COUNT(*) FROM matches m1 JOIN matches m2 ON m1.from_user=m2.to_user AND m1.to_user=m2.from_user WHERE m1.status="interested" AND m2.status="interested"')->fetchColumn() / 2),
    'total_ratings'   => $db->query('SELECT COUNT(*) FROM ratings')->fetchColumn(),
];

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1 class="page-title">🛠️ Admin Panel</h1>
    <p class="page-sub">System overview and user management.</p>
</div>

<!-- Tab Nav -->
<div style="display:flex;gap:4px;margin-bottom:24px;border-bottom:2px solid var(--border);padding-bottom:0;">
    <?php foreach (['overview'=>'📊 Overview','users'=>'👤 Users','projects'=>'📁 Projects','logs'=>'📋 Activity Logs'] as $t => $label): ?>
    <a href="admin.php?tab=<?= $t ?>"
       style="padding:10px 18px;font-size:0.9rem;font-weight:600;border-radius:8px 8px 0 0;margin-bottom:-2px;border:2px solid <?= $tab===$t ? 'var(--border) var(--border) var(--card-bg)' : 'transparent' ?>;background:<?= $tab===$t ? 'var(--card-bg)' : 'transparent' ?>;color:<?= $tab===$t ? 'var(--red)' : 'var(--text-muted)' ?>;">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- ── OVERVIEW TAB ── -->
<?php if ($tab === 'overview'): ?>
<div class="stats-grid" style="grid-template-columns:repeat(3,1fr);">
    <?php $labels = ['total_users'=>'Total Users','total_students'=>'Students','total_projects'=>'Projects','total_groups'=>'Groups','mutual_matches'=>'Mutual Matches','total_ratings'=>'Ratings']; ?>
    <?php foreach ($labels as $key => $label): ?>
    <div class="stat-card"><div class="stat-number"><?= $stats[$key] ?></div><div class="stat-label"><?= $label ?></div></div>
    <?php endforeach; ?>
</div>

<div class="card mt-24">
    <h2 class="card-title mb-16">📊 Quick Stats</h2>
    <div style="display:flex;flex-wrap:wrap;gap:16px;">
        <div style="flex:1;min-width:200px;background:#fef3c7;border-radius:8px;padding:16px;">
            <div style="font-size:1.5rem;font-weight:700;color:#92400e;"><?= round($stats['mutual_matches'] / max($stats['total_students'],1) * 100, 1) ?>%</div>
            <div style="font-size:0.82rem;color:#78350f;">Match Rate per Student</div>
        </div>
        <div style="flex:1;min-width:200px;background:#d1fae5;border-radius:8px;padding:16px;">
            <div style="font-size:1.5rem;font-weight:700;color:#065f46;"><?= $stats['total_groups'] > 0 ? round($db->query('SELECT COUNT(*) FROM group_members')->fetchColumn() / $stats['total_groups'], 1) : 0 ?></div>
            <div style="font-size:0.82rem;color:#064e3b;">Avg Members per Group</div>
        </div>
        <div style="flex:1;min-width:200px;background:#dbeafe;border-radius:8px;padding:16px;">
            <div style="font-size:1.5rem;font-weight:700;color:#1e40af;"><?= $stats['total_ratings'] > 0 ? number_format($db->query('SELECT AVG(score) FROM ratings')->fetchColumn(), 1) : 'N/A' ?></div>
            <div style="font-size:0.82rem;color:#1e3a8a;">Avg Rating Score</div>
        </div>
    </div>
</div>

<!-- ── USERS TAB ── -->
<?php elseif ($tab === 'users'): ?>
<div class="flex-between mb-16">
    <span class="text-muted"><?= $stats['total_users'] ?> total users</span>
    <button class="btn btn-red" onclick="openModal('modal-add-user')">+ Add User</button>
</div>
<div class="card">
    <div class="table-wrap">
    <table>
        <thead><tr>
            <th>ID</th><th>Name</th><th>Student ID</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th>
        </tr></thead>
        <tbody>
        <?php
        $users = $db->query('SELECT * FROM users ORDER BY created_at DESC')->fetchAll();
        foreach ($users as $u):
        ?>
        <tr>
            <td><?= $u['id'] ?></td>
            <td><strong><?= sanitize($u['full_name']) ?></strong></td>
            <td><code><?= sanitize($u['student_id']) ?></code></td>
            <td><?= sanitize($u['email']) ?></td>
            <td><span class="badge <?= $u['role']==='admin' ? 'badge-red' : ($u['role']==='instructor' ? 'badge-blue' : 'badge-orange') ?>"><?= ucfirst($u['role']) ?></span></td>
            <td><span class="badge <?= $u['is_active'] ? 'badge-green' : 'badge-gray' ?>"><?= $u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td style="white-space:nowrap;">
                <?php if ($u['id'] !== $me['id']): ?>
                <form method="POST" action="admin.php?tab=users" style="display:inline;">
                    <input type="hidden" name="action"    value="toggle_user">
                    <input type="hidden" name="user_id"   value="<?= $u['id'] ?>">
                    <input type="hidden" name="is_active" value="<?= $u['is_active'] ? 0 : 1 ?>">
                    <button class="btn btn-sm btn-ghost"><?= $u['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                </form>
                <form method="POST" action="admin.php?tab=users" style="display:inline;"
                      onsubmit="return confirmAction('Permanently delete this user?')">
                    <input type="hidden" name="action"  value="delete_user">
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <button class="btn btn-sm btn-danger">🗑</button>
                </form>
                <?php else: ?>
                <span class="text-muted">(You)</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal-overlay" id="modal-add-user">
    <div class="modal-box">
        <button class="modal-close" onclick="closeModal('modal-add-user')">×</button>
        <h3 class="modal-title">+ Add New User</h3>
        <form method="POST" action="admin.php?tab=users">
            <input type="hidden" name="action" value="create_user">
            <div class="form-group"><label class="form-label">Full Name *</label>
                <input type="text" name="full_name" class="form-control" required></div>
            <div class="form-group"><label class="form-label">Student/Staff ID *</label>
                <input type="text" name="student_id" class="form-control" required></div>
            <div class="form-group"><label class="form-label">Email *</label>
                <input type="email" name="email" class="form-control" required></div>
            <div class="form-group"><label class="form-label">Role</label>
                <select name="role" class="form-control">
                    <option value="student">Student</option>
                    <option value="instructor">Instructor</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
            <div class="form-group"><label class="form-label">Password (default: password)</label>
                <input type="text" name="password" class="form-control" value="password"></div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:12px;">
                <button type="button" class="btn btn-ghost" onclick="closeModal('modal-add-user')">Cancel</button>
                <button type="submit" class="btn btn-red">Create User</button>
            </div>
        </form>
    </div>
</div>

<!-- ── PROJECTS TAB ── -->
<?php elseif ($tab === 'projects'): ?>
<div class="card">
    <div class="table-wrap">
    <table>
        <thead><tr><th>ID</th><th>Title</th><th>Instructor</th><th>Deadline</th><th>Max Size</th><th>Groups</th><th>Status</th></tr></thead>
        <tbody>
        <?php
        $projs = $db->query('
            SELECT p.*, u.full_name AS instructor_name,
                   (SELECT COUNT(*) FROM groups g WHERE g.project_id=p.id) AS gc
            FROM projects p JOIN users u ON p.instructor_id=u.id
            ORDER BY p.created_at DESC')->fetchAll();
        foreach ($projs as $p):
        ?>
        <tr>
            <td><?= $p['id'] ?></td>
            <td><strong><?= sanitize($p['title']) ?></strong></td>
            <td><?= sanitize($p['instructor_name']) ?></td>
            <td><?= $p['deadline'] ? date('M j, Y', strtotime($p['deadline'])) : '–' ?></td>
            <td><?= $p['max_size'] ?></td>
            <td><?= $p['gc'] ?></td>
            <td><span class="badge <?= $p['is_active'] ? 'badge-green' : 'badge-gray' ?>"><?= $p['is_active'] ? 'Active' : 'Inactive' ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- ── LOGS TAB ── -->
<?php elseif ($tab === 'logs'): ?>
<div class="card">
    <div class="table-wrap">
    <table>
        <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
        <tbody>
        <?php
        $logs = $db->query('
            SELECT al.*, u.full_name, u.student_id
            FROM activity_log al
            LEFT JOIN users u ON al.user_id = u.id
            ORDER BY al.logged_at DESC LIMIT 100')->fetchAll();
        foreach ($logs as $l):
        ?>
        <tr>
            <td style="white-space:nowrap;font-size:0.8rem;"><?= date('M j, g:i a', strtotime($l['logged_at'])) ?></td>
            <td><?= sanitize($l['full_name'] ?? 'System') ?></td>
            <td><span class="badge badge-blue"><?= sanitize($l['action']) ?></span></td>
            <td style="font-size:0.82rem;color:var(--text-muted);"><?= sanitize($l['details'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
