<?php
/**
 * GooseDock — Shared Upgrade Marquee Ticker
 * Include at the top of page-content on any agency/client page.
 * Auto-hides for premium users.
 */
if (!function_exists('isPremium')) { return; }
if (!defined('APP_URL')) { require_once __DIR__ . '/../config/config.php'; }
/* Clients never see the upgrade ticker — they're treated as premium by default */
if (function_exists('currentRole') && currentRole() === 'client') { return; }
if (isPremium()) { return; }

// Emit CSS only once per page
if (empty($GLOBALS['__gd_ticker_css_emitted'])) {
    $GLOBALS['__gd_ticker_css_emitted'] = true;
?>
<style>
.prem-ticker{background:#2c6a54;border:1px solid rgba(0,0,0,.07);border-left:3px solid #c0654a;border-right:3px solid #c0654a;height:34px;display:flex;align-items:center;overflow:hidden;position:relative;margin-bottom:18px;box-shadow:0 6px 16px rgba(0,0,0,.15)}
.prem-ticker::before{content:'';position:absolute;inset:0;background-image:none;pointer-events:none}
.prem-ticker::after{content:'';position:absolute;top:0;bottom:0;right:0;width:60px;background:linear-gradient(to right,transparent,#2c6a54);pointer-events:none;z-index:2}
.prem-track{display:flex;align-items:center;gap:42px;animation:premScroll 40s linear infinite;white-space:nowrap;padding-left:32px;position:relative;z-index:1}
.prem-track:hover{animation-play-state:paused}
@keyframes premScroll{0%{transform:translateX(0)}100%{transform:translateX(-50%)}}
.prem-item{display:inline-flex;align-items:center;gap:10px;font-family:'Inter',sans-serif;font-size:0.76rem;color:#FAF9F5;flex-shrink:0;font-weight:500}
.prem-badge{background:#c0654a;color:#fff;padding:3px 9px;font-size:0.62rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;display:inline-flex;align-items:center;gap:5px;box-shadow:0 2px 6px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.22);flex-shrink:0}
.prem-msg{color:rgba(239,229,208,.9)}
.prem-msg strong{color:#c0654a;font-weight:800}
.prem-msg a{color:#c0654a;font-weight:800;text-decoration:none;border-bottom:1px dashed rgba(192,101,74,.5);padding-bottom:1px;transition:all .2s;margin-left:3px}
.prem-msg a:hover{color:#FAF9F5;border-bottom-color:#FAF9F5}
.prem-sep{display:inline-flex;width:8px;height:8px;background:#c0654a;flex-shrink:0;transform:rotate(45deg);box-shadow:0 0 6px rgba(192,101,74,.4)}
</style>
<?php } ?>
<div class="prem-ticker">
  <div class="prem-track">
    <?php for ($__pti = 0; $__pti < 2; $__pti++): ?>
    <span class="prem-item"><span class="prem-badge"><svg viewBox="0 0 24 24" fill="currentColor" style="width:11px;height:11px"><polygon points="12,2 15,8.5 22,9.5 17,14.5 18.3,22 12,18.5 5.7,22 7,14.5 2,9.5 9,8.5"/></svg> Premium</span> <span class="prem-msg">Unlock High-Ticket Tenders — Unlimited bids at just <strong>1% commission</strong>. <a href="<?= APP_URL ?>/upgrade.php">Upgrade Now →</a></span></span>
    <span class="prem-sep"></span>
    <span class="prem-item"><span class="prem-badge"><svg viewBox="0 0 24 24" fill="currentColor" style="width:11px;height:11px"><path d="M13 2 3 14h7l-1 8 10-12h-7l1-8z"/></svg> Exclusive</span> <span class="prem-msg">Access <strong>₹10L+ tenders</strong> reserved for Premium accounts. <a href="<?= APP_URL ?>/upgrade.php">Go Premium →</a></span></span>
    <span class="prem-sep"></span>
    <span class="prem-item"><span class="prem-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:11px;height:11px"><path d="M20 6 9 17l-5-5"/></svg> Priority</span> <span class="prem-msg">Premium accounts get <strong>priority visibility</strong> on every listing. <a href="<?= APP_URL ?>/upgrade.php">Claim Yours →</a></span></span>
    <span class="prem-sep"></span>
    <?php endfor; ?>
  </div>
</div>
