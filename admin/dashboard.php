<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin');

$db = getDB();

$stats = [
    'revenue'          => (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE status='paid'")->fetchColumn(),
    'total_users'      => (int)$db->query("SELECT COUNT(*) FROM users WHERE role!='admin'")->fetchColumn(),
    'total_clients'    => (int)$db->query("SELECT COUNT(*) FROM users WHERE role='client'")->fetchColumn(),
    'total_agencies'   => (int)$db->query("SELECT COUNT(*) FROM users WHERE role='agency'")->fetchColumn(),
    'active_tenders'   => (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='live'")->fetchColumn(),
    'pending_tenders'  => (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='pending'")->fetchColumn(),
    'total_deals'      => (int)$db->query("SELECT COUNT(*) FROM accepted_deals")->fetchColumn(),
    'completed_deals'  => (int)$db->query("SELECT COUNT(*) FROM accepted_deals WHERE client_paid=1 AND agency_paid=1")->fetchColumn(),
    'pending_verify'   => (int)$db->query("SELECT COUNT(*) FROM users WHERE verified=0 AND role!='admin'")->fetchColumn(),
    'pending_upgrades' => (int)$db->query("SELECT COUNT(*) FROM upgrade_requests WHERE status='pending'")->fetchColumn(),
    'pending_revenue'  => (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE status='pending'")->fetchColumn(),
];

$pendingTenders = $db->query(
    "SELECT t.id, t.title, t.city, t.value_min, t.value_max, t.created_at, t.is_high_ticket,
            c.company_name
     FROM tenders t
     JOIN clients c ON c.user_id = t.client_id
     WHERE t.status = 'pending'
     ORDER BY t.created_at ASC LIMIT 5"
)->fetchAll();

$pendingUsers = $db->query(
    "SELECT u.id, u.name, u.email, u.role, u.created_at,
            COALESCE(c.company_name, a.agency_name) AS company
     FROM users u
     LEFT JOIN clients  c ON c.user_id = u.id
     LEFT JOIN agencies a ON a.user_id = u.id
     WHERE u.verified = 0 AND u.role != 'admin'
     ORDER BY u.created_at ASC LIMIT 5"
)->fetchAll();

$recentDeals = $db->query(
    "SELECT d.id, t.title, d.admin_approved, d.client_paid, d.agency_paid, d.revealed_at, d.created_at,
            b.quoted_price
     FROM accepted_deals d
     JOIN tenders t ON t.id = d.tender_id
     JOIN bids    b ON b.id = d.bid_id
     ORDER BY d.created_at DESC LIMIT 6"
)->fetchAll();

$flash     = getFlash();
$activeNav = 'dashboard';
$adminUser = currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard — SecureBid</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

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
          <div class="topbar-sub">Platform overview at a glance</div>
        </div>
      </div>
      <div class="topbar-right">
        <div style="display:flex;align-items:center;gap:var(--space-3);font-size:var(--text-sm);color:var(--gray-600);">
          <div style="width:34px;height:34px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:var(--text-sm);"><?= strtoupper(substr($adminUser['name'], 0, 1)) ?></div>
          <span style="font-weight:600;"><?= e($adminUser['name']) ?></span>
        </div>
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

      <!-- Alert badges for action items -->
      <?php $needsAttention = $stats['pending_tenders'] + $stats['pending_verify'] + $stats['pending_upgrades']; ?>
      <?php if ($needsAttention > 0): ?>
      <div style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-4) var(--space-5);background:rgba(220,38,38,.05);border:1px solid rgba(220,38,38,.15);border-radius:var(--radius-xl);margin-bottom:var(--space-6);flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:var(--space-3);">
          <i data-lucide="alert-circle" style="width:18px;height:18px;color:var(--danger);flex-shrink:0;"></i>
          <span style="font-size:var(--text-sm);font-weight:600;color:var(--gray-800);"><?= $needsAttention ?> item<?= $needsAttention !== 1 ? 's' : '' ?> need your attention</span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:var(--space-3);">
          <?php if ($stats['pending_tenders'] > 0): ?>
          <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="badge badge-danger" style="text-decoration:none;"><?= $stats['pending_tenders'] ?> pending tender<?= $stats['pending_tenders'] !== 1 ? 's' : '' ?></a>
          <?php endif; ?>
          <?php if ($stats['pending_verify'] > 0): ?>
          <a href="<?= APP_URL ?>/admin/users.php?filter=pending" class="badge badge-warning" style="text-decoration:none;"><?= $stats['pending_verify'] ?> verification<?= $stats['pending_verify'] !== 1 ? 's' : '' ?></a>
          <?php endif; ?>
          <?php if ($stats['pending_upgrades'] > 0): ?>
          <a href="<?= APP_URL ?>/admin/upgrade_requests.php" class="badge badge-info" style="text-decoration:none;"><?= $stats['pending_upgrades'] ?> upgrade request<?= $stats['pending_upgrades'] !== 1 ? 's' : '' ?></a>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- KPI stat cards — row 1: revenue -->
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--space-4);margin-bottom:var(--space-4);">

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Revenue Collected</span>
            <div class="stat-icon" style="background:rgba(232,160,32,.12);color:var(--accent);">
              <i data-lucide="indian-rupee" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:var(--text-2xl);">&#8377;<?= number_format($stats['revenue']) ?></div>
          <div class="stat-change positive">Commission collected</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Pending Collection</span>
            <div class="stat-icon" style="background:rgba(46,117,182,.1);color:var(--secondary);">
              <i data-lucide="clock" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:var(--text-2xl);">&#8377;<?= number_format($stats['pending_revenue']) ?></div>
          <div class="stat-change neutral">Awaiting payment</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Total Users</span>
            <div class="stat-icon" style="background:var(--primary-lighter);color:var(--primary);">
              <i data-lucide="users" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $stats['total_users'] ?>"><?= $stats['total_users'] ?></div>
          <div class="stat-change neutral"><?= $stats['total_clients'] ?> clients · <?= $stats['total_agencies'] ?> agencies</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Completed Deals</span>
            <div class="stat-icon" style="background:var(--success-light);color:var(--success);">
              <i data-lucide="handshake" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $stats['completed_deals'] ?>"><?= $stats['completed_deals'] ?></div>
          <div class="stat-change <?= $stats['completed_deals'] > 0 ? 'positive' : 'neutral' ?>">of <?= $stats['total_deals'] ?> total deals</div>
        </div>

      </div>

      <!-- KPI row 2: activity -->
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--space-4);margin-bottom:var(--space-6);">

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Live Tenders</span>
            <div class="stat-icon" style="background:var(--success-light);color:var(--success);">
              <i data-lucide="radio" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $stats['active_tenders'] ?>"><?= $stats['active_tenders'] ?></div>
          <div class="stat-change neutral">Currently active</div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Pending Tenders</span>
            <div class="stat-icon" style="background:rgba(220,38,38,.08);color:var(--danger);">
              <i data-lucide="file-clock" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $stats['pending_tenders'] ?>" style="color:<?= $stats['pending_tenders'] > 0 ? 'var(--danger)' : 'inherit' ?>;"><?= $stats['pending_tenders'] ?></div>
          <div class="stat-change <?= $stats['pending_tenders'] > 0 ? 'negative' : 'positive' ?>">
            <?= $stats['pending_tenders'] > 0 ? 'Need approval' : 'All clear' ?>
          </div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Pending Verifications</span>
            <div class="stat-icon" style="background:rgba(220,38,38,.08);color:var(--danger);">
              <i data-lucide="user-check" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $stats['pending_verify'] ?>" style="color:<?= $stats['pending_verify'] > 0 ? 'var(--danger)' : 'inherit' ?>;"><?= $stats['pending_verify'] ?></div>
          <div class="stat-change <?= $stats['pending_verify'] > 0 ? 'negative' : 'positive' ?>">
            <?= $stats['pending_verify'] > 0 ? 'Users waiting' : 'All verified' ?>
          </div>
        </div>

        <div class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Upgrade Requests</span>
            <div class="stat-icon" style="background:rgba(232,160,32,.12);color:var(--accent);">
              <i data-lucide="star" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $stats['pending_upgrades'] ?>"><?= $stats['pending_upgrades'] ?></div>
          <div class="stat-change neutral">Premium requests</div>
        </div>

      </div>

      <!-- Two panels: pending tenders + pending verifications -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-6);margin-bottom:var(--space-6);">

        <!-- Pending Tenders -->
        <div class="panel reveal">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-5);">
            <div style="display:flex;align-items:center;gap:var(--space-3);">
              <i data-lucide="file-check-2" style="width:16px;height:16px;color:var(--primary);"></i>
              <h3 style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin:0;">Pending Tenders</h3>
              <?php if ($stats['pending_tenders'] > 0): ?>
              <span class="badge badge-danger"><?= $stats['pending_tenders'] ?></span>
              <?php endif; ?>
            </div>
            <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="btn btn-outline btn-sm">View All</a>
          </div>

          <?php if (empty($pendingTenders)): ?>
          <div class="empty-state">
            <div class="empty-icon" style="background:var(--success-light);">
              <i data-lucide="check-circle-2" style="width:28px;height:28px;color:var(--success);"></i>
            </div>
            <div class="empty-title">All clear</div>
            <div class="empty-desc">No pending tender approvals.</div>
          </div>
          <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:0;">
            <?php foreach ($pendingTenders as $t): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);padding:var(--space-3) 0;border-bottom:1px solid var(--gray-100);">
              <div style="flex:1;min-width:0;">
                <div style="font-size:var(--text-sm);font-weight:600;color:var(--gray-900);display:flex;align-items:center;gap:var(--space-2);margin-bottom:3px;">
                  <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($t['title']) ?></span>
                  <?php if ($t['is_high_ticket']): ?>
                  <span style="flex-shrink:0;background:linear-gradient(90deg,var(--accent),#f59e0b);color:white;font-size:10px;font-weight:800;padding:1px 6px;border-radius:999px;">HT</span>
                  <?php endif; ?>
                </div>
                <div style="font-size:var(--text-xs);color:var(--gray-400);display:flex;gap:var(--space-3);flex-wrap:wrap;">
                  <span><?= e($t['company_name']) ?></span>
                  <span style="display:flex;align-items:center;gap:2px;"><i data-lucide="map-pin" style="width:10px;height:10px;"></i><?= e($t['city']) ?></span>
                  <span>&#8377;<?= number_format((float)$t['value_min']) ?>–<?= number_format((float)$t['value_max']) ?></span>
                </div>
              </div>
              <a href="<?= APP_URL ?>/admin/approve_tenders.php?highlight=<?= $t['id'] ?>" class="btn btn-sm" style="background:var(--accent);color:white;border:none;white-space:nowrap;flex-shrink:0;">Review</a>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

        <!-- Pending Verifications -->
        <div class="panel reveal">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-5);">
            <div style="display:flex;align-items:center;gap:var(--space-3);">
              <i data-lucide="user-check" style="width:16px;height:16px;color:var(--secondary);"></i>
              <h3 style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin:0;">Pending Verifications</h3>
              <?php if ($stats['pending_verify'] > 0): ?>
              <span class="badge badge-danger"><?= $stats['pending_verify'] ?></span>
              <?php endif; ?>
            </div>
            <a href="<?= APP_URL ?>/admin/users.php?filter=pending" class="btn btn-outline btn-sm">View All</a>
          </div>

          <?php if (empty($pendingUsers)): ?>
          <div class="empty-state">
            <div class="empty-icon" style="background:var(--success-light);">
              <i data-lucide="check-circle-2" style="width:28px;height:28px;color:var(--success);"></i>
            </div>
            <div class="empty-title">All clear</div>
            <div class="empty-desc">No pending user verifications.</div>
          </div>
          <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:0;">
            <?php foreach ($pendingUsers as $u): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);padding:var(--space-3) 0;border-bottom:1px solid var(--gray-100);">
              <div style="flex:1;min-width:0;">
                <div style="font-size:var(--text-sm);font-weight:600;color:var(--gray-900);display:flex;align-items:center;gap:var(--space-2);margin-bottom:3px;">
                  <?= e($u['name']) ?>
                  <span class="badge <?= $u['role'] === 'client' ? 'badge-info' : 'badge-primary' ?>" style="font-size:10px;"><?= ucfirst($u['role']) ?></span>
                </div>
                <div style="font-size:var(--text-xs);color:var(--gray-400);">
                  <?php if ($u['company']): ?><?= e($u['company']) ?> · <?php endif; ?><?= e($u['email']) ?>
                </div>
              </div>
              <a href="<?= APP_URL ?>/admin/users.php?action=verify&id=<?= $u['id'] ?>"
                 class="btn btn-sm" style="background:var(--accent);color:white;border:none;white-space:nowrap;flex-shrink:0;"
                 onclick="return confirm('Verify <?= e(addslashes($u['name'])) ?>?')">Verify</a>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

      </div>

      <!-- Recent Deals -->
      <div class="panel reveal">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-5);">
          <div style="display:flex;align-items:center;gap:var(--space-3);">
            <i data-lucide="handshake" style="width:16px;height:16px;color:var(--accent);"></i>
            <h3 style="font-size:var(--text-base);font-weight:700;color:var(--gray-900);margin:0;">Recent Deals</h3>
          </div>
          <a href="<?= APP_URL ?>/admin/approve_deals.php" class="btn btn-outline btn-sm">Manage All</a>
        </div>

        <?php if (empty($recentDeals)): ?>
        <div class="empty-state">
          <div class="empty-icon">
            <i data-lucide="handshake" style="width:28px;height:28px;"></i>
          </div>
          <div class="empty-title">No deals yet</div>
          <div class="empty-desc">Deals appear once a client accepts a bid.</div>
        </div>
        <?php else: ?>
        <div class="data-table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Tender</th>
                <th>Deal ID</th>
                <th>Value</th>
                <th>Status</th>
                <th>Date</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentDeals as $d):
                $revealed  = !empty($d['revealed_at']);
                $bothPaid  = $d['client_paid'] && $d['agency_paid'];
                if ($revealed)            { $statusClass = 'success'; $statusLabel = 'Complete'; $icon = 'check-circle-2'; }
                elseif (!$d['admin_approved']) { $statusClass = 'danger'; $statusLabel = 'Needs Approval'; $icon = 'clock'; }
                elseif ($bothPaid)        { $statusClass = 'success'; $statusLabel = 'Both Paid'; $icon = 'check-circle-2'; }
                else                      { $statusClass = 'warning'; $statusLabel = 'Awaiting Payment'; $icon = 'hourglass'; }
              ?>
              <tr>
                <td style="font-weight:600;color:var(--gray-900);"><?= e($d['title']) ?></td>
                <td style="font-family:var(--font-mono);font-size:var(--text-xs);color:var(--gray-400);">#<?= $d['id'] ?></td>
                <td style="font-weight:700;color:var(--accent);font-family:var(--font-mono);">&#8377;<?= number_format((float)$d['quoted_price']) ?></td>
                <td>
                  <span class="badge badge-<?= $statusClass ?>" style="display:inline-flex;align-items:center;gap:4px;">
                    <i data-lucide="<?= $icon ?>" style="width:11px;height:11px;"></i>
                    <?= $statusLabel ?>
                  </span>
                </td>
                <td style="font-size:var(--text-xs);color:var(--gray-400);"><?= date('d M Y', strtotime($d['created_at'])) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 1024px) {
  div[style*="grid-template-columns:repeat(4"] { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 768px) {
  div[style*="grid-template-columns:1fr 1fr"] { grid-template-columns: 1fr !important; }
  div[style*="grid-template-columns:repeat(4"] { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 480px) {
  div[style*="grid-template-columns:repeat(4"] { grid-template-columns: 1fr !important; }
}
</style>
</body>
</html>
