<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$pageTitle = 'About Us — GooseDock';
$pageDesc  = 'Learn how GooseDock is transforming India\'s private security industry with anonymous, transparent, and fair tender & bidding processes.';
$activeNav = 'about';

$extraCss = <<<CSS
/* ── About page ── */
.about-hero {
  background: linear-gradient(135deg, var(--navy-dk) 0%, var(--navy) 55%, var(--navy-lt) 100%);
  padding: var(--sp-10) 0 var(--sp-9);
  color: var(--white);
  text-align: center;
  position: relative;
  overflow: hidden;
}
.about-hero::before {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(ellipse 70% 60% at 50% 80%, rgba(46,117,182,.18) 0%, transparent 70%);
  pointer-events: none;
}
.about-hero .breadcrumb {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  font-size: var(--text-sm);
  color: rgba(255,255,255,.55);
  margin-bottom: var(--sp-4);
  text-transform: uppercase;
  letter-spacing: .08em;
}
.about-hero .breadcrumb a { color: var(--gold); }
.about-hero h1 {
  font-size: var(--text-4xl);
  color: var(--white);
  margin-bottom: var(--sp-4);
  max-width: 660px;
  margin-inline: auto;
  line-height: 1.2;
}
.about-hero h1 .highlight { color: var(--gold); }
.about-hero > .container > p {
  font-size: var(--text-lg);
  color: rgba(255,255,255,.78);
  max-width: 580px;
  margin: 0 auto var(--sp-7);
  line-height: 1.7;
}
.hero-pill-row {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-3);
  justify-content: center;
}
.hero-pill {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  background: rgba(255,255,255,.10);
  border: 1px solid rgba(255,255,255,.18);
  border-radius: var(--radius-full);
  padding: 7px var(--sp-5);
  font-size: var(--text-sm);
  color: rgba(255,255,255,.88);
  backdrop-filter: blur(4px);
}
.hero-pill i { color: var(--gold); font-size: .85em; }

/* ── Mission / Vision split ── */
.mission-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--sp-6);
  align-items: stretch;
}
.mission-card {
  background: var(--card-bg);
  border-radius: var(--radius-lg);
  padding: var(--sp-8) var(--sp-7);
  box-shadow: var(--shadow-sm);
  border-top: 4px solid transparent;
  position: relative;
}
.mission-card.mission { border-top-color: var(--navy); }
.mission-card.vision  { border-top-color: var(--gold); }
.mission-card .mc-icon {
  width: 54px; height: 54px;
  border-radius: var(--radius-md);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.4rem;
  margin-bottom: var(--sp-5);
}
.mission-card.mission .mc-icon { background: rgba(13,45,82,.10); color: var(--navy); }
.mission-card.vision  .mc-icon { background: rgba(232,160,32,.12); color: var(--gold-dk); }
.mission-card h3 { margin-bottom: var(--sp-3); font-size: var(--text-2xl); }
.mission-card p  { color: var(--muted); font-size: var(--text-base); line-height: 1.75; }

/* ── Problem block ── */
.problem-section { background: var(--navy-dk); color: var(--white); }
.problem-section .section-head .label { color: var(--gold-lt); }
.problem-section .section-head h2 { color: var(--white); }
.problem-section .section-head p { color: rgba(255,255,255,.65); }
.problem-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--sp-5);
}
.problem-card {
  background: rgba(255,255,255,.06);
  border: 1px solid rgba(255,255,255,.10);
  border-radius: var(--radius-md);
  padding: var(--sp-6);
  transition: background var(--duration) var(--ease);
}
.problem-card:hover { background: rgba(255,255,255,.10); }
.problem-card .pc-num {
  font-size: var(--text-3xl);
  font-weight: var(--fw-black);
  color: var(--gold);
  line-height: 1;
  margin-bottom: var(--sp-3);
}
.problem-card h4 { color: var(--white); font-size: var(--text-lg); margin-bottom: var(--sp-3); }
.problem-card p  { color: rgba(255,255,255,.60); font-size: var(--text-base); line-height: 1.7; }

