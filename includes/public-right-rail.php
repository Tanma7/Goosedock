<?php
/**
 * GooseDock — Public Right Rail (Our Vendors)
 * Matches home.php's `.vendor-ad-panel` exactly.
 */
if (!defined('APP_URL')) { require_once __DIR__ . '/../config/config.php'; }
if (!defined('DB_INCLUDED')) { require_once __DIR__ . '/../config/db.php'; define('DB_INCLUDED', true); }
if (!function_exists('uploadUrl')) { require_once __DIR__ . '/../config/auth.php'; }

/* Pull live internal vendors (featured first) — 4 cards */
$__prrDb = getDB();
try {
    $__prrStmt = $__prrDb->query(
        "SELECT name, category, city, state, public_id, is_featured, services, logo_path
         FROM vendors WHERE status='active'
         ORDER BY is_featured DESC, created_at DESC LIMIT 4"
    );
    $__prrRows = $__prrStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $__prrRows = []; }

$__prrPalette = ['#2c6a54','#c0654a','#1a1414','#2c6a54'];
$__prrVendors = [];
foreach ($__prrRows as $i => $r) {
    $svcs = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$r['services']))));
    $__prrVendors[] = [
        'init'     => strtoupper(substr($r['name'], 0, 2)),
        'bg'       => $__prrPalette[$i % count($__prrPalette)],
        'name'     => $r['name'],
        'city'     => trim(($r['city'] ?? '') . ($r['state'] ? ', ' . $r['state'] : '')),
        'category' => $r['category'] ?? '',
        'services' => array_slice($svcs, 0, 3),
        'pid'      => $r['public_id'] ?? '',
        'logo'     => $r['logo_path'] ?? '',
    ];
}
/* Fallback if no DB vendors yet */
if (!$__prrVendors) {
    $__prrVendors = [
        ['init'=>'KU','bg'=>'#2c6a54','name'=>'Kohinoor Uniforms','city'=>'Delhi','category'=>'Uniforms','services'=>['Security Uniforms','Jackets','Caps'],'pid'=>''],
        ['init'=>'ST','bg'=>'#c0654a','name'=>'ShieldTech CCTV','city'=>'Mumbai, MH','category'=>'CCTV','services'=>['CCTV Setup','AMC','NVR'],'pid'=>''],
    ];
}
// Marquee needs ≥ 2 unique items to scroll seamlessly. With only 1 vendor we'd render the
// same card twice (looks like a duplicate), so just skip the duplication.
$__prrLoop = (count($__prrVendors) > 1)
    ? array_merge($__prrVendors, $__prrVendors)
    : $__prrVendors;
