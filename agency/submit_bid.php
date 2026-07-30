<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';
require_once __DIR__ . '/../config/mailer.php';   // defines sendMail() used on bid submit

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Load tender ───────────────────────────────────────────── */
$tenderId = (int)($_GET['tender_id'] ?? 0);
if (!$tenderId) {
    setFlash('danger', 'Invalid tender.');
    redirect('agency/browse_tenders.php');
}

$stmt = $db->prepare(
    "SELECT t.id, t.client_id, t.public_id, t.title, t.security_type, t.tender_type,
            t.location, t.city, t.state, t.pincode, t.num_guards, t.shift_type,
            t.duty_type, t.duty_start_time, t.duty_end_time,
            t.special_req, t.value_min, t.value_max, t.start_date,
            t.duration_months, t.deadline, t.deadline_datetime, t.payment_terms,
            t.is_high_ticket, t.status, t.created_at
     FROM tenders t
     WHERE t.id = ? AND t.status IN ('live', 'accepted')"
);
$stmt->execute([$tenderId]);
$tender = $stmt->fetch();

if (!$tender) {
    setFlash('danger', 'Tender not found or no longer active.');
    redirect('agency/browse_tenders.php');
}

/* ── Block free agencies from high-ticket ──────────────────── */
if ($tender['is_high_ticket'] && !$isPrem) {
    setFlash('warning', 'This is a high-ticket tender — only Premium agencies can view and bid on it.');
    redirect('agency/browse_tenders.php');
}

/* ── Check existing active (non-withdrawn) bid ─────────────── */
$existing = $db->prepare(
    "SELECT * FROM bids WHERE tender_id = ? AND agency_id = ? AND status != 'withdrawn' ORDER BY id DESC LIMIT 1"
);
$existing->execute([$tenderId, $uid]);
$existing = $existing->fetch();

/* ── Prior withdrawn bid? (used for re-bid UI labels and flash messages) ── */
$_wdChk = $db->prepare("SELECT 1 FROM bids WHERE tender_id = ? AND agency_id = ? AND status = 'withdrawn' LIMIT 1");
$_wdChk->execute([$tenderId, $uid]);
$hasWithdrawnBid = (bool)$_wdChk->fetchColumn();

/* ── Bid-limit gate (applies only when submitting a new bid, not editing) ── */
if (!$existing && !checkBidLimit($uid)) {
    setFlash('danger', 'You\'ve reached your bid limit for this month. <a href="' . APP_URL . '/agency/buy_credits.php">Buy more credits →</a>');
    redirect('agency/browse_tenders.php');
}

