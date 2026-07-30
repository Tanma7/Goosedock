<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('admin,manager');

$db   = getDB();
$user = currentUser();
$uid  = currentUserId();

$uploadsRoot = __DIR__ . '/../uploads/blogs';
if (!is_dir($uploadsRoot)) @mkdir($uploadsRoot, 0777, true);

/* ── Helpers ───────────────────────────────────────────── */
function blogSlug(string $title): string {
    $s = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $title));
    return trim($s, '-') . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
}

/* ── POST actions ──────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $title    = trim($_POST['title']    ?? '');
        $excerpt  = trim($_POST['excerpt']  ?? '');
        $content  = $_POST['content']  ?? '';
        $category = trim($_POST['category'] ?? 'General');
        $tags     = trim($_POST['tags']     ?? '');
        $status   = in_array($_POST['status'] ?? '', ['draft','published']) ? $_POST['status'] : 'draft';

        if ($title === '' || $content === '') {
            setFlash('danger', 'Title and content are required.');
            redirect('admin/blogs.php');
        }

        /* Cover image upload */
        $coverPath = null;
        if (!empty($_FILES['cover']['tmp_name']) && is_uploaded_file($_FILES['cover']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['cover']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','webp'], true)) {
                $name = 'blog_' . time() . '_' . random_int(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['cover']['tmp_name'], $uploadsRoot . '/' . $name)) {
                    $coverPath = 'uploads/blogs/' . $name;
                }
            }
        }

        if ($action === 'add') {
            $slug = blogSlug($title);
            $publishedAt = $status === 'published' ? date('Y-m-d H:i:s') : null;
            $stmt = $db->prepare("INSERT INTO blogs (title, slug, excerpt, content, cover_image, author_id, category, tags, status, published_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$title, $slug, $excerpt ?: null, $content, $coverPath, $uid, $category, $tags ?: null, $status, $publishedAt]);
            setFlash('success', 'Blog created' . ($status === 'published' ? ' & published.' : ' as draft.'));
        } else {
            $id = (int)($_POST['id'] ?? 0);
            /* If status changes draft→published, set published_at */
            $existing = $db->prepare("SELECT status, published_at, cover_image FROM blogs WHERE id = ?");
            $existing->execute([$id]);
            $exRow = $existing->fetch(PDO::FETCH_ASSOC);
            $publishedAt = $exRow['published_at'];
            if ($status === 'published' && empty($publishedAt)) $publishedAt = date('Y-m-d H:i:s');

            $sets = ['title=?','excerpt=?','content=?','category=?','tags=?','status=?','published_at=?'];
            $vals = [$title, $excerpt ?: null, $content, $category, $tags ?: null, $status, $publishedAt];
            if ($coverPath) {
                $sets[] = 'cover_image=?';
                $vals[] = $coverPath;
                if (!empty($exRow['cover_image'])) @unlink(__DIR__ . '/../' . $exRow['cover_image']);
            }
            $vals[] = $id;
            $db->prepare("UPDATE blogs SET " . implode(',', $sets) . " WHERE id=?")->execute($vals);
            setFlash('success', 'Blog updated.');
        }
        redirect('admin/blogs.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $r = $db->prepare("SELECT cover_image FROM blogs WHERE id = ?");
        $r->execute([$id]);
        $img = $r->fetchColumn();
        if ($img) @unlink(__DIR__ . '/../' . $img);
        $db->prepare("DELETE FROM blogs WHERE id = ?")->execute([$id]);
        setFlash('success', 'Blog deleted.');
        redirect('admin/blogs.php');
    }
}

