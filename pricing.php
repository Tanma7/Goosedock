<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$pageTitle = 'Pricing & Plans — GooseDock';
$pageDesc  = 'GooseDock is free to use. Post tenders and submit bids at no upfront cost. Optional Premium upgrades unlock advanced features for power users.';
$activeNav = 'pricing';

$extraCss = <<<CSS
/* ── Pricing page ── */
.pricing-hero {
  background: linear-gradient(135deg, var(--navy-dk) 0%, var(--navy) 55%, var(--navy-lt) 100%);
  padding: var(--sp-10) 0 var(--sp-9);
  color: var(--white);
  text-align: center;
  position: relative;
  overflow: hidden;
}
.pricing-hero::before {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(ellipse 60% 50% at 50% 80%, rgba(232,160,32,.12) 0%, transparent 70%);
  pointer-events: none;
}
.pricing-hero .breadcrumb {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  font-size: var(--text-sm);
  color: rgba(255,255,255,.55);
  margin-bottom: var(--sp-4);
  text-transform: uppercase;
  letter-spacing: .08em;
}
.pricing-hero .breadcrumb a { color: var(--gold); }
.pricing-hero h1 {
  font-size: var(--text-4xl);
  color: var(--white);
  margin-bottom: var(--sp-4);
  line-height: 1.2;
}
.pricing-hero h1 .highlight { color: var(--gold); }
.pricing-hero > .container > p {
  font-size: var(--text-lg);
  color: rgba(255,255,255,.75);
  max-width: 560px;
  margin: 0 auto;
  line-height: 1.7;
}

/* ── Toggle (monthly / annual) ── */
.billing-toggle {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-4);
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: var(--radius-full);
  padding: 6px var(--sp-3);
  margin-bottom: var(--sp-8);
  font-size: var(--text-sm);
  font-weight: var(--fw-semibold);
  color: var(--muted);
}
.billing-toggle .toggle-track {
  width: 44px; height: 24px;
  background: var(--border-dk);
  border-radius: var(--radius-full);
  position: relative;
  cursor: pointer;
  transition: background var(--duration) var(--ease);
}
.billing-toggle .toggle-track.on { background: var(--navy); }
.billing-toggle .toggle-thumb {
  width: 18px; height: 18px;
  background: var(--white);
  border-radius: var(--radius-full);
  position: absolute;
  top: 3px; left: 3px;
  transition: transform var(--duration) var(--ease);
  box-shadow: var(--shadow-xs);
}
.billing-toggle .toggle-track.on .toggle-thumb { transform: translateX(20px); }
.billing-toggle .save-badge {
  background: var(--gold);
  color: var(--navy);
  font-size: var(--text-xs);
  font-weight: var(--fw-bold);
  padding: 2px 8px;
  border-radius: var(--radius-full);
}

/* ── Plan cards ── */
.plans-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--sp-6);
  align-items: stretch;
}
.plan-card {
  background: var(--card-bg);
  border-radius: var(--radius-lg);
  border: 2px solid var(--border);
  padding: var(--sp-7);
  display: flex;
  flex-direction: column;
  position: relative;
  transition: box-shadow var(--duration-md) var(--ease), transform var(--duration-md) var(--ease);
}
.plan-card:hover {
  box-shadow: var(--shadow-md);
  transform: translateY(-4px);
}
.plan-card.featured {
  border-color: var(--gold);
  box-shadow: 0 0 0 1px var(--gold), var(--shadow-lg);
  transform: translateY(-6px);
}
.plan-card.featured:hover { transform: translateY(-10px); }

.plan-badge {
  position: absolute;
  top: -14px; left: 50%;
  transform: translateX(-50%);
  background: var(--gold);
  color: var(--navy);
  font-size: var(--text-xs);
  font-weight: var(--fw-black);
  text-transform: uppercase;
  letter-spacing: .08em;
  padding: 4px 16px;
  border-radius: var(--radius-full);
  white-space: nowrap;
}

