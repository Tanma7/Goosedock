<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db  = getDB();
$uid = currentUserId();

/* ── Load tender (must belong to this client) ────────────────────────────── */
$tenderId = (int)($_GET['tender_id'] ?? 0);
if (!$tenderId) { setFlash('danger', 'Invalid tender.'); redirect('client/my_tenders.php'); }

$tender = $db->prepare("SELECT * FROM tenders WHERE id = ? AND client_id = ?");
$tender->execute([$tenderId, $uid]);
$tender = $tender->fetch();
if (!$tender) { setFlash('danger', 'Tender not found.'); redirect('client/my_tenders.php'); }

/* ── Sort ─────────────────────────────────────────────────────────────────── */
$sort      = $_GET['sort'] ?? 'price_asc';
$sortLabel = ['price_asc' => 'Lowest Price', 'price_desc' => 'Highest Price', 'newest' => 'Newest First'];
$orderBy   = match($sort) {
    'price_desc' => 'b.quoted_price DESC',
    'newest'     => 'b.created_at DESC',
    default      => 'b.quoted_price ASC',
};

/* ── Load bids (fully anonymous) ─────────────────────────────────────────── */
$bids = $db->prepare(
    "SELECT b.id, b.quoted_price, b.num_guards, b.start_date, b.shift_coverage,
            b.terms, b.status, b.created_at,
            a.rating, a.city AS agency_city,
            CONCAT('Agency #', UPPER(SUBSTR(HEX(b.agency_id * 9834), 1, 4))) AS anon_label
     FROM bids b
     JOIN agencies a ON a.user_id = b.agency_id
     WHERE b.tender_id = ?
     ORDER BY $orderBy"
);
$bids->execute([$tenderId]);
$bids = $bids->fetchAll();

/* ── Has a deal already been accepted? ───────────────────────────────────── */
$hasAccepted = $db->prepare("SELECT id FROM accepted_deals WHERE tender_id = ?");
$hasAccepted->execute([$tenderId]);
$hasAccepted = (bool)$hasAccepted->fetch();

/* ── Lowest-price bid ID (for badge) ─────────────────────────────────────── */
$lowestId = null;
if (!empty($bids)) {
    $prices  = array_column($bids, 'quoted_price', 'id');
    asort($prices);
    $lowestId = array_key_first($prices);
}

