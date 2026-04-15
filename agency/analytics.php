<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

// ── Stats ──────────────────────────────────────────────────────────────────────
$st = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id=?"); $st->execute([$uid]);
$totalBids = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id=? AND status='accepted'"); $st->execute([$uid]);
$acceptedBids = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id=? AND status='submitted'"); $st->execute([$uid]);
$pendingBids = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM accepted_deals WHERE agency_id=?"); $st->execute([$uid]);
$totalDeals = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COALESCE(AVG(quoted_price),0) FROM bids WHERE agency_id=?"); $st->execute([$uid]);
$avgQuote = (float)$st->fetchColumn();

$st = $db->prepare("SELECT COALESCE(SUM(b.quoted_price),0) FROM accepted_deals d JOIN bids b ON b.id=d.bid_id WHERE d.agency_id=?"); $st->execute([$uid]);
$totalRevenue = (float)$st->fetchColumn();

$st = $db->prepare("SELECT COALESCE(SUM(c.amount),0) FROM commissions c WHERE c.payer_id=? AND c.payer_type='agency' AND c.status='paid'"); $st->execute([$uid]);
$totalCommPaid = (float)$st->fetchColumn();

$st = $db->prepare("SELECT rating FROM agencies WHERE user_id=?"); $st->execute([$uid]);
$rating = (float)($st->fetchColumn() ?: 0);

$successRate = $totalBids > 0 ? round(($acceptedBids / $totalBids) * 100) : 0;

// ── Monthly bids (last 6 months) ───────────────────────────────────────────────
$monthlyBids = $db->prepare(
    "SELECT DATE_FORMAT(created_at,'%b %Y') AS month,
            YEAR(created_at) AS yr, MONTH(created_at) AS mo,
            COUNT(*) AS cnt
     FROM bids WHERE agency_id=?
       AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY yr, mo ORDER BY yr ASC, mo ASC"
);
$monthlyBids->execute([$uid]);
$monthlyBids = $monthlyBids->fetchAll();
$maxMonthly  = max(1, ...array_column($monthlyBids, 'cnt') ?: [1]);

// ── Bid status breakdown ───────────────────────────────────────────────────────
$statusRows = $db->prepare(
    "SELECT status, COUNT(*) AS cnt FROM bids WHERE agency_id=? GROUP BY status"
);
$statusRows->execute([$uid]);
$statusBreakdown = [];
foreach ($statusRows->fetchAll() as $r) $statusBreakdown[$r['status']] = (int)$r['cnt'];

// ── Top cities targeted ────────────────────────────────────────────────────────
$topCities = $db->prepare(
    "SELECT t.city, COUNT(*) AS cnt
     FROM bids b JOIN tenders t ON t.id=b.tender_id
     WHERE b.agency_id=? GROUP BY t.city ORDER BY cnt DESC LIMIT 5"
);
$topCities->execute([$uid]);
$topCities = $topCities->fetchAll();
$maxCity   = max(1, ...array_column($topCities, 'cnt') ?: [1]);

// ── Top security types bid on ──────────────────────────────────────────────────
$topTypes = $db->prepare(
    "SELECT t.security_type, COUNT(*) AS cnt
     FROM bids b JOIN tenders t ON t.id=b.tender_id
     WHERE b.agency_id=? GROUP BY t.security_type ORDER BY cnt DESC LIMIT 5"
);
$topTypes->execute([$uid]);
$topTypes = $topTypes->fetchAll();
$maxType  = max(1, ...array_column($topTypes, 'cnt') ?: [1]);

