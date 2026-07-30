<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin,manager');

$db = getDB();

/* ── Action handlers ───────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['user_id'] ?? 0);
    if ($id > 0) {
        if ($action === 'verify') {
            $db->prepare("UPDATE users SET verified = 1 WHERE id = ? AND role='client'")->execute([$id]);
            setFlash('success', 'Client verified.');
        } elseif ($action === 'unverify') {
            $db->prepare("UPDATE users SET verified = 0 WHERE id = ? AND role='client'")->execute([$id]);
            setFlash('success', 'Client verification revoked.');
        } elseif ($action === 'suspend') {
            $db->prepare("UPDATE users SET status = 'suspended' WHERE id = ? AND role='client'")->execute([$id]);
            setFlash('success', 'Client suspended.');
        } elseif ($action === 'activate') {
            $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role='client'")->execute([$id]);
            setFlash('success', 'Client reactivated.');
        } elseif ($action === 'ban') {
            $db->prepare("UPDATE users SET status = 'banned' WHERE id = ? AND role='client'")->execute([$id]);
            setFlash('success', 'Client banned.');
        } elseif ($action === 'add_credit') {
            $add = max(1, (int)($_POST['credits'] ?? 1));
            $db->prepare("UPDATE users SET tender_credits = COALESCE(tender_credits,0) + ? WHERE id = ? AND role='client'")->execute([$add, $id]);
            setFlash('success', "Added {$add} tender credit(s).");
        } elseif ($action === 'delete') {
            $db->prepare("DELETE FROM users WHERE id = ? AND role='client'")->execute([$id]);
            setFlash('success', 'Client deleted.');
        }
    }
    redirect('admin/all_clients.php' . (!empty($_POST['back_qs']) ? '?' . $_POST['back_qs'] : ''));
}

$flash = getFlash();
$q       = trim((string)($_GET['q']       ?? ''));
$status  = trim((string)($_GET['status']  ?? ''));
$verif   = trim((string)($_GET['verif']   ?? ''));
$sort    = $_GET['sort'] ?? 'created_desc';

$where = ["u.role = 'client'"]; $params = [];
if ($q) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.public_id LIKE ? OR c.company_name LIKE ?)";
    array_push($params, "%$q%","%$q%","%$q%","%$q%","%$q%");
}
if ($status) { $where[] = "u.status = ?"; $params[] = $status; }
if ($verif === 'yes') { $where[] = "u.verified = 1"; }
if ($verif === 'no')  { $where[] = "u.verified = 0"; }

$orderMap = [
    'created_desc' => 'u.created_at DESC',
    'created_asc'  => 'u.created_at ASC',
    'name_asc'     => 'u.name ASC',
    'name_desc'    => 'u.name DESC',
    'tenders_desc' => 'tenders_count DESC',
];
$orderBy = $orderMap[$sort] ?? $orderMap['created_desc'];
$whereStr = 'WHERE ' . implode(' AND ', $where);

$stmt = $db->prepare(
    "SELECT u.id, u.public_id, u.name, u.email, u.phone, u.verified, u.status, u.plan_type, u.created_at,
            c.company_name, c.gst_no, c.address,
            COALESCE(u.tender_credits,0) AS credits,
            (SELECT COUNT(*) FROM tenders WHERE client_id = u.id) AS tenders_count
     FROM users u
     LEFT JOIN clients c ON c.user_id = u.id
     $whereStr
     ORDER BY $orderBy
     LIMIT 200"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$counts = $db->query(
    "SELECT COUNT(*) AS total,
            SUM(verified=1) AS verified,
            SUM(verified=0) AS pending,
            SUM(status='active')    AS active,
            SUM(status='suspended') AS suspended,
            SUM(status='banned')    AS banned
     FROM users WHERE role='client'"
)->fetch();

$anyFilter = $q || $status || $verif || $sort !== 'created_desc';
$activeNav = 'all_clients';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>All Clients — Admin · GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<?php require_once __DIR__ . '/includes/directory_css.php'; ?>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <div class="dir-wrap">

      <?php dirTopbar('All Clients', (int)$counts['total'] . ' total · verify, suspend, grant tender credits',
        '<span class="dir-count"><i data-lucide="database" style="width:11px;height:11px"></i> ' . count($rows) . ' / ' . (int)$counts['total'] . ' shown</span>'); ?>

      <div class="dir-body">

      <?php if ($flash): ?>
      <div style="padding:10px 14px;margin-bottom:14px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.08)':'rgba(220,38,38,.08)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;color:<?= $flash['type']==='success'?'#2c6a54':'#991b1b' ?>;font-size:.86rem;font-weight:500">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php dirTabs([
        ['key'=>'',          'label'=>'All',       'icon'=>'list',       'count'=>(int)$counts['total']],
        ['key'=>'active',    'label'=>'Active',    'icon'=>'check-circle','count'=>(int)$counts['active']],
        ['key'=>'suspended', 'label'=>'Suspended', 'icon'=>'pause-circle','count'=>(int)$counts['suspended']],
        ['key'=>'banned',    'label'=>'Banned',    'icon'=>'x-circle',   'count'=>(int)$counts['banned']],
      ], $status, APP_URL . '/admin/all_clients.php'); ?>

      <div class="dir-stat-row">
        <div class="dir-stat"><strong><?= (int)$counts['total'] ?></strong><span>Total Clients</span></div>
        <div class="dir-stat"><strong><?= (int)$counts['verified'] ?></strong><span>Verified</span></div>
        <div class="dir-stat coral"><strong><?= (int)$counts['pending'] ?></strong><span>Pending Verif</span></div>
        <div class="dir-stat ink"><strong><?= (int)$counts['active'] ?></strong><span>Active</span></div>
      </div>

      <form class="dir-filters" method="GET">
        <div class="dir-search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" name="q" placeholder="Search name, email, phone, company…" value="<?= e($q) ?>">
        </div>
        <select name="verif">
          <option value="">All Verification</option>
          <option value="yes"<?= $verif==='yes'?' selected':'' ?>>Verified</option>
          <option value="no" <?= $verif==='no' ?' selected':'' ?>>Pending</option>
        </select>
        <select name="status">
          <option value="">All Status</option>
          <?php foreach (['active','suspended','banned'] as $s): ?>
            <option value="<?= $s ?>"<?= $status===$s?' selected':'' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="sort">
          <option value="created_desc" <?= $sort==='created_desc'?'selected':'' ?>>Newest First</option>
          <option value="created_asc"  <?= $sort==='created_asc' ?'selected':'' ?>>Oldest First</option>
          <option value="name_asc"     <?= $sort==='name_asc'    ?'selected':'' ?>>Name A–Z</option>
          <option value="tenders_desc" <?= $sort==='tenders_desc'?'selected':'' ?>>Most Tenders</option>
        </select>
        <button type="submit" class="dir-btn"><i data-lucide="filter"></i> Apply</button>
        <?php if ($anyFilter): ?><a href="<?= APP_URL ?>/admin/all_clients.php" class="dir-btn clear"><i data-lucide="x"></i></a><?php endif; ?>
      </form>

      <div class="dir-table">
        <?php if (!$rows): ?>
          <div class="dir-empty"><i data-lucide="users"></i><h3>No clients match your filters</h3></div>
        <?php else: ?>
        <div class="dir-table-scroll">
        <table class="dir-rows grid">
          <thead><tr>
            <th><?= dirSortLink('Name', 'name', $sort) ?></th>
            <th>ID</th>
            <th>Contact</th>
            <th>Company</th>
            <th>Tenders</th>
            <th>Credits</th>
            <th>Verification</th>
            <th>Status</th>
            <th><?= dirSortLink('Joined', 'created', $sort) ?></th>
            <th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
            <tr onclick="window.location='<?= APP_URL ?>/profile/client.php?id=<?= e($r['public_id']) ?>'">
              <td><span class="row-name"><?= e($r['name']) ?></span></td>
              <td><span class="pid"><?= e($r['public_id']) ?></span></td>
              <td>
                <div class="row-sub" style="color:#1a1414;font-size:.78rem"><?= e($r['email']) ?></div>
                <div class="dim"><?= e($r['phone'] ?: '—') ?></div>
              </td>
              <td><?= e($r['company_name'] ?: '—') ?></td>
              <td style="text-align:center"><strong><?= (int)$r['tenders_count'] ?></strong></td>
              <td style="text-align:center"><?= (int)$r['credits'] ?></td>
              <td><?= $r['verified'] ? '<span class="pill verified">✓ Verified</span>' : '<span class="pill pending">Pending</span>' ?></td>
              <td><span class="pill <?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
              <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
              <td onclick="event.stopPropagation()" style="white-space:nowrap">
                <div class="actions">
                  <a class="action-btn" href="<?= APP_URL ?>/profile/client.php?id=<?= e($r['public_id']) ?>" target="_blank" title="View profile"><i data-lucide="external-link"></i></a>
                  <a class="action-btn" href="mailto:<?= e($r['email']) ?>" title="Email client"><i data-lucide="mail"></i></a>
                  <a class="action-btn" href="<?= APP_URL ?>/admin/payments.php?user=<?= e($r['public_id']) ?>" style="color:#2c6a54;background:rgba(44,106,84,.06);border-color:rgba(44,106,84,.25)" title="Record payment"><i data-lucide="indian-rupee"></i></a>

                  <?php if (!$r['verified']): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="verify"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="background:rgba(44,106,84,.1);border-color:rgba(44,106,84,.3)" title="Verify client" onclick="return confirm('Verify this client?')"><i data-lucide="badge-check"></i></button>
                  </form>
                  <?php else: ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="unverify"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" title="Revoke verification" onclick="return confirm('Revoke verification for this client?')"><i data-lucide="shield-off"></i></button>
                  </form>
                  <?php endif; ?>

                  <button type="button" class="action-btn" style="background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.35);color:#c0654a" title="Add tender credits" onclick="const n=prompt('How many tender credits to add? (₹500 each)','1');if(n&&parseInt(n)>0){document.getElementById('addCredForm<?= (int)$r['id'] ?>').credits.value=parseInt(n);document.getElementById('addCredForm<?= (int)$r['id'] ?>').submit();}"><i data-lucide="plus-circle"></i></button>
                  <form id="addCredForm<?= (int)$r['id'] ?>" method="POST" style="display:none">
                    <?= csrfField() ?><input type="hidden" name="action" value="add_credit"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="credits" value="1"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                  </form>

                  <?php if ($r['status'] === 'active'): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="suspend"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="color:#c0654a;border-color:rgba(192,101,74,.35)" title="Suspend client" onclick="return confirm('Suspend this client account?')"><i data-lucide="ban"></i></button>
                  </form>
                  <?php else: ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" title="Reactivate"><i data-lucide="rotate-ccw"></i></button>
                  </form>
                  <?php endif; ?>

                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn danger" title="Delete client" onclick="return confirm('Permanently delete this client account and all their tenders? This cannot be undone.')"><i data-lucide="trash-2"></i></button>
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

