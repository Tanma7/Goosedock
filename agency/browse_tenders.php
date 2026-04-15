<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Filters ─────────────────────────────────────────────── */
$search    = trim($_GET['search']     ?? '');
$city      = trim($_GET['city']       ?? '');
$type      = trim($_GET['type']       ?? '');
$budgetMin = (int)($_GET['budget_min'] ?? 0);
$budgetMax = (int)($_GET['budget_max'] ?? 0);
$sort      = in_array($_GET['sort'] ?? '', ['newest','deadline','budget_low','budget_high']) ? $_GET['sort'] : 'newest';

$where = "WHERE t.status = 'live'";
if (!$isPrem) $where .= " AND t.is_high_ticket = 0";
if ($city)    $where .= " AND t.city LIKE "     . $db->quote('%' . $city   . '%');
if ($search)  $where .= " AND t.title LIKE "    . $db->quote('%' . $search . '%');
if ($type)    $where .= " AND t.security_type = " . $db->quote($type);
if ($budgetMin > 0) $where .= " AND t.value_max >= $budgetMin";
if ($budgetMax > 0) $where .= " AND t.value_min <= $budgetMax";

$prioritySort = "(SELECT u.plan_type='premium' FROM users u WHERE u.id=t.client_id) DESC";
$orderBy = match($sort) {
    'deadline'    => "ORDER BY $prioritySort, t.deadline ASC",
    'budget_low'  => "ORDER BY $prioritySort, t.value_min ASC",
    'budget_high' => "ORDER BY $prioritySort, t.value_max DESC",
    default       => "ORDER BY $prioritySort, t.created_at DESC",
};

$tenders = $db->query(
    "SELECT t.id, t.title, t.security_type, t.city, t.state, t.num_guards, t.shift_type,
            t.value_min, t.value_max, t.deadline, t.duration_months, t.is_high_ticket, t.created_at,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count,
            (SELECT id FROM bids WHERE tender_id = t.id AND agency_id = $uid) AS my_bid_id
     FROM tenders t $where $orderBy"
)->fetchAll();

