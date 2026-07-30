-- ============================================================
-- Migration: Simplified agency profile fields
-- Adds the full set of columns used by /agency/edit_profile.php.
-- Safe to run on either a base schema (schema.sql only) or an
-- already-upgraded schema — uses ADD COLUMN IF NOT EXISTS.
-- ============================================================

ALTER TABLE `agencies`
  ADD COLUMN IF NOT EXISTS `bio`             TEXT          DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `website`         VARCHAR(300)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `contact_email`   VARCHAR(191)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `contact_phone`   VARCHAR(20)   DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `whatsapp`        VARCHAR(20)   DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `pincode`         VARCHAR(10)   DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `coverage_areas`  TEXT          DEFAULT NULL    COMMENT 'Comma-separated cities/regions agency covers',
  ADD COLUMN IF NOT EXISTS `states_served`   INT UNSIGNED  DEFAULT NULL    COMMENT 'Number of states the agency operates in',
  ADD COLUMN IF NOT EXISTS `services_custom` TEXT          DEFAULT NULL    COMMENT 'Custom service categories beyond standard list',
  ADD COLUMN IF NOT EXISTS `employee_count`  INT UNSIGNED  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `iso_certified`   TINYINT(1)    NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `iso_type`        VARCHAR(100)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `iso_cert_path`   VARCHAR(500)  DEFAULT NULL    COMMENT 'Uploaded ISO certificate file',
  ADD COLUMN IF NOT EXISTS `psara_expiry`    DATE          DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `psara_doc_path`  VARCHAR(500)  DEFAULT NULL    COMMENT 'Uploaded PSARA license document',
  ADD COLUMN IF NOT EXISTS `logo_path`       VARCHAR(500)  DEFAULT NULL    COMMENT 'Agency logo upload';
