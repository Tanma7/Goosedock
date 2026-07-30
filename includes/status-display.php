<?php
/**
 * GooseDock Status Display Component
 * Include this file to display latest status updates on any page
 * Usage: <?php include __DIR__ . '/../includes/status-display.php'; ?>
 */

declare(strict_types=1);

if (!isset($pdo)) {
    require_once __DIR__ . '/../config/db.php';
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}

// Fetch latest active statuses
$stmt = $pdo->prepare(
    "SELECT s.*, u.name as admin_name, COUNT(sv.id) as view_count
     FROM status_updates s
     LEFT JOIN users u ON s.admin_id = u.id
     LEFT JOIN status_views sv ON s.id = sv.status_id
     WHERE s.is_active = 1
     AND (s.expires_at IS NULL OR s.expires_at > NOW())
     GROUP BY s.id
     ORDER BY s.priority DESC, s.created_at DESC
     LIMIT 5"
);
$stmt->execute();
$statuses = $stmt->fetchAll();

// Mark current user as viewed (if logged in)
if (isLoggedIn() && !empty($statuses)) {
    $user_id = currentUserId();
    foreach ($statuses as $status) {
        $view_stmt = $pdo->prepare(
            "INSERT IGNORE INTO status_views (status_id, user_id) VALUES (?, ?)"
        );
        $view_stmt->execute([$status['id'], $user_id]);
    }
}
?>

