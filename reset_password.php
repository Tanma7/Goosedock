<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
if (isLoggedIn()) { redirectByRole(); }

$token = trim($_GET['token'] ?? '');
$reset = $_SESSION['pwd_reset'] ?? null;

// Validate token before showing the form
$valid = $reset && $reset['token'] === $token && strtotime($reset['expires']) >= time();
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password — GooseDock</title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/main.css">
</head>
<body class="auth-page">

<div class="auth-hero">
  <h1>Set New <span style="color:var(--gold)">Password</span></h1>
  <p>Choose a strong password for your GooseDock account.</p>
</div>

<div class="auth-body">
  <div class="auth-card" style="max-width:440px;">

    <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if (!$valid): ?>
      <div class="alert alert-danger">
        This reset link is invalid or has expired.
        <a href="forgot_password.php">Request a new one.</a>
      </div>
    <?php else: ?>
    <form method="POST" action="api/auth.php" novalidate>
      <?= csrfField() ?>
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="token"  value="<?= e($token) ?>">

      <div class="form-group">
        <label for="password">New Password</label>
        <input type="password" id="password" name="password" class="form-control"
               placeholder="Min. 8 characters" required minlength="8" autofocus>
      </div>
      <div class="form-group">
        <label for="password_confirm">Confirm New Password</label>
        <input type="password" id="password_confirm" name="password_confirm" class="form-control"
               placeholder="Re-enter new password" required>
      </div>

      <button type="submit" class="btn btn-primary btn-block">Update Password</button>
    </form>
    <?php endif; ?>

    <p class="text-center mt-2" style="font-size:.88rem;">
      <a href="index.php">Back to Login</a>
    </p>
  </div>
</div>

</body>
</html>
