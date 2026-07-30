<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('admin');

$db = getDB();

$stats = [
    'revenue'          => (float)$db->query("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE status='paid'")->fetchColumn(),
    'total_users'      => (int)$db->query("SELECT COUNT(*) FROM users WHERE role!='admin'")->fetchColumn(),
    'total_clients'    => (int)$db->query("SELECT COUNT(*) FROM users WHERE role='client'")->fetchColumn(),
    'total_agencies'   => (int)$db->query("SELECT COUNT(*) FROM users WHERE role='agency'")->fetchColumn(),
    'active_tenders'   => (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='live' AND deadline >= CURDATE()")->fetchColumn(),
    'pending_tenders'  => (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='pending'")->fetchColumn(),
    'total_deals'      => (int)$db->query("SELECT COUNT(*) FROM accepted_deals")->fetchColumn(),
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

$flash     = getFlash();
$activeNav = 'dashboard';
$adminUser = currentUser();

/* ── Pre-compute for profile card ─────────────────────── */
$needsAttention = $stats['pending_tenders'] + $stats['pending_verify'] + $stats['pending_upgrades'];
$adminSince = (isset($adminUser['created_at']) && $adminUser['created_at'])
    ? date('d M Y', strtotime($adminUser['created_at']))
    : null;
$revDisplay = (static function(float $n): string {
    if ($n >= 1_00_00_000) return '₹' . number_format($n / 1_00_00_000, 1) . 'Cr';
    if ($n >= 1_00_000)    return '₹' . number_format($n / 1_00_000, 1) . 'L';
    if ($n >= 1_000)       return '₹' . number_format($n / 1_000, 1) . 'K';
    return '₹' . number_format((int)$n);
})($stats['revenue']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard — GooseDock</title>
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
  /* ── Clickable stat cards ─────────────────────────────── */
  a.stat-card {
    display: block;
    text-decoration: none;
    color: inherit;
    border-radius: 0 !important;
    border:1px solid rgba(26,20,20,.1) !important;
    box-shadow: 0 1px 2px rgba(0,0,0,.03) !important;
    transition: transform .18s, box-shadow .18s, border-color .18s;
  }
  a.stat-card:hover {
    transform: translateY(-1px);
    border-color: rgba(192,101,74,.28) !important;
    box-shadow: 0 6px 16px rgba(44,106,84,.1) !important;
  }
  a.stat-card:hover .stat-label { color: #c0654a; }

  /* Force stat-icon to be sharp tile (overrides gd-theme.css circles) */
  .stat-card .stat-icon {
    border-radius: 0 !important;
    width: 36px !important;
    height: 36px !important;
    border: 1px solid rgba(0,0,0,.06) !important;
  }
  .stat-card .stat-icon svg{filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.12))}

  /* Sharp section-icon (the small colored circles before section titles) */
  .dash-section-head .dash-section-icon{
    border-radius:0 !important;
    width:28px !important;
    height:28px !important;
    border:1px solid rgba(26,20,20,.08);
  }

  /* ── Compact, flat KPI stat cards (desktop) ───────────────── */
  @media (min-width: 769px) {
    .dash-section { margin-bottom: 16px !important; }
    .kpi-grid { gap: 12px !important; }
    .kpi-grid .stat-card {
      padding: 11px 13px !important;
      transform: none !important;                  /* drop the 3D tilt for a clean, flat card */
      border-bottom-width: 1px !important;          /* slim the heavy bottom accent */
      box-shadow: 0 1px 2px rgba(0,0,0,.04) !important;
    }
    .kpi-grid .stat-card:hover {
      transform: translateY(-2px) !important;
      box-shadow: 0 6px 16px rgba(44,106,84,.1) !important;
      border-left-color: #c0654a !important;
    }
    .kpi-grid .stat-header { margin-bottom: 5px !important; }
    .kpi-grid .stat-icon { width: 28px !important; height: 28px !important; }
    .kpi-grid .stat-icon i, .kpi-grid .stat-icon svg { width: 14px !important; height: 14px !important; }
    .kpi-grid .stat-value { font-size: 18px !important; margin-bottom: 1px !important; }
    .kpi-grid .stat-label { font-size: 9.5px !important; }
    .kpi-grid .stat-change { font-size: 8.5px !important; letter-spacing: .3px; }
  }

  /* ── Responsive grid ──────────────────────────────────── */
  @media (max-width: 1024px) { .kpi-grid { grid-template-columns: repeat(2, 1fr) !important; } }
  @media (max-width: 768px)  {
    .kpi-grid { grid-template-columns: repeat(2, 1fr) !important; gap:10px !important; }
    .two-col  { grid-template-columns: 1fr !important; }
    .stat-card { padding:14px !important; }
    .stat-value { font-size:1.4rem !important; }
    .stat-label { font-size:.7rem !important; }
    .stat-icon  { width:32px !important; height:32px !important; }
    .stat-icon svg { width:14px !important; height:14px !important; }
  }
  @media (max-width: 480px)  {
    .kpi-grid { grid-template-columns: repeat(2, 1fr) !important; gap:8px !important; }
    .stat-value { font-size:1.2rem !important; }
  }

  /* ── Recent Deals + Activity tables → card layout on mobile ── */
  @media (max-width: 768px) {
    .data-table-wrap { overflow-x: visible; }
    .data-table thead { display: none; }
    .data-table, .data-table tbody, .data-table tr, .data-table td {
      display: block; width: 100%; border: 0;
    }
    .data-table tr {
      background: #fff;
      border: 1px solid rgba(26,20,20,.1);
      border-left: 3px solid #c0654a;
      padding: 12px 14px;
      margin-bottom: 10px;
      box-shadow: 0 2px 6px rgba(44,106,84,.04);
    }
    .data-table tr:hover { background: #fff; }
    .data-table td {
      padding: 0 !important;
      border: 0 !important;
      line-height: 1.4;
    }
    /* First cell = title (full width, prominent) */
    .data-table td:first-child {
      font-size: .95rem !important;
      font-weight: 700 !important;
      color: #1a1414 !important;
      margin-bottom: 8px;
      padding-bottom: 8px !important;
      border-bottom: 1px dashed rgba(26,20,20,.1) !important;
    }
    /* Remaining cells = inline chips */
    .data-table td:not(:first-child) {
      display: inline-flex !important;
      align-items: center;
      margin: 4px 10px 4px 0;
      font-size: .78rem !important;
    }
    /* Status pill cell — push to right edge */
    .data-table td:nth-child(4) {
      margin-left: auto;
      float: right;
    }
  }

  /* ══════════════════════════════════════════════════════
     Moderation Panels — 3D redesign
  ══════════════════════════════════════════════════════ */

  .two-col{ align-items:start; }

  /* ── Panel shell ── */
  .mod-panel{
    border-radius:0;
    overflow:hidden;
    background:#fff;
    border:1px solid rgba(26,20,20,.1);
    box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
    transition:transform .2s,box-shadow .2s,border-color .2s;
  }
  .mod-panel:hover{ border-color:rgba(192,101,74,.22); box-shadow:0 5px 14px rgba(44,106,84,.1); }

  /* ── Editorial header band ── */
  .mod-panel-hd{
    padding:12px 20px;
    display:flex;align-items:center;justify-content:space-between;gap:12px;
    border-bottom:3px solid #c0654a;
    position:relative;
  }
  .mod-hd-emerald{
    background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
  }
  .mod-hd-coral{
    background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%);
    border-bottom-color:#FFD79E;
  }

  /* header left group */
  .mod-panel-hd-left{
    display:flex;align-items:center;gap:10px;min-width:0;
  }
  .mod-panel-hd-icon{
    width:28px;height:28px;border-radius:0;flex-shrink:0;
    display:flex;align-items:center;justify-content:center;
    background:rgba(255,217,158,.18);
    border:1px solid rgba(255,217,158,.4);
  }
  .mod-panel-hd-icon i{color:#FFD79E !important;filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.25))}
  .mod-panel-hd-title{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.72rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;
    color:#FAF9F5;white-space:nowrap;
  }
  .mod-panel-count{
    display:inline-flex;align-items:center;
    padding:2px 8px;border-radius:4px;
    background:rgba(255,217,158,.2);
    border:1px solid rgba(255,217,158,.35);
    color:#FFD79E;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.6rem;font-weight:900;letter-spacing:.3px;
  }

  /* View All ghost pill (lives in header) */
  .mod-panel-viewall{
    display:inline-flex;align-items:center;gap:5px;
    padding:5px 12px;border-radius:0;flex-shrink:0;
    background:transparent;
    border:1px solid rgba(255,255,255,.3);
    color:#FAF9F5 !important;text-decoration:none;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.62rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
    transition:all .18s;
  }
  .mod-panel-viewall:hover{
    background:#FFD79E;
    border-color:#FFD79E;
    color:#1a1414 !important;
  }

  /* ── Panel body (card list) ── */
  .mod-panel-body{
    padding:12px 14px;
    display:flex;flex-direction:column;gap:8px;
    background:rgba(246,244,240,.6);
  }

  /* ── Item card ── */
  .mod-card{
    display:grid;
    grid-template-columns:minmax(0,1fr) auto;
    align-items:center;
    gap:12px;
    padding:11px 14px;
    background:#fff;
    border-radius:0;
    border:1px solid rgba(26,20,20,.08);
    border-left:3px solid #2c6a54;
    box-shadow:0 1px 2px rgba(0,0,0,.03);
    transition:transform .15s,box-shadow .15s,border-color .15s;
    cursor:pointer;
    user-select:none;
  }
  .mod-card:hover{
    transform:translateY(-1px);
    border-color:rgba(192,101,74,.28);
    box-shadow:0 4px 12px rgba(44,106,84,.08);
  }
  .mod-card:active{ transform:translateY(0); }
  .mod-card-coral{ border-left-color:#c0654a; }

  /* card inner layout for user cards (avatar + text) */
  .mod-card-inner{
    display:flex;align-items:center;gap:10px;min-width:0;
  }
  .mod-card-text{ min-width:0;flex:1; }

  .mod-card-title{
    font-size:.83rem;font-weight:650;color:var(--ink);
    display:flex;align-items:center;gap:6px;
    margin-bottom:3px;
    min-width:0;
  }
  .mod-card-title-text{
    overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;
  }
  .mod-card-meta{
    display:flex;flex-wrap:wrap;align-items:center;gap:7px;
    font-size:.71rem;color:var(--ink-4);
  }
  .mod-card-meta-item{
    display:inline-flex;align-items:center;gap:3px;
    overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
  }
  .mod-card-amt{
    background:rgba(44,106,84,.08);
    border:1px solid rgba(44,106,84,.22);
    color:#2c6a54;
    padding:2px 8px;border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-weight:800;font-size:.68rem;
    font-variant-numeric:tabular-nums;
    white-space:nowrap;flex-shrink:0;
  }
  .mod-meta-dot{
    color:rgba(26,20,20,.25);font-size:.45rem;flex-shrink:0;
  }

  /* ── User avatar tile (sharp editorial) ── */
  .mod-avatar{
    width:34px;height:34px;border-radius:0;flex-shrink:0;
    display:flex;align-items:center;justify-content:center;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.86rem;font-weight:900;color:#FAF9F5;letter-spacing:-.2px;
    background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%);
    border:1px solid #8a3d27;
    border-bottom:2px solid #6b2e1c;
  }
  .mod-avatar-client{
    background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border-color:#1f5742;
    border-bottom-color:#13322a;
  }

  /* ── Role / HT pills ── */
  .mod-pill{
    display:inline-flex;align-items:center;
    padding:2px 7px;border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.56rem;font-weight:900;letter-spacing:.5px;
    text-transform:uppercase;flex-shrink:0;
  }
  .mod-pill-ht{
    color:#FFD79E;
    background:rgba(44,106,84,.9);
    border:1px solid #2c6a54;
  }
  .mod-pill-client{
    color:#2c6a54;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.28);
  }
  .mod-pill-agency{
    color:#c0654a;background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.28);
  }

  /* ── REVIEW button — editorial sage ── */
  .mod-btn-review{
    display:inline-flex;align-items:center;justify-content:center;
    height:30px;padding:0 16px;flex-shrink:0;
    background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border:1px solid #1f5742;border-bottom:3px solid #c0654a;border-radius:0;
    color:#FAF9F5 !important;text-decoration:none;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.65rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
    box-shadow:0 3px 8px rgba(44,106,84,.25);
    white-space:nowrap;cursor:pointer;
    transition:transform .15s,box-shadow .15s;
  }
  .mod-btn-review:hover{
    color:#FAF9F5 !important;
    transform:translateY(-1px);
    box-shadow:0 5px 12px rgba(44,106,84,.4);
  }
  .mod-btn-review:active{ transform:translateY(0); }

  /* ── VERIFY button — editorial coral ── */
  .mod-btn-verify{
    display:inline-flex;align-items:center;justify-content:center;
    height:30px;padding:0 16px;flex-shrink:0;
    background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%);
    border:1px solid #8a3d27;border-bottom:3px solid #FFD79E;border-radius:0;
    color:#FAF9F5 !important;text-decoration:none;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.65rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
    box-shadow:0 3px 8px rgba(192,101,74,.3);
    white-space:nowrap;cursor:pointer;
    transition:transform .15s,box-shadow .15s;
  }
  .mod-btn-verify:hover{
    color:#FAF9F5 !important;
    transform:translateY(-1px);
    box-shadow:0 5px 12px rgba(192,101,74,.45);
  }
  .mod-btn-verify:active{ transform:translateY(0); }

  @media (max-width:768px){
    .two-col{ grid-template-columns:1fr !important; }
  }
  @media (max-width:560px){
    .mod-card{ grid-template-columns:1fr;gap:10px; }
    .mod-btn-review,.mod-btn-verify{ width:100%;height:36px;justify-content:center; }
  }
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
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Admin Console</div>
          <h1 class="gd-topbar-title">Dashboard <span class="gd-topbar-accent">/</span> <em>Platform overview</em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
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

      <!-- ── Admin Profile Card ─────────────────────────────── -->
      <section class="dash-section" style="margin-bottom:18px">
        <div class="adm-card<?= $needsAttention > 0 ? ' has-pending' : '' ?>">

          <!-- ① Identity -->
          <div class="adm-identity">
            <div class="adm-id-glow-top"></div>
            <div class="adm-id-glow-bot"></div>
            <div class="adm-avatar">
              <span><?= strtoupper(substr($adminUser['name'] ?? 'A', 0, 1)) ?></span>
              <i class="adm-avatar-badge" data-lucide="shield-check"></i>
            </div>
            <div class="adm-info">
              <div class="adm-info-eyebrow"><i data-lucide="zap"></i> Admin Console</div>
              <div class="adm-name"><?= e($adminUser['name'] ?? 'Administrator') ?></div>
              <?php if (!empty($adminUser['email'])): ?>
              <div class="adm-email"><?= e($adminUser['email']) ?></div>
              <?php endif; ?>
              <div class="adm-badges">
                <span class="adm-role-badge"><i data-lucide="shield"></i> Super Admin</span>
                <span class="adm-verified-pill"><i data-lucide="check-circle-2"></i> Verified</span>
              </div>
              <?php if ($adminSince): ?>
              <div class="adm-since"><i data-lucide="calendar"></i> Admin since <?= $adminSince ?></div>
              <?php endif; ?>
            </div>
          </div>

          <!-- ② Platform Stats (2×2 grid) -->
          <div class="adm-stats">
            <a href="<?= APP_URL ?>/admin/users.php" class="adm-stat adm-s-sage" title="All registered users">
              <div class="adm-stat-inner">
                <i data-lucide="users" class="adm-stat-ico"></i>
                <div class="adm-stat-num"><?= number_format($stats['total_users']) ?></div>
                <div class="adm-stat-lbl">Total Users</div>
              </div>
            </a>
            <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="adm-stat adm-s-coral" title="Live tenders">
              <div class="adm-stat-inner">
                <i data-lucide="file-text" class="adm-stat-ico"></i>
                <div class="adm-stat-num"><?= number_format($stats['active_tenders']) ?></div>
                <div class="adm-stat-lbl">Live Tenders</div>
              </div>
            </a>
            <a href="<?= APP_URL ?>/admin/commissions.php" class="adm-stat adm-s-green" title="Total deals closed">
              <div class="adm-stat-inner">
                <i data-lucide="handshake" class="adm-stat-ico"></i>
                <div class="adm-stat-num"><?= number_format($stats['total_deals']) ?></div>
                <div class="adm-stat-lbl">Deals Closed</div>
              </div>
            </a>
            <a href="<?= APP_URL ?>/admin/commissions.php" class="adm-stat adm-s-gold" title="Total platform revenue">
              <div class="adm-stat-inner">
                <i data-lucide="indian-rupee" class="adm-stat-ico"></i>
                <div class="adm-stat-num"><?= $revDisplay ?></div>
                <div class="adm-stat-lbl">Revenue</div>
              </div>
            </a>
          </div>

          <!-- ③ Action Queue -->
          <div class="adm-queue<?= $needsAttention > 0 ? ' adm-queue-alert' : '' ?>">
            <div class="adm-queue-hd">
              <?php if ($needsAttention > 0): ?>
                <i data-lucide="alert-circle"></i>
              <?php else: ?>
                <i data-lucide="check-circle-2"></i>
              <?php endif; ?>
              <span>Action Queue</span>
              <?php if ($needsAttention > 0): ?>
              <span class="adm-queue-total"><?= $needsAttention ?></span>
              <?php endif; ?>
            </div>
            <div class="adm-queue-body">
              <?php if ($needsAttention === 0): ?>
                <div class="adm-queue-clear"><i data-lucide="check-circle-2"></i> All Clear</div>
              <?php else: ?>
                <?php if ($stats['pending_tenders'] > 0): ?>
                <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="adm-queue-item">
                  <span class="adm-q-badge"><?= $stats['pending_tenders'] ?></span>
                  <span>Tender<?= $stats['pending_tenders'] !== 1 ? 's' : '' ?> to Review</span>
                </a>
                <?php endif; ?>
                <?php if ($stats['pending_verify'] > 0): ?>
                <a href="<?= APP_URL ?>/admin/users.php?filter=pending" class="adm-queue-item">
                  <span class="adm-q-badge adm-q-coral"><?= $stats['pending_verify'] ?></span>
                  <span>Verification<?= $stats['pending_verify'] !== 1 ? 's' : '' ?></span>
                </a>
                <?php endif; ?>
                <?php if ($stats['pending_upgrades'] > 0): ?>
                <a href="<?= APP_URL ?>/admin/upgrade_requests.php" class="adm-queue-item">
                  <span class="adm-q-badge adm-q-gold"><?= $stats['pending_upgrades'] ?></span>
                  <span>Premium Upgrade<?= $stats['pending_upgrades'] !== 1 ? 's' : '' ?></span>
                </a>
                <?php endif; ?>
              <?php endif; ?>
              <div class="adm-queue-foot">
                <i data-lucide="clock"></i>
                <span><?= date('d M Y, g:i A') ?></span>
              </div>
            </div>
          </div>

          <!-- ④ Actions -->
          <div class="adm-actions">
            <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="adm-cta">
              <i data-lucide="clipboard-check"></i>
              <span>Review Queue</span>
              <i data-lucide="arrow-right" class="adm-cta-arr"></i>
            </a>
            <a href="<?= APP_URL ?>/admin/users.php" class="adm-cta-ghost">
              <i data-lucide="users"></i>
              <span>Manage Users</span>
            </a>
            <a href="<?= APP_URL ?>/admin/upgrade_requests.php" class="adm-cta-ghost">
              <i data-lucide="crown"></i>
              <span>Premium Plans</span>
            </a>
          </div>

        </div>

        <style>
        /* ══════════════════════════════════════════════════════
           Admin Profile Card v2 — Command Center Layout
        ══════════════════════════════════════════════════════ */

        /* Card Shell */
        .adm-card {
          display:flex; align-items:stretch;
          background:#fff;
          border:1px solid rgba(26,20,20,.09);
          border-left:0; border-radius:0;
          box-shadow:0 4px 20px rgba(26,20,20,.08),0 1px 4px rgba(0,0,0,.04);
          overflow:hidden; position:relative;
          transition:box-shadow .3s;
        }
        /* Tri-colour gradient left bar: gold → coral → green */
        .adm-card::before {
          content:''; position:absolute; left:0; top:0; bottom:0; width:4px;
          background:linear-gradient(180deg,#d4a017 0%,#c0654a 48%,#2c6a54 100%);
          z-index:3;
        }
        .adm-card:hover { box-shadow:0 8px 30px rgba(26,20,20,.11),0 2px 6px rgba(0,0,0,.05); }
        .adm-card.has-pending::before {
          background:linear-gradient(180deg,#dc2626 0%,#d97706 48%,#c0654a 100%);
        }

        /* ── ① Identity ── */
        .adm-identity {
          display:flex; align-items:center; gap:12px;
          padding:12px 18px 12px 20px;
          background:linear-gradient(145deg,#0f0c0c 0%,#1c1414 45%,#0b1710 100%);
          border-right:1px solid rgba(255,255,255,.06);
          min-width:230px; max-width:270px; flex-shrink:0;
          position:relative; overflow:hidden; z-index:1;
        }
        .adm-id-glow-top {
          position:absolute; top:-50px; right:-20px;
          width:150px; height:150px;
          background:radial-gradient(circle,rgba(212,160,23,.2) 0%,transparent 65%);
          pointer-events:none;
        }
        .adm-id-glow-bot {
          position:absolute; bottom:-40px; left:10px;
          width:120px; height:120px;
          background:radial-gradient(circle,rgba(44,106,84,.18) 0%,transparent 65%);
          pointer-events:none;
        }
        .adm-avatar {
          position:relative; flex-shrink:0;
          width:46px; height:46px; border-radius:8px;
          background:linear-gradient(135deg,#d4a017 0%,#c0654a 45%,#8a3d27 100%);
          display:flex; align-items:center; justify-content:center;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-weight:900; font-size:1.25rem; color:#fff; letter-spacing:-1px;
          box-shadow:0 0 0 2px rgba(212,160,23,.28),0 6px 18px rgba(192,101,74,.4),inset 0 1.5px 0 rgba(255,255,255,.22);
          border-bottom:3px solid #6b2e1c;
          transition:transform .25s cubic-bezier(.4,0,.2,1);
          user-select:none; z-index:1;
        }
        .adm-avatar:hover { transform:scale(1.06) rotate(-1deg); }
        .adm-avatar-badge {
          position:absolute; bottom:-5px; right:-5px;
          width:20px; height:20px; padding:3.5px;
          background:linear-gradient(135deg,#d4a017,#c0654a); color:#fff;
          border:2px solid #0f0c0c; border-radius:50%;
          box-shadow:0 2px 8px rgba(212,160,23,.5);
        }
        .adm-info { display:flex; flex-direction:column; gap:2px; min-width:0; position:relative; z-index:1; }
        .adm-info-eyebrow {
          display:inline-flex; align-items:center; gap:4px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.52rem; font-weight:800;
          color:#d4a017; letter-spacing:1.4px; text-transform:uppercase; line-height:1; margin-bottom:1px;
        }
        .adm-info-eyebrow i { width:9px; height:9px; }
        .adm-name {
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:1rem; font-weight:900;
          color:#FAF9F5; letter-spacing:-.3px; line-height:1.2;
          overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:175px;
        }
        .adm-email {
          font-family:'Inter',sans-serif;
          font-size:.58rem; font-weight:500;
          color:rgba(250,249,245,.32); white-space:nowrap;
          overflow:hidden; text-overflow:ellipsis; max-width:175px; margin-top:1px;
        }
        .adm-badges { display:flex; flex-wrap:wrap; gap:4px; margin-top:5px; }
        .adm-role-badge {
          display:inline-flex; align-items:center; gap:3px;
          padding:2.5px 8px;
          background:linear-gradient(90deg,rgba(212,160,23,.22) 0%,rgba(192,101,74,.22) 100%);
          border:1px solid rgba(212,160,23,.42); border-radius:0;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.54rem; font-weight:800;
          color:#FFD79E; letter-spacing:.7px; text-transform:uppercase; white-space:nowrap;
        }
        .adm-role-badge i { width:8px; height:8px; }
        .adm-verified-pill {
          display:inline-flex; align-items:center; gap:3px;
          padding:2.5px 8px;
          background:rgba(44,106,84,.28); border:1px solid rgba(44,106,84,.4); border-radius:0;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.54rem; font-weight:800;
          color:rgba(160,220,190,.9); letter-spacing:.7px; text-transform:uppercase; white-space:nowrap;
        }
        .adm-verified-pill i { width:8px; height:8px; }
        .adm-since {
          display:inline-flex; align-items:center; gap:5px;
          margin-top:6px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.59rem; font-weight:600;
          color:rgba(250,249,245,.36); letter-spacing:.3px;
        }
        .adm-since i { width:10px; height:10px; }

        /* ── ② Stats 2×2 Grid ── */
        .adm-stats {
          display:grid;
          grid-template-columns:1fr 1fr;
          grid-template-rows:1fr 1fr;
          flex:1; border-right:1px solid rgba(26,20,20,.08);
          position:relative; z-index:1;
        }
        .adm-stat {
          display:flex; align-items:center; justify-content:center;
          text-decoration:none !important; color:inherit;
          border-right:1px solid rgba(26,20,20,.07);
          border-bottom:1px solid rgba(26,20,20,.07);
          padding:8px 10px;
          transition:background .18s; position:relative; overflow:hidden; cursor:pointer;
        }
        .adm-stat:nth-child(even)  { border-right:0; }
        .adm-stat:nth-child(3),.adm-stat:nth-child(4) { border-bottom:0; }
        .adm-stat::before {
          content:''; position:absolute; top:0; left:0; right:0; height:3px;
          transition:height .22s,opacity .22s;
        }
        .adm-stat:hover::before { height:100%; opacity:.06; }
        .adm-s-sage::before  { background:#2c6a54; }
        .adm-s-coral::before { background:#c0654a; }
        .adm-s-green::before { background:#059669; }
        .adm-s-gold::before  { background:#d97706; }
        .adm-stat-inner {
          display:flex; flex-direction:column; align-items:center; gap:2px;
          position:relative; z-index:1;
        }
        .adm-stat-ico {
          width:15px; height:15px; flex-shrink:0; opacity:.35;
          transition:color .15s,opacity .15s; margin-bottom:1px;
        }
        .adm-s-sage:hover  .adm-stat-ico { color:#2c6a54; opacity:1; }
        .adm-s-coral:hover .adm-stat-ico { color:#c0654a; opacity:1; }
        .adm-s-green:hover .adm-stat-ico { color:#059669; opacity:1; }
        .adm-s-gold:hover  .adm-stat-ico { color:#d97706; opacity:1; }
        .adm-stat-num {
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:1.15rem; font-weight:900;
          color:#1a1414; line-height:1; letter-spacing:-.5px;
          transition:color .15s;
        }
        .adm-s-sage:hover  .adm-stat-num { color:#2c6a54; }
        .adm-s-coral:hover .adm-stat-num { color:#c0654a; }
        .adm-s-green:hover .adm-stat-num { color:#059669; }
        .adm-s-gold:hover  .adm-stat-num { color:#d97706; }
        .adm-stat-lbl {
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.52rem; font-weight:800;
          color:rgba(26,20,20,.4);
          text-transform:uppercase; letter-spacing:.7px;
          white-space:nowrap; text-align:center;
        }

        /* ── ③ Action Queue ── */
        .adm-queue {
          display:flex; flex-direction:column;
          border-right:1px solid rgba(26,20,20,.08);
          min-width:165px; max-width:195px; flex-shrink:0;
          position:relative; z-index:1; overflow:hidden;
        }
        .adm-queue-hd {
          display:flex; align-items:center; gap:7px;
          padding:10px 14px 9px;
          background:rgba(26,20,20,.03);
          border-bottom:1px solid rgba(26,20,20,.07);
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.58rem; font-weight:800;
          color:rgba(26,20,20,.48); letter-spacing:.9px; text-transform:uppercase;
        }
        .adm-queue-hd i { width:12px; height:12px; flex-shrink:0; }
        .adm-queue.adm-queue-alert .adm-queue-hd {
          background:rgba(220,38,38,.04);
          border-bottom-color:rgba(220,38,38,.14); color:#dc2626;
        }
        .adm-queue-total {
          margin-left:auto;
          display:inline-flex; align-items:center; justify-content:center;
          min-width:20px; height:18px; padding:0 5px;
          background:#dc2626; color:#fff; border-radius:9px;
          font-size:.62rem; font-weight:900;
          box-shadow:0 1px 4px rgba(220,38,38,.42);
        }
        .adm-queue-body { display:flex; flex-direction:column; flex:1; }
        .adm-queue-clear {
          display:inline-flex; align-items:center; gap:5px;
          padding:10px 14px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.65rem; font-weight:800; color:#059669; letter-spacing:.2px;
        }
        .adm-queue-clear i { width:12px; height:12px; }
        .adm-queue-item {
          display:flex; align-items:center; gap:7px;
          padding:7px 14px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.62rem; font-weight:700; color:rgba(26,20,20,.68);
          text-decoration:none !important; line-height:1.25;
          transition:background .12s,color .12s;
          border-bottom:1px solid rgba(26,20,20,.05);
        }
        .adm-queue-item:hover { background:rgba(220,38,38,.04); color:#dc2626; }
        .adm-q-badge {
          display:inline-flex; align-items:center; justify-content:center;
          min-width:20px; height:20px; padding:0 5px;
          background:#dc2626; color:#fff; border-radius:0; flex-shrink:0;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.6rem; font-weight:900;
          box-shadow:0 1px 3px rgba(220,38,38,.35);
        }
        .adm-q-badge.adm-q-coral { background:#c0654a; box-shadow:0 1px 3px rgba(192,101,74,.35); }
        .adm-q-badge.adm-q-gold  { background:#d97706; box-shadow:0 1px 3px rgba(217,119,6,.35); }
        .adm-queue-foot {
          margin-top:auto; padding:7px 14px 8px;
          display:flex; align-items:center; gap:5px;
          font-family:'Inter',sans-serif;
          font-size:.56rem; color:rgba(26,20,20,.3); letter-spacing:.2px;
          border-top:1px solid rgba(26,20,20,.06);
        }
        .adm-queue-foot i { width:10px; height:10px; opacity:.45; }

        /* ── ④ Actions ── */
        .adm-actions {
          display:flex; flex-direction:column; align-items:stretch; justify-content:center;
          gap:6px; padding:14px 16px; flex-shrink:0;
          position:relative; z-index:1; min-width:152px;
        }
        .adm-cta {
          display:inline-flex; align-items:center; gap:8px;
          padding:9px 14px;
          background:linear-gradient(180deg,#c0654a 0%,#8a3d27 100%);
          color:#FAF9F5 !important; text-decoration:none !important;
          border-radius:0; border:1px solid #7a3420; border-bottom:3px solid #2c6a54;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.66rem; font-weight:900; letter-spacing:.5px; text-transform:uppercase;
          box-shadow:0 3px 10px rgba(192,101,74,.3);
          transition:transform .15s,box-shadow .15s; white-space:nowrap;
        }
        .adm-cta:hover { transform:translateY(-1px); box-shadow:0 5px 16px rgba(192,101,74,.42); }
        .adm-cta i[data-lucide] { width:12px; height:12px; flex-shrink:0; }
        .adm-cta-arr { opacity:.7; margin-left:auto; transition:transform .15s; }
        .adm-cta:hover .adm-cta-arr { transform:translateX(2px); }
        .adm-cta-ghost {
          display:inline-flex; align-items:center; gap:7px;
          padding:7px 14px; background:transparent;
          color:rgba(26,20,20,.6) !important; text-decoration:none !important;
          border-radius:0; border:1px solid rgba(26,20,20,.12);
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.64rem; font-weight:800; letter-spacing:.4px; text-transform:uppercase;
          transition:background .15s,color .15s,border-color .15s; white-space:nowrap;
        }
        .adm-cta-ghost:hover { background:rgba(26,20,20,.04); color:#1a1414 !important; border-color:rgba(26,20,20,.22); }
        .adm-cta-ghost i[data-lucide] { width:12px; height:12px; flex-shrink:0; }

        /* ── Responsive ── */
        @media(max-width:1100px){
          .adm-identity { min-width:200px; }
          .adm-queue { min-width:148px; }
        }
        @media(max-width:900px){
          .adm-card { flex-wrap:wrap; }
          .adm-identity { min-width:0; flex:1; max-width:none; border-bottom:1px solid rgba(255,255,255,.07); }
          .adm-queue { min-width:0; flex:1; max-width:none; border-right:0; border-bottom:1px solid rgba(26,20,20,.08); }
          .adm-actions { border-bottom:1px solid rgba(26,20,20,.08); flex-direction:row; min-width:0; width:100%; }
          .adm-cta,.adm-cta-ghost { flex:1; justify-content:center; }
          .adm-stats { order:4; width:100%; border-right:0; border-top:1px solid rgba(26,20,20,.07); }
        }
        @media(max-width:580px){
          .adm-card { flex-direction:column; flex-wrap:nowrap; }
          .adm-identity,.adm-queue,.adm-actions { width:100%; max-width:none; border-right:0; order:unset; }
          .adm-actions { flex-direction:column; }
          .adm-cta,.adm-cta-ghost { justify-content:flex-start; }
          .adm-stats { order:unset; grid-template-columns:1fr 1fr 1fr 1fr; grid-template-rows:1fr; }
          .adm-stat { border-bottom:0 !important; border-right:1px solid rgba(26,20,20,.07) !important; }
          .adm-stat:last-child { border-right:0 !important; }
        }
        @media(max-width:420px){
          .adm-stats { grid-template-columns:1fr 1fr; grid-template-rows:1fr 1fr; }
          .adm-stat { border-right:1px solid rgba(26,20,20,.07) !important; border-bottom:1px solid rgba(26,20,20,.07) !important; }
          .adm-stat:nth-child(even) { border-right:0 !important; }
          .adm-stat:nth-child(3),.adm-stat:nth-child(4) { border-bottom:0 !important; }
          .adm-stat-ico { display:none; }
          .adm-stat-num { font-size:1.15rem; }
        }
        </style>
      </section>

      <!-- Attention banner -->
      <?php $needsAttention = $stats['pending_tenders'] + $stats['pending_verify'] + $stats['pending_upgrades']; ?>
      <?php if ($needsAttention > 0): ?>
      <div style="display:flex;align-items:center;gap:14px;padding:11px 18px;background:rgba(220,38,38,.05);border:1px solid rgba(220,38,38,.22);border-left:3px solid #dc2626;border-radius:0;margin-bottom:20px;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:9px;">
          <i data-lucide="alert-circle" style="width:18px;height:18px;color:#dc2626;flex-shrink:0;"></i>
          <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414;"><?= $needsAttention ?> item<?= $needsAttention !== 1 ? 's' : '' ?> need your attention</span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px;">
          <?php if ($stats['pending_tenders'] > 0): ?>
          <a href="<?= APP_URL ?>/admin/approve_tenders.php" style="display:inline-flex;align-items:center;padding:4px 10px;border-radius:4px;background:rgba(220,38,38,.08);border:1px solid rgba(220,38,38,.28);color:#dc2626;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.3px;text-transform:uppercase;text-decoration:none;"><?= $stats['pending_tenders'] ?> pending tender<?= $stats['pending_tenders'] !== 1 ? 's' : '' ?></a>
          <?php endif; ?>
          <?php if ($stats['pending_verify'] > 0): ?>
          <a href="<?= APP_URL ?>/admin/users.php?filter=pending" style="display:inline-flex;align-items:center;padding:4px 10px;border-radius:4px;background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.28);color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.3px;text-transform:uppercase;text-decoration:none;"><?= $stats['pending_verify'] ?> verification<?= $stats['pending_verify'] !== 1 ? 's' : '' ?></a>
          <?php endif; ?>
          <?php if ($stats['pending_upgrades'] > 0): ?>
          <a href="<?= APP_URL ?>/admin/upgrade_requests.php" style="display:inline-flex;align-items:center;padding:4px 10px;border-radius:4px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.28);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.3px;text-transform:uppercase;text-decoration:none;"><?= $stats['pending_upgrades'] ?> upgrade request<?= $stats['pending_upgrades'] !== 1 ? 's' : '' ?></a>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>


      <!-- ── Financial Overview Section ───────────────────── -->
      <section class="dash-section">
        <div class="dash-section-head">
          <div class="dash-section-head-left">
            <span class="dash-section-icon" style="background:rgba(16,185,129,0.12);color:#059669;"><i data-lucide="indian-rupee" style="width:15px;height:15px;"></i></span>
            <div>
              <h2 class="section-title">Financial &amp; Users</h2>
              <p class="section-sub">Revenue, collection and platform community</p>
            </div>
          </div>
        </div>
      <div class="kpi-grid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--sp-4);">

        <a href="<?= APP_URL ?>/admin/commissions.php" class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Revenue Collected</span>
            <div class="stat-icon" style="background:rgba(16,185,129,.12);color:#059669;">
              <i data-lucide="indian-rupee" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:1.5rem;">&#8377;<?= number_format($stats['revenue']) ?></div>
          <div class="stat-change positive">Commission collected</div>
        </a>

        <a href="<?= APP_URL ?>/admin/commissions.php?filter=pending" class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Pending Collection</span>
            <div class="stat-icon" style="background:var(--warn-pale);color:#c0654a;">
              <i data-lucide="clock" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="font-size:1.5rem;">&#8377;<?= number_format($stats['pending_revenue']) ?></div>
          <div class="stat-change neutral">Awaiting payment</div>
        </a>

        <a href="<?= APP_URL ?>/admin/users.php" class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Total Users</span>
            <div class="stat-icon" style="background:var(--accent-pale);color:var(--accent);">
              <i data-lucide="users" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value"><?= $stats['total_users'] ?></div>
          <div class="stat-change neutral"><?= $stats['total_clients'] ?> clients · <?= $stats['total_agencies'] ?> agencies</div>
        </a>

        <div class="stat-card reveal" style="cursor:default;">
          <div class="stat-header">
            <span class="stat-label">Bids Accepted</span>
            <div class="stat-icon" style="background:rgba(44,106,84,.12);color:#2c6a54;">
              <i data-lucide="handshake" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value"><?= $stats['total_deals'] ?></div>
          <div class="stat-change <?= $stats['total_deals'] > 0 ? 'positive' : 'neutral' ?>">team handles offline after acceptance</div>
        </div>

      </div>
      </section><!-- /financial -->

      <!-- ── Platform Activity Section ────────────────────── -->
      <section class="dash-section">
        <div class="dash-section-head">
          <div class="dash-section-head-left">
            <span class="dash-section-icon" style="background:rgba(46,117,182,0.1);color:var(--secondary);"><i data-lucide="radio-tower" style="width:15px;height:15px;"></i></span>
            <div>
              <h2 class="section-title">Platform Activity</h2>
              <p class="section-sub">Live tenders, approvals and upgrade requests</p>
            </div>
          </div>
        </div>
      <div class="kpi-grid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--sp-4);">

        <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Live Tenders</span>
            <div class="stat-icon" style="background:rgba(16,185,129,.12);color:#059669;">
              <i data-lucide="radio" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value"><?= $stats['active_tenders'] ?></div>
          <div class="stat-change neutral">Currently active</div>
        </a>

        <a href="<?= APP_URL ?>/admin/approve_tenders.php?filter=pending" class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Pending Tenders</span>
            <div class="stat-icon" style="background:var(--err-pale);color:var(--err);">
              <i data-lucide="file-clock" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="color:<?= $stats['pending_tenders'] > 0 ? 'var(--err)' : 'inherit' ?>;"><?= $stats['pending_tenders'] ?></div>
          <div class="stat-change <?= $stats['pending_tenders'] > 0 ? 'negative' : 'positive' ?>">
            <?= $stats['pending_tenders'] > 0 ? 'Need approval' : 'All clear' ?>
          </div>
        </a>

        <a href="<?= APP_URL ?>/admin/users.php?filter=pending" class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Pending Verifications</span>
            <div class="stat-icon" style="background:var(--err-pale);color:var(--err);">
              <i data-lucide="user-check" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value" style="color:<?= $stats['pending_verify'] > 0 ? 'var(--err)' : 'inherit' ?>;"><?= $stats['pending_verify'] ?></div>
          <div class="stat-change <?= $stats['pending_verify'] > 0 ? 'negative' : 'positive' ?>">
            <?= $stats['pending_verify'] > 0 ? 'Users waiting' : 'All verified' ?>
          </div>
        </a>

        <a href="<?= APP_URL ?>/admin/upgrade_requests.php" class="stat-card reveal">
          <div class="stat-header">
            <span class="stat-label">Upgrade Requests</span>
            <div class="stat-icon" style="background:rgba(192,101,74,.12);color:var(--accent);">
              <i data-lucide="star" style="width:18px;height:18px;"></i>
            </div>
          </div>
          <div class="stat-value"><?= $stats['pending_upgrades'] ?></div>
          <div class="stat-change neutral">Premium requests</div>
        </a>

      </div>
      </section><!-- /platform-activity -->

      <!-- ── Broadcast Section ────────────────────────────── -->
      <section class="dash-section">
        <div class="dash-section-head">
          <div class="dash-section-head-left">
            <span class="dash-section-icon" style="background:rgba(147,51,234,0.12);color:#7c3aed;"><i data-lucide="megaphone" style="width:15px;height:15px;"></i></span>
            <div>
              <h2 class="section-title">Broadcast</h2>
              <p class="section-sub">Post or manage platform-wide announcements</p>
            </div>
          </div>
        </div>
      <a href="<?= APP_URL ?>/admin/manage_status.php" class="stat-card reveal">
        <div class="stat-header">
          <span class="stat-label">Status Updates</span>
          <div class="stat-icon" style="background:rgba(147,51,234,.12);color:#7c3aed;">
            <i data-lucide="megaphone" style="width:18px;height:18px;"></i>
          </div>
        </div>
        <div class="stat-value" style="color:#7c3aed;">Manage</div>
        <div class="stat-change neutral">Post announcements</div>
      </a>
      </section><!-- /broadcast -->

      <!-- ── Moderation Queue Section ─────────────────────── -->
      <section class="dash-section">
        <div class="dash-section-head">
          <div class="dash-section-head-left">
            <span class="dash-section-icon" style="background:rgba(220,38,38,0.08);color:var(--err);"><i data-lucide="clipboard-check" style="width:15px;height:15px;"></i></span>
            <div>
              <h2 class="section-title">Moderation Queue</h2>
              <p class="section-sub">Items waiting on your approval</p>
            </div>
          </div>
        </div>
      <div class="two-col" style="display:grid;grid-template-columns:1fr 1fr;gap:var(--sp-6);align-items:start;">

        <!-- Pending Tenders -->
        <div class="mod-panel">
          <div class="mod-panel-hd mod-hd-emerald">
            <div class="mod-panel-hd-left">
              <span class="mod-panel-hd-icon">
                <i data-lucide="file-check-2" style="width:16px;height:16px;color:#FAF9F5;"></i>
              </span>
              <span class="mod-panel-hd-title">Pending Tenders</span>
              <?php if ($stats['pending_tenders'] > 0): ?>
              <span class="mod-panel-count"><?= $stats['pending_tenders'] ?></span>
              <?php endif; ?>
            </div>
            <a href="<?= APP_URL ?>/admin/approve_tenders.php" class="mod-panel-viewall">
              View All&nbsp;<i data-lucide="arrow-right" style="width:11px;height:11px;"></i>
            </a>
          </div>

          <?php if (empty($pendingTenders)): ?>
          <div class="mod-panel-body">
            <div class="empty-state" style="padding:20px 0;">
              <div class="empty-icon"><i data-lucide="check-circle-2" style="width:28px;height:28px;color:#059669;"></i></div>
              <div class="empty-title">All clear</div>
              <div class="empty-desc">No pending tender approvals.</div>
            </div>
          </div>
          <?php else: ?>
          <div class="mod-panel-body">
            <?php foreach ($pendingTenders as $t): ?>
            <div class="mod-card"
                 onclick="if(!event.target.closest('a,button'))window.location='<?= APP_URL ?>/admin/approve_tenders.php?highlight=<?= $t['id'] ?>'">
              <div class="mod-card-text">
                <div class="mod-card-title">
                  <span class="mod-card-title-text"><?= e($t['title']) ?></span>
                  <?php if ($t['is_high_ticket']): ?>
                  <span class="mod-pill mod-pill-ht">HT</span>
                  <?php endif; ?>
                </div>
                <div class="mod-card-meta">
                  <span class="mod-card-meta-item">
                    <i data-lucide="building-2" style="width:10px;height:10px;flex-shrink:0;"></i>
                    <?= e($t['company_name']) ?>
                  </span>
                  <span class="mod-meta-dot">●</span>
                  <span class="mod-card-meta-item">
                    <i data-lucide="map-pin" style="width:10px;height:10px;flex-shrink:0;"></i>
                    <?= e($t['city']) ?>
                  </span>
                  <span class="mod-meta-dot">●</span>
                  <span class="mod-card-amt"><?= formatBudgetRange($t['value_min'], $t['value_max']) ?></span>
                </div>
              </div>
              <a href="<?= APP_URL ?>/admin/approve_tenders.php?highlight=<?= $t['id'] ?>" class="mod-btn-review">Review</a>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

        <!-- Pending Verifications -->
        <div class="mod-panel">
          <div class="mod-panel-hd mod-hd-coral">
            <div class="mod-panel-hd-left">
              <span class="mod-panel-hd-icon">
                <i data-lucide="user-check" style="width:16px;height:16px;color:#FAF9F5;"></i>
              </span>
              <span class="mod-panel-hd-title">Pending Verifications</span>
              <?php if ($stats['pending_verify'] > 0): ?>
              <span class="mod-panel-count"><?= $stats['pending_verify'] ?></span>
              <?php endif; ?>
            </div>
            <a href="<?= APP_URL ?>/admin/users.php?filter=pending" class="mod-panel-viewall">
              View All&nbsp;<i data-lucide="arrow-right" style="width:11px;height:11px;"></i>
            </a>
          </div>

          <?php if (empty($pendingUsers)): ?>
          <div class="mod-panel-body">
            <div class="empty-state" style="padding:20px 0;">
              <div class="empty-icon"><i data-lucide="check-circle-2" style="width:28px;height:28px;color:#059669;"></i></div>
              <div class="empty-title">All clear</div>
              <div class="empty-desc">No pending user verifications.</div>
            </div>
          </div>
          <?php else: ?>
          <div class="mod-panel-body">
            <?php foreach ($pendingUsers as $u): ?>
            <div class="mod-card mod-card-coral"
                 onclick="if(!event.target.closest('a,button')&&confirm('Verify <?= e(addslashes($u['name'])) ?>?'))window.location='<?= APP_URL ?>/admin/users.php?action=verify&id=<?= $u['id'] ?>'">
              <div class="mod-card-inner">
                <div class="mod-avatar <?= $u['role'] === 'client' ? 'mod-avatar-client' : '' ?>">
                  <?= strtoupper(substr($u['name'], 0, 1)) ?>
                </div>
                <div class="mod-card-text">
                  <div class="mod-card-title">
                    <span class="mod-card-title-text"><?= e($u['name']) ?></span>
                    <span class="mod-pill <?= $u['role'] === 'client' ? 'mod-pill-client' : 'mod-pill-agency' ?>"><?= ucfirst($u['role']) ?></span>
                  </div>
                  <div class="mod-card-meta">
                    <?php if ($u['company']): ?>
                    <span class="mod-card-meta-item">
                      <i data-lucide="building-2" style="width:10px;height:10px;flex-shrink:0;"></i>
                      <?= e($u['company']) ?>
                    </span>
                    <span class="mod-meta-dot">●</span>
                    <?php endif; ?>
                    <span class="mod-card-meta-item" style="max-width:175px;overflow:hidden;text-overflow:ellipsis;">
                      <i data-lucide="mail" style="width:10px;height:10px;flex-shrink:0;"></i>
                      <?= e($u['email']) ?>
                    </span>
                  </div>
                </div>
              </div>
              <a href="<?= APP_URL ?>/admin/users.php?action=verify&id=<?= $u['id'] ?>"
                 class="mod-btn-verify"
                 onclick="return confirm('Verify <?= e(addslashes($u['name'])) ?>?')">Verify</a>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

      </div>
      </section><!-- /moderation -->

      <!-- Recent Deals section removed — bid acceptance is now the final on-platform step.
           After acceptance, GooseDock team handles introduction & payment offline. -->


    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>

