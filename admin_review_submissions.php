<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

// Check if user is admin
$user_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$user_stmt->bind_param("i", $_SESSION["user_id"]);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user_data = $user_result->fetch_assoc();
$user_stmt->close();

if(!in_array($user_data['role'], ['admin', 'secretary'])) {
    header("Location: dashboard.php");
    exit;
}
$user_role = $user_data['role'];

// ── Active semester (used to scope not-submitted list to current semester) ──
$_as = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_semester' LIMIT 1")->fetch_assoc();
$_as_dec       = $_as ? json_decode($_as['setting_value'], true) : [];
$active_year   = $_as_dec['academic_year'] ?? '';
$active_semester = $_as_dec['semester']    ?? '';

// Fetch all submissions (both requirements and tasks)
$query = "SELECT 
            fs.*,
            CASE 
                WHEN fs.submission_type = 'task' THEN t.title
                WHEN fs.submission_type = 'requirement' THEN rd.requirement_name
                ELSE 'Unknown'
            END as requirement_name,
            CASE 
                WHEN fs.submission_type = 'task' THEN t.due_date
                WHEN fs.submission_type = 'requirement' THEN rd.deadline_date
                ELSE NULL
            END as deadline_date,
            fs.submission_type,
            fs.course_number
          FROM faculty_submissions fs
          LEFT JOIN requirements_deadlines rd ON fs.requirement_id = rd.id AND fs.submission_type = 'requirement'
          LEFT JOIN tasks t ON fs.task_id = t.id AND fs.submission_type = 'task'
          ORDER BY fs.submission_date DESC";
$result = mysqli_query($conn, $query);

// Get statistics — pending = submitted or resubmit_requested (not yet approved)
$stats_query = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status NOT IN ('approved') THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved
    FROM faculty_submissions";
$stats_result = mysqli_query($conn, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);

// ── Not-Submitted Query ─────────────────────────────────────────────────────
// Requirements half is scoped to the active semester so the list only shows
// items relevant to the current period.
// Tasks have no semester column so they are not filtered by semester.
$not_submitted_query = "
    SELECT 
        u.faculty_id,
        CONCAT(u.firstname, ' ', u.lastname) AS faculty_name,
        u.program,
        rd.id              AS item_id,
        rd.requirement_name AS item_title,
        rd.deadline_date   AS due_date,
        'requirement'      AS item_type
    FROM users u
    JOIN requirements_deadlines rd
        ON (rd.program = u.program OR rd.program IS NULL OR rd.program = '')
    WHERE u.role = 'faculty'
      AND u.faculty_id IS NOT NULL"
      . ($active_year     ? " AND rd.academic_year = '" . mysqli_real_escape_string($conn, $active_year)     . "'" : "")
      . ($active_semester ? " AND rd.semester       = '" . mysqli_real_escape_string($conn, $active_semester) . "'" : "") . "
      AND NOT EXISTS (
          SELECT 1 FROM faculty_submissions fs
          WHERE fs.faculty_id = u.faculty_id
            AND fs.requirement_id = rd.id
            AND fs.submission_type = 'requirement'
      )

    UNION ALL

    SELECT 
        t.faculty_id,
        t.faculty_name,
        u2.program,
        t.id               AS item_id,
        t.title            AS item_title,
        t.due_date,
        'task'             AS item_type
    FROM tasks t
    LEFT JOIN users u2 ON u2.faculty_id = t.faculty_id AND u2.role = 'faculty'
    WHERE NOT EXISTS (
        SELECT 1 FROM faculty_submissions fs
        WHERE fs.faculty_id = t.faculty_id
          AND fs.task_id = t.id
          AND fs.submission_type = 'task'
    )

    ORDER BY due_date ASC, faculty_name ASC
