<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin,manager');

$db = getDB();

require_once __DIR__ . '/../config/commissions.php';
generateDueCommissions($db);

$filter = $_GET['filter'] ?? 'all';
$valid  = ['all', 'pending', 'paid', 'disputed'];
if (!in_array($filter, $valid, true)) $filter = 'all';

$where = $filter === 'all' ? '' : "WHERE c.status = '$filter'";

$commissions = $db->query(
    "SELECT c.*, d.id AS deal_id, d.tender_id, d.bid_id,
            t.title, t.public_id AS tender_pid,
            b.public_id AS bid_pid,
            u.name AS payer_name, u.email AS payer_email
     FROM commissions c
     JOIN accepted_deals d ON d.id = c.deal_id
     JOIN tenders t        ON t.id = d.tender_id
     LEFT JOIN bids b      ON b.id = d.bid_id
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
    header('Content-Disposition: attachment; filename="GooseDock_commissions_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Deal ID', 'Tender ID', 'Bid ID', 'Tender', 'Payer', 'Email', 'Role', 'Amount (Rs.)', 'Rate %', 'Type', 'Period', 'Status', 'Paid At', 'Created']);
    foreach ($commissions as $c) {
        fputcsv($out, [
            '#' . $c['deal_id'],
            $c['tender_pid'] ?: '#' . $c['tender_id'],
            $c['bid_pid'] ?: '#' . $c['bid_id'],
            $c['title'], $c['payer_name'], $c['payer_email'],
            $c['payer_type'], number_format($c['amount'], 2), $c['rate_pct'],
            $c['commission_type'], $c['period_month'],
            $c['status'], $c['paid_at'] ?? '', $c['created_at'],
        ]);
    }
    fclose($out); exit;
}

$flash     = getFlash();
$activeNav = 'commissions';

