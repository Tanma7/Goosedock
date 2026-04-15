<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$pageTitle = 'SecureBid — Anonymous Security Tender Platform';
$pageDesc  = 'India\'s first anonymous security services tender & bidding platform. Post tenders, bid anonymously — identities revealed only after the deal is sealed.';
$activeNav = 'home';
require_once __DIR__ . '/includes/header.php';
?>

<!-- ── SECTION 1: HERO ──────────────────────────────────────── -->
<section class="hero">
  <div class="hero-inner">

    <div class="hero-eyebrow">
      <i data-lucide="shield-check" style="width:14px;height:14px;"></i>
      Trusted by 500+ Security Firms Across India
    </div>

    <h1 class="hero-title">
      The <span class="highlight">Anonymous</span><br>
      Security Tender<br>
      Marketplace
    </h1>

    <p class="hero-desc">
      Clients post security requirements. Agencies bid without knowing who — and clients evaluate without knowing which agency. Identities revealed only after the deal is sealed and commission is paid.
    </p>

    <div class="hero-actions">
      <a href="<?= APP_URL ?>/register.php?role=client" class="btn btn-accent btn-lg">
        <i data-lucide="plus-circle" style="width:18px;height:18px;"></i>
        Post a Tender
      </a>
      <a href="<?= APP_URL ?>/register.php?role=agency" class="btn btn-ghost btn-lg" style="border:1.5px solid rgba(255,255,255,.3);color:white;">
        <i data-lucide="briefcase" style="width:18px;height:18px;"></i>
        Join as Agency
      </a>
    </div>

    <!-- Trust badges -->
    <div style="display:flex;justify-content:center;gap:var(--space-8);flex-wrap:wrap;margin-bottom:var(--space-12);">
      <div style="display:flex;align-items:center;gap:var(--space-2);color:rgba(255,255,255,.7);font-size:var(--text-sm);">
        <i data-lucide="check-circle-2" style="width:16px;height:16px;color:var(--accent);"></i>
        Admin-verified agencies
      </div>
      <div style="display:flex;align-items:center;gap:var(--space-2);color:rgba(255,255,255,.7);font-size:var(--text-sm);">
        <i data-lucide="lock" style="width:16px;height:16px;color:var(--accent);"></i>
        100% anonymous process
      </div>
      <div style="display:flex;align-items:center;gap:var(--space-2);color:rgba(255,255,255,.7);font-size:var(--text-sm);">
        <i data-lucide="indian-rupee" style="width:16px;height:16px;color:var(--accent);"></i>
        Low 1–2% commission only on deals
      </div>
    </div>

    <!-- Stats -->
    <div class="hero-stats">
      <div style="text-align:center;">
        <div class="hero-stat-num" data-target="1200" data-suffix="+">0</div>
        <div class="hero-stat-label">Tenders Posted</div>
      </div>
      <div style="text-align:center;">
        <div class="hero-stat-num" data-target="480" data-suffix="+">0</div>
        <div class="hero-stat-label">Verified Agencies</div>
      </div>
      <div style="text-align:center;">
        <div class="hero-stat-num">₹38Cr+</div>
        <div class="hero-stat-label">Contract Value Facilitated</div>
      </div>
      <div style="text-align:center;">
        <div class="hero-stat-num" data-target="22">0</div>
        <div class="hero-stat-label">Cities Active</div>
      </div>
    </div>

  </div>
</section>

