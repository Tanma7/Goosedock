<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';

$pageTitle = 'Refund Policy — GooseDock';
$pageDesc  = 'Refund and cancellation terms for GooseDock platform fees, commissions, and vendor listings.';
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

.pol-table{width:100%;border-collapse:collapse;margin:14px 0 18px;font-family:'Inter',sans-serif;font-size:.86rem}
.pol-table th{text-align:left;padding:10px 14px;background:#2c6a54;color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;border:1px solid #2c6a54}
.pol-table td{padding:10px 14px;border:1px solid rgba(26,20,20,.1);vertical-align:top;background:#fff}
.pol-table tr:nth-child(2n) td{background:#fffaf3}
.pol-table td:first-child{font-weight:700;color:#1a1414;width:40%}
.pol-table .yes{color:#057655;font-weight:700}
.pol-table .no{color:#c0654a;font-weight:700}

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
  .pol-table th,.pol-table td{padding:8px 10px;font-size:.78rem}
  .pol-table td:first-child{width:auto}
}
</style>

<main class="pol-shell">
  <header class="pol-hero">
    <div class="pol-eyebrow">Refunds · Cancellations · Disputes</div>
    <h1>Refund <em>Policy</em></h1>
    <p>Clear, transparent refund terms for every fee you pay on GooseDock — commissions, listings, and overage charges.</p>
    <div class="pol-meta">
      <span>Version 1.0</span>
      <span>Effective: 1 January 2026</span>
      <span>Last updated: <?= date('d M Y') ?></span>
    </div>
  </header>

  <section class="pol-section">
    <span class="pol-meta-line">At a glance</span>
    <h2><span class="pol-num">1.</span> Quick Reference Table</h2>
    <table class="pol-table">
      <thead>
        <tr>
          <th>Fee Type</th>
          <th>Refundable?</th>
          <th>Window / Conditions</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>Tender posting</td>
          <td class="yes">Free</td>
          <td>No fee — clients post unlimited tenders at no cost</td>
        </tr>
        <tr>
          <td>Vendor listing fee (₹3,400/yr)</td>
          <td class="no">No</td>
          <td>Non-refundable after admin approval</td>
        </tr>
        <tr>
          <td>Agency commission (1–2%)</td>
          <td class="no">No</td>
          <td>Non-refundable after identity reveal</td>
        </tr>
        <tr>
          <td>Bid credit packs (₹500/2 bids)</td>
          <td class="no">No</td>
          <td>Non-refundable, valid 12 months</td>
        </tr>
        <tr>
          <td>Premium plan subscription</td>
          <td class="yes">Partial</td>
          <td>Pro-rated within 7 days of activation</td>
        </tr>
        <tr>
          <td>Backout fee (₹500)</td>
          <td class="no">No</td>
          <td>Penalty — non-refundable</td>
        </tr>
        <tr>
          <td>Accidental duplicate payment</td>
          <td class="yes">Yes</td>
          <td>Within 30 days of transaction</td>
        </tr>
        <tr>
          <td>Failed identity reveal (admin error)</td>
          <td class="yes">Yes</td>
          <td>Full refund within 7–10 business days</td>
        </tr>
      </tbody>
    </table>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 2</span>
    <h2><span class="pol-num">2.</span> Tender Posting Fees</h2>
    <p>Posting tenders on GooseDock is <strong>completely free for clients</strong>. There is no posting fee, no monthly cap, and no overage charge — clients can publish unlimited security tenders at zero cost.</p>
    <ul>
      <li>No fee charged at any stage of tender posting</li>
      <li>No subscription, no minimum spend, no hidden charges</li>
      <li>The only client-side fee is the optional ₹<?= number_format(CLIENT_REVISION_FEE) ?> revision fee — applies only if the client cancels <em>after</em> accepting a bid</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 3</span>
    <h2><span class="pol-num">3.</span> Vendor Listing Fee</h2>
    <p>The annual vendor listing fee of <strong>₹3,400</strong> grants a vendor a profile on the public Vendor Directory for 12 months from the date of admin approval.</p>
    <ul>
      <li><strong>Non-refundable</strong> once the listing goes live</li>
      <li>If admin rejects the listing during review, full refund within 7–10 business days</li>
      <li>If GooseDock removes a listing for policy violation, no refund</li>
      <li>If the platform discontinues vendor directory service entirely, pro-rated refund of unused months</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 4</span>
    <h2><span class="pol-num">4.</span> Agency Commission</h2>
    <p>Commission is collected from both Client and Agency before identity reveal — typically 1% (Premium) or 2% (Normal) of contract value.</p>
    <ul>
      <li><strong>Non-refundable</strong> after identity reveal is triggered</li>
      <li>Before reveal: if the Agency backs out, the ₹500 backout fee is forfeited and the Agency commission is refunded</li>
      <li>Before reveal: if the Client backs out, the Client's commission is forfeited as a revision fee</li>
      <li>If the deal is voided due to admin/platform error, both commissions are refunded fully</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 5</span>
    <h2><span class="pol-num">5.</span> Premium Subscription</h2>
    <p>The annual Agency Premium plan (₹11,500) unlocks unlimited bids, 1% commission, and high-ticket tender access (₹10L+).</p>
    <ul>
      <li><strong>7-day cooling-off:</strong> if you cancel within 7 days of activation and have not used premium-only features, full refund</li>
      <li>After 7 days: pro-rated refund based on unused months, less a ₹500 administration fee</li>
      <li>No refund after 6 months of activation</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 6</span>
    <h2><span class="pol-num">6.</span> Bid Credit Packs</h2>
    <p>₹500 per pack of 2 additional bids for Normal plan agencies. Credits are valid for 12 months from purchase.</p>
    <ul>
      <li><strong>Non-refundable</strong> once purchased</li>
      <li>Unused credits expire after 12 months</li>
      <li>Credits are non-transferable between accounts</li>
    </ul>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 7</span>
    <h2><span class="pol-num">7.</span> Backout &amp; Revision Fees</h2>
    <p>These are <strong>penalty fees</strong> designed to discourage bad-faith behavior — they are <strong>not refundable</strong>:</p>
    <ul>
      <li><strong>Agency Backout (₹500)</strong> — charged when an Agency cancels after a Client has accepted their bid</li>
      <li><strong>Client Revision (₹500)</strong> — charged when a Client cancels post-acceptance after meeting the Agency</li>
    </ul>
    <p>These fees are added to the Agency / Client's account and must be cleared before bidding or posting again.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 8</span>
    <h2><span class="pol-num">8.</span> Accidental Duplicate Payments</h2>
    <p>If you accidentally pay the same fee twice (e.g., UPI delay caused you to retry), email us at <a href="mailto:info@goosedock.com">info@goosedock.com</a> with:</p>
    <ul>
      <li>Both transaction reference IDs (UPI / bank)</li>
      <li>Date, time, and amount of each payment</li>
      <li>Your registered email and contact phone</li>
    </ul>
    <p>Verified duplicates will be refunded to the original UPI / account within <strong>7–10 business days</strong>.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 9</span>
    <h2><span class="pol-num">9.</span> How to Request a Refund</h2>
    <ol>
      <li>Email <a href="mailto:info@goosedock.com">info@goosedock.com</a> with subject line: <em>Refund Request — [Your Public ID]</em></li>
      <li>Include: registered email, fee type, transaction ID, amount, date, and reason</li>
      <li>Attach the UPI transaction screenshot (if available)</li>
      <li>Our team reviews within 3 business days and emails you the decision</li>
      <li>Approved refunds are processed within <strong>7–10 business days</strong> to the original payment source</li>
    </ol>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 10</span>
    <h2><span class="pol-num">10.</span> Disputes &amp; Chargebacks</h2>
    <p>If you have a dispute that cannot be resolved through our refund process, please escalate to our Grievance Officer. We strongly discourage filing chargebacks with your bank without first contacting us — chargebacks may result in:</p>
    <ul>
      <li>Account suspension during investigation</li>
      <li>Recovery of disputed amount via legal channels</li>
      <li>Permanent ban for fraudulent chargebacks</li>
    </ul>
    <div class="pol-quote">
      Most disputes are resolved within 48 hours when raised through our official channels. Please contact us first.
    </div>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 11</span>
    <h2><span class="pol-num">11.</span> Refund Method</h2>
    <p>All refunds are processed to the <strong>original payment source</strong>:</p>
    <ul>
      <li>UPI payments → refunded to the UPI ID used</li>
      <li>Bank transfers → refunded to the originating bank account</li>
      <li>Card payments (when available) → refunded to the card</li>
    </ul>
    <p>Refunds cannot be redirected to a different account, UPI, or wallet.</p>
  </section>

  <section class="pol-section">
    <span class="pol-meta-line">Section 12</span>
    <h2><span class="pol-num">12.</span> Contact &amp; Grievance Officer</h2>
    <p>For all refund requests and disputes:</p>
    <ul>
      <li><strong>Email:</strong> <a href="mailto:info@goosedock.com">info@goosedock.com</a></li>
      <li><strong>Phone / WhatsApp:</strong> <a href="tel:+919993099947">+91 99930 99947</a></li>
      <li><strong>Response time:</strong> within 7 business days</li>
    </ul>
    <p>As required under the Information Technology (Intermediary Guidelines) Rules 2021, our designated Grievance Officer is reachable at the above contacts.</p>
  </section>

  <!-- Cross-links -->
  <div class="pol-related">
    <strong>Related policies</strong>
    <a href="<?= APP_URL ?>/terms.php">Terms of Service <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></a>
    <a href="<?= APP_URL ?>/privacy.php">Privacy Policy <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></a>
    <a href="<?= APP_URL ?>/policies.php">Full Policies <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></a>
  </div>

  <a href="javascript:history.back()" class="pol-back">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Back
  </a>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
