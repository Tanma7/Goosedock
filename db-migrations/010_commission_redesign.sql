-- 010_commission_redesign.sql — Commission system redesign (2026-06-22)
-- accepted_deals: deal lifecycle + admin work-start fields
ALTER TABLE `accepted_deals`
  ADD COLUMN `deal_status` ENUM('accepted','running','ended') NOT NULL DEFAULT 'accepted' AFTER `agency_id`,
  ADD COLUMN `work_start_date` DATE NULL AFTER `deal_status`,
  ADD COLUMN `work_started_at` DATETIME NULL AFTER `work_start_date`,
  ADD COLUMN `work_started_by` INT NULL AFTER `work_started_at`,
  ADD COLUMN `rate_pct` DECIMAL(5,2) NULL AFTER `work_started_by`,
  ADD COLUMN `ended_at` DATETIME NULL AFTER `rate_pct`,
  ADD COLUMN `ended_by` INT NULL AFTER `ended_at`;

-- Wipe old commission rows (redesign decision: rebuild under new flow)
DELETE FROM `commissions`;

-- commissions: type / billing period / month index + idempotency key
ALTER TABLE `commissions`
  ADD COLUMN `commission_type` ENUM('one_time','monthly') NOT NULL DEFAULT 'one_time' AFTER `rate_pct`,
  ADD COLUMN `period_month` DATE NULL AFTER `commission_type`,
  ADD COLUMN `month_index` INT NULL AFTER `period_month`,
  ADD UNIQUE KEY `uniq_deal_period` (`deal_id`, `period_month`);
