<?php
/**
 * SecureBid Admin — Sidebar component.
 * Requires: $activeNav (string), auth loaded, DB available.
 */
$_adb             = getDB();
$_pendingTenders  = (int)$_adb->query("SELECT COUNT(*) FROM tenders WHERE status='pending'")->fetchColumn();
$_pendingUsers    = (int)$_adb->query("SELECT COUNT(*) FROM users WHERE verified=0 AND role!='admin'")->fetchColumn();
$_pendingUpgrades = (int)$_adb->query("SELECT COUNT(*) FROM upgrade_requests WHERE status='pending'")->fetchColumn();
$_pendingDeals    = (int)$_adb->query("SELECT COUNT(*) FROM accepted_deals WHERE admin_approved=0")->fetchColumn();
$_adminName       = currentUser()['name'] ?? 'Admin';
$_adminInitial    = strtoupper(substr($_adminName, 0, 1));
$_activeNav       = $activeNav ?? '';
?>
<aside class="sidebar" id="sidebar">

  <!-- Logo -->
  <div class="sidebar-logo">
    <div class="logo-mark">
      <i data-lucide="shield" style="width:18px;height:18px;"></i>
    </div>
    <div class="logo-text">Secure<span>Bid</span>
      <div style="font-size:10px;font-weight:500;color:var(--gray-400);margin-top:1px;">Admin Panel</div>
    </div>
  </div>

  <!-- Overview -->
  <span class="sidebar-section-label">Overview</span>
  <ul class="sidebar-nav">
    <li>
      <a href="<?= APP_URL ?>/admin/dashboard.php" class="<?= $_activeNav === 'dashboard' ? 'active' : '' ?>">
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
      <a href="<?= APP_URL ?>/admin/approve_deals.php" class="<?= $_activeNav === 'approve_deals' ? 'active' : '' ?>">
        <i data-lucide="handshake" class="nav-icon"></i>
        <span>Deal Approvals</span>
        <?php if ($_pendingDeals > 0): ?>
          <span class="nav-badge"><?= $_pendingDeals ?></span>
        <?php endif; ?>
      </a>
    </li>
  </ul>

  <!-- Management -->
  <span class="sidebar-section-label">Management</span>
  <ul class="sidebar-nav">
    <li>
      <a href="<?= APP_URL ?>/admin/users.php" class="<?= $_activeNav === 'users' ? 'active' : '' ?>">
        <i data-lucide="users" class="nav-icon"></i>
        <span>Users</span>
        <?php if ($_pendingUsers > 0): ?>
          <span class="nav-badge"><?= $_pendingUsers ?></span>
        <?php endif; ?>
      </a>
    </li>
    <li>
      <a href="<?= APP_URL ?>/admin/commissions.php" class="<?= $_activeNav === 'commissions' ? 'active' : '' ?>">
        <i data-lucide="indian-rupee" class="nav-icon"></i>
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
  </ul>

  <!-- Footer -->
  <div class="sidebar-footer">
    <div class="user-pill" style="margin-bottom:var(--space-2);">
      <div class="user-avatar"><?= e($_adminInitial) ?></div>
      <div class="user-info">
        <div class="user-name"><?= e($_adminName) ?></div>
        <div class="user-role">Administrator</div>
      </div>
    </div>
    <form method="POST" action="<?= APP_URL ?>/api/auth.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="logout">
      <button type="submit" style="width:100%;display:flex;align-items:center;gap:var(--space-3);padding:var(--space-2) var(--space-3);border-radius:var(--radius-md);background:none;border:none;cursor:pointer;font-family:var(--font-body);font-size:var(--text-sm);font-weight:500;color:var(--danger);transition:background var(--transition-fast);" onmouseover="this.style.background='var(--danger-light)'" onmouseout="this.style.background='none'">
        <i data-lucide="log-out" style="width:16px;height:16px;"></i>
        <span>Logout</span>
      </button>
    </form>
  </div>

</aside>

<!-- Mobile overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
