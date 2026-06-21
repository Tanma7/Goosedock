<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('index.php'); }
verifyCsrf();
requireLogin();

$action = trim($_POST['action'] ?? '');

match ($action) {
    'accept_bid'   => handleAcceptBid(),
    'withdraw_bid' => handleWithdrawBid(),
    default        => redirect('index.php'),
};

function handleAcceptBid(): never
{
    requireRole('client');
    $uid      = currentUserId();
    $bidId    = (int)($_POST['bid_id'] ?? 0);
    $tenderId = (int)($_POST['tender_id'] ?? 0);

    if (!$bidId || !$tenderId) { setFlash('danger','Invalid request.'); redirect('client/my_tenders.php'); }

    $db = getDB();

    // Verify tender belongs to this client and is live
    $tender = $db->prepare("SELECT * FROM tenders WHERE id = ? AND client_id = ? AND status = 'live'");
    $tender->execute([$tenderId, $uid]);
    $tender = $tender->fetch();
    if (!$tender) { setFlash('danger','Tender not found or not live.'); redirect('client/my_tenders.php'); }

    // ── Acceptance-window guard ─────────────────────────────────────────────
    // Client can only accept a bid AFTER the bid deadline has passed.
    // This gives every agency a fair window to bid before a winner is picked.
    $deadlineToCheck = $tender['deadline_datetime'] ?? $tender['deadline'];
    if (!isTenderExpired($deadlineToCheck)) {
        setFlash('danger', 'Bid acceptance opens only after the deadline (' . formatDeadlineDisplay($deadlineToCheck) . '). Please wait until then.');
        redirect('client/view_bids.php?tender_id=' . $tenderId);
    }

    // Verify bid belongs to this tender (no status filter — handle status cases explicitly below)
    $bid = $db->prepare("SELECT * FROM bids WHERE id = ? AND tender_id = ?");
    $bid->execute([$bidId, $tenderId]);
    $bid = $bid->fetch();
    if (!$bid) { setFlash('danger','Bid not found.'); redirect('client/view_bids.php?tender_id=' . $tenderId); }

    // Status-specific guards — give the client a clear reason instead of a generic "not found"
    if ($bid['status'] === 'withdrawn') {
        setFlash('danger', 'This bid was withdrawn by the agency and cannot be accepted.');
        redirect('client/view_bids.php?tender_id=' . $tenderId);
    }
    if ($bid['status'] === 'rejected') {
        setFlash('danger', 'This bid is marked rejected and cannot be accepted.');
        redirect('client/view_bids.php?tender_id=' . $tenderId);
    }
    if ($bid['status'] === 'accepted') {
        setFlash('warning', 'This bid is already accepted.');
        redirect('client/view_bids.php?tender_id=' . $tenderId);
    }
    // Acceptable states: 'submitted' or 'shortlisted' — both proceed.

    // Check no deal already accepted
    $existing = $db->prepare("SELECT id FROM accepted_deals WHERE tender_id = ?");
    $existing->execute([$tenderId]);
    if ($existing->fetch()) { setFlash('warning','A bid has already been accepted for this tender.'); redirect('client/view_bids.php?tender_id=' . $tenderId); }

    $agencyId = (int)$bid['agency_id'];

    // Commission rate — centralized function checks plan_type AND expiry date
    $agencyCommRate = getAgencyCommissionRate($agencyId); // 0.01 (Premium) or 0.02 (Normal/expired)
    $agencyRatePct  = $agencyCommRate * 100;              // 1.0 or 2.0 stored in commissions.rate_pct
    $contractValue  = (float)$bid['quoted_price'];

    // Create deal — client_paid is auto-set to 1 since clients are not charged commission.
    // revealed_at is set immediately on acceptance: this is the award moment, so both
    // parties can see each other's real identity as soon as the deal is created.
    $db->prepare("INSERT INTO accepted_deals (tender_id, bid_id, client_id, agency_id, client_paid, revealed_at) VALUES (?, ?, ?, ?, 1, NOW())")
       ->execute([$tenderId, $bidId, $uid, $agencyId]);
    $dealId = (int)$db->lastInsertId();

    // Update tender and bid status
    $db->prepare("UPDATE tenders SET status = 'accepted' WHERE id = ?")->execute([$tenderId]);
    $db->prepare("UPDATE bids SET status = 'accepted' WHERE id = ?")->execute([$bidId]);
    $db->prepare("UPDATE bids SET status = 'rejected' WHERE tender_id = ? AND id != ?")->execute([$tenderId, $bidId]);

    // Notifications
    $anon = 'Agency #' . strtoupper(substr(dechex($agencyId * 9834), 0, 4));
    $anonClient = 'Client #' . strtoupper(substr(dechex($uid * 9834), 0, 4));
    $db->prepare("INSERT INTO notifications (user_id, message, type, link) VALUES (?, ?, 'deal_approved', ?)")
       ->execute([$uid, "You accepted a bid from {$anon} for '{$tender['title']}'. Admin approval pending.", APP_URL . '/payment_confirmation.php?tender_id=' . $tenderId]);

    // Notify agency — their bid was accepted
    $db->prepare("INSERT INTO notifications (user_id, message, type, link) VALUES (?, ?, 'bid_accepted', ?)")
       ->execute([$agencyId, "Congratulations! {$anonClient} accepted your bid for '{$tender['title']}'. Admin approval pending.", APP_URL . '/payment_confirmation.php?tender_id=' . $tenderId]);

    // Notify ALL admins — in-app notification + email
    $admins = $db->query("SELECT id, email FROM users WHERE role='admin'")->fetchAll();
    $adminNotifStmt = $db->prepare("INSERT INTO notifications (user_id, message, type, link) VALUES (?, ?, 'deal_approved', ?)");
    $adminMsg  = "New deal accepted for '{$tender['title']}' — ₹" . number_format($contractValue) . ". Awaiting your approval.";
    $adminLink = APP_URL . '/admin/approve_deals.php';
    foreach ($admins as $adm) {
        $adminNotifStmt->execute([(int)$adm['id'], $adminMsg, $adminLink]);
        if (!empty($adm['email'])) {
            sendMail((string)$adm['email'], 'New Deal Accepted — Awaiting Admin Approval',
                "<p>A client has accepted a bid. Please review and approve the deal.</p>
                 <p><strong>Tender:</strong> {$tender['title']}<br>
                    <strong>Contract Value:</strong> ₹" . number_format($contractValue) . "<br>
                    <strong>Client Commission:</strong> ₹" . number_format($contractValue * $clientRate / 100) . " ({$clientRate}%)<br>
                    <strong>Agency Commission:</strong> ₹" . number_format($contractValue * $agencyRate / 100) . " ({$agencyRate}%)</p>
                 <p><a href='" . APP_URL . "/admin/approve_deals.php' class='btn'>Review Deal</a></p>"
            );
        }
    }

    setFlash('success', 'Bid accepted! The deal is pending admin approval. You will be notified with payment instructions.');
    redirect('client/my_tenders.php');
}

