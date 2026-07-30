<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin');

$db = getDB();
ensurePaymentReceiptColumn();
ensurePaymentLivePhotoColumn();

/* Lazy column guard — adds payment_receipt to payments table if not present */
function ensurePaymentReceiptColumn(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $db = getDB();
    $cols = $db->query('SHOW COLUMNS FROM payments')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('payment_receipt', $cols, true)) {
        $db->exec("ALTER TABLE payments ADD COLUMN `payment_receipt` VARCHAR(255) NULL DEFAULT NULL AFTER `note`");
    }
}

/* Lazy column guard — adds payment_live_photo to payments table if not present */
function ensurePaymentLivePhotoColumn(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $db = getDB();
    $cols = $db->query('SHOW COLUMNS FROM payments')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('payment_live_photo', $cols, true)) {
        $db->exec("ALTER TABLE payments ADD COLUMN `payment_live_photo` VARCHAR(255) NULL DEFAULT NULL AFTER `payment_receipt`");
    }
}

/* ── AJAX: company-specific financial history ─────────── */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'company_history') {
    header('Content-Type: application/json; charset=utf-8');
    $uid = (int)($_GET['uid'] ?? 0);
    if (!$uid) { echo json_encode(['error' => 'invalid']); exit; }

    $uStmt = $db->prepare(
        "SELECT u.id, u.public_id, u.name, u.email, u.role, u.plan_type,
                u.premium_start_date, u.premium_end_date,
                COALESCE(u.bid_credits,0)    AS bid_credits,
                COALESCE(u.tender_credits,0) AS tender_credits,
                u.created_at AS joined_at,
                COALESCE(c.company_name, a.agency_name, v.name, u.name) AS display_name
         FROM users u
         LEFT JOIN clients  c ON c.user_id = u.id
         LEFT JOIN agencies a ON a.user_id = u.id
         LEFT JOIN vendors  v ON v.user_id = u.id
         WHERE u.id = ? LIMIT 1"
    );
    $uStmt->execute([$uid]);
    $usr = $uStmt->fetch(PDO::FETCH_ASSOC);
    if (!$usr) { echo json_encode(['error' => 'not_found']); exit; }

    $pStmt = $db->prepare(
        "SELECT p.id, p.type, p.amount, p.method, p.reference, p.note,
                p.payment_receipt, p.payment_live_photo, p.created_at,
                adm.name AS confirmed_by_name
         FROM payments p
         LEFT JOIN users adm ON adm.id = p.confirmed_by
         WHERE p.user_id = ? AND p.status = 'confirmed'
         ORDER BY p.created_at DESC LIMIT 500"
    );
    $pStmt->execute([$uid]);
    $pays = $pStmt->fetchAll(PDO::FETCH_ASSOC);

    $pendingComm = 0.0;
    if (($usr['role'] ?? '') === 'agency') {
        try {
            $cs = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE agency_id = ? AND status != 'paid'");
            $cs->execute([$uid]);
            $pendingComm = (float)$cs->fetchColumn();
        } catch (Throwable) { $pendingComm = 0.0; }
    }

    $sStmt = $db->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(amount),0) AS tot, MAX(created_at) AS last_at FROM payments WHERE user_id = ? AND status='confirmed'");
    $sStmt->execute([$uid]);
    $summ = $sStmt->fetch(PDO::FETCH_ASSOC);

    $tlLabels = [
        'tender_overage'  => 'Tender Overage Paid',      'revision_fee'    => 'Revision Fee Paid',
        'bid_pack'        => 'Bid Pack Purchased',        'premium_monthly' => 'Premium — Monthly',
        'premium_annual'  => 'Premium — Annual',          'backout_fine'    => 'Backout Fine Charged',
        'vendor_listing'  => 'Vendor Listing Fee Paid',   'commission'      => 'Commission on Deal',
        'other'           => 'Manual Payment',
    ];

    echo json_encode([
        'user' => [
            'id'             => (int)$usr['id'],
            'name'           => (string)$usr['name'],
            'display'        => (string)($usr['display_name'] ?: $usr['name']),
            'email'          => (string)$usr['email'],
            'role'           => (string)$usr['role'],
            'plan_type'      => (string)($usr['plan_type'] ?? 'free'),
            'prem_start'     => (string)($usr['premium_start_date'] ?? ''),
            'prem_end'       => (string)($usr['premium_end_date'] ?? ''),
            'bid_credits'    => (int)$usr['bid_credits'],
            'tender_credits' => (int)$usr['tender_credits'],
            'joined_at'      => (string)$usr['joined_at'],
            'public_id'      => (string)($usr['public_id'] ?? ''),
        ],
        'summary' => [
            'payment_count'      => (int)$summ['cnt'],
            'lifetime_total'     => (float)$summ['tot'],
            'last_payment_at'    => (string)($summ['last_at'] ?? ''),
            'pending_commission' => $pendingComm,
        ],
        'timeline' => array_map(fn($p) => [
            'id'          => (int)$p['id'],
            'type'        => (string)$p['type'],
            'typeLbl'     => (string)($tlLabels[$p['type']] ?? ucfirst($p['type'])),
            'amount'      => (float)$p['amount'],
            'method'      => (string)$p['method'],
            'ref'         => (string)($p['reference'] ?? ''),
            'note'        => (string)($p['note'] ?? ''),
            'date'        => (string)$p['created_at'],
            'receipt'    => (string)($p['payment_receipt']   ?? ''),
            'livePhoto'  => (string)($p['payment_live_photo'] ?? ''),
            'confirmedBy'=> (string)($p['confirmed_by_name']  ?? ''),
        ], $pays),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    exit;
}

/* Payment type metadata: label, default amount, auto-action on confirm */
$TYPES = [
    'tender_overage'   => ['label'=>'Tender Overage',      'amt'=>CLIENT_OVERAGE_FEE,        'role'=>'client', 'auto'=>'grant_tender'],
    'revision_fee'     => ['label'=>'Revision Fee',        'amt'=>CLIENT_REVISION_FEE,       'role'=>'client', 'auto'=>null],
    'bid_pack'         => ['label'=>'Bid Pack (' . AGENCY_BID_CREDIT_COUNT . ' bids)', 'amt'=>AGENCY_BID_CREDIT_PRICE, 'role'=>'agency', 'auto'=>'grant_bids'],
    'premium_monthly'  => ['label'=>'Premium — Monthly',    'amt'=>AGENCY_PREMIUM_MONTHLY,    'role'=>'agency', 'auto'=>'activate_premium_monthly'],
    'premium_annual'   => ['label'=>'Premium — Annual',     'amt'=>AGENCY_PREMIUM_ANNUAL,     'role'=>'agency', 'auto'=>'activate_premium_annual'],
    'backout_fine'     => ['label'=>'Backout Fine',        'amt'=>AGENCY_BACKOUT_FEE,        'role'=>'agency', 'auto'=>null],
    'vendor_listing'   => ['label'=>'Vendor Listing',      'amt'=>VENDOR_LISTING_FEE,        'role'=>'vendor', 'auto'=>null],
    'commission'       => ['label'=>'Commission on Deal',  'amt'=>0,                         'role'=>'any',    'auto'=>null],
    'other'            => ['label'=>'Other',               'amt'=>0,                         'role'=>'any',    'auto'=>null],
];

/* ── Action handlers ───────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $uid    = (int)($_POST['user_id']  ?? 0);
        $type   = trim((string)($_POST['type']    ?? 'other'));
        $amount = (float)($_POST['amount']  ?? 0);
        $method = trim((string)($_POST['method'] ?? 'upi'));
        $ref    = trim((string)($_POST['reference']  ?? ''));
        $note   = trim((string)($_POST['note']   ?? ''));

        /* ── Both proofs mandatory ── */
        $redir = 'admin/payments.php' . (!empty($_POST['back_qs']) ? '?' . $_POST['back_qs'] : '');
        $allowedExts  = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        $hasReceipt   = !empty($_FILES['payment_receipt']['name']) && $_FILES['payment_receipt']['error'] === UPLOAD_ERR_OK;
        $hasLivePhoto = !empty($_FILES['payment_live_photo']['name']) && $_FILES['payment_live_photo']['error'] === UPLOAD_ERR_OK;
        if (!$hasReceipt && !$hasLivePhoto) {
            setFlash('danger', 'Both payment receipt and live payment photo are mandatory.');
            redirect($redir);
        }
        if (!$hasReceipt) {
            setFlash('danger', 'Please upload the payment receipt.');
            redirect($redir);
        }
        if (!$hasLivePhoto) {
            setFlash('danger', 'Please capture a live payment photo.');
            redirect($redir);
        }

        /* ── Validate + save receipt ── */
        $receiptPath = null;
        $rf = $_FILES['payment_receipt'];
        if ($rf['size'] > 5 * 1024 * 1024) { setFlash('danger', 'Receipt file size must not exceed 5 MB.'); redirect($redir); }
        $rfExt  = strtolower(pathinfo($rf['name'], PATHINFO_EXTENSION));
        $rfMime = mime_content_type($rf['tmp_name']);
        if (!in_array($rfExt, $allowedExts, true) || !in_array($rfMime, $allowedMimes, true)) {
            setFlash('danger', 'Invalid receipt file type. Please upload JPG, PNG, WEBP, or PDF only.');
            redirect($redir);
        }
        $rfDir = UPLOAD_DIR . 'payment_receipts/';
        if (!is_dir($rfDir)) mkdir($rfDir, 0750, true);
        $rfName = 'receipt_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 6) . '.' . $rfExt;
        if (!move_uploaded_file($rf['tmp_name'], $rfDir . $rfName)) {
            setFlash('danger', 'Could not save receipt file. Please try again.');
            redirect($redir);
        }
        $receiptPath = 'payment_receipts/' . $rfName;

        /* ── Validate + save live photo ── */
        $livePhotoPath = null;
        $lf = $_FILES['payment_live_photo'];
        $liveImgExts  = ['jpg', 'jpeg', 'png', 'webp'];
        $liveImgMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if ($lf['size'] > 5 * 1024 * 1024) { setFlash('danger', 'Live photo file size must not exceed 5 MB.'); redirect($redir); }
        $lfExt  = strtolower(pathinfo($lf['name'], PATHINFO_EXTENSION));
        $lfMime = mime_content_type($lf['tmp_name']);
        if (!in_array($lfExt, $liveImgExts, true) || !in_array($lfMime, $liveImgMimes, true)) {
            setFlash('danger', 'Invalid live photo format. Camera capture must be JPG, PNG, or WEBP.');
            redirect($redir);
        }
        $lfDir = UPLOAD_DIR . 'payment_receipts/';
        if (!is_dir($lfDir)) mkdir($lfDir, 0750, true);
        $lfName = 'livephoto_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 6) . '.' . $lfExt;
        if (!move_uploaded_file($lf['tmp_name'], $lfDir . $lfName)) {
            setFlash('danger', 'Could not save live photo. Please try again.');
            redirect($redir);
        }
        $livePhotoPath = 'payment_receipts/' . $lfName;
        /* ── End proof uploads ── */

        if ($uid > 0 && $amount > 0 && isset($TYPES[$type])) {
            /* Always recorded as confirmed — admin only logs payments that are already received. */
            $db->prepare(
                "INSERT INTO payments (user_id, type, amount, status, method, reference, note, payment_receipt, payment_live_photo, confirmed_at, confirmed_by)
                 VALUES (?,?,?, 'confirmed', ?,?,?,?,?, NOW(), ?)"
            )->execute([$uid, $type, $amount, $method, $ref ?: null, $note ?: null, $receiptPath, $livePhotoPath, (int)currentUserId()]);
            if (!empty($TYPES[$type]['auto'])) {
                try {
                    $msg = autoApply($db, $uid, $TYPES[$type]['auto']);
                    setFlash('success', 'Payment recorded · ' . $msg);
                } catch (Throwable $e) {
                    setFlash('danger', 'Payment saved but auto-apply FAILED: ' . $e->getMessage());
                }
            } else {
                setFlash('success', 'Payment recorded.');
            }
        } else {
            setFlash('danger', 'Invalid payment details.');
        }
    } elseif ($action === 'reapply') {
        $id = (int)($_POST['payment_id'] ?? 0);
        $p = $db->prepare("SELECT * FROM payments WHERE id = ?");
        $p->execute([$id]);
        $p = $p->fetch(PDO::FETCH_ASSOC);
        if ($p && !empty($TYPES[$p['type']]['auto'])) {
            try {
                $msg = autoApply($db, (int)$p['user_id'], $TYPES[$p['type']]['auto']);
                setFlash('success', 'Credits re-applied · ' . $msg);
            } catch (Throwable $e) {
                setFlash('danger', 'Re-apply FAILED: ' . $e->getMessage());
            }
        } else {
            setFlash('danger', 'Re-apply not available for this payment type.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['payment_id'] ?? 0);
        $db->prepare("DELETE FROM payments WHERE id = ?")->execute([$id]);
        setFlash('success', 'Payment record deleted.');
    }

    redirect('admin/payments.php' . (!empty($_POST['back_qs']) ? '?' . $_POST['back_qs'] : ''));
}

/** Apply automatic credit/subscription based on payment type. Returns a human-readable result string. Throws on failure. */
function autoApply(PDO $db, int $uid, string $auto): string {
    if ($auto === 'grant_tender') {
        $s = $db->prepare("UPDATE users SET tender_credits = COALESCE(tender_credits,0) + 1 WHERE id = ?");
        $s->execute([$uid]);
        if ($s->rowCount() < 1) throw new RuntimeException("User id {$uid} not found");
        $bal = (int)$db->query("SELECT COALESCE(tender_credits,0) FROM users WHERE id={$uid}")->fetchColumn();
        return "+1 tender credit (balance: {$bal})";
    } elseif ($auto === 'grant_bids') {
        $s = $db->prepare("UPDATE users SET bid_credits = COALESCE(bid_credits,0) + ? WHERE id = ?");
        $s->execute([AGENCY_BID_CREDIT_COUNT, $uid]);
        if ($s->rowCount() < 1) throw new RuntimeException("User id {$uid} not found");
        $bal = (int)$db->query("SELECT COALESCE(bid_credits,0) FROM users WHERE id={$uid}")->fetchColumn();
        return "+" . AGENCY_BID_CREDIT_COUNT . " bid credits (balance: {$bal})";
    } elseif ($auto === 'activate_premium_monthly' || $auto === 'activate_premium_annual' || $auto === 'activate_premium') {
        $endDate = match ($auto) {
            'activate_premium_monthly' => (new DateTime())->modify('+1 month')->format('Y-m-d H:i:s'),
            'activate_premium_annual'  => (new DateTime())->modify('+1 year')->format('Y-m-d H:i:s'),
            default                    => null, // legacy: no expiry
        };
        if ($endDate !== null) {
            $s = $db->prepare("UPDATE users SET plan_type='premium', premium_start_date=NOW(), premium_end_date=? WHERE id=?");
            $s->execute([$endDate, $uid]);
        } else {
            $s = $db->prepare("UPDATE users SET plan_type='premium' WHERE id=?");
            $s->execute([$uid]);
        }
        if ($s->rowCount() < 1) throw new RuntimeException("User id {$uid} not found");
        return $endDate
            ? "premium activated · expires " . date('d M Y', strtotime($endDate))
            : "premium plan activated (no expiry)";
    }
    return "no auto-action";
}

$flash = getFlash();

/* ── Filters ───────────────────────────────────────────── */
$q        = trim((string)($_GET['q']         ?? ''));
$typeF    = trim((string)($_GET['type']      ?? ''));
$sort     = $_GET['sort']       ?? 'created_desc';
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo   = trim((string)($_GET['date_to']   ?? ''));
$methodF  = trim((string)($_GET['method']    ?? ''));
$roleF    = trim((string)($_GET['role']      ?? ''));
$amtMin   = (float)($_GET['amt_min'] ?? 0);
$amtMax   = (float)($_GET['amt_max'] ?? 0);

$where = ["p.status='confirmed'"]; $params = [];
if ($q) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ? OR u.public_id LIKE ? OR p.reference LIKE ? OR p.note LIKE ?)";
    array_push($params, "%$q%","%$q%","%$q%","%$q%","%$q%");
}
if ($typeF && isset($TYPES[$typeF]))                          { $where[] = "p.type = ?";              $params[] = $typeF;    }
if ($dateFrom)                                               { $where[] = "DATE(p.created_at) >= ?"; $params[] = $dateFrom; }
if ($dateTo)                                                 { $where[] = "DATE(p.created_at) <= ?"; $params[] = $dateTo;   }
if ($methodF)                                                { $where[] = "p.method = ?";            $params[] = $methodF;  }
if ($roleF && in_array($roleF, ['client','agency','vendor'])) { $where[] = "u.role = ?";             $params[] = $roleF;    }
if ($amtMin > 0)                                             { $where[] = "p.amount >= ?";           $params[] = $amtMin;   }
if ($amtMax > 0)                                             { $where[] = "p.amount <= ?";           $params[] = $amtMax;   }
$whereStr = 'WHERE ' . implode(' AND ', $where);

$orderMap = [
    'created_desc' => 'p.created_at DESC',
    'created_asc'  => 'p.created_at ASC',
    'amount_desc'  => 'p.amount DESC',
    'amount_asc'   => 'p.amount ASC',
];
$orderBy = $orderMap[$sort] ?? $orderMap['created_desc'];

$stmt = $db->prepare(
    "SELECT p.*, u.name AS user_name, u.email, u.role, u.public_id,
            COALESCE(u.tender_credits,0) AS tender_credits,
            COALESCE(u.bid_credits,0)    AS bid_credits,
            u.plan_type
     FROM payments p
     JOIN users u ON u.id = p.user_id
     $whereStr
     ORDER BY $orderBy
     LIMIT 200"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totals = $db->query(
    "SELECT
        COUNT(*) AS total,
        SUM(amount) AS revenue_sum,
        SUM(CASE WHEN MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW()) THEN amount ELSE 0 END) AS month_sum,
        SUM(CASE WHEN MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW()) THEN 1 ELSE 0 END) AS month_count
     FROM payments WHERE status='confirmed'"
)->fetch();

$anyFilter = $q || $typeF || $sort !== 'created_desc' || $dateFrom || $dateTo || $methodF || $roleF || $amtMin || $amtMax;
$activeNav = 'payments';

/* User search for add form */
$prefillUser = null;
if (!empty($_GET['user'])) {
    $ps = $db->prepare("SELECT id, name, email, role FROM users WHERE public_id = ? OR email = ? LIMIT 1");
    $ps->execute([$_GET['user'], $_GET['user']]);
    $prefillUser = $ps->fetch(PDO::FETCH_ASSOC);
}

