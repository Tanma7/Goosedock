<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';

$loggedIn = isLoggedIn();
$userRole = $loggedIn ? (currentUser()['role'] ?? null) : null;
$isAgency = ($userRole === 'agency');

// Redirect admin and clients to their dashboards; agencies stay to see live tenders
if ($loggedIn) {
    if ($userRole === 'admin')  { header('Location: ' . APP_URL . '/admin/dashboard.php');  exit; }
    if ($userRole === 'client') { header('Location: ' . APP_URL . '/client/dashboard.php'); exit; }
}

// Fetch live tenders (duplicate for seamless scroll loop)
try {
    $db = getDB();
    $tStmt = $db->query(
        "SELECT id, city, security_type, duty_type, shift_type, num_guards, deadline, deadline_datetime, value_min, value_max, created_at
         FROM tenders WHERE status='live' ORDER BY created_at DESC LIMIT 8"
    );
    $liveTenders = $tStmt->fetchAll();
    $scrollTenders = array_merge($liveTenders, $liveTenders);
} catch (\Throwable $e) {
    $liveTenders = [];
    $scrollTenders = [];
}

// Demo tenders for when DB is empty
$demoTenders = [
    ['type'=>'Security Guard',  'city'=>'Bhopal',   'state'=>'MP',         'guards'=>12, 'duty'=>'Day + Night', 'ago'=>'1h', 'daysLeft'=>1],
    ['type'=>'VIP Protection',  'city'=>'Indore',   'state'=>'MP',         'guards'=>4,  'duty'=>'Night',       'ago'=>'2h', 'daysLeft'=>2],
    ['type'=>'Event Security',  'city'=>'Mumbai',   'state'=>'Maharashtra','guards'=>8,  'duty'=>'Day',         'ago'=>'3h', 'daysLeft'=>4],
    ['type'=>'Bouncer',         'city'=>'Delhi',    'state'=>'NCR',        'guards'=>6,  'duty'=>'Night',       'ago'=>'4h', 'daysLeft'=>6],
    ['type'=>'Security Guard',  'city'=>'Pune',     'state'=>'Maharashtra','guards'=>20, 'duty'=>'Day',         'ago'=>'5h', 'daysLeft'=>8],
    ['type'=>'Detective',       'city'=>'Jaipur',   'state'=>'Rajasthan',  'guards'=>2,  'duty'=>'Day',         'ago'=>'6h', 'daysLeft'=>3],
    ['type'=>'Armed Guard',     'city'=>'Hyderabad','state'=>'Telangana',  'guards'=>10, 'duty'=>'Day + Night', 'ago'=>'7h', 'daysLeft'=>12],
    ['type'=>'CCTV Monitoring', 'city'=>'Chennai',  'state'=>'Tamil Nadu', 'guards'=>5,  'duty'=>'Night',       'ago'=>'8h', 'daysLeft'=>2],
];
$demoScroll = array_merge($demoTenders, $demoTenders);

/* Page meta for shared header */
$pageTitle = "GooseDock — India's #1 Private Security Tender Platform";
$pageDesc  = "India's first anonymous security services marketplace. Post requirements, receive bids from PSARA-verified agencies across 50+ cities.";
$activeNav = 'home';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Home-specific styles + rail classes -->
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/home.css?v=3">
<script>document.body.classList.add("has-public-rails");</script>

<div class="gd-public-shell">
<?php include __DIR__ . "/includes/public-left-rail.php"; ?>
<?php include __DIR__ . "/includes/public-right-rail.php"; ?>

<!-- Floating background orbs -->
<div class="bg-orb bg-orb-1"></div>
<div class="bg-orb bg-orb-2"></div>
<div class="bg-orb bg-orb-3"></div>