?>
<aside class="gd-public-right-rail vendor-ad-panel">
  <div class="vap-header">
    <div class="vap-header-left">
      <span class="gd-rail-3dicon gd-rail-3dicon--vendor" aria-hidden="true">
        <svg viewBox="0 0 48 48" fill="none">
          <defs>
            <linearGradient id="gdVndCoral" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%"  stop-color="#e98864"/>
              <stop offset="55%" stop-color="#c0654a"/>
              <stop offset="100%" stop-color="#7d3a25"/>
            </linearGradient>
            <linearGradient id="gdVndGloss" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%"  stop-color="#ffffff" stop-opacity=".6"/>
              <stop offset="60%" stop-color="#ffffff" stop-opacity=".05"/>
              <stop offset="100%" stop-color="#ffffff" stop-opacity="0"/>
            </linearGradient>
            <linearGradient id="gdVndGreen" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%"  stop-color="#3a8e72"/>
              <stop offset="100%" stop-color="#1d4a3a"/>
            </linearGradient>
          </defs>
          <!-- Storefront awning back -->
          <path d="M8 14 L40 14 L36 22 L12 22 Z" fill="url(#gdVndCoral)" stroke="rgba(255,255,255,.35)" stroke-width=".8"/>
          <!-- Awning gloss -->
          <path d="M8 14 L40 14 L36 22 L12 22 Z" fill="url(#gdVndGloss)"/>
          <!-- Awning stripes -->
          <path d="M16 14 L14 22 M22 14 L20 22 M28 14 L26 22 M34 14 L32 22" stroke="rgba(255,255,255,.45)" stroke-width="1.1" stroke-linecap="round"/>
          <!-- Building body -->
          <rect x="12" y="22" width="24" height="20" rx="2" fill="url(#gdVndGreen)" stroke="rgba(255,255,255,.32)" stroke-width=".8"/>
          <!-- Windows -->
          <rect x="15" y="25" width="6" height="6" rx="1" fill="rgba(255,255,255,.85)"/>
          <rect x="27" y="25" width="6" height="6" rx="1" fill="rgba(255,255,255,.85)"/>
          <rect x="15" y="25" width="6" height="6" rx="1" fill="url(#gdVndGloss)"/>
          <rect x="27" y="25" width="6" height="6" rx="1" fill="url(#gdVndGloss)"/>
          <!-- Door -->
          <path d="M21 42 V34 A3 3 0 0 1 27 34 V42 Z" fill="rgba(255,255,255,.15)" stroke="rgba(255,255,255,.5)" stroke-width=".7"/>
          <!-- Verified star badge -->
          <circle cx="38" cy="38" r="5.5" fill="url(#gdVndCoral)" stroke="rgba(255,255,255,.6)" stroke-width="1"/>
          <path d="M38 35 L38.9 36.9 L41 37.2 L39.5 38.6 L39.9 40.7 L38 39.7 L36.1 40.7 L36.5 38.6 L35 37.2 L37.1 36.9 Z" fill="#fff"/>
        </svg>
      </span>
      <div class="vap-title-group">
        <span class="vap-title">Registered Vendors</span>
        <span class="vap-subtitle"><span class="vap-live-mini"></span>GooseDock Verified</span>
      </div>
    </div>
  </div>

  <div class="vap-slides-wrap">
    <div class="vap-track" style="animation:vendorScroll 14s linear infinite">
      <?php foreach ($__prrLoop as $v): ?>
      <?php $__prrLink = $v['pid'] ? (APP_URL . '/profile/vendor.php?id=' . urlencode($v['pid'])) : (APP_URL . '/vendors.php'); ?>
      <div class="vap-slide"
           onclick="if(!event.target.closest('a,button')) window.location='<?= htmlspecialchars($__prrLink) ?>'"
           style="cursor:pointer">
        <a href="<?= htmlspecialchars($__prrLink) ?>" class="vap-eye" title="View profile">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
        </a>
        <div class="vap-slide-head">
          <span class="vap-mini-logo" aria-hidden="true">
            <?php if (!empty($v['logo'])): ?>
              <img src="<?= htmlspecialchars(uploadUrl($v['logo'])) ?>" alt="" onerror="this.src='<?= APP_URL ?>/assets/img/logo.png'">
            <?php else: ?>
              <img src="<?= APP_URL ?>/assets/img/logo.png" alt="">
            <?php endif; ?>
          </span>
          <div class="vap-info">
            <div class="vap-name"><?= htmlspecialchars($v['name']) ?></div>
            <div class="vap-city">
              <svg class="icn-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:10px;height:10px;"><path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
              <?= htmlspecialchars($v['city']) ?>
            </div>
            <?php if (!empty($v['pid'])): ?>
              <div class="vap-pid-chip" title="Vendor ID"><?= htmlspecialchars(strtoupper($v['pid'])) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <div class="vap-services">
          <?php foreach ($v['services'] as $s): ?>
            <span class="vap-stag"><?= htmlspecialchars($s) ?></span>
          <?php endforeach; ?>
        </div>
        <a href="<?= htmlspecialchars($__prrLink) ?>" class="vap-contact-btn">Contact Now →</a>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <a href="<?= APP_URL ?>/vendors.php" class="vap-footer">See all vendors →</a>
