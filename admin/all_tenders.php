<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin,manager');

$db = getDB();

/* ── Action handlers ───────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['tender_id'] ?? 0);
    if ($id > 0) {
        if ($action === 'approve') {
            $db->prepare("UPDATE tenders SET status='live' WHERE id = ? AND status='pending'")->execute([$id]);
            setFlash('success', 'Tender approved and live.');
        } elseif ($action === 'cancel') {
            $db->prepare("UPDATE tenders SET status='closed' WHERE id = ?")->execute([$id]);
            setFlash('success', 'Tender cancelled.');
        } elseif ($action === 'reopen') {
            $db->prepare("UPDATE tenders SET status='live' WHERE id = ?")->execute([$id]);
            setFlash('success', 'Tender reopened.');
        } elseif ($action === 'delete') {
            $db->prepare("DELETE FROM tenders WHERE id = ?")->execute([$id]);
            setFlash('success', 'Tender deleted.');
        }
    }
    redirect('admin/all_tenders.php' . (!empty($_POST['back_qs']) ? '?' . $_POST['back_qs'] : ''));
}

$flash = getFlash();
$q        = trim((string)($_GET['q']      ?? ''));
$status   = trim((string)($_GET['status'] ?? ''));
$tier     = trim((string)($_GET['tier']   ?? ''));
$city     = trim((string)($_GET['city']   ?? ''));
$sort     = $_GET['sort'] ?? 'created_desc';

$where = []; $params = [];
if ($q) {
    $where[] = "(t.title LIKE ? OR t.city LIKE ? OR t.security_type LIKE ? OR t.public_id LIKE ? OR u.name LIKE ?)";
    array_push($params, "%$q%","%$q%","%$q%","%$q%","%$q%");
}
if ($status) { $where[] = "t.status = ?"; $params[] = $status; }
if ($tier === 'high') { $where[] = "t.is_high_ticket = 1"; }
if ($tier === 'normal') { $where[] = "t.is_high_ticket = 0"; }
if ($city) { $where[] = "t.city LIKE ?"; $params[] = "%$city%"; }
$whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$orderMap = [
    'created_desc' => 't.created_at DESC',
    'created_asc'  => 't.created_at ASC',
    'deadline_asc' => 't.deadline ASC',
    'deadline_desc'=> 't.deadline DESC',
    'value_desc'   => 't.value_max DESC',
    'value_asc'    => 't.value_max ASC',
    'title_asc'    => 't.title ASC',
    'title_desc'   => 't.title DESC',
];
$orderBy = $orderMap[$sort] ?? $orderMap['created_desc'];

$stmt = $db->prepare(
    "SELECT t.id, t.public_id, t.title, t.security_type, t.city, t.state, t.pincode, t.num_guards,
            t.value_min, t.value_max, t.status, t.deadline, t.is_high_ticket, t.created_at,
            u.name AS client_name, u.email AS client_email, u.phone AS client_phone, u.public_id AS client_pid,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count
     FROM tenders t
     JOIN users u ON u.id = t.client_id
     $whereStr
     ORDER BY $orderBy
     LIMIT 200"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$counts = $db->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status='live' AND deadline >= CURDATE()) AS live,
        SUM(status='pending')  AS pending,
        SUM(status='closed')   AS closed,
        SUM(status='rejected') AS rejected,
        SUM(is_high_ticket=1)  AS high
     FROM tenders"
)->fetch();

$cityOpts = $db->query("SELECT DISTINCT city FROM tenders WHERE city!='' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
$anyFilter = $q || $status || $tier || $city || $sort !== 'created_desc';
$activeNav = 'all_tenders';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>All Tenders — Admin · GooseDock</title>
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

      <?php dirTopbar('All Tenders', (int)$counts['total'] . ' total · search, filter, and manage',
        '<span class="dir-count"><i data-lucide="database" style="width:11px;height:11px"></i> ' . count($rows) . ' / ' . (int)$counts['total'] . ' shown</span>'); ?>

      <div class="dir-body">

      <?php if ($flash): ?>
      <div style="padding:10px 14px;margin-bottom:14px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.08)':'rgba(220,38,38,.08)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;color:<?= $flash['type']==='success'?'#2c6a54':'#991b1b' ?>;font-size:.86rem;font-weight:500">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php dirTabs([
        ['key'=>'',         'label'=>'All',      'icon'=>'list',     'count'=>(int)$counts['total']],
        ['key'=>'pending',  'label'=>'Pending',  'icon'=>'clock',    'count'=>(int)$counts['pending']],
        ['key'=>'live',     'label'=>'Live',     'icon'=>'radio',    'count'=>(int)$counts['live']],
        ['key'=>'closed',   'label'=>'Closed',   'icon'=>'lock',     'count'=>(int)$counts['closed']],
        ['key'=>'rejected', 'label'=>'Rejected', 'icon'=>'x-circle', 'count'=>(int)$counts['rejected']],
      ], $status, APP_URL . '/admin/all_tenders.php'); ?>

      <div class="dir-stat-row">
        <div class="dir-stat"><strong><?= (int)$counts['total'] ?></strong><span>Total Tenders</span></div>
        <div class="dir-stat"><strong><?= (int)$counts['live'] ?></strong><span>Live</span></div>
        <div class="dir-stat coral"><strong><?= (int)$counts['pending'] ?></strong><span>Pending</span></div>
        <div class="dir-stat coral"><strong><?= (int)$counts['high'] ?></strong><span>High-Ticket</span></div>
      </div>

      <form class="dir-filters" method="GET">
        <div class="dir-search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" name="q" placeholder="Search tender title, city, ID…" value="<?= e($q) ?>">
        </div>
        <select name="status">
          <option value="">All Status</option>
          <?php foreach (['pending','live','closed','accepted','rejected'] as $s): ?>
            <option value="<?= $s ?>"<?= $status===$s?' selected':'' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="tier">
          <option value="">All Tiers</option>
          <option value="high"  <?= $tier==='high'  ?'selected':'' ?>>High-Ticket (₹10L+)</option>
          <option value="normal"<?= $tier==='normal'?'selected':'' ?>>Standard</option>
        </select>
        <select name="city">
          <option value="">All Cities</option>
          <?php foreach ($cityOpts as $c): ?>
            <option value="<?= e($c) ?>"<?= $city===$c?' selected':'' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="sort">
          <option value="created_desc" <?= $sort==='created_desc'?'selected':'' ?>>Newest First</option>
          <option value="created_asc"  <?= $sort==='created_asc' ?'selected':'' ?>>Oldest First</option>
          <option value="deadline_asc" <?= $sort==='deadline_asc'?'selected':'' ?>>Closing Soon</option>
          <option value="value_desc"   <?= $sort==='value_desc'  ?'selected':'' ?>>Highest Budget</option>
          <option value="value_asc"    <?= $sort==='value_asc'   ?'selected':'' ?>>Lowest Budget</option>
        </select>
        <button type="submit" class="dir-btn"><i data-lucide="filter"></i> Apply</button>
        <?php if ($anyFilter): ?>
          <a href="<?= APP_URL ?>/admin/all_tenders.php" class="dir-btn clear"><i data-lucide="x"></i></a>
        <?php endif; ?>
      </form>

      <div class="dir-table">
        <?php if (!$rows): ?>
          <div class="dir-empty"><i data-lucide="folder-open"></i><h3>No tenders match your filters</h3><p>Try clearing the search.</p></div>
        <?php else: ?>
        <div class="dir-table-scroll">
        <table class="dir-rows att">
          <thead><tr>
            <th><?= dirSortLink('Tender', 'title', $sort) ?></th>
            <th>Client</th>
            <th>Location</th>
            <th class="att-r"><?= dirSortLink('Budget', 'value', $sort) ?></th>
            <th class="att-c">Bids</th>
            <th class="att-c">Status</th>
            <th><?= dirSortLink('Deadline', 'deadline', $sort) ?></th>
            <th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($rows as $r):
              $fmtShort = function (float $v): string {
                  if ($v >= 100000) { $s = rtrim(rtrim(number_format($v / 100000, 1), '0'), '.'); return '₹' . $s . 'L'; }
                  if ($v >= 1000)   { $s = rtrim(rtrim(number_format($v / 1000, 1), '0'), '.');   return '₹' . $s . 'K'; }
                  return '₹' . number_format($v);
              };
              $budget   = ((float)$r['value_min'] === (float)$r['value_max'])
                  ? $fmtShort((float)$r['value_max'])
                  : $fmtShort((float)$r['value_min']) . '–' . $fmtShort((float)$r['value_max']);
              $daysLeft = daysUntilDeadline($r['deadline']);
              $isOpen   = $r['status'] === 'live' && $daysLeft > 0;
            ?>
            <tr onclick="window.location='<?= APP_URL ?>/profile/tender.php?id=<?= e($r['public_id']) ?>'">
              <td class="att-tender">
                <span class="row-name" title="<?= e($r['title']) ?>"><?= e($r['title']) ?></span>
                <div class="att-sub">
                  <span class="pid"><?= e($r['public_id']) ?></span>
                  <span><?= e($r['security_type']) ?> · <?= (int)$r['num_guards'] ?> guards</span>
                  <?php if ($r['is_high_ticket']): ?><span class="pill ht">★ HT</span><?php endif; ?>
                </div>
              </td>
              <td class="att-client" title="<?= e(trim($r['client_name'] . ' · ' . $r['client_email'] . ($r['client_phone'] ? ' · ' . $r['client_phone'] : ''))) ?>">
                <span class="att-cname"><?= e($r['client_name']) ?></span>
                <span class="att-cmail"><?= e($r['client_email']) ?></span>
              </td>
              <td class="att-loc">
                <span class="att-city"><?= e($r['city']) ?></span>
                <span class="att-pin"><?= e($r['state'] ?: '') ?><?= !empty($r['pincode']) ? ' · ' . e($r['pincode']) : '' ?></span>
              </td>
              <td class="att-r"><span class="amt att-amt" title="<?= e(formatBudgetRange($r['value_min'], $r['value_max'])) ?>"><?= e($budget) ?></span></td>
              <td class="att-c"><span class="att-bids<?= (int)$r['bid_count'] > 0 ? ' has' : '' ?>"><?= (int)$r['bid_count'] ?></span></td>
              <td class="att-c"><span class="pill <?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
              <td class="att-dl">
                <span class="att-dl-date"><?= date('d M y', strtotime($r['deadline'])) ?></span>
                <?php if ($isOpen): ?>
                  <span class="att-dl-days<?= $daysLeft <= 3 ? ' urgent' : '' ?>"><?= $daysLeft ?>d left</span>
                <?php elseif ($r['status'] === 'live'): ?>
                  <span class="att-dl-days urgent">expired</span>
                <?php endif; ?>
              </td>
              <td onclick="event.stopPropagation()" style="white-space:nowrap">
                <div class="actions">
                  <a class="action-btn" href="<?= APP_URL ?>/profile/tender.php?id=<?= e($r['public_id']) ?>" target="_blank" title="View public page"><i data-lucide="external-link"></i></a>
                  <?php if ($r['status'] === 'pending'): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="tender_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.3)" title="Approve — make live" onclick="return confirm('Approve this tender and make it live?')"><i data-lucide="check-circle-2"></i></button>
                  </form>
                  <?php endif; ?>
                  <a class="action-btn" href="<?= APP_URL ?>/admin/approve_tenders.php?id=<?= (int)$r['id'] ?>" title="Review / Edit"><i data-lucide="edit-3"></i></a>
                  <?php if ($r['status'] === 'live'): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="tender_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.35);color:#c0654a" title="Suspend / Cancel" onclick="return confirm('Cancel this tender? It will be closed for new bids.')"><i data-lucide="ban"></i></button>
                  </form>
                  <?php elseif ($r['status'] === 'closed'): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="reopen"><input type="hidden" name="tender_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" title="Reopen"><i data-lucide="rotate-ccw"></i></button>
                  </form>
                  <?php endif; ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="tender_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn danger" title="Delete" onclick="return confirm('Permanently delete this tender? This cannot be undone.')"><i data-lucide="trash-2"></i></button>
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
<style>
  /* ── All Tenders — compact table overrides (page-scoped) ── */
  table.dir-rows.att{min-width:880px;table-layout:fixed;background:#fff}
  table.dir-rows.att thead th{
    padding:7px 10px;font-size:.58rem;border-right:1px solid rgba(255,255,255,.16);
    position:sticky;top:0;z-index:2;
  }
  table.dir-rows.att td{
    padding:6px 10px;
    border-right:1px solid rgba(44,106,84,.09);
    border-bottom:1px solid rgba(44,106,84,.13);
  }
  table.dir-rows.att td:last-child{border-right:none}
  table.dir-rows.att tbody tr{background:#fff;border-bottom:none}
  table.dir-rows.att tbody tr:nth-child(even){background:#f6faf8}
  table.dir-rows.att tbody tr:hover{background:#eef7f2}
  table.dir-rows.att tbody tr:hover td{border-bottom-color:rgba(44,106,84,.25)}
  table.dir-rows.att tbody tr:hover td:first-child{box-shadow:inset 3px 0 0 #2c6a54}
  .att-c{text-align:center}
  .att-r{text-align:right}

  /* Column widths — fixed layout keeps the grid steady while scanning */
  table.dir-rows.att th:nth-child(1){width:29%}
  table.dir-rows.att th:nth-child(2){width:15%}
  table.dir-rows.att th:nth-child(3){width:10%}
  table.dir-rows.att th:nth-child(4){width:10%}
  table.dir-rows.att th:nth-child(5){width:5%}
  table.dir-rows.att th:nth-child(6){width:8%}
  table.dir-rows.att th:nth-child(7){width:10%}
  table.dir-rows.att th:nth-child(8){width:13%}

  /* Tender cell: 1-line title + 1-line meta */
  table.dir-rows.att .row-name{
    font-size:.8rem;line-height:1.25;word-break:normal;
    white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
  }
  .att-sub{display:flex;align-items:center;gap:6px;margin-top:2px;white-space:nowrap;overflow:hidden}
  .att-sub > span:not(.pid):not(.pill){font-size:.64rem;color:rgba(26,20,20,.58);overflow:hidden;text-overflow:ellipsis}
  table.dir-rows.att .pid{font-size:.6rem;padding:1px 5px;flex-shrink:0}
  table.dir-rows.att .pill.ht{font-size:.54rem;padding:1px 6px;flex-shrink:0}

  /* Client: name + email, one line each */
  .att-cname{display:block;font-size:.76rem;font-weight:600;color:#1a1414;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .att-cmail{display:block;font-size:.66rem;color:rgba(26,20,20,.55);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

  /* Location */
  .att-city{display:block;font-size:.76rem;font-weight:600;color:#1a1414;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .att-pin{display:block;font-size:.64rem;color:rgba(26,20,20,.55);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

  /* Budget — never wraps */
  .att-amt{font-size:.8rem;white-space:nowrap}

  /* Bids count badge — dim zero, green when present */
  .att-bids{
    display:inline-flex;align-items:center;justify-content:center;
    min-width:22px;height:22px;padding:0 6px;border-radius:999px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;
    color:rgba(26,20,20,.35);background:rgba(26,20,20,.05);
  }
  .att-bids.has{color:#2c6a54;background:rgba(44,106,84,.1);border:1px solid rgba(44,106,84,.25)}

  table.dir-rows.att .pill{font-size:.56rem;padding:2px 7px}

  /* Deadline: date + days-left hint */
  .att-dl{white-space:nowrap}
  .att-dl-date{display:block;font-size:.74rem;font-weight:600;color:#1a1414}
  .att-dl-days{display:inline-block;font-size:.58rem;font-weight:800;color:#d97706;background:rgba(217,119,6,.1);padding:0 5px;margin-top:1px;text-transform:uppercase;letter-spacing:.3px}
  .att-dl-days.urgent{color:#fff;background:#dc2626}

  /* Actions — tighter buttons, never clipped */
  table.dir-rows.att .actions{gap:3px;justify-content:flex-start}
  table.dir-rows.att .action-btn{width:24px;height:24px}
  table.dir-rows.att .action-btn svg{width:12px;height:12px}
  table.dir-rows.att td:last-child{padding-left:8px;padding-right:8px;overflow:hidden}

  /* Mobile card layout: let cells stack normally again */
  @media(max-width:768px){
    table.dir-rows.att{table-layout:auto;min-width:0}
    table.dir-rows.att .row-name{white-space:normal}
    .att-sub{flex-wrap:wrap;white-space:normal}
    .att-cname,.att-cmail,.att-city,.att-pin{display:inline;white-space:normal}
    .att-dl-date{display:inline}
  }
</style>
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>