<!-- ══════ HERO SECTION ══════ -->
<section class="hero-section">

  <div class="hero-left-panel">
    <div class="hero-content-wrap">
      <div class="hero-eyebrow">
        <span class="hero-eyebrow-dot"></span>
        <span class="hero-eyebrow-txt">India's First Securities Tender Platform</span>
      </div>
      <h1 class="hero-title">
        Private Securities<br>
        <span class="hero-title-accent">Tender Market</span>
      </h1>
      <p class="hero-desc">
        Post security requirements anonymously. Receive bids from PSARA-verified agencies.
      </p>
      <div class="hero-btns">
        <a href="<?= APP_URL ?>/register.php?tab=agency" class="hbtn hbtn-outline">
          <span class="hbtn-icon hbtn-icon-dark">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
          </span>
          I Provide Security Services
        </a>
        <a href="<?= APP_URL ?>/register.php?tab=client" class="hbtn hbtn-primary">
          <span class="hbtn-icon hbtn-icon-light">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          </span>
          I Need Security Services <span class="hbtn-arrow">→</span>
        </a>
      </div>
      <div class="hero-trust">
        <span class="trust-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> PSARA Verified</span>
        <span class="trust-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> Secure Payments</span>
      </div>
    </div><!-- /hero-content-wrap -->
  </div><!-- /hero-left-panel (split: only Private Securities title above this point) -->
</section><!-- /hero-section ends here so rails appear next -->

<!-- ▼ Rest of home content (about, how-it-works, video, pricing) — appears AFTER rails on mobile -->
<div class="home-rest">
  <div class="hero-left-panel">
    <div class="about-inline">
      <div class="about-inline-head">
        <div class="about-inline-eyebrow">Why GooseDock</div>
        <h3 class="about-inline-title">A smarter way to <span class="about-inline-em">hire security</span></h3>
      </div>
      <div class="about-inline-cards">
        <div class="about-inline-card">
          <div class="about-inline-num about-inline-num-1">01</div>
          <h4>Verified Agencies</h4>
          <p>PSARA-licensed only. Credentials checked before bidding.</p>
        </div>
        <div class="about-inline-card">
          <div class="about-inline-num about-inline-num-2">02</div>
          <h4>Anonymous Bidding</h4>
          <p>Agencies compete blindly — you get the best market price.</p>
        </div>
        <div class="about-inline-card">
          <div class="about-inline-num about-inline-num-3">03</div>
          <h4>Full Transparency</h4>
          <p>Compare proposals side by side. No hidden agendas.</p>
        </div>
      </div>
    </div>

    <!-- How It Works — embedded bottom row -->
    <div class="hero-steps-row" id="how-it-works">
      <div class="steps-eyebrow">How It Works</div>

      <!-- CLIENTS FLOW -->
      <div class="flow-group">
        <div class="flow-group-label"><span class="flow-group-num">01</span> For Clients</div>
        <div class="hero-steps-cards">
          <div class="pstep">
            <div class="pstep-num">01</div>
            <div class="pstep-icon" style="background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/></svg></div>
            <h3>Post Tender</h3>
            <p>Define security needs anonymously — location, guards, shifts.</p>
          </div>
          <div class="pstep-arrow flow-arrow">→</div>
          <div class="pstep">
            <div class="pstep-num">02</div>
            <div class="pstep-icon" style="background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg></div>
            <h3>Compare Bids</h3>
            <p>PSARA-verified agencies compete on price and quality — blind.</p>
          </div>
          <div class="pstep-arrow flow-arrow">→</div>
          <div class="pstep">
            <div class="pstep-num">03</div>
            <div class="pstep-icon" style="background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg></div>
            <h3>Hire & Deploy</h3>
            <p>Select, pay commission, and both identities are revealed.</p>
          </div>
        </div>
      </div>

      <!-- AGENCIES FLOW -->
      <div class="flow-group">
        <div class="flow-group-label"><span class="flow-group-num">02</span> For Agencies</div>
        <div class="hero-steps-cards">
          <div class="pstep">
            <div class="pstep-num">01</div>
            <div class="pstep-icon" style="background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg></div>
            <h3>Get Verified</h3>
            <p>Register and get PSARA-verified within 24 hours.</p>
          </div>
          <div class="pstep-arrow flow-arrow">→</div>
          <div class="pstep">
            <div class="pstep-num">02</div>
            <div class="pstep-icon" style="background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg></div>
            <h3>Browse Tenders</h3>
            <p>Discover live security contracts across 50+ cities.</p>
          </div>
          <div class="pstep-arrow flow-arrow">→</div>
          <div class="pstep">
            <div class="pstep-num">03</div>
            <div class="pstep-icon" style="background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4 20-7z"/></svg></div>
            <h3>Submit & Win</h3>
            <p>Bid competitively and grow your security business.</p>
          </div>
        </div>
      </div>

      <!-- VENDOR CTA -->
      <a href="<?= APP_URL ?>/register.php?tab=vendor" class="vendor-cta">
        <span class="vendor-cta-pulse"></span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="16" height="20" x="4" y="2" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/></svg>
        <span class="vendor-cta-txt">Become Our Vendor Now</span>
        <span class="vendor-cta-arrow">→</span>
      </a>
      <!-- CONTACT CTA (secondary) -->
      <a href="<?= APP_URL ?>/contact.php" class="contact-cta">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
        <span class="contact-cta-txt">Have Questions? Talk to Us</span>
        <span class="contact-cta-arrow">→</span>
      </a>
    </div>

    <!-- (Pricing section moved to /pricing.php — keep homepage focused on hero + tenders/vendors) -->

  </div><!-- /hero-left-panel -->
