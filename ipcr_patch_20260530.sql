-- ============================================================
-- IPCR SYSTEM PATCH — 2026-05-30
-- Apply this to your cte_system database.
-- Safe to run multiple times (all statements use ON DUPLICATE KEY
-- or UPDATE with a WHERE clause — no duplicates will be created).
-- ============================================================


-- ────────────────────────────────────────────────────────────
-- PATCH 1 — Fix missing sa_key values in requirement_library
--
-- "Final Exam" and "Grade Sheet" had sa_key = NULL, which caused
-- the auto-rater to skip them entirely.
-- ────────────────────────────────────────────────────────────

UPDATE requirement_library
    SET sa_key = 'SA4a'
    WHERE id = 3 AND requirement_name = 'Final Exam';

UPDATE requirement_library
    SET sa_key = 'SA4d'
    WHERE id = 16 AND requirement_name = 'Grade Sheet';


-- ────────────────────────────────────────────────────────────
-- PATCH 2 — Semester dates (Academic Year 2026-2027, 1st Semester)
--
-- These drive ALL timeliness (T) auto-scoring:
--   opening_of_classes → Course Syllabus, Faculty Load/Profile
--   midterm_exam_date  → Midterm Exams, TOS-Midterm
--   final_exam_date    → Final Exams, TOS-Final, Item Analysis, Grade Sheets
--   end_of_semester    → Sample Student Projects
--
-- ⚠️  EDIT THE DATES BELOW to match your school calendar before running.
-- ────────────────────────────────────────────────────────────

INSERT INTO settings (setting_key, setting_value, updated_at)
VALUES (
    'semester_dates',
    JSON_OBJECT(
        'academic_year',     '2026-2027',
        'semester',          '1st',
        'opening_of_classes','2026-08-18',   -- ← change to actual OOC date
        'midterm_exam_date', '2026-10-05',   -- ← change to actual midterm date
        'final_exam_date',   '2026-11-30',   -- ← change to actual final exam date
        'end_of_semester',   '2026-12-15'    -- ← change to actual end-of-sem date
    ),
    NOW()
)
ON DUPLICATE KEY UPDATE
    setting_value = JSON_OBJECT(
        'academic_year',     '2026-2027',
        'semester',          '1st',
        'opening_of_classes','2026-08-18',
        'midterm_exam_date', '2026-10-05',
        'final_exam_date',   '2026-11-30',
        'end_of_semester',   '2026-12-15'
    ),
    updated_at = NOW();


-- ────────────────────────────────────────────────────────────
-- PATCH 3 — Active semester (set to 2026-2027, 1st)
--
-- The auto-rater reads this to know which AY+semester to use
-- when pulling faculty loads and deadline records.
-- ────────────────────────────────────────────────────────────

INSERT INTO settings (setting_key, setting_value, updated_at)
VALUES (
    'active_semester',
    '{"academic_year":"2026-2027","semester":"1st"}',
    NOW()
)
ON DUPLICATE KEY UPDATE
    setting_value = '{"academic_year":"2026-2027","semester":"1st"}',
    updated_at    = NOW();


-- ────────────────────────────────────────────────────────────
-- PATCH 4 — Faculty loads for 2026-2027, 1st semester
--
-- The current faculty_loads rows reference AY 2029-2030
-- (test data). These inserts add the correct AY rows.
-- ────────────────────────────────────────────────────────────

INSERT INTO faculty_loads (faculty_id, academic_year, semester, course_count)
VALUES
    ('T124',         '2026-2027', '1st', 4),
    ('TTT324',       '2026-2027', '1st', 4),
    ('T32-3234-223', '2026-2027', '1st', 4),
    ('TRT367',       '2026-2027', '1st', 4)
ON DUPLICATE KEY UPDATE
    course_count = VALUES(course_count),
    updated_at   = NOW();


-- ────────────────────────────────────────────────────────────
-- PATCH 5 — Flag Raising manual rating override (SA5a_flag_manual)
--
-- Use this to give a faculty member a manual 1–5 rating
-- instead of the default present=5 / absent=1 auto rule.
--
-- Scenario: T124 was absent at the flag raising event on 2026-05-24
-- but has a valid excuse or the admin wants to assign a different score.
--
-- Remove or comment out this block if you want to keep the
-- attendance-derived auto score (absent = 1) for T124.
-- ────────────────────────────────────────────────────────────

INSERT INTO manual_ratings
    (faculty_id, category, score, academic_year, semester, notes, rated_by)
VALUES
    ('T124', 'SA5a_flag_manual', 3, '2026-2027', '1st',
     'Absent on 2026-05-24 flag raising — excused; admin override applied.', 20)
ON DUPLICATE KEY UPDATE
    score      = 3,
    notes      = 'Absent on 2026-05-24 flag raising — excused; admin override applied.',
    rated_by   = 20,
    updated_at = NOW();

-- ────────────────────────────────────────────────────────────
-- PATCH 6 — Verify the patch (run these SELECTs to confirm)
-- ────────────────────────────────────────────────────────────

SELECT id, requirement_name, sa_key
FROM requirement_library
WHERE id IN (3, 16, 18, 21, 22);
-- Expected: Final Exam=SA4a, Grade Sheet=SA4d, Flag Raising=SA5a,
--           Course Syllabus=SA1a, Instructional Materials=SA1b

SELECT setting_key, setting_value
FROM settings
WHERE setting_key IN ('semester_dates', 'active_semester');
-- Expected: both rows populated with 2026-2027 / 1st data

SELECT faculty_id, academic_year, semester, course_count
FROM faculty_loads
WHERE academic_year = '2026-2027';
-- Expected: 4 faculty rows, each with course_count

SELECT faculty_id, category, score, academic_year, semester, notes
FROM manual_ratings
WHERE category = 'SA5a_flag_manual';
-- Expected: T124 / 3 / 2026-2027 / 1st
