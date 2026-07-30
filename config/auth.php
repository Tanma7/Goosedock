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
        /* If this is an AJAX/JSON endpoint (Content-Type already application/json), respond in JSON. */
        $isJson = false;
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'application/json') !== false) { $isJson = true; break; }
        }
        if ($isJson || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
                   || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false)) {
            die(json_encode(['error' => 'Invalid or expired session token. Please reload the page.']));
        }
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
        setFlash('warning', 'Please sign in to continue.');
        header('Location: ' . APP_URL . '/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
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
    ensurePremiumDateColumns();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['role']    = $user['role'];
    $_SESSION['user']    = [
        'id'                 => $user['id'],
        'name'               => $user['name'],
        'email'              => $user['email'],
        'role'               => $user['role'],
        'plan_type'          => $user['plan_type'],
        'verified'           => $user['verified'],
        'approval_status'    => $user['approval_status'] ?? ($user['verified'] ? 'approved' : 'pending'),
        'is_approved'        => $user['is_approved'] ?? ($user['verified'] ? 1 : 0),
        'premium_start_date' => $user['premium_start_date'] ?? null,
        'premium_end_date'   => $user['premium_end_date'] ?? null,
    ];
}

/**
 * Self-heal the User Approval Workflow columns on `users`.
 *
 * Adds approval_status / is_approved / approved_by / approved_at /
 * rejected_at / rejected_reason if a DB predates migration 012, then
 * backfills already-verified users (and admins) to 'approved' so the
 * existing `verified` login gate keeps letting them in. Idempotent and
 * runs at most once per request. Mirrors ensureLoginLockColumns().
 */
function ensureApprovalColumns(): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $db = getDB();
    $existing = $db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    $alter = [];
    if (!in_array('approval_status', $existing, true)) {
        $alter[] = "ADD COLUMN `approval_status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' AFTER `verified`";
    }
    if (!in_array('is_approved', $existing, true)) {
        $alter[] = "ADD COLUMN `is_approved` TINYINT(1) NOT NULL DEFAULT 0 AFTER `approval_status`";
    }
    if (!in_array('approved_by', $existing, true)) {
        $alter[] = "ADD COLUMN `approved_by` INT UNSIGNED NULL AFTER `is_approved`";
    }
    if (!in_array('approved_at', $existing, true)) {
        $alter[] = "ADD COLUMN `approved_at` DATETIME NULL AFTER `approved_by`";
    }
    if (!in_array('rejected_at', $existing, true)) {
        $alter[] = "ADD COLUMN `rejected_at` DATETIME NULL AFTER `approved_at`";
    }
    if (!in_array('rejected_reason', $existing, true)) {
        $alter[] = "ADD COLUMN `rejected_reason` TEXT NULL AFTER `rejected_at`";
    }
    if ($alter) {
        $db->exec('ALTER TABLE users ' . implode(', ', $alter));
        // Backfill so currently-loginable users are not locked out.
        $db->exec(
            "UPDATE users SET approval_status='approved', is_approved=1,
                    approved_at=COALESCE(approved_at, created_at, NOW())
             WHERE approval_status='pending' AND (verified=1 OR role IN ('admin','manager'))"
        );
    }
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

function ensureLoginLockColumns(): void
{
    $db = getDB();
    $columns = [];
    $stmt = $db->query('SHOW COLUMNS FROM users');
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[] = $row['Field'];
    }

    if (!in_array('failed_attempts', $columns, true) || !in_array('lock_until', $columns, true)) {
        $alter = [];
        if (!in_array('failed_attempts', $columns, true)) {
            $alter[] = 'ADD COLUMN failed_attempts INT NOT NULL DEFAULT 0 AFTER status';
        }
        if (!in_array('lock_until', $columns, true)) {
            $alter[] = 'ADD COLUMN lock_until DATETIME NULL AFTER failed_attempts';
        }
        if ($alter) {
            $db->exec('ALTER TABLE users ' . implode(', ', $alter));
        }
    }
}

function isLoginLocked(string $email): bool
{
    return getLoginLockUntil($email) !== null;
}

function getLoginLockUntil(string $email): ?string
{
    ensureLoginLockColumns();
    $db   = getDB();
    $stmt = $db->prepare('SELECT failed_attempts, lock_until FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || empty($user['lock_until'])) {
        return null;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
    $lockUntil = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $user['lock_until'], new DateTimeZone(date_default_timezone_get()));
    if (!$lockUntil || $lockUntil <= $now) {
        $stmt = $db->prepare('UPDATE users SET failed_attempts = 0, lock_until = NULL WHERE email = ?');
        $stmt->execute([$email]);
        return null;
    }

    return $user['lock_until'];
}

