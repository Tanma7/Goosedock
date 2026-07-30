-- ============================================================
-- Migration: Add vendor_products table
-- Lets vendors list specific products they sell with name, price, description, image.
-- Apply: mysql -u root goosedock < 003_vendor_products.sql
-- ============================================================

CREATE TABLE IF NOT EXISTS `vendor_products` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `vendor_id`    INT UNSIGNED NOT NULL,
  `name`         VARCHAR(180) NOT NULL,
  `price`        VARCHAR(80)  DEFAULT NULL COMMENT 'Free-form e.g. ₹1500, ₹500–₹2000, On Request',
  `description`  TEXT         DEFAULT NULL,
  `image_path`   VARCHAR(500) DEFAULT NULL,
  `display_order`INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_vendor_products_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE,
  INDEX `idx_vp_vendor` (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
