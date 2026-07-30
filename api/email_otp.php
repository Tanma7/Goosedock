<?php
/**
 * GooseDock — Registration email OTP
 * Actions:
 *   send   → generate a 6-digit code (10-min expiry, 60s resend cooldown) and email it
 *   verify → check the code; on success, flag the email as verified for this session
 *
 * Returns JSON. Used by the registration wizard.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

verifyCsrf();

$action = trim($_POST['action'] ?? '');
$email  = strtolower(trim($_POST['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid email address.']);
    exit;
}

const REG_OTP_TTL_SECONDS    = 600;   // 10 minutes
const REG_OTP_COOLDOWN_SEC   = 60;    // 60s between sends
const REG_OTP_MAX_ATTEMPTS   = 6;     // brute-force cap

if ($action === 'send') {
    $existing = $_SESSION['reg_otp'] ?? null;
    if ($existing && $existing['email'] === $email && isset($existing['last_sent_at'])) {
        $waited = time() - (int)$existing['last_sent_at'];
        if ($waited < REG_OTP_COOLDOWN_SEC) {
            echo json_encode([
                'ok'         => false,
                'error'      => 'Please wait before requesting another code.',
                'retry_in'   => REG_OTP_COOLDOWN_SEC - $waited,
            ]);
            exit;
        }
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['reg_otp'] = [
        'email'        => $email,
        'code_hash'    => password_hash($code, PASSWORD_BCRYPT),
        'created_at'   => time(),
        'expires_at'   => time() + REG_OTP_TTL_SECONDS,
        'last_sent_at' => time(),
        'attempts'     => 0,
    ];
    // Sending a fresh code revokes any prior verification on a different email.
    if (($_SESSION['reg_otp_verified_email'] ?? '') !== $email) {
        unset($_SESSION['reg_otp_verified_email']);
    }

    $body =
        "<p style='margin:0 0 12px;font-size:16px;font-weight:700;color:#2c6a54'>Verify your email</p>" .
        "<p style='margin:0 0 16px;font-size:14px;line-height:1.6;color:#1a1414'>Use the code below to finish creating your GooseDock account. The code expires in <strong>10 minutes</strong>.</p>" .
        "<div style='margin:18px 0;padding:18px 22px;background:#fffbf2;border:1px solid rgba(192,101,74,.3);border-left:4px solid #c0654a;font-family:Inter,monospace;font-size:30px;font-weight:900;letter-spacing:10px;color:#2c6a54;text-align:center'>{$code}</div>" .
        "<p style='margin:0;font-size:12px;color:rgba(26,20,20,.55);line-height:1.55'>If you didn't request this, you can ignore this email — no account will be created.</p>";

    $sent = sendMail($email, 'Your GooseDock verification code: ' . $code, $body);
    if (!$sent) {
        echo json_encode(['ok' => false, 'error' => 'Could not send the email right now. Please try again.']);
        exit;
    }

    echo json_encode([
        'ok'           => true,
        'message'      => 'Code sent. Check your inbox (and spam folder).',
        'resend_in'    => REG_OTP_COOLDOWN_SEC,
        'expires_in'   => REG_OTP_TTL_SECONDS,
    ]);
    exit;
}

if ($action === 'verify') {
    $code = preg_replace('/\D+/', '', (string)($_POST['code'] ?? ''));
    $rec  = $_SESSION['reg_otp'] ?? null;

    if (!$rec || $rec['email'] !== $email) {
        echo json_encode(['ok' => false, 'error' => 'Please request a code first.']);
        exit;
    }
    if (time() > (int)$rec['expires_at']) {
        unset($_SESSION['reg_otp']);
        echo json_encode(['ok' => false, 'error' => 'This code has expired. Please request a new one.']);
        exit;
    }
    if ((int)$rec['attempts'] >= REG_OTP_MAX_ATTEMPTS) {
        unset($_SESSION['reg_otp']);
        echo json_encode(['ok' => false, 'error' => 'Too many wrong attempts. Please request a new code.']);
        exit;
    }
    if (strlen($code) !== 6 || !password_verify($code, $rec['code_hash'])) {
        $_SESSION['reg_otp']['attempts'] = (int)$rec['attempts'] + 1;
        echo json_encode(['ok' => false, 'error' => 'Incorrect code. Please check and try again.']);
        exit;
    }

    $_SESSION['reg_otp_verified_email'] = $email;
    unset($_SESSION['reg_otp']);
    echo json_encode(['ok' => true, 'message' => 'Email verified.']);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
