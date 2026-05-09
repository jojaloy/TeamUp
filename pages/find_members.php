<?php
/**
 * TeamUp – Find Project Members
 * Shows student cards with Interested / Maybe / Not Interested buttons.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();
if (currentUser()['role'] !== 'student') redirect('dashboard.php');

$db     = getDB();
$me     = currentUser();
$pageTitle = 'Find Project Members';

// ── Filters ──────────────────────────────────────────────────
$filterMajor = trim($_GET['major'] ?? '');
$filterRole  = trim($_GET['role']  ?? '');
$filterSkill = trim($_GET['skill'] ?? '');

// Build query: all other students + their profile + my interest status
$sql = '
    SELECT u.id, u.full_name, u.student_id,
           p.major, p.year_level, p.gpa, p.preferred_role, p.availability,
           m.status AS my_status
    FROM users u
    LEFT JOIN profiles p ON p.user_id = u.id
    LEFT JOIN matches  m ON m.from_user = ? AND m.to_user = u.id
    WHERE u.id != ? AND u.role = "student" AND u.is_active = 1';

$params = [$me['id'], $me['id']];

if ($filterMajor) {
    $sql .= ' AND p.major LIKE ?';
    $params[] = "%$filterMajor%";
}
if ($filterRole) {
    $sql .= ' AND p.preferred_role = ?';
    $params[] = $filterRole;
}
if ($filterSkill) {
    $sql .= ' AND u.id IN (SELECT user_id FROM skills WHERE skill_name LIKE ?)';
    $params[] = "%$filterSkill%";
}
$sql .= ' ORDER BY u.full_name';

$stmt = $db->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

// Skills per student (map)
$skillMap = [];
if ($students) {
    $ids = implode(',', array_column($students, 'id'));
    $rows = $db->query("SELECT user_id, skill_name, proficiency FROM skills WHERE user_id IN ($ids)")->fetchAll();
    foreach ($rows as $r) {
        $skillMap[$r['user_id']][] = $r;
    }
}

$roles = ['Leader','Developer','Designer','Analyst','QA','Other'];

include __DIR__ . '/../includes/header.php';
?>

<div class="flex-between mb-16">
    <a href="../dashboard.php" class="btn btn-ghost">← Back to Dashboard</a>
</div>

<div class="page-header">
    <h1 class="page-title">🔍 Find Project Members</h1>
    <p class="page-sub">Discover students with skills that complement yours. Mark your interest to start matching!</p>
</div>

<!-- ── Filters ── -->
<div class="card mb-24">
    <form method="GET" action="find_members.php" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
        <div class="form-group" style="flex:1;min-width:160px;margin:0;">
            <label class="form-label">Major</label>
            <input type="text" name="major" class="form-control" placeholder="e.g. Computer Science"
                   value="<?= sanitize($filterMajor) ?>">
        </div>
        <div class="form-group" style="flex:1;min-width:140px;margin:0;">
            <label class="form-label">Preferred Role</label>
            <select name="role" class="form-control">
                <option value="">All Roles</option>
                <?php foreach ($roles as $r): ?>
                <option value="<?= $r ?>" <?= $filterRole === $r ? 'selected' : '' ?>><?= $r ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="flex:1;min-width:140px;margin:0;">
            <label class="form-label">Skill</label>
            <input type="text" name="skill" class="form-control" placeholder="e.g. React"
                   value="<?= sanitize($filterSkill) ?>">
        </div>
        <button type="submit" class="btn btn-red">Search</button>
        <a href="find_members.php" class="btn btn-ghost">Clear</a>
    </form>
</div>

<!-- ── Result count ── -->
<p class="text-muted mb-16">Showing <strong><?= count($students) ?></strong> student<?= count($students) !== 1 ? 's' : '' ?></p>

<!-- ── Student Cards ── -->
<?php if ($students): ?>
<div class="grid-2 gap-16">
<?php foreach ($students as $s):
    $initials = strtoupper(implode('', array_map(fn($w) => $w[0], array_slice(explode(' ', $s['full_name']), 0, 2))));
    $skills   = $skillMap[$s['id']] ?? [];
    $status   = $s['my_status'] ?? null;
?>
<div class="student-card">
    <div class="student-card-header">
        <a href="profile.php?id=<?= $s['id'] ?>" style="text-decoration:none;">
            <div class="avatar"><?= $initials ?></div>
        </a>
        <div class="student-info" style="flex:1;">
            <div class="flex-between">
                <h3>
                    <a href="profile.php?id=<?= $s['id'] ?>" style="color:inherit;text-decoration:none;hover:underline;">
                        <?= sanitize($s['full_name']) ?>
                    </a>
                </h3>
                <?php if ($status): ?>
                <span class="badge <?= $status === 'interested' ? 'badge-green' : ($status === 'maybe' ? 'badge-orange' : 'badge-red') ?>">
                    <?= $status === 'not_interested' ? 'Not Interested' : ucfirst($status) ?>
                </span>
                <?php endif; ?>
            </div>
            <p><?= sanitize($s['major'] ?: 'No major set') ?> · <?= sanitize($s['year_level'] ?: '') ?></p>
            <?php if ($s['preferred_role']): ?>
            <span class="tag tag-role" style="margin-top:4px;display:inline-block;"><?= sanitize($s['preferred_role']) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Skill tags -->
    <?php if ($skills): ?>
    <div>
        <?php foreach (array_slice($skills, 0, 5) as $sk): ?>
        <span class="tag tag-skill"><?= sanitize($sk['skill_name']) ?></span>
        <?php endforeach; ?>
        <?php if (count($skills) > 5): ?>
        <span class="text-muted" style="font-size:0.78rem;">+<?= count($skills)-5 ?> more</span>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($s['availability']): ?>
    <p style="font-size:0.78rem;color:var(--text-muted);">🕐 <?= sanitize($s['availability']) ?></p>
    <?php endif; ?>

    <!-- Interest Buttons -->
    <form method="POST" action="match_action.php" class="student-actions">
        <input type="hidden" name="to_user"  value="<?= $s['id'] ?>">
        <input type="hidden" name="redirect" value="find_members.php<?= http_build_query(array_filter(['major'=>$filterMajor,'role'=>$filterRole,'skill'=>$filterSkill])) ? '?' . http_build_query(array_filter(['major'=>$filterMajor,'role'=>$filterRole,'skill'=>$filterSkill])) : '' ?>">
        <button name="status" value="interested"
                class="btn btn-green btn-sm <?= $status === 'interested' ? '' : 'btn-outline-green' ?>"
                style="flex:1;<?= $status === 'interested' ? '' : 'background:#f0fdf4;color:var(--green);border:1.5px solid var(--green);' ?>">
            ✅ Interested
        </button>
        <button name="status" value="maybe"
                class="btn btn-sm"
                style="flex:1;<?= $status === 'maybe' ? 'background:var(--orange);color:#fff;' : 'background:#fffbeb;color:var(--orange);border:1.5px solid var(--orange);' ?>">
            🤔 Maybe
        </button>
        <button name="status" value="not_interested"
                class="btn btn-danger btn-sm"
                style="flex:1;<?= $status === 'not_interested' ? '' : 'background:#fef2f2;color:var(--danger);border:1.5px solid var(--danger);' ?>">
            ❌ Not Interested
        </button>
    </form>
</div>
<?php endforeach; ?>
</div>

<?php else: ?>
<div class="empty-state">
    <div class="empty-state-icon">🔍</div>
    <div class="empty-state-text">No students found matching your filters.</div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
