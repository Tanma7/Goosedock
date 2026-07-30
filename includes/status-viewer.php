<?php
/**
 * GooseDock Status Viewer — v2 (HTML <dialog>-based)
 *
 *   require_once __DIR__ . '/includes/status-viewer.php';
 *
 * Any element with class="gd-story-btn" automatically opens the viewer
 * when clicked — no inline onclick needed.
 *
 * ─── Why this rewrite uses <dialog> ──────────────────────────────────
 * The previous div-based modal repeatedly failed to cover the full
 * viewport because of CSS containing-block / stacking-context gotchas
 * (transformed ancestors silently demoting position:fixed to absolute,
 * sticky elements punching through, body-scroll-lock leaks on iOS).
 *
 * <dialog>.showModal() renders in the browser's TOP LAYER — a special
 * surface that sits above ALL page content, immune to:
 *   • z-index battles            • transformed ancestors
 *   • filter / backdrop-filter   • overflow:clip on body
 *   • position:sticky elements   • iOS rubber-banding
 *
 * It also auto-locks page scroll and traps focus. Everything we were
 * hacking around with JS is now free, by the browser.
 *
 * Browser support: Chrome 37+, Safari 15.4+, Firefox 98+ — all modern
 * browsers your users will be on.
 * ────────────────────────────────────────────────────────────────────
 */

if (!defined('APP_URL')) {
    require_once __DIR__ . '/../config/config.php';
}
?>
<!-- ── GooseDock Status Viewer (top-layer <dialog>) ───────────────── -->
<dialog id="gdStoriesViewer" class="gd-stories-viewer" aria-label="Daily updates">

  <!-- Inner wrapper — needed because <dialog> spec restricts direct positioning
       of certain children. All chrome + content lives inside this wrapper. -->
  <div class="gd-stories-shell">

    <!-- Blurred ambient background using current image's colors -->
    <div class="gd-stories-bg" id="gdStoriesBg"></div>

    <!-- Top + bottom legibility gradients (overlay chrome) -->
    <div class="gd-stories-grad-top"></div>
    <div class="gd-stories-grad-bot"></div>

    <!-- Top progress bars -->
    <div class="gd-stories-bars" id="gdStoriesBars"></div>

    <!-- Header: brand pill on left, date chip + close on right -->
    <header class="gd-stories-head">
      <div class="gd-stories-brand">
        <span class="gd-stories-brand-dot"></span>
        <span class="gd-stories-brand-name">GooseDock</span>
      </div>
      <div class="gd-stories-head-right">
        <span class="gd-stories-meta" id="gdStoriesMeta"></span>
        <button class="gd-stories-close" id="gdStoriesClose" aria-label="Close" type="button">&times;</button>
      </div>
    </header>

    <!-- Prev/next nav (tap zones on mobile, floating circles on desktop) -->
    <button class="gd-stories-nav gd-stories-prev" id="gdStoriesPrev" aria-label="Previous" type="button">‹</button>
    <button class="gd-stories-nav gd-stories-next" id="gdStoriesNext" aria-label="Next"     type="button">›</button>

    <!-- Stage: image fills the available area, fully visible (object-fit:contain) -->
    <div class="gd-stories-stage" id="gdStoriesStage">
      <div class="gd-stories-loader" id="gdStoriesLoader">
        <div class="gd-stories-spinner"></div>
      </div>
      <img class="gd-stories-img" id="gdStoriesImg" alt="">

      <!-- Text-only fallback (no image OR image failed to load) -->
      <div class="gd-stories-textcard" id="gdStoriesTextCard">
        <div class="gd-stories-textcard-inner">
          <div class="gd-stories-textcard-badge" id="gdStoriesTextBadge">UPDATE</div>
          <h2 class="gd-stories-textcard-title"  id="gdStoriesTextTitle"></h2>
          <p  class="gd-stories-textcard-body"   id="gdStoriesTextBody"></p>
        </div>
      </div>

      <!-- Empty state (no stories at all) -->
      <div class="gd-stories-empty" id="gdStoriesEmpty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/><line x1="8" y1="12" x2="16" y2="12"/>
        </svg>
        <h3>No updates yet</h3>
        <p>Daily news, alerts &amp; announcements from the GooseDock team will show here.</p>
      </div>
    </div>

    <!-- Bottom caption (image stories only) -->
    <div class="gd-stories-caption" id="gdStoriesCaption"></div>

  </div>
