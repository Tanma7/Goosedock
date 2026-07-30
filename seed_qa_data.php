<?php
/**
 * GooseDock — QA Seed Script (CLI only)
 *
 * Seeds a complete QA matrix for exactly two existing profiles:
 *   CLIENT : solvetaa@gmail.com
 *   AGENCY : shivtiwari30@gmail.com
 *
 * Wipes ONLY these two users' transactional data (tenders, bids, deals,
 * commissions, ratings, payments, notifications, upgrade requests, credit
 * proofs) — accounts, passwords and profile rows are left untouched.
 *
 * Run:  C:\xampp\php\php.exe seed_qa_data.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { die("CLI only.\n"); }

require_once __DIR__ . '/config/public_ids.php'; // pulls in config + db

$db = getDB();

const CLIENT_EMAIL = 'solvetaa@gmail.com';
const AGENCY_EMAIL = 'shivtiwari30@gmail.com';

$client = $db->prepare("SELECT id, name, plan_type FROM users WHERE email = ? AND role = 'client'");
$client->execute([CLIENT_EMAIL]);
$client = $client->fetch();

$agency = $db->prepare("SELECT id, name, plan_type FROM users WHERE email = ? AND role = 'agency'");
$agency->execute([AGENCY_EMAIL]);
$agency = $agency->fetch();

if (!$client || !$agency) {
    die("ERROR: client or agency profile not found — aborting, nothing touched.\n");
}

$cid = (int)$client['id'];
$aid = (int)$agency['id'];

$clientRatePct = ($client['plan_type'] === 'premium') ? COMMISSION_PREMIUM_PCT : COMMISSION_NORMAL_PCT;
$agencyRatePct = ($agency['plan_type'] === 'premium') ? COMMISSION_PREMIUM_PCT : COMMISSION_NORMAL_PCT;

echo "Seeding for client #{$cid} ({$client['name']}) and agency #{$aid} ({$agency['name']})\n";

$db->beginTransaction();

try {
    /* ── 1. WIPE previous QA data for these two users only ──────────── */
    // tenders cascade → bids, accepted_deals, commissions, agency_ratings
    $db->prepare("DELETE FROM tenders WHERE client_id = ?")->execute([$cid]);
    $db->prepare("DELETE FROM bids WHERE agency_id = ?")->execute([$aid]); // bids on other clients' tenders
    $db->prepare("DELETE FROM payments WHERE user_id IN (?,?)")->execute([$cid, $aid]);
    $db->prepare("DELETE FROM notifications WHERE user_id IN (?,?)")->execute([$cid, $aid]);
    $db->prepare("DELETE FROM upgrade_requests WHERE user_id IN (?,?)")->execute([$cid, $aid]);
    $db->prepare("DELETE FROM tender_credit_proofs WHERE user_id IN (?,?)")->execute([$cid, $aid]);

    // Agency is premium — give it a believable subscription window + credits
    $db->prepare("UPDATE users SET premium_start_date = DATE_SUB(NOW(), INTERVAL 5 MONTH),
                                   premium_end_date   = DATE_ADD(NOW(), INTERVAL 7 MONTH),
                                   bid_credits = 4, bids_consumed = 0
                  WHERE id = ?")->execute([$aid]);

    /* ── 2. Helpers ──────────────────────────────────────────────────── */

    $insertTender = function (array $t) use ($db, $cid): int {
        $sql = "INSERT INTO tenders
                (client_id, title, security_type, tender_type, description, location, city, state, pincode,
                 site_address, num_guards, shift_type, duty_type, duty_start_time, duty_end_time, special_req,
                 value_min, value_max, start_date, duration_months, deadline, deadline_datetime, payment_terms,
                 is_high_ticket, status, admin_note, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $db->prepare($sql)->execute([
            $cid, $t['title'], $t['sec'], $t['ttype'], $t['desc'], $t['loc'], $t['city'], $t['state'], $t['pin'],
            $t['addr'], $t['guards'], $t['shift'], $t['duty'], $t['dstart'], $t['dend'], $t['sreq'],
            $t['vmin'], $t['vmax'], $t['sdate'], $t['months'], $t['deadline'], $t['deadline_dt'], $t['pterms'],
            ($t['vmax'] >= HIGH_TICKET_THRESHOLD ? 1 : 0), $t['status'], $t['note'], $t['created'],
        ]);
        $id = (int)$db->lastInsertId();
        ensurePublicId('tenders', $id);
        return $id;
    };

    $insertBid = function (int $tenderId, array $b) use ($db, $aid): int {
        $sql = "INSERT INTO bids
                (tender_id, agency_id, quoted_price, num_guards, start_date, shift_coverage, terms,
                 contact_preference, bid_note, gst_inclusive, status, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?)";
        $db->prepare($sql)->execute([
            $tenderId, $aid, $b['price'], $b['guards'], $b['sdate'], $b['coverage'], $b['terms'],
            $b['contact'], $b['note'], $b['gst'], $b['status'], $b['created'],
        ]);
        $id = (int)$db->lastInsertId();
        ensurePublicId('bids', $id);
        return $id;
    };

    $insertDeal = function (int $tenderId, int $bidId, array $d) use ($db, $cid, $aid): int {
        $db->prepare("INSERT INTO accepted_deals
                      (tender_id, bid_id, client_id, agency_id, admin_approved, client_paid, agency_paid, revealed_at, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?)")
           ->execute([$tenderId, $bidId, $cid, $aid, $d['approved'], $d['cpaid'], $d['apaid'], $d['revealed'], $d['created']]);
        return (int)$db->lastInsertId();
    };

    $insertCommission = function (int $dealId, string $payerType, int $payerId, float $contract, float $ratePct, string $status, ?string $paidAt, ?string $notes) use ($db): void {
        $db->prepare("INSERT INTO commissions (deal_id, payer_type, payer_id, amount, rate_pct, paid_at, status, notes)
                      VALUES (?,?,?,?,?,?,?,?)")
           ->execute([$dealId, $payerType, $payerId, round($contract * $ratePct / 100, 2), $ratePct, $paidAt, $status, $notes]);
    };

    $insertPayment = function (int $userId, string $type, float $amount, string $status, string $method, ?string $ref, ?string $note, ?string $confirmedAt, string $created) use ($db): void {
        $db->prepare("INSERT INTO payments (user_id, type, amount, status, method, reference, note, confirmed_at, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?)")
           ->execute([$userId, $type, $amount, $status, $method, $ref, $note, $confirmedAt, $created]);
    };

    $notify = function (int $userId, string $msg, string $type, ?string $link, int $read, string $created) use ($db): void {
        $db->prepare("INSERT INTO notifications (user_id, message, type, link, is_read, created_at)
                      VALUES (?,?,?,?,?,?)")
           ->execute([$userId, $msg, $type, $link, $read, $created]);
    };

    $day = fn(int $offset): string => date('Y-m-d', strtotime("{$offset} days"));
    $dt  = fn(int $offset, string $time = '18:00:00'): string => date('Y-m-d', strtotime("{$offset} days")) . ' ' . $time;

    // Shared defaults for tender rows
    $base = [
        'sec' => 'Security Guards', 'ttype' => 'permanent', 'state' => 'Madhya Pradesh',
        'sreq' => null, 'months' => 12, 'note' => null,
        'dstart' => '08:00:00', 'dend' => '20:00:00', 'duty' => 'day', 'shift' => 'day',
    ];

    /* ── 3. TENDERS — one per status/situation ───────────────────────── */

    // T1 — PENDING (awaiting admin approval)
    $t1 = $insertTender($base + [
        'title' => 'QA-01 Pending Approval · Corporate Office Guarding — Indore',
        'desc'  => 'Unarmed day-shift guards for a 4-floor corporate office. Awaiting admin approval.',
        'loc' => 'Vijay Nagar', 'city' => 'Indore', 'pin' => '452010',
        'addr' => 'Tower B, Brilliant Sapphire, Vijay Nagar, Indore',
        'guards' => 4, 'vmin' => 80000, 'vmax' => 120000,
        'sdate' => $day(20), 'deadline' => $day(15), 'deadline_dt' => $dt(15),
        'pterms' => 'net_30', 'status' => 'pending', 'created' => $dt(0, '09:15:00'),
    ]);

    // T2 — LIVE, no bids yet (night shift)
    $t2 = $insertTender($base + [
        'title' => 'QA-02 Live No Bids · Warehouse Night Patrol — Bhopal',
        'desc'  => 'Night patrol with two rounds per hour, logbook required.',
        'shift' => 'night', 'duty' => 'night', 'dstart' => '20:00:00', 'dend' => '08:00:00',
        'loc' => 'Mandideep Industrial Area', 'city' => 'Bhopal', 'pin' => '462046',
        'addr' => 'Plot 114, Sector C, Mandideep',
        'guards' => 6, 'vmin' => 150000, 'vmax' => 220000,
        'sdate' => $day(25), 'deadline' => $day(14), 'deadline_dt' => $dt(14),
        'pterms' => 'monthly', 'status' => 'live', 'created' => $dt(-2, '11:00:00'),
    ]);

    // T3 — LIVE, HIGH-TICKET, bid SUBMITTED
    $t3 = $insertTender($base + [
        'title' => 'QA-03 Live High-Ticket · Township 24x7 Security — Indore',
        'desc'  => 'Gated township: 3 gates, CCTV room, armed supervisor per shift. High-ticket tender.',
        'sec' => 'Armed + Unarmed Guards', 'shift' => '24x7', 'duty' => 'both',
        'dstart' => null, 'dend' => null,
        'loc' => 'Super Corridor', 'city' => 'Indore', 'pin' => '453112',
        'addr' => 'Emerald Heights Township, Super Corridor, Indore',
        'guards' => 18, 'vmin' => 1200000, 'vmax' => 1500000, 'months' => 24,
        'sdate' => $day(30), 'deadline' => $day(10), 'deadline_dt' => $dt(10),
        'pterms' => 'net_15', 'status' => 'live', 'created' => $dt(-5, '10:30:00'),
    ]);
    $b3 = $insertBid($t3, [
        'price' => 1350000, 'guards' => 18, 'sdate' => $day(30),
        'coverage' => '3 rotating shifts, armed supervisor each shift, CCTV operator included.',
        'terms' => 'Monthly invoicing, PSARA-compliant deployment, 24-hr replacement guarantee.',
        'contact' => 'whatsapp', 'note' => 'We manage two comparable townships in Indore.',
        'gst' => 1, 'status' => 'submitted', 'created' => $dt(-3, '14:20:00'),
    ]);
    $notify($cid, 'New bid received for "QA-03 Live High-Ticket · Township 24x7 Security — Indore" from Agency #A-' . $aid . '.', 'bid_received', APP_URL . '/client/view_bids.php?tender_id=' . $t3, 0, $dt(-3, '14:21:00'));

    // T4 — LIVE, TEMPORARY, bid SHORTLISTED (custom shift)
    $t4 = $insertTender($base + [
        'title' => 'QA-04 Live Shortlisted · Wedding Event Security — Ujjain',
        'desc'  => '3-day wedding event: gate control, parking marshal, VIP escort.',
        'sec' => 'Event Security', 'ttype' => 'temporary', 'shift' => 'custom', 'duty' => 'both',
        'dstart' => '14:00:00', 'dend' => '02:00:00',
        'loc' => 'Freeganj', 'city' => 'Ujjain', 'pin' => '456010',
        'addr' => 'Rudraksh Garden, Freeganj, Ujjain', 'months' => null,
        'guards' => 12, 'vmin' => 90000, 'vmax' => 140000,
        'sdate' => $day(18), 'deadline' => $day(7), 'deadline_dt' => $dt(7),
        'pterms' => 'immediate', 'status' => 'live', 'created' => $dt(-6, '16:45:00'),
    ]);
    $b4 = $insertBid($t4, [
        'price' => 118000, 'guards' => 12, 'sdate' => $day(18),
        'coverage' => '12 guards 2pm–2am, 2 lady guards at family gate, walkie-talkie set.',
        'terms' => '50% advance, balance on completion.',
        'contact' => 'call', 'note' => 'Event-trained team, uniformed.',
        'gst' => 0, 'status' => 'shortlisted', 'created' => $dt(-4, '12:10:00'),
    ]);

    // T5 — LIVE but DEADLINE PASSED (expiry handling)
    $t5 = $insertTender($base + [
        'title' => 'QA-05 Expired Deadline · Retail Store Guarding — Indore',
        'desc'  => 'Single guard, showroom hours. Deadline already passed — tests expiry UI.',
        'loc' => 'MG Road', 'city' => 'Indore', 'pin' => '452001',
        'addr' => 'Treasure Island Mall area, MG Road',
        'guards' => 1, 'vmin' => 18000, 'vmax' => 25000,
        'sdate' => $day(5), 'deadline' => $day(-2), 'deadline_dt' => $dt(-2),
        'pterms' => 'net_7', 'status' => 'live', 'created' => $dt(-12, '09:00:00'),
    ]);
    $b5 = $insertBid($t5, [
        'price' => 21000, 'guards' => 1, 'sdate' => $day(5),
        'coverage' => 'Single guard 10am–10pm, weekly off cover included.',
        'terms' => 'Monthly billing.',
        'contact' => 'email', 'note' => null,
        'gst' => 0, 'status' => 'submitted', 'created' => $dt(-8, '17:30:00'),
    ]);

    // T6 — CLOSED, bid was REJECTED
    $t6 = $insertTender($base + [
        'title' => 'QA-06 Closed · School Gate Security — Dewas',
        'desc'  => 'Closed by client after requirement changed. Bid was rejected.',
        'loc' => 'AB Road', 'city' => 'Dewas', 'pin' => '455001',
        'addr' => 'Sunrise Public School, AB Road, Dewas',
        'guards' => 2, 'vmin' => 30000, 'vmax' => 45000,
        'sdate' => $day(-10), 'deadline' => $day(-15), 'deadline_dt' => $dt(-15),
        'pterms' => 'net_30', 'status' => 'closed', 'created' => $dt(-30, '08:30:00'),
    ]);
    $b6 = $insertBid($t6, [
        'price' => 42000, 'guards' => 2, 'sdate' => $day(-10),
        'coverage' => 'Morning + evening gate duty.',
        'terms' => 'Quarterly contract.',
        'contact' => 'whatsapp', 'note' => null,
        'gst' => 0, 'status' => 'rejected', 'created' => $dt(-25, '10:00:00'),
    ]);

    // T7 — REJECTED by admin (with admin note)
    $t7 = $insertTender($base + [
        'title' => 'QA-07 Rejected · Cash Van Escort — Indore',
        'desc'  => 'Armed escort for cash van. Rejected by admin for missing license details.',
        'sec' => 'Armed Escort', 'note' => 'Rejected: armed escort tenders require gun-license documentation. Please re-submit with documents.',
        'loc' => 'Palasia', 'city' => 'Indore', 'pin' => '452001',
        'addr' => 'Palasia Square, Indore',
        'guards' => 3, 'vmin' => 200000, 'vmax' => 300000,
        'sdate' => $day(12), 'deadline' => $day(8), 'deadline_dt' => $dt(8),
        'pterms' => 'net_15', 'status' => 'rejected', 'created' => $dt(-7, '13:00:00'),
    ]);

    // T8 — ACCEPTED → DEAL stage 1: awaiting admin approval
    $t8 = $insertTender($base + [
        'title' => 'QA-08 Deal Await Admin · Hospital Security — Indore',
        'desc'  => 'Hospital lobby + ward floors, 24x7. Bid accepted, deal awaiting admin approval.',
        'shift' => '24x7', 'duty' => 'both', 'dstart' => null, 'dend' => null,
        'loc' => 'Ring Road', 'city' => 'Indore', 'pin' => '452016',
        'addr' => 'CarePlus Hospital, Ring Road, Indore',
        'guards' => 10, 'vmin' => 400000, 'vmax' => 550000,
        'sdate' => $day(15), 'deadline' => $day(-1), 'deadline_dt' => $dt(-1),
        'pterms' => 'net_30', 'status' => 'accepted', 'created' => $dt(-15, '10:00:00'),
    ]);
    $b8 = $insertBid($t8, [
        'price' => 510000, 'guards' => 10, 'sdate' => $day(15),
        'coverage' => '3-shift rotation, lady guard in maternity ward, supervisor on call.',
        'terms' => 'Net-30 invoicing.', 'contact' => 'whatsapp',
        'note' => 'Hospital experience: 3 sites.', 'gst' => 1,
        'status' => 'accepted', 'created' => $dt(-10, '11:00:00'),
    ]);
    $d8 = $insertDeal($t8, $b8, ['approved' => 0, 'cpaid' => 0, 'apaid' => 0, 'revealed' => null, 'created' => $dt(-1, '15:00:00')]);
    $notify($cid, "You accepted a bid for 'QA-08 Deal Await Admin · Hospital Security — Indore'. Admin approval pending.", 'deal_approved', APP_URL . '/payment_confirmation.php?tender_id=' . $t8, 0, $dt(-1, '15:01:00'));
    $notify($aid, "Congratulations! Your bid for 'QA-08 Deal Await Admin · Hospital Security — Indore' was accepted. Admin approval pending.", 'bid_accepted', APP_URL . '/payment_confirmation.php?tender_id=' . $t8, 0, $dt(-1, '15:01:00'));

    // T9 — ACCEPTED → DEAL stage 2: admin approved, commissions pending both sides
    $t9 = $insertTender($base + [
        'title' => 'QA-09 Deal Payment Due · Factory Security — Pithampur',
        'desc'  => 'Factory perimeter + material gate. Deal approved; both commissions unpaid.',
        'loc' => 'Sector 3, Pithampur', 'city' => 'Pithampur', 'pin' => '454775',
        'addr' => 'Plot 22, Sector 3, Pithampur Industrial Area',
        'guards' => 8, 'vmin' => 300000, 'vmax' => 420000,
        'sdate' => $day(10), 'deadline' => $day(-4), 'deadline_dt' => $dt(-4),
        'pterms' => 'monthly', 'status' => 'accepted', 'created' => $dt(-20, '09:30:00'),
    ]);
    $b9 = $insertBid($t9, [
        'price' => 396000, 'guards' => 8, 'sdate' => $day(10),
        'coverage' => 'Perimeter patrol + gate register, biometric attendance.',
        'terms' => 'Monthly billing, 15-day notice.', 'contact' => 'call',
        'note' => null, 'gst' => 1,
        'status' => 'accepted', 'created' => $dt(-14, '15:45:00'),
    ]);
    $d9 = $insertDeal($t9, $b9, ['approved' => 1, 'cpaid' => 0, 'apaid' => 0, 'revealed' => null, 'created' => $dt(-4, '12:00:00')]);
    $insertCommission($d9, 'client', $cid, 396000.0, $clientRatePct, 'pending', null, null);
    $insertCommission($d9, 'agency', $aid, 396000.0, $agencyRatePct, 'pending', null, null);
    $notify($cid, "Deal approved for 'QA-09 Deal Payment Due · Factory Security — Pithampur'. Pay your platform commission to proceed.", 'payment_due', APP_URL . '/payment_confirmation.php?tender_id=' . $t9, 0, $dt(-4, '12:05:00'));
    $notify($aid, "Deal approved for 'QA-09 Deal Payment Due · Factory Security — Pithampur'. Pay your platform commission to proceed.", 'payment_due', APP_URL . '/payment_confirmation.php?tender_id=' . $t9, 0, $dt(-4, '12:05:00'));

    // T10 — ACCEPTED → DEAL stage 3: client paid, agency commission DISPUTED
    $t10 = $insertTender($base + [
        'title' => 'QA-10 Deal Half Paid · Bank ATM Guarding — Indore',
        'desc'  => 'ATM kiosk guards across 5 locations. Client paid; agency commission disputed.',
        'shift' => 'night', 'duty' => 'night', 'dstart' => '21:00:00', 'dend' => '07:00:00',
        'loc' => 'Multiple ATM sites', 'city' => 'Indore', 'pin' => '452001',
        'addr' => '5 ATM kiosks: MG Road, Palasia, Vijay Nagar, Rajwada, Bhawarkua',
        'guards' => 5, 'vmin' => 175000, 'vmax' => 250000,
        'sdate' => $day(6), 'deadline' => $day(-8), 'deadline_dt' => $dt(-8),
        'pterms' => 'net_15', 'status' => 'accepted', 'created' => $dt(-28, '10:15:00'),
    ]);
    $b10 = $insertBid($t10, [
        'price' => 230000, 'guards' => 5, 'sdate' => $day(6),
        'coverage' => 'Night guards 9pm–7am at all 5 kiosks.',
        'terms' => 'Net-15 invoicing.', 'contact' => 'whatsapp',
        'note' => 'Bank-sector references available.', 'gst' => 0,
        'status' => 'accepted', 'created' => $dt(-22, '11:30:00'),
    ]);
    $d10 = $insertDeal($t10, $b10, ['approved' => 1, 'cpaid' => 1, 'apaid' => 0, 'revealed' => null, 'created' => $dt(-8, '14:00:00')]);
    $insertCommission($d10, 'client', $cid, 230000.0, $clientRatePct, 'paid', $dt(-6, '10:00:00'), null);
    $insertCommission($d10, 'agency', $aid, 230000.0, $agencyRatePct, 'disputed', null, 'Agency disputes commission base amount — claims quote was GST-inclusive.');
    $insertPayment($cid, 'commission', round(230000 * $clientRatePct / 100, 2), 'confirmed', 'upi', 'UPI-QA-CLT-' . $d10, 'Client commission for deal #' . $d10, $dt(-6, '10:00:00'), $dt(-6, '09:55:00'));
    $notify($aid, "The client has paid their commission for 'QA-10 Deal Half Paid · Bank ATM Guarding — Indore'. Complete your payment to reveal identities.", 'other_party_paid', APP_URL . '/payment_confirmation.php?tender_id=' . $t10, 0, $dt(-6, '10:01:00'));

    // T11 — ACCEPTED → DEAL stage 4: COMPLETE — both paid, revealed, rated
    $t11 = $insertTender($base + [
        'title' => 'QA-11 Deal Complete · IT Park Security — Indore',
        'desc'  => 'Completed end-to-end deal: both paid, identities revealed, agency rated 5 stars.',
        'shift' => '24x7', 'duty' => 'both', 'dstart' => null, 'dend' => null,
        'loc' => 'Crystal IT Park', 'city' => 'Indore', 'pin' => '452001',
        'addr' => 'Crystal IT Park, Khandwa Road, Indore',
        'guards' => 14, 'vmin' => 600000, 'vmax' => 800000, 'months' => 12,
        'sdate' => $day(-20), 'deadline' => $day(-35), 'deadline_dt' => $dt(-35),
        'pterms' => 'net_30', 'status' => 'accepted', 'created' => $dt(-60, '09:00:00'),
    ]);
    $b11 = $insertBid($t11, [
        'price' => 760000, 'guards' => 14, 'sdate' => $day(-20),
        'coverage' => '24x7 with 3-shift rotation, CCTV room operator, supervisor.',
        'terms' => 'Net-30, PSARA-compliant.', 'contact' => 'whatsapp',
        'note' => 'IT-park experienced staff.', 'gst' => 1,
        'status' => 'accepted', 'created' => $dt(-50, '10:00:00'),
    ]);
    $d11 = $insertDeal($t11, $b11, ['approved' => 1, 'cpaid' => 1, 'apaid' => 1, 'revealed' => $dt(-30, '16:20:00'), 'created' => $dt(-35, '12:00:00')]);
    $insertCommission($d11, 'client', $cid, 760000.0, $clientRatePct, 'paid', $dt(-32, '10:00:00'), null);
    $insertCommission($d11, 'agency', $aid, 760000.0, $agencyRatePct, 'paid', $dt(-30, '16:15:00'), null);
    $insertPayment($cid, 'commission', round(760000 * $clientRatePct / 100, 2), 'confirmed', 'upi', 'UPI-QA-CLT-' . $d11, 'Client commission for deal #' . $d11, $dt(-32, '10:00:00'), $dt(-32, '09:50:00'));
    $insertPayment($aid, 'commission', round(760000 * $agencyRatePct / 100, 2), 'confirmed', 'bank', 'NEFT-QA-AGY-' . $d11, 'Agency commission for deal #' . $d11, $dt(-30, '16:15:00'), $dt(-30, '16:00:00'));
    $db->prepare("INSERT INTO agency_ratings (deal_id, tender_id, client_id, agency_id, stars, review, created_at)
                  VALUES (?,?,?,?,?,?,?)")
       ->execute([$d11, $t11, $cid, $aid, 5, 'Excellent deployment — disciplined guards, proactive supervisor, smooth monthly reporting.', $dt(-25, '11:00:00')]);
    $notify($cid, "Identities revealed for 'QA-11 Deal Complete · IT Park Security — Indore'. You can now contact the agency directly.", 'identity_revealed', APP_URL . '/client/view_bids.php?tender_id=' . $t11, 1, $dt(-30, '16:21:00'));
    $notify($aid, "Identities revealed for 'QA-11 Deal Complete · IT Park Security — Indore'. You can now contact the client directly.", 'identity_revealed', APP_URL . '/agency/dashboard.php', 1, $dt(-30, '16:21:00'));

    // T12 — LIVE, bid WITHDRAWN by agency
    $t12 = $insertTender($base + [
        'title' => 'QA-12 Live Withdrawn Bid · Construction Site Watch — Rau',
        'desc'  => 'Night watchmen for under-construction site. Agency withdrew its bid.',
        'shift' => 'night', 'duty' => 'night', 'dstart' => '19:00:00', 'dend' => '07:00:00',
        'loc' => 'Rau Bypass', 'city' => 'Indore', 'pin' => '453331',
        'addr' => 'Skyline Heights site, Rau Bypass',
        'guards' => 3, 'vmin' => 60000, 'vmax' => 90000,
        'sdate' => $day(15), 'deadline' => $day(9), 'deadline_dt' => $dt(9),
        'pterms' => 'on_completion', 'status' => 'live', 'created' => $dt(-9, '14:00:00'),
    ]);
    $b12 = $insertBid($t12, [
        'price' => 78000, 'guards' => 3, 'sdate' => $day(15),
        'coverage' => 'Night watch 7pm–7am.', 'terms' => 'Monthly billing.',
        'contact' => 'call', 'note' => 'Withdrawn due to staffing clash.', 'gst' => 0,
        'status' => 'withdrawn', 'created' => $dt(-7, '10:00:00'),
    ]);

    /* ── 4. Stand-alone payments (remaining types & statuses) ────────── */
    $insertPayment($aid, 'premium_annual', AGENCY_PREMIUM_ANNUAL, 'confirmed', 'upi', 'UPI-QA-PREM-' . $aid, 'Annual premium membership', $dt(-150, '12:00:00'), $dt(-150, '11:45:00'));
    $insertPayment($aid, 'bid_pack', AGENCY_BID_CREDIT_PRICE, 'confirmed', 'upi', 'UPI-QA-PACK-1', 'Bid credit pack', $dt(-40, '10:00:00'), $dt(-40, '09:50:00'));
    $insertPayment($aid, 'bid_pack', AGENCY_BID_CREDIT_PRICE, 'pending', 'upi', 'UPI-QA-PACK-2', 'Bid credit pack — awaiting admin confirmation', null, $dt(0, '08:30:00'));
    $insertPayment($aid, 'backout_fine', AGENCY_BACKOUT_FEE, 'rejected', 'upi', 'UPI-QA-FINE-1', 'Backout fine — wrong reference, rejected by admin', null, $dt(-18, '13:00:00'));
    $insertPayment($cid, 'revision_fee', CLIENT_REVISION_FEE, 'confirmed', 'upi', 'UPI-QA-REV-1', 'Tender revision fee', $dt(-26, '15:00:00'), $dt(-26, '14:40:00'));
    $insertPayment($cid, 'other', 250.00, 'refunded', 'upi', 'UPI-QA-REF-1', 'Duplicate payment — refunded', $dt(-12, '10:00:00'), $dt(-13, '18:00:00'));

    /* ── 5. Remaining notification types (read + unread mix) ─────────── */
    $notify($cid, 'Your tender "QA-02 Live No Bids · Warehouse Night Patrol — Bhopal" is now live!', 'tender_approved', APP_URL . '/client/my_tenders.php', 1, $dt(-2, '11:30:00'));
    $notify($cid, 'Your account has been verified. You can now log in.', 'account_verified', APP_URL . '/index.php', 1, $dt(-90, '10:00:00'));
    $notify($aid, 'Your account has been verified. You can now log in.', 'account_verified', APP_URL . '/index.php', 1, $dt(-150, '10:00:00'));
    $notify($aid, 'Your account has been upgraded to Premium!', 'premium_upgraded', null, 1, $dt(-150, '12:05:00'));

    /* ── 6. Upgrade requests + tender credit proof ───────────────────── */
    $db->prepare("INSERT INTO upgrade_requests (user_id, current_plan, notes, status, created_at)
                  VALUES (?,?,?,?,?)")
       ->execute([$cid, 'normal', 'QA: client requesting premium plan — pending admin decision.', 'pending', $dt(0, '09:00:00')]);
    $db->prepare("INSERT INTO upgrade_requests (user_id, current_plan, notes, status, created_at)
                  VALUES (?,?,?,?,?)")
       ->execute([$aid, 'normal', 'QA: historical approved upgrade to premium.', 'approved', $dt(-150, '11:30:00')]);
    $db->prepare("INSERT INTO tender_credit_proofs (user_id, amount, proof_path, status, credits_granted, uploaded_at)
                  VALUES (?,?,?,?,?,?)")
       ->execute([$cid, 500.00, 'uploads/qa/credit_proof_demo.pdf', 'pending', 1, $dt(0, '09:30:00')]);

    $db->commit();

    echo "\n✔ Seed complete.\n\n";
    echo "Tenders  : 12 (pending / live×4 / closed / rejected / accepted×4)\n";
    echo "Bids     : 8  (submitted×2, shortlisted, rejected, withdrawn, accepted×3... +1 accepted = all 5 statuses)\n";
    echo "Deals    : 4  (await-admin, payment-due, half-paid+disputed, complete+rated)\n";
    echo "Tender IDs: T1={$t1} T2={$t2} T3={$t3} T4={$t4} T5={$t5} T6={$t6} T7={$t7} T8={$t8} T9={$t9} T10={$t10} T11={$t11} T12={$t12}\n";
} catch (Throwable $e) {
    $db->rollBack();
    echo 'SEED FAILED — rolled back. ' . $e->getMessage() . "\n";
    exit(1);
}
