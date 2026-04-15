<?php
declare(strict_types=1);
// Loaded directly by requireRole() — config already included at that point
http_response_code(403);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Access Denied — GooseDock</title>
<link rel="stylesheet" href="<?= defined('APP_URL') ? APP_URL : '' ?>/assets/css/main.css">
<style>
  .err-wrap { min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 40px 20px; }
  .err-code  { font-size: 6rem; font-weight: 800; color: var(--navy); line-height: 1; }
  .err-code span { color: var(--gold); }
  .err-title { font-size: 1.5rem; color: var(--navy); margin: 12px 0 8px; }
  .err-msg   { color: var(--muted); max-width: 440px; margin-bottom: 28px; }
</style>
</head>
<body>
<div class="err-wrap">
  <div class="err-code">4<span>0</span>3</div>
  <h1 class="err-title">Access Denied</h1>
  <p class="err-msg">You don't have permission to view this page. Please log in with the correct account type.</p>
  <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/index.php" class="btn btn-primary">Back to Login</a>
</div>
</body>
</html>