</dialog>

<style>
/* ═══════════ DIALOG-BASED FULLSCREEN VIEWER ═══════════ */

/* The dialog itself: full viewport, no chrome, transparent. The top-layer
   rendering of showModal() means it's literally impossible for page content
   to appear over or alongside this. */
dialog.gd-stories-viewer{
  /* Reset all native <dialog> defaults. !important is defensive against
     any page CSS that might constrain dialog dimensions. */
  position:fixed !important;
  inset:0 !important;
  top:0 !important; left:0 !important; right:0 !important; bottom:0 !important;
  width:100vw  !important; height:100vh !important;
  width:100dvw !important; height:100dvh !important;
  max-width:none !important; max-height:none !important;
  min-width:100vw !important; min-height:100vh !important;
  padding:0 !important; margin:0 !important; border:0 !important;
  background:transparent !important; color:#FFFEFA;
  overflow:hidden;
  font-family:'Plus Jakarta Sans',sans-serif;
  /* Top layer is implicit when opened via showModal(). z-index is irrelevant
     in the top layer, but set explicitly as a fallback for the setAttribute path. */
  z-index:2147483647 !important;
}
/* When closed, the spec says display:none — keep that. */
dialog.gd-stories-viewer:not([open]){ display:none; }

/* Backdrop: native ::backdrop pseudo-element. Auto-covers everything
   behind the dialog. Single source of truth for the dim layer. */
dialog.gd-stories-viewer::backdrop{
  background:rgba(0,0,0,.86);
  backdrop-filter:blur(8px) saturate(140%);
  -webkit-backdrop-filter:blur(8px) saturate(140%);
}

/* Inner shell — fills the dialog and hosts everything */
.gd-stories-shell{
  position:relative;
  width:100%; height:100%;
  overflow:hidden;
}

