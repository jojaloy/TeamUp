<?php
/**
 * TeamUp – Student Profile Page
 * Can view own profile or another student's profile (pass ?id=X)
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();

$db      = getDB();
$me      = currentUser();
$pageTitle = 'Student Profile';

// Whose profile to show?
$targetId = (int)($_GET['id'] ?? $me['id']);

// Fetch user + profile
$stmt = $db->prepare('
    SELECT u.id, u.full_name, u.student_id, u.email, u.role,
           p.major, p.year_level, p.gpa, p.availability, p.preferred_role, p.bio
    FROM users u
    LEFT JOIN profiles p ON p.user_id = u.id
    WHERE u.id = ?');
$stmt->execute([$targetId]);
$profile = $stmt->fetch();

if (!$profile || $profile['role'] !== 'student') {
    setFlash('error', 'Student not found.');
    redirect('dashboard.php');
}

// Skills
$stmt = $db->prepare('SELECT * FROM skills WHERE user_id = ? ORDER BY proficiency DESC');
$stmt->execute([$targetId]);
$skills = $stmt->fetchAll();

// Groups
$stmt = $db->prepare('
    SELECT g.group_name, p.title AS project_title, gm.role
    FROM group_members gm
    JOIN groups g   ON gm.group_id = g.id
    JOIN projects p ON g.project_id = p.id
    WHERE gm.user_id = ?');
$stmt->execute([$targetId]);
$groups = $stmt->fetchAll();

// Average rating
$stmt = $db->prepare('SELECT ROUND(AVG(score), 1) AS avg_score, COUNT(*) AS total FROM ratings WHERE to_user = ?');
$stmt->execute([$targetId]);
$ratingData = $stmt->fetch();

// Proficiency → bar width
$profMap = ['Beginner' => 25, 'Intermediate' => 50, 'Advanced' => 75, 'Expert' => 100];

$initials = strtoupper(implode('', array_map(fn($w) => $w[0], explode(' ', $profile['full_name']))));

// Match status between me and target
$myInterest   = null;
$theirInterest = null;
if ($me['id'] !== $targetId) {
    $stmt = $db->prepare('SELECT status FROM matches WHERE from_user = ? AND to_user = ?');
    $stmt->execute([$me['id'], $targetId]);
    $row = $stmt->fetch();
    $myInterest = $row['status'] ?? null;

    $stmt->execute([$targetId, $me['id']]);
    $row = $stmt->fetch();
    $theirInterest = $row['status'] ?? null;
}

include __DIR__ . '/../includes/header.php';
?>

<div class="flex-between mb-24">
    <a href="../dashboard.php" class="btn btn-ghost">← Back to Dashboard</a>
    <?php if ($me['id'] == $targetId): ?>
    <a href="edit_profile.php" class="btn btn-red">✏️ Edit Profile</a>
    <?php endif; ?>
</div>

<!-- ── Profile Card ── -->
<div class="card mb-24">
    <div class="profile-header">
        <div class="avatar avatar-lg" style="font-size:1.6rem;"><?= $initials ?></div>
        <div>
            <div class="flex-center gap-8">
                <span class="profile-name"><?= sanitize($profile['full_name']) ?></span>
                <?php if ($profile['preferred_role']): ?>
                <span class="badge badge-orange"><?= sanitize($profile['preferred_role']) ?></span>
                <?php endif; ?>
                <?php if ($ratingData['total'] > 0): ?>
                <span style="color:#f59e0b;font-size:0.9rem;">★ <?= $ratingData['avg_score'] ?> (<?= $ratingData['total'] ?> ratings)</span>
                <?php endif; ?>
            </div>
            <div class="profile-meta">
                <?php if ($profile['major']): ?>
                Major: <strong><?= sanitize($profile['major']) ?></strong>
                <?php endif; ?>
                <?php if ($profile['year_level']): ?>
                · Year: <strong><?= sanitize($profile['year_level']) ?></strong>
                <?php endif; ?>
                <?php if ($profile['gpa']): ?>
                · GPA: <strong><?= number_format($profile['gpa'], 2) ?></strong>
                <?php endif; ?>
                <br>
                <?php if ($profile['email']): ?>
                Email: <?= sanitize($profile['email']) ?>
                <?php endif; ?>
                <?php if ($profile['availability']): ?>
                · Available: <?= sanitize($profile['availability']) ?>
                <?php endif; ?>
            </div>
            <?php if ($profile['bio']): ?>
            <p style="margin-top:8px;font-size:0.9rem;color:var(--text-muted);"><?= sanitize($profile['bio']) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Interest buttons for OTHER students -->
    <?php if ($me['id'] !== $targetId && $me['role'] === 'student'): ?>
    <div style="border-top:1px solid var(--border);padding-top:16px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <span style="font-size:0.85rem;color:var(--text-muted);">Your interest:</span>
        <form method="POST" action="match_action.php" style="display:flex;gap:8px;flex-wrap:wrap;">
            <input type="hidden" name="to_user" value="<?= $targetId ?>">
            <input type="hidden" name="redirect" value="profile.php?id=<?= $targetId ?>">
            <button name="status" value="interested"     class="btn btn-sm btn-green  <?= $myInterest === 'interested'     ? 'btn-active' : '' ?>">✅ Interested</button>
            <button name="status" value="maybe"          class="btn btn-sm btn-orange <?= $myInterest === 'maybe'          ? 'btn-active' : '' ?>">🤔 Maybe</button>
            <button name="status" value="not_interested" class="btn btn-sm btn-danger  <?= $myInterest === 'not_interested' ? 'btn-active' : '' ?>">❌ Not Interested</button>
        </form>
        <?php if ($myInterest === 'interested' && $theirInterest === 'interested'): ?>
        <span class="badge badge-green">🎉 Mutual Match!</span>
        <?php elseif ($myInterest): ?>
        <span class="text-muted">Your status: <strong><?= ucfirst(str_replace('_', ' ', $myInterest)) ?></strong></span>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<!-- ── Three Column sections ── -->
<div class="profile-grid">
    <!-- Skills -->
    <div class="profile-section">
        <div class="profile-section-title">🛠️ Skills</div>
        <?php if ($skills): ?>
            <?php foreach ($skills as $skill): ?>
            <div class="skill-item">
                <div class="skill-header">
                    <span><?= sanitize($skill['skill_name']) ?></span>
                    <span style="font-size:0.75rem;color:<?= proficiencyColor($skill['proficiency']) ?>;">
                        <?= sanitize($skill['proficiency']) ?>
                        <?php if ($skill['years'] > 0): ?>(<?= $skill['years'] ?>y)<?php endif; ?>
                    </span>
                </div>
                <div class="skill-bar">
                    <div class="skill-fill" style="width:<?= $profMap[$skill['proficiency']] ?? 25 ?>%;background:<?= proficiencyColor($skill['proficiency']) ?>;"></div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
        <p class="text-muted">No skills listed yet.</p>
        <?php endif; ?>
    </div>

    <!-- Interests / Availability -->
    <div class="profile-section">
        <div class="profile-section-title">⚡ Interests & Availability</div>
        <?php if ($profile['preferred_role']): ?>
        <p style="font-size:0.85rem;margin-bottom:8px;">Preferred Role: <span class="tag tag-role"><?= sanitize($profile['preferred_role']) ?></span></p>
        <?php endif; ?>
        <?php if ($profile['availability']): ?>
        <p style="font-size:0.85rem;margin-bottom:8px;">🕐 <?= sanitize($profile['availability']) ?></p>
        <?php endif; ?>
        <?php if ($profile['major']): ?>
        <p style="font-size:0.85rem;">📚 <?= sanitize($profile['major']) ?></p>
        <?php endif; ?>
    </div>

    <!-- Groups -->
    <div class="profile-section">
        <div class="profile-section-title">👥 Groups (<?= count($groups) ?>)</div>
        <?php if ($groups): ?>
            <?php foreach ($groups as $g): ?>
            <div style="margin-bottom:10px;">
                <div style="font-size:0.87rem;font-weight:600;"><?= sanitize($g['group_name']) ?></div>
                <div style="font-size:0.78rem;color:var(--text-muted);"><?= sanitize($g['project_title']) ?></div>
                <span class="badge badge-blue" style="margin-top:3px;"><?= sanitize($g['role']) ?></span>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
        <p class="text-muted">Not in any groups yet.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ── Ratings (only for own profile) ── -->
<?php if ($me['id'] == $targetId): ?>
<div class="card mt-24">
    <div class="card-header">
        <h2 class="card-title">⭐ Ratings Received</h2>
    </div>
    <?php
    $stmt = $db->prepare('
        SELECT r.score, r.feedback, r.rated_at, u.full_name
        FROM ratings r
        JOIN users u ON r.from_user = u.id
        WHERE r.to_user = ? ORDER BY r.rated_at DESC');
    $stmt->execute([$targetId]);
    $myRatings = $stmt->fetchAll();
    ?>
    <?php if ($myRatings): ?>
        <?php foreach ($myRatings as $r): ?>
        <div style="padding:12px 0;border-bottom:1px solid var(--border);">
            <div class="flex-between">
                <strong style="font-size:0.9rem;"><?= sanitize($r['full_name']) ?></strong>
                <span class="stars"><?= str_repeat('★', $r['score']) . str_repeat('☆', 5 - $r['score']) ?></span>
            </div>
            <?php if ($r['feedback']): ?>
            <p style="font-size:0.85rem;color:var(--text-muted);margin-top:4px;">"<?= sanitize($r['feedback']) ?>"</p>
            <?php endif; ?>
            <p style="font-size:0.78rem;color:var(--text-muted);margin-top:4px;"><?= date('M j, Y', strtotime($r['rated_at'])) ?></p>
        </div>
        <?php endforeach; ?>
    <?php else: ?>
    <div class="empty-state"><div class="empty-state-icon">⭐</div><div class="empty-state-text">No ratings yet.</div></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
