<?php
declare(strict_types=1);
// Loaded directly by requireRole() — config already included at that point.
// Guard handles the case where Apache serves this as an ErrorDocument instead.
if (!defined('APP_URL')) {
    require_once __DIR__ . '/../config/config.php';
}
http_response_code(403);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-HWFFJTL281"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', 'G-HWFFJTL281');
</script>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Access Denied — GooseDock</title>
<link rel="icon" type="image/png" href="<?= defined('APP_URL') ? APP_URL : '' ?>/assets/img/logo.png">
<link rel="apple-touch-icon" sizes="180x180" href="<?= defined('APP_URL') ? APP_URL : '' ?>/assets/img/logo.png">
<link rel="stylesheet" href="<?= defined('APP_URL') ? APP_URL : '' ?>/assets/css/main.css">
<link rel="stylesheet" href="<?= defined('APP_URL') ? APP_URL : '' ?>/assets/css/responsive.css">
<style>
  .err-wrap { min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 40px 20px; }
  .err-code  { font-size: 6rem; font-weight: 800; color: var(--navy); line-height: 1; }
  .err-code span { color: var(--gold); }
  .err-title { font-size: 1.5rem; color: var(--navy); margin: 12px 0 8px; }
  .err-msg   { color: var(--muted); max-width: 440px; margin-bottom: 28px; }
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/preloader.php'; ?>
<div class="err-wrap">
  <div class="err-code">4<span>0</span>3</div>
  <h1 class="err-title">Access Denied</h1>
  <p class="err-msg">You don't have permission to view this page. Please log in with the correct account type.</p>
  <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/index.php" class="btn btn-primary">Back to Login</a>
</div>
</body>
</html>
