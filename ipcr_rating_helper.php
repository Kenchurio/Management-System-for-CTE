<?php
/**
 * ipcr_rating_helper.php  —  IPCR EQT Scoring Engine (v2 — June 2026)
 *
 * RATING RULES (from approved Integration Guide):
 * ─────────────────────────────────────────────────────────────────────────────────
 * Each requirement is scored on THREE dimensions (each 0–5 ★):
 *   E  Effectiveness  (0–5)
 *   Q  Quality        (0–5)
 *   T  Timeliness     (0–5)
 *
 * PER-REQUIREMENT SCORE (single submission)
 *   Requirement Score (%) = (Total Earned ÷ Maximum Possible) × 100
 *   Maximum Possible = count(non-null dims) × 5
 *   E.g. E+Q+T all scored → max=15; T null → max=10; Q-only → max=5
 *
 * MULTIPLE SUBMISSIONS UNDER THE SAME REQUIREMENT (e.g. per-course syllabi)
 *   1. Calculate each submission’s score % individually.
 *   2. Average those scores — do NOT sum directly into the final score.
 *   3. Use the averaged score as the requirement’s final contribution.
 *   Example: Syllabi earning 4, 2, 3 pts each (out of 5)
 *            Avg = (4+2+3) ÷ 3 = 3  (NOT 9)
 *
 * SERVICE AREA SCORE  (multiple requirements)
 *   SA % = (Σ req avg-earned ÷ Σ req avg-max) × 100
 *
 * OVERALL IPCR SCORE
 *   Overall % = (Σ all req avg-earned ÷ Σ all req avg-max) × 100
 *   Final Rating (0–5) = Overall % ÷ 20
 *
 * ADJECTIVAL THRESHOLDS
 *   4.21–5.00 Outstanding | 3.41–4.20 Very Satisfactory | 2.61–3.40 Satisfactory
 *   1.81–2.60 Unsatisfactory | 0.00–1.80 Poor
 *
 * SA KEYS in use:  SA1 (Course Syllabus, Instructional Materials)
 *                  SA2 (Faculty Individual Load, Faculty Profile)
 *                  SA4 (Midterm/Final Exams, TOS, Item Analysis, Grade Sheet,
 *                       Sample Student Projects)
 *                  SA5 (Flag Raising Attendance)
 *                  SA3 (Classroom Observation — manual score, single value 1–5)
 *
 * NOTE: Only requirements that rely on semester dates are affected when semester
 *       dates change.  Requirements with no date-dependence (e.g. IM revisions)
 *       are scored from submission metadata alone.
 */


// ── Requirement Map ──────────────────────────────────────────────────────────
// Maps requirement_name  →  ['sa' => top-level SA group, 'label' => short name]
define('IPCR_REQUIREMENT_MAP', [
    // SA1
    'Course Syllabus'         => ['sa' => 'SA1', 'label' => 'Course Syllabus'],
    'Instructional Materials' => ['sa' => 'SA1', 'label' => 'Instructional Materials'],

    // SA2
    'Faculty Individual Load' => ['sa' => 'SA2', 'label' => 'Individual Faculty Load'],
    'Faculty Profile'         => ['sa' => 'SA2', 'label' => 'Faculty Profile'],

    // SA4
    'Midterm Exam'            => ['sa' => 'SA4', 'label' => 'Midterm Examination'],
    'Midterm Exams'           => ['sa' => 'SA4', 'label' => 'Midterm Examinations'],
    'Final Exam'              => ['sa' => 'SA4', 'label' => 'Final Examination'],
    'Final Exams'             => ['sa' => 'SA4', 'label' => 'Final Examinations'],
    'TOS - Midterm'           => ['sa' => 'SA4', 'label' => 'TOS (Midterm)'],
    'TOS - Final'             => ['sa' => 'SA4', 'label' => 'TOS (Final)'],
    'Item Analysis'           => ['sa' => 'SA4', 'label' => 'Item Analysis'],
    'Grade Sheet'             => ['sa' => 'SA4', 'label' => 'Grade Sheet'],
    'Grade Sheets'            => ['sa' => 'SA4', 'label' => 'Grade Sheets'],
    'Sample Student Projects' => ['sa' => 'SA4', 'label' => 'Sample Student Projects'],

    // SA5
    'Flag Raising Attendance' => ['sa' => 'SA5', 'label' => 'Flag Raising Ceremony'],
]);

// SA weights — informational only; the flat formula (total ÷ max × 100) is used
// for the final score, NOT a weighted average.
define('IPCR_SA_WEIGHTS', [
    'SA1' => 0.10,
    'SA2' => 0.10,
    'SA3' => 0.25,
    'SA4' => 0.10,
    'SA5' => 0.02,
]);

