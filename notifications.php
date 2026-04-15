<?php
/**
 * GooseDock — Notifications Page
 * Lists all notifications for the current user and marks them as read.
 */
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
requireRole('client,agency');
require_once __DIR__ . '/config/notif_count.php';

$db   = getDB();
$uid  = currentUserId();
$role = currentRole();
$isPrem = isPremium();

// Mark all as read on visit
$db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")
   ->execute([$uid]);
$notifCount = 0;

// Load all notifications newest first
$notifs = $db->prepare(
    "SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100"
);
$notifs->execute([$uid]);
$notifs = $notifs->fetchAll();

$dashUrl     = $role === 'client' ? APP_URL . '/client/dashboard.php' : APP_URL . '/agency/dashboard.php';
$portalLabel = $role === 'client' ? 'Client Portal' : 'Agency Portal';

/* ── Type → icon / colour / label ───────────────────────────────────────── */
$typeMap = [
    'tender_approved'   => ['icon' => 'fa-circle-check',      'colour' => 'success', 'label' => 'Tender Approved'],
    'bid_received'      => ['icon' => 'fa-inbox',             'colour' => 'accent',  'label' => 'Bid Received'],
    'bid_accepted'      => ['icon' => 'fa-handshake',         'colour' => 'success', 'label' => 'Bid Accepted'],
    'deal_approved'     => ['icon' => 'fa-circle-check',      'colour' => 'success', 'label' => 'Deal Approved'],
    'payment_due'       => ['icon' => 'fa-indian-rupee-sign', 'colour' => 'gold',    'label' => 'Payment Due'],
    'other_party_paid'  => ['icon' => 'fa-hourglass-half',    'colour' => 'accent',  'label' => 'Other Party Paid'],
    'identity_revealed' => ['icon' => 'fa-eye',               'colour' => 'navy',    'label' => 'Identity Revealed'],
    'account_verified'  => ['icon' => 'fa-badge-check',       'colour' => 'success', 'label' => 'Account Verified'],
    'premium_upgraded'  => ['icon' => 'fa-crown',             'colour' => 'gold',    'label' => 'Premium Upgraded'],
    'other'             => ['icon' => 'fa-bell',              'colour' => 'accent',  'label' => 'Notification'],
];

function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return 'Just now';
    if ($diff < 3600)   return floor($diff / 60) . 'm ago';
    if ($diff < 86400)  return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('d M Y', strtotime($datetime));
}

// Group by date for section headers
function dateLabel(string $datetime): string {
    $d = strtotime($datetime);
    $today     = strtotime('today');
    $yesterday = strtotime('yesterday');
    if ($d >= $today)     return 'Today';
    if ($d >= $yesterday) return 'Yesterday';
    if ($d >= strtotime('-7 days')) return 'This Week';
    return date('F Y', $d);
}

$extraCss = <<<CSS
/* ── Notifications page ──────────────────────────────────────── */
.notif-group{margin-bottom:6px;}
.notif-date-label{font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:var(--muted);padding:16px 4px 8px;display:flex;align-items:center;gap:8px;}
.notif-date-label::after{content:'';flex:1;height:1px;background:var(--border);}

