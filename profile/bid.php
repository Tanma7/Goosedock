<?php
/**
 * Public Bid Reference Page
 * URL: /profile/bid.php?id=<public_id>
 * Visibility: RESTRICTED — only the agency that placed it, the client who received it, or admin.
 */
declare(strict_types=1);
require_once __DIR__ . '/_shared.php';
require_once __DIR__ . '/../config/auth.php';

$pid = trim((string)($_GET['id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9.]{10,25}$/', $pid)) {
    http_response_code(400);
    die('Invalid bid ID.');
}

$db = getDB();
$stmt = $db->prepare(
    "SELECT b.id, b.public_id, b.tender_id, b.agency_id, b.quoted_price, b.gst_inclusive, b.num_guards,
            b.status, b.created_at, b.bid_note,
            t.public_id AS tender_pid, t.title AS tender_title, t.client_id,
            t.security_type, t.description AS tender_desc, t.city AS tender_city, t.state AS tender_state,
            t.pincode AS tender_pincode, t.num_guards AS tender_guards, t.shift_type, t.duty_type,
            t.tender_type, t.value_min, t.value_max, t.start_date, t.duration_months, t.deadline,
            t.payment_terms, t.is_high_ticket, t.status AS tender_status, t.created_at AS tender_created,
            au.public_id AS agency_pid, au.name AS agency_user_name, au.email AS agency_email,
            au.phone AS agency_phone, au.plan_type AS agency_plan, au.verified AS agency_verified,
            au.created_at AS agency_since,
            a.agency_name, a.license_no, a.psara_license_number, a.psara_expiry, a.gst_no,
            a.services_offered, a.city AS agency_city, a.state AS agency_state, a.rating, a.rating_count,
            a.experience_years, a.employee_count, a.website, a.contact_email, a.contact_phone,
            a.bio, a.tagline
     FROM bids b
     JOIN tenders t  ON t.id  = b.tender_id
     JOIN users   au ON au.id = b.agency_id
     LEFT JOIN agencies a ON a.user_id = b.agency_id
     WHERE b.public_id = ?"
);
$stmt->execute([$pid]);
$bid = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$bid) {
    http_response_code(404);
    die('Bid not found.');
}

$viewerUid  = currentUserId();
$viewerRole = $_SESSION['user']['role'] ?? '';
$canSee = $viewerRole === 'admin'
       || $viewerUid === (int)$bid['agency_id']
       || $viewerUid === (int)$bid['client_id'];

/* ── Small helpers (display only) ───────────────────────────── */
$dash = fn($v) => ($v === null || $v === '') ? '—' : $v;
$statusColors = [
    'submitted'   => ['#c0654a', 'rgba(192,101,74,.12)', 'rgba(192,101,74,.35)'],
    'shortlisted' => ['#c0654a', 'rgba(192,101,74,.2)',  'rgba(192,101,74,.4)'],
    'accepted'    => ['#2c6a54', 'rgba(44,106,84,.1)',   'rgba(44,106,84,.3)'],
    'rejected'    => ['#dc2626', 'rgba(220,38,38,.1)',   'rgba(220,38,38,.3)'],
    'withdrawn'   => ['#6b6b6b', 'rgba(107,107,107,.12)','rgba(107,107,107,.3)'],
];
$statusBadge = function (string $s) use ($statusColors): string {
    $c = $statusColors[strtolower($s)] ?? ['#6b6b6b', 'rgba(107,107,107,.12)', 'rgba(107,107,107,.3)'];
    return '<span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:4px;'
        . 'font-family:\'Plus Jakarta Sans\',sans-serif;font-size:.66rem;font-weight:900;letter-spacing:.6px;'
        . 'text-transform:uppercase;color:' . $c[0] . ';background:' . $c[1] . ';border:1px solid ' . $c[2] . '">'
        . e(ucfirst($s)) . '</span>';
};

$effTotal   = calculateEffectiveBidTotal($bid['quoted_price'], $bid['gst_inclusive'] ?? 0);
$agencyName = $bid['agency_name'] ?: $bid['agency_user_name'];
$tenderUrl  = profileUrl('tender', $bid['tender_pid']);
$agencyUrl  = $bid['agency_pid'] ? profileUrl('agency', $bid['agency_pid']) : '';

/* Client viewer: agency identity stays hidden — show only the GooseDock score.
   (Admin and the bidding agency itself still see full details.) */
