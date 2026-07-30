<?php
/**
 * GooseDock — Notifications Page
 */
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
requireRole('client,agency');
require_once __DIR__ . '/config/notif_count.php';

$db      = getDB();
$uid     = currentUserId();
$role    = currentRole();
$isPrem  = isPremium();

// Mark all system notifications as read on visit
$db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")
   ->execute([$uid]);
$notifCount = 0;

// Load all system notifications newest first
$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
$stmt->execute([$uid]);
$notifs = $stmt->fetchAll();

/* ── Admin notifications (clients and agencies) ─────────────── */
$adminNotifs = [];
$typeFilterAdn = trim((string)($_GET['adn_type'] ?? ''));
if (in_array($role, ['client', 'agency'])) {
    try {
        $andType = '';
        $adnParams = [$uid];
        if ($typeFilterAdn && in_array($typeFilterAdn, ['success','information','normal','warning','alert'])) {
            $andType = " AND n.msg_type = ?";
            $adnParams[] = $typeFilterAdn;
        }
        $stmtAdn = $db->prepare(
            "SELECT n.id, n.title, n.message, n.msg_type, n.is_pinned, n.created_at,
                    r.is_read, r.is_dismissed
             FROM admin_notifications n
             JOIN admin_notification_recipients r ON r.notification_id = n.id
             WHERE r.client_id = ? AND r.is_dismissed = 0
               AND n.status = 'sent'
               AND (n.scheduled_at IS NULL OR n.scheduled_at <= NOW())
             $andType
             ORDER BY r.is_read ASC,
               CASE n.msg_type WHEN 'alert' THEN 1 WHEN 'warning' THEN 2 WHEN 'success' THEN 3 WHEN 'information' THEN 4 ELSE 5 END,
               n.created_at DESC
             LIMIT 50"
        );
        $stmtAdn->execute($adnParams);
        $adminNotifs = $stmtAdn->fetchAll(PDO::FETCH_ASSOC);

        // Mark all as read now that the client is viewing them
        $db->prepare(
            "UPDATE admin_notification_recipients r
             JOIN admin_notifications n ON n.id = r.notification_id
             SET r.is_read = 1, r.read_at = COALESCE(r.read_at, NOW())
             WHERE r.client_id = ? AND r.is_read = 0
               AND n.status = 'sent'"
        )->execute([$uid]);
    } catch (\Exception $e) { /* table may not exist yet */ }
}

/* ── Type → lucide icon + colour ────────────────────────────── */
$typeMap = [
    'tender_approved'   => ['icon' => 'check-circle-2', 'colour' => 'ok',      'label' => 'Tender Approved'],
    'bid_received'      => ['icon' => 'inbox',           'colour' => 'accent',  'label' => 'Bid Received'],
    'bid_accepted'      => ['icon' => 'handshake',       'colour' => 'ok',      'label' => 'Bid Accepted'],
    'deal_approved'     => ['icon' => 'badge-check',     'colour' => 'ok',      'label' => 'Deal Approved'],
    'payment_due'       => ['icon' => 'indian-rupee',    'colour' => 'warn',    'label' => 'Payment Due'],
    'other_party_paid'  => ['icon' => 'hourglass',       'colour' => 'accent',  'label' => 'Other Party Paid'],
    'identity_revealed' => ['icon' => 'eye',             'colour' => 'purple',  'label' => 'Identity Revealed'],
    'account_verified'  => ['icon' => 'shield-check',   'colour' => 'ok',      'label' => 'Account Verified'],
    'premium_upgraded'  => ['icon' => 'star',            'colour' => 'warn',    'label' => 'Premium Upgraded'],
    'other'             => ['icon' => 'bell',            'colour' => 'accent',  'label' => 'Notification'],
];

/* colour → CSS variables */
$colMap = [
    'ok'     => ['bg' => 'rgba(16,185,129,0.1)',  'color' => '#10B981'],
    'accent' => ['bg' => 'rgba(44,106,84,0.1)',    'color' => '#2c6a54'],
    'warn'   => ['bg' => 'rgba(245,158,11,0.1)',  'color' => '#F59E0B'],
    'err'    => ['bg' => 'rgba(239,68,68,0.1)',   'color' => '#EF4444'],
    'purple' => ['bg' => 'rgba(192,101,74,0.1)',  'color' => '#c0654a'],
];

