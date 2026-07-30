/* ============================================================
   GooseDock — main.js v2.0
   Global JS: Lucide icons, scroll reveal, stat counters,
              mobile sidebar, modal helpers, misc UI
   By SOLVETAA
   ============================================================ */

'use strict';

/* ── 1. LUCIDE ICONS INIT ──────────────────────────────────── */
document.addEventListener('DOMContentLoaded', function () {
  if (typeof lucide !== 'undefined') {
    lucide.createIcons();
  }
});

/* ── 2. MOBILE SIDEBAR TOGGLE ──────────────────────────────── */
(function initSidebar() {
  document.addEventListener('DOMContentLoaded', function () {
    var toggleBtn = document.getElementById('sidebarToggle');
    var sidebar   = document.querySelector('.sidebar');
    var overlay   = document.querySelector('.sidebar-overlay');

    function isMobile() { return window.matchMedia('(max-width: 1024px)').matches; }

    function openSidebar() {
      if (sidebar)  sidebar.classList.add('open');
      if (overlay)  overlay.classList.add('open');
      document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
      if (sidebar)  sidebar.classList.remove('open');
      if (overlay)  overlay.classList.remove('open');
      document.body.style.overflow = '';
    }

    // Desktop collapse — persisted to localStorage
    function applyCollapsedState() {
      if (!sidebar) return;
      var saved = localStorage.getItem('gd_sidebar_collapsed') === '1';
      if (saved && !isMobile()) {
        document.body.classList.add('sidebar-collapsed');
      } else {
        document.body.classList.remove('sidebar-collapsed');
      }
    }
    applyCollapsedState();

    function toggleCollapsed() {
      var collapsed = document.body.classList.toggle('sidebar-collapsed');
      localStorage.setItem('gd_sidebar_collapsed', collapsed ? '1' : '0');
    }

    if (toggleBtn && !toggleBtn.dataset.gdBound) {
      toggleBtn.dataset.gdBound = '1';
      toggleBtn.addEventListener('click', function () {
        if (isMobile()) {
          sidebar && sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
        } else {
          toggleCollapsed();
        }
      });
    }

    window.addEventListener('resize', applyCollapsedState);

    if (overlay) {
      overlay.addEventListener('click', closeSidebar);
    }

    // Close on Escape
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeSidebar();
    });
  });
})();

/* ── 3. SCROLL REVEAL ──────────────────────────────────────── */
(function initScrollReveal() {
  if (!('IntersectionObserver' in window)) {
    // Fallback: show everything immediately
    document.querySelectorAll('.reveal').forEach(function (el) {
      el.classList.add('visible');
    });
    return;
  }

  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        entry.target.classList.add('visible');
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.reveal').forEach(function (el) {
      observer.observe(el);
    });
  });
})();

/* ── 4. ANIMATED STAT COUNTERS ─────────────────────────────── */
(function initStatCounters() {
  if (!('IntersectionObserver' in window)) return;

  function easeOutQuart(t) {
    return 1 - Math.pow(1 - t, 4);
  }

  function animateCounter(el) {
    var target   = parseInt(el.dataset.target, 10);
    var prefix   = el.dataset.prefix  || '';
    var suffix   = el.dataset.suffix  || '';
    var duration = parseInt(el.dataset.duration || '1500', 10);
    var start    = null;

    function step(timestamp) {
      if (!start) start = timestamp;
      var elapsed  = timestamp - start;
      var progress = Math.min(elapsed / duration, 1);
      var value    = Math.floor(easeOutQuart(progress) * target);
      el.textContent = prefix + value.toLocaleString('en-IN') + suffix;
      if (progress < 1) requestAnimationFrame(step);
      else el.textContent = prefix + target.toLocaleString('en-IN') + suffix;
    }

    requestAnimationFrame(step);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.stat-value[data-target], .stat-number[data-target]').forEach(function (el) {
      var obs = new IntersectionObserver(function (entries) {
        if (entries[0].isIntersecting) {
          animateCounter(el);
          obs.disconnect();
        }
      }, { threshold: 0.5 });
      obs.observe(el);
    });
  });
})();

/* ── 5. MODAL HELPERS ──────────────────────────────────────── */
var GooseDock = window.GooseDock || {};

GooseDock.openModal = function (modalId) {
  var backdrop = document.getElementById(modalId);
  if (!backdrop) return;
  backdrop.classList.add('open');
  document.body.style.overflow = 'hidden';
  // Re-run Lucide in case modal has icons
  if (typeof lucide !== 'undefined') lucide.createIcons();
};

GooseDock.closeModal = function (modalId) {
  var backdrop = document.getElementById(modalId);
  if (!backdrop) return;
  backdrop.classList.remove('open');
  document.body.style.overflow = '';
};

