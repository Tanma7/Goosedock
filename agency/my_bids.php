<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db  = getDB();
$uid = currentUserId();

/* ── Filter ──────────────────────────────────────────────────────────────── */
$filter = $_GET['filter'] ?? 'all';
$valid  = ['all', 'submitted', 'shortlisted', 'accepted', 'rejected'];
if (!in_array($filter, $valid, true)) $filter = 'all';

$where = $filter === 'all' ? '' : "AND b.status = '$filter'";

$bids = $db->prepare(
    "SELECT b.id, b.quoted_price, b.status, b.created_at, b.notes,
            t.id AS tender_id, t.title, t.city, t.deadline,
            t.value_min, t.value_max, t.status AS tender_status,
            t.security_type
     FROM bids b
     JOIN tenders t ON t.id = b.tender_id
     WHERE b.agency_id = ? $where
     ORDER BY b.created_at DESC"
);
$bids->execute([$uid]);
$bids = $bids->fetchAll();

/* ── Tab counts ──────────────────────────────────────────────────────────── */
$counts = [];
$allCount = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ?");
$allCount->execute([$uid]);
$counts['all'] = (int)$allCount->fetchColumn();

foreach (['submitted', 'shortlisted', 'accepted', 'rejected'] as $s) {
    $st = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND status = ?");
    $st->execute([$uid, $s]);
    $counts[$s] = (int)$st->fetchColumn();
}

/* ── Monthly bid usage ───────────────────────────────────────────────────── */
$isPrem = isPremium();
$mu = $db->prepare(
    "SELECT COUNT(*) FROM bids
     WHERE agency_id = ?
       AND MONTH(created_at) = MONTH(NOW())
       AND YEAR(created_at)  = YEAR(NOW())"
);
$mu->execute([$uid]);
$monthUsed = (int)$mu->fetchColumn();

$flash     = getFlash();
$activeNav = 'my_bids';

/* ── Status maps ─────────────────────────────────────────────────────────── */
$statusBadge = [
    'submitted'   => 'info',
    'shortlisted' => 'warning',
    'accepted'    => 'success',
    'rejected'    => 'danger',
    'withdrawn'   => 'danger',
];
$statusIcon = [
    'submitted'   => 'send',
    'shortlisted' => 'star',
    'accepted'    => 'check-circle-2',
    'rejected'    => 'x-circle',
    'withdrawn'   => 'ban',
];
$statusMsg = [
    'submitted'   => 'Your bid is under client review.',
    'shortlisted' => 'You have been shortlisted — client may contact you soon.',
    'accepted'    => 'Congratulations! Your bid was accepted.',
    'rejected'    => 'This bid was not selected.',
    'withdrawn'   => 'You withdrew this bid.',
];
$statusMsgBg = [
    'submitted'   => 'var(--gray-50)',
    'shortlisted' => '#fef3c7',
    'accepted'    => 'var(--success-light)',
    'rejected'    => '#fee2e2',
    'withdrawn'   => '#fee2e2',
];
$statusMsgColor = [
    'submitted'   => 'var(--gray-500)',
    'shortlisted' => '#92400e',
    'accepted'    => 'var(--success)',
    'rejected'    => 'var(--danger)',
    'withdrawn'   => 'var(--danger)',
];
$barColor = [
    'submitted'   => 'var(--secondary)',
    'shortlisted' => 'var(--accent)',
    'accepted'    => 'var(--success)',
    'rejected'    => 'var(--danger)',
    'withdrawn'   => 'var(--gray-300)',
];

$filterIcons = [
    'all'         => 'list',
    'submitted'   => 'send',
    'shortlisted' => 'star',
    'accepted'    => 'check-circle-2',
    'rejected'    => 'x-circle',
];
$filterLabels = [
    'all'         => 'All Bids',
    'submitted'   => 'Submitted',
    'shortlisted' => 'Shortlisted',
    'accepted'    => 'Accepted',
    'rejected'    => 'Rejected',
];

