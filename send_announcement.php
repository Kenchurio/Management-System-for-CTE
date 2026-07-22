<?php
require_once 'session_config.php';
include("database.php");
require_once 'send_notification.php';

// Check if user is admin or secretary
if(!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ['admin','secretary'])){
    header("Location: dashboard.php");
    exit();
}
$user_role = $_SESSION["role"];

// Get user info
$user_id = $_SESSION["user_id"];
$stmt = $conn->prepare("SELECT firstname FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$firstname = $user['firstname'] ?? 'Admin';
$stmt->close();

// Get programs for dropdown
$programs_query = "SELECT DISTINCT program FROM tasks WHERE program IS NOT NULL AND program != '' ORDER BY program";
$programs_result = mysqli_query($conn, $programs_query);
$programs = [];
while($row = mysqli_fetch_assoc($programs_result)) {
    $programs[] = $row['program'];
}

// ── Handle "Who hasn't submitted" AJAX ──────────────────────
if (isset($_GET['check_pending']) && isset($_GET['group_id'])) {
    header('Content-Type: application/json');
    $gid = $_GET['group_id'];
    $stmt = $conn->prepare("
        SELECT n.faculty_id, CONCAT(u.firstname,' ',u.lastname) as fullname,
               n.is_read, n.accepted, n.created_at
        FROM notifications n
        LEFT JOIN users u ON u.faculty_id = n.faculty_id
        WHERE n.announcement_group_id = ?
        ORDER BY n.accepted ASC, u.lastname ASC
    ");
    $stmt->bind_param("s", $gid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode($rows);
    exit();
}

// ── Handle form submission ───────────────────────────────────
if($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Invalid CSRF token. Please reload the page and try again.";
        header("Location: send_announcement.php");
        exit();
    }

    $title       = trim($_POST['title']);
    $message     = trim($_POST['message']);
    $target_type = $_POST['target_type'];
    $target_value = $_POST['target_value'] ?? null;
    $ann_type    = (isset($_POST['ann_type']) && $_POST['ann_type'] === 'urgent') ? 'urgent' : 'announcement';
    $event_time  = trim($_POST['event_time'] ?? '');

    if(empty($title) || empty($message)) {
        $_SESSION['error_message'] = "Title and message are required!";
    } else {
        if($target_type === 'all') {
            $faculty_query = "SELECT faculty_id FROM users WHERE role = 'faculty'";
            $stmt = $conn->prepare($faculty_query);
        } elseif($target_type === 'program' && $target_value) {
            $faculty_query = "SELECT DISTINCT u.faculty_id
                             FROM users u
                             INNER JOIN tasks t ON u.faculty_id = t.faculty_id
                             WHERE u.role = 'faculty' AND t.program = ?";
            $stmt = $conn->prepare($faculty_query);
            $stmt->bind_param("s", $target_value);
        } elseif($target_type === 'individual' && $target_value) {
            $faculty_query = "SELECT faculty_id FROM users WHERE role = 'faculty' AND faculty_id = ?";
            $stmt = $conn->prepare($faculty_query);
            $stmt->bind_param("s", $target_value);
        } else {
            $_SESSION['error_message'] = "Please select a valid recipient.";
            header("Location: send_announcement.php");
            exit();
        }

        $stmt->execute();
        $result = $stmt->get_result();

        // Generate group UUID for tracking who hasn't accepted
        $group_id = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff),
            mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000,
            mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff));

        $count = 0;
        while ($row = $result->fetch_assoc()) {
            sendNotificationFull($row['faculty_id'], $ann_type, $title, $message, $event_time, $group_id);
            $count++;
        }
        $stmt->close();

        if($count > 0) {
            $_SESSION['success_message'] = "Announcement sent to $count faculty member(s) successfully!";
            header("Location: dashboard.php");
            exit();
        } else {
            $_SESSION['error_message'] = "No recipients found for the selected target!";
        }
    }
}

