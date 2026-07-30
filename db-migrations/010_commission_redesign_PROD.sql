-- 010_commission_redesign_PROD.sql — PRODUCTION-SAFE commission redesign migration
-- Run ONCE on the Hostinger database (u571561899_goosedockweb), via phpMyAdmin / hPanel → SQL.
-- Additive only: it does NOT delete existing commission rows (unlike the local dev migration).
-- Uses IF NOT EXISTS so it is safe to re-run and tolerant of an already-partially-migrated schema.

ALTER TABLE `accepted_deals`
  ADD COLUMN IF NOT EXISTS `deal_status` ENUM('accepted','running','ended') NOT NULL DEFAULT 'accepted' AFTER `agency_id`,
  ADD COLUMN IF NOT EXISTS `work_start_date` DATE NULL AFTER `deal_status`,
  ADD COLUMN IF NOT EXISTS `work_started_at` DATETIME NULL AFTER `work_start_date`,
  ADD COLUMN IF NOT EXISTS `work_started_by` INT NULL AFTER `work_started_at`,
  ADD COLUMN IF NOT EXISTS `rate_pct` DECIMAL(5,2) NULL AFTER `work_started_by`,
  ADD COLUMN IF NOT EXISTS `ended_at` DATETIME NULL AFTER `rate_pct`,
  ADD COLUMN IF NOT EXISTS `ended_by` INT NULL AFTER `ended_at`;

-- commissions: ensure agency_id exists (older prod schema may lack it), then add the new fields.
ALTER TABLE `commissions`
  ADD COLUMN IF NOT EXISTS `agency_id` INT NULL AFTER `payer_id`,
  ADD COLUMN IF NOT EXISTS `commission_type` ENUM('one_time','monthly') NOT NULL DEFAULT 'one_time' AFTER `rate_pct`,
  ADD COLUMN IF NOT EXISTS `period_month` DATE NULL AFTER `commission_type`,
  ADD COLUMN IF NOT EXISTS `month_index` INT NULL AFTER `period_month`,
  ADD UNIQUE KEY IF NOT EXISTS `uniq_deal_period` (`deal_id`, `period_month`);

-- Backfill agency_id on any legacy commission rows from their deal.
UPDATE `commissions` c
  JOIN `accepted_deals` d ON d.id = c.deal_id
  SET c.agency_id = d.agency_id
  WHERE c.agency_id IS NULL;

-- Existing commission rows are PRESERVED (legacy rows show as One-time with no period).
-- If you intentionally want a clean slate on production, run this SEPARATELY and deliberately:
--   DELETE FROM `commissions`;
