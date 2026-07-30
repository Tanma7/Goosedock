<?php
/**
 * GooseDock Agency — Sidebar component.
 * Requires: $activeNav, auth loaded, DB available.
 */
require_once __DIR__ . '/../../config/notif_count.php';
require_once __DIR__ . '/../../config/agency_profile.php';
require_once __DIR__ . '/../../config/agency_scorecard.php';
require_once __DIR__ . '/../../config/public_ids.php';

$_user      = currentUser();
$_userName  = $_user['name']      ?? 'Agency';
$_userPlan  = $_user['plan_type'] ?? 'normal';
$_initial   = strtoupper(substr($_userName, 0, 1));
$_activeNav = $activeNav ?? '';
$_uid       = currentUserId();
$_pid       = $_user['public_id'] ?? ensurePublicId('users', $_uid);
$_agencyPin = $_user['agency_pin'] ?? ensureAgencyPin($_uid);

// GooseDock Score — replaces the old completion-percentage widget
$_db = getDB();
$_aRow = $_db->prepare("SELECT * FROM agencies WHERE user_id = ?");
$_aRow->execute([$_uid]);
$_aRow = $_aRow->fetch(PDO::FETCH_ASSOC) ?: [];
$_score = agencyScorecard($_aRow);
?>
<?php require_once __DIR__ . "/../../includes/preloader.php"; ?>
<aside class="sidebar" id="sidebar">

  <!-- Logo -->
  <a href="<?= APP_URL ?>/agency/dashboard.php" class="sidebar-logo" style="text-decoration:none;color:inherit;">
    <div class="gd-logo-icon">
      <img src="<?= APP_URL ?>/assets/img/logo.png" alt="GooseDock" style="height:54px;width:auto;display:block;">
    </div>
    <div class="gd-logo-text">
      <div class="gd-logo-brand"><span class="gd-wm-fill">Goose</span><span class="gd-wm-stroke">Dock</span></div><span class="gd-wm-rule"></span>
      <div class="gd-logo-role">Agency Portal</div>
    </div>
  </a>
  <style>
  .sidebar-logo{align-items:center !important;gap:12px !important;padding:18px 16px 16px !important}
  .gd-logo-icon{
    width:46px;height:46px;flex-shrink:0;border-radius:14px;
    background:linear-gradient(135deg,#FAF9F5,#f0ebe0);
    border:1px solid rgba(0,0,0,.08);
    display:flex;align-items:center;justify-content:center;
    box-shadow:0 6px 16px rgba(0,0,0,.18),inset 0 1px 0 rgba(255,255,255,.7),inset 0 -1px 0 rgba(0,0,0,.08);
    transition:all .3s cubic-bezier(.4,0,.2,1);
  }
  .gd-logo-icon:hover{transform:scale(1.04);box-shadow:0 10px 22px rgba(0,0,0,.25),inset 0 1px 0 rgba(255,255,255,.8)}
  .gd-logo-icon img{filter:none;height:34px !important;width:auto !important;display:block}
  .gd-logo-text{display:flex;flex-direction:column;gap:6px;min-width:0}
  .gd-logo-brand{font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:13px;line-height:1;letter-spacing:.14em;text-transform:uppercase;color:#FAF9F5}
  .gd-wm-fill{color:#FAF9F5}
  .gd-wm-stroke{color:#c0654a;-webkit-text-stroke:0;margin-left:.25em}
  .gd-wm-rule{display:none}
  .gd-logo-role{
    display:inline-flex;align-items:center;width:fit-content;margin-top:3px;
    padding:4px 10px;border-radius:999px;
    background:rgba(192,101,74,.2);border:1px solid rgba(192,101,74,.55);
    font-size:.58rem;font-weight:800;letter-spacing:1.4px;
    text-transform:uppercase;color:#c0654a;
  }
  </style>

  <!-- GooseDock Score Widget (replaces old % completion meter) -->
  <a href="<?= APP_URL ?>/agency/edit_profile.php" class="sb-score-widget" title="View & improve your GooseDock score" style="--sw-color:<?= e($_score['tier']['color']) ?>">
    <div class="sb-score-ring">
      <?php $c = 2 * M_PI * 16; $o = $c - ($c * ($_score['pct'] / 100)); ?>
      <svg viewBox="0 0 40 40">
        <circle class="bg" cx="20" cy="20" r="16"></circle>
        <circle class="fg" cx="20" cy="20" r="16" stroke-dasharray="<?= $c ?>" stroke-dashoffset="<?= $o ?>" transform="rotate(-90 20 20)"></circle>
      </svg>
      <span class="sb-score-val"><?= (int)$_score['total'] ?></span>
    </div>
    <div class="sb-score-body">
      <strong>GooseDock Score</strong>
      <span><?= e($_score['tier']['icon']) ?> <?= e($_score['tier']['label']) ?></span>
    </div>
    <i data-lucide="arrow-right" class="sb-score-arrow"></i>
  </a>
  <style>
    .sb-score-widget{display:flex;align-items:center;gap:10px;margin:14px 14px 4px;padding:10px 12px;background:linear-gradient(135deg,rgba(255,255,255,.08),rgba(255,255,255,.02));border:1px solid rgba(255,255,255,.12);border-left:3px solid var(--sw-color,#c0654a);text-decoration:none;color:inherit;transition:all .25s cubic-bezier(.4,0,.2,1);position:relative;overflow:hidden}
    .sb-score-widget::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 100% 0%,rgba(255,255,255,.08),transparent 60%);pointer-events:none}
    .sb-score-widget:hover{background:linear-gradient(135deg,rgba(255,255,255,.14),rgba(255,255,255,.04));transform:translateX(2px);box-shadow:0 4px 12px rgba(0,0,0,.18)}
    .sb-score-ring{position:relative;width:40px;height:40px;flex-shrink:0}
    .sb-score-ring svg{width:100%;height:100%;filter:drop-shadow(0 2px 4px rgba(0,0,0,.2))}
    .sb-score-ring circle{fill:none;stroke-width:3.5}
    .sb-score-ring .bg{stroke:rgba(255,255,255,.18)}
    .sb-score-ring .fg{stroke:var(--sw-color,#c0654a);stroke-linecap:round;transition:stroke-dashoffset 1.2s cubic-bezier(.4,0,.2,1);animation:sbScoreDraw 1.2s ease-out}
    @keyframes sbScoreDraw{from{stroke-dashoffset:100.5}}
    .sb-score-val{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:.78rem;color:#FAF9F5;letter-spacing:-.3px}
    .sb-score-body{flex:1;min-width:0}
    .sb-score-body strong{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;color:#FAF9F5;letter-spacing:.4px;line-height:1.2;text-transform:uppercase}
    .sb-score-body span{display:block;font-size:.66rem;color:rgba(239,229,208,.78);margin-top:3px;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}
    .sb-score-arrow{width:14px;height:14px;color:var(--sw-color,#c0654a);flex-shrink:0;transition:transform .2s}
    .sb-score-widget:hover .sb-score-arrow{transform:translateX(3px)}
  </style>

  <!-- Agency PIN badge -->
  <?php if ($_agencyPin): ?>
  <div style="margin:6px 14px 8px;">
    <?= agencyPinBadgeAssets() ?>
    <style>
      .sb-pin-card{display:flex;flex-direction:column;gap:5px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:10px;padding:9px 11px;}
      .sb-pin-card .sb-pin-label{font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:rgba(239,229,208,.55);}
      .sb-pin-card .gd-agency-pin-badge{width:100%;background:rgba(255,255,255,.07) !important;border:1px solid rgba(255,255,255,.16) !important;border-radius:7px !important;color:#FAF9F5 !important;padding:5px 5px 5px 9px !important;}
      .sb-pin-card .gd-agency-pin-badge:hover{background:rgba(255,255,255,.1) !important;border-color:rgba(255,255,255,.24) !important;}
      .sb-pin-card .gd-agency-pin-badge > svg:first-child{color:#FFD79E;opacity:.85;}
      .sb-pin-card .gd-pin-text{flex:1;color:#FAF9F5;}
      .sb-pin-card .gd-pin-copy{color:rgba(239,229,208,.8) !important;}
      .sb-pin-card .gd-pin-copy:hover{background:rgba(255,255,255,.16) !important;color:#fff !important;}
      .sb-pin-card .sb-pin-hint{font-family:'Inter',sans-serif;font-size:.56rem;color:rgba(239,229,208,.4);}
    </style>
    <div class="sb-pin-card">
      <div class="sb-pin-label">Agency ID</div>
      <?= agencyPinBadge($_agencyPin, true) ?>
      <div class="sb-pin-hint">Use this ID when contacting support</div>
    </div>
  </div>
  <?php endif; ?>

  <!-- User pill (moved to top) -->
  <div class="user-pill" style="margin:10px 14px 4px;">
    <div class="user-avatar"><?= e($_initial) ?></div>
    <div class="user-info">
      <div class="user-name"><?= e($_userName) ?></div>
      <div class="user-role">
        <?php if ($_userPlan === 'premium'): ?>
          <span style="color:var(--warning);">★ Premium</span>
        <?php else: ?>
          Normal Plan
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="sidebar-nav-wrapper">
    <!-- Main navigation -->
  <span class="sidebar-section-label">Menu</span>
  <ul class="sidebar-nav">
    <li>
      <a href="<?= APP_URL ?>/agency/dashboard.php" class="<?= $_activeNav === 'dashboard' ? 'active' : '' ?>">
        <i data-lucide="layout-dashboard" class="nav-icon"></i>
        <span>Dashboard</span>
      </a>
    </li>
    <li>
      <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="<?= $_activeNav === 'browse_tenders' ? 'active' : '' ?>">
        <i data-lucide="search" class="nav-icon"></i>
        <span>Browse Tenders</span>
      </a>
    </li>
    <li>
      <a href="<?= APP_URL ?>/agency/my_bids.php" class="<?= $_activeNav === 'my_bids' ? 'active' : '' ?>">
        <i data-lucide="gavel" class="nav-icon"></i>
        <span>My Bids</span>
      </a>
    </li>
    <li>
      <a href="<?= APP_URL ?>/agency/commissions.php" class="<?= $_activeNav === 'commissions' ? 'active' : '' ?>">
        <i data-lucide="percent" class="nav-icon"></i>
        <span>Commissions</span>
      </a>
    </li>
  </ul>

  <!-- Account -->
  <span class="sidebar-section-label">Account</span>
  <ul class="sidebar-nav">
    <li>
      <a href="<?= APP_URL ?>/agency/edit_profile.php" class="<?= $_activeNav === 'edit_profile' ? 'active' : '' ?>">
        <i data-lucide="user-cog" class="nav-icon"></i>
        <span>My Profile</span>
      </a>
    </li>
    <li>
      <a href="<?= APP_URL ?>/notifications.php" class="<?= $_activeNav === 'notifications' ? 'active' : '' ?>">
        <i data-lucide="bell" class="nav-icon"></i>
        <span>Notifications</span>
        <?php if ($notifCount > 0): ?>
          <span class="nav-badge"><?= $notifCount ?></span>
        <?php endif; ?>
      </a>
    </li>
    <?php /* Analytics page removed from agency portal (same as client portal) */ ?>
    <li>
      <a href="<?= APP_URL ?>/vendors.php" class="<?= $_activeNav === 'vendors' ? 'active' : '' ?>">
        <i data-lucide="store" class="nav-icon"></i>
        <span>Vendor Partners</span>
      </a>
    </li>
    <?php if ($_userPlan !== 'premium'): ?>
    <li>
      <a href="<?= APP_URL ?>/upgrade.php" class="sb-upgrade-link <?= $_activeNav === 'upgrade' ? 'active' : '' ?>">
        <i data-lucide="star" class="nav-icon sb-upgrade-icn"></i>
        <span class="sb-upgrade-txt">Upgrade to Premium</span>
        <span class="sb-upgrade-pulse" aria-hidden="true"></span>
      </a>
    </li>
    <style>
    /* Upgrade to Premium — same simple style as Logout */
    .sb-upgrade-link{
      position:relative;
      background:transparent !important;
      border:1px solid rgba(192,101,74,.28) !important;
      border-left:3px solid #c0654a !important;
      transition:background .22s,border-color .22s,transform .22s !important;
    }
    .sb-upgrade-link:hover{
      background:rgba(192,101,74,.16) !important;
      border-color:#c0654a !important;
      border-left-color:#e0825e !important;
      transform:translateX(2px);
    }
    .sb-upgrade-icn{
      color:#c0654a !important;
      stroke:#c0654a !important;
      fill:none !important;
    }
    .sb-upgrade-txt{
      display:inline-block;
      background:transparent !important;
      padding:0 !important;
      color:#FFD9A8 !important;
      -webkit-text-fill-color:#FFD9A8 !important;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.78rem;
      font-weight:700 !important;
      letter-spacing:.4px;
      text-shadow:none;
      box-shadow:none !important;
    }
    .sb-upgrade-link:hover .sb-upgrade-txt{
      color:#FFFEFA !important;
      -webkit-text-fill-color:#FFFEFA !important;
    }
    .sb-upgrade-pulse{display:none}
    </style>
    <?php endif; ?>
  </ul>
  </div>

</aside>

<!-- Mobile overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<?php include __DIR__ . '/../../includes/sidebar-toggle.php'; ?>

