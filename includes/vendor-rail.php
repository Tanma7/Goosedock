<?php
/**
 * GooseDock — Shared Vendor Rail (right sidebar for dashboards)
 * Mirrors the homepage "Our Vendors" scrolling panel exactly.
 * Include once per dashboard. Self-contained HTML + CSS.
 */
if (!defined('APP_URL')) { require_once __DIR__ . '/../config/config.php'; }
if (!function_exists('getDB')) { require_once __DIR__ . '/../config/db.php'; }

/* Pull live internal vendors */
try {
    $__vrStmt = getDB()->query(
        "SELECT name, category, city, state, public_id, services, logo_path
         FROM vendors WHERE status='active'
         ORDER BY created_at DESC LIMIT 6"
    );
    $__vrRows = $__vrStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $__vrRows = []; }

$__vrPalette = ['#2c6a54','#c0654a','#1a1414','#2c6a54','#c0654a','#4d6530'];
$rail_vendors = [];
foreach ($__vrRows as $i => $r) {
    $svcs = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$r['services']))));
    /* Build logo URL from logo_path (relative to /uploads/) — null when vendor hasn't uploaded one */
    $logoUrl = '';
    if (!empty($r['logo_path']) && function_exists('uploadUrl')) {
        $logoUrl = uploadUrl($r['logo_path']);
    } elseif (!empty($r['logo_path'])) {
        $logoUrl = APP_URL . '/uploads/' . ltrim((string)$r['logo_path'], '/');
    }
    $rail_vendors[] = [
        strtoupper(substr($r['name'], 0, 2)),
        $__vrPalette[$i % count($__vrPalette)],
        $r['name'],
        trim(($r['city'] ?? '') . ($r['state'] ? ', ' . $r['state'] : '')),
        array_slice($svcs, 0, 3),
        $r['public_id'] ?? '',
        $r['category'] ?? '',
        $logoUrl,
    ];
}
/* Fallback if DB empty */
if (!$rail_vendors) {
    $rail_vendors = [
        ['KU','#2c6a54','Kohinoor Uniforms','Delhi',['Uniforms','Jackets','Caps'],'','',''],
        ['ST','#c0654a','ShieldTech CCTV','Mumbai, MH',['CCTV','AMC','NVR'],'','',''],
    ];
}
?>
<aside class="gd-vendor-rail" id="gdVendorRail">
  <div class="vap-header">
    <div class="vap-header-left">
      <span class="gd-rail-3dicon gd-rail-3dicon--vendor" aria-hidden="true">
        <svg viewBox="0 0 48 48" fill="none">
          <defs>
            <linearGradient id="gdVndCoralVR" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%"  stop-color="#e98864"/>
              <stop offset="55%" stop-color="#c0654a"/>
              <stop offset="100%" stop-color="#7d3a25"/>
            </linearGradient>
            <linearGradient id="gdVndGlossVR" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%"  stop-color="#ffffff" stop-opacity=".6"/>
              <stop offset="60%" stop-color="#ffffff" stop-opacity=".05"/>
              <stop offset="100%" stop-color="#ffffff" stop-opacity="0"/>
            </linearGradient>
            <linearGradient id="gdVndGreenVR" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%"  stop-color="#3a8e72"/>
              <stop offset="100%" stop-color="#1d4a3a"/>
            </linearGradient>
          </defs>
          <path d="M8 14 L40 14 L36 22 L12 22 Z" fill="url(#gdVndCoralVR)" stroke="rgba(255,255,255,.35)" stroke-width=".8"/>
          <path d="M8 14 L40 14 L36 22 L12 22 Z" fill="url(#gdVndGlossVR)"/>
          <path d="M16 14 L14 22 M22 14 L20 22 M28 14 L26 22 M34 14 L32 22" stroke="rgba(255,255,255,.45)" stroke-width="1.1" stroke-linecap="round"/>
          <rect x="12" y="22" width="24" height="20" rx="2" fill="url(#gdVndGreenVR)" stroke="rgba(255,255,255,.32)" stroke-width=".8"/>
          <rect x="15" y="25" width="6" height="6" rx="1" fill="rgba(255,255,255,.85)"/>
          <rect x="27" y="25" width="6" height="6" rx="1" fill="rgba(255,255,255,.85)"/>
          <rect x="15" y="25" width="6" height="6" rx="1" fill="url(#gdVndGlossVR)"/>
          <rect x="27" y="25" width="6" height="6" rx="1" fill="url(#gdVndGlossVR)"/>
          <path d="M21 42 V34 A3 3 0 0 1 27 34 V42 Z" fill="rgba(255,255,255,.15)" stroke="rgba(255,255,255,.5)" stroke-width=".7"/>
          <circle cx="38" cy="38" r="5.5" fill="url(#gdVndCoralVR)" stroke="rgba(255,255,255,.6)" stroke-width="1"/>
          <path d="M38 35 L38.9 36.9 L41 37.2 L39.5 38.6 L39.9 40.7 L38 39.7 L36.1 40.7 L36.5 38.6 L35 37.2 L37.1 36.9 Z" fill="#fff"/>
        </svg>
      </span>
      <div class="vap-title-group">
        <span class="vap-title">Registered Vendors</span>
        <span class="vap-subtitle"><span class="vap-live-dot"></span>GooseDock Verified</span>
      </div>
    </div>
  </div>

  <?php
    /* Only loop/animate if there are enough vendors to need scrolling.
       With 1-2 vendors the duplicate copies are visible simultaneously — show them once, no animation. */
    $__vrShouldScroll = count($rail_vendors) >= 3;
    $__vrLoops = $__vrShouldScroll ? 2 : 1;
    $__vrAnim  = $__vrShouldScroll ? 'animation:vendorScroll 14s linear infinite' : '';
  ?>
  <div class="vap-slides-wrap">
    <div class="vap-track" style="<?= $__vrAnim ?>">

      <?php
      // Emit twice for seamless loop (only when >= 3 vendors)
      for ($_loop = 0; $_loop < $__vrLoops; $_loop++):
        foreach ($rail_vendors as $v):
          list($init,$bg,$name,$city,$services,$pid,$category,$logoUrl) = array_pad($v, 8, '');
          $__vrLink = $pid ? (APP_URL . '/profile/vendor.php?id=' . urlencode($pid)) : (APP_URL . '/vendors.php');
      ?>
        <div class="vap-slide">
          <a href="<?= htmlspecialchars($__vrLink) ?>" class="vap-eye" title="View profile">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
          </a>
          <div class="vap-slide-head">
            <div class="vap-avatar-wrap">
              <?php if (!empty($logoUrl)): ?>
                <div class="vap-avatar vap-avatar-logo" style="background:#fff;border:1px solid rgba(0,0,0,.08)">
                  <img src="<?= htmlspecialchars($logoUrl) ?>" alt="<?= htmlspecialchars($name) ?>" loading="lazy"
                       onerror="this.parentNode.innerHTML='<?= htmlspecialchars($init, ENT_QUOTES) ?>';this.parentNode.classList.remove('vap-avatar-logo');this.parentNode.style.background='<?= $bg ?>';this.parentNode.style.color='#fff';this.parentNode.style.border='none'">
                </div>
              <?php else: ?>
                <div class="vap-avatar" style="background:<?= $bg ?>"><?= htmlspecialchars($init) ?></div>
              <?php endif; ?>
              <span class="vap-psara-badge" title="Verified Vendor">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
              </span>
            </div>
            <div class="vap-info">
              <div class="vap-name"><?= htmlspecialchars($name) ?></div>
              <div class="vap-city">
                <svg class="icn-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                <?= htmlspecialchars($city ?: $category) ?>
              </div>
            </div>
          </div>
          <div class="vap-services">
            <?php foreach ($services as $svc): ?>
              <span class="vap-stag"><?= htmlspecialchars($svc) ?></span>
            <?php endforeach; ?>
          </div>
          <a href="<?= htmlspecialchars($__vrLink) ?>" class="vap-contact-btn">Contact Now →</a>
        </div>
      <?php endforeach; endfor; ?>

    </div>
  </div>
  <a href="<?= APP_URL ?>/vendors.php" class="vap-footer">See All Vendors →</a>
