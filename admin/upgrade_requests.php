<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin,manager');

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
                sendMail($req['email'], 'You\'re now Premium — GooseDock',
                    "<p>Hi {$nameEsc},</p>
                     <p>Your account has been upgraded to <strong>Premium</strong> on GooseDock!</p>
                     <p>You now enjoy: unlimited " . ($req['role']==='client'?'tender posting':'bid applications') . ", 1% commission rate, and high-ticket access.</p>
                     <p><a href='" . APP_URL . "/index.php'>Go to Dashboard</a></p>");
                setFlash('success', "Upgrade approved for {$nameEsc}. Account upgraded to Premium.");
            } else {
                $db->prepare("UPDATE upgrade_requests SET status='rejected' WHERE id=?")->execute([$requestId]);
                sendMail($req['email'], 'Upgrade Request Update — GooseDock',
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Upgrade Requests — GooseDock Admin</title>
  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="apple-touch-icon" sizes="192x192" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    /* ── Filter tabs — editorial underline ─────────── */
    .at-tabs{display:flex;gap:0;flex-wrap:wrap;margin-bottom:18px;border-bottom:2px solid rgba(26,20,20,.1)}
    .at-tab{
      display:inline-flex;align-items:center;gap:8px;
      padding:10px 18px 11px;border-radius:0;
      border:none;background:transparent;
      color:rgba(26,20,20,.55);font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.7rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;
      text-decoration:none;transition:all .2s;
      position:relative;margin-bottom:-2px;
    }
    .at-tab i{color:#c0654a;transition:transform .15s}
    .at-tab:hover{color:#1a1414;background:rgba(192,101,74,.04)}
    .at-tab:hover i{transform:scale(1.08);color:#2c6a54}
    .at-tab::after{
      content:'';position:absolute;left:18%;right:18%;bottom:-2px;
      height:3px;background:transparent;transition:all .2s;
    }
    .at-tab.active{color:#2c6a54;background:linear-gradient(180deg,rgba(192,101,74,.06) 0%,transparent 100%)}
    .at-tab.active::after{background:linear-gradient(90deg,#2c6a54,#c0654a);left:0;right:0}
    .at-tab-count{
      display:inline-flex;align-items:center;justify-content:center;
      min-width:20px;padding:2px 7px;
      border-radius:4px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.58rem;font-weight:900;letter-spacing:0;
      border:1px solid rgba(26,20,20,.1);
      background:rgba(26,20,20,.06);color:rgba(26,20,20,.55);
    }
    .at-tab.active .at-tab-count{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}

    /* ── Request card — editorial ─────────────────────────── */
    .req-card{
      border-radius:0;overflow:hidden;background:#fff;
      border:1px solid rgba(26,20,20,.1);
      box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
      margin-bottom:18px;
      transition:transform .2s,box-shadow .2s,border-color .2s;
    }
    .req-card:hover{
      transform:translateY(-2px);
      border-color:rgba(192,101,74,.25);
      box-shadow:0 8px 20px rgba(44,106,84,.1),0 2px 4px rgba(0,0,0,.05);
    }

    /* ── Editorial header band ─────────────────────────── */
    .req-head{
      position:relative;
      padding:13px 20px;
      display:flex;justify-content:space-between;
      align-items:center;flex-wrap:wrap;gap:12px;
      border-bottom:3px solid #c0654a;
    }
    /* Status-driven colours */
    .rh-pending  {background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%)}
    .rh-approved {background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom-color:#FFD79E}
    .rh-rejected {background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%);border-bottom-color:#FFD79E}

    .req-head-left{display:flex;align-items:center;gap:12px}
    .req-avatar{
      width:36px;height:36px;border-radius:0;flex-shrink:0;
      background:rgba(255,217,158,.18);border:1px solid rgba(255,217,158,.4);
      color:#FFD79E;display:flex;align-items:center;justify-content:center;
      font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:.95rem;
      letter-spacing:-.2px;
    }
    .req-name{font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;color:#FAF9F5;font-size:.92rem;line-height:1.2;letter-spacing:-.2px}
    .req-email{font-family:'Inter',sans-serif;font-size:.72rem;color:rgba(250,249,245,.6);margin-top:2px}

    .req-role-badge{
      display:inline-flex;align-items:center;gap:4px;
      padding:3px 9px;border-radius:4px;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:.8px;text-transform:uppercase;
      background:rgba(255,217,158,.2);color:#FFD79E;border:1px solid rgba(255,217,158,.4);
    }
    .req-status-pill{
      display:inline-flex;align-items:center;gap:5px;
      padding:3px 10px;border-radius:4px;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
      background:rgba(255,217,158,.18);color:#FFD79E;border:1px solid rgba(255,217,158,.4);
    }
    .req-date{font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:600;color:rgba(250,249,245,.6);margin-top:4px;text-align:right;letter-spacing:.3px}

    /* ── Card body ────────────────────────────────────────── */
    .req-body{padding:18px 20px}
    .req-meta-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:18px}
    .req-meta-label{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:rgba(26,20,20,.5);margin-bottom:6px}
    .req-meta-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414;letter-spacing:-.1px}

    .plan-badge-premium{
      display:inline-flex;align-items:center;gap:5px;
      padding:4px 10px;border-radius:4px;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
      background:rgba(255,217,158,.25);color:#7a5320;
      border:1px solid rgba(255,217,158,.55);
    }
    .plan-badge-normal{
      display:inline-flex;align-items:center;gap:4px;
      padding:4px 10px;border-radius:4px;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
      background:rgba(26,20,20,.05);color:rgba(26,20,20,.55);border:1px solid rgba(26,20,20,.15);
    }

    .req-note{
      margin-top:14px;padding:11px 14px;
      background:rgba(44,106,84,.04);
      border:1px solid rgba(44,106,84,.18);
      border-left:3px solid #2c6a54;
      border-radius:0;
    }
    .req-note-label{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.6rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#2c6a54;
      margin-bottom:6px;display:flex;align-items:center;gap:6px;
    }
    .req-note-text{font-family:'Inter',sans-serif;font-size:.84rem;color:#1a1414;line-height:1.55}

    /* ── Actions footer ───────────────────────────────────── */
    .req-actions{
      padding:14px 20px;border-top:1px solid rgba(26,20,20,.08);
      background:rgba(44,106,84,.03);display:flex;gap:10px;flex-wrap:wrap;align-items:center;
    }
    .btn-req-approve{
      display:inline-flex;align-items:center;gap:7px;
      padding:10px 22px;cursor:pointer;border-radius:0;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
      color:#FAF9F5;
      background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
      border:1px solid #1f5742;
      border-bottom:3px solid #c0654a;
      box-shadow:0 4px 10px rgba(44,106,84,.25);
      transition:transform .15s,box-shadow .15s;
    }
    .btn-req-approve:hover{
      transform:translateY(-1px);
      box-shadow:0 6px 14px rgba(44,106,84,.4);
    }
    .btn-req-approve:active{transform:translateY(0)}
    .btn-req-reject{
      display:inline-flex;align-items:center;gap:7px;
      padding:10px 18px;border-radius:0;cursor:pointer;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
      color:#c0654a;
      background:#fff;
      border:1.5px solid #c0654a;
      transition:background .15s,color .15s,transform .15s,box-shadow .15s;
    }
    .btn-req-reject:hover{
      background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%);
      color:#FAF9F5;
      transform:translateY(-1px);
      box-shadow:0 4px 10px rgba(192,101,74,.3);
    }
    .btn-req-reject:active{transform:translateY(0)}

    /* ── Mobile ───────────────────────────────────────────── */
    @media(max-width:768px){
      .at-tabs{flex-wrap:nowrap !important;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;margin:0 -16px 14px;padding:0 16px}
      .at-tabs::-webkit-scrollbar{display:none}
      .at-tab{flex-shrink:0;padding:7px 12px;font-size:.73rem}
      .req-body{padding:14px 16px}
      .req-meta-grid{grid-template-columns:repeat(2,1fr);gap:12px}
      .req-actions{padding:12px 16px;flex-direction:column;align-items:stretch;gap:8px}
      .btn-req-approve,.btn-req-reject{width:100%;justify-content:center;padding:11px 16px}
    }
    @media(max-width:480px){.req-meta-grid{grid-template-columns:1fr}}
  </style>
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div id="sidebarOverlay" class="sidebar-overlay"></div>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="topbar-title">Upgrade Requests</div>
          <div class="topbar-sub"><?= $counts['pending'] ?> pending</div>
        </div>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div data-auto-dismiss="5000" style="display:flex;align-items:center;gap:10px;padding:11px 16px;border-radius:0;font-family:'Inter',sans-serif;font-size:.86rem;font-weight:600;margin-bottom:16px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.06)':'rgba(217,119,6,.06)' ?>;border:1px solid <?= $flash['type']==='success'?'rgba(44,106,84,.25)':'rgba(217,119,6,.25)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#d97706' ?>;color:#1a1414;">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;color:<?= $flash['type']==='success'?'#2c6a54':'#d97706' ?>;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Filter tabs -->
      <div class="at-tabs">
        <?php foreach ($valid as $f): ?>
        <a href="?filter=<?= $f ?>" class="at-tab <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $filterIcons[$f] ?>" style="width:14px;height:14px;"></i>
          <?= ucfirst($f) ?>
          <span class="at-tab-count"><?= $counts[$f] ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <?php if (empty($requests)): ?>
      <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;padding:54px 24px;text-align:center;background:#fff;border:1px dashed rgba(44,106,84,.3);border-left:3px solid #2c6a54;box-shadow:0 1px 2px rgba(0,0,0,.03);">
        <div style="width:64px;height:64px;border-radius:0;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:3px solid #c0654a;display:flex;align-items:center;justify-content:center;margin-bottom:14px;box-shadow:0 6px 14px rgba(44,106,84,.18);">
          <i data-lucide="check-circle-2" style="width:28px;height:28px;color:#FFD79E;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25));"></i>
        </div>
        <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;color:#1a1414;margin-bottom:6px;letter-spacing:-.2px;">All clear</div>
        <div style="font-family:'Inter',sans-serif;font-size:.84rem;color:rgba(26,20,20,.6);">No <?= $filter ?> upgrade requests.</div>
      </div>

      <?php else: foreach ($requests as $r): ?>
      <div class="req-card">

        <!-- Header -->
        <div class="req-head rh-<?= $filter ?>">
          <div class="req-head-left">
            <div class="req-avatar"><?= strtoupper(substr($r['name'], 0, 1)) ?></div>
            <div>
              <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <span class="req-name"><?= e($r['name']) ?></span>
                <span class="req-role-badge"><?= ucfirst($r['role']) ?></span>
              </div>
              <div class="req-email"><?= e($r['email']) ?></div>
            </div>
          </div>
          <div style="text-align:right">
            <span class="req-status-pill">
              <i data-lucide="<?= $filterIcons[$filter] ?>" style="width:11px;height:11px;"></i>
              <?= ucfirst($filter) ?>
            </span>
            <div class="req-date"><?= date('d M Y, h:i A', strtotime($r['created_at'])) ?></div>
          </div>
        </div>

        <!-- Body -->
        <div class="req-body">
          <div class="req-meta-grid">
            <div>
              <div class="req-meta-label">Current Plan</div>
              <?php if ($r['plan_type'] === 'premium'): ?>
              <span class="plan-badge-premium">
                <i data-lucide="star" style="width:11px;height:11px;fill:currentColor;"></i> Premium
              </span>
              <?php else: ?>
              <span class="plan-badge-normal">Normal</span>
              <?php endif; ?>
            </div>
            <div>
              <div class="req-meta-label">Requested</div>
              <div class="req-meta-val"><?= date('d M Y', strtotime($r['created_at'])) ?></div>
            </div>
          </div>

          <?php if (!empty($r['notes'])): ?>
          <div class="req-note">
            <div class="req-note-label">
              <i data-lucide="message-square" style="width:11px;height:11px;"></i> Message from User
            </div>
            <div class="req-note-text"><?= e($r['notes']) ?></div>
          </div>
          <?php endif; ?>
        </div>

        <!-- Actions (pending only) -->
        <?php if ($filter === 'pending'): ?>
        <div class="req-actions">
          <form method="POST" action="upgrade_requests.php"
                onsubmit="return confirm('Approve and upgrade <?= e(addslashes($r['name'])) ?> to Premium?')">
            <?= csrfField() ?>
            <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="action" value="approve">
            <button type="submit" class="btn-req-approve">
              <i data-lucide="star" style="width:15px;height:15px;"></i> Approve &amp; Upgrade to Premium
            </button>
          </form>
          <form method="POST" action="upgrade_requests.php"
                onsubmit="return confirm('Reject this upgrade request?')">
            <?= csrfField() ?>
            <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="action" value="reject">
            <button type="submit" class="btn-req-reject">
              <i data-lucide="x-circle" style="width:15px;height:15px;"></i> Reject
            </button>
          </form>
        </div>
        <?php endif; ?>

      </div><!-- /req-card -->
      <?php endforeach; endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script>
  /* Sidebar toggle is provided by admin/includes/sidebar.php (embedded script).
     The legacy inline duplicate was double-binding and cancelling toggles. */
  if (typeof lucide !== 'undefined') lucide.createIcons();
</script>
</body>
</html>

