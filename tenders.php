<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';

$db       = getDB();
$loggedIn = isLoggedIn();
$role     = $loggedIn ? (currentUser()['role'] ?? '') : '';

/* ── Filters ───────────────────────────────────────────── */
$q           = trim((string)($_GET['q']        ?? ''));
$filterCity  = trim((string)($_GET['city']     ?? ''));
$filterType  = trim((string)($_GET['type']     ?? ''));
$filterTier  = trim((string)($_GET['tier']     ?? ''));   // high | normal
$filterTtype = trim((string)($_GET['ttype']    ?? ''));   // permanent | temporary
$filterShift = trim((string)($_GET['shift']    ?? ''));   // day | night | 24x7 | custom
$sort        = $_GET['sort'] ?? 'newest';                 // newest | deadline | budget_high | budget_low
$tab         = $_GET['tab'] ?? 'active';

$where  = ["t.status = 'live'"];
if ($tab === 'active') {
    $where[] = "t.deadline >= CURRENT_DATE";
}
$params = [];

if ($q) {
    $where[] = "(t.title LIKE ? OR t.security_type LIKE ? OR t.city LIKE ? OR t.state LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($filterCity) { $where[] = "t.city LIKE ?"; $params[] = "%$filterCity%"; }
if ($filterType) { $where[] = "t.security_type = ?"; $params[] = $filterType; }
if ($filterTier === 'high')   { $where[] = "t.is_high_ticket = 1"; }
if ($filterTier === 'normal') { $where[] = "t.is_high_ticket = 0"; }
if ($filterTtype === 'permanent' || $filterTtype === 'temporary') { $where[] = "t.tender_type = ?"; $params[] = $filterTtype; }
if ($filterShift && in_array($filterShift, ['day','night','24x7','custom'], true)) {
    $where[] = "t.shift_type = ?"; $params[] = $filterShift;
}

$orderBy = match ($sort) {
    'deadline'    => 't.deadline ASC',
    'budget_high' => 't.value_max DESC',
    'budget_low'  => 't.value_min ASC',
    default       => '(t.is_high_ticket = 1) DESC, t.created_at DESC',
};

$whereStr = implode(' AND ', $where);
$stmt = $db->prepare(
    "SELECT t.id, t.public_id, t.title, t.security_type, t.tender_type, t.city, t.state, t.pincode, t.num_guards,
            t.shift_type, t.duty_type, t.value_min, t.value_max,
            t.deadline, t.duration_months, t.is_high_ticket, t.created_at,
            (SELECT COUNT(*) FROM bids WHERE tender_id = t.id) AS bid_count
     FROM tenders t
     WHERE $whereStr
     ORDER BY $orderBy
     LIMIT 60"
);
$stmt->execute($params);
$tenders = $stmt->fetchAll();

$totalLive = (int)$db->query("SELECT COUNT(*) FROM tenders WHERE status = 'live' AND deadline >= CURDATE()")->fetchColumn();

/* ── Options for filters ───────────────────────────────── */
$cityOpts = $db->query("SELECT DISTINCT city FROM tenders WHERE status='live' AND city != '' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
$typeOpts = $db->query("SELECT DISTINCT security_type FROM tenders WHERE status='live' AND security_type != '' ORDER BY security_type")->fetchAll(PDO::FETCH_COLUMN);

$anyFilterActive = $q || $filterCity || $filterType || $filterTier || $filterTtype || $filterShift || $sort !== 'newest' || $tab !== 'active';

$pageTitle = 'Live Tenders — GooseDock';
$pageDesc  = 'Browse live security tenders across India. PSARA-verified agencies compete on quality and price.';
$activeNav = 'tenders';

$extraCss = <<<CSS
.container { max-width:1160px; margin:0 auto; padding:0 28px; }

.tnd-hero {
  position:relative; text-align:center;
  padding:28px 28px 24px;
  background:
    radial-gradient(circle at 15% 25%, rgba(192,101,74,.1), transparent 45%),
    radial-gradient(circle at 85% 75%, rgba(44,106,84,.08), transparent 50%);
  border-bottom:1px solid rgba(26,20,20,.1);
}
.tnd-hero::after {
  content:''; position:absolute; bottom:-1px; left:50%; transform:translateX(-50%);
  width:80px; height:3px; background:#c0654a; box-shadow:0 0 10px rgba(192,101,74,.4);
}
.tnd-eyebrow {
  display:inline-flex; align-items:center; gap:10px;
  padding:9px 22px 9px 16px;
  background:rgba(255,250,240,.75); border:1px solid #c0654a;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.68rem; font-weight:800; letter-spacing:2.4px; text-transform:uppercase;
  color:#2c6a54; margin-bottom:22px;
  position:relative; overflow:hidden;
  box-shadow:0 8px 22px rgba(192,101,74,.2),inset 0 1px 0 rgba(255,255,255,.7),inset 0 -1px 0 rgba(192,101,74,.2);
}
.tnd-eyebrow::before {
  content:''; position:absolute; top:0; bottom:0; left:-40%; width:35%;
  background:rgba(255,255,255,.55); transform:skewX(-22deg);
  animation:tndShine 5s ease-in-out infinite;
}
@keyframes tndShine { 0%,45%{left:-40%} 70%,100%{left:140%} }
.tnd-eyebrow i, .tnd-eyebrow svg { color:#c0654a; filter:drop-shadow(0 1px 2px rgba(192,101,74,.5)); position:relative; z-index:1; }
.tnd-hero h1 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:clamp(1.4rem,2.8vw,2rem); font-weight:900;
  color:#1a1414; margin:0 auto 8px;
  max-width:780px; line-height:1.1; letter-spacing:-.8px;
}
.tnd-hero h1 em { color:#c0654a; font-style:italic; text-shadow:0 2px 12px rgba(192,101,74,.25); }
.tnd-hero > .container > p {
  font-family:'Inter',sans-serif;
  font-size:.82rem; color:#6b6b6b;
  max-width:560px; margin:0 auto 12px; line-height:1.5;
}
.tnd-eyebrow { margin-bottom:12px !important; padding:6px 14px 6px 12px !important; font-size:.58rem !important; letter-spacing:1.8px !important; }
.tnd-hero-stats { display:inline-flex; gap:10px; flex-wrap:wrap; justify-content:center; }
.tnd-stat {
  display:inline-flex; align-items:center; gap:8px;
  padding:9px 16px; background:linear-gradient(180deg,#fffbf2,#fff);
  border:1px solid rgba(26,20,20,.12); border-left:3px solid #2c6a54;
  font-family:'Inter',sans-serif;
  font-size:.82rem; color:#1a1414; font-weight:500;
  box-shadow:0 4px 12px rgba(44,106,84,.08),inset 0 1px 0 rgba(255,255,255,.6);
}
.tnd-stat strong {
  font-family:'Plus Jakarta Sans',sans-serif; color:#2c6a54;
  font-size:.95rem; font-weight:800;
}
.tnd-stat i { color:#c0654a; }

/* ── Filter + search bar (single-row, compact) ── */
.tnd-list-section > .container { padding-top:20px; padding-bottom:8px; }
.tnd-filters {
  display:flex; align-items:stretch; gap:6px;
  background:#fff; padding:6px;
  border:1px solid rgba(0,0,0,.08); border-left:3px solid #c0654a;
  box-shadow:0 6px 18px rgba(44,106,84,.06);
  margin-bottom:12px; flex-wrap:nowrap;
}
@media(max-width:820px){
  .tnd-filters{flex-wrap:wrap;padding:8px;gap:8px}
  .tnd-filters .tnd-search{flex:1 1 100%;height:44px}
  .tnd-filters select{flex:1 1 calc(50% - 4px);height:42px;font-size:.86rem;min-width:0}
  .tnd-search-btn{flex:1 1 100%;height:42px;width:100%;justify-content:center;font-size:.85rem}
  .tnd-search input{font-size:1rem}
}
@media(max-width:480px){
  .tnd-filters select{flex:1 1 100%}
}

/* Tender Type pill — Permanent/Temporary */
.tnd-tag-type{font-weight:700 !important}
.tnd-tag-type.permanent{background:rgba(44,106,84,.1) !important;border-color:rgba(44,106,84,.3) !important;color:#2c6a54 !important}
.tnd-tag-type.temporary{background:rgba(192,101,74,.1) !important;border-color:rgba(192,101,74,.35) !important;color:#c0654a !important}
.tnd-search {
  display:flex; align-items:center; gap:8px;
  padding:0 10px; background:#FAF9F5; border:1px solid transparent;
  height:40px; flex:2 1 180px; min-width:0;
  transition:all .18s;
}
.tnd-search input{ flex:1; height:100%; border:none; background:transparent; outline:none; font-family:'Inter',sans-serif; font-size:.84rem; color:#1a1414; min-width:0; }
.tnd-filters select {
  height:40px; padding:0 26px 0 10px;
  background:#FAF9F5 url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230d5944' stroke-width='2.4'><polyline points='6 9 12 15 18 9'/></svg>") no-repeat right 8px center/10px;
  border:1px solid transparent; font-family:'Inter',sans-serif; font-size:.8rem; font-weight:500; color:#1a1414;
  appearance:none; cursor:pointer; outline:none;
  min-width:0;
  transition:all .18s;
  text-overflow:ellipsis;
}
.tnd-filters select[name="city"] { flex:0 0 130px; }
.tnd-filters select[name="type"] { flex:1 1 200px; max-width:240px; }
.tnd-filters select[name="sort"] { flex:0 0 120px; }
.tnd-filters select:hover, .tnd-search:hover { background:#fff; border-color:rgba(44,106,84,.2); }
.tnd-filters select:focus, .tnd-search:focus-within { background:#fff; border-color:#2c6a54; box-shadow:0 0 0 2px rgba(44,106,84,.12); }
.tnd-search-btn {
  width:40px; height:40px; padding:0;
  color:#FAF9F5;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
  border:1px solid #2c6a54;
  border-radius:10px;
  cursor:pointer; display:inline-flex; align-items:center; justify-content:center;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  transition:all .25s cubic-bezier(.4,0,.2,1); flex-shrink:0;
}
.tnd-search-btn:hover { color:#FAF9F5; box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18); transform:translateY(-1px); }
.tnd-search-btn i { font-size:.95rem; }

.tnd-pills { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
.tnd-pill {
  display:inline-flex; align-items:center; gap:6px;
  padding:7px 14px; background:#fff; border:1px solid rgba(0,0,0,.12);
  color:rgba(26,20,20,.72); font-family:'Inter',sans-serif; font-size:.78rem; font-weight:600;
  text-decoration:none; transition:all .18s;
}
.tnd-pill:hover { background:rgba(192,101,74,.06); border-color:#c0654a; color:#c0654a; }
.tnd-pill.active { color:#FAF9F5; background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%); border:1px solid #2c6a54; border-radius:10px; box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15); text-shadow:0 1px 2px rgba(0,0,0,.35); font-weight:800; }
.tnd-pill.coral.active { background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%); border:1px solid #c0654a; box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15); }
.tnd-pill.clear { margin-left:auto; color:#dc2626; border-color:rgba(220,38,38,.3); background:rgba(220,38,38,.04); }
.tnd-pill.clear:hover { background:#dc2626; color:#fff; border-color:#dc2626; }
.tnd-pill i { font-size:.72rem; }

.tnd-result-bar {
  font-family:'Inter',sans-serif; font-size:.82rem; color:rgba(26,20,20,.55);
  padding:6px 2px 14px; border-bottom:1px dashed rgba(0,0,0,.08); margin-bottom:16px;
}
.tnd-result-bar strong { color:#2c6a54; font-family:'Plus Jakarta Sans',sans-serif; font-weight:800; }

/* List */
.tnd-list-section { padding:56px 28px; }
.tnd-grid { display:flex; flex-direction:column; gap:16px; max-width:1160px; margin:0 auto; }

/* ── Tender Card — clean editorial layout ───────────────────── */
.tnd-card {
  position:relative;
  background:#fff;
  border:1px solid rgba(26,20,20,.08);
  border-left:3px solid #2c6a54;
  overflow:hidden;
  transition:all .28s cubic-bezier(.4,0,.2,1);
  box-shadow:0 4px 14px rgba(44,106,84,.06), 0 1px 2px rgba(0,0,0,.03);
  display:flex; flex-direction:column;
  min-height:260px;
}
.tnd-card > * { position:relative; z-index:1; }
.tnd-card:hover {
  transform:translateY(-3px);
  border-left-color:#c0654a;
  box-shadow:0 14px 28px rgba(44,106,84,.14), 0 4px 8px rgba(0,0,0,.06);
}
.tnd-card.ht { border-left-color:#c0654a; }
/* HIGH-TICKET ribbon — top-right corner, only on HT cards */
.tnd-card.ht::before {
  content:''; display:none; position:absolute; top:14px; left:-3px;
  background:linear-gradient(90deg,#c0654a,#c0654a);
  color:#fff;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.55rem; font-weight:800; letter-spacing:1.2px;
  padding:3px 8px 3px 10px;
  z-index:3;
  box-shadow:0 2px 6px rgba(192,101,74,.4);
}
.tnd-card.ht::after { display:none; }

/* Body — clean spacing */
.tnd-card-body { padding:18px 20px 14px; flex:1; display:flex; flex-direction:column; }

/* HEAD: icon + title block */
.tnd-card-head {
  display:flex; align-items:flex-start; gap:14px;
  margin-bottom:14px;
  padding-right:80px;  /* leave room for top-right urgency badge */
}
.tnd-card-icon {
  width:44px; height:44px; border-radius:50%; flex-shrink:0;
  background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%);
  color:#fffbf2;
  display:flex; align-items:center; justify-content:center;
  border:1px solid rgba(44,106,84,.4);
  box-shadow:
    0 10px 22px rgba(44,106,84,.5),
    0 3px 8px rgba(0,0,0,.1),
    inset 0 3px 5px rgba(255,255,255,.45),
    inset 0 -3px 5px rgba(44,106,84,.35),
    inset 2px 2px 4px rgba(255,255,255,.25);
  transform:perspective(260px) rotateX(10deg) rotateY(-10deg);
  transition:transform .35s cubic-bezier(.4,0,.2,1);
}
.tnd-card.ht .tnd-card-icon {
  background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%);
  border:1px solid rgba(192,101,74,.4);
  box-shadow:
    0 10px 22px rgba(192,101,74,.5),
    0 3px 8px rgba(0,0,0,.1),
    inset 0 3px 5px rgba(255,255,255,.5),
    inset 0 -3px 5px rgba(192,101,74,.35),
    inset 2px 2px 4px rgba(255,255,255,.3);
}
.tnd-card:hover .tnd-card-icon { transform:perspective(260px) rotateX(0) rotateY(0) scale(1.06); }
.tnd-card-icon i { font-size:1.15rem; filter:drop-shadow(0 2px 3px rgba(0,0,0,.25)); }

/* Eyebrow row: TYPE LABEL · GDTEN ID — tiny, calm, single line */
.tnd-type-eyebrow {
  display:flex; align-items:center; gap:8px; flex-wrap:wrap;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem; font-weight:800;
  color:#c0654a;
  letter-spacing:1.2px; text-transform:uppercase;
  line-height:1; margin-bottom:6px;
}
.tnd-pid {
  display:inline-flex; align-items:center;
  padding:2px 8px;
  background:transparent;
  border:1px solid rgba(44,106,84,.2);
  color:#2c6a54;
  font-family:'Inter',monospace;
  font-size:.6rem; font-weight:700;
  letter-spacing:.3px;
  text-transform:uppercase;
  transition:all .2s;
}
.tnd-card:hover .tnd-pid {
  background:#2c6a54;
  color:#fffbf2;
  border-color:#2c6a54;
}

/* HERO TITLE — biggest text on the card */
.tnd-title {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.05rem; font-weight:800; color:#1a1414;
  line-height:1.3; letter-spacing:-.3px;
  display:-webkit-box;
  -webkit-line-clamp:2; -webkit-box-orient:vertical;
  overflow:hidden;
}

/* Tag chips — uniform, subtle, clear */
.tnd-meta {
  display:flex; flex-wrap:wrap; gap:6px; margin-bottom:0;
  margin-top:auto;  /* push tags + footer to bottom of body */
}
.tnd-tag {
  display:inline-flex; align-items:center; gap:5px;
  padding:5px 10px;
  background:#FAF9F5;
  border:1px solid rgba(44,106,84,.12);
  border-radius:999px;
  font-family:'Inter',sans-serif;
  font-size:.7rem; color:#3d2e26; font-weight:600;
  white-space:nowrap;
  transition:all .15s;
}
.tnd-tag::before { display:none; }  /* remove the coral dot */
.tnd-tag i { color:#2c6a54; font-size:.7rem; }
.tnd-tag-type.permanent {
  background:rgba(44,106,84,.08);
  border-color:rgba(44,106,84,.3);
  color:#2c6a54;
}
.tnd-tag-type.temporary {
  background:rgba(192,101,74,.08);
  border-color:rgba(192,101,74,.3);
  color:#c0654a;
}
.tnd-tag-type.permanent i,
.tnd-tag-type.temporary i { color:inherit; }

/* Days-left urgency badge — top-right corner */
.tnd-urgency {
  display:inline-flex; align-items:center; gap:5px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem; font-weight:800; letter-spacing:.5px;
  padding:5px 11px; border-radius:999px; border:1px solid;
}
.tnd-urgency.hot  { background:rgba(220,38,38,.1);  color:#dc2626; border-color:rgba(220,38,38,.3); }
.tnd-urgency.warm { background:rgba(192,101,74,.1); color:#c0654a; border-color:rgba(192,101,74,.3); }
.tnd-urgency.cool { background:rgba(5,150,105,.1);  color:#059669; border-color:rgba(5,150,105,.3); }
.tnd-urgency-corner {
  position:absolute; top:16px; right:16px;
  z-index:4;
  background:#fff !important;
  box-shadow:0 3px 8px rgba(0,0,0,.06), 0 1px 2px rgba(0,0,0,.04);
}

/* Footer: budget + Bid Now */
/* ══════ GeM-style horizontal layout ══════ */
.tnd-topbar{
  display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap;
  gap:14px;
  padding:12px 22px;
  background:rgba(44,106,84,.05);
  border-bottom:1px solid rgba(44,106,84,.12);
}
.tnd-topbar-left{display:flex;align-items:center;gap:10px;flex-wrap:wrap;min-width:0}
.tnd-topbar-right{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.tnd-id-label{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
  color:rgba(26,20,20,.5);
}
.tnd-id-val{
  font-family:'Inter',monospace;
  font-size:.78rem;font-weight:800;
  color:#2c6a54;letter-spacing:.4px;
  text-decoration:none;
}
.tnd-id-val:hover{color:#c0654a;text-decoration:underline}
.tnd-ht-pill{
  display:inline-flex;align-items:center;gap:5px;
  padding:4px 11px;
  background:#c0654a;
  color:#fff;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.56rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;
  border-radius:0;
  box-shadow:none;
}
.tnd-ht-pill i{font-size:.6rem}
.tnd-corrigendum{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.7rem;font-weight:700;
  color:#2c6a54;text-decoration:none;
  border-bottom:1px dashed rgba(44,106,84,.4);
  padding-bottom:1px;
  transition:all .2s;
}
.tnd-corrigendum:hover{color:#c0654a;border-bottom-color:#c0654a;border-bottom-style:solid}
.tnd-participation{
  font-family:'Inter',sans-serif;
  font-size:.74rem;color:rgba(26,20,20,.6);
}
.tnd-participation strong{color:#2c6a54;font-weight:800}

/* 3-column grid */
.tnd-grid-row{
  display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:24px;
  padding:18px 22px;
}
@media(max-width:900px){.tnd-grid-row{grid-template-columns:1fr 1fr;gap:18px}}
@media(max-width:640px){.tnd-grid-row{grid-template-columns:1fr;gap:16px;padding:14px 18px}}
.tnd-col{display:flex;flex-direction:column;gap:8px;min-width:0;
         padding-left:14px;border-left:2px solid rgba(44,106,84,.12);}
.tnd-col:first-child{border-left-color:#c0654a}
.tnd-col-head{display:flex;gap:10px;align-items:flex-start}
.tnd-col-icon{
  width:36px;height:36px;flex-shrink:0;
  display:inline-flex;align-items:center;justify-content:center;
  background:linear-gradient(135deg,#2c6a54,#2c6a54);
  color:#fffbf2;
  border-radius:10px;
  border:1px solid rgba(0,0,0,.06);
  box-shadow:0 4px 10px rgba(44,106,84,.28),inset 0 1px 0 rgba(255,255,255,.22);
}
.tnd-card.ht .tnd-col-icon{
  background:linear-gradient(135deg,#c0654a,#c0654a);
  box-shadow:0 4px 10px rgba(192,101,74,.32),inset 0 1px 0 rgba(255,255,255,.22);
}
.tnd-col-icon i{font-size:1rem;filter:drop-shadow(0 1px 2px rgba(0,0,0,.3))}
.tnd-col-label{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
  color:rgba(26,20,20,.5);
  line-height:1;margin-bottom:2px;
}
.tnd-card.ht .tnd-col:first-child .tnd-col-label{color:#c0654a}
.tnd-col-val{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.92rem;font-weight:700;color:#1a1414;
  line-height:1.3;letter-spacing:-.2px;
}
.tnd-col-val.tnd-loc{display:inline-flex;align-items:center;gap:5px}
.tnd-col-meta{display:flex;flex-direction:column;gap:6px}
.tnd-meta-row{
  display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;
  font-family:'Inter',sans-serif;
  font-size:.78rem;color:#1a1414;font-weight:600;
}
.tnd-meta-row strong{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
  color:rgba(26,20,20,.5);
}
.tnd-engage-pill{
  display:inline-flex;align-items:center;
  padding:2px 8px;border-radius:999px;
  font-size:.62rem;font-weight:800;letter-spacing:.4px;
  border:1px solid;
}
.tnd-engage-pill.permanent{background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.3);color:#2c6a54}
.tnd-engage-pill.temporary{background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.4);color:#c0654a}
.tnd-days-pill{
  display:inline-flex;align-items:center;gap:5px;align-self:flex-start;
  padding:4px 10px;border-radius:999px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem;font-weight:800;letter-spacing:.5px;
  border:1px solid;
  box-shadow:inset 0 1px 0 rgba(255,255,255,.6);
}
.tnd-days-pill.hot{background:rgba(220,38,38,.1);color:#dc2626;border-color:rgba(220,38,38,.3)}
.tnd-days-pill.warm{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.3)}
.tnd-days-pill.cool{background:rgba(5,150,105,.1);color:#059669;border-color:rgba(5,150,105,.3)}
.tnd-bidcount{
  display:inline-flex;align-items:center;gap:5px;
  margin-top:4px;
  font-family:'Inter',sans-serif;
  font-size:.74rem;color:rgba(26,20,20,.65);font-weight:600;
}
.tnd-bidcount strong{color:#2c6a54;font-weight:800}

/* Title — used inside col-head */
.tnd-card .tnd-title{
  display:-webkit-box;
  -webkit-line-clamp:2;-webkit-box-orient:vertical;
  overflow:hidden;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1rem;font-weight:800;color:#1a1414;
  line-height:1.3;letter-spacing:-.3px;
  text-decoration:none;
  margin-top:2px;
}
.tnd-card .tnd-title:hover{color:#2c6a54}

/* Hide the legacy stacked-layout classes the new markup no longer uses */
.tnd-card-body,.tnd-card-head,.tnd-card-icon,.tnd-type-eyebrow,.tnd-pid,.tnd-meta:not(.tnd-meta-row),.tnd-tag,.tnd-urgency-corner{display:none !important}

.tnd-card-foot {
  display:flex; justify-content:space-between; align-items:center;
  gap:12px; padding:14px 20px;
  background:rgba(44,106,84,.04);
  border-top:1px solid rgba(44,106,84,.1);
}
.tnd-budget {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.05rem; font-weight:800; color:#2c6a54;
  line-height:1.1; letter-spacing:-.4px;
  flex:1; min-width:0;
}
.tnd-budget small {
  font-family:'Inter',sans-serif;
  font-size:.6rem; color:#6b6b6b; font-weight:600;
  display:block; margin-top:4px; text-transform:uppercase; letter-spacing:.6px;
}
.tnd-bid-btn {
  display:inline-flex; align-items:center; gap:6px;
  padding:9px 16px;
  color:#FAF9F5 !important;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.7rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase;
  border:1px solid #2c6a54;
  border-radius:10px;
  text-decoration:none; cursor:pointer;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  transition:all .25s cubic-bezier(.4,0,.2,1);
  flex-shrink:0;
}
.tnd-bid-btn:hover { color:#FAF9F5; transform:translateY(-1px); box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18); }

/* Login modal */
.tnd-modal-overlay {
  display:none; position:fixed; inset:0; z-index:9000;
  background:rgba(15,10,10,.78); backdrop-filter:blur(8px);
  align-items:center; justify-content:center; padding:16px;
}
.tnd-modal-overlay.open { display:flex; }
.tnd-modal {
  max-width:440px; width:100%;
  background:linear-gradient(180deg,#2c6a54,#2c6a54);
  border:1px solid rgba(192,101,74,.4); border-top:3px solid #c0654a;
  color:#FAF9F5; padding:32px 28px; text-align:center;
  box-shadow:0 28px 60px rgba(0,0,0,.5);
  position:relative; overflow:hidden;
}
.tnd-modal::before {
  content:''; position:absolute; inset:0;
  background:
    radial-gradient(circle at 15% 25%, rgba(192,101,74,.2), transparent 50%),
    none;
  pointer-events:none;
}
.tnd-modal > * { position:relative; z-index:1; }
.tnd-modal-icon {
  width:60px; height:60px; margin:0 auto 16px;
  border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#2c6a54 100%);
  color:#fffbf2; display:flex; align-items:center; justify-content:center;
  font-size:1.3rem; border:1px solid rgba(0,0,0,.1);
  box-shadow:0 12px 24px rgba(192,101,74,.5),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.08);
  transform:perspective(200px) rotateX(10deg) rotateY(-10deg);
}
.tnd-modal-eye {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem; font-weight:800; letter-spacing:2px;
  color:#c0654a; text-transform:uppercase;
  padding:4px 10px; background:rgba(192,101,74,.1);
  border:1px solid rgba(192,101,74,.35); display:inline-block; margin-bottom:10px;
}
.tnd-modal h3 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.4rem; font-weight:900; color:#fffbf2;
  margin:0 0 10px; letter-spacing:-.4px;
}
.tnd-modal h3 em { color:#c0654a; font-style:italic; }
.tnd-modal p {
  font-family:'Inter',sans-serif;
  font-size:.88rem; color:rgba(239,229,208,.78);
  line-height:1.6; margin:0 0 20px;
}
.tnd-modal-btns { display:flex; gap:10px; flex-wrap:wrap; justify-content:center; }
.tnd-modal-btn {
  display:inline-flex; align-items:center; gap:7px;
  padding:11px 20px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.72rem; font-weight:800; letter-spacing:1.2px; text-transform:uppercase;
  text-decoration:none; transition:all .25s cubic-bezier(.4,0,.2,1); border:1px solid;
  border-radius:10px;
}
.tnd-modal-btn.primary {
  color:#FAF9F5;
  background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);
  border:1px solid #c0654a;
  border-radius:10px;
  box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
}
.tnd-modal-btn.primary:hover { color:#FAF9F5; transform:translateY(-1px); box-shadow:0 10px 20px rgba(192,101,74,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.18); }
.tnd-modal-btn.ghost {
  background:transparent; color:#fffbf2;
  border-color:rgba(239,229,208,.35); border-bottom:2px solid rgba(192,101,74,.5);
}
.tnd-modal-btn.ghost:hover { background:rgba(192,101,74,.15); border-color:#c0654a; color:#c0654a; }
.tnd-modal-close {
  position:absolute; top:12px; right:12px;
  background:rgba(239,229,208,.08); border:1px solid rgba(239,229,208,.2);
  color:#FAF9F5; width:30px; height:30px;
  display:flex; align-items:center; justify-content:center;
  cursor:pointer; font-size:1rem; transition:all .2s;
}
.tnd-modal-close:hover { background:#dc2626; border-color:#dc2626; color:#fff; }

/* Empty state */
.tnd-empty {
  text-align:center; padding:60px 24px;
  background:linear-gradient(180deg,#fffbf2,#fff);
  border:1px dashed rgba(192,101,74,.4); border-left:3px solid #c0654a;
  max-width:720px; margin:0 auto;
}
.tnd-empty-icon {
  width:72px; height:72px; margin:0 auto 16px; border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#2c6a54 100%);
  color:#fffbf2; display:flex; align-items:center; justify-content:center; font-size:1.6rem;
  box-shadow:0 12px 24px rgba(192,101,74,.35),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.08);
}
.tnd-empty h3 { font-family:'Plus Jakarta Sans',sans-serif; font-weight:800; text-transform:uppercase; letter-spacing:1.4px; color:#1a1414; margin:0 0 8px; }
.tnd-empty p { font-family:'Inter',sans-serif; font-style:italic; color:#6b6b6b; margin:0; }
CSS;

require_once __DIR__ . '/includes/header.php';
?>
<script>document.body.classList.add("has-public-rails");</script>
<div class="gd-public-shell">
<?php
include __DIR__ . "/includes/public-left-rail.php";
include __DIR__ . "/includes/public-right-rail.php";
?>

<section class="tnd-hero">
  <div class="container">
    <span class="tnd-eyebrow"><i class="fa-solid fa-radio-tower"></i> <span style="position:relative;z-index:1;padding-right:14px;">Open for Bidding</span></span>
    <h1>Live <em>Security Tenders</em></h1>
    <p>Browse active security contracts across India. PSARA-verified agencies compete blind — best price wins.</p>
    <div class="tnd-hero-stats">
      <span class="tnd-stat"><i class="fa-solid fa-file-contract"></i> <strong><?= $totalLive ?></strong> live tenders</span>
    </div>
  </div>
</section>

<section class="tnd-list-section">
  <div class="container">

    <!-- ═══════ Filter + Search Bar ═══════ -->
    <form class="tnd-filters" method="GET">
      <div class="tnd-search">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        <input type="text" name="q" placeholder="Search tender title, service, location…" value="<?= e($q) ?>">
      </div>
      <select name="city">
        <option value="">All Cities</option>
        <?php foreach ($cityOpts as $c): ?>
          <option value="<?= e($c) ?>"<?= $filterCity === $c ? ' selected' : '' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="type">
        <option value="">All Security Types</option>
        <?php foreach ($typeOpts as $tp): ?>
          <option value="<?= e($tp) ?>"<?= $filterType === $tp ? ' selected' : '' ?>><?= e($tp) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="sort" title="Sort by">
        <option value="newest"      <?= $sort==='newest'      ? 'selected' : '' ?>>Newest</option>
        <option value="deadline"    <?= $sort==='deadline'    ? 'selected' : '' ?>>Closing Soon</option>
        <option value="budget_high" <?= $sort==='budget_high' ? 'selected' : '' ?>>Highest Budget</option>
        <option value="budget_low"  <?= $sort==='budget_low'  ? 'selected' : '' ?>>Lowest Budget</option>
      </select>
      <?php if ($filterShift): ?><input type="hidden" name="shift" value="<?= e($filterShift) ?>"><?php endif; ?>
      <button type="submit" class="tnd-search-btn" title="Apply filters">
        <i class="fa-solid fa-magnifying-glass"></i>
      </button>
    </form>

    <!-- Quick tier pills -->
    <div class="tnd-pills">
      <a href="<?= APP_URL ?>/tenders.php?tab=active" class="tnd-pill <?= $tab==='active' && !$filterTier && !$filterTtype ? 'active' : '' ?>">Open For Bidding</a>
      <a href="<?= APP_URL ?>/tenders.php?tab=all" class="tnd-pill <?= $tab==='all' && !$filterTier && !$filterTtype ? 'active' : '' ?>">All Tenders</a>
      <a href="<?= APP_URL ?>/tenders.php?ttype=permanent&tab=<?= $tab ?>" class="tnd-pill <?= $filterTtype==='permanent' ? 'active' : '' ?>"><i class="fa-solid fa-briefcase"></i> Permanent</a>
      <a href="<?= APP_URL ?>/tenders.php?ttype=temporary&tab=<?= $tab ?>" class="tnd-pill <?= $filterTtype==='temporary' ? 'active' : '' ?>"><i class="fa-solid fa-hourglass-half"></i> Temporary</a>
      <a href="<?= APP_URL ?>/tenders.php?tier=normal&tab=<?= $tab ?>" class="tnd-pill <?= $filterTier==='normal' ? 'active' : '' ?>">Standard</a>
      <a href="<?= APP_URL ?>/tenders.php?tier=high&tab=<?= $tab ?>" class="tnd-pill coral <?= $filterTier==='high' ? 'active' : '' ?>"><i class="fa-solid fa-star"></i> High-Ticket (₹10L+)</a>
      <?php if ($anyFilterActive): ?>
        <a href="<?= APP_URL ?>/tenders.php" class="tnd-pill clear">
          <i class="fa-solid fa-xmark"></i> Clear All
        </a>
      <?php endif; ?>
    </div>

    <div class="tnd-result-bar">
      <span><strong><?= count($tenders) ?></strong> result<?= count($tenders) !== 1 ? 's' : '' ?><?= $anyFilterActive ? ' · filters applied' : '' ?></span>
    </div>

  </div>

  <?php if (empty($tenders)): ?>
  <div class="container">
    <div class="tnd-empty">
      <div class="tnd-empty-icon"><i class="fa-solid fa-folder-open"></i></div>
      <h3>No tenders match your filters</h3>
      <p>Try clearing the search or picking a different city / type.</p>
      <?php if ($anyFilterActive): ?><a href="<?= APP_URL ?>/tenders.php" class="tnd-pill" style="margin-top:14px"><i class="fa-solid fa-rotate-left"></i> Clear filters</a><?php endif; ?>
    </div>
  </div>
  <?php else: ?>
  <div class="tnd-grid">
    <?php foreach ($tenders as $t):
      $days = daysUntilDeadline($t['deadline']);
      $urgClass = getDeadlineUrgencyClass($t['deadline']);
      $urgLabel = getDeadlineStatus($t['deadline']);
      $duty = !empty($t['duty_type']) ? ucfirst($t['duty_type']) : (!empty($t['shift_type']) ? ucfirst($t['shift_type']) : 'Day');
    ?>
    <?php
      $tndDetailUrl = !empty($t['public_id']) ? (APP_URL . '/profile/tender.php?id=' . urlencode($t['public_id'])) : '#';
      $ttype = strtolower($t['tender_type'] ?? 'permanent');
      $ttypeLbl = $ttype === 'temporary' ? 'Temporary' : 'Permanent';
    ?>
    <div class="tnd-card <?= $t['is_high_ticket'] ? 'ht' : '' ?>"
         onclick="if(!event.target.closest('a,button,form'))location.href='<?= htmlspecialchars($tndDetailUrl) ?>'"
         style="cursor:pointer;">

      <!-- ── Top bar: ID strip + meta ── -->
      <div class="tnd-topbar">
        <div class="tnd-topbar-left">
          <span class="tnd-id-label">TENDER NO:</span>
          <a href="<?= htmlspecialchars($tndDetailUrl) ?>" class="tnd-id-val" onclick="event.stopPropagation()"><?= htmlspecialchars(strtoupper($t['public_id'] ?? ('ID-' . $t['id'])), ENT_QUOTES) ?></a>
          <?php if ($t['is_high_ticket']): ?>
            <span class="tnd-ht-pill"><i class="fa-solid fa-crown"></i> High-Ticket</span>
          <?php endif; ?>
        </div>
        <div class="tnd-topbar-right">
          <a href="<?= htmlspecialchars($tndDetailUrl) ?>" class="tnd-corrigendum" onclick="event.stopPropagation()">View Details →</a>
          <span class="tnd-participation">
            Posted <strong><?= date('d M', strtotime($t['created_at'])) ?></strong>
          </span>
        </div>
      </div>

      <!-- ── 3-column data grid (GeM-style) ── -->
      <div class="tnd-grid-row">
        <!-- Col 1: Items -->
        <div class="tnd-col">
          <div class="tnd-col-head">
            <span class="tnd-col-icon"><i class="fa-solid fa-<?= $t['is_high_ticket'] ? 'crown' : 'shield-halved' ?>"></i></span>
            <div>
              <div class="tnd-col-label">Items / Service</div>
              <a href="<?= htmlspecialchars($tndDetailUrl) ?>" class="tnd-title" onclick="event.stopPropagation()"><?= htmlspecialchars($t['title'] ?? '', ENT_QUOTES) ?></a>
            </div>
          </div>
          <div class="tnd-col-meta">
            <span class="tnd-meta-row"><strong>Service:</strong> <?= htmlspecialchars($t['security_type'] ?? '—', ENT_QUOTES) ?></span>
            <span class="tnd-meta-row"><strong>Quantity:</strong> <?= (int)$t['num_guards'] ?> Guard<?= $t['num_guards'] > 1 ? 's' : '' ?></span>
          </div>
        </div>

        <!-- Col 2: Location & Engagement -->
        <div class="tnd-col">
          <div class="tnd-col-label">Location &amp; Engagement</div>
          <div class="tnd-col-val tnd-loc">
            <i class="fa-solid fa-location-dot" style="color:#c0654a;"></i>
            <?= htmlspecialchars($t['city'] ?? '', ENT_QUOTES) ?><?= $t['state'] ? ', ' . htmlspecialchars($t['state'], ENT_QUOTES) : '' ?><?= !empty($t['pincode']) ? ' - ' . htmlspecialchars($t['pincode'], ENT_QUOTES) : '' ?>
          </div>
          <div class="tnd-col-meta">
            <span class="tnd-meta-row"><strong>Type:</strong>
              <span class="tnd-engage-pill <?= $ttype ?>"><?= $ttypeLbl ?></span>
            </span>
            <span class="tnd-meta-row"><strong>Shift:</strong> <?= htmlspecialchars($duty, ENT_QUOTES) ?></span>
            <span class="tnd-meta-row"><strong>Duration:</strong> <?= (int)$t['duration_months'] ?> month<?= $t['duration_months'] > 1 ? 's' : '' ?></span>
          </div>
        </div>

        <!-- Col 3: Bid Window -->
        <div class="tnd-col">
          <div class="tnd-col-label">Bid Window</div>
          <div class="tnd-col-meta">
            <span class="tnd-meta-row"><strong>Posted:</strong> <?= date('d M Y', strtotime($t['created_at'])) ?></span>
            <span class="tnd-meta-row"><strong>Deadline:</strong> <?= date('d M Y', strtotime($t['deadline'])) ?></span>
            <span class="tnd-days-pill <?= $urgClass ?>"><i class="fa-regular fa-clock"></i> <?= $urgLabel ?></span>
          </div>
          <div class="tnd-bidcount">
            <i class="fa-solid fa-gavel" style="color:#c0654a;"></i>
            <strong><?= (int)$t['bid_count'] ?></strong> bid<?= $t['bid_count'] !== 1 ? 's' : '' ?> received
          </div>
        </div>
      </div>

      <!-- ── Footer: Budget + Bid Now ── -->
      <div class="tnd-card-foot">
        <div class="tnd-budget">
          <span class="tnd-budget-val"><?= formatBudgetRange($t['value_min'], $t['value_max']) ?></span>
          <small>Per month · <?= (int)$t['duration_months'] ?>mo contract</small>
        </div>
        <?php if ($loggedIn && $role === 'agency'): ?>
          <a href="<?= APP_URL ?>/agency/submit_bid.php?tender_id=<?= (int)$t['id'] ?>" class="tnd-bid-btn">
            <i class="fa-solid fa-gavel"></i> Bid Now
          </a>
        <?php else: ?>
          <button class="tnd-bid-btn" onclick="tndShowLogin()">
            <i class="fa-solid fa-gavel"></i> Bid Now
          </button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<!-- Login-required modal -->
<div class="tnd-modal-overlay" id="tndLoginModal" onclick="if(event.target===this)tndCloseLogin()">
  <div class="tnd-modal">
    <button class="tnd-modal-close" onclick="tndCloseLogin()" aria-label="Close">✕</button>
    <span class="tnd-modal-eye">Agency Account Required</span>
    <div class="tnd-modal-icon"><i class="fa-solid fa-lock"></i></div>
    <h3>Sign in to <em>Bid</em></h3>
    <p>Log in or register as an agency to continue.</p>
    <div class="tnd-modal-btns">
      <a href="<?= APP_URL ?>/index.php" class="tnd-modal-btn primary">
        <i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In
      </a>
      <a href="<?= APP_URL ?>/register.php?tab=agency" class="tnd-modal-btn ghost">
        <i class="fa-solid fa-user-plus"></i> Register as Agency
      </a>
    </div>
  </div>
</div>

<script>
function tndShowLogin(){ document.getElementById('tndLoginModal').classList.add('open'); }
function tndCloseLogin(){ document.getElementById('tndLoginModal').classList.remove('open'); }
document.addEventListener('keydown', function(e){ if(e.key==='Escape') tndCloseLogin(); });
</script>

</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