</aside>

<style>
/* ═══════════ GooseDock Vendor Rail (right side) ═══════════ */
body.has-vendor-rail .main-content { padding-right: 300px; }
body.has-vendor-rail.sidebar-collapsed .main-content { padding-right: 300px; }

.gd-vendor-rail{
  position:fixed; top:0; right:0; bottom:0;
  width:300px; z-index:40;
  background:linear-gradient(180deg,#fffbf2 0%,#fff 100%);
  border:1px solid rgba(26,20,20,.1);
  border-right:none;
  border-left:3px solid #c0654a;
  display:flex; flex-direction:column; overflow:hidden;
  box-shadow:-12px 0 28px rgba(44,106,84,.08);
}

.gd-vendor-rail .vap-header{
  display:flex;align-items:center;justify-content:space-between;
  padding:14px 16px;background:rgba(192,101,74,.08);
  border-bottom:2px solid #c0654a;flex-shrink:0;gap:10px;
  position:relative;overflow:hidden;
}
.gd-vendor-rail .vap-header::before{content:'';position:absolute;top:0;right:0;width:60px;height:100%;background:rgba(192,101,74,.06);clip-path:polygon(40% 0,100% 0,100% 100%,0 100%);pointer-events:none}
.gd-vendor-rail .vap-header-left{display:flex;align-items:center;gap:10px;min-width:0}
.gd-vendor-rail .vap-header-icon{
  width:42px;height:42px;border-radius:50%;
  background:#2c6a54;
  border:none;
  display:flex;align-items:center;justify-content:center;color:#FAF9F5;flex-shrink:0;
  box-shadow:0 3px 8px rgba(44,106,84,.22);
  transform:none;
  transition:transform .25s ease;
  position:relative;z-index:1;
}
.gd-vendor-rail .vap-header-icon::before,
.gd-vendor-rail .vap-header-icon::after{ display:none !important; }
.gd-vendor-rail .vap-header-icon svg{width:20px;height:20px;filter:none;stroke:#FAF9F5;position:relative;z-index:1;stroke-width:2.2}
.gd-vendor-rail .vap-header:hover .vap-header-icon{
  transform:scale(1.06);
}
.gd-vendor-rail .vap-title-group{display:flex;flex-direction:column;min-width:0}
.gd-vendor-rail .vap-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:800;color:#1a1414;letter-spacing:-.3px;line-height:1.1}
.gd-vendor-rail .vap-subtitle{display:inline-flex;align-items:center;gap:5px;font-size:.56rem;color:#c0654a;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;margin-top:3px}
.gd-vendor-rail .vap-live-dot{width:5px;height:5px;background:#c0654a;animation:vrBlink 1.5s infinite;flex-shrink:0;box-shadow:0 0 6px rgba(192,101,74,.8)}
@keyframes vrBlink{0%,100%{opacity:1}50%{opacity:.3}}
.gd-vendor-rail .vap-view-all{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:1px;color:#2c6a54;text-transform:uppercase;white-space:nowrap;text-decoration:none;padding:4px 8px;border:1px solid rgba(44,106,84,.3);background:rgba(255,255,255,.6);transition:all .2s}
.gd-vendor-rail .vap-view-all:hover{background:#2c6a54;color:#fff;border-color:#2c6a54}

.gd-vendor-rail .vap-slides-wrap{flex:1;min-height:0;overflow:hidden;position:relative;padding:8px 0}
.gd-vendor-rail .vap-track{display:flex;flex-direction:column}
.gd-vendor-rail .vap-slides-wrap:hover .vap-track{animation-play-state:paused !important}
@keyframes vendorScroll{0%{transform:translateY(0)}100%{transform:translateY(-50%)}}

.gd-vendor-rail .vap-slide{padding:14px 14px 12px;border:1px solid rgba(0,0,0,.1);border-top:3px solid #c0654a;background:rgba(255,250,240,.88);display:flex;flex-direction:column;gap:8px;flex-shrink:0;transition:all .35s cubic-bezier(.4,0,.2,1);position:relative;margin:0 8px 10px;box-shadow:0 8px 18px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.05),inset 0 1px 0 rgba(255,255,255,.85),inset 0 -2px 0 rgba(192,101,74,.08)}
.gd-vendor-rail .vap-slide:hover{transform:translateY(-3px);border-color:rgba(192,101,74,.4);border-top-color:#2c6a54;box-shadow:0 18px 36px rgba(192,101,74,.16),0 6px 12px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,1);z-index:2;background:rgba(255,250,240,1)}
.gd-vendor-rail .vap-eye{position:absolute;top:12px;right:12px;width:24px;height:24px;display:flex;align-items:center;justify-content:center;color:rgba(26,20,20,.55);background:rgba(255,250,240,.7);border:1px solid rgba(0,0,0,.12);box-shadow:0 2px 6px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.7);transition:all .25s;cursor:pointer;z-index:2;text-decoration:none}
.gd-vendor-rail .vap-eye svg{width:12px;height:12px}
.gd-vendor-rail .vap-eye:hover{color:#fff;background:#c0654a;border-color:#c0654a;transform:scale(1.1)}
.gd-vendor-rail .vap-slide-head{display:flex;align-items:center;gap:10px}
.gd-vendor-rail .vap-avatar-wrap{position:relative;flex-shrink:0}
.gd-vendor-rail .vap-avatar{width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#fff;box-shadow:0 6px 14px rgba(0,0,0,.1),0 2px 4px rgba(0,0,0,.18),inset 0 2px 0 rgba(255,255,255,.28),inset 0 -2px 0 rgba(0,0,0,.08);transition:transform .3s;overflow:hidden}
.gd-vendor-rail .vap-avatar.vap-avatar-logo{padding:3px}
.gd-vendor-rail .vap-avatar.vap-avatar-logo img{width:100%;height:100%;object-fit:contain;display:block;border-radius:50%}
.gd-vendor-rail .vap-slide:hover .vap-avatar{transform:scale(1.06)}
.gd-vendor-rail .vap-psara-badge{position:absolute;bottom:-2px;right:-2px;width:18px;height:18px;background:#4d6530;border-radius:50%;border:2px solid rgba(255,250,240,1);display:flex;align-items:center;justify-content:center;color:#fff;box-shadow:0 2px 6px rgba(77,101,48,.55),inset 0 1px 0 rgba(255,255,255,.3)}
.gd-vendor-rail .vap-psara-badge svg{width:9px;height:9px}
.gd-vendor-rail .vap-info{flex:1;min-width:0}
.gd-vendor-rail .vap-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#1a1414;letter-spacing:-.1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gd-vendor-rail .vap-city{color:rgba(0,0,0,.5);font-size:.65rem;display:inline-flex;align-items:center;gap:3px;margin-top:2px}
.gd-vendor-rail .vap-city svg{width:10px;height:10px}
.gd-vendor-rail .vap-services{display:flex;flex-wrap:wrap;gap:5px}
.gd-vendor-rail .vap-stag{display:inline-flex;align-items:center;gap:4px;background:rgba(255,250,240,1);border:1px solid rgba(192,101,74,.3);color:#1a1414;padding:3px 8px 3px 7px;font-size:.58rem;font-weight:700;letter-spacing:.2px;transition:all .25s;box-shadow:0 2px 6px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.9),inset 0 -1px 0 rgba(192,101,74,.1)}
.gd-vendor-rail .vap-stag::before{content:'';width:3px;height:3px;background:#c0654a;display:inline-block;flex-shrink:0}
.gd-vendor-rail .vap-stag:hover{transform:translateY(-1px);border-color:#c0654a;color:#2c6a54}
.gd-vendor-rail .vap-contact-btn{display:inline-flex;align-items:center;gap:5px;color:#FAF9F5;background:#2c6a54;padding:6px 13px;font-size:.6rem;font-weight:800;letter-spacing:.4px;transition:all .2s cubic-bezier(.4,0,.2,1);border:1px solid #2c6a54;border-radius:0;box-shadow:none;text-shadow:none;white-space:nowrap;align-self:flex-end;text-transform:uppercase;text-decoration:none}
.gd-vendor-rail .vap-contact-btn:hover{background:#2c6a54;color:#FFF7F1;border-color:#c0654a;transform:translateY(-1px);box-shadow:0 4px 10px rgba(192,101,74,.25)}
.gd-vendor-rail .vap-footer{
  display:flex;align-items:center;justify-content:center;gap:8px;
  margin:14px 14px 16px;padding:11px 18px;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 100%);
  color:#fffbf2 !important;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.7rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;
  border:1px solid #2c6a54;
  border-bottom:2px solid #c0654a;
  border-radius:0;
  text-decoration:none;flex-shrink:0;
  position:relative;overflow:hidden;
  box-shadow:0 6px 14px rgba(44,106,84,.32),
             0 2px 4px rgba(0,0,0,.06),
             inset 0 1px 0 rgba(255,255,255,.18),
             inset 0 -1px 0 rgba(0,0,0,.12);
  transition:transform .22s cubic-bezier(.4,0,.2,1),box-shadow .22s cubic-bezier(.4,0,.2,1);
}
.gd-vendor-rail .vap-footer::before{
  content:'';position:absolute;top:0;left:-100%;width:40%;height:100%;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.18),transparent);
  animation:vapFootShine 4s ease-in-out infinite;
}
@keyframes vapFootShine{0%,70%{left:-100%}100%{left:140%}}
.gd-vendor-rail .vap-footer:hover{
  transform:translateY(-1px);
  box-shadow:0 12px 22px rgba(44,106,84,.45),
             0 3px 6px rgba(0,0,0,.07),
             inset 0 1px 0 rgba(255,255,255,.22) !important;
}
.gd-vendor-rail .vap-footer:active{transform:translateY(0)}

@media (max-width: 1200px){
  body.has-vendor-rail .main-content { padding-right: 0; }
  .gd-vendor-rail { display:none; }
}
</style>
<style>
/* Vendor rail — sharp corners on all buttons */
.gd-vendor-rail .vap-eye{border-radius:50% !important}
.gd-vendor-rail .vap-contact-btn{border-radius:0 !important}
.gd-vendor-rail .vap-footer{border-radius:0 !important}
</style>
