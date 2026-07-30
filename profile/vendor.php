<?php
/**
 * Public Vendor Profile
 * URL: /profile/vendor.php?id=<16-char public_id>
 * Visibility: FULLY PUBLIC
 */
declare(strict_types=1);
require_once __DIR__ . '/_shared.php';
require_once __DIR__ . '/../config/vendor_profile.php';

$pid = trim((string)($_GET['id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9.]{10,25}$/', $pid)) { http_response_code(400); die('Invalid profile ID.'); }

$db = getDB();
$stmt = $db->prepare("SELECT id FROM vendors WHERE public_id = ? AND status = 'active'");
$stmt->execute([$pid]);
$vid = (int)$stmt->fetchColumn();
if (!$vid) { http_response_code(404); die('Vendor not found.'); }

$v = vendorFullProfile($vid);
if (!$v) { http_response_code(404); die('Vendor not found.'); }

$services = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($v['services'] ?? ''))));
$coverage = array_filter(array_map('trim', explode(',', (string)($v['coverage_areas'] ?? ''))));
$certs    = array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', (string)($v['certifications'] ?? ''))));
$bio      = $v['bio'] ?: $v['description'];
// Auto-generate a graceful intro paragraph when the vendor hasn't written a bio yet.
// Keeps the profile from looking empty for new listings.
if (empty($bio)) {
    $autoParts = [];
    $autoParts[] = e($v['name']) . " is a verified <strong>" . e($v['category']) . "</strong> vendor on GooseDock";
    if (!empty($v['city'])) {
        $autoParts[count($autoParts)-1] .= " based in <strong>" . e($v['city']);
        if (!empty($v['state'])) $autoParts[count($autoParts)-1] .= ", " . e($v['state']);
        $autoParts[count($autoParts)-1] .= "</strong>";
    }
    $autoParts[count($autoParts)-1] .= ".";
    if (!empty($v['founded_year'])) {
        $yrs = max(0, (int)date('Y') - (int)$v['founded_year']);
        if ($yrs > 0) $autoParts[] = "Operating since <strong>" . (int)$v['founded_year'] . "</strong> (" . $yrs . "+ years in the industry).";
    }
    if (!empty($v['team_size'])) $autoParts[] = "Team strength: <strong>" . (int)$v['team_size'] . "</strong>.";
    $autoParts[] = "Reach out via the contact panel to discuss requirements, pricing, or coverage.";
    $bio = implode("\n\n", $autoParts);
    $bioIsAuto = true;
} else {
    $bioIsAuto = false;
}

/* Fetch products + services. Defensive: probe for item_type column. */
$_hasItemType = (bool)$db->query(
    "SELECT 1 FROM information_schema.columns
     WHERE table_schema=DATABASE() AND table_name='vendor_products' AND column_name='item_type'"
)->fetchColumn();
$_selectCols = $_hasItemType ? '*' : '*, "product" AS item_type';
$pStmt = $db->prepare("SELECT {$_selectCols} FROM vendor_products WHERE vendor_id = ? ORDER BY item_type, display_order, id");
$pStmt->execute([$vid]);
$products = $pStmt->fetchAll(PDO::FETCH_ASSOC);
$vendorProducts = array_values(array_filter($products, fn($p) => ($p['item_type'] ?? 'product') === 'product'));
$vendorServices = array_values(array_filter($products, fn($p) => ($p['item_type'] ?? 'product') === 'service'));

profileHeader($v['name']);
?>

<?php if (!empty($v['cover_path'])): ?>
<div style="height:220px;margin-bottom:-40px;background:#000 url('<?= e(uploadUrl($v['cover_path'])) ?>') center/cover no-repeat;position:relative;box-shadow:0 6px 20px rgba(44,106,84,.1)">
  <div style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,0) 40%,rgba(0,0,0,.4) 100%)"></div>
</div>
<?php endif; ?>

