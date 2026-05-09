<?php
/**
 * TeamUp – Edit Profile Page
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/app.php';

requireLogin();
if (currentUser()['role'] !== 'student') redirect('dashboard.php');

$db     = getDB();
$userId = currentUser()['id'];
$pageTitle = 'Edit Profile';
$errors = [];

// Fetch current data
$stmt = $db->prepare('SELECT * FROM profiles WHERE user_id = ?');
$stmt->execute([$userId]);
$profile = $stmt->fetch() ?: [];

$stmt = $db->prepare('SELECT * FROM skills WHERE user_id = ? ORDER BY id');
$stmt->execute([$userId]);
$existingSkills = $stmt->fetchAll();

$stmt = $db->prepare('SELECT full_name, email FROM users WHERE id = ?');
$stmt->execute([$userId]);
$userRow = $stmt->fetch();

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName      = trim($_POST['full_name']      ?? '');
    $major         = trim($_POST['major']          ?? '');
    $yearLevel     = trim($_POST['year_level']     ?? '');
    $gpa           = trim($_POST['gpa']            ?? '');
    $availability  = trim($_POST['availability']   ?? '');
    $preferredRole = trim($_POST['preferred_role'] ?? '');
    $bio           = trim($_POST['bio']            ?? '');

    if (empty($fullName)) $errors[] = 'Full name is required.';
    if (!empty($gpa) && (!is_numeric($gpa) || $gpa < 0 || $gpa > 4)) $errors[] = 'GPA must be between 0 and 4.';

    // Skills
    $skills = $_POST['skills'] ?? [];

    if (empty($errors)) {
        // Update user full name
        $db->prepare('UPDATE users SET full_name = ? WHERE id = ?')->execute([$fullName, $userId]);
        $_SESSION['user_name'] = $fullName;

        // Upsert profile
        $db->prepare('
            INSERT INTO profiles (user_id, major, year_level, gpa, availability, preferred_role, bio)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                major=VALUES(major), year_level=VALUES(year_level), gpa=VALUES(gpa),
                availability=VALUES(availability), preferred_role=VALUES(preferred_role), bio=VALUES(bio)')
            ->execute([$userId, $major, $yearLevel, $gpa ?: null, $availability, $preferredRole, $bio]);

        // Delete old skills and re-insert
        $db->prepare('DELETE FROM skills WHERE user_id = ?')->execute([$userId]);
        foreach ($skills as $s) {
            $sName = trim($s['name'] ?? '');
            $sProf = $s['proficiency'] ?? 'Beginner';
            $sYrs  = (float)($s['years'] ?? 0);
            if (!empty($sName)) {
                $db->prepare('INSERT INTO skills (user_id, skill_name, proficiency, years) VALUES (?, ?, ?, ?)')
                   ->execute([$userId, $sName, $sProf, $sYrs]);
            }
        }

        logActivity($userId, 'profile_updated', 'Student updated their profile');
        setFlash('success', 'Profile updated successfully!');
        redirect('pages/profile.php');
    }
}

$roles        = ['Leader','Developer','Designer','Analyst','QA','Other'];
$years        = ['Freshman','Sophomore','Junior','Senior','Graduate'];
$proficiencies = ['Beginner','Intermediate','Advanced','Expert'];

include __DIR__ . '/../includes/header.php';
?>

<div class="flex-between mb-24">
    <a href="profile.php" class="btn btn-ghost">← Back to Profile</a>
</div>

<div class="page-header">
    <h1 class="page-title">✏️ Edit Profile</h1>
    <p class="page-sub">Keep your information up to date to improve your match results.</p>
</div>

<?php if (!empty($errors)): ?>
<div style="background:#fee2e2;border-radius:8px;padding:16px;margin-bottom:20px;">
    <?php foreach ($errors as $e): ?>
    <p style="color:#7f1d1d;font-size:0.87rem;margin:3px 0;">• <?= sanitize($e) ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<form method="POST" action="edit_profile.php">

    <!-- ── Basic Info ── -->
    <div class="card mb-24">
        <h2 class="card-title mb-16">👤 Basic Information</h2>
        <div class="grid-2 gap-16">
            <div class="form-group">
                <label class="form-label">Full Name *</label>
                <input type="text" name="full_name" class="form-control"
                       value="<?= sanitize($_POST['full_name'] ?? $userRow['full_name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Email (read-only)</label>
                <input type="email" class="form-control" value="<?= sanitize($userRow['email'] ?? '') ?>" disabled>
            </div>
            <div class="form-group">
                <label class="form-label">Major</label>
                <input type="text" name="major" class="form-control" placeholder="e.g. Computer Science"
                       value="<?= sanitize($_POST['major'] ?? $profile['major'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Year Level</label>
                <select name="year_level" class="form-control">
                    <option value="">-- Select --</option>
                    <?php foreach ($years as $y): ?>
                    <option value="<?= $y ?>" <?= ($profile['year_level'] ?? '') === $y ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">GPA (0.00 – 4.00)</label>
                <input type="number" name="gpa" class="form-control" placeholder="3.75" min="0" max="4" step="0.01"
                       value="<?= sanitize($_POST['gpa'] ?? $profile['gpa'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Preferred Role</label>
                <select name="preferred_role" class="form-control">
                    <option value="">-- Select --</option>
                    <?php foreach ($roles as $r): ?>
                    <option value="<?= $r ?>" <?= ($profile['preferred_role'] ?? '') === $r ? 'selected' : '' ?>><?= $r ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label">Availability</label>
                <input type="text" name="availability" class="form-control" placeholder="e.g. Mon-Wed 2-5pm, weekends"
                       value="<?= sanitize($_POST['availability'] ?? $profile['availability'] ?? '') ?>">
            </div>
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label">Bio</label>
                <textarea name="bio" class="form-control" rows="3" placeholder="Tell others about yourself..."><?= sanitize($_POST['bio'] ?? $profile['bio'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <!-- ── Skills ── -->
    <div class="card mb-24">
        <div class="flex-between mb-16">
            <h2 class="card-title">🛠️ Skills</h2>
            <button type="button" class="btn btn-sm btn-orange" onclick="addSkillRow()">+ Add Skill</button>
        </div>
        <div id="skills-container">
            <?php
            $skillSource = !empty($_POST['skills']) ? $_POST['skills'] : $existingSkills;
            foreach ($skillSource as $i => $s):
                $sName = sanitize($s['name'] ?? $s['skill_name'] ?? '');
                $sProf = $s['proficiency'] ?? 'Beginner';
                $sYrs  = $s['years'] ?? 1;
            ?>
            <div class="skill-row grid-3 gap-8 mb-8">
                <input type="text"   name="skills[<?= $i ?>][name]"        class="form-control" placeholder="Skill name"  value="<?= $sName ?>" required>
                <select              name="skills[<?= $i ?>][proficiency]"  class="form-control">
                    <?php foreach ($proficiencies as $p): ?>
                    <option value="<?= $p ?>" <?= $sProf === $p ? 'selected' : '' ?>><?= $p ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="flex gap-8">
                    <input type="number" name="skills[<?= $i ?>][years]" class="form-control" placeholder="Yrs" min="0" max="20" step="0.5" value="<?= $sYrs ?>">
                    <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.skill-row').remove()">✕</button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if (empty($existingSkills)): ?>
        <p class="text-muted" id="skills-hint">Click "+ Add Skill" to add your first skill.</p>
        <?php endif; ?>
    </div>

    <div style="display:flex;gap:12px;justify-content:flex-end;">
        <a href="profile.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-red btn-lg">💾 Save Changes</button>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
