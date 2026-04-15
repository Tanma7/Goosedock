<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Load tender ─────────────────────────────────────────── */
$tenderId = (int)($_GET['id'] ?? 0);
if (!$tenderId) { setFlash('danger', 'Invalid tender.'); redirect('agency/browse_tenders.php'); }

$stmt = $db->prepare(
    "SELECT t.id, t.title, t.security_type, t.location, t.city, t.state,
            t.num_guards, t.shift_type, t.special_req, t.value_min, t.value_max,
            t.start_date, t.duration_months, t.deadline, t.is_high_ticket,
            t.status, t.created_at,
            CONCAT('Client #', UPPER(SUBSTR(HEX(t.client_id * 7421), 1, 4))) AS anon_client,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count,
            (SELECT id     FROM bids WHERE tender_id = t.id AND agency_id = ?) AS my_bid_id,
            (SELECT status FROM bids WHERE tender_id = t.id AND agency_id = ?) AS my_bid_status,
            (SELECT quoted_price FROM bids WHERE tender_id = t.id AND agency_id = ?) AS my_quoted_price
     FROM tenders t
     WHERE t.id = ? AND t.status = 'live'"
);
$stmt->execute([$uid, $uid, $uid, $tenderId]);
$tender = $stmt->fetch();

if (!$tender) { setFlash('danger', 'Tender not found or no longer active.'); redirect('agency/browse_tenders.php'); }

/* ── Block free agencies from high-ticket ────────────────── */
if ($tender['is_high_ticket'] && !$isPrem) {
    setFlash('warning', 'This is a high-ticket tender — only Premium agencies can view and bid on it.');
    redirect('agency/browse_tenders.php');
}

/* ── Deadline helpers ────────────────────────────────────── */
$daysLeft        = (int)ceil((strtotime($tender['deadline']) - time()) / 86400);
$deadlinePct     = max(0, min(100, round(
    (time() - strtotime($tender['created_at'])) /
    max(1, strtotime($tender['deadline']) - strtotime($tender['created_at'])) * 100
)));
$deadlineExpired = $daysLeft <= 0;

/* ── Shift display map ───────────────────────────────────── */
$shiftMap = [
    'day'    => ['sun',     'Day Shift',   '6 AM – 6 PM'],
    'night'  => ['moon',    'Night Shift', '6 PM – 6 AM'],
    '24x7'   => ['clock',   '24 × 7',      'Round the clock'],
    'custom' => ['sliders', 'Custom',       'As specified'],
];
[$shiftIcon, $shiftLabel, $shiftSub] = $shiftMap[$tender['shift_type']] ?? ['clock', ucfirst($tender['shift_type']), ''];

