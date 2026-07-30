<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json; charset=utf-8');

/** Emit a JSON response and halt. Always the last thing called. */
function cpJson(bool $success, string $message, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['success' => $success, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cpJson(false, 'Method not allowed.', 405);
}

if (!isLoggedIn()) {
    cpJson(false, 'Session expired. Please reload the page and try again.', 401);
}

$_csrfSent = $_POST[CSRF_TOKEN_NAME] ?? '';
if (!hash_equals(csrfToken(), $_csrfSent)) {
    cpJson(false, 'Security token mismatch. Please reload the page and try again.', 403);
}

$uid = currentUserId();
$db  = getDB();

$current = $_POST['current_password'] ?? '';
$newPass = $_POST['new_password']     ?? '';
$confirm = $_POST['confirm_password'] ?? '';

if ($current === '' || $newPass === '' || $confirm === '') {
    cpJson(false, 'All fields are required.');
}

// ── Fetch stored hash ─────────────────────────────────────────────────────────
try {
    $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$uid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('[change_password] DB select failed for uid=' . $uid . ': ' . $e->getMessage());
    cpJson(false, 'A database error occurred. Please try again.', 500);
}

if (!$row) {
    cpJson(false, 'User account not found.', 404);
}

// ── Verify current password ───────────────────────────────────────────────────
if (!password_verify($current, (string)$row['password_hash'])) {
    cpJson(false, 'Current password is incorrect.');
}

// ── Validate new password ─────────────────────────────────────────────────────
if (password_verify($newPass, (string)$row['password_hash'])) {
    cpJson(false, 'New password must be different from your current password.');
}

if (strlen($newPass) < 8) {
    cpJson(false, 'Password must be at least 8 characters long.');
}
if (!preg_match('/[A-Z]/', $newPass)) {
    cpJson(false, 'Password must contain at least one uppercase letter.');
}
if (!preg_match('/[a-z]/', $newPass)) {
    cpJson(false, 'Password must contain at least one lowercase letter.');
}
if (!preg_match('/[0-9]/', $newPass)) {
    cpJson(false, 'Password must contain at least one number.');
}
if (!preg_match('/[^A-Za-z0-9]/', $newPass)) {
    cpJson(false, 'Password must contain at least one special character (@, #, !, etc.).');
}

if ($newPass !== $confirm) {
    cpJson(false, 'Passwords do not match.');
}

// ── Update password ───────────────────────────────────────────────────────────
try {
    $hash = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $upd  = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
    $upd->execute([$hash, $uid]);

    if ($upd->rowCount() === 0) {
        cpJson(false, 'Password update failed. Please try again.', 500);
    }

    cpJson(true, 'Password changed successfully.');
} catch (Throwable $e) {
    error_log('[change_password] DB update failed for uid=' . $uid . ': ' . $e->getMessage());
    cpJson(false, 'Something went wrong. Please try again.', 500);
}
