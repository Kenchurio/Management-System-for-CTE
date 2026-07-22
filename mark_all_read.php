<?php
require_once 'session_config.php';
header('Content-Type: application/json');

// Check if user is logged in
if(!isset($_SESSION["user_id"])){
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

// CSRF check
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit();
}

include("database.php");

$user_id = $_SESSION["user_id"];

// Get faculty_id for the user
$stmt = $conn->prepare("SELECT faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $faculty_id = $row['faculty_id'];
    
    // Update all unread notifications to BOTH read AND accepted
    $update_stmt = $conn->prepare("UPDATE notifications SET is_read = 1, accepted = 1, accepted_at = NOW() WHERE faculty_id = ? AND is_read = 0");
    $update_stmt->bind_param("s", $faculty_id);
    
    if($update_stmt->execute()) {
        $affected_rows = $update_stmt->affected_rows;
        echo json_encode([
            'success' => true,
            'message' => "Marked {$affected_rows} notification(s) as read and accepted"
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error']);
    }
    
    $update_stmt->close();
} else {
    echo json_encode(['success' => false, 'error' => 'User not found']);
}

$stmt->close();
$conn->close();
?>