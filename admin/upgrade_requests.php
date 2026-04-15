<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin');

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action    = $_POST['action']     ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);

    if ($requestId && in_array($action, ['approve', 'reject'], true)) {
        $req = $db->prepare("SELECT r.*,u.name,u.email,u.role FROM upgrade_requests r JOIN users u ON u.id=r.user_id WHERE r.id=?");
        $req->execute([$requestId]); $req = $req->fetch();

        if ($req) {
            $nameEsc = htmlspecialchars($req['name'], ENT_QUOTES, 'UTF-8');
            if ($action === 'approve') {
                $db->prepare("UPDATE upgrade_requests SET status='approved' WHERE id=?")->execute([$requestId]);
                $db->prepare("UPDATE users SET plan_type='premium' WHERE id=?")->execute([$req['user_id']]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'upgrade_user','user',?,?)")->execute([currentUserId(),$req['user_id'],$_SERVER['REMOTE_ADDR']]);
                $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'Your account has been upgraded to Premium. Enjoy unlimited access!','premium_upgraded')")->execute([$req['user_id']]);
                sendMail($req['email'], 'You\'re now Premium — SecureBid',
                    "<p>Hi {$nameEsc},</p>
                     <p>Your account has been upgraded to <strong>Premium</strong> on SecureBid!</p>
                     <p>You now enjoy: unlimited " . ($req['role']==='client'?'tender posting':'bid applications') . ", 1% commission rate, and high-ticket access.</p>
                     <p><a href='" . APP_URL . "/index.php'>Go to Dashboard</a></p>");
                setFlash('success', "Upgrade approved for {$nameEsc}. Account upgraded to Premium.");
            } else {
                $db->prepare("UPDATE upgrade_requests SET status='rejected' WHERE id=?")->execute([$requestId]);
                sendMail($req['email'], 'Upgrade Request Update — SecureBid',
                    "<p>Hi {$nameEsc},</p>
                     <p>We were unable to process your Premium upgrade request at this time.</p>
                     <p>Please contact us: <strong>" . ADMIN_WHATSAPP . "</strong> or <strong>" . ADMIN_EMAIL . "</strong></p>");
                setFlash('warning', "Upgrade request rejected for {$nameEsc}.");
            }
        }
    }
    header('Location: upgrade_requests.php'); exit;
}

$filter = $_GET['filter'] ?? 'pending';
$valid  = ['pending', 'approved', 'rejected'];
if (!in_array($filter, $valid, true)) $filter = 'pending';

$requests = $db->query(
    "SELECT r.*,u.name,u.email,u.role,u.plan_type
     FROM upgrade_requests r
     JOIN users u ON u.id=r.user_id
     WHERE r.status='$filter'
     ORDER BY r.created_at DESC"
)->fetchAll();

$counts = [];
foreach ($valid as $f) {
    $counts[$f] = (int)$db->query("SELECT COUNT(*) FROM upgrade_requests WHERE status='$f'")->fetchColumn();
}

$flash     = getFlash();
$activeNav = 'upgrade_requests';

