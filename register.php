<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$flash      = getFlash();
$activeRole = $_GET['role'] ?? 'client';
$activeTab  = in_array($activeRole, ['client','agency']) ? $activeRole : 'client';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Create your SecureBid account. Register as a security client or a verified security agency.">
  <title>Create Account — SecureBid</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
  <style>
    .form-pane { display: none; }
    .form-pane.active { display: block; }

    .role-card {
      display: flex;
      align-items: center;
      gap: var(--space-3);
      padding: var(--space-4);
      border: 2px solid var(--gray-200);
      border-radius: var(--radius-lg);
      cursor: pointer;
      transition: all var(--transition-fast);
      background: var(--gray-50);
    }
    .role-card:hover { border-color: var(--secondary); background: var(--primary-lighter); }
    .role-card.active {
      border-color: var(--primary);
      background: var(--primary-lighter);
    }
    .role-card-icon {
      width: 40px; height: 40px;
      border-radius: var(--radius-md);
      background: var(--gray-200);
      display: flex; align-items: center; justify-content: center;
      color: var(--gray-500);
      flex-shrink: 0;
      transition: all var(--transition-fast);
    }
    .role-card.active .role-card-icon { background: var(--primary); color: white; }
    .role-card-check {
      margin-left: auto;
      width: 20px; height: 20px;
      border-radius: var(--radius-full);
      border: 2px solid var(--gray-300);
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0;
      transition: all var(--transition-fast);
    }
    .role-card.active .role-card-check { background: var(--primary); border-color: var(--primary); }

    .services-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: var(--space-2) var(--space-5);
    }
    .service-check {
      display: flex; align-items: center; gap: var(--space-2);
      font-size: var(--text-sm); color: var(--gray-700); cursor: pointer;
    }
    .service-check input { width:15px;height:15px;accent-color:var(--primary);cursor:pointer;flex-shrink:0; }

    .pw-strength {
      display: flex; gap: 4px; margin-top: var(--space-2);
    }
    .pw-bar { height: 3px; flex: 1; border-radius: 3px; background: var(--gray-200); transition: background var(--transition-base); }

    .step-dot {
      display: flex; align-items: center; gap: var(--space-2);
      font-size: var(--text-xs); font-weight: 600; color: var(--gray-400);
    }
    .step-dot-circle {
      width: 24px; height: 24px;
      border-radius: var(--radius-full);
      border: 2px solid var(--gray-200);
      display: flex; align-items: center; justify-content: center;
      font-size: 11px; font-weight: 700;
    }
    .step-dot.done   .step-dot-circle { background: var(--success); border-color: var(--success); color: white; }
    .step-dot.active .step-dot-circle { background: var(--primary); border-color: var(--primary); color: white; }
    .step-dot.active { color: var(--primary); }

    @media (max-width: 768px) {
      .auth-left { display: none; }
      .auth-right { max-width: 100%; padding: var(--space-5); justify-content: flex-start; padding-top: var(--space-8); }
      .auth-right > div { max-width: 100%; }
      .form-row { grid-template-columns: 1fr !important; }
      .services-grid { grid-template-columns: 1fr; }
    }
    @keyframes spin { to { transform: rotate(360deg); } }
  </style>
</head>
<body style="background:var(--gray-50);">

