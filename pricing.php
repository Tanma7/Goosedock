<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Pricing · GooseDock';
$pageDesc  = 'Transparent pricing for clients, agencies, and vendors. No hidden fees, no surprises.';
$activeNav = 'pricing';
require_once __DIR__ . '/includes/header.php';
?>

<script>document.body.classList.add("has-public-rails");</script>
<div class="gd-public-shell">
<?php include __DIR__ . "/includes/public-left-rail.php"; ?>
<?php include __DIR__ . "/includes/public-right-rail.php"; ?>

<style>
.pr-wrap{max-width:1200px;margin:0 auto;padding:40px 24px 80px}

/* Hero */
.pr-hero{text-align:center;padding:32px 20px 40px;position:relative;margin-bottom:28px}
.pr-hero::after{content:'';position:absolute;bottom:10px;left:50%;transform:translateX(-50%);width:64px;height:3px;background:#c0654a}
.pr-eyebrow{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;background:rgba(192,101,74,.1);border:1px solid #c0654a;color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:2px;text-transform:uppercase;margin-bottom:16px}
.pr-eyebrow .dot{width:6px;height:6px;background:#c0654a;border-radius:50%;animation:prblink 1.8s infinite}
@keyframes prblink{0%,100%{opacity:1}50%{opacity:.35}}
.pr-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(2.2rem,3.8vw,3.4rem);font-weight:900;color:#1a1414;letter-spacing:-1.5px;line-height:1.05;margin:0 0 14px}
.pr-title em{font-style:italic;color:#c0654a;font-weight:900}
.pr-sub{max-width:720px;margin:0 auto;color:rgba(26,20,20,.65);font-size:1.05rem;line-height:1.6}

/* Tab switcher */
.pr-tabs{display:flex;justify-content:center;gap:8px;margin-bottom:32px;flex-wrap:wrap}
.pr-tab{display:inline-flex;align-items:center;gap:8px;padding:11px 22px;background:#fff;border:1.5px solid rgba(0,0,0,.12);color:rgba(26,20,20,.7);font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;cursor:pointer;transition:all .2s;text-decoration:none}
.pr-tab:hover{border-color:#c0654a;color:#c0654a;transform:translateY(-1px)}
.pr-tab.active{color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);border:1px solid #2c6a54;border-radius:10px;box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35)}
.pr-tab svg{width:15px;height:15px}

/* Role panel */
.pr-panel{display:none}
.pr-panel.active{display:block}

/* Card grid */
.pr-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px;margin-bottom:30px}
.pr-vendor-split{grid-template-columns:minmax(300px,1fr) minmax(300px,1.4fr);max-width:820px;margin:0 auto 30px}

/* Tablet portrait + "Request Desktop Site" in mobile browsers (≤1024px):
   All pricing cards stack to 1-col so they're readable, not cramped */
@media(max-width:1024px){
  .pr-vendor-split{grid-template-columns:1fr !important;max-width:100%}
  .pr-cards{grid-template-columns:1fr !important;gap:14px}
  .pr-benefits{grid-template-columns:repeat(2,1fr) !important;gap:10px}
  .pr-callouts{grid-template-columns:1fr !important}
  .pr-steps{grid-template-columns:1fr !important}
}
@media(max-width:540px){
  .pr-benefits{grid-template-columns:1fr !important}
}

/* Pricing card */
.pr-card{background:#fff;border:1px solid rgba(0,0,0,.08);border-top:3px solid #2c6a54;padding:26px 28px;position:relative;transition:all .25s;display:flex;flex-direction:column}
.pr-card:hover{transform:translateY(-3px);box-shadow:0 14px 32px rgba(44,106,84,.1)}
.pr-card.featured{border-top-color:#c0654a;background:linear-gradient(180deg,rgba(192,101,74,.04),#fff)}
.pr-card.featured::before{content:'RECOMMENDED';position:absolute;top:-1px;right:18px;background:#c0654a;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:1.5px;padding:4px 10px;box-shadow:0 3px 8px rgba(192,101,74,.35)}
.pr-card-icon{width:44px;height:44px;border-radius:50%;background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%);border:1px solid rgba(44,106,84,.4);color:#fffbf2;display:flex;align-items:center;justify-content:center;box-shadow:0 10px 22px rgba(44,106,84,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.45),inset 0 -3px 5px rgba(44,106,84,.35),inset 2px 2px 4px rgba(255,255,255,.25);transform:perspective(260px) rotateX(10deg) rotateY(-10deg);transition:transform .35s cubic-bezier(.4,0,.2,1);margin-bottom:14px}
.pr-card-icon svg{width:20px;height:20px;filter:drop-shadow(0 2px 3px rgba(0,0,0,.25))}
.pr-card.featured .pr-card-icon{background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%);border:1px solid rgba(192,101,74,.4);box-shadow:0 10px 22px rgba(192,101,74,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.5),inset 0 -3px 5px rgba(192,101,74,.35),inset 2px 2px 4px rgba(255,255,255,.3)}
.pr-card-cap{font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#c0654a;margin-bottom:8px}
.pr-card-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.2rem;font-weight:900;color:#2c6a54;margin:0 0 10px;letter-spacing:-.2px}
.pr-card-price{font-family:'Plus Jakarta Sans',sans-serif;margin-bottom:14px;line-height:1;display:flex;align-items:baseline;gap:6px;flex-wrap:wrap}
.pr-card-price .amt{font-size:2.2rem;font-weight:900;color:#2c6a54}
.pr-card-price .per{font-size:.82rem;font-weight:600;color:rgba(26,20,20,.5)}
.pr-card-price .free{font-size:2rem;font-weight:900;color:#059669}
.pr-card-lead{font-size:.9rem;color:rgba(26,20,20,.7);line-height:1.55;margin:0 0 16px}
.pr-card-list{list-style:none;margin:0 0 18px;padding:0;display:block;flex:1}
.pr-card-list li{position:relative;padding:0 0 10px 26px;font-size:.88rem;color:#1a1414;line-height:1.55}
.pr-card-list li:last-child{padding-bottom:0}
.pr-card-list li svg{position:absolute;left:0;top:4px;width:16px;height:16px;color:#2c6a54;flex-shrink:0}
.pr-card-list li strong{color:#2c6a54;font-weight:700}
.pr-card-cta{display:inline-flex;align-items:center;gap:7px;justify-content:center;padding:12px 18px;color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);border:1px solid #2c6a54;border-radius:10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;text-decoration:none;box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35);transition:all .25s cubic-bezier(.4,0,.2,1)}
.pr-card-cta:hover{color:#FAF9F5;box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18);transform:translateY(-1px)}
.pr-card-cta.coral{background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);border:1px solid #c0654a;box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15)}
.pr-card-cta.coral:hover{box-shadow:0 10px 20px rgba(192,101,74,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.18)}
.pr-card-cta svg{width:13px;height:13px}

/* Info callout row */
.pr-callouts{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:30px}
.pr-callout{padding:18px 20px;background:rgba(44,106,84,.05);border:1px solid rgba(44,106,84,.18);border-left:3px solid #2c6a54}
.pr-callout.warn{background:rgba(192,101,74,.08);border-color:rgba(192,101,74,.3);border-left-color:#c0654a}
.pr-callout-icn{width:30px;height:30px;background:rgba(44,106,84,.12);color:#2c6a54;display:flex;align-items:center;justify-content:center;border-radius:6px;margin-bottom:10px}
.pr-callout.warn .pr-callout-icn{background:rgba(192,101,74,.15);color:#c0654a}
.pr-callout-icn svg{width:14px;height:14px}
.pr-callout h4{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#2c6a54;margin:0 0 4px}
.pr-callout.warn h4{color:#c0654a}
.pr-callout p{font-size:.82rem;color:rgba(26,20,20,.7);line-height:1.5;margin:0}
.pr-callout strong{color:#1a1414;font-weight:700}

/* Process steps (for vendor) */
.pr-steps{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-top:18px}
.pr-step{background:#fff;border:1px solid rgba(0,0,0,.08);padding:18px 20px;position:relative}
.pr-step-num{width:30px;height:30px;background:#2c6a54;color:#fff;display:flex;align-items:center;justify-content:center;border-radius:50%;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:.8rem;margin-bottom:10px;box-shadow:0 4px 10px rgba(44,106,84,.25)}
.pr-step h4{font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:800;color:#2c6a54;margin:0 0 4px}
.pr-step p{font-size:.82rem;color:rgba(26,20,20,.68);line-height:1.55;margin:0}

/* Section header */
.pr-sec-head{margin-bottom:18px;text-align:center}
.pr-sec-head h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.6rem;font-weight:900;color:#2c6a54;letter-spacing:-.5px;margin:0 0 6px}
.pr-sec-head p{color:rgba(26,20,20,.65);font-size:.95rem;margin:0;max-width:600px;margin-left:auto;margin-right:auto}
.pr-sec-head h2 em{font-style:italic;color:#c0654a}

/* Benefit pills */
.pr-benefits{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:22px}
.pr-benefit{display:flex;align-items:center;gap:10px;padding:12px 14px;background:#fff;border:1px solid rgba(44,106,84,.12);border-left:2px solid #2c6a54}
.pr-benefit svg{width:16px;height:16px;color:#c0654a;flex-shrink:0}
.pr-benefit strong{font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:800;color:#2c6a54;display:block;margin-bottom:1px}
.pr-benefit span{font-size:.74rem;color:rgba(26,20,20,.62);line-height:1.35}

/* FAQ */
.pr-faq{background:#fff;border:1px solid rgba(0,0,0,.08);padding:28px 32px;margin-top:30px}
.pr-faq h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.25rem;font-weight:900;color:#2c6a54;margin:0 0 18px;letter-spacing:-.3px;display:flex;align-items:center;gap:10px}
.pr-faq h3 svg{width:18px;height:18px;color:#c0654a}
.pr-faq details{border-bottom:1px solid rgba(0,0,0,.08);padding:14px 0;cursor:pointer}
.pr-faq details[open] summary{color:#c0654a}
.pr-faq summary{font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;color:#1a1414;font-size:.94rem;list-style:none;display:flex;align-items:center;justify-content:space-between;gap:10px}
.pr-faq summary::after{content:'+';font-size:1.4rem;font-weight:300;color:#2c6a54;transition:transform .2s}
.pr-faq details[open] summary::after{content:'−'}
.pr-faq details p{margin:10px 0 0;color:rgba(26,20,20,.7);font-size:.88rem;line-height:1.65}
</style>

<div class="pr-wrap">

  <div class="pr-hero">
    <span class="pr-eyebrow"><span class="dot"></span> Transparent Pricing</span>
    <h1 class="pr-title">Simple <em>fair</em> pricing. No surprises.</h1>
    <p class="pr-sub">GooseDock charges clients zero commission, lets agencies pay only for what they bid on, and gives vendors a flat annual listing fee. Pick your role to see what applies to you.</p>
  </div>

  <!-- ═══════ At-a-glance pricing (moved from homepage) ═══════ -->
  <div class="hp-pr-inline">
    <div class="hp-pr-head">
      <span class="hp-pr-eyebrow"><span class="hp-pr-bar"></span>Transparent Pricing</span>
      <h2 class="hp-pr-title">Fair pricing. <em>No surprises.</em></h2>
      <p class="hp-pr-sub">Clients post free. Agencies pay only for what they bid. Vendors list for a single flat fee.</p>
    </div>

    <div class="hp-pr-grid">
      <!-- CLIENT -->
      <div class="hp-pr-col">
        <div class="hp-pr-col-head">
          <div class="hp-pr-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></div>
          <div>
            <div class="hp-pr-role">For Clients</div>
            <div class="hp-pr-price-row"><span class="hp-pr-big">₹0</span><span class="hp-pr-per">to post &amp; hire</span></div>
          </div>
        </div>
        <ul class="hp-pr-list">
          <li><i></i> <strong>Unlimited tenders</strong>, post as many as you need fully free</li>
          <li><i></i> <strong>Zero commission</strong> on deal value, ever</li>
          <li><i></i> No posting fee, no subscription, no hidden charges</li>
          <li><i></i> ₹<?= number_format(CLIENT_REVISION_FEE) ?> only if you cancel post-acceptance</li>
          <li><i></i> PSARA-verified agencies &amp; blind bidding</li>
        </ul>
        <a href="<?= APP_URL ?>/register.php?tab=client" class="hp-pr-cta">Post Tender Free →</a>
      </div>

      <!-- AGENCY -->
      <div class="hp-pr-col featured">
        <span class="hp-pr-ribbon">Most Popular</span>
        <div class="hp-pr-col-head">
          <div class="hp-pr-icon coral"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div>
          <div>
            <div class="hp-pr-role">For Agencies</div>
            <div class="hp-pr-price-row"><span class="hp-pr-big">₹<?= number_format(AGENCY_PREMIUM_ANNUAL) ?></span><span class="hp-pr-per">/ year · Premium</span></div>
          </div>
        </div>
        <ul class="hp-pr-list">
          <li><i></i> Premium unlocks <strong>unlimited bids + ₹10L+ tenders</strong></li>
          <li><i></i> Only <strong>1% commission</strong> on closed deals (Premium)</li>
          <li><i></i> Anonymity until deal is accepted</li>
        </ul>
        <a href="<?= APP_URL ?>/register.php?tab=agency" class="hp-pr-cta coral">Start Bidding →</a>
      </div>

      <!-- VENDOR -->
      <div class="hp-pr-col">
        <div class="hp-pr-col-head">
          <div class="hp-pr-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/></svg></div>
          <div>
            <div class="hp-pr-role">For Vendors</div>
            <div class="hp-pr-price-row"><span class="hp-pr-big">₹<?= number_format(VENDOR_LISTING_FEE) ?></span><span class="hp-pr-per">per year</span></div>
          </div>
        </div>
        <ul class="hp-pr-list">
          <li><i></i> Public profile with unique ID, valid for 12 months</li>
          <li><i></i> Photo gallery + logo + cover image</li>
          <li><i></i> Direct leads via <strong>WhatsApp, call &amp; email</strong></li>
          <li><i></i> Listed on homepage &amp; agency dashboards</li>
          <li><i></i> Featured placement in your category</li>
        </ul>
        <a href="<?= APP_URL ?>/register.php?tab=vendor" class="hp-pr-cta">Signup →</a>
      </div>
    </div>

    <div class="hp-pr-foot">
      <span class="hp-pr-detail">Full breakdown by role below ↓</span>
    </div>
  </div>

  <!-- Inline styles for the moved pricing section -->
  <style>
  .hp-pr-inline{margin:0 0 30px;padding:28px 26px;background:linear-gradient(135deg,#FAF9F5 0%,#f4ede0 100%);border:1px solid rgba(44,106,84,.12);border-left:4px solid #c0654a;box-shadow:0 8px 22px rgba(44,106,84,.06);position:relative;overflow:hidden}
  .hp-pr-inline::after{content:'';position:absolute;top:-60px;right:-60px;width:200px;height:200px;background:radial-gradient(circle,rgba(192,101,74,.08),transparent 70%);pointer-events:none}
  .hp-pr-head{margin-bottom:22px;position:relative;z-index:1;text-align:center}
  .hp-pr-eyebrow{display:inline-flex;align-items:center;gap:10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:#c0654a;margin-bottom:8px}
  .hp-pr-bar{display:none}
  .hp-pr-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.55rem;font-weight:900;color:#2c6a54;letter-spacing:-.6px;line-height:1.1;margin:0 0 6px}
  .hp-pr-title em{font-style:italic;color:#c0654a}
  .hp-pr-sub{color:rgba(26,20,20,.65);font-size:.88rem;margin:0;line-height:1.5}
  .hp-pr-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px;position:relative;z-index:1}
  @media(max-width:820px){.hp-pr-grid{grid-template-columns:1fr}}
  .hp-pr-col{position:relative;background:#fff;border:1px solid rgba(0,0,0,.08);padding:16px 16px;display:flex;flex-direction:column;transition:all .25s}
  .hp-pr-col:hover{transform:translateY(-2px);box-shadow:0 10px 22px rgba(44,106,84,.1)}
  .hp-pr-col.featured{border:1.5px solid #c0654a;background:linear-gradient(180deg,rgba(192,101,74,.05),#fff)}
  .hp-pr-ribbon{position:absolute;top:-9px;left:50%;transform:translateX(-50%);padding:3px 10px;background:#c0654a;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:1.3px;text-transform:uppercase;white-space:nowrap;box-shadow:0 3px 8px rgba(192,101,74,.35)}
  .hp-pr-col-head{display:flex;gap:9px;align-items:flex-start;padding-bottom:10px;border-bottom:1px dashed rgba(0,0,0,.1);margin-bottom:10px}
  .hp-pr-icon{width:34px;height:34px;flex-shrink:0;background:linear-gradient(135deg,#2c6a54,#2c6a54);color:#FAF9F5;display:flex;align-items:center;justify-content:center;border-radius:8px;box-shadow:0 3px 8px rgba(44,106,84,.25)}
  .hp-pr-icon.coral{background:linear-gradient(135deg,#c0654a,#c0654a);box-shadow:0 3px 8px rgba(192,101,74,.3)}
  .hp-pr-icon svg{width:16px;height:16px}
  .hp-pr-role{font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:1.3px;text-transform:uppercase;color:#c0654a;margin-bottom:2px}
  .hp-pr-price-row{display:flex;align-items:baseline;gap:4px;flex-wrap:wrap}
  .hp-pr-big{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.2rem;font-weight:900;color:#2c6a54;line-height:1;letter-spacing:-.3px}
  .hp-pr-per{font-size:.64rem;font-weight:600;color:rgba(26,20,20,.55)}
  .hp-pr-list{list-style:none;margin:0 0 12px;padding:0;flex:1;display:flex;flex-direction:column;gap:7px}
  .hp-pr-list li{position:relative;padding-left:22px;font-size:.78rem;color:#1a1414;line-height:1.5}
  .hp-pr-list li i{
    position:absolute;left:0;top:5px;
    width:14px;height:14px;
    background-repeat:no-repeat;background-position:center;background-size:contain;
    background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%232c6a54' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'><path d='M20 6 9 17l-5-5'/></svg>");
  }
  .hp-pr-list strong{color:#2c6a54;font-weight:700;white-space:normal}
  .hp-pr-cta{display:inline-flex;align-items:center;justify-content:center;padding:9px 12px;color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);border:1px solid #2c6a54;border-radius:10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;text-decoration:none;box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35);transition:all .25s cubic-bezier(.4,0,.2,1)}
  .hp-pr-cta:hover{color:#FAF9F5;transform:translateY(-1px);box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18)}
  .hp-pr-cta.coral{background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);border:1px solid #c0654a;box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15)}
  .hp-pr-cta.coral:hover{box-shadow:0 10px 20px rgba(192,101,74,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.18)}
  .hp-pr-foot{text-align:center;position:relative;z-index:1}
  .hp-pr-detail{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase}
  </style>

  <div class="pr-tabs" role="tablist">
    <button class="pr-tab active" data-target="pr-client"><i data-lucide="building"></i> For Clients</button>
    <button class="pr-tab" data-target="pr-agency"><i data-lucide="shield"></i> For Agencies</button>
    <button class="pr-tab" data-target="pr-vendor"><i data-lucide="store"></i> For Vendors</button>
  </div>

  <!-- ═══════ CLIENT PRICING ═══════ -->
  <div class="pr-panel active" id="pr-client">
    <div class="pr-sec-head">
      <h2>Clients post tenders for <em>free</em></h2>
      <p>Zero commission on deal value. No subscription. You only pay two small fees if they apply.</p>
    </div>

    <div class="pr-cards">
      <div class="pr-card featured">
        <div class="pr-card-icon"><i data-lucide="gift"></i></div>
        <div class="pr-card-cap">Base Plan</div>
        <h3 class="pr-card-name">Post Tenders Free</h3>
        <div class="pr-card-price"><span class="free">₹0</span><span class="per">forever</span></div>
        <p class="pr-card-lead">Clients on GooseDock are treated like premium members by default. No commission ever on the deal value, no posting fee, no monthly cap.</p>
        <ul class="pr-card-list">
          <li><i data-lucide="check-circle-2"></i> <strong>Unlimited tender posts</strong>, no quota</li>
          <li><i data-lucide="check-circle-2"></i> Unlimited anonymous bids from PSARA-verified agencies</li>
          <li><i data-lucide="check-circle-2"></i> 100% blind bidding, your identity stays hidden</li>
          <li><i data-lucide="check-circle-2"></i> Access to full analytics &amp; dashboard</li>
          <li><i data-lucide="check-circle-2"></i> No commission on contract value, <strong>ever</strong></li>
        </ul>
        <a href="<?= APP_URL ?>/register.php?tab=client" class="pr-card-cta">Start Posting <i data-lucide="arrow-right"></i></a>
      </div>

      <div class="pr-card">
        <div class="pr-card-icon"><i data-lucide="rotate-ccw"></i></div>
        <div class="pr-card-cap">Revision Fee</div>
        <h3 class="pr-card-name">Revision Fee – GooseDock</h3>
        <div class="pr-card-price"><span class="amt">₹<?= number_format(CLIENT_REVISION_FEE) ?></span><span class="per">/ revision</span></div>
        <p class="pr-card-lead">A ₹<?= number_format(CLIENT_REVISION_FEE) ?> revision fee will be applicable under the following conditions:</p>
        <ul class="pr-card-list">
          <li><i data-lucide="check-circle-2"></i> If the client accepts a tender and later cancels/rejects the selected agency after acceptance</li>
          <li><i data-lucide="check-circle-2"></i> If the client requests a re-meeting or reassignment with another agency after rejecting the initially selected agency</li>
        </ul>
        <p class="pr-card-lead" style="margin-top:14px">This fee is charged <strong>per revision/reassignment</strong>.</p>
        <p class="pr-card-lead" style="margin-top:14px;font-weight:700;color:#2c6a54">Important Notes</p>
        <ul class="pr-card-list">
          <li><i data-lucide="check-circle-2"></i> Applicable only after tender acceptance</li>
          <li><i data-lucide="check-circle-2"></i> Not applicable if the tender is rejected before acceptance</li>
          <li><i data-lucide="check-circle-2"></i> Helps ensure fairness and protects agencies' time and effort</li>
        </ul>
      </div>
    </div>

    <div class="pr-sec-head" style="margin-top:10px">
      <h2>What you get as a client</h2>
    </div>
    <div class="pr-benefits">
      <div class="pr-benefit"><i data-lucide="shield-check"></i><div><strong>PSARA-Verified Agencies</strong><span>Every agency is licensed &amp; vetted</span></div></div>
      <div class="pr-benefit"><i data-lucide="eye-off"></i><div><strong>Anonymous Bidding</strong><span>Your identity stays hidden</span></div></div>
      <div class="pr-benefit"><i data-lucide="indian-rupee"></i><div><strong>Zero Commission</strong><span>The price you agree is what you pay</span></div></div>
      <div class="pr-benefit"><i data-lucide="timer"></i><div><strong>Fast Turnaround</strong><span>Bids arrive within 24 hours</span></div></div>
      <div class="pr-benefit"><i data-lucide="bar-chart-2"></i><div><strong>Full Analytics</strong><span>Track performance &amp; spend</span></div></div>
      <div class="pr-benefit"><i data-lucide="headphones"></i><div><strong>Dedicated Support</strong><span>WhatsApp &amp; email support</span></div></div>
    </div>
  </div>

  <!-- ═══════ AGENCY PRICING ═══════ -->
  <div class="pr-panel" id="pr-agency">
    <div class="pr-sec-head">
      <h2>Agencies only pay for <em>what they bid on</em></h2>
      <p>Three fair ways to bid: start free, go premium with an annual plan for unlimited bids, or buy credit packs as needed.</p>
    </div>

    <!-- ═══ Free vs Premium — side-by-side comparison ═══ -->
    <div class="pr-compare">
      <div class="pr-compare-head">
        <div class="pr-compare-cell pr-compare-feature"><span>Compare plans</span></div>
        <div class="pr-compare-cell pr-compare-free">
          <div class="pr-compare-tier">Free Plan</div>
          <div class="pr-compare-amt">₹0<span> / month</span></div>
          <div class="pr-compare-sub">Start with no upfront cost</div>
        </div>
        <div class="pr-compare-cell pr-compare-premium">
          <span class="pr-compare-tag">Recommended</span>
          <div class="pr-compare-tier">Premium</div>
          <div class="pr-compare-amt">₹<?= number_format(AGENCY_PREMIUM_ANNUAL) ?><span> / year</span></div>
          <div class="pr-compare-sub">Best value for active agencies</div>
        </div>
      </div>

      <?php
        $rows = [
          ['Monthly bids',                                 '3 bids per month',           'Unlimited bids'],
          ['Commission on closed deals',                   '2% commission',              '1% commission (50% lower)'],
          ['Access to high-ticket tenders (₹10 lakh+)',    false,                        true],
          ['Listed publicly on agency directory',          true,                         true],
          ['Anonymous &amp; secure bidding',               true,                         true],
          ['Agency dashboard &amp; analytics',             true,                         true],
          ['Priority visibility in search results',        false,                        true],
          ['Featured placement in client view',            false,                        true],
          ['Early access to new features',                 false,                        true],
          ['Dedicated account manager',                    false,                        true],
          ['WhatsApp + email support',                     'Standard',                   'Priority'],
          ['Buy extra bids (₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?> / bid)', true, 'Not needed'],
        ];
      ?>
      <div class="pr-compare-body">
        <?php foreach ($rows as [$feature, $free, $premium]): ?>
          <div class="pr-compare-row">
            <div class="pr-compare-cell pr-compare-feature"><?= $feature ?></div>
            <div class="pr-compare-cell pr-compare-free">
              <?php if ($free === true): ?>
                <span class="pr-mark yes" title="Included"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
              <?php elseif ($free === false): ?>
                <span class="pr-mark no" title="Not included"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></span>
              <?php else: ?>
                <span class="pr-val"><?= $free ?></span>
              <?php endif; ?>
            </div>
            <div class="pr-compare-cell pr-compare-premium">
              <?php if ($premium === true): ?>
                <span class="pr-mark yes premium" title="Included"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
              <?php elseif ($premium === false): ?>
                <span class="pr-mark no" title="Not included"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></span>
              <?php else: ?>
                <span class="pr-val premium"><?= $premium ?></span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="pr-compare-foot">
        <div class="pr-compare-cell pr-compare-feature"></div>
        <div class="pr-compare-cell pr-compare-free">
          <a href="<?= APP_URL ?>/register.php?tab=agency" class="pr-compare-cta">Sign Up Free <i data-lucide="arrow-right"></i></a>
        </div>
        <div class="pr-compare-cell pr-compare-premium">
          <a href="<?= APP_URL ?>/upgrade.php" class="pr-compare-cta coral">Go Premium <i data-lucide="zap"></i></a>
        </div>
      </div>

      <p class="pr-compare-note">
        <strong>How commission works:</strong> Commission is charged on the <strong>monthly billing amount</strong> (excluding GST) and collected each month. For contracts under 12 months, commission applies only for the actual contract period. For contracts longer than 12 months, commission applies only for the first 12 months — the rest is yours, fully commission-free.
      </p>
    </div>

    <style>
    .pr-compare{
      background:#FFFEFA;border:1px solid rgba(26,20,20,.1);
      border-top:3px solid #c0654a;
      margin:0 0 32px;overflow:hidden;
      box-shadow:0 4px 14px rgba(44,106,84,.06);
    }
    .pr-compare-head,
    .pr-compare-row,
    .pr-compare-foot{
      display:grid;grid-template-columns:1.6fr 1fr 1.1fr;align-items:stretch;
    }
    .pr-compare-head{
      background:linear-gradient(180deg,#fff 0%,#fffbf2 100%);
      border-bottom:2px solid rgba(26,20,20,.08);
    }
    .pr-compare-row{border-bottom:1px solid rgba(26,20,20,.06);transition:background .15s}
    .pr-compare-row:hover{background:rgba(192,101,74,.04)}
    .pr-compare-row:last-child{border-bottom:0}
    .pr-compare-cell{padding:14px 18px;display:flex;align-items:center;justify-content:flex-start;font-family:'Inter',sans-serif;font-size:.86rem;color:#1a1414}
    .pr-compare-feature{font-weight:600;color:#3d2e26;background:rgba(250,247,240,.5);border-right:1px solid rgba(26,20,20,.06)}
    .pr-compare-feature span{font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#c0654a}
    .pr-compare-free,.pr-compare-premium{justify-content:center;text-align:center;flex-direction:column;gap:6px;padding:18px 14px;position:relative}
    .pr-compare-premium{background:linear-gradient(180deg,rgba(192,101,74,.05) 0%,rgba(192,101,74,.02) 100%);border-left:1px solid rgba(26,20,20,.06)}
    .pr-compare-head .pr-compare-free,
    .pr-compare-head .pr-compare-premium{padding:24px 14px}
    .pr-compare-tag{
      position:absolute;top:-1px;right:14px;
      background:#c0654a;color:#FFFEFA;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;
      padding:3px 9px;
      box-shadow:0 2px 6px rgba(192,101,74,.32);
    }
    .pr-compare-tier{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#c0654a;margin-bottom:2px}
    .pr-compare-amt{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.7rem;font-weight:900;color:#2c6a54;line-height:1;letter-spacing:-.6px}
    .pr-compare-amt span{font-size:.8rem;font-weight:600;color:rgba(26,20,20,.55);margin-left:3px;letter-spacing:0}
    .pr-compare-premium .pr-compare-amt{color:#c0654a}
    .pr-compare-sub{font-family:'Inter',sans-serif;font-size:.7rem;color:rgba(26,20,20,.55);font-weight:500}

    /* Marks */
    .pr-mark{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:50%}
    .pr-mark svg{width:16px;height:16px}
    .pr-mark.yes{background:rgba(44,106,84,.1);color:#2c6a54}
    .pr-mark.yes.premium{background:#c0654a;color:#FFFEFA;box-shadow:0 2px 6px rgba(192,101,74,.28)}
    .pr-mark.no{background:rgba(26,20,20,.05);color:rgba(26,20,20,.32)}
    .pr-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:700;color:#1a1414;text-align:center}
    .pr-val.premium{color:#c0654a}

    /* Foot CTAs */
    .pr-compare-foot{border-top:2px solid rgba(26,20,20,.08);background:rgba(250,247,240,.5)}
    .pr-compare-foot .pr-compare-feature{background:transparent;border-right:1px solid rgba(26,20,20,.06)}
    .pr-compare-foot .pr-compare-cell{padding:18px 14px;justify-content:center}
    .pr-compare-cta{
      display:inline-flex;align-items:center;gap:7px;
      padding:11px 20px;
      background:#2c6a54;color:#FFFEFA;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;
      letter-spacing:.8px;text-transform:uppercase;
      text-decoration:none;
      border:1px solid #2c6a54;
      box-shadow:0 4px 10px rgba(44,106,84,.28);
      transition:transform .2s,box-shadow .2s;
    }
    .pr-compare-cta.coral{background:#c0654a;border-color:#c0654a;box-shadow:0 4px 10px rgba(192,101,74,.32)}
    .pr-compare-cta:hover{transform:translateY(-2px);box-shadow:0 8px 18px rgba(44,106,84,.4)}
    .pr-compare-cta.coral:hover{box-shadow:0 8px 18px rgba(192,101,74,.45)}
    .pr-compare-cta i,.pr-compare-cta svg{width:13px;height:13px}

    /* Bottom note */
    .pr-compare-note{
      padding:18px 22px;
      background:rgba(192,101,74,.06);
      border-top:1px solid rgba(192,101,74,.18);
      font-family:'Inter',sans-serif;font-size:.82rem;line-height:1.6;color:#3d2e26;
      margin:0;
    }
    .pr-compare-note strong{color:#c0654a;font-weight:800}

    /* Mobile — stack the table into 2 cards */
    @media(max-width:720px){
      .pr-compare-head,.pr-compare-row,.pr-compare-foot{grid-template-columns:1fr 1fr}
      .pr-compare-feature{display:none}
      .pr-compare-row{border-bottom:1px dashed rgba(26,20,20,.1)}
      .pr-compare-row::before{
        content:attr(data-feature);
        grid-column:1 / -1;
        font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;
        letter-spacing:1.4px;text-transform:uppercase;color:#c0654a;
        padding:10px 18px 4px;background:rgba(250,247,240,.7);
      }
      .pr-compare-cell{padding:10px 14px}
      .pr-compare-amt{font-size:1.4rem}
    }
    </style>
    <script>
    /* Mobile: copy each row's feature label into a data attribute so the ::before reveals it */
    (function(){
      document.querySelectorAll('.pr-compare-row').forEach(function(r){
        var f = r.querySelector('.pr-compare-feature');
        if (f) r.setAttribute('data-feature', f.textContent.trim());
      });
    })();
    </script>

      <div class="pr-card">
        <div class="pr-card-icon"><i data-lucide="coins"></i></div>
        <div class="pr-card-cap">Pay As You Go</div>
        <h3 class="pr-card-name">Bid Credit</h3>
        <div class="pr-card-price"><span class="amt">₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?></span><span class="per">/ bid</span></div>
        <p class="pr-card-lead">Buy a single extra bid for ₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?>. Perfect if you don't need unlimited but want a few extra bids beyond the free <?= NORMAL_BID_LIMIT ?>/month.</p>
        <ul class="pr-card-list">
          <li><i data-lucide="check-circle-2"></i> <strong>1 additional bid</strong> usable anytime</li>
          <li><i data-lucide="check-circle-2"></i> Credit <strong>never expires</strong></li>
          <li><i data-lucide="check-circle-2"></i> Buy as many as you need</li>
          <li><i data-lucide="check-circle-2"></i> Stacks with your free monthly bids</li>
          <li><i data-lucide="percent"></i> Standard 2% commission still applies</li>
        </ul>
        <a href="<?= APP_URL ?>/upgrade.php" class="pr-card-cta">Buy Credit <i data-lucide="shopping-cart"></i></a>
      </div>
    </div>

    <div class="pr-callouts">
      <div class="pr-callout warn">
        <div class="pr-callout-icn"><i data-lucide="alert-triangle"></i></div>
        <h4>Backout Fine · ₹<?= number_format(AGENCY_BACKOUT_FEE) ?></h4>
        <p>If your bid is accepted and you later withdraw, a <strong>one-time ₹<?= number_format(AGENCY_BACKOUT_FEE) ?> fine</strong> applies. You can't place new bids until the admin clears it. Pay via UPI and we unlock you immediately.</p>
      </div>
      <div class="pr-callout">
        <div class="pr-callout-icn"><i data-lucide="percent"></i></div>
        <h4>Commission on Closed Deals</h4>
        <p>A platform commission applies only when a deal closes: <strong>2% for Free</strong>, <strong>1% for Premium</strong>. Billed on the agreed contract value.</p>
      </div>
      <div class="pr-callout">
        <div class="pr-callout-icn"><i data-lucide="shield-check"></i></div>
        <h4>Anonymity Until Close</h4>
        <p>Your agency stays anonymous to the client until the deal is accepted &amp; approved by admin. Your identity is then revealed securely.</p>
      </div>
    </div>

    <!-- Payment-failure warning notice -->
    <div class="pr-blacklist-note">
      <div class="pr-blacklist-icn"><i data-lucide="ban"></i></div>
      <div class="pr-blacklist-body">
        <strong>Important:</strong> Failure to clear any due payment (commission, backout fine, or subscription) will result in your account being <strong>blacklisted</strong> and permanently removed from the platform. Settle pending dues promptly to keep bidding.
      </div>
    </div>
    <style>
    .pr-blacklist-note{
      display:flex; align-items:flex-start; gap:14px;
      margin:18px 0 28px;
      padding:14px 18px;
      background:linear-gradient(180deg,rgba(220,38,38,.08),rgba(220,38,38,.04));
      border:1px solid rgba(220,38,38,.3);
      border-left:4px solid #dc2626;
      box-shadow:0 4px 12px rgba(220,38,38,.08), inset 0 1px 0 rgba(255,255,255,.5);
    }
    .pr-blacklist-icn{
      width:36px; height:36px; flex-shrink:0;
      display:flex; align-items:center; justify-content:center;
      background:radial-gradient(circle at 30% 25%,#f87171,#dc2626 60%,#991b1b 100%);
      color:#fff;
      border-radius:50%;
      box-shadow:0 4px 10px rgba(220,38,38,.4),inset 0 2px 0 rgba(255,255,255,.28),inset 0 -2px 0 rgba(0,0,0,.1);
      transform:perspective(180px) rotateX(8deg) rotateY(-8deg);
    }
    .pr-blacklist-icn i{width:17px;height:17px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.3))}
    .pr-blacklist-body{
      font-family:'Inter',sans-serif;
      font-size:.86rem; line-height:1.55;
      color:#7f1d1d;
    }
    .pr-blacklist-body strong{color:#991b1b;font-weight:800}
    @media(max-width:560px){
      .pr-blacklist-note{padding:12px 14px;gap:10px}
      .pr-blacklist-icn{width:32px;height:32px}
      .pr-blacklist-icn i{width:15px;height:15px}
      .pr-blacklist-body{font-size:.8rem}
    }
    </style>

    <div class="pr-sec-head" style="margin-top:10px">
      <h2>What you get as an agency</h2>
    </div>
    <div class="pr-benefits">
      <div class="pr-benefit"><i data-lucide="target"></i><div><strong>Live Tender Flow</strong><span>Active security tenders across India</span></div></div>
      <div class="pr-benefit"><i data-lucide="id-card"></i><div><strong>Public Profile + ID</strong><span>Shareable showcase with your 16-char ID</span></div></div>
      <div class="pr-benefit"><i data-lucide="eye-off"></i><div><strong>Anonymous Bidding</strong><span>Identity hidden until deal closes</span></div></div>
      <div class="pr-benefit"><i data-lucide="trending-up"></i><div><strong>Analytics Dashboard</strong><span>Win rate, deal tracking, revenue</span></div></div>
      <div class="pr-benefit"><i data-lucide="gavel"></i><div><strong>Priority Badges</strong><span>Premium tier gets boosted visibility</span></div></div>
      <div class="pr-benefit"><i data-lucide="store"></i><div><strong>Vendor Directory Access</strong><span>Source supplies at partner rates</span></div></div>
    </div>
  </div>

  <!-- ═══════ VENDOR PRICING ═══════ -->
  <div class="pr-panel" id="pr-vendor">
    <div class="pr-sec-head">
      <h2>Become a <em>Vendor</em> for one flat fee</h2>
      <p>Service providers (uniforms, CCTV, training, BGV, gear) get listed with an annual subscription. Your listing runs for 12 months after admin verification.</p>
    </div>

    <div class="pr-cards pr-vendor-split">
      <div class="pr-card featured">
        <div class="pr-card-icon"><i data-lucide="store"></i></div>
        <div class="pr-card-cap">Vendor Listing</div>
        <h3 class="pr-card-name">Get Listed</h3>
        <div class="pr-card-price"><span class="amt">₹<?= number_format(VENDOR_LISTING_FEE) ?></span><span class="per">per year</span></div>
        <p class="pr-card-lead">Everything you need to showcase your business to 500+ security agencies across India: profile, gallery, ID, direct leads.</p>
        <ul class="pr-card-list">
          <li><i data-lucide="check-circle-2"></i> Dedicated public profile page</li>
          <li><i data-lucide="check-circle-2"></i> Unique 16-character public ID</li>
          <li><i data-lucide="check-circle-2"></i> Photo gallery (logo, cover, products)</li>
          <li><i data-lucide="check-circle-2"></i> Featured placement in vendor directory</li>
          <li><i data-lucide="check-circle-2"></i> Direct leads via WhatsApp, call &amp; email</li>
          <li><i data-lucide="check-circle-2"></i> Listed across homepage &amp; dashboards</li>
          <li><i data-lucide="check-circle-2"></i> Full vendor dashboard to manage listing</li>
        </ul>
        <a href="<?= APP_URL ?>/register.php?tab=vendor" class="pr-card-cta coral">Signup <i data-lucide="arrow-right"></i></a>
      </div>

      <div style="display:flex;flex-direction:column;gap:14px">
        <div class="pr-sec-head" style="text-align:left;margin-bottom:4px">
          <h2 style="font-size:1.3rem">How onboarding works</h2>
          <p style="text-align:left;margin-left:0">From form submission to live listing, typically under 24 hours.</p>
        </div>
        <div class="pr-steps" style="grid-template-columns:1fr;gap:10px">
          <div class="pr-step">
            <div class="pr-step-num">1</div>
            <h4>Fill Onboarding Form</h4>
            <p>Submit your business details via <a href="<?= APP_URL ?>/register.php?tab=vendor" style="color:#2c6a54;font-weight:700">Signup</a> in 2 minutes.</p>
          </div>
          <div class="pr-step">
            <div class="pr-step-num">2</div>
            <h4>Admin Verification Call</h4>
            <p>Our team contacts you to verify business details, confirm services, and discuss listing requirements.</p>
          </div>
          <div class="pr-step">
            <div class="pr-step-num">3</div>
            <h4>Pay ₹<?= number_format(VENDOR_LISTING_FEE) ?> Listing Fee</h4>
            <p>One-time payment via UPI, bank transfer, or our secure link shared over WhatsApp.</p>
          </div>
          <div class="pr-step">
            <div class="pr-step-num">4</div>
            <h4>Listing Goes Live</h4>
            <p>Your profile &amp; gallery are activated. Agencies can now discover and contact you directly.</p>
          </div>
        </div>
      </div>
    </div>

    <div class="pr-sec-head" style="margin-top:10px">
      <h2>Why vendors list with GooseDock</h2>
    </div>
    <div class="pr-benefits">
      <div class="pr-benefit"><i data-lucide="users"></i><div><strong>500+ Agencies</strong><span>Ready-made buyer audience across India</span></div></div>
      <div class="pr-benefit"><i data-lucide="image"></i><div><strong>Photo Gallery</strong><span>Showcase products, team &amp; portfolio</span></div></div>
      <div class="pr-benefit"><i data-lucide="phone-call"></i><div><strong>Direct Leads</strong><span>Agencies ping you via WhatsApp / call / email</span></div></div>
      <div class="pr-benefit"><i data-lucide="eye"></i><div><strong>Pan-India Visibility</strong><span>Listed across homepage + every dashboard</span></div></div>
      <div class="pr-benefit"><i data-lucide="id-card"></i><div><strong>Shareable Public ID</strong><span>Unique 16-char reference for promos</span></div></div>
      <div class="pr-benefit"><i data-lucide="sparkles"></i><div><strong>Featured Placement</strong><span>Top of category when agencies search</span></div></div>
      <div class="pr-benefit"><i data-lucide="bar-chart-3"></i><div><strong>Vendor Dashboard</strong><span>Track profile views &amp; leads</span></div></div>
      <div class="pr-benefit"><i data-lucide="shield-check"></i><div><strong>Verified Badge</strong><span>Build trust with buyers instantly</span></div></div>
    </div>
  </div>

  <!-- FAQ -->
  <div class="pr-faq">
    <h3><i data-lucide="help-circle"></i> Frequently Asked Questions</h3>
    <details>
      <summary>Is there any cost to just browse GooseDock?</summary>
      <p>No. Browsing tenders, viewing agencies, and exploring vendors is completely free without registration. Sign-up is only needed to post tenders, place bids, or list a vendor.</p>
    </details>
    <details>
      <summary>Are the fees all-inclusive, or is there GST extra?</summary>
      <p>Listed prices are exclusive of GST. Applicable GST will be added at checkout. Official invoices are issued for every paid transaction.</p>
    </details>
    <details>
      <summary>How does GooseDock charge commission?</summary>
      <p>GooseDock charges a simple and transparent commission on all successful contracts:</p>
      <ul style="margin:8px 0 12px 18px;padding:0">
        <li><strong>2% commission</strong> on the <strong>Free Plan</strong></li>
        <li><strong>1% commission</strong> on the <strong>Premium Plan</strong></li>
      </ul>
      <p>The commission is charged on the <strong>monthly billing amount, excluding GST</strong>, and is collected on a monthly basis.</p>
      <p style="margin-top:12px"><strong>Duration Policy</strong></p>
      <ul style="margin:8px 0 0 18px;padding:0">
        <li>If the contract duration is <strong>less than 12 months</strong>, commission will be charged only for the actual contract period.</li>
        <li>If the contract duration is <strong>more than 12 months</strong>, commission will be charged only for the first 12 months.</li>
      </ul>
      <p style="margin-top:12px">After the completion of the first year, the remaining contract value shall be <strong>fully commission-free</strong>.</p>
    </details>
    <details>
      <summary>What happens if a client cancels before accepting a bid?</summary>
      <p>Nothing. The revision fee only applies <strong>after</strong> a bid is accepted and the client backs out post-meeting. Pre-acceptance rejection is always free.</p>
    </details>
    <details>
      <summary>Is the vendor listing fee annual or one-time?</summary>
      <p>The ₹<?= number_format(VENDOR_LISTING_FEE) ?> is an <strong>annual listing fee</strong>. Your vendor profile stays live for 12 months from activation. We'll remind you before expiry so you can renew. Optional premium upgrades (featured placement boost, gallery expansion) are available for enterprise vendors. Contact admin to upgrade.</p>
    </details>
    <details>
      <summary>How do I contact support?</summary>
      <p>Email <a href="mailto:<?= e(ADMIN_EMAIL) ?>" style="color:#2c6a54;font-weight:700"><?= e(ADMIN_EMAIL) ?></a> or WhatsApp <strong><?= e(ADMIN_WHATSAPP) ?></strong>. Average response time: under 2 hours on business days.</p>
    </details>
  </div>

</div>
</div>

<!-- Lucide icon library — required for all <i data-lucide="..."> tags on this page -->
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<script>
  /* Render all data-lucide icons on first paint */
  if (typeof lucide !== 'undefined') lucide.createIcons();
  document.addEventListener('DOMContentLoaded', function(){
    if (typeof lucide !== 'undefined') lucide.createIcons();
  });

  document.querySelectorAll('.pr-tab').forEach(tab => {
    tab.addEventListener('click', () => {
      const target = tab.dataset.target;
      document.querySelectorAll('.pr-tab').forEach(t => t.classList.remove('active'));
      document.querySelectorAll('.pr-panel').forEach(p => p.classList.remove('active'));
      tab.classList.add('active');
      document.getElementById(target).classList.add('active');
      if (typeof lucide !== 'undefined') lucide.createIcons();
    });
  });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
