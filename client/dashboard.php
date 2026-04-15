<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Stats ──────────────────────────────────────────────── */
$stmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ?");
$stmt->execute([$uid]); $totalPosted = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ? AND status = 'live'");
$stmt->execute([$uid]); $activeTenders = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM bids b JOIN tenders t ON t.id = b.tender_id WHERE t.client_id = ?");
$stmt->execute([$uid]); $bidsReceived = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM accepted_deals WHERE client_id = ?");
$stmt->execute([$uid]); $dealsDone = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ? AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())");
$stmt->execute([$uid]); $monthUsed = (int)$stmt->fetchColumn();
$pct = $isPrem ? 0 : min(100, (int)(($monthUsed / NORMAL_TENDER_LIMIT) * 100));

/* ── Recent tenders ─────────────────────────────────────── */
$stmtT = $db->prepare(
    "SELECT id, title, city, status, value_min, value_max, created_at, deadline,
            (SELECT COUNT(*) FROM bids WHERE tender_id = tenders.id) AS bid_count
     FROM tenders WHERE client_id = ? ORDER BY created_at DESC LIMIT 5"
);
$stmtT->execute([$uid]); $recentTenders = $stmtT->fetchAll();

/* ── Recent bids ─────────────────────────────────────────── */
$stmtB = $db->prepare(
    "SELECT b.id, b.quoted_price, b.status, b.created_at,
            t.title AS tender_title, t.id AS tender_id,
            CONCAT('Agency #', UPPER(SUBSTR(HEX(b.agency_id * 9834), 1, 4))) AS anon_label
     FROM bids b JOIN tenders t ON t.id = b.tender_id
     WHERE t.client_id = ? ORDER BY b.created_at DESC LIMIT 5"
);
$stmtB->execute([$uid]); $recentBids = $stmtB->fetchAll();

$flash = getFlash();

/* ── Badge colour map ───────────────────────────────────── */
$sc = [
    'pending'     => 'warning',
    'live'        => 'success',
    'closed'      => 'info',
    'accepted'    => 'primary',
    'rejected'    => 'danger',
    'shortlisted' => 'secondary',
];

