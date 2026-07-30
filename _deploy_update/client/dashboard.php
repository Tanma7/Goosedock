<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Stats ──────────────────────────────────────────────── */
$stmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ?");
$stmt->execute([$uid]); $totalPosted = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ? AND status = 'live' AND deadline >= CURDATE()");
$stmt->execute([$uid]); $activeTenders = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM bids b JOIN tenders t ON t.id = b.tender_id WHERE t.client_id = ?");
$stmt->execute([$uid]); $bidsReceived = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM accepted_deals WHERE client_id = ?");
$stmt->execute([$uid]); $dealsDone = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ? AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())");
$stmt->execute([$uid]); $monthUsed = (int)$stmt->fetchColumn();
$freeLeft    = max(0, CLIENT_FREE_TENDERS - $monthUsed);
$overageQty  = max(0, $monthUsed - CLIENT_FREE_TENDERS);
$overageFee  = $overageQty * CLIENT_OVERAGE_FEE;
$pct         = min(100, (int)(($monthUsed / CLIENT_FREE_TENDERS) * 100));

/* ── Client premium subscription dates ───────────────────── */
$premStartDate = $user['premium_start_date'] ?? null;
$premEndDate   = $user['premium_end_date']   ?? null;
$premDaysLeft  = null;
$premExpired   = false;
$premExpiring  = false;
if ($premEndDate) {
    $_endTs       = strtotime($premEndDate);
    $premDaysLeft = (int)ceil(($_endTs - time()) / 86400);
    $premExpired  = $_endTs < time();
    $premExpiring = !$premExpired && $premDaysLeft <= 7;
}
$clientCity = $user['city'] ?? null;

/* ── Recent tenders ─────────────────────────────────────── */
// public_id was added later; probe defensively so older DBs don't break the dashboard.
$_hasTenderPid = false;
try {
    $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tenders' AND column_name='public_id'");
    $st->execute(); $_hasTenderPid = (bool)$st->fetchColumn();
} catch (Throwable $e) {}
$_pidCol = $_hasTenderPid ? 'public_id' : "'' AS public_id";

$stmtT = $db->prepare(
    "SELECT id, $_pidCol, title, city, status, value_min, value_max, created_at, deadline,
            (SELECT COUNT(*) FROM bids WHERE tender_id = tenders.id) AS bid_count
     FROM tenders WHERE client_id = ? ORDER BY created_at DESC LIMIT 5"
);
$stmtT->execute([$uid]); $recentTenders = $stmtT->fetchAll();

/* ── Recent bids ─────────────────────────────────────────── */
$stmtB = $db->prepare(
    "SELECT b.id, b.quoted_price, b.status, b.created_at,
            t.title AS tender_title, t.id AS tender_id,
            CONCAT('Agency #', UPPER(SUBSTR(HEX(b.agency_id * 9834), 1, 4))) AS anon_label
     FROM bids b JOIN tenders t ON t.id = b.tender_id
     WHERE t.client_id = ? ORDER BY b.created_at DESC LIMIT 5"
);
$stmtB->execute([$uid]); $recentBids = $stmtB->fetchAll();

$flash = getFlash();

/* ── Bid deadline alert: live tenders closing within 3 days (or already expired) ── */
$stmtBDA = $db->prepare(
    "SELECT id, title, deadline, DATEDIFF(deadline, CURDATE()) AS days_left
     FROM tenders
     WHERE client_id = ? AND status = 'live' AND deadline <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
     ORDER BY deadline ASC"
);
$stmtBDA->execute([$uid]);
$bdaTenders = $stmtBDA->fetchAll(PDO::FETCH_ASSOC);

/* ── Rating Disclaimer: show once per PHP session (resets on logout) ── */
$showRdpPopup = !isset($_SESSION['gd_rdp_shown']);
if ($showRdpPopup) {
    $_SESSION['gd_rdp_shown'] = 1;
}

/* ── Admin notification popups ─────────────────────────── */
$adPopupNotifs = [];
try {
    $shownIds = $_SESSION['gd_adnotif_seen'] ?? [];
    $stmtAdn = $db->prepare(
        "SELECT n.id, n.title, n.message, n.msg_type, n.is_pinned, n.created_at
         FROM admin_notifications n
         JOIN admin_notification_recipients r ON r.notification_id = n.id
         WHERE r.client_id = ?
           AND r.is_dismissed = 0
           AND r.is_read = 0
           AND n.is_popup = 1
           AND n.status = 'sent'
           AND (n.scheduled_at IS NULL OR n.scheduled_at <= NOW())
         ORDER BY
           CASE n.msg_type WHEN 'alert' THEN 1 WHEN 'warning' THEN 2 WHEN 'success' THEN 3 WHEN 'information' THEN 4 ELSE 5 END,
           n.created_at DESC
         LIMIT 5"
    );
    $stmtAdn->execute([$uid]);
    $rawAdn = $stmtAdn->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rawAdn as $an) {
        $aid = (int)$an['id'];
        if ($an['is_pinned'] || !in_array($aid, $shownIds)) {
            $adPopupNotifs[] = $an;
            if (!$an['is_pinned'] && !in_array($aid, $shownIds)) {
                $shownIds[] = $aid;
            }
        }
    }
    $_SESSION['gd_adnotif_seen'] = $shownIds;
} catch (\Exception $e) { /* table may not exist yet */ }

/* ── Recent admin notifications for widget ─────────────── */
$recentAdminNotifs = [];
$adminNotifUnread  = 0;
try {
    $_wStmt = $db->prepare(
        "SELECT n.id, n.title, n.message, n.msg_type, n.created_at, r.is_read
         FROM admin_notifications n
         JOIN admin_notification_recipients r ON r.notification_id = n.id
         WHERE r.client_id = ? AND r.is_dismissed = 0
           AND n.status = 'sent'
           AND (n.scheduled_at IS NULL OR n.scheduled_at <= NOW())
         ORDER BY r.is_read ASC,
           CASE n.msg_type WHEN 'alert' THEN 1 WHEN 'warning' THEN 2 WHEN 'success' THEN 3 ELSE 4 END,
           n.created_at DESC
         LIMIT 5"
    );
    $_wStmt->execute([$uid]);
    $recentAdminNotifs = $_wStmt->fetchAll(PDO::FETCH_ASSOC);
    $adminNotifUnread  = count(array_filter($recentAdminNotifs, fn($n) => !$n['is_read']));
} catch (\Exception $e) {}

/* ── Badge colour map ───────────────────────────────────── */
$sc = [
    'pending'     => 'warning',
    'live'        => 'success',
    'closed'      => 'info',
    'accepted'    => 'primary',
    'rejected'    => 'danger',
    'shortlisted' => 'secondary',
];

