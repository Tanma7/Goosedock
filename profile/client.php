<?php
/**
 * Client Profile
 * URL: /profile/client.php?id=<16-char public_id>
 * Visibility: RESTRICTED — only visible to agencies with an accepted/closed deal with this client.
 * Admins always see. Clients see their own profile.
 */
declare(strict_types=1);
require_once __DIR__ . '/_shared.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

$pid = trim((string)($_GET['id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9.]{10,25}$/', $pid)) {
    http_response_code(400);
    die('Invalid profile ID.');
}

$db = getDB();
// Defensive — terms_accepted / digital_signature columns added in migration 007 (e-sign consent).
// Probe at runtime so older DBs don't break the SELECT.
$hasConsentCols = false;
try {
    $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='terms_accepted'");
    $st->execute(); $hasConsentCols = (bool)$st->fetchColumn();
} catch (Throwable $e) { $hasConsentCols = false; }
$consentSelect = $hasConsentCols
    ? ", u.terms_accepted, u.terms_accepted_at, u.terms_accepted_ip, u.digital_signature"
    : ", NULL AS terms_accepted, NULL AS terms_accepted_at, NULL AS terms_accepted_ip, NULL AS digital_signature";

$stmt = $db->prepare(
    "SELECT u.id, u.public_id, u.name, u.email, u.phone, u.role, u.status, u.plan_type, u.verified, u.created_at $consentSelect,
            c.company_name, c.contact_person, c.gst_no, c.address, c.doc_path
     FROM users u
     LEFT JOIN clients c ON c.user_id = u.id
     WHERE u.public_id = ? AND u.role = 'client'"
);
$stmt->execute([$pid]);
$client = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$client) {
    http_response_code(404);
    die('Client profile not found.');
}

// Access control
$viewerUid  = currentUserId();
$viewerRole = $_SESSION['user']['role'] ?? '';
$isSelf     = $viewerUid === (int)$client['id'];
$isAdmin    = $viewerRole === 'admin';
$hasDeal    = false;

// ── Admin: send-notification handler ─────────────────────────────────────────
$flashMsg = ''; $flashKind = '';
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_notification') {
    if (!hash_equals((string)($_SESSION[CSRF_TOKEN_NAME] ?? ''), (string)($_POST[CSRF_TOKEN_NAME] ?? ''))) {
        $flashMsg = 'Invalid security token. Please refresh and try again.'; $flashKind = 'err';
    } else {
        $title    = trim($_POST['notif_title']    ?? '');
        $message  = trim($_POST['notif_message']  ?? '');
        $sendMail = !empty($_POST['notif_send_email']);
        $linkUrl  = trim($_POST['notif_link']     ?? '') ?: null;
        if ($message === '' || strlen($message) < 3) {
            $flashMsg = 'Notification message is required (min 3 characters).'; $flashKind = 'err';
        } elseif (strlen($message) > 1000) {
            $flashMsg = 'Notification message is too long (max 1000 chars).'; $flashKind = 'err';
        } else {
            try {
                $combined = $title ? ($title . "\n\n" . $message) : $message;
                $db->prepare("INSERT INTO notifications (user_id, message, type, link, created_at) VALUES (?, ?, 'admin_message', ?, NOW())")
                   ->execute([(int)$client['id'], $combined, $linkUrl]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,notes,ip_address) VALUES (?,'send_notification','user',?,?,?)")
                   ->execute([currentUserId(), (int)$client['id'], substr($combined, 0, 500), $_SERVER['REMOTE_ADDR'] ?? '']);
                if ($sendMail && !empty($client['email'])) {
                    $emailBody =
                        "<p style='margin:0 0 8px;font-size:18px;font-weight:800;color:#2c6a54'>Hi " . e($client['name']) . ",</p>" .
                        ($title ? "<p style='margin:0 0 14px;font-size:16px;font-weight:800;color:#1a1414'>" . e($title) . "</p>" : '') .
                        "<div style='font-size:15px;line-height:1.65;color:#1a1414'>" . nl2br(e($message)) . "</div>" .
                        ($linkUrl ? emailButton($linkUrl, 'Open Link', 'green') : '') .
                        "<p style='margin:22px 0 0;font-size:13px;color:rgba(26,20,20,.6)'>This is a personal message from the GooseDock admin team. Reply to this email if you need to follow up.</p>";
                    @sendMail($client['email'], $title ?: 'Message from GooseDock', $emailBody);
                }
                $flashMsg = 'Notification sent successfully' . ($sendMail ? ' (in-app + email)' : ' (in-app only)') . '.'; $flashKind = 'ok';
            } catch (Throwable $e) {
                $flashMsg = 'Failed to send: ' . $e->getMessage(); $flashKind = 'err';
            }
        }
    }
}

