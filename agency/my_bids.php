<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db  = getDB();
$uid = currentUserId();

/* ── Filter ──────────────────────────────────────────────── */
$filter = $_GET['filter'] ?? 'all';
$valid  = ['all','submitted','shortlisted','accepted','rejected'];
if (!in_array($filter, $valid, true)) $filter = 'all';
$where = $filter === 'all' ? '' : "AND b.status = '$filter'";

$bids = $db->prepare(
    "SELECT b.id, b.public_id AS bid_pid, b.quoted_price, b.gst_inclusive, b.status, b.created_at,
            t.id AS tender_id, t.public_id AS tender_pid, t.title, t.city, t.state, t.pincode, t.deadline,
            t.value_min, t.value_max, t.status AS tender_status,
            t.security_type
     FROM bids b
     JOIN tenders t ON t.id = b.tender_id
     WHERE b.agency_id = ? $where
     ORDER BY b.created_at DESC"
);
$bids->execute([$uid]);
$bids = $bids->fetchAll();

/* ── Tab counts ─────────────────────────────────────────── */
$counts = [];
$allCount = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ?");
$allCount->execute([$uid]);
$counts['all'] = (int)$allCount->fetchColumn();
foreach (['submitted','shortlisted','accepted','rejected'] as $s) {
    $st = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND status = ?");
    $st->execute([$uid, $s]);
    $counts[$s] = (int)$st->fetchColumn();
}

/* ── Monthly usage ──────────────────────────────────────── */
$isPrem     = isPremium();
$myCommRate = $isPrem ? (COMMISSION_PREMIUM_PCT / 100) : (COMMISSION_NORMAL_PCT / 100);
$monthUsed = bidsUsedThisMonth($uid); // permanent free-slot usage this month — withdrawals do NOT refund
$pct = $isPrem ? 0 : min(100, (int)($monthUsed / NORMAL_BID_LIMIT * 100));
$freeRemaining = max(0, NORMAL_BID_LIMIT - $monthUsed);   // free monthly bids still available
$bidCredits    = (int)($db->query("SELECT COALESCE(bid_credits,0) FROM users WHERE id = " . (int)$uid)->fetchColumn()); // purchased bids in the bucket

$flash     = getFlash();
$activeNav = 'my_bids';

/* ── Config maps ────────────────────────────────────────── */
$filterIcons  = ['all'=>'layout-list','submitted'=>'send','shortlisted'=>'star','accepted'=>'check-circle-2','rejected'=>'x-circle'];
$filterLabels = ['all'=>'All Bids','submitted'=>'Submitted','shortlisted'=>'Shortlisted','accepted'=>'Accepted','rejected'=>'Rejected'];

$statusColors = [
    'submitted'   => ['bg'=>'rgba(44,106,84,.1)',   'text'=>'#2c6a54', 'border'=>'rgba(44,106,84,.25)', 'bar'=>'#2c6a54'],
    'shortlisted' => ['bg'=>'rgba(245,158,11,.1)',   'text'=>'#D97706', 'border'=>'rgba(245,158,11,.3)',  'bar'=>'#F59E0B'],
    'accepted'    => ['bg'=>'rgba(16,185,129,.1)',   'text'=>'#059669', 'border'=>'rgba(16,185,129,.3)',  'bar'=>'#10B981'],
    'rejected'    => ['bg'=>'rgba(239,68,68,.1)',    'text'=>'#DC2626', 'border'=>'rgba(239,68,68,.3)',   'bar'=>'#EF4444'],
    'withdrawn'   => ['bg'=>'rgba(148,163,184,.1)',  'text'=>'#64748B', 'border'=>'rgba(148,163,184,.25)','bar'=>'#94A3B8'],
];
$statusIcons = [
    'submitted'=>'send','shortlisted'=>'star','accepted'=>'check-circle-2',
    'rejected'=>'x-circle','withdrawn'=>'ban',
];
$statusMsg = [
    'submitted'   => 'Your bid is under client review.',
    'shortlisted' => '🎉 You\'ve been shortlisted! Client may contact you soon.',
    'accepted'    => '✅ Congratulations! Your bid was accepted.',
    'rejected'    => 'This bid was not selected for this tender.',
    'withdrawn'   => 'You withdrew this bid.',
];