<!-- ── SECTION 2: HOW IT WORKS ──────────────────────────────── -->
<section class="section" id="how-it-works" style="background:var(--white);">
  <div class="section-inner">

    <div style="text-align:center;margin-bottom:var(--space-12);">
      <span class="section-tag">Process</span>
      <h2 class="section-title">How SecureBid Works</h2>
      <p class="section-desc" style="margin:0 auto;">A transparent, admin-overseen 5-stage process that protects both parties from first contact to identity reveal.</p>
    </div>

    <!-- Client flow -->
    <div style="margin-bottom:var(--space-12);">
      <div style="display:flex;align-items:center;justify-content:center;gap:var(--space-3);margin-bottom:var(--space-8);">
        <div style="width:32px;height:32px;background:var(--primary-lighter);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;color:var(--secondary);">
          <i data-lucide="building-2" style="width:16px;height:16px;"></i>
        </div>
        <span style="font-size:var(--text-sm);font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:var(--gray-500);">For Clients</span>
      </div>

      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:0;position:relative;">
        <div style="position:absolute;top:28px;left:calc(12.5%);right:calc(12.5%);height:2px;background:var(--gray-200);z-index:0;"></div>
        <?php
        $clientSteps = [
          ['Post Tender', 'Describe your security requirement, location, guards needed, shift type, and budget range.', 'file-plus'],
          ['Admin Approves', 'The SecureBid team reviews and publishes your tender. Your identity stays hidden throughout.', 'shield-check'],
          ['Review Anonymous Bids', 'Agencies appear as "Agency #XXXX". Evaluate on price, guards, and terms — not on name.', 'eye'],
          ['Accept &amp; Reveal', 'Accept a bid. After both parties pay the small commission, identities are revealed.', 'unlock'],
        ];
        foreach ($clientSteps as $i => $s):
        ?>
        <div style="position:relative;z-index:1;display:flex;flex-direction:column;align-items:center;text-align:center;padding:0 var(--space-4);">
          <div style="width:56px;height:56px;background:var(--primary);border-radius:var(--radius-full);display:flex;align-items:center;justify-content:center;color:white;margin-bottom:var(--space-4);border:4px solid var(--white);box-shadow:var(--shadow-md);">
            <i data-lucide="<?= $s[2] ?>" style="width:22px;height:22px;"></i>
          </div>
          <div style="font-family:var(--font-display);font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin-bottom:var(--space-2);"><?= $s[0] ?></div>
          <p style="font-size:var(--text-sm);color:var(--gray-500);line-height:1.6;"><?= $s[1] ?></p>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Agency flow -->
    <div>
      <div style="display:flex;align-items:center;justify-content:center;gap:var(--space-3);margin-bottom:var(--space-8);">
        <div style="width:32px;height:32px;background:var(--success-light);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;color:var(--success);">
          <i data-lucide="shield" style="width:16px;height:16px;"></i>
        </div>
        <span style="font-size:var(--text-sm);font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:var(--gray-500);">For Agencies</span>
      </div>

      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:0;position:relative;">
        <div style="position:absolute;top:28px;left:calc(12.5%);right:calc(12.5%);height:2px;background:var(--gray-200);z-index:0;"></div>
        <?php
        $agencySteps = [
          ['Browse Tenders', 'Browse verified, live tenders across cities and security types. No direct client contact yet.', 'search'],
          ['Submit Anonymous Bid', 'Quote your price, guards, and terms. You appear only as "Agency #XXXX" to the client.', 'gavel'],
          ['Get Shortlisted', 'Client shortlists or accepts your bid. You are notified anonymously at every stage.', 'check-circle-2'],
          ['Pay &amp; Connect', 'Pay the 1–2% platform commission. Both contacts are revealed — start the contract directly.', 'handshake'],
        ];
        foreach ($agencySteps as $i => $s):
        ?>
        <div style="position:relative;z-index:1;display:flex;flex-direction:column;align-items:center;text-align:center;padding:0 var(--space-4);">
          <div style="width:56px;height:56px;background:var(--success);border-radius:var(--radius-full);display:flex;align-items:center;justify-content:center;color:white;margin-bottom:var(--space-4);border:4px solid var(--white);box-shadow:var(--shadow-md);">
            <i data-lucide="<?= $s[2] ?>" style="width:22px;height:22px;"></i>
          </div>
          <div style="font-family:var(--font-display);font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin-bottom:var(--space-2);"><?= $s[0] ?></div>
          <p style="font-size:var(--text-sm);color:var(--gray-500);line-height:1.6;"><?= $s[1] ?></p>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

  </div>
</section>

