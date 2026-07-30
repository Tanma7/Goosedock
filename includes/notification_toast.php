<?php
/**
 * GooseDock — Admin Notification Toast System
 * Include once per page (idempotent via static guard).
 * Fetches the most recent unread admin notification and displays
 * a toast popup (top-right, slide+fade, 5s auto-dismiss).
 *
 * Depends on: auth.php loaded, notif_count.php loaded, lucide available.
 */
declare(strict_types=1);
if (defined('_GD_NOTIF_TOAST')) return;
define('_GD_NOTIF_TOAST', true);

$_toastRole = currentRole();
if (!in_array($_toastRole, ['client', 'agency'])) return;

$_toastDb  = getDB();
$_toastUid = currentUserId();
if (!$_toastUid) return;

/* Fetch up to 3 unread admin notifications for this user */
try {
    $_toastStmt = $_toastDb->prepare(
        "SELECT n.id, n.title, n.message, n.msg_type, n.is_pinned
         FROM admin_notifications n
         JOIN admin_notification_recipients r ON r.notification_id = n.id
         WHERE r.client_id = ? AND r.is_read = 0 AND r.is_dismissed = 0
           AND n.status = 'sent' AND n.is_popup = 1
           AND (n.scheduled_at IS NULL OR n.scheduled_at <= NOW())
         ORDER BY FIELD(n.msg_type,'alert','warning','success','information','normal'), n.created_at DESC
         LIMIT 3"
    );
    $_toastStmt->execute([$_toastUid]);
    $_toastItems = $_toastStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\Exception $_e) {
    $_toastItems = [];
}

if (empty($_toastItems)) return;

