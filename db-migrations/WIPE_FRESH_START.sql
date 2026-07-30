-- =====================================================================
-- GooseDock — FRESH START / WIPE ALL DATA
-- =====================================================================
-- Empties EVERY data table but KEEPS the admin user.
-- Run this on the Hostinger MySQL DB (or local) BEFORE go-live.
--
-- Usage (phpMyAdmin):
--   1. Open phpMyAdmin → select database `goosedock` (or u571561899_goosedockdb)
--   2. Click "Import" → choose this file → Go
--   3. Done — only the admin row in `users` survives.
--
-- Usage (CLI):
--   mysql -u <user> -p <db_name> < db-migrations/WIPE_FRESH_START.sql
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ── Transactional / activity tables ──────────────────────────────────
TRUNCATE TABLE `bids`;
TRUNCATE TABLE `accepted_deals`;
TRUNCATE TABLE `commissions`;
TRUNCATE TABLE `agency_ratings`;
TRUNCATE TABLE `notifications`;
TRUNCATE TABLE `audit_log`;
TRUNCATE TABLE `login_attempts`;
TRUNCATE TABLE `upgrade_requests`;
TRUNCATE TABLE `tenders`;

-- ── Profiles ─────────────────────────────────────────────────────────
TRUNCATE TABLE `clients`;
TRUNCATE TABLE `agencies`;
TRUNCATE TABLE `vendors`;

-- ── Optional / migration-installed tables (safe if absent) ───────────
-- These may not exist on every install; ignore errors.
SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'vendor_products'),
  'TRUNCATE TABLE `vendor_products`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'tender_credit_proofs'),
  'TRUNCATE TABLE `tender_credit_proofs`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'blogs'),
  'TRUNCATE TABLE `blogs`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'status_stories'),
  'TRUNCATE TABLE `status_stories`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'payment_proofs'),
  'TRUNCATE TABLE `payment_proofs`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'password_resets'),
  'TRUNCATE TABLE `password_resets`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'email_verifications'),
  'TRUNCATE TABLE `email_verifications`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ── Keep ONLY admin users; remove every other account ────────────────
DELETE FROM `users` WHERE `role` <> 'admin';

-- ── Reset auto-increment counters so new IDs start at 1 ──────────────
ALTER TABLE `bids`              AUTO_INCREMENT = 1;
ALTER TABLE `accepted_deals`    AUTO_INCREMENT = 1;
ALTER TABLE `commissions`       AUTO_INCREMENT = 1;
ALTER TABLE `agency_ratings`    AUTO_INCREMENT = 1;
ALTER TABLE `notifications`     AUTO_INCREMENT = 1;
ALTER TABLE `audit_log`         AUTO_INCREMENT = 1;
ALTER TABLE `login_attempts`    AUTO_INCREMENT = 1;
ALTER TABLE `upgrade_requests`  AUTO_INCREMENT = 1;
ALTER TABLE `tenders`           AUTO_INCREMENT = 1;
ALTER TABLE `clients`           AUTO_INCREMENT = 1;
ALTER TABLE `agencies`          AUTO_INCREMENT = 1;
ALTER TABLE `vendors`           AUTO_INCREMENT = 1;

-- Reset users AUTO_INCREMENT to (max admin id + 1) so new sign-ups start at 2
SET @next_uid := COALESCE((SELECT MAX(id) + 1 FROM users), 1);
SET @sql := CONCAT('ALTER TABLE `users` AUTO_INCREMENT = ', @next_uid);
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET FOREIGN_KEY_CHECKS = 1;

-- ── Verify ──────────────────────────────────────────────────────────
-- After import, run:
--   SELECT id, name, email, role FROM users;
-- Should show only admin row(s).