/* ── Handle POST ───────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $quotedPrice       = (float) ($_POST['quoted_price']       ?? 0);
    $numGuards         = (int)   ($tender['num_guards']        ?? 1);   // use client's requirement
    $startDate         = trim(   $_POST['start_date']          ?? '');
    $shiftCoverage     = '';
    $terms             = '';
    $contactPref       = 'whatsapp';
    $bidNote           = '';
    // Checkbox: present + value=1 means GST is added on top; missing means unchecked
    $bidGstInclusive   = (isset($_POST['bid_gst_inclusive']) && (int)$_POST['bid_gst_inclusive'] === 1) ? 1 : 0;

    $errors = [];
    if ($quotedPrice <= 0) $errors[] = 'Quoted price is required.';
    if (empty($startDate)) $errors[] = 'Proposed start date is required.';

    if ($errors) {
        setFlash('danger', implode(' ', $errors));
        redirect('agency/submit_bid.php?tender_id=' . $tenderId);
    }

    // Document upload
    $docPath = $existing['documents'] ?? null;
    if (!empty($_FILES['document']['name'])) {
        if (
            $_FILES['document']['error'] === UPLOAD_ERR_OK &&
            $_FILES['document']['size'] <= UPLOAD_MAX_MB * 1024 * 1024
        ) {
            $ext = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, UPLOAD_ALLOWED, true)) {
                $dir = UPLOAD_DIR . 'bids/';
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $fname = bin2hex(random_bytes(16)) . '.' . $ext;
                if (move_uploaded_file($_FILES['document']['tmp_name'], $dir . $fname)) {
                    $docPath = 'bids/' . $fname;
                }
            }
        }
    }

    // Self-heal optional bid columns (contact_preference, bid_note, gst_inclusive)
    // in case the production DB predates them — otherwise the writes below 500.
    ensureBidColumns();

    if ($existing) {
        $db->prepare(
            "UPDATE bids SET quoted_price=?,num_guards=?,start_date=?,shift_coverage=?,
             terms=?,contact_preference=?,bid_note=?,documents=?,gst_inclusive=?,updated_at=NOW()
             WHERE id=?"
        )->execute([
            $quotedPrice, $numGuards, $startDate, $shiftCoverage,
            $terms, $contactPref, $bidNote ?: null, $docPath, $bidGstInclusive,
            $existing['id'],
        ]);
        setFlash('success', 'Bid updated successfully.');
    } else {
        // A prior withdrawn bid for this (tender, agency) still occupies the
        // uq_bid_agency_tender unique key. Re-bidding must REACTIVATE that row,
        // not INSERT a duplicate (which 500s with a 1062 constraint violation).
        $wd = $db->prepare("SELECT id FROM bids WHERE tender_id=? AND agency_id=? AND status='withdrawn' ORDER BY id DESC LIMIT 1");
        $wd->execute([$tenderId, $uid]);
        $wdId = (int)$wd->fetchColumn();

        if ($wdId) {
            $db->prepare(
                "UPDATE bids SET quoted_price=?,num_guards=?,start_date=?,shift_coverage=?,
                 terms=?,contact_preference=?,bid_note=?,documents=?,gst_inclusive=?,
                 status='submitted',updated_at=NOW()
                 WHERE id=?"
            )->execute([
                $quotedPrice, $numGuards, $startDate, $shiftCoverage,
                $terms, $contactPref, $bidNote ?: null, $docPath, $bidGstInclusive,
                $wdId,
            ]);
            $newBidId = $wdId;
        } else {
            $db->prepare(
                "INSERT INTO bids
                   (tender_id,agency_id,quoted_price,num_guards,start_date,shift_coverage,
                    terms,contact_preference,bid_note,documents,gst_inclusive,status)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,'submitted')"
            )->execute([
                $tenderId, $uid, $quotedPrice, $numGuards, $startDate, $shiftCoverage,
                $terms, $contactPref, $bidNote ?: null, $docPath, $bidGstInclusive,
            ]);
            $newBidId = (int)$db->lastInsertId();
        }
        require_once __DIR__ . '/../config/public_ids.php';
        ensurePublicId('bids', $newBidId);

        /* Permanently consume one bid from the agency's bucket (free monthly slot,
         * then purchased credits). Withdrawals never refund — a re-bid spends again.
         * Reached only on a NEW bid or a re-bid; edits take the $existing branch above. */
        consumeBid($uid);

        /* Track total bids ever placed (all-time analytics counter). */
        try {
            $db->prepare("UPDATE users SET bids_consumed = COALESCE(bids_consumed,0) + 1 WHERE id=?")->execute([$uid]);
        } catch (Throwable $e) {}

        // Anonymous notification to client
        $clientId = $tender['client_id'];
        $anon     = 'Agency #' . strtoupper(substr(dechex($uid * 9834), 0, 4));
        $db->prepare(
            "INSERT INTO notifications (user_id,message,type,link) VALUES (?,?,?,?)"
        )->execute([
            $clientId,
            'New bid received for "' . addslashes($tender['title']) . '" from ' . $anon . '.',
            'bid_received',
            APP_URL . '/client/view_bids.php?tender_id=' . $tenderId,
        ]);

        $clientEmail = $db->prepare("SELECT email FROM users WHERE id = ?");
        $clientEmail->execute([$clientId]);
        $clientEmail = $clientEmail->fetchColumn();
        $titleEsc    = htmlspecialchars($tender['title'], ENT_QUOTES, 'UTF-8');
        sendMail(
            (string)$clientEmail,
            'New Bid Received — GooseDock',
            "<p>A new anonymous bid has been received for your tender <strong>{$titleEsc}</strong>.</p>
             <p><a href='" . APP_URL . "/client/view_bids.php?tender_id={$tenderId}'>View Bids →</a></p>"
        );

        setFlash('success', $hasWithdrawnBid
            ? 'Bid re-submitted! The client will review it anonymously.'
            : 'Bid submitted! The client will review it anonymously.');
    }
    redirect('agency/my_bids.php');
}

$flash    = getFlash();
$isEdit   = (bool)$existing;
$daysLeft = daysUntilDeadline($tender['deadline']);
$activeNav = 'browse_tenders';