/* ── Solution differentiators ── */
.diff-list { display: flex; flex-direction: column; gap: var(--sp-4); }
.diff-item {
  display: flex;
  gap: var(--sp-5);
  align-items: flex-start;
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: var(--sp-5) var(--sp-6);
  transition: box-shadow var(--duration) var(--ease);
}
.diff-item:hover { box-shadow: var(--shadow); }
.diff-item .di-icon {
  flex-shrink: 0;
  width: 48px; height: 48px;
  border-radius: var(--radius);
  background: rgba(13,45,82,.07);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.2rem;
  color: var(--navy);
}
.diff-item .di-body h4 { margin-bottom: var(--sp-1); font-size: var(--text-md); }
.diff-item .di-body p  { font-size: var(--text-sm); color: var(--muted); line-height: 1.65; margin: 0; }
.diff-visual {
  position: sticky;
  top: 90px;
  background: var(--navy);
  border-radius: var(--radius-lg);
  padding: var(--sp-8);
  color: var(--white);
}
.diff-visual .dv-label {
  font-size: var(--text-xs);
  color: rgba(255,255,255,.45);
  text-transform: uppercase;
  letter-spacing: .1em;
  margin-bottom: var(--sp-6);
}
.dv-step {
  display: flex;
  align-items: center;
  gap: var(--sp-4);
  margin-bottom: var(--sp-5);
}
.dv-step:last-child { margin-bottom: 0; }
.dv-dot {
  flex-shrink: 0;
  width: 36px; height: 36px;
  border-radius: var(--radius-full);
  background: rgba(255,255,255,.10);
  border: 2px solid rgba(255,255,255,.20);
  display: flex; align-items: center; justify-content: center;
  font-size: .8rem;
  font-weight: var(--fw-bold);
  color: var(--gold);
}
.dv-step .dv-text { font-size: var(--text-sm); color: rgba(255,255,255,.78); line-height: 1.5; }
.dv-step .dv-text strong { color: var(--white); display: block; font-size: var(--text-base); }
.dv-connector {
  width: 2px; height: 20px;
  background: rgba(255,255,255,.12);
  margin: 0 0 var(--sp-5) 17px;
}

/* ── Values / Pillars ── */
.values-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--sp-5);
}
.value-card {
  background: var(--card-bg);
  border-radius: var(--radius-md);
  padding: var(--sp-6);
  box-shadow: var(--shadow-xs);
  border: 1px solid var(--border);
  text-align: center;
  transition: transform var(--duration) var(--ease), box-shadow var(--duration) var(--ease);
}
.value-card:hover {
  transform: translateY(-4px);
  box-shadow: var(--shadow-md);
}
.value-icon {
  width: 60px; height: 60px;
  border-radius: var(--radius-full);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.5rem;
  margin: 0 auto var(--sp-4);
}
.value-card:nth-child(1) .value-icon { background: rgba(13,45,82,.08);  color: var(--navy); }
.value-card:nth-child(2) .value-icon { background: rgba(232,160,32,.12); color: var(--gold-dk); }
.value-card:nth-child(3) .value-icon { background: rgba(27,122,62,.10);  color: var(--success); }
.value-card:nth-child(4) .value-icon { background: rgba(46,117,182,.10); color: var(--accent); }
.value-card:nth-child(5) .value-icon { background: rgba(192,57,43,.08);  color: var(--danger); }
.value-card:nth-child(6) .value-icon { background: rgba(13,45,82,.08);   color: var(--navy); }
.value-card h4 { margin-bottom: var(--sp-2); }
.value-card p  { font-size: var(--text-sm); color: var(--muted); line-height: 1.65; }

/* ── Industry stats strip ── */
.industry-strip {
  background: linear-gradient(90deg, var(--navy) 0%, var(--navy-lt) 100%);
  color: var(--white);
  padding: var(--sp-9) 0;
}
.industry-strip .section-head h2 { color: var(--white); }
.industry-strip .section-head .label { color: var(--gold-lt); }
.industry-strip .section-head p { color: rgba(255,255,255,.65); }
.ind-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: var(--sp-5);
  text-align: center;
}
.ind-stat { padding: var(--sp-5); }
.ind-stat .num {
  font-size: var(--text-4xl);
  font-weight: var(--fw-black);
  color: var(--gold);
  line-height: 1;
  margin-bottom: var(--sp-2);
}
.ind-stat .unit { font-size: var(--text-sm); color: rgba(255,255,255,.50); display: block; }
.ind-stat p { font-size: var(--text-sm); color: rgba(255,255,255,.72); margin-top: var(--sp-1); }

