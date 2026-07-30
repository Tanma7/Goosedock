-- Migration 008: Premium subscription date tracking
-- Run once. Adds premium_start_date and premium_end_date columns to users.
-- Existing premium accounts without dates retain perpetual access (legacy behaviour).

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `premium_start_date` DATETIME NULL DEFAULT NULL AFTER `plan_type`,
  ADD COLUMN IF NOT EXISTS `premium_end_date`   DATETIME NULL DEFAULT NULL AFTER `premium_start_date`;