</div><!-- /home-rest -->

<?php /* Rest of home.php page content continues; shared footer is included at the very end */ ?>

<!-- ══════ STATUS STORY VIEWER ══════ -->
<div class="status-modal" id="statusModal" onclick="if(event.target===this)closeStatus()">
  <div class="status-box">
    <div class="status-progress"><div class="status-progress-bar" id="statusProgressBar"></div></div>
    <div class="status-header">
      <div class="status-avatar">G</div>
      <div class="status-meta">
        <strong>GooseDock</strong>
        <small>Daily Update · Just now</small>
      </div>
      <button class="status-close" onclick="closeStatus()" aria-label="Close">✕</button>
    </div>
    <div class="status-body">
      <div class="status-card">
        <div class="status-card-badge">★ FEATURED</div>
        <h3>New PSARA Verification Flow</h3>
        <p>Agencies can now get verified in under 24 hours — streamlined document check, instant onboarding, and live within a day.</p>
        <div class="status-card-cta">Tap anywhere to continue →</div>
      </div>
    </div>
  </div>
</div>

<!-- ══════ BID MODAL ══════ -->
<div class="modal-bg" id="bidModal">
  <div class="modal-box">
    <button class="modal-close" onclick="closeBidModal()">✕</button>
    <div style="clear:both"></div>
    <div class="modal-icon" style="color:#1a1414"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg></div>
    <h3 class="modal-h">Only verified agencies can bid</h3>
    <p class="modal-p">GooseDock accepts bids from PSARA-licensed security agencies only. Already registered, or joining new?</p>
    <div class="modal-choices">
      <a href="<?= APP_URL ?>/index.php" class="mchoice">
        <div class="mchoice-icn a"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg></div>
        <div>
          <div class="mchoice-t">I have an agency account</div>
          <div class="mchoice-s">Sign in to place your bid instantly</div>
        </div>
        <span class="mchoice-arr">›</span>
      </a>
      <a href="<?= APP_URL ?>/register.php?tab=agency" class="mchoice">
        <div class="mchoice-icn b"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="16" height="20" x="4" y="2" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/></svg></div>
        <div>
          <div class="mchoice-t">I'm new — register my agency</div>
          <div class="mchoice-s">Get PSARA-verified in 24 hours, then bid</div>
        </div>
        <span class="mchoice-arr">›</span>
      </a>
    </div>
    <div class="modal-foot">🔒 Your identity is never shared until you accept a deal.</div>
  </div>
</div>

