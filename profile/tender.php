<?php
/**
 * Public Tender Reference Page — GeM-style structured layout, GooseDock theme.
 * URL: /profile/tender.php?id=<public_id>
 * Visibility: PUBLIC — de-identified. Client contact is admin/manager only.
 */
declare(strict_types=1);
require_once __DIR__ . '/_shared.php';
require_once __DIR__ . '/../config/agency_scorecard.php';

$pid = trim((string)($_GET['id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9.\-]{10,25}$/', $pid)) {
    http_response_code(400);
    die('Invalid tender ID.');
}

$db = getDB();
$stmt = $db->prepare(
    "SELECT t.id, t.public_id, t.title, t.security_type, t.tender_type, t.description,
            t.special_req, t.city, t.state, t.pincode,
            t.num_guards, t.value_min, t.value_max, t.start_date, t.duration_months,
            t.deadline, t.status, t.created_at, t.is_high_ticket,
            u.public_id AS client_pid,
            u.name  AS client_name,
            u.email AS client_email,
            u.phone AS client_phone,
            c.company_name,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count
     FROM tenders t
     JOIN users   u ON u.id = t.client_id
     LEFT JOIN clients c ON c.user_id = t.client_id
     WHERE t.public_id = ?"
);
$stmt->execute([$pid]);
$tender = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$tender) {
    http_response_code(404);
    die('Tender not found.');
}

/* ── Participating Agencies — auth + data ─────────────── */
$_paVis  = function_exists('isLoggedIn') && isLoggedIn();
$_paRole = $_paVis ? currentRole() : null;
$_paUid  = $_paVis ? currentUserId() : null;
$canViewParticipants = in_array($_paRole, ['admin','manager'], true);
$isStaff             = in_array($_paRole, ['admin','manager'], true); // admin/manager only → may see client contact
if (!$canViewParticipants && $_paRole === 'client' && $_paUid) {
    $ownsQ = $db->prepare("SELECT 1 FROM tenders WHERE public_id = ? AND client_id = ?");
    $ownsQ->execute([$pid, $_paUid]);
    $canViewParticipants = (bool)$ownsQ->fetchColumn();
}
$paBids = []; $lowestId = null;
$paTotal = $paVerified = $paPremium = 0;
$paMin = INF; $paMax = 0.0; $paSum = 0.0; $paNewest = '';
$paAvg = 0; $paNewFmt = '—';
if ($canViewParticipants) {
    $_hasGst = (bool)$db->query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='bids' AND column_name='gst_inclusive'")->fetch();
    $_gstSel = $_hasGst ? ', b.gst_inclusive' : ', NULL AS gst_inclusive';
    $bQ = $db->prepare(
        "SELECT b.public_id AS bid_pid, b.quoted_price, b.terms $_gstSel,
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
         ORDER BY b.quoted_price ASC"
    );
    $bQ->execute([$tender['id']]);
    $paBids = $bQ->fetchAll();

    /* ── Reveal set: which agencies' identities are visible to this viewer? ── *
     * Staff (admin/manager): always see real identity.                          *
     * Client-owner: only the winning agency after revealed_at is set.           *
     * Anyone else: no real identity ever shown in this context.                 */
    $revealedAgencyIds = [];
    if ($isStaff) {
        $revealedAgencyIds = array_map('intval', array_column($paBids, 'agency_id'));
    } elseif ($_paRole === 'client' && $_paUid && !empty($paBids)) {
        $revSt = $db->prepare(
            "SELECT agency_id FROM accepted_deals
             WHERE tender_id = ? AND client_id = ? AND revealed_at IS NOT NULL"
        );
        $revSt->execute([$tender['id'], $_paUid]);
        $revealedAgencyIds = array_map('intval', $revSt->fetchAll(PDO::FETCH_COLUMN));
    }

    if (!empty($paBids)) {
        $prices = array_column($paBids, 'quoted_price', 'id');
        asort($prices);
        $lowestId = array_key_first($prices);
    }
    $paTotal = count($paBids);
    foreach ($paBids as $_b) {
        $p = (float)$_b['quoted_price'];
        $paSum += $p;
        if ($p < $paMin) $paMin = $p;
        if ($p > $paMax) $paMax = $p;
        $_lic = trim((string)($_b['license_no'] ?? ''));
        if ($_lic && $_lic !== 'PENDING') $paVerified++;
        $_isP = ($_b['agency_plan_type'] === 'premium')
            && ($_b['agency_prem_end'] === null || strtotime((string)($_b['agency_prem_end'] ?? '0')) > time());
        if ($_isP) $paPremium++;
        $_cAt = (string)($_b['created_at'] ?? '');
        if ($_cAt && (!$paNewest || $_cAt > $paNewest)) $paNewest = $_cAt;
    }
    $paAvg    = $paTotal > 0 ? (int)round($paSum / $paTotal) : 0;
    $paMin    = ($paMin === INF) ? 0 : (int)$paMin;
    $paMax    = (int)$paMax;
    $paNewFmt = $paNewest ? date('d M · h:i A', strtotime($paNewest)) : '—';
}

profileHeader($tender['title']);

$daysLeft        = daysUntilDeadline($tender['deadline']);
$deadlineExpired = $daysLeft <= 0;
$isLive          = $tender['status'] === 'live' && !$deadlineExpired;
$dlColor         = $deadlineExpired ? '#dc2626' : ($daysLeft <= 3 ? '#dc2626' : ($daysLeft <= 7 ? '#d97706' : '#059669'));
$isFixedBudget   = (float)$tender['value_min'] === (float)$tender['value_max'];
$statusLabel     = $isLive ? 'Live' : ($deadlineExpired ? 'Closed' : ucfirst((string)$tender['status']));
$statusClass     = $isLive ? 'live' : ($deadlineExpired ? 'closed' : 'paused');
$locationStr     = trim(($tender['city'] ?? '') . ($tender['state'] ? ', ' . $tender['state'] : '') . (!empty($tender['pincode']) ? ' - ' . $tender['pincode'] : ''), ', ');

$rdMeta = !empty($tender['special_req']) ? parseTenderMeta($tender['special_req']) : null;
if ($rdMeta) {
    $tenderTag     = $rdMeta['tag'];
    $headChips     = $rdMeta['chips'];
    $scheduleHead  = $rdMeta['scheduleHead'];
    $parsedRows    = $rdMeta['rows'];
    $parseOk       = $rdMeta['parseOk'];
    $totalAmt      = $rdMeta['totalAmt'];
    $baseNum       = $rdMeta['base'];
    $gstNum        = $rdMeta['gst'];
    $grandNum      = $rdMeta['grand'];
    $gstIncluded   = $rdMeta['gstIncluded'];
    $moSuffix      = $rdMeta['isMonthly'] ? ' /mo' : '';
    $showBreakdown = !empty($parsedRows) && $baseNum > 0;
}
?>
<style>
/* ════════════════════════════════════════════════════════════
   Tender page — GeM-style structure · GooseDock palette · compact
   (designed to fit details in one viewport — no scrolling needed)
   ════════════════════════════════════════════════════════════ */
.gp-shell{max-width:1240px}
.tdr-wrap{display:flex;flex-direction:column;gap:12px}

