-- ============================================================
-- IPCR SYSTEM PATCH — 2026-06-01  (3-issue fix)
-- Apply this ONCE to your cte_system database.
-- Safe to re-run — all DDL uses IF NOT EXISTS / MODIFY.
-- ============================================================


-- ────────────────────────────────────────────────────────────
-- FIX 1 — avg_score generated column: add Q-only fallback
--
-- Problem: avg_score is NULL when score_timeliness is NULL
-- (e.g. semester dates not yet configured).  Any UI panel
-- reading avg_score directly sees blank.
--
-- Fix: add a third WHEN branch that returns score_quality
-- alone when only Q is set and E & T are both NULL.
-- The final IPCR score (ipcr_calculate_all) is unaffected
-- because it reads the raw Q/E/T columns — this only fixes
-- the display column.
-- ────────────────────────────────────────────────────────────

ALTER TABLE `ipcr_ratings`
  MODIFY COLUMN `avg_score` decimal(4,2) GENERATED ALWAYS AS (
    CASE
      WHEN `score_quality`    IS NOT NULL
       AND `score_efficiency` IS NOT NULL
       AND `score_timeliness` IS NOT NULL
        THEN ROUND((`score_quality` + `score_efficiency` + `score_timeliness`) / 3, 2)
      WHEN `score_quality`    IS NOT NULL
       AND `score_efficiency` IS NOT NULL
        THEN ROUND((`score_quality` + `score_efficiency`) / 2, 2)
      WHEN `score_quality`    IS NOT NULL
        THEN ROUND(`score_quality` / 1, 2)   -- Q-only fallback (T still NULL)
      ELSE NULL
    END
  ) STORED COMMENT 'Display average of scored dimensions; NULL only when ALL are NULL';


-- ────────────────────────────────────────────────────────────
-- FIX 3 — Multi-semester dates: replace single settings row
--          with a dedicated table (one row per AY + semester)
--
-- Problem: saving new semester dates overwrites the old ones.
-- When a second semester starts, old T scores become NULL
-- because ipcr_get_semester_dates() finds no matching row.
--
-- Fix: create semester_dates table with a unique key on
-- (academic_year, semester).  The old settings row is migrated
-- automatically if it contains valid data.
-- ────────────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `semester_dates` (
  `id`                 int(11)           NOT NULL AUTO_INCREMENT,
  `academic_year`      varchar(20)       NOT NULL,
  `semester`           enum('1st','2nd') NOT NULL,
  `opening_of_classes` date              DEFAULT NULL,
  `midterm_exam_date`  date              DEFAULT NULL,
  `final_exam_date`    date              DEFAULT NULL,
  `end_of_semester`    date              DEFAULT NULL,
  `created_at`         timestamp         NOT NULL DEFAULT current_timestamp(),
  `updated_at`         timestamp         NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_semester` (`academic_year`, `semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='One row per (academic_year, semester). Replaces the single settings.semester_dates key.';

-- Migrate existing settings row (if it has valid academic_year + semester)
INSERT IGNORE INTO `semester_dates`
    (`academic_year`, `semester`,
     `opening_of_classes`, `midterm_exam_date`, `final_exam_date`, `end_of_semester`)
SELECT
    JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.academic_year')),
    JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.semester')),
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.opening_of_classes')), ''),
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.midterm_exam_date')),  ''),
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.final_exam_date')),    ''),
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.end_of_semester')),    '')
FROM settings
WHERE setting_key = 'semester_dates'
  AND JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.academic_year')) != ''
  AND JSON_UNQUOTE(JSON_EXTRACT(setting_value, '$.semester'))      != '';

-- Keep the old settings row intact for backwards compatibility
-- (ipcr_get_semester_dates() now reads the new table first, falls back to settings)


-- ────────────────────────────────────────────────────────────
-- FIX 2 — SA3 structural dilution: store SA3 weight multiplier
--
-- Problem: SA3 (Classroom Observation) has a spec weight of 25%
-- but contributes max=5 while per-course requirements contribute
-- max=15 each. With 3 courses SA3 represents < 6% numerically.
--
-- Fix: scale SA3's earned/max by 3 (≈ typical course count) so
-- its contribution is max=15, matching one per-course requirement.
-- ipcr_calculate_all() reads IPCR_SA3_MAX_MULTIPLIER to scale.
--
-- NOTE: No schema change needed — the multiplier is a PHP constant
-- (see ipcr_rating_helper.php).  This SQL entry documents the
-- design decision and allows future runtime override if needed.
-- ────────────────────────────────────────────────────────────

INSERT INTO settings (setting_key, setting_value, updated_at)
VALUES ('sa3_max_multiplier', '3', NOW())
ON DUPLICATE KEY UPDATE
    setting_value = '3',
    updated_at    = NOW();


-- ────────────────────────────────────────────────────────────
-- Verification queries (run after applying the patch)
-- ────────────────────────────────────────────────────────────

-- 1. Confirm avg_score column definition updated
SHOW CREATE TABLE ipcr_ratings\G

-- 2. Confirm semester_dates table created and populated
SELECT * FROM semester_dates;

-- 3. Confirm SA3 multiplier setting
SELECT * FROM settings WHERE setting_key = 'sa3_max_multiplier';
