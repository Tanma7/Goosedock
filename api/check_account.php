<?php
/**
 * GooseDock — Real-time duplicate-account check
 * GET /api/check_account.php?email=foo@bar.com
 * GET /api/check_account.php?phone=9876543210
 *
 * Returns JSON: {"ok": true, "exists": bool, "field": "email"|"phone"}
 * Read-only, no auth, no CSRF — only checks existence of a normalized value.
 * Rate-limited per-IP to discourage enumeration scrapes.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'GET only']);
    exit;
}

$emailRaw = isset($_GET['email']) ? strtolower(trim((string)$_GET['email'])) : '';
$phoneRaw = isset($_GET['phone']) ? trim((string)$_GET['phone']) : '';

// Lightweight per-IP rate-limit: 60 requests per 60 seconds (rolling, file-cache)
$ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
if (str_contains($ip, ',')) $ip = trim(explode(',', $ip)[0]);
$rlDir = sys_get_temp_dir() . '/gd_rl';
if (!is_dir($rlDir)) @mkdir($rlDir, 0777, true);
$rlFile = $rlDir . '/check_' . md5($ip);
$now = time();
$hits = [];
if (is_file($rlFile)) {
    $raw = @file_get_contents($rlFile);
    $hits = $raw ? array_filter(array_map('intval', explode(',', $raw)), fn($t) => $t > $now - 60) : [];
}
if (count($hits) >= 60) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many requests']);
    exit;
}
$hits[] = $now;
@file_put_contents($rlFile, implode(',', $hits), LOCK_EX);

try {
    $db = getDB();
    if ($emailRaw !== '') {
        if (!filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['ok' => true, 'exists' => false, 'field' => 'email']);
            exit;
        }
        $stmt = $db->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$emailRaw]);
        echo json_encode(['ok' => true, 'exists' => (bool)$stmt->fetchColumn(), 'field' => 'email']);
        exit;
    }
    if ($phoneRaw !== '') {
        $digits = preg_replace('/\D+/', '', $phoneRaw);
        if (strlen($digits) < 10) {
            echo json_encode(['ok' => true, 'exists' => false, 'field' => 'phone']);
            exit;
        }
        // Match the last 10 digits to ignore +91 / spaces / dashes formatting drift.
        // Nested REPLACE keeps this compatible with MySQL 5.7+ (no REGEXP_REPLACE dependency).
        $tail = substr($digits, -10);
        $sql = "SELECT 1 FROM users
                WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')
                      LIKE CONCAT('%', ?) LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute([$tail]);
        echo json_encode(['ok' => true, 'exists' => (bool)$stmt->fetchColumn(), 'field' => 'phone']);
        exit;
    }
    echo json_encode(['ok' => false, 'error' => 'email or phone required']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'lookup failed']);
}
