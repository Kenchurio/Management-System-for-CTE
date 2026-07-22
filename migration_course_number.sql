-- ============================================================
-- Migration: Add course_number to faculty_submissions
-- Allows one submission per (requirement_id, faculty_id, course_number)
-- ============================================================

-- 1. Add course_number column (NULL = old/legacy rows before this change)
ALTER TABLE `faculty_submissions`
  ADD COLUMN IF NOT EXISTS `course_number` tinyint(1) DEFAULT NULL
    COMMENT 'Which course slot this submission is for (1, 2, 3, …). NULL for task submissions and single-submission requirements.'
  AFTER `submission_type`;

-- 2. Unique constraint so faculty cannot submit twice for the same requirement + course
ALTER TABLE `faculty_submissions`
  ADD UNIQUE KEY IF NOT EXISTS `uq_submission_req_faculty_course`
    (`requirement_id`, `faculty_id`, `course_number`);

-- ============================================================
-- Migration: Add is_per_course flag to requirement_library
-- Controls whether a requirement needs one submission per course
-- or just one per faculty per semester
-- ============================================================

-- 3. Add is_per_course column
ALTER TABLE `requirement_library`
  ADD COLUMN IF NOT EXISTS `is_per_course` tinyint(1) NOT NULL DEFAULT 0
    COMMENT '1 = faculty must submit one per course taught (e.g. syllabus, exams). 0 = single submission per semester (e.g. faculty profile).'
  AFTER `sa_key`;

-- 4. Set per-course = 1 for SA1 and SA4 requirements (one per course taught)
UPDATE `requirement_library` SET `is_per_course` = 1
  WHERE `requirement_name` IN (
    'Course Syllabus',
    'Instructional Materials',
    'Midterm Exams',
    'Final Exams',
    'TOS - Midterm',
    'TOS - Final',
    'Item Analysis',
    'Grade Sheets',
    'Sample Student Projects'
  );

-- 5. Single-submission requirements stay at 0 (default):
--    'Grade Sheet' (legacy, no sa_key), 'Faculty Individual Load',
--    'Faculty Profile', 'Flag Raising Attendance'

-- Note: any future requirement added via add_requirement_to_library.php
-- will default to is_per_course=0. Set it to 1 manually if needed,
-- or update add_requirement_to_library.php to accept this flag.
