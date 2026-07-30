<?php
/**
 * Shared layout helpers for public profile pages.
 * Include via: require_once __DIR__ . '/_shared.php';
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/public_ids.php';
require_once __DIR__ . '/../config/auth.php';
if (function_exists('isLoggedIn') && isLoggedIn() && !function_exists('getNotifCount')) {
    @require_once __DIR__ . '/../config/notif_count.php';
}
if (!function_exists('e')) {
    function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

function profileHeader(string $title): void
{
    $pageTitle = $title . ' — GooseDock';
    $pageDesc  = 'Verified profile on GooseDock — India\'s anonymous security services marketplace.';
    $activeNav = '';

    /* If a logged-in user is viewing, render the internal dashboard layout (sidebar + topbar). */
    $loggedIn = function_exists('isLoggedIn') && isLoggedIn();
    $role     = $loggedIn ? currentRole() : null;
    $sidebar  = null;
    if ($role === 'client')      $sidebar = __DIR__ . '/../client/includes/sidebar.php';
    elseif ($role === 'agency')  $sidebar = __DIR__ . '/../agency/includes/sidebar.php';
    elseif ($role === 'vendor')  $sidebar = __DIR__ . '/../vendor/includes/sidebar.php';
    elseif ($role === 'admin')   $sidebar = __DIR__ . '/../admin/includes/sidebar.php';
    $useShell = $sidebar && file_exists($sidebar);
    $GLOBALS['__profile_use_shell'] = $useShell;

    if ($useShell) {
        $notifCount = isset($notifCount) ? $notifCount : 0;
        ?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?></title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
</head><body>
<div class="app-shell">
<?php require $sidebar; ?>
<div class="main-content">
<header class="topbar">
  <div class="topbar-left">
    <button class="topbar-toggle" id="sidebarToggle"><i data-lucide="menu" style="width:20px;height:20px;"></i></button>
    <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
    <div class="gd-topbar-head">
      <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Public Profile</div>
      <h1 class="gd-topbar-title"><?= e($title) ?></h1>
    </div>
  </div>
  <div class="topbar-right">
    <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn"><i data-lucide="bell" style="width:20px;height:20px;"></i></a>
    <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>
<div class="page-content">
<?php
    } else {
        require __DIR__ . '/../includes/header.php';
    }
    ?>
