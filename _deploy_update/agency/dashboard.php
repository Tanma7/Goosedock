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

/* ── Monthly bid usage (permanent free-slot consumption — withdrawals do NOT refund) ── */
$monthUsed = bidsUsedThisMonth($uid);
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

    <!-- Topbar icon-button styling (the .nav-* CSS lives in the public header, not loaded here) -->
    <style>
      .topbar-right .nav-status,
      .topbar-right .nav-blog {
        position:relative; display:inline-flex; align-items:center; justify-content:center;
        width:36px; height:36px; flex-shrink:0; padding:0;
        background:#fff; border:1px solid rgba(26,20,20,.1); border-radius:50%;
        color:rgba(26,20,20,.55); cursor:pointer; text-decoration:none;
        transition:background .15s, border-color .15s, color .15s;
      }
      .topbar-right .nav-status:hover,
      .topbar-right .nav-blog:hover {
        background:rgba(44,106,84,.06); border-color:rgba(44,106,84,.25); color:#2c6a54;
      }
      .topbar-right .nav-blog svg { width:18px; height:18px; }
      .topbar-right .gd-story-svg { width:24px; height:24px; }
      .topbar-right .nav-tip { display:none !important; }
      @media (max-width:560px) { .topbar-right .nav-blog { display:none; } }
    </style>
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

        <!-- (Notification bell is rendered once by includes/topbar-user.php below) -->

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

      <?php require __DIR__ . '/../includes/verified-badge.php'; ?>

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
        .cd-head{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:11px 16px;background:linear-gradient(135deg,#2c6a54 0%,#1f5742 55%,#235640 100%);border-bottom:2px solid #c0654a;position:relative;overflow:hidden;}
        .cd-head::before{content:'';position:absolute;top:-50px;right:-50px;width:180px;height:180px;border-radius:50%;background:rgba(255,255,255,.05);pointer-events:none;}
        .cd-head-inner{display:flex;align-items:center;gap:11px;position:relative;z-index:1;}
        .cd-head-icon{width:34px;height:34px;flex-shrink:0;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);border-radius:9px;display:flex;align-items:center;justify-content:center;color:#FAF9F5;box-shadow:0 3px 8px rgba(0,0,0,.15);}
        .cd-head-icon i{width:17px;height:17px;}
        .cd-eyebrow{font-family:'Inter',sans-serif;font-size:.54rem;font-weight:700;color:rgba(250,249,245,.6);text-transform:uppercase;letter-spacing:.9px;}
        .cd-heading{font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:900;color:#FAF9F5;letter-spacing:.4px;text-transform:uppercase;margin:0;}
        .cd-count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:24px;height:20px;padding:0 8px;background:rgba(255,255,255,.16);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;border-radius:999px;}
        .cd-head-right{display:flex;align-items:center;gap:12px;position:relative;z-index:1;flex-shrink:0;}
        .cd-headline{text-align:right;}
        .cd-headline-amt{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.15rem;font-weight:900;color:#FAF9F5;letter-spacing:-.5px;line-height:1;}
        .cd-headline-lbl{font-family:'Inter',sans-serif;font-size:.56rem;font-weight:600;color:rgba(250,249,245,.58);text-transform:uppercase;letter-spacing:.6px;margin-top:2px;}
        .cd-viewall{display:inline-flex;align-items:center;gap:6px;padding:7px 13px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#FAF9F5;text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:8px;transition:all .2s;white-space:nowrap;}
        .cd-viewall:hover{background:rgba(255,255,255,.22);}
        .cd-viewall i{width:12px;height:12px;transition:transform .2s;}
        .cd-viewall:hover i{transform:translateX(3px);}

        .cd-list{display:flex;flex-direction:column;gap:0;background:#FAF9F5;}
        .cd-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:9px 16px;border-bottom:1px solid rgba(26,20,20,.07);background:#fff;transition:background .15s;}
        .cd-row:last-child{border-bottom:0;}
        .cd-row:hover{background:rgba(44,106,84,.04);}
        .cd-row-left{min-width:0;flex:1;}
        .cd-row-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:800;color:#1a1414;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:460px;}
        .cd-row-meta{display:flex;align-items:center;gap:8px;margin-top:4px;}
        .cd-type-badge{display:inline-flex;align-items:center;padding:1px 7px;border-radius:3px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;border:1px solid currentColor;white-space:nowrap;}
        .cd-type-monthly{color:#2c6a54;background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.28);}
        .cd-type-onetime{color:#c0654a;background:rgba(192,101,74,.08);border-color:rgba(192,101,74,.25);}
        .cd-period{font-family:'Inter',sans-serif;font-size:.65rem;font-weight:600;color:rgba(26,20,20,.44);}
        .cd-row-amt{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:900;color:#2c6a54;flex-shrink:0;white-space:nowrap;}

        .cd-settled{display:flex;align-items:center;gap:13px;padding:14px 16px;background:#fff;border-top:0;}
        .cd-settled-icon{width:36px;height:36px;flex-shrink:0;background:rgba(5,150,105,.1);color:#059669;border-radius:10px;display:flex;align-items:center;justify-content:center;}
        .cd-settled-icon i{width:19px;height:19px;}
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