/* ── Team section ── */
.team-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--sp-5);
}
.team-card {
  background: var(--card-bg);
  border-radius: var(--radius-md);
  padding: var(--sp-6);
  box-shadow: var(--shadow-xs);
  border: 1px solid var(--border);
  text-align: center;
}
.team-avatar {
  width: 72px; height: 72px;
  border-radius: var(--radius-full);
  background: linear-gradient(135deg, var(--navy), var(--accent));
  display: flex; align-items: center; justify-content: center;
  font-size: 1.5rem;
  font-weight: var(--fw-black);
  color: var(--white);
  margin: 0 auto var(--sp-4);
  letter-spacing: -.5px;
}
.team-card h4 { margin-bottom: 2px; font-size: var(--text-md); }
.team-card .role { font-size: var(--text-sm); color: var(--gold-dk); font-weight: var(--fw-semibold); margin-bottom: var(--sp-3); }
.team-card p { font-size: var(--text-sm); color: var(--muted); line-height: 1.65; }

/* ── Bottom CTA ── */
.about-cta {
  background: linear-gradient(135deg, var(--navy-dk) 0%, var(--navy) 100%);
  border-radius: var(--radius-xl);
  padding: var(--sp-10) var(--sp-8);
  text-align: center;
  color: var(--white);
  margin: 0 auto;
  max-width: 820px;
}
.about-cta h2 { color: var(--white); font-size: var(--text-3xl); margin-bottom: var(--sp-4); }
.about-cta p  { color: rgba(255,255,255,.72); font-size: var(--text-lg); max-width: 520px; margin: 0 auto var(--sp-7); }
.about-cta-btns { display: flex; gap: var(--sp-4); justify-content: center; flex-wrap: wrap; }

