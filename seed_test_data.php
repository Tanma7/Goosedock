<?php
/**
 * GooseDock — Test Data Seeder
 * Run once: http://localhost:8081/seed_test_data.php
 * DELETE this file after seeding.
 */
require_once __DIR__ . '/config/db.php';
$db = getDB();

// Safety: only run in dev
if (APP_ENV !== 'development') { die('Only runs in development.'); }

$db->exec("SET FOREIGN_KEY_CHECKS=0");
$db->exec("DELETE FROM bids WHERE agency_id > 1");
$db->exec("DELETE FROM tenders WHERE client_id > 1");
$db->exec("DELETE FROM users WHERE id > 2 AND role != 'admin'");
$db->exec("SET FOREIGN_KEY_CHECKS=1");

$log = [];

/* ── 1. Clients ─────────────────────────────────────────────────── */
$clientPass = password_hash('Client@1234', PASSWORD_BCRYPT, ['cost' => 12]);

$clients = [
    ['CLT-00000001', 'Reliance Industries Ltd', 'client@reliancesec.com', '9820001001', 'Mumbai'],
    ['CLT-00000002', 'Tata Steel Jamshedpur', 'security@tatasteel.com', '9431002002', 'Jamshedpur'],
    ['CLT-00000003', 'Infosys Pune Campus', 'facility@infosys.com', '9922003003', 'Pune'],
];

$clientIds = [];
foreach ($clients as $c) {
    $s = $db->prepare("INSERT INTO users (public_id,name,email,password_hash,phone,role,verified,status,terms_accepted,terms_accepted_at,created_at) VALUES (?,?,?,?,?,'client',1,'active',1,NOW(),NOW())");
    $s->execute([$c[0], $c[1], $c[2], $clientPass, $c[3]]);
    $clientIds[] = $db->lastInsertId();
    $log[] = "Created client: {$c[1]}";
}

/* ── 2. Tenders ─────────────────────────────────────────────────── */
$today = date('Y-m-d');
$tenders = [
    // [client_idx, public_id, title, city, state, security_type, value_min, value_max, num_guards, deadline_offset_days, status, is_high_ticket]
    [0, 'TND-00000001', 'Corporate HQ Security — Reliance BKC', 'Mumbai', 'Maharashtra', 'Armed & Unarmed', 2500000, 4200000, 18, 12, 'live', 1],
    [0, 'TND-00000002', 'Warehouse Complex Guard Service', 'Navi Mumbai', 'Maharashtra', 'Unarmed Security', 800000, 1400000, 8, 5, 'live', 0],
    [1, 'TND-00000003', 'Steel Plant Perimeter Security 24x7', 'Jamshedpur', 'Jharkhand', 'Armed Security', 3800000, 6500000, 30, 25, 'live', 1],
    [1, 'TND-00000004', 'Guest House & Admin Block Security', 'Jamshedpur', 'Jharkhand', 'Unarmed Security', 350000, 580000, 4, 2, 'live', 0],
    [2, 'TND-00000005', 'IT Campus Multi-Shift Security', 'Pune', 'Maharashtra', 'Trained Security', 1600000, 2800000, 14, 18, 'live', 0],
    [2, 'TND-00000006', 'Data Centre Physical Security', 'Pune', 'Maharashtra', 'Armed Security', 5200000, 8800000, 24, 30, 'pending', 1],
    [0, 'TND-00000007', 'Old Archive Facility — Night Watch', 'Thane', 'Maharashtra', 'Unarmed Security', 180000, 290000, 2, -5, 'closed', 0],
];

