<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Filter ──────────────────────────────────────────────── */
$validFilters = ['all','pending','live','closed','accepted','rejected'];
$filter = in_array($_GET['filter'] ?? '', $validFilters) ? $_GET['filter'] : 'all';

/* ── Defensive column checks ─────────────────────────────── */
$_hasTenderPid = false;
try {
    $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tenders' AND column_name='public_id'");
    $st->execute(); $_hasTenderPid = (bool)$st->fetchColumn();
} catch (Throwable $e) {}
$_pidCol = $_hasTenderPid ? 'public_id' : "'' AS public_id";

$_hasUpdatedAt = false;
try {
    $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tenders' AND column_name='updated_at'");
    $st->execute(); $_hasUpdatedAt = (bool)$st->fetchColumn();
} catch (Throwable $e) {}

/* ── Sort ────────────────────────────────────────────────── */
$_sortMap = [
    'newest'        => 'created_at DESC',
    'oldest'        => 'created_at ASC',
    'budget_high'   => 'COALESCE(value_max, value_min) DESC, created_at DESC',
    'budget_low'    => 'COALESCE(value_min, value_max) ASC, created_at DESC',
    'deadline_near' => 'deadline ASC',
    'deadline_far'  => 'deadline DESC',
    'name_az'       => 'title ASC',
    'name_za'       => 'title DESC',
    'id_asc'        => 'id ASC',
    'id_desc'       => 'id DESC',
];
if ($_hasUpdatedAt) {
    $_sortMap['updated_new'] = 'updated_at DESC, created_at DESC';
    $_sortMap['updated_old'] = 'updated_at ASC, created_at ASC';
}
$sort     = isset($_sortMap[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'newest';
$_orderBy = $_sortMap[$sort];

/* ── Advanced filter params ──────────────────────────────── */
$_advCity    = trim($_GET['city']       ?? '');
$_advState   = trim($_GET['state']      ?? '');
$_advBudMin  = max(0, (int)($_GET['budget_min'] ?? 0));
$_advBudMax  = max(0, (int)($_GET['budget_max'] ?? 0));
$_advGrdMin  = max(0, (int)($_GET['guards_min'] ?? 0));
$_advGrdMax  = max(0, (int)($_GET['guards_max'] ?? 0));
$_advDtFrom  = trim($_GET['date_from']  ?? '');
$_advDtTo    = trim($_GET['date_to']    ?? '');
$_advDlFrom  = trim($_GET['dl_from']    ?? '');
$_advDlTo    = trim($_GET['dl_to']      ?? '');
$_advSecType = trim($_GET['sec_type']   ?? '');
$_q          = trim($_GET['q']          ?? '');

/* ── Build WHERE (fully parameterized) ───────────────────── */
$_wParts  = ['client_id = ?'];
$_wParams = [$uid];

if ($filter !== 'all') {
    $_wParts[] = 'status = ?';
    $_wParams[] = $filter;
}
if ($_advCity !== '') {
    $_wParts[] = 'city LIKE ?';
    $_wParams[] = '%' . $_advCity . '%';
}
if ($_advState !== '') {
    $_wParts[] = 'state LIKE ?';
    $_wParams[] = '%' . $_advState . '%';
}
if ($_advBudMin > 0) {
    $_wParts[] = 'COALESCE(value_min, 0) >= ?';
    $_wParams[] = $_advBudMin;
}
if ($_advBudMax > 0) {
    $_wParts[] = 'COALESCE(value_max, value_min, 0) <= ?';
    $_wParams[] = $_advBudMax;
}
if ($_advGrdMin > 0) {
    $_wParts[] = 'num_guards >= ?';
    $_wParams[] = $_advGrdMin;
}
if ($_advGrdMax > 0) {
    $_wParts[] = 'num_guards <= ?';
    $_wParams[] = $_advGrdMax;
}
if ($_advDtFrom !== '' && ($ts = strtotime($_advDtFrom)) !== false) {
    $_wParts[] = 'DATE(created_at) >= ?';
    $_wParams[] = date('Y-m-d', $ts);
}
if ($_advDtTo !== '' && ($ts = strtotime($_advDtTo)) !== false) {
    $_wParts[] = 'DATE(created_at) <= ?';
    $_wParams[] = date('Y-m-d', $ts);
}
if ($_advDlFrom !== '' && ($ts = strtotime($_advDlFrom)) !== false) {
    $_wParts[] = 'DATE(deadline) >= ?';
    $_wParams[] = date('Y-m-d', $ts);
}
if ($_advDlTo !== '' && ($ts = strtotime($_advDlTo)) !== false) {
    $_wParts[] = 'DATE(deadline) <= ?';
    $_wParams[] = date('Y-m-d', $ts);
}
if ($_advSecType !== '') {
    $_wParts[] = 'security_type = ?';
    $_wParams[] = $_advSecType;
}
if ($_q !== '') {
    $qLike = '%' . $_q . '%';
    if ($_hasTenderPid) {
        $_wParts[] = '(title LIKE ? OR public_id LIKE ? OR city LIKE ?)';
        array_push($_wParams, $qLike, $qLike, $qLike);
    } else {
        $_wParts[] = '(title LIKE ? OR city LIKE ?)';
        array_push($_wParams, $qLike, $qLike);
    }
}

$_whereSQL       = implode(' AND ', $_wParts);
$_hasActiveAdv   = $_advCity || $_advState || $_advBudMin || $_advBudMax || $_advGrdMin || $_advGrdMax ||
                   $_advDtFrom || $_advDtTo || $_advDlFrom || $_advDlTo || $_advSecType;
$_activeAdvCount = (int)!!$_advCity + (int)!!$_advState + (int)!!$_advBudMin + (int)!!$_advBudMax +
                   (int)!!$_advGrdMin + (int)!!$_advGrdMax + (int)!!$_advDtFrom + (int)!!$_advDtTo +
                   (int)!!$_advDlFrom + (int)!!$_advDlTo + (int)!!$_advSecType;

$stmt = $db->prepare(
    "SELECT id, $_pidCol, title, security_type, city, state, pincode, status, created_at, deadline,
            value_min, value_max, is_high_ticket, num_guards, duration_months,
            (SELECT COUNT(*) FROM bids WHERE tender_id = tenders.id) AS bid_count,
            (SELECT COUNT(*) FROM bids WHERE tender_id = tenders.id AND status = 'shortlisted') AS shortlisted_count,
            (SELECT id FROM accepted_deals WHERE tender_id = tenders.id) AS deal_id,
            (SELECT revealed_at FROM accepted_deals WHERE tender_id = tenders.id) AS revealed_at
     FROM tenders WHERE $_whereSQL ORDER BY $_orderBy"
);
$stmt->execute($_wParams);
$tenders = $stmt->fetchAll();

/* ── Tab counts (unaffected by adv/sort — always show real totals) ── */
$counts = [];
$cntStmt = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ?");
$cntStmt->execute([$uid]); $counts['all'] = (int)$cntStmt->fetchColumn();
foreach (['pending','live','closed','accepted','rejected'] as $f) {
    $st = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ? AND status = ?");
    $st->execute([$uid, $f]); $counts[$f] = (int)$st->fetchColumn();
}

/* ── Distinct values for advanced filter selects ─────────── */
$_advCities = $_advStates = $_advSecTypes = [];
try {
    $st = $db->prepare("SELECT DISTINCT city FROM tenders WHERE client_id = ? AND city != '' ORDER BY city LIMIT 60");
    $st->execute([$uid]); $_advCities = $st->fetchAll(PDO::FETCH_COLUMN);
    $st = $db->prepare("SELECT DISTINCT state FROM tenders WHERE client_id = ? AND state != '' ORDER BY state LIMIT 40");
    $st->execute([$uid]); $_advStates = $st->fetchAll(PDO::FETCH_COLUMN);
    $st = $db->prepare("SELECT DISTINCT security_type FROM tenders WHERE client_id = ? AND security_type IS NOT NULL AND security_type != '' ORDER BY security_type LIMIT 30");
    $st->execute([$uid]); $_advSecTypes = $st->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

$flash      = getFlash();
$activeNav  = 'my_tenders';

$filterIcons = [
    'all'      => 'layout-list',
    'pending'  => 'clock',
    'live'     => 'radio',
    'closed'   => 'archive',
    'accepted' => 'handshake',
    'rejected' => 'x-circle',
];
$filterLabels = [
    'all'      => 'All',
    'pending'  => 'Pending',
    'live'     => 'Live',
    'closed'   => 'Closed',
    'accepted' => 'Accepted',
    'rejected' => 'Rejected',
];
$statusColors = [
    'pending'  => ['bg'=>'rgba(245,158,11,.1)',  'text'=>'#D97706', 'border'=>'rgba(245,158,11,.3)'],
    'live'     => ['bg'=>'rgba(16,185,129,.1)',   'text'=>'#059669', 'border'=>'rgba(16,185,129,.3)'],
    'closed'   => ['bg'=>'rgba(100,116,139,.1)',  'text'=>'#64748B', 'border'=>'rgba(100,116,139,.25)'],
    'accepted' => ['bg'=>'rgba(44,106,84,.1)',   'text'=>'#2c6a54', 'border'=>'rgba(44,106,84,.3)'],
    'rejected' => ['bg'=>'rgba(239,68,68,.1)',    'text'=>'#DC2626', 'border'=>'rgba(239,68,68,.3)'],
];
$statusDotColor = [
    'pending'  => '#F59E0B',
    'live'     => '#10B981',
    'closed'   => '#94A3B8',
    'accepted' => '#2c6a54',
    'rejected' => '#EF4444',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Tenders — GooseDock</title>
  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="apple-touch-icon" sizes="192x192" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    /* ── Filter pills ────────────────────────────────────── */
    .filter-bar {
      display: flex; gap: var(--sp-2); flex-wrap: wrap;
      margin-bottom: var(--sp-6);
      padding: var(--sp-3) var(--sp-4);
      background: var(--bg-2);
      border: 1.5px solid var(--border);
      border-radius: var(--r-xl);
    }
    .filter-pill {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 6px 14px; border-radius: var(--r-full);
      font-size: 13px; font-weight: 600;
      color: var(--ink-3);
      border: 1.5px solid transparent;
      background: transparent;
      cursor: pointer; transition: all .18s;
      text-decoration: none;
    }
    .filter-pill:hover {
      background: var(--accent-pale);
      color: var(--accent);
      border-color: var(--accent-border);
    }
    .filter-pill.active {
      background: var(--grad);
      color: #fff;
      border-color: transparent;
      box-shadow: var(--sh-btn);
    }
    .filter-pill .pill-count {
      background: rgba(255,255,255,.25);
      color: inherit;
      font-size: 11px; font-weight: 700;
      padding: 1px 7px; border-radius: var(--r-full);
      min-width: 20px; text-align: center;
    }
    .filter-pill:not(.active) .pill-count {
      background: var(--bg-3);
      color: var(--ink-4);
    }

    /* (card layout removed — using table layout below) */
    .meta-item {
      display:inline-flex; align-items:center; gap:5px;
      padding:4px 10px;
      background:#fffbf2; border:1px solid rgba(192,101,74,.25);
      font-family:'Inter',sans-serif;
      font-size:.72rem; color:#1a1414; font-weight:600;
      box-shadow:0 2px 4px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.7);
    }
    .meta-item i { color:#c0654a; }

    @media(max-width: 500px) {
      .filter-bar  { padding: var(--sp-2); gap: var(--sp-1); }
      .filter-pill { padding: 5px 10px; font-size: 12px; }
    }

    /* ── My Tenders: Sort & Filter Toolbar ───────────────── */
    .mtf-toolbar{
      display:flex;align-items:center;gap:10px;
      margin-bottom:0;margin-top:4px;flex-wrap:wrap;
    }
    .mtf-search-wrap{
      position:relative;flex:1;min-width:220px;
    }
    .mtf-search-ico{
      position:absolute;left:11px;top:50%;transform:translateY(-50%);
      width:15px;height:15px;color:rgba(26,20,20,.4);pointer-events:none;
    }
    .mtf-search{
      width:100%;padding:9px 36px 9px 34px;
      background:#fff;border:1.5px solid rgba(26,20,20,.14);
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:600;
      color:#1a1414;outline:none;
      transition:border-color .18s,box-shadow .18s;
      box-sizing:border-box;
    }
    .mtf-search:focus{border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.1)}
    .mtf-search::placeholder{color:rgba(26,20,20,.35);font-weight:500}
    .mtf-search-clear{
      position:absolute;right:9px;top:50%;transform:translateY(-50%);
      background:none;border:0;cursor:pointer;padding:3px;
      color:rgba(26,20,20,.4);display:flex;align-items:center;
      transition:color .15s,background .15s;border-radius:50%;
    }
    .mtf-search-clear:hover{color:#c0654a;background:rgba(192,101,74,.08)}
    .mtf-search-clear i{width:13px;height:13px}
    .mtf-controls{display:flex;align-items:center;gap:8px;flex-shrink:0}
    .mtf-sort-wrap{position:relative;display:flex;align-items:center}
    .mtf-sort-ico{
      position:absolute;left:10px;top:50%;transform:translateY(-50%);
      width:14px;height:14px;color:rgba(26,20,20,.45);pointer-events:none;z-index:1;
    }
    .mtf-sort-sel{
      padding:9px 28px 9px 30px;
      background:#fff;border:1.5px solid rgba(26,20,20,.14);
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:700;
      color:#1a1414;cursor:pointer;
      appearance:none;-webkit-appearance:none;min-width:175px;
      background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23888' stroke-width='2.5'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
      background-repeat:no-repeat;background-position:right 9px center;background-size:14px;
      transition:border-color .18s,box-shadow .18s;
    }
    .mtf-sort-sel:focus{outline:none;border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.1)}
    .mtf-sort-sel optgroup{font-weight:700;color:rgba(26,20,20,.55);font-size:.72rem}
    .mtf-sort-sel option{font-weight:600;color:#1a1414}
    .mtf-adv-toggle{
      display:inline-flex;align-items:center;gap:6px;
      padding:9px 13px;background:#fff;
      border:1.5px solid rgba(26,20,20,.14);
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:700;
      color:#1a1414;cursor:pointer;white-space:nowrap;
      transition:border-color .18s,background .18s,box-shadow .18s;
    }
    .mtf-adv-toggle i{width:14px;height:14px;color:rgba(26,20,20,.5)}
    .mtf-adv-toggle:hover{border-color:#2c6a54;background:rgba(44,106,84,.04);box-shadow:0 2px 8px rgba(44,106,84,.08)}
    .mtf-adv-toggle.has-active,.mtf-adv-toggle.is-open{border-color:#2c6a54;background:rgba(44,106,84,.06)}
    .mtf-adv-toggle.has-active i,.mtf-adv-toggle.is-open i{color:#2c6a54}
    .mtf-adv-badge{
      display:inline-flex;align-items:center;justify-content:center;
      min-width:18px;height:18px;padding:0 5px;
      background:#c0654a;color:#fff;
      font-size:.6rem;font-weight:900;border-radius:999px;
    }
    /* ── Advanced Filters Panel ─────────────────────────── */
    .mtf-adv-panel{
      overflow:hidden;max-height:0;
      background:linear-gradient(180deg,#fafaf8 0%,#fff 100%);
      border:1.5px solid rgba(26,20,20,.1);border-top:0;
      transition:max-height .32s cubic-bezier(.4,0,.2,1);
      margin-bottom:0;
    }
    .mtf-adv-panel.is-open{max-height:800px}
    .mtf-adv-grid{
      display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));
      gap:14px 20px;padding:18px 20px 14px;
    }
    .mtf-adv-group{display:flex;flex-direction:column;gap:5px}
    .mtf-adv-label{
      display:flex;align-items:center;gap:5px;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.63rem;font-weight:800;
      letter-spacing:.8px;text-transform:uppercase;color:rgba(26,20,20,.55);
    }
    .mtf-adv-label i{width:11px;height:11px;flex-shrink:0}
    .mtf-adv-input{
      width:100%;padding:7px 10px;box-sizing:border-box;
      background:#fff;border:1.5px solid rgba(26,20,20,.14);
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:600;
      color:#1a1414;transition:border-color .15s,box-shadow .15s;
    }
    .mtf-adv-input:focus{outline:none;border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.1)}
    .mtf-adv-row2{display:flex;align-items:center;gap:6px}
    .mtf-adv-row2 .mtf-adv-input{flex:1;min-width:0}
    .mtf-adv-dash{font-size:.7rem;color:rgba(26,20,20,.4);flex-shrink:0;font-weight:700}
    .mtf-adv-footer{
      display:flex;align-items:center;justify-content:flex-end;gap:10px;
      padding:12px 20px;border-top:1px solid rgba(26,20,20,.07);
      background:rgba(26,20,20,.02);
    }
    .mtf-adv-reset{
      display:inline-flex;align-items:center;gap:5px;
      padding:7px 13px;background:none;
      border:1.5px solid rgba(26,20,20,.14);
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:700;
      color:rgba(26,20,20,.6);text-decoration:none;
      transition:border-color .15s,color .15s;
    }
    .mtf-adv-reset:hover{border-color:#c0654a;color:#c0654a}
    .mtf-adv-reset i{width:12px;height:12px}
    .mtf-adv-apply{
      display:inline-flex;align-items:center;gap:5px;
      padding:7px 16px;
      background:linear-gradient(180deg,#2c6a54,#1f5742);
      color:#FAF9F5;border:0;border-bottom:2px solid #c0654a;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;
      letter-spacing:.4px;text-transform:uppercase;cursor:pointer;
      box-shadow:0 4px 10px rgba(44,106,84,.22),inset 0 1px 0 rgba(255,255,255,.15);
      transition:transform .15s,box-shadow .15s;
    }
    .mtf-adv-apply:hover{transform:translateY(-1px);box-shadow:0 7px 14px rgba(44,106,84,.3)}
    .mtf-adv-apply i{width:13px;height:13px}
    @media(max-width:768px){
      .mtf-toolbar{flex-direction:column;align-items:stretch}
      .mtf-search-wrap{min-width:0}
      .mtf-controls{flex-wrap:wrap}
      .mtf-sort-sel{min-width:0;flex:1}
    }
    @media(max-width:500px){
      .mtf-controls{flex-direction:column;align-items:stretch}
      .mtf-sort-wrap,.mtf-adv-toggle{width:100%}
      .mtf-sort-sel{width:100%}
      .mtf-adv-grid{grid-template-columns:1fr}
    }
  </style>
</head>
<body>

<!-- Cancel modal -->
<div style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);backdrop-filter:blur(4px);z-index:500;align-items:center;justify-content:center;" id="cancelModal">
  <div style="background:var(--bg);border-radius:var(--r-2xl);padding:var(--sp-8);max-width:400px;width:90%;box-shadow:var(--sh-lg);text-align:center;">
    <div style="width:60px;height:60px;background:var(--warn-pale);border:2px solid var(--warn-border);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto var(--sp-5);">
      <i data-lucide="alert-triangle" style="width:26px;height:26px;color:var(--warn);"></i>
    </div>
    <h3 style="font-size:18px;font-weight:700;font-family:var(--font-display);margin-bottom:var(--sp-3);">Cancel This Tender?</h3>
    <p style="font-size:14px;color:var(--ink-3);margin-bottom:var(--sp-6);line-height:1.6;">The tender will be removed from the platform and cannot be restored. Any received bids will be discarded.</p>
    <div style="display:flex;gap:var(--sp-3);justify-content:center;">
      <button class="btn btn-outline" onclick="closeCancelModal()">Keep Tender</button>
      <button class="btn btn-danger" id="confirmCancelBtn">Yes, Cancel It</button>
    </div>
  </div>
</div>

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div>
          <div class="topbar-title">My Tenders</div>
          <div class="topbar-sub"><?= $counts['all'] ?> tender<?= $counts['all'] !== 1 ? 's' : '' ?> posted</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="post_tender.php" class="btn btn-primary btn-sm hide-on-mobile" style="display:flex;align-items:center;gap:6px;">
          <i data-lucide="plus" style="width:15px;height:15px;"></i> New Tender
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <?php include __DIR__ . '/../includes/upgrade-ticker.php'; ?>

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--sp-5);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- ── Search + Sort Toolbar ─────────────────────────── -->
      <div class="mtf-toolbar">
        <div class="mtf-search-wrap">
          <i data-lucide="search" class="mtf-search-ico"></i>
          <input type="text"
                 class="mtf-search"
                 id="mtfSearchInput"
                 placeholder="Search by name, ID, city, status…"
                 value="<?= e($_q) ?>"
                 autocomplete="off">
          <button class="mtf-search-clear" id="mtfSearchClear" style="<?= $_q ? '' : 'display:none' ?>" aria-label="Clear search" type="button">
            <i data-lucide="x"></i>
          </button>
        </div>
        <div class="mtf-controls">
          <div class="mtf-sort-wrap">
            <i data-lucide="arrow-up-down" class="mtf-sort-ico"></i>
            <select class="mtf-sort-sel" id="mtfSortSel" aria-label="Sort tenders by">
              <optgroup label="Date">
                <option value="newest"        <?= $sort==='newest'        ?'selected':'' ?>>Newest First</option>
                <option value="oldest"        <?= $sort==='oldest'        ?'selected':'' ?>>Oldest First</option>
              </optgroup>
              <optgroup label="Budget">
                <option value="budget_high"   <?= $sort==='budget_high'   ?'selected':'' ?>>Highest Budget</option>
                <option value="budget_low"    <?= $sort==='budget_low'    ?'selected':'' ?>>Lowest Budget</option>
              </optgroup>
              <optgroup label="Deadline">
                <option value="deadline_near" <?= $sort==='deadline_near' ?'selected':'' ?>>Nearest Deadline</option>
                <option value="deadline_far"  <?= $sort==='deadline_far'  ?'selected':'' ?>>Farthest Deadline</option>
              </optgroup>
              <optgroup label="Name">
                <option value="name_az"       <?= $sort==='name_az'       ?'selected':'' ?>>Name A → Z</option>
                <option value="name_za"       <?= $sort==='name_za'       ?'selected':'' ?>>Name Z → A</option>
              </optgroup>
              <optgroup label="Tender ID">
                <option value="id_asc"        <?= $sort==='id_asc'        ?'selected':'' ?>>ID Ascending</option>
                <option value="id_desc"       <?= $sort==='id_desc'       ?'selected':'' ?>>ID Descending</option>
              </optgroup>
              <?php if ($_hasUpdatedAt): ?>
              <optgroup label="Last Updated">
                <option value="updated_new"   <?= $sort==='updated_new'   ?'selected':'' ?>>Recently Updated</option>
                <option value="updated_old"   <?= $sort==='updated_old'   ?'selected':'' ?>>Least Recently Updated</option>
              </optgroup>
              <?php endif; ?>
            </select>
          </div>
          <button class="mtf-adv-toggle <?= $_hasActiveAdv ? 'has-active' : '' ?>"
                  id="mtfAdvToggle"
                  type="button"
                  onclick="mtfToggleAdv()"
                  aria-expanded="<?= $_hasActiveAdv ? 'true' : 'false' ?>"
                  aria-controls="mtfAdvPanel">
            <i data-lucide="sliders-horizontal"></i>
            <span>Filters</span>
            <?php if ($_activeAdvCount > 0): ?>
            <span class="mtf-adv-badge"><?= $_activeAdvCount ?></span>
            <?php endif; ?>
          </button>
        </div>
      </div>

      <!-- ── Advanced Filters Panel ─────────────────────────── -->
      <form class="mtf-adv-panel <?= $_hasActiveAdv ? 'is-open' : '' ?>"
            id="mtfAdvPanel"
            method="GET"
            action="">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <input type="hidden" name="sort"   value="<?= e($sort) ?>">
        <div class="mtf-adv-grid">
          <div class="mtf-adv-group">
            <label class="mtf-adv-label"><i data-lucide="indian-rupee"></i> Budget Range (₹)</label>
            <div class="mtf-adv-row2">
              <input type="number" class="mtf-adv-input" name="budget_min" placeholder="Min" value="<?= $_advBudMin ?: '' ?>" min="0">
              <span class="mtf-adv-dash">—</span>
              <input type="number" class="mtf-adv-input" name="budget_max" placeholder="Max" value="<?= $_advBudMax ?: '' ?>" min="0">
            </div>
          </div>
          <div class="mtf-adv-group">
            <label class="mtf-adv-label"><i data-lucide="map-pin"></i> City</label>
            <?php if (!empty($_advCities)): ?>
            <select class="mtf-adv-input" name="city">
              <option value="">All Cities</option>
              <?php foreach ($_advCities as $_c): ?>
              <option value="<?= e($_c) ?>" <?= $_advCity === $_c ? 'selected' : '' ?>><?= e($_c) ?></option>
              <?php endforeach; ?>
            </select>
            <?php else: ?>
            <input type="text" class="mtf-adv-input" name="city" placeholder="Any city" value="<?= e($_advCity) ?>">
            <?php endif; ?>
          </div>
          <div class="mtf-adv-group">
            <label class="mtf-adv-label"><i data-lucide="map"></i> State</label>
            <?php if (!empty($_advStates)): ?>
            <select class="mtf-adv-input" name="state">
              <option value="">All States</option>
              <?php foreach ($_advStates as $_s): ?>
              <option value="<?= e($_s) ?>" <?= $_advState === $_s ? 'selected' : '' ?>><?= e($_s) ?></option>
              <?php endforeach; ?>
            </select>
            <?php else: ?>
            <input type="text" class="mtf-adv-input" name="state" placeholder="Any state" value="<?= e($_advState) ?>">
            <?php endif; ?>
          </div>
          <div class="mtf-adv-group">
            <label class="mtf-adv-label"><i data-lucide="shield"></i> Category / Type</label>
            <?php if (!empty($_advSecTypes)): ?>
            <select class="mtf-adv-input" name="sec_type">
              <option value="">All Types</option>
              <?php foreach ($_advSecTypes as $_st): ?>
              <option value="<?= e($_st) ?>" <?= $_advSecType === $_st ? 'selected' : '' ?>><?= e($_st) ?></option>
              <?php endforeach; ?>
            </select>
            <?php else: ?>
            <input type="text" class="mtf-adv-input" name="sec_type" placeholder="e.g. Guarding" value="<?= e($_advSecType) ?>">
            <?php endif; ?>
          </div>
          <div class="mtf-adv-group">
            <label class="mtf-adv-label"><i data-lucide="users"></i> Guards Required</label>
            <div class="mtf-adv-row2">
              <input type="number" class="mtf-adv-input" name="guards_min" placeholder="Min" value="<?= $_advGrdMin ?: '' ?>" min="0">
              <span class="mtf-adv-dash">—</span>
              <input type="number" class="mtf-adv-input" name="guards_max" placeholder="Max" value="<?= $_advGrdMax ?: '' ?>" min="0">
            </div>
          </div>
          <div class="mtf-adv-group">
            <label class="mtf-adv-label"><i data-lucide="calendar-plus"></i> Posted Date</label>
            <div class="mtf-adv-row2">
              <input type="date" class="mtf-adv-input" name="date_from" value="<?= e($_advDtFrom) ?>">
              <span class="mtf-adv-dash">—</span>
              <input type="date" class="mtf-adv-input" name="date_to"   value="<?= e($_advDtTo) ?>">
            </div>
          </div>
          <div class="mtf-adv-group">
            <label class="mtf-adv-label"><i data-lucide="calendar-x-2"></i> Deadline Range</label>
            <div class="mtf-adv-row2">
              <input type="date" class="mtf-adv-input" name="dl_from" value="<?= e($_advDlFrom) ?>">
              <span class="mtf-adv-dash">—</span>
              <input type="date" class="mtf-adv-input" name="dl_to"   value="<?= e($_advDlTo) ?>">
            </div>
          </div>
          <?php if ($_q): ?>
          <input type="hidden" name="q" value="<?= e($_q) ?>">
          <?php endif; ?>
        </div>
        <div class="mtf-adv-footer">
          <a href="?filter=<?= e($filter) ?>&sort=<?= e($sort) ?>" class="mtf-adv-reset">
            <i data-lucide="rotate-ccw"></i> Reset Filters
          </a>
          <button type="submit" class="mtf-adv-apply">
            <i data-lucide="check"></i> Apply Filters
          </button>
        </div>
      </form>

      <!-- ── Filter Pills ────────────────────────────────── -->
      <div class="filter-bar">
        <?php foreach ($validFilters as $f): ?>
        <a href="?<?= e(http_build_query(array_merge($_GET, ['filter' => $f]))) ?>"
           class="filter-pill <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $filterIcons[$f] ?>" style="width:13px;height:13px;"></i>
          <?= $filterLabels[$f] ?>
          <span class="pill-count"><?= $counts[$f] ?? 0 ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- ── Tender list (editorial table style, matches dashboard) ─────── -->
      <section class="mtl-section">
        <div class="mtl-head">
          <h2 class="mtl-title">
            <span class="mtl-dot"></span>
            <?= $filter === 'all' ? 'All Tenders' : ($filterLabels[$filter] . ' Tenders') ?>
            <span class="mtl-count"><?= count($tenders) ?></span>
          </h2>
          <span class="mtl-priv"><i data-lucide="shield"></i> Identity hidden until deal closes</span>
        </div>

        <?php if (empty($tenders)): ?>
          <div class="mtl-empty">
            <div class="mtl-empty-icon"><i data-lucide="<?= ($filter === 'all' && !$_q && !$_hasActiveAdv) ? 'file-plus' : 'search-x' ?>"></i></div>
            <?php if ($filter === 'all' && !$_q && !$_hasActiveAdv): ?>
              <h3>No Tenders Yet</h3>
              <p>You haven't posted any tenders. Post your first to start receiving blind bids from verified PSARA agencies.</p>
              <a href="post_tender.php" class="mtl-empty-cta"><i data-lucide="plus"></i> Post Your First Tender</a>
            <?php elseif ($_q || $_hasActiveAdv): ?>
              <h3>No Tenders Found</h3>
              <p>No tenders match your current search or filter criteria. Try adjusting them.</p>
              <a href="?filter=<?= e($filter) ?>" class="mtl-empty-cta"><i data-lucide="x-circle"></i> Clear Filters</a>
            <?php else: ?>
              <h3>No <?= e($filterLabels[$filter]) ?> Tenders</h3>
              <p>You don't have any tenders with status "<?= e($filterLabels[$filter]) ?>" right now.</p>
              <a href="?filter=all" class="mtl-empty-cta"><i data-lucide="layout-list"></i> View All Tenders</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="mtl-table-wrap">
            <table class="mtl-table">
              <thead>
                <tr>
                  <th class="col-num">#</th>
                  <th class="col-name">Tender Name</th>
                  <th class="col-loc">Location</th>
                  <th class="col-grd">Guards</th>
                  <th class="col-bids">Bids</th>
                  <th class="col-id">Tender ID</th>
                  <th class="col-posted">Posted</th>
                  <th class="col-dl">Deadline</th>
                  <th class="col-status">Status</th>
                  <th class="col-action">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($tenders as $i => $t):
                  $statusMap = [
                    'pending'  => ['Under Review', '#D97706'],
                    'live'     => ['Live',         '#059669'],
                    'accepted' => ['Deal Closed',  '#2c6a54'],
                    'closed'   => ['Closed',       '#64748B'],
                    'rejected' => ['Rejected',     '#DC2626'],
                  ];
                  $stat      = $statusMap[$t['status']] ?? ['Unknown','#64748B'];
                  $daysLeft  = daysUntilDeadline($t['deadline']);
                  $tenderPid = !empty($t['public_id']) ? (string)$t['public_id'] : ('TND-' . str_pad((string)(int)$t['id'], 4, '0', STR_PAD_LEFT));
                  $urgent    = $t['status'] === 'live' && $daysLeft >= 0 && $daysLeft <= 3;
                ?>
                <tr class="mtl-row"
                    data-status="<?= e($t['status']) ?>"
                    data-mtf-search="<?= e(strtolower(implode(' ', array_filter([$t['title'], $tenderPid, $t['city'], $t['state'], $t['status'], $t['security_type']])))) ?>">
                  <td class="col-num"><?= $i + 1 ?></td>
                  <td class="col-name">
                    <span class="tbl-name"><?= e($t['title']) ?></span>
                    <?php if ($t['is_high_ticket']): ?>
                    <span class="tbl-ht-badge">High-Ticket</span>
                    <?php endif; ?>
                    <span class="tbl-sub"><?= e(strtoupper($tenderPid)) ?><?= $t['security_type'] ? ' &middot; ' . e($t['security_type']) : '' ?><?= $t['num_guards'] ? ' &middot; ' . (int)$t['num_guards'] . ' guards' : '' ?></span>
                  </td>
                  <td class="col-loc"><?= e($t['city'] ?: '—') ?><?= $t['state'] ? ', ' . e($t['state']) : '' ?></td>
                  <td class="col-grd"><?= (int)$t['num_guards'] ?></td>
                  <td class="col-bids"><?= (int)$t['bid_count'] ?></td>
                  <td class="col-id"><?= e(strtoupper($tenderPid)) ?></td>
                  <td class="col-posted"><?= date('d M', strtotime($t['created_at'])) ?></td>
                  <td class="col-dl">
                    <span<?= $urgent ? ' class="urgent"' : '' ?>><?= date('d M', strtotime($t['deadline'])) ?></span>
                    <?php if ($t['status'] === 'live' && $daysLeft >= 0): ?>
                    <span class="tbl-days<?= $urgent ? ' urgent' : '' ?>"><?= $daysLeft ?>d</span>
                    <?php endif; ?>
                  </td>
                  <td class="col-status"><span class="tbl-badge tbl-badge-<?= e($t['status']) ?>"><?= $stat[0] ?></span></td>
                  <td class="col-action">
                    <div class="tbl-actions">
                    <?php if ($t['bid_count'] > 0): ?>
                      <a href="view_bids.php?tender_id=<?= (int)$t['id'] ?>" class="tbl-btn">
                        <i data-lucide="eye"></i> View Bids
                      </a>
                    <?php endif; ?>
                    <?php if (in_array($t['status'], ['pending','live']) && $t['bid_count'] == 0): ?>
                      <button class="tbl-btn tbl-btn-danger" onclick="openCancelModal(<?= (int)$t['id'] ?>)">
                        <i data-lucide="x-circle"></i> Cancel
                      </button>
                    <?php endif; ?>
                    <?php if ($t['bid_count'] == 0 && !in_array($t['status'], ['pending','live'])): ?>
                      <span class="tbl-dash">—</span>
                    <?php endif; ?>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <div class="mtl-empty-search" id="mtlEmptySearch">
              <div class="mtl-empty-search-icon"><i data-lucide="search-x"></i></div>
              <h3>No Tenders Found</h3>
              <p>Try changing your search or filter criteria.</p>
              <button class="mtl-empty-search-cta" id="mtlClearSearch" type="button">
                <i data-lucide="x-circle"></i> Clear Search
              </button>
            </div>
          </div>
        <?php endif; ?>
      </section>

      <style>
        /* ── My Tenders — Compact Enterprise Table ── */
        .mtl-section { margin-bottom: 24px; }
        .mtl-head {
          display:flex;align-items:center;justify-content:space-between;gap:12px;
          padding:12px 20px;
          background:linear-gradient(135deg,#2c6a54 0%,#1f5742 100%);
          border-bottom:2px solid #c0654a;
          border-radius:12px 12px 0 0;
        }
        .mtl-title {
          display:inline-flex;align-items:center;gap:9px;margin:0;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:800;
          color:#FAF9F5;letter-spacing:1.4px;text-transform:uppercase;
        }
        .mtl-dot { width:7px;height:7px;background:#c0654a;border-radius:50%;box-shadow:0 0 0 3px rgba(192,101,74,.28); }
        .mtl-count {
          display:inline-flex;align-items:center;justify-content:center;
          min-width:24px;height:22px;padding:0 7px;
          background:rgba(255,255,255,.15);color:#FAF9F5;
          font-size:.7rem;font-weight:900;border-radius:999px;text-transform:none;
        }
        .mtl-priv {
          display:inline-flex;align-items:center;gap:5px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:700;
          color:rgba(250,249,245,.7);letter-spacing:.6px;text-transform:uppercase;
        }
        .mtl-priv i { width:12px;height:12px;color:#FFD79E; }

        /* ── Table wrapper ── */
        .mtl-table-wrap {
          border:1px solid rgba(26,20,20,.1);
          border-top:0;
          border-radius:0 0 12px 12px;
          overflow:hidden;
          background:#fff;
        }

        /* ── Table ── */
        .mtl-table { width:100%;border-collapse:collapse;font-family:'Plus Jakarta Sans',sans-serif; }
        .mtl-table thead tr {
          background:#2c6a54;
          position:sticky;top:0;z-index:5;
        }
        .mtl-table thead th {
          padding:10px 12px;
          font-size:.62rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;
          color:#FAF9F5;
          background:linear-gradient(180deg,#2c6a54,#2c6a54);
          border-bottom:2px solid #c0654a;
          border-right:1px solid rgba(255,255,255,.1);
          white-space:nowrap;text-align:left;
        }
        .mtl-table thead th:last-child { border-right:none; }
        .mtl-table thead th.col-num,
        .mtl-table thead th.col-grd,
        .mtl-table thead th.col-bids { text-align:center; }

        /* ── Rows ── */
        .mtl-row { border-bottom:1px solid rgba(44,106,84,.13);transition:background .12s; }
        .mtl-row:last-child { border-bottom:0; }
        .mtl-row:nth-child(even) { background:#f6faf8; }
        .mtl-row:hover { background:#eef7f2 !important; }
        .mtl-row.is-hidden { display:none !important; }

        /* Status left accent */
        .mtl-row td:first-child { position:relative; }
        .mtl-row[data-status="live"] td:first-child::before,
        .mtl-row[data-status="pending"] td:first-child::before,
        .mtl-row[data-status="accepted"] td:first-child::before,
        .mtl-row[data-status="rejected"] td:first-child::before,
        .mtl-row[data-status="closed"] td:first-child::before {
          content:'';position:absolute;left:0;top:0;bottom:0;width:3px;border-radius:0 2px 2px 0;
        }
        .mtl-row[data-status="live"] td:first-child::before     { background:#059669; }
        .mtl-row[data-status="pending"] td:first-child::before  { background:#D97706; }
        .mtl-row[data-status="accepted"] td:first-child::before { background:#2c6a54; }
        .mtl-row[data-status="rejected"] td:first-child::before { background:#DC2626; }
        .mtl-row[data-status="closed"] td:first-child::before   { background:#64748B; }

        /* ── Cells ── */
        .mtl-table td {
          padding:8px 12px;min-height:56px;
          font-size:.8rem;color:#1a1414;font-weight:500;
          vertical-align:middle;white-space:nowrap;
          border-right:1px solid rgba(44,106,84,.09);
        }
        .mtl-table td:last-child { border-right:none; }

        /* Column widths */
        .col-num    { width:40px;text-align:center;color:rgba(26,20,20,.3);font-size:.75rem;font-weight:700; }
        .col-name   { min-width:200px;white-space:normal !important; }
        .col-loc    { min-width:120px; }
        .col-grd    { width:65px;text-align:center; }
        .col-bids   { width:55px;text-align:center; }
        .col-id     { width:130px;font-family:'Inter',monospace;font-size:.76rem;font-weight:700;color:#2c6a54;letter-spacing:.3px; }
        .col-posted { width:72px; }
        .col-dl     { width:90px; }
        .col-status { width:110px; }
        .col-action { width:110px; }

        /* Tender name */
        .tbl-name {
          display:block;font-size:.84rem;font-weight:700;color:#1a1414;
          line-height:1.3;max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
        }
        .tbl-sub {
          display:block;font-size:.62rem;font-weight:600;
          color:rgba(26,20,20,.42);letter-spacing:.2px;margin-top:2px;
          white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:280px;
        }
        .tbl-ht-badge {
          display:inline-flex;margin-top:2px;padding:2px 7px;border-radius:4px;
          font-size:.52rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;
          background:linear-gradient(135deg,#c0654a,#a14e36);color:#fff;
        }

        /* Deadline urgent */
        .col-dl span.urgent { color:#DC2626;font-weight:800; }

        /* Days left chip */
        .tbl-days {
          display:inline-flex;align-items:center;
          padding:1px 6px;border-radius:999px;
          font-size:.59rem;font-weight:800;letter-spacing:.3px;text-transform:uppercase;
          background:rgba(217,119,6,.1);color:#D97706;margin-left:5px;
        }
        .tbl-days.urgent { background:#DC2626;color:#fff; }

        /* Status badges */
        .tbl-badge {
          display:inline-flex;align-items:center;gap:5px;
          padding:3px 10px;border-radius:999px;
          font-size:.62rem;font-weight:800;letter-spacing:.45px;text-transform:uppercase;white-space:nowrap;
        }
        .tbl-badge::before {
          content:'';width:5px;height:5px;border-radius:50%;background:currentColor;flex-shrink:0;
        }
        .tbl-badge-live     { color:#059669;background:rgba(5,150,105,.1); }
        .tbl-badge-pending  { color:#D97706;background:rgba(217,119,6,.1); }
        .tbl-badge-closed   { color:#64748B;background:rgba(100,116,139,.1); }
        .tbl-badge-accepted { color:#2c6a54;background:rgba(44,106,84,.1); }
        .tbl-badge-rejected { color:#DC2626;background:rgba(220,38,38,.1); }
        .tbl-badge-live::before { animation:tblblink 1.6s ease-in-out infinite; }
        @keyframes tblblink { 0%,100%{opacity:1} 50%{opacity:.2} }

        /* Action buttons */
        .tbl-actions { display:flex;flex-direction:column;gap:4px;align-items:flex-start; }
        .tbl-btn {
          display:inline-flex;align-items:center;gap:5px;
          padding:5px 11px;border-radius:7px;
          font-size:.68rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;
          color:#fff;background:linear-gradient(135deg,#2c6a54,#1f5742);
          border:0;cursor:pointer;text-decoration:none;
          box-shadow:0 1px 4px rgba(44,106,84,.22);
          transition:background .13s,box-shadow .13s,transform .11s;white-space:nowrap;
        }
        .tbl-btn:hover {
          background:linear-gradient(135deg,#245a46,#1a4a35);
          box-shadow:0 3px 8px rgba(44,106,84,.32);
          transform:translateY(-1px);
        }
        .tbl-btn i { width:12px;height:12px; }
        .tbl-btn-danger { background:linear-gradient(135deg,#DC2626,#991B1B);box-shadow:0 1px 4px rgba(220,38,38,.22); }
        .tbl-btn-danger:hover { box-shadow:0 3px 8px rgba(220,38,38,.32); }
        .tbl-dash { color:rgba(26,20,20,.25);font-size:.78rem; }

        /* Empty state (no tenders at all) */
        .mtl-empty {
          display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;
          padding:60px 30px;
          background:linear-gradient(135deg,#fff 0%,rgba(192,101,74,.03) 100%);
          border:1.5px dashed rgba(192,101,74,.22);border-radius:0 0 12px 12px;
          text-align:center;
        }
        .mtl-empty-icon{width:56px;height:56px;background:rgba(192,101,74,.09);color:#c0654a;border-radius:16px;display:flex;align-items:center;justify-content:center;}
        .mtl-empty-icon i{width:24px;height:24px;}
        .mtl-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:800;color:#1a1414;margin:0;}
        .mtl-empty p{margin:0;font-size:.86rem;color:rgba(26,20,20,.6);line-height:1.55;max-width:480px;}
        .mtl-empty-cta{
          display:inline-flex;align-items:center;gap:7px;padding:11px 20px;border-radius:12px;
          background:linear-gradient(135deg,#2c6a54,#1f5742);color:#FAF9F5;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;
          letter-spacing:.5px;text-transform:uppercase;text-decoration:none;
          box-shadow:0 4px 12px rgba(44,106,84,.25);transition:transform .18s;margin-top:8px;
        }
        .mtl-empty-cta:hover{transform:translateY(-2px);}
        .mtl-empty-cta i{width:14px;height:14px;}

        /* Empty search state (JS-triggered) */
        .mtl-empty-search {
          display:none;flex-direction:column;align-items:center;justify-content:center;gap:12px;
          padding:48px 30px;text-align:center;
          border-top:1px solid rgba(26,20,20,.06);
        }
        .mtl-empty-search.is-shown { display:flex; }
        .mtl-empty-search-icon{width:44px;height:44px;background:rgba(100,116,139,.09);color:#64748B;border-radius:12px;display:flex;align-items:center;justify-content:center;}
        .mtl-empty-search-icon i{width:20px;height:20px;}
        .mtl-empty-search h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:800;color:#1a1414;margin:0;}
        .mtl-empty-search p{margin:0;font-size:.82rem;color:rgba(26,20,20,.55);}
        .mtl-empty-search-cta{
          display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:10px;
          background:rgba(26,20,20,.06);border:0;cursor:pointer;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;
          letter-spacing:.4px;text-transform:uppercase;color:#1a1414;
          transition:background .13s;margin-top:4px;
        }
        .mtl-empty-search-cta:hover{background:rgba(26,20,20,.1);}
        .mtl-empty-search-cta i{width:13px;height:13px;}

        /* Responsive */
        @media(max-width:900px){
          .mtl-priv{display:none;}
          .mtl-table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
          .col-loc,.col-grd,.col-posted{display:none;}
        }
        @media(max-width:600px){
          .col-id,.col-dl{display:none;}
        }
      </style>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- Cancel form -->
<form method="POST" action="<?= APP_URL ?>/api/tenders.php" id="cancelForm" style="display:none;">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="cancel_tender">
  <input type="hidden" name="tender_id" id="cancelTenderId">
</form>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function(){
  /* ── Cancel Modal ──────────────────────────────────────── */
  function openCancelModal(id) {
    document.getElementById('cancelTenderId').value = id;
    const m = document.getElementById('cancelModal');
    m.style.display = 'flex';
  }
  function closeCancelModal() {
    document.getElementById('cancelModal').style.display = 'none';
  }
  window.openCancelModal  = openCancelModal;
  window.closeCancelModal = closeCancelModal;

  document.getElementById('confirmCancelBtn').addEventListener('click', () => {
    document.getElementById('cancelForm').submit();
  });
  document.getElementById('cancelModal').addEventListener('click', e => {
    if (e.target === e.currentTarget) closeCancelModal();
  });

  /* ── Sort & Filter Toolbar ─────────────────────────────── */
  var searchInput  = document.getElementById('mtfSearchInput');
  var searchClear  = document.getElementById('mtfSearchClear');
  var sortSel      = document.getElementById('mtfSortSel');
  var advToggle    = document.getElementById('mtfAdvToggle');
  var advPanel     = document.getElementById('mtfAdvPanel');
  var rows         = document.querySelectorAll('.mtl-row');
  var emptySearch  = document.getElementById('mtlEmptySearch');
  var clearSearch  = document.getElementById('mtlClearSearch');

  /* -- Live search (client-side) ─────────────────────────── */
  var _searchTimer = null;
  function doLiveSearch(val) {
    var q = val.trim().toLowerCase();
    var visCount = 0;
    rows.forEach(function(row) {
      var hay = (row.dataset.mtfSearch || '').toLowerCase();
      var ok  = !q || hay.indexOf(q) !== -1;
      row.classList.toggle('is-hidden', !ok);
      if (ok) visCount++;
    });
    if (emptySearch) {
      emptySearch.classList.toggle('is-shown', rows.length > 0 && visCount === 0);
    }
    if (searchClear) {
      searchClear.style.display = q ? '' : 'none';
    }
  }

  if (searchInput) {
    searchInput.addEventListener('input', function() {
      clearTimeout(_searchTimer);
      var v = this.value;
      _searchTimer = setTimeout(function(){ doLiveSearch(v); }, 180);
    });
    if (searchInput.value.trim()) doLiveSearch(searchInput.value);
  }

  if (searchClear) {
    searchClear.addEventListener('click', function() {
      if (!searchInput) return;
      searchInput.value = '';
      doLiveSearch('');
      var url = new URL(window.location.href);
      url.searchParams.delete('q');
      window.history.replaceState(null, '', url.toString());
    });
  }

  if (clearSearch) {
    clearSearch.addEventListener('click', function() {
      if (searchInput) { searchInput.value = ''; doLiveSearch(''); }
      var url = new URL(window.location.href);
      url.searchParams.delete('q');
      window.history.replaceState(null, '', url.toString());
    });
  }

  /* -- Sort dropdown navigates ─────────────────────────────── */
  if (sortSel) {
    sortSel.addEventListener('change', function() {
      var url = new URL(window.location.href);
      url.searchParams.set('sort', this.value);
      window.location.href = url.toString();
    });
  }

  /* -- Advanced filter panel toggle ────────────────────────── */
  window.mtfToggleAdv = function() {
    if (!advPanel) return;
    var open = advPanel.classList.contains('is-open');
    advPanel.classList.toggle('is-open', !open);
    if (advToggle) {
      advToggle.classList.toggle('is-open', !open);
      advToggle.setAttribute('aria-expanded', String(!open));
    }
  };

  /* Auto-open if active adv filters on load */
  if (advToggle && advToggle.classList.contains('has-active') && advPanel) {
    advPanel.classList.add('is-open');
    advToggle.classList.add('is-open');
    advToggle.setAttribute('aria-expanded', 'true');
  }
})();
</script>
</body>
</html>

