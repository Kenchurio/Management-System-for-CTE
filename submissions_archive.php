<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$user_stmt->bind_param("i", $_SESSION["user_id"]);
$user_stmt->execute();
$user_data = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if(!in_array($user_data['role'], ['admin', 'secretary'])) {
    header("Location: dashboard.php");
    exit;
}
$user_role = $user_data['role'];

// ── Filters ──────────────────────────────────────────────────────────────────
$filter_faculty    = trim($_GET['faculty']    ?? '');
$filter_year       = trim($_GET['year']       ?? '');
$filter_semester   = trim($_GET['semester']   ?? '');
$filter_req        = trim($_GET['requirement'] ?? '');
$filter_category   = trim($_GET['category']   ?? '');

// ── Fetch distinct academic years for dropdown ────────────────────────────────
$years_result = $conn->query("SELECT DISTINCT academic_year FROM deadline_requirement_groups ORDER BY academic_year DESC");
$academic_years = [];
while ($row = $years_result->fetch_assoc()) {
    $academic_years[] = $row['academic_year'];
}

// ── Fetch faculty list for autocomplete/filter ────────────────────────────────
$faculty_result = $conn->query("SELECT faculty_id, CONCAT(firstname, ' ', lastname) as name, program FROM users WHERE role = 'faculty' ORDER BY firstname ASC");
$faculty_list = [];
while ($row = $faculty_result->fetch_assoc()) {
    $faculty_list[] = $row;
}

// ── Build main query ──────────────────────────────────────────────────────────
$where_clauses = ["fs.status = 'approved'", "fs.submission_type = 'requirement'"];
$params        = [];
$param_types   = '';

if (!empty($filter_faculty)) {
    $where_clauses[] = "(LOWER(fs.faculty_name) LIKE ? OR fs.faculty_id LIKE ?)";
    $like = '%' . strtolower($filter_faculty) . '%';
    $params[]      = $like;
    $params[]      = '%' . $filter_faculty . '%';
    $param_types  .= 'ss';
}

if (!empty($filter_year)) {
    $where_clauses[] = "drg.academic_year = ?";
    $params[]        = $filter_year;
    $param_types    .= 's';
}

if (!empty($filter_semester)) {
    $where_clauses[] = "drg.semester = ?";
    $params[]        = $filter_semester;
    $param_types    .= 's';
}

if (!empty($filter_req)) {
    $where_clauses[] = "LOWER(rd.requirement_name) LIKE ?";
    $params[]        = '%' . strtolower($filter_req) . '%';
    $param_types    .= 's';
}

if (!empty($filter_category)) {
    $where_clauses[] = "rl.category = ?";
    $params[]        = $filter_category;
    $param_types    .= 's';
}

// ── CSV Export ────────────────────────────────────────────────────────────────

// ── CSV Export ────────────────────────────────────────────────────────────────

$where_sql = implode(' AND ', $where_clauses);

$main_query = "
    SELECT
        fs.id                 AS submission_id,
        fs.faculty_id,
        fs.faculty_name,
        fs.file_path,
        fs.file_name,
        fs.submission_date,
        fs.notes              AS faculty_notes,
        fs.course_number,
        rd.requirement_name,
        rd.deadline_date,
        rd.program,
        rl.category           AS sa_category,
        drg.academic_year,
        drg.semester,
        u.program             AS faculty_program,
        CASE
            WHEN fs.submission_date <= rd.deadline_date THEN 'on_time'
            ELSE 'late'
        END AS timeliness
    FROM faculty_submissions fs
    LEFT JOIN requirements_deadlines rd  ON fs.requirement_id = rd.id
    LEFT JOIN deadline_requirement_groups drg ON rd.group_id = drg.id
    LEFT JOIN requirement_library rl     ON rd.requirement_library_id = rl.id
    LEFT JOIN users u                    ON fs.faculty_id = u.faculty_id AND u.role = 'faculty'
    WHERE $where_sql
    ORDER BY drg.academic_year DESC, drg.semester DESC, fs.faculty_name ASC, fs.submission_date DESC
";

$stmt = $conn->prepare($main_query);
if (!empty($params)) {
    $stmt->bind_param($param_types, ...$params);
}
$stmt->execute();
$submissions_result = $stmt->get_result();
$all_submissions = [];
while ($row = $submissions_result->fetch_assoc()) {
    $all_submissions[] = $row;
}
$stmt->close();

