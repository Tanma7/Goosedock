<?php
/**
 * GooseDock — "Verified Account" banner (Approval Workflow).
 *
 * Shown on client/agency dashboards once the account is approved. Because the
 * login gate blocks non-approved users, anyone rendering a dashboard is already
 * approved — but we still read the session defensively so the banner only ever
 * appears for a genuinely approved+verified account.
 *
 * Include after config/auth.php is loaded and the user session exists.
 */
$__u = function_exists('currentUser') ? currentUser() : null;
$__approved = $__u && (
    ($__u['approval_status'] ?? '') === 'approved'
    || !empty($__u['is_approved'])
    || !empty($__u['verified'])
);
if ($__approved):
?>
<div class="gd-verified-banner" role="status">
  <span class="gd-vb-badge">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
  </span>
  <span class="gd-vb-text">
    <strong>Verified Account</strong>
    <em>Approved by Administrator</em>
  </span>
  <span class="gd-vb-check">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
  </span>
</div>
<style>
.gd-verified-banner{display:flex;align-items:center;gap:14px;padding:12px 18px;margin-bottom:20px;
  background:linear-gradient(180deg,rgba(44,106,84,.09),rgba(44,106,84,.04));
  border:1px solid rgba(44,106,84,.28);border-left:4px solid #2c6a54;
  box-shadow:0 3px 10px rgba(44,106,84,.08)}
.gd-vb-badge{display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;flex-shrink:0;border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#3d8a6f,#2c6a54 60%,#1f5742);color:#fff;
  box-shadow:0 6px 14px rgba(44,106,84,.4),inset 0 1px 0 rgba(255,255,255,.25)}
.gd-vb-badge svg{width:20px;height:20px}
.gd-vb-text{display:flex;flex-direction:column;line-height:1.2;flex:1;min-width:0}
.gd-vb-text strong{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:900;color:#1f5742;letter-spacing:-.2px}
.gd-vb-text em{font-style:normal;font-family:'Inter',sans-serif;font-size:.78rem;font-weight:600;color:rgba(44,106,84,.85);margin-top:2px}
.gd-vb-check{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;flex-shrink:0;
  background:#2c6a54;color:#fff;border-radius:6px;box-shadow:0 4px 10px rgba(44,106,84,.35)}
.gd-vb-check svg{width:15px;height:15px}
</style>
<?php endif; ?>
