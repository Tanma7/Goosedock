-- GooseDock Platform — MySQL 8.x Schema
-- Prepared by Team | April 2026
-- Run this file once to set up the database structure.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- TABLE: users
-- Central auth table for all roles (client, agency, admin)
-- ============================================================
CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name`          VARCHAR(150)  NOT NULL,
    `email`         VARCHAR(191)  NOT NULL UNIQUE,
    `password_hash` VARCHAR(255)  NOT NULL,
    `phone`         VARCHAR(20)   DEFAULT NULL,
    `role`          ENUM('client','agency','admin') NOT NULL,
    `plan_type`     ENUM('normal','premium') NOT NULL DEFAULT 'normal',
    `verified`      TINYINT(1)    NOT NULL DEFAULT 0,   -- 1 = admin verified
    `status`        ENUM('active','suspended','banned') NOT NULL DEFAULT 'active',
    `created_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: clients
-- Extended profile for users with role = 'client'
-- ============================================================
CREATE TABLE IF NOT EXISTS `clients` (
    `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`        INT UNSIGNED NOT NULL UNIQUE,
    `company_name`   VARCHAR(200) NOT NULL,
    `gst_no`         VARCHAR(20)  DEFAULT NULL,
    `contact_person` VARCHAR(150) NOT NULL,
    `address`        TEXT         DEFAULT NULL,
    `doc_path`       VARCHAR(500) DEFAULT NULL,  -- uploaded verification document
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_clients_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: agencies
-- Extended profile for users with role = 'agency'
-- ============================================================
CREATE TABLE IF NOT EXISTS `agencies` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`          INT UNSIGNED NOT NULL UNIQUE,
    `agency_name`      VARCHAR(200) NOT NULL,
    `license_no`       VARCHAR(100) NOT NULL,  -- PSARA license
    `gst_no`           VARCHAR(20)  DEFAULT NULL,
    `services_offered` TEXT         DEFAULT NULL,  -- comma-separated or JSON
    `city`             VARCHAR(100) NOT NULL,
    `state`            VARCHAR(100) DEFAULT NULL,
    `rating`           DECIMAL(3,2) NOT NULL DEFAULT 3.00,  -- 0.00 to 5.00 (default 3 = neutral baseline)
    `doc_path`         VARCHAR(500) DEFAULT NULL,  -- uploaded license document
    `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_agencies_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: tenders
-- Posted by clients, approved by admin before going live
-- ============================================================
CREATE TABLE IF NOT EXISTS `tenders` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `client_id`        INT UNSIGNED NOT NULL,
    `title`            VARCHAR(300) NOT NULL,
    `security_type`    VARCHAR(150) NOT NULL,
    `description`      TEXT         DEFAULT NULL,
    `location`         VARCHAR(200) NOT NULL,
    `city`             VARCHAR(100) NOT NULL,
    `state`            VARCHAR(100) DEFAULT NULL,
    `site_address`     TEXT         DEFAULT NULL,
    `num_guards`       INT UNSIGNED NOT NULL DEFAULT 1,
    `shift_type`       ENUM('day','night','24x7','custom') NOT NULL DEFAULT 'day',
    `tender_type`      ENUM('permanent','temporary') NOT NULL DEFAULT 'permanent',
    `special_req`      TEXT         DEFAULT NULL,
    `value_min`        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `value_max`        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `start_date`       DATE         DEFAULT NULL,
    `duration_months`  INT UNSIGNED DEFAULT NULL,
    `deadline`         DATE         NOT NULL,
    `doc_path`         VARCHAR(500) DEFAULT NULL,
    `is_high_ticket`   TINYINT(1)  NOT NULL DEFAULT 0,  -- auto-set if value_max >= 1000000
    `status`           ENUM('pending','live','closed','accepted','rejected') NOT NULL DEFAULT 'pending',
    `admin_note`       TEXT         DEFAULT NULL,
    `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_tenders_client` FOREIGN KEY (`client_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_tenders_status` (`status`),
    INDEX `idx_tenders_city` (`city`),
    INDEX `idx_tenders_deadline` (`deadline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: bids
-- Submitted by agencies anonymously for live tenders
-- ============================================================
CREATE TABLE IF NOT EXISTS `bids` (
    `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `tender_id`     INT UNSIGNED NOT NULL,
    `agency_id`     INT UNSIGNED NOT NULL,
    `quoted_price`  DECIMAL(14,2) NOT NULL,
    `num_guards`    INT UNSIGNED  NOT NULL DEFAULT 1,
    `start_date`    DATE          DEFAULT NULL,
    `shift_coverage` TEXT         DEFAULT NULL,
    `terms`         TEXT          DEFAULT NULL,
    `documents`     VARCHAR(500)  DEFAULT NULL,
    `status`        ENUM('submitted','shortlisted','accepted','rejected','withdrawn') NOT NULL DEFAULT 'submitted',
    `created_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_bid_agency_tender` (`tender_id`, `agency_id`),
    CONSTRAINT `fk_bids_tender` FOREIGN KEY (`tender_id`) REFERENCES `tenders`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bids_agency` FOREIGN KEY (`agency_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_bids_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: accepted_deals
-- Created when a client accepts a bid; drives the reveal flow
-- ============================================================
CREATE TABLE IF NOT EXISTS `accepted_deals` (
    `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `tender_id`      INT UNSIGNED NOT NULL,
    `bid_id`         INT UNSIGNED NOT NULL UNIQUE,
    `client_id`      INT UNSIGNED NOT NULL,
    `agency_id`      INT UNSIGNED NOT NULL,
    `admin_approved` TINYINT(1)   NOT NULL DEFAULT 0,
    `client_paid`    TINYINT(1)   NOT NULL DEFAULT 0,
    `agency_paid`    TINYINT(1)   NOT NULL DEFAULT 0,
    `revealed_at`    DATETIME     DEFAULT NULL,  -- set when both have paid
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_deals_tender`  FOREIGN KEY (`tender_id`)  REFERENCES `tenders`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_deals_bid`     FOREIGN KEY (`bid_id`)     REFERENCES `bids`(`id`)    ON DELETE CASCADE,
    CONSTRAINT `fk_deals_client`  FOREIGN KEY (`client_id`)  REFERENCES `users`(`id`)   ON DELETE CASCADE,
    CONSTRAINT `fk_deals_agency`  FOREIGN KEY (`agency_id`)  REFERENCES `users`(`id`)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: commissions
-- One row per payer (client + agency) per deal
-- ============================================================
CREATE TABLE IF NOT EXISTS `commissions` (
    `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `deal_id`     INT UNSIGNED NOT NULL,
    `payer_type`  ENUM('client','agency') NOT NULL,
    `payer_id`    INT UNSIGNED NOT NULL,
    `amount`      DECIMAL(14,2) NOT NULL,
    `rate_pct`    DECIMAL(5,2)  NOT NULL,  -- 1.00 or 2.00
    `paid_at`     DATETIME      DEFAULT NULL,
    `status`      ENUM('pending','paid','disputed') NOT NULL DEFAULT 'pending',
    `notes`       TEXT          DEFAULT NULL,
    `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_commissions_deal`  FOREIGN KEY (`deal_id`)  REFERENCES `accepted_deals`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_commissions_payer` FOREIGN KEY (`payer_id`) REFERENCES `users`(`id`)           ON DELETE CASCADE,
    INDEX `idx_commissions_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: agency_ratings
-- One row per completed deal; client rates the agency 1-5
-- ============================================================
CREATE TABLE IF NOT EXISTS `agency_ratings` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `deal_id`    INT UNSIGNED NOT NULL UNIQUE,
    `tender_id`  INT UNSIGNED NOT NULL,
    `client_id`  INT UNSIGNED NOT NULL,
    `agency_id`  INT UNSIGNED NOT NULL,
    `stars`      TINYINT UNSIGNED NOT NULL,
    `review`     TEXT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_rating_agency` (`agency_id`),
    CONSTRAINT `fk_rating_deal`   FOREIGN KEY (`deal_id`)   REFERENCES `accepted_deals`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rating_client` FOREIGN KEY (`client_id`) REFERENCES `users`(`id`)          ON DELETE CASCADE,
    CONSTRAINT `fk_rating_agency` FOREIGN KEY (`agency_id`) REFERENCES `users`(`id`)          ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: notifications
-- In-app notifications; 9 event types
-- ============================================================
CREATE TABLE IF NOT EXISTS `notifications` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`    INT UNSIGNED NOT NULL,
    `message`    TEXT         NOT NULL,
    `type`       ENUM(
                    'tender_approved',
                    'bid_received',
                    'bid_accepted',
                    'deal_approved',
                    'payment_due',
                    'other_party_paid',
                    'identity_revealed',
                    'account_verified',
                    'premium_upgraded'
                 ) NOT NULL,
    `link`       VARCHAR(500)  DEFAULT NULL,  -- action URL
    `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_notif_user_read` (`user_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: audit_log
-- Records every admin action for accountability
-- ============================================================
CREATE TABLE IF NOT EXISTS `audit_log` (
    `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `admin_id`    INT UNSIGNED NOT NULL,
    `action`      VARCHAR(200) NOT NULL,   -- e.g. 'approve_tender', 'confirm_payment'
    `target_type` VARCHAR(100) DEFAULT NULL,  -- e.g. 'tender', 'deal', 'user'
    `target_id`   INT UNSIGNED DEFAULT NULL,
    `notes`       TEXT         DEFAULT NULL,
    `ip_address`  VARCHAR(45)  DEFAULT NULL,
    `timestamp`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_audit_admin` FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_audit_timestamp` (`timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: login_attempts  (brute-force protection)
-- ============================================================
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email`      VARCHAR(191) NOT NULL,
    `ip_address` VARCHAR(45)  NOT NULL,
    `attempted_at` DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_login_email_ip` (`email`, `ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: upgrade_requests
-- Tracks manual upgrade requests from Normal users
-- ============================================================
CREATE TABLE IF NOT EXISTS `upgrade_requests` (
    `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`      INT UNSIGNED NOT NULL,
    `current_plan` ENUM('normal','premium') NOT NULL DEFAULT 'normal',
    `notes`        TEXT         DEFAULT NULL,
    `status`       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_upgrade_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Seed: default admin account
-- Password: Admin@GooseDock1  (bcrypt — CHANGE BEFORE GO-LIVE)
-- ============================================================
INSERT IGNORE INTO `users`
    (`name`, `email`, `password_hash`, `role`, `plan_type`, `verified`, `status`)
VALUES (
    'GooseDock Admin',
    'admin@goosedock.com',
    '$2y$12$QcV9xMWJhyF3oPeXuGN8UOsFqZFzHFajGETlVnNcIxpXEp4QYIUWC',
    'admin',
    'premium',
    1,
    'active'
);

SET FOREIGN_KEY_CHECKS = 1;
