<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin');

$db = getDB();

function triggerReveal(int $dealId, array $deal, PDO $db): void {
    $db->prepare("UPDATE accepted_deals SET revealed_at=NOW() WHERE id=?")->execute([$dealId]);
    $client = $db->prepare("SELECT u.*,c.company_name,c.contact_person,c.gst_no FROM users u JOIN clients c ON c.user_id=u.id WHERE u.id=?");
    $client->execute([$deal['client_id']]); $client = $client->fetch();
    $agency = $db->prepare("SELECT u.*,a.agency_name,a.license_no,a.city FROM users u JOIN agencies a ON a.user_id=u.id WHERE u.id=?");
    $agency->execute([$deal['agency_id']]); $agency = $agency->fetch();
    $link = APP_URL . '/payment_confirmation.php?tender_id=' . $deal['tender_id'];
    $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,'Identity revealed! Contact details for your deal are now available.','identity_revealed',?)")->execute([$deal['client_id'], $link]);
    $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,'Identity revealed! Contact details for your deal are now available.','identity_revealed',?)")->execute([$deal['agency_id'], $link]);
    $esc = fn(string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    sendMail($client['email'], 'Identity Revealed — Meet Your Security Agency!',
        "<p>Hi {$esc($client['name'])}, both commissions have been received.</p>
         <table><tr><td>Agency</td><td><strong>{$esc($agency['agency_name'])}</strong></td></tr>
         <tr><td>Contact</td><td>{$esc($agency['name'])}</td></tr>
         <tr><td>Email</td><td>{$esc($agency['email'])}</td></tr>
         <tr><td>Phone</td><td>{$esc($agency['phone'])}</td></tr>
         <tr><td>PSARA</td><td>{$esc($agency['license_no'])}</td></tr></table>"
    );
    sendMail($agency['email'], 'Identity Revealed — Meet Your Client!',
        "<p>Hi {$esc($agency['name'])}, both commissions have been received.</p>
         <table><tr><td>Company</td><td><strong>{$esc($client['company_name'])}</strong></td></tr>
         <tr><td>Contact</td><td>{$esc($client['contact_person'])}</td></tr>
         <tr><td>Email</td><td>{$esc($client['email'])}</td></tr>
         <tr><td>Phone</td><td>{$esc($client['phone'])}</td></tr>
         <tr><td>GST</td><td>{$esc($client['gst_no'])}</td></tr></table>"
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $dealId = (int)($_POST['deal_id'] ?? 0);

    if ($dealId) {
        $deal = $db->prepare("SELECT d.*,t.title,t.client_id,b.quoted_price,b.agency_id FROM accepted_deals d JOIN tenders t ON t.id=d.tender_id JOIN bids b ON b.id=d.bid_id WHERE d.id=?");
        $deal->execute([$dealId]); $deal = $deal->fetch();

        if ($deal) {
            if ($action === 'approve_deal') {
                $db->prepare("UPDATE accepted_deals SET admin_approved=1 WHERE id=?")->execute([$dealId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'approve_deal','deal',?,?)")->execute([currentUserId(), $dealId, $_SERVER['REMOTE_ADDR']]);
                $comms = $db->prepare("SELECT * FROM commissions WHERE deal_id=?"); $comms->execute([$dealId]); $comms = $comms->fetchAll();
                $titleEsc = htmlspecialchars($deal['title'], ENT_QUOTES, 'UTF-8');
                foreach ($comms as $c) {
                    $u = $db->prepare("SELECT email,name FROM users WHERE id=?"); $u->execute([$c['payer_id']]); $u = $u->fetch();
                    $notifMsg = 'Your deal for "' . $deal['title'] . '" is approved. Commission of ₹' . number_format($c['amount']) . ' is due.';
                    $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,?,?,?)")->execute([$c['payer_id'], $notifMsg, 'payment_due', APP_URL.'/payment_confirmation.php?tender_id='.$deal['tender_id']]);
                    $uNameEsc = htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8');
                    sendMail($u['email'], 'Deal Approved — Commission Payment Required',
                        "<p>Hi {$uNameEsc},</p><p>Your deal for <strong>{$titleEsc}</strong> is approved.</p>
                         <p><strong>Commission Due:</strong> ₹" . number_format($c['amount']) . " ({$c['rate_pct']}%)</p>
                         <p>UPI: " . ADMIN_UPI . " &nbsp;|&nbsp; WhatsApp: " . ADMIN_WHATSAPP . " &nbsp;|&nbsp; Email: " . ADMIN_EMAIL . "</p>"
                    );
                }
                setFlash('success', "Deal #{$dealId} approved. Both parties notified.");

            } elseif ($action === 'confirm_client_paid') {
                $db->prepare("UPDATE accepted_deals SET client_paid=1 WHERE id=?")->execute([$dealId]);
                $db->prepare("UPDATE commissions SET status='paid',paid_at=NOW() WHERE deal_id=? AND payer_type='client'")->execute([$dealId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'confirm_client_payment','deal',?,?)")->execute([currentUserId(), $dealId, $_SERVER['REMOTE_ADDR']]);
                $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'Your commission payment has been confirmed.','payment_due')")->execute([$deal['client_id']]);
                $ap = $db->prepare("SELECT agency_paid FROM accepted_deals WHERE id=?"); $ap->execute([$dealId]); $agencyPaid = (bool)$ap->fetchColumn();
                if ($agencyPaid) triggerReveal($dealId, $deal, $db);
                else $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'The client has paid. Waiting for your payment to reveal identities.','other_party_paid')")->execute([$deal['agency_id']]);
                setFlash('success', "Client payment confirmed for Deal #{$dealId}.");

            } elseif ($action === 'confirm_agency_paid') {
                $db->prepare("UPDATE accepted_deals SET agency_paid=1 WHERE id=?")->execute([$dealId]);
                $db->prepare("UPDATE commissions SET status='paid',paid_at=NOW() WHERE deal_id=? AND payer_type='agency'")->execute([$dealId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'confirm_agency_payment','deal',?,?)")->execute([currentUserId(), $dealId, $_SERVER['REMOTE_ADDR']]);
                $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'Your commission payment has been confirmed.','payment_due')")->execute([$deal['agency_id']]);
                $cp = $db->prepare("SELECT client_paid FROM accepted_deals WHERE id=?"); $cp->execute([$dealId]); $clientPaid = (bool)$cp->fetchColumn();
                if ($clientPaid) triggerReveal($dealId, $deal, $db);
                else $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'The agency has paid. Waiting for your payment to reveal identities.','other_party_paid')")->execute([$deal['client_id']]);
                setFlash('success', "Agency payment confirmed for Deal #{$dealId}.");
            }
        }
    }
    header('Location: approve_deals.php'); exit;
}