$filterIcons = ['all' => 'list', 'pending' => 'clock', 'paid' => 'check-circle-2', 'disputed' => 'alert-triangle'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Commission Ledger — GooseDock Admin</title>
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
  /* ── Filter Tabs — editorial underline ─────────── */
  .at-tabs { display:flex; gap:0; flex-wrap:wrap; margin-bottom:18px; border-bottom:2px solid rgba(26,20,20,.1); }
  .at-tab {
    display:inline-flex; align-items:center; gap:8px;
    padding:10px 18px 11px; border-radius:0;
    border:none; background:transparent;
    font-family:'Plus Jakarta Sans',sans-serif;
    color:rgba(26,20,20,.55); font-size:.7rem; font-weight:800;
    letter-spacing:1.1px; text-transform:uppercase;
    text-decoration:none; transition:all .2s; cursor:pointer;
    position:relative; margin-bottom:-2px;
  }
  .at-tab i { color:#c0654a; transition:transform .15s; }
  .at-tab:hover { color:#1a1414; background:rgba(192,101,74,.04); }
  .at-tab:hover i { transform:scale(1.08); color:#2c6a54; }
  .at-tab::after {
    content:''; position:absolute; left:18%; right:18%; bottom:-2px;
    height:3px; background:transparent; transition:all .2s;
  }
  .at-tab.active { color:#2c6a54; background:linear-gradient(180deg,rgba(192,101,74,.06) 0%,transparent 100%); }
  .at-tab.active::after { background:linear-gradient(90deg,#2c6a54,#c0654a); left:0; right:0; }
  .at-tab svg { width:13px; height:13px; }
  .at-tab-count {
    display:inline-flex; align-items:center; justify-content:center;
    min-width:20px; padding:2px 7px; border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.58rem; font-weight:900; letter-spacing:0;
    border:1px solid rgba(26,20,20,.1);
    background:rgba(26,20,20,.06); color:rgba(26,20,20,.55);
  }
  .at-tab.active .at-tab-count { background:#2c6a54; color:#FAF9F5; border-color:#2c6a54; }

  /* ── Sharp KPI stat-card icons (override gd-theme circles) ── */
  .kpi-grid .stat-card {
    border-radius:0 !important;
    border:1px solid rgba(26,20,20,.1) !important;
    box-shadow:0 1px 2px rgba(0,0,0,.03) !important;
    transition:transform .18s, box-shadow .18s, border-color .18s;
  }
  .kpi-grid .stat-card:hover {
    transform:translateY(-1px);
    border-color:rgba(192,101,74,.28) !important;
    box-shadow:0 6px 16px rgba(44,106,84,.1) !important;
  }
  .kpi-grid .stat-card .stat-icon {
    border-radius:0 !important;
    width:36px !important;
    height:36px !important;
    border:1px solid rgba(0,0,0,.06) !important;
  }
  .kpi-grid .stat-card .stat-icon svg { filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.12)); }

  /* ── Commission Table — editorial ────────────── */
  .comm-table-wrap {
    overflow-x:auto;
    border-radius:0;
    border:1px solid rgba(26,20,20,.1);
    background:#fff;
    box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
  }
  .comm-table { width:100%; border-collapse:collapse; font-size:.84rem; }
  .comm-table thead th {
    padding:11px 14px; text-align:left;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.6rem; font-weight:900; letter-spacing:1.1px;
    text-transform:uppercase; color:#FAF9F5;
    background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border-bottom:2px solid #c0654a;
    white-space:nowrap;
    position:sticky;top:0;z-index:1;
  }
  .comm-table tbody tr {
    border-bottom:1px dashed rgba(26,20,20,.1);
    transition:background .15s;
  }
  .comm-table tbody tr:last-child { border-bottom:none; }
  @media(min-width:769px){ .comm-table tbody tr:nth-child(even) { background:#f6faf8; } }
  .comm-table tbody tr:hover {
    background:#eef7f2;
    box-shadow:inset 3px 0 0 #2c6a54;
  }
  .comm-table td { padding:11px 14px; vertical-align:middle; }

  /* ID chips — unified editorial styling */
  .id-chip {
    display:inline-flex; align-items:center; gap:5px;
    padding:3px 9px; border-radius:4px;
    font-family:'Inter',monospace; font-size:.7rem; font-weight:700;
    letter-spacing:.2px; text-decoration:none;
    transition:background .15s,border-color .15s;
    border:1px solid; text-transform:uppercase;
  }
  .id-chip svg{width:11px;height:11px;flex-shrink:0}

  /* Deal ID — coral */
  .id-deal {
    background:rgba(192,101,74,.08);
    border-color:rgba(192,101,74,.3);
    color:#c0654a;
  }
  .id-deal:hover{background:rgba(192,101,74,.15);border-color:#c0654a}

  /* Tender ID — sage */
  .id-tender {
    background:rgba(44,106,84,.08);
    border-color:rgba(44,106,84,.28);
    color:#2c6a54;
  }
  .id-tender:hover{background:rgba(44,106,84,.14);border-color:#2c6a54}

  /* Bid ID — neutral dark */
  .id-bid {
    background:rgba(26,20,20,.05);
    border-color:rgba(26,20,20,.18);
    color:#1a1414;
  }
  .id-bid:hover{background:rgba(26,20,20,.1);border-color:rgba(26,20,20,.3)}

  /* Legacy class — kept for backwards compatibility */
  .deal-id-chip {
    display:inline-flex; align-items:center; gap:5px;
    padding:4px 10px; border-radius:var(--r-sm);
    background:var(--accent-pale); border:1px solid var(--accent-border);
    color:var(--accent); font-size:.75rem; font-weight:700;
    font-family:'Courier New',monospace; text-decoration:none;
    transition:background .15s;
  }
  .deal-id-chip:hover { background:var(--accent-border); }

  /* Payer */
  .payer-name { font-family:'Plus Jakarta Sans',sans-serif; font-weight:800; color:#1a1414; font-size:.84rem; letter-spacing:-.1px; }
  .payer-email { font-family:'Inter',sans-serif; font-size:.72rem; color:rgba(26,20,20,.5); margin-top:2px; }

  /* Tender */
  .tender-title {
    display:block; max-width:200px;
    overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
    color:#1a1414; font-size:.84rem;
  }

  /* Role pill — editorial 4px */
  .role-pill {
    display:inline-flex; align-items:center;
    padding:3px 9px; border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.58rem; font-weight:900;
    text-transform:uppercase; letter-spacing:.7px;
  }
  .rp-client { background:rgba(44,106,84,.08); color:#2c6a54; border:1px solid rgba(44,106,84,.28); }
  .rp-agency { background:rgba(192,101,74,.08); color:#c0654a; border:1px solid rgba(192,101,74,.3); }

  /* Amount / Rate */
  .amount-val { font-family:'Plus Jakarta Sans',sans-serif; font-weight:900; color:#2c6a54; font-size:.92rem; letter-spacing:-.3px; }
  .rate-val   { font-family:'Plus Jakarta Sans',sans-serif; color:rgba(26,20,20,.65); font-size:.78rem; font-weight:700; }

  /* Status pills — editorial 4px brand colors */
  .cs-pill {
    display:inline-flex; align-items:center; gap:5px;
    padding:3px 10px; border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.6rem; font-weight:900;
    letter-spacing:.5px; text-transform:uppercase; white-space:nowrap;
  }
  .cs-pill::before { content:''; width:6px; height:6px; border-radius:50%; flex-shrink:0; }
  .cs-paid     { background:rgba(44,106,84,.08); color:#2c6a54; border:1px solid rgba(44,106,84,.28); }
  .cs-paid::before     { background:#2c6a54; box-shadow:0 0 0 0 #2c6a54; animation:pulseDot 1.8s infinite; }
  .cs-pending  { background:rgba(217,119,6,.08); color:#d97706; border:1px solid rgba(217,119,6,.3); }
  .cs-pending::before  { background:#d97706; box-shadow:0 0 0 0 #d97706; animation:pulseDot 1.8s infinite; }
  .cs-disputed { background:rgba(220,38,38,.06); color:#dc2626; border:1px solid rgba(220,38,38,.25); }
  .cs-disputed::before { background:#dc2626; }
  @keyframes pulseDot { 70% { box-shadow:0 0 0 5px transparent; } 100% { box-shadow:0 0 0 0 transparent; } }

  /* Date cells */
  .date-val { font-family:'Plus Jakarta Sans',sans-serif; font-size:.74rem; color:rgba(26,20,20,.55); font-weight:600; }

  /* KPI responsive */
  @media (max-width:1024px) { .kpi-grid { grid-template-columns:repeat(2,1fr) !important; } }
  @media (max-width:768px) {
    .kpi-grid { grid-template-columns:repeat(2,1fr) !important; gap:8px !important; }
    /* Filter tabs scroll horizontally */
    .at-tabs,.comm-tabs{flex-wrap:nowrap !important;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;margin:0 -16px 14px;padding:0 16px}
    .at-tabs::-webkit-scrollbar,.comm-tabs::-webkit-scrollbar{display:none}
    .at-tab,.comm-tab{flex-shrink:0;padding:7px 12px;font-size:.74rem}
    /* Commission table → card layout */
    .comm-table{display:block;font-size:.85rem}
    .comm-table thead{display:none}
    .comm-table tbody{display:block}
    .comm-table tbody tr{
      display:block;padding:12px 14px;
      border:1px solid rgba(0,0,0,.08);
      border-left:3px solid #c0654a;
      margin-bottom:10px;background:#fff;
      box-shadow:0 2px 6px rgba(44,106,84,.04);
    }
    .comm-table td{display:block;padding:0 !important;border:0 !important;line-height:1.4}
    .comm-table td:first-child{font-size:.92rem;font-weight:700;color:#1a1414;margin-bottom:8px;padding-bottom:8px !important;border-bottom:1px dashed rgba(26,20,20,.1) !important}
    .comm-table td:not(:first-child){display:inline-flex;align-items:center;flex-wrap:wrap;margin:3px 10px 3px 0;font-size:.78rem}
    .comm-table td:last-child{margin-top:8px;padding-top:8px !important;border-top:1px dashed rgba(26,20,20,.08) !important;width:100%;justify-content:flex-end}
  }
  @media (max-width:480px)  { .kpi-grid { grid-template-columns:repeat(2,1fr) !important; } }
  </style>
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="topbar-title">Commission Ledger</div>
          <div class="topbar-sub"><?= $counts['all'] ?> entries total</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="?filter=<?= $filter ?>&export=csv" class="hide-on-mobile"
           style="display:inline-flex;align-items:center;gap:7px;padding:8px 16px;background:#fff;color:#2c6a54;border:1px solid rgba(44,106,84,.28);border-bottom:3px solid #c0654a;border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;text-decoration:none;transition:all .15s;">
          <i data-lucide="download" style="width:14px;height:14px;"></i>
          Export CSV
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom:var(--sp-6);display:flex;align-items:center;gap:var(--sp-2);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- KPI strip -->
      <div class="kpi-grid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--sp-4);margin-bottom:var(--sp-6);">

        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Revenue Collected</span>
            <div class="stat-icon" style="background:rgba(16,185,129,.12);color:#059669;">
              <i data-lucide="indian-rupee" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:1.5rem;">&#8377;<?= number_format($totalRevenue) ?></div>
          <div class="stat-change positive">Commission collected</div>
        </div>

        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Pending Collection</span>
            <div class="stat-icon" style="background:var(--warn-pale);color:#c0654a;">
              <i data-lucide="clock" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:1.5rem;">&#8377;<?= number_format($pendingAmt) ?></div>
          <div class="stat-change neutral">Awaiting payment</div>
        </div>

        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Total Entries</span>
            <div class="stat-icon" style="background:var(--accent-pale);color:var(--accent);">
              <i data-lucide="list" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value"><?= $counts['all'] ?></div>
          <div class="stat-change neutral">All time</div>
        </div>

        <div class="stat-card">
          <div class="stat-header">
            <span class="stat-label">Paid Entries</span>
            <div class="stat-icon" style="background:rgba(16,185,129,.12);color:#059669;">
              <i data-lucide="check-circle-2" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value"><?= $counts['paid'] ?></div>
          <div class="stat-change positive">Confirmed paid</div>
        </div>

      </div>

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

      <?php if (empty($commissions)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="indian-rupee" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No commission entries</div>
        <div class="empty-desc">Entries appear here once deals are approved and commissions are recorded.</div>
      </div>
      <?php else: ?>
      <div class="panel" style="padding:0;overflow:hidden;">
        <div class="comm-table-wrap">
          <table class="comm-table">
            <thead>
              <tr>
                <th>Deal</th>
                <th>Tender ID</th>
                <th>Bid ID</th>
                <th>Tender</th>
                <th>Payer</th>
                <th>Role</th>
                <th>Amount</th>
                <th>Rate</th>
                <th>Type</th>
                <th>Period</th>
                <th>Status</th>
                <th>Paid At</th>
                <th>Created</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($commissions as $c): ?>
              <tr>
                <td>
                  <span class="id-chip id-deal" title="Deal ID">
                    <i data-lucide="handshake"></i>
                    #<?= $c['deal_id'] ?>
                  </span>
                </td>
                <td>
                  <?php if (!empty($c['tender_pid'])): ?>
                    <a href="<?= APP_URL ?>/profile/tender.php?id=<?= e($c['tender_pid']) ?>" target="_blank" class="id-chip id-tender" title="View tender">
                      <i data-lucide="file-text"></i>
                      <?= e($c['tender_pid']) ?>
                    </a>
                  <?php else: ?>
                    <span class="id-chip id-tender">
                      <i data-lucide="file-text"></i>
                      #<?= (int)$c['tender_id'] ?>
                    </span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($c['bid_pid'])): ?>
                    <a href="<?= APP_URL ?>/profile/bid.php?id=<?= e($c['bid_pid']) ?>" target="_blank" class="id-chip id-bid" title="View bid">
                      <i data-lucide="gavel"></i>
                      <?= e($c['bid_pid']) ?>
                    </a>
                  <?php else: ?>
                    <span class="id-chip id-bid">
                      <i data-lucide="gavel"></i>
                      #<?= (int)$c['bid_id'] ?>
                    </span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="tender-title" title="<?= e($c['title']) ?>"><?= e($c['title']) ?></span>
                </td>
                <td>
                  <div class="payer-name"><?= e($c['payer_name']) ?></div>
                  <div class="payer-email"><?= e($c['payer_email']) ?></div>
                </td>
                <td>
                  <span class="role-pill <?= $c['payer_type'] === 'client' ? 'rp-client' : 'rp-agency' ?>">
                    <?= ucfirst($c['payer_type']) ?>
                  </span>
                </td>
                <td>
                  <span class="amount-val">&#8377;<?= number_format((float)$c['amount']) ?></span>
                </td>
                <td>
                  <span class="rate-val"><?= $c['rate_pct'] ?>%</span>
                </td>
                <td><?= $c['commission_type'] === 'monthly'
                        ? 'Monthly' . ($c['month_index'] ? ' · #' . (int)$c['month_index'] : '')
                        : 'One-time' ?></td>
                <td><?= $c['period_month'] ? date('M Y', strtotime($c['period_month'])) : '—' ?></td>
                <td>
                  <?php $csClass = match($c['status']) {
                    'paid'     => 'cs-paid',
                    'disputed' => 'cs-disputed',
                    default    => 'cs-pending',
                  }; ?>
                  <span class="cs-pill <?= $csClass ?>"><?= ucfirst($c['status']) ?></span>
                </td>
                <td>
                  <span class="date-val">
                    <?= $c['paid_at'] ? date('d M Y', strtotime($c['paid_at'])) : '<span style="color:var(--ink-5);">—</span>' ?>
                  </span>
                </td>
                <td>
                  <span class="date-val"><?= date('d M Y', strtotime($c['created_at'])) ?></span>
                </td>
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
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>

