<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin');

$db        = getDB();
$uid       = currentUserId();
$adminUser = currentUser();
$flash     = getFlash();
$activeNav = 'edit_profile';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile — Admin — GooseDock</title>
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    body { background: #FAF9F5; }
    .adp-shell {
      max-width: 640px;
      margin: 0 auto;
      padding: 28px 22px 80px;
    }
    .adp-page-head {
      display: flex; align-items: flex-start; justify-content: space-between;
      gap: 16px; flex-wrap: wrap;
      margin-bottom: 24px;
    }
    .adp-eyebrow {
      display: flex; align-items: center; gap: 6px;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .6rem; font-weight: 800; letter-spacing: 1.6px;
      text-transform: uppercase; color: #2c6a54;
      margin-bottom: 6px;
    }
    .adp-eyebrow-dot {
      width: 6px; height: 6px;
      background: #2c6a54; border-radius: 50%;
      animation: adpPulse 2s ease-in-out infinite;
    }
    @keyframes adpPulse { 0%,100%{opacity:1} 50%{opacity:.3} }
    .adp-title {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 1.3rem; font-weight: 900; color: #1a1414;
      letter-spacing: -.4px; margin: 0 0 4px;
    }
    .adp-subtitle {
      font-family: 'Inter', sans-serif;
      font-size: .78rem; color: rgba(26,20,20,.5); margin: 0;
    }
    .adp-card {
      background: #fff;
      border: 1px solid rgba(44,106,84,.12);
      border-top: 3px solid rgba(44,106,84,.35);
      padding: 20px 22px;
      box-shadow: 0 2px 8px rgba(44,106,84,.06);
      margin-bottom: 14px;
    }
    .adp-card-head {
      display: flex; align-items: center; gap: 8px;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .64rem; font-weight: 800; letter-spacing: 1.4px;
      text-transform: uppercase; color: rgba(26,20,20,.55);
      border-bottom: 1px solid rgba(26,20,20,.08);
      padding-bottom: 12px; margin-bottom: 16px;
    }
    .adp-card-head i { width: 14px; height: 14px; color: #2c6a54; flex-shrink: 0; }
    .adp-info-row {
      display: flex; align-items: center; gap: 12px;
      padding: 10px 0;
      border-bottom: 1px solid rgba(26,20,20,.06);
    }
    .adp-info-row:last-child { border-bottom: none; padding-bottom: 0; }
    .adp-info-icon {
      width: 32px; height: 32px; flex-shrink: 0;
      display: flex; align-items: center; justify-content: center;
      background: rgba(44,106,84,.07);
      border: 1px solid rgba(44,106,84,.12);
    }
    .adp-info-icon i { width: 14px; height: 14px; color: #2c6a54; }
    .adp-info-body { flex: 1; min-width: 0; }
    .adp-info-label {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .62rem; font-weight: 700; letter-spacing: .7px;
      text-transform: uppercase; color: rgba(26,20,20,.4);
      margin-bottom: 2px;
    }
    .adp-info-value {
      font-family: 'Inter', sans-serif;
      font-size: .86rem; font-weight: 500; color: #1a1414;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .adp-role-badge {
      display: inline-flex; align-items: center; gap: 5px;
      padding: 4px 10px;
      background: rgba(192,101,74,.1); border: 1px solid rgba(192,101,74,.3);
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .58rem; font-weight: 900; letter-spacing: 1.2px;
      text-transform: uppercase; color: #c0654a;
    }
    .adp-security-row {
      display: flex; align-items: center;
      justify-content: space-between; gap: 16px; flex-wrap: wrap;
    }
    .adp-security-desc > strong {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .88rem; font-weight: 700; color: #1a1414;
      display: block; margin-bottom: 4px;
    }
    .adp-security-desc > span {
      font-family: 'Inter', sans-serif;
      font-size: .76rem; color: rgba(26,20,20,.5); line-height: 1.5;
    }
    @media (max-width: 560px) {
      .adp-shell { padding: 16px 14px 60px; }
      .adp-title { font-size: 1.1rem; }
      .adp-security-row { flex-direction: column; align-items: flex-start; }
    }
  </style>
</head>
<body>
<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>
  <div id="sidebarOverlay" class="sidebar-overlay"></div>

  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="topbar-title">My Profile</div>
          <div class="topbar-sub">Account information &amp; security settings</div>
        </div>
      </div>
      <div class="topbar-right">
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <div class="adp-shell">

        <?php if ($flash): ?>
          <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom:16px;">
            <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:15px;height:15px;flex-shrink:0;"></i>
            <?= e($flash['message']) ?>
          </div>
        <?php endif; ?>

        <!-- Page heading -->
        <div class="adp-page-head">
          <div>
            <div class="adp-eyebrow"><span class="adp-eyebrow-dot"></span> Admin Panel</div>
            <h2 class="adp-title"><?= e($adminUser['name'] ?? 'Administrator') ?></h2>
            <p class="adp-subtitle">Manage your account credentials and security settings.</p>
          </div>
        </div>

        <!-- Account Information -->
        <div class="adp-card">
          <div class="adp-card-head">
            <i data-lucide="user-circle-2"></i> Account Information
          </div>

          <div class="adp-info-row">
            <div class="adp-info-icon"><i data-lucide="user"></i></div>
            <div class="adp-info-body">
              <div class="adp-info-label">Full Name</div>
              <div class="adp-info-value"><?= e($adminUser['name'] ?? '—') ?></div>
            </div>
          </div>

          <div class="adp-info-row">
            <div class="adp-info-icon"><i data-lucide="mail"></i></div>
            <div class="adp-info-body">
              <div class="adp-info-label">Email Address</div>
              <div class="adp-info-value"><?= e($adminUser['email'] ?? '—') ?></div>
            </div>
          </div>

          <div class="adp-info-row">
            <div class="adp-info-icon"><i data-lucide="shield"></i></div>
            <div class="adp-info-body">
              <div class="adp-info-label">Role</div>
              <div class="adp-info-value">
                <span class="adp-role-badge"><i data-lucide="shield-check"></i> Administrator</span>
              </div>
            </div>
          </div>

          <?php
            $memberRow = $db->prepare("SELECT created_at FROM users WHERE id = ?");
            $memberRow->execute([$uid]);
            $memberSince = $memberRow->fetchColumn();
          ?>
          <?php if ($memberSince): ?>
          <div class="adp-info-row">
            <div class="adp-info-icon"><i data-lucide="calendar"></i></div>
            <div class="adp-info-body">
              <div class="adp-info-label">Member Since</div>
              <div class="adp-info-value"><?= e(date('d M Y', strtotime($memberSince))) ?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- Security -->
        <div class="adp-card">
          <div class="adp-card-head">
            <i data-lucide="shield-check"></i> Security
          </div>
          <div class="adp-security-row">
            <div class="adp-security-desc">
              <strong>Password</strong>
              <span>Keep your admin account secure by using a strong, unique password.</span>
            </div>
            <button type="button" class="cp-trigger-btn" onclick="cpOpenModal()">
              <i data-lucide="lock-keyhole"></i> Change Password
            </button>
          </div>
        </div>

      </div>
    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script>
  if (typeof lucide !== 'undefined') lucide.createIcons();
  document.getElementById('sidebarToggle')?.addEventListener('click', function () {
    document.getElementById('sidebar')?.classList.toggle('open');
    document.getElementById('sidebarOverlay')?.classList.toggle('visible');
  });
  document.getElementById('sidebarOverlay')?.addEventListener('click', function () {
    document.getElementById('sidebar')?.classList.remove('open');
    this.classList.remove('visible');
  });
</script>
<?php require __DIR__ . '/../includes/change_password_modal.php'; ?>
</body>
</html>