$firstName = explode(' ', $user['name'])[0];
$activeNav = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Client Dashboard — GooseDock</title>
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
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/notification-modal.css">
</head>
<body class="has-vendor-rail">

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
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Client Workspace</div>
          <h1 class="gd-topbar-title">Dashboard <span class="gd-topbar-accent">/</span> <em>Welcome back, <?= e($firstName) ?></em></h1>
        </div>
      </div>
      <!-- Make the shared notification bell match the client's round green nav icons -->
      <style>
        .topbar-right .gd-tb-bell{
          width:40px !important;height:40px !important;
          background:#FFFEFA !important;
          border:1.5px solid rgba(44,106,84,.18) !important;
          border-radius:50% !important;
          color:#2c6a54 !important;
          box-shadow:none !important;
          transition:all .25s cubic-bezier(.34,1.56,.64,1) !important;
        }
        .topbar-right .gd-tb-bell:hover{
          background:#2c6a54 !important;border-color:#c0654a !important;color:#FFF7F1 !important;
        }
        .topbar-right .gd-tb-bell svg,.topbar-right .gd-tb-bell i{width:18px !important;height:18px !important;}
      </style>
      <div class="topbar-right">
        <!-- STATUS — same Instagram-style story icon as homepage navbar -->
        <button class="nav-status gd-story-btn" type="button" aria-label="Daily Updates" onclick="alert('Daily updates from GooseDock team — coming soon!')">
          <svg class="gd-story-svg" viewBox="0 0 28 28" aria-hidden="true">
            <defs>
              <linearGradient id="gdStoryRingClient" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0%"  stop-color="#ec4899"/>
                <stop offset="35%" stop-color="#f59e0b"/>
                <stop offset="70%" stop-color="#ec4899"/>
                <stop offset="100%" stop-color="#a855f7"/>
              </linearGradient>
            </defs>
            <circle cx="14" cy="14" r="11" fill="none" stroke="url(#gdStoryRingClient)" stroke-width="2.2" stroke-dasharray="3 2.4" stroke-linecap="round"/>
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

        <?php /* Topbar "Post Tender" CTA removed — duplicated by sidebar nav + Company Profile section CTA */ ?>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <!-- Page content -->
    <div class="page-content">
      <?php include __DIR__ . '/../includes/upgrade-ticker.php'; ?>

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-6);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php require __DIR__ . '/../includes/verified-badge.php'; ?>

      <!-- ── Client Profile Section ───────────────────────── -->
      <section class="dash-section">
        <div class="cp-card<?= $isPrem ? ' is-premium' : '' ?><?= ($isPrem && $premExpired) ? ' is-expired' : '' ?>">

          <!-- ① Identity -->
          <div class="cp-identity">
            <div class="cp-id-glow-t"></div>
            <div class="cp-id-glow-b"></div>
            <div class="cp-avatar">
              <span><?= strtoupper(substr($user['name'], 0, 1)) ?></span>
              <i class="cp-avatar-verified" data-lucide="badge-check"></i>
            </div>
            <div class="cp-info">
              <div class="cp-info-eyebrow"><i data-lucide="zap"></i> Client Profile</div>
              <div class="cp-name"><?= e($user['name']) ?></div>
              <?php if ($clientCity): ?>
              <div class="cp-loc"><i data-lucide="map-pin"></i> <?= e($clientCity) ?></div>
              <?php endif; ?>
              <div class="cp-info-badges">
                <?php if ($isPrem && !$premExpired): ?>
                <span class="cp-tier cp-tier-prem"><i data-lucide="crown"></i> Premium Client</span>
                <?php elseif ($isPrem && $premExpired): ?>
                <span class="cp-tier cp-tier-exp"><i data-lucide="clock"></i> Plan Expired</span>
                <?php else: ?>
                <span class="cp-tier">Standard Plan</span>
                <?php endif; ?>
                <span class="cp-verified-pill"><i data-lucide="shield-check"></i> Verified</span>
              </div>
              <?php if (!empty($user['created_at'])): ?>
              <div class="cp-since"><i data-lucide="calendar"></i> Since <?= date('d M Y', strtotime($user['created_at'])) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <!-- ② Stats -->
          <div class="cp-stats">

            <a href="<?= APP_URL ?>/client/my_tenders.php" class="cp-stat cp-stat-sage" title="View all tenders">
              <div class="cp-stat-icon">
                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <defs>
                    <linearGradient id="cpd3d-body" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0%"  stop-color="#4ea888"/>
                      <stop offset="60%" stop-color="#2c6a54"/>
                      <stop offset="100%" stop-color="#1d4a3a"/>
                    </linearGradient>
                    <linearGradient id="cpd3d-fold" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0%"  stop-color="#1d4a3a"/>
                      <stop offset="100%" stop-color="#13322a"/>
                    </linearGradient>
                  </defs>
                  <ellipse cx="12" cy="21.2" rx="6" ry=".7" fill="rgba(0,0,0,.22)"/>
                  <path d="M5.5 2.5 H14 L18.5 7 V20 a1.5 1.5 0 0 1-1.5 1.5 H5.5 a1.5 1.5 0 0 1-1.5-1.5 V4 a1.5 1.5 0 0 1 1.5-1.5 z" fill="url(#cpd3d-body)" stroke="#0d2820" stroke-width=".5" stroke-linejoin="round"/>
                  <path d="M14 2.5 V7 H18.5 Z" fill="url(#cpd3d-fold)" stroke="#0d2820" stroke-width=".5" stroke-linejoin="round"/>
                  <line x1="6.5" y1="12" x2="14.5" y2="12" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round"/>
                  <line x1="6.5" y1="15" x2="16" y2="15" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".85"/>
                  <line x1="6.5" y1="18" x2="13" y2="18" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".7"/>
                </svg>
              </div>
              <div class="cp-stat-num"><?= $totalPosted ?></div>
              <div class="cp-stat-lbl">My Tenders</div>
            </a>

            <a href="<?= APP_URL ?>/client/my_tenders.php?filter=live" class="cp-stat cp-stat-coral" title="Active tenders">
              <div class="cp-stat-icon">
                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <defs>
                    <linearGradient id="cpi3d-body" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0%"  stop-color="#e98864"/>
                      <stop offset="60%" stop-color="#c0654a"/>
                      <stop offset="100%" stop-color="#7d3a25"/>
                    </linearGradient>
                    <linearGradient id="cpi3d-lid" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0%"  stop-color="#ff9d7a"/>
                      <stop offset="100%" stop-color="#c0654a"/>
                    </linearGradient>
                  </defs>
                  <ellipse cx="12" cy="20.5" rx="8" ry=".7" fill="rgba(0,0,0,.22)"/>
                  <path d="M3 11 L6.4 5.4 H17.6 L21 11 V17 a2 2 0 0 1-2 2 H5 a2 2 0 0 1-2-2 Z" fill="url(#cpi3d-body)" stroke="#5a2a1a" stroke-width=".5" stroke-linejoin="round"/>
                  <path d="M8.4 11 L6.4 5.4 H17.6 L15.6 11 Z" fill="url(#cpi3d-lid)" stroke="#5a2a1a" stroke-width=".4" stroke-linejoin="round"/>
                  <rect x="9.3" y="7.8" width="5.4" height="3.6" rx=".4" fill="#FFD79E" stroke="#5a2a1a" stroke-width=".35"/>
                  <path d="M9.3 7.8 L12 9.6 L14.7 7.8" fill="none" stroke="#5a2a1a" stroke-width=".45" stroke-linecap="round"/>
                </svg>
              </div>
              <div class="cp-stat-num"><?= $activeTenders ?></div>
              <div class="cp-stat-lbl">Active Now</div>
            </a>

            <a href="<?= APP_URL ?>/client/my_tenders.php?filter=accepted" class="cp-stat cp-stat-green" title="Deals closed">
              <div class="cp-stat-icon">
                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <defs>
                    <linearGradient id="cph3d-body" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0%"  stop-color="#34c98e"/>
                      <stop offset="60%" stop-color="#059669"/>
                      <stop offset="100%" stop-color="#0a4b3b"/>
                    </linearGradient>
                    <linearGradient id="cph3d-ribbon" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0%"  stop-color="#ffd966"/>
                      <stop offset="60%" stop-color="#d97706"/>
                      <stop offset="100%" stop-color="#7a4408"/>
                    </linearGradient>
                  </defs>
                  <ellipse cx="12" cy="20.8" rx="6.6" ry=".7" fill="rgba(0,0,0,.24)"/>
                  <path d="M5.5 3.5 H15.5 L19 7 V18.8 a1.5 1.5 0 0 1-1.5 1.5 H5.5 a1.5 1.5 0 0 1-1.5-1.5 V5 a1.5 1.5 0 0 1 1.5-1.5 z" fill="url(#cph3d-body)" stroke="#0a3328" stroke-width=".5" stroke-linejoin="round"/>
                  <path d="M15.5 3.5 V7 H19 Z" fill="#0a4b3b" stroke="#0a3328" stroke-width=".5" stroke-linejoin="round"/>
                  <circle cx="14.5" cy="15.5" r="3.4" fill="url(#cph3d-ribbon)" stroke="#5a2e08" stroke-width=".5"/>
                  <path d="M13.2 14.3 L14.4 15.7 L16.2 13.6" fill="none" stroke="#fff" stroke-width=".7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
              </div>
              <div class="cp-stat-num"><?= $dealsDone ?></div>
              <div class="cp-stat-lbl">Deals Closed</div>
            </a>

          </div>

          <!-- ③ Subscription -->
          <div class="cp-sub<?= $premExpired ? ' cp-sub-expired' : ($premExpiring ? ' cp-sub-expiring' : '') ?>">
            <div class="cp-sub-hd">
              <?php if ($premExpired): ?><i data-lucide="x-circle"></i>
              <?php elseif ($premExpiring): ?><i data-lucide="alert-triangle"></i>
              <?php elseif ($isPrem): ?><i data-lucide="crown"></i>
              <?php else: ?><i data-lucide="user-check"></i><?php endif; ?>
              <span><?= $isPrem ? 'Premium Plan' : 'Subscription' ?></span>
            </div>
            <div class="cp-sub-body">
              <?php if (!$isPrem): ?>
                <div class="cp-sub-plan">Standard Plan</div>
                <div class="cp-sub-status cp-sub-s-active"><i data-lucide="check-circle-2"></i> Active</div>
                <a href="<?= APP_URL ?>/upgrade.php" class="cp-sub-upgrade"><i data-lucide="zap"></i> Go Premium</a>
              <?php elseif ($premExpired): ?>
                <div class="cp-sub-plan">Plan Expired</div>
                <div class="cp-sub-status cp-sub-s-expired"><i data-lucide="x-circle"></i> Expired</div>
                <?php if ($premEndDate): ?>
                <div class="cp-sub-date"><i data-lucide="calendar-x"></i> <?= date('d M Y', strtotime($premEndDate)) ?></div>
                <?php endif; ?>
                <a href="<?= APP_URL ?>/upgrade.php" class="cp-sub-upgrade cp-sub-upgrade-warn"><i data-lucide="refresh-cw"></i> Renew Now</a>
              <?php elseif ($premDaysLeft !== null): ?>
                <div class="cp-sub-days"><?= $premDaysLeft ?><span> day<?= $premDaysLeft === 1 ? '' : 's' ?></span></div>
                <?php if ($premExpiring): ?>
                <div class="cp-sub-status cp-sub-s-warn"><i data-lucide="alert-triangle"></i> Expiring Soon</div>
                <?php else: ?>
                <div class="cp-sub-status cp-sub-s-active"><i data-lucide="check-circle-2"></i> Active</div>
                <?php endif; ?>
                <?php if ($premStartDate): ?><div class="cp-sub-date"><i data-lucide="calendar-check"></i> <?= date('d M Y', strtotime($premStartDate)) ?></div><?php endif; ?>
                <?php if ($premEndDate): ?><div class="cp-sub-date"><i data-lucide="calendar-x"></i> <?= date('d M Y', strtotime($premEndDate)) ?></div><?php endif; ?>
              <?php else: ?>
                <div class="cp-sub-status cp-sub-s-active"><i data-lucide="infinity"></i> Active</div>
              <?php endif; ?>
            </div>
          </div>

          <!-- ④ CTA -->
          <div class="cp-actions">
            <a href="<?= APP_URL ?>/client/post_tender.php" class="cp-cta">
              <i data-lucide="file-plus"></i>
              <span>Post Tender</span>
              <i data-lucide="arrow-right" class="cp-cta-arrow"></i>
            </a>
            <a href="<?= APP_URL ?>/client/my_tenders.php" class="cp-cta-ghost">
              <i data-lucide="list"></i>
              <span>My Tenders</span>
            </a>
            <?php if (!$isPrem || $premExpired): ?>
            <a href="<?= APP_URL ?>/upgrade.php" class="cp-cta-ghost cp-cta-prem">
              <i data-lucide="crown"></i>
              <span>Go Premium</span>
            </a>
            <?php endif; ?>
          </div>

        </div>

        <style>
        /* ══ Client Profile Card v4 — 4-Zone Command Layout ══ */
        .cp-card{display:flex;align-items:stretch;background:#fff;border:1px solid rgba(26,20,20,.09);border-left:0;border-radius:0;box-shadow:0 4px 20px rgba(44,106,84,.08),0 1px 4px rgba(0,0,0,.04);overflow:hidden;position:relative;transition:box-shadow .3s}
        .cp-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,#2c6a54 0%,#c0654a 48%,#d4a017 100%);z-index:3}
        .cp-card:hover{box-shadow:0 8px 30px rgba(44,106,84,.11),0 2px 6px rgba(0,0,0,.05)}
        .cp-card.is-premium::before{background:linear-gradient(180deg,#d4a017 0%,#c0654a 48%,#2c6a54 100%)}
        .cp-card.is-expired::before{background:linear-gradient(180deg,#dc2626 0%,#d97706 48%,#c0654a 100%)}
        .cp-card.is-premium{background:linear-gradient(160deg,#fffaef 0%,#fff 55%,#fffaef 100%)}

        .cp-identity{display:flex;align-items:center;gap:13px;padding:16px 20px 16px 26px;background:linear-gradient(145deg,#0d120d 0%,#132016 45%,#0a1108 100%);border-right:1px solid rgba(255,255,255,.06);min-width:215px;max-width:265px;flex-shrink:0;position:relative;overflow:hidden;z-index:1}
        .cp-id-glow-t{position:absolute;top:-50px;right:-20px;width:150px;height:150px;background:radial-gradient(circle,rgba(44,106,84,.22) 0%,transparent 65%);pointer-events:none}
        .cp-id-glow-b{position:absolute;bottom:-40px;left:10px;width:120px;height:120px;background:radial-gradient(circle,rgba(212,160,23,.16) 0%,transparent 65%);pointer-events:none}
        .cp-avatar{position:relative;flex-shrink:0;width:50px;height:50px;border-radius:8px;background:linear-gradient(135deg,#2c6a54 0%,#c0654a 55%,#1f5742 100%);display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:1.4rem;color:#fff;letter-spacing:-1px;box-shadow:0 0 0 2px rgba(44,106,84,.28),0 6px 18px rgba(44,106,84,.4),inset 0 1.5px 0 rgba(255,255,255,.22);border-bottom:3px solid #13322a;transition:transform .25s cubic-bezier(.4,0,.2,1);z-index:1}
        .cp-avatar:hover{transform:scale(1.06) rotate(-1deg)}
        .is-premium .cp-avatar{box-shadow:0 0 0 2px rgba(212,160,23,.35),0 6px 18px rgba(192,101,74,.4),inset 0 1.5px 0 rgba(255,255,255,.22)}
        .cp-avatar-verified{position:absolute;bottom:-5px;right:-5px;width:20px;height:20px;padding:3.5px;background:linear-gradient(135deg,#2c6a54,#c0654a);color:#fff;border:2px solid #0d120d;border-radius:50%;box-shadow:0 2px 8px rgba(44,106,84,.5)}
        .cp-info{display:flex;flex-direction:column;gap:2px;min-width:0;position:relative;z-index:1}
        .cp-info-eyebrow{display:inline-flex;align-items:center;gap:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:800;color:#4ea888;letter-spacing:1.4px;text-transform:uppercase;line-height:1;margin-bottom:1px}
        .cp-info-eyebrow i{width:9px;height:9px}
        .cp-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:900;color:#FAF9F5;letter-spacing:-.3px;line-height:1.2;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:170px}
        .cp-loc{display:inline-flex;align-items:center;gap:3px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:500;color:rgba(250,249,245,.38);margin-top:1px}
        .cp-loc i{width:9px;height:9px;color:#c0654a}
        .cp-info-badges{display:flex;flex-wrap:wrap;gap:4px;margin-top:5px}
        .cp-tier{display:inline-flex;align-items:center;gap:3px;padding:2.5px 8px;background:rgba(26,20,20,.25);border:1px solid rgba(255,255,255,.1);border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;color:rgba(250,249,245,.55);letter-spacing:.7px;text-transform:uppercase;white-space:nowrap}
        .cp-tier i{width:8px;height:8px}
        .cp-tier-prem{background:linear-gradient(90deg,rgba(212,160,23,.25),rgba(192,101,74,.22));border-color:rgba(212,160,23,.42);color:#FFD79E}
        .cp-tier-exp{background:rgba(220,38,38,.2);border-color:rgba(220,38,38,.35);color:#fca5a5}
        .cp-verified-pill{display:inline-flex;align-items:center;gap:3px;padding:2.5px 8px;background:rgba(44,106,84,.28);border:1px solid rgba(44,106,84,.4);border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;color:rgba(160,220,190,.9);letter-spacing:.7px;text-transform:uppercase;white-space:nowrap}
        .cp-verified-pill i{width:8px;height:8px}
        .cp-since{display:inline-flex;align-items:center;gap:5px;margin-top:6px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.59rem;font-weight:600;color:rgba(250,249,245,.35);letter-spacing:.3px}
        .cp-since i{width:10px;height:10px}

        /* ── ② Stats ── */
        .cp-stats{display:flex;align-items:stretch;flex:1;border-right:1px solid rgba(26,20,20,.08);position:relative;z-index:1}
        .cp-stat{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;padding:14px 10px;flex:1;border-right:1px solid rgba(26,20,20,.07);text-decoration:none;color:inherit;transition:background .15s;position:relative;overflow:hidden;cursor:pointer}
        .cp-stat:last-child{border-right:0}
        .cp-stat::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;transition:height .22s,opacity .22s}
        .cp-stat:hover::before{height:100%;opacity:.05}
        .cp-stat-sage::before{background:#2c6a54}
        .cp-stat-coral::before{background:#c0654a}
        .cp-stat-green::before{background:#059669}
        .cp-stat:hover .cp-stat-num{color:#1f5742}
        .cp-stat-icon{width:22px;height:22px;flex-shrink:0;display:flex;align-items:center;justify-content:center}
        .cp-stat-icon svg{width:22px;height:22px;display:block;filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.2))}
        .cp-stat-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.55rem;font-weight:900;color:#2c6a54;line-height:1;letter-spacing:-.5px;transition:color .15s}
        .cp-stat-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:800;color:rgba(26,20,20,.42);text-transform:uppercase;letter-spacing:.8px;white-space:nowrap;text-align:center}

        /* ── ③ Subscription ── */
        .cp-sub{display:flex;flex-direction:column;border-right:1px solid rgba(26,20,20,.08);min-width:155px;max-width:185px;flex-shrink:0;position:relative;z-index:1;overflow:hidden}
        .cp-sub-hd{display:flex;align-items:center;gap:7px;padding:10px 14px 9px;background:rgba(44,106,84,.04);border-bottom:1px solid rgba(44,106,84,.1);font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;color:rgba(26,20,20,.48);letter-spacing:.9px;text-transform:uppercase}
        .cp-sub-hd i{width:12px;height:12px;flex-shrink:0}
        .cp-sub.cp-sub-expired .cp-sub-hd{background:rgba(220,38,38,.04);border-bottom-color:rgba(220,38,38,.15);color:#dc2626}
        .cp-sub.cp-sub-expiring .cp-sub-hd{background:rgba(217,119,6,.04);border-bottom-color:rgba(217,119,6,.18);color:#d97706}
        .cp-sub-body{display:flex;flex-direction:column;gap:4px;padding:10px 14px;flex:1}
        .cp-sub-plan{font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;color:#1a1414;line-height:1.2}
        .cp-sub-days{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.35rem;font-weight:900;color:#c0654a;line-height:1;letter-spacing:-.5px}
        .cp-sub-days span{font-size:.55rem;font-weight:700;color:rgba(26,20,20,.5);letter-spacing:.1px;margin-left:1px}
        .cp-sub-status{display:inline-flex;align-items:center;gap:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase}
        .cp-sub-status i{width:10px;height:10px}
        .cp-sub-s-active{color:#059669}.cp-sub-s-warn{color:#d97706}.cp-sub-s-expired{color:#dc2626}
        .cp-sub-date{display:inline-flex;align-items:center;gap:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:600;color:rgba(26,20,20,.38)}
        .cp-sub-date i{width:9px;height:9px;opacity:.6}
        .cp-sub-upgrade{display:inline-flex;align-items:center;gap:5px;margin-top:4px;padding:5px 10px;background:linear-gradient(135deg,#2c6a54,#1f5742);color:#FAF9F5 !important;text-decoration:none !important;border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;border-bottom:2px solid #c0654a;transition:transform .15s}
        .cp-sub-upgrade:hover{transform:translateY(-1px)}
        .cp-sub-upgrade i{width:10px;height:10px}
        .cp-sub-upgrade-warn{background:linear-gradient(135deg,#c0654a,#8a3d27);border-bottom-color:#2c6a54}

        /* ── ④ CTA ── */
        .cp-actions{display:flex;flex-direction:column;align-items:stretch;justify-content:center;gap:6px;padding:14px 16px;flex-shrink:0;position:relative;z-index:1;min-width:152px}
        .cp-cta{display:inline-flex;align-items:center;gap:8px;padding:9px 14px;background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%);color:#FAF9F5 !important;text-decoration:none !important;border-radius:0;border:1px solid #8a3d27;border-bottom:3px solid #2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;box-shadow:0 3px 10px rgba(192,101,74,.3);transition:transform .15s,box-shadow .15s;white-space:nowrap}
        .cp-cta:hover{transform:translateY(-1px);box-shadow:0 5px 16px rgba(192,101,74,.42)}
        .cp-cta i[data-lucide]{width:12px;height:12px;flex-shrink:0}
        .cp-cta-arrow{opacity:.7;margin-left:auto;transition:transform .15s}
        .cp-cta:hover .cp-cta-arrow{transform:translateX(2px)}
        .cp-cta-ghost{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;background:transparent;color:rgba(26,20,20,.6) !important;text-decoration:none !important;border-radius:0;border:1px solid rgba(26,20,20,.12);font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;transition:all .15s;white-space:nowrap}
        .cp-cta-ghost:hover{background:rgba(26,20,20,.04);color:#1a1414 !important;border-color:rgba(26,20,20,.22)}
        .cp-cta-ghost i[data-lucide]{width:12px;height:12px;flex-shrink:0}
        .cp-cta-prem{border-color:rgba(212,160,23,.3);color:rgba(139,90,6,.8) !important}
        .cp-cta-prem:hover{background:rgba(212,160,23,.06);border-color:rgba(212,160,23,.45);color:#7a5200 !important}

        /* ── Responsive ── */
        @media(max-width:1080px){.cp-identity{min-width:190px}.cp-sub{min-width:140px}.cp-stat{padding:12px 7px}}
        @media(max-width:820px){.cp-card{flex-wrap:wrap}.cp-identity{min-width:0;flex:1;max-width:none;border-right:0;border-bottom:1px solid rgba(255,255,255,.07)}.cp-stats{order:4;width:100%;border-right:0;border-top:1px solid rgba(26,20,20,.07)}.cp-sub{min-width:0;flex:1;max-width:none;border-right:0;border-bottom:1px solid rgba(26,20,20,.08)}.cp-actions{border-bottom:1px solid rgba(26,20,20,.08);flex-direction:row;min-width:0;width:auto}.cp-cta,.cp-cta-ghost{justify-content:center}}
        @media(max-width:560px){.cp-card{flex-direction:column;flex-wrap:nowrap}.cp-identity,.cp-sub,.cp-actions{width:100%;max-width:none;border-right:0;order:unset}.cp-actions{flex-direction:column}.cp-cta,.cp-cta-ghost{justify-content:flex-start}.cp-stats{order:unset;width:100%}}
        @media(max-width:420px){.cp-stat-icon{display:none}.cp-stat{padding:12px 6px}.cp-stat-num{font-size:1.3rem}}
        </style>
      </section>


      <!-- ── My Tenders — compact, essentials-only ─────────────── -->
      <section class="dash-section">
        <div class="mt-head">
          <h2 class="mt-title">My Tenders</h2>
          <a class="mt-viewall" href="<?= APP_URL ?>/client/my_tenders.php">View all <i data-lucide="arrow-right"></i></a>
        </div>

        <?php if (empty($recentTenders)): ?>
          <div class="mt-empty">
            <i data-lucide="file-plus"></i>
            <div>
              <h3>No tenders yet</h3>
              <p>Post your first security requirement to start receiving bids from verified PSARA agencies.</p>
            </div>
            <a href="<?= APP_URL ?>/client/post_tender.php" class="mt-empty-cta">
              <i data-lucide="plus"></i> Post Your First Tender
            </a>
          </div>
        <?php else: ?>
          <div class="mt-list">
            <?php foreach ($recentTenders as $i => $t):
              $statusMap = [
                'pending'  => ['Under Review',  '#a68a4a', 'rgba(166,138,74,.10)'],
                'live'     => ['Live · Open',   '#2c6a54', 'rgba(44,106,84,.10)'],
                'accepted' => ['Deal Closed',   '#059669', 'rgba(5,150,105,.10)'],
                'closed'   => ['Closed',        '#6b6b6b', 'rgba(0,0,0,.06)'],
                'rejected' => ['Rejected',      '#dc2626', 'rgba(220,38,38,.08)'],
              ];
              $stat = $statusMap[$t['status']] ?? ['Unknown','#6b6b6b','rgba(0,0,0,.06)'];
              $daysLeft   = daysUntilDeadline($t['deadline']);
              $tenderPid  = !empty($t['public_id']) ? (string)$t['public_id'] : ('TND-' . str_pad((string)(int)$t['id'], 4, '0', STR_PAD_LEFT));
              $seqNum     = $i + 1;
            ?>
              <a class="mt-row" href="<?= APP_URL ?>/client/view_bids.php?tender_id=<?= (int)$t['id'] ?>">
                <span class="mt-seq"><?= $seqNum ?></span>
                <div class="mt-row-main">
                  <div class="mt-row-title"><?= e($t['title']) ?></div>
                  <div class="mt-row-sub">
                    <span class="mt-row-loc">
                      <!-- 3D map pin with coral gradient + base shadow -->
                      <svg class="mt-ico3d" viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <defs>
                          <linearGradient id="pin3d-grad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%"  stop-color="#e98864"/>
                            <stop offset="60%" stop-color="#c0654a"/>
                            <stop offset="100%" stop-color="#7d3a25"/>
                          </linearGradient>
                          <radialGradient id="pin3d-shine" cx="0.35" cy="0.3" r="0.5">
                            <stop offset="0%"  stop-color="#ffffff" stop-opacity=".55"/>
                            <stop offset="100%" stop-color="#ffffff" stop-opacity="0"/>
                          </radialGradient>
                        </defs>
                        <!-- ground shadow -->
                        <ellipse cx="8" cy="14.4" rx="2.4" ry=".55" fill="rgba(0,0,0,.28)"/>
                        <!-- pin body -->
                        <path d="M8 1.5c2.6 0 4.6 2 4.6 4.6 0 3-3.4 6.6-4.6 7.9-1.2-1.3-4.6-4.9-4.6-7.9 0-2.6 2-4.6 4.6-4.6z"
                              fill="url(#pin3d-grad)" stroke="#5a2a1a" stroke-width=".4" stroke-linejoin="round"/>
                        <!-- gloss highlight -->
                        <path d="M8 1.5c2.6 0 4.6 2 4.6 4.6 0 3-3.4 6.6-4.6 7.9-1.2-1.3-4.6-4.9-4.6-7.9 0-2.6 2-4.6 4.6-4.6z"
                              fill="url(#pin3d-shine)"/>
                        <!-- inner ring -->
                        <circle cx="8" cy="6.1" r="1.7" fill="#fff7ed" stroke="#7d3a25" stroke-width=".35"/>
                        <circle cx="7.6" cy="5.7" r=".55" fill="#ffffff" opacity=".85"/>
                      </svg>
                      <?= e($t['city'] ?: '—') ?>
                    </span>
                    <span class="mt-row-divider">•</span>
                    <span class="mt-row-bids">
                      <!-- 3D inbox tray with sage gradient + base shadow -->
                      <svg class="mt-ico3d" viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <defs>
                          <linearGradient id="inb3d-grad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%"  stop-color="#3a8e72"/>
                            <stop offset="60%" stop-color="#2c6a54"/>
                            <stop offset="100%" stop-color="#1d4a3a"/>
                          </linearGradient>
                          <linearGradient id="inb3d-lid" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%"  stop-color="#4ea888"/>
                            <stop offset="100%" stop-color="#2c6a54"/>
                          </linearGradient>
                          <linearGradient id="inb3d-gloss" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%"  stop-color="#ffffff" stop-opacity=".5"/>
                            <stop offset="100%" stop-color="#ffffff" stop-opacity="0"/>
                          </linearGradient>
                        </defs>
                        <!-- ground shadow -->
                        <ellipse cx="8" cy="13.6" rx="5.6" ry=".5" fill="rgba(0,0,0,.22)"/>
                        <!-- tray body (bottom) -->
                        <path d="M2 7 L4.2 3.6 H11.8 L14 7 V11.2 a1.4 1.4 0 0 1-1.4 1.4 H3.4 a1.4 1.4 0 0 1-1.4-1.4 Z"
                              fill="url(#inb3d-grad)" stroke="#13322a" stroke-width=".4" stroke-linejoin="round"/>
                        <!-- inner inbox cavity -->
                        <path d="M5.6 7 L4.2 3.6 H11.8 L10.4 7 Z"
                              fill="url(#inb3d-lid)" stroke="#13322a" stroke-width=".3" stroke-linejoin="round"/>
                        <!-- envelope inside -->
                        <rect x="6.2" y="5.2" width="3.6" height="2.4" rx=".3" fill="#FFD79E" stroke="#7d3a25" stroke-width=".25"/>
                        <path d="M6.2 5.2 L8 6.4 L9.8 5.2" fill="none" stroke="#7d3a25" stroke-width=".3" stroke-linecap="round"/>
                        <!-- top gloss -->
                        <path d="M2 7 L4.2 3.6 H11.8 L14 7 Z" fill="url(#inb3d-gloss)" opacity=".7"/>
                      </svg>
                      <?= (int)$t['bid_count'] ?> bid<?= (int)$t['bid_count'] !== 1 ? 's' : '' ?>
                    </span>
                  </div>
                </div>
                <div class="mt-row-pid-col">
                  <span class="mt-pid-lbl">Tender ID</span>
                  <span class="mt-pid-val"><?= e(strtoupper($tenderPid)) ?></span>
                </div>
                <div class="mt-row-dates">
                  <div class="mt-date-cell">
                    <span class="mt-date-lbl">Posted</span>
                    <span class="mt-date-val"><?= date('d M', strtotime($t['created_at'])) ?></span>
                  </div>
                  <div class="mt-date-sep"></div>
                  <div class="mt-date-cell">
                    <span class="mt-date-lbl">Deadline</span>
                    <span class="mt-date-val<?= ($t['status'] === 'live' && $daysLeft >= 0 && $daysLeft <= 3) ? ' urgent' : '' ?>"><?= date('d M', strtotime($t['deadline'])) ?></span>
                    <?php if ($t['status'] === 'live' && $daysLeft >= 0): ?>
                      <span class="mt-date-days<?= $daysLeft <= 3 ? ' urgent' : '' ?>"><?= $daysLeft ?>d left</span>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="mt-row-right">
                  <span class="mt-status" style="color:<?= $stat[1] ?>;background:<?= $stat[2] ?>"><?= $stat[0] ?></span>
                  <i data-lucide="chevron-right" class="mt-arrow"></i>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <style>
          /* ── Compact editorial table — sharp corners, dense rows ── */
          .mt-head{
            display:flex;align-items:center;justify-content:space-between;gap:12px;
            padding:10px 14px;
            background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
            border-bottom:2px solid #c0654a;
          }
          .mt-title{
            display:inline-flex;align-items:center;gap:9px;
            font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:800;
            color:#FAF9F5;margin:0;
            letter-spacing:1.4px;text-transform:uppercase;
          }
          .mt-title::before{
            content:'';width:7px;height:7px;background:#c0654a;border-radius:50%;
            box-shadow:0 0 0 3px rgba(192,101,74,.28);
          }
          .mt-viewall{
            display:inline-flex;align-items:center;gap:5px;
            padding:0;
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.66rem;font-weight:800;
            color:#FAF9F5;text-decoration:none;
            letter-spacing:1.2px;text-transform:uppercase;
            border:0;background:transparent;
            transition:color .18s;
          }
          .mt-viewall i{width:12px;height:12px;transition:transform .18s}
          .mt-viewall:hover{color:#FFD79E}
          .mt-viewall:hover i{transform:translateX(3px)}

          /* Table-like list */
          .mt-list{
            display:flex;flex-direction:column;gap:0;
            border:1px solid rgba(26,20,20,.1);border-top:0;
            background:#fff;
          }
          /* 5-column row: [seq] [main] [tender-id] [dates] [status+arrow]
             Editorial table feel — compact, scannable, no clutter */
          .mt-row{
            display:grid;
            grid-template-columns:auto 1fr auto auto auto;
            align-items:center;gap:20px;
            padding:14px 18px;
            background:#fff;
            border-bottom:1px solid rgba(26,20,20,.07);
            border-left:3px solid #2c6a54;
            text-decoration:none;color:inherit;
            position:relative;
            transition:background .15s, border-left-color .15s;
          }
          .mt-row:last-child{border-bottom:0}
          .mt-row:nth-child(even){background:rgba(250,247,240,.55)}
          .mt-row:hover{background:rgba(192,101,74,.05);border-left-color:#c0654a}
          .mt-row:hover .mt-arrow{color:#c0654a;transform:translateX(2px)}

          /* ── 1. Sequence number — circular badge ── */
          .mt-seq{
            display:inline-flex;align-items:center;justify-content:center;
            width:32px;height:32px;padding:0;
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.92rem;font-weight:900;
            color:#c0654a;
            background:rgba(192,101,74,.08);
            border:1.5px solid rgba(192,101,74,.28);
            border-radius:50%;
            letter-spacing:-.3px;
            flex-shrink:0;
            transition:all .2s;
          }
          .mt-row:hover .mt-seq{
            background:#c0654a;color:#FAF9F5;border-color:#c0654a;
            box-shadow:0 3px 8px rgba(192,101,74,.32);
          }

          /* ── 2. Main info — title + location/bids subtitle ── */
          .mt-row-main{min-width:0;display:flex;flex-direction:column;gap:5px}
          .mt-row-title{
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.95rem;font-weight:800;color:#1a1414;
            line-height:1.25;letter-spacing:-.2px;
            overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
          }
          .mt-row-sub{
            display:flex;align-items:center;gap:8px;flex-wrap:wrap;
            font-size:.72rem;color:rgba(26,20,20,.6);font-weight:600;
          }
          .mt-row-sub > span{display:inline-flex;align-items:center;gap:6px;white-space:nowrap}
          .mt-row-sub i{width:11px;height:11px}
          .mt-row-loc i{color:#c0654a}
          .mt-row-bids i{color:#2c6a54}
          .mt-row-divider{color:rgba(26,20,20,.22);font-size:.7rem;padding:0 1px}
          /* 3D icon — small, soft drop shadow, sits cleanly inline with text */
          .mt-ico3d{
            width:13px;height:13px;flex-shrink:0;display:inline-block;
            filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.18));
            transform:translateY(-.5px);
          }

          /* ── 3. Tender ID column (center) ── */
          .mt-row-pid-col{
            display:flex;flex-direction:column;align-items:center;gap:3px;
            padding:0 14px;
            border-left:1px solid rgba(26,20,20,.07);
            border-right:1px solid rgba(26,20,20,.07);
            min-width:160px;
          }
          .mt-pid-lbl{
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.56rem;font-weight:800;
            letter-spacing:1px;text-transform:uppercase;
            color:rgba(26,20,20,.45);
          }
          .mt-pid-val{
            font-family:'Inter',monospace;
            font-size:.82rem;font-weight:800;
            color:#2c6a54;letter-spacing:.6px;
            line-height:1;
          }

          /* ── 4. Dates column — side-by-side mini cells ── */
          .mt-row-dates{
            display:flex;align-items:stretch;gap:0;
            font-family:'Inter',sans-serif;
          }
          .mt-date-cell{
            display:flex;flex-direction:column;align-items:flex-start;gap:4px;
            padding:0 14px;
            min-width:78px;
          }
          .mt-date-cell:first-child{padding-left:0}
          .mt-date-sep{
            width:1px;background:rgba(26,20,20,.08);
            align-self:stretch;
          }
          .mt-date-lbl{
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.55rem;font-weight:800;
            letter-spacing:1px;text-transform:uppercase;
            color:rgba(26,20,20,.45);
          }
          .mt-date-val{
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.86rem;font-weight:800;color:#1a1414;
            line-height:1;letter-spacing:-.2px;
          }
          .mt-date-val.urgent{color:#dc2626}
          .mt-date-days{
            font-size:.58rem;font-weight:800;
            color:#d97706;
            padding:2px 6px;
            background:rgba(217,119,6,.10);
            letter-spacing:.3px;text-transform:uppercase;
            margin-top:2px;
          }
          .mt-date-days.urgent{color:#FAF9F5;background:#dc2626}

          /* ── 4. Status + arrow column ── */
          .mt-row-right{display:flex;align-items:center;gap:10px;flex-shrink:0}
          .mt-status{
            display:inline-flex;align-items:center;gap:5px;
            padding:4px 10px;
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.62rem;font-weight:800;
            letter-spacing:.7px;text-transform:uppercase;
            border-radius:0;
            white-space:nowrap;
            border:1px solid currentColor;
          }
          .mt-status::before{
            content:'';width:5px;height:5px;
            background:currentColor;
            flex-shrink:0;
          }
          .mt-arrow{
            color:rgba(26,20,20,.35);
            transition:all .18s;
          }
          .mt-arrow svg{width:15px;height:15px;display:block}

          /* Mobile — collapse to stacked layout */
          @media(max-width:900px){
            .mt-row{
              grid-template-columns:auto 1fr;
              grid-template-areas:
                "seq  main"
                ".    pid"
                ".    dates"
                ".    right";
              gap:8px 14px;
              padding:14px 16px;
            }
            .mt-seq{grid-area:seq;align-self:start}
            .mt-row-main{grid-area:main}
            .mt-row-pid-col{
              grid-area:pid;
              flex-direction:row;align-items:center;gap:8px;
              padding:0;border:0;min-width:0;
            }
            .mt-row-dates{grid-area:dates}
            .mt-row-right{grid-area:right;justify-self:start}
          }

          /* Empty state */
          .mt-empty{
            display:flex;align-items:center;gap:18px;flex-wrap:wrap;
            padding:24px 26px;
            background:linear-gradient(135deg,#FFFEFA 0%,rgba(192,101,74,.04) 100%);
            border:1px dashed rgba(192,101,74,.3);
            border-radius:12px;
          }
          .mt-empty > i[data-lucide]{width:36px;height:36px;color:#c0654a;flex-shrink:0;padding:10px;background:rgba(192,101,74,.1);border-radius:10px;box-sizing:content-box}
          .mt-empty > div{flex:1;min-width:200px}
          .mt-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;color:#1a1414;margin:0 0 4px}
          .mt-empty p{margin:0;font-size:.84rem;color:rgba(26,20,20,.65);line-height:1.5}
          .mt-empty-cta{
            display:inline-flex;align-items:center;gap:7px;
            padding:11px 18px;
            background:linear-gradient(180deg,#2c6a54,#1f5742);
            color:#FAF9F5;
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.72rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
            text-decoration:none;border-radius:10px;
            box-shadow:0 4px 12px rgba(44,106,84,.28),inset 0 1px 0 rgba(255,255,255,.15);
            transition:transform .18s,box-shadow .18s;
          }
          .mt-empty-cta:hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(44,106,84,.35)}
          .mt-empty-cta i{width:14px;height:14px}

          @media(max-width:640px){
            .mt-row{padding:12px 14px;gap:10px}
            .mt-row-title{font-size:.86rem}
            .mt-row-meta{gap:10px;font-size:.68rem}
            .mt-status{padding:3px 9px;font-size:.56rem}
          }
        </style>
      </section>

      <!-- ── Admin Notifications Widget ───────────────────────── -->
      <?php if (!empty($recentAdminNotifs)): ?>
      <section style="padding:0 24px 24px;">
        <div style="background:#fff;border:1px solid rgba(0,0,0,.08);overflow:hidden;">
          <!-- Widget header -->
          <div style="display:flex;align-items:center;justify-content:space-between;padding:13px 18px;border-bottom:1px solid rgba(0,0,0,.06);background:linear-gradient(180deg,#FAF9F5,#fff);">
            <div style="display:flex;align-items:center;gap:10px;">
              <div style="width:32px;height:32px;background:linear-gradient(135deg,#2c6a54,#1f5742);border-radius:8px;display:flex;align-items:center;justify-content:center;">
                <i data-lucide="bell" style="width:14px;height:14px;color:#FFD79E;"></i>
              </div>
              <div>
                <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:900;color:#1a1414;">Admin Notifications</div>
                <?php if ($adminNotifUnread > 0): ?>
                <div style="font-size:.68rem;color:#c0654a;font-weight:700;margin-top:1px;"><?= $adminNotifUnread ?> unread message<?= $adminNotifUnread !== 1 ? 's' : '' ?></div>
                <?php else: ?>
                <div style="font-size:.68rem;color:rgba(26,20,20,.45);font-weight:500;margin-top:1px;">All caught up</div>
                <?php endif; ?>
              </div>
            </div>
            <a href="<?= APP_URL ?>/notifications.php#admin" style="display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.2);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;text-decoration:none;transition:all .14s;border-radius:6px;">
              <i data-lucide="external-link" style="width:11px;height:11px;"></i> View All
            </a>
          </div>
          <!-- Notification items -->
          <?php
          $_adCfg = [
            'success'     => ['icon'=>'check-circle-2','color'=>'#10B981','bg'=>'rgba(16,185,129,.1)','label'=>'Success'],
            'information' => ['icon'=>'info',           'color'=>'#3B82F6','bg'=>'rgba(59,130,246,.1)','label'=>'Info'],
            'normal'      => ['icon'=>'info',           'color'=>'#3B82F6','bg'=>'rgba(59,130,246,.1)','label'=>'Notice'],
            'warning'     => ['icon'=>'alert-triangle', 'color'=>'#D97706','bg'=>'rgba(217,119,6,.1)', 'label'=>'Warning'],
            'alert'       => ['icon'=>'alert-circle',   'color'=>'#DC2626','bg'=>'rgba(220,38,38,.1)', 'label'=>'Error'],
          ];
          foreach ($recentAdminNotifs as $wn):
            $wcfg   = $_adCfg[$wn['msg_type']] ?? $_adCfg['information'];
            $isUnrd = !$wn['is_read'];
          ?>
          <div style="display:flex;align-items:flex-start;gap:12px;padding:12px 18px;border-bottom:1px solid rgba(0,0,0,.05);<?= $isUnrd ? 'background:rgba(192,101,74,.025);' : '' ?>transition:background .15s;">
            <div style="width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:<?= $wcfg['bg'] ?>;color:<?= $wcfg['color'] ?>;">
              <i data-lucide="<?= $wcfg['icon'] ?>" style="width:14px;height:14px;"></i>
            </div>
            <div style="flex:1;min-width:0;">
              <div style="display:flex;align-items:center;gap:6px;margin-bottom:2px;">
                <?php if ($isUnrd): ?>
                  <span style="width:6px;height:6px;border-radius:50%;background:#c0654a;flex-shrink:0;display:inline-block;"></span>
                <?php endif; ?>
                <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#1a1414;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;"><?= e($wn['title']) ?></div>
              </div>
              <div style="font-family:'Inter',sans-serif;font-size:.76rem;color:rgba(26,20,20,.6);line-height:1.4;display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden;"><?= e($wn['message']) ?></div>
              <div style="display:flex;align-items:center;gap:8px;margin-top:4px;">
                <span style="display:inline-flex;align-items:center;gap:3px;padding:2px 7px;border-radius:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:.6px;text-transform:uppercase;background:<?= $wcfg['bg'] ?>;color:<?= $wcfg['color'] ?>;border:1px solid <?= $wcfg['color'] ?>33;"><?= $wcfg['label'] ?></span>
                <span style="font-size:.68rem;color:rgba(26,20,20,.38);font-style:italic;"><?= date('d M, g:i A', strtotime($wn['created_at'])) ?></span>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <!-- ── Security ─────────────────────────────────────────── -->
      <section style="padding:0 24px 32px;">
        <div style="background:#FFFEFA;border:1px solid rgba(44,106,84,.1);padding:22px 26px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
          <div style="display:flex;align-items:center;gap:14px;">
            <div style="width:36px;height:36px;background:rgba(44,106,84,.08);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
              <i data-lucide="shield-check" style="width:16px;height:16px;color:#2c6a54;"></i>
            </div>
            <div>
              <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.88rem;color:#1a1414;margin-bottom:3px;">Account Security</div>
              <div style="font-family:'Inter',sans-serif;font-size:.76rem;color:rgba(26,20,20,.5);line-height:1.5;">Keep your account secure with a strong, unique password.</div>
            </div>
          </div>
          <button type="button" class="cp-trigger-btn" onclick="cpOpenModal()">
            <i data-lucide="lock-keyhole"></i> Change Password
          </button>
        </div>
      </section>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<?= csrfField() ?>
<?php require __DIR__ . '/../includes/change_password_modal.php'; ?>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 1024px) {
  .stats-grid { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 768px) {
  div[style*="grid-template-columns:repeat(3"] { grid-template-columns: 1fr !important; }
  div[style*="grid-template-columns:1fr 1fr"] { grid-template-columns: 1fr !important; }
  .stats-grid { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 480px) {
  .stats-grid { grid-template-columns: 1fr !important; }
}
</style>

<style>
/* Force sharp corners + compact size on topbar Post Tender button — matches Agency Browse Tenders */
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
</style>

<?php include __DIR__ . '/../includes/vendor-rail.php'; ?>
<?php include __DIR__ . '/../includes/status-viewer.php'; ?>

<?php
/* ── Unified Notification Queue ──────────────────────────────────────── */
$gdNotifQueue = [];

/* Admin notifications — already sorted alert → warning → notice by SQL */
if (!empty($adPopupNotifs)) {
    $_typeMap = [
        'alert'       => ['type'=>'alert',   'icon'=>'alert-circle',    'label'=>'Error'],
        'warning'     => ['type'=>'warning',  'icon'=>'alert-triangle',  'label'=>'Warning'],
        'success'     => ['type'=>'success',  'icon'=>'check-circle-2',  'label'=>'Success'],
        'information' => ['type'=>'info',     'icon'=>'info',            'label'=>'Information'],
        'normal'      => ['type'=>'info',     'icon'=>'info',            'label'=>'Notice'],
    ];
    foreach ($adPopupNotifs as $_an) {
        $_rawType = $_an['msg_type'] ?? 'normal';
        $_tm      = $_typeMap[$_rawType] ?? $_typeMap['normal'];
        $gdNotifQueue[] = [
            'id'          => (int)$_an['id'],
            'type'        => $_tm['type'],
            'icon'        => $_tm['icon'],
            'typeLabel'   => $_tm['label'],
            'title'       => $_an['title'],
            'message'     => htmlspecialchars((string)$_an['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'meta'        => date('d M Y · g:i A', strtotime($_an['created_at'])) . ' · GooseDock Admin',
            'items'       => [],
            'primaryBtn'  => ['label' => 'Got It', 'icon' => 'check'],
            'secondaryBtn'=> null,
            'pinned'      => (bool)($_an['is_pinned'] ?? false),
            'sessionKey'  => 'adnotif-' . $_an['id'],
            'remindKey'   => null,
            'markReadUrl' => APP_URL . '/api/admin_notifications.php',
            'csrf'        => csrfToken(),
        ];
    }
}

/* Bid Deadline Alert */
if (!empty($bdaTenders)) {
    $_bdaItems   = [];
    $_bdaTopType = 'warning';
    foreach ($bdaTenders as $_dt) {
        $_dl = (int)$_dt['days_left'];
        if ($_dl <= 0) {
            $_bdaTopType = 'alert';
            $_bdaBadge   = $_dl < 0 ? 'Expired' : 'Today';
            $_bdaBType   = 'red';
            $_bdaSub     = $_dl < 0 ? 'Bid deadline has passed' : 'Closes today — act now';
        } elseif ($_dl === 1) {
            $_bdaBadge = 'Tomorrow'; $_bdaBType = 'orange';
            $_bdaSub   = 'Closes tomorrow';
        } else {
            $_bdaBadge = $_dl . ' days'; $_bdaBType = 'orange';
            $_bdaSub   = $_dl . ' days remaining';
        }
        $_bdaItems[] = [
            'label'     => $_dt['title'],
            'sub'       => $_bdaSub . ' · ' . date('d M Y', strtotime($_dt['deadline'])),
            'badge'     => $_bdaBadge,
            'badgeType' => $_bdaBType,
        ];
    }
    $_cnt = count($bdaTenders);
    $gdNotifQueue[] = [
        'id'          => 'bda',
        'type'        => $_bdaTopType,
        'icon'        => 'alarm-clock',
        'typeLabel'   => 'Deadline Alert',
        'title'       => 'Bid Deadline Reminder',
        'message'     => 'You have <strong>' . $_cnt . ' tender' . ($_cnt !== 1 ? 's' : '') . '</strong> approaching ' . ($_cnt !== 1 ? 'their' : 'its') . ' bid deadline.',
        'meta'        => null,
        'items'       => $_bdaItems,
        'primaryBtn'  => ['label' => 'View My Tenders', 'icon' => 'arrow-right', 'url' => APP_URL . '/client/my_tenders.php?filter=live'],
        'secondaryBtn'=> ['label' => 'Remind Me Later', 'icon' => 'bell-snooze', 'remindMs' => 30 * 60 * 1000],
        'pinned'      => false,
        'sessionKey'  => 'bda',
        'remindKey'   => 'bda',
        'markReadUrl' => null,
        'csrf'        => null,
    ];
}

/* Rating Disclaimer */
if ($showRdpPopup) {
    $gdNotifQueue[] = [
        'id'          => 'rdp',
        'type'        => 'info',
        'icon'        => 'info',
        'typeLabel'   => 'Notice',
        'title'       => 'Important Notice',
        'message'     => 'The ratings displayed for agencies are <strong>self-reported and maintained by the respective agencies</strong>. GooseDock does not assign, verify, endorse, or guarantee these ratings. Clients are encouraged to perform their own due diligence before making any business decisions.',
        'meta'        => null,
        'items'       => [],
        'primaryBtn'  => ['label' => 'Got It', 'icon' => 'check'],
        'secondaryBtn'=> ['label' => 'Learn More', 'url' => APP_URL . '/terms.php'],
        'pinned'      => false,
        'sessionKey'  => 'rdp',
        'remindKey'   => null,
        'markReadUrl' => null,
        'csrf'        => null,
    ];
}
?>
<?php if (!empty($gdNotifQueue)): ?>
<?php require __DIR__ . '/../includes/notification-modal.php'; ?>
<script src="<?= APP_URL ?>/assets/js/notification-modal.js"></script>
<script>
GDNotify.load(<?= json_encode($gdNotifQueue, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>).start(5000);
</script>
<?php endif; ?>
<?php if (false): /* legacy anchors removed — kept for grep */ ?>
<!-- ── Rating Disclaimer Popup ────────────────────────────────────────── -->
<div id="rdpOverlay" class="rdp-overlay" role="dialog" aria-modal="true" aria-labelledby="rdpTitle" style="display:none;">
  <div class="rdp-modal">
    <div class="rdp-header">
      <div class="rdp-header-left">
        <div class="rdp-icon"><i data-lucide="info"></i></div>
        <h2 class="rdp-title" id="rdpTitle">Important Notice</h2>
      </div>
      <button class="rdp-close" id="rdpClose" aria-label="Close"><i data-lucide="x"></i></button>
    </div>
    <div class="rdp-body">
      <p class="rdp-message">
        The ratings displayed for agencies are <strong>self-reported and maintained by the respective agencies</strong>.
        GooseDock does not assign, verify, endorse, or guarantee these ratings.
        Clients are encouraged to perform their own due diligence before making any business decisions.
      </p>
    </div>
    <div class="rdp-footer">
      <button class="rdp-btn-primary" id="rdpGotIt">
        <i data-lucide="check"></i> Got It
      </button>
      <a href="<?= APP_URL ?>/terms.php" class="rdp-btn-secondary">Learn More</a>
    </div>
  </div>
</div>

<style>
.rdp-overlay {
  position:fixed;inset:0;z-index:9900;
  background:rgba(10,15,10,.52);
  backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);
  display:flex;align-items:center;justify-content:center;
  padding:20px;
  opacity:0;
  transition:opacity .28s ease;
}
.rdp-overlay.is-visible { opacity:1; }
.rdp-modal {
  background:#fff;
  border-radius:16px;
  box-shadow:0 24px 72px rgba(0,0,0,.18),0 8px 24px rgba(0,0,0,.1);
  max-width:480px;width:100%;
  overflow:hidden;
  transform:translateY(18px) scale(.96);
  transition:transform .32s cubic-bezier(.34,1.56,.64,1);
}
.rdp-overlay.is-visible .rdp-modal { transform:translateY(0) scale(1); }

/* Header */
.rdp-header {
  display:flex;align-items:center;justify-content:space-between;
  background:linear-gradient(135deg,#2c6a54 0%,#1f5742 100%);
  padding:15px 18px;
  border-bottom:2px solid #c0654a;
}
.rdp-header-left { display:flex;align-items:center;gap:10px; }
.rdp-icon {
  width:32px;height:32px;
  background:rgba(255,255,255,.15);border-radius:8px;
  display:flex;align-items:center;justify-content:center;color:#FFD79E;
}
.rdp-icon i { width:16px;height:16px; }
.rdp-title {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.9rem;font-weight:800;color:#FAF9F5;letter-spacing:.3px;margin:0;
}
.rdp-close {
  width:28px;height:28px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.1);border:0;border-radius:6px;
  color:rgba(250,249,245,.7);cursor:pointer;
  transition:background .14s,color .14s;
}
.rdp-close:hover { background:rgba(255,255,255,.22);color:#FAF9F5; }
.rdp-close i { width:14px;height:14px; }

/* Body */
.rdp-body { padding:22px 22px 6px; }
.rdp-message {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.875rem;line-height:1.66;color:rgba(26,20,20,.76);margin:0;
}
.rdp-message strong { color:#1a1414;font-weight:800; }

/* Footer */
.rdp-footer {
  display:flex;align-items:center;gap:10px;
  padding:18px 22px 20px;
}
.rdp-btn-primary {
  display:inline-flex;align-items:center;gap:6px;
  padding:10px 22px;border-radius:10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.74rem;font-weight:800;letter-spacing:.45px;text-transform:uppercase;
  color:#fff;background:linear-gradient(135deg,#2c6a54,#1f5742);
  border:0;cursor:pointer;
  box-shadow:0 4px 12px rgba(44,106,84,.28);
  transition:transform .14s,box-shadow .14s;
}
.rdp-btn-primary:hover { transform:translateY(-1px);box-shadow:0 6px 16px rgba(44,106,84,.36); }
.rdp-btn-primary i { width:13px;height:13px; }
.rdp-btn-secondary {
  display:inline-flex;align-items:center;
  padding:10px 16px;border-radius:10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.74rem;font-weight:700;letter-spacing:.3px;
  color:rgba(26,20,20,.52);
  border:1px solid rgba(26,20,20,.14);background:transparent;
  text-decoration:none;
  transition:background .14s,color .14s,border-color .14s;
}
.rdp-btn-secondary:hover { background:rgba(26,20,20,.04);color:#1a1414;border-color:rgba(26,20,20,.22); }

@media(max-width:480px){
  .rdp-modal { border-radius:12px; }
  .rdp-body { padding:18px 16px 4px; }
  .rdp-footer { padding:14px 16px 18px;flex-wrap:wrap; }
  .rdp-btn-primary,.rdp-btn-secondary { flex:1;justify-content:center; }
}
</style>

<script>
(function(){
  var overlay = document.getElementById('rdpOverlay');
  if (!overlay) return;

  function openPopup() {
    overlay.style.display = 'flex';
    setTimeout(function(){ overlay.classList.add('is-visible'); }, 50);
  }

  function closePopup() {
    overlay.classList.remove('is-visible');
    setTimeout(function(){ overlay.style.display = 'none'; }, 320);
  }

  setTimeout(openPopup, 5000);

  document.getElementById('rdpClose').addEventListener('click', closePopup);
  document.getElementById('rdpGotIt').addEventListener('click', closePopup);
  overlay.addEventListener('click', function(e){ if (e.target === overlay) closePopup(); });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && overlay.classList.contains('is-visible')) closePopup();
  });
})();
</script>
<?php endif; ?>


<?php if (false): /* legacy BDA + admin-notif popup HTML removed — unified into GDNotify above */ ?>
<!-- ── Bid Deadline Alert Popup ─────────────────────────────────────── -->
<div id="bdaOverlay" class="bda-overlay" role="alertdialog" aria-modal="true" aria-labelledby="bdaTitle" style="display:none;">
  <div class="bda-modal">

    <!-- Header -->
    <div class="bda-header">
      <div class="bda-header-left">
        <div class="bda-icon"><i data-lucide="alarm-clock"></i></div>
        <h2 class="bda-title" id="bdaTitle">Bid Deadline Reminder</h2>
      </div>
      <button class="bda-close" id="bdaClose" aria-label="Dismiss"><i data-lucide="x"></i></button>
    </div>

    <!-- Body -->
    <div class="bda-body">
      <p class="bda-summary">
        You have <strong><?= count($bdaTenders) ?> tender<?= count($bdaTenders) !== 1 ? 's' : '' ?></strong>
        approaching <?= count($bdaTenders) !== 1 ? 'their' : 'its' ?> bid deadline.
      </p>

      <ul class="bda-list">
        <?php foreach ($bdaTenders as $dt):
          $dl    = (int)$dt['days_left'];
          $tDate = date('d M Y', strtotime($dt['deadline']));
          if ($dl < 0):
            $urgency = 'red';
            $badge   = 'Expired';
            $sub     = 'Bid deadline has passed';
          elseif ($dl === 0):
            $urgency = 'red';
            $badge   = 'Today';
            $sub     = 'Closes today — act now';
          elseif ($dl === 1):
            $urgency = 'orange';
            $badge   = 'Tomorrow';
            $sub     = 'Closes tomorrow';
          else:
            $urgency = 'orange';
            $badge   = $dl . ' days';
            $sub     = $dl . ' days remaining';
          endif;
        ?>
        <li class="bda-item bda-item-<?= $urgency ?>">
          <div class="bda-item-dot"></div>
          <div class="bda-item-body">
            <span class="bda-item-name"><?= e($dt['title']) ?></span>
            <span class="bda-item-date">Bid closes on <strong><?= $tDate ?></strong> &mdash; <?= $sub ?></span>
          </div>
          <span class="bda-item-badge bda-badge-<?= $urgency ?>"><?= $badge ?></span>
        </li>
        <?php endforeach; ?>
      </ul>

      <p class="bda-note">Review bids before the deadline — you won&rsquo;t be able to accept after it expires.</p>
    </div>

    <!-- Footer -->
    <div class="bda-footer">
      <a href="<?= APP_URL ?>/client/my_tenders.php?filter=live" class="bda-btn-primary">
        <i data-lucide="arrow-right"></i> View My Tenders
      </a>
      <button class="bda-btn-secondary" id="bdaRemind">
        <i data-lucide="bell-snooze"></i> Remind Me Later
      </button>
    </div>

  </div>
</div>

<style>
/* ── Bid Deadline Alert ─────────────────────────────────── */
.bda-overlay {
  position:fixed;inset:0;z-index:9950;
  background:rgba(10,6,0,.55);
  backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);
  display:flex;align-items:center;justify-content:center;
  padding:20px;
  opacity:0;transition:opacity .28s ease;
}
.bda-overlay.is-visible { opacity:1; }
.bda-modal {
  background:#fff;
  border-radius:16px;
  box-shadow:0 28px 80px rgba(0,0,0,.2),0 8px 28px rgba(0,0,0,.1);
  max-width:500px;width:100%;
  overflow:hidden;
  transform:translateY(20px) scale(.96);
  transition:transform .32s cubic-bezier(.34,1.56,.64,1);
}
.bda-overlay.is-visible .bda-modal { transform:translateY(0) scale(1); }

/* Header — amber gradient */
.bda-header {
  display:flex;align-items:center;justify-content:space-between;
  background:linear-gradient(135deg,#D97706 0%,#B45309 100%);
  padding:15px 18px;
  border-bottom:2px solid rgba(220,38,38,.5);
}
.bda-header-left { display:flex;align-items:center;gap:10px; }
.bda-icon {
  width:34px;height:34px;
  background:rgba(255,255,255,.18);border-radius:9px;
  display:flex;align-items:center;justify-content:center;
  color:#FEF3C7;
}
.bda-icon i { width:17px;height:17px; }
.bda-title {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.92rem;font-weight:800;color:#FFFBEB;letter-spacing:.25px;margin:0;
}
.bda-close {
  width:28px;height:28px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.12);border:0;border-radius:6px;
  color:rgba(255,251,235,.75);cursor:pointer;
  transition:background .14s,color .14s;
}
.bda-close:hover { background:rgba(255,255,255,.24);color:#FFFBEB; }
.bda-close i { width:14px;height:14px; }

/* Body */
.bda-body { padding:20px 20px 0; }
.bda-summary {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.84rem;color:rgba(26,20,20,.72);margin:0 0 14px;line-height:1.5;
}
.bda-summary strong { color:#1a1414;font-weight:800; }

/* Tender list */
.bda-list { list-style:none;margin:0 0 14px;padding:0;display:flex;flex-direction:column;gap:8px; }
.bda-item {
  display:flex;align-items:center;gap:12px;
  padding:11px 14px;border-radius:10px;
  border:1px solid transparent;
  position:relative;
}
.bda-item-red    { background:#FFF5F5;border-color:rgba(220,38,38,.2); }
.bda-item-orange { background:#FFFBF0;border-color:rgba(217,119,6,.18); }

/* Color dot */
.bda-item-dot {
  width:8px;height:8px;border-radius:50%;flex-shrink:0;
}
.bda-item-red    .bda-item-dot { background:#DC2626; }
.bda-item-orange .bda-item-dot { background:#D97706; }

/* Item body */
.bda-item-body { flex:1;min-width:0;display:flex;flex-direction:column;gap:2px; }
.bda-item-name {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.82rem;font-weight:800;color:#1a1414;
  overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
}
.bda-item-date {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.72rem;color:rgba(26,20,20,.58);line-height:1.4;
}
.bda-item-date strong { font-weight:700;color:rgba(26,20,20,.78); }

/* Urgency badge */
.bda-item-badge {
  display:inline-flex;align-items:center;
  padding:3px 9px;border-radius:999px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;
  flex-shrink:0;white-space:nowrap;
}
.bda-badge-red    { background:#DC2626;color:#fff; }
.bda-badge-orange { background:#D97706;color:#fff; }

/* Disclaimer note */
.bda-note {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.74rem;color:rgba(26,20,20,.48);
  margin:0;padding:12px 0 16px;
  border-top:1px solid rgba(26,20,20,.07);
  line-height:1.5;
}

/* Footer */
.bda-footer {
  display:flex;align-items:center;gap:10px;
  padding:0 20px 20px;
}
.bda-btn-primary {
  display:inline-flex;align-items:center;gap:7px;
  padding:10px 20px;border-radius:10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.74rem;font-weight:800;letter-spacing:.45px;text-transform:uppercase;
  color:#fff;background:linear-gradient(135deg,#D97706,#B45309);
  border:0;cursor:pointer;text-decoration:none;
  box-shadow:0 4px 12px rgba(217,119,6,.32);
  transition:transform .14s,box-shadow .14s;
}
.bda-btn-primary:hover { transform:translateY(-1px);box-shadow:0 6px 18px rgba(217,119,6,.42); }
.bda-btn-primary i { width:13px;height:13px; }
.bda-btn-secondary {
  display:inline-flex;align-items:center;gap:6px;
  padding:10px 16px;border-radius:10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.74rem;font-weight:700;letter-spacing:.3px;
  color:rgba(26,20,20,.52);
  border:1px solid rgba(26,20,20,.13);background:transparent;
  cursor:pointer;
  transition:background .14s,color .14s,border-color .14s;
}
.bda-btn-secondary:hover { background:rgba(26,20,20,.04);color:#1a1414;border-color:rgba(26,20,20,.22); }
.bda-btn-secondary i { width:13px;height:13px; }

@media(max-width:480px){
  .bda-modal { border-radius:12px; }
  .bda-body { padding:16px 16px 0; }
  .bda-footer { padding:0 16px 18px;flex-wrap:wrap; }
  .bda-btn-primary,.bda-btn-secondary { flex:1;justify-content:center; }
  .bda-item-name { font-size:.78rem; }
}
</style>

<script>
(function(){
  var SEEN_KEY   = 'gd_bda_seen';
  var REMIND_KEY = 'gd_bda_remind_at';
  var now        = Date.now();

  var remindAt   = parseInt(sessionStorage.getItem(REMIND_KEY) || '0', 10);
  var alreadySeen = sessionStorage.getItem(SEEN_KEY);

  // Already dismissed this session and no remind queued → do nothing
  if (alreadySeen && !remindAt) return;

  var overlay = document.getElementById('bdaOverlay');
  if (!overlay) return;

  // Compute initial delay
  var delay = 5000;
  if (remindAt && !alreadySeen) {
    delay = Math.max(1000, remindAt - now);
  }

  function openPopup() {
    var rdp = document.getElementById('rdpOverlay');
    if (rdp && rdp.classList.contains('is-visible')) {
      setTimeout(openPopup, 2500);
      return;
    }
    overlay.style.display = 'flex';
    setTimeout(function(){ overlay.classList.add('is-visible'); }, 50);
    sessionStorage.setItem(SEEN_KEY, '1');
    sessionStorage.removeItem(REMIND_KEY);
  }

  function closePopup() {
    overlay.classList.remove('is-visible');
    setTimeout(function(){ overlay.style.display = 'none'; }, 320);
  }

  function remindLater() {
    closePopup();
    sessionStorage.removeItem(SEEN_KEY);
    sessionStorage.setItem(REMIND_KEY, String(Date.now() + 30 * 60 * 1000));
  }

  setTimeout(openPopup, delay);

  document.getElementById('bdaClose').addEventListener('click', closePopup);
  document.getElementById('bdaRemind').addEventListener('click', remindLater);
  overlay.addEventListener('click', function(e){ if (e.target === overlay) closePopup(); });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && overlay.classList.contains('is-visible')) closePopup();
  });
})();
</script>
<?php endif; ?>

<?php if (false): /* legacy admin-notif popup HTML — replaced by GDNotify above */ ?>
<!-- ── Admin Notification Popups ─────────────────────────────── -->
<div id="gdAdnContainer"></div>
<style>
.gdadn-overlay {
  position:fixed;inset:0;z-index:9800;
  background:rgba(10,6,0,.52);
  backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);
  display:flex;align-items:center;justify-content:center;
  padding:20px;opacity:0;transition:opacity .28s ease;
}
.gdadn-overlay.is-visible { opacity:1; }
.gdadn-modal {
  background:#fff;border-radius:16px;
  box-shadow:0 28px 80px rgba(0,0,0,.2),0 8px 28px rgba(0,0,0,.1);
  max-width:460px;width:100%;overflow:hidden;
  transform:translateY(20px) scale(.96);
  transition:transform .32s cubic-bezier(.34,1.56,.64,1);
}
.gdadn-overlay.is-visible .gdadn-modal { transform:translateY(0) scale(1); }
.gdadn-header { display:flex;align-items:center;justify-content:space-between;padding:15px 18px;gap:10px; }
.gdadn-header-left { display:flex;align-items:center;gap:10px; }
.gdadn-icon { width:34px;height:34px;flex-shrink:0;background:rgba(255,255,255,.18);border-radius:9px;display:flex;align-items:center;justify-content:center;color:#fff; }
.gdadn-icon i { width:17px;height:17px; }
.gdadn-title { font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:800;color:#fff;margin:0;letter-spacing:.2px;line-height:1.25; }
.gdadn-type { font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:700;color:rgba(255,255,255,.72);letter-spacing:.8px;text-transform:uppercase; }
.gdadn-close { width:28px;height:28px;flex-shrink:0;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.12);border:0;border-radius:6px;color:rgba(255,255,255,.75);cursor:pointer;transition:background .14s,color .14s; }
.gdadn-close:hover { background:rgba(255,255,255,.24);color:#fff; }
.gdadn-close i { width:14px;height:14px; }
.gdadn-body { padding:22px 22px 6px; }
.gdadn-message { font-family:'Plus Jakarta Sans',sans-serif;font-size:.875rem;line-height:1.68;color:rgba(26,20,20,.78);margin:0 0 12px; }
.gdadn-date { font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;color:rgba(26,20,20,.42);display:flex;align-items:center;gap:5px;margin-bottom:4px; }
.gdadn-footer { display:flex;align-items:center;gap:10px;padding:16px 22px 20px;border-top:2px solid rgba(26,20,20,.06); }
.gdadn-btn-primary { display:inline-flex;align-items:center;gap:6px;padding:10px 22px;border-radius:10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.45px;text-transform:uppercase;color:#fff;border:0;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,.2);transition:transform .14s,box-shadow .14s; }
.gdadn-btn-primary:hover { transform:translateY(-1px);box-shadow:0 6px 18px rgba(0,0,0,.28); }
.gdadn-btn-primary i { width:13px;height:13px; }
.gdadn-btn-secondary { display:inline-flex;align-items:center;padding:10px 16px;border-radius:10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:700;color:rgba(26,20,20,.52);border:1px solid rgba(26,20,20,.14);background:transparent;text-decoration:none;transition:background .14s,color .14s,border-color .14s; }
.gdadn-btn-secondary:hover { background:rgba(26,20,20,.04);color:#1a1414;border-color:rgba(26,20,20,.22); }
@media(max-width:480px){
  .gdadn-modal { border-radius:12px; }
  .gdadn-body { padding:18px 16px 4px; }
  .gdadn-footer { padding:14px 16px 18px;flex-wrap:wrap; }
  .gdadn-btn-primary,.gdadn-btn-secondary { flex:1;justify-content:center; }
}
</style>
<script>
(function () {
  var NOTIFS   = <?= json_encode(array_map(function($n) {
      return [
          'id'      => (int)$n['id'],
          'type'    => $n['msg_type'],
          'title'   => $n['title'],
          'message' => $n['message'],
          'date'    => date('d M Y · g:i A', strtotime($n['created_at'])),
          'pinned'  => (bool)$n['is_pinned'],
      ];
  }, $adPopupNotifs)) ?>;
  var APP_URL  = <?= json_encode(APP_URL) ?>;
  var CSRF     = <?= json_encode(csrfToken()) ?>;

  if (!NOTIFS.length) return;

  var TC = {
    alert:   { bg:'linear-gradient(135deg,#DC2626,#991B1B)', icon:'alert-circle',   label:'Alert' },
    warning: { bg:'linear-gradient(135deg,#D97706,#B45309)', icon:'alert-triangle',  label:'Warning' },
    normal:  { bg:'linear-gradient(135deg,#2c6a54,#1f5742)', icon:'info',            label:'Notice' }
  };

  function el(tag, cls) { var e = document.createElement(tag); if (cls) e.className = cls; return e; }
  function txt(s) { return document.createTextNode(String(s || '')); }

  function buildOverlay(n) {
    var cfg = TC[n.type] || TC.normal;
    var overlay = el('div','gdadn-overlay');
    overlay.style.display = 'none';

    var modal   = el('div','gdadn-modal');
    var hdr     = el('div','gdadn-header');
    hdr.style.background = cfg.bg;

    var hdrL = el('div','gdadn-header-left');
    var ico  = el('div','gdadn-icon');
    var icoI = el('i'); icoI.setAttribute('data-lucide', cfg.icon);
    ico.appendChild(icoI);

    var hdrInfo  = el('div');
    var htitle   = el('h2','gdadn-title'); htitle.appendChild(txt(n.title));
    var hsubtype = el('span','gdadn-type'); hsubtype.appendChild(txt(cfg.label + ' Notification'));
    hdrInfo.appendChild(htitle);
    hdrInfo.appendChild(hsubtype);
    hdrL.appendChild(ico); hdrL.appendChild(hdrInfo);

    var closeBtn = el('button','gdadn-close'); closeBtn.setAttribute('aria-label','Close');
    var closeI   = el('i'); closeI.setAttribute('data-lucide','x');
    closeBtn.appendChild(closeI);

    hdr.appendChild(hdrL); hdr.appendChild(closeBtn);

    /* Body */
    var body = el('div','gdadn-body');
    var msg  = el('p','gdadn-message');
    n.message.split('\n').forEach(function(line, i) {
      if (i > 0) msg.appendChild(document.createElement('br'));
      msg.appendChild(txt(line));
    });

    var dateDiv = el('div','gdadn-date');
    var dateI   = el('i'); dateI.setAttribute('data-lucide','clock');
    dateI.style.cssText = 'width:12px;height:12px;flex-shrink:0';
    dateDiv.appendChild(dateI); dateDiv.appendChild(txt(' ' + n.date));

    body.appendChild(msg); body.appendChild(dateDiv);

    /* Footer */
    var footer  = el('div','gdadn-footer');
    var gotItBtn = el('button','gdadn-btn-primary');
    gotItBtn.style.background = cfg.bg;
    var chkI = el('i'); chkI.setAttribute('data-lucide','check');
    gotItBtn.appendChild(chkI); gotItBtn.appendChild(txt(' Got It'));

    var viewBtn = el('a','gdadn-btn-secondary');
    viewBtn.href = APP_URL + '/notifications.php';
    viewBtn.appendChild(txt('View All Notifications'));

    footer.appendChild(gotItBtn); footer.appendChild(viewBtn);

    modal.appendChild(hdr); modal.appendChild(body); modal.appendChild(footer);
    overlay.appendChild(modal);

    return { overlay:overlay, closeBtn:closeBtn, gotItBtn:gotItBtn };
  }

  var idx       = 0;
  var current   = null;
  var container = document.getElementById('gdAdnContainer');

  function otherOpen() {
    var r = document.getElementById('rdpOverlay');
    var b = document.getElementById('bdaOverlay');
    return (r && r.classList.contains('is-visible')) || (b && b.classList.contains('is-visible'));
  }

  function showNext() {
    if (idx >= NOTIFS.length) return;
    if (otherOpen()) { setTimeout(showNext, 2000); return; }

    var n   = NOTIFS[idx];
    var els = buildOverlay(n);
    if (current) container.removeChild(current);
    container.appendChild(els.overlay);
    current = els.overlay;

    if (window.lucide) lucide.createIcons();
    els.overlay.style.display = 'flex';
    setTimeout(function(){ els.overlay.classList.add('is-visible'); }, 50);

    /* Mark as read via AJAX (fire-and-forget) */
    var fd = new FormData();
    fd.append('action', 'mark_read');
    fd.append('notification_id', String(n.id));
    fd.append('_csrf_token', CSRF);
    fetch(APP_URL + '/api/admin_notifications.php', { method:'POST', body:fd }).catch(function(){});

    function dismiss() {
      els.overlay.classList.remove('is-visible');
      var ol = els.overlay;
      setTimeout(function(){
        ol.style.display = 'none';
        idx++;
        if (idx < NOTIFS.length) setTimeout(showNext, 800);
      }, 320);
    }

    els.closeBtn.addEventListener('click', dismiss);
    els.gotItBtn.addEventListener('click', dismiss);
    els.overlay.addEventListener('click', function(e){ if (e.target === els.overlay) dismiss(); });
  }

  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && current && current.classList.contains('is-visible')) {
      current.classList.remove('is-visible');
      var ol = current;
      setTimeout(function(){ ol.style.display = 'none'; idx++; if (idx < NOTIFS.length) setTimeout(showNext, 800); }, 320);
    }
  });

  /* Start 8 seconds after load (after RDP at 5s and BDA at ~7s settle) */
  setTimeout(showNext, 8000);
})();
</script>
<?php endif; ?>

</body>
</html>