$isPrem = isPremium();
$flash  = getFlash();
$activeNav = 'my_tenders';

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
$tenderStatusBadge = [
    'live'     => 'success',
    'pending'  => 'warning',
    'accepted' => 'primary',
    'closed'   => 'info',
    'rejected' => 'danger',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>View Bids — SecureBid</title>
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
          <div class="topbar-title">Bids Received</div>
          <div class="topbar-sub"><?= count($bids) ?> bid<?= count($bids) !== 1 ? 's' : '' ?> for this tender</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="my_tenders.php" class="btn btn-outline btn-sm" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Back to Tenders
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

      <!-- Tender summary card -->
      <div style="background:linear-gradient(135deg,var(--primary) 0%,var(--secondary) 100%);border-radius:var(--radius-xl);padding:var(--space-5) var(--space-6);margin-bottom:var(--space-5);">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:var(--space-4);flex-wrap:wrap;margin-bottom:var(--space-3);">
          <div style="display:flex;align-items:center;gap:var(--space-3);flex-wrap:wrap;">
            <i data-lucide="file-text" style="width:18px;height:18px;color:rgba(255,255,255,.6);flex-shrink:0;"></i>
            <span style="font-size:var(--text-base);font-weight:700;color:white;"><?= e($tender['title']) ?></span>
          </div>
          <span class="badge badge-<?= $tenderStatusBadge[$tender['status']] ?? 'info' ?>" style="display:inline-flex;align-items:center;gap:4px;">
            <i data-lucide="circle" style="width:7px;height:7px;fill:currentColor;"></i>
            <?= ucfirst($tender['status']) ?>
          </span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:var(--space-4) var(--space-6);font-size:var(--text-sm);color:rgba(255,255,255,.75);">
          <span style="display:inline-flex;align-items:center;gap:5px;">
            <i data-lucide="map-pin" style="width:13px;height:13px;"></i> <?= e($tender['city']) ?>, <?= e($tender['state']) ?>
          </span>
          <span style="display:inline-flex;align-items:center;gap:5px;">
            <i data-lucide="indian-rupee" style="width:13px;height:13px;"></i> &#8377;<?= number_format((float)$tender['value_min']) ?> – &#8377;<?= number_format((float)$tender['value_max']) ?>
          </span>
          <span style="display:inline-flex;align-items:center;gap:5px;">
            <i data-lucide="calendar-x" style="width:13px;height:13px;"></i> Deadline: <?= date('d M Y', strtotime($tender['deadline'])) ?>
          </span>
          <span style="display:inline-flex;align-items:center;gap:5px;">
            <i data-lucide="users" style="width:13px;height:13px;"></i> Guards needed: <?= (int)$tender['num_guards'] ?>
          </span>
        </div>
      </div>

      <!-- Deal accepted notice -->
      <?php if ($hasAccepted): ?>
      <div class="alert alert-success" style="margin-bottom:var(--space-5);">
        <i data-lucide="check-circle-2" style="width:16px;height:16px;flex-shrink:0;"></i>
        <span>
          You have accepted a bid for this tender. The deal is pending admin approval.
          <a href="../payment_confirmation.php?tender_id=<?= $tenderId ?>" style="color:var(--success);font-weight:700;margin-left:6px;display:inline-flex;align-items:center;gap:4px;">
            View Deal Status <i data-lucide="arrow-right" style="width:13px;height:13px;"></i>
          </a>
        </span>
      </div>
      <?php endif; ?>

      <!-- Anonymity notice -->
      <?php if (!empty($bids)): ?>
      <div style="background:linear-gradient(135deg,rgba(13,45,82,.06),rgba(46,117,182,.08));border:1px solid rgba(46,117,182,.2);border-radius:var(--radius-lg);padding:var(--space-3) var(--space-5);font-size:var(--text-sm);color:var(--secondary);display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-4);">
        <i data-lucide="user-x" style="width:16px;height:16px;flex-shrink:0;opacity:.8;"></i>
        Agency identities are fully anonymous. Names are revealed only after both parties complete the platform commission payment.
      </div>
      <?php endif; ?>

      <!-- Sort bar -->
      <?php if (!empty($bids)): ?>
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:var(--space-3);margin-bottom:var(--space-4);">
        <span style="font-size:var(--text-sm);color:var(--gray-500);display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="list" style="width:14px;height:14px;color:var(--accent);"></i>
          Showing <?= count($bids) ?> bid<?= count($bids) !== 1 ? 's' : '' ?>
          <?php if ($sort === 'price_asc'): ?> — sorted by lowest price<?php endif; ?>
        </span>
        <form method="GET" style="display:inline;">
          <input type="hidden" name="tender_id" value="<?= $tenderId ?>">
          <select name="sort" class="form-control" style="width:auto;padding:6px 12px;font-size:var(--text-sm);" onchange="this.form.submit()">
            <option value="price_asc"  <?= $sort === 'price_asc'  ? 'selected' : '' ?>>Lowest Price First</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Highest Price First</option>
            <option value="newest"     <?= $sort === 'newest'     ? 'selected' : '' ?>>Newest First</option>
          </select>
        </form>
      </div>
      <?php endif; ?>

      <!-- Bid cards -->
      <?php if (empty($bids)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="inbox" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No bids received yet</div>
        <div class="empty-desc">Agencies will start submitting bids once your tender is live and visible to them.</div>
      </div>

      <?php else: foreach ($bids as $b):
        $bStatus   = $b['status'];
        $isLowest  = ($b['id'] == $lowestId) && count($bids) > 1;
        $canAccept = !$hasAccepted && $tender['status'] === 'live' && $bStatus === 'submitted';
        $ratingNum = (float)$b['rating'];
        $fullStars = (int)floor($ratingNum);
        $halfStar  = ($ratingNum - $fullStars) >= 0.5;

        $barColors = [
            'submitted'   => 'var(--secondary)',
            'shortlisted' => 'var(--accent)',
            'accepted'    => 'var(--success)',
            'rejected'    => 'var(--gray-300)',
            'withdrawn'   => 'var(--gray-300)',
        ];
        $barColor = $barColors[$bStatus] ?? 'var(--gray-300)';
      ?>
      <div style="background:white;border:1.5px solid var(--gray-200);border-radius:var(--radius-xl);margin-bottom:var(--space-4);overflow:hidden;display:flex;transition:box-shadow .18s;" onmouseover="this.style.boxShadow='0 4px 18px rgba(13,45,82,.10)'" onmouseout="this.style.boxShadow='none'">
        <div style="width:4px;flex-shrink:0;background:<?= $barColor ?>;"></div>
        <div style="flex:1;padding:0;">

          <!-- Card head -->
          <div style="padding:var(--space-4) var(--space-5) var(--space-3);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:var(--space-3);border-bottom:1px solid var(--gray-100);">
            <div style="display:flex;align-items:center;gap:var(--space-3);flex-wrap:wrap;">
              <div style="display:flex;align-items:center;gap:var(--space-2);">
                <i data-lucide="building-2" style="width:15px;height:15px;color:var(--accent);"></i>
                <span style="font-size:var(--text-base);font-weight:700;color:var(--primary);"><?= e($b['anon_label']) ?></span>
              </div>
              <?php if ($isLowest): ?>
              <span style="background:var(--accent);color:var(--primary);font-size:var(--text-xs);font-weight:700;padding:2px 9px;border-radius:var(--radius-full);letter-spacing:.4px;display:inline-flex;align-items:center;gap:3px;">
                <i data-lucide="trophy" style="width:10px;height:10px;"></i> LOWEST PRICE
              </span>
              <?php endif; ?>
              <span class="badge badge-<?= $statusBadge[$bStatus] ?? 'info' ?>" style="display:inline-flex;align-items:center;gap:4px;">
                <i data-lucide="<?= $statusIcon[$bStatus] ?? 'info' ?>" style="width:11px;height:11px;"></i>
                <?= ucfirst($bStatus) ?>
              </span>
            </div>
            <div style="text-align:right;">
              <div style="font-size:var(--text-xl);font-weight:800;color:var(--primary);font-family:var(--font-mono);">&#8377;<?= number_format((float)$b['quoted_price']) ?></div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);">Quoted price</div>
            </div>
          </div>

          <!-- Details grid -->
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:var(--space-4);padding:var(--space-4) var(--space-5);">
            <div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px;display:flex;align-items:center;gap:4px;">
                <i data-lucide="users" style="width:11px;height:11px;"></i> Guards Offered
              </div>
              <div style="font-size:var(--text-sm);font-weight:600;color:var(--primary);"><?= (int)$b['num_guards'] ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px;display:flex;align-items:center;gap:4px;">
                <i data-lucide="calendar-check" style="width:11px;height:11px;"></i> Proposed Start
              </div>
              <div style="font-size:var(--text-sm);font-weight:600;color:var(--primary);"><?= $b['start_date'] ? date('d M Y', strtotime($b['start_date'])) : '—' ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px;display:flex;align-items:center;gap:4px;">
                <i data-lucide="clock" style="width:11px;height:11px;"></i> Shift Coverage
              </div>
              <div style="font-size:var(--text-sm);font-weight:600;color:var(--primary);"><?= e($b['shift_coverage'] ?: '—') ?></div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px;display:flex;align-items:center;gap:4px;">
                <i data-lucide="star" style="width:11px;height:11px;"></i> Platform Rating
              </div>
              <div style="font-size:var(--text-sm);font-weight:600;color:var(--primary);display:flex;align-items:center;gap:var(--space-1);">
                <span style="color:var(--accent);display:inline-flex;gap:1px;">
                  <?php for ($s = 1; $s <= 5; $s++): ?>
                    <?php if ($s <= $fullStars): ?>
                    <i data-lucide="star" style="width:12px;height:12px;fill:currentColor;"></i>
                    <?php elseif ($s == $fullStars + 1 && $halfStar): ?>
                    <i data-lucide="star-half" style="width:12px;height:12px;fill:currentColor;"></i>
                    <?php else: ?>
                    <i data-lucide="star" style="width:12px;height:12px;opacity:.25;"></i>
                    <?php endif; ?>
                  <?php endfor; ?>
                </span>
                <span style="font-size:var(--text-xs);color:var(--gray-400);"><?= number_format($ratingNum, 1) ?>/5.0</span>
              </div>
            </div>
            <div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px;display:flex;align-items:center;gap:4px;">
                <i data-lucide="calendar" style="width:11px;height:11px;"></i> Submitted
              </div>
              <div style="font-size:var(--text-sm);font-weight:600;color:var(--primary);"><?= date('d M Y', strtotime($b['created_at'])) ?></div>
            </div>
          </div>

          <!-- Terms / Notes -->
          <?php if (!empty($b['terms'])): ?>
          <div style="padding:0 var(--space-5) var(--space-4);border-top:1px solid var(--gray-100);">
            <div style="font-size:var(--text-xs);color:var(--gray-400);text-transform:uppercase;letter-spacing:.5px;margin:var(--space-3) 0 var(--space-2);display:flex;align-items:center;gap:4px;">
              <i data-lucide="sticky-note" style="width:11px;height:11px;"></i> Terms &amp; Notes from Agency
            </div>
            <div style="font-size:var(--text-sm);color:var(--gray-700);line-height:1.55;"><?= nl2br(e($b['terms'])) ?></div>
          </div>
          <?php endif; ?>

          <!-- Actions -->
          <?php if ($canAccept || $bStatus === 'accepted'): ?>
          <div style="padding:var(--space-3) var(--space-5) var(--space-4);display:flex;gap:var(--space-2);flex-wrap:wrap;">
            <?php if ($canAccept): ?>
            <button type="button" class="btn btn-primary" style="display:flex;align-items:center;gap:var(--space-2);"
                    onclick="openAcceptModal(<?= (int)$b['id'] ?>, '<?= e(addslashes($b['anon_label'])) ?>', '<?= number_format((float)$b['quoted_price']) ?>')">
              <i data-lucide="check-circle-2" style="width:15px;height:15px;"></i> Accept This Bid
            </button>
            <?php endif; ?>
            <?php if ($bStatus === 'accepted'): ?>
            <a href="../payment_confirmation.php?tender_id=<?= $tenderId ?>" class="btn" style="background:var(--accent);color:var(--primary);font-weight:700;display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="handshake" style="width:15px;height:15px;"></i> View Deal
            </a>
            <?php endif; ?>
          </div>
          <?php endif; ?>

        </div>
      </div>
      <?php endforeach; endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- Accept confirm modal -->
<div style="display:none;position:fixed;inset:0;background:rgba(13,45,82,.45);z-index:1100;align-items:center;justify-content:center;" id="acceptModal">
  <div style="background:white;border-radius:var(--radius-xl);padding:var(--space-8) var(--space-7) var(--space-6);max-width:440px;width:90%;text-align:center;box-shadow:0 8px 40px rgba(13,45,82,.22);">
    <div style="width:56px;height:56px;background:var(--success-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto var(--space-4);">
      <i data-lucide="handshake" style="width:26px;height:26px;color:var(--success);"></i>
    </div>
    <div style="font-size:var(--text-lg);font-weight:700;color:var(--primary);margin-bottom:var(--space-2);">Accept this bid?</div>
    <div style="font-size:var(--text-sm);color:var(--gray-500);margin-bottom:var(--space-4);">
      You are about to accept the bid from <strong id="acceptAnonLabel"></strong>.
    </div>
    <div style="font-size:var(--text-2xl);font-weight:800;color:var(--primary);margin:var(--space-2) 0 var(--space-4);font-family:var(--font-mono);" id="acceptPriceDisplay"></div>
    <div style="background:#fef3c7;border:1px solid #f59e0b;border-radius:var(--radius-lg);padding:var(--space-3) var(--space-4);font-size:var(--text-xs);color:#92400e;display:flex;align-items:flex-start;gap:var(--space-2);margin-bottom:var(--space-5);text-align:left;">
      <i data-lucide="alert-triangle" style="width:14px;height:14px;flex-shrink:0;margin-top:1px;"></i>
      All other bids will be rejected. Both parties will be charged a platform commission once the deal is approved by admin.
    </div>
    <div style="display:flex;gap:var(--space-3);justify-content:center;">
      <button class="btn btn-outline" onclick="closeAcceptModal()" style="display:flex;align-items:center;gap:var(--space-2);">
        <i data-lucide="x" style="width:14px;height:14px;"></i> Cancel
      </button>
      <button class="btn btn-primary" id="confirmAcceptBtn" style="display:flex;align-items:center;gap:var(--space-2);">
        <i data-lucide="check-circle-2" style="width:14px;height:14px;"></i> Confirm &amp; Accept
      </button>
    </div>
  </div>
</div>

<!-- Hidden accept form -->
<form method="POST" action="<?= APP_URL ?>/api/bids.php" id="acceptForm" style="display:none;">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="accept_bid">
  <input type="hidden" name="bid_id" id="acceptBidId">
  <input type="hidden" name="tender_id" value="<?= $tenderId ?>">
</form>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function openAcceptModal(bidId, anonLabel, price) {
  document.getElementById('acceptBidId').value = bidId;
  document.getElementById('acceptAnonLabel').textContent = anonLabel;
  document.getElementById('acceptPriceDisplay').textContent = '₹' + price;
  const m = document.getElementById('acceptModal');
  m.style.display = 'flex';
  lucide.createIcons();
}
function closeAcceptModal() {
  document.getElementById('acceptModal').style.display = 'none';
}
document.getElementById('confirmAcceptBtn').addEventListener('click', function () {
  this.textContent = 'Processing…';
  this.disabled = true;
  document.getElementById('acceptForm').submit();
});
document.getElementById('acceptModal').addEventListener('click', function (e) {
  if (e.target === this) closeAcceptModal();
});
</script>
</body>
</html>
