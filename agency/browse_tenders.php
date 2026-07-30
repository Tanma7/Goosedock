<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/notif_count.php';

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$isPrem = isPremium();

/* ── Filters ─────────────────────────────────────────────── */
$search    = trim($_GET['search']     ?? '');
$city      = trim($_GET['city']       ?? '');
$type      = trim($_GET['type']       ?? '');
$budgetMin = (int)($_GET['budget_min'] ?? 0);
$budgetMax = (int)($_GET['budget_max'] ?? 0);
$sort      = in_array($_GET['sort'] ?? '', ['newest','deadline','budget_low','budget_high']) ? $_GET['sort'] : 'newest';
$page      = max(1, (int)($_GET['page'] ?? 1));
$pageSize  = 10;

$where = "WHERE t.status = 'live' AND t.deadline >= CURDATE()";
if (!$isPrem) $where .= " AND t.is_high_ticket = 0";
if ($city)    $where .= " AND t.city LIKE "     . $db->quote('%' . $city   . '%');
if ($search)  $where .= " AND t.title LIKE "    . $db->quote('%' . $search . '%');
if ($type)    $where .= " AND t.security_type = " . $db->quote($type);
if ($budgetMin > 0) $where .= " AND t.value_max >= $budgetMin";
if ($budgetMax > 0) $where .= " AND t.value_min <= $budgetMax";

$prioritySort = "(SELECT u.plan_type='premium' FROM users u WHERE u.id=t.client_id) DESC";
$orderBy = match($sort) {
    'deadline'    => "ORDER BY $prioritySort, t.deadline ASC",
    'budget_low'  => "ORDER BY $prioritySort, t.value_min ASC",
    'budget_high' => "ORDER BY $prioritySort, t.value_max DESC",
    default       => "ORDER BY $prioritySort, t.created_at DESC",
};

$tenders = $db->query(
    "SELECT t.id, t.public_id, t.title, t.security_type, t.tender_type, t.city, t.state, t.pincode, t.num_guards, t.shift_type,
            t.value_min, t.value_max, t.deadline, t.deadline_datetime, t.duration_months, t.is_high_ticket, t.created_at,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count,
            (SELECT id FROM bids WHERE tender_id = t.id AND agency_id = $uid AND status != 'withdrawn' ORDER BY id DESC LIMIT 1) AS my_bid_id,
            (SELECT status FROM bids WHERE tender_id = t.id AND agency_id = $uid ORDER BY id DESC LIMIT 1) AS my_bid_status
     FROM tenders t $where $orderBy"
)->fetchAll();

$totalCount = count($tenders);
$totalPages = max(1, (int)ceil($totalCount / $pageSize));
if ($page > $totalPages) $page = $totalPages;
$startIdx   = ($page - 1) * $pageSize;
$pageSlice  = array_slice($tenders, $startIdx, $pageSize);

