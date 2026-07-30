<script>
/* Shared sidebar toggle — desktop collapse + mobile drawer.
   Included by client/agency/vendor sidebars. Guard flag prevents double-binding if main.js also runs. */
(function () {
  function init() {
    var toggleBtn = document.getElementById('sidebarToggle');
    var sidebar   = document.getElementById('sidebar') || document.querySelector('.sidebar');
    var overlay   = document.getElementById('sidebarOverlay') || document.querySelector('.sidebar-overlay');
    if (!toggleBtn || !sidebar) return;
    if (toggleBtn.dataset.gdBound) return;
    toggleBtn.dataset.gdBound = '1';

    function isMobile() { return window.matchMedia('(max-width: 1024px)').matches; }

    function openMobile()  { sidebar.classList.add('open');    overlay && overlay.classList.add('open');    document.body.style.overflow = 'hidden'; }
    function closeMobile() { sidebar.classList.remove('open'); overlay && overlay.classList.remove('open'); document.body.style.overflow = ''; }

    function applyPersisted() {
      var saved = localStorage.getItem('gd_sidebar_collapsed') === '1';
      if (saved && !isMobile()) document.body.classList.add('sidebar-collapsed');
      else document.body.classList.remove('sidebar-collapsed');
    }
    applyPersisted();

    toggleBtn.addEventListener('click', function () {
      if (isMobile()) {
        sidebar.classList.contains('open') ? closeMobile() : openMobile();
      } else {
        var collapsed = document.body.classList.toggle('sidebar-collapsed');
        localStorage.setItem('gd_sidebar_collapsed', collapsed ? '1' : '0');
      }
    });

    if (overlay) overlay.addEventListener('click', closeMobile);
    window.addEventListener('resize', applyPersisted);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
</script>
