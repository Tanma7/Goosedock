<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';
require_once __DIR__ . '/../config/public_ids.php';

$db         = getDB();
$uid        = currentUserId();
$user       = currentUser();
$isPrem     = isPremium();

/* ── Commission Due (Task 6) ────────────────────────────── */
require_once __DIR__ . '/../config/commissions.php';
generateDueCommissions($db);
$commSummary = agencyCommissionSummary($db, (int)currentUserId());
$commDue = $db->prepare(
    "SELECT c.amount, c.status, c.period_month, c.commission_type, c.month_index,
            t.title, t.public_id AS tender_pid
     FROM commissions c
     JOIN accepted_deals d ON d.id=c.deal_id
     JOIN tenders t ON t.id=d.tender_id
     WHERE c.agency_id=? AND c.status='pending'
     ORDER BY c.period_month ASC LIMIT 8"
);
$commDue->execute([(int)currentUserId()]);
$commDueRows = $commDue->fetchAll(PDO::FETCH_ASSOC);
$myCommRate = $isPrem ? (COMMISSION_PREMIUM_PCT / 100) : (COMMISSION_NORMAL_PCT / 100);

/* ── Stats ──────────────────────────────────────────────── */
$stmt = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ?");
$stmt->execute([$uid]); $totalBids = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND status = 'accepted'");
$stmt->execute([$uid]); $acceptedBids = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND status = 'submitted'");
$stmt->execute([$uid]); $pendingBids = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM accepted_deals WHERE agency_id = ?");
$stmt->execute([$uid]); $dealsDone = (int)$stmt->fetchColumn();

/* ── Monthly bid usage (active bids only — withdrawn/rejected/cancelled-tender bids excluded) ── */
$monthUsed = countActiveBidsThisMonth($uid);
$pct = $isPrem ? 0 : min(100, (int)(($monthUsed / NORMAL_BID_LIMIT) * 100));

/* ── Agency profile data + GooseDock Score ────────────────── */
require_once __DIR__ . '/../config/agency_scorecard.php';
$stmt = $db->prepare("SELECT * FROM agencies WHERE user_id = ?");
$stmt->execute([$uid]); $agRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$agencyCity = $agRow['city'] ?? '';
$gdScore    = agencyScorecard($agRow);

/* ── Bid Summary data ──────────────────────────────────── */
ensureBidConsumedColumn();
$bsSt = $db->prepare("SELECT COALESCE(bid_credits,0), COALESCE(bids_consumed,0) FROM users WHERE id=?");
$bsSt->execute([$uid]);
$bsRow        = $bsSt->fetch(PDO::FETCH_NUM);
$bidCredits   = (int)($bsRow[0] ?? 0);
$bidsConsumed = (int)($bsRow[1] ?? 0);

$freePerMonth   = NORMAL_BID_LIMIT;                          // 3 per month (free plan)
$freeRemaining  = max(0, $freePerMonth - $monthUsed);         // free slots left this month
$totalAssigned  = $isPrem ? null : ($freePerMonth + $bidCredits);
$totalRemaining = $isPrem ? null : ($freeRemaining + $bidCredits);
$bidUsagePctBar = (!$isPrem && $totalAssigned > 0)
    ? min(100, (int)round($monthUsed / $totalAssigned * 100))
    : 0;

/* ── Win rate ───────────────────────────────────────────── */
$winRate = $totalBids > 0 ? round(($acceptedBids / $totalBids) * 100) : 0;

/* ── Premium subscription dates ─────────────────────────── */
ensurePremiumDateColumns();
$premStartDate = null;
$premEndDate   = null;
$premDaysLeft  = null;
$premExpired   = false;
$premExpiring  = false;
$pstmt = $db->prepare("SELECT premium_start_date, premium_end_date FROM users WHERE id = ?");
$pstmt->execute([$uid]);
$prow = $pstmt->fetch(PDO::FETCH_ASSOC);
if ($prow) {
    $premStartDate = $prow['premium_start_date'];
    $premEndDate   = $prow['premium_end_date'];
    if ($premEndDate) {
        $endTs        = strtotime($premEndDate);
        $premDaysLeft = (int)ceil(($endTs - time()) / 86400);
        $premExpired  = $endTs < time();
        $premExpiring = !$premExpired && $premDaysLeft <= 7;
    }
}

/* ── Available tenders ──────────────────────────────────── */
// public_id may not exist on older DBs — probe defensively
$_hasTenderPid = false;
try {
    $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tenders' AND column_name='public_id'");
    $st->execute(); $_hasTenderPid = (bool)$st->fetchColumn();
} catch (Throwable $e) {}
$_pidCol = $_hasTenderPid ? 't.public_id' : "'' AS public_id";

$stmtT = $db->prepare(
    "SELECT t.id, $_pidCol, t.title, t.city, t.state, t.pincode, t.num_guards, t.value_min, t.value_max, t.deadline, t.deadline_datetime, t.is_high_ticket, t.created_at,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count,
            (SELECT id FROM bids WHERE tender_id = t.id AND agency_id = ? AND status != 'withdrawn' ORDER BY id DESC LIMIT 1) AS my_bid_id
     FROM tenders t
     WHERE t.status = 'live' AND t.deadline >= CURDATE() AND (t.is_high_ticket = 0 OR ? = 1)
     ORDER BY t.created_at DESC LIMIT 5"
);
$stmtT->execute([$uid, $isPrem ? 1 : 0]);
$recentTenders = $stmtT->fetchAll();

/* ── My recent bids ─────────────────────────────────────── */
$stmtB = $db->prepare(
    "SELECT b.id, b.public_id AS bid_pid, b.quoted_price, b.gst_inclusive, b.status, b.created_at,
            t.id AS tender_id, t.public_id AS tender_pid, t.title, t.city, t.state, t.pincode, t.deadline, t.deadline_datetime
     FROM bids b JOIN tenders t ON t.id = b.tender_id
     WHERE b.agency_id = ? ORDER BY b.created_at DESC LIMIT 5"
);
$stmtB->execute([$uid]);
$recentBids = $stmtB->fetchAll();

/* ── Tender Budget Center ──────────────────────────────── */
$_tbcStmt = $db->prepare(
    "SELECT t.id, t.public_id AS tender_pid, t.title, t.city, t.state,
            t.security_type, t.value_min, t.value_max,
            t.deadline, t.deadline_datetime, t.status AS tender_status, t.num_guards,
            b.id AS bid_id, b.public_id AS bid_pid, b.quoted_price,
            b.gst_inclusive, b.status AS bid_status, b.created_at AS bid_date
     FROM bids b
     JOIN tenders t ON t.id = b.tender_id
     WHERE b.agency_id = ? AND b.status != 'withdrawn'
     ORDER BY t.deadline ASC"
);
$_tbcStmt->execute([$uid]);
$_tbcRows = $_tbcStmt->fetchAll();

foreach ($_tbcRows as &$_tb) {
    $_mid = ((float)$_tb['value_min'] + (float)$_tb['value_max']) / 2.0;
    $_dv  = $_tb['deadline_datetime'] ?? $_tb['deadline'];
    $_dl  = daysUntilDeadline($_dv);
    $_q   = (float)$_tb['quoted_price'];
    $_tb['_mid']  = $_mid;
    $_tb['_days'] = $_dl;
    $_tb['_pct']  = $_mid > 0 ? min(200, (int)round($_q / $_mid * 100)) : 0;
    $_tb['_gap']  = abs($_mid - $_q);
    $_tb['_dv']   = $_dv;
}
unset($_tb);

$_tbcActive = 0; $_tbcTotalBudget = 0.0; $_tbcTotalQuote = 0.0; $_tbcClosing = 0;
$_tbcHighest = $_tbcLowest = $_tbcNearest = $_tbcMostComp = null;
$_tbcHighestAmt = 0.0; $_tbcLowestAmt = PHP_INT_MAX;
$_tbcNearDays = PHP_INT_MAX; $_tbcSmallGap = PHP_INT_MAX;

foreach ($_tbcRows as $_tb) {
    if ($_tb['bid_status'] === 'rejected') continue;
    $_tbcActive++;
    $_tbcTotalBudget += $_tb['_mid'];
    $_tbcTotalQuote  += (float)$_tb['quoted_price'];
    if ($_tb['_days'] >= 0 && $_tb['_days'] <= 3) $_tbcClosing++;
    if ($_tb['_mid'] > $_tbcHighestAmt)   { $_tbcHighestAmt = $_tb['_mid']; $_tbcHighest = $_tb; }
    if ($_tb['_mid'] < $_tbcLowestAmt)    { $_tbcLowestAmt  = $_tb['_mid']; $_tbcLowest  = $_tb; }
    if ($_tb['_gap'] < $_tbcSmallGap)     { $_tbcSmallGap   = $_tb['_gap']; $_tbcMostComp = $_tb; }
    if ($_tb['_days'] >= 0 && $_tb['_days'] < $_tbcNearDays) { $_tbcNearDays = $_tb['_days']; $_tbcNearest = $_tb; }
}
$_tbcAvg = $_tbcActive > 0 ? $_tbcTotalBudget / $_tbcActive : 0;

function tbcFmt(float $v): string {
    if ($v >= 10000000) return '₹' . rtrim(rtrim(number_format($v/10000000, 2, '.', ','), '0'), '.') . ' Cr';
    if ($v >= 100000)   return '₹' . rtrim(rtrim(number_format($v/100000,   2, '.', ','), '0'), '.') . ' L';
    if ($v >= 1000)     return '₹' . number_format($v/1000, 0) . 'K';
    return '₹' . number_format($v, 0);
}
function tbcBudgetLabel(float $max): array {
    if ($max >= 1000000)  return ['HIGH BUDGET',   '#2c6a54', 'rgba(44,106,84,.1)'];
    if ($max >= 200000)   return ['MED BUDGET',    '#d97706', 'rgba(217,119,6,.1)'];
    return                       ['LOW BUDGET',    '#6b7280', 'rgba(107,114,128,.1)'];
}
function tbcBarColor(int $pct): string {
    if ($pct >= 95) return '#dc2626';
    if ($pct >= 80) return '#c0654a';
    if ($pct >= 60) return '#d97706';
    return '#2c6a54';
}

$flash = getFlash();
$sc = [
    'submitted'   => 'info',
    'shortlisted' => 'warning',
    'accepted'    => 'success',
    'rejected'    => 'danger',
    'withdrawn'   => 'danger',
];

$firstName = explode(' ', $user['name'])[0];
$agencyPin = $user['agency_pin'] ?? ensureAgencyPin($uid);
$activeNav = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Agency Dashboard — GooseDock</title>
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
</head>
<body>