.plan-icon {
  width: 52px; height: 52px;
  border-radius: var(--radius-md);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.3rem;
  margin-bottom: var(--sp-5);
}
.plan-card:nth-child(1) .plan-icon { background: rgba(13,45,82,.07);  color: var(--navy); }
.plan-card.featured     .plan-icon { background: rgba(232,160,32,.15); color: var(--gold-dk); }
.plan-card:nth-child(3) .plan-icon { background: rgba(46,117,182,.10); color: var(--accent); }

.plan-name {
  font-size: var(--text-lg);
  font-weight: var(--fw-bold);
  color: var(--navy);
  margin-bottom: var(--sp-1);
}
.plan-tagline {
  font-size: var(--text-sm);
  color: var(--muted);
  margin-bottom: var(--sp-5);
}

.plan-price {
  margin-bottom: var(--sp-6);
  padding-bottom: var(--sp-6);
  border-bottom: 1px solid var(--border);
}
.plan-price .amount {
  font-size: var(--text-4xl);
  font-weight: var(--fw-black);
  color: var(--navy);
  line-height: 1;
}
.plan-card.featured .plan-price .amount { color: var(--gold-dk); }
.plan-price .currency {
  font-size: var(--text-xl);
  font-weight: var(--fw-bold);
  vertical-align: top;
  margin-top: 6px;
  display: inline-block;
}
.plan-price .period {
  font-size: var(--text-sm);
  color: var(--muted);
  margin-top: var(--sp-1);
}
.plan-price .annual-note {
  font-size: var(--text-xs);
  color: var(--success);
  font-weight: var(--fw-semibold);
  margin-top: 2px;
}

.plan-features {
  list-style: none;
  margin-bottom: var(--sp-7);
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: var(--sp-3);
}
.plan-features li {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-3);
  font-size: var(--text-base);
  color: var(--text);
  line-height: 1.45;
}
.plan-features li .fi {
  flex-shrink: 0;
  width: 20px; height: 20px;
  border-radius: var(--radius-full);
  display: flex; align-items: center; justify-content: center;
  font-size: .7rem;
  margin-top: 1px;
}
.plan-features li .fi.yes  { background: var(--success-bg); color: var(--success); }
.plan-features li .fi.no   { background: var(--danger-bg);  color: var(--danger); }
.plan-features li .fi.part { background: var(--warning-bg); color: var(--warning); }
.plan-features li.muted-row { color: var(--muted); }

/* ── Commission block ── */
.commission-section { background: var(--bg-lt); }
.commission-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--sp-6);
  align-items: center;
}
.commission-explainer h3 { font-size: var(--text-2xl); margin-bottom: var(--sp-4); }
.commission-explainer p  { color: var(--muted); font-size: var(--text-base); line-height: 1.75; margin-bottom: var(--sp-4); }
.commission-rates {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--sp-4);
}
.rate-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: var(--sp-5);
  text-align: center;
}
.rate-card .rate-num {
  font-size: var(--text-3xl);
  font-weight: var(--fw-black);
  color: var(--navy);
  line-height: 1;
  margin-bottom: var(--sp-2);
}
.rate-card.gold-rate .rate-num { color: var(--gold-dk); }
.rate-card .rate-label { font-size: var(--text-sm); color: var(--muted); }
.rate-card .rate-who   { font-size: var(--text-xs); font-weight: var(--fw-bold); color: var(--navy); text-transform: uppercase; letter-spacing: .06em; margin-bottom: var(--sp-1); }

.commission-example {
  background: var(--navy);
  border-radius: var(--radius-lg);
  padding: var(--sp-7);
  color: var(--white);
}
.commission-example h4 { color: var(--white); font-size: var(--text-lg); margin-bottom: var(--sp-5); }
.calc-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: var(--sp-3) 0;
  border-bottom: 1px solid rgba(255,255,255,.08);
  font-size: var(--text-base);
}
.calc-row:last-child { border-bottom: none; font-weight: var(--fw-bold); padding-top: var(--sp-4); }
.calc-row .label { color: rgba(255,255,255,.65); }
.calc-row .value { color: var(--white); font-weight: var(--fw-semibold); }
.calc-row.total  .value { color: var(--gold); font-size: var(--text-xl); }