$tenderIds = [];
foreach ($tenders as $t) {
    // indices: 0=client_idx, 1=public_id, 2=title, 3=city, 4=state, 5=security_type,
    //          6=value_min, 7=value_max, 8=num_guards, 9=deadline_offset_days, 10=status, 11=is_high_ticket
    $cid         = $clientIds[$t[0]];
    $offsetDays  = (int)$t[9];
    $status      = $t[10];
    $isHighTicket= (int)$t[11];
    $deadline = date('Y-m-d', strtotime($today . ($offsetDays >= 0 ? " +{$offsetDays} days" : " {$offsetDays} days")));
    $dl_dt    = date('Y-m-d H:i:s', strtotime($today . ($offsetDays >= 0 ? " +{$offsetDays} days" : " {$offsetDays} days")));
    $s = $db->prepare("INSERT INTO tenders
        (public_id, client_id, title, security_type, description, location, city, state, pincode,
         num_guards, shift_type, tender_type, value_min, value_max, deadline, deadline_datetime,
         start_date, duration_months, payment_terms, is_high_ticket, status, created_at)
        VALUES (?,?,?,?,?,?,?,?,'',?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
    $s->execute([
        $t[1], $cid, $t[2], $t[5],
        "Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.",
        $t[3] . ', ' . $t[4], $t[3], $t[4],
        $t[8],
        ($t[8] >= 24) ? '24x7' : (($t[8] >= 14) ? 'night' : 'day'),
        'permanent',
        $t[6], $t[7],
        $deadline, $dl_dt,
        date('Y-m-d', strtotime($today . ' +30 days')),
        12, 'Monthly', $isHighTicket, $status
    ]);
    $tenderIds[] = ['id' => $db->lastInsertId(), 'title' => $t[2], 'status' => $t[9]];
    $log[] = "Created tender: {$t[2]} ({$t[9]})";
}

/* ── 3. Bids from Test Agency (id=2) ───────────────────────────── */
$agencyId = 2;
$bids = [
    // [tender_idx, public_id, quoted_price, status, gst_inclusive]
    [0, 'BID-00000001', 3650000, 'submitted',   1],
    [1, 'BID-00000002', 1150000, 'shortlisted',  0],
    [2, 'BID-00000003', 5100000, 'submitted',   1],
    [3, 'BID-00000004',  480000, 'submitted',   0],
    [4, 'BID-00000005', 2200000, 'shortlisted',  1],
    [6, 'BID-00000006',  240000, 'rejected',    0],
];

foreach ($bids as $b) {
    $tid = $tenderIds[$b[0]]['id'];
    $s   = $db->prepare("INSERT INTO bids
        (public_id, tender_id, agency_id, quoted_price, num_guards, gst_inclusive,
         bid_note, status, created_at)
        VALUES (?,?,?,?,?,?,?,?,NOW())");
    $s->execute([
        $b[1], $tid, $agencyId, $b[2],
        (int)round($b[2] / 80000),
        $b[4],
        'We have 8+ years of experience in similar deployments. All guards PSARA certified. GST ' . ($b[4] ? 'inclusive' : 'exclusive') . '.',
        $b[3]
    ]);
    $log[] = "Created bid: {$b[1]} on tender #{$tid} — ₹" . number_format($b[2]) . " ({$b[3]})";
}

/* ── 4. Mark shortlisted tenders ─────────────────────────────────── */
// Update bids_consumed for the agency
$db->exec("UPDATE users SET bids_consumed=6 WHERE id={$agencyId}");

$db->exec("SET FOREIGN_KEY_CHECKS=0");
?>
<!DOCTYPE html>
<html>
<head>
<title>GooseDock Seeder</title>
<style>
body{font-family:'Segoe UI',sans-serif;max-width:700px;margin:40px auto;padding:20px;background:#faf9f5;}
h1{color:#2c6a54;border-bottom:3px solid #c0654a;padding-bottom:10px;}
.item{background:#fff;border-left:4px solid #2c6a54;padding:8px 14px;margin:6px 0;border-radius:4px;font-size:.9rem;}
.done{color:#2c6a54;font-weight:700;}
a{display:inline-block;margin-top:20px;padding:10px 20px;background:#2c6a54;color:#fff;text-decoration:none;border-radius:6px;font-weight:700;}
a:hover{background:#1f5742;}
.warn{background:#fff3cd;border-left-color:#d97706;color:#92400e;font-size:.8rem;padding:10px 14px;margin-top:20px;border-radius:4px;}
</style>
</head>
<body>
<h1>✅ GooseDock Test Data Seeded</h1>
<?php foreach ($log as $l): ?>
<div class="item"><span class="done">✓</span> <?= htmlspecialchars($l) ?></div>
<?php endforeach; ?>
<div class="warn">⚠️ <strong>Delete this file</strong> before going live: <code>seed_test_data.php</code></div>
<a href="/admin/dashboard.php">→ View Admin Dashboard</a>
<a href="/agency/dashboard.php" style="background:#c0654a;margin-left:10px">→ View Agency Dashboard</a>
</body>
</html>
