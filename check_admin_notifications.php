<?php
require_once 'session_config.php';
include("database.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

// Count acknowledgements not yet seen by admin
$stmt = $conn->prepare("
    SELECT COUNT(*) as cnt 
    FROM notifications 
    WHERE accepted = 1 AND is_seen_by_admin = 0
");
$stmt->execute();
$unread = (int)$stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

echo json_encode(['unread' => $unread]);
?>
