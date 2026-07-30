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
    $qty    = (int)($_POST['qty'] ?? 0);
    if ($id > 0) {
        if ($action === 'add_tender_credit' && $qty > 0) {
            $db->prepare("UPDATE users SET tender_credits = COALESCE(tender_credits,0) + ? WHERE id = ? AND role='client'")->execute([$qty, $id]);
            setFlash('success', "Added {$qty} tender credit(s) to client.");
        } elseif ($action === 'deduct_tender_credit' && $qty > 0) {
            $db->prepare("UPDATE users SET tender_credits = GREATEST(0, COALESCE(tender_credits,0) - ?) WHERE id = ? AND role='client'")->execute([$qty, $id]);
            setFlash('success', "Deducted {$qty} tender credit(s).");
        } elseif ($action === 'reset_tender_credit') {
            $db->prepare("UPDATE users SET tender_credits = 0 WHERE id = ? AND role='client'")->execute([$id]);
            setFlash('success', 'Tender credits reset to 0.');
        } elseif ($action === 'add_bid_credit' && $qty > 0) {
            $db->prepare("UPDATE users SET bid_credits = COALESCE(bid_credits,0) + ? WHERE id = ? AND role='agency'")->execute([$qty, $id]);
            setFlash('success', "Added {$qty} bid credit(s) to agency.");
        } elseif ($action === 'deduct_bid_credit' && $qty > 0) {
            $db->prepare("UPDATE users SET bid_credits = GREATEST(0, COALESCE(bid_credits,0) - ?) WHERE id = ? AND role='agency'")->execute([$qty, $id]);
            setFlash('success', "Deducted {$qty} bid credit(s).");
        } elseif ($action === 'reset_bid_credit') {
            $db->prepare("UPDATE users SET bid_credits = 0 WHERE id = ? AND role='agency'")->execute([$id]);
            setFlash('success', 'Bid credits reset to 0.');
        } elseif ($action === 'grant_pack') {
            /* ₹<PRICE> = <COUNT> bids pack to agency OR 1 tender credit (₹<OVERAGE>) to client */
            $role = trim((string)($_POST['role'] ?? ''));
            if ($role === 'agency') {
                $db->prepare("UPDATE users SET bid_credits = COALESCE(bid_credits,0) + ? WHERE id = ? AND role='agency'")->execute([AGENCY_BID_CREDIT_COUNT, $id]);
                setFlash('success', 'Granted ' . AGENCY_BID_CREDIT_COUNT . '-bid pack (₹' . number_format(AGENCY_BID_CREDIT_PRICE) . ' received).');
            } elseif ($role === 'client') {
                $db->prepare("UPDATE users SET tender_credits = COALESCE(tender_credits,0) + 1 WHERE id = ? AND role='client'")->execute([$id]);
                setFlash('success', 'Granted 1 tender credit (₹' . number_format(CLIENT_OVERAGE_FEE) . ' received).');
            }
        }
    }
    redirect('admin/credits.php' . (!empty($_POST['back_qs']) ? '?' . $_POST['back_qs'] : ''));
}

$flash = getFlash();

$q      = trim((string)($_GET['q']    ?? ''));
$onlyCr = ($_GET['only'] ?? '') === 'with_credits';
$sort   = $_GET['sort'] ?? 'credits_desc';

// Bid Credits page is agency-only — clients post tenders free, no credits flow for them.
$where = ["u.role = 'agency'"]; $params = [];
if ($q) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ? OR u.public_id LIKE ?)";
    array_push($params, "%$q%","%$q%","%$q%");
}
if ($onlyCr) { $where[] = "COALESCE(u.bid_credits,0) > 0"; }

$orderMap = [
    'credits_desc' => 'COALESCE(u.bid_credits,0) DESC, u.created_at DESC',
    'credits_asc'  => 'COALESCE(u.bid_credits,0) ASC',
    'name_asc'     => 'u.name ASC',
    'created_desc' => 'u.created_at DESC',
];
$orderBy = $orderMap[$sort] ?? $orderMap['credits_desc'];
$whereStr = 'WHERE ' . implode(' AND ', $where);

$stmt = $db->prepare(
    "SELECT u.id, u.public_id, u.name, u.email, u.role, u.plan_type, u.created_at,
            COALESCE(u.tender_credits,0) AS tender_credits,
            COALESCE(u.bid_credits,0) AS bid_credits,
            c.company_name, a.agency_name
     FROM users u
     LEFT JOIN clients c ON c.user_id = u.id
     LEFT JOIN agencies a ON a.user_id = u.id
     $whereStr
     ORDER BY $orderBy
     LIMIT 200"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totals = $db->query(
    "SELECT
        COUNT(*) AS total_agencies,
        SUM(COALESCE(bid_credits,0)) AS bid_total,
        SUM(CASE WHEN COALESCE(bid_credits,0)>0 THEN 1 ELSE 0 END) AS agencies_with_credits
     FROM users WHERE role='agency'"
)->fetch();