// SA3 weight multiplier is no longer a hardcoded constant.
// ipcr_calculate_all() now reads the faculty's actual course_count from
// faculty_loads and uses that as the multiplier, so SA3's contribution scales
// correctly regardless of teaching load.


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 1 — TIMELINESS SCALES
//  (approved from Integration Guide — do NOT change band values)
// ════════════════════════════════════════════════════════════════════════════

/**
 * SA1-A (Course Syllabus) — Timeliness relative to Opening of Classes (OOC).
 *
 *   days = submission_date − OOC  (negative = submitted before OOC)
 *   ≤ −4   → 5 ★  (4 days or earlier before OOC)
 *   −3..−1 → 4 ★  (1–3 days before OOC)
 *    0     → 3 ★  (on OOC / during opening week)
 *   1..3   → 2 ★  (1–3 days after OOC)
 *   ≥ 4    → 1 ★  (4 days or beyond after OOC)
 */
function ipcr_timeliness_ooc(string $submission_date, string $ooc_date): int {
    $days = _ipcr_days_diff($submission_date, $ooc_date);
    if ($days <= -4) return 5;
    if ($days <= -1) return 4;
    if ($days === 0) return 3;
    if ($days <=  3) return 2;
    return 1;
}

/**
 * SA4 exams / TOS — Timeliness relative to Conduct of Exam (COE).
 *
 *   ≤ −7   → 5 ★  (7 days or more before COE)
 *   −6..−5 → 4 ★  (5–6 days before COE)
 *   −4..−3 → 3 ★  (3–4 days before COE)
 *    −2    → 2 ★  (2 days before COE)
 *   ≥ −1   → 1 ★  (1 day before or on/after COE)
 */
function ipcr_timeliness_coe(string $submission_date, string $exam_date): int {
    $days = _ipcr_days_diff($submission_date, $exam_date);
    if ($days <= -7) return 5;
    if ($days <= -5) return 4;
    if ($days <= -3) return 3;
    if ($days <= -2) return 2;
    return 1;
}

/**
 * SA4-C — Item Analysis — days AFTER final exam.
 *
 *   ≤ 15   → 5 ★
 *   16–17  → 4 ★  (Integration Guide says "17 days after COE")
 *   18–19  → 3 ★  ("19 working days after COE")
 *   20–21  → 2 ★  ("21 working days after COE")
 *   ≥ 22   → 1 ★  (23+ working days)
 *
 *   Note: submitted BEFORE the exam → 1 ★ (invalid for a post-exam document).
 */
function ipcr_timeliness_item_analysis(string $submission_date, string $final_exam_date): int {
    $days = _ipcr_days_diff($submission_date, $final_exam_date);
    if ($days < 0)   return 1;
    if ($days <= 15) return 5;
    if ($days <= 17) return 4;
    if ($days <= 19) return 3;
    if ($days <= 21) return 2;
    return 1;
}

/**
 * SA4-D — Grade Sheet — days AFTER final exam.
 *
 *   ≤ 8    → 5 ★  (8 days after exam)
 *   9      → 4 ★  (9 days)
 *   10     → 3 ★  (10 days)
 *   11     → 2 ★  (11 days)
 *   ≥ 12   → 1 ★  (12 days or beyond)
 *
 *   Note: submitted BEFORE the exam → 1 ★ (invalid for a post-exam document).
 */
function ipcr_timeliness_grade_sheet(string $submission_date, string $final_exam_date): int {
    $days = _ipcr_days_diff($submission_date, $final_exam_date);
    if ($days < 0)   return 1;
    if ($days <=  8) return 5;
    if ($days <=  9) return 4;
    if ($days <= 10) return 3;
    if ($days <= 11) return 2;
    return 1;
}

/**
 * SA4 — Sample Student Projects — days relative to End of Semester.
 *
 *   < 0   → 5 ★  (before end of semester)
 *   = 0   → 4 ★  (on the last day)
 *   1–3   → 3 ★
 *   4–7   → 2 ★
 *   > 7   → 1 ★
 */
function ipcr_timeliness_projects(string $submission_date, string $end_of_semester): int {
    $days = _ipcr_days_diff($submission_date, $end_of_semester);
    if ($days <  0) return 5;
    if ($days === 0) return 4;
    if ($days <= 3) return 3;
    if ($days <= 7) return 2;
    return 1;
}

/**
 * SA1-B — Instructional Materials — timeliness by revision count.
 *
 *   0 revisions → 5 ★  (no revision)
 *   1           → 4 ★  (revised once)
 *   2           → 3 ★  (revised twice)
 *   3           → 2 ★  (revised thrice)
 *   ≥ 4         → 1 ★  (revised 4+ times)
 */
function ipcr_timeliness_im_revisions(int $revision_count): int {
    if ($revision_count <= 0) return 5;
    if ($revision_count === 1) return 4;
    if ($revision_count === 2) return 3;
    if ($revision_count === 3) return 2;
    return 1;
}


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 2 — QUALITY SCALES
// ════════════════════════════════════════════════════════════════════════════

