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
<title>Forgot Password — GooseDock</title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/main.css">
</head>
<body class="auth-page">

<div class="auth-hero">
  <h1>Forgot <span style="color:var(--gold)">Password?</span></h1>
  <p>Enter your registered email and we'll send you a reset link.</p>
</div>

<div class="auth-body">
  <div class="auth-card" style="max-width:440px;">

    <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <form method="POST" action="api/auth.php" novalidate>
      <?= csrfField() ?>
      <input type="hidden" name="action" value="forgot_password">

      <div class="form-group">
        <label for="email">Email Address</label>
        <input type="email" id="email" name="email" class="form-control"
               placeholder="you@company.com" required autofocus>
      </div>

      <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
    </form>

    <p class="text-center mt-2" style="font-size:.88rem;">
      Remembered it? <a href="index.php">Log In</a>
    </p>
  </div>
</div>

</body>
</html>
