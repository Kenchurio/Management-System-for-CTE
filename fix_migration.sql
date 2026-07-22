-- ============================================================
--  CTE System — Fix Migration
--  Run once on your cte_system database.
--  Safe to re-run (uses IF NOT EXISTS / MODIFY / checks).
-- ============================================================

-- ── 1. Fix faculty_submissions.faculty_id length (varchar 10 → 30) ──────────
--  Root cause: IDs like T32-3234-223 (14 chars) were silently truncated.
ALTER TABLE `faculty_submissions`
    MODIFY COLUMN `faculty_id` varchar(30) NOT NULL;

-- ── 2. Add submission_id column to ipcr_ratings if it doesn't exist ─────────
--  ipcr_auto_rate.php writes one row per approved submission keyed by
--  submission_id. The original table was missing this column.
ALTER TABLE `ipcr_ratings`
    ADD COLUMN IF NOT EXISTS `submission_id` int(11) DEFAULT NULL
        COMMENT 'FK to faculty_submissions.id — one row per approved submission';

-- ── 3. Drop the old unique key that prevented per-submission rows ────────────
--  The old key (faculty_id, academic_year, semester, requirement_name) caused
--  ON DUPLICATE KEY UPDATE to collapse all submissions for the same requirement
--  into one row, overwriting scores each time and breaking per-submission averaging.
ALTER TABLE `ipcr_ratings`
    DROP INDEX IF EXISTS `unique_ipcr_rating`;

-- ── 4. Add the correct per-submission unique key ─────────────────────────────
--  Now each approval produces its own row. Re-approving the same submission
--  safely overwrites only that submission's row.
ALTER TABLE `ipcr_ratings`
    ADD UNIQUE KEY IF NOT EXISTS `unique_ipcr_per_submission`
        (`faculty_id`, `academic_year`, `semester`, `submission_id`);

-- ── 5. Add index for fast lookups by faculty/semester ────────────────────────
ALTER TABLE `ipcr_ratings`
    ADD INDEX IF NOT EXISTS `idx_faculty_semester`
        (`faculty_id`, `academic_year`, `semester`);

-- ── 6. Remove score columns from faculty_submissions (redundant, now in ipcr_ratings) ─
--  These columns were never written by the approval flow because ipcr_auto_rate.php
--  writes to ipcr_ratings instead. Keeping them caused confusion about where
--  scores live. Scores are now exclusively in ipcr_ratings.
--  (Commented out by default — uncomment if you want to clean the table.)
-- ALTER TABLE `faculty_submissions`
--     DROP COLUMN IF EXISTS `score_quality`,
--     DROP COLUMN IF EXISTS `score_efficiency`,
--     DROP COLUMN IF EXISTS `score_timeliness`,
--     DROP COLUMN IF EXISTS `avg_score`,
--     DROP COLUMN IF EXISTS `rated_at`,
--     DROP COLUMN IF EXISTS `rated_by_id`;

-- ── 7. Ensure requirement_library entries have sa_key set ────────────────────
--  Items added before the IPCR redesign may have NULL sa_key.
--  This patches the known library entries.
UPDATE `requirement_library` SET `sa_key` = 'SA4a', `category` = 'SA4_assessment', `is_per_course` = 1
    WHERE `requirement_name` IN ('Final Exam', 'Final Exams') AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA4a', `category` = 'SA4_assessment', `is_per_course` = 1
    WHERE `requirement_name` IN ('Midterm Exam', 'Midterm Exams') AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA4d', `category` = 'SA4_assessment', `is_per_course` = 1
    WHERE `requirement_name` IN ('Grade Sheet', 'Grade Sheets') AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA4b', `category` = 'SA4_assessment', `is_per_course` = 1
    WHERE `requirement_name` IN ('TOS - Midterm') AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA4b', `category` = 'SA4_assessment', `is_per_course` = 1
    WHERE `requirement_name` IN ('TOS - Final') AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA4c', `category` = 'SA4_assessment', `is_per_course` = 1
    WHERE `requirement_name` = 'Item Analysis' AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA1b', `category` = 'SA1_instructional_materials', `is_per_course` = 1
    WHERE `requirement_name` = 'Instructional Materials' AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA2a', `category` = 'SA2_classroom_instruction', `is_per_course` = 0
    WHERE `requirement_name` IN ('Faculty Individual Load', 'Faculty Profile') AND (`sa_key` IS NULL OR `sa_key` = '');

UPDATE `requirement_library` SET `sa_key` = 'SA4d', `category` = 'SA4_assessment', `is_per_course` = 1
    WHERE `requirement_name` = 'Sample Student Projects' AND (`sa_key` IS NULL OR `sa_key` = '');

-- Done.
SELECT 'Migration complete.' AS status;
