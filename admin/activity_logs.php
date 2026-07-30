<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('admin,manager');

$db = getDB();

/* ─────────────────────────────────────────────────────────────
   Filters (querystring)
   ───────────────────────────────────────────────────────────── */
$q          = trim((string)($_GET['q']        ?? ''));
$type       = trim((string)($_GET['type']     ?? ''));   // registration | tender | bid | deal | commission | vendor | blog | admin
$role       = trim((string)($_GET['role']     ?? ''));   // client | agency | vendor | admin | system
$dateFrom   = trim((string)($_GET['from']     ?? ''));
$dateTo     = trim((string)($_GET['to']       ?? ''));
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 50;
$offset     = ($page - 1) * $perPage;

/* ─────────────────────────────────────────────────────────────
   Build a unified activity feed via UNION ALL across:
   audit_log, users, tenders, bids, accepted_deals, commissions,
   vendors, blogs, notifications.

   Each row produces these columns:
     event_time, type, role, actor_name, actor_email, action,
     target_type, target_id, target_label, details
   ───────────────────────────────────────────────────────────── */

/* Some installs may not have all tables yet — guard each. */
function tableExists(PDO $db, string $name): bool {
    static $cache = [];
    if (isset($cache[$name])) return $cache[$name];
    try {
        $st = $db->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
        $st->execute([$name]);
        return $cache[$name] = (bool)$st->fetchColumn();
    } catch (Throwable $e) { return $cache[$name] = false; }
}
function colExists(PDO $db, string $table, string $col): bool {
    static $cache = [];
    $key = "$table::$col";
    if (isset($cache[$key])) return $cache[$key];
    try {
        $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
        $st->execute([$table, $col]);
        return $cache[$key] = (bool)$st->fetchColumn();
    } catch (Throwable $e) { return $cache[$key] = false; }
}

/* Resolve public_id expressions safely — fall back to numeric id if column is absent */
$tenderPid = colExists($db, 'tenders', 'public_id')
    ? "COALESCE(t.public_id, CONCAT('#', t.id))"
    : "CONCAT('#', t.id)";
$bidPid = colExists($db, 'bids', 'public_id')
    ? "COALESCE(b.public_id, CONCAT('#', b.id))"
    : "CONCAT('#', b.id)";

$parts = [];

/* ── 1. User registrations ─────────────────────────────────── */
$parts[] = "
SELECT
    u.created_at                              AS event_time,
    'registration'                            AS type,
    u.role                                    AS role,
    u.name                                    AS actor_name,
    u.email                                   AS actor_email,
    CONCAT('Registered as ', u.role)          AS action,
    'user'                                    AS target_type,
    u.id                                      AS target_id,
    u.name                                    AS target_label,
    CONCAT('Plan: ', u.plan_type, ' · Status: ', u.status, ' · Verified: ', IF(u.verified=1,'yes','no')) AS details
FROM users u
WHERE u.role <> 'admin'
";

/* ── 2. Tenders ────────────────────────────────────────────── */
if (tableExists($db, 'tenders')) {
    $parts[] = "
SELECT
    t.created_at                              AS event_time,
    'tender'                                  AS type,
    'client'                                  AS role,
    cu.name                                   AS actor_name,
    cu.email                                  AS actor_email,
    CONCAT('Tender posted (', t.status, ')')  AS action,
    'tender'                                  AS target_type,
    t.id                                      AS target_id,
    t.title                                   AS target_label,
    CONCAT('City: ', COALESCE(t.city,'—'), IF(t.state IS NOT NULL AND t.state != '', CONCAT(', ', t.state), ''), IF(t.pincode IS NOT NULL AND t.pincode != '', CONCAT(' - ', t.pincode), ''), ' · Guards: ', COALESCE(t.num_guards,0), ' · ID: ', $tenderPid) AS details
FROM tenders t
LEFT JOIN users cu ON cu.id = t.client_id
";
}

