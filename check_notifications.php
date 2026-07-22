<?php
require_once 'session_config.php';
include("database.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$faculty_id = $_SESSION['faculty_id'] ?? null;
if (!$faculty_id) {
    echo json_encode(['total_unread' => 0, 'new_notifications' => 0, 'latest' => null]);
    exit;
}

// Get unread count
$count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE faculty_id = ? AND is_read = 0");
$count_stmt->bind_param("s", $faculty_id);
$count_stmt->execute();
$count = $count_stmt->get_result()->fetch_assoc()['count'];
$count_stmt->close();

// Get latest unread notification
$latest_stmt = $conn->prepare("
    SELECT * FROM notifications 
    WHERE faculty_id = ? AND is_read = 0 
    ORDER BY created_at DESC LIMIT 1
");
$latest_stmt->bind_param("s", $faculty_id);
$latest_stmt->execute();
$latest = $latest_stmt->get_result()->fetch_assoc();
$latest_stmt->close();

echo json_encode([
    'total_unread'      => $count,
    'new_notifications' => $count,
    'latest'            => $latest,
]);
?>