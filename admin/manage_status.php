<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('admin,manager');

$db = getDB();

// Fetch ALL statuses for this admin (active + inactive)
$stmt = $db->prepare(
    "SELECT s.*, u.name as admin_name, COUNT(sv.id) as view_count
     FROM status_updates s
     LEFT JOIN users u ON s.admin_id = u.id
     LEFT JOIN status_views sv ON s.id = sv.status_id
     WHERE s.admin_id = ?
     GROUP BY s.id
     ORDER BY s.created_at DESC"
);
$stmt->execute([currentUserId()]);
$statuses = $stmt->fetchAll();

/* Filters */
$q       = trim((string)($_GET['q']      ?? ''));
$stateF  = trim((string)($_GET['state']  ?? ''));  // 'active' | 'inactive'

/* Raw (pre-filter) totals for stats + tab counts */
$totalAll      = count($statuses);
$activeCount   = count(array_filter($statuses, fn($s) => $s['is_active']));
$inactiveCount = $totalAll - $activeCount;
$totalViews    = array_sum(array_column($statuses, 'view_count'));

/* Apply filter to list */
$statuses = array_values(array_filter($statuses, function($s) use ($q, $stateF) {
    if ($q && stripos($s['content'], $q) === false) return false;
    if ($stateF === 'active' && !$s['is_active']) return false;
    if ($stateF === 'inactive' && $s['is_active']) return false;
    return true;
}));
$anyFilter = $q || $stateF;
$csrf          = csrfToken();
$activeNav     = 'manage_status';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Status Manager — Admin · GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<?php require_once __DIR__ . '/includes/directory_css.php'; ?>
<style>
  /* Status-specific additions */
  .ms-type-pill{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:999px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;white-space:nowrap;border:1px solid}
  .ms-type-pill.announcement{background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.3);color:#2c6a54}
  .ms-type-pill.update{background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.35);color:#c0654a}
  .ms-type-pill.alert{background:rgba(220,38,38,.08);border-color:rgba(220,38,38,.3);color:#991b1b}
  .ms-type-pill.info{background:rgba(192,101,74,.2);border-color:#c0654a;color:#8a5a45}
  .ms-live-pill{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:999px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:.7px;text-transform:uppercase;white-space:nowrap;border:1px solid}
  .ms-live-pill.live{background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.3);color:#2c6a54}
  .ms-live-pill.off{background:rgba(107,107,107,.08);border-color:rgba(107,107,107,.25);color:#6b6b6b}
  .ms-prio{font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase}
  .ms-prio.urgent{color:#dc2626}
  .ms-prio.high{color:#c0654a}
  .ms-prio.normal{color:rgba(26,20,20,.55)}
  .ms-prio.low{color:#2c6a54}
  .ms-content{color:rgba(26,20,20,.7);font-size:.82rem;line-height:1.5;max-width:460px;white-space:normal;word-break:break-word}

  /* Modal */
  .ms-modal-overlay{display:none;position:fixed;inset:0;background:rgba(26,20,20,.55);backdrop-filter:blur(4px);z-index:1000;align-items:center;justify-content:center;padding:16px}
  .ms-modal-overlay.active{display:flex}
  .ms-modal{background:#FAF9F5;border:1px solid rgba(44,106,84,.2);border-top:4px solid #c0654a;box-shadow:0 24px 60px rgba(44,106,84,.2);width:100%;max-width:560px;max-height:92vh;overflow-y:auto}
  .ms-modal-head{display:flex;justify-content:space-between;align-items:center;padding:18px 24px;border-bottom:1px solid rgba(44,106,84,.12);position:sticky;top:0;background:#FAF9F5;z-index:1}
  .ms-modal-head h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;color:#2c6a54;margin:0;letter-spacing:-.2px}
  .ms-modal-close{width:32px;height:32px;display:flex;align-items:center;justify-content:center;background:transparent;border:1px solid rgba(44,106,84,.2);cursor:pointer;font-size:18px;color:#2c6a54;transition:all .2s}
  .ms-modal-close:hover{background:#dc2626;color:#fff;border-color:#dc2626}
  .ms-modal-body{padding:22px 24px}
  .ms-modal-foot{display:flex;justify-content:flex-end;gap:10px;padding:14px 24px;border-top:1px solid rgba(44,106,84,.12);background:rgba(44,106,84,.03)}
  .ms-fg{display:flex;flex-direction:column;gap:5px;margin-bottom:14px}
  .ms-fg label{font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;letter-spacing:.8px;color:rgba(26,20,20,.6);text-transform:uppercase}
  .ms-fg input,.ms-fg select,.ms-fg textarea{padding:9px 11px;background:#fff;border:1px solid rgba(44,106,84,.18);font-family:'Inter',sans-serif;font-size:.86rem;color:#1a1414;outline:none;font-weight:500;transition:border-color .2s,box-shadow .2s}
  .ms-fg input:focus,.ms-fg select:focus,.ms-fg textarea:focus{border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.1)}
  .ms-fg textarea{resize:vertical;min-height:90px}
  .ms-drop{border:2px dashed rgba(44,106,84,.25);background:rgba(44,106,84,.03);cursor:pointer;transition:all .2s;overflow:hidden;min-height:200px;display:flex;align-items:center;justify-content:center}
  .ms-drop:hover{border-color:#c0654a;background:rgba(192,101,74,.05)}
  .ms-drop-empty{display:flex;flex-direction:column;align-items:center;gap:10px;padding:40px 20px;text-align:center}
  .ms-thumb{width:56px;height:56px;object-fit:cover;border:1px solid rgba(44,106,84,.15);background:#1a1414;flex-shrink:0}
  .ms-cap{color:rgba(26,20,20,.7);font-size:.82rem;line-height:1.45;max-width:340px;white-space:normal;word-break:break-word}
  .ms-fg .hint{font-size:.7rem;color:rgba(26,20,20,.5);font-weight:500;margin-top:2px}
  .ms-frow{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  @media(max-width:540px){.ms-frow{grid-template-columns:1fr}}
  .ms-btn{font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;padding:10px 18px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;border:1px solid}
  .ms-btn.primary{background:#2c6a54;color:#fff;border-color:#2c6a54;box-shadow:0 4px 12px rgba(44,106,84,.2)}
  .ms-btn.primary:hover{background:#2c6a54}
  .ms-btn.ghost{background:transparent;color:#2c6a54;border-color:rgba(44,106,84,.25)}
  .ms-btn.ghost:hover{background:rgba(44,106,84,.06)}

  /* Toast */
  #msToast{position:fixed;bottom:24px;right:24px;z-index:9999;padding:12px 20px;font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.82rem;letter-spacing:.3px;color:#fff;box-shadow:0 10px 26px rgba(44,106,84,.25);transform:translateY(80px);opacity:0;transition:all .3s;pointer-events:none;border-left:3px solid #fff}
  #msToast.show{transform:translateY(0);opacity:1}
  #msToast.success{background:#2c6a54}
  #msToast.error{background:#dc2626}

  /* ── Mobile (≤768px) ───────────────────────────────────── */
  @media(max-width:768px){
    .ms-modal{max-width:100%;max-height:100vh;height:100%}
    .ms-modal-head{padding:14px 16px}
    .ms-modal-head h2{font-size:.92rem}
    .ms-modal-body{padding:16px}
    .ms-modal-foot{padding:12px 16px;flex-direction:column-reverse;gap:8px}
    .ms-modal-foot .ms-btn{width:100%;justify-content:center;padding:11px 16px}
    .ms-fg{margin-bottom:12px}
    .ms-fg label{font-size:.62rem}
    .ms-fg input,.ms-fg select,.ms-fg textarea{font-size:.84rem;padding:10px 11px}
    .ms-drop{min-height:160px}
    .ms-drop-empty{padding:24px 14px}
    /* Truncate long status content in card list */
    .ms-content{max-width:100%}
  }
  @media(max-width:480px){
    #msToast{left:16px;right:16px;bottom:16px;text-align:center}
  }
</style>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <div class="dir-wrap">

      <?php dirTopbar('Status Manager', $totalAll . ' posted · visible to all agencies & clients',
        '<button class="dir-btn" style="background:#2c6a54;color:#fff;border-color:#2c6a54" onclick="openCreate()"><i data-lucide="plus"></i> New Status</button>'); ?>

      <div class="dir-body">

      <?php dirTabs([
        ['key'=>'',         'label'=>'All',      'icon'=>'list',         'count'=>$totalAll],
        ['key'=>'active',   'label'=>'Live',     'icon'=>'radio',        'count'=>$activeCount],
        ['key'=>'inactive', 'label'=>'Inactive', 'icon'=>'pause-circle', 'count'=>$inactiveCount],
      ], $stateF, APP_URL . '/admin/manage_status.php', 'state'); ?>

      <!-- Stats -->
      <div class="dir-stat-row">
        <div class="dir-stat"><strong><?= $totalAll ?></strong><span>Total</span></div>
        <div class="dir-stat"><strong><?= $activeCount ?></strong><span>Active (Live)</span></div>
        <div class="dir-stat coral"><strong><?= $inactiveCount ?></strong><span>Inactive</span></div>
        <div class="dir-stat ink"><strong><?= $totalViews ?></strong><span>Total Views</span></div>
      </div>

      <!-- Filters -->
      <form class="dir-filters" method="GET">
        <div class="dir-search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;color:#c0654a;flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" name="q" placeholder="Search caption…" value="<?= e($q) ?>">
        </div>
        <select name="state">
          <option value="">All Statuses</option>
          <option value="active"  <?= $stateF==='active'  ?'selected':'' ?>>Active Only</option>
          <option value="inactive"<?= $stateF==='inactive'?'selected':'' ?>>Inactive Only</option>
        </select>
        <button type="submit" class="dir-btn"><i data-lucide="filter"></i> Apply</button>
        <?php if ($anyFilter): ?><a href="<?= APP_URL ?>/admin/manage_status.php" class="dir-btn clear"><i data-lucide="x"></i></a><?php endif; ?>
      </form>

      <!-- Table -->
      <div class="dir-table">
        <?php if (!$statuses): ?>
          <div class="dir-empty">
            <i data-lucide="megaphone"></i>
            <h3>No status updates yet</h3>
            <p>Post your first announcement to engage agencies &amp; clients.</p>
            <button class="dir-btn" style="margin-top:10px;background:#2c6a54;color:#fff;border-color:#2c6a54" onclick="openCreate()"><i data-lucide="plus"></i> Create First Status</button>
          </div>
        <?php else: ?>
        <div class="dir-table-scroll">
        <table class="dir-rows grid">
          <thead><tr>
            <th>Preview</th>
            <th>Caption</th>
            <th>State</th>
            <th>Views</th>
            <th>Posted</th>
            <th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($statuses as $s): ?>
            <tr id="row-<?= (int)$s['id'] ?>">
              <td>
                <?php if (!empty($s['image_url'])): ?>
                  <a href="<?= e($s['image_url']) ?>" target="_blank" title="Open full image"><img class="ms-thumb" src="<?= e($s['image_url']) ?>" alt="Status"></a>
                <?php else: ?>
                  <span class="dim" style="font-size:.72rem">(no image)</span>
                <?php endif; ?>
              </td>
              <td>
                <?php $cap = trim((string)$s['content']); ?>
                <?php if ($cap !== ''): ?>
                  <div class="ms-cap"><?= nl2br(e(mb_strimwidth($cap, 0, 200, '…'))) ?></div>
                <?php else: ?>
                  <span class="dim" style="font-size:.78rem;font-style:italic">No caption</span>
                <?php endif; ?>
              </td>
              <td><span class="ms-live-pill <?= $s['is_active'] ? 'live' : 'off' ?>" id="badge-<?= (int)$s['id'] ?>"><?= $s['is_active'] ? 'Live' : 'Off' ?></span></td>
              <td><span class="amt" style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#2c6a54"><?= (int)$s['view_count'] ?></span></td>
              <td><?= date('d M Y', strtotime($s['created_at'])) ?><div class="dim"><?= date('h:i A', strtotime($s['created_at'])) ?></div></td>
              <td style="white-space:nowrap">
                <div class="actions">
                  <button type="button" class="action-btn" id="btn-toggle-<?= (int)$s['id'] ?>" style="color:#c0654a;border-color:rgba(192,101,74,.35)" title="<?= $s['is_active'] ? 'Deactivate' : 'Activate' ?>" onclick="toggleStatus(<?= (int)$s['id'] ?>, <?= $s['is_active'] ? 'true':'false' ?>)"><i data-lucide="<?= $s['is_active'] ? 'eye-off' : 'eye' ?>"></i></button>
                  <button type="button" class="action-btn danger" title="Delete permanently" onclick="deleteStatus(<?= (int)$s['id'] ?>)"><i data-lucide="trash-2"></i></button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
        <?php endif; ?>
      </div>

      </div><!-- /dir-body -->
    </div>
  </div>
</div>

<!-- Create (image-only, WhatsApp-style) -->
<div class="ms-modal-overlay" id="msModal" onclick="if(event.target===this)closeModal()">
  <div class="ms-modal">
    <div class="ms-modal-head">
      <h2>Post New Status</h2>
      <button class="ms-modal-close" onclick="closeModal()">×</button>
    </div>
    <div class="ms-modal-body">
      <form id="statusForm" onsubmit="submitForm(event)">
        <!-- Image drop area / preview -->
        <div class="ms-drop" id="msDrop" onclick="document.getElementById('fImage').click()">
          <div class="ms-drop-empty" id="msDropEmpty">
            <i data-lucide="image-plus" style="width:40px;height:40px;color:#c0654a;opacity:.7"></i>
            <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#2c6a54;font-size:.9rem;letter-spacing:.3px">Tap to choose image</div>
            <div style="font-size:.75rem;color:rgba(26,20,20,.55)">JPG · PNG · GIF · WEBP · Max 5 MB</div>
          </div>
          <img id="msDropPreview" style="display:none;width:100%;max-height:380px;object-fit:contain;background:#1a1414">
        </div>
        <input type="file" id="fImage" accept="image/*" required style="display:none" onchange="previewImage(this)">

        <div class="ms-fg" style="margin-top:16px;margin-bottom:0">
          <label>Caption <span style="font-weight:500;color:rgba(26,20,20,.45);text-transform:none;letter-spacing:0;font-size:.72rem">(optional)</span></label>
          <textarea id="fContent" placeholder="Add a caption…" maxlength="500"></textarea>
          <span class="hint">Visible to all agencies &amp; clients · Max 500 chars</span>
        </div>
      </form>
    </div>
    <div class="ms-modal-foot">
      <button type="button" class="ms-btn ghost" onclick="closeModal()">Cancel</button>
      <button type="submit" form="statusForm" class="ms-btn primary" id="submitBtn">
        <i data-lucide="send" style="width:14px;height:14px"></i> <span id="submitLabel">Post Status</span>
      </button>
    </div>
  </div>
</div>

<div id="msToast"></div>

<script>
  if (typeof lucide !== 'undefined') lucide.createIcons();

  const APP_URL  = '<?= APP_URL ?>';
  const CSRF     = '<?= $csrf ?>';
  const CSRF_KEY = '<?= CSRF_TOKEN_NAME ?>';

  function showToast(msg, type='success'){
    const t = document.getElementById('msToast');
    t.textContent = msg;
    t.className = 'show ' + type;
    setTimeout(() => { t.className = ''; }, 3200);
  }

  function openCreate(){
    document.getElementById('fImage').value = '';
    document.getElementById('fContent').value = '';
    document.getElementById('msDropEmpty').style.display = 'flex';
    document.getElementById('msDropPreview').style.display = 'none';
    document.getElementById('msDropPreview').src = '';
    document.getElementById('msModal').classList.add('active');
  }

  function closeModal(){ document.getElementById('msModal').classList.remove('active'); }

  function previewImage(input){
    const file = input.files && input.files[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) { showToast('Image too large (max 5 MB)','error'); input.value=''; return; }
    const r = new FileReader();
    r.onload = e => {
      document.getElementById('msDropPreview').src = e.target.result;
      document.getElementById('msDropPreview').style.display = 'block';
      document.getElementById('msDropEmpty').style.display = 'none';
    };
    r.readAsDataURL(file);
  }

  function submitForm(e){
    e.preventDefault();
    const img = document.getElementById('fImage').files[0];
    if (!img) { showToast('Please choose an image','error'); return; }

    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.querySelector('span').textContent = 'Posting…';

    const fd = new FormData();
    fd.append('action',  'create');
    fd.append('content', document.getElementById('fContent').value);
    fd.append('image',   img);
    fd.append(CSRF_KEY, CSRF);

    fetch(APP_URL + '/api/status.php', { method:'POST', body:fd })
      .then(r => r.json())
      .then(data => {
        btn.disabled = false;
        btn.querySelector('span').textContent = 'Post Status';
        if (data.success) {
          showToast('Status posted');
          closeModal();
          setTimeout(() => location.reload(), 700);
        } else {
          showToast((data.error || 'Unknown error'), 'error');
        }
      })
      .catch(() => {
        btn.disabled = false;
        btn.querySelector('span').textContent = 'Post Status';
        showToast('Network error','error');
      });
  }

  async function apiCall(fd){
    const r = await fetch(APP_URL + '/api/status.php', {
      method:'POST', body:fd,
      credentials:'same-origin',
      headers:{ 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' }
    });
    const text = await r.text();
    let data;
    try { data = JSON.parse(text); }
    catch (e) {
      throw new Error('Server returned non-JSON (HTTP ' + r.status + '): ' + text.slice(0, 200));
    }
    if (!r.ok && !data.error) throw new Error('HTTP ' + r.status);
    return data;
  }

  async function toggleStatus(id, currentlyActive){
    const btn   = document.getElementById('btn-toggle-' + id);
    const badge = document.getElementById('badge-' + id);
    btn.disabled = true;
    const fd = new FormData();
    fd.append('action','toggle');
    fd.append('status_id', id);
    fd.append(CSRF_KEY, CSRF);
    try {
      const data = await apiCall(fd);
      btn.disabled = false;
      if (data.success) {
        const active = data.is_active;
        badge.textContent = active ? 'Live' : 'Off';
        badge.className = 'ms-live-pill ' + (active ? 'live' : 'off');
        btn.setAttribute('title', active ? 'Deactivate' : 'Activate');
        btn.setAttribute('onclick', `toggleStatus(${id}, ${active ? 'true' : 'false'})`);
        /* Replace the icon (lucide has converted the original <i> into an <svg>) */
        btn.innerHTML = '<i data-lucide="' + (active ? 'eye-off' : 'eye') + '"></i>';
        if (typeof lucide !== 'undefined') lucide.createIcons();
        showToast(data.message || (active ? 'Activated' : 'Deactivated'));
      } else {
        showToast(data.error || 'Error','error');
      }
    } catch (e) {
      btn.disabled = false;
      showToast(e.message || 'Network error','error');
    }
  }

  async function deleteStatus(id){
    if (!confirm('Delete this status permanently? This cannot be undone.')) return;
    const fd = new FormData();
    fd.append('action','delete');
    fd.append('status_id', id);
    fd.append(CSRF_KEY, CSRF);
    try {
      const data = await apiCall(fd);
      if (data.success) {
        showToast('Status deleted');
        const row = document.getElementById('row-' + id);
        if (row) { row.style.transition='opacity .25s'; row.style.opacity='0'; setTimeout(()=>row.remove(), 250); }
      } else {
        showToast(data.error || 'Error','error');
      }
    } catch (e) {
      showToast(e.message || 'Network error','error');
    }
  }

  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
</script>
</body>
</html>