function recordLoginAttempt(string $email): void
{
    ensureLoginLockColumns();
    $db   = getDB();
    $stmt = $db->prepare('SELECT failed_attempts, lock_until FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        return;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
    $lockUntil = null;
    if (!empty($user['lock_until'])) {
        $lockUntil = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $user['lock_until'], new DateTimeZone(date_default_timezone_get()));
    }

    if ($lockUntil !== null && $lockUntil > $now) {
        // User is already locked; keep the existing lock until it naturally expires.
        return;
    }

    $attempts = (int)$user['failed_attempts'] + 1;
    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        $lockUntil = $now->modify('+' . LOGIN_LOCKOUT_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $stmt = $db->prepare('UPDATE users SET failed_attempts = ?, lock_until = ? WHERE email = ?');
        $stmt->execute([$attempts, $lockUntil, $email]);
    } else {
        $stmt = $db->prepare('UPDATE users SET failed_attempts = ?, lock_until = NULL WHERE email = ?');
        $stmt->execute([$attempts, $email]);
    }
}

function clearLoginAttempts(string $email): void
{
    ensureLoginLockColumns();
    $db   = getDB();
    $stmt = $db->prepare('UPDATE users SET failed_attempts = 0, lock_until = NULL WHERE email = ?');
    $stmt->execute([$email]);
}

// ── Membership guards ─────────────────────────────────────────────────────────

/**
 * Ensure premium_start_date / premium_end_date columns exist.
 * Mirrors the ensureLoginLockColumns() pattern for zero-downtime deploys.
 */
function ensurePremiumDateColumns(): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $db = getDB();
    $existing = $db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    $alter = [];
    if (!in_array('premium_start_date', $existing, true)) {
        $alter[] = "ADD COLUMN `premium_start_date` DATETIME NULL DEFAULT NULL AFTER `plan_type`";
    }
    if (!in_array('premium_end_date', $existing, true)) {
        $alter[] = "ADD COLUMN `premium_end_date` DATETIME NULL DEFAULT NULL AFTER `premium_start_date`";
    }
    if ($alter) {
        $db->exec('ALTER TABLE users ' . implode(', ', $alter));
    }
}

/**
 * Ensure bids_consumed column exists on users table.
 * Permanent all-time counter — only ever increases on bid submission.
 * Backfills existing agencies from the bids table on first run.
 */
/**
 * Returns the commission rate as a decimal fraction for the given agency.
 *   0.01  →  active Premium subscription
 *   0.02  →  Normal plan, or Premium that has expired
 *
 * Reads directly from the database (safe for API endpoints without a session).
 * Performs the same lazy expiry that isPremium() does when it finds an expired row.
 *
 * Usage:
 *   $rate = getAgencyCommissionRate($agencyId);          // 0.01 or 0.02
 *   $amount = $contractValue * $rate;                    // commission amount
 *   $ratePct = $rate * 100;                              // 1.0 or 2.0 for DB storage
 */
function getAgencyCommissionRate(int $agencyUserId): float
{
    $db = getDB();
    ensurePremiumDateColumns();
    $stmt = $db->prepare("SELECT plan_type, premium_end_date FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$agencyUserId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || ($row['plan_type'] ?? 'normal') !== 'premium') {
        return COMMISSION_NORMAL_PCT / 100;
    }
    $end = $row['premium_end_date'];
    // NULL end_date = legacy perpetual premium (admin never set an expiry)
    if ($end !== null && strtotime($end) <= time()) {
        // Expired — lazy downgrade to keep DB consistent
        $db->prepare("UPDATE users SET plan_type='normal' WHERE id=? AND plan_type='premium' AND premium_end_date IS NOT NULL AND premium_end_date < NOW()")->execute([$agencyUserId]);
        return COMMISSION_NORMAL_PCT / 100;
    }
    return COMMISSION_PREMIUM_PCT / 100;
}

function ensureBidConsumedColumn(): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $db = getDB();
    $existing = $db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('bids_consumed', $existing, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN `bids_consumed` INT NOT NULL DEFAULT 0 AFTER `bid_credits`");
        // Backfill from existing bids so the counter reflects historical submissions.
        $db->exec(
            "UPDATE users u SET u.bids_consumed = (SELECT COUNT(*) FROM bids b WHERE b.agency_id = u.id) WHERE u.role = 'agency'"
        );
    }
}

/**
 * Ensure the optional bid-detail columns exist on the bids table.
 * These were added after the original schema shipped, so a production DB
 * created from an older schema (or where a migration never ran) may be
 * missing them — which makes every bid INSERT/UPDATE fatal with
 * "Unknown column". Idempotent and runs at most once per request.
 */
