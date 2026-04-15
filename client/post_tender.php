<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

// Check monthly limit
if (!checkTenderLimit($uid)) {
    setFlash('danger', 'You have reached your monthly tender limit (' . NORMAL_TENDER_LIMIT . '). Upgrade to Premium for unlimited posting.');
    redirect('client/dashboard.php');
}

// Active step
$step = max(1, min(3, (int)($_GET['step'] ?? 1)));

// Load saved draft
$draft = $_SESSION['tender_draft'] ?? [];

// Save step data to session on POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $postStep = (int)($_POST['step'] ?? 1);

    if ($postStep === 1) {
        $_SESSION['tender_draft']['step1'] = [
            'title'           => trim($_POST['title']           ?? ''),
            'security_type'   => trim($_POST['security_type']   ?? ''),
            'location'        => trim($_POST['location']        ?? ''),
            'city'            => trim($_POST['city']            ?? ''),
            'state'           => trim($_POST['state']           ?? ''),
            'site_address'    => trim($_POST['site_address']    ?? ''),
            'start_date'      => trim($_POST['start_date']      ?? ''),
            'duration_months' => (int)($_POST['duration_months'] ?? 0),
        ];
        redirect('client/post_tender.php?step=2');
    }

    if ($postStep === 2) {
        $_SESSION['tender_draft']['step2'] = [
            'num_guards'  => (int)($_POST['num_guards']  ?? 1),
            'shift_type'  => trim($_POST['shift_type']  ?? 'day'),
            'compliance'  => trim($_POST['compliance']  ?? 'yes'),
            'special_req' => trim($_POST['special_req'] ?? ''),
            'value_min'   => (float)($_POST['value_min'] ?? 0),
            'value_max'   => (float)($_POST['value_max'] ?? 0),
            'deadline'    => trim($_POST['deadline']    ?? ''),
        ];
        redirect('client/post_tender.php?step=3');
    }
}

$s1 = $draft['step1'] ?? [];
$s2 = $draft['step2'] ?? [];

$securityTypes = [
    'Unarmed Guard', 'Armed Guard', 'CCTV Monitoring', 'Event Security',
    'Corporate Security', 'Retail Security', 'Bank Security', 'Industrial Security', 'VIP Protection',
];
$shifts = [
    'day'    => ['icon' => 'sun',         'label' => 'Day Shift',   'sub' => '6AM – 6PM'],
    'night'  => ['icon' => 'moon',        'label' => 'Night Shift', 'sub' => '6PM – 6AM'],
    '24x7'   => ['icon' => 'clock',       'label' => '24×7',        'sub' => 'Round the clock'],
    'custom' => ['icon' => 'sliders',     'label' => 'Custom',      'sub' => 'Define your own'],
];

$flash     = getFlash();
$activeNav = 'post_tender';

