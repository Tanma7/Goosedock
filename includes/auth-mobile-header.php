<?php
/**
 * Mobile top bar for auth/onboarding pages.
 * Shows: hamburger (left) + GooseDock logo+name (right) on mobile/tablet.
 * Hidden on desktop (≥901px) — desktop has its own branding panel.
 *
 * Usage:
 *   <?php require __DIR__ . '/includes/auth-mobile-header.php'; ?>
 */
?>
<div class="auth-mobile-top">
  <button type="button" class="auth-mob-hamburger" id="authMobHamburger" aria-label="Open menu" aria-expanded="false">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:22px;height:22px"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
  </button>
  <a href="<?= APP_URL ?>/index.php" class="auth-mob-brand">
    <img src="<?= APP_URL ?>/assets/img/logo.png" alt="" class="auth-mob-logo">
    <span class="auth-mob-name">Goose<em>Dock</em></span>
  </a>
</div>

<!-- Slide-down menu drawer -->
<div class="auth-mob-drawer" id="authMobDrawer" aria-hidden="true">
  <div class="auth-mob-drawer-head">
    <span class="auth-mob-drawer-title">Menu</span>
    <button type="button" class="auth-mob-drawer-close" id="authMobDrawerClose" aria-label="Close menu">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:20px;height:20px"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </button>
  </div>
  <nav class="auth-mob-drawer-nav">
    <a href="<?= APP_URL ?>/index.php"    class="auth-mob-nav-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg> Home</a>
    <a href="<?= APP_URL ?>/about.php"    class="auth-mob-nav-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg> About</a>
    <a href="<?= APP_URL ?>/tenders.php"  class="auth-mob-nav-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg> Tenders</a>
    <a href="<?= APP_URL ?>/vendors.php"  class="auth-mob-nav-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/></svg> Vendors</a>
    <a href="<?= APP_URL ?>/pricing.php"  class="auth-mob-nav-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg> Pricing</a>
    <a href="<?= APP_URL ?>/contact.php"  class="auth-mob-nav-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.37 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.33 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg> Contact</a>
    <div class="auth-mob-divider"></div>
    <a href="<?= APP_URL ?>/login.php"           class="auth-mob-nav-link primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg> Sign In</a>
    <a href="<?= APP_URL ?>/register.php"        class="auth-mob-nav-link cta"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg> Create Account</a>
  </nav>
</div>
<div class="auth-mob-drawer-overlay" id="authMobDrawerOverlay"></div>

