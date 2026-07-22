<?php
require_once 'session_config.php';
include("database.php");
require_once("notification_helper.php");

if(!isset($_SESSION["user_id"]) || $_SESSION["role"] !== 'admin'){
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION["user_id"];
$stmt = $conn->prepare("SELECT firstname FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$firstname = $row['firstname'] ?? 'Admin';
$stmt->close();

$success_message = "";
$error_message = "";

$faculty_query = "SELECT faculty_id, firstname, lastname FROM users WHERE role = 'faculty' ORDER BY lastname, firstname";
$faculty_result = mysqli_query($conn, $faculty_query);

function calculatePriority($due_date) {
    $today = new DateTime();
    $today->setTime(0, 0, 0);
    $dueDate = new DateTime($due_date);
    $dueDate->setTime(0, 0, 0);
    $interval = $today->diff($dueDate);
    $days_until_due = (int)$interval->format('%r%a');
    if ($days_until_due < 0) return 'HIGH';
    elseif ($days_until_due <= 7) return 'HIGH';
    elseif ($days_until_due <= 14) return 'MODERATE';
    else return 'LOW';
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token. Please reload the page and try again.";
    } else {
    $faculty_ids = isset($_POST['faculty_id']) ? $_POST['faculty_id'] : [];
    $title = $_POST['title'];
    $description = $_POST['description'];
    $due_date = $_POST['due_date'];
    $custom_message = $_POST['custom_message'];
    $priority = calculatePriority($due_date);

    if(empty($faculty_ids)) {
        $error_message = "Please select at least one faculty member.";
    } else {
        $success_count = 0;
        $failed_count = 0;

        foreach($faculty_ids as $faculty_id) {
            $faculty_stmt = $conn->prepare("SELECT firstname, lastname, program FROM users WHERE faculty_id = ?");
            $faculty_stmt->bind_param("s", $faculty_id);
            $faculty_stmt->execute();
            $faculty_result_data = $faculty_stmt->get_result();
            $faculty_data = $faculty_result_data->fetch_assoc();
            $faculty_name = $faculty_data['firstname'] . ' ' . $faculty_data['lastname'];
            $program = !empty($faculty_data['program']) ? $faculty_data['program'] : 'General';
            $faculty_stmt->close();

            $insert_stmt = $conn->prepare("INSERT INTO tasks (faculty_id, faculty_name, title, description, priority, status, due_date, program, custom_message, created_at) VALUES (?, ?, ?, ?, ?, 'Pending', ?, ?, ?, NOW())");
            $insert_stmt->bind_param("ssssssss", $faculty_id, $faculty_name, $title, $description, $priority, $due_date, $program, $custom_message);

            if($insert_stmt->execute()) {
                $task_id = $insert_stmt->insert_id;
                createTaskNotification($conn, $task_id, $faculty_id, $title, $due_date, $custom_message);
                $success_count++;
            } else {
                $failed_count++;
            }
            $insert_stmt->close();
        }

        if($success_count > 0 && $failed_count == 0) {
            $_SESSION['success_message'] = "Task assigned successfully to {$success_count} faculty member(s) with {$priority} priority and notifications sent!";
            header("Location: dashboard.php");
            exit();
        } elseif($success_count > 0) {
            $error_message = "Task assigned to {$success_count} faculty member(s), but failed for {$failed_count} member(s).";
        } else {
            $error_message = "Failed to assign task to all selected faculty members.";
        }
    }
    } // end CSRF else
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <title>Assign Task - NotiFi</title>
    <style>
        /* ── DESIGN TOKENS (matches view_task.php) ───────────────────── */
        :root {
            --blue-50:  #eff6ff;
            --blue-100: #dbeafe;
            --blue-200: #bfdbfe;
            --blue-500: #3b82f6;
            --blue-600: #2563eb;
            --blue-700: #1d4ed8;
            --blue-800: #1e40af;

            --green-100: #d1fae5;
            --green-600: #16a34a;

            --red-100: #fee2e2;
            --red-600: #dc2626;

            --amber-100: #fef3c7;
            --amber-600: #d97706;

            --slate-50:  #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-300: #cbd5e1;
            --slate-400: #94a3b8;
            --slate-500: #64748b;
            --slate-600: #475569;
            --slate-700: #334155;
            --slate-800: #1e293b;
            --slate-900: #0f172a;

            /* Shadows — identical to view_task.php */
            --shadow-sm:       0 1px 3px rgba(0,0,0,.06);
            --shadow-md:       0 2px 16px rgba(0,0,0,.08);
            --shadow-btn:      0 2px 8px rgba(37,99,235,.28);
            --shadow-btn-hover:0 5px 16px rgba(37,99,235,.36);

            /* Radii — identical to view_task.php */
            --radius-sm:  8px;
            --radius-md:  10px;
            --radius-lg:  12px;
            --radius-xl:  16px;
            --radius-full:20px;

            /* Transitions */
            --transition: all .18s ease;

            /* Nav */
            --nav-height: 54px;
        }

        *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--slate-100);
            min-height: 100vh;
            color: var(--slate-800);
            line-height: 1.6;
        }

        /* ── TOP NAV (identical to view_task.php) ── */
        .top-nav {
            background: #fff;
            border-bottom: 1px solid var(--slate-200);
            height: var(--nav-height);
            display: flex;
            align-items: center;
            padding: 0 28px;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: var(--shadow-sm);
        }

        .nav-back {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 500;
            color: var(--slate-500);
            text-decoration: none;
            padding: 6px 12px 6px 8px;
            border-radius: var(--radius-sm);
            transition: var(--transition);
            white-space: nowrap;
        }

        .nav-back:hover { background: var(--slate-100); color: var(--slate-900); }
        .nav-back svg   { width:15px; height:15px; flex-shrink:0; }

        .nav-sep {
            width: 1px; height: 20px;
            background: var(--slate-200);
            margin: 0 14px;
            flex-shrink: 0;
        }

        .nav-breadcrumb {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            flex: 1;
            overflow: hidden;
        }

        .nav-breadcrumb .dim    { color: var(--slate-400); white-space: nowrap; }
        .nav-breadcrumb .sep    { color: var(--slate-300); font-size: 12px; }
        .nav-breadcrumb .active { color: var(--slate-800); font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .nav-right {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }

        .nav-username { font-size: 13px; color: var(--slate-500); font-weight: 500; }

        .nav-avatar {
            width: 30px; height: 30px;
            border-radius: 50%;
            background: var(--blue-100);
            color: var(--blue-700);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
            flex-shrink: 0;
        }

        /* ── MAIN CONTENT ── */
        .main-content {
            max-width: 860px;
            margin: 32px auto 64px;
            padding: 0 24px;
        }

        /* ── FORM CARD (matches .card in view_task.php) ── */
        .form-container {
            background: #fff;
            border-radius: var(--radius-xl);
            border: 1px solid var(--slate-200);
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }

        .form-header {
            padding: 28px 32px 22px;
            border-bottom: 1px solid var(--slate-100);
            background: var(--slate-50);
        }

        .form-header h1 {
            font-size: 22px;
            font-weight: 700;
            color: var(--slate-900);
            margin-bottom: 6px;
        }

        .form-header p { color: var(--slate-500); font-size: 14px; }

        .form-body { padding: 28px 32px; }

        /* ── ALERTS ── */
        .alert {
            padding: 14px 18px;
            border-radius: var(--radius-md);
            margin-bottom: 20px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success { background: rgba(34,197,94,.1);  color: var(--green-600); border: 1px solid rgba(34,197,94,.2); }
        .alert-error   { background: rgba(239,68,68,.1);  color: var(--red-600);   border: 1px solid rgba(239,68,68,.2); }

        /* ── INFO BOX ── */
        .info-box {
            background: var(--blue-50);
            border: 1px solid var(--blue-200);
            border-left: 3px solid var(--blue-500);
            border-radius: var(--radius-md);
            padding: 14px 18px;
            margin-bottom: 22px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            font-size: 13px;
            color: var(--blue-800);
            line-height: 1.6;
        }

        .info-box svg { width:18px; height:18px; flex-shrink:0; margin-top:1px; color: var(--blue-500); }

        /* ── PRIORITY INFO BOX ── */
        .priority-info-box {
            background: var(--blue-50);
            border: 1px solid var(--blue-200);
            border-radius: var(--radius-lg);
            padding: 18px;
            margin-bottom: 24px;
        }

        .priority-info-box h4 {
            font-size: 14px;
            font-weight: 600;
            color: var(--blue-800);
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .priority-info-box h4 svg { width:16px; height:16px; }
        .priority-info-box ul { list-style: none; display: flex; flex-direction: column; gap: 8px; }

        .priority-info-box li {
            padding: 10px 14px;
            background: rgba(255,255,255,.7);
            border: 1px solid rgba(59,130,246,.15);
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--slate-600);
            transition: var(--transition);
        }

        .priority-info-box li:hover { transform: translateX(3px); }

        .priority-badge-demo {
            display: inline-flex;
            align-items: center;
            padding: 4px 11px;
            border-radius: var(--radius-full);
            font-size: 11px;
            font-weight: 700;
            min-width: 88px;
            justify-content: center;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .priority-badge-demo.high     { background: rgba(220,38,38,.12);  color: var(--red-600);   border: 1px solid rgba(220,38,38,.25); }
        .priority-badge-demo.moderate { background: rgba(217,119,6,.12);  color: var(--amber-600); border: 1px solid rgba(217,119,6,.25); }
        .priority-badge-demo.low      { background: rgba(22,163,74,.12);  color: var(--green-600); border: 1px solid rgba(22,163,74,.25); }

        #priority-preview {
            display: none;
            margin-top: 8px;
            padding: 10px 14px;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 500;
            align-items: center;
            gap: 10px;
            background: var(--blue-50);
            border: 1px solid var(--blue-200);
            color: var(--slate-800);
        }

        /* ── FORM FIELDS (matches view_task.php input styles) ── */
        .form-group { margin-bottom: 22px; }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--slate-800);
            margin-bottom: 8px;
        }

        .required { color: var(--red-600); }

        .form-input,
        .form-textarea {
            width: 100%;
            padding: 10px 13px;
            background: var(--slate-50);
            border: 1.5px solid var(--slate-200);
            border-radius: var(--radius-sm);
            font-size: 13px;
            color: var(--slate-800);
            transition: var(--transition);
            font-family: inherit;
        }

        .form-input:focus,
        .form-textarea:focus {
            outline: none;
            border-color: var(--blue-500);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }

        .form-textarea { min-height: 110px; resize: vertical; }

        /* ── FACULTY SELECTOR ── */
        .faculty-select-container {
            max-height: 280px;
            overflow-y: auto;
            border: 1.5px solid var(--slate-200);
            border-radius: var(--radius-sm);
            padding: 12px;
            background: var(--slate-50);
            transition: var(--transition);
        }

        .faculty-select-container:focus-within {
            border-color: var(--blue-500);
            box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }

        .faculty-select-container::-webkit-scrollbar { width: 6px; }
        .faculty-select-container::-webkit-scrollbar-track { background: var(--slate-100); border-radius: 3px; }
        .faculty-select-container::-webkit-scrollbar-thumb { background: var(--slate-300); border-radius: 3px; }
        .faculty-select-container::-webkit-scrollbar-thumb:hover { background: var(--slate-400); }

        .select-all-container {
            padding: 10px 12px;
            background: var(--blue-100);
            border: 1px solid #93c5fd;
            border-radius: var(--radius-sm);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }

        .select-all-container input[type="checkbox"] { width:16px; height:16px; cursor:pointer; accent-color: var(--blue-600); }
        .select-all-container label { font-weight:600; color: var(--blue-800); cursor:pointer; font-size:13px; margin:0; }

        .faculty-checkbox-item {
            padding: 9px 12px;
            margin-bottom: 6px;
            background: #fff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-sm);
            display: flex;
            align-items: center;
            gap: 10px;
            transition: var(--transition);
            cursor: pointer;
        }

        .faculty-checkbox-item:last-child { margin-bottom: 0; }
        .faculty-checkbox-item:hover { border-color: #93c5fd; background: var(--blue-50); }
        .faculty-checkbox-item:has(input:checked) { background: var(--blue-50); border-color: var(--blue-500); }
        .faculty-checkbox-item input[type="checkbox"] { width:15px; height:15px; cursor:pointer; accent-color: var(--blue-600); flex-shrink:0; }
        .faculty-checkbox-item label { flex:1; font-size:13px; color: var(--slate-700); cursor:pointer; margin:0; }
        .faculty-checkbox-item:has(input:checked) label { color: var(--slate-800); font-weight:500; }

        .selected-count {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 12px;
            background: var(--blue-100);
            color: var(--blue-800);
            border-radius: var(--radius-full);
            font-size: 12px;
            font-weight: 600;
        }

        /* ── FORM ACTIONS ── */
        .form-actions {
            display: flex;
            gap: 12px;
            padding-top: 24px;
            border-top: 1px solid var(--slate-100);
            flex-wrap: wrap;
        }

        /* ── BUTTONS (identical tokens to view_task.php) ── */
        .btn-submit {
            padding: 12px 24px;
            background: var(--blue-600);
            color: #fff;
            border: none;
            border-radius: var(--radius-md);
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: var(--transition);
            box-shadow: var(--shadow-btn);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-submit:hover {
            background: var(--blue-700);
            transform: translateY(-1px);
            box-shadow: var(--shadow-btn-hover);
        }

        .btn-submit:disabled { opacity:.5; cursor:not-allowed; transform:none; }

        .btn-cancel {
            padding: 12px 24px;
            background: var(--slate-50);
            color: var(--slate-600);
            border: 1.5px solid var(--slate-200);
            border-radius: var(--radius-md);
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            text-decoration: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            transition: var(--transition);
        }

        .btn-cancel:hover { background: var(--slate-200); color: var(--slate-900); }

        /* ── RESPONSIVE ── */
        @media (max-width: 640px) {
            .main-content { padding: 0 12px; margin-top: 16px; }
            .form-header  { padding: 18px; }
            .form-body    { padding: 18px; }
            .nav-username { display: none; }
            .form-actions { flex-direction: column; }
            .btn-submit, .btn-cancel { width:100%; justify-content:center; }
        }
    </style>
</head>
<body>

<!-- TOP NAV -->
<nav class="top-nav">
    <a href="dashboard.php" class="nav-back">
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M10 3L5 8l5 5"/>
        </svg>
        Dashboard
    </a>
    <div class="nav-sep"></div>
    <div class="nav-breadcrumb">
        <span class="dim">Dashboard</span>
        <span class="sep">›</span>
        <span class="active">Assign task</span>
    </div>
    <div class="nav-right">
        <span class="nav-username"><?php echo htmlspecialchars($firstname); ?></span>
        <div class="nav-avatar"><?php echo strtoupper(substr($firstname, 0, 1)); ?></div>
    </div>
</nav>

<div class="main-content">
    <div class="form-container">

        <div class="form-header">
            <h1>Assign new task</h1>
            <p>Create and assign a task to one or multiple faculty members</p>
        </div>

        <div class="form-body">

            <?php if(!empty($success_message)): ?>
                <div class="alert alert-success">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>

            <?php if(!empty($error_message)): ?>
                <div class="alert alert-error">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>
                    </svg>
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <div class="info-box">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"/>
                </svg>
                <span><strong>Automatic notification:</strong> All selected faculty members will receive an instant notification about this task assignment.</span>
            </div>

            <div class="priority-info-box">
                <h4>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>
                    </svg>
                    Auto priority system
                </h4>
                <ul>
                    <li><span class="priority-badge-demo high">HIGH</span> <span>Due within 7 days or already overdue</span></li>
                    <li><span class="priority-badge-demo moderate">MODERATE</span> <span>Due within 8–14 days</span></li>
                    <li><span class="priority-badge-demo low">LOW</span> <span>Due in more than 14 days</span></li>
                </ul>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <div class="form-group">
                    <label class="form-label">Select faculty members <span class="required">*</span></label>
                    <div class="faculty-select-container">
                        <div class="select-all-container">
                            <input type="checkbox" id="select-all" onclick="toggleSelectAll(this)">
                            <label for="select-all">Select all faculty members</label>
                        </div>
                        <?php
                        mysqli_data_seek($faculty_result, 0);
                        while($faculty = mysqli_fetch_assoc($faculty_result)):
                        ?>
                        <div class="faculty-checkbox-item">
                            <input type="checkbox"
                                name="faculty_id[]"
                                value="<?php echo htmlspecialchars($faculty['faculty_id']); ?>"
                                id="faculty_<?php echo htmlspecialchars($faculty['faculty_id']); ?>"
                                class="faculty-cb"
                                onchange="updateSelectedCount()">
                            <label for="faculty_<?php echo htmlspecialchars($faculty['faculty_id']); ?>">
                                <?php echo htmlspecialchars($faculty['lastname'] . ', ' . $faculty['firstname'] . ' (' . $faculty['faculty_id'] . ')'); ?>
                            </label>
                        </div>
                        <?php endwhile; ?>
                    </div>
                    <span class="selected-count" id="selected-count">0 selected</span>
                </div>

                <div class="form-group">
                    <label class="form-label">Task title <span class="required">*</span></label>
                    <input type="text" name="title" class="form-input" required placeholder="Enter task title">
                </div>

                <div class="form-group">
                    <label class="form-label">Description <span class="required">*</span></label>
                    <textarea name="description" class="form-textarea" required placeholder="Provide a detailed task description"></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Due date <span class="required">*</span></label>
                    <input type="date" name="due_date" class="form-input" id="due-date" required min="<?php echo date('Y-m-d'); ?>">
                    <div id="priority-preview"></div>
                </div>

                <div class="form-group">
                    <label class="form-label">Custom message <span style="color:var(--slate-400);font-weight:400;">(optional)</span></label>
                    <textarea name="custom_message" class="form-textarea" placeholder="Add a personal note or additional instructions for the faculty members"></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-submit">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>
                        </svg>
                        Assign task &amp; send notification
                    </button>
                    <a href="dashboard.php" class="btn-cancel">Cancel</a>
                </div>
            </form>

        </div><!-- /form-body -->
    </div><!-- /form-container -->
</div><!-- /main-content -->

<script>
function toggleSelectAll(cb) {
    document.querySelectorAll('.faculty-cb').forEach(c => c.checked = cb.checked);
    updateSelectedCount();
}

function updateSelectedCount() {
    const count = document.querySelectorAll('.faculty-cb:checked').length;
    const total = document.querySelectorAll('.faculty-cb').length;
    document.getElementById('selected-count').textContent = count + ' selected';
    document.getElementById('select-all').checked = count === total && total > 0;
}

document.getElementById('due-date').addEventListener('change', function() {
    const due   = new Date(this.value);
    const today = new Date();
    today.setHours(0,0,0,0);
    due.setHours(0,0,0,0);
    const days = Math.ceil((due - today) / 86400000);

    let cls, label, msg;
    if (days < 0)        { cls='high';     label='HIGH';     msg=`Overdue date selected`; }
    else if (days <= 7)  { cls='high';     label='HIGH';     msg=`${days} day${days!==1?'s':''} until due`; }
    else if (days <= 14) { cls='moderate'; label='MODERATE'; msg=`${days} days until due`; }
    else                 { cls='low';      label='LOW';      msg=`${days} days until due`; }

    const el = document.getElementById('priority-preview');
    el.innerHTML = `<span class="priority-badge-demo ${cls}" style="margin-right:8px;">${label}</span>This task will be marked as <strong>${label}</strong> priority — ${msg}`;
    el.style.display = 'flex';
});

document.addEventListener('DOMContentLoaded', updateSelectedCount);
</script>
</body>
</html>
<?php mysqli_close($conn); ?>