$hasRevealedDeal = false;
if (!$isSelf && !$isAdmin && $viewerRole === 'agency' && $viewerUid) {
    $d = $db->prepare(
        "SELECT 1 FROM accepted_deals
         WHERE client_id = ? AND agency_id = ? LIMIT 1"
    );
    $d->execute([$client['id'], $viewerUid]);
    $hasDeal = (bool)$d->fetchColumn();

    // Stricter check: deal must be REVEALED (both commissions paid) before contact info unlocks
    $dr = $db->prepare(
        "SELECT 1 FROM accepted_deals
         WHERE client_id = ? AND agency_id = ? AND revealed_at IS NOT NULL LIMIT 1"
    );
    $dr->execute([$client['id'], $viewerUid]);
    $hasRevealedDeal = (bool)$dr->fetchColumn();
}

$canSee        = $isSelf || $isAdmin || $hasDeal;
$canSeeContact = $isSelf || $isAdmin || $hasRevealedDeal;  // gates phone/email/full PII

profileHeader($client['company_name'] ?: $client['name']);
?>

<div class="gp-hero">
  <?= renderPidBadge($client['public_id']) ?>
  <div class="gp-eyebrow">Client · <?= $client['plan_type'] === 'premium' ? 'Premium Account' : 'Normal Plan' ?></div>
  <h1 class="gp-name">
    <?= $canSee ? e($client['company_name'] ?: $client['name']) : 'Client #' . substr($client['public_id'], 0, 6) ?>
  </h1>
  <div class="gp-meta">
    <span><i data-lucide="calendar"></i> On platform since <?= date('M Y', strtotime($client['created_at'])) ?></span>
    <?php if ($client['verified']): ?><span class="gp-chip"><i data-lucide="badge-check"></i> Verified</span><?php endif; ?>
  </div>
</div>

<?php if (!$canSee): ?>
<div class="gp-panel">
  <div class="gp-locked">
    <i data-lucide="lock"></i>
    <div class="gp-locked-title">This profile is private</div>
    <p class="gp-locked-sub">Client identity is only revealed to the agency after a bid is accepted and the deal is approved. The platform protects client privacy until both parties commit.</p>
  </div>
</div>
<?php else: ?>
<?php if ($flashMsg): ?>
<div style="margin-bottom:16px;padding:12px 16px;border-radius:10px;font-size:.88rem;font-weight:700;<?= $flashKind === 'ok' ? 'background:rgba(44,106,84,.1);color:#2c6a54;border:1px solid rgba(44,106,84,.3)' : 'background:rgba(192,101,74,.1);color:#c0654a;border:1px solid rgba(192,101,74,.3)' ?>">
  <?= e($flashMsg) ?>
</div>
<?php endif; ?>

