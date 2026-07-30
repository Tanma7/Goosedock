<?php
/**
 * GooseDock Client — Sidebar component.
 * Requires: $activeNav, auth loaded, DB available.
 */
require_once __DIR__ . '/../../config/notif_count.php';

$_user        = currentUser();
$_userName    = $_user['name']      ?? 'Client';
$_userPlan    = $_user['plan_type'] ?? 'normal';
$_initial     = strtoupper(substr($_userName, 0, 1));
$_activeNav   = $activeNav ?? '';
?>
<?php require_once __DIR__ . "/../../includes/preloader.php"; ?>
<aside class="sidebar" id="sidebar">

  <!-- Logo -->
  <a href="<?= APP_URL ?>/client/dashboard.php" class="sidebar-logo" style="text-decoration:none;color:inherit;">
    <div class="gd-logo-icon">
      <img src="<?= APP_URL ?>/assets/img/logo.png" alt="GooseDock" style="height:54px;width:auto;display:block;">
    </div>
    <div class="gd-logo-text">
      <div class="gd-logo-brand"><span class="gd-wm-fill">Goose</span><span class="gd-wm-stroke">Dock</span></div><span class="gd-wm-rule"></span>
      <div class="gd-logo-role">Client Portal</div>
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

  <!-- Main navigation -->
  <span class="sidebar-section-label">Menu</span>
  <ul class="sidebar-nav">
    <li>
      <a href="<?= APP_URL ?>/client/dashboard.php" class="<?= $_activeNav === 'dashboard' ? 'active' : '' ?>">
        <i data-lucide="layout-dashboard" class="nav-icon"></i>
        <span>Dashboard</span>
      </a>
    </li>
    <li>
      <a href="<?= APP_URL ?>/client/post_tender.php" class="<?= $_activeNav === 'post_tender' ? 'active' : '' ?>">
        <i data-lucide="plus-circle" class="nav-icon"></i>
        <span>Post a Tender</span>
      </a>
    </li>
    <li>
      <a href="<?= APP_URL ?>/client/my_tenders.php" class="<?= $_activeNav === 'my_tenders' ? 'active' : '' ?>">
        <i data-lucide="files" class="nav-icon"></i>
        <span>My Tenders</span>
      </a>
    </li>
  </ul>

  <!-- Account -->
  <span class="sidebar-section-label">Account</span>
  <ul class="sidebar-nav">
    <li>
      <a href="<?= APP_URL ?>/notifications.php" class="<?= $_activeNav === 'notifications' ? 'active' : '' ?>">
        <i data-lucide="bell" class="nav-icon"></i>
        <span>Notifications</span>
        <?php if ($notifCount > 0): ?>
          <span class="nav-badge"><?= $notifCount ?></span>
        <?php endif; ?>
      </a>
    </li>
    <?php /* Analytics page removed — kept commented in case it returns later */ ?>
    <li>
      <a href="<?= APP_URL ?>/vendors.php" class="<?= $_activeNav === 'vendors' ? 'active' : '' ?>">
        <i data-lucide="store" class="nav-icon"></i>
        <span>Vendor Partners</span>
      </a>
    </li>
  </ul>

  <!-- Footer -->
  <div class="sidebar-footer">
    <div class="user-pill" style="margin-bottom:var(--space-2);">
      <div class="user-avatar"><?= e($_initial) ?></div>
      <div class="user-info">
        <div class="user-name"><?= e($_userName) ?></div>
        <div class="user-role">Client</div>
      </div>
    </div>

  </div>

</aside>

<!-- Mobile overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<?php include __DIR__ . '/../../includes/sidebar-toggle.php'; ?>
<?php include __DIR__ . '/../../includes/notification_toast.php'; ?>

