<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Log in to SecureBid — India's first anonymous security tender platform.">
  <title>Login — SecureBid</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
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
      <h2 style="color:white;font-size:var(--text-3xl);font-family:var(--font-display);margin-bottom:var(--space-3);">Welcome Back</h2>
      <p style="color:rgba(255,255,255,.65);font-size:var(--text-base);line-height:1.7;">Log in to manage your tenders, bids, and deals — all anonymously.</p>
    </div>

    <div style="display:flex;flex-direction:column;gap:var(--space-4);">
      <?php
      $perks = [
        ['eye-off',          '100% anonymous until deal is closed'],
        ['shield-check',     'Admin-verified agencies only'],
        ['lock',             'Secure, encrypted platform'],
        ['indian-rupee',     'Low 1–2% commission on deals only'],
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
  <div class="auth-right">
    <div style="width:100%;max-width:420px;">

      <!-- Mobile logo -->
      <div style="display:none;" id="mobileLogo" class="mb-8">
        <a href="<?= APP_URL ?>/home.php" style="display:flex;align-items:center;gap:var(--space-3);text-decoration:none;">
          <div style="width:32px;height:32px;background:linear-gradient(135deg,var(--primary),var(--secondary));border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;color:#fff;font-family:var(--font-display);font-weight:800;font-size:var(--text-sm);">S</div>
          <span style="font-family:var(--font-display);font-weight:800;font-size:var(--text-lg);color:var(--primary);">Secure<span style="color:var(--secondary);">Bid</span></span>
        </a>
      </div>

      <div class="mb-6">
        <h1 style="font-family:var(--font-display);font-size:var(--text-2xl);font-weight:800;color:var(--gray-900);margin-bottom:var(--space-1);">Sign in to your account</h1>
        <p style="font-size:var(--text-sm);color:var(--gray-400);">Enter your credentials to access your dashboard.</p>
      </div>

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <div class="auth-card">
        <form method="POST" action="<?= APP_URL ?>/api/auth.php" novalidate id="loginForm">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="login">

          <!-- Email -->
          <div class="form-group">
            <label class="form-label" for="email">Email Address <span class="req">*</span></label>
            <div class="input-with-icon">
              <i data-lucide="mail" class="input-icon" style="width:16px;height:16px;"></i>
              <input type="email" id="email" name="email" class="form-control"
                     placeholder="you@company.com"
                     value="<?= e($_GET['email'] ?? '') ?>"
                     autocomplete="email" autofocus required>
            </div>
          </div>

          <!-- Password -->
          <div class="form-group">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-2);">
              <label class="form-label" for="password" style="margin-bottom:0;">Password <span class="req">*</span></label>
              <a href="<?= APP_URL ?>/forgot_password.php" style="font-size:var(--text-xs);font-weight:600;color:var(--secondary);">Forgot password?</a>
            </div>
            <div class="input-with-icon" style="position:relative;">
              <i data-lucide="lock" class="input-icon" style="width:16px;height:16px;"></i>
              <input type="password" id="password" name="password" class="form-control"
                     placeholder="Your password"
                     autocomplete="current-password"
                     style="padding-right:var(--space-10);"
                     required>
              <button type="button" id="pwToggle" aria-label="Toggle password visibility"
                      style="position:absolute;right:var(--space-3);top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--gray-400);padding:0;display:flex;align-items:center;">
                <i data-lucide="eye" id="pwIcon" style="width:16px;height:16px;"></i>
              </button>
            </div>
          </div>

          <!-- Remember me -->
          <div style="display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-5);">
            <input type="checkbox" id="remember" name="remember" value="1"
                   style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;flex-shrink:0;">
            <label for="remember" style="font-size:var(--text-sm);color:var(--gray-600);cursor:pointer;">Keep me signed in for 30 days</label>
          </div>

          <button type="submit" class="btn btn-primary w-full" id="loginBtn" style="padding:var(--space-3);font-size:var(--text-base);">
            <i data-lucide="log-in" style="width:18px;height:18px;"></i>
            Sign In
          </button>
        </form>

        <div style="display:flex;align-items:center;gap:var(--space-4);color:var(--gray-400);font-size:var(--text-sm);margin:var(--space-5) 0;">
          <div style="flex:1;height:1px;background:var(--gray-200);"></div>
          or
          <div style="flex:1;height:1px;background:var(--gray-200);"></div>
        </div>

        <a href="<?= APP_URL ?>/register.php" class="btn btn-outline w-full" style="padding:var(--space-3);font-size:var(--text-base);">
          <i data-lucide="user-plus" style="width:18px;height:18px;"></i>
          Create a New Account
        </a>
      </div>

      <p style="text-align:center;font-size:var(--text-xs);color:var(--gray-400);margin-top:var(--space-5);line-height:1.6;">
        By signing in you agree to our
        <a href="#" style="color:var(--primary);font-weight:600;">Terms of Service</a> and
        <a href="#" style="color:var(--primary);font-weight:600;">Privacy Policy</a>.
      </p>

    </div>
  </div>

</div>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function () {
  // Password show/hide
  var toggle  = document.getElementById('pwToggle');
  var pwInput = document.getElementById('password');
  var pwIcon  = document.getElementById('pwIcon');
  if (toggle && pwInput) {
    toggle.addEventListener('click', function () {
      var show = pwInput.type === 'password';
      pwInput.type = show ? 'text' : 'password';
      pwIcon.setAttribute('data-lucide', show ? 'eye-off' : 'eye');
      lucide.createIcons();
    });
  }

  // Mobile logo show
  if (window.innerWidth <= 768) {
    var ml = document.getElementById('mobileLogo');
    if (ml) ml.style.display = 'block';
  }

  // Loading state
  var form    = document.getElementById('loginForm');
  var loginBtn= document.getElementById('loginBtn');
  if (form && loginBtn) {
    form.addEventListener('submit', function (e) {
      var email = document.getElementById('email');
      var pass  = document.getElementById('password');
      var valid = true;
      if (!email.value.trim()) { email.classList.add('error'); valid = false; }
      if (!pass.value.trim())  { pass.classList.add('error');  valid = false; }
      if (!valid) { e.preventDefault(); return; }
      loginBtn.disabled = true;
      loginBtn.innerHTML = '<i data-lucide="loader-2" style="width:18px;height:18px;animation:spin 1s linear infinite;"></i> Signing in…';
      lucide.createIcons();
    });

    // Clear error on input
    ['email','password'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.addEventListener('input', function () { el.classList.remove('error'); });
    });
  }
})();
</script>
<style>
@keyframes spin { to { transform: rotate(360deg); } }
@media (max-width: 768px) {
  .auth-left { display: none; }
  .auth-right { max-width: 100%; padding: var(--space-6); justify-content: center; }
  .auth-right > div { max-width: 100%; }
}
</style>
</body>
</html>