// ── CSV Export handler ─────────────────────────────────────────────────────────
if (isset($_GET['export_csv'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="submissions_archive_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Faculty ID','Faculty Name','Program','Document','SA Category','Academic Year','Semester','Deadline','Submitted','Timeliness']);
    foreach ($all_submissions as $s) {
        fputcsv($out, [
            $s['faculty_id'], $s['faculty_name'], $s['faculty_program'] ?? '',
            $s['requirement_name'], sa_full_label($s['sa_category'] ?? ''),
            $s['academic_year'] ?? '', $s['semester'] ?? '',
            $s['deadline_date'] ?? '', $s['submission_date'] ?? '', ucfirst(str_replace('_',' ',$s['timeliness']))
        ]);
    }
    fclose($out);
    exit;
}

// ── Stats ─────────────────────────────────────────────────────────────────────
$total_approved     = count($all_submissions);
$unique_faculty     = count(array_unique(array_column($all_submissions, 'faculty_id')));
$on_time_count      = count(array_filter($all_submissions, fn($r) => $r['timeliness'] === 'on_time'));

// ── SA category label helper ──────────────────────────────────────────────────
function sa_label(string $cat): string {
    $map = [
        'SA1_instructional_materials' => 'SA1',
        'SA2_classroom_instruction'   => 'SA2',
        'SA3_actual_teaching'         => 'SA3',
        'SA4_assessment'              => 'SA4',
        'SA5_flag_raising'            => 'SA5',
    ];
    return $map[$cat] ?? strtoupper(substr($cat, 0, 3));
}

function sa_color(string $cat): string {
    $map = [
        'SA1_instructional_materials' => '#6366f1',
        'SA2_classroom_instruction'   => '#0ea5e9',
        'SA3_actual_teaching'         => '#10b981',
        'SA4_assessment'              => '#f59e0b',
        'SA5_flag_raising'            => '#ec4899',
    ];
    return $map[$cat] ?? '#94a3b8';
}

function sa_full_label(string $cat): string {
    $map = [
        'SA1_instructional_materials' => 'SA1: Instructional Materials',
        'SA2_classroom_instruction'   => 'SA2: Classroom Instruction',
        'SA3_actual_teaching'         => 'SA3: Actual Teaching',
        'SA4_assessment'              => 'SA4: Assessment Activities',
        'SA5_flag_raising'            => 'SA5: Flag Raising Ceremony',
    ];
    return $map[$cat] ?? $cat;
}

// Group submissions by faculty → then by year/semester for the grouped view
$grouped = [];
foreach ($all_submissions as $sub) {
    $fid   = $sub['faculty_id'];
    $group = ($sub['academic_year'] ?? 'Unknown') . ' — ' . ($sub['semester'] ?? '?') . ' Sem';
    $grouped[$fid]['name']    = $sub['faculty_name'];
    $grouped[$fid]['program'] = $sub['faculty_program'] ?? '';
    $grouped[$fid]['groups'][$group][] = $sub;
}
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
    <title>Submissions Archive — NotiFi</title>
    <style>
        /* ── Layout ──────────────────────────────────────────────────────── */
        .dashboard::-webkit-scrollbar { width: 6px; }
        .dashboard::-webkit-scrollbar-track { background: rgba(255,255,255,.05); }
        .dashboard::-webkit-scrollbar-thumb { background: rgba(255,255,255,.1); border-radius: 3px; }
        .dashboard::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,.2); }

        .welcome-header { grid-column: 2; grid-row: 1; }
        .main-content   { grid-column: 2; grid-row: 2; padding: 24px; }

        /* ── Stat cards ───────────────────────────────────────────────────── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: #fff;
            padding: 18px 20px;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,.07);
            border-left: 4px solid #2563eb;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .stat-card:nth-child(2) { border-left-color: #10b981; }
        .stat-card:nth-child(3) { border-left-color: #f59e0b; }
        .stat-icon {
            width: 42px; height: 42px;
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .stat-card:nth-child(1) .stat-icon { background: #eff6ff; color: #2563eb; }
        .stat-card:nth-child(2) .stat-icon { background: #d1fae5; color: #10b981; }
        .stat-card:nth-child(3) .stat-icon { background: #fef3c7; color: #f59e0b; }
        .stat-label { font-size: 11px; font-weight: 600; color: #6b7280; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 2px; }
        .stat-value { font-size: 28px; font-weight: 700; color: #1e293b; line-height: 1; }

        /* ── Filter bar ───────────────────────────────────────────────────── */
        .filter-card {
            background: #fff;
            border-radius: 14px;
            padding: 20px 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,.07);
            margin-bottom: 24px;
        }
        .filter-card h3 {
            font-size: 14px; font-weight: 700; color: #374151;
            margin: 0 0 14px; display: flex; align-items: center; gap: 8px;
        }
        .filter-grid {
            display: grid;
            grid-template-columns: 1.5fr 1fr 0.8fr 1.2fr 1.2fr auto;
            gap: 12px;
            align-items: end;
        }
        .filter-group label {
            display: block; font-size: 11px; font-weight: 600;
            color: #6b7280; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 6px;
        }
        .filter-group select,
        .filter-group input {
            width: 100%; padding: 9px 12px;
            border: 1.5px solid #e5e7eb; border-radius: 8px;
            font-size: 13px; color: #374151;
            background: #f9fafb;
            outline: none; transition: border-color .2s;
            box-sizing: border-box;
        }
        .filter-group select:focus,
        .filter-group input:focus { border-color: #5b8def; background: #fff; }
        .btn-filter {
            padding: 9px 20px; border: none; border-radius: 8px;
            background: #2563eb; color: #fff;
            font-size: 13px; font-weight: 600; cursor: pointer;
            display: flex; align-items: center; gap: 7px;
            white-space: nowrap; transition: background .2s;
        }
        .btn-filter:hover { background: #1d4ed8; }
        .btn-clear {
            padding: 9px 14px; border: 1.5px solid #e5e7eb; border-radius: 8px;
            background: #fff; color: #6b7280;
            font-size: 13px; cursor: pointer;
            transition: all .2s; white-space: nowrap;
        }
        .btn-clear:hover { border-color: #5b8def; color: #5b8def; }

        /* ── View toggle ──────────────────────────────────────────────────── */
        .view-toolbar {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 16px;
        }
        .result-count { font-size: 13px; color: #6b7280; }
        .result-count strong { color: #1e3a5f; }
        .view-toggle { display: flex; gap: 6px; }
        .toggle-btn {
            padding: 7px 14px; border: 1.5px solid #e5e7eb; border-radius: 8px;
            background: #fff; color: #6b7280; font-size: 12px; font-weight: 600;
            cursor: pointer; transition: all .15s; display: flex; align-items: center; gap: 5px;
        }
        .toggle-btn.active { background: #2563eb; color: #fff; border-color: #2563eb; }

        /* ── Table view ───────────────────────────────────────────────────── */
        .archive-card {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,.07);
            overflow: hidden;
        }
        .archive-table {
            width: 100%; border-collapse: collapse; font-size: 13px;
        }
        .archive-table thead th {
            padding: 13px 16px; text-align: left;
            background: #f8fafc; color: #6b7280;
            font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px;
            border-bottom: 1.5px solid #e5e7eb;
        }
        .archive-table tbody tr {
            border-bottom: 1px solid #f1f5f9;
            transition: background .15s;
        }
        .archive-table tbody tr:hover { background: #f8fafc; }
        .archive-table tbody tr:last-child { border-bottom: none; }
        .archive-table td { padding: 12px 16px; color: #374151; vertical-align: middle; }

        .faculty-cell { display: flex; align-items: center; gap: 10px; }
        .faculty-avatar {
            width: 34px; height: 34px; border-radius: 50%;
            background: #2563eb;
            color: #fff; font-size: 12px; font-weight: 700;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .faculty-name { font-weight: 600; color: #1e293b; }
        .faculty-id   { font-size: 11px; color: #9ca3af; }

        .sa-badge {
            display: inline-block; padding: 3px 8px;
            border-radius: 6px; font-size: 11px; font-weight: 700;
            color: #fff;
        }
        .badge-ontime  { background: #10b981; }
        .badge-late    { background: #f59e0b; }

        .doc-link {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 5px 10px; border-radius: 7px;
            background: #eff6ff; color: #2563eb; font-size: 12px; font-weight: 600;
            text-decoration: none; border: 1px solid #bfdbfe;
            transition: all .15s; white-space: nowrap;
        }
        .doc-link:hover { background: #dbeafe; }
        .doc-link-download {
            background: #f0fdf4; color: #16a34a; border-color: #bbf7d0;
        }
        .doc-link-download:hover { background: #dcfce7; }

        /* ── Grouped view ─────────────────────────────────────────────────── */
        .faculty-block {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,.07);
            margin-bottom: 18px;
            overflow: hidden;
        }
        .faculty-block-header {
            padding: 16px 20px;
            background: #2563eb;
            display: flex; align-items: center; gap: 14px;
            cursor: pointer; user-select: none;
        }
        .faculty-block-header:hover { opacity: .95; }
        .faculty-avatar-lg {
            width: 44px; height: 44px; border-radius: 50%;
            background: rgba(255,255,255,.2);
            color: #fff; font-size: 14px; font-weight: 700;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; border: 2px solid rgba(255,255,255,.4);
        }
        .faculty-block-info { flex: 1; }
        .faculty-block-info .fname { color: #fff; font-size: 15px; font-weight: 700; }
        .faculty-block-info .fmeta { color: rgba(255,255,255,.75); font-size: 12px; margin-top: 2px; }
        .faculty-block-count {
            background: rgba(255,255,255,.2);
            color: #fff; font-size: 12px; font-weight: 700;
            padding: 4px 12px; border-radius: 20px;
        }
        .block-toggle-icon { color: rgba(255,255,255,.8); font-size: 14px; margin-left: 6px; transition: transform .2s; }
        .faculty-block.collapsed .block-toggle-icon { transform: rotate(-90deg); }

        .semester-section { padding: 0 20px 4px; }
        .semester-label {
            font-size: 11px; font-weight: 700; color: #6b7280;
            text-transform: uppercase; letter-spacing: .5px;
            padding: 14px 0 8px; border-bottom: 1px solid #f1f5f9;
            margin-bottom: 2px;
        }
        .doc-row {
            display: grid;
            grid-template-columns: 1fr 110px 100px 90px auto;
            gap: 10px; align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f8fafc;
            font-size: 13px;
        }
        .doc-row:last-child { border-bottom: none; }
        .doc-name { font-weight: 600; color: #1e3a5f; }
        .doc-sub-date { color: #9ca3af; font-size: 12px; margin-top: 2px; }
        .doc-actions { display: flex; gap: 6px; }

        /* ── Empty state ──────────────────────────────────────────────────── */
        .empty-state {
            text-align: center; padding: 60px 24px; color: #9ca3af;
        }
        .empty-state i { font-size: 48px; margin-bottom: 16px; display: block; color: #d1d5db; }
        .empty-state p { font-size: 15px; margin: 0; }

        /* ── Responsive ───────────────────────────────────────────────────── */
        @media (max-width: 900px) {
            .filter-grid { grid-template-columns: 1fr 1fr; }
            .archive-table { font-size: 12px; }
            .doc-row { grid-template-columns: 1fr auto; }
            .doc-row > *:not(:first-child):not(:last-child) { display: none; }
        }
        @media (max-width: 768px) {
            .main-content { padding: 16px; }
            .filter-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="dashboard-container">
    <!-- Sidebar -->
    <?php $nav_active = 'submissions-archive'; include 'nav_sidebar.php'; ?>

    <!-- Header -->
    <header class="welcome-header">
        <div class="header-content">
            <div class="welcome-text">
                <h1>Submissions Archive</h1>
                <p>Browse and retrieve all approved faculty documents</p>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="main-content">

        <!-- Stat Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-file-check"></i></div>
                <div>
                    <div class="stat-label">Approved Documents</div>
                    <div class="stat-value"><?= $total_approved ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-users"></i></div>
                <div>
                    <div class="stat-label">Faculty with Submissions</div>
                    <div class="stat-value"><?= $unique_faculty ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div>
                    <div class="stat-label">Submitted On-Time</div>
                    <div class="stat-value"><?= $on_time_count ?></div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="filter-card">
            <h3><i class="fas fa-filter" style="color:#5b8def"></i> Search &amp; Filter</h3>
            <form method="GET" action="">
                <div class="filter-grid">
                    <div class="filter-group">
                        <label>Faculty Name / ID</label>
                        <input type="text" name="faculty"
                               placeholder="e.g. Juan dela Cruz or T124"
                               value="<?= htmlspecialchars($filter_faculty) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Academic Year</label>
                        <select name="year">
                            <option value="">All Years</option>
                            <?php foreach ($academic_years as $yr): ?>
                                <option value="<?= htmlspecialchars($yr) ?>"
                                    <?= $filter_year === $yr ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($yr) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Semester</label>
                        <select name="semester">
                            <option value="">All</option>
                            <option value="1st" <?= $filter_semester === '1st' ? 'selected' : '' ?>>1st Semester</option>
                            <option value="2nd" <?= $filter_semester === '2nd' ? 'selected' : '' ?>>2nd Semester</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Document / Requirement</label>
                        <input type="text" name="requirement"
                               placeholder="e.g. Grade Sheet"
                               value="<?= htmlspecialchars($filter_req) ?>">
                    </div>
                    <div class="filter-group">
                        <label>SA Category</label>
                        <select name="category">
                            <option value="">All Categories</option>
                            <option value="SA1_instructional_materials" <?= $filter_category === 'SA1_instructional_materials' ? 'selected' : '' ?>>SA1: Instructional Materials</option>
                            <option value="SA2_classroom_instruction"   <?= $filter_category === 'SA2_classroom_instruction'   ? 'selected' : '' ?>>SA2: Classroom Instruction</option>
                            <option value="SA3_actual_teaching"         <?= $filter_category === 'SA3_actual_teaching'         ? 'selected' : '' ?>>SA3: Actual Teaching</option>
                            <option value="SA4_assessment"              <?= $filter_category === 'SA4_assessment'              ? 'selected' : '' ?>>SA4: Assessment Activities</option>
                            <option value="SA5_flag_raising"            <?= $filter_category === 'SA5_flag_raising'            ? 'selected' : '' ?>>SA5: Flag Raising Ceremony</option>
                        </select>
                    </div>
                    <div style="display:flex;gap:6px;align-items:flex-end;">
                        <button type="submit" class="btn-filter">
                            <i class="fas fa-search"></i> Search
                        </button>
                        <a href="submissions_archive.php" class="btn-clear">Clear</a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Export button -->
        <div style="display:flex;justify-content:flex-end;margin-bottom:10px;">
            <a href="submissions_archive.php?<?= http_build_query(array_filter(['faculty'=>$filter_faculty,'year'=>$filter_year,'semester'=>$filter_semester,'requirement'=>$filter_req,'category'=>$filter_category,'export_csv'=>'1'])) ?>"
               style="padding:7px 16px;border:1.5px solid #e5e7eb;border-radius:8px;background:#fff;color:#6b7280;font-size:12px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:6px;transition:all .15s;"
               onmouseover="this.style.borderColor='#5b8def';this.style.color='#5b8def';"
               onmouseout="this.style.borderColor='#e5e7eb';this.style.color='#6b7280';">
                <i class="fas fa-download"></i> Export CSV
            </a>
        </div>

        <!-- View Toolbar -->
        <div class="view-toolbar">
            <div class="result-count">
                Showing <strong><?= $total_approved ?></strong> approved document<?= $total_approved !== 1 ? 's' : '' ?>
                <?php if ($filter_faculty || $filter_year || $filter_semester || $filter_req): ?>
                    <span style="color:#5b8def; margin-left:6px;">(filtered)</span>
                <?php endif; ?>
            </div>
            <div class="view-toggle">
                <button class="toggle-btn active" id="btn-table" onclick="switchView('table')">
                    <i class="fas fa-table"></i> Table
                </button>
                <button class="toggle-btn" id="btn-grouped" onclick="switchView('grouped')">
                    <i class="fas fa-layer-group"></i> By Faculty
                </button>
            </div>
        </div>

        <!-- ══ TABLE VIEW ══════════════════════════════════════════════════ -->
        <div id="view-table">
        <?php if (empty($all_submissions)): ?>
            <div class="archive-card">
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <p>No approved submissions found<?= ($filter_faculty || $filter_year || $filter_semester || $filter_req) ? ' matching your filters' : '' ?>.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="archive-card">
                <table class="archive-table">
                    <thead>
                        <tr>
                            <th>Faculty</th>
                            <th>Document</th>
                            <th>SA Category</th>
                            <th>Academic Year</th>
                            <th>Sem</th>
                            <th>Deadline</th>
                            <th>Submitted</th>
                            <th>Timeliness</th>
                            <th>File</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($all_submissions as $sub):
                        $initials = '';
                        foreach (explode(' ', $sub['faculty_name']) as $n) {
                            if (!empty($n)) $initials .= strtoupper($n[0]);
                        }
                        $cat   = $sub['sa_category'] ?? '';
                        $ext   = strtolower(pathinfo($sub['file_path'] ?? '', PATHINFO_EXTENSION));
                        $file_icon = match($ext) {
                            'pdf'  => 'fa-file-pdf',
                            'docx', 'doc' => 'fa-file-word',
                            'jpg','jpeg','png','gif' => 'fa-file-image',
                            default => 'fa-file',
                        };
                    ?>
                        <tr>
                            <td>
                                <div class="faculty-cell">
                                    <div class="faculty-avatar"><?= htmlspecialchars($initials) ?></div>
                                    <div>
                                        <div class="faculty-name"><?= htmlspecialchars($sub['faculty_name']) ?></div>
                                        <div class="faculty-id"><?= htmlspecialchars($sub['faculty_id']) ?> · <?= htmlspecialchars($sub['faculty_program'] ?? '') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td style="font-weight:600; color:#1e293b;">
                                    <?= htmlspecialchars($sub['requirement_name']) ?>
                                    <?php if(!empty($sub['course_number'])): ?>
                                    <br><small style="color:#64748b; font-weight:normal;">Course <?= (int)$sub['course_number'] ?></small>
                                    <?php endif; ?>
                                </td>
                            <td>
                                <?php if ($cat): ?>
                                    <span class="sa-badge" style="background:<?= sa_color($cat) ?>">
                                        <?= sa_label($cat) ?>
                                    </span>
                                <?php else: ?><span style="color:#ccc">—</span><?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($sub['academic_year'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($sub['semester'] ?? '—') ?></td>
                            <td style="color:#6b7280; font-size:12px;">
                                <?= $sub['deadline_date'] ? date('M d, Y', strtotime($sub['deadline_date'])) : '—' ?>
                            </td>
                            <td style="color:#6b7280; font-size:12px;">
                                <?= $sub['submission_date'] ? date('M d, Y', strtotime($sub['submission_date'])) : '—' ?>
                            </td>
                            <td>
                                <span class="sa-badge <?= $sub['timeliness'] === 'on_time' ? 'badge-ontime' : 'badge-late' ?>">
                                    <?= $sub['timeliness'] === 'on_time' ? 'On-time' : 'Late' ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($sub['file_path'])): ?>
                                    <div style="display:flex;gap:5px;flex-wrap:wrap;">
                                        <a href="preview_document.php?file=<?= urlencode($sub['file_path']) ?>"
                                           target="_blank" class="doc-link" title="Preview document">
                                            <i class="fas <?= $file_icon ?>"></i> View
                                        </a>
                                        <a href="preview_document.php?file=<?= urlencode($sub['file_path']) ?>&download=1"
                                           class="doc-link doc-link-download" title="Download document">
                                            <i class="fas fa-download"></i>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <span style="color:#d1d5db; font-size:12px;">No file</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        </div>

        <!-- ══ GROUPED BY FACULTY VIEW ════════════════════════════════════ -->
        <div id="view-grouped" style="display:none;">
        <?php if (empty($grouped)): ?>
            <div class="archive-card">
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <p>No approved submissions found.</p>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($grouped as $fid => $fdata):
                $initials = '';
                foreach (explode(' ', $fdata['name']) as $n) {
                    if (!empty($n)) $initials .= strtoupper($n[0]);
                }
                $total_docs = array_sum(array_map('count', $fdata['groups']));
            ?>
                <div class="faculty-block" id="block-<?= htmlspecialchars($fid) ?>">
                    <div class="faculty-block-header" onclick="toggleBlock('<?= htmlspecialchars($fid) ?>')">
                        <div class="faculty-avatar-lg"><?= htmlspecialchars($initials) ?></div>
                        <div class="faculty-block-info">
                            <div class="fname"><?= htmlspecialchars($fdata['name']) ?></div>
                            <div class="fmeta"><?= htmlspecialchars($fid) ?> · <?= htmlspecialchars($fdata['program']) ?></div>
                        </div>
                        <div class="faculty-block-count"><?= $total_docs ?> doc<?= $total_docs !== 1 ? 's' : '' ?></div>
                        <i class="fas fa-chevron-down block-toggle-icon"></i>
                    </div>
                    <div class="block-body">
                        <?php foreach ($fdata['groups'] as $semester_label => $docs): ?>
                            <div class="semester-section">
                                <div class="semester-label"><?= htmlspecialchars($semester_label) ?></div>
                                <?php foreach ($docs as $doc):
                                    $cat = $doc['sa_category'] ?? '';
                                    $ext = strtolower(pathinfo($doc['file_path'] ?? '', PATHINFO_EXTENSION));
                                    $file_icon = match($ext) {
                                        'pdf'  => 'fa-file-pdf',
                                        'docx','doc' => 'fa-file-word',
                                        'jpg','jpeg','png','gif' => 'fa-file-image',
                                        default => 'fa-file',
                                    };
                                ?>
                                <div class="doc-row">
                                    <div>
                                        <div class="doc-name">
                                            <?php if ($cat): ?>
                                                <span class="sa-badge" style="background:<?= sa_color($cat) ?>; margin-right:6px;">
                                                    <?= sa_label($cat) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?= htmlspecialchars($doc['requirement_name']) ?>
                                        </div>
                                        <div class="doc-sub-date">
                                            Submitted: <?= $doc['submission_date'] ? date('M d, Y · g:i A', strtotime($doc['submission_date'])) : '—' ?>
                                            <?php if (!empty($doc['faculty_notes'])): ?>
                                                · <em style="color:#9ca3af"><?= htmlspecialchars($doc['faculty_notes']) ?></em>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div style="text-align:center; color:#6b7280; font-size:12px;">
                                        <?= $doc['deadline_date'] ? date('M d, Y', strtotime($doc['deadline_date'])) : '—' ?>
                                        <div style="font-size:10px;color:#9ca3af;">Deadline</div>
                                    </div>
                                    <div style="text-align:center;">
                                        <span class="sa-badge <?= $doc['timeliness'] === 'on_time' ? 'badge-ontime' : 'badge-late' ?>" style="font-size:10px;">
                                            <?= $doc['timeliness'] === 'on_time' ? 'On-time' : 'Late' ?>
                                        </span>
                                    </div>
                                    <div style="text-align:center; font-size:11px; color:#6b7280;">
                                        <i class="fas <?= $file_icon ?>" style="font-size:16px; color:#94a3b8; display:block; margin-bottom:2px;"></i>
                                        <?= strtoupper($ext) ?>
                                    </div>
                                    <div class="doc-actions">
                                        <?php if (!empty($doc['file_path'])): ?>
                                            <a href="preview_document.php?file=<?= urlencode($doc['file_path']) ?>"
                                               target="_blank" class="doc-link" title="View">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                            <a href="preview_document.php?file=<?= urlencode($doc['file_path']) ?>&download=1"
                                               class="doc-link doc-link-download" title="Download">
                                                <i class="fas fa-download"></i>
                                            </a>
                                        <?php else: ?>
                                            <span style="color:#d1d5db;font-size:12px;">No file</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                        <div style="height:8px;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        </div>

    </main>
</div>

<script>
function switchView(view) {
    document.getElementById('view-table').style.display   = view === 'table'   ? 'block' : 'none';
    document.getElementById('view-grouped').style.display = view === 'grouped' ? 'block' : 'none';
    document.getElementById('btn-table').classList.toggle('active',   view === 'table');
    document.getElementById('btn-grouped').classList.toggle('active', view === 'grouped');
    localStorage.setItem('archive_view', view);
}

function toggleBlock(fid) {
    const block = document.getElementById('block-' + fid);
    const body  = block.querySelector('.block-body');
    const collapsed = block.classList.toggle('collapsed');
    body.style.display = collapsed ? 'none' : 'block';
}

// Restore last view preference
document.addEventListener('DOMContentLoaded', () => {
    const saved = localStorage.getItem('archive_view');
    if (saved === 'grouped') switchView('grouped');
});
</script>
</body>
</html>