.notif-list{display:flex;flex-direction:column;gap:0;}
.notif-item{background:#fff;border:1.5px solid var(--border);border-bottom:none;padding:15px 18px;display:flex;align-items:flex-start;gap:14px;transition:background .15s;position:relative;}
.notif-item:first-child{border-radius:10px 10px 0 0;}
.notif-item:last-child{border-bottom:1.5px solid var(--border);border-radius:0 0 10px 10px;}
.notif-item:only-child{border-radius:10px;border-bottom:1.5px solid var(--border);}
.notif-item:hover{background:#f8fafd;}

.notif-icon{width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.88rem;flex-shrink:0;}
.ni-success{background:#d1fae5;color:var(--success);}
.ni-accent{background:#e8f0fb;color:var(--accent);}
.ni-gold{background:#fef3c7;color:#92400e;}
.ni-navy{background:var(--navy);color:#fff;}
.ni-danger{background:#fee2e2;color:var(--danger);}

.notif-body{flex:1;min-width:0;}
.notif-msg{font-size:.88rem;color:var(--text);line-height:1.5;}
.notif-meta{display:flex;align-items:center;flex-wrap:wrap;gap:6px 10px;margin-top:5px;}
.notif-type-pill{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.4px;background:var(--light-bg);color:var(--muted);}
.notif-time{font-size:.75rem;color:var(--muted);}
.notif-link{font-size:.78rem;font-weight:600;color:var(--accent);display:inline-flex;align-items:center;gap:4px;}
.notif-link:hover{color:var(--gold);}

.empty-state{background:#fff;border:1.5px solid var(--border);border-radius:10px;padding:64px 24px;text-align:center;color:var(--muted);}
.empty-icon{font-size:2.8rem;color:var(--border);margin-bottom:14px;}
.empty-state h3{font-size:1.05rem;color:var(--navy);margin-bottom:6px;}
CSS;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifications — GooseDock</title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
      integrity="sha512-Avb2QiuDEEvB4bZJYdft2mNjVShBftLdPG8FJ0V7irTLQ8Uo0qcPxh4Plh7eqjn2nqE5H6SKx5G5G6G5G6G5A=="
      crossorigin="anonymous" referrerpolicy="no-referrer">
<style><?= $extraCss ?></style>
</head>
<body>
<div class="dash-layout">

  <!-- ── Sidebar ────────────────────────────────────────────────────────── -->
  <aside class="dash-sidebar">
    <div class="sidebar-brand">
      <span class="sb-logo"><i class="fa-solid fa-shield-halved"></i></span>
      <div>
        <div class="sb-name">GooseDock</div>
        <div class="sb-role"><?= $portalLabel ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="sidebar-section">Menu</div>
      <a href="<?= $dashUrl ?>" class="sidebar-link">
        <i class="fa-solid fa-gauge-high"></i> Dashboard
      </a>
      <?php if ($role === 'client'): ?>
        <a href="<?= APP_URL ?>/client/post_tender.php" class="sidebar-link">
          <i class="fa-solid fa-plus"></i> Post a Tender
        </a>
        <a href="<?= APP_URL ?>/client/my_tenders.php" class="sidebar-link">
          <i class="fa-solid fa-folder-open"></i> My Tenders
        </a>
      <?php else: ?>
        <a href="<?= APP_URL ?>/agency/browse_tenders.php" class="sidebar-link">
          <i class="fa-solid fa-magnifying-glass"></i> Browse Tenders
        </a>
        <a href="<?= APP_URL ?>/agency/my_bids.php" class="sidebar-link">
          <i class="fa-solid fa-file-invoice"></i> My Bids
        </a>
      <?php endif; ?>

      <div class="sidebar-section">Account</div>
      <a href="<?= APP_URL ?>/notifications.php" class="sidebar-link active">
        <i class="fa-solid fa-bell"></i> Notifications
      </a>
      <a href="<?= APP_URL ?>/upgrade.php" class="sidebar-link <?= $isPrem ? '' : 'link-pro' ?>">
        <i class="fa-solid fa-crown"></i>
        <?= $isPrem ? 'Premium Active' : 'Upgrade to Premium' ?>
      </a>
    </nav>

    <div class="sidebar-foot">
      <form method="POST" action="<?= APP_URL ?>/api/auth.php">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="sidebar-logout">
          <i class="fa-solid fa-right-from-bracket"></i> Logout
        </button>
      </form>
    </div>
  </aside>

  <!-- ── Main ───────────────────────────────────────────────────────────── -->
  <div class="dash-main">
    <div class="dash-topbar">
      <div>
        <h1 class="topbar-title">Notifications</h1>
        <p class="topbar-sub">
          <?php if (empty($notifs)): ?>
            Nothing yet
          <?php else: ?>
            <?= count($notifs) ?> notification<?= count($notifs) !== 1 ? 's' : '' ?> &mdash; all marked as read
          <?php endif; ?>
        </p>
      </div>
    </div>

    <div class="dash-content">

      <?php if (empty($notifs)): ?>
        <div class="empty-state">
          <div class="empty-icon"><i class="fa-solid fa-bell-slash"></i></div>
          <h3>No notifications yet</h3>
          <p>Activity on your account — bid received, deal updates, admin approvals — will appear here.</p>
        </div>

      <?php else: ?>
        <?php
        $currentLabel = null;
        $groups = [];
        foreach ($notifs as $n) {
            $label = dateLabel($n['created_at']);
            $groups[$label][] = $n;
        }
        ?>

        <?php foreach ($groups as $label => $items): ?>
          <div class="notif-group">
            <div class="notif-date-label">
              <i class="fa-solid fa-calendar-days" style="font-size:.7rem;"></i>
              <?= $label ?>
            </div>
            <div class="notif-list">
              <?php foreach ($items as $n):
                $t = $typeMap[$n['type']] ?? $typeMap['other'];
              ?>
                <div class="notif-item">
                  <div class="notif-icon ni-<?= $t['colour'] ?>">
                    <i class="fa-solid <?= $t['icon'] ?>"></i>
                  </div>
                  <div class="notif-body">
                    <div class="notif-msg"><?= e($n['message']) ?></div>
                    <div class="notif-meta">
                      <span class="notif-type-pill">
                        <i class="fa-solid <?= $t['icon'] ?>" style="font-size:.6rem;"></i>
                        <?= $t['label'] ?>
                      </span>
                      <span class="notif-time">
                        <i class="fa-regular fa-clock" style="font-size:.7rem;"></i>
                        <?= timeAgo($n['created_at']) ?>
                      </span>
                      <?php if (!empty($n['link'])): ?>
                        <a href="<?= e($n['link']) ?>" class="notif-link">
                          View <i class="fa-solid fa-arrow-right" style="font-size:.7rem;"></i>
                        </a>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>

      <?php endif; ?>

    </div><!-- /dash-content -->
  </div><!-- /dash-main -->
</div><!-- /dash-layout -->
</body>
</html>
