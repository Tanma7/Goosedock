<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('vendor');
require_once __DIR__ . '/../config/vendor_profile.php';
require_once __DIR__ . '/../config/public_ids.php';
require_once __DIR__ . '/../config/notif_count.php';

$uid  = currentUserId();
$user = currentUser();
$db   = getDB();
ensurePublicId('users', $uid);

$vendor = vendorByUserId($uid);
if (!$vendor) {
    $db->prepare("INSERT INTO vendors (user_id, name, category, contact_person, phone, city, status) VALUES (?,?,?,?,?,?,'active')")
        ->execute([$uid, $user['name'], 'Other', $user['name'], $user['phone'] ?? '', '—']);
    $vendor = vendorByUserId($uid);
}

$vendorId = (int)$vendor['id'];
$vpid     = ensurePublicId('vendors', $vendorId);
$uploadsRoot = __DIR__ . '/../uploads/vendor/' . $uid;
if (!is_dir($uploadsRoot)) @mkdir($uploadsRoot, 0777, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? 'save';

    /* ── Save basic profile ──────────────────────────── */
    if ($action === 'save') {
        // Category is multi-select (chips) — comma-join for storage, same shape as registration
        $catInput = $_POST['category'] ?? '';
        if (is_array($catInput)) {
            $cats = array_values(array_filter(array_map('trim', $catInput)));
        } else {
            $cats = array_values(array_filter(array_map('trim', explode(',', (string)$catInput))));
        }
        $categoryStr = $cats ? implode(', ', $cats) : 'Other';

        /* ── PIN code server-side validation ─────────────────── */
        $submittedPin = preg_replace('/[^0-9]/', '', trim($_POST['pincode'] ?? ''));
        $cityVal      = trim($_POST['city']  ?? '');
        $stateVal     = trim($_POST['state'] ?? '');
        if (strlen($submittedPin) === 6) {
            $pinLookup = gdLookupPincode($submittedPin);
            if ($pinLookup !== null) {
                $cityVal  = $pinLookup['city'];
                $stateVal = $pinLookup['state'];
            }
        }

        $fields = [
            'name'           => trim($_POST['name']           ?? '') ?: $vendor['name'],
            'category'       => $categoryStr,
            'bio'            => trim($_POST['bio']            ?? ''),
            'description'    => trim($_POST['bio']            ?? ''),
            'contact_person' => trim($_POST['contact_person'] ?? '') ?: $user['name'],
            'email'          => trim($_POST['email']          ?? ''),
            'phone'          => trim($_POST['phone']          ?? ''),
            'whatsapp'       => trim($_POST['whatsapp']       ?? ''),
            'website'        => trim($_POST['website']        ?? ''),
            'city'           => $cityVal,
            'state'          => $stateVal,
            'pincode'        => $submittedPin,
        ];
        $sets = []; $vals = [];
        foreach ($fields as $k => $v) { $sets[] = "`{$k}` = ?"; $vals[] = $v; }
        $sets[] = "`profile_updated_at` = NOW()";
        $vals[] = $uid;
        $db->prepare("UPDATE vendors SET " . implode(',', $sets) . " WHERE user_id = ?")->execute($vals);

        if (!empty($_FILES['logo']['tmp_name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','webp'], true)) {
                $name = 'logo_' . time() . '.' . $ext;
                $dest = $uploadsRoot . '/' . $name;
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $dest)) {
                    $db->prepare("UPDATE vendors SET `logo_path` = ? WHERE user_id = ?")
                       ->execute(['uploads/vendor/' . $uid . '/' . $name, $uid]);
                }
            }
        }

        $comp = vendorProfileCompletion($uid);
        $db->prepare("UPDATE vendors SET profile_completed = ? WHERE user_id = ?")->execute([$comp['pct'] >= 80 ? 1 : 0, $uid]);
        setFlash('success', 'Profile saved · ' . $comp['pct'] . '% complete');
        redirect('vendor/edit_profile.php');
    }

    /* Probe item_type column once — handles old prod DBs without the migration applied */
    $hasItemType = (bool)$db->query(
        "SELECT 1 FROM information_schema.columns
         WHERE table_schema=DATABASE() AND table_name='vendor_products' AND column_name='item_type'"
    )->fetchColumn();

    /* ── Add product / service ──────────────────────────── */
    if ($action === 'add_product') {
        $pname  = trim($_POST['p_name']  ?? '');
        $pprice = trim($_POST['p_price'] ?? '');
        $pdesc  = trim($_POST['p_desc']  ?? '');
        $ptype  = (($_POST['p_type'] ?? 'product') === 'service') ? 'service' : 'product';
        if ($pname !== '') {
            $imagePath = null;
            if (!empty($_FILES['p_image']['tmp_name']) && is_uploaded_file($_FILES['p_image']['tmp_name'])) {
                $ext = strtolower(pathinfo($_FILES['p_image']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','webp'], true)) {
                    $fname = 'p_' . time() . '_' . random_int(100,999) . '.' . $ext;
                    $dest = $uploadsRoot . '/' . $fname;
                    if (move_uploaded_file($_FILES['p_image']['tmp_name'], $dest)) {
                        $imagePath = 'uploads/vendor/' . $uid . '/' . $fname;
                    }
                }
            }
            $maxOrd = (int)$db->query("SELECT COALESCE(MAX(display_order),0) FROM vendor_products WHERE vendor_id = {$vendorId}")->fetchColumn();
            if ($hasItemType) {
                $db->prepare("INSERT INTO vendor_products (vendor_id, item_type, name, price, description, image_path, display_order) VALUES (?,?,?,?,?,?,?)")
                   ->execute([$vendorId, $ptype, $pname, $pprice ?: null, $pdesc ?: null, $imagePath, $maxOrd + 1]);
            } else {
                $db->prepare("INSERT INTO vendor_products (vendor_id, name, price, description, image_path, display_order) VALUES (?,?,?,?,?,?)")
                   ->execute([$vendorId, $pname, $pprice ?: null, $pdesc ?: null, $imagePath, $maxOrd + 1]);
            }
            setFlash('success', ucfirst($ptype) . ' added.');
        }
        redirect('vendor/edit_profile.php#products');
    }

    /* ── Update product / service ───────────────────────── */
    if ($action === 'update_product') {
        $pid    = (int)($_POST['product_id'] ?? 0);
        $pname  = trim($_POST['p_name']  ?? '');
        $pprice = trim($_POST['p_price'] ?? '');
        $pdesc  = trim($_POST['p_desc']  ?? '');
        $ptype  = (($_POST['p_type'] ?? 'product') === 'service') ? 'service' : 'product';
        if ($pid > 0 && $pname !== '') {
            // Ownership check — vendor can only edit their own row
            $own = $db->prepare("SELECT id, image_path FROM vendor_products WHERE id = ? AND vendor_id = ?");
            $own->execute([$pid, $vendorId]);
            $cur = $own->fetch(PDO::FETCH_ASSOC);
            if ($cur) {
                $imagePath = $cur['image_path']; // keep existing by default
                if (!empty($_FILES['p_image']['tmp_name']) && is_uploaded_file($_FILES['p_image']['tmp_name'])) {
                    $ext = strtolower(pathinfo($_FILES['p_image']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg','jpeg','png','webp'], true)) {
                        $fname = 'p_' . time() . '_' . random_int(100,999) . '.' . $ext;
                        $dest = $uploadsRoot . '/' . $fname;
                        if (move_uploaded_file($_FILES['p_image']['tmp_name'], $dest)) {
                            // Best-effort: clean up the old image file
                            if ($cur['image_path']) @unlink(__DIR__ . '/../' . $cur['image_path']);
                            $imagePath = 'uploads/vendor/' . $uid . '/' . $fname;
                        }
                    }
                }
                if ($hasItemType) {
                    $db->prepare("UPDATE vendor_products SET item_type=?, name=?, price=?, description=?, image_path=? WHERE id=? AND vendor_id=?")
                       ->execute([$ptype, $pname, $pprice ?: null, $pdesc ?: null, $imagePath, $pid, $vendorId]);
                } else {
                    $db->prepare("UPDATE vendor_products SET name=?, price=?, description=?, image_path=? WHERE id=? AND vendor_id=?")
                       ->execute([$pname, $pprice ?: null, $pdesc ?: null, $imagePath, $pid, $vendorId]);
                }
                setFlash('success', ucfirst($ptype) . ' updated.');
            }
        }
        redirect('vendor/edit_profile.php#products');
    }

    /* ── Delete product / service ──────────────────────── */
    if ($action === 'delete_product') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $r = $db->prepare("SELECT image_path FROM vendor_products WHERE id = ? AND vendor_id = ?");
        $r->execute([$pid, $vendorId]);
        $img = $r->fetchColumn();
        if ($img) @unlink(__DIR__ . '/../' . $img);
        $db->prepare("DELETE FROM vendor_products WHERE id = ? AND vendor_id = ?")->execute([$pid, $vendorId]);
        setFlash('success', 'Removed.');
        redirect('vendor/edit_profile.php#products');
    }
}