";
$not_submitted_result = mysqli_query($conn, $not_submitted_query);
$not_submitted_count = $not_submitted_result ? mysqli_num_rows($not_submitted_result) : 0;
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Review Submissions - NotiFi</title>
    <style>

        /* Scrollbar for sidebar */
        .dashboard::-webkit-scrollbar {
            width: 6px;
        }

        .dashboard::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
        }

        .dashboard::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 3px;
        }

        .dashboard::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .welcome-header {
            grid-column: 2;
            grid-row: 1;
        }

        .main-content {
            grid-column: 2;
            grid-row: 2;
            padding: 24px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            max-height: 110px;
        }

        .stat-card {
            background: white;
            padding: 16px 20px;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            border-left: 4px solid #5b8def;
            transition: transform 0.2s, box-shadow 0.2s;
            height: 110px;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
        }

        .stat-card:nth-child(2) {
            border-left-color: #f4b63f;
        }

        .stat-card:nth-child(3) {
            border-left-color: #4ade80;
        }

        .stat-card:nth-child(4) {
            border-left-color: #ef4444;
        }

        .stat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0px;
            gap: 12px;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .stat-icon svg {
            width: 20px;
            height: 20px;
        }

        .stat-card:nth-child(1) .stat-icon {
            background: #e0ebff;
            color: #5b8def;
        }

        .stat-card:nth-child(2) .stat-icon {
            background: #fff4e0;
            color: #f4b63f;
        }

        .stat-card:nth-child(3) .stat-icon {
            background: #dcfce7;
            color: #4ade80;
        }

        .stat-label {
            font-size: 11px;
            margin-bottom: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
            color: #6b7280;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
            line-height: 1;
            margin: 0;
        }

        .content-card {
            background: white;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding: 24px 32px 16px;
            border-bottom: 2px solid #f3f4f6;
        }

        .card-title {
            font-size: 20px;
            font-weight: 700;
            color: #1f2937;
        }

        .btn-cleanup {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: #dc3545;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.2s;
            border: none;
            cursor: pointer;
        }

        .btn-cleanup:hover {
            background: #c82333;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
        }

        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            font-weight: 500;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }

        .alert-info {
            background: #dbeafe;
            color: #1e40af;
            border-left: 4px solid #3b82f6;
        }

        .table-container {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid #e5e7eb;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f9fafb;
        }

        th {
            padding: 16px;
            text-align: left;
            font-weight: 600;
            font-size: 13px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e5e7eb;
            white-space: nowrap;
        }

        td {
            padding: 16px;
            border-bottom: 1px solid #f3f4f6;
            font-size: 14px;
            color: #374151;
        }

        tbody tr {
            transition: background 0.2s;
        }

        tbody tr:hover {
            background: #f9fafb;
        }

        .type-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .type-task {
            background: #dbeafe;
            color: #1e40af;
        }

        .type-requirement {
            background: #e0e7ff;
            color: #4338ca;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-submitted {
            background: #fef3c7;
            color: #92400e;
        }

        .status-approved {
            background: #d1fae5;
            color: #065f46;
        }

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            border: 1px solid #e5e7eb;
            background: white;
            cursor: pointer;
            text-decoration: none;
            position: relative;
        }

        .btn-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .btn-icon-view {
            color: #8b5cf6;
            border-color: #8b5cf6;
        }

        .btn-icon-view:hover {
            background: #8b5cf6;
            color: white;
        }

        .btn-icon-download {
            color: #2563eb;
            border-color: #2563eb;
        }

        .btn-icon-download:hover {
            background: #2563eb;
            color: white;
        }

        .btn-icon-approve {
            color: #10b981;
            border-color: #10b981;
        }

        .btn-icon-approve:hover {
            background: #10b981;
            color: white;
        }

        .btn-icon-reject {
            color: #f59e0b;
            border-color: #f59e0b;
        }

        .btn-icon-reject:hover {
            background: #f59e0b;
            color: white;
        }

        .btn-icon[data-tooltip]:hover::after {
            content: attr(data-tooltip);
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            background: #1f2937;
            color: white;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            white-space: nowrap;
            margin-bottom: 8px;
            z-index: 10;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #9ca3af;
        }

        .empty-state svg {
            width: 64px;
            height: 64px;
            margin: 0 auto 16px;
            opacity: 0.4;
        }

        .empty-state h3 {
            font-size: 18px;
            color: #6b7280;
            margin-bottom: 8px;
        }

        .empty-state p {
            font-size: 14px;
            color: #9ca3af;
        }

        /* Preview Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background-color: white;
            padding: 0;
            border-radius: 16px;
            max-width: 95%;
            width: 1200px;
            max-height: 90vh;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
            display: flex;
            flex-direction: column;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f9fafb;
        }

        .modal-title {
            font-size: 18px;
            font-weight: 700;
            color: #1f2937;
        }

        .close {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            border: 1px solid #e5e7eb;
            cursor: pointer;
            transition: all 0.2s;
        }

        .close:hover {
            background: #fee2e2;
            border-color: #ef4444;
            color: #ef4444;
        }

        .modal-body {
            padding: 24px;
            overflow-y: auto;
            flex: 1;
        }

        .preview-container {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 400px;
        }

        .preview-container img {
            max-width: 100%;
            max-height: 70vh;
            border-radius: 8px;
        }

        .preview-container iframe {
            width: 100%;
            height: 70vh;
            border: none;
            border-radius: 8px;
        }

        .file-info {
            background: #f9fafb;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 16px;
        }

        .file-info-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .file-info-item:last-child {
            border-bottom: none;
        }

        .file-info-label {
            font-weight: 600;
            color: #6b7280;
        }

        .file-info-value {
            color: #1f2937;
        }

        .unsupported-preview {
            text-align: center;
            padding: 60px 40px;
            color: #6b7280;
        }

        .unsupported-preview i {
            font-size: 48px;
            color: #9ca3af;
            margin-bottom: 16px;
            display: block;
        }

        .unsupported-preview h3 {
            font-size: 20px;
            color: #1f2937;
            margin-bottom: 12px;
            font-weight: 600;
        }

        .unsupported-preview p {
            color: #6b7280;
            line-height: 1.6;
        }

        .unsupported-preview .btn-cleanup {
            text-decoration: none;
        }

        .feedback-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
        }

        .feedback-modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .feedback-modal-box {
            background: white;
            border-radius: 16px;
            padding: 32px;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
        }

        .feedback-modal-box h3 {
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 8px;
        }

        .feedback-modal-box p {
            font-size: 14px;
            color: #64748b;
            margin-bottom: 20px;
        }

        .feedback-textarea {
            width: 100%;
            min-height: 120px;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            resize: vertical;
            margin-bottom: 20px;
            transition: border-color 0.2s;
            box-sizing: border-box;
        }

        .feedback-textarea:focus {
            outline: none;
            border-color: #f59e0b;
            box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.1);
        }

        .feedback-modal-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
        }

        .btn-send-feedback {
            padding: 10px 20px;
            background: #f59e0b;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-send-feedback:hover {
            background: #d97706;
        }

        .btn-cancel-feedback {
            padding: 10px 20px;
            background: #f1f5f9;
            color: #475569;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-cancel-feedback:hover {
            background: #e2e8f0;
        }

        @media (max-width: 1024px) {
            .dashboard-container {
                grid-template-columns: 1fr;
                grid-template-rows: auto auto 1fr;
            }

            .dashboard {
                grid-row: 1;
                grid-column: 1;
            }

            .welcome-header {
                grid-column: 1;
                grid-row: 2;
            }

            .main-content {
                grid-column: 1;
                grid-row: 3;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 16px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .content-card {
                padding: 20px;
            }

            th, td {
                padding: 12px 8px;
                font-size: 13px;
            }

            .action-buttons {
                flex-direction: column;
            }

            .modal-content {
                max-width: 95%;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php $nav_active = 'review-submissions'; include 'nav_sidebar.php'; ?>

        <!-- Header -->
        <header class="welcome-header">
            <div class="header-content">
                <div class="welcome-text">
                    <h1>Review Submissions</h1>
                    <span class="welcome-subtitle">Review and approve faculty requirements and task submissions</span>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Statistics Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Total Submissions</div>
                            <div class="stat-value"><?php echo $stats['total']; ?></div>
                        </div>
                        <div class="stat-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Pending Review</div>
                            <div class="stat-value"><?php echo $stats['pending']; ?></div>
                        </div>
                        <div class="stat-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"/>
                                <polyline points="12 6 12 12 16 14"/>
                            </svg>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Approved</div>
                            <div class="stat-value"><?php echo $stats['approved']; ?></div>
                        </div>
                        <div class="stat-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                <polyline points="22 4 12 14.01 9 11.01"/>
                            </svg>
                        </div>
                    </div>
                </div>
                <div class="stat-card" style="cursor:pointer;" onclick="switchTab('not-submitted')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Not Submitted</div>
                            <div class="stat-value" style="color:#ef4444;"><?php echo $not_submitted_count; ?></div>
                        </div>
                        <div class="stat-icon" style="background:rgba(239,68,68,0.15);color:#ef4444;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="8" x2="12" y2="12"/>
                                <line x1="12" y1="16" x2="12.01" y2="16"/>
                            </svg>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Alerts -->
            <?php if(isset($_GET['approved'])): ?>
                <div class="alert alert-success">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    Submission approved successfully!
                </div>
            <?php endif; ?>
            
            <?php if(isset($_GET['error'])): ?>
                <div class="alert alert-error">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="12"/>
                        <line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    Error: <?php 
                        $error = $_GET['error'];
                        echo $error === 'not_found' ? 'Submission not found.' : 
                             ($error === 'no_id' ? 'No submission ID provided.' :
                             ($error === 'approval_failed' ? 'Failed to approve submission.' :
                             ($error === 'missing_feedback' ? 'Please provide feedback before requesting resubmission.' : 'An error occurred.')));
                    ?>
                </div>
            <?php endif; ?>

            <?php if(isset($_GET['info']) && $_GET['info'] === 'already_approved'): ?>
                <div class="alert alert-info">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="16" x2="12" y2="12"/>
                        <line x1="12" y1="8" x2="12.01" y2="8"/>
                    </svg>
                    This submission is already approved.
                </div>
            <?php endif; ?>

            <?php if(isset($_GET['resubmit_requested'])): ?>
                <div class="alert alert-info">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
                    </svg>
                    Resubmission request sent to faculty!
                </div>
            <?php endif; ?>

            <!-- Tab Navigation -->
            <div class="content-card" id="submissions-table" style="padding:0; overflow:hidden;">
                <div style="display:flex; border-bottom:2px solid #f3f4f6; background:#fff; padding: 0 8px;">
                    <button id="tab-btn-submissions" onclick="switchTab('submissions')"
                        style="padding:16px 24px; background:transparent; border:none; border-bottom:3px solid #5b8def; color:#5b8def; font-weight:600; font-size:14px; cursor:pointer; transition:all 0.2s; margin-bottom:-2px; display:flex; align-items:center; gap:8px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        Faculty Submissions
                    </button>
                    <button id="tab-btn-not-submitted" onclick="switchTab('not-submitted')"
                        style="padding:16px 24px; background:transparent; border:none; border-bottom:3px solid transparent; color:#9ca3af; font-weight:600; font-size:14px; cursor:pointer; transition:all 0.2s; margin-bottom:-2px; display:flex; align-items:center; gap:8px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        Not Submitted Yet
                        <?php if($not_submitted_count > 0): ?>
                            <span style="background:#ef4444; color:#fff; border-radius:20px; padding:2px 9px; font-size:11px; font-weight:700;"><?php echo $not_submitted_count; ?></span>
                        <?php endif; ?>
                    </button>
                </div>

                <!-- ── TAB: SUBMISSIONS ── -->
                <div id="tab-submissions">
                <div class="card-header">
                    <h2 class="card-title">Faculty Submissions</h2>
                    <a href="cleanup_submissions.php" class="btn-cleanup">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="3 6 5 6 21 6"></polyline>
                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                        </svg>
                        Cleanup Old Files
                    </a>
                </div>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Faculty ID</th>
                                <th>Faculty Name</th>
                                <th>Requirement/Task</th>
                                <th>Submitted</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $has_results = false;
                            mysqli_data_seek($result, 0);
                            while($sub = mysqli_fetch_assoc($result)) { 
                                $has_results = true;
                                $file_ext = strtolower(pathinfo($sub['file_path'], PATHINFO_EXTENSION));
                            ?>
                            <tr>
                                <td>
                                    <span class="type-badge type-<?php echo $sub['submission_type']; ?>">
                                        <?php echo ucfirst($sub['submission_type']); ?>
                                    </span>
                                </td>
                                <td><strong><?php echo htmlspecialchars($sub['faculty_id']); ?></strong></td>
                                <td><?php echo htmlspecialchars($sub['faculty_name']); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($sub['requirement_name']); ?></strong>
                                    <?php if($sub['submission_type'] === 'requirement' && !empty($sub['course_number'])): ?>
                                    <br><small style="color:#64748b;">Course <?php echo (int)$sub['course_number']; ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y H:i', strtotime($sub['submission_date'])); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo htmlspecialchars($sub['status']); ?>">
                                        <?php echo ucfirst($sub['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-icon btn-icon-view" 
                                                data-tooltip="Preview"
                                                onclick="openPreview(<?php echo htmlspecialchars(json_encode([
                                                    'file_path' => $sub['file_path'],
                                                    'faculty_name' => $sub['faculty_name'],
                                                    'requirement_name' => $sub['requirement_name'],
                                                    'submission_date' => $sub['submission_date'],
                                                    'file_ext' => $file_ext
                                                ])); ?>)">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                                <circle cx="12" cy="12" r="3"/>
                                            </svg>
                                        </button>
                                        <a href="<?php echo htmlspecialchars($sub['file_path']); ?>" 
                                           target="_blank" 
                                           class="btn-icon btn-icon-download" 
                                           data-tooltip="Download">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                                <polyline points="7 10 12 15 17 10"/>
                                                <line x1="12" y1="15" x2="12" y2="3"/>
                                            </svg>
                                        </a>
                                        <?php if($sub['status'] !== 'approved'): ?>
                                            <form method="POST" action="approve_submission.php" style="display:inline;" onsubmit="return confirm('Approve this submission?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <input type="hidden" name="id" value="<?php echo $sub['id']; ?>">
                                                <button type="submit" class="btn-icon btn-icon-approve" data-tooltip="Approve">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <polyline points="20 6 9 17 4 12"/>
                                                    </svg>
                                                </button>
                                            </form>
                                            <button class="btn-icon btn-icon-reject"
                                                    data-tooltip="Request Resubmission"
                                                    onclick="openFeedbackModal(<?php echo $sub['id']; ?>, '<?php echo htmlspecialchars($sub['faculty_name'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($sub['requirement_name'], ENT_QUOTES); ?>')">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="1 4 1 10 7 10"/>
                                                    <path d="M3.51 15a9 9 0 1 0 .49-3.45"/>
                                                </svg>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php } ?>
                            <?php if(!$has_results): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                        </svg>
                                        <h3>No submissions yet</h3>
                                        <p>Faculty submissions will appear here once they submit requirements or tasks.</p>
                                    </div>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                </div><!-- end tab-submissions -->

                <!-- ── TAB: NOT SUBMITTED ── -->
                <div id="tab-not-submitted" style="display:none;">
                <div class="card-header">
                    <h2 class="card-title" style="color:#ef4444; display:flex; align-items:center; gap:8px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        Faculty Who Have Not Submitted Yet
                    </h2>
                </div>

                <?php
                // Search/filter for not-submitted tab
                $ns_search = isset($_GET['ns_search']) ? trim($_GET['ns_search']) : '';
                $ns_type   = isset($_GET['ns_type'])   ? trim($_GET['ns_type'])   : '';
                ?>
                <div style="padding:0 32px 20px; display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <form method="GET" action="" style="display:contents;" id="nsFilterForm">
                        <input type="hidden" name="tab" value="not-submitted">
                        <div style="position:relative; flex:1; min-width:220px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); pointer-events:none;">
                                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            </svg>
                            <input type="text" name="ns_search" value="<?php echo htmlspecialchars($ns_search); ?>"
                                placeholder="Search faculty or requirement…"
                                style="width:100%; padding:10px 14px 10px 38px; border-radius:10px; border:1.5px solid #e5e7eb; background:#fff; color:#374151; font-size:14px; outline:none; transition:border-color 0.2s; box-sizing:border-box;"
                                onfocus="this.style.borderColor='#5b8def'" onblur="this.style.borderColor='#e5e7eb'">
                        </div>
                        <div style="position:relative;">
                            <select name="ns_type"
                                style="appearance:none; -webkit-appearance:none; padding:10px 36px 10px 14px; border-radius:10px; border:1.5px solid #e5e7eb; background:#fff; color:#374151; font-size:14px; cursor:pointer; outline:none; transition:border-color 0.2s; min-width:130px;"
                                onfocus="this.style.borderColor='#5b8def'" onblur="this.style.borderColor='#e5e7eb'">
                                <option value="">All Types</option>
                                <option value="requirement" <?php if($ns_type==='requirement') echo 'selected'; ?>>Requirements</option>
                                <option value="task"        <?php if($ns_type==='task')        echo 'selected'; ?>>Tasks</option>
                            </select>
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2.5" style="position:absolute; right:12px; top:50%; transform:translateY(-50%); pointer-events:none;"><polyline points="6 9 12 15 18 9"/></svg>
                        </div>
                        <button type="submit" style="padding:10px 20px; background:#5b8def; color:white; border:none; border-radius:10px; font-size:14px; font-weight:600; cursor:pointer; transition:all 0.2s; white-space:nowrap;" onmouseover="this.style.background='#4a7de0'" onmouseout="this.style.background='#5b8def'">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align:-2px; margin-right:6px;"><line x1="4" y1="6" x2="20" y2="6"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="11" y1="18" x2="13" y2="18"/></svg>Filter
                        </button>
                        <?php if($ns_search || $ns_type): ?>
                            <a href="admin_review_submissions.php?tab=not-submitted" style="padding:10px 16px; background:#f3f4f6; color:#6b7280; border-radius:10px; text-decoration:none; font-size:14px; font-weight:500; transition:background 0.2s; white-space:nowrap;" onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Faculty ID</th>
                                <th>Faculty Name</th>
                                <th>Program</th>
                                <th>Requirement / Task</th>
                                <th>Due Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $ns_has_results = false;
                        if ($not_submitted_result) {
                            mysqli_data_seek($not_submitted_result, 0);
                            while ($ns = mysqli_fetch_assoc($not_submitted_result)) {
                                // Client-side filter
                                if ($ns_search && stripos($ns['faculty_name'].$ns['faculty_id'].$ns['item_title'], $ns_search) === false) continue;
                                if ($ns_type && $ns['item_type'] !== $ns_type) continue;
                                $ns_has_results = true;
                                $is_overdue = $ns['due_date'] && strtotime($ns['due_date']) < time();
                        ?>
                            <tr>
                                <td>
                                    <span class="type-badge type-<?php echo $ns['item_type']; ?>">
                                        <?php echo ucfirst($ns['item_type']); ?>
                                    </span>
                                </td>
                                <td><strong><?php echo htmlspecialchars($ns['faculty_id']); ?></strong></td>
                                <td><?php echo htmlspecialchars($ns['faculty_name']); ?></td>
                                <td><?php echo htmlspecialchars($ns['program'] ?? '—'); ?></td>
                                <td><strong><?php echo htmlspecialchars($ns['item_title']); ?></strong></td>
                                <td>
                                    <?php if($ns['due_date']): ?>
                                        <span style="<?php echo $is_overdue ? 'color:#ef4444; font-weight:600;' : ''; ?>">
                                            <?php echo date('M d, Y', strtotime($ns['due_date'])); ?>
                                            <?php if($is_overdue): ?> <span style="font-size:11px;">(Overdue)</span><?php endif; ?>
                                        </span>
                                    <?php else: ?>—<?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge" style="background:rgba(239,68,68,0.15); color:#ef4444; border:1px solid rgba(239,68,68,0.3);">
                                        Not Submitted
                                    </span>
                                </td>
                            </tr>
                        <?php
                            }
                        }
                        if (!$ns_has_results): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                            <polyline points="22 4 12 14.01 9 11.01"/>
                                        </svg>
                                        <h3>All caught up!</h3>
                                        <p>Everyone has submitted their requirements and tasks<?php echo ($ns_search||$ns_type) ? ' (for this filter)' : ''; ?>.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                </div><!-- end tab-not-submitted -->

            </div>
        </main>
    </div>

    <!-- Feedback / Resubmission Modal -->
    <div id="feedbackModal" class="feedback-modal">
        <div class="feedback-modal-box">
            <h3>↩ Request Resubmission</h3>
            <p id="feedbackSubtitle">Leave feedback for the faculty member explaining what needs to be changed.</p>
            <form method="POST" action="request_resubmission.php" id="feedbackForm">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="submission_id" id="feedbackSubmissionId">
                <textarea 
                    name="feedback" 
                    class="feedback-textarea" 
                    id="feedbackText"
                    placeholder="e.g. Please resubmit with complete signature on page 3..."
                    required></textarea>
                <div class="feedback-modal-actions">
                    <button type="button" class="btn-cancel-feedback" onclick="closeFeedbackModal()">Cancel</button>
                    <button type="submit" class="btn-send-feedback">
                        Send &amp; Notify Faculty
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Preview Modal -->
    <div id="previewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">File Preview</h3>
                <button class="close" onclick="closePreview()">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"/>
                        <line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="file-info" id="fileInfo"></div>
                <div class="preview-container" id="previewContainer"></div>
            </div>
        </div>
    </div>

    <script>
        // Tab switching
        function switchTab(tabName) {
            document.getElementById('tab-submissions').style.display    = tabName === 'submissions'    ? '' : 'none';
            document.getElementById('tab-not-submitted').style.display  = tabName === 'not-submitted'  ? '' : 'none';

            const subBtn = document.getElementById('tab-btn-submissions');
            const nsBtn  = document.getElementById('tab-btn-not-submitted');

            if (tabName === 'submissions') {
                subBtn.style.borderBottomColor = '#5b8def';
                subBtn.style.color             = '#5b8def';
                nsBtn.style.borderBottomColor  = 'transparent';
                nsBtn.style.color              = '#9ca3af';
            } else {
                nsBtn.style.borderBottomColor  = '#ef4444';
                nsBtn.style.color              = '#ef4444';
                subBtn.style.borderBottomColor = 'transparent';
                subBtn.style.color             = '#9ca3af';
            }
        }

        // Auto-activate tab from URL param
        (function() {
            const params = new URLSearchParams(window.location.search);
            if (params.get('tab') === 'not-submitted') switchTab('not-submitted');
        })();

        function openPreview(data) {
            const modal = document.getElementById('previewModal');
            const container = document.getElementById('previewContainer');
            const fileInfo = document.getElementById('fileInfo');
            const modalTitle = document.getElementById('modalTitle');
            
            modalTitle.textContent = data.requirement_name;
            
            fileInfo.innerHTML = `
                <div class="file-info-item">
                    <span class="file-info-label">Faculty:</span>
                    <span class="file-info-value">${data.faculty_name}</span>
                </div>
                <div class="file-info-item">
                    <span class="file-info-label">Submitted:</span>
                    <span class="file-info-value">${new Date(data.submission_date).toLocaleString('en-US', { 
                        month: 'numeric', 
                        day: 'numeric', 
                        year: 'numeric', 
                        hour: 'numeric', 
                        minute: '2-digit', 
                        hour12: true 
                    })}</span>
                </div>
                <div class="file-info-item">
                    <span class="file-info-label">File Type:</span>
                    <span class="file-info-value">${data.file_ext.toUpperCase()}</span>
                </div>
            `;
            
            const imageExts = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg'];
            const pdfExts = ['pdf'];
            const officeExts = ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'];
            const videoExts = ['mp4', 'webm', 'ogg', 'mov'];
            const textExts = ['txt', 'csv'];
            
            container.innerHTML = '';
            
            if (imageExts.includes(data.file_ext)) {
                container.innerHTML = `<img src="${data.file_path}" alt="Preview" onload="this.style.opacity=1" style="opacity:0; transition: opacity 0.3s;">`;
            } else if (pdfExts.includes(data.file_ext)) {
                container.innerHTML = `<iframe src="${data.file_path}#toolbar=1" onload="this.style.opacity=1" style="opacity:0; transition: opacity 0.3s;"></iframe>`;
            } else if (videoExts.includes(data.file_ext)) {
                container.innerHTML = `
                    <video controls style="max-width: 100%; max-height: 70vh; border-radius: 8px;">
                        <source src="${data.file_path}" type="video/${data.file_ext}">
                        Your browser does not support the video tag.
                    </video>
                `;
            } else if (officeExts.includes(data.file_ext)) {
                if (data.file_ext === 'docx' || data.file_ext === 'doc') {
                    container.innerHTML = `<iframe src="preview_document.php?file=${encodeURIComponent(data.file_path)}" onload="this.style.opacity=1" style="opacity:0; transition: opacity 0.3s;"></iframe>`;
                } else {
                    const fileIcons = {
                        'ppt': 'fa-file-powerpoint',
                        'pptx': 'fa-file-powerpoint',
                        'xls': 'fa-file-excel',
                        'xlsx': 'fa-file-excel'
                    };
                    const iconClass = fileIcons[data.file_ext] || 'fa-file-alt';
                    
                    container.innerHTML = `
                        <div class="unsupported-preview">
                            <i class="fas ${iconClass}" style="font-size: 64px; color: #5b8def; margin-bottom: 20px;"></i>
                            <h3>${data.file_ext.toUpperCase()} Document</h3>
                            <p style="margin-bottom: 8px;">Preview for ${data.file_ext.toUpperCase()} files is coming soon.</p>
                            <p style="color: #9ca3af; font-size: 13px; margin-bottom: 24px;">Click the button below to download and open in your office application.</p>
                            <div style="display: flex; gap: 12px; justify-content: center; flex-wrap: wrap;">
                                <a href="${data.file_path}" download class="btn-cleanup" style="margin: 0; display: inline-flex; background: #2563eb;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                        <polyline points="7 10 12 15 17 10"/>
                                        <line x1="12" y1="15" x2="12" y2="3"/>
                                    </svg>
                                    Download File
                                </a>
                                <a href="${data.file_path}" target="_blank" class="btn-cleanup" style="margin: 0; display: inline-flex; background: #10b981;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                                        <polyline points="15 3 21 3 21 9"></polyline>
                                        <line x1="10" y1="14" x2="21" y2="3"></line>
                                    </svg>
                                    Open in New Tab
                                </a>
                            </div>
                        </div>
                    `;
                }
            } else if (textExts.includes(data.file_ext)) {
                container.innerHTML = `<iframe src="${data.file_path}" style="background: white;"></iframe>`;
            } else {
                container.innerHTML = `
                    <div class="unsupported-preview">
                        <i class="fas fa-file-alt"></i>
                        <h3>Preview Not Available</h3>
                        <p style="margin-bottom: 24px;">This file type (${data.file_ext.toUpperCase()}) cannot be previewed in the browser.</p>
                        <a href="${data.file_path}" download class="btn-cleanup" style="margin: 0; display: inline-flex;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="7 10 12 15 17 10"/>
                                <line x1="12" y1="15" x2="12" y2="3"/>
                            </svg>
                            Download File
                        </a>
                    </div>
                `;
            }
            
            modal.classList.add('show');
        }
        
        function closePreview() {
            document.getElementById('previewModal').classList.remove('show');
        }

        function openFeedbackModal(submissionId, facultyName, requirementName) {
            document.getElementById('feedbackSubmissionId').value = submissionId;
            document.getElementById('feedbackSubtitle').textContent = 
                `Feedback for ${facultyName} — "${requirementName}"`;
            document.getElementById('feedbackText').value = '';
            document.getElementById('feedbackModal').classList.add('show');
        }

        function closeFeedbackModal() {
            document.getElementById('feedbackModal').classList.remove('show');
        }

        window.addEventListener('click', function(event) {
            const previewModal = document.getElementById('previewModal');
            const feedbackModal = document.getElementById('feedbackModal');
            if (event.target === previewModal) closePreview();
            if (event.target === feedbackModal) closeFeedbackModal();
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closePreview();
                closeFeedbackModal();
            }
        });

        // Auto-dismiss alerts after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 0.3s, transform 0.3s';
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(() => alert.remove(), 300);
                }, 5000);
            });
        });

                // Clean URL after showing alert (prevents re-show on refresh)
        if (window.history.replaceState) {
            const cleanUrl = window.location.pathname;
            window.history.replaceState({}, document.title, cleanUrl + '#submissions-table');
        }
    </script>
</body>
</html>

<?php mysqli_close($conn); ?>