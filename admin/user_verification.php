<?php
/**
 * GooseDock Admin — User Verification (Approval Workflow)
 *
 * Displays every newly-registered Agency / Client / Vendor account and lets a
 * Super Admin Approve or Reject it. Layers the Pending/Approved/Rejected
 * workflow on top of the existing `verified` login gate (migration 012).
 *
 *   Approve -> verified=1, is_approved=1, approval_status='approved'
 *   Reject  -> verified=0, is_approved=0, approval_status='rejected' (+reason)
 *
 * Viewing: admin + manager. Mutations (approve/reject): SUPER ADMIN only.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin,manager');

$db = getDB();
ensureApprovalColumns();

$isSuperAdmin = currentRole() === 'admin';   // only the super admin may approve/reject

// ── Mutations (POST only, CSRF-guarded, super-admin only) ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!$isSuperAdmin) {
        setFlash('danger', 'Only a Super Admin can approve or reject accounts.');
        header('Location: user_verification.php'); exit;
    }

    $action = $_POST['do'] ?? '';
    $userId = (int)($_POST['id'] ?? 0);

    // Never operate on admins/managers through this queue.
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND role NOT IN ('admin','manager') LIMIT 1");
    $stmt->execute([$userId]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$u) {
        setFlash('danger', 'User not found.');
        header('Location: user_verification.php'); exit;
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($action === 'approve') {
        $db->prepare(
            "UPDATE users
                SET verified=1, is_approved=1, approval_status='approved',
                    approved_by=?, approved_at=NOW(),
                    rejected_at=NULL, rejected_reason=NULL
              WHERE id=?"
        )->execute([currentUserId(), $userId]);

        // Vendors also go live on the public directory when approved.
        if ($u['role'] === 'vendor') {
            $db->prepare("UPDATE vendors SET status='active' WHERE user_id=?")->execute([$userId]);
        }

        $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'approve_user','user',?,?)")
           ->execute([currentUserId(), $userId, $ip]);

        $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,?, 'account_verified', ?)")
           ->execute([$userId, 'Congratulations! Your account has been approved. You can now access your dashboard.', APP_URL.'/login.php']);

        $verbDest = $u['role']==='client' ? 'post tenders'
                  : ($u['role']==='vendor' ? 'manage your public vendor listing'
                  : 'browse and bid on tenders');
        sendMail($u['email'], 'Account Approved — GooseDock',
            "<p>Hi {$u['name']},</p>
             <p><strong>Congratulations! Your account has been approved.</strong> You can now access your dashboard and {$verbDest}.</p>
             <p><a href='" . APP_URL . "/login.php'>Log In Now →</a></p>");

        setFlash('success', "{$u['name']} approved. They can now log in.");
        header('Location: user_verification.php'); exit;
    }

    if ($action === 'reject') {
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($reason === '') {
            setFlash('danger', 'A rejection reason is required.');
            header('Location: user_verification.php'); exit;
        }
        $reason = mb_substr($reason, 0, 1000);

        $db->prepare(
            "UPDATE users
                SET verified=0, is_approved=0, approval_status='rejected',
                    rejected_at=NOW(), rejected_reason=?,
                    approved_by=NULL, approved_at=NULL
              WHERE id=?"
        )->execute([$reason, $userId]);

        // Keep a rejected vendor off the public directory.
        if ($u['role'] === 'vendor') {
            $db->prepare("UPDATE vendors SET status='inactive' WHERE user_id=?")->execute([$userId]);
        }

        $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,notes,ip_address) VALUES (?,'reject_user','user',?,?,?)")
           ->execute([currentUserId(), $userId, $reason, $ip]);

        $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,?, 'admin_message')")
           ->execute([$userId, 'Your account has been rejected. Reason: ' . $reason]);

        sendMail($u['email'], 'Account Application Update — GooseDock',
            "<p>Hi {$u['name']},</p>
             <p>Thank you for your interest in GooseDock. Unfortunately, your account has been <strong>rejected</strong> by our verification team.</p>
             <p><strong>Reason:</strong> " . e($reason) . "</p>
             <p>If you believe this was a mistake, reply to this email or contact us at " . ADMIN_EMAIL . ".</p>");

        setFlash('warning', "{$u['name']} rejected. They have been notified with the reason.");
        header('Location: user_verification.php'); exit;
    }

    // ── Replace PSARA License (SUPER ADMIN ONLY — enforced by the guard above) ──
    if ($action === 'replace_psara') {
        if ($u['role'] !== 'agency') {
            setFlash('danger', 'PSARA licences apply to agencies only.');
            header('Location: user_verification.php'); exit;
        }
        if (empty($_FILES['psara_doc']['tmp_name']) || !is_uploaded_file($_FILES['psara_doc']['tmp_name'])) {
            setFlash('danger', 'Please choose a PSARA document to upload.');
            header('Location: user_verification.php'); exit;
        }
        $ext  = strtolower(pathinfo((string)$_FILES['psara_doc']['name'], PATHINFO_EXTENSION));
        $size = (int)($_FILES['psara_doc']['size'] ?? 0);
        if (!in_array($ext, UPLOAD_ALLOWED, true)) {
            setFlash('danger', 'Invalid file type. Allowed: ' . strtoupper(implode(', ', UPLOAD_ALLOWED)) . '.');
            header('Location: user_verification.php'); exit;
        }
        if ($size <= 0 || $size > UPLOAD_MAX_MB * 1024 * 1024) {
            setFlash('danger', 'File too large (max ' . UPLOAD_MAX_MB . ' MB).');
            header('Location: user_verification.php'); exit;
        }

        // Capture the old path first so we can delete the file after a successful swap.
        $oldPath = (string)($db->query("SELECT psara_doc_path FROM agencies WHERE user_id=" . (int)$userId)->fetchColumn() ?: '');

        // Reuse the existing storage convention: uploads/agency/{uid}/psara_*.ext
        $destDir = __DIR__ . '/../uploads/agency/' . (int)$userId;
        if (!is_dir($destDir)) @mkdir($destDir, 0777, true);
        $name    = 'psara_' . time() . '.' . $ext;
        $relPath = 'uploads/agency/' . (int)$userId . '/' . $name;

        if (!move_uploaded_file($_FILES['psara_doc']['tmp_name'], $destDir . '/' . $name)) {
            setFlash('danger', 'Upload failed. Please try again.');
            header('Location: user_verification.php'); exit;
        }

        // Update only this agency's record.
        $db->prepare("UPDATE agencies SET psara_doc_path=? WHERE user_id=?")->execute([$relPath, (int)$userId]);

        // Best-effort delete of the previous file (only inside /uploads, and not the new one).
        if ($oldPath !== '' && $oldPath !== $relPath) {
            $oldAbs = realpath(__DIR__ . '/../' . ltrim($oldPath, '/'));
            if ($oldAbs === false) $oldAbs = realpath(__DIR__ . '/../uploads/' . preg_replace('#^uploads/#', '', ltrim($oldPath, '/')));
            $uploadsAbs = realpath(__DIR__ . '/../uploads');
            if ($oldAbs !== false && $uploadsAbs !== false && str_starts_with($oldAbs, $uploadsAbs . DIRECTORY_SEPARATOR) && is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'replace_psara','user',?,?)")
           ->execute([currentUserId(), $userId, $ip]);

        setFlash('success', 'PSARA License replaced successfully.');
        header('Location: user_verification.php'); exit;
    }

    header('Location: user_verification.php'); exit;
}

// ── Listing (search / filter / pagination) ──────────────────────────────────
$filter = in_array($_GET['filter'] ?? '', ['pending','approved','rejected','all'], true) ? $_GET['filter'] : 'pending';
$roleF  = in_array($_GET['role'] ?? '', ['client','agency','vendor'], true) ? $_GET['role'] : 'all';
$search = trim($_GET['search'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$where  = "WHERE u.role NOT IN ('admin','manager')";
$params = [];
if ($filter !== 'all') { $where .= " AND u.approval_status = ?"; $params[] = $filter; }
if ($roleF !== 'all')  { $where .= " AND u.role = ?";            $params[] = $roleF; }
if ($search !== '') {
    $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?
                     OR COALESCE(c.company_name, a.agency_name, v.name) LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$joins = "FROM users u
          LEFT JOIN clients  c ON c.user_id = u.id
          LEFT JOIN agencies a ON a.user_id = u.id
          LEFT JOIN vendors  v ON v.user_id = u.id";

$countStmt = $db->prepare("SELECT COUNT(*) $joins $where");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listStmt = $db->prepare(
    "SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.verified,
            u.approval_status, u.is_approved, u.created_at,
            u.approved_at, u.rejected_at, u.rejected_reason, u.public_id,
            COALESCE(c.company_name, a.agency_name, v.name) AS company,
            COALESCE(a.city, v.city, '')                    AS city,
            v.logo_path AS vendor_logo,
            a.license_no AS agency_license, a.gst_no AS agency_gst,
            a.psara_doc_path AS agency_psara_doc, a.doc_path AS agency_doc,
            c.gst_no AS client_gst, c.address AS client_address, c.doc_path AS client_doc,
            v.category AS vendor_category
     $joins
     $where
     ORDER BY u.created_at DESC
     LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);

// Derive the PSARA "Upload Date" from the stored file's mtime (no DB column needed).
// Resolves both stored path formats (with/without the "uploads/" prefix), matching serve_doc.
foreach ($rows as &$__r) {
    $__r['psara_uploaded_at'] = null;
    $p = trim((string)($__r['agency_psara_doc'] ?? ''));
    if ($p === '') continue;
    $rel  = ltrim($p, '/');
    $cands = [__DIR__ . '/../' . $rel, __DIR__ . '/../uploads/' . preg_replace('#^uploads/#', '', $rel)];
    foreach ($cands as $c) {
        $rp = realpath($c);
        if ($rp !== false && is_file($rp)) { $__r['psara_uploaded_at'] = date('c', (int)filemtime($rp)); break; }
    }
}
unset($__r);

// Filter-tab counts
$counts = ['pending'=>0,'approved'=>0,'rejected'=>0,'all'=>0];
$cStmt = $db->query("SELECT approval_status, COUNT(*) c FROM users WHERE role NOT IN ('admin','manager') GROUP BY approval_status");
foreach ($cStmt as $r) { $counts[$r['approval_status']] = (int)$r['c']; $counts['all'] += (int)$r['c']; }

$flash = getFlash();
$activeNav = 'user_verification';

/** Small helper: initials avatar fallback. */
function gd_initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $ini = '';
    foreach ($parts as $p) { if ($p !== '') { $ini .= mb_strtoupper(mb_substr($p, 0, 1)); } if (mb_strlen($ini) >= 2) break; }
    return $ini !== '' ? $ini : 'U';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>User Verification — GooseDock Admin</title>
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
  /* ── Filter tabs ─────────────────────────────────────────── */
  .uv-tabs{display:flex;gap:0;margin-bottom:16px;flex-wrap:wrap;border-bottom:2px solid rgba(26,20,20,.1)}
  .uv-tab{display:inline-flex;align-items:center;gap:8px;padding:10px 18px 11px;background:transparent;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:1.1px;
    text-transform:uppercase;color:rgba(26,20,20,.55);text-decoration:none;transition:all .2s;position:relative;margin-bottom:-2px}
  .uv-tab i{color:#c0654a}
  .uv-tab:hover{color:#1a1414;background:rgba(192,101,74,.04)}
  .uv-tab.active{color:#2c6a54;background:linear-gradient(180deg,rgba(192,101,74,.06) 0%,transparent 100%)}
  .uv-tab.active::after{content:'';position:absolute;left:0;right:0;bottom:-2px;height:3px;background:linear-gradient(90deg,#2c6a54,#c0654a)}
  .uv-tab svg{width:13px;height:13px}
  .uv-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;padding:2px 7px;border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;border:1px solid rgba(26,20,20,.1);
    background:rgba(26,20,20,.06);color:rgba(26,20,20,.55)}
  .uv-tab.active .uv-count{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}

  /* ── Search card ─────────────────────────────────────────── */
  .uv-search{background:#fff;border:1px solid rgba(26,20,20,.1);border-left:3px solid #2c6a54;padding:12px 14px;
    margin-bottom:18px;box-shadow:0 1px 2px rgba(0,0,0,.03);display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  .uv-inp-wrap{position:relative;flex:1;min-width:200px;display:flex;align-items:center}
  .uv-inp-wrap .s-ico{position:absolute;left:11px;color:rgba(26,20,20,.4);pointer-events:none;display:flex}
  .uv-inp-wrap .s-ico svg{width:14px;height:14px}
  .uv-input{width:100%;padding:9px 12px 9px 34px;border:1.5px solid rgba(26,20,20,.15);background:#fff;
    font-family:'Inter',sans-serif;font-size:.84rem;color:#1a1414;outline:none;transition:border-color .17s,box-shadow .17s}
  .uv-input:focus{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12)}
  .uv-select{padding:9px 30px 9px 12px;border:1.5px solid rgba(26,20,20,.15);background:#fff;font-family:'Inter',sans-serif;
    font-size:.84rem;color:#1a1414;outline:none;min-width:130px;-webkit-appearance:none;appearance:none;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2394A3B8' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center}
  .uv-select:focus{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12)}
  .uv-btn-search{display:inline-flex;align-items:center;gap:7px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
    color:#FAF9F5;border:1px solid #1f5742;border-bottom:3px solid #c0654a;font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.7rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;padding:9px 18px;cursor:pointer;
    box-shadow:0 3px 8px rgba(44,106,84,.25);transition:transform .15s,box-shadow .15s}
  .uv-btn-search:hover{transform:translateY(-1px);box-shadow:0 5px 12px rgba(44,106,84,.4)}
  .uv-btn-search svg{width:13px;height:13px}
  .uv-btn-reset{display:inline-flex;align-items:center;gap:6px;background:#fff;color:#1a1414;font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.7rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;padding:9px 14px;
    border:1px solid rgba(26,20,20,.18);text-decoration:none;transition:all .15s}
  .uv-btn-reset:hover{background:#1a1414;color:#fff;border-color:#1a1414}
  .uv-btn-reset svg{width:13px;height:13px}

  /* ── Table ───────────────────────────────────────────────── */
  .uv-wrap{background:#fff;border:1px solid rgba(26,20,20,.1);box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);overflow:hidden}
  .uv-table{width:100%;border-collapse:collapse;font-size:.84rem}
  .uv-table thead tr{background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:2px solid #c0654a}
  .uv-table th{padding:11px 14px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;
    text-transform:uppercase;letter-spacing:1.1px;color:#FAF9F5;text-align:left;white-space:nowrap}
  .uv-table tbody tr{border-bottom:1px dashed rgba(26,20,20,.1);transition:background .15s}
  .uv-table tbody tr:last-child{border-bottom:none}
  @media(min-width:769px){.uv-table tbody tr:nth-child(even){background:#f6faf8}}
  .uv-table tbody tr:hover{background:#eef7f2;box-shadow:inset 3px 0 0 #2c6a54}
  .uv-table td{padding:11px 14px;vertical-align:middle}

  .uv-user{display:flex;align-items:center;gap:11px}
  .uv-avatar{width:40px;height:40px;flex-shrink:0;border-radius:10px;overflow:hidden;display:flex;align-items:center;justify-content:center;
    background:radial-gradient(circle at 30% 25%,#3d8a6f,#2c6a54 60%,#1f5742);color:#fffbf2;
    font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:.95rem;
    box-shadow:0 4px 10px rgba(44,106,84,.3),inset 0 1px 0 rgba(255,255,255,.25)}
  .uv-avatar img{width:100%;height:100%;object-fit:cover}
  .uv-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414;letter-spacing:-.1px}
  .uv-sub{font-family:'Inter',sans-serif;font-size:.72rem;color:rgba(26,20,20,.5);margin-top:2px}
  .uv-email{font-family:'Inter',sans-serif;font-size:.82rem;color:rgba(26,20,20,.65)}
  .uv-phone{font-family:'Inter',sans-serif;font-size:.8rem;color:rgba(26,20,20,.6);white-space:nowrap}
  .uv-date{font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;color:rgba(26,20,20,.5);white-space:nowrap;font-weight:600}

  .role-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;text-transform:uppercase;letter-spacing:.7px}
  .rb-client{background:rgba(44,106,84,.08);color:#2c6a54;border:1px solid rgba(44,106,84,.28)}
  .rb-agency{background:rgba(192,101,74,.08);color:#c0654a;border:1px solid rgba(192,101,74,.3)}
  .rb-vendor{background:rgba(166,138,74,.12);color:#7a5320;border:1px solid rgba(166,138,74,.4)}

  /* Status badge colours — 🟡 pending 🟢 approved 🔴 rejected */
  .st-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:4px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;text-transform:uppercase;letter-spacing:.5px}
  .st-badge svg{width:11px;height:11px}
  .st-pending{background:rgba(217,119,6,.1);color:#b45309;border:1px solid rgba(217,119,6,.35)}
  .st-approved{background:rgba(44,106,84,.1);color:#2c6a54;border:1px solid rgba(44,106,84,.32)}
  .st-rejected{background:rgba(220,38,38,.08);color:#dc2626;border:1px solid rgba(220,38,38,.3)}

  /* ── Action buttons ──────────────────────────────────────── */
  .uv-actions{display:flex;gap:5px;justify-content:flex-end}
  .uv-act{position:relative;display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;
    background:#fff;border:1px solid rgba(26,20,20,.1);cursor:pointer;text-decoration:none;box-shadow:0 1px 2px rgba(0,0,0,.03);
    transition:transform .15s,box-shadow .15s,background .15s,color .15s,border-color .15s}
  .uv-act svg{width:15px;height:15px}
  .uv-act:hover{transform:translateY(-1px);box-shadow:0 4px 10px rgba(0,0,0,.1)}
  .uv-act[title]::after{content:attr(title);position:absolute;bottom:calc(100% + 7px);left:50%;transform:translateX(-50%) translateY(4px);
    background:#1a1414;color:#FFFEFA;font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:800;letter-spacing:.6px;
    text-transform:uppercase;padding:4px 9px;white-space:nowrap;box-shadow:0 6px 14px rgba(0,0,0,.22);opacity:0;pointer-events:none;
    transition:opacity .18s,transform .18s;z-index:100}
  .uv-act:hover::after{opacity:1;transform:translateX(-50%) translateY(0)}
  .uv-approve{color:#2c6a54;border-color:rgba(44,106,84,.32);background:rgba(44,106,84,.06)}
  .uv-approve:hover{background:#2c6a54;color:#fff;border-color:#2c6a54}
  .uv-reject{color:#c0654a;border-color:rgba(192,101,74,.32);background:rgba(192,101,74,.06)}
  .uv-reject:hover{background:#dc2626;color:#fff;border-color:#dc2626}
  .uv-view{color:#6d28d9;border-color:rgba(109,40,217,.28);background:rgba(109,40,217,.05)}
  .uv-view:hover{background:#6d28d9;color:#fff;border-color:#6d28d9}

  /* ── Empty ───────────────────────────────────────────────── */
  .uv-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:54px 24px;text-align:center;
    background:#fff;border:1px dashed rgba(44,106,84,.3);border-left:3px solid #2c6a54;box-shadow:0 1px 2px rgba(0,0,0,.03)}
  .uv-empty-ico{width:64px;height:64px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:3px solid #c0654a;
    display:flex;align-items:center;justify-content:center;margin-bottom:14px;box-shadow:0 6px 14px rgba(44,106,84,.18)}
  .uv-empty-ico svg{width:26px;height:26px;color:#FFD79E}
  .uv-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;color:#1a1414;margin-bottom:6px}
  .uv-empty p{font-family:'Inter',sans-serif;font-size:.84rem;color:rgba(26,20,20,.6)}

  /* ── Pagination ──────────────────────────────────────────── */
  .uv-pager{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:18px;flex-wrap:wrap}
  .uv-pager a,.uv-pager span{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:34px;padding:0 10px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;border:1px solid rgba(26,20,20,.14);
    background:#fff;color:#1a1414;text-decoration:none;transition:all .15s}
  .uv-pager a:hover{background:#2c6a54;color:#fff;border-color:#2c6a54}
  .uv-pager .cur{background:#2c6a54;color:#fff;border-color:#2c6a54}
  .uv-pager .disabled{opacity:.4;pointer-events:none}

  /* ── Flash / toast ───────────────────────────────────────── */
  .uv-toast-wrap{position:fixed;top:20px;right:20px;z-index:9999;display:flex;flex-direction:column;gap:10px;max-width:360px}
  .uv-toast{display:flex;align-items:flex-start;gap:10px;padding:13px 16px;background:#fff;border:1px solid rgba(26,20,20,.1);
    border-left:4px solid #2c6a54;box-shadow:0 12px 30px rgba(0,0,0,.16);font-family:'Inter',sans-serif;font-size:.86rem;
    font-weight:600;color:#1a1414;animation:uvToastIn .35s cubic-bezier(.22,1,.36,1);cursor:pointer}
  .uv-toast.ok{border-left-color:#2c6a54}.uv-toast.ok svg{color:#2c6a54}
  .uv-toast.warn{border-left-color:#d97706}.uv-toast.warn svg{color:#d97706}
  .uv-toast.err{border-left-color:#dc2626}.uv-toast.err svg{color:#dc2626}
  .uv-toast svg{width:18px;height:18px;flex-shrink:0;margin-top:1px}
  @keyframes uvToastIn{from{opacity:0;transform:translateX(30px)}to{opacity:1;transform:translateX(0)}}
  @keyframes uvToastOut{to{opacity:0;transform:translateX(30px)}}

  /* ── Modals (view + reject + confirm) ────────────────────── */
  .uv-overlay{display:none;position:fixed;inset:0;z-index:9000;background:rgba(15,10,10,.7);backdrop-filter:blur(6px);
    align-items:flex-start;justify-content:center;padding:40px 16px;overflow-y:auto}
  .uv-overlay.open{display:flex}
  .uv-modal{background:#FAF9F5;border:1px solid rgba(44,106,84,.15);border-top:4px solid #c0654a;width:100%;max-width:560px;
    box-shadow:0 24px 60px rgba(44,106,84,.25);position:relative;animation:uvModalIn .25s cubic-bezier(.4,0,.2,1)}
  @keyframes uvModalIn{from{transform:translateY(-12px);opacity:0}to{transform:translateY(0);opacity:1}}
  .uv-modal-close{position:absolute;top:14px;right:14px;width:32px;height:32px;border:1px solid rgba(44,106,84,.2);background:#fff;
    font-size:20px;color:#2c6a54;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .2s}
  .uv-modal-close:hover{background:#dc2626;color:#fff;border-color:#dc2626}
  .uv-modal-head{display:flex;align-items:center;gap:14px;padding:22px 24px 18px;border-bottom:1px solid rgba(44,106,84,.1)}
  .uv-modal-head .uv-avatar{width:52px;height:52px;font-size:1.2rem}
  .uv-modal-head h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.15rem;font-weight:900;color:#1a1414;margin:0}
  .uv-modal-eyebrow{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;letter-spacing:1.4px;
    text-transform:uppercase;color:#c0654a;margin-bottom:2px}
  .uv-modal-body{padding:20px 24px}
  .uv-kv{display:grid;grid-template-columns:130px 1fr;gap:10px 14px;margin:0}
  .uv-kv dt{font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
    color:rgba(26,20,20,.5);align-self:center}
  .uv-kv dd{margin:0;font-family:'Inter',sans-serif;font-size:.88rem;color:#1a1414;word-break:break-word}
  .uv-modal-foot{display:flex;gap:10px;padding:16px 24px 22px;border-top:1px solid rgba(44,106,84,.1);flex-wrap:wrap}
  .uv-mbtn{flex:1;min-width:130px;display:inline-flex;align-items:center;justify-content:center;gap:8px;height:44px;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.76rem;font-weight:900;letter-spacing:.6px;text-transform:uppercase;
    border:none;cursor:pointer;text-decoration:none;transition:transform .15s,box-shadow .15s;color:#fff}
  .uv-mbtn svg{width:15px;height:15px}
  .uv-mbtn-approve{background:linear-gradient(180deg,#2c6a54,#1f5742);box-shadow:0 4px 10px rgba(44,106,84,.3)}
  .uv-mbtn-reject{background:linear-gradient(180deg,#c0654a,#a14e36);box-shadow:0 4px 10px rgba(192,101,74,.3)}
  .uv-mbtn:hover{transform:translateY(-1px);box-shadow:0 8px 16px rgba(0,0,0,.2)}
  .uv-mbtn:disabled{opacity:.6;cursor:not-allowed;transform:none}
  .uv-reason-label{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.6px;
    text-transform:uppercase;color:rgba(26,20,20,.6);margin-bottom:8px}
  .uv-reason{width:100%;min-height:110px;padding:12px 14px;background:#fff;border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;
    font-family:'Inter',sans-serif;font-size:.92rem;color:#1a1414;outline:none;resize:vertical;line-height:1.5}
  .uv-reason:focus{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12)}
  .uv-reason.has-err{box-shadow:0 0 0 3px rgba(220,38,38,.15);border-bottom-color:#dc2626}
  .uv-modal-note{font-family:'Inter',sans-serif;font-size:.82rem;color:rgba(26,20,20,.6);line-height:1.55;margin:0 0 14px}
  .uv-modal-note strong{color:#1a1414}
  .spin{animation:uvspin .8s linear infinite}@keyframes uvspin{to{transform:rotate(360deg)}}

  /* ── Document (PSARA / verification) block ───────────────── */
  .uv-doc{margin-top:16px;padding:14px 16px;background:#fff;border:1px solid rgba(44,106,84,.18);border-left:3px solid #2c6a54}
  .uv-doc + .uv-doc{margin-top:10px}
  .uv-doc-head{display:flex;align-items:center;gap:8px;margin-bottom:10px}
  .uv-doc-head .uv-doc-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:900;letter-spacing:.8px;
    text-transform:uppercase;color:#1a1414}
  .uv-doc-status{margin-left:auto;display:inline-flex;align-items:center;gap:5px;font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.6rem;font-weight:900;text-transform:uppercase;letter-spacing:.5px;padding:3px 9px;border-radius:4px}
  .uv-doc-status.up{background:rgba(44,106,84,.1);color:#2c6a54;border:1px solid rgba(44,106,84,.3)}
  .uv-doc-status.no{background:rgba(217,119,6,.1);color:#b45309;border:1px solid rgba(217,119,6,.35)}
  .uv-doc-status svg{width:11px;height:11px}
  .uv-doc-file{display:flex;align-items:center;gap:10px;margin-bottom:12px}
  .uv-doc-thumb{width:46px;height:46px;flex-shrink:0;border:1px solid rgba(26,20,20,.12);background:#f6faf8;display:flex;
    align-items:center;justify-content:center;overflow:hidden;color:#c0654a}
  .uv-doc-thumb img{width:100%;height:100%;object-fit:cover}
  .uv-doc-thumb svg{width:22px;height:22px}
  .uv-doc-fname{font-family:'Inter',sans-serif;font-size:.84rem;font-weight:700;color:#1a1414;word-break:break-all}
  .uv-doc-ftype{font-family:'Inter',sans-serif;font-size:.72rem;color:rgba(26,20,20,.55);margin-top:1px}
  .uv-doc-actions{display:flex;gap:8px;flex-wrap:wrap}
  .uv-doc-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.7rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;text-decoration:none;border:1px solid;cursor:pointer;transition:all .15s}
  .uv-doc-btn svg{width:13px;height:13px}
  .uv-doc-preview{color:#2c6a54;border-color:rgba(44,106,84,.32);background:rgba(44,106,84,.06)}
  .uv-doc-preview:hover{background:#2c6a54;color:#fff}
  .uv-doc-download{color:#6d28d9;border-color:rgba(109,40,217,.28);background:rgba(109,40,217,.05)}
  .uv-doc-download:hover{background:#6d28d9;color:#fff}
  .uv-doc-replace{color:#c0654a;border-color:rgba(192,101,74,.35);background:rgba(192,101,74,.06);font-family:'Plus Jakarta Sans',sans-serif}
  .uv-doc-replace:hover{background:#c0654a;color:#fff}
  .uv-doc-empty{font-family:'Inter',sans-serif;font-size:.82rem;color:rgba(26,20,20,.55)}
  .uv-file{width:100%;padding:10px 12px;border:1.5px dashed rgba(192,101,74,.4);background:rgba(255,250,240,.6);
    font-family:'Inter',sans-serif;font-size:.84rem;color:#1a1414;cursor:pointer;margin-bottom:6px}
  .uv-file::file-selector-button{margin-right:10px;padding:6px 12px;background:#2c6a54;color:#fff;border:none;font-weight:700;
    font-size:.72rem;text-transform:uppercase;letter-spacing:.4px;cursor:pointer;font-family:'Plus Jakarta Sans',sans-serif}
  .uv-file.has-err{border-color:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.12)}

  @media(max-width:768px){
    .uv-tabs{flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 -16px 14px;padding:0 16px}
    .uv-tab{flex-shrink:0}
    .uv-wrap{overflow-x:visible;border:none;background:transparent;box-shadow:none}
    .uv-table,.uv-table tbody{display:block}
    .uv-table thead{display:none}
    .uv-table tbody tr{display:block;padding:12px 14px;border:1px solid rgba(0,0,0,.1);border-left:3px solid #c0654a;
      margin-bottom:10px;background:#fff !important;box-shadow:0 2px 6px rgba(44,106,84,.04)}
    .uv-table td{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:5px 0;border:0}
    .uv-table td::before{content:attr(data-label);font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
      letter-spacing:.6px;text-transform:uppercase;color:rgba(26,20,20,.45)}
    .uv-table td.uv-cell-user{justify-content:flex-start}
    .uv-table td.uv-cell-user::before{display:none}
    .uv-actions{justify-content:flex-end;width:100%}
    .uv-kv{grid-template-columns:1fr}
    .uv-kv dt{margin-top:6px}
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
          <h1 class="topbar-title" style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;color:var(--ink);margin:0;">User Verification</h1>
          <p style="font-size:.76rem;color:var(--ink-3);margin-top:1px;"><?= $counts['pending'] ?> awaiting approval</p>
        </div>
      </div>
      <div class="topbar-right">
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if (!$isSuperAdmin): ?>
      <div class="uv-toast warn" style="position:static;max-width:none;margin-bottom:16px;cursor:default">
        <i data-lucide="shield-alert"></i>
        <span>You are viewing in <strong>read-only</strong> mode. Only a Super Admin can approve or reject accounts.</span>
      </div>
      <?php endif; ?>

      <!-- Filter tabs -->
      <div class="uv-tabs">
        <?php
        $tabDefs = [
          'pending'  => ['Pending',  'clock'],
          'approved' => ['Approved', 'check-circle-2'],
          'rejected' => ['Rejected', 'x-circle'],
          'all'      => ['All',      'users'],
        ];
        $qsRole = $roleF !== 'all' ? '&role=' . $roleF : '';
        $qsSearch = $search !== '' ? '&search=' . urlencode($search) : '';
        foreach ($tabDefs as $key => [$label, $icon]): ?>
        <a href="?filter=<?= $key . $qsRole . $qsSearch ?>" class="uv-tab <?= $filter === $key ? 'active' : '' ?>">
          <i data-lucide="<?= $icon ?>"></i><?= $label ?>
          <span class="uv-count"><?= $counts[$key] ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Search / role filter -->
      <form method="GET">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <div class="uv-search">
          <div class="uv-inp-wrap">
            <span class="s-ico"><i data-lucide="search"></i></span>
            <input type="text" name="search" class="uv-input" placeholder="Search name, company, email or phone…" value="<?= e($search) ?>">
          </div>
          <select name="role" class="uv-select">
            <option value="all"    <?= $roleF==='all'    ?'selected':'' ?>>All Types</option>
            <option value="agency" <?= $roleF==='agency' ?'selected':'' ?>>Agencies</option>
            <option value="client" <?= $roleF==='client' ?'selected':'' ?>>Clients</option>
            <option value="vendor" <?= $roleF==='vendor' ?'selected':'' ?>>Vendors</option>
          </select>
          <button type="submit" class="uv-btn-search"><i data-lucide="search"></i> Search</button>
          <a href="user_verification.php?filter=<?= e($filter) ?>" class="uv-btn-reset"><i data-lucide="x"></i> Reset</a>
        </div>
      </form>

      <?php if (empty($rows)): ?>
      <div class="uv-empty">
        <div class="uv-empty-ico"><i data-lucide="user-check"></i></div>
        <h3>Nothing here</h3>
        <p>No <?= e($filter === 'all' ? '' : $filter) ?> registrations match your filters.</p>
      </div>
      <?php else: ?>

      <div class="uv-wrap">
        <table class="uv-table">
          <thead>
            <tr>
              <th>User</th>
              <th>Company</th>
              <th>Email</th>
              <th>Mobile</th>
              <th>Type</th>
              <th>Registered</th>
              <th>Approval</th>
              <th style="text-align:right">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r):
              $photo = $r['role'] === 'vendor' && !empty($r['vendor_logo']) ? uploadUrl($r['vendor_logo']) : '';
              $roleClass = $r['role']==='client' ? 'rb-client' : ($r['role']==='agency' ? 'rb-agency' : 'rb-vendor');
              $stClass = 'st-' . $r['approval_status'];
              $stIcon  = $r['approval_status']==='approved' ? 'check-circle-2' : ($r['approval_status']==='rejected' ? 'x-circle' : 'clock');
              $rowJson = e(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS));
            ?>
            <tr data-user='<?= $rowJson ?>'>
              <td class="uv-cell-user" data-label="User">
                <div class="uv-user">
                  <div class="uv-avatar">
                    <?php if ($photo): ?><img src="<?= e($photo) ?>" alt=""><?php else: ?><?= e(gd_initials($r['name'])) ?><?php endif; ?>
                  </div>
                  <div>
                    <div class="uv-name"><?= e($r['name']) ?></div>
                    <?php if ($r['city']): ?><div class="uv-sub"><?= e($r['city']) ?></div><?php endif; ?>
                  </div>
                </div>
              </td>
              <td data-label="Company"><span class="uv-sub" style="font-size:.82rem;color:#1a1414"><?= e($r['company'] ?: '—') ?></span></td>
              <td data-label="Email"><span class="uv-email"><?= e($r['email']) ?></span></td>
              <td data-label="Mobile"><span class="uv-phone"><?= e($r['phone'] ?: '—') ?></span></td>
              <td data-label="Type"><span class="role-badge <?= $roleClass ?>"><?= ucfirst($r['role']) ?></span></td>
              <td data-label="Registered"><span class="uv-date"><?= date('d M Y · H:i', strtotime($r['created_at'])) ?></span></td>
              <td data-label="Approval">
                <span class="st-badge <?= $stClass ?>"><i data-lucide="<?= $stIcon ?>"></i> <?= ucfirst($r['approval_status']) ?></span>
              </td>
              <td data-label="Actions">
                <div class="uv-actions">
                  <button type="button" class="uv-act uv-view" title="View Details"
                          onclick='openView(this.closest("tr"))'><i data-lucide="eye"></i></button>
                  <?php if ($isSuperAdmin && $r['approval_status'] !== 'approved'): ?>
                  <button type="button" class="uv-act uv-approve" title="Approve"
                          onclick="confirmApprove(<?= (int)$r['id'] ?>, <?= htmlspecialchars(json_encode($r['name']), ENT_QUOTES) ?>)">
                    <i data-lucide="check"></i></button>
                  <?php endif; ?>
                  <?php if ($isSuperAdmin && $r['approval_status'] !== 'rejected'): ?>
                  <button type="button" class="uv-act uv-reject" title="Reject"
                          onclick="openReject(<?= (int)$r['id'] ?>, <?= htmlspecialchars(json_encode($r['name']), ENT_QUOTES) ?>)">
                    <i data-lucide="x"></i></button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalPages > 1):
        $pg = fn($p) => '?filter='.$filter.$qsRole.$qsSearch.'&page='.$p; ?>
      <div class="uv-pager">
        <a class="<?= $page<=1?'disabled':'' ?>" href="<?= $pg(max(1,$page-1)) ?>">‹ Prev</a>
        <?php for ($p=1;$p<=$totalPages;$p++): ?>
          <?php if ($p==$page): ?><span class="cur"><?= $p ?></span>
          <?php else: ?><a href="<?= $pg($p) ?>"><?= $p ?></a><?php endif; ?>
        <?php endfor; ?>
        <a class="<?= $page>=$totalPages?'disabled':'' ?>" href="<?= $pg(min($totalPages,$page+1)) ?>">Next ›</a>
      </div>
      <?php endif; ?>

      <?php endif; ?>
    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- Toasts -->
<div class="uv-toast-wrap" id="uvToasts">
  <?php if ($flash):
    $tclass = match($flash['type']){'success'=>'ok','warning'=>'warn','info'=>'ok',default=>'err'};
    $ticon  = match($flash['type']){'success'=>'check-circle-2','warning'=>'alert-triangle','info'=>'info',default=>'x-circle'}; ?>
  <div class="uv-toast <?= $tclass ?>" onclick="this.remove()">
    <i data-lucide="<?= $ticon ?>"></i><span><?= e($flash['message']) ?></span>
  </div>
  <?php endif; ?>
</div>

<!-- Hidden action form (approve / reject POST) -->
<form method="POST" id="uvActionForm" style="display:none">
  <?= csrfField() ?>
  <input type="hidden" name="do"     id="uvActionDo">
  <input type="hidden" name="id"     id="uvActionId">
  <input type="hidden" name="reason" id="uvActionReason">
</form>

<!-- View Details modal -->
<div class="uv-overlay" id="uvViewModal" onclick="if(event.target===this)closeModal('uvViewModal')">
  <div class="uv-modal">
    <button class="uv-modal-close" onclick="closeModal('uvViewModal')">&times;</button>
    <div class="uv-modal-head">
      <div class="uv-avatar" id="vwAvatar">U</div>
      <div>
        <div class="uv-modal-eyebrow" id="vwRole">User</div>
        <h2 id="vwName">—</h2>
      </div>
    </div>
    <div class="uv-modal-body">
      <dl class="uv-kv" id="vwKv"></dl>
      <div id="vwDocs"></div>
    </div>
    <div class="uv-modal-foot" id="vwFoot"></div>
  </div>
</div>

<!-- Reject modal -->
<div class="uv-overlay" id="uvRejectModal" onclick="if(event.target===this)closeModal('uvRejectModal')">
  <div class="uv-modal" style="max-width:480px">
    <button class="uv-modal-close" onclick="closeModal('uvRejectModal')">&times;</button>
    <div class="uv-modal-head">
      <div class="uv-avatar" style="background:linear-gradient(180deg,#c0654a,#a14e36)"><i data-lucide="user-x" style="width:22px;height:22px"></i></div>
      <div>
        <div class="uv-modal-eyebrow">Reject Registration</div>
        <h2 id="rjName">—</h2>
      </div>
    </div>
    <div class="uv-modal-body">
      <p class="uv-modal-note">The applicant will be <strong>blocked from the dashboard</strong> and emailed the reason below. A reason is required.</p>
      <label class="uv-reason-label" for="rjReason">Reason for rejection</label>
      <textarea id="rjReason" class="uv-reason" placeholder="e.g. PSARA license number could not be verified…"></textarea>
    </div>
    <div class="uv-modal-foot">
      <button type="button" class="uv-mbtn" style="background:#fff;color:#1a1414;border:1px solid rgba(26,20,20,.18);flex:0 0 auto;min-width:100px" onclick="closeModal('uvRejectModal')">Cancel</button>
      <button type="button" class="uv-mbtn uv-mbtn-reject" id="rjConfirm"><i data-lucide="x-circle"></i> Confirm Reject</button>
    </div>
  </div>
</div>

<!-- Approve confirm modal -->
<div class="uv-overlay" id="uvApproveModal" onclick="if(event.target===this)closeModal('uvApproveModal')">
  <div class="uv-modal" style="max-width:440px">
    <button class="uv-modal-close" onclick="closeModal('uvApproveModal')">&times;</button>
    <div class="uv-modal-head">
      <div class="uv-avatar"><i data-lucide="user-check" style="width:22px;height:22px"></i></div>
      <div>
        <div class="uv-modal-eyebrow">Approve Registration</div>
        <h2 id="apName">—</h2>
      </div>
    </div>
    <div class="uv-modal-body">
      <p class="uv-modal-note">This will <strong>activate the account immediately</strong> — the user will be able to log in and access their dashboard, and will be emailed a confirmation.</p>
    </div>
    <div class="uv-modal-foot">
      <button type="button" class="uv-mbtn" style="background:#fff;color:#1a1414;border:1px solid rgba(26,20,20,.18);flex:0 0 auto;min-width:100px" onclick="closeModal('uvApproveModal')">Cancel</button>
      <button type="button" class="uv-mbtn uv-mbtn-approve" id="apConfirm"><i data-lucide="check-circle-2"></i> Confirm Approve</button>
    </div>
  </div>
</div>

<?php if ($isSuperAdmin): ?>
<!-- Replace PSARA License modal (Super Admin only) -->
<div class="uv-overlay" id="uvReplaceModal" onclick="if(event.target===this)closeModal('uvReplaceModal')">
  <div class="uv-modal" style="max-width:480px">
    <button class="uv-modal-close" onclick="closeModal('uvReplaceModal')">&times;</button>
    <div class="uv-modal-head">
      <div class="uv-avatar" style="background:linear-gradient(180deg,#c0654a,#a14e36)"><i data-lucide="refresh-cw" style="width:22px;height:22px"></i></div>
      <div>
        <div class="uv-modal-eyebrow">Replace PSARA License</div>
        <h2>Super Admin Only</h2>
      </div>
    </div>
    <form method="POST" action="<?= APP_URL ?>/admin/user_verification.php" enctype="multipart/form-data" id="uvReplaceForm">
      <div class="uv-modal-body">
        <p class="uv-modal-note">Upload a new PSARA licence for this agency. It <strong>replaces the existing document immediately</strong> on both the Admin panel and the agency's profile. The old file is removed from the server.</p>
        <?= csrfField() ?>
        <input type="hidden" name="do" value="replace_psara">
        <input type="hidden" name="id" id="uvReplaceId" value="">
        <label class="uv-reason-label" for="uvReplaceFile">Choose file (<?= strtoupper(implode(', ', UPLOAD_ALLOWED)) ?> · max <?= UPLOAD_MAX_MB ?> MB)</label>
        <input type="file" name="psara_doc" id="uvReplaceFile" class="uv-file" accept="<?= UPLOAD_ACCEPT ?>" required>
      </div>
      <div class="uv-modal-foot">
        <button type="button" class="uv-mbtn" style="background:#fff;color:#1a1414;border:1px solid rgba(26,20,20,.18);flex:0 0 auto;min-width:100px" onclick="closeModal('uvReplaceModal')">Cancel</button>
        <button type="submit" class="uv-mbtn uv-mbtn-reject" id="uvReplaceConfirm" style="background:linear-gradient(180deg,#c0654a,#a14e36)"><i data-lucide="upload"></i> Replace License</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function(){
  lucide.createIcons();
  var form = document.getElementById('uvActionForm');

  // ── Replace PSARA (Super Admin) ──
  window.openReplace = function(uid){
    var modal = document.getElementById('uvReplaceModal');
    if (!modal) return; // non-super-admins never get the modal
    document.getElementById('uvReplaceId').value = uid;
    var f = document.getElementById('uvReplaceFile'); f.value=''; f.classList.remove('has-err');
    modal.classList.add('open'); lucide.createIcons();
  };
  var rForm = document.getElementById('uvReplaceForm');
  if (rForm){
    rForm.addEventListener('submit', function(e){
      var f = document.getElementById('uvReplaceFile');
      if (!f.value){ e.preventDefault(); f.classList.add('has-err'); return; }
      var allowed = <?= json_encode(UPLOAD_ALLOWED) ?>;
      var ext = (f.value.split('.').pop() || '').toLowerCase();
      if (allowed.indexOf(ext) === -1){ e.preventDefault(); f.classList.add('has-err'); alert('Allowed types: ' + allowed.join(', ').toUpperCase() + '.'); return; }
      var maxMB = <?= (int)UPLOAD_MAX_MB ?>;
      if (f.files && f.files[0] && f.files[0].size > maxMB*1024*1024){ e.preventDefault(); f.classList.add('has-err'); alert('File too large (max ' + maxMB + ' MB).'); return; }
      var btn = document.getElementById('uvReplaceConfirm');
      btn.disabled = true;
      btn.innerHTML = '<svg class="spin" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Uploading…';
    });
  }

  // Auto-dismiss toast
  var t = document.querySelector('#uvToasts .uv-toast');
  if (t) setTimeout(function(){ t.style.animation='uvToastOut .35s forwards'; setTimeout(function(){t.remove();},350); }, 5000);

  window.closeModal = function(id){ document.getElementById(id).classList.remove('open'); };
  function openModal(id){ document.getElementById(id).classList.add('open'); lucide.createIcons(); }

  function submitAction(doVal, id, reason){
    document.getElementById('uvActionDo').value = doVal;
    document.getElementById('uvActionId').value = id;
    document.getElementById('uvActionReason').value = reason || '';
    form.submit();
  }

  // ── Approve ──
  window.confirmApprove = function(id, name){
    document.getElementById('apName').textContent = name;
    var btn = document.getElementById('apConfirm');
    btn.onclick = function(){
      btn.disabled = true;
      btn.innerHTML = '<svg class="spin" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Approving…';
      submitAction('approve', id, '');
    };
    openModal('uvApproveModal');
  };

  // ── Reject ──
  window.openReject = function(id, name){
    document.getElementById('rjName').textContent = name;
    var ta = document.getElementById('rjReason'); ta.value=''; ta.classList.remove('has-err');
    var btn = document.getElementById('rjConfirm');
    btn.disabled = false;
    btn.innerHTML = '<i data-lucide="x-circle"></i> Confirm Reject';
    btn.onclick = function(){
      var reason = ta.value.trim();
      if (reason === ''){ ta.classList.add('has-err'); ta.focus(); return; }
      btn.disabled = true;
      btn.innerHTML = '<svg class="spin" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Rejecting…';
      submitAction('reject', id, reason);
    };
    openModal('uvRejectModal');
    lucide.createIcons();
    setTimeout(function(){ ta.focus(); }, 100);
  };

  // ── View details ──
  var CAN_ACT = <?= $isSuperAdmin ? 'true' : 'false' ?>;
  var APP_URL = <?= json_encode(rtrim(APP_URL, '/')) ?>;
  function esc(s){ var d=document.createElement('div'); d.textContent = (s==null?'':String(s)); return d.innerHTML; }
  function fmtDate(s){ if(!s) return '—'; var d=new Date(s.replace(' ','T')); return isNaN(d)? esc(s) : d.toLocaleString(); }

  // Build a PSARA / verification document block: status, filename, thumbnail, Preview + Download.
  // Files are served ONLY through the auth-guarded /api/serve_doc.php (never a raw file URL).
  function docBlock(title, docType, uid, storedPath, uploadedAt){
    var has = !!(storedPath && String(storedPath).trim() !== '');
    // View-only here (Preview/Download). Replacing the PSARA licence is done on the
    // agency's profile page (All Agencies → agency), Super Admin only.
    var canReplace = false;
    var out = '<div class="uv-doc"><div class="uv-doc-head">'
      + '<span class="uv-doc-title">'+esc(title)+'</span>'
      + (has
          ? '<span class="uv-doc-status up"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> Uploaded</span>'
          : '<span class="uv-doc-status no"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> Not uploaded</span>')
      + '</div>';

    var replaceBtn = canReplace
      ? '<button type="button" class="uv-doc-btn uv-doc-replace" onclick="openReplace('+parseInt(uid,10)+')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg> '+(has?'Replace License':'Upload License')+'</button>'
      : '';

    if (!has){
      out += '<div class="uv-doc-empty">No document was uploaded during registration.'
           + (canReplace ? ' Use “Upload License” to add one.' : '') + '</div>'
           + (replaceBtn ? '<div class="uv-doc-actions" style="margin-top:10px">'+replaceBtn+'</div>' : '')
           + '</div>';
      return out;
    }

    var ext = (String(storedPath).split('.').pop() || '').toLowerCase();
    var isImg = (ext==='jpg'||ext==='jpeg'||ext==='png'||ext==='webp'||ext==='gif');
    // Cache-buster tied to the stored filename so a replaced doc shows immediately.
    var ver = encodeURIComponent(String(storedPath).split('/').pop() || '');
    var previewUrl  = APP_URL + '/api/serve_doc.php?t=' + encodeURIComponent(docType) + '&uid=' + parseInt(uid,10) + '&v=' + ver;
    var downloadUrl = previewUrl + '&dl=1';
    var fname = title.replace(/\s+/g,'-') + '.' + ext;
    var thumb = isImg
      ? '<div class="uv-doc-thumb"><img src="'+esc(previewUrl)+'" alt="preview"></div>'
      : '<div class="uv-doc-thumb"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div>';
    var uploadedLine = uploadedAt ? '<div class="uv-doc-ftype">Uploaded: '+esc(fmtDate(uploadedAt))+'</div>' : '';

    out += '<div class="uv-doc-file">'+thumb
      + '<div><div class="uv-doc-fname">'+esc(fname)+'</div><div class="uv-doc-ftype">'+(isImg?'Image':'PDF')+' · '+ext.toUpperCase()+'</div>'+uploadedLine+'</div></div>'
      + '<div class="uv-doc-actions">'
      + '<a class="uv-doc-btn uv-doc-preview" href="'+esc(previewUrl)+'" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg> Preview</a>'
      + '<a class="uv-doc-btn uv-doc-download" href="'+esc(downloadUrl)+'"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Download</a>'
      + replaceBtn
      + '</div></div>';
    return out;
  }

  window.openView = function(tr){
    var u = JSON.parse(tr.getAttribute('data-user'));
    document.getElementById('vwName').textContent = u.name;
    document.getElementById('vwRole').textContent = (u.role||'').toUpperCase() + ' · ' + (u.approval_status||'').toUpperCase();
    var av = document.getElementById('vwAvatar');
    var photo = (u.role==='vendor' && u.vendor_logo) ? <?= json_encode(rtrim(APP_URL,'/').'/uploads/') ?> + u.vendor_logo.replace(/^\/?uploads\//,'') : '';
    av.innerHTML = photo ? '<img src="'+esc(photo)+'" alt="">' : esc((u.name||'U').trim().charAt(0).toUpperCase());

    var rows = [
      ['Company', u.company || '—'],
      ['Email', u.email],
      ['Mobile', u.phone || '—'],
      ['City', u.city || '—'],
      ['User Type', (u.role||'').charAt(0).toUpperCase()+ (u.role||'').slice(1)],
      ['Registered', fmtDate(u.created_at)],
      ['Login Status', u.status],
      ['Verified', (+u.verified)? 'Yes' : 'No'],
      ['Approval', (u.approval_status||'').toUpperCase()],
    ];
    if (u.role==='agency'){ rows.push(['PSARA / License', u.agency_license || '—']); rows.push(['GST', u.agency_gst || '—']); }
    if (u.role==='client'){ rows.push(['GST', u.client_gst || '—']); rows.push(['Address', u.client_address || '—']); }
    if (u.role==='vendor'){ rows.push(['Category', u.vendor_category || '—']); }
    if (u.approval_status==='approved' && u.approved_at) rows.push(['Approved At', fmtDate(u.approved_at)]);
    if (u.approval_status==='rejected'){ rows.push(['Rejected At', fmtDate(u.rejected_at)]); rows.push(['Reject Reason', u.rejected_reason || '—']); }

    document.getElementById('vwKv').innerHTML = rows.map(function(r){
      return '<dt>'+esc(r[0])+'</dt><dd>'+esc(r[1])+'</dd>';
    }).join('');

    // ── Uploaded documents (PSARA / verification / address proof) ──
    var docDefs = [];
    if (u.role === 'agency'){
      docDefs.push(['PSARA License',   'psara',      u.agency_psara_doc, u.psara_uploaded_at]);
      docDefs.push(['Verification Document', 'agency_doc', u.agency_doc, null]);
    } else if (u.role === 'client'){
      docDefs.push(['Address Proof',   'client_doc', u.client_doc, null]);
    }
    document.getElementById('vwDocs').innerHTML = docDefs.map(function(d){
      return docBlock(d[0], d[1], u.id, d[2], d[3]);
    }).join('');

    var foot = document.getElementById('vwFoot');
    foot.innerHTML = '';
    if (CAN_ACT){
      if (u.approval_status !== 'approved'){
        var a = document.createElement('button');
        a.className='uv-mbtn uv-mbtn-approve';
        a.innerHTML='<i data-lucide="check-circle-2"></i> Approve';
        a.onclick=function(){ closeModal('uvViewModal'); confirmApprove(u.id, u.name); };
        foot.appendChild(a);
      }
      if (u.approval_status !== 'rejected'){
        var b = document.createElement('button');
        b.className='uv-mbtn uv-mbtn-reject';
        b.innerHTML='<i data-lucide="x-circle"></i> Reject';
        b.onclick=function(){ closeModal('uvViewModal'); openReject(u.id, u.name); };
        foot.appendChild(b);
      }
    }
    openModal('uvViewModal');
    lucide.createIcons();
  };

  // ESC closes any open modal
  document.addEventListener('keydown', function(e){
    if (e.key==='Escape') document.querySelectorAll('.uv-overlay.open').forEach(function(m){m.classList.remove('open');});
  });
})();
</script>
</body>
</html>
