<?php
/**
 * GooseDock — Public Page Header (Editorial / matches home.php)
 * Set $pageTitle, $pageDesc, $activeNav, $extraCss before including.
 */
$pageTitle ??= 'GooseDock — India\'s Security Services Marketplace';
$pageDesc  ??= 'India\'s first anonymous security services marketplace. Post requirements, receive bids from PSARA-verified agencies.';
$activeNav ??= '';

if (!function_exists('isLoggedIn')) {
    require_once __DIR__ . '/../config/auth.php';
}
$isAgency = isLoggedIn() && (currentUser()['role'] ?? '') === 'agency';
$isClient = isLoggedIn() && (currentUser()['role'] ?? '') === 'client';
?>
<!DOCTYPE html>
<html lang="en" class="gd-loading">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= htmlspecialchars($pageDesc, ENT_QUOTES, 'UTF-8') ?>">
  <!-- Google Search Console / Business verification -->
  <meta name="google-site-verification" content="xO21sPAxtRNa1SAz2FbvotDDCyvtwP2Lk9PIq06Wdwg">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>

  <!-- ═══ FOUC GUARD ═══ Hide content until CSS + fonts are ready, then fade in -->
  <style id="gd-fouc-guard">
    html.gd-loading body { opacity: 0; }
    html.gd-ready   body { opacity: 1; transition: opacity .22s ease-out; }
    /* Always-visible: page background — prevents white flash on white→cream nav */
    html { background: #FAF9F5; }
  </style>
  <script>
    /* Mark page ready as soon as initial DOM is parsed AND main stylesheet has loaded.
       This prevents the brief unstyled flash when navigating between pages. */
    (function(){
      var ROOT = document.documentElement;
      function ready(){ ROOT.classList.remove('gd-loading'); ROOT.classList.add('gd-ready'); }
      // Hard cap: never hold the page hidden for more than 600ms
      var safety = setTimeout(ready, 600);
      function flip(){ clearTimeout(safety); ready(); }
      // Show as soon as fonts are ready (or DOMContentLoaded if API unsupported)
      if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
        document.fonts.ready.then(flip);
      }
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', flip, { once: true });
      } else {
        flip();
      }
    })();
  </script>

  <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="icon" type="image/png" sizes="192x192" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <link rel="shortcut icon" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <meta name="theme-color" content="#2c6a54">

  <!-- Preconnect + preload critical resources so they arrive before render -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
  <link rel="preload" href="<?= APP_URL ?>/assets/css/gd-theme.css" as="style">
  <link rel="preload" href="<?= APP_URL ?>/assets/img/logo.png" as="image">

  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    /* ══════ Editorial public shell — matches home.php ══════ */
    :root {
      --text:#1a1414; --text2:#3d2e26; --muted:#6b6b6b;
      --bg:#FAF9F5; --bg2:#fffbf2; --bg3:#faf5e8;
      --accent:#2c6a54; --accent2:#c0654a; --gold:#c0654a;
      --border:rgba(26,20,20,.12);
      --radius-sm:0; --font-head:'Plus Jakarta Sans',sans-serif; --font-body:'Inter',sans-serif;
    }
    body { background:#FAF9F5; color:#1a1414; font-family:'Inter',sans-serif; margin:0; }
    body::before {
      content:''; position:fixed; inset:0;
      background-image:radial-gradient(circle,rgba(26,20,20,.05) 1px,transparent 1px);
      background-size:40px 40px; z-index:-1; pointer-events:none; opacity:.5;
    }
  </style>
  <?php if (!empty($extraCss)): ?>
  <style><?= $extraCss ?></style>
  <?php endif; ?>
</head>
<body>

<?php require __DIR__ . '/preloader.php'; ?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
/* ══════ ANNOUNCEMENT MARQUEE — copied verbatim from header.php ══════ */
.ann-bar{position:relative;background:#2c6a54;border-bottom:1px solid rgba(192,101,74,.3);height:36px;overflow:hidden;display:flex;align-items:center;box-shadow:0 4px 12px rgba(0,0,0,.15);transition:height .25s cubic-bezier(.4,0,.2,1),border-width .25s}
.ann-bar::before{content:'';position:absolute;top:0;bottom:0;left:0;width:80px;background:linear-gradient(to left,transparent,#2c6a54);pointer-events:none;z-index:2}
.ann-bar::after{content:'';position:absolute;top:0;bottom:0;right:0;width:80px;background:linear-gradient(to right,transparent,#2c6a54);pointer-events:none;z-index:2}
.ann-track{display:flex;align-items:center;gap:48px;animation:annScroll 50s linear infinite;white-space:nowrap;padding-left:40px;position:relative;z-index:1}
.ann-track:hover{animation-play-state:paused}
@keyframes annScroll{0%{transform:translateX(0)}100%{transform:translateX(-50%)}}
.ann-item{display:inline-flex;align-items:center;gap:12px;font-family:'Inter',sans-serif;font-size:.78rem;color:#ffffff;flex-shrink:0;font-weight:500}
.ann-badge{background:#c0654a;color:#fff;padding:3px 10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;display:inline-flex;align-items:center;gap:5px;box-shadow:0 2px 6px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.22);flex-shrink:0}
.ann-msg{color:#ffffff}
.ann-msg strong{color:#c0654a;font-weight:800}
.ann-msg a{color:#c0654a;font-weight:800;text-decoration:none;border-bottom:1px dashed rgba(192,101,74,.5);padding-bottom:1px;transition:all .2s;margin-left:3px}
.ann-msg a:hover{color:#FAF9F5;border-bottom-color:#FAF9F5}
.ann-sep{display:inline-flex;width:8px;height:8px;background:#c0654a;flex-shrink:0;transform:rotate(45deg);box-shadow:0 0 6px rgba(192,101,74,.4)}

/* ══════ NAVBAR — copied verbatim from header.php ══════ */
.navbar{position:sticky;top:0;z-index:1000;background:rgba(255,250,240,.92);backdrop-filter:blur(24px) saturate(180%);-webkit-backdrop-filter:blur(24px) saturate(180%);border-bottom:1px solid rgba(44,106,84,.14);box-shadow:0 4px 18px rgba(44,106,84,.09),0 1px 3px rgba(0,0,0,.05);font-family:'Inter',sans-serif;transition:box-shadow .25s,background .25s;height:auto !important;min-height:72px}
body.nav-scrolled .navbar{background:rgba(255,250,240,.98);box-shadow:0 8px 32px rgba(44,106,84,.13),0 2px 6px rgba(0,0,0,.07)}
.nav-wrap{max-width:1280px;margin:0 auto;padding:2px 28px;display:flex;align-items:center;gap:18px;height:100%;min-height:72px}
.nav-logo{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.35rem;font-weight:800;color:#1a1414;letter-spacing:-.3px;flex-shrink:0;text-shadow:0 2px 10px rgba(0,0,0,.15);text-decoration:none}
.nav-logo span{color:#2c6a54}
.nav-links{display:flex;gap:6px;list-style:none;margin:0;padding:0;flex:1;justify-content:center;align-items:center}
.nav-links li{display:flex;align-items:center}
.nav-links a{
  color:#3d2e26;font-size:.86rem;font-weight:600;
  padding:0 14px;height:32px;
  display:inline-flex;align-items:center;justify-content:center;
  border-radius:10px;
  transition:all .25s cubic-bezier(.4,0,.2,1);
  position:relative;text-decoration:none;
  border:1px solid transparent;
  box-sizing:border-box;line-height:1;
}
.nav-links a:hover{
  color:#2c6a54;
  background:linear-gradient(180deg,rgba(44,106,84,.13) 0%,rgba(44,106,84,.06) 100%);
  border-color:rgba(44,106,84,.28);
  box-shadow:0 6px 14px rgba(44,106,84,.14),0 2px 4px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.6),inset 0 -1px 0 rgba(44,106,84,.08);
  transform:translateY(-1px);
  letter-spacing:.2px;
}
.nav-links a:active{transform:translateY(0);box-shadow:0 2px 6px rgba(44,106,84,.12),inset 0 1px 2px rgba(44,106,84,.1)}
.nav-links a.active{
  color:#FAF9F5 !important;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%) !important;
  border:1px solid #2c6a54 !important;
  border-bottom:2px solid #c0654a !important;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15) !important;
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  font-weight:800 !important;
  letter-spacing:.3px;
}
.nav-links a.active:hover{
  box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18) !important;
}
.nav-extras{display:flex;align-items:center;gap:10px;flex-shrink:0}
.nav-extras > *{display:inline-flex;align-items:center;justify-content:center}

@media (max-width: 1100px){
  .nav-wrap{padding:10px 20px;gap:14px}
  .nav-links{gap:2px}
  .nav-links a{padding:0 10px;font-size:.78rem;height:30px}
  .nav-status, .nav-notif, .nav-social{width:36px;height:36px}
  .auth-btn{height:36px;font-size:.78rem;padding:0 14px}
}
@media (max-width: 1024px){
  .nav-links{display:none}
  .nav-wrap{padding:10px 16px;gap:10px}
}

.nav-extras{display:flex;align-items:center;gap:8px;flex-shrink:0}
.nav-status, .nav-notif, .nav-social, .auth-btn{
  position:relative;
  display:inline-flex; align-items:center; justify-content:center;
  height:40px;
  background:rgba(44,106,84,.08);
  border:1px solid rgba(44,106,84,.15);
  border-radius:10px;
  color:#2c6a54;
  box-shadow:0 4px 10px rgba(44,106,84,.08);
  transition:all .25s cubic-bezier(.4,0,.2,1);
  text-decoration:none;
  font-family:'Inter',sans-serif;
  box-sizing:border-box;flex-shrink:0;cursor:pointer;
}
.nav-status:hover, .nav-notif:hover, .nav-social:hover, .auth-btn:hover{
  background:rgba(44,106,84,.14);
  border-color:rgba(44,106,84,.28);
  color:#2c6a54;
  box-shadow:0 8px 18px rgba(44,106,84,.18);
  transform:translateY(-1px);
}
.nav-status, .nav-notif, .nav-social{width:40px;padding:0;font-size:1.05rem}
.nav-status i, .nav-notif i, .nav-social i{line-height:1}
.nav-notif-dot{position:absolute;top:6px;right:6px;width:8px;height:8px;background:#dc2626;border-radius:50%;border:1.5px solid #fffbf2;box-shadow:0 0 6px rgba(220,38,38,.6);animation:navNotifPulse 1.6s infinite}
@keyframes navNotifPulse{0%,100%{transform:scale(1);opacity:1}50%{transform:scale(1.2);opacity:.7}}

.auth-wrap{position:relative;flex-shrink:0}
.auth-btn{
  padding:0 16px;
  font-size:.82rem;font-weight:800;
  gap:6px;white-space:nowrap;letter-spacing:.3px;
  color:#FAF9F5 !important;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%) !important;
  background-image:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%) !important;
  border:1px solid #2c6a54 !important;
  border-bottom:2px solid #c0654a !important;
  border-radius:0 !important;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15) !important;
  text-shadow:0 1px 2px rgba(0,0,0,.35);
}
.auth-arrow{font-size:.8rem;transition:transform .25s;margin-left:2px;color:#FAF9F5}
.auth-wrap.open .auth-arrow{transform:rotate(180deg)}
.auth-wrap .auth-btn:hover,
.auth-wrap .auth-btn:focus-visible,
.auth-btn:hover,
.auth-btn:focus-visible{
  color:#FAF9F5 !important;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%) !important;
  background-image:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%) !important;
  border:1px solid #2c6a54 !important;
  border-bottom:2px solid #c0654a !important;
  outline:none;
  transform:translateY(-1px);
  box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18) !important;
}
.auth-wrap.open .auth-btn{
  color:#FAF9F5 !important;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%) !important;
  border:1px solid #2c6a54 !important;
  border-bottom:3px solid #c0654a !important;
  box-shadow:0 6px 14px rgba(44,106,84,.4),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15) !important;
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  transform:translateY(-1px);
}
.auth-btn:active{transform:translateY(0)}

/* ── Auth dropdown — 2 options with subtext + sliding-arrow hover ── */
.auth-menu{
  position:absolute;top:calc(100% + 10px);right:0;
  min-width:240px;
  padding:8px 0;
  background:linear-gradient(180deg,#2c6a54 0%,#235244 100%);
  border:1px solid rgba(192,101,74,.32);
  border-top:3px solid #c0654a;
  box-shadow:0 22px 50px rgba(0,0,0,.45), 0 6px 14px rgba(0,0,0,.25);
  opacity:0;pointer-events:none;transform:translateY(-8px);
  transition:all .22s cubic-bezier(.4,0,.2,1);
  z-index:200;
}
.auth-wrap.open .auth-menu{opacity:1;pointer-events:all;transform:translateY(0)}
/* Each row: text on left, arrow on right, coral edge on hover */
.auth-item{
  display:flex;align-items:center;justify-content:space-between;gap:14px;
  padding:12px 18px;
  color:#FAF9F5;text-decoration:none;
  border-left:3px solid transparent;
  transition:background .2s, border-left-color .2s, padding .2s;
}
.auth-item + .auth-item{border-top:1px solid rgba(192,101,74,.16)}
.auth-item:hover{
  background:rgba(192,101,74,.16);
  border-left-color:#c0654a;
  padding-left:22px;
}
.auth-item-text{display:flex;flex-direction:column;gap:2px;min-width:0}
.auth-item-text strong{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.92rem;font-weight:800;
  color:#FFFEFA;letter-spacing:-.1px;
  display:block;
}
.auth-item-text small{
  font-family:'Inter',sans-serif;
  font-size:.72rem;font-weight:500;
  color:#FFFEFA;
  letter-spacing:.15px;
  display:block;
}
.auth-item-arrow{
  font-family:'Inter',sans-serif;
  font-size:1.1rem;font-weight:600;
  color:rgba(255,254,250,.4);
  transition:transform .25s cubic-bezier(.4,0,.2,1), color .2s;
  flex-shrink:0;
}
.auth-item:hover .auth-item-arrow{
  color:#c0654a;
  transform:translateX(4px);
}
/* Legacy classes — hide so they never interfere */
.auth-item-icon,.auth-divider,.auth-menu-head,.auth-reg-section{display:none !important}

.hamburger{
  display:none;
  width:44px;height:44px;
  background:rgba(255,250,240,.85);
  border:1.5px solid rgba(44,106,84,.2);
  font-size:1.3rem;cursor:pointer;color:#2c6a54;
  padding:0;
  align-items:center;justify-content:center;
  border-radius:6px;line-height:1;
  box-shadow:0 2px 6px rgba(44,106,84,.12);
  transition:background .15s,color .15s,border-color .15s,transform .15s;
  flex-shrink:0;
}
.hamburger:hover, .hamburger:focus-visible{background:#2c6a54;color:#fff;border-color:#2c6a54;outline:none}
.hamburger:active{transform:scale(.96)}
.nav-links.mob-open ~ .hamburger,
body.nav-open .hamburger{background:#2c6a54;color:#fff;border-color:#2c6a54}

@media(max-width:1024px){
  .nav-links{display:none}
  .hamburger{display:block}
  .nav-extras{display:flex !important;align-items:center;gap:6px !important;flex-shrink:0}
  .nav-extras .nav-status,
  .nav-extras .nav-notif,
  .nav-extras .nav-blog{width:36px !important;height:36px !important}
  .nav-extras .gd-story-svg{width:30px !important;height:30px !important}
  .nav-extras .nav-notif svg,
  .nav-extras .nav-blog svg{width:18px !important;height:18px !important}
  .nav-links.mob-open{
    display:flex !important;
    flex-direction:column;
    position:fixed;
    top:120px;left:12px;right:12px;
    background:rgba(255,250,240,.98);
    backdrop-filter:blur(16px);
    -webkit-backdrop-filter:blur(16px);
    border:1px solid rgba(0,0,0,.12);
    border-top:3px solid #c0654a;
    padding:14px;gap:4px;z-index:1100;
    box-shadow:0 20px 50px rgba(0,0,0,.2);
    max-height:calc(100vh - 80px);overflow-y:auto;
  }
  .nav-links.mob-open li{list-style:none}
  .nav-links.mob-open a{
    padding:12px 14px;font-size:.95rem;font-weight:600;
    border-radius:0;border-bottom:1px solid rgba(0,0,0,.06);
  }
  .nav-links.mob-open a:hover,
  .nav-links.mob-open a.active{background:rgba(44,106,84,.08);color:#2c6a54}
}
@media(max-width:640px){
  .nav-wrap{padding:10px 18px;gap:12px}
  .auth-btn{padding:8px 14px;font-size:.66rem}
}
@media(max-width:1024px){
  .nav-wrap{display:flex;align-items:center;justify-content:flex-start;gap:8px;flex-wrap:nowrap}
  .hamburger{order:0 !important;flex-shrink:0;display:flex !important}
  .nav-logo{order:1;flex:1 1 auto;min-width:0}
  .nav-extras{order:2;display:flex !important;flex-shrink:0;margin-left:auto}
  .auth-wrap,.auth-btn{order:3;flex-shrink:0}
}
@media(max-width:640px){
  .nav-wrap{padding:10px 14px !important;gap:6px}
  .nav-extras{gap:5px !important}
  .nav-extras .nav-status,
  .nav-extras .nav-notif,
  .nav-extras .nav-blog{width:34px !important;height:34px !important}
  .nav-extras .gd-story-svg{width:28px !important;height:28px !important}
  .nav-extras .nav-blog{display:none !important}
  .auth-btn{padding:7px 11px !important;font-size:.62rem !important}
}
@media(max-width:480px){
  .nav-wrap{padding:9px 12px !important;gap:6px !important}
  .nav-logo-img{height:44px !important;width:44px !important;min-width:44px !important;min-height:44px !important;padding-right:8px !important}
  .nav-logo-text{font-size:1.05rem !important;letter-spacing:.05em !important}
  .nav-logo{padding-right:6px !important;min-width:0 !important;overflow:hidden}
  .nav-extras .nav-status,
  .nav-extras .nav-notif{width:32px !important;height:32px !important}
  .nav-extras .gd-story-svg{width:26px !important;height:26px !important}
  .auth-btn{padding:6px 9px !important;font-size:.58rem !important}
}
@media(max-width:420px){
  .nav-extras .nav-notif{display:none !important}
  .nav-wrap{gap:4px !important;padding:8px 10px !important}
  .nav-logo-img{height:38px !important;width:38px !important;min-width:38px !important;min-height:38px !important;padding-right:6px !important}
  .nav-logo-text{font-size:.95rem !important;letter-spacing:.04em !important}
}
@media(max-width:360px){.nav-logo-text{display:none !important}}

/* ── 3D Editorial Wordmark — identical to header.php ── */
.nav-logo-img{
  height:48px !important;width:48px !important;
  min-width:48px !important;min-height:48px !important;
  margin-right:0;box-sizing:content-box;
  display:block;flex-shrink:0;object-fit:contain;
  filter:drop-shadow(0 6px 14px rgba(44,106,84,.32)) drop-shadow(0 2px 4px rgba(0,0,0,.12));
  transition:transform .35s cubic-bezier(.4,0,.2,1),filter .35s;
}
.nav-logo:hover .nav-logo-img{
  transform:rotate(-6deg) scale(1.06);
  filter:drop-shadow(0 10px 20px rgba(44,106,84,.42)) drop-shadow(0 3px 6px rgba(192,101,74,.2));
}
.nav-logo-text{
  display:inline-flex;align-items:center;line-height:1;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-weight:900;font-size:1.55rem;
  letter-spacing:.06em;text-transform:uppercase;white-space:nowrap;
  transform:perspective(600px) rotateX(2deg);
  transition:transform .35s cubic-bezier(.4,0,.2,1);
  margin-left:0;
}
.nav-logo:hover .nav-logo-text{transform:perspective(600px) rotateX(0) translateY(-2px)}
.nav-wm-goose{color:#2c6a54;-webkit-text-fill-color:#2c6a54;text-shadow:0 1px 2px rgba(44,106,84,.25)}
.nav-wm-dock{margin-left:.08em;color:#c0654a;-webkit-text-fill-color:#c0654a;text-shadow:0 1px 2px rgba(192,101,74,.3)}
@media (max-width: 768px){
  .nav-logo-img{height:64px !important;width:64px !important;min-width:64px !important;min-height:64px !important;padding-right:15px !important}
  .nav-logo-text{font-size:1.4rem !important;letter-spacing:.12em}
}
@media (max-width: 480px){
  .nav-logo-img{height:52px !important;width:52px !important;min-width:52px !important;min-height:52px !important;padding-right:15px !important}
  .nav-logo-text{font-size:1.1rem !important;letter-spacing:.08em}
}
@media (max-width: 360px){
  .nav-logo-img{height:44px !important;width:44px !important;min-width:44px !important;min-height:44px !important;padding-right:15px !important}
  .nav-logo-text{font-size:.9rem !important;letter-spacing:.05em}
}
@media (prefers-reduced-motion: reduce){
  .nav-logo-img,.nav-logo-text,.nav-logo:hover .nav-logo-img,.nav-logo:hover .nav-logo-text{transition:none;transform:none}
}

/* ── Round flat navbar icons — identical to header.php (line 640+) ── */
.nav-status, .nav-notif{
  border-radius:50% !important;
  background:#FFFEFA !important;
  background-image:none !important;
  border:1.5px solid rgba(44,106,84,.18) !important;
  color:#2c6a54 !important;
  box-shadow:none !important;
  transition:all .3s cubic-bezier(.34,1.56,.64,1) !important;
}
.nav-status:hover, .nav-notif:hover{
  background:#2c6a54 !important;
  border-color:#c0654a !important;
  color:#FFF7F1 !important;
  transform:translateY(-2px) scale(1.08) rotate(-4deg);
  box-shadow:0 0 0 3px rgba(192,101,74,.22),0 8px 18px rgba(44,106,84,.32),0 4px 8px rgba(0,0,0,.08) !important;
}
.nav-status:hover svg, .nav-notif:hover svg{stroke:#FFF7F1 !important;color:#FFF7F1 !important}
.nav-status:active, .nav-notif:active{transform:translateY(0) scale(1.04) rotate(0)}

/* ── Blog icon — same family as nav-status / nav-notif ── */
.nav-blog{
  position:relative;
  display:inline-flex;align-items:center;justify-content:center;
  width:40px;height:40px;flex-shrink:0;
  background:#FFFEFA !important;
  border:1.5px solid rgba(44,106,84,.18) !important;
  border-radius:50% !important;
  color:#2c6a54 !important;
  text-decoration:none;
  box-shadow:none !important;
  transition:all .3s cubic-bezier(.34,1.56,.64,1) !important;
}
.nav-blog i{font-size:1.05rem}
.nav-blog:hover{
  background:#2c6a54 !important;
  border-color:#c0654a !important;
  color:#FFF7F1 !important;
  transform:translateY(-2px) scale(1.08) rotate(-4deg);
  box-shadow:0 0 0 3px rgba(192,101,74,.22),0 8px 18px rgba(44,106,84,.32) !important;
}
@media(max-width:1100px){.nav-blog{width:36px;height:36px}}

/* ── Tooltip for all three round icons ── */
.nav-status .nav-tip,
.nav-notif .nav-tip,
.nav-blog .nav-tip{
  position:absolute;top:calc(100% + 10px);left:50%;
  transform:translateX(-50%) translateY(-4px);
  background:#2c6a54;color:#FFF7F1;
  padding:4px 9px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.55rem;font-weight:700;
  letter-spacing:.5px;text-transform:uppercase;
  white-space:nowrap;
  border:1px solid #c0654a;
  box-shadow:0 6px 14px rgba(44,106,84,.32),0 2px 4px rgba(0,0,0,.1);
  opacity:0;pointer-events:none;
  transition:opacity .22s ease,transform .25s cubic-bezier(.34,1.56,.64,1);
  z-index:1100;
}
.nav-status .nav-tip::before,
.nav-notif .nav-tip::before,
.nav-blog .nav-tip::before{
  content:'';position:absolute;bottom:100%;left:50%;
  transform:translateX(-50%);
  border:6px solid transparent;border-bottom-color:#2c6a54;
}
.nav-status:hover .nav-tip,
.nav-notif:hover .nav-tip,
.nav-blog:hover .nav-tip{opacity:1;transform:translateX(-50%) translateY(0)}

/* Force the status icon to be round across all overrides */
.nav-status,
button.nav-status,
.nav-extras .nav-status{
  border-radius:50% !important;
  width:40px !important;height:40px !important;
}
</style>

<?php
/* ══════ ANNOUNCEMENT MARQUEE — same items + structure as header.php ══════ */
$annItems = [
  ['label'=>'Premium','icon'=>'<polygon points="12,2 15,8.5 22,9.5 17,14.5 18.3,22 12,18.5 5.7,22 7,14.5 2,9.5 9,8.5"/>','msg'=>'GooseDock Premium is now live — Unlimited bids at just <strong>1% commission</strong>.','link'=>APP_URL.'/pricing.php','linkTxt'=>'Learn More'],
  ['label'=>'Secure','icon'=>'<rect width="18" height="11" x="3" y="11" rx="2" fill="none" stroke="currentColor" stroke-width="2.5"/><path d="M7 11V7a5 5 0 0 1 10 0v4" fill="none" stroke="currentColor" stroke-width="2.5"/>','msg'=>'100% Blind Bidding — Your identity stays hidden until the deal closes.','link'=>APP_URL.'/about.php','linkTxt'=>'How It Works'],
  ['label'=>'Growing','icon'=>'<path d="M13 2 3 14h7l-1 8 10-12h-7l1-8z"/>','msg'=>'500+ PSARA-verified agencies onboarded across 50+ cities.','link'=>APP_URL.'/vendors.php','linkTxt'=>'Browse Vendors'],
];
$annLoop = array_merge($annItems, $annItems);
?>
<div class="ann-bar">
  <div class="ann-track">
    <?php foreach ($annLoop as $a): ?>
    <div class="ann-item">
      <span class="ann-badge"><svg viewBox="0 0 24 24" fill="currentColor" style="width:11px;height:11px"><?= $a['icon'] ?></svg> <?= $a['label'] ?></span>
      <span class="ann-msg"><?= $a['msg'] ?> <a href="<?= $a['link'] ?>"><?= $a['linkTxt'] ?> →</a></span>
    </div>
    <span class="ann-sep"></span>
    <?php endforeach; ?>
  </div>
</div>

<!-- ══════ NAVBAR ══════ -->
<nav class="navbar">
  <div class="nav-wrap">
    <a href="<?= APP_URL ?>/index.php" class="nav-logo" style="display:inline-flex;align-items:center;gap:0px;text-decoration:none">
      <img src="<?= APP_URL ?>/assets/img/logo.png" alt="" class="nav-logo-img">
      <span class="nav-logo-text">
        <span class="nav-wm-goose">GOOSE</span><span class="nav-wm-dock">DOCK</span>
      </span>
    </a>

    <ul class="nav-links" id="navLinks">
      <li><a href="<?= APP_URL ?>/index.php"    class="<?= $activeNav === 'home'    ? 'active' : '' ?>">Home</a></li>
      <li><a href="<?= APP_URL ?>/about.php"   class="<?= $activeNav === 'about'   ? 'active' : '' ?>">About</a></li>
      <li><a href="<?= APP_URL ?>/tenders.php" class="<?= $activeNav === 'tenders' ? 'active' : '' ?>">Tenders</a></li>
      <li><a href="<?= APP_URL ?>/vendors.php" class="<?= $activeNav === 'vendors' ? 'active' : '' ?>">Vendors</a></li>
      <li><a href="<?= APP_URL ?>/pricing.php" class="<?= $activeNav === 'pricing' ? 'active' : '' ?>">Pricing</a></li>
      <li><a href="<?= APP_URL ?>/contact.php" class="<?= $activeNav === 'contact' ? 'active' : '' ?>">Contact</a></li>
    </ul>

    <div class="nav-extras">
      <!-- STATUS — admin-uploaded daily stories -->
      <button class="nav-status gd-story-btn" aria-label="Daily Updates" onclick="alert('Daily updates from GooseDock team — coming soon!')">
        <svg class="gd-story-svg" viewBox="0 0 28 28" aria-hidden="true">
          <defs>
            <linearGradient id="gdStoryRingPN" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%"  stop-color="#ec4899"/>
              <stop offset="35%" stop-color="#f59e0b"/>
              <stop offset="70%" stop-color="#ec4899"/>
              <stop offset="100%" stop-color="#a855f7"/>
            </linearGradient>
          </defs>
          <circle cx="14" cy="14" r="11" fill="none" stroke="url(#gdStoryRingPN)" stroke-width="2.2" stroke-dasharray="3 2.4" stroke-linecap="round"/>
          <circle cx="14" cy="14" r="6.4" fill="#ec4899"/>
          <line x1="14" y1="10.6" x2="14" y2="17.4" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>
          <line x1="10.6" y1="14" x2="17.4" y2="14" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>
          <circle cx="22.2" cy="6" r="4" fill="#3b82f6" stroke="#fff" stroke-width="1.2"/>
          <polygon points="20.9,4.2 20.9,7.8 23.9,6" fill="#fff"/>
        </svg>
        <span class="nav-tip">Daily Updates</span>
      </button>
      <!-- NOTIFICATION — bell -->
      <a href="<?= isLoggedIn() ? APP_URL.'/notifications.php' : APP_URL.'/login.php' ?>" class="nav-notif" aria-label="Notifications">
        <i class="fa-regular fa-bell"></i>
        <?php if (isLoggedIn()): ?><span class="nav-notif-dot"></span><?php endif; ?>
        <span class="nav-tip">Notifications</span>
      </a>
      <!-- BLOG — articles & insights -->
      <a href="<?= APP_URL ?>/blogs.php" class="nav-blog" aria-label="Our Blogs">
        <i class="fa-regular fa-newspaper"></i>
        <span class="nav-tip">Our Blogs</span>
      </a>
    </div>

    <?php if ($isAgency): ?>
      <a href="<?= APP_URL ?>/agency/dashboard.php" class="auth-btn">Dashboard</a>
    <?php elseif ($isClient): ?>
      <a href="<?= APP_URL ?>/client/dashboard.php" class="auth-btn">Dashboard</a>
    <?php else: ?>
      <div class="auth-wrap" id="pubAuthWrap">
        <button class="auth-btn" type="button" id="pubAuthToggle">
          <?= isset($pnAuthLabel) ? htmlspecialchars($pnAuthLabel) : 'Login / Signup' ?>
          <?php if (!isset($pnAuthLabel)): ?> <span class="auth-arrow">▾</span><?php endif; ?>
        </button>
        <?php if (!isset($pnAuthLabel)): ?>
        <div class="auth-menu">
          <a href="<?= APP_URL ?>/login.php" class="auth-item">
            <div class="auth-item-text">
              <strong>Login</strong>
              <small>Agencies, clients &amp; vendors</small>
            </div>
            <span class="auth-item-arrow" aria-hidden="true">→</span>
          </a>
          <a href="<?= APP_URL ?>/register.php" class="auth-item">
            <div class="auth-item-text">
              <strong>Create Account</strong>
              <small>Join as agency, client or vendor</small>
            </div>
            <span class="auth-item-arrow" aria-hidden="true">→</span>
          </a>
        </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <button class="hamburger" id="hamburger" aria-label="Toggle menu" aria-expanded="false" aria-controls="navLinks">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:22px;height:22px"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
    </button>
  </div>
</nav>

<script>
(function(){
  var wrap     = document.getElementById('pubAuthWrap');
  var btn      = document.getElementById('pubAuthToggle');
  var ham      = document.getElementById('hamburger');
  var navLinks = document.getElementById('navLinks');

  function closeAuth(){ wrap && wrap.classList.remove('open'); }
  function closeNav(){
    navLinks && navLinks.classList.remove('mob-open');
    document.body.classList.remove('nav-open');
    if (ham) ham.setAttribute('aria-expanded', 'false');
  }
  function openNav(){
    navLinks && navLinks.classList.add('mob-open');
    document.body.classList.add('nav-open');
    if (ham) ham.setAttribute('aria-expanded', 'true');
  }

  /* Auth dropdown */
  if (btn && wrap) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      closeNav();
      wrap.classList.toggle('open');
    });
  }

  /* Mobile hamburger */
  if (ham && navLinks) {
    ham.addEventListener('click', function (e) {
      e.stopPropagation();
      closeAuth();
      if (navLinks.classList.contains('mob-open')) closeNav();
      else openNav();
    });
    navLinks.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', closeNav);
    });
  }

  /* Outside click closes both */
  document.addEventListener('click', function (e) {
    if (wrap && !wrap.contains(e.target))             closeAuth();
    if (navLinks && !navLinks.contains(e.target) && e.target !== ham) closeNav();
  });
  /* Escape closes both */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeAuth(); closeNav(); }
  });

  /* Scrolled state + --gd-header-bottom CSS var for side-rails */
  var annBar = document.querySelector('.ann-bar');
  var navBar = document.querySelector('.navbar');
  function onScroll(){
    if (window.scrollY > 20) document.body.classList.add('nav-scrolled');
    else document.body.classList.remove('nav-scrolled');
    var annH = annBar ? annBar.getBoundingClientRect().bottom : 0;
    var navH = navBar ? navBar.getBoundingClientRect().bottom : 0;
    var bottom = Math.max(0, Math.max(annH, navH));
    document.documentElement.style.setProperty('--gd-header-bottom', bottom + 'px');
  }
  window.addEventListener('scroll', onScroll, { passive:true });
  window.addEventListener('resize', onScroll, { passive:true });
  onScroll();
})();
</script>