/* ── Ambient blurred image background ────────────────────────────── */
.gd-stories-bg{
  position:absolute; inset:-60px; z-index:0;
  background-image: linear-gradient(135deg,#1a1414 0%,#0a0808 100%);
  background-size:cover; background-position:center; background-repeat:no-repeat;
  filter: blur(48px) brightness(.55) saturate(1.3);
  cursor:pointer;
}

/* ── Legibility gradients (top + bottom) ─────────────────────────── */
.gd-stories-grad-top{
  position:absolute; top:0; left:0; right:0; height:170px; z-index:3;
  background:linear-gradient(180deg,rgba(0,0,0,.62) 0%,transparent 100%);
  pointer-events:none;
}
.gd-stories-grad-bot{
  position:absolute; bottom:0; left:0; right:0; height:200px; z-index:3;
  background:linear-gradient(0deg,rgba(0,0,0,.65) 0%,transparent 100%);
  pointer-events:none;
}

/* ── Top progress bars — glossy 4px rods with subtle highlight ─────── */
.gd-stories-bars{
  position:absolute; top:14px; left:20px; right:20px;
  display:flex; gap:6px; z-index:6;
}
.gd-stories-bar{
  flex:1; height:4px;
  background:rgba(255,255,255,.22);
  border-radius:3px; overflow:hidden; position:relative;
  box-shadow:inset 0 1px 0 rgba(0,0,0,.18);
}
.gd-stories-bar-fill{
  position:absolute; left:0; top:0; bottom:0; width:0;
  background:linear-gradient(180deg,#FFFEFA 0%,#FFFEFA 50%,rgba(255,254,250,.92) 100%);
  border-radius:3px;
  box-shadow:0 0 8px rgba(255,255,255,.45);
}
.gd-stories-bar.done   .gd-stories-bar-fill{ width:100%; }
.gd-stories-bar.active .gd-stories-bar-fill{
  animation: gdStoryProgress 5.5s linear forwards;
}
@keyframes gdStoryProgress{ from{width:0} to{width:100%} }

/* ── Header ──────────────────────────────────────────────────────── */
.gd-stories-head{
  position:absolute; top:30px; left:20px; right:20px;
  display:flex; align-items:center; justify-content:space-between; gap:12px;
  z-index:6; color:#FFFEFA;
}
/* Brand cluster — frosted pill containing avatar dot, brand name, meta */
.gd-stories-brand{
  display:inline-flex; align-items:center; gap:10px;
  padding:7px 14px 7px 8px;
  background:rgba(255,255,255,.1);
  border:1px solid rgba(255,255,255,.18);
  border-radius:999px;
  backdrop-filter:blur(14px) saturate(140%);
  -webkit-backdrop-filter:blur(14px) saturate(140%);
  box-shadow:
    0 6px 20px rgba(0,0,0,.35),
    inset 0 1px 0 rgba(255,255,255,.18);
}
/* Pink avatar disc with a "live" ring — replaces the lonely pulse dot */
.gd-stories-brand-dot{
  position:relative;
  display:inline-flex; align-items:center; justify-content:center;
  width:24px; height:24px;
  border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#fb7185,#ec4899 60%,#a83267 100%);
  box-shadow:
    0 0 0 2px rgba(255,255,255,.4),
    0 0 14px rgba(236,72,153,.55),
    inset 0 1px 0 rgba(255,255,255,.3);
  flex-shrink:0;
  animation: gdStoryBlink 2.2s ease-in-out infinite;
}
.gd-stories-brand-dot::before{
  /* Tiny inner white "g" mark gives the avatar a brand feel */
  content:'';
  width:6px; height:6px;
  background:#FFFEFA;
  border-radius:50%;
  box-shadow:0 0 6px rgba(255,255,255,.7);
}
@keyframes gdStoryBlink{
  0%,100%{ box-shadow:0 0 0 2px rgba(255,255,255,.4), 0 0 14px rgba(236,72,153,.55), inset 0 1px 0 rgba(255,255,255,.3); }
  50%    { box-shadow:0 0 0 2px rgba(255,255,255,.4), 0 0 22px rgba(236,72,153,.85), inset 0 1px 0 rgba(255,255,255,.3); }
}
.gd-stories-brand-name{
  font-weight:800; font-size:.95rem; letter-spacing:.3px;
  text-shadow:0 1px 6px rgba(0,0,0,.45);
  line-height:1;
}
/* Right side of header — date chip + close button as a horizontal group */
.gd-stories-head-right{
  display:inline-flex; align-items:center; gap:10px;
}
/* Date pill — its own frosted chip, mirrors the brand pill's material */
.gd-stories-meta{
  display:inline-flex; align-items:center;
  padding:8px 14px;
  background:rgba(255,255,255,.1);
  border:1px solid rgba(255,255,255,.18);
  border-radius:999px;
  backdrop-filter:blur(14px) saturate(140%);
  -webkit-backdrop-filter:blur(14px) saturate(140%);
  font-family:'Inter',sans-serif;
  font-size:.78rem; font-weight:500;
  letter-spacing:.2px;
  color:rgba(255,254,250,.88);
  text-shadow:0 1px 4px rgba(0,0,0,.4);
  line-height:1;
  white-space:nowrap;
  box-shadow:
    0 6px 18px rgba(0,0,0,.32),
    inset 0 1px 0 rgba(255,255,255,.16);
}
/* On phones, hide the date chip to save room — date is still in the caption */
@media (max-width:520px){
  .gd-stories-meta{ display:none; }
}
/* Close button — larger tap target (44px), brighter hover */
.gd-stories-close{
  width:44px; height:44px;
  background:rgba(255,255,255,.14);
  border:1px solid rgba(255,255,255,.24);
  color:#FFFEFA; font-size:1.6rem; line-height:1; cursor:pointer;
  display:inline-flex; align-items:center; justify-content:center;
  border-radius:50%;
  backdrop-filter:blur(14px) saturate(140%);
  -webkit-backdrop-filter:blur(14px) saturate(140%);
  transition: background .2s, transform .2s, box-shadow .2s, border-color .2s;
  box-shadow:
    0 6px 18px rgba(0,0,0,.45),
    inset 0 1px 0 rgba(255,255,255,.18);
}
.gd-stories-close:hover{
  background:rgba(255,255,255,.26);
  border-color:rgba(255,255,255,.4);
  transform:scale(1.08) rotate(90deg);
  box-shadow:
    0 10px 26px rgba(0,0,0,.55),
    inset 0 1px 0 rgba(255,255,255,.28);
}
.gd-stories-close:active{ transform:scale(.96) rotate(90deg); }

/* ── Stage — holds the image. Padded so the image breathes below the
   progress bars at the top and above the caption at the bottom. ── */
.gd-stories-stage{
  position:absolute; inset:0;
  display:flex; align-items:center; justify-content:center;
  padding: 92px 28px 96px;
  box-sizing:border-box;
  z-index:2;
}
.gd-stories-img{
  width:100%; height:100%;
  object-fit:contain;     /* full image always visible, never cropped */
  object-position:center;
  display:none;
  /* Subtle drop-shadow so the image feels lifted above the blurred halo.
     filter:drop-shadow follows the image's transparent edges (unlike box-shadow
     which would shadow the full <img> rect including the empty fitting area). */
  filter: drop-shadow(0 18px 40px rgba(0,0,0,.55)) drop-shadow(0 4px 10px rgba(0,0,0,.35));
}
.gd-stories-img.show{ display:block; animation: gdStoryFade .35s ease; }
@keyframes gdStoryFade{
  from{ opacity:0; transform:scale(.97); }
  to  { opacity:1; transform:scale(1); }
}

/* ── Loader ──────────────────────────────────────────────────────── */
.gd-stories-loader{ display:none; }
.gd-stories-loader.show{ display:flex; align-items:center; justify-content:center; }
.gd-stories-spinner{
  width:44px; height:44px;
  border:3px solid rgba(255,255,255,.22);
  border-top-color:#fff; border-radius:50%;
  animation: gdStorySpin .8s linear infinite;
}
@keyframes gdStorySpin{ to{ transform:rotate(360deg); } }

/* ── Empty state (small floating card) ───────────────────────────── */
.gd-stories-empty{
  display:none;
  text-align:center; color:rgba(255,254,250,.95);
  max-width:440px; padding:40px 32px;
  background:rgba(0,0,0,.45);
  border:1px solid rgba(255,255,255,.14);
  border-radius:18px;
  backdrop-filter:blur(14px);
  -webkit-backdrop-filter:blur(14px);
  box-shadow:0 20px 50px rgba(0,0,0,.5);
}
.gd-stories-empty.show{ display:block; }
.gd-stories-empty svg{ width:64px; height:64px; color:rgba(255,254,250,.55); margin-bottom:18px; }
.gd-stories-empty h3 { margin:0 0 10px; font-size:1.3rem; font-weight:800; color:#FFFEFA; }
.gd-stories-empty p  { margin:0; font-family:'Inter',sans-serif; font-size:.95rem; line-height:1.6; color:rgba(255,254,250,.82); }

/* ── Text-only fallback (fullscreen brand gradient) ──────────────── */
.gd-stories-textcard{
  display:none;
  position:absolute; inset:0; z-index:4;
  align-items:center; justify-content:center;
  padding: 100px 24px 130px;
  box-sizing:border-box;
  background:
    radial-gradient(ellipse 80% 50% at 25% 20%, rgba(44,106,84,.65) 0%, transparent 65%),
    radial-gradient(ellipse 70% 50% at 75% 80%, rgba(192,101,74,.55) 0%, transparent 65%),
    linear-gradient(135deg,#1a1414 0%,#0a0808 100%);
}
.gd-stories-textcard.show{ display:flex; animation: gdStoryFade .35s ease; }
.gd-stories-textcard-inner{ max-width:680px; width:100%; text-align:center; color:#FFFEFA; }
.gd-stories-textcard-badge{
  display:inline-block; padding:6px 16px; margin-bottom:24px;
  background:#c0654a; color:#FFFEFA;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.7rem; font-weight:800;
  letter-spacing:1.8px; text-transform:uppercase;
  border:1px solid rgba(255,255,255,.2);
  box-shadow:0 6px 16px rgba(192,101,74,.5), inset 0 1px 0 rgba(255,255,255,.3);
}
.gd-stories-textcard-title{
  margin:0 0 18px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size: clamp(1.7rem, 4.2vw, 2.6rem);
  font-weight:800; line-height:1.16;
  color:#FFFEFA; letter-spacing:-.5px;
  text-shadow:0 2px 14px rgba(0,0,0,.5);
}
.gd-stories-textcard-body{
  margin:0;
  font-family:'Inter',sans-serif;
  font-size: clamp(1rem, 1.6vw, 1.18rem);
  font-weight:400; line-height:1.65;
  color:rgba(255,254,250,.94);
  white-space:pre-wrap;
  max-height:55vh; overflow-y:auto;
  padding:0 6px;
}

/* ── Caption (image stories) — frosted pill, like the brand chip ────── */
.gd-stories-caption{
  position:absolute; bottom:28px; left:50%;
  transform:translateX(-50%);
  max-width:min(760px, 88vw);
  padding:10px 20px;
  color:#FFFEFA;
  font-family:'Inter',sans-serif;
  font-size: clamp(.92rem, 1.3vw, 1.05rem);
  line-height:1.5; font-weight:500;
  text-align:center;
  z-index:6; display:none;
  background:rgba(0,0,0,.42);
  border:1px solid rgba(255,255,255,.14);
  border-radius:999px;
  backdrop-filter:blur(14px) saturate(140%);
  -webkit-backdrop-filter:blur(14px) saturate(140%);
  box-shadow:
    0 10px 28px rgba(0,0,0,.5),
    inset 0 1px 0 rgba(255,255,255,.16);
  text-shadow:0 1px 4px rgba(0,0,0,.5);
}
.gd-stories-caption.show{ display:block; animation: gdCapIn .35s cubic-bezier(.4,0,.2,1); }
@keyframes gdCapIn{
  from{ opacity:0; transform: translateX(-50%) translateY(8px); }
  to  { opacity:1; transform: translateX(-50%) translateY(0); }
}

/* ── Nav buttons ─────────────────────────────────────────────────── */
.gd-stories-nav{
  position:absolute; top:0; bottom:0; width:35%;
  background:transparent; border:0;
  font-size:0; color:transparent; cursor:pointer;
  z-index:4;
}
.gd-stories-prev{ left:0; }
.gd-stories-next{ right:0; }

@media (min-width:768px){
  .gd-stories-nav{
    top:50%; transform:translateY(-50%);
    width:56px; height:56px;
    background:rgba(255,255,255,.14);
    border:1px solid rgba(255,255,255,.24);
    color:#FFFEFA; font-size:1.8rem; line-height:1;
    border-radius:50%;
    backdrop-filter:blur(12px);
    -webkit-backdrop-filter:blur(12px);
    box-shadow:0 10px 24px rgba(0,0,0,.45);
    transition: background .18s, transform .18s, box-shadow .18s;
    z-index:6;
  }
  .gd-stories-prev{ left:28px; }
  .gd-stories-next{ right:28px; }
  .gd-stories-nav:hover{
    background:rgba(255,255,255,.26);
    transform: translateY(-50%) scale(1.08);
    box-shadow:0 14px 30px rgba(0,0,0,.55);
  }
  .gd-stories-nav:active{ transform: translateY(-50%) scale(.97); }
}

/* ── Mobile chrome tweaks ────────────────────────────────────────── */
@media (max-width:640px){
  .gd-stories-bars{ top:12px; left:14px; right:14px; }
  .gd-stories-head{ top:26px; left:14px; right:14px; }
  .gd-stories-textcard{ padding: 84px 22px 112px; }
  .gd-stories-caption{ bottom:24px; }
  .gd-stories-close{ width:36px; height:36px; font-size:1.35rem; }
}
</style>

<script>
(function(){
  'use strict';

  var viewer    = document.getElementById('gdStoriesViewer');
  var bg        = document.getElementById('gdStoriesBg');
  var bars      = document.getElementById('gdStoriesBars');
  var img       = document.getElementById('gdStoriesImg');
  var loader    = document.getElementById('gdStoriesLoader');
  var empty     = document.getElementById('gdStoriesEmpty');
  var caption   = document.getElementById('gdStoriesCaption');
  var meta      = document.getElementById('gdStoriesMeta');
  var btnPrev   = document.getElementById('gdStoriesPrev');
  var btnNext   = document.getElementById('gdStoriesNext');
  var btnX      = document.getElementById('gdStoriesClose');
  var textCard  = document.getElementById('gdStoriesTextCard');
  var textBadge = document.getElementById('gdStoriesTextBadge');
  var textTitle = document.getElementById('gdStoriesTextTitle');
  var textBody  = document.getElementById('gdStoriesTextBody');

  var TYPE_LABELS = {
    announcement: 'Announcement',
    update:       'Update',
    alert:        'Alert',
    info:         'Info'
  };

  var stories = [];
  var idx = 0;
  var advanceTimer = null;

  function show(el){ el && el.classList.add('show'); }
  function hide(el){ el && el.classList.remove('show'); }

  function setBg(url){
    if (url) {
      bg.style.backgroundImage = 'url("' + String(url).replace(/"/g,'%22') + '")';
    } else {
      bg.style.backgroundImage = 'linear-gradient(135deg,#1a1414 0%,#0a0808 100%)';
    }
  }

  /* ── Open / Close — use native <dialog>.showModal() (top layer) ──── */
  function openViewer(){
    // CRITICAL: move the dialog to <body> as a direct child BEFORE opening it.
    // If any ancestor has transform/filter/perspective/contain, even the top layer
    // can be affected in some browser versions. Body-level placement is bulletproof.
    if (viewer.parentNode !== document.body) {
      document.body.appendChild(viewer);
    }

    if (typeof viewer.showModal !== 'function') {
      console.warn('[GD-Stories] showModal not supported on this browser — falling back to open attribute');
      viewer.setAttribute('open','');
    } else if (viewer.open) {
      console.warn('[GD-Stories] dialog is already open — nothing to do');
    } else {
      try {
        viewer.showModal();
      } catch (e) {
        console.error('[GD-Stories] showModal() threw — falling back to open attribute:', e);
        viewer.setAttribute('open','');
      }
    }
    fetchStories();
  }
  function closeViewer(){
    if (typeof viewer.close === 'function' && viewer.open) {
      viewer.close();
    } else {
      viewer.removeAttribute('open');
    }
    clearTimeout(advanceTimer);
    img.classList.remove('show');
    img.src = '';
    hide(textCard);
    hide(caption);
    setBg(null);
  }

  /* The native "cancel" event fires when user presses ESC — clean up state */
  viewer.addEventListener('cancel', function(e){
    e.preventDefault();        // we'll close ourselves so our cleanup runs
    closeViewer();
  });
  viewer.addEventListener('close', function(){
    // Browser closed the dialog (e.g. via close() called from elsewhere) — run cleanup
    clearTimeout(advanceTimer);
    img.classList.remove('show');
    img.src = '';
    hide(textCard);
    hide(caption);
    setBg(null);
  });

  /* ── Fetch + render stories ─────────────────────────────────────── */
  function fetchStories(){
    show(loader); hide(empty); hide(caption); hide(textCard);
    img.classList.remove('show');
    bars.innerHTML = '';
    setBg(null);
    empty.querySelector('h3').textContent = 'No updates yet';
    empty.querySelector('p').textContent  = 'Daily news, alerts & announcements from the GooseDock team will show here.';

    var url = '/api/status.php?action=list&_=' + Date.now();
    fetch(url, {credentials:'same-origin', cache:'no-store', headers:{'Accept':'application/json'}})
      .then(function(r){ if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
      .then(function(txt){
        var data; try { data = JSON.parse(txt); } catch (e) { throw new Error('Bad JSON: ' + txt.slice(0,80)); }
        hide(loader);
        var arr = (data && data.success && Array.isArray(data.data)) ? data.data : [];
        stories = arr.filter(function(s){ return (s.is_active == 1 || s.is_active === '1'); });
        if (!stories.length){
          show(empty);
          meta.textContent = '';
          return;
        }
        bars.innerHTML = stories.map(function(){
          return '<div class="gd-stories-bar"><div class="gd-stories-bar-fill"></div></div>';
        }).join('');
        idx = 0;
        render();
      })
      .catch(function(err){
        console.warn('[GooseDock stories]', err && err.message ? err.message : err);
        hide(loader); show(empty);
        empty.querySelector('h3').textContent = "Couldn't load updates";
        empty.querySelector('p').textContent  = 'Tap the close button and try again in a moment.';
      });
  }

  function render(){
    if (!stories.length || idx < 0 || idx >= stories.length){ closeViewer(); return; }
    var s = stories[idx];

    // Progress bar state
    var barEls = bars.querySelectorAll('.gd-stories-bar');
    barEls.forEach(function(b, i){
      b.classList.remove('active','done');
      if (i < idx) b.classList.add('done');
      else if (i === idx) b.classList.add('active');
    });

    img.classList.remove('show');
    hide(textCard); hide(empty);

    var title = (s.title   || '').trim();
    var body  = (s.content || '').trim();

    function showTextFallback(){
      img.classList.remove('show');
      img.removeAttribute('src');
      setBg(null);
      textBadge.textContent = TYPE_LABELS[s.status_type] || (s.status_type || 'Update').toUpperCase();
      textTitle.textContent = title || 'GooseDock Update';
      textBody.textContent  = body  || '';
      textBody.style.display = body ? '' : 'none';
      show(textCard);
    }

    if (s.image_url) {
      setBg(s.image_url);
      // Meaningful alt for screen readers (and as fallback when image is broken)
      img.alt     = title || body || 'GooseDock daily update';
      img.onload  = function(){ hide(textCard); img.classList.add('show'); };
      img.onerror = function(){ showTextFallback(); };
      img.src     = s.image_url;
    } else {
      showTextFallback();
    }

    // Preload the NEXT story's image into browser cache so navigation feels instant
    if (idx + 1 < stories.length && stories[idx + 1].image_url) {
      try {
        var preloader = new Image();
        preloader.src = stories[idx + 1].image_url;
      } catch(_){}
    }

    // Caption when an image is shown
    var cap = (body || title).trim();
    if (cap && s.image_url){ caption.textContent = cap; show(caption); }
    else hide(caption);

    // Meta date — standalone pill now, so drop the leading "· " separator
    var when = s.created_at ? new Date(String(s.created_at).replace(' ','T')) : null;
    meta.textContent = (when && !isNaN(when))
      ? when.toLocaleDateString('en-IN',{day:'2-digit',month:'short'}) + ' · ' + when.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'})
      : '';

    // Record view (fire and forget)
    var fd = new FormData();
    fd.append('action','view'); fd.append('status_id', s.id);
    fetch('/api/status.php', {method:'POST', body:fd, credentials:'same-origin'}).catch(function(){});

    // Auto-advance
    clearTimeout(advanceTimer);
    advanceTimer = setTimeout(function(){ next(); }, 5500);
  }
  function next(){ idx++; if (idx >= stories.length) closeViewer(); else render(); }
  function prev(){ if (idx <= 0) return; idx--; render(); }

  /* ── Event wiring ──────────────────────────────────────────────── */
  btnNext.addEventListener('click', function(e){ e.stopPropagation(); next(); });
  btnPrev.addEventListener('click', function(e){ e.stopPropagation(); prev(); });
  btnX.addEventListener('click', closeViewer);

  // Click on the ambient blurred bg = close
  bg.addEventListener('click', closeViewer);

  // Click on the dialog itself (outside the shell) = close.
  // This catches clicks on the ::backdrop area in browsers that route those
  // through the dialog element.
  viewer.addEventListener('click', function(e){
    if (e.target === viewer) closeViewer();
  });

  // Arrow keys to navigate (ESC is handled by native cancel event)
  document.addEventListener('keydown', function(e){
    if (!viewer.open) return;
    if (e.key === 'ArrowRight') next();
    if (e.key === 'ArrowLeft')  prev();
  });

  /* ── Press-and-hold to pause (Instagram-style) ─────────────────── */
  function isChromeTarget(t){
    return !!(t && (t.closest('button') || t.closest('.gd-stories-head') || t.closest('.gd-stories-bars') || t.closest('.gd-stories-nav')));
  }
  function pauseStory(e){
    if (isChromeTarget(e.target)) return;
    var activeFill = bars.querySelector('.gd-stories-bar.active .gd-stories-bar-fill');
    if (activeFill) activeFill.style.animationPlayState = 'paused';
    clearTimeout(advanceTimer);
    advanceTimer = null;
  }
  function resumeStory(){
    var activeFill = bars.querySelector('.gd-stories-bar.active .gd-stories-bar-fill');
    if (!activeFill) return;
    if (advanceTimer) return;
    var w  = parseFloat(getComputedStyle(activeFill).width) || 0;
    var pw = activeFill.parentElement.clientWidth || 1;
    var pct = Math.max(0, Math.min(1, w / pw));
    var remaining = Math.max(500, (1 - pct) * 5500);
    activeFill.style.animationPlayState = 'running';
    advanceTimer = setTimeout(next, remaining);
  }
  viewer.addEventListener('pointerdown',   pauseStory);
  viewer.addEventListener('pointerup',     resumeStory);
  viewer.addEventListener('pointercancel', resumeStory);
  viewer.addEventListener('pointerleave',  resumeStory);

  /* ── Wire up every .gd-story-btn on the page ───────────────────── */
  function bindStoryButtons(){
    document.querySelectorAll('.gd-story-btn').forEach(function(b){
      if (b.dataset.gdBound) return;
      b.dataset.gdBound = '1';
      if (b.getAttribute('onclick') && b.getAttribute('onclick').indexOf('alert') !== -1){
        b.removeAttribute('onclick');
      }
      b.addEventListener('click', function(e){ e.preventDefault(); openViewer(); });
    });
  }
  if (document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', bindStoryButtons);
  } else {
    bindStoryButtons();
  }
  setTimeout(bindStoryButtons, 1500);

  // Public hook for manual triggers
  window.gdOpenStories = openViewer;
})();
</script>