/* ── 3. Bids ───────────────────────────────────────────────── */
if (tableExists($db, 'bids')) {
    $parts[] = "
SELECT
    b.created_at                              AS event_time,
    'bid'                                     AS type,
    'agency'                                  AS role,
    au.name                                   AS actor_name,
    au.email                                  AS actor_email,
    CONCAT('Bid submitted (', b.status, ')')  AS action,
    'bid'                                     AS target_type,
    b.id                                      AS target_id,
    COALESCE(t.title, CONCAT('Tender #', b.tender_id)) AS target_label,
    CONCAT('Quote: ₹', FORMAT(b.quoted_price,0), ' · Bid ID: ', $bidPid) AS details
FROM bids b
LEFT JOIN users au ON au.id = b.agency_id
LEFT JOIN tenders t ON t.id = b.tender_id
";
}

/* ── 4. Accepted deals ─────────────────────────────────────── */
if (tableExists($db, 'accepted_deals')) {
    $parts[] = "
SELECT
    d.created_at                              AS event_time,
    'deal'                                    AS type,
    'client'                                  AS role,
    cu.name                                   AS actor_name,
    cu.email                                  AS actor_email,
    CONCAT(
        'Deal accepted',
        CASE WHEN d.admin_approved=1 THEN ' · admin-approved' ELSE '' END,
        CASE WHEN d.client_paid=1 AND d.agency_paid=1 THEN ' · both paid' ELSE '' END,
        CASE WHEN d.revealed_at IS NOT NULL THEN ' · revealed' ELSE '' END
    )                                         AS action,
    'deal'                                    AS target_type,
    d.id                                      AS target_id,
    COALESCE(t.title, CONCAT('Tender #', d.tender_id)) AS target_label,
    CONCAT('Value: ₹', FORMAT(COALESCE(b.quoted_price, 0), 0)) AS details
FROM accepted_deals d
LEFT JOIN tenders t ON t.id = d.tender_id
LEFT JOIN users cu ON cu.id = d.client_id
LEFT JOIN bids b ON b.id = d.bid_id
";
}

/* ── 5. Commissions ────────────────────────────────────────── */
if (tableExists($db, 'commissions')) {
    $parts[] = "
SELECT
    c.created_at                              AS event_time,
    'commission'                              AS type,
    c.payer_type                              AS role,
    pu.name                                   AS actor_name,
    pu.email                                  AS actor_email,
    CONCAT('Commission ', c.status, ' (', c.payer_type, ')') AS action,
    'commission'                              AS target_type,
    c.id                                      AS target_id,
    CONCAT('Deal #', c.deal_id)               AS target_label,
    CONCAT('Amount: ₹', FORMAT(c.amount,0))   AS details
FROM commissions c
LEFT JOIN users pu ON pu.id = c.payer_id
";
}

/* ── 6. Vendors ────────────────────────────────────────────── */
if (tableExists($db, 'vendors')) {
    $parts[] = "
SELECT
    v.created_at                              AS event_time,
    'vendor'                                  AS type,
    'vendor'                                  AS role,
    v.name                                    AS actor_name,
    v.email                                   AS actor_email,
    CONCAT('Vendor listed (', v.status, ')')  AS action,
    'vendor'                                  AS target_type,
    v.id                                      AS target_id,
    v.name                                    AS target_label,
    CONCAT('Category: ', COALESCE(v.category,'—'), ' · City: ', COALESCE(v.city,'—')) AS details
FROM vendors v
";
}

/* ── 7. Blog posts ─────────────────────────────────────────── */
if (tableExists($db, 'blogs')) {
    $parts[] = "
SELECT
    b2.created_at                             AS event_time,
    'blog'                                    AS type,
    'admin'                                   AS role,
    'Admin'                                   AS actor_name,
    NULL                                      AS actor_email,
    CONCAT('Blog ', b2.status)                AS action,
    'blog'                                    AS target_type,
    b2.id                                     AS target_id,
    b2.title                                  AS target_label,
    CONCAT('Category: ', COALESCE(b2.category,'—'), ' · Slug: ', COALESCE(b2.slug,'—')) AS details
FROM blogs b2
";
}

