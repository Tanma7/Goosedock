<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

// ── Stats ──────────────────────────────────────────────────────────────────────
$totalTenders  = (int)$db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id=?")->execute([$uid]) ? (function() use($db,$uid){ $s=$db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id=?");$s->execute([$uid]);return (int)$s->fetchColumn(); })() : 0;

// cleaner approach
$q = fn(string $sql, array $p=[]) => (function() use($db,$sql,$p){ $s=$db->prepare($sql);$s->execute($p);return $s; });

$st = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id=?"); $st->execute([$uid]);
$totalTenders = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id=? AND status='live'"); $st->execute([$uid]);
$liveTenders = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id=? AND status='accepted'"); $st->execute([$uid]);
$acceptedTenders = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM bids b JOIN tenders t ON t.id=b.tender_id WHERE t.client_id=?"); $st->execute([$uid]);
$totalBids = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM accepted_deals WHERE client_id=?"); $st->execute([$uid]);
$totalDeals = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COALESCE(SUM(b.quoted_price),0) FROM accepted_deals d JOIN bids b ON b.id=d.bid_id WHERE d.client_id=?"); $st->execute([$uid]);
$totalContractValue = (float)$st->fetchColumn();

$st = $db->prepare("SELECT COALESCE(SUM(c.amount),0) FROM commissions c WHERE c.payer_id=? AND c.payer_type='client' AND c.status='paid'"); $st->execute([$uid]);
$totalCommPaid = (float)$st->fetchColumn();

$avgBids = $totalTenders > 0 ? round($totalBids / $totalTenders, 1) : 0;
$successRate = $totalTenders > 0 ? round(($acceptedTenders / $totalTenders) * 100) : 0;

// ── Monthly tenders (last 6 months) ───────────────────────────────────────────
$monthlyTenders = $db->prepare(
    "SELECT DATE_FORMAT(created_at,'%b %Y') AS month,
            YEAR(created_at) AS yr, MONTH(created_at) AS mo,
            COUNT(*) AS cnt
     FROM tenders WHERE client_id=?
       AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY yr, mo ORDER BY yr ASC, mo ASC"
);
$monthlyTenders->execute([$uid]);
$monthlyTenders = $monthlyTenders->fetchAll();
$maxMonthly = max(1, ...array_column($monthlyTenders, 'cnt') ?: [1]);

// ── Tender status breakdown ────────────────────────────────────────────────────
$statusRows = $db->prepare(
    "SELECT status, COUNT(*) AS cnt FROM tenders WHERE client_id=? GROUP BY status"
);
$statusRows->execute([$uid]);
$statusBreakdown = [];
foreach ($statusRows->fetchAll() as $r) $statusBreakdown[$r['status']] = (int)$r['cnt'];

// ── Top security types ─────────────────────────────────────────────────────────
$topTypes = $db->prepare(
    "SELECT security_type, COUNT(*) AS cnt FROM tenders WHERE client_id=? GROUP BY security_type ORDER BY cnt DESC LIMIT 5"
);
$topTypes->execute([$uid]);
$topTypes = $topTypes->fetchAll();
$maxType  = max(1, ...array_column($topTypes, 'cnt') ?: [1]);

