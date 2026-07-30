<?php
/**
 * Minimal footer for auth/onboarding pages on mobile/tablet.
 * Hidden on desktop (≥901px).
 */
?>
<footer class="auth-mobile-footer">
  <div class="auth-foot-links">
    <a href="<?= APP_URL ?>/about.php">About</a>
    <a href="<?= APP_URL ?>/pricing.php">Pricing</a>
    <a href="<?= APP_URL ?>/contact.php">Contact</a>
    <a href="<?= APP_URL ?>/tenders.php">Tenders</a>
    <a href="<?= APP_URL ?>/vendors.php">Vendors</a>
  </div>
  <div class="auth-foot-copy">
    © <?= date('Y') ?> GooseDock · <a href="<?= APP_URL ?>/index.php">Home</a>
  </div>
</footer>
<style>
.auth-mobile-footer{display:none}
@media(max-width:900px){
  .auth-mobile-footer{
    display:flex;flex-direction:column;align-items:center;gap:10px;
    padding:18px 14px 24px;
    background:rgba(255,250,240,.6);
    border-top:1px solid rgba(0,0,0,.08);
    margin-top:30px;
    font-family:'Inter',sans-serif;
  }
  .auth-foot-links{display:flex;gap:14px;flex-wrap:wrap;justify-content:center}
  .auth-foot-links a{color:#2c6a54;font-size:.82rem;font-weight:600;text-decoration:none}
  .auth-foot-links a:hover{color:#c0654a}
  .auth-foot-copy{color:rgba(26,20,20,.55);font-size:.74rem;text-align:center}
  .auth-foot-copy a{color:#c0654a;font-weight:700;text-decoration:none}
}
</style>
