<?php
require_once 'session_config.php';
include("database.php");
require_once 'send_notification.php';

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

if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: admin_review_submissions.php#submissions-table");
    exit;
}

// CSRF check
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    header("Location: admin_review_submissions.php?error=invalid_token#submissions-table");
    exit;
}

$submission_id = intval($_POST['submission_id'] ?? 0);
$feedback      = trim($_POST['feedback'] ?? '');

if(!$submission_id || empty($feedback)) {
    header("Location: admin_review_submissions.php?error=missing_feedback#submissions-table");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM faculty_submissions WHERE id = ?");
$stmt->bind_param("i", $submission_id);
$stmt->execute();
$submission = $stmt->get_result()->fetch_assoc();
$stmt->close();

if(!$submission) {
    header("Location: admin_review_submissions.php?error=not_found#submissions-table");
    exit;
}

$update = $conn->prepare("UPDATE faculty_submissions SET status = 'rejected', admin_feedback = ? WHERE id = ?");
$update->bind_param("si", $feedback, $submission_id);

if($update->execute()) {
    $update->close();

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
        '↩ Resubmission Required',
        "Your submission for \"{$req_name}\" needs revision.\n\nFeedback: {$feedback}",
        $notif_task_id
    );

    mysqli_close($conn);
    header("Location: admin_review_submissions.php?resubmit_requested=1#submissions-table");
    exit;
} else {
    $update->close();
    mysqli_close($conn);
    header("Location: admin_review_submissions.php?error=resubmit_failed#submissions-table");
    exit;
}
?>