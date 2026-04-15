<?php
/**
 * SecureBid — Public Page Header
 * Set $pageTitle, $pageDesc, $activeNav before including.
 */
$pageTitle ??= APP_NAME . ' — Anonymous Security Tender Platform';
$pageDesc  ??= 'India\'s first anonymous security services tender & bidding platform. Post tenders, bid anonymously, identities revealed only after deal is sealed.';
$activeNav ??= '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= htmlspecialchars($pageDesc, ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>

  <!-- Lucide Icons -->
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>

  <!-- Global Design System -->
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">

  <?php if (!empty($extraCss)): ?>
  <style><?= $extraCss ?></style>
  <?php endif; ?>
</head>
<body class="public-wrapper">

<!-- ── Public Navbar ──────────────────────────────────────── -->
<nav class="navbar">
  <div class="navbar-inner">

    <!-- Brand -->
    <a href="<?= APP_URL ?>/home.php" class="navbar-brand">
      <div class="sidebar-logo-mark" style="width:32px;height:32px;background:linear-gradient(135deg,var(--primary),var(--secondary));border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;color:#fff;font-family:var(--font-display);font-weight:800;font-size:var(--text-sm);flex-shrink:0;">S</div>
      <span style="font-family:var(--font-display);font-weight:800;font-size:var(--text-base);color:var(--primary);">Secure<span style="color:var(--secondary);">Bid</span></span>
    </a>

    <!-- Desktop links -->
    <div class="navbar-links" id="navbar-links">
      <a href="<?= APP_URL ?>/home.php"    class="<?= $activeNav === 'home'    ? 'active' : '' ?>">Home</a>
      <a href="<?= APP_URL ?>/about.php"   class="<?= $activeNav === 'about'   ? 'active' : '' ?>">About</a>
      <a href="<?= APP_URL ?>/pricing.php" class="<?= $activeNav === 'pricing' ? 'active' : '' ?>">Pricing</a>
      <a href="<?= APP_URL ?>/contact.php" class="<?= $activeNav === 'contact' ? 'active' : '' ?>">Contact</a>
    </div>

    <!-- CTA -->
    <div class="navbar-actions">
      <a href="<?= APP_URL ?>/index.php"    class="btn btn-ghost btn-sm">Login</a>
      <a href="<?= APP_URL ?>/register.php" class="btn btn-primary btn-sm">Get Started</a>
      <!-- Mobile toggle -->
      <button class="mobile-menu-btn" id="mobileNavToggle" aria-label="Open menu" style="display:none;">
        <i data-lucide="menu"></i>
      </button>
    </div>

  </div>
</nav>

<!-- Mobile nav drawer -->
<div id="mobileNavDrawer" style="display:none;position:fixed;inset:0;z-index:200;background:rgba(15,23,42,.5);">
  <div style="position:absolute;right:0;top:0;bottom:0;width:280px;background:var(--white);display:flex;flex-direction:column;padding:var(--space-6);overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-6);">
      <span style="font-family:var(--font-display);font-weight:800;font-size:var(--text-lg);color:var(--primary);">Secure<span style="color:var(--secondary);">Bid</span></span>
      <button id="mobileNavClose" style="background:none;border:none;cursor:pointer;color:var(--gray-500);">
        <i data-lucide="x"></i>
      </button>
    </div>
    <nav style="display:flex;flex-direction:column;gap:var(--space-1);">
      <a href="<?= APP_URL ?>/home.php"    style="padding:var(--space-3) var(--space-4);border-radius:var(--radius-md);font-weight:500;color:var(--gray-700);display:flex;align-items:center;gap:var(--space-3);"><i data-lucide="home" style="width:18px;height:18px;"></i>Home</a>
      <a href="<?= APP_URL ?>/about.php"   style="padding:var(--space-3) var(--space-4);border-radius:var(--radius-md);font-weight:500;color:var(--gray-700);display:flex;align-items:center;gap:var(--space-3);"><i data-lucide="info" style="width:18px;height:18px;"></i>About</a>
      <a href="<?= APP_URL ?>/pricing.php" style="padding:var(--space-3) var(--space-4);border-radius:var(--radius-md);font-weight:500;color:var(--gray-700);display:flex;align-items:center;gap:var(--space-3);"><i data-lucide="tag" style="width:18px;height:18px;"></i>Pricing</a>
      <a href="<?= APP_URL ?>/contact.php" style="padding:var(--space-3) var(--space-4);border-radius:var(--radius-md);font-weight:500;color:var(--gray-700);display:flex;align-items:center;gap:var(--space-3);"><i data-lucide="mail" style="width:18px;height:18px;"></i>Contact</a>
    </nav>
    <div style="margin-top:auto;display:flex;flex-direction:column;gap:var(--space-3);padding-top:var(--space-6);border-top:var(--border);">
      <a href="<?= APP_URL ?>/index.php"    class="btn btn-outline w-full">Login</a>
      <a href="<?= APP_URL ?>/register.php" class="btn btn-primary w-full">Get Started</a>
    </div>
  </div>
</div>

<script>
(function(){
  var btn     = document.getElementById('mobileNavToggle');
  var drawer  = document.getElementById('mobileNavDrawer');
  var closeBtn= document.getElementById('mobileNavClose');
  if (!btn || !drawer) return;

  // Show toggle on mobile
  if (window.innerWidth <= 768) btn.style.display = 'flex';
  window.addEventListener('resize', function(){ btn.style.display = window.innerWidth <= 768 ? 'flex' : 'none'; });

  function open(){ drawer.style.display = 'flex'; document.body.style.overflow='hidden'; if(typeof lucide!=='undefined')lucide.createIcons(); }
  function close(){ drawer.style.display = 'none'; document.body.style.overflow=''; }

  btn.addEventListener('click', open);
  if(closeBtn) closeBtn.addEventListener('click', close);
  drawer.addEventListener('click', function(e){ if(e.target===drawer) close(); });
  document.addEventListener('keydown', function(e){ if(e.key==='Escape') close(); });
})();
</script>
