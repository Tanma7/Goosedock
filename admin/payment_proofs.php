<?php
/**
 * DEPRECATED — Payment Proofs page is no longer part of the platform flow.
 *
 * New flow: post tender → bid → bid accepted = LAST step on platform.
 * After bid acceptance, the GooseDock team contacts both parties offline,
 * arranges the meeting, and handles payment manually. No platform-side
 * commission proofs to verify anymore.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin');

$flash     = getFlash();
$activeNav = 'dashboard';
$dashUrl   = APP_URL . '/admin/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="refresh" content="6;url=<?= e($dashUrl) ?>">
  <title>Payment Proofs (Deprecated) — GooseDock Admin</title>
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Admin Console</div>
          <h1 class="gd-topbar-title">Payment Proofs <span class="gd-topbar-accent">/</span> <em>Deprecated</em></h1>
        </div>
      </div>
    </header>

    <div class="page-content">
      <div class="ad-deprecated">
        <div class="ad-dep-icon">
          <svg viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <defs>
              <linearGradient id="adPp-g" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#4ea888"/>
                <stop offset="55%" stop-color="#2c6a54"/>
                <stop offset="100%" stop-color="#13322a"/>
              </linearGradient>
            </defs>
            <ellipse cx="16" cy="28" rx="7" ry=".7" fill="rgba(0,0,0,.22)"/>
            <path d="M16 3 L26 6.2 V14.5 c0 6.5-4.5 10.5-10 12.5-5.5-2-10-6-10-12.5 V6.2 z" fill="url(#adPp-g)" stroke="#0a1f18" stroke-width=".5"/>
            <path d="M10.5 15.5 L14.5 19.5 L21.5 12.5" fill="none" stroke="#FFD79E" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </div>
        <div class="ad-dep-eyebrow">Workflow Update</div>
        <h2 class="ad-dep-title">Payment Proofs is no longer needed</h2>
        <p class="ad-dep-body">
          The platform's job ends at <strong>bid acceptance</strong>. From that point on, the GooseDock team
          contacts both parties offline, sets up the introduction, and handles payment manually — there are
          no platform-side commission proofs to verify anymore.
        </p>

        <div class="ad-dep-flow">
          <div class="ad-dep-step">
            <div class="ad-dep-step-num">1</div>
            <div class="ad-dep-step-lbl">Client Posts Tender</div>
          </div>
          <span class="ad-dep-step-sep">→</span>
          <div class="ad-dep-step">
            <div class="ad-dep-step-num">2</div>
            <div class="ad-dep-step-lbl">Agency Submits Bid</div>
          </div>
          <span class="ad-dep-step-sep">→</span>
          <div class="ad-dep-step ad-dep-step-final">
            <div class="ad-dep-step-num">3</div>
            <div class="ad-dep-step-lbl">Client Accepts Bid<br><span class="ad-dep-step-sub">Platform done — team takes over</span></div>
          </div>
        </div>

        <a href="<?= e($dashUrl) ?>" class="ad-dep-cta">
          <i data-lucide="arrow-left" style="width:14px;height:14px;"></i>
          Back to Dashboard
        </a>
        <p class="ad-dep-hint">Redirecting automatically in a few seconds…</p>
      </div>
    </div>
  </div>
</div>

<style>
  .ad-deprecated{
    max-width:680px;margin:30px auto;
    background:#fff;
    border:1px solid rgba(26,20,20,.1);
    border-left:3px solid #c0654a;
    padding:40px 36px;
    text-align:center;
    box-shadow:0 4px 14px rgba(44,106,84,.08);
  }
  .ad-dep-icon{
    width:72px;height:72px;
    background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border-bottom:3px solid #c0654a;
    display:inline-flex;align-items:center;justify-content:center;
    margin-bottom:18px;
    box-shadow:0 6px 14px rgba(44,106,84,.2);
  }
  .ad-dep-icon svg{width:42px;height:42px;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25))}
  .ad-dep-eyebrow{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.62rem;font-weight:900;letter-spacing:1.6px;text-transform:uppercase;
    color:#c0654a;margin-bottom:8px;
  }
  .ad-dep-title{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:1.5rem;font-weight:900;color:#1a1414;
    letter-spacing:-.5px;margin:0 0 12px;
  }
  .ad-dep-body{
    font-family:'Inter',sans-serif;
    font-size:.92rem;color:rgba(26,20,20,.7);
    line-height:1.65;max-width:520px;margin:0 auto 26px;
  }
  .ad-dep-body strong{color:#2c6a54;font-weight:700}

  .ad-dep-flow{
    display:flex;align-items:center;justify-content:center;gap:14px;
    flex-wrap:wrap;
    padding:20px 16px;margin-bottom:24px;
    background:rgba(44,106,84,.04);
    border:1px solid rgba(44,106,84,.15);
  }
  .ad-dep-step{
    display:flex;flex-direction:column;align-items:center;gap:8px;
    min-width:120px;
  }
  .ad-dep-step-num{
    width:36px;height:36px;border-radius:50%;
    background:linear-gradient(180deg,#c0654a 0%,#a14e36 100%);
    color:#FAF9F5;
    display:flex;align-items:center;justify-content:center;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.95rem;font-weight:900;
    border:1px solid #8a3d27;
    box-shadow:0 3px 8px rgba(192,101,74,.3);
  }
  .ad-dep-step-final .ad-dep-step-num{
    background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border-color:#1f5742;
    box-shadow:0 3px 8px rgba(44,106,84,.3);
  }
  .ad-dep-step-lbl{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.7rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;
    color:#1a1414;
  }
  .ad-dep-step-sub{
    display:block;margin-top:4px;
    font-size:.58rem;font-weight:600;letter-spacing:.3px;text-transform:none;
    color:#c0654a;
  }
  .ad-dep-step-sep{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:1.2rem;font-weight:900;color:rgba(26,20,20,.25);
  }

  .ad-dep-cta{
    display:inline-flex;align-items:center;gap:7px;
    padding:11px 22px;
    background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    color:#FAF9F5;
    border:1px solid #1f5742;
    border-bottom:3px solid #c0654a;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.72rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
    text-decoration:none;
    transition:transform .15s,box-shadow .15s;
    box-shadow:0 4px 10px rgba(44,106,84,.25);
  }
  .ad-dep-cta:hover{ transform:translateY(-1px); box-shadow:0 6px 14px rgba(44,106,84,.4); color:#FAF9F5; }

  .ad-dep-hint{
    font-family:'Inter',sans-serif;
    font-size:.74rem;color:rgba(26,20,20,.45);
    font-style:italic;
    margin-top:14px;
  }

  @media(max-width:560px){
    .ad-deprecated{padding:28px 20px;margin:18px}
    .ad-dep-title{font-size:1.2rem}
    .ad-dep-flow{padding:16px 10px;gap:10px}
    .ad-dep-step{min-width:90px}
    .ad-dep-step-sep{display:none}
  }
</style>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>