/**
 * Standard percentage-to-stars Quality scale (used by most SA requirements):
 *
 *   100%        → 5 ★
 *   91 – 99%    → 4 ★
 *   81 – 90%    → 3 ★
 *   71 – 80%    → 2 ★
 *   < 71%       → 1 ★
 *
 *  "Percentage" = approved_count / expected_count × 100
 */
function ipcr_quality_pct(int $approved_count, int $expected_count): int {
    if ($expected_count <= 0) return 1;
    $pct = ($approved_count / $expected_count) * 100;
    if ($pct >= 100) return 5;
    if ($pct >= 91)  return 4;
    if ($pct >= 81)  return 3;
    if ($pct >= 71)  return 2;
    return 1;
}

/**
 * SA1-B (Instructional Materials) Quality — from IPCR form:
 *   5: Complete and approved by the IMDC
 *   4: Complete IM developed
 *   3: Portions or parts of lessons IMs are developed
 *   0: No IM / aids
 * Default: 5 for first approved submission, 4 for subsequent (no IMDC approval
 *          tracked in system). Override manually as needed.
 */
function ipcr_quality_im(int $approved_count): int {
    // First approved = complete IM = 5; each additional gets 4
    if ($approved_count <= 0) return 1;
    return 5;
}

/**
 * SA5 — Flag Raising Quality / Effectiveness (attendance-derived):
 *
 *   95–100% → 5 ★
 *   76– 94% → 4 ★
 *   70– 75% → 3 ★
 *   50– 69% → 2 ★
 *   < 50%   → 1 ★
 */
function ipcr_quality_flag(float $attendance_pct): int {
    if ($attendance_pct >= 95) return 5;
    if ($attendance_pct >= 76) return 4;
    if ($attendance_pct >= 70) return 3;
    if ($attendance_pct >= 50) return 2;
    return 1;
}


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 3 — EFFECTIVENESS (E) SCALES
//  For most requirements E mirrors the same percentage logic as Q.
//  Where the IPCR form lists "N/A" for E, we still compute it identically
//  to Q for completeness (admin can override via ipcr_ratings.score_efficiency).
// ════════════════════════════════════════════════════════════════════════════

/**
 * Standard efficiency: approved count vs. expected (course_count).
 * Used for: Course Syllabus, exams, TOS, Item Analysis, Grade Sheet,
 *           Sample Student Projects, Faculty Load, Faculty Profile.
 *
 *   100%       → 5 ★
 *   75 – 99%   → 4 ★
 *   50 – 74%   → 3 ★
 *   25 – 49%   → 2 ★
 *   < 25%      → 1 ★
 */
function ipcr_efficiency_pct(int $approved_count, int $course_count): int {
    if ($course_count <= 0) return 1;
    $pct = ($approved_count / $course_count) * 100;
    if ($pct >= 100) return 5;
    if ($pct >= 75)  return 4;
    if ($pct >= 50)  return 3;
    if ($pct >= 25)  return 2;
    return 1;
}

/**
 * SA5 — Flag Raising efficiency (same band as quality for flag):
 * Uses ipcr_quality_flag() since E and Q share the same attendance-pct scale.
 */
function ipcr_efficiency_flag(float $attendance_pct): int {
    return ipcr_quality_flag($attendance_pct);
}


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 4 — PER-REQUIREMENT EQT SCORE  (E + Q + T  out of 15)
// ════════════════════════════════════════════════════════════════════════════

/**
 * Returns ['e'=>int, 'q'=>int, 't'=>int|null, 'earned'=>int, 'max'=>int]
 * for one submission, or null if this requirement is not auto-rated.
 *
 * 'earned' = sum of non-null dimensions.
 * 'max'    = count of non-null dimensions × 5.
 *
 * @param string $req_name        Canonical name from requirement_library
 * @param string $submission_date  Y-m-d or datetime
 * @param array  $sem_dates        From ipcr_get_semester_dates()
 * @param int    $course_count     Faculty's total courses this semester
 * @param int    $approved_count   How many approved submissions for this req
 * @param int    $revision_count   Used by Instructional Materials only
 */
