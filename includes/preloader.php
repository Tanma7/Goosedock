<?php
/**
 * GooseDock Preloader
 * - First visit (per browser session): full splash with logo + ring + brand name
 * - Subsequent navigations: silent — only a thin animated progress bar at the top of the viewport
 *
 * Uses sessionStorage gate so the heavy splash shows ONCE per session, after which every
 * page navigation gets the lightweight top bar.
 *
 * Usage: place once near the top of <body>:
 *   <?php require __DIR__ . '/../includes/preloader.php'; ?>
 */
if (!defined('GD_PRELOADER_RENDERED')) {
    define('GD_PRELOADER_RENDERED', true);
?>
<!-- Full splash (shown only on first session load) -->
<div id="gdPreloader" class="gd-preloader" aria-hidden="true">
  <div class="gd-preloader-inner">
    <div class="gd-preloader-ring"></div>
    <img src="<?= APP_URL ?>/assets/img/logo.png" alt="" class="gd-preloader-logo" width="64" height="64">
  </div>
  <div class="gd-preloader-name">Goose<em>Dock</em></div>
</div>

<!-- Silent top progress bar (shown on every subsequent navigation) -->
<div id="gdTopBar" class="gd-topbar-loader" aria-hidden="true">
  <div class="gd-topbar-loader-fill"></div>
</div>

<style>
/* ── Full splash ─────────────────────────────────────────── */
.gd-preloader{
  position:fixed; inset:0; z-index:9999;
  background:linear-gradient(180deg,#FAF9F5 0%,#fffbf2 60%,#f5ecd8 100%);
  display:flex; flex-direction:column; align-items:center; justify-content:center;
  gap:18px;
  transition:opacity .45s ease, visibility .45s ease;
}
.gd-preloader.gd-preloader-hidden{ opacity:0; visibility:hidden; pointer-events:none; }
.gd-preloader.gd-preloader-skip{ display:none !important; }
.gd-preloader-inner{
  position:relative;
  width:84px; height:84px;
  display:flex; align-items:center; justify-content:center;
}
.gd-preloader-ring{
  position:absolute; inset:0;
  border-radius:50%;
  border:3px solid rgba(44,106,84,.12);
  border-top-color:#c0654a;
  border-right-color:#2c6a54;
  animation:gdPreloaderSpin 1.1s linear infinite;
}
.gd-preloader-logo{
  width:50px; height:50px;
  display:block;
  filter:drop-shadow(0 6px 14px rgba(44,106,84,.25));
  animation:gdPreloaderPulse 1.6s ease-in-out infinite;
}
.gd-preloader-name{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.78rem; font-weight:900;
  letter-spacing:.5em; text-transform:uppercase;
  color:#2c6a54;
  padding-left:.5em;
  opacity:.85;
}
.gd-preloader-name em{
  font-style:normal;
  color:#c0654a;
}
@keyframes gdPreloaderSpin{
  to{ transform:rotate(360deg); }
}
@keyframes gdPreloaderPulse{
  0%,100%{ transform:scale(1); }
  50%    { transform:scale(1.08); }
}

/* ── Silent top progress bar ──────────────────────────────── */
.gd-topbar-loader{
  position:fixed; top:0; left:0; right:0;
  height:3px;
  background:transparent;
  z-index:10000;
  pointer-events:none;
  opacity:0;
  visibility:hidden;
  transition:opacity .25s ease, visibility .25s ease;
}
.gd-topbar-loader.active{
  opacity:1;
  visibility:visible;
}
.gd-topbar-loader-fill{
  position:absolute; top:0; left:0; bottom:0;
  width:30%;
  background:linear-gradient(90deg, transparent 0%, #2c6a54 25%, #c0654a 60%, #c0654a 80%, transparent 100%);
  box-shadow:0 1px 4px rgba(192,101,74,.5), 0 0 8px rgba(192,101,74,.35);
  animation:gdTopBarSweep 1.1s cubic-bezier(.4,0,.2,1) infinite;
}
@keyframes gdTopBarSweep{
  0%   { left:-30%; width:30%; }
  50%  { left:30%;  width:50%; }
  100% { left:100%; width:30%; }
}

/* ── Page transition fade ─────────────────────────────────── */
/* Only active when JS has set .gd-anim on <html> — guarantees no-JS or
   broken-JS users always see content. */
html.gd-anim body{
  opacity:0;
  transform:translateY(6px);
  transition:opacity .28s ease, transform .28s ease;
}
html.gd-anim body.gd-ready{
  opacity:1;
  transform:none;
}
html.gd-anim body.gd-leaving{
  opacity:0;
  transform:translateY(-4px);
  transition:opacity .18s ease, transform .18s ease;
}

/* Respect reduced-motion preferences */
@media (prefers-reduced-motion: reduce){
  .gd-preloader-ring,
  .gd-preloader-logo,
  .gd-topbar-loader-fill{ animation:none; }
  html.gd-anim body,
  html.gd-anim body.gd-ready,
  html.gd-anim body.gd-leaving{
    opacity:1 !important;
    transform:none !important;
    transition:none !important;
  }
}
</style>

<script>
// Opt into page-fade animations. Done outside the IIFE so it runs before any
// other script work — keeps the no-JS fallback safe (only when this line
// executes do we hide body via opacity:0).
document.documentElement.classList.add('gd-anim');
(function(){
  var splash = document.getElementById('gdPreloader');
  var topbar = document.getElementById('gdTopBar');
  if (!splash) return;

  // ── Page fade-in: add .gd-ready to <body> as soon as it exists ──
  function markReady(){
    if (document.body) document.body.classList.add('gd-ready');
    else requestAnimationFrame(markReady);
  }
  requestAnimationFrame(function(){ requestAnimationFrame(markReady); });
  // Safety: even if something goes wrong above, force-reveal after 800ms
  setTimeout(markReady, 800);

  // ── Back/forward navigation: bfcache restores DOM state, so re-trigger fade-in ──
  window.addEventListener('pageshow', function(e){
    if (document.body){
      document.body.classList.remove('gd-leaving');
      document.body.classList.add('gd-ready');
    }
    // Also pull down the top bar if it was left active from the previous nav
    var bar = document.getElementById('gdTopBar');
    if (bar) bar.classList.remove('active');
  });

  // ── Has the user already seen the splash this session? ──
  var KEY = 'gd_pre_seen';
  var alreadySeen = false;
  try { alreadySeen = !!sessionStorage.getItem(KEY); } catch (e) { /* private mode */ }

  if (alreadySeen) {
    // Subsequent navigation — skip the heavy splash, show silent top bar
    splash.classList.add('gd-preloader-skip');
    if (topbar) topbar.classList.add('active');
    function endTopBar(){ if (topbar) topbar.classList.remove('active'); }
    if (document.readyState === 'complete') {
      setTimeout(endTopBar, 150);
    } else {
      window.addEventListener('load', function(){ setTimeout(endTopBar, 150); });
    }
    setTimeout(endTopBar, 2500);  // safety
    setTimeout(function(){ if (topbar && topbar.parentNode) topbar.parentNode.removeChild(topbar); if (splash && splash.parentNode) splash.parentNode.removeChild(splash); }, 3000);
  } else {
    // First load this session — show full splash, then mark seen
    try { sessionStorage.setItem(KEY, '1'); } catch (e) {}
    function hideSplash(){ splash.classList.add('gd-preloader-hidden'); }
    if (document.readyState === 'complete') {
      setTimeout(hideSplash, 200);
    } else {
      window.addEventListener('load', function(){ setTimeout(hideSplash, 200); });
    }
    setTimeout(hideSplash, 2500);  // safety
    setTimeout(function(){
      if (splash && splash.parentNode) splash.parentNode.removeChild(splash);
      if (topbar && topbar.parentNode) topbar.parentNode.removeChild(topbar);
    }, 3200);
  }

  // ── Hook outbound link clicks: show top bar + fade the page out so the
  //    transition feels like a cross-fade with the next page's fade-in. ──
  document.addEventListener('click', function(e){
    var a = e.target.closest('a');
    if (!a) return;
    var href = a.getAttribute('href');
    if (!href || href.charAt(0) === '#' || a.target === '_blank') return;
    if (/^(mailto:|tel:|javascript:)/i.test(href)) return;
    if (a.hasAttribute('download')) return;
    // Modifier-clicks (ctrl/cmd/middle-click) open in new tab — don't fade current page
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) return;
    var bar = document.getElementById('gdTopBar');
    if (bar) bar.classList.add('active');
    if (document.body) document.body.classList.add('gd-leaving');
  }, true);

  // Form submits — top bar only; don't fade the page since the user may stay on it (validation errors)
  document.addEventListener('submit', function(){
    var bar = document.getElementById('gdTopBar');
    if (bar) bar.classList.add('active');
  }, true);
})();
</script>
<?php } ?>

