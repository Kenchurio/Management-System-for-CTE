<?php
require_once 'session_config.php';
include("database.php");

header('Content-Type: application/json');

// Must be logged in as admin
if (!isset($_SESSION["user_id"])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($user['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// CSRF check
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit();
}

$faculty_id    = isset($_POST['faculty_id'])    ? trim($_POST['faculty_id'])                        : '';
$category      = isset($_POST['category'])      ? trim($_POST['category'])                          : '';
$score         = isset($_POST['score'])         ? (float)$_POST['score']                            : 0;
$academic_year = isset($_POST['academic_year']) ? trim($_POST['academic_year'])                     : '';
$semester      = isset($_POST['semester'])      ? trim($_POST['semester'])                          : '';
$notes         = isset($_POST['notes'])         ? trim($_POST['notes'])                             : '';
$rated_by      = (int)$_SESSION["user_id"];

// Validate
if (empty($faculty_id) || empty($category) || empty($academic_year) || empty($semester)) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

if ($score < 1 || $score > 5) {
    echo json_encode(['success' => false, 'message' => 'Score must be between 1 and 5']);
    exit();
}

$allowed_categories = [
    'SA1_instructional_materials',
    'SA2_classroom_instruction',
    'SA3_actual_teaching',
    'SA4_assessment',
    'SA5_flag_raising',
];
if (!in_array($category, $allowed_categories)) {
    echo json_encode(['success' => false, 'message' => 'Invalid category']);
    exit();
}

$allowed_semesters = ['1st', '2nd'];
if (!in_array($semester, $allowed_semesters)) {
    echo json_encode(['success' => false, 'message' => 'Invalid semester']);
    exit();
}

// Verify faculty exists
$fcheck = $conn->prepare("SELECT faculty_id FROM users WHERE faculty_id = ? AND role = 'faculty'");
$fcheck->bind_param("s", $faculty_id);
$fcheck->execute();
if ($fcheck->get_result()->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Faculty not found']);
    $fcheck->close();
    exit();
}
$fcheck->close();

// Upsert: insert or update on duplicate key
$upsert = $conn->prepare("
    INSERT INTO manual_ratings (faculty_id, category, score, academic_year, semester, notes, rated_by)
    VALUES (?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        score      = VALUES(score),
        notes      = VALUES(notes),
        rated_by   = VALUES(rated_by),
        updated_at = current_timestamp()
");
$upsert->bind_param("ssdsssi", $faculty_id, $category, $score, $academic_year, $semester, $notes, $rated_by);

if ($upsert->execute()) {
    echo json_encode([
        'success'  => true,
        'message'  => 'Rating saved successfully',
        'faculty_id' => $faculty_id,
        'category' => $category,
        'score'    => $score,
    ]);
} else {
    error_log('save_manual_rating DB error: ' . $conn->error);
    echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again.']);
}

$upsert->close();
mysqli_close($conn);
?>