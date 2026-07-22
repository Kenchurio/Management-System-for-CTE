<?php
require_once 'session_config.php';
header('Content-Type: application/json');

if (!isset($_SESSION["user_id"])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

include("database.php");

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare("SELECT role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ── Read active semester from settings ──────────────────────────────────────
$conn->query("
    CREATE TABLE IF NOT EXISTS settings (
        setting_key   VARCHAR(100) PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at    DATETIME NOT NULL
    )
");

$setting_row = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_semester'")->fetch_assoc();

if ($setting_row) {
    $active = json_decode($setting_row['setting_value'], true);
    $active_year     = $active['academic_year'] ?? '';
    $active_semester = $active['semester']      ?? '';
} else {
    // No setting saved yet — return a clear message so the chart can show it
    echo json_encode(['error' => 'no_active_semester']);
    exit();
}

// ─────────────────────────────────────────────────────────────────────────────

$labels     = [];
$completed  = [];
$pending    = [];
$overdue    = [];
$inProgress = [];

if ($user['role'] === 'admin' || $user['role'] === 'secretary') {
    // ADMIN / SECRETARY: per requirement, count how many faculty are in each state
    //
    // Status values actually stored in faculty_submissions:
    //   'submitted' = faculty uploaded, awaiting review  → In Progress
    //   'approved'  = secretary/admin approved           → Completed
    //   'rejected'  = sent back for resubmission         → Overdue
    //   NULL        = no submission yet
    //     └─ deadline not passed → Pending
    //     └─ deadline passed     → Overdue
    $q = $conn->prepare("
        SELECT
            rd.id,
            rd.requirement_name,
            rd.deadline_date,

            -- Completed: approved submission
            COUNT(DISTINCT CASE
                WHEN fs.status = 'approved' THEN u.faculty_id
            END) as completed_count,

            -- In Progress: submitted but not yet reviewed
            COUNT(DISTINCT CASE
                WHEN fs.status = 'submitted' THEN u.faculty_id
            END) as inprogress_count,

            -- Pending: no submission and deadline not yet passed
            COUNT(DISTINCT CASE
                WHEN fs.id IS NULL AND rd.deadline_date >= CURDATE() THEN u.faculty_id
            END) as pending_count,

            -- Overdue: no submission past deadline, or rejected
            COUNT(DISTINCT CASE
                WHEN (fs.id IS NULL AND rd.deadline_date < CURDATE()) THEN u.faculty_id
                WHEN fs.status = 'rejected' THEN u.faculty_id
            END) as overdue_count

        FROM requirements_deadlines rd
        CROSS JOIN users u ON u.role = 'faculty'
        LEFT JOIN faculty_submissions fs
            ON fs.requirement_id = rd.id
            AND fs.faculty_id = u.faculty_id
            AND fs.submission_type = 'requirement'
        WHERE rd.academic_year = ? AND rd.semester = ?
        GROUP BY rd.id, rd.requirement_name, rd.deadline_date
        ORDER BY rd.deadline_date ASC
    ");
    $q->bind_param("ss", $active_year, $active_semester);
    $q->execute();
    $result = $q->get_result();

    while ($row = $result->fetch_assoc()) {
        $labels[]     = $row['requirement_name'];
        $completed[]  = (int)$row['completed_count'];
        $inProgress[] = (int)$row['inprogress_count'];
        $pending[]    = (int)$row['pending_count'];
        $overdue[]    = (int)$row['overdue_count'];
    }
    $q->close();

} else {
    // FACULTY: one bar per requirement showing their own status as a count of 1
    //
    // Status values:
    //   'approved'  → Completed
    //   'submitted' → In Progress (awaiting review)
    //   'rejected'  → Overdue (must resubmit)
    //   NULL + deadline passed  → Overdue
    //   NULL + deadline pending → Pending
    $faculty_id = $user['faculty_id'];

    $q = $conn->prepare("
        SELECT
            rd.id,
            rd.requirement_name,
            rd.deadline_date,
            fs.status as submission_status,
            fs.id     as submission_id
        FROM requirements_deadlines rd
        LEFT JOIN faculty_submissions fs
            ON fs.requirement_id = rd.id
            AND fs.faculty_id = ?
            AND fs.submission_type = 'requirement'
        WHERE rd.academic_year = ? AND rd.semester = ?
        ORDER BY rd.deadline_date ASC
    ");
    $q->bind_param("sss", $faculty_id, $active_year, $active_semester);
    $q->execute();
    $result = $q->get_result();

    while ($row = $result->fetch_assoc()) {
        $labels[] = $row['requirement_name'];

        $status         = $row['submission_status'];
        $hasSubmission  = $row['submission_id'] !== null;
        $isPastDeadline = strtotime($row['deadline_date']) < strtotime('today');

        if ($status === 'approved') {
            $completed[]  = 1; $inProgress[] = 0; $pending[] = 0; $overdue[] = 0;
        } elseif ($status === 'submitted') {
            // Submitted and waiting for review = In Progress
            $completed[]  = 0; $inProgress[] = 1; $pending[] = 0; $overdue[] = 0;
        } elseif ($status === 'rejected' || (!$hasSubmission && $isPastDeadline)) {
            $completed[]  = 0; $inProgress[] = 0; $pending[] = 0; $overdue[] = 1;
        } else {
            // No submission, deadline not yet passed
            $completed[]  = 0; $inProgress[] = 0; $pending[] = 1; $overdue[] = 0;
        }
    }
    $q->close();
}

$conn->close();

echo json_encode([
    'labels'          => $labels,
    'completed'       => $completed,
    'inProgress'      => $inProgress,
    'pending'         => $pending,
    'overdue'         => $overdue,
    'active_year'     => $active_year,
    'active_semester' => $active_semester
]);
?>
