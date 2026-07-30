<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';

$db = getDB();

/* Pagination */
$perPage = 6;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

/* Total count of published blogs */
$total  = (int)$db->query("SELECT COUNT(*) FROM blogs WHERE status='published'")->fetchColumn();
$pages  = max(1, (int)ceil($total / $perPage));
if ($page > $pages) $page = $pages;

/* Fetch current page */
$stmt = $db->prepare(
    "SELECT id, title, slug, excerpt, cover_image, category, published_at, view_count
     FROM blogs WHERE status='published'
     ORDER BY published_at DESC, id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute();
$blogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Page meta */
$pageTitle = 'Blog & Articles — GooseDock';
$pageDesc  = 'Insights, news, and guides on India\'s private security tender industry. Read the latest from GooseDock.';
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
.blog-shell{max-width:1180px;margin:0 auto;padding:48px 24px 80px}
.blog-hero{text-align:center;margin-bottom:42px;padding:0 16px}
.blog-eyebrow{display:inline-flex;align-items:center;gap:8px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:900;letter-spacing:2.4px;text-transform:uppercase;color:#c0654a;margin-bottom:14px}
.blog-eyebrow::before{display:none}
.blog-hero h1{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(2rem,4vw,3rem);font-weight:900;color:#1a1414;margin:0 0 12px;letter-spacing:-1.2px;line-height:1.1}
.blog-hero h1 em{font-style:italic;color:#c0654a}
.blog-hero p{font-size:.95rem;color:rgba(26,20,20,.65);max-width:600px;margin:0 auto;line-height:1.65}

.blog-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:22px;margin-bottom:36px}
.blog-card{background:#FFFEFA;border:1px solid rgba(44,106,84,.12);overflow:hidden;display:flex;flex-direction:column;text-decoration:none;color:inherit;transition:all .25s cubic-bezier(.4,0,.2,1);box-shadow:0 2px 6px rgba(44,106,84,.05)}
.blog-card:hover{transform:translateY(-4px);border-color:#c0654a;box-shadow:0 12px 26px rgba(44,106,84,.12),0 0 0 1px rgba(192,101,74,.2)}
/* Show full image (no crop). Letterboxed inside a 16:9-ish frame so cards stay aligned;
   any extra space is filled with the cream gradient background already on the wrapper. */
.blog-card-img{width:100%;aspect-ratio:1.7;background:linear-gradient(135deg,#f0ebe0,#FAF9F5);display:flex;align-items:center;justify-content:center;overflow:hidden;border-bottom:1px solid rgba(44,106,84,.08);position:relative}
.blog-card-img img{width:100%;height:100%;object-fit:contain;display:block;transition:transform .35s ease}
.blog-card:hover .blog-card-img img{transform:scale(1.04)}
.blog-card-img-empty{width:42px;height:42px;color:rgba(44,106,84,.25)}
.blog-card-cat{position:absolute;top:12px;left:12px;display:inline-flex;align-items:center;padding:4px 11px;background:#c0654a;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;box-shadow:0 2px 6px rgba(192,101,74,.32)}
.blog-card-body{padding:18px 20px;flex:1;display:flex;flex-direction:column;gap:8px}
.blog-card-meta{display:flex;align-items:center;gap:10px;font-size:.7rem;color:rgba(26,20,20,.5);font-weight:600;text-transform:uppercase;letter-spacing:.6px}
.blog-card-meta svg{width:11px;height:11px;color:#c0654a}
.blog-card-meta span{display:inline-flex;align-items:center;gap:4px}
.blog-card-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:800;color:#1a1414;line-height:1.25;letter-spacing:-.2px;margin:2px 0 4px}
.blog-card-excerpt{font-size:.86rem;color:rgba(26,20,20,.62);line-height:1.55;flex:1;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.blog-card-arrow{display:inline-flex;align-items:center;gap:6px;margin-top:8px;color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;transition:gap .25s}
.blog-card:hover .blog-card-arrow{gap:10px;color:#c0654a}

.blog-empty{text-align:center;padding:80px 20px;background:rgba(44,106,84,.04);border:1.5px dashed rgba(44,106,84,.18)}
.blog-empty svg{width:48px;height:48px;color:rgba(44,106,84,.35);margin-bottom:12px}
.blog-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.1rem;color:#2c6a54;margin:0 0 6px;font-weight:800}
.blog-empty p{font-size:.88rem;color:rgba(26,20,20,.6);margin:0}

/* Pagination */
.blog-pager{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;background:#FFFEFA;border:1px solid rgba(44,106,84,.12);flex-wrap:wrap;margin-top:30px}
.blog-pager-info{font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:700;color:#2c6a54}
.blog-pager-nav{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.blog-pager-btn{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#fff;border:1.5px solid rgba(44,106,84,.2);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;text-decoration:none;cursor:pointer;transition:all .2s;white-space:nowrap}
.blog-pager-btn:hover{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}
.blog-pager-btn.disabled{opacity:.4;pointer-events:none}
.blog-pager-num{min-width:34px;height:34px;padding:0 10px;display:inline-flex;align-items:center;justify-content:center;background:#fff;border:1.5px solid rgba(44,106,84,.18);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;text-decoration:none;transition:all .2s}
.blog-pager-num:hover{background:#fff5ec;border-color:#c0654a;color:#c0654a}
.blog-pager-num.active{background:#2c6a54;border-color:#2c6a54;color:#FAF9F5;cursor:default}
.blog-pager-num.active:hover{background:#2c6a54;color:#FAF9F5}
.blog-pager-dots{padding:0 4px;color:rgba(26,20,20,.4);font-weight:800}

@media(max-width:640px){
  .blog-grid{grid-template-columns:1fr;gap:16px}
  .blog-pager{flex-direction:column;align-items:stretch;text-align:center}
}
</style>

<main class="blog-shell">
  <header class="blog-hero">
    <div class="blog-eyebrow">Insights · Articles · News</div>
    <h1>GooseDock <em>Blog</em></h1>
    <p>Industry insights, security guides, and the latest news on India's private security tender platform.</p>
  </header>

  <?php if (empty($blogs)): ?>
    <div class="blog-empty">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      <h3>No articles yet</h3>
      <p>Check back soon — we'll be posting industry insights and platform updates.</p>
    </div>
  <?php else: ?>
    <div class="blog-grid">
      <?php foreach ($blogs as $b):
        $url = APP_URL . '/blog.php?slug=' . urlencode($b['slug']);
        $date = $b['published_at'] ? date('d M Y', strtotime($b['published_at'])) : '';
      ?>
      <a href="<?= $url ?>" class="blog-card">
        <div class="blog-card-img">
          <?php if (!empty($b['cover_image'])): ?>
            <img src="<?= APP_URL ?>/<?= htmlspecialchars($b['cover_image']) ?>" alt="<?= htmlspecialchars($b['title']) ?>">
          <?php else: ?>
            <svg class="blog-card-img-empty" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          <?php endif; ?>
          <?php if (!empty($b['category'])): ?><span class="blog-card-cat"><?= htmlspecialchars($b['category']) ?></span><?php endif; ?>
        </div>
        <div class="blog-card-body">
          <div class="blog-card-meta">
            <?php if ($date): ?><span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg> <?= $date ?></span><?php endif; ?>
            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg> <?= (int)$b['view_count'] ?> views</span>
          </div>
          <h2 class="blog-card-title"><?= htmlspecialchars($b['title']) ?></h2>
          <?php if (!empty($b['excerpt'])): ?>
            <p class="blog-card-excerpt"><?= htmlspecialchars($b['excerpt']) ?></p>
          <?php endif; ?>
          <span class="blog-card-arrow">Read article →</span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
    <nav class="blog-pager" aria-label="Pagination">
      <div class="blog-pager-info">
        Showing <?= ($offset + 1) ?>–<?= min($offset + $perPage, $total) ?> of <?= $total ?> article<?= $total !== 1 ? 's' : '' ?>
      </div>
      <div class="blog-pager-nav">
        <a href="?page=<?= max(1, $page - 1) ?>" class="blog-pager-btn <?= $page === 1 ? 'disabled' : '' ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:11px;height:11px"><polyline points="15 18 9 12 15 6"/></svg> Prev
        </a>
        <?php
          $pagesToShow = [];
          if ($pages <= 7) {
              for ($p = 1; $p <= $pages; $p++) $pagesToShow[] = $p;
          } else {
              $pagesToShow[] = 1;
              if ($page > 3) $pagesToShow[] = '…';
              for ($p = max(2, $page - 1); $p <= min($pages - 1, $page + 1); $p++) $pagesToShow[] = $p;
              if ($page < $pages - 2) $pagesToShow[] = '…';
              $pagesToShow[] = $pages;
          }
          foreach ($pagesToShow as $p):
            if ($p === '…'): ?>
              <span class="blog-pager-dots">…</span>
            <?php else: ?>
              <a href="?page=<?= $p ?>" class="blog-pager-num <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
            <?php endif;
          endforeach; ?>
        <a href="?page=<?= min($pages, $page + 1) ?>" class="blog-pager-btn <?= $page === $pages ? 'disabled' : '' ?>">
          Next <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:11px;height:11px"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
      </div>
    </nav>
    <?php endif; ?>
  <?php endif; ?>
</main>

</div><!-- /gd-public-shell -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
