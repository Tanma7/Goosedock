<?php
/**
 * Shared product/service card.
 * Required vars: $p (row), $hasItemType (bool — affects badge visibility)
 */
$_type = $p['item_type'] ?? 'product';
$_isService = ($_type === 'service');
?>
<div class="ep-item-card" data-id="<?= (int)$p['id'] ?>"
     data-name="<?= e($p['name']) ?>"
     data-price="<?= e($p['price'] ?? '') ?>"
     data-desc="<?= e($p['description'] ?? '') ?>"
     data-type="<?= e($_type) ?>"
     data-image="<?= e(!empty($p['image_path']) ? uploadUrl($p['image_path']) : '') ?>">
  <div class="ep-item-actions">
    <button type="button" class="ep-item-btn edit"
            onclick="epEditItem(this.closest('.ep-item-card'))"
            title="Edit">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4z"/></svg>
    </button>
    <form method="POST" style="display:contents"
          onsubmit="return confirm('Remove this <?= $_isService ? 'service' : 'product' ?>?');">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="delete_product">
      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
      <button type="submit" class="ep-item-btn del" title="Delete">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
      </button>
    </form>
  </div>
  <span class="ep-item-badge <?= $_isService ? 'svc' : 'prd' ?>">
    <?= $_isService ? 'Service' : 'Product' ?>
  </span>
  <div class="ep-item-img">
    <?php if (!empty($p['image_path'])): ?>
      <img src="<?= e(uploadUrl($p['image_path'])) ?>" alt="<?= e($p['name']) ?>"
           onerror="this.style.display='none';this.nextElementSibling && (this.nextElementSibling.style.display='flex')">
      <i data-lucide="<?= $_isService ? 'briefcase' : 'package' ?>" style="display:none"></i>
    <?php else: ?>
      <i data-lucide="<?= $_isService ? 'briefcase' : 'package' ?>"></i>
    <?php endif; ?>
  </div>
  <div class="ep-item-body">
    <div class="ep-item-name"><?= e($p['name']) ?></div>
    <?php if (!empty($p['price'])): ?>
      <div class="ep-item-price"><?= e($p['price']) ?></div>
    <?php endif; ?>
    <?php if (!empty($p['description'])): ?>
      <div class="ep-item-desc"><?= e($p['description']) ?></div>
    <?php endif; ?>
  </div>
</div>
