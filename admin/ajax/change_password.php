<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json');

// ── Gate: admin / manager only ──────────────────────────────────────────────
requireRole('admin,manager');

// ── Method guard ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'message' => 'Method not allowed.']));
}

// ── Session guard ───────────────────────────────────────────────────────────
if (!isLoggedIn()) {
    http_response_code(401);
    exit(json_encode(['ok' => false, 'message' => 'Session expired. Please log in again.']));
}

// ── CSRF ─────────────────────────────────────────────────────────────────────
// verifyCsrf() returns JSON automatically when X-Requested-With is XMLHttpRequest
verifyCsrf();

$db       = getDB();
$adminId  = (int) currentUserId();
$adminRow = currentUser();
$adminName = $adminRow['name'] ?? 'Admin';

// ── Input ────────────────────────────────────────────────────────────────────
$userId      = (int)   trim($_POST['user_id']          ?? '0');
$newPass     = (string)     ($_POST['new_password']     ?? '');
$confirmPass = (string)     ($_POST['confirm_password'] ?? '');

// ── Validate user ID ─────────────────────────────────────────────────────────
if ($userId <= 0) {
    exit(json_encode(['ok' => false, 'message' => 'Invalid user.']));
}

// Fetch target user — NEVER allow admin role
$stmt = $db->prepare(
    "SELECT id, name, email, role FROM users WHERE id = ? AND role != 'admin' LIMIT 1"
);
$stmt->execute([$userId]);
$target = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$target) {
    http_response_code(403);
    exit(json_encode(['ok' => false, 'message' => 'User not found or admin accounts cannot be modified here.']));
}

// ── Validate password ────────────────────────────────────────────────────────
if ($newPass === '') {
    exit(json_encode(['ok' => false, 'message' => 'Password cannot be empty.']));
}

if ($newPass !== $confirmPass) {
    exit(json_encode(['ok' => false, 'message' => 'Passwords do not match.']));
}

$errors = [];
if (strlen($newPass) < 8)                  $errors[] = 'at least 8 characters';
if (!preg_match('/[A-Z]/', $newPass))       $errors[] = 'one uppercase letter';
if (!preg_match('/[a-z]/', $newPass))       $errors[] = 'one lowercase letter';
if (!preg_match('/[0-9]/', $newPass))       $errors[] = 'one number';
if (!preg_match('/[\W_]/', $newPass))       $errors[] = 'one special character';

if (!empty($errors)) {
    exit(json_encode([
        'ok'      => false,
        'message' => 'Password must contain: ' . implode(', ', $errors) . '.',
    ]));
}

// ── Hash (same method GooseDock uses everywhere) ─────────────────────────────
$hash = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);

// ── Update ───────────────────────────────────────────────────────────────────
$upd = $db->prepare(
    "UPDATE users SET password_hash = ? WHERE id = ? AND role != 'admin'"
);
$upd->execute([$hash, $userId]);

if ($upd->rowCount() === 0) {
    exit(json_encode(['ok' => false, 'message' => 'Password update failed. Please try again.']));
}

// ── Audit log ────────────────────────────────────────────────────────────────
$notes = sprintf(
    'Password changed for %s %s <%s> by admin #%d (%s)',
    strtoupper($target['role']),
    $target['name'],
    $target['email'],
    $adminId,
    $adminName
);
$db->prepare(
    "INSERT INTO audit_log (admin_id, action, target_type, target_id, notes, ip_address)
     VALUES (?, 'change_password', 'user', ?, ?, ?)"
)->execute([
    $adminId,
    $userId,
    $notes,
    $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
]);

// ── Notification to user ─────────────────────────────────────────────────────
try {
    $db->prepare(
        "INSERT INTO notifications (user_id, message, type)
         VALUES (?, 'Your account password has been updated by the administrator.', 'security_alert')"
    )->execute([$userId]);
} catch (Throwable) { /* notifications table may differ */ }

// ── Success ──────────────────────────────────────────────────────────────────
exit(json_encode([
    'ok'      => true,
    'message' => "Password updated successfully for {$target['name']}.",
]));
