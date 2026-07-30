<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin,manager');

$db = getDB();

/* ── Categories ─────────────────────────────────────────────────── */
$CATEGORIES = [
    'Uniform Vendor'                  => 'Uniform Vendor',
    'Walkie Talkie Supplier'          => 'Walkie Talkie Supplier',
    'Metal Detector'                  => 'Metal Detector',
    'PSARA Training Centers'          => 'PSARA Training Centers',
    'Life Insurance Companies'        => 'Life Insurance Companies',
    'Shoes'                           => 'Shoes',
    'Software and Websites'           => 'Software and Websites',
    'GPS Tracking System'             => 'GPS Tracking System',
    'Medical Kits'                    => 'Medical Kits',
    'PF & ESIC Consultants'           => 'PF & ESIC Consultants',
    'CA'                              => 'CA',
    'Stationary Suppliers'            => 'Stationary Suppliers',
    'ID Card Manufacturing'           => 'ID Card Manufacturing',
    'Attendance Machines'             => 'Attendance Machines',
    'Boom Barriers'                   => 'Boom Barriers',
    'Housekeeping Suppliers'          => 'Housekeeping Suppliers',
    'Housekeeping Material Suppliers' => 'Housekeeping Material Suppliers',
    'Alarm Systems'                   => 'Alarm Systems',
    'PSARA Consultants'               => 'PSARA Consultants',
    /* Legacy keys preserved so existing rows still resolve to their old labels */
    'Communication'                   => 'Walkie Talkies & Communication',
    'Surveillance'                    => 'CCTV & Surveillance',
    'Transport'                       => 'Transport & Vehicles',
    'Uniforms'                        => 'Uniforms & Gear',
    'Technology'                      => 'Security Technology',
    'Medical'                         => 'Medical & First Aid',
    'Training'                        => 'Training & Certification',
    'Drones'                          => 'Drones & Aerial',
    'Other'                           => 'Other Services',
];

/* ── POST actions ───────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    /* ADD */
    if ($action === 'add') {
        $addPin  = preg_replace('/[^0-9]/', '', trim($_POST['pincode'] ?? ''));
        $addCity = trim($_POST['city']  ?? '');
        $addSt   = trim($_POST['state'] ?? '');
        if (strlen($addPin) === 6) {
            $pl = gdLookupPincode($addPin);
            if ($pl !== null) { $addCity = $pl['city']; $addSt = $pl['state']; }
        }
        $db->prepare(
            "INSERT INTO vendors (name,category,tagline,description,contact_person,email,phone,whatsapp,website,pincode,city,state,services,listing_fee,status)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute([
            trim($_POST['name']         ?? ''),
            trim($_POST['category']     ?? ''),
            trim($_POST['tagline']      ?? ''),
            trim($_POST['description']  ?? ''),
            trim($_POST['contact_person'] ?? ''),
            trim($_POST['email']        ?? ''),
            trim($_POST['phone']        ?? ''),
            trim($_POST['whatsapp']     ?? ''),
            trim($_POST['website']      ?? ''),
            $addPin,
            $addCity,
            $addSt,
            trim($_POST['services']     ?? ''),
            (float)($_POST['listing_fee'] ?? 0),
            'active',
        ]);
        $newVendorId = (int)$db->lastInsertId();
        require_once __DIR__ . '/../config/public_ids.php';
        ensurePublicId('vendors', $newVendorId);
        setFlash('success', 'Vendor "' . trim($_POST['name']) . '" added successfully.');

    /* EDIT */
    } elseif ($action === 'edit') {
        $id = (int)($_POST['vendor_id'] ?? 0);
        if ($id) {
            $editPin  = preg_replace('/[^0-9]/', '', trim($_POST['pincode'] ?? ''));
            $editCity = trim($_POST['city']  ?? '');
            $editSt   = trim($_POST['state'] ?? '');
            if (strlen($editPin) === 6) {
                $pl = gdLookupPincode($editPin);
                if ($pl !== null) { $editCity = $pl['city']; $editSt = $pl['state']; }
            }
            $db->prepare(
                "UPDATE vendors SET name=?,category=?,tagline=?,description=?,contact_person=?,email=?,phone=?,whatsapp=?,website=?,pincode=?,city=?,state=?,services=?,listing_fee=? WHERE id=?"
            )->execute([
                trim($_POST['name']         ?? ''),
                trim($_POST['category']     ?? ''),
                trim($_POST['tagline']      ?? ''),
                trim($_POST['description']  ?? ''),
                trim($_POST['contact_person'] ?? ''),
                trim($_POST['email']        ?? ''),
                trim($_POST['phone']        ?? ''),
                trim($_POST['whatsapp']     ?? ''),
                trim($_POST['website']      ?? ''),
                $editPin,
                $editCity,
                $editSt,
                trim($_POST['services']     ?? ''),
                (float)($_POST['listing_fee'] ?? 0),
                $id,
            ]);
            setFlash('success', 'Vendor updated successfully.');
        }

    /* TOGGLE STATUS */
    } elseif ($action === 'toggle_status') {
        $id = (int)($_POST['vendor_id'] ?? 0);
        if ($id) {
            $db->prepare("UPDATE vendors SET status = IF(status='active','inactive','active') WHERE id=?")->execute([$id]);
            setFlash('success', 'Vendor status updated.');
        }

    /* DELETE */
    } elseif ($action === 'delete') {
        $id = (int)($_POST['vendor_id'] ?? 0);
        if ($id) {
            $db->prepare("DELETE FROM vendors WHERE id=?")->execute([$id]);
            setFlash('success', 'Vendor deleted.');
        }
    }

    header('Location: vendors.php'); exit;
}

