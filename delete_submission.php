<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

// Only faculty can delete their own submissions
$_role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$_role_stmt->bind_param("i", $_SESSION["user_id"]);
$_role_stmt->execute();
$_role_row = $_role_stmt->get_result()->fetch_assoc();
$_role_stmt->close();
if(!$_role_row || $_role_row['role'] !== 'faculty') {
    header("Location: dashboard.php");
    exit;
}

// Require POST to prevent deletion via direct URL (CSRF protection)
if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: faculty_view_all_requirements.php");
    exit;
}

// CSRF check
if(!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['error'] = "Invalid request. Please try again.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}

if(!isset($_POST['id'])){
    header("Location: faculty_view_all_requirements.php");
    exit;
}

$user_id = $_SESSION["user_id"];
$requirement_id = intval($_POST['id']);
$course_number_del = isset($_POST['course_number']) ? max(1, intval($_POST['course_number'])) : null;

// Get user's faculty_id
$stmt = $conn->prepare("SELECT faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Get submission to delete (scoped to course_number if provided)
if ($course_number_del !== null) {
    $stmt = $conn->prepare("SELECT id, file_path, status FROM faculty_submissions WHERE requirement_id = ? AND faculty_id = ? AND course_number = ?");
    $stmt->bind_param("isi", $requirement_id, $user['faculty_id'], $course_number_del);
} else {
    $stmt = $conn->prepare("SELECT id, file_path, status FROM faculty_submissions WHERE requirement_id = ? AND faculty_id = ? LIMIT 1");
    $stmt->bind_param("is", $requirement_id, $user['faculty_id']);
}
$stmt->execute();
$result = $stmt->get_result();
$submission = $result->fetch_assoc();
$stmt->close();

if($submission) {
    // SERVER-SIDE GUARD — Prevent deleting approved submissions.
    // The UI hides the delete button for approved submissions, but without this
    // check a direct POST request could still delete approved records.
    if ($submission['status'] === 'approved') {
        $_SESSION['error'] = "Approved submissions cannot be deleted.";
        header("Location: faculty_view_all_requirements.php");
        exit;
    }

    // Delete file from server
    if(file_exists($submission['file_path'])) {
        unlink($submission['file_path']);
    }

    // Remove any orphaned ipcr_ratings row for this submission.
    // Approved submissions are blocked above, so in practice no ipcr row
    // exists here — but clean up defensively in case of edge cases.
    $del_ipcr = $conn->prepare("DELETE FROM ipcr_ratings WHERE submission_id = ?");
    $del_ipcr->bind_param("i", $submission['id']);
    $del_ipcr->execute();
    $del_ipcr->close();

    // Delete database record
    $stmt = $conn->prepare("DELETE FROM faculty_submissions WHERE id = ?");
    $stmt->bind_param("i", $submission['id']);
    $stmt->execute();
    $stmt->close();
}

header("Location: faculty_view_all_requirements.php?resubmit=1");
mysqli_close($conn);
exit;
?>
