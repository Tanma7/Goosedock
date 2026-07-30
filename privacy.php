<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';

$pageTitle = 'Privacy Policy — GooseDock';
$pageDesc  = 'How GooseDock collects, stores, and protects your personal data — IT Rules 2011 + DPDP Act 2023 compliant.';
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

.pol-section{background:#FFFEFA;border:1px solid rgba(26,20,20,.08);padding:28px 32px;margin-bottom:18px}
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

.pol-related{display:flex;flex-wrap:wrap;gap:10px;margin-top:30px;padding:18px 22px;background:#FFFEFA;border:1px solid rgba(26,20,20,.08);border-left:3px solid #2c6a54}
.pol-related strong{font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#2c6a54;width:100%}
.pol-related a{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#fff;border:1px solid rgba(44,106,84,.25);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;text-decoration:none;transition:all .2s}
.pol-related a:hover{background:#2c6a54;color:#fff;border-color:#2c6a54}
.pol-related a svg{width:11px;height:11px}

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
    <h1>Privacy <em>Policy</em></h1>
    <p>How GooseDock collects, stores, processes, and protects your personal data — fully compliant with the Information Technology Rules 2011 and the Digital Personal Data Protection Act 2023.</p>
    <div class="pol-meta">
      <span>Version 1.0</span>
      <span>Effective: 1 January 2026</span>
      <span>Last updated: <?= date('d M Y') ?></span>
    </div>
  </header>

  <section class="pol-section">
    <span class="pol-meta-line">Introduction</span>
    <h2><span class="pol-num">1.</span> Your Privacy Matters</h2>
    <p><strong>GooseDock Technologies Pvt. Ltd.</strong> ("GooseDock", "we", "us") respects your right to privacy. This Privacy Policy explains what personal data we collect when you use the GooseDock platform, why we collect it, how we use it, and what control you have over it.</p>
    <p>By using the platform you consent to the practices described here. If you do not agree, please do not use the platform.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Data we collect</span>
    <h2><span class="pol-num">2.</span> What We Collect</h2>
    <h3>2.1 Account information</h3>
    <ul>
      <li>Full name, email address, phone number</li>
      <li>Role (Client / Agency / Vendor)</li>
      <li>Business name, business address, city, state, pincode</li>
      <li>Password (always stored as a one-way bcrypt hash — never plaintext)</li>
    </ul>
    <h3>2.2 KYC &amp; verification documents</h3>
    <ul>
      <li><strong>Agencies:</strong> PSARA license number, expiry date, scanned license document, GST number</li>
      <li><strong>Clients:</strong> Aadhaar / PAN / electricity bill (address proof)</li>
      <li><strong>Vendors:</strong> GST, business registration, optional logo</li>
    </ul>
    <h3>2.3 Transactional data</h3>
    <ul>
      <li>Tenders posted, bids submitted, deals closed</li>
      <li>Commission and payment records</li>
      <li>Platform interaction logs (clicks, page views, status changes)</li>
    </ul>
    <h3>2.4 E-Sign &amp; consent records</h3>
    <ul>
      <li>Click-acceptance timestamp, IP address, user-agent string</li>
      <li>Typed digital signature (full legal name)</li>
      <li>Policy version accepted</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Why we collect it</span>
    <h2><span class="pol-num">3.</span> How We Use Your Data</h2>
    <ul>
      <li><strong>Operate the platform</strong> — match clients with verified agencies, process bids, manage deals</li>
      <li><strong>Verify identity &amp; compliance</strong> — confirm PSARA licenses, GST numbers, address proofs</li>
      <li><strong>Process payments</strong> — track commission &amp; listing fees, generate receipts</li>
      <li><strong>Email you</strong> — verification, deal updates, notifications, password resets</li>
      <li><strong>Comply with law</strong> — respond to lawful requests from courts, regulators, and law enforcement</li>
      <li><strong>Prevent fraud</strong> — detect suspicious activity, ban abusers, protect other users</li>
    </ul>
    <p>We <strong>do not sell</strong> your personal data to anyone. Ever.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Anonymous Bidding</span>
    <h2><span class="pol-num">4.</span> Identity Concealment</h2>
    <p>The core promise of GooseDock is that <strong>both Client and Agency identities remain hidden until both parties pay their commission</strong> and the deal is finalized. During the anonymous phase:</p>
    <ul>
      <li>Agencies see tender details but never the client's real name, company, or contact info</li>
      <li>Clients see bids tagged as <code>Agency #ABCD</code> (a hash) and never the agency's real name</li>
      <li>Email-based communication is brokered through GooseDock's relay</li>
    </ul>
    <p>Reveal occurs only after admin verifies both commission payments. From that point, full contact details are exchanged via email and the platform.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Sharing &amp; Disclosure</span>
    <h2><span class="pol-num">5.</span> Who We Share With</h2>
    <ul>
      <li><strong>Counterparties</strong> — your verified contact details are shared with the other party only after both commission payments are confirmed</li>
      <li><strong>Service providers</strong> — Hostinger (hosting), payment gateways (UPI), email service (Hostinger SMTP)</li>
      <li><strong>Legal authorities</strong> — when compelled by valid legal process</li>
      <li><strong>Successor entities</strong> — in the event of a merger, acquisition, or sale of GooseDock</li>
    </ul>
    <p>We never sell, rent, or trade personal data with marketing networks, data brokers, or unrelated third parties.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Data Security</span>
    <h2><span class="pol-num">6.</span> How We Protect Your Data</h2>
    <ul>
      <li><strong>Transport security</strong> — all data in transit is encrypted via TLS 1.2+</li>
      <li><strong>Password storage</strong> — bcrypt hashing with cost factor 12 (industry standard)</li>
      <li><strong>Database access</strong> — restricted to authorized administrators with audit logging</li>
      <li><strong>Document storage</strong> — uploaded KYC documents are stored on access-controlled directories</li>
      <li><strong>Session security</strong> — HttpOnly + Secure + SameSite=Strict cookies</li>
      <li><strong>CSRF protection</strong> — all state-changing actions require a CSRF token</li>
      <li><strong>Brute-force lockout</strong> — 5 failed login attempts triggers a 15-minute lockout</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Your Rights</span>
    <h2><span class="pol-num">7.</span> Your Data Rights</h2>
    <p>Under the Digital Personal Data Protection Act 2023, you have the right to:</p>
    <ul>
      <li><strong>Access</strong> — request a copy of all personal data we hold about you</li>
      <li><strong>Correction</strong> — fix inaccurate or outdated information</li>
      <li><strong>Erasure</strong> — request deletion (subject to legal retention requirements)</li>
      <li><strong>Withdraw consent</strong> — for non-essential processing</li>
      <li><strong>Grievance redressal</strong> — escalate to our Grievance Officer (contact below)</li>
    </ul>
    <p>To exercise any of these rights, email us at <a href="mailto:info@goosedock.com">info@goosedock.com</a>. We will respond within 7 business days.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Retention</span>
    <h2><span class="pol-num">8.</span> Data Retention</h2>
    <ul>
      <li><strong>Active accounts</strong> — data retained for as long as your account exists</li>
      <li><strong>Closed accounts</strong> — basic identity + transaction records retained for 7 years (Income Tax Act + Companies Act compliance)</li>
      <li><strong>Click-acceptance logs</strong> — retained permanently (legal evidence per IT Act 2000)</li>
      <li><strong>Marketing data</strong> — deleted within 30 days of account deletion</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Cookies</span>
    <h2><span class="pol-num">9.</span> Cookies &amp; Local Storage</h2>
    <p>We use minimal cookies — essential ones only:</p>
    <ul>
      <li><code>sb_session</code> — session cookie, HttpOnly, expires after 8 hours of inactivity</li>
      <li><code>_csrf_token</code> — CSRF protection</li>
    </ul>
    <p>We do <strong>not</strong> use third-party tracking cookies, advertising cookies, or cross-site trackers.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Children</span>
    <h2><span class="pol-num">10.</span> Children's Privacy</h2>
    <p>GooseDock is intended for use by adults aged 18+ engaged in business operations. We do not knowingly collect data from anyone under 18. If we discover such data has been submitted, we will delete it promptly.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Updates</span>
    <h2><span class="pol-num">11.</span> Changes to This Policy</h2>
    <p>We may update this Privacy Policy as the platform evolves or as the law changes. Material changes will be communicated via email and a notice on the platform. Continued use after the effective date of an update constitutes acceptance of the revised policy.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Contact</span>
    <h2><span class="pol-num">12.</span> Grievance Officer</h2>
    <p>As required under the Information Technology (Intermediary Guidelines and Digital Media Ethics Code) Rules, 2021, our designated Grievance Officer is:</p>
    <ul>
      <li><strong>Email:</strong> <a href="mailto:info@goosedock.com">info@goosedock.com</a></li>
      <li><strong>Phone / WhatsApp:</strong> <a href="tel:+919202122430">+91 92021 22430</a></li>
      <li><strong>Response time:</strong> within 7 business days</li>
    </ul>
  </section>

  <!-- Cross-links to other policies -->
  <div class="pol-related">
    <strong>Related policies</strong>
    <a href="<?= APP_URL ?>/terms.php">Terms of Service <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></a>
    <a href="<?= APP_URL ?>/refund.php">Refund Policy <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></a>
    <a href="<?= APP_URL ?>/policies.php">Full Policies <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></a>
  </div>

  <a href="javascript:history.back()" class="pol-back">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Back
  </a>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