function ensureBidColumns(): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $db = getDB();
    $existing = $db->query('SHOW COLUMNS FROM bids')->fetchAll(PDO::FETCH_COLUMN);
    $alter = [];
    if (!in_array('contact_preference', $existing, true)) {
        $alter[] = "ADD COLUMN `contact_preference` VARCHAR(20) DEFAULT 'whatsapp' AFTER `documents`";
    }
    if (!in_array('bid_note', $existing, true)) {
        $alter[] = "ADD COLUMN `bid_note` TEXT DEFAULT NULL AFTER `contact_preference`";
    }
    if (!in_array('gst_inclusive', $existing, true)) {
        $alter[] = "ADD COLUMN `gst_inclusive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `bid_note`";
    }
    // public_id is read by ensurePublicId() right after the INSERT (an unguarded
    // SELECT) — a missing column 500s there too, so heal it here.
    if (!in_array('public_id', $existing, true)) {
        $alter[] = "ADD COLUMN `public_id` CHAR(16) DEFAULT NULL AFTER `id`";
    }
    if ($alter) {
        $db->exec('ALTER TABLE bids ' . implode(', ', $alter));
    }
}

function isPremium(): bool
{
    if (($_SESSION['user']['plan_type'] ?? 'normal') !== 'premium') return false;
    $endDate = $_SESSION['user']['premium_end_date'] ?? null;
    // Legacy rows (no end date set) remain premium indefinitely.
    if ($endDate === null) return true;
    if (strtotime($endDate) > time()) return true;
    // Subscription expired — lazy downgrade in DB and session.
    $uid = currentUserId();
    if ($uid) {
        $db = getDB();
        $db->prepare(
            "UPDATE users SET plan_type='normal'
             WHERE id=? AND plan_type='premium' AND premium_end_date IS NOT NULL AND premium_end_date < NOW()"
        )->execute([$uid]);
    }
    $_SESSION['user']['plan_type'] = 'normal';
    return false;
}

/**
 * Clients are never hard-blocked from posting tenders.
 * After the free allowance, each extra tender incurs CLIENT_OVERAGE_FEE on deal close.
 * Kept as a function returning true for backward compatibility.
 */
function checkTenderLimit(int $clientUserId): bool
{
    return true;
}

/** Returns how many tenders this client has posted in the current month. */
function clientTendersThisMonth(int $clientUserId): int
{
    $db = getDB();
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM tenders
         WHERE client_id = ? AND MONTH(created_at) = MONTH(NOW()) AND YEAR(created_at) = YEAR(NOW())"
    );
    $stmt->execute([$clientUserId]);
    return (int) $stmt->fetchColumn();
}

/** Count of tenders that will incur overage fees this month (max(0, count - free)). */
function clientOverageCount(int $clientUserId): int
{
    return max(0, clientTendersThisMonth($clientUserId) - CLIENT_FREE_TENDERS);
}

/**
 * Count bids that currently consume a monthly slot.
 * Only "active" bids are counted: not withdrawn/rejected, and whose tender
 * still exists and hasn't been cancelled (closed) or rejected.
 * When a tender is hard-deleted, orphaned bid rows are excluded by the INNER JOIN.
 */