$flash     = getFlash();
$activeNav = 'browse_tenders';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($tender['title']) ?> — SecureBid</title>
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
          <div class="topbar-title">Tender Detail</div>
          <div class="topbar-sub" style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($tender['title']) ?></div>
        </div>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-6);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Back link -->
      <a href="browse_tenders.php" style="display:inline-flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-500);font-weight:600;margin-bottom:var(--space-5);text-decoration:none;" onmouseover="this.style.color='var(--primary)'" onmouseout="this.style.color='var(--gray-500)'">
        <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> Back to Browse Tenders
      </a>

      <!-- Tender header card -->
      <div class="panel" style="padding:var(--space-7);margin-bottom:var(--space-5);">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:var(--space-5);margin-bottom:var(--space-4);flex-wrap:wrap;">
          <div style="flex:1;">
            <!-- Anonymous client ID -->
            <div style="display:inline-flex;align-items:center;gap:var(--space-2);background:rgba(13,45,82,.06);border:1px solid rgba(13,45,82,.12);border-radius:var(--radius-full);padding:5px var(--space-4);font-size:var(--text-sm);color:var(--primary);font-weight:600;margin-bottom:var(--space-4);">
              <i data-lucide="user-x" style="width:14px;height:14px;color:var(--gray-400);"></i>
              <?= e($tender['anon_client']) ?>
            </div>
            <h1 style="font-size:var(--text-2xl);font-weight:800;color:var(--primary);line-height:1.25;margin:0;"><?= e($tender['title']) ?></h1>
          </div>
          <div style="display:flex;gap:var(--space-2);flex-wrap:wrap;align-items:flex-start;flex-shrink:0;">
            <?php if ($tender['is_high_ticket']): ?>
            <span class="badge" style="background:linear-gradient(90deg,#b45309,var(--accent));color:white;display:inline-flex;align-items:center;gap:4px;">
              <i data-lucide="star" style="width:11px;height:11px;fill:currentColor;"></i> High-Ticket
            </span>
            <?php endif; ?>
            <?php if ($deadlineExpired): ?>
            <span class="badge badge-danger" style="display:inline-flex;align-items:center;gap:4px;"><i data-lucide="clock" style="width:11px;height:11px;"></i> Deadline Passed</span>
            <?php elseif ($daysLeft <= 3): ?>
            <span class="badge badge-danger" style="display:inline-flex;align-items:center;gap:4px;"><i data-lucide="flame" style="width:11px;height:11px;"></i> Closing Soon</span>
            <?php elseif ($daysLeft <= 7): ?>
            <span class="badge badge-warning" style="display:inline-flex;align-items:center;gap:4px;"><i data-lucide="timer" style="width:11px;height:11px;"></i> <?= $daysLeft ?> Days Left</span>
            <?php else: ?>
            <span class="badge badge-success" style="display:inline-flex;align-items:center;gap:4px;"><i data-lucide="check-circle-2" style="width:11px;height:11px;"></i> Open</span>
            <?php endif; ?>
          </div>
        </div>

        <!-- Meta strip -->
        <div style="display:flex;flex-wrap:wrap;gap:var(--space-5);padding-top:var(--space-5);border-top:1px solid var(--gray-100);">
          <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-500);">
            <i data-lucide="map-pin" style="width:14px;height:14px;color:var(--primary);"></i>
            <strong style="color:var(--gray-800);"><?= e($tender['city']) ?>, <?= e($tender['state']) ?></strong>
          </div>
          <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-500);">
            <i data-lucide="shield" style="width:14px;height:14px;color:var(--primary);"></i>
            <strong style="color:var(--gray-800);"><?= e($tender['security_type']) ?></strong>
          </div>
          <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-500);">
            <i data-lucide="users" style="width:14px;height:14px;color:var(--primary);"></i>
            <strong style="color:var(--gray-800);"><?= $tender['num_guards'] ?> Guard<?= $tender['num_guards'] > 1 ? 's' : '' ?></strong>
          </div>
          <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-500);">
            <i data-lucide="calendar" style="width:14px;height:14px;color:var(--primary);"></i>
            <strong style="color:var(--gray-800);">Starts <?= date('d M Y', strtotime($tender['start_date'])) ?></strong>
          </div>
          <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-500);">
            <i data-lucide="calendar-days" style="width:14px;height:14px;"></i>
            Posted <?= date('d M Y', strtotime($tender['created_at'])) ?>
          </div>
          <div style="display:flex;align-items:center;gap:var(--space-2);font-size:var(--text-sm);color:var(--gray-500);">
            <i data-lucide="gavel" style="width:14px;height:14px;"></i>
            <strong style="color:var(--gray-800);"><?= $tender['bid_count'] ?></strong>&nbsp;bid<?= $tender['bid_count'] !== 1 ? 's' : '' ?> received
          </div>
        </div>
      </div>

      <!-- Two-column detail layout -->
      <div style="display:grid;grid-template-columns:1fr 320px;gap:var(--space-6);align-items:flex-start;">

        <!-- ── Left: full details ── -->
        <div>

          <!-- Location & Schedule -->
          <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-5);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="map-pin" style="width:17px;height:17px;color:var(--accent);"></i> Location &amp; Schedule
            </div>
            <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:var(--space-5);">
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Area / Locality</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= e($tender['location'] ?: '—') ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">City &amp; State</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= e($tender['city']) ?>, <?= e($tender['state']) ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Service Start Date</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= date('d M Y', strtotime($tender['start_date'])) ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Contract Duration</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= $tender['duration_months'] ?> month<?= $tender['duration_months'] > 1 ? 's' : '' ?></div>
              </div>
            </div>
            <div style="margin-top:var(--space-5);">
              <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-3);">Site Address</div>
              <div style="display:flex;align-items:center;gap:var(--space-3);background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-lg);padding:var(--space-3) var(--space-4);font-size:var(--text-sm);color:var(--gray-500);">
                <i data-lucide="lock" style="width:14px;height:14px;color:var(--primary);flex-shrink:0;"></i>
                Hidden until identity is revealed after deal closure &amp; payment.
              </div>
            </div>
          </div>

          <!-- Staffing Requirements -->
          <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-5);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="users" style="width:17px;height:17px;color:var(--accent);"></i> Staffing Requirements
            </div>
            <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:var(--space-5);margin-bottom:var(--space-5);">
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Guards Required</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= $tender['num_guards'] ?> Guard<?= $tender['num_guards'] > 1 ? 's' : '' ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Security Type</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);"><?= e($tender['security_type']) ?></div>
              </div>
            </div>
            <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-3);">Shift Type</div>
            <div style="display:flex;align-items:center;gap:var(--space-4);background:var(--gray-50);border:1px solid var(--gray-200);border-radius:var(--radius-lg);padding:var(--space-4) var(--space-5);">
              <div style="width:48px;height:48px;border-radius:var(--radius-lg);background:rgba(13,45,82,.08);color:var(--primary);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <i data-lucide="<?= $shiftIcon ?>" style="width:22px;height:22px;"></i>
              </div>
              <div>
                <strong style="display:block;color:var(--primary);margin-bottom:2px;"><?= $shiftLabel ?></strong>
                <span style="font-size:var(--text-sm);color:var(--gray-500);"><?= $shiftSub ?></span>
              </div>
            </div>
            <?php if ($tender['special_req']): ?>
            <div style="margin-top:var(--space-5);">
              <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-3);">Special Requirements</div>
              <div style="background:var(--gray-50);border-left:3px solid var(--accent);border-radius:0 var(--radius-lg) var(--radius-lg) 0;padding:var(--space-4) var(--space-5);font-size:var(--text-sm);color:var(--gray-700);line-height:1.7;">
                <?= nl2br(e($tender['special_req'])) ?>
              </div>
            </div>
            <?php else: ?>
            <p style="margin-top:var(--space-4);font-size:var(--text-sm);color:var(--gray-400);display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="info" style="width:14px;height:14px;"></i> No special requirements specified.
            </p>
            <?php endif; ?>
          </div>

          <!-- Budget Details -->
          <div class="panel" style="padding:var(--space-6);margin-bottom:var(--space-5);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="indian-rupee" style="width:17px;height:17px;color:var(--accent);"></i> Budget Details
            </div>
            <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:var(--space-5);">
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Budget Minimum</div>
                <div style="font-size:var(--text-xl);font-weight:800;color:var(--accent);font-family:var(--font-mono);">&#8377;<?= number_format((float)$tender['value_min']) ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Budget Maximum</div>
                <div style="font-size:var(--text-xl);font-weight:800;color:var(--accent);font-family:var(--font-mono);">&#8377;<?= number_format((float)$tender['value_max']) ?></div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Payment Basis</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);">Per Month</div>
              </div>
              <div>
                <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--gray-400);margin-bottom:var(--space-1);">Total Contract Value (Est.)</div>
                <div style="font-size:var(--text-base);font-weight:600;color:var(--gray-800);">&#8377;<?= number_format((float)$tender['value_max'] * $tender['duration_months']) ?></div>
              </div>
            </div>
            <div style="margin-top:var(--space-4);background:rgba(232,160,32,.07);border:1px solid rgba(232,160,32,.20);border-radius:var(--radius-lg);padding:var(--space-3) var(--space-4);font-size:var(--text-xs);color:#b45309;display:flex;align-items:flex-start;gap:var(--space-2);">
              <i data-lucide="lightbulb" style="width:14px;height:14px;flex-shrink:0;margin-top:1px;"></i>
              <span><strong>Tip:</strong> Submit a competitive quote within or slightly below this range to increase your chances of being shortlisted.</span>
            </div>
          </div>

          <!-- Anonymity guarantee -->
          <div class="panel" style="padding:var(--space-6);background:rgba(13,45,82,.02);border-color:rgba(13,45,82,.10);">
            <div style="font-size:var(--text-base);font-weight:700;color:var(--primary);margin-bottom:var(--space-5);display:flex;align-items:center;gap:var(--space-3);padding-bottom:var(--space-4);border-bottom:1px solid rgba(13,45,82,.08);">
              <i data-lucide="user-x" style="width:17px;height:17px;color:var(--accent);"></i> Anonymity Guarantee
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-5);">
              <div style="display:flex;gap:var(--space-3);">
                <i data-lucide="check-circle-2" style="width:16px;height:16px;color:var(--success);margin-top:2px;flex-shrink:0;"></i>
                <div>
                  <strong style="font-size:var(--text-sm);color:var(--primary);display:block;margin-bottom:2px;">You bid anonymously</strong>
                  <span style="font-size:var(--text-xs);color:var(--gray-500);">The client sees your bid as "<?php
                    $anonSelf = 'Agency #' . strtoupper(substr(bin2hex(pack('N', $uid * 9834)), 0, 4));
                    echo e($anonSelf);
                  ?>" — your agency name is never revealed.</span>
                </div>
              </div>
              <div style="display:flex;gap:var(--space-3);">
                <i data-lucide="check-circle-2" style="width:16px;height:16px;color:var(--success);margin-top:2px;flex-shrink:0;"></i>
                <div>
                  <strong style="font-size:var(--text-sm);color:var(--primary);display:block;margin-bottom:2px;">Client is anonymous too</strong>
                  <span style="font-size:var(--text-xs);color:var(--gray-500);">You only see "<?= e($tender['anon_client']) ?>". Real identity revealed only after deal close &amp; payment.</span>
                </div>
              </div>
              <div style="display:flex;gap:var(--space-3);">
                <i data-lucide="check-circle-2" style="width:16px;height:16px;color:var(--success);margin-top:2px;flex-shrink:0;"></i>
                <div>
                  <strong style="font-size:var(--text-sm);color:var(--primary);display:block;margin-bottom:2px;">Fair evaluation</strong>
                  <span style="font-size:var(--text-xs);color:var(--gray-500);">Bids are shortlisted on price and proposal quality — not relationships.</span>
                </div>
              </div>
              <div style="display:flex;gap:var(--space-3);">
                <i data-lucide="check-circle-2" style="width:16px;height:16px;color:var(--success);margin-top:2px;flex-shrink:0;"></i>
                <div>
                  <strong style="font-size:var(--text-sm);color:var(--primary);display:block;margin-bottom:2px;">Identity revealed on deal</strong>
                  <span style="font-size:var(--text-xs);color:var(--gray-500);">After both confirm &amp; pay commission, full contact details are exchanged simultaneously.</span>
                </div>
              </div>
            </div>
          </div>

        </div><!-- /left -->

        <!-- ── Right sidebar ── -->
        <div>

          <!-- Budget summary -->
          <div class="panel" style="padding:var(--space-5);margin-bottom:var(--space-4);text-align:center;">
            <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--gray-400);margin-bottom:var(--space-2);">Budget Range / Month</div>
            <div style="font-size:var(--text-2xl);font-weight:800;color:var(--accent);font-family:var(--font-mono);line-height:1.2;">
              &#8377;<?= number_format((float)$tender['value_min']) ?><br>
              <span style="font-size:var(--text-lg);opacity:.4;">—</span><br>
              &#8377;<?= number_format((float)$tender['value_max']) ?>
            </div>
            <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:var(--space-2);">
              <?= $tender['duration_months'] ?>-month contract &bull; <?= $tender['num_guards'] ?> guard<?= $tender['num_guards'] > 1 ? 's' : '' ?>
            </div>
          </div>

          <!-- Deadline -->
          <div class="panel" style="padding:var(--space-5);margin-bottom:var(--space-4);">
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--primary);margin-bottom:var(--space-4);display:flex;align-items:center;gap:var(--space-2);padding-bottom:var(--space-3);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="clock" style="width:15px;height:15px;color:var(--accent);"></i> Bid Deadline
            </div>
            <div style="text-align:center;margin-bottom:var(--space-4);">
              <?php if ($deadlineExpired): ?>
              <div style="font-size:var(--text-2xl);font-weight:800;color:var(--danger);">Deadline Passed</div>
              <?php else: ?>
              <div style="font-size:var(--text-4xl);font-weight:800;line-height:1;margin-bottom:var(--space-1);color:<?= $daysLeft <= 3 ? 'var(--danger)' : ($daysLeft <= 7 ? '#d97706' : 'var(--success)') ?>;">
                <?= $daysLeft ?>
              </div>
              <div style="font-size:var(--text-sm);color:var(--gray-500);">day<?= $daysLeft !== 1 ? 's' : '' ?> remaining</div>
              <?php endif; ?>
              <div style="font-size:var(--text-xs);color:var(--gray-400);margin-top:2px;display:flex;align-items:center;justify-content:center;gap:var(--space-1);">
                <i data-lucide="calendar" style="width:12px;height:12px;"></i>
                <?= date('d M Y', strtotime($tender['deadline'])) ?>
              </div>
            </div>
            <div>
              <div style="display:flex;justify-content:space-between;font-size:var(--text-xs);color:var(--gray-400);margin-bottom:var(--space-2);">
                <span>Posted</span><span>Deadline</span>
              </div>
              <div style="background:var(--gray-100);border-radius:var(--radius-full);height:6px;overflow:hidden;">
                <div style="height:100%;border-radius:var(--radius-full);background:<?= $deadlinePct >= 80 ? 'var(--danger)' : ($deadlinePct >= 50 ? '#d97706' : 'var(--secondary)') ?>;width:<?= $deadlinePct ?>%;transition:width .3s;"></div>
              </div>
            </div>
          </div>

          <!-- Bid action / status -->
          <div class="panel" style="padding:var(--space-5);">
            <div style="font-size:var(--text-sm);font-weight:700;color:var(--primary);margin-bottom:var(--space-4);display:flex;align-items:center;gap:var(--space-2);padding-bottom:var(--space-3);border-bottom:1px solid var(--gray-100);">
              <i data-lucide="gavel" style="width:15px;height:15px;color:var(--accent);"></i> Your Bid
            </div>

            <?php if ($tender['my_bid_id']): ?>
            <!-- Already bid -->
            <div style="border-radius:var(--radius-lg);padding:var(--space-5);margin-bottom:var(--space-4);text-align:center;border:2px solid var(--success);background:var(--success-light);">
              <i data-lucide="check-circle-2" style="width:32px;height:32px;color:var(--success);margin-bottom:var(--space-2);"></i>
              <strong style="display:block;font-size:var(--text-base);color:var(--primary);margin-bottom:var(--space-1);">Bid Submitted</strong>
              <span style="font-size:var(--text-sm);color:var(--gray-500);">&#8377;<?= number_format((float)$tender['my_quoted_price']) ?> / month</span>
            </div>
            <div style="display:flex;align-items:center;justify-content:center;gap:var(--space-2);margin-bottom:var(--space-4);">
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
            <?php if (!$deadlineExpired): ?>
            <a href="submit_bid.php?tender_id=<?= $tenderId ?>&edit=1" class="btn btn-outline" style="width:100%;justify-content:center;display:flex;align-items:center;gap:var(--space-2);">
              <i data-lucide="pencil" style="width:14px;height:14px;"></i> Edit My Bid
            </a>
            <?php endif; ?>

            <?php elseif ($deadlineExpired): ?>
            <div style="text-align:center;padding:var(--space-5) 0;color:var(--gray-400);">
              <i data-lucide="clock" style="width:36px;height:36px;opacity:.3;display:block;margin:0 auto var(--space-3);"></i>
              <p style="font-size:var(--text-sm);">The bid deadline has passed for this tender.</p>
            </div>

            <?php elseif (!checkBidLimit($uid)): ?>
            <div style="text-align:center;padding:var(--space-4) 0;color:var(--gray-400);margin-bottom:var(--space-4);">
              <i data-lucide="ban" style="width:28px;height:28px;color:var(--danger);display:block;margin:0 auto var(--space-2);opacity:.7;"></i>
              <p style="font-size:var(--text-sm);">Monthly bid limit reached.</p>
            </div>
            <a href="<?= APP_URL ?>/upgrade.php" class="btn" style="width:100%;justify-content:center;display:flex;align-items:center;gap:var(--space-2);background:var(--accent);color:var(--primary);font-weight:700;">
              <i data-lucide="crown" style="width:15px;height:15px;"></i> Upgrade to Bid
            </a>

            <?php else: ?>
            <a href="submit_bid.php?tender_id=<?= $tenderId ?>" class="btn" style="width:100%;justify-content:center;display:flex;align-items:center;gap:var(--space-2);padding:14px 24px;font-size:var(--text-base);margin-bottom:var(--space-3);background:var(--accent);color:var(--primary);font-weight:700;">
              <i data-lucide="gavel" style="width:17px;height:17px;"></i> Submit Your Bid
            </a>
            <p style="text-align:center;font-size:var(--text-xs);color:var(--gray-400);">
              You can edit your bid anytime before the deadline.
            </p>
            <?php endif; ?>

            <div style="background:rgba(13,45,82,.04);border:1px solid rgba(13,45,82,.10);border-radius:var(--radius-lg);padding:var(--space-4);font-size:var(--text-xs);color:var(--gray-500);line-height:1.65;display:flex;gap:var(--space-3);align-items:flex-start;margin-top:var(--space-4);">
              <i data-lucide="user-x" style="width:14px;height:14px;color:var(--primary);flex-shrink:0;margin-top:1px;"></i>
              Your agency identity is hidden from the client until both parties confirm the deal and pay the platform commission.
            </div>
          </div>

        </div><!-- /sidebar -->
      </div><!-- /detail layout -->

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<style>
@media (max-width: 1024px) {
  div[style*="grid-template-columns:1fr 320px"] { grid-template-columns: 1fr !important; }
}
@media (max-width: 768px) {
  div[style*="grid-template-columns:repeat(2,1fr)"] { grid-template-columns: 1fr !important; }
}
</style>
</body>
</html>
