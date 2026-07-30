<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') { redirect('blogs.php'); }

$db = getDB();
$stmt = $db->prepare("SELECT * FROM blogs WHERE slug = ? AND status='published' LIMIT 1");
$stmt->execute([$slug]);
$blog = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$blog) { http_response_code(404); die('Article not found.'); }

/* Increment view count */
$db->prepare("UPDATE blogs SET view_count = view_count + 1 WHERE id = ?")->execute([(int)$blog['id']]);

/* Related — 3 latest other posts */
$rel = $db->prepare("SELECT id, title, slug, cover_image, category, published_at FROM blogs WHERE status='published' AND id != ? ORDER BY published_at DESC LIMIT 3");
$rel->execute([(int)$blog['id']]);
$related = $rel->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = htmlspecialchars($blog['title']) . ' — GooseDock Blog';
$pageDesc  = htmlspecialchars((string)$blog['excerpt']) ?: 'Read on GooseDock — India\'s private security tender platform.';
$activeNav = '';
require_once __DIR__ . '/includes/header.php';
?>
<script>document.body.classList.add("has-public-rails");</script>
<div class="gd-public-shell">
<?php
include __DIR__ . "/includes/public-left-rail.php";
include __DIR__ . "/includes/public-right-rail.php";
?>

<style>
.bp-shell{max-width:820px;margin:0 auto;padding:36px 24px 80px}
.bp-back{display:inline-flex;align-items:center;gap:6px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:rgba(26,20,20,.6);text-decoration:none;margin-bottom:18px;transition:color .2s}
.bp-back:hover{color:#c0654a}
.bp-back svg{width:13px;height:13px}

.bp-meta{display:flex;align-items:center;gap:14px;font-size:.78rem;color:rgba(26,20,20,.55);font-weight:600;margin-bottom:14px;flex-wrap:wrap}
.bp-meta svg{width:13px;height:13px;color:#c0654a}
.bp-meta span{display:inline-flex;align-items:center;gap:6px}
.bp-cat-pill{display:inline-flex;align-items:center;padding:4px 11px;background:#c0654a;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase}

.bp-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(1.8rem,3.5vw,2.5rem);font-weight:900;color:#1a1414;margin:0 0 16px;line-height:1.2;letter-spacing:-.6px}
.bp-excerpt{font-size:1.08rem;color:rgba(26,20,20,.7);line-height:1.6;font-weight:500;margin:0 0 28px;font-style:italic;border-left:3px solid #c0654a;padding-left:14px}

/* Show the FULL image — no aspect-ratio crop, no object-fit:cover. Image renders at its natural ratio. */
.bp-cover{width:100%;height:auto;max-height:none;display:block;margin:0 0 32px;border:1px solid rgba(44,106,84,.1);background:#FAF9F5;object-fit:contain;border-radius:6px}

.bp-content{font-family:'Inter',sans-serif;font-size:1rem;color:#1a1414;line-height:1.8}
.bp-content h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.5rem;font-weight:800;color:#2c6a54;margin:36px 0 14px;letter-spacing:-.4px}
.bp-content h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.2rem;font-weight:800;color:#1a1414;margin:28px 0 10px}
.bp-content p{margin:0 0 18px;color:#3d2e26}
.bp-content ul,.bp-content ol{margin:0 0 18px;padding-left:24px;color:#3d2e26}
.bp-content li{margin-bottom:8px;line-height:1.7}
.bp-content a{color:#c0654a;font-weight:700;border-bottom:1px dashed rgba(192,101,74,.45);text-decoration:none;transition:all .2s}
.bp-content a:hover{color:#2c6a54;border-bottom-color:#2c6a54}
.bp-content blockquote{margin:22px 0;padding:14px 18px;background:rgba(192,101,74,.06);border-left:3px solid #c0654a;font-style:italic;color:#3d2e26}
.bp-content img{max-width:100%;height:auto;display:block;margin:20px 0;border:1px solid rgba(44,106,84,.1)}
.bp-content code{background:rgba(44,106,84,.07);padding:2px 6px;font-family:'Inter',monospace;font-size:.92em;color:#2c6a54}
.bp-content pre{background:#1a1414;color:#FAF9F5;padding:16px 18px;overflow-x:auto;font-size:.88rem;line-height:1.55;margin:18px 0}

.bp-tags{display:flex;flex-wrap:wrap;gap:6px;margin:30px 0 0;padding-top:24px;border-top:1px solid rgba(44,106,84,.1)}
.bp-tag{display:inline-flex;align-items:center;padding:4px 10px;background:rgba(44,106,84,.06);border:1px solid rgba(44,106,84,.18);color:#2c6a54;font-size:.7rem;font-weight:700;letter-spacing:.3px}

.bp-related{margin-top:50px;padding-top:32px;border-top:2px solid rgba(192,101,74,.25)}
.bp-related-head{font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:900;letter-spacing:1.6px;text-transform:uppercase;color:#c0654a;margin-bottom:18px}
.bp-related-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.bp-related-card{background:#FFFEFA;border:1px solid rgba(44,106,84,.12);text-decoration:none;color:inherit;display:flex;flex-direction:column;transition:all .2s}
.bp-related-card:hover{transform:translateY(-3px);border-color:#c0654a;box-shadow:0 10px 22px rgba(44,106,84,.1)}
.bp-related-img{aspect-ratio:1.7;background:linear-gradient(135deg,#f0ebe0,#FAF9F5);overflow:hidden}
.bp-related-img img{width:100%;height:100%;object-fit:contain}
.bp-related-body{padding:12px 14px}
.bp-related-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;color:#1a1414;line-height:1.3;letter-spacing:-.1px}
.bp-related-date{font-size:.7rem;color:rgba(26,20,20,.5);margin-top:4px}
</style>

<main class="bp-shell">
  <a href="<?= APP_URL ?>/blogs.php" class="bp-back">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Back to all articles
  </a>

  <div class="bp-meta">
    <?php if (!empty($blog['category'])): ?>
      <span class="bp-cat-pill"><?= htmlspecialchars($blog['category']) ?></span>
    <?php endif; ?>
    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg> <?= date('d F Y', strtotime((string)$blog['published_at'])) ?></span>
    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg> <?= (int)$blog['view_count'] ?> views</span>
  </div>

  <h1 class="bp-title"><?= htmlspecialchars($blog['title']) ?></h1>

  <?php if (!empty($blog['excerpt'])): ?>
    <p class="bp-excerpt"><?= htmlspecialchars($blog['excerpt']) ?></p>
  <?php endif; ?>

  <?php if (!empty($blog['cover_image'])): ?>
    <img src="<?= APP_URL ?>/<?= htmlspecialchars($blog['cover_image']) ?>" alt="<?= htmlspecialchars($blog['title']) ?>" class="bp-cover">
  <?php endif; ?>

  <article class="bp-content">
    <?= $blog['content'] /* admin-controlled HTML */ ?>
  </article>

  <?php if (!empty($blog['tags'])): ?>
    <div class="bp-tags">
      <?php foreach (array_filter(array_map('trim', explode(',', (string)$blog['tags']))) as $t): ?>
        <span class="bp-tag">#<?= htmlspecialchars($t) ?></span>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($related)): ?>
    <section class="bp-related">
      <div class="bp-related-head">Related articles</div>
      <div class="bp-related-grid">
        <?php foreach ($related as $r): ?>
        <a href="<?= APP_URL ?>/blog.php?slug=<?= urlencode($r['slug']) ?>" class="bp-related-card">
          <div class="bp-related-img">
            <?php if (!empty($r['cover_image'])): ?>
              <img src="<?= APP_URL ?>/<?= htmlspecialchars($r['cover_image']) ?>" alt="">
            <?php endif; ?>
          </div>
          <div class="bp-related-body">
            <div class="bp-related-title"><?= htmlspecialchars($r['title']) ?></div>
            <div class="bp-related-date"><?= date('d M Y', strtotime((string)$r['published_at'])) ?></div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</main>

</div><!-- /gd-public-shell -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