$filterIcons = ['pending' => 'clock', 'approved' => 'check-circle-2', 'rejected' => 'x-circle'];
$statusBadge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Upgrade Requests — SecureBid Admin</title>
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
          <div class="topbar-title">Upgrade Requests</div>
          <div class="topbar-sub"><?= $counts['pending'] ?> pending</div>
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

      <!-- Filter tabs -->
      <div class="tab-bar" style="margin-bottom:var(--space-6);">
        <?php foreach ($valid as $f): ?>
        <a href="?filter=<?= $f ?>" class="tab-item <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $filterIcons[$f] ?>" style="width:14px;height:14px;"></i>
          <?= ucfirst($f) ?>
          <span class="badge <?= $filter === $f ? 'badge-primary' : 'badge-info' ?>" style="font-size:11px;padding:1px 7px;"><?= $counts[$f] ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <?php if (empty($requests)): ?>
      <div class="empty-state">
        <div class="empty-icon" style="background:var(--success-light);">
          <i data-lucide="check-circle-2" style="width:28px;height:28px;color:var(--success);"></i>
        </div>
        <div class="empty-title">All clear</div>
        <div class="empty-desc">No <?= $filter ?> upgrade requests.</div>
      </div>

      <?php else: foreach ($requests as $r): ?>
      <div style="background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);overflow:hidden;margin-bottom:var(--space-4);">

        <!-- Header -->
        <div style="padding:var(--space-4) var(--space-5);background:var(--gray-50);border-bottom:1px solid var(--gray-200);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:var(--space-3);">
          <div style="display:flex;align-items:center;gap:var(--space-3);">
            <div style="width:38px;height:38px;border-radius:50%;background:var(--primary);color:white;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:var(--text-base);flex-shrink:0;">
              <?= strtoupper(substr($r['name'], 0, 1)) ?>
            </div>
            <div>
              <div style="display:flex;align-items:center;gap:var(--space-2);">
                <span style="font-weight:700;color:var(--gray-900);font-size:var(--text-base);"><?= e($r['name']) ?></span>
                <span class="badge <?= $r['role'] === 'client' ? 'badge-info' : 'badge-primary' ?>" style="font-size:11px;"><?= ucfirst($r['role']) ?></span>
              </div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= e($r['email']) ?></div>
            </div>
          </div>
          <div style="text-align:right;">
            <span class="badge badge-<?= $statusBadge[$filter] ?>" style="display:inline-flex;align-items:center;gap:4px;">
              <i data-lucide="<?= $filterIcons[$filter] ?>" style="width:11px;height:11px;"></i>
              <?= ucfirst($filter) ?>
            </span>
            <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:var(--space-1);"><?= date('d M Y, h:i A', strtotime($r['created_at'])) ?></div>
          </div>
        </div>

        <!-- Body -->
        <div style="padding:var(--space-4) var(--space-5);">
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:var(--space-4);">
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Current Plan</div>
              <?php if ($r['plan_type'] === 'premium'): ?>
              <span class="badge badge-warning" style="display:inline-flex;align-items:center;gap:4px;">
                <i data-lucide="star" style="width:11px;height:11px;fill:currentColor;"></i> Premium
              </span>
              <?php else: ?>
              <span class="badge badge-secondary">Normal</span>
              <?php endif; ?>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Requested</div>
              <div style="font-size:var(--text-sm);font-weight:600;color:var(--gray-900);"><?= date('d M Y', strtotime($r['created_at'])) ?></div>
            </div>
          </div>

          <?php if (!empty($r['notes'])): ?>
          <div style="margin-top:var(--space-4);padding:var(--space-3) var(--space-4);background:var(--gray-50);border-radius:var(--radius-lg);">
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-2);display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="message-square" style="width:12px;height:12px;"></i> Message from User
            </div>
            <div style="font-size:var(--text-sm);color:var(--gray-700);"><?= e($r['notes']) ?></div>
          </div>
          <?php endif; ?>
        </div>

        <!-- Actions (pending only) -->
        <?php if ($filter === 'pending'): ?>
        <div style="padding:var(--space-4) var(--space-5);border-top:1px solid var(--gray-200);background:var(--gray-50);display:flex;gap:var(--space-3);flex-wrap:wrap;">
          <form method="POST" action="upgrade_requests.php"
                onsubmit="return confirm('Approve and upgrade <?= e(addslashes($r['name'])) ?> to Premium?')">
            <?= csrfField() ?>
            <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="action" value="approve">
            <button type="submit" class="btn btn-primary">
              <i data-lucide="star" style="width:15px;height:15px;"></i> Approve &amp; Upgrade to Premium
            </button>
          </form>
          <form method="POST" action="upgrade_requests.php"
                onsubmit="return confirm('Reject this upgrade request?')">
            <?= csrfField() ?>
            <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="action" value="reject">
            <button type="submit" class="btn btn-danger">
              <i data-lucide="x-circle" style="width:15px;height:15px;"></i> Reject
            </button>
          </form>
        </div>
        <?php endif; ?>

      </div>
      <?php endforeach; endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
