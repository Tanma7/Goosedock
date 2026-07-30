<?php
/**
 * GooseDock — Status Stories Bar
 * Instagram-style circular story avatars for dashboards.
 * Included inside the topbar/header area of each dashboard.
 */

declare(strict_types=1);

// Ensure config + session are available (safe to call multiple times)
if (!defined('DB_HOST')) {
    require_once dirname(__FILE__) . '/../config/config.php';
}
if (!function_exists('getDB')) {
    require_once dirname(__FILE__) . '/../config/db.php';
}
if (!function_exists('isLoggedIn')) {
    require_once dirname(__FILE__) . '/../config/auth.php';
}

$_storiesError = null;
$statuses      = [];

try {
    $db = getDB();

    // Get current logged-in user id (0 = guest / fallback)
    $currentUserId = (function_exists('isLoggedIn') && isLoggedIn() && function_exists('currentUserId'))
        ? (int)currentUserId()
        : 0;

    $stmt = $db->prepare(
        "SELECT
            s.id,
            s.title,
            s.content,
            s.status_type,
            s.priority,
            s.created_at,
            s.image_url,
            u.name  AS admin_name,
            COUNT(DISTINCT sv_all.id) AS view_count,
            MAX(CASE WHEN sv_me.user_id IS NOT NULL THEN 1 ELSE 0 END) AS has_viewed
         FROM status_updates s
         LEFT JOIN users u          ON u.id = s.admin_id
         LEFT JOIN status_views sv_all ON sv_all.status_id = s.id
         LEFT JOIN status_views sv_me  ON sv_me.status_id = s.id AND sv_me.user_id = ?
         WHERE s.is_active = 1
           AND (s.expires_at IS NULL OR s.expires_at > NOW())
         GROUP BY s.id, s.title, s.content, s.status_type, s.priority, s.created_at, s.image_url, u.name
         ORDER BY s.priority DESC, s.created_at DESC
         LIMIT 10"
    );
    $stmt->execute([$currentUserId]);
    $statuses = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $_storiesError = $e->getMessage();
    $statuses      = [];
}

// In development mode show what went wrong so it's easy to debug
if (!empty($_storiesError) && defined('APP_ENV') && APP_ENV === 'development'):
?>
<div style="background:#FEF2F2;border:1px solid #FCA5A5;border-radius:8px;padding:8px 12px;font-size:12px;color:#DC2626;margin:4px 16px;">
  ⚠ Status stories error: <?= htmlspecialchars($_storiesError) ?>
</div>
<?php endif; ?>

<?php if (!empty($statuses)): ?>
<style>
/* ── Stories bar ──────────────────────────────────────────── */
.gd-stories-bar {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 0 20px;
  overflow-x: auto;
  overflow-y: hidden;
  scrollbar-width: none;
  -ms-overflow-style: none;
  flex-shrink: 0;
}
.gd-stories-bar::-webkit-scrollbar { display: none; }

.gd-story {
  position: relative;
  flex-shrink: 0;
  cursor: pointer;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  transition: transform .2s;
}
.gd-story:hover { transform: scale(1.1); }

