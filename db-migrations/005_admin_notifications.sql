-- =====================================================================
-- GooseDock — Admin-to-Client Notification System
-- Migration 005  |  Run once in phpMyAdmin or MySQL CLI
-- =====================================================================

CREATE TABLE IF NOT EXISTS `admin_notifications` (
    `id`           INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    `title`        VARCHAR(255)    NOT NULL,
    `message`      TEXT            NOT NULL,
    `msg_type`     ENUM('normal','warning','alert') NOT NULL DEFAULT 'normal',
    `is_popup`     TINYINT(1)      NOT NULL DEFAULT 1,
    `is_pinned`    TINYINT(1)      NOT NULL DEFAULT 0,
    `status`       ENUM('draft','sent') NOT NULL DEFAULT 'sent',
    `scheduled_at` DATETIME        DEFAULT NULL,
    `created_by`   INT UNSIGNED    NOT NULL,
    `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_adn_status`     (`status`, `scheduled_at`),
    INDEX `idx_adn_created_by` (`created_by`),
    CONSTRAINT `fk_adn_admin` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_notification_recipients` (
    `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `notification_id` INT UNSIGNED NOT NULL,
    `client_id`       INT UNSIGNED NOT NULL,
    `is_read`         TINYINT(1)   NOT NULL DEFAULT 0,
    `is_dismissed`    TINYINT(1)   NOT NULL DEFAULT 0,
    `read_at`         DATETIME     DEFAULT NULL,
    UNIQUE KEY `uq_anr` (`notification_id`, `client_id`),
    INDEX `idx_anr_client` (`client_id`, `is_read`, `is_dismissed`),
    CONSTRAINT `fk_anr_notif`  FOREIGN KEY (`notification_id`) REFERENCES `admin_notifications`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_anr_client` FOREIGN KEY (`client_id`)       REFERENCES `users`(`id`)               ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