<!-- ── SECTION 3: FEATURES ──────────────────────────────────── -->
<section class="section" id="features" style="background:var(--gray-50);">
  <div class="section-inner">

    <div style="text-align:center;margin-bottom:var(--space-12);">
      <span class="section-tag">Why SecureBid</span>
      <h2 class="section-title">Everything You Need in One Platform</h2>
      <p class="section-desc" style="margin:0 auto;">Purpose-built for the Indian security services industry with features that protect all parties.</p>
    </div>

    <div class="feature-grid reveal">
      <?php
      $features = [
        ['user-x',         'True Anonymity',            'Clients and agencies never know each other until after commission is paid. Algorithmic alias IDs replace real names throughout the entire process.'],
        ['shield-check',   'Admin-Verified Agencies',   'Every agency is manually verified with PSARA license checks before they can bid. No unverified operators ever reach your tender.'],
        ['scale',          'Fair, Bias-Free Bidding',   'Clients evaluate proposals purely on merit — price, quality of terms, and guard numbers. No brand recognition advantages.'],
        ['star',           'Premium Priority Access',   'Premium clients get tenders listed first. Premium agencies see high-ticket tenders above ₹10L and enjoy a reduced 1% commission rate.'],
        ['bar-chart-2',    'Full Analytics Dashboard',  'Premium members unlock bid trends, city-wise performance, success rate tracking, and complete revenue analytics.'],
        ['bell',           'Real-Time Notifications',   'Instant in-app and email notifications for every stage — bid received, bid accepted, payment due, identity revealed.'],
      ];
      foreach ($features as $f):
      ?>
      <div class="feature-card">
        <div class="feature-icon">
          <i data-lucide="<?= $f[0] ?>" style="width:22px;height:22px;"></i>
        </div>
        <div class="feature-title"><?= $f[1] ?></div>
        <p class="feature-desc"><?= $f[2] ?></p>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Anonymity guarantee banner -->
    <div style="margin-top:var(--space-12);background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%);border-radius:var(--radius-xl);padding:var(--space-10) var(--space-12);display:flex;align-items:center;justify-content:space-between;gap:var(--space-8);flex-wrap:wrap;" class="reveal">
      <div style="color:white;max-width:500px;">
        <div style="display:flex;align-items:center;gap:var(--space-2);margin-bottom:var(--space-4);">
          <i data-lucide="lock" style="width:16px;height:16px;color:var(--accent);"></i>
          <span style="font-size:var(--text-xs);font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:var(--accent);">Anonymity Guarantee</span>
        </div>
        <h2 style="color:white;font-size:var(--text-2xl);margin-bottom:var(--space-4);font-family:var(--font-display);">Identities Are Never Revealed Early — By Design</h2>
        <p style="color:rgba(255,255,255,.75);font-size:var(--text-base);line-height:1.7;">Our platform is architected so that no admin, no system, and no party can access the other's real details until both have paid. It's not a policy — it's code.</p>
      </div>
      <div style="display:flex;flex-direction:column;gap:var(--space-4);">
        <?php
        $guarantees = [
          'Algorithmic alias IDs (Agency #B9834)',
          'Dual-confirmation reveal — both must pay',
          'Admin-approved deal before any reveal',
          'Full audit trail on every transaction',
        ];
        foreach ($guarantees as $g):
        ?>
        <div style="display:flex;align-items:center;gap:var(--space-3);color:rgba(255,255,255,.85);">
          <div style="width:32px;height:32px;border-radius:var(--radius-full);background:rgba(255,255,255,.1);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="check" style="width:14px;height:14px;color:var(--accent);"></i>
          </div>
          <span style="font-size:var(--text-sm);"><?= $g ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

  </div>
</section>

