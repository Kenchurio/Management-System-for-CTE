<?php
require_once 'session_config.php';
require_once 'ipcr_rating_helper.php';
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

if(!in_array($user_role, ['admin'])) {
    header("Location: dashboard.php");
    exit;
}

$program_filter = isset($_GET['program']) ? $_GET['program'] : '';

$programs_query = "SELECT DISTINCT program FROM users WHERE role = 'faculty' AND program IS NOT NULL AND program != '' ORDER BY program ASC";
$programs_result = mysqli_query($conn, $programs_query);

// ── Ensure faculty_loads table exists ───────────────────────────────────────
$conn->query("
    CREATE TABLE IF NOT EXISTS `faculty_loads` (
        `id`            int(11)           NOT NULL AUTO_INCREMENT,
        `faculty_id`    varchar(30)       NOT NULL,
        `academic_year` varchar(20)       NOT NULL,
        `semester`      enum('1st','2nd') NOT NULL,
        `course_count`  int(11)           NOT NULL DEFAULT 1,
        `created_at`    timestamp         NOT NULL DEFAULT current_timestamp(),
        `updated_at`    timestamp         NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_load` (`faculty_id`, `academic_year`, `semester`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

// ── Ensure manual_ratings table exists ──────────────────────────────────────
$conn->query("
    CREATE TABLE IF NOT EXISTS `manual_ratings` (
        `id`            int(11)           NOT NULL AUTO_INCREMENT,
        `faculty_id`    varchar(30)       NOT NULL,
        `category`      varchar(100)      NOT NULL,
        `score`         decimal(3,1)      NOT NULL,
        `academic_year` varchar(20)       NOT NULL,
        `semester`      enum('1st','2nd') NOT NULL,
        `notes`         text              DEFAULT NULL,
        `rated_by`      int(11)           NOT NULL,
        `created_at`    timestamp         NOT NULL DEFAULT current_timestamp(),
        `updated_at`    timestamp         NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_rating` (`faculty_id`,`category`,`academic_year`,`semester`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

// ── Get active semester ───────────────────────────────────────────────────────
$conn->query("CREATE TABLE IF NOT EXISTS settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT NOT NULL, updated_at DATETIME NOT NULL)");
$active_setting  = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_semester'")->fetch_assoc();
$active_year     = '';
$active_semester = '';
if ($active_setting) {
    $dec             = json_decode($active_setting['setting_value'], true);
    $active_year     = $dec['academic_year'] ?? '';
    $active_semester = $dec['semester']      ?? '';
}

// ── Fetch all manual ratings for the active semester ────────────────────────
$manual_ratings_map = [];
$manual_notes_map   = [];
if ($active_year && $active_semester) {
    $mr_stmt = $conn->prepare("SELECT faculty_id, category, score, notes FROM manual_ratings WHERE academic_year = ? AND semester = ?");
    $mr_stmt->bind_param("ss", $active_year, $active_semester);
    $mr_stmt->execute();
    $mr_result = $mr_stmt->get_result();
    while ($mr = $mr_result->fetch_assoc()) {
        $manual_ratings_map[$mr['faculty_id']][$mr['category']] = (float)$mr['score'];
        $manual_notes_map[$mr['faculty_id']][$mr['category']]   = $mr['notes'] ?? '';
    }
    $mr_stmt->close();
}

/**
 * RATING FORMULA — IPCR EQT SPECIFICATION
 *
 * Uses ipcr_calculate_all() from ipcr_rating_helper.php, which implements:
 *
 *   1. Per-requirement avg score = average of non-null Q, E, T from ipcr_ratings
 *   2. SA3 (Classroom Observation) taken from manual_ratings
 *   3. SA5 (Flag Raising) taken from ipcr_ratings or derived from attendance
 *   4. Total Score    = sum of all per-requirement avg scores
 *   5. Max Possible   = count of scored requirements × 5
 *   6. Overall %      = (Total Score ÷ Max Possible) × 100
 *   7. Final Rating   = Overall % ÷ 20  (maps 0–100% → 0–5)
 *
 * Adjectival thresholds:
 *   4.21–5.00 = Outstanding
 *   3.41–4.20 = Very Satisfactory
 *   2.61–3.40 = Satisfactory
 *   1.81–2.60 = Unsatisfactory
 *   0.00–1.80 = Poor
 *
 * Strategic Activity Weights (sum = 52% of the full evaluation):
 *   SA1 — Instructional Materials : 10%
 *   SA2 — Classroom Instruction   : 10%
 *   SA3 — Classroom Observation   : 25%
 *   SA4 — Assessment Activities   : 10%
 *   SA5 — Flag Raising Ceremony   :  2%
 */

// ── Fetch all faculty for the active semester ─────────────────────────────────
$faculty_query = "
    SELECT
        u.faculty_id,
        CONCAT(u.firstname, ' ', u.lastname) as faculty_name,
        u.program,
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
        (SELECT COUNT(DISTINCT rd2.id)
         FROM requirements_deadlines rd2
         WHERE rd2.program IS NULL OR rd2.program = '' OR rd2.program = u.program
        ) as total_requirements,
        COUNT(DISTINCT CASE
            WHEN fs.submission_type = 'requirement'
            AND fs.status = 'approved'
            AND fs.submission_date <= rd.deadline_date
            THEN rd.id
        END) as requirement_on_time_completions
    FROM users u
    LEFT JOIN requirements_deadlines rd
        ON (rd.program IS NULL OR rd.program = '' OR rd.program = u.program)
    LEFT JOIN faculty_submissions fs
        ON u.faculty_id = fs.faculty_id
        AND rd.id = fs.requirement_id
        AND fs.submission_type = 'requirement'
    WHERE u.role = 'faculty'
";
if ($program_filter) {
    $faculty_query .= " AND u.program = ?";
}
$faculty_query .= " GROUP BY u.id, u.faculty_id, u.firstname, u.lastname, u.program";

$fac_stmt = $conn->prepare($faculty_query);
if ($program_filter) {
    $fac_stmt->bind_param("s", $program_filter);
}
$fac_stmt->execute();
$faculties_result = $fac_stmt->get_result();

$faculties = [];
while ($faculty = mysqli_fetch_assoc($faculties_result)) {
    $fid       = $faculty['faculty_id'];
    $total     = (int)$faculty['total_requirements'];
    $completed = (int)$faculty['completed_requirements'];
    $on_time   = (int)$faculty['requirement_on_time_completions'];
    $overdue   = (int)$faculty['overdue_requirements'];
    $pending   = (int)$faculty['pending_requirements'];

    // ── Use ipcr_calculate_all() — the single authoritative scoring engine ──
    // This implements the specified formula:
    //   Total Score ÷ (count × 5) × 100 → ÷ 20 = final 0–5 rating
    $ipcr = ($active_year && $active_semester)
        ? ipcr_calculate_all($conn, $fid, $active_year, $active_semester)
        : null;

    if ($ipcr && $ipcr['final_rating'] !== null) {
        $rating      = $ipcr['final_rating'];
        $rating_method = 'ipcr_eqt';
    } else {
        // Fallback for faculty with zero IPCR rows yet (no approved submissions scored)
        $rating        = 0;
        $rating_method = 'no_data';
    }

    $sa3_row = $manual_ratings_map[$fid]['SA3_actual_teaching'] ?? null;

    $completion_pct = $total > 0 ? round(($completed / $total) * 100) : 0;
    $on_time_pct    = $completed > 0 ? round(($on_time / $completed) * 100) : 0;

    $faculty['rating']          = round($rating, 1);
    $faculty['completion_rate'] = $completion_pct;
    $faculty['on_time_rate']    = $on_time_pct;
    $faculty['total_items']     = $total;
    $faculty['completed_items'] = $completed;
    $faculty['pending_items']   = $pending;
    $faculty['overdue_items']   = $overdue;
    $faculty['rating_method']   = $rating_method;
    $faculty['ipcr_data']       = $ipcr;

    // SA3 manual score (for the SA3 Rate button in the UI)
    $faculty['sa3_manual_score'] = $sa3_row !== null ? (float)$sa3_row : null;
    $faculty['sa3_manual_notes'] = $manual_notes_map[$fid]['SA3_actual_teaching'] ?? '';
    $faculty['sa5_flag_score']   = $ipcr['sa_breakdown']['SA5'] ?? null;

    // ── Adjectival performance level ──
    $adj = ipcr_adjectival((float)$rating);
    $faculty['performance_level'] = $adj['label'];
    $faculty['performance_color'] = $adj['color'];

    $faculties[] = $faculty;
}

// Helper: check if any key from $keys exists in $array (kept for backwards compat)
function array_key_exists_any(array $keys, array $array): bool {
    foreach ($keys as $k) { if (array_key_exists($k, $array)) return true; }
    return false;
}

usort($faculties, function($a, $b) {
    return $b['rating'] <=> $a['rating'];
});

$total_faculty   = count($faculties);
$avg_rating      = $total_faculty > 0 ? array_sum(array_column($faculties, 'rating')) / $total_faculty : 0;
$avg_completion  = $total_faculty > 0 ? array_sum(array_column($faculties, 'completion_rate')) / $total_faculty : 0;
$excellent_count = count(array_filter($faculties, fn($f) => $f['rating'] >= 4.5));

$chart_data = ['labels' => [], 'ratings' => [], 'completion_rates' => [], 'on_time_rates' => []];
foreach($faculties as $f) {
    $chart_data['labels'][]           = $f['faculty_name'];
    $chart_data['ratings'][]          = $f['rating'];
    $chart_data['completion_rates'][] = $f['completion_rate'];
    $chart_data['on_time_rates'][]    = $f['on_time_rate'];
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <title>NotiFi - Faculty Performance Rating</title>
    <style>
    </style>
    <style>
        /* ── Rating Legend Banner ── */
        .rating-legend {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 20px 28px;
            color: #334155;
            margin-bottom: 32px;
        }
        .rating-legend h4 {
            font-size: 13px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.8;
            margin-bottom: 14px;
        }
        .legend-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.12);
            border-radius: 8px;
            padding: 7px 14px;
            font-size: 13px;
            font-weight: 500;
        }
        .legend-dot {
            width: 10px; height: 10px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .legend-formula {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 16px;
            font-size: 12px;
            color: #64748b;
            display: flex;
            flex-wrap: wrap;
            gap: 6px 24px;
            line-height: 1.6;
        }
        .legend-formula strong { color: #2563eb; }

        /* ── Metrics Grid ── */
.metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-bottom: 32px;
}
 
.metric-card {
    background: #ffffff;
    padding: 28px 24px 24px;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(15, 23, 42, 0.08);
    text-align: center;
    transition: transform 0.2s, box-shadow 0.2s;
    position: relative;
    overflow: hidden;
    border: 1px solid #f1f5f9;
}
 
/* Bold colored top bar — each card gets its own via inline var */
.metric-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 5px;
    background: linear-gradient(90deg,
        var(--metric-color, #3b82f6),
        var(--metric-color-light, #60a5fa));
    border-radius: 16px 16px 0 0;
}
 
/* Subtle tinted circle in corner */
.metric-card::after {
    content: '';
    position: absolute;
    bottom: -24px; right: -24px;
    width: 96px; height: 96px;
    border-radius: 50%;
    background: var(--metric-color, #3b82f6);
    opacity: 0.06;
    pointer-events: none;
}
 
.metric-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
}
 
.metric-icon {
    width: 56px; height: 56px;
    margin: 0 auto 16px;
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    background: linear-gradient(135deg,
        var(--metric-color, #3b82f6),
        var(--metric-color-light, #60a5fa));
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}
 
.metric-icon svg { width: 28px; height: 28px; color: white; }
 
.metric-value {
    font-size: 38px;
    font-weight: 800;
    margin: 12px 0 8px;
    color: #0f172a;
    line-height: 1;
    letter-spacing: -1px;
}
 
.metric-label {
    font-size: 11px;
    font-weight: 700;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 1.2px;
}
 
/* ── Chart Section ── */
.chart-section {
    background: #ffffff;
    padding: 32px;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(15, 23, 42, 0.08);
    border: 1px solid #f1f5f9;
    margin-bottom: 32px;
}
 
.chart-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
    flex-wrap: wrap;
    gap: 16px;
}
 
.chart-title {
    font-size: 18px;
    font-weight: 700;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 10px;
}
 
.chart-title svg { width: 22px; height: 22px; color: #3b82f6; }
 
.filter-controls { display: flex; gap: 12px; align-items: center; }
 
.program-filter {
    padding: 9px 16px;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 500;
    color: #0f172a;
    background: #f8fafc;
    cursor: pointer;
    transition: all 0.2s;
    appearance: auto;
}
 
.program-filter:hover { border-color: #3b82f6; background: #fff; }
.program-filter:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59,130,246,0.12);
    background: #fff;
}
 
#performanceChart { max-height: 420px; }
 
        /* ── Leaderboard ── */
        .leaderboard-section {
            background: white;
            padding: 32px;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }
        .leaderboard-title {
            font-size: 20px; font-weight: 700; color: #0f172a;
            margin-bottom: 24px;
            display: flex; align-items: center; gap: 12px;
        }
        .leaderboard-title svg { width: 24px; height: 24px; color: #fbbf24; }
        .leaderboard-item {
            display: flex; align-items: center; gap: 20px;
            padding: 20px; margin-bottom: 12px;
            background: #f8fafc; border-radius: 12px;
            transition: all 0.2s; border: 2px solid transparent;
        }
        .leaderboard-item:hover { background: #f1f5f9; border-color: #e2e8f0; transform: translateX(4px); }
        .rank-badge {
            width: 48px; height: 48px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; font-weight: 700; flex-shrink: 0;
        }
        .rank-1 { background: linear-gradient(135deg, #fbbf24, #f59e0b); color: white; }
        .rank-2 { background: linear-gradient(135deg, #94a3b8, #64748b); color: white; }
        .rank-3 { background: linear-gradient(135deg, #fb923c, #f97316); color: white; }
        .rank-other { background: #e2e8f0; color: #64748b; }
        .faculty-info { flex: 1; min-width: 0; }
        .faculty-name { font-size: 16px; font-weight: 600; color: #0f172a; margin-bottom: 4px; }
        .faculty-program { font-size: 13px; color: #64748b; }

        /* Score breakdown pills */
        .score-breakdown {
            display: flex;
            gap: 6px;
            margin-top: 6px;
            flex-wrap: wrap;
        }
        .score-pill {
            font-size: 11px;
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 12px;
            white-space: nowrap;
        }
        .pill-completion { background: #dbeafe; color: #1d4ed8; }
        .pill-ontime     { background: #d1fae5; color: #065f46; }
        .pill-overdue    { background: #fee2e2; color: #991b1b; }

        .rating-display { display: flex; align-items: center; gap: 12px; flex-shrink: 0; }
        .rating-number  { font-size: 28px; font-weight: 700; color: #0f172a; }
        .rating-stars   { font-size: 18px; color: #fbbf24; letter-spacing: 2px; }
        .performance-badge {
            padding: 6px 14px; border-radius: 20px;
            font-size: 12px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .view-details-btn {
            padding: 8px 16px; background: #3b82f6; color: white;
            border: none; border-radius: 8px;
            font-size: 13px; font-weight: 600; cursor: pointer;
            transition: all 0.2s; text-decoration: none; display: inline-block;
        }
        .view-details-btn:hover { background: #2563eb; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(59,130,246,0.4); }

        @media (max-width: 768px) {
            .leaderboard-item { flex-wrap: wrap; }
            .rating-display { width: 100%; justify-content: space-between; margin-top: 12px; }
        }

        /* SA3 Manual Rating Button & Modal */
        .sa3-rating-btn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 8px 14px; background: #d1fae5; color: #065f46;
            border: 1.5px solid #6ee7b7; border-radius: 8px;
            font-size: 13px; font-weight: 600; cursor: pointer;
            transition: all 0.2s; white-space: nowrap;
        }
        .sa3-rating-btn.has-score { background: #d1fae5; border-color: #059669; }
        .sa3-rating-btn:hover { background: #16a34a; color: white; border-color: #16a34a; transform: translateY(-1px); }
        .sa3-modal-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(0,0,0,.55); z-index: 9999;
            align-items: center; justify-content: center;
        }
        .sa3-modal-overlay.show { display: flex; }
        .sa3-modal {
            background: #fff; border-radius: 16px; padding: 32px;
            width: 400px; max-width: 92%;
            box-shadow: 0 20px 60px rgba(0,0,0,.3);
            animation: slideUp .25s ease;
        }
        .sa3-modal h3 { margin: 0 0 4px; font-size: 18px; color: #0f172a; }
        .sa3-modal .sa3-subtitle { font-size: 13px; color: #64748b; margin-bottom: 20px; }
        .sa3-score-row { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
        .sa3-score-row label { font-size: 13px; font-weight: 600; color: #374151; flex-shrink: 0; }
        .sa3-score-input {
            width: 90px; padding: 10px 12px; border: 2px solid #e2e8f0;
            border-radius: 8px; font-size: 20px; font-weight: 700;
            color: #0f172a; text-align: center; transition: border-color .2s;
        }
        .sa3-score-input:focus { outline: none; border-color: #10b981; }
        .sa3-score-hint { font-size: 12px; color: #94a3b8; }
        .sa3-stars { font-size: 22px; color: #fbbf24; letter-spacing: 3px; margin-bottom: 12px; }
        .sa3-notes {
            width: 100%; padding: 10px 12px; border: 2px solid #e2e8f0;
            border-radius: 8px; font-size: 13px; font-family: inherit;
            resize: vertical; min-height: 70px; box-sizing: border-box; margin-bottom: 20px;
        }
        .sa3-notes:focus { outline: none; border-color: #10b981; }
        .sa3-modal-actions { display: flex; gap: 10px; justify-content: flex-end; }
        .sa3-save-btn { padding: 10px 22px; background: #10b981; color: #fff; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: background .2s; }
        .sa3-save-btn:hover { background: #059669; }
        .sa3-save-btn:disabled { opacity: .6; pointer-events: none; }
        .sa3-cancel-btn { padding: 10px 18px; background: #f1f5f9; color: #475569; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
        .sa3-cancel-btn:hover { background: #e2e8f0; }
    </style>
</head>
<body>
<div class="dashboard-container">

    <!-- Sidebar -->
    <?php $nav_active = 'rating'; include 'nav_sidebar.php'; ?>

    <header class="welcome-header">
        <h1>Faculty Performance Rating</h1>
        <span class="welcome-subtitle">Based on institutional MFO/PAP evaluation criteria</span>
    </header>

    <main class="main-content">

        <div class="rating-legend">
            <h4>📋 IPCR Rating — EQT Scale (1–5)</h4>
            <div class="legend-grid">
                <div class="legend-item"><div class="legend-dot" style="background:#10b981"></div> 4.21–5.0 · Outstanding</div>
                <div class="legend-item"><div class="legend-dot" style="background:#3b82f6"></div> 3.41–4.20 · Very Satisfactory</div>
                <div class="legend-item"><div class="legend-dot" style="background:#f59e0b"></div> 2.61–3.40 · Satisfactory</div>
                <div class="legend-item"><div class="legend-dot" style="background:#ef4444"></div> 1.81–2.60 · Unsatisfactory</div>
                <div class="legend-item"><div class="legend-dot" style="background:#dc2626"></div> 1.00–1.80 · Poor</div>
            </div>
            <div class="legend-formula">
                <span><strong>SA1-A Syllabus</strong> — Q: format &amp; completeness · E: % courses submitted · T: days before opening of classes</span>
                <span><strong>SA1-B Modules/IM</strong> — Q: completeness level · E: % courses covered · T: revision count (0 revisions = 5)</span>
                <span><strong>SA2-A LMS / Load</strong> — Q: % courses enrolled · E: % activation · T: days before opening week</span>
                <span><strong>SA4 Exams</strong> — Q: % submitted · E: % on time · T: days <em>before</em> conduct of exam</span>
                <span><strong>SA4 TOS</strong> — Q: % submitted · E: % complete · T: days <em>before</em> conduct of exam</span>
                <span><strong>SA4 Item Analysis</strong> — Q: % submitted · E: % complete · T: days <em>after</em> exam (≤15 days = 5)</span>
                <span><strong>SA4 Grade Sheets</strong> — Q: % submitted · E: % on time · T: days <em>after</em> exam (≤8 days = 5)</span>
                <span><strong>SA5-A Flag Raising</strong> — auto-rated from attendance · Present = 5, Absent = 1 · manual 1–5 override available</span>
                <span style="color:#64748b;">Overall per-SA rating = average of E + Q + T · All scores are whole numbers 1–5 only</span>
            </div>
        </div>

        <!-- Overall Metrics -->
        <div class="metrics-grid">
            <div class="metric-card" style="--metric-color:#3b82f6;--metric-color-light:#60a5fa;">
                <div class="metric-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                </div>
                <div class="metric-value"><?php echo $total_faculty; ?></div>
                <div class="metric-label">Total Faculty</div>
            </div>
            <div class="metric-card" style="--metric-color:#fbbf24;--metric-color-light:#fcd34d;">
                <div class="metric-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                </div>
                <div class="metric-value"><?php echo number_format($avg_rating, 1); ?> ★</div>
                <div class="metric-label">Average Rating</div>
            </div>
            <div class="metric-card" style="--metric-color:#10b981;--metric-color-light:#34d399;">
                <div class="metric-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                </div>
                <div class="metric-value"><?php echo round($avg_completion); ?>%</div>
                <div class="metric-label">Avg Completion</div>
            </div>
            <div class="metric-card" style="--metric-color:#8b5cf6;--metric-color-light:#a78bfa;">
                <div class="metric-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                    </svg>
                </div>
                <div class="metric-value"><?php echo $excellent_count; ?></div>
                <div class="metric-label">Outstanding Performers</div>
            </div>
        </div>

        <!-- Performance Comparison Chart -->
        <div class="chart-section">
            <div class="chart-header">
                <div class="chart-title">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/>
                    </svg>
                    Faculty Performance Comparison
                </div>
                <div class="filter-controls">
                    <form method="GET">
                        <select name="program" class="program-filter" onchange="this.form.submit()">
                            <option value="">All Programs</option>
                            <?php
                            mysqli_data_seek($programs_result, 0);
                            while($program = mysqli_fetch_assoc($programs_result)) { ?>
                            <option value="<?php echo htmlspecialchars($program['program']); ?>"
                                <?php echo ($program_filter == $program['program']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($program['program']); ?>
                            </option>
                            <?php } ?>
                        </select>
                    </form>
                </div>
            </div>
            <canvas id="performanceChart" style="max-height:450px;"></canvas>
        </div>

        <!-- Leaderboard -->
        <div class="leaderboard-section">
            <div class="leaderboard-title">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/>
                    <path d="M4 22h16"/>
                    <path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/>
                    <path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/>
                    <path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>
                </svg>
                Performance Leaderboard
            </div>

            <?php if(count($faculties) > 0):
                foreach($faculties as $index => $faculty):
                    $rank = $index + 1;
                    $rank_class = $rank === 1 ? 'rank-1' : ($rank === 2 ? 'rank-2' : ($rank === 3 ? 'rank-3' : 'rank-other'));
                    $full_stars  = floor($faculty['rating']);
                    $half_star   = ($faculty['rating'] - $full_stars) >= 0.5;
                    $empty_stars = 5 - $full_stars - ($half_star ? 1 : 0);
            ?>
            <div class="leaderboard-item">
                <div class="rank-badge <?php echo $rank_class; ?>">
                    <?php if($rank <= 3): ?>
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                        </svg>
                    <?php else: echo $rank; endif; ?>
                </div>

                <div class="faculty-info">
                    <div class="faculty-name"><?php echo htmlspecialchars($faculty['faculty_name']); ?></div>
                    <div class="faculty-program">
                        <?php echo htmlspecialchars($faculty['faculty_id']); ?> •
                        <?php echo htmlspecialchars($faculty['program']); ?>
                        <span style="color:#94a3b8;font-size:12px;margin-left:6px;">
                            (<?php echo $faculty['total_items']; ?> requirements)
                        </span>
                    </div>
                    <div class="score-breakdown">
                        <span class="score-pill pill-completion">✔ <?php echo $faculty['completion_rate']; ?>% completed</span>
                        <span class="score-pill pill-ontime">⏱ <?php echo $faculty['on_time_rate']; ?>% on-time</span>
                        <?php if($faculty['overdue_items'] > 0): ?>
                        <span class="score-pill pill-overdue">⚠ <?php echo $faculty['overdue_items']; ?> overdue</span>
                        <?php endif; ?>
                        <?php if ($faculty['rating_method'] === 'ipcr_eqt' && isset($faculty['ipcr_data']['req_count'])): ?>
                        <span class="score-pill" style="background:#f0f9ff;color:#0369a1;">
                            📊 <?php echo $faculty['ipcr_data']['req_count']; ?> req scored ·
                            <?php echo number_format($faculty['ipcr_data']['total_score'], 1); ?>/<?php echo $faculty['ipcr_data']['max_possible']; ?> =
                            <?php echo number_format($faculty['ipcr_data']['overall_pct'], 1); ?>%
                        </span>
                        <?php elseif ($faculty['rating_method'] === 'no_data'): ?>
                        <span class="score-pill" style="background:#fef9c3;color:#92400e;">⚠ No IPCR scores yet</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="rating-display">
                    <div class="rating-number"><?php echo $faculty['rating']; ?></div>
                    <div class="rating-stars">
                        <?php
                        for($i = 0; $i < $full_stars; $i++) echo '★';
                        if($half_star) echo '★';
                        for($i = 0; $i < $empty_stars; $i++) echo '☆';
                        ?>
                    </div>
                    <span class="performance-badge"
                          style="background:<?php echo $faculty['performance_color']; ?>20;color:<?php echo $faculty['performance_color']; ?>;">
                        <?php echo $faculty['performance_level']; ?>
                    </span>
                    <?php if($user_role === 'admin'): ?>
                    <button class="sa3-rating-btn <?php echo $faculty['sa3_manual_score'] !== null ? 'has-score' : ''; ?>"
                            data-faculty-id="<?php echo htmlspecialchars($faculty['faculty_id'], ENT_QUOTES); ?>"
                            data-faculty-name="<?php echo htmlspecialchars($faculty['faculty_name'], ENT_QUOTES); ?>"
                            data-score="<?php echo $faculty['sa3_manual_score'] !== null ? $faculty['sa3_manual_score'] : ''; ?>"
                            data-notes="<?php echo htmlspecialchars($faculty['sa3_manual_notes'], ENT_QUOTES); ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                        </svg>
                        SA3 <?php echo $faculty['sa3_manual_score'] !== null ? number_format($faculty['sa3_manual_score'],1).'/5' : 'Rate'; ?>
                    </button>
                    <?php endif; ?>
                    <a href="faculty_details.php?id=<?php echo urlencode($faculty['faculty_id']); ?>" class="view-details-btn">
                        Details
                    </a>
                </div>
            </div>
            <?php endforeach;
            else: ?>
            <div style="text-align:center;padding:60px;color:#94a3b8;">
                <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin:0 auto 16px;display:block;">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
                <p style="font-size:16px;font-weight:500;">No faculty data available</p>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<script>
const chartData = <?php echo json_encode($chart_data); ?>;
const ctx = document.getElementById('performanceChart').getContext('2d');

const ratingGradient = ctx.createLinearGradient(0, 0, 0, 400);
ratingGradient.addColorStop(0, 'rgba(59,130,246,0.8)');
ratingGradient.addColorStop(1, 'rgba(59,130,246,0.2)');

const completionGradient = ctx.createLinearGradient(0, 0, 0, 400);
completionGradient.addColorStop(0, 'rgba(16,185,129,0.8)');
completionGradient.addColorStop(1, 'rgba(16,185,129,0.2)');

const onTimeGradient = ctx.createLinearGradient(0, 0, 0, 400);
onTimeGradient.addColorStop(0, 'rgba(251,191,36,0.8)');
onTimeGradient.addColorStop(1, 'rgba(251,191,36,0.2)');

new Chart(ctx, {
    type: 'bar',
    data: {
        labels: chartData.labels,
        datasets: [
            {
                label: 'Performance Rating (0–5)',
                data: chartData.ratings,
                backgroundColor: ratingGradient,
                borderColor: '#3b82f6', borderWidth: 2,
                borderRadius: 8, borderSkipped: false, yAxisID: 'y'
            },
            {
                label: 'Completion Rate (%)',
                data: chartData.completion_rates,
                backgroundColor: completionGradient,
                borderColor: '#10b981', borderWidth: 2,
                borderRadius: 8, borderSkipped: false, yAxisID: 'y1'
            },
            {
                label: 'On-Time Rate (%)',
                data: chartData.on_time_rates,
                backgroundColor: onTimeGradient,
                borderColor: '#fbbf24', borderWidth: 2,
                borderRadius: 8, borderSkipped: false, yAxisID: 'y1'
            }
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: true,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: {
                position: 'top',
                labels: {
                    usePointStyle: true, padding: 20,
                    font: { size: 13, weight: '600', family: "'Inter','Segoe UI',sans-serif" },
                    color: '#0f172a'
                }
            },
            tooltip: {
                backgroundColor: 'rgba(15,23,42,0.95)',
                titleColor: '#fff', bodyColor: '#e2e8f0',
                borderColor: '#334155', borderWidth: 1, padding: 16,
                displayColors: true, boxWidth: 12, boxHeight: 12, usePointStyle: true,
                titleFont: { size: 14, weight: '700', family: "'Inter','Segoe UI',sans-serif" },
                bodyFont:  { size: 13, weight: '500', family: "'Inter','Segoe UI',sans-serif" },
                callbacks: {
                    label: function(context) {
                        let label = context.dataset.label || '';
                        if (label) label += ': ';
                        if (context.parsed.y !== null) {
                            label += context.datasetIndex === 0
                                ? context.parsed.y.toFixed(1) + ' ★'
                                : context.parsed.y.toFixed(0) + '%';
                        }
                        return label;
                    },
                    afterBody: function(items) {
                        // Show rating tier in tooltip
                        const rating = items[0]?.parsed?.y;
                        if (rating !== undefined && items[0]?.datasetIndex === 0) {
                            const tier =
                                rating >= 4.21 ? 'Outstanding' :
                                rating >= 3.41 ? 'Very Satisfactory' :
                                rating >= 2.61 ? 'Satisfactory' :
                                rating >= 1.81 ? 'Unsatisfactory' : 'Poor';
                            return ['', '→ ' + tier];
                        }
                        return [];
                    }
                }
            }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: {
                    color: '#64748b',
                    font: { size: 12, weight: '500', family: "'Inter','Segoe UI',sans-serif" },
                    maxRotation: 45, minRotation: 45
                }
            },
            y: {
                type: 'linear', display: true, position: 'left',
                min: 0, max: 5,
                grid: { color: '#f1f5f9', drawBorder: false },
                ticks: {
                    color: '#64748b',
                    font: { size: 12, weight: '500', family: "'Inter','Segoe UI',sans-serif" },
                    callback: function(value) { return value.toFixed(1) + ' ★'; },
                    stepSize: 0.5
                },
                title: {
                    display: true, text: 'Performance Rating',
                    color: '#3b82f6',
                    font: { size: 13, weight: '700', family: "'Inter','Segoe UI',sans-serif" }
                }
            },
            y1: {
                type: 'linear', display: true, position: 'right',
                min: 0, max: 100,
                grid: { drawOnChartArea: false, drawBorder: false },
                ticks: {
                    color: '#64748b',
                    font: { size: 12, weight: '500', family: "'Inter','Segoe UI',sans-serif" },
                    callback: function(value) { return value + '%'; }
                },
                title: {
                    display: true, text: 'Completion & On-Time Rate',
                    color: '#10b981',
                    font: { size: 13, weight: '700', family: "'Inter','Segoe UI',sans-serif" }
                }
            }
        }
    }
});

window.addEventListener('resize', function() { Chart.instances[0]?.resize(); });
</script>
<!-- SA3 Manual Rating Modal -->
<div class="sa3-modal-overlay" id="sa3ModalOverlay">
    <div class="sa3-modal">
        <h3>✏️ SA3 — Classroom Observation</h3>
        <div class="sa3-subtitle" id="sa3ModalSubtitle">Rate faculty member's classroom performance</div>
        <div class="sa3-score-row">
            <label>Score (1–5):</label>
            <input type="number" class="sa3-score-input" id="sa3ScoreInput"
                   min="1" max="5" step="0.5" placeholder="—"
                   oninput="updateSA3Stars()">
            <span class="sa3-score-hint">e.g. 4.5</span>
        </div>
        <div class="sa3-stars" id="sa3Stars">☆☆☆☆☆</div>
        <textarea class="sa3-notes" id="sa3Notes" placeholder="Notes / observations (optional)..."></textarea>
        <div class="sa3-modal-actions">
            <button class="sa3-cancel-btn" onclick="closeSA3Modal()">Cancel</button>
            <button class="sa3-save-btn" id="sa3SaveBtn" onclick="saveSA3Rating()">Save Rating</button>
        </div>
    </div>
</div>

<script>
const ACTIVE_YEAR     = <?php echo json_encode($active_year); ?>;
const ACTIVE_SEMESTER = <?php echo json_encode($active_semester); ?>;
const CSRF_SA3        = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;

let sa3FacultyId = null;

function openSA3Modal(facultyId, facultyName, currentScore, currentNotes) {
    sa3FacultyId = facultyId;
    document.getElementById('sa3ModalSubtitle').textContent = 'Faculty: ' + facultyName;
    document.getElementById('sa3ScoreInput').value = currentScore !== null ? currentScore : '';
    document.getElementById('sa3Notes').value = currentNotes || '';
    updateSA3Stars();
    document.getElementById('sa3ModalOverlay').classList.add('show');
    setTimeout(() => document.getElementById('sa3ScoreInput').focus(), 100);
}

function closeSA3Modal() {
    document.getElementById('sa3ModalOverlay').classList.remove('show');
    sa3FacultyId = null;
}

function updateSA3Stars() {
    const val   = parseFloat(document.getElementById('sa3ScoreInput').value);
    const el    = document.getElementById('sa3Stars');
    if (isNaN(val)) { el.textContent = '☆☆☆☆☆'; return; }
    const full  = Math.floor(val);
    const half  = (val - full) >= 0.5 ? 1 : 0;
    const empty = 5 - full - half;
    el.textContent = '★'.repeat(full) + (half ? '★' : '') + '☆'.repeat(empty);
}

async function saveSA3Rating() {
    const score = parseFloat(document.getElementById('sa3ScoreInput').value);
    if (isNaN(score) || score < 1 || score > 5) {
        alert('Please enter a score between 1 and 5 (e.g. 3.5)'); return;
    }
    if (!ACTIVE_YEAR || !ACTIVE_SEMESTER) {
        alert('No active semester set. Please set one in Manage Requirements first.'); return;
    }
    const notes   = document.getElementById('sa3Notes').value.trim();
    const saveBtn = document.getElementById('sa3SaveBtn');
    saveBtn.disabled    = true;
    saveBtn.textContent = 'Saving...';
    try {
        const fd = new FormData();
        fd.append('faculty_id',    sa3FacultyId);
        fd.append('category',      'SA3_actual_teaching');
        fd.append('score',         score);
        fd.append('academic_year', ACTIVE_YEAR);
        fd.append('semester',      ACTIVE_SEMESTER);
        fd.append('notes',         notes);
        fd.append('csrf_token',    CSRF_SA3);
        const res    = await fetch('save_manual_rating.php', { method: 'POST', body: fd });
        const result = await res.json();
        if (result.success) {
            closeSA3Modal();
            setTimeout(() => location.reload(), 300);
        } else {
            alert(result.message || 'Failed to save rating');
        }
    } catch (err) {
        console.error(err);
        alert('An error occurred while saving');
    } finally {
        saveBtn.disabled    = false;
        saveBtn.textContent = 'Save Rating';
    }
}

document.getElementById('sa3ModalOverlay').addEventListener('click', function(e) {
    if (e.target === this) closeSA3Modal();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSA3Modal(); });

// SA3 button click via delegation (avoids HTML-attribute escaping issues with notes)
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.sa3-rating-btn');
    if (!btn) return;
    const score = btn.dataset.score !== '' ? parseFloat(btn.dataset.score) : null;
    openSA3Modal(
        btn.dataset.facultyId,
        btn.dataset.facultyName,
        score,
        btn.dataset.notes
    );
});
</script>
</body>
</html>