function ipcr_eqt_for_submission(
    string $req_name,
    string $submission_date,
    array  $sem_dates,
    int    $course_count,
    int    $approved_count,
    int    $revision_count = 0
): ?array {

    $ooc = $sem_dates['opening_of_classes'] ?? '';
    $mid = $sem_dates['midterm_exam_date']  ?? '';
    $fin = $sem_dates['final_exam_date']    ?? '';
    $eos = $sem_dates['end_of_semester']    ?? '';
    $sd  = substr($submission_date, 0, 10); // normalise to Y-m-d

    switch ($req_name) {

        // ── SA1-A: Course Syllabus ──────────────────────────────────────────
        // Q = 5 always for an approved submission — the submission is complete
        //     by definition. Q must not be penalised because other course
        //     syllabi haven't been approved yet (that is E's job).
        // E = cumulative coverage ratio (approved so far ÷ total course load).
        // T = days relative to Opening of Classes.
        case 'Course Syllabus':
            $q = 5;
            $e = ipcr_efficiency_pct($approved_count, $course_count);
            $t = ($ooc && $sd) ? ipcr_timeliness_ooc($sd, $ooc) : null;
            break;

        // ── SA1-B: Instructional Materials ─────────────────────────────────
        case 'Instructional Materials':
            $q = ipcr_quality_im($approved_count);
            $e = ipcr_efficiency_pct($approved_count, $course_count);
            $t = ipcr_timeliness_im_revisions($revision_count);
            break;

        // ── SA2-A: Faculty Individual Load ──────────────────────────────────
        case 'Faculty Individual Load':
            $pct = ipcr_quality_pct($approved_count, 1); // single doc per sem
            $q   = $pct;
            $e   = $pct;
            $t   = ($ooc && $sd) ? ipcr_timeliness_ooc($sd, $ooc) : null;
            break;

        // ── SA2-B: Faculty Profile ──────────────────────────────────────────
        case 'Faculty Profile':
            $pct = ipcr_quality_pct($approved_count, 1);
            $q   = $pct;
            $e   = $pct;
            $t   = ($ooc && $sd) ? ipcr_timeliness_ooc($sd, $ooc) : null;
            break;

        // ── SA4-A: Midterm Exam / TOS-Midterm ──────────────────────────────
        // Q = 5 for every approved per-course submission (approved = complete).
        // E = cumulative coverage ratio.
        case 'Midterm Exam':
        case 'Midterm Exams':
        case 'TOS - Midterm':
            $q = 5;
            $e = ipcr_efficiency_pct($approved_count, $course_count);
            $t = ($mid && $sd) ? ipcr_timeliness_coe($sd, $mid) : null;
            break;

        // ── SA4-A: Final Exam / TOS-Final ──────────────────────────────────
        case 'Final Exam':
        case 'Final Exams':
        case 'TOS - Final':
            $q = 5;
            $e = ipcr_efficiency_pct($approved_count, $course_count);
            $t = ($fin && $sd) ? ipcr_timeliness_coe($sd, $fin) : null;
            break;

        // ── SA4-C: Item Analysis ────────────────────────────────────────────
        case 'Item Analysis':
            $q = 5;
            $e = ipcr_efficiency_pct($approved_count, $course_count);
            $t = ($fin && $sd) ? ipcr_timeliness_item_analysis($sd, $fin) : null;
            break;

        // ── SA4-D: Grade Sheet ──────────────────────────────────────────────
        case 'Grade Sheet':
        case 'Grade Sheets':
            $q = 5;
            $e = ipcr_efficiency_pct($approved_count, $course_count);
            $t = ($fin && $sd) ? ipcr_timeliness_grade_sheet($sd, $fin) : null;
            break;

        // ── SA4: Sample Student Projects ────────────────────────────────────
        case 'Sample Student Projects':
            $q = 5;
            $e = ipcr_efficiency_pct($approved_count, $course_count);
            $t = ($eos && $sd) ? ipcr_timeliness_projects($sd, $eos) : null;
            break;

        // ── SA5: Flag Raising — scored separately via ipcr_flag_score() ─────
        // Flag Raising has no per-submission EQT; it's a single attendance-based
        // aggregate. Return null here; the caller handles it via _ipcr_get_flag_score().
        case 'Flag Raising Attendance':
            return null;

        default:
            return null; // SA3 etc. — manual only
    }

    // ── Compute earned / max for this submission ──
    $vals = array_filter(
        ['e' => $e ?? null, 'q' => $q ?? null, 't' => $t ?? null],
        fn($v) => $v !== null
    );
    $earned = array_sum($vals);
    $max    = count($vals) * 5;

    return [
        'e'      => isset($e) ? _ipcr_clamp($e) : null,
        'q'      => isset($q) ? _ipcr_clamp($q) : null,
        't'      => isset($t) ? _ipcr_clamp($t) : null,
        'earned' => $earned,
        'max'    => $max,
        'pct'    => $max > 0 ? round(($earned / $max) * 100, 2) : null,
    ];
}


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 5 — SEMESTER DATES READER
// ════════════════════════════════════════════════════════════════════════════

/**
 * Returns semester_dates for a given (academic_year, semester) pair.
 * Keys: opening_of_classes, midterm_exam_date, final_exam_date, end_of_semester
 *
 * FIX 3 — Multi-semester dates (June 2026):
 *   Now reads from the dedicated `semester_dates` table (one row per AY+semester)
 *   so that old semesters' dates are never overwritten.
 *   Falls back to the legacy `settings.semester_dates` JSON row for deployments
 *   that have not yet run the migration (ipcr_patch_20260601.sql).
 *
 * If $academic_year and $semester are given, only the matching row is returned.
 * Passing empty strings returns the first row found (use only for UI display).
 */