/* All billable users for the picker (clients + agencies + vendors) */
$allUsers = $db->query(
    "SELECT u.id, u.public_id, u.name, u.email, u.role,
            COALESCE(c.company_name, a.agency_name, v.name, u.name) AS display
     FROM users u
     LEFT JOIN clients  c ON c.user_id  = u.id
     LEFT JOIN agencies a ON a.user_id  = u.id
     LEFT JOIN vendors  v ON v.user_id  = u.id
     WHERE u.role IN ('client','agency','vendor') AND u.status != 'banned'
     ORDER BY u.role, COALESCE(c.company_name, a.agency_name, v.name, u.name)"
)->fetchAll();
?>
<?php
/* ── Extra data for premium financial dashboard ── */
$kpiToday = $db->query(
    "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount),0) AS rev
     FROM payments WHERE status='confirmed' AND DATE(created_at)=CURDATE()"
)->fetch();
$kpiTodayCount = (int)($kpiToday['cnt']  ?? 0);
$kpiTodayRev   = (float)($kpiToday['rev'] ?? 0);
$kpiPremCount  = (int)$db->query("SELECT COUNT(*) FROM payments WHERE status='confirmed' AND type IN ('premium_monthly','premium_annual')")->fetchColumn();
$kpiCommRev    = (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='confirmed' AND type='commission'")->fetchColumn();
$kpiTenderRev  = (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='confirmed' AND type='tender_overage'")->fetchColumn();
$kpiBidRev     = (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='confirmed' AND type='bid_pack'")->fetchColumn();
$kpiPremRev    = (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='confirmed' AND type IN ('premium_monthly','premium_annual')")->fetchColumn();
$revTotal   = (float)$totals['revenue_sum'];
$revMonth   = (float)$totals['month_sum'];
$cntTotal   = (int)$totals['total'];
$cntMonth   = (int)$totals['month_count'];
$avgPayment = $cntTotal > 0 ? round($revTotal / $cntTotal) : 0;

/* Per-user payment summaries for user context panel */
$userPaySums = [];
foreach ($db->query(
    "SELECT user_id, COUNT(*) AS cnt, COALESCE(SUM(amount),0) AS total, MAX(created_at) AS last_at
     FROM payments WHERE status='confirmed' GROUP BY user_id"
)->fetchAll() as $ps) {
    $userPaySums[(int)$ps['user_id']] = ['cnt'=>(int)$ps['cnt'],'total'=>(float)$ps['total'],'last_at'=>(string)$ps['last_at']];
}

/* Enhanced user list with financial fields for JS picker + context panel */
$allUsersJs = $db->query(
    "SELECT u.id, u.public_id, u.name, u.email, u.role,
            COALESCE(u.tender_credits,0) AS tender_credits,
            COALESCE(u.bid_credits,0) AS bid_credits,
            u.plan_type,
            u.premium_end_date,
            u.created_at AS joined_at,
            COALESCE(c.company_name, a.agency_name, v.name, u.name) AS display
     FROM users u
     LEFT JOIN clients  c ON c.user_id = u.id
     LEFT JOIN agencies a ON a.user_id = u.id
     LEFT JOIN vendors  v ON v.user_id = u.id
     WHERE u.role IN ('client','agency','vendor') AND u.status != 'banned'
     ORDER BY u.role, COALESCE(c.company_name, a.agency_name, v.name, u.name)"
)->fetchAll();

/* Type tabs & breakdown */
$typeCounts = $db->query(
    "SELECT type, COUNT(*) AS c, SUM(amount) AS s FROM payments WHERE status='confirmed' GROUP BY type"
)->fetchAll(PDO::FETCH_UNIQUE);
$totalC = array_sum(array_column($typeCounts, 'c'));
$tabs = [['key'=>'','label'=>'All','icon'=>'list','count'=>(int)$totalC]];
foreach ($TYPES as $k => $t) {
    if (!empty($typeCounts[$k]['c'])) $tabs[] = ['key'=>$k,'label'=>$t['label'],'icon'=>'indian-rupee','count'=>(int)$typeCounts[$k]['c']];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payments — Financial Dashboard · GooseDock Admin</title>
<link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<meta name="theme-color" content="#2c6a54">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<?php require_once __DIR__ . '/includes/directory_css.php'; ?>
<style>
/* ═══════════════════════════════════════════════════════
   GooseDock — Premium Financial Dashboard
   ═══════════════════════════════════════════════════════ */

/* ── Shell ───────────────────────────────────────────── */
.pf-wrap { padding: 0 0 100px; }
.pf-body { padding: 20px 26px 0; max-width: 1400px; margin: 0 auto; }
@media(max-width:720px){ .pf-body { padding: 14px 14px 0; } }

/* ── Flash ───────────────────────────────────────────── */
.pf-flash { display:flex; align-items:flex-start; gap:10px; padding:13px 16px; margin-bottom:18px; border:1px solid; border-left:3px solid; font-family:'Inter',sans-serif; font-size:.82rem; font-weight:500; line-height:1.4; }
.pf-flash.success { background:rgba(44,106,84,.06); border-color:rgba(44,106,84,.22); border-left-color:#2c6a54; color:#1f5742; }
.pf-flash.danger  { background:rgba(220,38,38,.05); border-color:rgba(220,38,38,.2);  border-left-color:#dc2626; color:#991b1b; }
.pf-flash i { width:15px; height:15px; flex-shrink:0; margin-top:1px; }

/* ── Hero band ───────────────────────────────────────── */
.pf-hero {
  display:flex; align-items:flex-end; justify-content:space-between; gap:20px; flex-wrap:wrap;
  background:linear-gradient(135deg,#2c6a54 0%,#1b4e3c 100%);
  border-bottom:3px solid #c0654a;
  padding:22px 28px 20px; margin:-22px -28px 22px;
}
@media(max-width:720px){ .pf-hero { margin:-14px -14px 18px; padding:18px 16px 16px; } }
.pf-hero-text { flex:1; min-width:0; }
.pf-hero-eyebrow {
  display:flex; align-items:center; gap:6px;
  font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:800;
  letter-spacing:1.6px; text-transform:uppercase; color:rgba(255,217,158,.7); margin-bottom:6px;
}
.pf-hero-eyebrow::before { content:''; width:5px; height:5px; background:#c0654a; border-radius:50%; box-shadow:0 0 0 3px rgba(192,101,74,.28); }
.pf-hero-title  { font-family:'Plus Jakarta Sans',sans-serif; font-size:1.5rem; font-weight:900; color:#FAF9F5; letter-spacing:-.5px; margin:0 0 5px; line-height:1.1; }
.pf-hero-desc   { font-family:'Inter',sans-serif; font-size:.76rem; color:rgba(250,249,245,.52); margin:0; }
.pf-hero-badges { display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; flex-shrink:0; }
.pf-hero-badge { display:flex; flex-direction:column; align-items:center; padding:10px 16px; background:rgba(250,249,245,.08); border:1px solid rgba(250,249,245,.14); min-width:88px; text-align:center; }
.pf-hero-badge.coral { background:rgba(192,101,74,.2); border-color:rgba(192,101,74,.38); }
.pf-hero-badge-val { font-family:'Plus Jakarta Sans',sans-serif; font-size:1.1rem; font-weight:900; color:#FAF9F5; line-height:1; margin-bottom:4px; }
.pf-hero-badge-lbl { font-family:'Inter',sans-serif; font-size:.62rem; color:rgba(250,249,245,.52); white-space:nowrap; }
@media(max-width:600px){ .pf-hero-badges { display:none; } }

/* ── KPI cards ───────────────────────────────────────── */
.pf-kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:10px; }
.pf-kpi-grid.secondary { margin-bottom:20px; }
@media(max-width:880px){ .pf-kpi-grid { grid-template-columns:repeat(2,1fr); } }
@media(max-width:460px){ .pf-kpi-grid { gap:7px; } }

.pf-kpi {
  background:#fff; position:relative; overflow:hidden;
  border:1px solid rgba(44,106,84,.1); border-top:3px solid #2c6a54;
  padding:16px 18px 14px;
  box-shadow:0 2px 8px rgba(44,106,84,.05),0 1px 2px rgba(0,0,0,.03);
  transition:transform .2s,box-shadow .2s;
}
.pf-kpi:hover { transform:translateY(-2px); box-shadow:0 8px 22px rgba(44,106,84,.1); }
.pf-kpi.coral { border-top-color:#c0654a; }
.pf-kpi.gold  { border-top-color:#d4960a; }
.pf-kpi::after { content:''; position:absolute; bottom:-8px; right:-8px; width:56px; height:56px; border-radius:50%; background:rgba(44,106,84,.04); pointer-events:none; }
.pf-kpi.coral::after { background:rgba(192,101,74,.04); }
.pf-kpi.gold::after  { background:rgba(212,150,10,.04); }
.pf-kpi-icon { width:30px; height:30px; margin-bottom:10px; display:flex; align-items:center; justify-content:center; background:rgba(44,106,84,.08); border:1px solid rgba(44,106,84,.14); }
.pf-kpi.coral .pf-kpi-icon { background:rgba(192,101,74,.08); border-color:rgba(192,101,74,.18); }
.pf-kpi.gold  .pf-kpi-icon { background:rgba(212,150,10,.08); border-color:rgba(212,150,10,.18); }
.pf-kpi-icon i { width:14px; height:14px; color:#2c6a54; }
.pf-kpi.coral .pf-kpi-icon i { color:#c0654a; }
.pf-kpi.gold  .pf-kpi-icon i { color:#d4960a; }
.pf-kpi-val { font-family:'Plus Jakarta Sans',sans-serif; font-size:1.4rem; font-weight:900; color:#2c6a54; line-height:1; letter-spacing:-.5px; margin-bottom:4px; }
.pf-kpi.coral .pf-kpi-val { color:#c0654a; }
.pf-kpi.gold  .pf-kpi-val { color:#d4960a; }
.pf-kpi-lbl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:800; letter-spacing:.9px; text-transform:uppercase; color:rgba(26,20,20,.45); }
.pf-kpi-sub { font-family:'Inter',sans-serif; font-size:.66rem; color:rgba(26,20,20,.38); margin-top:3px; }
.pf-kpi-grid.secondary .pf-kpi { padding:12px 16px 10px; }
.pf-kpi-grid.secondary .pf-kpi-icon { width:26px; height:26px; margin-bottom:8px; }
.pf-kpi-grid.secondary .pf-kpi-icon i { width:12px; height:12px; }
.pf-kpi-grid.secondary .pf-kpi-val { font-size:1.15rem; }

/* ── Revenue breakdown bar ───────────────────────────── */
.pf-breakdown { background:#fff; border:1px solid rgba(44,106,84,.1); border-left:3px solid #2c6a54; padding:11px 18px; margin-bottom:18px; display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
.pf-breakdown-lbl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:800; letter-spacing:1px; text-transform:uppercase; color:rgba(26,20,20,.38); flex-shrink:0; margin-right:4px; }
.pf-bd-chip { display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border:1px solid rgba(26,20,20,.1); background:rgba(26,20,20,.025); font-family:'Plus Jakarta Sans',sans-serif; font-size:.63rem; font-weight:700; color:rgba(26,20,20,.6); text-decoration:none; transition:all .14s; }
.pf-bd-chip:hover { border-color:#2c6a54; color:#2c6a54; background:rgba(44,106,84,.05); }
.pf-bd-chip-n   { font-family:'Inter',monospace; font-size:.68rem; font-weight:800; color:#c0654a; }
.pf-bd-chip-amt { font-size:.58rem; color:rgba(26,20,20,.38); }

/* ── Record Payment form ─────────────────────────────── */
.pf-form-card { background:#fff; border:1px solid rgba(44,106,84,.14); overflow:hidden; box-shadow:0 4px 18px rgba(44,106,84,.07),0 1px 3px rgba(0,0,0,.04); margin-bottom:24px; }
.pf-form-hd { padding:16px 24px; background:linear-gradient(135deg,#2c6a54 0%,#1b4e3c 100%); border-bottom:3px solid #c0654a; display:flex; align-items:center; justify-content:space-between; gap:14px; }
.pf-form-hd-left { display:flex; align-items:center; gap:12px; }
.pf-form-hd-icon { flex-shrink:0; width:36px; height:36px; background:rgba(255,217,158,.14); border:1px solid rgba(255,217,158,.32); display:flex; align-items:center; justify-content:center; }
.pf-form-hd-icon i { width:17px; height:17px; color:#FFD79E; }
.pf-form-hd-title { font-family:'Plus Jakarta Sans',sans-serif; font-size:.84rem; font-weight:900; color:#FAF9F5; letter-spacing:.8px; text-transform:uppercase; }
.pf-form-hd-sub { font-family:'Inter',sans-serif; font-size:.7rem; color:rgba(250,249,245,.52); margin-top:2px; }
.pf-form-hd-badge { display:inline-flex; align-items:center; gap:5px; padding:4px 11px; background:rgba(255,217,158,.12); border:1px solid rgba(255,217,158,.28); font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase; color:#FFD79E; flex-shrink:0; }
.pf-form-hd-badge i { width:11px; height:11px; }
@media(max-width:540px){ .pf-form-hd-badge { display:none; } }
.pf-form-body { padding:22px 24px 24px; display:flex; flex-direction:column; gap:18px; }
@media(max-width:720px){ .pf-form-body { padding:16px 16px 18px; gap:14px; } }

/* Section dividers */
.pf-sec-div { display:flex; align-items:center; gap:8px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:800; letter-spacing:1.1px; text-transform:uppercase; color:rgba(26,20,20,.38); }
.pf-sec-div::after { content:''; flex:1; height:1px; background:rgba(26,20,20,.07); }
.pf-sec-div i { width:12px; height:12px; color:#c0654a; flex-shrink:0; }

/* Field grid */
.pf-grid { display:grid; gap:12px; }
.pf-grid-4 { grid-template-columns:repeat(4,1fr); }
.pf-grid-3 { grid-template-columns:repeat(3,1fr); }
.pf-grid-2 { grid-template-columns:repeat(2,1fr); }
@media(max-width:900px){ .pf-grid-4 { grid-template-columns:repeat(2,1fr); } .pf-grid-3 { grid-template-columns:repeat(2,1fr); } }
@media(max-width:560px){ .pf-grid-4,.pf-grid-3,.pf-grid-2 { grid-template-columns:1fr; } }
.pf-span2 { grid-column:span 2; }
.pf-full  { grid-column:1/-1; }

/* Fields */
.pf-fld { display:flex; flex-direction:column; gap:5px; }
.pf-fld label { font-family:'Plus Jakarta Sans',sans-serif; font-size:.62rem; font-weight:800; letter-spacing:.75px; text-transform:uppercase; color:rgba(26,20,20,.55); display:flex; align-items:center; gap:4px; }
.pf-fld label .req { color:#c0654a; font-size:.78rem; }
.pf-fld input,.pf-fld select,.pf-fld textarea { padding:10px 12px; background:#fff; border:1.5px solid rgba(26,20,20,.13); font-family:'Inter',sans-serif; font-size:.84rem; color:#1a1414; outline:none; font-weight:500; transition:border-color .15s,box-shadow .15s; }
.pf-fld input::placeholder,.pf-fld textarea::placeholder { color:rgba(26,20,20,.28); }
.pf-fld input:focus,.pf-fld select:focus,.pf-fld textarea:focus { border-color:#c0654a; box-shadow:0 0 0 3px rgba(192,101,74,.1); }
.pf-fld textarea { resize:vertical; min-height:72px; }
.pf-fld-hint { font-family:'Inter',sans-serif; font-size:.67rem; color:rgba(26,20,20,.38); margin-top:2px; line-height:1.4; }
.pf-fld-err  { display:none; font-family:'Inter',sans-serif; font-size:.7rem; color:#dc2626; font-weight:600; margin-top:3px; }

/* User search picker */
.pf-user-pick { position:relative; }
.pf-user-pick input#payUserSearch { width:100%; padding:10px 38px 10px 12px; background:#fff url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23c0654a' stroke-width='2'><circle cx='11' cy='11' r='8'/><path d='m21 21-4.3-4.3'/></svg>") no-repeat right 11px center / 14px; border:1.5px solid rgba(26,20,20,.13); font-family:'Inter',sans-serif; font-size:.84rem; color:#1a1414; outline:none; font-weight:500; transition:border-color .15s,box-shadow .15s; }
.pf-user-pick input#payUserSearch:focus { border-color:#c0654a; box-shadow:0 0 0 3px rgba(192,101,74,.1); }
.pf-user-pick input#payUserSearch::placeholder { color:rgba(26,20,20,.28); }
.pay-user-dropdown { display:none; position:absolute; top:100%; left:0; right:0; z-index:80; background:#fff; border:1px solid rgba(26,20,20,.13); border-top:none; box-shadow:0 14px 32px rgba(44,106,84,.14); max-height:280px; overflow-y:auto; }
.pay-user-dropdown.open { display:block; }
.pay-user-opt { display:flex; align-items:center; gap:10px; padding:10px 14px; cursor:pointer; border-bottom:1px solid rgba(26,20,20,.06); transition:background .12s; }
.pay-user-opt:last-child { border-bottom:none; }
.pay-user-opt:hover { background:rgba(192,101,74,.05); }
.pay-user-opt-role { flex-shrink:0; font-family:'Plus Jakarta Sans',sans-serif; font-size:.55rem; font-weight:900; letter-spacing:.8px; text-transform:uppercase; padding:3px 7px; border:1px solid; white-space:nowrap; }
.pay-user-opt-role.client { background:rgba(44,106,84,.08); color:#2c6a54; border-color:rgba(44,106,84,.3); }
.pay-user-opt-role.agency { background:rgba(192,101,74,.1); color:#c0654a; border-color:rgba(192,101,74,.35); }
.pay-user-opt-role.vendor { background:rgba(255,217,158,.25); color:#7a5320; border-color:rgba(255,217,158,.55); }
.pay-user-opt-body { flex:1; min-width:0; }
.pay-user-opt-name { font-family:'Plus Jakarta Sans',sans-serif; font-weight:700; color:#1a1414; font-size:.84rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pay-user-opt-sub  { font-size:.7rem; color:rgba(26,20,20,.5); margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pay-user-opt-pid  { font-family:'Inter',monospace; font-size:.64rem; color:#c0654a; flex-shrink:0; }
.pay-user-empty    { padding:16px; text-align:center; color:rgba(26,20,20,.45); font-size:.82rem; }

/* User context panel */
.pf-user-panel { display:none; background:rgba(44,106,84,.03); border:1px solid rgba(44,106,84,.14); border-left:3px solid #2c6a54; padding:14px 16px; margin-top:8px; animation:pfPanelIn .2s ease; }
@keyframes pfPanelIn { from{opacity:0;transform:translateY(-5px)} to{opacity:1;transform:none} }
.pf-user-panel.visible { display:block; }
.pf-up-header { display:flex; align-items:center; gap:10px; margin-bottom:12px; }
.pf-up-avatar { width:36px; height:36px; flex-shrink:0; background:linear-gradient(135deg,#2c6a54,#1b4e3c); display:flex; align-items:center; justify-content:center; font-family:'Plus Jakarta Sans',sans-serif; font-size:.88rem; font-weight:900; color:#FAF9F5; }
.pf-up-name  { font-family:'Plus Jakarta Sans',sans-serif; font-size:.88rem; font-weight:800; color:#1a1414; }
.pf-up-email { font-family:'Inter',sans-serif; font-size:.72rem; color:rgba(26,20,20,.5); margin-top:1px; }
.pf-up-role  { margin-left:auto; flex-shrink:0; font-family:'Plus Jakarta Sans',sans-serif; font-size:.55rem; font-weight:900; letter-spacing:.9px; text-transform:uppercase; padding:3px 8px; border:1px solid; }
.pf-up-role.client { background:rgba(44,106,84,.08); color:#2c6a54; border-color:rgba(44,106,84,.28); }
.pf-up-role.agency { background:rgba(192,101,74,.1); color:#c0654a; border-color:rgba(192,101,74,.32); }
.pf-up-role.vendor { background:rgba(255,217,158,.2); color:#7a5320; border-color:rgba(255,217,158,.5); }
.pf-up-stats { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; }
@media(max-width:640px){ .pf-up-stats { grid-template-columns:repeat(2,1fr); } }
.pf-up-stat  { background:#fff; border:1px solid rgba(26,20,20,.08); padding:8px 10px; }
.pf-up-stat-val { font-family:'Plus Jakarta Sans',sans-serif; font-size:.96rem; font-weight:900; color:#2c6a54; line-height:1; }
.pf-up-stat-lbl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.56rem; font-weight:700; letter-spacing:.8px; text-transform:uppercase; color:rgba(26,20,20,.4); margin-top:3px; }

/* Drag & drop receipt */
.pf-dropzone { border:2px dashed rgba(44,106,84,.3); background:rgba(44,106,84,.025); padding:28px 20px; text-align:center; cursor:pointer; transition:border-color .2s,background .2s; position:relative; overflow:hidden; }
.pf-dropzone:hover,.pf-dropzone.dragover { border-color:#c0654a; background:rgba(192,101,74,.04); }
.pf-dropzone.has-file { border-style:solid; border-color:#2c6a54; }
.pf-dropzone input[type="file"] { position:absolute; inset:0; width:100%; height:100%; opacity:0; cursor:pointer; z-index:2; }
.pf-dz-icon { width:36px; height:36px; margin:0 auto 10px; display:flex; align-items:center; justify-content:center; background:rgba(44,106,84,.1); }
.pf-dz-icon i { width:18px; height:18px; color:#2c6a54; }
.pf-dz-title { font-family:'Plus Jakarta Sans',sans-serif; font-size:.82rem; font-weight:800; color:#2c6a54; margin-bottom:4px; }
.pf-dz-sub   { font-family:'Inter',sans-serif; font-size:.7rem; color:rgba(26,20,20,.45); }
.pf-dz-fmts  { display:flex; align-items:center; justify-content:center; gap:6px; margin-top:10px; flex-wrap:wrap; }
.pf-fmt-tag  { padding:2px 7px; border:1px solid rgba(26,20,20,.15); font-family:'Inter',sans-serif; font-size:.62rem; font-weight:700; letter-spacing:.5px; text-transform:uppercase; color:rgba(26,20,20,.55); }
.pf-receipt-preview { display:none; margin-top:12px; position:relative; z-index:3; pointer-events:all; }
.pf-receipt-preview img { max-width:200px; max-height:130px; object-fit:cover; border:2px solid rgba(44,106,84,.25); display:block; margin:0 auto 8px; }
.pf-receipt-meta { font-family:'Inter',sans-serif; font-size:.7rem; color:rgba(26,20,20,.55); display:flex; align-items:center; justify-content:center; gap:10px; flex-wrap:wrap; }
.pf-receipt-remove { font-family:'Plus Jakarta Sans',sans-serif; font-size:.64rem; font-weight:800; color:#dc2626; background:none; border:none; cursor:pointer; padding:0; text-decoration:underline; pointer-events:all; position:relative; z-index:4; }
.pf-receipt-pdf { display:flex; align-items:center; justify-content:center; gap:8px; padding:12px; background:rgba(192,101,74,.06); border:1px solid rgba(192,101,74,.22); font-family:'Inter',sans-serif; font-size:.78rem; color:#c0654a; font-weight:500; }
.pf-receipt-pdf i { width:16px; height:16px; flex-shrink:0; }

/* Form footer */
.pf-form-footer { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding-top:6px; border-top:1px solid rgba(26,20,20,.07); }
.pf-form-tip   { font-family:'Inter',sans-serif; font-size:.74rem; color:rgba(26,20,20,.42); }
.pf-form-tip a { color:#2c6a54; font-weight:700; text-decoration:none; }
.pf-form-tip a:hover { text-decoration:underline; }
.pf-submit-btn { display:inline-flex; align-items:center; gap:8px; padding:12px 26px; background:linear-gradient(180deg,#2c6a54 0%,#1b4e3c 100%); color:#FAF9F5; border:1px solid #1b4e3c; border-bottom:3px solid #c0654a; font-family:'Plus Jakarta Sans',sans-serif; font-size:.76rem; font-weight:900; letter-spacing:.7px; text-transform:uppercase; cursor:pointer; box-shadow:0 4px 14px rgba(44,106,84,.28); transition:transform .15s,box-shadow .15s; flex-shrink:0; }
.pf-submit-btn:hover { transform:translateY(-1px); box-shadow:0 7px 20px rgba(44,106,84,.4); }
.pf-submit-btn:active { transform:none; }
.pf-submit-btn i { width:15px; height:15px; }
@media(max-width:640px){ .pf-form-footer { flex-direction:column; align-items:stretch; } .pf-submit-btn { justify-content:center; } }

/* ── Filter bar ──────────────────────────────────────── */
.pf-filter-bar { display:flex; align-items:stretch; gap:6px; flex-wrap:wrap; background:#fff; padding:6px; border:1px solid rgba(26,20,20,.08); border-left:3px solid #c0654a; box-shadow:0 3px 12px rgba(44,106,84,.05); margin-bottom:14px; }
.pf-filter-search { display:flex; align-items:center; gap:8px; height:40px; padding:0 10px; background:#FAF9F5; border:1px solid transparent; flex:1 1 200px; min-width:0; transition:background .12s,border-color .12s; }
.pf-filter-search i { width:14px; height:14px; color:#c0654a; flex-shrink:0; }
.pf-filter-search input { flex:1; height:100%; border:none; background:transparent; outline:none; font-family:'Inter',sans-serif; font-size:.84rem; color:#1a1414; min-width:0; }
.pf-filter-search input::placeholder { color:rgba(26,20,20,.3); }
.pf-filter-search:focus-within { background:#fff; border-color:rgba(44,106,84,.2); }
.pf-filter-bar select { height:40px; padding:0 26px 0 10px; flex:0 1 150px; min-width:110px; background:#FAF9F5 url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230d5944' stroke-width='2.4'><polyline points='6 9 12 15 18 9'/></svg>") no-repeat right 8px center / 10px; border:1px solid transparent; font-family:'Inter',sans-serif; font-size:.8rem; font-weight:500; color:#1a1414; appearance:none; outline:none; cursor:pointer; transition:background .12s,border-color .12s; }
.pf-filter-bar select:hover,.pf-filter-bar select:focus { background-color:#fff; border-color:rgba(44,106,84,.2); }
.pf-filter-btn { height:40px; padding:0 16px; flex-shrink:0; border:none; cursor:pointer; display:inline-flex; align-items:center; gap:6px; justify-content:center; font-family:'Plus Jakarta Sans',sans-serif; font-size:.7rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase; text-decoration:none; background:#2c6a54; color:#fff; box-shadow:0 3px 8px rgba(44,106,84,.2); transition:all .16s; }
.pf-filter-btn:hover { transform:translateY(-1px); box-shadow:0 5px 14px rgba(44,106,84,.3); }
.pf-filter-btn i { width:13px; height:13px; }
.pf-filter-btn.clear { background:#fff; color:#dc2626; border:1px solid rgba(220,38,38,.3); box-shadow:none; }
.pf-filter-btn.clear:hover { background:#dc2626; color:#fff; border-color:#dc2626; transform:none; }

/* ── History section head ────────────────────────────── */
.pf-history-head { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
.pf-history-title { display:flex; align-items:center; gap:8px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.88rem; font-weight:900; color:#1a1414; letter-spacing:-.1px; }
.pf-history-title i { width:16px; height:16px; color:#2c6a54; }
.pf-record-count { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; background:#fff; border:1px solid rgba(44,106,84,.22); font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:800; letter-spacing:.6px; text-transform:uppercase; color:#2c6a54; }
.pf-record-count i { width:10px; height:10px; }

/* ── Payment table ───────────────────────────────────── */
.pf-tbl-card { background:#fff; border:1px solid rgba(26,20,20,.08); overflow:hidden; box-shadow:0 4px 16px rgba(44,106,84,.05),0 1px 3px rgba(0,0,0,.03); }
.pf-tbl-scroll { overflow-x:auto; }
table.pf-tbl { width:100%; border-collapse:collapse; font-size:.82rem; min-width:980px; }
table.pf-tbl thead th { background:linear-gradient(180deg,#2c6a54 0%,#225747 100%); color:#FAF9F5; font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:800; letter-spacing:.9px; text-transform:uppercase; padding:11px 14px; text-align:left; border-right:1px solid rgba(255,255,255,.07); white-space:nowrap; }
table.pf-tbl thead th:last-child { border-right:none; }
table.pf-tbl tbody tr { border-bottom:1px solid rgba(26,20,20,.055); transition:background .14s; }
table.pf-tbl tbody tr:nth-child(even) { background:#f6faf8; }
table.pf-tbl tbody tr:hover { background:#eef7f2; }
table.pf-tbl tbody tr:hover td:first-child { box-shadow:inset 3px 0 0 #2c6a54; }
table.pf-tbl tbody tr:last-child { border-bottom:none; }
table.pf-tbl td { padding:12px 14px; vertical-align:middle; }

/* User cell */
.pf-user-cell { display:flex; flex-direction:column; gap:2px; text-decoration:none; color:inherit; }
.pf-user-nm   { font-family:'Plus Jakarta Sans',sans-serif; font-weight:700; font-size:.84rem; color:#2c6a54; text-decoration:underline; text-decoration-color:rgba(44,106,84,.22); text-underline-offset:3px; transition:color .12s; }
.pf-user-nm:hover { color:#c0654a; }
.pf-user-em   { font-family:'Inter',sans-serif; font-size:.7rem; color:rgba(26,20,20,.5); }
.pf-user-meta { display:flex; align-items:center; gap:5px; flex-wrap:wrap; margin-top:4px; }
.pf-user-pid  { font-family:'Inter',monospace; font-size:.62rem; color:#c0654a; background:rgba(192,101,74,.07); padding:2px 6px; border:1px solid rgba(192,101,74,.22); text-transform:uppercase; }
.pf-role-chip { font-family:'Plus Jakarta Sans',sans-serif; font-size:.56rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase; padding:2px 7px; border:1px solid; }
.pf-role-chip.client { background:rgba(44,106,84,.08);  color:#2c6a54; border-color:rgba(44,106,84,.28); }
.pf-role-chip.agency { background:rgba(192,101,74,.1);  color:#c0654a; border-color:rgba(192,101,74,.32); }
.pf-role-chip.vendor { background:rgba(255,217,158,.2); color:#7a5320; border-color:rgba(255,217,158,.5); }
.pf-cred      { font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:800; padding:2px 6px; border:1px solid; }
.pf-cred.tender { background:rgba(44,106,84,.07);  color:#2c6a54; border-color:rgba(44,106,84,.22); }
.pf-cred.bid    { background:rgba(192,101,74,.09); color:#c0654a; border-color:rgba(192,101,74,.28); }
.pf-cred.prem   { background:rgba(255,217,158,.22);color:#7a5320; border-color:rgba(255,217,158,.5); }

/* Type pill */
.pf-type-pill { display:inline-flex; align-items:center; padding:4px 9px; border:1px solid; font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:900; letter-spacing:.6px; text-transform:uppercase; white-space:nowrap; }
.pf-type-pill.tender_overage,.pf-type-pill.revision_fee    { background:rgba(44,106,84,.07);  border-color:rgba(44,106,84,.25);  color:#2c6a54; }
.pf-type-pill.bid_pack,.pf-type-pill.backout_fine          { background:rgba(192,101,74,.08); border-color:rgba(192,101,74,.28); color:#c0654a; }
.pf-type-pill.premium_monthly,.pf-type-pill.premium_annual { background:rgba(255,217,158,.2); border-color:rgba(255,217,158,.5); color:#7a5320; }
.pf-type-pill.vendor_listing  { background:rgba(192,101,74,.12); border-color:#c0654a; color:#c0654a; }
.pf-type-pill.commission      { background:rgba(44,106,84,.08);  border-color:rgba(44,106,84,.28); color:#2c6a54; }
.pf-type-pill.other           { background:rgba(26,20,20,.05);   border-color:rgba(26,20,20,.15);  color:rgba(26,20,20,.55); }

/* Amount */
.pf-amt   { font-family:'Plus Jakarta Sans',sans-serif; font-size:1rem; font-weight:900; color:#2c6a54; letter-spacing:-.3px; white-space:nowrap; }
.pf-amt-r { font-size:.72rem; opacity:.7; margin-right:1px; }

/* Method */
.pf-method { display:inline-flex; align-items:center; padding:3px 8px; border:1px solid rgba(26,20,20,.12); background:rgba(26,20,20,.03); font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:800; letter-spacing:.9px; text-transform:uppercase; color:rgba(26,20,20,.55); }

/* Date */
.pf-date { font-family:'Inter',sans-serif; font-size:.82rem; color:#1a1414; font-weight:500; white-space:nowrap; }
.pf-time { font-family:'Inter',sans-serif; font-size:.68rem; color:rgba(26,20,20,.45); margin-top:2px; }

/* Ref/note */
.pf-ref  { font-family:'Inter',monospace; font-size:.74rem; color:rgba(26,20,20,.65); }
.pf-note { font-family:'Inter',sans-serif; font-size:.68rem; color:rgba(26,20,20,.42); margin-top:3px; max-width:160px; line-height:1.35; }

/* Receipt buttons */
.pf-rec-btns { display:flex; gap:5px; }
.pf-rec-btn  { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border:1px solid; cursor:pointer; text-decoration:none; flex-shrink:0; transition:all .14s; }
.pf-rec-btn.view { background:rgba(44,106,84,.07); border-color:rgba(44,106,84,.28); color:#2c6a54; }
.pf-rec-btn.view:hover { background:#2c6a54; color:#fff; border-color:#2c6a54; }
.pf-rec-btn.dl   { background:rgba(44,106,84,.05); border-color:rgba(44,106,84,.2);  color:#2c6a54; }
.pf-rec-btn.dl:hover { background:rgba(44,106,84,.15); border-color:#2c6a54; }
.pf-rec-btn i { width:13px; height:13px; }
.pf-no-rec { font-family:'Inter',sans-serif; font-size:.68rem; color:rgba(26,20,20,.32); font-style:italic; }

/* Row actions */
.pf-row-acts { display:flex; gap:5px; }
.pf-act-btn { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border:1px solid; cursor:pointer; background:#fff; flex-shrink:0; padding:0; transition:all .14s; }
.pf-act-btn i { width:13px; height:13px; }
.pf-act-btn.view-det { background:rgba(44,106,84,.07);  border-color:rgba(44,106,84,.28);  color:#2c6a54; }
.pf-act-btn.view-det:hover { background:#2c6a54; color:#fff; border-color:#2c6a54; }
.pf-act-btn.reapply  { background:rgba(192,101,74,.07); border-color:rgba(192,101,74,.32); color:#c0654a; }
.pf-act-btn.reapply:hover  { background:#c0654a; color:#fff; border-color:#c0654a; }
.pf-act-btn.del { background:rgba(220,38,38,.06); border-color:rgba(220,38,38,.25); color:#dc2626; }
.pf-act-btn.del:hover { background:#dc2626; color:#fff; border-color:#dc2626; }

/* ── Empty state ─────────────────────────────────────── */
.pf-empty { padding:64px 24px; text-align:center; }
.pf-empty-ico { width:52px; height:52px; margin:0 auto 16px; display:flex; align-items:center; justify-content:center; background:rgba(192,101,74,.07); border:1px solid rgba(192,101,74,.22); }
.pf-empty-ico i { width:24px; height:24px; color:#c0654a; }
.pf-empty h3 { font-family:'Plus Jakarta Sans',sans-serif; font-size:1rem; font-weight:800; color:#2c6a54; margin:0 0 6px; }
.pf-empty p  { font-family:'Inter',sans-serif; font-size:.8rem; color:rgba(26,20,20,.5); margin:0 auto; max-width:460px; line-height:1.55; }

/* ── Payment Details Drawer ──────────────────────────── */
.pf-drawer-overlay { display:none; position:fixed; inset:0; background:rgba(26,20,20,.45); z-index:200; backdrop-filter:blur(2px); }
.pf-drawer-overlay.open { display:block; animation:pfFadeIn .2s ease; }
@keyframes pfFadeIn { from{opacity:0} to{opacity:1} }
.pf-drawer { position:fixed; top:0; right:0; bottom:0; width:420px; max-width:100vw; background:#FAF9F5; z-index:201; overflow-y:auto; transform:translateX(100%); transition:transform .3s cubic-bezier(.4,0,.2,1); box-shadow:-8px 0 40px rgba(26,20,20,.18); display:flex; flex-direction:column; }
.pf-drawer.open { transform:translateX(0); }
.pf-drawer-hd { padding:16px 20px 14px; background:linear-gradient(135deg,#2c6a54 0%,#1b4e3c 100%); border-bottom:3px solid #c0654a; display:flex; align-items:center; gap:12px; flex-shrink:0; }
.pf-drawer-hd-icon { width:32px; height:32px; flex-shrink:0; background:rgba(255,217,158,.14); border:1px solid rgba(255,217,158,.3); display:flex; align-items:center; justify-content:center; }
.pf-drawer-hd-icon i { width:15px; height:15px; color:#FFD79E; }
.pf-drawer-title { font-family:'Plus Jakarta Sans',sans-serif; font-size:.84rem; font-weight:900; color:#FAF9F5; letter-spacing:.7px; text-transform:uppercase; }
.pf-drawer-sub { font-family:'Inter',sans-serif; font-size:.68rem; color:rgba(250,249,245,.52); margin-top:2px; }
.pf-drawer-close { margin-left:auto; width:28px; height:28px; flex-shrink:0; background:rgba(250,249,245,.1); border:1px solid rgba(250,249,245,.2); cursor:pointer; display:flex; align-items:center; justify-content:center; color:#FAF9F5; transition:background .14s; }
.pf-drawer-close:hover { background:rgba(192,101,74,.4); }
.pf-drawer-close i { width:14px; height:14px; }
.pf-drawer-body { padding:20px; flex:1; display:flex; flex-direction:column; gap:18px; }
.pf-drsec-title { font-family:'Plus Jakarta Sans',sans-serif; font-size:.62rem; font-weight:800; letter-spacing:1.1px; text-transform:uppercase; color:rgba(26,20,20,.45); display:flex; align-items:center; gap:6px; margin-bottom:8px; }
.pf-drsec-title i { width:12px; height:12px; color:#c0654a; flex-shrink:0; }
.pf-drsec-title::after { content:''; flex:1; height:1px; background:rgba(26,20,20,.08); }
.pf-dr-row { display:flex; align-items:flex-start; gap:10px; padding:9px 0; border-bottom:1px solid rgba(26,20,20,.06); }
.pf-dr-row:last-child { border-bottom:none; }
.pf-dr-ico { width:28px; height:28px; flex-shrink:0; background:rgba(44,106,84,.07); border:1px solid rgba(44,106,84,.12); display:flex; align-items:center; justify-content:center; }
.pf-dr-ico i { width:12px; height:12px; color:#2c6a54; }
.pf-dr-body { flex:1; min-width:0; }
.pf-dr-lbl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:700; letter-spacing:.7px; text-transform:uppercase; color:rgba(26,20,20,.4); margin-bottom:2px; }
.pf-dr-val { font-family:'Inter',sans-serif; font-size:.84rem; font-weight:500; color:#1a1414; word-break:break-word; }
.pf-dr-amt { font-family:'Plus Jakarta Sans',sans-serif; font-size:1.4rem; font-weight:900; color:#2c6a54; }
.pf-dr-receipt-img { width:100%; max-height:220px; object-fit:contain; border:1px solid rgba(26,20,20,.1); background:#fff; }
.pf-dr-rec-acts { display:flex; gap:8px; margin-top:10px; }
.pf-dr-act { display:inline-flex; align-items:center; gap:6px; padding:9px 16px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.7rem; font-weight:800; letter-spacing:.6px; text-transform:uppercase; text-decoration:none; border:1px solid; flex:1; justify-content:center; transition:all .14s; }
.pf-dr-act.view { background:rgba(44,106,84,.08); border-color:rgba(44,106,84,.28); color:#2c6a54; }
.pf-dr-act.view:hover { background:#2c6a54; color:#fff; border-color:#2c6a54; }
.pf-dr-act.dl { background:rgba(192,101,74,.08); border-color:rgba(192,101,74,.28); color:#c0654a; }
.pf-dr-act.dl:hover { background:#c0654a; color:#fff; border-color:#c0654a; }
.pf-dr-act i { width:13px; height:13px; }
.pf-dr-pdf { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:8px; height:110px; background:rgba(192,101,74,.05); border:1px solid rgba(192,101,74,.2); color:#c0654a; }
.pf-dr-pdf i { width:26px; height:26px; }
.pf-dr-pdf span { font-family:'Plus Jakarta Sans',sans-serif; font-size:.72rem; font-weight:700; }
.pf-no-rec-note { text-align:center; padding:20px; color:rgba(26,20,20,.38); font-family:'Inter',sans-serif; font-size:.78rem; font-style:italic; }

/* ── Analytics section ───────────────────────────────── */
.pf-analytics { background:#fff; border:1px solid rgba(44,106,84,.1); border-left:3px solid #2c6a54; margin-bottom:18px; overflow:hidden; box-shadow:0 3px 10px rgba(44,106,84,.05); }
.pf-analytics-hd { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 18px; background:linear-gradient(180deg,rgba(44,106,84,.04) 0%,transparent 100%); border-bottom:1px solid rgba(44,106,84,.08); }
.pf-analytics-title { display:flex; align-items:center; gap:6px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.68rem; font-weight:900; color:#2c6a54; letter-spacing:.9px; text-transform:uppercase; }
.pf-analytics-title i { width:13px; height:13px; }
.pf-analytics-total { font-family:'Plus Jakarta Sans',sans-serif; font-size:.68rem; font-weight:800; color:rgba(26,20,20,.45); }
.pf-analytics-grid { display:grid; grid-template-columns:repeat(5,1fr); }
@media(max-width:1050px){ .pf-analytics-grid { grid-template-columns:repeat(3,1fr); } }
@media(max-width:600px){ .pf-analytics-grid { grid-template-columns:repeat(2,1fr); } }
.pf-analytic-card { padding:13px 15px; border-right:1px solid rgba(26,20,20,.06); border-bottom:1px solid rgba(26,20,20,.04); transition:background .14s; }
.pf-analytic-card:hover { background:rgba(44,106,84,.025); }
.pf-analytic-ico { width:24px; height:24px; display:flex; align-items:center; justify-content:center; background:rgba(44,106,84,.07); border:1px solid rgba(44,106,84,.12); margin-bottom:8px; }
.pf-analytic-ico i { width:12px; height:12px; color:#2c6a54; }
.pf-analytic-card.pf-analytic-coral .pf-analytic-ico { background:rgba(192,101,74,.07); border-color:rgba(192,101,74,.18); }
.pf-analytic-card.pf-analytic-coral .pf-analytic-ico i { color:#c0654a; }
.pf-analytic-card.pf-analytic-gold .pf-analytic-ico  { background:rgba(212,150,10,.07); border-color:rgba(212,150,10,.18); }
.pf-analytic-card.pf-analytic-gold .pf-analytic-ico i { color:#d4960a; }
.pf-analytic-val { font-family:'Plus Jakarta Sans',sans-serif; font-size:1rem; font-weight:900; color:#2c6a54; letter-spacing:-.3px; }
.pf-analytic-card.pf-analytic-coral .pf-analytic-val { color:#c0654a; }
.pf-analytic-card.pf-analytic-gold  .pf-analytic-val { color:#d4960a; }
.pf-analytic-lbl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.56rem; font-weight:700; letter-spacing:.7px; text-transform:uppercase; color:rgba(26,20,20,.4); margin-top:3px; margin-bottom:7px; }
.pf-analytic-bar-wrap { height:3px; background:rgba(26,20,20,.06); margin-bottom:4px; }
.pf-analytic-bar { height:3px; background:#2c6a54; min-width:2px; }
.pf-analytic-card.pf-analytic-coral .pf-analytic-bar { background:#c0654a; }
.pf-analytic-card.pf-analytic-gold  .pf-analytic-bar { background:#d4960a; }
.pf-analytic-pct { font-family:'Inter',monospace; font-size:.66rem; font-weight:700; color:rgba(26,20,20,.4); }

/* ── Timeline ────────────────────────────────────────── */
.pf-timeline-card { background:#fff; border:1px solid rgba(44,106,84,.1); border-left:3px solid #2c6a54; margin-bottom:22px; box-shadow:0 3px 10px rgba(44,106,84,.05); overflow:hidden; }
.pf-timeline-hd { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 18px; background:linear-gradient(180deg,rgba(44,106,84,.04) 0%,transparent 100%); border-bottom:1px solid rgba(44,106,84,.08); }
.pf-timeline-title { display:flex; align-items:center; gap:6px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.68rem; font-weight:900; color:#2c6a54; letter-spacing:.9px; text-transform:uppercase; }
.pf-timeline-title i { width:13px; height:13px; }
.pf-timeline-sub { font-family:'Inter',sans-serif; font-size:.68rem; color:rgba(26,20,20,.38); }
.pf-timeline { padding:4px 14px 10px; }
.pf-tl-item { display:flex; gap:0; cursor:pointer; }
.pf-tl-item:hover .pf-tl-body { background:rgba(44,106,84,.025); }
.pf-tl-left { display:flex; flex-direction:column; align-items:center; width:26px; flex-shrink:0; padding-top:13px; }
.pf-tl-dot { width:10px; height:10px; border-radius:50%; flex-shrink:0; border:2px solid #2c6a54; background:#fff; box-shadow:0 0 0 3px rgba(44,106,84,.1); }
.pf-tl-dot.coral { border-color:#c0654a; box-shadow:0 0 0 3px rgba(192,101,74,.12); }
.pf-tl-dot.gold  { border-color:#d4960a; box-shadow:0 0 0 3px rgba(212,150,10,.12); }
.pf-tl-line { flex:1; width:1.5px; background:rgba(44,106,84,.1); margin:3px 0; min-height:14px; }
.pf-tl-body { flex:1; min-width:0; padding:8px 10px; transition:background .12s; }
.pf-tl-row1 { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:3px; }
.pf-tl-name { font-family:'Plus Jakarta Sans',sans-serif; font-size:.82rem; font-weight:800; color:#1a1414; }
.pf-tl-amt  { font-family:'Plus Jakarta Sans',sans-serif; font-size:.88rem; font-weight:900; color:#2c6a54; flex-shrink:0; }
.pf-tl-row2 { display:flex; align-items:center; gap:5px; flex-wrap:wrap; margin-bottom:3px; }
.pf-tl-method { font-family:'Plus Jakarta Sans',sans-serif; font-size:.54rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase; padding:2px 6px; border:1px solid rgba(26,20,20,.12); background:rgba(26,20,20,.03); color:rgba(26,20,20,.45); }
.pf-tl-rec { display:flex; align-items:center; }
.pf-tl-rec i { width:10px; height:10px; color:#2c6a54; }
.pf-tl-date { font-family:'Inter',sans-serif; font-size:.65rem; color:rgba(26,20,20,.36); }
.pf-type-pill.small { font-size:.52rem !important; padding:2px 5px !important; }

/* ── Enhanced filter row 2 ───────────────────────────── */
.pf-filter-wrap { margin-bottom:14px; }
.pf-filter-bar { margin-bottom:0; }
.pf-filter-bar2 { display:flex; align-items:flex-end; gap:6px; flex-wrap:wrap; background:#FAF9F5; padding:7px 8px; border:1px solid rgba(26,20,20,.08); border-top:none; border-left:3px solid rgba(192,101,74,.3); }
.pf-flt2-group { display:flex; flex-direction:column; gap:3px; flex-shrink:0; }
.pf-flt2-group label { font-family:'Plus Jakarta Sans',sans-serif; font-size:.54rem; font-weight:800; letter-spacing:.7px; text-transform:uppercase; color:rgba(26,20,20,.4); padding:0 1px; }
.pf-flt2-group input[type="date"],.pf-flt2-group input[type="number"] { height:34px; padding:0 9px; background:#fff; border:1px solid rgba(26,20,20,.1); font-family:'Inter',sans-serif; font-size:.8rem; color:#1a1414; outline:none; transition:border-color .12s; }
.pf-flt2-group input[type="date"] { width:136px; }
.pf-flt2-group input[type="number"] { width:82px; }
.pf-flt2-group input:focus { border-color:#c0654a; }
.pf-filter-bar2 select { height:34px; padding:0 22px 0 9px; background:#fff url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230d5944' stroke-width='2.4'><polyline points='6 9 12 15 18 9'/></svg>") no-repeat right 6px center / 9px; border:1px solid rgba(26,20,20,.1); font-family:'Inter',sans-serif; font-size:.8rem; font-weight:500; color:#1a1414; appearance:none; outline:none; }
.pf-filter-bar2 select:focus { border-color:#c0654a; }
.pf-filter-btn.export { background:rgba(44,106,84,.1); color:#2c6a54; border:1px solid rgba(44,106,84,.25); box-shadow:none; }
.pf-filter-btn.export:hover { background:#2c6a54; color:#fff; }

/* ── Checkbox column ──────────────────────────────────── */
.pf-check-col { width:38px !important; text-align:center !important; padding:0 6px !important; }
.pf-check-col input[type="checkbox"] { width:14px; height:14px; cursor:pointer; accent-color:#2c6a54; }

/* ── Receipt thumbnail ───────────────────────────────── */
.pf-thumb-col { width:52px !important; padding:7px 8px !important; }
.pf-receipt-thumb { width:36px; height:36px; object-fit:cover; border:1px solid rgba(44,106,84,.2); display:block; transition:transform .15s,box-shadow .15s; }
.pf-receipt-thumb:hover { transform:scale(1.1); box-shadow:0 4px 14px rgba(0,0,0,.2); }
.pf-receipt-thumb-link { display:block; line-height:0; }
.pf-receipt-pdf-icon { width:36px; height:36px; display:flex; align-items:center; justify-content:center; background:rgba(192,101,74,.07); border:1px solid rgba(192,101,74,.22); }
.pf-receipt-pdf-icon i { width:16px; height:16px; color:#c0654a; }

/* ── Bulk actions bar ────────────────────────────────── */
.pf-bulk-bar { display:none; position:fixed; bottom:28px; left:50%; transform:translateX(-50%); z-index:190; background:linear-gradient(135deg,#1b4e3c 0%,#2c6a54 100%); border:1px solid #1b4e3c; border-bottom:3px solid #c0654a; padding:11px 20px; box-shadow:0 16px 48px rgba(26,20,20,.35); align-items:center; gap:14px; min-width:420px; max-width:92vw; }
.pf-bulk-bar.visible { display:flex; animation:pfBulkIn .2s cubic-bezier(.4,0,.2,1); }
@keyframes pfBulkIn { from{opacity:0;transform:translateX(-50%) translateY(10px)} to{opacity:1;transform:translateX(-50%) translateY(0)} }
.pf-bulk-count { font-family:'Plus Jakarta Sans',sans-serif; font-size:.76rem; font-weight:900; color:#FFD79E; letter-spacing:.5px; flex-shrink:0; white-space:nowrap; }
.pf-bulk-acts { display:flex; gap:5px; flex-wrap:wrap; }
.pf-bulk-btn { display:inline-flex; align-items:center; gap:5px; padding:6px 11px; background:rgba(250,249,245,.1); border:1px solid rgba(250,249,245,.22); color:#FAF9F5; font-family:'Plus Jakarta Sans',sans-serif; font-size:.62rem; font-weight:800; letter-spacing:.6px; text-transform:uppercase; cursor:pointer; transition:all .13s; }
.pf-bulk-btn:hover { background:rgba(250,249,245,.22); border-color:rgba(250,249,245,.5); }
.pf-bulk-btn.danger { background:rgba(220,38,38,.18); border-color:rgba(220,38,38,.45); }
.pf-bulk-btn.danger:hover { background:#dc2626; border-color:#dc2626; }
.pf-bulk-btn i { width:12px; height:12px; }
@media(max-width:560px){ .pf-bulk-bar { min-width:92vw; } }

/* ── Responsive ──────────────────────────────────────── */
@media(max-width:768px){
  .pf-form-hd { padding:14px 16px; }
  .pf-form-body { padding:14px 14px 16px; }
  .pf-filter-search { flex-basis:100%; }
  .pf-drawer { width:100vw; }
}
@media(max-width:460px){
  .pf-history-head { flex-direction:column; align-items:flex-start; }
}

/* ═══════════════════════════════════════════════════════
   Company Activity — Slide-Over Drawer
   ═══════════════════════════════════════════════════════ */

/* Form card: standalone full-width when drawer is closed */
.pf-form-card { max-width:860px; }

/* Dark overlay */
.ca-so-overlay {
  display:none; position:fixed; inset:0; z-index:400;
  background:rgba(10,8,8,.46);
  backdrop-filter:blur(3px); -webkit-backdrop-filter:blur(3px);
  cursor:pointer;
}
.ca-so-overlay.open { display:block; animation:casoFadeIn .26s cubic-bezier(.4,0,.2,1); }
@keyframes casoFadeIn { from{opacity:0} to{opacity:1} }

/* Slide-over drawer */
.ca-so-drawer {
  position:fixed; top:0; right:0; bottom:0; z-index:401;
  width:460px; max-width:96vw;
  background:#FAF9F5;
  display:flex; flex-direction:column;
  transform:translateX(110%);
  transition:transform .32s cubic-bezier(.4,0,.2,1);
  box-shadow:-20px 0 80px rgba(10,8,8,.22),-4px 0 16px rgba(10,8,8,.1);
  border-left:3px solid #c0654a;
}
.ca-so-drawer.open { transform:translateX(0); }
@media(max-width:600px){ .ca-so-drawer { width:100vw; border-left:none; border-top:3px solid #c0654a; } }

/* Sticky header */
.ca-so-hd {
  padding:16px 20px 14px; flex-shrink:0;
  background:linear-gradient(135deg,#1b4e3c 0%,#2c6a54 100%);
  border-bottom:3px solid #c0654a;
  display:flex; align-items:center; gap:12px;
  position:sticky; top:0; z-index:2;
}
.ca-so-hd-ico { width:36px; height:36px; flex-shrink:0; background:rgba(255,217,158,.14); border:1px solid rgba(255,217,158,.28); display:flex; align-items:center; justify-content:center; }
.ca-so-hd-ico i { width:16px; height:16px; color:#FFD79E; }
.ca-so-hd-text { flex:1; min-width:0; }
.ca-so-hd-title { font-family:'Plus Jakarta Sans',sans-serif; font-size:.82rem; font-weight:900; color:#FAF9F5; letter-spacing:.8px; text-transform:uppercase; line-height:1; margin-bottom:3px; }
.ca-so-hd-sub { font-family:'Inter',sans-serif; font-size:.67rem; color:rgba(250,249,245,.52); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:260px; }
.ca-so-hd-right { display:flex; align-items:center; gap:10px; flex-shrink:0; }
.ca-so-close {
  width:30px; height:30px; flex-shrink:0;
  background:rgba(250,249,245,.1); border:1px solid rgba(250,249,245,.18);
  cursor:pointer; display:flex; align-items:center; justify-content:center;
  color:#FAF9F5; transition:background .14s,border-color .14s;
}
.ca-so-close:hover { background:rgba(192,101,74,.45); border-color:rgba(192,101,74,.7); }
.ca-so-close i { width:14px; height:14px; }

/* Scrollable body */
.ca-so-body {
  flex:1; overflow-y:auto; display:flex; flex-direction:column;
  scrollbar-width:thin; scrollbar-color:rgba(44,106,84,.2) transparent;
}
.ca-so-body::-webkit-scrollbar { width:4px; }
.ca-so-body::-webkit-scrollbar-track { background:transparent; }
.ca-so-body::-webkit-scrollbar-thumb { background:rgba(44,106,84,.22); border-radius:2px; }

/* Live dot */
.pf-ca-live-dot { width:9px; height:9px; border-radius:50%; background:rgba(250,249,245,.18); flex-shrink:0; transition:background .3s,box-shadow .3s; }
.pf-ca-live-dot.active { background:#4ade80; box-shadow:0 0 0 3px rgba(74,222,128,.25); animation:caLivePulse 2s ease-in-out infinite; }
@keyframes caLivePulse { 0%,100%{box-shadow:0 0 0 3px rgba(74,222,128,.22)} 50%{box-shadow:0 0 0 6px rgba(74,222,128,.08)} }

/* Company summary section */
.pf-ca-summary { padding:13px 15px 14px; border-bottom:1px solid rgba(44,106,84,.09); background:rgba(44,106,84,.018); flex-shrink:0; }
.pf-ca-co-hdr { display:flex; align-items:center; gap:10px; margin-bottom:11px; }
.pf-ca-co-avatar { width:38px; height:38px; flex-shrink:0; background:linear-gradient(135deg,#2c6a54,#1b4e3c); display:flex; align-items:center; justify-content:center; font-family:'Plus Jakarta Sans',sans-serif; font-size:.96rem; font-weight:900; color:#FAF9F5; }
.pf-ca-co-info { flex:1; min-width:0; }
.pf-ca-co-name  { font-family:'Plus Jakarta Sans',sans-serif; font-size:.9rem; font-weight:800; color:#1a1414; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:1px; }
.pf-ca-co-email { font-family:'Inter',sans-serif; font-size:.7rem; color:rgba(26,20,20,.5); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pf-ca-co-chip  { flex-shrink:0; }
.pf-ca-stats { display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:10px; }
.pf-ca-stat { background:#fff; border:1px solid rgba(26,20,20,.08); padding:9px 11px; position:relative; overflow:hidden; transition:box-shadow .14s; }
.pf-ca-stat::before { content:''; position:absolute; top:0; left:0; right:0; height:2.5px; background:#2c6a54; }
.pf-ca-stat.coral::before { background:#c0654a; }
.pf-ca-stat.gold::before  { background:#d4960a; }
.pf-ca-stat.muted::before { background:rgba(26,20,20,.14); }
.pf-ca-stat-val { font-family:'Plus Jakarta Sans',sans-serif; font-size:1rem; font-weight:900; color:#2c6a54; line-height:1; margin-bottom:4px; }
.pf-ca-stat.coral .pf-ca-stat-val { color:#c0654a; }
.pf-ca-stat.gold  .pf-ca-stat-val { color:#d4960a; }
.pf-ca-stat.muted .pf-ca-stat-val { color:rgba(26,20,20,.55); }
.pf-ca-stat-lbl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.54rem; font-weight:700; letter-spacing:.7px; text-transform:uppercase; color:rgba(26,20,20,.4); }
.pf-ca-plan-row { display:flex; align-items:center; gap:6px; padding-top:9px; border-top:1px solid rgba(26,20,20,.06); }
.pf-ca-plan-label { font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:700; letter-spacing:.6px; text-transform:uppercase; color:rgba(26,20,20,.4); flex-shrink:0; }
.pf-ca-plan-badge { display:inline-flex; align-items:center; gap:4px; padding:3px 9px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:800; letter-spacing:.7px; text-transform:uppercase; border:1px solid; }
.pf-ca-plan-badge.free    { background:rgba(26,20,20,.04);  border-color:rgba(26,20,20,.14);  color:rgba(26,20,20,.5); }
.pf-ca-plan-badge.premium { background:rgba(212,150,10,.1); border-color:rgba(212,150,10,.35);color:#7a5320; }
.pf-ca-plan-badge i { width:9px; height:9px; }
.pf-ca-prem-exp { font-family:'Inter',sans-serif; font-size:.64rem; color:rgba(26,20,20,.4); }

/* Timeline wrapper */
.pf-ca-tl-wrap { flex:1; display:flex; flex-direction:column; min-height:0; }
.pf-ca-tl-hd { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:9px 15px 7px; border-bottom:1px solid rgba(44,106,84,.07); background:linear-gradient(180deg,rgba(44,106,84,.03) 0%,transparent 100%); flex-shrink:0; }
.pf-ca-tl-hdleft { display:flex; align-items:center; gap:6px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.62rem; font-weight:900; color:#2c6a54; letter-spacing:.9px; text-transform:uppercase; }
.pf-ca-tl-hdleft i { width:11px; height:11px; }
.pf-ca-tl-count { font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:800; padding:2px 8px; background:#fff; border:1px solid rgba(44,106,84,.2); color:#2c6a54; letter-spacing:.5px; text-transform:uppercase; }

/* Timeline items */
.pf-ca-tl { padding:6px 10px 12px; }
.pf-ca-tl-item { display:flex; gap:0; }
.pf-ca-tl-item:hover .pf-ca-tl-body { background:rgba(44,106,84,.02); }
.pf-ca-tl-spine { display:flex; flex-direction:column; align-items:center; width:34px; flex-shrink:0; padding-top:8px; }
.pf-ca-tl-ico { width:28px; height:28px; border-radius:50%; flex-shrink:0; display:flex; align-items:center; justify-content:center; border:2px solid; }
.pf-ca-tl-ico.green { background:rgba(44,106,84,.08);  border-color:rgba(44,106,84,.28); }
.pf-ca-tl-ico.coral { background:rgba(192,101,74,.08); border-color:rgba(192,101,74,.32); }
.pf-ca-tl-ico.gold  { background:rgba(212,150,10,.08); border-color:rgba(212,150,10,.35); }
.pf-ca-tl-ico.red   { background:rgba(220,38,38,.07);  border-color:rgba(220,38,38,.28); }
.pf-ca-tl-ico i { width:12px; height:12px; }
.pf-ca-tl-ico.green i { color:#2c6a54; }
.pf-ca-tl-ico.coral i { color:#c0654a; }
.pf-ca-tl-ico.gold  i { color:#d4960a; }
.pf-ca-tl-ico.red   i { color:#dc2626; }
.pf-ca-tl-vline { flex:1; width:1.5px; background:rgba(44,106,84,.1); margin:3px 0; min-height:10px; }
.pf-ca-tl-body { flex:1; min-width:0; padding:5px 8px 10px; transition:background .12s; }
.pf-ca-tl-r1 { display:flex; align-items:flex-start; justify-content:space-between; gap:6px; margin-bottom:4px; }
.pf-ca-tl-ttl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.8rem; font-weight:800; color:#1a1414; line-height:1.2; }
.pf-ca-tl-amt { font-family:'Plus Jakarta Sans',sans-serif; font-size:.88rem; font-weight:900; color:#2c6a54; flex-shrink:0; }
.pf-ca-tl-r2 { display:flex; align-items:center; gap:4px; flex-wrap:wrap; margin-bottom:4px; }
.pf-ca-tl-chip { display:inline-flex; align-items:center; gap:3px; padding:2px 6px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.52rem; font-weight:800; letter-spacing:.7px; text-transform:uppercase; border:1px solid; cursor:default; }
.pf-ca-tl-chip.ok  { background:rgba(44,106,84,.07);  border-color:rgba(44,106,84,.22);  color:#2c6a54; }
.pf-ca-tl-chip.met { background:rgba(26,20,20,.04);   border-color:rgba(26,20,20,.12);   color:rgba(26,20,20,.52); }
.pf-ca-tl-chip.rec { background:rgba(192,101,74,.07); border-color:rgba(192,101,74,.22); color:#c0654a; cursor:pointer; text-decoration:none; transition:background .12s; }
.pf-ca-tl-chip.rec:hover { background:rgba(192,101,74,.15); }
.pf-ca-tl-chip i { width:9px; height:9px; }
.pf-ca-tl-view { display:inline-flex; align-items:center; gap:3px; padding:2px 7px; background:rgba(44,106,84,.06); border:1px solid rgba(44,106,84,.2); font-family:'Plus Jakarta Sans',sans-serif; font-size:.52rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase; color:#2c6a54; cursor:pointer; transition:all .12s; }
.pf-ca-tl-view:hover { background:#2c6a54; color:#fff; border-color:#2c6a54; }
.pf-ca-tl-view i { width:9px; height:9px; }
.pf-ca-tl-r3 { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.pf-ca-tl-date  { font-family:'Inter',sans-serif; font-size:.63rem; color:rgba(26,20,20,.36); }
.pf-ca-tl-admin { font-family:'Inter',sans-serif; font-size:.6rem; color:rgba(26,20,20,.32); font-style:italic; }
.pf-ca-tl-ref   { font-family:'Inter',monospace; font-size:.62rem; color:rgba(26,20,20,.42); }

/* Loading spinner */
.pf-ca-loading { display:flex; align-items:center; justify-content:center; gap:10px; padding:44px 24px; color:rgba(26,20,20,.44); font-family:'Inter',sans-serif; font-size:.8rem; }
.pf-ca-spinner { width:18px; height:18px; border:2px solid rgba(44,106,84,.18); border-top-color:#2c6a54; border-radius:50%; animation:caSpinAnim .7s linear infinite; flex-shrink:0; }
@keyframes caSpinAnim { to { transform:rotate(360deg) } }

/* No data */
.pf-ca-nodata { padding:36px 24px; text-align:center; }
.pf-ca-nodata-ico { width:44px; height:44px; background:rgba(26,20,20,.05); border:1px solid rgba(26,20,20,.1); display:flex; align-items:center; justify-content:center; margin:0 auto 12px; }
.pf-ca-nodata-ico i { width:20px; height:20px; color:rgba(26,20,20,.32); }
.pf-ca-nodata h4 { font-family:'Plus Jakarta Sans',sans-serif; font-size:.84rem; font-weight:700; color:rgba(26,20,20,.5); margin:0 0 5px; }
.pf-ca-nodata p  { font-family:'Inter',sans-serif; font-size:.74rem; color:rgba(26,20,20,.36); margin:0; }

/* ── Proof of Payment: two-card upload + camera layout ── */
.pf-proof-cards { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
@media(max-width:600px){ .pf-proof-cards { grid-template-columns:1fr; } }

.pf-proof-card { background:#FAF9F5; border:1px solid rgba(44,106,84,.13); padding:13px; display:flex; flex-direction:column; gap:10px; transition:border-color .15s,box-shadow .15s; }
.pf-proof-card:hover { border-color:rgba(44,106,84,.26); box-shadow:0 4px 14px rgba(44,106,84,.07); }

.pf-proof-card-hd { display:flex; align-items:flex-start; gap:9px; }
.pf-proof-card-ico { width:32px; height:32px; flex-shrink:0; display:flex; align-items:center; justify-content:center; }
.pf-proof-card-ico.upload { background:rgba(44,106,84,.08); border:1px solid rgba(44,106,84,.18); }
.pf-proof-card-ico.camera { background:rgba(192,101,74,.08); border:1px solid rgba(192,101,74,.2); }
.pf-proof-card-ico.upload i { width:14px; height:14px; color:#2c6a54; }
.pf-proof-card-ico.camera i { width:14px; height:14px; color:#c0654a; }
.pf-proof-card-info { flex:1; min-width:0; }
.pf-proof-card-title { font-family:'Plus Jakarta Sans',sans-serif; font-size:.76rem; font-weight:800; color:#1a1414; margin-bottom:2px; }
.pf-proof-card-desc  { font-family:'Inter',sans-serif; font-size:.68rem; color:rgba(26,20,20,.48); line-height:1.4; }

.pf-proof-dz { border:2px dashed rgba(44,106,84,.26); background:rgba(44,106,84,.02); padding:10px 12px; position:relative; overflow:hidden; cursor:pointer; transition:border-color .15s,background .15s; }
.pf-proof-dz:hover,.pf-proof-dz.dragover { border-color:#c0654a; background:rgba(192,101,74,.035); }
.pf-proof-dz.has-file { border-style:solid; border-color:#2c6a54; }
/* file inputs are outside the dz — hidden, triggered via JS .click() */
#payReceiptFile, #payLivePhotoFile { position:absolute; width:1px; height:1px; opacity:0; pointer-events:none; overflow:hidden; }
.pf-proof-dz-body { display:flex; align-items:center; justify-content:center; gap:7px; flex-wrap:wrap; position:relative; z-index:1; }
.pf-proof-dz-hint { font-family:'Inter',sans-serif; font-size:.72rem; color:rgba(26,20,20,.45); }
.pf-proof-browse-btn { display:inline-flex; align-items:center; gap:5px; padding:5px 11px; background:#2c6a54; border:none; color:#FAF9F5; font-family:'Plus Jakarta Sans',sans-serif; font-size:.65rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase; cursor:pointer; transition:background .14s; position:relative; z-index:3; }
.pf-proof-browse-btn:hover { background:#1b4e3c; }
.pf-proof-browse-btn i { width:11px; height:11px; }
.pf-proof-fmts { font-family:'Inter',sans-serif; font-size:.6rem; color:rgba(26,20,20,.36); margin-top:5px; text-align:center; }

.pf-proof-cam-idle { display:flex; flex-direction:column; align-items:center; gap:7px; padding:10px 12px; background:rgba(192,101,74,.025); border:1px dashed rgba(192,101,74,.26); }
.pf-proof-cam-btn { display:inline-flex; align-items:center; gap:6px; padding:7px 15px; background:#c0654a; border:none; color:#FAF9F5; font-family:'Plus Jakarta Sans',sans-serif; font-size:.68rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase; cursor:pointer; transition:background .14s; }
.pf-proof-cam-btn:hover { background:#a0543e; }
.pf-proof-cam-btn i { width:13px; height:13px; }

.pf-cam-ui { display:flex; flex-direction:column; gap:5px; }
.pf-cam-video-wrap { background:#000; overflow:hidden; line-height:0; }
.pf-cam-video-wrap video { width:100%; max-height:150px; object-fit:cover; display:block; }
.pf-cam-controls { display:flex; align-items:center; justify-content:center; gap:8px; padding:3px 0; }
.pf-cam-ctrl { border:none; cursor:pointer; display:flex; align-items:center; justify-content:center; transition:all .14s; }
.pf-cam-ctrl i { pointer-events:none; }
.pf-cam-ctrl.flip   { width:32px; height:32px; background:rgba(26,20,20,.08); border-radius:50%; color:rgba(26,20,20,.65); }
.pf-cam-ctrl.flip i { width:14px; height:14px; }
.pf-cam-ctrl.cancel { width:32px; height:32px; background:rgba(220,38,38,.1); border-radius:50%; color:#dc2626; }
.pf-cam-ctrl.cancel i { width:14px; height:14px; }
.pf-cam-ctrl.capture { width:42px; height:42px; background:#c0654a; border-radius:50%; color:#fff; border:3px solid rgba(192,101,74,.3); }
.pf-cam-ctrl.capture i { width:18px; height:18px; }
.pf-cam-ctrl.flip:hover   { background:rgba(26,20,20,.18); }
.pf-cam-ctrl.cancel:hover { background:#dc2626; color:#fff; }
.pf-cam-ctrl.capture:hover { background:#a0543e; }

.pf-cam-review { display:flex; flex-direction:column; gap:6px; }
#camCanvas { width:100%; max-height:150px; object-fit:cover; display:block; border:1px solid rgba(44,106,84,.18); }
.pf-cam-review-btns { display:flex; gap:6px; }
.pf-cam-rev-btn { flex:1; display:inline-flex; align-items:center; justify-content:center; gap:5px; padding:7px 10px; border:none; cursor:pointer; font-family:'Plus Jakarta Sans',sans-serif; font-size:.66rem; font-weight:800; letter-spacing:.4px; text-transform:uppercase; transition:all .13s; }
.pf-cam-rev-btn i { width:11px; height:11px; }
.pf-cam-rev-btn.retake { background:rgba(26,20,20,.07); color:rgba(26,20,20,.65); border:1px solid rgba(26,20,20,.14); }
.pf-cam-rev-btn.retake:hover { background:rgba(26,20,20,.14); }
.pf-cam-rev-btn.use { background:#2c6a54; color:#FAF9F5; }
.pf-cam-rev-btn.use:hover { background:#1b4e3c; }

.pf-cam-err { display:flex; flex-direction:column; align-items:center; gap:7px; padding:13px 12px; text-align:center; background:rgba(220,38,38,.04); border:1px solid rgba(220,38,38,.14); }
.pf-cam-err > i { width:22px; height:22px; color:#dc2626; opacity:.6; display:block; }
.pf-cam-err p { font-family:'Inter',sans-serif; font-size:.72rem; color:#991b1b; margin:0; line-height:1.44; }

.pf-proof-preview { background:rgba(44,106,84,.04); border:1.5px solid rgba(44,106,84,.2); padding:11px 13px; display:flex; align-items:center; gap:11px; flex-wrap:wrap; }
.pf-proof-prev-thumb { width:48px; height:48px; flex-shrink:0; border:1.5px solid rgba(44,106,84,.22); overflow:hidden; }
.pf-proof-prev-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
.pf-proof-prev-thumb-pdf { width:48px; height:48px; flex-shrink:0; background:rgba(192,101,74,.08); border:1px solid rgba(192,101,74,.2); display:flex; align-items:center; justify-content:center; }
.pf-proof-prev-thumb-pdf i { width:20px; height:20px; color:#c0654a; }
.pf-proof-prev-body { flex:1; min-width:0; }
.pf-proof-prev-name { font-family:'Plus Jakarta Sans',sans-serif; font-size:.78rem; font-weight:700; color:#1a1414; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:1px; }
.pf-proof-prev-size { font-family:'Inter',sans-serif; font-size:.68rem; color:rgba(26,20,20,.5); }
.pf-proof-prev-badge { display:inline-flex; align-items:center; gap:4px; padding:2px 7px; background:rgba(44,106,84,.1); border:1px solid rgba(44,106,84,.22); font-family:'Plus Jakarta Sans',sans-serif; font-size:.56rem; font-weight:800; letter-spacing:.6px; text-transform:uppercase; color:#2c6a54; margin-top:3px; }
.pf-proof-prev-badge i { width:9px; height:9px; }
.pf-proof-prev-acts { display:flex; gap:5px; flex-shrink:0; flex-wrap:wrap; }
.pf-proof-prev-btn { display:inline-flex; align-items:center; gap:4px; padding:5px 9px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.6rem; font-weight:800; letter-spacing:.4px; text-transform:uppercase; cursor:pointer; border:1px solid; background:#fff; transition:all .13s; }
.pf-proof-prev-btn i { width:10px; height:10px; }
.pf-proof-prev-btn.replace { border-color:rgba(44,106,84,.22); color:#2c6a54; }
.pf-proof-prev-btn.replace:hover { background:#2c6a54; color:#fff; border-color:#2c6a54; }
.pf-proof-prev-btn.remove  { border-color:rgba(220,38,38,.22); color:#dc2626; }
.pf-proof-prev-btn.remove:hover { background:#dc2626; color:#fff; border-color:#dc2626; }

/* ── Per-card status strip ── */
.pf-proof-status { display:flex; align-items:center; gap:6px; padding:5px 8px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.62rem; font-weight:800; letter-spacing:.7px; text-transform:uppercase; border:1px solid; }
.pf-proof-status i { width:11px; height:11px; flex-shrink:0; }
.pf-proof-status.pending { background:rgba(26,20,20,.04); border-color:rgba(26,20,20,.12); color:rgba(26,20,20,.45); }
.pf-proof-status.complete { background:rgba(44,106,84,.07); border-color:rgba(44,106,84,.22); color:#2c6a54; }

/* ── Per-card preview (inside card, always-visible cards) ── */
.pf-proof-card-prev { background:#fff; border:1px solid rgba(44,106,84,.18); padding:9px 10px; display:none; align-items:center; gap:9px; }
.pf-proof-card-prev.show { display:flex; }
.pf-proof-card-prev-thumb { width:38px; height:38px; flex-shrink:0; border:1px solid rgba(44,106,84,.2); overflow:hidden; }
.pf-proof-card-prev-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
.pf-proof-card-prev-thumb.pdf { background:rgba(192,101,74,.07); display:flex; align-items:center; justify-content:center; }
.pf-proof-card-prev-thumb.pdf i { width:16px; height:16px; color:#c0654a; }
.pf-proof-card-prev-meta { flex:1; min-width:0; }
.pf-proof-card-prev-name { font-family:'Plus Jakarta Sans',sans-serif; font-size:.72rem; font-weight:700; color:#1a1414; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:1px; }
.pf-proof-card-prev-size { font-family:'Inter',sans-serif; font-size:.62rem; color:rgba(26,20,20,.45); }
.pf-proof-card-prev-btn { display:inline-flex; align-items:center; gap:4px; padding:4px 8px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:800; letter-spacing:.4px; text-transform:uppercase; cursor:pointer; border:1px solid rgba(220,38,38,.22); color:#dc2626; background:#fff; transition:all .13s; white-space:nowrap; }
.pf-proof-card-prev-btn i { width:9px; height:9px; }
.pf-proof-card-prev-btn:hover { background:#dc2626; color:#fff; border-color:#dc2626; }

/* ── Both-verified banner ── */
.pf-proof-both-ok { display:none; align-items:center; gap:8px; padding:10px 13px; background:rgba(44,106,84,.07); border:1.5px solid rgba(44,106,84,.28); margin-top:8px; }
.pf-proof-both-ok.show { display:flex; }
.pf-proof-both-ok i { width:16px; height:16px; color:#2c6a54; flex-shrink:0; }
.pf-proof-both-ok span { font-family:'Plus Jakarta Sans',sans-serif; font-size:.74rem; font-weight:800; color:#2c6a54; }

/* ── Disabled submit ── */
.pf-submit-btn:disabled { opacity:.42; cursor:not-allowed; pointer-events:none; }
</style>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div id="sidebarOverlay" class="sidebar-overlay"></div>
  <div class="main-content">
    <div class="pf-wrap">

      <?php
        dirTopbar(
          'Payments',
          'Financial management · credits &amp; subscriptions auto-granted on record',
          '<span class="dir-count"><i data-lucide="database" style="width:11px;height:11px"></i>&nbsp;' . count($rows) . ' / ' . $cntTotal . ' shown</span>'
        );
      ?>

      <div class="pf-body">

        <?php if ($flash): ?>
        <div class="pf-flash <?= e($flash['type']) ?>">
          <i data-lucide="<?= $flash['type']==='success'?'check-circle-2':'alert-circle' ?>"></i>
          <?= e($flash['message']) ?>
        </div>
        <?php endif; ?>

        <!-- ── Hero band ─────────────────────────────────── -->
        <div class="pf-hero">
          <div class="pf-hero-text">
            <div class="pf-hero-eyebrow">GooseDock Admin</div>
            <h1 class="pf-hero-title">Payments Dashboard</h1>
            <p class="pf-hero-desc">Track, verify, and manage all platform payments from one place.</p>
          </div>
          <div class="pf-hero-badges">
            <div class="pf-hero-badge">
              <span class="pf-hero-badge-val"><?= $kpiTodayCount ?></span>
              <span class="pf-hero-badge-lbl">Payments Today</span>
            </div>
            <div class="pf-hero-badge coral">
              <span class="pf-hero-badge-val">₹<?= number_format($kpiTodayRev) ?></span>
              <span class="pf-hero-badge-lbl">Today's Revenue</span>
            </div>
            <div class="pf-hero-badge">
              <span class="pf-hero-badge-val">₹<?= number_format($revMonth) ?></span>
              <span class="pf-hero-badge-lbl">This Month</span>
            </div>
          </div>
        </div>

        <!-- ── Primary KPI row ───────────────────────────── -->
        <div class="pf-kpi-grid">
          <div class="pf-kpi">
            <div class="pf-kpi-icon"><i data-lucide="trending-up"></i></div>
            <div class="pf-kpi-val">₹<?= number_format($revTotal) ?></div>
            <div class="pf-kpi-lbl">Total Revenue</div>
            <div class="pf-kpi-sub">All confirmed payments</div>
          </div>
          <div class="pf-kpi coral">
            <div class="pf-kpi-icon"><i data-lucide="calendar-days"></i></div>
            <div class="pf-kpi-val">₹<?= number_format($revMonth) ?></div>
            <div class="pf-kpi-lbl">Monthly Revenue</div>
            <div class="pf-kpi-sub"><?= date('F Y') ?></div>
          </div>
          <div class="pf-kpi">
            <div class="pf-kpi-icon"><i data-lucide="receipt"></i></div>
            <div class="pf-kpi-val"><?= $cntTotal ?></div>
            <div class="pf-kpi-lbl">Total Transactions</div>
            <div class="pf-kpi-sub"><?= $cntMonth ?> this month</div>
          </div>
          <div class="pf-kpi coral">
            <div class="pf-kpi-icon"><i data-lucide="bar-chart-2"></i></div>
            <div class="pf-kpi-val">₹<?= number_format($avgPayment) ?></div>
            <div class="pf-kpi-lbl">Avg. Transaction</div>
            <div class="pf-kpi-sub">Per confirmed payment</div>
          </div>
        </div>

        <!-- ── Secondary KPI row ─────────────────────────── -->
        <div class="pf-kpi-grid secondary">
          <div class="pf-kpi gold">
            <div class="pf-kpi-icon"><i data-lucide="star"></i></div>
            <div class="pf-kpi-val"><?= $kpiPremCount ?></div>
            <div class="pf-kpi-lbl">Premium Subscriptions</div>
          </div>
          <div class="pf-kpi">
            <div class="pf-kpi-icon"><i data-lucide="percent"></i></div>
            <div class="pf-kpi-val">₹<?= number_format($kpiCommRev) ?></div>
            <div class="pf-kpi-lbl">Commission Revenue</div>
          </div>
          <div class="pf-kpi coral">
            <div class="pf-kpi-icon"><i data-lucide="file-text"></i></div>
            <div class="pf-kpi-val">₹<?= number_format($kpiTenderRev) ?></div>
            <div class="pf-kpi-lbl">Tender Overage Rev.</div>
          </div>
          <div class="pf-kpi">
            <div class="pf-kpi-icon"><i data-lucide="coins"></i></div>
            <div class="pf-kpi-val">₹<?= number_format($kpiBidRev) ?></div>
            <div class="pf-kpi-lbl">Bid Pack Revenue</div>
          </div>
        </div>

        <!-- ── Revenue Analytics ────────────────────────── -->
        <?php
          $anaTotalRev = max(1, $revTotal);
          $anaOtherRev = max(0, $revTotal - $kpiPremRev - $kpiCommRev - $kpiTenderRev - $kpiBidRev);
          $anaCards = [
            ['label'=>'Premium Subs',    'rev'=>$kpiPremRev,    'icon'=>'star',          'clr'=>'gold'],
            ['label'=>'Commission',      'rev'=>$kpiCommRev,    'icon'=>'percent',       'clr'=>'sage'],
            ['label'=>'Tender Overage',  'rev'=>$kpiTenderRev,  'icon'=>'file-text',     'clr'=>'coral'],
            ['label'=>'Bid Pack Credits','rev'=>$kpiBidRev,     'icon'=>'coins',         'clr'=>'sage'],
            ['label'=>'Other / Manual',  'rev'=>$anaOtherRev,   'icon'=>'more-horizontal','clr'=>'sage'],
          ];
        ?>
        <div class="pf-analytics">
          <div class="pf-analytics-hd">
            <div class="pf-analytics-title"><i data-lucide="bar-chart-4"></i> Revenue Breakdown</div>
            <span class="pf-analytics-total">Platform Total: ₹<?= number_format($revTotal) ?></span>
          </div>
          <div class="pf-analytics-grid">
            <?php foreach ($anaCards as $ac):
              $pct = $anaTotalRev > 0 ? round($ac['rev'] / $anaTotalRev * 100, 1) : 0;
            ?>
            <div class="pf-analytic-card pf-analytic-<?= $ac['clr'] ?>">
              <div class="pf-analytic-ico"><i data-lucide="<?= $ac['icon'] ?>"></i></div>
              <div class="pf-analytic-val">₹<?= number_format($ac['rev']) ?></div>
              <div class="pf-analytic-lbl"><?= $ac['label'] ?></div>
              <div class="pf-analytic-bar-wrap"><div class="pf-analytic-bar" style="width:<?= $pct ?>%"></div></div>
              <div class="pf-analytic-pct"><?= $pct ?>% of total</div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- ── Type filter tabs ──────────────────────────── -->
        <?php dirTabs($tabs, $typeF, APP_URL . '/admin/payments.php', 'type'); ?>

        <!-- ── Revenue breakdown bar ─────────────────────── -->
        <?php if (!empty($typeCounts)): ?>
        <div class="pf-breakdown">
          <span class="pf-breakdown-lbl">By type:</span>
          <?php foreach ($TYPES as $k => $t): if (empty($typeCounts[$k]['c'])) continue; $qs2 = $_GET; $qs2['type'] = $k; ?>
          <a href="<?= APP_URL ?>/admin/payments.php?<?= e(http_build_query($qs2)) ?>" class="pf-bd-chip">
            <?= e($t['label']) ?>
            <span class="pf-bd-chip-n"><?= (int)$typeCounts[$k]['c'] ?></span>
            <span class="pf-bd-chip-amt">₹<?= number_format((float)$typeCounts[$k]['s']) ?></span>
          </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ── Record New Payment ────────────────────────── -->
        <div class="pf-form-card">
          <div class="pf-form-hd">
            <div class="pf-form-hd-left">
              <div class="pf-form-hd-icon"><i data-lucide="plus-circle"></i></div>
              <div>
                <div class="pf-form-hd-title">Record New Payment</div>
                <div class="pf-form-hd-sub">Log a confirmed receipt — credits &amp; subscriptions auto-granted on save</div>
              </div>
            </div>
            <div class="pf-form-hd-badge"><i data-lucide="shield-check"></i> Admin Only</div>
          </div>

          <div class="pf-form-body">
            <form method="POST" enctype="multipart/form-data" id="payForm">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="add">

              <!-- A: User -->
              <div class="pf-sec-div"><i data-lucide="user-search"></i> Select User</div>
              <div class="pf-fld">
                <label>Search User <span class="req">*</span></label>
                <div class="pf-user-pick" id="payUserPick">
                  <input type="text" id="payUserSearch"
                         placeholder="Type name, email, or ID to search clients, agencies, vendors…"
                         value="<?= $prefillUser ? e($prefillUser['name'] . ' · ' . $prefillUser['email']) : '' ?>"
                         autocomplete="off">
                  <div class="pay-user-dropdown" id="payUserDropdown"></div>
                  <input type="hidden" name="user_id" id="payUserId"
                         value="<?= $prefillUser ? (int)$prefillUser['id'] : '' ?>" required>
                </div>
                <!-- User context panel (shown on pick) -->
                <div class="pf-user-panel" id="userContextPanel">
                  <div class="pf-up-header">
                    <div class="pf-up-avatar" id="upAvatar">?</div>
                    <div>
                      <div class="pf-up-name"  id="upName">—</div>
                      <div class="pf-up-email" id="upEmail">—</div>
                    </div>
                    <div class="pf-up-role" id="upRole">—</div>
                  </div>
                  <div class="pf-up-stats">
                    <div class="pf-up-stat"><div class="pf-up-stat-val" id="upPayCount">0</div><div class="pf-up-stat-lbl">Payments</div></div>
                    <div class="pf-up-stat"><div class="pf-up-stat-val" id="upPayTotal">₹0</div><div class="pf-up-stat-lbl">Total Paid</div></div>
                    <div class="pf-up-stat"><div class="pf-up-stat-val" id="upCredits">0</div><div class="pf-up-stat-lbl" id="upCredLbl">Credits</div></div>
                    <div class="pf-up-stat"><div class="pf-up-stat-val" id="upPlan">Free</div><div class="pf-up-stat-lbl">Plan</div></div>
                  </div>
                </div>
              </div>

              <!-- B: Payment Details -->
              <div class="pf-sec-div"><i data-lucide="indian-rupee"></i> Payment Details</div>
              <div class="pf-grid pf-grid-4">
                <div class="pf-fld pf-span2">
                  <label>Payment Type <span class="req">*</span></label>
                  <select name="type" id="payType" onchange="prefillAmt()">
                    <?php foreach ($TYPES as $k => $t): ?>
                      <option value="<?= $k ?>" data-amt="<?= (int)$t['amt'] ?>"><?= e($t['label']) ?><?= $t['amt'] ? ' · ₹' . number_format($t['amt']) : '' ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="pf-fld">
                  <label>Amount (₹) <span class="req">*</span></label>
                  <input type="number" name="amount" id="payAmount" min="1" step="1" required value="<?= (int)CLIENT_OVERAGE_FEE ?>">
                </div>
                <div class="pf-fld">
                  <label>Payment Method</label>
                  <select name="method" id="payMethod">
                    <option value="upi">UPI</option>
                    <option value="bank">Bank Transfer</option>
                    <option value="cash">Cash</option>
                    <option value="card">Card</option>
                    <option value="other">Other</option>
                  </select>
                </div>
              </div>
              <div class="pf-grid pf-grid-2">
                <div class="pf-fld">
                  <label>Reference / Txn ID</label>
                  <input type="text" name="reference" placeholder="UPI ref, cheque no., NEFT ref…">
                </div>
                <div class="pf-fld">
                  <label>Internal Note</label>
                  <input type="text" name="note" placeholder="Add internal remarks or verification notes…">
                </div>
              </div>

              <!-- C: Proof of Payment — BOTH REQUIRED -->
              <div class="pf-sec-div"><i data-lucide="shield-check"></i> Proof of Payment <span class="req">*</span></div>

              <!-- Hidden file inputs — triggered by JS, never inside the drop zone -->
              <input type="file" id="payReceiptFile"   name="payment_receipt"   accept=".jpg,.jpeg,.png,.webp,.pdf">
              <input type="file" id="payLivePhotoFile" name="payment_live_photo" accept=".jpg,.jpeg,.png,.webp">

              <div class="pf-proof-cards">

                <!-- ── Card 1: Upload Receipt ── -->
                <div class="pf-proof-card" id="uploadCard">
                  <div class="pf-proof-card-hd">
                    <div class="pf-proof-card-ico upload"><i data-lucide="upload-cloud"></i></div>
                    <div class="pf-proof-card-info">
                      <div class="pf-proof-card-title">Upload Receipt <span class="req">*</span></div>
                      <div class="pf-proof-card-desc">Bank screenshot, scanned receipt, or PDF.</div>
                    </div>
                  </div>
                  <!-- Status badge -->
                  <div class="pf-proof-status pending" id="uploadStatus">
                    <i data-lucide="circle-dashed"></i> Not Uploaded
                  </div>
                  <!-- Drop zone (no input inside) -->
                  <div class="pf-proof-dz" id="receiptDropZone">
                    <div class="pf-proof-dz-body">
                      <span class="pf-proof-dz-hint">Drag &amp; drop or</span>
                      <button type="button" class="pf-proof-browse-btn" id="browseReceiptBtn">
                        <i data-lucide="folder-open"></i> Browse File
                      </button>
                    </div>
                    <div class="pf-proof-fmts">JPG &middot; PNG &middot; WEBP &middot; PDF &middot; Max 5 MB</div>
                  </div>
                  <!-- Per-card preview -->
                  <div class="pf-proof-card-prev" id="uploadPreview">
                    <div class="pf-proof-card-prev-thumb" id="uploadThumb"></div>
                    <div class="pf-proof-card-prev-meta">
                      <div class="pf-proof-card-prev-name" id="uploadName"></div>
                      <div class="pf-proof-card-prev-size" id="uploadSize"></div>
                    </div>
                    <button type="button" class="pf-proof-card-prev-btn" id="clearReceiptBtn">
                      <i data-lucide="trash-2"></i> Remove
                    </button>
                  </div>
                  <span class="pf-fld-err" id="payReceiptErr"></span>
                </div>

                <!-- ── Card 2: Capture Live Photo ── -->
                <div class="pf-proof-card" id="cameraCard">
                  <div class="pf-proof-card-hd">
                    <div class="pf-proof-card-ico camera"><i data-lucide="camera"></i></div>
                    <div class="pf-proof-card-info">
                      <div class="pf-proof-card-title">Live Camera Photo <span class="req">*</span></div>
                      <div class="pf-proof-card-desc">Capture a real-time photo confirming the payment.</div>
                    </div>
                  </div>
                  <!-- Status badge -->
                  <div class="pf-proof-status pending" id="camStatus">
                    <i data-lucide="circle-dashed"></i> Not Captured
                  </div>
                  <!-- Idle -->
                  <div class="pf-proof-cam-idle" id="camIdle">
                    <button type="button" class="pf-proof-cam-btn" onclick="proofCamOpen()">
                      <i data-lucide="camera"></i> Open Camera
                    </button>
                    <div class="pf-proof-fmts">Front &amp; rear camera &middot; Live capture</div>
                  </div>
                  <!-- Live video -->
                  <div class="pf-cam-ui" id="camUi" style="display:none">
                    <div class="pf-cam-video-wrap">
                      <video id="camVideo" autoplay playsinline muted></video>
                    </div>
                    <div class="pf-cam-controls">
                      <button type="button" class="pf-cam-ctrl flip"    onclick="proofCamFlip()"    title="Switch camera"><i data-lucide="flip-horizontal-2"></i></button>
                      <button type="button" class="pf-cam-ctrl capture" onclick="proofCamCapture()"><i data-lucide="aperture"></i></button>
                      <button type="button" class="pf-cam-ctrl cancel"  onclick="proofCamCancel()"><i data-lucide="x"></i></button>
                    </div>
                  </div>
                  <!-- Review -->
                  <div class="pf-cam-review" id="camReview" style="display:none">
                    <canvas id="camCanvas"></canvas>
                    <div class="pf-cam-review-btns">
                      <button type="button" class="pf-cam-rev-btn retake" onclick="proofCamRetake()"><i data-lucide="rotate-ccw"></i> Retake</button>
                      <button type="button" class="pf-cam-rev-btn use"    onclick="proofCamUse()"><i data-lucide="check-circle-2"></i> Use Photo</button>
                    </div>
                  </div>
                  <!-- Per-card preview (after capture) -->
                  <div class="pf-proof-card-prev" id="camPreview">
                    <div class="pf-proof-card-prev-thumb" id="camThumb"></div>
                    <div class="pf-proof-card-prev-meta">
                      <div class="pf-proof-card-prev-name" id="camName"></div>
                      <div class="pf-proof-card-prev-size" id="camSize"></div>
                    </div>
                    <button type="button" class="pf-proof-card-prev-btn" id="clearCamBtn">
                      <i data-lucide="trash-2"></i> Retake
                    </button>
                  </div>
                  <!-- Error / denied -->
                  <div class="pf-cam-err" id="camErr" style="display:none">
                    <i data-lucide="camera-off"></i>
                    <p>Camera access is unavailable. Please check browser permissions and try again.</p>
                  </div>
                  <span class="pf-fld-err" id="payLiveErr"></span>
                </div>

              </div><!-- /pf-proof-cards -->

              <!-- Both-verified banner -->
              <div class="pf-proof-both-ok" id="proofBothBanner">
                <i data-lucide="check-circle-2"></i>
                <span>Both payment proofs have been successfully verified.</span>
              </div>
              <span class="pf-fld-err" id="payProofErr"></span>

              <!-- Footer -->
              <div class="pf-form-footer">
                <?php if (!$prefillUser): ?>
                <p class="pf-form-tip">Tip: visit <a href="<?= APP_URL ?>/admin/all_clients.php">All Clients</a> or <a href="<?= APP_URL ?>/admin/all_agencies.php">All Agencies</a> and use <code>?user=&lt;public_id&gt;</code> to pre-select a user.</p>
                <?php else: ?><span></span><?php endif; ?>
                <button type="submit" class="pf-submit-btn" id="paySubmitBtn" disabled>
                  <i data-lucide="check-circle-2"></i> Record Payment
                </button>
              </div>
            </form>
          </div>
        </div><!-- /pf-form-card -->

        <!-- ── Payment History ────────────────────────────── -->
        <div class="pf-history-head">
          <div class="pf-history-title"><i data-lucide="clock-3"></i> Payment History</div>
          <span class="pf-record-count"><i data-lucide="database"></i> <?= count($rows) ?> / <?= $cntTotal ?> records</span>
        </div>

        <div class="pf-filter-wrap">
        <form class="pf-filter-bar" method="GET">
          <div class="pf-filter-search">
            <i data-lucide="search"></i>
            <input type="text" name="q" placeholder="Search name, email, txn ID, or note…" value="<?= e($q) ?>">
          </div>
          <select name="type">
            <option value="">All Types</option>
            <?php foreach ($TYPES as $k => $t): ?>
              <option value="<?= $k ?>"<?= $typeF===$k?' selected':'' ?>><?= e($t['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <select name="sort">
            <option value="created_desc" <?= $sort==='created_desc'?'selected':'' ?>>Newest First</option>
            <option value="created_asc"  <?= $sort==='created_asc' ?'selected':'' ?>>Oldest First</option>
            <option value="amount_desc"  <?= $sort==='amount_desc' ?'selected':'' ?>>Highest Amount</option>
            <option value="amount_asc"   <?= $sort==='amount_asc'  ?'selected':'' ?>>Lowest Amount</option>
          </select>
          <button type="submit" class="pf-filter-btn"><i data-lucide="filter"></i> Apply</button>
          <?php if ($anyFilter): ?>
            <a href="<?= APP_URL ?>/admin/payments.php" class="pf-filter-btn clear" title="Reset filters"><i data-lucide="x"></i> Reset</a>
          <?php endif; ?>
          <button type="button" class="pf-filter-btn export" onclick="exportCSV()"><i data-lucide="download"></i> Export</button>
          <!-- preserve hidden values from row 2 on submit -->
          <input type="hidden" name="date_from" id="hf_date_from" value="<?= e($dateFrom) ?>">
          <input type="hidden" name="date_to"   id="hf_date_to"   value="<?= e($dateTo) ?>">
          <input type="hidden" name="method"    id="hf_method"    value="<?= e($methodF) ?>">
          <input type="hidden" name="role"      id="hf_role"      value="<?= e($roleF) ?>">
          <input type="hidden" name="amt_min"   id="hf_amt_min"   value="<?= $amtMin > 0 ? (int)$amtMin : '' ?>">
          <input type="hidden" name="amt_max"   id="hf_amt_max"   value="<?= $amtMax > 0 ? (int)$amtMax : '' ?>">
        </form>
        <!-- Row 2: advanced filters (sync to hidden fields then submit row 1) -->
        <div class="pf-filter-bar2">
          <div class="pf-flt2-group">
            <label>From Date</label>
            <input type="date" id="adv_date_from" value="<?= e($dateFrom) ?>" oninput="document.getElementById('hf_date_from').value=this.value">
          </div>
          <div class="pf-flt2-group">
            <label>To Date</label>
            <input type="date" id="adv_date_to" value="<?= e($dateTo) ?>" oninput="document.getElementById('hf_date_to').value=this.value">
          </div>
          <select id="adv_method" onchange="document.getElementById('hf_method').value=this.value">
            <option value="">All Methods</option>
            <option value="upi"  <?= $methodF==='upi'  ?'selected':'' ?>>UPI</option>
            <option value="bank" <?= $methodF==='bank' ?'selected':'' ?>>Bank Transfer</option>
            <option value="cash" <?= $methodF==='cash' ?'selected':'' ?>>Cash</option>
            <option value="card" <?= $methodF==='card' ?'selected':'' ?>>Card</option>
            <option value="other"<?= $methodF==='other'?'selected':'' ?>>Other</option>
          </select>
          <select id="adv_role" onchange="document.getElementById('hf_role').value=this.value">
            <option value="">All Roles</option>
            <option value="client" <?= $roleF==='client' ?'selected':'' ?>>Client</option>
            <option value="agency" <?= $roleF==='agency' ?'selected':'' ?>>Agency</option>
            <option value="vendor" <?= $roleF==='vendor' ?'selected':'' ?>>Vendor</option>
          </select>
          <div class="pf-flt2-group">
            <label>Min ₹</label>
            <input type="number" id="adv_amt_min" value="<?= $amtMin > 0 ? (int)$amtMin : '' ?>" placeholder="0" min="0" oninput="document.getElementById('hf_amt_min').value=this.value">
          </div>
          <div class="pf-flt2-group">
            <label>Max ₹</label>
            <input type="number" id="adv_amt_max" value="<?= $amtMax > 0 ? (int)$amtMax : '' ?>" placeholder="∞" min="0" oninput="document.getElementById('hf_amt_max').value=this.value">
          </div>
        </div>
        </div>

        <div class="pf-tbl-card">
          <?php if (!$rows): ?>
          <div class="pf-empty">
            <div class="pf-empty-ico"><i data-lucide="indian-rupee"></i></div>
            <h3>No payment records found</h3>
            <p>Once payments are recorded, they will appear here with complete financial insights and receipt history.</p>
          </div>
          <?php else: ?>
          <div class="pf-tbl-scroll">
            <table class="pf-tbl">
              <thead><tr>
                <th class="pf-check-col"><input type="checkbox" id="selectAll" title="Select all" onclick="toggleSelectAll(this)"></th>
                <th class="pf-thumb-col" title="Receipt preview">Rcpt</th>
                <th>User</th><th>Payment Type</th><th>Amount</th><th>Method</th>
                <th>Reference / Note</th><th>Date &amp; Time</th><th>Actions</th>
              </tr></thead>
              <tbody>
                <?php foreach ($rows as $r):
                  $uDir  = $r['role']==='agency' ? 'all_agencies.php' : ($r['role']==='vendor' ? 'vendors.php' : 'all_clients.php');
                  $uLink = APP_URL . '/admin/' . $uDir . '?q=' . urlencode($r['public_id']);
                ?>
                <tr data-pay-id="<?= (int)$r['id'] ?>">
                  <td class="pf-check-col"><input type="checkbox" class="pf-row-check" value="<?= (int)$r['id'] ?>"></td>
                  <td class="pf-thumb-col">
                    <?php if (!empty($r['payment_receipt']) && preg_match('/\.(jpg|jpeg|png|webp)$/i', $r['payment_receipt'])): ?>
                    <a href="<?= APP_URL ?>/uploads/<?= e($r['payment_receipt']) ?>" target="_blank" class="pf-receipt-thumb-link">
                      <img src="<?= APP_URL ?>/uploads/<?= e($r['payment_receipt']) ?>" class="pf-receipt-thumb" alt="Receipt" loading="lazy">
                    </a>
                    <?php elseif (!empty($r['payment_receipt'])): ?>
                    <a href="<?= APP_URL ?>/uploads/<?= e($r['payment_receipt']) ?>" target="_blank" class="pf-receipt-pdf-icon"><i data-lucide="file-text"></i></a>
                    <?php else: ?>
                    <span class="pf-no-rec" style="font-size:.62rem">—</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <a href="<?= $uLink ?>" class="pf-user-cell" title="Open in directory">
                      <span class="pf-user-nm"><?= e($r['user_name']) ?></span>
                      <span class="pf-user-em"><?= e($r['email']) ?></span>
                      <div class="pf-user-meta">
                        <span class="pf-user-pid"><?= e($r['public_id']) ?></span>
                        <span class="pf-role-chip <?= e($r['role']) ?>"><?= e(ucfirst($r['role'])) ?></span>
                        <?php if ($r['role']==='client'): ?><span class="pf-cred tender">T:<?= (int)$r['tender_credits'] ?></span><?php endif; ?>
                        <?php if ($r['role']==='agency'): ?>
                          <span class="pf-cred bid">B:<?= (int)$r['bid_credits'] ?></span>
                          <?php if (($r['plan_type']??'')==='premium'): ?><span class="pf-cred prem">Prem</span><?php endif; ?>
                        <?php endif; ?>
                      </div>
                    </a>
                  </td>
                  <td><span class="pf-type-pill <?= e($r['type']) ?>"><?= e($TYPES[$r['type']]['label'] ?? ucfirst($r['type'])) ?></span></td>
                  <td><span class="pf-amt"><span class="pf-amt-r">₹</span><?= number_format((float)$r['amount']) ?></span></td>
                  <td><span class="pf-method"><?= e(strtoupper($r['method'])) ?></span></td>
                  <td>
                    <?php if ($r['reference']): ?><div class="pf-ref"><?= e($r['reference']) ?></div><?php else: ?><span style="color:rgba(26,20,20,.22);font-size:.7rem">—</span><?php endif; ?>
                    <?php if ($r['note']): ?><div class="pf-note"><?= e($r['note']) ?></div><?php endif; ?>
                  </td>
                  <td>
                    <div class="pf-date"><?= date('d M Y', strtotime($r['created_at'])) ?></div>
                    <div class="pf-time"><?= date('h:i A', strtotime($r['created_at'])) ?></div>
                  </td>
                  <td>
                    <div class="pf-row-acts">
                      <button type="button" class="pf-act-btn view-det" title="View payment details" onclick="openDrawer(<?= (int)$r['id'] ?>)">
                        <i data-lucide="panel-right"></i>
                      </button>
                      <?php if (!empty($TYPES[$r['type']]['auto'])): ?>
                      <form method="POST" style="display:inline">
                        <?= csrfField() ?><input type="hidden" name="action" value="reapply">
                        <input type="hidden" name="payment_id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                        <button type="submit" class="pf-act-btn reapply" title="Re-apply credits / subscription" onclick="return confirm('Re-apply credits / subscription for this payment?')"><i data-lucide="refresh-cw"></i></button>
                      </form>
                      <?php endif; ?>
                      <form method="POST" style="display:inline">
                        <?= csrfField() ?><input type="hidden" name="action" value="delete">
                        <input type="hidden" name="payment_id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                        <button type="submit" class="pf-act-btn del" title="Delete payment record" onclick="return confirm('Permanently delete this payment record?')"><i data-lucide="trash-2"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>

      </div><!-- /pf-body -->
    </div><!-- /pf-wrap -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- ── Bulk Actions Bar ──────────────────────────────── -->
<div class="pf-bulk-bar" id="bulkBar">
  <span class="pf-bulk-count"><span id="bulkCount">0</span> payment<?php ?><span id="bulkPlural">s</span> selected</span>
  <div class="pf-bulk-acts">
    <button type="button" class="pf-bulk-btn" onclick="exportSelectedCSV()"><i data-lucide="file-spreadsheet"></i> Export CSV</button>
    <button type="button" class="pf-bulk-btn" onclick="printSelected()"><i data-lucide="printer"></i> Print</button>
    <button type="button" class="pf-bulk-btn" onclick="downloadReceipts()"><i data-lucide="download"></i> Download Receipts</button>
    <button type="button" class="pf-bulk-btn danger" onclick="clearSelection()"><i data-lucide="x"></i> Clear</button>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     Company Activity Slide-Over
══════════════════════════════════════════════════════════ -->
<div class="ca-so-overlay" id="caOverlay"></div>
<div class="ca-so-drawer" id="caDrawer">

  <!-- Sticky header -->
  <div class="ca-so-hd">
    <div class="ca-so-hd-ico"><i data-lucide="building-2"></i></div>
    <div class="ca-so-hd-text">
      <div class="ca-so-hd-title">Company Activity</div>
      <div class="ca-so-hd-sub" id="caHdSub">Loading financial history…</div>
    </div>
    <div class="ca-so-hd-right">
      <div class="pf-ca-live-dot" id="caLiveDot"></div>
      <button type="button" class="ca-so-close" id="caDrawerClose" aria-label="Close panel">
        <i data-lucide="x"></i>
      </button>
    </div>
  </div>

  <!-- Scrollable body -->
  <div class="ca-so-body" id="caContent">

    <!-- Company summary (rendered by JS) -->
    <div class="pf-ca-summary" id="caSummary"></div>

    <!-- Timeline section -->
    <div class="pf-ca-tl-wrap">
      <div class="pf-ca-tl-hd">
        <div class="pf-ca-tl-hdleft"><i data-lucide="activity"></i> Financial Timeline</div>
        <span class="pf-ca-tl-count" id="caTlCount"></span>
      </div>

      <!-- Loading spinner -->
      <div class="pf-ca-loading" id="caLoading">
        <div class="pf-ca-spinner"></div>
        <span>Loading financial history…</span>
      </div>

      <!-- Timeline items rendered by JS -->
      <div id="caTimeline"></div>

      <!-- No data -->
      <div class="pf-ca-nodata" id="caNoData" style="display:none">
        <div class="pf-ca-nodata-ico"><i data-lucide="inbox"></i></div>
        <h4>No Financial Activity Found</h4>
        <p>This company has no recorded payment history yet.</p>
      </div>
    </div>

  </div><!-- /ca-so-body -->
</div><!-- /ca-so-drawer -->

<!-- ── Payment Details Drawer ─────────────────────────── -->
<div class="pf-drawer-overlay" id="drawerOverlay" onclick="closeDrawer()"></div>
<div class="pf-drawer" id="payDrawer">
  <div class="pf-drawer-hd">
    <div class="pf-drawer-hd-icon"><i data-lucide="receipt"></i></div>
    <div>
      <div class="pf-drawer-title">Payment Details</div>
      <div class="pf-drawer-sub" id="drawerRef">—</div>
    </div>
    <button type="button" class="pf-drawer-close" onclick="closeDrawer()"><i data-lucide="x"></i></button>
  </div>
  <div class="pf-drawer-body">
    <!-- Payment info -->
    <div>
      <div class="pf-drsec-title"><i data-lucide="indian-rupee"></i> Payment Information</div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="indian-rupee"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Amount</div><div class="pf-dr-amt" id="drawerAmt">—</div></div></div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="tag"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Payment Type</div><div class="pf-dr-val" id="drawerType">—</div></div></div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="credit-card"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Method</div><div class="pf-dr-val" id="drawerMethod">—</div></div></div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="hash"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Transaction Reference</div><div class="pf-dr-val" id="drawerTxnRef">—</div></div></div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="calendar"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Date &amp; Time</div><div class="pf-dr-val" id="drawerDate">—</div></div></div>
      <div class="pf-dr-row" id="drawerNoteRow" style="display:none"><div class="pf-dr-ico"><i data-lucide="message-square"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Note</div><div class="pf-dr-val" id="drawerNote">—</div></div></div>
    </div>
    <!-- User info -->
    <div>
      <div class="pf-drsec-title"><i data-lucide="user"></i> User Information</div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="user"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Name</div><div class="pf-dr-val" id="drawerUserName">—</div></div></div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="mail"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Email</div><div class="pf-dr-val" id="drawerUserEmail">—</div></div></div>
      <div class="pf-dr-row"><div class="pf-dr-ico"><i data-lucide="shield"></i></div><div class="pf-dr-body"><div class="pf-dr-lbl">Role / ID</div><div class="pf-dr-val" id="drawerUserRole">—</div></div></div>
    </div>
    <!-- Receipt -->
    <div>
      <div class="pf-drsec-title"><i data-lucide="paperclip"></i> Uploaded Receipt</div>
      <div id="drawerReceiptArea"></div>
    </div>
  </div>
</div>

<script>
/* ═══ Data ═════════════════════════════════════════════ */
const USERS_DATA = <?= json_encode(array_map(function($u) {
  return [
    'id'             => (int)$u['id'],
    'pid'            => (string)($u['public_id'] ?? ''),
    'name'           => (string)($u['display'] ?: $u['name']),
    'email'          => (string)$u['email'],
    'role'           => (string)$u['role'],
    'bid_credits'    => (int)$u['bid_credits'],
    'tender_credits' => (int)$u['tender_credits'],
    'plan_type'      => (string)($u['plan_type'] ?? 'free'),
    'prem_end'       => (string)($u['premium_end_date'] ?? ''),
  ];
}, $allUsersJs), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>;

const USER_PAY_SUMS = <?= json_encode(
  array_map(fn($s) => ['cnt'=>$s['cnt'],'total'=>$s['total'],'last_at'=>$s['last_at']], $userPaySums),
  JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT
) ?>;

const PAYMENT_ROWS = <?= json_encode(array_map(function($r) use ($TYPES) {
  return [
    'id'      => (int)$r['id'],
    'uid'     => (int)$r['user_id'],
    'name'    => (string)$r['user_name'],
    'email'   => (string)$r['email'],
    'role'    => (string)$r['role'],
    'pid'     => (string)($r['public_id'] ?? ''),
    'type'    => (string)$r['type'],
    'typeLbl' => (string)($TYPES[$r['type']]['label'] ?? ucfirst($r['type'])),
    'amount'  => (float)$r['amount'],
    'method'  => (string)$r['method'],
    'ref'     => (string)($r['reference'] ?? ''),
    'note'    => (string)($r['note'] ?? ''),
    'date'    => (string)$r['created_at'],
    'receipt' => (string)($r['payment_receipt'] ?? ''),
  ];
}, $rows), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>;

const APP_URL_JS = '<?= APP_URL ?>';

/* ═══ Helpers ══════════════════════════════════════════ */
function escH(s){ return String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c]); }
function escA(s){ return String(s).replace(/"/g,'&quot;'); }
function fmtAmt(n){ return '₹'+Number(n).toLocaleString('en-IN'); }
function fmtDate(d){
  if(!d) return '—';
  const dt = new Date(d.replace(' ','T'));
  return dt.toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'}) + ' · ' + dt.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'});
}

/* ═══ Amount prefill ═══════════════════════════════════ */
function prefillAmt(){
  const s = document.getElementById('payType');
  const a = document.getElementById('payAmount');
  const v = s.options[s.selectedIndex].getAttribute('data-amt');
  if(v && parseInt(v)>0) a.value = v;
}

/* ═══ Proof of Payment — both mandatory (receipt + live photo) ═══════ */
(function(){
  var RECEIPT_EXTS  = ['jpg','jpeg','png','webp','pdf'];
  var RECEIPT_MIME  = ['image/jpeg','image/png','image/webp','application/pdf'];
  var LIVE_EXTS     = ['jpg','jpeg','png','webp'];
  var LIVE_MIME     = ['image/jpeg','image/png','image/webp'];
  var MAX = 5 * 1024 * 1024;

  /* — Elements — */
  var receiptInp  = document.getElementById('payReceiptFile');
  var liveInp     = document.getElementById('payLivePhotoFile');
  var zone        = document.getElementById('receiptDropZone');
  var browseBtn   = document.getElementById('browseReceiptBtn');
  var submitBtn   = document.getElementById('paySubmitBtn');
  var bothBanner  = document.getElementById('proofBothBanner');
  var receiptErr  = document.getElementById('payReceiptErr');
  var liveErr     = document.getElementById('payLiveErr');
  var proofErr    = document.getElementById('payProofErr');

  /* — Camera state — */
  var _camStream = null, _camFacing = 'environment';

  /* ════════════════════════════════════════════════════════
     SUBMIT BUTTON — enable only when ALL required fields done
  ════════════════════════════════════════════════════════ */
  window.updateSubmitBtn = function updateSubmitBtn(){
    var uid    = (document.getElementById('payUserId').value  || '').trim();
    var type   = (document.getElementById('payType').value    || '');
    var amt    = parseFloat(document.getElementById('payAmount').value || '0');
    var method = (document.getElementById('payMethod').value  || '');
    var hasR   = receiptInp.files && receiptInp.files.length > 0;
    var hasL   = liveInp.files    && liveInp.files.length    > 0;
    submitBtn.disabled = !(uid && type && amt > 0 && method && hasR && hasL);
    /* Banner */
    if(hasR && hasL){ bothBanner.classList.add('show'); lucide.createIcons({el:bothBanner}); }
    else             { bothBanner.classList.remove('show'); }
  };

  /* Watch required fields for changes */
  ['payUserId','payType','payAmount','payMethod'].forEach(function(id){
    var el = document.getElementById(id);
    if(el) el.addEventListener('change', updateSubmitBtn);
    if(el && el.tagName === 'INPUT') el.addEventListener('input', updateSubmitBtn);
  });

  /* ════════════════════════════════════════════════════════
     CARD 1 — Upload Receipt
  ════════════════════════════════════════════════════════ */
  function setUploadStatus(done){
    var st = document.getElementById('uploadStatus');
    st.className = 'pf-proof-status ' + (done ? 'complete' : 'pending');
    st.innerHTML = done
      ? '<i data-lucide="check-circle-2"></i> Upload Complete'
      : '<i data-lucide="circle-dashed"></i> Not Uploaded';
    lucide.createIcons({el:st});
  }

  function showUploadPreview(file){
    var isImg = /\.(jpg|jpeg|png|webp)$/i.test(file.name);
    var prev  = document.getElementById('uploadPreview');
    var thumb = document.getElementById('uploadThumb');
    document.getElementById('uploadName').textContent = file.name;
    document.getElementById('uploadSize').textContent = (file.size/1024).toFixed(0) + ' KB';
    if(isImg){
      var r=new FileReader();
      r.onload=function(ev){
        thumb.className='pf-proof-card-prev-thumb';
        thumb.innerHTML='<img src="'+ev.target.result+'" alt="receipt">';
        lucide.createIcons({el:prev});
      };
      r.readAsDataURL(file);
    } else {
      thumb.className='pf-proof-card-prev-thumb pdf';
      thumb.innerHTML='<i data-lucide="file-text"></i>';
      lucide.createIcons({el:thumb});
    }
    prev.classList.add('show');
    zone.style.display='none';
    setUploadStatus(true);
    receiptErr.style.display='none'; receiptErr.textContent='';
    updateSubmitBtn();
  }

  function clearReceipt(){
    receiptInp.value='';
    var prev=document.getElementById('uploadPreview');
    prev.classList.remove('show');
    document.getElementById('uploadThumb').innerHTML='';
    document.getElementById('uploadName').textContent='';
    document.getElementById('uploadSize').textContent='';
    zone.style.display='';
    setUploadStatus(false);
    updateSubmitBtn();
  }

  /* Browse button */
  browseBtn.addEventListener('click', function(e){
    e.stopPropagation();
    receiptInp.click();
  });

  /* File input change */
  receiptInp.addEventListener('change', function(){
    if(!receiptInp.files || !receiptInp.files.length) return;
    var f = receiptInp.files[0];
    var ext = f.name.split('.').pop().toLowerCase();
    if(!RECEIPT_EXTS.includes(ext) || !RECEIPT_MIME.includes(f.type)){
      receiptErr.textContent='Invalid file type. Please use JPG, PNG, WEBP, or PDF.';
      receiptErr.style.display='block';
      receiptInp.value=''; return;
    }
    if(f.size > MAX){
      receiptErr.textContent='File size must not exceed 5 MB.';
      receiptErr.style.display='block';
      receiptInp.value=''; return;
    }
    showUploadPreview(f);
  });

  /* Drag and drop */
  zone.addEventListener('dragover',  function(e){ e.preventDefault(); zone.classList.add('dragover'); });
  zone.addEventListener('dragleave', function(){   zone.classList.remove('dragover'); });
  zone.addEventListener('drop', function(e){
    e.preventDefault(); zone.classList.remove('dragover');
    var f = e.dataTransfer.files[0]; if(!f) return;
    var ext = f.name.split('.').pop().toLowerCase();
    if(!RECEIPT_EXTS.includes(ext) || !RECEIPT_MIME.includes(f.type)){
      receiptErr.textContent='Invalid file type. Please use JPG, PNG, WEBP, or PDF.';
      receiptErr.style.display='block'; return;
    }
    if(f.size > MAX){
      receiptErr.textContent='File size must not exceed 5 MB.';
      receiptErr.style.display='block'; return;
    }
    try{ var dt=new DataTransfer(); dt.items.add(f); receiptInp.files=dt.files; }catch(ex){}
    showUploadPreview(f);
  });

  /* Clear button */
  document.getElementById('clearReceiptBtn').addEventListener('click', clearReceipt);

  /* ════════════════════════════════════════════════════════
     CARD 2 — Camera
  ════════════════════════════════════════════════════════ */
  function camEl(id){ return document.getElementById(id); }

  function setCamStatus(done){
    var st = document.getElementById('camStatus');
    st.className = 'pf-proof-status ' + (done ? 'complete' : 'pending');
    st.innerHTML = done
      ? '<i data-lucide="check-circle-2"></i> Capture Complete'
      : '<i data-lucide="circle-dashed"></i> Not Captured';
    lucide.createIcons({el:st});
  }

  function camReset(){
    if(_camStream){ _camStream.getTracks().forEach(function(t){ t.stop(); }); _camStream=null; }
    camEl('camIdle').style.display='';
    camEl('camUi').style.display='none';
    camEl('camReview').style.display='none';
    camEl('camErr').style.display='none';
  }

  function showCamPreview(file){
    var r = new FileReader();
    r.onload = function(ev){
      var thumb = document.getElementById('camThumb');
      thumb.className = 'pf-proof-card-prev-thumb';
      thumb.innerHTML = '<img src="'+ev.target.result+'" alt="live photo">';
      var prev = document.getElementById('camPreview');
      document.getElementById('camName').textContent = file.name;
      document.getElementById('camSize').textContent = (file.size/1024).toFixed(0) + ' KB';
      prev.classList.add('show');
      lucide.createIcons({el:prev});
    };
    r.readAsDataURL(file);
    setCamStatus(true);
    liveErr.style.display='none'; liveErr.textContent='';
    updateSubmitBtn();
  }

  function clearCam(){
    liveInp.value='';
    var prev = document.getElementById('camPreview');
    prev.classList.remove('show');
    document.getElementById('camThumb').innerHTML='';
    document.getElementById('camName').textContent='';
    document.getElementById('camSize').textContent='';
    camReset();
    setCamStatus(false);
    updateSubmitBtn();
  }

  window.proofCamOpen = function(){
    if(!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia){
      camEl('camIdle').style.display='none'; camEl('camErr').style.display='';
      lucide.createIcons({el:camEl('camErr')}); return;
    }
    navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:_camFacing}},audio:false})
      .then(function(stream){
        _camStream = stream;
        camEl('camVideo').srcObject = stream;
        camEl('camIdle').style.display='none';
        camEl('camUi').style.display='';
        lucide.createIcons({el:camEl('camUi')});
      })
      .catch(function(err){
        camEl('camIdle').style.display='none'; camEl('camErr').style.display='';
        lucide.createIcons({el:camEl('camErr')});
      });
  };

  window.proofCamFlip = function(){
    _camFacing = _camFacing==='environment' ? 'user' : 'environment';
    if(_camStream){ _camStream.getTracks().forEach(function(t){ t.stop(); }); _camStream=null; }
    proofCamOpen();
  };

  window.proofCamCapture = function(){
    var video=camEl('camVideo'), canvas=camEl('camCanvas');
    canvas.width=video.videoWidth; canvas.height=video.videoHeight;
    canvas.getContext('2d').drawImage(video,0,0);
    if(_camStream){ _camStream.getTracks().forEach(function(t){ t.stop(); }); _camStream=null; }
    camEl('camUi').style.display='none';
    camEl('camReview').style.display='';
    lucide.createIcons({el:camEl('camReview')});
  };

  window.proofCamRetake = function(){
    camEl('camReview').style.display='none';
    proofCamOpen();
  };

  window.proofCamUse = function(){
    var canvas = camEl('camCanvas');
    canvas.toBlob(function(blob){
      var ts   = new Date().toISOString().replace(/[:.]/g,'-').slice(0,19);
      var file = new File([blob], 'livephoto-'+ts+'.jpg', {type:'image/jpeg'});
      try{ var dt=new DataTransfer(); dt.items.add(file); liveInp.files=dt.files; }catch(ex){}
      camEl('camReview').style.display='none';
      showCamPreview(file);
    },'image/jpeg',0.92);
  };

  window.proofCamCancel = function(){ camReset(); };

  document.getElementById('clearCamBtn').addEventListener('click', clearCam);

  /* ════════════════════════════════════════════════════════
     FORM SUBMIT — double validation (JS + server)
  ════════════════════════════════════════════════════════ */
  document.getElementById('payForm').addEventListener('submit', function(e){
    receiptErr.style.display='none'; receiptErr.textContent='';
    liveErr.style.display='none';    liveErr.textContent='';
    proofErr.style.display='none';   proofErr.textContent='';

    var hasR = receiptInp.files && receiptInp.files.length > 0;
    var hasL = liveInp.files    && liveInp.files.length    > 0;

    if(!hasR && !hasL){
      proofErr.textContent = 'Both payment receipt and live payment photo are mandatory.';
      proofErr.style.display = 'block'; e.preventDefault(); return;
    }
    if(!hasR){
      receiptErr.textContent = 'Please upload the payment receipt.';
      receiptErr.style.display = 'block'; e.preventDefault(); return;
    }
    if(!hasL){
      liveErr.textContent = 'Please capture a live payment photo.';
      liveErr.style.display = 'block'; e.preventDefault(); return;
    }

    /* Size + type check on receipt */
    var rf = receiptInp.files[0];
    var rfExt = rf.name.split('.').pop().toLowerCase();
    if(!RECEIPT_EXTS.includes(rfExt) || !RECEIPT_MIME.includes(rf.type)){
      receiptErr.textContent='Invalid receipt file type.'; receiptErr.style.display='block'; e.preventDefault(); return;
    }
    if(rf.size > MAX){ receiptErr.textContent='Receipt must be under 5 MB.'; receiptErr.style.display='block'; e.preventDefault(); return; }

    /* Size + type check on live photo */
    var lf = liveInp.files[0];
    var lfExt = lf.name.split('.').pop().toLowerCase();
    if(!LIVE_EXTS.includes(lfExt) || !LIVE_MIME.includes(lf.type)){
      liveErr.textContent='Invalid live photo format.'; liveErr.style.display='block'; e.preventDefault(); return;
    }
    if(lf.size > MAX){ liveErr.textContent='Live photo must be under 5 MB.'; liveErr.style.display='block'; e.preventDefault(); return; }
  });

  /* Initial state */
  setUploadStatus(false);
  setCamStatus(false);
  updateSubmitBtn();
})();

/* ═══ User picker + context panel ══════════════════════ */
(function(){
  const input  = document.getElementById('payUserSearch');
  const drop   = document.getElementById('payUserDropdown');
  const hidInp = document.getElementById('payUserId');
  const panel  = document.getElementById('userContextPanel');

  function render(q){
    q=q.trim().toLowerCase();
    let list=q ? USERS_DATA.filter(u=>u.name.toLowerCase().includes(q)||u.email.toLowerCase().includes(q)||(u.pid&&u.pid.toLowerCase().includes(q))||u.role.toLowerCase().includes(q)) : USERS_DATA;
    list=list.slice(0,30);
    if(!list.length){ drop.innerHTML='<div class="pay-user-empty">No matching users found</div>'; return; }
    drop.innerHTML=list.map(u=>
      '<div class="pay-user-opt" data-id="'+u.id+'" data-label="'+escA(u.name+' · '+u.email)+'">' +
      '<span class="pay-user-opt-role '+u.role+'">'+u.role+'</span>'+
      '<div class="pay-user-opt-body">'+
        '<div class="pay-user-opt-name">'+escH(u.name)+'</div>'+
        '<div class="pay-user-opt-sub">'+escH(u.email)+'</div>'+
      '</div>'+
      '<span class="pay-user-opt-pid">'+escH(u.pid||'')+'</span></div>'
    ).join('');
    drop.querySelectorAll('.pay-user-opt').forEach(function(el){
      el.addEventListener('mousedown',function(ev){
        ev.preventDefault();
        hidInp.value=el.dataset.id; input.value=el.dataset.label;
        drop.classList.remove('open');
        showUserPanel(parseInt(el.dataset.id));
        if(typeof loadCompanyActivity==='function') loadCompanyActivity(parseInt(el.dataset.id));
        if(typeof updateSubmitBtn==='function') updateSubmitBtn();
      });
    });
  }

  function showUserPanel(uid){
    const u=USERS_DATA.find(function(x){ return x.id===uid; });
    if(!u){ panel.classList.remove('visible'); return; }
    const ps=USER_PAY_SUMS[uid]||{cnt:0,total:0,last_at:''};
    document.getElementById('upAvatar').textContent=u.name.charAt(0).toUpperCase();
    document.getElementById('upName').textContent=u.name;
    document.getElementById('upEmail').textContent=u.email;
    const roleEl=document.getElementById('upRole');
    roleEl.textContent=u.role.charAt(0).toUpperCase()+u.role.slice(1);
    roleEl.className='pf-up-role '+u.role;
    document.getElementById('upPayCount').textContent=ps.cnt;
    document.getElementById('upPayTotal').textContent=fmtAmt(ps.total);
    const credVal=u.role==='client'?u.tender_credits:u.bid_credits;
    const credLbl=u.role==='client'?'Tender Credits':'Bid Credits';
    document.getElementById('upCredits').textContent=credVal;
    document.getElementById('upCredLbl').textContent=credLbl;
    const planEl=document.getElementById('upPlan');
    if(u.plan_type==='premium'){
      planEl.textContent=u.prem_end ? 'Prem · '+new Date(u.prem_end).toLocaleDateString('en-IN',{day:'2-digit',month:'short'}) : 'Premium';
      planEl.style.color='#d4960a';
    } else { planEl.textContent='Free'; planEl.style.color=''; }
    panel.classList.add('visible');
  }

  input.addEventListener('focus',function(){ render(input.value); drop.classList.add('open'); });
  input.addEventListener('input',function(){
    hidInp.value=''; panel.classList.remove('visible');
    render(input.value); drop.classList.add('open');
    if(!input.value.trim() && typeof closeCaDrawer==='function') closeCaDrawer();
  });
  input.addEventListener('blur',function(){ setTimeout(function(){ drop.classList.remove('open'); },150); });

  <?php if ($prefillUser): ?>
  showUserPanel(<?= (int)$prefillUser['id'] ?>);
  setTimeout(function(){ if(typeof loadCompanyActivity==='function') loadCompanyActivity(<?= (int)$prefillUser['id'] ?>); }, 100);
  <?php endif; ?>
})();

/* ═══ Payment details drawer ═══════════════════════════ */
function openDrawer(payId){
  const p=PAYMENT_ROWS.find(function(r){ return r.id===payId; });
  if(!p) return;
  document.getElementById('drawerRef').textContent       = p.ref||('ID #'+p.id);
  document.getElementById('drawerAmt').textContent       = fmtAmt(p.amount);
  document.getElementById('drawerType').textContent      = p.typeLbl;
  document.getElementById('drawerMethod').textContent    = p.method.toUpperCase();
  document.getElementById('drawerTxnRef').textContent    = p.ref||'—';
  document.getElementById('drawerDate').textContent      = fmtDate(p.date);
  document.getElementById('drawerUserName').textContent  = p.name;
  document.getElementById('drawerUserEmail').textContent = p.email;
  document.getElementById('drawerUserRole').textContent  = p.role.charAt(0).toUpperCase()+p.role.slice(1)+' · '+p.pid;
  const noteRow=document.getElementById('drawerNoteRow');
  if(p.note){ document.getElementById('drawerNote').textContent=p.note; noteRow.style.display=''; }
  else { noteRow.style.display='none'; }
  const ra=document.getElementById('drawerReceiptArea');
  if(p.receipt){
    const url=APP_URL_JS+'/uploads/'+p.receipt;
    const isImg=/\.(jpg|jpeg|png|webp)$/i.test(p.receipt);
    if(isImg){
      ra.innerHTML='<img src="'+url+'" class="pf-dr-receipt-img">'+
        '<div class="pf-dr-rec-acts">'+
          '<a href="'+url+'" target="_blank" class="pf-dr-act view"><i data-lucide="external-link"></i> View Full Size</a>'+
          '<a href="'+url+'" download class="pf-dr-act dl"><i data-lucide="download"></i> Download</a>'+
        '</div>';
    } else {
      ra.innerHTML='<div class="pf-dr-pdf"><i data-lucide="file-text"></i><span>PDF Receipt</span></div>'+
        '<div class="pf-dr-rec-acts">'+
          '<a href="'+url+'" target="_blank" class="pf-dr-act view"><i data-lucide="external-link"></i> Open PDF</a>'+
          '<a href="'+url+'" download class="pf-dr-act dl"><i data-lucide="download"></i> Download</a>'+
        '</div>';
    }
    lucide.createIcons({el:ra});
  } else {
    ra.innerHTML='<div class="pf-no-rec-note">No receipt was attached to this payment.</div>';
  }
  document.getElementById('drawerOverlay').classList.add('open');
  document.getElementById('payDrawer').classList.add('open');
  document.body.style.overflow='hidden';
}

function closeDrawer(){
  document.getElementById('drawerOverlay').classList.remove('open');
  document.getElementById('payDrawer').classList.remove('open');
  document.body.style.overflow='';
}

document.addEventListener('keydown',function(e){
  if(e.key==='Escape'){
    closeDrawer();
    if(typeof closeCaDrawer==='function') closeCaDrawer();
  }
});

/* Company Activity slide-over — overlay + close button */
(function(){
  var overlay   = document.getElementById('caOverlay');
  var closeBtn  = document.getElementById('caDrawerClose');
  if(overlay)  overlay.addEventListener('click',  function(){ if(typeof closeCaDrawer==='function') closeCaDrawer(); });
  if(closeBtn) closeBtn.addEventListener('click', function(){ if(typeof closeCaDrawer==='function') closeCaDrawer(); });
  if(typeof lucide!=='undefined') lucide.createIcons({el: document.getElementById('caDrawer')});
})();

/* ═══ Bulk selection ═══════════════════════════════════ */
function toggleSelectAll(cb){
  document.querySelectorAll('.pf-row-check').forEach(function(c){ c.checked=cb.checked; });
  updateBulkBar();
}
function updateBulkBar(){
  const sel=document.querySelectorAll('.pf-row-check:checked');
  const bar=document.getElementById('bulkBar');
  const n=sel.length;
  document.getElementById('bulkCount').textContent=n;
  document.getElementById('bulkPlural').textContent=n===1?'':'s';
  bar.classList.toggle('visible',n>0);
}
document.addEventListener('change',function(e){
  if(e.target.classList.contains('pf-row-check')){
    updateBulkBar();
    const all=document.querySelectorAll('.pf-row-check');
    const checked=document.querySelectorAll('.pf-row-check:checked');
    const sa=document.getElementById('selectAll');
    if(sa) sa.indeterminate=(checked.length>0&&checked.length<all.length), sa.checked=(checked.length===all.length&&all.length>0);
  }
});
function clearSelection(){
  document.querySelectorAll('.pf-row-check').forEach(function(c){ c.checked=false; });
  const sa=document.getElementById('selectAll'); if(sa){ sa.checked=false; sa.indeterminate=false; }
  updateBulkBar();
}
function getSelectedIds(){
  return Array.from(document.querySelectorAll('.pf-row-check:checked')).map(function(c){ return parseInt(c.value); });
}
function getExportRows(){
  const ids=getSelectedIds();
  return ids.length ? PAYMENT_ROWS.filter(function(r){ return ids.includes(r.id); }) : PAYMENT_ROWS;
}
function exportSelectedCSV(){ exportCSV(); }
function exportCSV(){
  const rows2=getExportRows();
  const hdr=['ID','User','Email','Role','Payment Type','Amount (INR)','Method','Reference','Note','Date'];
  const csv=[hdr.join(',')].concat(rows2.map(function(r){
    function q(s){ return '"'+(String(s||'').replace(/"/g,'""'))+'"'; }
    return [r.id,q(r.name),q(r.email),r.role,q(r.typeLbl),r.amount,r.method,q(r.ref),q(r.note),r.date.split(' ')[0]].join(',');
  })).join('\n');
  const blob=new Blob([csv],{type:'text/csv;charset=utf-8;'});
  const a=document.createElement('a'); a.href=URL.createObjectURL(blob);
  a.download='payments_'+new Date().toISOString().slice(0,10)+'.csv'; a.click();
  URL.revokeObjectURL(a.href);
}
function printSelected(){
  const rows2=getExportRows();
  const trs=rows2.map(function(r){
    return '<tr><td>'+r.id+'</td><td>'+escH(r.name)+'</td><td>'+escH(r.email)+'</td><td>'+escH(r.role)+'</td>'+
      '<td>'+escH(r.typeLbl)+'</td><td>₹'+Number(r.amount).toLocaleString('en-IN')+'</td>'+
      '<td>'+escH(r.method)+'</td><td>'+escH(r.ref||'—')+'</td><td>'+r.date.split(' ')[0]+'</td></tr>';
  }).join('');
  const html='<html><head><title>Payment Records — GooseDock</title><style>'+
    'body{font-family:Arial,sans-serif;font-size:11px;padding:16px}'+
    'h2{color:#2c6a54;margin-bottom:12px}'+
    'table{border-collapse:collapse;width:100%}'+
    'th{background:#2c6a54;color:#fff;padding:6px 8px;text-align:left;font-size:10px;letter-spacing:.5px;text-transform:uppercase}'+
    'td{padding:5px 8px;border-bottom:1px solid #eee}'+
    'tr:nth-child(even)td{background:#f9f9f9}'+
    '</style></head><body>'+
    '<h2>GooseDock — Payment Records ('+rows2.length+')</h2>'+
    '<p style="color:#888;font-size:10px;margin-bottom:12px">Exported '+new Date().toLocaleDateString('en-IN')+'</p>'+
    '<table><thead><tr><th>ID</th><th>User</th><th>Email</th><th>Role</th><th>Type</th><th>Amount</th><th>Method</th><th>Reference</th><th>Date</th></tr></thead>'+
    '<tbody>'+trs+'</tbody></table></body></html>';
  const w=window.open('','_blank','width=1000,height=700');
  w.document.write(html); w.document.close(); w.onload=function(){ w.print(); };
}
function downloadReceipts(){
  const ids=getSelectedIds();
  const rows2=(ids.length ? PAYMENT_ROWS.filter(function(r){ return ids.includes(r.id)&&r.receipt; }) : PAYMENT_ROWS.filter(function(r){ return r.receipt; }));
  if(!rows2.length){ alert('No receipts available for the selected payments.'); return; }
  rows2.forEach(function(r,i){
    setTimeout(function(){
      const a=document.createElement('a');
      a.href=APP_URL_JS+'/uploads/'+r.receipt;
      a.download='receipt_payment_'+r.id+'.'+r.receipt.split('.').pop();
      a.click();
    },i*350);
  });
}

/* ═══ Company Activity Panel ════════════════════════════ */
(function(){
  var _activeUid = null;
  var _activeData = null;

  var TYPE_META = {
    tender_overage:  { title:'Tender Overage Paid',           icon:'file-text',      clr:'green' },
    revision_fee:    { title:'Revision Fee Paid',              icon:'edit-3',         clr:'green' },
    bid_pack:        { title:'Bid Pack Purchased',             icon:'coins',          clr:'coral' },
    premium_monthly: { title:'Premium Subscription (Monthly)', icon:'star',           clr:'gold'  },
    premium_annual:  { title:'Premium Subscription (Annual)',  icon:'star',           clr:'gold'  },
    backout_fine:    { title:'Backout Fine Charged',           icon:'alert-triangle', clr:'red'   },
    vendor_listing:  { title:'Vendor Listing Fee Paid',        icon:'store',          clr:'coral' },
    commission:      { title:'Commission on Deal',             icon:'percent',        clr:'green' },
    other:           { title:'Manual Payment',                 icon:'receipt',        clr:'green' },
  };

  function fmtShort(d){
    if(!d) return '—';
    var dt=new Date(d.replace(' ','T'));
    return dt.toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'});
  }
  function fmtFull(d){
    if(!d) return '—';
    var dt=new Date(d.replace(' ','T'));
    return dt.toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'})+
           ' at '+dt.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'});
  }
  function fmtCurr(n){ return '₹'+Number(n).toLocaleString('en-IN'); }

  /* ── open / close the slide-over ── */
  window.openCaDrawer = function(){
    document.getElementById('caDrawer').classList.add('open');
    document.getElementById('caOverlay').classList.add('open');
    document.body.style.overflow='hidden';
  };
  window.closeCaDrawer = function(){
    document.getElementById('caDrawer').classList.remove('open');
    document.getElementById('caOverlay').classList.remove('open');
    document.body.style.overflow='';
  };

  function setLoading(){
    openCaDrawer();
    document.getElementById('caSummary').innerHTML='';
    document.getElementById('caLoading').style.display='flex';
    document.getElementById('caTimeline').innerHTML='';
    document.getElementById('caNoData').style.display='none';
    document.getElementById('caTlCount').textContent='';
    document.getElementById('caLiveDot').className='pf-ca-live-dot';
    document.getElementById('caHdSub').textContent='Loading financial history…';
  }

  function renderSummary(data){
    var u=data.user, s=data.summary;
    var isPrem=u.plan_type==='premium';
    var premEnd=u.prem_end ? new Date(u.prem_end.replace(' ','T')) : null;
    var premActive=isPrem&&(!premEnd||premEnd>new Date());
    var planBadge;
    if(isPrem&&premActive){
      planBadge='<span class="pf-ca-plan-badge premium"><i data-lucide="star"></i> Premium Active</span>'+
                (premEnd?'<span class="pf-ca-prem-exp"> · expires '+fmtShort(u.prem_end)+'</span>':'');
    } else if(isPrem&&!premActive){
      planBadge='<span class="pf-ca-plan-badge free"><i data-lucide="clock"></i> Expired Premium</span>';
    } else {
      planBadge='<span class="pf-ca-plan-badge free">Free Plan</span>';
    }
    var credLbl=u.role==='client'?'Tender Credits':'Bid Credits';
    var credVal=u.role==='client'?u.tender_credits:u.bid_credits;
    var roleLabel=u.role.charAt(0).toUpperCase()+u.role.slice(1);
    var pendStat=s.pending_commission>0
      ? '<div class="pf-ca-stat gold"><div class="pf-ca-stat-val">'+fmtCurr(s.pending_commission)+'</div><div class="pf-ca-stat-lbl">Pending Commission</div></div>'
      : '<div class="pf-ca-stat muted"><div class="pf-ca-stat-val">'+(s.last_payment_at?fmtShort(s.last_payment_at):'—')+'</div><div class="pf-ca-stat-lbl">Last Payment</div></div>';

    document.getElementById('caSummary').innerHTML=
      '<div class="pf-ca-co-hdr">'+
        '<div class="pf-ca-co-avatar">'+escH(u.display.charAt(0).toUpperCase())+'</div>'+
        '<div class="pf-ca-co-info">'+
          '<div class="pf-ca-co-name">'+escH(u.display)+'</div>'+
          '<div class="pf-ca-co-email">'+escH(u.email)+'</div>'+
        '</div>'+
        '<div class="pf-ca-co-chip"><span class="pf-role-chip '+u.role+'">'+escH(roleLabel)+'</span></div>'+
      '</div>'+
      '<div class="pf-ca-stats">'+
        '<div class="pf-ca-stat coral"><div class="pf-ca-stat-val">'+fmtCurr(s.lifetime_total)+'</div><div class="pf-ca-stat-lbl">Lifetime Payments</div></div>'+
        '<div class="pf-ca-stat"><div class="pf-ca-stat-val">'+s.payment_count+'</div><div class="pf-ca-stat-lbl">Transactions</div></div>'+
        '<div class="pf-ca-stat'+(credVal>0?'':' muted')+'"><div class="pf-ca-stat-val">'+credVal+'</div><div class="pf-ca-stat-lbl">'+escH(credLbl)+'</div></div>'+
        pendStat+
      '</div>'+
      '<div class="pf-ca-plan-row"><span class="pf-ca-plan-label">Current Plan:</span>'+planBadge+'</div>';
    if(typeof lucide!=='undefined') lucide.createIcons({el:document.getElementById('caSummary')});
  }

  function renderTimeline(timeline){
    var countEl=document.getElementById('caTlCount');
    countEl.textContent=timeline.length+' record'+(timeline.length!==1?'s':'');
    var tlEl=document.getElementById('caTimeline');
    if(!timeline.length){
      tlEl.innerHTML='';
      document.getElementById('caNoData').style.display='block';
      return;
    }
    document.getElementById('caNoData').style.display='none';
    /* Index payments by id so onclick can look them up safely */
    window._caTlMap={};
    for(var k=0;k<timeline.length;k++) window._caTlMap[timeline[k].id]=timeline[k];

    var html='<div class="pf-ca-tl">';
    for(var i=0;i<timeline.length;i++){
      var p=timeline[i];
      var meta=TYPE_META[p.type]||{title:p.typeLbl,icon:'receipt',clr:'green'};
      var isLast=(i===timeline.length-1);
      var recHtml=p.receipt
        ? '<a href="'+APP_URL_JS+'/uploads/'+escA(p.receipt)+'" target="_blank" class="pf-ca-tl-chip rec"><i data-lucide="paperclip"></i> Receipt</a>'
        : '';
      html+=
        '<div class="pf-ca-tl-item">'+
          '<div class="pf-ca-tl-spine">'+
            '<div class="pf-ca-tl-ico '+meta.clr+'"><i data-lucide="'+meta.icon+'"></i></div>'+
            (!isLast?'<div class="pf-ca-tl-vline"></div>':'')+
          '</div>'+
          '<div class="pf-ca-tl-body">'+
            '<div class="pf-ca-tl-r1">'+
              '<div class="pf-ca-tl-ttl">'+escH(meta.title)+'</div>'+
              '<div class="pf-ca-tl-amt">'+fmtCurr(p.amount)+'</div>'+
            '</div>'+
            '<div class="pf-ca-tl-r2">'+
              '<span class="pf-ca-tl-chip ok"><i data-lucide="check-circle-2"></i> Confirmed</span>'+
              '<span class="pf-ca-tl-chip met">'+escH(p.method.toUpperCase())+'</span>'+
              recHtml+
              '<button type="button" class="pf-ca-tl-view" onclick="openDrawerCa('+p.id+')"><i data-lucide="panel-right"></i> Details</button>'+
            '</div>'+
            '<div class="pf-ca-tl-r3">'+
              '<span class="pf-ca-tl-date">'+escH(fmtFull(p.date))+'</span>'+
              (p.ref?'<span class="pf-ca-tl-ref">#'+escH(p.ref)+'</span>':'')+
              (p.confirmedBy?'<span class="pf-ca-tl-admin">by '+escH(p.confirmedBy)+'</span>':'')+
            '</div>'+
          '</div>'+
        '</div>';
    }
    html+='</div>';
    tlEl.innerHTML=html;
    if(typeof lucide!=='undefined') lucide.createIcons({el:tlEl});
  }

  window.loadCompanyActivity=function(uid){
    openCaDrawer();
    if(_activeUid===uid && _activeData){
      /* cached — just refresh header text and re-open */
      document.getElementById('caHdSub').textContent='Financial history for '+_activeData.user.display;
      document.getElementById('caLiveDot').className='pf-ca-live-dot active';
      return;
    }
    _activeUid=uid; _activeData=null; window._activeData=null;
    setLoading();
    fetch(APP_URL_JS+'/admin/payments.php?action=company_history&uid='+uid)
      .then(function(r){ return r.json(); })
      .then(function(data){
        if(data.error){ console.error('company_history error:',data.error); return; }
        _activeData=data; window._activeData=data;
        renderSummary(data);
        document.getElementById('caLoading').style.display='none';
        document.getElementById('caLiveDot').className='pf-ca-live-dot active';
        document.getElementById('caHdSub').textContent='Financial history for '+data.user.display;
        renderTimeline(data.timeline);
      })
      .catch(function(err){ console.error('loadCompanyActivity failed',err); document.getElementById('caLoading').style.display='none'; });
  };
})();

/* Opens payment drawer from company activity timeline (looks up by id from indexed map) */
function openDrawerCa(pid){
  var p=(window._caTlMap&&window._caTlMap[pid])||null;
  if(!p) return;
  var u=(window._activeData&&window._activeData.user)||null;
  document.getElementById('drawerRef').textContent       = p.ref||('ID #'+p.id);
  document.getElementById('drawerAmt').textContent       = fmtAmt(p.amount);
  document.getElementById('drawerType').textContent      = p.typeLbl;
  document.getElementById('drawerMethod').textContent    = p.method.toUpperCase();
  document.getElementById('drawerTxnRef').textContent    = p.ref||'—';
  document.getElementById('drawerDate').textContent      = fmtDate(p.date);
  document.getElementById('drawerUserName').textContent  = u?u.name:'—';
  document.getElementById('drawerUserEmail').textContent = u?u.email:'—';
  document.getElementById('drawerUserRole').textContent  = u?(u.role.charAt(0).toUpperCase()+u.role.slice(1)+' · '+u.public_id):'—';
  var noteRow=document.getElementById('drawerNoteRow');
  if(p.note){ document.getElementById('drawerNote').textContent=p.note; noteRow.style.display=''; }
  else { noteRow.style.display='none'; }
  var ra=document.getElementById('drawerReceiptArea');
  if(p.receipt){
    var url=APP_URL_JS+'/uploads/'+p.receipt;
    var isImg=/\.(jpg|jpeg|png|webp)$/i.test(p.receipt);
    if(isImg){
      ra.innerHTML='<img src="'+url+'" class="pf-dr-receipt-img">'+
        '<div class="pf-dr-rec-acts">'+
          '<a href="'+url+'" target="_blank" class="pf-dr-act view"><i data-lucide="external-link"></i> View Full Size</a>'+
          '<a href="'+url+'" download class="pf-dr-act dl"><i data-lucide="download"></i> Download</a>'+
        '</div>';
    } else {
      ra.innerHTML='<div class="pf-dr-pdf"><i data-lucide="file-text"></i><span>PDF Receipt</span></div>'+
        '<div class="pf-dr-rec-acts">'+
          '<a href="'+url+'" target="_blank" class="pf-dr-act view"><i data-lucide="external-link"></i> Open PDF</a>'+
          '<a href="'+url+'" download class="pf-dr-act dl"><i data-lucide="download"></i> Download</a>'+
        '</div>';
    }
    lucide.createIcons({el:ra});
  } else {
    ra.innerHTML='<div class="pf-no-rec-note">No receipt was attached to this payment.</div>';
  }
  document.getElementById('drawerOverlay').classList.add('open');
  document.getElementById('payDrawer').classList.add('open');
  document.body.style.overflow='hidden';
}

/* ═══ Init icons ═══════════════════════════════════════ */
if(typeof lucide!=='undefined') lucide.createIcons();
</script>
</body>
</html>
