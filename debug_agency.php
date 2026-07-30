<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);

echo "<pre style='font:13px monospace;padding:20px;background:#f5f5f5'>";

// Step by step — find which require fails
echo "Step 1: config/auth.php\n";
require_once __DIR__ . '/config/auth.php';
echo "OK\n";

echo "Step 2: config/db.php\n";
require_once __DIR__ . '/config/db.php';
echo "OK\n";

echo "Step 3: config/notif_count.php\n";
require_once __DIR__ . '/config/notif_count.php';
echo "OK\n";

echo "Step 4: config/agency_scorecard.php\n";
require_once __DIR__ . '/config/agency_scorecard.php';
echo "OK\n";

echo "Step 5: agency/includes/sidebar.php\n";
// Don't actually include it, just check it exists
echo (file_exists(__DIR__ . '/agency/includes/sidebar.php') ? "EXISTS" : "MISSING") . "\n";

echo "\nAll config includes OK\n";
echo "\nFunctions available:\n";
$fns = ['countActiveBidsThisMonth','ensureBidConsumedColumn','ensureAgencyPin',
        'ensurePremiumDateColumns','agencyScorecard','formatDeadlineDisplay',
        'daysUntilDeadline','agencyPinBadge','agencyPinBadgeAssets','isPremium',
        'currentUserId','currentUser','getDB','requireRole'];
foreach ($fns as $fn) {
    echo "  $fn: " . (function_exists($fn) ? 'OK' : 'MISSING') . "\n";
}

echo "\nFiles check:\n";
$files = [
    'config/helpers.php',
    'config/public_ids.php',
    'config/agency_scorecard.php',
    'config/agency_profile.php',
    'config/notif_count.php',
    'agency/includes/sidebar.php',
    'includes/topbar-brand.php',
    'includes/topbar-user.php',
];
foreach ($files as $f) {
    echo "  $f: " . (file_exists(__DIR__ . '/' . $f) ? 'EXISTS' : 'MISSING') . "\n";
}
echo "</pre>";