function ipcr_get_semester_dates(mysqli $conn, string $academic_year = '', string $semester = ''): array {
    $defaults = [
        'academic_year'      => '',
        'semester'           => '',
        'opening_of_classes' => '',
        'midterm_exam_date'  => '',
        'final_exam_date'    => '',
        'end_of_semester'    => '',
    ];

    // ── Primary source: dedicated semester_dates table ───────────────────────
    // Check if the table exists (migration may not have run yet).
    $table_check = $conn->query("SHOW TABLES LIKE 'semester_dates'");
    if ($table_check && $table_check->num_rows > 0) {
        if ($academic_year !== '' && $semester !== '') {
            $stmt = $conn->prepare("
                SELECT academic_year, semester,
                       opening_of_classes, midterm_exam_date,
                       final_exam_date, end_of_semester
                FROM semester_dates
                WHERE academic_year = ? AND semester = ?
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param('ss', $academic_year, $semester);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    // Convert possible NULL dates to empty strings
                    return [
                        'academic_year'      => $row['academic_year'] ?? '',
                        'semester'           => $row['semester']      ?? '',
                        'opening_of_classes' => $row['opening_of_classes'] ?? '',
                        'midterm_exam_date'  => $row['midterm_exam_date']  ?? '',
                        'final_exam_date'    => $row['final_exam_date']    ?? '',
                        'end_of_semester'    => $row['end_of_semester']    ?? '',
                    ];
                }
            }
        } else {
            // No filter — return the most recently updated row (for UI display)
            $stmt = $conn->prepare("
                SELECT academic_year, semester,
                       opening_of_classes, midterm_exam_date,
                       final_exam_date, end_of_semester
                FROM semester_dates
                ORDER BY updated_at DESC LIMIT 1
            ");
            if ($stmt) {
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return [
                        'academic_year'      => $row['academic_year'] ?? '',
                        'semester'           => $row['semester']      ?? '',
                        'opening_of_classes' => $row['opening_of_classes'] ?? '',
                        'midterm_exam_date'  => $row['midterm_exam_date']  ?? '',
                        'final_exam_date'    => $row['final_exam_date']    ?? '',
                        'end_of_semester'    => $row['end_of_semester']    ?? '',
                    ];
                }
            }
        }
    }

    // ── Legacy fallback: settings.semester_dates JSON ────────────────────────
    // Used when migration has not been applied yet, or when semester_dates table
    // has no row for the requested semester.
    $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'semester_dates' LIMIT 1");
    if (!$stmt) return $defaults;
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return $defaults;

    $decoded = json_decode($row['setting_value'], true);
    if (!is_array($decoded)) return $defaults;
    $merged = array_merge($defaults, $decoded);

    if ($academic_year !== '' && $semester !== '') {
        $stored_year = $merged['academic_year'] ?? '';
        $stored_sem  = $merged['semester']      ?? '';
        if ($stored_year !== $academic_year || $stored_sem !== $semester) {
            return $defaults; // dates are for a different semester — return empty
        }
    }
    return $merged;
}

/**
 * Validation helper — returns an array of validation errors (empty = OK).
 * Called before any save operation.
 */
function ipcr_validate_semester_dates(array $sem_dates): array {
    $errors = [];
    $required = [
        'opening_of_classes' => 'Opening of Classes date',
        'midterm_exam_date'  => 'Midterm Exam date',
        'final_exam_date'    => 'Final Exam date',
        'end_of_semester'    => 'End of Semester date',
    ];
    foreach ($required as $key => $label) {
        if (empty($sem_dates[$key])) {
            $errors[] = "$label is missing.";
        } elseif (!strtotime($sem_dates[$key])) {
            $errors[] = "$label is not a valid date.";
        }
    }
    // Logical order check
    if (!$errors) {
        $ooc = strtotime($sem_dates['opening_of_classes']);
        $mid = strtotime($sem_dates['midterm_exam_date']);
        $fin = strtotime($sem_dates['final_exam_date']);
        $eos = strtotime($sem_dates['end_of_semester']);
        if ($mid <= $ooc) $errors[] = 'Midterm Exam must be after Opening of Classes.';
        if ($fin <= $mid) $errors[] = 'Final Exam must be after Midterm Exam.';
        if ($eos <= $fin) $errors[] = 'End of Semester must be after Final Exam.';
    }
    return $errors;
}


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 6 — OVERALL IPCR CALCULATOR
// ════════════════════════════════════════════════════════════════════════════

