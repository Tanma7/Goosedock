-- GooseDock Status Feature Migration
-- Adds WhatsApp-style status functionality

-- Create status_updates table
CREATE TABLE IF NOT EXISTS `status_updates` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `admin_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(100) NOT NULL,
  `content` TEXT NOT NULL,
  `image_url` VARCHAR(500),
  `status_type` ENUM('announcement', 'update', 'alert', 'info') DEFAULT 'announcement',
  `priority` ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
  `is_active` BOOLEAN DEFAULT TRUE,
  `expires_at` TIMESTAMP NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_active` (`is_active`),
  INDEX `idx_created` (`created_at` DESC),
  INDEX `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create status_views table to track which users have seen which status
CREATE TABLE IF NOT EXISTS `status_views` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `status_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `viewed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`status_id`) REFERENCES `status_updates`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_view` (`status_id`, `user_id`),
  INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
