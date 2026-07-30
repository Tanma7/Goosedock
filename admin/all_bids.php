<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin,manager');

$db = getDB();

/* ── AJAX: Bid Usage / History ─────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'bid_history') {
    header('Content-Type: application/json; charset=utf-8');
    $apid = trim((string)($_GET['agency_pid'] ?? ''));
    if (!$apid) { echo json_encode(['error'=>'Missing agency']); exit; }

    $ag = $db->prepare(
        "SELECT u.id, u.name, u.email, u.bid_credits, u.bids_consumed,
                u.plan_type, u.premium_end_date, u.public_id, u.created_at AS joined,
                a.agency_name, a.license_no, a.city, a.state, a.logo_path, a.rating
         FROM users u LEFT JOIN agencies a ON a.user_id = u.id
         WHERE u.public_id = ? AND u.role = 'agency' LIMIT 1"
    );
    $ag->execute([$apid]);
    $aw = $ag->fetch(PDO::FETCH_ASSOC);
    if (!$aw) { echo json_encode(['error'=>'Agency not found']); exit; }

    $bQ = $db->prepare(
        "SELECT b.public_id AS bid_pid, b.quoted_price, b.num_guards,
                b.status AS bid_status, b.created_at, b.updated_at,
                t.public_id AS tender_pid, t.title AS tender_title,
                t.security_type AS category, t.city AS tender_city,
                t.status AS tender_status, t.deadline,
                uc.name AS client_name
         FROM bids b
         JOIN tenders t  ON t.id = b.tender_id
         JOIN users  uc  ON uc.id = t.client_id
         WHERE b.agency_id = ?
         ORDER BY b.created_at DESC"
    );
    $bQ->execute([$aw['id']]);
    $bids = $bQ->fetchAll(PDO::FETCH_ASSOC);

    $pQ = $db->prepare(
        "SELECT id, amount, status, method, reference, created_at, confirmed_at
         FROM payments WHERE user_id = ? AND type = 'bid_pack' ORDER BY created_at DESC"
    );
    $pQ->execute([$aw['id']]);
    $pays = $pQ->fetchAll(PDO::FETCH_ASSOC);

    $tot = count($bids);
    $byS = array_count_values(array_column($bids, 'bid_status'));
    $acc = $byS['accepted']    ?? 0;
    $rej = $byS['rejected']    ?? 0;
    $sub = $byS['submitted']   ?? 0;
    $shl = $byS['shortlisted'] ?? 0;
    $wdr = $byS['withdrawn']   ?? 0;

    $confPacks = count(array_filter($pays, fn($p) => $p['status'] === 'confirmed'));
    $cBought   = $confPacks * AGENCY_BID_CREDIT_COUNT;
    $cUsed     = (int)($aw['bids_consumed'] ?? $tot);
    $cLeft     = (int)($aw['bid_credits']   ?? 0);
    $prices    = array_column($bids, 'quoted_price');
    $avgBid    = $tot > 0 ? (int)round(array_sum($prices) / $tot) : 0;
    $totalV    = (int)array_sum($prices);

    echo json_encode([
        'agency'   => [
            'name'        => $aw['agency_name'] ?: $aw['name'],
            'email'       => $aw['email'],
            'pid'         => $aw['public_id'],
            'plan'        => $aw['plan_type'],
            'bid_credits' => (int)$aw['bid_credits'],
            'license_no'  => $aw['license_no'] ?? '',
            'city'        => trim(($aw['city'] ?? '') . ($aw['state'] ? ', ' . $aw['state'] : ''), ', '),
            'logo_path'   => $aw['logo_path'] ?? '',
            'joined'      => $aw['joined'],
        ],
        'stats'    => compact('tot','sub','acc','rej','shl','wdr','cBought','cUsed','cLeft','avgBid','totalV'),
        'bids'     => $bids,
        'payments' => $pays,
        '_creditCount' => AGENCY_BID_CREDIT_COUNT,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ── Action handlers ───────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['bid_id'] ?? 0);
    if ($id > 0) {
        if ($action === 'accept') {
            $db->prepare("UPDATE bids SET status='accepted' WHERE id = ?")->execute([$id]);
            setFlash('success', 'Bid accepted.');
        } elseif ($action === 'reject') {
            $db->prepare("UPDATE bids SET status='rejected' WHERE id = ?")->execute([$id]);
            setFlash('success', 'Bid rejected.');
        } elseif ($action === 'withdraw') {
            $db->prepare("UPDATE bids SET status='withdrawn' WHERE id = ?")->execute([$id]);
            setFlash('success', 'Bid withdrawn.');
        } elseif ($action === 'delete') {
            $db->prepare("DELETE FROM bids WHERE id = ?")->execute([$id]);
            setFlash('success', 'Bid deleted.');
        }
    }
    redirect('admin/all_bids.php' . (!empty($_POST['back_qs']) ? '?' . $_POST['back_qs'] : ''));
}

$flash = getFlash();
$q      = trim((string)($_GET['q']      ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$sort   = $_GET['sort'] ?? 'created_desc';

$where = []; $params = [];
if ($q) {
    $where[] = "(b.public_id LIKE ? OR t.title LIKE ? OR t.public_id LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR c.name LIKE ?)";
    array_push($params, "%$q%","%$q%","%$q%","%$q%","%$q%","%$q%");
}
if ($status) { $where[] = "b.status = ?"; $params[] = $status; }
$whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$orderMap = [
    'created_desc' => 'b.created_at DESC',
    'created_asc'  => 'b.created_at ASC',
    'price_desc'   => 'b.quoted_price DESC',
    'price_asc'    => 'b.quoted_price ASC',
];
$orderBy = $orderMap[$sort] ?? $orderMap['created_desc'];

$stmt = $db->prepare(
    "SELECT b.id, b.public_id, b.quoted_price, b.gst_inclusive, b.num_guards, b.status, b.created_at,
            t.id AS tender_id, t.public_id AS tender_pid, t.title AS tender_title, t.city,
            u.name AS agency_name, u.email AS agency_email, u.public_id AS agency_pid,
            a.agency_name AS agency_business
     FROM bids b
     JOIN tenders t  ON t.id = b.tender_id
     JOIN users u    ON u.id = b.agency_id
     JOIN users c    ON c.id = t.client_id
     LEFT JOIN agencies a ON a.user_id = b.agency_id
     $whereStr
     ORDER BY $orderBy
     LIMIT 200"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

/* ── Group bids by tender (order follows current sort: first bid wins) ── */
$groups = [];
foreach ($rows as $r) {
    $tid = (int)$r['tender_id'];
    if (!isset($groups[$tid])) {
        $groups[$tid] = [
            'tender_id'    => $tid,
            'tender_pid'   => $r['tender_pid'],
            'tender_title' => $r['tender_title'],
            'city'         => $r['city'],
            'bids'         => [],
        ];
    }
    $groups[$tid]['bids'][] = $r;
}

$counts = $db->query(
    "SELECT COUNT(*) AS total,
            SUM(status='submitted')   AS submitted,
            SUM(status='accepted')    AS accepted,
            SUM(status='rejected')    AS rejected
     FROM bids"
)->fetch();