<!-- ── SECTION 4: STATS ──────────────────────────────────────── -->
<section style="background:var(--primary);padding:var(--space-12) var(--space-8);">
  <div style="max-width:var(--content-max-width);margin:0 auto;">
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--space-8);">
      <?php
      $stats = [
        ['1,200', '+', 'Tenders Posted',              '1200'],
        ['480',   '+', 'Verified Agencies',           '480'],
        ['₹38Cr', '+', 'Contract Value Facilitated',  null],
        ['98',    '%', 'Client Satisfaction',         '98'],
      ];
      foreach ($stats as $s):
      ?>
      <div style="text-align:center;">
        <div style="font-family:var(--font-display);font-size:var(--text-4xl);font-weight:800;color:var(--accent);line-height:1;margin-bottom:var(--space-2);"
          <?= $s[3] ? 'class="stat-value" data-target="' . $s[3] . '" data-suffix="' . htmlspecialchars($s[1]) . '"' : '' ?>>
          <?= $s[3] ? '0' : $s[0] . $s[1] ?>
        </div>
        <div style="font-size:var(--text-sm);color:rgba(255,255,255,.6);text-transform:uppercase;letter-spacing:0.08em;"><?= $s[2] ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ── SECTION 5: PRICING ───────────────────────────────────── -->
<section class="section" id="pricing" style="background:var(--gray-50);">
  <div class="section-inner">

    <div style="text-align:center;margin-bottom:var(--space-12);">
      <span class="section-tag">Pricing</span>
      <h2 class="section-title">Simple, Transparent Pricing</h2>
      <p class="section-desc" style="margin:0 auto;">Start free. Upgrade when you're ready to unlock the full platform.</p>
    </div>

    <div class="plan-comparison reveal" style="max-width:840px;margin:0 auto;">

      <!-- Normal -->
      <div class="plan-card">
        <div style="margin-bottom:var(--space-5);">
          <div style="font-size:var(--text-xs);font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:var(--gray-400);margin-bottom:var(--space-2);">Normal Plan</div>
          <div class="plan-price">Free <span>to start</span></div>
          <p style="font-size:var(--text-sm);color:var(--gray-500);margin-top:var(--space-2);">Perfect to get started and test the platform.</p>
        </div>
        <div class="plan-feature-list">
          <?php
          $normalFeatures = [
            [true,  '5 tenders / month (clients)'],
            [true,  '10 bids / month (agencies)'],
            [true,  'Full anonymous bidding'],
            [true,  'Basic dashboard & notifications'],
            [false, 'High-ticket tenders (above ₹10L)'],
            [false, '2% commission per deal'],
            [false, 'Priority listing'],
            [false, 'Analytics dashboard'],
          ];
          foreach ($normalFeatures as $f):
          ?>
          <div class="plan-feature <?= $f[0] ? '' : 'disabled' ?>">
            <i data-lucide="<?= $f[0] ? 'check-circle-2' : 'x-circle' ?>" class="plan-feature-icon" style="color:<?= $f[0] ? 'var(--success)' : 'var(--gray-300)' ?>;"></i>
            <span><?= $f[1] ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <a href="<?= APP_URL ?>/register.php" class="btn btn-outline w-full" style="margin-top:var(--space-6);">
          Start for Free
        </a>
      </div>

      <!-- Premium -->
      <div class="plan-card featured">
        <div style="margin-bottom:var(--space-5);">
          <div style="font-size:var(--text-xs);font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:var(--warning);margin-bottom:var(--space-2);">Premium Plan</div>
          <div class="plan-price" style="color:var(--primary);">Contact <span>for pricing</span></div>
          <p style="font-size:var(--text-sm);color:var(--gray-500);margin-top:var(--space-2);">For serious clients and agencies who want the full edge.</p>
        </div>
        <div class="plan-feature-list">
          <?php
          $premiumFeatures = [
            [true, '<strong>Unlimited</strong> tenders / month'],
            [true, '<strong>Unlimited</strong> bids / month'],
            [true, 'High-ticket tender access (₹10L+)'],
            [true, '<strong>1% commission</strong> — save 50% per deal'],
            [true, 'Priority listing — appear first'],
            [true, 'Full analytics & revenue dashboard'],
            [true, 'Dedicated account manager'],
            [true, 'Earliest access to new features'],
          ];
          foreach ($premiumFeatures as $f):
          ?>
          <div class="plan-feature">
            <i data-lucide="check-circle-2" class="plan-feature-icon" style="color:var(--success);"></i>
            <span><?= $f[1] ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <a href="<?= APP_URL ?>/upgrade.php" class="btn btn-accent w-full" style="margin-top:var(--space-6);">
          <i data-lucide="star" style="width:16px;height:16px;"></i>
          Request Upgrade
        </a>
      </div>

    </div>

    <p style="text-align:center;color:var(--gray-400);font-size:var(--text-xs);margin-top:var(--space-6);display:flex;align-items:center;justify-content:center;gap:var(--space-2);">
      <i data-lucide="info" style="width:14px;height:14px;"></i>
      Commission is charged only when a deal is accepted. No hidden fees, no subscription charges on the Normal plan.
    </p>

  </div>
