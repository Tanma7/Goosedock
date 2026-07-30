<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db  = getDB();
$uid = currentUserId();

/* ── Load tender (must belong to this client) ────────────────────────────── */
$tenderId = (int)($_GET['tender_id'] ?? 0);
if (!$tenderId) { setFlash('danger', 'Invalid tender.'); redirect('client/my_tenders.php'); }

$tender = $db->prepare("SELECT * FROM tenders WHERE id = ? AND client_id = ?");
$tender->execute([$tenderId, $uid]);
$tender = $tender->fetch();
if (!$tender) { setFlash('danger', 'Tender not found.'); redirect('client/my_tenders.php'); }

/* ── Sort ─────────────────────────────────────────────────────────────────── */
$sort      = $_GET['sort'] ?? 'price_asc';
$sortLabel = ['price_asc' => 'Lowest Price', 'price_desc' => 'Highest Price', 'newest' => 'Newest First'];
$orderBy   = match($sort) {
    'price_desc' => 'b.quoted_price DESC',
    'newest'     => 'b.created_at DESC',
    default      => 'b.quoted_price ASC',
};

/* ── Load bids (fully anonymous) ─────────────────────────────────────────── */
// GooseDock Score (0–100) replaces the old rating system on bid cards
require_once __DIR__ . '/../config/agency_scorecard.php';

// Defensive: does bids.gst_inclusive exist on this DB? (migration may not have run on every prod)
$hasBidGstCol = (bool)$db->query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='bids' AND column_name='gst_inclusive'")->fetch();
$bidGstSelect = $hasBidGstCol ? ', b.gst_inclusive AS gst_inclusive' : ', NULL AS gst_inclusive';

// NOTE: b.id MUST be re-selected AFTER a.* — otherwise PDO::FETCH_ASSOC drops bids.id in
// favour of agencies.id (column-name collision), and the Accept button posts the wrong id.
// Same applies to b.status and b.created_at if agencies ever adds those columns.
$bids = $db->prepare(
    "SELECT b.public_id AS bid_pid, b.quoted_price, b.num_guards, b.start_date, b.shift_coverage,
            b.terms $bidGstSelect,
            a.*, a.city AS agency_city,
            u.public_id AS agency_pid, u.plan_type AS agency_plan_type, u.premium_end_date AS agency_prem_end,
            u.email AS agency_email, u.created_at AS agency_joined,
            CONCAT('Agency #', UPPER(SUBSTR(HEX(b.agency_id * 9834), 1, 4))) AS anon_label,
            (SELECT COUNT(*) FROM accepted_deals ad2 WHERE ad2.agency_id = b.agency_id AND ad2.admin_approved = 1) AS tender_wins,
            b.id, b.status, b.created_at, b.agency_id
     FROM bids b
     JOIN agencies a ON a.user_id = b.agency_id
     JOIN users    u ON u.id      = b.agency_id
     WHERE b.tender_id = ?
     ORDER BY $orderBy"
);
$bids->execute([$tenderId]);
$bids = $bids->fetchAll();

/* ── Has a deal already been accepted? ───────────────────────────────────── */
$hasAccepted = $db->prepare("SELECT id FROM accepted_deals WHERE tender_id = ?");
$hasAccepted->execute([$tenderId]);
$hasAccepted = (bool)$hasAccepted->fetch();

/* ── Reveal set: which agency identities are visible to this client? ─────── *
 * Only the winning agency's identity is revealed once accepted_deals.         *
 * revealed_at is set on acceptance. Non-winners are never revealed here.      */
$revealedAgencyIds = [];
if ($hasAccepted) {
    $revSt = $db->prepare(
        "SELECT agency_id FROM accepted_deals
         WHERE tender_id = ? AND client_id = ? AND revealed_at IS NOT NULL"
    );
    $revSt->execute([$tenderId, $uid]);
    $revealedAgencyIds = array_map('intval', $revSt->fetchAll(PDO::FETCH_COLUMN));
}

/* ── Lowest-price bid ID (for badge) ─────────────────────────────────────── */
$lowestId = null;
if (!empty($bids)) {
    $prices  = array_column($bids, 'quoted_price', 'id');
    asort($prices);
    $lowestId = array_key_first($prices);
}

$isPrem = isPremium();
$flash  = getFlash();
$activeNav = 'my_tenders';

