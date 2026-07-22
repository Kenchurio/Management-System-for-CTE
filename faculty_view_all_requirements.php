<?php
require_once 'session_config.php';
include("database.php");

// Check if the user is logged in
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Fetch user info including role AND faculty_id
$stmt = $conn->prepare("SELECT firstname, lastname, role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname = $row['firstname'];
    $lastname = $row['lastname'];
    $user_role = $row['role'];
    $faculty_id = $row['faculty_id'];
} else {
    // User not found in DB — force logout
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}

// Filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Secretary should not access this page - they use manage_deadlines.php
if($user_role === 'secretary') {
    header("Location: manage_deadlines.php");
    exit;
}

// ADMIN VIEW
if($user_role === 'admin') {
    $faculty_count_query = "SELECT COUNT(*) as total_faculty FROM users WHERE role = 'faculty'";
    $faculty_count_result = mysqli_query($conn, $faculty_count_query);
    $faculty_count_row = mysqli_fetch_assoc($faculty_count_result);
    $total_faculty = (int)$faculty_count_row['total_faculty'];

    $requirements_query = "
        SELECT 
            rd.id,
            rd.requirement_name,
            rd.description,
            rd.deadline_date,
            rd.status,
            rd.started_at,
            rd.completed_at,
            COUNT(CASE WHEN fs.status = 'approved' THEN 1 END) as approved_count,
            COUNT(fs.id) as submitted_count
        FROM requirements_deadlines rd
        LEFT JOIN faculty_submissions fs ON rd.id = fs.requirement_id 
            AND fs.submission_type = 'requirement'
        WHERE 1=1
    ";

    if($status_filter) {
        if($status_filter == 'overdue') {
            $requirements_query .= " AND rd.deadline_date < CURDATE() AND rd.status != 'completed'";
        } else {
            $requirements_query .= " AND rd.status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
        }
    }

    $requirements_query .= " GROUP BY rd.id ORDER BY (rd.deadline_date < CURDATE() AND rd.status != 'completed') DESC, (rd.status = 'rejected') DESC, rd.deadline_date ASC";
    $requirements_result = mysqli_query($conn, $requirements_query);
}
// FACULTY VIEW
else {
    // Fetch active semester FIRST so we can use it in the query
    $active_setting_row = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_semester'")->fetch_assoc();
    $active_year     = '';
    $active_semester = '';
    if ($active_setting_row) {
        $dec = json_decode($active_setting_row['setting_value'], true);
        $active_year     = $dec['academic_year'] ?? '';
        $active_semester = $dec['semester']      ?? '';
    }

    $requirements_query = "
        SELECT 
            rd.id,
            rd.requirement_name,
            rd.description,
            rd.deadline_date,
            rd.status as requirement_status,
            fs.id as submission_id,
            fs.status as my_status,
            fs.submission_date as submitted_at,
            fs.admin_feedback as feedback,
            fs.file_path,
            COALESCE(rl.is_per_course, 0) as is_per_course
        FROM requirements_deadlines rd
        LEFT JOIN requirement_library rl ON rd.requirement_library_id = rl.id
        LEFT JOIN faculty_submissions fs ON rd.id = fs.requirement_id 
            AND fs.faculty_id = ? 
            AND fs.submission_type = 'requirement'
        WHERE 1=1
    ";

    $params = [$faculty_id];
    $types = "s";

    // Filter by active semester/academic year if available
    if ($active_year && $active_semester) {
        $requirements_query .= " AND rd.academic_year = ? AND rd.semester = ?";
        $params[] = $active_year;
        $params[] = $active_semester;
        $types .= "ss";
    }

    if($status_filter) {
        if($status_filter == 'overdue') {
            $requirements_query .= " AND rd.deadline_date < CURDATE() AND (fs.status IS NULL OR fs.status != 'approved')";
        } elseif($status_filter == 'submitted') {
            $requirements_query .= " AND fs.id IS NOT NULL";
        } elseif($status_filter == 'not_submitted') {
            $requirements_query .= " AND fs.id IS NULL";
        } elseif($status_filter == 'approved') {
            $requirements_query .= " AND fs.status = 'approved'";
        } elseif($status_filter == 'pending_review') {
            $requirements_query .= " AND fs.status = 'submitted'";
        }
    }

    $requirements_query .= " ORDER BY (rd.deadline_date < CURDATE() AND (fs.status IS NULL OR fs.status != 'approved')) DESC, (fs.status = 'rejected') DESC, rd.deadline_date ASC";

    $stmt = $conn->prepare($requirements_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $requirements_result = $stmt->get_result();

    // Count statistics for faculty — also scoped to active semester
    $stats_query = "
        SELECT 
            COUNT(DISTINCT rd.id) as total_requirements,
            COUNT(DISTINCT CASE WHEN fs.status = 'approved' THEN rd.id END) as completed,
            COUNT(DISTINCT CASE WHEN fs.id IS NOT NULL AND fs.status = 'submitted' THEN rd.id END) as pending_review,
            COUNT(DISTINCT CASE WHEN rd.deadline_date < CURDATE() AND (fs.id IS NULL OR fs.status != 'approved') THEN rd.id END) as overdue
        FROM requirements_deadlines rd
        LEFT JOIN faculty_submissions fs ON rd.id = fs.requirement_id 
            AND fs.faculty_id = ? 
            AND fs.submission_type = 'requirement'
        WHERE 1=1
    ";
    $stats_params = [$faculty_id];
    $stats_types = "s";
    if ($active_year && $active_semester) {
        $stats_query .= " AND rd.academic_year = ? AND rd.semester = ?";
        $stats_params[] = $active_year;
        $stats_params[] = $active_semester;
        $stats_types .= "ss";
    }
    $stats_stmt = $conn->prepare($stats_query);
    $stats_stmt->bind_param($stats_types, ...$stats_params);
    $stats_stmt->execute();
    $stats = $stats_stmt->get_result()->fetch_assoc();

    // Fetch this faculty's course count for the active semester
    $faculty_course_count = 1; // default to 1 if no load record found
    if ($active_year && $active_semester && $faculty_id) {
        $load_stmt = $conn->prepare("SELECT course_count FROM faculty_loads WHERE faculty_id = ? AND academic_year = ? AND semester = ? LIMIT 1");
        $load_stmt->bind_param("sss", $faculty_id, $active_year, $active_semester);
        $load_stmt->execute();
        $load_row = $load_stmt->get_result()->fetch_assoc();
        $load_stmt->close();
        if ($load_row) {
            $faculty_course_count = max(1, (int)$load_row['course_count']);
        }
    }

    // Fetch ALL per-course submissions for this faculty (keyed by requirement_id → course_number)
    $my_submissions = []; // $my_submissions[$req_id][$course_num] = row
    $ms_stmt = $conn->prepare("SELECT requirement_id, course_number, id, status, submission_date, admin_feedback, file_path FROM faculty_submissions WHERE faculty_id = ? AND submission_type = 'requirement'");
    $ms_stmt->bind_param("s", $faculty_id);
    $ms_stmt->execute();
    $ms_rows = $ms_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $ms_stmt->close();
    foreach ($ms_rows as $ms_row) {
        $cnum = $ms_row['course_number'] ?? 1;
        $my_submissions[$ms_row['requirement_id']][$cnum] = $ms_row;
    }

    // Fetch SA3 manual rating + notes for this faculty
    $sa3_rating = null;
    if ($active_year && $active_semester && $faculty_id) {
        $sa3_stmt = $conn->prepare("SELECT score, notes, updated_at FROM manual_ratings WHERE faculty_id = ? AND category = 'SA3_actual_teaching' AND academic_year = ? AND semester = ?");
        $sa3_stmt->bind_param("sss", $faculty_id, $active_year, $active_semester);
        $sa3_stmt->execute();
        $sa3_rating = $sa3_stmt->get_result()->fetch_assoc();
        $sa3_stmt->close();
    }

    // Fetch SA5 flag attendance for this faculty (summary + per-event remarks)
    $sa5_flag = null;
    if ($active_year && $active_semester && $faculty_id) {
        // Summary
        $fl_stmt = $conn->prepare("
            SELECT COUNT(a.id) as total_events, SUM(a.status = 'present') as present_count
            FROM flag_raising_attendance a
            JOIN flag_raising_events e ON a.event_id = e.id
            WHERE a.faculty_id = ? AND e.academic_year = ? AND e.semester = ?
        ");
        $fl_stmt->bind_param("sss", $faculty_id, $active_year, $active_semester);
        $fl_stmt->execute();
        $fl_row = $fl_stmt->get_result()->fetch_assoc();
        $fl_stmt->close();
        if ($fl_row && (int)$fl_row['total_events'] > 0) {
            $sa5_flag = [
                'total'   => (int)$fl_row['total_events'],
                'present' => (int)$fl_row['present_count'],
                'pct'     => round(((int)$fl_row['present_count'] / (int)$fl_row['total_events']) * 100),
                'events'  => [],
            ];
        }
        // Per-event details with remarks
        if ($sa5_flag) {
            $ev_stmt = $conn->prepare("
                SELECT e.event_date, a.status, a.remarks
                FROM flag_raising_attendance a
                JOIN flag_raising_events e ON a.event_id = e.id
                WHERE a.faculty_id = ? AND e.academic_year = ? AND e.semester = ?
                ORDER BY e.event_date ASC
            ");
            $ev_stmt->bind_param("sss", $faculty_id, $active_year, $active_semester);
            $ev_stmt->execute();
            $ev_rows = $ev_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $ev_stmt->close();
            $sa5_flag['events'] = $ev_rows;
        }
    }
}

// ========================================
// FETCH NOTIFICATIONS (FACULTY) - must be before HTML output
// ========================================
$unread_notifications = 0;
$recent_notifications = [];

if($user_role === 'faculty') {
    $unread_stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE faculty_id = ? AND is_read = 0");
    $unread_stmt->bind_param("s", $faculty_id);
    $unread_stmt->execute();
    if($unread_row = $unread_stmt->get_result()->fetch_assoc()) {
        $unread_notifications = $unread_row['count'];
    }
    $unread_stmt->close();

    $recent_notif_stmt = $conn->prepare("SELECT n.*, t.title as task_title FROM notifications n LEFT JOIN tasks t ON n.task_id = t.id WHERE n.faculty_id = ? ORDER BY n.created_at DESC LIMIT 5");
    $recent_notif_stmt->bind_param("s", $faculty_id);
    $recent_notif_stmt->execute();
    $recent_notif_result = $recent_notif_stmt->get_result();
    while($notif = $recent_notif_result->fetch_assoc()) {
        $recent_notifications[] = $notif;
    }
    $recent_notif_stmt->close();
}

function timeAgo($datetime) {
    date_default_timezone_set('Asia/Manila');
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return "Just now";
    if ($diff < 3600) { $m = floor($diff/60); return "$m minute".($m>1?"s":"")." ago"; }
    if ($diff < 86400) { $h = floor($diff/3600); return "$h hour".($h>1?"s":"")." ago"; }
    if ($diff < 172800) return "Yesterday";
    return date('M d, Y g:i A', strtotime($datetime));
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png"  sizes="192x192" href="assets/images/android-chrome-192x192.png">
    <link rel="icon" type="image/png"  sizes="512x512" href="assets/images/android-chrome-512x512.png">
    <link rel="icon" type="image/png" href="assets/images/favicon-32x32.png" sizes="32x32">
    <link rel="icon" type="image/png" href="assets/images/favicon-16x16.png" sizes="16x16">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
    <link rel="stylesheet" href="dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>NotiFi - <?php echo ($user_role === 'admin') ? 'List of Requirements' : 'My Requirements'; ?></title>
    <style>

        /* ── Pagination & Meta Bar ── */
        .requirements-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .requirements-meta-label {
            font-size: 13px;
            color: #64748b;
            font-weight: 500;
        }
        .requirements-meta-label strong { color: #0f172a; }
        .per-page-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .per-page-label {
            font-size: 13px;
            color: #64748b;
            font-weight: 500;
        }
        .per-page-select {
            padding: 8px 14px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            background: #f8fafc;
            cursor: pointer;
            transition: all 0.2s;
            font-family: inherit;
        }
        .per-page-select:focus {
            outline: none;
            border-color: #3b82f6;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(59,130,246,0.1);
        }
        .pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 32px;
            padding: 18px 24px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
            border: 1px solid #f1f5f9;
            flex-wrap: wrap;
            gap: 12px;
        }
        .pagination-info {
            font-size: 13px;
            color: #64748b;
            font-weight: 500;
        }
        .pagination-info strong { color: #0f172a; }
        .pagination-controls {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .page-btn {
            width: 36px;
            height: 36px;
            border: 1px solid #e2e8f0;
            background: #fff;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            font-family: inherit;
        }
        .page-btn:hover { border-color: #3b82f6; color: #3b82f6; background: #eff6ff; }
        .page-btn.active { background: #3b82f6; border-color: #3b82f6; color: #fff; box-shadow: 0 2px 8px rgba(59,130,246,0.35); }
        .page-btn.disabled { opacity: 0.35; cursor: not-allowed; pointer-events: none; }
        .page-btn svg { width: 14px; height: 14px; }

        /* Stats Overview - Faculty Only */
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 32px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            border-left: 4px solid;
        }

        .stat-card.total { border-left-color: #3b82f6; }
        .stat-card.completed { border-left-color: #22c55e; }
        .stat-card.pending { border-left-color: #f59e0b; }
        .stat-card.overdue { border-left-color: #ef4444; }

        .stat-card-label {
            font-size: 13px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .stat-card-value {
            font-size: 32px;
            font-weight: 700;
            color: #0f172a;
        }

        .requirements-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 24px;
            margin-top: 24px;
        }

        .requirement-card-modern {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .requirement-card-modern:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.12);
            border-color: #3b82f6;
        }

        .requirement-top {
            display: flex;
            align-items: start;
            gap: 16px;
        }

        .requirement-icon {
            width: 56px;
            height: 56px;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }

        .requirement-icon svg {
            width: 28px;
            height: 28px;
            color: white;
        }

        .requirement-header-content {
            flex: 1;
            min-width: 0;
        }

        .requirement-header-content h3 {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 6px;
            line-height: 1.3;
        }

        .requirement-description {
            font-size: 13px;
            color: #64748b;
            line-height: 1.5;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .requirement-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 12px;
        }

        .stat-box {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .stat-box-label {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-box-value {
            font-size: 15px;
            font-weight: 600;
            color: #0f172a;
        }

        .stat-box-value.danger { color: #dc2626; }
        .stat-box-value.success { color: #16a34a; }
        .stat-box-value.warning { color: #f59e0b; }

        .requirement-info {
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 12px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .info-label {
            font-size: 13px;
            color: #64748b;
            font-weight: 600;
        }

        .info-value {
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
        }

        .info-value.danger { color: #dc2626; }
        .info-value.success { color: #16a34a; }
        .info-value.warning { color: #f59e0b; }

        .requirement-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
        }

        .status-badge-modern {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-pending { background: rgba(245, 158, 11, 0.15); color: #d97706; }
        .status-progress { background: rgba(59, 130, 246, 0.15); color: #2563eb; }
        .status-completed { background: rgba(34, 197, 94, 0.15); color: #16a34a; }
        .status-overdue { background: rgba(239, 68, 68, 0.15); color: #dc2626; }
        .status-not-submitted { background: rgba(148, 163, 184, 0.15); color: #64748b; }
        .status-submitted { background: rgba(59, 130, 246, 0.15); color: #2563eb; }
        .status-approved { background: rgba(34, 197, 94, 0.15); color: #16a34a; }
        .status-rejected { background: rgba(239, 68, 68, 0.15); color: #dc2626; }

        .btn-view-modern {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            background: #3b82f6;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-view-modern:hover {
            background: #2563eb;
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }

        .btn-view-modern svg { width: 16px; height: 16px; }

        .requirement-actions {
            display: flex;
            gap: 12px;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
        }

        .btn-action {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .btn-submit { background: #3b82f6; color: white; }
        .btn-submit:hover { background: #2563eb; transform: scale(1.05); box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4); }
        .btn-view { background: #f1f5f9; color: #475569; }
        .btn-view:hover { background: #e2e8f0; }
        .btn-resubmit { background: #f59e0b; color: white; }
        .btn-resubmit:hover { background: #d97706; transform: scale(1.05); }
        .btn-action svg { width: 16px; height: 16px; }

        .feedback-box {
            margin-top: 12px;
            padding: 12px;
            background: #fef2f2;
            border-left: 3px solid #ef4444;
            border-radius: 6px;
        }

        .feedback-label {
            font-size: 11px;
            font-weight: 700;
            color: #dc2626;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }

        .feedback-text {
            font-size: 13px;
            color: #991b1b;
            line-height: 1.5;
        }

        .requirements-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .requirements-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .requirements-title h2 {
            font-size: 24px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .requirements-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 12px;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
        }

        .search-bar-requirements {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 16px;
            min-width: 320px;
            position: relative;
            transition: all 0.3s ease;
        }

        .search-bar-requirements:focus-within {
            background: #fff;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .search-bar-requirements .search-icon {
            color: #94a3b8;
            flex-shrink: 0;
            transition: color 0.3s ease;
        }

        .search-bar-requirements:focus-within .search-icon { color: #3b82f6; }

        .search-input-requirements {
            border: none;
            background: transparent;
            outline: none;
            font-size: 14px;
            color: #1e293b;
            width: 100%;
            padding-right: 36px;
        }

        .search-input-requirements::placeholder { color: #94a3b8; }
        .search-input-requirements::-webkit-search-cancel-button { display: none; }
        .search-input-requirements::-ms-clear { display: none; }

        .clear-search-requirements {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            padding: 4px;
            display: none;
            align-items: center;
            justify-content: center;
            border-radius: 4px;
            transition: all 0.2s ease;
        }

        .clear-search-requirements:hover { color: #ef4444; background: #fee2e2; }
        .clear-search-requirements.visible { display: flex; }

        .empty-state-modern {
            text-align: center;
            padding: 100px 20px;
            color: #94a3b8;
        }

        .empty-state-modern svg { margin: 0 auto 24px; opacity: 0.4; }
        .empty-state-modern h3 { font-size: 20px; font-weight: 600; color: #475569; margin-bottom: 8px; }
        .empty-state-modern p { font-size: 15px; color: #94a3b8; }

        @media (max-width: 768px) {
            .requirements-grid { grid-template-columns: 1fr; }
            .requirements-header { flex-direction: column; align-items: stretch; gap: 16px; }
            .search-bar-requirements { min-width: 100%; }
            .stats-overview { grid-template-columns: 1fr; }
        }

        /* ── Notification Bell & Dropdown ── */
        .notification-bell-container { position: relative; }

        .notification-bell {
            position: relative;
            width: 40px;
            height: 40px;
            background: #e4e6eb;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.2s ease;
            border: none;
        }

        .notification-bell:hover { background: #d8dadf; }
        .notification-bell.active { background: #e7f3ff; }
        .notification-bell i { font-size: 20px; color: #050505; }
        .notification-bell.active i { color: #1877f2; }

        .notification-count {
            position: absolute;
            top: -4px;
            right: -4px;
            background: #f02849;
            color: white;
            border-radius: 10px;
            padding: 2px 6px;
            font-size: 11px;
            font-weight: 600;
            min-width: 18px;
            text-align: center;
            border: 2px solid white;
        }

        .notification-dropdown {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 360px;
            max-height: 480px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.15);
            display: none;
            flex-direction: column;
            z-index: 1000;
            overflow: hidden;
        }

        .notification-dropdown.show {
            display: flex;
            animation: slideDown 0.2s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dropdown-header { padding: 16px 16px 8px; border-bottom: 1px solid #e4e6eb; }

        .dropdown-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .dropdown-title h2 { font-size: 24px; font-weight: 700; color: #050505; }

        .mark-all-read {
            background: none;
            border: none;
            color: #1877f2;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 4px;
            transition: background 0.2s ease;
        }

        .mark-all-read:hover { background: #e7f3ff; }

        .dropdown-tabs { display: flex; gap: 8px; margin-top: 12px; }

        .tab-btn {
            flex: 1;
            padding: 8px 12px;
            background: none;
            border: none;
            border-radius: 6px;
            font-size: 15px;
            font-weight: 600;
            color: #65676b;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .tab-btn:hover { background: #f0f2f5; }
        .tab-btn.active { background: #e7f3ff; color: #1877f2; }

        .notifications-list {
            flex: 1;
            overflow-y: auto;
            max-height: 400px;
        }

        .notifications-list::-webkit-scrollbar { width: 8px; }
        .notifications-list::-webkit-scrollbar-track { background: #f0f2f5; }
        .notifications-list::-webkit-scrollbar-thumb { background: #bcc0c4; border-radius: 4px; }

        .notification-item {
            display: flex;
            gap: 12px;
            padding: 12px 16px;
            cursor: pointer;
            transition: background 0.2s ease;
            border-left: 3px solid transparent;
            text-decoration: none;
            color: inherit;
        }

        .notification-item:hover { background: #f0f2f5; }
        .notification-item.unread { background: #e7f3ff; border-left-color: #1877f2; }
        .notification-item.unread:hover { background: #d8ebff; }

        .notification-avatar {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 18px;
            flex-shrink: 0;
            position: relative;
        }

        .notification-icon {
            position: absolute;
            bottom: -2px;
            right: -2px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
        }

        .notification-icon.task { background: #1877f2; color: white; }
        .notification-icon.deadline { background: #f02849; color: white; }

        .notification-content { flex: 1; min-width: 0; }

        .notification-text {
            font-size: 14px;
            line-height: 1.4;
            color: #050505;
            margin-bottom: 4px;
        }

        .notification-text strong { font-weight: 600; }

        .notification-time {
            font-size: 13px;
            color: #65676b;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .unread-dot {
            width: 8px;
            height: 8px;
            background: #1877f2;
            border-radius: 50%;
            margin-left: 8px;
        }

        .dropdown-footer { padding: 12px 16px; border-top: 1px solid #e4e6eb; text-align: center; }

        .see-all-link {
            display: inline-block;
            padding: 8px 16px;
            color: #1877f2;
            text-decoration: none;
            font-size: 15px;
            font-weight: 600;
            border-radius: 6px;
            transition: background 0.2s ease;
        }

        .see-all-link:hover { background: #e7f3ff; }

        .empty-state { padding: 48px 24px; text-align: center; color: #65676b; }
        .empty-state i { font-size: 48px; color: #bcc0c4; margin-bottom: 12px; }

        .notification-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: transparent;
            display: none;
            z-index: 999;
        }

        .notification-overlay.show { display: block; }

        /* SA3 Feedback Card */
        .sa3-feedback-card {
            background: #fff;
            border: 1.5px solid #fde68a;
            border-radius: 14px;
            margin: 0 0 1.5rem 0;
            overflow: hidden;
            box-shadow: 0 2px 12px rgba(245,158,11,.08);
        }
        .sa3-feedback-header {
            display: flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, #fffbeb, #fef3c7);
            padding: 12px 20px;
            font-size: 14px;
            font-weight: 700;
            color: #92400e;
            border-bottom: 1px solid #fde68a;
        }
        .sa3-semester-badge {
            margin-left: auto;
            background: #f59e0b;
            color: #fff;
            font-size: 11px;
            font-weight: 600;
            padding: 2px 10px;
            border-radius: 20px;
        }
        .sa3-feedback-body {
            padding: 18px 20px;
        }
        .sa3-score-display {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
        }
        .sa3-score-number {
            font-size: 36px;
            font-weight: 800;
            color: #f59e0b;
            line-height: 1;
        }
        .sa3-score-max {
            font-size: 16px;
            color: #94a3b8;
            font-weight: 600;
            margin-right: 4px;
        }
        .sa3-stars { display: flex; gap: 2px; }
        .sa3-notes-display {
            background: #f8fafc;
            border-left: 3px solid #f59e0b;
            border-radius: 0 8px 8px 0;
            padding: 12px 14px;
            margin-bottom: 10px;
        }
        .sa3-notes-label {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: .5px;
            margin-bottom: 6px;
        }
        .sa3-notes-text {
            font-size: 14px;
            color: #334155;
            line-height: 1.6;
            margin: 0;
        }
        .sa3-no-notes {
            font-size: 13px;
            color: #94a3b8;
            font-style: italic;
            margin: 0 0 10px;
        }
        .sa3-feedback-meta {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 8px;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php $nav_active = ($user_role === 'faculty') ? 'my-requirements' : 'requirements-list'; include 'nav_sidebar.php'; ?>

        <header class="welcome-header">
            <div class="header-content">
                <div class="welcome-text">
                    <h1><?php echo ($user_role === 'admin') ? 'Requirements Management' : 'My Requirements'; ?></h1>
                    <span class="welcome-subtitle"><?php echo ($user_role === 'admin') ? 'Track and manage all department requirements and deadlines' : 'View and manage your assigned requirements'; ?></span>
                </div>
                <?php if($user_role === 'faculty'): ?>
                <div class="notification-bell-container">
                    <button class="notification-bell <?php echo $unread_notifications > 0 ? 'active' : ''; ?>" id="notificationBell">
                        <i class="fas fa-bell"></i>
                        <?php if($unread_notifications > 0): ?>
                            <span class="notification-count" id="notificationCount"><?php echo $unread_notifications; ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="notification-dropdown" id="notificationDropdown">
                        <div class="dropdown-header">
                            <div class="dropdown-title">
                                <h2>Notifications</h2>
                                <button class="mark-all-read" id="markAllRead">Mark all read</button>
                            </div>
                            <div class="dropdown-tabs">
                                <button class="tab-btn active" data-tab="all">All</button>
                                <button class="tab-btn" data-tab="unread">Unread</button>
                            </div>
                        </div>
                        <div class="notifications-list" id="notificationsList">
                            <?php if(!empty($recent_notifications)): ?>
                                <?php foreach($recent_notifications as $notif): ?>
                                <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>">
                                    <div class="notification-avatar">
                                        <?php echo strtoupper(substr($firstname,0,1).substr($lastname,0,1)); ?>
                                        <div class="notification-icon task"><i class="fas fa-bell" style="font-size:9px;"></i></div>
                                    </div>
                                    <div class="notification-content">
                                        <div class="notification-text"><?php echo htmlspecialchars($notif['message']); ?></div>
                                        <div class="notification-time">
                                            <i class="far fa-clock"></i>
                                            <?php echo timeAgo($notif['created_at']); ?>
                                            <?php if(!$notif['is_read']): ?><span class="unread-dot"></span><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-state">
                                    <i class="fas fa-bell-slash"></i>
                                    <h3>No notifications</h3>
                                    <p>You're all caught up!</p>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="dropdown-footer">
                            <a href="faculty_notifications.php" class="see-all-link">See all notifications</a>
                        </div>
                    </div>
                </div>
                <div class="notification-overlay" id="notificationOverlay"></div>
                <?php endif; ?>
            </div>
        </header>

        <main class="main-content">
            <?php if($user_role === 'faculty'): ?>
            <div class="stats-overview">
                <div class="stat-card total">
                    <div class="stat-card-label">Total Requirements</div>
                    <div class="stat-card-value"><?php echo $stats['total_requirements']; ?></div>
                </div>
                <div class="stat-card completed">
                    <div class="stat-card-label">Completed</div>
                    <div class="stat-card-value"><?php echo $stats['completed']; ?></div>
                </div>
                <div class="stat-card pending">
                    <div class="stat-card-label">Pending Review</div>
                    <div class="stat-card-value"><?php echo $stats['pending_review']; ?></div>
                </div>
                <div class="stat-card overdue">
                    <div class="stat-card-label">Overdue</div>
                    <div class="stat-card-value"><?php echo $stats['overdue']; ?></div>
                </div>
            </div>
            <?php endif; ?>

            <?php if($user_role === 'faculty' && !empty($sa3_rating)): ?>
            <div class="sa3-feedback-card">
                <div class="sa3-feedback-header">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                    <span>SA3 — Actual Teaching Evaluation</span>
                    <span class="sa3-semester-badge"><?php echo htmlspecialchars($active_semester . ' Sem, ' . $active_year); ?></span>
                </div>
                <div class="sa3-feedback-body">
                    <div class="sa3-score-display">
                        <span class="sa3-score-number"><?php echo number_format((float)$sa3_rating['score'], 1); ?></span>
                        <span class="sa3-score-max">/ 5.0</span>
                        <div class="sa3-stars">
                            <?php
                            $score = (float)$sa3_rating['score'];
                            for ($i = 1; $i <= 5; $i++) {
                                $filled = $score >= $i ? '#f59e0b' : ($score >= $i - 0.5 ? 'url(#half)' : '#e2e8f0');
                                echo '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="' . ($score >= $i ? '#f59e0b' : '#e2e8f0') . '" stroke="' . ($score >= $i ? '#f59e0b' : '#d1d5db') . '" stroke-width="1.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';
                            }
                            ?>
                        </div>
                    </div>
                    <?php if (!empty($sa3_rating['notes'])): ?>
                    <div class="sa3-notes-display">
                        <div class="sa3-notes-label">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            Evaluator's Remarks
                        </div>
                        <p class="sa3-notes-text"><?php echo nl2br(htmlspecialchars($sa3_rating['notes'])); ?></p>
                    </div>
                    <?php else: ?>
                    <p class="sa3-no-notes">No remarks provided.</p>
                    <?php endif; ?>
                    <div class="sa3-feedback-meta">Rated on <?php echo date('F d, Y', strtotime($sa3_rating['updated_at'])); ?></div>
                </div>
            </div>
            <?php endif; ?>

            <?php if($user_role === 'faculty' && !empty($sa5_flag)): ?>
            <div class="sa3-feedback-card" style="border-left-color:#ec4899;">
                <div class="sa3-feedback-header" style="background:linear-gradient(135deg,#fdf2f8,#fce7f3);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#ec4899" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
                    <span style="color:#be185d;">SA5 — Flag Raising Attendance</span>
                    <span class="sa3-semester-badge"><?php echo htmlspecialchars($active_semester . ' Sem, ' . $active_year); ?></span>
                </div>
                <div class="sa3-feedback-body">
                    <div class="sa3-score-display">
                        <span class="sa3-score-number" style="color:#ec4899;"><?php echo $sa5_flag['present']; ?></span>
                        <span class="sa3-score-max">/ <?php echo $sa5_flag['total']; ?> events</span>
                        <span style="font-size:13px;color:#6b7280;margin-left:8px;">(<?php echo $sa5_flag['pct']; ?>% attendance)</span>
                    </div>
                    <div class="sa3-feedback-meta" style="margin-top:4px;margin-bottom:12px;">
                        <?php
                        $pct = $sa5_flag['pct'];
                        if ($pct >= 91)     echo '★ Outstanding attendance';
                        elseif ($pct >= 81) echo '★ Very Satisfactory attendance';
                        elseif ($pct >= 71) echo '✓ Satisfactory attendance';
                        elseif ($pct >= 51) echo '△ Needs Improvement';
                        else                echo '✗ Poor attendance';
                        ?>
                    </div>
                    <?php if (!empty($sa5_flag['events'])): ?>
                    <div style="border-top:1px solid #fce7f3;padding-top:12px;">
                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#be185d;margin-bottom:8px;">Event Details</div>
                        <table style="width:100%;border-collapse:collapse;font-size:12px;">
                            <thead>
                                <tr style="color:#9ca3af;">
                                    <th style="text-align:left;padding:4px 8px;font-weight:600;">Date</th>
                                    <th style="text-align:center;padding:4px 8px;font-weight:600;">Status</th>
                                    <th style="text-align:left;padding:4px 8px;font-weight:600;">Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($sa5_flag['events'] as $ev): ?>
                                <tr style="border-top:1px solid #fdf2f8;">
                                    <td style="padding:5px 8px;color:#374151;"><?php echo date('M j, Y', strtotime($ev['event_date'])); ?></td>
                                    <td style="padding:5px 8px;text-align:center;">
                                        <?php if ($ev['status'] === 'present'): ?>
                                            <span style="background:#d1fae5;color:#065f46;padding:2px 8px;border-radius:20px;font-weight:700;font-size:11px;">Present</span>
                                        <?php else: ?>
                                            <span style="background:#fee2e2;color:#991b1b;padding:2px 8px;border-radius:20px;font-weight:700;font-size:11px;">Absent</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding:5px 8px;color:#6b7280;font-style:<?php echo empty($ev['remarks']) ? 'italic' : 'normal'; ?>;">
                                        <?php echo empty($ev['remarks']) ? '—' : htmlspecialchars($ev['remarks']); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <section class="requirements-section">
                <div class="requirements-header">
                    <div class="requirements-title">
                        <h2><?php echo ($user_role === 'admin') ? 'All Requirements' : 'Requirements'; ?></h2>
                        <span class="requirements-count"><?php echo mysqli_num_rows($requirements_result); ?></span>
                    </div>
                    <div class="search-bar-requirements">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="search-icon">
                            <circle cx="11" cy="11" r="8"/>
                            <path d="m21 21-4.35-4.35"/>
                        </svg>
                        <input class="search-input-requirements" type="search" placeholder="Search requirements...">
                        <button class="clear-search-requirements" type="button" aria-label="Clear search">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"/>
                                <line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <?php if(mysqli_num_rows($requirements_result) > 0) { ?>
                <div class="requirements-grid">
                    <?php 
                    if($user_role === 'admin') {
                        while($requirement = mysqli_fetch_assoc($requirements_result)) { 
                            $deadline = new DateTime($requirement['deadline_date']);
                            $today = new DateTime();

                            // Determine status:
                            // Completed  = all faculty approved
                            // In Progress = at least one faculty submitted (pending review OR approved)
                            // Pending    = nobody has submitted yet
                            $approved_count  = (int)$requirement['approved_count'];
                            $submitted_count = (int)$requirement['submitted_count'];

                            if ($approved_count >= $total_faculty && $total_faculty > 0) {
                                $status = 'completed';
                            } elseif ($submitted_count > 0) {
                                $status = 'in-progress';
                            } else {
                                $status = 'pending';
                            }

                            $is_overdue = ($deadline < $today && $status != 'completed');
                            $statusClass = '';
                            switch($status) {
                                case 'in-progress': $statusClass = 'status-progress'; break;
                                case 'completed': $statusClass = 'status-completed'; break;
                                case 'pending': $statusClass = 'status-pending'; break;
                            }
                            if($is_overdue) { $statusClass = 'status-overdue'; }
                    ?>
                    <div class="requirement-card-modern">
                        <div class="requirement-top">
                            <div class="requirement-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                    <line x1="16" y1="13" x2="8" y2="13"/>
                                    <line x1="16" y1="17" x2="8" y2="17"/>
                                </svg>
                            </div>
                            <div class="requirement-header-content">
                                <h3><?php echo htmlspecialchars($requirement['requirement_name']); ?></h3>
                                <?php if($requirement['description']) { ?>
                                <p class="requirement-description"><?php echo htmlspecialchars($requirement['description']); ?></p>
                                <?php } ?>
                            </div>
                        </div>
                        <div class="requirement-stats">
                            <div class="stat-box">
                                <span class="stat-box-label">Deadline</span>
                                <span class="stat-box-value <?php echo $is_overdue ? 'danger' : 'success'; ?>">
                                    <?php echo date('M d, Y', strtotime($requirement['deadline_date'])); ?>
                                </span>
                            </div>
                            <div class="stat-box">
                                <span class="stat-box-label">Submissions</span>
                                <span class="stat-box-value <?php echo ($approved_count >= $total_faculty) ? 'success' : (($approved_count > 0) ? 'warning' : ''); ?>">
                                    <?php echo $approved_count; ?> / <?php echo $total_faculty; ?> Approved
                                </span>
                            </div>
                        </div>
                        <div class="requirement-footer">
                            <span class="status-badge-modern <?php echo $statusClass; ?>">
                                <?php echo $is_overdue ? '● Overdue' : '● ' . ucfirst(str_replace('-', ' ', $status)); ?>
                            </span>
                            <a href="view_requirement.php?id=<?php echo $requirement['id']; ?>" class="btn-view-modern">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                                View
                            </a>
                        </div>
                    </div>
                    <?php 
                        }
                    } else {
                        while($requirement = $requirements_result->fetch_assoc()) { 
                            $deadline = new DateTime($requirement['deadline_date']);
                            $today = new DateTime();
                            $req_id = $requirement['id'];
                            // is_per_course=1 means one submission per course slot
                            // is_per_course=0 means single submission (show 1 button only)
                            $is_per_course = !empty($requirement['is_per_course']);
                            $effective_course_count = $is_per_course ? $faculty_course_count : 1;

                            // Gather per-course submissions for this requirement
                            $course_subs = $my_submissions[$req_id] ?? [];

                            // Overall card status across all courses
                            $all_approved = ($effective_course_count > 0);
                            $any_rejected = false;
                            $any_pending  = false;
                            $any_missing  = false;
                            for ($cn = 1; $cn <= $effective_course_count; $cn++) {
                                $cs = $course_subs[$cn] ?? null;
                                if (!$cs) { $any_missing = true; $all_approved = false; }
                                elseif ($cs['status'] == 'rejected')  { $any_rejected = true; $all_approved = false; }
                                elseif ($cs['status'] == 'submitted') { $any_pending  = true; $all_approved = false; }
                                elseif ($cs['status'] != 'approved')  { $any_missing  = true; $all_approved = false; }
                            }

                            $is_overdue = ($deadline < $today && !$all_approved);

                            $statusClass = 'status-not-submitted';
                            $statusText  = 'Not Submitted';
                            if ($all_approved)    { $statusClass = 'status-approved';  $statusText = 'Approved'; }
                            elseif ($any_rejected){ $statusClass = 'status-rejected';  $statusText = 'Needs Resubmission'; }
                            elseif ($any_pending) { $statusClass = 'status-submitted'; $statusText = 'Pending Review'; }
                            elseif ($is_overdue)  { $statusClass = 'status-overdue';   $statusText = 'Overdue'; }
                    ?>
                    <div class="requirement-card-modern">
                        <div class="requirement-top">
                            <div class="requirement-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                    <line x1="16" y1="13" x2="8" y2="13"/>
                                    <line x1="16" y1="17" x2="8" y2="17"/>
                                </svg>
                            </div>
                            <div class="requirement-header-content">
                                <h3><?php echo htmlspecialchars($requirement['requirement_name']); ?></h3>
                                <?php if($requirement['description']) { ?>
                                <p class="requirement-description"><?php echo htmlspecialchars($requirement['description']); ?></p>
                                <?php } ?>
                            </div>
                        </div>
                        <div class="requirement-info">
                            <div class="info-row">
                                <span class="info-label">Deadline</span>
                                <span class="info-value <?php echo $is_overdue ? 'danger' : ''; ?>">
                                    <?php echo date('M d, Y', strtotime($requirement['deadline_date'])); ?>
                                </span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Status</span>
                                <span class="status-badge-modern <?php echo $statusClass; ?>">&#9679; <?php echo $statusText; ?></span>
                            </div>
                        </div>

                        <?php
                        // Per-course feedback boxes
                        for ($cn = 1; $cn <= $effective_course_count; $cn++):
                            $cs = $course_subs[$cn] ?? null;
                        ?>
                        <?php if ($cs && $cs['status'] == 'rejected' && !empty($cs['admin_feedback'])): ?>
                        <div class="feedback-box" style="margin-bottom:6px;">
                            <div class="feedback-label">Course <?php echo $cn; ?> &mdash; Feedback from Admin</div>
                            <div class="feedback-text"><?php echo htmlspecialchars($cs['admin_feedback']); ?></div>
                        </div>
                        <?php endif; ?>
                        <?php endfor; ?>

                        <div class="requirement-actions" style="flex-wrap:wrap;gap:8px;">
                            <?php for ($cn = 1; $cn <= $effective_course_count; $cn++):
                                $cs = $course_subs[$cn] ?? null;
                                $cs_status = $cs ? $cs['status'] : null;
                                $label = ($is_per_course && $effective_course_count > 1) ? "Course $cn" : "";
                            ?>
                            <?php if ($cs_status == 'approved'): ?>
                                <a href="view_requirement.php?id=<?php echo $req_id; ?>&amp;course=<?php echo $cn; ?>" class="btn-action btn-view">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <?php echo $label ? "View $label" : "View Details"; ?>
                                </a>
                            <?php elseif ($cs_status == 'rejected'): ?>
                                <a href="submit_requirement.php?id=<?php echo $req_id; ?>&amp;course=<?php echo $cn; ?>" class="btn-action btn-resubmit">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.5 2v6h-6M2.5 22v-6h6M2 11.5a10 10 0 0 1 18.8-4.3M22 12.5a10 10 0 0 1-18.8 4.2"/></svg>
                                    Resubmit<?php echo $label ? " $label" : ""; ?>
                                </a>
                            <?php elseif ($cs_status == 'submitted'): ?>
                                <a href="view_requirement.php?id=<?php echo $req_id; ?>&amp;course=<?php echo $cn; ?>" class="btn-action btn-view">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <?php echo $label ? "View $label" : "View Details"; ?> (Pending)
                                </a>
                            <?php else: ?>
                                <a href="submit_requirement.php?id=<?php echo $req_id; ?>&amp;course=<?php echo $cn; ?>" class="btn-action btn-submit">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                    Submit<?php echo $label ? " $label" : ""; ?>
                                </a>
                            <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <?php 
                        }
                    }
                    ?>
                </div>
                <?php } else { ?>
                <div class="empty-state-modern">
                    <svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    <h3>No Requirements Found</h3>
                    <p>There are currently no requirements matching your filters.</p>
                </div>
                <?php } ?>
            </section>
        </main>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.querySelector('.search-input-requirements');
        const clearButton = document.querySelector('.clear-search-requirements');
        const requirementCards = document.querySelectorAll('.requirement-card-modern');
        
        function toggleClearButton() {
            if (searchInput.value.trim() !== '') {
                clearButton.classList.add('visible');
            } else {
                clearButton.classList.remove('visible');
            }
        }
        
        function clearSearch() {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
            searchInput.focus();
            toggleClearButton();
        }
        
        clearButton.addEventListener('click', clearSearch);
        
        if (searchInput) {
            searchInput.addEventListener('input', function(e) {
                const searchTerm = e.target.value.toLowerCase().trim();
                toggleClearButton();
                let visibleCount = 0;
                requirementCards.forEach(card => {
                    const title = card.querySelector('h3')?.textContent.toLowerCase() || '';
                    const description = card.querySelector('.requirement-description')?.textContent.toLowerCase() || '';
                    const status = card.querySelector('.status-badge-modern')?.textContent.toLowerCase() || '';
                    const deadline = card.querySelector('.stat-box-value, .info-value')?.textContent.toLowerCase() || '';
                    const cardText = `${title} ${description} ${status} ${deadline}`;
                    if (cardText.includes(searchTerm)) {
                        card.style.display = '';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });
                const grid = document.querySelector('.requirements-grid');
                let noResultsMsg = document.querySelector('.no-results-message');
                if (visibleCount === 0 && searchTerm !== '') {
                    if (!noResultsMsg) {
                        noResultsMsg = document.createElement('div');
                        noResultsMsg.className = 'empty-state-modern no-results-message';
                        noResultsMsg.innerHTML = `
                            <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="m21 21-4.35-4.35"/>
                            </svg>
                            <h3>No Requirements Found</h3>
                            <p>No requirements match your search "${searchTerm}"</p>
                        `;
                        grid.parentElement.appendChild(noResultsMsg);
                    } else {
                        noResultsMsg.style.display = '';
                        noResultsMsg.querySelector('p').textContent = `No requirements match your search "${searchTerm}"`;
                    }
                    grid.style.display = 'none';
                } else {
                    if (noResultsMsg) noResultsMsg.style.display = 'none';
                    grid.style.display = 'grid';
                }
            });
            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') clearSearch();
            });
        }
    });
    </script>

    <script>
    (function () {
        const STORAGE_KEY = 'req_view_per_page';
        let perPage     = parseInt(localStorage.getItem(STORAGE_KEY)) || 6;
        let currentPage = 1;
        let allCards    = [];
        let filtered    = [];

        function init() {
            const grid = document.querySelector('.requirements-grid');
            if (!grid) return;
            allCards = Array.from(grid.querySelectorAll('.requirement-card-modern'));
            if (allCards.length === 0) return;
            filtered = [...allCards];

            const meta = document.createElement('div');
            meta.className = 'requirements-meta';
            meta.innerHTML = `
                <span class="requirements-meta-label" id="reqLabel"></span>
                <div class="per-page-wrap">
                    <span class="per-page-label">Show:</span>
                    <select class="per-page-select" id="perPageSelect">
                        <option value="3">3 per page</option>
                        <option value="6">6 per page</option>
                        <option value="9">9 per page</option>
                        <option value="12">12 per page</option>
                        <option value="999">All</option>
                    </select>
                </div>
            `;
            grid.parentNode.insertBefore(meta, grid);

            const pag = document.createElement('div');
            pag.id = 'paginationWrapper';
            pag.className = 'pagination-wrapper';
            pag.style.display = 'none';
            grid.parentNode.insertBefore(pag, grid.nextSibling);

            const sel = document.getElementById('perPageSelect');
            sel.value = String(perPage);
            sel.addEventListener('change', function () {
                perPage = parseInt(this.value);
                localStorage.setItem(STORAGE_KEY, perPage);
                currentPage = 1;
                render();
            });

            const searchInput = document.querySelector('.search-input-requirements');
            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    const term = this.value.toLowerCase().trim();
                    filtered = term === '' ? [...allCards] : allCards.filter(card => {
                        const title  = card.querySelector('h3')?.textContent.toLowerCase() || '';
                        const desc   = card.querySelector('.requirement-description')?.textContent.toLowerCase() || '';
                        const status = card.querySelector('.status-badge-modern')?.textContent.toLowerCase() || '';
                        return `${title} ${desc} ${status}`.includes(term);
                    });
                    currentPage = 1;
                    render();
                });
            }
            render();
        }

        function render() {
            const total      = filtered.length;
            const totalPages = perPage >= 999 ? 1 : Math.ceil(total / perPage);
            currentPage      = Math.max(1, Math.min(currentPage, totalPages || 1));
            const start = perPage >= 999 ? 0 : (currentPage - 1) * perPage;
            const end   = perPage >= 999 ? total : Math.min(start + perPage, total);

            allCards.forEach(c => c.style.display = 'none');
            filtered.forEach((c, i) => { c.style.display = (i >= start && i < end) ? '' : 'none'; });

            const badge = document.querySelector('.requirements-count');
            if (badge) badge.textContent = total;

            const label = document.getElementById('reqLabel');
            if (label) {
                label.innerHTML = total === 0
                    ? 'No requirements found'
                    : `Showing <strong>${start + 1}–${end}</strong> of <strong>${total}</strong> requirements`;
            }

            const pag = document.getElementById('paginationWrapper');
            if (!pag) return;
            if (totalPages <= 1) { pag.style.display = 'none'; return; }
            pag.style.display = 'flex';

            let btns = '';
            btns += `<button class="page-btn ${currentPage === 1 ? 'disabled' : ''}" onclick="reqGoPage(${currentPage - 1})">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
            </button>`;
            getPageRange(currentPage, totalPages).forEach(p => {
                btns += p === '...'
                    ? `<span class="page-btn disabled" style="cursor:default;pointer-events:none;">…</span>`
                    : `<button class="page-btn${p === currentPage ? ' active' : ''}" onclick="reqGoPage(${p})">${p}</button>`;
            });
            btns += `<button class="page-btn ${currentPage === totalPages ? 'disabled' : ''}" onclick="reqGoPage(${currentPage + 1})">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
            </button>`;

            pag.innerHTML = `
                <span class="pagination-info">Page <strong>${currentPage}</strong> of <strong>${totalPages}</strong></span>
                <div class="pagination-controls">${btns}</div>
            `;
        }

        function getPageRange(cur, total) {
            if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
            if (cur <= 4)         return [1, 2, 3, 4, 5, '...', total];
            if (cur >= total - 3) return [1, '...', total-4, total-3, total-2, total-1, total];
            return [1, '...', cur-1, cur, cur+1, '...', total];
        }

        window.reqGoPage = function (p) {
            const totalPages = perPage >= 999 ? 1 : Math.ceil(filtered.length / perPage);
            if (p < 1 || p > totalPages) return;
            currentPage = p;
            render();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    })();
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const bell = document.getElementById('notificationBell');
        const dropdown = document.getElementById('notificationDropdown');
        const overlay = document.getElementById('notificationOverlay');
        const markAllBtn = document.getElementById('markAllRead');
        const tabBtns = document.querySelectorAll('.tab-btn');
        if (!bell) return;
        bell.addEventListener('click', e => {
            e.stopPropagation();
            dropdown.classList.toggle('show');
            overlay.classList.toggle('show');
            bell.classList.toggle('active');
        });
        overlay.addEventListener('click', () => {
            dropdown.classList.remove('show');
            overlay.classList.remove('show');
            bell.classList.remove('active');
        });
        dropdown.addEventListener('click', e => e.stopPropagation());
        if (markAllBtn) {
            markAllBtn.addEventListener('click', () => {
                fetch('mark_all_read.php', { method: 'POST' })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        document.querySelectorAll('.notification-item.unread').forEach(el => {
                            el.classList.remove('unread');
                            el.querySelector('.unread-dot')?.remove();
                        });
                        document.getElementById('notificationCount')?.remove();
                        bell.classList.remove('active');
                    }
                });
            });
        }
        tabBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                tabBtns.forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                const tab = btn.dataset.tab;
                document.querySelectorAll('.notification-item').forEach(item => {
                    item.style.display = (tab === 'unread' && !item.classList.contains('unread')) ? 'none' : 'flex';
                });
            });
        });
    });
    </script>

</body>
</html>

<?php
if($user_role === 'faculty' && isset($stats_stmt)) {
    $stats_stmt->close();
}
$stmt->close();
$conn->close();
?>