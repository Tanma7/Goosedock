-- Migration 009: payments table + all missing tables
-- Run once to create tables that were not in schema.sql or earlier migrations.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ─────────────────────────────────────────────────────────
-- TABLE: payments (core financial record)
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payments` (
    `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`         INT UNSIGNED NOT NULL,
    `type`            ENUM('tender_overage','revision_fee','bid_pack','premium_monthly','premium_annual','backout_fine','vendor_listing','commission','other') NOT NULL DEFAULT 'other',
    `amount`          DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `status`          ENUM('pending','confirmed','rejected') NOT NULL DEFAULT 'pending',
    `method`          VARCHAR(50) NOT NULL DEFAULT 'upi',
    `reference`       VARCHAR(200) DEFAULT NULL,
    `note`            TEXT DEFAULT NULL,
    `payment_receipt` VARCHAR(255) DEFAULT NULL,
    `confirmed_at`    DATETIME DEFAULT NULL,
    `confirmed_by`    INT UNSIGNED DEFAULT NULL,
    `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_payments_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_payments_user`    (`user_id`),
    INDEX `idx_payments_type`    (`type`),
    INDEX `idx_payments_status`  (`status`),
    INDEX `idx_payments_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- TABLE: password_resets
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `password_resets` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email`      VARCHAR(191) NOT NULL,
    `token`      VARCHAR(100) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pr_email` (`email`),
    INDEX `idx_pr_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- TABLE: email_otps
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `email_otps` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email`      VARCHAR(191) NOT NULL,
    `otp`        VARCHAR(10)  NOT NULL,
    `purpose`    VARCHAR(50)  NOT NULL DEFAULT 'verify',
    `expires_at` DATETIME NOT NULL,
    `used`       TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_email_otps_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- TABLE: tender_credit_proofs
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `tender_credit_proofs` (
    `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`     INT UNSIGNED NOT NULL,
    `tender_id`   INT UNSIGNED DEFAULT NULL,
    `amount`      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `proof_path`  VARCHAR(500)  DEFAULT NULL,
    `status`      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `admin_note`  TEXT DEFAULT NULL,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_tcp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_tcp_user`   (`user_id`),
    INDEX `idx_tcp_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- TABLE: agency_gallery
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `agency_gallery` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `agency_id`  INT UNSIGNED NOT NULL,
    `image_path` VARCHAR(500) NOT NULL,
    `caption`    VARCHAR(300) DEFAULT NULL,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_agallery_agency` FOREIGN KEY (`agency_id`) REFERENCES `agencies`(`id`) ON DELETE CASCADE,
    INDEX `idx_agallery_agency` (`agency_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- TABLE: vendor_gallery
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `vendor_gallery` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id`  INT UNSIGNED NOT NULL,
    `image_path` VARCHAR(500) NOT NULL,
    `caption`    VARCHAR(300) DEFAULT NULL,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_vgallery_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE,
    INDEX `idx_vgallery_vendor` (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- TABLE: site_theme_colors
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `site_theme_colors` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `key_name`   VARCHAR(80) NOT NULL UNIQUE,
    `value`      VARCHAR(20) NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- TABLE: site_theme_audit_log
-- ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `site_theme_audit_log` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `admin_id`   INT UNSIGNED DEFAULT NULL,
    `action`     VARCHAR(200) NOT NULL,
    `details`    TEXT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_stal_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────
-- Add missing columns to users
-- ─────────────────────────────────────────────────────────
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `tender_credits` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `plan_type`,
  ADD COLUMN IF NOT EXISTS `bid_credits`    INT UNSIGNED NOT NULL DEFAULT 0 AFTER `tender_credits`;

SET FOREIGN_KEY_CHECKS = 1;
