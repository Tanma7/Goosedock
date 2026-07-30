<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
if (isLoggedIn()) { redirectByRole(); }

$token = trim($_GET['token'] ?? '');

// Validate token against DB (works across browsers/devices)
$valid = false;
if ($token !== '') {
    $db = getDB();
    $stmt = $db->prepare('SELECT id, expires_at, used_at FROM password_resets WHERE token = ? LIMIT 1');
    $stmt->execute([$token]);
    $reset = $stmt->fetch();
    if ($reset && $reset['used_at'] === null && strtotime($reset['expires_at']) >= time()) {
        $valid = true;
    }
}
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password — GooseDock</title>
  <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/responsive.css">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    html,body{min-height:100%;background:#FAF9F5;color:#1a1414;font-family:'Inter',system-ui,sans-serif;-webkit-font-smoothing:antialiased}
    h1,h2,h3{font-family:'Plus Jakarta Sans',sans-serif}
    a{text-decoration:none;color:inherit}

    :root{
      --bg:#FAF9F5;--cta:#2c6a54;--cta-hover:#2c6a54;
      --copper:#c0654a;--copper-dk:#c0654a;
      --gold:#a68a4a;--olive:#4d6530;
      --text:#1a1414;--text2:rgba(26,20,20,.72);--text3:rgba(26,20,20,.52);
    }

    body::before{content:'';position:fixed;inset:0;background-image:radial-gradient(circle,rgba(26,20,20,.05) 1px,transparent 1px);background-size:40px 40px;z-index:-1;pointer-events:none;opacity:.6}

    /* Topbar */
    .topbar{height:54px;background:#2c6a54;border-bottom:2px solid #c0654a;display:flex;align-items:center;padding:0 32px;position:sticky;top:0;z-index:50;box-shadow:0 4px 20px rgba(0,0,0,.08);overflow:hidden}
    .topbar::before{content:'';position:absolute;inset:0;background-image:none;pointer-events:none}
    .topbar-brand{display:flex;align-items:center;gap:12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:1.2rem;font-weight:800;color:#FAF9F5;letter-spacing:-.3px;position:relative;z-index:1}
    .topbar-brand em{font-style:normal;color:#c0654a}
    .topbar-right{margin-left:auto;font-size:0.8rem;color:rgba(239,229,208,.55);font-weight:500;position:relative;z-index:1}
    .topbar-right a{color:#c0654a;font-weight:700;transition:color .2s;margin-left:4px;border-bottom:1px dashed rgba(192,101,74,.4);padding-bottom:1px}
    .topbar-right a:hover{color:#FAF9F5;border-bottom-color:#FAF9F5}

    /* Page */
    .page{min-height:calc(100vh - 54px);display:flex;align-items:center;justify-content:center;padding:48px 24px}

    .card{width:100%;max-width:460px;background:rgba(255,250,240,.7);backdrop-filter:blur(24px) saturate(160%);-webkit-backdrop-filter:blur(24px) saturate(160%);border:1px solid rgba(0,0,0,.12);border-top:3px solid #c0654a;padding:40px 40px 32px;position:relative;box-shadow:0 30px 70px rgba(0,0,0,.15),0 10px 24px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.8);animation:riseIn .6s cubic-bezier(.22,1,.36,1) both}
    .card::before{content:'';position:absolute;top:0;right:0;width:60px;height:60px;background:#c0654a;clip-path:polygon(100% 0,100% 100%,0 0);pointer-events:none;opacity:.18}
    @keyframes riseIn{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}

    .card-icon{display:inline-flex;align-items:center;justify-content:center;width:62px;height:62px;border-radius:50%;color:#fffbf2;margin:0 auto 18px;background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%);border:1px solid rgba(44,106,84,.4);box-shadow:0 10px 22px rgba(44,106,84,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.45),inset 0 -3px 5px rgba(44,106,84,.35),inset 2px 2px 4px rgba(255,255,255,.25);transform:perspective(260px) rotateX(10deg) rotateY(-10deg);transition:transform .35s cubic-bezier(.4,0,.2,1);animation:iconIn .8s cubic-bezier(.34,1.4,.64,1) .1s both}
    .card-icon.olive{background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%);box-shadow:0 10px 22px rgba(44,106,84,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.45),inset 0 -3px 5px rgba(44,106,84,.35),inset 2px 2px 4px rgba(255,255,255,.25)}
    @keyframes iconIn{0%{opacity:0;transform:perspective(260px) rotateX(10deg) rotateY(-10deg) scale(.6)}100%{opacity:1;transform:perspective(260px) rotateX(10deg) rotateY(-10deg) scale(1)}}
    .card-icon svg{width:28px;height:28px;filter:drop-shadow(0 2px 3px rgba(0,0,0,.25))}

    .card-head{text-align:center;margin-bottom:28px;animation:fadeInDown .6s ease .15s backwards}
    .kicker{display:inline-flex;align-items:center;gap:8px;font-size:0.62rem;font-weight:800;letter-spacing:2.8px;text-transform:uppercase;color:#c0654a;margin-bottom:12px}
    .kicker-bar{width:24px;height:2px;background:#c0654a;box-shadow:0 2px 6px rgba(192,101,74,.4)}
    .card-head h1{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.85rem;font-weight:800;letter-spacing:-.8px;color:var(--text);margin-bottom:8px;line-height:1.1}
    .card-head h1 em{font-style:normal;color:#c0654a;font-weight:900}
    .card-head p{font-size:0.92rem;color:var(--text2);line-height:1.6;max-width:360px;margin:0 auto}

    /* Flash */
    .flash{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;font-size:0.88rem;font-weight:500;margin-bottom:20px;border:1px solid;border-left-width:3px;animation:fadeInDown .5s ease backwards}
    .flash.ok,.flash.success{background:rgba(77,101,48,.1);color:#4d6530;border-color:rgba(77,101,48,.3);border-left-color:#4d6530}
    .flash.err,.flash.danger{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.3);border-left-color:#c0654a}
    .flash.warning{background:rgba(192,101,74,.08);color:#c0654a;border-color:rgba(192,101,74,.25);border-left-color:#a68a4a}
    .flash.info{background:rgba(44,106,84,.08);color:#2c6a54;border-color:rgba(44,106,84,.25);border-left-color:#2c6a54}
    .flash svg{width:15px;height:15px;flex-shrink:0;margin-top:1px}
    .flash a{color:inherit;font-weight:700;text-decoration:underline;text-underline-offset:2px}

    /* Field */
    .field{margin-bottom:16px;animation:fadeInDown .6s ease .3s backwards}
    .field:nth-of-type(2){animation-delay:.35s}
    .f-label{display:flex;align-items:center;justify-content:space-between;font-family:'Inter',sans-serif;font-size:0.72rem;font-weight:700;color:var(--text);letter-spacing:.5px;text-transform:uppercase;margin-bottom:7px}
    .f-label .req{color:#c0654a;margin-left:2px}
    .inp-wrap{position:relative}
    .inp-ico{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:rgba(26,20,20,.35);pointer-events:none;width:16px;height:16px;transition:color .25s}
    .inp-eye{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.25);color:rgba(26,20,20,.5);cursor:pointer;padding:7px;display:flex;align-items:center;justify-content:center;transition:all .2s}
    .inp-eye:hover{background:#c0654a;border-color:#c0654a;color:#fff}
    .inp-eye svg{width:15px;height:15px}
    .f-input{width:100%;height:48px;padding:0 48px 0 42px;background:rgba(255,250,240,.85);border:1px solid rgba(0,0,0,.15);font-family:'Inter',sans-serif;font-size:0.92rem;font-weight:500;color:var(--text);outline:none;transition:all .22s cubic-bezier(.4,0,.2,1);box-shadow:inset 0 2px 4px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.6)}
    .f-input::placeholder{color:rgba(26,20,20,.32);font-weight:400}
    .f-input:hover{border-color:rgba(0,0,0,.08);background:rgba(255,250,240,.95)}
    .f-input:focus{border-color:#c0654a;background:#fff;box-shadow:0 0 0 3px rgba(192,101,74,.15),inset 0 2px 4px rgba(0,0,0,.03)}
    .inp-wrap:focus-within .inp-ico{color:#c0654a}
    .f-input.has-err{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12);animation:shake .35s}
    @keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}

    /* Password strength */
    .pw-strength{display:flex;gap:4px;margin-top:8px}
    .pw-bar{flex:1;height:3px;background:rgba(0,0,0,.08);transition:background .3s}

    /* Primary CTA */
    .btn-primary{width:100%;height:50px;color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);border:1px solid #2c6a54;border-radius:10px;font-family:'Inter',sans-serif;font-size:0.9rem;font-weight:700;letter-spacing:.5px;text-transform:uppercase;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:9px;position:relative;overflow:hidden;transition:all .25s cubic-bezier(.4,0,.2,1);box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35);animation:fadeInDown .6s ease .4s backwards}
    .btn-primary::before{content:'';position:absolute;top:0;left:-100%;width:80%;height:100%;background:rgba(255,255,255,.15);transform:skewX(-20deg);transition:left .5s;pointer-events:none}
    .btn-primary:hover{color:#FAF9F5;transform:translateY(-1px);box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18)}
    .btn-primary:hover::before{left:130%}
    .btn-primary:disabled{opacity:.6;cursor:not-allowed;transform:none}
    .btn-primary svg{width:17px;height:17px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.1));transition:transform .25s}
    .btn-primary:hover svg:last-child{transform:translateX(4px)}

    /* Footer */
    .card-foot{text-align:center;margin-top:20px;padding-top:18px;border-top:1px solid rgba(0,0,0,.1);font-size:0.85rem;color:var(--text3);font-weight:500;animation:fadeInDown .6s ease .5s backwards}
    .card-foot a{color:#c0654a;font-weight:800;transition:all .2s;display:inline-flex;align-items:center;gap:5px}
    .card-foot a:hover{color:#2c6a54;text-decoration:underline;text-underline-offset:2px}
    .card-foot a svg{width:13px;height:13px}

    @keyframes fadeInDown{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:translateY(0)}}
    @keyframes spin{to{transform:rotate(360deg)}}
    .spin{animation:spin .85s linear infinite}

    @media(max-width:520px){
      .topbar{padding:0 20px}
      .card{padding:32px 24px 24px}
      .card-head h1{font-size:1.5rem}
    }
  </style>
</head>
<body>
<?php require __DIR__ . '/includes/preloader.php'; ?>

<?php require __DIR__ . "/includes/auth-mobile-header.php"; ?>

<?php
// Homepage-style navbar
$activeNav = '';
include __DIR__ . '/includes/public-navbar.php';
?>

<div class="page">
  <div class="card">

    <!-- 3D Icon -->
    <div style="text-align:center">
      <div class="card-icon <?= $valid ? '' : 'olive' ?>">
        <?php if ($valid): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2v6h-6"/><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M3 22v-6h6"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/></svg>
        <?php else: ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?php endif; ?>
      </div>
    </div>

    <div class="card-head">
      <div class="kicker">
        <span class="kicker-bar"></span> Password Reset <span class="kicker-bar"></span>
      </div>
      <h1>Set a new <em>password</em></h1>
      <p>Choose a strong password for your GooseDock account.</p>
    </div>

    <!-- Flash -->
    <?php if ($flash): ?>
    <?php
      $ftype = match($flash['type']) {
        'success' => 'ok',
        'danger'  => 'err',
        'warning' => 'warning',
        default   => 'info',
      };
    ?>
    <div class="flash <?= $ftype ?>">
      <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>"></i>
      <?= e($flash['message']) ?>
    </div>
    <?php endif; ?>

    <?php if (!$valid): ?>
      <div class="flash err">
        <i data-lucide="alert-triangle"></i>
        <span>This reset link is invalid or has expired. <a href="<?= APP_URL ?>/forgot_password.php">Request a new one →</a></span>
      </div>
    <?php else: ?>
    <form method="POST" action="<?= APP_URL ?>/api/auth.php" novalidate id="rpForm">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="token"  value="<?= e($token) ?>">

      <div class="field">
        <label class="f-label" for="password">New Password <span class="req">*</span></label>
        <div class="inp-wrap">
          <input type="password" id="password" name="password" class="f-input" placeholder="Minimum 8 characters" required minlength="8" autofocus autocomplete="new-password">
          <i data-lucide="lock" class="inp-ico"></i>
          <button type="button" class="inp-eye" id="pwEye1" aria-label="Toggle password">
            <i data-lucide="eye" id="pwIcon1"></i>
          </button>
        </div>
        <div class="pw-strength">
          <div class="pw-bar" id="pb1"></div>
          <div class="pw-bar" id="pb2"></div>
          <div class="pw-bar" id="pb3"></div>
          <div class="pw-bar" id="pb4"></div>
        </div>
      </div>

      <div class="field">
        <label class="f-label" for="password_confirm">Confirm Password <span class="req">*</span></label>
        <div class="inp-wrap">
          <input type="password" id="password_confirm" name="password_confirm" class="f-input" placeholder="Re-enter new password" required autocomplete="new-password">
          <i data-lucide="lock" class="inp-ico"></i>
          <button type="button" class="inp-eye" id="pwEye2" aria-label="Toggle password">
            <i data-lucide="eye" id="pwIcon2"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="btn-primary" id="submitBtn">
        <i data-lucide="key"></i>
        Update Password
        <i data-lucide="arrow-right"></i>
      </button>
    </form>
    <?php endif; ?>

    <div class="card-foot">
      <a href="<?= APP_URL ?>/index.php"><i data-lucide="arrow-left"></i> Back to Sign In</a>
    </div>

  </div>
</div>

<script>
(function(){
  lucide.createIcons();

  /* Password toggles */
  function bindEye(btnId, iconId, inputId){
    var btn = document.getElementById(btnId);
    var icon = document.getElementById(iconId);
    var inp = document.getElementById(inputId);
    if (!btn || !inp) return;
    btn.addEventListener('click', function(){
      var show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      icon.setAttribute('data-lucide', show ? 'eye-off' : 'eye');
      lucide.createIcons();
      inp.focus();
    });
  }
  bindEye('pwEye1','pwIcon1','password');
  bindEye('pwEye2','pwIcon2','password_confirm');

  /* Password strength */
  var colors = { 1:'#c0654a', 2:'#a68a4a', 3:'#4d6530', 4:'#2c6a54' };
  function score(pw){
    var s = 0;
    if (pw.length >= 8)  s++;
    if (pw.length >= 12) s++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) s++;
    if (/[0-9]/.test(pw)) s++;
    if (/[^A-Za-z0-9]/.test(pw)) s++;
    return Math.min(s, 4);
  }
  var pwInput = document.getElementById('password');
  if (pwInput){
    pwInput.addEventListener('input', function(){
      var sc = score(pwInput.value);
      for (var i = 1; i <= 4; i++){
        var bar = document.getElementById('pb' + i);
        if (bar) bar.style.background = i <= sc ? colors[sc] : 'rgba(0,0,0,.08)';
      }
    });
  }

  /* Clear error on input */
  document.querySelectorAll('.f-input').forEach(function(inp){
    inp.addEventListener('input', function(){ inp.classList.remove('has-err'); });
  });

  /* Form submit */
  var form = document.getElementById('rpForm');
  var btn  = document.getElementById('submitBtn');
  if (form && btn){
    form.addEventListener('submit', function(e){
      var p1 = document.getElementById('password');
      var p2 = document.getElementById('password_confirm');
      var ok = true;
      if (!p1.value || p1.value.length < 8){ p1.classList.add('has-err'); ok = false; }
      if (p2.value !== p1.value){ p2.classList.add('has-err'); ok = false; }
      if (!ok){ e.preventDefault(); return; }
      btn.disabled = true;
      btn.innerHTML = '<svg class="spin" xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Updating…';
    });
  }
})();
</script>
<?php require __DIR__ . "/includes/auth-mobile-footer.php"; ?>
</body>
</html>