</aside>

<style>
/* Fixed-positioned public right rail — matches home.php .vendor-ad-panel */
.gd-public-right-rail.vendor-ad-panel {
  position:fixed; top:var(--gd-header-bottom,120px); right:0; bottom:0;
  width:300px; z-index:30;
  background:#fff;
  border:1px solid rgba(44,106,84,.18);
  border-top:none;
  border-right:3px solid #c0654a;
  border-radius:0;
  display:flex; flex-direction:column; overflow:hidden;
  box-shadow:-6px 0 24px rgba(44,106,84,.08), 0 4px 12px rgba(0,0,0,.05);
}

.gd-public-right-rail .vap-header{display:flex;align-items:center;justify-content:space-between;padding:16px 18px;background:rgba(192,101,74,.08);border-bottom:2px solid #c0654a;flex-shrink:0;gap:12px;position:relative;overflow:hidden}
.gd-public-right-rail .vap-header::before{content:'';position:absolute;top:0;right:0;width:60px;height:100%;background:rgba(192,101,74,.06);clip-path:polygon(40% 0,100% 0,100% 100%,0 100%);pointer-events:none}
.gd-public-right-rail .vap-header-left{display:flex;align-items:center;gap:11px;min-width:0;position:relative;z-index:1}
/* Circular 3D colorful icon — emerald orb */
.gd-public-right-rail .vap-header-icon{
  width:44px;height:44px;border-radius:50%;
  background:#2c6a54;
  border:none;
  display:flex;align-items:center;justify-content:center;flex-shrink:0;
  color:#FAF9F5;
  box-shadow:0 3px 8px rgba(44,106,84,.22);
  transform:none;
  transition:transform .25s ease;
  position:relative;z-index:1;
}
.gd-public-right-rail .vap-header-icon svg{width:20px;height:20px;filter:none;stroke:#FAF9F5}
.gd-public-right-rail .vap-header:hover .vap-header-icon{transform:scale(1.06)}
.gd-public-right-rail .vap-title-group{display:flex;flex-direction:column;min-width:0}
.gd-public-right-rail .vap-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;color:#1a1414;letter-spacing:-.3px;line-height:1.1}
.gd-public-right-rail .vap-subtitle{display:inline-flex;align-items:center;gap:6px;font-size:.62rem;color:#c0654a;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;margin-top:4px}
.gd-public-right-rail .vap-live-mini{display:inline-block;width:8px;height:8px;background:#4d6530;border-radius:50%;flex-shrink:0;animation:prrBlink 1.5s infinite;box-shadow:0 0 0 2px rgba(77,101,48,.18),0 0 8px rgba(77,101,48,.6)}
@keyframes prrBlink{0%,100%{opacity:1}50%{opacity:.35}}
.gd-public-right-rail .vap-view-all{display:inline-flex;align-items:center;gap:4px;color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;text-transform:uppercase;letter-spacing:1.2px;padding:6px 10px;background:rgba(255,250,240,.7);border:1px solid #c0654a;transition:all .2s;box-shadow:0 3px 8px rgba(192,101,74,.15),inset 0 1px 0 rgba(255,255,255,.5);text-decoration:none;white-space:nowrap}
.gd-public-right-rail .vap-view-all:hover{background:#c0654a;color:#fff;transform:translateY(-1px)}

.gd-public-right-rail .vap-slides-wrap{flex:1;min-height:0;overflow:hidden;position:relative}
.gd-public-right-rail .vap-track{display:flex;flex-direction:column}
.gd-public-right-rail .vap-slides-wrap:hover .vap-track{animation-play-state:paused !important}
@keyframes vendorScroll{0%{transform:translateY(0)}100%{transform:translateY(-50%)}}

.gd-public-right-rail .vap-slide{padding:16px 14px 14px;border:1px solid rgba(0,0,0,.1);border-top:3px solid #c0654a;background:rgba(255,250,240,.88);display:flex;flex-direction:column;gap:9px;flex-shrink:0;transition:all .35s cubic-bezier(.4,0,.2,1);position:relative;margin:0 8px 10px;box-shadow:0 10px 24px rgba(0,0,0,.1),0 3px 8px rgba(0,0,0,.06),inset 0 1px 0 rgba(255,255,255,.85),inset 0 -2px 0 rgba(192,101,74,.08)}
.gd-public-right-rail .vap-slide::after{content:'★ FEATURED';position:absolute;bottom:14px;left:14px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.48rem;font-weight:800;letter-spacing:1.3px;color:rgba(192,101,74,.6);text-transform:uppercase;pointer-events:none}
.gd-public-right-rail .vap-slide:hover{transform:translateY(-3px);border-color:rgba(192,101,74,.4);border-top-color:#2c6a54;box-shadow:0 20px 40px rgba(192,101,74,.18),0 6px 14px rgba(0,0,0,.1);z-index:2;background:rgba(255,250,240,1)}
/* Eye icon — small flat coral chip */
.gd-public-right-rail .vap-eye{
  position:absolute;top:12px;right:12px;
  width:24px;height:24px;
  display:inline-flex;align-items:center;justify-content:center;
  color:#FFF7F1;
  background:#c0654a;
  background-image:none;
  border:1px solid #c0654a;
  border-radius:0;
  box-shadow:none;
  cursor:pointer;z-index:2;text-decoration:none;
  transition:all .2s cubic-bezier(.4,0,.2,1);
}
.gd-public-right-rail .vap-eye svg{width:12px;height:12px}
.gd-public-right-rail .vap-eye:hover{
  color:#FFF7F1;
  background:#c0654a;
  border-color:#2c6a54;
  transform:translateY(-1px);
  box-shadow:0 3px 8px rgba(44,106,84,.22);
}

.gd-public-right-rail .vap-slide-head{display:flex;align-items:center;gap:10px;padding-right:32px}
.gd-public-right-rail .vap-avatar-wrap{position:relative;flex-shrink:0}
.gd-public-right-rail .vap-avatar{width:42px;height:42px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:800;color:#fff;box-shadow:0 8px 20px rgba(0,0,0,.12),0 2px 6px rgba(0,0,0,.07),inset 0 2px 0 rgba(255,255,255,.28),inset 0 -2px 0 rgba(0,0,0,.08);transition:transform .3s}
.gd-public-right-rail .vap-slide:hover .vap-avatar{transform:scale(1.06)}
.gd-public-right-rail .vap-psara-badge{position:absolute;bottom:-2px;right:-2px;width:18px;height:18px;background:#4d6530;border-radius:50%;border:2px solid rgba(255,250,240,1);display:flex;align-items:center;justify-content:center;color:#fff;box-shadow:0 3px 8px rgba(77,101,48,.55),inset 0 1px 0 rgba(255,255,255,.3)}
.gd-public-right-rail .vap-psara-badge svg{width:9px;height:9px;filter:drop-shadow(0 1px 1px rgba(0,0,0,.1))}
.gd-public-right-rail .vap-info{flex:1;min-width:0}
.gd-public-right-rail .vap-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:700;color:#1a1414;letter-spacing:-.1px;line-height:1.25;overflow-wrap:break-word;word-break:break-word}
.gd-public-right-rail .vap-city{color:rgba(0,0,0,.5);font-family:'Inter',sans-serif;font-size:.68rem;margin-top:2px;display:flex;align-items:center;gap:3px}
.gd-public-right-rail .vap-city svg{color:#c0654a}

.gd-public-right-rail .vap-services{display:flex;flex-wrap:wrap;gap:5px}
.gd-public-right-rail .vap-stag{display:inline-flex;align-items:center;gap:5px;background:rgba(255,250,240,1);border:1px solid rgba(192,101,74,.3);color:#1a1414;padding:3px 9px 4px 7px;font-family:'Inter',sans-serif;font-size:.6rem;font-weight:700;letter-spacing:.2px;transition:all .25s;box-shadow:0 3px 8px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.9),inset 0 -1px 0 rgba(192,101,74,.12)}
.gd-public-right-rail .vap-stag::before{content:'';width:4px;height:4px;background:#c0654a;flex-shrink:0;box-shadow:0 1px 2px rgba(192,101,74,.5)}
.gd-public-right-rail .vap-stag:hover{transform:translateY(-1px);border-color:#c0654a;color:#2c6a54}

/* View Profile — small flat emerald chip */
.gd-public-right-rail .vap-contact-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:4px;
  align-self:flex-end;
  height:24px;padding:0 9px;
  color:#FAF9F5;
  background:#2c6a54;
  background-image:none;
  border:1px solid #2c6a54;
  border-radius:0;
  box-shadow:none;
  text-shadow:none;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.56rem;font-weight:800;
  letter-spacing:.3px;text-transform:uppercase;text-decoration:none;
  white-space:nowrap;
  transition:all .2s cubic-bezier(.4,0,.2,1);
}
.gd-public-right-rail .vap-contact-btn:hover{
  color:#FFF7F1;
  background:#2c6a54;
  border-color:#c0654a;
  transform:translateY(-1px);
  box-shadow:0 3px 8px rgba(192,101,74,.22);
}

/* See all vendors — emerald fill, white text
   In-flow flex item at the bottom of the rail — always visible regardless of card height. */
.gd-public-right-rail .vap-footer{
  display:flex !important;align-items:center;justify-content:center;gap:8px;
  position:relative;
  margin:10px 14px 14px;
  padding:11px 22px;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 100%);
  color:#fffbf2 !important;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.72rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;
  border:1px solid #2c6a54;
  border-bottom:2px solid #c0654a;
  border-radius:0;
  text-decoration:none;flex-shrink:0;z-index:5;
  overflow:hidden;
  box-shadow:0 6px 14px rgba(44,106,84,.32),
             0 2px 4px rgba(0,0,0,.06),
             inset 0 1px 0 rgba(255,255,255,.18),
             inset 0 -1px 0 rgba(0,0,0,.12);
  transition:transform .22s cubic-bezier(.4,0,.2,1),box-shadow .22s cubic-bezier(.4,0,.2,1);
}
.gd-public-right-rail .vap-footer::before{
  content:'';position:absolute;top:0;left:-100%;width:40%;height:100%;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.18),transparent);
  animation:plrViewAllShine 4s ease-in-out infinite;
}
.gd-public-right-rail .vap-footer:hover{
  transform:translateY(-1px);
  box-shadow:0 12px 22px rgba(44,106,84,.45),
             0 3px 6px rgba(0,0,0,.07),
             inset 0 1px 0 rgba(255,255,255,.22) !important;
}
.gd-public-right-rail .vap-footer:active{transform:translateY(0)}

/* Round eye button on vendor cards */
.gd-public-right-rail .vap-eye{
  border-radius:50% !important;
}

/* Tablet + desktop-view-on-mobile (≤1100px): shrink rail width */
@media (max-width:1100px) and (min-width:769px){
  .gd-public-right-rail.vendor-ad-panel{width:230px}
}
@media (max-width:900px) and (min-width:769px){
  .gd-public-right-rail.vendor-ad-panel{width:190px}
  .gd-public-right-rail .vap-title{font-size:.78rem}
  .gd-public-right-rail .vap-header{padding:10px 12px}
}

/* Mobile + Tablet (≤768px) — unpin rail, stack inline AFTER main content,
   change inner cards to HORIZONTAL sliding strip */
@media (max-width:768px){
  .gd-public-right-rail.vendor-ad-panel{
    order:2 !important;
    position:static !important;
    width:calc(100% - 24px) !important;
    max-width:700px !important;
    height:auto !important;
    max-height:none !important;
    margin:18px auto !important;
    top:auto !important; right:auto !important; bottom:auto !important;
    border-left:3px solid #c0654a !important;
  }
  .gd-public-right-rail .vap-slides-wrap{
    overflow-x:auto !important;
    overflow-y:hidden !important;
    -webkit-overflow-scrolling:touch;
    scroll-snap-type:x mandatory;
    scrollbar-width:none;
    height:auto !important;
  }
  .gd-public-right-rail .vap-slides-wrap::-webkit-scrollbar{display:none}
  .gd-public-right-rail .vap-track{
    flex-direction:row !important;
    animation:vendorScrollX 30s linear infinite !important;
    width:max-content !important;
    gap:10px;
    padding:10px;
  }
  .gd-public-right-rail .vap-slides-wrap:hover .vap-track{animation-play-state:paused !important}
  .gd-public-right-rail .vap-slide{
    flex:0 0 280px !important;
    width:280px !important;
    margin:0 !important;
    scroll-snap-align:start;
  }
  @keyframes vendorScrollX {
    0%   { transform: translateX(0); }
    100% { transform: translateX(-50%); }
  }
}
@media (max-width:480px){
  .gd-public-right-rail.vendor-ad-panel{margin:14px auto !important;width:calc(100% - 16px) !important}
  .gd-public-right-rail .vap-slide{flex:0 0 240px !important;width:240px !important}
}

/* Mobile: rail is unpinned (static) — revert See All button to in-flow,
   and remove the wrap bottom padding reserved for the pinned button */
@media (max-width:768px){
  .gd-public-right-rail .vap-footer{
    margin:14px !important;
  }
}
</style>
<style>
/* Vendor ID chip — matches tender ID in left rail */
.gd-public-right-rail .vap-pid-chip{
  display:inline-flex;align-items:center;
  margin-top:4px;
  padding:1px 7px;
  background:rgba(44,106,84,.08);
  color:#2c6a54;
  font-family:'Inter',monospace;
  font-size:.54rem;font-weight:700;
  letter-spacing:.4px;
  border:1px solid rgba(44,106,84,.28);
  border-radius:3px;
  box-shadow:inset 0 1px 0 rgba(255,255,255,.5);
  white-space:nowrap;
  line-height:1.4;
}
.gd-public-right-rail .vap-slide:hover .vap-pid-chip{
  background:#2c6a54;
  color:#FAF9F5;
  border-color:#2c6a54;
  box-shadow:0 2px 6px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.18);
}
</style>
<style>
/* Small flat vendor logo with golden stroke border */
.gd-public-right-rail .vap-mini-logo{
  display:inline-flex;align-items:center;justify-content:center;
  width:32px;height:32px;
  flex-shrink:0;
  background:#FFFEFA;
  border:1.5px solid #c8a042;
  border-radius:50%;
  overflow:hidden;
  box-shadow:none;
  transition:transform .25s ease,border-color .25s ease;
}
.gd-public-right-rail .vap-mini-logo img{
  width:100%;height:100%;object-fit:contain;
  padding:3px;display:block;
  filter:none;
}
.gd-public-right-rail .vap-slide:hover .vap-mini-logo{
  transform:scale(1.06);
  border-color:#e0b550;
}
.gd-public-right-rail .vap-slide-head{
  display:flex;align-items:center;gap:10px;
  padding-right:32px;   /* keep clear of the absolutely-positioned eye icon */
}
</style>
<style>
.gd-public-right-rail .vap-header,
.gd-public-right-rail .vap-header-left{justify-content:center !important;text-align:center !important}
.gd-public-right-rail .vap-title-group{align-items:center !important;text-align:center}
.gd-public-right-rail .vap-subtitle{justify-content:center}
</style>
