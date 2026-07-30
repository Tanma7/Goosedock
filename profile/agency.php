<?php
/**
 * Public Agency Profile
 * URL: /profile/agency.php?id=<public_id>  OR  ?id=PIN...  (agency_pin)
 * Visibility: PUBLIC — anyone can view.
 */
declare(strict_types=1);
require_once __DIR__ . '/_shared.php';
require_once __DIR__ . '/../config/agency_profile.php';
require_once __DIR__ . '/../config/agency_scorecard.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/public_ids.php';

$pid = trim((string)($_GET['id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9.]{10,25}$/', $pid)) { http_response_code(400); die('Invalid profile ID.'); }

$db = getDB();

// Accept both public_id and agency_pin as the ?id= parameter
if (isValidAgencyPin($pid)) {
    $stmt   = $db->prepare("SELECT id FROM users WHERE agency_pin = ? AND role = 'agency' AND status = 'active'");
} else {
    $stmt   = $db->prepare("SELECT id FROM users WHERE public_id = ? AND role = 'agency' AND status = 'active'");
}
$stmt->execute([strtoupper($pid)]);
$userId = (int)$stmt->fetchColumn();
if (!$userId) { http_response_code(404); die('Agency profile not found.'); }

$profile = agencyFullProfile($userId);
if (!$profile) { http_response_code(404); die('Agency profile not found.'); }

// Aggregate stats
$s = $db->prepare("SELECT
    (SELECT COUNT(*) FROM bids WHERE agency_id = ?) AS total_bids,
    (SELECT COUNT(*) FROM bids WHERE agency_id = ? AND status='accepted') AS wins,
    (SELECT COUNT(*) FROM accepted_deals WHERE agency_id = ?) AS deals");
$s->execute([$userId, $userId, $userId]);
$st = $s->fetch(PDO::FETCH_ASSOC) ?: [];

// Conversion rate (bids → wins)
$totalBids = (int)($st['total_bids'] ?? 0);
$wins      = (int)($st['wins'] ?? 0);
$winRate   = $totalBids > 0 ? round(($wins / $totalBids) * 100) : 0;

// Rating system removed — agencies are no longer rated/reviewed by clients on this platform.

$services       = array_filter(array_map('trim', explode(',', (string)($profile['services_offered'] ?? ''))));
$specs          = array_filter(array_map('trim', explode(',', (string)($profile['specializations'] ?? ''))));
$coverage       = array_filter(array_map('trim', explode(',', (string)($profile['coverage_areas'] ?? ''))));
$certs          = array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', (string)($profile['certifications'] ?? ''))));

$displayName = $profile['agency_name'] ?: $profile['name'];
$agencyPin   = $profile['agency_pin'] ?? '';

/* ── Reveal gate ────────────────────────────────────────────────────────────
 * Show full identity ONLY if the visitor is an admin OR has a revealed deal
 * with this agency. Otherwise blur the name everywhere.
 * ─────────────────────────────────────────────────────────────────────────── */
$canReveal = false;
if (function_exists('isLoggedIn') && isLoggedIn()) {
    $viewerId   = currentUserId();
    $viewerRole = currentRole();
    if ($viewerRole === 'admin' || $viewerId === $userId) {
        $canReveal = true;
    } elseif ($viewerRole === 'client') {
        $chk = $db->prepare("SELECT 1 FROM accepted_deals WHERE agency_id = ? AND client_id = ? AND revealed_at IS NOT NULL LIMIT 1");
        $chk->execute([$userId, $viewerId]);
        $canReveal = (bool)$chk->fetchColumn();
    }
}

// Admin / self detection (used to show Account Info + Send Notification panels)
$viewerUid  = currentUserId();
$viewerRole = currentRole();
$isAdmin    = $viewerRole === 'admin';
$isSelf     = $viewerUid === (int)$userId;

// Public-facing anonymity — only admin/self see the real name + contact on this profile page.
// Even revealed-deal clients view the contact in their deal detail page, not here.
$showRealIdentity = ($isAdmin || $isSelf);
$anonHandle       = 'Agency #' . strtoupper(substr(dechex($userId * 9834), 0, 4));

$titleForChrome = $showRealIdentity ? $displayName : $anonHandle;

// ── Admin: send-notification handler ─────────────────────────────────────────
$flashMsg = ''; $flashKind = '';
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_notification') {
    if (!hash_equals((string)($_SESSION[CSRF_TOKEN_NAME] ?? ''), (string)($_POST[CSRF_TOKEN_NAME] ?? ''))) {
        $flashMsg = 'Invalid security token. Please refresh and try again.'; $flashKind = 'err';
    } else {
        $title    = trim($_POST['notif_title']    ?? '');
        $message  = trim($_POST['notif_message']  ?? '');
        $sendMl   = !empty($_POST['notif_send_email']);
        $linkUrl  = trim($_POST['notif_link']     ?? '') ?: null;
        if ($message === '' || strlen($message) < 3) {
            $flashMsg = 'Notification message is required (min 3 characters).'; $flashKind = 'err';
        } elseif (strlen($message) > 1000) {
            $flashMsg = 'Notification message is too long (max 1000 chars).'; $flashKind = 'err';
        } else {
            try {
                $combined = $title ? ($title . "\n\n" . $message) : $message;
                $db->prepare("INSERT INTO notifications (user_id, message, type, link, created_at) VALUES (?, ?, 'admin_message', ?, NOW())")
                   ->execute([(int)$userId, $combined, $linkUrl]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,notes,ip_address) VALUES (?,'send_notification','user',?,?,?)")
                   ->execute([currentUserId(), (int)$userId, substr($combined, 0, 500), $_SERVER['REMOTE_ADDR'] ?? '']);
                if ($sendMl && !empty($profile['email'])) {
                    $emailBody =
                        "<p style='margin:0 0 8px;font-size:18px;font-weight:800;color:#2c6a54'>Hi " . e($profile['name'] ?: $displayName) . ",</p>" .
                        ($title ? "<p style='margin:0 0 14px;font-size:16px;font-weight:800;color:#1a1414'>" . e($title) . "</p>" : '') .
                        "<div style='font-size:15px;line-height:1.65;color:#1a1414'>" . nl2br(e($message)) . "</div>" .
                        ($linkUrl ? emailButton($linkUrl, 'Open Link', 'green') : '') .
                        "<p style='margin:22px 0 0;font-size:13px;color:rgba(26,20,20,.6)'>This is a personal message from the GooseDock admin team. Reply to this email if you need to follow up.</p>";
                    @sendMail($profile['email'], $title ?: 'Message from GooseDock', $emailBody);
                }
                $flashMsg = 'Notification sent successfully' . ($sendMl ? ' (in-app + email)' : ' (in-app only)') . '.'; $flashKind = 'ok';
            } catch (Throwable $e) {
                $flashMsg = 'Failed to send: ' . $e->getMessage(); $flashKind = 'err';
            }
        }
    }
}

// ── Super Admin: Replace PSARA licence ───────────────────────────────────────
// ONLY the super admin (role 'admin') may replace it — NOT the owning agency
// ($isSelf) and NOT managers. Server-side enforced regardless of the UI.
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'replace_psara') {
    if (!hash_equals((string)($_SESSION[CSRF_TOKEN_NAME] ?? ''), (string)($_POST[CSRF_TOKEN_NAME] ?? ''))) {
        $flashMsg = 'Invalid security token. Please refresh and try again.'; $flashKind = 'err';
    } elseif (empty($_FILES['psara_doc']['tmp_name']) || !is_uploaded_file($_FILES['psara_doc']['tmp_name'])) {
        $flashMsg = 'Please choose a PSARA document to upload.'; $flashKind = 'err';
    } else {
        $ext  = strtolower(pathinfo((string)$_FILES['psara_doc']['name'], PATHINFO_EXTENSION));
        $size = (int)($_FILES['psara_doc']['size'] ?? 0);
        if (!in_array($ext, UPLOAD_ALLOWED, true)) {
            $flashMsg = 'Invalid file type. Allowed: ' . strtoupper(implode(', ', UPLOAD_ALLOWED)) . '.'; $flashKind = 'err';
        } elseif ($size <= 0 || $size > UPLOAD_MAX_MB * 1024 * 1024) {
            $flashMsg = 'File too large (max ' . UPLOAD_MAX_MB . ' MB).'; $flashKind = 'err';
        } else {
            $oldPath = (string)($profile['psara_doc_path'] ?? '');
            $destDir = __DIR__ . '/../uploads/agency/' . (int)$userId;
            if (!is_dir($destDir)) @mkdir($destDir, 0777, true);
            $name    = 'psara_' . time() . '.' . $ext;
            $relPath = 'uploads/agency/' . (int)$userId . '/' . $name;
            if (move_uploaded_file($_FILES['psara_doc']['tmp_name'], $destDir . '/' . $name)) {
                $db->prepare("UPDATE agencies SET psara_doc_path=? WHERE user_id=?")->execute([$relPath, (int)$userId]);
                // Best-effort delete of the previous file (only inside /uploads, not the new one).
                if ($oldPath !== '' && $oldPath !== $relPath) {
                    $oldAbs = realpath(__DIR__ . '/../' . ltrim($oldPath, '/'));
                    if ($oldAbs === false) $oldAbs = realpath(__DIR__ . '/../uploads/' . preg_replace('#^uploads/#', '', ltrim($oldPath, '/')));
                    $upAbs = realpath(__DIR__ . '/../uploads');
                    if ($oldAbs !== false && $upAbs !== false && str_starts_with($oldAbs, $upAbs . DIRECTORY_SEPARATOR) && is_file($oldAbs)) @unlink($oldAbs);
                }
                try {
                    $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'replace_psara','user',?,?)")
                       ->execute([currentUserId(), (int)$userId, $_SERVER['REMOTE_ADDR'] ?? '']);
                } catch (Throwable $e) { /* audit table optional */ }
                $profile['psara_doc_path'] = $relPath; // reflect immediately in this render
                $flashMsg = 'PSARA License replaced successfully.'; $flashKind = 'ok';
            } else {
                $flashMsg = 'Upload failed. Please try again.'; $flashKind = 'err';
            }
        }
    }
}