/**
 * Calculate the complete IPCR rating for a faculty member for one semester.
 *
 * Algorithm:
 *   0. Look up this faculty's course_count from faculty_loads (defaults to 1).
 *   1. Collect all scored rows from ipcr_ratings (one row per approved submission).
 *      For per-course requirements (e.g. Course Syllabus with 3 courses → 3 rows):
 *        - Average the earned scores across all course submissions.
 *        - Example: course_count=3, scores are 2+1+3=6 → avg = 6/3 = 2 (rounded).
 *          That averaged score (2) is the value that enters the final pool.
 *        - avg_max is similarly averaged, so the result is one entry at
 *          earned=avg_score, max=(avg_max) — comparable to a single-submission req.
 *      For single-submission requirements (Faculty Profile etc.):
 *        - One row → earned/max used directly.
 *   2. Add SA3 (classroom observation) from manual_ratings — score out of 5,
 *      scaled by the faculty's actual course_count so its pool weight matches
 *      one per-course requirement (earned = score × course_count,
 *      max = 5 × course_count).
 *   3. Add SA5 (flag raising) — attendance-derived score out of 5,
 *      contributes earned=score, max=5.
 *   4. Overall % = (Σ earned ÷ Σ max) × 100
 *   5. Final Rating = Overall % ÷ 20   (0–100 % → 0–5 scale)
 *
 * Returns array with keys:
 *   final_rating, overall_pct, total_earned, total_max,
 *   req_count, performance, color, sa_breakdown, calculation
 */
