-- ============================================================
-- Migration: Convert deadline from DATE to DATETIME
-- Fixes issue where bidding was allowed all day on deadline date
-- Now supports precise deadline times with IST timezone
-- ============================================================

-- Add new deadline_datetime column as DATETIME
ALTER TABLE tenders ADD COLUMN IF NOT EXISTS deadline_datetime DATETIME NULL AFTER deadline;

-- Migrate data: convert DATE deadlines to DATETIME (midnight IST = start of day)
-- This gives agencies the full day to bid
UPDATE tenders
SET deadline_datetime = CAST(CONCAT(deadline, ' 23:59:59') AS DATETIME)
WHERE deadline_datetime IS NULL AND deadline IS NOT NULL;

-- Verify conversion
-- SELECT id, deadline, deadline_datetime FROM tenders LIMIT 5;

-- Once verified, you can optionally drop the old deadline column
-- (but keep it for backwards compatibility initially)
-- ALTER TABLE tenders DROP COLUMN deadline;

-- Drop the old index on deadline if you plan to drop the column
-- ALTER TABLE tenders DROP INDEX idx_tenders_deadline;

-- Add index on new deadline_datetime column for query performance
CREATE INDEX IF NOT EXISTS idx_tenders_deadline_datetime ON tenders(deadline_datetime);