<div class="auth-page">

  <!-- ── Left panel ─────────────────────────────────────── -->
  <div class="auth-left">
    <a href="<?= APP_URL ?>/home.php" style="display:flex;align-items:center;gap:var(--space-3);text-decoration:none;margin-bottom:var(--space-12);">
      <div style="width:36px;height:36px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;color:#fff;font-family:var(--font-display);font-weight:800;font-size:var(--text-base);">S</div>
      <span style="font-family:var(--font-display);font-weight:800;font-size:var(--text-xl);color:white;">Secure<span style="color:var(--accent);">Bid</span></span>
    </a>

    <div style="margin-bottom:var(--space-8);">
      <h2 style="color:white;font-size:var(--text-3xl);font-family:var(--font-display);margin-bottom:var(--space-3);">Join the Platform</h2>
      <p style="color:rgba(255,255,255,.65);font-size:var(--text-base);line-height:1.7;">India's first anonymous security services tender &amp; bidding marketplace. Fair, verified, and transparent.</p>
    </div>

    <div style="display:flex;flex-direction:column;gap:var(--space-4);">
      <?php
      $perks = [
        ['eye-off',     'Your identity is hidden until deal is sealed'],
        ['shield-check','All agencies manually verified by admin'],
        ['gift',        'Free to start — pay only on deal close'],
        ['clock',       'Account review within 24 hours'],
      ];
      foreach ($perks as $p):
      ?>
      <div style="display:flex;align-items:center;gap:var(--space-3);color:rgba(255,255,255,.8);font-size:var(--text-sm);">
        <div style="width:36px;height:36px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
          <i data-lucide="<?= $p[0] ?>" style="width:16px;height:16px;color:var(--accent);"></i>
        </div>
        <?= $p[1] ?>
      </div>
      <?php endforeach; ?>
    </div>

    <div style="margin-top:auto;padding-top:var(--space-12);">
      <p style="font-size:var(--text-xs);color:rgba(255,255,255,.35);">&copy; <?= date('Y') ?> SecureBid by SOLVETAA</p>
    </div>
  </div>

  <!-- ── Right panel ────────────────────────────────────── -->
  <div class="auth-right" style="overflow-y:auto;align-items:flex-start;padding-top:var(--space-8);padding-bottom:var(--space-8);">
    <div style="width:100%;max-width:480px;">

      <!-- Step indicator -->
      <div id="stepIndicator" style="display:flex;align-items:center;gap:var(--space-2);margin-bottom:var(--space-6);">
        <div class="step-dot active" id="step1">
          <div class="step-dot-circle">1</div>
          <span>Account Type</span>
        </div>
        <div style="flex:1;height:2px;background:var(--gray-200);" id="conn1"></div>
        <div class="step-dot" id="step2">
          <div class="step-dot-circle">2</div>
          <span>Your Details</span>
        </div>
        <div style="flex:1;height:2px;background:var(--gray-200);" id="conn2"></div>
        <div class="step-dot" id="step3">
          <div class="step-dot-circle">3</div>
          <span>Verified</span>
        </div>
      </div>

      <div class="mb-5" id="formHead">
        <h1 style="font-family:var(--font-display);font-size:var(--text-2xl);font-weight:800;color:var(--gray-900);margin-bottom:var(--space-1);">Create your account</h1>
        <p style="font-size:var(--text-sm);color:var(--gray-400);">Choose your role, fill in your details, and we'll review your account.</p>
      </div>

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Role selector -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-3);margin-bottom:var(--space-6);" id="roleTabs">
        <div class="role-card <?= $activeTab === 'client' ? 'active' : '' ?>" data-role="client">
          <div class="role-card-icon">
            <i data-lucide="building-2" style="width:18px;height:18px;"></i>
          </div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);">I'm a Client</div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);">Post security tenders</div>
          </div>
          <div class="role-card-check">
            <i data-lucide="check" style="width:12px;height:12px;color:white;"></i>
          </div>
        </div>
        <div class="role-card <?= $activeTab === 'agency' ? 'active' : '' ?>" data-role="agency">
          <div class="role-card-icon">
            <i data-lucide="shield" style="width:18px;height:18px;"></i>
          </div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);">I'm an Agency</div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);">Submit bids &amp; win contracts</div>
          </div>
          <div class="role-card-check">
            <i data-lucide="check" style="width:12px;height:12px;color:white;"></i>
          </div>
        </div>
      </div>

      <!-- ── CLIENT FORM ───────────────────────────────────── -->
      <div class="form-pane <?= $activeTab === 'client' ? 'active' : '' ?>" id="pane-client">
        <form method="POST" action="<?= APP_URL ?>/api/auth.php" enctype="multipart/form-data" novalidate id="formClient">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="register">
          <input type="hidden" name="role"   value="client">

          <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">
            <div class="form-group">
              <label class="form-label">Company Name <span class="req">*</span></label>
              <input type="text" name="company_name" class="form-control" placeholder="ABC Pvt. Ltd." required maxlength="200">
            </div>
            <div class="form-group">
              <label class="form-label">GST Number</label>
              <input type="text" name="gst_no" class="form-control" placeholder="22AAAAA0000A1Z5" maxlength="20">
              <div class="form-helper">Optional but recommended</div>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Contact Person Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control" placeholder="Full name" required maxlength="150">
          </div>

          <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">
            <div class="form-group">
              <label class="form-label">Email Address <span class="req">*</span></label>
              <input type="email" name="email" class="form-control" placeholder="you@company.com" required maxlength="191" autocomplete="email">
            </div>
            <div class="form-group">
              <label class="form-label">Phone Number <span class="req">*</span></label>
              <input type="tel" name="phone" class="form-control" placeholder="+91 XXXXX XXXXX" required maxlength="20">
            </div>
          </div>

          <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">
            <div class="form-group">
              <label class="form-label">Password <span class="req">*</span></label>
              <div style="position:relative;">
                <input type="password" name="password" id="cpw" class="form-control"
                       placeholder="Min. 8 characters" required minlength="8" autocomplete="new-password"
                       style="padding-right:var(--space-10);">
                <button type="button" class="pw-toggle-btn" data-target="cpw"
                        style="position:absolute;right:var(--space-3);top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--gray-400);padding:0;display:flex;align-items:center;">
                  <i data-lucide="eye" style="width:15px;height:15px;"></i>
                </button>
              </div>
              <div class="pw-strength" id="cStrength">
                <div class="pw-bar" id="csb1"></div><div class="pw-bar" id="csb2"></div>
                <div class="pw-bar" id="csb3"></div><div class="pw-bar" id="csb4"></div>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Confirm Password <span class="req">*</span></label>
              <div style="position:relative;">
                <input type="password" name="password_confirm" id="cpwc" class="form-control"
                       placeholder="Re-enter password" required autocomplete="new-password"
                       style="padding-right:var(--space-10);">
                <button type="button" class="pw-toggle-btn" data-target="cpwc"
                        style="position:absolute;right:var(--space-3);top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--gray-400);padding:0;display:flex;align-items:center;">
                  <i data-lucide="eye" style="width:15px;height:15px;"></i>
                </button>
              </div>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Company Document
              <span class="form-helper" style="font-weight:400;"> — GST cert / incorporation (PDF/JPG, max 5 MB)</span>
            </label>
            <input type="file" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
          </div>

          <div style="display:flex;align-items:flex-start;gap:var(--space-3);margin-bottom:var(--space-5);">
            <input type="checkbox" name="agree_terms" id="cterms" value="1" required
                   style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;margin-top:2px;flex-shrink:0;">
            <label for="cterms" style="font-size:var(--text-sm);color:var(--gray-600);cursor:pointer;">
              I agree to the <a href="#" style="color:var(--primary);font-weight:600;">Terms &amp; Conditions</a> and
              <a href="#" style="color:var(--primary);font-weight:600;">Privacy Policy</a>
            </label>
          </div>

          <button type="submit" class="btn btn-primary w-full" id="btnClient" style="padding:var(--space-3);font-size:var(--text-base);">
            <i data-lucide="user-plus" style="width:18px;height:18px;"></i>
            Create Client Account
          </button>
          <p style="text-align:center;font-size:var(--text-sm);margin-top:var(--space-4);color:var(--gray-400);">
            Already have an account?
            <a href="<?= APP_URL ?>/index.php" style="color:var(--primary);font-weight:600;">Sign in</a>
          </p>
        </form>
      </div>

      <!-- ── AGENCY FORM ───────────────────────────────────── -->
      <div class="form-pane <?= $activeTab === 'agency' ? 'active' : '' ?>" id="pane-agency">
        <form method="POST" action="<?= APP_URL ?>/api/auth.php" enctype="multipart/form-data" novalidate id="formAgency">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="register">
          <input type="hidden" name="role"   value="agency">

          <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">
            <div class="form-group">
              <label class="form-label">Agency Name <span class="req">*</span></label>
              <input type="text" name="company_name" class="form-control" placeholder="XYZ Security Services" required maxlength="200">
            </div>
            <div class="form-group">
              <label class="form-label">PSARA License No. <span class="req">*</span></label>
              <input type="text" name="license_no" class="form-control" placeholder="License number" required maxlength="100">
            </div>
          </div>

          <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">
            <div class="form-group">
              <label class="form-label">GST Number</label>
              <input type="text" name="gst_no" class="form-control" placeholder="22AAAAA0000A1Z5" maxlength="20">
            </div>
            <div class="form-group">
              <label class="form-label">Primary City <span class="req">*</span></label>
              <input type="text" name="city" class="form-control" placeholder="e.g. Mumbai" required maxlength="100">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Contact Person Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control" placeholder="Full name" required maxlength="150">
          </div>

          <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">
            <div class="form-group">
              <label class="form-label">Email Address <span class="req">*</span></label>
              <input type="email" name="email" class="form-control" placeholder="you@agency.com" required maxlength="191" autocomplete="email">
            </div>
            <div class="form-group">
              <label class="form-label">Phone Number <span class="req">*</span></label>
              <input type="tel" name="phone" class="form-control" placeholder="+91 XXXXX XXXXX" required maxlength="20">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Services Offered <span class="req">*</span></label>
            <div class="services-grid" style="margin-top:var(--space-2);">
              <?php
              $services = ['Armed Guard','Unarmed Guard','CCTV Monitoring','Event Security',
                           'Corporate Security','Retail Security','Bank Security','VIP Protection'];
              foreach ($services as $s):
              ?>
              <label class="service-check">
                <input type="checkbox" name="services[]" value="<?= e($s) ?>">
                <?= e($s) ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">
            <div class="form-group">
              <label class="form-label">Password <span class="req">*</span></label>
              <div style="position:relative;">
                <input type="password" name="password" id="apw" class="form-control"
                       placeholder="Min. 8 characters" required minlength="8" autocomplete="new-password"
                       style="padding-right:var(--space-10);">
                <button type="button" class="pw-toggle-btn" data-target="apw"
                        style="position:absolute;right:var(--space-3);top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--gray-400);padding:0;display:flex;align-items:center;">
                  <i data-lucide="eye" style="width:15px;height:15px;"></i>
                </button>
              </div>
              <div class="pw-strength">
                <div class="pw-bar" id="asb1"></div><div class="pw-bar" id="asb2"></div>
                <div class="pw-bar" id="asb3"></div><div class="pw-bar" id="asb4"></div>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Confirm Password <span class="req">*</span></label>
              <div style="position:relative;">
                <input type="password" name="password_confirm" id="apwc" class="form-control"
                       placeholder="Re-enter password" required autocomplete="new-password"
                       style="padding-right:var(--space-10);">
                <button type="button" class="pw-toggle-btn" data-target="apwc"
                        style="position:absolute;right:var(--space-3);top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--gray-400);padding:0;display:flex;align-items:center;">
                  <i data-lucide="eye" style="width:15px;height:15px;"></i>
                </button>
              </div>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">PSARA License Document
              <span class="form-helper" style="font-weight:400;"> — PDF/JPG, max 5 MB (required for verification)</span>
            </label>
            <input type="file" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
          </div>

          <div style="display:flex;align-items:flex-start;gap:var(--space-3);margin-bottom:var(--space-5);">
            <input type="checkbox" name="agree_terms" id="aterms" value="1" required
                   style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;margin-top:2px;flex-shrink:0;">
            <label for="aterms" style="font-size:var(--text-sm);color:var(--gray-600);cursor:pointer;">
              I agree to the <a href="#" style="color:var(--primary);font-weight:600;">Terms &amp; Conditions</a> and
              <a href="#" style="color:var(--primary);font-weight:600;">Privacy Policy</a>
            </label>
          </div>

          <button type="submit" class="btn btn-primary w-full" id="btnAgency" style="padding:var(--space-3);font-size:var(--text-base);">
            <i data-lucide="shield" style="width:18px;height:18px;"></i>
            Register as Agency
          </button>
          <p style="text-align:center;font-size:var(--text-sm);margin-top:var(--space-4);color:var(--gray-400);">
            Already have an account?
            <a href="<?= APP_URL ?>/index.php" style="color:var(--primary);font-weight:600;">Sign in</a>
          </p>
        </form>
      </div>

      <!-- ── Verification success notice ─────────────────── -->
      <div id="verifyNotice" style="display:none;text-align:center;padding:var(--space-8) var(--space-4);">
        <div style="width:72px;height:72px;background:var(--success-light);border-radius:var(--radius-full);display:flex;align-items:center;justify-content:center;margin:0 auto var(--space-5);">
          <i data-lucide="check-circle-2" style="width:36px;height:36px;color:var(--success);"></i>
        </div>
        <h3 style="font-family:var(--font-display);font-size:var(--text-2xl);font-weight:700;color:var(--gray-900);margin-bottom:var(--space-3);">Account Submitted!</h3>
        <p style="font-size:var(--text-sm);color:var(--gray-500);line-height:1.8;max-width:320px;margin:0 auto var(--space-6);">
          Your account is under review by our team. You'll receive an email confirmation within <strong>24 hours</strong>.
        </p>
        <a href="<?= APP_URL ?>/index.php" class="btn btn-primary">
          <i data-lucide="log-in" style="width:16px;height:16px;"></i>
          Go to Login
        </a>
      </div>

    </div>
  </div>

