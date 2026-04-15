<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$isPrem = isPremium();

/* ── Load & validate tender ──────────────────────────────────────────────── */
$tenderId = (int)($_GET['tender_id'] ?? 0);
if (!$tenderId) { setFlash('danger', 'Invalid tender.'); redirect('agency/browse_tenders.php'); }

$tender = $db->prepare("SELECT * FROM tenders WHERE id = ? AND status = 'live'");
$tender->execute([$tenderId]);
$tender = $tender->fetch();
if (!$tender) { setFlash('danger', 'Tender not found or no longer active.'); redirect('agency/browse_tenders.php'); }

// High-ticket guard
if ($tender['is_high_ticket'] && !$isPrem) {
    setFlash('danger', 'This is a high-ticket tender. Upgrade to Premium to bid.');
    redirect('agency/browse_tenders.php');
}

// Monthly bid limit (only on new bids — edits are free)
$existing = $db->prepare("SELECT * FROM bids WHERE tender_id = ? AND agency_id = ?");
$existing->execute([$tenderId, $uid]);
$existing = $existing->fetch();

if (!$existing && !checkBidLimit($uid)) {
    setFlash('danger', 'Monthly bid limit reached (' . NORMAL_BID_LIMIT . '). Upgrade to Premium for unlimited bids.');
    redirect('agency/browse_tenders.php');
}