<div class="gp-hero" style="position:relative;<?= !empty($v['cover_path']) ? 'margin-top:0' : '' ?>">
  <?= renderPidBadge($v['public_id']) ?>
  <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap">
    <?php $vInitial = e(strtoupper(substr($v['name'], 0, 1))); ?>
    <div class="gp-logo-wrap" style="position:relative;width:84px;height:84px;flex-shrink:0">
      <!-- Initial fallback (always rendered, sits behind the img) -->
      <div style="position:absolute;inset:0;background:linear-gradient(135deg,#c0654a,#a14e36);display:flex;align-items:center;justify-content:center;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:2.1rem;border-radius:14px;box-shadow:0 6px 16px rgba(192,101,74,.3)"><?= $vInitial ?></div>
      <?php if (!empty($v['logo_path'])): ?>
        <img src="<?= e(uploadUrl($v['logo_path'])) ?>" alt=""
             style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border:2px solid #fff;border-radius:14px;background:#fff;box-shadow:0 6px 16px rgba(44,106,84,.15)"
             onerror="this.style.display='none'">
      <?php endif; ?>
    </div>
    <div style="flex:1;min-width:220px">
      <div class="gp-eyebrow">Vendor · <?= e($v['category']) ?></div>
      <h1 class="gp-name" style="margin-bottom:4px"><?= e($v['name']) ?></h1>
      <?php if (!empty($v['tagline'])): ?>
        <p style="color:rgba(26,20,20,.7);font-size:.95rem;margin:0 0 10px;font-style:italic"><?= e($v['tagline']) ?></p>
      <?php endif; ?>
      <div class="gp-meta">
        <?php if ($v['city']): ?><span><i data-lucide="map-pin"></i> <?= e($v['city']) ?><?= $v['state'] ? ', ' . e($v['state']) : '' ?></span><?php endif; ?>
        <?php if (!empty($v['founded_year'])): ?><span><i data-lucide="calendar"></i> Est. <?= (int)$v['founded_year'] ?></span><?php endif; ?>
        <?php if (!empty($v['team_size'])): ?><span><i data-lucide="users"></i> <?= (int)$v['team_size'] ?> strong</span><?php endif; ?>
        <?php if ($v['website']): ?><span><i data-lucide="globe"></i> <a href="<?= e($v['website']) ?>" target="_blank" rel="noopener" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e(parse_url($v['website'], PHP_URL_HOST) ?: $v['website']) ?></a></span><?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="gp-grid">
  <div>
    <?php if (!empty($bio)): ?>
    <?php
      /* Collapse 3+ consecutive newlines into 2, then to paragraph breaks */
      $cleanBio = preg_replace("/(\r\n|\r|\n){2,}/", "\n\n", trim((string)$bio));
      $bioParas = array_filter(array_map('trim', explode("\n\n", $cleanBio)));
    ?>
    <div class="gp-panel">
      <div class="gp-panel-head"><i data-lucide="file-text"></i> About<?= $bioIsAuto ? ' <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.4);text-transform:none;letter-spacing:.4px">auto-generated · vendor will update soon</span>' : '' ?></div>
      <div style="line-height:1.75;font-size:.94rem;color:#1a1414;display:flex;flex-direction:column;gap:14px">
        <?php foreach ($bioParas as $para): ?>
          <?php /* Allow safe inline HTML only when it's our auto-generated text. User-provided bio stays escaped. */ ?>
          <p style="margin:0"><?= $bioIsAuto ? nl2br($para) : nl2br(e($para)) ?></p>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php foreach ([
        ['list' => $vendorProducts, 'title' => 'Our Products', 'icon' => 'package',   'kind' => 'product'],
        ['list' => $vendorServices, 'title' => 'Our Services', 'icon' => 'briefcase', 'kind' => 'service'],
    ] as $_section): ?>
      <?php if (!empty($_section['list'])): ?>
      <div class="gp-panel" style="margin-top:18px">
        <div class="gp-panel-head"><i data-lucide="<?= $_section['icon'] ?>"></i> <?= $_section['title'] ?> <span style="margin-left:auto;font-size:.7rem;color:rgba(26,20,20,.45);font-weight:600">(<?= count($_section['list']) ?>)</span></div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px">
          <?php foreach ($_section['list'] as $p): ?>
          <div style="background:#fff;border:1px solid rgba(44,106,84,.12);border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(44,106,84,.06);transition:all .25s ease;display:flex;flex-direction:column" onmouseover="this.style.transform='translateY(-3px)';this.style.boxShadow='0 12px 28px rgba(44,106,84,.14),0 0 0 1px rgba(192,101,74,.25)'" onmouseout="this.style.transform='';this.style.boxShadow='0 4px 12px rgba(44,106,84,.06)'">
            <div style="width:100%;aspect-ratio:1.6;background:linear-gradient(135deg,#f0ebe0,#FAF9F5);display:flex;align-items:center;justify-content:center;overflow:hidden">
              <?php if ($p['image_path']): ?>
                <img src="<?= e(uploadUrl($p['image_path'])) ?>" alt="<?= e($p['name']) ?>" style="width:100%;height:100%;object-fit:cover;display:block" onerror="this.style.display='none'">
              <?php else: ?>
                <i data-lucide="<?= $_section['icon'] ?>" style="width:42px;height:42px;color:rgba(44,106,84,.25)"></i>
              <?php endif; ?>
            </div>
            <div style="padding:14px 16px;flex:1;display:flex;flex-direction:column;gap:6px">
              <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.95rem;color:#1a1414;line-height:1.2;letter-spacing:-.1px"><?= e($p['name']) ?></div>
              <?php if ($p['price']): ?>
              <div style="display:inline-flex;align-items:center;width:fit-content;padding:3px 10px;border-radius:999px;background:linear-gradient(135deg,rgba(192,101,74,.12),rgba(192,101,74,.08));border:1px solid rgba(192,101,74,.3);color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.74rem;letter-spacing:.2px"><?= e($p['price']) ?></div>
              <?php endif; ?>
              <?php if ($p['description']): ?>
              <div style="font-size:.78rem;color:rgba(26,20,20,.6);line-height:1.45"><?= nl2br(e($p['description'])) ?></div>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>

    <?php if ($services): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="list-checks"></i> Services Offered <span style="margin-left:auto;font-size:.7rem;color:rgba(26,20,20,.45);font-weight:600">(<?= count($services) ?>)</span></div>
      <div style="display:flex;flex-wrap:wrap;gap:10px">
        <?php foreach ($services as $s): ?>
          <span class="gp-chip" style="background:rgba(44,106,84,.06);border-color:rgba(44,106,84,.2);color:#2c6a54;padding:8px 14px;font-size:.82rem"><?= e($s) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ── "Get a Quote" CTA — fills empty left column gracefully when vendor has minimal content ── -->
    <div class="gp-panel" style="margin-top:18px;background:linear-gradient(135deg,#FFFEFA 0%,#FFF4ED 100%);border-color:rgba(192,101,74,.25)">
      <div class="gp-panel-head" style="color:#c0654a"><i data-lucide="message-circle"></i> Interested in <?= e($v['category']) ?>?</div>
      <p style="margin:0 0 16px;font-size:.92rem;line-height:1.65;color:#1a1414">
        Reach out to <strong><?= e($v['name']) ?></strong> directly using the contact details on the right.
        <?php if (!empty($v['phone'])): ?>You can call them at <strong><?= e($v['phone']) ?></strong>, <?php endif; ?>
        <?php if (!empty($v['whatsapp'])): ?>WhatsApp them, <?php endif; ?>
        <?php if (!empty($v['email'])): ?>or drop them an email at <strong><?= e($v['email']) ?></strong>.<?php endif; ?>
      </p>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <?php if (!empty($v['phone'])): ?>
          <a href="tel:<?= e($v['phone']) ?>" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;background:#2c6a54;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;text-decoration:none;border-radius:10px;box-shadow:0 4px 12px rgba(44,106,84,.25);transition:transform .2s" onmouseover="this.style.transform='translateY(-1px)'" onmouseout="this.style.transform=''">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" style="width:14px;height:14px"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
            Call Now
          </a>
        <?php endif; ?>
        <?php if (!empty($v['whatsapp'])): ?>
          <a href="https://wa.me/<?= e(preg_replace('/\D/','',$v['whatsapp'])) ?>?text=<?= rawurlencode("Hi $v[name], I found you on GooseDock and would like to discuss $v[category] services.") ?>" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;background:#25d366;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;text-decoration:none;border-radius:10px;box-shadow:0 4px 12px rgba(37,211,102,.3);transition:transform .2s" onmouseover="this.style.transform='translateY(-1px)'" onmouseout="this.style.transform=''">
            <svg viewBox="0 0 24 24" fill="currentColor" style="width:14px;height:14px"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347"/></svg>
            WhatsApp
          </a>
        <?php endif; ?>
        <?php if (!empty($v['email'])): ?>
          <a href="mailto:<?= e($v['email']) ?>?subject=<?= rawurlencode("Inquiry via GooseDock — $v[category]") ?>" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;background:#fff;color:#c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;text-decoration:none;border:1.5px solid #c0654a;border-radius:10px;transition:all .2s" onmouseover="this.style.background='rgba(192,101,74,.06)'" onmouseout="this.style.background='#fff'">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="width:14px;height:14px"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 6 10 7 10-7"/></svg>
            Email
          </a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!empty($v['achievements'])): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="trophy"></i> Achievements</div>
      <p style="line-height:1.7;margin:0;font-size:.9rem;color:#1a1414"><?= nl2br(e($v['achievements'])) ?></p>
    </div>
    <?php endif; ?>

    <?php if (!empty($v['gallery'])): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="images"></i> Gallery</div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px">
        <?php foreach ($v['gallery'] as $g): ?>
          <a href="<?= e(uploadUrl($g['image_path'])) ?>" target="_blank" style="aspect-ratio:1;overflow:hidden;display:block;border:1px solid rgba(0,0,0,.08);transition:transform .2s" onmouseover="this.style.transform='scale(1.03)'" onmouseout="this.style.transform='scale(1)'">
            <img src="<?= e(uploadUrl($g['image_path'])) ?>" alt="" style="width:100%;height:100%;object-fit:cover;display:block" onerror="this.style.display='none'">
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="gp-panel">
      <div class="gp-panel-head"><i data-lucide="phone"></i> Contact</div>
      <dl class="gp-kv">
        <dt>Person</dt><dd><?= e($v['contact_person']) ?></dd>
        <?php if ($v['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e($v['phone']) ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($v['phone']) ?></a></dd><?php endif; ?>
        <?php if ($v['whatsapp']): ?><dt>WhatsApp</dt><dd><a href="https://wa.me/<?= e(preg_replace('/\D/','',$v['whatsapp'])) ?>" target="_blank" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($v['whatsapp']) ?></a></dd><?php endif; ?>
        <?php if ($v['email']): ?><dt>Email</dt><dd><a href="mailto:<?= e($v['email']) ?>" style="color:#2c6a54;font-weight:700;text-decoration:none"><?= e($v['email']) ?></a></dd><?php endif; ?>
      </dl>
    </div>

    <?php
      $shareUrl  = APP_URL . '/profile/vendor.php?id=' . $v['public_id'];
      $waMessage = "Check out {$v['name']} on GooseDock — " . $shareUrl;
      $waLink    = 'https://wa.me/?text=' . rawurlencode($waMessage);
    ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="share-2"></i> Share Profile</div>
      <div style="display:flex;align-items:center;gap:8px;background:rgba(44,106,84,.05);border:1px solid rgba(44,106,84,.15);padding:8px 10px;margin-bottom:10px">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;color:#c0654a;flex-shrink:0"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
        <input id="gp-share-url" type="text" readonly value="<?= e($shareUrl) ?>"
               style="flex:1;min-width:0;border:none;background:transparent;color:#2c6a54;font-family:'Inter',monospace;font-size:.74rem;font-weight:600;outline:none;overflow:hidden;text-overflow:ellipsis" onclick="this.select()">
        <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('gp-share-url').value);this.textContent='✓';setTimeout(()=>this.textContent='Copy',1500)"
                style="padding:4px 10px;background:#2c6a54;color:#fff;border:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;cursor:pointer;flex-shrink:0">Copy</button>
      </div>
      <a href="<?= e($waLink) ?>" target="_blank" rel="noopener"
         style="display:flex;align-items:center;justify-content:center;gap:8px;padding:10px 14px;background:#25d366;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;text-decoration:none;box-shadow:0 4px 12px rgba(37,211,102,.3);transition:all .2s;margin-bottom:12px" onmouseover="this.style.background='#1ebe57';this.style.transform='translateY(-1px)'" onmouseout="this.style.background='#25d366';this.style.transform='translateY(0)'">
        <svg viewBox="0 0 24 24" fill="currentColor" style="width:14px;height:14px"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347M12.05 21.785h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893A11.821 11.821 0 0 0 20.885 3.488"/></svg>
        Share on WhatsApp
      </a>
      <dl class="gp-kv">
        <dt>Listed</dt><dd><?= date('d M Y', strtotime($v['created_at'])) ?></dd>
        <dt>Category</dt><dd><?= e($v['category']) ?></dd>
      </dl>
    </div>

    <?php if ($coverage): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="globe-2"></i> Coverage</div>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($coverage as $cov): ?>
          <span class="gp-chip" style="background:rgba(0,0,0,.04);border-color:rgba(0,0,0,.12);color:#1a1414"><?= e($cov) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($certs): ?>
    <div class="gp-panel" style="margin-top:18px">
      <div class="gp-panel-head"><i data-lucide="award"></i> Certifications</div>
      <ul style="margin:0;padding:0 0 0 18px;font-size:.86rem;line-height:1.8;color:#1a1414">
        <?php foreach ($certs as $c): ?><li><?= e($c) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php profileFooter(); ?>