/* ── Feature comparison table ── */
.compare-table { width: 100%; border-collapse: collapse; }
.compare-table thead th {
  padding: var(--sp-4) var(--sp-5);
  text-align: center;
  font-size: var(--text-base);
  font-weight: var(--fw-bold);
  color: var(--navy);
  border-bottom: 2px solid var(--border);
}
.compare-table thead th:first-child { text-align: left; }
.compare-table thead .th-featured { color: var(--gold-dk); }
.compare-table tbody td {
  padding: var(--sp-3) var(--sp-5);
  font-size: var(--text-sm);
  border-bottom: 1px solid var(--border);
  text-align: center;
  color: var(--muted);
}
.compare-table tbody td:first-child {
  text-align: left;
  color: var(--text);
  font-weight: var(--fw-medium);
}
.compare-table tbody tr:hover td { background: var(--bg-lt); }
.compare-table .section-row td {
  background: var(--bg);
  font-size: var(--text-xs);
  font-weight: var(--fw-black);
  color: var(--navy);
  text-transform: uppercase;
  letter-spacing: .08em;
  padding-top: var(--sp-4);
}
.compare-table .section-row td:first-child { padding-left: var(--sp-5); }
.ct-check { color: var(--success); font-size: 1rem; }
.ct-cross  { color: var(--danger);  font-size: .85rem; }
.ct-part   { color: var(--warning); font-size: .85rem; }

/* ── FAQ ── */
.faq-list { max-width: 760px; margin: 0 auto; }
.faq-item {
  border-bottom: 1px solid var(--border);
}
.faq-q {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: var(--sp-4);
  padding: var(--sp-5) 0;
  cursor: pointer;
  font-size: var(--text-base);
  font-weight: var(--fw-semibold);
  color: var(--navy);
  user-select: none;
}
.faq-q .faq-icon { font-size: .8rem; color: var(--muted); flex-shrink: 0; transition: transform var(--duration) var(--ease); }
.faq-item.open .faq-icon { transform: rotate(180deg); }
.faq-a {
  font-size: var(--text-base);
  color: var(--muted);
  line-height: 1.75;
  max-height: 0;
  overflow: hidden;
  transition: max-height var(--duration-md) var(--ease), padding var(--duration-md) var(--ease);
}
.faq-item.open .faq-a { max-height: 300px; padding-bottom: var(--sp-5); }

/* ── CTA ── */
.pricing-cta {
  background: linear-gradient(135deg, var(--navy-dk) 0%, var(--navy) 100%);
  border-radius: var(--radius-xl);
  padding: var(--sp-10) var(--sp-8);
  text-align: center;
  color: var(--white);
  max-width: 820px;
  margin: 0 auto;
}
.pricing-cta h2 { color: var(--white); font-size: var(--text-3xl); margin-bottom: var(--sp-4); }
.pricing-cta p  { color: rgba(255,255,255,.72); font-size: var(--text-lg); max-width: 520px; margin: 0 auto var(--sp-7); }
.cta-btns { display: flex; gap: var(--sp-4); justify-content: center; flex-wrap: wrap; }

/* ── Responsive ── */
@media (max-width: 1024px) {
  .plans-grid { grid-template-columns: 1fr 1fr; }
  .plan-card.featured { transform: none; }
  .plan-card.featured:hover { transform: translateY(-4px); }
}
@media (max-width: 768px) {
  .pricing-hero h1 { font-size: var(--text-3xl); }
  .plans-grid      { grid-template-columns: 1fr; }
  .plan-card.featured { transform: none; }
  .commission-grid { grid-template-columns: 1fr; }
  .commission-rates{ grid-template-columns: 1fr 1fr; }
}
@media (max-width: 480px) {
  .compare-table thead th,
  .compare-table tbody td { padding-inline: var(--sp-3); }
  .pricing-cta { padding: var(--sp-8) var(--sp-5); }
}
CSS;

