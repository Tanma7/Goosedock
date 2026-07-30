<?php
/**
 * GooseDock Admin — Sidebar component.
 * Requires: $activeNav (string), auth loaded, DB available.
 */
$_adb             = getDB();
if (function_exists('ensureApprovalColumns')) { ensureApprovalColumns(); }
$_pendingTenders  = (int)$_adb->query("SELECT COUNT(*) FROM tenders WHERE status='pending'")->fetchColumn();
$_pendingUsers    = (int)$_adb->query("SELECT COUNT(*) FROM users WHERE approval_status='pending' AND role NOT IN ('admin','manager')")->fetchColumn();
$_pendingUpgrades = (int)$_adb->query("SELECT COUNT(*) FROM upgrade_requests WHERE status='pending'")->fetchColumn();
$_pendingDeals    = (int)$_adb->query("SELECT COUNT(*) FROM accepted_deals WHERE deal_status='accepted'")->fetchColumn();
$_pendingProofs   = (int)$_adb->query("SELECT COUNT(*) FROM commissions WHERE proof_path IS NOT NULL AND status='pending'")->fetchColumn()
                  + (int)$_adb->query("SELECT COUNT(*) FROM tender_credit_proofs WHERE status='pending'")->fetchColumn();
$_sidebarRole     = currentRole();
$_isManager       = $_sidebarRole === 'manager';
$_adminName       = currentUser()['name'] ?? ($_isManager ? 'Manager' : 'Admin');
$_adminInitial    = strtoupper(substr($_adminName, 0, 1));
$_activeNav       = $activeNav ?? '';
?>
<?php require_once __DIR__ . "/../../includes/preloader.php"; ?>
<aside class="sidebar" id="sidebar">

  <!-- Logo -->
  <a href="<?= APP_URL . ($_isManager ? '/manager/dashboard.php' : '/admin/dashboard.php') ?>" class="sidebar-logo" style="text-decoration:none;color:inherit;">
    <div class="gd-logo-icon">
      <img src="<?= APP_URL ?>/assets/img/logo.png" alt="GooseDock" style="height:54px;width:auto;display:block;">
    </div>
    <div class="gd-logo-text">
      <div class="gd-logo-brand"><span class="gd-wm-fill">Goose</span><span class="gd-wm-stroke">Dock</span></div><span class="gd-wm-rule"></span>
      <div class="gd-logo-role"><?= $_isManager ? 'Manager Panel' : 'Admin Panel' ?></div>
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

  <div class="sidebar-nav-wrapper">
    <!-- Overview -->
    <span class="sidebar-section-label">Overview</span>
    <ul class="sidebar-nav">
      <li>
        <a href="<?= APP_URL . ($_isManager ? '/manager/dashboard.php' : '/admin/dashboard.php') ?>" class="<?= $_activeNav === 'dashboard' ? 'active' : '' ?>">
          <i data-lucide="layout-dashboard" class="nav-icon"></i>
          <span>Dashboard</span>
        </a>
      </li>
    </ul>

    <!-- Approvals -->
    <span class="sidebar-section-label">Approvals</span>
    <ul class="sidebar-nav">
      <li>
        <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="<?= $_activeNav === 'approve_tenders' ? 'active' : '' ?>">
          <i data-lucide="file-check" class="nav-icon"></i>
          <span>Tender Approvals</span>
          <?php if ($_pendingTenders > 0): ?>
            <span class="nav-badge"><?= $_pendingTenders ?></span>
          <?php endif; ?>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/approve_deals.php" class="<?= $_activeNav === 'deals' ? 'active' : '' ?>">
          <i data-lucide="handshake" class="nav-icon"></i>
          <span>Deals</span>
          <?php if ($_pendingDeals > 0): ?>
            <span class="nav-badge"><?= $_pendingDeals ?></span>
          <?php endif; ?>
        </a>
      </li>
    </ul>

    <!-- Directory (all records) -->
    <span class="sidebar-section-label">Directory</span>
    <ul class="sidebar-nav">
      <li>
        <a href="<?= APP_URL ?>/admin/all_tenders.php" class="<?= $_activeNav === 'all_tenders' ? 'active' : '' ?>">
          <i data-lucide="file-text" class="nav-icon"></i>
          <span>All Tenders</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/all_bids.php" class="<?= $_activeNav === 'all_bids' ? 'active' : '' ?>">
          <i data-lucide="gavel" class="nav-icon"></i>
          <span>All Bids</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/all_clients.php" class="<?= $_activeNav === 'all_clients' ? 'active' : '' ?>">
          <i data-lucide="building-2" class="nav-icon"></i>
          <span>All Clients</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/all_agencies.php" class="<?= $_activeNav === 'all_agencies' ? 'active' : '' ?>">
          <i data-lucide="shield" class="nav-icon"></i>
          <span>All Agencies</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/vendors.php" class="<?= $_activeNav === 'vendors' ? 'active' : '' ?>">
          <i data-lucide="store" class="nav-icon"></i>
          <span>All Vendors</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/vendor_items.php" class="<?= $_activeNav === 'vendor_items' ? 'active' : '' ?>">
          <i data-lucide="boxes" class="nav-icon"></i>
          <span>Vendor Items</span>
        </a>
      </li>
    </ul>

    <!-- Management -->
    <span class="sidebar-section-label">Management</span>
    <ul class="sidebar-nav">
      <li>
        <a href="<?= APP_URL ?>/admin/user_verification.php" class="<?= $_activeNav === 'user_verification' ? 'active' : '' ?>">
          <i data-lucide="user-check" class="nav-icon"></i>
          <span>User Verification</span>
          <?php if ($_pendingUsers > 0): ?>
            <span class="nav-badge"><?= $_pendingUsers ?></span>
          <?php endif; ?>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/users.php" class="<?= $_activeNav === 'users' ? 'active' : '' ?>">
          <i data-lucide="users" class="nav-icon"></i>
          <span>All Users</span>
        </a>
      </li>
      <?php if (!$_isManager): ?>
      <li>
        <a href="<?= APP_URL ?>/admin/payments.php" class="<?= $_activeNav === 'payments' ? 'active' : '' ?>">
          <i data-lucide="indian-rupee" class="nav-icon"></i>
          <span>Payments</span>
        </a>
      </li>
      <?php endif; ?>
      <li>
        <a href="<?= APP_URL ?>/admin/credits.php" class="<?= $_activeNav === 'credits' ? 'active' : '' ?>">
          <i data-lucide="coins" class="nav-icon"></i>
          <span>Bid Credits</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/commissions.php" class="<?= $_activeNav === 'commissions' ? 'active' : '' ?>">
          <i data-lucide="percent" class="nav-icon"></i>
          <span>Commissions</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/upgrade_requests.php" class="<?= $_activeNav === 'upgrade_requests' ? 'active' : '' ?>">
          <i data-lucide="star" class="nav-icon"></i>
          <span>Upgrade Requests</span>
          <?php if ($_pendingUpgrades > 0): ?>
            <span class="nav-badge gold"><?= $_pendingUpgrades ?></span>
          <?php endif; ?>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/client_notifications.php" class="<?= $_activeNav === 'client_notifications' ? 'active' : '' ?>">
          <i data-lucide="bell-ring" class="nav-icon"></i>
          <span>Client Notifications</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/manage_status.php" class="<?= $_activeNav === 'manage_status' ? 'active' : '' ?>">
          <i data-lucide="megaphone" class="nav-icon"></i>
          <span>Manage Status</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/blogs.php" class="<?= $_activeNav === 'blogs' ? 'active' : '' ?>">
          <i data-lucide="newspaper" class="nav-icon"></i>
          <span>Blogs &amp; Articles</span>
        </a>
      </li>
      <li>
        <a href="<?= APP_URL ?>/admin/activity_logs.php" class="<?= $_activeNav === 'activity_logs' ? 'active' : '' ?>">
          <i data-lucide="activity" class="nav-icon"></i>
          <span>Activity Logs</span>
        </a>
      </li>
    </ul>
  </div>

  <!-- Footer -->
  <div class="sidebar-footer">
    <div class="user-pill" style="margin-bottom:var(--space-2);">
      <div class="user-avatar"><?= e($_adminInitial) ?></div>
      <div class="user-info">
        <div class="user-name"><?= e($_adminName) ?></div>
        <div class="user-role"><?= $_isManager ? 'Manager' : 'Administrator' ?></div>
      </div>
    </div>
    <a href="<?= APP_URL . ($_isManager ? '/manager/profile.php' : '/admin/edit_profile.php') ?>"
       style="display:flex;align-items:center;gap:8px;padding:8px 10px;background:rgba(44,106,84,.07);border:1px solid rgba(44,106,84,.18);color:rgba(26,20,20,.65);font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:700;text-decoration:none;transition:background .14s,color .14s;<?= $_activeNav === 'edit_profile' ? 'background:rgba(44,106,84,.15);color:#2c6a54;border-color:rgba(44,106,84,.3);' : '' ?>">
      <i data-lucide="user-circle-2" style="width:14px;height:14px;flex-shrink:0;color:#2c6a54;"></i>
      My Profile &amp; Security
    </a>
  </div>

