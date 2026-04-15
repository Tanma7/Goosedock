<?php
/**
 * GooseDock — Deal Status & Payment Confirmation
 * Accessible by both client and agency involved in a deal.
 * Shows: stage tracker → commission due → payment instructions → identity reveal.
 */

declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
requireRole('client,agency');
require_once __DIR__ . '/config/notif_count.php';

$db   = getDB();
$uid  = currentUserId();
$role = currentRole();

$tenderId = (int)($_GET['tender_id'] ?? 0);
if (!$tenderId) {
    setFlash('danger', 'Invalid deal link.');
    redirect($role === 'client' ? 'client/my_tenders.php' : 'agency/my_bids.php');
}

/* ── Load deal — verify current user is a party ──────────────────────────── */
$deal = $db->prepare(
    "SELECT d.*,
            t.title AS tender_title, t.city, t.state, t.value_min, t.value_max,
            t.security_type, t.num_guards,
            b.quoted_price,
            cu.name AS client_name, cu.email AS client_email, cu.phone AS client_phone,
            au.name AS agency_name_contact, au.email AS agency_email, au.phone AS agency_phone,
            c.company_name, c.contact_person, c.gst_no,
            a.agency_name, a.license_no, a.city AS agency_city
     FROM accepted_deals d
     JOIN tenders t  ON t.id  = d.tender_id
     JOIN bids b     ON b.id  = d.bid_id
     JOIN users cu   ON cu.id = d.client_id
     JOIN users au   ON au.id = d.agency_id
     JOIN clients c  ON c.user_id = d.client_id
     JOIN agencies a ON a.user_id = d.agency_id
     WHERE d.tender_id = ?
       AND (d.client_id = ? OR d.agency_id = ?)
     LIMIT 1"
);
$deal->execute([$tenderId, $uid, $uid]);
$deal = $deal->fetch();

if (!$deal) {
    setFlash('danger', 'Deal not found or you are not a party to it.');
    redirect($role === 'client' ? 'client/my_tenders.php' : 'agency/my_bids.php');
}

/* ── Commission row for this user ────────────────────────────────────────── */
$myComm = $db->prepare("SELECT * FROM commissions WHERE deal_id = ? AND payer_type = ?");
$myComm->execute([$deal['id'], $role]);
$myComm = $myComm->fetch();

/* ── Stage logic ─────────────────────────────────────────────────────────── */
$revealed      = !empty($deal['revealed_at']);
$adminApproved = (bool)$deal['admin_approved'];
$myPaid        = $role === 'client' ? (bool)$deal['client_paid'] : (bool)$deal['agency_paid'];
$otherPaid     = $role === 'client' ? (bool)$deal['agency_paid'] : (bool)$deal['client_paid'];
$bothPaid      = $deal['client_paid'] && $deal['agency_paid'];

// 1 = pending admin  2 = payment due  3 = waiting other party  4 = revealed
if (!$adminApproved) $stage = 1;
elseif (!$myPaid)    $stage = 2;
elseif (!$otherPaid) $stage = 3;
else                 $stage = 4;

$flash       = getFlash();
$isPrem      = isPremium();
$backUrl     = $role === 'client' ? APP_URL . '/client/my_tenders.php' : APP_URL . '/agency/my_bids.php';
$dashUrl     = $role === 'client' ? APP_URL . '/client/dashboard.php'  : APP_URL . '/agency/dashboard.php';
$portalLabel = $role === 'client' ? 'Client Portal' : 'Agency Portal';
$otherLabel  = $role === 'client' ? 'security agency' : 'client';

$extraCss = <<<CSS
/* ── Payment Confirmation page ───────────────────────────────── */

