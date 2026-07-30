<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid method']);
    exit;
}

$email = strtolower(trim($_REQUEST['email'] ?? ''));
$otp = trim($_REQUEST['otp'] ?? '');

if (empty($email) || empty($otp)) {
    echo json_encode(['ok' => false, 'error' => 'Email and OTP are required.']);
    exit;
}

$db = getDB();

$stmt = $db->prepare('SELECT id FROM email_otps WHERE email = ? AND otp = ? AND expires_at > NOW() AND verified = 0 ORDER BY id DESC LIMIT 1');
$stmt->execute([$email, $otp]);
$row = $stmt->fetch();

if ($row) {
    // Mark as verified
    $db->prepare('UPDATE email_otps SET verified = 1 WHERE id = ?')->execute([$row['id']]);
    
    // Store in session
    $_SESSION['verified_email'] = $email;
    
    echo json_encode(['ok' => true]);
} else {
    echo json_encode(['ok' => false, 'error' => 'Invalid or expired verification code.']);
}