<style>
.auth-mobile-top, .auth-mob-drawer, .auth-mob-drawer-overlay { display:none }
@media(max-width:900px){
  /* ── Top bar ───────────────────────────────────────── */
  .auth-mobile-top{
    display:flex;align-items:center;gap:12px;
    padding:12px 16px;
    background:linear-gradient(180deg,rgba(255,254,250,.96) 0%,rgba(250,249,245,.92) 100%);
    backdrop-filter:blur(16px) saturate(180%);
    -webkit-backdrop-filter:blur(16px) saturate(180%);
    border-bottom:1px solid rgba(44,106,84,.14);
    box-shadow:0 4px 14px rgba(44,106,84,.07),0 1px 3px rgba(0,0,0,.04);
    position:sticky;top:0;z-index:100;
    font-family:'Inter',sans-serif;
  }
  /* Coral accent stripe at very bottom */
  .auth-mobile-top::after{
    content:'';position:absolute;left:0;right:0;bottom:-1px;height:2px;
    background:linear-gradient(90deg,transparent 0%,#c0654a 25%,#c0654a 50%,#c0654a 75%,transparent 100%);
    opacity:.5;
  }

  /* ── Hamburger button ─────────────────────────────── */
  .auth-mob-hamburger{
    display:inline-flex;align-items:center;justify-content:center;
    width:42px;height:42px;flex-shrink:0;
    background:rgba(44,106,84,.08);
    border:1.5px solid rgba(44,106,84,.18);
    border-radius:10px;
    color:#2c6a54;cursor:pointer;
    box-shadow:0 2px 6px rgba(44,106,84,.08),inset 0 1px 0 rgba(255,255,255,.6);
    transition:all .25s cubic-bezier(.4,0,.2,1);
    padding:0;
  }
  .auth-mob-hamburger:hover,.auth-mob-hamburger:focus-visible{
    background:#2c6a54;color:#FAF9F5;
    border-color:#2c6a54;outline:none;
    box-shadow:0 4px 10px rgba(44,106,84,.3);
  }
  .auth-mob-hamburger:active{transform:scale(.96)}

  /* ── Brand pill (logo + GooseDock text) ──────────── */
  .auth-mob-brand{
    display:inline-flex;align-items:center;gap:8px;
    text-decoration:none;flex-shrink:0;
    padding:4px 12px 4px 6px;border-radius:10px;
    background:linear-gradient(180deg,rgba(255,255,255,.7) 0%,rgba(250,249,245,.55) 100%);
    border:1px solid rgba(44,106,84,.15);
    box-shadow:0 1px 3px rgba(44,106,84,.06),inset 0 1px 0 rgba(255,255,255,.7);
    transition:all .25s cubic-bezier(.4,0,.2,1);
  }
  .auth-mob-brand:hover{
    border-color:#c0654a;
    transform:translateY(-1px);
    box-shadow:0 6px 14px rgba(192,101,74,.18),inset 0 1px 0 rgba(255,255,255,.8);
  }
  .auth-mob-brand:hover .auth-mob-logo{transform:rotate(-6deg) scale(1.06)}
  .auth-mob-logo{
    height:32px;width:32px;display:block;flex-shrink:0;object-fit:contain;
    filter:drop-shadow(0 2px 4px rgba(44,106,84,.18));
    transition:transform .3s cubic-bezier(.4,0,.2,1);
  }
  .auth-mob-name{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-weight:900;font-size:1.05rem;letter-spacing:.04em;
    color:#2c6a54;line-height:1;white-space:nowrap;
    text-shadow:0 1px 2px rgba(44,106,84,.18);
  }
  .auth-mob-name em{
    font-style:normal;color:#c0654a;margin-left:.04em;
    text-shadow:0 1px 2px rgba(192,101,74,.22);
  }

  /* ── Slide-down drawer ────────────────────────────── */
  .auth-mob-drawer{
    display:flex;flex-direction:column;
    position:fixed;top:0;left:0;right:0;
    background:linear-gradient(180deg,#FFFEFA 0%,#FAF9F5 100%);
    box-shadow:0 16px 40px rgba(44,106,84,.18),0 4px 12px rgba(0,0,0,.06);
    border-bottom:3px solid #c0654a;
    transform:translateY(-110%);
    transition:transform .35s cubic-bezier(.4,0,.2,1);
    z-index:1000;
    max-height:100vh;overflow-y:auto;
    font-family:'Inter',sans-serif;
  }
  .auth-mob-drawer.open{transform:translateY(0)}
  .auth-mob-drawer-head{
    display:flex;align-items:center;justify-content:space-between;
    padding:16px 20px;
    border-bottom:1px solid rgba(44,106,84,.1);
  }
  .auth-mob-drawer-title{
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;
    font-size:.78rem;letter-spacing:1.6px;text-transform:uppercase;
    color:#2c6a54;
  }
  .auth-mob-drawer-close{
    display:inline-flex;align-items:center;justify-content:center;
    width:36px;height:36px;
    background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.25);
    border-radius:8px;color:#c0654a;cursor:pointer;padding:0;
    transition:all .2s;
  }
  .auth-mob-drawer-close:hover{
    background:#c0654a;color:#fff;border-color:#c0654a;
  }
  .auth-mob-drawer-nav{
    display:flex;flex-direction:column;
    padding:12px 20px 22px;gap:4px;
  }
  .auth-mob-nav-link{
    display:flex;align-items:center;gap:12px;
    padding:13px 14px;border-radius:10px;
    font-size:.95rem;font-weight:600;color:#3d2e26;
    text-decoration:none;
    transition:all .2s;
    border:1px solid transparent;
  }
  .auth-mob-nav-link svg{width:18px;height:18px;color:#2c6a54;flex-shrink:0;transition:transform .2s}
  .auth-mob-nav-link:hover{
    background:rgba(44,106,84,.06);
    color:#2c6a54;border-color:rgba(44,106,84,.15);
  }
  .auth-mob-nav-link:hover svg{transform:translateX(2px)}
  .auth-mob-nav-link.primary{
    background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.2);
    color:#2c6a54;font-weight:800;
  }
  .auth-mob-nav-link.primary:hover{
    background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
    color:#FAF9F5;border-color:#2c6a54;
  }
  .auth-mob-nav-link.primary:hover svg{color:#FAF9F5}
  .auth-mob-nav-link.cta{
    background:linear-gradient(135deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);
    color:#fff;font-weight:800;
    border-color:#c0654a;
    box-shadow:0 4px 10px rgba(192,101,74,.32),inset 0 1px 0 rgba(255,255,255,.25);
    text-shadow:0 1px 2px rgba(0,0,0,.2);
  }
  .auth-mob-nav-link.cta svg{color:#fff}
  .auth-mob-nav-link.cta:hover{
    transform:translateY(-2px);
    box-shadow:0 8px 18px rgba(192,101,74,.45),inset 0 1px 0 rgba(255,255,255,.3);
  }
  .auth-mob-divider{
    height:1px;background:rgba(44,106,84,.12);
    margin:8px 4px;
  }

  /* ── Overlay ──────────────────────────────────────── */
  .auth-mob-drawer-overlay{
    display:block;
    position:fixed;inset:0;
    background:rgba(44,106,84,.45);
    backdrop-filter:blur(2px);
    opacity:0;pointer-events:none;
    transition:opacity .3s;
    z-index:999;
  }
  .auth-mob-drawer-overlay.open{opacity:1;pointer-events:auto}

  /* ── Hide desktop branding panel on mobile ───────── */
  .left-panel,.lp-brand-panel{display:none !important}
  .right-panel,.page,.rp-form-panel{width:100% !important;max-width:100% !important;padding:14px !important}
  .auth-card,.signup-form,.auth-card-wrap{padding:24px 18px !important;margin:0 auto !important}
}
@media(max-width:480px){
  .auth-mobile-top{padding:10px 12px;gap:10px}
  .auth-mob-hamburger{width:38px;height:38px;border-radius:9px}
  .auth-mob-hamburger svg{width:20px;height:20px}
  .auth-mob-brand{padding:3px 10px 3px 4px;gap:7px}
  .auth-mob-logo{height:28px;width:28px}
  .auth-mob-name{font-size:.95rem}
}
</style>

<script>
(function(){
  var btn     = document.getElementById('authMobHamburger');
  var drawer  = document.getElementById('authMobDrawer');
  var closeBtn= document.getElementById('authMobDrawerClose');
  var overlay = document.getElementById('authMobDrawerOverlay');
  if (!btn || !drawer) return;

  function open(){
    drawer.classList.add('open');
    overlay.classList.add('open');
    btn.setAttribute('aria-expanded','true');
    drawer.setAttribute('aria-hidden','false');
    document.body.style.overflow = 'hidden';
  }
  function close(){
    drawer.classList.remove('open');
    overlay.classList.remove('open');
    btn.setAttribute('aria-expanded','false');
    drawer.setAttribute('aria-hidden','true');
    document.body.style.overflow = '';
  }
  btn.addEventListener('click', open);
  closeBtn.addEventListener('click', close);
  overlay.addEventListener('click', close);
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && drawer.classList.contains('open')) close();
  });
})();
</script>
