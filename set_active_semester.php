<?php
require_once 'session_config.php';
include('database.php');

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Only admin can set active semester
$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!in_array($user['role'], ['admin', 'secretary'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// CSRF check
$post_csrf = $_POST['csrf_token'] ?? '';
if (empty($post_csrf) || $post_csrf !== ($_SESSION['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
    exit();
}

$academic_year = isset($_POST['academic_year']) ? trim($_POST['academic_year']) : '';
$semester      = isset($_POST['semester'])      ? trim($_POST['semester'])      : '';

if (empty($academic_year) || empty($semester)) {
    echo json_encode(['success' => false, 'message' => 'Academic year and semester are required.']);
    exit();
}

$allowed_semesters = ['1st', '2nd'];
if (!in_array($semester, $allowed_semesters)) {
    echo json_encode(['success' => false, 'message' => 'Invalid semester value.']);
    exit();
}

// Upsert into settings table — create table if it doesn't exist yet
$conn->query("
    CREATE TABLE IF NOT EXISTS settings (
        setting_key   VARCHAR(100) PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at    DATETIME NOT NULL
    )
");

$value = json_encode(['academic_year' => $academic_year, 'semester' => $semester]);
$now   = date('Y-m-d H:i:s');

$stmt = $conn->prepare("
    INSERT INTO settings (setting_key, setting_value, updated_at)
    VALUES ('active_semester', ?, ?)
    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)
");
$stmt->bind_param("ss", $value, $now);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => "Active semester set to {$academic_year} — {$semester} Semester."]);
} else {
    error_log('set_active_semester DB error: ' . $conn->error);
    echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again.']);
}

$stmt->close();
$conn->close();
?>