$deals = $db->query(
    "SELECT d.*,t.title,b.quoted_price,
            cu.name AS c_name,cu.email AS c_email,
            au.name AS a_name,au.email AS a_email,
            cc.amount AS c_comm,ac.amount AS a_comm,
            cc.rate_pct AS c_rate,ac.rate_pct AS a_rate
     FROM accepted_deals d
     JOIN tenders t ON t.id=d.tender_id
     JOIN bids    b ON b.id=d.bid_id
     JOIN users  cu ON cu.id=d.client_id
     JOIN users  au ON au.id=d.agency_id
     LEFT JOIN commissions cc ON cc.deal_id=d.id AND cc.payer_type='client'
     LEFT JOIN commissions ac ON ac.deal_id=d.id AND ac.payer_type='agency'
     ORDER BY d.admin_approved ASC, d.created_at DESC"
)->fetchAll();

$flash     = getFlash();
$activeNav = 'approve_deals';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Deal Approvals — SecureBid Admin</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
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
        <div>
          <div class="topbar-title">Deal Approvals</div>
          <div class="topbar-sub"><?= count($deals) ?> deal<?= count($deals) !== 1 ? 's' : '' ?> total</div>
        </div>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-6);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php if (empty($deals)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="handshake" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No deals yet</div>
        <div class="empty-desc">Deals appear when clients accept bids.</div>
      </div>

      <?php else: foreach ($deals as $d):
        $revealed = !empty($d['revealed_at']);
        $bothPaid = $d['client_paid'] && $d['agency_paid'];

        if ($revealed)             { $statusClass = 'success'; $statusLabel = 'Identities Revealed'; $statusIcon = 'eye'; }
        elseif ($bothPaid)         { $statusClass = 'info';    $statusLabel = 'Both Paid';           $statusIcon = 'check-circle-2'; }
        elseif ($d['admin_approved']) { $statusClass = 'warning'; $statusLabel = 'Awaiting Payments'; $statusIcon = 'hourglass'; }
        else                       { $statusClass = 'danger';  $statusLabel = 'Needs Approval';     $statusIcon = 'alert-triangle'; }
      ?>
      <div style="background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);overflow:hidden;margin-bottom:var(--space-4);">

        <!-- Header -->
        <div style="padding:var(--space-4) var(--space-5);background:var(--gray-50);border-bottom:1px solid var(--gray-200);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:var(--space-3);">
          <div style="display:flex;align-items:center;gap:var(--space-3);flex-wrap:wrap;">
            <i data-lucide="handshake" style="width:16px;height:16px;color:var(--accent);flex-shrink:0;"></i>
            <span style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);"><?= e($d['title']) ?></span>
            <span class="badge badge-<?= $statusClass ?>" style="display:inline-flex;align-items:center;gap:4px;">
              <i data-lucide="<?= $statusIcon ?>" style="width:11px;height:11px;"></i>
              <?= $statusLabel ?>
            </span>
          </div>
          <div style="font-size:var(--text-xs);color:var(--gray-400);white-space:nowrap;">
            Deal #<?= $d['id'] ?> &middot;
            <strong style="color:var(--accent);font-family:var(--font-mono);">&#8377;<?= number_format((float)$d['quoted_price']) ?></strong>
          </div>
        </div>

        <!-- Parties grid -->
        <div style="padding:var(--space-5);display:grid;grid-template-columns:1fr 1fr;gap:var(--space-4);">

          <!-- Client box -->
          <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-lg);padding:var(--space-4);">
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-3);display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="building-2" style="width:13px;height:13px;"></i> Client
            </div>
            <div style="font-weight:600;font-size:var(--text-sm);color:var(--gray-900);padding:var(--space-2) 0;border-bottom:1px solid var(--gray-200);">
              <?= $revealed ? e($d['c_name']) : 'Anonymous Client' ?>
            </div>
            <?php if ($revealed): ?>
            <div style="font-size:var(--text-xs);color:var(--gray-400);padding:var(--space-2) 0;border-bottom:1px solid var(--gray-200);"><?= e($d['c_email']) ?></div>
            <?php endif; ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:var(--space-2) 0;border-bottom:1px solid var(--gray-200);font-size:var(--text-sm);">
              <span style="color:var(--gray-500);">Commission</span>
              <strong style="font-family:var(--font-mono);">&#8377;<?= number_format((float)$d['c_comm']) ?> (<?= $d['c_rate'] ?>%)</strong>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:var(--space-2) 0;font-size:var(--text-sm);">
              <span style="color:var(--gray-500);">Payment</span>
              <?php if ($d['client_paid']): ?>
              <span style="display:inline-flex;align-items:center;gap:4px;color:var(--success);font-weight:600;font-size:var(--text-xs);">
                <i data-lucide="check-circle-2" style="width:13px;height:13px;"></i> Paid
              </span>
              <?php else: ?>
              <span style="display:inline-flex;align-items:center;gap:4px;color:var(--danger);font-weight:600;font-size:var(--text-xs);">
                <i data-lucide="x-circle" style="width:13px;height:13px;"></i> Unpaid
              </span>
              <?php endif; ?>
            </div>
          </div>

          <!-- Agency box -->
          <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-lg);padding:var(--space-4);">
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-3);display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="shield" style="width:13px;height:13px;"></i> Agency
            </div>
            <div style="font-weight:600;font-size:var(--text-sm);color:var(--gray-900);padding:var(--space-2) 0;border-bottom:1px solid var(--gray-200);">
              <?= $revealed ? e($d['a_name']) : 'Anonymous Agency' ?>
            </div>
            <?php if ($revealed): ?>
            <div style="font-size:var(--text-xs);color:var(--gray-400);padding:var(--space-2) 0;border-bottom:1px solid var(--gray-200);"><?= e($d['a_email']) ?></div>
            <?php endif; ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:var(--space-2) 0;border-bottom:1px solid var(--gray-200);font-size:var(--text-sm);">
              <span style="color:var(--gray-500);">Commission</span>
              <strong style="font-family:var(--font-mono);">&#8377;<?= number_format((float)$d['a_comm']) ?> (<?= $d['a_rate'] ?>%)</strong>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:var(--space-2) 0;font-size:var(--text-sm);">
              <span style="color:var(--gray-500);">Payment</span>
              <?php if ($d['agency_paid']): ?>
              <span style="display:inline-flex;align-items:center;gap:4px;color:var(--success);font-weight:600;font-size:var(--text-xs);">
                <i data-lucide="check-circle-2" style="width:13px;height:13px;"></i> Paid
              </span>
              <?php else: ?>
              <span style="display:inline-flex;align-items:center;gap:4px;color:var(--danger);font-weight:600;font-size:var(--text-xs);">
                <i data-lucide="x-circle" style="width:13px;height:13px;"></i> Unpaid
              </span>
              <?php endif; ?>
            </div>
          </div>

        </div>

        <!-- Actions -->
        <div style="padding:var(--space-4) var(--space-5);border-top:1px solid var(--gray-200);background:var(--gray-50);display:flex;gap:var(--space-3);flex-wrap:wrap;align-items:center;">
          <?php if (!$d['admin_approved']): ?>
          <form method="POST" action="approve_deals.php"
                onsubmit="return confirm('Approve Deal #<?= $d['id'] ?> and send payment instructions to both parties?')">
            <?= csrfField() ?>
            <input type="hidden" name="deal_id" value="<?= $d['id'] ?>">
            <input type="hidden" name="action" value="approve_deal">
            <button type="submit" class="btn btn-primary">
              <i data-lucide="check-circle-2" style="width:15px;height:15px;"></i> Approve &amp; Send Payment Requests
            </button>
          </form>
          <?php else: ?>
            <?php if (!$d['client_paid']): ?>
            <form method="POST" action="approve_deals.php"
                  onsubmit="return confirm('Confirm client has paid commission for Deal #<?= $d['id'] ?>?')">
              <?= csrfField() ?>
              <input type="hidden" name="deal_id" value="<?= $d['id'] ?>">
              <input type="hidden" name="action" value="confirm_client_paid">
              <button type="submit" class="btn btn-primary">
                <i data-lucide="building-2" style="width:15px;height:15px;"></i> Confirm Client Paid
              </button>
            </form>
            <?php else: ?>
            <span style="display:inline-flex;align-items:center;gap:6px;color:var(--success);font-size:var(--text-sm);font-weight:600;">
              <i data-lucide="check-circle-2" style="width:15px;height:15px;"></i> Client Paid
            </span>
            <?php endif; ?>

            <?php if (!$d['agency_paid']): ?>
            <form method="POST" action="approve_deals.php"
                  onsubmit="return confirm('Confirm agency has paid commission for Deal #<?= $d['id'] ?>?')">
              <?= csrfField() ?>
              <input type="hidden" name="deal_id" value="<?= $d['id'] ?>">
              <input type="hidden" name="action" value="confirm_agency_paid">
              <button type="submit" class="btn btn-primary">
                <i data-lucide="shield" style="width:15px;height:15px;"></i> Confirm Agency Paid
              </button>
            </form>
            <?php else: ?>
            <span style="display:inline-flex;align-items:center;gap:6px;color:var(--success);font-size:var(--text-sm);font-weight:600;">
              <i data-lucide="check-circle-2" style="width:15px;height:15px;"></i> Agency Paid
            </span>
            <?php endif; ?>
          <?php endif; ?>

          <?php if ($revealed): ?>
          <span style="display:inline-flex;align-items:center;gap:6px;color:var(--success);font-size:var(--text-sm);font-weight:600;margin-left:auto;">
            <i data-lucide="eye" style="width:15px;height:15px;"></i> Deal Complete — Identities Revealed
          </span>
          <?php endif; ?>
        </div>

      </div>
      <?php endforeach; endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 640px) {
  div[style*="grid-template-columns:1fr 1fr"] { grid-template-columns: 1fr !important; }
}
</style>
</body>
</html>