/* Ring — unread = gradient, viewed = grey */
.gd-story-ring {
  width: 58px; height: 58px;
  border-radius: 50%;
  padding: 2.5px;
  background: #E2E8F0;       /* default = viewed / grey */
  transition: background .3s;
}
.gd-story.unread .gd-story-ring {
  background: linear-gradient(135deg, #2c6a54 0%, #2c6a54 100%);
  animation: ringPulse 2.5s ease-in-out infinite;
}
@keyframes ringPulse {
  0%,100% { box-shadow: 0 0 0 0   rgba(44,106,84,.6); }
  50%      { box-shadow: 0 0 0 5px rgba(44,106,84,.0); }
}

.gd-story-avatar {
  width: 100%; height: 100%;
  border-radius: 50%;
  background: linear-gradient(135deg, #2c6a54 0%, #3B82F6 100%);
  border: 2.5px solid #fff;
  display: flex; align-items: center; justify-content: center;
  color: #fff;
  font-weight: 700; font-size: 20px;
  font-family: 'Outfit', sans-serif;
  overflow: hidden;
  user-select: none;
}

.gd-story-label {
  font-size: 10px; font-weight: 500;
  color: #64748B;
  white-space: nowrap;
  max-width: 60px;
  overflow: hidden; text-overflow: ellipsis;
  text-align: center;
  font-family: 'DM Sans', sans-serif;
}
.gd-story.unread .gd-story-label { color: #2c6a54; font-weight: 700; }

/* Tooltip on hover */
.gd-story-tip {
  position: absolute;
  bottom: calc(100% + 8px);
  left: 50%; transform: translateX(-50%);
  background: #1A1A2E; color: #fff;
  font-size: 12px; font-weight: 600;
  padding: 5px 10px; border-radius: 6px;
  white-space: nowrap;
  pointer-events: none;
  opacity: 0; transition: opacity .2s;
  z-index: 20;
  font-family: 'DM Sans', sans-serif;
}
.gd-story-tip::after {
  content: '';
  position: absolute; top: 100%; left: 50%; transform: translateX(-50%);
  border: 5px solid transparent;
  border-top-color: #1A1A2E;
}
.gd-story:hover .gd-story-tip { opacity: 1; }

/* ── Story modal ──────────────────────────────────────────── */
.gd-story-modal-overlay {
  display: none;
  position: fixed; inset: 0;
  background: rgba(0,0,0,.72);
  backdrop-filter: blur(6px);
  z-index: 9000;
  align-items: center; justify-content: center;
  padding: 16px;
}
.gd-story-modal-overlay.open { display: flex; }

.gd-story-modal {
  background: #fff;
  border-radius: 20px;
  width: 100%; max-width: 480px;
  max-height: 90vh; overflow-y: auto;
  box-shadow: 0 32px 80px rgba(0,0,0,.12);
  animation: modalIn .25s ease;
}
@keyframes modalIn {
  from { transform: scale(.92); opacity: 0; }
  to   { transform: scale(1);   opacity: 1; }
}

.gd-story-modal-head {
  display: flex; justify-content: space-between; align-items: center;
  padding: 16px 20px;
  border-bottom: 1px solid #F1F5F9;
}
.gd-story-admin { display: flex; align-items: center; gap: 10px; }
.gd-story-admin-av {
  width: 38px; height: 38px;
  border-radius: 50%;
  background: linear-gradient(135deg,#2c6a54,#2c6a54);
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-weight: 700; font-size: 15px;
  font-family: 'Outfit', sans-serif;
}
.gd-story-admin-name { font-weight: 700; font-size: 14px; }
.gd-story-admin-date { font-size: 12px; color: #94A3B8; }
.gd-story-close-btn {
  background: none; border: 1px solid #E2E8F0;
  border-radius: 8px; width: 32px; height: 32px;
  cursor: pointer; font-size: 20px; color: #94A3B8;
  display: flex; align-items: center; justify-content: center;
  transition: all .2s;
}
.gd-story-close-btn:hover { background: #EF4444; color: #fff; border-color: #EF4444; }

.gd-story-modal-body { padding: 20px 24px 8px; }
.gd-story-modal-title {
  font-size: 20px; font-weight: 700;
  font-family: 'Outfit', sans-serif;
  color: #1A1A2E; margin-bottom: 10px; line-height: 1.3;
}
.gd-story-modal-text {
  font-size: 14px; color: #64748B; line-height: 1.65;
  white-space: pre-wrap;
}
.gd-story-modal-img {
  width: 100%; border-radius: 12px;
  margin: 16px 0; max-height: 360px;
  object-fit: cover;
}
.gd-story-modal-foot {
  display: flex; justify-content: space-between; align-items: center;
  padding: 12px 24px 16px;
  color: #94A3B8; font-size: 12px;
}
.gd-story-type-badge {
  padding: 4px 12px; border-radius: 20px;
  font-size: 11px; font-weight: 700;
  text-transform: uppercase; letter-spacing: .5px;
}
.badge-announcement { background:rgba(44,106,84,.12); color:#2c6a54; }
.badge-update       { background:rgba(16,185,129,.12);  color:#10B981; }
.badge-alert        { background:rgba(245,158,11,.12);  color:#F59E0B; }
.badge-info         { background:rgba(99,102,241,.12);  color:#6366F1; }

@media(max-width:768px){
  .gd-stories-bar { gap:10px; padding:0 12px; }
  .gd-story-ring  { width:50px; height:50px; }
  .gd-story-avatar{ font-size:17px; }
  .gd-story-label { display:none; }
}
</style>

<div class="gd-stories-bar" id="gdStoriesBar">
<?php foreach ($statuses as $story):
    $initial    = strtoupper(mb_substr($story['admin_name'] ?? 'A', 0, 1));
    $unread     = !(bool)$story['has_viewed'];
    // Show status title under the circle (truncated)
    $shortTitle = mb_strlen($story['title']) > 9
        ? mb_substr($story['title'], 0, 8) . '…'
        : $story['title'];
?>
  <div class="gd-story <?= $unread ? 'unread' : '' ?>"
       onclick="gdViewStory(<?= (int)$story['id'] ?>)"
       id="gd-story-<?= $story['id'] ?>">

    <div class="gd-story-ring">
      <div class="gd-story-avatar"><?= htmlspecialchars($initial) ?></div>
    </div>

    <div class="gd-story-label"><?= htmlspecialchars($shortTitle) ?></div>

    <div class="gd-story-tip">
      <?= htmlspecialchars($story['title']) ?>
      <?php if ($unread): ?> · New<?php endif; ?>
    </div>

  </div>
<?php endforeach; ?>
</div>

<!-- Story viewer modal -->
<div class="gd-story-modal-overlay" id="gdStoryModal"
     onclick="if(event.target===this)gdCloseStory()">
  <div class="gd-story-modal">
    <div class="gd-story-modal-head">
      <div class="gd-story-admin">
        <div class="gd-story-admin-av" id="gdModalAv"></div>
        <div>
          <div class="gd-story-admin-name" id="gdModalAdminName"></div>
          <div class="gd-story-admin-date" id="gdModalDate"></div>
        </div>
      </div>
      <button class="gd-story-close-btn" onclick="gdCloseStory()">×</button>
    </div>
    <div class="gd-story-modal-body">
      <div class="gd-story-modal-title" id="gdModalTitle"></div>
      <img id="gdModalImg" class="gd-story-modal-img" src="" alt="" style="display:none;">
      <p  class="gd-story-modal-text"  id="gdModalText"></p>
    </div>
    <div class="gd-story-modal-foot">
      <span class="gd-story-type-badge" id="gdModalBadge"></span>
      <span id="gdModalMeta"></span>
    </div>
  </div>
</div>

<script>
(function(){
  const APP_URL  = '<?= APP_URL ?>';
  const CSRF_KEY = '<?= CSRF_TOKEN_NAME ?>';
  const CSRF     = '<?= csrfToken() ?>';

  // Embed story data directly to avoid an extra fetch on open
  const storyCache = {
    <?php foreach ($statuses as $story): ?>
    <?= (int)$story['id'] ?>: {
      id:         <?= (int)$story['id'] ?>,
      title:      <?= json_encode($story['title']) ?>,
      content:    <?= json_encode($story['content']) ?>,
      status_type:<?= json_encode($story['status_type']) ?>,
      admin_name: <?= json_encode($story['admin_name'] ?? 'Admin') ?>,
      created_at: <?= json_encode($story['created_at']) ?>,
      view_count: <?= (int)$story['view_count'] ?>,
      image_url:  <?php
        // Normalise image URL: stored as '/uploads/file.jpg' → full URL
        $imgUrl = $story['image_url'] ?? '';
        if ($imgUrl && str_starts_with($imgUrl, '/')) {
            $imgUrl = APP_URL . $imgUrl;
        }
        echo json_encode($imgUrl);
      ?>,
    },
    <?php endforeach; ?>
  };

  window.gdViewStory = function(id) {
    const s = storyCache[id];
    if (!s) return;

    const initial = s.admin_name.charAt(0).toUpperCase();
    document.getElementById('gdModalAv').textContent        = initial;
    document.getElementById('gdModalAdminName').textContent = s.admin_name;
    document.getElementById('gdModalDate').textContent      =
      new Date(s.created_at).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'});
    document.getElementById('gdModalTitle').textContent = s.title;
    document.getElementById('gdModalText').textContent  = s.content;

    const img = document.getElementById('gdModalImg');
    if (s.image_url) {
      img.src   = s.image_url;
      img.style.display = 'block';
    } else {
      img.style.display = 'none';
    }

    const typeLabels = {
      announcement:'📢 Announcement', update:'🔄 Update',
      alert:'⚠️ Alert', info:'ℹ️ Info'
    };
    const badge = document.getElementById('gdModalBadge');
    badge.textContent = typeLabels[s.status_type] || s.status_type;
    badge.className   = 'gd-story-type-badge badge-' + s.status_type;

    document.getElementById('gdModalMeta').textContent =
      '👁 ' + s.view_count + ' view' + (s.view_count !== 1 ? 's' : '');

    /* Move modal to body to escape any ancestor transform/filter containing block */
    var _m = document.getElementById('gdStoryModal');
    if (_m && _m.parentNode !== document.body) document.body.appendChild(_m);
    _m.classList.add('open');

    // Mark as read in UI immediately
    const el = document.getElementById('gd-story-' + id);
    if (el) el.classList.remove('unread');

    // Record view on server (fire-and-forget)
    const fd = new FormData();
    fd.append('action', 'view');
    fd.append('status_id', id);
    fd.append(CSRF_KEY, CSRF);
    fetch(APP_URL + '/api/status.php', { method:'POST', body:fd }).catch(()=>{});
  };

  window.gdCloseStory = function() {
    document.getElementById('gdStoryModal').classList.remove('open');
  };

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') gdCloseStory();
  });
})();
</script>

<?php endif; /* empty($statuses) */ ?>
