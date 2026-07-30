<?php
/**
 * GooseDock — My Payments panel
 * Renders a compact payment history card for the currently-logged-in user.
 * Include via: include __DIR__ . '/../includes/my-payments.php';
 * Assumes: config/db.php + config/auth.php already loaded and user logged in.
 */
declare(strict_types=1);

$_mp_db  = getDB();
$_mp_uid = currentUserId();

$_mp_rows = $_mp_db->prepare(
    "SELECT id, type, amount, method, reference, created_at
     FROM payments
     WHERE user_id = ? AND status = 'confirmed'
     ORDER BY created_at DESC
     LIMIT 8"
);
$_mp_rows->execute([$_mp_uid]);
$_mp_rows = $_mp_rows->fetchAll(PDO::FETCH_ASSOC);

$_mp_sum = (float)$_mp_db->prepare(
    "SELECT COALESCE(SUM(amount),0) FROM payments WHERE user_id = ? AND status = 'confirmed'"
)->execute([$_mp_uid]);
$_mp_sum = (float)$_mp_db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE user_id = {$_mp_uid} AND status = 'confirmed'")->fetchColumn();
$_mp_count = (int)$_mp_db->query("SELECT COUNT(*) FROM payments WHERE user_id = {$_mp_uid} AND status = 'confirmed'")->fetchColumn();

$_mp_labels = [
    'tender_overage'  => 'Tender Overage',
    'revision_fee'    => 'Revision Fee',
    'bid_pack'        => 'Bid Pack',
    'premium_monthly' => 'Premium · Monthly',
    'premium_annual'  => 'Premium · Annual',
    'backout_fine'    => 'Backout Fine',
    'vendor_listing'  => 'Vendor Listing',
    'commission'      => 'Commission',
    'other'           => 'Other',
];
?>
<style>
  .mp-card{background:#fff;border:1px solid rgba(44,106,84,.12);border-left:3px solid #c0654a;padding:18px 22px;box-shadow:0 6px 16px rgba(44,106,84,.05);margin-bottom:20px}
  .mp-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px;padding-bottom:12px;border-bottom:1px dashed rgba(44,106,84,.15)}
  .mp-head h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:800;color:#2c6a54;margin:0;display:flex;align-items:center;gap:8px;letter-spacing:-.2px}
  .mp-head h3 svg{width:16px;height:16px;color:#c0654a}
  .mp-summary{display:flex;gap:14px;flex-wrap:wrap}
  .mp-summary-chip{background:rgba(44,106,84,.05);border:1px solid rgba(44,106,84,.12);padding:5px 12px;display:flex;align-items:center;gap:6px;font-size:.78rem;font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;color:#2c6a54;border-radius:999px}
  .mp-summary-chip strong{font-weight:900;color:#1a1414}
  .mp-empty{padding:30px 16px;text-align:center;color:rgba(26,20,20,.5);font-size:.86rem}
  .mp-empty svg{width:28px;height:28px;color:#c0654a;opacity:.5;margin-bottom:8px}
  .mp-table{width:100%;border-collapse:collapse;font-size:.84rem}
  .mp-table th{background:transparent;padding:8px 10px;text-align:left;font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.8px;color:rgba(26,20,20,.5);text-transform:uppercase;border-bottom:1px solid rgba(44,106,84,.12)}
  .mp-table td{padding:10px;border-bottom:1px solid rgba(0,0,0,.04);vertical-align:middle}
  .mp-table tr:last-child td{border-bottom:none}
  .mp-type-pill{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:999px;background:rgba(44,106,84,.08);border:1px solid rgba(44,106,84,.22);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase}
  .mp-amt{font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;color:#2c6a54}
  .mp-meth{text-transform:uppercase;font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:700;color:#6b6b6b;letter-spacing:.6px}
  .mp-ref{font-family:'Inter',monospace;font-size:.72rem;color:rgba(26,20,20,.55)}
  .mp-date{font-size:.74rem;color:rgba(26,20,20,.55)}
  .mp-date strong{display:block;color:#1a1414;font-weight:700;font-size:.78rem}
</style>
<div class="mp-card">
  <div class="mp-head">
    <h3><i data-lucide="indian-rupee"></i> My Payments</h3>
    <div class="mp-summary">
      <span class="mp-summary-chip">Total Paid: <strong>₹<?= number_format($_mp_sum) ?></strong></span>
      <span class="mp-summary-chip">Transactions: <strong><?= $_mp_count ?></strong></span>
    </div>
  </div>
  <?php if (empty($_mp_rows)): ?>
    <div class="mp-empty">
      <i data-lucide="wallet"></i>
      <div>No payments recorded yet.</div>
      <div style="font-size:.76rem;margin-top:4px">Your payment history will appear here once admin logs a received payment.</div>
    </div>
  <?php else: ?>
    <table class="mp-table">
      <thead><tr>
        <th>Type</th>
        <th>Amount</th>
        <th>Method</th>
        <th>Reference</th>
        <th>Date</th>
      </tr></thead>
      <tbody>
        <?php foreach ($_mp_rows as $_mp): ?>
        <tr>
          <td><span class="mp-type-pill"><?= htmlspecialchars($_mp_labels[$_mp['type']] ?? ucfirst($_mp['type']), ENT_QUOTES) ?></span></td>
          <td><span class="mp-amt">₹<?= number_format((float)$_mp['amount']) ?></span></td>
          <td><span class="mp-meth"><?= htmlspecialchars($_mp['method'], ENT_QUOTES) ?></span></td>
          <td><span class="mp-ref"><?= htmlspecialchars($_mp['reference'] ?? '', ENT_QUOTES) ?: '—' ?></span></td>
          <td><span class="mp-date"><strong><?= date('d M Y', strtotime($_mp['created_at'])) ?></strong><?= date('h:i A', strtotime($_mp['created_at'])) ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($_mp_count > count($_mp_rows)): ?>
      <div style="margin-top:10px;font-size:.76rem;color:rgba(26,20,20,.5);text-align:center">Showing latest <?= count($_mp_rows) ?> of <?= $_mp_count ?> · Contact admin for the full history</div>
    <?php endif; ?>
  <?php endif; ?>
</div>
