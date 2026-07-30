<?php
/**
 * GooseDock Admin — Client Notification Management
 * Send custom messages (Alert / Warning / Normal) to one or all clients.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin');

$db = getDB();

/* ─────────────────────────────────────────────────────────────────────
   POST handlers
   ───────────────────────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = trim($_POST['action'] ?? '');

    /* ── Create / Save Draft ──────────────────────────────────────── */
    if ($action === 'create' || $action === 'draft') {
        $title    = trim($_POST['title']   ?? '');
        $message  = trim($_POST['message'] ?? '');
        $msgType  = in_array($_POST['msg_type'] ?? '', ['success','information','warning','alert','normal'])
                    ? $_POST['msg_type'] : 'information';
        $isPopup  = !empty($_POST['is_popup'])  ? 1 : 0;
        $isPinned = !empty($_POST['is_pinned']) ? 1 : 0;
        $status   = ($action === 'draft') ? 'draft' : 'sent';

        $schedRaw  = trim($_POST['scheduled_at'] ?? '');
        $schedDate = null;
        if ($schedRaw && $action !== 'draft') {
            $dt = \DateTime::createFromFormat('Y-m-d\TH:i', $schedRaw);
            if ($dt) { $schedDate = $dt->format('Y-m-d H:i:s'); }
        }

        if ($title && $message) {
            $stmtN = $db->prepare(
                "INSERT INTO admin_notifications
                    (title, message, msg_type, is_popup, is_pinned, status, scheduled_at, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmtN->execute([
                $title, $message, $msgType, $isPopup, $isPinned,
                $status, $schedDate, currentUserId()
            ]);
            $notifId = (int)$db->lastInsertId();

            /* Recipients */
            $recipType = $_POST['recipient_type'] ?? 'all_clients';
            if ($recipType === 'all_clients') {
                $db->prepare(
                    "INSERT IGNORE INTO admin_notification_recipients (notification_id, client_id)
                     SELECT ?, id FROM users WHERE role='client' AND status='active'"
                )->execute([$notifId]);
            } elseif ($recipType === 'all_agencies') {
                $db->prepare(
                    "INSERT IGNORE INTO admin_notification_recipients (notification_id, client_id)
                     SELECT ?, id FROM users WHERE role='agency' AND status='active'"
                )->execute([$notifId]);
            } elseif ($recipType === 'all') {
                $db->prepare(
                    "INSERT IGNORE INTO admin_notification_recipients (notification_id, client_id)
                     SELECT ?, id FROM users WHERE role IN ('client','agency') AND status='active'"
                )->execute([$notifId]);
            } elseif ($recipType === 'premium') {
                $db->prepare(
                    "INSERT IGNORE INTO admin_notification_recipients (notification_id, client_id)
                     SELECT ?, id FROM users WHERE plan_type='premium' AND status='active'"
                )->execute([$notifId]);
            } elseif ($recipType === 'expired') {
                $db->prepare(
                    "INSERT IGNORE INTO admin_notification_recipients (notification_id, client_id)
                     SELECT ?, id FROM users WHERE plan_type='normal' AND role='client' AND status='active'"
                )->execute([$notifId]);
            } elseif ($recipType === 'specific') {
                $ids = array_filter(array_map('intval', (array)($_POST['user_ids'] ?? [])));
                if ($ids) {
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $db->prepare(
                        "INSERT IGNORE INTO admin_notification_recipients (notification_id, client_id)
                         SELECT ?, id FROM users WHERE id IN ($ph)"
                    )->execute(array_merge([$notifId], array_values($ids)));
                }
            }

            $cnt = (int)$db->query(
                "SELECT COUNT(*) FROM admin_notification_recipients WHERE notification_id = $notifId"
            )->fetchColumn();

            setFlash('success', $action === 'draft'
                ? "Draft saved ({$cnt} recipient(s) queued)."
                : "Notification sent to {$cnt} client(s).");
        } else {
            setFlash('error', 'Title and message are required.');
        }
        redirect('admin/client_notifications.php');
    }

    /* ── Delete ───────────────────────────────────────────────────── */
    if ($action === 'delete') {
        $id = (int)($_POST['notif_id'] ?? 0);
        if ($id > 0) {
            $db->prepare("DELETE FROM admin_notifications WHERE id = ?")->execute([$id]);
            setFlash('success', 'Notification deleted.');
        }
        redirect('admin/client_notifications.php');
    }

    /* ── Resend ───────────────────────────────────────────────────── */
    if ($action === 'resend') {
        $id = (int)($_POST['notif_id'] ?? 0);
        if ($id > 0) {
            $db->prepare(
                "UPDATE admin_notification_recipients
                 SET is_read=0, is_dismissed=0, read_at=NULL WHERE notification_id=?"
            )->execute([$id]);
            $db->prepare(
                "UPDATE admin_notifications SET status='sent', scheduled_at=NULL WHERE id=?"
            )->execute([$id]);
            setFlash('success', 'Notification resent — all recipients will see it again.');
        }
        redirect('admin/client_notifications.php');
    }
}

/* ─────────────────────────────────────────────────────────────────────
   Data
   ───────────────────────────────────────────────────────────────────── */
$flash = getFlash();

$clients = $db->query(
    "SELECT u.id, u.name, COALESCE(c.company_name,'') AS company
     FROM users u
     LEFT JOIN clients c ON c.user_id = u.id
     WHERE u.role='client' AND u.status='active'
     ORDER BY u.name ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$agencies = $db->query(
    "SELECT u.id, u.name, COALESCE(a.agency_name,'') AS company
     FROM users u
     LEFT JOIN agencies a ON a.user_id = u.id
     WHERE u.role='agency' AND u.status='active'
     ORDER BY u.name ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$clientTotal = count($clients);

/* ── Detail view ─────────────────────────────────────────────────── */
$viewId    = (int)($_GET['view'] ?? 0);
$viewNotif = null; $viewRecips = [];
if ($viewId > 0) {
    $s = $db->prepare(
        "SELECT n.*, u.name AS admin_name
         FROM admin_notifications n JOIN users u ON u.id=n.created_by
         WHERE n.id=?"
    );
    $s->execute([$viewId]);
    $viewNotif = $s->fetch(PDO::FETCH_ASSOC);

    if ($viewNotif) {
        $sr = $db->prepare(
            "SELECT u.name, COALESCE(c.company_name, a.agency_name,'') AS company, u.email, u.role,
                    r.is_read, r.is_dismissed, r.read_at
             FROM admin_notification_recipients r
             JOIN users u ON u.id=r.client_id
             LEFT JOIN clients c ON c.user_id=u.id AND u.role='client'
             LEFT JOIN agencies a ON a.user_id=u.id AND u.role='agency'
             WHERE r.notification_id=?
             ORDER BY r.is_read ASC, u.name ASC"
        );
        $sr->execute([$viewId]);
        $viewRecips = $sr->fetchAll(PDO::FETCH_ASSOC);
    }
}

/* ── Notification list filters ───────────────────────────────────── */
$q       = trim((string)($_GET['q']      ?? ''));
$typeF   = trim((string)($_GET['type']   ?? ''));
$statusF = trim((string)($_GET['status'] ?? ''));

$where = ['1=1']; $params = [];
if ($q) {
    $where[] = "(n.title LIKE ? OR n.message LIKE ?)";
    $params[] = "%$q%"; $params[] = "%$q%";
}
if ($typeF && in_array($typeF, ['normal','warning','alert','success','information'])) { $where[] = "n.msg_type=?"; $params[] = $typeF; }
if ($statusF && in_array($statusF, ['sent','draft']))             { $where[] = "n.status=?";   $params[] = $statusF; }

$whereStr = implode(' AND ', $where);
$stmtList = $db->prepare(
    "SELECT n.id, n.title, n.message, n.msg_type, n.is_popup, n.is_pinned,
            n.status, n.scheduled_at, n.created_at, u.name AS admin_name,
            COUNT(r.id) AS total_recip,
            COALESCE(SUM(r.is_read),0) AS read_count
     FROM admin_notifications n
     LEFT JOIN admin_notification_recipients r ON r.notification_id=n.id
     JOIN users u ON u.id=n.created_by
     WHERE $whereStr
     GROUP BY n.id
     ORDER BY n.created_at DESC
     LIMIT 200"
);
$stmtList->execute($params);
$notifications = $stmtList->fetchAll(PDO::FETCH_ASSOC);

$counts = $db->query(
    "SELECT COUNT(*) AS total,
            SUM(status='sent')  AS sent,
            SUM(status='draft') AS draft
     FROM admin_notifications"
)->fetch(PDO::FETCH_ASSOC);

$anyFilter = $q || $typeF || $statusF;
$activeNav = 'client_notifications';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Client Notifications — Admin · GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<?php require_once __DIR__ . '/includes/directory_css.php'; ?>
<style>
/* ── Notification Management Styles ───────────────────────────── */
.cn-grid { display:grid; grid-template-columns:480px 1fr; gap:24px; align-items:start; margin-bottom:28px; }
@media(max-width:1100px){ .cn-grid { grid-template-columns:1fr; } }

.cn-card { background:#fff; border:1px solid rgba(0,0,0,.08); border-left:3px solid #2c6a54; box-shadow:0 6px 18px rgba(44,106,84,.05); }
.cn-card-hdr { display:flex; align-items:center; gap:12px; padding:14px 18px; border-bottom:1px solid rgba(0,0,0,.07); background:linear-gradient(180deg,#FAF9F5 0%,#fff 100%); }
.cn-card-ico { width:34px; height:34px; background:linear-gradient(135deg,#2c6a54,#1f5742); border-radius:8px; display:flex; align-items:center; justify-content:center; color:#FFD79E; flex-shrink:0; }
.cn-card-ico i { width:16px; height:16px; }
.cn-card-ttl { font-family:'Plus Jakarta Sans',sans-serif; font-size:.84rem; font-weight:900; color:#1a1414; margin:0; }
.cn-card-sub { font-size:.7rem; color:rgba(26,20,20,.5); font-weight:500; margin-top:1px; }
.cn-card-body { padding:20px 18px; }

/* Form fields */
.cn-field { margin-bottom:16px; }
.cn-field:last-child { margin-bottom:0; }
.cn-label { display:block; font-family:'Plus Jakarta Sans',sans-serif; font-size:.66rem; font-weight:800; letter-spacing:.9px; text-transform:uppercase; color:rgba(26,20,20,.55); margin-bottom:6px; }
.cn-input,.cn-textarea { width:100%; padding:9px 12px; border:1px solid rgba(26,20,20,.15); background:#FAF9F5; font-family:'Inter',sans-serif; font-size:.85rem; color:#1a1414; outline:none; transition:border-color .14s,box-shadow .14s; box-sizing:border-box; border-radius:0; }
.cn-input:focus,.cn-textarea:focus { border-color:#2c6a54; box-shadow:0 0 0 2px rgba(44,106,84,.1); background:#fff; }
.cn-textarea { resize:vertical; min-height:108px; font-family:'Inter',sans-serif; }
.cn-hint { font-size:.68rem; color:rgba(26,20,20,.4); margin-top:4px; font-weight:500; }

/* Message type cards */
.cn-type-row { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; }
.cn-type-card { position:relative; }
.cn-type-card input[type=radio] { position:absolute; opacity:0; pointer-events:none; }
.cn-type-lbl { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:7px; padding:13px 8px; border:2px solid rgba(26,20,20,.1); background:#FAF9F5; cursor:pointer; transition:all .18s; text-align:center; }
.cn-type-lbl:hover { border-color:rgba(44,106,84,.3); background:#fff; }
.cn-type-ico { width:30px; height:30px; border-radius:8px; display:flex; align-items:center; justify-content:center; background:rgba(26,20,20,.08); color:rgba(26,20,20,.4); transition:all .18s; }
.cn-type-ico i { width:15px; height:15px; }
.cn-type-name { font-family:'Plus Jakarta Sans',sans-serif; font-size:.66rem; font-weight:800; letter-spacing:.6px; text-transform:uppercase; color:rgba(26,20,20,.55); }
.cn-type-desc { font-size:.6rem; color:rgba(26,20,20,.4); font-weight:500; }
/* Selected states */
.cn-type-card.sel-success .cn-type-lbl  { border-color:#10B981; background:rgba(16,185,129,.07); }
.cn-type-card.sel-success .cn-type-ico  { background:linear-gradient(135deg,#10B981,#059669); color:#D1FAE5; }
.cn-type-card.sel-success .cn-type-name { color:#10B981; }
.cn-type-card.sel-information .cn-type-lbl  { border-color:#3B82F6; background:rgba(59,130,246,.07); }
.cn-type-card.sel-information .cn-type-ico  { background:linear-gradient(135deg,#3B82F6,#2563EB); color:#DBEAFE; }
.cn-type-card.sel-information .cn-type-name { color:#3B82F6; }
.cn-type-card.sel-normal .cn-type-lbl  { border-color:#3B82F6; background:rgba(59,130,246,.07); }
.cn-type-card.sel-normal .cn-type-ico  { background:linear-gradient(135deg,#3B82F6,#2563EB); color:#DBEAFE; }
.cn-type-card.sel-normal .cn-type-name { color:#3B82F6; }
.cn-type-card.sel-warning .cn-type-lbl  { border-color:#D97706; background:rgba(217,119,6,.07); }
.cn-type-card.sel-warning .cn-type-ico  { background:linear-gradient(135deg,#D97706,#B45309); color:#FEF3C7; }
.cn-type-card.sel-warning .cn-type-name { color:#D97706; }
.cn-type-card.sel-alert .cn-type-lbl  { border-color:#DC2626; background:rgba(220,38,38,.07); }
.cn-type-card.sel-alert .cn-type-ico  { background:linear-gradient(135deg,#DC2626,#991B1B); color:#FEE2E2; }
.cn-type-card.sel-alert .cn-type-name { color:#DC2626; }

/* Recipient selector */
.cn-recip-row { display:flex; gap:8px; margin-bottom:10px; flex-wrap:wrap; }
.cn-recip-opt { position:relative; }
.cn-recip-opt input[type=radio] { position:absolute; opacity:0; pointer-events:none; }
.cn-recip-lbl { display:flex; align-items:center; gap:7px; padding:8px 14px; border:1.5px solid rgba(26,20,20,.12); background:#FAF9F5; cursor:pointer; font-family:'Plus Jakarta Sans',sans-serif; font-size:.7rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase; color:rgba(26,20,20,.55); transition:all .14s; }
.cn-recip-lbl:hover { border-color:rgba(44,106,84,.3); }
.cn-recip-opt input:checked + .cn-recip-lbl { border-color:#2c6a54; background:rgba(44,106,84,.07); color:#2c6a54; }
.cn-recip-lbl i { width:13px; height:13px; }
.cn-client-wrap { border:1px solid rgba(26,20,20,.12); overflow:hidden; }
.cn-client-search { display:flex; align-items:center; gap:8px; padding:0 12px; border-bottom:1px solid rgba(26,20,20,.07); height:38px; background:#FAF9F5; }
.cn-client-search i { width:13px; height:13px; color:#c0654a; flex-shrink:0; }
.cn-client-search input { flex:1; border:none; outline:none; font-family:'Inter',sans-serif; font-size:.83rem; background:transparent; color:#1a1414; }
.cn-client-select { width:100%; border:none; outline:none; font-family:'Inter',sans-serif; font-size:.82rem; min-height:140px; padding:6px; background:#fff; color:#1a1414; }
.cn-client-select option { padding:4px 8px; }

/* Options */
.cn-opts-row { display:flex; flex-wrap:wrap; gap:16px; }
.cn-opt { display:flex; align-items:center; gap:7px; cursor:pointer; }
.cn-opt input[type=checkbox] { width:15px; height:15px; accent-color:#2c6a54; cursor:pointer; }
.cn-opt-lbl { font-family:'Inter',sans-serif; font-size:.83rem; color:#1a1414; cursor:pointer; }
.cn-opt-hint { font-family:'Inter',sans-serif; font-size:.7rem; color:rgba(26,20,20,.45); margin-top:1px; }

/* Schedule toggle */
.cn-sched-row { display:flex; gap:8px; margin-bottom:10px; flex-wrap:wrap; }
.cn-sched-opt { position:relative; }
.cn-sched-opt input[type=radio] { position:absolute; opacity:0; pointer-events:none; }
.cn-sched-lbl { display:flex; align-items:center; gap:6px; padding:7px 12px; border:1.5px solid rgba(26,20,20,.12); background:#FAF9F5; cursor:pointer; font-family:'Inter',sans-serif; font-size:.8rem; font-weight:500; color:rgba(26,20,20,.6); transition:all .14s; }
.cn-sched-lbl:hover { border-color:rgba(44,106,84,.2); }
.cn-sched-opt input:checked + .cn-sched-lbl { border-color:#2c6a54; background:rgba(44,106,84,.06); color:#1a1414; }
.cn-sched-lbl i { width:12px; height:12px; }

/* Action buttons */
.cn-actions { display:flex; align-items:center; gap:10px; flex-wrap:wrap; padding-top:16px; border-top:1px solid rgba(26,20,20,.07); }
.cn-btn-send { display:inline-flex; align-items:center; gap:7px; padding:11px 22px; background:linear-gradient(135deg,#2c6a54,#1f5742); color:#fff; border:0; cursor:pointer; font-family:'Plus Jakarta Sans',sans-serif; font-size:.72rem; font-weight:800; letter-spacing:.7px; text-transform:uppercase; box-shadow:0 4px 12px rgba(44,106,84,.28); transition:transform .14s,box-shadow .14s; }
.cn-btn-send:hover { transform:translateY(-1px); box-shadow:0 6px 18px rgba(44,106,84,.38); }
.cn-btn-send i { width:14px; height:14px; }
.cn-btn-draft { display:inline-flex; align-items:center; gap:6px; padding:11px 16px; background:#fff; color:rgba(26,20,20,.6); border:1px solid rgba(26,20,20,.16); cursor:pointer; font-family:'Plus Jakarta Sans',sans-serif; font-size:.72rem; font-weight:700; letter-spacing:.5px; text-transform:uppercase; transition:all .14s; }
.cn-btn-draft:hover { border-color:#2c6a54; color:#2c6a54; }
.cn-btn-draft i { width:14px; height:14px; }
.cn-cancel { font-family:'Inter',sans-serif; font-size:.8rem; color:rgba(26,20,20,.4); text-decoration:none; padding:10px 6px; }
.cn-cancel:hover { color:#dc2626; }

/* Preview card */
.cn-preview-card { border:2px solid rgba(44,106,84,.2); background:rgba(44,106,84,.03); overflow:hidden; }
.cn-preview-hdr { padding:12px 16px; background:linear-gradient(135deg,#2c6a54,#1f5742); }
.cn-preview-hdr.warn { background:linear-gradient(135deg,#D97706,#B45309) !important; }
.cn-preview-hdr.alert { background:linear-gradient(135deg,#DC2626,#991B1B) !important; }
.cn-preview-ico-row { display:flex; align-items:center; gap:10px; }
.cn-preview-icon { width:30px; height:30px; background:rgba(255,255,255,.18); border-radius:8px; display:flex; align-items:center; justify-content:center; color:#fff; }
.cn-preview-icon i { width:14px; height:14px; }
.cn-preview-title { font-family:'Plus Jakarta Sans',sans-serif; font-size:.82rem; font-weight:800; color:#fff; }
.cn-preview-type-tag { font-size:.58rem; font-weight:700; color:rgba(255,255,255,.7); letter-spacing:.8px; text-transform:uppercase; }
.cn-preview-body { padding:16px; }
.cn-preview-msg { font-family:'Inter',sans-serif; font-size:.84rem; line-height:1.65; color:rgba(26,20,20,.75); white-space:pre-wrap; word-break:break-word; }
.cn-preview-empty { font-style:italic; color:rgba(26,20,20,.35); }
.cn-preview-tip { padding:12px 14px; border-top:1px solid rgba(44,106,84,.12); font-size:.72rem; color:rgba(26,20,20,.5); display:flex; align-items:flex-start; gap:7px; line-height:1.5; }
.cn-preview-tip i { width:13px; height:13px; flex-shrink:0; margin-top:1px; color:#c0654a; }

/* Type badges in table */
.type-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 9px; border-radius:4px; font-family:'Plus Jakarta Sans',sans-serif; font-size:.58rem; font-weight:900; letter-spacing:.6px; text-transform:uppercase; }
.type-badge-success     { background:rgba(16,185,129,.1);  color:#10B981; border:1px solid rgba(16,185,129,.28); }
.type-badge-information { background:rgba(59,130,246,.1);  color:#3B82F6; border:1px solid rgba(59,130,246,.28); }
.type-badge-normal      { background:rgba(59,130,246,.1);  color:#3B82F6; border:1px solid rgba(59,130,246,.28); }
.type-badge-warning     { background:rgba(217,119,6,.1);   color:#D97706; border:1px solid rgba(217,119,6,.28);  }
.type-badge-alert       { background:rgba(220,38,38,.1);   color:#DC2626; border:1px solid rgba(220,38,38,.28);  }
.type-badge i { width:10px; height:10px; }

/* Detail view */
.cn-detail-back { display:inline-flex; align-items:center; gap:7px; padding:8px 14px; border:1px solid rgba(44,106,84,.25); color:#2c6a54; font-family:'Plus Jakarta Sans',sans-serif; font-size:.72rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase; text-decoration:none; margin-bottom:18px; transition:background .14s; }
.cn-detail-back:hover { background:rgba(44,106,84,.06); }
.cn-detail-back i { width:13px; height:13px; }
.cn-detail-notif-card { border-left-width:4px; margin-bottom:20px; }

/* Progress bar for read ratio */
.read-progress { width:100%; height:5px; background:rgba(26,20,20,.08); border-radius:3px; overflow:hidden; margin-top:4px; }
.read-progress-bar { height:100%; background:linear-gradient(90deg,#2c6a54,#10B981); border-radius:3px; transition:width .4s; }
</style>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">
    <div class="dir-wrap">

      <?php dirTopbar(
          'Client Notifications',
          'Send targeted messages (Alert · Warning · Notice) to clients — shown as dashboard popups'
      ); ?>

      <div class="dir-body">

        <!-- Flash -->
        <?php if ($flash): ?>
        <div style="padding:11px 16px;margin-bottom:18px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.08)':'rgba(220,38,38,.08)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;color:<?= $flash['type']==='success'?'#2c6a54':'#991b1b' ?>;font-family:'Inter',sans-serif;font-size:.85rem;font-weight:600;display:flex;align-items:center;gap:8px">
          <i data-lucide="<?= $flash['type']==='success'?'check-circle':'alert-circle' ?>" style="width:15px;height:15px;flex-shrink:0"></i>
          <?= e($flash['message']) ?>
        </div>
        <?php endif; ?>

        <?php if ($viewId > 0 && $viewNotif): ?>
        <!-- ── DETAIL VIEW ────────────────────────────────────────────── -->
        <?php
          $vCfg = [
            'success'     => ['color'=>'#10B981','bg'=>'linear-gradient(135deg,#10B981,#059669)','icon'=>'check-circle-2','label'=>'Success'],
            'information' => ['color'=>'#3B82F6','bg'=>'linear-gradient(135deg,#3B82F6,#2563EB)','icon'=>'info','label'=>'Information'],
            'normal'      => ['color'=>'#3B82F6','bg'=>'linear-gradient(135deg,#3B82F6,#2563EB)','icon'=>'info','label'=>'Information'],
            'warning'     => ['color'=>'#D97706','bg'=>'linear-gradient(135deg,#D97706,#B45309)','icon'=>'alert-triangle','label'=>'Warning'],
            'alert'       => ['color'=>'#DC2626','bg'=>'linear-gradient(135deg,#DC2626,#991B1B)','icon'=>'alert-circle','label'=>'Error'],
          ];
          $vc   = $vCfg[$viewNotif['msg_type']] ?? $vCfg['normal'];
          $total= count($viewRecips);
          $read = count(array_filter($viewRecips, fn($r) => $r['is_read']));
          $pct  = $total > 0 ? round($read / $total * 100) : 0;
        ?>
        <a href="<?= APP_URL ?>/admin/client_notifications.php" class="cn-detail-back">
          <i data-lucide="arrow-left"></i> Back to Notifications
        </a>

        <div class="cn-card cn-detail-notif-card" style="border-left-color:<?= $vc['color'] ?>;margin-bottom:22px">
          <div class="cn-card-hdr" style="background:<?= $vc['bg'] ?>;border-bottom:none">
            <div style="display:flex;align-items:center;gap:10px;flex:1">
              <div class="cn-card-ico" style="background:rgba(255,255,255,.18)">
                <i data-lucide="<?= $vc['icon'] ?>"></i>
              </div>
              <div>
                <div class="cn-card-ttl" style="color:#fff"><?= e($viewNotif['title']) ?></div>
                <div class="cn-card-sub" style="color:rgba(255,255,255,.65)"><?= $vc['label'] ?> · Sent <?= date('d M Y g:i A', strtotime($viewNotif['created_at'])) ?></div>
              </div>
            </div>
            <span class="type-badge type-badge-<?= $viewNotif['msg_type'] ?>" style="background:rgba(255,255,255,.18);color:#fff;border-color:rgba(255,255,255,.3)">
              <?= $viewNotif['is_popup'] ? '<i data-lucide="layout-panel-top"></i> Popup' : '<i data-lucide="bell"></i> Inbox only' ?>
            </span>
          </div>
          <div class="cn-card-body">
            <p style="font-family:'Inter',sans-serif;font-size:.88rem;line-height:1.7;color:rgba(26,20,20,.78);margin:0 0 14px;white-space:pre-wrap"><?= e($viewNotif['message']) ?></p>
            <div style="display:flex;align-items:center;gap:6px;font-size:.72rem;color:rgba(26,20,20,.45)">
              <i data-lucide="user-circle-2" style="width:12px;height:12px"></i>
              Sent by <?= e($viewNotif['admin_name']) ?>
            </div>
          </div>
        </div>

        <!-- Read stats -->
        <div class="dir-stat-row" style="margin-bottom:20px">
          <div class="dir-stat"><strong><?= $total ?></strong><span>Total Recipients</span></div>
          <div class="dir-stat"><strong><?= $read ?></strong><span>Read</span></div>
          <div class="dir-stat coral"><strong><?= $total - $read ?></strong><span>Unread</span></div>
          <div class="dir-stat"><strong><?= $pct ?>%</strong><span>Read Rate</span></div>
        </div>

        <!-- Recipients table -->
        <div class="dir-table">
          <?php if (!$viewRecips): ?>
            <div class="dir-empty"><i data-lucide="users"></i><h3>No recipients found</h3></div>
          <?php else: ?>
          <div class="dir-table-scroll">
          <table class="dir-rows" style="min-width:600px">
            <thead><tr>
              <th>Name</th>
              <th>Company / Agency</th>
              <th>Role</th>
              <th>Email</th>
              <th>Read Status</th>
              <th>Read At</th>
            </tr></thead>
            <tbody>
              <?php foreach ($viewRecips as $r): ?>
              <tr style="cursor:default">
                <td><span class="row-name"><?= e($r['name']) ?></span></td>
                <td><?= e($r['company'] ?: '—') ?></td>
                <td><span class="pill <?= $r['role']==='agency'?'ht':'active' ?>"><?= ucfirst($r['role']) ?></span></td>
                <td style="font-size:.79rem"><?= e($r['email']) ?></td>
                <td>
                  <?php if ($r['is_dismissed']): ?>
                    <span class="pill active">Dismissed</span>
                  <?php elseif ($r['is_read']): ?>
                    <span class="pill active">Read</span>
                  <?php else: ?>
                    <span class="pill pending">Unread</span>
                  <?php endif; ?>
                </td>
                <td style="font-size:.79rem;color:rgba(26,20,20,.5)">
                  <?= $r['read_at'] ? date('d M Y g:i A', strtotime($r['read_at'])) : '—' ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          <?php endif; ?>
        </div>

        <?php else: ?>
        <!-- ── MAIN VIEW: Form + List ─────────────────────────────────── -->

        <div class="cn-grid">
          <!-- LEFT: Send form -->
          <div>
          <div class="cn-card">
            <div class="cn-card-hdr">
              <div class="cn-card-ico"><i data-lucide="send"></i></div>
              <div>
                <div class="cn-card-ttl">Send Notification</div>
                <div class="cn-card-sub">Compose and send to clients, agencies, or both</div>
              </div>
            </div>
            <div class="cn-card-body">
            <form method="POST" id="cnForm">
              <?= csrfField() ?>
              <input type="hidden" name="action" id="cnAction" value="create">

              <!-- Message Type -->
              <div class="cn-field">
                <label class="cn-label">Message Type</label>
                <div class="cn-type-row" style="grid-template-columns:repeat(4,1fr)">
                  <?php
                  $types = [
                    'success'     => ['icon'=>'check-circle-2', 'name'=>'Success',     'desc'=>'Positive update'],
                    'information' => ['icon'=>'info',            'name'=>'Information', 'desc'=>'General notice'],
                    'warning'     => ['icon'=>'alert-triangle',  'name'=>'Warning',     'desc'=>'Action required'],
                    'alert'       => ['icon'=>'alert-circle',    'name'=>'Error',       'desc'=>'High priority'],
                  ];
                  foreach ($types as $tv => $td):
                  ?>
                  <div class="cn-type-card" id="tc-<?= $tv ?>">
                    <input type="radio" name="msg_type" value="<?= $tv ?>" id="mt-<?= $tv ?>" <?= $tv==='information'?'checked':'' ?>>
                    <label class="cn-type-lbl" for="mt-<?= $tv ?>">
                      <div class="cn-type-ico"><i data-lucide="<?= $td['icon'] ?>"></i></div>
                      <div class="cn-type-name"><?= $td['name'] ?></div>
                      <div class="cn-type-desc"><?= $td['desc'] ?></div>
                    </label>
                  </div>
                  <?php endforeach; ?>
                </div>
              </div>

              <!-- Recipient -->
              <div class="cn-field">
                <label class="cn-label">Recipients</label>
                <div class="cn-recip-row">
                  <div class="cn-recip-opt">
                    <input type="radio" name="recipient_type" value="all_clients" id="rAllClients" checked>
                    <label class="cn-recip-lbl" for="rAllClients">
                      <i data-lucide="users"></i> All Clients <span style="font-size:.6rem;opacity:.7;margin-left:3px">(<?= count($clients) ?>)</span>
                    </label>
                  </div>
                  <div class="cn-recip-opt">
                    <input type="radio" name="recipient_type" value="all_agencies" id="rAllAgencies">
                    <label class="cn-recip-lbl" for="rAllAgencies">
                      <i data-lucide="building-2"></i> All Agencies <span style="font-size:.6rem;opacity:.7;margin-left:3px">(<?= count($agencies) ?>)</span>
                    </label>
                  </div>
                  <div class="cn-recip-opt">
                    <input type="radio" name="recipient_type" value="all" id="rAll">
                    <label class="cn-recip-lbl" for="rAll">
                      <i data-lucide="globe"></i> Everyone
                    </label>
                  </div>
                  <div class="cn-recip-opt">
                    <input type="radio" name="recipient_type" value="premium" id="rPremium">
                    <label class="cn-recip-lbl" for="rPremium">
                      <i data-lucide="star"></i> Premium Members
                    </label>
                  </div>
                  <div class="cn-recip-opt">
                    <input type="radio" name="recipient_type" value="expired" id="rExpired">
                    <label class="cn-recip-lbl" for="rExpired">
                      <i data-lucide="clock-x"></i> Free/Expired
                    </label>
                  </div>
                  <div class="cn-recip-opt">
                    <input type="radio" name="recipient_type" value="specific" id="rSpecific">
                    <label class="cn-recip-lbl" for="rSpecific">
                      <i data-lucide="user-check"></i> Specific Users
                    </label>
                  </div>
                </div>
                <div id="clientSelectWrap" style="display:none">
                  <div class="cn-client-wrap">
                    <div class="cn-client-search">
                      <i data-lucide="search"></i>
                      <input type="text" id="clientSearchInput" placeholder="Search clients or agencies…" autocomplete="off">
                    </div>
                    <select name="user_ids[]" id="clientSelect" class="cn-client-select" multiple>
                      <optgroup label="Clients">
                      <?php foreach ($clients as $c): ?>
                      <option value="<?= (int)$c['id'] ?>" data-group="client">
                        <?= e($c['name']) ?><?= $c['company'] ? ' — ' . e($c['company']) : '' ?> (Client)
                      </option>
                      <?php endforeach; ?>
                      </optgroup>
                      <optgroup label="Agencies">
                      <?php foreach ($agencies as $a): ?>
                      <option value="<?= (int)$a['id'] ?>" data-group="agency">
                        <?= e($a['name']) ?><?= $a['company'] ? ' — ' . e($a['company']) : '' ?> (Agency)
                      </option>
                      <?php endforeach; ?>
                      </optgroup>
                    </select>
                  </div>
                  <div class="cn-hint">Hold Ctrl / Cmd to select multiple. Mix clients and agencies freely.</div>
                </div>
              </div>

              <!-- Title -->
              <div class="cn-field">
                <label class="cn-label" for="cnTitle">Title</label>
                <input type="text" name="title" id="cnTitle" class="cn-input" placeholder="e.g. Important Notice, Payment Reminder…" maxlength="255" required>
              </div>

              <!-- Message -->
              <div class="cn-field">
                <label class="cn-label" for="cnMsg">Message</label>
                <textarea name="message" id="cnMsg" class="cn-textarea" placeholder="Type your message here…" maxlength="2000" required></textarea>
                <div class="cn-hint"><span id="cnCharCount">0</span>/2000 characters</div>
              </div>

              <!-- Options -->
              <div class="cn-field">
                <label class="cn-label">Options</label>
                <div class="cn-opts-row">
                  <label class="cn-opt">
                    <input type="checkbox" name="is_popup" id="cnPopup" value="1" checked>
                    <div>
                      <div class="cn-opt-lbl">Show as Dashboard Popup</div>
                      <div class="cn-opt-hint">Appears as modal 8s after client login</div>
                    </div>
                  </label>
                  <label class="cn-opt">
                    <input type="checkbox" name="is_pinned" id="cnPinned" value="1">
                    <div>
                      <div class="cn-opt-lbl">Pin until dismissed</div>
                      <div class="cn-opt-hint">Reappears every login until client clicks "Got It"</div>
                    </div>
                  </label>
                </div>
              </div>

              <!-- Schedule -->
              <div class="cn-field">
                <label class="cn-label">When to Send</label>
                <div class="cn-sched-row">
                  <div class="cn-sched-opt">
                    <input type="radio" name="send_when" value="now" id="swNow" checked>
                    <label class="cn-sched-lbl" for="swNow"><i data-lucide="zap"></i> Send Immediately</label>
                  </div>
                  <div class="cn-sched-opt">
                    <input type="radio" name="send_when" value="later" id="swLater">
                    <label class="cn-sched-lbl" for="swLater"><i data-lucide="calendar-clock"></i> Schedule for Later</label>
                  </div>
                </div>
                <div id="schedDateWrap" style="display:none">
                  <input type="datetime-local" name="scheduled_at" id="schedAt" class="cn-input" style="max-width:260px">
                  <div class="cn-hint">Notification will activate from this date/time onward.</div>
                </div>
              </div>

              <!-- Actions -->
              <div class="cn-actions">
                <button type="submit" class="cn-btn-send" id="cnBtnSend">
                  <i data-lucide="send"></i> Send Notification
                </button>
                <button type="button" class="cn-btn-draft" id="cnBtnDraft">
                  <i data-lucide="bookmark"></i> Save Draft
                </button>
                <a href="<?= APP_URL ?>/admin/client_notifications.php" class="cn-cancel">Cancel</a>
              </div>
            </form>
            </div>
          </div>
          </div>

          <!-- RIGHT: Live preview -->
          <div>
          <div class="cn-card cn-preview-card" id="previewCard">
            <div class="cn-card-hdr" style="gap:10px">
              <div class="cn-card-ico" style="background:rgba(44,106,84,.1);color:#2c6a54">
                <i data-lucide="eye"></i>
              </div>
              <div>
                <div class="cn-card-ttl">Live Preview</div>
                <div class="cn-card-sub">How it will appear to clients</div>
              </div>
            </div>
            <!-- Popup preview -->
            <div style="padding:16px;border-bottom:1px solid rgba(0,0,0,.07)">
              <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:rgba(26,20,20,.4);margin-bottom:10px">Dashboard Popup Preview</div>
              <div id="previewPopup" style="border-radius:12px;overflow:hidden;box-shadow:0 8px 28px rgba(0,0,0,.14);max-width:380px">
                <div id="previewPopupHdr" style="padding:12px 14px;display:flex;align-items:center;gap:9px;background:linear-gradient(135deg,#2c6a54,#1f5742)">
                  <div style="width:28px;height:28px;background:rgba(255,255,255,.18);border-radius:7px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <i id="previewIcon" data-lucide="info" style="width:14px;height:14px;color:#fff"></i>
                  </div>
                  <div>
                    <div id="previewTitle" style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:800;color:#fff">Notification Title</div>
                    <div id="previewTypeLabel" style="font-size:.58rem;font-weight:700;color:rgba(255,255,255,.65);letter-spacing:.7px;text-transform:uppercase">Notice Notification</div>
                  </div>
                </div>
                <div style="padding:14px;background:#fff">
                  <p id="previewMsg" class="cn-preview-empty" style="font-family:'Inter',sans-serif;font-size:.82rem;line-height:1.65;color:rgba(26,20,20,.65);margin:0 0 12px">Your message will appear here…</p>
                  <div style="display:flex;gap:8px;padding-top:10px;border-top:1px solid rgba(26,20,20,.07)">
                    <div id="previewBtn" style="padding:7px 14px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;color:#fff;background:linear-gradient(135deg,#2c6a54,#1f5742);border-radius:6px">Got It</div>
                    <div style="padding:7px 12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:700;color:rgba(26,20,20,.5);border:1px solid rgba(26,20,20,.12);border-radius:6px">View All</div>
                  </div>
                </div>
              </div>
            </div>
            <!-- Tips -->
            <div class="cn-preview-tip">
              <i data-lucide="lightbulb"></i>
              <div>
                <strong style="color:#1a1414">Tips:</strong> Error popups appear first (highest priority), then Warning, then Information/Success. Pinned notifications reappear on every login until the recipient clicks "Got It". Non-pinned notifications show only once per login session.
              </div>
            </div>
          </div>
          </div>
        </div>

        <!-- Stat row -->
        <div class="dir-stat-row" style="margin-bottom:14px">
          <div class="dir-stat"><strong><?= (int)($counts['total'] ?? 0) ?></strong><span>Total Sent</span></div>
          <div class="dir-stat"><strong><?= (int)($counts['sent'] ?? 0) ?></strong><span>Active</span></div>
          <div class="dir-stat coral"><strong><?= (int)($counts['draft'] ?? 0) ?></strong><span>Drafts</span></div>
        </div>

        <!-- Filter bar -->
        <form class="dir-filters" method="GET">
          <div class="dir-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input type="text" name="q" placeholder="Search by title or message…" value="<?= e($q) ?>">
          </div>
          <select name="type">
            <option value="">All Types</option>
            <?php foreach (['success'=>'Success','information'=>'Information','warning'=>'Warning','alert'=>'Error','normal'=>'Notice (legacy)'] as $v=>$l): ?>
              <option value="<?= $v ?>"<?= $typeF===$v?' selected':'' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
          <select name="status">
            <option value="">All Status</option>
            <option value="sent"  <?= $statusF==='sent' ?' selected':'' ?>>Sent</option>
            <option value="draft" <?= $statusF==='draft'?' selected':'' ?>>Draft</option>
          </select>
          <button type="submit" class="dir-btn"><i data-lucide="filter"></i> Apply</button>
          <?php if ($anyFilter): ?>
            <a href="<?= APP_URL ?>/admin/client_notifications.php" class="dir-btn clear"><i data-lucide="x"></i></a>
          <?php endif; ?>
        </form>

        <!-- Notification table -->
        <div class="dir-table">
          <?php if (!$notifications): ?>
            <div class="dir-empty">
              <i data-lucide="bell-off"></i>
              <h3>No notifications yet</h3>
              <p>Use the form above to send your first client notification.</p>
            </div>
          <?php else: ?>
          <div class="dir-table-scroll">
          <table class="dir-rows">
            <thead><tr>
              <th>Title / Message</th>
              <th>Type</th>
              <th>Options</th>
              <th>Recipients</th>
              <th>Status</th>
              <th>Sent</th>
              <th>Actions</th>
            </tr></thead>
            <tbody>
              <?php foreach ($notifications as $n):
                $total = (int)$n['total_recip'];
                $read  = (int)$n['read_count'];
                $pct   = $total > 0 ? round($read/$total*100) : 0;
              ?>
              <tr style="cursor:default">
                <td style="max-width:280px">
                  <div style="font-weight:700;color:#1a1414;font-size:.83rem;margin-bottom:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e($n['title']) ?>">
                    <?= e($n['title']) ?>
                  </div>
                  <div style="font-size:.75rem;color:rgba(26,20,20,.5);overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e($n['message']) ?>">
                    <?= e(mb_strimwidth($n['message'], 0, 80, '…')) ?>
                  </div>
                </td>
                <td>
                  <?php
                    $_typeIcons = ['success'=>'check-circle-2','information'=>'info','normal'=>'info','warning'=>'alert-triangle','alert'=>'alert-circle'];
                    $_typeNames = ['success'=>'Success','information'=>'Information','normal'=>'Notice','warning'=>'Warning','alert'=>'Error'];
                  ?>
                  <span class="type-badge type-badge-<?= $n['msg_type'] ?>">
                    <i data-lucide="<?= $_typeIcons[$n['msg_type']] ?? 'info' ?>"></i>
                    <?= $_typeNames[$n['msg_type']] ?? ucfirst($n['msg_type']) ?>
                  </span>
                </td>
                <td>
                  <div style="display:flex;flex-direction:column;gap:4px">
                    <?php if ($n['is_popup']): ?>
                      <span style="font-size:.65rem;font-weight:700;color:#2c6a54;display:flex;align-items:center;gap:4px"><i data-lucide="layout-panel-top" style="width:11px;height:11px"></i> Popup</span>
                    <?php else: ?>
                      <span style="font-size:.65rem;font-weight:700;color:rgba(26,20,20,.4);display:flex;align-items:center;gap:4px"><i data-lucide="bell" style="width:11px;height:11px"></i> Inbox</span>
                    <?php endif; ?>
                    <?php if ($n['is_pinned']): ?>
                      <span style="font-size:.65rem;font-weight:700;color:#c0654a;display:flex;align-items:center;gap:4px"><i data-lucide="pin" style="width:11px;height:11px"></i> Pinned</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td style="min-width:110px">
                  <div style="font-size:.8rem;font-weight:700;color:#1a1414;margin-bottom:3px"><?= $read ?>/<?= $total ?> read</div>
                  <div class="read-progress">
                    <div class="read-progress-bar" style="width:<?= $pct ?>%"></div>
                  </div>
                </td>
                <td>
                  <?php if ($n['status']==='draft'): ?>
                    <span class="pill suspended">Draft</span>
                  <?php elseif ($n['scheduled_at'] && strtotime($n['scheduled_at']) > time()): ?>
                    <span class="pill pending">Scheduled</span>
                  <?php else: ?>
                    <span class="pill active">Sent</span>
                  <?php endif; ?>
                </td>
                <td style="font-size:.78rem;color:rgba(26,20,20,.5);white-space:nowrap">
                  <?= date('d M Y', strtotime($n['created_at'])) ?>
                  <div style="font-size:.7rem"><?= date('g:i A', strtotime($n['created_at'])) ?></div>
                </td>
                <td onclick="event.stopPropagation()" style="white-space:nowrap">
                  <div class="actions">
                    <a class="action-btn" href="<?= APP_URL ?>/admin/client_notifications.php?view=<?= (int)$n['id'] ?>" title="View recipients">
                      <i data-lucide="eye"></i>
                    </a>
                    <form method="POST" action="<?= APP_URL ?>/api/admin_notifications.php" style="display:inline" onsubmit="return confirm('Resend this notification? All recipients will see it again.')">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="resend">
                      <input type="hidden" name="notif_id" value="<?= (int)$n['id'] ?>">
                      <button type="submit" class="action-btn" title="Resend"><i data-lucide="refresh-cw"></i></button>
                    </form>
                    <form method="POST" action="<?= APP_URL ?>/api/admin_notifications.php" style="display:inline" onsubmit="return confirm('Delete this notification permanently? This cannot be undone.')">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="notif_id" value="<?= (int)$n['id'] ?>">
                      <button type="submit" class="action-btn danger" title="Delete"><i data-lucide="trash-2"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          <?php endif; ?>
        </div>

        <?php endif; /* end view toggle */ ?>

      </div><!-- .dir-body -->
    </div><!-- .dir-wrap -->
  </div><!-- .main-content -->
</div><!-- .app-shell -->

<style>
.action-btn.danger:hover { background:rgba(220,38,38,.12) !important; color:#dc2626 !important; border-color:rgba(220,38,38,.3) !important; }
</style>

<script>
(function () {
  /* ── Message type card selection ─────────────────────────────── */
  var typeCards = document.querySelectorAll('.cn-type-card');
  var typeIcons = {
    success:'check-circle-2', information:'info', normal:'info',
    warning:'alert-triangle', alert:'alert-circle'
  };
  var typeBgs = {
    success:     'linear-gradient(135deg,#10B981,#059669)',
    information: 'linear-gradient(135deg,#3B82F6,#2563EB)',
    normal:      'linear-gradient(135deg,#3B82F6,#2563EB)',
    warning:     'linear-gradient(135deg,#D97706,#B45309)',
    alert:       'linear-gradient(135deg,#DC2626,#991B1B)'
  };
  var typeLabels = {
    success:'Success', information:'Information', normal:'Notice',
    warning:'Warning', alert:'Error'
  };

  function setTypeCard(val) {
    typeCards.forEach(function(card) {
      card.classList.remove('sel-success','sel-information','sel-normal','sel-warning','sel-alert');
    });
    var card = document.getElementById('tc-' + val);
    if (card) card.classList.add('sel-' + val);

    /* Update preview */
    var hdr = document.getElementById('previewPopupHdr');
    var ico = document.getElementById('previewIcon');
    var btn = document.getElementById('previewBtn');
    var lbl = document.getElementById('previewTypeLabel');
    var bg  = typeBgs[val] || typeBgs.information;
    if (hdr)  hdr.style.background = bg;
    if (btn)  btn.style.background  = bg;
    if (ico)  ico.setAttribute('data-lucide', typeIcons[val] || 'info');
    if (lbl)  lbl.textContent = (typeLabels[val] || 'Notice') + ' Notification';
    if (window.lucide) lucide.createIcons();
  }

  document.querySelectorAll('input[name="msg_type"]').forEach(function(radio) {
    radio.addEventListener('change', function() { setTypeCard(this.value); });
  });
  setTypeCard('information');

  /* ── Recipient toggle ─────────────────────────────────────────── */
  document.querySelectorAll('input[name="recipient_type"]').forEach(function(r) {
    r.addEventListener('change', function() {
      document.getElementById('clientSelectWrap').style.display =
        this.value === 'specific' ? 'block' : 'none';
    });
  });

  /* ── Client search filter ─────────────────────────────────────── */
  var clientSearch = document.getElementById('clientSearchInput');
  var clientSelect = document.getElementById('clientSelect');
  if (clientSearch && clientSelect) {
    clientSearch.addEventListener('input', function() {
      var q = this.value.toLowerCase();
      Array.from(clientSelect.options).forEach(function(opt) {
        opt.style.display = !q || opt.text.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  }

  /* ── Schedule toggle ──────────────────────────────────────────── */
  document.querySelectorAll('input[name="send_when"]').forEach(function(r) {
    r.addEventListener('change', function() {
      document.getElementById('schedDateWrap').style.display =
        this.value === 'later' ? 'block' : 'none';
    });
  });

  /* ── Draft button ─────────────────────────────────────────────── */
  document.getElementById('cnBtnDraft').addEventListener('click', function() {
    document.getElementById('cnAction').value = 'draft';
    document.getElementById('cnForm').submit();
  });

  /* ── Live title preview ───────────────────────────────────────── */
  var titleInp  = document.getElementById('cnTitle');
  var prevTitle = document.getElementById('previewTitle');
  if (titleInp && prevTitle) {
    titleInp.addEventListener('input', function() {
      prevTitle.textContent = this.value || 'Notification Title';
    });
  }

  /* ── Live message preview + character count ───────────────────── */
  var msgArea   = document.getElementById('cnMsg');
  var prevMsg   = document.getElementById('previewMsg');
  var charCount = document.getElementById('cnCharCount');
  if (msgArea) {
    msgArea.addEventListener('input', function() {
      if (charCount) charCount.textContent = this.value.length;
      if (prevMsg) {
        if (this.value) {
          prevMsg.style.color = 'rgba(26,20,20,.65)';
          prevMsg.style.fontStyle = 'normal';
          prevMsg.textContent = this.value;
        } else {
          prevMsg.style.color = 'rgba(26,20,20,.35)';
          prevMsg.style.fontStyle = 'italic';
          prevMsg.textContent = 'Your message will appear here…';
        }
      }
    });
  }
})();
</script>

<?php require_once __DIR__ . '/../includes/topbar-user.php'; /* ensure lucide init */ ?>
<script>if (window.lucide) lucide.createIcons();</script>
</body>
</html>
