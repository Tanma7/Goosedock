<?php
/**
 * GooseDock — Auth API
 * Handles: register, login, logout, forgot_password, reset_password
 * All POST-only. Redirects with flash messages on completion.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

verifyCsrf();

$action = trim($_POST['action'] ?? '');

match ($action) {
    'register'        => handleRegister(),
    'login'           => handleLogin(),
    'logout'          => handleLogout(),
    'forgot_password' => handleForgotPassword(),
    'reset_password'  => handleResetPassword(),
    default           => redirect('index.php'),
};

// ── REGISTER ──────────────────────────────────────────────────────────────────
function handleRegister(): never
{
    $role = $_POST['role'] ?? '';
    if (!in_array($role, ['client', 'agency'], true)) {
        setFlash('danger', 'Invalid registration type.');
        redirect('register.php');
    }

    // Common fields
    $name     = trim($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';
    $agree    = $_POST['agree_terms'] ?? '';

    // Validate
    $errors = [];
    if (empty($name))                               $errors[] = 'Contact person name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email address is required.';
    if (strlen($password) < 8)                      $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm)                     $errors[] = 'Passwords do not match.';
    if ($agree !== '1')                             $errors[] = 'You must agree to the Terms & Conditions.';

    $companyName = trim($_POST['company_name'] ?? '');
    $gstNo       = trim($_POST['gst_no'] ?? '');
    if (empty($companyName)) $errors[] = ($role === 'client' ? 'Company' : 'Agency') . ' name is required.';

    $licenseNo = '';
    $city      = '';
    $services  = [];
    if ($role === 'agency') {
        $licenseNo = trim($_POST['license_no'] ?? '');
        $city      = trim($_POST['city'] ?? '');
        $services  = array_filter(array_map('trim', (array)($_POST['services'] ?? [])));
        if (empty($licenseNo)) $errors[] = 'PSARA License number is required.';
        if (empty($city))      $errors[] = 'Primary city is required.';
    }

    if ($errors) {
        setFlash('danger', implode(' ', $errors));
        redirect('register.php');
    }

    $db = getDB();

    // Duplicate email check
    $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        setFlash('danger', 'An account with this email already exists. Please log in.');
        redirect('register.php');
    }

    // Handle document upload
    $docPath = null;
    if (!empty($_FILES['document']['name'])) {
        $docPath = handleUpload($_FILES['document'], $role);
        if ($docPath === false) {
            setFlash('danger', 'Document upload failed. Allowed: PDF, JPG, PNG (max 5 MB).');
            redirect('register.php');
        }
    }

    // Insert user
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $stmt = $db->prepare(
        'INSERT INTO users (name, email, password_hash, phone, role, plan_type, verified, status)
         VALUES (?, ?, ?, ?, ?, "normal", 0, "active")'
    );
    $stmt->execute([$name, $email, $hash, $phone, $role]);
    $userId = (int) $db->lastInsertId();

    // Insert profile row
    if ($role === 'client') {
        $stmt = $db->prepare(
            'INSERT INTO clients (user_id, company_name, gst_no, contact_person, doc_path)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $companyName, $gstNo ?: null, $name, $docPath]);
    } else {
        $stmt = $db->prepare(
            'INSERT INTO agencies (user_id, agency_name, license_no, gst_no, services_offered, city, doc_path)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId, $companyName, $licenseNo,
            $gstNo ?: null,
            $services ? implode(', ', $services) : null,
            $city, $docPath,
        ]);
    }

    // Notify admin
    sendMail(ADMIN_EMAIL, 'New Registration — GooseDock',
        "<p>A new <strong>{$role}</strong> has registered and is awaiting verification.</p>
         <p><strong>Name:</strong> {$name}<br>
            <strong>Email:</strong> {$email}<br>
            <strong>Company:</strong> {$companyName}</p>
         <p><a href='" . APP_URL . "/admin/users.php' class='btn'>Review in Admin Panel</a></p>"
    );

    // Welcome email
    sendMail($email, 'Welcome to GooseDock — Account Under Review',
        "<p>Hi {$name},</p>
         <p>Thank you for registering on <strong>GooseDock</strong>!</p>
         <p>Your account is under review by Team. You'll receive an email once verified — usually within 24 hours.</p>
         <p>Once verified, you can log in and start " .
         ($role === 'client' ? 'posting tenders' : 'browsing and bidding on tenders') . ".</p>
         <p>Questions? Contact us: " . ADMIN_WHATSAPP . "</p>"
    );

    setFlash('success', 'Registration successful! Your account is under review. You will be emailed once verified.');
    redirect('index.php');
}

// ── LOGIN ─────────────────────────────────────────────────────────────────────
function handleLogin(): never
{
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $ip       = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    if (empty($email) || empty($password)) {
        setFlash('danger', 'Email and password are required.');
        redirect('index.php');
    }

    if (isLoginLocked($email, $ip)) {
        setFlash('danger', 'Too many failed attempts. Please wait ' . LOGIN_LOCKOUT_MINUTES . ' minutes and try again.');
        redirect('index.php');
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        recordLoginAttempt($email, $ip);
        setFlash('danger', 'Invalid email or password. Please try again.');
        redirect('index.php');
    }

    if ($user['status'] === 'banned') {
        setFlash('danger', 'Your account has been banned. Please contact support.');
        redirect('index.php');
    }
    if ($user['status'] === 'suspended') {
        setFlash('warning', 'Your account is temporarily suspended. Please contact support.');
        redirect('index.php');
    }
    if (!$user['verified'] && $user['role'] !== 'admin') {
        setFlash('info', 'Your account is pending verification. You will be emailed once approved.');
        redirect('index.php');
    }

    clearLoginAttempts($email, $ip);
    loginUser($user);
    redirectByRole();
}

// ── LOGOUT ────────────────────────────────────────────────────────────────────
function handleLogout(): never
{
    logoutUser();
    setFlash('success', 'You have been logged out successfully.');
    redirect('index.php');
}

// ── FORGOT PASSWORD ───────────────────────────────────────────────────────────
function handleForgotPassword(): never
{
    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        setFlash('danger', 'Please enter a valid email address.');
        redirect('forgot_password.php');
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT id, name FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Always show success to prevent user enumeration
    setFlash('success', 'If an account exists with that email, a reset link has been sent.');

    if ($user) {
        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $_SESSION['pwd_reset'] = [
            'user_id' => $user['id'],
            'token'   => $token,
            'expires' => $expires,
        ];

        $resetLink = APP_URL . '/reset_password.php?token=' . $token;

        sendMail($email, 'Reset Your GooseDock Password',
            "<p>Hi {$user['name']},</p>
             <p>Click the button below to reset your password. This link expires in 1 hour.</p>
             <p><a href='{$resetLink}' class='btn'>Reset Password</a></p>
             <p>If you didn't request this, ignore this email.</p>"
        );
    }

    redirect('forgot_password.php');
}

// ── RESET PASSWORD ────────────────────────────────────────────────────────────
function handleResetPassword(): never
{
    $token    = trim($_POST['token'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';
    $reset    = $_SESSION['pwd_reset'] ?? null;

    if (!$reset || $reset['token'] !== $token || strtotime($reset['expires']) < time()) {
        setFlash('danger', 'This reset link is invalid or has expired. Please request a new one.');
        redirect('forgot_password.php');
    }

    if (strlen($password) < 8) {
        setFlash('danger', 'Password must be at least 8 characters.');
        redirect('reset_password.php?token=' . urlencode($token));
    }
    if ($password !== $confirm) {
        setFlash('danger', 'Passwords do not match.');
        redirect('reset_password.php?token=' . urlencode($token));
    }

    $db   = getDB();
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $stmt = $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $stmt->execute([$hash, $reset['user_id']]);

    unset($_SESSION['pwd_reset']);

    setFlash('success', 'Password updated successfully. Please log in with your new password.');
    redirect('index.php');
}

// ── Upload helper ─────────────────────────────────────────────────────────────
function handleUpload(array $file, string $subfolder): string|false
{
    if ($file['error'] !== UPLOAD_ERR_OK) return false;
    if ($file['size'] > UPLOAD_MAX_MB * 1024 * 1024) return false;

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, UPLOAD_ALLOWED, true)) return false;

    $dir = UPLOAD_DIR . $subfolder . '/';
    if (!is_dir($dir)) mkdir($dir, 0750, true);

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest     = $dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) return false;

    return $subfolder . '/' . $filename;
}
