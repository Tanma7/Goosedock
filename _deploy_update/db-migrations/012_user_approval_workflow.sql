-- ============================================================
-- Migration 012: User Approval Workflow (2026-07-17)
--
-- Extends the existing 2-state `verified` gate (0/1) into a
-- 3-state Admin approval workflow: Pending / Approved / Rejected.
--
-- `verified` REMAINS the canonical login gate (do not remove it).
-- The new columns layer richer approval metadata on top and are
-- kept in sync by the app:
--   approve -> verified=1, is_approved=1, approval_status='approved'
--   reject  -> verified=0, is_approved=0, approval_status='rejected'
--
-- Idempotent: uses IF NOT EXISTS so it is safe to re-run. The app
-- also self-heals via ensureApprovalColumns() at runtime.
-- ============================================================

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `approval_status` ENUM('pending','approved','rejected')
        NOT NULL DEFAULT 'pending' AFTER `verified`,
  ADD COLUMN IF NOT EXISTS `is_approved`     TINYINT(1) NOT NULL DEFAULT 0 AFTER `approval_status`,
  ADD COLUMN IF NOT EXISTS `approved_by`     INT UNSIGNED NULL AFTER `is_approved`,
  ADD COLUMN IF NOT EXISTS `approved_at`     DATETIME NULL AFTER `approved_by`,
  ADD COLUMN IF NOT EXISTS `rejected_at`     DATETIME NULL AFTER `approved_at`,
  ADD COLUMN IF NOT EXISTS `rejected_reason` TEXT NULL AFTER `rejected_at`;

-- Backfill existing rows so nobody currently able to log in gets locked out.
-- Already-verified users (and admins/managers) become 'approved'; everyone
-- else defaults to 'pending' (matching the current verified=0 gate).
UPDATE `users`
   SET `approval_status` = 'approved',
       `is_approved`     = 1,
       `approved_at`     = COALESCE(`approved_at`, `created_at`, NOW())
 WHERE `approval_status` = 'pending'
   AND (`verified` = 1 OR `role` IN ('admin','manager'));
