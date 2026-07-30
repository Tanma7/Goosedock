<?php
/**
 * GooseDock — Public Left Rail (Live Tenders)
 * Matches home.php's `.hero-tenders-wrap` exactly.
 */
if (!defined('APP_URL')) { require_once __DIR__ . '/../config/config.php'; }
if (!function_exists('getDB')) { require_once __DIR__ . '/../config/db.php'; }
if (!function_exists('isLoggedIn')) { require_once __DIR__ . '/../config/auth.php'; }

$__pllDb = getDB();
$__pllLoggedIn = isLoggedIn();
$__pllIsAgency = $__pllLoggedIn && (currentUser()['role'] ?? '') === 'agency';
try {
  $__pllTenders = $__pllDb->query(
    "SELECT id, public_id, title, security_type, city, num_guards, deadline, deadline_datetime, duty_type, shift_type, is_high_ticket
     FROM tenders WHERE status='live' AND deadline >= CURDATE()
     ORDER BY created_at DESC LIMIT 10"
  )->fetchAll();
} catch (Throwable $e) { $__pllTenders = []; }
if (empty($__pllTenders)) {
  $__pllTenders = [
    ['id'=>0,'title'=>'Mall Security','security_type'=>'Mall Security','city'=>'Mumbai','num_guards'=>25,'deadline'=>date('Y-m-d', strtotime('+6 days')),'duty_type'=>'day','shift_type'=>'day'],
    ['id'=>0,'title'=>'Hospital','security_type'=>'Hospital Security','city'=>'Delhi','num_guards'=>12,'deadline'=>date('Y-m-d', strtotime('+8 days')),'duty_type'=>'day','shift_type'=>'day'],
    ['id'=>0,'title'=>'Industrial','security_type'=>'Industrial Security','city'=>'Ahmedabad','num_guards'=>8,'deadline'=>date('Y-m-d', strtotime('+28 days')),'duty_type'=>'day','shift_type'=>'day'],
    ['id'=>0,'title'=>'Event','security_type'=>'Event Security','city'=>'Bangalore','num_guards'=>18,'deadline'=>date('Y-m-d', strtotime('+13 days')),'duty_type'=>'day','shift_type'=>'day'],
    ['id'=>0,'title'=>'IT Park','security_type'=>'IT Park Security','city'=>'Bangalore','num_guards'=>40,'deadline'=>date('Y-m-d', strtotime('+18 days')),'duty_type'=>'day','shift_type'=>'day'],
  ];
}
// Duplicate for seamless scroll
$__pllLoop = array_merge($__pllTenders, $__pllTenders);
?>
<aside class="gd-public-left-rail hero-tenders-wrap">
  <div class="hr-header">
    <div class="hr-header-left">
      <span class="gd-rail-3dicon gd-rail-3dicon--tender" aria-hidden="true">
        <!-- ════════════════════════════════════════════════════════
             Hand holding BID sign — sticker / flat-illustration style
             Matches user reference: red sign, black "BID", brown stick,
             skin-tone hand with blue sleeve cuff, bold black outlines
        ═══════════════════════════════════════════════════════════ -->
        <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
          <!-- ── BID SIGN (red placard with black border) ── -->
          <!-- Sign shadow line under the rectangle -->
          <rect x="14" y="6" width="36" height="16" rx="1.6"
                fill="#D8514F" stroke="#111" stroke-width="2.4" stroke-linejoin="round"/>
          <!-- Subtle inner highlight on top edge -->
          <rect x="16.5" y="8.2" width="31" height="2.2" rx="1" fill="#E8807E" opacity=".85"/>
          <!-- "BID" letters (drawn as paths so they render identically everywhere) -->
          <!-- B -->
          <path d="M20.5 11 h3.6 c1.7 0 2.7 .9 2.7 2.1 c0 .9 -.5 1.5 -1.2 1.7 c.9 .2 1.5 .9 1.5 1.9 c0 1.3 -1 2.3 -2.8 2.3 H20.5 z
                   M22.6 14.2 h1.4 c.6 0 1 -.3 1 -.8 c0 -.5 -.4 -.8 -1 -.8 H22.6 z
                   M22.6 17.3 h1.6 c.7 0 1.1 -.3 1.1 -.9 c0 -.6 -.4 -.9 -1.1 -.9 H22.6 z"
                fill="#111"/>
          <!-- I -->
          <rect x="29.2" y="11" width="2.1" height="8" fill="#111"/>
          <!-- D -->
          <path d="M33.6 11 h3.4 c2.7 0 4.4 1.6 4.4 4 c0 2.4 -1.7 4 -4.4 4 H33.6 z
                   M35.7 13 v4 h1.2 c1.4 0 2.3 -.8 2.3 -2 c0 -1.2 -.9 -2 -2.3 -2 H35.7 z"
                fill="#111"/>

          <!-- ── WOODEN STICK (post holding the sign) ── -->
          <rect x="29.5" y="22" width="5" height="14"
                fill="#A56A3D" stroke="#111" stroke-width="2" stroke-linejoin="round"/>
          <!-- Stick gloss strip -->
          <rect x="30.4" y="22.6" width="1.3" height="12.8" fill="#C28A5E" opacity=".9"/>

          <!-- ── HAND (skin-tone, gripping the stick) ── -->
          <!-- Palm + thumb shape -->
          <path d="M16 38
                   C 16 35.5, 18 33.8, 20.6 34
                   L 28 34.4
                   C 28.6 34.4, 29 34.8, 29 35.4
                   L 29 38
                   L 38 38
                   C 40 38, 41.5 39.4, 41.5 41.2
                   C 41.5 42.4, 40.8 43.4, 39.7 43.9
                   C 40.8 44.4, 41.5 45.4, 41.5 46.6
                   C 41.5 48.0, 40.4 49.2, 38.9 49.4
                   C 40.0 49.9, 40.7 50.9, 40.7 52.0
                   C 40.7 53.4, 39.6 54.6, 38.1 54.7
                   C 38.7 55.2, 39.0 55.9, 39.0 56.7
                   C 39.0 58.0, 37.9 59.0, 36.5 59.0
                   L 22.5 59.0
                   C 18.4 59.0, 16 56.6, 16 52.5
                   Z"
                fill="#FCD2B0" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/>
          <!-- Inner highlight on palm -->
          <path d="M19.5 38.5 C 20 41, 20.5 47, 22 52"
                stroke="#FFE5CC" stroke-width="1.6" stroke-linecap="round" fill="none"/>
          <!-- Finger separation creases -->
          <path d="M30 41.5 L 38 41.5" stroke="#111" stroke-width="1.4" stroke-linecap="round"/>
          <path d="M30 46.0 L 38 46.0" stroke="#111" stroke-width="1.4" stroke-linecap="round"/>
          <path d="M30 50.5 L 37.5 50.5" stroke="#111" stroke-width="1.4" stroke-linecap="round"/>
          <!-- Thumb fold line -->
          <path d="M27.5 36 C 27.7 38, 28.5 39, 30 39.2"
                stroke="#111" stroke-width="1.4" stroke-linecap="round" fill="none"/>

          <!-- ── GREEN SLEEVE CUFF (brand sage — left side of wrist) ── -->
          <rect x="9" y="42" width="8" height="17" rx="1.4"
                fill="#2c6a54" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/>
          <!-- Cuff lighter highlight strip -->
          <rect x="10.2" y="43.5" width="2" height="14" rx="1" fill="#4a8e74"/>
        </svg>
      </span>
      <div class="hr-title-group">
        <span class="hr-title-main">Live Tenders</span>
        <span class="hr-subtitle"><span class="hr-live-mini"></span>Open for Bidding</span>
      </div>
    </div>
  </div>

  <div class="scroll-box">
    <div class="scroll-track" style="animation:scrollUp 22s linear infinite">
      <?php foreach ($__pllLoop as $t):
        $deadlineVal = $t['deadline_datetime'] ?? $t['deadline'];
        $days = daysUntilDeadline($deadlineVal);
        $days = max(0, $days);
        $uCls = $days <= 2 ? 'urgent' : ($days <= 5 ? 'soon' : '');
        $shiftMap = ['8h'=>'8 Hrs','12h'=>'12 Hrs','both'=>'Both','24h'=>'Both','24x7'=>'24×7','day'=>'8 Hrs','night'=>'12 Hrs','custom'=>'Custom'];
        $rawDuty  = $t['duty_type'] ?? ($t['shift_type'] ?? '');
        $duty     = $shiftMap[strtolower($rawDuty)] ?? (ucfirst($rawDuty) ?: '8 Hrs');
        $titleText = $t['title'] ?? ($t['security_type'] ?? 'Security');
        $cityText  = htmlspecialchars($t['city'] ?? '');
        $typeText  = htmlspecialchars(ucfirst(str_replace('_',' ',$t['security_type'] ?? 'Security')));
        $isHt      = !empty($t['is_high_ticket']);
        $detailUrl = !empty($t['public_id']) ? (APP_URL . '/profile/tender.php?id=' . urlencode($t['public_id'])) : '#';
        $bidUrl    = ($__pllIsAgency && (int)$t['id'] > 0) ? (APP_URL . '/agency/submit_bid.php?tender_id=' . (int)$t['id']) : '';
        $initial   = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $titleText), 0, 2)) ?: 'TN';
      ?>
      <!-- Tender card — matches Service Vendors card style -->
      <div class="vap-slide htcard <?= $isHt ? 'featured' : '' ?>"
           onclick="if(!event.target.closest('a,button')) window.location='<?= htmlspecialchars($detailUrl) ?>'"
           style="cursor:pointer">
        <!-- Days-left sticky-note ticket — top right -->
        <span class="htc-days-ticket <?= $uCls ?>" title="<?= $days ?> days remaining">
          <span class="htc-days-num"><?= $days ?></span>
          <span class="htc-days-lbl">days&nbsp;left</span>
        </span>
        <div class="vap-slide-head">
          <div class="vap-info">
            <div class="vap-name"><?= htmlspecialchars($titleText) ?></div>
            <div class="vap-city">
              <svg class="icn-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:10px;height:10px;"><path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
              <?= $cityText ?>
            </div>
            <?php if (!empty($t['public_id'])): ?>
              <div class="htc-pid-chip" title="Tender ID"><?= htmlspecialchars(strtoupper($t['public_id'])) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <div class="vap-services">
          <span class="vap-stag"><?= $typeText ?></span>
          <span class="vap-stag"><?= (int)$t['num_guards'] ?> Guards</span>
          <span class="vap-stag"><?= htmlspecialchars($duty) ?></span>
        </div>
        <div class="htc-card-foot">
          <a href="<?= htmlspecialchars($detailUrl) ?>" class="htc-detail-link">See tender details →</a>
          <?php if (!empty($bidUrl)): ?>
            <a href="<?= htmlspecialchars($bidUrl) ?>" class="vap-contact-btn">Bid Now →</a>
          <?php else: ?>
            <button type="button" class="vap-contact-btn" onclick="plrBidClick()">Bid Now →</button>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <a href="<?= APP_URL ?>/tenders.php" class="view-all-link">View all tenders →</a>
