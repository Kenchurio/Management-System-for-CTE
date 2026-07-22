<?php
// notification_helper.php - Helper functions for creating notifications
require_once 'sms_helper.php'; 
function createTaskNotification($conn, $task_id, $faculty_id, $task_title, $due_date, $custom_message = '') {
    // Log the attempt
    error_log("Creating notification - Task ID: $task_id, Faculty ID: $faculty_id, Title: $task_title");
    
    $notification_title = "New Task Assigned: " . $task_title;
    $notification_message = "You have been assigned a new task.\n\n";
    $notification_message .= "Task: " . $task_title . "\n";
    $notification_message .= "Due Date: " . date('F d, Y', strtotime($due_date)) . "\n";
    
    if(!empty($custom_message)) {
        $notification_message .= "\nMessage from Admin:\n" . $custom_message;
    }
    
    $type = 'task_assigned';
    $is_read = 0;
    $accepted = 0;
    
    $stmt = $conn->prepare("INSERT INTO notifications (faculty_id, task_id, type, title, message, is_read, accepted, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("sisssii", $faculty_id, $task_id, $type, $notification_title, $notification_message, $is_read, $accepted);
    
    $result = $stmt->execute();
    
    if($result) {
        error_log("✓ Notification created successfully - ID: " . $conn->insert_id);

        // Send SMS to the assigned faculty member
        $formatted_due = date('M d, Y', strtotime($due_date));
        $sms_msg = "[ New Task Assigned ] {$task_title}\nDue: {$formatted_due}";
        if (!empty($custom_message)) {
            $sms_msg .= "\nNote: " . substr($custom_message, 0, 60) . (strlen($custom_message) > 60 ? '...' : '');
        }
        sendSMSToFaculty($conn, $faculty_id, $sms_msg);
    } else {
        error_log("✗ Failed to create notification - Error: " . $stmt->error);
    }
    
    $stmt->close();
    return $result;
}

function createDeadlineNotification($conn, $deadline_id, $requirement_name, $deadline_date, $description = '') {
    // Get all faculty members
    $faculty_query = "SELECT faculty_id FROM users WHERE role = 'faculty'";
    $result = mysqli_query($conn, $faculty_query);
    
    $notification_title = "New Deadline Added: " . $requirement_name;
    $notification_message = "A new requirement deadline has been set.\n\n";
    $notification_message .= "Requirement: " . $requirement_name . "\n";
    $notification_message .= "Deadline: " . date('F d, Y', strtotime($deadline_date)) . "\n";
    
    if(!empty($description)) {
        $notification_message .= "\nDescription:\n" . $description;
    }
    
    $type = 'deadline_added';
    $is_read = 0;
    $accepted = 0;
    
    // Create an in-app notification for each faculty member
    while($faculty = mysqli_fetch_assoc($result)) {
        $stmt = $conn->prepare("INSERT INTO notifications (faculty_id, requirement_id, type, title, message, is_read, accepted, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("sisssii", $faculty['faculty_id'], $deadline_id, $type, $notification_title, $notification_message, $is_read, $accepted);
        $stmt->execute();
        $stmt->close();
    }

    // Send one SMS blast to all faculty (outside the loop — was previously firing N times)
    $sms_msg = buildSMSMessage('deadline_added', $requirement_name, $notification_message);
    sendSMSToAllFaculty($conn, $sms_msg);

    return true;
}

function markNotificationAsRead($conn, $notification_id, $faculty_id) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND faculty_id = ?");
    $stmt->bind_param("is", $notification_id, $faculty_id);
    return $stmt->execute();
}

function acceptTaskNotification($conn, $notification_id, $faculty_id) {
    // Mark notification as read and accepted
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1, accepted = 1, accepted_at = NOW() WHERE id = ? AND faculty_id = ?");
    $stmt->bind_param("is", $notification_id, $faculty_id);
    return $stmt->execute();
}
?>