<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/public_ids.php';
requireRole('admin,manager');

$db = getDB();
ensurePremiumDateColumns();

/* ── Lazy-expire subscriptions whose end date has passed ── */
$db->exec(
    "UPDATE users SET plan_type='normal'
     WHERE role='agency' AND plan_type='premium'
       AND premium_end_date IS NOT NULL AND premium_end_date < NOW()"
);

/* ── Action handlers ───────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['user_id'] ?? 0);
    if ($id > 0) {
        if ($action === 'verify') {
            $db->prepare("UPDATE users SET verified = 1 WHERE id = ? AND role='agency'")->execute([$id]);
            setFlash('success', 'Agency verified.');
        } elseif ($action === 'unverify') {
            $db->prepare("UPDATE users SET verified = 0 WHERE id = ? AND role='agency'")->execute([$id]);
            setFlash('success', 'Agency verification revoked.');
        } elseif ($action === 'upgrade') {
            $duration = trim((string)($_POST['duration'] ?? 'annual'));
            $interval = $duration === 'monthly' ? '+1 month' : '+1 year';
            $endDate  = (new DateTime())->modify($interval)->format('Y-m-d H:i:s');
            $db->prepare(
                "UPDATE users SET plan_type='premium', premium_start_date=NOW(), premium_end_date=?
                 WHERE id=? AND role='agency'"
            )->execute([$endDate, $id]);
            setFlash('success', 'Agency upgraded to Premium (' . ($duration === 'monthly' ? '1 Month' : '1 Year') . ', expires ' . date('d M Y', strtotime($endDate)) . ').');
        } elseif ($action === 'downgrade') {
            $db->prepare(
                "UPDATE users SET plan_type='normal', premium_start_date=NULL, premium_end_date=NULL
                 WHERE id=? AND role='agency'"
            )->execute([$id]);
            setFlash('success', 'Agency downgraded to Free.');
        } elseif ($action === 'suspend') {
            $db->prepare("UPDATE users SET status = 'suspended' WHERE id = ? AND role='agency'")->execute([$id]);
            setFlash('success', 'Agency suspended.');
        } elseif ($action === 'activate') {
            $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role='agency'")->execute([$id]);
            setFlash('success', 'Agency reactivated.');
        } elseif ($action === 'delete') {
            $db->prepare("DELETE FROM users WHERE id = ? AND role='agency'")->execute([$id]);
            setFlash('success', 'Agency deleted.');
        }
    }
    redirect('admin/all_agencies.php' . (!empty($_POST['back_qs']) ? '?' . $_POST['back_qs'] : ''));
}

$flash = getFlash();
$q      = trim((string)($_GET['q']       ?? ''));
$status = trim((string)($_GET['status']  ?? ''));
$plan   = trim((string)($_GET['plan']    ?? ''));
$verif  = trim((string)($_GET['verif']   ?? ''));
$city   = trim((string)($_GET['city']    ?? ''));
$psara  = trim((string)($_GET['psara']   ?? ''));
$sort   = $_GET['sort'] ?? 'created_desc';

$where = ["u.role = 'agency'"]; $params = [];
if ($q) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.public_id LIKE ? OR u.agency_pin LIKE ? OR a.agency_name LIKE ? OR a.license_no LIKE ?)";
    array_push($params, "%$q%","%$q%","%$q%","%$q%","%$q%","%$q%","%$q%");
}
if ($status) { $where[] = "u.status = ?"; $params[] = $status; }
if ($plan)   { $where[] = "u.plan_type = ?"; $params[] = $plan; }
if ($verif === 'yes') { $where[] = "u.verified = 1"; }
if ($verif === 'no')  { $where[] = "u.verified = 0"; }
if ($city)   { $where[] = "a.city LIKE ?"; $params[] = "%$city%"; }
if ($psara === 'expired')  { $where[] = "a.psara_expiry IS NOT NULL AND a.psara_expiry < CURDATE()"; }
if ($psara === 'expiring') { $where[] = "a.psara_expiry >= CURDATE() AND a.psara_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)"; }
if ($psara === 'valid')    { $where[] = "a.psara_expiry IS NOT NULL AND a.psara_expiry > DATE_ADD(CURDATE(), INTERVAL 30 DAY)"; }
if ($psara === 'none')     { $where[] = "(a.psara_expiry IS NULL OR a.psara_expiry = '')"; }

/* Available-bids sort expression (active bids only — withdrawn/rejected/cancelled-tender excluded) */
$_activeSubq = '(SELECT COUNT(*) FROM bids b INNER JOIN tenders t ON t.id=b.tender_id'
    . ' WHERE b.agency_id=u.id AND MONTH(b.created_at)=MONTH(NOW()) AND YEAR(b.created_at)=YEAR(NOW())'
    . " AND b.status NOT IN ('withdrawn','rejected') AND t.status NOT IN ('closed','rejected'))";
