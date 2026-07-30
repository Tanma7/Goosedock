<?php
/**
 * GooseDock Admin — Vendor Products & Services manager.
 * Admin can view, edit, delete (and add on behalf of) any vendor's items.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin,manager');
require_once __DIR__ . '/../config/notif_count.php';

$db = getDB();

$hasItemType = (bool)$db->query(
    "SELECT 1 FROM information_schema.columns
     WHERE table_schema=DATABASE() AND table_name='vendor_products' AND column_name='item_type'"
)->fetchColumn();

/* ── POST actions ─────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_item') {
        $pid    = (int)($_POST['product_id'] ?? 0);
        $pname  = trim($_POST['p_name']  ?? '');
        $pprice = trim($_POST['p_price'] ?? '');
        $pdesc  = trim($_POST['p_desc']  ?? '');
        $ptype  = (($_POST['p_type'] ?? 'product') === 'service') ? 'service' : 'product';
        if ($pid > 0 && $pname !== '') {
            if ($hasItemType) {
                $db->prepare("UPDATE vendor_products SET item_type=?, name=?, price=?, description=? WHERE id=?")
                   ->execute([$ptype, $pname, $pprice ?: null, $pdesc ?: null, $pid]);
            } else {
                $db->prepare("UPDATE vendor_products SET name=?, price=?, description=? WHERE id=?")
                   ->execute([$pname, $pprice ?: null, $pdesc ?: null, $pid]);
            }
            setFlash('success', 'Item updated.');
        }
        redirect('admin/vendor_items.php' . (isset($_POST['back_vendor']) ? '?vendor_id=' . (int)$_POST['back_vendor'] : ''));
    }

    if ($action === 'delete_item') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $r = $db->prepare("SELECT image_path FROM vendor_products WHERE id = ?");
        $r->execute([$pid]);
        $img = $r->fetchColumn();
        if ($img) @unlink(__DIR__ . '/../' . $img);
        $db->prepare("DELETE FROM vendor_products WHERE id = ?")->execute([$pid]);
        setFlash('success', 'Item removed.');
        redirect('admin/vendor_items.php' . (isset($_POST['back_vendor']) ? '?vendor_id=' . (int)$_POST['back_vendor'] : ''));
    }
}

/* ── Filters ──────────────────────────────────────────────── */
$filterVendor = (int)($_GET['vendor_id'] ?? 0);
$filterType   = $_GET['type'] ?? '';
$search       = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
if ($filterVendor > 0) { $where[] = 'vp.vendor_id = ?';        $params[] = $filterVendor; }
if ($hasItemType && in_array($filterType, ['product','service'], true)) {
    $where[] = 'vp.item_type = ?'; $params[] = $filterType;
}
if ($search !== '') {
    $where[] = '(vp.name LIKE ? OR vp.description LIKE ? OR v.name LIKE ?)';
    $params[] = "%{$search}%"; $params[] = "%{$search}%"; $params[] = "%{$search}%";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$typeCol  = $hasItemType ? 'vp.item_type' : '"product" AS item_type';

$sql = "SELECT vp.*, {$typeCol}, v.name AS vendor_name, v.id AS v_id, v.public_id AS v_pid
        FROM vendor_products vp
        JOIN vendors v ON v.id = vp.vendor_id
        {$whereSql}
        ORDER BY v.name, vp.item_type, vp.display_order, vp.id";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Counts */
$totalAll = (int)$db->query("SELECT COUNT(*) FROM vendor_products")->fetchColumn();
$totalProd = $hasItemType
    ? (int)$db->query("SELECT COUNT(*) FROM vendor_products WHERE item_type='product'")->fetchColumn()
    : $totalAll;
$totalSvc  = $hasItemType
    ? (int)$db->query("SELECT COUNT(*) FROM vendor_products WHERE item_type='service'")->fetchColumn()
    : 0;

/* Vendor dropdown options */
$vendors = $db->query("SELECT id, name FROM vendors ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$flash = getFlash();
$activeNav = 'vendor_items';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Vendor Items — Admin — GooseDock</title>
  <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <?php require_once __DIR__ . '/includes/directory_css.php'; ?>
  <style>
    /* ── KPI strip (cloned from admin/vendors.php so the grid renders) ── */
    .v-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:20px}
    @media(max-width:768px){.v-kpis{grid-template-columns:repeat(2,1fr) !important;gap:8px}}
    .v-kpi{
      position:relative;background:#fff;border:1px solid rgba(44,106,84,.1);
      padding:16px 18px;display:flex;align-items:center;gap:14px;
      box-shadow:0 4px 12px rgba(44,106,84,.04);
      transition:transform .18s cubic-bezier(.22,1,.36,1),box-shadow .18s,border-color .18s;
      overflow:hidden;
    }
    .v-kpi::before{content:'';position:absolute;inset:0 auto 0 0;width:3px;background:#2c6a54;transition:width .18s}
    .v-kpi:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(44,106,84,.1);border-color:rgba(44,106,84,.2)}
    .v-kpi:hover::before{width:4px}
    .v-kpi.coral::before{background:#c0654a}
    .v-kpi.ink::before{background:#6b6b6b}
    .v-kpi-ic{flex-shrink:0;width:40px;height:40px;display:flex;align-items:center;justify-content:center;background:rgba(44,106,84,.08);color:#2c6a54;border-radius:10px}
    .v-kpi.coral .v-kpi-ic{background:rgba(192,101,74,.12);color:#c0654a}
    .v-kpi.ink   .v-kpi-ic{background:rgba(107,107,107,.1);color:#6b6b6b}
    .v-kpi-ic svg{width:20px;height:20px}
    .v-kpi-body{flex:1;min-width:0}
    .v-kpi-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.7rem;font-weight:900;color:#1a1414;line-height:1;letter-spacing:-.5px}
    .v-kpi.coral .v-kpi-num{color:#c0654a}
    .v-kpi.ink   .v-kpi-num{color:#6b6b6b}
    .v-kpi-label{font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;color:rgba(26,20,20,.55);text-transform:uppercase;letter-spacing:1px;margin-top:6px}

    .vi-toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:18px;padding:14px 16px;background:#fff;border:1px solid rgba(26,20,20,.08)}
    .vi-toolbar select,.vi-toolbar input[type=text]{padding:9px 12px;border:1.5px solid rgba(44,106,84,.2);background:#fff;font-family:'Inter',sans-serif;font-size:.84rem;color:#1a1414;min-width:180px}
    .vi-toolbar select:focus,.vi-toolbar input[type=text]:focus{border-color:#2c6a54;outline:none}
    .vi-toolbar .btn{padding:9px 16px;background:#2c6a54;color:#fff;border:1px solid #2c6a54;border-bottom:3px solid #c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.74rem;letter-spacing:.4px;text-transform:uppercase;cursor:pointer}
    .vi-toolbar .btn.outline{background:#fff;color:#2c6a54;border-bottom-width:1px}

    .vi-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:14px}
    .vi-card{background:#fff;border:1px solid rgba(26,20,20,.1);position:relative;display:flex;flex-direction:column}
    .vi-card-img{aspect-ratio:1.6;background:linear-gradient(135deg,#f0ebe0,#FAF9F5);display:flex;align-items:center;justify-content:center;overflow:hidden}
    .vi-card-img img{width:100%;height:100%;object-fit:cover}
    .vi-card-img svg{width:38px;height:38px;color:rgba(44,106,84,.28)}
    .vi-card-body{padding:13px 15px;flex:1;display:flex;flex-direction:column;gap:5px}
    .vi-vendor{display:inline-flex;align-items:center;gap:5px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;color:#2c6a54;text-decoration:none}
    .vi-vendor:hover{color:#c0654a}
    .vi-vendor svg{width:11px;height:11px}
    .vi-name{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.92rem;color:#1a1414;line-height:1.22;letter-spacing:-.1px}
    .vi-price{align-self:flex-start;padding:3px 10px;background:rgba(192,101,74,.1);border:1px solid rgba(192,101,74,.3);color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.7rem;letter-spacing:.2px}
    .vi-desc{font-size:.76rem;color:rgba(26,20,20,.6);line-height:1.45;margin-top:2px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
    .vi-badge{position:absolute;top:10px;left:10px;padding:3px 9px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:900;letter-spacing:1.2px;text-transform:uppercase;color:#fff;box-shadow:0 2px 6px rgba(0,0,0,.18);z-index:2}
    .vi-badge.prd{background:#2c6a54}
    .vi-badge.svc{background:#c0654a}
    .vi-actions{position:absolute;top:10px;right:10px;display:flex;gap:6px;z-index:2}
    .vi-btn{width:30px;height:30px;background:rgba(255,255,255,.96);border:1px solid rgba(26,20,20,.12);display:flex;align-items:center;justify-content:center;cursor:pointer;color:#1a1414;box-shadow:0 3px 8px rgba(0,0,0,.12);transition:all .15s}
    .vi-btn svg{width:14px;height:14px}
    .vi-btn.edit:hover{background:#2c6a54;color:#fff;border-color:#2c6a54}
    .vi-btn.del:hover{background:#c0654a;color:#fff;border-color:#c0654a}

    /* Edit modal (overlay) */
    .vi-modal{position:fixed;inset:0;background:rgba(0,0,0,.6);display:none;align-items:center;justify-content:center;z-index:200;padding:20px}
    .vi-modal.open{display:flex}
    .vi-modal-card{background:#fff;border-top:3px solid #c0654a;width:100%;max-width:560px;max-height:90vh;overflow:auto;padding:24px 28px;box-shadow:0 30px 70px rgba(0,0,0,.4)}
    .vi-modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;padding-bottom:12px;border-bottom:1px dashed rgba(44,106,84,.2)}
    .vi-modal-title{font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:1rem;color:#2c6a54;letter-spacing:-.2px}
    .vi-modal-close{background:transparent;border:none;cursor:pointer;color:rgba(26,20,20,.5);padding:4px;display:flex;align-items:center}
    .vi-modal-close:hover{color:#c0654a}
    .vi-modal-close svg{width:18px;height:18px}
    .vi-modal .ep-row{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px}
    .vi-modal .ep-field.ep-full{grid-column:1/-1}
    .vi-modal label{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;color:#2c6a54;margin-bottom:5px}
    .vi-modal input[type=text],.vi-modal textarea{width:100%;padding:9px 11px;border:1.5px solid rgba(44,106,84,.22);font-family:'Inter',sans-serif;font-size:.86rem;color:#1a1414;background:#fff;outline:none}
    .vi-modal input[type=text]:focus,.vi-modal textarea:focus{border-color:#2c6a54}
    .vi-modal textarea{resize:vertical;min-height:80px;line-height:1.45}
    .vi-modal-type{display:inline-flex;gap:0;margin-bottom:16px;border:1.5px solid rgba(44,106,84,.22);background:#fff;padding:3px}
    .vi-modal-type label{cursor:pointer;display:inline-flex;align-items:center}
    .vi-modal-type input{position:absolute;opacity:0;pointer-events:none}
    .vi-modal-type span{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.74rem;color:rgba(26,20,20,.55);letter-spacing:.3px;margin:0}
    .vi-modal-type span svg{width:13px;height:13px}
    .vi-modal-type label:has(input:checked) span{background:#2c6a54;color:#fff;margin:0}
    .vi-modal-type label:nth-child(2):has(input:checked) span{background:#c0654a}
    .vi-modal-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}
    .vi-modal-actions button{padding:10px 18px;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.78rem;letter-spacing:.3px;cursor:pointer}
    .vi-modal-actions .save{background:#2c6a54;color:#fff;border:1px solid #2c6a54;border-bottom:3px solid #c0654a}
    .vi-modal-actions .cancel{background:transparent;border:1px solid rgba(26,20,20,.18);color:rgba(26,20,20,.65)}

    .vi-empty{text-align:center;padding:60px 20px;background:rgba(44,106,84,.03);border:1.5px dashed rgba(44,106,84,.18)}
    .vi-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:1.04rem;color:#2c6a54;margin:0 0 8px}
    .vi-empty p{font-size:.85rem;color:rgba(26,20,20,.6);margin:0}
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
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="topbar-title">Vendor Items</div>
          <div class="topbar-sub">All products &amp; services across vendors · <?= $totalAll ?> total</div>
        </div>
      </div>
    </header>

    <div class="page-content">
      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:14px">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- KPIs -->
      <div class="v-kpis" style="margin-bottom:14px">
        <div class="v-kpi"><div class="v-kpi-ic"><i data-lucide="boxes"></i></div><div class="v-kpi-body"><div class="v-kpi-num"><?= $totalAll ?></div><div class="v-kpi-label">Total Items</div></div></div>
        <div class="v-kpi"><div class="v-kpi-ic"><i data-lucide="package"></i></div><div class="v-kpi-body"><div class="v-kpi-num"><?= $totalProd ?></div><div class="v-kpi-label">Products</div></div></div>
        <div class="v-kpi coral"><div class="v-kpi-ic"><i data-lucide="briefcase"></i></div><div class="v-kpi-body"><div class="v-kpi-num"><?= $totalSvc ?></div><div class="v-kpi-label">Services</div></div></div>
      </div>

      <!-- Filter toolbar -->
      <form class="vi-toolbar" method="GET" action="vendor_items.php">
        <select name="vendor_id">
          <option value="0">All vendors</option>
          <?php foreach ($vendors as $vRow): ?>
            <option value="<?= (int)$vRow['id'] ?>"<?= $filterVendor === (int)$vRow['id'] ? ' selected' : '' ?>><?= e($vRow['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($hasItemType): ?>
        <select name="type">
          <option value="">All types</option>
          <option value="product"<?= $filterType === 'product' ? ' selected' : '' ?>>Products only</option>
          <option value="service"<?= $filterType === 'service' ? ' selected' : '' ?>>Services only</option>
        </select>
        <?php endif; ?>
        <input type="text" name="q" placeholder="Search item or vendor name…" value="<?= e($search) ?>">
        <button type="submit" class="btn">Filter</button>
        <a href="vendor_items.php" class="btn outline" style="text-decoration:none;display:inline-flex;align-items:center">Reset</a>
      </form>

      <?php if (!$items): ?>
        <div class="vi-empty">
          <h3>No items match these filters</h3>
          <p>Try changing the vendor, type, or search term — or reset the filters.</p>
        </div>
      <?php else: ?>
        <div class="vi-grid">
          <?php foreach ($items as $it):
            $isSvc = ($it['item_type'] ?? 'product') === 'service';
            $imgUrl = !empty($it['image_path']) ? uploadUrl($it['image_path']) : '';
          ?>
          <div class="vi-card"
               data-id="<?= (int)$it['id'] ?>"
               data-name="<?= e($it['name']) ?>"
               data-price="<?= e($it['price'] ?? '') ?>"
               data-desc="<?= e($it['description'] ?? '') ?>"
               data-type="<?= e($it['item_type']) ?>">
            <span class="vi-badge <?= $isSvc ? 'svc' : 'prd' ?>"><?= $isSvc ? 'Service' : 'Product' ?></span>
            <div class="vi-actions">
              <button type="button" class="vi-btn edit" onclick="viOpenEdit(this.closest('.vi-card'))" title="Edit">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4z"/></svg>
              </button>
              <form method="POST" style="display:contents" onsubmit="return confirm('Delete this <?= $isSvc ? 'service' : 'product' ?> permanently?');">
                <?= csrfField() ?>
                <input type="hidden" name="action"      value="delete_item">
                <input type="hidden" name="product_id"  value="<?= (int)$it['id'] ?>">
                <input type="hidden" name="back_vendor" value="<?= (int)$filterVendor ?>">
                <button type="submit" class="vi-btn del" title="Delete">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
                </button>
              </form>
            </div>
            <div class="vi-card-img">
              <?php if ($imgUrl): ?>
                <img src="<?= e($imgUrl) ?>" alt="<?= e($it['name']) ?>" onerror="this.style.display='none';this.nextElementSibling && (this.nextElementSibling.style.display='flex')">
                <i data-lucide="<?= $isSvc ? 'briefcase' : 'package' ?>" style="display:none"></i>
              <?php else: ?>
                <i data-lucide="<?= $isSvc ? 'briefcase' : 'package' ?>"></i>
              <?php endif; ?>
            </div>
            <div class="vi-card-body">
              <a href="<?= APP_URL ?>/admin/vendors.php?edit=<?= (int)$it['v_id'] ?>" class="vi-vendor">
                <i data-lucide="store"></i> <?= e($it['vendor_name']) ?>
              </a>
              <div class="vi-name"><?= e($it['name']) ?></div>
              <?php if (!empty($it['price'])): ?><div class="vi-price"><?= e($it['price']) ?></div><?php endif; ?>
              <?php if (!empty($it['description'])): ?><div class="vi-desc"><?= e($it['description']) ?></div><?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<!-- ── Edit modal ── -->
<div class="vi-modal" id="viModal" aria-hidden="true">
  <div class="vi-modal-card" role="dialog">
    <div class="vi-modal-head">


      <span class="vi-modal-title" id="viModalTitle">Edit Item</span>
      <button type="button" class="vi-modal-close" onclick="viCloseEdit()" aria-label="Close">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <form method="POST" action="vendor_items.php">
      <?= csrfField() ?>
      <input type="hidden" name="action"      value="update_item">
      <input type="hidden" name="product_id"  id="viItemId" value="">
      <input type="hidden" name="back_vendor" value="<?= (int)$filterVendor ?>">
      <?php if ($hasItemType): ?>
      <div class="vi-modal-type">
        <label><input type="radio" name="p_type" value="product" id="viTypeP"><span><i data-lucide="package"></i> Product</span></label>
        <label><input type="radio" name="p_type" value="service" id="viTypeS"><span><i data-lucide="briefcase"></i> Service</span></label>
      </div>
      <?php endif; ?>
      <div class="ep-row">
        <div class="ep-field ep-full">
          <label>Name</label>
          <input type="text" name="p_name" id="viItemName" maxlength="180" required>
        </div>
        <div class="ep-field ep-full">
          <label>Price</label>
          <input type="text" name="p_price" id="viItemPrice" maxlength="80" placeholder="e.g. ₹1,500 or On Request">
        </div>
        <div class="ep-field ep-full">
          <label>Description</label>
          <textarea name="p_desc" id="viItemDesc" rows="3"></textarea>
        </div>
      </div>
      <div class="vi-modal-actions">
        <button type="button" class="cancel" onclick="viCloseEdit()">Cancel</button>
        <button type="submit" class="save">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
  if (typeof lucide !== 'undefined') lucide.createIcons();
  window.viOpenEdit = function(card){
    document.getElementById('viItemId').value     = card.dataset.id;
    document.getElementById('viItemName').value   = card.dataset.name || '';
    document.getElementById('viItemPrice').value  = card.dataset.price || '';
    document.getElementById('viItemDesc').value   = card.dataset.desc || '';
    var p = document.getElementById('viTypeP');
    var s = document.getElementById('viTypeS');
    if (p && s){
      var t = card.dataset.type === 'service' ? 'service' : 'product';
      p.checked = (t === 'product');
      s.checked = (t === 'service');
    }
    document.getElementById('viModal').classList.add('open');
    document.getElementById('viModal').setAttribute('aria-hidden','false');
  };
  window.viCloseEdit = function(){
    document.getElementById('viModal').classList.remove('open');
    document.getElementById('viModal').setAttribute('aria-hidden','true');
  };
  // Close on backdrop click
  document.getElementById('viModal').addEventListener('click', function(e){
    if (e.target === this) viCloseEdit();
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') viCloseEdit();
  });
</script>
</body>
</html>