function bidDaysLeft(string $d): int { return daysUntilDeadline($d); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Bids — GooseDock</title>
  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="apple-touch-icon" sizes="192x192" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    /* ── Stats strip — editorial flat ─────────────────────── */
    .stats-strip {
      display:grid; grid-template-columns:repeat(3,1fr);
      gap:12px; margin-bottom:18px;
    }
    .stats-strip .stat-card {
      position:relative !important;
      background:#fff !important;
      border:1px solid rgba(26,20,20,.1) !important;
      border-radius:0 !important;
      padding:12px 14px !important;
      display:flex !important; align-items:center !important; gap:11px !important;
      transition:all .2s !important;
      box-shadow:0 1px 2px rgba(0,0,0,.03) !important;
    }
    .stats-strip .stat-card:hover {
      transform:translateY(-1px) !important;
      box-shadow:0 4px 12px rgba(44,106,84,.1) !important;
      border-color:rgba(192,101,74,.3) !important;
    }
    .stats-strip .stat-card:nth-child(1) { border-left:3px solid #2c6a54 !important; }
    .stats-strip .stat-card:nth-child(2) { border-left:3px solid #c0654a !important; }
    .stats-strip .stat-card:nth-child(3) { border-left:3px solid rgba(26,20,20,.35) !important; }
    .stats-strip .stat-icon {
      width:42px !important; height:42px !important; border-radius:0 !important;
      display:flex; align-items:center; justify-content:center; flex-shrink:0;
      border:1px solid transparent;
      transition:background .2s;
    }
    .stats-strip .stat-icon svg {
      width:30px; height:30px;
      filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.2));
    }
    .stats-strip .stat-card:nth-child(1) .stat-icon { background:rgba(44,106,84,.1) !important; border-color:rgba(44,106,84,.22) !important; }
    .stats-strip .stat-card:nth-child(2) .stat-icon { background:rgba(192,101,74,.1) !important; border-color:rgba(192,101,74,.22) !important; }
    .stats-strip .stat-card:nth-child(3) .stat-icon { background:rgba(26,20,20,.05) !important; border-color:rgba(26,20,20,.15) !important; }
    .stats-strip .stat-card:hover .stat-icon { transform:translateY(-0.5px); }
    .stats-strip .stat-num {
      font-family:'Plus Jakarta Sans',sans-serif !important;
      font-size:22px !important; font-weight:800 !important;
      color:#1a1414 !important; line-height:1;
      letter-spacing:-.6px;
    }
    .stats-strip .stat-label {
      font-family:'Plus Jakarta Sans',sans-serif !important;
      font-size:.58rem !important; color:#6b6b6b !important;
      text-transform:uppercase; letter-spacing:1.4px;
      font-weight:800 !important; margin-top:4px !important;
    }

    /* ── Usage bar — editorial ─────────────────────────── */
    .usage-card {
      position:relative;
      background:linear-gradient(180deg,#fffbf2,#fff);
      border:1px solid rgba(26,20,20,.1);
      border-left:3px solid #c0654a;
      border-radius:0;
      padding:12px 16px;
      margin-bottom:18px;
      box-shadow:0 6px 14px rgba(192,101,74,.08),0 1px 3px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.7);
      overflow:hidden;
    }
    .usage-card::before {
      content:''; position:absolute; inset:0;
      background:transparent;
      pointer-events:none;
    }
    .usage-card > * { position:relative; z-index:1; }
    .usage-track {
      height:6px;
      background:linear-gradient(180deg,rgba(26,20,20,.08),rgba(26,20,20,.12));
      border:1px solid rgba(26,20,20,.12);
      box-shadow:inset 0 2px 3px rgba(0,0,0,.12);
      border-radius:0;
      overflow:hidden; margin-top:10px;
    }
    .usage-fill {
      height:100%;
      background:linear-gradient(90deg,#2c6a54,#c0654a) !important;
      box-shadow:inset 0 1px 0 rgba(255,255,255,.25),0 0 8px rgba(192,101,74,.4);
      transition:width .6s ease;
    }

    /* ── Filter pills — editorial tab-bar ─────────────────── */
    .filter-bar {
      display:flex; gap:0; flex-wrap:wrap;
      margin-bottom:18px;
      padding:0;
      background:transparent;
      border:none;
      border-bottom:2px solid rgba(26,20,20,.1);
      box-shadow:none;
      position:relative;
    }
    .filter-pill {
      display:inline-flex; align-items:center; gap:8px;
      padding:11px 18px 12px;
      border-radius:0;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.7rem; font-weight:800; color:#6b6b6b;
      letter-spacing:1.2px; text-transform:uppercase;
      border:none; background:transparent;
      cursor:pointer; transition:all .25s cubic-bezier(.4,0,.2,1); text-decoration:none;
      position:relative;
      margin-bottom:-2px;
    }
    .filter-pill i { width:14px !important; height:14px !important; transition:color .2s, transform .25s; color:#c0654a; }
    .filter-pill::after {
      content:''; position:absolute; bottom:0; left:10%; right:10%;
      height:3px; background:transparent;
      transition:all .25s cubic-bezier(.4,0,.2,1);
    }
    .filter-pill:hover {
      color:#1a1414;
      background:rgba(192,101,74,.04);
    }
    .filter-pill:hover i { transform:scale(1.1); color:#2c6a54; }
    .filter-pill:hover::after { background:rgba(192,101,74,.4); left:20%; right:20%; }
    .filter-pill.active {
      color:#2c6a54;
      background:linear-gradient(180deg,rgba(192,101,74,.08) 0%,rgba(192,101,74,0) 100%);
    }
    .filter-pill.active i {
      color:#2c6a54;
      filter:drop-shadow(0 1px 2px rgba(192,101,74,.3));
    }
    .filter-pill.active::after {
      background:linear-gradient(90deg,#2c6a54,#c0654a);
      left:0; right:0; height:3px;
      box-shadow:0 -1px 6px rgba(192,101,74,.4);
    }
    .pill-count {
      display:inline-flex; align-items:center; justify-content:center;
      background:rgba(26,20,20,.08); color:#6b6b6b;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.58rem; font-weight:800;
      padding:2px 7px; border-radius:4px; min-width:20px;
      letter-spacing:0;
      border:1px solid rgba(26,20,20,.08);
      transition:all .2s;
    }
    .filter-pill:hover .pill-count { background:rgba(192,101,74,.15); color:#c0654a; border-color:rgba(192,101,74,.3); }
    .filter-pill.active .pill-count {
      background:#2c6a54; color:#fffbf2;
      border-color:#2c6a54;
      box-shadow:0 2px 6px rgba(44,106,84,.35),inset 0 1px 0 rgba(255,255,255,.2);
    }

    /* ── Bid card — 3D shell ──────────────────────────────── */
    .bid-list { display:flex; flex-direction:column; gap:18px; }

    .bcard {
      border-radius:0; overflow:hidden; background:#fff;
      border:1px solid rgba(26,20,20,.1);
      box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
      transition:transform .2s,box-shadow .2s,border-color .2s;
    }
    .bcard:hover {
      transform:translateY(-2px);
      border-color:rgba(192,101,74,.28);
      box-shadow:0 8px 20px rgba(44,106,84,.1),0 2px 4px rgba(0,0,0,.05);
    }

    /* ── Status header band (editorial — sage default + coral underline accent) ─────────────── */
    .bcard-head {
      position:relative;
      padding:13px 20px 12px;
      display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;
      border-bottom:3px solid #c0654a;
    }
    .bcard-submitted .bcard-head  { background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%); }
    .bcard-shortlisted .bcard-head{ background:linear-gradient(180deg,#d4960f 0%,#a8730a 100%); }
    .bcard-accepted .bcard-head   { background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%); border-bottom-color:#FFD79E; }
    .bcard-rejected .bcard-head   { background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%); border-bottom-color:#FFD79E; }
    .bcard-withdrawn .bcard-head  { background:linear-gradient(180deg,#4a4a4a 0%,#1a1414 100%); border-bottom-color:rgba(255,255,255,.25); }

    .bcard-head-left { display:flex; flex-direction:column; gap:8px; position:relative; z-index:1; }
    .bcard-head-right { display:flex; flex-direction:column; align-items:flex-end; gap:4px; position:relative; z-index:1; }

    .bcard-title {
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.96rem; font-weight:800;
      color:#FAF9F5; letter-spacing:-.2px;
      text-decoration:none; line-height:1.25;
      transition:color .2s;
    }
    .bcard-title:hover { color:#c0654a; }

    .bcard-id-chips { display:flex; flex-wrap:wrap; gap:6px; }
    .bcard-id-chip {
      display:inline-flex; align-items:center; gap:5px;
      padding:3px 9px; border-radius:0;
      background:rgba(255,255,255,.15); border:1px solid rgba(255,255,255,.25);
      color:#FAF9F5; font-family:'Inter',monospace;
      font-size:.63rem; font-weight:700; letter-spacing:.3px;
      text-decoration:none; transition:background .15s;
      text-transform:uppercase;
    }
    .bcard-id-chip:hover { background:rgba(255,255,255,.28); }

    .bid-amount-num {
      font-size:1.3rem; font-weight:800;
      font-family:'Plus Jakarta Sans',sans-serif;
      color:#FAF9F5; letter-spacing:-.5px; line-height:1;
    }
    .bid-amount-sub {
      font-family:'Inter',sans-serif;
      font-size:.6rem; color:rgba(250,249,245,.6); margin-top:2px;
      text-transform:uppercase; letter-spacing:.8px; font-weight:600; text-align:right;
    }

    /* ── Card body ────────────────────────────────────────── */
    .bcard-body { padding:14px 20px; }
    .bcard-meta {
      display:flex; flex-wrap:wrap; gap:5px 14px;
      font-size:.76rem; color:rgba(26,20,20,.6);
      margin-bottom:10px;
    }
    .meta-item { display:inline-flex; align-items:center; gap:4px; }
    .status-hint {
      display:inline-flex; align-items:center; gap:6px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.72rem; font-weight:700;
      padding:6px 13px; border-radius:0;
      border:1px solid transparent;
    }

    /* ── Card footer ──────────────────────────────────────── */
    .bcard-foot {
      display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;
      padding:12px 20px;
      background:#f7f5ef; border-top:1px solid rgba(0,0,0,.06);
    }
    .bcard-foot-left  { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .bcard-foot-right { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }

    .status-pill {
      display:inline-flex; align-items:center; gap:6px;
      padding:5px 12px; border-radius:0;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.65rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase;
      border:1.5px solid transparent;
    }
    .deadline-chip {
      display:inline-flex; align-items:center; gap:4px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.65rem; font-weight:700;
      padding:5px 11px; border-radius:0;
    }

    /* Action buttons */
    .btn-edit {
      display:inline-flex; align-items:center; gap:5px;
      background:transparent; color:#2c6a54;
      border:1.5px solid rgba(44,106,84,.35);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.65rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase;
      padding:7px 14px; border-radius:0;
      text-decoration:none; transition:all .18s;
    }
    .btn-edit:hover {
      background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
      color:#FAF9F5; border-color:transparent;
      box-shadow:0 4px 12px rgba(44,106,84,.3);
    }
    .btn-withdraw {
      display:inline-flex; align-items:center; gap:5px;
      background:rgba(220,38,38,.06); color:#dc2626;
      border:1.5px solid rgba(220,38,38,.25);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.65rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase;
      padding:7px 14px; border-radius:0;
      cursor:pointer; transition:all .18s;
    }
    .btn-withdraw:hover {
      background:linear-gradient(180deg,#e53e3e 0%,#c0392b 60%,#8b0000 100%);
      color:#FAF9F5; border-color:transparent;
      box-shadow:0 4px 12px rgba(192,57,43,.35);
    }
    .btn-deal {
      display:inline-flex; align-items:center; gap:7px;
      color:#FAF9F5; font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.72rem; font-weight:800; letter-spacing:.9px; text-transform:uppercase;
      padding:10px 22px; border-radius:0; border:none;
      text-decoration:none;
      background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 50%,#2c6a54 100%);
      box-shadow:
        0 1px 0 rgba(255,255,255,.22) inset,
        0 -1px 0 rgba(0,0,0,.2) inset,
        0 4px 10px rgba(44,106,84,.35),
        0 8px 22px rgba(44,106,84,.18);
      transition:transform .15s,box-shadow .15s;
    }
    .btn-deal:hover {
      transform:translateY(-2px);
      box-shadow:
        0 1px 0 rgba(255,255,255,.22) inset,
        0 -1px 0 rgba(0,0,0,.2) inset,
        0 6px 16px rgba(44,106,84,.45),
        0 12px 30px rgba(44,106,84,.22);
    }
    .btn-deal:active { transform:translateY(0); }

    /* ── Empty state ─────────────────────────────────────── */
    .empty-wrap {
      display:flex; flex-direction:column; align-items:center;
      padding:60px 24px; background:linear-gradient(180deg,#fffbf2,#fff);
      border:1px dashed rgba(192,101,74,.4); border-left:3px solid #c0654a;
      border-radius:0;
      text-align:center;
    }
    .empty-avatar {
      width:72px; height:72px; border-radius:0;
      background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
      border-bottom:3px solid #c0654a;
      display:flex; align-items:center; justify-content:center;
      margin-bottom:18px;
      box-shadow:0 6px 14px rgba(44,106,84,.2);
    }
    .empty-avatar i { color:#FFD79E !important; filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25)); }
    .empty-title {
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:16px; font-weight:800; text-transform:uppercase; letter-spacing:1.4px;
      color:#1a1414; margin-bottom:8px;
    }
    .empty-desc {
      font-family:'Inter',sans-serif; font-style:italic;
      font-size:13px; color:#6b6b6b; max-width:400px; line-height:1.6;
    }
    .btn-browse {
      display:inline-flex; align-items:center; gap:7px;
      color:#FAF9F5; font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.72rem; font-weight:800; letter-spacing:.9px; text-transform:uppercase;
      padding:11px 24px; border-radius:0; border:none;
      text-decoration:none; margin-top:18px;
      background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 50%,#2c6a54 100%);
      box-shadow:0 1px 0 rgba(255,255,255,.22) inset,0 -1px 0 rgba(0,0,0,.2) inset,0 4px 10px rgba(44,106,84,.35),0 8px 22px rgba(44,106,84,.18);
      transition:transform .15s,box-shadow .15s;
    }
    .btn-browse:hover { transform:translateY(-2px); box-shadow:0 1px 0 rgba(255,255,255,.22) inset,0 -1px 0 rgba(0,0,0,.2) inset,0 6px 16px rgba(44,106,84,.45),0 12px 30px rgba(44,106,84,.22); }

    @media(max-width:768px){
      /* Filter bar — horizontal scroll, no wrap */
      .filter-bar {
        flex-wrap:nowrap !important;
        overflow-x:auto;
        overflow-y:hidden;
        -webkit-overflow-scrolling:touch;
        scrollbar-width:none;
        margin:0 -16px 16px;
        padding:0 16px;
      }
      .filter-bar::-webkit-scrollbar{ display:none; }
      .filter-pill {
        flex-shrink:0;
        padding:9px 14px 10px;
        font-size:.62rem;
        letter-spacing:.8px;
        gap:6px;
      }
      .filter-pill i { width:12px !important; height:12px !important; }
      .pill-count { font-size:.55rem; padding:1px 6px; min-width:18px; }

      .stats-strip { grid-template-columns:repeat(2,1fr); gap:10px; }
      .bcard-head { flex-direction:column; align-items:flex-start; gap:10px; }
      .bcard-head-right { align-items:flex-start; }
      .bid-amount-sub { text-align:left; }
      .bcard-foot { flex-direction:column; align-items:stretch; gap:10px; }
      .bcard-foot-left,.bcard-foot-right { flex-wrap:wrap; }
      .bcard-foot-right .btn-deal,
      .bcard-foot-right .btn-edit,
      .bcard-foot-right .btn-withdraw { flex:1; justify-content:center; }
      .bcard-title { font-size:.9rem; }
      .bcard-meta { gap:4px 12px; font-size:.73rem; }
    }
    @media(max-width:480px){
      .stats-strip { grid-template-columns:repeat(2,1fr); }
    }
  </style>
</head>
<body>

<!-- Withdraw modal -->
<div class="wm-overlay" id="withdrawModal">
  <div class="wm-box" role="dialog" aria-labelledby="wmTitle">
    <button class="wm-close" onclick="closeWithdrawModal()" aria-label="Close">&times;</button>

    <div class="wm-icon-wrap">
      <div class="wm-icon">
        <i data-lucide="alert-triangle"></i>
      </div>
    </div>

    <div class="wm-eyebrow">Backout Confirmation</div>
    <h3 class="wm-title" id="wmTitle">Withdraw this bid?</h3>
    <p class="wm-sub" id="withdrawBidName">
      This action <strong>cannot be undone</strong>. Once withdrawn, you'll need to submit a new bid if you change your mind.
    </p>

    <div class="wm-actions">
      <button class="wm-btn wm-btn-keep" onclick="closeWithdrawModal()">
        <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Keep Bid
      </button>
      <button class="wm-btn wm-btn-confirm" id="confirmWithdrawBtn">
        <i data-lucide="ban" style="width:14px;height:14px;"></i> Yes, Withdraw
      </button>
    </div>
  </div>
</div>
<style>
.wm-overlay{
  display:none;position:fixed;inset:0;z-index:1100;
  background:rgba(15,10,10,.65);
  backdrop-filter:blur(8px); -webkit-backdrop-filter:blur(8px);
  align-items:center;justify-content:center;padding:16px;
  animation:wmFadeIn .2s ease;
}
.wm-overlay.open{display:flex}
@keyframes wmFadeIn{from{opacity:0}to{opacity:1}}
.wm-box{
  position:relative;
  background:linear-gradient(180deg,#fffbf2,#fff);
  border:1px solid rgba(44,106,84,.15);
  border-top:4px solid #dc2626;
  width:100%; max-width:440px;
  padding:36px 30px 26px;
  text-align:center;
  box-shadow:
    0 24px 60px rgba(0,0,0,.35),
    0 8px 20px rgba(220,38,38,.18),
    inset 0 1px 0 rgba(255,255,255,.85);
  animation:wmIn .28s cubic-bezier(.4,0,.2,1);
}
@keyframes wmIn{from{transform:translateY(-12px) scale(.96);opacity:0}to{transform:translateY(0) scale(1);opacity:1}}
.wm-close{
  position:absolute;top:12px;right:12px;
  width:32px;height:32px;
  background:transparent;border:1px solid rgba(44,106,84,.15);
  font-size:20px;color:rgba(26,20,20,.5);cursor:pointer;
  display:flex;align-items:center;justify-content:center;
  border-radius:0;
  transition:all .2s;
}
.wm-close:hover{background:#dc2626;color:#fff;border-color:#dc2626}

/* 3D pulsing warning icon */
.wm-icon-wrap{
  width:74px;height:74px;
  margin:0 auto 18px;
  display:flex;align-items:center;justify-content:center;
  border-radius:50%;
  background:radial-gradient(circle,rgba(220,38,38,.15) 0%,rgba(220,38,38,0) 65%);
}
.wm-icon{
  width:62px;height:62px;
  display:flex;align-items:center;justify-content:center;
  background:radial-gradient(circle at 30% 25%,#fca5a5,#dc2626 60%,#991b1b 100%);
  color:#fff;
  border-radius:50%;
  border:1px solid rgba(0,0,0,.08);
  box-shadow:
    0 10px 22px rgba(220,38,38,.4),
    0 3px 6px rgba(0,0,0,.1),
    inset 0 2px 0 rgba(255,255,255,.32),
    inset 0 -2px 4px rgba(0,0,0,.18);
  transform:perspective(180px) rotateX(8deg);
  animation:wmPulse 2s ease-in-out infinite;
}
.wm-icon i{width:28px;height:28px;filter:drop-shadow(0 2px 3px rgba(0,0,0,.3))}
@keyframes wmPulse{
  0%,100%{box-shadow:0 10px 22px rgba(220,38,38,.4),0 3px 6px rgba(0,0,0,.1),inset 0 2px 0 rgba(255,255,255,.32),inset 0 -2px 4px rgba(0,0,0,.18),0 0 0 0 rgba(220,38,38,.45)}
  50%   {box-shadow:0 10px 22px rgba(220,38,38,.5),0 3px 6px rgba(0,0,0,.1),inset 0 2px 0 rgba(255,255,255,.32),inset 0 -2px 4px rgba(0,0,0,.18),0 0 0 12px rgba(220,38,38,0)}
}

.wm-eyebrow{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem;font-weight:800;letter-spacing:1.8px;text-transform:uppercase;
  color:#dc2626;margin-bottom:8px;
}
.wm-title{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.25rem;font-weight:900;
  color:#1a1414;letter-spacing:-.4px;
  margin:0 0 10px;line-height:1.2;
}
.wm-sub{
  font-family:'Inter',sans-serif;
  font-size:.86rem;color:rgba(26,20,20,.65);
  line-height:1.55;margin:0 0 26px;
}
.wm-sub strong{color:#dc2626;font-weight:700}

.wm-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.wm-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:6px;
  height:42px;padding:0 20px;
  border-radius:0;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.72rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
  cursor:pointer;
  transition:all .25s cubic-bezier(.4,0,.2,1);
  border:1px solid;
}
.wm-btn-keep{
  background:#fff;color:#2c6a54;
  border-color:rgba(44,106,84,.25);
  box-shadow:0 3px 8px rgba(44,106,84,.08),inset 0 1px 0 rgba(255,255,255,.7);
}
.wm-btn-keep:hover{
  background:rgba(44,106,84,.06);
  border-color:rgba(44,106,84,.4);
  transform:translateY(-1px);
  box-shadow:0 6px 14px rgba(44,106,84,.14),inset 0 1px 0 rgba(255,255,255,.8);
}
.wm-btn-confirm{
  background:linear-gradient(180deg,#f87171 0%,#dc2626 60%,#991b1b 100%);
  color:#fff;
  border-color:#7f1d1d;
  border-bottom:3px solid #c0654a;
  text-shadow:0 1px 2px rgba(0,0,0,.3);
  box-shadow:
    0 6px 14px rgba(220,38,38,.4),
    0 2px 4px rgba(0,0,0,.08),
    inset 0 1px 0 rgba(255,255,255,.28),
    inset 0 -1px 0 rgba(0,0,0,.15);
}
.wm-btn-confirm:hover{
  transform:translateY(-1px);
  box-shadow:
    0 10px 20px rgba(220,38,38,.55),
    0 3px 6px rgba(0,0,0,.1),
    inset 0 1px 0 rgba(255,255,255,.32),
    inset 0 -1px 0 rgba(0,0,0,.2);
}
.wm-btn-confirm:active{transform:translateY(0)}

@media(max-width:480px){
  .wm-box{padding:30px 22px 22px}
  .wm-actions{flex-direction:column-reverse}
  .wm-btn{width:100%}
}
</style>

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Agency Workspace</div>
          <h1 class="gd-topbar-title">My Bids <span class="gd-topbar-accent">/</span> <em><?= $counts['all'] ?> submitted</em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <a href="browse_tenders.php" class="btn btn-primary btn-sm hide-on-mobile" style="display:flex;align-items:center;gap:6px;">
          <i data-lucide="search" style="width:15px;height:15px;"></i> Browse Tenders
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--sp-5);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Upgrade marquee ticker (free users only) -->
      <?php if (!$isPrem): ?>
      <div class="prem-ticker">
        <div class="prem-track">
          <?php for ($_pti = 0; $_pti < 2; $_pti++): ?>
          <span class="prem-item"><span class="prem-badge"><svg viewBox="0 0 24 24" fill="currentColor" style="width:11px;height:11px"><polygon points="12,2 15,8.5 22,9.5 17,14.5 18.3,22 12,18.5 5.7,22 7,14.5 2,9.5 9,8.5"/></svg> Premium</span> <span class="prem-msg">Unlock High-Ticket Tenders — Unlimited bids at just <strong>1% commission</strong>. <a href="<?= APP_URL ?>/upgrade.php">Upgrade Now →</a></span></span>
          <span class="prem-sep"></span>
          <span class="prem-item"><span class="prem-badge"><svg viewBox="0 0 24 24" fill="currentColor" style="width:11px;height:11px"><path d="M13 2 3 14h7l-1 8 10-12h-7l1-8z"/></svg> Exclusive</span> <span class="prem-msg">Access <strong>₹10L+ tenders</strong> reserved for Premium agencies. <a href="<?= APP_URL ?>/upgrade.php">Go Premium →</a></span></span>
          <span class="prem-sep"></span>
          <span class="prem-item"><span class="prem-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:11px;height:11px"><path d="M20 6 9 17l-5-5"/></svg> Priority</span> <span class="prem-msg">Premium agencies get <strong>priority visibility</strong> on every tender. <a href="<?= APP_URL ?>/upgrade.php">Claim Yours →</a></span></span>
          <span class="prem-sep"></span>
          <?php endfor; ?>
        </div>
      </div>
      <style>
      .prem-ticker{background:#2c6a54;border:1px solid rgba(0,0,0,.07);border-left:3px solid #c0654a;border-right:3px solid #c0654a;height:34px;display:flex;align-items:center;overflow:hidden;position:relative;margin-bottom:18px;box-shadow:0 6px 16px rgba(0,0,0,.15)}
      .prem-ticker::before{content:'';position:absolute;inset:0;background-image:none;pointer-events:none}
      .prem-ticker::after{content:'';position:absolute;top:0;bottom:0;right:0;width:60px;background:linear-gradient(to right,transparent,#2c6a54);pointer-events:none;z-index:2}
      .prem-track{display:flex;align-items:center;gap:42px;animation:premScroll 40s linear infinite;white-space:nowrap;padding-left:32px;position:relative;z-index:1}
      .prem-track:hover{animation-play-state:paused}
      @keyframes premScroll{0%{transform:translateX(0)}100%{transform:translateX(-50%)}}
      .prem-item{display:inline-flex;align-items:center;gap:10px;font-family:'Inter',sans-serif;font-size:0.76rem;color:#FAF9F5;flex-shrink:0;font-weight:500}
      .prem-badge{background:#c0654a;color:#fff;padding:3px 9px;font-size:0.62rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;display:inline-flex;align-items:center;gap:5px;box-shadow:0 2px 6px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.22);flex-shrink:0}
      .prem-msg{color:rgba(239,229,208,.9)}
      .prem-msg strong{color:#c0654a;font-weight:800}
      .prem-msg a{color:#c0654a;font-weight:800;text-decoration:none;border-bottom:1px dashed rgba(192,101,74,.5);padding-bottom:1px;transition:all .2s;margin-left:3px}
      .prem-msg a:hover{color:#FAF9F5;border-bottom-color:#FAF9F5}
      .prem-sep{display:inline-flex;width:8px;height:8px;background:#c0654a;flex-shrink:0;transform:rotate(45deg);box-shadow:0 0 6px rgba(192,101,74,.4)}
      </style>
      <?php endif; ?>

      <!-- ── Usage gauge (left) + Stats grid (right) ────────── -->
      <div class="mb-usage-stats">

        <?php if (!$isPrem):
          $pctClamp = max(0, min(100, $pct));
          $ring    = 2 * M_PI * 42;
          $offset  = $ring * (1 - $pctClamp / 100);
          $ringColor = $pct >= 100 ? '#dc2626' : ($pct >= 80 ? '#c0654a' : '#2c6a54');
        ?>
        <a href="<?= APP_URL ?>/upgrade.php" class="gd-usage-ring" title="Monthly Bid Usage">
          <div class="gd-usage-ring-shell">
            <svg viewBox="0 0 100 100" class="gd-usage-svg">
              <defs>
                <filter id="mbUsageShadow" x="-20%" y="-20%" width="140%" height="140%">
                  <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="<?= $ringColor ?>" flood-opacity="0.35"/>
                </filter>
              </defs>
              <circle cx="50" cy="50" r="42" fill="none" stroke="#e8e0d1" stroke-width="9"/>
              <circle cx="50" cy="50" r="42" fill="none"
                      stroke="<?= $ringColor ?>" stroke-width="9"
                      stroke-linecap="round"
                      stroke-dasharray="<?= $ring ?>"
                      stroke-dashoffset="<?= $offset ?>"
                      transform="rotate(-90 50 50)"
                      filter="url(#mbUsageShadow)"/>
            </svg>
            <div class="gd-usage-ring-inner">
              <div class="gd-usage-pct"><?= $pctClamp ?>%</div>
              <div class="gd-usage-count"><?= $monthUsed ?>/<?= NORMAL_BID_LIMIT ?></div>
            </div>
          </div>
          <div class="gd-usage-caption">
            <div class="gd-usage-eyebrow">Monthly Usage</div>
            <!-- Bucket breakdown: free monthly allowance + purchased bids -->
            <div class="gd-usage-bucket">
              <span class="gd-usage-bk"><i data-lucide="calendar-clock"></i>Free <strong><?= $freeRemaining ?>/<?= NORMAL_BID_LIMIT ?></strong></span>
              <span class="gd-usage-bk"><i data-lucide="wallet"></i>Bought <strong class="credits"><?= $bidCredits ?></strong></span>
            </div>
            <?php if ($pct >= 100 && $bidCredits === 0): ?>
              <div class="gd-usage-note danger"><i data-lucide="alert-triangle"></i> Limit reached · Upgrade</div>
            <?php endif; ?>
          </div>
        </a>
        <?php endif; ?>

        <div class="stats-strip <?= $isPrem ? 'full' : '' ?>">
          <a href="?filter=all" class="stat-card">
            <div class="stat-icon">
              <!-- 3D Gavel (Total Bids — sage) -->
              <svg viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs>
                  <linearGradient id="mbStat-gv" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#4ea888"/>
                    <stop offset="55%" stop-color="#2c6a54"/>
                    <stop offset="100%" stop-color="#13322a"/>
                  </linearGradient>
                </defs>
                <ellipse cx="16" cy="28" rx="9" ry=".8" fill="rgba(0,0,0,.22)"/>
                <g transform="rotate(-30 16 16)">
                  <rect x="3.5" y="13" width="10" height="6" fill="url(#mbStat-gv)" stroke="#0a1f18" stroke-width=".5"/>
                  <rect x="13.5" y="14.5" width="14" height="3" fill="url(#mbStat-gv)" stroke="#0a1f18" stroke-width=".5"/>
                  <line x1="6" y1="16" x2="11" y2="16" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".85"/>
                </g>
                <rect x="5" y="22.5" width="22" height="3" fill="url(#mbStat-gv)" stroke="#0a1f18" stroke-width=".5"/>
                <line x1="8" y1="24" x2="24" y2="24" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".75"/>
              </svg>
            </div>
            <div>
              <div class="stat-num"><?= $counts['all'] ?></div>
              <div class="stat-label">Total Bids</div>
            </div>
          </a>
          <a href="?filter=accepted" class="stat-card">
            <div class="stat-icon">
              <!-- 3D Shield-Check (Accepted — coral with gold tick) -->
              <svg viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs>
                  <linearGradient id="mbStat-ck" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#e98864"/>
                    <stop offset="55%" stop-color="#c0654a"/>
                    <stop offset="100%" stop-color="#7d3a25"/>
                  </linearGradient>
                </defs>
                <ellipse cx="16" cy="29" rx="6.5" ry=".7" fill="rgba(0,0,0,.24)"/>
                <path d="M16 3 L26 6.2 V14.5 c0 6.5-4.5 10.5-10 12.5-5.5-2-10-6-10-12.5 V6.2 z" fill="url(#mbStat-ck)" stroke="#5a2a1a" stroke-width=".5"/>
                <path d="M10.5 15.5 L14.5 19.5 L21.5 12.5" fill="none" stroke="#FFD79E" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </div>
            <div>
              <div class="stat-num"><?= $counts['accepted'] ?></div>
              <div class="stat-label">Accepted</div>
            </div>
          </a>
          <a href="?filter=rejected" class="stat-card">
            <div class="stat-icon">
              <!-- 3D Ink Circle with X (Rejected) -->
              <svg viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs>
                  <linearGradient id="mbStat-xc" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#6e6e6e"/>
                    <stop offset="55%" stop-color="#3d3d3d"/>
                    <stop offset="100%" stop-color="#1a1414"/>
                  </linearGradient>
                </defs>
                <ellipse cx="16" cy="28" rx="7" ry=".7" fill="rgba(0,0,0,.24)"/>
                <circle cx="16" cy="14" r="11" fill="url(#mbStat-xc)" stroke="#000" stroke-width=".5"/>
                <path d="M11 9 L21 19 M21 9 L11 19" fill="none" stroke="#fffbf2" stroke-width="2.2" stroke-linecap="round"/>
              </svg>
            </div>
            <div>
              <div class="stat-num"><?= $counts['rejected'] ?></div>
              <div class="stat-label">Rejected</div>
            </div>
          </a>
        </div>

      </div>
      <style>
      .mb-usage-stats {
        display:grid;
        grid-template-columns:220px 1fr;
        gap:14px; align-items:start;
        margin-bottom:18px;
      }
      .mb-usage-stats:has(> .stats-strip.full:only-child) { grid-template-columns:1fr; }
      .mb-usage-stats .stats-strip { margin-bottom:0 !important; grid-template-columns:repeat(3,1fr) !important; gap:10px !important; }
      .mb-usage-stats .stat-card { text-decoration:none; color:inherit; cursor:pointer; }
      @media(max-width:900px){
        .mb-usage-stats { grid-template-columns:1fr; }
        .mb-usage-stats .stats-strip { grid-template-columns:repeat(3,1fr) !important; }
      }
      @media(max-width:560px){
        .mb-usage-stats .stats-strip { grid-template-columns:1fr !important; }
      }

      /* Circular Usage Gauge (editorial flat) */
      .gd-usage-ring{
        display:flex;align-items:center;gap:12px;
        padding:9px 12px;
        background:#fff;
        border:1px solid rgba(26,20,20,.1);
        border-left:3px solid #c0654a;
        text-decoration:none;color:inherit;
        box-shadow:0 1px 2px rgba(0,0,0,.03);
        transition:transform .2s,box-shadow .2s,border-color .2s;
      }
      .gd-usage-ring:hover{ transform:translateY(-1px); border-color:rgba(192,101,74,.35); box-shadow:0 4px 12px rgba(192,101,74,.12); }
      .gd-usage-ring-shell{
        position:relative;flex-shrink:0;
        width:56px;height:56px;
      }
      .gd-usage-svg{ width:100%;height:100%; filter:drop-shadow(0 2px 4px rgba(0,0,0,.08)); }
      .gd-usage-ring-inner{
        position:absolute;inset:0;
        display:flex;flex-direction:column;align-items:center;justify-content:center;
        line-height:1;text-align:center;
      }
      .gd-usage-pct{
        font-family:'Plus Jakarta Sans',sans-serif;
        font-size:.9rem;font-weight:800;color:#1a1414;letter-spacing:-.4px;
      }
      .gd-usage-count{
        font-family:'Inter',sans-serif;
        font-size:.5rem;font-weight:700;color:#c0654a;
        text-transform:uppercase;letter-spacing:.6px;margin-top:2px;
      }
      .gd-usage-caption{ display:flex;flex-direction:column;gap:4px;min-width:0;position:relative;z-index:1; }
      .gd-usage-eyebrow{
        font-family:'Plus Jakarta Sans',sans-serif;
        font-size:.62rem;font-weight:800;color:#1a1414;
        text-transform:uppercase;letter-spacing:1.4px;
      }
      .gd-usage-note{
        display:inline-flex;align-items:center;gap:5px;
        font-family:'Inter',sans-serif;
        font-size:.72rem;font-weight:600;
      }
      .gd-usage-note i{ width:13px;height:13px; }
      .gd-usage-note.ok{color:#059669;}
      .gd-usage-note.warn{color:#c0654a;}
      .gd-usage-note.danger{color:#dc2626;}
      .gd-usage-bucket{
        display:flex;flex-wrap:wrap;gap:4px 10px;
      }
      .gd-usage-bk{
        display:inline-flex;align-items:center;gap:4px;
        font-family:'Plus Jakarta Sans',sans-serif;
        font-size:.64rem;font-weight:700;letter-spacing:.2px;
        color:rgba(26,20,20,.6);
      }
      .gd-usage-bk i{ width:11px;height:11px;color:#2c6a54;flex-shrink:0; }
      .gd-usage-bk strong{ font-size:.74rem;font-weight:900;color:#1a1414;letter-spacing:-.2px; }
      .gd-usage-bk strong.credits{ color:#c0654a; }
      </style>

      <!-- ── Filter pills ──────────────────────────────────── -->
      <div class="filter-bar">
        <?php foreach ($filterLabels as $key => $label): ?>
        <a href="?filter=<?= $key ?>" class="filter-pill <?= $filter === $key ? 'active' : '' ?>">
          <i data-lucide="<?= $filterIcons[$key] ?>" style="width:13px;height:13px;"></i>
          <?= $label ?>
          <span class="pill-count"><?= $counts[$key] ?? 0 ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- ── Bids list / Empty ─────────────────────────────── -->
      <?php if (empty($bids)): ?>

        <div class="empty-wrap">
          <div class="empty-avatar">
            <?php
              $emptyIcon = match($filter) {
                'shortlisted' => 'star',
                'accepted'    => 'check-circle-2',
                'rejected'    => 'x-circle',
                'submitted'   => 'send',
                default       => 'gavel',
              };
            ?>
            <i data-lucide="<?= $emptyIcon ?>" style="width:36px;height:36px;color:var(--accent);"></i>
          </div>
          <div class="empty-title">
            <?= $filter === 'all' ? 'No Bids Yet' : 'No ' . ucfirst($filter) . ' Bids' ?>
          </div>
          <p class="empty-desc">
            <?php if ($filter === 'all'): ?>
              You haven't submitted any bids yet. Browse open tenders and start placing competitive bids.
            <?php elseif ($filter === 'shortlisted'): ?>
              No shortlisted bids yet — keep submitting strong, competitive quotes!
            <?php elseif ($filter === 'accepted'): ?>
              No accepted bids yet. Getting shortlisted is one step away from acceptance!
            <?php elseif ($filter === 'rejected'): ?>
              No rejected bids — great going! Keep up the competitive submissions.
            <?php else: ?>
              No <?= $filter ?> bids found right now.
            <?php endif; ?>
          </p>
          <a href="browse_tenders.php" class="btn-browse">
            <i data-lucide="search" style="width:15px;height:15px;"></i> Browse Tenders
          </a>
        </div>

      <?php else: ?>

        <div class="bid-list">
          <?php foreach ($bids as $b):
            $dLeft  = bidDaysLeft($b['deadline']);
            $passed = $dLeft <= 0;
            $bStatus = $b['status'];
            $sc = $statusColors[$bStatus] ?? $statusColors['submitted'];

            $chipBg    = $passed ? 'rgba(148,163,184,.1)' : ($dLeft <= 3 ? 'rgba(239,68,68,.1)' : ($dLeft <= 7 ? 'rgba(245,158,11,.1)' : 'rgba(16,185,129,.1)'));
            $chipColor = $passed ? 'var(--ink-4)' : ($dLeft <= 3 ? 'var(--err)' : ($dLeft <= 7 ? '#D97706' : 'var(--ok)'));
            $chipIcon  = $passed ? 'clock-x' : ($dLeft <= 3 ? 'flame' : 'clock');
            $chipText  = $passed ? 'Deadline passed' : ($dLeft === 1 ? '1 day left' : "{$dLeft} days left");
          ?>

          <div class="bcard bcard-<?= $bStatus ?>">

            <!-- Gradient header band -->
            <div class="bcard-head">
              <div class="bcard-head-left">
                <a href="tender_detail.php?id=<?= (int)$b['tender_id'] ?>" class="bcard-title"><?= e($b['title']) ?></a>
                <div class="bcard-id-chips">
                  <?php if (!empty($b['tender_pid'])): ?>
                  <a href="<?= APP_URL ?>/profile/tender.php?id=<?= e($b['tender_pid']) ?>" target="_blank" class="bcard-id-chip" title="View tender">
                    <i data-lucide="file-text" style="width:10px;height:10px"></i><?= e($b['tender_pid']) ?>
                  </a>
                  <?php endif; ?>
                  <?php if (!empty($b['bid_pid'])): ?>
                  <a href="<?= APP_URL ?>/profile/bid.php?id=<?= e($b['bid_pid']) ?>" target="_blank" class="bcard-id-chip" title="View bid">
                    <i data-lucide="gavel" style="width:10px;height:10px"></i><?= e($b['bid_pid']) ?>
                  </a>
                  <?php endif; ?>
                </div>
              </div>
              <div class="bcard-head-right">
                <div class="bid-amount-num">₹<?= number_format(calculateEffectiveBidTotal($b['quoted_price'], $b['gst_inclusive'] ?? 0, $myCommRate)) ?></div>
                <div class="bid-amount-sub">Your quoted price</div>
              </div>
            </div>

            <!-- Body: meta + status hint -->
            <div class="bcard-body">
              <div class="bcard-meta">
                <span class="meta-item"><i data-lucide="map-pin" style="width:12px;height:12px;color:#c0654a;"></i><?= e($b['city']) ?><?= $b['state'] ? ', ' . e($b['state']) : '' ?><?= !empty($b['pincode']) ? ' - ' . e($b['pincode']) : '' ?></span>
                <span class="meta-item"><i data-lucide="shield" style="width:12px;height:12px;color:#2c6a54;"></i><?= e($b['security_type'] ?? '—') ?></span>
                <span class="meta-item"><i data-lucide="indian-rupee" style="width:12px;height:12px;color:#2c6a54;"></i><?= formatBudgetRange($b['value_min'], $b['value_max'], false) ?></span>
                <span class="meta-item"><i data-lucide="calendar-x" style="width:12px;height:12px;color:#c0654a;"></i>Deadline: <?= date('d M Y', strtotime($b['deadline'])) ?></span>
                <span class="meta-item"><i data-lucide="calendar-check" style="width:12px;height:12px;color:#2c6a54;"></i>Bid placed: <?= date('d M Y', strtotime($b['created_at'])) ?></span>
              </div>
              <span class="status-hint" style="background:<?= $sc['bg'] ?>;color:<?= $sc['text'] ?>;border-color:<?= $sc['border'] ?>;">
                <i data-lucide="<?= $statusIcons[$bStatus] ?? 'info' ?>" style="width:12px;height:12px;"></i>
                <?= $statusMsg[$bStatus] ?? ucfirst($bStatus) ?>
              </span>
            </div>

            <!-- Footer: status + deadline + actions -->
            <div class="bcard-foot">
              <div class="bcard-foot-left">
                <span class="status-pill" style="background:<?= $sc['bg'] ?>;color:<?= $sc['text'] ?>;border-color:<?= $sc['border'] ?>;">
                  <i data-lucide="<?= $statusIcons[$bStatus] ?? 'info' ?>" style="width:12px;height:12px;"></i>
                  <?= ucfirst($bStatus) ?>
                </span>
                <span class="deadline-chip" style="background:<?= $chipBg ?>;color:<?= $chipColor ?>;">
                  <i data-lucide="<?= $chipIcon ?>" style="width:11px;height:11px;"></i><?= $chipText ?>
                </span>
              </div>
              <div class="bcard-foot-right">
                <?php if ($bStatus === 'submitted' && !$passed): ?>
                  <a href="submit_bid.php?tender_id=<?= (int)$b['tender_id'] ?>&edit=1" class="btn-edit">
                    <i data-lucide="pencil" style="width:12px;height:12px;"></i> Edit
                  </a>
                  <button class="btn-withdraw" onclick="openWithdrawModal(<?= (int)$b['id'] ?>,'<?= e(addslashes($b['title'])) ?>')">
                    <i data-lucide="ban" style="width:12px;height:12px;"></i> Withdraw
                  </button>
                <?php endif; ?>
                <?php if ($bStatus === 'accepted'): ?>
                  <a href="../payment_confirmation.php?tender_id=<?= (int)$b['tender_id'] ?>" class="btn-deal">
                    <i data-lucide="handshake" style="width:14px;height:14px;"></i> View Deal
                  </a>
                <?php endif; ?>
              </div>
            </div>

          </div>

          <?php endforeach; ?>
        </div>

      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- Hidden withdraw form -->
<form method="POST" action="<?= APP_URL ?>/api/bids.php" id="withdrawForm" style="display:none;">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="withdraw_bid">
  <input type="hidden" name="bid_id" id="withdrawBidId">
</form>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
lucide.createIcons();
function openWithdrawModal(bidId, title) {
  document.getElementById('withdrawBidId').value = bidId;
  document.getElementById('withdrawBidName').innerHTML =
    'You are withdrawing your bid for <strong>"' + (title || '').replace(/[<>"]/g,'') +
    '"</strong>. This action <strong>cannot be undone</strong>. Once withdrawn, you\'ll need to submit a new bid if you change your mind.';
  document.getElementById('withdrawModal').classList.add('open');
  document.body.style.overflow = 'hidden';
  if (typeof lucide !== 'undefined') lucide.createIcons();
}
function closeWithdrawModal() {
  document.getElementById('withdrawModal').classList.remove('open');
  document.body.style.overflow = '';
}
document.getElementById('confirmWithdrawBtn').addEventListener('click', function(){
  this.innerHTML = '<i data-lucide="loader" style="width:14px;height:14px;animation:spin 1s linear infinite"></i> Withdrawing…';
  this.disabled  = true;
  if (typeof lucide !== 'undefined') lucide.createIcons();
  document.getElementById('withdrawForm').submit();
});
document.getElementById('withdrawModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeWithdrawModal();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeWithdrawModal(); });
</script>
</body>
</html>