$_availExpr = 'CASE WHEN u.plan_type=\'premium\' THEN 999999 '
    . 'ELSE GREATEST(0,' . NORMAL_BID_LIMIT . '+u.bid_credits-' . $_activeSubq . ') '
    . 'END';

$orderMap = [
    'created_desc' => 'u.created_at DESC',
    'created_asc'  => 'u.created_at ASC',
    'name_asc'     => 'a.agency_name ASC',
    'bids_desc'    => 'bid_count DESC',
    'wins_desc'    => 'win_count DESC',
    'avail_desc'   => $_availExpr . ' DESC',
    'avail_asc'    => $_availExpr . ' ASC',
    'psara_asc'    => '(a.psara_expiry IS NULL) ASC, a.psara_expiry ASC',
    'psara_desc'   => '(a.psara_expiry IS NULL) ASC, a.psara_expiry DESC',
];
$orderBy = $orderMap[$sort] ?? $orderMap['created_desc'];
$whereStr = 'WHERE ' . implode(' AND ', $where);

$stmt = $db->prepare(
    "SELECT u.id, u.public_id, u.agency_pin, u.name, u.email, u.phone, u.verified, u.status, u.plan_type, u.created_at,
            u.premium_start_date, u.premium_end_date, u.bid_credits,
            a.agency_name, a.license_no, a.gst_no, a.city, a.state, a.psara_expiry,
            (SELECT COUNT(*) FROM bids WHERE agency_id = u.id) AS bid_count,
            (SELECT COUNT(*) FROM bids WHERE agency_id = u.id AND status='accepted') AS win_count,
            (SELECT COUNT(*) FROM bids b INNER JOIN tenders t ON t.id=b.tender_id
               WHERE b.agency_id = u.id AND MONTH(b.created_at)=MONTH(NOW()) AND YEAR(b.created_at)=YEAR(NOW())
               AND b.status NOT IN ('withdrawn','rejected') AND t.status NOT IN ('closed','rejected')) AS month_bid_count
     FROM users u
     LEFT JOIN agencies a ON a.user_id = u.id
     $whereStr
     ORDER BY $orderBy
     LIMIT 200"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$counts = $db->query(
    "SELECT COUNT(*) AS total,
            SUM(verified=1)          AS verified,
            SUM(plan_type='premium') AS premium,
            SUM(status='active')     AS active,
            SUM(status='suspended')  AS suspended,
            SUM(status='banned')     AS banned
     FROM users WHERE role='agency'"
)->fetch();

$psaraCounts = $db->query(
    "SELECT
        SUM(psara_expiry IS NOT NULL AND psara_expiry < CURDATE())                                                                   AS expired,
        SUM(psara_expiry IS NOT NULL AND psara_expiry >= CURDATE() AND psara_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY))         AS expiring
     FROM agencies"
)->fetch();