$flash = getFlash();
$statusColors = ['submitted'=>'info','shortlisted'=>'warning','accepted'=>'success','rejected'=>'danger','withdrawn'=>'danger'];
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
.bar-label { font-size:.8rem; color:var(--muted); min-width:80px; text-align:right; flex-shrink:0; }
.bar-track { flex:1; background:var(--bg); border-radius:20px; height:22px; overflow:hidden; }
.bar-fill  { height:100%; border-radius:20px; display:flex; align-items:center; padding-left:8px; transition:width .6s; }
.bar-fill span { font-size:.72rem; font-weight:700; color:#fff; white-space:nowrap; }
.bar-navy   { background:var(--navy); }
.bar-gold   { background:var(--gold); }
.bar-success{ background:var(--success); }
.bar-warning{ background:var(--warning); }
.bar-info   { background:var(--info); }
.bar-danger { background:var(--danger); }
.lock-overlay { position:absolute; inset:0; background:rgba(15,45,82,.82); display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; color:#fff; border-radius:var(--radius); z-index:5; padding:20px; gap:10px; }
.lock-overlay h3 { font-size:1.1rem; }
.lock-overlay p  { font-size:.85rem; opacity:.85; }
</style>
</head>
<body>
<div class="dash-layout">
<aside class="dash-sidebar">
  <div class="brand"><h2>Goose<span>Dock</span></h2><small>Agency Portal</small></div>
  <nav>
    <div class="nav-section">Menu</div>
    <a href="dashboard.php">&#9632; Dashboard</a>
    <a href="browse_tenders.php">&#128269; Browse Tenders</a>
    <a href="my_bids.php">&#9656; My Bids</a>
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
    <div class="alert alert-warning">
      &#128274; Full analytics are available on the <strong>Premium plan</strong>.
      <a href="../upgrade.php" style="font-weight:700;">Upgrade Now &#8594;</a>
    </div>
    <?php endif; ?>

    <!-- KPI row — always visible -->
    <div class="stats-row" style="margin-bottom:22px;">
      <div class="stat-card">
        <div class="stat-num"><?= $totalBids ?></div>
        <div class="stat-label">Bids Submitted</div>
      </div>
      <div class="stat-card">
        <div class="stat-num"><?= $acceptedBids ?></div>
        <div class="stat-label">Bids Accepted</div>
      </div>
      <div class="stat-card">
        <div class="stat-num"><?= $successRate ?>%</div>
        <div class="stat-label">Success Rate</div>
      </div>
      <div class="stat-card">
        <div class="stat-num"><?= number_format($rating, 1) ?></div>
        <div class="stat-label">Platform Rating</div>
      </div>
    </div>

    <?php if ($isPrem): ?>
    <!-- Premium: extra KPIs -->
    <div class="stats-row" style="margin-bottom:28px;">
      <div class="stat-card" style="border-left:4px solid var(--gold);">
        <div class="stat-num" style="color:#8a6c00;">&#8377;<?= number_format($totalRevenue) ?></div>
        <div class="stat-label">Total Contract Revenue</div>
      </div>
      <div class="stat-card" style="border-left:4px solid var(--success);">
        <div class="stat-num"><?= $totalDeals ?></div>
        <div class="stat-label">Deals Completed</div>
      </div>
      <div class="stat-card" style="border-left:4px solid var(--navy);">
        <div class="stat-num">&#8377;<?= number_format($avgQuote) ?></div>
        <div class="stat-label">Avg Quoted Price</div>
      </div>
      <div class="stat-card" style="border-left:4px solid var(--danger);">
        <div class="stat-num">&#8377;<?= number_format($totalCommPaid) ?></div>
        <div class="stat-label">Commission Paid</div>
      </div>
    </div>

    <div class="analytics-grid">

      <!-- Monthly bid trend -->
      <div class="chart-card">
        <h3>&#128200; Bids Submitted — Last 6 Months</h3>
        <?php if (empty($monthlyBids)): ?>
        <p style="color:var(--muted);font-size:.88rem;">No data yet.</p>
        <?php else: foreach ($monthlyBids as $m): ?>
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

      <!-- Bid status breakdown -->
      <div class="chart-card">
        <h3>&#128196; Bid Status Breakdown</h3>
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

      <!-- Top cities -->
      <div class="chart-card">
        <h3>&#128205; Top Cities Targeted</h3>
        <?php if (empty($topCities)): ?>
        <p style="color:var(--muted);font-size:.88rem;">No data yet.</p>
        <?php else: foreach ($topCities as $c): ?>
        <div class="bar-row">
          <span class="bar-label"><?= e($c['city']) ?></span>
          <div class="bar-track">
            <div class="bar-fill bar-gold" style="width:<?= round(($c['cnt']/$maxCity)*100) ?>%">
              <span style="color:var(--navy);"><?= $c['cnt'] ?></span>
            </div>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>

      <!-- Top security types -->
      <div class="chart-card">
        <h3>&#128737; Top Security Types Bid On</h3>
        <?php if (empty($topTypes)): ?>
        <p style="color:var(--muted);font-size:.88rem;">No data yet.</p>
        <?php else: foreach ($topTypes as $ty): ?>
        <div class="bar-row">
          <span class="bar-label" style="min-width:100px;"><?= e($ty['security_type']) ?></span>
          <div class="bar-track">
            <div class="bar-fill bar-success" style="width:<?= round(($ty['cnt']/$maxType)*100) ?>%">
              <span><?= $ty['cnt'] ?></span>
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
          <div class="chart-card"><h3>&#128200; Monthly Bids</h3>
            <?php for($i=0;$i<4;$i++): ?><div class="bar-row"><span class="bar-label">Month <?=$i+1?></span><div class="bar-track"><div class="bar-fill bar-navy" style="width:<?=rand(20,90)?>%"><span>-</span></div></div></div><?php endfor; ?>
          </div>
          <div class="chart-card"><h3>&#128196; Status</h3>
            <div class="bar-row"><span class="bar-label">Accepted</span><div class="bar-track"><div class="bar-fill bar-success" style="width:60%"><span>-</span></div></div></div>
            <div class="bar-row"><span class="bar-label">Pending</span><div class="bar-track"><div class="bar-fill bar-info" style="width:40%"><span>-</span></div></div></div>
          </div>
        </div>
      </div>
      <div class="lock-overlay">
        <div style="font-size:2.5rem;">&#128274;</div>
        <h3>Premium Analytics</h3>
        <p>Upgrade to Premium to unlock bid trends, city insights, top security types, and full revenue tracking.</p>
        <a href="../upgrade.php" class="btn btn-gold" style="margin-top:6px;">Upgrade Now &#8594;</a>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>
</div>
</body>
</html>