<?php if (!empty($statuses)): ?>
<style>
  /* ── Status Feed ─────────────────────────────────────────── */
  .status-container {
    display: grid;
    gap: 10px;
    margin-bottom: 24px;
  }

  .status-item {
    background: #fff;
    border-radius: 14px;
    border: 1px solid rgba(0,0,0,.07);
    box-shadow:
      0 1px 0 rgba(255,255,255,.9) inset,
      0 2px 6px rgba(0,0,0,.04),
      0 6px 18px rgba(0,0,0,.05);
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 14px 16px;
    cursor: pointer;
    position: relative;
    overflow: hidden;
    transition: box-shadow .18s ease, transform .18s ease;
  }

  .status-item:hover {
    box-shadow:
      0 1px 0 rgba(255,255,255,.9) inset,
      0 4px 10px rgba(0,0,0,.06),
      0 12px 28px rgba(0,0,0,.08);
    transform: translateY(-2px);
  }

  /* left accent bar — colour per type */
  .status-item::before {
    content: '';
    position: absolute;
    left: 0; top: 0; bottom: 0;
    width: 4px;
    border-radius: 14px 0 0 14px;
  }
  .status-announcement::before { background: linear-gradient(180deg,#2c6a54,#2c6a54); }
  .status-update::before        { background: linear-gradient(180deg,#c0654a,#c0654a); }
  .status-alert::before         { background: linear-gradient(180deg,#ef4444,#b91c1c); }
  .status-info::before          { background: linear-gradient(180deg,#1b7a9e,#0d3d52); }

  /* ── Icon tile ───────────────────────────────────────────── */
  .status-icon {
    flex-shrink: 0;
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-left: 6px; /* clear the accent bar */
  }

  .status-announcement .status-icon { background: rgba(44,106,84,.10); }
  .status-update       .status-icon { background: rgba(192,101,74,.12); }
  .status-alert        .status-icon { background: rgba(220,38,38,.08); }
  .status-info         .status-icon { background: rgba(13,61,82,.10); }

  .status-icon svg { width: 18px; height: 18px; }
  .status-announcement .status-icon svg { stroke: #2c6a54; }
  .status-update       .status-icon svg { stroke: #c0654a; }
  .status-alert        .status-icon svg { stroke: #dc2626; }
  .status-info         .status-icon svg { stroke: #0d3d52; }

  /* ── Body ────────────────────────────────────────────────── */
  .status-body {
    flex: 1;
    min-width: 0;
  }

  .status-title-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 4px;
  }

  .status-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 700;
    font-size: 13.5px;
    color: #1a1a2e;
    line-height: 1.3;
  }

  /* ── Pill badge ──────────────────────────────────────────── */
  .status-badge-inline {
    display: inline-flex;
    align-items: center;
    padding: 2px 9px;
    border-radius:0;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .6px;
    text-transform: uppercase;
    font-family: 'Plus Jakarta Sans', sans-serif;
    line-height: 1.6;
    flex-shrink: 0;
  }

  .status-announcement .status-badge-inline {
    background: linear-gradient(135deg,#2c6a54 0%,#2c6a54 100%);
    color: #FAF9F5;
    border: 1px solid rgba(44,106,84,.30);
  }
  .status-update .status-badge-inline {
    background: linear-gradient(135deg,#c0654a 0%,#c0654a 100%);
    color: #FAF9F5;
    border: 1px solid rgba(176,80,48,.30);
  }
  .status-alert .status-badge-inline {
    background: linear-gradient(135deg,#ef4444 0%,#b91c1c 100%);
    color: #FAF9F5;
    border: 1px solid rgba(185,28,28,.30);
  }
  .status-info .status-badge-inline {
    background: linear-gradient(135deg,#1b7a9e 0%,#0d3d52 100%);
    color: #FAF9F5;
    border: 1px solid rgba(13,61,82,.30);
  }

  .status-text {
    font-size: 12.5px;
    color: #64748b;
    line-height: 1.45;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    margin-bottom: 6px;
  }

  /* ── Meta row ────────────────────────────────────────────── */
  .status-meta-inline {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 11px;
    color: #94a3b8;
    font-family: 'Inter', sans-serif;
  }

  .status-meta-inline span {
    display: flex;
    align-items: center;
    gap: 4px;
  }

  .status-meta-inline svg {
    width: 11px; height: 11px;
    stroke: #cbd5e1;
  }

  /* ── Priority dot ────────────────────────────────────────── */
  .status-badge-priority {
    display: inline-block;
    width: 7px; height: 7px;
    border-radius: 50%;
    flex-shrink: 0;
  }
  .priority-urgent .status-badge-priority { background: #dc2626; }
  .priority-high   .status-badge-priority { background: #f97316; }
  .priority-normal .status-badge-priority { background: #f59e0b; }
  .priority-low    .status-badge-priority { background: #10b981; }

  @media (max-width: 600px) {
    .status-item { flex-direction: column; gap: 10px; }
    .status-icon { margin-left: 6px; }
  }
</style>

<?php
/* ── SVG icon helper ─────────────────────────────────────────── */
function statusIcon(string $type): string {
    return match($type) {
        'announcement' =>
            '<svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
               <path d="M22 8.5c0 2.485-4.477 4.5-10 4.5S2 10.985 2 8.5 6.477 4 12 4s10 2.015 10 4.5Z"/>
               <path d="M2 8.5v4C2 14.985 6.477 17 12 17s10-2.015 10-4.5v-4"/>
               <path d="M2 12.5v3.5C2 18.433 6.477 20 12 20s10-1.567 10-4v-3.5"/>
             </svg>',
        'update' =>
            '<svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
               <path d="M21 12a9 9 0 1 1-9-9 9.75 9.75 0 0 1 6.74 2.74L21 3"/>
               <path d="M21 3v4h-4"/>
             </svg>',
        'alert' =>
            '<svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
               <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>
               <line x1="12" y1="9" x2="12" y2="13"/>
               <line x1="12" y1="17" x2="12.01" y2="17"/>
             </svg>',
        default =>
            '<svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
               <circle cx="12" cy="12" r="10"/>
               <line x1="12" y1="8" x2="12" y2="12"/>
               <line x1="12" y1="16" x2="12.01" y2="16"/>
             </svg>',
    };
}

/* ── Badge label map ─────────────────────────────────────────── */
$badgeLabel = [
    'announcement' => 'NEW',
    'update'       => 'UPDATE',
    'alert'        => 'ALERT',
    'info'         => 'INFO',
];
?>

<div class="status-container">
  <?php foreach ($statuses as $status):
    $sType  = htmlspecialchars($status['status_type']);
    $sPrio  = htmlspecialchars($status['priority']);
    $label  = $badgeLabel[$status['status_type']] ?? strtoupper($status['status_type']);
  ?>
    <div class="status-item status-<?= $sType ?> priority-<?= $sPrio ?>"
         onclick="viewStatus(<?= $status['id'] ?>)">

      <div class="status-icon">
        <?= statusIcon($status['status_type']) ?>
      </div>

      <div class="status-body">
        <div class="status-title-row">
          <span class="status-title"><?= htmlspecialchars($status['title']) ?></span>
          <span class="status-badge-inline"><?= $label ?></span>
        </div>

        <p class="status-text"><?= htmlspecialchars($status['content']) ?></p>

        <div class="status-meta-inline">
          <span>
            <span class="status-badge-priority"></span>
            <?= ucfirst($sPrio) ?>
          </span>
          <span>
            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/>
              <circle cx="12" cy="12" r="3"/>
            </svg>
            <?= (int)$status['view_count'] ?>
          </span>
          <span><?= htmlspecialchars(substr($status['admin_name'], 0, 15)) ?></span>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<script>
  function viewStatus(statusId) {
    fetch('<?= APP_URL ?>/api/status.php?action=get&id=' + statusId)
      .then(r => r.json())
      .then(data => {
        if (data.success) {
          const fd = new FormData();
          fd.append('action', 'view');
          fd.append('status_id', statusId);
          fetch('<?= APP_URL ?>/api/status.php', { method: 'POST', body: fd });
          showStatusModal(data.data);
        }
      })
      .catch(e => console.error('Error:', e));
  }

  function showStatusModal(status) {
    const typeColors = {
      announcement: { bg:'rgba(44,106,84,.08)', accent:'#2c6a54', pill:'linear-gradient(135deg,#2c6a54,#2c6a54)', pillText:'#FAF9F5', pillBorder:'rgba(44,106,84,.30)' },
      update:       { bg:'rgba(176,80,48,.07)', accent:'#c0654a', pill:'linear-gradient(135deg,#c0654a,#c0654a)', pillText:'#FAF9F5', pillBorder:'rgba(176,80,48,.30)' },
      alert:        { bg:'rgba(220,38,38,.06)', accent:'#b91c1c', pill:'linear-gradient(135deg,#ef4444,#b91c1c)', pillText:'#FAF9F5', pillBorder:'rgba(185,28,28,.30)' },
      info:         { bg:'rgba(13,61,82,.07)', accent:'#0d3d52', pill:'linear-gradient(135deg,#1b7a9e,#0d3d52)', pillText:'#FAF9F5', pillBorder:'rgba(13,61,82,.30)' },
    };
    const labels = { announcement:'NEW', update:'UPDATE', alert:'ALERT', info:'INFO' };
    const tc  = typeColors[status.status_type] || typeColors.info;
    const lbl = labels[status.status_type] || status.status_type.toUpperCase();

    const el = document.createElement('div');
    el.innerHTML = `
      <div style="position:fixed;inset:0;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;z-index:9999;backdrop-filter:blur(4px);" onclick="this.parentElement.remove()">
        <div style="background:#fff;border-radius:18px;padding:0;max-width:480px;width:92%;max-height:82vh;overflow:hidden;
                    box-shadow:0 4px 6px rgba(0,0,0,.05),0 20px 60px rgba(0,0,0,.18);" onclick="event.stopPropagation()">

          <!-- modal header -->
          <div style="background:${tc.bg};border-bottom:1px solid rgba(0,0,0,.07);padding:18px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;">
            <div style="display:flex;align-items:center;gap:10px;min-width:0;">
              <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:15px;color:#1a1a2e;line-height:1.3;">${status.title}</span>
              <span style="padding:2px 9px;border-radius:0;font-size:10px;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
                           font-family:'Plus Jakarta Sans',sans-serif;background:${tc.pill};color:${tc.pillText};border:1px solid ${tc.pillBorder};flex-shrink:0;">${lbl}</span>
            </div>
            <button onclick="this.closest('[style*=position]').remove()"
                    style="background:rgba(0,0,0,.06);border:none;border-radius:50%;width:30px;height:30px;cursor:pointer;font-size:18px;line-height:1;color:#64748b;flex-shrink:0;display:flex;align-items:center;justify-content:center;">&times;</button>
          </div>

          <!-- modal body -->
          <div style="padding:20px;overflow-y:auto;max-height:calc(82vh - 120px);">
            <p style="color:#4b5563;line-height:1.65;font-size:14px;margin:0 0 16px;">${status.content}</p>
            ${status.image_url ? `<img src="${status.image_url}" style="width:100%;border-radius:10px;margin-bottom:16px;max-height:260px;object-fit:cover;">` : ''}
            <div style="display:flex;align-items:center;gap:12px;padding-top:14px;border-top:1px solid #f1f5f9;font-size:12px;color:#94a3b8;">
              <span>By <strong style="color:#64748b;">${status.admin_name}</strong></span>
              <span>· ${status.view_count} views</span>
            </div>
          </div>

        </div>
      </div>`;
    document.body.appendChild(el);
  }
</script>

<?php endif; ?>