// ── WITHDRAW BID ──────────────────────────────────────────────────────────────
function handleWithdrawBid(): never
{
    requireRole('agency');
    $uid   = currentUserId();
    $bidId = (int)($_POST['bid_id'] ?? 0);

    if (!$bidId) { setFlash('danger', 'Invalid request.'); redirect('agency/my_bids.php'); }

    $db  = getDB();
    $bid = $db->prepare(
        "SELECT b.*, t.deadline FROM bids b
         JOIN tenders t ON t.id = b.tender_id
         WHERE b.id = ? AND b.agency_id = ?"
    );
    $bid->execute([$bidId, $uid]);
    $bid = $bid->fetch();

    if (!$bid) { setFlash('danger', 'Bid not found.'); redirect('agency/my_bids.php'); }

    if ($bid['status'] !== 'submitted') {
        setFlash('danger', 'Only submitted bids can be withdrawn.');
        redirect('agency/my_bids.php');
    }

    $deadlineToCheck = $bid['deadline_datetime'] ?? $bid['deadline'];
    if (isTenderExpired($deadlineToCheck)) {
        setFlash('danger', 'Cannot withdraw a bid after the tender deadline.');
        redirect('agency/my_bids.php');
    }

    $db->prepare("UPDATE bids SET status = 'withdrawn' WHERE id = ?")->execute([$bidId]);

    setFlash('success', 'Bid withdrawn successfully.');
    redirect('agency/my_bids.php');
}
