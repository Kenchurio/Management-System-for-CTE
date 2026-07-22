<?php
require_once 'session_config.php';
include("database.php");
require_once("notification_helper.php");
require_once 'sms_helper.php';

// Check if user is logged in and is admin or secretary
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}
if(!in_array($_SESSION["role"] ?? '', ['admin', 'secretary'])){
    header("Location: dashboard.php");
    exit();
}
$user_role = $_SESSION["role"];

// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success_message = "";
$error_message = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token. Please reload the page and try again.";
    } else {
        $selected_requirements = isset($_POST['selected_requirements']) ? json_decode($_POST['selected_requirements'], true) : [];
        $academic_year = isset($_POST['academic_year']) ? mysqli_real_escape_string($conn, $_POST['academic_year']) : '';
        $semester = isset($_POST['semester']) ? mysqli_real_escape_string($conn, $_POST['semester']) : '';
        
        if(empty($selected_requirements)) {
            $error_message = "Please select at least one requirement to add.";
        } elseif(empty($academic_year)) {
            $error_message = "Please select an academic year.";
        } elseif(empty($semester)) {
            $error_message = "Please select a semester.";
        } else {
            // Group requirements by their deadline date
            $deadline_groups = [];
            foreach($selected_requirements as $req) {
                $deadline_date = $req['deadline'];
                if (!isset($deadline_groups[$deadline_date])) {
                    $deadline_groups[$deadline_date] = [];
                }
                $deadline_groups[$deadline_date][] = $req;
            }
            
            $total_success = 0;
            $total_failed = 0;
            
            foreach($deadline_groups as $deadline_date => $requirements) {
                $deadline_date_escaped = mysqli_real_escape_string($conn, $deadline_date);
                $description = '';
                $status = 'pending';
                
                $group_stmt = $conn->prepare("INSERT INTO deadline_requirement_groups (academic_year, semester, deadline_date, description, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $group_stmt->bind_param("sssss", $academic_year, $semester, $deadline_date_escaped, $description, $status);
                
                if($group_stmt->execute()) {
                    $group_id = $group_stmt->insert_id;
                    $success_count = 0;
                    $failed_count = 0;
                    
                    foreach($requirements as $req) {
                        $requirement_name = mysqli_real_escape_string($conn, $req['name']);
                        $req_deadline_date = mysqli_real_escape_string($conn, $req['deadline']);
                        $req_description = mysqli_real_escape_string($conn, $req['description']);
                        $requirement_library_id = isset($req['library_id']) ? (int)$req['library_id'] : null;
                        
                        $insert_stmt = $conn->prepare("INSERT INTO requirements_deadlines (requirement_name, requirement_library_id, deadline_date, description, academic_year, semester, group_id, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");
                        $insert_stmt->bind_param("sissssi", $requirement_name, $requirement_library_id, $req_deadline_date, $req_description, $academic_year, $semester, $group_id);
                        
                        if($insert_stmt->execute()) {
                            $deadline_id = $insert_stmt->insert_id;
                            // createDeadlineNotification already sends one SMS blast to all faculty — no extra call needed
                            createDeadlineNotification($conn, $deadline_id, $requirement_name, $req_deadline_date, $req_description);

                            $success_count++;
                        
                        } else {
                            $failed_count++;
                        }
                        $insert_stmt->close();
                    }
                    
                    $total_success += $success_count;
                    $total_failed += $failed_count;
                } else {
                    $total_failed += count($requirements);
                }
                $group_stmt->close();
            }
            
            if($total_success > 0 && $total_failed == 0) {
                $_SESSION['success_message'] = "{$total_success} deadline(s) added successfully for {$academic_year} ({$semester} Semester) and notifications sent to all faculty!";
                header("Location: manage_deadlines.php?year=" . urlencode($academic_year) . "&semester=" . urlencode($semester));
                exit();
            } elseif($total_success > 0 && $total_failed > 0) {
                $error_message = "{$total_success} deadline(s) added, but {$total_failed} failed.";
            } else {
                $error_message = "Failed to add deadlines.";
            }
        }
    }
}

