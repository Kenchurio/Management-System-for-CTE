<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$user_role = $user['role'];
$stmt->close();

if($user_role !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

if(!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: faculties_list.php");
    exit;
}

$faculty_id = $_GET['id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$phone_success = '';
$phone_error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_phone') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $phone_error = "Invalid request.";
    } elseif ($user_role !== 'admin') {
        $phone_error = "Unauthorized.";
    } else {
        $phone = trim($_POST['phone_number'] ?? '');
        if (!empty($phone) && !preg_match('/^(09|\+639)[0-9]{9}$/', $phone)) {
            $phone_error = "Invalid format. Use 09XXXXXXXXX or +639XXXXXXXXX.";
        } else {
            $upd = $conn->prepare("UPDATE users SET phone_number = ? WHERE faculty_id = ?");
            $upd->bind_param("ss", $phone, $faculty_id);
            if ($upd->execute()) {
                $phone_success = "Phone number updated!";
                $faculty['phone_number'] = $phone;
            } else {
                $phone_error = "Failed to update.";
            }
            $upd->close();
        }
    }
}

$user_query = "
    SELECT faculty_id, CONCAT(firstname, ' ', lastname) as faculty_name, program, email, phone_number
    FROM users
    WHERE faculty_id = ? AND role = 'faculty'
";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("s", $faculty_id);
$stmt->execute();
$user_result = $stmt->get_result();
if($user_result->num_rows == 0) { header("Location: faculties_list.php"); exit; }
$faculty = $user_result->fetch_assoc();
$stmt->close();

// ── Stats Query ──────────────────────────────────────────────────────────────
$stats_query = "
    SELECT
        (SELECT COUNT(DISTINCT rd2.id)
         FROM requirements_deadlines rd2
         WHERE rd2.program IS NULL OR rd2.program = '' OR rd2.program = u.program
        ) as total_requirements,

        COUNT(DISTINCT CASE
            WHEN fs.submission_type = 'requirement' AND fs.status = 'approved' THEN rd.id
        END) as completed_requirements,

        COUNT(DISTINCT CASE
            WHEN fs.submission_type = 'requirement' AND fs.status = 'submitted' THEN rd.id
        END) as pending_requirements,

        COUNT(DISTINCT CASE
            WHEN rd.deadline_date < NOW()
            AND (fs.status IS NULL OR fs.status != 'approved')
            AND (rd.program IS NULL OR rd.program = '' OR rd.program = u.program)
            THEN rd.id
        END) as overdue_requirements,

        COUNT(DISTINCT CASE
            WHEN fs.submission_type = 'requirement'
            AND fs.status = 'approved'
            AND fs.submission_date <= rd.deadline_date
            THEN rd.id
        END) as on_time_completions

    FROM users u
    LEFT JOIN requirements_deadlines rd
        ON (rd.program IS NULL OR rd.program = '' OR rd.program = u.program)
    LEFT JOIN faculty_submissions fs
        ON u.faculty_id = fs.faculty_id
        AND rd.id = fs.requirement_id
        AND fs.submission_type = 'requirement'
    WHERE u.faculty_id = ?
    GROUP BY u.id
";
$stmt = $conn->prepare($stats_query);
$stmt->bind_param("s", $faculty_id);
$stmt->execute();
$stats_result = $stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stmt->close();

$faculty['total_requirements']     = (int)($stats['total_requirements']     ?? 0);
$faculty['completed_requirements'] = (int)($stats['completed_requirements'] ?? 0);
$faculty['pending_requirements']   = (int)($stats['pending_requirements']   ?? 0);
$faculty['overdue_requirements']   = (int)($stats['overdue_requirements']   ?? 0);
$faculty['on_time_completions']    = (int)($stats['on_time_completions']    ?? 0);

// ── Get active semester ──────────────────────────────────────────────────────
$conn->query("CREATE TABLE IF NOT EXISTS settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT NOT NULL, updated_at DATETIME NOT NULL)");
$active_setting  = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_semester'")->fetch_assoc();
$active_year_fd  = '';
$active_sem_fd   = '';
if ($active_setting) {
    $dec            = json_decode($active_setting['setting_value'], true);
    $active_year_fd = $dec['academic_year'] ?? '';
    $active_sem_fd  = $dec['semester']      ?? '';
}

// ── Rating Calculation — uses ipcr_calculate_all() (same engine as rating.php) ──
require_once 'ipcr_rating_helper.php';
$ipcr = ipcr_calculate_all($conn, $faculty_id, $active_year_fd, $active_sem_fd);
$rating       = $ipcr['final_rating'] ?? 0;
$rating_label = $ipcr['performance']  ?? 'N/A';

