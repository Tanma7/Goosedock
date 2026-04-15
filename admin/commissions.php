<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin');

$db = getDB();

$filter = $_GET['filter'] ?? 'all';
$valid  = ['all', 'pending', 'paid', 'disputed'];
if (!in_array($filter, $valid, true)) $filter = 'all';

$where = $filter === 'all' ? '' : "WHERE c.status = '$filter'";

$commissions = $db->query(
    "SELECT c.*, d.id AS deal_id, t.title,
            u.name AS payer_name, u.email AS payer_email
     FROM commissions c
     JOIN accepted_deals d ON d.id = c.deal_id
     JOIN tenders t        ON t.id = d.tender_id
     JOIN users u          ON u.id = c.payer_id
     $where
     ORDER BY c.created_at DESC"
)->fetchAll();

$totalRevenue = (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE status='paid'")->fetchColumn();
$pendingAmt   = (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE status='pending'")->fetchColumn();

$counts = [];
foreach ($valid as $f) {
    $counts[$f] = $f === 'all'
        ? (int)$db->query("SELECT COUNT(*) FROM commissions")->fetchColumn()
        : (int)$db->query("SELECT COUNT(*) FROM commissions WHERE status='$f'")->fetchColumn();
}

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="securebid_commissions_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Deal ID', 'Tender', 'Payer', 'Email', 'Role', 'Amount (Rs.)', 'Rate %', 'Status', 'Paid At', 'Created']);
    foreach ($commissions as $c) {
        fputcsv($out, [
            $c['deal_id'], $c['title'], $c['payer_name'], $c['payer_email'],
            $c['payer_type'], number_format($c['amount'], 2), $c['rate_pct'],
            $c['status'], $c['paid_at'] ?? '', $c['created_at'],
        ]);
    }
    fclose($out); exit;
}

$flash     = getFlash();
$activeNav = 'commissions';

$filterIcons = ['all' => 'list', 'pending' => 'clock', 'paid' => 'check-circle-2', 'disputed' => 'alert-triangle'];
$statusBadge = ['paid' => 'success', 'pending' => 'warning', 'disputed' => 'danger'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Commission Ledger — SecureBid Admin</title>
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
          <div class="topbar-title">Commission Ledger</div>
          <div class="topbar-sub"><?= $counts['all'] ?> entries</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="?filter=<?= $filter ?>&export=csv" class="btn btn-outline btn-sm" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="download" style="width:15px;height:15px;"></i> Export CSV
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

      <!-- KPI strip -->
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--space-4);margin-bottom:var(--space-6);">
        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Revenue Collected</span>
            <div class="stat-icon" style="background:rgba(232,160,32,.12);color:var(--accent);">
              <i data-lucide="indian-rupee" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:var(--text-2xl);">&#8377;<?= number_format($totalRevenue) ?></div>
          <div class="stat-change positive">Commission collected</div>
        </div>
        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Pending Collection</span>
            <div class="stat-icon" style="background:rgba(46,117,182,.1);color:var(--secondary);">
              <i data-lucide="clock" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:var(--text-2xl);">&#8377;<?= number_format($pendingAmt) ?></div>
          <div class="stat-change neutral">Awaiting payment</div>
        </div>
        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Total Entries</span>
            <div class="stat-icon" style="background:var(--primary-lighter);color:var(--primary);">
              <i data-lucide="list" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $counts['all'] ?>"><?= $counts['all'] ?></div>
          <div class="stat-change neutral">All time</div>
        </div>
        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Paid Entries</span>
            <div class="stat-icon" style="background:var(--success-light);color:var(--success);">
              <i data-lucide="check-circle-2" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" data-target="<?= $counts['paid'] ?>"><?= $counts['paid'] ?></div>
          <div class="stat-change positive">Confirmed paid</div>
        </div>
      </div>

      <!-- Filter tabs -->
      <div class="tab-bar" style="margin-bottom:var(--space-5);">
        <?php foreach ($valid as $f): ?>
        <a href="?filter=<?= $f ?>" class="tab-item <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $filterIcons[$f] ?>" style="width:14px;height:14px;"></i>
          <?= ucfirst($f) ?>
          <span class="badge <?= $filter === $f ? 'badge-primary' : 'badge-info' ?>" style="font-size:11px;padding:1px 7px;"><?= $counts[$f] ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <?php if (empty($commissions)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="indian-rupee" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No commission entries</div>
        <div class="empty-desc">Entries appear when deals are approved.</div>
      </div>
      <?php else: ?>
      <div class="panel" style="padding:0;overflow:hidden;">
        <div class="data-table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Deal</th>
                <th>Tender</th>
                <th>Payer</th>
                <th>Role</th>
                <th>Amount</th>
                <th>Rate</th>
                <th>Status</th>
                <th>Paid At</th>
                <th>Created</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($commissions as $c): ?>
              <tr>
                <td>
                  <a href="approve_deals.php" style="color:var(--secondary);font-weight:600;font-family:var(--font-mono);font-size:var(--text-xs);">#<?= $c['deal_id'] ?></a>
                </td>
                <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:var(--text-sm);"><?= e($c['title']) ?></td>
                <td>
                  <div style="font-weight:600;font-size:var(--text-sm);color:var(--gray-900);"><?= e($c['payer_name']) ?></div>
                  <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= e($c['payer_email']) ?></div>
                </td>
                <td>
                  <span class="badge <?= $c['payer_type'] === 'client' ? 'badge-info' : 'badge-primary' ?>">
                    <?= ucfirst($c['payer_type']) ?>
                  </span>
                </td>
                <td style="font-weight:700;color:var(--accent);font-family:var(--font-mono);">&#8377;<?= number_format((float)$c['amount']) ?></td>
                <td style="color:var(--gray-500);font-size:var(--text-sm);"><?= $c['rate_pct'] ?>%</td>
                <td>
                  <span class="badge badge-<?= $statusBadge[$c['status']] ?? 'warning' ?>">
                    <?= ucfirst($c['status']) ?>
                  </span>
                </td>
                <td style="font-size:var(--text-xs);color:var(--gray-400);"><?= $c['paid_at'] ? date('d M Y', strtotime($c['paid_at'])) : '—' ?></td>
                <td style="font-size:var(--text-xs);color:var(--gray-400);"><?= date('d M Y', strtotime($c['created_at'])) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 1024px) {
  div[style*="grid-template-columns:repeat(4"] { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 480px) {
  div[style*="grid-template-columns:repeat(4"] { grid-template-columns: 1fr !important; }
}
</style>
</body>
</html>
