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
    redirect('login.php');
}

verifyCsrf();

$action = trim($_POST['action'] ?? '');

match ($action) {
    'register'        => handleRegister(),
    'login'           => handleLogin(),
    'logout'          => handleLogout(),
    'forgot_password' => handleForgotPassword(),
    'reset_password'  => handleResetPassword(),
    default           => redirect('login.php'),
};

// ── REGISTER ──────────────────────────────────────────────────────────────────
function handleRegister(): never
{
    $role = $_POST['role'] ?? '';
    if (!in_array($role, ['client', 'agency', 'vendor'], true)) {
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
    // For CLIENTS the company name is optional (individuals are allowed) — fall back to the
    // user's name so the DB column (which is NOT NULL) still has a sensible value.
    // Agencies & vendors still require a business name.
    if ($role === 'client') {
        if ($companyName === '') $companyName = $name;   // graceful fallback, no error
    } else {
        if ($companyName === '') $errors[] = 'Agency name is required.';
    }

    // Client-specific
    $address  = trim($_POST['address']   ?? '');
    $panNo    = strtoupper(trim($_POST['pan_no']    ?? ''));
    $aadharNo = trim($_POST['aadhar_no'] ?? '');

    // Agency-specific
    $licenseNo   = '';
    $city        = '';
    $state       = '';
    $expYears    = 0;
    $citiesOfOps = '';
    $services    = [];
    if ($role === 'agency') {
        $licenseNo   = trim($_POST['license_no']       ?? '');
        $city        = trim($_POST['city']             ?? '');
        $state       = trim($_POST['state']            ?? '');
        $expYears    = (int)($_POST['experience_years'] ?? 0);
        $citiesOfOps = trim($_POST['cities_of_ops']    ?? '');
        $services    = array_filter(array_map('trim', (array)($_POST['services'] ?? [])));
        $agencyPin   = preg_replace('/[^0-9]/', '', trim($_POST['pincode'] ?? ''));
        if (strlen($agencyPin) === 6) {
            $pl = gdLookupPincode($agencyPin);
            if ($pl !== null) { $city = $pl['city']; $state = $pl['state']; }
        }
        if (empty($licenseNo)) $errors[] = 'PSARA License number is required.';
        if (empty($city))      $errors[] = 'Primary city is required.';
        if (empty($state))     $errors[] = 'State is required.';
    }
    if ($role === 'vendor') {
        $category = trim($_POST['category'] ?? '');
        $city     = trim($_POST['city']     ?? '');
        if (empty($category)) $errors[] = 'Vendor category is required.';
        if (empty($city))     $errors[] = 'City is required.';
    }

    // ── E-Sign / Consent (mandatory for all roles, per IT Act 2000) ───────────
    $termsAccepted = (int)($_POST['terms_accepted'] ?? 0) === 1 ? 1 : 0;
    $digitalSig    = trim((string)($_POST['digital_signature'] ?? ''));
    if (!$termsAccepted) {
        $errors[] = 'You must accept the Terms, Privacy & Refund Policy to register.';
    }
    if (strlen($digitalSig) < 3) {
        $errors[] = 'A valid digital signature (your full legal name) is required.';
    }

    if ($errors) {
        setFlash('danger', implode(' ', $errors));
        redirect('register.php');
    }

    // 2-step verification — email must be verified via OTP in this session
    $verifiedEmail = strtolower((string)($_SESSION['reg_otp_verified_email'] ?? ''));
    if ($verifiedEmail === '' || $verifiedEmail !== $email) {
        setFlash('danger', 'Please verify your email with the 6-digit code before completing registration.');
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

    // Handle document upload.
    // handleUpload() returns a bare "subfolder/file.ext"; store the CANONICAL
    // "uploads/subfolder/file.ext" so it matches what the profile-edit flow
    // stores and what api/serve_doc.php resolves. (Root-cause of registration
    // PSARA/verification docs not displaying: the missing "uploads/" prefix.)
    $docPath = null;
    if (!empty($_FILES['document']['name'])) {
        $docPath = handleUpload($_FILES['document'], $role);
        if ($docPath === false) {
            setFlash('danger', 'Document upload failed. Allowed: PDF, JPG, PNG (max 5 MB).');
            redirect('register.php');
        }
        $docPath = gdCanonicalUploadPath($docPath);
    }

    // Agency-specific PSARA license document
    $psaraDocPath = null;
    if ($role === 'agency' && !empty($_FILES['psara_doc']['name'])) {
        $psaraDocPath = handleUpload($_FILES['psara_doc'], 'agency');
        if ($psaraDocPath === false) {
            setFlash('danger', 'PSARA document upload failed. Allowed: PDF, JPG, PNG (max 5 MB).');
            redirect('register.php');
        }
        $psaraDocPath = gdCanonicalUploadPath($psaraDocPath);
    }

    // Insert user — ALL roles require admin approval before they can log in.
    // verified=0 is the canonical login gate; approval_status='pending' layers
    // the richer Pending/Approved/Rejected workflow on top (migration 012).
    ensureApprovalColumns();
    $verified = 0;
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $clientIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    if (str_contains($clientIp, ',')) $clientIp = trim(explode(',', $clientIp)[0]);
    $clientIp = substr($clientIp, 0, 45);
    $userAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    $termsVersion = '1.0';

    $stmt = $db->prepare(
        'INSERT INTO users
            (name, email, password_hash, phone, role, plan_type, verified,
             approval_status, is_approved, status,
             terms_accepted, terms_accepted_at, terms_accepted_ip, terms_version,
             digital_signature, signed_at, user_agent)
         VALUES (?, ?, ?, ?, ?, "normal", ?,
                 "pending", 0, "active",
                 1, NOW(), ?, ?,
                 ?, NOW(), ?)'
    );
    $stmt->execute([$name, $email, $hash, $phone, $role, $verified,
                    $clientIp, $termsVersion,
                    $digitalSig, $userAgent]);
    $userId = (int) $db->lastInsertId();

    // Generate & assign public_id (16-char alphanumeric) + agency_pin for agencies
    require_once __DIR__ . '/../config/public_ids.php';
    ensurePublicId('users', $userId);
    if ($role === 'agency') ensureAgencyPin($userId);

    // Insert profile row
    if ($role === 'client') {
        $stmt = $db->prepare(
            'INSERT INTO clients (user_id, company_name, gst_no, contact_person, address, aadhar_no, pan_no, doc_path)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId, $companyName, $gstNo ?: null, $name,
            $address ?: null, $aadharNo ?: null, $panNo ?: null, $docPath,
        ]);
    } elseif ($role === 'agency') {
        $psaraExpiry = trim($_POST['psara_expiry'] ?? '');
        // Basic validation — must be a date in YYYY-MM-DD format and in the future
        if ($psaraExpiry && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $psaraExpiry) || strtotime($psaraExpiry) <= time())) {
            $psaraExpiry = null;
        }
        $stmt = $db->prepare(
            'INSERT INTO agencies
               (user_id, agency_name, license_no, psara_license_number, psara_expiry, gst_no,
                services_offered, city, state, experience_years, doc_path, psara_doc_path)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId, $companyName, $licenseNo, $licenseNo, $psaraExpiry ?: null,
            $gstNo ?: null,
            $services ? implode(', ', $services) : null,
            $city, $state ?: null, $expYears, $docPath, $psaraDocPath,
        ]);
    } elseif ($role === 'vendor') {
        // Collect all the rich profile data the wizard captured
        $category    = trim($_POST['category'] ?? 'Other');
        $vCity       = trim($_POST['city'] ?? '');
        $vState      = trim($_POST['state'] ?? '') ?: null;
        $vAddress    = trim($_POST['address'] ?? '') ?: null;
        $vPincode    = preg_replace('/[^0-9]/', '', trim($_POST['pincode'] ?? ''));
        if (strlen($vPincode) === 6) {
            $pl = gdLookupPincode($vPincode);
            if ($pl !== null) { $vCity = $pl['city']; $vState = $pl['state']; }
        }
        $vPincode    = $vPincode ?: null;
        $vGst        = trim($_POST['gst_no'] ?? '') ?: null;
        $vExpYears   = (int)($_POST['experience_years'] ?? 0) ?: null;
        $vDescription= trim($_POST['description'] ?? '') ?: null;

        // Handle vendor logo upload (optional)
        $vLogoPath = null;
        if (!empty($_FILES['logo']['name']) && empty($_FILES['logo']['error'])) {
            $vLogoPath = handleUpload($_FILES['logo'], 'vendor');
            if ($vLogoPath === false) $vLogoPath = null;  // soft-fail if logo upload errors
        }

        // Vendor row stays INACTIVE until admin verifies the user account
        $stmt = $db->prepare(
            "INSERT INTO vendors
                (user_id, name, category, contact_person, email, phone, city, state,
                 address, pincode, gst_no, experience_years, description,
                 logo_path, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'inactive')"
        );
        $stmt->execute([
            $userId, $companyName, $category, $name, $email, $phone, $vCity, $vState,
            $vAddress, $vPincode, $vGst, $vExpYears, $vDescription,
            $vLogoPath,
        ]);
        $newVendorId = (int)$db->lastInsertId();
        ensurePublicId('vendors', $newVendorId);
    }

    // Notify admin — subject mirrors the on-screen "Pending Approval" queue.
    $roleTitle = ucfirst($role);
    sendMail(ADMIN_EMAIL, "New {$roleTitle} Registration Pending Approval — GooseDock",
        "<p>A new <strong>{$role}</strong> has registered and is <strong>pending admin approval</strong>.</p>
         <p><strong>Name:</strong> {$name}<br>
            <strong>Email:</strong> {$email}<br>
            <strong>Company:</strong> {$companyName}</p>
         <p><a href='" . APP_URL . "/admin/user_verification.php' class='btn'>Review in User Verification</a></p>"
    );

    // ── Welcome email — VENDOR gets payment-instructions; client/agency get verification-pending ──
    if ($role === 'vendor') {
        $listingFee = number_format(VENDOR_LISTING_FEE);
        $qrUrl      = APP_URL . '/assets/img/phonepe-qr.png';
        // PhonePe QR block — single payment method, prominent QR + scan instructions
        $qrBlock = "<table role='presentation' cellspacing='0' cellpadding='0' border='0' width='100%' style='text-align:center'>
            <tr><td style='padding:6px 0 10px;font-size:13px;font-weight:700;color:#1a1414;line-height:1.55'>
                Open <strong style='color:#5f259f'>PhonePe / Google Pay / Paytm / any UPI app</strong> &rarr; tap <strong>Scan QR</strong> &rarr; pay <strong style='color:#c0654a;font-size:16px'>&#8377;{$listingFee}</strong>
            </td></tr>
            <tr><td align='center' style='padding:12px 0'>
                <img src='{$qrUrl}' alt='PhonePe Payment QR — Pickmen Solutions LLP' width='260' height='260' style='display:block;border:0;outline:none;width:260px;height:260px;background:#000;padding:14px;border-radius:14px;box-shadow:0 6px 18px rgba(0,0,0,.18)'>
            </td></tr>
            <tr><td style='padding:8px 0 0;font-size:11px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:rgba(26,20,20,.55)'>Merchant: Pickmen Solutions LLP</td></tr>
        </table>";
        $vendorBody =
            "<p style='margin:0 0 8px;font-size:18px;font-weight:800;color:#2c6a54'>Hi {$name},</p>" .
            "<p style='margin:0 0 18px;font-size:15px;line-height:1.65;color:#1a1414'>Welcome to <strong>GooseDock</strong> — India's blind tender marketplace. Your vendor account for <strong>{$companyName}</strong> has been created. To go live on our public vendor directory, please complete the one-time listing fee payment below.</p>" .
            emailInfoCard('💳 Listing Fee', "<p style='margin:0;font-size:15px;line-height:1.6'>One-time payment of <strong style='color:#c0654a;font-size:18px'>&#8377;{$listingFee}</strong> to publish your verified profile on <strong>goosedock.com/vendors</strong></p>", 'orange') .
            emailInfoCard('📱 Scan & Pay via UPI', $qrBlock, 'green') .
            "<p style='margin:18px 0 8px;font-size:14px;font-weight:800;color:#1a1414'>Next Steps:</p>" .
            "<ol style='margin:0 0 18px 22px;padding:0;font-size:14px;line-height:1.8;color:#1a1414'>
                <li>Scan the QR above and pay <strong>&#8377;{$listingFee}</strong></li>
                <li>WhatsApp the payment screenshot to <strong style='color:#2c6a54'>" . ADMIN_WHATSAPP . "</strong> mentioning your registered email <em>{$email}</em></li>
                <li>Our team confirms payment and activates your listing within <strong>24 hours</strong></li>
                <li>You'll get an activation email with login link</li>
            </ol>" .
            emailButton(APP_URL . '/login.php', 'Login to Your Account', 'green') .
            "<p style='margin:22px 0 0;font-size:13px;color:rgba(26,20,20,.6);line-height:1.6'>If you've already paid, you can ignore this email — you'll receive a confirmation as soon as our team verifies the transaction.</p>";
        sendMail($email, 'Action Required: Complete Your Vendor Listing Fee — GooseDock', $vendorBody);
    } else {
        $verb = $role === 'client' ? 'posting tenders' : 'browsing and bidding on tenders';
        $userBody =
            "<p style='margin:0 0 8px;font-size:18px;font-weight:800;color:#2c6a54'>Hi {$name},</p>" .
            "<p style='margin:0 0 18px;font-size:15px;line-height:1.65'>Thank you for registering on <strong>GooseDock</strong>! Your <strong>{$role}</strong> account for <em>{$companyName}</em> has been created and is now under review by our verification team.</p>" .
            emailInfoCard('⏳ What Happens Next', "<p style='margin:0;font-size:14px;line-height:1.65'>Our team manually verifies every account to keep the marketplace trusted. You'll receive an activation email — typically within <strong>24 hours</strong> — and can immediately start <strong>{$verb}</strong>.</p>", 'green') .
            emailButton(APP_URL . '/login.php', 'Visit Your Dashboard', 'green') .
            "<p style='margin:22px 0 0;font-size:13px;color:rgba(26,20,20,.6);line-height:1.6'>Questions? WhatsApp us at <a href='https://wa.me/" . ADMIN_WHATSAPP . "' style='color:#c0654a;font-weight:700;text-decoration:none'>" . ADMIN_WHATSAPP . "</a> or reply to this email.</p>";
        sendMail($email, 'Welcome to GooseDock — Account Under Review', $userBody);
    }

    // Consume the verified-email flag so it can't be reused for another registration.
    unset($_SESSION['reg_otp_verified_email'], $_SESSION['reg_otp']);

    setFlash('success', 'Registration submitted! Your account is under review by our team — you\'ll receive an email once verified (usually within 24 hours).');
    redirect('login.php');
}

