<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin,manager');

$db = getDB();

$action = $_GET['action'] ?? '';
$userId = (int)($_GET['id'] ?? 0);

if ($action && $userId) {
    $user = $db->prepare("SELECT * FROM users WHERE id = ? AND role != 'admin'");
    $user->execute([$userId]); $user = $user->fetch();

    if ($user) {
        switch ($action) {
            case 'verify':
                // Keep the approval workflow (migration 012) in sync so the
                // User Verification queue and this page never disagree.
                if (function_exists('ensureApprovalColumns')) { ensureApprovalColumns(); }
                $db->prepare("UPDATE users SET verified=1, is_approved=1, approval_status='approved', approved_by=?, approved_at=NOW(), rejected_at=NULL, rejected_reason=NULL WHERE id=?")->execute([currentUserId(), $userId]);
                // If this is a vendor — also activate their public listing
                if ($user['role'] === 'vendor') {
                    $db->prepare("UPDATE vendors SET status='active' WHERE user_id=?")->execute([$userId]);
                }
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'verify_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                $verbDest = $user['role']==='client' ? 'post tenders'
                          : ($user['role']==='vendor' ? 'manage your public vendor listing'
                          : 'browse and bid on tenders');
                sendMail($user['email'], 'Account Verified — GooseDock',
                    "<p>Hi {$user['name']}, your GooseDock account has been <strong>verified</strong>.</p>
                     <p>You can now {$verbDest}.</p>
                     <p><a href='" . APP_URL . "/index.php'>Log In Now</a></p>");
                $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,'Your account has been verified. You can now log in.','account_verified',?)")->execute([$userId, APP_URL.'/index.php']);
                setFlash('success', "User {$user['name']} verified. Email sent.");
                break;
            case 'suspend':
                $db->prepare("UPDATE users SET status='suspended' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'suspend_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                setFlash('warning', "User {$user['name']} suspended.");
                break;
            case 'ban':
                $db->prepare("UPDATE users SET status='banned' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'ban_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                setFlash('danger', "User {$user['name']} banned.");
                break;
            case 'unban':
                $db->prepare("UPDATE users SET status='active' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'unban_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                setFlash('success', "User {$user['name']} reinstated.");
                break;
            case 'upgrade':
                $db->prepare("UPDATE users SET plan_type='premium' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'upgrade_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                sendMail($user['email'], 'You\'ve Been Upgraded to Premium — GooseDock',
                    "<p>Hi {$user['name']}, your account has been upgraded to <strong>Premium</strong>.</p>
                     <p>You now enjoy unlimited " . ($user['role']==='client'?'tender posting':'bid applications') . ", 1% commission rate, and priority listing.</p>");
                $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'Your account has been upgraded to Premium!','premium_upgraded')")->execute([$userId]);
                setFlash('success', "User {$user['name']} upgraded to Premium. Email sent.");
                break;
            case 'confirm_vendor_payment':
                /* Mark the ₹3,400 vendor listing fee as PAID (admin verified the UPI). */
                if ($user['role'] !== 'vendor') { setFlash('danger', 'Payment confirmation is only for vendors.'); break; }
                try {
                    $db->prepare("UPDATE vendors SET listing_fee_paid=1, listing_fee_paid_at=NOW() WHERE user_id=?")->execute([$userId]);
                } catch (Throwable $e) {
                    setFlash('danger', 'Migration 008_vendor_payment_tracking.sql not yet run on this DB.');
                    break;
                }
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'confirm_vendor_payment','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                sendMail($user['email'], 'Listing Fee Confirmed — GooseDock',
                    "<p>Hi {$user['name']}, we've confirmed receipt of your ₹3,400 vendor-listing fee.</p>
                     <p>Your vendor profile is now eligible to go live as soon as your account is verified.</p>");
                $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'Your ₹3,400 listing fee has been confirmed.','vendor_payment_confirmed')")->execute([$userId]);
                setFlash('success', "Vendor payment confirmed for {$user['name']}.");
                break;
            case 'revoke_vendor_payment':
                if ($user['role'] !== 'vendor') { setFlash('danger', 'Only vendors have a listing-fee record.'); break; }
                try {
                    $db->prepare("UPDATE vendors SET listing_fee_paid=0, listing_fee_paid_at=NULL WHERE user_id=?")->execute([$userId]);
                } catch (Throwable $e) {
                    setFlash('danger', 'Migration 008_vendor_payment_tracking.sql not yet run on this DB.');
                    break;
                }
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'revoke_vendor_payment','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                setFlash('warning', "Vendor payment unmarked for {$user['name']}.");
                break;
            case 'delete':
                /* Hard delete — also wipes related rows via FK ON DELETE CASCADE.
                   Confirm token in querystring + audit log captures who/when. */
                $confirm = (string)($_GET['confirm'] ?? '');
                if ($confirm !== 'yes') {
                    setFlash('danger', 'Delete confirmation missing.');
                    break;
                }
                // Snapshot identity for audit log + flash before deletion
                $delName  = $user['name'];
                $delEmail = $user['email'];
                $delRole  = $user['role'];
                // Audit log FIRST (FK to users → admin_id, so admin must exist; user being deleted is safe)
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,notes,ip_address) VALUES (?,'delete_user','user',?,?,?)")
                    ->execute([currentUserId(),$userId, "Deleted {$delRole} {$delName} <{$delEmail}>", $_SERVER['REMOTE_ADDR']]);
                // Cascade-delete: most tables already have ON DELETE CASCADE FK to users.
                // Tables that may NOT cascade — clean them up first to be safe.
                try {
                    $db->prepare("DELETE FROM bids WHERE agency_id=?")->execute([$userId]);
                    $db->prepare("DELETE FROM tenders WHERE client_id=?")->execute([$userId]);
                    $db->prepare("DELETE FROM clients WHERE user_id=?")->execute([$userId]);
                    $db->prepare("DELETE FROM agencies WHERE user_id=?")->execute([$userId]);
                    $db->prepare("DELETE FROM vendors WHERE user_id=?")->execute([$userId]);
                    $db->prepare("DELETE FROM notifications WHERE user_id=?")->execute([$userId]);
                    $db->prepare("DELETE FROM upgrade_requests WHERE user_id=?")->execute([$userId]);
                    $db->prepare("DELETE FROM accepted_deals WHERE client_id=? OR agency_id=?")->execute([$userId,$userId]);
                    $db->prepare("DELETE FROM commissions WHERE payer_id=?")->execute([$userId]);
                } catch (Throwable $e) { /* tables may not exist on every install */ }
                // Finally remove the user row
                $db->prepare("DELETE FROM users WHERE id=? AND role <> 'admin'")->execute([$userId]);
                setFlash('success', "User {$delName} <{$delEmail}> deleted permanently.");
                break;
        }
    }
    header('Location: users.php'); exit;
}

$filter = $_GET['filter'] ?? 'all';
$role   = $_GET['role']   ?? 'all';
$search = trim($_GET['search'] ?? '');

$where = "WHERE u.role != 'admin'";
if ($filter === 'pending')   $where .= " AND u.verified = 0";
if ($filter === 'suspended') $where .= " AND u.status = 'suspended'";
if ($filter === 'banned')    $where .= " AND u.status = 'banned'";
if ($filter === 'premium')   $where .= " AND u.plan_type = 'premium'";
if ($role === 'client')      $where .= " AND u.role = 'client'";
if ($role === 'agency')      $where .= " AND u.role = 'agency'";
if ($search) {
    $s = $db->quote('%' . $search . '%');
    $where .= " AND (u.name LIKE $s OR u.email LIKE $s OR u.agency_pin LIKE $s OR u.public_id LIKE $s)";
}

// Listing-fee tracking columns added in migration 008. Detect at runtime so older DBs don't break.
$hasVendorFee = false;
try {
    $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='vendors' AND column_name='listing_fee_paid'");
    $st->execute(); $hasVendorFee = (bool)$st->fetchColumn();
} catch (Throwable $e) { $hasVendorFee = false; }
$vendorPaymentCols = $hasVendorFee
    ? ", v.listing_fee_paid AS vendor_fee_paid, v.listing_fee_paid_at AS vendor_fee_paid_at, v.listing_fee AS vendor_fee_amount"
    : ", NULL AS vendor_fee_paid, NULL AS vendor_fee_paid_at, 3400 AS vendor_fee_amount";

// PSARA doc column added in migration 004. Detect at runtime.
$hasPsaraDoc = false;
try {
    $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='agencies' AND column_name='psara_doc_path'");
    $st->execute(); $hasPsaraDoc = (bool)$st->fetchColumn();
} catch (Throwable $e) { $hasPsaraDoc = false; }
$agencyPsaraDocCol = $hasPsaraDoc ? "a.psara_doc_path AS agency_psara_doc" : "NULL AS agency_psara_doc";

$users = $db->query(
    "SELECT u.id, u.name, u.email, u.role, u.plan_type, u.verified, u.status, u.created_at,
            u.phone, u.public_id, u.agency_pin,
            COALESCE(c.company_name, a.agency_name, v.name) AS company,
            COALESCE(a.city, v.city, '') AS city,
            a.state AS agency_state, a.license_no AS agency_license, a.gst_no AS agency_gst,
            a.contact_phone AS agency_phone, a.contact_email AS agency_email, a.website AS agency_website,
            a.bio AS agency_bio, a.services_offered AS agency_services, a.coverage_areas AS agency_coverage,
            a.founded_year AS agency_founded, a.employee_count AS agency_team,
            a.doc_path AS agency_doc, $agencyPsaraDocCol,
            c.address AS client_address, c.contact_person AS client_contact, c.gst_no AS client_gst,
            c.doc_path AS client_doc,
            v.category AS vendor_category, v.phone AS vendor_phone, v.email AS vendor_email,
            v.website AS vendor_website, v.tagline AS vendor_tagline, v.description AS vendor_description,
            v.services AS vendor_services, v.state AS vendor_state, v.is_featured AS vendor_featured,
            v.address AS vendor_address, v.pincode AS vendor_pincode, v.gst_no AS vendor_gst,
            v.experience_years AS vendor_experience, v.logo_path AS vendor_logo,
            v.status AS vendor_status, v.public_id AS vendor_pid
            $vendorPaymentCols
     FROM users u
     LEFT JOIN clients  c ON c.user_id = u.id
     LEFT JOIN agencies a ON a.user_id = u.id
     LEFT JOIN vendors  v ON v.user_id = u.id
     $where
     ORDER BY u.verified ASC, u.created_at DESC"
)->fetchAll();

$pendingCount   = (int)$db->query("SELECT COUNT(*) FROM users WHERE verified=0 AND role!='admin'")->fetchColumn();
$suspendedCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE status='suspended' AND role!='admin'")->fetchColumn();
$totalCount     = (int)$db->query("SELECT COUNT(*) FROM users WHERE role!='admin'")->fetchColumn();
$premiumCount   = (int)$db->query("SELECT COUNT(*) FROM users WHERE plan_type='premium' AND role!='admin'")->fetchColumn();

$flash     = getFlash();
$activeNav = 'users';

$filterTabs = [
    'all'       => ['label' => 'All',       'count' => $totalCount,     'icon' => 'users'],
    'pending'   => ['label' => 'Pending',   'count' => $pendingCount,   'icon' => 'clock'],
    'premium'   => ['label' => 'Premium',   'count' => $premiumCount,   'icon' => 'star'],
    'suspended' => ['label' => 'Suspended', 'count' => $suspendedCount, 'icon' => 'pause-circle'],
    'banned'    => ['label' => 'Banned',    'count' => 0,               'icon' => 'ban'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>User Management — GooseDock Admin</title>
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
    margin-bottom: 18px;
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
  .at-count {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 20px; padding: 2px 7px;
    border-radius: 4px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .58rem; font-weight: 900; letter-spacing: 0;
    border: 1px solid rgba(26,20,20,.1);
    background: rgba(26,20,20,.06);
    color: rgba(26,20,20,.55);
  }
  .at-tab.active .at-count {
    background: #2c6a54;
    color: #FAF9F5;
    border-color: #2c6a54;
  }

  /* ── Search card ──────────────────────────────────────────── */
  .search-card {
    background: #fff;
    border: 1px solid rgba(26,20,20,.1);
    border-left: 3px solid #2c6a54;
    border-radius: 0;
    padding: 12px 14px;
    margin-bottom: 18px;
    box-shadow: 0 1px 2px rgba(0,0,0,.03);
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
  }
  .s-input-wrap {
    position: relative;
    flex: 1;
    min-width: 200px;
    display: flex;
    align-items: center;
  }
  .s-ico {
    position: absolute;
    left: 11px;
    color: rgba(26,20,20,.4);
    pointer-events: none;
    display: flex;
    align-items: center;
  }
  .s-ico svg { width: 14px; height: 14px; }
  .s-input {
    width: 100%;
    padding: 9px 12px 9px 34px;
    border: 1.5px solid rgba(26,20,20,.15);
    border-radius: 0;
    background: #fff;
    font-family: 'Inter',sans-serif;
    font-size: .84rem;
    color: #1a1414;
    outline: none;
    transition: border-color .17s, box-shadow .17s;
  }
  .s-input:focus { border-color: #c0654a; box-shadow: 0 0 0 3px rgba(192,101,74,.12); }
  .s-input::placeholder { color: rgba(26,20,20,.4); }
  .s-select {
    padding: 9px 32px 9px 12px;
    border: 1.5px solid rgba(26,20,20,.15);
    border-radius: 0;
    background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2394A3B8' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E") no-repeat right 10px center;
    font-family: 'Inter',sans-serif;
    font-size: .84rem;
    color: #1a1414;
    outline: none;
    -webkit-appearance: none;
    appearance: none;
    min-width: 130px;
    transition: border-color .17s, box-shadow .17s;
  }
  .s-select:focus { border-color: #c0654a; box-shadow: 0 0 0 3px rgba(192,101,74,.12); }
  .btn-search {
    display: inline-flex; align-items: center; gap: 7px;
    background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    color: #FAF9F5;
    border: 1px solid #1f5742;
    border-bottom: 3px solid #c0654a;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .7rem; font-weight: 900; letter-spacing: .7px; text-transform: uppercase;
    padding: 9px 18px; border-radius: 0;
    cursor: pointer; box-shadow: 0 3px 8px rgba(44,106,84,.25);
    transition: transform .15s, box-shadow .15s; white-space: nowrap;
  }
  .btn-search:hover { transform: translateY(-1px); box-shadow: 0 5px 12px rgba(44,106,84,.4); }
  .btn-search svg { width: 13px; height: 13px; }
  .btn-reset-s {
    display: inline-flex; align-items: center; gap: 6px;
    background: #fff; color: #1a1414;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .7rem; font-weight: 800; letter-spacing: .5px; text-transform: uppercase;
    padding: 9px 14px; border-radius: 0;
    border: 1px solid rgba(26,20,20,.18); text-decoration: none;
    transition: all .15s; white-space: nowrap;
  }
  .btn-reset-s:hover { background: #1a1414; color: #fff; border-color: #1a1414; }
  .btn-reset-s svg { width: 13px; height: 13px; }

  /* ── Users table ──────────────────────────────────────────── */
  .users-table-wrap {
    background: #fff;
    border: 1px solid rgba(26,20,20,.1);
    border-radius: 0;
    box-shadow: 0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
    overflow: hidden;
  }
  .users-table {
    width: 100%;
    border-collapse: collapse;
    font-size: .84rem;
  }
  .users-table thead tr {
    background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border-bottom: 2px solid #c0654a;
  }
  .users-table th {
    padding: 11px 14px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .6rem;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 1.1px;
    color: #FAF9F5;
    text-align: left;
    white-space: nowrap;
  }
  .users-table tbody tr {
    border-bottom: 1px dashed rgba(26,20,20,.1);
    transition: background .15s;
  }
  .users-table tbody tr:last-child { border-bottom: none; }
  @media(min-width:769px){ .users-table tbody tr:nth-child(even) { background: #f6faf8; } }
  .users-table tbody tr:hover { background: #eef7f2; box-shadow: inset 3px 0 0 #2c6a54; }
  .users-table td { padding: 11px 14px; vertical-align: middle; }
  .u-id    { font-family: 'Plus Jakarta Sans',sans-serif; font-size: .72rem; color: rgba(26,20,20,.45); font-weight: 800; font-variant-numeric: tabular-nums; }
  .u-name  { font-family: 'Plus Jakarta Sans',sans-serif; font-size: .86rem; font-weight: 800; color: #1a1414; letter-spacing: -.1px; }
  .u-sub   { font-family: 'Inter',sans-serif; font-size: .72rem; color: rgba(26,20,20,.5); margin-top: 2px; }
  .u-email { font-family: 'Inter',sans-serif; font-size: .82rem; color: rgba(26,20,20,.65); }
  .u-date  { font-family: 'Plus Jakarta Sans',sans-serif; font-size: .72rem; color: rgba(26,20,20,.5); white-space: nowrap; font-weight: 600; }

  /* Badges — sharp editorial */
  .role-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 9px; border-radius: 4px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .58rem; font-weight: 900; text-transform: uppercase; letter-spacing: .7px;
  }
  .rb-client { background: rgba(44,106,84,.08); color: #2c6a54; border: 1px solid rgba(44,106,84,.28); }
  .rb-agency { background: rgba(192,101,74,.08); color: #c0654a; border: 1px solid rgba(192,101,74,.3); }

  .plan-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 9px; border-radius: 4px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .58rem; font-weight: 900; text-transform: uppercase; letter-spacing: .7px;
  }
  .pb-premium { background: rgba(255,217,158,.25); color: #7a5320; border: 1px solid rgba(255,217,158,.55); }
  .pb-normal  { background: rgba(26,20,20,.05); color: rgba(26,20,20,.55); border: 1px solid rgba(26,20,20,.12); }

  .chip {
    display: inline-flex; align-items: center; gap: 4px;
    font-family: 'Plus Jakarta Sans',sans-serif;
    font-size: .6rem; font-weight: 800; letter-spacing: .4px;
    padding: 3px 9px; border-radius: 4px;
    text-transform: uppercase;
  }
  .chip svg { width: 11px; height: 11px; }
  .chip-ok        { background: rgba(44,106,84,.08);  color: #2c6a54; border: 1px solid rgba(44,106,84,.28); }
  .chip-pending   { background: rgba(217,119,6,.08);  color: #d97706; border: 1px solid rgba(217,119,6,.3); }
  .chip-active    { background: rgba(44,106,84,.08);  color: #2c6a54; border: 1px solid rgba(44,106,84,.28); }
  .chip-suspended { background: rgba(192,101,74,.08); color: #c0654a; border: 1px solid rgba(192,101,74,.3); }
  .chip-banned    { background: rgba(220,38,38,.06);  color: #dc2626; border: 1px solid rgba(220,38,38,.25); }

  /* ── Action buttons — sharp editorial tiles with tooltips ─────────── */
  .action-row { display: flex; gap: 5px; flex-wrap: nowrap; align-items: center; justify-content: flex-end; }
  .act-btn {
    position: relative;
    display: inline-flex; align-items: center; justify-content: center;
    width: 32px; height: 32px;
    padding: 0;
    background: #fff;
    border: 1px solid rgba(26,20,20,.1);
    border-radius: 0;
    cursor: pointer; text-decoration: none;
    box-shadow: 0 1px 2px rgba(0,0,0,.03);
    transition: transform .15s, box-shadow .15s, background .15s, color .15s, border-color .15s;
  }
  .act-btn svg { width: 14px; height: 14px; flex-shrink: 0; }
  .act-btn span { display: none; }
  .act-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(0,0,0,.1);
  }
  .act-btn:active { transform: translateY(0); }
  /* Tooltip on hover (uses the title attribute via JS — falls back to ::after) */
  .act-btn::after {
    content: attr(title);
    position: absolute;
    bottom: calc(100% + 7px);
    left: 50%;
    transform: translateX(-50%) translateY(4px);
    background: #1a1414;
    color: #FFFEFA;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: .58rem;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
    padding: 4px 9px;
    white-space: nowrap;
    border-radius: 0;
    box-shadow: 0 6px 14px rgba(0,0,0,.22);
    opacity: 0; pointer-events: none;
    transition: opacity .18s, transform .18s;
    z-index: 100;
  }
  .act-btn::before {
    content: '';
    position: absolute;
    bottom: calc(100% + 1px);
    left: 50%;
    transform: translateX(-50%) translateY(4px);
    border: 4px solid transparent;
    border-top-color: #1a1414;
    opacity: 0; pointer-events: none;
    transition: opacity .18s, transform .18s;
    z-index: 100;
  }
  .act-btn:hover::after,
  .act-btn:hover::before {
    opacity: 1;
    transform: translateX(-50%) translateY(0);
  }

  /* Per-action color states (sage, gold, coral, deep-coral, sage-light, red) */
  .ab-verify    { color: #2c6a54; border-color: rgba(44,106,84,.32);  background: rgba(44,106,84,.06); }
  .ab-verify:hover    { background: #2c6a54; color: #fff; border-color: #2c6a54; }
  .ab-upgrade   { color: #b8721c; border-color: rgba(212,160,74,.42); background: rgba(212,160,74,.10); }
  .ab-upgrade:hover   { background: linear-gradient(135deg,#FFE89A,#C8A442); color: #4A3608; border-color: #8E7220; }
  .ab-suspend   { color: #c0654a; border-color: rgba(192,101,74,.32); background: rgba(192,101,74,.06); }
  .ab-suspend:hover   { background: #c0654a; color: #fff; border-color: #c0654a; }
  .ab-ban       { color: #b91c1c; border-color: rgba(220,38,38,.34);  background: rgba(220,38,38,.05); }
  .ab-ban:hover       { background: #b91c1c; color: #fff; border-color: #b91c1c; }
  .ab-reinstate { color: #2c6a54; border-color: rgba(44,106,84,.32);  background: rgba(44,106,84,.06); }
  .ab-reinstate:hover { background: #2c6a54; color: #fff; border-color: #2c6a54; }
  .ab-delete    { color: #991B1B; border-color: rgba(220,38,38,.42);  background: rgba(220,38,38,.06); }
  .ab-delete:hover    { background: #dc2626; color: #fff; border-color: #dc2626;
                        box-shadow: 0 8px 18px rgba(220,38,38,.42), 0 2px 4px rgba(0,0,0,.08); }

  /* If a button has visible label text (modal version), expand it */
  .um-btn .act-btn,
  .act-btn.has-label {
    width: auto; padding: 0 11px;
    border-radius: 0;
    gap: 6px;
  }
  .act-btn.has-label span { display: inline; font-size: .72rem; font-weight: 800; letter-spacing: .4px; text-transform: uppercase; }

  /* Compact phones */
  @media (max-width: 640px) {
    .act-btn { width: 30px; height: 30px; }
    .act-btn svg { width: 13px; height: 13px; }
    .action-row { gap: 4px; }
  }

  /* ── Manage Password button ──────────────────────────────── */
  .ab-passwd { color: #6d28d9; border-color: rgba(109,40,217,.3); background: rgba(109,40,217,.06); }
  .ab-passwd:hover { background: #6d28d9; color: #fff; border-color: #6d28d9; box-shadow: 0 4px 10px rgba(109,40,217,.3); }
  .ab-passwd.is-admin { color: rgba(26,20,20,.28); border-color: rgba(26,20,20,.1); background: rgba(26,20,20,.03); cursor: not-allowed; }
  .ab-passwd.is-admin:hover { transform: none; box-shadow: none; background: rgba(26,20,20,.03); color: rgba(26,20,20,.28); }

  /* Modal button style (in um-modal-foot) */
  .um-btn-passwd { background: linear-gradient(180deg,#6d28d9,#5b21b6); color: #fff; border-color: #5b21b6; box-shadow: 0 4px 10px rgba(109,40,217,.28); }
  .um-btn-passwd:hover { transform: translateY(-1px); box-shadow: 0 8px 16px rgba(109,40,217,.38); }

  /* Flash — editorial */
  .um-flash {
    display: flex; align-items: center; gap: 10px;
    padding: 11px 16px; border-radius: 0;
    font-family: 'Inter',sans-serif;
    font-size: .86rem; font-weight: 600; margin-bottom: 16px;
  }
  .um-flash.ok   { background: rgba(44,106,84,.06);  border: 1px solid rgba(44,106,84,.25);  border-left: 3px solid #2c6a54; color: #1a1414; }
  .um-flash.ok svg { color: #2c6a54; }
  .um-flash.warn { background: rgba(217,119,6,.06);  border: 1px solid rgba(217,119,6,.25);  border-left: 3px solid #d97706; color: #1a1414; }
  .um-flash.warn svg { color: #d97706; }
  .um-flash.err  { background: rgba(220,38,38,.05);  border: 1px solid rgba(220,38,38,.22);  border-left: 3px solid #dc2626; color: #1a1414; }
  .um-flash.err svg { color: #dc2626; }

  /* Empty — editorial */
  .um-empty {
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    padding: 54px 24px; text-align: center;
    background: #fff; border: 1px dashed rgba(44,106,84,.3);
    border-left: 3px solid #2c6a54;
    border-radius: 0; box-shadow: 0 1px 2px rgba(0,0,0,.03);
  }
  .um-empty-icon {
    width: 64px; height: 64px; border-radius: 0;
    background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    border-bottom: 3px solid #c0654a;
    display: flex; align-items: center; justify-content: center; margin-bottom: 14px;
    box-shadow: 0 6px 14px rgba(44,106,84,.18);
  }
  .um-empty-icon svg { width: 26px; height: 26px; color: #FFD79E; filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25)); }
  .um-empty h3 { font-family: 'Plus Jakarta Sans',sans-serif; font-size: 1.05rem; font-weight: 900; color: #1a1414; margin-bottom: 6px; letter-spacing:-.2px; }
  .um-empty p  { font-family:'Inter',sans-serif; font-size: .84rem; color: rgba(26,20,20,.6); }

  /* ── Mobile (≤768px) ───────────────────────────────────── */
  @media(max-width:768px){
    /* Filter tabs — horizontal scroll */
    .at-tabs{flex-wrap:nowrap !important;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;margin:0 -16px 14px;padding:0 16px}
    .at-tabs::-webkit-scrollbar{display:none}
    .at-tab{flex-shrink:0;padding:7px 12px;font-size:.74rem;gap:5px}

    /* Search + role filter card stacks tighter */
    .um-search{padding:10px !important;gap:6px !important;display:grid !important;grid-template-columns:1fr 1fr;gap:6px !important;margin-bottom:14px}
    .um-search input,.um-search select{height:36px;font-size:.82rem;width:100%;min-width:0}
    .um-search input[type="text"],.um-search > input,.um-search > .um-search-input-wrap{grid-column:1 / -1}
    .um-search button{grid-column:1;height:36px}
    .um-search a,.um-search .btn-reset,.um-search button[type="reset"]{grid-column:2;height:36px}

    /* Users table → card layout */
    .users-table-wrap{overflow-x:visible !important;border:none !important;background:transparent !important;box-shadow:none !important}
    .users-table{display:block !important;font-size:.85rem}
    .users-table thead{display:none !important}
    .users-table tbody{display:block !important}
    .users-table tbody tr{
      display:block !important;
      padding:12px 14px !important;
      border:1px solid rgba(0,0,0,.1) !important;
      border-left:3px solid #c0654a !important;
      margin-bottom:10px !important;
      background:#fff !important;
      box-shadow:0 2px 6px rgba(44,106,84,.04);
    }
    .users-table tbody tr:hover{background:#fff !important}
    .users-table td{display:block !important;padding:0 !important;border:0 !important;line-height:1.4}
    /* First cell (#row number) → tiny corner label */
    .users-table td:first-child{
      display:inline-block !important;
      font-size:.62rem !important;
      color:rgba(26,20,20,.4);
      margin-bottom:4px;
      letter-spacing:.5px;
    }
    /* Second cell (name + company) → full-width title */
    .users-table td:nth-child(2){
      font-size:.92rem !important;
      font-weight:700 !important;
      color:#1a1414 !important;
      margin-bottom:6px;
      padding-bottom:6px !important;
      border-bottom:1px dashed rgba(26,20,20,.1) !important;
    }
    /* Remaining cells inline-flex */
    .users-table td:nth-child(n+3){
      display:inline-flex !important;
      align-items:center;
      flex-wrap:wrap;
      margin:3px 10px 3px 0;
      font-size:.78rem;
      word-break:break-word;
    }
    /* Last cell = actions, full row, right-aligned */
    .users-table td:last-child{
      display:flex !important;
      justify-content:flex-end !important;
      width:100%;
      margin-top:8px;
      padding-top:8px !important;
      border-top:1px dashed rgba(26,20,20,.08) !important;
    }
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
          <h1 class="topbar-title" style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;color:var(--ink);margin:0;">User Management</h1>
          <p style="font-size:.76rem;color:var(--ink-3);margin-top:1px;"><?= $totalCount ?> total users</p>
        </div>
      </div>
      <div class="topbar-right">
        <?php if ($pendingCount > 0): ?>
        <span class="hide-on-mobile" style="display:inline-flex;align-items:center;gap:6px;background:var(--warn-pale);border:1px solid var(--warn-border);border-radius:var(--r-full);padding:5px 12px;font-size:.76rem;font-weight:700;color:#c0654a;">
          <i data-lucide="clock" style="width:13px;height:13px;color:var(--warn);"></i>
          <?= $pendingCount ?> pending verification
        </span>
        <?php endif; ?>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <?php
        $ftype = match($flash['type']) { 'success' => 'ok', 'warning' => 'warn', default => 'err' };
        $ficon = match($flash['type']) { 'success' => 'check-circle-2', 'warning' => 'alert-triangle', default => 'x-circle' };
      ?>
      <div class="um-flash <?= $ftype ?>">
        <i data-lucide="<?= $ficon ?>" style="width:17px;height:17px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- ── Filter tabs ─────────────────────────────────────── -->
      <div class="at-tabs">
        <?php foreach ($filterTabs as $f => $cfg): ?>
        <a href="?filter=<?= $f ?>" class="at-tab <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $cfg['icon'] ?>" style="width:13px;height:13px;"></i>
          <?= $cfg['label'] ?>
          <?php if ($cfg['count'] > 0 || $f === 'all'): ?>
          <span class="at-count"><?= $cfg['count'] ?></span>
          <?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- ── Search bar ──────────────────────────────────────── -->
      <form method="GET">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <div class="search-card">
          <div class="s-input-wrap">
            <span class="s-ico"><i data-lucide="search"></i></span>
            <input type="text" name="search" class="s-input"
                   placeholder="Search name or email…" value="<?= e($search) ?>">
          </div>
          <select name="role" class="s-select">
            <option value="all"    <?= $role==='all'    ? 'selected' : '' ?>>All Roles</option>
            <option value="client" <?= $role==='client' ? 'selected' : '' ?>>Clients</option>
            <option value="agency" <?= $role==='agency' ? 'selected' : '' ?>>Agencies</option>
          </select>
          <button type="submit" class="btn-search">
            <i data-lucide="search"></i> Search
          </button>
          <a href="users.php" class="btn-reset-s">
            <i data-lucide="x"></i> Reset
          </a>
        </div>
      </form>

      <!-- ── Users table ─────────────────────────────────────── -->
      <?php if (empty($users)): ?>
      <div class="um-empty">
        <div class="um-empty-icon"><i data-lucide="users" style="width:26px;height:26px;color:var(--accent);"></i></div>
        <h3>No users found</h3>
        <p>Try adjusting your search or filter.</p>
      </div>

      <?php else: ?>
      <div class="users-table-wrap">
        <table class="users-table">
          <thead>
            <tr>
              <th>#</th>
              <th>Name / Company</th>
              <th>Email</th>
              <th>Role</th>
              <th>Plan</th>
              <th>Verified</th>
              <th>Status</th>
              <th>Joined</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $u): ?>
            <tr class="user-row" data-user='<?= e(json_encode($u, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS)) ?>'
                onclick="if(!event.target.closest('a,button,form,.action-row'))openUserModal(this)"
                style="cursor:pointer;">
              <td><span class="u-id"><?= $u['id'] ?></span></td>
              <td>
                <div class="u-name"><?= e($u['name']) ?></div>
                <?php if ($u['company']): ?>
                <div class="u-sub"><?= e($u['company']) ?><?= $u['city'] ? ' · ' . e($u['city']) : '' ?></div>
                <?php endif; ?>
              </td>
              <td><span class="u-email"><?= e($u['email']) ?></span></td>
              <td>
                <span class="role-badge <?= $u['role'] === 'client' ? 'rb-client' : 'rb-agency' ?>">
                  <?= ucfirst($u['role']) ?>
                </span>
              </td>
              <td>
                <?php if ($u['plan_type'] === 'premium'): ?>
                <span class="plan-badge pb-premium">
                  <i data-lucide="star" style="width:11px;height:11px;fill:currentColor;"></i> Premium
                </span>
                <?php else: ?>
                <span class="plan-badge pb-normal">Normal</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($u['verified']): ?>
                <span class="chip chip-ok">
                  <i data-lucide="check-circle-2" style="width:12px;height:12px;"></i> Verified
                </span>
                <?php else: ?>
                <span class="chip chip-pending">
                  <i data-lucide="clock" style="width:12px;height:12px;"></i> Pending
                </span>
                <?php endif; ?>
              </td>
              <td>
                <span class="chip chip-<?= $u['status'] ?>">
                  <?= ucfirst($u['status']) ?>
                </span>
              </td>
              <td><span class="u-date"><?= date('d M Y', strtotime($u['created_at'])) ?></span></td>
              <td>
                <div class="action-row">
                  <?php if (!$u['verified']): ?>
                  <a href="?action=verify&id=<?= $u['id'] ?>" class="act-btn ab-verify"
                     title="Verify"
                     onclick="return confirm('Verify <?= e(addslashes($u['name'])) ?>?')">
                    <i data-lucide="check-circle-2"></i>
                  </a>
                  <?php endif; ?>
                  <?php /* Upgrade-to-Premium only applies to AGENCIES (Premium plan = unlimited bids + 1% commission).
                          Clients & vendors don't have a premium tier. */ ?>
                  <?php if ($u['role'] === 'agency' && $u['plan_type'] === 'normal'): ?>
                  <a href="?action=upgrade&id=<?= $u['id'] ?>" class="act-btn ab-upgrade"
                     title="Upgrade to Premium"
                     onclick="return confirm('Upgrade <?= e(addslashes($u['name'])) ?> to Premium?')">
                    <i data-lucide="star"></i>
                  </a>
                  <?php endif; ?>
                  <?php if ($u['status'] === 'active'): ?>
                  <a href="?action=suspend&id=<?= $u['id'] ?>" class="act-btn ab-suspend"
                     title="Suspend"
                     onclick="return confirm('Suspend <?= e(addslashes($u['name'])) ?>?')">
                    <i data-lucide="pause-circle"></i>
                  </a>
                  <a href="?action=ban&id=<?= $u['id'] ?>" class="act-btn ab-ban"
                     title="Ban"
                     onclick="return confirm('Ban <?= e(addslashes($u['name'])) ?>? This is a serious action.')">
                    <i data-lucide="ban"></i>
                  </a>
                  <?php else: ?>
                  <a href="?action=unban&id=<?= $u['id'] ?>" class="act-btn ab-reinstate"
                     title="Reinstate"
                     onclick="return confirm('Reinstate <?= e(addslashes($u['name'])) ?>?')">
                    <i data-lucide="rotate-ccw"></i>
                  </a>
                  <?php endif; ?>
                  <a href="?action=delete&confirm=yes&id=<?= $u['id'] ?>" class="act-btn ab-delete"
                     title="Delete permanently"
                     onclick="return confirm('PERMANENTLY DELETE <?= e(addslashes($u['name'])) ?>?\n\nThis cannot be undone — all their tenders, bids, and data will also be removed.')">
                    <i data-lucide="trash-2"></i>
                  </a>
                  <button type="button" class="act-btn ab-passwd"
                          title="Change User Password"
                          onclick="event.stopPropagation(); openPasswdModal(<?= (int)$u['id'] ?>, <?= e(json_encode([
                            'id'       => (int)$u['id'],
                            'name'     => $u['name'],
                            'email'    => $u['email'],
                            'role'     => $u['role'],
                            'phone'    => $u['phone'] ?? '',
                            'company'  => $u['company'] ?? '',
                            'verified' => (int)$u['verified'],
                          ], JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE)) ?>)">
                    <i data-lucide="key-round"></i>
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- ═══════ User Detail Modal ═══════ -->
<div class="um-modal-overlay" id="umModal" onclick="if(event.target===this)closeUserModal()">
  <div class="um-modal-box" role="dialog" aria-labelledby="umModalTitle">
    <button class="um-modal-close" onclick="closeUserModal()" aria-label="Close">&times;</button>
    <div class="um-modal-head">
      <div class="um-modal-avatar" id="umModalAvatar">U</div>
      <div class="um-modal-titles">
        <div class="um-modal-eyebrow" id="umModalRole">User</div>
        <h2 id="umModalTitle">User Name</h2>
        <div class="um-modal-pid" id="umModalPid"></div>
        <div id="umModalAgencyPin" style="margin-top:4px;display:none;"></div>
      </div>
      <div class="um-modal-status">
        <span class="um-modal-chip" id="umModalVerified">Pending</span>
        <span class="um-modal-chip" id="umModalPlan">Normal</span>
        <span class="um-modal-chip" id="umModalActive">Active</span>
      </div>
    </div>
    <div class="um-modal-body">
      <div class="um-section">
        <h4>Account</h4>
        <dl class="um-kv" id="umKvAccount"></dl>
      </div>
      <div class="um-section" id="umSecRole">
        <h4 id="umSecRoleTitle">Profile Details</h4>
        <dl class="um-kv" id="umKvRole"></dl>
      </div>
    </div>
    <div class="um-modal-foot">
      <a href="#" class="um-btn um-btn-verify" id="umBtnVerify">
        <i data-lucide="check-circle-2" style="width:14px;height:14px;"></i> Verify User
      </a>
      <a href="#" class="um-btn um-btn-upgrade" id="umBtnUpgrade">
        <i data-lucide="star" style="width:14px;height:14px;"></i> Upgrade Premium
      </a>
      <a href="#" class="um-btn um-btn-payconfirm" id="umBtnPayConfirm" style="display:none">
        <i data-lucide="indian-rupee" style="width:14px;height:14px;"></i> <span id="umBtnPayConfirmLabel">Confirm Payment</span>
      </a>
      <a href="#" class="um-btn um-btn-suspend" id="umBtnSuspend">
        <i data-lucide="pause-circle" style="width:14px;height:14px;"></i> Suspend
      </a>
      <a href="#" class="um-btn um-btn-ban" id="umBtnBan">
        <i data-lucide="ban" style="width:14px;height:14px;"></i> Ban
      </a>
      <a href="#" class="um-btn um-btn-reinstate" id="umBtnUnban" style="display:none">
        <i data-lucide="rotate-ccw" style="width:14px;height:14px;"></i> Reinstate
      </a>
      <a href="#" class="um-btn um-btn-delete" id="umBtnDelete" title="Delete user permanently">
        <i data-lucide="trash-2" style="width:14px;height:14px;"></i> Delete
      </a>
      <button type="button" class="um-btn um-btn-passwd" id="umBtnPasswd" onclick="openPasswdModalFromDetail()">
        <i data-lucide="key-round" style="width:14px;height:14px;"></i> Manage Password
      </button>
    </div>
  </div>
</div>

<style>
.um-modal-overlay{
  display:none; position:fixed; inset:0; z-index:9000;
  background:rgba(15,10,10,.7); backdrop-filter:blur(6px);
  align-items:flex-start; justify-content:center; padding:40px 16px;
  overflow-y:auto;
}
.um-modal-overlay.open{display:flex}
.um-modal-box{
  background:#FAF9F5; border:1px solid rgba(44,106,84,.15); border-top:4px solid #c0654a;
  width:100%; max-width:640px;
  box-shadow:0 24px 60px rgba(44,106,84,.25);
  position:relative;
  animation:umIn .25s cubic-bezier(.4,0,.2,1);
}
@keyframes umIn{from{transform:translateY(-12px);opacity:0}to{transform:translateY(0);opacity:1}}
.um-modal-close{
  position:absolute; top:14px; right:14px;
  width:32px;height:32px;border:1px solid rgba(44,106,84,.2);background:#fff;
  font-size:20px;color:#2c6a54;cursor:pointer;
  display:flex;align-items:center;justify-content:center;
  transition:all .2s;
}
.um-modal-close:hover{background:#dc2626;color:#fff;border-color:#dc2626}
.um-modal-head{
  display:flex; align-items:flex-start; gap:14px;
  padding:24px 26px 20px; border-bottom:1px solid rgba(44,106,84,.1);
  flex-wrap:wrap;
}
.um-modal-avatar{
  width:54px;height:54px;flex-shrink:0;
  background:radial-gradient(circle at 30% 25%,#2c6a54,#2c6a54 60%,#2c6a54 100%);
  color:#fffbf2;
  display:flex;align-items:center;justify-content:center;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-weight:900;font-size:1.4rem;
  border-radius:14px;
  box-shadow:0 8px 18px rgba(44,106,84,.4),inset 0 2px 0 rgba(255,255,255,.28),inset 0 -2px 0 rgba(0,0,0,.08);
}
.um-modal-titles{flex:1;min-width:200px}
.um-modal-eyebrow{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
  color:#c0654a;margin-bottom:4px;
}
.um-modal-titles h2{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.25rem;font-weight:900;color:#2c6a54;
  margin:0 0 4px;letter-spacing:-.3px;
}
.um-modal-pid{
  font-family:'Inter',monospace;
  font-size:.66rem;font-weight:700;color:rgba(26,20,20,.5);
  letter-spacing:.5px;
}
.um-modal-status{display:flex;flex-direction:column;gap:6px;margin-left:auto}
.um-modal-chip{
  display:inline-flex;align-items:center;gap:5px;
  padding:4px 10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
  border:1px solid;border-radius:999px;
  white-space:nowrap;
}
.um-modal-chip.ok{background:rgba(5,150,105,.1);color:#059669;border-color:rgba(5,150,105,.3)}
.um-modal-chip.pending{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.3)}
.um-modal-chip.suspended{background:rgba(192,101,74,.12);color:#c0654a;border-color:rgba(192,101,74,.35)}
.um-modal-chip.banned{background:rgba(220,38,38,.1);color:#dc2626;border-color:rgba(220,38,38,.35)}
.um-modal-chip.premium{background:rgba(192,101,74,.12);color:#c0654a;border-color:#c0654a}
.um-modal-chip.normal{background:rgba(107,107,107,.08);color:#6b6b6b;border-color:rgba(107,107,107,.25)}
.um-modal-body{padding:20px 26px;max-height:55vh;overflow-y:auto}
.um-section + .um-section{margin-top:20px}
.um-section h4{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.66rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;
  color:#2c6a54;margin:0 0 12px;padding-bottom:8px;
  border-bottom:1px dashed rgba(44,106,84,.15);
  display:flex;align-items:center;gap:8px;
}
.um-kv{display:grid;grid-template-columns:130px 1fr;gap:10px 16px;margin:0;font-size:.85rem}
@media(max-width:560px){.um-kv{grid-template-columns:1fr;gap:4px 0}}
.um-kv dt{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.65rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;
  color:rgba(26,20,20,.55);
  align-self:center;
}
.um-kv dd{
  margin:0;color:#1a1414;font-weight:600;font-size:.86rem;
  word-break:break-word;
}
.um-kv dd .um-empty{color:rgba(26,20,20,.35);font-weight:500;font-style:italic}
@media(max-width:560px){
  .um-kv dt{font-size:.58rem;margin-top:8px}
  .um-kv dd{margin-bottom:6px}
}
.um-modal-foot{
  display:flex;flex-wrap:wrap;gap:8px;padding:16px 26px;
  border-top:1px solid rgba(44,106,84,.1);background:rgba(44,106,84,.04);
}
.um-btn{
  display:inline-flex;align-items:center;gap:6px;
  padding:9px 14px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.66rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
  text-decoration:none;border:1px solid;cursor:pointer;
  border-radius:8px;
  transition:all .22s;
}
.um-btn-verify{background:linear-gradient(180deg,#2c6a54,#2c6a54);color:#fffbf2;border-color:#2c6a54;box-shadow:0 4px 10px rgba(44,106,84,.3)}
.um-btn-verify:hover{transform:translateY(-1px);box-shadow:0 8px 16px rgba(44,106,84,.4)}
.um-btn-upgrade{background:linear-gradient(180deg,#c0654a,#c0654a);color:#fff;border-color:#c0654a;box-shadow:0 4px 10px rgba(192,101,74,.3)}
.um-btn-upgrade:hover{transform:translateY(-1px);box-shadow:0 8px 16px rgba(192,101,74,.4)}
/* Vendor listing-fee payment confirmation — two states */
.um-btn-payconfirm{background:linear-gradient(180deg,#c0654a,#c0654a);color:#fff;border-color:#c0654a;box-shadow:0 4px 10px rgba(192,101,74,.3)}
.um-btn-payconfirm:hover{transform:translateY(-1px);box-shadow:0 8px 16px rgba(192,101,74,.4)}
.um-btn-payconfirm.is-paid{background:linear-gradient(180deg,#2c6a54,#1f5742);border-color:#1f5742;box-shadow:0 4px 10px rgba(44,106,84,.3)}
.um-btn-payconfirm.is-paid:hover{box-shadow:0 8px 16px rgba(44,106,84,.4)}
.um-btn-suspend{background:#fff;color:#c0654a;border-color:rgba(192,101,74,.4)}
.um-btn-suspend:hover{background:rgba(192,101,74,.1)}
.um-btn-ban{background:#fff;color:#dc2626;border-color:rgba(220,38,38,.4)}
.um-btn-ban:hover{background:#dc2626;color:#fff;border-color:#dc2626}
.um-btn-reinstate{background:#fff;color:#2c6a54;border-color:rgba(44,106,84,.3)}
.um-btn-reinstate:hover{background:rgba(44,106,84,.08)}
.um-btn-delete{background:rgba(220,38,38,.08);color:#991B1B;border-color:rgba(220,38,38,.4);margin-left:auto}
.um-btn-delete:hover{background:#dc2626;color:#fff;border-color:#dc2626;transform:translateY(-1px);box-shadow:0 6px 14px rgba(220,38,38,.35)}

/* Hint that rows are clickable */
.users-table tbody tr.user-row:hover{background:rgba(192,101,74,.04) !important}
</style>

<script>
lucide.createIcons();
// Sidebar toggle handled by sidebar.php's embedded script — no duplicate binding here.

// ── User detail modal ───────────────────────────────────────
function openUserModal(rowEl){
  var u; try { u = JSON.parse(rowEl.dataset.user); } catch(e){ console.error(e); return; }
  var $ = function(id){ return document.getElementById(id); };
  var esc = function(s){ s = s == null ? '' : String(s); return s.replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
  var emp = '<span class="um-empty">— not provided —</span>';
  var isMissing = function(value){
    if (value == null) return true;
    var text = String(value).trim();
    if (text === '') return true;
    var lower = text.toLowerCase();
    return lower === '— not provided —' || lower === 'n/a' || lower === 'null' || lower === 'undefined';
  };
  var fmt = function(v){ return isMissing(v) ? emp : esc(String(v).trim()); };
  var field = function(label, value){ return isMissing(value) ? '' : '<dt>'+esc(label)+'</dt><dd>'+esc(String(value).trim())+'</dd>'; };
  var fieldHtml = function(label, html){
    if (!html) return '';
    html = String(html).trim();
    if (isMissing(html) || /^<span class="um-empty">.*<\/span>$/.test(html)) return '';
    return '<dt>'+esc(label)+'</dt><dd>'+html+'</dd>'; };
  var fmtDate = function(s){ if(!s) return emp; var d = new Date(String(s).replace(' ', 'T')); return d.toLocaleString('en-IN',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}); };
  // Build a secure serve-doc URL (routes through /api/serve_doc.php for auth + existence check)
  var secDocUrl = function(docType, userId){
    return '<?= APP_URL ?>/api/serve_doc.php?t=' + encodeURIComponent(docType) + '&uid=' + parseInt(userId, 10);
  };
  // Render a "View" link that goes through the secure endpoint (no direct file path exposure)
  var docLink = function(hasDoc, label, docType, userId){
    if (!hasDoc) return '';
    var url = secDocUrl(docType, userId);
    return '<a href="'+esc(url)+'" target="_blank" rel="noopener" '+
      'style="display:inline-flex;align-items:center;gap:8px;padding:6px 12px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.25);border-radius:8px;color:#2c6a54;font-weight:700;font-size:.78rem;text-decoration:none;transition:background .18s" '+
      'onmouseover="this.style.background=\'rgba(44,106,84,.16)\'" onmouseout="this.style.background=\'rgba(44,106,84,.08)\'" '+
      'title="Open '+esc(label||'document')+' in new tab">'+
      '📄 ' + esc(label || 'View Document') + ' ↗</a>';
  };
  var initial = (u.name || 'U').trim().charAt(0).toUpperCase();

  $('umModalAvatar').textContent = initial;
  $('umModalRole').textContent = (u.role || 'user').toUpperCase();
  $('umModalTitle').textContent = u.name || '—';
  $('umModalPid').textContent = u.public_id ? ('ID: ' + u.public_id) : '';

  // Agency PIN badge
  var pinWrap = $('umModalAgencyPin');
  if (pinWrap) {
    if (u.role === 'agency' && u.agency_pin) {
      pinWrap.innerHTML = '<span style="display:inline-flex;align-items:center;gap:5px;background:rgba(44,106,84,.1);border:1px solid rgba(44,106,84,.25);color:#1f5742;font-family:monospace;font-size:.72rem;font-weight:700;letter-spacing:.6px;padding:3px 8px 3px 6px;">'
        + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="width:11px;height:11px;flex-shrink:0"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a4 4 0 0 0-8 0v2"/></svg>'
        + esc(u.agency_pin)
        + '<button type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(\'' + esc(u.agency_pin) + '\')" title="Copy Agency ID" style="display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;margin-left:2px;background:rgba(44,106,84,.15);border:1px solid rgba(44,106,84,.2);color:#2c6a54;cursor:pointer;">'
        + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="width:10px;height:10px"><rect x="9" y="9" width="13" height="13" rx="1"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>'
        + '</button></span>';
      pinWrap.style.display = 'block';
    } else {
      pinWrap.style.display = 'none';
    }
  }

  // Status chips
  var v = $('umModalVerified');
  v.textContent = u.verified == 1 ? 'Verified' : 'Pending Verification';
  v.className = 'um-modal-chip ' + (u.verified == 1 ? 'ok' : 'pending');
  var p = $('umModalPlan');
  p.textContent = u.plan_type === 'premium' ? '★ Premium' : 'Normal';
  p.className = 'um-modal-chip ' + (u.plan_type === 'premium' ? 'premium' : 'normal');
  var s = $('umModalActive');
  s.textContent = (u.status || 'active').replace(/^./, function(c){ return c.toUpperCase(); });
  s.className = 'um-modal-chip ' + (u.status === 'active' ? 'ok' : (u.status === 'banned' ? 'banned' : 'suspended'));

  // Account section
  $('umKvAccount').innerHTML =
    '<dt>Email</dt><dd>'+ fmt(u.email) +'</dd>'+
    '<dt>Phone</dt><dd>'+ fmt(u.phone) +'</dd>'+
    '<dt>Role</dt><dd>'+ fmt((u.role || '').toUpperCase()) +'</dd>'+
    '<dt>User ID</dt><dd>#'+ esc(u.id) +'</dd>'+
    '<dt>Joined</dt><dd>'+ fmtDate(u.created_at) +'</dd>';

  // Role-specific section
  var html = '', title = 'Profile Details';
  if (u.role === 'agency'){
    title = 'Agency Profile';
    html =
      field('Agency Name', u.company) +
      field('City / State', [u.city, u.agency_state].filter(Boolean).join(', ')) +
      field('PSARA License', u.agency_license) +
      fieldHtml('PSARA Document', docLink(u.agency_psara_doc, 'View PSARA License', 'psara', u.id)) +
      fieldHtml('Verification Doc', docLink(u.agency_doc, 'View Document', 'agency_doc', u.id)) +
      field('GST Number', u.agency_gst) +
      field('Founded', u.agency_founded) +
      field('Team Size', u.agency_team) +
      field('Contact Phone', u.agency_phone) +
      field('Contact Email', u.agency_email) +
      field('Website', u.agency_website) +
      field('Coverage', u.agency_coverage) +
      field('Services', u.agency_services) +
      field('Bio', u.agency_bio);
  } else if (u.role === 'client'){
    title = 'Client Profile';
    html =
      field('Company', u.company) +
      field('Contact Person', u.client_contact) +
      field('City', u.city) +
      field('GST Number', u.client_gst) +
      fieldHtml('Address Proof', docLink(u.client_doc, 'View Address Proof', 'client_doc', u.id)) +
      field('Address', u.client_address);
  } else if (u.role === 'vendor'){
    title = 'Vendor Profile';
    // Logo preview (if uploaded during registration)
    var logoBlock = '';
    if (u.vendor_logo) {
      // logo_path stored as "vendor/<hash>.png" — actual file lives in /uploads/vendor/...
      // If path already starts with "uploads/" or is an absolute URL, use as-is.
      var lp = String(u.vendor_logo);
      var logoUrl;
      if (/^https?:\/\//i.test(lp))      logoUrl = lp;
      else if (lp.indexOf('uploads/') === 0) logoUrl = '<?= APP_URL ?>/' + lp;
      else                                   logoUrl = '<?= APP_URL ?>/uploads/' + lp;
      logoBlock = '<dt>Logo</dt><dd><img src="'+esc(logoUrl)+'" alt="logo" style="width:72px;height:72px;object-fit:cover;border:1px solid rgba(0,0,0,.12);background:#fff;display:block"></dd>';
      // Use the actual logo as the modal avatar instead of just the initial
      $('umModalAvatar').innerHTML = '<img src="'+esc(logoUrl)+'" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">';
    }
    var statusLabel = (u.vendor_status || 'inactive');
    statusLabel = statusLabel.charAt(0).toUpperCase() + statusLabel.slice(1);
    var statusColor = u.vendor_status === 'active' ? '#2c6a54' : '#c0654a';
    // Listing-fee payment status badge
    var feePaid = (u.vendor_fee_paid == 1 || u.vendor_fee_paid === '1');
    var feeAmt  = u.vendor_fee_amount ? '₹' + Number(u.vendor_fee_amount).toLocaleString('en-IN') : '₹3,400';
    var feeBadge = feePaid
      ? '<span style="display:inline-flex;align-items:center;padding:2px 9px;font-size:.62rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:#2c6a54;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.3)">✓ PAID '+feeAmt+'</span>'+
        (u.vendor_fee_paid_at ? ' <span style="font-size:.7rem;color:#666;margin-left:8px">on '+esc(String(u.vendor_fee_paid_at))+'</span>' : '')
      : '<span style="display:inline-flex;align-items:center;padding:2px 9px;font-size:.62rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:#c0654a;background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.3)">⏳ UNPAID — '+feeAmt+'</span>';
    html =
      logoBlock +
      '<dt>Business Name</dt><dd>'+ fmt(u.company) +'</dd>'+
      '<dt>Category</dt><dd>'+ fmt(u.vendor_category) +'</dd>'+
      '<dt>Listing Fee</dt><dd>'+ feeBadge +'</dd>'+
      '<dt>Listing Status</dt><dd><span style="display:inline-flex;align-items:center;padding:2px 9px;font-size:.62rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:'+statusColor+';background:rgba(192,101,74,.08);border:1px solid '+statusColor+'33">'+esc(statusLabel)+'</span></dd>'+
      field('Tagline', u.vendor_tagline) +
      field('City / State', [u.city, u.vendor_state].filter(Boolean).join(', ')) +
      field('Pincode', u.vendor_pincode) +
      field('Address', u.vendor_address) +
      field('Phone', u.vendor_phone) +
      '<dt>Email</dt><dd>'+ fmt(u.vendor_email) +'</dd>'+
      field('Website', u.vendor_website) +
      field('Experience', u.vendor_experience ? u.vendor_experience + ' yrs' : '') +
      field('GST Number', u.vendor_gst) +
      '<dt>Featured</dt><dd>'+ (u.vendor_featured == 1 ? '★ Yes' : 'No') +'</dd>'+
      field('Services', u.vendor_services ? u.vendor_services : '') +
      field('Description', u.vendor_description) +
      '<dt>Vendor Public ID</dt><dd>'+ fmt(u.vendor_pid) +'</dd>';
  } else {
    html = '<dt>—</dt><dd>No additional profile data</dd>';
  }
  $('umSecRoleTitle').textContent = title;
  $('umKvRole').innerHTML = html;
  if (!html) {
    $('umSecRole').style.display = 'none';
  } else {
    $('umSecRole').style.display = '';
  }

  // Wire action buttons
  var name = (u.name || 'this user').replace(/'/g, "\\'");
  var bV = $('umBtnVerify'), bU = $('umBtnUpgrade'), bP = $('umBtnPayConfirm'),
      bS = $('umBtnSuspend'), bB = $('umBtnBan'), bR = $('umBtnUnban'), bD = $('umBtnDelete');
  bV.style.display = u.verified == 1 ? 'none' : 'inline-flex';
  bV.href = 'users.php?action=verify&id=' + u.id;
  bV.onclick = function(){ return confirm('Verify ' + name + '?'); };

  // Premium / Listing-fee payment — role-aware:
  //   • vendor → show "Confirm Listing Payment" (or "Payment Received ✓"), HIDE Upgrade Premium
  //   • vendor → hide Upgrade Premium, show "Confirm Payment" (listing-fee toggle)
  //   • client → hide both (clients pay only post-acceptance commission, no premium tier)
  //   • agency → show Upgrade Premium (Premium plan = unlimited bids + 1% commission)
  if (u.role === 'vendor') {
    bU.style.display = 'none';
    if (bP) {
      bP.style.display = 'inline-flex';
      var lbl = $('umBtnPayConfirmLabel');
      var paid = (u.vendor_fee_paid == 1 || u.vendor_fee_paid === '1');
      if (paid) {
        bP.classList.add('is-paid');
        if (lbl) lbl.textContent = 'Payment Received ✓';
        bP.href = 'users.php?action=revoke_vendor_payment&id=' + u.id;
        bP.onclick = function(){ return confirm('Mark ' + name + '\'s ₹3,400 listing fee as UNPAID?\n\nThis will reverse the payment confirmation.'); };
      } else {
        bP.classList.remove('is-paid');
        if (lbl) lbl.textContent = 'Confirm Payment';
        bP.href = 'users.php?action=confirm_vendor_payment&id=' + u.id;
        bP.onclick = function(){ return confirm('Confirm that ' + name + ' has paid the ₹3,400 vendor-listing fee via UPI?'); };
      }
    }
  } else if (u.role === 'client') {
    // Clients have no premium tier — hide both upgrade & payconfirm
    bU.style.display = 'none';
    if (bP) bP.style.display = 'none';
  } else {
    // Agency
    if (bP) bP.style.display = 'none';
    bU.style.display = u.plan_type === 'premium' ? 'none' : 'inline-flex';
    bU.href = 'users.php?action=upgrade&id=' + u.id;
    bU.onclick = function(){ return confirm('Upgrade ' + name + ' to Premium?'); };
  }
  if (u.status === 'active'){
    bS.style.display = 'inline-flex'; bS.href = 'users.php?action=suspend&id=' + u.id; bS.onclick = function(){ return confirm('Suspend ' + name + '?'); };
    bB.style.display = 'inline-flex'; bB.href = 'users.php?action=ban&id=' + u.id;     bB.onclick = function(){ return confirm('Ban ' + name + '?'); };
    bR.style.display = 'none';
  } else {
    bS.style.display = 'none'; bB.style.display = 'none';
    bR.style.display = 'inline-flex'; bR.href = 'users.php?action=unban&id=' + u.id; bR.onclick = function(){ return confirm('Reinstate ' + name + '?'); };
  }
  // Delete — destructive, two-step confirmation
  if (bD){
    bD.style.display = 'inline-flex';
    bD.href = 'users.php?action=delete&confirm=yes&id=' + u.id;
    bD.onclick = function(){
      var first = confirm('PERMANENTLY DELETE ' + name + '?\n\nThis cannot be undone — all their tenders, bids, vendor listings, and notifications will also be removed.');
      if (!first) return false;
      var typed = prompt('Type DELETE in CAPS to confirm:');
      return typed === 'DELETE';
    };
  }

  document.getElementById('umModal').classList.add('open');
  document.body.style.overflow = 'hidden';
  if (typeof lucide !== 'undefined') lucide.createIcons();
}
function closeUserModal(){
  document.getElementById('umModal').classList.remove('open');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', function(e){
  if(e.key === 'Escape') {
    closeUserModal();
    closePwModal();
  }
});

// ── Current user data for modal-footer button ───────────────────────────────
var _umCurrentUser = null;
var _origOpenUserModal = openUserModal;
openUserModal = function(rowEl) {
  var u; try { u = JSON.parse(rowEl.dataset.user); } catch(e){ return; }
  _umCurrentUser = u;
  _origOpenUserModal(rowEl);
};
function openPasswdModalFromDetail() {
  if (_umCurrentUser) {
    closeUserModal();
    openPasswdModal(_umCurrentUser.id, _umCurrentUser);
  }
}
</script>

<!-- ═══════ Manage Password Modal ═══════ -->
<div class="pw-overlay" id="pwOverlay" onclick="if(event.target===this)closePwModal()">
  <div class="pw-box" role="dialog" aria-labelledby="pwTitle">

    <!-- Header -->
    <div class="pw-hdr">
      <div class="pw-hdr-left">
        <div class="pw-hdr-icon"><i data-lucide="key-round"></i></div>
        <div>
          <div class="pw-eyebrow">Admin Action</div>
          <h2 id="pwTitle">Manage Password</h2>
          <div class="pw-subtitle">Update this user's login password securely.</div>
        </div>
      </div>
      <button class="pw-close" onclick="closePwModal()" aria-label="Close">&times;</button>
    </div>

    <!-- User info strip -->
    <div class="pw-user-strip">
      <div class="pw-user-avatar" id="pwAvatar">U</div>
      <div class="pw-user-info">
        <div class="pw-user-name" id="pwUserName">User Name</div>
        <div class="pw-user-meta">
          <span id="pwUserEmail"></span>
          <span class="pw-sep">·</span>
          <span id="pwUserPhone"></span>
          <span class="pw-sep">·</span>
          <span class="pw-role-chip" id="pwUserRole">Role</span>
          <span class="pw-sep">·</span>
          <span class="pw-verified-chip" id="pwUserVerified">Status</span>
        </div>
        <div class="pw-user-company" id="pwUserCompany"></div>
      </div>
    </div>

    <!-- Password form -->
    <div class="pw-body">

      <input type="hidden" id="pwUserId" value="">

      <!-- New Password -->
      <div class="pw-field-group">
        <label class="pw-label" for="pwNew">New Password</label>
        <div class="pw-input-wrap">
          <span class="pw-input-ico"><i data-lucide="lock"></i></span>
          <input type="password" id="pwNew" class="pw-input" autocomplete="new-password"
                 placeholder="Enter new password…" oninput="pwOnInput()">
          <button type="button" class="pw-eye" onclick="pwToggle('pwNew',this)" tabindex="-1" title="Show/hide">
            <i data-lucide="eye"></i>
          </button>
        </div>
      </div>

      <!-- Confirm Password -->
      <div class="pw-field-group">
        <label class="pw-label" for="pwConfirm">Confirm Password</label>
        <div class="pw-input-wrap">
          <span class="pw-input-ico"><i data-lucide="lock-keyhole"></i></span>
          <input type="password" id="pwConfirm" class="pw-input" autocomplete="new-password"
                 placeholder="Re-enter new password…" oninput="pwOnInput()">
          <button type="button" class="pw-eye" onclick="pwToggle('pwConfirm',this)" tabindex="-1" title="Show/hide">
            <i data-lucide="eye"></i>
          </button>
        </div>
        <div class="pw-match-msg" id="pwMatchMsg"></div>
      </div>

      <!-- Strength meter -->
      <div class="pw-strength-wrap" id="pwStrengthWrap">
        <div class="pw-strength-track">
          <div class="pw-strength-fill" id="pwStrengthFill"></div>
        </div>
        <span class="pw-strength-lbl" id="pwStrengthLbl">—</span>
      </div>

      <!-- Generate button -->
      <button type="button" class="pw-gen-btn" onclick="pwGenerate()">
        <i data-lucide="shuffle"></i> Generate Strong Password
      </button>

      <!-- Rules checklist -->
      <ul class="pw-rules" id="pwRules">
        <li class="pw-rule" id="pwR1"><i data-lucide="circle"></i> Minimum 8 characters</li>
        <li class="pw-rule" id="pwR2"><i data-lucide="circle"></i> One uppercase letter</li>
        <li class="pw-rule" id="pwR3"><i data-lucide="circle"></i> One lowercase letter</li>
        <li class="pw-rule" id="pwR4"><i data-lucide="circle"></i> One number</li>
        <li class="pw-rule" id="pwR5"><i data-lucide="circle"></i> One special character</li>
      </ul>

      <!-- Error / success banners -->
      <div class="pw-banner pw-banner-err" id="pwBannerErr" style="display:none"></div>
      <div class="pw-banner pw-banner-ok"  id="pwBannerOk"  style="display:none"></div>

    </div><!-- /pw-body -->

    <!-- Footer -->
    <div class="pw-foot">
      <button type="button" class="pw-btn-cancel" onclick="closePwModal()">Cancel</button>
      <button type="button" class="pw-btn-submit" id="pwSubmitBtn" onclick="pwConfirm()">
        <i data-lucide="shield-check"></i>
        <span id="pwSubmitLabel">Update Password</span>
      </button>
    </div>

  </div>
</div>

<!-- Confirmation overlay -->
<div class="pw-confirm-overlay" id="pwConfirmOverlay">
  <div class="pw-confirm-box">
    <div class="pw-confirm-icon"><i data-lucide="alert-triangle"></i></div>
    <h3>Update this password?</h3>
    <p>The user will immediately need to use the new password to log in. This action is logged.</p>
    <div class="pw-confirm-btns">
      <button class="pw-btn-cancel" onclick="pwCancelConfirm()">Cancel</button>
      <button class="pw-btn-submit" id="pwConfirmYes" onclick="pwDoUpdate()">
        <i data-lucide="shield-check"></i> Update Password
      </button>
    </div>
  </div>
</div>

<style>
/* ── Manage Password modal ──────────────────────────────────── */
.pw-overlay{
  display:none;position:fixed;inset:0;z-index:9100;
  background:rgba(10,8,8,.72);backdrop-filter:blur(7px);
  align-items:flex-start;justify-content:center;
  padding:36px 16px;overflow-y:auto;
}
.pw-overlay.open{display:flex}
.pw-box{
  background:#FAF9F5;
  border:1px solid rgba(109,40,217,.15);
  border-top:4px solid #6d28d9;
  width:100%;max-width:540px;
  box-shadow:0 28px 64px rgba(109,40,217,.18),0 8px 24px rgba(0,0,0,.12);
  position:relative;
  animation:pwIn .24s cubic-bezier(.4,0,.2,1);
  border-radius:0;
}
@keyframes pwIn{from{transform:translateY(-14px);opacity:0}to{transform:none;opacity:1}}

/* Header */
.pw-hdr{
  display:flex;align-items:flex-start;justify-content:space-between;gap:14px;
  padding:22px 24px 18px;
  background:linear-gradient(135deg,rgba(109,40,217,.06) 0%,rgba(109,40,217,.02) 100%);
  border-bottom:1px solid rgba(109,40,217,.12);
}
.pw-hdr-left{display:flex;align-items:flex-start;gap:14px}
.pw-hdr-icon{
  width:48px;height:48px;flex-shrink:0;
  background:linear-gradient(180deg,#6d28d9,#5b21b6);
  border-bottom:3px solid #c0654a;
  display:flex;align-items:center;justify-content:center;
  box-shadow:0 6px 14px rgba(109,40,217,.3);
}
.pw-hdr-icon i{width:22px;height:22px;color:#fff}
.pw-eyebrow{font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:#6d28d9;margin-bottom:3px}
.pw-hdr h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.15rem;font-weight:900;color:#1a1414;margin:0 0 3px;letter-spacing:-.25px}
.pw-subtitle{font-family:'Inter',sans-serif;font-size:.78rem;color:rgba(26,20,20,.55);font-weight:500}
.pw-close{
  width:32px;height:32px;flex-shrink:0;border:1px solid rgba(109,40,217,.2);background:#fff;
  font-size:20px;color:#6d28d9;cursor:pointer;
  display:flex;align-items:center;justify-content:center;border-radius:0;transition:all .2s;
}
.pw-close:hover{background:#dc2626;color:#fff;border-color:#dc2626}

/* User strip */
.pw-user-strip{
  display:flex;align-items:center;gap:14px;
  padding:14px 24px;
  background:#fff;
  border-bottom:1px solid rgba(26,20,20,.08);
}
.pw-user-avatar{
  width:46px;height:46px;flex-shrink:0;border-radius:10px;
  background:radial-gradient(circle at 30% 25%,#2c6a54,#1f5742 100%);
  color:#fffbf2;display:flex;align-items:center;justify-content:center;
  font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:1.3rem;
  box-shadow:0 6px 14px rgba(44,106,84,.35);
}
.pw-user-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:900;color:#1a1414;letter-spacing:-.15px}
.pw-user-meta{display:flex;flex-wrap:wrap;align-items:center;gap:4px;margin-top:3px;font-family:'Inter',sans-serif;font-size:.75rem;color:rgba(26,20,20,.6)}
.pw-sep{color:rgba(26,20,20,.25);font-size:.65rem}
.pw-role-chip{display:inline-flex;padding:2px 8px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;text-transform:uppercase;letter-spacing:.7px;background:rgba(192,101,74,.08);color:#c0654a;border:1px solid rgba(192,101,74,.28)}
.pw-verified-chip{display:inline-flex;padding:2px 8px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;text-transform:uppercase;letter-spacing:.7px}
.pw-verified-chip.ok{background:rgba(44,106,84,.08);color:#2c6a54;border:1px solid rgba(44,106,84,.28)}
.pw-verified-chip.pending{background:rgba(217,119,6,.08);color:#d97706;border:1px solid rgba(217,119,6,.3)}
.pw-user-company{font-family:'Inter',sans-serif;font-size:.72rem;color:rgba(26,20,20,.45);margin-top:2px}

/* Body */
.pw-body{padding:20px 24px;display:flex;flex-direction:column;gap:16px}
.pw-field-group{display:flex;flex-direction:column;gap:6px}
.pw-label{font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:rgba(26,20,20,.6)}
.pw-input-wrap{position:relative;display:flex;align-items:center}
.pw-input-ico{position:absolute;left:11px;color:rgba(26,20,20,.35);display:flex;align-items:center;pointer-events:none}
.pw-input-ico i{width:15px;height:15px}
.pw-input{
  width:100%;padding:10px 42px 10px 36px;
  border:1.5px solid rgba(26,20,20,.15);background:#fff;
  font-family:'Inter',sans-serif;font-size:.86rem;color:#1a1414;
  outline:none;transition:border-color .17s,box-shadow .17s;border-radius:0;
}
.pw-input:focus{border-color:#6d28d9;box-shadow:0 0 0 3px rgba(109,40,217,.12)}
.pw-input::placeholder{color:rgba(26,20,20,.35)}
.pw-eye{
  position:absolute;right:10px;
  width:28px;height:28px;background:transparent;border:none;cursor:pointer;
  color:rgba(26,20,20,.4);display:flex;align-items:center;justify-content:center;
  transition:color .15s;border-radius:0;
}
.pw-eye:hover{color:#6d28d9}
.pw-eye i{width:15px;height:15px}

.pw-match-msg{font-family:'Inter',sans-serif;font-size:.73rem;font-weight:600;min-height:18px}
.pw-match-ok{color:#2c6a54} .pw-match-err{color:#dc2626}

/* Strength meter */
.pw-strength-wrap{display:flex;align-items:center;gap:10px}
.pw-strength-track{flex:1;height:7px;background:rgba(26,20,20,.1);border-radius:0;overflow:hidden}
.pw-strength-fill{height:100%;width:0;transition:width .35s,background .35s;border-radius:0}
.pw-strength-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;width:55px;text-align:right;flex-shrink:0}

/* Generate button */
.pw-gen-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:7px;
  width:100%;padding:10px;
  background:#fff;color:#6d28d9;
  border:1.5px dashed rgba(109,40,217,.4);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
  cursor:pointer;transition:all .18s;border-radius:0;
}
.pw-gen-btn:hover{background:rgba(109,40,217,.06);border-color:#6d28d9}
.pw-gen-btn i{width:14px;height:14px}

/* Rules */
.pw-rules{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:5px}
.pw-rule{
  display:flex;align-items:center;gap:8px;
  font-family:'Inter',sans-serif;font-size:.77rem;color:rgba(26,20,20,.55);font-weight:500;
  transition:color .2s;
}
.pw-rule i{width:14px;height:14px;flex-shrink:0;color:rgba(26,20,20,.3);transition:color .2s}
.pw-rule.pass{color:#2c6a54;font-weight:700}
.pw-rule.pass i{color:#2c6a54}
.pw-rule.fail{color:#dc2626}
.pw-rule.fail i{color:#dc2626}

/* Banners */
.pw-banner{
  display:flex;align-items:flex-start;gap:9px;padding:11px 14px;
  font-family:'Inter',sans-serif;font-size:.82rem;font-weight:600;
  border-radius:0;
}
.pw-banner-err{background:rgba(220,38,38,.06);border:1px solid rgba(220,38,38,.22);border-left:3px solid #dc2626;color:#991b1b}
.pw-banner-ok {background:rgba(44,106,84,.06); border:1px solid rgba(44,106,84,.22); border-left:3px solid #2c6a54; color:#1a1414}

/* Footer */
.pw-foot{
  display:flex;justify-content:flex-end;gap:8px;padding:14px 24px;
  border-top:1px solid rgba(26,20,20,.08);background:rgba(44,106,84,.03);
}
.pw-btn-cancel{
  padding:9px 18px;background:#fff;color:#1a1414;
  border:1px solid rgba(26,20,20,.18);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;
  cursor:pointer;transition:all .18s;border-radius:0;
}
.pw-btn-cancel:hover{background:#1a1414;color:#fff;border-color:#1a1414}
.pw-btn-submit{
  display:inline-flex;align-items:center;gap:7px;
  padding:9px 20px;
  background:linear-gradient(180deg,#6d28d9,#5b21b6);color:#fff;
  border:1px solid #5b21b6;border-bottom:3px solid #c0654a;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;
  cursor:pointer;transition:all .18s;border-radius:0;
  box-shadow:0 4px 12px rgba(109,40,217,.28);
}
.pw-btn-submit:hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(109,40,217,.4)}
.pw-btn-submit:disabled{opacity:.55;cursor:not-allowed;transform:none;box-shadow:none}
.pw-btn-submit i{width:14px;height:14px}

/* Confirm overlay */
.pw-confirm-overlay{
  display:none;position:fixed;inset:0;z-index:9200;
  background:rgba(10,8,8,.78);backdrop-filter:blur(8px);
  align-items:center;justify-content:center;padding:24px;
}
.pw-confirm-overlay.open{display:flex}
.pw-confirm-box{
  background:#FAF9F5;border:1px solid rgba(109,40,217,.2);border-top:4px solid #c0654a;
  max-width:400px;width:100%;padding:30px 28px;text-align:center;
  box-shadow:0 28px 64px rgba(0,0,0,.25);
  animation:pwIn .2s cubic-bezier(.4,0,.2,1);border-radius:0;
}
.pw-confirm-icon{width:52px;height:52px;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;background:rgba(192,101,74,.1);border:1px solid rgba(192,101,74,.25)}
.pw-confirm-icon i{width:24px;height:24px;color:#c0654a}
.pw-confirm-box h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;color:#1a1414;margin:0 0 8px}
.pw-confirm-box p{font-family:'Inter',sans-serif;font-size:.82rem;color:rgba(26,20,20,.6);line-height:1.55;margin:0 0 20px}
.pw-confirm-btns{display:flex;gap:8px;justify-content:center}

/* Spinner */
@keyframes pwSpin{to{transform:rotate(360deg)}}
.pw-spinner{width:14px;height:14px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:pwSpin .7s linear infinite;flex-shrink:0}

/* Responsive */
@media(max-width:560px){
  .pw-overlay{padding:0}
  .pw-box{max-width:100%;border-radius:0;border-left:none;border-right:none;border-bottom:none;margin-top:auto}
  .pw-hdr,.pw-body,.pw-foot{padding-left:16px;padding-right:16px}
  .pw-user-strip{padding:12px 16px}
}
</style>

<script>
// ── Manage Password modal ───────────────────────────────────────────────────
var _pwCurrentUser = null;
var _csrfToken = '<?= e(csrfToken()) ?>';

function openPasswdModal(userId, u) {
  _pwCurrentUser = u;
  var $ = function(id){ return document.getElementById(id); };

  $('pwUserId').value = userId;
  $('pwAvatar').textContent = (u.name || 'U').trim().charAt(0).toUpperCase();
  $('pwUserName').textContent = u.name || '—';
  $('pwUserEmail').textContent = u.email || '—';
  $('pwUserPhone').textContent = u.phone || 'No phone';
  $('pwUserCompany').textContent = u.company || '';
  $('pwUserRole').textContent = (u.role || 'user').toUpperCase();

  var vc = $('pwUserVerified');
  if (u.verified == 1) {
    vc.textContent = '✓ Verified'; vc.className = 'pw-verified-chip ok';
  } else {
    vc.textContent = '⏳ Pending'; vc.className = 'pw-verified-chip pending';
  }

  // Reset form
  $('pwNew').value = '';
  $('pwConfirm').value = '';
  $('pwStrengthFill').style.width = '0';
  $('pwStrengthFill').style.background = '';
  $('pwStrengthLbl').textContent = '—';
  $('pwStrengthLbl').style.color = '';
  $('pwMatchMsg').textContent = '';
  $('pwBannerErr').style.display = 'none';
  $('pwBannerOk').style.display = 'none';
  $('pwSubmitBtn').disabled = false;
  $('pwSubmitLabel').textContent = 'Update Password';
  ['pwR1','pwR2','pwR3','pwR4','pwR5'].forEach(function(id){ $('id') && ($('id').className = 'pw-rule'); });
  pwRuleReset();

  $('pwOverlay').classList.add('open');
  document.body.style.overflow = 'hidden';
  setTimeout(function(){ $('pwNew').focus(); }, 120);
  if (typeof lucide !== 'undefined') lucide.createIcons();
}

function closePwModal() {
  document.getElementById('pwOverlay').classList.remove('open');
  document.getElementById('pwConfirmOverlay').classList.remove('open');
  // Only restore scroll if user detail modal also closed
  if (!document.getElementById('umModal').classList.contains('open')) {
    document.body.style.overflow = '';
  }
}

// ── Toggle show/hide password ───────────────────────────────────────────────
function pwToggle(inputId, btn) {
  var inp = document.getElementById(inputId);
  if (inp.type === 'password') {
    inp.type = 'text';
    btn.innerHTML = '<i data-lucide="eye-off"></i>';
  } else {
    inp.type = 'password';
    btn.innerHTML = '<i data-lucide="eye"></i>';
  }
  if (typeof lucide !== 'undefined') lucide.createIcons();
}

// ── Generate strong password ────────────────────────────────────────────────
function pwGenerate() {
  var upper  = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
  var lower  = 'abcdefghjkmnpqrstuvwxyz';
  var digits = '23456789';
  var spec   = '!@#$%^&*()-_=+[]{}|;:,.<>?';
  var all    = upper + lower + digits + spec;
  var arr    = new Uint8Array(16);
  crypto.getRandomValues(arr);
  var pw = '';
  pw += upper[arr[0]  % upper.length];
  pw += lower[arr[1]  % lower.length];
  pw += digits[arr[2] % digits.length];
  pw += spec[arr[3]   % spec.length];
  for (var i = 4; i < 14; i++) pw += all[arr[i] % all.length];
  // Shuffle
  pw = pw.split('').sort(function(){ return crypto.getRandomValues(new Uint8Array(1))[0] - 128; }).join('');
  document.getElementById('pwNew').value     = pw;
  document.getElementById('pwConfirm').value = pw;
  document.getElementById('pwNew').type      = 'text';
  document.getElementById('pwConfirm').type  = 'text';
  pwOnInput();
}

// ── Rule icons ──────────────────────────────────────────────────────────────
function pwSetRule(id, pass) {
  var el = document.getElementById(id);
  if (!el) return;
  if (pass) {
    el.className = 'pw-rule pass';
    el.innerHTML = '<i data-lucide="check-circle-2"></i>' + el.innerHTML.replace(/<i[^>]*><\/i>\s*/, '');
  } else {
    el.className = 'pw-rule';
    el.innerHTML = '<i data-lucide="circle"></i>' + el.innerHTML.replace(/<i[^>]*><\/i>\s*/, '');
  }
}
function pwRuleReset() {
  ['pwR1','pwR2','pwR3','pwR4','pwR5'].forEach(function(id){
    var el = document.getElementById(id);
    if (!el) return;
    el.className = 'pw-rule';
    el.innerHTML = '<i data-lucide="circle"></i>' + el.innerHTML.replace(/<i[^>]*><\/i>\s*/, '');
  });
  if (typeof lucide !== 'undefined') lucide.createIcons();
}

// ── Live validation ─────────────────────────────────────────────────────────
function pwOnInput() {
  var pw  = document.getElementById('pwNew').value;
  var cpw = document.getElementById('pwConfirm').value;
  var $ = function(id){ return document.getElementById(id); };

  // Rule checks
  var r1 = pw.length >= 8;
  var r2 = /[A-Z]/.test(pw);
  var r3 = /[a-z]/.test(pw);
  var r4 = /[0-9]/.test(pw);
  var r5 = /[\W_]/.test(pw);

  // Simple text update (avoids innerHTML + lucide re-init on every keystroke)
  function markRule(id, pass, text) {
    var el = $(id);
    if (!el) return;
    el.className = pw.length === 0 ? 'pw-rule' : (pass ? 'pw-rule pass' : 'pw-rule fail');
    el.textContent = text;
  }
  markRule('pwR1', r1, 'Minimum 8 characters');
  markRule('pwR2', r2, 'One uppercase letter');
  markRule('pwR3', r3, 'One lowercase letter');
  markRule('pwR4', r4, 'One number');
  markRule('pwR5', r5, 'One special character');

  // Strength
  var score = [r1, r2, r3, r4, r5].filter(Boolean).length;
  var bonusLen = pw.length >= 14;
  if (score >= 5 && bonusLen) score = 5;
  else if (score >= 5)       score = 4;

  var fill = $(  'pwStrengthFill');
  var lbl  = $('pwStrengthLbl');
  if (pw.length === 0) {
    fill.style.width = '0'; fill.style.background = ''; lbl.textContent = '—'; lbl.style.color = '';
  } else if (score <= 2) {
    fill.style.width = '30%'; fill.style.background = '#dc2626'; lbl.textContent = 'Weak'; lbl.style.color = '#dc2626';
  } else if (score <= 3) {
    fill.style.width = '60%'; fill.style.background = '#d97706'; lbl.textContent = 'Medium'; lbl.style.color = '#d97706';
  } else if (score === 4) {
    fill.style.width = '80%'; fill.style.background = '#2c6a54'; lbl.textContent = 'Strong'; lbl.style.color = '#2c6a54';
  } else {
    fill.style.width = '100%'; fill.style.background = '#2c6a54'; lbl.textContent = 'Very Strong'; lbl.style.color = '#2c6a54';
  }

  // Match check
  var mm = $('pwMatchMsg');
  if (cpw.length === 0) { mm.textContent = ''; mm.className = 'pw-match-msg'; }
  else if (pw === cpw)  { mm.textContent = '✓ Passwords match'; mm.className = 'pw-match-msg pw-match-ok'; }
  else                  { mm.textContent = '✗ Passwords do not match'; mm.className = 'pw-match-msg pw-match-err'; }
}

// ── Confirm + submit ────────────────────────────────────────────────────────
function pwConfirm() {
  var pw  = document.getElementById('pwNew').value.trim();
  var cpw = document.getElementById('pwConfirm').value.trim();
  var $ = function(id){ return document.getElementById(id); };

  $('pwBannerErr').style.display = 'none';
  $('pwBannerOk').style.display  = 'none';

  if (!pw) { pwShowErr('Password cannot be empty.'); return; }
  if (pw !== cpw) { pwShowErr('Passwords do not match.'); return; }
  if (pw.length < 8) { pwShowErr('Password must be at least 8 characters.'); return; }
  if (!/[A-Z]/.test(pw)) { pwShowErr('Password must contain at least one uppercase letter.'); return; }
  if (!/[a-z]/.test(pw)) { pwShowErr('Password must contain at least one lowercase letter.'); return; }
  if (!/[0-9]/.test(pw)) { pwShowErr('Password must contain at least one number.'); return; }
  if (!/[\W_]/.test(pw)) { pwShowErr('Password must contain at least one special character.'); return; }

  // Show confirm overlay
  document.getElementById('pwConfirmOverlay').classList.add('open');
  if (typeof lucide !== 'undefined') lucide.createIcons();
}

function pwCancelConfirm() {
  document.getElementById('pwConfirmOverlay').classList.remove('open');
}

function pwDoUpdate() {
  document.getElementById('pwConfirmOverlay').classList.remove('open');
  var $ = function(id){ return document.getElementById(id); };

  var userId  = $('pwUserId').value;
  var pw      = $('pwNew').value;
  var cpw     = $('pwConfirm').value;
  var btn     = $('pwSubmitBtn');
  var lbl     = $('pwSubmitLabel');

  btn.disabled = true;
  btn.innerHTML = '<span class="pw-spinner"></span><span>Updating…</span>';

  var fd = new FormData();
  fd.append('<?= CSRF_TOKEN_NAME ?>', _csrfToken);
  fd.append('user_id',          userId);
  fd.append('new_password',     pw);
  fd.append('confirm_password', cpw);

  var xhr = new XMLHttpRequest();
  xhr.open('POST', '<?= APP_URL ?>/admin/ajax/change_password.php', true);
  xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
  xhr.onload = function() {
    var res;
    try { res = JSON.parse(xhr.responseText); } catch(e) { res = { ok: false, message: 'Unexpected server response.' }; }
    btn.disabled = false;
    btn.innerHTML = '<i data-lucide="shield-check"></i><span id="pwSubmitLabel">Update Password</span>';
    if (typeof lucide !== 'undefined') lucide.createIcons();
    if (res.ok) {
      $('pwBannerOk').textContent  = '✅ ' + res.message + ' The user can now log in with the new password.';
      $('pwBannerOk').style.display = 'flex';
      $('pwBannerErr').style.display = 'none';
      $('pwNew').value = '';
      $('pwConfirm').value = '';
      pwOnInput();
    } else {
      pwShowErr('❌ ' + (res.message || 'Update failed. Please try again.'));
    }
  };
  xhr.onerror = function() {
    btn.disabled = false;
    btn.innerHTML = '<i data-lucide="shield-check"></i><span>Update Password</span>';
    if (typeof lucide !== 'undefined') lucide.createIcons();
    pwShowErr('❌ Network error. Please check your connection and try again.');
  };
  xhr.send(fd);
}

function pwShowErr(msg) {
  var el = document.getElementById('pwBannerErr');
  el.textContent = msg;
  el.style.display = 'flex';
  el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
</script>
</body>
</html>

