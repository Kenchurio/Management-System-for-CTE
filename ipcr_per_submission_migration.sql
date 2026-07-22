-- ============================================================
-- IPCR PER-SUBMISSION RATING MIGRATION
-- Run ONCE on your cte_system database.
-- ============================================================
-- WHAT THIS DOES
-- ──────────────
-- Previously: one row in ipcr_ratings per (faculty, semester, requirement_name)
--             → every new approval overwrote the same row
-- After this:  one row per submission → scores are AVERAGED across all
--              approved submissions for the same requirement
-- ============================================================


-- ── STEP 1: Add submission_id column ─────────────────────────────────────────
-- Links each ipcr_ratings row back to the exact faculty_submissions record
-- that triggered it.

ALTER TABLE `ipcr_ratings`
    ADD COLUMN `submission_id` int(11) DEFAULT NULL
        COMMENT 'FK to faculty_submissions.id — one rating row per approved submission'
    AFTER `requirement_id`;


-- ── STEP 2: Drop the old unique key ──────────────────────────────────────────
-- The old key (faculty_id, academic_year, semester, requirement_name) allowed
-- only one row per requirement, forcing the overwrite behaviour.

ALTER TABLE `ipcr_ratings`
    DROP INDEX `unique_ipcr_rating`;


-- ── STEP 3: Add new unique key on submission_id ───────────────────────────────
-- One rating row per submission. Re-approving the same submission updates
-- its row (ON DUPLICATE KEY UPDATE in PHP), not a different one.

ALTER TABLE `ipcr_ratings`
    ADD UNIQUE KEY `unique_ipcr_per_submission` (`faculty_id`, `academic_year`, `semester`, `submission_id`);


-- ── STEP 4: Optional — index requirement_name for fast averaging queries ──────

ALTER TABLE `ipcr_ratings`
    ADD INDEX `idx_req_name` (`faculty_id`, `academic_year`, `semester`, `requirement_name`);


-- ── STEP 5: Clear any existing auto-rated rows ───────────────────────────────
-- Old rows have submission_id = NULL and were single-row-per-requirement.
-- Removing them lets the new per-submission logic start clean.
-- ⚠️  If you have manually-entered rows you want to keep, comment this out
--    and handle them separately.

DELETE FROM `ipcr_ratings` WHERE `rated_by` = 0;


-- ── VERIFY ───────────────────────────────────────────────────────────────────

SHOW COLUMNS FROM `ipcr_ratings`;
SHOW INDEX  FROM `ipcr_ratings`;
