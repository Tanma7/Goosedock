<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/commissions.php';
requireRole('admin');
$db = getDB();
$activeNav = 'deals';

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $dealId = (int)($_POST['deal_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'start_work') {
            $start = $_POST['start_date'] ?? date('Y-m-d');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) throw new RuntimeException('Invalid start date.');
            startDealWork($db, $dealId, $start, (int)currentUserId());
            setFlash('success', 'Work started — commission billing has begun.');
        } elseif ($action === 'stop_deal') {
            markDealEnded($db, $dealId, (int)currentUserId());
            setFlash('success', 'Deal marked completed — no further commissions will generate.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }
    redirect('admin/approve_deals.php');
}

// Catch up any due commissions, then list deals
generateDueCommissions($db);
$deals = $db->query(
    "SELECT d.id, d.deal_status, d.work_start_date, d.rate_pct, d.created_at,
            t.public_id AS tender_pid, t.title, t.tender_type, t.duration_months,
            b.quoted_price, b.public_id AS bid_pid,
            au.name AS agency_name, cu.name AS client_name,
            (SELECT COUNT(*) FROM commissions c WHERE c.deal_id=d.id) AS comm_count,
            (SELECT COALESCE(SUM(amount),0) FROM commissions c WHERE c.deal_id=d.id) AS comm_total
     FROM accepted_deals d
     JOIN tenders t ON t.id=d.tender_id
     JOIN bids   b ON b.id=d.bid_id
     JOIN users au ON au.id=d.agency_id
     JOIN users cu ON cu.id=d.client_id
     ORDER BY FIELD(d.deal_status,'accepted','running','ended'), d.created_at DESC"
)->fetchAll(PDO::FETCH_ASSOC);
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deal Management — Admin · GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<?php require_once __DIR__ . '/includes/directory_css.php'; ?>
<style>
  .deal-start-form{display:flex;align-items:center;gap:5px;flex-wrap:nowrap}
  .deal-start-form input[type="date"]{
    height:26px;padding:0 6px;border:1px solid rgba(44,106,84,.35);background:#FAF9F5;
    font-family:'Inter',sans-serif;font-size:.72rem;color:#1a1414;outline:none;
    flex-shrink:0;min-width:0;width:130px;
  }
  .deal-start-form input[type="date"]:focus{border-color:#2c6a54;background:#fff}
  .deal-start-btn{
    height:26px;padding:0 10px;background:#2c6a54;color:#FAF9F5;border:none;cursor:pointer;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;letter-spacing:.7px;
    text-transform:uppercase;white-space:nowrap;transition:background .15s;flex-shrink:0;
  }
  .deal-start-btn:hover{background:#1f5742}
  .deal-stop-btn{
    height:26px;padding:0 10px;background:rgba(220,38,38,.08);color:#dc2626;
    border:1px solid rgba(220,38,38,.35);cursor:pointer;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;letter-spacing:.7px;
    text-transform:uppercase;white-space:nowrap;transition:all .15s;
  }
  .deal-stop-btn:hover{background:#dc2626;color:#fff;border-color:#dc2626}
  .pill.running{background:rgba(44,106,84,.12);color:#2c6a54;border:1px solid rgba(44,106,84,.35)}
  .pill.ended{background:rgba(107,107,107,.1);color:#6b6b6b;border:1px solid rgba(107,107,107,.25)}
  .comm-cell{font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:700;color:#2c6a54}
  .comm-sub{font-size:.65rem;color:rgba(26,20,20,.5);font-weight:500;margin-top:1px}
  .type-badge{display:inline-block;padding:2px 7px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:3px}
  .type-badge.permanent{background:rgba(44,106,84,.1);color:#2c6a54;border:1px solid rgba(44,106,84,.25)}
  .type-badge.temporary{background:rgba(192,101,74,.12);color:#c0654a;border:1px solid rgba(192,101,74,.3)}
</style>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <div class="dir-wrap">

      <?php
      $totalDeals    = count($deals);
      $acceptedCount = count(array_filter($deals, fn($d) => $d['deal_status'] === 'accepted'));
      $runningCount  = count(array_filter($deals, fn($d) => $d['deal_status'] === 'running'));
      $endedCount    = count(array_filter($deals, fn($d) => $d['deal_status'] === 'ended'));
      dirTopbar(
        'Deal Management',
        $totalDeals . ' deal' . ($totalDeals !== 1 ? 's' : '') . ' · start work, stop/complete, track commissions',
        '<span class="dir-count"><i data-lucide="handshake" style="width:11px;height:11px"></i> ' . $acceptedCount . ' pending &nbsp;·&nbsp; ' . $runningCount . ' running</span>'
      );
      ?>

      <div class="dir-body">

      <?php if ($flash): ?>
      <div style="padding:10px 14px;margin-bottom:14px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.08)':'rgba(220,38,38,.08)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;color:<?= $flash['type']==='success'?'#2c6a54':'#991b1b' ?>;font-size:.86rem;font-weight:500">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <div class="dir-stat-row">
        <div class="dir-stat coral"><strong><?= $acceptedCount ?></strong><span>Awaiting Start</span></div>
        <div class="dir-stat"><strong><?= $runningCount ?></strong><span>Running</span></div>
        <div class="dir-stat ink"><strong><?= $endedCount ?></strong><span>Completed</span></div>
        <div class="dir-stat"><strong><?= $totalDeals ?></strong><span>Total Deals</span></div>
      </div>

      <div class="dir-table">
        <?php if (!$deals): ?>
          <div class="dir-empty"><i data-lucide="handshake"></i><h3>No deals yet</h3><p style="font-size:.82rem;margin:4px 0 0">Deals appear here once a client accepts a bid.</p></div>
        <?php else: ?>
        <div class="dir-table-scroll">
        <table class="dir-rows grid">
          <thead><tr>
            <th>Deal</th>
            <th>Tender</th>
            <th>Type</th>
            <th>Agency</th>
            <th>Client</th>
            <th>Contract Value</th>
            <th>Status</th>
            <th>Start Date</th>
            <th>Commissions</th>
            <th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($deals as $r): ?>
            <tr>
              <td>
                <span class="pid">#<?= (int)$r['id'] ?></span>
                <div class="dim" style="margin-top:3px;font-size:.65rem"><?= date('d M Y', strtotime($r['created_at'])) ?></div>
              </td>
              <td>
                <span class="row-name" style="font-size:.78rem"><?= e($r['title']) ?></span>
                <div class="row-sub"><span class="pid"><?= e($r['tender_pid']) ?></span></div>
              </td>
              <td>
                <?php $ttype = $r['tender_type'] ?? 'permanent'; ?>
                <span class="type-badge <?= e($ttype) ?>"><?= e(ucfirst($ttype)) ?></span>
                <?php if ($r['duration_months']): ?>
                  <div class="dim" style="margin-top:2px;font-size:.62rem"><?= (int)$r['duration_months'] ?> mo</div>
                <?php endif; ?>
              </td>
              <td>
                <span class="row-name" style="font-size:.78rem"><?= e($r['agency_name']) ?></span>
              </td>
              <td>
                <span class="row-name" style="font-size:.78rem"><?= e($r['client_name']) ?></span>
              </td>
              <td>
                <span class="amt">₹<?= number_format((float)$r['quoted_price'], 0) ?></span>
                <?php if ($r['rate_pct']): ?>
                  <div class="dim" style="margin-top:2px;font-size:.62rem"><?= number_format((float)$r['rate_pct'], 1) ?>% comm rate</div>
                <?php endif; ?>
              </td>
              <td>
                <?php $st = $r['deal_status']; ?>
                <span class="pill <?= e($st) ?>"><?= e(ucfirst($st)) ?></span>
              </td>
              <td>
                <?php if ($r['work_start_date']): ?>
                  <span style="font-size:.78rem;font-weight:600;color:#2c6a54"><?= date('d M Y', strtotime($r['work_start_date'])) ?></span>
                <?php else: ?>
                  <span class="dim">—</span>
                <?php endif; ?>
              </td>
              <td class="comm-cell">
                <?php if ((int)$r['comm_count'] > 0): ?>
                  <?= (int)$r['comm_count'] ?> charge<?= (int)$r['comm_count'] !== 1 ? 's' : '' ?>
                  <div class="comm-sub">₹<?= number_format((float)$r['comm_total'], 2) ?></div>
                <?php else: ?>
                  <span class="dim">—</span>
                <?php endif; ?>
              </td>
              <td onclick="event.stopPropagation()" style="white-space:nowrap;min-width:180px">
                <?php if ($st === 'accepted'): ?>
                  <form method="POST" class="deal-start-form">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="start_work">
                    <input type="hidden" name="deal_id" value="<?= (int)$r['id'] ?>">
                    <input type="date" name="start_date" value="<?= date('Y-m-d') ?>" required>
                    <button type="submit" class="deal-start-btn"
                      onclick="return confirm('Start work on this deal? Commission billing will begin from the selected date.')">
                      Start Work
                    </button>
                  </form>
                <?php elseif ($st === 'running'): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="stop_deal">
                    <input type="hidden" name="deal_id" value="<?= (int)$r['id'] ?>">
                    <button type="submit" class="deal-stop-btn"
                      onclick="return confirm('Mark this deal as completed? No further commissions will be generated.')">
                      Stop / Complete
                    </button>
                  </form>
                <?php else: ?>
                  <span class="dim">—</span>
                <?php endif; ?>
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