<div class="gp-grid">
  <div>
    <div class="gp-panel">
      <div class="gp-panel-head"><i data-lucide="building-2"></i> Company Details</div>
      <dl class="gp-kv">
        <dt>Company</dt><dd><?= e($client['company_name'] ?: '—') ?></dd>
        <dt>Contact Person</dt><dd><?= e($client['contact_person'] ?: $client['name']) ?></dd>
        <dt>GST Number</dt><dd><?= e($client['gst_no'] ?: '—') ?></dd>
        <dt>Address</dt><dd><?= nl2br(e($client['address'] ?: '—')) ?></dd>
      </dl>
    </div>

    <?php /* Full account info — visible to admin / self / agency-with-revealed-deal.
            Internal-only fields (Terms IP, digital signature) stay admin/self only. */ ?>
    <?php if ($canSeeContact): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head">
        <i data-lucide="user-check"></i> Account Information
        <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.45);letter-spacing:.4px;text-transform:none">
          <?= ($isAdmin || $isSelf) ? 'Visible to admin & owner' : 'Unlocked — deal revealed' ?>
        </span>
      </div>
      <dl class="gp-kv">
        <dt>Full Name</dt><dd><?= e($client['name']) ?></dd>
        <dt>Email</dt><dd><a href="mailto:<?= e($client['email']) ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($client['email']) ?></a></dd>
        <dt>Phone</dt><dd>
          <?php if (!empty($client['phone'])): ?>
            <a href="tel:<?= e($client['phone']) ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($client['phone']) ?></a>
            &nbsp; <a href="https://wa.me/<?= e(preg_replace('/\D/','',$client['phone'])) ?>" target="_blank" rel="noopener" style="color:#25d366;font-weight:700;text-decoration:none;font-size:.78rem">📱 WhatsApp</a>
          <?php else: ?>—<?php endif; ?>
        </dd>
        <?php if ($isAdmin || $isSelf): ?>
          <dt>User ID</dt><dd>#<?= (int)$client['id'] ?></dd>
          <dt>Role</dt><dd><span style="display:inline-flex;padding:2px 9px;background:rgba(44,106,84,.1);color:#2c6a54;font-weight:800;font-size:.7rem;letter-spacing:.6px;text-transform:uppercase;border-radius:999px"><?= e($client['role']) ?></span></dd>
          <dt>Plan</dt><dd><?= $client['plan_type'] === 'premium' ? '<span style="color:#c0654a;font-weight:800">★ Premium</span>' : 'Normal' ?></dd>
          <dt>Status</dt><dd><span style="display:inline-flex;padding:2px 9px;background:<?= $client['status']==='active'?'rgba(44,106,84,.1)':'rgba(192,101,74,.1)' ?>;color:<?= $client['status']==='active'?'#2c6a54':'#c0654a' ?>;font-weight:800;font-size:.7rem;letter-spacing:.6px;text-transform:uppercase;border-radius:999px"><?= e(ucfirst($client['status'])) ?></span></dd>
          <dt>Verified</dt><dd><?= $client['verified'] ? '<span style="color:#2c6a54;font-weight:700">✓ Verified</span>' : '<span style="color:#c0654a;font-weight:700">⏳ Pending</span>' ?></dd>
          <dt>Joined</dt><dd><?= date('d M Y · h:i A', strtotime($client['created_at'])) ?></dd>
          <?php if (!empty($client['terms_accepted'])): ?>
            <dt>Terms Accepted</dt><dd>✓ <?= !empty($client['terms_accepted_at']) ? date('d M Y · h:i A', strtotime($client['terms_accepted_at'])) : 'Yes' ?><?php if (!empty($client['terms_accepted_ip'])): ?> <span style="font-family:'Inter',monospace;font-size:.74rem;color:rgba(26,20,20,.5)">(IP: <?= e($client['terms_accepted_ip']) ?>)</span><?php endif; ?></dd>
          <?php endif; ?>
          <?php if (!empty($client['digital_signature'])): ?>
            <dt>Digital Signature</dt><dd style="font-family:'Caveat',cursive;font-size:1.4rem;color:#2c6a54"><?= e($client['digital_signature']) ?></dd>
          <?php endif; ?>
        <?php endif; ?>
      </dl>
    </div>
    <?php elseif ($canSee): ?>
    <?php /* Agency views client BEFORE deal-reveal — show locked placeholder */ ?>
    <div class="gp-panel" style="margin-top:18px;background:linear-gradient(135deg,#FFFEFA 0%,rgba(192,101,74,.05) 100%);border-left:4px solid #c0654a">
      <div class="gp-panel-head" style="color:#c0654a"><i data-lucide="lock"></i> Contact Hidden</div>
      <p style="margin:0;font-size:.86rem;line-height:1.6;color:rgba(26,20,20,.7)">
        <strong style="color:#1a1414">Client contact details are private</strong> until both commission payments are confirmed and the deal is revealed.
      </p>
      <p style="margin:10px 0 0;font-size:.78rem;color:rgba(26,20,20,.55);line-height:1.5">
        <i data-lucide="shield-check" style="width:13px;height:13px;color:#2c6a54;vertical-align:-2px"></i>
        Phone, email & full account info unlock automatically post-reveal.
      </p>
    </div>
    <?php endif; ?>

    <?php /* Documents — privacy-sensitive, shown ONLY to admin & self */ ?>
    <?php if (($isAdmin || $isSelf) && !empty($client['doc_path'])):
      $docPath = $client['doc_path'];
      $docUrl  = uploadUrl($docPath);
      $docExt  = strtolower(pathinfo($docPath, PATHINFO_EXTENSION));
      $isImage = in_array($docExt, ['jpg','jpeg','png','gif','webp']);
    ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="file-check-2"></i> Verification Documents <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.45);letter-spacing:.4px;text-transform:none">Visible to admin & owner only</span></div>
      <div style="display:flex;align-items:center;gap:14px;padding:14px 16px;background:rgba(44,106,84,.05);border:1px solid rgba(44,106,84,.18);border-radius:10px">
        <div style="width:44px;height:44px;background:#2c6a54;color:#fff;display:flex;align-items:center;justify-content:center;border-radius:10px;flex-shrink:0;box-shadow:0 4px 10px rgba(44,106,84,.25)">
          <?= $isImage ? '🖼️' : '<i data-lucide="file-text" style="width:20px;height:20px"></i>' ?>
        </div>
        <div style="flex:1;min-width:0">
          <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#2c6a54;margin-bottom:2px">Address Proof</div>
          <div style="font-size:.84rem;color:rgba(26,20,20,.7);font-family:'Inter',monospace;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e(basename($docPath)) ?></div>
        </div>
        <a href="<?= e($docUrl) ?>" target="_blank" rel="noopener"
           style="display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:#2c6a54;color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;text-decoration:none;border-radius:8px;box-shadow:0 4px 10px rgba(44,106,84,.25);transition:all .2s;flex-shrink:0"
           onmouseover="this.style.background='#1f5742'" onmouseout="this.style.background='#2c6a54'">
          View
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" style="width:12px;height:12px"><path d="M7 17 17 7M7 7h10v10"/></svg>
        </a>
      </div>
    </div>
    <?php elseif (($isAdmin || $isSelf) && empty($client['doc_path'])): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="file-question"></i> Verification Documents</div>
      <p style="margin:0;font-size:.86rem;color:rgba(26,20,20,.55);line-height:1.6">No address proof was uploaded during registration. <?= $isAdmin ? '' : 'You can upload one from your profile settings.' ?></p>
    </div>
    <?php endif; ?>
  </div>
  <div>
    <div class="gp-panel">
      <div class="gp-panel-head"><i data-lucide="info"></i> Public Info</div>
      <dl class="gp-kv">
        <dt>Public ID</dt><dd style="font-family:'Inter',monospace;letter-spacing:.5px"><?= e(formatPublicId($client['public_id'])) ?></dd>
        <dt>Joined</dt><dd><?= date('d M Y', strtotime($client['created_at'])) ?></dd>
        <dt>Plan</dt><dd><?= $client['plan_type'] === 'premium' ? '★ Premium' : 'Normal' ?></dd>
      </dl>
    </div>

    <?php /* Admin-only: send a custom notification (in-app + optional email) ─────── */ ?>
    <?php if ($isAdmin): ?>
    <div class="gp-panel" style="margin-top:18px;background:linear-gradient(135deg,#FFFEFA 0%,#FFF4ED 100%);border-color:rgba(192,101,74,.28)">
      <div class="gp-panel-head" style="color:#c0654a"><i data-lucide="send"></i> Send Notification <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.45);letter-spacing:.4px;text-transform:none">Admin only</span></div>
      <p style="margin:0 0 14px;font-size:.86rem;color:rgba(26,20,20,.65);line-height:1.55">Drop a personal message to <strong><?= e($client['name']) ?></strong>. Appears in their notifications bell instantly. Optionally also email it.</p>
      <form method="POST" action="" style="display:flex;flex-direction:column;gap:10px">
        <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= e($_SESSION[CSRF_TOKEN_NAME] ?? csrfToken()) ?>">
        <input type="hidden" name="action" value="send_notification">
        <div>
          <label style="display:block;font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#2c6a54;margin-bottom:5px">Title <span style="color:rgba(26,20,20,.4);font-weight:600;letter-spacing:.4px;text-transform:none">(optional)</span></label>
          <input type="text" name="notif_title" maxlength="120" placeholder="e.g. Action required on your tender"
                 style="width:100%;padding:10px 12px;font-size:.88rem;font-family:'Inter',sans-serif;border:1px solid rgba(44,106,84,.25);border-radius:8px;background:#fff;color:#1a1414;box-sizing:border-box;outline:none;transition:border-color .18s"
                 onfocus="this.style.borderColor='#2c6a54'" onblur="this.style.borderColor='rgba(44,106,84,.25)'">
        </div>
        <div>
          <label style="display:block;font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#2c6a54;margin-bottom:5px">Message <span style="color:#c0654a">*</span></label>
          <textarea name="notif_message" required minlength="3" maxlength="1000" rows="5" placeholder="Write your message to the user&hellip;"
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
          Also send via email to <strong style="color:#2c6a54;margin-left:2px"><?= e($client['email']) ?></strong>
        </label>
        <button type="submit" class="gp-send-notif-btn">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" style="width:13px;height:13px"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg>
          Send Notification
        </button>
        <style>
          /* Scoped, high-specificity overrides — defends against generic .gp-panel button rules */
          .gp-panel form button.gp-send-notif-btn{
            display:inline-flex !important;
            align-items:center !important;
            justify-content:center !important;
            gap:8px !important;
            padding:13px 20px !important;
            background:#2c6a54 !important;
            background-image:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%) !important;
            color:#FAF9F5 !important;
            font-family:'Plus Jakarta Sans',sans-serif !important;
            font-size:.78rem !important;
            font-weight:800 !important;
            letter-spacing:.8px !important;
            text-transform:uppercase !important;
            text-decoration:none !important;
            border:0 !important;
            border-radius:10px !important;
            box-shadow:0 4px 12px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.18) !important;
            cursor:pointer !important;
            opacity:1 !important;
            transition:transform .18s, box-shadow .18s, background .18s !important;
          }
          .gp-panel form button.gp-send-notif-btn:hover{
            transform:translateY(-1px) !important;
            box-shadow:0 8px 18px rgba(44,106,84,.42),inset 0 1px 0 rgba(255,255,255,.2) !important;
            background-image:linear-gradient(180deg,#358066 0%,#2c6a54 100%) !important;
          }
          .gp-panel form button.gp-send-notif-btn:active{
            transform:translateY(0) !important;
          }
          .gp-panel form button.gp-send-notif-btn svg{stroke:#FAF9F5 !important}
        </style>
      </form>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php profileFooter(); ?>