$hiddenCount = 0;
if (!$isPrem) {
    $hiddenCount = (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status='live' AND deadline >= CURDATE() AND is_high_ticket=1")->fetchColumn();
}

$securityTypes = [
    'Unarmed Guard','Armed Guard','Event Security',
    'Corporate Security','Retail Security','Bank Security','Industrial Security','VIP Protection',
];

$flash      = getFlash();
$hasFilters = $search || $city || $type || $budgetMin || $budgetMax || $sort !== 'newest';
$activeNav  = 'browse_tenders';

/* Helper — build query string preserving filters but overriding given keys */
function bt_qs(array $overrides = []): string {
    $base = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') unset($base[$k]); else $base[$k] = $v;
    }
    return http_build_query($base);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Browse Tenders — GooseDock</title>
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
    /* ═══════════════════════════════════════════════════════════
       BROWSE TENDERS · v2 — fresh redesign
       Brand: sage #2c6a54  · coral #c0654a · cream #fffbf2 · ink #1a1414
       Self-contained styles · full-width layout.
       ═══════════════════════════════════════════════════════════ */

    /* ── Page-scoped tokens ─────────────────────────────────── */
    .bt{
      --bt-green:#2c6a54;
      --bt-green-dark:#1f5742;
      --bt-coral:#c0654a;
      --bt-coral-dark:#8a3d27;
      --bt-cream:#fffbf2;
      --bt-ink:#1a1414;
      --bt-ink-2:#3d2e26;
      --bt-ink-3:#6b6b6b;
      --bt-ink-4:#94908b;
      --bt-line:rgba(26,20,20,.09);
      --bt-line-strong:rgba(26,20,20,.18);
      --bt-shadow-sm:0 1px 2px rgba(26,20,20,.05);
      --bt-shadow:0 4px 12px rgba(44,106,84,.07),0 1px 2px rgba(26,20,20,.04);
    }

    /* ── Premium lock banner (non-prem · hidden tenders) ──── */
    .bt-lock{
      display:flex;align-items:center;gap:14px;flex-wrap:wrap;
      padding:14px 18px;margin-bottom:16px;
      background:linear-gradient(135deg,var(--bt-green) 0%,var(--bt-green-dark) 100%);
      color:var(--bt-cream);
      border:1px solid rgba(192,101,74,.35);
      border-left:4px solid var(--bt-coral);
      box-shadow:0 8px 20px rgba(26,20,20,.18),0 2px 6px rgba(192,101,74,.1),inset 0 1px 0 rgba(255,255,255,.08);
      text-decoration:none;
      transition:transform .2s ease,box-shadow .2s ease;
    }
    .bt-lock:hover{transform:translateY(-1px);box-shadow:0 12px 28px rgba(26,20,20,.22),0 3px 8px rgba(192,101,74,.18),inset 0 1px 0 rgba(255,255,255,.08)}
    .bt-lock-ico{
      width:36px;height:36px;flex-shrink:0;
      display:flex;align-items:center;justify-content:center;
      background:rgba(255,217,158,.18);
      border:1px solid rgba(255,217,158,.35);
    }
    .bt-lock-ico i{color:#FFD79E;width:18px;height:18px}
    .bt-lock-body{flex:1;min-width:200px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
    .bt-lock-eye{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.56rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
      color:var(--bt-coral);
    }
    .bt-lock-title{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.95rem;font-weight:800;color:#fff;letter-spacing:-.2px;
    }
    .bt-lock-title strong{color:var(--bt-coral);font-weight:900}
    .bt-lock-sub{font-size:.78rem;color:rgba(255,251,242,.7)}
    .bt-lock-cta{
      display:inline-flex;align-items:center;gap:6px;
      padding:9px 16px;
      background:linear-gradient(180deg,var(--bt-coral) 0%,var(--bt-coral-dark) 100%);
      color:#fff;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;
      border:1px solid var(--bt-coral-dark);
      box-shadow:0 4px 10px rgba(192,101,74,.35),inset 0 1px 0 rgba(255,255,255,.18);
    }

    /* ── Filter card ────────────────────────────────────────── */
    .bt-filter{
      position:relative;
      background:linear-gradient(180deg,#fffbf2 0%,#fff 70%);
      border:1px solid var(--bt-line);
      border-left:3px solid var(--bt-green);
      padding:14px 16px;
      margin-bottom:14px;
      box-shadow:var(--bt-shadow),inset 0 1px 0 rgba(255,255,255,.8);
    }
    .bt-filter-row{
      display:grid;
      grid-template-columns:
        minmax(150px,1.3fr)   /* search   */
        minmax(110px,1fr)     /* city     */
        minmax(125px,1fr)     /* type     */
        minmax(170px,1.5fr)   /* budget   */
        minmax(145px,1.1fr)   /* sort     */
        auto;                 /* actions  */
      gap:12px;align-items:flex-end;
    }
    .bt-field{display:flex;flex-direction:column;gap:5px;min-width:0}
    .bt-label{
      display:flex;align-items:center;gap:6px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.62rem;font-weight:800;letter-spacing:1.5px;text-transform:uppercase;
      color:var(--bt-coral);
      line-height:1;
    }
    .bt-input-wrap{position:relative;display:flex;align-items:center}
    .bt-input,.bt-select{
      width:100%;
      padding:9px 14px;height:38px;
      border:1px solid var(--bt-line-strong);
      background:#fff;color:var(--bt-ink);
      font-family:'Inter',sans-serif;font-size:.88rem;font-weight:500;
      outline:none;-webkit-appearance:none;appearance:none;
      box-shadow:inset 0 1px 2px rgba(26,20,20,.03);
      transition:border-color .15s,box-shadow .15s;
    }
    .bt-select{
      padding-right:30px;cursor:pointer;
      background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24' fill='none' stroke='%2394908b' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
      background-repeat:no-repeat;background-position:right 10px center;
    }
    .bt-input:focus,.bt-select:focus{
      border-color:var(--bt-coral);
      box-shadow:0 0 0 3px rgba(192,101,74,.12);
    }
    .bt-input::placeholder{color:var(--bt-ink-4)}

    /* Dual-handle budget range */
    .bt-range-wrap{position:relative;height:38px;padding:0 10px}
    .bt-range-track{
      position:absolute;left:10px;right:10px;top:50%;
      transform:translateY(-50%);
      height:5px;
      background:rgba(26,20,20,.09);
      border:1px solid var(--bt-line);
    }
    .bt-range-fill{
      position:absolute;top:0;bottom:0;
      background:linear-gradient(90deg,var(--bt-green),var(--bt-coral));
    }
    .bt-range-wrap input[type=range]{
      position:absolute;top:0;left:0;right:0;
      width:100%;height:38px;margin:0;padding:0;
      -webkit-appearance:none;appearance:none;
      background:transparent;border:none;outline:none;
      pointer-events:none;
    }
    .bt-range-wrap input[type=range]::-webkit-slider-thumb{
      -webkit-appearance:none;appearance:none;pointer-events:auto;
      width:18px;height:18px;border-radius:50%;
      background:#fff;
      border:2px solid var(--bt-coral);
      box-shadow:0 2px 6px rgba(44,106,84,.25);
      cursor:grab;
      position:relative;z-index:2;
    }
    .bt-range-wrap input[type=range]::-moz-range-thumb{
      pointer-events:auto;
      width:18px;height:18px;border-radius:50%;
      background:#fff;border:2px solid var(--bt-coral);
      box-shadow:0 2px 6px rgba(44,106,84,.25);
      cursor:grab;
    }
    .bt-range-live{
      margin-left:auto;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.62rem;font-weight:800;color:var(--bt-green);
      letter-spacing:.3px;text-transform:none;
      padding:2px 8px;
      background:linear-gradient(180deg,#fff,#fcfaf3);
      border:1px solid rgba(44,106,84,.25);
      box-shadow:0 1px 2px rgba(26,20,20,.04),inset 0 1px 0 rgba(255,255,255,.8);
    }

    .bt-actions{display:flex;gap:8px;align-items:flex-end;flex-shrink:0}
    .bt-btn-go{
      display:inline-flex;align-items:center;gap:7px;
      height:38px;padding:0 20px;
      background:linear-gradient(180deg,var(--bt-green) 0%,var(--bt-green-dark) 100%);
      color:#fff;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.72rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;
      border:1px solid var(--bt-green-dark);
      border-bottom:2px solid var(--bt-coral);
      cursor:pointer;
      box-shadow:0 4px 12px rgba(44,106,84,.3),inset 0 1px 0 rgba(255,255,255,.18);
      transition:transform .15s ease,box-shadow .15s ease;
    }
    .bt-btn-go:hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(44,106,84,.4),inset 0 1px 0 rgba(255,255,255,.18)}
    .bt-btn-go:active{transform:translateY(0)}
    .bt-btn-reset{
      display:inline-flex;align-items:center;gap:5px;
      height:38px;padding:0 14px;
      background:#fff;color:var(--bt-ink);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.68rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;
      border:1px solid var(--bt-line-strong);
      text-decoration:none;cursor:pointer;
      transition:all .15s;
    }
    .bt-btn-reset:hover{background:#dc2626;color:#fff;border-color:#dc2626}

    /* ── Active filter pills ────────────────────────────────── */
    .bt-pills{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}
    .bt-pill{
      display:inline-flex;align-items:center;gap:5px;
      padding:4px 9px;
      background:rgba(192,101,74,.08);
      border:1px solid rgba(192,101,74,.3);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:800;color:var(--bt-coral);
      letter-spacing:.4px;text-transform:uppercase;
    }
    .bt-pill-x{
      display:inline-flex;align-items:center;justify-content:center;
      width:16px;height:16px;
      color:var(--bt-ink-4);
      font-size:.95rem;font-weight:700;line-height:1;
      text-decoration:none;
      margin-left:4px;
      transition:color .15s;
    }
    .bt-pill-x:hover{color:#dc2626}

    /* ── Results bar ────────────────────────────────────────── */
    .bt-results{
      display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;
      margin-bottom:14px;
    }
    .bt-results-count{
      font-family:'Inter',sans-serif;
      font-size:.85rem;color:var(--bt-ink-3);
    }
    .bt-results-count strong{color:var(--bt-ink);font-weight:700}
    .bt-results-count a{color:var(--bt-green);font-weight:700;text-decoration:none;font-size:.78rem;margin-left:6px}
    .bt-results-count a:hover{text-decoration:underline}
    .bt-results-note{
      display:inline-flex;align-items:center;gap:5px;
      font-size:.74rem;color:var(--bt-ink-4);
    }
    .bt-results-note i{width:12px;height:12px}

    /* ══════════ Tender card v2 ══════════ */
    .bt-list{display:flex;flex-direction:column;gap:14px}
    .t2{
      position:relative;
      background:#fff;
      border:1px solid var(--bt-line);
      border-left:4px solid var(--bt-green);
      box-shadow:var(--bt-shadow);
      transition:box-shadow .2s ease,border-left-color .2s ease,transform .2s ease;
      cursor:pointer;
      overflow:hidden;
    }
    .t2::before{
      content:'';position:absolute;left:0;top:0;bottom:0;width:4px;
      background:linear-gradient(180deg,var(--bt-green),var(--bt-coral));
      opacity:0;transition:opacity .25s ease;pointer-events:none;
    }
    .t2:hover{
      box-shadow:0 14px 32px rgba(44,106,84,.13),0 3px 6px rgba(26,20,20,.05);
      border-left-color:transparent;
      transform:translateY(-2px);
    }
    .t2:hover::before{opacity:1}
    .t2.ht{
      border-left-color:var(--bt-coral);
      background:linear-gradient(180deg,rgba(192,101,74,.035) 0,#fff 32%);
    }
    .t2.ht::before{background:linear-gradient(180deg,var(--bt-coral),var(--bt-coral-dark))}
    .t2.ht:hover{box-shadow:0 14px 32px rgba(192,101,74,.18),0 3px 6px rgba(26,20,20,.05)}

    /* Head: tender no + status */
    .t2-head{
      display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;
      gap:10px;
      padding:11px 18px;
      background:linear-gradient(180deg,#fcfaf3,#fffbf2);
      border-bottom:1px solid var(--bt-line);
    }
    .t2.ht .t2-head{
      background:linear-gradient(180deg,#fef2ea,#fef9f4);
      border-bottom-color:rgba(192,101,74,.18);
    }
    .t2-head-left{display:flex;align-items:center;gap:10px;flex-wrap:wrap;min-width:0}
    .t2-head-right{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
    .t2-id-label{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.58rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
      color:var(--bt-ink-4);
    }
    .t2-id{
      font-family:'Inter',monospace;
      font-size:.78rem;font-weight:800;color:var(--bt-green);
      text-decoration:none;letter-spacing:.3px;text-transform:uppercase;
    }
    .t2-id:hover{color:var(--bt-coral);text-decoration:underline}
    .t2-ht-pill{
      display:inline-flex;align-items:center;gap:4px;
      padding:3px 8px;
      background:var(--bt-coral);color:#fff;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.55rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;
    }
    .t2-ht-pill i{width:10px;height:10px}
    .t2-view{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.7rem;font-weight:700;color:var(--bt-green);
      text-decoration:none;
      border-bottom:1px dashed rgba(44,106,84,.4);
      padding-bottom:1px;
    }
    .t2-view:hover{color:var(--bt-coral);border-bottom-color:var(--bt-coral)}
    .t2-status{
      font-family:'Inter',sans-serif;
      font-size:.74rem;color:var(--bt-ink-3);
    }
    .t2-status strong{color:var(--bt-ink);font-weight:700}
    .t2-status.is-bid strong{color:#059669}
    .t2-status.is-wd strong{color:var(--bt-coral)}

    /* Body: 3-col grid */
    .t2-body{
      display:grid;
      grid-template-columns:1.5fr 1fr 1fr;
      gap:20px;
      padding:16px 18px;
    }
    .t2-col{
      display:flex;flex-direction:column;gap:8px;min-width:0;
      padding-left:12px;
      border-left:2px solid rgba(44,106,84,.1);
    }
    .t2-col:first-child{border-left-color:var(--bt-coral)}
    .t2-col-label{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.58rem;font-weight:800;letter-spacing:1.3px;text-transform:uppercase;
      color:var(--bt-ink-4);
      line-height:1;
    }
    .t2-title{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:1rem;font-weight:800;color:var(--bt-ink);
      letter-spacing:-.2px;line-height:1.3;
      text-decoration:none;
      display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;
    }
    .t2-title:hover{color:var(--bt-green)}
    .t2-loc{
      display:inline-flex;align-items:center;gap:5px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.9rem;font-weight:700;color:var(--bt-ink);
    }
    .t2-loc i{width:13px;height:13px;color:var(--bt-coral)}
    .t2-meta{display:flex;flex-direction:column;gap:5px}
    .t2-meta-row{
      font-family:'Inter',sans-serif;
      font-size:.78rem;color:var(--bt-ink);font-weight:600;
      display:inline-flex;align-items:center;flex-wrap:wrap;gap:5px;
    }
    .t2-meta-row strong{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.6rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
      color:var(--bt-ink-4);
    }
    .t2-engage{
      display:inline-flex;align-items:center;
      padding:2px 8px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.6rem;font-weight:800;letter-spacing:.4px;
      border:1px solid;
    }
    .t2-engage.permanent{background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.3);color:var(--bt-green)}
    .t2-engage.temporary{background:rgba(192,101,74,.08);border-color:rgba(192,101,74,.35);color:var(--bt-coral)}
    .t2-days{
      display:inline-flex;align-items:center;gap:4px;align-self:flex-start;
      padding:3px 9px;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.6rem;font-weight:800;letter-spacing:.4px;
      border:1px solid;
    }
    .t2-days i{width:11px;height:11px}
    .t2-days.hot{background:rgba(220,38,38,.08);color:#dc2626;border-color:rgba(220,38,38,.3)}
    .t2-days.warm{background:rgba(192,101,74,.08);color:var(--bt-coral);border-color:rgba(192,101,74,.3)}
    .t2-days.cool{background:rgba(5,150,105,.08);color:#059669;border-color:rgba(5,150,105,.3)}
    .t2-bidcount{
      display:inline-flex;align-items:center;gap:5px;
      margin-top:3px;
      font-family:'Inter',sans-serif;
      font-size:.74rem;color:var(--bt-ink-3);font-weight:600;
    }
    .t2-bidcount strong{color:var(--bt-green);font-weight:800}
    .t2-bidcount i{width:11px;height:11px;color:var(--bt-coral)}

    /* Foot: budget + actions */
    .t2-foot{
      display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;
      padding:14px 18px;
      background:linear-gradient(180deg,#f7f5ef,#f1eee5);
      border-top:1px solid var(--bt-line);
    }
    .t2.ht .t2-foot{background:linear-gradient(180deg,#f8f1e9,#f1e9de)}
    .t2-budget{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:1.25rem;font-weight:900;color:var(--bt-green);
      letter-spacing:-.5px;line-height:1.05;
    }
    .t2.ht .t2-budget{color:var(--bt-coral-dark)}
    .t2-budget-dash{color:var(--bt-coral);margin:0 2px;font-weight:800}
    .t2-budget-sub{
      font-family:'Inter',sans-serif;
      font-size:.64rem;color:var(--bt-ink-3);
      margin-top:4px;
      text-transform:uppercase;letter-spacing:.7px;font-weight:600;
    }
    .t2-budget-sub strong{color:var(--bt-coral);font-weight:800}
    .t2-cta{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
    .t2-btn-bid{
      display:inline-flex;align-items:center;gap:6px;
      padding:10px 20px;
      background:linear-gradient(180deg,var(--bt-green) 0%,var(--bt-green-dark) 100%);
      color:#fff;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.72rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;
      border:1px solid var(--bt-green-dark);
      border-bottom:2px solid var(--bt-coral);
      text-decoration:none;
      box-shadow:0 4px 10px rgba(44,106,84,.3),inset 0 1px 0 rgba(255,255,255,.18);
      transition:transform .15s ease,box-shadow .15s ease;
    }
    .t2-btn-bid:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(44,106,84,.4),inset 0 1px 0 rgba(255,255,255,.18)}
    .t2-btn-bid:active{transform:translateY(0)}
    .t2-btn-edit{
      display:inline-flex;align-items:center;gap:5px;
      padding:7px 12px;
      background:#fff;color:var(--bt-green);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
      border:1.5px solid rgba(44,106,84,.35);
      text-decoration:none;
      transition:all .15s;
    }
    .t2-btn-edit:hover{background:var(--bt-green);color:#fff;border-color:var(--bt-green)}
    .t2-btn-unlock{
      display:inline-flex;align-items:center;gap:5px;
      padding:7px 12px;
      background:#fff;color:var(--bt-coral);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
      border:1.5px solid var(--bt-coral);
      text-decoration:none;
      transition:all .15s;
    }
    .t2-btn-unlock:hover{background:var(--bt-coral);color:#fff}
    .t2-bid-done{
      display:inline-flex;align-items:center;gap:5px;
      padding:7px 12px;
      background:rgba(5,150,105,.1);color:#059669;
      border:1px solid rgba(5,150,105,.3);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
    }
    .t2-limit{
      display:inline-flex;align-items:center;gap:5px;
      padding:7px 12px;
      background:rgba(220,38,38,.08);color:#dc2626;
      border:1.5px solid rgba(220,38,38,.3);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.66rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;
    }
    .t2-expired{
      display:inline-flex;align-items:center;gap:5px;
      font-family:'Inter',sans-serif;
      font-size:.78rem;font-weight:600;color:var(--bt-ink-4);
    }

    /* ── Pagination ─────────────────────────────────────────── */
    .bt-pgn{
      display:flex;align-items:center;justify-content:space-between;
      gap:12px;flex-wrap:wrap;
      margin-top:18px;padding:12px 16px;
      background:#fff;
      border:1px solid var(--bt-line);
      box-shadow:var(--bt-shadow-sm);
    }
    .bt-pgn-info{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.78rem;font-weight:700;color:var(--bt-ink);
    }
    .bt-pgn-info strong{color:var(--bt-green);font-weight:800}
    .bt-pgn-nav{display:flex;align-items:center;gap:5px;flex-wrap:wrap}
    .bt-pgn-btn,.bt-pgn-num{
      min-width:34px;height:34px;padding:0 10px;
      display:inline-flex;align-items:center;justify-content:center;gap:4px;
      background:#fff;color:var(--bt-green);
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.76rem;font-weight:800;letter-spacing:.3px;
      border:1.5px solid rgba(44,106,84,.2);
      text-decoration:none;cursor:pointer;
      transition:all .15s;
    }
    .bt-pgn-btn:hover,.bt-pgn-num:hover{background:rgba(44,106,84,.07);border-color:var(--bt-green)}
    .bt-pgn-num.is-active{
      background:linear-gradient(180deg,var(--bt-green) 0%,var(--bt-green-dark) 100%);
      color:#fff;
      border-color:var(--bt-green-dark);
      border-bottom:2px solid var(--bt-coral);
      box-shadow:0 4px 10px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.18);
      cursor:default;
    }
    .bt-pgn-num.is-active:hover{background:linear-gradient(180deg,var(--bt-green) 0%,var(--bt-green-dark) 100%);border-color:var(--bt-green-dark)}
    .bt-pgn-btn.is-disabled{
      opacity:.35;cursor:not-allowed;pointer-events:none;
    }
    .bt-pgn-btn i{width:13px;height:13px}
    .bt-pgn-ellipsis{
      min-width:24px;text-align:center;
      color:var(--bt-ink-4);font-weight:800;
    }

    /* ── Empty state ────────────────────────────────────────── */
    .bt-empty{
      display:flex;flex-direction:column;align-items:center;
      padding:60px 24px;
      background:linear-gradient(180deg,#fffbf2,#fff);
      border:1px dashed rgba(192,101,74,.4);
      border-left:3px solid var(--bt-coral);
      text-align:center;
      box-shadow:var(--bt-shadow);
    }
    .bt-empty-ico{
      width:72px;height:72px;
      background:linear-gradient(180deg,var(--bt-green) 0%,var(--bt-green-dark) 100%);
      border-bottom:3px solid var(--bt-coral);
      display:flex;align-items:center;justify-content:center;
      margin-bottom:16px;
      box-shadow:0 8px 18px rgba(44,106,84,.22),inset 0 1px 0 rgba(255,255,255,.15);
    }
    .bt-empty-ico i{color:#FFD79E;width:30px;height:30px}
    .bt-empty-title{
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:1rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;
      color:var(--bt-ink);margin-bottom:6px;
    }
    .bt-empty-desc{
      font-family:'Inter',sans-serif;font-style:italic;
      font-size:.86rem;color:var(--bt-ink-3);max-width:380px;line-height:1.55;
      margin-bottom:16px;
    }

    /* ── Responsive ─────────────────────────────────────────── */
    @media(max-width:1500px){
      /* Wrap to 3-column grid: search/city/type on row 1, budget/sort/actions on row 2 */
      .bt-filter-row{grid-template-columns:1fr 1fr 1fr;gap:12px}
      .bt-actions{justify-content:flex-end}
    }
    @media(max-width:900px){
      .t2-body{grid-template-columns:1fr 1fr;gap:14px}
      .bt-filter-row{grid-template-columns:1fr 1fr;gap:10px}
      .bt-actions{grid-column:1/-1;justify-content:flex-end}
    }
    @media(max-width:640px){
      .t2-body{grid-template-columns:1fr;gap:12px;padding:14px}
      .t2-head,.t2-foot{padding:12px 14px}
      .bt-filter{padding:12px}
      .bt-filter-row{grid-template-columns:1fr}
      .bt-actions{grid-column:1;justify-content:stretch}
      .bt-btn-go,.bt-btn-reset{flex:1;justify-content:center}
      .t2-foot{flex-direction:column;align-items:stretch}
      .t2-cta{justify-content:center}
      .t2-btn-bid,.t2-btn-edit,.t2-btn-unlock,.t2-bid-done,.t2-limit{flex:1;justify-content:center}
    }
  </style>
</head>
<body class="bt">

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Marketplace</div>
          <h1 class="gd-topbar-title">Browse Tenders <span class="gd-topbar-accent">/</span> <em><?= $totalCount ?> live opportunit<?= $totalCount !== 1 ? 'ies' : 'y' ?></em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:14px;">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- ── Premium lock banner (non-premium · hidden tenders) ── -->
      <?php if (!$isPrem && $hiddenCount > 0): ?>
      <a href="<?= APP_URL ?>/upgrade.php" class="bt-lock">
        <div class="bt-lock-ico"><i data-lucide="crown"></i></div>
        <div class="bt-lock-body">
          <span class="bt-lock-eye">★ Locked</span>
          <span class="bt-lock-title"><strong><?= $hiddenCount ?></strong> High-Ticket Tender<?= $hiddenCount > 1 ? 's' : '' ?> Hidden</span>
          <span class="bt-lock-sub">Tenders above ₹10L require Premium</span>
        </div>
        <span class="bt-lock-cta">
          <i data-lucide="zap" style="width:13px;height:13px"></i> Unlock Premium
          <i data-lucide="arrow-right" style="width:13px;height:13px"></i>
        </span>
      </a>
      <?php endif; ?>

      <!-- ── Filter card ──────────────────────────────────── -->
      <div class="bt-filter">
        <form method="GET" action="browse_tenders.php">
          <div class="bt-filter-row">

            <div class="bt-field">
              <label class="bt-label">Search</label>
              <div class="bt-input-wrap">
                <input class="bt-input" type="text" name="search" placeholder="Tender title keyword…" value="<?= e($search) ?>">
              </div>
            </div>

            <div class="bt-field">
              <label class="bt-label">City</label>
              <div class="bt-input-wrap">
                <input class="bt-input" type="text" name="city" placeholder="e.g. Mumbai" value="<?= e($city) ?>">
              </div>
            </div>

            <div class="bt-field">
              <label class="bt-label">Security Type</label>
              <div class="bt-input-wrap">
                <select class="bt-select" name="type">
                  <option value="">All Types</option>
                  <?php foreach ($securityTypes as $st): ?>
                  <option value="<?= e($st) ?>" <?= $type === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="bt-field">
              <label class="bt-label">
                Budget
                <span class="bt-range-live" id="btBudgetLive">Any</span>
              </label>
              <div class="bt-range-wrap" id="btRange">
                <div class="bt-range-track"><div class="bt-range-fill" id="btRangeFill"></div></div>
                <input type="range" name="budget_min" id="btRangeMin" min="0" max="2000000" step="25000" value="<?= (int)($budgetMin ?: 0) ?>">
                <input type="range" name="budget_max" id="btRangeMax" min="0" max="2000000" step="25000" value="<?= (int)($budgetMax ?: 2000000) ?>">
              </div>
            </div>

            <div class="bt-field">
              <label class="bt-label">Sort By</label>
              <div class="bt-input-wrap">
                <select class="bt-select" name="sort">
                  <option value="newest"      <?= $sort==='newest'      ?'selected':'' ?>>Newest First</option>
                  <option value="deadline"    <?= $sort==='deadline'    ?'selected':'' ?>>Deadline (Soonest)</option>
                  <option value="budget_high" <?= $sort==='budget_high' ?'selected':'' ?>>Budget: High → Low</option>
                  <option value="budget_low"  <?= $sort==='budget_low'  ?'selected':'' ?>>Budget: Low → High</option>
                </select>
              </div>
            </div>

            <div class="bt-actions">
              <button type="submit" class="bt-btn-go">Filter</button>
              <?php if ($hasFilters): ?>
              <a href="browse_tenders.php" class="bt-btn-reset">Reset</a>
              <?php endif; ?>
            </div>

          </div>
        </form>
      </div>

      <!-- Active filter pills -->
      <?php if ($hasFilters): ?>
      <div class="bt-pills">
        <?php if ($search): ?>
        <span class="bt-pill">Search: "<?= e($search) ?>"
          <a href="?<?= bt_qs(['search'=>'','page'=>1]) ?>" class="bt-pill-x" aria-label="Clear search">×</a>
        </span>
        <?php endif; ?>
        <?php if ($city): ?>
        <span class="bt-pill">City: <?= e($city) ?>
          <a href="?<?= bt_qs(['city'=>'','page'=>1]) ?>" class="bt-pill-x" aria-label="Clear city">×</a>
        </span>
        <?php endif; ?>
        <?php if ($type): ?>
        <span class="bt-pill">Type: <?= e($type) ?>
          <a href="?<?= bt_qs(['type'=>'','page'=>1]) ?>" class="bt-pill-x" aria-label="Clear type">×</a>
        </span>
        <?php endif; ?>
        <?php if ($budgetMin): ?>
        <span class="bt-pill">Min ₹<?= number_format($budgetMin) ?>
          <a href="?<?= bt_qs(['budget_min'=>'','page'=>1]) ?>" class="bt-pill-x" aria-label="Clear min budget">×</a>
        </span>
        <?php endif; ?>
        <?php if ($budgetMax): ?>
        <span class="bt-pill">Max ₹<?= number_format($budgetMax) ?>
          <a href="?<?= bt_qs(['budget_max'=>'','page'=>1]) ?>" class="bt-pill-x" aria-label="Clear max budget">×</a>
        </span>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Results meta -->
      <div class="bt-results">
        <p class="bt-results-count">
          Showing <strong><?= $totalCount ?></strong> tender<?= $totalCount !== 1 ? 's' : '' ?>
          <?php if ($hasFilters): ?> · <a href="browse_tenders.php">clear filters</a><?php endif; ?>
        </p>
        <?php if ($totalCount > 0): ?>
        <span class="bt-results-note">
          <i data-lucide="shield-check"></i>
          Client identities hidden until deal confirmed
        </span>
        <?php endif; ?>
      </div>

      <!-- ── Tenders ──────────────────────────────────────── -->
      <?php if ($totalCount === 0): ?>

        <div class="bt-empty">
          <div class="bt-empty-ico"><i data-lucide="search-x"></i></div>
          <div class="bt-empty-title">No Tenders Found</div>
          <p class="bt-empty-desc">No live tenders match your current filters. Try broadening your search or check back soon — new tenders are posted daily.</p>
          <a href="browse_tenders.php" class="t2-btn-bid">
            <i data-lucide="refresh-ccw" style="width:14px;height:14px"></i> Clear All Filters
          </a>
        </div>

      <?php else: ?>

        <div class="bt-list">
          <?php foreach ($pageSlice as $t):
            $days     = daysUntilDeadline($t['deadline']);
            $urgClass = getDeadlineUrgencyClass($t['deadline']);
            $urgIcon  = $days <= 3 ? 'flame' : ($days <= 7 ? 'timer' : 'clock');
            $urgLabel = getDeadlineStatus($t['deadline']);
            $tt       = $t['tender_type'] ?? 'permanent';
            $deadlineVal = $t['deadline_datetime'] ?? $t['deadline'];
            $isFixedBudget = (float)$t['value_min'] === (float)$t['value_max'];
          ?>
          <article class="t2 <?= $t['is_high_ticket'] ? 'ht' : '' ?>"
                   onclick="if(!event.target.closest('a,button,form'))location.href='tender_detail.php?id=<?= $t['id'] ?>'">

            <!-- Head -->
            <header class="t2-head">
              <div class="t2-head-left">
                <span class="t2-id-label">Tender No:</span>
                <a href="tender_detail.php?id=<?= $t['id'] ?>" class="t2-id" onclick="event.stopPropagation()"><?= e(strtoupper($t['public_id'] ?? ('ID-' . $t['id']))) ?></a>
                <?php if ($t['is_high_ticket']): ?>
                <span class="t2-ht-pill"><i data-lucide="crown"></i> High-Ticket</span>
                <?php endif; ?>
              </div>
              <div class="t2-head-right">
                <a href="tender_detail.php?id=<?= $t['id'] ?>" class="t2-view" onclick="event.stopPropagation()">View Details →</a>
                <span class="t2-status <?= $t['my_bid_id'] ? 'is-bid' : ((($t['my_bid_status'] ?? '')==='withdrawn') ? 'is-wd' : '') ?>">
                  Status:
                  <?php
                    if ($t['my_bid_id']) echo '<strong>Bid Submitted</strong>';
                    elseif (($t['my_bid_status'] ?? '') === 'withdrawn') echo '<strong>Previously Withdrawn</strong>';
                    else echo '<strong>Not Participated</strong>';
                  ?>
                </span>
              </div>
            </header>

            <!-- Body grid -->
            <div class="t2-body">

              <div class="t2-col">
                <div class="t2-col-label">Items / Service</div>
                <a href="tender_detail.php?id=<?= $t['id'] ?>" class="t2-title" onclick="event.stopPropagation()"><?= e($t['title']) ?></a>
                <div class="t2-meta">
                  <span class="t2-meta-row"><strong>Service:</strong> <?= e($t['security_type']) ?></span>
                  <span class="t2-meta-row"><strong>Quantity:</strong> <?= (int)$t['num_guards'] ?> Guard<?= $t['num_guards'] > 1 ? 's' : '' ?></span>
                </div>
              </div>

              <div class="t2-col">
                <div class="t2-col-label">Location &amp; Engagement</div>
                <div class="t2-loc">
                  <i data-lucide="map-pin"></i>
                  <?= e($t['city']) ?><?= $t['state'] ? ', ' . e($t['state']) : '' ?><?= !empty($t['pincode']) ? ' - ' . e($t['pincode']) : '' ?>
                </div>
                <div class="t2-meta">
                  <span class="t2-meta-row"><strong>Type:</strong> <span class="t2-engage <?= e($tt) ?>"><?= ucfirst((string)$tt) ?></span></span>
                  <span class="t2-meta-row"><strong>Shift:</strong> <?= ucfirst((string)$t['shift_type']) ?></span>
                  <span class="t2-meta-row"><strong>Duration:</strong> <?= (int)$t['duration_months'] > 0 ? ((int)$t['duration_months'] . ' month' . ($t['duration_months'] > 1 ? 's' : '')) : 'Open-ended' ?></span>
                </div>
              </div>

              <div class="t2-col">
                <div class="t2-col-label">Bid Window</div>
                <div class="t2-meta">
                  <span class="t2-meta-row"><strong>Posted:</strong> <?= date('d M Y', strtotime($t['created_at'])) ?></span>
                  <span class="t2-meta-row"><strong>Deadline:</strong> <?= date('d M Y', strtotime($t['deadline'])) ?></span>
                  <span class="t2-days <?= e($urgClass) ?>">
                    <i data-lucide="<?= e($urgIcon) ?>"></i> <?= e($urgLabel) ?>
                  </span>
                </div>
                <div class="t2-bidcount">
                  <i data-lucide="gavel"></i>
                  <strong><?= (int)$t['bid_count'] ?></strong> bid<?= $t['bid_count'] !== 1 ? 's' : '' ?> received
                </div>
              </div>

            </div>

            <!-- Foot -->
            <footer class="t2-foot">
              <div>
                <div class="t2-budget">
                  <?= formatBudgetRange($t['value_min'], $t['value_max']) ?>
                </div>
                <div class="t2-budget-sub">Per month · <strong><?= (int)$t['duration_months'] > 0 ? ((int)$t['duration_months'] . 'mo contract') : 'open-ended' ?></strong></div>
              </div>

              <div class="t2-cta">
                <?php if ($t['my_bid_id']): ?>
                  <span class="t2-bid-done"><i data-lucide="check-circle-2" style="width:13px;height:13px"></i> Bid Submitted</span>
                  <?php if (isTenderActive($deadlineVal)): ?>
                  <a href="submit_bid.php?tender_id=<?= $t['id'] ?>&edit=1" class="t2-btn-edit">
                    <i data-lucide="pencil" style="width:12px;height:12px"></i> Edit Bid
                  </a>
                  <?php endif; ?>
                <?php elseif (!checkBidLimit($uid)): ?>
                  <span class="t2-limit"><i data-lucide="ban" style="width:13px;height:13px"></i> Limit reached</span>
                  <a href="<?= APP_URL ?>/upgrade.php" class="t2-btn-unlock" title="Buy a single bid credit for ₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?>">
                    <i data-lucide="key" style="width:12px;height:12px"></i> Unlock ₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?>
                  </a>
                  <a href="<?= APP_URL ?>/upgrade.php" class="t2-btn-bid" title="Go Premium — unlimited bids">
                    <i data-lucide="crown" style="width:13px;height:13px"></i> Upgrade
                  </a>
                <?php elseif (isTenderExpired($deadlineVal)): ?>
                  <span class="t2-expired"><i data-lucide="clock" style="width:13px;height:13px"></i> Deadline Passed</span>
                <?php else: ?>
                  <a href="submit_bid.php?tender_id=<?= $t['id'] ?>" class="t2-btn-bid">
                    <i data-lucide="gavel" style="width:13px;height:13px"></i> Submit Bid
                  </a>
                <?php endif; ?>
              </div>
            </footer>

          </article>
          <?php endforeach; ?>
        </div>

        <!-- ── Pagination ─────────────────────────────────── -->
        <?php if ($totalPages > 1):
          $end = min($startIdx + $pageSize, $totalCount);
          /* Build page numbers with smart ellipsis (max 7 slots) */
          $pages = [];
          if ($totalPages <= 7) {
            for ($p = 1; $p <= $totalPages; $p++) $pages[] = $p;
          } else {
            $pages[] = 1;
            if ($page > 3) $pages[] = '…';
            for ($p = max(2, $page-1); $p <= min($totalPages-1, $page+1); $p++) $pages[] = $p;
            if ($page < $totalPages-2) $pages[] = '…';
            $pages[] = $totalPages;
          }
        ?>
        <nav class="bt-pgn" aria-label="Pagination">
          <div class="bt-pgn-info">Showing <strong><?= $startIdx + 1 ?>–<?= $end ?></strong> of <strong><?= $totalCount ?></strong> · Page <strong><?= $page ?></strong> of <strong><?= $totalPages ?></strong></div>
          <div class="bt-pgn-nav">
            <a href="?<?= bt_qs(['page'=>$page-1]) ?>" class="bt-pgn-btn <?= $page <= 1 ? 'is-disabled' : '' ?>" <?= $page <= 1 ? 'aria-disabled="true"' : '' ?>>
              <i data-lucide="chevron-left"></i> Prev
            </a>
            <?php foreach ($pages as $p): ?>
              <?php if ($p === '…'): ?>
                <span class="bt-pgn-ellipsis">…</span>
              <?php else: ?>
                <a href="?<?= bt_qs(['page'=>$p]) ?>" class="bt-pgn-num <?= $p === $page ? 'is-active' : '' ?>"><?= $p ?></a>
              <?php endif; ?>
            <?php endforeach; ?>
            <a href="?<?= bt_qs(['page'=>$page+1]) ?>" class="bt-pgn-btn <?= $page >= $totalPages ? 'is-disabled' : '' ?>" <?= $page >= $totalPages ? 'aria-disabled="true"' : '' ?>>
              Next <i data-lucide="chevron-right"></i>
            </a>
          </div>
        </nav>
        <?php endif; ?>

      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
/* ── Dual-handle budget range slider ───────────────────────── */
(function(){
  const min  = document.getElementById('btRangeMin');
  const max  = document.getElementById('btRangeMax');
  const fill = document.getElementById('btRangeFill');
  const live = document.getElementById('btBudgetLive');
  if (!min || !max) return;

  const MIN_GAP = 50000;
  const LIMIT   = parseInt(max.max, 10);

  function fmtINR(n){
    n = +n;
    if (n >= 10000000) return '₹' + (n/10000000).toFixed(n % 10000000 ? 1 : 0) + 'Cr';
    if (n >= 100000)   return '₹' + (n/100000).toFixed(n % 100000 ? 1 : 0) + 'L';
    if (n >= 1000)     return '₹' + (n/1000).toFixed(0) + 'K';
    return '₹' + n;
  }

  function render(e){
    let a = +min.value, b = +max.value;
    if (b - a < MIN_GAP) {
      if (e && e.target === min) a = Math.max(0, b - MIN_GAP);
      else b = Math.min(LIMIT, a + MIN_GAP);
      min.value = a; max.value = b;
    }
    const aPct = (a / LIMIT) * 100;
    const bPct = (b / LIMIT) * 100;
    fill.style.left  = aPct + '%';
    fill.style.right = (100 - bPct) + '%';
    live.textContent = (a === 0 && b === LIMIT)
      ? 'Any'
      : fmtINR(a) + ' – ' + fmtINR(b) + (b === LIMIT ? '+' : '');
  }

  min.addEventListener('input', render);
  max.addEventListener('input', render);
  render();
})();
</script>
</body>
</html>