$_toastJson = json_encode($_toastItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
$_toastCsrf = csrfToken();
$_toastApiUrl = APP_URL . '/api/admin_notifications.php';
$_toastViewUrl = APP_URL . '/notifications.php';
?>
<!-- GooseDock Notification Toast System -->
<div id="gdToastStack" style="
  position:fixed;top:18px;right:18px;z-index:99999;
  display:flex;flex-direction:column;gap:10px;
  pointer-events:none;
  max-width:360px;width:calc(100vw - 36px);
"></div>

<style>
.gd-toast {
  background:#fff;
  border:1px solid rgba(0,0,0,.1);
  border-radius:10px;
  box-shadow:0 8px 30px rgba(0,0,0,.14),0 2px 8px rgba(0,0,0,.08);
  overflow:hidden;
  pointer-events:all;
  transform:translateX(110%);
  opacity:0;
  transition:transform .35s cubic-bezier(.22,1,.36,1), opacity .3s ease;
  will-change:transform,opacity;
  position:relative;
}
.gd-toast.gd-toast-in {
  transform:translateX(0);
  opacity:1;
}
.gd-toast.gd-toast-out {
  transform:translateX(110%);
  opacity:0;
}
.gd-toast-bar {
  height:3px;
  width:100%;
  transition:width linear;
}
.gd-toast-bar-success     { background:linear-gradient(90deg,#10B981,#059669); }
.gd-toast-bar-information { background:linear-gradient(90deg,#3B82F6,#2563EB); }
.gd-toast-bar-normal      { background:linear-gradient(90deg,#3B82F6,#2563EB); }
.gd-toast-bar-warning     { background:linear-gradient(90deg,#D97706,#B45309); }
.gd-toast-bar-alert       { background:linear-gradient(90deg,#DC2626,#991B1B); }
.gd-toast-inner {
  display:flex;align-items:flex-start;gap:12px;
  padding:13px 14px 12px;
}
.gd-toast-icon {
  width:34px;height:34px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;
  flex-shrink:0;
}
.gd-toast-icon-success     { background:rgba(16,185,129,.12);color:#10B981; }
.gd-toast-icon-information { background:rgba(59,130,246,.12);color:#3B82F6; }
.gd-toast-icon-normal      { background:rgba(59,130,246,.12);color:#3B82F6; }
.gd-toast-icon-warning     { background:rgba(217,119,6,.12); color:#D97706; }
.gd-toast-icon-alert       { background:rgba(220,38,38,.12); color:#DC2626; }
.gd-toast-body { flex:1;min-width:0; }
.gd-toast-title {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.84rem;font-weight:800;color:#1a1414;
  margin:0 0 3px;line-height:1.3;
  overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
}
.gd-toast-msg {
  font-family:'Inter',sans-serif;
  font-size:.78rem;line-height:1.5;color:rgba(26,20,20,.68);
  display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;
  overflow:hidden;
  margin:0 0 8px;
}
.gd-toast-actions {
  display:flex;align-items:center;gap:6px;flex-wrap:wrap;
}
.gd-toast-btn {
  display:inline-flex;align-items:center;gap:4px;
  padding:4px 10px;
  border-radius:5px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;
  cursor:pointer;border:none;transition:all .14s;
  text-decoration:none;
}
.gd-toast-btn-read {
  background:rgba(44,106,84,.1);color:#2c6a54;border:1px solid rgba(44,106,84,.25);
}
.gd-toast-btn-read:hover { background:#2c6a54;color:#fff; }
.gd-toast-btn-view {
  background:rgba(26,20,20,.06);color:rgba(26,20,20,.6);border:1px solid rgba(26,20,20,.12);
}
.gd-toast-btn-view:hover { background:#1a1414;color:#fff; }
.gd-toast-btn-dismiss {
  background:transparent;color:rgba(26,20,20,.35);border:1px solid transparent;
  margin-left:auto;
}
.gd-toast-btn-dismiss:hover { color:#dc2626;border-color:rgba(220,38,38,.2); }
.gd-toast-close {
  position:absolute;top:9px;right:9px;
  width:22px;height:22px;
  display:flex;align-items:center;justify-content:center;
  background:transparent;border:none;cursor:pointer;
  color:rgba(26,20,20,.3);border-radius:4px;
  transition:all .14s;
}
.gd-toast-close:hover { background:rgba(26,20,20,.08);color:rgba(26,20,20,.7); }
@media(max-width:480px) {
  #gdToastStack { top:10px;right:10px;max-width:calc(100vw - 20px); }
}
</style>

<script>
(function () {
  var NOTIFS   = <?= $_toastJson ?>;
  var API_URL  = <?= json_encode($_toastApiUrl) ?>;
  var VIEW_URL = <?= json_encode($_toastViewUrl) ?>;
  var CSRF     = <?= json_encode($_toastCsrf) ?>;
  var DURATION = 5000;

  var TYPE_ICONS = {
    success:'check-circle-2', information:'info', normal:'info',
    warning:'alert-triangle', alert:'alert-circle'
  };
  var TYPE_LABELS = {
    success:'Success', information:'Information', normal:'Notice',
    warning:'Warning', alert:'Error'
  };

  var stack = document.getElementById('gdToastStack');
  if (!stack) return;

  function createToast(notif) {
    var type  = notif.msg_type || 'information';
    var icon  = TYPE_ICONS[type]  || 'info';
    var label = TYPE_LABELS[type] || 'Notice';

    var toast = document.createElement('div');
    toast.className = 'gd-toast';
    toast.setAttribute('data-id', notif.id);
    toast.innerHTML = [
      '<div class="gd-toast-bar gd-toast-bar-' + type + '" id="gtb-' + notif.id + '"></div>',
      '<div class="gd-toast-inner">',
        '<div class="gd-toast-icon gd-toast-icon-' + type + '">',
          '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" data-lucide-icon="' + icon + '"></svg>',
        '</div>',
        '<div class="gd-toast-body">',
          '<div class="gd-toast-title">' + escHtml(notif.title) + '</div>',
          '<div class="gd-toast-msg">'  + escHtml(notif.message) + '</div>',
          '<div class="gd-toast-actions">',
            '<button class="gd-toast-btn gd-toast-btn-read" data-action="mark_read" data-id="' + notif.id + '">✓ Mark as Read</button>',
            '<a class="gd-toast-btn gd-toast-btn-view" href="' + VIEW_URL + '">View All</a>',
            '<button class="gd-toast-btn gd-toast-btn-dismiss" data-action="dismiss" data-id="' + notif.id + '">✕</button>',
          '</div>',
        '</div>',
      '</div>'
    ].join('');

    /* Wire up action buttons */
    toast.querySelectorAll('[data-action]').forEach(function(btn) {
      btn.addEventListener('click', function(e) {
        e.preventDefault();
        var act = this.getAttribute('data-action');
        var nid = this.getAttribute('data-id');
        doAction(act, nid);
        dismissToast(toast);
      });
    });

    return toast;
  }

  function escHtml(str) {
    return String(str)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  function dismissToast(toast) {
    toast.classList.remove('gd-toast-in');
    toast.classList.add('gd-toast-out');
    setTimeout(function() { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 380);
  }

  function startTimer(toast, id) {
    var bar = document.getElementById('gtb-' + id);
    if (!bar) return;
    bar.style.width = '100%';
    var start = null;
    function tick(ts) {
      if (!start) start = ts;
      var progress = Math.min(1, (ts - start) / DURATION);
      bar.style.width = (100 - progress * 100) + '%';
      if (progress < 1) {
        requestAnimationFrame(tick);
      } else {
        dismissToast(toast);
      }
    }
    requestAnimationFrame(tick);
  }

  function doAction(action, notifId) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('notification_id', notifId);
    fd.append('_csrf_token', CSRF);
    fetch(API_URL, { method:'POST', body:fd }).catch(function() {});
  }

  function showToasts() {
    NOTIFS.forEach(function(notif, idx) {
      setTimeout(function() {
        var toast = createToast(notif);
        stack.appendChild(toast);
        /* Draw Lucide icon manually since lucide.createIcons() may have already run */
        if (window.lucide) {
          var svgEl = toast.querySelector('svg[data-lucide-icon]');
          if (svgEl) {
            var iconName = svgEl.getAttribute('data-lucide-icon');
            svgEl.removeAttribute('data-lucide-icon');
            svgEl.setAttribute('data-lucide', iconName);
            lucide.createIcons();
          }
        }
        /* Animate in */
        requestAnimationFrame(function() {
          requestAnimationFrame(function() {
            toast.classList.add('gd-toast-in');
            startTimer(toast, notif.id);
          });
        });
      }, idx * 600);
    });
  }

  /* Show toasts 2.5 seconds after page load */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() { setTimeout(showToasts, 2500); });
  } else {
    setTimeout(showToasts, 2500);
  }
})();
</script>