/* ── GET: list + optional edit mode ────────────────────────────── */
$editVendor = null;
$mode = $_GET['action'] ?? 'list';

if ($mode === 'edit' && isset($_GET['id'])) {
    $editVendor = $db->prepare("SELECT * FROM vendors WHERE id=?");
    $editVendor->execute([(int)$_GET['id']]);
    $editVendor = $editVendor->fetch();
    if (!$editVendor) { $mode = 'list'; }
}

$filterCat = $_GET['cat'] ?? '';
$filterStatus = $_GET['status'] ?? '';

$where = '1=1';
$params = [];
if ($filterCat) { $where .= ' AND category=?'; $params[] = $filterCat; }
if ($filterStatus) { $where .= ' AND status=?'; $params[] = $filterStatus; }

$vendors = $db->prepare("SELECT * FROM vendors WHERE $where ORDER BY created_at DESC");
$vendors->execute($params);
$vendors = $vendors->fetchAll();

$totalActive   = (int)$db->query("SELECT COUNT(*) FROM vendors WHERE status='active'")->fetchColumn();
$totalInactive = (int)$db->query("SELECT COUNT(*) FROM vendors WHERE status='inactive'")->fetchColumn();
$totalAll      = $totalActive + $totalInactive;

$flash     = getFlash();
$activeNav = 'vendors';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Vendors — GooseDock Admin</title>
  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="apple-touch-icon" sizes="192x192" href="<?= APP_URL ?>/assets/img/favicon-192.png">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <script src="<?= APP_URL ?>/assets/js/pincode-autofill.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <?php require_once __DIR__ . '/includes/directory_css.php'; ?>
  <style>
    /* ── KPI strip ──────────────────────────────────────────── */
    .v-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:20px}
    @media(max-width:768px){
      .v-kpis{grid-template-columns:repeat(2,1fr) !important;gap:8px}
      .v-grid{grid-template-columns:1fr !important;gap:12px}
      .v-card-head{padding:12px !important;gap:10px}
      .v-avatar{width:38px;height:38px;font-size:.95rem}
      .v-card-name{font-size:.86rem}
      .v-card-tagline{font-size:.7rem}
    }
    .v-kpi{
      position:relative;background:#fff;border:1px solid rgba(44,106,84,.1);
      padding:16px 18px;display:flex;align-items:center;gap:14px;
      box-shadow:0 4px 12px rgba(44,106,84,.04);
      transition:transform .18s cubic-bezier(.22,1,.36,1),box-shadow .18s,border-color .18s;
      overflow:hidden;
    }
    .v-kpi::before{
      content:'';position:absolute;inset:0 auto 0 0;width:3px;background:#2c6a54;
      transition:width .18s;
    }
    .v-kpi:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(44,106,84,.1);border-color:rgba(44,106,84,.2)}
    .v-kpi:hover::before{width:4px}
    .v-kpi.coral::before{background:#c0654a}
    .v-kpi.ink::before{background:#6b6b6b}
    .v-kpi.warn::before{background:#c0654a}
    .v-kpi-ic{
      flex-shrink:0;width:40px;height:40px;display:flex;align-items:center;justify-content:center;
      background:rgba(44,106,84,.08);color:#2c6a54;border-radius:10px;
    }
    .v-kpi.coral .v-kpi-ic{background:rgba(192,101,74,.12);color:#c0654a}
    .v-kpi.warn  .v-kpi-ic{background:rgba(192,101,74,.2);color:#c0654a}
    .v-kpi.ink   .v-kpi-ic{background:rgba(107,107,107,.1);color:#6b6b6b}
    .v-kpi-ic svg{width:20px;height:20px}
    .v-kpi-body{flex:1;min-width:0}
    .v-kpi-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.7rem;font-weight:900;color:#1a1414;line-height:1;letter-spacing:-.5px}
    .v-kpi.coral .v-kpi-num{color:#c0654a}
    .v-kpi.warn  .v-kpi-num{color:#c0654a}
    .v-kpi.ink   .v-kpi-num{color:#6b6b6b}
    .v-kpi-label{font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;color:rgba(26,20,20,.55);text-transform:uppercase;letter-spacing:1px;margin-top:6px}
    /* Keep old gradient class working but make it solid emerald for consistency */
    .v-kpi-num.grad{background:none;-webkit-text-fill-color:#2c6a54;color:#2c6a54}

    /* ── Filter row ─────────────────────────────────────────── */
    .v-filters { display:flex; align-items:center; gap:var(--sp-3); flex-wrap:wrap; margin-bottom:var(--sp-5); }
    .v-select {
      padding:7px 32px 7px 12px; border-radius:var(--r-lg); border:1.5px solid var(--border);
      background:var(--bg-2) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%236b7280' stroke-width='2.5'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E") no-repeat right 10px center;
      color:var(--ink); font-family:var(--font-body); font-size:.84rem;
      appearance:none; cursor:pointer; outline:none;
    }
    .v-select:focus { border-color:var(--accent); box-shadow:0 0 0 3px rgba(44,106,84,.1); }
    .btn-add-vendor {
      display:inline-flex; align-items:center; gap:7px;
      padding:8px 18px; border-radius:var(--r-full);
      background:var(--grad); color:#fff;
      font-size:.84rem; font-weight:600; border:none; cursor:pointer;
      box-shadow:var(--sh-btn); transition:opacity .15s; text-decoration:none; margin-left:auto;
    }
    .btn-add-vendor:hover { opacity:.88; }

    /* ── Form card — Editorial design ──────────────────────── */
    .v-form-card {
      background:linear-gradient(180deg, #FFFEFA 0%, #FAF9F5 100%);
      border:1px solid rgba(44,106,84,.12);
      border-radius:16px;
      padding:32px 36px;
      margin-bottom:24px;
      box-shadow:
        0 4px 18px rgba(44,106,84,.08),
        0 1px 4px rgba(0,0,0,.04),
        inset 0 1px 0 rgba(255,255,255,.5);
      position:relative;
      overflow:hidden;
    }
    /* Coral accent stripe at the top */
    .v-form-card::before{
      content:'';position:absolute;top:0;left:0;right:0;height:3px;
      background:linear-gradient(90deg,#2c6a54 0%,#2c6a54 30%,#c0654a 60%,#c0654a 100%);
    }
    .v-form-title {
      font-size:1.15rem; font-weight:800; color:#2c6a54;
      font-family:'Plus Jakarta Sans',sans-serif;
      margin:0 0 6px 0;
      display:flex; align-items:center; gap:10px;
      letter-spacing:-.2px;
    }
    .v-form-title::before{
      content:'';width:4px;height:20px;border-radius:2px;
      background:linear-gradient(180deg,#c0654a,#c0654a);
    }
    .v-form-subtitle{
      font-size:.78rem;color:rgba(26,20,20,.55);font-weight:500;
      margin:0 0 24px 14px;
    }
    .v-form-section{
      font-size:.66rem;font-weight:800;letter-spacing:1.6px;
      text-transform:uppercase;color:#c0654a;
      margin:14px 0 10px;
      display:flex;align-items:center;gap:10px;
      grid-column:1/-1;
    }
    .v-form-section::after{
      content:'';flex:1;height:1px;
      background:linear-gradient(90deg,rgba(192,101,74,.35),transparent);
    }
    .v-form-grid {
      display:grid; grid-template-columns:1fr 1fr;
      gap:18px 22px;
    }
    @media (max-width:640px) { .v-form-grid { grid-template-columns:1fr; gap:14px } }
    .v-form-grid .full { grid-column:1/-1; }
    .v-field { display:flex; flex-direction:column; gap:7px; position:relative; }
    .v-label {
      font-size:.7rem; font-weight:800; color:#2c6a54;
      text-transform:uppercase; letter-spacing:1.2px;
      font-family:'Plus Jakarta Sans',sans-serif;
      display:flex;align-items:center;gap:6px;
    }
    .v-label .req{color:#c0654a;font-size:.85rem;line-height:0}
    .v-input {
      padding:11px 14px;
      border-radius:10px;
      border:1.5px solid rgba(44,106,84,.18);
      background:#FFFEFA;
      color:#1a1414;
      font-family:'Inter',sans-serif;
      font-size:.92rem;
      font-weight:500;
      outline:none;
      transition:all .25s cubic-bezier(.4,0,.2,1);
      box-shadow:inset 0 1px 0 rgba(255,255,255,.8),0 1px 2px rgba(44,106,84,.04);
    }
    .v-input::placeholder{color:rgba(26,20,20,.32);font-weight:400}
    .v-input:hover{border-color:rgba(44,106,84,.3);background:#fff}
    .v-input:focus {
      border-color:#c0654a;
      background:#fff;
      box-shadow:
        0 0 0 4px rgba(192,101,74,.14),
        0 4px 12px rgba(192,101,74,.1),
        inset 0 1px 0 rgba(255,255,255,.8);
    }
    select.v-input{cursor:pointer;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%230d5944' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:36px;appearance:none;-webkit-appearance:none}
    textarea.v-input { resize:vertical; min-height:90px; line-height:1.5 }
    .v-checkbox-row { display:flex; align-items:center; gap:var(--sp-2); }
    .v-checkbox-row input[type=checkbox] { width:16px; height:16px; accent-color:#c0654a; cursor:pointer; }
    .v-checkbox-label { font-size:.88rem; font-weight:500; color:var(--ink-2); cursor:pointer; }
    .v-form-actions {
      display:flex; gap:14px;
      margin-top:32px;padding-top:22px;
      border-top:1px solid rgba(44,106,84,.1);
      flex-wrap:wrap;
    }
    .btn-v-save {
      display:inline-flex; align-items:center; gap:8px;
      padding:12px 28px;
      border-radius:10px;
      background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
      color:#FAF9F5;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.86rem; font-weight:800; letter-spacing:.3px;
      border:1px solid #2c6a54;
      cursor:pointer;
      box-shadow:
        0 6px 14px rgba(44,106,84,.32),
        0 2px 4px rgba(0,0,0,.08),
        inset 0 1px 0 rgba(255,255,255,.22),
        inset 0 -1px 0 rgba(0,0,0,.18);
      text-shadow:0 1px 2px rgba(0,0,0,.35);
      transition:all .25s cubic-bezier(.4,0,.2,1);
    }
    .btn-v-save:hover {
      transform:translateY(-2px) scale(1.02);
      border-color:#c0654a;
      box-shadow:
        0 0 0 2px rgba(192,101,74,.4),
        0 0 22px rgba(192,101,74,.6),
        0 12px 26px rgba(192,101,74,.45),
        0 4px 8px rgba(0,0,0,.12),
        inset 0 1px 0 rgba(255,255,255,.28),
        inset 0 -1px 0 rgba(0,0,0,.2);
    }
    .btn-v-save:active{transform:translateY(0) scale(.99)}
    .btn-v-cancel {
      display:inline-flex; align-items:center; gap:7px;
      padding:12px 22px;
      border-radius:10px;
      background:#fff;
      color:#3d2e26;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.86rem; font-weight:700; letter-spacing:.3px;
      border:1.5px solid rgba(44,106,84,.18);
      cursor:pointer; text-decoration:none;
      box-shadow:0 2px 6px rgba(44,106,84,.06),inset 0 1px 0 rgba(255,255,255,.5);
      transition:all .25s cubic-bezier(.4,0,.2,1);
    }
    .btn-v-cancel:hover {
      background:rgba(192,101,74,.06);
      border-color:#c0654a;
      color:#c0654a;
      transform:translateY(-1px);
    }

    /* ══════════════════════════════════════════════════
       Vendor Cards — 3D panel redesign
    ══════════════════════════════════════════════════ */
    .v-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(320px,1fr)); gap:18px; }

    .v-card {
      background:#fff;
      border:1px solid rgba(0,0,0,.09);
      border-radius:18px;
      overflow:hidden;
      box-shadow:
        0 1px 0 rgba(255,255,255,.9) inset,
        0 -1px 0 rgba(0,0,0,.05) inset,
        0 4px 8px rgba(0,0,0,.05),
        0 12px 30px rgba(0,0,0,.07),
        0 24px 48px rgba(0,0,0,.04);
      transition:transform .22s cubic-bezier(.4,0,.2,1),box-shadow .22s;
    }
    .v-card:hover {
      transform:translateY(-3px);
      box-shadow:
        0 1px 0 rgba(255,255,255,.9) inset,
        0 6px 16px rgba(0,0,0,.09),
        0 20px 44px rgba(0,0,0,.1),
        0 32px 64px rgba(0,0,0,.05);
    }

    /* ── Coloured header band ── */
    .v-card-head {
      padding:16px 18px;
      display:flex;align-items:flex-start;gap:13px;
      position:relative;
      box-shadow:inset 0 1px 0 rgba(255,255,255,.18),0 2px 0 rgba(0,0,0,.09);
    }
    .v-card-head::after {
      content:'';position:absolute;inset:0;pointer-events:none;
      background:repeating-linear-gradient(-45deg,rgba(255,255,255,.03) 0px,rgba(255,255,255,.03) 1px,transparent 1px,transparent 8px);
    }
    .v-head-active   { background:linear-gradient(135deg,#2c6a54 0%,#2c6a54 50%,#2c6a54 100%); }
    .v-head-inactive { background:linear-gradient(135deg,#6b7280 0%,#4b5563 50%,#374151 100%); }

    /* avatar tile — frosted glass */
    .v-avatar {
      width:44px;height:44px;border-radius:12px;flex-shrink:0;
      background:rgba(255,255,255,.18);
      border:1px solid rgba(255,255,255,.28);
      box-shadow:inset 0 1px 0 rgba(255,255,255,.3),0 3px 8px rgba(0,0,0,.18);
      display:flex;align-items:center;justify-content:center;
      font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:1.1rem;
      color:#FAF9F5;
    }

    .v-card-name {
      font-family:'Plus Jakarta Sans',sans-serif;
      font-weight:800;font-size:.92rem;color:#FAF9F5;
      line-height:1.2;letter-spacing:-.1px;
    }
    .v-card-tagline {
      font-size:.72rem;color:rgba(250,249,245,.65);margin-top:2px;
    }

    /* category pill + status chip — frosted glass in header */
    .v-cat-pill {
      display:inline-flex;align-items:center;gap:4px;
      padding:2px 8px;border-radius:999px;
      background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);
      color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.6rem;font-weight:700;letter-spacing:.3px;
      box-shadow:inset 0 1px 0 rgba(255,255,255,.2);
    }
    .v-status-chip {
      display:inline-flex;align-items:center;gap:4px;
      padding:2px 8px;border-radius:999px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.6rem;font-weight:800;letter-spacing:.3px;text-transform:uppercase;
    }
    .vsc-active   { background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.28);color:#FAF9F5; }
    .vsc-inactive { background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.22);color:rgba(250,249,245,.8); }

    /* ── Card body ── */
    .v-card-body {
      padding:14px 18px;
      background:#fff;
      border-bottom:1px solid rgba(0,0,0,.06);
    }
    .v-contact-row {
      display:flex;align-items:center;gap:8px;
      font-size:.8rem;color:#4b5563;padding:3px 0;
    }
    .v-contact-row strong { color:#1a1414;font-weight:650; }
    .v-fee {
      margin-top:8px;font-size:.75rem;color:rgba(26,20,20,.5);
      font-family:'Plus Jakarta Sans',sans-serif;font-weight:600;
    }
    .v-fee strong {
      font-variant-numeric:tabular-nums;color:#059669;font-weight:800;
      background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.18);
      border-radius:6px;padding:1px 6px;font-family:monospace;
    }

    /* ── Actions bar ── */
    .v-card-actions {
      padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;
      background:rgba(246,244,240,.5);
    }
    .btn-va {
      display:inline-flex;align-items:center;gap:5px;
      padding:5px 13px;border-radius:0;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.68rem;font-weight:800;letter-spacing:.4px;
      border:1px solid;cursor:pointer;text-decoration:none;
      transition:all .18s cubic-bezier(.4,0,.2,1);
      white-space:nowrap;
    }
    /* Edit — emerald */
    .btn-va-edit {
      background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 55%,#2c6a54 100%);
      border-color:#062e1e;color:#FAF9F5;
      box-shadow:0 3px 8px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.2);
      text-shadow:0 1px 1px rgba(0,0,0,.25);
    }
    .btn-va-edit:hover {
      color:#FAF9F5;transform:translateY(-1px);
      box-shadow:0 5px 14px rgba(44,106,84,.4),inset 0 1px 0 rgba(255,255,255,.22);
    }
    /* Deactivate — coral */
    .btn-va-toggle {
      background:linear-gradient(180deg,#c0654a 0%,#c0654a 55%,#c0654a 100%);
      border-color:#8c3d18;color:#FAF9F5;
      box-shadow:0 3px 8px rgba(192,101,74,.36),inset 0 1px 0 rgba(255,255,255,.2);
      text-shadow:0 1px 1px rgba(0,0,0,.22);
    }
    .btn-va-toggle:hover {
      color:#FAF9F5;transform:translateY(-1px);
      box-shadow:0 5px 14px rgba(192,101,74,.44);
    }
    /* Activate — green */
    .btn-va-toggle.active {
      background:linear-gradient(180deg,#34c88a 0%,#10b981 55%,#047857 100%);
      border-color:#047857;color:#fff;
      box-shadow:0 3px 8px rgba(16,185,129,.32),inset 0 1px 0 rgba(255,255,255,.25);
    }
    .btn-va-toggle.active:hover {
      color:#fff;transform:translateY(-1px);
      box-shadow:0 5px 14px rgba(16,185,129,.42);
    }
    /* Delete — red */
    .btn-va-delete {
      background:linear-gradient(180deg,#f87171 0%,#ef4444 55%,#b91c1c 100%);
      border-color:#991b1b;color:#FAF9F5;
      box-shadow:0 3px 8px rgba(239,68,68,.32),inset 0 1px 0 rgba(255,255,255,.2);
      text-shadow:0 1px 1px rgba(0,0,0,.22);
    }
    .btn-va-delete:hover {
      color:#FAF9F5;transform:translateY(-1px);
      box-shadow:0 5px 14px rgba(239,68,68,.42);
    }
    .btn-va:active { transform:translateY(0) !important; }
  </style>
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>
  <div id="sidebarOverlay" class="sidebar-overlay"></div>

  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="topbar-title">Vendors &amp; Partners</div>
          <div class="topbar-sub"><?= $totalAll ?> vendor<?= $totalAll !== 1 ? 's' : '' ?> listed</div>
        </div>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--sp-4);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- KPI strip -->
      <div class="v-kpis">
        <div class="v-kpi">
          <div class="v-kpi-ic"><i data-lucide="store"></i></div>
          <div class="v-kpi-body">
            <div class="v-kpi-num"><?= $totalAll ?></div>
            <div class="v-kpi-label">Total Vendors</div>
          </div>
        </div>
        <div class="v-kpi">
          <div class="v-kpi-ic"><i data-lucide="check-circle-2"></i></div>
          <div class="v-kpi-body">
            <div class="v-kpi-num"><?= $totalActive ?></div>
            <div class="v-kpi-label">Active</div>
          </div>
        </div>
        <div class="v-kpi ink">
          <div class="v-kpi-ic"><i data-lucide="pause-circle"></i></div>
          <div class="v-kpi-body">
            <div class="v-kpi-num"><?= $totalInactive ?></div>
            <div class="v-kpi-label">Inactive</div>
          </div>
        </div>
      </div>

      <?php dirTabs([
        ['key'=>'',         'label'=>'All',      'icon'=>'list',        'count'=>$totalAll],
        ['key'=>'active',   'label'=>'Active',   'icon'=>'check-circle','count'=>$totalActive],
        ['key'=>'inactive', 'label'=>'Inactive', 'icon'=>'pause-circle','count'=>$totalInactive],
      ], $filterStatus, APP_URL . '/admin/vendors.php'); ?>

      <?php if ($mode === 'add' || $mode === 'edit'): ?>
      <!-- ── Add / Edit Form ──────────────────────────────── -->
      <div class="v-form-card">
        <div class="v-form-title">
          <i data-lucide="<?= $mode === 'edit' ? 'pencil' : 'plus-circle' ?>" style="width:18px;height:18px;color:#c0654a;"></i>
          <?= $mode === 'edit' ? 'Edit Vendor' : 'Add New Vendor' ?>
        </div>
        <p class="v-form-subtitle"><?= $mode === 'edit' ? 'Update vendor information below.' : 'Fill in the vendor details below to add a new supplier to the directory.' ?></p>

        <form method="POST" action="vendors.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="<?= $mode === 'edit' ? 'edit' : 'add' ?>">
          <?php if ($mode === 'edit' && $editVendor): ?>
          <input type="hidden" name="vendor_id" value="<?= $editVendor['id'] ?>">
          <?php endif; ?>

          <div class="v-form-grid">
            <!-- ── Section: Identity ── -->
            <div class="v-form-section"><i data-lucide="building-2" style="width:13px;height:13px"></i> Business Identity</div>
            <!-- Name -->
            <div class="v-field">
              <label class="v-label" for="vname">Vendor / Company Name <span class="req">*</span></label>
              <input class="v-input" type="text" id="vname" name="name" required
                     value="<?= e($editVendor['name'] ?? '') ?>" placeholder="e.g. SecureTalk Systems">
            </div>
            <!-- Category -->
            <div class="v-field">
              <label class="v-label" for="vcat">Category <span class="req">*</span></label>
              <select class="v-input" id="vcat" name="category" required>
                <option value="">— Select Category —</option>
                <?php foreach ($CATEGORIES as $key => $label): ?>
                <option value="<?= $key ?>" <?= ($editVendor['category'] ?? '') === $key ? 'selected' : '' ?>>
                  <?= $label ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <!-- Tagline -->
            <div class="v-field full">
              <label class="v-label" for="vtagline">Tagline / Short Description</label>
              <input class="v-input" type="text" id="vtagline" name="tagline"
                     value="<?= e($editVendor['tagline'] ?? '') ?>" placeholder="One-liner about what they offer">
            </div>
            <!-- Description -->
            <div class="v-field full">
              <label class="v-label" for="vdesc">Full Description</label>
              <textarea class="v-input" id="vdesc" name="description" rows="3"
                        placeholder="Detailed overview of vendor's services and experience..."><?= e($editVendor['description'] ?? '') ?></textarea>
            </div>
            <!-- Services -->
            <div class="v-field full">
              <label class="v-label" for="vservices">Services Offered <span style="color:rgba(26,20,20,.4);text-transform:none;font-weight:500;letter-spacing:0;font-size:.7rem;margin-left:4px;">(one per line)</span></label>
              <textarea class="v-input" id="vservices" name="services" rows="4"
                        placeholder="Walkie Talkie Rental&#10;Radio Equipment Sale&#10;On-site Communication Setup"><?= e($editVendor['services'] ?? '') ?></textarea>
            </div>

            <!-- ── Section: Contact ── -->
            <div class="v-form-section"><i data-lucide="phone" style="width:13px;height:13px"></i> Contact Information</div>
            <!-- Contact Person -->
            <div class="v-field">
              <label class="v-label" for="vcontact">Contact Person <span class="req">*</span></label>
              <input class="v-input" type="text" id="vcontact" name="contact_person" required
                     value="<?= e($editVendor['contact_person'] ?? '') ?>" placeholder="Full name">
            </div>
            <!-- Phone -->
            <div class="v-field">
              <label class="v-label" for="vphone">Phone <span class="req">*</span></label>
              <input class="v-input" type="tel" id="vphone" name="phone" required
                     value="<?= e($editVendor['phone'] ?? '') ?>" placeholder="+91 98765 43210">
            </div>
            <!-- WhatsApp -->
            <div class="v-field">
              <label class="v-label" for="vwhatsapp">WhatsApp</label>
              <input class="v-input" type="tel" id="vwhatsapp" name="whatsapp"
                     value="<?= e($editVendor['whatsapp'] ?? '') ?>" placeholder="+91 98765 43210">
            </div>
            <!-- Email -->
            <div class="v-field">
              <label class="v-label" for="vemail">Email</label>
              <input class="v-input" type="email" id="vemail" name="email"
                     value="<?= e($editVendor['email'] ?? '') ?>" placeholder="vendor@company.com">
            </div>
            <!-- Website -->
            <div class="v-field full">
              <label class="v-label" for="vweb">Website</label>
              <input class="v-input" type="url" id="vweb" name="website"
                     value="<?= e($editVendor['website'] ?? '') ?>" placeholder="https://...">
            </div>

            <!-- ── Section: Location & Billing ── -->
            <div class="v-form-section"><i data-lucide="map-pin" style="width:13px;height:13px"></i> Location &amp; Billing</div>
            <!-- PIN Code -->
            <div class="v-field">
              <label class="v-label" for="vpincode">PIN Code <span style="color:rgba(26,20,20,.4);text-transform:none;letter-spacing:0;font-size:.68rem;margin-left:4px;font-weight:500">(auto-fills city/state)</span></label>
              <input class="v-input" type="text" id="vpincode" name="pincode" maxlength="6"
                     inputmode="numeric" pattern="\d{6}" placeholder="e.g. 400001"
                     value="<?= e($editVendor['pincode'] ?? '') ?>" autocomplete="postal-code">
              <div id="vpincodeResult" class="gd-pin-status"></div>
            </div>
            <!-- City -->
            <div class="v-field">
              <label class="v-label" for="vcity">City</label>
              <input class="v-input" type="text" id="vcity" name="city"
                     value="<?= e($editVendor['city'] ?? '') ?>" placeholder="Auto-detected"
                     autocomplete="address-level2"<?= !empty($editVendor['pincode']) && !empty($editVendor['city']) ? ' readonly class="v-input gd-locked"' : '' ?>>
            </div>
            <!-- State -->
            <div class="v-field">
              <label class="v-label" for="vstate">State</label>
              <input class="v-input" type="text" id="vstate" name="state"
                     value="<?= e($editVendor['state'] ?? '') ?>" placeholder="Auto-detected"
                     autocomplete="address-level1"<?= !empty($editVendor['pincode']) && !empty($editVendor['state']) ? ' readonly class="v-input gd-locked"' : '' ?>>
            </div>
            <!-- Listing Fee -->
            <div class="v-field full">
              <label class="v-label" for="vfee">Listing Fee Paid (₹)</label>
              <input class="v-input" type="number" id="vfee" name="listing_fee" min="0" step="0.01"
                     value="<?= e((string)($editVendor['listing_fee'] ?? '0')) ?>" placeholder="0">
            </div>
          </div>

          <div class="v-form-actions">
            <button type="submit" class="btn-v-save">
              <i data-lucide="save" style="width:15px;height:15px;"></i>
              <?= $mode === 'edit' ? 'Save Changes' : 'Add Vendor' ?>
            </button>
            <a href="vendors.php" class="btn-v-cancel">
              <i data-lucide="x" style="width:14px;height:14px;"></i> Cancel
            </a>
          </div>
        </form>
      </div>

      <?php else: ?>
      <!-- ── Filters + Add button ─────────────────────────── -->
      <div class="v-filters">
        <form method="GET" action="vendors.php" style="display:contents;">
          <select class="v-select" name="cat" onchange="this.form.submit()">
            <option value="">All Categories</option>
            <?php foreach ($CATEGORIES as $key => $label): ?>
            <option value="<?= $key ?>" <?= $filterCat === $key ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
          <select class="v-select" name="status" onchange="this.form.submit()">
            <option value="">All Status</option>
            <option value="active"   <?= $filterStatus === 'active'   ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $filterStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
          </select>
        </form>
        <a href="vendors.php?action=add" class="btn-add-vendor">
          <i data-lucide="plus" style="width:16px;height:16px;"></i> Add Vendor
        </a>
      </div>
      <?php endif; ?>

      <!-- ── Vendor Grid ──────────────────────────────────── -->
      <?php if (empty($vendors) && $mode === 'list'): ?>
      <div class="empty-state">
        <div class="empty-icon"><i data-lucide="store" style="width:28px;height:28px;"></i></div>
        <div class="empty-title">No vendors yet</div>
        <div class="empty-desc">Add your first vendor partner using the button above.</div>
      </div>
      <?php elseif ($mode === 'list'): ?>
      <div class="v-grid">
        <?php foreach ($vendors as $v): ?>
        <div class="v-card">

          <div class="v-card-head <?= $v['status'] === 'active' ? 'v-head-active' : 'v-head-inactive' ?>">
            <div class="v-avatar"><?= strtoupper(substr($v['name'], 0, 1)) ?></div>
            <div style="flex:1;min-width:0;">
              <div class="v-card-name"><?= e($v['name']) ?></div>
              <?php if ($v['tagline']): ?>
              <div class="v-card-tagline"><?= e($v['tagline']) ?></div>
              <?php endif; ?>
              <div style="margin-top:7px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                <span class="v-cat-pill">
                  <i data-lucide="tag" style="width:9px;height:9px;"></i>
                  <?= e($CATEGORIES[$v['category']] ?? $v['category']) ?>
                </span>
                <span class="v-status-chip <?= $v['status'] === 'active' ? 'vsc-active' : 'vsc-inactive' ?>">
                  <?= $v['status'] === 'active' ? '● Active' : '○ Inactive' ?>
                </span>
              </div>
            </div>
          </div>

          <div class="v-card-body">
            <?php if ($v['contact_person']): ?>
            <div class="v-contact-row">
              <i data-lucide="user" style="width:13px;height:13px;color:var(--ink-4);flex-shrink:0;"></i>
              <strong><?= e($v['contact_person']) ?></strong>
            </div>
            <?php endif; ?>
            <div class="v-contact-row">
              <i data-lucide="phone" style="width:13px;height:13px;color:var(--ink-4);flex-shrink:0;"></i>
              <?= e($v['phone']) ?>
            </div>
            <?php if ($v['email']): ?>
            <div class="v-contact-row">
              <i data-lucide="mail" style="width:13px;height:13px;color:var(--ink-4);flex-shrink:0;"></i>
              <?= e($v['email']) ?>
            </div>
            <?php endif; ?>
            <?php if ($v['city']): ?>
            <div class="v-contact-row">
              <i data-lucide="map-pin" style="width:13px;height:13px;color:var(--ink-4);flex-shrink:0;"></i>
              <?= e($v['city']) ?><?= $v['state'] ? ', ' . e($v['state']) : '' ?>
            </div>
            <?php endif; ?>
            <div style="margin-top:var(--sp-2);" class="v-fee">
              Listing fee: <strong>&#8377;<?= number_format((float)$v['listing_fee']) ?></strong>
            </div>
          </div>

          <div class="v-card-actions">
            <a href="vendors.php?action=edit&id=<?= $v['id'] ?>" class="btn-va btn-va-edit">
              <i data-lucide="pencil" style="width:13px;height:13px;"></i> Edit
            </a>
            <form method="POST" action="vendors.php" style="display:contents;">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="toggle_status">
              <input type="hidden" name="vendor_id" value="<?= $v['id'] ?>">
              <button type="submit" class="btn-va btn-va-toggle <?= $v['status'] === 'active' ? 'active' : '' ?>">
                <i data-lucide="<?= $v['status'] === 'active' ? 'eye-off' : 'eye' ?>" style="width:13px;height:13px;"></i>
                <?= $v['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
              </button>
            </form>
            <form method="POST" action="vendors.php" style="display:contents;"
                  onsubmit="return confirm('Delete vendor &quot;<?= e(addslashes($v['name'])) ?>&quot;? This cannot be undone.')">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="vendor_id" value="<?= $v['id'] ?>">
              <button type="submit" class="btn-va btn-va-delete">
                <i data-lucide="trash-2" style="width:13px;height:13px;"></i> Delete
              </button>
            </form>
          </div>

        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script>
  lucide.createIcons();
  // Sidebar toggle handled by sidebar.php's embedded script — no duplicate binding here.
  gdPincodeAutofill({ pin:'vpincode', city:'vcity', state:'vstate',
    result:'vpincodeResult', api:'<?= APP_URL ?>/api/pincode.php' });
</script>
</body>
</html>

