<?php
/**
 * GooseDock — Premium Upgrade Request Page
 * Accessible by both client and agency users.
 */

declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
requireRole('client,agency');
require_once __DIR__ . '/config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$role   = currentRole();
$isPrem = isPremium();

/* ── Existing upgrade request ────────────────────────────────────────────── */
$existing = $db->prepare(
    "SELECT * FROM upgrade_requests WHERE user_id = ? ORDER BY created_at DESC LIMIT 1"
);
$existing->execute([$uid]);
$existing = $existing->fetch();

$pendingRequest  = $existing && $existing['status'] === 'pending';
$rejectedRequest = $existing && $existing['status'] === 'rejected';

$flash       = getFlash();
$isPrem      = isPremium();
$dashUrl     = $role === 'client' ? APP_URL . '/client/dashboard.php' : APP_URL . '/agency/dashboard.php';
$portalLabel = $role === 'client' ? 'Client Portal' : 'Agency Portal';

$extraCss = <<<CSS
/* ── Upgrade page ────────────────────────────────────────────── */

/* Benefit strip */
.benefit-strip{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:28px;}
.benefit-tile{background:#fff;border:1.5px solid var(--border);border-radius:10px;padding:16px 14px;text-align:center;}
.bt-icon{font-size:1.5rem;color:var(--gold);margin-bottom:6px;}
.bt-val{font-size:1.1rem;font-weight:800;color:var(--navy);margin-bottom:2px;}
.bt-label{font-size:.74rem;color:var(--muted);}

/* Plan cards */
.plan-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:26px;}
@media(max-width:640px){.plan-grid{grid-template-columns:1fr;}}
.plan-card{background:#fff;border:2px solid var(--border);border-radius:12px;padding:28px 22px;position:relative;}
.plan-card.plan-current{border-color:var(--navy);}
.plan-card.plan-premium{border-color:var(--gold);box-shadow:0 4px 24px rgba(232,160,32,.18);}
.plan-pill{position:absolute;top:-13px;left:50%;transform:translateX(-50%);padding:3px 16px;border-radius:20px;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;white-space:nowrap;}
.pp-current{background:var(--navy);color:#fff;}
.pp-premium{background:var(--gold);color:var(--navy);}
.plan-name{font-size:1.15rem;font-weight:700;color:var(--navy);margin-bottom:2px;}
.plan-price{font-size:1.9rem;font-weight:800;color:var(--gold);margin:6px 0 18px;}
.plan-price small{font-size:.82rem;font-weight:400;color:var(--muted);}
.feat-list{list-style:none;padding:0;margin:0;}
.feat-list li{display:flex;align-items:flex-start;gap:9px;padding:8px 0;border-bottom:1px solid var(--border);font-size:.86rem;color:var(--text);}
.feat-list li:last-child{border-bottom:none;}
.fi-yes{color:var(--success);flex-shrink:0;font-size:.9rem;}
.fi-no{color:var(--danger);flex-shrink:0;font-size:.9rem;}

/* How it works */
.how-card{background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:22px 24px;margin-bottom:24px;}
.how-title{font-size:.85rem;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.5px;margin-bottom:18px;display:flex;align-items:center;gap:7px;}
.how-steps{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;}
.how-step{text-align:center;}
.hs-bubble{width:40px;height:40px;border-radius:50%;background:var(--navy);color:#fff;font-weight:700;font-size:.9rem;display:inline-flex;align-items:center;justify-content:center;margin-bottom:8px;}
.hs-text{font-size:.8rem;color:var(--muted);line-height:1.45;}

/* Pending box */
.pending-card{background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:40px 28px;text-align:center;margin-bottom:22px;}
.pending-icon{font-size:2.6rem;color:var(--gold);margin-bottom:12px;}
.pending-card h3{font-size:1.05rem;font-weight:700;color:var(--navy);margin-bottom:8px;}
.pending-card p{font-size:.88rem;color:var(--muted);max-width:380px;margin:0 auto;}

/* Request form card */
.request-card{background:linear-gradient(135deg,var(--navy) 0%,var(--accent) 100%);border-radius:12px;padding:30px 28px;color:#fff;margin-bottom:22px;}
.request-card h2{font-size:1.2rem;font-weight:700;margin-bottom:6px;display:flex;align-items:center;gap:9px;}
.request-card .rc-sub{font-size:.86rem;opacity:.8;margin-bottom:22px;}
.rc-field{margin-bottom:16px;}
.rc-label{display:block;font-size:.82rem;color:rgba(255,255,255,.75);margin-bottom:6px;}
.rc-input{width:100%;padding:10px 14px;border-radius:8px;border:1.5px solid rgba(255,255,255,.2);background:rgba(255,255,255,.12);color:#fff;font-size:.9rem;box-sizing:border-box;}
.rc-input::placeholder{color:rgba(255,255,255,.4);}
.rc-input:focus{outline:none;border-color:rgba(255,255,255,.5);background:rgba(255,255,255,.18);}
.rc-input:disabled{opacity:.55;cursor:not-allowed;}
textarea.rc-input{resize:vertical;min-height:90px;}

/* Already premium */
.prem-active-card{background:linear-gradient(135deg,#065f3a 0%,#1a7f4b 100%);border-radius:12px;padding:40px 28px;text-align:center;color:#fff;margin-bottom:22px;}
.pa-icon{font-size:3rem;margin-bottom:12px;color:var(--gold);}
.pa-card h2{font-size:1.35rem;font-weight:700;margin-bottom:6px;}
.pa-card p{opacity:.85;font-size:.9rem;}
.prem-perks{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-top:20px;}
.prem-perk{background:rgba(255,255,255,.12);border-radius:8px;padding:12px 14px;font-size:.82rem;display:flex;align-items:center;gap:7px;}
CSS;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Upgrade to Premium — GooseDock</title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
      integrity="sha512-Avb2QiuDEEvB4bZJYdft2mNjVShBftLdPG8FJ0V7irTLQ8Uo0qcPxh4Plh7eqjn2nqE5H6SKx5G5G6G5G6G5A=="
      crossorigin="anonymous" referrerpolicy="no-referrer">
<style><?= $extraCss ?></style>
</head>
<body>
<div class="dash-layout">

  <!-- ── Sidebar ────────────────────────────────────────────────────────── -->
  <aside class="dash-sidebar">
    <div class="sidebar-brand">
      <span class="sb-logo"><i class="fa-solid fa-shield-halved"></i></span>
      <div>
        <div class="sb-name">GooseDock</div>
        <div class="sb-role"><?= $portalLabel ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="sidebar-section">Menu</div>
      <a href="<?= $dashUrl ?>" class="sidebar-link">
        <i class="fa-solid fa-gauge-high"></i> Dashboard
      </a>
      <?php if ($role === 'client'): ?>
        <a href="<?= APP_URL ?>/client/post_tender.php" class="sidebar-link">
          <i class="fa-solid fa-plus"></i> Post a Tender
        </a>
        <a href="<?= APP_URL ?>/client/my_tenders.php" class="sidebar-link">
          <i class="fa-solid fa-folder-open"></i> My Tenders
        </a>
      <?php else: ?>
        <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="sidebar-link">
          <i class="fa-solid fa-magnifying-glass"></i> Browse Tenders
        </a>
        <a href="<?= APP_URL ?>/agency/my_bids.php" class="sidebar-link">
          <i class="fa-solid fa-file-invoice"></i> My Bids
        </a>
      <?php endif; ?>

      <div class="sidebar-section">Account</div>
      <a href="<?= APP_URL ?>/notifications.php" class="sidebar-link">
        <i class="fa-solid fa-bell"></i> Notifications
        <?php if ($notifCount > 0): ?>
          <span class="link-badge"><?= $notifCount ?></span>
        <?php endif; ?>
      </a>
      <a href="<?= APP_URL ?>/upgrade.php" class="sidebar-link active <?= $isPrem ? '' : 'link-pro' ?>">
        <i class="fa-solid fa-crown"></i>
        <?= $isPrem ? 'Premium Active' : 'Upgrade to Premium' ?>
      </a>
    </nav>

    <div class="sidebar-foot">
      <form method="POST" action="<?= APP_URL ?>/api/auth.php">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="sidebar-logout">
          <i class="fa-solid fa-right-from-bracket"></i> Logout
        </button>
      </form>
    </div>
  </aside>

  <!-- ── Main ───────────────────────────────────────────────────────────── -->
  <div class="dash-main">
    <div class="dash-topbar">
      <div>
        <h1 class="topbar-title">
          <?= $isPrem ? 'Premium Active' : 'Upgrade to Premium' ?>
        </h1>
        <p class="topbar-sub">
          <?= $isPrem ? 'You\'re on the best plan.' : 'Unlock unlimited access and save 50% on commissions.' ?>
        </p>
      </div>
    </div>

    <div class="dash-content">

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>

      <!-- ═══════════════ Already Premium ════════════════════════════════ -->
      <?php if ($isPrem): ?>

      <div class="prem-active-card pa-card">
        <div class="pa-icon"><i class="fa-solid fa-crown"></i></div>
        <h2>You're on Premium!</h2>
        <p>You enjoy unlimited access, reduced commission rates, and full analytics — on both portals.</p>
        <div class="prem-perks">
          <div class="prem-perk"><i class="fa-solid fa-infinity" style="color:var(--gold);"></i> Unlimited <?= $role === 'client' ? 'tenders' : 'bids' ?></div>
          <div class="prem-perk"><i class="fa-solid fa-percent" style="color:var(--gold);"></i> 1% commission rate</div>
          <div class="prem-perk"><i class="fa-solid fa-bolt" style="color:var(--gold);"></i> High-ticket access</div>
          <div class="prem-perk"><i class="fa-solid fa-chart-line" style="color:var(--gold);"></i> Full analytics</div>
          <div class="prem-perk"><i class="fa-solid fa-arrow-up-right-dots" style="color:var(--gold);"></i> Priority listing</div>
        </div>
      </div>
      <div style="text-align:center;">
        <a href="<?= $dashUrl ?>" class="btn btn-primary">
          <i class="fa-solid fa-gauge-high"></i> Go to Dashboard
        </a>
      </div>

      <!-- ═══════════════ Free Plan ══════════════════════════════════════ -->
      <?php else: ?>

      <!-- Benefit tiles -->
      <div class="benefit-strip">
        <div class="benefit-tile">
          <div class="bt-icon"><i class="fa-solid fa-infinity"></i></div>
          <div class="bt-val">Unlimited</div>
          <div class="bt-label"><?= $role === 'client' ? 'Tenders / month' : 'Bids / month' ?></div>
        </div>
        <div class="benefit-tile">
          <div class="bt-icon"><i class="fa-solid fa-percent"></i></div>
          <div class="bt-val">1% Only</div>
          <div class="bt-label">Commission per deal</div>
        </div>
        <div class="benefit-tile">
          <div class="bt-icon"><i class="fa-solid fa-bolt"></i></div>
          <div class="bt-val">₹10L+</div>
          <div class="bt-label">High-ticket tender access</div>
        </div>
        <div class="benefit-tile">
          <div class="bt-icon"><i class="fa-solid fa-arrow-up-right-dots"></i></div>
          <div class="bt-val">Priority</div>
          <div class="bt-label">Listing & visibility</div>
        </div>
      </div>

      <!-- Plan comparison -->
      <div class="plan-grid">

        <!-- Normal (current) -->
        <div class="plan-card plan-current">
          <span class="plan-pill pp-current">Your Current Plan</span>
          <div class="plan-name">Normal</div>
          <div class="plan-price">Free <small>/ month</small></div>
          <ul class="feat-list">
            <?php if ($role === 'client'): ?>
              <li><i class="fa-solid fa-check fi-yes"></i> <?= NORMAL_TENDER_LIMIT ?> tenders per month</li>
            <?php else: ?>
              <li><i class="fa-solid fa-check fi-yes"></i> <?= NORMAL_BID_LIMIT ?> bids per month</li>
            <?php endif; ?>
            <li><i class="fa-solid fa-xmark fi-no"></i> No high-ticket tender access</li>
            <li><i class="fa-solid fa-xmark fi-no"></i> 2% commission per deal</li>
            <li><i class="fa-solid fa-xmark fi-no"></i> No priority listing</li>
            <li><i class="fa-solid fa-xmark fi-no"></i> Limited analytics only</li>
          </ul>
        </div>

        <!-- Premium -->
        <div class="plan-card plan-premium">
          <span class="plan-pill pp-premium"><i class="fa-solid fa-crown"></i> Premium</span>
          <div class="plan-name" style="color:var(--gold);">Premium</div>
          <div class="plan-price">Contact Team <small>for pricing</small></div>
          <ul class="feat-list">
            <?php if ($role === 'client'): ?>
              <li><i class="fa-solid fa-check fi-yes"></i> <strong>Unlimited</strong> tenders per month</li>
            <?php else: ?>
              <li><i class="fa-solid fa-check fi-yes"></i> <strong>Unlimited</strong> bids per month</li>
            <?php endif; ?>
            <li><i class="fa-solid fa-check fi-yes"></i> Full high-ticket tender access (₹10L+)</li>
            <li><i class="fa-solid fa-check fi-yes"></i> <strong>1% commission</strong> — save 50% per deal</li>
            <li><i class="fa-solid fa-check fi-yes"></i> Priority listing &amp; visibility</li>
            <li><i class="fa-solid fa-check fi-yes"></i> Full analytics dashboard</li>
          </ul>
        </div>
      </div>

      <!-- How it works -->
      <div class="how-card">
        <div class="how-title">
          <i class="fa-solid fa-list-ol" style="color:var(--accent);"></i> How to Upgrade
        </div>
        <div class="how-steps">
          <div class="how-step">
            <div class="hs-bubble">1</div>
            <div class="hs-text">Submit a request below — takes 30 seconds</div>
          </div>
          <div class="how-step">
            <div class="hs-bubble">2</div>
            <div class="hs-text">Team contacts you with pricing &amp; payment details within 24h</div>
          </div>
          <div class="how-step">
            <div class="hs-bubble">3</div>
            <div class="hs-text">Pay via UPI or bank transfer to GooseDock</div>
          </div>
          <div class="how-step">
            <div class="hs-bubble">4</div>
            <div class="hs-text">Premium activated on your account instantly</div>
          </div>
        </div>
      </div>

      <!-- ── Pending state ── -->
      <?php if ($pendingRequest): ?>

        <div class="pending-card">
          <div class="pending-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
          <h3>Request Submitted</h3>
          <p>
            Your upgrade request was received on
            <strong><?= date('d M Y', strtotime($existing['created_at'])) ?></strong>.<br>
            Team will contact you at <strong><?= e($user['email']) ?></strong> with payment details shortly.
          </p>
        </div>
        <div style="text-align:center;margin-bottom:10px;">
          <a href="<?= $dashUrl ?>" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
          </a>
        </div>

      <?php else: ?>

        <!-- Rejected notice -->
        <?php if ($rejectedRequest): ?>
          <div class="alert" style="background:#fef3c7;border-color:#f59e0b;color:#92400e;display:flex;gap:10px;align-items:center;">
            <i class="fa-solid fa-triangle-exclamation fa-lg" style="flex-shrink:0;"></i>
            Your previous upgrade request was not approved. You may submit a new request below.
          </div>
        <?php endif; ?>

        <!-- Request form -->
        <div class="request-card">
          <h2><i class="fa-solid fa-crown"></i> Request Premium Upgrade</h2>
          <p class="rc-sub">
            Fill in the short form below. The GooseDock team will reach out within 24 hours with pricing and payment instructions.
          </p>

          <form method="POST" action="<?= APP_URL ?>/api/payments.php" novalidate id="upgradeForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="request_upgrade">

            <div class="rc-field">
              <label class="rc-label">Your Account</label>
              <input type="text" class="rc-input" disabled
                     value="<?= e($user['name']) ?> — <?= e($user['email']) ?>">
            </div>

            <div class="rc-field">
              <label class="rc-label">
                Message to Team
                <span style="opacity:.55;"> — optional</span>
              </label>
              <textarea name="notes" class="rc-input"
                        placeholder="Questions about pricing, preferred contact time, business details…"></textarea>
            </div>

            <button type="submit" class="btn btn-gold" id="upgradeBtn"
                    style="font-size:.95rem;padding:12px 30px;margin-top:4px;">
              <i class="fa-solid fa-paper-plane"></i> Submit Upgrade Request
            </button>
          </form>
        </div>

      <?php endif; ?>
      <?php endif; ?>

    </div><!-- /dash-content -->
  </div><!-- /dash-main -->
</div><!-- /dash-layout -->

<script>
document.getElementById('upgradeForm') && document.getElementById('upgradeForm').addEventListener('submit', function () {
  var btn = document.getElementById('upgradeBtn');
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting…';
  btn.disabled = true;
});
</script>
</body>
</html>