// ── LOGIN ─────────────────────────────────────────────────────────────────────
function handleLogin(): never
{
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        setFlash('danger', 'Email and password are required.');
        redirect('login.php');
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $lockUntil = getLoginLockUntil($email);
        if ($lockUntil !== null) {
            $remaining = strtotime($lockUntil) - time();
            $minutes   = floor($remaining / 60);
            $seconds   = $remaining % 60;
            $timer     = sprintf('%02d:%02d', $minutes, $seconds);
            $lockUntil = (new DateTimeImmutable($lockUntil, new DateTimeZone(date_default_timezone_get())))->format(DATE_ATOM);
            setFlash('danger', 'Too many failed attempts. Try again in ' . $timer);
            redirect('login.php?email=' . urlencode($email) . '&locked_until=' . urlencode($lockUntil));
        }
    }

    $validPassword = $user && password_verify($password, $user['password_hash']);
    if (!$validPassword) {
        if ($user) {
            recordLoginAttempt($email);
            $lockUntil = getLoginLockUntil($email);
            if ($lockUntil !== null) {
                $remaining = strtotime($lockUntil) - time();
                $minutes   = floor($remaining / 60);
                $seconds   = $remaining % 60;
                $timer     = sprintf('%02d:%02d', $minutes, $seconds);
                $lockUntil = (new DateTimeImmutable($lockUntil, new DateTimeZone(date_default_timezone_get())))->format(DATE_ATOM);
                setFlash('danger', 'Too many failed attempts. Try again in ' . $timer);
                redirect('login.php?email=' . urlencode($email) . '&locked_until=' . urlencode($lockUntil));
            }
        }

        setFlash('danger', 'Invalid email or password. Please try again.');
        redirect('login.php?email=' . urlencode($email));
    }

    clearLoginAttempts($email);

    if ($user['status'] === 'banned') {
        setFlash('danger', 'Your account has been banned. Please contact support.');
        redirect('login.php');
    }
    if ($user['status'] === 'suspended') {
        setFlash('warning', 'Your account is temporarily suspended. Please contact support.');
        redirect('login.php');
    }
    // ── Approval gate (Pending / Rejected / Approved) ─────────────────────────
    // `verified` remains the hard gate; approval_status drives the messaging.
    // Admins & managers are never gated by approval.
    if ($user['role'] !== 'admin' && $user['role'] !== 'manager') {
        ensureApprovalColumns();
        // Re-read the approval fields (older sessions / DBs may lack them in $user).
        $ap = $db->prepare('SELECT approval_status, rejected_reason FROM users WHERE id = ? LIMIT 1');
        $ap->execute([$user['id']]);
        $apRow = $ap->fetch(PDO::FETCH_ASSOC) ?: [];
        $approvalStatus = $apRow['approval_status'] ?? ($user['verified'] ? 'approved' : 'pending');

        if ($approvalStatus === 'rejected') {
            $reason = trim((string)($apRow['rejected_reason'] ?? ''));
            $msg = 'Your profile was rejected by the administrator.';
            if ($reason !== '') $msg .= ' Reason: ' . $reason;
            setFlash('danger', $msg);
            redirect('login.php');
        }
        if ($approvalStatus !== 'approved' || !$user['verified']) {
            setFlash('info', 'Your profile has been created successfully and is currently pending Admin approval. You will receive access once your account has been approved.');
            redirect('login.php');
        }
    }

    loginUser($user);

    // Honour ?redirect=... only if it's a same-origin app path
    $redirect = trim((string)($_POST['redirect'] ?? ''));
    if ($redirect !== '' && preg_match('#^/[A-Za-z0-9_/.\-?=&%]*$#', $redirect)) {
        // Strip any leading APP base if duplicated
        $base = parse_url(APP_URL, PHP_URL_PATH) ?: '';
        if ($base && str_starts_with($redirect, $base . '/')) {
            $redirect = substr($redirect, strlen($base));
        }
        header('Location: ' . APP_URL . $redirect);
        exit;
    }
    redirectByRole();
}