require_once __DIR__ . '/includes/header.php';
?>

<!-- ════════════════════════════════════════════════════════
     HERO
═══════════════════════════════════════════════════════════ -->
<section class="pricing-hero">
  <div class="container">

    <div class="breadcrumb">
      <a href="<?= APP_URL ?>/home.php">Home</a>
      <i class="fa-solid fa-chevron-right" style="font-size:.65em;opacity:.5"></i>
      Pricing
    </div>

    <h1>Simple, <span class="highlight">Transparent</span> Pricing</h1>

    <p>
      Start for free. Pay only when a deal closes. No subscriptions required — just a small commission on successful matches.
    </p>

  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     PLAN CARDS
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">

    <div class="section-head">
      <span class="label"><i class="fa-solid fa-tags"></i> Plans</span>
      <h2>Choose Your Plan</h2>
      <p>All plans include full access to the tender &amp; bidding engine. Premium unlocks priority features.</p>
    </div>

    <!-- Billing toggle -->
    <div style="text-align:center;margin-bottom:var(--sp-8)">
      <div class="billing-toggle" id="billingToggle">
        <span id="lblMonthly" style="color:var(--navy)">Monthly</span>
        <div class="toggle-track" id="toggleTrack">
          <div class="toggle-thumb"></div>
        </div>
        <span id="lblAnnual">Annual</span>
        <span class="save-badge">Save 20%</span>
      </div>
    </div>

    <div class="plans-grid">

      <!-- Free -->
      <div class="plan-card">
        <div class="plan-icon"><i class="fa-solid fa-seedling"></i></div>
        <div class="plan-name">Free</div>
        <div class="plan-tagline">For individuals just getting started</div>

        <div class="plan-price">
          <span class="currency">₹</span><span class="amount">0</span>
          <div class="period">forever free</div>
        </div>

        <ul class="plan-features">
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Post up to <strong>3 active tenders</strong></li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Submit unlimited bids</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Anonymous bidding &amp; viewing</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Basic tender filters</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Standard email notifications</li>
          <li><span class="fi no"><i class="fa-solid fa-xmark"></i></span> <span class="muted-row">Featured tender listing</span></li>
          <li><span class="fi no"><i class="fa-solid fa-xmark"></i></span> <span class="muted-row">Bid analytics dashboard</span></li>
          <li><span class="fi no"><i class="fa-solid fa-xmark"></i></span> <span class="muted-row">Priority support</span></li>
        </ul>

        <a href="<?= APP_URL ?>/register.php" class="btn btn-secondary btn-block">
          Get Started Free
        </a>
      </div>

      <!-- Premium — Featured -->
      <div class="plan-card featured">
        <div class="plan-badge"><i class="fa-solid fa-star"></i> Most Popular</div>
        <div class="plan-icon"><i class="fa-solid fa-crown"></i></div>
        <div class="plan-name">Premium</div>
        <div class="plan-tagline">For serious clients &amp; growing agencies</div>

        <div class="plan-price">
          <span class="currency">₹</span><span class="amount" id="premiumPrice">2,999</span>
          <div class="period" id="premiumPeriod">per month</div>
          <div class="annual-note hidden" id="premiumSaving"><i class="fa-solid fa-circle-check"></i> You save ₹7,196/year</div>
        </div>

        <ul class="plan-features">
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> <strong>Unlimited</strong> active tenders</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Submit unlimited bids</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Anonymous bidding &amp; viewing</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Advanced filters &amp; search</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Priority &amp; SMS notifications</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> <strong>Featured</strong> tender listing</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Full bid analytics dashboard</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Dedicated priority support</li>
        </ul>

        <a href="<?= APP_URL ?>/register.php" class="btn btn-gold btn-block">
          <i class="fa-solid fa-crown"></i> Get Premium
        </a>
      </div>

      <!-- Enterprise -->
      <div class="plan-card">
        <div class="plan-icon"><i class="fa-solid fa-building"></i></div>
        <div class="plan-name">Enterprise</div>
        <div class="plan-tagline">For large organisations &amp; agency chains</div>

        <div class="plan-price">
          <span class="amount" style="font-size:var(--text-2xl);line-height:1.2">Custom</span>
          <div class="period">volume pricing</div>
        </div>

        <ul class="plan-features">
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Everything in Premium</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Multi-user team accounts</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Bulk tender management</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Custom commission rates</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> Dedicated account manager</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> SLA-backed uptime guarantee</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> White-label options</li>
          <li><span class="fi yes"><i class="fa-solid fa-check"></i></span> API access for integrations</li>
        </ul>

        <a href="<?= APP_URL ?>/contact.php" class="btn btn-primary btn-block">
          <i class="fa-solid fa-phone"></i> Contact Sales
        </a>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     COMMISSION MODEL
