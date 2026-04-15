<!-- ── Public Footer ──────────────────────────────────────── -->
<footer class="site-footer">
  <div class="footer-inner">

    <div style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:var(--space-8);margin-bottom:var(--space-8);">

      <!-- Brand column -->
      <div>
        <div style="display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-4);">
          <div style="width:32px;height:32px;background:linear-gradient(135deg,rgba(255,255,255,.2),rgba(255,255,255,.1));border:1px solid rgba(255,255,255,.2);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;color:#fff;font-family:var(--font-display);font-weight:800;font-size:var(--text-sm);">S</div>
          <span style="font-family:var(--font-display);font-weight:800;font-size:var(--text-lg);color:rgba(255,255,255,.9);">Secure<span style="color:var(--accent);">Bid</span></span>
        </div>
        <p style="font-size:var(--text-sm);line-height:1.7;color:rgba(255,255,255,.55);max-width:260px;margin-bottom:var(--space-5);">India's first anonymous security services tender &amp; bidding platform. Transparent process, protected identities.</p>
        <div style="display:flex;gap:var(--space-3);">
          <a href="#" style="width:36px;height:36px;border-radius:var(--radius-md);background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.12);display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.6);transition:all var(--transition-fast);" onmouseover="this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.background='rgba(255,255,255,.08)'">
            <i data-lucide="linkedin" style="width:16px;height:16px;"></i>
          </a>
          <a href="#" style="width:36px;height:36px;border-radius:var(--radius-md);background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.12);display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.6);transition:all var(--transition-fast);" onmouseover="this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.background='rgba(255,255,255,.08)'">
            <i data-lucide="twitter" style="width:16px;height:16px;"></i>
          </a>
          <a href="mailto:<?= ADMIN_EMAIL ?>" style="width:36px;height:36px;border-radius:var(--radius-md);background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.12);display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.6);transition:all var(--transition-fast);" onmouseover="this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.background='rgba(255,255,255,.08)'">
            <i data-lucide="mail" style="width:16px;height:16px;"></i>
          </a>
        </div>
      </div>

      <!-- Platform -->
      <div>
        <div style="font-size:var(--text-xs);font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:rgba(255,255,255,.35);margin-bottom:var(--space-4);">Platform</div>
        <div style="display:flex;flex-direction:column;gap:var(--space-3);">
          <a href="<?= APP_URL ?>/home.php#how-it-works" style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">How It Works</a>
          <a href="<?= APP_URL ?>/pricing.php"            style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Pricing &amp; Plans</a>
          <a href="<?= APP_URL ?>/home.php#features"      style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Features</a>
          <a href="<?= APP_URL ?>/home.php#faq"            style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">FAQs</a>
        </div>
      </div>

      <!-- Company -->
      <div>
        <div style="font-size:var(--text-xs);font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:rgba(255,255,255,.35);margin-bottom:var(--space-4);">Company</div>
        <div style="display:flex;flex-direction:column;gap:var(--space-3);">
          <a href="<?= APP_URL ?>/about.php"   style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">About Us</a>
          <a href="<?= APP_URL ?>/contact.php" style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Contact</a>
          <a href="#"                           style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Privacy Policy</a>
          <a href="#"                           style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Terms of Service</a>
        </div>
      </div>

      <!-- Get Started -->
      <div>
        <div style="font-size:var(--text-xs);font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:rgba(255,255,255,.35);margin-bottom:var(--space-4);">Get Started</div>
        <div style="display:flex;flex-direction:column;gap:var(--space-3);">
          <a href="<?= APP_URL ?>/register.php" style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Create Account</a>
          <a href="<?= APP_URL ?>/index.php"    style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Login</a>
          <a href="<?= APP_URL ?>/upgrade.php"  style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Upgrade to Premium</a>
          <a href="<?= APP_URL ?>/contact.php"  style="font-size:var(--text-sm);color:rgba(255,255,255,.55);transition:color var(--transition-fast);" onmouseover="this.style.color='rgba(255,255,255,.9)'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Contact Team</a>
        </div>
      </div>

    </div>

    <div class="footer-bottom">
      <p>&copy; <?= date('Y') ?> SecureBid. All rights reserved. Built by <strong style="color:rgba(255,255,255,.55);">SOLVETAA</strong></p>
      <p style="font-size:var(--text-xs);color:rgba(255,255,255,.3);">Solutions &bull; Technology &bull; Aesthetics</p>
    </div>

  </div>
</footer>

<!-- Lucide init + main.js -->
<script src="<?= APP_URL ?>/assets/js/main.js"></script>

<?php if (!empty($extraJs)): ?>
<script><?= $extraJs ?></script>
<?php endif; ?>
</body>
</html>
