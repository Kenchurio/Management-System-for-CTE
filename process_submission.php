<?php
require_once 'session_config.php';
include("database.php");
require_once 'send_notification.php';

// Check if the user is logged in and is faculty
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Fetch user info
$stmt = $conn->prepare("SELECT firstname, lastname, role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname    = $row['firstname'];
    $lastname     = $row['lastname'];
    $user_role    = $row['role'];
    $faculty_id   = $row['faculty_id'];
    $faculty_name = $firstname . ' ' . $lastname;
} else {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}
$stmt->close();

// Only faculty can access this page
if($user_role !== 'faculty') {
    header("Location: dashboard.php");
    exit;
}

// CSRF check
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['error'] = "Invalid request. Please try again.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}

if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: faculty_view_all_requirements.php");
    exit;
}

if(!isset($_POST['requirement_id']) || empty($_POST['requirement_id'])) {
    $_SESSION['error'] = "Invalid requirement ID.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}

$requirement_id  = intval($_POST['requirement_id']);
$notes           = isset($_POST['notes']) ? trim($_POST['notes']) : '';
$course_number   = isset($_POST['course_number']) ? max(1, intval($_POST['course_number'])) : 1;

// Verify requirement exists
$req_stmt = $conn->prepare("SELECT id, requirement_name FROM requirements_deadlines WHERE id = ?");
$req_stmt->bind_param("i", $requirement_id);
$req_stmt->execute();
$req_result = $req_stmt->get_result();

if($req_result->num_rows == 0) {
    $_SESSION['error'] = "Requirement not found.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}
$requirement = $req_result->fetch_assoc();
$req_stmt->close();

// Check if file was uploaded
if(!isset($_FILES['requirement_file']) || $_FILES['requirement_file']['error'] === UPLOAD_ERR_NO_FILE) {
    $_SESSION['error'] = "Please select a file to upload.";
    header("Location: submit_requirement.php?id=" . $requirement_id . "&course=" . $course_number);
    exit;
}

$file = $_FILES['requirement_file'];

if($file['error'] !== UPLOAD_ERR_OK) {
    $error_messages = [
        UPLOAD_ERR_INI_SIZE   => "File is too large (exceeds server limit).",
        UPLOAD_ERR_FORM_SIZE  => "File is too large.",
        UPLOAD_ERR_PARTIAL    => "File upload was interrupted.",
        UPLOAD_ERR_NO_TMP_DIR => "Server error: No temporary folder.",
        UPLOAD_ERR_CANT_WRITE => "Server error: Cannot write to disk.",
        UPLOAD_ERR_EXTENSION  => "Server error: Upload blocked by extension.",
    ];
    $_SESSION['error'] = $error_messages[$file['error']] ?? "Unknown upload error.";
    header("Location: submit_requirement.php?id=" . $requirement_id . "&course=" . $course_number);
    exit;
}

$maxFileSize = 10 * 1024 * 1024;
if($file['size'] > $maxFileSize) {
    $_SESSION['error'] = "File size exceeds 10MB limit.";
    header("Location: submit_requirement.php?id=" . $requirement_id . "&course=" . $course_number);
    exit;
}

$allowedExtensions = ['pdf','doc','docx','xls','xlsx','ppt','pptx','zip','rar','jpg','jpeg','png'];
$allowedMimeTypes  = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'application/zip',
    'application/x-rar-compressed',
    'application/x-zip-compressed',
    'image/jpeg',
    'image/jpg',
    'image/png',
];

$fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$fileMimeType  = mime_content_type($file['tmp_name']);

if(!in_array($fileExtension, $allowedExtensions) || !in_array($fileMimeType, $allowedMimeTypes)) {
    $_SESSION['error'] = "Invalid file type. Please upload a valid document, image, or archive file.";
    header("Location: submit_requirement.php?id=" . $requirement_id . "&course=" . $course_number);
    exit;
}

$uploadDir = 'uploads/requirements/';
if(!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$timestamp        = time();
$sanitizedName    = preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
$uniqueFileName   = $faculty_id . '_' . $requirement_id . '_' . $timestamp . '_' . $sanitizedName;
$uploadPath       = $uploadDir . $uniqueFileName;

if(!move_uploaded_file($file['tmp_name'], $uploadPath)) {
    $_SESSION['error'] = "Failed to upload file. Please try again.";
    header("Location: submit_requirement.php?id=" . $requirement_id);
    exit;
}

// Check for existing submission
$check_stmt = $conn->prepare("
    SELECT id, file_path FROM faculty_submissions
    WHERE requirement_id = ? AND faculty_id = ? AND course_number = ? AND submission_type = 'requirement'
");
$check_stmt->bind_param("isi", $requirement_id, $faculty_id, $course_number);
$check_stmt->execute();
$existing_submission = $check_stmt->get_result()->fetch_assoc();
$check_stmt->close();

$is_resubmit = !empty($existing_submission);
$saved_ok    = false;

if ($is_resubmit) {
    // Update existing submission — reset to 'submitted', clear admin feedback
    $update_stmt = $conn->prepare("
        UPDATE faculty_submissions
        SET file_path = ?, notes = ?, submission_date = NOW(), status = 'submitted', admin_feedback = NULL
        WHERE id = ?
    ");
    $update_stmt->bind_param("ssi", $uploadPath, $notes, $existing_submission['id']);
    if ($update_stmt->execute()) {
        $saved_ok = true;
        // Delete old file if different
        if (!empty($existing_submission['file_path'])
            && file_exists($existing_submission['file_path'])
            && $existing_submission['file_path'] !== $uploadPath) {
            unlink($existing_submission['file_path']);
        }
        $_SESSION['success'] = "Requirement resubmitted successfully!";
    } else {
        if (file_exists($uploadPath)) unlink($uploadPath);
        $_SESSION['error'] = "Failed to update submission. Please try again.";
    }
    $update_stmt->close();
} else {
    // Insert new submission
    $insert_stmt = $conn->prepare("
        INSERT INTO faculty_submissions
            (requirement_id, faculty_id, faculty_name, file_path, notes,
             submission_date, submission_type, status, course_number)
        VALUES (?, ?, ?, ?, ?, NOW(), 'requirement', 'submitted', ?)
    ");
    $insert_stmt->bind_param("issssi", $requirement_id, $faculty_id, $faculty_name, $uploadPath, $notes, $course_number);
    if ($insert_stmt->execute()) {
        $saved_ok = true;
        $_SESSION['success'] = "Requirement submitted successfully!";
    } else {
        if (file_exists($uploadPath)) unlink($uploadPath);
        $_SESSION['error'] = "Failed to save submission. Please try again.";
    }
    $insert_stmt->close();
}

// ── Notify admin/secretary of new or resubmitted requirement ──────────────────
// FIX: Previously no notification was sent to admin/secretary at all.
// Now we look up any admin and secretary users and notify them so they
// see the incoming submission in their bell notification.
if ($saved_ok) {
    $req_name    = $requirement['requirement_name'];
    $action_word = $is_resubmit ? 'resubmitted' : 'submitted';

    $title   = $is_resubmit
        ? "↩ Resubmission: {$req_name}"
        : "📄 New Submission: {$req_name}";

    $message = "{$faculty_name} has {$action_word} \"{$req_name}\"."
             . ($is_resubmit ? " Please review the updated file." : " Please review and approve.");

    // Fetch all admin and secretary user IDs + faculty_ids for notification
    $admin_stmt = $conn->prepare("
        SELECT id, faculty_id FROM users
        WHERE role IN ('admin', 'secretary') AND faculty_id IS NOT NULL AND faculty_id != ''
    ");
    $admin_stmt->execute();
    $admin_result = $admin_stmt->get_result();
    while ($admin = $admin_result->fetch_assoc()) {
        // Insert bell notification for each admin/secretary
        $n_stmt = $conn->prepare("
            INSERT INTO notifications
                (faculty_id, type, title, message, requirement_id, created_at, is_read, accepted)
            VALUES (?, 'submission', ?, ?, ?, NOW(), 0, 0)
        ");
        $n_stmt->bind_param("sssi", $admin['faculty_id'], $title, $message, $requirement_id);
        $n_stmt->execute();
        $n_stmt->close();
    }
    $admin_stmt->close();
}

$conn->close();
header("Location: faculty_view_all_requirements.php");
exit;
?>