/* Stage tracker */
.stage-track{display:flex;align-items:flex-start;margin-bottom:28px;overflow-x:auto;padding-bottom:4px;}
.stage-step{flex:1;min-width:80px;display:flex;flex-direction:column;align-items:center;position:relative;}
.stage-step:not(:last-child)::after{content:'';position:absolute;top:18px;left:calc(50% + 18px);right:calc(-50% + 18px);height:2px;background:var(--border);z-index:0;}
.stage-step.done:not(:last-child)::after{background:var(--success);}
.stage-step.active:not(:last-child)::after{background:var(--border);}
.ss-bubble{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.85rem;font-weight:700;z-index:1;position:relative;border:2px solid var(--border);background:#fff;color:var(--muted);}
.stage-step.done  .ss-bubble{background:var(--success);border-color:var(--success);color:#fff;}
.stage-step.active .ss-bubble{background:var(--navy);border-color:var(--navy);color:#fff;box-shadow:0 0 0 4px rgba(13,45,82,.12);}
.ss-label{font-size:.68rem;font-weight:600;text-transform:uppercase;letter-spacing:.4px;color:var(--muted);margin-top:7px;text-align:center;line-height:1.3;}
.stage-step.done   .ss-label{color:var(--success);}
.stage-step.active .ss-label{color:var(--navy);}

/* Deal summary */
.deal-summary{background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:20px 24px;margin-bottom:22px;}
.ds-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;}
.ds-title{font-size:1rem;font-weight:700;color:var(--navy);}
.deal-id-chip{display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border-radius:20px;background:var(--light-bg);font-size:.75rem;font-weight:600;color:var(--muted);}
.ds-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;}
.ds-item-label{font-size:.7rem;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);margin-bottom:3px;}
.ds-item-val{font-size:.9rem;font-weight:600;color:var(--navy);}

/* Wait card */
.wait-card{background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:42px 28px;text-align:center;margin-bottom:22px;}
.wait-icon{font-size:2.8rem;margin-bottom:14px;}
.wait-card h3{font-size:1.05rem;font-weight:700;color:var(--navy);margin-bottom:6px;}
.wait-card p{font-size:.88rem;color:var(--muted);max-width:420px;margin:0 auto;}

/* Payment box */
.pay-box{background:linear-gradient(135deg,var(--navy) 0%,var(--accent) 100%);border-radius:12px;padding:28px 28px 24px;color:#fff;margin-bottom:20px;}
.pb-pretitle{font-size:.72rem;text-transform:uppercase;letter-spacing:.6px;opacity:.6;margin-bottom:4px;}
.pb-amount{font-size:2.4rem;font-weight:800;color:var(--gold);line-height:1;}
.pb-rate{font-size:.85rem;opacity:.75;margin-top:4px;margin-bottom:18px;}
.pay-methods{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-top:6px;}
.pay-method{background:rgba(255,255,255,.12);border-radius:9px;padding:14px 16px;}
.pm-icon{font-size:1.3rem;margin-bottom:6px;opacity:.9;}
.pm-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.5px;opacity:.6;margin-bottom:3px;}
.pm-val{font-size:.9rem;font-weight:600;word-break:break-all;}

