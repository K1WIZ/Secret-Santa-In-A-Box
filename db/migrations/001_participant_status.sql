-- Run once on existing installations before deploying the IN/OUT feature.
-- Existing participants start IN; future inserts also default to IN.
ALTER TABLE participants
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1;