/* ── Title band (compact) ── */
.tdr-titleband{
  background:#fff;border:1px solid rgba(26,20,20,.1);border-left:5px solid #2c6a54;
  padding:10px 16px;box-shadow:0 2px 6px rgba(44,106,84,.06);
  display:flex;align-items:center;gap:12px;flex-wrap:wrap;
}
.tdr-kicker{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;letter-spacing:1.2px;
  text-transform:uppercase;color:#c0654a;background:rgba(192,101,74,.1);
  border:1px solid rgba(192,101,74,.35);padding:2px 8px;border-radius:3px;flex-shrink:0;
}
.tdr-name{
  margin:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:1.1rem;font-weight:800;
  color:#2c6a54;letter-spacing:-.3px;line-height:1.2;flex:1;min-width:200px;
}
.tdr-status{
  display:inline-flex;align-items:center;gap:5px;padding:2px 9px;border-radius:3px;border:1px solid;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;flex-shrink:0;
}
.tdr-status .dot{width:5px;height:5px;border-radius:50%;background:currentColor}
.tdr-status.live{color:#059669;background:rgba(5,150,105,.08);border-color:rgba(5,150,105,.35)}
.tdr-status.live .dot{animation:tdrPulse 1.6s infinite}
@keyframes tdrPulse{70%{box-shadow:0 0 0 5px transparent}100%{box-shadow:0 0 0 0 transparent}}
.tdr-status.closed{color:#dc2626;background:rgba(220,38,38,.07);border-color:rgba(220,38,38,.3)}
.tdr-status.paused{color:rgba(26,20,20,.55);background:rgba(26,20,20,.05);border-color:rgba(26,20,20,.2)}
.tdr-ht{
  display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:3px;flex-shrink:0;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
  color:#7a4a00;background:#ffe9c4;border:1px solid #ecc27c;
}
.tdr-ht svg{width:9px;height:9px}
.tdr-id{
  font-family:'Inter',monospace;font-size:.68rem;font-weight:700;color:rgba(26,20,20,.5);
  letter-spacing:.4px;flex-shrink:0;
}
.tdr-id b{color:#2c6a54}
.tdr-meta{
  width:100%;display:flex;flex-wrap:wrap;gap:4px 16px;
  font-size:.74rem;color:rgba(26,20,20,.62);font-weight:600;
}
.tdr-meta span{display:inline-flex;align-items:center;gap:5px}
.tdr-meta i{width:12px;height:12px;color:#c0654a}

/* ── Two-column composition ── */
.tdr-grid{display:grid;grid-template-columns:minmax(0,2.1fr) minmax(250px,1fr);gap:12px;align-items:start}
.tdr-col{display:flex;flex-direction:column;gap:12px;min-width:0}

/* ── Card + GeM-style header bar (GooseDock paint) ── */
.tdr-card{background:#fff;border:1px solid rgba(26,20,20,.1);box-shadow:0 2px 6px rgba(44,106,84,.06);overflow:hidden}
.tdr-hd{
  display:flex;align-items:center;gap:8px;padding:8px 14px;
  background:linear-gradient(180deg,#2c6a54,#1f5742);border-bottom:2px solid #c0654a;
}
.tdr-hd i{width:13px;height:13px;color:#FFD79E!important;flex-shrink:0}
.tdr-hd h2{margin:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#FAF9F5}
.tdr-hd .aside{margin-left:auto;font-size:.58rem;font-weight:700;color:rgba(255,215,158,.85);letter-spacing:.6px;text-transform:uppercase}

/* ── GeM-style bordered spec grid ── */
.spec-grid{display:grid;grid-template-columns:repeat(3,1fr);border-left:1px solid rgba(44,106,84,.14)}
.spec{padding:8px 12px;border-bottom:1px solid rgba(44,106,84,.14);border-right:1px solid rgba(44,106,84,.14);background:#fff;min-width:0}
.spec:nth-last-child(-n+3){border-bottom:none}
.spec-k{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:.7px;
  text-transform:uppercase;color:rgba(26,20,20,.5);margin-bottom:2px;display:flex;align-items:center;gap:4px;
}
.spec-k i{width:11px;height:11px;color:#2c6a54;flex-shrink:0}
.spec-v{font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#1a1414;line-height:1.2;overflow-wrap:break-word}
.spec-v small{display:block;font-family:'Inter',sans-serif;font-size:.6rem;font-weight:600;color:rgba(26,20,20,.5);margin-top:1px}
.spec-v.amount{color:#c0654a;font-size:.9rem}
.spec.hl{background:rgba(44,106,84,.04)}

/* ── Description strip ── */
.tdr-desc{padding:9px 14px;border-top:1px solid rgba(44,106,84,.12);background:#fffdf8}
.tdr-desc .lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;color:#2c6a54;margin-bottom:3px}
.tdr-desc p{margin:0;font-size:.78rem;color:#1a1414;line-height:1.5}

/* ── Schedule (chips + table) ── */
.tdr-sched{padding:10px 14px}
.sr-chips{display:flex;flex-wrap:wrap;gap:5px;margin-bottom:9px}
.sr-chip{
  display:inline-flex;align-items:center;gap:4px;padding:3px 8px;background:#fff;
  border:1px solid rgba(44,106,84,.2);border-radius:3px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;color:#2c6a54;
}
.sr-chip i{color:#c0654a;width:10px;height:10px}
.sr-chip-tag{background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FFD79E;border-color:#1f5742}
.sr-chip-tag i{color:#FFD79E!important}
.sr-table-wrap{overflow-x:auto;border:1px solid rgba(44,106,84,.15);background:#fff}
.sr-table{width:100%;border-collapse:collapse;font-family:'Inter',sans-serif;font-size:.74rem;color:#1a1414}
.sr-table thead th{
  text-align:left;white-space:nowrap;padding:6px 10px;
  background:linear-gradient(180deg,#2c6a54,#235640);color:#fff;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
  border-right:1px solid rgba(255,255,255,.12);
}
.sr-table tbody td{padding:6px 10px;border-top:1px solid rgba(44,106,84,.1);border-right:1px solid rgba(44,106,84,.08);vertical-align:middle;line-height:1.3}
.sr-table tbody tr:nth-child(even) td{background:rgba(44,106,84,.03)}
.sr-table tbody tr:hover td{background:rgba(192,101,74,.05)}
.sr-table .sr-num{text-align:right;white-space:nowrap}
.sr-table .sr-num strong{color:#2c6a54;font-weight:900}
.sr-rownum{
  display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:3px;
  background:#c0654a;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;
}
.sr-timing{display:inline-block;padding:1px 7px;background:rgba(44,106,84,.07);border:1px solid rgba(44,106,84,.16);border-radius:3px;font-weight:600;white-space:nowrap}
.sr-rows{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:5px}
.sr-rows li{padding:6px 10px;background:#fff;border:1px solid rgba(44,106,84,.1);border-left:2px solid #c0654a;font-size:.74rem;line-height:1.4}

/* ── Right rail: key/value reference rows ── */
.tdr-kv{padding:6px 14px}
.tdr-kv-row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px dashed rgba(44,106,84,.15)}
.tdr-kv-row:last-child{border-bottom:none}
.tdr-kv-k{font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:rgba(26,20,20,.5)}
.tdr-kv-v{font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;color:#1a1414;text-align:right}
.tdr-kv-v.mono{font-family:'Inter',monospace;font-size:.68rem}
.tdr-kv-v a{color:#2c6a54;text-decoration:none}
.tdr-kv-v a:hover{color:#c0654a;text-decoration:underline}

/* ── Pricing box ── */
.sr-pay{background:#fff}
.sr-pay-row{
  display:flex;align-items:center;justify-content:space-between;gap:10px;padding:7px 14px;
  font-family:'Inter',sans-serif;font-size:.76rem;color:#1a1414;border-top:1px solid rgba(44,106,84,.08);
}
.sr-pay-row:first-child{border-top:none}
.sr-pay-lbl{display:inline-flex;align-items:center;gap:5px;font-weight:600;color:rgba(26,20,20,.7)}
.sr-pay-lbl small{font-weight:500;color:rgba(26,20,20,.4);font-size:.6rem}
.sr-pay-amt{font-weight:800;color:#1a1414;white-space:nowrap}
.sr-pay-note .sr-pay-amt{font-weight:600;color:#c0654a;font-size:.68rem}
.sr-pay-grand{background:linear-gradient(180deg,#2c6a54,#1f5742);border-top:2px solid #c0654a}
.sr-pay-grand .sr-pay-lbl{color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800}
.sr-pay-grand .sr-pay-lbl i{color:#FFD79E;width:13px;height:13px}
.sr-pay-grand .sr-pay-amt{color:#FFD79E;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:.86rem}
.sr-total{
  display:inline-flex;align-items:center;gap:6px;margin:10px 14px;padding:7px 12px;
  background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FFD79E;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:900;border-bottom:3px solid #c0654a;
}
.sr-total i{color:#FFD79E!important;width:12px;height:12px}

/* ── Restricted client card (staff only) ── */
.tdr-card.restricted .tdr-hd{background:linear-gradient(180deg,#8a3d27,#6d2e1c);border-bottom-color:#FFD79E}
.restricted-badge{
  margin-left:auto;display:inline-flex;align-items:center;gap:4px;padding:1px 7px;border-radius:999px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.5rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
  color:#FFD79E;background:rgba(255,255,255,.12);border:1px solid rgba(255,215,158,.4);
}
.restricted-badge i{width:9px;height:9px;color:#FFD79E!important}
.tdr-card.restricted .tdr-kv-v a{color:#8a3d27}

/* ── Responsive ── */
@media(max-width:1100px){.spec-grid{grid-template-columns:repeat(2,1fr)}.spec:nth-last-child(-n+3){border-bottom:1px solid rgba(44,106,84,.14)}.spec:nth-last-child(-n+2){border-bottom:none}}
@media(max-width:900px){
  .tdr-grid{grid-template-columns:1fr}
  .tdr-name{font-size:1rem}
}
@media(max-width:560px){
  .spec-grid{grid-template-columns:1fr 1fr}
  .tdr-titleband{padding:10px 12px}
  .tdr-id{width:100%}
}
</style>

<div class="tdr-wrap">

  <!-- ── Title band ── -->
  <section class="tdr-titleband">
    <span class="tdr-kicker">Security Tender</span>
    <h1 class="tdr-name"><?= e($tender['title']) ?></h1>
    <span class="tdr-status <?= $statusClass ?>"><span class="dot"></span><?= e($statusLabel) ?></span>
    <?php if ($tender['is_high_ticket']): ?>
      <span class="tdr-ht"><svg viewBox="0 0 24 24" fill="currentColor"><polygon points="12,2 15,8.5 22,9.5 17,14.5 18.3,22 12,18.5 5.7,22 7,14.5 2,9.5 9,8.5"/></svg> High-Ticket</span>
    <?php endif; ?>
    <span class="tdr-id">ID: <b><?= e(strtoupper(formatPublicId($tender['public_id']))) ?></b></span>
    <div class="tdr-meta">
      <span><i data-lucide="shield"></i> <?= e($tender['security_type']) ?> · <?= ucfirst((string)$tender['tender_type']) ?> Basis</span>
      <?php if ($locationStr): ?><span><i data-lucide="map-pin"></i> <?= e($locationStr) ?></span><?php endif; ?>
      <span><i data-lucide="users"></i> <?= (int)$tender['num_guards'] ?> Guard<?= (int)$tender['num_guards'] === 1 ? '' : 's' ?></span>
      <span><i data-lucide="calendar"></i> Posted <?= date('d M Y', strtotime($tender['created_at'])) ?></span>
    </div>
  </section>

  <!-- ── Two-column composition ── -->
  <div class="tdr-grid">

    <!-- LEFT: summary specs + schedule -->
    <div class="tdr-col">

      <section class="tdr-card">
        <div class="tdr-hd"><i data-lucide="clipboard-list"></i><h2>Tender Summary</h2><span class="aside">Key Particulars</span></div>
        <div class="spec-grid">
          <div class="spec hl">
            <div class="spec-k"><i data-lucide="indian-rupee"></i> Budget<?= !$isFixedBudget ? ' Range' : '' ?></div>
            <div class="spec-v amount">
              <?php if ($isFixedBudget): ?>
                <?= formatBudgetRange($tender['value_min'], $tender['value_max']) ?>
              <?php else: ?>
                <?= formatBudgetRangeLakhs($tender['value_min'], $tender['value_max']) ?>
              <?php endif; ?>
              <small>per month</small>
            </div>
          </div>
          <div class="spec">
            <div class="spec-k"><i data-lucide="play"></i> Start Date</div>
            <div class="spec-v"><?= $tender['start_date'] ? date('d M Y', strtotime($tender['start_date'])) : '—' ?></div>
          </div>
          <div class="spec">
            <div class="spec-k"><i data-lucide="repeat"></i> Contract</div>
            <div class="spec-v"><?= (int)$tender['duration_months'] > 0
                ? ((int)$tender['duration_months'] . ' Month' . ((int)$tender['duration_months'] === 1 ? '' : 's'))
                : 'Open-ended' ?><?= (int)$tender['duration_months'] > 0 ? '' : '<small>monthly recurring</small>' ?></div>
          </div>
          <div class="spec hl">
            <div class="spec-k"><i data-lucide="calendar-clock"></i> Bid Deadline</div>
            <div class="spec-v" style="color:<?= $dlColor ?>"><?= date('d M Y', strtotime($tender['deadline'])) ?>
              <small><?= $deadlineExpired ? 'Closed' : ($daysLeft . ' day' . ($daysLeft !== 1 ? 's' : '') . ' left') ?></small>
            </div>
          </div>
          <div class="spec">
            <div class="spec-k"><i data-lucide="users"></i> Guards Required</div>
            <div class="spec-v"><?= (int)$tender['num_guards'] ?> Guard<?= (int)$tender['num_guards'] === 1 ? '' : 's' ?></div>
          </div>
          <div class="spec">
            <div class="spec-k"><i data-lucide="inbox"></i> Bids Received</div>
            <div class="spec-v"><?= (int)$tender['bid_count'] ?><small>anonymous · sealed</small></div>
          </div>
        </div>
        <?php if (!empty($tender['description'])): ?>
        <div class="tdr-desc">
          <div class="lbl">Scope / Description</div>
          <p><?= nl2br(e($tender['description'])) ?></p>
        </div>
        <?php endif; ?>
      </section>

      <?php if ($rdMeta && !empty($parsedRows)): ?>
      <section class="tdr-card">
        <div class="tdr-hd"><i data-lucide="calendar-days"></i><h2>Deployment Schedule</h2>
          <?php if ($scheduleHead): ?><span class="aside"><?= e($scheduleHead) ?></span><?php endif; ?>
        </div>
        <div class="tdr-sched">
          <div class="sr-chips">
            <?php if ($tenderTag): ?>
              <span class="sr-chip sr-chip-tag"><i data-lucide="briefcase"></i> <?= e($tenderTag) ?></span>
            <?php endif; ?>
            <?php foreach ($headChips as $c): if ($c === '') continue;
              $isGst  = stripos($c, 'GST') !== false;
              $isFood = stripos($c, 'Food') !== false || stripos($c, 'Stay') !== false;
              $icon   = $isGst ? 'percent' : ($isFood ? 'utensils' : 'tag');
            ?>
              <span class="sr-chip"><i data-lucide="<?= $icon ?>"></i> <?= e($c) ?></span>
            <?php endforeach; ?>
          </div>

          <?php if ($parseOk): ?>
            <div class="sr-table-wrap">
              <table class="sr-table">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Work Period</th>
                    <th>Guards</th>
                    <th>Shift</th>
                    <th>Duty Timing</th>
                    <th>Rate</th>
                    <th class="sr-num">Subtotal</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($parsedRows as $r): ?>
                    <tr>
                      <td><span class="sr-rownum"><?= e($r['n'] ?: '–') ?></span></td>
                      <td><?= e($r['period'] ?: '—') ?></td>
                      <td><strong><?= e($r['guards'] ?: '—') ?></strong> guard<?= $r['guards'] === '1' ? '' : 's' ?></td>
                      <td><?= e($r['duty'] ?: '—') ?></td>
                      <td><span class="sr-timing"><?= e($r['timing'] ?: '—') ?></span></td>
                      <td><?= e($r['rate'] ?: '—') ?></td>
                      <td class="sr-num"><strong><?= e($r['total'] ?: '—') ?></strong></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <ol class="sr-rows">
              <?php foreach ($parsedRows as $r): ?>
                <li><?= e(trim(($r['guards'] ? $r['guards'].' guards · ' : '') . ($r['rate'] ? $r['rate'].' · ' : '') . ($r['duty'] ?: '') . ($r['period'] ? ' · '.$r['period'] : '') . ($r['total'] ? ' = '.$r['total'] : ''), ' ·')) ?></li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>
        </div>
      </section>
      <?php endif; ?>

<?php if ($canViewParticipants): ?>
<!-- ╔══════════════════════════════════════════════════════════╗
     ║  PARTICIPATING AGENCIES — Enterprise Procurement Panel  ║
     ╚══════════════════════════════════════════════════════════╝ -->
<section class="pa-section" id="paSection">

  <div class="pa-hd">
    <div class="pa-hd-left">
      <div class="pa-hd-icon">
        <svg viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
          <defs><linearGradient id="paHdSh" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#4ea888"/><stop offset="55%" stop-color="#2c6a54"/><stop offset="100%" stop-color="#13322a"/></linearGradient></defs>
          <path d="M16 3 L26 6.2 V14.5 c0 6.5-4.5 10.5-10 12.5-5.5-2-10-6-10-12.5 V6.2 z" fill="url(#paHdSh)" stroke="#0a1f18" stroke-width=".5"/>
          <path d="M11 15.5 L14.5 19 L21 12" fill="none" stroke="#FFD79E" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
      </div>
      <div class="pa-hd-text">
        <div class="pa-hd-eyebrow"><span class="pa-hd-dot"></span> Participating Agencies</div>
        <h2 class="pa-hd-title">Bidder Intelligence Panel</h2>
      </div>
    </div>
    <div class="pa-hd-right">
      <span class="pa-hd-count"><?= $paTotal ?></span>
      <span class="pa-hd-count-lbl">bid<?= $paTotal !== 1 ? 's' : '' ?> received</span>
    </div>
  </div>

  <?php if ($paTotal > 0): ?>

  <!-- Stats strip -->
  <div class="pa-stats-strip">
    <div class="pa-stat-tile">
      <span class="pa-stat-ico"><i data-lucide="users"></i></span>
      <span class="pa-stat-lbl">Participants</span>
      <span class="pa-stat-val"><?= $paTotal ?></span>
    </div>
    <div class="pa-stat-tile pa-stat-teal">
      <span class="pa-stat-ico"><i data-lucide="shield-check"></i></span>
      <span class="pa-stat-lbl">Verified</span>
      <span class="pa-stat-val"><?= $paVerified ?></span>
    </div>
    <div class="pa-stat-tile pa-stat-green">
      <span class="pa-stat-ico"><i data-lucide="trending-down"></i></span>
      <span class="pa-stat-lbl">Lowest Bid</span>
      <span class="pa-stat-val">₹<?= number_format($paMin) ?></span>
    </div>
    <div class="pa-stat-tile pa-stat-coral">
      <span class="pa-stat-ico"><i data-lucide="indian-rupee"></i></span>
      <span class="pa-stat-lbl">Avg Bid</span>
      <span class="pa-stat-val">₹<?= number_format($paAvg) ?></span>
    </div>
    <div class="pa-stat-tile pa-stat-amber">
      <span class="pa-stat-ico"><i data-lucide="trending-up"></i></span>
      <span class="pa-stat-lbl">Highest Bid</span>
      <span class="pa-stat-val">₹<?= number_format($paMax) ?></span>
    </div>
  </div>

  <!-- Controls: search + filter pills + sort pills + result count -->
  <div class="pa-ctrl">
    <div class="pa-search-wrap">
      <i data-lucide="search" class="pa-search-ico"></i>
      <input type="text" class="pa-search-inp" id="paSearch"
             placeholder="Agency name, ID, city, email…" autocomplete="off">
      <button type="button" class="pa-search-clr" id="paSearchClr" style="display:none" aria-label="Clear">
        <i data-lucide="x"></i>
      </button>
    </div>
    <div class="pa-pills-wrap">
      <div class="pa-pill-group" id="paFilterGroup">
        <button class="pa-pill pa-pill-act" data-filter="all">All</button>
        <button class="pa-pill" data-filter="verified">Verified</button>
        <button class="pa-pill" data-filter="premium">Premium</button>
        <button class="pa-pill" data-filter="standard">Standard</button>
      </div>
      <span class="pa-pill-sep"></span>
      <label class="pa-sort-wrap">
        <i data-lucide="arrow-up-down"></i>
        <select class="pa-sort-sel" id="paSort">
          <option value="bid_asc">Sort: Lowest Bid First</option>
          <option value="bid_desc">Sort: Highest Bid First</option>
          <option value="date_desc">Sort: Newest First</option>
          <option value="date_asc">Sort: Oldest First</option>
          <option value="score_desc">Sort: Top Rated First</option>
          <option value="exp_desc">Sort: Most Experienced</option>
        </select>
      </label>
    </div>
    <span class="pa-result-lbl" id="paResultCount"><?= $paTotal ?> shown</span>
  </div>

  <!-- Enterprise table -->
  <div class="pa-table-outer" id="paTableOuter">
    <table class="pa-table" id="paTable">
      <thead>
        <tr>
          <th class="pa-th-c pa-th-num">#</th>
          <th>Agency</th>
          <th>Credentials</th>
          <th class="pa-th-c">Score</th>
          <th class="pa-th-r">Bid Amount</th>
          <th>Placed On</th>
          <th class="pa-th-c">Status</th>
          <th class="pa-th-c">View</th>
        </tr>
      </thead>
      <tbody id="paTbody">
      <?php foreach ($paBids as $i => $b):
        $bScore      = agencyScorecard($b);
        $bStars      = max(1, min(5, (int)ceil($bScore['total'] / 20)));
        $agIsPrem    = ($b['agency_plan_type'] === 'premium')
            && ($b['agency_prem_end'] === null || strtotime((string)($b['agency_prem_end'] ?? '0')) > time());

        /* ── Identity reveal gate ─────────────────────────────────────────────
         * Staff always see real identity. Clients only see the winner's real
         * identity after the deal is created (revealed_at IS NOT NULL).
         * Everyone else sees only the anonymous label.
         * ──────────────────────────────────────────────────────────────────── */
        $isRevealed  = in_array((int)$b['agency_id'], $revealedAgencyIds, true);
        $anonLabel   = (string)($b['anon_label'] ?? ('Bidder ' . ($i + 1)));

        // PII fields — only populated when identity is revealed
        $agName      = $isRevealed ? ((string)($b['agency_name'] ?? '') ?: $anonLabel) : $anonLabel;
        $agLogo      = ($isRevealed && !empty($b['logo_path'])) ? (APP_URL . '/' . ltrim((string)$b['logo_path'], '/')) : '';
        $agPid       = $isRevealed ? (string)($b['agency_pid'] ?? '') : '';
        $agIdDisp    = ($isRevealed && $agPid) ? ('AGY-' . strtoupper(substr(str_replace('-', '', $agPid), 0, 8))) : '';
        $agEmail     = $isRevealed ? (string)($b['agency_email'] ?? '') : '';
        $profileUrl  = ($isRevealed && $agPid) ? (APP_URL . '/profile/agency.php?id=' . urlencode($agPid)) : '';

        // Non-PII fields — always visible (needed for bid comparison)
        $agCity      = (string)($b['agency_city'] ?? $b['city'] ?? '');
        $agState     = (string)($b['state'] ?? '');
        $agJoined    = (string)($b['agency_joined'] ?? '');
        $agExpYrs    = $agJoined ? (int)floor((time() - strtotime($agJoined)) / (365.25 * 86400)) : 0;
        $agWins      = (int)($b['tender_wins'] ?? 0);

        // Credential badges — show presence (verified/ISO/etc.) but hide the
        // actual license number in tooltips until identity is revealed.
        $_rawLic     = trim((string)($b['license_no'] ?? ''));
        if ($_rawLic === 'PENDING') $_rawLic = '';
        $isVerified  = !empty($_rawLic);
        // $agLicense: truthy = show PSARA badge; value = tooltip text
        $agLicense   = $isVerified ? ($isRevealed ? $_rawLic : 'Verified') : '';
        $agPsaraExp  = (string)($b['psara_expiry'] ?? '');  // always load for status computation
        $agIso       = !empty($b['iso_certified']) && (int)$b['iso_certified'] === 1;
        $agGovt      = !empty($b['has_govt_experience']) && (int)$b['has_govt_experience'] === 1;
        $agMsme      = !empty($b['has_msme_certificate']) && (int)$b['has_msme_certificate'] === 1;
        $agTrain     = !empty($b['has_training_center']) && (int)$b['has_training_center'] === 1;

        $bidIsWinner = ($b['status'] === 'accepted');
        $bidIsLowest = ($b['id'] == $lowestId) && count($paBids) > 1;
        $bidDate     = (string)($b['created_at'] ?? '');
        $bStatInfo = match ($b['status']) {
          'submitted'   => ['Submitted',   '#2c6a54', 'rgba(44,106,84,.1)'],
          'shortlisted' => ['Shortlisted', '#c0654a', 'rgba(192,101,74,.1)'],
          'accepted'    => ['Winner',      '#059669', 'rgba(5,150,105,.1)'],
          'rejected'    => ['Rejected',    '#dc2626', 'rgba(220,38,38,.08)'],
          'withdrawn'   => ['Withdrawn',   '#6b6b6b', 'rgba(0,0,0,.05)'],
          default       => [ucfirst($b['status']), '#6b6b6b', 'rgba(0,0,0,.05)'],
        };
        $initials   = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $agName), 0, 2) ?: 'AG');
      ?>
        <tr class="pa-row<?= $bidIsWinner ? ' pa-winner' : '' ?><?= $bidIsLowest && !$bidIsWinner ? ' pa-lowest' : '' ?>"
            data-name="<?= e(strtolower($agName)) ?>"
            data-id="<?= e(strtolower($agIdDisp)) ?>"
            data-city="<?= e(strtolower($agCity)) ?>"
            data-email="<?= e(strtolower($agEmail)) ?>"
            data-verified="<?= $isVerified ? '1' : '0' ?>"
            data-premium="<?= $agIsPrem ? '1' : '0' ?>"
            data-bid="<?= (float)$b['quoted_price'] ?>"
            data-score="<?= (int)$bScore['total'] ?>"
            data-date="<?= e($bidDate) ?>"
            data-exp="<?= $agExpYrs ?>">

          <td class="pa-td pa-td-num">
            <?php if ($bidIsWinner): ?>
              <span class="pa-trophy" title="Winning bid — accepted">
                <svg viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg">
                  <path d="M4 3h12v5a6 6 0 0 1-12 0V3zm14 0h-1v5a6.97 6.97 0 0 1-.496 2.596A4 4 0 0 0 18 7V3zm-3 11a7.03 7.03 0 0 1-10 0V15h10v-1zM9 15v3H7v1h6v-1h-2v-3h-2zM2 7a4 4 0 0 0 1.496 3.096A6.97 6.97 0 0 1 3 8V3H2v4z"/>
                </svg>
              </span>
            <?php else: ?>
              <span class="pa-seq"><?= $i + 1 ?></span>
            <?php endif; ?>
          </td>

          <td class="pa-td pa-td-agency">
            <?php if ($agLogo): ?>
              <img src="<?= e($agLogo) ?>" alt="<?= e($agName) ?>" class="pa-logo" loading="lazy">
            <?php else: ?>
              <div class="pa-logo-init"><?= e($initials) ?></div>
            <?php endif; ?>
            <div class="pa-ag-info">
              <span class="pa-ag-name"><?= e($agName) ?></span>
              <span class="pa-ag-id"><?= e($agIdDisp) ?></span>
              <?php if ($agCity): ?>
                <span class="pa-ag-loc"><i data-lucide="map-pin"></i><?= e($agCity) ?><?= $agState && $agState !== $agCity ? ', ' . e(substr($agState, 0, 2)) : '' ?></span>
              <?php endif; ?>
              <span class="pa-ag-meta">
                <?php if ($agIsPrem): ?><span class="pa-prem"><i data-lucide="star"></i> Premium</span><?php endif; ?>
                <?php if ($agWins > 0): ?><span class="pa-ag-wins"><i data-lucide="trophy"></i> <?= $agWins ?> win<?= $agWins !== 1 ? 's' : '' ?></span><?php endif; ?>
                <?php if ($agExpYrs > 0): ?><span class="pa-ag-exp"><?= $agExpYrs ?> yr<?= $agExpYrs !== 1 ? 's' : '' ?> on platform</span><?php endif; ?>
              </span>
            </div>
          </td>

          <td class="pa-td pa-td-creds">
            <?php
              $psaraExpTs      = $agPsaraExp ? strtotime($agPsaraExp) : 0;
              $psaraExpired    = $psaraExpTs > 0 && $psaraExpTs < strtotime('today');
              $psaraDaysRemain = $psaraExpTs > 0 ? (int)ceil(($psaraExpTs - strtotime('today')) / 86400) : null;
              $psaraExpiring   = !$psaraExpired && $psaraDaysRemain !== null && $psaraDaysRemain <= 30;
            ?>
            <div class="pa-badges-row">
              <?php if ($agLicense): ?>
                <?php
                  // Tooltip wording: show license number only after reveal
                  $_psaraTip = $isRevealed
                    ? ($psaraExpired ? 'PSARA expired: ' . $agLicense : ($psaraExpiring ? 'PSARA expiring in ' . $psaraDaysRemain . 'd: ' . $agLicense : 'PSARA: ' . $agLicense))
                    : ($psaraExpired ? 'PSARA Expired' : ($psaraExpiring ? 'PSARA Expiring Soon' : 'PSARA Verified'));
                ?>
                <?php if ($psaraExpired): ?>
                  <span class="pa-badge" style="color:#dc2626;border-color:rgba(220,38,38,.3);background:rgba(220,38,38,.06)"
                        title="<?= e($_psaraTip) ?>"><i data-lucide="shield-x"></i>PSARA</span>
                <?php elseif ($psaraExpiring): ?>
                  <span class="pa-badge" style="color:#d97706;border-color:rgba(217,119,6,.3);background:rgba(217,119,6,.06)"
                        title="<?= e($_psaraTip) ?>"><i data-lucide="shield-alert"></i>PSARA</span>
                <?php else: ?>
                  <span class="pa-badge pa-bdg-psara" title="<?= e($_psaraTip) ?>"><i data-lucide="shield-check"></i>PSARA</span>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($agIso): ?>
                <span class="pa-badge pa-bdg-iso" title="ISO Certified"><i data-lucide="award"></i>ISO</span>
              <?php endif; ?>
              <?php if ($agGovt): ?>
                <span class="pa-badge pa-bdg-govt" title="Government Experience"><i data-lucide="landmark"></i>Govt</span>
              <?php endif; ?>
              <?php if ($agMsme): ?>
                <span class="pa-badge pa-bdg-msme" title="MSME Registered"><i data-lucide="badge-check"></i>MSME</span>
              <?php endif; ?>
              <?php if ($agTrain): ?>
                <span class="pa-badge pa-bdg-train" title="Training Center"><i data-lucide="graduation-cap"></i>Train</span>
              <?php endif; ?>
              <?php if (!$agLicense && !$agIso && !$agGovt && !$agMsme && !$agTrain): ?>
                <span class="pa-badge pa-bdg-pending"><i data-lucide="clock"></i>Pending</span>
              <?php endif; ?>
            </div>
            <?php if ($agLicense && $agPsaraExp):
              $expClass = $psaraExpired ? 'pa-exp-past' : ($psaraExpiring ? 'pa-exp-warn' : 'pa-exp-ok');
            ?>
              <span class="pa-lic-exp-row <?= $expClass ?>">
                <?php if ($isRevealed): ?>
                  <?= $psaraExpired ? 'Exp: ' : ($psaraExpiring ? 'Exp: ' : 'Valid to: ') ?>
                  <?= e(date('d M Y', $psaraExpTs)) ?>
                  <?php if ($psaraExpiring): ?>(<?= $psaraDaysRemain ?>d)<?php endif; ?>
                <?php else: ?>
                  <?= $psaraExpired ? 'Expired' : ($psaraExpiring ? 'Expiring Soon' : 'Valid') ?>
                <?php endif; ?>
              </span>
            <?php endif; ?>
          </td>

          <td class="pa-td pa-td-score">
            <?php if ((int)$bScore['total'] <= 0): ?>
              <span class="pa-sc-new" title="Profile not scored yet — agency is new or has an incomplete profile">New</span>
            <?php else: ?>
              <span class="pa-sc-num" style="color:<?= e($bScore['tier']['color']) ?>"><?= (int)$bScore['total'] ?><em>/100</em></span>
              <span class="pa-sc-stars"><?= str_repeat('★', $bStars) . str_repeat('☆', 5 - $bStars) ?></span>
            <?php endif; ?>
          </td>

          <td class="pa-td pa-td-bid">
            <span class="pa-bid-val">₹<?= number_format((float)$b['quoted_price']) ?></span>
            <?php if ($bidIsWinner): ?>
              <span class="pa-winner-tag"><i data-lucide="trophy"></i> Winning</span>
            <?php elseif ($bidIsLowest): ?>
              <span class="pa-lowest-tag"><i data-lucide="trending-down"></i>Lowest</span>
            <?php endif; ?>
          </td>

          <td class="pa-td pa-td-date">
            <span class="pa-date-d"><?= $bidDate ? date('d M Y', strtotime($bidDate)) : '—' ?></span>
            <span class="pa-date-t"><?= $bidDate ? date('h:i A', strtotime($bidDate)) : '' ?></span>
          </td>

          <td class="pa-td pa-td-status">
            <span class="pa-st-badge" style="color:<?= e($bStatInfo[1]) ?>;background:<?= e($bStatInfo[2]) ?>"><?= e($bStatInfo[0]) ?></span>
          </td>

          <td class="pa-td pa-td-action">
            <?php if ($profileUrl): ?>
              <a href="<?= e($profileUrl) ?>" target="_blank" rel="noopener" class="pa-profile-btn" title="View agency profile">
                <i data-lucide="external-link"></i>
              </a>
            <?php else: ?>
              <span class="pa-no-link">—</span>
            <?php endif; ?>
          </td>

        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="pa-pager" id="paPager"></div>

  <div class="pa-no-results" id="paNoResults" style="display:none">
    <i data-lucide="search-x"></i>
    <strong>No agencies match your search</strong>
    <span>Try adjusting the search or filter criteria.</span>
  </div>

  <?php else: ?>

  <div class="pa-empty-state">
    <div class="pa-empty-ico">
      <svg viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <path d="M28 5 L43 10 V24 c0 10-7 17-15 21-8-4-15-11-15-21 V10 z" fill="rgba(44,106,84,.1)" stroke="rgba(44,106,84,.24)" stroke-width="1.2"/>
        <path d="M21 28 L25.5 32.5 L35 22" fill="none" stroke="rgba(44,106,84,.38)" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
    </div>
    <div class="pa-empty-tx">
      <strong class="pa-empty-title">No Agencies Have Participated Yet</strong>
      <span class="pa-empty-sub">Bids submitted for this tender will appear here with credentials, scores, and bid analysis.</span>
    </div>
    <span class="pa-empty-hint"><i data-lucide="hourglass"></i> Awaiting bids</span>
  </div>

  <?php endif; ?>

</section>

<style>
  /* ── Participating Agencies — Enterprise (GooseDock palette) ── */
  .pa-section{
    border:1px solid rgba(44,106,84,.12);
    background:#fff;
    box-shadow:0 8px 32px rgba(44,106,84,.09),0 2px 6px rgba(0,0,0,.04);
    overflow:hidden;
  }
  .pa-hd{
    display:flex;align-items:center;justify-content:space-between;gap:12px;
    padding:7px 14px;
    background:linear-gradient(180deg,#2c6a54,#1f5742);
    border-bottom:2px solid #c0654a;
    flex-wrap:wrap;
  }
  .pa-hd-left{display:flex;align-items:center;gap:9px}
  .pa-hd-icon{
    width:26px;height:26px;flex-shrink:0;border-radius:6px;
    background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.16);
    display:flex;align-items:center;justify-content:center;
  }
  .pa-hd-icon svg{width:17px;height:17px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.3))}
  .pa-hd-text{display:flex;align-items:center;gap:8px}
  .pa-hd-eyebrow{
    display:none;
  }
  .pa-hd-dot{display:inline-block;width:5px;height:5px;background:#c0654a;border-radius:50%;animation:paDotBlink 1.7s infinite}
  @keyframes paDotBlink{0%,100%{opacity:1}50%{opacity:.25}}
  .pa-hd-title{
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;
    color:#FAF9F5;margin:0;letter-spacing:1px;text-transform:uppercase;
  }
  .pa-hd-title::after{
    content:'· Participating Agencies';
    font-size:.58rem;font-weight:700;letter-spacing:.6px;
    color:rgba(255,215,158,.85);margin-left:7px;
  }
  .pa-hd-right{display:flex;align-items:baseline;gap:5px}
  .pa-hd-count{
    font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;
    color:#FFD79E;line-height:1;letter-spacing:-.4px;
  }
  .pa-hd-count-lbl{
    font-family:'Inter',sans-serif;font-size:.64rem;font-weight:600;
    color:rgba(250,249,245,.5);
  }
  .pa-stats-strip{
    display:grid;grid-template-columns:repeat(5,1fr);
    border-bottom:1px solid rgba(44,106,84,.12);
    background:linear-gradient(180deg,#FAF9F5,#fff);
  }
  .pa-stat-tile{
    display:flex;flex-direction:column;align-items:center;gap:2px;
    padding:7px 6px;text-align:center;
    border-right:1px solid rgba(44,106,84,.08);
    transition:background .18s;
  }
  .pa-stat-tile:last-child{border-right:0}
  .pa-stat-tile:hover{background:rgba(44,106,84,.04)}
  .pa-stat-ico{
    width:26px;height:26px;border-radius:7px;
    background:rgba(44,106,84,.08);
    display:flex;align-items:center;justify-content:center;
  }
  .pa-stat-ico i{width:13px;height:13px;color:#2c6a54}
  .pa-stat-coral .pa-stat-ico{background:rgba(192,101,74,.09)} .pa-stat-coral .pa-stat-ico i{color:#c0654a}
  .pa-stat-green .pa-stat-ico{background:rgba(5,150,105,.09)} .pa-stat-green .pa-stat-ico i{color:#059669}
  .pa-stat-amber .pa-stat-ico{background:rgba(217,119,6,.09)} .pa-stat-amber .pa-stat-ico i{color:#d97706}
  .pa-stat-teal  .pa-stat-ico{background:rgba(20,184,166,.09)} .pa-stat-teal  .pa-stat-ico i{color:#0d9488}
  .pa-stat-gold  .pa-stat-ico{background:rgba(251,191,36,.09)} .pa-stat-gold  .pa-stat-ico i{color:#d97706}
  .pa-stat-slate .pa-stat-ico{background:rgba(100,116,139,.09)} .pa-stat-slate .pa-stat-ico i{color:#475569}
  .pa-stat-lbl{
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:800;
    letter-spacing:.8px;text-transform:uppercase;color:rgba(26,20,20,.48);
  }
  .pa-stat-val{
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:900;
    color:#1a1414;letter-spacing:-.2px;line-height:1.15;
  }
  .pa-stat-val-sm{font-size:.68rem;letter-spacing:0}
  .pa-ctrl{
    display:flex;align-items:center;gap:8px;padding:8px 12px;
    border-bottom:1px solid rgba(44,106,84,.1);background:#fff;flex-wrap:wrap;
  }
  .pa-search-wrap{position:relative;flex:0 0 250px;min-width:160px}
  .pa-search-ico{
    position:absolute;left:10px;top:50%;transform:translateY(-50%);
    width:14px;height:14px;color:rgba(26,20,20,.38);pointer-events:none;
  }
  .pa-search-inp{
    width:100%;padding:6px 30px 6px 31px;
    font-family:'Inter',sans-serif;font-size:.8rem;font-weight:500;color:#1a1414;
    background:#FAF9F5;border:1px solid rgba(44,106,84,.2);outline:none;border-radius:6px;
    transition:border-color .18s,box-shadow .18s;
  }
  .pa-search-inp:focus{border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.1)}
  .pa-search-inp::placeholder{color:rgba(26,20,20,.33)}
  .pa-search-clr{
    position:absolute;right:8px;top:50%;transform:translateY(-50%);
    width:18px;height:18px;border:none;background:none;cursor:pointer;
    color:rgba(26,20,20,.4);padding:0;display:flex;align-items:center;justify-content:center;
  }
  .pa-search-clr i{width:12px;height:12px}
  .pa-search-clr:hover{color:#c0654a}
  .pa-pills-wrap{display:flex;align-items:center;gap:4px;flex-wrap:wrap;flex:1}
  .pa-pill-group{display:flex;gap:3px}
  .pa-pill-sep{width:1px;height:22px;background:rgba(44,106,84,.15);margin:0 4px;flex-shrink:0;align-self:center}
  .pa-pill{
    padding:3px 10px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
    letter-spacing:.5px;text-transform:uppercase;
    color:rgba(26,20,20,.55);background:transparent;
    border:1px solid rgba(44,106,84,.16);border-radius:999px;
    cursor:pointer;transition:all .15s;white-space:nowrap;
  }
  .pa-pill:hover{background:rgba(44,106,84,.06);border-color:rgba(44,106,84,.3);color:#2c6a54}
  .pa-pill.pa-pill-act{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
  .pa-pill.pa-pill-sort.pa-pill-act{background:#c0654a;color:#FAF9F5;border-color:#c0654a}
  .pa-sort-wrap{position:relative;display:inline-flex;align-items:center}
  .pa-sort-wrap > i{
    position:absolute;left:9px;width:12px;height:12px;color:#2c6a54;pointer-events:none;
  }
  .pa-sort-sel{
    padding:5px 8px 5px 27px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:700;
    color:#2c6a54;background:#FAF9F5;
    border:1px solid rgba(44,106,84,.25);border-radius:6px;cursor:pointer;outline:none;
    transition:border-color .18s,box-shadow .18s;max-width:210px;
  }
  .pa-sort-sel:focus{border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.1)}
  .pa-result-lbl{
    margin-left:auto;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
    letter-spacing:.6px;text-transform:uppercase;color:rgba(26,20,20,.42);white-space:nowrap;
  }
  .pa-table-outer{max-height:560px;overflow-y:auto;overflow-x:auto}
  .pa-table{width:100%;border-collapse:collapse;font-family:'Inter',sans-serif}
  .pa-table thead th{
    padding:6px 8px;
    position:sticky;top:0;z-index:3;
    background:linear-gradient(180deg,#2c6a54,#235640) !important;
    border-bottom:2px solid #c0654a;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;
    letter-spacing:.8px;text-transform:uppercase;color:#FAF9F5 !important;
    white-space:nowrap;text-align:left;
  }
  .pa-th-c{text-align:center}
  .pa-th-r{text-align:right}
  .pa-th-num{width:30px}
  .pa-row{
    border-bottom:1px solid rgba(26,20,20,.06);
    border-left:3px solid transparent;
    background:#fff;
    transition:background .15s,border-left-color .15s;
    animation:paRowIn .4s cubic-bezier(.4,0,.2,1) both;
  }
  .pa-row:nth-child(even){background:rgba(250,249,245,.6)}
  .pa-row:hover{background:rgba(192,101,74,.04);border-left-color:#c0654a}
  .pa-row:last-child{border-bottom:0}
  @keyframes paRowIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
  .pa-winner{
    border-left:3px solid #d97706 !important;
    background:linear-gradient(90deg,rgba(251,191,36,.1),rgba(251,191,36,.04) 55%,#fff) !important;
  }
  .pa-winner:nth-child(even){background:linear-gradient(90deg,rgba(251,191,36,.13),rgba(251,191,36,.05) 55%,rgba(250,249,245,.4)) !important}
  .pa-winner:hover{background:linear-gradient(90deg,rgba(251,191,36,.17),rgba(251,191,36,.07) 55%,rgba(192,101,74,.03)) !important}
  .pa-winner .pa-ag-name{color:#d97706 !important}
  .pa-lowest{
    border-left:3px solid #059669 !important;
    background:linear-gradient(90deg,rgba(5,150,105,.06),transparent 55%) !important;
  }
  .pa-td{padding:5px 8px;vertical-align:middle}
  .pa-td-num{text-align:center;width:30px}
  .pa-td-agency{min-width:150px;display:flex;align-items:center;gap:8px}
  .pa-td-creds{min-width:104px}
  .pa-td-score{text-align:center;white-space:nowrap;min-width:60px}
  .pa-td-bid{text-align:right;white-space:nowrap;min-width:92px}
  .pa-td-date{white-space:nowrap;min-width:80px}
  .pa-td-status{text-align:center;min-width:70px}
  .pa-td-action{text-align:center;min-width:40px}
  .pa-seq{
    display:inline-flex;align-items:center;justify-content:center;
    width:20px;height:20px;border-radius:50%;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;
    color:#c0654a;background:rgba(192,101,74,.09);
    border:1.5px solid rgba(192,101,74,.24);
  }
  .pa-row:hover .pa-seq{background:#c0654a;color:#FAF9F5;border-color:#c0654a}
  .pa-trophy{
    display:inline-flex;align-items:center;justify-content:center;
    width:20px;height:20px;border-radius:50%;
    background:linear-gradient(135deg,#fbbf24,#d97706);color:#fff;
    box-shadow:0 2px 8px rgba(217,119,6,.4),inset 0 1px 0 rgba(255,255,255,.28);
    animation:paTrophyGlow 2.2s ease-in-out infinite;
  }
  .pa-trophy svg{width:11px;height:11px}
  @keyframes paTrophyGlow{0%,100%{box-shadow:0 2px 8px rgba(217,119,6,.4)}50%{box-shadow:0 4px 18px rgba(217,119,6,.7)}}
  .pa-logo{width:26px;height:26px;object-fit:cover;border-radius:6px;border:1px solid rgba(44,106,84,.15);flex-shrink:0;background:#fff}
  .pa-logo-init{
    width:26px;height:26px;flex-shrink:0;border-radius:6px;
    background:linear-gradient(135deg,#2c6a54,#1f5742);color:#FFD79E;
    display:flex;align-items:center;justify-content:center;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;
    border:1px solid rgba(44,106,84,.2);
  }
  .pa-ag-info{display:flex;flex-direction:column;gap:1px;min-width:0}
  .pa-ag-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.76rem;font-weight:800;color:#1a1414;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:170px}
  .pa-ag-id{font-family:'Inter',monospace;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.4);letter-spacing:.3px}
  .pa-ag-loc{display:inline-flex;align-items:center;gap:3px;font-family:'Inter',sans-serif;font-size:.68rem;font-weight:500;color:rgba(26,20,20,.52)}
  .pa-ag-loc i{width:10px;height:10px;color:#c0654a;flex-shrink:0}
  .pa-prem{
    display:inline-flex;align-items:center;gap:3px;padding:1px 6px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:900;
    letter-spacing:.4px;text-transform:uppercase;
    background:linear-gradient(135deg,#fbbf24,#d97706);color:#fff;width:fit-content;border-radius:3px;
  }
  .pa-prem i{width:9px;height:9px}
  .pa-ag-meta{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:2px}
  .pa-ag-wins{
    display:inline-flex;align-items:center;gap:3px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;color:#059669;
  }
  .pa-ag-wins i{width:10px;height:10px}
  .pa-ag-exp{font-family:'Inter',sans-serif;font-size:.6rem;font-weight:500;color:rgba(26,20,20,.45)}
  .pa-badges-row{display:flex;flex-wrap:wrap;gap:2px;max-width:120px}
  .pa-badge{
    display:inline-flex;align-items:center;gap:2px;padding:1px 4px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.5rem;font-weight:800;
    letter-spacing:.4px;text-transform:uppercase;border:1px solid currentColor;
    white-space:nowrap;border-radius:3px;
  }
  .pa-badge i{width:8px;height:8px}
  .pa-bdg-psara{color:#2c6a54} .pa-bdg-iso{color:#0d9488}
  .pa-bdg-govt{color:#7c3aed} .pa-bdg-msme{color:#c0654a}
  .pa-bdg-train{color:#0369a1}
  .pa-bdg-pending{color:rgba(26,20,20,.38);border-style:dashed}
  .pa-lic-exp-row{display:block;font-size:.56rem;font-weight:600;margin-top:2px}
  .pa-exp-ok{color:#059669} .pa-exp-warn{color:#d97706} .pa-exp-past{color:#dc2626}
  .pa-sc-num{display:block;text-align:center;font-family:'Plus Jakarta Sans',sans-serif;font-size:.85rem;font-weight:900;letter-spacing:-.3px;line-height:1}
  .pa-sc-num em{font-style:normal;font-size:.52rem;font-weight:700;color:rgba(26,20,20,.38);margin-left:1px}
  .pa-sc-stars{display:block;text-align:center;font-size:.62rem;color:#d97706;letter-spacing:.5px;margin:1px 0}
  .pa-sc-new{
    display:inline-block;padding:2px 10px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
    letter-spacing:.5px;text-transform:uppercase;color:rgba(26,20,20,.45);
    background:rgba(26,20,20,.05);border:1px dashed rgba(26,20,20,.2);border-radius:999px;
  }
  .pa-bid-val{display:block;text-align:right;font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:900;color:#1a1414;letter-spacing:-.2px}
  .pa-lowest-tag{
    display:inline-flex;align-items:center;gap:3px;padding:1px 6px;margin-top:2px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.5rem;font-weight:900;
    letter-spacing:.5px;text-transform:uppercase;color:#FAF9F5;background:#059669;
    float:right;clear:right;border-radius:3px;
  }
  .pa-lowest-tag i{width:9px;height:9px}
  .pa-winner-tag{
    display:inline-flex;align-items:center;gap:3px;padding:1px 6px;margin-top:2px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.5rem;font-weight:900;
    letter-spacing:.5px;text-transform:uppercase;color:#fff;
    background:linear-gradient(135deg,#d97706,#fbbf24);
    float:right;clear:right;border-radius:3px;
  }
  .pa-winner-tag i{width:9px;height:9px}
  .pa-date-d{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:700;color:#1a1414}
  .pa-date-t{display:block;font-family:'Inter',sans-serif;font-size:.6rem;font-weight:500;color:rgba(26,20,20,.48)}
  .pa-st-badge{
    display:inline-flex;align-items:center;gap:4px;padding:2px 7px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:800;
    letter-spacing:.5px;text-transform:uppercase;border:1px solid currentColor;white-space:nowrap;border-radius:4px;
  }
  .pa-st-badge::before{content:'';width:4px;height:4px;background:currentColor;border-radius:50%;flex-shrink:0}
  .pa-profile-btn{
    display:inline-flex;align-items:center;justify-content:center;
    width:26px;height:26px;
    color:#2c6a54;background:rgba(44,106,84,.07);
    border:1px solid rgba(44,106,84,.22);text-decoration:none;border-radius:6px;
    transition:all .18s;white-space:nowrap;
  }
  .pa-profile-btn i{width:12px;height:12px}
  .pa-profile-btn:hover{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
  .pa-no-link{color:rgba(26,20,20,.3);font-size:.78rem}
  .pa-pager{
    display:flex;align-items:center;justify-content:center;gap:4px;
    padding:10px 18px;border-top:1px solid rgba(44,106,84,.1);background:#FAF9F5;flex-wrap:wrap;
  }
  .pa-pg-btn{
    min-width:30px;height:30px;padding:0 8px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;
    border:1px solid rgba(44,106,84,.18);background:#fff;color:rgba(26,20,20,.6);
    border-radius:6px;cursor:pointer;transition:all .15s;
  }
  .pa-pg-btn:hover:not(:disabled){background:rgba(44,106,84,.07);border-color:#2c6a54;color:#2c6a54}
  .pa-pg-btn.pa-pg-act{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
  .pa-pg-btn:disabled{opacity:.35;cursor:default}
  .pa-pg-ellipsis{font-family:'Inter',sans-serif;font-size:.8rem;color:rgba(26,20,20,.4);padding:0 4px;align-self:flex-end;line-height:30px}
  .pa-no-results{
    display:flex;flex-direction:column;align-items:center;gap:8px;
    padding:30px 24px;text-align:center;
    background:rgba(192,101,74,.025);
    border-top:1px solid rgba(192,101,74,.12);
  }
  .pa-no-results i{width:30px;height:30px;color:rgba(192,101,74,.4)}
  .pa-no-results strong{font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:800;color:#1a1414}
  .pa-no-results span{font-family:'Inter',sans-serif;font-size:.8rem;color:rgba(26,20,20,.52)}
  .pa-empty-state{
    display:flex;flex-direction:row;align-items:center;gap:14px;
    padding:13px 18px;text-align:left;
    background:linear-gradient(90deg,rgba(44,106,84,.03),#fff);
  }
  .pa-empty-ico{flex-shrink:0;display:flex}
  .pa-empty-ico svg{width:34px;height:34px}
  .pa-empty-tx{display:flex;flex-direction:column;gap:1px;flex:1;min-width:0}
  .pa-empty-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414;letter-spacing:-.1px}
  .pa-empty-sub{font-family:'Inter',sans-serif;font-size:.74rem;color:rgba(26,20,20,.54);line-height:1.4}
  .pa-empty-hint{
    display:inline-flex;align-items:center;gap:5px;flex-shrink:0;
    padding:4px 11px;border-radius:999px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;
    letter-spacing:.7px;text-transform:uppercase;color:#c0654a;
    background:rgba(192,101,74,.08);border:1px dashed rgba(192,101,74,.35);
  }
  .pa-empty-hint i{width:11px;height:11px;color:#c0654a}
  @media(max-width:560px){
    .pa-empty-state{flex-wrap:wrap}
    .pa-empty-hint{margin-left:48px}
  }
  .pa-locked{
    display:flex;flex-direction:row;align-items:center;gap:14px;
    padding:13px 18px;text-align:left;
  }
  .pa-locked i{width:26px;height:26px;color:rgba(44,106,84,.35);flex-shrink:0}
  .pa-locked-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414}
  .pa-locked-sub{font-family:'Inter',sans-serif;font-size:.74rem;color:rgba(26,20,20,.5);line-height:1.4;margin:0}
  @media(max-width:768px){
    .pa-stats-strip{grid-template-columns:repeat(3,1fr)}
    .pa-stat-tile:nth-child(4),.pa-stat-tile:nth-child(5){display:none}
    .pa-ctrl{padding:10px 13px;gap:6px}
    .pa-search-wrap{flex:1 1 100%}
    .pa-pills-wrap{gap:3px}
    .pa-table-outer{max-height:none}
    .pa-table thead{display:none}
    .pa-table,.pa-table tbody,.pa-table tr,.pa-table td{display:block;width:100%}
    .pa-row{
      padding:12px 14px;border-left:3px solid #2c6a54;
      display:grid;
      grid-template-columns:44px 1fr;
      grid-template-areas:
        "num   agency"
        ".     creds"
        ".     score"
        ".     bid"
        ".     date"
        ".     status"
        ".     action";
      gap:6px 10px;border-bottom:1px solid rgba(26,20,20,.1);
    }
    .pa-td{padding:0}
    .pa-td-num    {grid-area:num;   align-self:center}
    .pa-td-agency {grid-area:agency;display:flex;flex-direction:row;align-items:center;gap:8px}
    .pa-td-creds  {grid-area:creds}
    .pa-td-score  {grid-area:score; display:flex;align-items:center;gap:6px;text-align:left}
    .pa-sc-num    {font-size:.88rem}
    .pa-sc-stars  {display:none}
    .pa-td-bid    {grid-area:bid;   text-align:left}
    .pa-bid-val   {text-align:left}
    .pa-lowest-tag,.pa-winner-tag{float:none;display:inline-flex;margin-left:6px}
    .pa-td-date   {grid-area:date;  display:flex;align-items:center;gap:5px}
    .pa-date-d,.pa-date-t{display:inline;font-size:.72rem}
    .pa-td-status {grid-area:status;text-align:left}
    .pa-td-action {grid-area:action;text-align:left}
    .pa-winner{border-left-color:#d97706 !important;background:#fff !important}
    .pa-lowest {border-left-color:#059669 !important;background:#fff !important}
  }
  @media(max-width:480px){
    .pa-stats-strip{grid-template-columns:repeat(2,1fr)}
    .pa-stat-tile:nth-child(3),.pa-stat-tile:nth-child(4),.pa-stat-tile:nth-child(5){display:none}
    .pa-pill-sep{display:none}
    .pa-sort-wrap{width:100%}
    .pa-sort-sel{width:100%;max-width:none}
  }
</style>

<script>
(function(){
  var tbody    = document.getElementById('paTbody');
  var noRes    = document.getElementById('paNoResults');
  var resCnt   = document.getElementById('paResultCount');
  var pager    = document.getElementById('paPager');
  var searchEl = document.getElementById('paSearch');
  var searchClr= document.getElementById('paSearchClr');
  if(!tbody) return;

  var PER_PAGE  = 25;
  var curPage   = 1;
  var activeFilter = 'all';
  var activeSort   = 'bid_asc';

  tbody.querySelectorAll('tr.pa-row').forEach(function(r,i){
    r.style.animationDelay = (i * 40) + 'ms';
  });

  function getFiltered(){
    var q = searchEl ? searchEl.value.toLowerCase() : '';
    var rows = Array.from(tbody.querySelectorAll('tr.pa-row'));
    var vis = rows.filter(function(r){
      var d = r.dataset;
      var matchQ = !q || (d.name||'').indexOf(q)!==-1
                      || (d.id||'').indexOf(q)!==-1
                      || (d.city||'').indexOf(q)!==-1
                      || (d.email||'').indexOf(q)!==-1;
      var matchF = activeFilter === 'all'
                || (activeFilter === 'verified'  && d.verified === '1')
                || (activeFilter === 'premium'   && d.premium  === '1')
                || (activeFilter === 'standard'  && d.premium  !== '1');
      return matchQ && matchF;
    });
    if(activeSort){
      vis.sort(function(a,b){
        var s = activeSort;
        if(s==='bid_asc')   return parseFloat(a.dataset.bid)  - parseFloat(b.dataset.bid);
        if(s==='bid_desc')  return parseFloat(b.dataset.bid)  - parseFloat(a.dataset.bid);
        if(s==='score_desc')return parseInt(b.dataset.score)  - parseInt(a.dataset.score);
        if(s==='date_desc') return (b.dataset.date||'').localeCompare(a.dataset.date||'');
        if(s==='date_asc')  return (a.dataset.date||'').localeCompare(b.dataset.date||'');
        if(s==='exp_desc')  return parseInt(b.dataset.exp||0) - parseInt(a.dataset.exp||0);
        return 0;
      });
    }
    return vis;
  }

  function render(){
    var vis = getFiltered();
    var totalPages = Math.max(1, Math.ceil(vis.length / PER_PAGE));
    if(curPage > totalPages) curPage = totalPages;
    var start = (curPage - 1) * PER_PAGE;
    var pageRows = vis.slice(start, start + PER_PAGE);
    Array.from(tbody.querySelectorAll('tr.pa-row')).forEach(function(r){
      r.style.display = 'none';
    });
    pageRows.forEach(function(r){ r.style.display = ''; tbody.appendChild(r); });
    if(resCnt) resCnt.textContent = vis.length + ' shown';
    if(noRes)  noRes.style.display = vis.length === 0 ? 'flex' : 'none';
    renderPager(vis.length, totalPages);
  }

  function renderPager(total, totalPages){
    if(!pager) return;
    if(totalPages <= 1){ pager.innerHTML = ''; return; }
    var html = '';
    html += '<button class="pa-pg-btn" id="paPrev"' + (curPage===1?' disabled':'') + '>&#8592;</button>';
    var pages = [];
    if(totalPages <= 7){
      for(var i=1;i<=totalPages;i++) pages.push(i);
    } else {
      pages = [1];
      if(curPage > 3) pages.push('…');
      for(var i=Math.max(2,curPage-1);i<=Math.min(totalPages-1,curPage+1);i++) pages.push(i);
      if(curPage < totalPages-2) pages.push('…');
      pages.push(totalPages);
    }
    pages.forEach(function(p){
      if(p==='…'){
        html += '<span class="pa-pg-ellipsis">…</span>';
      } else {
        html += '<button class="pa-pg-btn' + (p===curPage?' pa-pg-act':'') + '" data-pg="'+p+'">'+p+'</button>';
      }
    });
    html += '<button class="pa-pg-btn" id="paNext"' + (curPage===totalPages?' disabled':'') + '>&#8594;</button>';
    pager.innerHTML = html;
    pager.querySelector('#paPrev')?.addEventListener('click', function(){ curPage--; render(); });
    pager.querySelector('#paNext')?.addEventListener('click', function(){ curPage++; render(); });
    pager.querySelectorAll('[data-pg]').forEach(function(btn){
      btn.addEventListener('click', function(){ curPage = parseInt(this.dataset.pg); render(); });
    });
  }

  if(searchEl){
    searchEl.addEventListener('input', function(){
      curPage = 1;
      if(searchClr) searchClr.style.display = this.value ? '' : 'none';
      render();
    });
  }
  if(searchClr){
    searchClr.addEventListener('click', function(){
      searchEl.value = '';
      this.style.display = 'none';
      curPage = 1;
      render();
    });
  }

  document.getElementById('paFilterGroup')?.querySelectorAll('.pa-pill').forEach(function(btn){
    btn.addEventListener('click', function(){
      activeFilter = this.dataset.filter;
      document.querySelectorAll('#paFilterGroup .pa-pill').forEach(function(b){ b.classList.remove('pa-pill-act'); });
      this.classList.add('pa-pill-act');
      curPage = 1;
      render();
    });
  });

  document.getElementById('paSort')?.addEventListener('change', function(){
    activeSort = this.value;
    curPage = 1;
    render();
  });

  render();
})();
</script>

<?php elseif ((int)$tender['bid_count'] > 0): ?>
<section class="tdr-card">
  <div class="tdr-hd"><i data-lucide="users"></i><h2>Participating Agencies</h2></div>
  <div class="pa-locked">
    <i data-lucide="lock"></i>
    <div class="pa-locked-title"><?= (int)$tender['bid_count'] ?> Agenc<?= (int)$tender['bid_count'] === 1 ? 'y has' : 'ies have' ?> Participated</div>
    <p class="pa-locked-sub">Agency details are sealed during the bidding phase. Authorised users can view participant profiles and bid analytics.</p>
  </div>
</section>
<style>
  .pa-locked{display:flex;flex-direction:row;align-items:center;gap:14px;padding:13px 18px;text-align:left}
  .pa-locked i{width:26px;height:26px;color:rgba(44,106,84,.35);flex-shrink:0}
  .pa-locked-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414}
  .pa-locked-sub{font-family:'Inter',sans-serif;font-size:.74rem;color:rgba(26,20,20,.5);line-height:1.4;margin:0}
</style>
<?php endif; ?>

    </div>

    <!-- RIGHT: client contact (staff) + pricing + references -->
    <div class="tdr-col">

      <?php if ($isStaff): ?>
      <section class="tdr-card restricted">
        <div class="tdr-hd"><i data-lucide="lock"></i><h2>Client Contact</h2><span class="restricted-badge"><i data-lucide="shield-alert"></i> Admin / Manager</span></div>
        <div class="tdr-kv">
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Company</span>
            <span class="tdr-kv-v"><?= e($tender['company_name'] ?: '—') ?></span>
          </div>
          <?php if (!empty($tender['client_name'])): ?>
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Contact</span>
            <span class="tdr-kv-v"><?= e($tender['client_name']) ?></span>
          </div>
          <?php endif; ?>
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Email</span>
            <span class="tdr-kv-v"><?php if (!empty($tender['client_email'])): ?><a href="mailto:<?= e($tender['client_email']) ?>"><?= e($tender['client_email']) ?></a><?php else: ?>—<?php endif; ?></span>
          </div>
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Phone</span>
            <span class="tdr-kv-v"><?php if (!empty($tender['client_phone'])): ?><a href="tel:<?= e($tender['client_phone']) ?>"><?= e($tender['client_phone']) ?></a><?php else: ?>—<?php endif; ?></span>
          </div>
        </div>
      </section>
      <?php endif; ?>

      <?php if ($rdMeta && ($showBreakdown || $totalAmt)): ?>
      <section class="tdr-card">
        <div class="tdr-hd"><i data-lucide="indian-rupee"></i><h2>Payment Breakdown</h2></div>
        <?php if ($showBreakdown): ?>
          <div class="sr-pay">
            <div class="sr-pay-row">
              <span class="sr-pay-lbl">Base Amount<small>(GST-exclusive)</small></span>
              <span class="sr-pay-amt">₹<?= number_format($baseNum) ?><?= e($moSuffix) ?></span>
            </div>
            <?php if ($gstIncluded): ?>
            <div class="sr-pay-row">
              <span class="sr-pay-lbl">GST <small>@ 18%</small></span>
              <span class="sr-pay-amt">+ ₹<?= number_format($gstNum) ?><?= e($moSuffix) ?></span>
            </div>
            <?php else: ?>
            <div class="sr-pay-row sr-pay-note">
              <span class="sr-pay-lbl">GST</span>
              <span class="sr-pay-amt">Excluded — agencies add 18%</span>
            </div>
            <?php endif; ?>
            <div class="sr-pay-row sr-pay-grand">
              <span class="sr-pay-lbl"><i data-lucide="indian-rupee"></i> Grand Total<?= $gstIncluded ? ' (incl. GST)' : '' ?></span>
              <span class="sr-pay-amt">₹<?= number_format($grandNum) ?><?= e($moSuffix) ?></span>
            </div>
          </div>
        <?php elseif ($totalAmt): ?>
          <div class="sr-total"><i data-lucide="indian-rupee"></i> Grand <?= e($totalAmt) ?></div>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <section class="tdr-card">
        <div class="tdr-hd"><i data-lucide="hash"></i><h2>References</h2></div>
        <div class="tdr-kv">
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Tender ID</span>
            <span class="tdr-kv-v mono"><?= e(strtoupper(formatPublicId($tender['public_id']))) ?></span>
          </div>
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Status</span>
            <span class="tdr-kv-v"><span class="tdr-status <?= $statusClass ?>"><span class="dot"></span><?= e($statusLabel) ?></span></span>
          </div>
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Posted</span>
            <span class="tdr-kv-v"><?= date('d M Y', strtotime($tender['created_at'])) ?></span>
          </div>
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Bid Deadline</span>
            <span class="tdr-kv-v" style="color:<?= $dlColor ?>"><?= date('d M Y', strtotime($tender['deadline'])) ?></span>
          </div>
          <div class="tdr-kv-row">
            <span class="tdr-kv-k">Type</span>
            <span class="tdr-kv-v"><?= e($tender['security_type']) ?></span>
          </div>
        </div>
      </section>

    </div>
  </div>

</div>

<?php profileFooter(); ?>
