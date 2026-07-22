<?php
/**
 * notification_triggers.php
 *
 * Runs as a daily cron job at 8:00 AM.
 * Handles:
 *   1. Deadline countdown reminders  — 7 days down to same day (daily)
 *   2. Overdue requirement alerts     — fired once per day per faculty per requirement
 *   3. Overdue task alerts            — fired once per day per faculty per task
 *
 * Security: only CLI or HTTP request with valid CRON_SECRET is allowed.
 *
 * Cron entry (set in cPanel or server):
 *   0 8 * * * /usr/bin/php /home/youraccount/public_html/notification_triggers.php
 */

require_once __DIR__ . '/session_config.php';
include __DIR__ . '/database.php';
require_once __DIR__ . '/send_notification.php';   // sendNotification() + SMS
require_once __DIR__ . '/sms_helper.php';          // buildSMSMessage(), sendSMSToFaculty()

// ── Security gate ─────────────────────────────────────────────────────────────
$cron_secret    = $_ENV['CRON_SECRET'] ?? '';
$is_cli         = (php_sapi_name() === 'cli');
$has_valid_token = !empty($cron_secret) && ($_GET['secret'] ?? '') === $cron_secret;

if (!$is_cli && !$has_valid_token) {
    http_response_code(403);
    exit('Forbidden');
}

$log = [];   // collect a run log for debugging

// ═══════════════════════════════════════════════════════════════════════════════
// 1. DAILY DEADLINE COUNTDOWN — 7 days down to 0 (same day)
// ═══════════════════════════════════════════════════════════════════════════════
// Logic:
//   • Window: deadlines between today and 7 days from now
//   • One notification per faculty per requirement per day  (NOT EXISTS guard)
//   • Faculty only notified if their submission is not yet approved
// ─────────────────────────────────────────────────────────────────────────────

$deadline_query = "
    SELECT
        rd.id            AS requirement_id,
        rd.requirement_name,
        rd.deadline_date,
        rd.description,
        rd.academic_year,
        rd.semester,
        rd.program,
        u.faculty_id,
        u.id             AS faculty_user_id,
        DATEDIFF(rd.deadline_date, CURDATE()) AS days_left
    FROM requirements_deadlines rd
    CROSS JOIN users u
    WHERE u.role = 'faculty'

    -- Only fire on exactly: 7 days left, then 3, 2, 1, and same day
    AND DATEDIFF(rd.deadline_date, CURDATE()) IN (7, 3, 2, 1, 0)

    -- Program filter: null/empty = all programs, otherwise match
    AND (rd.program IS NULL OR rd.program = '' OR rd.program = u.program)

    -- Skip if already approved
    AND NOT EXISTS (
        SELECT 1 FROM faculty_submissions fs
        WHERE fs.requirement_id = rd.id
          AND fs.faculty_id     = u.faculty_id
          AND fs.status         = 'approved'
    )

    -- One reminder per faculty per requirement per calendar day
    AND NOT EXISTS (
        SELECT 1 FROM notifications n
        WHERE n.faculty_id      = u.faculty_id
          AND n.requirement_id  = rd.id
          AND n.type            = 'deadline_reminder'
          AND DATE(n.created_at) = CURDATE()
    )
    ORDER BY rd.deadline_date ASC, u.faculty_id ASC
";

$deadline_result = mysqli_query($conn, $deadline_query);
$reminder_count  = 0;