</aside>

<!-- Login-required modal (shared with right rail's Get Details) -->
<div class="plr-login-modal" id="plrLoginModal" onclick="if(event.target===this)plrCloseModal()">
  <div class="plr-login-modal-box">
    <button class="plr-login-close" onclick="plrCloseModal()" aria-label="Close">✕</button>
    <span class="plr-login-eye">Agency Account Required</span>
    <div class="plr-login-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    </div>
    <h3>Sign in to <em>Bid</em></h3>
    <p>Log in or register as an agency to continue.</p>
    <div class="plr-login-btns">
      <a href="<?= APP_URL ?>/index.php" class="plr-modal-btn primary">Sign In →</a>
      <a href="<?= APP_URL ?>/register.php?tab=agency" class="plr-modal-btn ghost">Register as Agency</a>
    </div>
  </div>
</div>

<style>
/* ══════ Fixed-positioned public left rail ══════ */
@media (min-width:769px){
  body.has-public-rails .gd-public-shell { padding-left:300px; padding-right:300px; }

  /* Page entry animation sets transform:translateY(0) on <body>. Per CSS spec,
     ANY non-none transform creates a containing block for position:fixed
     descendants — which makes the rails position relative to <body> (huge
     height) instead of viewport, pushing the See All button far below the
     fold. Override here so rails are truly viewport-fixed. Opacity fade-in
     still plays. */
  body.has-public-rails { transform:none !important; }
}

.gd-public-left-rail.hero-tenders-wrap {
  position:fixed; top:var(--gd-header-bottom,120px); left:0; bottom:0;
  width:300px; z-index:30;
  background:#fff;
  border:1px solid rgba(44,106,84,.18);
  border-top:none;
  border-left:3px solid #c0654a;
  border-radius:0;
  display:flex; flex-direction:column; overflow:hidden;
  box-shadow:6px 0 24px rgba(44,106,84,.08), 0 4px 12px rgba(0,0,0,.05);
}

/* Header */
.gd-public-left-rail .hr-header{display:flex;align-items:center;justify-content:space-between;padding:16px 18px;background:rgba(192,101,74,.08);border-bottom:2px solid #c0654a;flex-shrink:0;gap:12px;position:relative;overflow:hidden}
.gd-public-left-rail .hr-header::before{content:'';position:absolute;top:0;right:0;width:60px;height:100%;background:rgba(192,101,74,.06);clip-path:polygon(40% 0,100% 0,100% 100%,0 100%);pointer-events:none}
.gd-public-left-rail .hr-header-left{display:flex;align-items:center;gap:11px;min-width:0;position:relative;z-index:1}
/* Circular 3D colorful icon — coral orb */
.gd-public-left-rail .hr-header-icon{
  width:44px;height:44px;border-radius:50%;
  background:#c0654a;
  border:none;
  display:flex;align-items:center;justify-content:center;flex-shrink:0;
  color:#FFF7F1;
  box-shadow:0 3px 8px rgba(192,101,74,.22);
  transform:none;
  transition:transform .25s ease;
}
.gd-public-left-rail .hr-header-icon svg{width:20px;height:20px;filter:none;stroke:#FFF7F1}
.gd-public-left-rail .hr-header:hover .hr-header-icon{transform:scale(1.06)}
.gd-public-left-rail .hr-title-group{display:flex;flex-direction:column;min-width:0}
.gd-public-left-rail .hr-title-main{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;color:#1a1414;letter-spacing:-.3px;line-height:1.1}
.gd-public-left-rail .hr-subtitle{display:inline-flex;align-items:center;gap:6px;font-size:.62rem;color:#c0654a;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;margin-top:4px}
.gd-public-left-rail .hr-live-mini{display:inline-block;width:8px;height:8px;background:#4d6530;border-radius:50%;flex-shrink:0;animation:plrBlink 1.5s infinite;box-shadow:0 0 0 2px rgba(77,101,48,.18),0 2px 4px rgba(0,0,0,.07),0 0 8px rgba(77,101,48,.6),inset 0 1px 1px rgba(255,255,255,.4)}
@keyframes plrBlink{0%,100%{opacity:1}50%{opacity:.35}}
.gd-public-left-rail .hr-view-all{display:inline-flex;align-items:center;gap:4px;color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;text-transform:uppercase;letter-spacing:1.2px;padding:6px 10px;background:rgba(255,250,240,.7);border:1px solid #c0654a;transition:all .2s;box-shadow:0 3px 8px rgba(192,101,74,.15),inset 0 1px 0 rgba(255,255,255,.5);flex-shrink:0;z-index:1;position:relative;white-space:nowrap;text-decoration:none}
.gd-public-left-rail .hr-view-all:hover{background:#c0654a;color:#fff;transform:translateY(-1px);box-shadow:0 6px 14px rgba(192,101,74,.3)}

/* Scroll track */
.gd-public-left-rail .scroll-box{flex:1;min-height:0;overflow:hidden;position:relative}
.gd-public-left-rail .scroll-track{display:flex;flex-direction:column}
.gd-public-left-rail .scroll-box:hover .scroll-track{animation-play-state:paused !important}
@keyframes scrollUp{0%{transform:translateY(0)}100%{transform:translateY(-50%)}}

/* Htcard — row style */
.gd-public-left-rail .htcard{padding:10px 14px 10px 12px;border-bottom:1px solid rgba(0,0,0,.1);background:rgba(255,255,255,.3);transition:all .22s;position:relative;border-left:3px solid transparent}
.gd-public-left-rail .htcard:nth-child(even){background:rgba(26,20,20,.03)}
.gd-public-left-rail .htcard:hover{background:rgba(255,255,255,.55);border-left-color:#c0654a;transform:translateX(2px)}
.gd-public-left-rail .htcard-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:7px;gap:6px}
.gd-public-left-rail .htcard-bottom{display:flex;align-items:center;justify-content:space-between;gap:10px}
.gd-public-left-rail .htc-left{flex:1;min-width:0}
.gd-public-left-rail .htc-type{
  display:inline-flex;align-items:center;justify-content:center;
  padding:3px 10px;border-radius:10px;
  color:#FAF9F5;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
  border:1px solid #2c6a54;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;
  text-transform:uppercase;letter-spacing:.6px;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:150px;
}
.gd-public-left-rail .htc-deadline{
  display:inline-flex;align-items:center;justify-content:center;gap:4px;
  padding:3px 10px;border-radius:10px;
  color:#FAF9F5;
  background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);
  border:1px solid #c0654a;
  box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;
  text-transform:uppercase;letter-spacing:.5px;flex-shrink:0;
}
.gd-public-left-rail .htc-deadline svg{width:10px;height:10px}
.gd-public-left-rail .htc-deadline.urgent{animation:pulseDL 1.8s infinite}
@keyframes pulseDL{0%,100%{opacity:1}50%{opacity:.75}}
.gd-public-left-rail .htc-loc{font-size:.88rem;font-weight:700;color:#1a1414;margin-bottom:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;letter-spacing:-.1px}
.gd-public-left-rail .htc-loc svg{color:#c0654a}
.gd-public-left-rail .htc-meta{color:rgba(26,20,20,.6);font-family:'Inter',sans-serif;font-size:.72rem;display:flex;gap:6px;font-weight:500}
/* Bid Now — emerald fill, white text */
.gd-public-left-rail .htc-bid{
  display:inline-flex;align-items:center;justify-content:center;
  height:32px;padding:0 12px;
  color:#FAF9F5;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
  border:1px solid #2c6a54;border-radius:10px;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;
  letter-spacing:.4px;text-transform:uppercase;text-decoration:none;
  white-space:nowrap;flex-shrink:0;cursor:pointer;
  transition:all .25s cubic-bezier(.4,0,.2,1);
}
.gd-public-left-rail .htc-bid:hover{
  color:#FAF9F5;
  box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18);
  transform:translateY(-1px);
}

/* View all tenders — editorial 3D pill (matches site-wide button system)
   In-flow flex item at the bottom of the rail — always visible regardless of card height. */
.gd-public-left-rail .view-all-link{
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
.gd-public-left-rail .view-all-link::before{
  content:'';position:absolute;top:0;left:-100%;width:40%;height:100%;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.18),transparent);
  animation:plrViewAllShine 4s ease-in-out infinite;
}
@keyframes plrViewAllShine{0%,70%{left:-100%}100%{left:140%}}
.gd-public-left-rail .view-all-link:hover{
  transform:translateY(-1px);
  box-shadow:0 12px 22px rgba(44,106,84,.45),
             0 3px 6px rgba(0,0,0,.07),
             inset 0 1px 0 rgba(255,255,255,.22) !important;
}
.gd-public-left-rail .view-all-link:active{transform:translateY(0)}

/* Login modal */
.plr-login-modal{display:none;position:fixed;inset:0;width:100%;height:100vh;z-index:9998;background:rgba(15,10,10,.78);backdrop-filter:blur(8px);align-items:center;justify-content:center;padding:16px;overflow:auto}
.plr-login-modal.open{display:flex}
.plr-login-modal-box{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);max-width:420px;width:100%;max-height:calc(100vh - 40px);background:linear-gradient(180deg,#2c6a54,#2c6a54);border:1px solid rgba(192,101,74,.4);border-top:3px solid #c0654a;color:#FAF9F5;padding:28px 24px;text-align:center;box-shadow:0 28px 60px rgba(0,0,0,.55);z-index:9999}
.plr-login-close{position:absolute;top:10px;right:10px;background:rgba(239,229,208,.08);border:1px solid rgba(239,229,208,.2);color:#FAF9F5;width:28px;height:28px;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:all .2s}
.plr-login-close:hover{background:#dc2626;border-color:#dc2626;color:#fff}
.plr-login-eye{display:inline-block;padding:4px 10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:2px;color:#c0654a;text-transform:uppercase;margin-bottom:10px;background:rgba(192,101,74,.1);border:1px solid rgba(192,101,74,.35)}
body.modal-open{overflow:hidden}
.plr-login-icon{width:56px;height:56px;margin:0 auto 14px;border-radius:50%;background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#2c6a54 100%);color:#fffbf2;display:flex;align-items:center;justify-content:center;border:1px solid rgba(0,0,0,.1);box-shadow:0 12px 24px rgba(192,101,74,.5),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.08);transform:perspective(200px) rotateX(10deg) rotateY(-10deg)}
.plr-login-modal-box h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.3rem;font-weight:900;color:#fffbf2;margin:0 0 10px;letter-spacing:-.4px}
.plr-login-modal-box h3 em{color:#c0654a;font-style:italic}
.plr-login-modal-box p{font-family:'Inter',sans-serif;font-size:.86rem;color:rgba(239,229,208,.78);line-height:1.6;margin:0 0 18px}
.plr-login-btns{display:flex;gap:10px;flex-wrap:wrap;justify-content:center}
.plr-modal-btn{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;text-decoration:none;transition:all .25s;border:1px solid}
.plr-modal-btn.primary{background:linear-gradient(135deg,#c0654a,#c0654a);color:#fffbf2;border-color:rgba(0,0,0,.08);border-bottom:3px solid #2c6a54;box-shadow:0 10px 22px rgba(192,101,74,.45)}
.plr-modal-btn.primary:hover{transform:translateY(-2px);box-shadow:0 14px 28px rgba(192,101,74,.6)}
.plr-modal-btn.ghost{background:transparent;color:#fffbf2;border-color:rgba(239,229,208,.35);border-bottom:2px solid rgba(192,101,74,.5)}
.plr-modal-btn.ghost:hover{background:rgba(192,101,74,.15);border-color:#c0654a;color:#c0654a}

/* Tablet + desktop-view-on-mobile (≤1100px): shrink rail width so everything fits */
@media (max-width:1100px) and (min-width:769px){
  body.has-public-rails .gd-public-shell{padding-left:230px;padding-right:230px}
  .gd-public-left-rail.hero-tenders-wrap{width:230px}
}
@media (max-width:900px) and (min-width:769px){
  body.has-public-rails .gd-public-shell{padding-left:190px;padding-right:190px}
  .gd-public-left-rail.hero-tenders-wrap{width:190px}
  .gd-public-left-rail .hr-title-main,
  .gd-public-left-rail .vap-title{font-size:.78rem}
  .gd-public-left-rail .hr-header,
  .gd-public-left-rail .vap-header{padding:10px 12px}
}

/* Mobile + Tablet (≤768px) — unpin rails, place them DIRECTLY AFTER the hero
   (always section #2), and convert inner cards to HORIZONTAL sliding strip */
@media (max-width:768px){
  /* Force-reset shell padding (overrides desktop 300/230/190px rules) */
  .gd-public-shell{
    padding-left:0 !important;
    padding-right:0 !important;
    display:flex !important;
    flex-direction:column !important;
  }

  body.has-public-rails{display:flex;flex-direction:column;min-height:100vh}
  body.has-public-rails .gd-public-shell{order:1}
  body.has-public-rails .ann-bar,
  body.has-public-rails .navbar{order:0}
  body.has-public-rails .site-footer{order:9}

  /* Inside .gd-public-shell, ordering: hero(1) → rails(2) → other content(3) */
  .gd-public-shell > *  { order:3; }
  .gd-public-shell > .bg-orb { display:none !important; }
  .gd-public-shell > .hero-section,
  .gd-public-shell > .pt-shell,
  .gd-public-shell > .pr-wrap,
  .gd-public-shell > .ab-wrap,
  .gd-public-shell > .ct-wrap,
  .gd-public-shell > .tnd-wrap,
  .gd-public-shell > .vd-hero-wrap { order:1; }
  /* All non-hero content (incl. .vd-rest) defaults to order:3 — appears AFTER rails */
  .gd-public-shell > .vd-rest { order:3; }

  .gd-public-left-rail.hero-tenders-wrap{
    order:2 !important;
    position:static !important;
    width:calc(100% - 24px) !important;
    max-width:700px !important;
    height:auto !important;
    max-height:none !important;
    margin:18px auto !important;
    top:auto !important; left:auto !important; bottom:auto !important;
    border-left:3px solid #c0654a !important;
    order:2;
  }
  body.nav-scrolled .gd-public-left-rail.hero-tenders-wrap{top:auto !important}

  /* Horizontal scrolling strip */
  .gd-public-left-rail .scroll-box{
    overflow-x:auto !important;
    overflow-y:hidden !important;
    -webkit-overflow-scrolling:touch;
    scroll-snap-type:x mandatory;
    scrollbar-width:none;
    height:auto !important;
  }
  .gd-public-left-rail .scroll-box::-webkit-scrollbar{display:none}
  .gd-public-left-rail .scroll-track{
    flex-direction:row !important;
    animation:scrollLeft 30s linear infinite !important;
    width:max-content !important;
    gap:10px;
    padding:10px;
  }
  .gd-public-left-rail .scroll-box:hover .scroll-track{animation-play-state:paused !important}
  .gd-public-left-rail .htcard{
    flex:0 0 280px !important;
    width:280px !important;
    border-bottom:none !important;
    border:1px solid rgba(0,0,0,.08) !important;
    border-radius:0 !important;
    scroll-snap-align:start;
    background:rgba(255,255,255,.6) !important;
  }
  .gd-public-left-rail .htcard:hover{transform:translateY(-2px) !important}
  @keyframes scrollLeft {
    0%   { transform: translateX(0); }
    100% { transform: translateX(-50%); }
  }
}
@media (max-width:480px){
  .gd-public-left-rail.hero-tenders-wrap{margin:14px auto !important;width:calc(100% - 16px) !important}
  .gd-public-left-rail .htcard{flex:0 0 240px !important;width:240px !important}
}

/* Mobile: rail is unpinned (static) — revert See All button to in-flow,
   and remove the scroll-box bottom padding reserved for the pinned button */
@media (max-width:768px){
  .gd-public-left-rail .view-all-link{
    margin:14px !important;
  }
}

/* ─────────────────────────────────────────────────────────────
   Vendor-style card layout, scoped to LEFT rail.
   Mirrors .gd-public-right-rail .vap-* so Live Tenders cards
   look identical to Service Vendors cards.
   ───────────────────────────────────────────────────────────── */
/* Match vendor sidebar background tone exactly */
.gd-public-left-rail .scroll-box{ background:rgba(255,250,240,.4); }
.gd-public-left-rail .vap-slide{
  padding:16px 14px 14px;
  border:1px solid rgba(0,0,0,.1);
  border-top:3px solid #c0654a;
  background:rgba(255,250,240,.88);
  display:flex;flex-direction:column;gap:9px;
  flex-shrink:0;
  position:relative;
  margin:0 8px 10px;
  box-shadow:0 10px 24px rgba(0,0,0,.1),0 3px 8px rgba(0,0,0,.06),inset 0 1px 0 rgba(255,255,255,.85),inset 0 -2px 0 rgba(192,101,74,.08);
  transition:all .35s cubic-bezier(.4,0,.2,1);
}
/* "★ FEATURED" pseudo-label — hide on every left-rail tender card (featured or not) */
.gd-public-left-rail .vap-slide::after,
.gd-public-left-rail .vap-slide.featured::after,
.gd-public-left-rail .vap-slide.htcard::after{ display:none !important; content:none !important; }
.gd-public-left-rail .vap-slide:hover{
  transform:translateY(-3px);
  border-color:rgba(192,101,74,.4);
  border-top-color:#2c6a54;
  box-shadow:0 20px 40px rgba(192,101,74,.18),0 6px 14px rgba(0,0,0,.1);
  z-index:2;
  background:rgba(255,250,240,1);
}

/* Footer row — text link on left, Bid Now button on right */
.gd-public-left-rail .htc-card-foot{
  display:flex; align-items:center; justify-content:space-between;
  gap:10px; margin-top:2px;
}
.gd-public-left-rail .htc-card-foot .vap-contact-btn{ align-self:auto; }
.gd-public-left-rail .htc-detail-link{
  display:inline-flex; align-items:center;
  font-family:'Inter',sans-serif;
  font-size:.66rem; font-weight:700;
  color:#2c6a54;
  text-decoration:none;
  letter-spacing:.2px;
  border-bottom:1px dashed rgba(44,106,84,.35);
  padding-bottom:1px;
  transition:color .2s, border-color .2s;
  white-space:nowrap;
}
.gd-public-left-rail .htc-detail-link:hover{
  color:#c0654a;
  border-bottom-color:#c0654a;
  border-bottom-style:solid;
}

/* Slide head: avatar + info — leave 80px on the right so the days-left sticky ticket
   doesn't overlap the title (ticket is 54px wide + 14px from right edge + buffer). */
.gd-public-left-rail .vap-slide-head{display:flex;align-items:flex-start;gap:10px;padding-right:80px;min-width:0}
.gd-public-left-rail .vap-info{flex:1 1 0 !important;min-width:0 !important;max-width:100%;overflow:hidden}
.gd-public-left-rail .vap-avatar-wrap{position:relative;flex-shrink:0}
.gd-public-left-rail .vap-avatar{
  width:42px;height:42px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.9rem;font-weight:800;color:#fff;
  box-shadow:0 8px 20px rgba(0,0,0,.12),0 2px 6px rgba(0,0,0,.07),inset 0 2px 0 rgba(255,255,255,.28),inset 0 -2px 0 rgba(0,0,0,.08);
  transition:transform .3s;
}
.gd-public-left-rail .vap-slide:hover .vap-avatar{transform:scale(1.06)}
.gd-public-left-rail .vap-psara-badge{
  position:absolute;bottom:-2px;right:-2px;
  width:18px;height:18px;
  background:#4d6530;border-radius:50%;
  border:2px solid rgba(255,250,240,1);
  display:flex;align-items:center;justify-content:center;
  color:#fff;
  box-shadow:0 3px 8px rgba(77,101,48,.55),inset 0 1px 0 rgba(255,255,255,.3);
}
.gd-public-left-rail .vap-psara-badge svg{
  width:9px !important;height:9px !important;
  filter:drop-shadow(0 1px 1px rgba(0,0,0,.1));
}
.gd-public-left-rail .vap-info{flex:1;min-width:0}
.gd-public-left-rail .vap-name{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.82rem !important; font-weight:700; color:#1a1414;
  letter-spacing:-.1px;
  line-height:1.25;
  /* Hard override any inherited single-line behaviour */
  white-space:normal !important;
  overflow:hidden;
  text-overflow:clip !important;
  /* Wrap to up to 2 lines, then ellipsis if longer */
  display:-webkit-box !important;
  -webkit-line-clamp:2;
  -webkit-box-orient:vertical;
  word-break:break-word;
  overflow-wrap:break-word;
  hyphens:auto;
  max-width:100%;
}
.gd-public-left-rail .vap-city{
  color:rgba(0,0,0,.5);
  font-family:'Inter',sans-serif;
  font-size:.68rem;
  margin-top:2px;
  display:flex;align-items:center;gap:3px;
}
.gd-public-left-rail .vap-city svg{
  color:#c0654a;
  width:10px !important;height:10px !important;
}
/* Tender ID — compact monospace chip with coral accent */
.gd-public-left-rail .htc-pid-chip{
  display:inline-flex;align-items:center;
  margin-top:4px;
  padding:1px 7px;
  background:rgba(192,101,74,.1);
  color:#c0654a;
  font-family:'Inter',monospace;
  font-size:.54rem;font-weight:700;
  letter-spacing:.4px;
  border:1px solid rgba(192,101,74,.32);
  border-radius:3px;
  box-shadow:inset 0 1px 0 rgba(255,255,255,.5);
  white-space:nowrap;
  line-height:1.4;
}
.gd-public-left-rail .vap-slide:hover .htc-pid-chip{
  background:#c0654a;
  color:#fffbf2;
  border-color:#c0654a;
  box-shadow:0 2px 6px rgba(192,101,74,.35),inset 0 1px 0 rgba(255,255,255,.18);
}

/* Service tags */
.gd-public-left-rail .vap-services{display:flex;flex-wrap:wrap;gap:5px}
.gd-public-left-rail .vap-stag{
  display:inline-flex;align-items:center;gap:5px;
  background:rgba(255,250,240,1);
  border:1px solid rgba(192,101,74,.3);
  color:#1a1414;
  padding:3px 9px 4px 7px;
  font-family:'Inter',sans-serif;
  font-size:.6rem;font-weight:700;letter-spacing:.2px;
  transition:all .25s;
  box-shadow:0 3px 8px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.9),inset 0 -1px 0 rgba(192,101,74,.12);
}
.gd-public-left-rail .vap-stag::before{
  content:'';width:4px;height:4px;background:#c0654a;flex-shrink:0;
  box-shadow:0 1px 2px rgba(192,101,74,.5);
}
.gd-public-left-rail .vap-stag:hover{transform:translateY(-1px);border-color:#c0654a;color:#2c6a54}
/* ── Days-left small flat terracotta chip (compact pill style) ── */
.gd-public-left-rail .htc-days-ticket{
  position:absolute;
  top:10px; right:12px;
  z-index:3;
  display:inline-flex; align-items:center; gap:5px;
  width:auto; height:auto;
  padding:5px 11px;
  background:#c0654a !important;
  background-image:none !important;
  color:#FFF7F1;
  border:none;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.7rem;font-weight:800;
  letter-spacing:.4px;
  white-space:nowrap;line-height:1;
  text-align:left;
  transform:none;
  transition:transform .2s ease;
  box-shadow:none;
}
.gd-public-left-rail .htc-days-ticket::before,
.gd-public-left-rail .htc-days-ticket::after{ display:none !important; }

.gd-public-left-rail .htc-days-num{
  font-size:.78rem; font-weight:900;
  color:#FFF7F1;
  letter-spacing:0;
  line-height:1;
}
.gd-public-left-rail .htc-days-lbl{
  font-size:.66rem; font-weight:700;
  letter-spacing:.3px;
  text-transform:lowercase;
  color:#FFF7F1;
  margin:0;
  line-height:1;
}
.gd-public-left-rail .vap-slide:hover .htc-days-ticket{
  transform:scale(1.05);
}

/* Urgency variants — flat color shifts only */
.gd-public-left-rail .htc-days-ticket.soon{ background:#c0654a !important; }
.gd-public-left-rail .htc-days-ticket.urgent{
  background:#c0654a !important;
  animation:htcTicketPulse 1.6s ease-in-out infinite;
}
@keyframes htcTicketPulse{
  0%,100%{ opacity:1; }
  50%    { opacity:.75; }
}

/* Bid Now button — small flat emerald chip */
.gd-public-left-rail .vap-contact-btn{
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
  letter-spacing:.3px;text-transform:uppercase;
  text-decoration:none;white-space:nowrap;
  cursor:pointer;
  transition:all .2s cubic-bezier(.4,0,.2,1);
}
.gd-public-left-rail .vap-contact-btn:hover{
  color:#FFF7F1;
  background:#2c6a54;
  border-color:#c0654a;
  transform:translateY(-1px);
  box-shadow:0 3px 8px rgba(192,101,74,.22);
}
</style>
<script>
function plrBidClick(){ document.getElementById('plrLoginModal').classList.add('open'); document.body.classList.add('modal-open'); }
function plrCloseModal(){ document.getElementById('plrLoginModal').classList.remove('open'); document.body.classList.remove('modal-open'); }
document.addEventListener('keydown', function(e){ if(e.key==='Escape') plrCloseModal(); });
</script>
<style>
.gd-public-left-rail .hr-header,
.gd-public-left-rail .hr-header-left{justify-content:center !important;text-align:center !important}
.gd-public-left-rail .hr-title-group{align-items:center !important;text-align:center}
.gd-public-left-rail .hr-subtitle{justify-content:center}
</style>