$dutyIconMap = ['day'=>'sun','night'=>'moon','both'=>'clock'];
$dutyLabel   = ucfirst($tender['duty_type'] ?? $tender['shift_type'] ?? 'day');
$dutyIcon    = $dutyIconMap[$tender['duty_type'] ?? ''] ?? 'clock';
$timeRange   = '';
if (!empty($tender['duty_start_time']) && !empty($tender['duty_end_time'])) {
    $timeRange = date('g:i A', strtotime($tender['duty_start_time'])) . ' – ' . date('g:i A', strtotime($tender['duty_end_time']));
}

$contactOptions = [
    'whatsapp' => ['icon' => '💬', 'label' => 'WhatsApp',  'hint' => 'Client contacts you via WhatsApp'],
    'call'     => ['icon' => '📞', 'label' => 'Phone Call', 'hint' => 'Client calls you directly'],
    'email'    => ['icon' => '✉️', 'label' => 'Email',      'hint' => 'Client emails you'],
];
$savedContact = $existing['contact_preference'] ?? 'whatsapp';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isEdit ? 'Edit Bid' : 'Submit Bid' ?> — GooseDock</title>
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    @keyframes spin { to { transform:rotate(360deg); } }
    .sr-only { position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0; }

    /* ── Compact tender strip (sage band header style) ── */
    .bid-strip{
      background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
      color:#fffbf2;
      border:1px solid #1f5742;
      border-bottom:3px solid #c0654a;
      padding:12px 18px;
      margin-bottom:14px;
      display:flex;align-items:center;gap:18px;flex-wrap:wrap;
    }
    .bid-strip-title{
      display:flex;flex-direction:column;gap:2px;min-width:0;
      flex:0 1 auto;max-width:300px;
    }
    .bid-strip-kicker{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.55rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
      color:#FFD79E;
    }
    .bid-strip-name{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:1.1rem;font-weight:900;color:#fffbf2;
      line-height:1.2;letter-spacing:-.3px;
      white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
      max-width:100%;
    }
    .bid-strip-tiles{
      flex:1;
      display:flex;align-items:center;
      justify-content:space-between;
      gap:18px;flex-wrap:wrap;
    }
    .bid-strip-tile{
      display:flex;flex-direction:column;gap:1px;min-width:0;
    }
    .bid-strip-lbl{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.55rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;
      color:rgba(255,251,242,.55);
    }
    .bid-strip-val{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.86rem;font-weight:800;color:#fffbf2;letter-spacing:-.2px;
      white-space:nowrap;
    }
    .bid-strip-val.budget{color:#FFD79E}

    /* Budget value row: ₹total + breakdown mini-table side-by-side */
    .bid-strip-budget-row{
      display:flex;align-items:center;gap:12px;
      margin-top:1px;
    }
    .bid-strip-splits{
      display:inline-flex;flex-direction:column;
      border:1px solid rgba(255,255,255,.18);
      background:rgba(0,0,0,.22);
      box-shadow:inset 0 1px 0 rgba(255,255,255,.06),0 2px 6px rgba(0,0,0,.15);
    }
    .bid-strip-split-cell{
      display:flex;flex-direction:row;align-items:baseline;
      padding:3px 11px;gap:10px;
      border-bottom:1px solid rgba(255,255,255,.14);
    }
    .bid-strip-split-cell:last-child{border-bottom:none}
    .bid-strip-split-cell-lbl{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.5rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;
      color:rgba(255,251,242,.55);line-height:1.2;
      min-width:60px;
    }
    .bid-strip-split-cell-val{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.72rem;font-weight:800;color:rgba(255,217,158,.92);
      letter-spacing:-.1px;white-space:nowrap;line-height:1.2;
      flex:1;text-align:right;
    }
    .bid-strip-split-cell.extra{
      background:linear-gradient(90deg,rgba(192,101,74,.3),rgba(192,101,74,.18));
      border-left:2px solid #c0654a;
    }
    .bid-strip-split-cell.extra .bid-strip-split-cell-lbl{color:rgba(255,251,242,.7)}
    .bid-strip-split-cell.extra .bid-strip-split-cell-val{color:#FFD79E}
    .bid-strip-deadline{
      display:inline-flex;align-items:center;gap:6px;
      padding:5px 12px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
      border:1.5px solid;
    }
    .bid-strip-deadline i{width:11px;height:11px}

    /* ── GST inline indicator ── */
    .bid-gst{
      display:flex;align-items:center;gap:10px;
      padding:9px 14px;margin-bottom:14px;
      border:1px solid;border-left:3px solid;
      font-family:'Inter',sans-serif;
    }
    .bid-gst-lbl{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.68rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;
    }
    .bid-gst-sub{font-size:.78rem;color:#3d2e26;margin-left:2px}
    .bid-gst i{width:15px;height:15px;flex-shrink:0}

    /* ── Form grid: Quote + Schedule side-by-side ── */
    .bid-grid{
      display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px;
    }
    @media(max-width:640px){.bid-grid{grid-template-columns:1fr}}
    .bid-panel{
      background:#fff;
      border:1px solid rgba(26,20,20,.10);
      padding:14px 16px;
    }
    .bid-panel-hdr{
      display:flex;align-items:center;gap:8px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;
      color:#2c6a54;
      margin-bottom:10px;padding-bottom:8px;
      border-bottom:1px dashed rgba(44,106,84,.18);
    }
    .bid-panel-hdr i{width:13px;height:13px;color:#c0654a}
    .bid-panel .form-control{margin-bottom:6px}
    .bid-hint{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:700;letter-spacing:.4px;
      color:rgba(26,20,20,.55);
      padding:6px 0 0;
    }
    .bid-hint strong{color:#2c6a54}

    /* ── Budget breakdown table (inline in Quote panel) ── */
    .bid-bd{
      margin-top:10px;
      border:1px solid rgba(44,106,84,.14);
      background:#fff;
      font-family:'Plus Jakarta Sans',sans-serif;
    }
    .bid-bd-row{
      display:flex;align-items:center;justify-content:space-between;
      padding:7px 11px;
      border-bottom:1px dashed rgba(44,106,84,.16);
    }
    .bid-bd-row:last-child{border-bottom:none}
    .bid-bd-lbl{font-size:.7rem;font-weight:700;color:#1a1414;letter-spacing:.2px}
    .bid-bd-sub{font-size:.56rem;font-weight:600;color:rgba(26,20,20,.5);margin-left:4px;letter-spacing:.4px;text-transform:uppercase}
    .bid-bd-val{font-size:.82rem;font-weight:800;color:#2c6a54;letter-spacing:-.1px}
    .bid-bd-total{
      background:linear-gradient(180deg,rgba(192,101,74,.12),rgba(192,101,74,.05));
      border-top:2px solid #c0654a;
      padding:9px 11px;
    }
    .bid-bd-total .bid-bd-lbl{font-size:.74rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase}
    .bid-bd-total .bid-bd-val{color:#c0654a;font-size:.95rem}
    .bid-bd-row.bid-bd-comm .bid-bd-val{color:#c0654a}
    .bid-bd-row.bid-bd-comm .bid-bd-lbl::before{content:'+ ';color:rgba(192,101,74,.7);font-weight:900;margin-right:1px}

    /* ── Merged Bid panel (Quote + Start Date + Breakdown in one card) ── */
    .bid-merged{padding:0 !important;overflow:hidden}
    .bid-merged-inputs{
      display:grid;grid-template-columns:1fr 1fr;gap:0;
    }
    .bid-merged-field{
      padding:14px 18px;
      border-right:1px solid rgba(26,20,20,.08);
    }
    .bid-merged-field:last-child{border-right:none}
    .bid-merged-hdr{
      display:flex;align-items:center;gap:7px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.62rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;
      color:#2c6a54;
      margin-bottom:9px;padding-bottom:7px;
      border-bottom:1px dashed rgba(44,106,84,.18);
    }
    .bid-merged-hdr i{width:12px;height:12px;color:#c0654a}
    .bid-merged-field .form-control{margin-bottom:0}

    /* GST add-on checkbox */
    .bid-gst-check{
      display:flex;align-items:center;gap:9px;
      margin-top:10px;cursor:pointer;user-select:none;
      font-family:'Plus Jakarta Sans',sans-serif;
    }
    .bid-gst-check input{position:absolute;opacity:0;pointer-events:none;width:0;height:0}
    .bid-gst-check-box{
      width:17px;height:17px;flex-shrink:0;
      border:1.5px solid rgba(44,106,84,.4);
      background:#fff;
      display:flex;align-items:center;justify-content:center;
      transition:all .15s;
    }
    .bid-gst-check:has(input:checked) .bid-gst-check-box{
      background:#2c6a54;border-color:#2c6a54;
    }
    .bid-gst-check-box::after{
      content:'';width:9px;height:5px;
      border-left:2px solid #fff;border-bottom:2px solid #fff;
      transform:rotate(-45deg) translateY(-1.5px);
      opacity:0;transition:opacity .15s;
    }
    .bid-gst-check:has(input:checked) .bid-gst-check-box::after{opacity:1}
    .bid-gst-check-lbl{
      font-size:.74rem;font-weight:700;color:rgba(26,20,20,.7);letter-spacing:.2px;
    }
    .bid-gst-check:has(input:checked) .bid-gst-check-lbl{color:#2c6a54;font-weight:800}
    .bid-gst-check:hover .bid-gst-check-box{border-color:#2c6a54}

    /* Breakdown panel — full-width footer of merged card */
    .bid-merged-bd{
      background:linear-gradient(180deg,rgba(44,106,84,.04),rgba(44,106,84,.01));
      border-top:1px solid rgba(26,20,20,.10);
    }
    .bid-merged-bd-hdr{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.58rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;
      color:rgba(44,106,84,.7);
      padding:10px 18px 6px;
    }
    .bid-merged-bd .bid-bd-row{
      padding:7px 18px;
      border:none;border-bottom:1px dashed rgba(44,106,84,.16);
    }
    .bid-merged-bd .bid-bd-row:last-child{border-bottom:none}
    .bid-merged-bd .bid-bd-total{
      background:linear-gradient(180deg,rgba(192,101,74,.13),rgba(192,101,74,.05));
      border-top:2px solid #c0654a;
      padding:11px 18px;
    }
    .bid-merged-bd .bid-bd-total .bid-bd-lbl{font-size:.78rem;font-weight:900;color:#1a1414}
    .bid-merged-bd .bid-bd-total .bid-bd-val{font-size:1.05rem;color:#c0654a;font-weight:900}

    @media(max-width:640px){
      .bid-merged-inputs{grid-template-columns:1fr}
      .bid-merged-field{border-right:none;border-bottom:1px solid rgba(26,20,20,.08)}
      .bid-merged-field:last-child{border-bottom:none}
    }

    /* ── Actions row ── */
    .bid-actions{
      display:flex;align-items:center;justify-content:flex-end;gap:10px;
      padding:10px 0 0;
    }
    .bid-actions .btn{padding:11px 22px}
    .bid-fineprint{
      font-family:'Inter',sans-serif;
      font-size:.72rem;color:rgba(26,20,20,.5);
      text-align:right;margin-top:6px;
    }
    @media(max-width:640px){
      .bid-actions{flex-direction:column-reverse;align-items:stretch}
      .bid-actions .btn{width:100%;justify-content:center}
      .bid-fineprint{text-align:center}
      .bid-strip{padding:10px 14px;gap:12px}
      .bid-strip-tiles{gap:14px}
      .bid-strip-name{font-size:.95rem;white-space:normal}
    }
  </style>
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>
  <div id="sidebarOverlay" class="sidebar-overlay"></div>

  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="topbar-title">
            <?= $isEdit ? 'Edit Your Bid' : ($hasWithdrawnBid ? 'Bid Again' : 'Submit a Bid') ?>
            <?php if ($isEdit): ?>
            <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:0;background:rgba(6,214,255,.1);color:#0597B0;font-size:12px;font-weight:700;margin-left:8px;">
              <i data-lucide="pencil" style="width:11px;height:11px;"></i> Editing
            </span>
            <?php endif; ?>
          </div>
          <div class="topbar-sub"><?= $isEdit ? 'Update your bid before the deadline.' : 'Submit your competitive quote anonymously.' ?></div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <a href="browse_tenders.php" class="btn btn-outline btn-sm hide-on-mobile">
          <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Back
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content" style="max-width:none;width:100%;box-sizing:border-box;">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom:14px;">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php
        $dlBorder = $daysLeft <= 3 ? '#fca5a5' : ($daysLeft <= 7 ? '#fcd34d' : '#6ee7b7');
        $dlColor  = $daysLeft <= 3 ? '#fca5a5' : ($daysLeft <= 7 ? '#fcd34d' : '#6ee7b7');

        // Detect GST flag from tender's special_req meta (used in strip + form)
        $meta    = $tender['special_req'] ?? '';
        $gstIncl = stripos($meta, 'GST (18%) Included') !== false;
        $gstExcl = stripos($meta, 'GST Excluded') !== false;

        // Client budget split (only computed when meaningful + single-value budget)
        $cBudgetMax   = (float)$tender['value_max'];
        $cBudgetMin   = (float)$tender['value_min'];
        $isCBudgetFix = (abs($cBudgetMax - $cBudgetMin) < 0.5);
        if ($isCBudgetFix && $gstIncl) {
          $cBase    = $cBudgetMax / 1.18;
          $cGstAmt  = $cBudgetMax - $cBase;
        } elseif ($isCBudgetFix && $gstExcl) {
          $cBase    = $cBudgetMax;
          $cGstAmt  = $cBudgetMax * 0.18;
        } else {
          $cBase = $cGstAmt = 0;
        }
      ?>

      <!-- ── Compact tender strip ── -->
      <div class="bid-strip">
        <div class="bid-strip-title">
          <span class="bid-strip-kicker">Tender · <?= e($tender['city']) ?><?= !empty($tender['state']) ? ', ' . e($tender['state']) : '' ?></span>
          <span class="bid-strip-name"><?= e($tender['title']) ?></span>
        </div>
        <div class="bid-strip-tiles">
          <div class="bid-strip-tile">
            <span class="bid-strip-lbl">Guards</span>
            <span class="bid-strip-val"><?= (int)$tender['num_guards'] ?></span>
          </div>
          <div class="bid-strip-tile">
            <span class="bid-strip-lbl">Client Budget<?= $gstIncl ? ' · Incl GST' : ($gstExcl ? ' · Excl GST' : '') ?></span>
            <div class="bid-strip-budget-row">
              <span class="bid-strip-val budget">&#8377;<?= number_format($cBudgetMin) ?><?php if (!$isCBudgetFix): ?> – &#8377;<?= number_format($cBudgetMax) ?><?php endif; ?></span>
              <?php if ($isCBudgetFix && $gstIncl): ?>
              <div class="bid-strip-splits">
                <div class="bid-strip-split-cell">
                  <span class="bid-strip-split-cell-lbl">Base</span>
                  <span class="bid-strip-split-cell-val">&#8377;<?= number_format($cBase, 0) ?></span>
                </div>
                <div class="bid-strip-split-cell">
                  <span class="bid-strip-split-cell-lbl">GST 18%</span>
                  <span class="bid-strip-split-cell-val">&#8377;<?= number_format($cGstAmt, 0) ?></span>
                </div>
              </div>
              <?php elseif ($isCBudgetFix && $gstExcl): ?>
              <div class="bid-strip-splits">
                <div class="bid-strip-split-cell">
                  <span class="bid-strip-split-cell-lbl">Base Only</span>
                  <span class="bid-strip-split-cell-val">&#8377;<?= number_format($cBase, 0) ?></span>
                </div>
                <div class="bid-strip-split-cell extra">
                  <span class="bid-strip-split-cell-lbl">+ GST 18%</span>
                  <span class="bid-strip-split-cell-val">&#8377;<?= number_format($cGstAmt, 0) ?></span>
                </div>
              </div>
              <?php endif; ?>
            </div>
          </div>
          <div class="bid-strip-tile">
            <span class="bid-strip-lbl">Service Start</span>
            <span class="bid-strip-val"><?= !empty($tender['start_date']) ? date('d M Y', strtotime($tender['start_date'])) : '—' ?></span>
          </div>
          <span class="bid-strip-deadline" style="color:<?= $dlColor ?>;border-color:<?= $dlBorder ?>;background:rgba(255,255,255,.06);">
            <i data-lucide="clock"></i>
            <?= $daysLeft > 0 ? $daysLeft . 'd left' : 'Today' ?> · <?= date('d M', strtotime($tender['deadline'])) ?>
          </span>
        </div>
      </div>

      <form method="POST" action="submit_bid.php?tender_id=<?= $tenderId ?>" enctype="multipart/form-data" novalidate id="bidForm">
        <?= csrfField() ?>

        <?php
          // GST detection moved above strip; here we just build the indicator config
          $gstInfo = $gstIncl
            ? ['label'=>'GST Included','sub'=>'Client quote includes 18% GST — match it.','color'=>'#059669','bg'=>'rgba(5,150,105,.07)','border'=>'rgba(5,150,105,.28)','icon'=>'badge-check']
            : ($gstExcl
              ? ['label'=>'GST Excluded','sub'=>'Client quote is GST-exclusive — add 18% if applicable.','color'=>'#c0654a','bg'=>'rgba(192,101,74,.07)','border'=>'rgba(192,101,74,.28)','icon'=>'alert-circle']
              : ['label'=>'GST · Ask Client','sub'=>'GST status not specified — confirm after deal.','color'=>'#6b6b6b','bg'=>'rgba(107,107,107,.07)','border'=>'rgba(107,107,107,.22)','icon'=>'help-circle']
            );
        ?>

        <!-- ── GST inline indicator ── -->
        <div class="bid-gst" style="background:<?= $gstInfo['bg'] ?>;border-color:<?= $gstInfo['border'] ?>;border-left-color:<?= $gstInfo['color'] ?>;">
          <i data-lucide="<?= $gstInfo['icon'] ?>" style="color:<?= $gstInfo['color'] ?>;"></i>
          <span class="bid-gst-lbl" style="color:<?= $gstInfo['color'] ?>;"><?= $gstInfo['label'] ?></span>
          <span class="bid-gst-sub"><?= $gstInfo['sub'] ?></span>
        </div>

        <!-- ── Merged Bid panel: Quote + Start Date + Live Breakdown ── -->
        <?php
          // Live breakdown initial values (JS recomputes on input/checkbox).
          // Both the quote-GST and commission-GST rows are gated on the same checkbox:
          // if the agency is non-GST, neither line is added.
          $savedGstAdd = (isset($existing['gst_inclusive']) && $existing['gst_inclusive'] !== null)
                          ? (int)$existing['gst_inclusive'] : 0;
          $commRate = getAgencyCommissionRate($uid); // 0.01 (Premium) or 0.02 (Normal)
          $commPct  = (int)round($commRate * 100);   // 1 or 2 — for display
          $qInit   = isset($existing['quoted_price']) ? (float)$existing['quoted_price'] : 0;
          $gqInit  = $qInit * 0.18 * $savedGstAdd;
          $cInit   = $qInit * $commRate;
          $gcInit  = $cInit * 0.18 * $savedGstAdd;
          $effInit = $qInit + $gqInit + $cInit + $gcInit;
        ?>
        <div class="bid-panel bid-merged">
          <div class="bid-merged-inputs">
            <div class="bid-merged-field">
              <div class="bid-merged-hdr"><i data-lucide="indian-rupee"></i> Your Quote</div>
              <input type="number" name="quoted_price" id="quotedPrice" class="form-control"
                     required min="1" step="1" placeholder="e.g. 350000"
                     value="<?= e((string)($existing['quoted_price'] ?? '')) ?>"
                     data-min="<?= (int)$tender['value_min'] ?>"
                     data-max="<?= (int)$tender['value_max'] ?>">
              <label class="bid-gst-check">
                <input type="checkbox" name="bid_gst_inclusive" value="1" id="bidGstCheck" <?= $savedGstAdd === 1 ? 'checked' : '' ?>>
                <span class="bid-gst-check-box"></span>
                <span class="bid-gst-check-lbl">Add 18% GST to quote</span>
              </label>
            </div>

            <div class="bid-merged-field">
              <div class="bid-merged-hdr"><i data-lucide="calendar-days"></i> Proposed Start Date</div>
              <input type="date" name="start_date" class="form-control" required
                     min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                     value="<?= e($existing['start_date'] ?? $tender['start_date'] ?? '') ?>">
              <?php if (!empty($tender['start_date'])): ?>
              <div class="bid-hint" style="margin-top:10px;">Client wants: <strong><?= date('d M Y', strtotime($tender['start_date'])) ?></strong></div>
              <?php endif; ?>
            </div>
          </div>

          <div class="bid-merged-bd">
            <div class="bid-merged-bd-hdr">Bid Summary</div>
            <div class="bid-bd-row">
              <span class="bid-bd-lbl">Your Quote</span>
              <span class="bid-bd-val" id="bdQuote">&#8377;<?= number_format($qInit, 0) ?></span>
            </div>
            <div class="bid-bd-row bid-bd-comm" id="bdGstQuoteRow" style="<?= $savedGstAdd === 1 ? '' : 'display:none;' ?>">
              <span class="bid-bd-lbl">18% GST on Quote</span>
              <span class="bid-bd-val" id="bdGstOnQuote">&#8377;<?= number_format($gqInit, 0) ?></span>
            </div>
            <div class="bid-bd-row bid-bd-comm">
              <span class="bid-bd-lbl">Platform Commission <span class="bid-bd-sub">@ <?= $commPct ?>%</span></span>
              <span class="bid-bd-val" id="bdCommission">&#8377;<?= number_format($cInit, 0) ?></span>
            </div>
            <div class="bid-bd-row bid-bd-comm" id="bdGstCommRow" style="<?= $savedGstAdd === 1 ? '' : 'display:none;' ?>">
              <span class="bid-bd-lbl">GST on Commission <span class="bid-bd-sub">@ 18%</span></span>
              <span class="bid-bd-val" id="bdGstOnComm">&#8377;<?= number_format($gcInit, 0) ?></span>
            </div>
            <div class="bid-bd-row bid-bd-total">
              <span class="bid-bd-lbl">Effective Total</span>
              <span class="bid-bd-val" id="bdEffTotal">&#8377;<?= number_format($effInit, 0) ?></span>
            </div>
          </div>
        </div>

        <!-- ── Actions ── -->
        <div class="bid-actions">
          <a href="browse_tenders.php" class="btn btn-outline">
            <i data-lucide="x" style="width:14px;height:14px;"></i> Cancel
          </a>
          <button type="submit" class="btn btn-primary" id="submitBtn" style="background:#2c6a54;color:#FAF9F5;border:1px solid #2c6a54;border-bottom:3px solid #c0654a;font-weight:800;letter-spacing:.5px;box-shadow:0 4px 10px rgba(44,106,84,.25);">
            <i data-lucide="<?= $isEdit ? 'save' : ($hasWithdrawnBid ? 'rotate-ccw' : 'send') ?>" style="width:15px;height:15px;"></i>
            <?= $isEdit ? 'Update Bid' : ($hasWithdrawnBid ? 'Bid Again' : 'Submit Bid') ?>
          </button>
        </div>
        <div class="bid-fineprint">
          <?= $isEdit ? 'Edits allowed until the deadline.' : 'You can edit your bid before the deadline.' ?>
        </div>

      </form>
    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function () {
  if (typeof lucide !== 'undefined') lucide.createIcons();

  // Live bid summary breakdown
  var inp     = document.getElementById('quotedPrice');
  var gstChk  = document.getElementById('bidGstCheck');
  var bdQ     = document.getElementById('bdQuote');
  var bdGqRow = document.getElementById('bdGstQuoteRow');
  var bdGq    = document.getElementById('bdGstOnQuote');
  var bdC     = document.getElementById('bdCommission');
  var bdGcRow = document.getElementById('bdGstCommRow');
  var bdGc    = document.getElementById('bdGstOnComm');
  var bdT     = document.getElementById('bdEffTotal');
  var commRate = <?= $commRate ?>; // PHP-injected: 0.01 (Premium) or 0.02 (Normal)
  function fmtINR(n){ return '₹' + Math.round(n).toLocaleString('en-IN'); }
  function update(){
    var q       = parseFloat(inp.value) || 0;
    var gstAdd  = gstChk && gstChk.checked ? 1 : 0;
    var gqAmt   = q * 0.18 * gstAdd;
    var c       = q * commRate;
    var gc      = c * 0.18 * gstAdd;
    var total   = q + gqAmt + c + gc;
    bdQ.textContent  = fmtINR(q);
    bdGq.textContent = fmtINR(gqAmt);
    bdC.textContent  = fmtINR(c);
    bdGc.textContent = fmtINR(gc);
    bdT.textContent  = fmtINR(total);
    bdGqRow.style.display = gstAdd ? '' : 'none';
    bdGcRow.style.display = gstAdd ? '' : 'none';
  }
  if (inp && bdQ && bdC && bdGc && bdT) {
    inp.addEventListener('input', update);
    if (gstChk) gstChk.addEventListener('change', update);
    update();
  }

  // Submit loading
  var form = document.getElementById('bidForm');
  var btn  = document.getElementById('submitBtn');
  if (form && btn) {
    form.addEventListener('submit', function () {
      btn.disabled = true;
      btn.innerHTML = '<svg style="width:16px;height:16px;animation:spin 1s linear infinite;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Submitting…';
    });
  }
})();
</script>
</body>
</html>