$hiddenCount = 0;
if (!$isPrem) {
    $hiddenCount = (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='live' AND is_high_ticket=1")->fetchColumn();
}

$securityTypes = [
    'Unarmed Guard','Armed Guard','CCTV Monitoring','Event Security',
    'Corporate Security','Retail Security','Bank Security','Industrial Security','VIP Protection',
];

$flash = getFlash();
$hasFilters = $search || $city || $type || $budgetMin || $budgetMax || $sort !== 'newest';
$activeNav  = 'browse_tenders';

/* ── Deadline urgency helper ─────────────────────────────── */
function daysLeft(string $deadline): int {
    return (int)ceil((strtotime($deadline) - time()) / 86400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Browse Tenders — SecureBid</title>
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
          <div class="topbar-title">Browse Tenders</div>
          <div class="topbar-sub"><?= count($tenders) ?> tender<?= count($tenders) !== 1 ? 's' : '' ?> found</div>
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

      <!-- Filter bar -->
      <div class="panel" style="padding:var(--space-5) var(--space-6);margin-bottom:var(--space-5);">
        <form method="GET" action="browse_tenders.php">
          <div style="display:flex;flex-wrap:wrap;gap:var(--space-4);align-items:flex-end;">
            <div style="display:flex;flex-direction:column;gap:var(--space-1);flex:1;min-width:180px;max-width:260px;">
              <label style="font-size:var(--text-xs);font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:var(--space-1);">
                <i data-lucide="search" style="width:12px;height:12px;"></i> Search
              </label>
              <input type="text" name="search" class="form-control"
                     placeholder="Tender title keyword…" value="<?= e($search) ?>">
            </div>
            <div style="display:flex;flex-direction:column;gap:var(--space-1);flex:1;min-width:130px;max-width:160px;">
              <label style="font-size:var(--text-xs);font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:var(--space-1);">
                <i data-lucide="map-pin" style="width:12px;height:12px;"></i> City
              </label>
              <input type="text" name="city" class="form-control"
                     placeholder="e.g. Mumbai" value="<?= e($city) ?>">
            </div>
            <div style="display:flex;flex-direction:column;gap:var(--space-1);flex:1;min-width:160px;max-width:200px;">
              <label style="font-size:var(--text-xs);font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:var(--space-1);">
                <i data-lucide="shield" style="width:12px;height:12px;"></i> Security Type
              </label>
              <select name="type" class="form-control">
                <option value="">All Types</option>
                <?php foreach ($securityTypes as $st): ?>
                <option value="<?= e($st) ?>" <?= $type === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div style="display:flex;flex-direction:column;gap:var(--space-1);flex:1;min-width:120px;max-width:140px;">
              <label style="font-size:var(--text-xs);font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:var(--space-1);">
                <i data-lucide="indian-rupee" style="width:12px;height:12px;"></i> Budget Min
              </label>
              <input type="number" name="budget_min" class="form-control"
                     placeholder="Any" value="<?= $budgetMin ?: '' ?>">
            </div>
            <div style="display:flex;flex-direction:column;gap:var(--space-1);flex:1;min-width:120px;max-width:140px;">
              <label style="font-size:var(--text-xs);font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:var(--space-1);">
                <i data-lucide="indian-rupee" style="width:12px;height:12px;"></i> Budget Max
              </label>
              <input type="number" name="budget_max" class="form-control"
                     placeholder="Any" value="<?= $budgetMax ?: '' ?>">
            </div>
            <div style="display:flex;flex-direction:column;gap:var(--space-1);flex:1;min-width:160px;max-width:190px;">
              <label style="font-size:var(--text-xs);font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:var(--space-1);">
                <i data-lucide="arrow-up-down" style="width:12px;height:12px;"></i> Sort By
              </label>
              <select name="sort" class="form-control">
                <option value="newest"      <?= $sort === 'newest'      ? 'selected' : '' ?>>Newest First</option>
                <option value="deadline"    <?= $sort === 'deadline'    ? 'selected' : '' ?>>Deadline (Soonest)</option>
                <option value="budget_high" <?= $sort === 'budget_high' ? 'selected' : '' ?>>Budget: High to Low</option>
                <option value="budget_low"  <?= $sort === 'budget_low'  ? 'selected' : '' ?>>Budget: Low to High</option>
              </select>
            </div>
            <div style="display:flex;gap:var(--space-2);align-items:flex-end;flex-shrink:0;">
              <button type="submit" class="btn btn-primary" style="display:flex;align-items:center;gap:var(--space-2);">
                <i data-lucide="filter" style="width:15px;height:15px;"></i> Filter
              </button>
              <?php if ($hasFilters): ?>
              <a href="browse_tenders.php" class="btn btn-outline" style="display:flex;align-items:center;gap:var(--space-2);">
                <i data-lucide="x" style="width:15px;height:15px;"></i> Reset
              </a>
              <?php endif; ?>
            </div>
          </div>
        </form>
      </div>

      <!-- Active filter pills -->
      <?php if ($hasFilters): ?>
      <div style="display:flex;flex-wrap:wrap;gap:var(--space-2);margin-bottom:var(--space-4);">
        <?php if ($search): ?>
        <div style="display:inline-flex;align-items:center;gap:5px;background:rgba(13,45,82,.07);border:1px solid rgba(13,45,82,.15);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);font-weight:600;color:var(--primary);">
          <i data-lucide="search" style="width:11px;height:11px;"></i> "<?= e($search) ?>"
          <a href="?<?= http_build_query(array_merge($_GET, ['search' => ''])) ?>" style="color:var(--gray-400);margin-left:2px;"><i data-lucide="x" style="width:11px;height:11px;"></i></a>
        </div>
        <?php endif; ?>
        <?php if ($city): ?>
        <div style="display:inline-flex;align-items:center;gap:5px;background:rgba(13,45,82,.07);border:1px solid rgba(13,45,82,.15);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);font-weight:600;color:var(--primary);">
          <i data-lucide="map-pin" style="width:11px;height:11px;"></i> <?= e($city) ?>
          <a href="?<?= http_build_query(array_merge($_GET, ['city' => ''])) ?>" style="color:var(--gray-400);margin-left:2px;"><i data-lucide="x" style="width:11px;height:11px;"></i></a>
        </div>
        <?php endif; ?>
        <?php if ($type): ?>
        <div style="display:inline-flex;align-items:center;gap:5px;background:rgba(13,45,82,.07);border:1px solid rgba(13,45,82,.15);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);font-weight:600;color:var(--primary);">
          <i data-lucide="shield" style="width:11px;height:11px;"></i> <?= e($type) ?>
          <a href="?<?= http_build_query(array_merge($_GET, ['type' => ''])) ?>" style="color:var(--gray-400);margin-left:2px;"><i data-lucide="x" style="width:11px;height:11px;"></i></a>
        </div>
        <?php endif; ?>
        <?php if ($budgetMin): ?>
        <div style="display:inline-flex;align-items:center;gap:5px;background:rgba(13,45,82,.07);border:1px solid rgba(13,45,82,.15);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);font-weight:600;color:var(--primary);">
          Min &#8377;<?= number_format($budgetMin) ?>
          <a href="?<?= http_build_query(array_merge($_GET, ['budget_min' => ''])) ?>" style="color:var(--gray-400);margin-left:2px;"><i data-lucide="x" style="width:11px;height:11px;"></i></a>
        </div>
        <?php endif; ?>
        <?php if ($budgetMax): ?>
        <div style="display:inline-flex;align-items:center;gap:5px;background:rgba(13,45,82,.07);border:1px solid rgba(13,45,82,.15);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);font-weight:600;color:var(--primary);">
          Max &#8377;<?= number_format($budgetMax) ?>
          <a href="?<?= http_build_query(array_merge($_GET, ['budget_max' => ''])) ?>" style="color:var(--gray-400);margin-left:2px;"><i data-lucide="x" style="width:11px;height:11px;"></i></a>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Premium lock banner -->
      <?php if (!$isPrem && $hiddenCount > 0): ?>
      <div style="background:linear-gradient(135deg,var(--primary) 0%,var(--secondary) 100%);border-radius:var(--radius-xl);padding:var(--space-5) var(--space-6);display:flex;justify-content:space-between;align-items:center;gap:var(--space-5);margin-bottom:var(--space-5);flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:var(--space-4);">
          <div style="width:48px;height:48px;background:rgba(232,160,32,.2);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="lock" style="width:22px;height:22px;color:var(--accent);"></i>
          </div>
          <div>
            <div style="font-weight:700;font-size:var(--text-base);color:white;margin-bottom:3px;">
              <?= $hiddenCount ?> High-Ticket Tender<?= $hiddenCount > 1 ? 's' : '' ?> Hidden
            </div>
            <div style="font-size:var(--text-sm);color:rgba(255,255,255,.70);">
              Tenders above &#8377;10,00,000 are only visible to Premium agencies. Upgrade to see all opportunities.
            </div>
          </div>
        </div>
        <a href="<?= APP_URL ?>/upgrade.php" class="btn" style="background:var(--accent);color:var(--primary);font-weight:700;white-space:nowrap;display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="crown" style="width:15px;height:15px;"></i> Unlock Premium
        </a>
      </div>
      <?php endif; ?>

      <!-- Results meta -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-4);flex-wrap:wrap;gap:var(--space-3);">
        <div style="font-size:var(--text-sm);color:var(--gray-500);">
          <strong style="color:var(--primary);"><?= count($tenders) ?></strong> tender<?= count($tenders) !== 1 ? 's' : '' ?> found
          <?php if ($hasFilters): ?>
          — <a href="browse_tenders.php" style="color:var(--gray-400);font-size:var(--text-xs);">clear filters</a>
          <?php endif; ?>
        </div>
        <?php if (count($tenders) > 0): ?>
        <div style="font-size:var(--text-xs);color:var(--gray-400);display:flex;align-items:center;gap:var(--space-1);">
          <i data-lucide="info" style="width:12px;height:12px;"></i>
          Clients shown as anonymous IDs — identities revealed only after deal &amp; payment.
        </div>
        <?php endif; ?>
      </div>

      <!-- Tender cards -->
      <?php if (empty($tenders)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="folder-open" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No tenders found</div>
        <div class="empty-desc">No live tenders match your current filters. Try broadening your search or check back soon.</div>
        <a href="browse_tenders.php" class="btn btn-primary" style="margin-top:var(--space-4);">Clear Filters</a>
      </div>

      <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:var(--space-4);">
        <?php foreach ($tenders as $t):
          $days = daysLeft($t['deadline']);
          $urgencyClass = $days <= 3 ? 'hot' : ($days <= 7 ? 'warm' : 'cool');
          $urgencyLabel = $days <= 0 ? 'Expired' : ($days === 1 ? '1 day left' : "{$days} days left");
          $urgencyColors = [
            'hot'  => ['bg' => 'rgba(220,38,38,.08)',  'color' => 'var(--danger)',  'icon' => 'flame'],
            'warm' => ['bg' => 'rgba(245,158,11,.08)', 'color' => '#d97706',        'icon' => 'timer'],
            'cool' => ['bg' => 'rgba(22,163,74,.08)',  'color' => 'var(--success)', 'icon' => 'clock'],
          ];
          $uc = $urgencyColors[$urgencyClass];
        ?>
        <div class="panel" style="padding:var(--space-5) var(--space-6);<?= $t['is_high_ticket'] ? 'border-left:3px solid var(--accent);' : '' ?>">

          <!-- Header -->
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:var(--space-4);margin-bottom:var(--space-3);">
            <div style="flex:1;">
              <?php if ($t['is_high_ticket']): ?>
              <div style="margin-bottom:var(--space-2);">
                <span style="display:inline-flex;align-items:center;gap:3px;background:linear-gradient(90deg,#b45309,var(--accent));color:white;font-size:var(--text-xs);font-weight:700;padding:3px 10px;border-radius:var(--radius-full);text-transform:uppercase;letter-spacing:.05em;">
                  <i data-lucide="star" style="width:11px;height:11px;fill:currentColor;"></i> High-Ticket
                </span>
              </div>
              <?php endif; ?>
              <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);line-height:1.35;">
                <a href="tender_detail.php?id=<?= $t['id'] ?>" style="color:var(--primary);text-decoration:none;" onmouseover="this.style.color='var(--secondary)'" onmouseout="this.style.color='var(--primary)'">
                  <?= e($t['title']) ?>
                </a>
              </div>
            </div>
            <div style="text-align:right;flex-shrink:0;">
              <div style="display:inline-flex;align-items:center;gap:4px;font-size:var(--text-xs);font-weight:600;padding:3px 10px;border-radius:var(--radius-full);background:<?= $uc['bg'] ?>;color:<?= $uc['color'] ?>;">
                <i data-lucide="<?= $uc['icon'] ?>" style="width:12px;height:12px;"></i> <?= $urgencyLabel ?>
              </div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:4px;">
                Posted <?= date('d M', strtotime($t['created_at'])) ?>
              </div>
            </div>
          </div>

          <!-- Tags -->
          <div style="display:flex;flex-wrap:wrap;gap:var(--space-2);margin-bottom:var(--space-4);">
            <span style="display:inline-flex;align-items:center;gap:5px;background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);color:var(--gray-500);">
              <i data-lucide="map-pin" style="width:11px;height:11px;"></i>
              <?= e($t['city']) ?>, <?= e($t['state']) ?>
            </span>
            <span style="display:inline-flex;align-items:center;gap:5px;background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);color:var(--gray-500);">
              <i data-lucide="shield" style="width:11px;height:11px;"></i>
              <?= e($t['security_type']) ?>
            </span>
            <span style="display:inline-flex;align-items:center;gap:5px;background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);color:var(--gray-500);">
              <i data-lucide="users" style="width:11px;height:11px;"></i>
              <?= $t['num_guards'] ?> Guard<?= $t['num_guards'] > 1 ? 's' : '' ?>
            </span>
            <span style="display:inline-flex;align-items:center;gap:5px;background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);color:var(--gray-500);">
              <i data-lucide="clock" style="width:11px;height:11px;"></i>
              <?= ucfirst($t['shift_type']) ?> Shift
            </span>
            <span style="display:inline-flex;align-items:center;gap:5px;background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);color:var(--gray-500);">
              <i data-lucide="calendar" style="width:11px;height:11px;"></i>
              <?= $t['duration_months'] ?> month<?= $t['duration_months'] > 1 ? 's' : '' ?>
            </span>
            <span style="display:inline-flex;align-items:center;gap:5px;background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-full);padding:4px 12px;font-size:var(--text-xs);color:var(--gray-500);">
              <i data-lucide="gavel" style="width:11px;height:11px;"></i>
              <?= $t['bid_count'] ?> bid<?= $t['bid_count'] !== 1 ? 's' : '' ?>
            </span>
          </div>

          <!-- Footer: budget + actions -->
          <div style="display:flex;justify-content:space-between;align-items:center;gap:var(--space-4);flex-wrap:wrap;padding-top:var(--space-4);border-top:1px solid var(--gray-100);">
            <div>
              <div style="font-size:var(--text-xl);font-weight:800;color:var(--accent);font-family:var(--font-mono);line-height:1;">
                &#8377;<?= number_format((float)$t['value_min']) ?> &mdash; &#8377;<?= number_format((float)$t['value_max']) ?>
              </div>
              <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:2px;">
                per month &bull; <?= $t['duration_months'] ?>-month contract
              </div>
            </div>
            <div style="display:flex;gap:var(--space-2);align-items:center;flex-wrap:wrap;">
              <?php if ($t['my_bid_id']): ?>
                <span class="badge badge-success" style="display:inline-flex;align-items:center;gap:4px;">
                  <i data-lucide="check" style="width:12px;height:12px;"></i> Bid Submitted
                </span>
                <?php if ($days > 0): ?>
                <a href="submit_bid.php?tender_id=<?= $t['id'] ?>&edit=1" class="btn btn-outline btn-sm" style="display:flex;align-items:center;gap:var(--space-1);">
                  <i data-lucide="pencil" style="width:13px;height:13px;"></i> Edit Bid
                </a>
                <?php endif; ?>
              <?php elseif (!checkBidLimit($uid)): ?>
                <span class="badge badge-danger" style="display:inline-flex;align-items:center;gap:4px;">
                  <i data-lucide="ban" style="width:12px;height:12px;"></i> Monthly limit reached
                </span>
                <a href="<?= APP_URL ?>/upgrade.php" class="btn btn-sm" style="background:var(--accent);color:var(--primary);font-weight:700;display:flex;align-items:center;gap:var(--space-1);">
                  <i data-lucide="crown" style="width:13px;height:13px;"></i> Upgrade
                </a>
              <?php elseif ($days <= 0): ?>
                <span class="badge badge-info">Deadline passed</span>
              <?php else: ?>
                <a href="submit_bid.php?tender_id=<?= $t['id'] ?>" class="btn" style="background:var(--accent);color:var(--primary);font-weight:700;display:flex;align-items:center;gap:var(--space-2);">
                  <i data-lucide="gavel" style="width:15px;height:15px;"></i> Submit Bid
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

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 768px) {
  .form-control { width: 100%; }
}
</style>
</body>
</html>