═══════════════════════════════════════════════════════════ -->
<section class="section commission-section">
  <div class="container">

    <div class="section-head">
      <span class="label"><i class="fa-solid fa-percent"></i> Commission Model</span>
      <h2>Pay Only When You Close a Deal</h2>
      <p>No monthly lock-in. GooseDock earns only when you do — a small platform commission on confirmed deals.</p>
    </div>

    <div class="commission-grid">

      <div>
        <div class="commission-explainer">
          <h3>How Commission Works</h3>
          <p>
            When both the client and agency confirm a deal, GooseDock charges a small commission from each side before revealing identities. This is the only moment we earn money — aligning our incentives with yours.
          </p>
          <p>
            Commission is calculated on the <strong>first-month contract value</strong> of the deal. Premium members enjoy a reduced rate as a reward for their commitment.
          </p>
        </div>

        <div class="commission-rates">
          <div class="rate-card">
            <div class="rate-who">Free Users</div>
            <div class="rate-num">2%</div>
            <div class="rate-label">per confirmed deal</div>
          </div>
          <div class="rate-card gold-rate">
            <div class="rate-who">Premium Users</div>
            <div class="rate-num">1%</div>
            <div class="rate-label">per confirmed deal</div>
          </div>
        </div>
      </div>

      <!-- Calculator example -->
      <div class="commission-example">
        <h4><i class="fa-solid fa-calculator" style="color:var(--gold);margin-right:var(--sp-2)"></i> Example Calculation</h4>

        <div class="calc-row">
          <span class="label">Monthly contract value</span>
          <span class="value">₹5,00,000</span>
        </div>
        <div class="calc-row">
          <span class="label">Deal confirmed by client</span>
          <span class="value"><i class="fa-solid fa-circle-check" style="color:#4ade80"></i> Yes</span>
        </div>
        <div class="calc-row">
          <span class="label">Deal confirmed by agency</span>
          <span class="value"><i class="fa-solid fa-circle-check" style="color:#4ade80"></i> Yes</span>
        </div>
        <div class="calc-row">
          <span class="label">Commission rate (Free)</span>
          <span class="value">2%</span>
        </div>
        <div class="calc-row">
          <span class="label">Client commission due</span>
          <span class="value">₹10,000</span>
        </div>
        <div class="calc-row">
          <span class="label">Agency commission due</span>
          <span class="value">₹10,000</span>
        </div>
        <div class="calc-row total">
          <span class="label">Total platform fee</span>
          <span class="value">₹20,000</span>
        </div>

        <p style="font-size:var(--text-xs);color:rgba(255,255,255,.40);margin-top:var(--sp-4);line-height:1.5">
          * With Premium (1% rate), total fee would be ₹10,000 — saving ₹10,000 on this single deal.
        </p>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     FULL FEATURE COMPARISON
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">

    <div class="section-head">
      <span class="label"><i class="fa-solid fa-table-columns"></i> Comparison</span>
      <h2>Full Feature Breakdown</h2>
      <p>See exactly what's included in each plan.</p>
    </div>

    <div style="overflow-x:auto;border-radius:var(--radius-md);border:1px solid var(--border);box-shadow:var(--shadow-sm)">
      <table class="compare-table">
        <thead>
          <tr style="background:var(--bg)">
            <th style="width:42%">Feature</th>
            <th>Free</th>
            <th class="th-featured">Premium</th>
            <th>Enterprise</th>
          </tr>
        </thead>
        <tbody>

          <!-- Tender Management -->
          <tr class="section-row"><td colspan="4">Tender Management</td></tr>
          <tr>
            <td>Post tenders</td>
            <td>Up to 3</td>
            <td><strong style="color:var(--gold-dk)">Unlimited</strong></td>
            <td>Unlimited</td>
          </tr>
          <tr>
            <td>Featured / priority listing</td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Tender deadline reminders</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Bulk tender import</td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>

          <!-- Bidding -->
          <tr class="section-row"><td colspan="4">Bidding</td></tr>
          <tr>
            <td>Submit bids</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Anonymous bidding</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Bid revision / resubmit</td>
            <td>1 revision</td>
            <td>Unlimited</td>
            <td>Unlimited</td>
          </tr>
          <tr>
            <td>Bid performance analytics</td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>

          <!-- Discovery -->
          <tr class="section-row"><td colspan="4">Discovery &amp; Filters</td></tr>
          <tr>
            <td>Browse open tenders</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Advanced filters (budget, city, type)</td>
            <td>Basic</td>
            <td>Full</td>
            <td>Full + API</td>
          </tr>
          <tr>
            <td>Saved tender searches</td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>

          <!-- Notifications -->
          <tr class="section-row"><td colspan="4">Notifications</td></tr>
          <tr>
            <td>Email notifications</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>SMS notifications</td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Real-time in-app alerts</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>

          <!-- Commission -->
          <tr class="section-row"><td colspan="4">Commission &amp; Deals</td></tr>
          <tr>
            <td>Platform commission per deal</td>
            <td>2%</td>
            <td><strong style="color:var(--gold-dk)">1%</strong></td>
            <td>Custom</td>
          </tr>
          <tr>
            <td>Identity reveal on deal close</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Deal audit trail</td>
            <td>90 days</td>
            <td>2 years</td>
            <td>Unlimited</td>
          </tr>

          <!-- Support -->
          <tr class="section-row"><td colspan="4">Support</td></tr>
          <tr>
            <td>Email support</td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Priority support queue</td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>
          <tr>
            <td>Dedicated account manager</td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-xmark ct-cross"></i></td>
            <td><i class="fa-solid fa-check ct-check"></i></td>
          </tr>

        </tbody>
      </table>
    </div>

  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     FAQ