$firstName = explode(' ', $user['name'])[0];
$activeNav = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Client Dashboard — SecureBid</title>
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
        <a href="<?= APP_URL ?>/client/post_tender.php" class="btn btn-primary btn-sm" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="plus" style="width:15px;height:15px;"></i>
          Post Tender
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
            <div style="font-weight:700;color:white;font-size:var(--text-base);">Unlock Premium Features</div>
            <div style="font-size:var(--text-sm);color:rgba(255,255,255,.7);">Unlimited tenders, 1% commission, priority listing &amp; advanced analytics.</div>
          </div>
        </div>
        <a href="<?= APP_URL ?>/upgrade.php" class="btn" style="background:var(--accent);color:white;border:none;font-weight:700;white-space:nowrap;">
          Upgrade Now
          <i data-lucide="arrow-right" style="width:15px;height:15px;"></i>
        </a>
      </div>
      <?php endif; ?>

      <!-- KPI stat cards -->
      <div class="stats-grid" style="margin-bottom:var(--space-6);">

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Tenders Posted</span>
            <div class="stat-icon" style="background:var(--primary-lighter);color:var(--primary);">
              <i data-lucide="file-text" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $totalPosted ?>"><?= $totalPosted ?></div>
          <div class="stat-change neutral">Total all time</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Live Tenders</span>
            <div class="stat-icon" style="background:var(--success-light);color:var(--success);">
              <i data-lucide="radio" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $activeTenders ?>"><?= $activeTenders ?></div>
          <div class="stat-change <?= $activeTenders > 0 ? 'positive' : 'neutral' ?>">
            <?= $activeTenders > 0 ? 'Currently active' : 'No active tenders' ?>
          </div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Bids Received</span>
            <div class="stat-icon" style="background:rgba(46,117,182,.1);color:var(--secondary);">
              <i data-lucide="gavel" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $bidsReceived ?>"><?= $bidsReceived ?></div>
          <div class="stat-change neutral">Across all tenders</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Deals Closed</span>
            <div class="stat-icon" style="background:rgba(232,160,32,.12);color:var(--accent);">
              <i data-lucide="handshake" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $dealsDone ?>"><?= $dealsDone ?></div>
          <div class="stat-change <?= $dealsDone > 0 ? 'positive' : 'neutral' ?>">
            <?= $dealsDone > 0 ? 'Completed deals' : 'No deals yet' ?>
          </div>
        </div>

      </div><!-- /stats-grid -->

      <!-- Monthly usage bar (free users only) -->
      <?php if (!$isPrem): ?>
      <div class="panel reveal" style="margin-bottom:var(--space-6);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-4);">
          <div style="display:flex;align-items:center;gap:var(--space-3);">
            <i data-lucide="activity" style="width:16px;height:16px;color:<?= $pct >= 80 ? 'var(--warning)' : 'var(--gray-400)' ?>;"></i>
            <span style="font-size:var(--text-sm);font-weight:600;color:var(--gray-700);">Monthly Tender Usage</span>
          </div>
          <span style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);"><?= $monthUsed ?> / <?= NORMAL_TENDER_LIMIT ?> used</span>
        </div>
        <div style="height:8px;background:var(--gray-100);border-radius:999px;overflow:hidden;">
          <div style="height:100%;width:<?= $pct ?>%;border-radius:999px;background:<?= $pct >= 100 ? 'var(--danger)' : ($pct >= 80 ? 'var(--warning)' : 'var(--secondary)') ?>;transition:width .6s ease;"></div>
        </div>
        <?php if ($pct >= 100): ?>
        <p style="margin-top:var(--space-3);font-size:var(--text-xs);color:var(--danger);display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="alert-triangle" style="width:13px;height:13px;"></i>
          Monthly limit reached. <a href="<?= APP_URL ?>/upgrade.php" style="color:var(--danger);font-weight:700;margin-left:4px;">Upgrade to Premium</a> for unlimited tenders.
        </p>
        <?php elseif ($pct >= 80): ?>
        <p style="margin-top:var(--space-3);font-size:var(--text-xs);color:var(--warning);display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="alert-triangle" style="width:13px;height:13px;"></i>
          Approaching limit. <?= NORMAL_TENDER_LIMIT - $monthUsed ?> tender(s) remaining this month.
        </p>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Quick actions -->
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:var(--space-4);margin-bottom:var(--space-6);">

        <a href="<?= APP_URL ?>/client/post_tender.php" style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-4) var(--space-5);background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);text-decoration:none;color:inherit;transition:box-shadow var(--transition-fast),transform var(--transition-fast);" onmouseover="this.style.boxShadow='var(--shadow-md)';this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='';this.style.transform='';">
          <div style="width:44px;height:44px;background:var(--primary-lighter);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="file-plus-2" style="width:20px;height:20px;color:var(--primary);"></i>
          </div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);">Post New Tender</div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);">3-step guided form</div>
          </div>
        </a>

        <a href="<?= APP_URL ?>/client/my_tenders.php" style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-4) var(--space-5);background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);text-decoration:none;color:inherit;transition:box-shadow var(--transition-fast),transform var(--transition-fast);" onmouseover="this.style.boxShadow='var(--shadow-md)';this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='';this.style.transform='';">
          <div style="width:44px;height:44px;background:rgba(46,117,182,.1);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i data-lucide="files" style="width:20px;height:20px;color:var(--secondary);"></i>
          </div>
          <div>
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--gray-900);">My Tenders</div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= $totalPosted ?> total posted</div>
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

      <!-- Two-column: Recent Tenders + Recent Bid Activity -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-6);">

        <!-- Recent Tenders -->
        <div class="panel reveal">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-5);">
            <div style="display:flex;align-items:center;gap:var(--space-3);">
              <i data-lucide="file-text" style="width:16px;height:16px;color:var(--primary);"></i>
              <h3 style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin:0;">Recent Tenders</h3>
            </div>
            <a href="<?= APP_URL ?>/client/my_tenders.php" class="btn btn-outline btn-sm">View All</a>
          </div>

          <?php if (empty($recentTenders)): ?>
          <div class="empty-state">
            <div class="empty-icon">
              <i data-lucide="folder-open" style="width:28px;height:28px;"></i>
            </div>
            <div class="empty-title">No tenders yet</div>
            <div class="empty-desc">Post your first tender to start receiving anonymous bids.</div>
            <a href="<?= APP_URL ?>/client/post_tender.php" class="btn btn-primary btn-sm">Post a Tender</a>
          </div>
          <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:var(--space-3);">
            <?php foreach ($recentTenders as $t): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);padding:var(--space-3) var(--space-4);border:1px solid var(--gray-100);border-radius:var(--radius-lg);transition:background var(--transition-fast);" onmouseover="this.style.background='var(--gray-50)'" onmouseout="this.style.background=''">
              <div style="flex:1;min-width:0;">
                <div style="font-size:var(--text-sm);font-weight:600;color:var(--gray-900);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:4px;"><?= e($t['title']) ?></div>
                <div style="display:flex;flex-wrap:wrap;gap:var(--space-3);font-size:var(--text-xs);color:var(--gray-400);">
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="map-pin" style="width:11px;height:11px;"></i><?= e($t['city']) ?></span>
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="gavel" style="width:11px;height:11px;"></i><?= $t['bid_count'] ?> bids</span>
                  <span style="display:flex;align-items:center;gap:3px;"><i data-lucide="calendar" style="width:11px;height:11px;"></i>Due <?= date('d M', strtotime($t['deadline'])) ?></span>
                </div>
              </div>
              <div style="display:flex;flex-direction:column;align-items:flex-end;gap:var(--space-2);flex-shrink:0;">
                <span class="badge badge-<?= $sc[$t['status']] ?? 'info' ?>"><?= ucfirst($t['status']) ?></span>
                <?php if ($t['bid_count'] > 0): ?>
                <a href="<?= APP_URL ?>/client/view_bids.php?tender_id=<?= $t['id'] ?>" class="btn btn-outline btn-sm" style="font-size:11px;padding:2px 8px;">View Bids</a>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

        <!-- Recent Bid Activity -->
        <div class="panel reveal">
          <div style="display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-5);">
            <i data-lucide="gavel" style="width:16px;height:16px;color:var(--secondary);"></i>
            <h3 style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin:0;">Recent Bid Activity</h3>
          </div>

          <?php if (empty($recentBids)): ?>
          <div class="empty-state">
            <div class="empty-icon">
              <i data-lucide="inbox" style="width:28px;height:28px;"></i>
            </div>
            <div class="empty-title">No bids yet</div>
            <div class="empty-desc">Bids will appear here once your tenders go live.</div>
          </div>
          <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:var(--space-3);">
            <?php foreach ($recentBids as $b): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);padding:var(--space-3) var(--space-4);border:1px solid var(--gray-100);border-radius:var(--radius-lg);transition:background var(--transition-fast);" onmouseover="this.style.background='var(--gray-50)'" onmouseout="this.style.background=''">
              <div style="flex:1;min-width:0;">
                <div style="font-size:var(--text-sm);font-weight:600;color:var(--gray-900);display:flex;align-items:center;gap:var(--space-2);margin-bottom:4px;">
                  <i data-lucide="user-x" style="width:13px;height:13px;color:var(--gray-400);"></i>
                  <?= e($b['anon_label']) ?>
                </div>
                <div style="font-size:var(--text-xs);color:var(--gray-400);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($b['tender_title']) ?></div>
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
