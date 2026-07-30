<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid method']);
    exit;
}

$email = strtolower(trim($_REQUEST['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid email address.']);
    exit;
}

$db = getDB();

// Duplicate check
$stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
$stmt->execute([$email]);
if ($stmt->fetch()) {
    echo json_encode(['ok' => false, 'error' => 'An account with this email already exists.']);
    exit;
}

// Throttling: prevent sending too many OTPs
$stmt = $db->prepare('SELECT COUNT(*) FROM email_otps WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)');
$stmt->execute([$email]);
if ($stmt->fetchColumn() >= 5) {
    echo json_encode(['ok' => false, 'error' => 'Too many requests. Please wait a few minutes before trying again.']);
    exit;
}

// Generate 6 digit OTP
$otp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
$expires_at = date('Y-m-d H:i:s', time() + 15 * 60); // 15 mins

// Save to db
$stmt = $db->prepare('INSERT INTO email_otps (email, otp, expires_at) VALUES (?, ?, ?)');
$stmt->execute([$email, $otp, $expires_at]);

// Send email
$subject = "Your GooseDock Registration Verification Code";
$body = "<p>Welcome to GooseDock!</p>
<p>Your email verification code is: <strong style='font-size:24px;color:#c0654a;'>{$otp}</strong></p>
<p>This code will expire in 15 minutes.</p>";

$mailSent = sendMail($email, $subject, $body);

echo json_encode(['ok' => true]);