// Step labels
$stepMeta = [
    1 => ['label' => 'Tender Info',          'icon' => 'file-text'],
    2 => ['label' => 'Requirements',         'icon' => 'shield'],
    3 => ['label' => 'Review & Submit',      'icon' => 'eye'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Post a Tender — SecureBid</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>

<div class="app-shell">

  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <!-- Topbar -->
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <div>
          <div class="topbar-title">Post a Tender</div>
          <div class="topbar-sub">Step <?= $step ?> of 3 — <?= $stepMeta[$step]['label'] ?></div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="6000" style="margin-bottom:var(--space-6);max-width:760px;">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Step progress indicator -->
      <div style="display:flex;align-items:center;max-width:560px;margin-bottom:var(--space-8);">
        <?php foreach ($stepMeta as $n => $sm): ?>
          <?php
            $isDone   = $n < $step;
            $isActive = $n === $step;
          ?>
          <?php if ($n > 1): ?>
          <div style="flex:1;height:2px;background:<?= $isDone ? 'var(--secondary)' : 'var(--gray-200)' ?>;margin:0 var(--space-3);transition:background .3s;"></div>
          <?php endif; ?>
          <div style="display:flex;align-items:center;gap:var(--space-2);flex-shrink:0;">
            <div style="width:36px;height:36px;border-radius:50%;border:2px solid <?= $isDone ? 'var(--secondary)' : ($isActive ? 'var(--primary)' : 'var(--gray-200)') ?>;background:<?= $isDone ? 'var(--secondary)' : ($isActive ? 'var(--primary)' : 'white') ?>;display:flex;align-items:center;justify-content:center;transition:all .3s;flex-shrink:0;">
              <?php if ($isDone): ?>
              <i data-lucide="check" style="width:16px;height:16px;color:white;"></i>
              <?php else: ?>
              <span style="font-size:var(--text-sm);font-weight:700;color:<?= $isActive ? 'white' : 'var(--gray-400)' ?>;"><?= $n ?></span>
              <?php endif; ?>
            </div>
            <span style="font-size:var(--text-sm);font-weight:<?= $isActive ? '700' : '500' ?>;color:<?= $isDone ? 'var(--secondary)' : ($isActive ? 'var(--gray-900)' : 'var(--gray-400)') ?>;white-space:nowrap;"><?= $sm['label'] ?></span>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($step === 1): ?>
      <!-- ══════════════════════════════════════════
           STEP 1 — Tender Info
      ══════════════════════════════════════════ -->
      <div style="background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);padding:var(--space-8);max-width:760px;">

        <div style="padding-bottom:var(--space-5);border-bottom:1px solid var(--gray-100);margin-bottom:var(--space-6);">
          <div style="display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-1);">
            <div style="width:36px;height:36px;background:var(--primary-lighter);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
              <i data-lucide="file-text" style="width:18px;height:18px;color:var(--primary);"></i>
            </div>
            <h2 style="font-family:var(--font-display);font-size:var(--text-xl);font-weight:800;color:var(--gray-900);margin:0;">Tender Information</h2>
          </div>
          <p style="font-size:var(--text-sm);color:var(--gray-400);margin:0 0 0 calc(36px + var(--space-3));">Describe your security requirement. Your company identity stays hidden from agencies.</p>
        </div>

        <form method="POST" action="post_tender.php" novalidate id="step1Form">
          <?= csrfField() ?>
          <input type="hidden" name="step" value="1">

          <div class="form-group">
            <label class="form-label" for="title">Tender Title <span class="req">*</span></label>
            <input type="text" id="title" name="title" class="form-control" required maxlength="300"
                   placeholder="e.g. Security Guards for Corporate Office — Mumbai"
                   value="<?= e($s1['title'] ?? '') ?>">
            <div class="form-hint">
              <i data-lucide="info" style="width:12px;height:12px;"></i>
              Be descriptive — agencies use this to decide whether to bid.
            </div>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-5);">
            <div class="form-group">
              <label class="form-label" for="security_type">Security Type <span class="req">*</span></label>
              <select id="security_type" name="security_type" class="form-control" required>
                <option value="">— Select type —</option>
                <?php foreach ($securityTypes as $st): ?>
                <option value="<?= e($st) ?>" <?= ($s1['security_type'] ?? '') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="duration_months">Contract Duration <span class="req">*</span></label>
              <input type="number" id="duration_months" name="duration_months" class="form-control" required min="1" max="60"
                     placeholder="e.g. 12" value="<?= e((string)($s1['duration_months'] ?? '')) ?>">
              <div class="form-hint">
                <i data-lucide="calendar" style="width:12px;height:12px;"></i> In months (1–60)
              </div>
            </div>
          </div>

          <!-- Location section -->
          <div style="display:flex;align-items:center;gap:var(--space-3);margin:var(--space-6) 0 var(--space-5);font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray-400);">
            <i data-lucide="map-pin" style="width:13px;height:13px;"></i>
            Location
            <div style="flex:1;height:1px;background:var(--gray-100);"></div>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:var(--space-5);">
            <div class="form-group">
              <label class="form-label" for="city">City <span class="req">*</span></label>
              <input type="text" id="city" name="city" class="form-control" required maxlength="100"
                     placeholder="e.g. Mumbai" value="<?= e($s1['city'] ?? '') ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="state">State <span class="req">*</span></label>
              <input type="text" id="state" name="state" class="form-control" required maxlength="100"
                     placeholder="e.g. Maharashtra" value="<?= e($s1['state'] ?? '') ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="location">Area / Locality <span class="req">*</span></label>
              <input type="text" id="location" name="location" class="form-control" required maxlength="200"
                     placeholder="e.g. Andheri West" value="<?= e($s1['location'] ?? '') ?>">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="site_address">
              Site Address
              <span style="font-weight:400;color:var(--gray-400);font-size:var(--text-xs);"> — kept private until deal is finalized</span>
            </label>
            <textarea id="site_address" name="site_address" class="form-control" rows="2" maxlength="500"
                      placeholder="Full address — only revealed after commission is paid"><?= e($s1['site_address'] ?? '') ?></textarea>
            <div class="form-hint">
              <i data-lucide="lock" style="width:12px;height:12px;"></i>
              Never shown to agencies until identity is revealed.
            </div>
          </div>

          <div class="form-group" style="max-width:280px;">
            <label class="form-label" for="start_date">Service Start Date <span class="req">*</span></label>
            <input type="date" id="start_date" name="start_date" class="form-control" required
                   min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                   value="<?= e($s1['start_date'] ?? '') ?>">
          </div>

          <div style="display:flex;gap:var(--space-3);align-items:center;margin-top:var(--space-6);">
            <a href="dashboard.php" class="btn btn-outline">
              <i data-lucide="x" style="width:15px;height:15px;"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary" id="s1btn">
              Next: Requirements &amp; Budget
              <i data-lucide="arrow-right" style="width:15px;height:15px;"></i>
            </button>
          </div>
        </form>
      </div>

      <?php elseif ($step === 2): ?>
      <!-- ══════════════════════════════════════════
           STEP 2 — Requirements & Budget
      ══════════════════════════════════════════ -->
      <div style="background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);padding:var(--space-8);max-width:760px;">

        <div style="padding-bottom:var(--space-5);border-bottom:1px solid var(--gray-100);margin-bottom:var(--space-6);">
          <div style="display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-1);">
            <div style="width:36px;height:36px;background:rgba(46,117,182,.1);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
              <i data-lucide="shield" style="width:18px;height:18px;color:var(--secondary);"></i>
            </div>
            <h2 style="font-family:var(--font-display);font-size:var(--text-xl);font-weight:800;color:var(--gray-900);margin:0;">Requirements &amp; Budget</h2>
          </div>
          <p style="font-size:var(--text-sm);color:var(--gray-400);margin:0 0 0 calc(36px + var(--space-3));">Define your staffing needs and the budget range you're working with.</p>
        </div>

        <form method="POST" action="post_tender.php" enctype="multipart/form-data" novalidate id="step2Form">
          <?= csrfField() ?>
          <input type="hidden" name="step" value="2">

          <!-- Staffing section -->
          <div style="display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-5);font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray-400);">
            <i data-lucide="users" style="width:13px;height:13px;"></i>
            Staffing
            <div style="flex:1;height:1px;background:var(--gray-100);"></div>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-5);">
            <div class="form-group">
              <label class="form-label" for="num_guards">Number of Guards Required <span class="req">*</span></label>
              <input type="number" id="num_guards" name="num_guards" class="form-control" required min="1"
                     placeholder="e.g. 5" value="<?= e((string)($s2['num_guards'] ?? '')) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="compliance">ESI / EPF Compliance Required?</label>
              <select id="compliance" name="compliance" class="form-control">
                <option value="yes" <?= ($s2['compliance'] ?? 'yes') === 'yes' ? 'selected' : '' ?>>Yes — statutory compliance required</option>
                <option value="no"  <?= ($s2['compliance'] ?? '') === 'no' ? 'selected' : '' ?>>No — not required</option>
              </select>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Shift Type <span class="req">*</span></label>
            <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:var(--space-3);">
              <?php foreach ($shifts as $val => $sh):
                $checked = ($s2['shift_type'] ?? 'day') === $val;
              ?>
              <div>
                <input type="radio" name="shift_type" id="shift_<?= $val ?>" value="<?= $val ?>"
                       class="sr-only shift-radio" <?= $checked ? 'checked' : '' ?>>
                <label for="shift_<?= $val ?>" class="shift-card <?= $checked ? 'selected' : '' ?>">
                  <i data-lucide="<?= $sh['icon'] ?>" style="width:22px;height:22px;margin-bottom:var(--space-2);<?= $checked ? 'color:var(--primary);' : 'color:var(--gray-400);' ?>"></i>
                  <strong style="font-size:var(--text-sm);"><?= $sh['label'] ?></strong>
                  <span style="font-size:var(--text-xs);color:var(--gray-400);font-weight:400;"><?= $sh['sub'] ?></span>
                </label>
              </div>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="special_req">Special Requirements</label>
            <textarea id="special_req" name="special_req" class="form-control" rows="3"
                      placeholder="e.g. Armed guards only, ex-military preferred, Hindi &amp; English speaking…"><?= e($s2['special_req'] ?? '') ?></textarea>
          </div>

          <!-- Budget section -->
          <div style="display:flex;align-items:center;gap:var(--space-3);margin:var(--space-6) 0 var(--space-5);font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray-400);">
            <i data-lucide="indian-rupee" style="width:13px;height:13px;"></i>
            Budget
            <div style="flex:1;height:1px;background:var(--gray-100);"></div>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-5);">
            <div class="form-group">
              <label class="form-label" for="value_min">Budget Minimum (&#8377;/month) <span class="req">*</span></label>
              <input type="number" id="value_min" name="value_min" class="form-control" required min="0"
                     placeholder="e.g. 200000" value="<?= e((string)($s2['value_min'] ?? '')) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="value_max">Budget Maximum (&#8377;/month) <span class="req">*</span></label>
              <input type="number" id="value_max" name="value_max" class="form-control" required min="0"
                     placeholder="e.g. 500000" value="<?= e((string)($s2['value_max'] ?? '')) ?>">
              <?php if (!$isPrem): ?>
              <div class="form-hint" id="htHint" style="display:none;color:var(--warning);">
                <i data-lucide="lock" style="width:12px;height:12px;color:var(--warning);"></i>
                Tenders above &#8377;10,00,000 require Premium. <a href="<?= APP_URL ?>/upgrade.php">Upgrade</a>.
              </div>
              <?php endif; ?>
            </div>
          </div>
          <div style="display:flex;align-items:center;gap:var(--space-2);padding:var(--space-3) var(--space-4);background:var(--primary-lighter);border-radius:var(--radius-lg);font-size:var(--text-xs);color:var(--primary);margin-bottom:var(--space-5);">
            <i data-lucide="info" style="width:13px;height:13px;flex-shrink:0;"></i>
            Agencies will see this range when deciding to bid. A realistic range attracts better proposals.
          </div>

          <!-- Deadline section -->
          <div style="display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-5);font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray-400);">
            <i data-lucide="calendar" style="width:13px;height:13px;"></i>
            Deadline &amp; Documents
            <div style="flex:1;height:1px;background:var(--gray-100);"></div>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-5);">
            <div class="form-group">
              <label class="form-label" for="deadline">Bid Deadline <span class="req">*</span></label>
              <input type="date" id="deadline" name="deadline" class="form-control" required
                     min="<?= date('Y-m-d', strtotime('+3 days')) ?>"
                     value="<?= e($s2['deadline'] ?? '') ?>">
              <div class="form-hint">
                <i data-lucide="clock" style="width:12px;height:12px;"></i>
                Agencies can submit bids until this date.
              </div>
            </div>
            <div class="form-group">
              <label class="form-label" for="document">
                Supporting Document
                <span style="font-weight:400;color:var(--gray-400);"> (optional)</span>
              </label>
              <input type="file" id="document" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
              <div class="form-hint">
                <i data-lucide="paperclip" style="width:12px;height:12px;"></i>
                RFQ, floor plan, or site photo — PDF/JPG, max 5 MB.
              </div>
            </div>
          </div>

          <div style="display:flex;gap:var(--space-3);align-items:center;margin-top:var(--space-6);">
            <a href="post_tender.php?step=1" class="btn btn-outline">
              <i data-lucide="arrow-left" style="width:15px;height:15px;"></i> Back
            </a>
            <button type="submit" class="btn btn-primary">
              Next: Review &amp; Submit
              <i data-lucide="arrow-right" style="width:15px;height:15px;"></i>
            </button>
          </div>
        </form>
      </div>

      <?php elseif ($step === 3): ?>
      <!-- ══════════════════════════════════════════
           STEP 3 — Review & Submit
      ══════════════════════════════════════════ -->
      <?php if (empty($s1) || empty($s2)): ?>
      <div class="alert alert-warning" style="max-width:760px;">
        <i data-lucide="alert-triangle" style="width:16px;height:16px;flex-shrink:0;"></i>
        <div>
          Session expired or incomplete.
          <a href="post_tender.php?step=1" style="color:inherit;font-weight:700;text-decoration:underline;">Start over</a>.
        </div>
      </div>
      <?php else: ?>

      <?php $isHighTicket = !$isPrem && ($s2['value_max'] ?? 0) >= HIGH_TICKET_THRESHOLD; ?>
      <?php if ($isHighTicket): ?>
      <div class="alert alert-danger" style="max-width:760px;margin-bottom:var(--space-5);">
        <i data-lucide="lock" style="width:16px;height:16px;flex-shrink:0;"></i>
        <div>
          <strong>Premium Required</strong><br>
          Your budget exceeds ₹10,00,000. High-ticket tenders are available to Premium members only.
          <a href="<?= APP_URL ?>/upgrade.php" style="color:var(--danger);font-weight:700;">Upgrade to Premium</a>.
        </div>
      </div>
      <?php endif; ?>

      <div style="background:white;border:1px solid var(--gray-200);border-radius:var(--radius-xl);overflow:hidden;max-width:760px;">

        <!-- Card header -->
        <div style="padding:var(--space-5) var(--space-8);background:var(--gray-50);border-bottom:1px solid var(--gray-200);">
          <div style="display:flex;align-items:center;gap:var(--space-3);">
            <div style="width:36px;height:36px;background:rgba(232,160,32,.12);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
              <i data-lucide="eye" style="width:18px;height:18px;color:var(--accent);"></i>
            </div>
            <div>
              <h2 style="font-family:var(--font-display);font-size:var(--text-xl);font-weight:800;color:var(--gray-900);margin:0;">Review Your Tender</h2>
              <p style="font-size:var(--text-sm);color:var(--gray-400);margin:0;">Check all details before submitting. Your identity stays hidden from agencies.</p>
            </div>
          </div>
        </div>

        <div style="padding:var(--space-6) var(--space-8);">

          <!-- Tender details block -->
          <div style="margin-bottom:var(--space-6);">
            <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray-400);margin-bottom:var(--space-4);">
              <i data-lucide="file-text" style="width:13px;height:13px;"></i> Tender Details
            </div>
            <div style="border:1px solid var(--gray-100);border-radius:var(--radius-lg);overflow:hidden;">
              <?php
              $reviewRows1 = [
                  ['icon' => 'type',       'label' => 'Title',         'val' => '<strong>' . e($s1['title']) . '</strong>'],
                  ['icon' => 'shield',     'label' => 'Security Type',  'val' => e($s1['security_type'])],
                  ['icon' => 'map-pin',    'label' => 'Location',       'val' => e($s1['location']) . ', ' . e($s1['city']) . ', ' . e($s1['state'])],
                  ['icon' => 'calendar',   'label' => 'Start Date',     'val' => date('d M Y', strtotime($s1['start_date']))],
                  ['icon' => 'hourglass',  'label' => 'Duration',       'val' => e((string)$s1['duration_months']) . ' months'],
              ];
              foreach ($reviewRows1 as $i => $row):
              ?>
              <div style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-3) var(--space-4);<?= $i > 0 ? 'border-top:1px solid var(--gray-100);' : '' ?>">
                <div style="width:28px;height:28px;background:var(--gray-100);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                  <i data-lucide="<?= $row['icon'] ?>" style="width:13px;height:13px;color:var(--gray-500);"></i>
                </div>
                <span style="font-size:var(--text-sm);color:var(--gray-500);width:140px;flex-shrink:0;"><?= $row['label'] ?></span>
                <span style="font-size:var(--text-sm);color:var(--gray-900);"><?= $row['val'] ?></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Requirements block -->
          <div style="margin-bottom:var(--space-6);">
            <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray-400);margin-bottom:var(--space-4);">
              <i data-lucide="users" style="width:13px;height:13px;"></i> Requirements &amp; Budget
            </div>
            <div style="border:1px solid var(--gray-100);border-radius:var(--radius-lg);overflow:hidden;">
              <?php
              $reviewRows2 = [
                  ['icon' => 'user-check', 'label' => 'Guards Required', 'val' => e((string)$s2['num_guards'])],
                  ['icon' => 'clock',      'label' => 'Shift Type',       'val' => ucfirst(e($s2['shift_type']))],
              ];
              if (!empty($s2['special_req'])) {
                  $reviewRows2[] = ['icon' => 'star', 'label' => 'Special Req.', 'val' => e($s2['special_req'])];
              }
              $reviewRows2[] = ['icon' => 'indian-rupee', 'label' => 'Budget Range', 'val' => '<strong style="color:var(--accent);font-family:var(--font-mono);">&#8377;' . number_format((float)$s2['value_min']) . ' — &#8377;' . number_format((float)$s2['value_max']) . '</strong>/month'];
              $reviewRows2[] = ['icon' => 'calendar-x-2', 'label' => 'Bid Deadline', 'val' => date('d M Y', strtotime($s2['deadline']))];

              foreach ($reviewRows2 as $i => $row):
              ?>
              <div style="display:flex;align-items:center;gap:var(--space-4);padding:var(--space-3) var(--space-4);<?= $i > 0 ? 'border-top:1px solid var(--gray-100);' : '' ?>">
                <div style="width:28px;height:28px;background:var(--gray-100);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                  <i data-lucide="<?= $row['icon'] ?>" style="width:13px;height:13px;color:var(--gray-500);"></i>
                </div>
                <span style="font-size:var(--text-sm);color:var(--gray-500);width:140px;flex-shrink:0;"><?= $row['label'] ?></span>
                <span style="font-size:var(--text-sm);color:var(--gray-900);"><?= $row['val'] ?></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Anonymity notice -->
          <div class="alert alert-info" style="margin-bottom:var(--space-6);">
            <i data-lucide="eye-off" style="width:16px;height:16px;flex-shrink:0;"></i>
            <div>
              <strong>Your identity stays hidden.</strong> Agencies will see this tender anonymously — your company name, address, and contact details are never revealed until both parties confirm the deal and commission is paid.
            </div>
          </div>

          <!-- Actions -->
          <?php if ($isHighTicket): ?>
          <div style="display:flex;gap:var(--space-3);">
            <a href="post_tender.php?step=2" class="btn btn-outline">
              <i data-lucide="arrow-left" style="width:15px;height:15px;"></i> Edit Budget
            </a>
            <a href="<?= APP_URL ?>/upgrade.php" class="btn btn-primary">
              <i data-lucide="star" style="width:15px;height:15px;"></i> Upgrade to Post This Tender
            </a>
          </div>
          <?php else: ?>
          <form method="POST" action="<?= APP_URL ?>/api/tenders.php" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="post_tender">
            <div style="display:flex;gap:var(--space-3);">
              <a href="post_tender.php?step=2" class="btn btn-outline">
                <i data-lucide="arrow-left" style="width:15px;height:15px;"></i> Edit
              </a>
              <button type="submit" class="btn btn-primary" id="submitBtn" style="padding:var(--space-3) var(--space-8);">
                <i data-lucide="send" style="width:15px;height:15px;"></i> Submit for Approval
              </button>
            </div>
          </form>
          <?php endif; ?>

        </div>
      </div>
      <?php endif; ?>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function () {
  // Budget max — show hint if above high-ticket threshold
  var maxInput = document.getElementById('value_max');
  var htHint   = document.getElementById('htHint');
  if (maxInput && htHint) {
    maxInput.addEventListener('input', function () {
      htHint.style.display = parseFloat(maxInput.value) >= 1000000 ? 'flex' : 'none';
    });
  }

  // Shift card selection visual
  document.querySelectorAll('.shift-radio').forEach(function (radio) {
    radio.addEventListener('change', function () {
      document.querySelectorAll('.shift-card').forEach(function (c) { c.classList.remove('selected'); });
      var lbl = document.querySelector('label[for="' + radio.id + '"]');
      if (lbl) lbl.classList.add('selected');
      lucide.createIcons();
    });
  });

  // Loading state on submit
  var submitBtn = document.getElementById('submitBtn');
  if (submitBtn) {
    submitBtn.closest('form').addEventListener('submit', function () {
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<i data-lucide="loader-2" style="width:15px;height:15px;animation:spin 1s linear infinite;"></i> Submitting…';
      lucide.createIcons();
    });
  }
})();
</script>
<style>
/* Shift cards */
.sr-only { position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0; }
.shift-card {
  display:flex;flex-direction:column;align-items:center;gap:var(--space-1);
  padding:var(--space-4) var(--space-3);border:2px solid var(--gray-200);
  border-radius:var(--radius-xl);cursor:pointer;text-align:center;
  transition:all var(--transition-fast);background:white;
  font-size:var(--text-sm);font-weight:600;color:var(--gray-600);
}
.shift-card:hover { border-color:var(--primary);color:var(--primary); }
.shift-card.selected { border-color:var(--primary);background:var(--primary-lighter);color:var(--primary); }
@keyframes spin { to { transform:rotate(360deg); } }
@media (max-width: 768px) {
  div[style*="grid-template-columns:repeat(4"] { grid-template-columns: repeat(2, 1fr) !important; }
  div[style*="grid-template-columns:1fr 1fr 1fr"] { grid-template-columns: 1fr !important; }
  div[style*="grid-template-columns:1fr 1fr"] { grid-template-columns: 1fr !important; }
}
</style>
</body>
</html>