$cityOpts = $db->query("SELECT DISTINCT city FROM agencies WHERE city!='' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
$anyFilter = $q || $status || $plan || $verif || $city || $sort !== 'created_desc' || $psara;
$activeNav = 'all_agencies';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>All Agencies — Admin · GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<?php require_once __DIR__ . '/includes/directory_css.php'; ?>
<?= agencyPinBadgeAssets() ?>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <div class="dir-wrap">

      <?php dirTopbar('All Agencies', (int)$counts['total'] . ' total · verify, suspend, track performance',
        '<span class="dir-count"><i data-lucide="database" style="width:11px;height:11px"></i> ' . count($rows) . ' / ' . (int)$counts['total'] . ' shown</span>'); ?>

      <div class="dir-body">

      <?php if ($flash): ?>
      <div style="padding:10px 14px;margin-bottom:14px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.08)':'rgba(220,38,38,.08)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;color:<?= $flash['type']==='success'?'#2c6a54':'#991b1b' ?>;font-size:.86rem;font-weight:500">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php dirTabs([
        ['key'=>'',          'label'=>'All',       'icon'=>'list',        'count'=>(int)$counts['total']],
        ['key'=>'active',    'label'=>'Active',    'icon'=>'check-circle','count'=>(int)$counts['active']],
        ['key'=>'suspended', 'label'=>'Suspended', 'icon'=>'pause-circle','count'=>(int)$counts['suspended']],
        ['key'=>'banned',    'label'=>'Banned',    'icon'=>'x-circle',    'count'=>(int)$counts['banned']],
      ], $status, APP_URL . '/admin/all_agencies.php'); ?>

      <div class="dir-stat-row">
        <div class="dir-stat"><strong><?= (int)$counts['total'] ?></strong><span>Total Agencies</span></div>
        <div class="dir-stat"><strong><?= (int)$counts['verified'] ?></strong><span>Verified</span></div>
        <div class="dir-stat coral"><strong><?= (int)$counts['premium'] ?></strong><span>Premium</span></div>
        <div class="dir-stat ink"><strong><?= (int)$counts['active'] ?></strong><span>Active</span></div>
        <?php if ((int)($psaraCounts['expired'] ?? 0) > 0): ?>
        <a href="?psara=expired" class="dir-stat" style="background:rgba(220,38,38,.05);border-color:rgba(220,38,38,.2);text-decoration:none;cursor:pointer" title="Click to filter — agencies with expired PSARA">
          <strong style="color:#dc2626"><?= (int)$psaraCounts['expired'] ?></strong>
          <span style="color:#dc2626">PSARA Expired</span>
        </a>
        <?php endif; ?>
        <?php if ((int)($psaraCounts['expiring'] ?? 0) > 0): ?>
        <a href="?psara=expiring" class="dir-stat" style="background:rgba(217,119,6,.05);border-color:rgba(217,119,6,.2);text-decoration:none;cursor:pointer" title="Click to filter — agencies whose PSARA expires within 30 days">
          <strong style="color:#d97706"><?= (int)$psaraCounts['expiring'] ?></strong>
          <span>Expiring Soon</span>
        </a>
        <?php endif; ?>
      </div>

      <form class="dir-filters" method="GET">
        <div class="dir-search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" name="q" placeholder="Search name, email, license, PSARA #…" value="<?= e($q) ?>">
        </div>
        <select name="plan">
          <option value="">All Plans</option>
          <option value="premium"<?= $plan==='premium'?' selected':'' ?>>Premium</option>
          <option value="normal" <?= $plan==='normal' ?' selected':'' ?>>Free</option>
        </select>
        <select name="verif">
          <option value="">All Verif</option>
          <option value="yes"<?= $verif==='yes'?' selected':'' ?>>Verified</option>
          <option value="no" <?= $verif==='no' ?' selected':'' ?>>Pending</option>
        </select>
        <select name="city">
          <option value="">All Cities</option>
          <?php foreach ($cityOpts as $c): ?>
            <option value="<?= e($c) ?>"<?= $city===$c?' selected':'' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="psara">
          <option value="">All PSARA</option>
          <option value="expired"  <?= $psara==='expired'  ?'selected':'' ?>>PSARA Expired</option>
          <option value="expiring" <?= $psara==='expiring' ?'selected':'' ?>>Expiring (30 days)</option>
          <option value="valid"    <?= $psara==='valid'    ?'selected':'' ?>>PSARA Valid</option>
          <option value="none"     <?= $psara==='none'     ?'selected':'' ?>>No Expiry Set</option>
        </select>
        <select name="sort">
          <option value="created_desc" <?= $sort==='created_desc'?'selected':'' ?>>Newest First</option>
          <option value="name_asc"     <?= $sort==='name_asc'    ?'selected':'' ?>>Name A–Z</option>
          <option value="bids_desc"    <?= $sort==='bids_desc'   ?'selected':'' ?>>Most Bids</option>
          <option value="wins_desc"    <?= $sort==='wins_desc'   ?'selected':'' ?>>Most Wins</option>
          <option value="avail_desc"   <?= $sort==='avail_desc'  ?'selected':'' ?>>Most Available Bids</option>
          <option value="avail_asc"    <?= $sort==='avail_asc'   ?'selected':'' ?>>Least Available Bids</option>
          <option value="psara_asc"    <?= $sort==='psara_asc'   ?'selected':'' ?>>PSARA Expiry ↑ Soonest</option>
          <option value="psara_desc"   <?= $sort==='psara_desc'  ?'selected':'' ?>>PSARA Expiry ↓ Latest</option>
        </select>
        <button type="submit" class="dir-btn"><i data-lucide="filter"></i> Apply</button>
        <?php if ($anyFilter): ?><a href="<?= APP_URL ?>/admin/all_agencies.php" class="dir-btn clear"><i data-lucide="x"></i></a><?php endif; ?>
      </form>

      <div class="dir-table">
        <?php if (!$rows): ?>
          <div class="dir-empty"><i data-lucide="shield"></i><h3>No agencies match your filters</h3></div>
        <?php else: ?>
        <div class="dir-table-scroll">
        <table class="dir-rows grid">
          <thead><tr>
            <th><?= dirSortLink('Agency', 'name', $sort) ?></th>
            <th>ID</th>
            <th>License</th>
            <th><?= dirSortLink('PSARA', 'psara', $sort) ?></th>
            <th>City</th>
            <th style="text-align:center"><?= dirSortLink('Bids Used', 'bids', $sort) ?></th>
            <th style="text-align:center"><?= dirSortLink('Available Bids', 'avail', $sort) ?></th>
            <th style="text-align:center"><?= dirSortLink('Wins', 'wins', $sort) ?></th>
            <th>Plan</th>
            <th>Status</th>
            <th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
            <?php
              /* PSARA expiry state — used for row class and cell content */
              $_psaraDate   = $r['psara_expiry'] ?? '';
              $_psaraTs     = $_psaraDate ? strtotime($_psaraDate) : 0;
              $_today       = strtotime(date('Y-m-d'));
              $_psaraExpired  = $_psaraTs > 0 && $_psaraTs < $_today;
              $_psaraDaysLeft = $_psaraTs > 0 ? (int)ceil(($_psaraTs - $_today) / 86400) : null;
              $_psaraExpiring = !$_psaraExpired && $_psaraDaysLeft !== null && $_psaraDaysLeft >= 0 && $_psaraDaysLeft <= 30;
              $_psaraRowClass = $_psaraExpired ? 'psara-expired' : ($_psaraExpiring ? 'psara-expiring' : '');
            ?>
            <tr class="<?= $_psaraRowClass ?>" onclick="window.location='<?= APP_URL ?>/profile/agency.php?id=<?= e($r['agency_pin'] ?: $r['public_id']) ?>'">
              <td>
                <span class="row-name"><?= e($r['agency_name'] ?: $r['name']) ?></span>
                <div class="row-sub"><?= e($r['email']) ?></div>
                <?php if (!empty($r['agency_pin'])): ?>
                <div style="margin-top:4px;"><?= agencyPinBadge((string)$r['agency_pin'], true) ?></div>
                <?php endif; ?>
              </td>
              <td><span class="pid"><?= e($r['public_id']) ?></span></td>
              <td><span class="dim" style="font-family:'Inter',monospace;font-size:.72rem"><?= e($r['license_no'] ?: '—') ?></span></td>
              <td style="white-space:nowrap">
                <?php if (!$_psaraDate): ?>
                  <span class="dim">—</span>
                <?php elseif ($_psaraExpired): ?>
                  <span style="display:inline-flex;align-items:center;gap:4px;color:#dc2626;font-size:.72rem;font-weight:800;white-space:nowrap">
                    <i data-lucide="shield-x" style="width:13px;height:13px;flex-shrink:0"></i> Expired
                  </span>
                  <div style="font-size:.62rem;color:rgba(220,38,38,.65);font-weight:600;margin-top:2px"><?= date('d M Y', $_psaraTs) ?></div>
                <?php elseif ($_psaraExpiring): ?>
                  <span style="display:inline-flex;align-items:center;gap:4px;color:#d97706;font-size:.72rem;font-weight:800;white-space:nowrap">
                    <i data-lucide="alert-triangle" style="width:13px;height:13px;flex-shrink:0"></i> <?= $_psaraDaysLeft ?>d left
                  </span>
                  <div style="font-size:.62rem;color:rgba(217,119,6,.65);font-weight:600;margin-top:2px"><?= date('d M Y', $_psaraTs) ?></div>
                <?php else: ?>
                  <span style="display:inline-flex;align-items:center;gap:4px;color:#2c6a54;font-size:.72rem;font-weight:700;white-space:nowrap">
                    <i data-lucide="shield-check" style="width:13px;height:13px;flex-shrink:0"></i> Valid
                  </span>
                  <div style="font-size:.62rem;color:rgba(44,106,84,.6);font-weight:600;margin-top:2px"><?= date('d M Y', $_psaraTs) ?></div>
                <?php endif; ?>
              </td>
              <td><?= e($r['city'] ?: '—') ?></td>
              <td style="text-align:center"><strong><?= (int)$r['bid_count'] ?></strong></td>
              <?php
                $_isPrem      = $r['plan_type'] === 'premium';
                $_monthUsed   = (int)$r['month_bid_count'];
                $_credits     = (int)$r['bid_credits'];
                $_freeLeft    = max(0, NORMAL_BID_LIMIT - $_monthUsed);
                $_avail       = $_isPrem ? null : ($_freeLeft + $_credits);

                if ($_isPrem) {
                    $_badgeColor = '#2c6a54';
                    $_badgeBg    = 'rgba(44,106,84,.1)';
                    $_badgeText  = '∞ Unlimited';
                    $_tip        = 'Premium plan — Unlimited bids per month';
                } else {
                    if ($_avail > 10)    { $_badgeColor = '#2c6a54'; $_badgeBg = 'rgba(44,106,84,.1)'; }
                    elseif ($_avail > 0) { $_badgeColor = '#d97706'; $_badgeBg = 'rgba(217,119,6,.1)'; }
                    else                 { $_badgeColor = '#dc2626'; $_badgeBg = 'rgba(220,38,38,.1)'; }
                    $_badgeText  = $_avail . ' Available';
                    $_tip        = 'Plan limit: ' . NORMAL_BID_LIMIT . '/month'
                        . ' · Used this month: ' . $_monthUsed
                        . ($_credits ? ' · Purchased credits: ' . $_credits : '')
                        . ' · Remaining: ' . $_avail;
                }
              ?>
              <td style="text-align:center;white-space:nowrap">
                <span style="display:inline-flex;flex-direction:column;align-items:center;gap:3px">
                  <span title="<?= e($_tip) ?>"
                        style="display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;
                               font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;
                               letter-spacing:.3px;background:<?= $_badgeBg ?>;color:<?= $_badgeColor ?>;
                               cursor:default;white-space:nowrap">
                    <?= e($_badgeText) ?>
                  </span>
                  <?php if (!$_isPrem && $_avail === 0): ?>
                  <span style="font-size:.5rem;font-weight:900;letter-spacing:.9px;text-transform:uppercase;
                               color:#dc2626;background:rgba(220,38,38,.07);border:1px solid rgba(220,38,38,.2);
                               padding:1px 5px;border-radius:3px;line-height:1.6">LIMIT REACHED</span>
                  <?php endif; ?>
                </span>
              </td>
              <td style="text-align:center"><strong><?= (int)$r['win_count'] ?></strong></td>
              <td>
                <?php
                  $endTs     = $r['premium_end_date'] ? strtotime($r['premium_end_date']) : null;
                  $startTs   = $r['premium_start_date'] ? strtotime($r['premium_start_date']) : null;
                  $daysLeft  = $endTs ? (int)ceil(($endTs - time()) / 86400) : null;
                  $isExpiring = $daysLeft !== null && $daysLeft > 0 && $daysLeft <= 7;
                  $hasEnd    = $endTs !== null;
                ?>
                <span class="pill <?= $r['plan_type']==='premium'?'premium':'normal' ?>"><?= ucfirst($r['plan_type']) ?></span>
                <?php if ($r['plan_type'] === 'premium' && $hasEnd): ?>
                  <?php if ($isExpiring): ?>
                    <div style="font-size:.6rem;color:#c0654a;font-weight:800;margin-top:3px;white-space:nowrap">⚠ <?= $daysLeft ?>d left</div>
                  <?php elseif ($daysLeft !== null && $daysLeft > 0): ?>
                    <div style="font-size:.6rem;color:rgba(26,20,20,.45);font-weight:600;margin-top:3px;white-space:nowrap"><?= $daysLeft ?>d left</div>
                  <?php endif; ?>
                  <div style="font-size:.58rem;color:rgba(26,20,20,.4);margin-top:2px;white-space:nowrap">
                    ends <?= date('d M Y', $endTs) ?>
                  </div>
                <?php elseif ($r['plan_type'] === 'premium' && !$hasEnd): ?>
                  <div style="font-size:.58rem;color:rgba(26,20,20,.4);margin-top:2px">no expiry</div>
                <?php endif; ?>
              </td>
              <td><span class="pill <?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
              <td onclick="event.stopPropagation()" style="white-space:nowrap">
                <div class="actions">
                  <a class="action-btn" href="<?= APP_URL ?>/profile/agency.php?id=<?= e($r['public_id']) ?>" target="_blank" title="View profile"><i data-lucide="external-link"></i></a>
                  <a class="action-btn" href="mailto:<?= e($r['email']) ?>" title="Email agency"><i data-lucide="mail"></i></a>
                  <a class="action-btn" href="<?= APP_URL ?>/admin/payments.php?user=<?= e($r['public_id']) ?>" style="color:#2c6a54;background:rgba(44,106,84,.06);border-color:rgba(44,106,84,.25)" title="Record payment"><i data-lucide="indian-rupee"></i></a>

                  <?php if (!$r['verified']): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="verify"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="background:rgba(44,106,84,.1);border-color:rgba(44,106,84,.3)" title="Verify agency" onclick="return confirm('Verify this agency?')"><i data-lucide="badge-check"></i></button>
                  </form>
                  <?php else: ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="unverify"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" title="Revoke verification" onclick="return confirm('Revoke verification for this agency?')"><i data-lucide="shield-off"></i></button>
                  </form>
                  <?php endif; ?>

                  <?php if ($r['plan_type'] !== 'premium'): ?>
                  <form method="POST" style="display:inline-flex;align-items:center;gap:3px" onsubmit="return confirm('Upgrade this agency to Premium?')">
                    <?= csrfField() ?><input type="hidden" name="action" value="upgrade"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <select name="duration" style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:700;padding:4px 5px;border:1px solid rgba(192,101,74,.4);background:#fff;color:#c0654a;border-radius:0;outline:none;cursor:pointer;height:28px" title="Subscription duration">
                      <option value="annual">1 Yr</option>
                      <option value="monthly">1 Mo</option>
                    </select>
                    <button type="submit" class="action-btn" style="background:rgba(192,101,74,.12);border-color:#c0654a;color:#c0654a" title="Upgrade to Premium"><i data-lucide="star"></i></button>
                  </form>
                  <?php else: ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="downgrade"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" title="Downgrade to Free" onclick="return confirm('Downgrade this agency to the Free plan?')"><i data-lucide="arrow-down-circle"></i></button>
                  </form>
                  <?php endif; ?>

                  <?php if ($r['status'] === 'active'): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="suspend"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="color:#c0654a;border-color:rgba(192,101,74,.35)" title="Suspend agency" onclick="return confirm('Suspend this agency account?')"><i data-lucide="ban"></i></button>
                  </form>
                  <?php else: ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" title="Reactivate"><i data-lucide="rotate-ccw"></i></button>
                  </form>
                  <?php endif; ?>

                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn danger" title="Delete agency" onclick="return confirm('Permanently delete this agency and all their bids? This cannot be undone.')"><i data-lucide="trash-2"></i></button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
        <?php endif; ?>
      </div>

      </div><!-- /dir-body -->
    </div>
  </div>
</div>
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>