$isClientViewer = $viewerRole !== 'admin'
              && $viewerUid !== (int)$bid['agency_id']
              && $viewerUid === (int)$bid['client_id'];
$agScore = null;
if ($isClientViewer) {
    require_once __DIR__ . '/../config/agency_scorecard.php';
    $agRow = $db->prepare("SELECT * FROM agencies WHERE user_id = ?");
    $agRow->execute([(int)$bid['agency_id']]);
    $agScore = agencyScorecard($agRow->fetch(PDO::FETCH_ASSOC) ?: []);
}

profileHeader('Bid Reference');
?>
<style>
  /* Page-scoped niceties — reuse the shared gp- design language */
  .gp-panel + .gp-panel { margin-top: 20px; }
  .gp-panel-head { justify-content: space-between; }
  .gp-head-open {
    margin-left: auto; display: inline-flex; align-items: center; gap: 5px;
    color: #FAF9F5; opacity: .82; text-decoration: none;
    font-size: .62rem; font-weight: 800; letter-spacing: 1px; text-transform: uppercase;
  }
  .gp-head-open:hover { opacity: 1; color: #FFD79E; }
  .gp-body { padding: 18px 22px; }
  .gp-note {
    margin-top: 14px; padding: 12px 14px; background: rgba(44,106,84,.04);
    border-left: 3px solid #2c6a54; font-size: .86rem; color: #1a1414; line-height: 1.6;
  }
  .gp-note-label {
    display: block; font-family: 'Plus Jakarta Sans', sans-serif; font-size: .62rem; font-weight: 800;
    letter-spacing: 1.1px; text-transform: uppercase; color: #2c6a54; margin-bottom: 5px;
  }
  .gp-kv dd .gp-sub { display: block; font-weight: 500; font-size: .76rem; color: rgba(26,20,20,.5); margin-top: 1px; }
</style>

<div class="gp-hero">
  <?= renderPidBadge($bid['public_id']) ?>
  <div class="gp-eyebrow">Bid · <?= e(ucfirst($bid['status'])) ?></div>
  <h1 class="gp-name">Bid Reference</h1>
  <div class="gp-meta">
    <span><i data-lucide="calendar"></i> Submitted <?= date('d M Y', strtotime($bid['created_at'])) ?></span>
    <span><i data-lucide="file-text"></i> <?= e($bid['tender_title']) ?></span>
    <?php if (!$isClientViewer): ?><span><i data-lucide="shield"></i> <?= e($agencyName) ?></span><?php endif; ?>
  </div>
</div>

<?php if (!$canSee): ?>
<div class="gp-panel">
  <div class="gp-locked">
    <i data-lucide="lock"></i>
    <div class="gp-locked-title">Bid details are private</div>
    <p class="gp-locked-sub">Only the bidding agency, the tender's client, and platform admins can view the full bid details. The bid ID itself is a valid public reference.</p>
  </div>
</div>
<?php else: ?>

<!-- ── BID SUMMARY ─────────────────────────────────────────── -->
<div class="gp-panel">
  <div class="gp-panel-head"><span style="display:inline-flex;align-items:center;gap:8px"><i data-lucide="receipt"></i> Bid Summary</span></div>
  <div class="gp-body" style="padding-bottom:6px">
    <div class="gp-stats" style="margin-top:0">
      <div class="gp-stat"><strong>₹<?= number_format($effTotal) ?></strong><span>Effective Total</span></div>
      <div class="gp-stat"><strong>₹<?= number_format((float)$bid['quoted_price']) ?></strong><span>Quoted (Base)</span></div>
      <div class="gp-stat"><strong><?= (int)$bid['num_guards'] ?></strong><span>Guards Offered</span></div>
      <div class="gp-stat"><strong style="font-size:1rem;padding-top:6px;display:inline-block"><?= $statusBadge($bid['status']) ?></strong><span>Status</span></div>
    </div>
  </div>
  <dl class="gp-kv" style="border-top:1px solid rgba(26,20,20,.06)">
    <dt>Bid ID</dt><dd style="font-family:'Inter',monospace;letter-spacing:.5px"><?= e(formatPublicId($bid['public_id'])) ?></dd>
    <dt>GST Treatment</dt><dd><?= ($bid['gst_inclusive'] ?? 0) ? 'Inclusive of GST' : 'Exclusive of GST' ?></dd>
    <dt>Submitted</dt><dd><?= date('d M Y · h:i A', strtotime($bid['created_at'])) ?></dd>
  </dl>
  <?php if (!empty($bid['bid_note'])): ?>
  <div class="gp-body" style="padding-top:0">
    <div class="gp-note"><span class="gp-note-label">Bid Note</span><?= nl2br(e($bid['bid_note'])) ?></div>
  </div>
  <?php endif; ?>
</div>

<!-- ── TENDER DETAILS ──────────────────────────────────────── -->
<div class="gp-panel">
  <div class="gp-panel-head">
    <span style="display:inline-flex;align-items:center;gap:8px"><i data-lucide="clipboard-list"></i> Tender Details</span>
    <a class="gp-head-open" href="<?= e($tenderUrl) ?>"><i data-lucide="external-link"></i> Open full tender</a>
  </div>
  <dl class="gp-kv">
    <dt>Title</dt><dd><?= e($bid['tender_title']) ?></dd>
    <dt>Tender ID</dt><dd style="font-family:'Inter',monospace;letter-spacing:.5px"><?= e(formatPublicId($bid['tender_pid'])) ?></dd>
    <dt>Status</dt><dd><?= $statusBadge($bid['tender_status']) ?><?= ((int)($bid['is_high_ticket'] ?? 0)) ? ' &nbsp;<span class="gp-chip">High-Ticket</span>' : '' ?></dd>
    <dt>Type</dt><dd><?= e(ucfirst($dash($bid['tender_type']))) ?></dd>
    <dt>Security Type</dt><dd><?= e($dash($bid['security_type'])) ?></dd>
    <dt>Location</dt><dd><?= e($dash(trim(($bid['tender_city'] ?? '') . ($bid['tender_state'] ? ', ' . $bid['tender_state'] : ''), ', '))) ?><?= $bid['tender_pincode'] ? '<span class="gp-sub">PIN ' . e($bid['tender_pincode']) . '</span>' : '' ?></dd>
    <dt>Guards Required</dt><dd><?= $bid['tender_guards'] ? (int)$bid['tender_guards'] : '—' ?></dd>
    <dt>Shift</dt><dd><?= e(ucfirst($dash($bid['shift_type']))) ?><?= $bid['duty_type'] ? '<span class="gp-sub">' . e(ucfirst($bid['duty_type'])) . '</span>' : '' ?></dd>
    <dt>Contract Value</dt><dd><?php
        if ($bid['value_min'] || $bid['value_max']) {
            echo '₹' . number_format((float)$bid['value_min']);
            if ((float)$bid['value_max'] > (float)$bid['value_min']) echo ' – ₹' . number_format((float)$bid['value_max']);
        } else { echo '—'; }
    ?></dd>
    <dt>Duration</dt><dd><?= $bid['duration_months'] ? (int)$bid['duration_months'] . ' months' : '—' ?></dd>
    <dt>Start Date</dt><dd><?= $bid['start_date'] ? date('d M Y', strtotime($bid['start_date'])) : '—' ?></dd>
    <dt>Deadline</dt><dd><?= $bid['deadline'] ? date('d M Y', strtotime($bid['deadline'])) : '—' ?></dd>
    <?php if (!empty($bid['payment_terms'])): ?><dt>Payment Terms</dt><dd><?= e($bid['payment_terms']) ?></dd><?php endif; ?>
  </dl>
  <?php if (!empty($bid['tender_desc'])): ?>
  <div class="gp-body" style="padding-top:0">
    <div class="gp-note"><span class="gp-note-label">Scope / Description</span><?= nl2br(e($bid['tender_desc'])) ?></div>
  </div>
  <?php endif; ?>
</div>

<!-- ── AGENCY DETAILS ──────────────────────────────────────── -->
<div class="gp-panel">
  <div class="gp-panel-head">
    <span style="display:inline-flex;align-items:center;gap:8px"><i data-lucide="building-2"></i> Agency Details</span>
    <?php if ($agencyUrl && !$isClientViewer): ?><a class="gp-head-open" href="<?= e($agencyUrl) ?>"><i data-lucide="external-link"></i> View agency profile</a><?php endif; ?>
  </div>
  <?php if ($isClientViewer): ?>
    <!-- Client view: agency identity hidden until deal closes — score only -->
    <div class="gp-body">
      <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
        <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;width:86px;height:86px;border:2px solid <?= e($agScore['tier']['color']) ?>;border-radius:50%;flex-shrink:0;line-height:1">
          <strong style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.6rem;font-weight:900;color:<?= e($agScore['tier']['color']) ?>"><?= (int)$agScore['total'] ?></strong>
          <span style="font-size:.62rem;font-weight:700;color:rgba(26,20,20,.45);margin-top:2px">/ <?= (int)$agScore['max'] ?></span>
        </div>
        <div style="min-width:0">
          <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#c0654a;margin-bottom:4px">GooseDock Score</div>
          <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;color:<?= e($agScore['tier']['color']) ?>"><?= e($agScore['tier']['icon']) ?> <?= e($agScore['tier']['label']) ?></div>
          <div style="font-size:.82rem;color:rgba(26,20,20,.6);margin-top:3px"><?= e($agScore['tier']['blurb']) ?></div>
        </div>
      </div>
      <div class="gp-note" style="margin-top:14px"><span class="gp-note-label">Identity Protected</span>The agency's name and contact details stay hidden until the deal is closed — you're evaluating bids on quote and verified credentials.</div>
    </div>
  <?php else: ?>
  <dl class="gp-kv">
    <dt>Agency</dt><dd><?= e($agencyName) ?>
      <?= ((int)($bid['agency_verified'] ?? 0)) ? ' &nbsp;<span class="gp-chip" style="background:rgba(44,106,84,.1);border-color:rgba(44,106,84,.3);color:#2c6a54">✓ Verified</span>' : '' ?>
      <?= ($bid['agency_plan'] ?? '') === 'premium' ? ' &nbsp;<span class="gp-chip">Premium</span>' : '' ?>
      <?php if (!empty($bid['tagline'])): ?><span class="gp-sub"><?= e($bid['tagline']) ?></span><?php endif; ?>
    </dd>
    <dt>Location</dt><dd><?= e($dash(trim(($bid['agency_city'] ?? '') . ($bid['agency_state'] ? ', ' . $bid['agency_state'] : ''), ', '))) ?></dd>
    <dt>Experience</dt><dd><?= $bid['experience_years'] !== null && $bid['experience_years'] !== '' ? (int)$bid['experience_years'] . ' yrs' : '—' ?><?= $bid['employee_count'] ? '<span class="gp-sub">' . (int)$bid['employee_count'] . ' staff</span>' : '' ?></dd>
    <dt>Rating</dt><dd><?= $bid['rating_count'] ? '★ ' . number_format((float)$bid['rating'], 1) . ' <span class="gp-sub">' . (int)$bid['rating_count'] . ' review' . ((int)$bid['rating_count'] === 1 ? '' : 's') . '</span>' : 'Not rated yet' ?></dd>
    <dt>License No.</dt><dd><?= e($dash($bid['license_no'])) ?></dd>
    <dt>PSARA</dt><dd><?= e($dash($bid['psara_license_number'])) ?><?= $bid['psara_expiry'] ? '<span class="gp-sub">expires ' . date('d M Y', strtotime($bid['psara_expiry'])) . '</span>' : '' ?></dd>
    <dt>GST No.</dt><dd style="font-family:'Inter',monospace;letter-spacing:.3px"><?= e($dash($bid['gst_no'])) ?></dd>
    <dt>Contact</dt><dd><?= e($dash($bid['contact_email'] ?: $bid['agency_email'])) ?><?php
        $ph = $bid['contact_phone'] ?: $bid['agency_phone'];
        echo $ph ? '<span class="gp-sub">' . e($ph) . '</span>' : '';
    ?></dd>
    <?php if (!empty($bid['website'])): ?><dt>Website</dt><dd><a href="<?= e($bid['website']) ?>" target="_blank" rel="noopener" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($bid['website']) ?> ↗</a></dd><?php endif; ?>
    <?php if (!empty($bid['services_offered'])): ?><dt>Services</dt><dd style="font-weight:500"><?= e($bid['services_offered']) ?></dd><?php endif; ?>
  </dl>
  <?php if (!empty($bid['bio'])): ?>
  <div class="gp-body" style="padding-top:0">
    <div class="gp-note"><span class="gp-note-label">About the Agency</span><?= nl2br(e($bid['bio'])) ?></div>
  </div>
  <?php endif; ?>
  <?php endif; /* isClientViewer */ ?>
</div>

<?php endif; ?>

<?php profileFooter(); ?>
