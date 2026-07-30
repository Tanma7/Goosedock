/**
 * GooseDock — Unified Notification Modal Engine
 * Displays a sequential queue of notifications (alert / warning / info)
 * using a single shared modal component.
 *
 * Usage:
 *   GDNotify.load(notifArray).start(delayMs);
 *
 * Each notification object:
 * {
 *   id:          string|number,   // unique identifier
 *   type:        'alert'|'warning'|'info',
 *   icon:        string,           // lucide icon name
 *   typeLabel:   string,           // e.g. "Alert", "Warning", "Notice"
 *   title:       string,
 *   message:     string,           // may contain safe HTML (<strong> etc.)
 *   meta:        string|null,      // e.g. "17 Jun 2026 · GooseDock Admin"
 *   items:       Array<{label, sub, badge, badgeType}>,
 *   primaryBtn:  {label, icon?, url?, action?} | null,
 *   secondaryBtn:{label, icon?, url?, action?} | null,
 *   pinned:      bool,             // always show, ignore sessionStorage
 *   sessionKey:  string,           // deduplication key
 *   remindKey:   string|null,      // sessionStorage key for "remind later" timer
 *   markReadUrl: string|null,      // AJAX endpoint to mark notification read
 *   csrf:        string|null,      // CSRF token for markReadUrl
 * }
 */