function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return 'Just now';
    if ($diff < 3600)   return floor($diff / 60) . 'm ago';
    if ($diff < 86400)  return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('d M Y', strtotime($datetime));
}

function dateLabel(string $datetime): string {
    $d = strtotime($datetime);
    if ($d >= strtotime('today'))     return 'Today';
    if ($d >= strtotime('yesterday')) return 'Yesterday';
    if ($d >= strtotime('-7 days'))   return 'This Week';
    return date('F Y', $d);
}

// Group notifications by date
$groups = [];
foreach ($notifs as $n) {
    $groups[dateLabel($n['created_at'])][] = $n;
}

$activeNav = 'notifications';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Notifications — GooseDock</title>
  <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    /* ── Notification list — editorial ── */
    .notif-group { margin-bottom: 22px; }
    .notif-date-label {
      display: flex; align-items: center; gap: 10px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size: .6rem; font-weight: 800;
      color: #c0654a; text-transform: uppercase; letter-spacing: 1.6px;
      margin-bottom: 10px;
      position:relative;
    }
    .notif-date-label::before {
      content:''; width:6px; height:6px; background:#c0654a;
      box-shadow:0 0 6px rgba(192,101,74,.4);
    }
    .notif-date-label::after {
      content: ''; flex: 1; height: 1px;
      background: linear-gradient(90deg,rgba(192,101,74,.3),transparent);
    }
    .notif-list { display: flex; flex-direction: column; gap: 8px; }
    .notif-item {
      position:relative;
      background:linear-gradient(180deg,#fffbf2 0%,#fff 100%);
      border:1px solid rgba(26,20,20,.1);
      border-left:3px solid #c0654a;
      border-radius: 0;
      padding: 13px 16px;
      display: flex; align-items: flex-start; gap: 14px;
      transition: all .28s cubic-bezier(.4,0,.2,1);
      box-shadow:0 4px 12px rgba(44,106,84,.06),0 1px 3px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.7);
      overflow:hidden;
      text-decoration: none;
      color: inherit;
    }
    a.notif-item.clickable { cursor: pointer; }
    a.notif-item:hover {
      text-decoration: none; color: inherit;
    }
    /* Unread state — subtle coral wash */
    .notif-item.unread {
      background:linear-gradient(180deg,rgba(192,101,74,.06) 0%,#fff 100%);
      border-left-width: 4px;
    }
    .notif-item::before {
      content:''; position:absolute; inset:0;
      background:transparent;
      pointer-events:none;
    }
    .notif-item > * { position:relative; z-index:1; }
    .notif-item:hover, .notif-item.clickable:hover {
      box-shadow:0 12px 24px rgba(44,106,84,.14),0 3px 8px rgba(0,0,0,.08);
      border-left-color:#2c6a54;
      transform: translateX(3px);
    }
    .notif-item:active { transform: translateX(2px) scale(.998); }
    /* Right arrow indicator on clickable */
    .notif-arrow {
      flex-shrink: 0;
      width: 28px; height: 28px;
      display: flex; align-items: center; justify-content: center;
      color: rgba(44,106,84,.45);
      transition: transform .25s, color .25s;
      align-self: center;
    }
    .notif-item:hover .notif-arrow { color: #2c6a54; transform: translateX(3px); }
    /* Unread dot */
    .notif-dot {
      width: 8px; height: 8px; border-radius: 50%;
      background: #c0654a;
      box-shadow: 0 0 0 3px rgba(192,101,74,.18);
      flex-shrink: 0;
    }
    .notif-ico {
      width: 40px; height: 40px; border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0;
      background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%) !important;
      color:#fffbf2 !important;
      border:1px solid rgba(44,106,84,.4);
      box-shadow:0 10px 22px rgba(44,106,84,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.45),inset 0 -3px 5px rgba(44,106,84,.35),inset 2px 2px 4px rgba(255,255,255,.25);
      transform:perspective(260px) rotateX(10deg) rotateY(-10deg);
      transition:transform .35s cubic-bezier(.4,0,.2,1);
      position:relative;
    }
    .notif-ico::before {
      content:''; position:absolute; top:3px; left:6px;
      width:12px; height:8px; border-radius:50%;
      background:radial-gradient(ellipse,rgba(255,255,255,.5),rgba(255,255,255,0) 70%);
    }
    .notif-ico i { color:#fffbf2 !important; filter:drop-shadow(0 2px 3px rgba(0,0,0,.25)); position:relative; z-index:1; }
    .notif-item:hover .notif-ico { transform:perspective(260px) rotateX(0) rotateY(0) scale(1.06); }
    .notif-body { flex: 1; min-width: 0; }
    .notif-msg {
      font-family:'Inter',sans-serif;
      font-size: 13.5px; color:#1a1414; line-height: 1.55;
      margin-bottom: 7px; font-weight:500;
    }
    .notif-msg strong { color:#2c6a54; font-weight:800; }
    .notif-meta { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
    .notif-pill {
      display: inline-flex; align-items: center; gap: 4px;
      padding: 3px 9px; border-radius: 0;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size: .56rem; font-weight: 800; text-transform: uppercase;
      letter-spacing: 1.2px;
      background: rgba(192,101,74,.1); color: #c0654a;
      border: 1px solid rgba(192,101,74,.3);
      box-shadow:inset 0 1px 0 rgba(255,255,255,.5);
    }
    .notif-time {
      font-family:'Inter',sans-serif;
      font-size: .68rem; color:#6b6b6b; font-weight:600;
      font-style:italic;
    }
    .notif-link {
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size: .62rem; font-weight: 800; color:#2c6a54;
      letter-spacing:1px; text-transform:uppercase;
      display: inline-flex; align-items: center; gap: 4px;
      transition: all .2s;
      padding:3px 8px;
      border:1px solid rgba(44,106,84,.3);
      text-decoration:none;
    }
    .notif-link:hover { color:#fffbf2; background:#2c6a54; border-color:#2c6a54; }
  </style>
</head>
<body class="has-vendor-rail">
<div class="app-shell">

  <!-- Sidebar (role-based) -->
  <?php if ($role === 'client'): ?>
    <?php require_once __DIR__ . '/client/includes/sidebar.php'; ?>
  <?php else: ?>
    <?php require_once __DIR__ . '/agency/includes/sidebar.php'; ?>
  <?php endif; ?>

  <!-- Main -->
  <div class="main-content">

    <!-- Topbar -->
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Activity Feed</div>
          <h1 class="gd-topbar-title">Notifications <span class="gd-topbar-accent">/</span> <em><?= empty($notifs) ? 'nothing yet' : count($notifs) . ' update' . (count($notifs) !== 1 ? 's' : '') ?></em></h1>
        </div>
      </div>
    </header>

    <!-- Content -->
    <div class="page-content">
      <?php include __DIR__ . '/includes/upgrade-ticker.php'; ?>

      <?php if ($role === 'client' && !empty($adminNotifs)): ?>
      <!-- ── Admin Messages ──────────────────────────────────────── -->
      <style>
      .adn-section-hdr { display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap; }
      .adn-section-title { font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:900;letter-spacing:1.2px;text-transform:uppercase;color:rgba(26,20,20,.55);display:flex;align-items:center;gap:8px; }
      .adn-section-title::before { content:'';width:8px;height:8px;background:#c0654a;box-shadow:0 0 6px rgba(192,101,74,.5);flex-shrink:0; }
      .adn-filter-tabs { display:flex;gap:4px;flex-wrap:wrap; }
      .adn-tab { display:inline-flex;align-items:center;gap:5px;padding:5px 12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;border-radius:4px;text-decoration:none;transition:all .14s; }
      .adn-tab.all   { background:rgba(26,20,20,.06);color:rgba(26,20,20,.55);border:1px solid rgba(26,20,20,.1); }
      .adn-tab.all.active { background:#1a1414;color:#FAF9F5;border-color:#1a1414; }
      .adn-tab.normal  { background:rgba(44,106,84,.08);color:#2c6a54;border:1px solid rgba(44,106,84,.2); }
      .adn-tab.normal.active  { background:#2c6a54;color:#fff;border-color:#2c6a54; }
      .adn-tab.warning { background:rgba(217,119,6,.08);color:#D97706;border:1px solid rgba(217,119,6,.2); }
      .adn-tab.warning.active { background:#D97706;color:#fff;border-color:#D97706; }
      .adn-tab.alert   { background:rgba(220,38,38,.08);color:#DC2626;border:1px solid rgba(220,38,38,.2); }
      .adn-tab.alert.active   { background:#DC2626;color:#fff;border-color:#DC2626; }
      .adn-tab i { width:11px;height:11px; }

      .adn-item { display:flex;align-items:flex-start;gap:14px;padding:14px 16px;background:#fff;border:1px solid rgba(0,0,0,.08);border-left:4px solid #ccc;margin-bottom:8px;transition:box-shadow .2s,transform .2s;position:relative;overflow:hidden; }
      .adn-item:hover { box-shadow:0 8px 24px rgba(0,0,0,.1);transform:translateX(2px); }
      .adn-item.type-success     { border-left-color:#10B981; }
      .adn-item.type-information { border-left-color:#3B82F6; }
      .adn-item.type-normal      { border-left-color:#3B82F6; }
      .adn-item.type-warning     { border-left-color:#D97706; }
      .adn-item.type-alert       { border-left-color:#DC2626; }
      .adn-item.unread { background:linear-gradient(135deg,#FAFDF9,#fff); }

      .adn-icon { width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0; }
      .adn-icon-success     { background:rgba(16,185,129,.12);color:#10B981; }
      .adn-icon-information { background:rgba(59,130,246,.12); color:#3B82F6; }
      .adn-icon-normal      { background:rgba(59,130,246,.12); color:#3B82F6; }
      .adn-icon-warning     { background:rgba(217,119,6,.12);  color:#D97706; }
      .adn-icon-alert       { background:rgba(220,38,38,.12);  color:#DC2626; }
      .adn-icon i { width:17px;height:17px; }

      .adn-body { flex:1;min-width:0; }
      .adn-title { font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:800;color:#1a1414;margin:0 0 5px; }
      .adn-msg { font-family:'Inter',sans-serif;font-size:.84rem;line-height:1.65;color:rgba(26,20,20,.72);margin:0 0 10px;white-space:pre-wrap;word-break:break-word; }
      .adn-meta { display:flex;align-items:center;flex-wrap:wrap;gap:10px; }
      .adn-badge { display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase; }
      .adn-badge-success     { background:rgba(16,185,129,.1); color:#10B981; border:1px solid rgba(16,185,129,.28); }
      .adn-badge-information { background:rgba(59,130,246,.1); color:#3B82F6; border:1px solid rgba(59,130,246,.28); }
      .adn-badge-normal      { background:rgba(59,130,246,.1); color:#3B82F6; border:1px solid rgba(59,130,246,.28); }
      .adn-badge-warning     { background:rgba(217,119,6,.1);  color:#D97706; border:1px solid rgba(217,119,6,.28);  }
      .adn-badge-alert       { background:rgba(220,38,38,.1);  color:#DC2626; border:1px solid rgba(220,38,38,.28);  }
      .adn-badge i { width:10px;height:10px; }
      .adn-time { font-family:'Inter',sans-serif;font-size:.7rem;color:rgba(26,20,20,.4);font-style:italic; }
      .adn-pin { font-family:'Inter',sans-serif;font-size:.68rem;color:#c0654a;font-weight:600;display:flex;align-items:center;gap:4px; }
      .adn-pin i { width:11px;height:11px; }
      .adn-unread-dot { width:8px;height:8px;border-radius:50%;background:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.18);flex-shrink:0;margin-top:5px; }

      .adn-dismiss-btn { display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border:1px solid rgba(26,20,20,.12);background:transparent;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;color:rgba(26,20,20,.5);cursor:pointer;transition:all .14s;border-radius:4px; }
      .adn-dismiss-btn:hover { border-color:#dc2626;color:#dc2626;background:rgba(220,38,38,.05); }
      .adn-dismiss-btn i { width:11px;height:11px; }
      </style>

      <?php
      $adnCfg = [
        'success'     => ['icon'=>'check-circle-2', 'label'=>'Success',     'cls'=>'success'],
        'information' => ['icon'=>'info',            'label'=>'Information', 'cls'=>'information'],
        'normal'      => ['icon'=>'info',            'label'=>'Notice',      'cls'=>'information'],
        'warning'     => ['icon'=>'alert-triangle',  'label'=>'Warning',     'cls'=>'warning'],
        'alert'       => ['icon'=>'alert-circle',    'label'=>'Error',       'cls'=>'alert'],
      ];
      $adnUnread = count(array_filter($adminNotifs, fn($n) => !$n['is_read']));
      ?>
      <div style="margin-bottom:24px">
        <div class="adn-section-hdr">
          <div class="adn-section-title">
            Admin Messages
            <?php if ($adnUnread): ?>
              <span style="display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:18px;padding:0 6px;background:#c0654a;color:#fff;border-radius:3px;font-size:.6rem;font-weight:900"><?= $adnUnread ?></span>
            <?php endif; ?>
          </div>
          <div class="adn-filter-tabs">
            <?php $curTypeF = $typeFilterAdn; ?>
            <a href="?#admin"                      class="adn-tab all         <?= !$curTypeF               ? 'active' : '' ?>">All</a>
            <a href="?adn_type=success#admin"      class="adn-tab normal      <?= $curTypeF==='success'     ? 'active' : '' ?>" style="background:rgba(16,185,129,.08);color:#10B981;border-color:rgba(16,185,129,.2)"><i data-lucide="check-circle-2"></i> Success</a>
            <a href="?adn_type=information#admin"  class="adn-tab normal      <?= $curTypeF==='information' ? 'active' : '' ?>"><i data-lucide="info"></i> Information</a>
            <a href="?adn_type=warning#admin"      class="adn-tab warning     <?= $curTypeF==='warning'     ? 'active' : '' ?>"><i data-lucide="alert-triangle"></i> Warning</a>
            <a href="?adn_type=alert#admin"        class="adn-tab alert       <?= $curTypeF==='alert'       ? 'active' : '' ?>"><i data-lucide="alert-circle"></i> Error</a>
          </div>
        </div>

        <?php foreach ($adminNotifs as $an):
          $acfg = $adnCfg[$an['msg_type']] ?? $adnCfg['normal'];
          $isUnread = !$an['is_read'];
        ?>
        <div class="adn-item type-<?= $acfg['cls'] ?> <?= $isUnread ? 'unread' : '' ?>" id="adn-<?= (int)$an['id'] ?>">
          <?php if ($isUnread): ?><div class="adn-unread-dot"></div><?php endif; ?>
          <div class="adn-icon adn-icon-<?= $acfg['cls'] ?>">
            <i data-lucide="<?= $acfg['icon'] ?>"></i>
          </div>
          <div class="adn-body">
            <div class="adn-title"><?= e($an['title']) ?></div>
            <div class="adn-msg"><?= e($an['message']) ?></div>
            <div class="adn-meta">
              <span class="adn-badge adn-badge-<?= $acfg['cls'] ?>">
                <i data-lucide="<?= $acfg['icon'] ?>"></i>
                <?= $acfg['label'] ?>
              </span>
              <span class="adn-time">
                <i data-lucide="clock" style="width:11px;height:11px;display:inline;vertical-align:middle"></i>
                <?= timeAgo($an['created_at']) ?>
              </span>
              <?php if ($an['is_pinned']): ?>
                <span class="adn-pin"><i data-lucide="pin"></i> Pinned by admin</span>
              <?php endif; ?>
            </div>
          </div>
          <form method="POST" action="<?= APP_URL ?>/api/admin_notifications.php" style="flex-shrink:0">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="dismiss">
            <input type="hidden" name="notification_id" value="<?= (int)$an['id'] ?>">
            <button type="submit" class="adn-dismiss-btn" title="Dismiss this message">
              <i data-lucide="x"></i> Dismiss
            </button>
          </form>
        </div>
        <?php endforeach; ?>
      </div>
      <div style="height:1px;background:linear-gradient(90deg,rgba(192,101,74,.3),transparent);margin-bottom:24px"></div>
      <?php endif; ?>

      <?php if (empty($notifs)): ?>
        <!-- Empty state -->
        <div class="card" style="max-width:520px;margin:40px auto;text-align:center;padding:56px 40px;">
          <div style="width:60px;height:60px;border-radius:16px;background:var(--accent-pale);border:1px solid var(--accent-border);display:flex;align-items:center;justify-content:center;margin:0 auto 20px;color:var(--accent);">
            <i data-lucide="bell-off" style="width:24px;height:24px;"></i>
          </div>
          <h3 style="font-family:var(--font-heading);font-size:18px;font-weight:700;color:var(--ink);margin-bottom:10px;">No notifications yet</h3>
          <p style="font-size:14px;color:var(--ink-4);line-height:1.7;">Activity on your account — bid received, deal updates, admin approvals — will appear here.</p>
        </div>

      <?php else: ?>
        <?php foreach ($groups as $label => $items): ?>
          <div class="notif-group">
            <div class="notif-date-label">
              <i data-lucide="calendar" style="width:11px;height:11px;"></i>
              <?= $label ?>
            </div>
            <div class="notif-list">
              <?php foreach ($items as $n):
                $t   = $typeMap[$n['type']] ?? $typeMap['other'];
                $col = $colMap[$t['colour']] ?? $colMap['accent'];
                $isUnread = empty($n['is_read']);
                $hasLink  = !empty($n['link']);
                if ($hasLink) {
                    $linkPath = rtrim((string)(parse_url($n['link'], PHP_URL_PATH) ?? ''), '/');
                    $appPath  = rtrim((string)(parse_url(APP_URL,    PHP_URL_PATH) ?? ''), '/');
                    $homePaths = [$appPath, $appPath . '/index.php', $appPath . '/home.php', ''];
                    if (in_array($linkPath, $homePaths, true)) {
                        $hasLink = false;
                    }
                }
                $tag      = $hasLink ? 'a' : 'div';
                $hrefAttr = $hasLink ? 'href="' . e($n['link']) . '"' : '';
              ?>
              <<?= $tag ?> <?= $hrefAttr ?> class="notif-item <?= $isUnread ? 'unread' : '' ?> <?= $hasLink ? 'clickable' : '' ?>" data-notif-id="<?= (int)$n['id'] ?>">
                <div class="notif-ico" style="background:<?= $col['bg'] ?>;color:<?= $col['color'] ?>;">
                  <i data-lucide="<?= $t['icon'] ?>" style="width:18px;height:18px;"></i>
                </div>
                <div class="notif-body">
                  <div class="notif-msg"><?= preg_replace('#&lt;(/?(?:strong|b|em|i|u|br))\s*/?&gt;#i', '<$1>', e($n['message'])) ?></div>
                  <div class="notif-meta">
                    <span class="notif-pill" style="background:<?= $col['bg'] ?>;color:<?= $col['color'] ?>;border-color:<?= $col['color'] ?>33;">
                      <?= $t['label'] ?>
                    </span>
                    <span class="notif-time">
                      <i data-lucide="clock" style="width:11px;height:11px;display:inline;vertical-align:middle;"></i>
                      <?= timeAgo($n['created_at']) ?>
                    </span>
                    <?php if ($isUnread): ?>
                      <span class="notif-dot" title="Unread"></span>
                    <?php endif; ?>
                  </div>
                </div>
                <?php if ($hasLink): ?>
                  <span class="notif-arrow" aria-hidden="true">
                    <i data-lucide="chevron-right" style="width:18px;height:18px;"></i>
                  </span>
                <?php endif; ?>
              </<?= $tag ?>>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<script>
  if (typeof lucide !== 'undefined') lucide.createIcons();
  document.documentElement.classList.add('js-ready');

  /* ── AJAX dismiss for admin notification items ──────────── */
  document.querySelectorAll('.adn-dismiss-btn').forEach(function(btn) {
    var form = btn.closest('form');
    if (!form) return;
    form.addEventListener('submit', function(e) {
      e.preventDefault();
      btn.disabled = true;
      fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) })
        .then(function(r) { return r.json(); })
        .then(function(json) {
          if (json.ok) {
            var item = form.closest('.adn-item');
            if (item) {
              item.style.transition = 'opacity .25s, max-height .3s, margin .3s, padding .3s';
              item.style.overflow   = 'hidden';
              item.style.maxHeight  = item.offsetHeight + 'px';
              item.style.opacity    = '0';
              setTimeout(function() {
                item.style.maxHeight = '0';
                item.style.margin    = '0';
                item.style.padding   = '0';
              }, 30);
              setTimeout(function() { item.remove(); }, 340);
            }
          } else {
            btn.disabled = false;
          }
        })
        .catch(function() { form.submit(); });
    });
  });
</script>
<?php include __DIR__ . '/includes/vendor-rail.php'; ?>
</body>
</html>