$comp    = vendorProfileCompletion($uid);
$v       = $comp['data'];
$flash   = getFlash();
$activeNav = 'edit_profile';

$hasItemType = (bool)$db->query(
    "SELECT 1 FROM information_schema.columns
     WHERE table_schema=DATABASE() AND table_name='vendor_products' AND column_name='item_type'"
)->fetchColumn();

/* Fetch products + services. If item_type column doesn't exist yet, default all to 'product' */
$selectCols = $hasItemType ? '*' : '*, "product" AS item_type';
$pStmt = $db->prepare("SELECT {$selectCols} FROM vendor_products WHERE vendor_id = ? ORDER BY item_type, display_order, id");
$pStmt->execute([$vendorId]);
$products = $pStmt->fetchAll(PDO::FETCH_ASSOC);
$productsOnly = array_values(array_filter($products, fn($p) => ($p['item_type'] ?? 'product') === 'product'));
$servicesOnly = array_values(array_filter($products, fn($p) => ($p['item_type'] ?? 'product') === 'service'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Profile — Vendor — GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/pincode-autofill.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<style>
  body{background:#FAF9F5;margin:0;font-family:'Inter',sans-serif;color:#1a1414}
  .ep-shell{max-width:980px;margin:0 auto;padding:28px 22px 100px}

  /* Profile header card */
  .ep-hero{
    background:linear-gradient(180deg,#FFFEFA 0%,#FAF9F5 100%);
    border:1px solid rgba(44,106,84,.12);border-radius:16px;
    padding:24px 28px;margin-bottom:22px;
    box-shadow:0 4px 18px rgba(44,106,84,.08),0 1px 4px rgba(0,0,0,.04);
    display:flex;align-items:center;gap:20px;flex-wrap:wrap;
    position:relative;overflow:hidden;
  }
  .ep-hero::before{
    content:'';position:absolute;top:0;left:0;right:0;height:3px;
    background:linear-gradient(90deg,#2c6a54 0%,#2c6a54 30%,#c0654a 60%,#c0654a 100%);
  }
  .ep-prog-ring{position:relative;width:80px;height:80px;flex-shrink:0}
  .ep-prog-ring svg{width:100%;height:100%;transform:rotate(-90deg)}
  .ep-prog-ring circle{fill:none;stroke-width:8}
  .ep-prog-ring .bg{stroke:rgba(44,106,84,.12)}
  .ep-prog-ring .fg{stroke:#c0654a;stroke-linecap:round;transition:stroke-dashoffset .5s;filter:drop-shadow(0 2px 4px rgba(192,101,74,.3))}
  .ep-prog-val{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:1.15rem;color:#2c6a54}
  .ep-hero-body{flex:1;min-width:200px}
  .ep-hero-title{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:1.2rem;color:#2c6a54;margin:0 0 4px;letter-spacing:-.2px}
  .ep-hero-sub{font-size:.86rem;color:rgba(26,20,20,.62);margin:0}
  .ep-view-link{
    margin-left:auto;padding:11px 20px;border-radius:10px;
    background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
    color:#FAF9F5;border:1px solid #2c6a54;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
    text-decoration:none;display:inline-flex;align-items:center;gap:7px;
    box-shadow:0 6px 14px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.22);
    text-shadow:0 1px 2px rgba(0,0,0,.35);
    transition:all .25s cubic-bezier(.4,0,.2,1);
  }
  .ep-view-link:hover{
    transform:translateY(-2px);
    border-color:#c0654a;
    box-shadow:0 0 0 2px rgba(192,101,74,.4),0 0 22px rgba(192,101,74,.55),0 12px 26px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.28);
  }
  .ep-view-link svg{width:13px;height:13px}

  /* Section card */
  .ep-card{
    background:linear-gradient(180deg,#FFFEFA 0%,#FAF9F5 100%);
    border:1px solid rgba(44,106,84,.12);border-radius:14px;
    padding:26px 30px;margin-bottom:18px;
    box-shadow:0 4px 14px rgba(44,106,84,.06),0 1px 3px rgba(0,0,0,.03);
    position:relative;
  }
  .ep-card-head{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.74rem;font-weight:900;letter-spacing:1.6px;text-transform:uppercase;
    color:#2c6a54;margin:0 0 18px;padding-bottom:12px;
    border-bottom:1px solid rgba(44,106,84,.1);
    display:flex;align-items:center;gap:10px;
  }
  .ep-card-head::before{
    content:'';width:4px;height:18px;border-radius:2px;
    background:linear-gradient(180deg,#c0654a,#c0654a);
  }
  .ep-card-head svg{width:15px;height:15px;color:#c0654a}

  /* Form fields */
  .ep-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}
  .ep-field{display:flex;flex-direction:column;gap:6px;position:relative}
  .ep-field label{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.7rem;font-weight:800;color:#2c6a54;
    text-transform:uppercase;letter-spacing:1.2px;
    display:flex;align-items:center;gap:6px;
  }
  .ep-field label .req{color:#c0654a;font-size:.85rem;line-height:0}
  .ep-field input,.ep-field select,.ep-field textarea{
    width:100%;padding:11px 14px;
    border-radius:10px;border:1.5px solid rgba(44,106,84,.18);
    background:#FFFEFA;color:#1a1414;
    font-family:'Inter',sans-serif;font-size:.92rem;font-weight:500;
    outline:none;
    transition:all .25s cubic-bezier(.4,0,.2,1);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.8),0 1px 2px rgba(44,106,84,.04);
  }
  .ep-field input::placeholder,.ep-field textarea::placeholder{color:rgba(26,20,20,.32);font-weight:400}
  .ep-field input:hover,.ep-field select:hover,.ep-field textarea:hover{border-color:rgba(44,106,84,.3);background:#fff}
  .ep-field input:focus,.ep-field select:focus,.ep-field textarea:focus{
    border-color:#c0654a;background:#fff;
    box-shadow:0 0 0 4px rgba(192,101,74,.14),0 4px 12px rgba(192,101,74,.1),inset 0 1px 0 rgba(255,255,255,.8);
  }
  .ep-field textarea{resize:vertical;min-height:90px;line-height:1.5}
  .ep-field select{cursor:pointer;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%230d5944' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:36px;appearance:none;-webkit-appearance:none}
  .ep-field .hint{font-size:.72rem;color:rgba(26,20,20,.5);margin-top:2px}
  .ep-full{grid-column:1/-1}

  /* Category chip multi-select */
  .ep-cat-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:4px}
  .ep-cat-chip{
    display:inline-flex;align-items:center;gap:8px;
    padding:9px 14px;background:#fff;border:1.5px solid rgba(44,106,84,.18);
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:600;font-size:.82rem;color:#1a1414;
    cursor:pointer;transition:all .18s ease;user-select:none;border-radius:2px;
  }
  .ep-cat-chip:hover{border-color:rgba(44,106,84,.4);background:rgba(44,106,84,.04)}
  .ep-cat-chip input{position:absolute;opacity:0;pointer-events:none;width:0;height:0}
  .ep-cat-chip-tick{
    width:16px;height:16px;border:1.5px solid rgba(26,20,20,.28);
    display:inline-flex;align-items:center;justify-content:center;
    background:#fff;flex-shrink:0;border-radius:2px;transition:all .15s ease;
  }
  .ep-cat-chip-tick svg{width:11px;height:11px;color:#fff;opacity:0;transition:opacity .15s ease}
  .ep-cat-chip.checked{background:#c0654a;border-color:#c0654a;color:#fff;box-shadow:0 4px 12px rgba(192,101,74,.22)}
  .ep-cat-chip.checked .ep-cat-chip-tick{background:#fff;border-color:#fff}
  .ep-cat-chip.checked .ep-cat-chip-tick svg{opacity:1;color:#c0654a}
  /* Custom-added chips get a tiny remove × */
  .ep-cat-chip.custom{border-style:dashed}
  .ep-cat-chip-remove{
    margin-left:4px;width:16px;height:16px;
    display:inline-flex;align-items:center;justify-content:center;
    font-size:.95rem;line-height:1;font-weight:700;
    color:rgba(255,255,255,.85);
    border-radius:50%;
    transition:background .15s ease;
  }
  .ep-cat-chip-remove:hover{background:rgba(255,255,255,.25);color:#fff}
  /* Add-your-own row */
  .ep-cat-add{
    display:flex;gap:8px;margin-top:10px;
  }
  .ep-cat-add input{
    flex:1;
    padding:9px 12px;border:1.5px solid rgba(44,106,84,.22);
    font-family:'Inter',sans-serif;font-size:.85rem;color:#1a1414;background:#fff;
    border-radius:2px;outline:none;transition:border-color .15s ease;
  }
  .ep-cat-add input:focus{border-color:#2c6a54}
  .ep-cat-add input.has-err{border-color:#c0654a;animation:epShake .35s}
  @keyframes epShake{0%,100%{transform:translateX(0)}25%{transform:translateX(-3px)}75%{transform:translateX(3px)}}
  .ep-cat-add-btn{
    display:inline-flex;align-items:center;gap:6px;
    padding:9px 16px;background:#2c6a54;color:#fff;border:none;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.78rem;
    letter-spacing:.4px;cursor:pointer;border-radius:2px;
    transition:background .15s ease;
  }
  .ep-cat-add-btn:hover{background:#1f5742}
  .ep-cat-add-btn svg{width:13px;height:13px}

  /* Logo upload */
  .ep-logo-upload{
    display:flex;align-items:center;gap:18px;
    padding:18px;background:rgba(44,106,84,.04);
    border:1.5px dashed rgba(44,106,84,.22);border-radius:12px;
  }
  .ep-logo-preview{
    width:80px;height:80px;border-radius:50%;flex-shrink:0;overflow:hidden;
    background:linear-gradient(135deg,#FAF9F5,#f0ebe0);
    border:2px solid rgba(44,106,84,.15);
    display:flex;align-items:center;justify-content:center;
    box-shadow:0 4px 10px rgba(44,106,84,.1),inset 0 1px 0 rgba(255,255,255,.5);
  }
  .ep-logo-preview img{width:100%;height:100%;object-fit:cover}
  .ep-logo-preview svg{width:30px;height:30px;color:rgba(44,106,84,.4)}
  .ep-logo-info{flex:1;min-width:0}
  .ep-logo-info strong{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;color:#2c6a54;font-weight:800;margin-bottom:4px}
  .ep-logo-info small{font-size:.72rem;color:rgba(26,20,20,.5);font-weight:500}
  .ep-logo-info input[type=file]{margin-top:8px;font-size:.78rem;color:#3d2e26}

  /* Save button */
  .ep-actions{display:flex;gap:14px;flex-wrap:wrap;margin-top:8px}
  .ep-submit{
    display:inline-flex;align-items:center;gap:8px;
    padding:13px 32px;border-radius:10px;
    background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
    color:#FAF9F5;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.86rem;font-weight:800;letter-spacing:.4px;
    border:1px solid #2c6a54;cursor:pointer;
    box-shadow:0 6px 14px rgba(44,106,84,.32),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18);
    text-shadow:0 1px 2px rgba(0,0,0,.35);
    transition:all .25s cubic-bezier(.4,0,.2,1);
  }
  .ep-submit:hover{
    transform:translateY(-2px) scale(1.02);
    border-color:#c0654a;
    box-shadow:0 0 0 2px rgba(192,101,74,.4),0 0 22px rgba(192,101,74,.6),0 12px 26px rgba(192,101,74,.45),inset 0 1px 0 rgba(255,255,255,.28);
  }
  .ep-submit svg{flex-shrink:0;width:15px;height:15px}

  /* ── Tabs (Products / Services) ─────────────────────── */
  .ep-tabs{
    display:flex;align-items:center;gap:4px;
    border-bottom:1px solid rgba(44,106,84,.16);
    margin:-4px 0 18px;padding-bottom:0;
  }
  .ep-tab{
    display:inline-flex;align-items:center;gap:7px;
    padding:11px 16px;background:transparent;border:none;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.82rem;
    color:rgba(26,20,20,.5);
    cursor:pointer;position:relative;
    border-bottom:2px solid transparent;
    transition:color .2s, border-color .2s;
  }
  .ep-tab:hover{color:#2c6a54}
  .ep-tab.active{color:#2c6a54;border-bottom-color:#c0654a}
  .ep-tab svg{width:15px;height:15px}
  .ep-tab-count{
    display:inline-flex;align-items:center;justify-content:center;
    min-width:20px;height:20px;padding:0 6px;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.66rem;
    color:#fff;background:rgba(44,106,84,.4);
    border-radius:10px;letter-spacing:.3px;
  }
  .ep-tab.active .ep-tab-count{background:#c0654a}
  .ep-tab-add{
    margin-left:auto;display:inline-flex;align-items:center;gap:6px;
    padding:8px 14px;background:#2c6a54;color:#fff;border:1px solid #2c6a54;
    border-bottom:3px solid #c0654a;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.74rem;
    letter-spacing:.4px;text-transform:uppercase;cursor:pointer;
    box-shadow:0 4px 10px rgba(44,106,84,.25);
    transition:transform .2s, box-shadow .2s;
  }
  .ep-tab-add:hover{transform:translateY(-1px);box-shadow:0 6px 14px rgba(44,106,84,.35)}
  .ep-tab-add svg{width:14px;height:14px}

  .ep-pane{display:none;animation:epFadeIn .25s ease both}
  .ep-pane.active{display:block}
  @keyframes epFadeIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:translateY(0)}}

  /* ── Item card (shared for product + service) ──────── */
  .ep-items-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px;margin-bottom:8px}
  .ep-item-card{
    background:#fff;border:1px solid rgba(44,106,84,.14);
    overflow:hidden;
    box-shadow:0 4px 12px rgba(44,106,84,.06);
    transition:transform .25s ease, box-shadow .25s ease, border-color .2s;
    position:relative;display:flex;flex-direction:column;
  }
  .ep-item-card:hover{
    transform:translateY(-3px);
    border-color:rgba(192,101,74,.32);
    box-shadow:0 12px 26px rgba(44,106,84,.14);
  }
  .ep-item-actions{
    position:absolute;top:10px;right:10px;display:flex;gap:6px;z-index:2;
    opacity:0;transform:translateY(-4px);
    transition:opacity .2s ease, transform .2s ease;
  }
  .ep-item-card:hover .ep-item-actions{opacity:1;transform:translateY(0)}
  .ep-item-btn{
    width:30px;height:30px;
    background:rgba(255,255,255,.96);
    border:1px solid rgba(26,20,20,.12);
    display:flex;align-items:center;justify-content:center;
    cursor:pointer;color:#1a1414;
    box-shadow:0 3px 8px rgba(0,0,0,.12);
    transition:all .15s ease;
  }
  .ep-item-btn svg{width:14px;height:14px}
  .ep-item-btn.edit:hover{background:#2c6a54;color:#fff;border-color:#2c6a54}
  .ep-item-btn.del:hover{background:#c0654a;color:#fff;border-color:#c0654a}
  .ep-item-badge{
    position:absolute;top:10px;left:10px;z-index:2;
    padding:3px 9px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;
    letter-spacing:1.2px;text-transform:uppercase;
    color:#fff;
    box-shadow:0 2px 6px rgba(0,0,0,.18);
  }
  .ep-item-badge.prd{background:#2c6a54}
  .ep-item-badge.svc{background:#c0654a}
  .ep-item-img{
    width:100%;aspect-ratio:1.6;
    background:linear-gradient(135deg,#f0ebe0 0%,#FAF9F5 100%);
    display:flex;align-items:center;justify-content:center;overflow:hidden;
  }
  .ep-item-img img{width:100%;height:100%;object-fit:cover}
  .ep-item-img svg{width:42px;height:42px;color:rgba(44,106,84,.28)}
  .ep-item-body{padding:14px 16px;flex:1;display:flex;flex-direction:column;gap:6px}
  .ep-item-name{
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.96rem;
    color:#1a1414;line-height:1.22;letter-spacing:-.1px;
  }
  .ep-item-price{
    align-self:flex-start;
    padding:3px 10px;
    background:linear-gradient(135deg,rgba(192,101,74,.14),rgba(192,101,74,.06));
    border:1px solid rgba(192,101,74,.32);
    color:#c0654a;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.74rem;letter-spacing:.2px;
  }
  .ep-item-desc{font-size:.78rem;color:rgba(26,20,20,.62);line-height:1.45;margin-top:2px}

  /* ── Empty state ──────────────────────────────────── */
  .ep-empty{
    text-align:center;padding:42px 22px;
    background:rgba(44,106,84,.03);
    border:1.5px dashed rgba(44,106,84,.18);
  }
  .ep-empty-icon{
    width:52px;height:52px;border-radius:50%;
    background:linear-gradient(135deg,#2c6a54,#1f5742);
    display:inline-flex;align-items:center;justify-content:center;
    color:#fff;margin-bottom:14px;
    box-shadow:0 6px 16px rgba(44,106,84,.32);
  }
  .ep-empty-icon.coral{background:linear-gradient(135deg,#c0654a,#a14e36);box-shadow:0 6px 16px rgba(192,101,74,.32)}
  .ep-empty-icon svg{width:24px;height:24px}
  .ep-empty-title{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:1.04rem;color:#2c6a54;margin:0 0 6px}
  .ep-empty-sub{font-size:.86rem;color:rgba(26,20,20,.6);margin:0 auto 16px;max-width:440px;line-height:1.55}
  .ep-empty-cta{
    display:inline-flex;align-items:center;gap:7px;
    padding:10px 20px;background:#2c6a54;color:#fff;border:1px solid #2c6a54;
    border-bottom:3px solid #c0654a;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.78rem;letter-spacing:.4px;
    text-transform:uppercase;cursor:pointer;
    box-shadow:0 6px 14px rgba(44,106,84,.28);
    transition:transform .2s, box-shadow .2s;
  }
  .ep-empty-cta:hover{transform:translateY(-2px);box-shadow:0 10px 20px rgba(44,106,84,.4)}
  .ep-empty-cta svg{width:15px;height:15px}

  /* ── Unified Add / Edit form (slide-down) ─────────── */
  .ep-item-form{
    display:none;
    margin-top:22px;padding:24px;
    background:linear-gradient(180deg,rgba(44,106,84,.04),rgba(44,106,84,.01));
    border:1px solid rgba(44,106,84,.18);
    border-left:3px solid #c0654a;
    position:relative;animation:epFadeIn .25s ease both;
  }
  .ep-item-form.open{display:block}
  .ep-item-form-head{
    display:flex;align-items:center;justify-content:space-between;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.95rem;
    color:#2c6a54;letter-spacing:-.2px;
    margin:-6px 0 18px;padding-bottom:12px;
    border-bottom:1px dashed rgba(44,106,84,.2);
  }
  .ep-item-form-close{
    background:transparent;border:none;cursor:pointer;
    color:rgba(26,20,20,.5);padding:4px;
    display:flex;align-items:center;justify-content:center;
    transition:color .15s;
  }
  .ep-item-form-close:hover{color:#c0654a}
  .ep-item-form-close svg{width:16px;height:16px}

  /* Type toggle */
  .ep-type-toggle{
    display:inline-flex;gap:0;margin-bottom:18px;
    border:1.5px solid rgba(44,106,84,.22);
    background:#fff;padding:3px;
  }
  .ep-type-chip{
    cursor:pointer;
    display:inline-flex;align-items:center;
  }
  .ep-type-chip input{position:absolute;opacity:0;pointer-events:none}
  .ep-type-chip span{
    display:inline-flex;align-items:center;gap:6px;
    padding:7px 14px;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.76rem;
    color:rgba(26,20,20,.55);letter-spacing:.3px;
    transition:all .18s ease;
  }
  .ep-type-chip span svg{width:14px;height:14px}
  .ep-type-chip:has(input:checked) span{background:#2c6a54;color:#fff}
  .ep-type-chip:nth-child(2):has(input:checked) span{background:#c0654a}

  .ep-cancel{
    padding:10px 18px;background:transparent;
    border:1px solid rgba(26,20,20,.18);
    color:rgba(26,20,20,.65);
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.78rem;
    letter-spacing:.3px;cursor:pointer;
    transition:all .15s;
  }
  .ep-cancel:hover{border-color:#c0654a;color:#c0654a}

  @media(max-width:768px){
    .ep-shell{padding:18px 14px 120px}
    .ep-hero{padding:18px;gap:14px}
    .ep-hero-title{font-size:1.05rem}
    .ep-card{padding:18px 18px}
    .ep-row{gap:12px}
    .ep-card-head{font-size:.66rem;letter-spacing:1.3px;margin-bottom:14px}
    .ep-products-grid{grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px}
  }
  @media(max-width:480px){
    .ep-row{grid-template-columns:1fr !important}
    .ep-view-link{width:100%;justify-content:center;margin-left:0;margin-top:6px}
  }
</style>
</head>
<body class="has-vendor-rail">
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Vendor Workspace</div>
          <h1 class="gd-topbar-title">Edit Profile <span class="gd-topbar-accent">/</span> <em>Showcase your business</em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <div class="ep-shell">

        <?php if ($flash): ?>
          <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom:16px"><i data-lucide="check-circle-2" style="width:15px;height:15px"></i> <?= e($flash['message']) ?></div>
        <?php endif; ?>

        <?php $circ = 2 * M_PI * 32; $off = $circ - ($circ * $comp['pct'] / 100); ?>
        <div class="ep-hero">
          <div class="ep-prog-ring">
            <svg viewBox="0 0 80 80">
              <circle class="bg" cx="40" cy="40" r="32"/>
              <circle class="fg" cx="40" cy="40" r="32" stroke-dasharray="<?= $circ ?>" stroke-dashoffset="<?= $off ?>"/>
            </svg>
            <div class="ep-prog-val"><?= $comp['pct'] ?>%</div>
          </div>
          <div class="ep-hero-body">
            <h2 class="ep-hero-title"><?= e($v['name'] ?? 'Your Vendor Profile') ?></h2>
            <p class="ep-hero-sub">Complete the basics + add products to get discovered by agencies. <?= count($products) ?> product<?= count($products) !== 1 ? 's' : '' ?> listed.</p>
          </div>
          <?php if ($vpid): ?>
          <a class="ep-view-link" href="<?= APP_URL ?>/profile/vendor.php?id=<?= e($vpid) ?>" target="_blank">
            <i data-lucide="external-link"></i> View Public Page
          </a>
          <?php endif; ?>
        </div>

        <!-- ── Basic Details ── -->
        <form method="POST" enctype="multipart/form-data" action="<?= APP_URL ?>/vendor/edit_profile.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="save">

          <div class="ep-card">
            <div class="ep-card-head"><i data-lucide="store"></i> Basic Details</div>
            <div class="ep-row">
              <div class="ep-field ep-full">
                <label>Business Name <span class="req">*</span></label>
                <input type="text" name="name" value="<?= e($v['name'] ?? '') ?>" required placeholder="e.g. SecureTalk Systems">
              </div>
              <div class="ep-field ep-full">
                <label>Categories <span class="req">*</span> <span style="color:rgba(26,20,20,.4);text-transform:none;letter-spacing:0;font-size:.7rem;margin-left:4px;font-weight:500">(pick all that apply — or add your own below)</span></label>
                <?php
                  $savedCats = array_values(array_filter(array_map('trim', explode(',', (string)($v['category'] ?? '')))));
                  // Anything the vendor saved that isn't in the canonical list is a "custom" chip
                  $canonical  = array_map('strval', VENDOR_CATEGORIES);
                  $customCats = array_values(array_diff($savedCats, $canonical));
                ?>
                <div class="ep-cat-chips" id="epCatChips">
                  <?php foreach (VENDOR_CATEGORIES as $cat): ?>
                    <?php $isChecked = in_array($cat, $savedCats, true); ?>
                    <label class="ep-cat-chip<?= $isChecked ? ' checked' : '' ?>">
                      <input type="checkbox" name="category[]" value="<?= e($cat) ?>"<?= $isChecked ? ' checked' : '' ?>>
                      <span class="ep-cat-chip-tick">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                      </span>
                      <span><?= e($cat) ?></span>
                    </label>
                  <?php endforeach; ?>
                  <?php foreach ($customCats as $cat): ?>
                    <label class="ep-cat-chip custom checked" data-custom="1">
                      <input type="checkbox" name="category[]" value="<?= e($cat) ?>" checked>
                      <span class="ep-cat-chip-tick">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                      </span>
                      <span><?= e($cat) ?></span>
                      <span class="ep-cat-chip-remove" title="Remove">&times;</span>
                    </label>
                  <?php endforeach; ?>
                </div>
                <div class="ep-cat-add">
                  <input type="text" id="epCatAddInput" placeholder="Add your own category (e.g. Drone Repair)" maxlength="60">
                  <button type="button" id="epCatAddBtn" class="ep-cat-add-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Add
                  </button>
                </div>
              </div>
              <div class="ep-field">
                <label>PIN Code <span style="color:rgba(26,20,20,.4);text-transform:none;letter-spacing:0;font-size:.7rem;margin-left:4px;font-weight:500">(auto-fills city/state)</span></label>
                <input type="text" id="epPincode" name="pincode" maxlength="6" inputmode="numeric" pattern="\d{6}" placeholder="e.g. 452001" value="<?= e($v['pincode'] ?? '') ?>" autocomplete="postal-code">
                <div id="epPincodeResult" class="gd-pin-status"></div>
              </div>
              <div class="ep-field">
                <label>City <span class="req">*</span></label>
                <input type="text" id="epCity" name="city" value="<?= e($v['city'] ?? '') ?>" required placeholder="Auto-detected" autocomplete="address-level2"<?= !empty($v['pincode']) && !empty($v['city']) ? ' readonly class="gd-locked"' : '' ?>>
              </div>
              <div class="ep-field">
                <label>State</label>
                <input type="text" id="epState" name="state" value="<?= e($v['state'] ?? '') ?>" placeholder="Auto-detected" autocomplete="address-level1"<?= !empty($v['pincode']) && !empty($v['state']) ? ' readonly class="gd-locked"' : '' ?>>
              </div>
              <div class="ep-field ep-full">
                <label>About Your Business <span class="req">*</span></label>
                <textarea name="bio" rows="4" required placeholder="Tell agencies what you do, how long you've been in business, and why they should choose you..."><?= e($v['bio'] ?? $v['description'] ?? '') ?></textarea>
                <div class="hint">40+ characters. This is your pitch — shown on your public profile.</div>
              </div>
              <div class="ep-field ep-full">
                <label>Business Logo</label>
                <div class="ep-logo-upload">
                  <div class="ep-logo-preview">
                    <?php if (!empty($v['logo_path'])): ?>
                      <img src="<?= e(uploadUrl($v['logo_path'])) ?>" alt="Logo"
                           onerror="this.style.display='none';this.nextElementSibling && (this.nextElementSibling.style.display='flex')">
                      <i data-lucide="image" style="display:none"></i>
                    <?php else: ?>
                      <i data-lucide="image"></i>
                    <?php endif; ?>
                  </div>
                  <div class="ep-logo-info">
                    <strong>Square logo · PNG/JPG/WebP</strong>
                    <small>Shown on your profile and product cards</small>
                    <input type="file" name="logo" accept="image/*">
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- ── Contact ── -->
          <div class="ep-card">
            <div class="ep-card-head"><i data-lucide="phone"></i> Contact Information</div>
            <div class="ep-row">
              <div class="ep-field"><label>Contact Person</label><input type="text" name="contact_person" value="<?= e($v['contact_person'] ?? '') ?>" placeholder="Full name"></div>
              <div class="ep-field"><label>Phone <span class="req">*</span></label><input type="text" name="phone" value="<?= e($v['phone'] ?? '') ?>" required placeholder="+91 98765 43210"></div>
              <div class="ep-field"><label>WhatsApp</label><input type="text" name="whatsapp" value="<?= e($v['whatsapp'] ?? '') ?>" placeholder="+91 98765 43210"></div>
              <div class="ep-field"><label>Email</label><input type="email" name="email" value="<?= e($v['email'] ?? '') ?>" placeholder="you@business.com"></div>
              <div class="ep-field ep-full"><label>Website</label><input type="url" name="website" value="<?= e($v['website'] ?? '') ?>" placeholder="https://yourbusiness.com"></div>
            </div>
          </div>

          <div class="ep-actions">
            <button type="submit" class="ep-submit">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
              Save Profile
            </button>
          </div>
        </form>

        <!-- ── Products & Services ── -->
        <div class="ep-card" id="products" style="margin-top:30px">
          <div class="ep-card-head"><i data-lucide="boxes"></i> Products &amp; Services</div>

          <!-- Tab switcher -->
          <div class="ep-tabs" role="tablist">
            <button type="button" class="ep-tab active" data-tab="product" role="tab" aria-selected="true">
              <i data-lucide="package"></i> Products
              <span class="ep-tab-count"><?= count($productsOnly) ?></span>
            </button>
            <button type="button" class="ep-tab" data-tab="service" role="tab" aria-selected="false">
              <i data-lucide="briefcase"></i> Services
              <span class="ep-tab-count"><?= count($servicesOnly) ?></span>
            </button>
            <button type="button" class="ep-tab-add" onclick="epOpenItemForm('product')">
              <i data-lucide="plus"></i> Add New
            </button>
          </div>

          <!-- Products pane -->
          <div class="ep-pane active" data-pane="product">
            <?php if (!$productsOnly): ?>
              <div class="ep-empty">
                <div class="ep-empty-icon"><i data-lucide="package-plus"></i></div>
                <h3 class="ep-empty-title">No products listed yet</h3>
                <p class="ep-empty-sub">Add the products you sell — name, price, description, and a photo. Agencies can browse them on your public profile.</p>
                <button type="button" class="ep-empty-cta" onclick="epOpenItemForm('product')">
                  <i data-lucide="plus-circle"></i> Add your first product
                </button>
              </div>
            <?php else: ?>
              <div class="ep-items-grid">
                <?php foreach ($productsOnly as $p): ?>
                  <?php include __DIR__ . '/_partials/item_card.php'; ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <!-- Services pane -->
          <div class="ep-pane" data-pane="service">
            <?php if (!$servicesOnly): ?>
              <div class="ep-empty">
                <div class="ep-empty-icon coral"><i data-lucide="briefcase"></i></div>
                <h3 class="ep-empty-title">No services listed yet</h3>
                <p class="ep-empty-sub">Add the services you offer — name, pricing, scope, and a photo. Great for installation, consulting, or training offerings.</p>
                <button type="button" class="ep-empty-cta" onclick="epOpenItemForm('service')">
                  <i data-lucide="plus-circle"></i> Add your first service
                </button>
              </div>
            <?php else: ?>
              <div class="ep-items-grid">
                <?php foreach ($servicesOnly as $p): ?>
                  <?php include __DIR__ . '/_partials/item_card.php'; ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <!-- Unified Add / Edit form (toggled by JS) -->
          <form method="POST" enctype="multipart/form-data"
                action="<?= APP_URL ?>/vendor/edit_profile.php#products"
                class="ep-item-form" id="epItemForm">
            <?= csrfField() ?>
            <input type="hidden" name="action"     id="epItemAction"   value="add_product">
            <input type="hidden" name="product_id" id="epItemId"       value="">
            <input type="hidden" name="p_type"     id="epItemType"     value="product">

            <div class="ep-item-form-head">
              <span id="epItemFormTitle">Add New Product</span>
              <button type="button" class="ep-item-form-close" onclick="epCloseItemForm()" aria-label="Close">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
              </button>
            </div>

            <!-- Type toggle -->
            <div class="ep-type-toggle">
              <label class="ep-type-chip">
                <input type="radio" name="p_type_ui" value="product" id="epTypeProduct" checked>
                <span><i data-lucide="package"></i> Product</span>
              </label>
              <label class="ep-type-chip">
                <input type="radio" name="p_type_ui" value="service" id="epTypeService">
                <span><i data-lucide="briefcase"></i> Service</span>
              </label>
            </div>

            <div class="ep-row">
              <div class="ep-field ep-full">
                <label id="epItemNameLabel">Product Name <span class="req">*</span></label>
                <input type="text" name="p_name" id="epItemName" required placeholder="e.g. Walkie Talkie Set (Pair)" maxlength="180">
              </div>
              <div class="ep-field">
                <label>Price</label>
                <input type="text" name="p_price" id="epItemPrice" placeholder="e.g. ₹1,500 or ₹500–₹2,000 or On Request" maxlength="80">
                <div class="hint">Free-form — single price, range, or "On Request"</div>
              </div>
              <div class="ep-field">
                <label>Image</label>
                <input type="file" name="p_image" id="epItemImage" accept="image/*">
                <div class="hint" id="epItemImageHint">JPG/PNG/WebP · displayed on your profile</div>
              </div>
              <div class="ep-field ep-full">
                <label>Description</label>
                <textarea name="p_desc" id="epItemDesc" rows="3" placeholder="Brief description, specs, key features..."></textarea>
              </div>
            </div>
            <div class="ep-actions">
              <button type="button" class="ep-cancel" onclick="epCloseItemForm()">Cancel</button>
              <button type="submit" class="ep-submit" id="epItemSubmit">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                <span id="epItemSubmitLabel">Add Product</span>
              </button>
            </div>
          </form>
        </div>

        <!-- ── Security ────────────────────────────────────────────── -->
        <div class="ep-card" style="margin-top:16px;">
          <div class="ep-card-head" style="border-bottom:1px solid rgba(26,20,20,.08);padding-bottom:12px;margin-bottom:14px;">
            <i data-lucide="shield-check" style="width:14px;height:14px;color:#2c6a54;"></i>
            Security
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
            <div>
              <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.88rem;color:#1a1414;margin-bottom:4px;">Password</div>
              <div style="font-family:'Inter',sans-serif;font-size:.76rem;color:rgba(26,20,20,.5);line-height:1.5;">Keep your account secure by using a strong, unique password.</div>
            </div>
            <button type="button" class="cp-trigger-btn" onclick="cpOpenModal()">
              <i data-lucide="lock-keyhole"></i> Change Password
            </button>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>
<script>
  if (typeof lucide !== 'undefined') lucide.createIcons();

  /* ── Category chips — toggle .checked, handle remove × on custom chips, add new ── */
  (function(){
    var wrap = document.getElementById('epCatChips');
    if (!wrap) return;

    function bindChip(chip){
      var cb = chip.querySelector('input[type="checkbox"]');
      if (!cb || chip.dataset.bound === '1') return;
      chip.dataset.bound = '1';
      chip.addEventListener('click', function(e){
        // Remove button on a custom chip — strip the chip entirely
        if (e.target.closest('.ep-cat-chip-remove')){
          e.stopPropagation();
          chip.parentNode.removeChild(chip);
          return;
        }
        if (e.target.tagName !== 'INPUT') cb.checked = !cb.checked;
        chip.classList.toggle('checked', cb.checked);
      });
    }
    wrap.querySelectorAll('.ep-cat-chip').forEach(bindChip);

    var addInp = document.getElementById('epCatAddInput');
    var addBtn = document.getElementById('epCatAddBtn');
    function addCustom(){
      if (!addInp) return;
      var val = addInp.value.trim();
      if (!val){ addInp.focus(); return; }
      // De-dupe case-insensitively against existing chips
      var existing = Array.prototype.map.call(
        wrap.querySelectorAll('input[name="category[]"]'),
        function(i){ return i.value.trim().toLowerCase(); }
      );
      if (existing.indexOf(val.toLowerCase()) > -1){
        addInp.classList.add('has-err');
        setTimeout(function(){ addInp.classList.remove('has-err'); }, 500);
        return;
      }
      var label = document.createElement('label');
      label.className = 'ep-cat-chip custom checked';
      label.dataset.custom = '1';
      label.innerHTML =
        '<input type="checkbox" name="category[]" value="' + val.replace(/"/g, '&quot;') + '" checked>' +
        '<span class="ep-cat-chip-tick">' +
          '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>' +
        '</span>' +
        '<span></span>' +
        '<span class="ep-cat-chip-remove" title="Remove">&times;</span>';
      // Set text content separately so user input can't inject HTML
      label.querySelectorAll('span')[1].textContent = val;
      wrap.appendChild(label);
      bindChip(label);
      addInp.value = '';
      addInp.focus();
    }
    if (addBtn) addBtn.addEventListener('click', addCustom);
    if (addInp) addInp.addEventListener('keydown', function(e){
      if (e.key === 'Enter'){ e.preventDefault(); addCustom(); }
    });
  })();

  /* ── Products / Services tabs + Add / Edit form ─────────── */
  (function(){
    var tabs  = document.querySelectorAll('#products .ep-tab');
    var panes = document.querySelectorAll('#products .ep-pane');
    tabs.forEach(function(t){
      t.addEventListener('click', function(){
        var which = t.dataset.tab;
        tabs.forEach(function(x){ x.classList.toggle('active', x === t); x.setAttribute('aria-selected', x === t ? 'true' : 'false'); });
        panes.forEach(function(p){ p.classList.toggle('active', p.dataset.pane === which); });
        // Re-render any lucide icons that landed inside the now-visible pane
        if (typeof lucide !== 'undefined') lucide.createIcons();
      });
    });

    // Sync the hidden p_type input when the visible radio toggle changes
    var typeP = document.getElementById('epTypeProduct');
    var typeS = document.getElementById('epTypeService');
    var typeHidden = document.getElementById('epItemType');
    var titleEl    = document.getElementById('epItemFormTitle');
    var nameLbl    = document.getElementById('epItemNameLabel');
    var submitLbl  = document.getElementById('epItemSubmitLabel');
    function syncTypeUI(){
      var t = typeS.checked ? 'service' : 'product';
      typeHidden.value = t;
      var isEdit = (document.getElementById('epItemAction').value === 'update_product');
      var verb   = isEdit ? 'Update' : 'Add New';
      titleEl.textContent  = verb + ' ' + (t === 'service' ? 'Service' : 'Product');
      nameLbl.innerHTML    = (t === 'service' ? 'Service' : 'Product') + ' Name <span class="req">*</span>';
      submitLbl.textContent = (isEdit ? 'Update ' : 'Add ') + (t === 'service' ? 'Service' : 'Product');
    }
    typeP.addEventListener('change', syncTypeUI);
    typeS.addEventListener('change', syncTypeUI);

    // Expose open/close/edit helpers globally
    window.epOpenItemForm = function(forcedType){
      var form = document.getElementById('epItemForm');
      document.getElementById('epItemAction').value = 'add_product';
      document.getElementById('epItemId').value    = '';
      document.getElementById('epItemName').value  = '';
      document.getElementById('epItemPrice').value = '';
      document.getElementById('epItemDesc').value  = '';
      document.getElementById('epItemImage').value = '';
      var t = forcedType || 'product';
      typeP.checked = (t === 'product');
      typeS.checked = (t === 'service');
      syncTypeUI();
      form.classList.add('open');
      form.scrollIntoView({behavior:'smooth', block:'start'});
      document.getElementById('epItemName').focus();
    };
    window.epCloseItemForm = function(){
      document.getElementById('epItemForm').classList.remove('open');
    };
    window.epEditItem = function(card){
      var form = document.getElementById('epItemForm');
      document.getElementById('epItemAction').value = 'update_product';
      document.getElementById('epItemId').value    = card.dataset.id;
      document.getElementById('epItemName').value  = card.dataset.name || '';
      document.getElementById('epItemPrice').value = card.dataset.price || '';
      document.getElementById('epItemDesc').value  = card.dataset.desc || '';
      var t = card.dataset.type === 'service' ? 'service' : 'product';
      typeP.checked = (t === 'product');
      typeS.checked = (t === 'service');
      syncTypeUI();
      form.classList.add('open');
      form.scrollIntoView({behavior:'smooth', block:'start'});
    };
  })();

  gdPincodeAutofill({ pin:'epPincode', city:'epCity', state:'epState',
    result:'epPincodeResult', api:'<?= APP_URL ?>/api/pincode.php' });
</script>
<?php require __DIR__ . '/../includes/change_password_modal.php'; ?>
<?php include __DIR__ . '/../includes/vendor-rail.php'; ?>
</body>
</html>