// ── LOGOUT ────────────────────────────────────────────────────────────────────
function handleLogout(): never
{
    logoutUser();
    setFlash('success', 'You have been logged out successfully.');
    redirect('login.php');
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

        // Invalidate older unused tokens for this user (one-active-link policy)
        $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
           ->execute([$user['id']]);
        // Insert new token in DB so it works across any browser/device
        $db->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)')
           ->execute([$user['id'], $token, $expires]);

        $resetLink = APP_URL . '/reset_password.php?token=' . $token;

        sendMail($email, 'Reset Your GooseDock Password',
            "<p>Hi {$user['name']},</p>
             <p>Click the button below to reset your password. This link expires in <strong>1 hour</strong>.</p>
             <p style='margin:20px 0'><a href='{$resetLink}' style='display:inline-block;background:#2c6a54;color:#fff;padding:12px 24px;text-decoration:none;font-weight:700;letter-spacing:.5px'>Reset Password →</a></p>
             <p style='font-size:13px;color:#6b6b6b'>Or copy this link: <br><code style='word-break:break-all'>{$resetLink}</code></p>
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

    $db = getDB();
    $stmt = $db->prepare('SELECT user_id, expires_at, used_at FROM password_resets WHERE token = ? LIMIT 1');
    $stmt->execute([$token]);
    $reset = $stmt->fetch();

    if (!$reset || $reset['used_at'] !== null || strtotime($reset['expires_at']) < time()) {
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

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $reset['user_id']]);

    // Mark token as used (one-time only)
    $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE token = ?')->execute([$token]);

    setFlash('success', 'Password updated successfully. Please log in with your new password.');
    redirect('login.php');
}

// ── Upload helpers ────────────────────────────────────────────────────────────

/**
 * Normalise a stored upload path to the canonical "uploads/subfolder/file.ext"
 * form used across the app (profile-edit flow + api/serve_doc.php resolution).
 * Idempotent: a path that already starts with "uploads/" is returned unchanged.
 */
function gdCanonicalUploadPath(string $path): string
{
    $path = ltrim(trim($path), '/');
    if ($path === '') return $path;
    if (str_starts_with($path, 'uploads/')) return $path;
    return 'uploads/' . $path;
}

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