</aside>

<!-- Mobile overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<script>
/* Sidebar toggle — works on desktop (collapse) and mobile (slide-in).
   Embedded here so every page that includes sidebar.php gets it without needing main.js. */
(function () {
  function init() {
    var toggleBtn = document.getElementById('sidebarToggle');
    var sidebar   = document.getElementById('sidebar') || document.querySelector('.sidebar');
    var overlay   = document.getElementById('sidebarOverlay') || document.querySelector('.sidebar-overlay');
    if (!toggleBtn || !sidebar) return;
    if (toggleBtn.dataset.gdBound) return;
    toggleBtn.dataset.gdBound = '1';

    function isMobile() { return window.matchMedia('(max-width: 1024px)').matches; }

    function openMobile()  { sidebar.classList.add('open');    overlay && overlay.classList.add('open');    document.body.style.overflow = 'hidden'; }
    function closeMobile() { sidebar.classList.remove('open'); overlay && overlay.classList.remove('open'); document.body.style.overflow = ''; }

    function applyPersisted() {
      var saved = localStorage.getItem('gd_sidebar_collapsed') === '1';
      if (saved && !isMobile()) document.body.classList.add('sidebar-collapsed');
      else document.body.classList.remove('sidebar-collapsed');
    }
    applyPersisted();

    toggleBtn.addEventListener('click', function () {
      if (isMobile()) {
        sidebar.classList.contains('open') ? closeMobile() : openMobile();
      } else {
        var collapsed = document.body.classList.toggle('sidebar-collapsed');
        localStorage.setItem('gd_sidebar_collapsed', collapsed ? '1' : '0');
      }
    });

    if (overlay) overlay.addEventListener('click', closeMobile);
    window.addEventListener('resize', applyPersisted);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
</script>