$anyFilter = $q || $status || $sort !== 'created_desc';
$activeNav = 'all_bids';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>All Bids — Admin · GooseDock</title>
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

      <?php dirTopbar('All Bids', (int)$counts['total'] . ' total · grouped by tender',
        '<span class="dir-count"><i data-lucide="database" style="width:11px;height:11px"></i> ' . count($rows) . ' / ' . (int)$counts['total'] . ' bids · ' . count($groups) . ' tender' . (count($groups) !== 1 ? 's' : '') . '</span>'); ?>

      <div class="dir-body">

      <?php if ($flash): ?>
      <div style="padding:10px 14px;margin-bottom:14px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.08)':'rgba(220,38,38,.08)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;color:<?= $flash['type']==='success'?'#2c6a54':'#991b1b' ?>;font-size:.86rem;font-weight:500">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php dirTabs([
        ['key'=>'',          'label'=>'All',       'icon'=>'list',        'count'=>(int)$counts['total']],
        ['key'=>'submitted', 'label'=>'Submitted', 'icon'=>'clock',       'count'=>(int)$counts['submitted']],
        ['key'=>'accepted',  'label'=>'Accepted',  'icon'=>'check-circle','count'=>(int)$counts['accepted']],
        ['key'=>'rejected',  'label'=>'Rejected',  'icon'=>'x-circle',    'count'=>(int)$counts['rejected']],
      ], $status, APP_URL . '/admin/all_bids.php'); ?>

      <div class="dir-stat-row">
        <div class="dir-stat"><strong><?= (int)$counts['total'] ?></strong><span>Total Bids</span></div>
        <div class="dir-stat coral"><strong><?= (int)$counts['submitted'] ?></strong><span>Submitted</span></div>
        <div class="dir-stat"><strong><?= (int)$counts['accepted'] ?></strong><span>Accepted</span></div>
        <div class="dir-stat ink"><strong><?= (int)$counts['rejected'] ?></strong><span>Rejected</span></div>
      </div>

      <form class="dir-filters" method="GET">
        <div class="dir-search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" name="q" placeholder="Search bid ID, tender title, agency…" value="<?= e($q) ?>">
        </div>
        <select name="status">
          <option value="">All Status</option>
          <?php foreach (['submitted','shortlisted','accepted','rejected','withdrawn'] as $s): ?>
            <option value="<?= $s ?>"<?= $status===$s?' selected':'' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="sort">
          <option value="created_desc" <?= $sort==='created_desc'?'selected':'' ?>>Newest First</option>
          <option value="created_asc"  <?= $sort==='created_asc' ?'selected':'' ?>>Oldest First</option>
          <option value="price_desc"   <?= $sort==='price_desc'  ?'selected':'' ?>>Highest Quote</option>
          <option value="price_asc"    <?= $sort==='price_asc'   ?'selected':'' ?>>Lowest Quote</option>
        </select>
        <button type="submit" class="dir-btn"><i data-lucide="filter"></i> Apply</button>
        <?php if ($anyFilter): ?><a href="<?= APP_URL ?>/admin/all_bids.php" class="dir-btn clear"><i data-lucide="x"></i></a><?php endif; ?>
      </form>

      <div class="dir-table">
        <?php if (!$rows): ?>
          <div class="dir-empty"><i data-lucide="gavel"></i><h3>No bids match your filters</h3></div>
        <?php else: ?>
        <div style="display:flex;justify-content:flex-end;margin-bottom:8px">
          <button type="button" class="dir-btn" id="tgToggleAll" onclick="tgToggleAll()" style="font-size:.78rem"><i data-lucide="chevrons-down-up"></i> Collapse All</button>
        </div>
        <div class="dir-table-scroll">
        <table class="dir-rows">
          <thead><tr>
            <th style="width:26px"></th>
            <th>Bid ID</th>
            <th>Agency</th>
            <th><?= dirSortLink('Quote', 'price', $sort) ?></th>
            <th>Guards</th>
            <th>Status</th>
            <th><?= dirSortLink('Placed', 'created', $sort) ?></th>
            <th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($groups as $g): ?>
            <?php
              $gTid     = (int)$g['tender_id'];
              $gBids    = $g['bids'];
              $gPrices  = array_map(fn($b) => calculateEffectiveBidTotal($b['quoted_price'], $b['gst_inclusive'] ?? 0), $gBids);
              $gByS     = array_count_values(array_column($gBids, 'status'));
              $gSummary = implode(' · ', array_map(fn($s, $n) => $n . ' ' . $s, array_keys($gByS), $gByS));
            ?>
            <tr class="tg-head" id="tg-head-<?= $gTid ?>" onclick="tgToggle(<?= $gTid ?>)">
              <td colspan="8">
                <div class="tg-head-inner">
                  <i data-lucide="chevron-down" class="tg-chev"></i>
                  <i data-lucide="file-text" style="width:14px;height:14px;color:#c0654a;flex-shrink:0"></i>
                  <span class="row-name" style="display:inline"><?= e($g['tender_title']) ?></span>
                  <span class="pid" style="font-size:.62rem;padding:1px 5px"><?= e($g['tender_pid']) ?></span>
                  <span class="dim"><?= e($g['city']) ?></span>
                  <span class="tg-count"><?= count($gBids) ?> bid<?= count($gBids) !== 1 ? 's' : '' ?></span>
                  <span class="dim" style="font-size:.72rem"><?= e($gSummary) ?></span>
                  <span class="amt" style="margin-left:auto;white-space:nowrap">
                    ₹<?= number_format(min($gPrices)) ?><?= count($gBids) > 1 ? ' – ₹' . number_format(max($gPrices)) : '' ?>
                  </span>
                  <a class="action-btn" href="<?= APP_URL ?>/profile/tender.php?id=<?= e($g['tender_pid']) ?>" target="_blank" title="View tender" onclick="event.stopPropagation()"><i data-lucide="external-link"></i></a>
                </div>
              </td>
            </tr>
            <?php foreach ($gBids as $r): ?>
            <tr class="tg-bid tg-bid-<?= $gTid ?>" onclick="window.location='<?= APP_URL ?>/profile/bid.php?id=<?= e($r['public_id']) ?>'">
              <td></td>
              <td><span class="pid"><?= e($r['public_id']) ?></span></td>
              <td>
                <span class="row-sub" style="font-size:.78rem;color:#1a1414;font-weight:600"><?= e($r['agency_business'] ?: $r['agency_name']) ?></span>
                <div class="dim"><?= e($r['agency_email']) ?></div>
              </td>
              <td><span class="amt">₹<?= number_format(calculateEffectiveBidTotal($r['quoted_price'], $r['gst_inclusive'] ?? 0)) ?></span></td>
              <td style="text-align:center"><?= (int)$r['num_guards'] ?></td>
              <td><span class="pill <?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
              <td><?= date('d M Y', strtotime($r['created_at'])) ?><div class="dim"><?= date('h:i A', strtotime($r['created_at'])) ?></div></td>
              <td onclick="event.stopPropagation()" style="white-space:nowrap">
                <div class="actions">
                  <a class="action-btn" href="<?= APP_URL ?>/profile/bid.php?id=<?= e($r['public_id']) ?>" target="_blank" title="View bid"><i data-lucide="eye"></i></a>
                  <a class="action-btn" href="<?= APP_URL ?>/profile/agency.php?id=<?= e($r['agency_pid']) ?>" target="_blank" title="View agency"><i data-lucide="shield"></i></a>
                  <button type="button" class="action-btn" onclick="bhOpen('<?= e($r['agency_pid']) ?>')" title="Bid Usage / History" style="background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.3)"><i data-lucide="bar-chart-2"></i></button>
                  <?php if (!in_array($r['status'], ['accepted','withdrawn'], true)): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="bid_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="background:rgba(44,106,84,.1);border-color:rgba(44,106,84,.3)" title="Accept on behalf of client" onclick="return confirm('Accept this bid? This marks the bid as accepted.')"><i data-lucide="check-circle-2"></i></button>
                  </form>
                  <?php endif; ?>
                  <?php if (!in_array($r['status'], ['rejected','withdrawn'], true)): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="bid_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" style="background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.35);color:#c0654a" title="Reject" onclick="return confirm('Reject this bid?')"><i data-lucide="x-circle"></i></button>
                  </form>
                  <?php endif; ?>
                  <?php if ($r['status'] !== 'withdrawn'): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="bid_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn" title="Withdraw on behalf of agency" onclick="return confirm('Withdraw this bid on the agency behalf?')"><i data-lucide="undo-2"></i></button>
                  </form>
                  <?php endif; ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="bid_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn danger" title="Delete permanently" onclick="return confirm('Permanently delete this bid? This cannot be undone.')"><i data-lucide="trash-2"></i></button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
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
  /* ── Tender group rows ── */
  table.dir-rows tr.tg-head{background:rgba(44,106,84,.06);border-top:2px solid rgba(44,106,84,.25);cursor:pointer}
  table.dir-rows tr.tg-head:hover{background:rgba(44,106,84,.1)}
  table.dir-rows tr.tg-head td{padding:9px 12px}
  .tg-head-inner{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
  .tg-chev{width:15px;height:15px;color:#2c6a54;flex-shrink:0;transition:transform .18s}
  tr.tg-head.collapsed .tg-chev{transform:rotate(-90deg)}
  .tg-count{background:rgba(44,106,84,.12);color:#2c6a54;border:1px solid rgba(44,106,84,.3);font-size:.68rem;font-weight:700;padding:1px 8px;border-radius:99px;white-space:nowrap}
  table.dir-rows tr.tg-bid td:first-child{border-left:3px solid rgba(44,106,84,.18)}
  @media (max-width:900px){ .tg-head-inner .amt{margin-left:0} }

  /* Grid look — vertical hairlines + sticky green header + green hover.
     Zebra is intentionally OFF here so the accordion groups stay readable. */
  @media(min-width:769px){
    table.dir-rows thead th{position:sticky;top:0;z-index:2;border-right:1px solid rgba(255,255,255,.1)}
    table.dir-rows thead th:last-child{border-right:none}
    table.dir-rows tr.tg-bid td{border-right:1px solid rgba(44,106,84,.09)}
    table.dir-rows tr.tg-bid td:last-child{border-right:none}
    table.dir-rows tr.tg-bid:hover{background:#eef7f2}
    table.dir-rows tr.tg-bid:hover td:first-child{border-left-color:#2c6a54}
    table.dir-rows .action-btn{width:24px;height:24px}
    table.dir-rows .action-btn svg{width:12px;height:12px}
  }
</style>
<script>
if (typeof lucide !== 'undefined') lucide.createIcons();

function tgToggle(tid) {
  const head = document.getElementById('tg-head-' + tid);
  const collapsed = head.classList.toggle('collapsed');
  document.querySelectorAll('.tg-bid-' + tid).forEach(r => { r.style.display = collapsed ? 'none' : ''; });
}

function tgToggleAll() {
  const heads = document.querySelectorAll('tr.tg-head');
  const anyOpen = [...heads].some(h => !h.classList.contains('collapsed'));
  heads.forEach(h => {
    const tid = h.id.replace('tg-head-', '');
    const isCollapsed = h.classList.contains('collapsed');
    if (anyOpen && !isCollapsed) tgToggle(tid);
    else if (!anyOpen && isCollapsed) tgToggle(tid);
  });
  const btn = document.getElementById('tgToggleAll');
  btn.innerHTML = anyOpen
    ? '<i data-lucide="chevrons-up-down"></i> Expand All'
    : '<i data-lucide="chevrons-down-up"></i> Collapse All';
  if (typeof lucide !== 'undefined') lucide.createIcons();
}
</script>

<!-- ╔══════════════════════════════════════════════════════════╗
     ║  BID USAGE / HISTORY — Enterprise Slide-Over Drawer     ║
     ╚══════════════════════════════════════════════════════════╝ -->
<div id="bhOverlay" class="bh-overlay" onclick="bhCloseOverlay(event)">
  <div class="bh-drawer" id="bhDrawer">

    <!-- Sticky header -->
    <div class="bh-head" id="bhHead">
      <div class="bh-head-left">
        <div class="bh-head-logo" id="bhLogo"><span id="bhLogoInit">AG</span></div>
        <div class="bh-head-info">
          <div class="bh-head-name" id="bhAgencyName">Loading…</div>
          <div class="bh-head-meta" id="bhAgencyMeta"></div>
        </div>
      </div>
      <div class="bh-head-right">
        <div class="bh-head-credits" id="bhCredits"></div>
        <button class="bh-close-btn" onclick="bhClose()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:16px;height:16px"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
      </div>
    </div>

    <!-- Loading state -->
    <div class="bh-loading" id="bhLoading">
      <div class="bh-spinner"></div>
      <span>Loading bid history…</span>
    </div>

    <!-- Main content -->
    <div class="bh-body" id="bhBody" style="display:none">

      <!-- 1. Summary Stats -->
      <div class="bh-section">
        <div class="bh-sec-title"><i data-lucide="layout-dashboard"></i> Bid Summary</div>
        <div class="bh-stat-grid" id="bhStatGrid"></div>
      </div>

      <!-- 2. Credit Analytics -->
      <div class="bh-section">
        <div class="bh-sec-title"><i data-lucide="credit-card"></i> Bid Credit Analytics</div>
        <div class="bh-credit-panel" id="bhCreditPanel"></div>
      </div>

      <!-- 3. Performance Metrics -->
      <div class="bh-section">
        <div class="bh-sec-title"><i data-lucide="target"></i> Performance Metrics</div>
        <div class="bh-perf-grid" id="bhPerfGrid"></div>
      </div>

      <!-- 4. Bid History Table -->
      <div class="bh-section">
        <div class="bh-sec-title">
          <i data-lucide="table-2"></i> Bid History
          <div class="bh-tbl-controls" style="margin-left:auto;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <div class="bh-search-wrap">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:rgba(26,20,20,.4);flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
              <input type="text" id="bhSearch" placeholder="Tender, client, ID…" oninput="bhFilter()">
            </div>
            <div class="bh-filter-pills" id="bhFilterPills">
              <button class="bh-pill bh-pill-act" data-f="all"         onclick="bhSetFilter('all',this)">All</button>
              <button class="bh-pill" data-f="submitted"   onclick="bhSetFilter('submitted',this)">Pending</button>
              <button class="bh-pill" data-f="shortlisted" onclick="bhSetFilter('shortlisted',this)">Shortlisted</button>
              <button class="bh-pill" data-f="accepted"    onclick="bhSetFilter('accepted',this)">Accepted</button>
              <button class="bh-pill" data-f="rejected"    onclick="bhSetFilter('rejected',this)">Rejected</button>
              <button class="bh-pill" data-f="withdrawn"   onclick="bhSetFilter('withdrawn',this)">Withdrawn</button>
            </div>
          </div>
        </div>
        <div class="bh-table-wrap" id="bhTableWrap">
          <table class="bh-table">
            <thead><tr>
              <th style="width:36px;text-align:center">#</th>
              <th>Bid ID</th>
              <th>Tender</th>
              <th>Client</th>
              <th>Category</th>
              <th>Bid Amount</th>
              <th style="text-align:center">Guards</th>
              <th>Submitted</th>
              <th>Bid Status</th>
              <th>Tender Status</th>
            </tr></thead>
            <tbody id="bhBidBody"></tbody>
          </table>
        </div>
        <div class="bh-pager" id="bhPager"></div>
        <div class="bh-empty-tbl" id="bhEmptyTbl" style="display:none">
          <i data-lucide="inbox"></i>
          <strong>No bids match this filter</strong>
        </div>
      </div>

      <!-- 5. Activity Timeline -->
      <div class="bh-section">
        <div class="bh-sec-title"><i data-lucide="activity"></i> Recent Activity Timeline</div>
        <div class="bh-timeline" id="bhTimeline"></div>
      </div>

      <!-- 6. Bid Pack Purchase History -->
      <div class="bh-section">
        <div class="bh-sec-title"><i data-lucide="receipt"></i> Bid Pack Purchase History</div>
        <div id="bhPayContent"></div>
      </div>

    </div><!-- /bh-body -->
  </div><!-- /bh-drawer -->
</div><!-- /bh-overlay -->

<style>
/* ═══ BID HISTORY DRAWER ═══════════════════════════════════════ */
.bh-overlay{
  position:fixed;inset:0;z-index:9800;
  background:rgba(10,20,18,.55);backdrop-filter:blur(4px);
  display:flex;justify-content:flex-end;
  opacity:0;pointer-events:none;
  transition:opacity .3s;
}
.bh-overlay.bh-open{opacity:1;pointer-events:auto}
.bh-drawer{
  width:min(1100px,96vw);height:100%;
  background:#FAF9F5;
  display:flex;flex-direction:column;
  transform:translateX(100%);
  transition:transform .34s cubic-bezier(.4,0,.2,1);
  box-shadow:-12px 0 48px rgba(0,0,0,.22);
  overflow:hidden;
}
.bh-overlay.bh-open .bh-drawer{transform:translateX(0)}

/* ── Header ─────────────────────────────────────────────── */
.bh-head{
  display:flex;align-items:center;justify-content:space-between;gap:16px;
  padding:16px 22px;flex-shrink:0;
  background:linear-gradient(135deg,#2c6a54 0%,#1a3f33 100%);
  border-bottom:2.5px solid #c0654a;
}
.bh-head-left{display:flex;align-items:center;gap:14px;min-width:0;flex:1}
.bh-head-logo{
  width:50px;height:50px;flex-shrink:0;border-radius:10px;
  background:rgba(255,255,255,.12);border:1.5px solid rgba(255,255,255,.22);
  display:flex;align-items:center;justify-content:center;overflow:hidden;
}
.bh-head-logo img{width:100%;height:100%;object-fit:cover}
.bh-head-logo span{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:900;color:#FFD79E}
.bh-head-info{min-width:0;flex:1}
.bh-head-name{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;
  color:#FAF9F5;letter-spacing:-.2px;
  display:flex;align-items:center;gap:8px;flex-wrap:wrap;
}
.bh-head-meta{
  font-family:'Inter',sans-serif;font-size:.74rem;color:rgba(250,249,245,.58);
  margin-top:3px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;
}
.bh-head-right{display:flex;align-items:center;gap:14px;flex-shrink:0}
.bh-head-credits{display:flex;flex-direction:column;align-items:flex-end;gap:2px}
.bh-head-credits .bh-cr-num{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:1.4rem;font-weight:900;
  color:#FFD79E;line-height:1;
}
.bh-head-credits .bh-cr-lbl{
  font-family:'Inter',sans-serif;font-size:.6rem;font-weight:600;
  color:rgba(250,249,245,.5);text-align:right;
}
.bh-plan-badge{
  display:inline-flex;align-items:center;gap:3px;padding:2px 8px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:900;
  letter-spacing:.6px;text-transform:uppercase;border-radius:4px;
}
.bh-plan-badge.premium{background:linear-gradient(135deg,#fbbf24,#d97706);color:#fff}
.bh-plan-badge.normal{background:rgba(255,255,255,.14);color:rgba(250,249,245,.8);border:1px solid rgba(255,255,255,.2)}
.bh-verified-badge{
  display:inline-flex;align-items:center;gap:3px;padding:2px 7px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.53rem;font-weight:800;
  color:#4ade80;background:rgba(74,222,128,.18);border:1px solid rgba(74,222,128,.32);
  border-radius:4px;letter-spacing:.5px;text-transform:uppercase;
}
.bh-close-btn{
  width:36px;height:36px;border:none;background:rgba(255,255,255,.1);
  border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;
  color:#FAF9F5;transition:all .15s;flex-shrink:0;
}
.bh-close-btn:hover{background:rgba(192,101,74,.5)}

/* ── Loading ─────────────────────────────────────────────── */
.bh-loading{
  flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px;
  color:rgba(26,20,20,.5);font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:600;
}
.bh-spinner{
  width:38px;height:38px;border:3px solid rgba(44,106,84,.15);
  border-top-color:#2c6a54;border-radius:50%;
  animation:bhSpin .7s linear infinite;
}
@keyframes bhSpin{to{transform:rotate(360deg)}}

/* ── Body & Sections ─────────────────────────────────────── */
.bh-body{flex:1;overflow-y:auto;background:#F4F3EF}
.bh-section{background:#fff;border-bottom:1px solid rgba(0,0,0,.07);margin-bottom:8px}
.bh-section:last-child{margin-bottom:0;border-bottom:none}
.bh-sec-title{
  display:flex;align-items:center;gap:8px;flex-wrap:wrap;
  padding:12px 20px 11px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;
  letter-spacing:1.2px;text-transform:uppercase;color:rgba(26,20,20,.55);
  border-bottom:1px solid rgba(0,0,0,.07);
  background:linear-gradient(180deg,rgba(44,106,84,.05),rgba(44,106,84,.01));
}
.bh-sec-title i{width:14px;height:14px;color:#c0654a;flex-shrink:0}

/* ── Stat Grid ───────────────────────────────────────────── */
.bh-stat-grid{
  display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));
  gap:1px;background:rgba(0,0,0,.07);
}
.bh-stat-card{
  padding:14px 16px;background:#fff;
  display:flex;flex-direction:column;gap:5px;
  transition:background .15s;cursor:default;
}
.bh-stat-card:hover{background:rgba(44,106,84,.03)}
.bh-sc-ico{
  width:30px;height:30px;border-radius:8px;
  background:rgba(44,106,84,.08);
  display:flex;align-items:center;justify-content:center;
}
.bh-sc-ico i{width:14px;height:14px;color:#2c6a54}
.bh-sc-ico.coral{background:rgba(192,101,74,.09)} .bh-sc-ico.coral i{color:#c0654a}
.bh-sc-ico.gold{background:rgba(251,191,36,.12)}  .bh-sc-ico.gold i{color:#d97706}
.bh-sc-ico.red{background:rgba(220,38,38,.08)}    .bh-sc-ico.red i{color:#dc2626}
.bh-sc-ico.blue{background:rgba(59,130,246,.08)}  .bh-sc-ico.blue i{color:#3b82f6}
.bh-sc-ico.teal{background:rgba(20,184,166,.08)}  .bh-sc-ico.teal i{color:#0d9488}
.bh-sc-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;color:rgba(26,20,20,.46)}
.bh-sc-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.12rem;font-weight:900;color:#1a1414;letter-spacing:-.3px;line-height:1.1}
.bh-sc-val.vgreen{color:#2c6a54} .bh-sc-val.vcoral{color:#c0654a}
.bh-sc-val.vred{color:#dc2626}   .bh-sc-val.vgold{color:#d97706}

/* ── Credit Analytics ────────────────────────────────────── */
.bh-credit-panel{padding:18px 22px 20px}
.bh-prog-item{margin-bottom:14px}
.bh-prog-item:last-child{margin-bottom:0}
.bh-prog-label{
  display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:700;color:#1a1414;
}
.bh-prog-label span{font-size:.68rem;color:rgba(26,20,20,.5);font-weight:600}
.bh-prog-track{height:11px;background:rgba(0,0,0,.08);border-radius:999px;overflow:hidden}
.bh-prog-fill{height:100%;border-radius:999px;transition:width .7s cubic-bezier(.4,0,.2,1)}
.bh-prog-fill.green{background:linear-gradient(90deg,#2c6a54,#4ea888)}
.bh-prog-fill.coral{background:linear-gradient(90deg,#c0654a,#e07a5f)}
.bh-credit-summary{
  display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:18px;
}
.bh-cr-box{
  padding:14px 16px;border-radius:8px;border:1px solid;text-align:center;
  transition:transform .15s;
}
.bh-cr-box:hover{transform:translateY(-2px)}
.bh-cr-box.bought{background:rgba(44,106,84,.05);border-color:rgba(44,106,84,.18)}
.bh-cr-box.used{background:rgba(192,101,74,.05);border-color:rgba(192,101,74,.18)}
.bh-cr-box.left{background:rgba(5,150,105,.05);border-color:rgba(5,150,105,.2)}
.bh-cr-box-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.5rem;font-weight:900;letter-spacing:-.4px;line-height:1}
.bh-cr-box.bought .bh-cr-box-num{color:#2c6a54}
.bh-cr-box.used   .bh-cr-box-num{color:#c0654a}
.bh-cr-box.left   .bh-cr-box-num{color:#059669}
.bh-cr-box-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.57rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:rgba(26,20,20,.5);margin-top:5px}

/* ── Performance Metrics ─────────────────────────────────── */
.bh-perf-grid{
  display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));
  gap:1px;background:rgba(0,0,0,.07);
}
.bh-perf-card{
  padding:16px 18px;background:#fff;
  display:flex;flex-direction:column;align-items:center;text-align:center;gap:6px;
  transition:background .15s;
}
.bh-perf-card:hover{background:rgba(44,106,84,.03)}
.bh-perf-val{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:1.55rem;font-weight:900;
  letter-spacing:-.5px;line-height:1;color:#1a1414;
}
.bh-perf-val.pgreen{color:#2c6a54} .bh-perf-val.pcoral{color:#c0654a}
.bh-perf-val.pgold{color:#d97706}  .bh-perf-val.pred{color:#dc2626}
.bh-perf-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.57rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:rgba(26,20,20,.48)}
.bh-perf-bar{width:56px;height:5px;background:rgba(0,0,0,.1);border-radius:999px;overflow:hidden;margin-top:2px}
.bh-perf-bar-fill{height:100%;border-radius:999px;transition:width .7s cubic-bezier(.4,0,.2,1)}

/* ── Table ───────────────────────────────────────────────── */
.bh-search-wrap{
  display:flex;align-items:center;gap:7px;padding:5px 10px;
  background:#FAF9F5;border:1px solid rgba(44,106,84,.2);border-radius:6px;
  min-width:190px;transition:border-color .15s;
}
.bh-search-wrap:focus-within{border-color:#2c6a54;background:#fff;box-shadow:0 0 0 2px rgba(44,106,84,.1)}
.bh-search-wrap input{flex:1;border:none;background:transparent;outline:none;font-family:'Inter',sans-serif;font-size:.8rem;color:#1a1414}
.bh-filter-pills{display:flex;gap:3px;flex-wrap:wrap}
.bh-pill{
  padding:4px 10px;border-radius:999px;border:1px solid rgba(44,106,84,.16);
  background:transparent;cursor:pointer;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;
  letter-spacing:.5px;text-transform:uppercase;color:rgba(26,20,20,.5);
  transition:all .14s;white-space:nowrap;
}
.bh-pill:hover{background:rgba(44,106,84,.07);color:#2c6a54;border-color:rgba(44,106,84,.3)}
.bh-pill.bh-pill-act{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
.bh-table-wrap{overflow-x:auto;max-height:440px;overflow-y:auto}
.bh-table{width:100%;border-collapse:collapse;font-family:'Inter',sans-serif;font-size:.79rem;min-width:860px}
.bh-table thead th{
  padding:9px 12px;position:sticky;top:0;z-index:2;
  background:linear-gradient(180deg,#f0f7f4,#e8f3ee);
  border-bottom:2px solid rgba(44,106,84,.15);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:800;
  letter-spacing:.7px;text-transform:uppercase;color:rgba(26,20,20,.55);
  text-align:left;white-space:nowrap;
}
.bh-table tbody tr{border-bottom:1px solid rgba(0,0,0,.05);transition:background .12s}
.bh-table tbody tr:hover{background:rgba(44,106,84,.03)}
.bh-table td{padding:9px 12px;vertical-align:middle}
.bh-pid{
  font-family:'Inter',monospace;font-size:.64rem;color:#c0654a;
  background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.22);
  padding:2px 5px;display:inline-block;text-transform:uppercase;
}
.bh-t-name{font-weight:700;color:#1a1414;display:block;max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.bh-t-sub{font-size:.7rem;color:rgba(26,20,20,.45);margin-top:1px}
.bh-amt{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#2c6a54}
.bh-sbadge{
  display:inline-flex;align-items:center;padding:2px 7px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;
  letter-spacing:.5px;text-transform:uppercase;border-radius:4px;border:1px solid;white-space:nowrap;
}
.bh-sbadge.submitted{background:rgba(192,101,74,.12);color:#c0654a;border-color:rgba(192,101,74,.3)}
.bh-sbadge.shortlisted{background:rgba(217,119,6,.1);color:#d97706;border-color:rgba(217,119,6,.3)}
.bh-sbadge.accepted{background:rgba(5,150,105,.1);color:#059669;border-color:rgba(5,150,105,.3)}
.bh-sbadge.rejected{background:rgba(220,38,38,.08);color:#dc2626;border-color:rgba(220,38,38,.25)}
.bh-sbadge.withdrawn{background:rgba(107,107,107,.1);color:#6b7280;border-color:rgba(107,107,107,.2)}
.bh-sbadge.live{background:rgba(5,150,105,.1);color:#059669;border-color:rgba(5,150,105,.3)}
.bh-sbadge.closed,.bh-sbadge.accepted.tender{background:rgba(44,106,84,.1);color:#2c6a54;border-color:rgba(44,106,84,.25)}
.bh-sbadge.pending{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.25)}

/* Pagination */
.bh-pager{display:flex;align-items:center;justify-content:center;gap:4px;padding:10px 16px;background:#FAF9F5;border-top:1px solid rgba(0,0,0,.06);flex-wrap:wrap}
.bh-pg-btn{min-width:30px;height:30px;padding:0 6px;border:1px solid rgba(44,106,84,.18);background:#fff;color:rgba(26,20,20,.6);border-radius:5px;cursor:pointer;font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;transition:all .14s}
.bh-pg-btn:hover:not(:disabled){background:rgba(44,106,84,.08);color:#2c6a54;border-color:#2c6a54}
.bh-pg-btn.act{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
.bh-pg-btn:disabled{opacity:.35;cursor:default}
.bh-pg-dots{font-size:.8rem;color:rgba(26,20,20,.4);padding:0 3px}

/* Empty table */
.bh-empty-tbl{padding:28px;text-align:center;color:rgba(26,20,20,.45);display:flex;flex-direction:column;align-items:center;gap:8px}
.bh-empty-tbl i{width:28px;height:28px;color:rgba(192,101,74,.4)}
.bh-empty-tbl strong{font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;color:#1a1414}

/* ── Activity Timeline ───────────────────────────────────── */
.bh-timeline{padding:16px 22px 22px}
.bh-tl-item{display:flex;gap:12px}
.bh-tl-item:last-child .bh-tl-line{display:none}
.bh-tl-left{display:flex;flex-direction:column;align-items:center;width:28px;flex-shrink:0}
.bh-tl-dot{
  width:28px;height:28px;border-radius:50%;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  font-size:.75rem;border:2px solid;
}
.bh-tl-dot.submitted{background:rgba(192,101,74,.1);border-color:#c0654a;color:#c0654a}
.bh-tl-dot.accepted{background:rgba(5,150,105,.1);border-color:#059669;color:#059669}
.bh-tl-dot.rejected{background:rgba(220,38,38,.08);border-color:#dc2626;color:#dc2626}
.bh-tl-dot.shortlisted{background:rgba(217,119,6,.1);border-color:#d97706;color:#d97706}
.bh-tl-dot.withdrawn{background:rgba(107,107,107,.1);border-color:#6b7280;color:#6b7280}
.bh-tl-line{flex:1;width:2px;background:rgba(0,0,0,.08);margin:3px 0;min-height:24px}
.bh-tl-content{padding:3px 0 22px;flex:1;min-width:0}
.bh-tl-evt{font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:800;color:#1a1414}
.bh-tl-tender{font-family:'Inter',sans-serif;font-size:.74rem;color:#2c6a54;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:340px;margin-top:2px}
.bh-tl-time{font-family:'Inter',sans-serif;font-size:.67rem;color:rgba(26,20,20,.42);margin-top:3px}
.bh-tl-empty{text-align:center;padding:24px;color:rgba(26,20,20,.4);font-size:.82rem;font-family:'Plus Jakarta Sans',sans-serif;font-weight:600}

/* ── Payment History ─────────────────────────────────────── */
.bh-pay-empty{padding:24px;text-align:center;color:rgba(26,20,20,.4);font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:600}
.bh-pay-wrap{overflow-x:auto}

/* ── Mobile ──────────────────────────────────────────────── */
@media(max-width:700px){
  .bh-drawer{width:100vw}
  .bh-head{padding:12px 14px;gap:10px}
  .bh-head-logo{width:40px;height:40px}
  .bh-head-name{font-size:.9rem}
  .bh-stat-grid{grid-template-columns:repeat(2,1fr)}
  .bh-perf-grid{grid-template-columns:repeat(2,1fr)}
  .bh-credit-summary{gap:8px}
  .bh-sec-title{flex-direction:column;align-items:flex-start}
  .bh-tbl-controls{margin-left:0 !important;width:100%}
  .bh-search-wrap{width:100%;min-width:0;flex:1}
  .bh-filter-pills{width:100%;order:-1}
}
@media(max-width:440px){
  .bh-credit-summary{grid-template-columns:1fr}
  .bh-stat-grid{grid-template-columns:repeat(2,1fr)}
}
</style>

<script>
(function(){
'use strict';

var BH_PER = 20;
var _s = {data:null,filter:'all',query:'',page:1};

/* ── helpers ─────────────────────────────────────────────── */
function he(s){ return String(s??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function fmtM(n){ return '₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:0}); }
function fmtD(s){
  if(!s) return '—';
  var d=new Date((s+'').replace(' ','T'));
  return isNaN(d)?s:d.toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'});
}
function fmtT(s){
  if(!s) return '';
  var d=new Date((s+'').replace(' ','T'));
  return isNaN(d)?'':d.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'});
}
function ucf(s){ return s?(s[0].toUpperCase()+s.slice(1)):s; }
function pct(n,tot){ return tot>0?Math.round(n/tot*100):0; }
function initials(s){ var w=(s||'').trim().split(/\s+/);return(w.length>=2?w[0][0]+w[1][0]:(s||'AG').substring(0,2)).toUpperCase(); }
function sLabel(s){ return ({submitted:'Pending',shortlisted:'Shortlisted',accepted:'Accepted',rejected:'Rejected',withdrawn:'Withdrawn'})[s]||ucf(s); }

/* ── open ────────────────────────────────────────────────── */
window.bhOpen = function(pid){
  var ov = document.getElementById('bhOverlay');
  ov.classList.add('bh-open');
  document.body.style.overflow = 'hidden';
  document.getElementById('bhLoading').style.display = 'flex';
  document.getElementById('bhBody').style.display    = 'none';
  document.getElementById('bhAgencyName').textContent = 'Loading…';
  document.getElementById('bhAgencyMeta').innerHTML   = '';
  document.getElementById('bhCredits').innerHTML      = '';
  _s = {data:null,filter:'all',query:'',page:1};

  fetch('?action=bid_history&agency_pid='+encodeURIComponent(pid))
    .then(function(r){return r.json();})
    .then(function(d){
      if(d.error){alert('Error: '+d.error);bhClose();return;}
      _s.data = d;
      bhRender(d);
    })
    .catch(function(e){alert('Failed to load: '+e.message);bhClose();});
};

/* ── close ───────────────────────────────────────────────── */
window.bhClose = function(){
  document.getElementById('bhOverlay').classList.remove('bh-open');
  document.body.style.overflow = '';
};
window.bhCloseOverlay = function(e){
  if(e.target === document.getElementById('bhOverlay')) bhClose();
};

/* ── render full drawer ──────────────────────────────────── */
function bhRender(d){
  var ag=d.agency, st=d.stats;
  var isPrem=ag.plan==='premium';

  /* header */
  var logo=document.getElementById('bhLogo');
  if(ag.logo_path){logo.innerHTML='<img src="<?= APP_URL ?>/'+he(ag.logo_path)+'" alt="">';}
  else{logo.innerHTML='<span>'+he(initials(ag.name))+'</span>';}

  document.getElementById('bhAgencyName').innerHTML=
    he(ag.name)+
    ' <span class="bh-plan-badge '+(isPrem?'premium':'normal')+'">'+(isPrem?'★ Premium':'Standard')+'</span>'+
    (ag.license_no?' <span class="bh-verified-badge">✓ PSARA</span>':'');
  document.getElementById('bhAgencyMeta').innerHTML=
    '<span>'+he(ag.pid||'—')+'</span>'+
    (ag.city?'<span>'+he(ag.city)+'</span>':'')+
    (ag.joined?'<span>Joined '+fmtD(ag.joined)+'</span>':'');
  document.getElementById('bhCredits').innerHTML=
    '<div class="bh-cr-num">'+he(ag.bid_credits)+'</div>'+
    '<div class="bh-cr-lbl">bid credits<br>available</div>';

  /* stats grid */
  var cards=[
    {ico:'gavel',        clr:'',     lbl:'Total Bids',        val:st.tot,           vcl:''},
    {ico:'send',         clr:'coral',lbl:'Pending',           val:st.sub,           vcl:'vcoral'},
    {ico:'list',         clr:'gold', lbl:'Shortlisted',       val:st.shl,           vcl:'vgold'},
    {ico:'check-circle', clr:'teal', lbl:'Accepted',          val:st.acc,           vcl:'vgreen'},
    {ico:'x-circle',     clr:'red',  lbl:'Rejected',          val:st.rej,           vcl:'vred'},
    {ico:'undo-2',       clr:'blue', lbl:'Withdrawn',         val:st.wdr,           vcl:''},
    {ico:'coins',        clr:'teal', lbl:'Credits Purchased', val:st.cBought,       vcl:'vgreen'},
    {ico:'zap',          clr:'coral',lbl:'Credits Used',      val:st.cUsed,         vcl:'vcoral'},
    {ico:'battery-charging',clr:'', lbl:'Credits Remaining', val:st.cLeft,         vcl:'vgreen'},
    {ico:'indian-rupee', clr:'gold', lbl:'Avg Bid Value',     val:fmtM(st.avgBid),  vcl:'vgold'},
    {ico:'trending-up',  clr:'',    lbl:'Total Bid Value',    val:fmtM(st.totalV),  vcl:''},
    {ico:'percent',      clr:'teal', lbl:'Win Rate',          val:st.tot>0?pct(st.acc,st.tot)+'%':'—', vcl:pct(st.acc,st.tot)>=40?'vgreen':'vcoral'},
  ];
  document.getElementById('bhStatGrid').innerHTML=cards.map(function(c){
    return '<div class="bh-stat-card">'+
      '<div class="bh-sc-ico '+c.clr+'"><i data-lucide="'+c.ico+'"></i></div>'+
      '<div class="bh-sc-lbl">'+c.lbl+'</div>'+
      '<div class="bh-sc-val '+c.vcl+'">'+he(c.val)+'</div>'+
    '</div>';
  }).join('');

  /* credit analytics */
  var total  = Math.max(st.cUsed+st.cLeft, 1);
  var usedP  = Math.min(pct(st.cUsed, total), 100);
  var leftP  = Math.min(pct(st.cLeft, total), 100);
  document.getElementById('bhCreditPanel').innerHTML=
    '<div class="bh-prog-item">'+
      '<div class="bh-prog-label">Credits Used <span>'+st.cUsed+' / '+total+'</span></div>'+
      '<div class="bh-prog-track"><div class="bh-prog-fill coral" style="width:'+usedP+'%"></div></div>'+
    '</div>'+
    '<div class="bh-prog-item">'+
      '<div class="bh-prog-label">Credits Remaining <span>'+st.cLeft+' available</span></div>'+
      '<div class="bh-prog-track"><div class="bh-prog-fill green" style="width:'+leftP+'%"></div></div>'+
    '</div>'+
    '<div class="bh-credit-summary">'+
      '<div class="bh-cr-box bought"><div class="bh-cr-box-num">'+st.cBought+'</div><div class="bh-cr-box-lbl">Purchased</div></div>'+
      '<div class="bh-cr-box used"><div class="bh-cr-box-num">'+st.cUsed+'</div><div class="bh-cr-box-lbl">Used</div></div>'+
      '<div class="bh-cr-box left"><div class="bh-cr-box-num">'+st.cLeft+'</div><div class="bh-cr-box-lbl">Remaining</div></div>'+
    '</div>';

  /* performance */
  var tot=st.tot;
  var winR=pct(st.acc,tot), rejR=pct(st.rej,tot), shlR=pct(st.shl,tot);
  var perfs=[
    {lbl:'Win Rate',      val:tot?winR+'%':'—',        cl:winR>=40?'pgreen':'pcoral', bar:winR},
    {lbl:'Acceptance Rate',val:tot?winR+'%':'—',        cl:'pgreen', bar:winR},
    {lbl:'Rejection Rate', val:tot?rejR+'%':'—',        cl:'pred',   bar:rejR},
    {lbl:'Shortlist Rate', val:tot?shlR+'%':'—',        cl:'pgold',  bar:shlR},
    {lbl:'Avg Quote',      val:fmtM(st.avgBid),         cl:'',       bar:null},
    {lbl:'Total Value',    val:fmtM(st.totalV),         cl:'',       bar:null},
  ];
  document.getElementById('bhPerfGrid').innerHTML=perfs.map(function(p){
    var barClr=p.cl==='pgreen'?'#2c6a54':p.cl==='pred'?'#dc2626':p.cl==='pcoral'?'#c0654a':'#d97706';
    return '<div class="bh-perf-card">'+
      '<div class="bh-perf-val '+p.cl+'">'+he(p.val)+'</div>'+
      '<div class="bh-perf-lbl">'+p.lbl+'</div>'+
      (p.bar!==null?'<div class="bh-perf-bar"><div class="bh-perf-bar-fill" style="width:'+p.bar+'%;background:'+barClr+'"></div></div>':'')+
    '</div>';
  }).join('');

  /* reset filter + render table */
  _s.filter='all'; _s.query=''; _s.page=1;
  document.querySelectorAll('#bhFilterPills .bh-pill').forEach(function(b){
    b.classList.toggle('bh-pill-act', b.dataset.f==='all');
  });
  var si=document.getElementById('bhSearch');
  if(si) si.value='';
  bhRenderTable();

  /* timeline */
  bhRenderTimeline(d.bids);

  /* payments */
  bhRenderPays(d.payments, d._creditCount||1);

  /* show body + reinit icons */
  document.getElementById('bhLoading').style.display='none';
  document.getElementById('bhBody').style.display='block';
  if(typeof lucide!=='undefined'){
    lucide.createIcons({el:document.getElementById('bhBody')});
    lucide.createIcons({el:document.getElementById('bhHead')});
  }
}

/* ── table ───────────────────────────────────────────────── */
function bhGetVis(){
  var bids=(_s.data&&_s.data.bids)||[];
  var f=_s.filter, q=(_s.query||'').toLowerCase();
  return bids.filter(function(b){
    var mf=f==='all'||b.bid_status===f;
    var mq=!q
      ||(b.tender_title||'').toLowerCase().includes(q)
      ||(b.client_name||'').toLowerCase().includes(q)
      ||(b.tender_pid||'').toLowerCase().includes(q)
      ||(b.bid_pid||'').toLowerCase().includes(q)
      ||(b.category||'').toLowerCase().includes(q);
    return mf&&mq;
  });
}

function bhRenderTable(){
  var vis=bhGetVis();
  var pages=Math.max(1,Math.ceil(vis.length/BH_PER));
  if(_s.page>pages) _s.page=pages;
  var start=(_s.page-1)*BH_PER;
  var rows=vis.slice(start,start+BH_PER);
  var html='';
  rows.forEach(function(b,i){
    var n=start+i+1;
    var ts=b.tender_status||'';
    html+='<tr>'+
      '<td style="text-align:center;color:rgba(26,20,20,.35);font-weight:700;font-size:.76rem">'+n+'</td>'+
      '<td><span class="bh-pid">'+he((b.bid_pid||'—').slice(0,12))+'</span></td>'+
      '<td><span class="bh-t-name" title="'+he(b.tender_title)+'">'+he(b.tender_title||'—')+'</span>'+
          '<div class="bh-t-sub"><span class="bh-pid" style="font-size:.56rem">'+he(b.tender_pid||'—')+'</span>'+
          (b.tender_city?' · '+he(b.tender_city):'')+
          '</div></td>'+
      '<td style="white-space:nowrap;font-size:.76rem;font-weight:600;color:#1a1414">'+he(b.client_name||'—')+'</td>'+
      '<td style="font-size:.72rem;color:rgba(26,20,20,.58)">'+he(b.category||'—')+'</td>'+
      '<td><span class="bh-amt">'+fmtM(b.quoted_price)+'</span></td>'+
      '<td style="text-align:center;font-size:.76rem">'+he(b.num_guards||0)+'</td>'+
      '<td style="white-space:nowrap">'+
        '<div style="font-size:.74rem;font-weight:700;color:#1a1414">'+fmtD(b.created_at)+'</div>'+
        '<div style="font-size:.68rem;color:rgba(26,20,20,.42)">'+fmtT(b.created_at)+'</div>'+
      '</td>'+
      '<td><span class="bh-sbadge '+he(b.bid_status||'')+'">'+he(sLabel(b.bid_status))+'</span></td>'+
      '<td><span class="bh-sbadge '+he(ts)+'">'+he(ucf(ts)||'—')+'</span></td>'+
    '</tr>';
  });
  document.getElementById('bhBidBody').innerHTML=html;
  var wrap=document.getElementById('bhTableWrap');
  var empty=document.getElementById('bhEmptyTbl');
  if(vis.length===0){ empty.style.display='flex'; wrap.style.display='none'; }
  else { empty.style.display='none'; wrap.style.display=''; }
  bhRenderPager(vis.length, pages);
}

function bhRenderPager(tot,totalPages){
  var p=document.getElementById('bhPager');
  if(!p) return;
  if(totalPages<=1){p.innerHTML='';return;}
  var cur=_s.page;
  var h='<button class="bh-pg-btn" '+(cur===1?'disabled':'')+' onclick="bhPage('+(cur-1)+')">&#8592;</button>';
  var pages=[];
  if(totalPages<=7){for(var i=1;i<=totalPages;i++)pages.push(i);}
  else{
    pages=[1];
    if(cur>3)pages.push('…');
    for(var i=Math.max(2,cur-1);i<=Math.min(totalPages-1,cur+1);i++)pages.push(i);
    if(cur<totalPages-2)pages.push('…');
    pages.push(totalPages);
  }
  pages.forEach(function(pg){
    if(pg==='…')h+='<span class="bh-pg-dots">…</span>';
    else h+='<button class="bh-pg-btn '+(pg===cur?'act':'')+'" onclick="bhPage('+pg+')">'+pg+'</button>';
  });
  h+='<button class="bh-pg-btn" '+(cur===totalPages?'disabled':'')+' onclick="bhPage('+(cur+1)+')">&#8594;</button>';
  p.innerHTML=h;
}

window.bhPage=function(pg){_s.page=pg;bhRenderTable();};
window.bhSetFilter=function(f,btn){
  _s.filter=f;_s.page=1;
  document.querySelectorAll('#bhFilterPills .bh-pill').forEach(function(b){b.classList.toggle('bh-pill-act',b===btn);});
  bhRenderTable();
};
window.bhFilter=function(){
  _s.query=(document.getElementById('bhSearch')||{}).value||'';
  _s.page=1;
  bhRenderTable();
};

/* ── timeline ────────────────────────────────────────────── */
function bhRenderTimeline(bids){
  var el=document.getElementById('bhTimeline');
  if(!el)return;
  if(!bids||!bids.length){el.innerHTML='<div class="bh-tl-empty">No activity recorded yet.</div>';return;}
  var icons={submitted:'📤',shortlisted:'⭐',accepted:'🏆',rejected:'✕',withdrawn:'↩'};
  var evts={submitted:'Bid Submitted',shortlisted:'Bid Shortlisted',accepted:'Bid Accepted — Winner!',rejected:'Bid Rejected',withdrawn:'Bid Withdrawn'};
  el.innerHTML=bids.slice(0,15).map(function(b){
    return '<div class="bh-tl-item">'+
      '<div class="bh-tl-left">'+
        '<div class="bh-tl-dot '+he(b.bid_status||'')+'">'+(icons[b.bid_status]||'•')+'</div>'+
        '<div class="bh-tl-line"></div>'+
      '</div>'+
      '<div class="bh-tl-content">'+
        '<div class="bh-tl-evt">'+he(evts[b.bid_status]||ucf(b.bid_status))+'</div>'+
        '<div class="bh-tl-tender">'+he(b.tender_title||'—')+'</div>'+
        '<div class="bh-tl-time">'+fmtD(b.created_at)+' · '+fmtT(b.created_at)+'</div>'+
      '</div>'+
    '</div>';
  }).join('');
}

/* ── payments ────────────────────────────────────────────── */
function bhRenderPays(pays, creditPer){
  var el=document.getElementById('bhPayContent');
  if(!el)return;
  if(!pays||!pays.length){el.innerHTML='<div class="bh-pay-empty">No bid pack purchases recorded for this agency.</div>';return;}
  var h='<div class="bh-pay-wrap"><table class="bh-table" style="min-width:580px">'+
    '<thead><tr><th style="width:36px;text-align:center">#</th><th>Purchase Date</th>'+
    '<th style="text-align:center">Credits</th><th>Amount</th><th>Method</th>'+
    '<th>Reference</th><th>Status</th></tr></thead><tbody>';
  pays.forEach(function(p,i){
    var sc=p.status==='confirmed'?'accepted':p.status==='rejected'?'rejected':'submitted';
    h+='<tr>'+
      '<td style="text-align:center;color:rgba(26,20,20,.35);font-size:.76rem">'+(i+1)+'</td>'+
      '<td><div style="font-size:.76rem;font-weight:700;color:#1a1414">'+fmtD(p.created_at)+'</div>'+
          (p.confirmed_at?'<div style="font-size:.68rem;color:rgba(26,20,20,.4)">Confirmed '+fmtD(p.confirmed_at)+'</div>':'')+
      '</td>'+
      '<td style="text-align:center"><span style="font-family:\'Plus Jakarta Sans\',sans-serif;font-size:.95rem;font-weight:900;color:#2c6a54">+'+he(creditPer)+'</span></td>'+
      '<td><span class="bh-amt">'+fmtM(p.amount)+'</span></td>'+
      '<td style="font-size:.74rem;text-transform:uppercase;font-weight:600;color:rgba(26,20,20,.6)">'+he(p.method||'—')+'</td>'+
      '<td style="font-size:.7rem;color:rgba(26,20,20,.45);font-family:\'Inter\',monospace">'+he(p.reference||'—')+'</td>'+
      '<td><span class="bh-sbadge '+sc+'">'+he(ucf(p.status))+'</span></td>'+
    '</tr>';
  });
  el.innerHTML=h+'</tbody></table></div>';
}

/* keyboard close */
document.addEventListener('keydown',function(e){ if(e.key==='Escape') bhClose(); });

})();
</script>

</body>
</html>