function countActiveBidsThisMonth(int $agencyUserId): int
{
    $db   = getDB();
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM bids b
         INNER JOIN tenders t ON t.id = b.tender_id
         WHERE b.agency_id = ?
           AND MONTH(b.created_at) = MONTH(NOW())
           AND YEAR(b.created_at)  = YEAR(NOW())
           AND b.status NOT IN ('withdrawn','rejected')
           AND t.status NOT IN ('closed','rejected')"
    );
    $stmt->execute([$agencyUserId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Self-heal the monthly bid-usage counter columns on `users`.
 * `bids_used_period` (YYYY-MM) + `bids_used_count` track free bids consumed in
 * the current month. Unlike active-bid counting, this is permanent: withdrawing
 * a bid never decrements it — it only resets when a new month begins.
 */
function ensureBidUsageColumns(): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $db = getDB();
    $existing = $db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    $alter = [];
    if (!in_array('bids_used_period', $existing, true)) {
        $alter[] = "ADD COLUMN `bids_used_period` CHAR(7) DEFAULT NULL AFTER `bid_credits`";
    }
    if (!in_array('bids_used_count', $existing, true)) {
        $alter[] = "ADD COLUMN `bids_used_count` INT NOT NULL DEFAULT 0 AFTER `bids_used_period`";
    }
    if ($alter) {
        $db->exec('ALTER TABLE users ' . implode(', ', $alter));
    }
}

/**
 * Free bids the agency has consumed in the CURRENT month (0..NORMAL_BID_LIMIT+).
 * Lazily treats a stored period from a previous month as 0 (monthly reset).
 */
function bidsUsedThisMonth(int $agencyUserId): int
{
    $db = getDB();
    ensureBidUsageColumns();
    $stmt = $db->prepare("SELECT bids_used_period, bids_used_count FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$agencyUserId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return 0;
    return ($row['bids_used_period'] === date('Y-m')) ? (int)$row['bids_used_count'] : 0;
}

/**
 * Permanently consume one bid from the agency's bucket. Call EXACTLY once per
 * new bid or re-bid — never on an edit. Premium agencies are unlimited (no-op).
 * Order: free monthly slots (NORMAL_BID_LIMIT) first, then purchased bid_credits.
 * Withdrawals never refund; the free counter only resets at month start.
 */
function consumeBid(int $agencyUserId): void
{
    if (isPremium()) return;
    $db = getDB();
    ensureBidUsageColumns();
    $period = date('Y-m');
    $stmt = $db->prepare("SELECT bids_used_period, bids_used_count FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$agencyUserId]);
    $row  = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $used = (($row['bids_used_period'] ?? null) === $period) ? (int)$row['bids_used_count'] : 0;

    if ($used < NORMAL_BID_LIMIT) {
        // Use a free monthly slot (also stamps/resets the period).
        $db->prepare("UPDATE users SET bids_used_period = ?, bids_used_count = ? WHERE id = ?")
           ->execute([$period, $used + 1, $agencyUserId]);
    } else {
        // Free slots exhausted — spend one purchased credit (floored at 0).
        $db->prepare("UPDATE users SET bid_credits = GREATEST(0, COALESCE(bid_credits,0) - 1) WHERE id = ?")
           ->execute([$agencyUserId]);
    }
}

function checkBidLimit(int $agencyUserId): bool
{
    if (isPremium()) return true;
    $db = getDB();
    // Free monthly slots still available?
    if (bidsUsedThisMonth($agencyUserId) < NORMAL_BID_LIMIT) return true;
    // Otherwise the agency must have purchased credits left to spend.
    $cr = $db->prepare("SELECT COALESCE(bid_credits,0) FROM users WHERE id = ?");
    $cr->execute([$agencyUserId]);
    return (int)$cr->fetchColumn() > 0;
}

// ── XSS ──────────────────────────────────────────────────────────────────────

if (!function_exists('e')) {
    function e(?string $value): string
    {
        // Nullable: many DB columns are NULL; render them as empty rather than
        // throwing a TypeError under strict_types (which surfaces as a 500).
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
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
        'client'  => redirect('client/dashboard.php'),
        'agency'  => redirect('agency/dashboard.php'),
        'vendor'  => redirect('vendor/dashboard.php'),
        'admin'   => redirect('admin/dashboard.php'),
        'manager' => redirect('manager/dashboard.php'),
        default   => redirect('index.php'),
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

/**
 * Resolve an upload path (stored in DB) to a public URL.
 *
 * handleUpload() returns paths like "vendor/abc.png" (subfolder + filename),
 * but the actual file lives in /uploads/vendor/abc.png.  Older rows may
 * already include "uploads/" or be a full URL.  This normalises all three.
 */
function uploadUrl(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path))   return $path;
    if (str_starts_with($path, 'uploads/'))   return rtrim(APP_URL, '/') . '/' . $path;
    if (str_starts_with($path, '/uploads/'))  return rtrim(APP_URL, '/') . $path;
    // Bare "subfolder/file.ext" (the new handleUpload return shape)
    return rtrim(APP_URL, '/') . '/uploads/' . ltrim($path, '/');
}

// ── Google Analytics 4 — inject into every HTML response ─────────────────────
if (!defined('_GA4_OB')) {
    define('_GA4_OB', true);
    ob_start(static function (string $buf): string {
        if (stripos($buf, '<head') === false) return $buf;
        $snippet = "<!-- Google tag (gtag.js) -->\n"
            . "<script async src=\"https://www.googletagmanager.com/gtag/js?id=G-HWFFJTL281\"></script>\n"
            . "<script>\n"
            . "window.dataLayer = window.dataLayer || [];\n"
            . "function gtag(){dataLayer.push(arguments);}\n"
            . "gtag('js', new Date());\n"
            . "gtag('config', 'G-HWFFJTL281');\n"
            . "</script>";
        return (string) preg_replace('/<head([^>]*)>/i', '<head$1>' . "\n" . $snippet, $buf, 1);
    });
}
