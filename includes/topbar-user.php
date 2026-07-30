<?php
/**
 * Shared Topbar User Component
 * Displays notification bell (client/agency), user avatar, and logout button.
 */
$_topUser = currentUser();
if ($_topUser):
  $_topRole = currentRole();
  /* Bell: only for client and agency portals */
  if (in_array($_topRole, ['client','agency'])) {
    $__tbDb  = getDB();
    $__tbUid = currentUserId();
    try {
      $__tbStmt = $__tbDb->prepare(
        "SELECT COUNT(*) FROM admin_notification_recipients r
         JOIN admin_notifications n ON n.id = r.notification_id
         WHERE r.client_id = ? AND r.is_read = 0 AND r.is_dismissed = 0
           AND n.status = 'sent'
           AND (n.scheduled_at IS NULL OR n.scheduled_at <= NOW())"
      );
      $__tbStmt->execute([$__tbUid]);
      $__tbCount = (int)$__tbStmt->fetchColumn();
    } catch (\Exception $__e) { $__tbCount = 0; }
?>
<a href="<?= APP_URL ?>/notifications.php" class="gd-tb-bell" title="Notifications<?= $__tbCount ? " ($__tbCount unread)" : '' ?>" style="
  position:relative;display:inline-flex;align-items:center;justify-content:center;
  width:36px;height:36px;color:rgba(26,20,20,.55);
  border:1px solid rgba(26,20,20,.1);border-radius:50%;
  background:#fff;text-decoration:none;
  transition:all .15s;
">
  <i data-lucide="bell" style="width:16px;height:16px;"></i>
  <?php if ($__tbCount > 0): ?>
  <span style="
    position:absolute;top:-4px;right:-4px;
    min-width:16px;height:16px;padding:0 4px;
    background:#c0654a;color:#fff;
    border-radius:8px;border:2px solid #fff;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.55rem;font-weight:900;
    display:flex;align-items:center;justify-content:center;
    line-height:1;
  "><?= $__tbCount > 99 ? '99+' : $__tbCount ?></span>
  <?php endif; ?>
</a>
<style>
.gd-tb-bell:hover { background:rgba(44,106,84,.06) !important; border-color:rgba(44,106,84,.25) !important; color:#2c6a54 !important; }
</style>
<?php } ?>
<?php
  $_topName = $_topUser['name'] ?? 'User';
  $_topInit = strtoupper(substr($_topName, 0, 1));
?>
<div class="gd-topbar-user-area" style="display:inline-flex;align-items:center;gap:12px;margin-left:12px;padding-left:12px;border-left:1px solid rgba(26,20,20,.1);">
  <span class="topbar-avatar" style="display:flex;align-items:center;justify-content:center;width:32px;height:32px;background:#2c6a54;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:.85rem;font-weight:800;border-radius:50%;box-shadow:0 2px 6px rgba(44,106,84,.2);"><?= e($_topInit) ?></span>
  <form method="POST" action="<?= APP_URL ?>/api/auth.php" style="margin:0;display:flex;" onsubmit="sessionStorage.removeItem('gd_bda_seen');sessionStorage.removeItem('gd_bda_remind_at');">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="logout">
    <button type="submit" class="topbar-logout-btn" title="Logout">
      <i data-lucide="log-out" style="width:14px;height:14px;"></i>
      <span class="hide-on-mobile">Logout</span>
    </button>
  </form>
</div>
<style>
.topbar-logout-btn {
  display:inline-flex;align-items:center;gap:6px;
  padding:6px 10px;
  background:#fff;
  border:1px solid rgba(220,38,38,.25);
  color:#dc2626;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.7rem;
  font-weight:800;
  text-transform:uppercase;
  letter-spacing:0.8px;
  border-radius:6px;
  cursor:pointer;
  transition:all .15s ease;
  box-shadow:0 2px 4px rgba(220,38,38,.05);
}
.topbar-logout-btn:hover {
  background:#dc2626;
  color:#fff;
  border-color:#dc2626;
  box-shadow:0 4px 8px rgba(220,38,38,.15);
}
</style>
<?php endif; ?>
