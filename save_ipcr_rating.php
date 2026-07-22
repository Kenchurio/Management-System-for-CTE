<?php
/**
 * save_ipcr_rating.php
 *
 * Saves or updates a manual IPCR quality (Q) score override for a specific
 * requirement row in ipcr_ratings, identified by ipcr_ratings.id.
 *
 * FIX: The original file created a conflicting ipcr_ratings schema
 * (ipcr_score, ipcr_data columns) that overwrote per-submission Q/E/T rows
 * written by ipcr_auto_rate.php. It now updates only score_quality on the
 * correct per-submission row, and writes the final computed score to a
 * separate ipcr_final table for archiving.
 *
 * Called via fetch() from rating.php when admin manually enters a Q score.
 */

require_once 'session_config.php';
include("database.php");

header('Content-Type: application/json');

if (!isset($_SESSION["user_id"])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!in_array($user['role'], ['admin', 'secretary'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'error' => 'Invalid token']);
    exit;
}

$faculty_id      = trim($_POST['faculty_id']      ?? '');
$academic_year   = trim($_POST['academic_year']   ?? '');
$semester        = trim($_POST['semester']        ?? '');
$rated_by        = (int) $_SESSION["user_id"];

// --- Path A: update Q score on a specific ipcr_ratings row ----------------
if (!empty($_POST['ipcr_rating_id']) && !empty($_POST['score_quality'])) {
    $ipcr_rating_id = (int)$_POST['ipcr_rating_id'];
    $score_quality  = (int)$_POST['score_quality'];

    if ($score_quality < 1 || $score_quality > 5) {
        echo json_encode(['success' => false, 'error' => 'Quality score must be 1–5']);
        exit;
    }

    // Verify the row belongs to the stated faculty
    $check = $conn->prepare("SELECT id FROM ipcr_ratings WHERE id = ? AND faculty_id = ?");
    $check->bind_param("is", $ipcr_rating_id, $faculty_id);
    $check->execute();
    if ($check->get_result()->num_rows === 0) {
        echo json_encode(['success' => false, 'error' => 'Rating row not found']);
        $check->close(); exit;
    }
    $check->close();

    $upd = $conn->prepare("
        UPDATE ipcr_ratings
        SET score_quality = ?, rated_by = ?, updated_at = NOW()
        WHERE id = ?
    ");
    $upd->bind_param("iii", $score_quality, $rated_by, $ipcr_rating_id);
    if ($upd->execute()) {
        echo json_encode(['success' => true, 'ipcr_rating_id' => $ipcr_rating_id, 'score_quality' => $score_quality]);
    } else {
        echo json_encode(['success' => false, 'error' => $upd->error]);
    }
    $upd->close();
    exit;
}

// --- Path B: save computed final IPCR score summary (from rating.php) ------
// Stores the admin-computed overall score in ipcr_final_scores table.
// This DOES NOT touch ipcr_ratings rows written by ipcr_auto_rate.php.
$ipcr_score      = floatval($_POST['ipcr_score']      ?? 0);
$ipcr_adjectival = trim($_POST['ipcr_adjectival']     ?? '');
$ipcr_data       = $_POST['ipcr_data']                ?? '{}';

if (!$faculty_id || !$academic_year || !$semester) {
    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
    exit;
}

// Ensure the final scores table exists (separate from per-submission ipcr_ratings)
$conn->query("
    CREATE TABLE IF NOT EXISTS `ipcr_final_scores` (
        `id`              int(11)           NOT NULL AUTO_INCREMENT,
        `faculty_id`      varchar(30)       NOT NULL,
        `academic_year`   varchar(20)       NOT NULL,
        `semester`        enum('1st','2nd') NOT NULL,
        `ipcr_score`      decimal(4,2)      NOT NULL,
        `ipcr_adjectival` varchar(50)       DEFAULT NULL,
        `ipcr_data`       longtext          DEFAULT NULL,
        `rated_by`        int(11)           NOT NULL,
        `created_at`      timestamp         NOT NULL DEFAULT current_timestamp(),
        `updated_at`      timestamp         NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_ipcr_final` (`faculty_id`,`academic_year`,`semester`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

$stmt = $conn->prepare("
    INSERT INTO ipcr_final_scores
        (faculty_id, academic_year, semester, ipcr_score, ipcr_adjectival, ipcr_data, rated_by)
    VALUES (?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        ipcr_score      = VALUES(ipcr_score),
        ipcr_adjectival = VALUES(ipcr_adjectival),
        ipcr_data       = VALUES(ipcr_data),
        rated_by        = VALUES(rated_by),
        updated_at      = current_timestamp()
");
$stmt->bind_param("sssdssi",
    $faculty_id, $academic_year, $semester,
    $ipcr_score, $ipcr_adjectival, $ipcr_data, $rated_by
);

if ($stmt->execute()) {
    echo json_encode([
        'success'         => true,
        'faculty_id'      => $faculty_id,
        'ipcr_score'      => $ipcr_score,
        'ipcr_adjectival' => $ipcr_adjectival,
    ]);
} else {
    echo json_encode(['success' => false, 'error' => $stmt->error]);
}
$stmt->close();