═══════════════════════════════════════════════════════════ -->
<section class="section" style="background:var(--bg-lt)">
  <div class="container">

    <div class="section-head">
      <span class="label"><i class="fa-solid fa-circle-question"></i> FAQ</span>
      <h2>Pricing Questions Answered</h2>
    </div>

    <div class="faq-list" id="pricingFaq">

      <div class="faq-item">
        <div class="faq-q">
          Is there really no upfront cost to post a tender?
          <i class="fa-solid fa-chevron-down faq-icon"></i>
        </div>
        <div class="faq-a">Yes — completely free. You create an account, post your tender, and receive bids at zero cost. GooseDock only charges when you confirm a deal and we reveal the agency's identity to you.</div>
      </div>

      <div class="faq-item">
        <div class="faq-q">
          What is the commission calculated on?
          <i class="fa-solid fa-chevron-down faq-icon"></i>
        </div>
        <div class="faq-a">Commission is calculated on the first-month value of the confirmed contract. For example, if the bid accepted is ₹5,00,000/month, and you are on a Free plan, your commission is ₹10,000 (2%). The agency pays the same amount independently.</div>
      </div>

      <div class="faq-item">
        <div class="faq-q">
          Do both client and agency pay commission?
          <i class="fa-solid fa-chevron-down faq-icon"></i>
        </div>
        <div class="faq-a">Yes. Each party pays commission independently based on their own plan tier. A Free client pays 2% and a Premium agency pays 1% — they are separate transactions with no cross-dependence.</div>
      </div>

      <div class="faq-item">
        <div class="faq-q">
          Can I upgrade from Free to Premium at any time?
          <i class="fa-solid fa-chevron-down faq-icon"></i>
        </div>
        <div class="faq-a">Yes. You can upgrade from the Upgrade page inside your dashboard at any time. Your existing tenders and bids carry over, and your reduced 1% commission rate applies to all deals confirmed after the upgrade date.</div>
      </div>

      <div class="faq-item">
        <div class="faq-q">
          What happens if a deal falls through after identities are revealed?
          <i class="fa-solid fa-chevron-down faq-icon"></i>
        </div>
        <div class="faq-a">Commission is charged at the point of identity reveal — before the physical contract is signed. GooseDock does not guarantee contract execution; we guarantee a fair, anonymous discovery process. We recommend using the reveal as a signal of serious intent.</div>
      </div>

      <div class="faq-item">
        <div class="faq-q">
          Is Premium billed monthly or annually?
          <i class="fa-solid fa-chevron-down faq-icon"></i>
        </div>
        <div class="faq-a">Both options are available. Annual billing saves you 20% — equivalent to getting 2.4 months free. You can switch between billing cycles at renewal time.</div>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     BOTTOM CTA
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="pricing-cta">

      <div style="display:inline-flex;align-items:center;gap:var(--sp-2);background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);border-radius:var(--radius-full);padding:6px var(--sp-5);font-size:var(--text-sm);color:rgba(255,255,255,.75);margin-bottom:var(--sp-5)">
        <i class="fa-solid fa-rocket" style="color:var(--gold)"></i>
        No credit card required to start
      </div>

      <h2>Start <span style="color:var(--gold)">Free</span> Today</h2>
      <p>Create your account in under 2 minutes. Post your first tender or browse open opportunities — no payment needed.</p>

      <div class="cta-btns">
        <a href="<?= APP_URL ?>/register.php?role=client" class="btn btn-gold btn-lg">
          <i class="fa-solid fa-plus"></i> Post a Tender Free
        </a>
        <a href="<?= APP_URL ?>/register.php?role=agency" class="btn btn-ghost btn-lg">
          <i class="fa-solid fa-briefcase"></i> Join as Agency
        </a>
      </div>

    </div>
  </div>
