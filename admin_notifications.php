<?php
/**
 * admin_notifications.php
 *
 * Returns unread bell-notification counts for admin/secretary.
 *
 * FIX: Previously only surfaced notifications where accepted = 1
 * (faculty-accepted deadline notifications), missing incoming faculty
 * submissions entirely. Now shows ALL unread admin notifications
 * including submission alerts written by process_submission.php.
 */

require_once 'session_config.php';
include('database.php');
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'secretary'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$admin_faculty_id = $_SESSION['faculty_id'] ?? null;
if (!$admin_faculty_id) {
    // Fetch faculty_id from DB if not in session
    $us = $conn->prepare("SELECT faculty_id FROM users WHERE id = ?");
    $us->bind_param("i", $_SESSION['user_id']);
    $us->execute();
    $urow = $us->get_result()->fetch_assoc();
    $us->close();
    $admin_faculty_id = $urow['faculty_id'] ?? null;
}

if (!$admin_faculty_id) {
    echo json_encode(['unread' => 0, 'latest' => null]);
    exit;
}

// Count ALL unread notifications for this admin/secretary account
$count_stmt = $conn->prepare("
    SELECT COUNT(*) as cnt
    FROM notifications
    WHERE faculty_id = ? AND is_read = 0
");
$count_stmt->bind_param("s", $admin_faculty_id);
$count_stmt->execute();
$count = (int)$count_stmt->get_result()->fetch_assoc()['cnt'];
$count_stmt->close();

// Latest unread notification
$latest = null;
$lat_stmt = $conn->prepare("
    SELECT n.*, u.firstname, u.lastname
    FROM notifications n
    LEFT JOIN users u ON u.faculty_id = n.faculty_id
    WHERE n.faculty_id = ? AND n.is_read = 0
    ORDER BY n.created_at DESC
    LIMIT 1
");
$lat_stmt->bind_param("s", $admin_faculty_id);
$lat_stmt->execute();
$latest_row = $lat_stmt->get_result()->fetch_assoc();
$lat_stmt->close();

if ($latest_row) {
    $latest = [
        'title'      => $latest_row['title'],
        'type'       => $latest_row['type'],
        'created_at' => $latest_row['created_at'],
    ];
}

echo json_encode(['unread' => $count, 'latest' => $latest]);
?>
