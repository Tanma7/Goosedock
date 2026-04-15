<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Filter ──────────────────────────────────────────────── */
$validFilters = ['all','pending','live','closed','accepted','rejected'];
$filter = in_array($_GET['filter'] ?? '', $validFilters) ? $_GET['filter'] : 'all';

$where = $filter === 'all' ? '' : "AND status = " . $db->quote($filter);

$stmt = $db->prepare(
    "SELECT id, title, city, state, status, created_at, deadline,
            value_min, value_max, is_high_ticket, num_guards, duration_months,
            (SELECT COUNT(*) FROM bids WHERE tender_id = tenders.id) AS bid_count,
            (SELECT COUNT(*) FROM bids WHERE tender_id = tenders.id AND status = 'shortlisted') AS shortlisted_count
     FROM tenders WHERE client_id = ? $where
     ORDER BY created_at DESC"
);
$stmt->execute([$uid]);
$tenders = $stmt->fetchAll();

/* ── Tab counts ──────────────────────────────────────────── */
$counts = [];
$cntStmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ?");
$cntStmt->execute([$uid]); $counts['all'] = (int)$cntStmt->fetchColumn();
foreach (['pending','live','closed','accepted','rejected'] as $f) {
    $st = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ? AND status = ?");
    $st->execute([$uid, $f]); $counts[$f] = (int)$st->fetchColumn();
}

$flash = getFlash();
$activeNav = 'my_tenders';