</section>

<?php
$extraJs = <<<JS
// Billing toggle
(function(){
  const track   = document.getElementById('toggleTrack');
  const price   = document.getElementById('premiumPrice');
  const period  = document.getElementById('premiumPeriod');
  const saving  = document.getElementById('premiumSaving');
  const lblM    = document.getElementById('lblMonthly');
  const lblA    = document.getElementById('lblAnnual');
  if (!track) return;

  let annual = false;
  track.addEventListener('click', function(){
    annual = !annual;
    track.classList.toggle('on', annual);
    lblM.style.color = annual ? '' : 'var(--navy)';
    lblA.style.color = annual ? 'var(--navy)' : '';
    if (annual) {
      price.textContent  = '2,399';
      period.textContent = 'per month, billed annually';
      saving.classList.remove('hidden');
    } else {
      price.textContent  = '2,999';
      period.textContent = 'per month';
      saving.classList.add('hidden');
    }
  });
})();

// FAQ accordion
(function(){
  const items = document.querySelectorAll('#pricingFaq .faq-item');
  items.forEach(function(item){
    item.querySelector('.faq-q').addEventListener('click', function(){
      const isOpen = item.classList.contains('open');
      items.forEach(function(i){ i.classList.remove('open'); });
      if (!isOpen) item.classList.add('open');
    });
  });
})();
JS;

require_once __DIR__ . '/includes/footer.php';
?>
