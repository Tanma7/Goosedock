<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin');

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action   = $_POST['action']     ?? '';
    $tenderId = (int)($_POST['tender_id'] ?? 0);
    $note     = trim($_POST['admin_note'] ?? '');

    if ($tenderId) {
        $tender = $db->prepare("SELECT t.*, u.email, u.name AS client_name FROM tenders t JOIN users u ON u.id=t.client_id WHERE t.id=?");
        $tender->execute([$tenderId]); $tender = $tender->fetch();

        if ($tender) {
            if ($action === 'approve') {
                $db->prepare("UPDATE tenders SET status='live', admin_note=? WHERE id=?")->execute([$note, $tenderId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'approve_tender','tender',?,?)")
                   ->execute([currentUserId(), $tenderId, $_SERVER['REMOTE_ADDR']]);
                $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,?,'tender_approved',?)")
                   ->execute([$tender['client_id'], "Your tender '{$tender['title']}' is now live!", APP_URL . '/client/my_tenders.php']);
                $titleEsc = htmlspecialchars($tender['title'], ENT_QUOTES, 'UTF-8');
                $nameEsc  = htmlspecialchars($tender['client_name'], ENT_QUOTES, 'UTF-8');
                sendMail($tender['email'], 'Your Tender is Now Live — SecureBid',
                    "<p>Hi {$nameEsc},</p>
                     <p>Your tender <strong>{$titleEsc}</strong> has been approved and is now <strong>live</strong> on SecureBid.</p>
                     <p>Agencies can now browse and submit bids anonymously.</p>
                     <p><a href='" . APP_URL . "/client/my_tenders.php'>View My Tenders</a></p>"
                );
                setFlash('success', "Tender #{$tenderId} approved and live.");
            } elseif ($action === 'reject') {
                $db->prepare("UPDATE tenders SET status='rejected', admin_note=? WHERE id=?")->execute([$note, $tenderId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'reject_tender','tender',?,?)")
                   ->execute([currentUserId(), $tenderId, $_SERVER['REMOTE_ADDR']]);
                $titleEsc = htmlspecialchars($tender['title'], ENT_QUOTES, 'UTF-8');
                $nameEsc  = htmlspecialchars($tender['client_name'], ENT_QUOTES, 'UTF-8');
                sendMail($tender['email'], 'Tender Rejected — SecureBid',
                    "<p>Hi {$nameEsc},</p>
                     <p>Your tender <strong>{$titleEsc}</strong> could not be approved.</p>" .
                     ($note ? "<p><strong>Reason:</strong> " . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . "</p>" : '') .
                     "<p>Please contact us if you need help revising it.</p>"
                );
                setFlash('warning', "Tender #{$tenderId} rejected.");
            }
        }
    }
    header('Location: approve_tenders.php'); exit;
}

$filter = $_GET['filter'] ?? 'pending';
$valid  = ['pending', 'live', 'rejected'];
if (!in_array($filter, $valid, true)) $filter = 'pending';

$tenders = $db->query(
    "SELECT t.*, c.company_name, u.name AS client_name, u.email,
            (SELECT COUNT(*) FROM bids WHERE tender_id=t.id) AS bid_count
     FROM tenders t
     JOIN users u   ON u.id = t.client_id
     JOIN clients c ON c.user_id = t.client_id
     WHERE t.status = '$filter'
     ORDER BY t.created_at ASC"
)->fetchAll();