</section>

<!-- ── SECTION 6: TESTIMONIALS ──────────────────────────────── -->
<section class="section" id="testimonials" style="background:var(--white);">
  <div class="section-inner">

    <div style="text-align:center;margin-bottom:var(--space-12);">
      <span class="section-tag">Testimonials</span>
      <h2 class="section-title">What Our Users Say</h2>
      <p class="section-desc" style="margin:0 auto;">Real feedback from clients and agencies who've used SecureBid to close deals.</p>
    </div>

    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:var(--space-6);">
      <?php
      $testimonials = [
        ['RK', 'Rajesh K.',    'Facilities Head, Mumbai — Client',           'We posted our corporate office security tender and received 11 bids within 48 hours. The anonymity meant every bid was purely on merit. We found an agency 22% cheaper than our previous vendor.'],
        ['AV', 'Arvind V.',    'Director, Pune Security Firm — Agency',      'As a mid-size agency, we always lost to bigger names on reputation alone. SecureBid levels the field completely. In 3 months we landed 4 contracts worth over ₹60 lakhs — purely on our pricing and proposal quality.'],
        ['PM', 'Priya M.',     'Admin Manager, Bengaluru — Client',          'The identity reveal process is genius. You don't exchange a single contact detail until you've legally committed via commission. No time-wasters, no unsolicited follow-ups. Pure business.'],
      ];
      foreach ($testimonials as $t):
      ?>
      <div class="reveal" style="background:var(--gray-50);border:var(--border);border-radius:var(--radius-lg);padding:var(--space-6);display:flex;flex-direction:column;gap:var(--space-5);">
        <!-- Stars -->
        <div style="display:flex;gap:4px;">
          <?php for ($i = 0; $i < 5; $i++): ?>
            <i data-lucide="star" style="width:16px;height:16px;color:var(--accent);fill:var(--accent);"></i>
          <?php endfor; ?>
        </div>
        <!-- Quote -->
        <p style="font-size:var(--text-sm);color:var(--gray-700);line-height:1.8;flex:1;">"<?= $t[3] ?>"</p>
        <!-- Author -->
        <div style="display:flex;align-items:center;gap:var(--space-3);padding-top:var(--space-4);border-top:var(--border);">
          <div style="width:36px;height:36px;border-radius:var(--radius-full);background:linear-gradient(135deg,var(--primary),var(--secondary));display:flex;align-items:center;justify-content:center;color:white;font-family:var(--font-display);font-weight:700;font-size:var(--text-xs);flex-shrink:0;">
            <?= $t[0] ?>
          </div>
          <div>
            <div style="font-weight:700;font-size:var(--text-sm);color:var(--gray-900);"><?= $t[1] ?></div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= $t[2] ?></div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

  </div>
</section>

