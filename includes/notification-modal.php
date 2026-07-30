<?php /* Unified GooseDock Notification Modal — include once per page before </body>. */ ?>
<div id="gdNotifOverlay" class="gd-notif-overlay" role="dialog" aria-modal="true" aria-labelledby="gdNotifTitle" style="display:none;">
  <div class="gd-notif-modal" id="gdNotifModal">

    <div class="gd-notif-header gd-notif-header--info">
      <div class="gd-notif-header-left">
        <div class="gd-notif-icon">
          <i data-lucide="info"></i>
        </div>
        <div class="gd-notif-header-text">
          <div class="gd-notif-type-label"></div>
          <div class="gd-notif-title" id="gdNotifTitle"></div>
        </div>
      </div>
      <button type="button" class="gd-notif-close" id="gdNotifClose" aria-label="Close notification">
        <i data-lucide="x"></i>
      </button>
    </div>

    <div class="gd-notif-body">
      <div class="gd-notif-message"></div>
      <div class="gd-notif-meta"></div>
      <div class="gd-notif-items"></div>
    </div>

    <div class="gd-notif-footer">
      <button type="button" class="gd-notif-btn-secondary">Dismiss</button>
      <button type="button" class="gd-notif-btn-primary gd-notif-btn-primary--info">Got It</button>
    </div>

  </div>
</div>
