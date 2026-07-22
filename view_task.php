<?php

require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare("SELECT firstname, lastname, role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname       = $row['firstname'];
    $user_role       = $row['role'];
    $user_faculty_id = $row['faculty_id'];
} else {
    // User not found — force logout
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}
$stmt->close();

if(!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$task_id = intval($_GET['id']);

$task_stmt = $conn->prepare("SELECT * FROM tasks WHERE id = ?");
$task_stmt->bind_param("i", $task_id);
$task_stmt->execute();
$task_result = $task_stmt->get_result();

if($task_result->num_rows === 0) {
    header("Location: dashboard.php");
    exit();
}

$task = $task_result->fetch_assoc();
$task_stmt->close();

if($user_role === 'faculty' && $task['faculty_id'] !== $user_faculty_id) {
    header("Location: dashboard.php");
    exit();
}

$submission = null;
if($user_role === 'faculty') {
    $sub_stmt = $conn->prepare("SELECT * FROM task_submissions WHERE task_id = ? AND faculty_id = ? ORDER BY submission_date DESC LIMIT 1");
    $sub_stmt->bind_param("is", $task_id, $user_faculty_id);
    $sub_stmt->execute();
    $sub_result = $sub_stmt->get_result();
    if($sub_result->num_rows > 0) $submission = $sub_result->fetch_assoc();
    $sub_stmt->close();
}

if($user_role === 'admin' || $user_role === 'secretary') {
    $sub_stmt = $conn->prepare("SELECT * FROM task_submissions WHERE task_id = ? ORDER BY submission_date DESC LIMIT 1");
    $sub_stmt->bind_param("i", $task_id);
    $sub_stmt->execute();
    $sub_result = $sub_stmt->get_result();
    if($sub_result->num_rows > 0) $submission = $sub_result->fetch_assoc();
    $sub_stmt->close();
}

$task_title      = $task['title']          ?? 'Untitled';
$task_faculty    = $task['faculty_name']   ?? 'N/A';
$task_faculty_id = $task['faculty_id']     ?? 'N/A';
$task_program    = $task['program']        ?? 'N/A';
$task_due        = !empty($task['due_date'])   ? date('F d, Y', strtotime($task['due_date']))   : 'N/A';
$task_created    = !empty($task['created_at']) ? date('M d, Y', strtotime($task['created_at'])) : 'N/A';
$task_priority   = strtoupper($task['priority'] ?? 'LOW');
$task_status     = $task['status']         ?? 'Pending';
$task_desc       = $task['description']    ?? '';
$task_msg        = $task['custom_message'] ?? '';

$is_overdue     = (!empty($task['due_date']) && strtotime($task['due_date']) < strtotime('today') && $task_status != 'Completed');
$status_display = $is_overdue ? 'Overdue' : $task_status;

if ($user_role === 'faculty') {
    $back_href  = 'faculty_view_all_requirements.php';
    $back_label = 'My requirements';
} else {
    $back_href  = 'dashboard.php';
    $back_label = 'Dashboard';
}

$status_styles = [
    'Overdue'     => 'background:#fee2e2;color:#dc2626;',
    'Completed'   => 'background:#d1fae5;color:#16a34a;',
    'In Progress' => 'background:#dbeafe;color:#2563eb;',
    'Pending'     => 'background:#fef3c7;color:#d97706;',
];
$nav_status_style = $status_styles[$status_display] ?? $status_styles['Pending'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Task details – <?php echo htmlspecialchars($task_title); ?></title>
    <style>
        /* ── DESIGN TOKENS ───────────────────────────────────────────── */
        :root {
            --blue-50:  #eff6ff;
            --blue-100: #dbeafe;
            --blue-200: #bfdbfe;
            --blue-500: #3b82f6;
            --blue-600: #2563eb;
            --blue-700: #1d4ed8;
            --blue-800: #1e40af;
            --blue-900: #1e3a8a;

            --green-100: #d1fae5;
            --green-600: #16a34a;
            --green-700: #15803d;

            --red-100:  #fee2e2;
            --red-500:  #ef4444;
            --red-600:  #dc2626;
            --red-700:  #b91c1c;

            --amber-100: #fef3c7;
            --amber-600: #d97706;
            --amber-800: #92400e;
            --amber-900: #78350f;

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

            /* Shadows */
            --shadow-sm:   0 1px 3px rgba(0,0,0,.06);
            --shadow-md:   0 2px 16px rgba(0,0,0,.08);
            --shadow-btn:  0 2px 8px rgba(37,99,235,.28);
            --shadow-btn-hover: 0 5px 16px rgba(37,99,235,.36);
            --shadow-del:  0 2px 8px rgba(220,38,38,.18);
            --shadow-del-hover: 0 5px 16px rgba(220,38,38,.28);

            /* Radii */
            --radius-sm:  8px;
            --radius-md:  10px;
            --radius-lg:  12px;
            --radius-xl:  16px;
            --radius-full: 20px;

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

        /* ── TOP NAV ── */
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

        .nav-crumbs {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            flex: 1;
            min-width: 0;
            overflow: hidden;
        }

        .nav-crumbs .dim  { color: var(--slate-400); white-space: nowrap; }
        .nav-crumbs .sep  { color: var(--slate-300); font-size: 12px; }
        .nav-crumbs .bold {
            color: var(--slate-800);
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
            margin-left: 12px;
        }

        .nav-status {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: var(--radius-full);
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .nav-name   { font-size: 13px; color: var(--slate-500); font-weight: 500; }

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

        /* ── WRAPPER ── */
        .wrap {
            max-width: 860px;
            margin: 32px auto 64px;
            padding: 0 24px;
        }

        /* ── CARD ── */
        .card {
            background: #fff;
            border-radius: var(--radius-xl);
            border: 1px solid var(--slate-200);
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }

        /* ── CARD HEADER ── */
        .card-head {
            padding: 28px 32px 22px;
            border-bottom: 1px solid var(--slate-100);
            background: var(--slate-50);
        }

        .card-head h1 {
            font-size: 22px;
            font-weight: 700;
            color: var(--slate-900);
            margin-bottom: 14px;
            line-height: 1.3;
        }

        .meta {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            color: var(--slate-500);
        }

        .meta-item i { color: var(--blue-500); font-size: 13px; width: 14px; text-align: center; }

        /* ── CARD BODY ── */
        .card-body { padding: 28px 32px; }

        /* ── INFO GRID ── */
        .ig {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            margin-bottom: 24px;
        }

        .ig-cell {
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-left: 3px solid var(--blue-500);
            border-radius: var(--radius-md);
            padding: 14px 16px;
        }

        .ig-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: var(--slate-400);
            margin-bottom: 6px;
        }

        .ig-value {
            font-size: 14px;
            font-weight: 600;
            color: var(--slate-900);
        }

        .p-HIGH     { color: var(--red-600); }
        .p-MODERATE { color: var(--amber-600); }
        .p-LOW      { color: var(--green-600); }

        .sbadge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: var(--radius-full);
            font-size: 11px;
            font-weight: 700;
        }

        .s-Pending      { background: var(--amber-100); color: var(--amber-600); }
        .s-In-Progress  { background: var(--blue-100);  color: var(--blue-600); }
        .s-Completed    { background: var(--green-100); color: var(--green-600); }
        .s-Overdue      { background: var(--red-100);   color: var(--red-600); }

        /* ── MESSAGE BOX ── */
        .msgbox {
            background: var(--blue-50);
            border: 1px solid var(--blue-200);
            border-left: 3px solid var(--blue-500);
            border-radius: var(--radius-md);
            padding: 14px 18px;
            margin-bottom: 22px;
        }

        .msgbox-lbl {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--blue-800);
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .msgbox-txt { color: var(--blue-800); font-size: 14px; line-height: 1.65; }

        /* ── SECTION ── */
        .sec       { margin-bottom: 24px; }
        .sec-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--slate-900);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sec-title i { color: var(--blue-500); width: 16px; text-align: center; }

        .sec-body {
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 16px 18px;
            font-size: 14px;
            color: var(--slate-600);
            line-height: 1.75;
        }

        .divider { height:1px; background: var(--slate-100); margin: 24px 0; }

        /* ── SUBMISSION PANEL ── */
        .sub-panel {
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-lg);
            padding: 22px 24px;
            margin-bottom: 18px;
        }

        .sub-panel-ok {
            background: #f0fdf4;
            border-color: #bbf7d0;
        }

        .upload-zone {
            background: #fff;
            border: 1.5px dashed var(--slate-300);
            border-radius: var(--radius-md);
            padding: 22px;
            margin-top: 14px;
        }

        .upload-zone:focus-within { border-color: var(--blue-500); }

        .upload-hint {
            font-size: 13px;
            color: var(--slate-500);
            margin-bottom: 16px;
            display: flex;
            align-items: flex-start;
            gap: 8px;
            line-height: 1.6;
        }

        .upload-hint i { color: var(--blue-500); margin-top:2px; flex-shrink:0; }

        /* ── FORM FIELDS ── */
        .fg       { margin-bottom: 16px; }
        .fg label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--slate-800);
            margin-bottom: 6px;
        }

        .finput {
            width: 100%;
            padding: 10px 13px;
            border: 1.5px solid var(--slate-200);
            border-radius: var(--radius-sm);
            background: var(--slate-50);
            font-size: 13px;
            font-family: inherit;
            cursor: pointer;
            transition: var(--transition);
            color: var(--slate-800);
        }

        .finput:focus {
            outline: none;
            border-color: var(--blue-500);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }

        .finput-hint { font-size:12px; color: var(--slate-400); margin-top:5px; display:block; }

        .ftextarea {
            width: 100%;
            padding: 10px 13px;
            border: 1.5px solid var(--slate-200);
            border-radius: var(--radius-sm);
            background: var(--slate-50);
            font-size: 13px;
            font-family: inherit;
            min-height: 95px;
            resize: vertical;
            transition: var(--transition);
            color: var(--slate-800);
        }

        .ftextarea:focus {
            outline: none;
            border-color: var(--blue-500);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }

        /* ── BUTTONS ── */
        .btn-primary {
            width: 100%;
            padding: 13px 20px;
            background: var(--blue-600);
            color: #fff;
            border: none;
            border-radius: var(--radius-md);
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: var(--transition);
            box-shadow: var(--shadow-btn);
        }

        .btn-primary:hover {
            background: var(--blue-700);
            transform: translateY(-1px);
            box-shadow: var(--shadow-btn-hover);
        }

        .btn-dl {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 18px;
            background: var(--blue-600);
            color: #fff;
            text-decoration: none;
            border-radius: var(--radius-md);
            font-size: 13px;
            font-weight: 600;
            transition: var(--transition);
            box-shadow: var(--shadow-btn);
        }

        .btn-dl:hover {
            background: var(--blue-700);
            transform: translateY(-1px);
            box-shadow: var(--shadow-btn-hover);
        }

        .btn-del {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 18px;
            background: var(--red-100);
            color: var(--red-600);
            border: 1px solid #fca5a5;
            border-radius: var(--radius-md);
            font-size: 13px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: var(--transition);
            box-shadow: var(--shadow-del);
        }

        .btn-del:hover {
            background: var(--red-500);
            color: #fff;
            border-color: var(--red-500);
            transform: translateY(-1px);
            box-shadow: var(--shadow-del-hover);
        }

        /* ── PENDING BOX ── */
        .pend-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-left: 3px solid #f59e0b;
            border-radius: var(--radius-md);
            padding: 14px 18px;
            margin-bottom: 18px;
        }

        .pend-lbl {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--amber-800);
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .pend-txt { color: var(--amber-900); font-size:14px; }

        /* ── ADMIN PANEL ── */
        .admin-panel {
            background: #fff5f5;
            border: 1px solid var(--red-100);
            border-radius: var(--radius-lg);
            padding: 20px 24px;
            margin-top: 18px;
        }

        .admin-panel h4 {
            font-size: 12px;
            font-weight: 700;
            color: var(--slate-400);
            text-transform: uppercase;
            letter-spacing: .05em;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* ── TOASTS ── */
        .toast {
            position: fixed;
            top: 20px; right: 20px;
            padding: 14px 18px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 500;
            box-shadow: 0 6px 24px rgba(0,0,0,.12);
            z-index: 9999;
            max-width: 380px;
            animation: tin .3s ease;
            transition: opacity .3s, transform .3s;
        }

        .t-ok  { background: var(--green-100); border:1px solid #6ee7b7; color:#065f46; }
        .t-err { background: var(--red-100);   border:1px solid #fca5a5; color:#991b1b; }

        @keyframes tin {
            from { transform: translateX(380px); opacity: 0; }
            to   { transform: translateX(0);     opacity: 1; }
        }

        /* ── RESPONSIVE ── */
        @media (max-width: 640px) {
            .wrap      { padding: 0 12px; margin-top: 16px; }
            .card-head { padding: 18px; }
            .card-body { padding: 18px; }
            .ig        { grid-template-columns: 1fr 1fr; }
            .card-head h1 { font-size: 18px; }
            .nav-name  { display: none; }
            .toast     { right:10px; left:10px; max-width:none; }
        }
    </style>
</head>
<body>

<?php if(isset($_SESSION['success_message'])): ?>
<div class="toast t-ok" id="t1">
    <i class="fas fa-check-circle"></i>
    <span><?php echo htmlspecialchars($_SESSION['success_message']); ?></span>
</div>
<?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<?php if(isset($_SESSION['error_message'])): ?>
<div class="toast t-err" id="t2">
    <i class="fas fa-exclamation-circle"></i>
    <span><?php echo htmlspecialchars($_SESSION['error_message']); ?></span>
</div>
<?php unset($_SESSION['error_message']); ?>
<?php endif; ?>

<!-- NAV -->
<nav class="top-nav">
    <a href="<?php echo $back_href; ?>" class="nav-back">
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M10 3L5 8l5 5"/>
        </svg>
        <?php echo $back_label; ?>
    </a>
    <div class="nav-sep"></div>
    <div class="nav-crumbs">
        <span class="dim"><?php echo $back_label; ?></span>
        <span class="sep">›</span>
        <span class="bold"><?php echo htmlspecialchars($task_title); ?></span>
    </div>
    <div class="nav-right">
        <span class="nav-status" style="<?php echo $nav_status_style; ?>">
            <?php echo $status_display; ?>
        </span>
        <span class="nav-name"><?php echo htmlspecialchars($firstname); ?></span>
        <div class="nav-avatar"><?php echo strtoupper(substr($firstname,0,1)); ?></div>
    </div>
</nav>

<!-- PAGE -->
<div class="wrap">
    <div class="card">

        <!-- HEAD -->
        <div class="card-head">
            <h1><?php echo htmlspecialchars($task_title); ?></h1>
            <div class="meta">
                <div class="meta-item">
                    <i class="fas fa-user"></i>
                    <span><?php echo htmlspecialchars($task_faculty); ?> (<?php echo htmlspecialchars($task_faculty_id); ?>)</span>
                </div>
                <div class="meta-item">
                    <i class="fas fa-graduation-cap"></i>
                    <span><?php echo htmlspecialchars($task_program); ?></span>
                </div>
                <div class="meta-item">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Due: <?php echo $task_due; ?></span>
                </div>
            </div>
        </div>

        <!-- BODY -->
        <div class="card-body">

            <!-- INFO GRID -->
            <div class="ig">
                <div class="ig-cell">
                    <div class="ig-label">Priority</div>
                    <div class="ig-value p-<?php echo $task_priority; ?>">
                        <i class="fas fa-flag" style="margin-right:4px;font-size:11px;"></i>
                        <?php echo $task_priority; ?>
                    </div>
                </div>
                <div class="ig-cell">
                    <div class="ig-label">Status</div>
                    <div class="ig-value">
                        <?php
                            $sc = str_replace(' ', '-', $status_display);
                            echo '<span class="sbadge s-' . htmlspecialchars($sc) . '">' . htmlspecialchars($status_display) . '</span>';
                        ?>
                    </div>
                </div>
                <div class="ig-cell">
                    <div class="ig-label">Created on</div>
                    <div class="ig-value" style="font-size:13px;"><?php echo $task_created; ?></div>
                </div>
            </div>

            <!-- CUSTOM MESSAGE -->
            <?php if(!empty($task_msg)): ?>
            <div class="msgbox">
                <div class="msgbox-lbl"><i class="fas fa-envelope"></i> Message from admin</div>
                <div class="msgbox-txt"><?php echo nl2br(htmlspecialchars($task_msg)); ?></div>
            </div>
            <?php endif; ?>

            <!-- DESCRIPTION -->
            <div class="sec">
                <div class="sec-title"><i class="fas fa-align-left"></i> Task description</div>
                <div class="sec-body"><?php echo nl2br(htmlspecialchars($task_desc)); ?></div>
            </div>

            <div class="divider"></div>

            <!-- ══ FACULTY ══ -->
            <?php if($user_role === 'faculty'): ?>

                <?php if($submission): ?>
                <div class="sub-panel sub-panel-ok">
                    <div class="sec-title">
                        <i class="fas fa-check-circle" style="color:#16a34a;"></i> Your current submission
                    </div>
                    <div class="ig" style="margin-top:10px;margin-bottom:14px;">
                        <div class="ig-cell" style="border-left-color:#16a34a;">
                            <div class="ig-label">Submitted on</div>
                            <div class="ig-value" style="font-size:13px;">
                                <?php echo date('M d, Y g:i A', strtotime($submission['submission_date'])); ?>
                            </div>
                        </div>
                        <div class="ig-cell" style="border-left-color:#16a34a;grid-column:span 2;">
                            <div class="ig-label">File name</div>
                            <div class="ig-value" style="font-size:13px;">
                                <?php echo htmlspecialchars($submission['file_name']); ?>
                            </div>
                        </div>
                    </div>
                    <?php if(!empty($submission['comments'])): ?>
                    <div class="sec-body" style="margin-bottom:14px;font-size:13px;">
                        <strong style="display:block;font-size:10px;color:#64748b;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;">Your notes</strong>
                        <?php echo nl2br(htmlspecialchars($submission['comments'])); ?>
                    </div>
                    <?php endif; ?>
                    <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" download class="btn-dl">
                        <i class="fas fa-download"></i> Download your submission
                    </a>
                </div>

                <div class="sub-panel">
                    <div class="sec-title"><i class="fas fa-sync-alt"></i> Update your submission</div>
                    <div class="upload-zone">
                        <p class="upload-hint">
                            <i class="fas fa-info-circle"></i>
                            Upload a new file to replace your current submission. The latest file uploaded will be reviewed.
                        </p>
                        <form action="submit_task.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <div class="fg">
                                <label>Choose file (PDF, DOC, DOCX) *</label>
                                <input type="file" name="task_file" class="finput" required accept=".pdf,.doc,.docx">
                                <small class="finput-hint">Maximum file size: 10 MB</small>
                            </div>
                            <div class="fg">
                                <label>Notes <span style="color:var(--slate-400);font-weight:400;">(optional)</span></label>
                                <textarea name="notes" class="ftextarea" placeholder="Add any notes about this update..."></textarea>
                            </div>
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-cloud-upload-alt"></i> Upload new version
                            </button>
                        </form>
                    </div>
                </div>

                <?php else: ?>
                <div class="sub-panel">
                    <div class="sec-title"><i class="fas fa-upload"></i> Submit your work</div>
                    <div class="upload-zone">
                        <form action="submit_task.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <div class="fg">
                                <label>Choose file (PDF, DOC, DOCX) *</label>
                                <input type="file" name="task_file" class="finput" required accept=".pdf,.doc,.docx">
                                <small class="finput-hint">Maximum file size: 10 MB</small>
                            </div>
                            <div class="fg">
                                <label>Notes <span style="color:var(--slate-400);font-weight:400;">(optional)</span></label>
                                <textarea name="notes" class="ftextarea" placeholder="Add any notes or comments about your submission..."></textarea>
                            </div>
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-paper-plane"></i> Submit task
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

            <?php endif; ?>

            <!-- ══ ADMIN ══ -->
            <?php if($user_role === 'admin'): ?>

                <?php if($submission): ?>
                <div class="sub-panel sub-panel-ok">
                    <div class="sec-title">
                        <i class="fas fa-check-circle" style="color:#16a34a;"></i> Faculty submission
                    </div>
                    <div class="ig" style="margin-top:10px;margin-bottom:14px;">
                        <div class="ig-cell" style="border-left-color:#16a34a;">
                            <div class="ig-label">Submitted by</div>
                            <div class="ig-value" style="font-size:13px;"><?php echo htmlspecialchars($task_faculty); ?></div>
                        </div>
                        <div class="ig-cell" style="border-left-color:#16a34a;">
                            <div class="ig-label">Last updated</div>
                            <div class="ig-value" style="font-size:13px;">
                                <?php echo date('M d, Y g:i A', strtotime($submission['submission_date'])); ?>
                            </div>
                        </div>
                        <div class="ig-cell" style="border-left-color:#16a34a;">
                            <div class="ig-label">File name</div>
                            <div class="ig-value" style="font-size:13px;"><?php echo htmlspecialchars($submission['file_name']); ?></div>
                        </div>
                    </div>
                    <?php if(!empty($submission['comments'])): ?>
                    <div class="sec-body" style="margin-bottom:14px;font-size:13px;">
                        <strong style="display:block;font-size:10px;color:#64748b;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;">Faculty notes</strong>
                        <?php echo nl2br(htmlspecialchars($submission['comments'])); ?>
                    </div>
                    <?php endif; ?>
                    <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" download class="btn-dl">
                        <i class="fas fa-download"></i> Download submission
                    </a>
                </div>

                <?php else: ?>
                <div class="pend-box">
                    <div class="pend-lbl"><i class="fas fa-hourglass-half"></i> Pending submission</div>
                    <div class="pend-txt">This task is awaiting faculty submission.</div>
                </div>
                <?php endif; ?>

                <div class="admin-panel">
                    <h4><i class="fas fa-tools"></i> Admin actions</h4>
                    <button class="btn-del"
                        onclick="if(confirm('Delete this task? This cannot be undone.')) window.location.href='delete_task.php?id=<?php echo $task['id']; ?>'">
                        <i class="fas fa-trash"></i> Delete task
                    </button>
                </div>

            <?php endif; ?>

        </div><!-- /card-body -->
    </div><!-- /card -->
</div><!-- /wrap -->

<script>
['t1','t2'].forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    setTimeout(() => {
        el.style.opacity = '0';
        el.style.transform = 'translateX(380px)';
        setTimeout(() => el.remove(), 320);
    }, 5000);
});
</script>
</body>
</html>
<?php mysqli_close($conn); ?>