$statusBadge = [
    'pending'  => 'warning',
    'live'     => 'success',
    'closed'   => 'info',
    'accepted' => 'primary',
    'rejected' => 'danger',
];
$filterLabels = [
    'all'      => 'All',
    'pending'  => 'Pending',
    'live'     => 'Live',
    'closed'   => 'Closed',
    'accepted' => 'Accepted',
    'rejected' => 'Rejected',
];
$filterIcons = [
    'all'      => 'list',
    'pending'  => 'clock',
    'live'     => 'radio',
    'closed'   => 'archive',
    'accepted' => 'handshake',
    'rejected' => 'x-circle',
];
$statusBorderColor = [
    'pending'  => 'var(--warning)',
    'live'     => 'var(--success)',
    'closed'   => 'var(--gray-300)',
    'accepted' => 'var(--secondary)',
    'rejected' => 'var(--danger)',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Tenders — SecureBid</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>

<!-- Cancel confirm modal -->
<div style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:500;align-items:center;justify-content:center;" id="cancelModal">
  <div style="background:white;border-radius:var(--radius-xl);padding:var(--space-8);max-width:420px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,.18);text-align:center;">
    <div style="width:56px;height:56px;background:rgba(245,158,11,.1);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto var(--space-4);">
      <i data-lucide="alert-triangle" style="width:26px;height:26px;color:#d97706;"></i>
    </div>
    <h3 style="font-size:var(--text-lg);font-weight:700;color:var(--primary);margin-bottom:var(--space-3);">Cancel This Tender?</h3>
    <p style="font-size:var(--text-sm);color:var(--gray-500);margin-bottom:var(--space-6);">The tender will be removed from the platform and cannot be restored. Any received bids will be discarded.</p>
    <div style="display:flex;gap:var(--space-3);justify-content:center;">
      <button class="btn btn-outline" onclick="closeCancelModal()">Keep Tender</button>
      <button class="btn btn-danger" id="confirmCancelBtn">Yes, Cancel It</button>
    </div>
  </div>
</div>

<div class="app-shell">

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <div>
          <div class="topbar-title">My Tenders</div>
          <div class="topbar-sub"><?= $counts['all'] ?> total</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="post_tender.php" class="btn btn-primary btn-sm" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="plus" style="width:15px;height:15px;"></i> New Tender
        </a>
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
        <?php foreach ($validFilters as $f): ?>
        <a href="?filter=<?= $f ?>" class="tab-item <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $filterIcons[$f] ?>" style="width:13px;height:13px;"></i>
          <?= $filterLabels[$f] ?>
          <span class="badge <?= $filter === $f ? 'badge-primary' : 'badge-info' ?>" style="font-size:11px;padding:1px 7px;"><?= $counts[$f] ?? 0 ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Results count -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-4);flex-wrap:wrap;gap:var(--space-3);">
        <p style="font-size:var(--text-sm);color:var(--gray-500);">
          Showing <strong style="color:var(--primary);"><?= count($tenders) ?></strong>
          <?= $filter === 'all' ? 'tender' : $filterLabels[$filter] . ' tender' ?><?= count($tenders) !== 1 ? 's' : '' ?>
        </p>
        <?php if (count($tenders) > 0): ?>
        <p style="font-size:var(--text-xs);color:var(--gray-400);display:flex;align-items:center;gap:var(--space-1);">
          <i data-lucide="user-x" style="width:12px;height:12px;"></i>
          Agencies see your tenders anonymously — your identity is never shown.
        </p>
        <?php endif; ?>
      </div>

      <!-- Tender list -->
      <?php if (empty($tenders)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="folder-open" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No <?= $filter === 'all' ? '' : $filterLabels[$filter] . ' ' ?>tenders yet</div>
        <?php if ($filter === 'all'): ?>
        <div class="empty-desc">You haven't posted any tenders yet. Create your first one to start receiving bids from verified agencies.</div>
        <a href="post_tender.php" class="btn btn-primary" style="margin-top:var(--space-4);display:inline-flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="plus" style="width:15px;height:15px;"></i> Post Your First Tender
        </a>
        <?php else: ?>
        <div class="empty-desc">No tenders with status "<?= $filterLabels[$filter] ?>" found.</div>
        <a href="?filter=all" class="btn btn-outline" style="margin-top:var(--space-4);">View All Tenders</a>
        <?php endif; ?>
      </div>

      <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:var(--space-4);">
        <?php foreach ($tenders as $t):
          $daysLeft = (int)ceil((strtotime($t['deadline']) - time()) / 86400);
          $borderColor = $statusBorderColor[$t['status']] ?? 'var(--gray-200)';
        ?>
        <div class="panel" style="padding:var(--space-5) var(--space-6);display:flex;gap:var(--space-5);align-items:flex-start;border-left:3px solid <?= $borderColor ?>;">

          <div style="flex:1;min-width:0;">
            <!-- Title row -->
            <div style="display:flex;align-items:center;gap:var(--space-2);flex-wrap:wrap;margin-bottom:var(--space-2);">
              <span style="font-size:var(--text-base);font-weight:700;color:var(--primary);"><?= e($t['title']) ?></span>
              <?php if ($t['is_high_ticket']): ?>
              <span class="badge" style="background:linear-gradient(90deg,#b45309,var(--accent));color:white;font-size:10px;display:inline-flex;align-items:center;gap:3px;">
                <i data-lucide="star" style="width:9px;height:9px;fill:currentColor;"></i> HT
              </span>
              <?php endif; ?>
            </div>

            <!-- Meta row -->
            <div style="display:flex;flex-wrap:wrap;gap:var(--space-4);font-size:var(--text-xs);color:var(--gray-500);margin-bottom:var(--space-4);">
              <span style="display:flex;align-items:center;gap:4px;">
                <i data-lucide="map-pin" style="width:11px;height:11px;"></i>
                <?= e($t['city']) ?><?= $t['state'] ? ', ' . e($t['state']) : '' ?>
              </span>
              <span style="display:flex;align-items:center;gap:4px;font-family:var(--font-mono);">
                <i data-lucide="indian-rupee" style="width:11px;height:11px;"></i>
                <?= number_format((float)$t['value_min']) ?> – <?= number_format((float)$t['value_max']) ?>/mo
              </span>
              <span style="display:flex;align-items:center;gap:4px;">
                <i data-lucide="users" style="width:11px;height:11px;"></i>
                <?= $t['num_guards'] ?> guard<?= $t['num_guards'] > 1 ? 's' : '' ?>
              </span>
              <span style="display:flex;align-items:center;gap:4px;">
                <i data-lucide="calendar-x" style="width:11px;height:11px;"></i>
                Deadline: <?= date('d M Y', strtotime($t['deadline'])) ?>
              </span>
              <span style="display:flex;align-items:center;gap:4px;">
                <i data-lucide="calendar" style="width:11px;height:11px;"></i>
                Posted: <?= date('d M Y', strtotime($t['created_at'])) ?>
              </span>
            </div>

            <!-- Mini stats -->
            <div style="display:flex;gap:var(--space-5);flex-wrap:wrap;">
              <div style="text-align:center;min-width:52px;">
                <div style="font-size:var(--text-xl);font-weight:800;color:var(--primary);line-height:1;"><?= $t['bid_count'] ?></div>
                <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:2px;">Total Bids</div>
              </div>
              <?php if ($t['shortlisted_count'] > 0): ?>
              <div style="text-align:center;min-width:52px;">
                <div style="font-size:var(--text-xl);font-weight:800;color:var(--accent);line-height:1;"><?= $t['shortlisted_count'] ?></div>
                <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:2px;">Shortlisted</div>
              </div>
              <?php endif; ?>
              <div style="text-align:center;min-width:52px;">
                <div style="font-size:var(--text-base);font-weight:800;color:var(--primary);line-height:1;"><?= $t['duration_months'] ?>mo</div>
                <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:2px;">Duration</div>
              </div>
              <?php if ($t['status'] === 'live'): ?>
              <div style="text-align:center;min-width:52px;">
                <div style="font-size:var(--text-base);font-weight:800;line-height:1;color:<?= $daysLeft <= 3 ? 'var(--danger)' : ($daysLeft <= 7 ? '#d97706' : 'var(--gray-400)') ?>;">
                  <?= $daysLeft > 0 ? $daysLeft . 'd' : 'Exp' ?>
                </div>
                <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:2px;">Remaining</div>
              </div>
              <?php endif; ?>
            </div>

            <!-- Status description -->
            <?php if ($t['status'] === 'pending'): ?>
            <div style="font-size:var(--text-xs);color:var(--gray-500);display:flex;align-items:center;gap:4px;margin-top:var(--space-3);">
              <i data-lucide="clock" style="width:12px;height:12px;color:#d97706;"></i>
              Under admin review — will go live within 24 hours.
            </div>
            <?php elseif ($t['status'] === 'live' && $t['bid_count'] === 0): ?>
            <div style="font-size:var(--text-xs);color:var(--gray-500);display:flex;align-items:center;gap:4px;margin-top:var(--space-3);">
              <i data-lucide="info" style="width:12px;height:12px;color:var(--accent);"></i>
              Live and visible to agencies. Waiting for first bid.
            </div>
            <?php elseif ($t['status'] === 'accepted'): ?>
            <div style="font-size:var(--text-xs);color:var(--gray-500);display:flex;align-items:center;gap:4px;margin-top:var(--space-3);">
              <i data-lucide="handshake" style="width:12px;height:12px;color:var(--secondary);"></i>
              Deal confirmed. Check your email for identity reveal details.
            </div>
            <?php endif; ?>
          </div>

          <!-- Right side -->
          <div style="display:flex;flex-direction:column;align-items:flex-end;gap:var(--space-3);flex-shrink:0;">
            <span class="badge badge-<?= $statusBadge[$t['status']] ?? 'info' ?>">
              <?= ucfirst($t['status']) ?>
            </span>
            <div style="display:flex;flex-direction:column;gap:var(--space-2);align-items:flex-end;">
              <?php if ($t['bid_count'] > 0): ?>
              <a href="view_bids.php?tender_id=<?= $t['id'] ?>" class="btn btn-sm" style="background:var(--accent);color:var(--primary);font-weight:700;display:flex;align-items:center;gap:var(--space-1);">
                <i data-lucide="eye" style="width:13px;height:13px;"></i> View Bids
                <span style="background:rgba(13,45,82,.15);border-radius:var(--radius-full);padding:1px 6px;font-size:.7rem;margin-left:2px;"><?= $t['bid_count'] ?></span>
              </a>
              <?php endif; ?>
              <?php if ($t['status'] === 'pending'): ?>
              <button class="btn btn-danger btn-sm" style="display:flex;align-items:center;gap:var(--space-1);"
                      onclick="openCancelModal(<?= $t['id'] ?>)">
                <i data-lucide="x" style="width:13px;height:13px;"></i> Cancel
              </button>
              <?php endif; ?>
            </div>
          </div>

        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- Hidden cancel form -->
<form method="POST" action="<?= APP_URL ?>/api/tenders.php" id="cancelForm" style="display:none;">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="cancel_tender">
  <input type="hidden" name="tender_id" id="cancelTenderId">
</form>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function(){
  function openCancelModal(tenderId) {
    document.getElementById('cancelTenderId').value = tenderId;
    const m = document.getElementById('cancelModal');
    m.style.display = 'flex';
  }
  function closeCancelModal() {
    document.getElementById('cancelModal').style.display = 'none';
  }
  window.openCancelModal  = openCancelModal;
  window.closeCancelModal = closeCancelModal;

  document.getElementById('confirmCancelBtn').addEventListener('click', function(){
    document.getElementById('cancelForm').submit();
  });
  document.getElementById('cancelModal').addEventListener('click', function(e){
    if (e.target === this) closeCancelModal();
  });
})();
</script>
</body>
</html>
