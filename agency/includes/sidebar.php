<?php
/**
 * SecureBid Agency — Sidebar component.
 * Requires: $activeNav, auth loaded, DB available.
 */
require_once __DIR__ . '/../../config/notif_count.php';

$_user      = currentUser();
$_userName  = $_user['name']      ?? 'Agency';
$_userPlan  = $_user['plan_type'] ?? 'normal';
$_initial   = strtoupper(substr($_userName, 0, 1));
$_activeNav = $activeNav ?? '';
?>
<aside class="sidebar" id="sidebar">

  <!-- Logo -->
  <div class="sidebar-logo">
    <div class="logo-mark">
      <i data-lucide="shield" style="width:18px;height:18px;"></i>
    </div>
    <div class="logo-text">Secure<span>Bid</span>
      <div style="font-size:10px;font-weight:500;color:var(--gray-400);margin-top:1px;">Agency Portal</div>
    </div>
  </div>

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
    <li>
      <a href="<?= APP_URL ?>/agency/analytics.php" class="<?= $_activeNav === 'analytics' ? 'active' : '' ?>">
        <i data-lucide="bar-chart-2" class="nav-icon"></i>
        <span>Analytics</span>
      </a>
    </li>
    <?php if ($_userPlan !== 'premium'): ?>
    <li>
      <a href="<?= APP_URL ?>/upgrade.php" class="<?= $_activeNav === 'upgrade' ? 'active' : '' ?>">
        <i data-lucide="star" class="nav-icon" style="color:var(--warning);"></i>
        <span style="color:var(--warning);">Upgrade to Premium</span>
      </a>
    </li>
    <?php endif; ?>
  </ul>

  <!-- Footer -->
  <div class="sidebar-footer">
    <div class="user-pill" style="margin-bottom:var(--space-2);">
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
