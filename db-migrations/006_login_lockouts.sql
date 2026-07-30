-- 006_login_lockouts.sql
-- Add fields to support per-email temporary login lockout.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS failed_attempts INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS lock_until DATETIME NULL;