/* ── 8. Admin actions (audit_log) ──────────────────────────── */
if (tableExists($db, 'audit_log')) {
    $parts[] = "
SELECT
    al.timestamp                              AS event_time,
    'admin'                                   AS type,
    'admin'                                   AS role,
    COALESCE(au2.name,'Admin')                AS actor_name,
    au2.email                                 AS actor_email,
    al.action                                 AS action,
    al.target_type                            AS target_type,
    al.target_id                              AS target_id,
    CONCAT(COALESCE(al.target_type,'item'), ' #', COALESCE(al.target_id,0)) AS target_label,
    CONCAT(COALESCE(al.notes,'—'), ' · IP: ', COALESCE(al.ip_address,'—')) AS details
FROM audit_log al
LEFT JOIN users au2 ON au2.id = al.admin_id
";
}

if (!$parts) {
    $rows = [];
    $totalRows = 0;
} else {
    $unionSql = implode(" UNION ALL ", $parts);

    /* ── Build outer WHERE for filters (applied to the UNION result) ── */
    $whereOuter = [];
    $params     = [];

    if ($q !== '') {
        $whereOuter[] = "(actor_name LIKE ? OR actor_email LIKE ? OR target_label LIKE ? OR details LIKE ? OR action LIKE ?)";
        array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
    }
    if ($type !== '') {
        $whereOuter[] = "type = ?";
        $params[] = $type;
    }
    if ($role !== '') {
        $whereOuter[] = "role = ?";
        $params[] = $role;
    }
    if ($dateFrom !== '') {
        $whereOuter[] = "event_time >= ?";
        $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $whereOuter[] = "event_time <= ?";
        $params[] = $dateTo . ' 23:59:59';
    }
    $whereStr = $whereOuter ? 'WHERE ' . implode(' AND ', $whereOuter) : '';

    /* Total count */
    $countSql = "SELECT COUNT(*) FROM ($unionSql) AS feed $whereStr";
    $st = $db->prepare($countSql);
    $st->execute($params);
    $totalRows = (int)$st->fetchColumn();

    /* Paginated rows */
    $listSql = "SELECT * FROM ($unionSql) AS feed $whereStr ORDER BY event_time DESC LIMIT $perPage OFFSET $offset";
    $st = $db->prepare($listSql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
}

$totalPages = max(1, (int)ceil($totalRows / $perPage));

/* ─────────────────────────────────────────────────────────────
   CSV EXPORT — streamed download of the CURRENT filtered set
   (respects q / type / role / from / to but ignores pagination)
   ───────────────────────────────────────────────────────────── */
if (($_GET['export'] ?? '') === 'csv' && !empty($parts)) {
    $exportSql = "SELECT * FROM (" . implode(" UNION ALL ", $parts) . ") AS feed " .
                 ($whereStr ?? '') .
                 " ORDER BY event_time DESC LIMIT 100000";
    $st = $db->prepare($exportSql);
    $st->execute($params ?? []);

    $filename = 'goosedock-activity-' . date('Y-m-d-His');
    if ($type) $filename .= "-$type";
    if ($role) $filename .= "-$role";
    $filename .= '.csv';

    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel treats it correctly
    fputcsv($out, ['When (UTC)', 'Type', 'Role', 'Actor Name', 'Actor Email', 'Action', 'Target Type', 'Target ID', 'Target Label', 'Details']);
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($out, [
            $r['event_time'] ?? '',
            ucfirst($r['type'] ?? ''),
            ucfirst($r['role'] ?? '') ?: 'System',
            $r['actor_name'] ?? '',
            $r['actor_email'] ?? '',
            $r['action'] ?? '',
            $r['target_type'] ?? '',
            $r['target_id'] ?? '',
            $r['target_label'] ?? '',
            $r['details'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

/* Counts per type for the tabs */
$typeCounts = [
    'registration' => 0, 'tender' => 0, 'bid' => 0, 'deal' => 0,
    'commission' => 0,   'vendor' => 0, 'blog' => 0, 'admin' => 0,
];
if (!empty($parts)) {
    try {
        $st = $db->query("SELECT type, COUNT(*) c FROM (" . implode(" UNION ALL ", $parts) . ") AS f GROUP BY type");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $typeCounts[$r['type']] = (int)$r['c'];
    } catch (Throwable $e) {}
}

$activeNav = 'activity_logs';

/* Helpers */
function alPill(string $type): string {
    // Brand palette: sage / coral / gold / ink — no off-brand blues/purples/teals
    $map = [
        'registration' => ['Registration','#2c6a54','rgba(44,106,84,.08)','rgba(44,106,84,.3)'],   // sage
        'tender'       => ['Tender',      '#c0654a','rgba(192,101,74,.08)','rgba(192,101,74,.3)'], // coral
        'bid'          => ['Bid',         '#2c6a54','rgba(44,106,84,.08)','rgba(44,106,84,.3)'],   // sage (action)
        'deal'         => ['Deal',        '#c0654a','rgba(192,101,74,.1)', 'rgba(192,101,74,.35)'],// coral (highlight)
        'commission'   => ['Commission',  '#7a5320','rgba(255,217,158,.25)','rgba(255,217,158,.55)'],// gold tint
        'vendor'       => ['Vendor',      '#2c6a54','rgba(44,106,84,.08)','rgba(44,106,84,.3)'],   // sage
        'blog'         => ['Blog',        '#1a1414','rgba(26,20,20,.06)', 'rgba(26,20,20,.2)'],    // ink
        'admin'        => ['Admin',       '#1a1414','rgba(26,20,20,.08)', 'rgba(26,20,20,.25)'],   // ink (darker)
    ];
    [$lbl,$fg,$bg,$bd] = $map[$type] ?? ['—','#1a1414','rgba(0,0,0,.05)','rgba(0,0,0,.15)'];
    return '<span class="al-pill" style="color:'.$fg.';background:'.$bg.';border:1px solid '.$bd.'">'.htmlspecialchars($lbl).'</span>';
}
function alRolePill(?string $role): string {
    if (!$role) return '<span class="al-rolepill al-role-system">System</span>';
    return '<span class="al-rolepill al-role-'.htmlspecialchars($role).'">'.htmlspecialchars(ucfirst($role)).'</span>';
}
function alAgo(string $when): string {
    $diff = time() - strtotime($when);
    if ($diff < 60) return $diff.'s ago';
    if ($diff < 3600) return floor($diff/60).'m ago';
    if ($diff < 86400) return floor($diff/3600).'h ago';
    if ($diff < 604800) return floor($diff/86400).'d ago';
    return date('d M Y', strtotime($when));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Activity Logs — Admin · GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<style>
.al-wrap{max-width:1280px;margin:0 auto;padding:22px 26px 60px}
.al-head{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;margin-bottom:22px;border-bottom:1px solid rgba(26,20,20,.1);padding-bottom:14px}
.al-head h1{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.4rem;font-weight:900;letter-spacing:-.4px;margin:0;color:#1a1414}
.al-head h1 em{font-style:normal;color:#c0654a}
.al-head p{margin:4px 0 0;font-size:.82rem;color:rgba(26,20,20,.55)}
.al-count{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.3);color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:900;letter-spacing:.9px;text-transform:uppercase;border-radius:4px}

/* Tabs — editorial underline */
.al-tabs{display:flex;flex-wrap:wrap;gap:0;margin-bottom:14px;border-bottom:2px solid rgba(26,20,20,.1)}
.al-tab{display:inline-flex;align-items:center;gap:8px;padding:10px 16px 11px;border:none;background:transparent;color:rgba(26,20,20,.55);font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;text-decoration:none;cursor:pointer;transition:all .2s;position:relative;margin-bottom:-2px}
.al-tab:hover{color:#1a1414;background:rgba(192,101,74,.04)}
.al-tab::after{content:'';position:absolute;left:18%;right:18%;bottom:-2px;height:3px;background:transparent;transition:all .2s}
.al-tab.active{color:#2c6a54;background:linear-gradient(180deg,rgba(192,101,74,.06) 0%,transparent 100%)}
.al-tab.active::after{background:linear-gradient(90deg,#2c6a54,#c0654a);left:0;right:0}
.al-tab .al-tab-num{display:inline-flex;align-items:center;justify-content:center;min-width:20px;padding:2px 7px;background:rgba(26,20,20,.06);border:1px solid rgba(26,20,20,.1);border-radius:4px;font-size:.58rem;font-weight:900;color:rgba(26,20,20,.55);letter-spacing:0}
.al-tab.active .al-tab-num{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}

/* Filter bar */
.al-filters{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:8px;margin-bottom:14px;padding:10px;background:#fff;border:1px solid rgba(26,20,20,.1);border-left:3px solid #c0654a;box-shadow:0 1px 2px rgba(0,0,0,.03)}
.al-filters input,.al-filters select{padding:8px 10px;border:1.5px solid rgba(26,20,20,.15);background:#fff;font-family:'Inter',sans-serif;font-size:.8rem;color:#1a1414;width:100%;transition:border-color .15s,box-shadow .15s;border-radius:0}
.al-filters input:focus,.al-filters select:focus{outline:none;border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12)}
.al-filters button{padding:8px 16px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);color:#FAF9F5;border:1px solid #1f5742;border-bottom:3px solid #c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;cursor:pointer;transition:transform .15s,box-shadow .15s;white-space:nowrap;box-shadow:0 3px 8px rgba(44,106,84,.22);border-radius:0}
.al-filters button:hover{transform:translateY(-1px);box-shadow:0 5px 12px rgba(44,106,84,.35)}
.al-filters .al-clear{background:#fff;color:#1a1414;border:1px solid rgba(26,20,20,.18);border-bottom:1px solid rgba(26,20,20,.18);box-shadow:none}
.al-filters .al-clear:hover{background:#1a1414;color:#fff;border-color:#1a1414;transform:none;box-shadow:none}
@media(max-width:900px){.al-filters{grid-template-columns:1fr 1fr}}
@media(max-width:480px){.al-filters{grid-template-columns:1fr}}

/* Table — editorial fixed column widths */
.al-table{background:#fff;border:1px solid rgba(26,20,20,.1);overflow:hidden;box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03)}
.al-table-header,
.al-row{display:grid;grid-template-columns:150px 110px 110px minmax(0,2fr) minmax(0,2fr) minmax(0,1.4fr);gap:14px;padding:11px 16px;align-items:center}
.al-table-header > div,
.al-row > div{min-width:0;overflow:hidden}
.al-table-header{background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:2px solid #c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;letter-spacing:1.1px;text-transform:uppercase;color:#FAF9F5}
.al-row{border-bottom:1px dashed rgba(26,20,20,.1);transition:background .15s}
.al-row:last-child{border-bottom:0}
.al-row:hover{background:rgba(192,101,74,.04);box-shadow:inset 3px 0 0 #c0654a}
.al-when{font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:700;color:#1a1414}
.al-when small{display:block;font-size:.66rem;color:rgba(26,20,20,.5);font-weight:500;margin-top:2px}
.al-actor{min-width:0}
.al-actor-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:700;color:#1a1414;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.al-actor-email{font-size:.7rem;color:rgba(26,20,20,.55);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.al-action{font-family:'Inter',sans-serif;font-size:.82rem;font-weight:600;color:#1a1414}
.al-target{font-family:'Inter',sans-serif;font-size:.78rem;color:rgba(26,20,20,.7);white-space:normal;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.al-details-row{padding:6px 16px 10px 76px;font-family:'Inter',sans-serif;font-size:.72rem;color:rgba(26,20,20,.55);background:rgba(192,101,74,.03);border-bottom:1px solid rgba(26,20,20,.05)}

.al-pill{display:inline-flex;align-items:center;padding:3px 8px;border-radius:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:.8px;text-transform:uppercase;line-height:1.4}
.al-rolepill{display:inline-flex;align-items:center;padding:3px 8px;border-radius:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:.8px;text-transform:uppercase;line-height:1.4;background:rgba(26,20,20,.06);color:#1a1414;border:1px solid rgba(26,20,20,.18)}
.al-role-client{background:rgba(44,106,84,.08);color:#2c6a54;border-color:rgba(44,106,84,.28)}
.al-role-agency{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.3)}
.al-role-vendor{background:rgba(255,217,158,.25);color:#7a5320;border-color:rgba(255,217,158,.55)}
.al-role-admin{background:rgba(26,20,20,.08);color:#1a1414;border-color:rgba(26,20,20,.22)}
.al-role-system{background:rgba(26,20,20,.04);color:rgba(26,20,20,.55);border-color:rgba(26,20,20,.15)}

.al-empty{display:flex;flex-direction:column;align-items:center;padding:54px 20px;text-align:center;color:rgba(26,20,20,.6);background:#fff;border:1px dashed rgba(44,106,84,.3);border-left:3px solid #2c6a54;box-shadow:0 1px 2px rgba(0,0,0,.03)}
.al-empty-icon{width:64px;height:64px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:3px solid #c0654a;display:flex;align-items:center;justify-content:center;margin-bottom:14px;box-shadow:0 6px 14px rgba(44,106,84,.18)}
.al-empty-icon svg{width:28px;height:28px;color:#FFD79E;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25))}
.al-empty h3{font-family:'Plus Jakarta Sans',sans-serif;color:#1a1414;margin:0 0 6px;font-weight:900;font-size:1.05rem;letter-spacing:-.2px}
.al-empty p{font-family:'Inter',sans-serif;font-size:.84rem;margin:0;color:rgba(26,20,20,.6)}

.al-pager{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;background:#fff;border:1px solid rgba(26,20,20,.1);border-top:0;flex-wrap:wrap}
.al-pager-info{font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:700;color:rgba(26,20,20,.6);letter-spacing:.3px}
.al-pager-nav{display:flex;align-items:center;gap:5px;flex-wrap:wrap}
.al-pgbtn{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#fff;border:1px solid rgba(26,20,20,.15);color:#1a1414;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;text-decoration:none;cursor:pointer;transition:all .15s;border-radius:0}
.al-pgbtn:hover{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
.al-pgbtn.disabled{opacity:.4;pointer-events:none}
.al-pgnum{min-width:30px;height:30px;padding:0 8px;display:inline-flex;align-items:center;justify-content:center;background:#fff;border:1px solid rgba(26,20,20,.15);color:#1a1414;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:900;text-decoration:none;transition:all .15s;border-radius:0}
.al-pgnum:hover{background:rgba(192,101,74,.08);border-color:#c0654a;color:#c0654a}
.al-pgnum.active{background:#2c6a54;border-color:#2c6a54;color:#FAF9F5;cursor:default;border-bottom:2px solid #c0654a}

@media(max-width:1024px){
  .al-table-header{display:none}
  .al-row{grid-template-columns:1fr;gap:6px;padding:14px}
  .al-row > div{padding:0}
  .al-when{font-size:.7rem}
  .al-target{display:block;-webkit-line-clamp:none}
}
</style>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <div class="al-wrap">

      <div class="al-head">
        <div>
          <h1>Activity <em>Logs</em></h1>
          <p>Unified feed of every meaningful event across the platform.</p>
        </div>
        <div style="display:flex;align-items:center;gap:8px">
          <span class="al-count">
            <i data-lucide="activity" style="width:11px;height:11px"></i>
            <?= number_format($totalRows) ?> total
          </span>
          <a class="al-export"
             href="activity_logs.php?<?= http_build_query(array_filter(['export'=>'csv','q'=>$q,'type'=>$type,'role'=>$role,'from'=>$dateFrom,'to'=>$dateTo], fn($v)=>$v!==''&&$v!==null)) ?>"
             title="Download the current filtered view as CSV">
            <i data-lucide="download" style="width:12px;height:12px"></i>
            Export CSV
          </a>
        </div>
      </div>
      <style>
      .al-export{
        display:inline-flex;align-items:center;gap:6px;
        padding:7px 14px;
        background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);color:#FAF9F5;
        border:1px solid #1f5742;border-bottom:3px solid #c0654a;
        font-family:'Plus Jakarta Sans',sans-serif;
        font-size:.66rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;
        text-decoration:none;
        box-shadow:0 3px 8px rgba(44,106,84,.22);
        transition:transform .15s,box-shadow .15s;
      }
      .al-export:hover{transform:translateY(-1px);box-shadow:0 5px 12px rgba(44,106,84,.35)}
      </style>

      <!-- Type tabs -->
      <div class="al-tabs">
        <?php
          $tabs = [
            ''             => ['All',          array_sum($typeCounts)],
            'registration' => ['Registrations', $typeCounts['registration']],
            'tender'       => ['Tenders',       $typeCounts['tender']],
            'bid'          => ['Bids',          $typeCounts['bid']],
            'deal'         => ['Deals',         $typeCounts['deal']],
            'commission'   => ['Commissions',   $typeCounts['commission']],
            'vendor'       => ['Vendors',       $typeCounts['vendor']],
            'blog'         => ['Blogs',         $typeCounts['blog']],
            'admin'        => ['Admin',         $typeCounts['admin']],
          ];
          foreach ($tabs as $tk => [$tlbl, $tcount]):
            $url = 'activity_logs.php?'.http_build_query(array_filter([
              'type' => $tk, 'role' => $role, 'q' => $q, 'from' => $dateFrom, 'to' => $dateTo,
            ]));
            $isActive = $type === $tk;
        ?>
          <a class="al-tab <?= $isActive ? 'active' : '' ?>" href="<?= htmlspecialchars($url) ?>">
            <?= htmlspecialchars($tlbl) ?>
            <span class="al-tab-num"><?= number_format($tcount) ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Filter form -->
      <form method="GET" class="al-filters">
        <input type="text" name="q" placeholder="Search by name, email, ID, action…" value="<?= htmlspecialchars($q) ?>">
        <select name="role">
          <option value="">All roles</option>
          <option value="client"  <?= $role==='client'?'selected':'' ?>>Clients</option>
          <option value="agency"  <?= $role==='agency'?'selected':'' ?>>Agencies</option>
          <option value="vendor"  <?= $role==='vendor'?'selected':'' ?>>Vendors</option>
          <option value="admin"   <?= $role==='admin'?'selected':'' ?>>Admins</option>
        </select>
        <input type="date" name="from" value="<?= htmlspecialchars($dateFrom) ?>" title="From">
        <input type="date" name="to"   value="<?= htmlspecialchars($dateTo) ?>"   title="To">
        <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">
        <div style="display:flex;gap:6px">
          <button type="submit"><i data-lucide="filter" style="width:12px;height:12px"></i> Filter</button>
          <?php if ($q || $role || $dateFrom || $dateTo): ?>
            <a class="al-clear" href="activity_logs.php?<?= http_build_query(['type'=>$type]) ?>" style="display:inline-flex;align-items:center;gap:4px;padding:7px 12px;text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;border:1px solid rgba(26,20,20,.18);color:rgba(26,20,20,.55)">Clear</a>
          <?php endif; ?>
        </div>
      </form>

      <!-- Table -->
      <div class="al-table">
        <div class="al-table-header">
          <div>When</div>
          <div>Type</div>
          <div>Role</div>
          <div>Actor</div>
          <div>Action</div>
          <div>Target</div>
        </div>
        <?php if (empty($rows)): ?>
          <div class="al-empty">
            <div class="al-empty-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
            </div>
            <h3>No activity matches</h3>
            <p>Try clearing the filters or pick a wider date range.</p>
          </div>
        <?php else: foreach ($rows as $r): ?>
          <div class="al-row" title="<?= htmlspecialchars($r['details'] ?? '') ?>">
            <div class="al-when">
              <?= alAgo($r['event_time']) ?>
              <small><?= date('d M Y · H:i', strtotime($r['event_time'])) ?></small>
            </div>
            <div><?= alPill($r['type']) ?></div>
            <div><?= alRolePill($r['role']) ?></div>
            <div class="al-actor">
              <div class="al-actor-name"><?= htmlspecialchars($r['actor_name'] ?? '—') ?></div>
              <?php if (!empty($r['actor_email'])): ?>
                <div class="al-actor-email"><?= htmlspecialchars($r['actor_email']) ?></div>
              <?php endif; ?>
            </div>
            <div class="al-action"><?= htmlspecialchars($r['action'] ?? '—') ?></div>
            <div class="al-target"><?= htmlspecialchars($r['target_label'] ?? '—') ?></div>
          </div>
          <?php if (!empty($r['details'])): ?>
            <div class="al-details-row"><?= htmlspecialchars($r['details']) ?></div>
          <?php endif; ?>
        <?php endforeach; endif; ?>
      </div>

      <!-- Pager -->
      <?php if ($totalPages > 1): ?>
      <nav class="al-pager">
        <div class="al-pager-info">
          Showing <?= ($offset + 1) ?>–<?= min($offset + $perPage, $totalRows) ?> of <?= number_format($totalRows) ?>
        </div>
        <div class="al-pager-nav">
          <?php
            $qs = function(int $p) use ($q, $type, $role, $dateFrom, $dateTo) {
              return '?' . http_build_query(array_filter([
                'page'=>$p,'q'=>$q,'type'=>$type,'role'=>$role,'from'=>$dateFrom,'to'=>$dateTo,
              ], fn($v) => $v !== '' && $v !== null));
            };
          ?>
          <a href="<?= $qs(max(1, $page-1)) ?>" class="al-pgbtn <?= $page===1?'disabled':'' ?>">‹ Prev</a>
          <?php
            $shown = [];
            if ($totalPages <= 7) {
              for ($p = 1; $p <= $totalPages; $p++) $shown[] = $p;
            } else {
              $shown[] = 1;
              if ($page > 3) $shown[] = '…';
              for ($p = max(2, $page - 1); $p <= min($totalPages - 1, $page + 1); $p++) $shown[] = $p;
              if ($page < $totalPages - 2) $shown[] = '…';
              $shown[] = $totalPages;
            }
            foreach ($shown as $p):
              if ($p === '…'): ?>
                <span style="padding:0 4px;color:rgba(26,20,20,.4)">…</span>
              <?php else: ?>
                <a href="<?= $qs($p) ?>" class="al-pgnum <?= $p===$page?'active':'' ?>"><?= $p ?></a>
            <?php endif; endforeach; ?>
          <a href="<?= $qs(min($totalPages, $page+1)) ?>" class="al-pgbtn <?= $page===$totalPages?'disabled':'' ?>">Next ›</a>
        </div>
      </nav>
      <?php endif; ?>

    </div>
  </div>
</div>

<script>document.addEventListener('DOMContentLoaded', () => { try { lucide.createIcons(); } catch(e){} });</script>
</body>
</html>
