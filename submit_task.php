<?php
require_once 'session_config.php';
include("database.php");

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
    $user_role = $row['role'];
    $faculty_id = $row['faculty_id'];
} else {
    // User not found — force logout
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

// Check if form was submitted
if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: faculty_view_all_requirements.php");
    exit;
}

// CSRF check
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['error_message'] = "Invalid request. Please try again.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}

// Validate task ID
if(!isset($_POST['task_id']) || empty($_POST['task_id'])) {
    $_SESSION['error_message'] = "Invalid task ID.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}

$task_id = intval($_POST['task_id']);
$notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

// Verify task exists and belongs to this faculty
$task_stmt = $conn->prepare("SELECT id, title, faculty_id FROM tasks WHERE id = ?");
$task_stmt->bind_param("i", $task_id);
$task_stmt->execute();
$task_result = $task_stmt->get_result();

if($task_result->num_rows == 0) {
    $_SESSION['error_message'] = "Task not found.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}

$task = $task_result->fetch_assoc();
$task_stmt->close();

// Check if task belongs to this faculty
if($task['faculty_id'] !== $faculty_id) {
    $_SESSION['error_message'] = "You don't have permission to submit this task.";
    header("Location: faculty_view_all_requirements.php");
    exit;
}

// Check if file was uploaded
if(!isset($_FILES['task_file']) || $_FILES['task_file']['error'] === UPLOAD_ERR_NO_FILE) {
    $_SESSION['error_message'] = "Please select a file to upload.";
    header("Location: view_task.php?id=" . $task_id);
    exit;
}

$file = $_FILES['task_file'];

// Check for upload errors
if($file['error'] !== UPLOAD_ERR_OK) {
    $error_messages = [
        UPLOAD_ERR_INI_SIZE => "File is too large (exceeds server limit).",
        UPLOAD_ERR_FORM_SIZE => "File is too large.",
        UPLOAD_ERR_PARTIAL => "File upload was interrupted.",
        UPLOAD_ERR_NO_TMP_DIR => "Server error: No temporary folder.",
        UPLOAD_ERR_CANT_WRITE => "Server error: Cannot write to disk.",
        UPLOAD_ERR_EXTENSION => "Server error: Upload blocked by extension."
    ];
    
    $_SESSION['error_message'] = $error_messages[$file['error']] ?? "Unknown upload error.";
    header("Location: view_task.php?id=" . $task_id);
    exit;
}

// Validate file size (10MB max)
$maxFileSize = 10 * 1024 * 1024; // 10MB in bytes
if($file['size'] > $maxFileSize) {
    $_SESSION['error_message'] = "File size exceeds 10MB limit.";
    header("Location: view_task.php?id=" . $task_id);
    exit;
}

// Validate file type
$allowedExtensions = ['pdf', 'doc', 'docx'];
$allowedMimeTypes = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
];

$fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$fileMimeType = mime_content_type($file['tmp_name']);

if(!in_array($fileExtension, $allowedExtensions) || !in_array($fileMimeType, $allowedMimeTypes)) {
    $_SESSION['error_message'] = "Invalid file type. Please upload PDF, DOC, or DOCX files only.";
    header("Location: view_task.php?id=" . $task_id);
    exit;
}

// Create upload directory if it doesn't exist
$uploadDir = 'uploads/tasks/';
if(!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Generate unique filename
$timestamp = time();
$sanitizedFileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
$uniqueFileName = $faculty_id . '_' . $task_id . '_' . $timestamp . '_' . $sanitizedFileName;
$uploadPath = $uploadDir . $uniqueFileName;

// Move uploaded file
if(!move_uploaded_file($file['tmp_name'], $uploadPath)) {
    $_SESSION['error_message'] = "Failed to upload file. Please try again.";
    header("Location: view_task.php?id=" . $task_id);
    exit;
}

// Check if faculty already has a submission for this task
$check_stmt = $conn->prepare("SELECT id, file_path FROM task_submissions WHERE task_id = ? AND faculty_id = ?");
$check_stmt->bind_param("is", $task_id, $faculty_id);
$check_stmt->execute();
$check_result = $check_stmt->get_result();
$existing_submission = $check_result->fetch_assoc();
$check_stmt->close();

$is_update = false;

if($existing_submission) {
    // Update existing submission
    $update_stmt = $conn->prepare("UPDATE task_submissions SET file_path = ?, file_name = ?, comments = ?, submission_date = NOW() WHERE id = ?");
    $update_stmt->bind_param("sssi", $uploadPath, $sanitizedFileName, $notes, $existing_submission['id']);
    
    if($update_stmt->execute()) {
        // Delete old file if it exists and is different
        if(!empty($existing_submission['file_path']) && file_exists($existing_submission['file_path']) && $existing_submission['file_path'] !== $uploadPath) {
            unlink($existing_submission['file_path']);
        }
        
        $is_update = true;
        $_SESSION['success_message'] = "Submission updated successfully!";
    } else {
        // Delete uploaded file if database update fails
        if(file_exists($uploadPath)) {
            unlink($uploadPath);
        }
        $_SESSION['error_message'] = "Failed to update submission. Please try again.";
    }
    
    $update_stmt->close();
} else {
    // Insert new submission
    $insert_stmt = $conn->prepare("INSERT INTO task_submissions (task_id, faculty_id, file_path, file_name, comments, submission_date) VALUES (?, ?, ?, ?, ?, NOW())");
    $insert_stmt->bind_param("issss", $task_id, $faculty_id, $uploadPath, $sanitizedFileName, $notes);
    
    if($insert_stmt->execute()) {
        $_SESSION['success_message'] = "Task submitted successfully!";
    } else {
        // Delete uploaded file if database insert fails
        if(file_exists($uploadPath)) {
            unlink($uploadPath);
        }
        $_SESSION['error_message'] = "Failed to save submission. Please try again.";
    }
    
    $insert_stmt->close();
}

// Update task status to "Completed" whenever a file is submitted
if(isset($_SESSION['success_message'])) {
    $status_stmt = $conn->prepare("UPDATE tasks SET status = 'Completed' WHERE id = ?");
    $status_stmt->bind_param("i", $task_id);
    $status_stmt->execute();
    $status_stmt->close();
}

$conn->close();

// Redirect back to task view page
header("Location: view_task.php?id=" . $task_id);
exit;
?>