// ── Manual ratings — for SA3 notes display only ──────────────────────────────
$manual_scores  = [];
$sa3_notes      = '';
$sa3_rated_by   = '';
$sa3_updated_at = '';
if ($active_year_fd && $active_sem_fd) {
    $mr_q = $conn->prepare("
        SELECT mr.category, mr.score, mr.notes, mr.updated_at,
               CONCAT(u.firstname, ' ', u.lastname) as rated_by_name
        FROM manual_ratings mr
        LEFT JOIN users u ON u.id = mr.rated_by
        WHERE mr.faculty_id = ? AND mr.academic_year = ? AND mr.semester = ?
    ");
    $mr_q->bind_param("sss", $faculty_id, $active_year_fd, $active_sem_fd);
    $mr_q->execute();
    $mr_res = $mr_q->get_result();
    while ($mr = $mr_res->fetch_assoc()) {
        $manual_scores[$mr['category']] = (float)$mr['score'];
        if ($mr['category'] === 'SA3_actual_teaching') {
            $sa3_notes      = $mr['notes']         ?? '';
            $sa3_rated_by   = $mr['rated_by_name'] ?? '';
            $sa3_updated_at = $mr['updated_at']    ?? '';
        }
    }
    $mr_q->close();
}

// ── Flag attendance records with remarks for this faculty ────────────────────
$flag_attendance_records = [];
if ($active_year_fd && $active_sem_fd) {
    $far_q = $conn->prepare("
        SELECT e.event_date, e.notes as event_notes,
               a.status, a.remarks
        FROM flag_raising_events e
        LEFT JOIN flag_raising_attendance a
            ON a.event_id = e.id AND a.faculty_id = ?
        WHERE e.academic_year = ? AND e.semester = ?
        ORDER BY e.event_date DESC
    ");
    $far_q->bind_param("sss", $faculty_id, $active_year_fd, $active_sem_fd);
    $far_q->execute();
    $far_res = $far_q->get_result();
    while ($far = $far_res->fetch_assoc()) {
        $flag_attendance_records[] = $far;
    }
    $far_q->close();
}

// ── Flat stats for display ────────────────────────────────────────────────────
$total     = $faculty['total_requirements'];
$completed = $faculty['completed_requirements'];
$on_time   = $faculty['on_time_completions'];
$overdue   = $faculty['overdue_requirements'];
$pending   = $faculty['pending_requirements'];

$completion_rate = $total > 0 ? ($completed / $total) * 100 : 0;
$on_time_rate    = $completed > 0 ? ($on_time / $completed) * 100 : 0;

$faculty['rating']          = $rating !== null ? round($rating, 1) : 0;
$faculty['completion_rate'] = round($completion_rate);
$faculty['on_time_rate']    = round($on_time_rate);
$faculty['sa3_score']       = $manual_scores['SA3_actual_teaching'] ?? null;
$faculty['sa5_score']       = $manual_scores['SA5_flag_raising']    ?? null;

// Performance level labels — use IPCR thresholds (matching ipcr_adjectival())
if ($rating >= 4.21)     { $performance_level = 'Outstanding';       $performance_color = '#10b981'; }
elseif ($rating >= 3.41) { $performance_level = 'Very Satisfactory'; $performance_color = '#3b82f6'; }
elseif ($rating >= 2.61) { $performance_level = 'Satisfactory';      $performance_color = '#f59e0b'; }
elseif ($rating >= 1.81) { $performance_level = 'Unsatisfactory';    $performance_color = '#ef4444'; }
else                     { $performance_level = 'Poor';               $performance_color = '#dc2626'; }

// Initials
$initials = '';
foreach(explode(' ', $faculty['faculty_name']) as $n) {
    if(!empty($n)) $initials .= substr($n, 0, 1);
}

// ── Requirements Table ───────────────────────────────────────────────────────
$requirements_query = "
    SELECT
        rd.id,
        rd.requirement_name,
        rd.deadline_date,
        drg.academic_year,
        drg.semester,
        COALESCE(fs.status, 'not_submitted') as submission_status,
        fs.submission_date,
        CASE
            WHEN fs.status = 'approved'  THEN 'Completed'
            WHEN fs.status = 'submitted' THEN 'Pending Review'
            WHEN rd.deadline_date < NOW() THEN 'Overdue'
            ELSE 'Pending'
        END as display_status,
        -- Days difference for timeliness rating
        CASE
            WHEN fs.status = 'approved' AND fs.submission_date IS NOT NULL
            THEN DATEDIFF(rd.deadline_date, DATE(fs.submission_date))
            ELSE NULL
        END as days_before_deadline
    FROM requirements_deadlines rd
    LEFT JOIN deadline_requirement_groups drg ON rd.group_id = drg.id
    LEFT JOIN faculty_submissions fs
        ON fs.requirement_id = rd.id
        AND fs.faculty_id = ?
        AND fs.submission_type = 'requirement'
    WHERE (rd.program IS NULL OR rd.program = '' OR rd.program = ?)
    ORDER BY rd.deadline_date ASC
";
$req_stmt = $conn->prepare($requirements_query);
$req_stmt->bind_param("ss", $faculty_id, $faculty['program']);
$req_stmt->execute();
$requirements_result = $req_stmt->get_result();

// Radar chart metrics
$radar_metrics = [
    'Req Completion'  => $faculty['completion_rate'],
    'On-Time Rate'    => $faculty['on_time_rate'],
    'Quality Score'   => max(0, 100 - ($total > 0 ? ($overdue / $total) * 100 : 0)),
    'Pending Rate'    => $total > 0 ? min(100, ($pending / $total) * 100) : 0,
    'Reliability'     => max(0, 100 - ($total > 0 ? ($overdue / $total) * 50 : 0))
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/images/android-chrome-192x192.png">
    <link rel="icon" type="image/png" sizes="512x512" href="assets/images/android-chrome-512x512.png">
    <link rel="icon" type="image/png" href="assets/images/favicon-32x32.png" sizes="32x32">
    <link rel="icon" type="image/png" href="assets/images/favicon-16x16.png" sizes="16x16">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
    <link rel="stylesheet" href="dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <title>NotiFi - <?php echo htmlspecialchars($faculty['faculty_name']); ?> - Performance Details</title>
    <style>
        .rating-section {
            background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 100%);
            padding: 32px; border-radius: 16px; color: white;
            margin-bottom: 24px;
            box-shadow: 0 10px 40px rgba(30,58,95,0.35);
        }
        .rating-display { text-align: center; margin-bottom: 24px; }
        .rating-number { font-size: 64px; font-weight: 700; line-height: 1; margin-bottom: 8px; }
        .rating-stars  { font-size: 32px; letter-spacing: 4px; }
        .performance-badge {
            display: inline-block; padding: 8px 20px;
            background: rgba(255,255,255,0.2); border-radius: 20px;
            font-size: 16px; font-weight: 600; margin-top: 12px;
        }
        .metrics-breakdown {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 12px; margin-top: 24px;
        }
        .metric-box {
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(10px);
            padding: 16px; border-radius: 12px; text-align: center;
        }
        .metric-box-value { font-size: 26px; font-weight: 700; margin-bottom: 4px; }
        .metric-box-label { font-size: 12px; opacity: 0.9; }

        /* Score breakdown inside rating section */
        .score-components {
            display: flex; gap: 12px; flex-wrap: wrap;
            justify-content: center; margin-top: 16px;
        }
        .score-component {
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 10px; padding: 10px 18px; text-align: center;
        }
        .score-component .val { font-size: 22px; font-weight: 700; }
        .score-component .lbl { font-size: 11px; opacity: 0.85; margin-top: 2px; }

        /* Rating scale table */
.rating-scale-card {
    background: #ffffff;
    border-radius: 16px;
    padding: 28px 28px 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 12px rgba(15, 23, 42, 0.08);
    border: 1px solid #f1f5f9;
    position: relative;
    overflow: hidden;
}
.rating-scale-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 5px;
    background: linear-gradient(90deg, #1e3a5f, #2563eb);
    border-radius: 16px 16px 0 0;
}
.rating-scale-card h4 {
    font-size: 13px;
    font-weight: 700;
    color: #1e3a5f;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 20px;
}
.scale-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}
.scale-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.scale-table thead tr {
    background: linear-gradient(135deg, #1e3a5f, #2563eb);
    border-radius: 8px;
}
.scale-table th {
    padding: 10px 14px;
    text-align: left;
    font-weight: 600;
    color: #ffffff;
    font-size: 12px;
    letter-spacing: 0.4px;
}
.scale-table th:first-child { border-radius: 8px 0 0 8px; }
.scale-table th:last-child  { border-radius: 0 8px 8px 0; }
.scale-table td {
    padding: 10px 14px;
    border-bottom: 1px solid #f1f5f9;
    color: #374151;
}
.scale-table tr:last-child td { border-bottom: none; }
.scale-table tbody tr:hover { background: #f8fafc; }
.scale-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Charts */
.charts-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 24px;
    margin-bottom: 24px;
}
.chart-card {
    background: #ffffff;
    padding: 28px 24px 24px;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(15, 23, 42, 0.08);
    border: 1px solid #f1f5f9;
    position: relative;
    overflow: hidden;
}
.chart-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 5px;
    border-radius: 16px 16px 0 0;
}
.chart-card:first-child::before {
    background: linear-gradient(90deg, #2563eb, #60a5fa);
}
.chart-card:last-child::before {
    background: linear-gradient(90deg, #1e3a5f, #2563eb);
}
.chart-card h3 {
    margin-bottom: 20px;
    color: #0f172a;
    font-size: 15px;
    font-weight: 700;
    letter-spacing: -0.2px;
}

        /* Timeliness badge */
        .timeliness-badge {
            display: inline-block; font-size: 11px; font-weight: 600;
            padding: 2px 8px; border-radius: 10px;
        }
        .tl-5 { background: #d1fae5; color: #065f46; }
        .tl-4 { background: #dbeafe; color: #1d4ed8; }
        .tl-3 { background: #fef3c7; color: #92400e; }
        .tl-2 { background: #fee2e2; color: #991b1b; }
        .tl-1 { background: #fce7f3; color: #831843; }

        .back-button {
            display: inline-flex; align-items: center; gap: 8px;
            color: white; text-decoration: none; padding: 10px 20px;
            background: rgba(255,255,255,0.15); backdrop-filter: blur(10px);
            border-radius: 10px; font-size: 14px; font-weight: 500;
            transition: all 0.3s ease; border: 1px solid rgba(255,255,255,0.2);
        }
        .back-button:hover { background: rgba(255,255,255,0.25); transform: translateX(-2px); }
        .back-button svg { transition: transform 0.3s ease; }
        .back-button:hover svg { transform: translateX(-3px); }

        .search-bar { position: relative; transition: all 0.3s ease; }
        .clear-search {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            background: none; border: none; color: #94a3b8; cursor: pointer;
            padding: 4px; display: none; align-items: center; justify-content: center;
            border-radius: 4px; transition: all 0.2s ease;
        }
        .clear-search:hover { color: #ef4444; background: #fee2e2; }
        .clear-search.visible { display: flex; }
        .search-input { padding-right: 36px; }

        @media (max-width: 968px) {
            .charts-grid { grid-template-columns: 1fr; }
            .scale-grid  { grid-template-columns: 1fr; }
        }

        /* SA3 Notes & Flag Attendance Cards */
        .info-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 28px;
            margin-bottom: 24px;
            box-shadow: 0 2px 12px rgba(15, 23, 42, 0.08);
            border: 1px solid #f1f5f9;
            position: relative;
            overflow: hidden;
        }
        .info-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 5px;
            border-radius: 16px 16px 0 0;
        }
        .info-card.sa3-card::before  { background: linear-gradient(90deg, #10b981, #34d399); }
        .info-card.flag-card::before { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
        .info-card-header {
            display: flex; align-items: center; gap: 10px;
            margin-bottom: 16px;
        }
        .info-card-icon {
            width: 36px; height: 36px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; flex-shrink: 0;
        }
        .sa3-card .info-card-icon  { background: #d1fae5; }
        .flag-card .info-card-icon { background: #fef3c7; }
        .info-card-title { font-size: 15px; font-weight: 700; color: #0f172a; }
        .info-card-subtitle { font-size: 12px; color: #94a3b8; margin-top: 2px; }
        .sa3-notes-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px 18px;
            font-size: 14px;
            color: #374151;
            line-height: 1.7;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .sa3-score-chip {
            display: inline-flex; align-items: center; gap: 6px;
            background: #d1fae5; color: #065f46;
            border-radius: 20px; padding: 4px 14px;
            font-size: 13px; font-weight: 700; margin-bottom: 14px;
        }
        .flag-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .flag-table th {
            padding: 10px 14px; text-align: left;
            background: linear-gradient(135deg, #92400e, #d97706);
            color: #fff; font-size: 12px; font-weight: 600;
        }
        .flag-table th:first-child { border-radius: 8px 0 0 8px; }
        .flag-table th:last-child  { border-radius: 0 8px 8px 0; }
        .flag-table td {
            padding: 10px 14px; border-bottom: 1px solid #f1f5f9;
            color: #374151; vertical-align: top;
        }
        .flag-table tr:last-child td { border-bottom: none; }
        .flag-table tbody tr:hover { background: #fffbeb; }
        .flag-status-present { display:inline-block; padding: 2px 10px; border-radius: 10px; font-size:11px; font-weight:700; background:#d1fae5; color:#065f46; }
        .flag-status-absent  { display:inline-block; padding: 2px 10px; border-radius: 10px; font-size:11px; font-weight:700; background:#fee2e2; color:#991b1b; }
        .flag-remarks-empty { color: #cbd5e1; font-style: italic; }

        .phone-widget {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 10px;
    flex-wrap: wrap;
}
.phone-display {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255,255,255,0.15);
    border: 1px solid rgba(255,255,255,0.25);
    border-radius: 8px;
    padding: 7px 14px;
    font-size: 14px;
    font-weight: 500;
    color: white;
}
.phone-no-number { opacity: 0.6; font-style: italic; font-size: 13px; }
.btn-edit-phone {
    background: rgba(255,255,255,0.2);
    border: 1px solid rgba(255,255,255,0.3);
    color: white;
    border-radius: 8px;
    padding: 7px 14px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-edit-phone:hover { background: rgba(255,255,255,0.35); }
.phone-form {
    display: none;
    align-items: center;
    gap: 8px;
    margin-top: 10px;
    flex-wrap: wrap;
}
.phone-form.active { display: flex; }
.phone-form input[type="tel"] {
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid rgba(255,255,255,0.4);
    background: rgba(255,255,255,0.15);
    color: white;
    font-size: 14px;
    outline: none;
    min-width: 200px;
}
.phone-form input[type="tel"]::placeholder { color: rgba(255,255,255,0.55); }
.phone-form input[type="tel"]:focus { border-color: white; background: rgba(255,255,255,0.25); }
.btn-save-phone {
    background: #10b981; border: none; color: white;
    border-radius: 8px; padding: 8px 16px;
    font-size: 13px; font-weight: 600; cursor: pointer;
}
.btn-save-phone:hover { background: #059669; }
.btn-cancel-phone {
    background: rgba(255,255,255,0.15);
    border: 1px solid rgba(255,255,255,0.3);
    color: white; border-radius: 8px;
    padding: 8px 14px; font-size: 13px; cursor: pointer;
}
.phone-alert {
    font-size: 13px; padding: 6px 12px;
    border-radius: 6px; margin-top: 8px; font-weight: 500;
}
.phone-alert.success { background: rgba(16,185,129,0.25); color: #d1fae5; }
.phone-alert.error   { background: rgba(239,68,68,0.25);  color: #fee2e2; }

    </style>
</head>
<body>
<div class="dashboard-container">

    <!-- Sidebar -->
    <?php $nav_active = 'faculty-list'; include 'nav_sidebar.php'; ?>

    <header class="welcome-header">
        <h1>Faculty Performance Analysis</h1>
        <span class="welcome-subtitle">MFO/PAP-based evaluation criteria</span>
    </header>

    <main class="main-content">

        <!-- Rating Section -->
        <section class="rating-section">
            <div style="display:flex;align-items:center;gap:24px;margin-bottom:24px;">
                <div class="faculty-avatar-large" style="width:80px;height:80px;font-size:28px;border:3px solid rgba(255,255,255,0.3);">
                    <?php echo strtoupper($initials); ?>
                </div>
                <div style="flex:1;">
    <h2 style="font-size:28px;margin-bottom:4px;"><?php echo htmlspecialchars($faculty['faculty_name']); ?></h2>
    <p style="opacity:0.9;font-size:14px;">
        <?php echo htmlspecialchars($faculty['faculty_id']); ?> •
        <?php echo htmlspecialchars($faculty['program']); ?>
    </p>

    <div class="phone-widget">
        <div class="phone-display">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.62 1h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.6a16 16 0 0 0 6 6l.96-.96a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/>
            </svg>
            <?php if (!empty($faculty['phone_number'])): ?>
                <?php echo htmlspecialchars($faculty['phone_number']); ?>
            <?php else: ?>
                <span class="phone-no-number">No phone number on file</span>
            <?php endif; ?>
        </div>

        <?php if ($user_role === 'admin'): ?>
        <button class="btn-edit-phone" onclick="togglePhoneForm()">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
            </svg>
            Edit
        </button>
        <?php endif; ?>
    </div>

    <?php if ($user_role === 'admin'): ?>
    <form method="POST" class="phone-form" id="phoneForm">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="hidden" name="action" value="update_phone">
        <input type="tel" name="phone_number"
               placeholder="09XXXXXXXXX"
               value="<?php echo htmlspecialchars($faculty['phone_number'] ?? ''); ?>"
               pattern="^(09|\+639)[0-9]{9}$">
        <button type="submit" class="btn-save-phone">Save</button>
        <button type="button" class="btn-cancel-phone" onclick="togglePhoneForm()">Cancel</button>
    </form>

    <?php if ($phone_success): ?>
        <div class="phone-alert success"><?php echo htmlspecialchars($phone_success); ?></div>
    <?php elseif ($phone_error): ?>
        <div class="phone-alert error"><?php echo htmlspecialchars($phone_error); ?></div>
    <?php endif; ?>
    <?php endif; ?>
</div>
                <a href="rating.php" class="back-button">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>
                    </svg>
                    Back to Ratings
                </a>
            </div>

            <div class="rating-display">
                <div class="rating-number"><?php echo $faculty['rating']; ?></div>
                <div class="rating-stars">
                    <?php
                    $full_stars  = floor($faculty['rating']);
                    $half_star   = ($faculty['rating'] - $full_stars) >= 0.5;
                    for($i = 0; $i < $full_stars; $i++) echo '★';
                    if($half_star) echo '★';
                    for($i = 0; $i < (5 - $full_stars - ($half_star ? 1 : 0)); $i++) echo '☆';
                    ?>
                </div>
                <div class="performance-badge"><?php echo $performance_level; ?></div>
            </div>

            <!-- Score component breakdown -->
            <div class="score-components">
                <div class="score-component">
                    <div class="val"><?php echo $faculty['completion_rate']; ?><small style="font-size:14px;">%</small></div>
                    <div class="lbl">Completion Rate</div>
                </div>
                <div class="score-component" style="font-size:18px;font-weight:700;display:flex;align-items:center;">·</div>
                <div class="score-component">
                    <div class="val"><?php echo $faculty['on_time_rate']; ?><small style="font-size:14px;">%</small></div>
                    <div class="lbl">On-Time Rate</div>
                </div>
                <?php if (!is_null($faculty['sa5_score'])): ?>
                <div class="score-component" style="font-size:18px;font-weight:700;display:flex;align-items:center;">·</div>
                <div class="score-component">
                    <div class="val"><?php echo number_format($faculty['sa5_score'], 1); ?><small style="font-size:14px;">/5</small></div>
                    <div class="lbl">Flag Attendance</div>
                </div>
                <?php endif; ?>
                <div class="score-component" style="font-size:22px;font-weight:700;display:flex;align-items:center;">=</div>
                <div class="score-component" style="background:rgba(255,255,255,0.25);">
                    <div class="val"><?php echo $faculty['rating']; ?><small style="font-size:14px;">/5.0</small></div>
                    <div class="lbl">Final Rating</div>
                </div>
            </div>

            <div class="metrics-breakdown">
                <div class="metric-box">
                    <div class="metric-box-value"><?php echo $faculty['total_requirements']; ?></div>
                    <div class="metric-box-label">Total Requirements</div>
                </div>
                <div class="metric-box">
                    <div class="metric-box-value"><?php echo $faculty['completion_rate']; ?>%</div>
                    <div class="metric-box-label">Completion Rate</div>
                </div>
                <div class="metric-box">
                    <div class="metric-box-value"><?php echo $faculty['on_time_rate']; ?>%</div>
                    <div class="metric-box-label">On-Time Submission</div>
                </div>
                <div class="metric-box">
                    <div class="metric-box-value"><?php echo $faculty['completed_requirements']; ?></div>
                    <div class="metric-box-label">Completed</div>
                </div>
                <div class="metric-box">
                    <div class="metric-box-value"><?php echo $faculty['pending_requirements']; ?></div>
                    <div class="metric-box-label">Pending Review</div>
                </div>
                <div class="metric-box">
                    <div class="metric-box-value"><?php echo $faculty['overdue_requirements']; ?></div>
                    <div class="metric-box-label">Overdue</div>
                </div>
            </div>
        </section>

        <!-- Rating Scale Reference -->
        <div class="rating-scale-card">
            <h4>📊 IPCR Rating Scale — EQT (1–5)</h4>
            <div class="scale-grid">
                <div>
                    <table class="scale-table">
                        <thead><tr><th>Adjectival Rating</th><th>Average Score</th></tr></thead>
                        <tbody>
                            <tr><td><span class="scale-label" style="color:#10b981;">Outstanding</span></td><td><strong>4.21 – 5.00</strong></td></tr>
                            <tr><td><span class="scale-label" style="color:#3b82f6;">Very Satisfactory</span></td><td><strong>3.41 – 4.20</strong></td></tr>
                            <tr><td><span class="scale-label" style="color:#f59e0b;">Satisfactory</span></td><td><strong>2.61 – 3.40</strong></td></tr>
                            <tr><td><span class="scale-label" style="color:#ef4444;">Unsatisfactory</span></td><td><strong>1.81 – 2.60</strong></td></tr>
                            <tr><td><span class="scale-label" style="color:#dc2626;">Poor</span></td><td><strong>1.00 – 1.80</strong></td></tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <table class="scale-table">
                        <thead><tr><th>Strategic Activity</th><th>Timeliness (T) basis</th></tr></thead>
                        <tbody>
                            <tr><td>SA1-A Syllabus</td><td>Days <strong>before</strong> opening of classes</td></tr>
                            <tr><td>SA1-B Modules/IM</td><td>Revision count (0 = 5, 1 = 4 …)</td></tr>
                            <tr><td>SA2-A LMS / Load</td><td>Days <strong>before</strong> opening week</td></tr>
                            <tr><td>SA4-A Exams &amp; SA4-B TOS</td><td>Days <strong>before</strong> conduct of exam</td></tr>
                            <tr><td>SA4-C Item Analysis</td><td>Days <strong>after</strong> exam (≤15 = 5)</td></tr>
                            <tr><td>SA4-D Grade Sheets</td><td>Days <strong>after</strong> exam (≤8 = 5)</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <div class="chart-card">
                <h3>Performance Radar</h3>
                <canvas id="radarChart"></canvas>
            </div>
            <div class="chart-card">
                <h3>Requirement Status Distribution</h3>
                <canvas id="statusChart"></canvas>
            </div>
        </div>

        <!-- SA3 Actual Teaching Notes -->
        <?php if (!is_null($faculty['sa3_score'])): ?>
        <div class="info-card sa3-card">
            <div class="info-card-header">
                <div class="info-card-icon">📝</div>
                <div>
                    <div class="info-card-title">SA3 — Actual Teaching Notes</div>
                    <div class="info-card-subtitle">
                        <?php
                            echo htmlspecialchars($active_year_fd . ' · ' . $active_sem_fd . ' Semester');
                            if (!empty($sa3_rated_by)) echo ' · Rated by ' . htmlspecialchars($sa3_rated_by);
                            if (!empty($sa3_updated_at)) echo ' on ' . date('M d, Y', strtotime($sa3_updated_at));
                        ?>
                    </div>
                </div>
            </div>
            <div class="sa3-score-chip">
                ★ Score: <?php echo number_format($faculty['sa3_score'], 1); ?> / 5.0
            </div>
            <?php if (!empty($sa3_notes)): ?>
                <div class="sa3-notes-box"><?php echo htmlspecialchars($sa3_notes); ?></div>
            <?php else: ?>
                <div class="sa3-notes-box" style="color:#94a3b8;font-style:italic;">No notes were recorded for this rating.</div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Flag Raising Attendance History -->
        <?php if (!empty($flag_attendance_records)): ?>
        <div class="info-card flag-card">
            <div class="info-card-header">
                <div class="info-card-icon">🚩</div>
                <div>
                    <div class="info-card-title">Flag Raising Attendance</div>
                    <div class="info-card-subtitle">
                        <?php echo htmlspecialchars($active_year_fd . ' · ' . $active_sem_fd . ' Semester'); ?> ·
                        <?php
                            $present_count = count(array_filter($flag_attendance_records, fn($r) => ($r['status'] ?? 'absent') === 'present'));
                            $total_count   = count($flag_attendance_records);
                            echo $present_count . ' of ' . $total_count . ' events attended';
                        ?>
                    </div>
                </div>
            </div>
            <div class="table-container">
                <table class="flag-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Event / Occasion</th>
                            <th>Status</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($flag_attendance_records as $far): ?>
                        <tr>
                            <td style="white-space:nowrap;font-weight:600;color:#0f172a;">
                                <?php echo date('M d, Y', strtotime($far['event_date'])); ?>
                            </td>
                            <td style="color:#64748b;">
                                <?php echo !empty($far['event_notes']) ? htmlspecialchars($far['event_notes']) : '<span style="color:#cbd5e1;font-style:italic;">—</span>'; ?>
                            </td>
                            <td>
                                <?php $status = $far['status'] ?? 'absent'; ?>
                                <span class="flag-status-<?php echo $status; ?>">
                                    <?php echo ucfirst($status); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($far['remarks'])): ?>
                                    <?php echo htmlspecialchars($far['remarks']); ?>
                                <?php else: ?>
                                    <span class="flag-remarks-empty">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Requirements Table -->
        <section class="tasks">
            <div class="tasks-header">
                <div class="tasks-title">
                    <h3>All Requirements</h3>
                    <span class="task-subtitle">Complete list of requirements and submission status</span>
                </div>
                <div class="search-bar">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="search-icon">
                        <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
                    </svg>
                    <input class="search-input" type="search" placeholder="Search requirements...">
                    <button class="clear-search" type="button" aria-label="Clear search">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="table-container">
                <table class="active-tasks">
                    <thead>
                        <tr>
                            <th>Requirement</th>
                            <th>Academic Year</th>
                            <th>Semester</th>
                            <th>Status</th>
                            <th>Deadline</th>
                            <th>Submitted On</th>
                            <th>Timeliness</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if(mysqli_num_rows($requirements_result) > 0) {
                            while($req = mysqli_fetch_assoc($requirements_result)) {
                                $statusClass = '';
                                switch($req['display_status']) {
                                    case 'Completed':      $statusClass = 'status-completed'; break;
                                    case 'Pending Review': $statusClass = 'status-progress';  break;
                                    case 'Overdue':        $statusClass = 'status-overdue';   break;
                                    default:               $statusClass = 'status-pending';   break;
                                }

                                // Timeliness badge based on days before/after deadline
                                $timeliness_html = '<span style="color:#94a3b8;font-size:12px;">—</span>';
                                if($req['display_status'] === 'Completed' && $req['days_before_deadline'] !== null) {
                                    $days = (int)$req['days_before_deadline'];
                                    if ($days >= 4)       $timeliness_html = '<span class="timeliness-badge tl-5">≥4 days early</span>';
                                    elseif ($days >= 1)   $timeliness_html = '<span class="timeliness-badge tl-4">1-3 days early</span>';
                                    elseif ($days == 0)   $timeliness_html = '<span class="timeliness-badge tl-3">On deadline</span>';
                                    elseif ($days >= -3)  $timeliness_html = '<span class="timeliness-badge tl-2">1-3 days late</span>';
                                    else                  $timeliness_html = '<span class="timeliness-badge tl-1">4+ days late</span>';
                                }
                        ?>
                        <tr>
                            <td style="font-weight:600;color:#0f172a;"><?php echo htmlspecialchars($req['requirement_name']); ?></td>
                            <td style="color:#64748b;"><?php echo htmlspecialchars($req['academic_year'] ?? '—'); ?></td>
                            <td style="color:#64748b;"><?php echo htmlspecialchars($req['semester'] ? $req['semester'].' Sem' : '—'); ?></td>
                            <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($req['display_status']); ?></span></td>
                            <td style="color:#64748b;font-weight:500;"><?php echo date('M d, Y', strtotime($req['deadline_date'])); ?></td>
                            <td style="color:#64748b;"><?php echo $req['submission_date'] ? date('M d, Y', strtotime($req['submission_date'])) : '—'; ?></td>
                            <td><?php echo $timeliness_html; ?></td>
                        </tr>
                        <?php
                            }
                        } else {
                            echo '<tr><td colspan="7" style="text-align:center;padding:60px;color:#94a3b8;">
                                <div style="font-size:16px;font-weight:500;margin-bottom:8px;">No requirements found</div>
                                <div style="font-size:14px;color:#cbd5e1;">No requirements are assigned to this faculty member.</div>
                            </td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<script>
// Radar Chart
const radarData = <?php echo json_encode($radar_metrics); ?>;
const radarCtx = document.getElementById('radarChart').getContext('2d');
new Chart(radarCtx, {
    type: 'radar',
    data: {
        labels: Object.keys(radarData),
        datasets: [{
            label: 'Performance Metrics',
            data: Object.values(radarData),
            backgroundColor: 'rgba(37,99,235,0.15)',
            borderColor: 'rgb(37,99,235)',
            borderWidth: 2,
            pointBackgroundColor: 'rgb(37,99,235)',
            pointBorderColor: '#fff',
            pointHoverBackgroundColor: '#fff',
            pointHoverBorderColor: 'rgb(37,99,235)'
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: true,
        scales: { r: { beginAtZero: true, max: 100, ticks: { stepSize: 20 } } },
        plugins: { legend: { display: false } }
    }
});

// Status Doughnut
const statusCtx = document.getElementById('statusChart').getContext('2d');
new Chart(statusCtx, {
    type: 'doughnut',
    data: {
        labels: ['Completed', 'Pending Review', 'Pending', 'Overdue'],
        datasets: [{
            data: [
                <?php echo $faculty['completed_requirements']; ?>,
                <?php echo $faculty['pending_requirements']; ?>,
                <?php echo max(0, $total - $completed - $pending - $overdue); ?>,
                <?php echo $faculty['overdue_requirements']; ?>
            ],
            backgroundColor: ['#10b981','#3b82f6','#f59e0b','#ef4444'],
            borderWidth: 2, borderColor: '#fff'
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: true,
        plugins: {
            legend: { position: 'bottom', labels: { padding: 15, font: { size: 12 } } }
        }
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.querySelector('.search-input');
    const clearButton = document.querySelector('.clear-search');
    const tableRows   = document.querySelectorAll('.active-tasks tbody tr');

    function toggleClearButton() {
        clearButton.classList.toggle('visible', searchInput.value.trim() !== '');
    }
    function clearSearch() {
        searchInput.value = '';
        searchInput.dispatchEvent(new Event('input'));
        searchInput.focus();
        toggleClearButton();
    }

    clearButton.addEventListener('click', clearSearch);

    if(searchInput) {
        searchInput.addEventListener('input', function(e) {
            const term = e.target.value.toLowerCase().trim();
            toggleClearButton();
            tableRows.forEach(row => {
                if(row.querySelector('td[colspan]')) return;
                const txt = Array.from(row.cells).map(c => c.textContent.toLowerCase()).join(' ');
                row.style.display = txt.includes(term) ? '' : 'none';
            });
            const visible = Array.from(tableRows).filter(r => r.style.display !== 'none' && !r.querySelector('td[colspan]'));
            const tbody = document.querySelector('.active-tasks tbody');
            let noRow = tbody.querySelector('.no-results-row');
            if(visible.length === 0 && term !== '') {
                if(!noRow) {
                    noRow = document.createElement('tr');
                    noRow.className = 'no-results-row';
                    noRow.innerHTML = `<td colspan="7" style="text-align:center;padding:60px;color:#94a3b8;">
                        <div style="font-size:16px;font-weight:500;margin-bottom:8px;">No requirements found</div>
                        <div style="font-size:14px;color:#cbd5e1;">No match for "${term}"</div>
                    </td>`;
                    tbody.appendChild(noRow);
                } else noRow.style.display = '';
            } else if(noRow) noRow.style.display = 'none';
        });
        searchInput.addEventListener('keydown', e => { if(e.key === 'Escape') clearSearch(); });
        searchInput.addEventListener('focus', function() {
            this.parentElement.style.boxShadow = '0 0 0 3px rgba(59,130,246,0.1)';
            this.parentElement.style.borderColor = '#3b82f6';
        });
        searchInput.addEventListener('blur', function() {
            this.parentElement.style.boxShadow = '';
            this.parentElement.style.borderColor = '';
        });
    }
});

function togglePhoneForm() {
    document.getElementById('phoneForm').classList.toggle('active');
}
<?php if ($phone_error): ?>
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('phoneForm').classList.add('active');
});
<?php endif; ?>
</script>


</body>
</html>