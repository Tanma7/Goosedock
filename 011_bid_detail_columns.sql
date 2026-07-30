-- ============================================================
-- Migration 011: bid detail columns
-- Adds contact_preference, bid_note, gst_inclusive to `bids`.
--
-- These columns are written by agency/submit_bid.php and read by
-- profile/bid.php, but were never in the original schema. A production DB
-- created from the older schema is missing them, which made every bid
-- INSERT/UPDATE fatal ("Unknown column") -> HTTP 500 on bid submission.
--
-- Idempotent: the app also self-heals via ensureBidColumns() at runtime,
-- but run this to bring the schema into line explicitly.
-- ============================================================

-- contact_preference
SET @col := (SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'bids'
               AND column_name = 'contact_preference');
SET @sql := IF(@col = 0,
    "ALTER TABLE `bids` ADD COLUMN `contact_preference` VARCHAR(20) DEFAULT 'whatsapp' AFTER `documents`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- bid_note
SET @col := (SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'bids'
               AND column_name = 'bid_note');
SET @sql := IF(@col = 0,
    "ALTER TABLE `bids` ADD COLUMN `bid_note` TEXT DEFAULT NULL AFTER `contact_preference`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- gst_inclusive
SET @col := (SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'bids'
               AND column_name = 'gst_inclusive');
SET @sql := IF(@col = 0,
    "ALTER TABLE `bids` ADD COLUMN `gst_inclusive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `bid_note`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