profileHeader($titleForChrome);
?>

<?php if ($flashMsg): ?>
<div style="margin-bottom:16px;padding:12px 16px;border-radius:10px;font-size:.88rem;font-weight:700;<?= $flashKind === 'ok' ? 'background:rgba(44,106,84,.1);color:#2c6a54;border:1px solid rgba(44,106,84,.3)' : 'background:rgba(192,101,74,.1);color:#c0654a;border:1px solid rgba(192,101,74,.3)' ?>">
  <?= e($flashMsg) ?>
</div>
<?php endif; ?>

<?php if (!empty($profile['cover_path'])): ?>
<div style="height:220px;margin-bottom:-40px;background:#000 url('<?= APP_URL ?>/<?= e($profile['cover_path']) ?>') center/cover no-repeat;position:relative;box-shadow:0 6px 20px rgba(44,106,84,.1)">
  <div style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,0) 40%,rgba(0,0,0,.4) 100%)"></div>
</div>
<?php endif; ?>

<div class="gp-hero" style="position:relative;<?= !empty($profile['cover_path']) ? 'margin-top:0' : '' ?>">
  <?= renderPidBadge($profile['public_id']) ?>
  <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap">
    <?php if ($showRealIdentity && !empty($profile['logo_path'])): ?>
      <img src="<?= APP_URL ?>/<?= e($profile['logo_path']) ?>" alt="Logo" style="width:84px;height:84px;object-fit:cover;border:2px solid #fff;box-shadow:0 6px 16px rgba(44,106,84,.15);background:#fff;flex-shrink:0">
    <?php elseif ($showRealIdentity): ?>
      <div style="width:84px;height:84px;background:linear-gradient(135deg,#2c6a54,#2c6a54);display:flex;align-items:center;justify-content:center;color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:2rem;flex-shrink:0;box-shadow:0 6px 16px rgba(44,106,84,.2)">
        <?= e(strtoupper(substr($displayName, 0, 1))) ?>
      </div>
    <?php else: ?>
      <div style="width:84px;height:84px;background:linear-gradient(135deg,#2c6a54,#1f5742);display:flex;align-items:center;justify-content:center;color:#FFD79E;flex-shrink:0;box-shadow:0 6px 16px rgba(44,106,84,.2);filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.2))" title="Identity hidden until deal closure">
        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
          <path d="M9 12l2 2 4-4"/>
        </svg>
      </div>
    <?php endif; ?>
    <div style="flex:1;min-width:220px">
      <div class="gp-eyebrow">Security Agency · <?= $profile['plan_type'] === 'premium' ? 'Premium Member' : 'Verified Partner' ?></div>
      <h1 class="gp-name" style="margin-bottom:4px" <?= $showRealIdentity ? '' : 'title="Real identity hidden — revealed inside your deal detail page after closure"' ?>><?= e($showRealIdentity ? $displayName : $anonHandle) ?></h1>
      <?php if ($agencyPin): ?>
      <div style="display:flex;align-items:center;gap:8px;margin:6px 0 8px;flex-wrap:wrap;">
        <?= agencyPinBadgeAssets() ?>
        <?= agencyPinBadge($agencyPin) ?>
        <span style="font-family:'Inter',sans-serif;font-size:.7rem;color:rgba(26,20,20,.45);">Use this ID when contacting support</span>
      </div>
      <?php endif; ?>
      <?php if (!empty($profile['tagline'])): ?>
        <p style="color:rgba(26,20,20,.7);font-size:.95rem;margin:0 0 10px;font-style:italic"><?= e($profile['tagline']) ?></p>
      <?php endif; ?>
      <div class="gp-meta">
        <?php if ($profile['city']): ?><span><i data-lucide="map-pin"></i> <?= e($profile['city']) ?><?= $profile['state'] ? ', ' . e($profile['state']) : '' ?></span><?php endif; ?>
        <?php if ($profile['founded_year']): ?><span><i data-lucide="calendar"></i> Est. <?= (int)$profile['founded_year'] ?></span><?php endif; ?>
        <?php if ($profile['employee_count']): ?><span><i data-lucide="users"></i> <?= (int)$profile['employee_count'] ?> strong</span><?php endif; ?>
        <?php if ($profile['verified']): ?><span class="gp-chip"><i data-lucide="badge-check"></i> Verified</span><?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Stats -->