// Auto-wire close buttons and backdrop clicks
document.addEventListener('DOMContentLoaded', function () {
  // Close buttons inside modals
  document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = btn.dataset.closeModal || btn.closest('.modal-backdrop').id;
      GooseDock.closeModal(target);
    });
  });

  // Click outside modal box to close
  document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
    backdrop.addEventListener('click', function (e) {
      if (e.target === backdrop) GooseDock.closeModal(backdrop.id);
    });
  });
});

window.GooseDock = GooseDock;

/* ── 6. FLASH MESSAGE AUTO-DISMISS ────────────────────────── */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.alert[data-auto-dismiss]').forEach(function (alert) {
    var delay = parseInt(alert.dataset.autoDismiss || '4000', 10);
    setTimeout(function () {
      alert.style.transition = 'opacity 0.4s ease, max-height 0.4s ease, margin 0.4s ease';
      alert.style.opacity = '0';
      alert.style.maxHeight = '0';
      alert.style.marginBottom = '0';
      alert.style.overflow = 'hidden';
      setTimeout(function () { alert.remove(); }, 420);
    }, delay);
  });
});

/* ── 7. STAGGER ENTRANCE FOR .card-grid CHILDREN ──────────── */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.card-grid').forEach(function (grid) {
    Array.from(grid.children).forEach(function (child, i) {
      child.style.animationDelay = (i * 0.07) + 's';
      child.classList.add('animate-fade-in-up');
    });
  });
});

/* ── 8. ACTIVE NAV LINK DETECTION (fallback) ───────────────── */
document.addEventListener('DOMContentLoaded', function () {
  var path = window.location.pathname.split('/').pop();
  document.querySelectorAll('.sidebar-nav li a').forEach(function (link) {
    var href = link.getAttribute('href') || '';
    if (href && href !== '#' && href.split('/').pop() === path) {
      link.classList.add('active');
    }
  });
});

/* ── 9. CHAR COUNTER FOR TEXTAREAS ─────────────────────────── */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('textarea[data-max-chars]').forEach(function (ta) {
    var max     = parseInt(ta.dataset.maxChars, 10);
    var counter = document.querySelector('[data-char-counter="' + ta.id + '"]');
    if (!counter) return;
    function update() {
      var remaining = max - ta.value.length;
      counter.textContent = remaining;
      counter.style.color = remaining < 20 ? 'var(--danger)' : 'var(--gray-400)';
    }
    ta.addEventListener('input', update);
    update();
  });
});

/* ── 10. MULTI-STEP FORM ───────────────────────────────────── */
GooseDock.Stepper = (function () {
  function init(formId) {
    var form     = document.getElementById(formId);
    if (!form) return;

    var steps    = Array.from(form.querySelectorAll('.step-panel'));
    var items    = Array.from(form.querySelectorAll('.step-item'));
    var current  = 0;

    function show(index) {
      steps.forEach(function (s, i) {
        s.style.display = i === index ? '' : 'none';
      });
      items.forEach(function (item, i) {
        item.classList.remove('active', 'completed');
        if (i < index)  item.classList.add('completed');
        if (i === index) item.classList.add('active');
      });
      current = index;
      // Re-run icons in new step
      if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    form.querySelectorAll('[data-step-next]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (current < steps.length - 1) show(current + 1);
      });
    });

    form.querySelectorAll('[data-step-back]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (current > 0) show(current - 1);
      });
    });

    show(0);
  }

  return { init: init };
})();

/* ── 11. COPY TO CLIPBOARD HELPER ──────────────────────────── */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.dataset.copy;
      if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(function () {
          var orig = btn.innerHTML;
          btn.innerHTML = '<i data-lucide="check"></i>';
          if (typeof lucide !== 'undefined') lucide.createIcons();
          setTimeout(function () {
            btn.innerHTML = orig;
            if (typeof lucide !== 'undefined') lucide.createIcons();
          }, 1500);
        });
      }
    });
  });
});

/* ── 12. STICKY HEADER SCROLL SHADOW ───────────────────────── */
/* Adds a "scrolled" class on the sticky header (.topbar on dashboards OR
   .navbar on public/home pages) when the page is scrolled past ~8px.
   CSS uses this to deepen the shadow + solidify the background.
   Listens on both window AND .main-content (some pages scroll inside it). */
(function () {
  function bindScrollShadow() {
    var topbar = document.querySelector('.topbar');
    var navbar = document.querySelector('.navbar');
    if (!topbar && !navbar) return;

    var mc = document.querySelector('.main-content');
    var scrollers = [window];
    if (mc) scrollers.push(mc);

    function update() {
      var y = window.scrollY || document.documentElement.scrollTop || 0;
      var mcY = mc ? mc.scrollTop : 0;
      var scrolled = y > 8 || mcY > 8;
      if (topbar) topbar.classList.toggle('gd-topbar-scrolled', scrolled);
      if (navbar) navbar.classList.toggle('gd-navbar-scrolled', scrolled);
    }

    scrollers.forEach(function (s) {
      s.addEventListener('scroll', update, { passive: true });
    });
    update();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindScrollShadow);
  } else {
    bindScrollShadow();
  }
})();
