<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$pageTitle = 'About Us — GooseDock';
$pageDesc  = 'Learn how GooseDock is transforming India\'s private security industry with anonymous, transparent, and fair tender & bidding processes.';
$activeNav = 'about';

$extraCss = <<<CSS
/* ══════════════════════════════════════════════════
   ABOUT — Editorial (home.php theme)
   ══════════════════════════════════════════════════ */
.container { max-width:1160px; margin:0 auto; padding:0 28px; }

/* ── Hero ─────────────────────────────────────── */
.about-hero {
  padding:80px 28px 64px; text-align:center;
  background:
    radial-gradient(circle at 15% 25%, rgba(192,101,74,.08), transparent 45%),
    radial-gradient(circle at 85% 75%, rgba(44,106,84,.06), transparent 50%);
  border-bottom:1px solid rgba(26,20,20,.1);
  position:relative;
}
.about-hero::after {
  content:''; position:absolute; bottom:-1px; left:50%;
  transform:translateX(-50%);
  width:80px; height:3px; background:#c0654a;
  box-shadow:0 0 10px rgba(192,101,74,.4);
}
.about-hero .s-label {
  display:inline-flex; align-items:center; gap:12px;
  padding:9px 22px 9px 16px;
  background:rgba(255,250,240,.75);
  border:1px solid #c0654a; border-radius:0;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.72rem; font-weight:800; letter-spacing:2.8px; text-transform:uppercase;
  color:#2c6a54; margin-bottom:22px;
  position:relative; overflow:hidden;
  box-shadow:
    0 8px 22px rgba(192,101,74,.2),
    0 2px 6px rgba(192,101,74,.12),
    inset 0 1px 0 rgba(255,255,255,.7),
    inset 0 -1px 0 rgba(192,101,74,.2);
  -webkit-background-clip:initial !important;
  -webkit-text-fill-color:#2c6a54 !important;
  background-clip:initial !important;
}
.about-hero .s-label::before {
  content:''; position:absolute; top:0; bottom:0; left:-40%;
  width:35%; background:rgba(255,255,255,.55);
  transform:skewX(-22deg); animation:aboutShine 5s ease-in-out infinite;
  pointer-events:none;
}
@keyframes aboutShine { 0%,45%{left:-40%} 70%,100%{left:140%} }
.about-hero .s-label::after { display:none; }
.about-hero .s-label i { color:#c0654a; filter:drop-shadow(0 1px 2px rgba(192,101,74,.5)); position:relative; z-index:1; }
.about-hero .s-label > *:not(i) { position:relative; z-index:1; }
.s-label-tail { display:none; }

.about-hero h1 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:clamp(2.2rem,5vw,3.4rem); font-weight:900;
  color:#1a1414; margin:0 auto 22px;
  max-width:860px; line-height:1.1; letter-spacing:-1.4px;
}
.about-hero h1 span {
  color:#c0654a !important; font-style:italic;
  background:none !important;
  -webkit-text-fill-color:#c0654a !important;
  text-shadow:0 2px 12px rgba(192,101,74,.25);
}
.about-hero > .container > p {
  font-family:'Inter',sans-serif;
  font-size:1rem; color:#6b6b6b;
  max-width:680px; margin:0 auto; line-height:1.7;
}

/* ── Section base ─────────────────────────────── */
.section {
  padding:80px 28px; position:relative;
  border-bottom:1px solid rgba(26,20,20,.08);
}
.section-head { text-align:center; margin-bottom:52px; }
.section-head .s-label {
  display:inline-flex; align-items:center; gap:8px;
  padding:5px 12px; background:linear-gradient(135deg,rgba(192,101,74,.12),rgba(192,101,74,.04));
  border:1px solid rgba(192,101,74,.4); border-radius:0;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem; font-weight:800; letter-spacing:2px; text-transform:uppercase;
  color:#c0654a; margin-bottom:18px;
  box-shadow:inset 0 1px 0 rgba(255,255,255,.5), 0 3px 8px rgba(192,101,74,.12);
  -webkit-background-clip:initial !important;
  -webkit-text-fill-color:#c0654a !important;
  background-clip:initial !important;
}
.section-head .s-label::before { display:none; }
.section-head .s-label i { color:#c0654a; }
.section-head h2 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:clamp(1.8rem,3.5vw,2.4rem); font-weight:900;
  color:#1a1414 !important; margin:0 auto 14px;
  letter-spacing:-.8px; line-height:1.15;
}
.section-head > p {
  font-family:'Inter',sans-serif;
  font-size:.95rem; color:#6b6b6b;
  max-width:620px; margin:0 auto; line-height:1.65;
}

