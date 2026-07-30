<?php
/**
 * One-time migration: assign agency_pin to all existing agencies that don't have one.
 * Run once from CLI or browser (admin-only). Safe to run multiple times.
 *
 * CLI: php api/migrate_agency_pins.php
 * Web: http://localhost:8081/api/migrate_agency_pins.php  (requires admin session)
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/public_ids.php';

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    requireRole('admin');
    header('Content-Type: text/plain; charset=utf-8');
}

$db   = getDB();
$rows = $db->query("SELECT id, name FROM users WHERE role = 'agency' AND agency_pin IS NULL")->fetchAll();

if (empty($rows)) {
    echo "All agencies already have a PIN. Nothing to do.\n";
    exit;
}

$ok = 0; $fail = 0;
foreach ($rows as $row) {
    $pin = ensureAgencyPin((int)$row['id']);
    if ($pin) {
        echo "Assigned {$pin} → {$row['name']} (id={$row['id']})\n";
        $ok++;
    } else {
        echo "FAILED to assign PIN for {$row['name']} (id={$row['id']})\n";
        $fail++;
    }
}

echo "\nDone. Assigned: {$ok}, Failed: {$fail}\n";