<script>
(function(){
  /* Auth dropdown + hamburger logic is now provided by includes/header.php
     (was duplicated here in the legacy custom navbar). Don't re-bind here
     to avoid double-toggle cancelling out clicks. */

  // Bid modal
  var modal = document.getElementById('bidModal');
  window.openBidModal = function(id){
    <?php if ($isAgency): ?>
    if (id > 0) window.location.href = '<?= APP_URL ?>/agency/submit_bid.php?tender_id=' + id;
    <?php else: ?>
    if (modal) { modal.classList.add('open'); document.body.style.overflow = 'hidden'; }
    <?php endif; ?>
  };
  window.closeBidModal = function(){
    if (modal) { modal.classList.remove('open'); document.body.style.overflow = ''; }
  };
  if (modal) {
    modal.addEventListener('click', function(e){ if (e.target === modal) closeBidModal(); });
  }
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeBidModal(); });

  // Status story viewer (WhatsApp-like)
  var statusModal = document.getElementById('statusModal');
  var statusBtn   = document.getElementById('navStatus');
  var STATUS_KEY  = 'gd_status_seen_v1';
  var statusTimer = null;
  // Restore seen state on load
  try{
    if (localStorage.getItem(STATUS_KEY) === '1' && statusBtn){
      statusBtn.classList.remove('nav-status-unseen');
      statusBtn.classList.add('nav-status-seen');
    }
  }catch(e){}
  window.openStatus = function(){
    if (!statusModal) return;
    statusModal.classList.add('open');
    document.body.style.overflow = 'hidden';
    // Mark as seen after viewing
    if (statusBtn){
      statusBtn.classList.remove('nav-status-unseen');
      statusBtn.classList.add('nav-status-seen');
    }
    try{ localStorage.setItem(STATUS_KEY, '1'); }catch(e){}
    // Auto-close after 6s
    clearTimeout(statusTimer);
    statusTimer = setTimeout(window.closeStatus, 6000);
  };
  window.closeStatus = function(){
    if (!statusModal) return;
    statusModal.classList.remove('open');
    document.body.style.overflow = '';
    clearTimeout(statusTimer);
  };
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeStatus(); });
  if (statusModal){
    // Click on body advances/closes story
    statusModal.querySelector('.status-body').addEventListener('click', closeStatus);
  }

})();

/* ═══════ Video Tutorial Slider ═══════ */
(function(){
  const track = document.getElementById('hpVidTrack');
  const prev  = document.getElementById('hpVidPrev');
  const next  = document.getElementById('hpVidNext');
  const dotsC = document.getElementById('hpVidDots');
  if (!track) return;

  const cards = () => track.children;
  const cardWidth = () => cards()[0] ? cards()[0].getBoundingClientRect().width + 12 : 280;

  // Build dots
  function buildDots(){
    dotsC.innerHTML = '';
    const total = cards().length;
    const perPage = Math.max(1, Math.floor(track.clientWidth / cardWidth()));
    const pages = Math.max(1, Math.ceil(total / perPage));
    for (let i = 0; i < pages; i++){
      const b = document.createElement('button');
      b.className = 'hp-vid-dot' + (i === 0 ? ' active' : '');
      b.addEventListener('click', () => track.scrollTo({ left: i * perPage * cardWidth(), behavior: 'smooth' }));
      dotsC.appendChild(b);
    }
  }
  function updateDots(){
    const perPage = Math.max(1, Math.floor(track.clientWidth / cardWidth()));
    const idx = Math.round(track.scrollLeft / (perPage * cardWidth()));
    dotsC.querySelectorAll('.hp-vid-dot').forEach((d, i) => d.classList.toggle('active', i === idx));
  }
  prev.addEventListener('click', () => track.scrollBy({ left: -cardWidth() * 2, behavior: 'smooth' }));
  next.addEventListener('click', () => track.scrollBy({ left:  cardWidth() * 2, behavior: 'smooth' }));
  track.addEventListener('scroll', updateDots);
  window.addEventListener('resize', buildDots);
  buildDots();
})();
</script>


</div><!-- /gd-public-shell -->
<?php include __DIR__ . '/includes/footer.php'; ?>