/* Alternating section bg */
.section:nth-child(even) { background:rgba(255,250,240,.5); }

/* ── Mission / Vision ─────────────────────────── */
.mission-grid {
  display:grid; grid-template-columns:1fr 1fr;
  gap:24px; max-width:1120px; margin:0 auto;
}
.mission-card {
  position:relative;
  background:linear-gradient(180deg,#fffbf2 0%,#fff 100%);
  border:1px solid rgba(26,20,20,.1);
  border-left:3px solid #2c6a54;
  border-radius:0;
  padding:32px;
  box-shadow:0 8px 20px rgba(44,106,84,.08),0 1px 3px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.7);
  overflow:hidden;
  transition:transform .3s cubic-bezier(.4,0,.2,1),box-shadow .3s,border-left-color .3s;
}
.mission-card::before {
  content:''; position:absolute; inset:0;
  background:transparent;
  pointer-events:none;
}
.mission-card:nth-child(2) { border-left-color:#c0654a; }
.mission-card:hover {
  transform:translateY(-4px);
  box-shadow:0 18px 36px rgba(44,106,84,.14),0 4px 10px rgba(0,0,0,.06);
}
.mission-card > * { position:relative; z-index:1; }
.mission-card h3 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.3rem; font-weight:800;
  color:#1a1414; margin:0 0 18px;
  display:flex; align-items:center; gap:12px;
  letter-spacing:-.4px;
}
.mission-card h3 i {
  width:38px; height:38px; border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#2c6a54,#2c6a54 60%,#2c6a54 100%);
  color:#fffbf2;
  display:flex; align-items:center; justify-content:center;
  font-size:.9rem;
  border:1px solid rgba(0,0,0,.08);
  box-shadow:0 6px 14px rgba(44,106,84,.4),inset 0 2px 0 rgba(255,255,255,.28),inset 0 -2px 0 rgba(0,0,0,.08);
  transform:perspective(180px) rotateX(10deg) rotateY(-10deg);
  transition:transform .35s;
  position:relative;
  filter:drop-shadow(0 1px 2px rgba(0,0,0,.1));
}
.mission-card h3 i::after {
  content:''; position:absolute; top:3px; left:6px;
  width:10px; height:6px; border-radius:50%;
  background:radial-gradient(ellipse,rgba(255,255,255,.5),rgba(255,255,255,0) 70%);
  pointer-events:none;
}
.mission-card:hover h3 i { transform:perspective(180px) rotateX(0) rotateY(0) scale(1.06); }
.mission-card:nth-child(2) h3 i {
  background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#2c6a54 100%);
  box-shadow:0 6px 14px rgba(192,101,74,.45),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.08);
}
.mission-card p {
  font-family:'Inter',sans-serif;
  font-size:.95rem; color:#3d2e26; line-height:1.7;
  margin:0; font-weight:500;
}
.mission-card p + p { margin-top:14px !important; color:#6b6b6b; }

/* ── Problem section — charcoal stage ─────────── */
.problem-section {
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 100%) !important;
  color:#FAF9F5; position:relative; overflow:hidden;
}
.problem-section::before {
  content:''; position:absolute; inset:0;
  background:
    radial-gradient(circle at 15% 25%, rgba(192,101,74,.12), transparent 40%),
    radial-gradient(circle at 85% 75%, rgba(44,106,84,.18), transparent 50%),
    none;
  pointer-events:none;
}
.problem-section > * { position:relative; z-index:1; }
.problem-section .section-head .s-label {
  background:linear-gradient(135deg,rgba(192,101,74,.18),rgba(192,101,74,.06)) !important;
  border-color:rgba(192,101,74,.4);
  color:#c0654a !important;
  -webkit-text-fill-color:#c0654a !important;
  box-shadow:inset 0 1px 0 rgba(255,255,255,.08), 0 4px 10px rgba(192,101,74,.25) !important;
}
.problem-section .section-head .s-label i { color:#c0654a; }
.problem-section .section-head h2 { color:#fffbf2 !important; text-shadow:0 2px 10px rgba(0,0,0,.5); }
.problem-section .section-head h2 em { color:#c0654a; font-style:italic; }
.problem-section .section-head > p { color:rgba(239,229,208,.72); }

.problem-grid {
  display:grid; grid-template-columns:repeat(3,1fr);
  gap:18px; max-width:1120px; margin:0 auto;
}
.problem-card {
  position:relative;
  background:rgba(255,250,240,.04);
  border:1px solid rgba(192,101,74,.22);
  border-left:3px solid #c0654a;
  border-radius:0;
  padding:26px 22px 22px;
  transition:all .3s cubic-bezier(.4,0,.2,1);
  overflow:hidden;
}
.problem-card:hover {
  background:rgba(255,250,240,.08);
  border-left-color:#c0654a;
  transform:translateY(-3px);
  box-shadow:0 16px 30px rgba(0,0,0,.12);
}
.problem-card .num {
  display:inline-flex; align-items:center; justify-content:center;
  width:42px; height:42px; border-radius:50%;
  background:#2c6a54;
  color:#FAF9F5;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.9rem; font-weight:800; letter-spacing:-.5px;
  margin-bottom:16px;
  border:none;
  box-shadow:0 3px 8px rgba(44,106,84,.22);
  transform:none;
  transition:transform .25s ease;
  position:relative;
}
.problem-card .num::before { display:none !important; }
/* Middle (02) gets the coral accent — alternating pattern */
.problem-card:nth-child(2) .num {
  background:#c0654a;
  box-shadow:0 3px 8px rgba(192,101,74,.22);
}
.problem-card:hover .num { transform:scale(1.06); }
.problem-card h4 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.98rem; font-weight:800;
  color:#fffbf2; margin:0 0 10px;
  letter-spacing:-.2px;
}
.problem-card p {
  font-family:'Inter',sans-serif;
  font-size:.86rem; color:rgba(239,229,208,.72);
  line-height:1.65; margin:0;
}

/* ── Values grid ──────────────────────────────── */
.values-grid {
  display:grid; grid-template-columns:repeat(3,1fr);
  gap:18px; max-width:1120px; margin:0 auto;
}
.value-card {
  position:relative;
  background:linear-gradient(180deg,#fffbf2 0%,#fff 100%);
  border:1px solid rgba(26,20,20,.1);
  border-top:3px solid #c0654a;
  border-radius:0;
  padding:28px 24px;
  text-align:center;
  box-shadow:0 10px 24px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.85);
  transition:all .35s cubic-bezier(.4,0,.2,1);
  overflow:hidden;
}
.value-card::before {
  content:''; position:absolute; inset:0;
  background:transparent;
  pointer-events:none;
}
.value-card::after { display:none; }
.value-card > * { position:relative; z-index:1; }
.value-card:hover {
  transform:translateY(-4px);
  border-top-color:#2c6a54;
  box-shadow:0 20px 40px rgba(192,101,74,.18),0 6px 14px rgba(0,0,0,.08);
}
.value-icon {
  width:52px; height:52px; border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%);
  color:#fffbf2;
  display:flex; align-items:center; justify-content:center;
  font-size:1.3rem; margin:0 auto 16px;
  border:1px solid rgba(44,106,84,.4);
  box-shadow:0 10px 22px rgba(44,106,84,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.45),inset 0 -3px 5px rgba(44,106,84,.35),inset 2px 2px 4px rgba(255,255,255,.25);
  transform:perspective(260px) rotateX(10deg) rotateY(-10deg);
  transition:transform .35s cubic-bezier(.4,0,.2,1);
  position:relative;
}
/* value-icon uses a div not <i>, so ::before is safe — keep it as-is but use ::after to be safe with any nested FA */
.value-icon::after {
  content:''; position:absolute; top:4px; left:8px;
  width:14px; height:9px; border-radius:50%;
  background:radial-gradient(ellipse,rgba(255,255,255,.5),rgba(255,255,255,0) 70%);
  pointer-events:none;
}
.value-card:hover .value-icon { transform:perspective(260px) rotateX(0) rotateY(0) scale(1.06); }
.value-card:nth-child(2n) .value-icon {
  background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%);
  border:1px solid rgba(192,101,74,.4);
  box-shadow:0 10px 22px rgba(192,101,74,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.5),inset 0 -3px 5px rgba(192,101,74,.35),inset 2px 2px 4px rgba(255,255,255,.3);
}
.value-card h4 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1rem; font-weight:800;
  color:#1a1414; margin:0 0 10px;
  letter-spacing:-.2px;
}
.value-card p {
  font-family:'Inter',sans-serif;
  font-size:.86rem; color:#6b6b6b;
  line-height:1.6; margin:0;
}