(function (root) {
  'use strict';

  var GDNotify = {
    _queue:   [],
    _idx:     0,
    _el:      null,   // overlay element
    _started: false,

    /* ── Public API ──────────────────────────────────────────── */

    load: function (notifications) {
      this._queue = (notifications || []).slice();
      this._idx   = 0;
      return this;
    },

    start: function (delayMs) {
      if (!this._queue.length) return this;
      var self = this;
      setTimeout(function () { self._showNext(); }, delayMs || 0);
      return this;
    },

    /* ── Core internals ─────────────────────────────────────── */

    _el: function () {
      return document.getElementById('gdNotifOverlay');
    },

    _showNext: function () {
      var self = this;
      while (this._idx < this._queue.length) {
        var n = this._queue[this._idx];

        /* Skip if already seen this session (and not pinned) */
        if (!n.pinned && n.sessionKey) {
          if (sessionStorage.getItem('gd_notif_' + n.sessionKey)) {
            this._idx++;
            continue;
          }
        }

        /* Handle "remind later" timer */
        if (n.remindKey) {
          var remindAt = parseInt(sessionStorage.getItem('gd_notif_remind_' + n.remindKey) || '0', 10);
          if (remindAt && Date.now() < remindAt) {
            this._idx++;
            continue;
          }
        }

        /* All checks passed — render and open */
        this._render(n);
        this._open();

        /* Mark as seen (unless pinned) */
        if (!n.pinned && n.sessionKey) {
          sessionStorage.setItem('gd_notif_' + n.sessionKey, '1');
        }

        /* Fire mark-read AJAX if configured */
        if (n.markReadUrl && n.csrf) {
          var fd = new FormData();
          fd.append('action', 'mark_read');
          fd.append('notification_id', String(n.id || ''));
          fd.append('_csrf_token', n.csrf);
          fetch(n.markReadUrl, { method: 'POST', credentials: 'same-origin', body: fd })
            .catch(function () {});
        }

        return; /* Stop iterating — waiting for user to dismiss */
      }
      /* Queue exhausted — nothing to show */
    },

    _render: function (n) {
      var o = this._el();
      if (!o) return;

      /* Header type class */
      var hdr = o.querySelector('.gd-notif-header');
      hdr.className = 'gd-notif-header gd-notif-header--' + (n.type || 'info');

      /* Icon */
      var iconEl = o.querySelector('.gd-notif-icon i[data-lucide]');
      if (iconEl) {
        iconEl.setAttribute('data-lucide', n.icon || 'info');
      }

      /* Type label + title */
      this._setText(o, '.gd-notif-type-label', n.typeLabel || '');
      this._setText(o, '.gd-notif-title', n.title || '');

      /* Message (trusted server-generated HTML) */
      var msgEl = o.querySelector('.gd-notif-message');
      if (msgEl) {
        msgEl.style.display = n.message ? '' : 'none';
        if (n.message) msgEl.innerHTML = '<p>' + n.message + '</p>';
      }

      /* Meta line */
      var metaEl = o.querySelector('.gd-notif-meta');
      if (metaEl) {
        metaEl.style.display = n.meta ? '' : 'none';
        if (n.meta) {
          metaEl.innerHTML = '';
          var calIcon = document.createElement('i');
          calIcon.setAttribute('data-lucide', 'calendar');
          metaEl.appendChild(calIcon);
          metaEl.appendChild(document.createTextNode(' ' + n.meta));
        }
      }

      /* Items list */
      var itemsEl = o.querySelector('.gd-notif-items');
      if (itemsEl) {
        itemsEl.innerHTML = '';
        var hasItems = n.items && n.items.length;
        itemsEl.style.display = hasItems ? '' : 'none';
        if (hasItems) {
          n.items.forEach(function (item) {
            var row = document.createElement('div');
            row.className = 'gd-notif-item';

            var info = document.createElement('div');
            info.className = 'gd-notif-item-info';

            var lbl = document.createElement('div');
            lbl.className = 'gd-notif-item-label';
            lbl.textContent = item.label || '';
            info.appendChild(lbl);

            if (item.sub) {
              var sub = document.createElement('div');
              sub.className = 'gd-notif-item-sub';
              sub.textContent = item.sub;
              info.appendChild(sub);
            }

            var badge = document.createElement('span');
            badge.className = 'gd-notif-badge gd-notif-badge--' + (item.badgeType || 'green');
            badge.textContent = item.badge || '';

            row.appendChild(info);
            row.appendChild(badge);
            itemsEl.appendChild(row);
          });
        }
      }

      /* Primary button */
      var self = this;
      var primBtn = o.querySelector('.gd-notif-btn-primary');
      if (primBtn) {
        if (n.primaryBtn) {
          primBtn.style.display = '';
          primBtn.className = 'gd-notif-btn-primary gd-notif-btn-primary--' + (n.type || 'info');
          primBtn.innerHTML = '';
          if (n.primaryBtn.icon) {
            var pi = document.createElement('i');
            pi.setAttribute('data-lucide', n.primaryBtn.icon);
            primBtn.appendChild(pi);
          }
          primBtn.appendChild(document.createTextNode(n.primaryBtn.label || 'OK'));
          primBtn.onclick = function () {
            if (n.primaryBtn && n.primaryBtn.action) n.primaryBtn.action();
            if (n.primaryBtn && n.primaryBtn.url)    window.location = n.primaryBtn.url;
            else self.dismiss();
          };
        } else {
          primBtn.style.display = 'none';
        }
      }

      /* Secondary button */
      var secBtn = o.querySelector('.gd-notif-btn-secondary');
      if (secBtn) {
        if (n.secondaryBtn) {
          secBtn.style.display = '';
          secBtn.innerHTML = '';
          secBtn.removeAttribute('href');
          secBtn.textContent = n.secondaryBtn.label || 'Dismiss';
          secBtn.onclick = function () {
            /* Remind-later timer — set before dismiss so skip logic works next visit */
            if (n.secondaryBtn && n.secondaryBtn.remindMs && n.remindKey) {
              sessionStorage.setItem(
                'gd_notif_remind_' + n.remindKey,
                String(Date.now() + n.secondaryBtn.remindMs)
              );
              /* Allow re-show after remind interval expires */
              sessionStorage.removeItem('gd_notif_' + n.sessionKey);
            }
            if (n.secondaryBtn && n.secondaryBtn.action) n.secondaryBtn.action();
            if (n.secondaryBtn && n.secondaryBtn.url)    window.location = n.secondaryBtn.url;
            else self.dismiss();
          };
        } else {
          secBtn.style.display = 'none';
        }
      }

      /* Refresh lucide icons */
      if (typeof lucide !== 'undefined') lucide.createIcons({ el: o });
    },

    _open: function () {
      var o = this._el();
      if (!o) return;
      o.style.display = 'flex';
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          var el = document.getElementById('gdNotifOverlay');
          if (el) el.classList.add('is-visible');
        });
      });
    },

    dismiss: function () {
      var o    = this._el();
      var self = this;
      if (!o) return;
      o.classList.remove('is-visible');
      setTimeout(function () {
        o.style.display = 'none';
        self._idx++;
        if (self._idx < self._queue.length) {
          setTimeout(function () { self._showNext(); }, 550);
        }
      }, 300);
    },

    /* ── Helpers ─────────────────────────────────────────────── */

    _setText: function (root, sel, text) {
      var el = root.querySelector(sel);
      if (el) el.textContent = text;
    },
  };

  /* Attach close handlers once DOM is ready */
  function attachHandlers() {
    var o = document.getElementById('gdNotifOverlay');
    if (!o) return;

    document.getElementById('gdNotifClose').addEventListener('click', function () {
      GDNotify.dismiss();
    });
    o.addEventListener('click', function (e) {
      if (e.target === o) GDNotify.dismiss();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && o.classList.contains('is-visible')) GDNotify.dismiss();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', attachHandlers);
  } else {
    attachHandlers();
  }

  root.GDNotify = GDNotify;

}(window));