<div class="app-shell">

  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

  <!-- ── Main ───────────────────────────────────────────── -->
  <div class="main-content">

    <!-- Topbar -->
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Agency Workspace</div>
          <h1 class="gd-topbar-title">Dashboard <span class="gd-topbar-accent">/</span> <em>Welcome back, <?= e($firstName) ?></em></h1>
          <?php if ($agencyPin): ?>
          <div style="margin-top:4px;"><?= agencyPinBadgeAssets() ?><?= agencyPinBadge($agencyPin, true) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="topbar-right">
        <!-- STATUS — Instagram-style story icon, matches homepage -->
        <button class="nav-status gd-story-btn" type="button" aria-label="Daily Updates" onclick="alert('Daily updates from GooseDock team — coming soon!')">
          <svg class="gd-story-svg" viewBox="0 0 28 28" aria-hidden="true">
            <defs>
              <linearGradient id="gdStoryRingAgency" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0%"  stop-color="#ec4899"/>
                <stop offset="35%" stop-color="#f59e0b"/>
                <stop offset="70%" stop-color="#ec4899"/>
                <stop offset="100%" stop-color="#a855f7"/>
              </linearGradient>
            </defs>
            <circle cx="14" cy="14" r="11" fill="none" stroke="url(#gdStoryRingAgency)" stroke-width="2.2" stroke-dasharray="3 2.4" stroke-linecap="round"/>
            <circle cx="14" cy="14" r="6.4" fill="#ec4899"/>
            <line x1="14" y1="10.6" x2="14" y2="17.4" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>
            <line x1="10.6" y1="14" x2="17.4" y2="14" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>
            <circle cx="22.2" cy="6" r="4" fill="#3b82f6" stroke="#fff" stroke-width="1.2"/>
            <polygon points="20.9,4.2 20.9,7.8 23.9,6" fill="#fff"/>
          </svg>
          <span class="nav-tip">Daily Updates</span>
        </button>

        <!-- NOTIFICATION — round white capsule, matches homepage -->
        <a href="<?= APP_URL ?>/notifications.php" class="nav-notif" aria-label="Notifications">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
            <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
          </svg>
          <?php if ($notifCount > 0): ?><span class="nav-notif-dot"></span><?php endif; ?>
          <span class="nav-tip">Notifications</span>
        </a>

        <!-- BLOG — articles & insights, matches homepage -->
        <a href="<?= APP_URL ?>/blogs.php" class="nav-blog" aria-label="Our Blogs">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M4 22h14a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/>
            <path d="M18 14h-8"/>
            <path d="M15 18h-5"/>
            <path d="M10 6h8v4h-8V6z"/>
          </svg>
          <span class="nav-tip">Our Blogs</span>
        </a>

        <?php /* Topbar "Browse Tenders" CTA removed — already accessible via sidebar nav + Agency Profile card CTA */ ?>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <!-- Page content -->
    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-6);">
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
      .prem-ticker{background:#2c6a54;border:1px solid rgba(0,0,0,.07);border-left:3px solid #c0654a;border-right:3px solid #c0654a;height:34px;display:flex;align-items:center;overflow:hidden;position:relative;margin-bottom:var(--space-6);box-shadow:0 6px 16px rgba(0,0,0,.15)}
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

      <!-- ── Agency Profile Card ───────────────────────────── -->
      <section class="dash-section" style="margin-bottom:18px">
      <div class="ag-card<?= $isPrem && !$premExpired ? ' is-premium' : '' ?><?= ($isPrem && $premExpired) ? ' is-expired' : '' ?>">

          <!-- ① Identity -->
          <div class="ag-identity">
            <div class="ag-id-glow-top"></div>
            <div class="ag-id-glow-bot"></div>
            <div class="ag-avatar">
              <span><?= strtoupper(substr($user['name'], 0, 1)) ?></span>
              <i class="ag-avatar-badge" data-lucide="shield-check"></i>
            </div>
            <div class="ag-info">
              <div class="ag-info-eyebrow"><i data-lucide="zap"></i> Agency Profile</div>
              <div class="ag-name"><?= e($user['name']) ?></div>
              <?php if ($agencyCity): ?>
              <div class="ag-loc"><i data-lucide="map-pin"></i> <?= e($agencyCity) ?></div>
              <?php endif; ?>
              <div class="ag-badges">
                <?php if ($isPrem && !$premExpired): ?>
                <span class="ag-tier ag-tier-prem"><i data-lucide="crown"></i> Premium Agency</span>
                <?php elseif ($isPrem && $premExpired): ?>
                <span class="ag-tier ag-tier-exp"><i data-lucide="clock"></i> Plan Expired</span>
                <?php else: ?>
                <span class="ag-tier">Standard Plan</span>
                <?php endif; ?>
                <span class="ag-verified"><i data-lucide="check-circle-2"></i> Verified</span>
              </div>
              <?php if (!empty($user['created_at'])): ?>
              <div class="ag-since"><i data-lucide="calendar"></i> Since <?= date('d M Y', strtotime($user['created_at'])) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <!-- ② Stats 2×2 -->
          <div class="ag-stats">
            <a href="<?= APP_URL ?>/agency/edit_profile.php" class="ag-stat ag-s-coral" title="GooseDock Score — click to improve">
              <div class="ag-stat-inner">
                <i data-lucide="shield-check" class="ag-stat-ico"></i>
                <div class="ag-stat-num" style="color:<?= e($gdScore['tier']['color']) ?>"><?= (int)$gdScore['total'] ?><sub>/100</sub></div>
                <div class="ag-stat-lbl">GD Score</div>
              </div>
            </a>
            <a href="<?= APP_URL ?>/agency/my_bids.php" class="ag-stat ag-s-sage" title="Bid win rate">
              <div class="ag-stat-inner">
                <i data-lucide="trophy" class="ag-stat-ico"></i>
                <div class="ag-stat-num"><?= $winRate ?><sub style="font-size:.5em;font-weight:700;letter-spacing:0;color:rgba(26,20,20,.4)">%</sub></div>
                <div class="ag-stat-lbl">Win Rate</div>
              </div>
            </a>
            <a href="<?= APP_URL ?>/agency/my_bids.php" class="ag-stat ag-s-green" title="Total bids placed">
              <div class="ag-stat-inner">
                <i data-lucide="gavel" class="ag-stat-ico"></i>
                <div class="ag-stat-num"><?= $totalBids ?></div>
                <div class="ag-stat-lbl">Total Bids</div>
              </div>
            </a>
            <a href="<?= APP_URL ?>/agency/my_bids.php?filter=accepted" class="ag-stat ag-s-gold" title="Deals closed">
              <div class="ag-stat-inner">
                <i data-lucide="handshake" class="ag-stat-ico"></i>
                <div class="ag-stat-num"><?= $dealsDone ?></div>
                <div class="ag-stat-lbl">Deals Closed</div>
              </div>
            </a>
          </div>

          <!-- ③ Subscription -->
          <div class="ag-sub<?= $premExpired ? ' ag-sub-expired' : ($premExpiring ? ' ag-sub-expiring' : '') ?>">
            <div class="ag-sub-hd">
              <?php if ($premExpired): ?><i data-lucide="x-circle"></i>
              <?php elseif ($premExpiring): ?><i data-lucide="alert-triangle"></i>
              <?php elseif ($isPrem): ?><i data-lucide="crown"></i>
              <?php else: ?><i data-lucide="user-check"></i><?php endif; ?>
              <span><?= $isPrem ? 'Premium Plan' : 'Subscription' ?></span>
            </div>
            <div class="ag-sub-body">
              <?php if (!$isPrem): ?>
                <div class="ag-sub-plan">Standard Plan</div>
                <div class="ag-sub-status ag-sub-active"><i data-lucide="check-circle-2"></i> Active</div>
                <a href="<?= APP_URL ?>/upgrade.php" class="ag-sub-upgrade"><i data-lucide="zap"></i> Go Premium</a>
              <?php elseif ($premExpired): ?>
                <div class="ag-sub-plan">Plan Expired</div>
                <div class="ag-sub-status ag-sub-red"><i data-lucide="x-circle"></i> Expired</div>
                <?php if ($premEndDate): ?>
                <div class="ag-sub-date"><i data-lucide="calendar-x"></i> <?= date('d M Y', strtotime($premEndDate)) ?></div>
                <?php endif; ?>
                <a href="<?= APP_URL ?>/upgrade.php" class="ag-sub-upgrade ag-sub-upgrade-warn"><i data-lucide="refresh-cw"></i> Renew Now</a>
              <?php elseif ($premDaysLeft !== null): ?>
                <div class="ag-sub-days"><?= $premDaysLeft ?><span> day<?= $premDaysLeft === 1 ? '' : 's' ?></span></div>
                <?php if ($premExpiring): ?>
                <div class="ag-sub-status ag-sub-warn"><i data-lucide="alert-triangle"></i> Expiring Soon</div>
                <?php else: ?>
                <div class="ag-sub-status ag-sub-active"><i data-lucide="check-circle-2"></i> Active</div>
                <?php endif; ?>
                <?php if ($premStartDate): ?><div class="ag-sub-date"><i data-lucide="calendar-check"></i> <?= date('d M Y', strtotime($premStartDate)) ?></div><?php endif; ?>
                <?php if ($premEndDate): ?><div class="ag-sub-date"><i data-lucide="calendar-x"></i> <?= date('d M Y', strtotime($premEndDate)) ?></div><?php endif; ?>
              <?php else: ?>
                <div class="ag-sub-status ag-sub-active"><i data-lucide="infinity"></i> Active</div>
              <?php endif; ?>
            </div>
          </div>

          <!-- ④ Actions -->
          <div class="ag-actions">
            <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="ag-cta">
              <i data-lucide="search"></i>
              <span>Browse Tenders</span>
              <i data-lucide="arrow-right" class="ag-cta-arr"></i>
            </a>
            <a href="<?= APP_URL ?>/agency/edit_profile.php" class="ag-cta-ghost">
              <i data-lucide="edit-2"></i>
              <span>Edit Profile</span>
            </a>
            <?php if (!$isPrem || $premExpired): ?>
            <a href="<?= APP_URL ?>/upgrade.php" class="ag-cta-ghost ag-cta-premium">
              <i data-lucide="crown"></i>
              <span>Go Premium</span>
            </a>
            <?php endif; ?>
          </div>

        </div>

        <style>
        /* ══ Agency Profile Card v4 — 4-Zone Command Layout ══ */
        .ag-card{display:flex;align-items:stretch;background:#fff;border:1px solid rgba(26,20,20,.09);border-left:0;border-radius:0;box-shadow:0 4px 20px rgba(44,106,84,.08),0 1px 4px rgba(0,0,0,.04);overflow:hidden;position:relative;transition:box-shadow .3s}
        .ag-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,#2c6a54 0%,#c0654a 48%,#d4a017 100%);z-index:3}
        .ag-card:hover{box-shadow:0 8px 30px rgba(44,106,84,.11),0 2px 6px rgba(0,0,0,.05)}
        .ag-card.is-premium::before{background:linear-gradient(180deg,#d4a017 0%,#c0654a 48%,#2c6a54 100%)}
        .ag-card.is-expired::before{background:linear-gradient(180deg,#dc2626 0%,#d97706 48%,#c0654a 100%)}
        .ag-card.is-premium{background:linear-gradient(160deg,#fffaef 0%,#fff 55%,#fffaef 100%)}

        .ag-identity{display:flex;align-items:center;gap:14px;padding:18px 22px 18px 26px;background:linear-gradient(145deg,#0d120d 0%,#132016 45%,#0a1108 100%);border-right:1px solid rgba(255,255,255,.06);min-width:225px;max-width:265px;flex-shrink:0;position:relative;overflow:hidden;z-index:1}
        .ag-id-glow-top{position:absolute;top:-50px;right:-20px;width:150px;height:150px;background:radial-gradient(circle,rgba(44,106,84,.25) 0%,transparent 65%);pointer-events:none}
        .ag-id-glow-bot{position:absolute;bottom:-40px;left:10px;width:120px;height:120px;background:radial-gradient(circle,rgba(212,160,23,.18) 0%,transparent 65%);pointer-events:none}
        .ag-avatar{position:relative;flex-shrink:0;width:56px;height:56px;border-radius:8px;background:linear-gradient(135deg,#2c6a54 0%,#c0654a 55%,#1f5742 100%);display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:1.5rem;color:#fff;letter-spacing:-1px;box-shadow:0 0 0 2px rgba(44,106,84,.28),0 6px 18px rgba(44,106,84,.4),inset 0 1.5px 0 rgba(255,255,255,.22);border-bottom:3px solid #13322a;transition:transform .25s cubic-bezier(.4,0,.2,1);user-select:none;z-index:1}
        .ag-avatar:hover{transform:scale(1.06) rotate(-1deg)}
        .ag-avatar-badge{position:absolute;bottom:-5px;right:-5px;width:20px;height:20px;padding:3.5px;background:linear-gradient(135deg,#2c6a54,#d4a017);color:#fff;border:2px solid #0d120d;border-radius:50%;box-shadow:0 2px 8px rgba(44,106,84,.5)}
        .ag-info{display:flex;flex-direction:column;gap:2px;min-width:0;position:relative;z-index:1}
        .ag-info-eyebrow{display:inline-flex;align-items:center;gap:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:800;color:#4ea888;letter-spacing:1.4px;text-transform:uppercase;line-height:1;margin-bottom:1px}
        .ag-info-eyebrow i{width:9px;height:9px}
        .ag-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:900;color:#FAF9F5;letter-spacing:-.3px;line-height:1.2;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:172px}
        .ag-loc{display:inline-flex;align-items:center;gap:4px;font-family:'Inter',sans-serif;font-size:.6rem;font-weight:500;color:rgba(250,249,245,.38);margin-top:1px}
        .ag-loc i{width:9px;height:9px;color:#c0654a}
        .ag-badges{display:flex;flex-wrap:wrap;gap:4px;margin-top:5px}
        .ag-tier{display:inline-flex;align-items:center;gap:3px;padding:2.5px 8px;background:rgba(26,20,20,.25);border:1px solid rgba(255,255,255,.1);border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;color:rgba(250,249,245,.55);letter-spacing:.7px;text-transform:uppercase;white-space:nowrap}
        .ag-tier i{width:8px;height:8px}
        .ag-tier-prem{background:linear-gradient(90deg,rgba(212,160,23,.25),rgba(192,101,74,.22));border-color:rgba(212,160,23,.42);color:#FFD79E}
        .ag-tier-exp{background:rgba(220,38,38,.2);border-color:rgba(220,38,38,.35);color:#fca5a5}
        .ag-verified{display:inline-flex;align-items:center;gap:3px;padding:2.5px 8px;background:rgba(44,106,84,.28);border:1px solid rgba(44,106,84,.4);border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;color:rgba(160,220,190,.9);letter-spacing:.7px;text-transform:uppercase;white-space:nowrap}
        .ag-verified i{width:8px;height:8px}
        .ag-since{display:inline-flex;align-items:center;gap:5px;margin-top:6px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.59rem;font-weight:600;color:rgba(250,249,245,.35);letter-spacing:.3px}
        .ag-since i{width:10px;height:10px}

        .ag-stats{display:grid;grid-template-columns:1fr 1fr;grid-template-rows:1fr 1fr;flex:1;border-right:1px solid rgba(26,20,20,.08);position:relative;z-index:1}
        .ag-stat{display:flex;align-items:center;justify-content:center;text-decoration:none !important;color:inherit;border-right:1px solid rgba(26,20,20,.07);border-bottom:1px solid rgba(26,20,20,.07);padding:11px 12px;transition:background .18s;position:relative;overflow:hidden;cursor:pointer}
        .ag-stat:nth-child(even){border-right:0}
        .ag-stat:nth-child(3),.ag-stat:nth-child(4){border-bottom:0}
        .ag-stat::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;transition:height .22s,opacity .22s}
        .ag-stat:hover::before{height:100%;opacity:.06}
        .ag-s-sage::before{background:#2c6a54}.ag-s-coral::before{background:#c0654a}.ag-s-green::before{background:#059669}.ag-s-gold::before{background:#d97706}
        .ag-stat-inner{display:flex;flex-direction:column;align-items:center;gap:2px;position:relative;z-index:1}
        .ag-stat-ico{width:15px;height:15px;flex-shrink:0;opacity:.35;transition:color .15s,opacity .15s;margin-bottom:1px}
        .ag-s-sage:hover .ag-stat-ico{color:#2c6a54;opacity:1}.ag-s-coral:hover .ag-stat-ico{color:#c0654a;opacity:1}.ag-s-green:hover .ag-stat-ico{color:#059669;opacity:1}.ag-s-gold:hover .ag-stat-ico{color:#d97706;opacity:1}
        .ag-stat-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.4rem;font-weight:900;color:#1a1414;line-height:1;letter-spacing:-.5px;transition:color .15s}
        .ag-s-sage:hover .ag-stat-num{color:#2c6a54}.ag-s-coral:hover .ag-stat-num{color:#c0654a}.ag-s-green:hover .ag-stat-num{color:#059669}.ag-s-gold:hover .ag-stat-num{color:#d97706}
        .ag-stat-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:800;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.7px;white-space:nowrap;text-align:center}

        .ag-sub{display:flex;flex-direction:column;border-right:1px solid rgba(26,20,20,.08);min-width:155px;max-width:185px;flex-shrink:0;position:relative;z-index:1;overflow:hidden}
        .ag-sub-hd{display:flex;align-items:center;gap:7px;padding:10px 14px 9px;background:rgba(44,106,84,.04);border-bottom:1px solid rgba(44,106,84,.1);font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;color:rgba(26,20,20,.48);letter-spacing:.9px;text-transform:uppercase}
        .ag-sub-hd i{width:12px;height:12px;flex-shrink:0}
        .ag-sub.ag-sub-expired .ag-sub-hd{background:rgba(220,38,38,.04);border-bottom-color:rgba(220,38,38,.15);color:#dc2626}
        .ag-sub.ag-sub-expiring .ag-sub-hd{background:rgba(217,119,6,.04);border-bottom-color:rgba(217,119,6,.18);color:#d97706}
        .ag-sub-body{display:flex;flex-direction:column;gap:4px;padding:10px 14px;flex:1}
        .ag-sub-plan{font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;color:#1a1414;line-height:1.2}
        .ag-sub-days{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.35rem;font-weight:900;color:#2c6a54;line-height:1;letter-spacing:-.5px}
        .ag-sub-days span{font-size:.55rem;font-weight:700;color:rgba(26,20,20,.5);letter-spacing:.1px;margin-left:1px}
        .ag-sub-status{display:inline-flex;align-items:center;gap:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase}
        .ag-sub-status i{width:10px;height:10px}
        .ag-sub-active{color:#059669}.ag-sub-warn{color:#d97706}.ag-sub-red{color:#dc2626}
        .ag-sub-date{display:inline-flex;align-items:center;gap:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:600;color:rgba(26,20,20,.38)}
        .ag-sub-date i{width:9px;height:9px;opacity:.6}
        .ag-sub-upgrade{display:inline-flex;align-items:center;gap:5px;margin-top:4px;padding:5px 10px;background:linear-gradient(135deg,#2c6a54,#1f5742);color:#FAF9F5 !important;text-decoration:none !important;border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;border-bottom:2px solid #c0654a;transition:transform .15s}
        .ag-sub-upgrade:hover{transform:translateY(-1px)}
        .ag-sub-upgrade i{width:10px;height:10px}
        .ag-sub-upgrade-warn{background:linear-gradient(135deg,#c0654a,#8a3d27);border-bottom-color:#2c6a54}

        .ag-actions{display:flex;flex-direction:column;align-items:stretch;justify-content:center;gap:6px;padding:14px 16px;flex-shrink:0;position:relative;z-index:1;min-width:152px}
        .ag-cta{display:inline-flex;align-items:center;gap:8px;padding:9px 14px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);color:#FAF9F5 !important;text-decoration:none !important;border-radius:0;border:1px solid #1f5742;border-bottom:3px solid #c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;box-shadow:0 3px 10px rgba(44,106,84,.3);transition:transform .15s,box-shadow .15s;white-space:nowrap}
        .ag-cta:hover{transform:translateY(-1px);box-shadow:0 5px 16px rgba(44,106,84,.42)}
        .ag-cta i[data-lucide]{width:12px;height:12px;flex-shrink:0}
        .ag-cta-arr{opacity:.7;margin-left:auto;transition:transform .15s}
        .ag-cta:hover .ag-cta-arr{transform:translateX(2px)}
        .ag-cta-ghost{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;background:transparent;color:rgba(26,20,20,.6) !important;text-decoration:none !important;border-radius:0;border:1px solid rgba(26,20,20,.12);font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;transition:all .15s;white-space:nowrap}
        .ag-cta-ghost:hover{background:rgba(26,20,20,.04);color:#1a1414 !important;border-color:rgba(26,20,20,.22)}
        .ag-cta-ghost i[data-lucide]{width:12px;height:12px;flex-shrink:0}
        .ag-cta-premium{border-color:rgba(212,160,23,.3);color:rgba(139,90,6,.8) !important}
        .ag-cta-premium:hover{background:rgba(212,160,23,.06);border-color:rgba(212,160,23,.45);color:#7a5200 !important}

        @media(max-width:1100px){.ag-identity{min-width:195px}.ag-sub{min-width:140px}}
        @media(max-width:900px){.ag-card{flex-wrap:wrap}.ag-identity{min-width:0;flex:1;max-width:none;border-bottom:1px solid rgba(255,255,255,.07)}.ag-sub{min-width:0;flex:1;max-width:none;border-right:0;border-bottom:1px solid rgba(26,20,20,.08)}.ag-actions{border-bottom:1px solid rgba(26,20,20,.08);flex-direction:row;min-width:0;width:100%}.ag-cta,.ag-cta-ghost{flex:1;justify-content:center}.ag-stats{order:4;width:100%;border-right:0;border-top:1px solid rgba(26,20,20,.07)}}
        @media(max-width:580px){.ag-card{flex-direction:column;flex-wrap:nowrap}.ag-identity,.ag-sub,.ag-actions{width:100%;max-width:none;border-right:0;order:unset}.ag-actions{flex-direction:column}.ag-cta,.ag-cta-ghost{justify-content:flex-start}.ag-stats{order:unset;grid-template-columns:1fr 1fr 1fr 1fr;grid-template-rows:1fr}.ag-stat{border-bottom:0 !important;border-right:1px solid rgba(26,20,20,.07) !important}.ag-stat:last-child{border-right:0 !important}}
        @media(max-width:420px){.ag-stats{grid-template-columns:1fr 1fr;grid-template-rows:1fr 1fr}.ag-stat{border-right:1px solid rgba(26,20,20,.07) !important;border-bottom:1px solid rgba(26,20,20,.07) !important}.ag-stat:nth-child(even){border-right:0 !important}.ag-stat:nth-child(3),.ag-stat:nth-child(4){border-bottom:0 !important}.ag-stat-ico{display:none}.ag-stat-num{font-size:1.15rem}}
        </style>
      </section>

      <!-- ── Tender Budget Center ─────────────────────────── -->
      <section class="dash-section tbc-section" style="margin-top:18px" id="tbc-wrap">

        <!-- ▸ Header -->
        <div class="tbc-hdr">
          <div class="tbc-hdr-left">
            <div class="tbc-hdr-icon"><i data-lucide="bar-chart-3"></i></div>
            <div>
              <div class="tbc-hdr-eyebrow"><span class="tbc-live-dot"></span> Live Budget Tracking</div>
              <h2 class="tbc-hdr-title">Tender Budget Center</h2>
              <p class="tbc-hdr-sub">Monitor budgets, your quotes, and competitive positioning across all active tenders.</p>
            </div>
          </div>
          <div class="tbc-hdr-right">
            <?php if (!empty($_tbcRows)): ?>
            <button class="tbc-ins-trigger" onclick="tbcInsToggle()" aria-label="Toggle Budget Insights">
              <i data-lucide="line-chart"></i>
              <span>Budget Insights</span>
              <?php if ($_tbcClosing > 0): ?><span class="tbc-ins-trigger-badge"><?= $_tbcClosing ?></span><?php endif; ?>
            </button>
            <?php endif; ?>
            <div class="tbc-hdr-pool">
              <div class="tbc-pool-lbl">Total Live Pool</div>
              <div class="tbc-pool-val"><?= $_tbcActive > 0 ? tbcFmt($_tbcTotalBudget) : '—' ?></div>
              <div class="tbc-pool-sub"><?= $_tbcActive ?> active tender<?= $_tbcActive !== 1 ? 's' : '' ?></div>
            </div>
          </div>
        </div>

        <!-- ▸ Filter Bar -->
        <div class="tbc-filters">
          <div class="tbc-search-wrap">
            <i data-lucide="search" class="tbc-search-ico"></i>
            <input type="text" id="tbc-search" class="tbc-search" placeholder="Search tender or city…">
          </div>
          <select class="tbc-sel" id="tbc-filter-status">
            <option value="">All Status</option>
            <option value="submitted">Submitted</option>
            <option value="shortlisted">Shortlisted</option>
            <option value="accepted">Won</option>
            <option value="rejected">Lost</option>
          </select>
          <select class="tbc-sel" id="tbc-filter-budget">
            <option value="">All Budgets</option>
            <option value="high">High (₹10L+)</option>
            <option value="med">Medium (₹2L–₹10L)</option>
            <option value="low">Low (&lt;₹2L)</option>
          </select>
          <select class="tbc-sel" id="tbc-filter-sort">
            <option value="deadline">Nearest Deadline</option>
            <option value="budget_desc">Highest Budget</option>
            <option value="budget_asc">Lowest Budget</option>
            <option value="pct_desc">Highest Utilization</option>
          </select>
        </div>

        <!-- ▸ 6 Summary Cards -->
        <div class="tbc-cards">
          <div class="tbc-card" style="--accent:#2c6a54">
            <div class="tbc-card-icon" style="background:linear-gradient(135deg,rgba(44,106,84,.16),rgba(44,106,84,.06));color:#2c6a54"><i data-lucide="file-text"></i></div>
            <div class="tbc-card-body">
              <div class="tbc-card-val" data-tbc-count="<?= $_tbcActive ?>"><?= $_tbcActive ?></div>
              <div class="tbc-card-lbl">Active Tenders</div>
              <div class="tbc-card-hint"><?= $totalBids ?> total bids placed</div>
            </div>
            <div class="tbc-card-accent"></div>
          </div>
          <div class="tbc-card" style="--accent:#1e40af">
            <div class="tbc-card-icon" style="background:linear-gradient(135deg,rgba(30,64,175,.14),rgba(30,64,175,.05));color:#1e40af"><i data-lucide="indian-rupee"></i></div>
            <div class="tbc-card-body">
              <div class="tbc-card-val"><?= $_tbcActive > 0 ? tbcFmt($_tbcTotalBudget) : '—' ?></div>
              <div class="tbc-card-lbl">Total Tender Budget</div>
              <div class="tbc-card-hint">Combined mid-point value</div>
            </div>
            <div class="tbc-card-accent" style="background:#1e40af"></div>
          </div>
          <div class="tbc-card" style="--accent:#c0654a">
            <div class="tbc-card-icon" style="background:linear-gradient(135deg,rgba(192,101,74,.14),rgba(192,101,74,.05));color:#c0654a"><i data-lucide="target"></i></div>
            <div class="tbc-card-body">
              <div class="tbc-card-val"><?= $_tbcActive > 0 ? tbcFmt($_tbcTotalQuote) : '—' ?></div>
              <div class="tbc-card-lbl">Your Potential Value</div>
              <div class="tbc-card-hint">Total quoted across tenders</div>
            </div>
            <div class="tbc-card-accent" style="background:#c0654a"></div>
          </div>
          <div class="tbc-card" style="--accent:#d97706">
            <div class="tbc-card-icon" style="background:linear-gradient(135deg,rgba(217,119,6,.14),rgba(217,119,6,.05));color:#d97706"><i data-lucide="trending-up"></i></div>
            <div class="tbc-card-body">
              <div class="tbc-card-val"><?= $_tbcActive > 0 ? tbcFmt($_tbcAvg) : '—' ?></div>
              <div class="tbc-card-lbl">Avg Tender Budget</div>
              <div class="tbc-card-hint">Per active tender</div>
            </div>
            <div class="tbc-card-accent" style="background:#d97706"></div>
          </div>
          <div class="tbc-card" style="--accent:#7c3aed">
            <div class="tbc-card-icon" style="background:linear-gradient(135deg,rgba(124,58,237,.14),rgba(124,58,237,.05));color:#7c3aed"><i data-lucide="trophy"></i></div>
            <div class="tbc-card-body">
              <div class="tbc-card-val"><?= $_tbcHighest ? tbcFmt($_tbcHighestAmt) : '—' ?></div>
              <div class="tbc-card-lbl">Highest Budget</div>
              <div class="tbc-card-hint"><?= $_tbcHighest ? e(mb_strimwidth($_tbcHighest['title'], 0, 28, '…')) : 'No tenders yet' ?></div>
            </div>
            <div class="tbc-card-accent" style="background:#7c3aed"></div>
          </div>
          <div class="tbc-card<?= $_tbcClosing > 0 ? ' tbc-card--urgent' : '' ?>" style="--accent:<?= $_tbcClosing > 0 ? '#dc2626' : '#6b7280' ?>">
            <div class="tbc-card-icon" style="background:<?= $_tbcClosing > 0 ? 'linear-gradient(135deg,rgba(220,38,38,.14),rgba(220,38,38,.05))' : 'linear-gradient(135deg,rgba(107,114,128,.12),rgba(107,114,128,.04))' ?>;color:<?= $_tbcClosing > 0 ? '#dc2626' : '#6b7280' ?>"><i data-lucide="alarm-clock"></i></div>
            <div class="tbc-card-body">
              <div class="tbc-card-val" data-tbc-count="<?= $_tbcClosing ?>"><?= $_tbcClosing ?></div>
              <div class="tbc-card-lbl">Closing Soon</div>
              <div class="tbc-card-hint"><?= $_tbcClosing > 0 ? 'Deadline within 3 days' : 'No urgent deadlines' ?></div>
            </div>
            <div class="tbc-card-accent"></div>
          </div>
        </div><!-- /tbc-cards -->

        <!-- ▸ Body: Table + Insights -->
        <div class="tbc-body">
          <div class="tbc-main">

            <?php if (empty($_tbcRows)): ?>
            <div class="tbc-empty">
              <div class="tbc-empty-art">
                <svg viewBox="0 0 200 160" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <rect x="20" y="40" width="160" height="100" rx="10" fill="rgba(44,106,84,.06)" stroke="rgba(44,106,84,.14)" stroke-width="1.5"/>
                  <rect x="36" y="58" width="128" height="8" rx="4" fill="rgba(44,106,84,.14)"/>
                  <rect x="36" y="74" width="96" height="6" rx="3" fill="rgba(44,106,84,.09)"/>
                  <rect x="36" y="86" width="112" height="6" rx="3" fill="rgba(44,106,84,.07)"/>
                  <rect x="36" y="98" width="76" height="6" rx="3" fill="rgba(44,106,84,.05)"/>
                  <circle cx="162" cy="36" r="22" fill="rgba(192,101,74,.1)" stroke="rgba(192,101,74,.2)" stroke-width="1.5"/>
                  <path d="M154 36h16M162 28v16" stroke="#c0654a" stroke-width="2.5" stroke-linecap="round"/>
                  <rect x="36" y="114" width="56" height="14" rx="4" fill="rgba(44,106,84,.14)"/>
                </svg>
              </div>
              <h3 class="tbc-empty-title">No Active Tender Budgets</h3>
              <p class="tbc-empty-desc">You haven't placed bids on any live tenders yet. Browse available tenders and submit your competitive quote to start tracking budgets here.</p>
              <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="tbc-empty-btn">
                <i data-lucide="search"></i> Browse Live Tenders
              </a>
            </div>

            <?php else: ?>
            <div class="tbc-table-wrap">
              <table class="tbc-table" id="tbc-table">
                <thead>
                  <tr>
                    <th style="width:30px">#</th>
                    <th>Tender</th>
                    <th>Location</th>
                    <th>Tender Budget</th>
                    <th>Your Quote</th>
                    <th>Difference</th>
                    <th style="min-width:130px">Utilization</th>
                    <th>Deadline</th>
                    <th>Status</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($_tbcRows as $_ti => $_tb):
                  $pct      = (int)$_tb['_pct'];
                  $daysLeft = (int)$_tb['_days'];
                  $mid      = (float)$_tb['_mid'];
                  $minB     = (float)$_tb['value_min'];
                  $maxB     = (float)$_tb['value_max'];
                  $quote    = (float)$_tb['quoted_price'];
                  $diff     = $mid - $quote;
                  $barColor = tbcBarColor($pct);
                  [$bLabel, $bColor, $bBg] = tbcBudgetLabel($maxB);
                  $bidSt    = $_tb['bid_status'];
                  $isUrgent = $daysLeft >= 0 && $daysLeft <= 3 && $bidSt === 'submitted';
                  $statusCfg = [
                    'submitted'   => ['Submitted',   '#2c6a54', 'rgba(44,106,84,.1)'],
                    'shortlisted' => ['Shortlisted', '#c0654a', 'rgba(192,101,74,.1)'],
                    'accepted'    => ['Won',         '#059669', 'rgba(5,150,105,.1)'],
                    'rejected'    => ['Lost',        '#dc2626', 'rgba(220,38,38,.08)'],
                  ];
                  [$sLabel, $sColor, $sBg] = $statusCfg[$bidSt] ?? ['Unknown', '#6b7280', 'rgba(0,0,0,.06)'];
                  $budgetKey = $maxB >= 1000000 ? 'high' : ($maxB >= 200000 ? 'med' : 'low');
                  $tndPid = !empty($_tb['tender_pid']) ? $_tb['tender_pid'] : ('TND-' . str_pad((string)(int)$_tb['id'], 4, '0', STR_PAD_LEFT));
                  $bidPid = !empty($_tb['bid_pid'])    ? $_tb['bid_pid']    : ('BID-' . str_pad((string)(int)$_tb['bid_id'], 4, '0', STR_PAD_LEFT));
                  $locStr = trim(($_tb['city'] ?? '') . ($_tb['state'] ? ', ' . $_tb['state'] : ''));
                ?>
                <tr class="tbc-row"
                    data-title="<?= htmlspecialchars(strtolower($_tb['title']), ENT_QUOTES) ?>"
                    data-city="<?= htmlspecialchars(strtolower($_tb['city'] ?? ''), ENT_QUOTES) ?>"
                    data-status="<?= e($bidSt) ?>"
                    data-budget="<?= $budgetKey ?>"
                    data-deadline="<?= max(0, $daysLeft) ?>"
                    data-pct="<?= $pct ?>"
                    data-quote="<?= $quote ?>">
                  <td><span class="tbc-seq"><?= $_ti + 1 ?></span></td>
                  <td>
                    <div class="tbc-tender-name"><?= e($_tb['title']) ?></div>
                    <div class="tbc-tender-meta">
                      <span class="tbc-badge" style="color:<?= $bColor ?>;background:<?= $bBg ?>;border-color:<?= $bColor ?>"><?= $bLabel ?></span>
                      <?php if ($isUrgent): ?><span class="tbc-badge tbc-badge--urgent">URGENT</span><?php endif; ?>
                      <?php if ($daysLeft === 0 && !$isUrgent): ?><span class="tbc-badge" style="color:#dc2626;background:rgba(220,38,38,.1);border-color:#dc2626">TODAY</span><?php endif; ?>
                      <?php if ($daysLeft === 1 && $bidSt === 'submitted'): ?><span class="tbc-badge" style="color:#d97706;background:rgba(217,119,6,.1);border-color:#d97706">TOMORROW</span><?php endif; ?>
                      <?php if ($bidSt === 'accepted'): ?><span class="tbc-badge" style="color:#059669;background:rgba(5,150,105,.1);border-color:#059669">WON</span><?php endif; ?>
                      <?php if ($bidSt === 'rejected'): ?><span class="tbc-badge" style="color:#dc2626;background:rgba(220,38,38,.08);border-color:#dc2626">LOST</span><?php endif; ?>
                    </div>
                    <div class="tbc-tender-id"><?= e(strtoupper($tndPid)) ?></div>
                  </td>
                  <td>
                    <div class="tbc-loc"><i data-lucide="map-pin" style="width:11px;height:11px;color:#c0654a;flex-shrink:0"></i><?= e($_tb['city'] ?: '—') ?><?= $_tb['state'] ? ', '.e($_tb['state']) : '' ?></div>
                    <?php if (!empty($_tb['num_guards'])): ?><div class="tbc-loc-sub"><i data-lucide="shield" style="width:10px;height:10px"></i><?= (int)$_tb['num_guards'] ?> guards</div><?php endif; ?>
                  </td>
                  <td>
                    <div class="tbc-budget-range">
                      <span class="tbc-budget-min"><?= tbcFmt($minB) ?></span>
                      <span class="tbc-budget-sep">–</span>
                      <span class="tbc-budget-max"><?= tbcFmt($maxB) ?></span>
                    </div>
                    <div class="tbc-budget-mid">Mid: <?= tbcFmt($mid) ?></div>
                  </td>
                  <td>
                    <div class="tbc-quote-val"><?= tbcFmt($quote) ?></div>
                    <div class="tbc-tender-id"><?= e(strtoupper($bidPid)) ?></div>
                  </td>
                  <td>
                    <div class="tbc-diff-val" style="color:<?= $diff >= 0 ? '#2c6a54' : '#dc2626' ?>">
                      <i data-lucide="<?= $diff >= 0 ? 'arrow-down-right' : 'arrow-up-right' ?>" style="width:11px;height:11px"></i>
                      <?= tbcFmt(abs($diff)) ?>
                    </div>
                    <div class="tbc-diff-lbl"><?= $diff >= 0 ? 'under budget' : 'over budget' ?></div>
                  </td>
                  <td>
                    <div class="tbc-bar-wrap">
                      <div class="tbc-bar-track"><div class="tbc-bar-fill" style="width:<?= min(100,$pct) ?>%;background:<?= $barColor ?>"></div></div>
                      <span class="tbc-bar-pct" style="color:<?= $barColor ?>"><?= $pct ?>%</span>
                    </div>
                    <div class="tbc-bar-hint">of mid budget</div>
                  </td>
                  <td>
                    <div class="tbc-dl-date"><?= formatDeadlineDisplay($_tb['_dv']) ?></div>
                    <?php if ($daysLeft >= 0): ?>
                      <div class="tbc-dl-days<?= $daysLeft <= 3 ? ' urgent' : '' ?>"><?= $daysLeft === 0 ? 'Today' : ($daysLeft === 1 ? 'Tomorrow' : $daysLeft.'d left') ?></div>
                    <?php else: ?>
                      <div class="tbc-dl-days" style="color:#6b7280;background:rgba(107,114,128,.1)">Closed</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="tbc-status-badge" style="color:<?= $sColor ?>;background:<?= $sBg ?>;border-color:<?= $sColor ?>"><?= $sLabel ?></span>
                  </td>
                  <td>
                    <button class="tbc-view-btn" onclick="tbcOpenModal(this)"
                        data-tender-title="<?= htmlspecialchars($_tb['title'], ENT_QUOTES) ?>"
                        data-min="<?= $minB ?>" data-max="<?= $maxB ?>"
                        data-quote="<?= $quote ?>" data-pct="<?= $pct ?>"
                        data-deadline="<?= htmlspecialchars(formatDeadlineDisplay($_tb['_dv']), ENT_QUOTES) ?>"
                        data-days="<?= $daysLeft ?>"
                        data-bid-date="<?= date('d M Y', strtotime($_tb['bid_date'])) ?>"
                        data-status="<?= htmlspecialchars($sLabel, ENT_QUOTES) ?>"
                        data-status-color="<?= $sColor ?>"
                        data-location="<?= htmlspecialchars($locStr, ENT_QUOTES) ?>"
                        data-guards="<?= (int)$_tb['num_guards'] ?>">
                      <i data-lucide="eye"></i> View
                    </button>
                  </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php endif; ?>

          </div><!-- /tbc-main -->

        </div><!-- /tbc-body -->

        <!-- ▸ Budget Detail Modal -->
        <div class="tbc-modal-overlay" id="tbc-modal" style="display:none" onclick="if(event.target===this)tbcCloseModal()">
          <div class="tbc-modal-box">
            <div class="tbc-modal-hdr">
              <div class="tbc-modal-title-wrap">
                <i data-lucide="bar-chart-3"></i>
                <div>
                  <div class="tbc-modal-eyebrow">Budget Breakdown</div>
                  <div class="tbc-modal-title" id="tbc-modal-title">—</div>
                </div>
              </div>
              <button class="tbc-modal-close" onclick="tbcCloseModal()"><i data-lucide="x"></i></button>
            </div>
            <div class="tbc-modal-body">
              <div class="tbc-modal-grid">
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Min Budget</div><div class="tbc-modal-stat-val" id="tbc-m-min">—</div></div>
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Max Budget</div><div class="tbc-modal-stat-val" id="tbc-m-max">—</div></div>
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Your Quote</div><div class="tbc-modal-stat-val" id="tbc-m-quote" style="color:#2c6a54">—</div></div>
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Budget Difference</div><div class="tbc-modal-stat-val" id="tbc-m-diff">—</div></div>
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Bid Deadline</div><div class="tbc-modal-stat-val" id="tbc-m-deadline">—</div></div>
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Days Remaining</div><div class="tbc-modal-stat-val" id="tbc-m-days">—</div></div>
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Submission Date</div><div class="tbc-modal-stat-val" id="tbc-m-submitted">—</div></div>
                <div class="tbc-modal-stat"><div class="tbc-modal-stat-lbl">Bid Status</div><div class="tbc-modal-stat-val" id="tbc-m-status">—</div></div>
              </div>
              <div class="tbc-modal-prog-wrap">
                <div class="tbc-modal-prog-hdr"><span>Budget Utilization</span><span id="tbc-m-pct-lbl">—</span></div>
                <div class="tbc-modal-prog-track"><div class="tbc-modal-prog-fill" id="tbc-m-bar" style="width:0%"></div></div>
                <div class="tbc-modal-prog-labels"><span>₹0</span><span id="tbc-m-max-lbl">—</span></div>
              </div>
              <div class="tbc-modal-timeline">
                <div class="tbc-modal-tl-item tbc-modal-tl-done">
                  <div class="tbc-modal-tl-dot"></div>
                  <div class="tbc-modal-tl-txt"><div class="tbc-modal-tl-lbl">Bid Submitted</div><div class="tbc-modal-tl-val" id="tbc-m-tl-submitted">—</div></div>
                </div>
                <div class="tbc-modal-tl-item tbc-modal-tl-done">
                  <div class="tbc-modal-tl-dot"></div>
                  <div class="tbc-modal-tl-txt"><div class="tbc-modal-tl-lbl">Tender Deadline</div><div class="tbc-modal-tl-val" id="tbc-m-tl-deadline">—</div></div>
                </div>
                <div class="tbc-modal-tl-item">
                  <div class="tbc-modal-tl-dot tbc-modal-tl-dot--pending"></div>
                  <div class="tbc-modal-tl-txt"><div class="tbc-modal-tl-lbl">Result</div><div class="tbc-modal-tl-val" id="tbc-m-tl-status">Pending</div></div>
                </div>
              </div>
            </div>
          </div>
        </div>

      </section><!-- /tbc-section -->

      <!-- ▸ Budget Insights Slide-out Drawer -->
      <div class="tbc-ins-overlay" id="tbc-ins-overlay"></div>
      <aside class="tbc-ins-drawer" id="tbc-ins-drawer" role="complementary" aria-label="Budget Insights">

        <div class="tbc-ins-drawer-hdr">
          <div class="tbc-ins-drawer-hdr-left">
            <div class="tbc-ins-drawer-icon"><i data-lucide="bar-chart-2"></i></div>
            <div>
              <div class="tbc-ins-drawer-title">Budget Insights</div>
              <div class="tbc-ins-drawer-subtitle">Real-time analytics · <?= $_tbcActive ?> active tender<?= $_tbcActive !== 1 ? 's' : '' ?></div>
            </div>
          </div>
          <button class="tbc-ins-drawer-close" onclick="tbcInsClose()" aria-label="Close insights"><i data-lucide="x"></i></button>
        </div>

        <div class="tbc-ins-drawer-scroll">

          <?php if (!empty($_tbcRows)): ?>

          <div class="tbc-ins-cards">

            <div class="tbc-ins-card" style="--ia:#7c3aed">
              <div class="tbc-ins-card-ico" style="background:rgba(124,58,237,.12);color:#7c3aed"><i data-lucide="arrow-up-circle"></i></div>
              <div class="tbc-ins-card-body">
                <div class="tbc-ins-card-lbl">Highest Budget</div>
                <div class="tbc-ins-card-val"><?= $_tbcHighest ? tbcFmt($_tbcHighestAmt) : '—' ?></div>
                <?php if ($_tbcHighest): ?><div class="tbc-ins-card-hint"><?= e(mb_strimwidth($_tbcHighest['title'],0,44,'…')) ?></div><?php endif; ?>
              </div>
            </div>

            <div class="tbc-ins-card" style="--ia:#6b7280">
              <div class="tbc-ins-card-ico" style="background:rgba(107,114,128,.1);color:#6b7280"><i data-lucide="arrow-down-circle"></i></div>
              <div class="tbc-ins-card-body">
                <div class="tbc-ins-card-lbl">Lowest Budget</div>
                <div class="tbc-ins-card-val"><?= $_tbcLowest ? tbcFmt($_tbcLowestAmt) : '—' ?></div>
                <?php if ($_tbcLowest): ?><div class="tbc-ins-card-hint"><?= e(mb_strimwidth($_tbcLowest['title'],0,44,'…')) ?></div><?php endif; ?>
              </div>
            </div>

            <div class="tbc-ins-card" style="--ia:#d97706">
              <div class="tbc-ins-card-ico" style="background:rgba(217,119,6,.1);color:#d97706"><i data-lucide="bar-chart-2"></i></div>
              <div class="tbc-ins-card-body">
                <div class="tbc-ins-card-lbl">Average Budget</div>
                <div class="tbc-ins-card-val"><?= tbcFmt($_tbcAvg) ?></div>
                <div class="tbc-ins-card-hint">Across <?= $_tbcActive ?> tender<?= $_tbcActive !== 1 ? 's' : '' ?></div>
              </div>
            </div>

            <?php if ($_tbcNearest): ?>
            <div class="tbc-ins-card" style="--ia:#dc2626">
              <div class="tbc-ins-card-ico" style="background:rgba(220,38,38,.1);color:#dc2626"><i data-lucide="clock"></i></div>
              <div class="tbc-ins-card-body">
                <div class="tbc-ins-card-lbl">Nearest Deadline</div>
                <div class="tbc-ins-card-val"><?= (int)$_tbcNearest['_days'] ?>d left</div>
                <div class="tbc-ins-card-hint"><?= e(mb_strimwidth($_tbcNearest['title'],0,44,'…')) ?></div>
              </div>
            </div>
            <?php endif; ?>

            <?php if ($_tbcMostComp): ?>
            <div class="tbc-ins-card" style="--ia:#2c6a54">
              <div class="tbc-ins-card-ico" style="background:rgba(44,106,84,.1);color:#2c6a54"><i data-lucide="zap"></i></div>
              <div class="tbc-ins-card-body">
                <div class="tbc-ins-card-lbl">Most Competitive Bid</div>
                <div class="tbc-ins-card-val"><?= tbcFmt((float)$_tbcMostComp['quoted_price']) ?></div>
                <div class="tbc-ins-card-hint"><?= e(mb_strimwidth($_tbcMostComp['title'],0,44,'…')) ?></div>
              </div>
            </div>
            <?php endif; ?>

          </div><!-- /tbc-ins-cards -->

          <?php $__qRatio = $_tbcTotalBudget > 0 ? min(100, (int)round($_tbcTotalQuote / $_tbcTotalBudget * 100)) : 0; ?>
          <div class="tbc-ins-pool">
            <div class="tbc-ins-pool-eyebrow"><i data-lucide="layers"></i> Total Live Budget Pool</div>
            <div class="tbc-ins-pool-val"><?= tbcFmt($_tbcTotalBudget) ?></div>
            <div class="tbc-ins-pool-quote">Your total quoted: <strong><?= tbcFmt($_tbcTotalQuote) ?></strong></div>
            <div class="tbc-ins-pool-bar-wrap">
              <div class="tbc-ins-pool-bar-track"><div class="tbc-ins-pool-bar-fill" style="width:<?= $__qRatio ?>%"></div></div>
              <span class="tbc-ins-pool-bar-pct"><?= $__qRatio ?>%</span>
            </div>
            <div class="tbc-ins-pool-bar-lbl">Quote coverage of total budget</div>
          </div>

          <div class="tbc-ins-quick-stats">
            <div class="tbc-ins-qs">
              <div class="tbc-ins-qs-val"><?= $_tbcActive ?></div>
              <div class="tbc-ins-qs-lbl">Active Tenders</div>
            </div>
            <div class="tbc-ins-qs-sep"></div>
            <div class="tbc-ins-qs">
              <div class="tbc-ins-qs-val"><?= $winRate ?>%</div>
              <div class="tbc-ins-qs-lbl">Win Rate</div>
            </div>
            <div class="tbc-ins-qs-sep"></div>
            <div class="tbc-ins-qs">
              <div class="tbc-ins-qs-val<?= $_tbcClosing > 0 ? ' tbc-ins-qs-val--red' : '' ?>"><?= $_tbcClosing ?></div>
              <div class="tbc-ins-qs-lbl">Closing in 3d</div>
            </div>
          </div>

          <?php else: ?>
          <div class="tbc-ins-no-data">
            <div class="tbc-ins-no-data-ico"><i data-lucide="bar-chart-2"></i></div>
            <div class="tbc-ins-no-data-title">No insights yet</div>
            <div class="tbc-ins-no-data-desc">Submit bids on live tenders to see real-time budget analytics here.</div>
          </div>
          <?php endif; ?>

        </div><!-- /tbc-ins-drawer-scroll -->

      </aside><!-- /tbc-ins-drawer -->

      <style>
      /* ═══════════════════════════════════════════════════════
         TENDER BUDGET CENTER — Premium Redesign Styles
      ═══════════════════════════════════════════════════════ */

      /* ── Header ── */
      .tbc-hdr{
        display:flex;align-items:center;justify-content:space-between;gap:16px;
        flex-wrap:wrap;padding:18px 20px 16px;
        background:linear-gradient(135deg,#2c6a54 0%,#1a4a3a 55%,#1f5742 100%);
        border-bottom:2px solid #c0654a;position:relative;overflow:hidden;
      }
      .tbc-hdr::before{content:'';position:absolute;top:-50px;right:-50px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.04);pointer-events:none;}
      .tbc-hdr::after{content:'';position:absolute;bottom:-70px;right:60px;width:160px;height:160px;border-radius:50%;background:rgba(192,101,74,.07);pointer-events:none;}
      .tbc-hdr-left{display:flex;align-items:center;gap:14px;position:relative;z-index:1;}
      .tbc-hdr-icon{
        width:44px;height:44px;flex-shrink:0;
        background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);
        border-radius:12px;display:flex;align-items:center;justify-content:center;color:#FAF9F5;
        box-shadow:0 4px 14px rgba(0,0,0,.14);
      }
      .tbc-hdr-icon i{width:20px;height:20px;}
      .tbc-hdr-eyebrow{display:inline-flex;align-items:center;gap:6px;font-family:'Inter',sans-serif;font-size:.57rem;font-weight:700;color:rgba(250,249,245,.58);text-transform:uppercase;letter-spacing:.8px;margin-bottom:3px;}
      .tbc-live-dot{width:6px;height:6px;border-radius:50%;background:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.3);animation:tbcLivePulse 1.8s infinite;flex-shrink:0;}
      @keyframes tbcLivePulse{0%,100%{box-shadow:0 0 0 3px rgba(192,101,74,.3)}50%{box-shadow:0 0 0 6px rgba(192,101,74,.1)}}
      .tbc-hdr-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:900;color:#FAF9F5;letter-spacing:.3px;text-transform:uppercase;margin:0 0 2px;}
      .tbc-hdr-sub{font-family:'Inter',sans-serif;font-size:.7rem;color:rgba(250,249,245,.62);font-weight:500;margin:0;line-height:1.4;}
      .tbc-hdr-pool{
        flex-shrink:0;text-align:right;position:relative;z-index:1;
        padding:10px 14px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.14);border-radius:10px;
      }
      .tbc-pool-lbl{font-family:'Inter',sans-serif;font-size:.54rem;font-weight:700;color:rgba(250,249,245,.52);text-transform:uppercase;letter-spacing:.7px;}
      .tbc-pool-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.3rem;font-weight:900;color:#FAF9F5;letter-spacing:-.4px;line-height:1.1;margin-top:2px;}
      .tbc-pool-sub{font-family:'Inter',sans-serif;font-size:.62rem;color:rgba(250,249,245,.52);margin-top:2px;}

      /* ── Filter Bar ── */
      .tbc-filters{
        display:flex;align-items:center;gap:8px;flex-wrap:wrap;
        padding:9px 16px;background:rgba(250,247,240,.85);border-bottom:1px solid rgba(26,20,20,.08);
      }
      .tbc-search-wrap{position:relative;display:flex;align-items:center;}
      .tbc-search-ico{position:absolute;left:9px;width:13px;height:13px;color:rgba(26,20,20,.34);pointer-events:none;}
      .tbc-search{
        height:32px;padding:0 10px 0 30px;background:#fff;
        border:1px solid rgba(26,20,20,.14);border-radius:6px;
        font-family:'Inter',sans-serif;font-size:.75rem;color:#1a1414;
        width:190px;outline:none;transition:border-color .15s,box-shadow .15s;
      }
      .tbc-search:focus{border-color:#2c6a54;box-shadow:0 0 0 2.5px rgba(44,106,84,.12);}
      .tbc-sel{
        height:32px;padding:0 22px 0 9px;
        background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='9' height='5'%3E%3Cpath d='M0 0l4.5 5L9 0z' fill='rgba(26,20,20,.35)'/%3E%3C/svg%3E") no-repeat right 7px center;
        -webkit-appearance:none;appearance:none;
        border:1px solid rgba(26,20,20,.14);border-radius:6px;
        font-family:'Inter',sans-serif;font-size:.72rem;color:#1a1414;
        outline:none;cursor:pointer;transition:border-color .15s;
      }
      .tbc-sel:focus{border-color:#2c6a54;}

      /* ── Summary Cards ── */
      .tbc-cards{
        display:grid;grid-template-columns:repeat(6,1fr);gap:10px;
        padding:14px 16px;background:#FAF9F5;border-bottom:1px solid rgba(26,20,20,.07);
      }
      @media(max-width:1280px){.tbc-cards{grid-template-columns:repeat(3,1fr);}}
      @media(max-width:700px) {.tbc-cards{grid-template-columns:repeat(2,1fr);}}
      @media(max-width:420px) {.tbc-cards{grid-template-columns:1fr;}}
      .tbc-card{
        position:relative;display:flex;align-items:flex-start;gap:10px;
        padding:13px 14px;overflow:hidden;
        background:#fff;border:1px solid rgba(26,20,20,.07);
        border-top:3px solid var(--accent,#2c6a54);border-radius:10px;
        box-shadow:0 1px 4px rgba(0,0,0,.04),0 3px 10px rgba(0,0,0,.04);
        transition:transform .2s cubic-bezier(.4,0,.2,1),box-shadow .2s cubic-bezier(.4,0,.2,1);
      }
      .tbc-card:hover{transform:translateY(-3px);box-shadow:0 6px 22px rgba(0,0,0,.1),0 1px 4px rgba(0,0,0,.04);}
      .tbc-card--urgent{animation:tbcUrgentPulse 2s infinite;}
      @keyframes tbcUrgentPulse{0%,100%{box-shadow:0 1px 4px rgba(220,38,38,.1),0 3px 10px rgba(220,38,38,.07)}50%{box-shadow:0 4px 18px rgba(220,38,38,.22)}}
      .tbc-card-icon{flex-shrink:0;width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;}
      .tbc-card-icon i{width:16px;height:16px;}
      .tbc-card-body{min-width:0;flex:1;}
      .tbc-card-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.25rem;font-weight:900;color:#1a1414;line-height:1.05;letter-spacing:-.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
      .tbc-card-lbl{font-family:'Inter',sans-serif;font-size:.55rem;font-weight:700;color:rgba(26,20,20,.44);text-transform:uppercase;letter-spacing:.7px;margin-top:4px;}
      .tbc-card-hint{font-family:'Inter',sans-serif;font-size:.63rem;color:rgba(26,20,20,.34);margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
      .tbc-card-accent{position:absolute;bottom:-18px;right:-18px;width:56px;height:56px;border-radius:50%;background:var(--accent,#2c6a54);opacity:.05;pointer-events:none;}

      /* ── Body layout ── */
      .tbc-body{min-height:200px;}

      /* ── Table ── */
      .tbc-main{min-width:0;}
      .tbc-table-wrap{overflow-x:auto;}
      .tbc-table{width:100%;border-collapse:collapse;font-family:'Inter',sans-serif;font-size:.77rem;}
      .tbc-table thead tr{background:linear-gradient(180deg,#f6f2ea 0%,#eee8da 100%);border-bottom:2px solid rgba(26,20,20,.09);}
      .tbc-table th{padding:9px 12px;text-align:left;white-space:nowrap;font-family:'Plus Jakarta Sans',sans-serif;font-size:.57rem;font-weight:800;color:rgba(26,20,20,.44);text-transform:uppercase;letter-spacing:.8px;}
      .tbc-row{border-bottom:1px solid rgba(26,20,20,.055);border-left:3px solid transparent;transition:background .12s,border-left-color .12s;}
      .tbc-row:nth-child(even){background:rgba(250,247,240,.45);}
      .tbc-row:hover{background:rgba(44,106,84,.04);border-left-color:#2c6a54;}
      .tbc-row td{padding:10px 12px;vertical-align:middle;}
      .tbc-seq{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;font-family:'Plus Jakarta Sans',sans-serif;font-size:.76rem;font-weight:900;background:rgba(44,106,84,.08);color:#2c6a54;border:1.5px solid rgba(44,106,84,.18);}
      .tbc-tender-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#1a1414;line-height:1.25;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
      .tbc-tender-meta{display:flex;align-items:center;gap:4px;flex-wrap:wrap;margin-top:3px;}
      .tbc-badge{display:inline-flex;align-items:center;padding:1px 6px;font-size:.52rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:3px;line-height:1.5;border:1px solid currentColor;white-space:nowrap;}
      .tbc-badge--urgent{color:#dc2626;background:rgba(220,38,38,.1);animation:tbcBadgePulse 1.5s infinite;}
      @keyframes tbcBadgePulse{0%,100%{opacity:1}50%{opacity:.55}}
      .tbc-tender-id{font-family:'Inter',monospace;font-size:.57rem;color:rgba(26,20,20,.3);margin-top:3px;letter-spacing:.3px;}
      .tbc-loc{display:flex;align-items:center;gap:4px;font-size:.73rem;color:rgba(26,20,20,.6);font-weight:500;white-space:nowrap;}
      .tbc-loc-sub{font-size:.6rem;color:rgba(26,20,20,.36);margin-top:3px;display:flex;align-items:center;gap:3px;}
      .tbc-loc-sub i{width:10px;height:10px;}
      .tbc-budget-range{display:flex;align-items:center;gap:3px;font-size:.75rem;}
      .tbc-budget-min{color:rgba(26,20,20,.5);font-weight:600;}
      .tbc-budget-sep{color:rgba(26,20,20,.26);}
      .tbc-budget-max{color:#1a1414;font-weight:800;}
      .tbc-budget-mid{font-size:.59rem;color:rgba(26,20,20,.36);margin-top:2px;}
      .tbc-quote-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:800;color:#2c6a54;}
      .tbc-diff-val{display:flex;align-items:center;gap:3px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:800;}
      .tbc-diff-val i{flex-shrink:0;}
      .tbc-diff-lbl{font-size:.57rem;color:rgba(26,20,20,.34);margin-top:1px;}
      .tbc-bar-wrap{display:flex;align-items:center;gap:7px;min-width:110px;}
      .tbc-bar-track{flex:1;height:6px;background:rgba(26,20,20,.09);border-radius:999px;overflow:hidden;}
      .tbc-bar-fill{height:100%;border-radius:999px;transition:width .6s cubic-bezier(.4,0,.2,1);}
      .tbc-bar-pct{font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:900;flex-shrink:0;min-width:30px;}
      .tbc-bar-hint{font-size:.56rem;color:rgba(26,20,20,.3);margin-top:2px;}
      .tbc-dl-date{font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:800;color:#1a1414;}
      .tbc-dl-days{font-size:.6rem;font-weight:800;padding:2px 6px;border-radius:3px;margin-top:2px;display:inline-block;color:#d97706;background:rgba(217,119,6,.1);text-transform:uppercase;letter-spacing:.3px;}
      .tbc-dl-days.urgent{color:#FAF9F5;background:#dc2626;}
      .tbc-status-badge{display:inline-flex;align-items:center;padding:3px 8px;font-size:.6rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:4px;border:1px solid currentColor;white-space:nowrap;}
      .tbc-view-btn{
        display:inline-flex;align-items:center;gap:5px;padding:6px 11px;white-space:nowrap;
        background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FAF9F5;
        font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;
        letter-spacing:.5px;text-transform:uppercase;border:0;
        border-bottom:2px solid #c0654a;border-radius:6px;
        box-shadow:0 3px 8px rgba(44,106,84,.18);cursor:pointer;
        transition:transform .15s,box-shadow .15s;
      }
      .tbc-view-btn:hover{transform:translateY(-1px);box-shadow:0 6px 14px rgba(44,106,84,.3);}
      .tbc-view-btn i{width:11px;height:11px;}

      /* ── Empty state ── */
      .tbc-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;padding:64px 30px;text-align:center;background:linear-gradient(135deg,#fff 0%,rgba(44,106,84,.03) 100%);}
      .tbc-empty-art svg{width:140px;height:112px;}
      .tbc-empty-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.1rem;font-weight:800;color:#1a1414;margin:0;}
      .tbc-empty-desc{font-family:'Inter',sans-serif;font-size:.83rem;color:rgba(26,20,20,.52);line-height:1.6;max-width:380px;margin:0;}
      .tbc-empty-btn{
        display:inline-flex;align-items:center;gap:7px;padding:11px 20px;margin-top:6px;
        background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FAF9F5;
        font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;
        letter-spacing:.6px;text-transform:uppercase;text-decoration:none;
        border-bottom:2px solid #c0654a;border-radius:8px;
        box-shadow:0 4px 14px rgba(44,106,84,.22);transition:transform .15s;
      }
      .tbc-empty-btn:hover{transform:translateY(-1px);}
      .tbc-empty-btn i{width:14px;height:14px;}

      /* ── Header right wrapper ── */
      .tbc-hdr-right{display:flex;align-items:center;gap:10px;position:relative;z-index:1;flex-shrink:0;}

      /* ── Budget Insights Trigger Button ── */
      .tbc-ins-trigger{display:inline-flex;align-items:center;gap:7px;padding:8px 14px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);border-radius:8px;color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;cursor:pointer;transition:all .2s;white-space:nowrap;}
      .tbc-ins-trigger:hover{background:rgba(255,255,255,.26);transform:translateY(-1px);box-shadow:0 4px 14px rgba(0,0,0,.15);}
      .tbc-ins-trigger:active{transform:translateY(0);}
      .tbc-ins-trigger i{width:14px;height:14px;}
      .tbc-ins-trigger-badge{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;padding:0 5px;background:#dc2626;color:#fff;border-radius:999px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:900;animation:tbcBadgePulse 1.5s infinite;}

      /* ── Drawer Overlay — hidden until opened ── */
      .tbc-ins-overlay{display:none;position:fixed;inset:0;z-index:8900;background:rgba(26,20,20,.52);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);opacity:0;transition:opacity .3s cubic-bezier(.4,0,.2,1);}
      .tbc-ins-overlay.is-open{opacity:1;}

      /* ── Slide-out Drawer — hidden until opened ── */
      .tbc-ins-drawer{display:none;position:fixed;top:0;right:0;bottom:0;z-index:8950;width:460px;max-width:100vw;background:#fff;border-left:3px solid #2c6a54;box-shadow:-20px 0 60px rgba(0,0,0,.16),-4px 0 12px rgba(0,0,0,.08);flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.4,0,.2,1);overflow:hidden;}
      .tbc-ins-drawer.is-open{transform:translateX(0);}

      /* ── Drawer Header ── */
      .tbc-ins-drawer-hdr{display:flex;align-items:center;justify-content:space-between;padding:18px 20px;background:linear-gradient(135deg,#2c6a54 0%,#1a4a3a 55%,#1f5742 100%);border-bottom:3px solid #c0654a;flex-shrink:0;position:relative;overflow:hidden;}
      .tbc-ins-drawer-hdr::before{content:'';position:absolute;top:-40px;right:-40px;width:160px;height:160px;border-radius:50%;background:rgba(255,255,255,.05);pointer-events:none;}
      .tbc-ins-drawer-hdr-left{display:flex;align-items:center;gap:13px;position:relative;z-index:1;}
      .tbc-ins-drawer-icon{width:42px;height:42px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);border-radius:12px;display:flex;align-items:center;justify-content:center;color:#FAF9F5;box-shadow:0 4px 12px rgba(0,0,0,.14);flex-shrink:0;}
      .tbc-ins-drawer-icon i{width:20px;height:20px;}
      .tbc-ins-drawer-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:900;color:#FAF9F5;letter-spacing:.2px;}
      .tbc-ins-drawer-subtitle{font-family:'Inter',sans-serif;font-size:.65rem;color:rgba(250,249,245,.62);font-weight:500;margin-top:2px;}
      .tbc-ins-drawer-close{width:34px;height:34px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);border-radius:8px;cursor:pointer;color:#FAF9F5;transition:all .15s;flex-shrink:0;position:relative;z-index:1;}
      .tbc-ins-drawer-close:hover{background:rgba(255,255,255,.24);}
      .tbc-ins-drawer-close i{width:16px;height:16px;}

      /* ── Drawer Scroll Area ── */
      .tbc-ins-drawer-scroll{flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:12px;background:#FAF9F5;}
      .tbc-ins-drawer-scroll::-webkit-scrollbar{width:4px;}
      .tbc-ins-drawer-scroll::-webkit-scrollbar-track{background:transparent;}
      .tbc-ins-drawer-scroll::-webkit-scrollbar-thumb{background:rgba(44,106,84,.3);border-radius:999px;}

      /* ── Insight Cards ── */
      .tbc-ins-cards{display:flex;flex-direction:column;gap:8px;}
      .tbc-ins-card{display:flex;align-items:flex-start;gap:14px;padding:14px 16px;background:#fff;border:1px solid rgba(26,20,20,.07);border-left:4px solid var(--ia,#2c6a54);border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,.04),0 1px 3px rgba(0,0,0,.03);transition:transform .2s,box-shadow .2s;}
      .tbc-ins-card:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04);}
      .tbc-ins-card-ico{flex-shrink:0;width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;}
      .tbc-ins-card-ico i{width:18px;height:18px;}
      .tbc-ins-card-body{flex:1;min-width:0;}
      .tbc-ins-card-lbl{font-family:'Inter',sans-serif;font-size:.58rem;font-weight:700;color:rgba(26,20,20,.44);text-transform:uppercase;letter-spacing:.6px;}
      .tbc-ins-card-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.15rem;font-weight:900;color:#1a1414;letter-spacing:-.4px;line-height:1.15;margin-top:3px;}
      .tbc-ins-card-hint{font-family:'Inter',sans-serif;font-size:.67rem;color:rgba(26,20,20,.5);margin-top:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}

      /* ── Total Pool Banner ── */
      .tbc-ins-pool{padding:18px;background:linear-gradient(135deg,#2c6a54 0%,#1a4a3a 55%,#1f5742 100%);border-radius:12px;box-shadow:0 4px 16px rgba(44,106,84,.22);position:relative;overflow:hidden;}
      .tbc-ins-pool::before{content:'';position:absolute;top:-30px;right:-30px;width:120px;height:120px;border-radius:50%;background:rgba(255,255,255,.06);pointer-events:none;}
      .tbc-ins-pool-eyebrow{display:inline-flex;align-items:center;gap:5px;font-family:'Inter',sans-serif;font-size:.57rem;font-weight:700;color:rgba(250,249,245,.6);text-transform:uppercase;letter-spacing:.7px;margin-bottom:6px;position:relative;z-index:1;}
      .tbc-ins-pool-eyebrow i{width:12px;height:12px;}
      .tbc-ins-pool-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.8rem;font-weight:900;color:#FAF9F5;letter-spacing:-.6px;line-height:1;position:relative;z-index:1;}
      .tbc-ins-pool-quote{font-family:'Inter',sans-serif;font-size:.7rem;color:rgba(250,249,245,.65);margin-top:5px;position:relative;z-index:1;}
      .tbc-ins-pool-quote strong{color:#FAF9F5;font-weight:800;}
      .tbc-ins-pool-bar-wrap{display:flex;align-items:center;gap:8px;margin-top:12px;position:relative;z-index:1;}
      .tbc-ins-pool-bar-track{flex:1;height:6px;background:rgba(255,255,255,.2);border-radius:999px;overflow:hidden;}
      .tbc-ins-pool-bar-fill{height:100%;background:linear-gradient(90deg,#c0654a,#FFD79E);border-radius:999px;transition:width .8s cubic-bezier(.4,0,.2,1);}
      .tbc-ins-pool-bar-pct{font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:900;color:#FAF9F5;white-space:nowrap;}
      .tbc-ins-pool-bar-lbl{font-family:'Inter',sans-serif;font-size:.57rem;color:rgba(250,249,245,.5);margin-top:4px;position:relative;z-index:1;}

      /* ── Quick Stats Row ── */
      .tbc-ins-quick-stats{display:flex;align-items:center;background:#fff;border:1px solid rgba(26,20,20,.08);border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.04);}
      .tbc-ins-qs{flex:1;padding:14px 12px;text-align:center;}
      .tbc-ins-qs-sep{width:1px;background:rgba(26,20,20,.07);align-self:stretch;flex-shrink:0;}
      .tbc-ins-qs-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.25rem;font-weight:900;color:#1a1414;letter-spacing:-.4px;line-height:1;}
      .tbc-ins-qs-val--red{color:#dc2626;}
      .tbc-ins-qs-lbl{font-family:'Inter',sans-serif;font-size:.57rem;font-weight:700;color:rgba(26,20,20,.44);text-transform:uppercase;letter-spacing:.6px;margin-top:4px;}

      /* ── No Data Empty State ── */
      .tbc-ins-no-data{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;padding:48px 20px;text-align:center;}
      .tbc-ins-no-data-ico{width:56px;height:56px;background:rgba(44,106,84,.08);color:#2c6a54;border-radius:14px;display:flex;align-items:center;justify-content:center;}
      .tbc-ins-no-data-ico i{width:28px;height:28px;}
      .tbc-ins-no-data-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;color:#1a1414;}
      .tbc-ins-no-data-desc{font-family:'Inter',sans-serif;font-size:.8rem;color:rgba(26,20,20,.55);line-height:1.55;max-width:280px;}

      /* ── Modal ── */
      .tbc-modal-overlay{position:fixed;inset:0;z-index:9000;background:rgba(26,20,20,.65);backdrop-filter:blur(5px);display:flex;align-items:center;justify-content:center;padding:20px;}
      .tbc-modal-box{background:#fff;width:100%;max-width:580px;max-height:90vh;overflow-y:auto;border-radius:14px;box-shadow:0 28px 72px rgba(0,0,0,.3),0 4px 16px rgba(0,0,0,.1);border-top:4px solid #2c6a54;animation:tbcModalIn .22s cubic-bezier(.4,0,.2,1);}
      @keyframes tbcModalIn{from{opacity:0;transform:translateY(18px) scale(.97)}to{opacity:1;transform:none}}
      .tbc-modal-hdr{display:flex;align-items:center;justify-content:space-between;padding:18px 20px 14px;background:linear-gradient(135deg,rgba(44,106,84,.04) 0%,rgba(44,106,84,.01) 100%);border-bottom:1px solid rgba(26,20,20,.08);}
      .tbc-modal-title-wrap{display:flex;align-items:center;gap:12px;}
      .tbc-modal-title-wrap>i{width:20px;height:20px;color:#2c6a54;flex-shrink:0;}
      .tbc-modal-eyebrow{font-family:'Inter',sans-serif;font-size:.57rem;font-weight:700;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.7px;}
      .tbc-modal-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:800;color:#1a1414;margin-top:2px;line-height:1.25;max-width:380px;}
      .tbc-modal-close{width:32px;height:32px;display:flex;align-items:center;justify-content:center;background:rgba(26,20,20,.06);border:0;border-radius:8px;cursor:pointer;color:rgba(26,20,20,.44);transition:background .15s;flex-shrink:0;}
      .tbc-modal-close:hover{background:rgba(26,20,20,.12);color:#1a1414;}
      .tbc-modal-close i{width:15px;height:15px;}
      .tbc-modal-body{padding:18px 20px;}
      .tbc-modal-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;}
      @media(max-width:480px){.tbc-modal-grid{grid-template-columns:1fr;}}
      .tbc-modal-stat{padding:10px 12px;background:rgba(250,247,240,.7);border:1px solid rgba(26,20,20,.07);border-radius:8px;}
      .tbc-modal-stat-lbl{font-family:'Inter',sans-serif;font-size:.56rem;font-weight:700;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.6px;}
      .tbc-modal-stat-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:800;color:#1a1414;margin-top:4px;}
      .tbc-modal-prog-wrap{margin-bottom:16px;}
      .tbc-modal-prog-hdr{display:flex;justify-content:space-between;align-items:center;margin-bottom:7px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;color:rgba(26,20,20,.48);text-transform:uppercase;letter-spacing:.5px;}
      .tbc-modal-prog-track{height:10px;background:rgba(26,20,20,.08);border-radius:999px;overflow:hidden;}
      .tbc-modal-prog-fill{height:100%;border-radius:999px;transition:width .6s cubic-bezier(.4,0,.2,1);}
      .tbc-modal-prog-labels{display:flex;justify-content:space-between;margin-top:5px;font-family:'Inter',sans-serif;font-size:.62rem;color:rgba(26,20,20,.36);}
      .tbc-modal-timeline{display:flex;flex-direction:column;gap:0;border:1px solid rgba(26,20,20,.08);border-radius:10px;overflow:hidden;}
      .tbc-modal-tl-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-bottom:1px solid rgba(26,20,20,.06);}
      .tbc-modal-tl-item:last-child{border-bottom:0;}
      .tbc-modal-tl-dot{width:10px;height:10px;border-radius:50%;background:rgba(26,20,20,.14);flex-shrink:0;}
      .tbc-modal-tl-done .tbc-modal-tl-dot{background:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.2);}
      .tbc-modal-tl-dot--pending{background:#d97706;box-shadow:0 0 0 3px rgba(217,119,6,.2);}
      .tbc-modal-tl-lbl{font-family:'Inter',sans-serif;font-size:.6rem;font-weight:700;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.5px;}
      .tbc-modal-tl-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#1a1414;margin-top:1px;}

      /* ── Responsive ── */
      @media(max-width:768px){
        .tbc-ins-drawer{width:100vw;border-left:0;border-top:3px solid #2c6a54;}
        .tbc-ins-trigger span{display:none;}
      }
      @media(max-width:640px){
        .tbc-hdr{flex-direction:column;align-items:flex-start;gap:10px;}
        .tbc-hdr-right{align-self:stretch;justify-content:space-between;}
        .tbc-hdr-pool{align-self:unset;text-align:left;}
        .tbc-filters{flex-direction:column;align-items:stretch;}
        .tbc-search,.tbc-sel{width:100%!important;}
        .tbc-ins-trigger span{display:none;}
      }
      @media(prefers-reduced-motion:reduce){
        .tbc-ins-overlay,.tbc-ins-drawer{transition:none!important;}
      }
      </style>

      <script>
      /* ── Tender Budget Center JS ── */
      function tbcOpenModal(btn) {
        var d = btn.dataset;
        var min  = parseFloat(d.min), max = parseFloat(d.max);
        var q    = parseFloat(d.quote), pct = parseInt(d.pct);
        var mid  = (min + max) / 2;
        var diff = mid - q;
        var barColor = pct >= 95 ? '#dc2626' : pct >= 80 ? '#c0654a' : pct >= 60 ? '#d97706' : '#2c6a54';
        document.getElementById('tbc-modal-title').textContent     = d.tenderTitle;
        document.getElementById('tbc-m-min').textContent           = '₹' + min.toLocaleString('en-IN');
        document.getElementById('tbc-m-max').textContent           = '₹' + max.toLocaleString('en-IN');
        document.getElementById('tbc-m-quote').textContent         = '₹' + q.toLocaleString('en-IN');
        document.getElementById('tbc-m-diff').textContent          = diff >= 0
          ? '₹' + Math.abs(diff).toLocaleString('en-IN') + ' under budget'
          : '₹' + Math.abs(diff).toLocaleString('en-IN') + ' over budget';
        document.getElementById('tbc-m-diff').style.color          = diff >= 0 ? '#2c6a54' : '#dc2626';
        document.getElementById('tbc-m-deadline').textContent      = d.deadline;
        document.getElementById('tbc-m-days').textContent          = parseInt(d.days) >= 0 ? d.days + ' days remaining' : 'Closed';
        document.getElementById('tbc-m-submitted').textContent     = d.bidDate;
        document.getElementById('tbc-m-status').textContent        = d.status;
        document.getElementById('tbc-m-status').style.color        = d.statusColor;
        document.getElementById('tbc-m-pct-lbl').textContent       = pct + '% of budget';
        document.getElementById('tbc-m-pct-lbl').style.color       = barColor;
        document.getElementById('tbc-m-max-lbl').textContent       = '₹' + max.toLocaleString('en-IN');
        document.getElementById('tbc-m-bar').style.width           = Math.min(100, pct) + '%';
        document.getElementById('tbc-m-bar').style.background      = barColor;
        document.getElementById('tbc-m-tl-submitted').textContent  = d.bidDate;
        document.getElementById('tbc-m-tl-deadline').textContent   = d.deadline;
        document.getElementById('tbc-m-tl-status').textContent     = d.status;
        document.getElementById('tbc-m-tl-status').style.color     = d.statusColor;
        document.getElementById('tbc-modal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
        if (window.lucide) lucide.createIcons();
      }
      function tbcCloseModal() {
        document.getElementById('tbc-modal').style.display = 'none';
        if (!document.getElementById('tbc-ins-drawer').classList.contains('is-open')) {
          document.body.style.overflow = '';
        }
      }

      /* ── Budget Insights Drawer ── */
      var _tbcInsClosing = null;
      function tbcInsOpen() {
        if (_tbcInsClosing) { clearTimeout(_tbcInsClosing); _tbcInsClosing = null; }
        var overlay = document.getElementById('tbc-ins-overlay');
        var drawer  = document.getElementById('tbc-ins-drawer');
        overlay.style.display = 'block';
        drawer.style.display  = 'flex';
        void drawer.offsetWidth; /* force reflow so transition fires */
        overlay.classList.add('is-open');
        drawer.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        if (window.lucide) lucide.createIcons();
      }
      function tbcInsClose() {
        var overlay = document.getElementById('tbc-ins-overlay');
        var drawer  = document.getElementById('tbc-ins-drawer');
        overlay.classList.remove('is-open');
        drawer.classList.remove('is-open');
        _tbcInsClosing = setTimeout(function() {
          overlay.style.display = 'none';
          drawer.style.display  = 'none';
          _tbcInsClosing = null;
        }, 320);
        var modal = document.getElementById('tbc-modal');
        if (!modal || modal.style.display !== 'flex') {
          document.body.style.overflow = '';
        }
      }
      function tbcInsToggle() {
        if (document.getElementById('tbc-ins-drawer').classList.contains('is-open')) {
          tbcInsClose();
        } else {
          tbcInsOpen();
        }
      }
      document.getElementById('tbc-ins-overlay').addEventListener('click', tbcInsClose);

      document.addEventListener('keydown', function(e){
        if (e.key === 'Escape') { tbcCloseModal(); tbcInsClose(); }
      });

      document.addEventListener('DOMContentLoaded', function() {
        /* Animated counters */
        document.querySelectorAll('[data-tbc-count]').forEach(function(el) {
          var target = parseInt(el.dataset.tbcCount), cur = 0;
          if (!target) return;
          var step = Math.max(1, Math.ceil(target / 18));
          var t = setInterval(function() {
            cur = Math.min(cur + step, target);
            el.textContent = cur;
            if (cur >= target) clearInterval(t);
          }, 40);
        });

        /* Filter + sort */
        function tbcApplyFilters() {
          var q      = document.getElementById('tbc-search').value.toLowerCase().trim();
          var status = document.getElementById('tbc-filter-status').value;
          var budget = document.getElementById('tbc-filter-budget').value;
          var sort   = document.getElementById('tbc-filter-sort').value;
          var rows   = Array.from(document.querySelectorAll('.tbc-row'));
          rows.forEach(function(row) {
            var title = row.dataset.title || '';
            var city  = row.dataset.city  || '';
            var show  = true;
            if (q && title.indexOf(q) < 0 && city.indexOf(q) < 0) show = false;
            if (status && row.dataset.status !== status) show = false;
            if (budget && row.dataset.budget !== budget) show = false;
            row.style.display = show ? '' : 'none';
          });
          var tbody = document.querySelector('.tbc-table tbody');
          if (!tbody) return;
          var visible = rows.filter(function(r){ return r.style.display !== 'none'; });
          visible.sort(function(a, b) {
            if (sort === 'deadline')    return parseInt(a.dataset.deadline)  - parseInt(b.dataset.deadline);
            if (sort === 'budget_desc') return parseFloat(b.dataset.quote)   - parseFloat(a.dataset.quote);
            if (sort === 'budget_asc')  return parseFloat(a.dataset.quote)   - parseFloat(b.dataset.quote);
            if (sort === 'pct_desc')    return parseInt(b.dataset.pct)       - parseInt(a.dataset.pct);
            return 0;
          });
          visible.forEach(function(r){ tbody.appendChild(r); });
        }
        ['tbc-search','tbc-filter-status','tbc-filter-budget','tbc-filter-sort'].forEach(function(id){
          var el = document.getElementById(id);
          if (el) el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', tbcApplyFilters);
        });
      });
      </script>


      <!-- ── Commission Due ────────────────────────────────── -->
      <section class="dash-section cd-section" style="margin-top:24px">

        <div class="cd-head">
          <div class="cd-head-inner">
            <div class="cd-head-icon"><i data-lucide="receipt"></i></div>
            <div>
              <div class="cd-eyebrow">Platform Fee</div>
              <div style="display:flex;align-items:center;gap:10px;margin-top:2px">
                <h2 class="cd-heading">Commission Due</h2>
                <?php if ($commSummary['pending_count'] > 0): ?>
                <span class="cd-count-badge"><?= (int)$commSummary['pending_count'] ?> pending</span>
                <?php endif; ?>
              </div>
            </div>
          </div>
          <div class="cd-head-right">
            <div class="cd-headline">
              <div class="cd-headline-amt">₹<?= number_format((float)$commSummary['pending_total']) ?></div>
              <div class="cd-headline-lbl">total pending</div>
            </div>
            <a class="cd-viewall" href="<?= APP_URL ?>/agency/commissions.php">
              View All <i data-lucide="arrow-right"></i>
            </a>
          </div>
        </div>

        <?php if ((int)$commSummary['pending_count'] === 0): ?>
          <div class="cd-settled">
            <div class="cd-settled-icon"><i data-lucide="check-circle-2"></i></div>
            <div>
              <div class="cd-settled-title">All settled</div>
              <div class="cd-settled-sub">No pending commissions — you're up to date.</div>
            </div>
          </div>
        <?php else: ?>
          <div class="cd-list">
            <?php foreach ($commDueRows as $cr): ?>
            <div class="cd-row">
              <div class="cd-row-left">
                <div class="cd-row-title"><?= e($cr['title']) ?></div>
                <div class="cd-row-meta">
                  <?php if ($cr['commission_type'] === 'monthly'): ?>
                    <span class="cd-type-badge cd-type-monthly">Monthly · #<?= (int)$cr['month_index'] ?></span>
                  <?php else: ?>
                    <span class="cd-type-badge cd-type-onetime">One-time</span>
                  <?php endif; ?>
                  <span class="cd-period"><?= e(date('M Y', strtotime($cr['period_month']))) ?></span>
                </div>
              </div>
              <div class="cd-row-amt">₹<?= number_format((float)$cr['amount']) ?></div>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <style>
        /* ═══════════════════════════════════════
           COMMISSION DUE — mirrors mb2-section
        ═══════════════════════════════════════ */
        .cd-section{margin-top:24px;}
        .cd-head{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:16px 20px;background:linear-gradient(135deg,#7c3aed 0%,#4c1d95 55%,#6d28d9 100%);border-bottom:2px solid #c0654a;position:relative;overflow:hidden;}
        .cd-head::before{content:'';position:absolute;top:-50px;right:-50px;width:180px;height:180px;border-radius:50%;background:rgba(255,255,255,.04);pointer-events:none;}
        .cd-head-inner{display:flex;align-items:center;gap:14px;position:relative;z-index:1;}
        .cd-head-icon{width:42px;height:42px;flex-shrink:0;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);border-radius:12px;display:flex;align-items:center;justify-content:center;color:#FAF9F5;box-shadow:0 4px 12px rgba(0,0,0,.15);}
        .cd-head-icon i{width:20px;height:20px;}
        .cd-eyebrow{font-family:'Inter',sans-serif;font-size:.56rem;font-weight:700;color:rgba(250,249,245,.6);text-transform:uppercase;letter-spacing:.9px;}
        .cd-heading{font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:900;color:#FAF9F5;letter-spacing:.4px;text-transform:uppercase;margin:0;}
        .cd-count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:26px;height:22px;padding:0 9px;background:rgba(255,255,255,.16);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;border-radius:999px;}
        .cd-head-right{display:flex;align-items:center;gap:14px;position:relative;z-index:1;flex-shrink:0;}
        .cd-headline{text-align:right;}
        .cd-headline-amt{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.4rem;font-weight:900;color:#FAF9F5;letter-spacing:-.5px;line-height:1;}
        .cd-headline-lbl{font-family:'Inter',sans-serif;font-size:.58rem;font-weight:600;color:rgba(250,249,245,.58);text-transform:uppercase;letter-spacing:.6px;margin-top:2px;}
        .cd-viewall{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#FAF9F5;text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:8px;transition:all .2s;white-space:nowrap;}
        .cd-viewall:hover{background:rgba(255,255,255,.22);}
        .cd-viewall i{width:12px;height:12px;transition:transform .2s;}
        .cd-viewall:hover i{transform:translateX(3px);}

        .cd-list{display:flex;flex-direction:column;gap:0;background:#FAF9F5;}
        .cd-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px 20px;border-bottom:1px solid rgba(26,20,20,.07);background:#fff;transition:background .15s;}
        .cd-row:last-child{border-bottom:0;}
        .cd-row:hover{background:rgba(124,58,237,.03);}
        .cd-row-left{min-width:0;flex:1;}
        .cd-row-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:800;color:#1a1414;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:460px;}
        .cd-row-meta{display:flex;align-items:center;gap:8px;margin-top:4px;}
        .cd-type-badge{display:inline-flex;align-items:center;padding:1px 7px;border-radius:3px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;border:1px solid currentColor;white-space:nowrap;}
        .cd-type-monthly{color:#7c3aed;background:rgba(124,58,237,.08);border-color:rgba(124,58,237,.25);}
        .cd-type-onetime{color:#c0654a;background:rgba(192,101,74,.08);border-color:rgba(192,101,74,.25);}
        .cd-period{font-family:'Inter',sans-serif;font-size:.65rem;font-weight:600;color:rgba(26,20,20,.44);}
        .cd-row-amt{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:900;color:#7c3aed;flex-shrink:0;white-space:nowrap;}

        .cd-settled{display:flex;align-items:center;gap:16px;padding:24px 20px;background:#fff;border-top:0;}
        .cd-settled-icon{width:44px;height:44px;flex-shrink:0;background:rgba(5,150,105,.1);color:#059669;border-radius:12px;display:flex;align-items:center;justify-content:center;}
        .cd-settled-icon i{width:22px;height:22px;}
        .cd-settled-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:900;color:#059669;}
        .cd-settled-sub{font-family:'Inter',sans-serif;font-size:.75rem;color:rgba(26,20,20,.5);margin-top:2px;}

        @media(max-width:640px){
          .cd-head{flex-direction:column;align-items:flex-start;gap:10px;}
          .cd-head-right{align-self:stretch;justify-content:space-between;}
          .cd-headline{text-align:left;}
          .cd-row-title{max-width:calc(100vw - 120px);}
        }
        </style>

      </section><!-- /cd-section -->

      <!-- ── My Bids — Premium Card List ── -->
      <section class="dash-section mb2-section" style="margin-top:24px" data-bids-section>

        <div class="mb2-head">
          <div class="mb2-head-inner">
            <div class="mb2-head-icon"><i data-lucide="gavel"></i></div>
            <div>
              <div class="mb2-eyebrow">Bid Portfolio</div>
              <div style="display:flex;align-items:center;gap:10px;margin-top:2px">
                <h2 class="mb2-heading">My Bids</h2>
                <span class="mb2-count-badge"><?= count($recentBids) ?></span>
              </div>
            </div>
          </div>
          <a class="mb2-viewall" href="<?= APP_URL ?>/agency/my_bids.php">
            View All Bids <i data-lucide="arrow-right"></i>
          </a>
        </div>

        <?php if (empty($recentBids)): ?>
          <div class="mb2-empty">
            <div class="mb2-empty-icon"><i data-lucide="inbox"></i></div>
            <h3>No bids submitted yet</h3>
            <p>Browse live tenders and submit your first blind bid. You can bid on up to <?= NORMAL_BID_LIMIT ?> tenders/month on the free plan — unlimited on Premium.</p>
            <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="mb2-empty-cta">
              <i data-lucide="search"></i> Browse Live Tenders
            </a>
          </div>
        <?php else: ?>
          <div class="mb2-list">
            <?php foreach ($recentBids as $i => $b):
              $statusMap = [
                'submitted'   => ['Submitted',   '#2c6a54', 'rgba(44,106,84,.10)'],
                'shortlisted' => ['Shortlisted', '#c0654a', 'rgba(192,101,74,.10)'],
                'accepted'    => ['Accepted',    '#059669', 'rgba(5,150,105,.10)'],
                'rejected'    => ['Rejected',    '#dc2626', 'rgba(220,38,38,.08)'],
                'withdrawn'   => ['Withdrawn',   '#6b6b6b', 'rgba(0,0,0,.06)'],
              ];
              $stat        = $statusMap[$b['status']] ?? ['Unknown','#6b6b6b','rgba(0,0,0,.06)'];
              $deadlineVal = $b['deadline_datetime'] ?? $b['deadline'];
              $daysLeft    = daysUntilDeadline($deadlineVal);
              $bidPid      = !empty($b['bid_pid']) ? (string)$b['bid_pid'] : ('BID-' . str_pad((string)(int)$b['id'], 4, '0', STR_PAD_LEFT));
              $seqNum      = $i + 1;
              $urgent      = $daysLeft >= 0 && $daysLeft <= 3 && $b['status'] === 'submitted';
              $bidAmt      = calculateEffectiveBidTotal($b['quoted_price'], $b['gst_inclusive'] ?? 0, $myCommRate);
            ?>
            <div class="mb2-card">
              <div class="mb2-card-sideleft" style="background:<?= $stat[1] ?>"></div>
              <div class="mb2-card-inner">

                <div class="mb2-card-hdr">
                  <div class="mb2-card-hdr-left">
                    <span class="mb2-seq"><?= $seqNum ?></span>
                    <div>
                      <div class="mb2-card-name"><?= e($b['title']) ?></div>
                      <div class="mb2-card-meta">
                        <span class="mb2-card-loc"><i data-lucide="map-pin" style="width:10px;height:10px;color:#c0654a"></i><?= e($b['city'] ?: '—') ?><?= $b['state'] ? ', '.e($b['state']) : '' ?><?= !empty($b['pincode']) ? ' - '.e($b['pincode']) : '' ?></span>
                        <span class="mb2-meta-sep">·</span>
                        <span class="mb2-bid-id"><i data-lucide="hash" style="width:9px;height:9px"></i><?= e(strtoupper($bidPid)) ?></span>
                      </div>
                    </div>
                  </div>
                  <span class="mb2-status-pill" style="color:<?= $stat[1] ?>;background:<?= $stat[2] ?>;border-color:<?= $stat[1] ?>">
                    <span class="mb2-status-dot" style="background:<?= $stat[1] ?>"></span><?= $stat[0] ?>
                  </span>
                </div>

                <div class="mb2-card-body">
                  <div class="mb2-metric">
                    <div class="mb2-metric-lbl"><i data-lucide="indian-rupee" style="width:10px;height:10px"></i> Your Bid</div>
                    <div class="mb2-metric-amt">₹<?= number_format($bidAmt) ?></div>
                    <?php if ($b['gst_inclusive']): ?><div class="mb2-metric-hint">GST inclusive</div><?php else: ?><div class="mb2-metric-hint">+ GST as applicable</div><?php endif; ?>
                  </div>
                  <div class="mb2-metric-sep"></div>
                  <div class="mb2-metric">
                    <div class="mb2-metric-lbl"><i data-lucide="calendar-plus" style="width:10px;height:10px"></i> Submitted</div>
                    <div class="mb2-metric-val"><?= date('d M Y', strtotime($b['created_at'])) ?></div>
                  </div>
                  <div class="mb2-metric-sep"></div>
                  <div class="mb2-metric">
                    <div class="mb2-metric-lbl"><i data-lucide="calendar-x" style="width:10px;height:10px"></i> Deadline</div>
                    <div class="mb2-metric-val<?= $urgent ? ' mb2-urgent-val' : '' ?>"><?= formatDeadlineDisplay($deadlineVal) ?></div>
                    <?php if ($daysLeft >= 0 && $b['status'] === 'submitted'): ?>
                      <div class="mb2-days-badge<?= $urgent ? ' mb2-urgent-badge' : '' ?>"><?= $daysLeft ?>d left</div>
                    <?php endif; ?>
                  </div>
                  <div class="mb2-card-actions">
                    <?php if (!empty($b['tender_pid'])): ?>
                    <a href="<?= APP_URL ?>/agency/tender_detail.php?id=<?= (int)$b['tender_id'] ?>" class="mb2-view-btn">
                      <i data-lucide="eye"></i> View
                    </a>
                    <?php endif; ?>
                  </div>
                </div>

              </div>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <style>
      /* ═══════════════════════════════════════
         MY BIDS — Premium Card List
      ═══════════════════════════════════════ */
      .mb2-section{margin-top:24px;}
      .mb2-head{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:16px 20px;background:linear-gradient(135deg,#2c6a54 0%,#1a4a3a 55%,#1f5742 100%);border-bottom:2px solid #c0654a;position:relative;overflow:hidden;}
      .mb2-head::before{content:'';position:absolute;top:-50px;right:-50px;width:180px;height:180px;border-radius:50%;background:rgba(255,255,255,.04);pointer-events:none;}
      .mb2-head-inner{display:flex;align-items:center;gap:14px;position:relative;z-index:1;}
      .mb2-head-icon{width:42px;height:42px;flex-shrink:0;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);border-radius:12px;display:flex;align-items:center;justify-content:center;color:#FAF9F5;box-shadow:0 4px 12px rgba(0,0,0,.15);}
      .mb2-head-icon i{width:20px;height:20px;}
      .mb2-eyebrow{font-family:'Inter',sans-serif;font-size:.56rem;font-weight:700;color:rgba(250,249,245,.6);text-transform:uppercase;letter-spacing:.9px;}
      .mb2-heading{font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:900;color:#FAF9F5;letter-spacing:.4px;text-transform:uppercase;margin:0;}
      .mb2-count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:26px;height:22px;padding:0 8px;background:rgba(255,255,255,.16);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;border-radius:999px;}
      .mb2-viewall{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#FAF9F5;text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:8px;transition:all .2s;white-space:nowrap;position:relative;z-index:1;}
      .mb2-viewall:hover{background:rgba(255,255,255,.22);}
      .mb2-viewall i{width:12px;height:12px;transition:transform .2s;}
      .mb2-viewall:hover i{transform:translateX(3px);}

      .mb2-list{display:flex;flex-direction:column;gap:10px;padding:16px 20px;background:#FAF9F5;}
      .mb2-card{display:flex;background:#fff;border:1px solid rgba(26,20,20,.08);border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,.04),0 1px 3px rgba(0,0,0,.03);overflow:hidden;transition:transform .2s cubic-bezier(.4,0,.2,1),box-shadow .2s cubic-bezier(.4,0,.2,1);}
      .mb2-card:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.09),0 2px 8px rgba(0,0,0,.05);}
      .mb2-card-sideleft{width:4px;flex-shrink:0;}
      .mb2-card-inner{flex:1;min-width:0;}

      .mb2-card-hdr{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:14px 16px 10px;}
      .mb2-card-hdr-left{display:flex;align-items:flex-start;gap:11px;min-width:0;flex:1;}
      .mb2-seq{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:rgba(44,106,84,.08);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.76rem;font-weight:900;border:1.5px solid rgba(44,106,84,.2);flex-shrink:0;}
      .mb2-card-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.93rem;font-weight:800;color:#1a1414;line-height:1.3;letter-spacing:-.2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:420px;}
      .mb2-card-meta{display:flex;align-items:center;gap:6px;margin-top:4px;flex-wrap:wrap;}
      .mb2-card-loc{display:inline-flex;align-items:center;gap:4px;font-family:'Inter',sans-serif;font-size:.67rem;font-weight:600;color:rgba(26,20,20,.55);}
      .mb2-meta-sep{color:rgba(26,20,20,.22);font-size:.65rem;}
      .mb2-bid-id{display:inline-flex;align-items:center;gap:3px;font-family:'Inter',monospace;font-size:.65rem;font-weight:700;color:#2c6a54;background:rgba(44,106,84,.06);padding:1px 7px;border-radius:4px;border:1px solid rgba(44,106,84,.14);}
      .mb2-status-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;letter-spacing:.6px;text-transform:uppercase;border:1px solid currentColor;white-space:nowrap;flex-shrink:0;}
      .mb2-status-dot{width:5px;height:5px;border-radius:50%;flex-shrink:0;}

      .mb2-card-body{display:flex;align-items:center;gap:0;padding:0 16px 14px;flex-wrap:wrap;}
      .mb2-metric{display:flex;flex-direction:column;gap:3px;padding:10px 16px;flex:1;min-width:120px;}
      .mb2-metric:first-child{padding-left:0;}
      .mb2-metric-sep{width:1px;background:rgba(26,20,20,.07);align-self:stretch;flex-shrink:0;}
      .mb2-metric-lbl{display:inline-flex;align-items:center;gap:3px;font-family:'Inter',sans-serif;font-size:.55rem;font-weight:700;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.5px;}
      .mb2-metric-amt{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.15rem;font-weight:900;color:#2c6a54;letter-spacing:-.4px;line-height:1.1;}
      .mb2-metric-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414;line-height:1.2;}
      .mb2-metric-hint{font-family:'Inter',sans-serif;font-size:.6rem;color:rgba(26,20,20,.38);margin-top:1px;}
      .mb2-urgent-val{color:#dc2626;}
      .mb2-days-badge{display:inline-flex;padding:1px 7px;border-radius:999px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:.4px;text-transform:uppercase;color:#d97706;background:rgba(217,119,6,.1);width:fit-content;margin-top:3px;}
      .mb2-urgent-badge{color:#FAF9F5;background:#dc2626;}

      .mb2-card-actions{margin-left:auto;padding-left:12px;display:flex;align-items:center;flex-shrink:0;}
      .mb2-view-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FAF9F5;text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-bottom:2px solid #c0654a;border-radius:8px;box-shadow:0 3px 10px rgba(44,106,84,.2);transition:transform .15s,box-shadow .15s;}
      .mb2-view-btn:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(44,106,84,.32);}
      .mb2-view-btn i{width:13px;height:13px;}

      .mb2-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:50px 30px;background:linear-gradient(135deg,#fff 0%,rgba(44,106,84,.04) 100%);border:1px dashed rgba(44,106,84,.25);border-top:0;text-align:center;}
      .mb2-empty-icon{width:54px;height:54px;background:rgba(44,106,84,.08);color:#2c6a54;border-radius:14px;display:flex;align-items:center;justify-content:center;}
      .mb2-empty-icon i{width:26px;height:26px;}
      .mb2-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:800;color:#1a1414;margin:0;}
      .mb2-empty p{margin:0;font-size:.86rem;color:rgba(26,20,20,.6);line-height:1.55;max-width:480px;}
      .mb2-empty-cta{display:inline-flex;align-items:center;gap:7px;padding:11px 20px;background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;text-decoration:none;border-bottom:2px solid #c0654a;border-radius:8px;box-shadow:0 4px 14px rgba(44,106,84,.22);transition:transform .18s;margin-top:8px;}
      .mb2-empty-cta:hover{transform:translateY(-1px);}
      .mb2-empty-cta i{width:14px;height:14px;}

      @media(max-width:860px){
        .mb2-card-name{max-width:260px;}
        .mb2-card-body{flex-wrap:wrap;gap:0;}
        .mb2-metric{min-width:calc(50% - 1px);}
        .mb2-metric-sep:nth-child(4){display:none;}
        .mb2-card-actions{width:100%;padding:0 0 8px 0;justify-content:flex-end;}
      }
      @media(max-width:600px){
        .mb2-card-hdr{flex-direction:column;}
        .mb2-status-pill{align-self:flex-start;}
        .mb2-metric{min-width:100%;padding-left:0;}
        .mb2-metric-sep{display:none;}
      }
      </style>


      <!-- ── Live Tenders — Modern Card Grid ── -->
      <section class="dash-section lt2-section" data-tenders-section>

        <div class="lt2-head">
          <div class="lt2-head-inner">
            <div class="lt2-head-icon"><i data-lucide="radio-tower"></i></div>
            <div>
              <div class="lt2-eyebrow"><span class="lt2-live-dot"></span> Live Opportunities</div>
              <div style="display:flex;align-items:center;gap:10px;margin-top:2px">
                <h2 class="lt2-heading">Live Tenders</h2>
                <span class="lt2-count-badge"><?= count($recentTenders) ?></span>
              </div>
            </div>
          </div>
          <a class="lt2-browse-btn" href="<?= APP_URL ?>/agency/browse_tenders.php">
            Browse All <i data-lucide="arrow-right"></i>
          </a>
        </div>

        <?php if (empty($recentTenders)): ?>
        <div class="lt2-empty">
          <div class="lt2-empty-icon"><i data-lucide="radio-tower"></i></div>
          <h3>No live tenders right now</h3>
          <p>No tenders currently match your eligibility. <?= $isPrem ? 'Premium gives you access to all tenders.' : 'Free plan = standard tenders only. Upgrade to Premium to unlock high-ticket tenders (₹10L+).' ?></p>
        </div>
        <?php else: ?>
        <div class="lt2-grid">
          <?php foreach ($recentTenders as $i => $t):
            $deadlineVal = $t['deadline_datetime'] ?? $t['deadline'];
            $daysLeft   = daysUntilDeadline($deadlineVal);
            $tenderPid  = !empty($t['public_id']) ? (string)$t['public_id'] : ('TND-' . str_pad((string)(int)$t['id'], 4, '0', STR_PAD_LEFT));
            $seqNum     = $i + 1;
            $urgent     = $daysLeft >= 0 && $daysLeft <= 3;
            $alreadyBid = !empty($t['my_bid_id']);
            $dlColor    = $urgent ? '#dc2626' : ($daysLeft !== null && $daysLeft <= 7 ? '#d97706' : '#2c6a54');
            $accentColor = $urgent ? '#dc2626' : ($alreadyBid ? '#2c6a54' : '#c0654a');
          ?>
          <div class="lt2-card<?= $urgent ? ' lt2-card--urgent' : '' ?><?= $alreadyBid ? ' lt2-card--bidded' : '' ?>">
            <div class="lt2-card-topline" style="background:<?= $accentColor ?>"></div>

            <div class="lt2-card-hdr">
              <div class="lt2-card-num-wrap">
                <span class="lt2-card-num"><?= $seqNum ?></span>
                <span class="lt2-card-tid"><?= e(strtoupper($tenderPid)) ?></span>
              </div>
              <div class="lt2-card-pills">
                <?php if ($urgent): ?><span class="lt2-pill lt2-pill--urgent"><i data-lucide="zap" style="width:9px;height:9px"></i> URGENT</span><?php endif; ?>
                <?php if (!$urgent && $daysLeft !== null && $daysLeft <= 7): ?><span class="lt2-pill lt2-pill--soon">CLOSING SOON</span><?php endif; ?>
                <?php if ($t['is_high_ticket']): ?><span class="lt2-pill lt2-pill--ht"><i data-lucide="star" style="width:9px;height:9px"></i> PREMIUM</span><?php endif; ?>
                <?php if ($alreadyBid): ?><span class="lt2-pill lt2-pill--bid"><i data-lucide="check" style="width:9px;height:9px"></i> BID PLACED</span><?php endif; ?>
              </div>
            </div>

            <div class="lt2-card-body">
              <h3 class="lt2-card-name"><?= e($t['title']) ?></h3>
              <div class="lt2-chips">
                <span class="lt2-chip lt2-chip--loc">
                  <i data-lucide="map-pin"></i>
                  <?= e($t['city'] ?: '—') ?><?= $t['state'] ? ', '.e($t['state']) : '' ?><?= !empty($t['pincode']) ? ' - '.e($t['pincode']) : '' ?>
                </span>
                <?php if ($t['num_guards']): ?><span class="lt2-chip"><i data-lucide="shield"></i><?= (int)$t['num_guards'] ?> guards</span><?php endif; ?>
                <span class="lt2-chip"><i data-lucide="users"></i><?= (int)$t['bid_count'] ?> bid<?= (int)$t['bid_count'] !== 1 ? 's' : '' ?></span>
              </div>
            </div>

            <div class="lt2-card-metrics">
              <div class="lt2-card-budget">
                <div class="lt2-metric-lbl"><i data-lucide="indian-rupee" style="width:10px;height:10px"></i> Budget</div>
                <div class="lt2-budget-val"><?= formatBudgetRange($t['value_min'], $t['value_max']) ?></div>
              </div>
              <div class="lt2-card-dl">
                <div class="lt2-metric-lbl"><i data-lucide="calendar" style="width:10px;height:10px"></i> Deadline</div>
                <div class="lt2-dl-date" style="color:<?= $dlColor ?>"><?= formatDeadlineDisplay($deadlineVal) ?></div>
                <?php if ($daysLeft >= 0): ?>
                  <div class="lt2-dl-badge" style="color:<?= $dlColor ?>;background:<?= $urgent ? 'rgba(220,38,38,.1)' : ($daysLeft <= 7 ? 'rgba(217,119,6,.1)' : 'rgba(44,106,84,.1)') ?>"><?= $daysLeft === 0 ? 'Today!' : ($daysLeft === 1 ? 'Tomorrow' : $daysLeft.'d left') ?></div>
                <?php else: ?><div class="lt2-dl-badge" style="color:#6b7280;background:rgba(107,114,128,.1)">Closed</div><?php endif; ?>
              </div>
            </div>

            <div class="lt2-card-footer">
              <?php if ($alreadyBid): ?>
                <span class="lt2-bidded-chip"><i data-lucide="check-circle-2"></i> Bid Submitted</span>
                <a href="<?= APP_URL ?>/agency/tender_detail.php?id=<?= (int)$t['id'] ?>" class="lt2-btn-view">View <i data-lucide="external-link"></i></a>
              <?php else: ?>
                <a href="<?= APP_URL ?>/agency/submit_bid.php?tender_id=<?= (int)$t['id'] ?>" class="lt2-btn-bid"><i data-lucide="gavel"></i> Bid Now</a>
                <a href="<?= APP_URL ?>/agency/tender_detail.php?id=<?= (int)$t['id'] ?>" class="lt2-btn-view">View <i data-lucide="arrow-right"></i></a>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

      </section>

      <style>
      /* ═══════════════════════════════════════
         LIVE TENDERS — Modern Card Grid
      ═══════════════════════════════════════ */
      .lt2-section{margin-top:24px;}
      .lt2-head{
        display:flex;align-items:center;justify-content:space-between;gap:16px;
        padding:16px 20px;
        background:linear-gradient(135deg,#c0654a 0%,#8b3d26 55%,#a14e36 100%);
        border-bottom:2px solid #2c6a54;position:relative;overflow:hidden;
      }
      .lt2-head::before{content:'';position:absolute;top:-50px;right:-50px;width:180px;height:180px;border-radius:50%;background:rgba(255,255,255,.05);pointer-events:none;}
      .lt2-head-inner{display:flex;align-items:center;gap:14px;position:relative;z-index:1;}
      .lt2-head-icon{width:42px;height:42px;flex-shrink:0;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.2);border-radius:12px;display:flex;align-items:center;justify-content:center;color:#FAF9F5;box-shadow:0 4px 12px rgba(0,0,0,.15);}
      .lt2-head-icon i{width:20px;height:20px;}
      .lt2-eyebrow{display:inline-flex;align-items:center;gap:6px;font-family:'Inter',sans-serif;font-size:.56rem;font-weight:700;color:rgba(250,249,245,.65);text-transform:uppercase;letter-spacing:.9px;}
      .lt2-live-dot{width:6px;height:6px;border-radius:50%;background:#FFD79E;box-shadow:0 0 0 3px rgba(255,215,158,.3);animation:lt2Pulse 1.6s infinite;flex-shrink:0;}
      @keyframes lt2Pulse{0%,100%{opacity:1}50%{opacity:.3}}
      .lt2-heading{font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:900;color:#FAF9F5;letter-spacing:.4px;text-transform:uppercase;margin:0;}
      .lt2-count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:26px;height:22px;padding:0 8px;background:rgba(255,255,255,.18);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;border-radius:999px;}
      .lt2-browse-btn{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);color:#FAF9F5;text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:8px;transition:all .2s;white-space:nowrap;position:relative;z-index:1;}
      .lt2-browse-btn:hover{background:rgba(255,255,255,.24);}
      .lt2-browse-btn i{width:12px;height:12px;transition:transform .2s;}
      .lt2-browse-btn:hover i{transform:translateX(3px);}

      .lt2-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;padding:20px;background:#FAF9F5;}
      @media(max-width:1200px){.lt2-grid{grid-template-columns:repeat(2,1fr);}}
      @media(max-width:700px){.lt2-grid{grid-template-columns:1fr;gap:12px;padding:14px;}}

      .lt2-card{position:relative;display:flex;flex-direction:column;background:#fff;border:1px solid rgba(26,20,20,.09);border-radius:14px;box-shadow:0 2px 8px rgba(0,0,0,.05),0 1px 3px rgba(0,0,0,.03);overflow:hidden;transition:transform .22s cubic-bezier(.4,0,.2,1),box-shadow .22s cubic-bezier(.4,0,.2,1);}
      .lt2-card:hover{transform:translateY(-4px);box-shadow:0 12px 32px rgba(0,0,0,.1),0 4px 12px rgba(0,0,0,.06);}
      .lt2-card--urgent{border-color:rgba(220,38,38,.2);animation:lt2UrgentGlow 2.5s infinite;}
      @keyframes lt2UrgentGlow{0%,100%{box-shadow:0 2px 8px rgba(220,38,38,.07)}50%{box-shadow:0 4px 22px rgba(220,38,38,.22)}}
      .lt2-card--bidded{opacity:.8;}
      .lt2-card-topline{height:3px;width:100%;flex-shrink:0;}

      .lt2-card-hdr{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:12px 14px 0;}
      .lt2-card-num-wrap{display:flex;align-items:center;gap:7px;}
      .lt2-card-num{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:rgba(192,101,74,.1);color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;border:1.5px solid rgba(192,101,74,.25);flex-shrink:0;}
      .lt2-card-tid{font-family:'Inter',monospace;font-size:.57rem;font-weight:700;color:rgba(26,20,20,.35);letter-spacing:.4px;}
      .lt2-card-pills{display:flex;align-items:center;gap:4px;flex-wrap:wrap;justify-content:flex-end;}
      .lt2-pill{display:inline-flex;align-items:center;gap:3px;padding:2px 7px;border-radius:999px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.5rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;white-space:nowrap;}
      .lt2-pill--urgent{color:#dc2626;background:rgba(220,38,38,.1);border:1px solid rgba(220,38,38,.25);}
      .lt2-pill--soon{color:#d97706;background:rgba(217,119,6,.1);border:1px solid rgba(217,119,6,.22);}
      .lt2-pill--ht{color:#c0654a;background:rgba(192,101,74,.1);border:1px solid rgba(192,101,74,.25);}
      .lt2-pill--bid{color:#2c6a54;background:rgba(44,106,84,.1);border:1px solid rgba(44,106,84,.22);}

      .lt2-card-body{padding:10px 14px 8px;}
      .lt2-card-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:800;color:#1a1414;line-height:1.35;letter-spacing:-.2px;margin:0 0 10px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
      .lt2-chips{display:flex;align-items:center;gap:5px;flex-wrap:wrap;}
      .lt2-chip{display:inline-flex;align-items:center;gap:4px;padding:3px 8px;background:rgba(26,20,20,.04);border:1px solid rgba(26,20,20,.08);border-radius:999px;font-family:'Inter',sans-serif;font-size:.63rem;font-weight:600;color:rgba(26,20,20,.62);white-space:nowrap;}
      .lt2-chip i{width:10px;height:10px;flex-shrink:0;}
      .lt2-chip--loc{color:#c0654a;background:rgba(192,101,74,.06);border-color:rgba(192,101,74,.18);}

      .lt2-card-metrics{display:flex;align-items:stretch;margin:4px 14px 0;background:rgba(44,106,84,.04);border:1px solid rgba(44,106,84,.11);border-radius:10px;overflow:hidden;}
      .lt2-card-budget{flex:1;padding:10px 12px;display:flex;flex-direction:column;gap:3px;}
      .lt2-card-dl{flex:1;padding:10px 12px;display:flex;flex-direction:column;gap:3px;border-left:1px solid rgba(44,106,84,.11);align-items:flex-end;}
      .lt2-metric-lbl{display:inline-flex;align-items:center;gap:3px;font-family:'Inter',sans-serif;font-size:.55rem;font-weight:700;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.5px;}
      .lt2-budget-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:.96rem;font-weight:900;color:#2c6a54;letter-spacing:-.3px;line-height:1.1;}
      .lt2-dl-date{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;line-height:1.1;}
      .lt2-dl-badge{display:inline-flex;align-items:center;padding:1px 7px;border-radius:999px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:.4px;text-transform:uppercase;}

      .lt2-card-footer{display:flex;align-items:center;gap:8px;padding:12px 14px 14px;border-top:1px solid rgba(26,20,20,.06);margin-top:auto;}
      .lt2-btn-bid{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:8px 14px;background:linear-gradient(180deg,#c0654a 0%,#a14e36 100%);color:#FAF9F5;text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;border-bottom:2px solid #2c6a54;border-radius:8px;box-shadow:0 3px 10px rgba(192,101,74,.22);transition:transform .15s,box-shadow .15s;}
      .lt2-btn-bid:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(192,101,74,.38);}
      .lt2-btn-bid i{width:13px;height:13px;}
      .lt2-btn-view{display:inline-flex;align-items:center;gap:5px;padding:8px 12px;background:transparent;border:1px solid rgba(26,20,20,.15);color:rgba(26,20,20,.6);text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.63rem;font-weight:700;letter-spacing:.4px;text-transform:uppercase;border-radius:8px;transition:all .15s;white-space:nowrap;}
      .lt2-btn-view:hover{background:rgba(26,20,20,.04);border-color:rgba(26,20,20,.25);color:#1a1414;}
      .lt2-btn-view i{width:11px;height:11px;transition:transform .15s;}
      .lt2-btn-view:hover i{transform:translateX(2px);}
      .lt2-bidded-chip{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:8px 12px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.2);color:#2c6a54;border-radius:8px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;}
      .lt2-bidded-chip i{width:13px;height:13px;}

      .lt2-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:50px 30px;background:linear-gradient(135deg,#fff 0%,rgba(192,101,74,.04) 100%);border:1px dashed rgba(192,101,74,.3);border-top:0;text-align:center;}
      .lt2-empty-icon{width:52px;height:52px;background:rgba(192,101,74,.1);color:#c0654a;border-radius:14px;display:flex;align-items:center;justify-content:center;}
      .lt2-empty-icon i{width:24px;height:24px;}
      .lt2-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;color:#1a1414;margin:0;}
      .lt2-empty p{margin:0;font-size:.83rem;color:rgba(26,20,20,.6);line-height:1.55;max-width:480px;}
      </style>


    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->
<script>
  /* Re-order: Live Tenders appears ABOVE My Bids on screen (no source-file shuffling required) */
  (function(){
    var bids   = document.querySelector('[data-bids-section]');
    var tenders= document.querySelector('[data-tenders-section]');
    if (bids && tenders && bids.parentNode === tenders.parentNode) {
      bids.parentNode.insertBefore(tenders, bids);
    }
  })();
</script>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 1024px) {
  .stats-grid { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 900px) {
  /* Collapse the Opportunities & Bids twin grid (1.5fr 1fr) to a single stacked column */
  div[style*="grid-template-columns:1.5fr 1fr"]{grid-template-columns:1fr !important;gap:14px !important}
}
@media (max-width: 768px) {
  div[style*="grid-template-columns:repeat(3"] { grid-template-columns: 1fr !important; }
  div[style*="grid-template-columns:1fr 1fr"] { grid-template-columns: 1fr !important; }
  div[style*="grid-template-columns:1.5fr 1fr"]{ grid-template-columns:1fr !important; }
  .stats-grid { grid-template-columns: repeat(2, 1fr) !important; gap: 10px !important; }
  .stat-card { padding: 14px !important; }
  .stat-value { font-size: 1.4rem !important; }
  .stat-label { font-size: .7rem !important; }
  .stat-icon { width: 32px !important; height: 32px !important; }
  .stat-icon svg { width: 14px !important; height: 14px !important; }

  /* Profile metrics — stack 2-col on tightest phones */
  .gd-pro-metrics { grid-template-columns: 1fr 1fr !important; }
  .gd-pro-btn-primary, .gd-pro-btn-ghost { width: 100%; justify-content: center; }

  /* Available Tenders + My Recent Bids row content — let titles wrap, no truncation */
  .panel a[href*="tender_detail"],
  .panel a[href*="submit_bid"],
  .panel a[href*="view_bids"]{
    flex-wrap:wrap !important;
    align-items:stretch !important;
  }
  .panel a[href*="tender_detail"] > div,
  .panel a[href*="submit_bid"] > div,
  .panel a[href*="view_bids"] > div{ min-width:0 !important; }
  .panel a[href*="tender_detail"] > div:first-child,
  .panel a[href*="submit_bid"] > div:first-child,
  .panel a[href*="view_bids"] > div:first-child{ width:100% !important; }
  .panel a[href*="tender_detail"] > div[style*="text-align:right"],
  .panel a[href*="submit_bid"] > div[style*="text-align:right"],
  .panel a[href*="view_bids"] > div[style*="text-align:right"]{
    text-align:left !important;
    display:flex !important;
    align-items:center !important;
    justify-content:space-between !important;
    width:100% !important;
    gap:10px !important;
    padding-top:6px;
  }
  /* Force titles to wrap onto two lines instead of getting "..." truncated */
  .panel a[href*="tender_detail"] div[style*="white-space:nowrap"],
  .panel a[href*="submit_bid"]   div[style*="white-space:nowrap"],
  .panel a[href*="view_bids"]    div[style*="white-space:nowrap"]{
    white-space:normal !important;
    overflow:visible !important;
    text-overflow:clip !important;
    word-break:break-word !important;
    line-height:1.25 !important;
  }
  /* Win more deals card — was wrapping each word vertically */
  .win-more-cta{flex-wrap:wrap !important}
  .win-more-cta > div{flex:1 1 100% !important;width:100% !important}
  .win-more-cta > div > div:first-child{font-size:.95rem !important;white-space:normal !important}
  .win-more-cta > div > div:last-child{font-size:.78rem !important;white-space:normal !important}

  /* Recent Bids panel — pid chip on its own row to avoid cramping */
  .recent-bids-panel .badge{font-size:.55rem !important}
}
@media (max-width: 480px) {
  .stats-grid { grid-template-columns: repeat(2, 1fr) !important; gap: 8px !important; }
  .stat-value { font-size: 1.25rem !important; }
  /* Tighter inner padding on stacked panel cards */
  .panel a[href*="tender_detail"],
  .panel a[href*="submit_bid"],
  .panel a[href*="view_bids"]{ padding:10px 12px !important; }
}
</style>
<?php include __DIR__ . '/../includes/status-viewer.php'; ?>
</body>
</html>

<style>
/* Force sharp corners + compact size on topbar Browse Tenders button */
.topbar .btn,
.topbar .btn-primary,
.topbar .btn-sm,
.topbar a.btn,
.topbar a[class*="btn"]{
  border-radius:0 !important;
  padding:7px 14px !important;
  font-size:.74rem !important;
  font-weight:800 !important;
  letter-spacing:.5px !important;
  height:auto !important;
  gap:6px !important;
}
.topbar a[class*="btn"] svg,
.topbar a[class*="btn"] i{
  width:13px !important;height:13px !important;
}

/* Smaller status pills (Accepted / Withdrawn / Pending) inside Recent Bids */
.recent-bids-panel .badge{
  font-size:.55rem !important;
  font-weight:800 !important;
  letter-spacing:.6px !important;
  padding:2px 7px !important;
  line-height:1.25 !important;
}

/* Bid public-ID chip — sage green hover instead of black */
.rb-bid-pid{
  display:inline-flex;align-items:center;gap:3px;
  padding:2px 7px;
  background:rgba(44,106,84,.06);
  border:1px solid rgba(44,106,84,.2);
  color:#2c6a54;
  font-family:'Inter',monospace;
  font-size:.62rem;font-weight:700;
  cursor:pointer;
  transition:all .18s ease;
}
.rb-bid-pid:hover{
  background:#2c6a54;
  color:#FAF9F5;
  border-color:#2c6a54;
  box-shadow:0 4px 10px rgba(44,106,84,.28);
}
.rb-bid-pid i{width:9px;height:9px}

/* ═══════════════════════════════════════════════════
   AGENCY DASHBOARD — Global Elevation & Spacing
═══════════════════════════════════════════════════ */

/* Page wrapper breathing room */
.page-content{
  padding:20px 24px 40px !important;
  max-width:1440px;
}
@media(max-width:768px){.page-content{padding:14px 14px 32px !important;}}

/* Section cards — consistent rounded look */
.dash-section{
  border-radius:14px !important;
  overflow:hidden !important;
  border:1px solid rgba(26,20,20,.08) !important;
  box-shadow:0 2px 10px rgba(0,0,0,.04),0 1px 3px rgba(0,0,0,.03) !important;
  background:#fff;
}
/* Sections with gradient headers already have their own bg */
.tbc-section{background:transparent !important;}

/* Section head icons (topbar eyebrow area) */
.dash-section-head{
  display:flex;align-items:center;justify-content:space-between;
  padding:12px 18px;
  border-bottom:1px solid rgba(26,20,20,.07);
  background:rgba(250,247,240,.6);
}
.dash-section-head-left{display:flex;align-items:center;gap:9px;}
.dash-section-icon{
  width:28px;height:28px;border-radius:8px;
  background:rgba(44,106,84,.1);color:#2c6a54;
  display:flex;align-items:center;justify-content:center;flex-shrink:0;
}
.section-title{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.8rem;font-weight:800;color:#1a1414;
  letter-spacing:.4px;text-transform:uppercase;margin:0;
}

/* Profile card — rounded inside section */
.gd-pro-card{border-radius:0 !important;}

/* Premium sub card */
.gd-sub2{border-radius:0 !important;}

/* Flash alert */
.alert{border-radius:10px !important;}

/* Upgrade ticker — full bleed */
.prem-ticker{border-radius:10px !important;margin-bottom:20px !important;}

/* Smooth section transitions */
.dash-section{transition:box-shadow .2s;}
.dash-section:hover{box-shadow:0 4px 20px rgba(0,0,0,.07),0 1px 4px rgba(0,0,0,.04) !important;}

/* Page-level ambient background */
.page-content > *{animation:gdFadeUp .35s cubic-bezier(.4,0,.2,1) both;}
.page-content > *:nth-child(2){animation-delay:.04s;}
.page-content > *:nth-child(3){animation-delay:.08s;}
.page-content > *:nth-child(4){animation-delay:.12s;}
.page-content > *:nth-child(5){animation-delay:.16s;}
@keyframes gdFadeUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}

/* Respect reduced motion */
@media(prefers-reduced-motion:reduce){
  .page-content > *{animation:none !important;}
  .lt2-card,.mb2-card,.gd-pro-metric{transition:none !important;}
}
</style>
