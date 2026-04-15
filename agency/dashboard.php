<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Stats ──────────────────────────────────────────────── */
$stmt = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ?");
$stmt->execute([$uid]); $totalBids = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND status = 'accepted'");
$stmt->execute([$uid]); $acceptedBids = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND status = 'submitted'");
$stmt->execute([$uid]); $pendingBids = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM accepted_deals WHERE agency_id = ?");
$stmt->execute([$uid]); $dealsDone = (int)$stmt->fetchColumn();

/* ── Monthly bid usage ──────────────────────────────────── */
$stmt = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())");
$stmt->execute([$uid]); $monthUsed = (int)$stmt->fetchColumn();
$pct = $isPrem ? 0 : min(100, (int)(($monthUsed / NORMAL_BID_LIMIT) * 100));

/* ── Agency profile data ─────────────────────────────────── */
$stmt = $db->prepare("SELECT city, rating FROM agencies WHERE user_id = ?");
$stmt->execute([$uid]); $agRow = $stmt->fetch();
$agencyCity = $agRow['city'] ?? '';
$rating     = (float)($agRow['rating'] ?? 0);

/* ── Win rate ───────────────────────────────────────────── */
$winRate = $totalBids > 0 ? round(($acceptedBids / $totalBids) * 100) : 0;

/* ── Available tenders ──────────────────────────────────── */
$stmtT = $db->prepare(
    "SELECT t.id, t.title, t.city, t.value_min, t.value_max, t.deadline, t.is_high_ticket,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count,
            (SELECT id FROM bids WHERE tender_id = t.id AND agency_id = ?) AS my_bid_id
     FROM tenders t
     WHERE t.status = 'live' AND (t.is_high_ticket = 0 OR ? = 1)
     ORDER BY t.created_at DESC LIMIT 6"
);
$stmtT->execute([$uid, $isPrem ? 1 : 0]);
$recentTenders = $stmtT->fetchAll();

/* ── My recent bids ─────────────────────────────────────── */
$stmtB = $db->prepare(
    "SELECT b.id, b.quoted_price, b.status, b.created_at, t.title, t.city, t.deadline
     FROM bids b JOIN tenders t ON t.id = b.tender_id
     WHERE b.agency_id = ? ORDER BY b.created_at DESC LIMIT 5"
);
$stmtB->execute([$uid]);
$recentBids = $stmtB->fetchAll();

$flash = getFlash();
$sc = [
    'submitted'   => 'info',
    'shortlisted' => 'warning',
    'accepted'    => 'success',
    'rejected'    => 'danger',
    'withdrawn'   => 'danger',
];

$firstName = explode(' ', $user['name'])[0];
$activeNav = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Agency Dashboard — SecureBid</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>

