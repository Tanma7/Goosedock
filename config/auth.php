<?php
/**
 * GooseDock — Auth & Security Helpers
 * Include this at the top of every protected page.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// ── CSRF ──────────────────────────────────────────────────────────────────────

function csrfToken(): string
{
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

function csrfField(): string
{
    return '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . htmlspecialchars(csrfToken()) . '">';
}

function verifyCsrf(): void
{
    $token = $_POST[CSRF_TOKEN_NAME] ?? '';
    if (!hash_equals(csrfToken(), $token)) {
        http_response_code(403);
        die('Invalid request token. Please go back and try again.');
    }
}

// ── Session helpers ───────────────────────────────────────────────────────────

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function currentUserId(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function currentRole(): ?string
{
    return $_SESSION['role'] ?? null;
}

/**
 * Redirect to login if not authenticated.
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/index.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

/**
 * Require a specific role (or comma-separated list of roles).
 * Usage: requireRole('admin') or requireRole('client,agency')
 */
function requireRole(string $roles): void
{
    requireLogin();
    $allowed = array_map('trim', explode(',', $roles));
    if (!in_array(currentRole(), $allowed, true)) {
        http_response_code(403);
        include __DIR__ . '/../errors/403.php';
        exit;
    }
}

/**
 * Set session after successful login.
 */
function loginUser(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['role']    = $user['role'];
    $_SESSION['user']    = [
        'id'        => $user['id'],
        'name'      => $user['name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
        'plan_type' => $user['plan_type'],
        'verified'  => $user['verified'],
    ];
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

// ── Brute-force protection ────────────────────────────────────────────────────

function isLoginLocked(string $email, string $ip): bool
{
    $db      = getDB();
    $cutoff  = date('Y-m-d H:i:s', strtotime('-' . LOGIN_LOCKOUT_MINUTES . ' minutes'));
    $stmt    = $db->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE (email = ? OR ip_address = ?) AND attempted_at > ?'
    );
    $stmt->execute([$email, $ip, $cutoff]);
    return (int) $stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
}

function recordLoginAttempt(string $email, string $ip): void
{
    $db   = getDB();
    $stmt = $db->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)');
    $stmt->execute([$email, $ip]);
}

function clearLoginAttempts(string $email, string $ip): void
{
    $db   = getDB();
    $stmt = $db->prepare('DELETE FROM login_attempts WHERE email = ? OR ip_address = ?');
    $stmt->execute([$email, $ip]);
}

// ── Membership guards ─────────────────────────────────────────────────────────

function isPremium(): bool
{
    return ($_SESSION['user']['plan_type'] ?? 'normal') === 'premium';
}

function checkTenderLimit(int $clientUserId): bool
{
    if (isPremium()) return true;
    $db   = getDB();
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM tenders
         WHERE client_id = ? AND MONTH(created_at) = MONTH(NOW()) AND YEAR(created_at) = YEAR(NOW())"
    );
    $stmt->execute([$clientUserId]);
    return (int) $stmt->fetchColumn() < NORMAL_TENDER_LIMIT;
}

function checkBidLimit(int $agencyUserId): bool
{
    if (isPremium()) return true;
    $db   = getDB();
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM bids
         WHERE agency_id = ? AND MONTH(created_at) = MONTH(NOW()) AND YEAR(created_at) = YEAR(NOW())"
    );
    $stmt->execute([$agencyUserId]);
    return (int) $stmt->fetchColumn() < NORMAL_BID_LIMIT;
}

// ── XSS ──────────────────────────────────────────────────────────────────────

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ── Redirect helper ───────────────────────────────────────────────────────────

function redirect(string $path): never
{
    header('Location: ' . APP_URL . '/' . ltrim($path, '/'));
    exit;
}

function redirectByRole(): never
{
    match (currentRole()) {
        'client' => redirect('client/dashboard.php'),
        'agency' => redirect('agency/dashboard.php'),
        'admin'  => redirect('admin/dashboard.php'),
        default  => redirect('index.php'),
    };
}

// ── Flash messages ────────────────────────────────────────────────────────────

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}