$anyFilter = $q || $onlyCr || $sort !== 'credits_desc';
$activeNav = 'credits';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Credits Management — Admin · GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<?php require_once __DIR__ . '/includes/directory_css.php'; ?>
<style>
  .cr-info{display:block;margin-bottom:16px}
  .cr-info-card{background:#fff;border:1px solid rgba(26,20,20,.1);border-left:3px solid #c0654a;padding:14px 18px;position:relative}
  .cr-info-card.deprecated{border-left-color:rgba(26,20,20,.3);background:rgba(26,20,20,.02)}
  .cr-info-tag{position:absolute;top:10px;right:14px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:1.1px;text-transform:uppercase;padding:3px 8px;border-radius:4px}
  .cr-info-tag.active{background:#c0654a;color:#FFD79E;border:1px solid #8a3d27}
  .cr-info-tag.legacy{background:rgba(26,20,20,.08);color:rgba(26,20,20,.55);border:1px solid rgba(26,20,20,.18)}
  .cr-info-head{display:flex;align-items:center;gap:10px;margin-bottom:8px}
  .cr-info-head svg{width:15px;height:15px;color:#c0654a}
  .cr-info-card.deprecated .cr-info-head svg{color:rgba(26,20,20,.4)}
  .cr-info-head strong{font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:900;letter-spacing:1px;text-transform:uppercase;color:#1a1414}
  .cr-info-card p{font-family:'Inter',sans-serif;font-size:.82rem;color:rgba(26,20,20,.7);margin:0;line-height:1.55}
  .cr-info-card strong.price{font-family:'Plus Jakarta Sans',sans-serif;color:#c0654a;font-weight:900}
  .cr-info-card.deprecated p{color:rgba(26,20,20,.5)}
  .cr-credit-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.28);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;letter-spacing:.3px;border-radius:4px;white-space:nowrap}
  .cr-credit-pill.coral{background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.3);color:#c0654a}
  .cr-credit-pill.zero{background:rgba(26,20,20,.05);border-color:rgba(26,20,20,.15);color:rgba(26,20,20,.55)}
</style>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <div class="dir-wrap">

      <?php dirTopbar('Bid Credits', 'Grant ₹' . number_format(AGENCY_BID_CREDIT_PRICE) . ' bid credits to agencies after UPI payment confirmation',
        '<span class="dir-count"><i data-lucide="database" style="width:11px;height:11px"></i> ' . count($rows) . ' users</span>'); ?>

      <div class="dir-body">

      <?php if ($flash): ?>
      <div style="padding:10px 14px;margin-bottom:14px;background:rgba(44,106,84,.06);border:1px solid rgba(44,106,84,.25);border-left:3px solid #2c6a54;color:#1a1414;font-family:'Inter',sans-serif;font-size:.86rem;font-weight:600">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <?php
        $tabCounts = $db->query(
          "SELECT
             COUNT(*) AS total,
             SUM(CASE WHEN COALESCE(bid_credits,0)>0 THEN 1 ELSE 0 END) AS with_credits
           FROM users WHERE role='agency'"
        )->fetch();
        $activeTab = $onlyCr ? 'with_credits' : '';
        $tabs = [
          ['key'=>'',             'label'=>'All Agencies', 'icon'=>'shield', 'count'=>(int)$tabCounts['total'],        'qs'=>['only'=>'']],
          ['key'=>'with_credits', 'label'=>'Has Credits',  'icon'=>'coins',  'count'=>(int)$tabCounts['with_credits'], 'qs'=>['only'=>'with_credits']],
        ];
      ?>
      <div class="dir-tabs">
        <?php foreach ($tabs as $t):
          $qs = array_merge($_GET, $t['qs']);
          $url = APP_URL . '/admin/credits.php?' . http_build_query($qs);
          $active = ($t['key'] === $activeTab) ? ' active' : '';
        ?>
          <a href="<?= e($url) ?>" class="dir-tab<?= $active ?>"><i data-lucide="<?= e($t['icon']) ?>"></i><?= e($t['label']) ?><span class="dir-tab-count"><?= (int)$t['count'] ?></span></a>
        <?php endforeach; ?>
      </div>

      <!-- Quick reference card -->
      <div class="cr-info">
        <div class="cr-info-card">
          <span class="cr-info-tag active">Active Flow</span>
          <div class="cr-info-head"><i data-lucide="shield"></i><strong>Agency · Bid Credits</strong></div>
          <p>Agency hits the free <?= NORMAL_BID_LIMIT ?>-bid monthly limit, buys a credit at <strong class="price">₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?> per bid</strong> via UPI. Once payment lands, click <strong>Grant Pack</strong> on the row to add <strong><?= AGENCY_BID_CREDIT_COUNT ?></strong> bid credit instantly. Clients post tenders free — they don't use this page.</p>
        </div>
      </div>

      <div class="dir-stat-row">
        <div class="dir-stat"><strong><?= (int)$totals['total_agencies'] ?></strong><span>Total Agencies</span></div>
        <div class="dir-stat coral"><strong><?= (int)$totals['bid_total'] ?></strong><span>Total Bid Credits Granted</span></div>
        <div class="dir-stat ink"><strong><?= (int)$totals['agencies_with_credits'] ?></strong><span>Agencies w/ Credits</span></div>
      </div>

      <form class="dir-filters" method="GET">
        <div class="dir-search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" name="q" placeholder="Search agency name, email, public ID…" value="<?= e($q) ?>">
        </div>
        <select name="only">
          <option value="">All Agencies</option>
          <option value="with_credits"<?= $onlyCr?' selected':'' ?>>With Credits Only</option>
        </select>
        <select name="sort">
          <option value="credits_desc" <?= $sort==='credits_desc'?'selected':'' ?>>Most Credits First</option>
          <option value="credits_asc"  <?= $sort==='credits_asc' ?'selected':'' ?>>Fewest Credits First</option>
          <option value="name_asc"     <?= $sort==='name_asc'    ?'selected':'' ?>>Name A–Z</option>
          <option value="created_desc" <?= $sort==='created_desc'?'selected':'' ?>>Newest Agencies</option>
        </select>
        <button type="submit" class="dir-btn"><i data-lucide="filter"></i> Apply</button>
        <?php if ($anyFilter): ?><a href="<?= APP_URL ?>/admin/credits.php" class="dir-btn clear"><i data-lucide="x"></i></a><?php endif; ?>
      </form>

      <div class="dir-table">
        <?php if (!$rows): ?>
          <div class="dir-empty"><i data-lucide="coins"></i><h3>No agencies match your filters</h3></div>
        <?php else: ?>
        <div class="dir-table-scroll">
        <table class="dir-rows grid">
          <thead><tr>
            <th>Agency</th>
            <th>ID</th>
            <th>Bid Credits</th>
            <th>Quick Grant</th>
            <th>Adjust</th>
          </tr></thead>
          <tbody>
            <?php foreach ($rows as $r):
              $displayName = $r['agency_name'] ?: $r['name'];
              $profileUrl  = APP_URL . '/profile/agency.php?id=' . urlencode($r['public_id']);
            ?>
            <tr>
              <td>
                <span class="row-name"><?= e($displayName) ?></span>
                <div class="row-sub"><?= e($r['email']) ?></div>
              </td>
              <td><span class="pid"><?= e($r['public_id']) ?></span></td>
              <td>
                <span class="cr-credit-pill coral <?= (int)$r['bid_credits']>0 ? '' : 'zero' ?>"><i data-lucide="gavel" style="width:11px;height:11px"></i> <?= (int)$r['bid_credits'] ?></span>
              </td>
              <td>
                <form method="POST" style="display:inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="grant_pack">
                  <input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>">
                  <input type="hidden" name="role"    value="agency">
                  <input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                  <button type="submit" class="action-btn" style="width:auto;padding:0 10px;background:rgba(192,101,74,.12);border-color:#c0654a;color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;gap:5px" title="Grant <?= AGENCY_BID_CREDIT_COUNT ?>-bid pack (₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?> received)" onclick="return confirm('Grant <?= AGENCY_BID_CREDIT_COUNT ?> bid credit(s) to this agency?')">
                    <i data-lucide="package-plus" style="width:12px;height:12px"></i> +<?= AGENCY_BID_CREDIT_COUNT ?>
                  </button>
                </form>
              </td>
              <td style="white-space:nowrap">
                <div class="actions">
                  <button type="button" class="action-btn" style="color:#2c6a54" title="Add custom credits" onclick="const n=prompt('How many bid credits to ADD?','1');if(n&&parseInt(n)>0){document.getElementById('addF<?= (int)$r['id'] ?>').qty.value=parseInt(n);document.getElementById('addF<?= (int)$r['id'] ?>').submit();}"><i data-lucide="plus"></i></button>
                  <form id="addF<?= (int)$r['id'] ?>" method="POST" style="display:none">
                    <?= csrfField() ?><input type="hidden" name="action" value="add_bid_credit"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="qty" value="1"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                  </form>
                  <button type="button" class="action-btn" style="color:#c0654a;border-color:rgba(192,101,74,.35)" title="Deduct credits" onclick="const n=prompt('How many bid credits to DEDUCT?','1');if(n&&parseInt(n)>0){document.getElementById('subF<?= (int)$r['id'] ?>').qty.value=parseInt(n);document.getElementById('subF<?= (int)$r['id'] ?>').submit();}"><i data-lucide="minus"></i></button>
                  <form id="subF<?= (int)$r['id'] ?>" method="POST" style="display:none">
                    <?= csrfField() ?><input type="hidden" name="action" value="deduct_bid_credit"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="qty" value="1"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                  </form>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="reset_bid_credit"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back_qs" value="<?= e(http_build_query($_GET)) ?>">
                    <button type="submit" class="action-btn danger" title="Reset credits to 0" onclick="return confirm('Reset bid credits to 0?')"><i data-lucide="rotate-ccw"></i></button>
                  </form>
                  <a class="action-btn" href="<?= e($profileUrl) ?>" target="_blank" title="View agency profile"><i data-lucide="external-link"></i></a>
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

