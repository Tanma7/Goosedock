<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';

$pageTitle = 'Terms, Privacy & Policies — GooseDock';
$pageDesc  = 'GooseDock Terms of Service, Privacy Policy, Refund Policy and E-Sign Agreement.';
$activeNav = '';
require_once __DIR__ . '/includes/header.php';
?>

<style>
.pol-shell{max-width:920px;margin:0 auto;padding:48px 28px 80px}
.pol-hero{text-align:center;margin-bottom:36px;padding:0 16px}
.pol-eyebrow{display:inline-flex;align-items:center;gap:8px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;letter-spacing:2.4px;text-transform:uppercase;color:#c0654a;margin-bottom:14px}
.pol-eyebrow::before{content:'';width:24px;height:2px;background:#c0654a}
.pol-hero h1{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(2rem,4vw,2.8rem);font-weight:900;color:#1a1414;margin:0 0 12px;letter-spacing:-1px;line-height:1.1}
.pol-hero h1 em{font-style:italic;color:#c0654a}
.pol-hero p{font-size:.95rem;color:rgba(26,20,20,.65);max-width:600px;margin:0 auto;line-height:1.65}
.pol-meta{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-top:18px}
.pol-meta span{display:inline-flex;align-items:center;gap:5px;padding:4px 11px;background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.25);color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase}

.pol-toc{background:#FFFEFA;border:1px solid rgba(26,20,20,.08);border-left:3px solid #c0654a;padding:18px 22px;margin-bottom:36px}
.pol-toc h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#c0654a;margin:0 0 12px}
.pol-toc ol{margin:0;padding-left:18px;columns:2;column-gap:24px;font-size:.85rem;line-height:1.9}
.pol-toc ol li{break-inside:avoid;margin-bottom:2px}
.pol-toc a{color:#1a1414;text-decoration:none;font-weight:600;transition:color .18s}
.pol-toc a:hover{color:#c0654a}
@media(max-width:640px){.pol-toc ol{columns:1}}

.pol-section{background:#FFFEFA;border:1px solid rgba(26,20,20,.08);padding:28px 32px;margin-bottom:18px;scroll-margin-top:24px}
.pol-section h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.4rem;font-weight:900;color:#2c6a54;margin:0 0 6px;letter-spacing:-.4px;line-height:1.2}
.pol-section h2 .pol-num{display:inline-block;color:#c0654a;font-weight:900;margin-right:4px}
.pol-section h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:800;color:#1a1414;margin:18px 0 8px;letter-spacing:-.2px}
.pol-section p,.pol-section li{font-family:'Inter',sans-serif;font-size:.92rem;color:#3d2e26;line-height:1.7}
.pol-section p{margin:0 0 12px}
.pol-section ul,.pol-section ol{margin:0 0 14px;padding-left:22px}
.pol-section li{margin-bottom:5px}
.pol-section li strong{color:#1a1414;font-weight:700}
.pol-section em{font-style:italic;color:#c0654a;font-weight:600}
.pol-section .pol-quote{margin:14px 0;padding:14px 18px;background:rgba(192,101,74,.06);border-left:3px solid #c0654a;font-style:italic;color:#3d2e26}
.pol-section .pol-meta-line{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:#c0654a;margin-bottom:14px}

.pol-back{display:inline-flex;align-items:center;gap:6px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:rgba(26,20,20,.6);text-decoration:none;margin-top:30px;transition:color .2s}
.pol-back:hover{color:#c0654a}
.pol-back svg{width:13px;height:13px}

@media(max-width:640px){
  .pol-section{padding:22px 18px}
  .pol-section h2{font-size:1.2rem}
}
</style>

<main class="pol-shell">
  <header class="pol-hero">
    <div class="pol-eyebrow">Legal · Compliance · Trust</div>
    <h1>GooseDock <em>Policies</em></h1>
    <p>Our Terms of Service, Privacy Policy, Refund Policy, and E-Sign Agreement — governing your use of the GooseDock platform.</p>
    <div class="pol-meta">
      <span>Version 1.0</span>
      <span>Effective: 1 January 2026</span>
      <span>Last updated: <?= date('d M Y') ?></span>
    </div>
  </header>

  <!-- Table of contents -->
  <nav class="pol-toc" aria-label="Table of contents">
    <h3>On this page</h3>
    <ol>
      <li><a href="#sec-1">Acceptance of Terms</a></li>
      <li><a href="#sec-2">Eligibility</a></li>
      <li><a href="#sec-3">Account Registration</a></li>
      <li><a href="#sec-4">Platform Services</a></li>
      <li><a href="#sec-5">Anonymous Bidding</a></li>
      <li><a href="#sec-6">Commission &amp; Fees</a></li>
      <li><a href="#sec-7">Payment Terms</a></li>
      <li><a href="#sec-8">Vendor Listings</a></li>
      <li><a href="#sec-9">Refund Policy</a></li>
      <li><a href="#sec-10">User Conduct</a></li>
      <li><a href="#sec-11">Privacy &amp; Data Protection</a></li>
      <li><a href="#sec-12">Confidentiality</a></li>
      <li><a href="#sec-13">Intellectual Property</a></li>
      <li><a href="#sec-14">Disclaimers</a></li>
      <li><a href="#sec-15">Limitation of Liability</a></li>
      <li><a href="#sec-16">E-Sign &amp; Digital Agreement Validity</a></li>
      <li><a href="#sec-17">Governing Law &amp; Jurisdiction</a></li>
      <li><a href="#sec-18">Contact &amp; Grievance Officer</a></li>
    </ol>
  </nav>

  <section class="pol-section" id="sec-1">
    <span class="pol-meta-line">Section 1</span>
    <h2><span class="pol-num">1.</span> Acceptance of Terms</h2>
    <p>By accessing or using the GooseDock platform (the "<strong>Platform</strong>") — including registering as a Client, Agency, or Vendor — you ("<strong>User</strong>") agree to be bound by these Terms of Service, our Privacy Policy, Refund Policy, and all incorporated guidelines. If you do not agree, you must not use the Platform.</p>
  </section>

  <section class="pol-section" id="sec-2">
    <span class="pol-meta-line">Section 2</span>
    <h2><span class="pol-num">2.</span> Eligibility</h2>
    <ul>
      <li>You must be at least <strong>18 years</strong> of age and capable of entering a legally binding contract under Indian law.</li>
      <li><strong>Agencies</strong> must hold a valid <strong>PSARA license</strong> issued by the appropriate state authority.</li>
      <li><strong>Vendors</strong> must be a registered business entity (proprietorship, partnership, LLP, or company).</li>
      <li><strong>Clients</strong> must be authorized to procure security services on behalf of their organization.</li>
    </ul>
  </section>

  <section class="pol-section" id="sec-3">
    <span class="pol-meta-line">Section 3</span>
    <h2><span class="pol-num">3.</span> Account Registration</h2>
    <p>You agree to provide accurate, current, and complete information during registration. GooseDock reserves the right to verify any information, suspend, or terminate accounts found to be falsified, fraudulent, or non-compliant with applicable law.</p>
  </section>

  <section class="pol-section" id="sec-4">
    <span class="pol-meta-line">Section 4</span>
    <h2><span class="pol-num">4.</span> Platform Services</h2>
    <p>GooseDock is a <strong>technology intermediary</strong> connecting Clients seeking security services with PSARA-verified Agencies and ancillary Vendors. GooseDock is <em>not</em> a security service provider, employer, or guarantor of any contract executed between Users.</p>
  </section>

  <section class="pol-section" id="sec-5">
    <span class="pol-meta-line">Section 5</span>
    <h2><span class="pol-num">5.</span> Anonymous Bidding</h2>
    <ul>
      <li>Identities of both Clients and Agencies remain <strong>fully anonymous</strong> until the deal is accepted, both commission payments are received, and identity reveal is triggered.</li>
      <li>All Users agree not to attempt to identify, contact, or solicit counterparties outside the Platform during the anonymous phase.</li>
      <li>Circumvention of anonymity may result in immediate ban and forfeiture of any pending payments.</li>
    </ul>
  </section>

  <section class="pol-section" id="sec-6">
    <span class="pol-meta-line">Section 6</span>
    <h2><span class="pol-num">6.</span> Commission &amp; Fees</h2>
    <ul>
      <li><strong>Agency Commission</strong> — 2% of contract value (Normal plan) or 1% (Premium plan).</li>
      <li><strong>Client</strong> — pays no commission and no posting fee. Unlimited free tender posts.</li>
      <li><strong>Vendor Listing</strong> — ₹3,400/year for a public profile listing.</li>
      <li><strong>Backout Fee</strong> — ₹500 if an Agency cancels after deal acceptance.</li>
    </ul>
  </section>

  <section class="pol-section" id="sec-7">
    <span class="pol-meta-line">Section 7</span>
    <h2><span class="pol-num">7.</span> Payment Terms</h2>
    <p>All commission and fee payments must be made via <strong>UPI to GooseDock@upi</strong>. Both parties must remit their commission share before identity reveal. Once verified by Admin, contact details are disclosed to both parties via email and the Platform.</p>
  </section>

  <section class="pol-section" id="sec-8">
    <span class="pol-meta-line">Section 8</span>
    <h2><span class="pol-num">8.</span> Vendor Listings</h2>
    <p>Vendors purchase listing rights for visibility on GooseDock's public Vendor Directory. Listings are subject to:</p>
    <ul>
      <li>Admin approval and compliance review</li>
      <li>Accurate description of products/services offered</li>
      <li>Adherence to all consumer-protection and advertising laws</li>
      <li>Annual renewal at the prevailing listing fee</li>
    </ul>
  </section>

  <section class="pol-section" id="sec-9">
    <span class="pol-meta-line">Section 9</span>
    <h2><span class="pol-num">9.</span> Refund Policy</h2>
    <ul>
      <li><strong>Tender posting fees</strong> are non-refundable once the tender is published.</li>
      <li><strong>Vendor listing fees</strong> are non-refundable after admin approval.</li>
      <li><strong>Commission payments</strong> are non-refundable after identity reveal.</li>
      <li>Refunds for accidental duplicate payments will be processed within <strong>7–10 business days</strong> on written request to <a href="mailto:info@goosedock.com">info@goosedock.com</a>.</li>
    </ul>
  </section>

  <section class="pol-section" id="sec-10">
    <span class="pol-meta-line">Section 10</span>
    <h2><span class="pol-num">10.</span> User Conduct</h2>
    <p>Users shall not:</p>
    <ul>
      <li>Post false, misleading, defamatory, or unlawful content</li>
      <li>Impersonate any individual or entity</li>
      <li>Solicit Users outside the Platform during anonymous phase</li>
      <li>Use automated tools (scrapers, bots) to access Platform data</li>
      <li>Engage in price-fixing, collusion, or anti-competitive behavior</li>
    </ul>
  </section>

  <section class="pol-section" id="sec-11">
    <span class="pol-meta-line">Section 11</span>
    <h2><span class="pol-num">11.</span> Privacy &amp; Data Protection</h2>
    <p>GooseDock collects, stores, and processes personal data per the <strong>Information Technology (Reasonable Security Practices) Rules, 2011</strong> and the <strong>Digital Personal Data Protection Act, 2023</strong>. We do not sell user data. Data is retained as required for legal, audit, and operational purposes.</p>
    <h3>11.1 What we collect</h3>
    <ul>
      <li>Account info (name, email, phone, role, business details)</li>
      <li>KYC documents (PSARA license, address proof, GST)</li>
      <li>Tender, bid, and transaction records</li>
      <li>Click-acceptance and IP logs (per Section 16)</li>
    </ul>
    <h3>11.2 Your rights</h3>
    <p>You may request access, correction, or deletion of your data by writing to our Grievance Officer (Section 18).</p>
  </section>

  <section class="pol-section" id="sec-12">
    <span class="pol-meta-line">Section 12</span>
    <h2><span class="pol-num">12.</span> Confidentiality</h2>
    <p>Tender details, bid amounts, agency identities, and client identities — until reveal — are <strong>strictly confidential</strong>. Disclosure to third parties without consent constitutes a material breach.</p>
  </section>

  <section class="pol-section" id="sec-13">
    <span class="pol-meta-line">Section 13</span>
    <h2><span class="pol-num">13.</span> Intellectual Property</h2>
    <p>All Platform content — design, code, logos, copy — is the exclusive property of <strong>GooseDock</strong>. Users grant GooseDock a non-exclusive license to display submitted content (vendor logos, listings, etc.) for the purpose of operating the Platform.</p>
  </section>

  <section class="pol-section" id="sec-14">
    <span class="pol-meta-line">Section 14</span>
    <h2><span class="pol-num">14.</span> Disclaimers</h2>
    <p>The Platform is provided "<strong>as-is</strong>" and "<strong>as-available</strong>". GooseDock disclaims all warranties — express or implied — including merchantability, fitness for a particular purpose, and non-infringement. GooseDock does not warrant that any Agency or Vendor will perform satisfactorily.</p>
  </section>

  <section class="pol-section" id="sec-15">
    <span class="pol-meta-line">Section 15</span>
    <h2><span class="pol-num">15.</span> Limitation of Liability</h2>
    <p>To the maximum extent permitted by law, GooseDock's aggregate liability for any claim shall not exceed the <strong>total fees paid</strong> by the User to GooseDock in the <strong>3 months</strong> preceding the claim. GooseDock shall not be liable for indirect, consequential, special, or punitive damages.</p>
  </section>

  <section class="pol-section" id="sec-16">
    <span class="pol-meta-line">Section 16 · CRITICAL</span>
    <h2><span class="pol-num">16.</span> E-Sign &amp; Digital Agreement Validity</h2>
    <h3>16.1 Electronic Acceptance</h3>
    <p>By:</p>
    <ul>
      <li>Clicking "<strong>I Agree</strong>"</li>
      <li>Registering on the Platform</li>
      <li>Making payment</li>
    </ul>
    <p>You agree that this constitutes a <strong>valid electronic contract</strong> under:</p>
    <ul>
      <li><strong>Information Technology Act, 2000</strong></li>
      <li><strong>Indian Contract Act, 1872</strong></li>
    </ul>

    <h3>16.2 Legal Enforceability</h3>
    <p>This agreement shall be:</p>
    <ul>
      <li><strong>Legally binding</strong></li>
      <li><strong>Equivalent to a physically signed contract</strong></li>
    </ul>

    <h3>16.3 Electronic Records</h3>
    <p>All records maintained by GooseDock — including registrations, payments, and click-acceptance logs — shall be considered <strong>valid legal evidence</strong> in a court of law.</p>

    <h3>16.4 No Physical Signature Required</h3>
    <p>Vendor / Client / Agency expressly agrees that:</p>
    <ul>
      <li>No physical signature is required</li>
      <li>Digital acceptance (typed name + click) is sufficient and enforceable</li>
    </ul>

    <div class="pol-quote">
      Each registered user is asked to provide a <strong>typed digital signature</strong> (their full legal name) at registration. The signature, IP address, browser fingerprint, and acceptance timestamp are stored permanently as evidence of valid e-acceptance.
    </div>
  </section>

  <section class="pol-section" id="sec-17">
    <span class="pol-meta-line">Section 17</span>
    <h2><span class="pol-num">17.</span> Governing Law &amp; Jurisdiction</h2>
    <p>These Terms are governed by and construed under the laws of <strong>India</strong>. Any dispute shall be subject to the <strong>exclusive jurisdiction of the courts at Mumbai, Maharashtra</strong>.</p>
  </section>

  <section class="pol-section" id="sec-18">
    <span class="pol-meta-line">Section 18</span>
    <h2><span class="pol-num">18.</span> Contact &amp; Grievance Officer</h2>
    <p>For any questions, complaints, or grievances:</p>
    <ul>
      <li><strong>Email:</strong> <a href="mailto:info@goosedock.com">info@goosedock.com</a></li>
      <li><strong>Phone / WhatsApp:</strong> <a href="tel:+919993099947">+91 99930 99947</a></li>
      <li><strong>Response time:</strong> within 7 business days</li>
    </ul>
    <p>As required under the Information Technology (Intermediary Guidelines and Digital Media Ethics Code) Rules, 2021, our designated Grievance Officer is reachable at the above contacts.</p>
  </section>

  <a href="javascript:history.back()" class="pol-back">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Back
  </a>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