$counts = [];
foreach ($valid as $f) {
    $counts[$f] = (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='$f'")->fetchColumn();
}

$flash     = getFlash();
$activeNav = 'approve_tenders';

$filterConfig = [
    'pending'  => ['label' => 'Pending',  'icon' => 'clock',       'badge' => 'warning'],
    'live'     => ['label' => 'Live',     'icon' => 'radio',       'badge' => 'success'],
    'rejected' => ['label' => 'Rejected', 'icon' => 'x-circle',   'badge' => 'danger'],
];
$statusBadge = ['pending' => 'warning', 'live' => 'success', 'rejected' => 'danger'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tender Approvals — SecureBid Admin</title>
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
          <div class="topbar-title">Tender Approvals</div>
          <div class="topbar-sub"><?= $counts['pending'] ?> pending review</div>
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
        <?php foreach ($filterConfig as $f => $cfg): ?>
        <a href="?filter=<?= $f ?>" class="tab-item <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $cfg['icon'] ?>" style="width:14px;height:14px;"></i>
          <?= $cfg['label'] ?>
          <span class="badge badge-<?= $filter === $f ? 'primary' : 'info' ?>" style="font-size:11px;padding:1px 7px;"><?= $counts[$f] ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <?php if (empty($tenders)): ?>
      <div class="empty-state">
        <div class="empty-icon" style="background:var(--success-light);">
          <i data-lucide="check-circle-2" style="width:28px;height:28px;color:var(--success);"></i>
        </div>
        <div class="empty-title">All clear</div>
        <div class="empty-desc">No <?= $filter ?> tenders right now.</div>
      </div>

      <?php else: foreach ($tenders as $t): ?>
      <div id="t<?= $t['id'] ?>" style="background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);overflow:hidden;margin-bottom:var(--space-4);">

        <!-- Card header -->
        <div style="padding:var(--space-4) var(--space-5);background:var(--gray-50);border-bottom:1px solid var(--gray-200);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:var(--space-3);">
          <div style="display:flex;align-items:center;gap:var(--space-3);flex-wrap:wrap;min-width:0;">
            <i data-lucide="file-text" style="width:16px;height:16px;color:var(--primary);flex-shrink:0;"></i>
            <span style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);"><?= e($t['title']) ?></span>
            <?php if ($t['is_high_ticket']): ?>
            <span style="flex-shrink:0;display:inline-flex;align-items:center;gap:3px;background:linear-gradient(90deg,var(--accent),#f59e0b);color:white;font-size:10px;font-weight:800;padding:2px 8px;border-radius:999px;text-transform:uppercase;">
              <i data-lucide="zap" style="width:10px;height:10px;fill:white;"></i> HIGH-TICKET
            </span>
            <?php endif; ?>
            <span class="badge badge-<?= $statusBadge[$filter] ?? 'info' ?>"><?= ucfirst($filter) ?></span>
          </div>
          <div style="font-size:var(--text-xs);color:var(--gray-400);white-space:nowrap;flex-shrink:0;">
            Tender #<?= $t['id'] ?> &middot; <?= date('d M Y', strtotime($t['created_at'])) ?>
          </div>
        </div>

        <!-- Card body: detail grid -->
        <div style="padding:var(--space-5);">
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:var(--space-4);margin-bottom:var(--space-4);">
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Client</div>
              <div style="font-weight:600;color:var(--gray-900);font-size:var(--text-sm);"><?= e($t['company_name']) ?></div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= e($t['email']) ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Location</div>
              <div style="font-weight:600;color:var(--gray-900);font-size:var(--text-sm);"><?= e($t['city']) ?>, <?= e($t['state']) ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Budget</div>
              <div style="font-weight:700;color:var(--accent);font-family:var(--font-mono);font-size:var(--text-sm);">&#8377;<?= number_format((float)$t['value_min']) ?> – &#8377;<?= number_format((float)$t['value_max']) ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Guards / Shift</div>
              <div style="font-weight:600;color:var(--gray-900);font-size:var(--text-sm);"><?= (int)$t['num_guards'] ?> &middot; <?= ucfirst($t['shift_type']) ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Duration</div>
              <div style="font-weight:600;color:var(--gray-900);font-size:var(--text-sm);"><?= $t['duration_months'] ?> months</div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Start Date</div>
              <div style="font-weight:600;color:var(--gray-900);font-size:var(--text-sm);"><?= $t['start_date'] ? date('d M Y', strtotime($t['start_date'])) : '—' ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Bid Deadline</div>
              <div style="font-weight:600;color:var(--gray-900);font-size:var(--text-sm);"><?= date('d M Y', strtotime($t['deadline'])) ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Bids So Far</div>
              <div style="font-weight:600;color:var(--gray-900);font-size:var(--text-sm);"><?= $t['bid_count'] ?></div>
            </div>
          </div>

          <?php if (!empty($t['special_req'])): ?>
          <div style="padding:var(--space-3) var(--space-4);background:var(--gray-50);border-radius:var(--radius-lg);font-size:var(--text-sm);color:var(--gray-700);">
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.05em;color:var(--gray-400);margin-bottom:var(--space-1);">Special Requirements</div>
            <?= e($t['special_req']) ?>
          </div>
          <?php endif; ?>

          <?php if (!empty($t['admin_note'])): ?>
          <div class="alert alert-warning" style="margin-top:var(--space-3);">
            <i data-lucide="sticky-note" style="width:15px;height:15px;flex-shrink:0;"></i>
            Previous Admin Note: <?= e($t['admin_note']) ?>
          </div>
          <?php endif; ?>
        </div>

        <!-- Card actions (pending only) -->
        <?php if ($filter === 'pending'): ?>
        <div style="padding:var(--space-4) var(--space-5);border-top:1px solid var(--gray-200);background:var(--gray-50);display:flex;gap:var(--space-3);align-items:flex-end;flex-wrap:wrap;">
          <div style="flex:1;min-width:220px;">
            <label style="font-size:var(--text-xs);color:var(--gray-500);display:block;margin-bottom:var(--space-2);">Note to client (optional)</label>
            <textarea id="note-<?= $t['id'] ?>" class="form-control" rows="2" placeholder="Approval note or reason for rejection…" style="resize:none;"></textarea>
          </div>
          <div style="display:flex;gap:var(--space-3);flex-shrink:0;">
            <form method="POST" action="approve_tenders.php">
              <?= csrfField() ?>
              <input type="hidden" name="tender_id" value="<?= $t['id'] ?>">
              <input type="hidden" name="action" value="approve">
              <input type="hidden" name="admin_note" id="note_app_<?= $t['id'] ?>">
              <button type="submit" class="btn btn-primary"
                      onclick="document.getElementById('note_app_<?= $t['id'] ?>').value=document.getElementById('note-<?= $t['id'] ?>').value">
                <i data-lucide="check-circle-2" style="width:15px;height:15px;"></i> Approve &amp; Go Live
              </button>
            </form>
            <form method="POST" action="approve_tenders.php"
                  onsubmit="return confirm('Reject this tender? An email will be sent to the client.')">
              <?= csrfField() ?>
              <input type="hidden" name="tender_id" value="<?= $t['id'] ?>">
              <input type="hidden" name="action" value="reject">
              <input type="hidden" name="admin_note" id="note_rej_<?= $t['id'] ?>">
              <button type="submit" class="btn btn-danger"
                      onclick="document.getElementById('note_rej_<?= $t['id'] ?>').value=document.getElementById('note-<?= $t['id'] ?>').value">
                <i data-lucide="x-circle" style="width:15px;height:15px;"></i> Reject
              </button>
            </form>
          </div>
        </div>
        <?php endif; ?>

      </div>
      <?php endforeach; endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php if (isset($_GET['highlight'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var el = document.getElementById('t<?= (int)$_GET['highlight'] ?>');
  if (el) { el.scrollIntoView({behavior:'smooth',block:'center'}); el.style.outline='2px solid var(--secondary)'; }
});
</script>
<?php endif; ?>
</body>
</html>
