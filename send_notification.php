<?php
// send_notification.php
require_once 'sms_helper.php';

// faculty_id here is the STRING employee ID (e.g. "T124"), matching notifications.faculty_id
function sendNotification($faculty_id, $type, $title, $message, $task_id = null) {
    global $conn;

    $stmt = $conn->prepare("
        INSERT INTO notifications (faculty_id, type, title, message, task_id, created_at, is_read) 
        VALUES (?, ?, ?, ?, ?, NOW(), 0)
    ");
    $stmt->bind_param("ssssi", $faculty_id, $type, $title, $message, $task_id);
    $stmt->execute();
    $stmt->close();

    // Send SMS using the faculty_id string — matches sendSMSToFaculty's WHERE faculty_id = ?
    $sms_body = buildSMSMessage($type, $title, $message);
    sendSMSToFaculty($conn, $faculty_id, $sms_body);
}
?>