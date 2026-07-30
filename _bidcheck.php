<?php
/* TEMP DIAGNOSTIC — confirms the bid-submit DB path on production.
   Read-only: the test INSERT is rolled back. Token-guarded.
   Open:  https://goosedock.com/_bidcheck.php?key=gd-bidcheck-9f3a
   Paste the output. DELETE this file afterwards. */
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
header('Content-Type: text/plain');

if (($_GET['key'] ?? '') !== 'gd-bidcheck-9f3a') {
    http_response_code(403);
    exit("forbidden\n");
}

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/public_ids.php';

$db = getDB();
echo "PHP " . PHP_VERSION . "   DB " . DB_NAME . "\n";
echo str_repeat('-', 50) . "\n";

echo "bids columns BEFORE:\n  ";
echo implode(', ', $db->query('SHOW COLUMNS FROM bids')->fetchAll(PDO::FETCH_COLUMN)) . "\n\n";

echo "ensureBidColumns(): ";
try { ensureBidColumns(); echo "OK\n"; }
catch (\Throwable $e) { echo "FAIL: " . $e->getMessage() . "\n"; }

echo "bids columns AFTER:\n  ";
echo implode(', ', $db->query('SHOW COLUMNS FROM bids')->fetchAll(PDO::FETCH_COLUMN)) . "\n\n";

echo "test INSERT + ensurePublicId (rolled back):\n";
try {
    $t = $db->query("SELECT id, client_id FROM tenders WHERE status IN ('live','accepted') LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $a = $db->query("SELECT id FROM users WHERE role='agency' LIMIT 1")->fetchColumn();
    if (!$t || !$a) {
        echo "  SKIP — no live tender or agency to test with\n";
    } else {
        $db->beginTransaction();
        $db->prepare(
            "INSERT INTO bids (tender_id,agency_id,quoted_price,num_guards,start_date,shift_coverage,
             terms,contact_preference,bid_note,documents,gst_inclusive,status)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,'submitted')"
        )->execute([$t['id'], $a, 100000, 1, date('Y-m-d'), '', '', 'whatsapp', null, null, 0]);
        $bid = (int)$db->lastInsertId();
        ensurePublicId('bids', $bid);
        $db->rollBack();
        echo "  OK — full bid write path works (test bid id $bid, rolled back)\n";
    }
} catch (\Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    echo "  FAIL: " . get_class($e) . ": " . $e->getMessage() . "\n";
    echo "  @ " . basename($e->getFile()) . ":" . $e->getLine() . "\n";
}

echo str_repeat('-', 50) . "\nDONE — delete this file.\n";
