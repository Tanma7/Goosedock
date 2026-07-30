<?php
/**
 * GooseDock Vendor — Sidebar component.
 */
require_once __DIR__ . '/../../config/notif_count.php';
require_once __DIR__ . '/../../config/vendor_profile.php';
require_once __DIR__ . '/../../config/public_ids.php';

$_user      = currentUser();
$_userName  = $_user['name'] ?? 'Vendor';
$_initial   = strtoupper(substr($_userName, 0, 1));
$_activeNav = $activeNav ?? '';
$_uid       = currentUserId();
$_pid       = $_user['public_id'] ?? ensurePublicId('users', $_uid);
$_comp      = vendorProfileCompletion($_uid);
$_compPct   = $_comp['pct'];
$_vendor    = vendorByUserId($_uid);
$_vpid      = $_vendor ? ensurePublicId('vendors', (int)$_vendor['id']) : '';
?>
<?php require_once __DIR__ . "/../../includes/preloader.php"; ?>
<aside class="sidebar" id="sidebar">

  <a href="<?= APP_URL ?>/vendor/dashboard.php" class="sidebar-logo" style="text-decoration:none;color:inherit;">
    <div class="gd-logo-icon">
      <img src="<?= APP_URL ?>/assets/img/logo.png" alt="GooseDock" style="height:54px;width:auto;display:block;">
    </div>
    <div class="gd-logo-text">
      <div class="gd-logo-brand"><span class="gd-wm-fill">Goose</span><span class="gd-wm-stroke">Dock</span></div><span class="gd-wm-rule"></span>
      <div class="gd-logo-role">Vendor Portal</div>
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

  <?php if ($_compPct < 100): ?>
  <a href="<?= APP_URL ?>/vendor/edit_profile.php" class="sb-prof-widget" title="Complete your vendor profile">
    <div class="sb-prof-ring">
      <?php $c = 2 * M_PI * 16; $o = $c - ($c * $_compPct / 100); ?>
      <svg viewBox="0 0 40 40"><circle class="bg" cx="20" cy="20" r="16"></circle><circle class="fg" cx="20" cy="20" r="16" stroke-dasharray="<?= $c ?>" stroke-dashoffset="<?= $o ?>" transform="rotate(-90 20 20)"></circle></svg>
      <span class="sb-prof-val"><?= $_compPct ?>%</span>
    </div>
    <div class="sb-prof-body">
      <strong>Complete Profile</strong>
      <span><?= $_comp['filled'] ?>/<?= $_comp['total'] ?> sections · get discovered</span>
    </div>
    <i data-lucide="arrow-right" class="sb-prof-arrow"></i>
  </a>
  <?php elseif ($_vpid): ?>
  <a href="<?= APP_URL ?>/profile/vendor.php?id=<?= e($_vpid) ?>" target="_blank" class="sb-prof-widget done" title="View your public profile">
    <div class="sb-prof-ring done"><i data-lucide="check"></i></div>
    <div class="sb-prof-body"><strong>Profile Complete</strong><span>View your public page →</span></div>
    <i data-lucide="external-link" class="sb-prof-arrow"></i>
  </a>
  <?php endif; ?>
  <style>
    .sb-prof-widget{display:flex;align-items:center;gap:10px;margin:14px 14px 4px;padding:10px 12px;background:linear-gradient(135deg,rgba(192,101,74,.18),rgba(192,101,74,.06));border:1px solid rgba(192,101,74,.35);border-left:3px solid #c0654a;text-decoration:none;color:inherit;transition:all .2s}
    .sb-prof-widget:hover{background:linear-gradient(135deg,rgba(192,101,74,.28),rgba(192,101,74,.1));transform:translateX(2px);box-shadow:0 4px 12px rgba(192,101,74,.2)}
    .sb-prof-widget.done{background:linear-gradient(135deg,rgba(44,106,84,.2),rgba(44,106,84,.06));border-color:rgba(44,106,84,.3);border-left-color:#2c6a54}
    .sb-prof-ring{position:relative;width:40px;height:40px;flex-shrink:0}
    .sb-prof-ring svg{width:100%;height:100%}
    .sb-prof-ring circle{fill:none;stroke-width:3.5}
    .sb-prof-ring .bg{stroke:rgba(255,255,255,.15)}
    .sb-prof-ring .fg{stroke:#c0654a;stroke-linecap:round;transition:stroke-dashoffset .5s}
    .sb-prof-val{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.68rem;color:#FAF9F5}
    .sb-prof-ring.done{background:#2c6a54;display:flex;align-items:center;justify-content:center;border-radius:50%;color:#fff}
    .sb-prof-ring.done svg{width:18px;height:18px}
    .sb-prof-body{flex:1;min-width:0}
    .sb-prof-body strong{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;color:#FAF9F5;letter-spacing:.2px;line-height:1.2}
    .sb-prof-body span{display:block;font-size:.66rem;color:rgba(239,229,208,.7);margin-top:2px;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .sb-prof-arrow{width:14px;height:14px;color:#c0654a;flex-shrink:0}
  </style>

  <span class="sidebar-section-label">Menu</span>
  <ul class="sidebar-nav">
    <li><a href="<?= APP_URL ?>/vendor/dashboard.php" class="<?= $_activeNav === 'dashboard' ? 'active' : '' ?>"><i data-lucide="layout-dashboard" class="nav-icon"></i><span>Dashboard</span></a></li>
    <li><a href="<?= APP_URL ?>/vendor/edit_profile.php" class="<?= $_activeNav === 'edit_profile' ? 'active' : '' ?>"><i data-lucide="user-cog" class="nav-icon"></i><span>My Profile</span></a></li>
    <?php if ($_vpid): ?>
    <li><a href="<?= APP_URL ?>/profile/vendor.php?id=<?= e($_vpid) ?>" target="_blank"><i data-lucide="external-link" class="nav-icon"></i><span>View Public Page</span></a></li>
    <?php endif; ?>
  </ul>

  <div class="sidebar-footer">
    <div class="user-pill" style="margin-bottom:var(--space-2);">
      <div class="user-avatar"><?= e($_initial) ?></div>
      <div class="user-info">
        <div class="user-name"><?= e($_userName) ?></div>
        <div class="user-role">Vendor</div>
      </div>
    </div>

  </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<?php include __DIR__ . '/../../includes/sidebar-toggle.php'; ?>