</div>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function () {
  var step1 = document.getElementById('step1');
  var step2 = document.getElementById('step2');
  var step3 = document.getElementById('step3');
  var conn1 = document.getElementById('conn1');
  var conn2 = document.getElementById('conn2');

  // ── Role tab switching ────────────────────────────────
  document.querySelectorAll('.role-card').forEach(function (card) {
    card.addEventListener('click', function () {
      var role = card.dataset.role;
      document.querySelectorAll('.role-card').forEach(function (c) { c.classList.remove('active'); });
      card.classList.add('active');
      document.querySelectorAll('.form-pane').forEach(function (p) { p.classList.remove('active'); });
      var pane = document.getElementById('pane-' + role);
      if (pane) pane.classList.add('active');
      // Update steps
      step1.classList.add('done'); step1.classList.remove('active');
      step2.classList.add('active');
      if (conn1) conn1.style.background = 'var(--success)';
    });
  });

  // ── Password show/hide ────────────────────────────────
  document.querySelectorAll('.pw-toggle-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = document.getElementById(btn.dataset.target);
      if (!target) return;
      var show = target.type === 'password';
      target.type = show ? 'text' : 'password';
      var icon = btn.querySelector('i');
      if (icon) { icon.setAttribute('data-lucide', show ? 'eye-off' : 'eye'); lucide.createIcons(); }
    });
  });

  // ── Password strength ─────────────────────────────────
  var strengthColors = ['', 'var(--danger)', 'var(--warning)', 'var(--accent)', 'var(--success)'];
  function strengthScore(pw) {
    var s = 0;
    if (pw.length >= 8)  s++;
    if (pw.length >= 12) s++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) s++;
    if (/[0-9]/.test(pw)) s++;
    if (/[^A-Za-z0-9]/.test(pw)) s++;
    return Math.min(s, 4);
  }
  function bindStrength(inputId, prefix) {
    var input = document.getElementById(inputId);
    if (!input) return;
    input.addEventListener('input', function () {
      var score = strengthScore(input.value);
      for (var i = 1; i <= 4; i++) {
        var bar = document.getElementById(prefix + i);
        if (bar) bar.style.background = i <= score ? strengthColors[score] : 'var(--gray-200)';
      }
    });
  }
  bindStrength('cpw', 'csb'); bindStrength('apw', 'asb');

  // ── Form loading state ────────────────────────────────
  ['formClient','formAgency'].forEach(function (id) {
    var form = document.getElementById(id);
    if (!form) return;
    form.addEventListener('submit', function () {
      var btn = form.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i data-lucide="loader-2" style="width:18px;height:18px;animation:spin 1s linear infinite;"></i> Submitting…';
        lucide.createIcons();
      }
    });
  });

  // ── Show verify notice on success flash ───────────────
  var flash = document.querySelector('.alert-success');
  if (flash) {
    document.querySelectorAll('.form-pane').forEach(function (p) { p.style.display = 'none'; });
    document.getElementById('roleTabs').style.display  = 'none';
    document.getElementById('formHead').style.display  = 'none';
    document.getElementById('verifyNotice').style.display = 'block';
    if (step1)  { step1.classList.add('done'); step1.classList.remove('active'); }
    if (step2)  { step2.classList.add('done'); step2.classList.remove('active'); }
    if (step3)  step3.classList.add('active');
    if (conn1)  conn1.style.background = 'var(--success)';
    if (conn2)  conn2.style.background = 'var(--success)';
    if (typeof lucide !== 'undefined') lucide.createIcons();
  }
})();
</script>
</body>
</html>
