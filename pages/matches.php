<?php
/**
 * TeamUp – Your Matches Page
 * Shows only MUTUAL matches (both students marked "Interested").
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();
if (currentUser()['role'] !== 'student') redirect('dashboard.php');

$db     = getDB();
$me     = currentUser();
$pageTitle = 'Your Matches';

// Fetch mutual matches: both m1 and m2 have status = 'interested'
$stmt = $db->prepare('
    SELECT u.id, u.full_name, u.student_id,
           p.major, p.year_level, p.gpa, p.preferred_role,
           m1.created_at AS matched_at
    FROM matches m1
    JOIN matches m2 ON m1.from_user = m2.to_user
                   AND m1.to_user   = m2.from_user
                   AND m2.status    = "interested"
    JOIN users   u  ON u.id = m1.to_user
    LEFT JOIN profiles p ON p.user_id = u.id
    WHERE m1.from_user = ? AND m1.status = "interested"
    ORDER BY m1.created_at DESC');
$stmt->execute([$me['id']]);
$matches = $stmt->fetchAll();

// Skills per match
$skillMap = [];
if ($matches) {
    $ids  = implode(',', array_column($matches, 'id'));
    $rows = $db->query("SELECT user_id, skill_name FROM skills WHERE user_id IN ($ids) LIMIT 100")->fetchAll();
    foreach ($rows as $r) $skillMap[$r['user_id']][] = $r['skill_name'];
}

// Rate modal: check if I already rated them
$ratedIds = [];
$stmt = $db->prepare('SELECT to_user FROM ratings WHERE from_user = ?');
$stmt->execute([$me['id']]);
foreach ($stmt->fetchAll() as $r) $ratedIds[] = $r['to_user'];

// ── Handle Rating POST ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'rate') {
    $toUser  = (int)($_POST['to_user']  ?? 0);
    $score   = (int)($_POST['score']    ?? 0);
    $feedback = trim($_POST['feedback'] ?? '');

    if ($toUser && $score >= 1 && $score <= 5) {
        $db->prepare('
            INSERT INTO ratings (from_user, to_user, score, feedback)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE score=VALUES(score), feedback=VALUES(feedback)')
            ->execute([$me['id'], $toUser, $score, $feedback]);
        logActivity($me['id'], 'rated_user', "Rated user #$toUser: $score stars");
        setFlash('success', 'Rating submitted!');
    } else {
        setFlash('error', 'Invalid rating.');
    }
    redirect('matches.php');
}

include __DIR__ . '/../includes/header.php';
?>

<div class="flex-between mb-16">
    <a href="../dashboard.php" class="btn btn-ghost">← Back to Dashboard</a>
</div>

<div class="page-header">
    <h1 class="page-title">💚 Your Matches</h1>
    <p class="page-sub">These students also expressed interest in working with you. Start a project together!</p>
</div>

<?php if ($matches): ?>
<!-- Info banner -->
<div style="background:#d1fae5;border:1px solid #6ee7b7;border-radius:10px;padding:12px 18px;margin-bottom:24px;font-size:0.9rem;color:#065f46;">
    🎉 Found <strong><?= count($matches) ?></strong> mutual match<?= count($matches) !== 1 ? 'es' : '' ?>! These students share similar skills and availability.
</div>

<?php foreach ($matches as $m):
    $initials = strtoupper(implode('', array_map(fn($w) => $w[0], array_slice(explode(' ', $m['full_name']), 0, 2))));
    $skills   = $skillMap[$m['id']] ?? [];
?>
<div class="match-card">
    <a href="profile.php?id=<?= $m['id'] ?>">
        <div class="avatar"><?= $initials ?></div>
    </a>
    <div class="match-info">
        <div class="match-name">
            <a href="profile.php?id=<?= $m['id'] ?>" style="color:inherit;">
                <?= sanitize($m['full_name']) ?>
            </a>
        </div>
        <div class="match-sub">
            <?= sanitize($m['major'] ?: 'No major') ?>
            <?= $m['year_level'] ? '· ' . sanitize($m['year_level']) : '' ?>
            <?= $m['gpa']        ? '· GPA: ' . number_format($m['gpa'], 2) : '' ?>
        </div>
        <?php if ($skills): ?>
        <div style="margin-top:6px;">
            <?php foreach (array_slice($skills, 0, 4) as $sk): ?>
            <span class="tag tag-skill"><?= sanitize($sk) ?></span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div style="font-size:0.75rem;color:var(--text-muted);margin-top:4px;">
            Matched <?= date('M j, Y', strtotime($m['matched_at'])) ?>
        </div>
    </div>
    <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end;">
        <span class="match-pct">✓ Match</span>
        <a href="profile.php?id=<?= $m['id'] ?>" class="btn btn-sm btn-red">View Profile</a>
        <?php if (!in_array($m['id'], $ratedIds)): ?>
        <button class="btn btn-sm btn-orange" onclick="openModal('rate-<?= $m['id'] ?>')">⭐ Rate</button>
        <?php else: ?>
        <span class="badge badge-green">Rated ✓</span>
        <?php endif; ?>
    </div>
</div>

<!-- Rating Modal -->
<?php if (!in_array($m['id'], $ratedIds)): ?>
<div class="modal-overlay" id="rate-<?= $m['id'] ?>">
    <div class="modal-box">
        <button class="modal-close" onclick="closeModal('rate-<?= $m['id'] ?>')">×</button>
        <h3 class="modal-title">⭐ Rate <?= sanitize($m['full_name']) ?></h3>
        <form method="POST" action="matches.php">
            <input type="hidden" name="action"  value="rate">
            <input type="hidden" name="to_user" value="<?= $m['id'] ?>">
            <div class="form-group">
                <label class="form-label">Score (1 = Poor · 5 = Excellent)</label>
                <select name="score" class="form-control" required>
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                    <option value="<?= $i ?>"><?= str_repeat('★', $i) ?> (<?= $i ?>)</option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Feedback (optional)</label>
                <textarea name="feedback" class="form-control" rows="3" placeholder="How was it working with this person?"></textarea>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;">
                <button type="button" class="btn btn-ghost" onclick="closeModal('rate-<?= $m['id'] ?>')">Cancel</button>
                <button type="submit" class="btn btn-orange">Submit Rating</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php endforeach; ?>

<?php else: ?>
<div class="empty-state">
    <div class="empty-state-icon">💤</div>
    <div class="empty-state-text">
        <strong>No mutual matches yet.</strong><br>
        <span>Go to <a href="find_members.php" style="color:var(--orange);">Find Members</a> and mark students as Interested to start matching!</span>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
