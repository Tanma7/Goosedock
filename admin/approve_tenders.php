<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin,manager');

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action   = $_POST['action']     ?? '';
    $tenderId = (int)($_POST['tender_id'] ?? 0);
    $note     = trim($_POST['admin_note'] ?? '');

    if ($tenderId) {
        $tender = $db->prepare("SELECT t.*, u.email, u.name AS client_name FROM tenders t JOIN users u ON u.id=t.client_id WHERE t.id=?");
        $tender->execute([$tenderId]); $tender = $tender->fetch();

        if ($tender) {
            if ($action === 'approve') {
                $db->prepare("UPDATE tenders SET status='live', admin_note=? WHERE id=?")->execute([$note, $tenderId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'approve_tender','tender',?,?)")
                   ->execute([currentUserId(), $tenderId, $_SERVER['REMOTE_ADDR']]);
                $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,?,'tender_approved',?)")
                   ->execute([$tender['client_id'], "Your tender '{$tender['title']}' is now live!", APP_URL . '/client/my_tenders.php']);
                $titleEsc = htmlspecialchars($tender['title'], ENT_QUOTES, 'UTF-8');
                $nameEsc  = htmlspecialchars($tender['client_name'], ENT_QUOTES, 'UTF-8');
                sendMail($tender['email'], 'Your Tender is Now Live — GooseDock',
                    "<p>Hi {$nameEsc},</p>
                     <p>Your tender <strong>{$titleEsc}</strong> has been approved and is now <strong>live</strong> on GooseDock.</p>
                     <p>Agencies can now browse and submit bids anonymously.</p>
                     <p><a href='" . APP_URL . "/client/my_tenders.php'>View My Tenders</a></p>"
                );
                setFlash('success', "Tender #{$tenderId} approved and live.");
            } elseif ($action === 'reject') {
                $db->prepare("UPDATE tenders SET status='rejected', admin_note=? WHERE id=?")->execute([$note, $tenderId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'reject_tender','tender',?,?)")
                   ->execute([currentUserId(), $tenderId, $_SERVER['REMOTE_ADDR']]);
                $titleEsc = htmlspecialchars($tender['title'], ENT_QUOTES, 'UTF-8');
                $nameEsc  = htmlspecialchars($tender['client_name'], ENT_QUOTES, 'UTF-8');
                sendMail($tender['email'], 'Tender Rejected — GooseDock',
                    "<p>Hi {$nameEsc},</p>
                     <p>Your tender <strong>{$titleEsc}</strong> could not be approved.</p>" .
                     ($note ? "<p><strong>Reason:</strong> " . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . "</p>" : '') .
                     "<p>Please contact us if you need help revising it.</p>"
                );
                setFlash('warning', "Tender #{$tenderId} rejected.");
            }
        }
    }
    header('Location: approve_tenders.php'); exit;
}

$filter = $_GET['filter'] ?? 'pending';
$valid  = ['pending', 'live', 'rejected'];
if (!in_array($filter, $valid, true)) $filter = 'pending';

$q = trim((string)($_GET['q'] ?? ''));

$whereStr = "t.status = '$filter'";
$params = [];