<style>
  .gp-shell{<?= $useShell ? 'max-width:none;padding:0' : 'max-width:960px;margin:0 auto;padding:40px 20px 80px' ?>}
  .gp-back{display:inline-flex;align-items:center;gap:6px;font-size:.78rem;font-weight:700;color:rgba(26,20,20,.55);text-decoration:none;margin-bottom:20px;text-transform:uppercase;letter-spacing:.8px}
  .gp-back:hover{color:#2c6a54}
  .gp-hero{background:#fff;border:1px solid rgba(26,20,20,.1);border-radius:0;padding:24px 28px;box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);position:relative;overflow:hidden;margin-bottom:20px}
  .gp-hero::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#2c6a54 0%,#2c6a54 60%,#c0654a 60%,#c0654a 100%)}
  .gp-hero-pid{position:absolute;top:16px;right:20px;display:inline-flex;align-items:center;gap:6px;background:rgba(192,101,74,.1);border:1px solid rgba(192,101,74,.35);color:#c0654a;padding:5px 11px;font-family:'Inter',monospace;font-size:.7rem;font-weight:700;letter-spacing:.6px;border-radius:0;text-transform:uppercase}
  .gp-hero-pid svg{width:11px;height:11px}
  .gp-eyebrow{font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:#c0654a;margin-bottom:10px}
  .gp-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:2rem;font-weight:900;color:#2c6a54;letter-spacing:-.6px;margin:0 0 8px}
  .gp-meta{display:flex;flex-wrap:wrap;gap:14px;font-size:.84rem;color:rgba(26,20,20,.7);font-weight:500}
  .gp-meta span{display:inline-flex;align-items:center;gap:5px}
  .gp-meta svg{width:13px;height:13px;color:#c0654a}

  .gp-grid{display:grid;grid-template-columns:2fr 1fr;gap:22px}
  @media(max-width:720px){.gp-grid{grid-template-columns:1fr}}
  .gp-panel{background:#fff;border:1px solid rgba(26,20,20,.1);border-radius:0;padding:0;box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);transition:transform .2s,box-shadow .2s,border-color .2s;overflow:hidden}
  .gp-panel:hover{transform:translateY(-1px);border-color:rgba(192,101,74,.22);box-shadow:0 6px 14px rgba(44,106,84,.08)}
  .gp-panel-head{font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#FAF9F5;margin:0 0 0;padding:11px 22px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:2px solid #c0654a;display:flex;align-items:center;gap:8px}
  .gp-panel-head svg,.gp-panel-head i{width:14px !important;height:14px !important;color:#FFD79E !important;stroke:#FFD79E !important;flex-shrink:0;filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.25))}
  .gp-panel > *:not(.gp-panel-head){padding:18px 22px}
  .gp-panel > .gp-kv{padding:18px 22px}
  .gp-panel-head svg{width:15px;height:15px;color:#c0654a}
  .gp-kv{display:grid;grid-template-columns:auto 1fr;gap:12px 20px;font-size:.88rem}
  .gp-kv dt{color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.7rem;text-transform:uppercase;letter-spacing:1.1px;align-self:center}
  .gp-kv dd{margin:0;color:#1a1414;font-weight:600;align-self:center}
  .gp-kv dd a{transition:opacity .2s}
  .gp-kv dd a:hover{opacity:.7}

  .gp-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px;margin-top:14px}
  .gp-stat{background:rgba(44,106,84,.04);border-left:3px solid #2c6a54;padding:12px 14px}
  .gp-stat strong{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:1.6rem;font-weight:800;color:#2c6a54;line-height:1}
  .gp-stat span{font-size:.64rem;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:rgba(26,20,20,.55);margin-top:4px;display:block}

  .gp-chip{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;background:rgba(192,101,74,.1);border:1px solid rgba(192,101,74,.3);color:#c0654a;font-size:.7rem;font-weight:700;border-radius:4px;letter-spacing:.3px}
  .gp-locked{background:linear-gradient(135deg,rgba(192,101,74,.08),rgba(44,106,84,.04));border:1px dashed rgba(26,20,20,.2);padding:30px;text-align:center;border-radius:0}
  .gp-locked i{color:#c0654a;width:28px;height:28px;margin-bottom:10px}
  .gp-locked-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;color:#2c6a54;margin-bottom:6px}
  .gp-locked-sub{font-size:.82rem;color:rgba(26,20,20,.65);max-width:440px;margin:0 auto}

  /* ── Mobile (≤768px) — public profile pages ─────────────── */
  @media(max-width:768px){
    .gp-shell{padding:24px 14px 60px}
    .gp-back{font-size:.7rem;margin-bottom:14px}
    .gp-hero{padding:18px 18px 20px;margin-bottom:16px;border-left-width:3px}
    .gp-hero-pid{
      position:static !important;
      display:inline-flex;
      margin-bottom:10px;
      font-size:.66rem;
      padding:4px 10px;
    }
    .gp-eyebrow{font-size:.55rem;letter-spacing:1.4px;margin-bottom:6px}
    .gp-name{font-size:1.35rem;letter-spacing:-.4px;line-height:1.2;margin-bottom:6px}
    .gp-meta{gap:8px 12px;font-size:.76rem}
    .gp-meta svg{width:11px;height:11px}

    .gp-panel{padding:16px 16px;margin-bottom:14px}
    .gp-panel-head{font-size:.62rem;letter-spacing:1.2px;margin-bottom:12px}
    .gp-kv{grid-template-columns:1fr;gap:6px 0}
    .gp-kv dt{font-size:.6rem;letter-spacing:.6px;margin-top:8px}
    .gp-kv dt:first-child{margin-top:0}
    .gp-kv dd{font-size:.84rem}

    .gp-stats{grid-template-columns:repeat(2,1fr);gap:8px;margin-top:10px}
    .gp-stat{padding:10px 12px}
    .gp-stat strong{font-size:1.25rem}
    .gp-stat span{font-size:.55rem;letter-spacing:.7px}

    .gp-locked{padding:24px 18px}
    .gp-locked-title{font-size:.9rem}
    .gp-locked-sub{font-size:.76rem}
  }
  @media(max-width:480px){
    .gp-name{font-size:1.2rem}
  }
</style>
<div class="gp-shell">
<?php
$_backHref  = APP_URL . '/index.php';
$_backLabel = 'Back to GooseDock';
if ($useShell) {
    if ($role === 'agency')      { $_backHref = APP_URL . '/agency/dashboard.php';  $_backLabel = 'Back to Dashboard'; }
    elseif ($role === 'client')  { $_backHref = APP_URL . '/client/dashboard.php';  $_backLabel = 'Back to Dashboard'; }
    elseif ($role === 'vendor')  { $_backHref = APP_URL . '/vendor/dashboard.php';  $_backLabel = 'Back to Dashboard'; }
    elseif ($role === 'admin')   { $_backHref = APP_URL . '/admin/dashboard.php';   $_backLabel = 'Back to Dashboard'; }
}
?>
<a href="<?= e($_backHref) ?>" class="gp-back"><i data-lucide="arrow-left"></i> <?= e($_backLabel) ?></a>
<?php
}

function profileFooter(): void
{
    $useShell = !empty($GLOBALS['__profile_use_shell']);
    ?>
</div>
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
<?php
    if ($useShell) {
        ?>
</div><!-- /page-content -->
</div><!-- /main-content -->
</div><!-- /app-shell -->
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body></html>
        <?php
    } else {
        require __DIR__ . '/../includes/footer.php';
    }
}

/** Render the 16-char pid chip at the top-right of hero. */
function renderPidBadge(string $pid): string
{
    $fmt = formatPublicId($pid);
    return '<span class="gp-hero-pid"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 10h10M7 14h6"/></svg> ' . e($fmt) . '</span>';
}

