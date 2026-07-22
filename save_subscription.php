<?php
require_once 'session_config.php';
include 'database.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo 'Not logged in';
    exit;
}

$input = file_get_contents('php://input');
if (!$input) {
    http_response_code(400);
    echo 'No subscription';
    exit;
}

$user_id = intval($_SESSION['user_id']);

// Use prepared statement instead of real_escape_string
$stmt = $conn->prepare("REPLACE INTO push_subscriptions (user_id, subscription) VALUES (?, ?)");
$stmt->bind_param("is", $user_id, $input);
if ($stmt->execute()) {
    echo 'ok';
} else {
    http_response_code(500);
    echo 'DB error';
}
$stmt->close();
?>