if ($q !== '') {
    $whereStr .= " AND (t.public_id LIKE ? OR t.title LIKE ? OR u.name LIKE ? OR t.city LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}

$stmt = $db->prepare(
    "SELECT t.*, c.company_name, u.name AS client_name, u.email, u.phone,
            (SELECT COUNT(*) FROM bids WHERE tender_id=t.id) AS bid_count
     FROM tenders t
     JOIN users u   ON u.id = t.client_id
     JOIN clients c ON c.user_id = t.client_id
     WHERE $whereStr
     ORDER BY t.created_at DESC"
);
$stmt->execute($params);
$tenders = $stmt->fetchAll();

$counts = [];
foreach ($valid as $f) {
    $counts[$f] = (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='$f'")->fetchColumn();
}

$flash     = getFlash();
$activeNav = 'approve_tenders';

$filterConfig = [
    'pending'  => ['label' => 'Pending',  'icon' => 'clock',       'badge' => 'warning'],
    'live'     => ['label' => 'Live',     'icon' => 'radio',       'badge' => 'success'],
    'rejected' => ['label' => 'Rejected', 'icon' => 'x-circle',   'badge' => 'danger'],
];
$statusBadge = ['pending' => 'warning', 'live' => 'success', 'rejected' => 'danger'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tender Approvals — GooseDock Admin</title>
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
  <style>
  /* ── Filter tabs — editorial underline ──────────────────── */
  .at-tabs {
    display: flex;
    gap: 0;
    margin-bottom: 20px;
    flex-wrap: wrap;
    border-bottom: 2px solid rgba(26,20,20,.1);
  }
  .at-tab {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px 11px;
    border-radius: 0;
    border: none;
    background: transparent;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .7rem;
    font-weight: 800;
    letter-spacing: 1.1px;
    text-transform: uppercase;
    color: rgba(26,20,20,.55);
    text-decoration: none;
    transition: all .2s;
    position: relative;
    margin-bottom: -2px;
  }
  .at-tab i { color: #c0654a; transition: transform .15s; }
  .at-tab:hover {
    color: #1a1414;
    background: rgba(192,101,74,.04);
  }
  .at-tab:hover i { transform: scale(1.08); color: #2c6a54; }
  .at-tab::after {
    content: ''; position: absolute; left: 18%; right: 18%; bottom: -2px;
    height: 3px; background: transparent;
    transition: all .2s;
  }
  .at-tab.active {
    color: #2c6a54;
    background: linear-gradient(180deg,rgba(192,101,74,.06) 0%,transparent 100%);
  }
  .at-tab.active::after {
    background: linear-gradient(90deg,#2c6a54,#c0654a);
    left: 0; right: 0;
  }
  .at-tab svg { width: 13px; height: 13px; }
  .at-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    padding: 2px 7px;
    border-radius: 4px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .58rem;
    font-weight: 900;
    letter-spacing: 0;
    border: 1px solid rgba(26,20,20,.1);
    background: rgba(26,20,20,.06);
    color: rgba(26,20,20,.55);
  }
  .at-tab.active .at-tab-count {
    background: #2c6a54;
    color: #FAF9F5;
    border-color: #2c6a54;
  }

  /* ── Tender Card — editorial ────────────────────── */
  .tender-card {
    position: relative;
    background: #fff;
    border: 1px solid rgba(26,20,20,.1);
    border-radius: 0;
    overflow: hidden;
    margin-bottom: 18px;
    box-shadow: 0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
    transition: transform .2s,box-shadow .2s,border-color .2s;
  }
  .tender-card:hover {
    transform: translateY(-2px);
    border-color: rgba(192,101,74,.25);
    box-shadow: 0 8px 20px rgba(44,106,84,.1),0 2px 4px rgba(0,0,0,.05);
  }

  /* ── Editorial header band ── */
  .tc-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    padding: 13px 22px;
    position: relative;
    border-bottom: 3px solid #c0654a;
  }
  /* per-status colours */
  .tc-head-pending  { background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%); }
  .tc-head-live     { background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%); border-bottom-color: #FFD79E; }
  .tc-head-rejected { background: linear-gradient(180deg,#c0654a 0%,#8a3d27 100%); border-bottom-color: #FFD79E; }
  .tc-head-ht       { background: linear-gradient(180deg,#c0654a 0%,#8a3d27 100%); border-bottom-color: #FFD79E; }

  .tc-head-left {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    min-width: 0;
  }
  .tc-head-icon {
    width: 30px; height: 30px;
    display: inline-flex; align-items: center; justify-content: center;
    background: rgba(255,217,158,.18);
    color: #FFD79E;
    border-radius: 0;
    border: 1px solid rgba(255,217,158,.4);
    flex-shrink: 0;
  }
  .tc-head-icon i { width: 16px; height: 16px; color: #FFD79E !important; filter: drop-shadow(0 1px 1.5px rgba(0,0,0,.25)); }

  .tc-title {
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: 1rem;
    font-weight: 800;
    color: #FAF9F5;
    letter-spacing: -.2px;
    line-height: 1.25;
  }
  .tc-meta {
    display: inline-flex; align-items: center; gap: 6px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .67rem;
    font-weight: 700;
    color: rgba(250,249,245,.65);
    letter-spacing: .4px;
    text-transform: uppercase;
    white-space: nowrap;
    flex-shrink: 0;
  }
  .ht-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: rgba(255,217,158,.2);
    border: 1px solid rgba(255,217,158,.45);
    color: #FFD79E;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .58rem;
    font-weight: 900;
    padding: 3px 9px;
    border-radius: 4px;
    text-transform: uppercase;
    letter-spacing: .9px;
    flex-shrink: 0;
  }
  .ht-badge svg { width: 10px; height: 10px; }
  .status-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: 4px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .6rem;
    font-weight: 900;
    letter-spacing: .7px;
    text-transform: uppercase;
    flex-shrink: 0;
    background: rgba(255,217,158,.18);
    border: 1px solid rgba(255,217,158,.4);
    color: #FFD79E;
  }

  /* ── Detail grid ──────────────────────────────────────────── */
  .tc-body { padding: 22px 24px; background: #fff; }
  .detail-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 18px 22px;
    margin-bottom: 18px;
  }
  .detail-item {
    position: relative;
    padding-left: 12px;
    border-left: 2px solid rgba(44,106,84,.15);
  }
  .detail-item.budget { border-left-color: #c0654a; }
  .detail-item.budget::after {
    content: ''; position: absolute; left: -2px; top: 0; bottom: 0; width: 2px;
    background: linear-gradient(180deg,#c0654a,#c0654a);
    box-shadow: 0 0 8px rgba(192,101,74,.4);
  }
  .detail-label {
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .58rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    color: rgba(26,20,20,.5);
    margin-bottom: 5px;
  }
  .detail-val {
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .9rem;
    font-weight: 700;
    color: #1a1414;
    letter-spacing: -.1px;
    line-height: 1.25;
  }
  .detail-val.mono {
    font-size: .92rem;
    font-weight: 800;
    color: #2c6a54;
    -webkit-text-fill-color: #2c6a54;
    background: none;
    letter-spacing: -.3px;
  }
  .detail-sub {
    font-family: 'Inter',sans-serif;
    font-size: .7rem;
    color: rgba(26,20,20,.5);
    margin-top: 2px;
    font-weight: 500;
  }

  .special-req-box {
    background: linear-gradient(180deg,#fffbf2,#fff);
    border: 1px solid rgba(44,106,84,.15);
    border-left: 3px solid #c0654a;
    border-radius: 0;
    padding: 14px 18px;
    margin-bottom: 14px;
    box-shadow: 0 4px 12px rgba(44,106,84,.05), inset 0 1px 0 rgba(255,255,255,.7);
  }
  .special-req-box .detail-label { margin-bottom: 10px; color: #2c6a54 !important; }

  /* Header chips row */
  .sr-chips { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:12px; }
  .sr-chip {
    display:inline-flex; align-items:center; gap:5px;
    padding:4px 10px;
    background:#fff;
    border:1px solid rgba(44,106,84,.2);
    border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.6rem; font-weight:800; letter-spacing:.6px; text-transform:uppercase;
    color:#2c6a54;
  }
  .sr-chip i { color:#c0654a; }
  .sr-chip-tag {
    background:linear-gradient(180deg,#2c6a54,#1f5742);
    color:#FFD79E;
    border-color:#1f5742;
  }
  .sr-chip-tag i { color:#FFD79E !important; }

  /* Schedule heading + rows */
  .sr-sched-head {
    display:inline-flex; align-items:center; gap:6px;
    margin: 6px 0 8px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.66rem; font-weight:800; letter-spacing:1px; text-transform:uppercase;
    color:#2c6a54;
  }
  .sr-sched-head i { color:#c0654a; }
  .sr-rows {
    list-style: none; padding: 0; margin: 0 0 10px;
    display: flex; flex-direction: column; gap: 6px;
  }
  .sr-rows li {
    padding: 8px 12px;
    background: #fff;
    border: 1px solid rgba(44,106,84,.1);
    border-left: 2px solid #c0654a;
    font-family:'Inter',sans-serif;
    font-size: .8rem;
    color: #1a1414;
    line-height: 1.4;
    counter-increment: sr-row;
  }
  .sr-rows { counter-reset: sr-row; }

  /* Readable per-row schedule table */
  .sr-table-wrap { overflow-x:auto; margin: 0 0 12px; border:1px solid rgba(44,106,84,.15); border-radius:6px; background:#fff; }
  .sr-table {
    width:100%; border-collapse:collapse;
    font-family:'Inter',sans-serif; font-size:.8rem; color:#1a1414;
  }
  .sr-table thead th {
    text-align:left; white-space:nowrap;
    padding:9px 12px;
    background:linear-gradient(180deg,#2c6a54,#235640);
    color:#fff;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.58rem; font-weight:800; letter-spacing:.7px; text-transform:uppercase;
  }
  .sr-table tbody td {
    padding:10px 12px;
    border-top:1px solid rgba(44,106,84,.1);
    vertical-align:middle;
    line-height:1.35;
  }
  .sr-table tbody tr:nth-child(even) td { background:#f6faf8; }
  .sr-table tbody tr:hover td { background:#eef7f2; }
  .sr-table tbody tr:hover td:first-child { box-shadow:inset 3px 0 0 #2c6a54; }
  .sr-table .sr-num { text-align:right; white-space:nowrap; }
  .sr-table .sr-num strong { color:#2c6a54; font-weight:900; }
  .sr-rownum {
    display:inline-flex; align-items:center; justify-content:center;
    width:22px; height:22px; border-radius:50%;
    background:#c0654a; color:#fff;
    font-family:'Plus Jakarta Sans',sans-serif; font-size:.7rem; font-weight:800;
  }
  .sr-timing {
    display:inline-block; padding:2px 8px;
    background:rgba(44,106,84,.08); border:1px solid rgba(44,106,84,.18); border-radius:4px;
    font-weight:600; white-space:nowrap;
  }

  /* Total bar */
  .sr-total {
    display:inline-flex; align-items:center; gap:7px;
    margin-top: 4px; padding: 8px 14px;
    background: linear-gradient(180deg,#2c6a54,#1f5742);
    color: #FFD79E;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.85rem; font-weight:900; letter-spacing:-.2px;
    border-radius: 0;
    border: 1px solid #1f5742;
    border-bottom: 3px solid #c0654a;
    box-shadow: 0 3px 8px rgba(44,106,84,.25);
  }
  .sr-total i { color:#FFD79E !important; }

  /* Payment bifurcation (base + GST + grand total) */
  .sr-pay {
    width: 320px; max-width: 100%;
    margin-top: 6px;
    background: #fff;
    border: 1px solid rgba(44,106,84,.18);
    border-radius: 6px;
    overflow: hidden;
    box-shadow: 0 3px 10px rgba(44,106,84,.07);
  }
  .sr-pay-row {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    padding: 9px 14px;
    font-family:'Inter',sans-serif; font-size: .82rem; color:#1a1414;
    border-top: 1px solid rgba(44,106,84,.08);
  }
  .sr-pay-row:first-child { border-top: none; }
  .sr-pay-lbl { display:inline-flex; align-items:center; gap:6px; font-weight:600; color:rgba(26,20,20,.7); }
  .sr-pay-lbl small { font-weight:500; color:rgba(26,20,20,.4); font-size:.66rem; }
  .sr-pay-amt { font-weight:800; color:#1a1414; white-space:nowrap; }
  .sr-pay-note .sr-pay-amt { font-weight:600; color:#c0654a; font-size:.74rem; }
  .sr-pay-grand {
    background: linear-gradient(180deg,#2c6a54,#1f5742);
    border-top: 2px solid #c0654a;
  }
  .sr-pay-grand .sr-pay-lbl { color:#fff; font-family:'Plus Jakarta Sans',sans-serif; font-weight:800; font-size:.8rem; }
  .sr-pay-grand .sr-pay-lbl i { color:#FFD79E; }
  .sr-pay-grand .sr-pay-amt { color:#FFD79E; font-family:'Plus Jakarta Sans',sans-serif; font-weight:900; font-size:.95rem; }

  .admin-note-box {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    background: rgba(217,119,6,.06);
    border: 1px solid rgba(217,119,6,.25);
    border-left: 3px solid #d97706;
    border-radius: 0;
    padding: 11px 14px;
    font-family: 'Inter',sans-serif;
    font-size: .82rem;
    color: #1a1414;
    margin-top: 12px;
  }
  .admin-note-box svg { color: #d97706; flex-shrink: 0; margin-top: 2px; }

  /* ── Actions footer ───────────────────────────────────────── */
  .tc-actions {
    display: flex;
    gap: 14px;
    align-items: flex-end;
    flex-wrap: wrap;
    padding: 14px 22px;
    border-top: 1px solid rgba(26,20,20,.08);
    background: rgba(44,106,84,.03);
  }
  .tc-note-wrap { flex: 1; min-width: 220px; }
  .tc-note-label {
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .58rem;
    font-weight: 800;
    color: rgba(26,20,20,.55);
    display: block;
    margin-bottom: 6px;
    text-transform: uppercase;
    letter-spacing: 1.2px;
  }
  .tc-note-input {
    width: 100%;
    padding: 9px 13px;
    border: 1.5px solid rgba(26,20,20,.15);
    border-radius: 0;
    background: #fff;
    font-family: 'Inter',sans-serif;
    font-size: .84rem;
    color: #1a1414;
    resize: none;
    outline: none;
    transition: border-color .18s, box-shadow .18s;
  }
  .tc-note-input:focus { border-color: #c0654a; box-shadow: 0 0 0 3px rgba(192,101,74,.12); }
  .tc-note-input::placeholder { color: rgba(26,20,20,.4); }

  /* Editorial action buttons */
  .tc-actions .btn{
    height:40px; padding:0 22px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.68rem; font-weight:900; letter-spacing:.7px; text-transform:uppercase;
    border-radius:0;
    display:inline-flex; align-items:center; gap:7px;
    transition: transform .15s, box-shadow .15s;
    border:1px solid;
    cursor:pointer;
  }
  .tc-actions .btn-primary{
    background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%) !important;
    border-color:#1f5742 !important;
    border-bottom:3px solid #c0654a !important;
    color:#FAF9F5 !important;
    box-shadow: 0 4px 10px rgba(44,106,84,.25);
  }
  .tc-actions .btn-primary:hover{
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(44,106,84,.4);
  }
  .tc-actions .btn-primary:active{ transform:translateY(0); }
  .tc-actions .btn-danger{
    background: linear-gradient(180deg,#c0654a 0%,#8a3d27 100%) !important;
    border-color:#8a3d27 !important;
    border-bottom:3px solid #FFD79E !important;
    color:#FAF9F5 !important;
    box-shadow: 0 4px 10px rgba(192,101,74,.28);
  }
  .tc-actions .btn-danger:hover{
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(192,101,74,.45);
  }
  .tc-actions .btn-danger:active{ transform:translateY(0); }

  /* ── Empty state ──────────────────────────────────────────── */
  .at-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 54px 24px;
    text-align: center;
    background: #fff;
    border: 1px dashed rgba(44,106,84,.3);
    border-left: 3px solid #2c6a54;
    border-radius: 0;
    box-shadow: 0 1px 2px rgba(0,0,0,.03);
  }
  .at-empty-icon {
    width: 64px; height: 64px;
    border-radius: 0;
    background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border-bottom: 3px solid #c0654a;
    display: flex; align-items: center; justify-content: center;
    margin-bottom: 14px;
    box-shadow: 0 6px 14px rgba(44,106,84,.18);
  }
  .at-empty-icon svg { width: 26px; height: 26px; color: #FFD79E; filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25)); }
  .at-empty h3 { font-family: 'Plus Jakarta Sans',sans-serif; font-size: 1.05rem; font-weight: 900; color: #1a1414; margin-bottom: 6px; letter-spacing:-.2px; }
  .at-empty p  { font-family:'Inter',sans-serif; font-size: .84rem; color: rgba(26,20,20,.6); }

  /* Flash alert — editorial */
  .at-flash {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 11px 16px;
    border-radius: 0;
    font-family:'Inter',sans-serif;
    font-size: .86rem;
    font-weight: 600;
    margin-bottom: 16px;
  }
  .at-flash.ok  { background: rgba(44,106,84,.06); border: 1px solid rgba(44,106,84,.25); border-left: 3px solid #2c6a54; color: #1a1414; }
  .at-flash.ok svg { color: #2c6a54; }
  .at-flash.warn { background: rgba(217,119,6,.06); border: 1px solid rgba(217,119,6,.25); border-left: 3px solid #d97706; color: #1a1414; }
  .at-flash.warn svg { color: #d97706; }

  /* ── Mobile (≤768px) ─────────────────────────────────────── */
  @media(max-width:768px){
    /* Filter tabs — horizontal scroll instead of wrap */
    .at-tabs{flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;margin:0 -16px 16px;padding:0 16px}
    .at-tabs::-webkit-scrollbar{display:none}
    .at-tab{flex-shrink:0;padding:7px 14px;font-size:.76rem;gap:5px}

    /* Tender cards */
    .tc-body{padding:14px 16px}
    .detail-grid{grid-template-columns:repeat(2,1fr);gap:10px;margin-bottom:12px}
    .detail-label{font-size:.6rem;letter-spacing:.4px}
    .detail-val{font-size:.8rem}

    /* Card head with title + status pill */
    .tc-head h3,.tc-head h2{font-size:1rem !important;line-height:1.3 !important}

    /* Footer actions — full width buttons */
    .tc-actions{flex-direction:column;align-items:stretch;padding:14px 16px;gap:10px}
    .tc-note-wrap{min-width:0;width:100%}
    .tc-actions form,
    .tc-actions .btn{width:100%}
    .tc-actions button{width:100%;justify-content:center}
  }
  @media(max-width:480px){
    .detail-grid{grid-template-columns:1fr}
  }
  </style>
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <h1 class="topbar-title" style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;color:var(--ink);margin:0;">Tender Approvals</h1>
          <p style="font-size:.76rem;color:var(--ink-3);margin-top:1px;">
            <?= $counts['pending'] ?> pending review
          </p>
        </div>
      </div>
      <div class="topbar-right">
        <?php if ($counts['pending'] > 0): ?>
        <span class="hide-on-mobile" style="display:inline-flex;align-items:center;gap:6px;background:rgba(217,119,6,.08);border:1px solid rgba(217,119,6,.3);border-left:3px solid #d97706;border-radius:0;padding:5px 12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;color:#1a1414;">
          <i data-lucide="clock" style="width:13px;height:13px;color:#d97706;"></i>
          <?= $counts['pending'] ?> awaiting action
        </span>
        <?php endif; ?>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="at-flash <?= $flash['type'] === 'success' ? 'ok' : 'warn' ?>">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:17px;height:17px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- ── Filter tabs ────────────────────────────────────── -->
      <div class="at-tabs">
        <?php
        $tabIcons  = ['pending' => 'clock', 'live' => 'radio', 'rejected' => 'x-circle'];
        $tabColors = ['pending' => 'warn',  'live' => 'ok',    'rejected' => 'err'];
        foreach ($filterConfig as $f => $cfg): ?>
        <a href="?filter=<?= $f ?>" class="at-tab <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $cfg['icon'] ?>" style="width:14px;height:14px;"></i>
          <?= $cfg['label'] ?>
          <span class="at-tab-count"><?= $counts[$f] ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- ── Search form ────────────────────────────────────── -->
      <form method="GET" style="margin-bottom:20px;display:flex;gap:10px;align-items:center;">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <div style="flex:1;position:relative;max-width:500px;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:#c0654a;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" name="q" placeholder="Search Tender ID (GDTEN...), title, client, city…" value="<?= e($q) ?>" style="width:100%;padding:10px 14px 10px 38px;border:1px solid rgba(44,106,84,.2);border-radius:4px;outline:none;font-family:'Inter',sans-serif;font-size:.85rem;color:#1a1414;">
        </div>
        <button type="submit" style="padding:9px 18px;background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FFD79E;border:1px solid #1f5742;border-bottom:3px solid #c0654a;border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.7rem;text-transform:uppercase;letter-spacing:1px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;"><i data-lucide="search" style="width:14px;height:14px"></i> Search</button>
        <?php if ($q !== ''): ?>
          <a href="?filter=<?= e($filter) ?>" style="padding:10px 16px;background:rgba(192,101,74,.1);color:#c0654a;border-radius:4px;text-decoration:none;font-weight:700;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;text-transform:uppercase;letter-spacing:1px;border:1px solid rgba(192,101,74,.2);">Clear</a>
        <?php endif; ?>
      </form>

      <!-- ── Empty state ────────────────────────────────────── -->
      <?php if (empty($tenders)): ?>
      <div class="at-empty">
        <div class="at-empty-icon">
          <i data-lucide="check-circle-2"></i>
        </div>
        <h3>All clear!</h3>
        <p>No <?= $filter ?> tenders right now.</p>
      </div>

      <?php else: foreach ($tenders as $t): ?>
      <!-- ── Tender Card ────────────────────────────────────── -->
      <div id="t<?= $t['id'] ?>" class="tender-card <?= $t['is_high_ticket'] ? 'is-high-ticket' : '' ?>">

        <!-- Header -->
        <?php $hdClass = $t['is_high_ticket'] ? 'tc-head-ht' : 'tc-head-' . $filter; ?>
        <div class="tc-head <?= $hdClass ?>">
          <div class="tc-head-left">
            <span class="tc-head-icon"><i data-lucide="<?= $t['is_high_ticket'] ? 'crown' : 'file-text' ?>"></i></span>
            <span class="tc-title"><?= e($t['title']) ?></span>
            <?php if ($t['is_high_ticket']): ?>
            <span class="ht-badge">
              <i data-lucide="zap" style="width:10px;height:10px;"></i> High-Ticket
            </span>
            <?php endif; ?>
            <span class="status-pill">
              <i data-lucide="<?= $filterConfig[$filter]['icon'] ?>" style="width:11px;height:11px;"></i>
              <?= ucfirst($filter) ?>
            </span>
          </div>
          <div class="tc-meta">
            Tender ID: <?= e(strtoupper($t['public_id'])) ?> &middot; <?= date('d M Y', strtotime($t['created_at'])) ?>
          </div>
        </div>

        <!-- Body -->
        <div class="tc-body">
          <div class="detail-grid">
            <div class="detail-item">
              <div class="detail-label">Client</div>
              <div class="detail-val"><?= e($t['company_name']) ?></div>
              <div class="detail-sub"><?= e($t['email']) ?><br><?= e($t['phone'] ?: '') ?></div>
            </div>
            <div class="detail-item">
              <div class="detail-label">Type & Category</div>
              <div class="detail-val"><?= e($t['security_type']) ?></div>
              <div class="detail-sub"><?= ucfirst($t['tender_type']) ?> Basis</div>
            </div>
            <div class="detail-item">
              <div class="detail-label">Location</div>
              <div class="detail-val"><?= e($t['city']) ?><?= $t['state'] ? ', ' . e($t['state']) : '' ?><?= !empty($t['pincode']) ? ' - ' . e($t['pincode']) : '' ?></div>
            </div>
            <div class="detail-item budget">
              <div class="detail-label">Budget / Month</div>
              <div class="detail-val mono">
                <?= formatBudgetRange($t['value_min'], $t['value_max']) ?>
              </div>
            </div>
            <div class="detail-item">
              <div class="detail-label">Guards</div>
              <div class="detail-val"><?= (int)$t['num_guards'] ?> Guards</div>
            </div>
            <?php if ((int)$t['duration_months'] > 0): ?>
            <div class="detail-item">
              <div class="detail-label">Duration</div>
              <div class="detail-val"><?= (int)$t['duration_months'] ?> month<?= (int)$t['duration_months'] === 1 ? '' : 's' ?></div>
            </div>
            <?php endif; ?>
            <div class="detail-item">
              <div class="detail-label">Start Date</div>
              <div class="detail-val"><?= $t['start_date'] ? date('d M Y', strtotime($t['start_date'])) : '—' ?></div>
            </div>
            <div class="detail-item">
              <div class="detail-label">Bid Deadline</div>
              <div class="detail-val"><?= date('d M Y', strtotime($t['deadline'])) ?></div>
            </div>
            <?php if (!empty($t['doc_path'])): ?>
            <div class="detail-item">
              <div class="detail-label">Attached Document</div>
              <div class="detail-val">
                <a href="<?= e(uploadUrl($t['doc_path'])) ?>" target="_blank" style="color:#2c6a54;font-weight:700;text-decoration:underline;display:inline-flex;align-items:center;gap:4px">
                  <i data-lucide="paperclip" style="width:12px;height:12px"></i> View File
                </a>
              </div>
            </div>
            <?php endif; ?>
          </div>

          <?php if (!empty($t['description'])): ?>
          <div style="margin-bottom:14px;padding-bottom:14px;border-bottom:1px dashed rgba(26,20,20,.1)">
            <div class="detail-label" style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;color:rgba(26,20,20,.55);text-transform:uppercase;letter-spacing:1.2px;margin-bottom:6px;">Description</div>
            <p style="margin:0;font-size:.84rem;color:#1a1414;line-height:1.6"><?= nl2br(e($t['description'])) ?></p>
          </div>
          <?php endif; ?>

          <?php if (!empty($t['special_req'])):
            // Parse the auto-generated meta string via the shared helper so admin
            // and the agency-facing pages always render identical tender details.
            $meta          = parseTenderMeta($t['special_req']);
            $tenderTag     = $meta['tag'];
            $headChips     = $meta['chips'];
            $scheduleHead  = $meta['scheduleHead'];
            $parsedRows    = $meta['rows'];
            $parseOk       = $meta['parseOk'];
            $totalAmt      = $meta['totalAmt'];
            $baseNum       = $meta['base'];
            $gstNum        = $meta['gst'];
            $grandNum      = $meta['grand'];
            $gstIncluded   = $meta['gstIncluded'];
            $moSuffix      = $meta['isMonthly'] ? ' /mo' : '';
            $showBreakdown = !empty($parsedRows) && $baseNum > 0;
          ?>
          <div class="special-req-box">
            <div class="detail-label" style="margin-bottom:10px;">Special Requirements</div>
            <div class="sr-chips">
              <?php if ($tenderTag): ?>
                <span class="sr-chip sr-chip-tag"><i data-lucide="briefcase" style="width:11px;height:11px;"></i> <?= e($tenderTag) ?></span>
              <?php endif; ?>
              <?php foreach ($headChips as $c): if($c==='') continue;
                $isGst  = stripos($c, 'GST') !== false;
                $isFood = stripos($c, 'Food') !== false || stripos($c, 'Stay') !== false;
                $icon   = $isGst ? 'percent' : ($isFood ? 'utensils' : 'tag');
              ?>
                <span class="sr-chip"><i data-lucide="<?= $icon ?>" style="width:11px;height:11px;"></i> <?= e($c) ?></span>
              <?php endforeach; ?>
            </div>

            <?php if (!empty($parsedRows)): ?>
              <?php if ($scheduleHead): ?>
                <div class="sr-sched-head"><i data-lucide="calendar-days" style="width:13px;height:13px;"></i> Requirement Details — <?= e($scheduleHead) ?></div>
              <?php endif; ?>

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

              <?php if ($showBreakdown): ?>
                <div class="sr-pay">
                  <div class="sr-pay-row">
                    <span class="sr-pay-lbl">Base Amount<small>(services, GST-exclusive)</small></span>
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
                    <span class="sr-pay-amt">Excluded — agencies add 18% separately</span>
                  </div>
                  <?php endif; ?>
                  <div class="sr-pay-row sr-pay-grand">
                    <span class="sr-pay-lbl"><i data-lucide="indian-rupee" style="width:15px;height:15px;"></i> Grand Total<?= $gstIncluded ? ' (incl. GST)' : '' ?></span>
                    <span class="sr-pay-amt">₹<?= number_format($grandNum) ?><?= e($moSuffix) ?></span>
                  </div>
                </div>
              <?php elseif ($totalAmt): ?>
                <div class="sr-total"><i data-lucide="indian-rupee" style="width:14px;height:14px;"></i> Grand <?= e($totalAmt) ?></div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <?php if (!empty($t['admin_note'])): ?>
          <div class="admin-note-box">
            <i data-lucide="sticky-note" style="width:15px;height:15px;"></i>
            <span><strong>Previous Admin Note:</strong> <?= e($t['admin_note']) ?></span>
          </div>
          <?php endif; ?>
        </div>

        <!-- Actions (pending only) -->
        <?php if ($filter === 'pending'): ?>
        <div class="tc-actions">
          <div class="tc-note-wrap">
            <label class="tc-note-label">Note to client (optional)</label>
            <textarea id="note-<?= $t['id'] ?>" class="tc-note-input" rows="2"
                      placeholder="Approval message or reason for rejection…"></textarea>
          </div>
          <div style="display:flex;gap:10px;flex-shrink:0;">
            <form method="POST" action="approve_tenders.php">
              <?= csrfField() ?>
              <input type="hidden" name="tender_id" value="<?= $t['id'] ?>">
              <input type="hidden" name="action" value="approve">
              <input type="hidden" name="admin_note" id="note_app_<?= $t['id'] ?>">
              <button type="submit" class="btn btn-primary"
                      onclick="document.getElementById('note_app_<?= $t['id'] ?>').value=document.getElementById('note-<?= $t['id'] ?>').value">
                <i data-lucide="check-circle-2" style="width:15px;height:15px;"></i> Approve &amp; Go Live
              </button>
            </form>
            <form method="POST" action="approve_tenders.php"
                  onsubmit="return confirm('Reject this tender? An email will be sent to the client.')">
              <?= csrfField() ?>
              <input type="hidden" name="tender_id" value="<?= $t['id'] ?>">
              <input type="hidden" name="action" value="reject">
              <input type="hidden" name="admin_note" id="note_rej_<?= $t['id'] ?>">
              <button type="submit" class="btn btn-danger"
                      onclick="document.getElementById('note_rej_<?= $t['id'] ?>').value=document.getElementById('note-<?= $t['id'] ?>').value">
                <i data-lucide="x-circle" style="width:15px;height:15px;"></i> Reject
              </button>
            </form>
          </div>
        </div>
        <?php endif; ?>

      </div>
      <?php endforeach; endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script>
/* Sidebar toggle is provided by admin/includes/sidebar.php (embedded script).
   Legacy inline duplicate was double-binding and cancelling toggles. */
if (typeof lucide !== 'undefined') lucide.createIcons();
</script>
<?php if (isset($_GET['highlight'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var el = document.getElementById('t<?= (int)$_GET['highlight'] ?>');
  if (el) { el.scrollIntoView({behavior:'smooth',block:'center'}); el.style.outline='2px solid var(--accent)'; }
});
</script>
<?php endif; ?>
</body>
</html>

