<?php
/**
 * ipcr_auto_rate.php
 *
 * Automatically calculates and stores IPCR ratings (E / Q / T) into
 * `ipcr_ratings` the moment a faculty submission is approved.
 *
 * INTEGRATION — already done in approve_submission.php:
 *   require_once 'ipcr_auto_rate.php';
 *   ipcr_auto_rate_on_approval($conn, $submission_id);
 *
 * SCORING MODEL (v2, June 2026)
 * ─────────────────────────────
 *   Each requirement contributes up to 15 points (E + Q + T each 1–5).
 *   For per-course requirements (is_per_course = 1), one row per approved
 *   submission is written to ipcr_ratings.  ipcr_calculate_all() sums ALL
 *   rows — so a faculty with 3 courses and 3 approved syllabi contributes
 *   up to 45 earned / 45 max for Course Syllabus.
 *
 *   NOTE: Only requirements that depend on semester dates have their T score
 *   recalculated when dates change.  semester_dates_settings.php triggers
 *   ipcr_auto_rate_on_approval() for every approved submission retroactively.
 */

require_once __DIR__ . '/ipcr_rating_helper.php';

// ── Public entry point ────────────────────────────────────────────────────────

/**
 * Called immediately after a submission is approved.
 */
function ipcr_auto_rate_on_approval(mysqli $conn, int $submission_id): void {

    // 1. Load submission
    $sub = _ipcr_fetch_submission($conn, $submission_id);
    if (!$sub) return;
    if (empty($sub['requirement_id'])) return; // task submission — skip

    $faculty_id      = $sub['faculty_id'];
    $submission_date = substr($sub['submission_date'], 0, 10);
    $req_library_id  = (int)($sub['requirement_library_id'] ?? 0);

    // 2. Load requirement from library
    $req = _ipcr_fetch_requirement($conn, $req_library_id);
    if (!$req) return;

    $req_name = $req['requirement_name'];
    $sa_key   = $req['sa_key'];

    if (!$sa_key || !isset(IPCR_REQUIREMENT_MAP[$req_name])) return;

    // 3. Semester context from deadline record
    $deadline = _ipcr_fetch_deadline($conn, $sub['requirement_id']);
    if (!$deadline) return;
    $academic_year = $deadline['academic_year'];
    $semester      = $deadline['semester'];

    // 4. Semester dates (scoped to this semester — prevents cross-semester contamination)
    $sem_dates = ipcr_get_semester_dates($conn, $academic_year, $semester);

    // ── Validation ────────────────────────────────────────────────────────────
    // Requirements that NEED semester dates — only warn/skip if dates are missing.
    $date_dependent = [
        'Course Syllabus', 'Faculty Individual Load', 'Faculty Profile',
        'Midterm Exam', 'Midterm Exams', 'TOS - Midterm',
        'Final Exam',   'Final Exams',   'TOS - Final',
        'Item Analysis', 'Grade Sheet', 'Grade Sheets',
        'Sample Student Projects',
    ];
    if (in_array($req_name, $date_dependent, true)) {
        // Timeliness will be stored as NULL until dates are configured — that
        // is intentional and correct.  No hard error; the retro-rating in
        // semester_dates_settings.php will fill T in once dates are saved.
    }

    // 5. Faculty course load
    $course_count = _ipcr_get_course_count($conn, $faculty_id, $academic_year, $semester);

    // 6. Count approved submissions for this requirement (including this one)
    $approved_count = _ipcr_count_approved($conn, $faculty_id, $req_name, $academic_year, $semester);

    // 7. Revision count (Instructional Materials only)
    $revision_count = 0;
    if ($req_name === 'Instructional Materials') {
        $revision_count = _ipcr_get_revision_count_for_submission($conn, $submission_id);
    }

    // 8. Compute E, Q, T using the approved scales from ipcr_rating_helper.php
    $scores = ipcr_eqt_for_submission(
        $req_name,
        $submission_date,
        $sem_dates,
        $course_count,
        $approved_count,
        $revision_count
    );

    // Flag Raising is handled via ipcr_calculate_all() / _ipcr_get_flag_score()
    if ($scores === null && $req_name === 'Flag Raising Attendance') {
        $flag_score = _ipcr_get_flag_score($conn, $faculty_id, $academic_year, $semester);
        if ($flag_score === null) return;
        $scores = ['e' => $flag_score, 'q' => null, 't' => null, 'earned' => $flag_score, 'max' => 5];
    }

    if ($scores === null) return; // SA not covered by auto-rating

    $q = $scores['q'] !== null ? _ipcr_clamp($scores['q']) : null;
    $e = $scores['e'] !== null ? _ipcr_clamp($scores['e']) : null;
    $t = $scores['t'] !== null ? _ipcr_clamp($scores['t']) : null;

    if ($q === null && $e === null && $t === null) return; // nothing to write

    // 9. Upsert — one row per (faculty_id, academic_year, semester, submission_id)
    $sa_sub   = IPCR_REQUIREMENT_MAP[$req_name]['sa'];
    $rated_by = 0;
    $notes    = 'Auto-rated on approval';

    $stmt = $conn->prepare("
        INSERT INTO ipcr_ratings
            (faculty_id, academic_year, semester, requirement_id, submission_id,
             requirement_name, sa_key,
             score_quality, score_efficiency, score_timeliness, notes, rated_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            score_quality     = VALUES(score_quality),
            score_efficiency  = VALUES(score_efficiency),
            score_timeliness  = VALUES(score_timeliness),
            requirement_name  = VALUES(requirement_name),
            sa_key            = VALUES(sa_key),
            notes             = VALUES(notes),
            rated_by          = VALUES(rated_by),
            updated_at        = NOW()
    ");

    if (!$stmt) {
        error_log("ipcr_auto_rate: prepare failed — " . $conn->error);
        return;
    }

    $stmt->bind_param(
        'sssiissiiisi',
        $faculty_id, $academic_year, $semester,
        $req_library_id, $submission_id,
        $req_name, $sa_sub,
        $q, $e, $t,
        $notes, $rated_by
    );

    if (!$stmt->execute()) {
        error_log("ipcr_auto_rate: INSERT failed for submission {$submission_id} — " . $stmt->error);
    }
    $stmt->close();

    // 10. Back-fill Q and E on all prior rows for this requirement.
    //     Q is always 5 for an approved per-course submission, so we set it
    //     on every prior row too (avoids stale Q=1 from early approvals).
    //     E is back-filled to the latest coverage ratio so all rows agree.
    if ($e !== null || $q !== null) {
        $upd = $conn->prepare("
            UPDATE ipcr_ratings
            SET score_quality    = COALESCE(?, score_quality),
                score_efficiency = COALESCE(?, score_efficiency),
                updated_at       = NOW()
            WHERE faculty_id       = ?
              AND academic_year    = ?
              AND semester         = ?
              AND requirement_name = ?
              AND submission_id   != ?
        ");
        if ($upd) {
            $upd->bind_param('iissssi', $q, $e, $faculty_id, $academic_year, $semester, $req_name, $submission_id);
            $upd->execute();
            $upd->close();
        }
    }

    // 11. Back-fill Timeliness if semester dates were just saved (retro-rating).
    //     Each submission may have its own T score (based on its own submission_date),
    //     so we recalculate per-submission rather than applying a uniform value.
    //     (The caller — semester_dates_settings.php — already loops over all
    //      approved submissions and calls this function for each one.)
}

// ── DB helpers ───────────────────────────────────────────────────────────────

function _ipcr_fetch_submission(mysqli $conn, int $id): ?array {
    $stmt = $conn->prepare("
        SELECT fs.faculty_id, fs.submission_date, fs.requirement_id,
               rd.requirement_library_id
        FROM faculty_submissions fs
        LEFT JOIN requirements_deadlines rd ON rd.id = fs.requirement_id
        WHERE fs.id = ?
    ");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function _ipcr_fetch_requirement(mysqli $conn, ?int $library_id): ?array {
    if (!$library_id) return null;
    $stmt = $conn->prepare("SELECT requirement_name, sa_key FROM requirement_library WHERE id = ?");
    $stmt->bind_param('i', $library_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function _ipcr_fetch_deadline(mysqli $conn, ?int $deadline_id): ?array {
    if (!$deadline_id) return null;
    $stmt = $conn->prepare("SELECT academic_year, semester FROM requirements_deadlines WHERE id = ?");
    $stmt->bind_param('i', $deadline_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function _ipcr_get_course_count(mysqli $conn, string $faculty_id, string $year, string $sem): int {
    $stmt = $conn->prepare("
        SELECT course_count FROM faculty_loads
        WHERE faculty_id = ? AND academic_year = ? AND semester = ?
    ");
    $stmt->bind_param('sss', $faculty_id, $year, $sem);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int)$row['course_count'] : 1;
}

function _ipcr_count_approved(mysqli $conn, string $faculty_id, string $req_name, string $year, string $sem): int {
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT fs.id) AS cnt
        FROM faculty_submissions fs
        JOIN requirements_deadlines rd ON rd.id = fs.requirement_id
        JOIN requirement_library rl    ON rl.id = rd.requirement_library_id
        WHERE fs.faculty_id  = ?
          AND fs.status      = 'approved'
          AND rl.requirement_name = ?
          AND rd.academic_year = ?
          AND rd.semester      = ?
    ");
    $stmt->bind_param('ssss', $faculty_id, $req_name, $year, $sem);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int)$row['cnt'] : 0;
}

function _ipcr_get_revision_count_for_submission(mysqli $conn, int $submission_id): int {
    if ($submission_id <= 0) return 0;
    $has_log = $conn->query("SHOW TABLES LIKE 'resubmission_log'")->num_rows > 0;
    if ($has_log) {
        $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM resubmission_log WHERE submission_id = ?");
        $stmt->bind_param('i', $submission_id);
        $stmt->execute();
        $count = (int)$stmt->get_result()->fetch_assoc()['cnt'];
        $stmt->close();
        return $count;
    }
    // Fallback: count prior rejected siblings
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT fs2.id) AS cnt
        FROM faculty_submissions fs
        JOIN requirements_deadlines rd  ON rd.id  = fs.requirement_id
        JOIN requirement_library rl     ON rl.id  = rd.requirement_library_id
        JOIN faculty_submissions fs2    ON fs2.faculty_id = fs.faculty_id
        JOIN requirements_deadlines rd2 ON rd2.id = fs2.requirement_id
        JOIN requirement_library rl2    ON rl2.id = rd2.requirement_library_id
        WHERE fs.id = ?
          AND rl2.requirement_name = rl.requirement_name
          AND rd2.academic_year    = rd.academic_year
          AND rd2.semester         = rd.semester
          AND fs2.status           = 'rejected'
    ");
    $stmt->bind_param('i', $submission_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int)$row['cnt'] : 0;
}