<?php
/**
 * Mobile brand mark for dashboard topbars.
 * Shows the GooseDock logo + name in topbar on mobile only (≤900px).
 * Hidden on desktop (where the sidebar already shows the brand).
 *
 * Usage: place inside .topbar-left, after the .topbar-toggle button.
 *   <button class="topbar-toggle" id="sidebarToggle">…</button>
 *   <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
 *   <div class="gd-topbar-head">…</div>
 */
?>
<a href="<?= APP_URL ?>/index.php" class="gd-mobile-brand" aria-label="GooseDock home">
  <img src="<?= APP_URL ?>/assets/img/logo.png" alt="" class="gd-mobile-brand-logo">
  <span class="gd-mobile-brand-text">Goose<em>Dock</em></span>
</a>
<style>
.gd-mobile-brand{
  display:none;
  align-items:center;
  gap:8px;
  padding:6px 12px 6px 8px;
  background:linear-gradient(180deg,rgba(255,254,250,.95) 0%,rgba(250,249,245,.85) 100%);
  border:1px solid rgba(44,106,84,.2);
  border-radius:10px;
  text-decoration:none;
  flex-shrink:0;
  transition:all .25s cubic-bezier(.4,0,.2,1);
  box-shadow:0 2px 6px rgba(44,106,84,.08),inset 0 1px 0 rgba(255,255,255,.6);
}
.gd-mobile-brand:hover{
  border-color:#c0654a;
  background:linear-gradient(180deg,#fff 0%,#fffaf3 100%);
  transform:translateY(-1px);
  box-shadow:0 0 0 2px rgba(192,101,74,.25),0 6px 14px rgba(192,101,74,.18),inset 0 1px 0 rgba(255,255,255,.7);
}
.gd-mobile-brand:hover .gd-mobile-brand-logo{transform:rotate(-6deg) scale(1.08)}
.gd-mobile-brand-logo{
  height:28px;width:28px;
  display:block;flex-shrink:0;
  object-fit:contain;
  filter:drop-shadow(0 2px 4px rgba(44,106,84,.18));
  transition:transform .3s cubic-bezier(.4,0,.2,1);
}
.gd-mobile-brand-text{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-weight:900;
  font-size:.92rem;
  letter-spacing:.04em;
  text-transform:uppercase;
  color:#2c6a54;
  line-height:1;
  white-space:nowrap;
  text-shadow:0 1px 2px rgba(44,106,84,.18);
}
.gd-mobile-brand-text em{
  font-style:normal;
  color:#c0654a;
  margin-left:.06em;
  text-shadow:0 1px 2px rgba(192,101,74,.22);
}

/* Show only on mobile/tablet (≤900px) */
@media(max-width:900px){
  .gd-mobile-brand{display:inline-flex}
  /* Hide the eyebrow ("Client Workspace" etc.) on mobile to save space — brand replaces it */
  .gd-topbar-eyebrow{display:none !important}

  /* Force single-row topbar: hamburger + brand — bell + actions on right
     The dashboard title is HIDDEN on mobile because the brand pill replaces it. */
  .topbar{
    flex-wrap:nowrap !important;
    gap:8px !important;
    padding:10px 12px !important;
    align-items:center !important;
    background:#FAF9F5 !important;
  }
  .topbar.gd-topbar-scrolled{
    background:#FAF9F5 !important;
    box-shadow:0 4px 12px rgba(44,106,84,.1),0 1px 3px rgba(0,0,0,.05) !important;
  }
  .topbar-left{
    flex:1 1 auto !important;
    min-width:0 !important;
    overflow:visible !important;
    gap:8px !important;
  }
  .topbar-right{
    flex:0 0 auto !important;
    gap:10px !important;
    flex-wrap:nowrap !important;
    align-items:center !important;
  }

  /* Hide the dashboard title block on mobile/tablet — brand pill replaces it */
  .gd-topbar-head{display:none !important}

  /* Notification bell stays compact, never wraps */
  .topbar-icon-btn{flex-shrink:0;width:38px !important;height:38px !important}

  /* Generic utility — hide elements on mobile (used by topbar CTAs etc.) */
  .hide-on-mobile{display:none !important}
}
@media(max-width:480px){
  /* Even tighter for small phones */
  .topbar{padding:8px 10px !important;gap:6px !important}
  .gd-topbar-title{font-size:.8rem !important}
  .gd-topbar-title em{display:none !important}  /* Hide welcome message on smallest screens */
  .gd-mobile-brand{padding:5px 9px !important;gap:6px}
  .gd-mobile-brand-logo{height:24px;width:24px}
  .gd-mobile-brand-text{font-size:.82rem;letter-spacing:.02em}
  .topbar-icon-btn{width:36px !important;height:36px !important}
}
@media(max-width:380px){
  /* Hide brand text only on the very smallest phones */
  .gd-mobile-brand-text{display:none !important}
  .gd-mobile-brand{padding:5px !important}
  .gd-mobile-brand-logo{height:22px;width:22px}
}
</style>
