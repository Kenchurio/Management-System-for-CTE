<?php
require_once __DIR__ . '/config.php';


function sendSMS($phone_number, $message) {
    if (empty($phone_number)) return false;

    // Normalize PH number
    $phone = preg_replace('/\D/', '', $phone_number);
    if (strlen($phone) === 10 && substr($phone, 0, 1) === '9') {
        $phone = '0' . $phone;
    } elseif (strlen($phone) === 12 && substr($phone, 0, 2) === '63') {
        $phone = '0' . substr($phone, 2);
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => 'https://api.semaphore.co/api/v4/messages',
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'apikey'     => SEMAPHORE_API_KEY,
            'number'     => $phone,
            'message'    => $message,
            'sendername' => SEMAPHORE_SENDER_NAME,
        ]),
    ]);

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$http_code === 200, $response];
}

function sendSMSToAllFaculty($conn, $message, $message_type = 'general') {
    $result = $conn->query("
        SELECT faculty_id, phone_number FROM users
        WHERE role = 'faculty'
        AND phone_number IS NOT NULL
        AND phone_number != ''
    ");
    $sent = 0;
    while ($row = $result->fetch_assoc()) {
        [$ok, $resp] = sendSMS($row['phone_number'], $message);
        _sms_log($conn, $row['faculty_id'], $row['phone_number'], $message_type, $message, $ok ? 'sent' : 'failed', $resp);
        if ($ok) $sent++;
    }
    return $sent;
}

function sendSMSToFaculty($conn, $faculty_id, $message, $message_type = 'general') {
    $stmt = $conn->prepare("
        SELECT phone_number FROM users
        WHERE faculty_id = ?
        AND phone_number IS NOT NULL
        AND phone_number != ''
    ");
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row && !empty($row['phone_number'])) {
        [$ok, $resp] = sendSMS($row['phone_number'], $message);
        _sms_log($conn, $faculty_id, $row['phone_number'], $message_type, $message, $ok ? 'sent' : 'failed', $resp);
        return $ok;
    }

    // No phone number on file — log as skipped so we know
    _sms_log($conn, $faculty_id, '', $message_type, $message, 'skipped', 'No phone number');
    return false;
}

/**
 * Internal: write one row to sms_logs.
 * Table is created by fix_all_bugs.sql; silently skip if it doesn't exist yet.
 */
function _sms_log($conn, $faculty_id, $phone, $type, $body, $status, $response = null) {
    $stmt = $conn->prepare("
        INSERT INTO sms_logs (faculty_id, phone_number, message_type, message_body, status, semaphore_response)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    if (!$stmt) return; // table doesn't exist yet — silently skip
    $stmt->bind_param("ssssss", $faculty_id, $phone, $type, $body, $status, $response);
    $stmt->execute();
    $stmt->close();
}

function buildSMSMessage($type, $title, $message, $event_time = '') {
    $body = strip_tags($message);

    switch ($type) {
        case 'deadline_added':
        case 'deadline_updated':
            $short = substr($body, 0, 100) . (strlen($body) > 100 ? '...' : '');
            return "[ Requirement Added ] {$title}\n{$short}";

        case 'task_assigned':
        case 'task_updated':
            $short = substr($body, 0, 100) . (strlen($body) > 100 ? '...' : '');
            return "[ New Task Assigned ] {$title}\n{$short}";

        case 'announcement':
        case 'urgent':
            $header  = ($type === 'urgent') ? '[URGENT]' : '[ANNOUNCEMENT]';
            $short   = substr($body, 0, 120) . (strlen($body) > 120 ? '...' : '');
            $sms     = "{$header}\n{$title}\n\n{$short}";
            if (!empty($event_time)) {
                $sms .= "\nTime: {$event_time}";
            }
            $sms    .= "\n-- NotiFi | CTE";
            return $sms;

        default:
            $short = substr($body, 0, 100) . (strlen($body) > 100 ? '...' : '');
            return "[ NotiFi ] {$title}\n{$short}";
    }
}

/**
 * buildDeadlineReminderSMS()
 * Professional daily countdown SMS for faculty.
 */
function buildDeadlineReminderSMS($requirement_name, $due_formatted, $days_left) {
    $days = (int) $days_left;

    if ($days === 0) {
        $header = "[ Deadline Today ]";
        $note   = "Please submit immediately.";
    } elseif ($days === 1) {
        $header = "[ Deadline Tomorrow ]";
        $note   = "Last chance — submit before the deadline.";
    } elseif ($days === 2) {
        $header = "[ Deadline in 2 Days ]";
        $note   = "Please submit as soon as possible.";
    } elseif ($days === 3) {
        $header = "[ Deadline in 3 Days ]";
        $note   = "Please finalize your submission.";
    } else {
        $header = "[ Deadline Reminder ] 1 week left";
        $note   = "Please start preparing your submission.";
    }

    $sms  = "{$header}\n";
    $sms .= "{$requirement_name}\n";
    $sms .= "Due: {$due_formatted} | {$note}\n";
    $sms .= "-- NotiFi | CTE";

    return $sms;
}