/* ── Responsive ── */
@media (max-width: 1024px) {
  .problem-grid { grid-template-columns: 1fr 1fr; }
  .ind-grid     { grid-template-columns: repeat(2, 1fr); }
  .team-grid    { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 768px) {
  .about-hero h1 { font-size: var(--text-3xl); }
  .mission-grid  { grid-template-columns: 1fr; }
  .diff-section-inner { flex-direction: column; }
  .diff-visual   { position: static; }
  .problem-grid  { grid-template-columns: 1fr; }
  .values-grid   { grid-template-columns: 1fr 1fr; }
  .ind-grid      { grid-template-columns: 1fr 1fr; }
  .team-grid     { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
  .values-grid { grid-template-columns: 1fr; }
  .about-cta   { padding: var(--sp-8) var(--sp-5); }
}
CSS;

require_once __DIR__ . '/includes/header.php';
?>

<!-- ════════════════════════════════════════════════════════
     HERO
═══════════════════════════════════════════════════════════ -->
<section class="about-hero">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= APP_URL ?>/home.php">Home</a>
      <i class="fa-solid fa-chevron-right" style="font-size:.65em;opacity:.5"></i>
      About Us
    </div>

    <h1>Built to Fix a <span class="highlight">Broken</span> Industry</h1>

    <p>
      India's private security procurement has always been opaque — biased shortlisting, leaked bid prices, relationship-driven awards. GooseDock was built to make it fair, anonymous, and transparent.
    </p>

    <div class="hero-pill-row">
      <div class="hero-pill"><i class="fa-solid fa-shield-halved"></i> Security Industry Focused</div>
      <div class="hero-pill"><i class="fa-solid fa-user-secret"></i> 100% Anonymous Process</div>
      <div class="hero-pill"><i class="fa-solid fa-indian-rupee-sign"></i> Low Platform Commission</div>
      <div class="hero-pill"><i class="fa-solid fa-check-double"></i> Admin-Verified Agencies</div>
    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     MISSION & VISION
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="section-head">
      <span class="label"><i class="fa-solid fa-bullseye"></i> Who We Are</span>
      <h2>Mission &amp; Vision</h2>
      <p>Two clear goals that drive every decision we make at GooseDock.</p>
    </div>

    <div class="mission-grid">

      <div class="mission-card mission">
        <div class="mc-icon"><i class="fa-solid fa-rocket"></i></div>
        <h3>Our Mission</h3>
        <p>
          To create India's most trusted marketplace for security services procurement — where every tender is evaluated on merit, not relationships, and every agency wins based on quality and price alone.
        </p>
        <p style="margin-top:var(--sp-4)">
          We do this by anonymising both sides of every transaction, enforcing a structured bidding process, and only revealing identities after a fair deal is reached — never before.
        </p>
      </div>

      <div class="mission-card vision">
        <div class="mc-icon"><i class="fa-solid fa-eye"></i></div>
        <h3>Our Vision</h3>
        <p>
          A future where any organisation in India — from a corporate park to a hospital to a manufacturing unit — can find a reliable, verified, and competitively priced security partner without a single phone call or kickback.
        </p>
        <p style="margin-top:var(--sp-4)">
          Where security agencies compete on capability rather than contacts, and where transparency is not optional — it is built into the system.
        </p>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     THE PROBLEM
═══════════════════════════════════════════════════════════ -->
<section class="section problem-section">
  <div class="container">
    <div class="section-head">
      <span class="label"><i class="fa-solid fa-triangle-exclamation"></i> The Problem</span>
      <h2>What We Set Out to Fix</h2>
      <p>India's private security industry is worth ₹65,000 Cr — yet procurement is still done over WhatsApp, referrals, and handshakes.</p>
    </div>

    <div class="problem-grid">

      <div class="problem-card">
        <div class="pc-num">01</div>
        <h4>Bid Price Leakage</h4>
        <p>
          In traditional tenders, agencies often discover competitors' quotes through informal channels. This kills fair pricing and inflates contracts for the client.
        </p>
      </div>

      <div class="problem-card">
        <div class="pc-num">02</div>
        <h4>Relationship Bias</h4>
        <p>
          Procurement officers favour familiar agencies regardless of quality. New, capable agencies can never break through — not because they're not good, but because they're unknown.
        </p>
      </div>

      <div class="problem-card">
        <div class="pc-num">03</div>
        <h4>No Standardised Process</h4>
        <p>
          There is no platform for security-specific tenders. Organisations resort to generic portals that don't understand requirements like shift counts, ESI coverage, or license compliance.
        </p>
      </div>

      <div class="problem-card">
        <div class="pc-num">04</div>
        <h4>Identity Pressure</h4>
        <p>
          When agencies know who the client is, they tailor bids socially — calling decision-makers, sending gifts. Clients are then obligated by social pressure, not value.
        </p>
      </div>

      <div class="problem-card">
        <div class="pc-num">05</div>
        <h4>No Verification Layer</h4>
        <p>
          Clients have no way to verify if a security agency is licensed, financially stable, or has genuine operational capacity — until it's too late.
        </p>
      </div>

      <div class="problem-card">
        <div class="pc-num">06</div>
        <h4>Post-Award Disputes</h4>
        <p>
          Without a structured deal record, post-award disputes over scope, pricing, and SLAs are common. There's no platform trail to resolve them.
        </p>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     HOW WE'RE DIFFERENT
═══════════════════════════════════════════════════════════ -->
<section class="section" style="background:var(--bg-lt)">
  <div class="container">
    <div class="section-head">
      <span class="label"><i class="fa-solid fa-sparkles"></i> The GooseDock Way</span>
      <h2>How We're Different</h2>
      <p>Every feature is designed around one principle: let the work speak, not the relationship.</p>
    </div>

    <div style="display:flex;gap:var(--sp-8);align-items:flex-start" class="diff-section-inner">

      <div class="diff-list" style="flex:1">

        <div class="diff-item">
          <div class="di-icon"><i class="fa-solid fa-mask"></i></div>
          <div class="di-body">
            <h4>Double-Blind Anonymity</h4>
            <p>Clients and agencies operate under random IDs (e.g. Client #A4721 / Agency #B9834). Neither party can identify the other until both have confirmed the deal and paid the platform commission.</p>
          </div>
        </div>

        <div class="diff-item">
          <div class="di-icon"><i class="fa-solid fa-certificate"></i></div>
          <div class="di-body">
            <h4>Admin-Verified Agencies Only</h4>
            <p>Every agency is manually reviewed before they can bid. We check license validity, operational history, and financial standing — so clients never receive a bid from an unqualified firm.</p>
          </div>
        </div>

        <div class="diff-item">
          <div class="di-icon"><i class="fa-solid fa-clipboard-list"></i></div>
          <div class="di-body">
            <h4>Security-Specific Tender Forms</h4>
            <p>Our tender forms are purpose-built for security procurement — shift structures, guard counts, ESI/EPF compliance requirements, site-specific conditions, and license categories are all first-class fields.</p>
          </div>
        </div>

        <div class="diff-item">
          <div class="di-icon"><i class="fa-solid fa-handshake"></i></div>
          <div class="di-body">
            <h4>Commission-Gated Identity Reveal</h4>
            <p>Identity is only revealed after both parties commit and the platform commission (1–2%) is paid. This eliminates the incentive to take deals off-platform and ensures fair compensation for GooseDock's role.</p>
          </div>
        </div>

        <div class="diff-item">
          <div class="di-icon"><i class="fa-solid fa-chart-line"></i></div>
          <div class="di-body">
            <h4>Full Deal Audit Trail</h4>
            <p>Every tender, bid, shortlist, and acceptance is time-stamped and stored. Both parties have a clear record of what was agreed, protecting them in any post-award dispute.</p>
          </div>
        </div>

      </div>

      <!-- Visual aside -->
      <div class="diff-visual" style="width:300px;flex-shrink:0">
        <div class="dv-label">How a deal flows</div>

        <div class="dv-step">
          <div class="dv-dot">1</div>
          <div class="dv-text">
            <strong>Client posts tender</strong>
            Visible as Client #A4721
          </div>
        </div>
        <div class="dv-connector"></div>

        <div class="dv-step">
          <div class="dv-dot">2</div>
          <div class="dv-text">
            <strong>Agencies submit bids</strong>
            Visible as Agency #B9834
          </div>
        </div>
        <div class="dv-connector"></div>

        <div class="dv-step">
          <div class="dv-dot">3</div>
          <div class="dv-text">
            <strong>Client shortlists</strong>
            Based on price &amp; proposal only
          </div>
        </div>
        <div class="dv-connector"></div>

        <div class="dv-step">
          <div class="dv-dot">4</div>
          <div class="dv-text">
            <strong>Deal confirmed</strong>
            Both parties pay commission
          </div>
        </div>
        <div class="dv-connector"></div>

        <div class="dv-step">
          <div class="dv-dot" style="background:var(--gold);border-color:var(--gold);color:var(--navy-dk)">
            <i class="fa-solid fa-unlock"></i>
          </div>
          <div class="dv-text">
            <strong style="color:var(--gold-lt)">Identities revealed</strong>
            Contact details exchanged
          </div>
        </div>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     CORE VALUES
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="section-head">
      <span class="label"><i class="fa-solid fa-heart"></i> Our Values</span>
      <h2>What We Stand For</h2>
      <p>Six principles that guide every feature, every decision, and every line of code at GooseDock.</p>
    </div>

    <div class="values-grid">

      <div class="value-card">
        <div class="value-icon"><i class="fa-solid fa-scale-balanced"></i></div>
        <h4>Fairness First</h4>
        <p>Every agency gets an equal shot. Capability and price win deals — not connections or cashflows.</p>
      </div>

      <div class="value-card">
        <div class="value-icon"><i class="fa-solid fa-user-secret"></i></div>
        <h4>Absolute Anonymity</h4>
        <p>We enforce anonymity at the infrastructure level, not just by policy. Identity cannot leak — it's architecturally prevented.</p>
      </div>

      <div class="value-card">
        <div class="value-icon"><i class="fa-solid fa-shield-check"></i></div>
        <h4>Verified Trust</h4>
        <p>We don't accept self-declarations. Every agency is manually verified before they can participate in any tender.</p>
      </div>

      <div class="value-card">
        <div class="value-icon"><i class="fa-solid fa-eye"></i></div>
        <h4>Full Transparency</h4>
        <p>Clients see all bids clearly and fairly. The process is logged, time-stamped, and accountable at every step.</p>
      </div>

      <div class="value-card">
        <div class="value-icon"><i class="fa-solid fa-gauge-high"></i></div>
        <h4>Efficiency</h4>
        <p>We cut procurement time from weeks to days. No back-and-forth calls, no site visits before shortlisting, no paperwork.</p>
      </div>

      <div class="value-card">
        <div class="value-icon"><i class="fa-solid fa-handshake-simple"></i></div>
        <h4>Industry Respect</h4>
        <p>Security is a serious profession. We treat both clients and agencies as professionals deserving of a world-class platform.</p>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     INDUSTRY CONTEXT STATS
═══════════════════════════════════════════════════════════ -->
<section class="section industry-strip">
  <div class="container">
    <div class="section-head">
      <span class="label"><i class="fa-solid fa-chart-bar"></i> The Opportunity</span>
      <h2>India's Private Security Industry</h2>
      <p>A massive, underserved market that has never had a proper procurement platform — until now.</p>
    </div>

    <div class="ind-grid">
      <div class="ind-stat">
        <div class="num">₹65K<span class="unit">Crore</span></div>
        <p>Total industry size by 2025, growing at 16% CAGR</p>
      </div>
      <div class="ind-stat">
        <div class="num">9M+<span class="unit">Guards</span></div>
        <p>Active security personnel employed across India</p>
      </div>
      <div class="ind-stat">
        <div class="num">15K+<span class="unit">Agencies</span></div>
        <p>Registered private security agencies competing for business</p>
      </div>
      <div class="ind-stat">
        <div class="num">0<span class="unit">Platforms</span></div>
        <p>Dedicated anonymous procurement platforms before GooseDock</p>
      </div>
    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     TEAM
═══════════════════════════════════════════════════════════ -->
<section class="section" style="background:var(--bg-lt)">
  <div class="container">
    <div class="section-head">
      <span class="label"><i class="fa-solid fa-users"></i> The Team</span>
      <h2>Built by SOLVETAA</h2>
      <p>GooseDock is designed and developed by SOLVETAA — Solutions, Technology, Aesthetics — a product studio focused on solving real industry problems through clean, thoughtful software.</p>
    </div>

    <div class="team-grid">

      <div class="team-card">
        <div class="team-avatar">ST</div>
        <h4>Strategy &amp; Product</h4>
        <div class="role">SOLVETAA Core</div>
        <p>Responsible for product vision, market research, and defining the anonymity-first procurement model that makes GooseDock unique.</p>
      </div>

      <div class="team-card">
        <div class="team-avatar">EN</div>
        <h4>Engineering &amp; Backend</h4>
        <div class="role">SOLVETAA Core</div>
        <p>Builds the platform infrastructure — authentication, bidding engine, commission logic, and admin workflows using PHP 8 and MySQL.</p>
      </div>

      <div class="team-card">
        <div class="team-avatar">DS</div>
        <h4>Design &amp; Frontend</h4>
        <div class="role">SOLVETAA Core</div>
        <p>Responsible for the visual identity, design system, and every pixel of the user interface — across public pages and dashboards.</p>
      </div>

    </div>

    <p class="text-center text-muted mt-4" style="font-size:var(--text-sm)">
      <i class="fa-solid fa-envelope" style="color:var(--gold)"></i>
      Want to work with us or partner with GooseDock?
      <a href="<?= APP_URL ?>/contact.php" style="color:var(--navy);font-weight:var(--fw-semibold)">Contact our team</a>
    </p>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     BOTTOM CTA
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="about-cta">

      <div style="display:inline-flex;align-items:center;gap:var(--sp-2);background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);border-radius:var(--radius-full);padding:6px var(--sp-5);font-size:var(--text-sm);color:rgba(255,255,255,.75);margin-bottom:var(--sp-5)">
        <i class="fa-solid fa-flag" style="color:var(--gold)"></i>
        India's First Anonymous Security Tender Platform
      </div>

      <h2>Ready to Experience <span style="color:var(--gold)">Fair Procurement</span>?</h2>
      <p>Join hundreds of security clients and agencies already using GooseDock to make better deals — without the politics.</p>

      <div class="about-cta-btns">
        <a href="<?= APP_URL ?>/register.php?role=client" class="btn btn-gold btn-lg">
          <i class="fa-solid fa-plus"></i> Post a Tender Free
        </a>
        <a href="<?= APP_URL ?>/register.php?role=agency" class="btn btn-ghost btn-lg">
          <i class="fa-solid fa-briefcase"></i> Register as Agency
        </a>
      </div>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
