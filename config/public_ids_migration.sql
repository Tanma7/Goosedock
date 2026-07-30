-- GooseDock — Public ID System Migration
-- Adds public_id (16-char alphanumeric) columns to: users, tenders, bids, vendors
-- Run once: `mysql -u root goosedock < config/public_ids_migration.sql`

SET NAMES utf8mb4;

-- ─────────────────────────────────────────────────────────
-- 1. Add public_id columns
-- ─────────────────────────────────────────────────────────
ALTER TABLE `users`    ADD COLUMN IF NOT EXISTS `public_id` CHAR(16) DEFAULT NULL AFTER `id`, ADD UNIQUE KEY IF NOT EXISTS `uq_users_pid` (`public_id`);
ALTER TABLE `tenders`  ADD COLUMN IF NOT EXISTS `public_id` CHAR(16) DEFAULT NULL AFTER `id`, ADD UNIQUE KEY IF NOT EXISTS `uq_tenders_pid` (`public_id`);
ALTER TABLE `bids`     ADD COLUMN IF NOT EXISTS `public_id` CHAR(16) DEFAULT NULL AFTER `id`, ADD UNIQUE KEY IF NOT EXISTS `uq_bids_pid` (`public_id`);
ALTER TABLE `vendors`  ADD COLUMN IF NOT EXISTS `public_id` CHAR(16) DEFAULT NULL AFTER `id`, ADD UNIQUE KEY IF NOT EXISTS `uq_vendors_pid` (`public_id`);

-- ─────────────────────────────────────────────────────────
-- 2. Backfill existing rows with unique 16-char IDs
--    (Uses UUID hash → uppercase alphanumeric, deterministic per row)
-- ─────────────────────────────────────────────────────────
UPDATE `users`   SET `public_id` = UPPER(SUBSTRING(REPLACE(UUID(), '-', ''), 1, 16)) WHERE `public_id` IS NULL;
UPDATE `tenders` SET `public_id` = UPPER(SUBSTRING(REPLACE(UUID(), '-', ''), 1, 16)) WHERE `public_id` IS NULL;
UPDATE `bids`    SET `public_id` = UPPER(SUBSTRING(REPLACE(UUID(), '-', ''), 1, 16)) WHERE `public_id` IS NULL;
UPDATE `vendors` SET `public_id` = UPPER(SUBSTRING(REPLACE(UUID(), '-', ''), 1, 16)) WHERE `public_id` IS NULL;