/* ── Handle POST ─────────────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $quotedPrice   = (float)($_POST['quoted_price']   ?? 0);
    $numGuards     = (int)  ($_POST['num_guards']      ?? 1);
    $startDate     = trim(  $_POST['start_date']       ?? '');
    $shiftCoverage = trim(  $_POST['shift_coverage']   ?? '');
    $terms         = trim(  $_POST['terms']            ?? '');

    $errors = [];
    if ($quotedPrice <= 0)   $errors[] = 'Quoted price is required.';
    if ($numGuards < 1)      $errors[] = 'Number of guards is required.';
    if (empty($startDate))   $errors[] = 'Proposed start date is required.';

    if ($errors) {
        setFlash('danger', implode(' ', $errors));
        redirect('agency/submit_bid.php?tender_id=' . $tenderId);
    }

    // Document upload
    $docPath = $existing['documents'] ?? null;
    if (!empty($_FILES['document']['name'])) {
        if (
            $_FILES['document']['error'] === UPLOAD_ERR_OK &&
            $_FILES['document']['size'] <= UPLOAD_MAX_MB * 1024 * 1024
        ) {
            $ext = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, UPLOAD_ALLOWED, true)) {
                $dir = UPLOAD_DIR . 'bids/';
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $fname = bin2hex(random_bytes(16)) . '.' . $ext;
                if (move_uploaded_file($_FILES['document']['tmp_name'], $dir . $fname)) {
                    $docPath = 'bids/' . $fname;
                }
            }
        }
    }

    if ($existing) {
        $db->prepare(
            "UPDATE bids SET quoted_price=?,num_guards=?,start_date=?,shift_coverage=?,terms=?,documents=?,updated_at=NOW() WHERE id=?"
        )->execute([$quotedPrice, $numGuards, $startDate, $shiftCoverage, $terms, $docPath, $existing['id']]);
        setFlash('success', 'Bid updated successfully.');
    } else {
        $db->prepare(
            "INSERT INTO bids (tender_id,agency_id,quoted_price,num_guards,start_date,shift_coverage,terms,documents,status)
             VALUES (?,?,?,?,?,?,?,?,'submitted')"
        )->execute([$tenderId, $uid, $quotedPrice, $numGuards, $startDate, $shiftCoverage, $terms, $docPath]);

        // Notify client anonymously
        $clientId = $tender['client_id'];
        $anon     = 'Agency #' . strtoupper(substr(dechex($uid * 9834), 0, 4));
        $db->prepare(
            "INSERT INTO notifications (user_id,message,type,link) VALUES (?,?,?,?)"
        )->execute([
            $clientId,
            'New bid received for "' . addslashes($tender['title']) . '" from ' . $anon . '.',
            'bid_received',
            APP_URL . '/client/view_bids.php?tender_id=' . $tenderId,
        ]);

        $clientEmail = $db->prepare("SELECT email FROM users WHERE id = ?");
        $clientEmail->execute([$clientId]);
        $clientEmail = $clientEmail->fetchColumn();
        $titleEsc    = htmlspecialchars($tender['title'], ENT_QUOTES, 'UTF-8');
        sendMail(
            (string)$clientEmail,
            'New Bid Received — SecureBid',
            "<p>A new anonymous bid has been received for your tender <strong>{$titleEsc}</strong>.</p>
             <p><a href='" . APP_URL . "/client/view_bids.php?tender_id={$tenderId}'>View Bids</a></p>"
        );

        setFlash('success', 'Bid submitted! The client will review it anonymously.');
    }
    redirect('agency/my_bids.php');
}

$flash    = getFlash();
$isEdit   = (bool)$existing;
$daysLeft = (int)ceil((strtotime($tender['deadline']) - time()) / 86400);
$activeNav = 'browse_tenders';

$shiftIconMap = ['day' => 'sun', 'night' => 'moon', '24x7' => 'refresh-cw', 'custom' => 'sliders'];
$shiftIcon    = $shiftIconMap[strtolower($tender['shift_type'] ?? '')] ?? 'clock';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isEdit ? 'Edit Bid' : 'Submit Bid' ?> — SecureBid</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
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
        <div>
          <div class="topbar-title">
            <?= $isEdit ? 'Edit Your Bid' : 'Submit a Bid' ?>
            <?php if ($isEdit): ?>
            <span class="badge badge-info" style="font-size:11px;vertical-align:middle;margin-left:var(--space-2);display:inline-flex;align-items:center;gap:4px;">
              <i data-lucide="pencil" style="width:10px;height:10px;"></i> Editing
            </span>
            <?php endif; ?>
          </div>
          <div class="topbar-sub"><?= $isEdit ? 'Update your bid details before the deadline.' : 'Submit your competitive quote anonymously.' ?></div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="browse_tenders.php" class="btn btn-outline btn-sm" style="display:flex;align-items:center;gap:var(--space-2);">
          <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Back
        </a>
      </div>
    </header>

    <div class="page-content" style="max-width:760px;">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-5);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Tender context card -->
      <div style="background:linear-gradient(135deg,var(--primary) 0%,var(--secondary) 100%);border-radius:var(--radius-xl);padding:var(--space-5) var(--space-6);margin-bottom:var(--space-5);">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:var(--space-4);flex-wrap:wrap;margin-bottom:var(--space-3);">
          <div>
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.6px;opacity:.6;color:white;margin-bottom:3px;display:flex;align-items:center;gap:4px;">
              <i data-lucide="file-text" style="width:11px;height:11px;"></i> Tender
            </div>
            <div style="font-size:var(--text-base);font-weight:700;color:white;line-height:1.3;"><?= e($tender['title']) ?></div>
          </div>
          <?php
          $chipBg = $daysLeft <= 3 ? 'rgba(220,38,38,.25)' : ($daysLeft <= 7 ? 'rgba(245,158,11,.25)' : 'rgba(27,122,62,.25)');
          $chipColor = $daysLeft <= 3 ? '#fca5a5' : ($daysLeft <= 7 ? '#fcd34d' : '#6ee7b7');
          ?>
          <span style="display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border-radius:var(--radius-full);font-size:var(--text-xs);font-weight:600;background:<?= $chipBg ?>;color:<?= $chipColor ?>;flex-shrink:0;">
            <i data-lucide="clock" style="width:12px;height:12px;"></i>
            <?= $daysLeft > 0 ? $daysLeft . ' day' . ($daysLeft !== 1 ? 's' : '') . ' left' : 'Deadline today' ?>
          </span>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:var(--space-3) var(--space-5);">
          <div>
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.6px;opacity:.6;color:white;margin-bottom:3px;">Location</div>
            <div style="font-size:var(--text-sm);font-weight:600;color:white;display:flex;align-items:center;gap:4px;opacity:.9;">
              <i data-lucide="map-pin" style="width:12px;height:12px;opacity:.6;"></i>
              <?= e($tender['city']) ?>, <?= e($tender['state']) ?>
            </div>
          </div>
          <div>
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.6px;opacity:.6;color:white;margin-bottom:3px;">Client Budget</div>
            <div style="font-size:var(--text-base);font-weight:800;color:var(--accent);font-family:var(--font-mono);">&#8377;<?= number_format((float)$tender['value_min']) ?> – &#8377;<?= number_format((float)$tender['value_max']) ?></div>
          </div>
          <div>
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.6px;opacity:.6;color:white;margin-bottom:3px;">Guards Needed</div>
            <div style="font-size:var(--text-sm);font-weight:600;color:white;opacity:.9;"><?= (int)$tender['num_guards'] ?> guards</div>
          </div>
          <div>
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.6px;opacity:.6;color:white;margin-bottom:3px;">Shift Type</div>
            <div style="font-size:var(--text-sm);font-weight:600;color:white;opacity:.9;display:flex;align-items:center;gap:4px;">
              <i data-lucide="<?= $shiftIcon ?>" style="width:13px;height:13px;opacity:.7;"></i>
              <?= ucfirst($tender['shift_type'] ?? '—') ?>
            </div>
          </div>
          <div>
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.6px;opacity:.6;color:white;margin-bottom:3px;">Bid Deadline</div>
            <div style="font-size:var(--text-sm);font-weight:600;color:white;opacity:.9;"><?= date('d M Y', strtotime($tender['deadline'])) ?></div>
          </div>
          <?php if (!empty($tender['special_req'])): ?>
          <div style="grid-column:1/-1;">
            <div style="font-size:var(--text-xs);text-transform:uppercase;letter-spacing:.6px;opacity:.6;color:white;margin-bottom:3px;">Special Requirements</div>
            <div style="font-size:var(--text-sm);font-weight:400;color:white;opacity:.85;"><?= e($tender['special_req']) ?></div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Anonymity notice -->
      <div style="background:rgba(46,117,182,.08);border:1.5px solid rgba(46,117,182,.2);border-radius:var(--radius-lg);padding:var(--space-3) var(--space-4);font-size:var(--text-sm);color:var(--secondary);display:flex;align-items:center;gap:var(--space-3);margin-bottom:var(--space-5);">
        <i data-lucide="user-x" style="width:16px;height:16px;flex-shrink:0;"></i>
        Your agency identity is fully hidden from the client until both parties pay the platform commission after deal confirmation.
      </div>

      <!-- Bid form -->
      <form method="POST" action="submit_bid.php?tender_id=<?= $tenderId ?>" enctype="multipart/form-data" novalidate id="bidForm">
        <?= csrfField() ?>

        <!-- Section 1: Pricing -->
        <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-4);">
          <div style="display:flex;align-items:center;gap:var(--space-3);font-size:var(--text-sm);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);padding-bottom:var(--space-3);border-bottom:1px solid var(--gray-100);">
            <i data-lucide="indian-rupee" style="width:16px;height:16px;color:var(--accent);"></i> Your Quote
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-5);">
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label required">Quoted Price (&#8377;)</label>
              <input type="number" name="quoted_price" id="quotedPrice"
                     class="form-control" required min="1" step="1"
                     placeholder="Total contract value"
                     value="<?= e((string)($existing['quoted_price'] ?? '')) ?>"
                     data-min="<?= (int)$tender['value_min'] ?>"
                     data-max="<?= (int)$tender['value_max'] ?>">
              <div id="priceHint" style="font-size:var(--text-xs);margin-top:var(--space-2);padding:var(--space-2) var(--space-3);border-radius:var(--radius-md);display:flex;align-items:center;gap:var(--space-2);font-weight:500;background:var(--gray-50);color:var(--gray-500);">
                Client budget: &#8377;<?= number_format((float)$tender['value_min']) ?> – &#8377;<?= number_format((float)$tender['value_max']) ?>
              </div>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label required">Guards You'll Provide</label>
              <input type="number" name="num_guards" class="form-control" required min="1"
                     value="<?= e((string)($existing['num_guards'] ?? $tender['num_guards'])) ?>">
              <p class="form-hint">Client needs <?= (int)$tender['num_guards'] ?> guard<?= $tender['num_guards'] != 1 ? 's' : '' ?>.</p>
            </div>
          </div>
        </div>

        <!-- Section 2: Schedule -->
        <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-4);">
          <div style="display:flex;align-items:center;gap:var(--space-3);font-size:var(--text-sm);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);padding-bottom:var(--space-3);border-bottom:1px solid var(--gray-100);">
            <i data-lucide="calendar-days" style="width:16px;height:16px;color:var(--accent);"></i> Schedule
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-5);">
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label required">Proposed Start Date</label>
              <input type="date" name="start_date" class="form-control" required
                     min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                     value="<?= e($existing['start_date'] ?? '') ?>">
              <?php if (!empty($tender['start_date'])): ?>
              <p class="form-hint">Client's preferred start: <?= date('d M Y', strtotime($tender['start_date'])) ?></p>
              <?php endif; ?>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label">Shift Coverage Details</label>
              <input type="text" name="shift_coverage" class="form-control"
                     placeholder="e.g. 8am–8pm, 2 guards per shift"
                     value="<?= e($existing['shift_coverage'] ?? '') ?>">
              <p class="form-hint" style="display:flex;align-items:center;gap:var(--space-1);">
                Required shift:
                <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;background:var(--gray-50);border-radius:var(--radius-md);font-size:var(--text-xs);font-weight:600;color:var(--primary);margin-left:4px;">
                  <i data-lucide="<?= $shiftIcon ?>" style="width:12px;height:12px;color:var(--accent);"></i>
                  <?= ucfirst($tender['shift_type'] ?? '—') ?>
                </span>
              </p>
            </div>
          </div>
        </div>

        <!-- Section 3: Terms -->
        <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-4);">
          <div style="display:flex;align-items:center;gap:var(--space-3);font-size:var(--text-sm);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);padding-bottom:var(--space-3);border-bottom:1px solid var(--gray-100);">
            <i data-lucide="file-text" style="width:16px;height:16px;color:var(--accent);"></i> Terms &amp; Competitive Advantages
          </div>
          <div class="form-group">
            <label class="form-label">
              Terms &amp; Notes
              <span style="font-weight:400;color:var(--gray-400);font-size:var(--text-xs);"> — your experience, guarantees, certifications, etc.</span>
            </label>
            <textarea name="terms" id="termsArea" class="form-control" rows="5"
                      maxlength="1000"
                      placeholder="Describe your agency's experience with similar projects, response time, supervisor ratio, ESI/EPF compliance, certifications…"><?= e($existing['terms'] ?? '') ?></textarea>
            <div style="font-size:var(--text-xs);color:var(--gray-400);text-align:right;margin-top:4px;"><span id="charCount">0</span> / 1000 characters</div>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">
              Supporting Document
              <span style="font-weight:400;color:var(--gray-400);font-size:var(--text-xs);"> — optional, PDF/JPG/PNG max 5 MB</span>
            </label>
            <input type="file" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
            <?php if (!empty($existing['documents'])): ?>
            <p class="form-hint" style="display:flex;align-items:center;gap:4px;">
              <i data-lucide="paperclip" style="width:12px;height:12px;color:var(--accent);"></i>
              Current document attached.
              <a href="<?= APP_URL ?>/uploads/<?= e($existing['documents']) ?>" target="_blank">View</a>
              — uploading a new file will replace it.
            </p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Review warning -->
        <div style="background:#fef3c7;border:1.5px solid #f59e0b;border-radius:var(--radius-lg);padding:var(--space-4) var(--space-5);font-size:var(--text-sm);color:#92400e;display:flex;align-items:flex-start;gap:var(--space-3);margin-bottom:var(--space-5);">
          <i data-lucide="alert-triangle" style="width:16px;height:16px;flex-shrink:0;margin-top:1px;"></i>
          <div>
            <strong>Review carefully before submitting.</strong>
            <?= $isEdit
                ? ' You can edit this bid at any time before the deadline. After the deadline, no changes are possible.'
                : ' Once submitted you can edit your bid before the deadline, but you cannot withdraw it after the client shortlists you.' ?>
          </div>
        </div>

        <!-- Form actions -->
        <div style="display:flex;gap:var(--space-3);align-items:center;">
          <a href="browse_tenders.php" class="btn btn-outline" style="display:flex;align-items:center;gap:var(--space-2);">
            <i data-lucide="x" style="width:14px;height:14px;"></i> Cancel
          </a>
          <button type="submit" class="btn btn-primary" id="submitBtn" style="display:flex;align-items:center;gap:var(--space-2);padding:11px 30px;font-size:var(--text-base);">
            <i data-lucide="<?= $isEdit ? 'save' : 'send' ?>" style="width:16px;height:16px;"></i>
            <?= $isEdit ? 'Update Bid' : 'Submit Bid' ?>
          </button>
        </div>

      </form>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
/* ── Live price hint ─────────────────────────────────────────────────── */
(function () {
  const inp     = document.getElementById('quotedPrice');
  const hint    = document.getElementById('priceHint');
  const budgMin = parseInt(inp.dataset.min, 10);
  const budgMax = parseInt(inp.dataset.max, 10);

  function fmtINR(n) {
    return '₹' + n.toLocaleString('en-IN');
  }

  function updateHint() {
    const val = parseFloat(inp.value);
    if (!val || isNaN(val)) {
      hint.style.background = 'var(--gray-50)';
      hint.style.color      = 'var(--gray-500)';
      hint.textContent = 'Client budget: ' + fmtINR(budgMin) + ' – ' + fmtINR(budgMax);
      return;
    }
    if (val > budgMax) {
      hint.style.background = '#fee2e2';
      hint.style.color      = 'var(--danger)';
      hint.textContent = 'Above client budget — unlikely to be considered.';
    } else if (val < budgMin) {
      hint.style.background = '#fef3c7';
      hint.style.color      = '#92400e';
      hint.textContent = 'Below minimum budget — double-check your quote.';
    } else {
      hint.style.background = '#d1fae5';
      hint.style.color      = 'var(--success)';
      hint.textContent = 'Within client budget range. Good quote!';
    }
  }

  inp.addEventListener('input', updateHint);
  updateHint();
})();

/* ── Character counter ───────────────────────────────────────────────── */
(function () {
  const ta    = document.getElementById('termsArea');
  const count = document.getElementById('charCount');
  function update() {
    const n = ta.value.length;
    count.textContent = n;
    count.style.color = n > 900 ? 'var(--danger)' : n > 700 ? '#d97706' : 'var(--gray-400)';
  }
  ta.addEventListener('input', update);
  update();
})();

/* ── Submit spinner ──────────────────────────────────────────────────── */
document.getElementById('bidForm').addEventListener('submit', function () {
  const btn = document.getElementById('submitBtn');
  btn.textContent = 'Submitting…';
  btn.disabled = true;
});
</script>
</body>
</html>
