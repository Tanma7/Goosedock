<?php
/**
 * GooseDock — Application Configuration (AUTO-DETECTING)
 * One file for BOTH environments — upload the whole project as-is.
 *
 *   localhost / 127.x / 192.168.x  →  DEVELOPMENT (XAMPP MySQL)
 *   any other host (goosedock.com) →  PRODUCTION  (Hostinger MySQL)
 *   CLI: Windows → development · Linux (Hostinger) → production
 */

declare(strict_types=1);

// ── Environment detection ────────────────────────────────────────────────────
$__host = strtolower($_SERVER['HTTP_HOST'] ?? '');
if ($__host !== '') {
    $__isLocal = (strpos($__host, 'localhost') === 0)
              || (strpos($__host, '127.') === 0)
              || (strpos($__host, '192.168.') === 0);
} else {
    // CLI (no host): dev machine is Windows, Hostinger is Linux
    $__isLocal = (PHP_OS_FAMILY === 'Windows');
}

define('APP_ENV',  $__isLocal ? 'development' : 'production');
define('APP_NAME', 'GooseDock');
define('APP_URL',  $__isLocal ? 'http://localhost/goosedock' : 'https://goosedock.com'); // No trailing slash

date_default_timezone_set('Asia/Kolkata');

// ── Database ──────────────────────────────────────────────────────────────────
define('DB_PORT', '3306');
define('DB_HOST', 'localhost');

if ($__isLocal) {
    // Local XAMPP MySQL / MariaDB
    define('DB_NAME', 'goosedock');
    define('DB_USER', 'root');
    define('DB_PASS', '');
} else {
    // Hostinger MySQL
    define('DB_NAME', 'u571561899_goosedockweb');
    define('DB_USER', 'u571561899_goosedockweb');
    define('DB_PASS', 'Goosedock@2026');
}

// ── Session ───────────────────────────────────────────────────────────────────
define('SESSION_NAME',     'sb_session');
define('SESSION_LIFETIME', 3600 * 8);  // 8 hours

// ── Security ──────────────────────────────────────────────────────────────────
define('CSRF_TOKEN_NAME',       '_csrf_token');
define('LOGIN_MAX_ATTEMPTS',    3);
define('LOGIN_LOCKOUT_MINUTES', 5);
define('BCRYPT_COST',           12);

// ── Uploads ───────────────────────────────────────────────────────────────────
define('UPLOAD_DIR',      __DIR__ . '/../uploads/');
define('UPLOAD_MAX_MB',   10);   // must stay <= PHP upload_max_filesize / post_max_size (currently 40M)
define('UPLOAD_ALLOWED',  ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'doc', 'docx']);
// Comma-joined ".ext" list for HTML file-input accept="" attributes.
define('UPLOAD_ACCEPT',   '.' . implode(',.', UPLOAD_ALLOWED));

// ── Agency Commission Rates ──────────────────────────────────────────────────
define('COMMISSION_NORMAL_PCT',  2.0);
define('COMMISSION_PREMIUM_PCT', 1.0);

// ── Client Billing Model ─────────────────────────────────────────────────────
define('CLIENT_FREE_TENDERS',     999999); // unlimited free tenders
define('CLIENT_OVERAGE_FEE',      0);      // ₹0 — tender posting is fully free
define('CLIENT_REVISION_FEE',     500);

// ── Agency Membership Limits & Pricing ───────────────────────────────────────
define('NORMAL_BID_LIMIT',    3);
define('HIGH_TICKET_THRESHOLD', 1000000);
define('AGENCY_PREMIUM_ANNUAL',    11500);
define('AGENCY_PREMIUM_MONTHLY',   AGENCY_PREMIUM_ANNUAL);  // annual-only — alias kept for legacy code
define('AGENCY_BID_CREDIT_PRICE',  1000);  // ₹ per bid credit
define('AGENCY_BID_CREDIT_COUNT',  1);     // bids per pack
define('AGENCY_BACKOUT_FEE',       500);

// ── Vendor Listing Fee ───────────────────────────────────────────────────────
define('VENDOR_LISTING_FEE',       3400);

// ── Legacy alias ──────────────────────────────────────────────────────────────
define('NORMAL_TENDER_LIMIT', CLIENT_FREE_TENDERS);

// ── Admin Contact ─────────────────────────────────────────────────────────────
define('ADMIN_EMAIL',     'info@goosedock.com');
define('ADMIN_WHATSAPP',  '+919993099947');
define('ADMIN_UPI',       'GooseDock@upi');   // ⚠ Replace with real UPI ID

// ── SMTP / PHPMailer (Hostinger Email — info@goosedock.com) ──────────────────
define('SMTP_HOST',       'smtp.hostinger.com');
define('SMTP_PORT',       465);
define('SMTP_SECURE',     'ssl');
define('SMTP_USER',       'info@goosedock.com');
define('SMTP_PASS',       'Goosedock@2026');
define('SMTP_FROM_NAME',  'GooseDock');
define('SMTP_FROM_EMAIL', 'info@goosedock.com');

// ── Error Handling ────────────────────────────────────────────────────────────
if (APP_ENV === 'development') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/../logs/php_errors.log');
}

// ── Helper functions ─────────────────────────────────────────────────────────
require_once __DIR__ . '/helpers.php';

// ── Session bootstrap ─────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => (APP_ENV === 'production'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}