// ── Helper: sendNotificationFull ─────────────────────────────
// FIX: Removed event_date and venue — those columns do not exist in the
// notifications table. The event_time column IS in the schema and is kept.
// FIX: announcement_group_id is now always populated for announcements.
function sendNotificationFull($faculty_id, $type, $title, $message, $event_time = '', $group_id = null) {
    global $conn;
    $stmt = $conn->prepare("
        INSERT INTO notifications
            (faculty_id, type, title, message, event_time, announcement_group_id, task_id, created_at, is_read)
        VALUES (?, ?, ?, ?, ?, ?, NULL, NOW(), 0)
    ");
    $stmt->bind_param("ssssss", $faculty_id, $type, $title, $message, $event_time, $group_id);
    $stmt->execute();
    $stmt->close();

    // SMS via existing helper
    require_once 'sms_helper.php';
    $sms_body = buildSMSMessage($type, $title, $message, $event_time);
    sendSMSToFaculty($conn, $faculty_id, $sms_body);
}

// Get all faculty for individual selection
$all_faculty_query = "SELECT faculty_id, CONCAT(firstname, ' ', lastname) as fullname
                      FROM users WHERE role = 'faculty' ORDER BY firstname, lastname";
$all_faculty_result = mysqli_query($conn, $all_faculty_query);
$all_faculty = [];
while($row = mysqli_fetch_assoc($all_faculty_result)) {
    $all_faculty[] = $row;
}

$total_faculty_count = count($all_faculty);

// Get recent announcements with pending counts
$recent_q = "SELECT
    MIN(n.id) as id,
    n.announcement_group_id,
    n.title,
    n.message,
    n.type,
    n.event_time,
    MIN(n.created_at) as created_at,
    COUNT(*) as total_sent,
    SUM(n.accepted) as total_accepted,
    (COUNT(*) - SUM(n.accepted)) as total_pending
FROM notifications n
WHERE n.type IN ('announcement','urgent') AND n.announcement_group_id IS NOT NULL
GROUP BY n.announcement_group_id, n.title, n.message, n.type, n.event_time
ORDER BY created_at DESC
LIMIT 8";
$recent_res = mysqli_query($conn, $recent_q);
$recent_announcements = [];
if ($recent_res) {
    while ($row = mysqli_fetch_assoc($recent_res)) {
        $recent_announcements[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="assets/images/favicon-32x32.png" sizes="32x32">
    <link rel="stylesheet" href="dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>NotiFi - Send Announcement</title>
    <style>
        .welcome-header { grid-column: 2; grid-row: 1; }
        .main-content   { grid-column: 2; grid-row: 2; padding: 24px; }

        .announce-layout {
            display: grid;
            grid-template-columns: 1fr 320px;
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 900px) { .announce-layout { grid-template-columns: 1fr; } }

        /* ── Panel card ── */
        .panel-card {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,.07);
            border: 1px solid #e8eaed;
            overflow: hidden;
        }
        .card-top {
            background: #2563eb;
            padding: 20px 24px;
        }
        .card-top.urgent-top { background: #dc2626; }
        .card-top h2 {
            color: #fff;
            font-size: 17px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 0 4px;
        }
        .card-top p { color: rgba(255,255,255,.75); font-size: 13px; margin: 0; }
        .card-body { padding: 24px; }

        /* ── Announcement type toggle ── */
        .type-toggle-row {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        .type-toggle-opt { position: relative; flex: 1; }
        .type-toggle-opt input[type="radio"] { position:absolute;opacity:0;width:0;height:0; }
        .type-toggle-opt label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 14px;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            background: #f8fafc;
            transition: all .15s;
            margin: 0;
        }
        .type-toggle-opt label:hover { border-color: #94a3b8; }
        .type-toggle-opt input:checked + label.lbl-announce {
            border-color: #2563eb;
            background: #eff6ff;
            color: #2563eb;
        }
        .type-toggle-opt input:checked + label.lbl-urgent {
            border-color: #dc2626;
            background: #fef2f2;
            color: #dc2626;
        }

        /* ── Form elements ── */
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block;
            font-size: 12.5px;
            font-weight: 700;
            color: #374151;
            margin-bottom: 7px;
            letter-spacing: .1px;
        }
        .form-group label .req { color: #ef4444; margin-left: 2px; }
        .form-input {
            width: 100%;
            padding: 9px 13px;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            font-size: 13.5px;
            color: #1e293b;
            outline: none;
            transition: border-color .15s, box-shadow .15s;
            background: #fff;
            font-family: inherit;
            box-sizing: border-box;
        }
        .form-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.08); }
        .form-input::placeholder { color: #b0bec8; }
        textarea.form-input { resize: vertical; min-height: 105px; line-height: 1.6; }

        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }

        /* ── Send to cards ── */
        .send-to-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:12px; }
        .target-option { position:relative; }
        .target-option input[type="radio"] { position:absolute;opacity:0;width:0;height:0; }
        .target-option label {
            display:flex; flex-direction:column; align-items:center; justify-content:center;
            padding:14px 8px; border:1.5px solid #e2e8f0; border-radius:10px; cursor:pointer;
            transition:all .15s; background:#f8fafc; text-align:center; margin:0; font-weight:normal;
        }
        .target-option label:hover { border-color:#2563eb; background:#f0f5ff; }
        .target-option input:checked + label { border-color:#2563eb; background:#eff6ff; }
        .target-option label i { font-size:20px; color:#94a3b8; margin-bottom:6px; transition:color .15s; }
        .target-option input:checked + label i { color:#2563eb; }
        .target-label { font-size:12px; font-weight:600; color:#374151; }
        .target-option input:checked + label .target-label { color:#2563eb; }
        .target-sub { font-size:11px; color:#94a3b8; margin-top:2px; }
        .conditional-field { display:none; margin-top:0; }
        .conditional-field.active { display:block; }

        /* ── Form divider / actions ── */
        .form-divider { height:1px; background:#f1f5f9; margin:4px 0 20px; }
        .form-actions {
            display:flex; gap:10px; padding-top:8px;
            border-top:1px solid #f1f5f9; margin-top:4px;
        }
        .btn-cancel {
            padding:10px 20px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:13.5px;
            font-weight:600; color:#6b7280; background:#fff; cursor:pointer; transition:all .15s;
            text-decoration:none; display:inline-flex; align-items:center; justify-content:center; font-family:inherit;
        }
        .btn-cancel:hover { background:#f8fafc; border-color:#94a3b8; }
        .btn-submit {
            flex:1; padding:10px 20px; border:none; border-radius:8px; font-size:13.5px;
            font-weight:700; color:#fff; background:#2563eb; cursor:pointer; transition:all .15s;
            display:flex; align-items:center; justify-content:center; gap:8px; font-family:inherit;
        }
        .btn-submit:hover { background:#1d4ed8; box-shadow:0 4px 12px rgba(37,99,235,.3); }
        .btn-submit.btn-urgent { background:#dc2626; }
        .btn-submit.btn-urgent:hover { background:#b91c1c; box-shadow:0 4px 12px rgba(220,38,38,.3); }

        /* ── Sidebar ── */
        .panel-header {
            padding:14px 18px; border-bottom:1px solid #f1f5f9;
            display:flex; align-items:center; gap:8px;
        }
        .panel-header h3 { font-size:13px; font-weight:700; color:#374151; margin:0; }
        .panel-body { padding:0; }

        .recent-item { padding:13px 18px; border-bottom:1px solid #f8fafc; }
        .recent-item:last-child { border-bottom:none; }
        .recent-title { font-size:13px; font-weight:600; color:#1e293b; line-height:1.4; }
        .recent-meta  { font-size:11px; color:#94a3b8; margin-top:2px; display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
        .recent-empty { padding:20px 18px; font-size:13px; color:#94a3b8; text-align:center; }

        /* ── Pending badge ── */
        .badge-pending {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 1px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-pending.has-pending { background:#fee2e2; color:#dc2626; cursor:pointer; }
        .badge-pending.all-done    { background:#d1fae5; color:#16a34a; }
        .badge-type-urgent   { background:#fee2e2; color:#dc2626; padding:1px 8px; border-radius:20px; font-size:11px; font-weight:600; }
        .badge-type-announce { background:#ede9fe; color:#6d28d9; padding:1px 8px; border-radius:20px; font-size:11px; font-weight:600; }

        /* ── Pending modal ── */
        .modal-overlay {
            display:none; position:fixed; inset:0; background:rgba(0,0,0,.45);
            z-index:1000; align-items:center; justify-content:center;
        }
        .modal-overlay.open { display:flex; }
        .modal-box {
            background:#fff; border-radius:16px; width:min(500px,95vw);
            max-height:80vh; overflow:hidden; display:flex; flex-direction:column;
            box-shadow:0 20px 60px rgba(0,0,0,.2);
        }
        .modal-head {
            padding:18px 22px; border-bottom:1px solid #f1f5f9;
            display:flex; align-items:center; justify-content:space-between;
        }
        .modal-head h2 { font-size:15px; font-weight:700; color:#0f172a; margin:0; }
        .modal-close {
            width:32px; height:32px; border-radius:8px; border:none;
            background:#f1f5f9; color:#64748b; cursor:pointer; font-size:16px;
            display:flex; align-items:center; justify-content:center;
        }
        .modal-close:hover { background:#e2e8f0; }
        .modal-body { padding:14px 22px; overflow-y:auto; flex:1; }

        /* ── Status rows ── */
        .status-row {
            display:flex; align-items:center; justify-content:space-between;
            padding:9px 0; border-bottom:1px solid #f8fafc;
        }
        .status-row:last-child { border-bottom:none; }
        .status-name { font-size:13px; font-weight:500; color:#1e293b; }
        .status-id   { font-size:11px; color:#94a3b8; }
        .pill-accepted { background:#d1fae5; color:#16a34a; padding:2px 10px; border-radius:20px; font-size:11px; font-weight:600; }
        .pill-pending  { background:#fee2e2; color:#dc2626; padding:2px 10px; border-radius:20px; font-size:11px; font-weight:600; }
        .pill-read     { background:#dbeafe; color:#1d4ed8; padding:2px 10px; border-radius:20px; font-size:11px; font-weight:600; }
        .pill-unread   { background:#f1f5f9; color:#64748b; padding:2px 10px; border-radius:20px; font-size:11px; font-weight:600; }

        .modal-stats {
            display:grid; grid-template-columns:1fr 1fr;
            gap:10px; margin-bottom:14px;
        }
        .stat-box {
            padding:12px 14px; border-radius:10px; text-align:center;
        }
        .stat-box.box-total   { background:#f8fafc; }
        .stat-box.box-done    { background:#d1fae5; }
        .stat-box.box-pending { background:#fee2e2; }
        .stat-box.box-read    { background:#dbeafe; }
        .stat-num  { font-size:22px; font-weight:800; line-height:1; }
        .stat-lbl  { font-size:11px; font-weight:600; margin-top:2px; color:#64748b; }
        .box-done    .stat-num  { color:#16a34a; }
        .box-pending .stat-num  { color:#dc2626; }
        .box-read    .stat-num  { color:#1d4ed8; }

        .filter-tabs {
            display:flex; gap:6px; margin-bottom:12px;
        }
        .tab-btn {
            padding:5px 14px; border-radius:20px; border:1.5px solid #e2e8f0;
            font-size:12px; font-weight:600; cursor:pointer; background:#f8fafc;
            color:#64748b; transition:all .15s;
        }
        .tab-btn.active { background:#1e293b; color:#fff; border-color:#1e293b; }

        .tip-item { display:flex; gap:10px; padding:11px 18px; border-bottom:1px solid #f8fafc; align-items:flex-start; }
        .tip-item:last-child { border-bottom:none; }
        .tip-dot { width:6px; height:6px; border-radius:50%; background:#2563eb; flex-shrink:0; margin-top:5px; }
        .tip-text { font-size:12px; color:#6b7280; line-height:1.55; }
    </style>
</head>
<body>
    <?php if(isset($_SESSION['success_message'])): ?>
    <div class="session-alert session-alert-success">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        <span><?php echo htmlspecialchars($_SESSION['success_message']); ?></span>
        <button onclick="this.parentElement.remove()" class="alert-close">&times;</button>
    </div>
    <?php unset($_SESSION['success_message']); endif; ?>

    <?php if(isset($_SESSION['error_message'])): ?>
    <div class="session-alert session-alert-error">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        <span><?php echo htmlspecialchars($_SESSION['error_message']); ?></span>
        <button onclick="this.parentElement.remove()" class="alert-close">&times;</button>
    </div>
    <?php unset($_SESSION['error_message']); endif; ?>

    <div class="dashboard-container">
        <?php $nav_active = 'send-announcement'; include 'nav_sidebar.php'; ?>

        <header class="welcome-header">
            <div class="header-content">
                <div class="welcome-text">
                    <h1>Send Announcement</h1>
                    <p>Broadcast important messages to faculty members</p>
                </div>
            </div>
        </header>

        <main class="main-content">
            <div class="announce-layout">

                <!-- ── Main Form ── -->
                <div class="panel-card">
                    <div class="card-top" id="cardTop">
                        <h2><i class="fas fa-bullhorn" id="headerIcon"></i><span id="headerTitle">Announcement</span></h2>
                        <p>Fill in the details below and choose your recipients</p>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="announcementForm">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                            <!-- ── Announcement Type Toggle ── -->
                            <div class="form-group">
                                <label>Announcement Type <span class="req">*</span></label>
                                <div class="type-toggle-row">
                                    <div class="type-toggle-opt">
                                        <input type="radio" id="ann_type_announce" name="ann_type" value="announcement" checked>
                                        <label for="ann_type_announce" class="lbl-announce">
                                            <i class="fas fa-bullhorn"></i> Announcement
                                        </label>
                                    </div>
                                    <div class="type-toggle-opt">
                                        <input type="radio" id="ann_type_urgent" name="ann_type" value="urgent">
                                        <label for="ann_type_urgent" class="lbl-urgent">
                                            <i class="fas fa-exclamation-triangle"></i> Urgent
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- ── Two-col: Title + Time ── -->
                            <div class="two-col" style="margin-bottom:18px;">
                                <div class="form-group" style="margin-bottom:0">
                                    <label for="title">Announcement Title <span class="req">*</span></label>
                                    <input type="text" id="title" name="title" class="form-input" required
                                           placeholder="e.g., Faculty Meeting"
                                           value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>">
                                </div>
                                <div class="form-group" style="margin-bottom:0">
                                    <label for="event_time">Time <span style="color:#94a3b8;font-weight:400;">(optional)</span></label>
                                    <input type="text" id="event_time" name="event_time" class="form-input"
                                           placeholder="e.g., 9:30 AM"
                                           value="<?php echo htmlspecialchars($_POST['event_time'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="form-group" style="margin-top:18px">
                                <label for="message">Message <span class="req">*</span></label>
                                <textarea id="message" name="message" class="form-input" required
                                          placeholder="Write your announcement message here..."><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-divider"></div>

                            <!-- ── Send To ── -->
                            <div class="form-group">
                                <label>Send To <span class="req">*</span></label>
                                <div class="send-to-grid">
                                    <div class="target-option">
                                        <input type="radio" id="target_all" name="target_type" value="all" checked>
                                        <label for="target_all">
                                            <i class="fas fa-users"></i>
                                            <span class="target-label">All Faculty</span>
                                            <span class="target-sub"><?php echo $total_faculty_count; ?> members</span>
                                        </label>
                                    </div>
                                    <div class="target-option">
                                        <input type="radio" id="target_program" name="target_type" value="program">
                                        <label for="target_program">
                                            <i class="fas fa-graduation-cap"></i>
                                            <span class="target-label">By Program</span>
                                            <span class="target-sub">Select program</span>
                                        </label>
                                    </div>
                                    <div class="target-option">
                                        <input type="radio" id="target_individual" name="target_type" value="individual">
                                        <label for="target_individual">
                                            <i class="fas fa-user"></i>
                                            <span class="target-label">Individual</span>
                                            <span class="target-sub">Select faculty</span>
                                        </label>
                                    </div>
                                </div>

                                <div id="program_field" class="conditional-field">
                                    <select name="target_value" id="program_select" class="form-input">
                                        <option value="">Select Program...</option>
                                        <?php foreach($programs as $program): ?>
                                            <option value="<?php echo htmlspecialchars($program); ?>">
                                                <?php echo htmlspecialchars($program); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div id="individual_field" class="conditional-field">
                                    <select name="target_value" id="individual_select" class="form-input">
                                        <option value="">Select Faculty Member...</option>
                                        <?php foreach($all_faculty as $faculty): ?>
                                            <option value="<?php echo htmlspecialchars($faculty['faculty_id']); ?>">
                                                <?php echo htmlspecialchars($faculty['faculty_id'] . ' — ' . $faculty['fullname']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-actions">
                                <a href="dashboard.php" class="btn-cancel">Cancel</a>
                                <button type="submit" class="btn-submit" id="submitBtn">
                                    <i class="fas fa-paper-plane"></i> <span id="submitLabel">Send Announcement</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ── Right Sidebar ── -->
                <div style="display:flex;flex-direction:column;gap:16px;">

                    <!-- Recent Announcements with pending status -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <i class="fas fa-clock" style="color:#2563eb;font-size:13px;"></i>
                            <h3>Recent Announcements</h3>
                        </div>
                        <div class="panel-body">
                            <?php if (empty($recent_announcements)): ?>
                                <div class="recent-empty">No announcements sent yet.</div>
                            <?php else: ?>
                                <?php foreach ($recent_announcements as $ra): ?>
                                    <div class="recent-item">
                                        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;">
                                            <div class="recent-title"><?php echo htmlspecialchars($ra['title']); ?></div>
                                            <?php if($ra['type']==='urgent'): ?>
                                                <span class="badge-type-urgent"><i class="fas fa-exclamation-triangle"></i> Urgent</span>
                                            <?php else: ?>
                                                <span class="badge-type-announce"><i class="fas fa-bullhorn"></i></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="recent-meta">
                                            <span><?php echo date('M j, Y', strtotime($ra['created_at'])); ?></span>
                                            <?php if(!empty($ra['event_time'])): ?>
                                                <span>· <?php echo htmlspecialchars($ra['event_time']); ?></span>
                                            <?php endif; ?>
                                            <?php if($ra['total_pending'] > 0): ?>
                                                <span class="badge-pending has-pending"
                                                      onclick="openPending('<?php echo htmlspecialchars($ra['announcement_group_id']); ?>','<?php echo htmlspecialchars(addslashes($ra['title'])); ?>')">
                                                    <i class="fas fa-clock"></i>
                                                    <?php echo $ra['total_pending']; ?> pending
                                                </span>
                                            <?php else: ?>
                                                <span class="badge-pending all-done">
                                                    <i class="fas fa-check-circle"></i> All accepted
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Tips -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <i class="fas fa-lightbulb" style="color:#f59e0b;font-size:13px;"></i>
                            <h3>Tips</h3>
                        </div>
                        <div class="panel-body">
                            <div class="tip-item">
                                <div class="tip-dot"></div>
                                <div class="tip-text">Use <strong>Urgent</strong> for emergencies like class suspensions or immediate advisories.</div>
                            </div>
                            <div class="tip-item">
                                <div class="tip-dot"></div>
                                <div class="tip-text">Add a <strong>Time</strong> so faculty can quickly see when an event is scheduled.</div>
                            </div>
                            <div class="tip-item">
                                <div class="tip-dot"></div>
                                <div class="tip-text">Click <strong>pending</strong> on any recent announcement to see who hasn't accepted yet.</div>
                            </div>
                            <div class="tip-item">
                                <div class="tip-dot"></div>
                                <div class="tip-text">Use <strong>By Program</strong> to target only the relevant group and avoid inbox clutter.</div>
                            </div>
                        </div>
                    </div>

                </div>
            </div><!-- /.announce-layout -->
        </main>
    </div>

    <!-- ── Pending Modal ── -->
    <div class="modal-overlay" id="pendingModal">
        <div class="modal-box">
            <div class="modal-head">
                <h2 id="modalTitle">Who Hasn't Accepted</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body" id="modalBody">
                <div style="text-align:center;padding:20px;color:#94a3b8;">Loading…</div>
            </div>
        </div>
    </div>

    <script>
    // ── Type toggle updates ──
    const annRadios   = document.querySelectorAll('input[name="ann_type"]');
    const cardTop     = document.getElementById('cardTop');
    const headerIcon  = document.getElementById('headerIcon');
    const headerTitle = document.getElementById('headerTitle');
    const submitBtn   = document.getElementById('submitBtn');
    const submitLabel = document.getElementById('submitLabel');

    annRadios.forEach(r => r.addEventListener('change', function() {
        if(this.value === 'urgent') {
            cardTop.classList.add('urgent-top');
            headerIcon.className = 'fas fa-exclamation-triangle';
            headerTitle.textContent = 'Urgent Announcement';
            submitBtn.classList.add('btn-urgent');
            submitLabel.textContent = 'Send Urgent Notice';
        } else {
            cardTop.classList.remove('urgent-top');
            headerIcon.className = 'fas fa-bullhorn';
            headerTitle.textContent = 'Announcement';
            submitBtn.classList.remove('btn-urgent');
            submitLabel.textContent = 'Send Announcement';
        }
    }));

    // ── Send-to toggle ──
    const targetRadios    = document.querySelectorAll('input[name="target_type"]');
    const programField    = document.getElementById('program_field');
    const individualField = document.getElementById('individual_field');
    const programSelect   = document.getElementById('program_select');
    const individualSelect= document.getElementById('individual_select');
    targetRadios.forEach(radio => {
        radio.addEventListener('change', function() {
            programField.classList.remove('active');
            individualField.classList.remove('active');
            programSelect.removeAttribute('required');
            individualSelect.removeAttribute('required');
            if(this.value === 'program') {
                programField.classList.add('active');
                programSelect.setAttribute('required','required');
            } else if(this.value === 'individual') {
                individualField.classList.add('active');
                individualSelect.setAttribute('required','required');
            }
        });
    });

    // ── Pending modal ──
    function openPending(groupId, annTitle) {
        document.getElementById('modalTitle').textContent = 'Acceptance Status — ' + annTitle;
        document.getElementById('modalBody').innerHTML = '<div style="text-align:center;padding:24px;color:#94a3b8;"><i class="fas fa-spinner fa-spin"></i> Loading…</div>';
        document.getElementById('pendingModal').classList.add('open');

        fetch('send_announcement.php?check_pending=1&group_id=' + encodeURIComponent(groupId))
            .then(r => r.json())
            .then(rows => renderModal(rows))
            .catch(() => {
                document.getElementById('modalBody').innerHTML = '<div style="color:#dc2626;padding:16px;">Failed to load data.</div>';
            });
    }

    function renderModal(rows) {
        if(!rows.length) {
            document.getElementById('modalBody').innerHTML = '<div style="color:#94a3b8;padding:16px;text-align:center;">No data found.</div>';
            return;
        }
        const total    = rows.length;
        const accepted = rows.filter(r => r.accepted == 1).length;
        const read     = rows.filter(r => r.is_read == 1 && r.accepted == 0).length;
        const pending  = rows.filter(r => r.accepted == 0).length;

        let html = `
        <div class="modal-stats">
            <div class="stat-box box-total"><div class="stat-num">${total}</div><div class="stat-lbl">Total Sent</div></div>
            <div class="stat-box box-done"><div class="stat-num">${accepted}</div><div class="stat-lbl">Accepted</div></div>
            <div class="stat-box box-pending"><div class="stat-num">${pending}</div><div class="stat-lbl">Pending</div></div>
            <div class="stat-box box-read"><div class="stat-num">${read}</div><div class="stat-lbl">Read, Not Accepted</div></div>
        </div>
        <div class="filter-tabs">
            <button class="tab-btn active" onclick="filterRows('all',this)">All</button>
            <button class="tab-btn" onclick="filterRows('pending',this)">Pending</button>
            <button class="tab-btn" onclick="filterRows('accepted',this)">Accepted</button>
        </div>
        <div id="statusList">`;

        rows.forEach(r => {
            const statusClass = r.accepted == 1
                ? 'pill-accepted'
                : (r.is_read == 1 ? 'pill-read' : 'pill-unread');
            const statusLabel = r.accepted == 1
                ? '<i class="fas fa-check-circle"></i> Accepted'
                : (r.is_read == 1 ? '<i class="fas fa-eye"></i> Read' : '<i class="fas fa-clock"></i> Unread');
            const dataFilter  = r.accepted == 1 ? 'accepted' : 'pending';

            html += `<div class="status-row" data-filter="${dataFilter}">
                <div>
                    <div class="status-name">${r.fullname || r.faculty_id}</div>
                    <div class="status-id">${r.faculty_id}</div>
                </div>
                <span class="${statusClass}">${statusLabel}</span>
            </div>`;
        });
        html += `</div>`;
        document.getElementById('modalBody').innerHTML = html;
    }

    function filterRows(filter, btn) {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        document.querySelectorAll('#statusList .status-row').forEach(row => {
            if(filter === 'all' || row.dataset.filter === filter) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    }

    function closeModal() {
        document.getElementById('pendingModal').classList.remove('open');
    }
    document.getElementById('pendingModal').addEventListener('click', function(e) {
        if(e.target === this) closeModal();
    });

    // Auto-dismiss alerts
    setTimeout(() => {
        document.querySelectorAll('.session-alert').forEach(alert => {
            alert.style.opacity = '0';
            alert.style.transform = 'translateX(400px)';
            setTimeout(() => alert.remove(), 300);
        });
    }, 5000);
    </script>
</body>
</html>
<?php $conn->close(); ?>