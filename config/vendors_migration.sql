-- GooseDock — Vendors Feature Migration
-- Run this once to add the vendors table.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `vendors` (
    `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name`           VARCHAR(200)  NOT NULL,
    `category`       VARCHAR(100)  NOT NULL,
    `tagline`        VARCHAR(300)  DEFAULT NULL,
    `description`    TEXT          DEFAULT NULL,
    `contact_person` VARCHAR(150)  NOT NULL,
    `email`          VARCHAR(191)  DEFAULT NULL,
    `phone`          VARCHAR(20)   NOT NULL,
    `whatsapp`       VARCHAR(20)   DEFAULT NULL,
    `website`        VARCHAR(300)  DEFAULT NULL,
    `city`           VARCHAR(100)  DEFAULT NULL,
    `state`          VARCHAR(100)  DEFAULT NULL,
    `services`       TEXT          DEFAULT NULL,  -- newline-separated list
    `listing_fee`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `is_featured`    TINYINT(1)    NOT NULL DEFAULT 0,
    `status`         ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_vendors_status`   (`status`),
    INDEX `idx_vendors_category` (`category`),
    INDEX `idx_vendors_featured` (`is_featured`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
