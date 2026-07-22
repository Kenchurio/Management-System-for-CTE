<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_stmt = $conn->prepare("SELECT role, CONCAT(firstname, ' ', lastname) as fullname FROM users WHERE id = ?");
$user_stmt->bind_param("i", $_SESSION["user_id"]);
$user_stmt->execute();
$user_data = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if(!in_array($user_data['role'], ['admin', 'secretary'])) {
    header("Location: dashboard.php");
    exit;
}
$user_role    = $user_data['role'];
$current_user = $_SESSION["user_id"];

// ── ACTIVE SEMESTER ──────────────────────────────────────────────────────────
$conn->query("CREATE TABLE IF NOT EXISTS settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT NOT NULL, updated_at DATETIME NOT NULL)");
$sem_res = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_semester' LIMIT 1");
$sem_row = ($sem_res && $sem_res->num_rows > 0) ? $sem_res->fetch_assoc() : null;
$sem_dec = $sem_row ? json_decode($sem_row['setting_value'], true) : [];
$active_year = $sem_dec['academic_year'] ?? date('Y') . '-' . (date('Y')+1);
$active_sem  = $sem_dec['semester']      ?? '1st';

// ── AUTO-CREATE TABLES ───────────────────────────────────────────────────────
$conn->query("
    CREATE TABLE IF NOT EXISTS `flag_raising_events` (
        `id`            int(11)      NOT NULL AUTO_INCREMENT,
        `event_date`    date         NOT NULL,
        `academic_year` varchar(20)  NOT NULL,
        `semester`      enum('1st','2nd') NOT NULL DEFAULT '1st',
        `notes`         text         DEFAULT NULL,
        `created_by`    int(11)      DEFAULT NULL,
        `created_at`    timestamp    NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_event_date` (`event_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");
$conn->query("
    CREATE TABLE IF NOT EXISTS `flag_raising_attendance` (
        `id`           int(11)      NOT NULL AUTO_INCREMENT,
        `event_id`     int(11)      NOT NULL,
        `faculty_id`   varchar(30)  NOT NULL,
        `faculty_name` varchar(255) NOT NULL,
        `status`       enum('present','absent') NOT NULL DEFAULT 'absent',
        `remarks`      varchar(255) DEFAULT NULL,
        `recorded_by`  int(11)      DEFAULT NULL,
        `recorded_at`  timestamp    NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_faculty_event` (`event_id`,`faculty_id`),
        CONSTRAINT `fk_att_event` FOREIGN KEY (`event_id`) REFERENCES `flag_raising_events` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

// ── HANDLE POST ACTIONS ──────────────────────────────────────────────────────
$msg = $msg_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $msg = "Invalid CSRF token. Please reload the page and try again.";
        $msg_type = 'error';
        goto skip_post;
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'create_event') {
        $edate = $_POST['event_date'] ?? '';
        $eyear = $_POST['academic_year'] ?? $active_year;
        $esem  = $_POST['semester'] ?? $active_sem;
        $enote = trim($_POST['notes'] ?? '');

        if ($edate) {
            $chk = $conn->prepare("SELECT id FROM flag_raising_events WHERE event_date = ?");
            $chk->bind_param("s", $edate);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $msg = "An event already exists for that date.";
                $msg_type = 'error';
            } else {
                $ins = $conn->prepare("INSERT INTO flag_raising_events (event_date, academic_year, semester, notes, created_by) VALUES (?,?,?,?,?)");
                $ins->bind_param("ssssi", $edate, $eyear, $esem, $enote, $current_user);
                $ins->execute();
                $new_event_id = $conn->insert_id;
                $ins->close();

                $fac_res = $conn->query("SELECT faculty_id, CONCAT(firstname,' ',lastname) as name FROM users WHERE role='faculty'");
                $auto = $conn->prepare("INSERT IGNORE INTO flag_raising_attendance (event_id, faculty_id, faculty_name, status, recorded_by) VALUES (?,?,?,'absent',?)");
                while ($fac = $fac_res->fetch_assoc()) {
                    $auto->bind_param("issi", $new_event_id, $fac['faculty_id'], $fac['name'], $current_user);
                    $auto->execute();
                }
                $auto->close();
                $msg = "Event created and all faculty set to Absent. Update attendance as needed.";
                $msg_type = 'success';
            }
            $chk->close();
        }
    }

    if ($action === 'save_attendance') {
        $event_id       = intval($_POST['event_id'] ?? 0);
        $statuses       = $_POST['status'] ?? [];
        $remarks        = $_POST['remarks'] ?? [];
        $rating_overrides = $_POST['rating_override'] ?? []; // new: 1–5 or '' per faculty

        // Need the event's academic_year + semester to save manual_ratings
        $ev_info = null;
        if ($event_id) {
            $ei = $conn->prepare("SELECT academic_year, semester FROM flag_raising_events WHERE id = ?");
            $ei->bind_param("i", $event_id);
            $ei->execute();
            $ev_info = $ei->get_result()->fetch_assoc();
            $ei->close();
        }

        if ($event_id && !empty($statuses)) {
            $upd = $conn->prepare("INSERT INTO flag_raising_attendance (event_id, faculty_id, faculty_name, status, remarks, recorded_by)
                                   VALUES (?,?,(SELECT CONCAT(firstname,' ',lastname) FROM users WHERE faculty_id=? AND role='faculty'),?,?,?)
                                   ON DUPLICATE KEY UPDATE status=VALUES(status), remarks=VALUES(remarks), recorded_by=VALUES(recorded_by)");
            foreach ($statuses as $fid => $stat) {
                $fid  = $conn->real_escape_string($fid);
                $stat = in_array($stat, ['present','absent']) ? $stat : 'absent';
                $rmk  = trim($remarks[$fid] ?? '');
                $upd->bind_param("issssi", $event_id, $fid, $fid, $stat, $rmk, $current_user);
                $upd->execute();

                // ── Manual rating override (SA5a_flag_manual) ────────────────
                // If admin marked Present, clear any existing manual override so
                // the auto-rater uses the attendance record (present = 5).
                // If admin provided an explicit 1–5 score, save it to manual_ratings.
                if ($ev_info) {
                    $yr  = $ev_info['academic_year'];
                    $sem = $ev_info['semester'];

                    $override_raw = trim($rating_overrides[$fid] ?? '');

                    if ($stat === 'present' && $override_raw === '') {
                        // Present with no override — remove any previous manual override
                        // so the auto-rater's present=5 rule applies cleanly
                        $del = $conn->prepare("DELETE FROM manual_ratings
                            WHERE faculty_id = ? AND category = 'SA5a_flag_manual'
                              AND academic_year = ? AND semester = ?");
                        $del->bind_param("sss", $fid, $yr, $sem);
                        $del->execute();
                        $del->close();
                    } elseif ($override_raw !== '') {
                        // Admin set an explicit score (1–5) — save/overwrite
                        $score = max(1, min(5, (int)$override_raw));
                        $notes = $stat === 'absent'
                            ? 'Absent — manual override by admin'
                            : 'Present — manual override by admin';
                        $mr = $conn->prepare("
                            INSERT INTO manual_ratings
                                (faculty_id, category, score, academic_year, semester, notes, rated_by)
                            VALUES (?, 'SA5a_flag_manual', ?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE
                                score      = VALUES(score),
                                notes      = VALUES(notes),
                                rated_by   = VALUES(rated_by),
                                updated_at = NOW()
                        ");
                        $mr->bind_param("sdsssi", $fid, $score, $yr, $sem, $notes, $current_user);
                        $mr->execute();
                        $mr->close();
                    }
                }
                // ── end manual rating override ───────────────────────────────
            }
            $upd->close();
            $msg = "Attendance saved successfully.";
            $msg_type = 'success';
        }
    }

    if ($action === 'delete_event') {
        $del_id = intval($_POST['event_id'] ?? 0);
        if ($del_id) {
            $del = $conn->prepare("DELETE FROM flag_raising_events WHERE id = ?");
            $del->bind_param("i", $del_id);
            $del->execute();
            $del->close();
            $msg = "Event deleted.";
            $msg_type = 'success';
        }
    }
}
skip_post:

// ── FILTERS ──────────────────────────────────────────────────────────────────
$view_event_id = intval($_GET['event'] ?? 0);
$filter_year   = trim($_GET['year'] ?? $active_year);
$filter_sem    = trim($_GET['sem']  ?? '');

// ── FETCH EVENTS ─────────────────────────────────────────────────────────────
$ev_where  = "WHERE 1=1";
$ev_params = []; $ev_types = '';
if ($filter_year) { $ev_where .= " AND e.academic_year = ?"; $ev_params[] = $filter_year; $ev_types .= 's'; }
if ($filter_sem)  { $ev_where .= " AND e.semester = ?";       $ev_params[] = $filter_sem;  $ev_types .= 's'; }

$ev_sql = "
    SELECT e.*,
        COUNT(a.id) as total_faculty,
        SUM(a.status = 'present') as present_count,
        SUM(a.status = 'absent')  as absent_count
    FROM flag_raising_events e
    LEFT JOIN flag_raising_attendance a ON a.event_id = e.id
    $ev_where
    GROUP BY e.id
    ORDER BY e.event_date DESC
";
$ev_stmt = $conn->prepare($ev_sql);
if ($ev_params) $ev_stmt->bind_param($ev_types, ...$ev_params);
$ev_stmt->execute();
$events = $ev_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$ev_stmt->close();

// ── FETCH ATTENDANCE FOR SELECTED EVENT ──────────────────────────────────────
$event_detail     = null;
$event_attendance = [];
if ($view_event_id) {
    $ed = $conn->prepare("SELECT * FROM flag_raising_events WHERE id = ?");
    $ed->bind_param("i", $view_event_id);
    $ed->execute();
    $event_detail = $ed->get_result()->fetch_assoc();
    $ed->close();

    if ($event_detail) {
        $att_sql = "
            SELECT u.faculty_id, CONCAT(u.firstname,' ',u.lastname) as name, u.program,
                   COALESCE(a.status, 'absent') as status, COALESCE(a.remarks,'') as remarks
            FROM users u
            LEFT JOIN flag_raising_attendance a ON a.faculty_id = u.faculty_id AND a.event_id = ?
            WHERE u.role = 'faculty'
            ORDER BY u.firstname ASC
        ";
        $att = $conn->prepare($att_sql);
        $att->bind_param("i", $view_event_id);
        $att->execute();
        $event_attendance = $att->get_result()->fetch_all(MYSQLI_ASSOC);
        $att->close();
    }
}

// ── FETCH EXISTING MANUAL RATING OVERRIDES for selected event ────────────────
$existing_overrides = []; // faculty_id => score
if ($event_detail) {
    $mo_res = $conn->prepare("
        SELECT faculty_id, score FROM manual_ratings
        WHERE category = 'SA5a_flag_manual'
          AND academic_year = ? AND semester = ?
    ");
    $mo_res->bind_param("ss", $event_detail['academic_year'], $event_detail['semester']);
    $mo_res->execute();
    $mo_rows = $mo_res->get_result()->fetch_all(MYSQLI_ASSOC);
    $mo_res->close();
    foreach ($mo_rows as $mo) {
        $existing_overrides[$mo['faculty_id']] = (int)$mo['score'];
    }
}

// ── ACADEMIC YEARS ────────────────────────────────────────────────────────────
$yr_res = $conn->query("SELECT DISTINCT academic_year FROM flag_raising_events ORDER BY academic_year DESC");
$all_years = [];
while ($r = $yr_res->fetch_assoc()) $all_years[] = $r['academic_year'];
if (!in_array($active_year, $all_years)) array_unshift($all_years, $active_year);

// ── EXPORT CSV ────────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $view_event_id && $event_detail) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="flag_attendance_' . $event_detail['event_date'] . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Faculty ID','Faculty Name','Program','Status','Remarks']);
    foreach ($event_attendance as $att) {
        fputcsv($out, [$att['faculty_id'], $att['name'], $att['program'], ucfirst($att['status']), $att['remarks']]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/images/android-chrome-192x192.png">
    <link rel="stylesheet" href="dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Flag Raising Attendance — NotiFi</title>
    <style>
        .welcome-header { grid-column: 2; grid-row: 1; }
        .main-content   { grid-column: 2; grid-row: 2; padding: 24px; }

        /* ── Alert ──────────────────────────────────────────── */
        .alert {
            padding: 12px 18px; border-radius: 10px; font-size: 13px; font-weight: 600;
            margin-bottom: 20px; display: flex; align-items: center; gap: 10px;
        }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .alert-error   { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        /* ── Two-panel layout ────────────────────────────────── */
        .flag-layout {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 20px;
            align-items: start;
        }
        @media(max-width:900px){ .flag-layout { grid-template-columns: 1fr; } }

        /* ── Panel card ──────────────────────────────────────── */
        .panel-card {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,.07);
            border: 1px solid #e8eaed;
            overflow: hidden;
        }
        .panel-header {
            padding: 14px 18px;
            border-bottom: 1px solid #f1f5f9;
            display: flex; align-items: center; justify-content: space-between;
        }
        .panel-header h3 {
            margin: 0; font-size: 13.5px; font-weight: 700; color: #1e293b;
            display: flex; align-items: center; gap: 8px;
        }
        .panel-body { padding: 16px 18px; }

        /* ── Create event form ───────────────────────────────── */
        .form-row { margin-bottom: 14px; }
        .form-row label {
            display: block; font-size: 11px; font-weight: 700; color: #6b7280;
            text-transform: uppercase; letter-spacing: .5px; margin-bottom: 5px;
        }
        .form-row input, .form-row select, .form-row textarea {
            width: 100%; padding: 9px 12px; border: 1.5px solid #e2e8f0; border-radius: 8px;
            font-size: 13px; color: #374151; background: #f8fafc; outline: none;
            transition: border-color .15s; box-sizing: border-box; font-family: inherit;
        }
        .form-row input:focus, .form-row select:focus, .form-row textarea:focus {
            border-color: #2563eb; background: #fff; box-shadow: 0 0 0 3px rgba(37,99,235,.07);
        }
        .btn-create-event {
            width: 100%; padding: 10px; border: none; border-radius: 8px;
            background: #2563eb; color: #fff; font-size: 13px; font-weight: 700;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            gap: 7px; transition: background .15s; font-family: inherit;
        }
        .btn-create-event:hover { background: #1d4ed8; }

        /* ── Events list ─────────────────────────────────────── */
        .events-list { padding: 8px; }
        .event-item {
            padding: 12px 12px; border-radius: 10px; margin-bottom: 6px;
            border: 1.5px solid #e8eaed; cursor: pointer;
            transition: all .15s; position: relative;
        }
        .event-item:hover  { border-color: #2563eb; background: #f8faff; }
        .event-item.active { border-color: #2563eb; background: #eff6ff; }
        .event-date { font-size: 13.5px; font-weight: 700; color: #1e293b; }
        .event-meta { font-size: 11px; color: #94a3b8; margin-top: 2px; }
        .event-pills { display: flex; gap: 4px; margin-top: 8px; flex-wrap: wrap; }
        .pill {
            padding: 2px 8px; border-radius: 20px; font-size: 10.5px; font-weight: 700;
        }
        .pill-present { background: #d1fae5; color: #065f46; }
        .pill-absent  { background: #fee2e2; color: #991b1b; }
        .pill-total   { background: #eff6ff; color: #1d4ed8; }
        .event-del-btn {
            position: absolute; top: 10px; right: 10px;
            background: none; border: none; color: #d1d5db; cursor: pointer;
            font-size: 12px; padding: 3px 5px; border-radius: 4px;
            transition: color .15s;
        }
        .event-del-btn:hover { color: #ef4444; }

        /* ── Filter strip ────────────────────────────────────── */
        .filter-strip {
            display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; align-items: flex-end;
        }
        .filter-strip select {
            padding: 7px 10px; border: 1.5px solid #e2e8f0; border-radius: 7px;
            font-size: 12px; color: #374151; background: #f8fafc; outline: none;
            font-family: inherit;
        }
        .filter-strip select:focus { border-color: #2563eb; }
        .filter-strip .btn-filter-sm {
            padding: 7px 14px; border: none; border-radius: 7px;
            background: #2563eb; color: #fff; font-size: 12px; font-weight: 700;
            cursor: pointer; font-family: inherit;
        }
        .filter-strip .btn-filter-sm:hover { background: #1d4ed8; }

        /* ── Attendance stats row ────────────────────────────── */
        .att-stats {
            display: grid; grid-template-columns: repeat(3, 1fr);
            gap: 10px; margin-bottom: 18px;
        }
        .att-stat {
            padding: 12px; border-radius: 10px; text-align: center;
        }
        .att-stat .num { font-size: 24px; font-weight: 800; line-height: 1; }
        .att-stat .lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; margin-top: 3px; }
        .att-stat.s-total   { background: #eff6ff; color: #1d4ed8; }
        .att-stat.s-present { background: #d1fae5; color: #065f46; }
        .att-stat.s-absent  { background: #fee2e2; color: #991b1b; }

        /* ── Attendance toolbar ──────────────────────────────── */
        .att-toolbar {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 14px; flex-wrap: wrap; gap: 10px;
        }
        .quick-btns { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
        .quick-lbl { font-size: 12px; color: #6b7280; }
        .quick-btn {
            padding: 6px 12px; border: 1.5px solid #e2e8f0; border-radius: 7px;
            font-size: 12px; font-weight: 700; cursor: pointer; background: #fff;
            transition: all .15s; font-family: inherit;
        }
        .quick-btn.qp { color: #065f46; border-color: #6ee7b7; }
        .quick-btn.qp:hover { background: #d1fae5; }
        .quick-btn.qa { color: #991b1b; border-color: #fca5a5; }
        .quick-btn.qa:hover { background: #fee2e2; }

        .btn-save-att {
            padding: 8px 18px; border: none; border-radius: 8px;
            background: #2563eb; color: #fff;
            font-size: 13px; font-weight: 700; cursor: pointer;
            display: flex; align-items: center; gap: 7px;
            transition: background .15s; font-family: inherit;
        }
        .btn-save-att:hover { background: #1d4ed8; }

        .btn-export-csv {
            padding: 7px 13px; border: 1.5px solid #e2e8f0; border-radius: 7px;
            background: #fff; color: #6b7280; font-size: 12px; font-weight: 600;
            cursor: pointer; text-decoration: none;
            display: inline-flex; align-items: center; gap: 5px;
            transition: all .15s;
        }
        .btn-export-csv:hover { border-color: #2563eb; color: #2563eb; }

        /* ── Attendance table ────────────────────────────────── */
        .att-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .att-table thead th {
            padding: 10px 14px; text-align: left;
            background: #f8fafc; color: #6b7280;
            font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px;
            border-bottom: 1.5px solid #e8eaed;
        }
        .att-table tbody tr { border-bottom: 1px solid #f1f5f9; transition: background .1s; }
        .att-table tbody tr:hover { background: #fafbff; }
        .att-table td { padding: 10px 14px; vertical-align: middle; }

        .f-cell { display: flex; align-items: center; gap: 10px; }
        .f-avatar {
            width: 32px; height: 32px; border-radius: 50%;
            background: #eff6ff; color: #2563eb;
            font-size: 11px; font-weight: 700;
            display: flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .f-name { font-weight: 600; color: #1e293b; font-size: 13px; }
        .f-id   { font-size: 11px; color: #94a3b8; }

        /* ── Status radio pills ──────────────────────────────── */
        .status-radios { display: flex; gap: 4px; }
        .status-radios input[type=radio] { display: none; }
        .status-radios label {
            padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700;
            cursor: pointer; border: 1.5px solid #e2e8f0; color: #94a3b8;
            transition: all .15s; white-space: nowrap;
        }
        .status-radios input[value=present]:checked + label { background: #d1fae5; color: #065f46; border-color: #6ee7b7; }
        .status-radios input[value=absent]:checked  + label { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }

        .remarks-input {
            width: 100%; padding: 5px 8px; border: 1.5px solid #e2e8f0; border-radius: 6px;
            font-size: 12px; color: #374151; outline: none; transition: border-color .15s;
            box-sizing: border-box; font-family: inherit; background: #f8fafc;
        }
        .remarks-input:focus { border-color: #2563eb; background: #fff; }

        /* ── Rating override dropdown ────────────────────────── */
        .override-select {
            padding: 5px 8px; border: 1.5px solid #e2e8f0; border-radius: 6px;
            font-size: 12px; color: #374151; outline: none; background: #f8fafc;
            font-family: inherit; cursor: pointer; transition: border-color .15s;
            min-width: 90px;
        }
        .override-select:focus { border-color: #2563eb; background: #fff; }
        .override-select.has-override {
            border-color: #f59e0b; background: #fffbeb; color: #92400e; font-weight: 700;
        }
        .override-hint {
            font-size: 10px; color: #94a3b8; margin-top: 3px; line-height: 1.3;
        }

        /* ── Empty state ─────────────────────────────────────── */
        .empty-state {
            text-align: center; padding: 52px 24px; color: #94a3b8;
        }
        .empty-state i { font-size: 40px; display: block; margin-bottom: 12px; color: #d1d5db; }
        .empty-state p { margin: 0; font-size: 13px; }
    </style>
</head>
<body>
<div class="dashboard-container">
    <?php $nav_active = 'flag-attendance'; include 'nav_sidebar.php'; ?>

    <header class="welcome-header">
        <div class="header-content">
            <div class="welcome-text">
                <h1>Flag Raising Attendance</h1>
                <p>Log and track faculty attendance per flag raising event</p>
            </div>
        </div>
    </header>

    <main class="main-content">
        <?php if ($msg): ?>
            <div class="alert alert-<?= $msg_type ?>">
                <i class="fas fa-<?= $msg_type === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
                <?= htmlspecialchars($msg) ?>
            </div>
        <?php endif; ?>

        <div class="flag-layout">

            <!-- ── LEFT COLUMN ──────────────────────────────────── -->
            <div style="display:flex;flex-direction:column;gap:16px;">

                <!-- Create Event -->
                <div class="panel-card">
                    <div class="panel-header">
                        <h3><i class="fas fa-plus-circle" style="color:#2563eb;font-size:13px;"></i> Create Event</h3>
                    </div>
                    <div class="panel-body">
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="create_event">
                            <div class="form-row">
                                <label>Event Date</label>
                                <input type="date" name="event_date" required value="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="form-row">
                                <label>Academic Year</label>
                                <select name="academic_year">
                                    <?php foreach ($all_years as $yr): ?>
                                        <option value="<?= htmlspecialchars($yr) ?>" <?= $yr === $active_year ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($yr) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <label>Semester</label>
                                <select name="semester">
                                    <option value="1st" <?= $active_sem === '1st' ? 'selected' : '' ?>>1st Semester</option>
                                    <option value="2nd" <?= $active_sem === '2nd' ? 'selected' : '' ?>>2nd Semester</option>
                                </select>
                            </div>
                            <div class="form-row">
                                <label>Notes (optional)</label>
                                <textarea name="notes" rows="2" placeholder="e.g. National Heroes Day ceremony"></textarea>
                            </div>
                            <button type="submit" class="btn-create-event">
                                <i class="fas fa-flag"></i> Create &amp; Auto-log Faculty
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Events List -->
                <div class="panel-card">
                    <div class="panel-header">
                        <h3><i class="fas fa-calendar-alt" style="color:#f59e0b;font-size:13px;"></i> Events</h3>
                    </div>
                    <div class="panel-body">
                        <form method="GET" action="" class="filter-strip">
                            <select name="year">
                                <option value="">All Years</option>
                                <?php foreach ($all_years as $yr): ?>
                                    <option value="<?= htmlspecialchars($yr) ?>" <?= $filter_year === $yr ? 'selected' : '' ?>><?= htmlspecialchars($yr) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="sem">
                                <option value="">All Sems</option>
                                <option value="1st" <?= $filter_sem === '1st' ? 'selected' : '' ?>>1st</option>
                                <option value="2nd" <?= $filter_sem === '2nd' ? 'selected' : '' ?>>2nd</option>
                            </select>
                            <button type="submit" class="btn-filter-sm">Filter</button>
                            <a href="flag_attendance.php" style="font-size:12px;color:#94a3b8;align-self:center;text-decoration:none;">Clear</a>
                        </form>

                        <?php if (empty($events)): ?>
                            <div class="empty-state" style="padding:24px 0;">
                                <i class="fas fa-flag"></i>
                                <p>No events yet. Create one above.</p>
                            </div>
                        <?php else: ?>
                            <div class="events-list" style="padding:0;">
                                <?php foreach ($events as $ev):
                                    $is_active = ($ev['id'] == $view_event_id);
                                    $day_name  = date('l, F j, Y', strtotime($ev['event_date']));
                                ?>
                                    <div class="event-item <?= $is_active ? 'active' : '' ?>"
                                         onclick="window.location='flag_attendance.php?event=<?= $ev['id'] ?>&year=<?= urlencode($filter_year) ?>&sem=<?= urlencode($filter_sem) ?>'">
                                        <div class="event-date"><?= $day_name ?></div>
                                        <div class="event-meta">
                                            <?= htmlspecialchars($ev['academic_year']) ?> · <?= htmlspecialchars($ev['semester']) ?> Sem
                                            <?php if ($ev['notes']): ?> · <?= htmlspecialchars($ev['notes']) ?><?php endif; ?>
                                        </div>
                                        <div class="event-pills">
                                            <span class="pill pill-total"><?= $ev['total_faculty'] ?> faculty</span>
                                            <span class="pill pill-present"><?= $ev['present_count'] ?> present</span>
                                            <span class="pill pill-absent"><?= $ev['absent_count'] ?> absent</span>
                                        </div>
                                        <form method="POST" action="" onsubmit="return confirm('Delete this event and all its attendance records?');" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="delete_event">
                                            <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
                                            <button type="submit" class="event-del-btn" title="Delete event" onclick="event.stopPropagation();">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ── RIGHT: Attendance Sheet ──────────────────────── -->
            <div class="panel-card">
                <?php if (!$view_event_id || !$event_detail): ?>
                    <div class="empty-state">
                        <i class="fas fa-hand-pointer"></i>
                        <p>Select an event on the left to view and edit attendance.</p>
                    </div>
                <?php else:
                    $present_c = count(array_filter($event_attendance, fn($a) => $a['status'] === 'present'));
                    $absent_c  = count(array_filter($event_attendance, fn($a) => $a['status'] === 'absent'));
                    $total_c   = count($event_attendance);
                ?>
                    <div class="panel-header">
                        <h3>
                            <i class="fas fa-flag" style="color:#2563eb;font-size:13px;"></i>
                            <?= date('l, F j, Y', strtotime($event_detail['event_date'])) ?>
                        </h3>
                        <a href="flag_attendance.php?event=<?= $view_event_id ?>&year=<?= urlencode($filter_year) ?>&sem=<?= urlencode($filter_sem) ?>&export=1"
                           class="btn-export-csv">
                            <i class="fas fa-download"></i> Export CSV
                        </a>
                    </div>
                    <div class="panel-body">
                        <!-- Stats -->
                        <div class="att-stats">
                            <div class="att-stat s-total"><div class="num"><?= $total_c ?></div><div class="lbl">Total</div></div>
                            <div class="att-stat s-present"><div class="num"><?= $present_c ?></div><div class="lbl">Present</div></div>
                            <div class="att-stat s-absent"><div class="num"><?= $absent_c ?></div><div class="lbl">Absent</div></div>
                        </div>

                        <form method="POST" action="flag_attendance.php?event=<?= $view_event_id ?>&year=<?= urlencode($filter_year) ?>&sem=<?= urlencode($filter_sem) ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="save_attendance">
                            <input type="hidden" name="event_id" value="<?= $view_event_id ?>">

                            <div class="att-toolbar">
                                <div class="quick-btns">
                                    <span class="quick-lbl">Mark all:</span>
                                    <button type="button" class="quick-btn qp" onclick="markAll('present')">
                                        <i class="fas fa-check"></i> Present
                                    </button>
                                    <button type="button" class="quick-btn qa" onclick="markAll('absent')">
                                        <i class="fas fa-times"></i> Absent
                                    </button>
                                </div>
                                <button type="submit" class="btn-save-att">
                                    <i class="fas fa-save"></i> Save Attendance
                                </button>
                            </div>

                            <?php if (empty($event_attendance)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-users-slash"></i>
                                    <p>No faculty found in the system.</p>
                                </div>
                            <?php else: ?>
                                <div style="overflow-x:auto;">
                                    <table class="att-table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Faculty</th>
                                                <th>Program</th>
                                                <th>Status</th>
                                                <th>Remarks</th>
                                                <th>Rating Override</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($event_attendance as $i => $att):
                                            $initials = '';
                                            foreach (explode(' ', $att['name']) as $n) { if ($n) $initials .= $n[0]; }
                                            $initials = strtoupper(substr($initials, 0, 2));
                                        ?>
                                            <tr>
                                                <td style="color:#94a3b8;font-size:12px;"><?= $i+1 ?></td>
                                                <td>
                                                    <div class="f-cell">
                                                        <div class="f-avatar"><?= htmlspecialchars($initials) ?></div>
                                                        <div>
                                                            <div class="f-name"><?= htmlspecialchars($att['name']) ?></div>
                                                            <div class="f-id"><?= htmlspecialchars($att['faculty_id']) ?></div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td style="font-size:12px;color:#6b7280;"><?= htmlspecialchars($att['program'] ?? '—') ?></td>
                                                <td>
                                                    <div class="status-radios">
                                                        <input type="radio" name="status[<?= htmlspecialchars($att['faculty_id']) ?>]"
                                                               id="p_<?= $i ?>" value="present"
                                                               <?= $att['status'] === 'present' ? 'checked' : '' ?>>
                                                        <label for="p_<?= $i ?>">Present</label>

                                                        <input type="radio" name="status[<?= htmlspecialchars($att['faculty_id']) ?>]"
                                                               id="a_<?= $i ?>" value="absent"
                                                               <?= $att['status'] === 'absent' ? 'checked' : '' ?>>
                                                        <label for="a_<?= $i ?>">Absent</label>
                                                    </div>
                                                </td>
                                                <td>
                                                    <input type="text" name="remarks[<?= htmlspecialchars($att['faculty_id']) ?>]"
                                                           class="remarks-input"
                                                           placeholder="Optional note…"
                                                           value="<?= htmlspecialchars($att['remarks']) ?>">
                                                </td>
                                                <td>
                                                    <?php
                                                        $cur_override = $existing_overrides[$att['faculty_id']] ?? '';
                                                        $has_override = $cur_override !== '';
                                                    ?>
                                                    <select name="rating_override[<?= htmlspecialchars($att['faculty_id']) ?>]"
                                                            class="override-select <?= $has_override ? 'has-override' : '' ?>"
                                                            onchange="this.classList.toggle('has-override', this.value !== '')">
                                                        <option value="">— auto —</option>
                                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                                            <option value="<?= $s ?>" <?= $cur_override == $s ? 'selected' : '' ?>>
                                                                <?= $s ?> star<?= $s > 1 ? 's' : '' ?>
                                                            </option>
                                                        <?php endfor; ?>
                                                    </select>
                                                    <div class="override-hint">
                                                        <?php if ($has_override): ?>
                                                            <span style="color:#f59e0b;">⚠ Override active</span>
                                                        <?php else: ?>
                                                            Present=5, Absent=1
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div style="margin-top:16px;display:flex;justify-content:flex-end;">
                                    <button type="submit" class="btn-save-att">
                                        <i class="fas fa-save"></i> Save Attendance
                                    </button>
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </main>
</div>

<script>
function markAll(status) {
    document.querySelectorAll('input[type=radio][value=' + status + ']').forEach(r => {
        r.checked = true;
    });
}
</script>
</body>
</html>
