<?php
/**
 * TeamUp – Application Constants & Helpers
 */

// ── App Settings ─────────────────────────────────────────────
define('APP_NAME',    'TeamUp');
define('APP_TAGLINE', 'CIT-U Group Matcher');
define('BASE_URL',    'http://localhost/teamup/'); // adjust if needed

// ── Session Helper ────────────────────────────────────────────
function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// ── Auth Helpers ──────────────────────────────────────────────
function isLoggedIn(): bool {
    startSession();
    return isset($_SESSION['user_id']);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . 'index.php');
        exit;
    }
}

function requireRole(string $role): void {
    requireLogin();
    if ($_SESSION['user_role'] !== $role) {
        header('Location: ' . BASE_URL . 'dashboard.php');
        exit;
    }
}

function currentUser(): array {
    return [
        'id'       => $_SESSION['user_id']   ?? null,
        'name'     => $_SESSION['user_name'] ?? '',
        'role'     => $_SESSION['user_role'] ?? '',
    ];
}

// ── Flash Messages ─────────────────────────────────────────────
function setFlash(string $type, string $message): void {
    startSession();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    startSession();
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ── Input Sanitisation ─────────────────────────────────────────
function sanitize(string $value): string {
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

function post(string $key, string $default = ''): string {
    return sanitize($_POST[$key] ?? $default);
}

function get(string $key, string $default = ''): string {
    return sanitize($_GET[$key] ?? $default);
}

// ── Redirect ───────────────────────────────────────────────────
function redirect(string $path): void {
    header('Location: ' . BASE_URL . ltrim($path, '/'));
    exit;
}

// ── Log Activity ───────────────────────────────────────────────
function logActivity(int $userId, string $action, string $details = ''): void {
    try {
        $db = getDB();
        $stmt = $db->prepare('INSERT INTO activity_log (user_id, action, details) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $action, $details]);
    } catch (Exception $e) {
        // Silently fail – logging should never break the app
    }
}

// ── Proficiency badge colour ───────────────────────────────────
function proficiencyColor(string $level): string {
    return match ($level) {
        'Expert'       => '#2ecc71',
        'Advanced'     => '#3498db',
        'Intermediate' => '#f39c12',
        default        => '#95a5a6',
    };
}