function ipcr_calculate_all(mysqli $conn, string $faculty_id, string $academic_year, string $semester): array {
    $empty = [
        'final_rating' => null,
        'overall_pct'  => null,
        'total_earned' => 0,
        'total_max'    => 0,
        // legacy alias kept for views that read 'total_score'
        'total_score'  => 0,
        'max_possible' => 0,
        'req_count'    => 0,
        'performance'  => 'N/A',
        'color'        => '#94a3b8',
        'sa_breakdown' => [],
        'calculation'  => '',
    ];

    if (!$faculty_id || !$academic_year || !$semester) return $empty;

    // ── Step 0: Fetch this faculty's actual course count ─────────────────────
    // Used for: (a) SA3 multiplier so its pool weight matches a per-course req,
    //           (b) confirming the averaging denominator is based on real load.
    $cc_stmt = $conn->prepare("
        SELECT course_count FROM faculty_loads
        WHERE faculty_id = ? AND academic_year = ? AND semester = ?
        LIMIT 1
    ");
    $cc_stmt->bind_param('sss', $faculty_id, $academic_year, $semester);
    $cc_stmt->execute();
    $cc_row = $cc_stmt->get_result()->fetch_assoc();
    $cc_stmt->close();
    $faculty_course_count = ($cc_row && (int)$cc_row['course_count'] > 0)
        ? (int)$cc_row['course_count']
        : 1; // safe default — avoids division by zero / zero multiplier

    // ── Step 1: Load rows from ipcr_ratings ──────────────────────────────────
    // Join requirement_library so we know which requirements are per-course
    // (is_per_course = 1). Per-course requirements are AVERAGED across course
    // submissions so that a 3-course faculty ends up with one earned/max=15
    // entry rather than earned/max=45.  Single-submission requirements (e.g.
    // Faculty Profile) are left as-is (one row → earned/max=15 already).
    $stmt = $conn->prepare("
        SELECT ir.requirement_name, ir.sa_key,
               ir.score_quality     AS q,
               ir.score_efficiency  AS e,
               ir.score_timeliness  AS t,
               COALESCE(rl.is_per_course, 0) AS is_per_course
        FROM ipcr_ratings ir
        LEFT JOIN requirement_library rl
               ON rl.requirement_name = ir.requirement_name
        WHERE ir.faculty_id = ? AND ir.academic_year = ? AND ir.semester = ?
    ");
    $stmt->bind_param('sss', $faculty_id, $academic_year, $semester);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // First pass: accumulate earned, max, and row count per requirement.
    // Per-course requirements collect totals here; we average them in the
    // second pass below.
    $by_req = []; // req_name → ['earned'=>int, 'max'=>int, 'rows'=>int, 'sa'=>string, 'per_course'=>bool]
    foreach ($rows as $row) {
        $non_null = array_filter(
            ['q' => $row['q'], 'e' => $row['e'], 't' => $row['t']],
            fn($v) => $v !== null
        );
        if (empty($non_null)) continue;

        $earned_row = array_sum(array_map('intval', $non_null));
        $max_row    = count($non_null) * 5;

        $req = $row['requirement_name'];
        $sa  = $row['sa_key'] ?? (IPCR_REQUIREMENT_MAP[$req]['sa'] ?? 'SA?');

        if (!isset($by_req[$req])) {
            $by_req[$req] = [
                'earned'     => 0,
                'max'        => 0,
                'rows'       => 0,
                'sa'         => $sa,
                'per_course' => (bool)(int)$row['is_per_course'],
            ];
        }
        $by_req[$req]['earned'] += $earned_row;
        $by_req[$req]['max']    += $max_row;
        $by_req[$req]['rows']   += 1;
    }

    // Second pass: for per-course requirements, average the per-submission scores.
    //
    // Spec rule (Requirement Scoring):
    //   Requirement Score (%) = (Total Earned ÷ Maximum Possible) × 100
    //   For multiple submissions under the same requirement:
    //     1. Calculate each submission’s score individually.
    //     2. Average those scores to get the requirement’s final score.
    //     3. Use that average as the requirement’s contribution to the pool.
    //
    // Example (3 syllabi scored individually):
    //   Syllabus 1: E=4, Q=5, T=3 → earned=12, max=15 → 80%
    //   Syllabus 2: E=2, Q=5, T=2 → earned= 9, max=15 → 60%
    //   Syllabus 3: E=3, Q=5, T=3 → earned=11, max=15 → 73.33%
    //   Sum: earned=32, max=45, rows=3
    //   avg_earned_float = 32/3 = 10.6667  avg_max = 15
    //   Avg % = 10.6667/15 × 100 = 71.11%  (same as (80+60+73.33)/3)
    //
    // IMPORTANT: Keep as float — do NOT round to int here.
    //   Old code: (int)round(avg_earned) silently dropped fractional earned
    //   points, causing systematic underscoring on non-divisible loads.
    //   E.g. scores 5,2,3 → avg=3.33 → old code stored 3, losing 0.33 pts.
    foreach ($by_req as $req => &$item) {
        if ($item['per_course'] && $item['rows'] > 1) {
            // Float division — no rounding until the final percentage
            $item['earned'] = $item['earned'] / $item['rows'];  // float
            $item['max']    = $item['max']    / $item['rows'];  // float (same denom)
        }
    }
    unset($item);

    // ── Step 2: SA3 — Classroom Observation (manual) ─────────────────────────
    $sa3_stmt = $conn->prepare("
        SELECT score FROM manual_ratings
        WHERE faculty_id = ? AND category = 'SA3_actual_teaching'
          AND academic_year = ? AND semester = ?
        ORDER BY updated_at DESC LIMIT 1
    ");
    $sa3_stmt->bind_param('sss', $faculty_id, $academic_year, $semester);
    $sa3_stmt->execute();
    $sa3_row = $sa3_stmt->get_result()->fetch_assoc();
    $sa3_stmt->close();

    if ($sa3_row && (float)$sa3_row['score'] > 0) {
        $sa3_score = (float)$sa3_row['score'];
        // Scale SA3 earned/max by the faculty's ACTUAL course_count so that
        // the single observation score (max=5) contributes proportionally to
        // the pool, matching the weight of one per-course requirement.
        // Example: course_count=3, sa3_score=4 → earned=12, max=15.
        //          course_count=5, sa3_score=4 → earned=20, max=25.
        $by_req['_SA3_classroom_observation'] = [
            'earned' => (int)round($sa3_score * $faculty_course_count),
            'max'    => 5 * $faculty_course_count,
            'sa'     => 'SA3',
        ];
    }

    // ── Step 3: SA5 — Flag Raising (attendance-derived) ──────────────────────
    if (!isset($by_req['Flag Raising Attendance'])) {
        $flag_score = _ipcr_get_flag_score($conn, $faculty_id, $academic_year, $semester);
        if ($flag_score !== null) {
            $by_req['Flag Raising Attendance'] = [
                'earned' => $flag_score,
                'max'    => 5,
                'sa'     => 'SA5',
            ];
        }
    }

    if (empty($by_req)) return $empty;

    // ── Steps 4–5: Overall % and Final Rating ────────────────────────────────
    $total_earned = 0;
    $total_max    = 0;
    foreach ($by_req as $item) {
        $total_earned += $item['earned'];
        $total_max    += $item['max'];
    }

    if ($total_max == 0) return $empty;  // float-safe comparison

    $overall_pct  = ($total_earned / $total_max) * 100;
    $final_rating = round(min(5.0, max(0.0, $overall_pct / 20)), 2);
    $adj          = ipcr_adjectival($final_rating);

    // ── SA breakdown (per-SA percentage) ─────────────────────────────────────
    $sa_groups = ['SA1' => ['e'=>0,'m'=>0], 'SA2' => ['e'=>0,'m'=>0],
                  'SA3' => ['e'=>0,'m'=>0], 'SA4' => ['e'=>0,'m'=>0],
                  'SA5' => ['e'=>0,'m'=>0]];
    foreach ($by_req as $item) {
        $sa = $item['sa'];
        if (isset($sa_groups[$sa])) {
            $sa_groups[$sa]['e'] += $item['earned'];
            $sa_groups[$sa]['m'] += $item['max'];
        }
    }
    $sa_breakdown = [];
    foreach ($sa_groups as $sa => $v) {
        if ($v['m'] > 0) {
            $sa_breakdown[$sa] = round(($v['e'] / $v['m']) * 100, 2); // SA % score
        }
    }

    // ── Human-readable calculation string ────────────────────────────────────
    $req_count   = count($by_req);
    $detail_lines = [];
    foreach ($by_req as $req => $item) {
        $pct_req = $item['max'] > 0 ? round(($item['earned'] / $item['max']) * 100, 2) : 0;
        if ($req === '_SA3_classroom_observation') {
            $display  = 'SA3 (Classroom Observation)';
            $avg_note = " [score × course_count({$faculty_course_count})]";
        } else {
            $display  = $req;
            $avg_note = (!empty($item['per_course']) && ($item['rows'] ?? 1) > 1)
                ? " [avg of {$item['rows']} courses]" : '';
        }
        $earned_disp = is_float($item['earned']) ? number_format($item['earned'], 2) : $item['earned'];
        $max_disp    = is_float($item['max'])    ? number_format($item['max'],    2) : $item['max'];
        $detail_lines[] = "  {$display}{$avg_note}: {$earned_disp} / {$max_disp} = {$pct_req}%";
    }
    $detail = implode("\n", $detail_lines);
    $calculation = "Faculty course load: {$faculty_course_count}\n"
                 . "Requirements scored: {$req_count}\n"
                 . $detail . "\n"
                 . "Total Earned: " . round($total_earned, 4) . "\n"
                 . "Total Max:    {$total_max}\n"
                 . "Overall %:   ({$total_earned} ÷ {$total_max}) × 100 = " . round($overall_pct, 2) . "%\n"
                 . "Final Rating: " . round($overall_pct, 2) . "% ÷ 20 = {$final_rating}";

    return [
        'final_rating' => $final_rating,
        'overall_pct'  => round($overall_pct, 2),
        'total_earned' => round($total_earned, 4),
        'total_max'    => round($total_max, 4),
        // legacy aliases
        'total_score'  => round($total_earned, 4),
        'max_possible' => round($total_max, 4),
        'req_count'    => $req_count,
        'performance'  => $adj['label'],
        'color'        => $adj['color'],
        'sa_breakdown' => $sa_breakdown,
        'calculation'  => $calculation,
    ];
}


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 7 — ADJECTIVAL RATING
// ════════════════════════════════════════════════════════════════════════════

function ipcr_adjectival(float $rating): array {
    if ($rating >= 4.21) return ['label' => 'Outstanding',       'color' => '#10b981'];
    if ($rating >= 3.41) return ['label' => 'Very Satisfactory', 'color' => '#3b82f6'];
    if ($rating >= 2.61) return ['label' => 'Satisfactory',      'color' => '#f59e0b'];
    if ($rating >= 1.81) return ['label' => 'Unsatisfactory',    'color' => '#ef4444'];
    return                      ['label' => 'Poor',              'color' => '#dc2626'];
}


// ════════════════════════════════════════════════════════════════════════════
//  SECTION 8 — INTERNAL HELPERS (private — prefix with _ipcr_)
// ════════════════════════════════════════════════════════════════════════════

/**
 * Returns (submission_date − reference_date) in whole calendar days.
 *   Positive = submitted AFTER reference (late).
 *   Negative = submitted BEFORE reference (early/on-time).
 *   Zero     = same day.
 * Returns 0 for any invalid/empty input.
 */
function _ipcr_days_diff(string $submission_date, string $reference_date): int {
    if (!$submission_date || !$reference_date) return 0;
    try {
        $sub = new DateTime(substr($submission_date, 0, 10));
        $ref = new DateTime(substr($reference_date, 0, 10));
        $diff = (int)$ref->diff($sub)->days;
        return $sub > $ref ? $diff : -$diff;
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Clamps a nullable integer to 1–5. Null passes through.
 */
function _ipcr_clamp(?int $v): ?int {
    if ($v === null) return null;
    return max(1, min(5, $v));
}

/**
 * Returns the attendance-based SA5 flag score (1–5) for a faculty member, or null.
 * Checks for a manual override in manual_ratings first.
 */
function _ipcr_get_flag_score(mysqli $conn, string $faculty_id, string $year, string $sem): ?int {
    // Manual override
    $mo = $conn->prepare("
        SELECT score FROM manual_ratings
        WHERE faculty_id = ? AND category = 'SA5a_flag_manual'
          AND academic_year = ? AND semester = ?
        ORDER BY updated_at DESC LIMIT 1
    ");
    $mo->bind_param('sss', $faculty_id, $year, $sem);
    $mo->execute();
    $mrow = $mo->get_result()->fetch_assoc();
    $mo->close();
    if ($mrow && (int)$mrow['score'] >= 1 && (int)$mrow['score'] <= 5) {
        return (int)$mrow['score'];
    }

    // Attendance-based
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total, SUM(fra.status = 'present') AS present
        FROM flag_raising_events fe
        LEFT JOIN flag_raising_attendance fra
               ON fra.event_id = fe.id AND fra.faculty_id = ?
        WHERE fe.academic_year = ? AND fe.semester = ?
    ");
    $stmt->bind_param('sss', $faculty_id, $year, $sem);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || (int)$row['total'] === 0) return null;
    $pct = ((int)$row['present'] / (int)$row['total']) * 100;
    return ipcr_quality_flag($pct);
}