/* ── Bottom CTA ───────────────────────────────── */
.about-cta {
  position:relative;
  background:linear-gradient(135deg,#2c6a54 0%,#2c6a54 100%);
  border:1px solid rgba(192,101,74,.4);
  border-left:4px solid #c0654a;
  border-radius:0;
  padding:54px 44px; text-align:center;
  color:#fffbf2;
  margin:0 auto; max-width:920px;
  box-shadow:0 22px 50px rgba(0,0,0,.4),0 6px 14px rgba(192,101,74,.15),inset 0 1px 0 rgba(255,255,255,.08);
  overflow:hidden;
}
.about-cta::before {
  content:''; position:absolute; inset:0;
  background:
    radial-gradient(circle at 15% 30%, rgba(192,101,74,.2), transparent 45%),
    radial-gradient(circle at 85% 70%, rgba(192,101,74,.15), transparent 50%),
    none;
  pointer-events:none;
}
.about-cta::after {
  content:'GOOSEDOCK · PREMIUM';
  position:absolute; top:14px; right:22px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem; font-weight:800; letter-spacing:2px;
  color:rgba(192,101,74,.35);
}
.about-cta > * { position:relative; z-index:1; }
.about-cta h2 {
  color:#fffbf2 !important;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:clamp(1.6rem,3.2vw,2.1rem);
  font-weight:900; margin:0 0 14px;
  letter-spacing:-.6px;
  text-shadow:0 2px 10px rgba(0,0,0,.5);
}
.about-cta h2 em { color:#c0654a; font-style:italic; }
.about-cta p {
  color:rgba(239,229,208,.8);
  font-family:'Inter',sans-serif;
  font-size:1rem; margin:0 0 28px; line-height:1.65;
  max-width:560px; margin-left:auto; margin-right:auto;
}
.cta-btns { display:flex; gap:14px; justify-content:center; flex-wrap:wrap; }

.btn {
  display:inline-flex; align-items:center; gap:8px;
  padding:12px 24px; border-radius:10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.74rem; font-weight:800;
  letter-spacing:1.2px; text-transform:uppercase;
  text-decoration:none;
  transition:all .25s cubic-bezier(.4,0,.2,1);
  cursor:pointer; border:none;
}
.btn-primary {
  color:#FAF9F5;
  background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);
  border:1px solid #c0654a;
  border-radius:10px;
  box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  position:relative; overflow:hidden;
}
.btn-primary::before {
  content:''; position:absolute; top:0; left:-100%;
  width:40%; height:100%;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.3),transparent);
  animation:aboutCtaShine 3s ease-in-out infinite;
}
@keyframes aboutCtaShine { 0%,70%{left:-100%} 100%{left:150%} }
.btn-primary:hover {
  color:#FAF9F5;
  box-shadow:0 10px 20px rgba(192,101,74,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.18);
  transform:translateY(-1px);
}
.about-cta .btn-secondary {
  background:transparent !important;
  background-image:none !important;
  color:#fffbf2 !important;
  border:1px solid rgba(239,229,208,.4) !important;
  border-bottom:2px solid rgba(192,101,74,.6) !important;
  box-shadow:none !important;
}
.about-cta .btn-secondary:hover {
  background:rgba(255,250,240,.95) !important;
  background-image:none !important;
  border-color:#c0654a !important;
  border-bottom-color:#c0654a !important;
  color:#c0654a !important;
  transform:translateY(-2px);
  box-shadow:0 8px 18px rgba(192,101,74,.25) !important;
}
/* Lock primary CTA hover so it never collapses to bg=text colour */
.about-cta .btn-primary{
  background:linear-gradient(180deg,#c0654a 0%,#a04a30 100%) !important;
  color:#FAF9F5 !important;
  border:1px solid #a04a30 !important;
  box-shadow:0 6px 14px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.25) !important;
}
.about-cta .btn-primary:hover{
  background:linear-gradient(180deg,#d2745a 0%,#a04a30 100%) !important;
  color:#FFFEFA !important;
  border-color:#FAF9F5 !important;
  box-shadow:0 12px 24px rgba(192,101,74,.5),inset 0 1px 0 rgba(255,255,255,.3) !important;
  transform:translateY(-2px);
}
.about-cta .btn-primary i,.about-cta .btn-secondary i{flex-shrink:0}

/* ── Responsive ────────────────────────────── */
@media (max-width:900px) {
  .mission-grid, .problem-grid, .values-grid { grid-template-columns:1fr !important; }
}
@media (max-width:768px) {
  .about-hero { padding:64px 24px 48px; }
  .section { padding:56px 24px; }
  .about-cta { padding:40px 28px; }
}
@media (max-width:480px) {
  .values-grid { grid-template-columns:1fr !important; }
}
CSS;

require_once __DIR__ . '/includes/header.php';
?>
<script>document.body.classList.add("has-public-rails");</script>
<div class="gd-public-shell">
<?php
include __DIR__ . "/includes/public-left-rail.php";
include __DIR__ . "/includes/public-right-rail.php";
?>

<!-- ════════════════════════════════════════════════════════
     HERO
═══════════════════════════════════════════════════════════ -->
<section class="about-hero">
  <div class="container">
    <span class="s-label"><i class="fa-solid fa-bullseye"></i> <span>Who We Are</span></span>
    <h1>India's <span>First</span> Anonymous Security Tender Platform</h1>
    <p>
      No one has ever built this for India before. GooseDock is the country's first marketplace where clients post security requirements anonymously and PSARA-verified agencies bid blind — eliminating biased shortlisting, leaked prices, and relationship-driven awards. We're pioneering a fair, transparent, and accountable way to procure private security at scale.
    </p>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     MISSION & VISION
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="section-head">
      <span class="s-label"><i class="fa-solid fa-rocket"></i> Mission & Vision</span>
      <h2>Two Goals That Drive Us</h2>
      <p>Clear objectives that guide every decision we make at GooseDock.</p>
    </div>

    <div class="mission-grid">
      <div class="mission-card">
        <h3><i class="fa-solid fa-rocket"></i> Our Mission</h3>
        <p>
          To create India's most trusted marketplace for security services procurement where every tender is evaluated on merit, not relationships, and every agency wins based on quality and price alone.
        </p>
        <p style="margin-top:16px">
          We do this by anonymising both sides of every transaction, enforcing a structured bidding process, and only revealing identities after a fair deal is reached never before.
        </p>
      </div>

      <div class="mission-card">
        <h3><i class="fa-solid fa-eye"></i> Our Vision</h3>
        <p>
          A future where any organisation in India from a corporate park to a hospital to a manufacturing unit can find a reliable, verified, and competitively priced security partner without a single phone call or kickback.
        </p>
        <p style="margin-top:16px">
          Where security agencies compete on capability rather than contacts, and where transparency is not optional it is built into the system.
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
      <span class="s-label"><i class="fa-solid fa-triangle-exclamation"></i> The Problem</span>
      <h2>What We Set Out to Fix</h2>
      <p>India's private security industry is worth ₹65,000 Cr — yet procurement is still done over WhatsApp, referrals, and handshakes.</p>
    </div>

    <div class="problem-grid">
      <div class="problem-card">
        <div class="num">01</div>
        <h4>Bid Price Leakage</h4>
        <p>
          In traditional tenders, agencies often discover competitors' quotes through informal channels. This kills fair pricing and inflates contracts for the client.
        </p>
      </div>

      <div class="problem-card">
        <div class="num">02</div>
        <h4>Relationship Bias</h4>
        <p>
          Procurement officers favour familiar agencies regardless of quality. New, capable agencies can never break through — not because they're not good, but because they're unknown.
        </p>
      </div>

      <div class="problem-card">
        <div class="num">03</div>
        <h4>A Secure &amp; Standardised Process</h4>
        <p>
          GooseDock is the only platform where both client and agency information remains secure throughout the tender process. With built-in safeguards and a structured framework, it ensures complete privacy, fair participation, and reliable data protection for both parties.
        </p>
      </div>

      <div class="problem-card">
        <div class="num">04</div>
        <h4>Identity Pressure</h4>
        <p>
          When agencies know who the client is, they tailor bids socially — calling decision-makers, sending gifts. Clients are then obligated by social pressure, not value.
        </p>
      </div>

      <div class="problem-card">
        <div class="num">05</div>
        <h4>No Verification Layer</h4>
        <p>
          Clients have no way to verify if a security agency is licensed, financially stable, or has genuine operational capacity — until it's too late.
        </p>
      </div>

      <div class="problem-card">
        <div class="num">06</div>
        <h4>Post-Award Disputes</h4>
        <p>
          Without a structured deal record, post-award disputes over scope, pricing, and SLAs are common. There's no platform trail to resolve them.
        </p>
      </div>
    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     BLIND TENDER SYSTEM — our USP
═══════════════════════════════════════════════════════════ -->
<section class="section bts-section">
  <div class="container">
    <div class="section-head">
      <span class="s-label bts-eyebrow"><i class="fa-solid fa-shield-halved"></i> Our USP</span>
      <h2>The <em>Blind Tender</em> System</h2>
      <p>A fair, transparent, and unbiased selection process that puts merit before middlemen.</p>
    </div>

    <!-- Hero card -->
    <div class="bts-hero">
      <div class="bts-hero-glyph" aria-hidden="true">
        <svg viewBox="0 0 64 64" fill="none">
          <defs>
            <radialGradient id="btsGlyph" cx="50%" cy="40%" r="60%">
              <stop offset="0%" stop-color="#3a8e72"/>
              <stop offset="100%" stop-color="#1d4a3a"/>
            </radialGradient>
          </defs>
          <circle cx="32" cy="32" r="30" fill="url(#btsGlyph)"/>
          <path d="M32 16c-8 0-15 5-15 14 0 5 3 9 7 12-1 2-3 3-5 4 5 0 8-1 11-3 1 0 1 0 2 0 8 0 15-5 15-14s-7-13-15-13z" fill="rgba(255,255,255,.96)"/>
          <path d="M28 30a4 4 0 1 1 8 0 4 4 0 0 1-8 0z" fill="#c0654a"/>
          <circle cx="32" cy="30" r="1.6" fill="#fff"/>
        </svg>
      </div>
      <div class="bts-hero-body">
        <span class="bts-hero-tag">Why agencies trust GooseDock</span>
        <h3>Identities stay hidden. Capability wins deals.</h3>
        <p>To ensure a fair, transparent, and unbiased selection process, GooseDock follows a <strong>Blind Tender System</strong> during tender participation. The identity of both clients and agencies is securely hidden throughout the bidding process. Security agencies present their <strong>profile strength, experience, and service details</strong>, while sensitive information such as company name and contact details remains confidential.</p>
      </div>
    </div>

    <!-- 4-step flow -->
    <div class="bts-flow">
      <div class="bts-step" data-step="01">
        <div class="bts-step-icon"><i class="fa-solid fa-mask"></i></div>
        <h4>Identities Are Masked</h4>
        <p>Client and agency names, logos, and contacts are hidden from the moment a tender goes live. No one can see who they're bidding against or for.</p>
      </div>
      <div class="bts-step" data-step="02">
        <div class="bts-step-icon"><i class="fa-solid fa-fingerprint"></i></div>
        <h4>Unique Anonymous IDs</h4>
        <p>Every client and agency is assigned a <strong>unique ID</strong> for structured tracking, secure communication, and smooth tender processing — even before identities are revealed.</p>
      </div>
      <div class="bts-step" data-step="03">
        <div class="bts-step-icon"><i class="fa-solid fa-medal"></i></div>
        <h4>Selection on Merit Only</h4>
        <p>Clients select purely based on <strong>merit, quality, and capability</strong>, never brand name or prior bias. A level playing field for every participating agency.</p>
      </div>
      <div class="bts-step" data-step="04">
        <div class="bts-step-icon"><i class="fa-solid fa-handshake"></i></div>
        <h4>Reveal &amp; Onboard</h4>
        <p>Once the client confirms the most suitable agency, complete details of both parties are revealed — enabling direct communication, contract signing, and onboarding.</p>
      </div>
    </div>

    <!-- Outcome strip -->
    <div class="bts-outcomes">
      <div class="bts-outcome">
        <i class="fa-solid fa-balance-scale"></i>
        <div>
          <strong>Fair Competition</strong>
          <span>No agency is favoured by name, network, or budget for ads.</span>
        </div>
      </div>
      <div class="bts-outcome">
        <i class="fa-solid fa-lock"></i>
        <div>
          <strong>Data Privacy</strong>
          <span>Identities are encrypted and revealed only after mutual selection.</span>
        </div>
      </div>
      <div class="bts-outcome">
        <i class="fa-solid fa-handshake-angle"></i>
        <div>
          <strong>Built-In Trust</strong>
          <span>A neutral platform protecting both buyers and sellers, equally.</span>
        </div>
      </div>
    </div>

  </div>
</section>

<style>
/* ── Blind Tender System ─────────────────────────────────── */
.bts-section{padding:72px 0;background:linear-gradient(180deg,#fffbf2 0%,#FAF9F5 100%);position:relative;overflow:hidden}
.bts-section::before{
  content:'';position:absolute;inset:0;
  background:
    radial-gradient(circle at 12% 20%, rgba(192,101,74,.08), transparent 38%),
    radial-gradient(circle at 88% 80%, rgba(44,106,84,.08), transparent 42%);
  pointer-events:none;
}
.bts-section .container{position:relative;z-index:1}
.bts-eyebrow i{color:#c0654a !important}

/* ── Hero card ── */
.bts-hero{
  display:grid;grid-template-columns:160px 1fr;gap:32px;align-items:center;
  background:linear-gradient(135deg,#FFFEFA 0%,#fffbf2 100%);
  border:1px solid rgba(44,106,84,.18);
  border-left:4px solid #c0654a;
  padding:36px 38px;margin:0 auto 44px;max-width:980px;
  box-shadow:0 12px 32px rgba(44,106,84,.08),0 2px 6px rgba(0,0,0,.04);
  position:relative;overflow:hidden;
}
.bts-hero::after{
  content:'';position:absolute;top:0;right:0;
  width:120px;height:120px;
  background:radial-gradient(circle at top right,rgba(192,101,74,.12),transparent 70%);
  pointer-events:none;
}
.bts-hero-glyph{
  width:140px;height:140px;flex-shrink:0;
  background:radial-gradient(circle at 30% 25%,rgba(255,255,255,.6),transparent 60%),#FFFEFA;
  border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  border:2px solid rgba(44,106,84,.15);
  box-shadow:
    0 12px 28px rgba(44,106,84,.18),
    inset 0 2px 4px rgba(255,255,255,.7),
    inset 0 -2px 4px rgba(0,0,0,.06);
  position:relative;z-index:1;
}
.bts-hero-glyph svg{width:96px;height:96px;filter:drop-shadow(0 4px 8px rgba(44,106,84,.25))}
.bts-hero-tag{
  display:inline-flex;align-items:center;gap:6px;
  padding:4px 11px;
  background:rgba(192,101,74,.1);
  border:1px solid rgba(192,101,74,.32);
  color:#c0654a;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
  letter-spacing:1.6px;text-transform:uppercase;
  margin-bottom:10px;
}
.bts-hero-body h3{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:1.55rem;font-weight:900;
  color:#1a1414;margin:0 0 12px;letter-spacing:-.6px;line-height:1.2;
}
.bts-hero-body p{
  font-family:'Inter',sans-serif;font-size:.96rem;line-height:1.65;
  color:#3d2e26;margin:0;
}
.bts-hero-body p strong{color:#2c6a54;font-weight:700}

/* ── 4-step flow ── */
.bts-flow{
  display:grid;grid-template-columns:repeat(4,1fr);gap:18px;
  max-width:1180px;margin:0 auto 36px;
}
.bts-step{
  position:relative;
  background:#FFFEFA;
  border:1px solid rgba(26,20,20,.08);
  border-top:3px solid #2c6a54;
  padding:26px 22px 22px;
  transition:transform .25s cubic-bezier(.4,0,.2,1),box-shadow .25s,border-color .2s;
  overflow:hidden;
}
.bts-step::before{
  content:attr(data-step);
  position:absolute;top:14px;right:18px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:2.4rem;font-weight:900;
  color:rgba(44,106,84,.08);
  line-height:1;letter-spacing:-.05em;
}
.bts-step:hover{
  transform:translateY(-4px);
  border-top-color:#c0654a;
  box-shadow:0 14px 32px rgba(192,101,74,.14),0 4px 8px rgba(0,0,0,.05);
}
.bts-step:hover::before{color:rgba(192,101,74,.18)}
.bts-step-icon{
  width:46px;height:46px;
  background:linear-gradient(135deg,#2c6a54 0%,#1d4a3a 100%);
  color:#FFFEFA;
  display:flex;align-items:center;justify-content:center;
  margin-bottom:14px;
  box-shadow:0 6px 14px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.18);
  position:relative;z-index:1;
  transform:perspective(220px) rotateX(8deg) rotateY(-6deg);
  transition:transform .3s;
}
.bts-step:hover .bts-step-icon{
  transform:perspective(220px) rotateX(0) rotateY(0) scale(1.06);
  background:linear-gradient(135deg,#c0654a 0%,#a04a30 100%);
  box-shadow:0 8px 18px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.22);
}
.bts-step-icon i{font-size:1.05rem}
.bts-step h4{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;
  color:#1a1414;margin:0 0 8px;letter-spacing:-.2px;line-height:1.25;
  position:relative;z-index:1;
}
.bts-step p{
  font-family:'Inter',sans-serif;font-size:.86rem;line-height:1.55;
  color:rgba(26,20,20,.7);margin:0;
  position:relative;z-index:1;
}
.bts-step p strong{color:#c0654a;font-weight:700}

/* ── Outcomes strip ── */
.bts-outcomes{
  display:grid;grid-template-columns:repeat(3,1fr);gap:18px;
  max-width:1180px;margin:0 auto;
  padding:24px 28px;
  background:linear-gradient(180deg,rgba(44,106,84,.06) 0%,rgba(44,106,84,.02) 100%);
  border:1px solid rgba(44,106,84,.18);
  border-left:3px solid #2c6a54;
}
.bts-outcome{display:flex;align-items:flex-start;gap:14px}
.bts-outcome i{
  width:34px;height:34px;flex-shrink:0;
  background:#FFFEFA;
  color:#c0654a;
  display:flex;align-items:center;justify-content:center;
  border-radius:50%;
  border:1.5px solid rgba(192,101,74,.28);
  font-size:.95rem;
  box-shadow:0 2px 6px rgba(192,101,74,.12);
}
.bts-outcome strong{
  display:block;font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.86rem;font-weight:800;color:#1a1414;letter-spacing:-.1px;line-height:1.2;
  margin-bottom:3px;
}
.bts-outcome span{
  font-family:'Inter',sans-serif;font-size:.78rem;color:rgba(26,20,20,.65);
  line-height:1.45;
}

/* Mobile */
@media(max-width:900px){
  .bts-hero{grid-template-columns:1fr;gap:20px;padding:28px 24px;text-align:center}
  .bts-hero-glyph{margin:0 auto;width:120px;height:120px}
  .bts-hero-glyph svg{width:80px;height:80px}
  .bts-hero-body h3{font-size:1.3rem}
  .bts-hero-body p{font-size:.88rem}
  .bts-flow{grid-template-columns:repeat(2,1fr);gap:14px}
  .bts-outcomes{grid-template-columns:1fr;gap:18px;padding:20px 22px}
}
@media(max-width:520px){
  .bts-section{padding:52px 0}
  .bts-flow{grid-template-columns:1fr}
  .bts-hero{padding:24px 18px}
  .bts-step{padding:22px 18px}
}
</style>

<!-- ════════════════════════════════════════════════════════
     CORE VALUES
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="section-head">
      <span class="s-label"><i class="fa-solid fa-heart"></i> Our Values</span>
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
        <div class="value-icon"><i class="fa-solid fa-mask"></i></div>
        <h4>Absolute Anonymity</h4>
        <p>We enforce anonymity at the infrastructure level, not just by policy. Identity cannot leak — it's architecturally prevented.</p>
      </div>

      <div class="value-card">
        <div class="value-icon"><i class="fa-solid fa-shield-halved"></i></div>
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
        <div class="value-icon"><i class="fa-solid fa-handshake"></i></div>
        <h4>Industry Respect</h4>
        <p>Security is a serious profession. We treat both clients and agencies as professionals deserving of a world-class platform.</p>
      </div>
    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     BOTTOM CTA
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="about-cta">
      <h2>Ready to Experience <em>Our Dock?</em></h2>
      <p>Join hundreds of security clients and agencies already using GooseDock to make better deals — without the politics.</p>

      <div class="cta-btns">
        <a href="<?= APP_URL ?>/register.php?tab=client" class="btn btn-primary">
          <i class="fa-solid fa-plus"></i> I Need Security Services
        </a>
        <a href="<?= APP_URL ?>/register.php?tab=agency" class="btn btn-secondary">
          <i class="fa-solid fa-briefcase"></i> I Provide Security Services
        </a>
      </div>
    </div>
  </div>
</section>

</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