<div class="gp-stats" style="margin-bottom:22px">
  <div class="gp-stat"><strong><?= $totalBids ?></strong><span>Bids Placed</span></div>
  <div class="gp-stat"><strong><?= $wins ?></strong><span>Bids Won</span></div>
  <div class="gp-stat" style="border-left-color:#c0654a"><strong style="color:#c0654a"><?= $winRate ?>%</strong><span>Win Rate</span></div>
  <div class="gp-stat"><strong><?= (int)($st['deals'] ?? 0) ?></strong><span>Deals Closed</span></div>
  <?php if ($profile['founded_year']): ?>
    <div class="gp-stat"><strong><?= max(0, (int)date('Y') - (int)$profile['founded_year']) ?>+</strong><span>Years Active</span></div>
  <?php endif; ?>
</div>

<?php $score = agencyScorecard($profile); ?>

<div class="gp-grid">
  <div>
    <!-- ── GooseDock Score (replaces the old rating system) ── -->
    <div class="gp-panel" style="background:linear-gradient(135deg,#FFFEFA 0%,<?= e($score['tier']['bg']) ?> 100%);border-color:<?= e($score['tier']['color']) ?>33;border-left:4px solid <?= e($score['tier']['color']) ?>">
      <div class="gp-panel-head" style="color:<?= e($score['tier']['color']) ?>">
        <i data-lucide="shield-check"></i> GooseDock Score
        <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.45);letter-spacing:.4px;text-transform:none">Out of 100 · Auto-calculated from declared profile</span>
      </div>
      <div style="display:grid;grid-template-columns:auto 1fr;gap:24px;align-items:center;margin-bottom:18px">
        <!-- Big circular score -->
        <div style="position:relative;width:120px;height:120px;flex-shrink:0">
          <svg viewBox="0 0 120 120" style="width:120px;height:120px;transform:rotate(-90deg)">
            <circle cx="60" cy="60" r="52" fill="none" stroke="rgba(26,20,20,.08)" stroke-width="10"/>
            <circle cx="60" cy="60" r="52" fill="none" stroke="<?= e($score['tier']['color']) ?>" stroke-width="10" stroke-linecap="round"
                    stroke-dasharray="<?= round(2 * M_PI * 52, 2) ?>"
                    stroke-dashoffset="<?= round(2 * M_PI * 52 * (1 - $score['pct']/100), 2) ?>"/>
          </svg>
          <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center">
            <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:2.2rem;font-weight:900;color:<?= e($score['tier']['color']) ?>;line-height:1"><?= (int)$score['total'] ?></div>
            <div style="font-size:.62rem;font-weight:700;color:rgba(26,20,20,.55);letter-spacing:.6px;text-transform:uppercase">/ 100</div>
          </div>
        </div>
        <div>
          <div style="display:inline-flex;align-items:center;gap:6px;padding:5px 12px;background:<?= e($score['tier']['color']) ?>;color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;border-radius:999px;box-shadow:0 4px 10px <?= e($score['tier']['color']) ?>33;margin-bottom:8px">
            <?= e($score['tier']['icon']) ?> <?= e($score['tier']['label']) ?>
          </div>
          <p style="margin:0;font-size:.88rem;line-height:1.55;color:rgba(26,20,20,.75)"><?= e($score['tier']['blurb']) ?></p>
        </div>
      </div>
      <!-- Breakdown grid -->
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;padding-top:14px;border-top:1px solid rgba(44,106,84,.1)">
        <?php foreach ($score['breakdown'] as $b): ?>
        <div style="display:flex;align-items:center;gap:10px;padding:10px 12px;background:<?= $b['filled'] ? 'rgba(44,106,84,.06)' : 'rgba(26,20,20,.03)' ?>;border:1px solid <?= $b['filled'] ? 'rgba(44,106,84,.15)' : 'rgba(26,20,20,.06)' ?>;border-radius:8px">
          <div style="width:30px;height:30px;flex-shrink:0;display:flex;align-items:center;justify-content:center;background:<?= $b['filled'] ? '#2c6a54' : 'rgba(26,20,20,.12)' ?>;color:<?= $b['filled'] ? '#FAF9F5' : 'rgba(26,20,20,.5)' ?>;border-radius:8px">
            <i data-lucide="<?= e($b['icon']) ?>" style="width:14px;height:14px"></i>
          </div>
          <div style="flex:1;min-width:0">
            <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;color:#1a1414;letter-spacing:.2px;line-height:1.1;margin-bottom:2px"><?= e($b['label']) ?></div>
            <div style="font-size:.7rem;color:rgba(26,20,20,.55);font-weight:600;line-height:1.3"><?= e($b['detail']) ?></div>
          </div>
          <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:900;color:<?= $b['filled'] ? '#2c6a54' : 'rgba(26,20,20,.32)' ?>;flex-shrink:0;letter-spacing:-.2px">
            <?= (int)$b['value'] ?><span style="font-size:.62rem;color:rgba(26,20,20,.4);font-weight:600">/<?= (int)$b['max'] ?></span>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <p style="margin:14px 0 0;padding:10px 12px;background:rgba(192,101,74,.06);border-left:3px solid #c0654a;border-radius:6px;font-size:.78rem;line-height:1.5;color:rgba(26,20,20,.7)">
        <strong style="color:#c0654a">⚠ Verification:</strong> All declared details may be verified by the client before final tender award. Misrepresentation may lead to disqualification.
      </p>
    </div>

    <?php if (!empty($profile['bio'])): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="file-text"></i> About</div>
      <p style="line-height:1.75;margin:0;font-size:.92rem;color:#1a1414"><?= nl2br(e($profile['bio'])) ?></p>
    </div>
    <?php endif; ?>

    <?php if ($services): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="shield"></i> Services Offered</div>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach ($services as $sv): ?>
          <span class="gp-chip" style="background:rgba(44,106,84,.06);border-color:rgba(44,106,84,.2);color:#2c6a54"><?= e($sv) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($specs): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="target"></i> Specializations</div>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach ($specs as $sp): ?>
          <span class="gp-chip"><?= e($sp) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($profile['achievements'])): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="trophy"></i> Achievements & Track Record</div>
      <p style="line-height:1.7;margin:0;font-size:.9rem;color:#1a1414"><?= nl2br(e($profile['achievements'])) ?></p>
    </div>
    <?php endif; ?>

    <?php if (!empty($profile['gallery'])): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="images"></i> Portfolio</div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px">
        <?php foreach ($profile['gallery'] as $g): ?>
          <a href="<?= APP_URL ?>/<?= e($g['image_path']) ?>" target="_blank" style="aspect-ratio:1;overflow:hidden;display:block;border:1px solid rgba(0,0,0,.08);transition:transform .2s" onmouseover="this.style.transform='scale(1.03)'" onmouseout="this.style.transform='scale(1)'">
            <img src="<?= APP_URL ?>/<?= e($g['image_path']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;display:block">
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <?php /* Share Profile panel removed per product spec. */ ?>

    <?php /* Account Info — admin & self only. Pulls phone/email/etc. straight from users table. */ ?>
    <?php if ($isAdmin || $isSelf): ?>
    <div class="gp-panel">
      <div class="gp-panel-head"><i data-lucide="user-check"></i> Account Information <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.45);letter-spacing:.4px;text-transform:none">Admin & owner only</span></div>
      <dl class="gp-kv">
        <dt>Owner Name</dt><dd><?= e($profile['name'] ?? '—') ?></dd>
        <dt>Email</dt><dd><a href="mailto:<?= e($profile['email'] ?? '') ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($profile['email'] ?? '—') ?></a></dd>
        <dt>Phone</dt><dd>
          <?php if (!empty($profile['phone'])): ?>
            <a href="tel:<?= e($profile['phone']) ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($profile['phone']) ?></a>
            &nbsp; <a href="https://wa.me/<?= e(preg_replace('/\D/','',$profile['phone'])) ?>" target="_blank" rel="noopener" style="color:#25d366;font-weight:700;text-decoration:none;font-size:.78rem">📱 WhatsApp</a>
          <?php else: ?>—<?php endif; ?>
        </dd>
        <dt>User ID</dt><dd>#<?= (int)$userId ?></dd>
        <dt>Verified</dt><dd><?= !empty($profile['verified']) ? '<span style="color:#2c6a54;font-weight:700">✓ Verified</span>' : '<span style="color:#c0654a;font-weight:700">⏳ Pending</span>' ?></dd>
        <dt>Joined</dt><dd><?= date('d M Y · h:i A', strtotime($profile['created_at'])) ?></dd>
      </dl>
    </div>
    <?php endif; ?>

    <?php /* Send Notification — admin only */ ?>
    <?php if ($isAdmin): ?>
    <div class="gp-panel" style="margin-top:18px;background:linear-gradient(135deg,#FFFEFA 0%,#FFF4ED 100%);border-color:rgba(192,101,74,.28)">
      <div class="gp-panel-head" style="color:#c0654a"><i data-lucide="send"></i> Send Notification <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.45);letter-spacing:.4px;text-transform:none">Admin only</span></div>
      <p style="margin:0 0 14px;font-size:.86rem;color:rgba(26,20,20,.65);line-height:1.55">Drop a personal message to <strong><?= e($displayName) ?></strong>. Appears in their notifications bell instantly. Optionally also email it.</p>
      <form method="POST" action="" style="display:flex;flex-direction:column;gap:10px">
        <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= e($_SESSION[CSRF_TOKEN_NAME] ?? csrfToken()) ?>">
        <input type="hidden" name="action" value="send_notification">
        <div>
          <label style="display:block;font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#2c6a54;margin-bottom:5px">Title <span style="color:rgba(26,20,20,.4);font-weight:600;letter-spacing:.4px;text-transform:none">(optional)</span></label>
          <input type="text" name="notif_title" maxlength="120" placeholder="e.g. Tender update — please respond"
                 style="width:100%;padding:10px 12px;font-size:.88rem;font-family:'Inter',sans-serif;border:1px solid rgba(44,106,84,.25);border-radius:8px;background:#fff;color:#1a1414;box-sizing:border-box;outline:none;transition:border-color .18s"
                 onfocus="this.style.borderColor='#2c6a54'" onblur="this.style.borderColor='rgba(44,106,84,.25)'">
        </div>
        <div>
          <label style="display:block;font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#2c6a54;margin-bottom:5px">Message <span style="color:#c0654a">*</span></label>
          <textarea name="notif_message" required minlength="3" maxlength="1000" rows="5" placeholder="Write your message to the agency&hellip;"
                    style="width:100%;padding:10px 12px;font-size:.88rem;font-family:'Inter',sans-serif;border:1px solid rgba(44,106,84,.25);border-radius:8px;background:#fff;color:#1a1414;box-sizing:border-box;outline:none;resize:vertical;transition:border-color .18s;line-height:1.55"
                    onfocus="this.style.borderColor='#2c6a54'" onblur="this.style.borderColor='rgba(44,106,84,.25)'"></textarea>
        </div>
        <div>
          <label style="display:block;font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#2c6a54;margin-bottom:5px">Optional Link</label>
          <input type="url" name="notif_link" placeholder="https://goosedock.com/&hellip;"
                 style="width:100%;padding:10px 12px;font-size:.84rem;font-family:'Inter',monospace;border:1px solid rgba(44,106,84,.25);border-radius:8px;background:#fff;color:#1a1414;box-sizing:border-box;outline:none;transition:border-color .18s"
                 onfocus="this.style.borderColor='#2c6a54'" onblur="this.style.borderColor='rgba(44,106,84,.25)'">
        </div>
        <label style="display:flex;align-items:center;gap:10px;padding:8px 12px;background:rgba(44,106,84,.05);border:1px solid rgba(44,106,84,.18);border-radius:8px;font-size:.82rem;color:#1a1414;cursor:pointer;font-weight:600">
          <input type="checkbox" name="notif_send_email" value="1" checked style="width:16px;height:16px;accent-color:#2c6a54;cursor:pointer">
          Also send via email to <strong style="color:#2c6a54;margin-left:2px"><?= e($profile['email'] ?? '—') ?></strong>
        </label>
        <button type="submit" class="gp-send-notif-btn">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" style="width:13px;height:13px"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg>
          Send Notification
        </button>
      </form>
      <style>
        .gp-panel form button.gp-send-notif-btn{
          display:inline-flex !important; align-items:center !important; justify-content:center !important;
          gap:8px !important; padding:13px 20px !important;
          background:#2c6a54 !important;
          background-image:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%) !important;
          color:#FAF9F5 !important;
          font-family:'Plus Jakarta Sans',sans-serif !important;
          font-size:.78rem !important; font-weight:800 !important;
          letter-spacing:.8px !important; text-transform:uppercase !important;
          text-decoration:none !important; border:0 !important; border-radius:10px !important;
          box-shadow:0 4px 12px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.18) !important;
          cursor:pointer !important; opacity:1 !important;
          transition:transform .18s, box-shadow .18s, background .18s !important;
        }
        .gp-panel form button.gp-send-notif-btn:hover{
          transform:translateY(-1px) !important;
          box-shadow:0 8px 18px rgba(44,106,84,.42),inset 0 1px 0 rgba(255,255,255,.2) !important;
          background-image:linear-gradient(180deg,#358066 0%,#2c6a54 100%) !important;
        }
        .gp-panel form button.gp-send-notif-btn svg{stroke:#FAF9F5 !important}
      </style>
    </div>
    <?php endif; ?>

    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="info"></i> Credentials</div>
      <dl class="gp-kv">
        <?php if (!empty($profile['license_no'])): ?><dt>PSARA Number</dt><dd><?= e($profile['license_no']) ?></dd><?php endif; ?>
        <?php if (!empty($profile['psara_expiry'])): ?>
            <?php
              $_pExp    = $profile['psara_expiry'];
              $_pTs     = strtotime($_pExp);
              $_pToday  = strtotime(date('Y-m-d'));
              $_pDays   = (int)ceil(($_pTs - $_pToday) / 86400);
              $_pExpired  = $_pTs < $_pToday;
              $_pExpiring = !$_pExpired && $_pDays <= 30;
            ?>
            <dt>PSARA Expiry</dt>
            <dd><?= date('d M Y', $_pTs) ?></dd>
            <dt>PSARA Status</dt>
            <dd>
                <?php if ($_pExpired): ?>
                    <span style="display:inline-flex;align-items:center;gap:5px;color:#dc2626;font-weight:800">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        Expired
                    </span>
                    <div style="font-size:.72rem;color:rgba(220,38,38,.7);margin-top:3px">
                        License expired <?= abs($_pDays) ?> day<?= abs($_pDays) !== 1 ? 's' : '' ?> ago
                    </div>
                <?php elseif ($_pExpiring): ?>
                    <span style="display:inline-flex;align-items:center;gap:5px;color:#d97706;font-weight:800">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        Expiring Soon
                    </span>
                    <div style="font-size:.72rem;color:rgba(217,119,6,.8);margin-top:3px">
                        Expires in <?= $_pDays ?> day<?= $_pDays !== 1 ? 's' : '' ?>
                    </div>
                <?php else: ?>
                    <span style="display:inline-flex;align-items:center;gap:5px;color:#2c6a54;font-weight:700">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                        Valid
                    </span>
                <?php endif; ?>
            </dd>
        <?php elseif (!empty($profile['psara_doc_path'])): ?>
            <dt>PSARA Status</dt><dd><span style="color:#2c6a54;font-weight:700">Uploaded</span></dd>
        <?php endif; ?>
        <?php
          $_hasPsara     = !empty($profile['psara_doc_path']);
          // Cache-buster (&v=) tied to the stored filename so a REPLACED licence
          // shows the new image immediately instead of a browser-cached old one.
          $_psaraVer     = $_hasPsara ? substr(md5((string)$profile['psara_doc_path']), 0, 10) : '';
          $_psaraPreview = APP_URL . '/api/serve_doc.php?t=psara&uid=' . $userId . ($_psaraVer ? '&v=' . $_psaraVer : '');   // auth-guarded
          $_psaraExt     = $_hasPsara ? strtolower(pathinfo((string)$profile['psara_doc_path'], PATHINFO_EXTENSION)) : '';
          $_psaraIsImg   = in_array($_psaraExt, ['jpg','jpeg','png','webp','gif'], true);
          $_psaraName    = 'PSARA-License.' . ($_psaraExt ?: 'pdf');
        ?>
        <?php if ($_hasPsara && ($isAdmin || $isSelf)): ?>
            <dt>PSARA License</dt>
            <dd>
              <div style="display:flex;align-items:center;gap:11px;padding:10px 12px;background:#fff;border:1px solid rgba(44,106,84,.2);border-left:3px solid #2c6a54">
                <div style="width:46px;height:46px;flex-shrink:0;border:1px solid rgba(26,20,20,.12);background:#f6faf8;display:flex;align-items:center;justify-content:center;overflow:hidden;color:#c0654a">
                  <?php if ($_psaraIsImg): ?>
                    <img src="<?= e($_psaraPreview) ?>" alt="PSARA preview" style="width:100%;height:100%;object-fit:cover">
                  <?php else: ?>
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                  <?php endif; ?>
                </div>
                <div style="min-width:0">
                  <div style="font-weight:700;color:#1a1414;font-size:.86rem;word-break:break-all"><?= e($_psaraName) ?></div>
                  <div style="font-size:.72rem;color:rgba(26,20,20,.55);margin-top:1px"><?= $_psaraIsImg ? 'Image' : 'PDF' ?> · <?= strtoupper($_psaraExt ?: 'PDF') ?></div>
                  <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap">
                    <a href="<?= e($_psaraPreview) ?>" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:5px;padding:5px 11px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.3);color:#2c6a54;font-weight:800;font-size:.68rem;letter-spacing:.4px;text-transform:uppercase;text-decoration:none"><i data-lucide="eye" style="width:12px;height:12px"></i> Preview</a>
                    <a href="<?= e($_psaraPreview . '&dl=1') ?>" style="display:inline-flex;align-items:center;gap:5px;padding:5px 11px;background:rgba(109,40,217,.06);border:1px solid rgba(109,40,217,.28);color:#6d28d9;font-weight:800;font-size:.68rem;letter-spacing:.4px;text-transform:uppercase;text-decoration:none"><i data-lucide="download" style="width:12px;height:12px"></i> Download</a>
                    <?php if ($isAdmin): ?>
                    <button type="button" onclick="var f=document.getElementById('psaraReplaceForm');f.style.display=f.style.display==='none'?'block':'none';" style="display:inline-flex;align-items:center;gap:5px;padding:5px 11px;background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.35);color:#c0654a;font-weight:800;font-size:.68rem;letter-spacing:.4px;text-transform:uppercase;cursor:pointer"><i data-lucide="refresh-cw" style="width:12px;height:12px"></i> Replace License</button>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </dd>
        <?php endif; ?>
        <?php // ── Super Admin only: replace / upload the PSARA licence right here ──
              if ($isAdmin): ?>
            <?php if (!$_hasPsara): ?><dt>PSARA License</dt><dd><span style="color:#c0654a;font-weight:700">No document on file</span></dd><?php endif; ?>
            <dt><?= $_hasPsara ? 'Replace License' : 'Upload License' ?></dt>
            <dd>
              <?php if (!$_hasPsara): ?>
              <button type="button" onclick="var f=document.getElementById('psaraReplaceForm');f.style.display=f.style.display==='none'?'block':'none';" style="display:inline-flex;align-items:center;gap:6px;padding:7px 13px;background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.35);color:#c0654a;font-weight:800;font-size:.72rem;letter-spacing:.4px;text-transform:uppercase;cursor:pointer;border-radius:6px"><i data-lucide="upload" style="width:13px;height:13px"></i> Upload PSARA License</button>
              <?php endif; ?>
              <div id="psaraReplaceForm" style="display:none;margin-top:10px">
                <form method="POST" action="<?= e($_SERVER['REQUEST_URI']) ?>" enctype="multipart/form-data" id="psaraUploadForm" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0">
                  <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= e($_SESSION[CSRF_TOKEN_NAME] ?? csrfToken()) ?>">
                  <input type="hidden" name="action" value="replace_psara">
                  <input type="file" name="psara_doc" id="psaraFileInput" accept="<?= UPLOAD_ACCEPT ?>" required
                         onchange="if(this.files&&this.files[0]){document.getElementById('psaraUploadBtn').innerHTML='&#8635; Uploading…';document.getElementById('psaraUploadForm').submit();}"
                         style="font-size:.78rem;max-width:230px">
                  <button type="submit" id="psaraUploadBtn" style="display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FAF9F5;border:none;border-radius:6px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;cursor:pointer">
                    <i data-lucide="upload" style="width:13px;height:13px"></i> <?= $_hasPsara ? 'Replace' : 'Upload' ?>
                  </button>
                </form>
                <div style="font-size:.68rem;color:rgba(26,20,20,.5);margin-top:4px">Pick a file — it uploads automatically · <?= strtoupper(implode(', ', UPLOAD_ALLOWED)) ?> · max <?= UPLOAD_MAX_MB ?> MB</div>
              </div>
            </dd>
        <?php endif; ?>
        <?php if (!empty($profile['gst_no'])): ?><dt>GST Number</dt><dd><?= e($profile['gst_no']) ?></dd><?php endif; ?>
        <?php if (!empty($profile['insurance_info'])): ?><dt>Insurance</dt><dd><?= e($profile['insurance_info']) ?></dd><?php endif; ?>
        <dt>Verification Status</dt><dd><?= !empty($profile['verified']) ? '<span style="color:#2c6a54;font-weight:700">✓ Verified</span>' : '<span style="color:#c0654a;font-weight:700">⏳ Pending</span>' ?></dd>
        <dt>Member Since</dt><dd><?= date('M Y', strtotime($profile['created_at'])) ?></dd>
        <dt>Plan</dt><dd><?= $profile['plan_type'] === 'premium' ? '★ Premium' : 'Normal' ?></dd>
      </dl>
    </div>

    <?php if ($certs): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="award"></i> Certifications</div>
      <ul style="margin:0;padding:0 0 0 18px;font-size:.86rem;line-height:1.8;color:#1a1414">
        <?php foreach ($certs as $c): ?><li><?= e($c) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <?php if ($coverage): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="globe-2"></i> Coverage</div>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($coverage as $cov): ?>
          <span class="gp-chip" style="background:rgba(0,0,0,.04);border-color:rgba(0,0,0,.12);color:#1a1414"><?= e($cov) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php /* CONTACT PANEL — Hidden on public profile.
         Visible ONLY when admin or owner-self. Revealed-deal clients see contact inside their
         deal detail page, not on the public profile. */ ?>
    <?php if ($showRealIdentity && (!empty($profile['contact_email']) || !empty($profile['contact_phone']) || !empty($profile['whatsapp']) || !empty($profile['website']))): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="phone"></i> Contact</div>
      <dl class="gp-kv">
        <?php if (!empty($profile['contact_phone'])): ?><dt>Phone</dt><dd><a href="tel:<?= e($profile['contact_phone']) ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($profile['contact_phone']) ?></a></dd><?php endif; ?>
        <?php if (!empty($profile['contact_email'])): ?><dt>Email</dt><dd><a href="mailto:<?= e($profile['contact_email']) ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($profile['contact_email']) ?></a></dd><?php endif; ?>
        <?php if (!empty($profile['whatsapp'])): ?><dt>WhatsApp</dt><dd><a href="https://wa.me/<?= e(preg_replace('/\D/','',$profile['whatsapp'])) ?>" target="_blank" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($profile['whatsapp']) ?></a></dd><?php endif; ?>
        <?php if (!empty($profile['website'])): ?><dt>Website</dt><dd><a href="<?= e($profile['website']) ?>" target="_blank" rel="noopener" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e(parse_url($profile['website'], PHP_URL_HOST) ?: $profile['website']) ?> ↗</a></dd><?php endif; ?>
      </dl>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php profileFooter(); ?>