$statusBadge = [
    'submitted'   => 'info',
    'shortlisted' => 'warning',
    'accepted'    => 'success',
    'rejected'    => 'danger',
    'withdrawn'   => 'danger',
];
$statusIcon = [
    'submitted'   => 'send',
    'shortlisted' => 'star',
    'accepted'    => 'check-circle-2',
    'rejected'    => 'x-circle',
    'withdrawn'   => 'ban',
];
$tenderStatusBadge = [
    'live'     => 'success',
    'pending'  => 'warning',
    'accepted' => 'primary',
    'closed'   => 'info',
    'rejected' => 'danger',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>View Bids — GooseDock</title>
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
          <div class="topbar-title">Bids Received</div>
          <div class="topbar-sub"><?= count($bids) ?> bid<?= count($bids) !== 1 ? 's' : '' ?> for this tender</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="my_tenders.php" class="btn btn-outline btn-sm hide-on-mobile" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Back to Tenders
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <?php include __DIR__ . '/../includes/upgrade-ticker.php'; ?>

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-5);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Tender summary card — editorial style matching dashboard Company Profile -->
      <?php
        $deadlineVal = $tender['deadline_datetime'] ?? $tender['deadline'];
        $tdDaysLeft = daysUntilDeadline($deadlineVal);
        $tdUrgent   = $tdDaysLeft >= 0 && $tdDaysLeft <= 3;
        $tdPassed   = isTenderExpired($deadlineVal);
        $tdStatus   = strtolower((string)$tender['status']);
        
        $daysLeft        = $tdDaysLeft;
        $deadlineExpired = $tdPassed;
        $deadlinePct     = max(0, min(100, round(
            (time() - strtotime($tender['created_at'])) /
            max(1, strtotime($deadlineVal) - strtotime($tender['created_at'])) * 100
        )));
        $meta = parseTenderMeta($tender['special_req'] ?? '');
        $statusMap  = [
          'live'     => ['#059669','LIVE','check-circle-2'],
          'pending'  => ['#c0654a','PENDING','clock'],
          'accepted' => ['#2c6a54','ACCEPTED','badge-check'],
          'closed'   => ['#6b6b6b','CLOSED','lock'],
          'rejected' => ['#dc2626','REJECTED','x-circle'],
        ];
        [$stColor, $stLabel, $stIcon] = $statusMap[$tdStatus] ?? ['#6b6b6b', strtoupper($tdStatus), 'circle'];
      ?>
      <!-- ── Tender summary card — editorial dashboard style ── -->
      <div class="vb-tender-card">
        <div class="vb-tc-head">
          <span class="vb-tc-icon">
            <!-- 3D document icon — sage gradient -->
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <defs>
                <linearGradient id="vbDoc-body" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#4ea888"/><stop offset="60%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#1d4a3a"/>
                </linearGradient>
                <linearGradient id="vbDoc-fold" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#1d4a3a"/><stop offset="100%" stop-color="#13322a"/>
                </linearGradient>
              </defs>
              <ellipse cx="12" cy="21.2" rx="6" ry=".7" fill="rgba(0,0,0,.22)"/>
              <path d="M5.5 2.5 H14 L18.5 7 V20 a1.5 1.5 0 0 1-1.5 1.5 H5.5 a1.5 1.5 0 0 1-1.5-1.5 V4 a1.5 1.5 0 0 1 1.5-1.5 z" fill="url(#vbDoc-body)" stroke="#0d2820" stroke-width=".5"/>
              <path d="M14 2.5 V7 H18.5 Z" fill="url(#vbDoc-fold)" stroke="#0d2820" stroke-width=".5"/>
              <line x1="6.5" y1="12" x2="14.5" y2="12" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round"/>
              <line x1="6.5" y1="15" x2="16" y2="15" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".85"/>
              <line x1="6.5" y1="18" x2="13" y2="18" stroke="#FFD79E" stroke-width=".9" stroke-linecap="round" opacity=".7"/>
            </svg>
          </span>
          <div class="vb-tc-titles">
            <div class="vb-tc-kicker-row">
              <span class="vb-tc-kicker"><span class="vb-tc-dot"></span> Tender</span>
              <?php if (!empty($tender['public_id'])): ?>
              <a class="vb-tc-pid" href="<?= APP_URL ?>/profile/tender.php?id=<?= e($tender['public_id']) ?>" target="_blank" title="View public tender page">
                ID · <?= e(strtoupper($tender['public_id'])) ?>
                <i data-lucide="external-link"></i>
              </a>
              <?php endif; ?>
            </div>
            <h2 class="vb-tc-name"><?= e($tender['title']) ?></h2>
          </div>
          <span class="vb-tc-status" data-status="<?= $tdStatus ?>"><i data-lucide="<?= $stIcon ?>"></i> <?= $stLabel ?></span>
        </div>

                <div class="vb-tc-metrics">
          <!-- 1. Location -->
          <div class="vb-tc-metric">
            <span class="vb-tc-mico vb-tc-mico-coral">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="vbPin-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#e98864"/><stop offset="60%" stop-color="#c0654a"/><stop offset="100%" stop-color="#7d3a25"/></linearGradient></defs>
                <ellipse cx="8" cy="14.4" rx="2.4" ry=".55" fill="rgba(0,0,0,.28)"/>
                <path d="M8 1.5c2.6 0 4.6 2 4.6 4.6 0 3-3.4 6.6-4.6 7.9-1.2-1.3-4.6-4.9-4.6-7.9 0-2.6 2-4.6 4.6-4.6z" fill="url(#vbPin-g)" stroke="#5a2a1a" stroke-width=".4"/>
                <circle cx="8" cy="6.1" r="1.7" fill="#fff7ed" stroke="#7d3a25" stroke-width=".35"/>
              </svg>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl">Location</span>
              <span class="vb-tc-mval"><?= e($tender['location'] ?: $tender['city']) ?><?= $tender['city'] && $tender['location'] && $tender['location'] !== $tender['city'] ? ', ' . e($tender['city']) : '' ?><?= !empty($tender['pincode']) ? ' - ' . e($tender['pincode']) : '' ?></span>
            </div>
          </div>
          <!-- 2. Budget -->
          <div class="vb-tc-metric">
            <span class="vb-tc-mico vb-tc-mico-sage">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><radialGradient id="vbRup-g" cx="0.35" cy="0.3" r="0.7"><stop offset="0%" stop-color="#4ea888"/><stop offset="70%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#13322a"/></radialGradient></defs>
                <ellipse cx="8" cy="14.4" rx="3.2" ry=".55" fill="rgba(0,0,0,.28)"/>
                <circle cx="8" cy="8" r="6.4" fill="url(#vbRup-g)" stroke="#0a1f18" stroke-width=".4"/>
                <text x="8" y="11.2" text-anchor="middle" font-family="serif" font-size="8.2" font-weight="900" fill="#FFD79E">₹</text>
              </svg>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl">Budget</span>
              <span class="vb-tc-mval">
                <?php
                  $vMin = (float)$tender['value_min'];
                  $vMax = (float)$tender['value_max'];
                  if ($vMin > 0 && $vMax > 0 && $vMin !== $vMax) {
                    echo '₹' . number_format($vMin) . '–' . number_format($vMax);
                  } else {
                    echo '₹' . number_format($vMax ?: $vMin);
                  }
                ?>
              </span>
            </div>
          </div>
          <!-- 3. Deadline -->
          <div class="vb-tc-metric <?= $tdUrgent || $tdPassed ? 'is-urgent' : '' ?>">
            <span class="vb-tc-mico vb-tc-mico-amber">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="vbCal-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#fbbf24"/><stop offset="60%" stop-color="#d97706"/><stop offset="100%" stop-color="#7a4408"/></linearGradient></defs>
                <ellipse cx="8" cy="14.4" rx="3" ry=".5" fill="rgba(0,0,0,.24)"/>
                <rect x="2" y="3.6" width="12" height="10" rx="1" fill="url(#vbCal-g)" stroke="#5a2e08" stroke-width=".4"/>
                <rect x="2" y="3.6" width="12" height="3" rx="1" fill="#7a4408" stroke="#5a2e08" stroke-width=".4"/>
                <rect x="4" y="2.4" width="1.2" height="2.6" fill="#5a2e08"/>
                <rect x="10.8" y="2.4" width="1.2" height="2.6" fill="#5a2e08"/>
                <text x="8" y="11.4" text-anchor="middle" font-family="'Plus Jakarta Sans',sans-serif" font-size="4.4" font-weight="900" fill="#fffbf2"><?= $tdPassed ? '!' : ($tdDaysLeft >= 0 ? min(99,$tdDaysLeft) : '·') ?></text>
              </svg>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl"><?= $tdPassed ? 'Closed' : ($tdUrgent ? 'Closing Soon' : 'Deadline') ?></span>
              <span class="vb-tc-mval"><?= formatDeadlineDisplay($deadlineVal) ?><?= (!$tdPassed && $tdDaysLeft >= 0) ? ' · ' . $tdDaysLeft . 'd' : '' ?></span>
            </div>
          </div>
          <!-- 4. Guards Needed -->
          <div class="vb-tc-metric">
            <span class="vb-tc-mico vb-tc-mico-ink">
              <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs><linearGradient id="vbHelm-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4a4a4a"/><stop offset="60%" stop-color="#1a1414"/><stop offset="100%" stop-color="#000"/></linearGradient></defs>
                <ellipse cx="8" cy="13.6" rx="3.8" ry=".5" fill="rgba(0,0,0,.28)"/>
                <path d="M3 9 a5 5 0 0 1 10 0 v2 H3 z" fill="url(#vbHelm-g)" stroke="#000" stroke-width=".4"/>
                <rect x="3" y="10.4" width="10" height="2" fill="#1a1414" stroke="#000" stroke-width=".4"/>
                <circle cx="8" cy="6.6" r="1.1" fill="#FFD79E" stroke="#7d3a25" stroke-width=".3"/>
              </svg>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl">Guards Needed</span>
              <span class="vb-tc-mval"><?= (int)$tender['num_guards'] ?> guards</span>
            </div>
          </div>
          <!-- 5. Shift -->
          <div class="vb-tc-metric">
            <span class="vb-tc-mico vb-tc-mico-sage">
              <i data-lucide="sun-moon" style="width:16px;height:16px;color:#2c6a54;"></i>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl">Shift</span>
              <span class="vb-tc-mval"><?= ucfirst($tender['shift_type'] ?? 'Day') ?></span>
            </div>
          </div>
          <!-- 6. Duty Timing -->
          <div class="vb-tc-metric">
            <span class="vb-tc-mico vb-tc-mico-amber">
              <i data-lucide="clock" style="width:16px;height:16px;color:#d97706;"></i>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl">Duty Timing</span>
              <span class="vb-tc-mval"><?= !empty($tender['duty_start_time']) ? date('h:i A', strtotime($tender['duty_start_time'])) . ' - ' . date('h:i A', strtotime($tender['duty_end_time'])) : ($meta['rows'][0]['timing'] ?? 'Custom') ?></span>
            </div>
          </div>
          <!-- 7. Start Date -->
          <div class="vb-tc-metric">
            <span class="vb-tc-mico vb-tc-mico-coral">
              <i data-lucide="calendar-check-2" style="width:16px;height:16px;color:#c0654a;"></i>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl">Start Date</span>
              <span class="vb-tc-mval"><?= $tender['start_date'] ? date('d M Y', strtotime($tender['start_date'])) : 'TBD' ?></span>
            </div>
          </div>
          <!-- 8. Tender Type -->
          <div class="vb-tc-metric">
            <span class="vb-tc-mico vb-tc-mico-ink">
              <i data-lucide="briefcase" style="width:16px;height:16px;color:#1a1414;"></i>
            </span>
            <div class="vb-tc-mtxt">
              <span class="vb-tc-mlbl">Tender Type</span>
              <span class="vb-tc-mval"><?= ucfirst($tender['tender_type'] ?? 'Permanent') ?></span>
            </div>
          </div></div>
      </div>

      <style>
        .vb-tender-card{
          position:relative;
          background:linear-gradient(135deg,#fffefa 0%,#fff 50%,rgba(192,101,74,.04) 100%);
          border:1px solid rgba(26,20,20,.08);
          border-left:5px solid #2c6a54;
          border-radius:14px;
          padding:22px 26px;margin-bottom:22px;
          box-shadow:0 8px 22px rgba(44,106,84,.08),0 1px 3px rgba(0,0,0,.04);
          overflow:hidden;
        }
        .vb-tender-card::before{
          content:'';position:absolute;top:-40px;right:-40px;width:220px;height:220px;
          background:radial-gradient(circle,rgba(192,101,74,.08) 0%,transparent 60%);
          pointer-events:none;
        }
        .vb-tc-head{display:flex;align-items:flex-start;gap:14px;margin-bottom:18px;flex-wrap:wrap;position:relative;z-index:1}
        .vb-tc-icon{
          width:48px;height:48px;border-radius:12px;flex-shrink:0;
          background:rgba(44,106,84,.10);border:1px solid rgba(44,106,84,.18);
          display:flex;align-items:center;justify-content:center;
        }
        .vb-tc-icon svg{width:28px;height:28px;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.2))}
        .vb-tc-titles{flex:1;min-width:0}
        .vb-tc-kicker-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px}
        .vb-tc-kicker{
          display:inline-flex;align-items:center;gap:5px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.6rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
          color:#c0654a;
        }
        .vb-tc-dot{width:5px;height:5px;background:#c0654a;border-radius:50%;box-shadow:0 0 0 3px rgba(192,101,74,.2)}
        .vb-tc-pid{
          display:inline-flex;align-items:center;gap:5px;
          padding:3px 9px;
          font-family:'Inter',monospace;
          font-size:.66rem;font-weight:700;letter-spacing:.4px;
          color:#2c6a54;
          background:rgba(44,106,84,.06);
          border:1px solid rgba(44,106,84,.18);
          text-decoration:none;
          transition:all .15s;
        }
        .vb-tc-pid:hover{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
        .vb-tc-pid i{width:10px;height:10px;opacity:.7}
        .vb-tc-name{
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:1.25rem;font-weight:900;color:#1a1414;
          line-height:1.2;letter-spacing:-.4px;margin:0;
        }
        .vb-tc-status{
          display:inline-flex;align-items:center;gap:6px;
          padding:6px 13px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.66rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;
          background:#fff;border-radius:999px;
          flex-shrink:0;
        }
        .vb-tc-status[data-status="live"]{color:#059669;border:1.5px solid #059669}
        .vb-tc-status[data-status="live"]::before{content:'';width:6px;height:6px;background:#059669;border-radius:50%;animation:vbDot 1.5s infinite;box-shadow:0 0 0 3px rgba(5,150,105,.2)}
        .vb-tc-status[data-status="accepted"]{color:#2c6a54;border:1.5px solid #2c6a54;background:rgba(44,106,84,.08)}
        .vb-tc-status[data-status="pending"]{color:#c0654a;border:1.5px solid #c0654a}
        .vb-tc-status[data-status="closed"]{color:#6b6b6b;border:1.5px solid #6b6b6b}
        .vb-tc-status[data-status="rejected"]{color:#dc2626;border:1.5px solid #dc2626}
        .vb-tc-status svg{width:12px;height:12px}
        @keyframes vbDot{0%,100%{opacity:1}50%{opacity:.4}}

        .vb-tc-metrics{
          display:grid;grid-template-columns:repeat(4,1fr);gap:14px;
          position:relative;z-index:1;
        }
        .vb-tc-metric{
          display:flex;align-items:center;gap:10px;
          padding:10px 14px;
          background:#fff;
          border:1px solid rgba(44,106,84,.12);
          border-radius:10px;
          transition:all .22s;
          box-shadow:0 1px 2px rgba(0,0,0,.03);
        }
        .vb-tc-metric:hover{transform:translateY(-2px);border-color:rgba(192,101,74,.3);box-shadow:0 6px 14px rgba(44,106,84,.1)}
        .vb-tc-metric.is-urgent{border-color:rgba(220,38,38,.3);background:linear-gradient(135deg,#fff,rgba(220,38,38,.04))}
        .vb-tc-mico{
          width:30px;height:30px;flex-shrink:0;
          display:flex;align-items:center;justify-content:center;
          border-radius:8px;
        }
        .vb-tc-mico svg{width:20px;height:20px;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.2))}
        .vb-tc-mico-coral{background:rgba(192,101,74,.1)}
        .vb-tc-mico-sage{background:rgba(44,106,84,.1)}
        .vb-tc-mico-amber{background:rgba(217,119,6,.1)}
        .vb-tc-mico-ink{background:rgba(26,20,20,.08)}
        .vb-tc-mtxt{min-width:0;display:flex;flex-direction:column;gap:1px}
        .vb-tc-mlbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:rgba(26,20,20,.5)}
        .vb-tc-mval{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414;line-height:1.15;letter-spacing:-.2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .vb-tc-metric.is-urgent .vb-tc-mval{color:#dc2626}

        @media(max-width:768px){
          .vb-tender-card{padding:16px 18px}
          .vb-tc-name{font-size:1.05rem}
          .vb-tc-icon{width:42px;height:42px}
          .vb-tc-icon svg{width:24px;height:24px}
          .vb-tc-metrics{grid-template-columns:repeat(2,1fr)}
        }
        @media(max-width:480px){
          .vb-tc-metrics{grid-template-columns:1fr}
        }
      </style>

<!-- Two-column detail layout -->
      <div style="display:grid;grid-template-columns:1fr 320px;gap:18px;align-items:flex-start;">

        <!-- ── Left: full details ── -->
        <div>

                    <?php if (!empty($tender['description'])): ?>
          <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-5);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-4);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="file-text" style="width:17px;height:17px;color:var(--accent);"></i> Description
            </div>
            <div style="font-size:var(--text-sm);color:var(--gray-700);line-height:1.7;">
              <?= nl2br(e($tender['description'])) ?>
            </div>
          </div>
          <?php endif; ?>

          <!-- Staffing Requirements -->
          <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-5);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="users" style="width:17px;height:17px;color:var(--accent);"></i> Staffing Requirements
            </div>
                        <div style="margin-bottom:var(--space-5);">
              <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Security Type</div>
              <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= e($tender['security_type']) ?></div>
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

          <!-- ── Block 1: Payment Terms ── -->
          <div class="panel" style="margin-bottom:var(--space-4);">
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--primary);display:flex;align-items:center;gap:var(--space-2);margin-bottom:12px;">
              <i data-lucide="credit-card" style="width:15px;height:15px;color:var(--accent);"></i> Payment Terms
            </div>

            <!-- Payment row -->
            <div style="margin:0 -14px -14px;border-top:1px dashed rgba(26,20,20,.16);padding:11px 14px;display:flex;align-items:center;gap:10px;background:rgba(44,106,84,.025);">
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

                  </div><!-- /sidebar -->
      </div><!-- /detail layout -->

      <?php /* "Bid accepted — pending admin approval" banner removed.
              Status pill on the accepted bid row + "Deal Status" button already convey this. */ ?>

      <?php /* Anonymity notice banner removed — same info is already implied by the anon labels (Agency #ABCD) on each bid row */ ?>

      <?php
        // Acceptance window — clients can pick a winning bid only AFTER the bid deadline.
        // Before that, give every agency a fair window to bid.
        $deadlineHasPassed = isTenderExpired($deadlineVal);
        $daysUntilOpen    = max(1, daysUntilDeadline($deadlineVal));
      ?>
      <?php if (!empty($bids) && !$hasAccepted && $tender['status'] === 'live' && !$deadlineHasPassed): ?>
      <div class="vb-banner vb-banner-info" style="border-left-color:#d97706;background:rgba(217,119,6,.05);border-color:rgba(217,119,6,.25);color:#d97706">
        <i data-lucide="lock"></i>
        <div class="vb-banner-body">
          <strong style="color:#d97706">Acceptance opens <?= $daysUntilOpen ?> day<?= $daysUntilOpen !== 1 ? 's' : '' ?> from now.</strong>
          You can review bids freely, but the <em style="font-style:normal;font-weight:700">Accept</em> button unlocks only after the bid deadline (<?= formatDeadlineDisplay($deadlineVal) ?>) — this gives every agency a fair chance to submit.
        </div>
      </div>
      <?php endif; ?>

      <!-- ── Bids section — editorial table ── -->
      <section class="vb-bids-section">
        <div class="vb-bids-head">
          <h2 class="vb-bids-title"><span class="vb-bids-dot"></span> Bids Received <span class="vb-bids-count"><?= count($bids) ?></span></h2>
          <?php if (!empty($bids)): ?>
          <form method="GET" class="vb-sort-form">
            <input type="hidden" name="tender_id" value="<?= $tenderId ?>">
            <select name="sort" class="vb-sort-select" onchange="this.form.submit()">
              <option value="price_asc"  <?= $sort === 'price_asc'  ? 'selected' : '' ?>>Lowest Price First</option>
              <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Highest Price First</option>
              <option value="newest"     <?= $sort === 'newest'     ? 'selected' : '' ?>>Newest First</option>
            </select>
          </form>
          <?php endif; ?>
        </div>

        <?php if (empty($bids)): ?>
          <div class="vb-empty">
            <div class="vb-empty-icon"><i data-lucide="inbox"></i></div>
            <h3>No bids received yet</h3>
            <p>Once your tender is live, verified PSARA agencies will start submitting blind bids. You'll get an email & in-app notification the moment a bid arrives.</p>
          </div>
        <?php else: ?>
          <div class="vb-bids-list">
            <?php foreach ($bids as $i => $b):
              $bStatus   = $b['status'];
              $isLowest  = ($b['id'] == $lowestId) && count($bids) > 1;
              // Acceptance window opens only AFTER the bid deadline has passed
              // (gives every agency a fair window to bid before client picks one).
              $deadlinePassed = isTenderExpired($deadlineVal);
              $canAccept = !$hasAccepted && $tender['status'] === 'live' && $bStatus === 'submitted' && $deadlinePassed;
              $seqNum       = $i + 1;
              $score        = agencyScorecard($b);
              $bidPid       = !empty($b['bid_pid']) ? (string)$b['bid_pid'] : ('BID-' . str_pad((string)(int)$b['id'], 4, '0', STR_PAD_LEFT));
              $isRevealedBid = in_array((int)$b['agency_id'], $revealedAgencyIds, true);
              $agencyLink   = ($isRevealedBid && !empty($b['agency_pid']))
                  ? (APP_URL . '/profile/agency.php?id=' . urlencode($b['agency_pid']))
                  : null;
              $bStatLabel = match($bStatus){
                'submitted'  => ['New',        '#2c6a54', 'rgba(44,106,84,.10)'],
                'shortlisted'=> ['Shortlisted','#c0654a', 'rgba(192,101,74,.10)'],
                'accepted'   => ['Accepted',   '#059669', 'rgba(5,150,105,.10)'],
                'rejected'   => ['Rejected',   '#dc2626', 'rgba(220,38,38,.08)'],
                'withdrawn'  => ['Withdrawn',  '#6b6b6b', 'rgba(0,0,0,.06)'],
                default      => [ucfirst($bStatus),'#6b6b6b','rgba(0,0,0,.06)'],
              };
            ?>
              <?php
                // GST flag from the bid row — agency chose "Add 18% GST to quote" at submit time
                $rawGst = $b['gst_inclusive'] ?? null;
                if ($rawGst === null || $rawGst === '') {
                  $gstFlag = null;          // truly unknown / legacy bid before flag existed
                } else {
                  $gstFlag = ((int)$rawGst === 1) ? 1 : 0;
                }
              ?>
              <div class="vb-row<?= $isLowest ? ' is-lowest' : '' ?>">
                <span class="vb-seq"><?= $seqNum ?></span>

                <div class="vb-row-main">
                  <?php if ($agencyLink): ?>
                  <a class="vb-anon" href="<?= e($agencyLink) ?>" target="_blank" rel="noopener" title="View agency profile">
                    <i data-lucide="building-2"></i>View Agency Profile &rarr;
                  </a>
                  <?php else: ?>
                  <span class="vb-anon"><i data-lucide="building-2"></i>Agency Profile</span>
                  <?php endif; ?>
                  <?php if (!empty($b['bid_pid'])): ?>
                    <a class="vb-bidid" href="<?= APP_URL ?>/profile/bid.php?id=<?= e($b['bid_pid']) ?>" target="_blank" rel="noopener" title="View bid reference page">
                      <i data-lucide="gavel"></i><?= e($b['bid_pid']) ?>
                    </a>
                  <?php else: ?>
                    <span class="vb-bidid" title="Bid ID"><i data-lucide="gavel"></i>#<?= (int)$b['id'] ?></span>
                  <?php endif; ?>
                  <?php if ($isLowest): ?>
                    <span class="vb-lowest"><i data-lucide="trophy"></i> Lowest</span>
                  <?php endif; ?>
                </div>

                <div class="vb-score-col" title="GooseDock Score — verifiable agency credentials">
                  <span class="vb-score-lbl">GooseDock Score</span>
                  <span class="vb-score-val" style="color:<?= e($score['tier']['color']) ?>"><?= (int)$score['total'] ?><em>/100</em></span>
                  <span class="vb-score-tier" style="color:<?= e($score['tier']['color']) ?>;background:<?= e($score['tier']['bg']) ?>"><?= e($score['tier']['label']) ?></span>
                </div>

                <?php
                  // Compute what client actually pays — use the agency's real commission rate.
                  $baseAmt  = (float)$b['quoted_price'];
                  $_agPremActive = ($b['agency_plan_type'] === 'premium')
                      && ($b['agency_prem_end'] === null || strtotime($b['agency_prem_end']) > time());
                  $_bidCommRate = $_agPremActive ? (COMMISSION_PREMIUM_PCT / 100) : (COMMISSION_NORMAL_PCT / 100);
                  $gstAmt     = ($gstFlag === 1) ? $baseAmt * 0.18 : 0;
                  $commAmt    = $baseAmt * $_bidCommRate;
                  $gstCommAmt = ($gstFlag === 1) ? $commAmt * 0.18 : 0;
                  $totalAmt   = calculateEffectiveBidTotal($baseAmt, $gstFlag, $_bidCommRate);
                ?>
                <div class="vb-price-col">
                  <span class="vb-price-lbl">Effective Total<?= $gstFlag === 1 ? ' · Incl GST' : '' ?></span>
                  <span class="vb-price-val">₹<?= number_format($totalAmt) ?></span>
                  <?php if ($gstFlag === 1): ?>
                    <span class="vb-price-split" title="Base: ₹<?= number_format($baseAmt) ?> | GST: ₹<?= number_format($gstAmt) ?> | Comm: ₹<?= number_format($commAmt) ?> | Comm GST: ₹<?= number_format($gstCommAmt) ?>">
                      <strong>₹<?= number_format($baseAmt) ?></strong> base + GST + fees
                    </span>
                    <span class="vb-gst vb-gst-incl" title="Total above includes 18% GST"><i data-lucide="badge-percent"></i>GST Incl.</span>
                  <?php elseif ($gstFlag === 0): ?>
                    <span class="vb-gst vb-gst-excl" title="Agency did not add GST to this quote"><i data-lucide="badge-percent"></i>No GST</span>
                  <?php else: ?>
                    <span class="vb-gst vb-gst-unk" title="Agency did not specify GST status — confirm before accepting"><i data-lucide="help-circle"></i>GST not declared</span>
                  <?php endif; ?>
                </div>

                <div class="vb-row-right">
                  <span class="vb-status" style="color:<?= $bStatLabel[1] ?>;background:<?= $bStatLabel[2] ?>"><?= $bStatLabel[0] ?></span>
                  <?php if ($canAccept): ?>
                    <button type="button" class="vb-accept-btn"
                            onclick="openAcceptModal(<?= (int)$b['id'] ?>, '<?= e(addslashes($b['anon_label'])) ?>', '<?= number_format((float)$b['quoted_price']) ?>')">
                      <i data-lucide="check-circle-2"></i> Accept
                    </button>
                  <?php elseif ($bStatus === 'accepted'): ?>
                    <a href="../payment_confirmation.php?tender_id=<?= $tenderId ?>" class="vb-accept-btn vb-deal-btn">
                      <i data-lucide="handshake"></i> Deal Status
                    </a>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <style>
        /* ── Banners (deal-accepted / anonymity) ── */
        .vb-banner{
          display:flex;align-items:center;gap:14px;
          padding:14px 18px;margin-bottom:16px;
          border:1px solid;border-left-width:4px;border-radius:10px;
          font-size:.88rem;line-height:1.5;
        }
        .vb-banner > i[data-lucide]{width:20px;height:20px;flex-shrink:0}
        .vb-banner-body{flex:1;min-width:0;color:#1a1414}
        .vb-banner-body strong{color:inherit;font-weight:800}
        .vb-banner-success{background:rgba(5,150,105,.06);border-color:rgba(5,150,105,.25);border-left-color:#059669;color:#059669}
        .vb-banner-info{background:rgba(44,106,84,.05);border-color:rgba(44,106,84,.18);border-left-color:#2c6a54;color:#2c6a54}
        .vb-banner-cta{
          display:inline-flex;align-items:center;gap:5px;
          padding:7px 13px;
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:.7rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
          color:#FAF9F5;background:#059669;
          text-decoration:none;border-radius:8px;
          transition:transform .15s, box-shadow .15s;
          flex-shrink:0;
        }
        .vb-banner-cta i{width:13px;height:13px}
        .vb-banner-cta:hover{transform:translateY(-1px);box-shadow:0 4px 10px rgba(5,150,105,.3)}

        /* ── Bids section header (matches My Tenders) ── */
        .vb-bids-section{margin-bottom:24px}
        .vb-bids-head{
          display:flex;align-items:center;justify-content:space-between;gap:12px;
          padding:10px 16px;
          background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
          border-bottom:2px solid #c0654a;
        }
        .vb-bids-title{
          display:inline-flex;align-items:center;gap:9px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:800;
          color:#FAF9F5;margin:0;
          letter-spacing:1.4px;text-transform:uppercase;
        }
        .vb-bids-dot{width:7px;height:7px;background:#c0654a;border-radius:50%;box-shadow:0 0 0 3px rgba(192,101,74,.28)}
        .vb-bids-count{
          display:inline-flex;align-items:center;justify-content:center;
          min-width:24px;height:22px;padding:0 7px;
          background:rgba(255,255,255,.15);color:#FAF9F5;
          font-size:.7rem;font-weight:900;letter-spacing:0;
          border-radius:999px;text-transform:none;
        }
        .vb-sort-form{margin:0}
        .vb-sort-select{
          padding:7px 30px 7px 14px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;
          letter-spacing:.6px;text-transform:uppercase;
          color:#1a1414 !important;
          background-color:#FAF9F5 !important;
          border:1px solid rgba(255,255,255,.25);border-radius:6px;
          cursor:pointer;outline:none;
          appearance:none;-webkit-appearance:none;-moz-appearance:none;
          background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%231a1414' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
          background-repeat:no-repeat;background-position:right 10px center;
          text-shadow:none;
        }
        .vb-sort-select option{background:#fff;color:#1a1414}
        .vb-sort-select:focus{box-shadow:0 0 0 3px rgba(255,255,255,.25)}

        /* ── Empty state ── */
        .vb-empty{
          display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;
          padding:50px 30px;
          background:linear-gradient(135deg,#fff 0%,rgba(192,101,74,.04) 100%);
          border:1px dashed rgba(192,101,74,.3);border-top:0;
          text-align:center;
        }
        .vb-empty-icon{width:54px;height:54px;background:rgba(192,101,74,.1);color:#c0654a;border-radius:14px;display:flex;align-items:center;justify-content:center}
        .vb-empty-icon i{width:24px;height:24px}
        .vb-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:800;color:#1a1414;margin:0}
        .vb-empty p{margin:0;font-size:.86rem;color:rgba(26,20,20,.6);line-height:1.55;max-width:480px}

        /* ── Bid row — editorial table ── */
        .vb-bids-list{display:flex;flex-direction:column;gap:0;border:1px solid rgba(26,20,20,.1);border-top:0;background:#fff}
        .vb-row{
          display:grid;
          grid-template-columns:auto 1fr auto auto auto;
          align-items:center;gap:20px;
          padding:14px 18px;
          background:#fff;
          border-bottom:1px solid rgba(26,20,20,.07);
          border-left:3px solid #2c6a54;
          position:relative;
          transition:background .15s, border-left-color .15s;
        }
        .vb-row-main{display:flex;align-items:center;gap:10px;flex-wrap:wrap;min-width:0}
        .vb-row:last-of-type{border-bottom:0}
        .vb-row:nth-of-type(even){background:rgba(250,247,240,.55)}
        .vb-row:hover{background:rgba(192,101,74,.05);border-left-color:#c0654a}
        .vb-row.is-lowest{border-left-color:#c0654a;background:linear-gradient(90deg,rgba(192,101,74,.06),transparent 60%)}

        .vb-seq{
          display:inline-flex;align-items:center;justify-content:center;
          width:32px;height:32px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:900;
          color:#c0654a;background:rgba(192,101,74,.08);
          border:1.5px solid rgba(192,101,74,.28);border-radius:50%;
          letter-spacing:-.3px;flex-shrink:0;
        }
        .vb-row:hover .vb-seq{background:#c0654a;color:#FAF9F5;border-color:#c0654a}

        .vb-row-main{min-width:0;display:flex;flex-direction:column;gap:5px}
        .vb-row-title-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
        .vb-anon{
          display:inline-flex;align-items:center;gap:6px;
          padding:4px 10px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:800;
          color:#2c6a54;background:rgba(44,106,84,.06);
          border:1px solid rgba(44,106,84,.2);border-radius:999px;
          text-decoration:none;letter-spacing:-.1px;
          transition:all .18s;
        }
        .vb-anon i{width:13px;height:13px;color:#c0654a}
        .vb-anon .vb-ext{width:10px;height:10px;opacity:.6}
        .vb-anon:hover{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
        .vb-anon:hover i{color:#FFD79E}
        .vb-bidid{
          display:inline-flex;align-items:center;gap:5px;
          padding:3px 9px;
          font-family:'Inter',monospace;font-size:.72rem;font-weight:700;
          color:#c0654a;background:rgba(192,101,74,.07);
          border:1px solid rgba(192,101,74,.25);border-radius:4px;
          text-decoration:none;letter-spacing:.2px;
          transition:background .15s,border-color .15s,color .15s;
          text-transform:uppercase;
        }
        .vb-bidid i{width:11px;height:11px;color:#c0654a}
        .vb-bidid:hover{background:#c0654a;color:#FAF9F5;border-color:#c0654a}
        .vb-bidid:hover i{color:#FFD79E}
        .vb-lowest{
          display:inline-flex;align-items:center;gap:4px;
          padding:3px 9px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;
          letter-spacing:.6px;text-transform:uppercase;
          color:#FAF9F5;background:#c0654a;
          box-shadow:0 2px 6px rgba(192,101,74,.3);
        }
        .vb-lowest i{width:11px;height:11px}
        .vb-row-sub{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:.72rem;color:rgba(26,20,20,.6);font-weight:600}
        .vb-row-sub > span{display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
        .vb-row-sub i{width:11px;height:11px;color:#c0654a}
        .vb-meta-chip i{color:#2c6a54}
        .vb-bid-pid{font-family:'Inter',monospace;color:#2c6a54;font-weight:700;letter-spacing:.4px}
        .vb-divider{color:rgba(26,20,20,.22);font-size:.7rem;padding:0 1px}
        /* GST badges */
        .vb-gst{
          display:inline-flex;align-items:center;gap:4px;
          padding:2px 8px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;
          letter-spacing:.4px;text-transform:uppercase;
          border:1px solid currentColor;border-radius:999px;
          white-space:nowrap;
        }
        .vb-gst i{width:11px;height:11px}
        .vb-gst-incl{color:#059669;background:rgba(5,150,105,.08)}
        .vb-gst-excl{color:#d97706;background:rgba(217,119,6,.10)}
        .vb-gst-unk{color:#6b6b6b;background:rgba(0,0,0,.04)}

        /* ── Score column ── */
        .vb-score-col{
          display:flex;flex-direction:column;align-items:center;gap:3px;
          padding:0 14px;
          border-left:1px solid rgba(26,20,20,.07);
          border-right:1px solid rgba(26,20,20,.07);
          min-width:130px;
        }
        .vb-score-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:rgba(26,20,20,.45)}
        .vb-score-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.25rem;font-weight:900;letter-spacing:-.5px;line-height:1}
        .vb-score-val em{font-style:normal;font-size:.6rem;font-weight:700;color:rgba(26,20,20,.45);margin-left:1px}
        .vb-score-tier{
          padding:2px 8px;border-radius:999px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;
          letter-spacing:.6px;text-transform:uppercase;
        }

        /* ── Price column ── */
        .vb-price-col{
          display:flex;flex-direction:column;align-items:flex-end;gap:4px;
          padding:0 14px;
          border-right:1px solid rgba(26,20,20,.07);
          min-width:140px;
        }
        .vb-price-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:rgba(26,20,20,.45)}
        .vb-price-val{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.3rem;font-weight:900;color:#1a1414;letter-spacing:-.5px;line-height:1}
        .vb-price-split{font-family:'Inter',sans-serif;font-size:.66rem;font-weight:600;color:rgba(26,20,20,.55);margin-top:1px;white-space:nowrap}
        .vb-price-split strong{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#2c6a54}

        /* ── Right column (status + accept) ── */
        .vb-row-right{display:flex;flex-direction:column;align-items:flex-end;gap:8px;flex-shrink:0}
        .vb-status{
          display:inline-flex;align-items:center;gap:5px;
          padding:3px 10px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
          letter-spacing:.7px;text-transform:uppercase;
          border:1px solid currentColor;white-space:nowrap;
        }
        .vb-status::before{content:'';width:5px;height:5px;background:currentColor;flex-shrink:0}
        .vb-accept-btn{
          display:inline-flex;align-items:center;gap:6px;
          padding:8px 14px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;
          letter-spacing:.6px;text-transform:uppercase;
          color:#FAF9F5;background:linear-gradient(180deg,#2c6a54,#1f5742);
          border:0;border-bottom:2px solid #c0654a;cursor:pointer;
          box-shadow:0 4px 10px rgba(44,106,84,.28),inset 0 1px 0 rgba(255,255,255,.18);
          text-decoration:none;
          transition:transform .15s, box-shadow .15s;
        }
        .vb-accept-btn:hover{transform:translateY(-1px);box-shadow:0 8px 16px rgba(44,106,84,.4)}
        .vb-accept-btn i{width:13px;height:13px}
        .vb-deal-btn{background:linear-gradient(180deg,#059669,#047857)}

        /* ── Terms / Notes row ── */
        .vb-terms{
          grid-column:1 / -1;
          display:flex;align-items:flex-start;gap:10px;
          padding:10px 14px;margin-top:8px;
          background:rgba(192,101,74,.04);
          border:1px solid rgba(192,101,74,.18);border-left:3px solid #c0654a;
          border-radius:6px;
          font-size:.78rem;color:#3d2e26;line-height:1.55;
        }
        .vb-terms-lbl{
          display:inline-flex;align-items:center;gap:4px;flex-shrink:0;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
          letter-spacing:.8px;text-transform:uppercase;color:#c0654a;
        }
        .vb-terms-lbl i{width:11px;height:11px}
        .vb-terms-val{flex:1}

        /* Mobile collapse */
        @media(max-width:900px){
          .vb-row{
            grid-template-columns:auto 1fr;
            grid-template-areas:
              "seq main"
              ".   score"
              ".   price"
              ".   right";
            gap:8px 14px;
          }
          .vb-seq{grid-area:seq;align-self:start}
          .vb-row-main{grid-area:main}
          .vb-score-col{grid-area:score;flex-direction:row;justify-content:flex-start;align-items:center;gap:10px;padding:0;border:0;min-width:0}
          .vb-price-col{grid-area:price;align-items:flex-start;padding:0;border:0;min-width:0;flex-direction:row;gap:10px}
          .vb-row-right{grid-area:right;flex-direction:row;align-items:center}
          .vb-terms{grid-column:1/-1}
        }
      </style>

      <!-- Participating Agencies — moved to profile/tender.php -->

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- Accept confirm modal -->
<div class="acm-overlay" id="acceptModal">
  <div class="acm-box">
    <div class="acm-eyebrow"><span class="acm-eye-dot"></span> Deal Confirmation</div>
    <div class="acm-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m11 17 2 2a1 1 0 1 0 3-3"/><path d="m14 14 2.5 2.5a1 1 0 1 0 3-3l-3.88-3.88a3 3 0 0 0-4.24 0l-.88.88a1 1 0 1 1-3-3l2.81-2.81a5.79 5.79 0 0 1 7.06-.87l.47.28a2 2 0 0 0 1.42.25L21 4"/><path d="m21 3 1 11h-2"/><path d="M3 3 2 14l6.5 6.5a1 1 0 1 0 3-3"/><path d="M3 4h8"/></svg>
    </div>
    <div class="acm-title">Accept this bid?</div>
    <div class="acm-sub">You are about to accept the bid from <strong id="acceptAnonLabel"></strong>.</div>
    <div class="acm-price-card">
      <div class="acm-price-lbl">Quoted price · per month</div>
      <div class="acm-price" id="acceptPriceDisplay"></div>
    </div>
    <div class="acm-warn">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      <div>
        <strong>Heads up:</strong> All other bids will auto-reject. <span style="opacity:.85">Only the selected agency pays the platform commission — <em>no charge to you as the client</em>.</span>
      </div>
    </div>
    <div class="acm-actions">
      <button class="acm-btn acm-btn-cancel" onclick="closeAcceptModal()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg> Cancel
      </button>
      <button class="acm-btn acm-btn-confirm" id="confirmAcceptBtn">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> Confirm &amp; Accept
      </button>
    </div>
  </div>
</div>
<style>
  .acm-overlay{display:none;position:fixed;inset:0;background:rgba(44,106,84,.55);backdrop-filter:blur(6px);z-index:1100;align-items:center;justify-content:center;padding:20px;animation:acmFadeIn .18s ease}
  @keyframes acmFadeIn{from{opacity:0}to{opacity:1}}
  .acm-box{
    position:relative;
    background:linear-gradient(180deg,#fffbf2 0%,#fff 60%);
    border:1px solid rgba(26,20,20,.08);
    border-top:3px solid #c0654a;
    max-width:480px;width:100%;
    padding:32px 36px 28px;
    box-shadow:0 24px 60px rgba(44,106,84,.25),0 6px 16px rgba(0,0,0,.08);
    animation:acmSlideUp .26s cubic-bezier(.4,0,.2,1);
    overflow:hidden;
  }
  @keyframes acmSlideUp{from{opacity:0;transform:translateY(16px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
  .acm-box::before{
    content:'';position:absolute;top:0;left:0;right:0;height:3px;
    background:linear-gradient(90deg,#2c6a54 0%,#c0654a 50%,#fbbf24 100%);
  }
  .acm-eyebrow{display:flex;align-items:center;gap:7px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:1.8px;text-transform:uppercase;color:#c0654a;margin-bottom:14px}
  .acm-eye-dot{width:6px;height:6px;border-radius:50%;background:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.15)}
  .acm-icon{
    width:62px;height:62px;border-radius:50%;
    background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#2c6a54 100%);
    color:#fffbf2;
    display:flex;align-items:center;justify-content:center;
    margin-bottom:14px;
    box-shadow:0 10px 22px rgba(192,101,74,.4),0 3px 6px rgba(0,0,0,.08),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.1);
    transform:perspective(220px) rotateX(10deg) rotateY(-8deg);
    position:relative;
  }
  .acm-icon::before{content:'';position:absolute;top:6px;left:14px;width:14px;height:8px;border-radius:50%;background:radial-gradient(ellipse,rgba(255,255,255,.55),rgba(255,255,255,0) 70%)}
  .acm-icon svg{width:28px;height:28px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.35));position:relative;z-index:1}
  .acm-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.5rem;font-weight:900;color:#2c6a54;letter-spacing:-.6px;line-height:1.2;margin-bottom:6px}
  .acm-sub{font-family:'Inter',sans-serif;font-size:.88rem;color:rgba(26,20,20,.7);margin-bottom:18px;line-height:1.5}
  .acm-sub strong{color:#2c6a54;font-weight:800;font-family:'Inter',monospace;letter-spacing:.4px}
  .acm-price-card{
    background:linear-gradient(180deg,rgba(44,106,84,.06),rgba(44,106,84,.02));
    border:1px solid rgba(44,106,84,.18);
    border-left:3px solid #2c6a54;
    padding:14px 18px;
    margin-bottom:16px;
    text-align:left;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.6);
  }
  .acm-price-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:rgba(26,20,20,.55);margin-bottom:4px}
  .acm-price{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.85rem;font-weight:900;color:#2c6a54;letter-spacing:-.6px;line-height:1}
  .acm-warn{
    display:flex;align-items:flex-start;gap:10px;
    background:linear-gradient(180deg,rgba(251,191,36,.14),rgba(251,191,36,.06));
    border:1px solid rgba(192,101,74,.35);
    border-left:3px solid #c0654a;
    padding:11px 14px;
    margin-bottom:20px;
    font-family:'Inter',sans-serif;font-size:.8rem;color:#3d2e26;line-height:1.5;text-align:left;
  }
  .acm-warn svg{width:16px;height:16px;color:#c0654a;flex-shrink:0;margin-top:1px}
  .acm-warn strong{color:#c0654a;font-weight:800}
  .acm-warn em{font-style:normal;color:#2c6a54;font-weight:700}
  .acm-actions{display:flex;gap:10px;justify-content:flex-end}
  .acm-btn{
    display:inline-flex;align-items:center;gap:7px;
    padding:10px 18px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;
    border:1px solid;cursor:pointer;
    transition:all .2s;
  }
  .acm-btn svg{width:14px;height:14px}
  .acm-btn-cancel{background:transparent;color:#1a1414;border-color:rgba(26,20,20,.2)}
  .acm-btn-cancel:hover{background:rgba(26,20,20,.05);border-color:rgba(26,20,20,.4)}
  .acm-btn-confirm{
    background:#2c6a54;color:#fffbf2;border-color:#2c6a54;border-bottom:2px solid #c0654a;
    box-shadow:0 6px 14px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.18);
  }
  .acm-btn-confirm:hover{transform:translateY(-1px);box-shadow:0 12px 22px rgba(44,106,84,.42)}
  @media(max-width:480px){
    .acm-box{padding:24px 22px 22px}
    .acm-title{font-size:1.25rem}
    .acm-price{font-size:1.5rem}
    .acm-actions{flex-direction:column-reverse;gap:8px}
    .acm-btn{width:100%;justify-content:center}
  }
</style>

<!-- Hidden accept form -->
<form method="POST" action="<?= APP_URL ?>/api/bids.php" id="acceptForm" style="display:none;">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="accept_bid">
  <input type="hidden" name="bid_id" id="acceptBidId">
  <input type="hidden" name="tender_id" value="<?= $tenderId ?>">
</form>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function openAcceptModal(bidId, anonLabel, price) {
  document.getElementById('acceptBidId').value = bidId;
  document.getElementById('acceptAnonLabel').textContent = anonLabel;
  document.getElementById('acceptPriceDisplay').textContent = '₹' + price;
  const m = document.getElementById('acceptModal');
  m.style.display = 'flex';
  lucide.createIcons();
}
function closeAcceptModal() {
  document.getElementById('acceptModal').style.display = 'none';
}
document.getElementById('confirmAcceptBtn').addEventListener('click', function () {
  this.textContent = 'Processing…';
  this.disabled = true;
  document.getElementById('acceptForm').submit();
});
document.getElementById('acceptModal').addEventListener('click', function (e) {
  if (e.target === this) closeAcceptModal();
});
</script>
</body>
</html>