/* ── Days left helper ────────────────────────────────────────────────────── */
function bidDaysLeft(string $deadline): int {
    return (int)ceil((strtotime($deadline) - time()) / 86400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Bids — SecureBid</title>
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
          <div class="topbar-title">My Bids</div>
          <div class="topbar-sub"><?= $counts['all'] ?> bid<?= $counts['all'] !== 1 ? 's' : '' ?> submitted</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="browse_tenders.php" class="btn btn-primary btn-sm" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="search" style="width:15px;height:15px;"></i> Browse Tenders
        </a>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-5);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Usage bar (free plan only) -->
      <?php if (!$isPrem):
        $pct = min(100, (int)($monthUsed / NORMAL_BID_LIMIT * 100));
      ?>
      <div class="panel" style="padding:var(--space-4) var(--space-5);margin-bottom:var(--space-5);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-2);">
          <span style="font-size:var(--text-sm);font-weight:600;color:var(--primary);display:flex;align-items:center;gap:var(--space-2);">
            <i data-lucide="bar-chart-2" style="width:15px;height:15px;color:var(--accent);"></i>
            Monthly Bid Limit
          </span>
          <span style="font-size:var(--text-xs);color:var(--gray-500);">
            <?= $monthUsed ?> / <?= NORMAL_BID_LIMIT ?> used
            &nbsp;&middot;&nbsp;
            <a href="<?= APP_URL ?>/upgrade.php" style="color:var(--accent);font-weight:600;">Upgrade for unlimited</a>
          </span>
        </div>
        <div class="progress">
          <div class="progress-bar <?= $pct >= 100 ? 'pb-full' : ($pct >= 80 ? 'pb-warn' : '') ?>"
               style="width:<?= $pct ?>%;"></div>
        </div>
      </div>
      <?php endif; ?>

      <!-- Filter tabs -->
      <div class="tab-bar" style="margin-bottom:var(--space-5);">
        <?php foreach ($filterLabels as $key => $label): ?>
        <a href="?filter=<?= $key ?>" class="tab-item <?= $filter === $key ? 'active' : '' ?>">
          <i data-lucide="<?= $filterIcons[$key] ?>" style="width:13px;height:13px;"></i>
          <?= $label ?>
          <span class="badge <?= $filter === $key ? 'badge-primary' : 'badge-info' ?>" style="font-size:11px;padding:1px 7px;"><?= $counts[$key] ?? 0 ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Bid cards -->
      <?php if (empty($bids)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="file-text" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No <?= $filter === 'all' ? '' : $filter . ' ' ?>bids yet</div>
        <div class="empty-desc">
          <?php if ($filter === 'all'): ?>
            You haven't submitted any bids. Browse open tenders to get started.
          <?php elseif ($filter === 'shortlisted'): ?>
            No shortlisted bids — keep submitting competitive quotes!
          <?php elseif ($filter === 'accepted'): ?>
            No accepted bids yet. Shortlisted bids are one step away from acceptance.
          <?php elseif ($filter === 'rejected'): ?>
            No rejected bids. Great going!
          <?php else: ?>
            No <?= $filter ?> bids found.
          <?php endif; ?>
        </div>
        <a href="browse_tenders.php" class="btn btn-primary" style="margin-top:var(--space-4);display:inline-flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="search" style="width:15px;height:15px;"></i> Browse Tenders
        </a>
      </div>

      <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:var(--space-4);">
        <?php foreach ($bids as $b):
          $dLeft          = bidDaysLeft($b['deadline']);
          $deadlinePassed = $dLeft <= 0;
          $bStatus        = $b['status'];

          $chipBg    = $deadlinePassed ? 'var(--gray-100)' : ($dLeft <= 3 ? '#fee2e2' : ($dLeft <= 7 ? '#fef3c7' : '#d1fae5'));
          $chipColor = $deadlinePassed ? 'var(--gray-400)' : ($dLeft <= 3 ? 'var(--danger)' : ($dLeft <= 7 ? '#92400e' : 'var(--success)'));
          $chipText  = $deadlinePassed ? 'Deadline passed' : ($dLeft === 1 ? '1 day left' : "{$dLeft} days left");
        ?>
        <div style="background:white;border:1.5px solid var(--gray-200);border-radius:var(--radius-xl);overflow:hidden;display:flex;transition:box-shadow .18s;" onmouseover="this.style.boxShadow='0 4px 18px rgba(13,45,82,.10)'" onmouseout="this.style.boxShadow='none'">
          <div style="width:4px;flex-shrink:0;background:<?= $barColor[$bStatus] ?? 'var(--gray-300)' ?>;"></div>
          <div style="flex:1;padding:var(--space-4) var(--space-5);display:flex;gap:var(--space-5);align-items:flex-start;flex-wrap:wrap;">

            <!-- Info column -->
            <div style="flex:1;min-width:220px;">
              <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-2);line-height:1.3;">
                <a href="tender_detail.php?id=<?= (int)$b['tender_id'] ?>" style="color:inherit;text-decoration:none;" onmouseover="this.style.color='var(--secondary)'" onmouseout="this.style.color='var(--primary)'">
                  <?= e($b['title']) ?>
                </a>
              </div>
              <div style="display:flex;flex-wrap:wrap;gap:var(--space-2) var(--space-4);font-size:var(--text-xs);color:var(--gray-500);margin-bottom:var(--space-3);">
                <span style="display:inline-flex;align-items:center;gap:4px;">
                  <i data-lucide="map-pin" style="width:11px;height:11px;"></i> <?= e($b['city']) ?>
                </span>
                <span style="display:inline-flex;align-items:center;gap:4px;">
                  <i data-lucide="shield" style="width:11px;height:11px;"></i> <?= e($b['security_type'] ?? '—') ?>
                </span>
                <span style="display:inline-flex;align-items:center;gap:4px;font-family:var(--font-mono);">
                  <i data-lucide="indian-rupee" style="width:11px;height:11px;"></i>
                  <?= number_format((float)$b['value_min']) ?>–<?= number_format((float)$b['value_max']) ?>
                </span>
                <span style="display:inline-flex;align-items:center;gap:4px;">
                  <i data-lucide="calendar-x" style="width:11px;height:11px;"></i> Deadline: <?= date('d M Y', strtotime($b['deadline'])) ?>
                </span>
                <span style="display:inline-flex;align-items:center;gap:4px;">
                  <i data-lucide="calendar" style="width:11px;height:11px;"></i> Submitted: <?= date('d M Y', strtotime($b['created_at'])) ?>
                </span>
              </div>

              <!-- Status message -->
              <div style="display:inline-flex;align-items:center;gap:var(--space-2);padding:5px 12px;border-radius:var(--radius-lg);font-size:var(--text-xs);background:<?= $statusMsgBg[$bStatus] ?? 'var(--gray-50)' ?>;color:<?= $statusMsgColor[$bStatus] ?? 'var(--gray-500)' ?>;">
                <i data-lucide="<?= $statusIcon[$bStatus] ?? 'info' ?>" style="width:12px;height:12px;flex-shrink:0;"></i>
                <?= $statusMsg[$bStatus] ?? ucfirst($bStatus) ?>
              </div>
            </div>

            <!-- Right column -->
            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:var(--space-2);min-width:160px;">
              <div style="font-size:var(--text-xl);font-weight:800;color:var(--primary);font-family:var(--font-mono);text-align:right;">
                &#8377;<?= number_format((float)$b['quoted_price']) ?>
                <div style="font-size:var(--text-xs);font-weight:400;color:var(--gray-400);">Your quoted price</div>
              </div>

              <span class="badge badge-<?= $statusBadge[$bStatus] ?? 'info' ?>" style="display:inline-flex;align-items:center;gap:4px;">
                <i data-lucide="<?= $statusIcon[$bStatus] ?? 'info' ?>" style="width:11px;height:11px;"></i>
                <?= ucfirst($bStatus) ?>
              </span>

              <span style="display:inline-flex;align-items:center;gap:4px;font-size:var(--text-xs);font-weight:600;padding:3px 10px;border-radius:var(--radius-full);background:<?= $chipBg ?>;color:<?= $chipColor ?>;">
                <i data-lucide="clock" style="width:11px;height:11px;"></i> <?= $chipText ?>
              </span>

              <!-- Actions -->
              <?php if ($bStatus === 'submitted' && !$deadlinePassed): ?>
              <div style="display:flex;gap:var(--space-2);margin-top:var(--space-1);">
                <a href="submit_bid.php?tender_id=<?= (int)$b['tender_id'] ?>&edit=1" class="btn btn-outline btn-sm" style="display:flex;align-items:center;gap:4px;">
                  <i data-lucide="pencil" style="width:12px;height:12px;"></i> Edit
                </a>
                <button type="button" class="btn btn-danger btn-sm" style="display:flex;align-items:center;gap:4px;"
                        onclick="openWithdrawModal(<?= (int)$b['id'] ?>, '<?= e(addslashes($b['title'])) ?>')">
                  <i data-lucide="ban" style="width:12px;height:12px;"></i> Withdraw
                </button>
              </div>
              <?php endif; ?>

              <?php if ($bStatus === 'accepted'): ?>
              <a href="../payment_confirmation.php?tender_id=<?= (int)$b['tender_id'] ?>" class="btn btn-sm" style="background:var(--accent);color:var(--primary);font-weight:700;display:flex;align-items:center;gap:4px;margin-top:var(--space-1);">
                <i data-lucide="handshake" style="width:13px;height:13px;"></i> View Deal
              </a>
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

<!-- Withdraw confirm modal -->
<div style="display:none;position:fixed;inset:0;background:rgba(13,45,82,.45);z-index:1100;align-items:center;justify-content:center;" id="withdrawModal">
  <div style="background:white;border-radius:var(--radius-xl);padding:var(--space-8) var(--space-7) var(--space-6);max-width:420px;width:90%;text-align:center;box-shadow:0 8px 40px rgba(13,45,82,.22);">
    <div style="width:56px;height:56px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto var(--space-4);">
      <i data-lucide="alert-triangle" style="width:26px;height:26px;color:var(--danger);"></i>
    </div>
    <div style="font-size:var(--text-lg);font-weight:700;color:var(--primary);margin-bottom:var(--space-2);">Withdraw this bid?</div>
    <div style="font-size:var(--text-sm);color:var(--gray-500);margin-bottom:var(--space-6);" id="withdrawBidName">
      This action cannot be undone. Your bid will be permanently withdrawn from this tender.
    </div>
    <div style="display:flex;gap:var(--space-3);justify-content:center;">
      <button class="btn btn-outline" onclick="closeWithdrawModal()" style="display:flex;align-items:center;gap:var(--space-2);">
        <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Keep Bid
      </button>
      <button class="btn btn-danger" id="confirmWithdrawBtn" style="display:flex;align-items:center;gap:var(--space-2);">
        <i data-lucide="ban" style="width:14px;height:14px;"></i> Yes, Withdraw
      </button>
    </div>
  </div>
</div>

<!-- Hidden withdraw form -->
<form method="POST" action="<?= APP_URL ?>/api/bids.php" id="withdrawForm" style="display:none;">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="withdraw_bid">
  <input type="hidden" name="bid_id" id="withdrawBidId">
</form>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function openWithdrawModal(bidId, title) {
  document.getElementById('withdrawBidId').value = bidId;
  document.getElementById('withdrawBidName').textContent =
    'You are withdrawing your bid for "' + title + '". This cannot be undone.';
  const m = document.getElementById('withdrawModal');
  m.style.display = 'flex';
  lucide.createIcons();
}
function closeWithdrawModal() {
  document.getElementById('withdrawModal').style.display = 'none';
}
document.getElementById('confirmWithdrawBtn').addEventListener('click', function () {
  this.textContent = 'Withdrawing…';
  this.disabled = true;
  document.getElementById('withdrawForm').submit();
});
document.getElementById('withdrawModal').addEventListener('click', function (e) {
  if (e.target === this) closeWithdrawModal();
});
</script>
</body>
</html>
