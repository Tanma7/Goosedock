<?php
declare(strict_types=1);
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/public_ids.php';
require_once __DIR__ . '/config/vendor_profile.php';

$db = getDB();

/* ── Filters ─────────────────────────────────────────────────── */
$filterCity     = trim($_GET['city']     ?? '');
$filterCategory = trim($_GET['category'] ?? '');
$search         = trim($_GET['q']        ?? '');

$where  = ["v.status = 'active'"];
$params = [];
if ($filterCity)     { $where[] = "v.city LIKE ?";     $params[] = '%' . $filterCity . '%'; }
if ($filterCategory) { $where[] = "v.category = ?";    $params[] = $filterCategory; }
if ($search) {
    $where[] = "(v.name LIKE ? OR v.tagline LIKE ? OR v.services LIKE ? OR v.city LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
$whereStr = implode(' AND ', $where);

$vendors = $db->prepare(
    "SELECT v.id, v.public_id, v.name, v.category, v.tagline, v.description,
            v.contact_person, v.email, v.phone, v.whatsapp, v.website,
            v.city, v.state, v.services, v.logo_path,
            v.is_featured, v.created_at
     FROM vendors v
     WHERE $whereStr
     ORDER BY v.is_featured DESC, v.created_at DESC
     LIMIT 60"
);
$vendors->execute($params);
$vendors = $vendors->fetchAll(PDO::FETCH_ASSOC);

$totalActive = (int)$db->query("SELECT COUNT(*) FROM vendors WHERE status='active'")->fetchColumn();

$cityList = $db->query("SELECT DISTINCT city FROM vendors WHERE status='active' AND city != '' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Vendors — GooseDock';
$pageDesc  = 'Directory of trusted service providers for security agencies across India — uniforms, CCTV, training, BGV, catering, transport & more.';
$activeNav = 'vendors';
require_once __DIR__ . '/includes/header.php';
?>
<script>document.body.classList.add("has-public-rails");</script>

<style>
.vd-wrap{max-width:1200px;margin:0 auto;padding:32px 24px 80px}

/* Hero */
.vd-hero{text-align:center;padding:48px 20px 40px;position:relative;margin-bottom:22px}
.vd-hero::after{content:'';position:absolute;bottom:10px;left:50%;transform:translateX(-50%);width:60px;height:3px;background:#c0654a}
.vd-eyebrow{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;background:rgba(192,101,74,.1);border:1px solid #c0654a;color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.60rem;font-weight:800;letter-spacing:2px;text-transform:uppercase;margin-bottom:16px}
.vd-eyebrow .dot{width:6px;height:6px;background:#c0654a;border-radius:50%;animation:vd-blink 1.8s infinite}
@keyframes vd-blink{0%,100%{opacity:1}50%{opacity:.35}}
.vd-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(2rem,3.6vw,3.2rem);font-weight:900;color:#1a1414;letter-spacing:-1.4px;line-height:1.05;margin:0 0 14px}
.vd-title em{font-style:italic;color:#c0654a;font-weight:900}
.vd-sub{max-width:620px;margin:0 auto 20px;color:rgba(26,20,20,.65);font-size:.94rem;line-height:1.6}
.vd-count{display:inline-flex;align-items:center;gap:8px;padding:8px 18px;background:#fff;border:1px solid rgba(0,0,0,.08);border-left:3px solid #2c6a54;font-family:'Inter',sans-serif;font-size:.80rem;color:#2c6a54;font-weight:700;box-shadow:0 4px 12px rgba(44,106,84,.06)}
.vd-count b{font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;color:#2c6a54}

/* Filter bar */
.vd-filters{display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:10px;background:#fff;border:1px solid rgba(0,0,0,.08);padding:12px;box-shadow:0 6px 16px rgba(44,106,84,.04);margin-bottom:24px}
@media(max-width:700px){.vd-filters{grid-template-columns:1fr}}
.vd-filters input,.vd-filters select{width:100%;height:42px;padding:0 14px;background:#fff;border:1px solid rgba(0,0,0,.12);font-family:'Inter',sans-serif;font-size:.82rem;color:#1a1414;outline:none;transition:border-color .18s}
.vd-filters input:focus,.vd-filters select:focus{border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.1)}
.vd-search-btn{
  height:42px;padding:0 22px;border-radius:10px;
  color:#FAF9F5;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
  border:1px solid #2c6a54;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.70rem;letter-spacing:1px;text-transform:uppercase;
  cursor:pointer;display:inline-flex;align-items:center;gap:6px;justify-content:center;white-space:nowrap;
  transition:all .25s cubic-bezier(.4,0,.2,1);
}
.vd-search-btn:hover{
  color:#FAF9F5;
  box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18);
  transform:translateY(-1px);
}
.vd-search-btn svg{width:13px;height:13px}

/* Category pills */
.vd-cat-pills{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:22px}
.vd-cat-pill{
  display:inline-flex;align-items:center;gap:5px;
  padding:7px 16px;
  background:#fff;
  border:1px solid rgba(0,0,0,.12);
  color:rgba(26,20,20,.7);
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.72rem;font-weight:700;letter-spacing:.2px;
  text-decoration:none;
  transition:all .18s cubic-bezier(.4,0,.2,1);
  border-radius:999px;                    /* ← capsule shape */
  box-shadow:0 1px 3px rgba(44,106,84,.04);
  white-space:nowrap;
}
.vd-cat-pill:hover{
  background:rgba(192,101,74,.08);
  border-color:#c0654a;
  color:#c0654a;
  transform:translateY(-1px);
  box-shadow:0 3px 8px rgba(192,101,74,.15);
}
.vd-cat-pill.active{
  background:#2c6a54;
  border-color:#2c6a54;
  color:#fff;
  font-weight:800;
  box-shadow:0 4px 10px rgba(44,106,84,.25);
}
.vd-cat-pill.active:hover{
  background:#2c6a54;
  color:#fff;
  border-color:#2c6a54;
}

/* Grid: 3 cards per row on desktop, 2 on tablet, 1 on mobile */
.vd-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}
@media(max-width:1024px){.vd-grid{grid-template-columns:repeat(2,1fr);gap:14px}}
@media(max-width:640px){.vd-grid{grid-template-columns:1fr;gap:12px}}

/* ── Vendor Card — Brand sage-green hero, refined editorial layout ── */
.vd-card{
  --vd-brand:#2c6a54;
  --vd-brand-dark:#1f5742;
  --vd-brand-light:#3a8e72;
  --vd-coral:#c0654a;
  border-radius:14px; overflow:hidden; background:#fff;
  border:1px solid rgba(44,106,84,.12);
  display:flex; flex-direction:column;
  box-shadow:0 2px 6px rgba(44,106,84,.05),0 1px 2px rgba(0,0,0,.04);
  transition:transform .25s cubic-bezier(.4,0,.2,1),box-shadow .25s,border-color .25s;
}
.vd-card:hover{
  transform:translateY(-4px);
  border-color:rgba(44,106,84,.32);
  box-shadow:0 14px 28px rgba(44,106,84,.18),0 4px 8px rgba(0,0,0,.05);
}
/* Featured ribbon */
.vd-card.featured{position:relative}
.vd-card.featured::before{
  content:'★ FEATURED'; position:absolute; top:14px; right:-30px;
  transform:rotate(35deg); transform-origin:center;
  background:#c0654a; color:#fff;
  font-family:'Plus Jakarta Sans',sans-serif; font-size:.55rem; font-weight:900;
  letter-spacing:1.2px; padding:4px 36px; z-index:5;
  box-shadow:0 2px 6px rgba(192,101,74,.35);
}

/* ── Header — brand sage green with subtle gradient ── */
.vd-card-head{
  position:relative;
  display:flex; gap:14px; align-items:center;
  padding:18px 18px 16px;
  background:linear-gradient(135deg,#2c6a54 0%,#1f5742 100%);
  overflow:hidden;
}
.vd-card-head::before{
  content:''; position:absolute; inset:0;
  background:radial-gradient(circle at 100% 0%,rgba(255,255,255,.08) 0%,transparent 60%);
  pointer-events:none;
}
.vd-card-head::after{display:none}

/* Logo tile — white box that pops against the green */
.vd-card-logo{
  width:54px; height:54px; flex-shrink:0;
  border-radius:12px;
  background:#fff;
  border:2px solid rgba(255,255,255,.5);
  color:#2c6a54;
  display:flex; align-items:center; justify-content:center;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-weight:900; font-size:1.5rem;
  box-shadow:0 4px 10px rgba(0,0,0,.18),inset 0 1px 0 rgba(255,255,255,.6);
  position:relative; z-index:1;
  overflow:hidden;
}
.vd-card-logo::before{display:none;}
.vd-card-logo img{width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block}

.vd-card-meta{flex:1; min-width:0; position:relative; z-index:1;}

/* Category pill — frosted on green */
.vd-card-cat{
  display:inline-flex; align-items:center;
  padding:3px 10px;
  background:rgba(255,255,255,.15);
  border:1px solid rgba(255,255,255,.32);
  color:#fff;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.54rem; font-weight:800;
  letter-spacing:1px; text-transform:uppercase;
  margin-bottom:6px;
  border-radius:999px;
  backdrop-filter:blur(6px);
}

/* Vendor name */
.vd-card-name{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-weight:800; font-size:1rem;
  color:#fff;
  line-height:1.2; margin:0 0 4px;
  overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
  letter-spacing:-.2px;
  text-shadow:0 1px 2px rgba(0,0,0,.15);
}

/* Location */
.vd-card-loc{
  display:inline-flex; align-items:center; gap:5px;
  font-size:.7rem; color:rgba(255,255,255,.88); font-weight:600;
}
.vd-card-loc svg{width:12px;height:12px;color:rgba(255,255,255,.9)}

/* Card body */
.vd-card-body{padding:14px 18px 12px; flex:1;}
.vd-card-tagline{
  font-family:'Inter',sans-serif;
  font-size:.78rem; color:rgba(26,20,20,.72);
  line-height:1.5; margin:0 0 10px;
  display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical;
  overflow:hidden;
}

/* Service tags — brand-green tint */
.vd-card-svc{display:flex; flex-wrap:wrap; gap:5px;}
.vd-card-svc span{
  display:inline-flex; align-items:center;
  padding:4px 10px;
  background:rgba(44,106,84,.08);
  border:1px solid rgba(44,106,84,.22);
  color:#2c6a54;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem; font-weight:700;
  letter-spacing:.3px;
  border-radius:999px;
  transition:background .18s,color .18s;
}
.vd-card-svc span:nth-child(2n){
  background:rgba(192,101,74,.06);
  border-color:rgba(192,101,74,.22);
  color:#c0654a;
}

/* Footer */
.vd-card-foot{
  display:flex; align-items:center; justify-content:space-between;
  padding:11px 18px;
  background:#FAF9F5;
  border-top:1px solid rgba(44,106,84,.1);
}
.vd-card-pid{
  font-family:'Inter',monospace;
  font-size:.62rem; font-weight:700; letter-spacing:.5px;
  color:rgba(26,20,20,.45);
}
.vd-card-cta{
  display:inline-flex; align-items:center; gap:5px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.66rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase;
  color:#2c6a54; transition:gap .2s,color .2s;
  text-decoration:none;
}
.vd-card-cta:hover{color:#1f5742}
.vd-card-cta svg{width:12px; height:12px; transition:transform .22s;}
.vd-card:hover .vd-card-cta{gap:8px}
.vd-card:hover .vd-card-cta svg{transform:translateX(3px);}

/* Quick-action row (Call / WhatsApp) */
.vd-quick{
  display:flex; gap:0; border-top:1px solid rgba(44,106,84,.1);
}
.vd-quick a{
  flex:1; display:inline-flex; align-items:center; justify-content:center; gap:7px;
  padding:11px 8px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.66rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase;
  text-decoration:none;
  background:#fff; color:#2c6a54;
  transition:background .2s,color .2s;
  border:0;
}
.vd-quick a:not(:last-child){border-right:1px solid rgba(44,106,84,.1)}
.vd-quick a:hover{background:#2c6a54; color:#fff}
.vd-quick a.wa{color:#25d366}
.vd-quick a.wa:hover{background:#25d366; color:#fff}
.vd-quick a svg{width:13px; height:13px}

/* ── Quick contact buttons — small flat ───────────────────── */
.vd-quick{display:flex; gap:6px; padding:0 16px 12px;}
.vd-quick a{
  flex:1;
  display:inline-flex; align-items:center; justify-content:center; gap:5px;
  padding:6px 10px; border-radius:0;
  color:#2c6a54;
  background:#fff;
  border:1px solid rgba(44,106,84,.28);
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase;
  text-decoration:none;
  box-shadow:none;
  transition:background .18s,color .18s,border-color .18s;
}
.vd-quick a svg{width:11px;height:11px}
.vd-quick a:hover{
  background:#2c6a54;
  border-color:#2c6a54; color:#FAF9F5;
  transform:none;
  box-shadow:none;
}
.vd-quick a.wa:hover{
  background:#1ea65a;
  border-color:#1ea65a; color:#fff;
  box-shadow:none;
}
.vd-quick a svg{ width:13px; height:13px; }

.vd-empty{grid-column:1/-1;padding:60px 20px;text-align:center;color:rgba(26,20,20,.55);background:#fff;border:1px dashed rgba(0,0,0,.15)}
.vd-empty svg{width:44px;height:44px;color:rgba(192,101,74,.5);margin-bottom:12px}
.vd-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.04rem;color:#2c6a54;margin:0 0 8px;font-weight:800}

.vd-become{background:linear-gradient(135deg,rgba(192,101,74,.1),rgba(44,106,84,.05));border:1px solid rgba(192,101,74,.3);border-left:4px solid #c0654a;padding:24px 28px;margin-bottom:24px;display:flex;align-items:center;gap:18px;flex-wrap:wrap}
.vd-become-text{flex:1;min-width:240px}
.vd-become-text h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.04rem;font-weight:800;color:#2c6a54;margin:0 0 4px}
.vd-become-text p{font-size:.82rem;color:rgba(26,20,20,.65);margin:0;line-height:1.5}
.vd-become-btn{
  padding:12px 22px;border-radius:10px;
  color:#FAF9F5;
  background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);
  border:1px solid #c0654a;
  box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
  font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.70rem;letter-spacing:1px;text-transform:uppercase;text-decoration:none;
  display:inline-flex;align-items:center;gap:7px;
  transition:all .25s cubic-bezier(.4,0,.2,1);
}
.vd-become-btn:hover{
  color:#FAF9F5;
  box-shadow:0 10px 20px rgba(192,101,74,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.18);
  transform:translateY(-1px);
}
.vd-become-btn svg{width:13px;height:13px}
</style>

<div class="gd-public-shell">
<?php include __DIR__ . "/includes/public-left-rail.php"; ?>
<?php include __DIR__ . "/includes/public-right-rail.php"; ?>

<!-- Hero — standalone so rails appear right after it on mobile -->
<div class="vd-wrap vd-hero-wrap">
  <div class="vd-hero">
    <span class="vd-eyebrow"><span class="dot"></span> Trusted Service Partners</span>
    <h1 class="vd-title">The <em>Agency Supply</em> Directory</h1>
    <p class="vd-sub">Everything a security agency in India needs — uniforms, CCTV, PSARA training, background checks, gear, catering, transport, medical kits & software — in one verified directory.</p>
    <span class="vd-count"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px"><path d="m9 12 2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg> <b><?= $totalActive ?></b> active vendors listed</span>
  </div>
</div>

<div class="vd-wrap vd-rest">

  <!-- Become a Vendor CTA -->
  <div class="vd-become">
    <div class="vd-become-text">
      <h3>Serve the security industry? List your business free.</h3>
      <p>Get a public profile, unique ID, photo gallery & direct leads from 500+ agencies across India.</p>
    </div>
    <a href="<?= APP_URL ?>/become_vendor.php" class="vd-become-btn">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
      Become a Vendor
    </a>
  </div>

  <!-- Filter bar -->
  <form class="vd-filters" method="GET">
    <input type="text" name="q" placeholder="Search vendor name, service, or tagline…" value="<?= e($search) ?>">
    <input type="text" name="city" placeholder="City" value="<?= e($filterCity) ?>" list="vd-cities">
    <datalist id="vd-cities"><?php foreach ($cityList as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
    <select name="category">
      <option value="">All Categories</option>
      <?php foreach (VENDOR_CATEGORIES as $cat): ?>
        <option value="<?= e($cat) ?>"<?= $filterCategory === $cat ? ' selected' : '' ?>><?= e($cat) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="vd-search-btn">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
      Search
    </button>
  </form>

  <!-- Category quick pills -->
  <div class="vd-cat-pills">
    <a href="<?= APP_URL ?>/vendors.php" class="vd-cat-pill <?= !$filterCategory ? 'active' : '' ?>">All</a>
    <?php foreach (VENDOR_CATEGORIES as $cat): ?>
      <?php $url = APP_URL . '/vendors.php?category=' . urlencode($cat); ?>
      <a href="<?= e($url) ?>" class="vd-cat-pill <?= $filterCategory === $cat ? 'active' : '' ?>"><?= e($cat) ?></a>
    <?php endforeach; ?>
  </div>

  <!-- Results -->
  <div class="vd-grid">
    <?php if (!$vendors): ?>
      <div class="vd-empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        <h3>No vendors match your filters</h3>
        <p>Try clearing the search or picking a different category.</p>
      </div>
    <?php else:
    /* Deterministic category → flat color palette (HEX + RGB pair) */
    $vdPalette = [
      ['#c0654a','192,101,74'],   // coral
      ['#2c6a54','44,106,84'],    // sage green
      ['#1f6f8b','31,111,139'],   // teal blue
      ['#7d4f9c','125,79,156'],   // violet
      ['#b85c8a','184,92,138'],   // rose
      ['#d18b3c','209,139,60'],   // amber
      ['#3a8e72','58,142,114'],   // mint
      ['#8b5a3c','139,90,60'],    // mocha
      ['#4a6fa5','74,111,165'],   // indigo
      ['#9c4a4a','156,74,74'],    // brick
      ['#5a8a3c','90,138,60'],    // olive
      ['#a85a3c','168,90,60'],    // terracotta
    ];
    foreach ($vendors as $v):
      $svcs = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($v['services'] ?? ''))));
      $svcsShort = array_slice($svcs, 0, 3);
      $pid = $v['public_id'] ?: ensurePublicId('vendors', (int)$v['id']);
      $pidDisplay = $pid ? substr($pid, 0, 4) . '·' . substr($pid, 4, 4) : '';
      $profileUrl = APP_URL . '/profile/vendor.php?id=' . $pid;
      $catKey = strtolower(trim((string)($v['category'] ?? '')));
      $vdIdx = $catKey === '' ? 0 : (crc32($catKey) % count($vdPalette));
      [$vdHex,$vdRgb] = $vdPalette[$vdIdx];
    ?>
      <div class="vd-card <?= $v['is_featured'] ? 'featured' : '' ?>" style="--vd-c1:<?= $vdHex ?>;--vd-c1-rgb:<?= $vdRgb ?>;">
        <a href="<?= e($profileUrl) ?>" style="text-decoration:none;color:inherit;display:block">
          <div class="vd-card-head">
            <div class="vd-card-logo">
              <?php if (!empty($v['logo_path'])): ?>
                <img src="<?= e(uploadUrl($v['logo_path'])) ?>" alt="" onerror="this.parentNode.innerHTML='<?= e(strtoupper(substr($v['name'], 0, 1))) ?>'">
              <?php else: ?>
                <?= e(strtoupper(substr($v['name'], 0, 1))) ?>
              <?php endif; ?>
            </div>
            <div class="vd-card-meta">
              <span class="vd-card-cat"><?= e($v['category']) ?></span>
              <h3 class="vd-card-name"><?= e($v['name']) ?></h3>
              <span class="vd-card-loc">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                <?= e($v['city'] ?: '—') ?><?= $v['state'] ? ', ' . e($v['state']) : '' ?>
              </span>
            </div>
          </div>
          <div class="vd-card-body">
            <?php if (!empty($v['tagline'])): ?>
              <p class="vd-card-tagline"><?= e($v['tagline']) ?></p>
            <?php endif; ?>
            <?php if ($svcsShort): ?>
              <div class="vd-card-svc">
                <?php foreach ($svcsShort as $s): ?><span><?= e($s) ?></span><?php endforeach; ?>
                <?php if (count($svcs) > 3): ?><span style="background:rgba(0,0,0,.04);border-color:rgba(0,0,0,.1);color:rgba(26,20,20,.55)">+<?= count($svcs) - 3 ?></span><?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </a>
        <div class="vd-card-foot">
          <span class="vd-card-pid"><?= e($pidDisplay) ?></span>
          <a href="<?= e($profileUrl) ?>" class="vd-card-cta">
            View Profile
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
          </a>
        </div>
        <?php if (!empty($v['phone']) || !empty($v['whatsapp'])): ?>
        <div class="vd-quick">
          <?php if (!empty($v['phone'])): ?>
            <a href="tel:<?= e($v['phone']) ?>">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              Call
            </a>
          <?php endif; ?>
          <?php if (!empty($v['whatsapp'])): ?>
            <a class="wa" href="https://wa.me/<?= e(preg_replace('/\D/','',$v['whatsapp'])) ?>" target="_blank" rel="noopener">
              <svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347"/></svg>
              WhatsApp
            </a>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  </div>

</div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
