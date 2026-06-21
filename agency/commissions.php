<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';
require_once __DIR__ . '/../config/commissions.php';

$db  = getDB();
$uid = currentUserId();

generateDueCommissions($db);

$summary = agencyCommissionSummary($db, (int)$uid);

$rows = $db->prepare(
    "SELECT c.amount, c.rate_pct, c.status, c.commission_type, c.period_month, c.month_index, c.created_at,
            t.title, t.public_id AS tender_pid
     FROM commissions c
     JOIN accepted_deals d ON d.id=c.deal_id
     JOIN tenders t ON t.id=d.tender_id
     WHERE c.agency_id=?
     ORDER BY c.period_month DESC, c.created_at DESC"
);
$rows->execute([(int)$uid]);
$rows = $rows->fetchAll(PDO::FETCH_ASSOC);

$flash     = getFlash();
$activeNav = 'commissions';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Commissions — GooseDock</title>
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
    /* ── Commission summary strip ──────────────────────────── */
    .comm-summary {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 12px;
      margin-bottom: 22px;
    }
    .comm-stat {
      position: relative !important;
      background: #fff !important;
      border: 1px solid rgba(26,20,20,.1) !important;
      border-radius: 0 !important;
      padding: 14px 16px !important;
      display: flex !important;
      align-items: center !important;
      gap: 13px !important;
      transition: all .2s !important;
      box-shadow: 0 1px 2px rgba(0,0,0,.03) !important;
      text-decoration: none;
      color: inherit;
    }
    .comm-stat:hover {
      transform: translateY(-1px) !important;
      box-shadow: 0 4px 12px rgba(44,106,84,.1) !important;
      border-color: rgba(192,101,74,.3) !important;
    }
    .comm-stat:nth-child(1) { border-left: 3px solid #7c3aed !important; }
    .comm-stat:nth-child(2) { border-left: 3px solid #2c6a54 !important; }
    .comm-stat:nth-child(3) { border-left: 3px solid #c0654a !important; }
    .comm-stat-icon {
      width: 44px !important; height: 44px !important;
      border-radius: 0 !important;
      display: flex; align-items: center; justify-content: center; flex-shrink: 0;
      border: 1px solid transparent;
    }
    .comm-stat:nth-child(1) .comm-stat-icon { background: rgba(124,58,237,.08) !important; border-color: rgba(124,58,237,.2) !important; }
    .comm-stat:nth-child(2) .comm-stat-icon { background: rgba(44,106,84,.08) !important; border-color: rgba(44,106,84,.2) !important; }
    .comm-stat:nth-child(3) .comm-stat-icon { background: rgba(192,101,74,.08) !important; border-color: rgba(192,101,74,.2) !important; }
    .comm-stat-icon i { width: 22px !important; height: 22px !important; }
    .comm-stat:nth-child(1) .comm-stat-icon i { color: #7c3aed; }
    .comm-stat:nth-child(2) .comm-stat-icon i { color: #2c6a54; }
    .comm-stat:nth-child(3) .comm-stat-icon i { color: #c0654a; }
    .comm-stat-num {
      font-family: 'Plus Jakarta Sans', sans-serif !important;
      font-size: 1.35rem !important; font-weight: 800 !important;
      color: #1a1414 !important; line-height: 1;
      letter-spacing: -.5px;
    }
    .comm-stat-label {
      font-family: 'Plus Jakarta Sans', sans-serif !important;
      font-size: .58rem !important; color: #6b6b6b !important;
      text-transform: uppercase; letter-spacing: 1.4px;
      font-weight: 800 !important; margin-top: 4px !important;
    }

    /* ── Section header ───────────────────────────────────── */
    .comm-section-head {
      display: flex; align-items: center; justify-content: space-between;
      gap: 12px;
      background: linear-gradient(135deg, #1f5742 0%, #2c6a54 60%, #1f5742 100%);
      border-bottom: 3px solid #c0654a;
      padding: 14px 20px;
      margin-bottom: 0;
    }
    .comm-section-inner { display: flex; align-items: center; gap: 12px; }
    .comm-section-icon {
      width: 38px; height: 38px; flex-shrink: 0;
      background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.18);
      border-radius: 10px;
      display: flex; align-items: center; justify-content: center; color: #FAF9F5;
    }
    .comm-section-icon i { width: 18px; height: 18px; }
    .comm-eyebrow {
      font-family: 'Inter', sans-serif; font-size: .56rem; font-weight: 700;
      color: rgba(250,249,245,.6); text-transform: uppercase; letter-spacing: .9px;
    }
    .comm-heading {
      font-family: 'Plus Jakarta Sans', sans-serif; font-size: .9rem; font-weight: 900;
      color: #FAF9F5; letter-spacing: .4px; text-transform: uppercase; margin: 0;
    }
    .comm-total-badge {
      display: inline-flex; align-items: center; justify-content: center;
      min-width: 26px; height: 22px; padding: 0 9px;
      background: rgba(255,255,255,.16); color: #FAF9F5;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .7rem; font-weight: 900; border-radius: 999px;
    }

    /* ── Commission table ─────────────────────────────────── */
    .comm-table-wrap {
      border: 1px solid rgba(26,20,20,.1);
      box-shadow: 0 2px 8px rgba(44,106,84,.06), 0 1px 2px rgba(0,0,0,.03);
      margin-bottom: 24px;
      overflow-x: auto;
    }
    .comm-table {
      width: 100%; border-collapse: collapse;
      font-family: 'Inter', sans-serif; font-size: .82rem;
    }
    .comm-table thead tr {
      background: #f7f5ef;
      border-bottom: 2px solid rgba(26,20,20,.1);
    }
    .comm-table thead th {
      padding: 10px 16px;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .6rem; font-weight: 800;
      color: #6b6b6b; text-transform: uppercase; letter-spacing: 1.2px;
      text-align: left; white-space: nowrap;
    }
    .comm-table thead th:last-child { text-align: right; }
    .comm-table tbody tr {
      border-bottom: 1px solid rgba(26,20,20,.07);
      background: #fff;
      transition: background .15s;
    }
    .comm-table tbody tr:last-child { border-bottom: 0; }
    .comm-table tbody tr:hover { background: rgba(44,106,84,.03); }
    .comm-table td {
      padding: 12px 16px;
      color: #1a1414; vertical-align: middle;
    }
    .comm-table td:last-child { text-align: right; }
    .comm-tender-title {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .85rem; font-weight: 800; color: #1a1414;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
      max-width: 260px; display: block;
    }
    .comm-tender-pid {
      font-family: 'Inter', monospace;
      font-size: .62rem; color: rgba(26,20,20,.4);
      margin-top: 2px; display: block; letter-spacing: .3px;
    }

    /* Type badge */
    .comm-type-badge {
      display: inline-flex; align-items: center; padding: 2px 8px;
      border-radius: 3px; font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .52rem; font-weight: 900; letter-spacing: .5px;
      text-transform: uppercase; border: 1px solid currentColor;
      white-space: nowrap;
    }
    .comm-type-monthly { color: #7c3aed; background: rgba(124,58,237,.08); border-color: rgba(124,58,237,.25); }
    .comm-type-onetime { color: #c0654a; background: rgba(192,101,74,.08); border-color: rgba(192,101,74,.25); }

    /* Period */
    .comm-period {
      font-family: 'Inter', sans-serif;
      font-size: .76rem; font-weight: 600; color: rgba(26,20,20,.6);
    }

    /* Amount */
    .comm-amount {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .95rem; font-weight: 900;
      color: #7c3aed; white-space: nowrap;
    }

    /* Rate */
    .comm-rate {
      font-family: 'Inter', sans-serif;
      font-size: .76rem; font-weight: 700;
      color: rgba(26,20,20,.55);
    }

    /* Status pill */
    .comm-status-pill {
      display: inline-flex; align-items: center; gap: 5px;
      padding: 3px 10px; border-radius: 3px;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: .58rem; font-weight: 900; letter-spacing: .5px;
      text-transform: uppercase; border: 1.5px solid transparent;
      white-space: nowrap;
    }
    .comm-status-pill.pending {
      color: #c0654a; background: rgba(192,101,74,.08); border-color: rgba(192,101,74,.28);
    }
    .comm-status-pill.paid {
      color: #059669; background: rgba(5,150,105,.08); border-color: rgba(5,150,105,.28);
    }
    .comm-status-pill i { width: 11px !important; height: 11px !important; }

    /* ── Empty state ──────────────────────────────────────── */
    .comm-empty {
      display: flex; flex-direction: column; align-items: center;
      padding: 60px 24px;
      background: linear-gradient(180deg, #fffbf2, #fff);
      border: 1px dashed rgba(192,101,74,.4);
      border-left: 3px solid #c0654a;
      text-align: center;
    }
    .comm-empty-avatar {
      width: 72px; height: 72px;
      background: linear-gradient(180deg, #2c6a54 0%, #1f5742 100%);
      border-bottom: 3px solid #c0654a;
      display: flex; align-items: center; justify-content: center;
      margin-bottom: 18px;
      box-shadow: 0 6px 14px rgba(44,106,84,.2);
    }
    .comm-empty-avatar i { color: #FFD79E !important; filter: drop-shadow(0 1.5px 2px rgba(0,0,0,.25)); }
    .comm-empty-title {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 16px; font-weight: 800; text-transform: uppercase;
      letter-spacing: 1.4px; color: #1a1414; margin-bottom: 8px;
    }
    .comm-empty-desc {
      font-family: 'Inter', sans-serif; font-style: italic;
      font-size: 13px; color: #6b6b6b; max-width: 400px; line-height: 1.6;
    }

    @media(max-width: 768px) {
      .comm-summary { grid-template-columns: repeat(2, 1fr); gap: 10px; }
      .comm-table td, .comm-table th { padding: 10px 12px; }
      .comm-tender-title { max-width: 160px; }
    }
    @media(max-width: 480px) {
      .comm-summary { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Agency Workspace</div>
          <h1 class="gd-topbar-title">Commissions <span class="gd-topbar-accent">/</span> <em><?= count($rows) ?> entries</em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <a href="<?= APP_URL ?>/agency/my_bids.php" class="btn btn-primary btn-sm hide-on-mobile" style="display:flex;align-items:center;gap:6px;">
          <i data-lucide="gavel" style="width:15px;height:15px;"></i> My Bids
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--sp-5);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- ── Summary strip ──────────────────────────────────── -->
      <div class="comm-summary">
        <div class="comm-stat">
          <div class="comm-stat-icon">
            <i data-lucide="clock"></i>
          </div>
          <div>
            <div class="comm-stat-num">₹<?= number_format($summary['pending_total']) ?></div>
            <div class="comm-stat-label">Pending Total</div>
          </div>
        </div>
        <div class="comm-stat">
          <div class="comm-stat-icon">
            <i data-lucide="check-circle-2"></i>
          </div>
          <div>
            <div class="comm-stat-num">₹<?= number_format($summary['paid_total']) ?></div>
            <div class="comm-stat-label">Paid Total</div>
          </div>
        </div>
        <div class="comm-stat">
          <div class="comm-stat-icon">
            <i data-lucide="percent"></i>
          </div>
          <div>
            <div class="comm-stat-num"><?= (int)$summary['pending_count'] ?></div>
            <div class="comm-stat-label">Pending Entries</div>
          </div>
        </div>
      </div>

      <!-- ── Commission table ───────────────────────────────── -->
      <?php if (empty($rows)): ?>

        <div class="comm-empty">
          <div class="comm-empty-avatar">
            <i data-lucide="percent" style="width:36px;height:36px;"></i>
          </div>
          <div class="comm-empty-title">No Commissions Yet</div>
          <p class="comm-empty-desc">
            Commission entries appear here once a deal's work period begins. Win a bid and start a deal to see your commission schedule.
          </p>
        </div>

      <?php else: ?>

        <div class="comm-table-wrap">
          <div class="comm-section-head">
            <div class="comm-section-inner">
              <div class="comm-section-icon">
                <i data-lucide="receipt"></i>
              </div>
              <div>
                <div class="comm-eyebrow">Platform Fee</div>
                <h2 class="comm-heading">
                  Commission History
                  <span class="comm-total-badge" style="margin-left:8px;"><?= count($rows) ?></span>
                </h2>
              </div>
            </div>
          </div>

          <table class="comm-table">
            <thead>
              <tr>
                <th>Tender</th>
                <th>Type</th>
                <th>Period</th>
                <th>Rate</th>
                <th>Status</th>
                <th>Amount</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r): ?>
              <tr>
                <td>
                  <span class="comm-tender-title"><?= e($r['title']) ?></span>
                  <?php if (!empty($r['tender_pid'])): ?>
                  <span class="comm-tender-pid"><?= e($r['tender_pid']) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($r['commission_type'] === 'monthly'): ?>
                    <span class="comm-type-badge comm-type-monthly">Monthly · #<?= (int)$r['month_index'] ?></span>
                  <?php else: ?>
                    <span class="comm-type-badge comm-type-onetime">One-time</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="comm-period"><?= e(date('M Y', strtotime($r['period_month']))) ?></span>
                </td>
                <td>
                  <span class="comm-rate"><?= number_format((float)$r['rate_pct'], 1) ?>%</span>
                </td>
                <td>
                  <?php if ($r['status'] === 'paid'): ?>
                    <span class="comm-status-pill paid">
                      <i data-lucide="check-circle-2"></i> Paid
                    </span>
                  <?php else: ?>
                    <span class="comm-status-pill pending">
                      <i data-lucide="clock"></i> Pending
                    </span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="comm-amount">₹<?= number_format((float)$r['amount']) ?></span>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>lucide.createIcons();</script>
</body>
</html>
