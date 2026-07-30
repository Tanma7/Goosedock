<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db         = getDB();
$uid        = currentUserId();
$user       = currentUser();
$isPrem     = isPremium();
$myCommRate = $isPrem ? (COMMISSION_PREMIUM_PCT / 100) : (COMMISSION_NORMAL_PCT / 100);

/* ── Load tender ─────────────────────────────────────────── */
$tenderId = (int)($_GET['id'] ?? 0);
if (!$tenderId) { setFlash('danger', 'Invalid tender.'); redirect('agency/browse_tenders.php'); }

$stmt = $db->prepare(
    "SELECT t.id, t.title, t.security_type, t.tender_type, t.location, t.city, t.state, t.pincode,
            t.num_guards, t.shift_type, t.special_req, t.value_min, t.value_max,
            t.start_date, t.duration_months, t.deadline, t.deadline_datetime, t.payment_terms, t.is_high_ticket,
            t.status, t.created_at,
            CONCAT('TENDER ID: ', t.public_id) AS anon_client,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count,
            (SELECT id     FROM bids WHERE tender_id = t.id AND agency_id = ? AND status != 'withdrawn' ORDER BY id DESC LIMIT 1) AS my_bid_id,
            (SELECT status FROM bids WHERE tender_id = t.id AND agency_id = ? AND status != 'withdrawn' ORDER BY id DESC LIMIT 1) AS my_bid_status,
            (SELECT quoted_price FROM bids WHERE tender_id = t.id AND agency_id = ? AND status != 'withdrawn' ORDER BY id DESC LIMIT 1) AS my_quoted_price,
            (SELECT gst_inclusive FROM bids WHERE tender_id = t.id AND agency_id = ? AND status != 'withdrawn' ORDER BY id DESC LIMIT 1) AS my_gst_inclusive
     FROM tenders t
     WHERE t.id = ? AND t.status IN ('live', 'accepted', 'closed')"
);
$stmt->execute([$uid, $uid, $uid, $uid, $tenderId]);
$tender = $stmt->fetch();

if (!$tender) { setFlash('danger', 'Tender not found or no longer active.'); redirect('agency/browse_tenders.php'); }

/* ── Block free agencies from high-ticket ────────────────── */
if ($tender['is_high_ticket'] && !$isPrem) {
    setFlash('warning', 'This is a high-ticket tender — only Premium agencies can view and bid on it.');
    redirect('agency/browse_tenders.php');
}

/* ── Deadline helpers ────────────────────────────────────── */
$deadlineVal = $tender['deadline_datetime'] ?? $tender['deadline'];
$daysLeft        = daysUntilDeadline($deadlineVal);
$deadlinePct     = max(0, min(100, round(
    (time() - strtotime($tender['created_at'])) /
    max(1, strtotime($deadlineVal) - strtotime($tender['created_at'])) * 100
)));
$deadlineExpired = isTenderExpired($deadlineVal);

/* ── Shift display map ───────────────────────────────────── */
$shiftMap = [
    'day'    => ['sun',     'Day Shift',   ''],
    'night'  => ['moon',    'Night Shift', ''],
    '24x7'   => ['clock',   '24 × 7',      ''],
    'custom' => ['sliders', 'Custom',      ''],
];
[$shiftIcon, $shiftLabel, $shiftSub] = $shiftMap[$tender['shift_type']] ?? ['clock', ucfirst($tender['shift_type']), ''];

/* ── Parse schedule meta from special_req (shared with admin) ─────────────── */
$meta = parseTenderMeta($tender['special_req'] ?? '');