$flash = getFlash();
$statusColors = ['pending'=>'warning','live'=>'success','closed'=>'info','accepted'=>'navy','rejected'=>'danger'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Analytics — GooseDock</title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/main.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/dashboard.css">
<style>
.analytics-grid { display:grid; grid-template-columns:1fr 1fr; gap:22px; }
@media(max-width:800px){ .analytics-grid{grid-template-columns:1fr;} }
.chart-card { background:#fff; border-radius:var(--radius); box-shadow:var(--shadow); padding:22px 24px; }
.chart-card h3 { font-size:.88rem; color:var(--navy); text-transform:uppercase; letter-spacing:.5px; margin-bottom:18px; }
.bar-row { display:flex; align-items:center; gap:12px; margin-bottom:10px; }
.bar-label { font-size:.8rem; color:var(--muted); min-width:70px; text-align:right; flex-shrink:0; }
.bar-track { flex:1; background:var(--bg); border-radius:20px; height:22px; overflow:hidden; }
.bar-fill  { height:100%; border-radius:20px; display:flex; align-items:center; padding-left:8px; transition:width .6s; }
.bar-fill span { font-size:.72rem; font-weight:700; color:#fff; white-space:nowrap; }
.bar-navy   { background:var(--navy); }
.bar-gold   { background:var(--gold); }
.bar-success{ background:var(--success); }
.bar-warning{ background:var(--warning); }
.bar-info   { background:var(--info); }
.bar-danger { background:var(--danger); }
.kpi-big { font-size:2.4rem; font-weight:800; color:var(--navy); }
.kpi-sub { font-size:.78rem; color:var(--muted); text-transform:uppercase; letter-spacing:.5px; }
.lock-overlay { position:absolute; inset:0; background:rgba(15,45,82,.82); display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; color:#fff; border-radius:var(--radius); z-index:5; padding:20px; gap:10px; }
.lock-overlay h3 { font-size:1.1rem; }
.lock-overlay p  { font-size:.85rem; opacity:.85; }
</style>
</head>
<body>
<div class="dash-layout">
<aside class="dash-sidebar">
  <div class="brand"><h2>Goose<span>Dock</span></h2><small>Client Portal</small></div>
  <nav>
    <div class="nav-section">Menu</div>
    <a href="dashboard.php">&#9632; Dashboard</a>
    <a href="post_tender.php">&#43; Post a Tender</a>
    <a href="my_tenders.php">&#9656; My Tenders</a>
    <div class="nav-section">Account</div>
    <a href="../notifications.php">&#128276; Notifications <?php if($notifCount>0): ?><span class="badge badge-danger" style="margin-left:auto;font-size:.65rem;"><?= $notifCount ?></span><?php endif; ?></a>
    <a href="analytics.php" class="active">&#128200; Analytics <?php if(!$isPrem): ?><span class="badge badge-gold" style="margin-left:auto;font-size:.6rem;">PRO</span><?php endif; ?></a>
    <a href="../upgrade.php">&#9733; Upgrade to Premium</a>
  </nav>
  <div class="sidebar-foot">
    <form method="POST" action="<?= APP_URL ?>/api/auth.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="logout">
      <button type="submit" style="background:none;border:none;cursor:pointer;color:rgba(255,255,255,.55);font-size:.82rem;padding:0;">&#x2192; Logout</button>
    </form>
  </div>
</aside>

<div class="dash-main">
  <div class="dash-topbar">
    <h1>Analytics <?php if(!$isPrem): ?><span class="badge badge-gold" style="font-size:.65rem;vertical-align:middle;">PREMIUM</span><?php endif; ?></h1>
  </div>
  <div class="dash-content">

    <?php if (!$isPrem): ?>
    <!-- Teaser + lock for Normal users -->
    <div class="alert alert-warning">
      &#128274; Full analytics are available on the <strong>Premium plan</strong>.
      <a href="../upgrade.php" style="font-weight:700;">Upgrade Now &#8594;</a>
    </div>
    <?php endif; ?>

    <!-- KPI row — always visible (basic numbers) -->
    <div class="stats-row" style="margin-bottom:22px;">
      <div class="stat-card">
        <div class="stat-num"><?= $totalTenders ?></div>
        <div class="stat-label">Tenders Posted</div>
      </div>
      <div class="stat-card">
        <div class="stat-num"><?= $totalBids ?></div>
        <div class="stat-label">Bids Received</div>
      </div>
      <div class="stat-card">
        <div class="stat-num"><?= $avgBids ?></div>
        <div class="stat-label">Avg Bids / Tender</div>
      </div>
      <div class="stat-card">
        <div class="stat-num"><?= $successRate ?>%</div>
        <div class="stat-label">Acceptance Rate</div>
      </div>
    </div>

    <?php if ($isPrem): ?>
    <!-- Premium: extra KPIs -->
    <div class="stats-row" style="margin-bottom:28px;">
      <div class="stat-card" style="border-left:4px solid var(--gold);">
        <div class="stat-num" style="color:#8a6c00;">&#8377;<?= number_format($totalContractValue) ?></div>
        <div class="stat-label">Total Contract Value</div>
      </div>
      <div class="stat-card" style="border-left:4px solid var(--success);">
        <div class="stat-num"><?= $totalDeals ?></div>
        <div class="stat-label">Deals Completed</div>
      </div>
      <div class="stat-card" style="border-left:4px solid var(--danger);">
        <div class="stat-num">&#8377;<?= number_format($totalCommPaid) ?></div>
        <div class="stat-label">Commission Paid</div>
      </div>
      <div class="stat-card" style="border-left:4px solid var(--navy);">
        <div class="stat-num"><?= $liveTenders ?></div>
        <div class="stat-label">Live Tenders</div>
      </div>
    </div>

    <div class="analytics-grid">

      <!-- Monthly Trend -->
      <div class="chart-card">
        <h3>&#128200; Tenders Posted — Last 6 Months</h3>
        <?php if (empty($monthlyTenders)): ?>
        <p style="color:var(--muted);font-size:.88rem;">No data yet.</p>
        <?php else: foreach ($monthlyTenders as $m): ?>
        <div class="bar-row">
          <span class="bar-label"><?= e($m['month']) ?></span>
          <div class="bar-track">
            <div class="bar-fill bar-navy" style="width:<?= round(($m['cnt']/$maxMonthly)*100) ?>%">
              <span><?= $m['cnt'] ?></span>
            </div>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>

      <!-- Status Breakdown -->
      <div class="chart-card">
        <h3>&#128196; Tender Status Breakdown</h3>
        <?php if (empty($statusBreakdown)): ?>
        <p style="color:var(--muted);font-size:.88rem;">No data yet.</p>
        <?php else:
          $maxSt = max(1, ...array_values($statusBreakdown));
          foreach ($statusBreakdown as $st => $cnt): ?>
        <div class="bar-row">
          <span class="bar-label"><?= ucfirst($st) ?></span>
          <div class="bar-track">
            <div class="bar-fill bar-<?= $statusColors[$st] ?? 'info' ?>" style="width:<?= round(($cnt/$maxSt)*100) ?>%">
              <span><?= $cnt ?></span>
            </div>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>

      <!-- Top Security Types -->
      <div class="chart-card" style="grid-column:1/-1;">
        <h3>&#128737; Top Security Types You've Tendered</h3>
        <?php if (empty($topTypes)): ?>
        <p style="color:var(--muted);font-size:.88rem;">No data yet.</p>
        <?php else: foreach ($topTypes as $ty): ?>
        <div class="bar-row">
          <span class="bar-label" style="min-width:130px;"><?= e($ty['security_type']) ?></span>
          <div class="bar-track">
            <div class="bar-fill bar-gold" style="width:<?= round(($ty['cnt']/$maxType)*100) ?>%">
              <span style="color:var(--navy);"><?= $ty['cnt'] ?></span>
            </div>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>

    </div>

    <?php else: ?>
    <!-- Blurred/locked preview for Normal users -->
    <div style="position:relative;border-radius:var(--radius);overflow:hidden;">
      <div style="filter:blur(4px);pointer-events:none;">
        <div class="analytics-grid">
          <div class="chart-card"><h3>&#128200; Monthly Trend</h3>
            <?php for($i=0;$i<4;$i++): ?><div class="bar-row"><span class="bar-label">Month <?=$i+1?></span><div class="bar-track"><div class="bar-fill bar-navy" style="width:<?=rand(30,90)?>%"><span>-</span></div></div></div><?php endfor; ?>
          </div>
          <div class="chart-card"><h3>&#128196; Status Breakdown</h3>
            <div class="bar-row"><span class="bar-label">Pending</span><div class="bar-track"><div class="bar-fill bar-warning" style="width:40%"><span>-</span></div></div></div>
            <div class="bar-row"><span class="bar-label">Live</span><div class="bar-track"><div class="bar-fill bar-success" style="width:70%"><span>-</span></div></div></div>
          </div>
        </div>
      </div>
      <div class="lock-overlay">
        <div style="font-size:2.5rem;">&#128274;</div>
        <h3>Premium Analytics</h3>
        <p>Upgrade to Premium to unlock monthly trends, status breakdowns, top security types, and full deal insights.</p>
        <a href="../upgrade.php" class="btn btn-gold" style="margin-top:6px;">Upgrade Now &#8594;</a>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>
</div>
</body>
</html>