/* ── Fetch blogs for table ─────────────────────────────── */
$blogs = $db->query("SELECT id, title, slug, status, category, view_count, published_at, created_at, cover_image FROM blogs ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

/* Edit mode? */
$editBlog = null;
$editId = (int)($_GET['edit'] ?? 0);
$mode = $_GET['action'] ?? '';
if ($mode === 'edit' && $editId > 0) {
    $st = $db->prepare("SELECT * FROM blogs WHERE id = ?");
    $st->execute([$editId]);
    $editBlog = $st->fetch(PDO::FETCH_ASSOC);
}

$flash = getFlash();
$activeNav = 'blogs';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Blogs — Admin — GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<meta name="theme-color" content="#2c6a54">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<style>
.b-shell{max-width:1200px;margin:0 auto;padding:24px 22px 80px}
.b-head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:22px}
.b-head h1{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.5rem;font-weight:900;color:#2c6a54;margin:0;letter-spacing:-.4px}
.b-head h1 em{font-style:italic;color:#c0654a}

.btn-add{display:inline-flex;align-items:center;gap:8px;padding:10px 20px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;border:1px solid #1f5742;border-bottom:3px solid #c0654a;text-decoration:none;cursor:pointer;transition:transform .15s,box-shadow .15s;box-shadow:0 4px 10px rgba(44,106,84,.25)}
.btn-add:hover{transform:translateY(-1px);box-shadow:0 6px 14px rgba(44,106,84,.4)}

.b-card{background:#fff;border:1px solid rgba(26,20,20,.1);padding:0;margin-bottom:18px;box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);overflow:hidden}
.b-card-head{font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:900;letter-spacing:1.1px;text-transform:uppercase;color:#FAF9F5;margin:0;padding:11px 22px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:3px solid #c0654a;display:flex;align-items:center;gap:8px}
.b-card-head svg{color:#FFD79E;filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.25))}
.b-card-body{padding:22px 26px}

.b-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.b-grid .full{grid-column:1/-1}
.b-field{display:flex;flex-direction:column;gap:6px}
.b-field label{font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;color:#2c6a54;text-transform:uppercase;letter-spacing:1.1px}
.b-field input,.b-field select,.b-field textarea{width:100%;padding:10px 13px;border:1.5px solid rgba(26,20,20,.15);background:#fff;border-radius:0;font-family:'Inter',sans-serif;font-size:.88rem;color:#1a1414;outline:none;transition:border-color .15s,box-shadow .15s}
.b-field textarea{resize:vertical;min-height:120px;font-family:inherit;line-height:1.5}
.b-field input:focus,.b-field select:focus,.b-field textarea:focus{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.14)}
.b-field .hint{font-size:.72rem;color:rgba(26,20,20,.5)}
.b-content-area{min-height:300px;font-family:'Inter',sans-serif;font-size:.95rem;line-height:1.6}
.b-cover-preview{margin-top:8px;max-width:240px}
.b-cover-preview img{width:100%;height:auto;border:1px solid rgba(44,106,84,.15)}

.b-actions{display:flex;gap:10px;margin-top:18px;padding-top:18px;border-top:1px dashed rgba(26,20,20,.12);flex-wrap:wrap}
.btn-save{display:inline-flex;align-items:center;gap:8px;padding:10px 22px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;border:1px solid #1f5742;border-bottom:3px solid #c0654a;cursor:pointer;transition:transform .15s,box-shadow .15s;box-shadow:0 4px 10px rgba(44,106,84,.25)}
.btn-save:hover{transform:translateY(-1px);box-shadow:0 6px 14px rgba(44,106,84,.4)}
.btn-cancel{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:#fff;color:#1a1414;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border:1px solid rgba(26,20,20,.18);cursor:pointer;text-decoration:none;transition:background .15s,color .15s,border-color .15s}
.btn-cancel:hover{background:#1a1414;color:#fff;border-color:#1a1414}

/* Table — editorial */
.b-table{width:100%;border-collapse:collapse;background:#fff;border:1px solid rgba(26,20,20,.1);box-shadow:0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03)}
.b-table thead th{padding:11px 14px;text-align:left;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;letter-spacing:1.1px;text-transform:uppercase;color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:2px solid #c0654a;white-space:nowrap}
.b-table tbody tr{border-bottom:1px dashed rgba(26,20,20,.1);transition:background .15s}
@media(min-width:721px){.b-table tbody tr:nth-child(even){background:#f6faf8}}
.b-table tbody tr:hover{background:#eef7f2;box-shadow:inset 3px 0 0 #2c6a54}
.b-table tbody tr:last-child{border-bottom:none}
.b-table td{padding:11px 14px;font-size:.84rem;vertical-align:middle}
.b-thumb{width:48px;height:34px;background:#f0ebe0;display:flex;align-items:center;justify-content:center;overflow:hidden;border:1px solid rgba(26,20,20,.1);flex-shrink:0}
.b-thumb img{width:100%;height:100%;object-fit:cover}
.b-thumb svg{width:18px;height:18px;color:rgba(44,106,84,.3)}
.b-status{display:inline-flex;align-items:center;padding:3px 9px;border-radius:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase}
.b-status.published{background:rgba(44,106,84,.08);color:#2c6a54;border:1px solid rgba(44,106,84,.28)}
.b-status.draft{background:rgba(217,119,6,.08);color:#d97706;border:1px solid rgba(217,119,6,.3)}
.b-cat{font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;color:#2c6a54;font-size:.78rem}
.b-views{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#1a1414;font-variant-numeric:tabular-nums}
.b-date{font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;color:rgba(26,20,20,.55);font-weight:600;white-space:nowrap}
.b-title-strong{font-family:'Plus Jakarta Sans',sans-serif;color:#1a1414;font-weight:800;letter-spacing:-.1px}
.b-row-actions{display:inline-flex;gap:6px}
.b-row-actions a,.b-row-actions button{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;background:#fff;border:1px solid rgba(26,20,20,.1);color:#2c6a54;border-radius:0;cursor:pointer;text-decoration:none;transition:transform .15s,box-shadow .15s,background .15s,color .15s,border-color .15s;box-shadow:0 1px 2px rgba(0,0,0,.03)}
.b-row-actions a:hover{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54;transform:translateY(-1px);box-shadow:0 4px 10px rgba(44,106,84,.2)}
.b-row-actions button{color:#dc2626;border-color:rgba(220,38,38,.25)}
.b-row-actions button:hover{background:#dc2626;color:#fff;border-color:#dc2626;transform:translateY(-1px);box-shadow:0 4px 10px rgba(220,38,38,.25)}
.b-row-actions svg{width:13px;height:13px}

@media(max-width:720px){.b-grid{grid-template-columns:1fr}.b-table{font-size:.78rem}.b-table thead{display:none}.b-table tr{display:block;border:1px solid rgba(44,106,84,.12);margin-bottom:10px;padding:10px}.b-table td{display:block;padding:6px 0;border:none}}

.b-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:54px 24px;color:rgba(26,20,20,.6);background:#fff;border:1px dashed rgba(44,106,84,.3);border-left:3px solid #2c6a54;box-shadow:0 1px 2px rgba(0,0,0,.03)}
.b-empty-icon{width:64px;height:64px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);border-bottom:3px solid #c0654a;display:flex;align-items:center;justify-content:center;margin-bottom:14px;box-shadow:0 6px 14px rgba(44,106,84,.18)}
.b-empty-icon svg{width:28px;height:28px;color:#FFD79E;filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25))}
.b-empty-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:900;color:#1a1414;margin-bottom:6px;letter-spacing:-.2px}
.b-empty p{font-family:'Inter',sans-serif;font-size:.84rem;color:rgba(26,20,20,.6);margin:0}
</style>
</head>
<body>
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle"><i data-lucide="menu" style="width:20px;height:20px"></i></button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Admin</div>
          <h1 class="gd-topbar-title">Blogs <span class="gd-topbar-accent">/</span> <em>Articles &amp; Insights</em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <div class="b-shell">

      <?php if ($flash): ?>
        <div style="display:flex;align-items:center;gap:10px;padding:11px 16px;font-family:'Inter',sans-serif;font-size:.86rem;font-weight:600;margin-bottom:16px;background:<?= $flash['type']==='success'?'rgba(44,106,84,.06)':'rgba(220,38,38,.05)' ?>;border:1px solid <?= $flash['type']==='success'?'rgba(44,106,84,.25)':'rgba(220,38,38,.22)' ?>;border-left:3px solid <?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;color:#1a1414;">
          <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;color:<?= $flash['type']==='success'?'#2c6a54':'#dc2626' ?>;"></i>
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>

      <div class="b-head">
        <h1><i data-lucide="newspaper" style="width:22px;height:22px;vertical-align:-4px;color:#c0654a"></i> Blog <em>Articles</em></h1>
        <?php if ($mode !== 'edit' && $mode !== 'add'): ?>
          <a href="?action=add" class="btn-add"><i data-lucide="plus" style="width:13px;height:13px"></i> New Article</a>
        <?php else: ?>
          <a href="<?= APP_URL ?>/admin/blogs.php" class="btn-cancel"><i data-lucide="arrow-left" style="width:13px;height:13px"></i> Back to list</a>
        <?php endif; ?>
      </div>

      <?php if ($mode === 'add' || $mode === 'edit'): ?>
        <!-- Add / Edit form -->
        <form method="POST" enctype="multipart/form-data" class="b-card">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="<?= $mode === 'edit' ? 'edit' : 'add' ?>">
          <?php if ($editBlog): ?><input type="hidden" name="id" value="<?= (int)$editBlog['id'] ?>"><?php endif; ?>

          <div class="b-card-head"><i data-lucide="<?= $mode === 'edit' ? 'pencil' : 'plus-circle' ?>" style="width:14px;height:14px"></i> <?= $mode === 'edit' ? 'Edit Blog' : 'New Blog Post' ?></div>

          <div class="b-card-body">
          <div class="b-grid">
            <div class="b-field full">
              <label>Title *</label>
              <input type="text" name="title" required maxlength="300" value="<?= e($editBlog['title'] ?? '') ?>" placeholder="The Future of Anonymous Bidding in Indian Security Tenders">
            </div>
            <div class="b-field">
              <label>Category</label>
              <select name="category">
                <?php foreach (['General','Industry News','Guides','Platform Updates','Case Studies','Insights'] as $cat): ?>
                  <option value="<?= e($cat) ?>" <?= ($editBlog['category'] ?? '') === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="b-field">
              <label>Status</label>
              <select name="status">
                <option value="draft" <?= ($editBlog['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
                <option value="published" <?= ($editBlog['status'] ?? '') === 'published' ? 'selected' : '' ?>>Publish</option>
              </select>
            </div>
            <div class="b-field full">
              <label>Excerpt <span class="hint" style="text-transform:none;letter-spacing:0;font-weight:500">(short summary, max 500 chars)</span></label>
              <textarea name="excerpt" rows="2" maxlength="500" placeholder="A brief summary that appears in listings and previews..."><?= e($editBlog['excerpt'] ?? '') ?></textarea>
            </div>
            <div class="b-field full">
              <label>Content *</label>
              <textarea name="content" class="b-content-area" required placeholder="Full article body. HTML allowed: <h2>, <h3>, <p>, <ul>, <li>, <a>, <blockquote>, <img>, <strong>, <em>, <code>, <pre>"><?= e($editBlog['content'] ?? '') ?></textarea>
              <span class="hint">HTML supported. Use &lt;h2&gt; for sections, &lt;p&gt; for paragraphs.</span>
            </div>
            <div class="b-field">
              <label>Tags <span class="hint" style="text-transform:none;letter-spacing:0;font-weight:500">(comma-separated)</span></label>
              <input type="text" name="tags" value="<?= e($editBlog['tags'] ?? '') ?>" placeholder="security, psara, tender, india">
            </div>
            <div class="b-field">
              <label>Cover Image</label>
              <?php if (!empty($editBlog['cover_image'])): ?>
                <div class="b-cover-preview"><img src="<?= APP_URL ?>/<?= e($editBlog['cover_image']) ?>" alt=""></div>
              <?php endif; ?>
              <input type="file" name="cover" accept="image/*">
              <span class="hint">JPG/PNG/WebP · 1.7:1 aspect ratio recommended</span>
            </div>
          </div>

          <div class="b-actions">
            <button type="submit" class="btn-save"><i data-lucide="save" style="width:13px;height:13px"></i> <?= $mode === 'edit' ? 'Save Changes' : 'Publish' ?></button>
            <a href="<?= APP_URL ?>/admin/blogs.php" class="btn-cancel">Cancel</a>
          </div>
          </div><!-- /b-card-body -->
        </form>

      <?php else: ?>
        <!-- Listing table -->
        <?php if (empty($blogs)): ?>
          <div class="b-empty">
            <div class="b-empty-icon"><i data-lucide="newspaper"></i></div>
            <div class="b-empty-title">No articles yet</div>
            <p>Click <strong>New Article</strong> at the top right to write your first blog post.</p>
          </div>
        <?php else: ?>
          <table class="b-table">
            <thead>
              <tr>
                <th>Cover</th>
                <th>Title</th>
                <th>Category</th>
                <th>Status</th>
                <th>Views</th>
                <th>Published</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($blogs as $b): ?>
              <tr>
                <td>
                  <div class="b-thumb">
                    <?php if (!empty($b['cover_image'])): ?>
                      <img src="<?= APP_URL ?>/<?= e($b['cover_image']) ?>" alt="">
                    <?php else: ?>
                      <i data-lucide="image"></i>
                    <?php endif; ?>
                  </div>
                </td>
                <td><span class="b-title-strong"><?= e($b['title']) ?></span></td>
                <td><span class="b-cat"><?= e($b['category']) ?></span></td>
                <td><span class="b-status <?= e($b['status']) ?>"><?= e($b['status'] === 'published' ? 'Publish' : ucfirst($b['status'])) ?></span></td>
                <td><span class="b-views"><?= (int)$b['view_count'] ?></span></td>
                <td><span class="b-date"><?= $b['published_at'] ? date('d M Y', strtotime((string)$b['published_at'])) : '—' ?></span></td>
                <td>
                  <div class="b-row-actions">
                    <?php if ($b['status'] === 'published'): ?>
                      <a href="<?= APP_URL ?>/blog.php?slug=<?= urlencode($b['slug']) ?>" target="_blank" title="View"><i data-lucide="eye"></i></a>
                    <?php endif; ?>
                    <a href="?action=edit&edit=<?= (int)$b['id'] ?>" title="Edit"><i data-lucide="pencil"></i></a>
                    <form method="POST" style="display:inline" onsubmit="return confirm('Delete this article? This cannot be undone.')">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                      <button type="submit" title="Delete"><i data-lucide="trash-2"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      <?php endif; ?>

      </div>
    </div>
  </div>
</div>
<script>if(typeof lucide!=='undefined')lucide.createIcons();</script>
</body>
</html>
