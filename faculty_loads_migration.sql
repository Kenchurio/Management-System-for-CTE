-- ============================================================
-- MIGRATION: Add faculty_loads table
-- Purpose: Track how many courses each faculty is teaching
--          per semester so the system can correctly score
--          SA1 (Instructional Materials) completion.
--
-- Run this once against your existing database.
-- ============================================================

CREATE TABLE IF NOT EXISTS `faculty_loads` (
  `id`            int(11)           NOT NULL AUTO_INCREMENT,
  `faculty_id`    varchar(30)       NOT NULL,
  `academic_year` varchar(20)       NOT NULL,
  `semester`      enum('1st','2nd') NOT NULL,
  `course_count`  int(11)           NOT NULL DEFAULT 1,
  `created_at`    timestamp         NOT NULL DEFAULT current_timestamp(),
  `updated_at`    timestamp         NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_load` (`faculty_id`, `academic_year`, `semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Optional: seed with a default of 1 course for all current faculty
-- (remove / adjust before running if you already know the actual loads)
-- INSERT INTO faculty_loads (faculty_id, academic_year, semester, course_count)
-- SELECT faculty_id,
--        JSON_UNQUOTE(JSON_EXTRACT(
--            (SELECT setting_value FROM settings WHERE setting_key = 'active_semester'),
--            '$.academic_year'
--        )),
--        JSON_UNQUOTE(JSON_EXTRACT(
--            (SELECT setting_value FROM settings WHERE setting_key = 'active_semester'),
--            '$.semester'
--        )),
--        1
-- FROM users
-- WHERE role = 'faculty'
-- ON DUPLICATE KEY UPDATE course_count = course_count;