$flash     = getFlash();
$activeNav = 'browse_tenders';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($tender['title']) ?> — GooseDock</title>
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
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="topbar-title">Tender Detail</div>
          <div class="topbar-sub" style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($tender['title']) ?></div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <?php include __DIR__ . '/../includes/upgrade-ticker.php'; ?>

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-6);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Back link -->
      <a class="td-back" href="browse_tenders.php">
        <i data-lucide="arrow-left"></i> Back to Browse Tenders
      </a>

      <!-- ── Tender hero card — editorial style ─────────────────── -->
      <?php
        $statusBadge = $deadlineExpired
          ? ['Deadline Passed', '#dc2626', 'rgba(220,38,38,.08)', 'clock']
          : ($daysLeft <= 3 ? ['Closing Soon · ' . $daysLeft . 'd', '#dc2626', 'rgba(220,38,38,.08)', 'flame']
            : ($daysLeft <= 7 ? [$daysLeft . ' Days Left', '#d97706', 'rgba(217,119,6,.10)', 'timer']
              : ['Open · ' . $daysLeft . 'd', '#059669', 'rgba(5,150,105,.10)', 'check-circle-2']));
      ?>
      <div class="td-hero">
        <div class="td-hero-head">
          <span class="td-hero-icon">
            <!-- 3D document with folded corner -->
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <defs>
                <linearGradient id="tdDoc-body" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#4ea888"/><stop offset="60%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#1d4a3a"/>
                </linearGradient>
                <linearGradient id="tdDoc-fold" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#1d4a3a"/><stop offset="100%" stop-color="#13322a"/>
                </linearGradient>
              </defs>
              <ellipse cx="12" cy="21.2" rx="6" ry=".7" fill="rgba(0,0,0,.22)"/>
              <path d="M5.5 2.5 H14 L18.5 7 V20 a1.5 1.5 0 0 1-1.5 1.5 H5.5 a1.5 1.5 0 0 1-1.5-1.5 V4 a1.5 1.5 0 0 1 1.5-1.5 z" fill="url(#tdDoc-body)" stroke="#0d2820" stroke-width=".5"/>
              <path d="M14 2.5 V7 H18.5 Z" fill="url(#tdDoc-fold)" stroke="#0d2820" stroke-width=".5"/>
              <line x1="6.5" y1="12" x2="14.5" y2="12" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round"/>
              <line x1="6.5" y1="15" x2="16" y2="15" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".85"/>
              <line x1="6.5" y1="18" x2="13" y2="18" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".7"/>
            </svg>
          </span>
          <div class="td-hero-titles">
            <div class="td-hero-kicker-row">
              <span class="td-hero-kicker"><span class="td-hero-dot"></span> <?= e($tender['anon_client']) ?></span>
              <?php if ($tender['is_high_ticket']): ?>
                <span class="td-hero-ht"><i data-lucide="star"></i>HIGH-TICKET</span>
              <?php endif; ?>
            </div>
            <h1 class="td-hero-name"><?= e($tender['title']) ?></h1>
          </div>
          <span class="td-hero-status" style="color:<?= $statusBadge[1] ?>;background:<?= $statusBadge[2] ?>;border-color:<?= $statusBadge[1] ?>">
            <i data-lucide="<?= $statusBadge[3] ?>"></i><?= $statusBadge[0] ?>
          </span>
        </div>

        <?php
          $perGuardMin = $tender['num_guards'] > 0 ? (float)$tender['value_min'] / $tender['num_guards'] : 0;
          $perGuardMax = $tender['num_guards'] > 0 ? (float)$tender['value_max'] / $tender['num_guards'] : 0;
          $perGuardFixed = (abs($perGuardMin - $perGuardMax) < 0.5);
        ?>
        <div class="td-hero-metrics">
          <!-- Security Type -->
          <div class="td-hero-metric">
            <span class="td-hero-mico td-hero-mico-sage">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="tdShield-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4ea888"/><stop offset="60%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#13322a"/></linearGradient></defs>
                <ellipse cx="8" cy="14.4" rx="2.8" ry=".5" fill="rgba(0,0,0,.24)"/>
                <path d="M8 1.5l5 1.6v4.4c0 3.4-2.2 5.4-5 6.5-2.8-1.1-5-3.1-5-6.5V3.1z" fill="url(#tdShield-g)" stroke="#0a1f18" stroke-width=".4"/>
                <path d="M5.5 7.6l1.8 2 3-3.6" fill="none" stroke="#FFD79E" stroke-width="1.1" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </span>
            <div class="td-hero-mtxt"><span class="td-hero-mlbl">Security Type</span><span class="td-hero-mval"><?= e($tender['security_type']) ?></span></div>
          </div>
          <!-- Guards Needed -->
          <div class="td-hero-metric">
            <span class="td-hero-mico td-hero-mico-ink">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="tdHelm-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4a4a4a"/><stop offset="60%" stop-color="#1a1414"/><stop offset="100%" stop-color="#000"/></linearGradient></defs>
                <ellipse cx="8" cy="13.6" rx="3.8" ry=".5" fill="rgba(0,0,0,.28)"/>
                <path d="M3 9 a5 5 0 0 1 10 0 v2 H3 z" fill="url(#tdHelm-g)" stroke="#000" stroke-width=".4"/>
                <rect x="3" y="10.4" width="10" height="2" fill="#1a1414" stroke="#000" stroke-width=".4"/>
                <circle cx="8" cy="6.6" r="1.1" fill="#FFD79E" stroke="#7d3a25" stroke-width=".3"/>
              </svg>
            </span>
            <div class="td-hero-mtxt"><span class="td-hero-mlbl">Guards Needed</span><span class="td-hero-mval"><?= (int)$tender['num_guards'] ?> guard<?= $tender['num_guards'] > 1 ? 's' : '' ?></span></div>
          </div>
          <!-- Service Start Date -->
          <div class="td-hero-metric">
            <span class="td-hero-mico td-hero-mico-amber">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="tdCal-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#fbbf24"/><stop offset="60%" stop-color="#d97706"/><stop offset="100%" stop-color="#7a4408"/></linearGradient></defs>
                <ellipse cx="8" cy="14.4" rx="3" ry=".5" fill="rgba(0,0,0,.24)"/>
                <rect x="2" y="3.6" width="12" height="10" rx="1" fill="url(#tdCal-g)" stroke="#5a2e08" stroke-width=".4"/>
                <rect x="2" y="3.6" width="12" height="3" rx="1" fill="#7a4408" stroke="#5a2e08" stroke-width=".4"/>
                <rect x="4" y="2.4" width="1.2" height="2.6" fill="#5a2e08"/>
                <rect x="10.8" y="2.4" width="1.2" height="2.6" fill="#5a2e08"/>
              </svg>
            </span>
            <div class="td-hero-mtxt"><span class="td-hero-mlbl">Service Start</span><span class="td-hero-mval"><?= $tender['start_date'] ? date('d M Y', strtotime($tender['start_date'])) : 'TBD' ?></span></div>
          </div>
          <!-- Posted Date -->
          <div class="td-hero-metric">
            <span class="td-hero-mico td-hero-mico-sage">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="tdClk-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4ea888"/><stop offset="60%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#13322a"/></linearGradient></defs>
                <ellipse cx="8" cy="14.2" rx="3.6" ry=".5" fill="rgba(0,0,0,.24)"/>
                <circle cx="8" cy="8" r="6" fill="url(#tdClk-g)" stroke="#0a1f18" stroke-width=".4"/>
                <path d="M8 4 V8 L10.6 9.6" fill="none" stroke="#FFD79E" stroke-width="1.1" stroke-linecap="round"/>
              </svg>
            </span>
            <div class="td-hero-mtxt"><span class="td-hero-mlbl">Posted Date</span><span class="td-hero-mval"><?= date('d M Y', strtotime($tender['created_at'])) ?></span></div>
          </div>
          <!-- Budget per Guard per Month -->
          <div class="td-hero-metric">
            <span class="td-hero-mico td-hero-mico-coral">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="tdRupee-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#e98864"/><stop offset="60%" stop-color="#c0654a"/><stop offset="100%" stop-color="#7d3a25"/></linearGradient></defs>
                <ellipse cx="8" cy="14.4" rx="4" ry=".5" fill="rgba(0,0,0,.26)"/>
                <circle cx="8" cy="8" r="6" fill="url(#tdRupee-g)" stroke="#5a2a1a" stroke-width=".4"/>
                <path d="M5.4 5.2 H10.6 M5.4 7 H10.6 M5.4 5.2 c2.4 0 3.2 1.6 3.2 2.8 c0 1.2-.8 2.6-3.2 2.6 L10 13" fill="none" stroke="#FFD79E" stroke-width="1.05" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </span>
            <div class="td-hero-mtxt">
              <span class="td-hero-mlbl">Budget / Guard / Mo</span>
              <span class="td-hero-mval" style="color:#c0654a;">
                <?php if ($perGuardFixed): ?>
                  &#8377;<?= number_format($perGuardMin) ?>
                <?php else: ?>
                  &#8377;<?= number_format($perGuardMin) ?>–<?= number_format($perGuardMax) ?>
                <?php endif; ?>
              </span>
            </div>
          </div>
          <!-- Bids Received counter -->
          <div class="td-hero-counter" title="<?= (int)$tender['bid_count'] ?> bid<?= $tender['bid_count'] !== 1 ? 's' : '' ?> received">
            <div class="td-hero-counter-circle"><?= (int)$tender['bid_count'] ?></div>
            <div class="td-hero-counter-lbl">Bids</div>
          </div>
        </div>
      </div>

      <style>
        .td-back{
          display:inline-flex;align-items:center;gap:8px;
          padding:8px 16px;margin-bottom:20px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.7rem;font-weight:800;
          letter-spacing:.7px;text-transform:uppercase;
          color:#2c6a54;background:rgba(44,106,84,.06);
          border:1px solid rgba(44,106,84,.18);border-radius:0;
          text-decoration:none;transition:all .18s;
        }
        .td-back:hover{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
        .td-back i{width:13px;height:13px;transition:transform .15s}
        .td-back:hover i{transform:translateX(-3px)}

        .td-hero{
          position:relative;
          background:linear-gradient(135deg,#fffefa 0%,#fff 50%,rgba(192,101,74,.04) 100%);
          border:1px solid rgba(26,20,20,.08);
          border-left:4px solid #2c6a54;
          border-radius:0;
          padding:18px 20px;margin-bottom:20px;
          box-shadow:0 4px 12px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
          overflow:hidden;
        }
        .td-hero::before{
          content:'';position:absolute;top:-40px;right:-40px;width:180px;height:180px;
          background:radial-gradient(circle,rgba(192,101,74,.07) 0%,transparent 60%);
          pointer-events:none;
        }
        .td-hero-head{display:flex;align-items:flex-start;gap:13px;margin-bottom:16px;flex-wrap:wrap;position:relative;z-index:1}
        .td-hero-icon{
          width:44px;height:44px;border-radius:0;flex-shrink:0;
          background:rgba(44,106,84,.10);border:1px solid rgba(44,106,84,.18);
          display:flex;align-items:center;justify-content:center;
        }
        .td-hero-icon svg{width:26px;height:26px;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.2))}
        .td-hero-titles{flex:1;min-width:0}
        .td-hero-kicker-row{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-bottom:3px}
        .td-hero-kicker{
          display:inline-flex;align-items:center;gap:5px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.55rem;font-weight:800;letter-spacing:1.3px;text-transform:uppercase;
          color:#c0654a;
        }
        .td-hero-dot{width:5px;height:5px;background:#c0654a;border-radius:50%;box-shadow:0 0 0 3px rgba(192,101,74,.2)}
        .td-hero-ht{
          display:inline-flex;align-items:center;gap:3px;
          padding:2px 7px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.5rem;font-weight:900;
          letter-spacing:.6px;text-transform:uppercase;
          color:#FAF9F5;background:linear-gradient(180deg,#c0654a,#a14e36);
          box-shadow:0 2px 4px rgba(192,101,74,.3);
        }
        .td-hero-ht i{width:8px;height:8px;fill:currentColor}
        .td-hero-name{
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:1.3rem;font-weight:900;color:#1a1414;
          line-height:1.2;letter-spacing:-.6px;margin:0;
        }
        .td-hero-status{
          display:inline-flex;align-items:center;gap:5px;
          padding:4px 10px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.6rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;
          border-radius:0;border:1.5px solid;
          flex-shrink:0;white-space:nowrap;
        }
        .td-hero-status i,.td-hero-status svg{width:11px;height:11px}

        .td-hero-metrics{
          display:flex;flex-wrap:wrap;gap:8px;align-items:stretch;
          position:relative;z-index:1;
        }
        .td-hero-metric{
          flex:1 1 0;min-width:130px;
          display:flex;align-items:center;gap:9px;
          padding:9px 11px;
          background:#fff;
          border:1px solid rgba(44,106,84,.12);
          border-radius:0;
          transition:all .22s;
          box-shadow:0 1px 2px rgba(0,0,0,.03);
        }
        .td-hero-metric:hover{transform:translateY(-1px);border-color:rgba(192,101,74,.3);box-shadow:0 4px 10px rgba(44,106,84,.1)}
        .td-hero-mico{
          width:28px;height:28px;flex-shrink:0;
          display:flex;align-items:center;justify-content:center;
          border-radius:0;
        }
        .td-hero-mico svg{width:19px;height:19px;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.2))}
        .td-hero-mico-coral{background:rgba(192,101,74,.1)}
        .td-hero-mico-sage{background:rgba(44,106,84,.1)}
        .td-hero-mico-amber{background:rgba(217,119,6,.1)}
        .td-hero-mico-ink{background:rgba(26,20,20,.08)}
        .td-hero-mtxt{min-width:0;display:flex;flex-direction:column;gap:1px}
        .td-hero-mlbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.5rem;font-weight:800;letter-spacing:.85px;text-transform:uppercase;color:rgba(26,20,20,.5)}
        .td-hero-mval{font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;color:#1a1414;line-height:1.15;letter-spacing:-.2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

        /* Bids counter circle — coral pill at end of row */
        .td-hero-counter{
          flex:0 0 auto;
          display:flex;flex-direction:column;align-items:center;justify-content:center;
          padding:7px 18px;
          background:linear-gradient(180deg,#c0654a 0%,#a14e36 100%);
          border:1px solid #8a3e29;border-radius:0;
          color:#FAF9F5;
          box-shadow:0 3px 8px rgba(192,101,74,.28),inset 0 1px 0 rgba(255,255,255,.18);
        }
        .td-hero-counter-circle{
          width:38px;height:38px;border-radius:50% !important;
          background:rgba(255,255,255,.18);
          border:2px solid rgba(255,255,255,.55);
          display:flex;align-items:center;justify-content:center;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:1.1rem;font-weight:900;color:#FAF9F5;line-height:1;
          margin-bottom:5px;
          box-shadow:inset 0 1px 2px rgba(0,0,0,.18),0 1px 2px rgba(0,0,0,.1);
          text-shadow:0 1px 1px rgba(0,0,0,.2);
        }
        .td-hero-counter-lbl{
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.55rem;font-weight:800;letter-spacing:1.3px;text-transform:uppercase;
          color:#FAF9F5;
        }

        @media(max-width:900px){
          .td-hero-metric{flex:1 1 calc(33% - 7px)}
        }
        @media(max-width:600px){
          .td-hero-metric{flex:1 1 calc(50% - 7px)}
          .td-hero-counter{flex:1 1 100%;flex-direction:row;gap:10px;padding:8px 14px}
          .td-hero-counter-circle{margin-bottom:0}
        }
        @media(max-width:768px){
          .td-hero{padding:12px 14px}
          .td-hero-name{font-size:1rem}
          .td-hero-icon{width:34px;height:34px}
          .td-hero-icon svg{width:20px;height:20px}
        }
      </style>

      <!-- Two-column detail layout -->
      <div style="display:grid;grid-template-columns:1fr 320px;gap:18px;align-items:flex-start;">

        <!-- ── Left: full details ── -->
        <div>

          <!-- Location & Schedule -->
          <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-5);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="map-pin" style="width:17px;height:17px;color:var(--accent);"></i> Location &amp; Schedule
            </div>
            <div class="ls-grid" style="display:grid;grid-template-columns:repeat(2,1fr);gap:14px;">
              <!-- Area / Locality -->
              <div class="ls-cell">
                <span class="ls-mico ls-mico-coral">
                  <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <defs><linearGradient id="lsPin-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#e98864"/><stop offset="60%" stop-color="#c0654a"/><stop offset="100%" stop-color="#7d3a25"/></linearGradient></defs>
                    <ellipse cx="8" cy="14.4" rx="2.4" ry=".55" fill="rgba(0,0,0,.28)"/>
                    <path d="M8 1.5c2.6 0 4.6 2 4.6 4.6 0 3-3.4 6.6-4.6 7.9-1.2-1.3-4.6-4.9-4.6-7.9 0-2.6 2-4.6 4.6-4.6z" fill="url(#lsPin-g)" stroke="#5a2a1a" stroke-width=".4"/>
                    <circle cx="8" cy="6.1" r="1.7" fill="#fff7ed" stroke="#7d3a25" stroke-width=".35"/>
                  </svg>
                </span>
                <div class="ls-mtxt">
                  <span class="ls-mlbl">Area / Locality</span>
                  <span class="ls-mval"><?= e($tender['location'] ?: '—') ?></span>
                </div>
              </div>
              <!-- City & State -->
              <div class="ls-cell">
                <span class="ls-mico ls-mico-sage">
                  <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <defs><linearGradient id="lsMap-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4ea888"/><stop offset="60%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#13322a"/></linearGradient></defs>
                    <ellipse cx="8" cy="14.4" rx="4" ry=".5" fill="rgba(0,0,0,.24)"/>
                    <path d="M2 4 L6 2.5 L10 4 L14 2.5 V12 L10 13.5 L6 12 L2 13.5 Z" fill="url(#lsMap-g)" stroke="#0a1f18" stroke-width=".4"/>
                    <path d="M6 2.5 V12 M10 4 V13.5" stroke="#13322a" stroke-width=".4" opacity=".65"/>
                    <circle cx="8" cy="6.5" r="1.1" fill="#FFD79E" stroke="#7d3a25" stroke-width=".3"/>
                  </svg>
                </span>
                <div class="ls-mtxt">
                  <span class="ls-mlbl">City &amp; State</span>
                  <span class="ls-mval"><?= e($tender['city']) ?><?= $tender['state'] ? ', ' . e($tender['state']) : '' ?><?= !empty($tender['pincode']) ? ' - ' . e($tender['pincode']) : '' ?></span>
                </div>
              </div>
              <!-- Service Start Date -->
              <div class="ls-cell">
                <span class="ls-mico ls-mico-amber">
                  <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <defs><linearGradient id="lsCal-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#fbbf24"/><stop offset="60%" stop-color="#d97706"/><stop offset="100%" stop-color="#7a4408"/></linearGradient></defs>
                    <ellipse cx="8" cy="14.4" rx="3" ry=".5" fill="rgba(0,0,0,.24)"/>
                    <rect x="2" y="3.6" width="12" height="10" rx="1" fill="url(#lsCal-g)" stroke="#5a2e08" stroke-width=".4"/>
                    <rect x="2" y="3.6" width="12" height="3" rx="1" fill="#7a4408" stroke="#5a2e08" stroke-width=".4"/>
                    <rect x="4" y="2.4" width="1.2" height="2.6" fill="#5a2e08"/>
                    <rect x="10.8" y="2.4" width="1.2" height="2.6" fill="#5a2e08"/>
                  </svg>
                </span>
                <div class="ls-mtxt">
                  <span class="ls-mlbl">Service Start Date</span>
                  <span class="ls-mval"><?= $tender['start_date'] ? date('d M Y', strtotime($tender['start_date'])) : 'TBD' ?></span>
                </div>
              </div>
              <!-- Duration / Type -->
              <?php $isPermanent = ($tender['tender_type'] ?? 'permanent') !== 'temporary'; ?>
              <div class="ls-cell">
                <span class="ls-mico ls-mico-sage">
                  <?php if ($isPermanent): ?>
                  <!-- Recurring / Refresh icon for monthly recurring -->
                  <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <defs><linearGradient id="lsRec-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4ea888"/><stop offset="60%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#13322a"/></linearGradient></defs>
                    <ellipse cx="8" cy="14.2" rx="3.6" ry=".5" fill="rgba(0,0,0,.24)"/>
                    <path d="M3 8a5 5 0 0 1 8.4-3.6 L13 3 v4 H9 l1.4-1.4 A3.5 3.5 0 1 0 11.5 8 z" fill="url(#lsRec-g)" stroke="#0a1f18" stroke-width=".4"/>
                    <path d="M13 8a5 5 0 0 1-8.4 3.6 L3 13 V9 h4 l-1.4 1.4 A3.5 3.5 0 1 0 4.5 8 z" fill="url(#lsRec-g)" stroke="#0a1f18" stroke-width=".4" opacity=".85"/>
                  </svg>
                  <?php else: ?>
                  <!-- Hourglass / Clock for fixed duration -->
                  <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <defs><linearGradient id="lsClk-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4ea888"/><stop offset="60%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#13322a"/></linearGradient></defs>
                    <ellipse cx="8" cy="14.2" rx="3.6" ry=".5" fill="rgba(0,0,0,.24)"/>
                    <circle cx="8" cy="8" r="6" fill="url(#lsClk-g)" stroke="#0a1f18" stroke-width=".4"/>
                    <path d="M8 4 V8 L10.6 9.6" fill="none" stroke="#FFD79E" stroke-width="1.1" stroke-linecap="round"/>
                  </svg>
                  <?php endif; ?>
                </span>
                <div class="ls-mtxt">
                  <?php if ($isPermanent): ?>
                    <span class="ls-mlbl">Type</span>
                    <span class="ls-mval" style="color:#c0654a;">Monthly Recurring</span>
                  <?php else: ?>
                    <span class="ls-mlbl">Contract Duration</span>
                    <span class="ls-mval"><?= (int)$tender['duration_months'] ?> month<?= $tender['duration_months'] > 1 ? 's' : '' ?></span>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <style>
              .ls-cell{
                display:flex;align-items:center;gap:9px;
                padding:8px 10px;background:#fff;
                border:1px solid rgba(44,106,84,.12);
                border-radius:0;
                box-shadow:0 1px 2px rgba(0,0,0,.03);
                transition:all .2s;
              }
              .ls-cell:hover{transform:translateY(-1px);border-color:rgba(192,101,74,.3);box-shadow:0 4px 10px rgba(44,106,84,.1)}
              .ls-mico{
                width:28px;height:28px;flex-shrink:0;
                display:flex;align-items:center;justify-content:center;
                border-radius:0;
              }
              .ls-mico svg{width:20px;height:20px;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.22))}
              .ls-mico-coral{background:rgba(192,101,74,.10)}
              .ls-mico-sage{background:rgba(44,106,84,.10)}
              .ls-mico-amber{background:rgba(217,119,6,.10)}
              .ls-mtxt{min-width:0;display:flex;flex-direction:column;gap:1px}
              .ls-mlbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:rgba(26,20,20,.5)}
              .ls-mval{font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;color:#1a1414;line-height:1.15;letter-spacing:-.2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
              @media(max-width:560px){
                .ls-grid{grid-template-columns:1fr !important}
              }
            </style>
          </div>

          <!-- Staffing Requirements -->
          <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-5);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="users" style="width:17px;height:17px;color:var(--accent);"></i> Staffing Requirements
            </div>
            <?php
              $tType = $tender['tender_type'] ?? 'permanent';
              $tTypeIcon = $tType === 'temporary' ? 'calendar-clock' : 'briefcase';
              $tTypeLabel = $tType === 'temporary' ? 'Temporary' : 'Permanent';
              $tTypeSub = $tType === 'temporary' ? 'Short-term / event-based' : 'Long-term / ongoing';
              $tTypeColor = $tType === 'temporary' ? '#c0654a' : '#2c6a54';
            ?>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:var(--space-5);margin-bottom:var(--space-5);">
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Guards Required</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= $tender['num_guards'] ?> Guard<?= $tender['num_guards'] > 1 ? 's' : '' ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Security Type</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= e($tender['security_type']) ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Engagement</div>
                <div style="display:inline-flex;align-items:center;gap:6px;font-size:var(--text-base);font-weight:700;color:<?= $tTypeColor ?>;">
                  <i data-lucide="<?= $tTypeIcon ?>" style="width:15px;height:15px;"></i>
                  <?= $tTypeLabel ?>
                </div>
                <div style="font-size:.7rem;color:var(--gray-400);margin-top:2px;"><?= $tTypeSub ?></div>
              </div>
            </div>
            <?php if (!empty($meta['rows']) || !empty($meta['chips'])): ?>
            <div style="margin-top:var(--space-5);">
              <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-3);">Requirement Details<?= $meta['scheduleHead'] ? ' — ' . e($meta['scheduleHead']) : '' ?></div>

              <?php if (!empty($meta['chips'])): ?>
                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:var(--space-4);">
                  <?php if ($meta['tag']): ?>
                    <span style="display:inline-flex;align-items:center;gap:5px;padding:5px 11px;background:linear-gradient(180deg,#2c6a54,#1f5742);border:1px solid #1f5742;color:#FFD79E;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;border-radius:4px;"><?= e($meta['tag']) ?></span>
                  <?php endif; ?>
                  <?php foreach ($meta['chips'] as $c): if($c==='') continue; ?>
                    <span style="display:inline-flex;align-items:center;gap:5px;padding:5px 11px;background:rgba(192,101,74,.1);border:1px solid rgba(192,101,74,.35);color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;border-radius:4px;"><?= e($c) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($meta['parseOk'] && !empty($meta['rows'])): ?>
                <div class="td-sched-wrap">
                  <table class="td-sched">
                    <thead>
                      <tr>
                        <th>#</th><th>Work Period</th><th>Guards</th>
                        <th>Shift</th><th>Duty Timing</th><th>Rate</th><th class="td-num">Subtotal</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($meta['rows'] as $r): ?>
                        <tr>
                          <td><span class="td-rownum"><?= e($r['n'] ?: '–') ?></span></td>
                          <td><?= e($r['period'] ?: '—') ?></td>
                          <td><strong><?= e($r['guards'] ?: '—') ?></strong> guard<?= $r['guards'] === '1' ? '' : 's' ?></td>
                          <td><?= e($r['duty'] ?: '—') ?></td>
                          <td><span class="td-timing"><?= e($r['timing'] ?: '—') ?></span></td>
                          <td><?= e($r['rate'] ?: '—') ?></td>
                          <td class="td-num"><strong><?= e($r['total'] ?: '—') ?></strong></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <style>
                  .td-sched-wrap{overflow-x:auto;border:1px solid rgba(44,106,84,.15);border-radius:6px;background:#fff;box-shadow:0 4px 14px rgba(0,0,0,.04)}
                  .td-sched{width:100%;border-collapse:collapse;font-family:'Inter',sans-serif;font-size:.8rem;color:#1a1414}
                  .td-sched thead th{text-align:left;white-space:nowrap;padding:9px 12px;background:linear-gradient(180deg,#2c6a54,#235640);color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase}
                  .td-sched tbody td{padding:10px 12px;border-top:1px solid rgba(44,106,84,.1);vertical-align:middle;line-height:1.35}
                  .td-sched tbody tr:nth-child(even) td{background:rgba(44,106,84,.03)}
                  .td-sched .td-num{text-align:right;white-space:nowrap}
                  .td-sched .td-num strong{color:#2c6a54;font-weight:900}
                  .td-rownum{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#c0654a;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800}
                  .td-timing{display:inline-block;padding:2px 8px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.18);border-radius:4px;font-weight:600;white-space:nowrap}
                </style>
              <?php endif; ?>
            </div>
            <?php elseif (!empty($tender['special_req'])): ?>
            <div style="margin-top:var(--space-5);">
              <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-3);">Special Requirements</div>
              <div style="background:var(--gray-50);border-left:3px solid var(--accent);border-radius:0;padding:var(--space-4) var(--space-5);font-size:var(--text-sm);color:var(--gray-700);line-height:1.7;">
                <?= nl2br(e($tender['special_req'])) ?>
              </div>
            </div>
            <?php else: ?>
            <p style="margin-top:var(--space-4);font-size:var(--text-sm);color:var(--gray-400);display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="info" style="width:14px;height:14px;"></i> No special requirements specified.
            </p>
            <?php endif; ?>
          </div>

        </div><!-- /left -->

        <!-- ── Right sidebar — Tender Snapshot + Budget Breakdown + Bid action ── -->
        <?php
          $isFixedBudget = (float)$tender['value_min'] === (float)$tender['value_max'];
          // Prefer the parsed schedule breakdown (same as admin); fall back to the
          // stored budget with the legacy GST-inclusive assumption for old tenders.
          if (!empty($meta['rows']) && $meta['base'] > 0) {
              $basePrice    = $meta['base'];
              $gstAmount    = $meta['gst'];
              $budgetTotal  = $meta['grand'];
              $gstInclusive = $meta['gstIncluded'];
              $isMonthly    = $meta['isMonthly'];
          } else {
              $budgetTotal  = (float)$tender['value_max'];
              $basePrice    = $budgetTotal / 1.18;
              $gstAmount    = $budgetTotal - $basePrice;
              $gstInclusive = true;
              $isMonthly    = strtolower($tender['tender_type'] ?? '') !== 'temporary';
          }
          $moSuffix = $isMonthly ? ' / mo' : '';
          $ptLabels = [
              'immediate'     => ['Immediate',       'Within 24 hrs of completion'],
              'net_7'         => ['Within 7 Days',   'Net-7 — week of completion'],
              'net_15'        => ['Within 15 Days',  'Net-15 — fortnightly cycle'],
              'net_30'        => ['Within 30 Days',  'Net-30 — most common term'],
              'monthly'       => ['Monthly Billing', 'For permanent / long-term'],
              'on_completion' => ['On Completion',   'Lump-sum at project end'],
          ];
          $ptKey = $tender['payment_terms'] ?? 'net_30';
          $pt    = $ptLabels[$ptKey] ?? $ptLabels['net_30'];
          $dlColor = $deadlineExpired ? 'var(--danger)' : ($daysLeft <= 3 ? 'var(--danger)' : ($daysLeft <= 7 ? '#d97706' : 'var(--success)'));
        ?>
        <div>

          <!-- ── Block 1: Deadline & Terms ── -->
          <div class="panel" style="margin-bottom:var(--space-4);">
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--primary);display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="clock" style="width:15px;height:15px;color:var(--accent);"></i> Deadline &amp; Terms
            </div>

            <!-- Deadline block -->
            <div style="padding:4px 0 6px;">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:6px;">
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:rgba(26,20,20,.55);">Bid Deadline</span>
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:700;color:rgba(26,20,20,.7);"><?= formatDeadlineDisplay($deadlineVal) ?></span>
              </div>
              <div style="display:flex;align-items:baseline;gap:6px;margin-bottom:8px;">
                <?php if ($deadlineExpired): ?>
                  <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;color:<?= $dlColor ?>;letter-spacing:-.3px;">Passed</span>
                <?php else: ?>
                  <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.7rem;font-weight:900;color:<?= $dlColor ?>;line-height:1;letter-spacing:-.6px;"><?= $daysLeft ?></span>
                  <span style="font-family:'Inter',sans-serif;font-size:.78rem;color:rgba(26,20,20,.55);font-weight:600;">day<?= $daysLeft !== 1 ? 's' : '' ?> remaining</span>
                <?php endif; ?>
              </div>
              <div style="background:rgba(26,20,20,.07);border-radius:0;height:5px;overflow:hidden;">
                <div style="height:100%;border-radius:0;background:<?= $dlColor ?>;width:<?= $deadlinePct ?>%;transition:width .3s;"></div>
              </div>
            </div>

            <!-- Payment row -->
            <div style="margin:14px -14px -14px;border-top:1px dashed rgba(26,20,20,.16);padding:11px 14px;display:flex;align-items:center;gap:10px;background:rgba(44,106,84,.025);">
              <i data-lucide="credit-card" style="width:13px;height:13px;color:rgba(26,20,20,.55);flex-shrink:0;"></i>
              <div style="flex:1;min-width:0;">
                <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:rgba(26,20,20,.55);">Payment Release</div>
                <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#1a1414;letter-spacing:-.1px;margin-top:1px;"><?= e($pt[0]) ?></div>
              </div>
            </div>
          </div>

          <!-- ── Block 2: Budget Breakdown (merged Grand Total + GST split) ── -->
          <div class="panel" style="margin-bottom:var(--space-4);">
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--primary);display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="indian-rupee" style="width:15px;height:15px;color:var(--accent);"></i> Budget Breakdown
            </div>
            <div class="bd-grid">
              <div class="bd-row">
                <span class="bd-lbl">Base Price <span class="bd-sub">GST-excl<?= $moSuffix ? ' · / mo' : '' ?></span></span>
                <span class="bd-val">&#8377;<?= number_format($basePrice, 0) ?></span>
              </div>
              <?php if ($gstInclusive): ?>
              <div class="bd-row">
                <span class="bd-lbl">GST <span class="bd-sub">@ 18%</span></span>
                <span class="bd-val">+ &#8377;<?= number_format($gstAmount, 0) ?></span>
              </div>
              <?php else: ?>
              <div class="bd-row">
                <span class="bd-lbl">GST <span class="bd-sub">excluded</span></span>
                <span class="bd-val" style="font-size:.72rem;color:#c0654a;">Added separately</span>
              </div>
              <?php endif; ?>
              <div class="bd-row bd-row-total">
                <span class="bd-lbl">Grand Total <span class="bd-sub"><?= $gstInclusive ? 'inclusive' : 'base' ?></span></span>
                <span class="bd-val">&#8377;<?= number_format($budgetTotal, 0) ?><?= e($moSuffix) ?></span>
              </div>
            </div>
            <style>
              .bd-grid{display:flex;flex-direction:column;gap:0;border:1px solid rgba(44,106,84,.14);background:#fff;margin:0 -1px}
              .bd-row{
                display:flex;align-items:center;justify-content:space-between;
                padding:10px 13px;border-bottom:1px dashed rgba(44,106,84,.16);
                font-family:'Plus Jakarta Sans',sans-serif;
              }
              .bd-row:last-child{border-bottom:none}
              .bd-lbl{font-size:.74rem;font-weight:700;color:#1a1414;letter-spacing:.2px}
              .bd-sub{font-size:.6rem;font-weight:600;color:rgba(26,20,20,.5);margin-left:4px;letter-spacing:.4px;text-transform:uppercase}
              .bd-val{font-size:.95rem;font-weight:800;color:#2c6a54;letter-spacing:-.2px}
              .bd-row-total{
                background:linear-gradient(180deg,rgba(192,101,74,.12),rgba(192,101,74,.05));
                border-top:2px solid #c0654a;
                padding:12px 13px;
              }
              .bd-row-total .bd-lbl{color:#1a1414;font-size:.78rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase}
              .bd-row-total .bd-val{color:#c0654a;font-size:1.1rem}
            </style>
          </div>

          <!-- ── Standalone bid action (no panel wrapper) ── -->
          <?php if ($tender['my_bid_id'] && $tender['my_bid_status'] !== 'withdrawn'): ?>
          <!-- Already bid -->
          <div style="border-radius:0;padding:var(--space-4);margin-bottom:var(--space-3);text-align:center;border:2px solid var(--success);background:var(--success-light);">
            <i data-lucide="check-circle-2" style="width:28px;height:28px;color:var(--success);margin-bottom:var(--space-2);"></i>
            <strong style="display:block;font-size:var(--text-base);color:var(--primary);margin-bottom:var(--space-1);">Bid Submitted</strong>
            <span style="font-size:var(--text-sm);color:var(--gray-500);">&#8377;<?= number_format(calculateEffectiveBidTotal($tender['my_quoted_price'], $tender['my_gst_inclusive'] ?? 0, $myCommRate)) ?> / month</span>
          </div>
          <div style="display:flex;align-items:center;justify-content:center;gap:var(--space-2);margin-bottom:var(--space-3);">
            <?php
            $bsMap = [
              'submitted'   => ['warning', 'Under Review'],
              'shortlisted' => ['warning', 'Shortlisted'],
              'accepted'    => ['success', 'Accepted'],
              'rejected'    => ['danger',  'Not Selected'],
            ];
            [$bsColor, $bsLabel] = $bsMap[$tender['my_bid_status']] ?? ['info', ucfirst($tender['my_bid_status'])];
            ?>
            <span class="badge badge-<?= $bsColor ?>"><?= $bsLabel ?></span>
          </div>
          <?php if ($tender['status'] !== 'live'): ?>
          <div style="text-align:center;padding:var(--space-4);color:var(--gray-500);background:#fff;border:1px solid rgba(26,20,20,.08);">
            <i data-lucide="lock" style="width:28px;height:28px;opacity:.35;display:block;margin:0 auto var(--space-2);"></i>
            <p style="font-size:var(--text-sm);margin:0;font-weight:600;color:#1a1414;">Tender Closed</p>
            <p style="font-size:.75rem;margin:2px 0 0;color:rgba(26,20,20,.6);">This tender is no longer accepting bids.</p>
          </div>

          <?php elseif (!$deadlineExpired): ?>
          <a href="submit_bid.php?tender_id=<?= $tenderId ?>&edit=1" class="btn btn-outline" style="width:100%;justify-content:center;display:flex;align-items:center;gap:var(--space-2);">
            <i data-lucide="pencil" style="width:14px;height:14px;"></i> Edit My Bid
          </a>
          <?php endif; ?>

          <?php elseif ($tender['status'] !== 'live'): ?>
          <div style="text-align:center;padding:var(--space-4);color:var(--gray-500);background:#fff;border:1px solid rgba(26,20,20,.08);">
            <i data-lucide="lock" style="width:28px;height:28px;opacity:.35;display:block;margin:0 auto var(--space-2);"></i>
            <p style="font-size:var(--text-sm);margin:0;font-weight:600;color:#1a1414;">Tender Closed</p>
            <p style="font-size:.75rem;margin:2px 0 0;color:rgba(26,20,20,.6);">This tender is no longer accepting bids.</p>
          </div>

          <?php elseif ($deadlineExpired): ?>
          <div style="text-align:center;padding:var(--space-4);color:var(--gray-500);background:#fff;border:1px solid rgba(26,20,20,.08);">
            <i data-lucide="clock" style="width:28px;height:28px;opacity:.35;display:block;margin:0 auto var(--space-2);"></i>
            <p style="font-size:var(--text-sm);margin:0;">The bid deadline has passed for this tender.</p>
          </div>

          <?php elseif (!checkBidLimit($uid)): ?>
          <div style="text-align:center;padding:10px;color:var(--gray-500);background:#fff;border:1px solid rgba(26,20,20,.08);margin-bottom:10px;">
            <i data-lucide="ban" style="width:22px;height:22px;color:var(--danger);display:block;margin:0 auto 4px;opacity:.7;"></i>
            <p style="font-size:.78rem;margin:0;font-weight:600;color:#1a1414;">Monthly bid limit reached</p>
            <p style="font-size:.7rem;margin:2px 0 0;color:rgba(26,20,20,.5);">Unlock a single bid or go Premium for unlimited</p>
          </div>
          <a href="<?= APP_URL ?>/upgrade.php" style="width:100%;justify-content:center;display:flex;align-items:center;gap:8px;background:#fff;color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border:1.5px solid #c0654a;border-bottom:3px solid #c0654a;padding:10px 18px;text-decoration:none;margin-bottom:8px;transition:all .18s;" onmouseover="this.style.background='linear-gradient(180deg,#c0654a,#a14e36)';this.style.color='#FAF9F5';" onmouseout="this.style.background='#fff';this.style.color='#c0654a';">
            <i data-lucide="key" style="width:14px;height:14px;"></i> Unlock This Bid · ₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?>
          </a>
          <a href="<?= APP_URL ?>/upgrade.php" class="btn" style="width:100%;justify-content:center;display:flex;align-items:center;gap:8px;background:#2c6a54;color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border:1px solid #2c6a54;border-bottom:3px solid #c0654a;padding:11px 18px;text-decoration:none;box-shadow:0 4px 10px rgba(44,106,84,.25);">
            <i data-lucide="crown" style="width:14px;height:14px;"></i> Upgrade to Premium
          </a>

          <?php else: ?>
          <a href="submit_bid.php?tender_id=<?= $tenderId ?>" class="btn" style="width:100%;justify-content:center;display:flex;align-items:center;gap:var(--space-2);padding:15px 24px;font-size:var(--text-base);background:#2c6a54;color:#FAF9F5;font-weight:800;border:1px solid #2c6a54;border-bottom:3px solid #c0654a;letter-spacing:.5px;box-shadow:0 6px 14px rgba(44,106,84,.3);">
            <i data-lucide="gavel" style="width:17px;height:17px;"></i> Participate in Bid
          </a>
          <?php endif; ?>

        </div><!-- /sidebar -->
      </div><!-- /detail layout -->

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
/* Editorial section panels — dark sage header bar + SHARP square corners everywhere */
.page-content .panel{
  background:#fff !important;
  border:1px solid rgba(26,20,20,.08) !important;
  border-radius:0 !important;
  overflow:hidden;
  padding:14px !important;
  margin-bottom:12px !important;
  box-shadow:0 3px 10px rgba(44,106,84,.05),0 1px 2px rgba(0,0,0,.03) !important;
}
/* Section headers inside panels — convert the first div with icon+title into a dark sage band */
.page-content .panel > div:first-child:has(> i[data-lucide],> svg){
  background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%) !important;
  color:#FAF9F5 !important;
  margin:-14px -14px 12px !important;
  padding:9px 14px !important;
  border-bottom:2px solid #c0654a !important;
  border-radius:0 !important;
  font-family:'Plus Jakarta Sans',sans-serif !important;
  font-size:.72rem !important;font-weight:800 !important;
  letter-spacing:1.1px !important;text-transform:uppercase;
  display:flex !important;align-items:center !important;gap:8px !important;
}
/* Make the header icon visible — gold against sage. Works whether lucide left an <i> or replaced it with <svg> */
.page-content .panel > div:first-child:has(> i[data-lucide],> svg) i[data-lucide],
.page-content .panel > div:first-child:has(> i[data-lucide],> svg) > svg{
  color:#FFD79E !important;
  stroke:#FFD79E !important;
  width:14px !important;height:14px !important;
  flex-shrink:0;
}
/* Force ALL nested cards / chips inside panels to be sharp-cornered too */
.page-content .panel *[style*="border-radius"]{border-radius:0 !important}
.page-content .panel *[class*="radius"]{border-radius:0 !important}
/* But keep pulse dots / circular badges round */
.page-content .panel .td-hero-dot,
.page-content .panel [style*="border-radius:50%"],
.page-content .panel [style*="border-radius: 50%"]{border-radius:50% !important}
.page-content .panel .badge{border-radius:4px !important}

/* Right rail panels — compact */
.page-content .panel{padding:14px !important}

@media (max-width: 1024px) {
  div[style*="grid-template-columns:1fr 320px"] { grid-template-columns: 1fr !important; }
}
@media (max-width: 768px) {
  div[style*="grid-template-columns:repeat(2,1fr)"] { grid-template-columns: 1fr !important; }
  div[style*="grid-template-columns:repeat(3,1fr)"] { grid-template-columns: 1fr 1fr !important; gap: var(--space-3) !important; }
  .panel { padding: 12px !important; }
  h1[style*="text-2xl"] { font-size: 1.15rem !important; line-height: 1.3 !important; }
}
@media (max-width: 480px) {
  div[style*="grid-template-columns:repeat(3,1fr)"] { grid-template-columns: 1fr !important; }
  div[style*="display:flex;justify-content:space-between;align-items:flex-start"] {
    flex-direction: column !important;
    gap: var(--space-3) !important;
  }
  .panel { padding: 10px !important; }
}
</style>
</body>
</html>