<!-- ── SECTION 7: FAQ ───────────────────────────────────────── -->
<section class="section" id="faq" style="background:var(--gray-50);">
  <div class="section-inner" style="max-width:760px;">

    <div style="text-align:center;margin-bottom:var(--space-12);">
      <span class="section-tag">FAQ</span>
      <h2 class="section-title">Frequently Asked Questions</h2>
      <p class="section-desc" style="margin:0 auto;">Everything you need to know about how SecureBid works.</p>
    </div>

    <div id="faq-list" style="display:flex;flex-direction:column;gap:var(--space-3);">
      <?php
      $faqs = [
        ['How is anonymity guaranteed throughout the process?',
         'Each party is assigned an algorithmic alias ID (e.g., Agency #B9834 or Client #A4721) derived from their user ID using a one-way formula. No real name, company name, phone, or email is ever visible until both parties have confirmed the deal, paid the commission, and admin has approved the reveal. This is enforced at the database level — not just a UI toggle.'],
        ['Who can post a tender on SecureBid?',
         'Any registered client (company, facility manager, housing society, mall, factory, hospital, etc.) can post a tender. After registration, accounts are manually verified by the team before the first login is granted. This ensures only genuine clients use the platform.'],
        ['What is a high-ticket tender and who can see it?',
         'Any tender with a contract value above ₹10,00,000 (₹10 lakhs) is classified as high-ticket. These tenders are only visible to Premium-plan agencies. Normal-plan agencies see a count of hidden tenders and a prompt to upgrade.'],
        ['How does the commission work?',
         'Commission is only charged when a bid is accepted and a deal is formed. Normal-plan users pay 2% of the contract value; Premium-plan users pay only 1%. Both the client and agency pay their respective commission directly to SecureBid via UPI/bank transfer. Only after both payments are confirmed does admin reveal identities.'],
        ['Can I edit or withdraw a bid after submitting?',
         'Yes. Agencies can edit or withdraw a submitted bid as long as the tender deadline has not passed and the bid has not been accepted by the client. Once a bid is accepted and a deal is formed, it cannot be withdrawn.'],
        ['What if I want to upgrade from Normal to Premium?',
         'Submit an upgrade request from your dashboard's "Upgrade to Premium" page. The team will contact you within 24 hours with pricing and payment details. Once payment is received, your account is upgraded instantly.'],
        ['Is my data safe on SecureBid?',
         'All data is stored on secured servers in India. Passwords are bcrypt-hashed, sessions are protected with CSRF tokens and brute-force lockouts, and all connections use SSL/TLS in production. Your personal contact details are never stored in any public-facing table — they are only surfaced at the admin-controlled reveal stage.'],
      ];
      foreach ($faqs as $i => $faq):
      ?>
      <div class="faq-item" style="background:var(--white);border:var(--border);border-radius:var(--radius-lg);overflow:hidden;" id="faq-item-<?= $i ?>">
        <button class="faq-question" data-faq="<?= $i ?>" style="width:100%;display:flex;align-items:center;justify-content:space-between;gap:var(--space-4);padding:var(--space-5) var(--space-6);background:none;border:none;cursor:pointer;font-family:var(--font-body);font-size:var(--text-base);font-weight:600;color:var(--gray-900);text-align:left;">
          <?= htmlspecialchars($faq[0], ENT_QUOTES, 'UTF-8') ?>
          <i data-lucide="chevron-down" class="faq-chevron" style="width:18px;height:18px;flex-shrink:0;color:var(--gray-400);transition:transform var(--transition-fast);"></i>
        </button>
        <div class="faq-answer" id="faq-ans-<?= $i ?>" style="display:none;padding:0 var(--space-6) var(--space-5);font-size:var(--text-sm);color:var(--gray-600);line-height:1.8;">
          <?= htmlspecialchars($faq[1], ENT_QUOTES, 'UTF-8') ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

  </div>
</section>

<!-- ── SECTION 8: CTA ────────────────────────────────────────── -->
<section class="section" style="background:var(--white);">
  <div style="max-width:760px;margin:0 auto;padding:0 var(--space-8);">
    <div style="background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%);border-radius:var(--radius-xl);padding:var(--space-12) var(--space-10);text-align:center;" class="reveal">
      <span style="display:inline-flex;align-items:center;gap:var(--space-2);background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:var(--radius-full);padding:var(--space-1) var(--space-4);font-size:var(--text-xs);font-weight:700;color:var(--accent);margin-bottom:var(--space-5);">
        <i data-lucide="rocket" style="width:14px;height:14px;"></i>
        Join 1,200+ Users Today
      </span>
      <h2 style="color:white;font-size:var(--text-3xl);margin-bottom:var(--space-4);font-family:var(--font-display);">
        Ready to Bid or Post<br>Without the Bias?
      </h2>
      <p style="color:rgba(255,255,255,.75);font-size:var(--text-base);max-width:480px;margin:0 auto var(--space-8);line-height:1.7;">
        Create your free account in 2 minutes. No credit card required. Start posting or bidding today.
      </p>
      <div style="display:flex;gap:var(--space-4);justify-content:center;flex-wrap:wrap;">
        <a href="<?= APP_URL ?>/register.php?role=client" class="btn btn-accent btn-lg">
          <i data-lucide="plus-circle" style="width:18px;height:18px;"></i>
          I'm a Client — Post Tenders
        </a>
        <a href="<?= APP_URL ?>/register.php?role=agency" class="btn" style="background:rgba(255,255,255,.1);color:white;border:1.5px solid rgba(255,255,255,.3);padding:var(--space-3) var(--space-8);font-size:var(--text-base);border-radius:var(--radius-lg);">
          <i data-lucide="shield" style="width:18px;height:18px;"></i>
          I'm an Agency — Start Bidding
        </a>
      </div>
    </div>
  </div>
</section>

<!-- ── SECTION 9: NEWSLETTER ────────────────────────────────── -->
<section style="background:var(--gray-50);padding:var(--space-10) var(--space-8);">
  <div style="max-width:560px;margin:0 auto;text-align:center;">
    <div style="font-size:var(--text-xs);font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:var(--secondary);margin-bottom:var(--space-3);">Newsletter</div>
    <h3 style="font-family:var(--font-display);font-size:var(--text-2xl);font-weight:700;color:var(--gray-900);margin-bottom:var(--space-3);">Stay Ahead of the Market</h3>
    <p style="font-size:var(--text-sm);color:var(--gray-500);margin-bottom:var(--space-6);line-height:1.7;">Get weekly insights on security tender trends, pricing benchmarks, and platform updates.</p>
    <form id="newsletter-form" style="display:flex;gap:var(--space-3);">
      <div class="input-with-icon" style="flex:1;">
        <i data-lucide="mail" class="input-icon" style="width:16px;height:16px;"></i>
        <input type="email" class="form-control" placeholder="Enter your work email…" required aria-label="Email address">
      </div>
      <button type="submit" class="btn btn-primary" style="flex-shrink:0;">
        Subscribe
      </button>
    </form>
    <p style="font-size:var(--text-xs);color:var(--gray-400);margin-top:var(--space-4);">No spam. Unsubscribe at any time. We respect your privacy.</p>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script>
/* ── FAQ Accordion ──────────────────────────────────────── */
document.querySelectorAll('.faq-question').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var faqId  = this.dataset.faq;
    var answer = document.getElementById('faq-ans-' + faqId);
    var chevron= this.querySelector('.faq-chevron');
    var isOpen = answer.style.display === 'block';

    // Close all
    document.querySelectorAll('.faq-answer').forEach(function (a) { a.style.display = 'none'; });
    document.querySelectorAll('.faq-chevron').forEach(function (c) { c.style.transform = ''; });
    document.querySelectorAll('.faq-question').forEach(function (q) { q.style.color = 'var(--gray-900)'; });

    if (!isOpen) {
      answer.style.display  = 'block';
      chevron.style.transform = 'rotate(180deg)';
      this.style.color = 'var(--secondary)';
    }
  });
});

/* ── Newsletter ─────────────────────────────────────────── */
document.getElementById('newsletter-form').addEventListener('submit', function (e) {
  e.preventDefault();
  var btn   = this.querySelector('button');
  var input = this.querySelector('input');
  btn.disabled   = true;
  input.disabled = true;
  btn.innerHTML  = '<i data-lucide="check-circle-2" style="width:16px;height:16px;"></i> Subscribed!';
  if (typeof lucide !== 'undefined') lucide.createIcons();
});

/* ── Navbar shadow on scroll ─────────────────────────────── */
window.addEventListener('scroll', function () {
  var nav = document.querySelector('.navbar');
  if (nav) nav.style.boxShadow = window.scrollY > 10 ? 'var(--shadow-md)' : 'none';
}, { passive: true });
</script>
