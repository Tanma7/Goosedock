-- ============================================================
-- Migration: Add payment_terms to tenders
-- Lets clients specify when commission/contract payment will be released
-- after the tender is awarded (e.g. on completion, net-15, monthly, etc.)
-- Apply: Run this once via phpMyAdmin or `mysql -u root securebid < 002_add_payment_terms.sql`
-- ============================================================

ALTER TABLE `tenders`
  ADD COLUMN `payment_terms` VARCHAR(60) DEFAULT NULL
  COMMENT 'When client will release payment after deal — immediate / net_7 / net_15 / net_30 / monthly / on_completion / custom'
  AFTER `deadline`;