// Fetch requirement library from database
$library_query = "SELECT * FROM requirement_library ORDER BY requirement_name ASC";
$library_result = mysqli_query($conn, $library_query);
$library_items = [];
while($row = mysqli_fetch_assoc($library_result)) {
    $library_items[] = $row;
}

// Generate academic years
$current_year = date('Y');
$current_month = date('n');
$base_year = ($current_month >= 7) ? $current_year : $current_year - 1;

$academic_years = [];
for($i = -2; $i <= 5; $i++) {
    $start_year = $base_year + $i;
    $end_year = $start_year + 1;
    $academic_years[] = "{$start_year}-{$end_year}";
}

$default_year = "{$base_year}-" . ($base_year + 1);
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
    <link rel="stylesheet" href="manage_deadlines.css">
    <title>Add Deadlines</title>
    <style>
        /* ── page layout ── */
        .main-content {
            flex: 1;
            padding: 40px 32px;
            overflow-y: auto;
        }

        .page-header { margin-bottom: 32px; }
        .page-header h1 { font-size: 28px; font-weight: 700; color: #0f172a; margin-bottom: 6px; }
        .page-header p  { color: #64748b; font-size: 14px; }

        .form-container {
            background: #fff;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
            border: 1px solid #e2e8f0;
        }

        /* ── year / semester section ── */
        .year-section {
            background: linear-gradient(135deg,rgba(59,130,246,.05),rgba(139,92,246,.05));
            border: 2px solid #3b82f6;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 32px;
        }
        .year-section h3 {
            font-size: 16px; font-weight: 700; color: #3b82f6;
            margin-bottom: 16px; display: flex; align-items: center; gap: 8px;
        }
        .year-select, .semester-select {
            width: 100%; padding: 14px 16px;
            background: #fff; border: 2px solid #e2e8f0; border-radius: 10px;
            font-size: 15px; font-weight: 600; color: #0f172a;
            cursor: pointer; transition: all .2s; margin-bottom: 12px;
        }
        .year-select:focus, .semester-select:focus {
            outline: none; border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }

        /* ── two-column drag-drop layout ── */
        .drag-drop-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 32px;
        }

        /* ── left panel: add to library ── */
        .add-requirement-section {
            background: linear-gradient(135deg,rgba(59,130,246,.05),rgba(96,165,250,.05));
            border: 2px solid #3b82f6;
            border-radius: 12px;
            padding: 24px;
        }
        .add-requirement-section h3 {
            font-size: 16px; font-weight: 700; color: #2563eb;
            margin-bottom: 16px; display: flex; align-items: center; gap: 8px;
        }
        .add-requirement-section h3 svg { width: 18px; height: 18px; }

        .add-requirement-form {
            display: flex; gap: 12px; align-items: center; margin-bottom: 20px;
        }
        .add-requirement-form input {
            flex: 1; padding: 12px 16px;
            background: #fff; border: 2px solid #e2e8f0; border-radius: 10px;
            font-size: 14px; font-weight: 500; color: #0f172a; transition: all .2s;
        }
        .add-requirement-form input:focus {
            outline: none; border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }
        .add-btn {
            padding: 12px 24px;
            background: linear-gradient(135deg,#3b82f6,#2563eb);
            color: #fff; border: none; border-radius: 10px;
            font-size: 14px; font-weight: 600; cursor: pointer;
            transition: all .2s; box-shadow: 0 2px 8px rgba(59,130,246,.25);
            white-space: nowrap;
        }
        .add-btn:hover {
            background: linear-gradient(135deg,#2563eb,#1d4ed8);
            transform: translateY(-2px); box-shadow: 0 6px 16px rgba(59,130,246,.35);
        }
        .add-btn:disabled { opacity: .5; cursor: not-allowed; transform: none; }

        /* ── library list inside left panel ── */
        .library-section {
            background: #f8fafc; border: 2px dashed #cbd5e1;
            border-radius: 12px; padding: 20px;
            max-height: 400px; overflow-y: auto;
        }
        .library-header {
            font-size: 14px; font-weight: 600; color: #64748b;
            margin-bottom: 16px; text-transform: uppercase; letter-spacing: .5px;
        }
        .library-item {
            background: #fff; border: 2px solid #e2e8f0; border-radius: 10px;
            padding: 14px 16px; margin-bottom: 10px; cursor: move;
            transition: all .2s; display: flex; align-items: center; gap: 12px;
        }
        .library-item:hover {
            border-color: #3b82f6; box-shadow: 0 2px 8px rgba(59,130,246,.15);
            transform: translateX(4px);
        }
        .library-item.dragging { opacity: .5; transform: scale(.95); }
        .drag-icon { color: #94a3b8; flex-shrink: 0; }
        .library-item-name { flex: 1; font-size: 14px; font-weight: 500; color: #1e293b; }
        .library-item-actions {
            display: flex; gap: 6px; margin-left: auto;
            opacity: 0; transition: opacity .2s;
        }
        .library-item:hover .library-item-actions { opacity: 1; }
        .library-action-btn {
            background: transparent; border: none; padding: 6px;
            border-radius: 6px; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: all .2s;
        }
        .library-action-btn.edit-btn { color: #3b82f6; }
        .library-action-btn.edit-btn:hover { background: rgba(59,130,246,.1); color: #2563eb; }
        .library-action-btn.delete-library-btn { color: #ef4444; }
        .library-action-btn.delete-library-btn:hover { background: rgba(239,68,68,.1); color: #dc2626; }
        .library-empty { text-align: center; padding: 40px 20px; color: #94a3b8; font-size: 13px; }

        /* ── RIGHT panel: drop zone ──
           NOTE: intentionally NOT named .requirements-list to avoid
           collision with the same class used in manage_deadlines.css
           for the card list component and the sidebar nav link.       */
        .drop-zone {
            background: #f8fafc; border: 2px dashed #cbd5e1;
            border-radius: 12px; padding: 24px; min-height: 400px;
        }
        .drop-zone.drag-over {
            background: rgba(59,130,246,.05); border-color: #3b82f6;
            box-shadow: inset 0 0 0 2px rgba(59,130,246,.2);
        }
        .drop-zone-header {
            font-size: 16px; font-weight: 600; color: #0f172a;
            margin-bottom: 20px; display: flex; align-items: center; gap: 8px;
        }

        /* ── requirement cards inside drop zone ── */
        .requirement-card {
            background: #fff; border: 2px solid #e2e8f0;
            border-radius: 12px; padding: 20px; margin-bottom: 16px;
            transition: all .2s;
        }
        .requirement-card:hover { border-color: #3b82f6; box-shadow: 0 4px 12px rgba(59,130,246,.15); }
        .requirement-card-header {
            display: flex; justify-content: space-between;
            align-items: start; margin-bottom: 16px;
        }
        .requirement-card h4 {
            font-size: 15px; font-weight: 600; color: #0f172a;
            flex: 1; display: flex; align-items: center; gap: 8px;
        }
        .delete-btn {
            background: #fee2e2; color: #dc2626; border: none;
            padding: 8px 14px; border-radius: 8px;
            font-size: 12px; font-weight: 600; cursor: pointer; transition: all .2s;
        }
        .delete-btn:hover { background: #dc2626; color: #fff; transform: scale(1.05); }

        .form-input, .form-textarea {
            width: 100%; padding: 12px 16px;
            background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 10px;
            font-size: 14px; color: #1e293b; transition: all .2s;
            font-family: 'Inter', sans-serif; margin-bottom: 12px;
        }
        .form-input:focus, .form-textarea:focus {
            outline: none; border-color: #3b82f6;
            background: #fff; box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }
        .form-textarea { min-height: 80px; resize: vertical; }

        /* ── empty state inside drop zone ── */
        .drop-zone-empty {
            text-align: center; padding: 60px 20px;
            color: #94a3b8; font-size: 14px;
        }
        .drop-zone-empty svg { width: 64px; height: 64px; margin-bottom: 16px; opacity: .4; }
        .drop-zone-empty p { font-size: 15px; font-weight: 500; }

        /* ── form actions ── */
        .form-actions {
            display: flex; gap: 12px;
            padding-top: 24px; border-top: 2px solid #e2e8f0;
        }
        .btn-submit {
            padding: 14px 28px;
            background: linear-gradient(135deg,#3b82f6,#2563eb);
            color: #fff; border: none; border-radius: 10px;
            font-size: 15px; font-weight: 600; cursor: pointer;
            transition: all .2s; box-shadow: 0 2px 8px rgba(59,130,246,.3);
            display: flex; align-items: center; gap: 8px;
        }
        .btn-submit:hover:not(:disabled) {
            background: linear-gradient(135deg,#2563eb,#1d4ed8);
            transform: translateY(-2px); box-shadow: 0 6px 16px rgba(59,130,246,.4);
        }
        .btn-submit:disabled { opacity: .5; cursor: not-allowed; transform: none; }
        .btn-cancel {
            padding: 14px 28px; background: #f8fafc; color: #475569;
            border: 1px solid #e2e8f0; border-radius: 10px;
            font-size: 15px; font-weight: 600; text-decoration: none;
            cursor: pointer; transition: all .2s;
            display: inline-flex; align-items: center;
        }
        .btn-cancel:hover { background: #e2e8f0; color: #0f172a; }

        /* ── alerts ── */
        .alert {
            padding: 16px; border-radius: 10px; margin-bottom: 24px;
            font-size: 14px; display: flex; align-items: center; gap: 12px;
        }
        .alert-error {
            background: rgba(239,68,68,.1); color: #dc2626;
            border: 1px solid rgba(239,68,68,.2);
        }

        /* ── info box ── */
        .info-box {
            background: rgba(59,130,246,.05);
            border: 1px solid rgba(59,130,246,.2);
            border-radius: 10px; padding: 16px; margin-bottom: 24px;
            display: flex; align-items: start; gap: 12px;
        }
        .info-box p { color: #1e40af; font-size: 13px; margin: 0; line-height: 1.6; }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 1024px) { .drag-drop-container { grid-template-columns: 1fr; } }
        @media (max-width: 768px) {
            .add-requirement-form { flex-direction: column; }
            .add-btn { width: 100%; }
            .main-content { padding: 20px 16px; }
        }
    </style>
</head>
<body>
    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle" id="mobileMenuToggle">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"></line>
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <line x1="3" y1="18" x2="21" y2="18"></line>
        </svg>
    </button>

    <div class="manage-deadlines-container">
        <!-- Sidebar -->
        <?php $nav_active = 'manage-deadlines'; include 'nav_sidebar.php'; ?>

        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>Add Deadlines</h1>
                <p>Select academic year, semester, and drag requirements from library or add new ones</p>
            </div>

            <div class="form-container">
                <?php if(!empty($error_message)): ?>
                    <div class="alert alert-error">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="15" y1="9" x2="9" y2="15"></line>
                            <line x1="9" y1="9" x2="15" y2="15"></line>
                        </svg>
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <div class="info-box">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" style="width:20px;height:20px;color:#3b82f6;flex-shrink:0;margin-top:2px">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
                    </svg>
                    <p><strong>Tip:</strong> Select the academic year and semester first, then either drag requirements from your library or add new ones. The library is shared across all academic years.</p>
                </div>

                <form method="POST" action="" id="deadline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="selected_requirements" id="selected-requirements-input">

                    <div class="year-section">
                        <h3>
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" style="width:20px;height:20px">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                            </svg>
                            Academic Year &amp; Semester
                        </h3>
                        <select name="academic_year" id="academic-year" class="year-select" required>
                            <option value="">Select Academic Year</option>
                            <?php foreach($academic_years as $year): ?>
                                <option value="<?php echo htmlspecialchars($year); ?>" <?php echo ($year == $default_year) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($year); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select name="semester" id="semester" class="semester-select" required>
                            <option value="">Select Semester</option>
                            <option value="1st">1st Semester</option>
                            <option value="2nd">2nd Semester</option>
                        </select>
                    </div>

                    <div class="drag-drop-container">
                        <!-- LEFT: library -->
                        <div class="add-requirement-section">
                            <h3>
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                Add to Library
                            </h3>
                            <div class="add-requirement-form" style="flex-direction:column;gap:8px;">
                                <input type="text" id="new-req-name" placeholder="Enter requirement name..." maxlength="100">
                                <select id="new-req-category" style="padding:10px 12px;border:2px solid #e2e8f0;border-radius:8px;font-size:14px;color:#1e293b;background:#f8fafc;cursor:pointer;transition:border-color .2s;">
                                    <option value="">— Select Strategic Activity —</option>
                                    <option value="SA1_instructional_materials">SA1: Instructional Materials</option>
                                    <option value="SA2_classroom_instruction"  >SA2: Classroom Instruction</option>
                                    <option value="SA4_assessment"             >SA4: Assessment Activities</option>
                                </select>
                                <button type="button" class="add-btn" onclick="addToLibrary()" id="add-to-library-btn">Add</button>
                            </div>
                            <div class="library-section" id="library-section">
                                <div class="library-header">Requirements Library (Drag to Use)</div>
                                <div id="library-container"></div>
                            </div>
                        </div>

                        <!-- RIGHT: drop zone (class renamed to avoid clash with manage_deadlines.css) -->
                        <div class="drop-zone" id="requirements-list">
                            <div class="drop-zone-header">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" style="width:20px;height:20px">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                                </svg>
                                Selected Requirements (<span id="count">0</span>)
                            </div>
                            <div id="requirements-container">
                                <div class="drop-zone-empty">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                    </svg>
                                    <p>Drag requirements from the library or add new ones above</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-submit" id="submit-btn" disabled>
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"></path>
                                <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                <polyline points="7 3 7 8 15 8"></polyline>
                            </svg>
                            Add Requirements
                        </button>
                        <a href="manage_deadlines.php" class="btn-cancel">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        const CATEGORY_LABELS = {
            'SA1_instructional_materials': { label: 'SA1', color: '#3b82f6' },
            'SA2_classroom_instruction':   { label: 'SA2', color: '#8b5cf6' },
            'SA4_assessment':              { label: 'SA4', color: '#f59e0b' },
        };



        const CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;

        let requirements = [];
        let libraryItems = <?php echo json_encode($library_items); ?>;

        function renderLibrary() {
            const container = document.getElementById('library-container');
            if (libraryItems.length === 0) {
                container.innerHTML = '<div class="library-empty">No requirements in library yet. Add some above!</div>';
                return;
            }
            container.innerHTML = libraryItems.map(item => {
                const cat = item.category ? CATEGORY_LABELS[item.category] : null;
                const badge = cat
                    ? `<span style="font-size:11px;font-weight:700;padding:2px 7px;border-radius:10px;background:${cat.color}20;color:${cat.color};margin-left:6px;flex-shrink:0;">${cat.label}</span>`
                    : `<span style="font-size:11px;font-weight:600;padding:2px 7px;border-radius:10px;background:#f1f5f9;color:#94a3b8;margin-left:6px;flex-shrink:0;">Unset</span>`;
                return `
                <div class="library-item" draggable="true" data-id="${item.id}" data-name="${escapeAttr(item.requirement_name)}" data-category="${escapeAttr(item.category || '')}" >
                    <svg class="drag-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                    <span class="library-item-name" style="display:flex;align-items:center;flex-wrap:wrap;gap:4px;">${escapeHtml(item.requirement_name)}${badge}</span>
                    <div class="library-item-actions">
                        <button type="button" class="library-action-btn edit-btn" onclick="editLibraryItem(event, ${item.id})" title="Edit">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                            </svg>
                        </button>
                        <button type="button" class="library-action-btn delete-library-btn" onclick="deleteLibraryItem(event, ${item.id})" title="Delete">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="3 6 5 6 21 6"></polyline>
                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                            </svg>
                        </button>
                    </div>
                </div>
            `}).join('');

            container.querySelectorAll('.library-item').forEach(item => {
                item.addEventListener('dragstart', handleDragStart);
                item.addEventListener('dragend', handleDragEnd);
            });
        }

        async function addToLibrary() {
            const input    = document.getElementById('new-req-name');
            const catSel   = document.getElementById('new-req-category');
            const name     = input.value.trim();
            const category = catSel.value || null;
            const addBtn   = document.getElementById('add-to-library-btn');
            if (!name)     { alert('Please enter a requirement name'); return; }
            if (!category) { alert('Please select a Strategic Activity category'); return; }
            addBtn.disabled = true;
            addBtn.textContent = 'Adding...';
            try {
                const formData = new FormData();
                formData.append('requirement_name', name);
                formData.append('category', category);
                formData.append('csrf_token', CSRF_TOKEN);
                const response = await fetch('add_requirement_to_library.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    libraryItems.push({ id: result.id, requirement_name: result.name, category: result.category });
                    input.value = '';
                    catSel.value = '';
                    renderLibrary();
                } else {
                    alert(result.message || 'Failed to add requirement to library');
                }
            } catch (error) {
                console.error('Error:', error);
                alert('An error occurred while adding the requirement');
            } finally {
                addBtn.disabled = false;
                addBtn.textContent = 'Add';
            }
        }

        async function editLibraryItem(event, id) {
            event.stopPropagation();
            const item = libraryItems.find(i => i.id == id);
            if (!item) return;

            // Build a simple edit modal overlay
            const overlay = document.createElement('div');
            overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;';
            overlay.innerHTML = `
                <div style="background:#fff;border-radius:16px;padding:28px;width:420px;max-width:90%;box-shadow:0 20px 60px rgba(0,0,0,.3);">
                    <h3 style="margin:0 0 16px;font-size:18px;color:#0f172a;">Edit Requirement</h3>
                    <label style="display:block;font-size:13px;font-weight:600;color:#64748b;margin-bottom:6px;">Requirement Name</label>
                    <input id="edit-req-name" value="${escapeAttr(item.requirement_name)}" style="width:100%;padding:10px 12px;border:2px solid #e2e8f0;border-radius:8px;font-size:14px;box-sizing:border-box;margin-bottom:14px;">
                    <label style="display:block;font-size:13px;font-weight:600;color:#64748b;margin-bottom:6px;">Strategic Activity</label>
                    <select id="edit-req-category" style="width:100%;padding:10px 12px;border:2px solid #e2e8f0;border-radius:8px;font-size:14px;box-sizing:border-box;margin-bottom:20px;">
                        <option value="">— Select Strategic Activity —</option>
                        <option value="SA1_instructional_materials" ${item.category==='SA1_instructional_materials'?'selected':''}>SA1: Instructional Materials</option>
                        <option value="SA2_classroom_instruction"   ${item.category==='SA2_classroom_instruction'?'selected':''}>SA2: Classroom Instruction</option>
                        <option value="SA4_assessment"              ${item.category==='SA4_assessment'?'selected':''}>SA4: Assessment Activities</option>
                    </select>
                    <div style="display:flex;gap:10px;justify-content:flex-end;">
                        <button id="edit-cancel-btn" style="padding:10px 20px;background:#f1f5f9;color:#475569;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;">Cancel</button>
                        <button id="edit-save-btn"   style="padding:10px 20px;background:#3b82f6;color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;">Save Changes</button>
                    </div>
                </div>
            `;
            document.body.appendChild(overlay);
            document.getElementById('edit-req-name').focus();

            document.getElementById('edit-cancel-btn').onclick = () => overlay.remove();
            overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });

            document.getElementById('edit-save-btn').onclick = async () => {
                const newName    = document.getElementById('edit-req-name').value.trim();
                const newCatSel  = document.getElementById('edit-req-category');
                const newCat     = newCatSel.value || null;
                const newWeight  = newCat ? (CATEGORY_WEIGHTS[newCat] || null) : null;
                if (!newName)   { alert('Requirement name cannot be empty'); return; }
                if (!newCat)    { alert('Please select a Strategic Activity'); return; }
                try {
                    const formData = new FormData();
                    formData.append('id', id);
                    formData.append('requirement_name', newName);
                    formData.append('category', newCat);
                    formData.append('csrf_token', CSRF_TOKEN);
                    const response = await fetch('edit_requirement.php', { method: 'POST', body: formData });
                    const result   = await response.json();
                    if (result.success) {
                        item.requirement_name = newName;
                        item.category         = newCat;
                                                overlay.remove();
                        renderLibrary();
                        requirements.forEach(req => {
                            if (String(req.library_id) === String(id)) req.name = newName;
                        });
                        renderRequirements();
                    } else {
                        alert(result.message || 'Failed to update requirement');
                    }
                } catch (error) {
                    console.error('Error:', error);
                    alert('An error occurred while updating the requirement');
                }
            };
        }

        async function deleteLibraryItem(event, id) {
            event.stopPropagation();
            const item = libraryItems.find(i => i.id == id);
            if (!item) return;
            if (!confirm(`Are you sure you want to delete "${item.requirement_name}" from your library?`)) return;
            try {
                const formData = new FormData();
                formData.append('id', id);
                formData.append('csrf_token', CSRF_TOKEN);
                const response = await fetch('delete_requirements.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    libraryItems = libraryItems.filter(i => i.id != id);
                    renderLibrary();
                } else {
                    alert(result.message || 'Failed to delete requirement');
                }
            } catch (error) {
                console.error('Error:', error);
                alert('An error occurred while deleting the requirement');
            }
        }

        document.getElementById('new-req-name').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); addToLibrary(); }
        });

        function getAcademicYearRange() {
    const academicYear = document.getElementById('academic-year').value;
    const semester    = document.getElementById('semester').value;
    if (!academicYear || !semester) return null;
    const [startYear, endYear] = academicYear.split('-').map(Number);

    // Use today as the minimum so secretaries can set deadlines from now,
    // even if the semester hasn't officially started yet.
    const today = new Date().toISOString().split('T')[0];

    let semesterMin, semesterMax;
    if (semester === '1st')     { semesterMin = `${startYear}-08-01`; semesterMax = `${startYear}-12-31`; }
    else if (semester === '2nd')     { semesterMin = `${endYear}-01-01`;   semesterMax = `${endYear}-05-31`;   }
    else if (semester === 'Midyear') { semesterMin = `${endYear}-05-01`;   semesterMax = `${endYear}-07-31`;   }
    else return null;

    // Allow picking from today OR the semester start, whichever is earlier
    const min = today < semesterMin ? today : semesterMin;

    return { min, max: semesterMax };
}

        function handleDragStart(e) {
            e.currentTarget.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'copy';
            e.dataTransfer.setData('text/plain', JSON.stringify({
                id:   e.currentTarget.dataset.id,
                name: e.currentTarget.dataset.name
            }));
        }
        function handleDragEnd(e) { e.currentTarget.classList.remove('dragging'); }

        const dropZone = document.getElementById('requirements-list');

        dropZone.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'copy';
            this.classList.add('drag-over');
        });
        dropZone.addEventListener('dragleave', function(e) {
            if (e.target === this) this.classList.remove('drag-over');
        });
        dropZone.addEventListener('drop', function(e) {
            e.preventDefault();
            this.classList.remove('drag-over');
            try {
                const data = JSON.parse(e.dataTransfer.getData('text/plain'));
                addRequirement(data.name, data.id);
            } catch (err) { console.error('Drop error:', err); }
        });

        function addRequirement(name, libraryId = null) {
            const exists = requirements.find(req => req.name.toLowerCase() === name.toLowerCase());
            if (exists) { alert('This requirement has already been added'); return; }
            const yearRange = getAcademicYearRange();
            if (!yearRange) { alert('Please select an academic year and semester first'); return; }
            requirements.push({ id: Date.now(), name, library_id: libraryId, deadline: yearRange.min, description: '' });
            renderRequirements();
        }

        function removeRequirement(id) {
            requirements = requirements.filter(req => req.id !== id);
            renderRequirements();
        }

        function updateRequirement(id, field, value) {
            const req = requirements.find(r => r.id === id);
            if (req) { req[field] = value; updateSubmitButton(); }
        }

        function renderRequirements() {
            const container = document.getElementById('requirements-container');
            document.getElementById('count').textContent = requirements.length;

            if (requirements.length === 0) {
                container.innerHTML = `
                    <div class="drop-zone-empty">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                        </svg>
                        <p>Drag requirements from the library or add new ones above</p>
                    </div>`;
                updateSubmitButton();
                return;
            }

            const yearRange = getAcademicYearRange();
            container.innerHTML = requirements.map(req => `
                <div class="requirement-card" style="animation:slideIn .3s ease">
                    <div class="requirement-card-header">
                        <h4>
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="16" y1="13" x2="8" y2="13"></line>
                                <line x1="16" y1="17" x2="8" y2="17"></line>
                            </svg>
                            ${escapeHtml(req.name)}
                        </h4>
                        <button type="button" class="delete-btn" onclick="removeRequirement(${req.id})">Remove</button>
                    </div>
                    <input
                        type="date"
                        class="form-input"
                        value="${req.deadline}"
                        min="${yearRange ? yearRange.min : ''}"
                        max="${yearRange ? yearRange.max : ''}"
                        onchange="updateRequirement(${req.id}, 'deadline', this.value)"
                        required
                    >
                    <textarea
                        class="form-textarea"
                        placeholder="Description (optional)"
                        onchange="updateRequirement(${req.id}, 'description', this.value)"
                        maxlength="500"
                    >${escapeHtml(req.description)}</textarea>
                </div>
            `).join('');

            updateSubmitButton();
        }

        function updateSubmitButton() {
            const yearSelected     = document.getElementById('academic-year').value;
            const semesterSelected = document.getElementById('semester').value;
            const allValid = requirements.length > 0
                          && requirements.every(req => req.deadline)
                          && yearSelected && semesterSelected;
            document.getElementById('submit-btn').disabled = !allValid;
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text || '';
            return div.innerHTML;
        }
        function escapeAttr(text) {
            return (text || '')
                .replace(/&/g,'&amp;').replace(/"/g,'&quot;')
                .replace(/'/g,'&#39;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        }

        document.getElementById('academic-year').addEventListener('change', function() {
            updateSubmitButton(); renderRequirements();
        });
        document.getElementById('semester').addEventListener('change', function() {
            updateSubmitButton(); renderRequirements();
        });

        document.getElementById('deadline-form').addEventListener('submit', function(e) {
            const yearSelected     = document.getElementById('academic-year').value;
            const semesterSelected = document.getElementById('semester').value;
            if (!yearSelected)     { e.preventDefault(); alert('Please select an academic year'); return; }
            if (!semesterSelected) { e.preventDefault(); alert('Please select a semester'); return; }
            if (requirements.length === 0) { e.preventDefault(); alert('Please add at least one requirement'); return; }
            const invalidReqs = requirements.filter(req => !req.deadline);
            if (invalidReqs.length > 0) { e.preventDefault(); alert('Please set deadlines for all requirements'); return; }
            document.getElementById('selected-requirements-input').value = JSON.stringify(requirements);
        });

        // Mobile sidebar
        const mobileMenuToggle = document.getElementById('mobileMenuToggle');
        const sidebar          = document.getElementById('sidebar');
        if (mobileMenuToggle && sidebar) {
            mobileMenuToggle.addEventListener('click', () => sidebar.classList.toggle('active'));
            document.addEventListener('click', (e) => {
                if (window.innerWidth <= 768 && !sidebar.contains(e.target) && !mobileMenuToggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            renderLibrary();
            renderRequirements();
        });
    </script>
</body>
</html>