<?php
require_once 'session_config.php';
include("database.php");
require_once 'send_notification.php';
require_once 'ipcr_auto_rate.php';

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$user_stmt->bind_param("i", $_SESSION["user_id"]);
$user_stmt->execute();
$user_data = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if(!in_array($user_data['role'], ['admin', 'secretary'])) {
    header("Location: dashboard.php");
    exit;
}

// Require POST to prevent approval via direct URL visit
if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: admin_review_submissions.php");
    exit;
}

// CSRF check
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    header("Location: admin_review_submissions.php?error=invalid_token#submissions-table");
    exit;
}

if(!isset($_POST['id'])){
    header("Location: admin_review_submissions.php?error=no_id#submissions-table");
    exit;
}

$submission_id = intval($_POST['id']);

$stmt = $conn->prepare("SELECT * FROM faculty_submissions WHERE id = ?");
$stmt->bind_param("i", $submission_id);
$stmt->execute();
$submission = $stmt->get_result()->fetch_assoc();
$stmt->close();

if(!$submission) {
    header("Location: admin_review_submissions.php?error=not_found#submissions-table");
    exit;
}

if($submission['status'] === 'approved') {
    header("Location: admin_review_submissions.php?info=already_approved#submissions-table");
    exit;
}

$update_stmt = $conn->prepare("UPDATE faculty_submissions SET status = 'approved', admin_feedback = NULL WHERE id = ?");
$update_stmt->bind_param("i", $submission_id);

if($update_stmt->execute()) {
    $update_stmt->close();

    // Auto-calculate and save IPCR ratings (E/Q/T) for this approved submission
    ipcr_auto_rate_on_approval($conn, $submission_id);

    $req_name = 'your submission';
    if($submission['submission_type'] === 'requirement' && $submission['requirement_id']) {
        $r = $conn->prepare("SELECT requirement_name FROM requirements_deadlines WHERE id = ?");
        $r->bind_param("i", $submission['requirement_id']);
        $r->execute();
        $row = $r->get_result()->fetch_assoc();
        $r->close();
        if($row) $req_name = $row['requirement_name'];
    } elseif($submission['submission_type'] === 'task' && $submission['task_id']) {
        $r = $conn->prepare("SELECT title FROM tasks WHERE id = ?");
        $r->bind_param("i", $submission['task_id']);
        $r->execute();
        $row = $r->get_result()->fetch_assoc();
        $r->close();
        if($row) $req_name = $row['title'];
    }

    $notif_task_id = ($submission['submission_type'] === 'task') ? $submission['task_id'] : null;

    sendNotification(
        $submission['faculty_id'],
        'submission',
        '✅ Submission Approved',
        "Your submission for \"{$req_name}\" has been approved.",
        $notif_task_id
    );

    mysqli_close($conn);
    header("Location: admin_review_submissions.php?approved=1#submissions-table");
    exit;
} else {
    $update_stmt->close();
    mysqli_close($conn);
    header("Location: admin_review_submissions.php?error=approval_failed#submissions-table");
    exit;
}
?>