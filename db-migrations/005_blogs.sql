-- ============================================================
-- Migration: Blog system
-- Lets admin post blog articles visible on /blogs.php
-- ============================================================

CREATE TABLE IF NOT EXISTS `blogs` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title`          VARCHAR(300) NOT NULL,
  `slug`           VARCHAR(320) NOT NULL UNIQUE,
  `excerpt`        VARCHAR(500) DEFAULT NULL,
  `content`        LONGTEXT     NOT NULL,
  `cover_image`    VARCHAR(500) DEFAULT NULL,
  `author_id`      INT UNSIGNED DEFAULT NULL,
  `category`       VARCHAR(80)  DEFAULT 'General',
  `tags`           VARCHAR(300) DEFAULT NULL,
  `status`         ENUM('draft','published') NOT NULL DEFAULT 'draft',
  `published_at`   DATETIME     DEFAULT NULL,
  `view_count`     INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_blogs_status` (`status`),
  INDEX `idx_blogs_published` (`published_at`),
  INDEX `idx_blogs_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