<div class="app-shell">

  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

  <!-- ── Main ───────────────────────────────────────────── -->
  <div class="main-content">

    <!-- Topbar -->
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <div>
          <div class="topbar-title">Dashboard</div>
          <div class="topbar-sub">Welcome back, <?= e($firstName) ?></div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="btn btn-primary btn-sm" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="search" style="width:15px;height:15px;"></i>
          Browse Tenders
        </a>
      </div>
    </header>

    <!-- Page content -->
    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-6);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Upgrade nudge (free users only) -->
      <?php if (!$isPrem): ?>
      <div style="background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%);border-radius:var(--radius-xl);padding:var(--space-5) var(--space-6);display:flex;align-items:center;justify-content:space-between;gap:var(--space-4);margin-bottom:var(--space-6);flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:var(--space-4);">
          <div style="width:44px;height:44px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="star" style="width:20px;height:20px;color:var(--accent);"></i>
          </div>
          <div>
            <div style="font-weight:700;color:white;font-size:var(--text-base);">Unlock Premium — Access High-Ticket Tenders</div>
            <div style="font-size:var(--text-sm);color:rgba(255,255,255,.7);">Unlimited bids, 1% commission rate &amp; exclusive ₹10L+ tender access.</div>
          </div>
        </div>
        <a href="<?= APP_URL ?>/upgrade.php" class="btn" style="background:var(--accent);color:white;border:none;font-weight:700;white-space:nowrap;">
          Upgrade Now
          <i data-lucide="arrow-right" style="width:15px;height:15px;"></i>
        </a>
      </div>
      <?php endif; ?>

      <!-- Profile strip -->
      <div style="display:flex;align-items:center;gap:var(--space-6);padding:var(--space-4) var(--space-6);background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);margin-bottom:var(--space-6);flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:var(--space-3);">
          <div style="width:44px;height:44px;background:var(--primary-lighter);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:var(--font-display);font-weight:800;font-size:var(--text-lg);color:var(--primary);"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);"><?= e($user['name']) ?></div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= $isPrem ? '★ Premium Agency' : 'Normal Plan' ?></div>
          </div>
        </div>
        <?php if ($agencyCity): ?>
        <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-600);">
          <i data-lucide="map-pin" style="width:14px;height:14px;color:var(--gray-400);"></i>
          <?= e($agencyCity) ?>
        </div>
        <?php endif; ?>
        <?php if ($rating > 0): ?>
        <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-700);">
          <i data-lucide="star" style="width:14px;height:14px;color:var(--accent);fill:var(--accent);"></i>
          <strong><?= number_format($rating, 1) ?></strong>
          <span style="color:var(--gray-400);">/ 5.0 rating</span>
        </div>
        <?php endif; ?>
        <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-600);">
          <i data-lucide="trophy" style="width:14px;height:14px;color:var(--gray-400);"></i>
          <?= $winRate ?>% win rate
        </div>
      </div>

      <!-- KPI stat cards -->
      <div class="stats-grid" style="margin-bottom:var(--space-6);">

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Bids Submitted</span>
            <div class="stat-icon" style="background:var(--primary-lighter);color:var(--primary);">
              <i data-lucide="gavel" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $totalBids ?>"><?= $totalBids ?></div>
          <div class="stat-change neutral">Total all time</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Bids Accepted</span>
            <div class="stat-icon" style="background:var(--success-light);color:var(--success);">
              <i data-lucide="check-circle-2" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $acceptedBids ?>"><?= $acceptedBids ?></div>
          <div class="stat-change <?= $acceptedBids > 0 ? 'positive' : 'neutral' ?>">
            <?= $acceptedBids > 0 ? 'Successful bids' : 'No accepted bids yet' ?>
          </div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Pending Review</span>
            <div class="stat-icon" style="background:rgba(46,117,182,.1);color:var(--secondary);">
              <i data-lucide="clock" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $pendingBids ?>"><?= $pendingBids ?></div>
          <div class="stat-change <?= $pendingBids > 0 ? 'neutral' : 'neutral' ?>">Awaiting client decision</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Win Rate</span>
            <div class="stat-icon" style="background:rgba(232,160,32,.12);color:var(--accent);">
              <i data-lucide="trophy" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $winRate ?>" data-suffix="%"><?= $winRate ?>%</div>
          <div class="stat-change <?= $winRate >= 50 ? 'positive' : 'neutral' ?>">
            <?= $winRate >= 50 ? 'Above average' : 'Keep bidding' ?>
          </div>
        </div>

      </div><!-- /stats-grid -->

      <!-- Monthly bid usage bar (free users only) -->
      <?php if (!$isPrem): ?>
      <div class="panel reveal" style="margin-bottom:var(--space-6);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-4);">
          <div style="display:flex;align-items:center;gap:var(--space-3);">
            <i data-lucide="activity" style="width:16px;height:16px;color:<?= $pct >= 80 ? 'var(--warning)' : 'var(--gray-400)' ?>;"></i>
            <span style="font-size:var(--text-sm);font-weight:600;color:var(--gray-700);">Monthly Bid Usage</span>
          </div>
          <span style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);"><?= $monthUsed ?> / <?= NORMAL_BID_LIMIT ?> used</span>
        </div>
        <div style="height:8px;background:var(--gray-100);border-radius:999px;overflow:hidden;">
          <div style="height:100%;width:<?= $pct ?>%;border-radius:999px;background:<?= $pct >= 100 ? 'var(--danger)' : ($pct >= 80 ? 'var(--warning)' : 'var(--secondary)') ?>;transition:width .6s ease;"></div>
        </div>
        <?php if ($pct >= 100): ?>
        <p style="margin-top:var(--space-3);font-size:var(--text-xs);color:var(--danger);display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="alert-triangle" style="width:13px;height:13px;"></i>
          Monthly limit reached. <a href="<?= APP_URL ?>/upgrade.php" style="color:var(--danger);font-weight:700;margin-left:4px;">Upgrade to Premium</a> for unlimited bids.
        </p>
        <?php elseif ($pct >= 80): ?>
        <p style="margin-top:var(--space-3);font-size:var(--text-xs);color:var(--warning);display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="alert-triangle" style="width:13px;height:13px;"></i>
          Approaching limit. <?= NORMAL_BID_LIMIT - $monthUsed ?> bid(s) remaining this month.
        </p>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Quick actions -->
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:var(--space-4);margin-bottom:var(--space-6);">

        <a href="<?= APP_URL ?>/agency/browse_tenders.php" style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-4) var(--space-5);background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);text-decoration:none;color:inherit;transition:box-shadow var(--transition-fast),transform var(--transition-fast);" onmouseover="this.style.boxShadow='var(--shadow-md)';this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='';this.style.transform='';">
          <div style="width:44px;height:44px;background:var(--primary-lighter);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="search" style="width:20px;height:20px;color:var(--primary);"></i>
          </div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);">Browse Tenders</div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= count($recentTenders) ?> live right now</div>
          </div>
        </a>

        <a href="<?= APP_URL ?>/agency/my_bids.php" style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-4) var(--space-5);background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);text-decoration:none;color:inherit;transition:box-shadow var(--transition-fast),transform var(--transition-fast);" onmouseover="this.style.boxShadow='var(--shadow-md)';this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='';this.style.transform='';">
          <div style="width:44px;height:44px;background:rgba(46,117,182,.1);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="gavel" style="width:20px;height:20px;color:var(--secondary);"></i>
          </div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);">My Bids</div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= $pendingBids ?> pending review</div>
          </div>
        </a>

        <a href="<?= APP_URL ?>/notifications.php" style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-4) var(--space-5);background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);text-decoration:none;color:inherit;transition:box-shadow var(--transition-fast),transform var(--transition-fast);" onmouseover="this.style.boxShadow='var(--shadow-md)';this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='';this.style.transform='';">
          <div style="width:44px;height:44px;background:<?= $notifCount > 0 ? 'rgba(220,38,38,.08)' : 'var(--gray-100)' ?>;border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="bell" style="width:20px;height:20px;color:<?= $notifCount > 0 ? 'var(--danger)' : 'var(--gray-400)' ?>;"></i>
          </div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);">Notifications</div>
            <div style="font-size:var(--text-xs);color:<?= $notifCount > 0 ? 'var(--danger)' : 'var(--gray-400)' ?>;"><?= $notifCount > 0 ? $notifCount . ' unread' : 'All caught up' ?></div>
          </div>
        </a>

      </div>

      <!-- Two-column: Available Tenders + My Recent Bids -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-6);">

        <!-- Available Tenders -->
        <div class="panel reveal">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-5);">
            <div style="display:flex;align-items:center;gap:var(--space-3);">
              <i data-lucide="file-search" style="width:16px;height:16px;color:var(--primary);"></i>
              <h3 style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin:0;">Available Tenders</h3>
            </div>
            <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="btn btn-outline btn-sm">Browse All</a>
          </div>

          <?php if (!$isPrem): ?>
          <div style="display:flex;align-items:center;gap:var(--space-3);background:rgba(232,160,32,.06);border:1px dashed rgba(232,160,32,.4);border-radius:var(--radius-lg);padding:var(--space-3) var(--space-4);margin-bottom:var(--space-4);font-size:var(--text-xs);color:var(--gray-600);">
            <i data-lucide="lock" style="width:14px;height:14px;color:var(--accent);flex-shrink:0;"></i>
            <span>High-ticket tenders (₹10L+) are Premium-only. <a href="<?= APP_URL ?>/upgrade.php" style="color:var(--primary);font-weight:600;">Upgrade</a> to unlock.</span>
          </div>
          <?php endif; ?>

          <?php if (empty($recentTenders)): ?>
          <div class="empty-state">
            <div class="empty-icon">
              <i data-lucide="folder-search" style="width:28px;height:28px;"></i>
            </div>
            <div class="empty-title">No live tenders</div>
            <div class="empty-desc">Check back soon — new tenders are posted regularly.</div>
          </div>
          <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:var(--space-3);">
            <?php foreach ($recentTenders as $t): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);padding:var(--space-3) var(--space-4);border:1px solid var(--gray-100);border-radius:var(--radius-lg);transition:background var(--transition-fast);" onmouseover="this.style.background='var(--gray-50)'" onmouseout="this.style.background=''">
              <div style="flex:1;min-width:0;">
                <div style="font-size:var(--text-sm);font-weight:600;color:var(--gray-900);display:flex;align-items:center;gap:var(--space-2);margin-bottom:4px;min-width:0;">
                  <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($t['title']) ?></span>
                  <?php if ($t['is_high_ticket']): ?>
                  <span style="flex-shrink:0;display:inline-flex;align-items:center;gap:2px;background:linear-gradient(90deg,var(--accent),#f59e0b);color:white;font-size:10px;font-weight:800;padding:1px 6px;border-radius:999px;text-transform:uppercase;letter-spacing:.05em;">
                    <i data-lucide="star" style="width:9px;height:9px;fill:white;"></i> HT
                  </span>
                  <?php endif; ?>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:var(--space-3);font-size:var(--text-xs);color:var(--gray-400);">
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="map-pin" style="width:11px;height:11px;"></i><?= e($t['city']) ?></span>
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="indian-rupee" style="width:11px;height:11px;"></i><?= number_format((float)$t['value_min']) ?>–<?= number_format((float)$t['value_max']) ?></span>
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="calendar" style="width:11px;height:11px;"></i>Due <?= date('d M', strtotime($t['deadline'])) ?></span>
                </div>
              </div>
              <div style="flex-shrink:0;">
                <?php if ($t['my_bid_id']): ?>
                <span class="badge badge-success" style="font-size:11px;">
                  <i data-lucide="check" style="width:11px;height:11px;"></i> Bid Sent
                </span>
                <?php else: ?>
                <a href="<?= APP_URL ?>/agency/submit_bid.php?tender_id=<?= $t['id'] ?>" class="btn btn-primary btn-sm" style="font-size:12px;padding:4px 10px;">
                  Bid Now
                </a>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

        <!-- My Recent Bids -->
        <div class="panel reveal">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-5);">
            <div style="display:flex;align-items:center;gap:var(--space-3);">
              <i data-lucide="gavel" style="width:16px;height:16px;color:var(--secondary);"></i>
              <h3 style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin:0;">My Recent Bids</h3>
            </div>
            <a href="<?= APP_URL ?>/agency/my_bids.php" class="btn btn-outline btn-sm">View All</a>
          </div>

          <?php if (empty($recentBids)): ?>
          <div class="empty-state">
            <div class="empty-icon">
              <i data-lucide="inbox" style="width:28px;height:28px;"></i>
            </div>
            <div class="empty-title">No bids yet</div>
            <div class="empty-desc">Browse open tenders and submit your first bid.</div>
            <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="btn btn-primary btn-sm">Browse Tenders</a>
          </div>
          <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:var(--space-3);">
            <?php foreach ($recentBids as $b): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);padding:var(--space-3) var(--space-4);border:1px solid var(--gray-100);border-radius:var(--radius-lg);transition:background var(--transition-fast);" onmouseover="this.style.background='var(--gray-50)'" onmouseout="this.style.background=''">
              <div style="flex:1;min-width:0;">
                <div style="font-size:var(--text-sm);font-weight:600;color:var(--gray-900);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:4px;"><?= e($b['title']) ?></div>
                <div style="display:flex;flex-wrap:wrap;gap:var(--space-3);font-size:var(--text-xs);color:var(--gray-400);">
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="map-pin" style="width:11px;height:11px;"></i><?= e($b['city']) ?></span>
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="calendar" style="width:11px;height:11px;"></i><?= date('d M', strtotime($b['created_at'])) ?></span>
                </div>
              </div>
              <div style="text-align:right;flex-shrink:0;">
                <div style="font-size:var(--text-base);font-weight:800;color:var(--accent);font-family:var(--font-mono);line-height:1;margin-bottom:4px;">&#8377;<?= number_format((float)$b['quoted_price']) ?></div>
                <span class="badge badge-<?= $sc[$b['status']] ?? 'info' ?>"><?= ucfirst($b['status']) ?></span>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

      </div><!-- /grid -->

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 1024px) {
  .stats-grid { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 768px) {
  div[style*="grid-template-columns:repeat(3"] { grid-template-columns: 1fr !important; }
  div[style*="grid-template-columns:1fr 1fr"] { grid-template-columns: 1fr !important; }
  .stats-grid { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 480px) {
  .stats-grid { grid-template-columns: 1fr !important; }
}
</style>
</body>
</html>