while ($row = mysqli_fetch_assoc($deadline_result)) {
    $days    = (int) $row['days_left'];
    $name    = $row['requirement_name'];
    $due_fmt = date('F j, Y', strtotime($row['deadline_date']));
    $req_id  = (int) $row['requirement_id'];

    // ── Build title ──────────────────────────────────────────────────────────
    if ($days === 0) {
        $title = "Deadline Today: {$name}";
    } elseif ($days === 1) {
        $title = "Last Day Tomorrow: {$name}";
    } elseif ($days === 7) {
        $title = "Reminder: 1 Week Left — {$name}";
    } else {
        $title = "Reminder: {$days} Days Left — {$name}";
    }

    // ── Build in-app message ─────────────────────────────────────────────────
    if ($days === 0) {
        $urgency_line = "This requirement is due TODAY. Please submit immediately.";
    } elseif ($days === 1) {
        $urgency_line = "This requirement is due TOMORROW — last chance to submit before the deadline.";
    } elseif ($days === 2) {
        $urgency_line = "This requirement is due in 2 days. Please submit as soon as possible.";
    } elseif ($days === 3) {
        $urgency_line = "This requirement is due in 3 days. Please finalize and submit your document.";
    } else {
        $urgency_line = "This requirement is due in 1 week. Please start preparing your submission.";
    }

    $message  = "{$urgency_line}\n\n";
    $message .= "Requirement : {$name}\n";
    $message .= "Deadline    : {$due_fmt}\n";
    if (!empty($row['academic_year'])) {
        $message .= "Period      : {$row['academic_year']} — {$row['semester']} Semester\n";
    }
    $message .= "\nLog in to NotiFi to submit your document.";

    // ── Insert in-app notification ───────────────────────────────────────────
    $stmt = $conn->prepare("
        INSERT INTO notifications
            (faculty_id, requirement_id, type, title, message, is_read, accepted, created_at)
        VALUES (?, ?, 'deadline_reminder', ?, ?, 0, 0, NOW())
    ");
    $stmt->bind_param("siss", $row['faculty_id'], $req_id, $title, $message);
    $stmt->execute();
    $stmt->close();

    // ── Build and send SMS ───────────────────────────────────────────────────
    $sms = buildDeadlineReminderSMS($name, $due_fmt, $days);
    sendSMSToFaculty($conn, $row['faculty_id'], $sms);

    $reminder_count++;
    $log[] = "REMINDER  [{$row['faculty_id']}] {$name} — {$days}d left";
}


// ═══════════════════════════════════════════════════════════════════════════════
// 2. OVERDUE REQUIREMENT ALERTS — fired once per day per faculty per requirement
// ═══════════════════════════════════════════════════════════════════════════════

$overdue_req_query = "
    SELECT
        rd.id            AS requirement_id,
        rd.requirement_name,
        rd.deadline_date,
        rd.academic_year,
        rd.semester,
        rd.program,
        u.faculty_id,
        DATEDIFF(CURDATE(), rd.deadline_date) AS days_overdue
    FROM requirements_deadlines rd
    CROSS JOIN users u
    WHERE u.role = 'faculty'
    AND rd.deadline_date < CURDATE()
    AND (rd.program IS NULL OR rd.program = '' OR rd.program = u.program)

    -- Not yet approved
    AND NOT EXISTS (
        SELECT 1 FROM faculty_submissions fs
        WHERE fs.requirement_id = rd.id
          AND fs.faculty_id     = u.faculty_id
          AND fs.status         = 'approved'
    )

    -- One overdue alert per faculty per requirement per day
    AND NOT EXISTS (
        SELECT 1 FROM notifications n
        WHERE n.faculty_id     = u.faculty_id
          AND n.requirement_id = rd.id
          AND n.type           = 'deadline_reminder'
          AND DATE(n.created_at) = CURDATE()
    )
    ORDER BY rd.deadline_date ASC, u.faculty_id ASC
";

$overdue_req_result = mysqli_query($conn, $overdue_req_query);
$overdue_req_count  = 0;

while ($row = mysqli_fetch_assoc($overdue_req_result)) {
    $name        = $row['requirement_name'];
    $due_fmt     = date('F j, Y', strtotime($row['deadline_date']));
    $days_over   = (int) $row['days_overdue'];
    $req_id      = (int) $row['requirement_id'];

    $title   = "Overdue: {$name}";
    $message  = "This requirement is now {$days_over} day(s) overdue.\n\n";
    $message .= "Requirement : {$name}\n";
    $message .= "Was due on  : {$due_fmt}\n";
    $message .= "\nPlease submit immediately or coordinate with your department head.";

    $stmt = $conn->prepare("
        INSERT INTO notifications
            (faculty_id, requirement_id, type, title, message, is_read, accepted, created_at)
        VALUES (?, ?, 'deadline_reminder', ?, ?, 0, 0, NOW())
    ");
    $stmt->bind_param("siss", $row['faculty_id'], $req_id, $title, $message);
    $stmt->execute();
    $stmt->close();

    // SMS
    $sms  = "[ Overdue Requirement ]\n";
    $sms .= "{$name}\n";
    $sms .= "Was due: {$due_fmt} ({$days_over} day(s) ago)\n";
    $sms .= "Please submit immediately.\n";
    $sms .= "-- NotiFi | CTE Department";
    sendSMSToFaculty($conn, $row['faculty_id'], $sms);

    $overdue_req_count++;
    $log[] = "OVERDUE-REQ [{$row['faculty_id']}] {$name} — {$days_over}d overdue";
}


// ═══════════════════════════════════════════════════════════════════════════════
// 3. OVERDUE TASK ALERTS — once per day per faculty per task
// ═══════════════════════════════════════════════════════════════════════════════

$overdue_task_query = "
    SELECT t.id, t.faculty_id, t.title, t.due_date,
           DATEDIFF(CURDATE(), t.due_date) AS days_overdue
    FROM tasks t
    WHERE t.status NOT IN ('Completed', 'Approved')
    AND t.due_date < CURDATE()

    -- One alert per task per day
    AND NOT EXISTS (
        SELECT 1 FROM notifications n
        WHERE n.faculty_id     = t.faculty_id
          AND n.task_id        = t.id
          AND n.type           = 'task_overdue'
          AND DATE(n.created_at) = CURDATE()
    )
    ORDER BY t.due_date ASC
";

$overdue_task_result = mysqli_query($conn, $overdue_task_query);
$overdue_task_count  = 0;

while ($row = mysqli_fetch_assoc($overdue_task_result)) {
    $task_id   = (int) $row['id'];
    $title_str = $row['title'];
    $due_fmt   = date('F j, Y', strtotime($row['due_date']));
    $days_over = (int) $row['days_overdue'];

    $title   = "Task Overdue: {$title_str}";
    $message  = "Your assigned task is now {$days_over} day(s) overdue.\n\n";
    $message .= "Task     : {$title_str}\n";
    $message .= "Was due  : {$due_fmt}\n";
    $message .= "\nPlease complete and submit as soon as possible.";

    $stmt = $conn->prepare("
        INSERT INTO notifications
            (faculty_id, task_id, type, title, message, is_read, accepted, created_at)
        VALUES (?, ?, 'task_overdue', ?, ?, 0, 0, NOW())
    ");
    $stmt->bind_param("siss", $row['faculty_id'], $task_id, $title, $message);
    $stmt->execute();
    $stmt->close();

    $sms  = "[ Overdue Task ]\n";
    $sms .= "{$title_str}\n";
    $sms .= "Was due: {$due_fmt} ({$days_over} day(s) ago)\n";
    $sms .= "Please complete immediately.\n";
    $sms .= "-- NotiFi | CTE Department";
    sendSMSToFaculty($conn, $row['faculty_id'], $sms);

    $overdue_task_count++;
    $log[] = "OVERDUE-TASK [{$row['faculty_id']}] {$title_str} — {$days_over}d overdue";
}


// ═══════════════════════════════════════════════════════════════════════════════
// Log summary
// ═══════════════════════════════════════════════════════════════════════════════
$summary  = date('Y-m-d H:i:s') . " | NotiFi cron complete\n";
$summary .= "  Reminders sent  : {$reminder_count}\n";
$summary .= "  Overdue req     : {$overdue_req_count}\n";
$summary .= "  Overdue tasks   : {$overdue_task_count}\n";
foreach ($log as $entry) {
    $summary .= "  {$entry}\n";
}
error_log($summary);

if ($is_cli) {
    echo $summary;
}