.pay-steps{background:#fff;border:1.5px solid var(--border);border-radius:10px;padding:20px 22px;margin-bottom:20px;}
.ps-title{font-size:.85rem;font-weight:700;color:var(--navy);margin-bottom:14px;display:flex;align-items:center;gap:6px;}
.ps-list{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:10px;}
.ps-list li{display:flex;gap:12px;font-size:.86rem;color:var(--text);}
.ps-num{width:24px;height:24px;border-radius:50%;background:var(--navy);color:#fff;font-size:.72rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}

/* Reveal card */
.reveal-card{background:#fff;border-radius:12px;overflow:hidden;border:1.5px solid var(--border);margin-bottom:20px;}
.reveal-head{background:linear-gradient(135deg,var(--success) 0%,#155d37 100%);padding:20px 24px;color:#fff;}
.reveal-head-title{font-size:1.05rem;font-weight:700;display:flex;align-items:center;gap:8px;}
.reveal-head-sub{font-size:.83rem;opacity:.85;margin-top:4px;}
.reveal-body{padding:20px 24px;}
.contact-table{width:100%;border-collapse:collapse;}
.contact-table tr:not(:last-child) td{border-bottom:1px solid var(--border);}
.contact-table td{padding:10px 0;font-size:.9rem;vertical-align:top;}
.contact-table td:first-child{font-size:.72rem;text-transform:uppercase;letter-spacing:.4px;color:var(--muted);width:36%;padding-right:14px;}
.contact-table td:last-child{font-weight:600;color:var(--navy);}

/* Confetti strip */
.deal-complete-strip{background:linear-gradient(135deg,var(--success) 0%,#155d37 100%);border-radius:10px;padding:14px 20px;color:#fff;display:flex;align-items:center;gap:12px;margin-bottom:20px;font-size:.88rem;}
CSS;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deal Status — GooseDock</title>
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
        <a href="<?= APP_URL ?>/client/my_tenders.php" class="sidebar-link active">
          <i class="fa-solid fa-folder-open"></i> My Tenders
        </a>
      <?php else: ?>
        <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="sidebar-link">
          <i class="fa-solid fa-magnifying-glass"></i> Browse Tenders
        </a>
        <a href="<?= APP_URL ?>/agency/my_bids.php" class="sidebar-link active">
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
      <?php if (!$isPrem): ?>
        <a href="<?= APP_URL ?>/upgrade.php" class="sidebar-link link-pro">
          <i class="fa-solid fa-crown"></i> Upgrade to Premium
        </a>
      <?php endif; ?>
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
        <h1 class="topbar-title">Deal Status</h1>
        <p class="topbar-sub">Deal #<?= $deal['id'] ?> &middot; <?= e($deal['tender_title']) ?></p>
      </div>
      <a href="<?= $backUrl ?>" class="btn btn-secondary">
        <i class="fa-solid fa-arrow-left"></i> Back
      </a>
    </div>

    <div class="dash-content">

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>

      <!-- ── Stage tracker ──────────────────────────────────────────────── -->
      <div class="stage-track">
        <?php
        $stages = [
            1 => ['label' => 'Bid Accepted',       'icon' => 'fa-circle-check'],
            2 => ['label' => 'Admin Approved',      'icon' => 'fa-shield-check'],
            3 => ['label' => 'Your Payment',        'icon' => 'fa-credit-card'],
            4 => ['label' => 'Other Party Pays',    'icon' => 'fa-handshake'],
            5 => ['label' => 'Identities Revealed', 'icon' => 'fa-eye'],
        ];
        foreach ($stages as $n => $s):
          $isDone   = $revealed ? true : ($stage > $n);
          $isActive = !$revealed && ($stage === $n);
        ?>
          <div class="stage-step <?= $isDone ? 'done' : '' ?> <?= $isActive ? 'active' : '' ?>">
            <div class="ss-bubble">
              <?php if ($isDone): ?>
                <i class="fa-solid fa-check"></i>
              <?php elseif ($isActive): ?>
                <?= $n ?>
              <?php else: ?>
                <?= $n ?>
              <?php endif; ?>
            </div>
            <div class="ss-label"><?= $s['label'] ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- ── Deal summary (always shown) ───────────────────────────────── -->
      <div class="deal-summary">
        <div class="ds-head">
          <div>
            <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);margin-bottom:3px;">
              <i class="fa-solid fa-file-contract" style="margin-right:4px;"></i>Tender
            </div>
            <div class="ds-title"><?= e($deal['tender_title']) ?></div>
          </div>
          <span class="deal-id-chip">
            <i class="fa-solid fa-hashtag"></i>Deal <?= $deal['id'] ?>
          </span>
        </div>
        <div class="ds-grid">
          <div>
            <div class="ds-item-label">Location</div>
            <div class="ds-item-val">
              <i class="fa-solid fa-location-dot" style="color:var(--muted);margin-right:3px;"></i>
              <?= e($deal['city']) ?>, <?= e($deal['state']) ?>
            </div>
          </div>
          <div>
            <div class="ds-item-label">Contract Value</div>
            <div class="ds-item-val" style="color:var(--gold);font-size:1.05rem;">
              &#8377;<?= number_format((float)$deal['quoted_price']) ?>
            </div>
          </div>
          <?php if ($myComm): ?>
          <div>
            <div class="ds-item-label">Your Commission (<?= $myComm['rate_pct'] ?>%)</div>
            <div class="ds-item-val">&#8377;<?= number_format((float)$myComm['amount']) ?></div>
          </div>
          <?php endif; ?>
          <div>
            <div class="ds-item-label">Status</div>
            <div class="ds-item-val">
              <?php if ($revealed): ?>
                <span style="color:var(--success);"><i class="fa-solid fa-circle-check"></i> Deal Complete</span>
              <?php elseif ($stage === 1): ?>
                <span style="color:var(--gold);"><i class="fa-solid fa-clock"></i> Awaiting Approval</span>
              <?php elseif ($stage === 2): ?>
                <span style="color:var(--accent);"><i class="fa-solid fa-credit-card"></i> Payment Due</span>
              <?php else: ?>
                <span style="color:var(--accent);"><i class="fa-solid fa-hourglass-half"></i> Waiting Other Party</span>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($revealed): ?>
          <div>
            <div class="ds-item-label">Revealed On</div>
            <div class="ds-item-val" style="color:var(--success);">
              <?= date('d M Y', strtotime($deal['revealed_at'])) ?>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- ═══════════════════════════════════════════════════════════════ -->
      <?php if ($stage === 1): ?>
      <!-- ── STAGE 1: Awaiting admin approval ───────────────────────── -->
      <div class="wait-card">
        <div class="wait-icon" style="color:var(--gold);">
          <i class="fa-solid fa-clock-rotate-left"></i>
        </div>
        <h3>Awaiting Admin Approval</h3>
        <p>The GooseDock team is reviewing this deal. You'll receive an email with commission payment
           instructions once approved — typically within 24 hours.</p>
      </div>
      <div class="alert" style="background:#fef3c7;border-color:#f59e0b;color:#92400e;display:flex;gap:10px;align-items:flex-start;">
        <i class="fa-solid fa-lightbulb fa-lg" style="margin-top:1px;flex-shrink:0;"></i>
        <div>
          <strong>While you wait —</strong> prepare your bank details or UPI for a quick payment once admin approves.
          Commission is <?= COMMISSION_PREMIUM_PCT ?>% (Premium) or <?= COMMISSION_NORMAL_PCT ?>% (Normal plan) of the contract value.
        </div>
      </div>

      <?php elseif ($stage === 2): ?>
      <!-- ── STAGE 2: Commission payment due ────────────────────────── -->
      <div class="pay-box">
        <div class="pb-pretitle"><i class="fa-solid fa-indian-rupee-sign" style="margin-right:4px;"></i>Your Commission Due</div>
        <?php if ($myComm): ?>
          <div class="pb-amount">&#8377;<?= number_format((float)$myComm['amount']) ?></div>
          <div class="pb-rate">
            <?= $myComm['rate_pct'] ?>% of contract value &nbsp;·&nbsp; &#8377;<?= number_format((float)$deal['quoted_price']) ?>
          </div>
        <?php endif; ?>
        <p style="font-size:.86rem;opacity:.82;margin-bottom:16px;">
          Pay your commission using any method below, then send the payment screenshot to us.
          Identity reveal happens automatically once both parties have paid.
        </p>
        <div class="pay-methods">
          <div class="pay-method">
            <div class="pm-icon"><i class="fa-solid fa-mobile-screen"></i></div>
            <div class="pm-label">UPI</div>
            <div class="pm-val"><?= e(ADMIN_UPI) ?></div>
          </div>
          <div class="pay-method">
            <div class="pm-icon"><i class="fa-brands fa-whatsapp"></i></div>
            <div class="pm-label">WhatsApp</div>
            <div class="pm-val"><?= e(ADMIN_WHATSAPP) ?></div>
          </div>
          <div class="pay-method">
            <div class="pm-icon"><i class="fa-solid fa-envelope"></i></div>
            <div class="pm-label">Email</div>
            <div class="pm-val"><?= e(ADMIN_EMAIL) ?></div>
          </div>
        </div>
      </div>

      <div class="pay-steps">
        <div class="ps-title">
          <i class="fa-solid fa-list-ol" style="color:var(--accent);"></i> How to Pay
        </div>
        <ol class="ps-list">
          <li>
            <span class="ps-num">1</span>
            <span>Transfer <strong>&#8377;<?= $myComm ? number_format((float)$myComm['amount']) : '—' ?></strong> via UPI to <strong><?= e(ADMIN_UPI) ?></strong> or bank transfer.</span>
          </li>
          <li>
            <span class="ps-num">2</span>
            <span>Take a screenshot or save the transaction ID.</span>
          </li>
          <li>
            <span class="ps-num">3</span>
            <span>Send it to <strong><?= e(ADMIN_WHATSAPP) ?></strong> (WhatsApp) or <strong><?= e(ADMIN_EMAIL) ?></strong> with Deal # <strong>#<?= $deal['id'] ?></strong>.</span>
          </li>
          <li>
            <span class="ps-num">4</span>
            <span>Team will confirm within a few hours and mark your payment — identities are revealed once both sides pay.</span>
          </li>
        </ol>
      </div>

      <?php elseif ($stage === 3): ?>
      <!-- ── STAGE 3: Your payment confirmed, waiting for other party ── -->
      <div class="alert alert-success" style="display:flex;align-items:flex-start;gap:10px;">
        <i class="fa-solid fa-circle-check fa-lg" style="margin-top:1px;flex-shrink:0;"></i>
        <div>
          <strong>Your payment has been confirmed!</strong><br>
          Now waiting for the <?= $otherLabel ?> to complete their commission payment.
          Identities will be revealed automatically once both payments are received.
        </div>
      </div>
      <div class="wait-card">
        <div class="wait-icon" style="color:var(--accent);">
          <i class="fa-solid fa-hourglass-half"></i>
        </div>
        <h3>Waiting for the <?= ucfirst($otherLabel) ?></h3>
        <p>The <?= $otherLabel ?> has been notified and is arranging their commission payment.
           You'll receive an email the moment both commissions are confirmed and identities are revealed.</p>
      </div>

      <?php else: ?>
      <!-- ── STAGE 4: Both paid — identities revealed ────────────────── -->
      <div class="deal-complete-strip">
        <i class="fa-solid fa-party-horn fa-lg" style="flex-shrink:0;"></i>
        <div>
          <strong>Deal Complete!</strong>
          Both commissions paid and identities revealed on <?= date('d M Y', strtotime($deal['revealed_at'])) ?>.
          Your contract now proceeds directly between both parties.
        </div>
      </div>

      <?php if ($role === 'client'): ?>
        <div class="reveal-card">
          <div class="reveal-head">
            <div class="reveal-head-title">
              <i class="fa-solid fa-building-shield"></i> Your Security Agency — Contact Details
            </div>
            <div class="reveal-head-sub">
              You may now contact your agency directly to finalise the contract.
            </div>
          </div>
          <div class="reveal-body">
            <table class="contact-table">
              <tr>
                <td>Agency Name</td>
                <td><?= e($deal['agency_name']) ?></td>
              </tr>
              <tr>
                <td>Contact Person</td>
                <td><?= e($deal['agency_name_contact']) ?></td>
              </tr>
              <tr>
                <td>Email</td>
                <td><a href="mailto:<?= e($deal['agency_email']) ?>" style="color:var(--accent);"><?= e($deal['agency_email']) ?></a></td>
              </tr>
              <tr>
                <td>Phone</td>
                <td><a href="tel:<?= e($deal['agency_phone']) ?>" style="color:var(--accent);"><?= e($deal['agency_phone']) ?></a></td>
              </tr>
              <tr>
                <td>City</td>
                <td><?= e($deal['agency_city']) ?></td>
              </tr>
              <tr>
                <td>PSARA License</td>
                <td><?= e($deal['license_no']) ?></td>
              </tr>
            </table>
          </div>
        </div>

      <?php else: ?>
        <div class="reveal-card">
          <div class="reveal-head">
            <div class="reveal-head-title">
              <i class="fa-solid fa-building"></i> Your Client — Contact Details
            </div>
            <div class="reveal-head-sub">
              You may now contact your client directly to finalise the contract.
            </div>
          </div>
          <div class="reveal-body">
            <table class="contact-table">
              <tr>
                <td>Company</td>
                <td><?= e($deal['company_name']) ?></td>
              </tr>
              <tr>
                <td>Contact Person</td>
                <td><?= e($deal['contact_person']) ?></td>
              </tr>
              <tr>
                <td>Email</td>
                <td><a href="mailto:<?= e($deal['client_email']) ?>" style="color:var(--accent);"><?= e($deal['client_email']) ?></a></td>
              </tr>
              <tr>
                <td>Phone</td>
                <td><a href="tel:<?= e($deal['client_phone']) ?>" style="color:var(--accent);"><?= e($deal['client_phone']) ?></a></td>
              </tr>
              <tr>
                <td>GST No.</td>
                <td><?= e($deal['gst_no'] ?: '—') ?></td>
              </tr>
            </table>
          </div>
        </div>
      <?php endif; ?>

      <?php endif; ?>

    </div><!-- /dash-content -->
  </div><!-- /dash-main -->
</div><!-- /dash-layout -->
</body>
</html>
