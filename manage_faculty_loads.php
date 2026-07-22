<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$user      = $stmt->get_result()->fetch_assoc();
$user_role = $user['role'];
$stmt->close();

if(!in_array($user_role, ['admin', 'secretary'])) {
    header("Location: dashboard.php");
    exit;
}

// ── Ensure faculty_loads table exists ────────────────────────────────────────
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

// ── Active semester ───────────────────────────────────────────────────────────
$conn->query("CREATE TABLE IF NOT EXISTS settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT NOT NULL, updated_at DATETIME NOT NULL)");
$active_setting  = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_semester'")->fetch_assoc();
$active_year     = '';
$active_semester = '';
if ($active_setting) {
    $dec             = json_decode($active_setting['setting_value'], true);
    $active_year     = $dec['academic_year'] ?? '';
    $active_semester = $dec['semester']      ?? '';
}

// ── Handle AJAX save ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    header('Content-Type: application/json');

    if ($_POST['action'] === 'save_load') {
        $faculty_id    = trim($_POST['faculty_id']    ?? '');
        $academic_year = trim($_POST['academic_year'] ?? '');
        $semester      = trim($_POST['semester']      ?? '');
        $course_count  = (int)($_POST['course_count'] ?? 1);

        if (!$faculty_id || !$academic_year || !in_array($semester, ['1st','2nd']) || $course_count < 1) {
            echo json_encode(['success' => false, 'message' => 'Invalid input.']);
            exit;
        }

        $stmt = $conn->prepare("
            INSERT INTO faculty_loads (faculty_id, academic_year, semester, course_count)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE course_count = VALUES(course_count), updated_at = NOW()
        ");
        $stmt->bind_param("sssi", $faculty_id, $academic_year, $semester, $course_count);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error.']);
        }
        $stmt->close();
        exit;
    }

    if ($_POST['action'] === 'save_all') {
        $loads         = json_decode($_POST['loads'] ?? '[]', true);
        $academic_year = trim($_POST['academic_year'] ?? '');
        $semester      = trim($_POST['semester']      ?? '');

        if (!$academic_year || !in_array($semester, ['1st','2nd']) || !is_array($loads)) {
            echo json_encode(['success' => false, 'message' => 'Invalid input.']);
            exit;
        }

        $stmt = $conn->prepare("
            INSERT INTO faculty_loads (faculty_id, academic_year, semester, course_count)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE course_count = VALUES(course_count), updated_at = NOW()
        ");

        $saved = 0;
        foreach ($loads as $entry) {
            $fid   = trim($entry['faculty_id'] ?? '');
            $count = max(1, (int)($entry['course_count'] ?? 1));
            if (!$fid) continue;
            $stmt->bind_param("sssi", $fid, $academic_year, $semester, $count);
            if ($stmt->execute()) $saved++;
        }
        $stmt->close();

        echo json_encode(['success' => true, 'saved' => $saved]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit;
}

// ── Collect available academic years from existing data ───────────────────────
$years = [];
$yr = $conn->query("
    SELECT DISTINCT academic_year FROM (
        SELECT academic_year FROM requirements_deadlines WHERE academic_year IS NOT NULL AND academic_year != ''
        UNION
        SELECT academic_year FROM faculty_loads WHERE academic_year IS NOT NULL AND academic_year != ''
    ) ay ORDER BY academic_year DESC
");
while ($row = $yr->fetch_assoc()) $years[] = $row['academic_year'];
// Always include the active year even if no requirements exist yet
if ($active_year && !in_array($active_year, $years)) array_unshift($years, $active_year);

$filter_year     = $_GET['academic_year'] ?? $active_year;
$filter_semester = $_GET['semester']      ?? $active_semester;
$filter_program  = $_GET['program']       ?? '';

// ── Fetch programs ────────────────────────────────────────────────────────────
$programs = [];
$pr = $conn->query("SELECT DISTINCT program FROM users WHERE role='faculty' AND program IS NOT NULL AND program!='' ORDER BY program ASC");
while ($row = $pr->fetch_assoc()) $programs[] = $row['program'];

// ── Fetch faculty with their current load for the filter period ──────────────
$query = "
    SELECT
        u.faculty_id,
        CONCAT(u.firstname, ' ', u.lastname) AS faculty_name,
        u.program,
        COALESCE(fl.course_count, 0) AS course_count
    FROM users u
    LEFT JOIN faculty_loads fl
        ON  fl.faculty_id    = u.faculty_id
        AND fl.academic_year = ?
        AND fl.semester      = ?
    WHERE u.role = 'faculty'
";
$params = [$filter_year, $filter_semester];
$types  = "ss";

if ($filter_program) {
    $query   .= " AND u.program = ?";
    $params[] = $filter_program;
    $types   .= "s";
}

$query .= " ORDER BY u.program, u.lastname, u.firstname";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$faculties = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$unset_count = count(array_filter($faculties, fn($f) => $f['course_count'] == 0));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="32x32"  href="assets/images/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16"  href="assets/images/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180"     href="assets/images/apple-touch-icon.png">
    <link rel="stylesheet" href="dashboard.css">
    <title>NotiFi — Faculty Course Loads</title>
    <style>
        .page-header {
            display: flex; align-items: flex-start; justify-content: space-between;
            margin-bottom: 28px; flex-wrap: wrap; gap: 16px;
        }
        .page-header h2 { font-size: 22px; font-weight: 700; color: #0f172a; margin: 0 0 4px; }
        .page-header p  { font-size: 14px; color: #64748b; margin: 0; }

        .filter-bar {
            display: flex; gap: 12px; flex-wrap: wrap; align-items: center;
            background: #fff; padding: 16px 20px; border-radius: 12px;
            border: 1px solid #e2e8f0; margin-bottom: 24px;
        }
        .filter-bar label { font-size: 13px; font-weight: 600; color: #374151; }
        .filter-bar select, .filter-bar input[type=text] {
            padding: 8px 12px; border: 1.5px solid #e2e8f0; border-radius: 8px;
            font-size: 13px; color: #0f172a; background: #f8fafc;
        }
        .filter-bar select:focus, .filter-bar input:focus {
            outline: none; border-color: #3b82f6; background: #fff;
        }
        .btn-primary {
            padding: 9px 20px; background: #3b82f6; color: #fff;
            border: none; border-radius: 8px; font-size: 13px; font-weight: 600;
            cursor: pointer; transition: background .2s;
        }
        .btn-primary:hover { background: #2563eb; }
        .btn-success {
            padding: 9px 20px; background: #10b981; color: #fff;
            border: none; border-radius: 8px; font-size: 14px; font-weight: 600;
            cursor: pointer; transition: background .2s;
        }
        .btn-success:hover  { background: #059669; }
        .btn-success:disabled { opacity: .6; pointer-events: none; }

        .alert-banner {
            display: flex; align-items: center; gap: 12px;
            padding: 14px 20px; border-radius: 10px; margin-bottom: 20px;
            font-size: 14px; font-weight: 500;
        }
        .alert-warning { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .alert-info    { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }

        .loads-table {
            width: 100%; border-collapse: collapse;
            background: #fff; border-radius: 12px; overflow: hidden;
            box-shadow: 0 1px 8px rgba(15,23,42,.08); border: 1px solid #f1f5f9;
        }
        .loads-table thead th {
            background: #f8fafc; padding: 13px 16px;
            font-size: 12px; font-weight: 700; color: #64748b;
            text-transform: uppercase; letter-spacing: .8px;
            text-align: left; border-bottom: 1px solid #e2e8f0;
        }
        .loads-table tbody tr { transition: background .15s; }
        .loads-table tbody tr:hover { background: #f8fafc; }
        .loads-table tbody td {
            padding: 13px 16px; font-size: 14px; color: #0f172a;
            border-bottom: 1px solid #f1f5f9; vertical-align: middle;
        }
        .loads-table tbody tr:last-child td { border-bottom: none; }

        .course-input {
            width: 72px; padding: 7px 10px; border: 1.5px solid #e2e8f0;
            border-radius: 8px; font-size: 15px; font-weight: 700;
            color: #0f172a; text-align: center; background: #f8fafc;
            transition: border-color .2s, background .2s;
        }
        .course-input:focus { outline: none; border-color: #3b82f6; background: #fff; }
        .course-input.changed { border-color: #f59e0b; background: #fffbeb; }
        .course-input.saved   { border-color: #10b981; background: #f0fdf4; }

        .program-tag {
            display: inline-block; padding: 3px 10px; border-radius: 20px;
            font-size: 12px; font-weight: 600; background: #e0e7ff; color: #3730a3;
        }
        .unset-badge {
            display: inline-block; padding: 2px 8px; border-radius: 20px;
            font-size: 11px; font-weight: 600; background: #fee2e2; color: #991b1b;
        }
        .set-badge {
            display: inline-block; padding: 2px 8px; border-radius: 20px;
            font-size: 11px; font-weight: 600; background: #d1fae5; color: #065f46;
        }
        .bulk-actions {
            display: flex; gap: 12px; align-items: center; flex-wrap: wrap;
            background: #fff; padding: 14px 20px; border-radius: 12px;
            border: 1px solid #e2e8f0; margin-bottom: 16px;
        }
        .bulk-actions label { font-size: 13px; font-weight: 600; color: #374151; }
        .bulk-count-input {
            width: 70px; padding: 7px 10px; border: 1.5px solid #e2e8f0;
            border-radius: 8px; font-size: 14px; font-weight: 700; text-align: center;
        }
        .save-status {
            font-size: 13px; font-weight: 600; margin-left: 8px; display: none;
        }
        .save-status.saving { color: #f59e0b; display: inline; }
        .save-status.saved  { color: #10b981; display: inline; }
        .save-status.error  { color: #ef4444; display: inline; }
        .sticky-footer {
            position: sticky; bottom: 0; background: #fff;
            border-top: 1px solid #e2e8f0; padding: 16px 20px;
            display: flex; justify-content: space-between; align-items: center;
            border-radius: 0 0 12px 12px; z-index: 10;
        }
    </style>
</head>
<body>
<div class="dashboard-container">
    <?php $nav_active = 'faculty-loads'; include 'nav_sidebar.php'; ?>

    <header class="welcome-header">
        <h1>Faculty Course Loads</h1>
        <span class="welcome-subtitle">Set how many courses each faculty is teaching this semester</span>
    </header>

    <main class="main-content">

        <!-- Filter Bar -->
        <form method="GET" class="filter-bar">
            <label for="ay">Academic Year</label>
            <select id="ay" name="academic_year">
                <?php foreach ($years as $y): ?>
                <option value="<?= htmlspecialchars($y) ?>" <?= $filter_year === $y ? 'selected' : '' ?>>
                    <?= htmlspecialchars($y) ?>
                </option>
                <?php endforeach; ?>
                <?php if (empty($years)): ?>
                <option value="">No years found</option>
                <?php endif; ?>
            </select>

            <label for="sem">Semester</label>
            <select id="sem" name="semester">
                <option value="1st" <?= $filter_semester === '1st' ? 'selected' : '' ?>>1st</option>
                <option value="2nd" <?= $filter_semester === '2nd' ? 'selected' : '' ?>>2nd</option>
            </select>

            <label for="prog">Program</label>
            <select id="prog" name="program">
                <option value="">All Programs</option>
                <?php foreach ($programs as $p): ?>
                <option value="<?= htmlspecialchars($p) ?>" <?= $filter_program === $p ? 'selected' : '' ?>>
                    <?= htmlspecialchars($p) ?>
                </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn-primary">Filter</button>
        </form>

        <?php if (!$filter_year || !$filter_semester): ?>
        <div class="alert-banner alert-info">
            ⚠️ No active semester is set. Go to <strong>Manage Requirements</strong> to set one, then come back here.
        </div>
        <?php elseif ($unset_count > 0): ?>
        <div class="alert-banner alert-warning">
            ⚠️ <strong><?= $unset_count ?> faculty member(s)</strong> have no course load set for
            <strong><?= htmlspecialchars($filter_year) ?> — <?= htmlspecialchars($filter_semester) ?> Semester</strong>.
            Their SA1 (Syllabus/Instructional Materials) score will default to 0 until loads are entered.
        </div>
        <?php else: ?>
        <div class="alert-banner alert-info">
            ✅ All faculty have course loads set for <?= htmlspecialchars($filter_year) ?> — <?= htmlspecialchars($filter_semester) ?> Semester.
        </div>
        <?php endif; ?>

        <!-- Bulk Set Controls -->
        <div class="bulk-actions">
            <label>Bulk set all shown to:</label>
            <input type="number" id="bulkCount" class="bulk-count-input" min="1" max="20" value="4" placeholder="#">
            <button class="btn-primary" onclick="bulkSetAll()">Apply to All</button>
            <span style="color:#94a3b8;font-size:13px;">— or edit individually below, then click Save All</span>
            <span style="display:block;margin-top:6px;font-size:12px;color:#94a3b8;">
                <strong style="color:#64748b;">Note:</strong> Enter the <em>number of courses (subjects)</em> each faculty member teaches — not credit units. For example, a faculty teaching 3 separate subjects enters 3, regardless of unit values.
            </span>
        </div>

        <!-- Faculty Table -->
        <div style="position:relative;">
        <table class="loads-table" id="loadsTable">
            <thead>
                <tr>
                    <th>Faculty ID</th>
                    <th>Name</th>
                    <th>Program</th>
                    <th style="width:120px;text-align:center;" title="Number of courses (not credit units) this faculty member teaches this semester">No. of Courses</th>
                    <th style="width:90px;text-align:center;">Status</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($faculties as $f): ?>
            <tr data-faculty-id="<?= htmlspecialchars($f['faculty_id']) ?>">
                <td style="font-family:monospace;font-size:13px;color:#64748b;"><?= htmlspecialchars($f['faculty_id']) ?></td>
                <td style="font-weight:600;"><?= htmlspecialchars($f['faculty_name']) ?></td>
                <td><span class="program-tag"><?= htmlspecialchars($f['program'] ?: '—') ?></span></td>
                <td style="text-align:center;">
                    <input type="number"
                           class="course-input"
                           data-original="<?= (int)$f['course_count'] ?>"
                           value="<?= (int)$f['course_count'] ?: '' ?>"
                           min="1" max="20"
                           placeholder="0"
                           title="Enter the number of courses (subjects) this faculty teaches this semester — not credit units"
                           oninput="markChanged(this)">
                </td>
                <td style="text-align:center;">
                    <?php if ($f['course_count'] > 0): ?>
                    <span class="set-badge">✔ Set</span>
                    <?php else: ?>
                    <span class="unset-badge">Not Set</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Sticky Save Footer -->
        <div class="sticky-footer">
            <span style="font-size:13px;color:#64748b;">
                Showing <strong><?= count($faculties) ?></strong> faculty for
                <strong><?= htmlspecialchars($filter_year ?: '—') ?></strong>
                — <strong><?= htmlspecialchars($filter_semester ?: '—') ?></strong> Semester
            </span>
            <div style="display:flex;align-items:center;gap:12px;">
                <span class="save-status" id="saveStatus"></span>
                <button class="btn-success" id="saveAllBtn" onclick="saveAll()">
                    💾 Save All Loads
                </button>
            </div>
        </div>
        </div>

    </main>
</div>

<script>
const FILTER_YEAR     = <?= json_encode($filter_year) ?>;
const FILTER_SEMESTER = <?= json_encode($filter_semester) ?>;

function markChanged(input) {
    const orig = parseInt(input.dataset.original, 10) || 0;
    const curr = parseInt(input.value, 10)            || 0;
    input.classList.toggle('changed', curr !== orig);
    input.classList.remove('saved');

    // update status badge in same row
    const row   = input.closest('tr');
    const badge = row.querySelector('.set-badge, .unset-badge');
    if (badge) {
        if (curr > 0) {
            badge.className    = 'set-badge';
            badge.textContent  = '✔ Set';
        } else {
            badge.className    = 'unset-badge';
            badge.textContent  = 'Not Set';
        }
    }
}

function bulkSetAll() {
    const count = parseInt(document.getElementById('bulkCount').value, 10);
    if (!count || count < 1) { alert('Enter a valid course count (≥ 1).'); return; }
    document.querySelectorAll('.course-input').forEach(inp => {
        inp.value = count;
        markChanged(inp);
    });
}

async function saveAll() {
    if (!FILTER_YEAR || !FILTER_SEMESTER) {
        alert('No active semester — please set one first.');
        return;
    }

    const rows  = document.querySelectorAll('#loadsTable tbody tr');
    const loads = [];
    rows.forEach(row => {
        const fid   = row.dataset.facultyId;
        const count = parseInt(row.querySelector('.course-input').value, 10) || 0;
        if (fid && count > 0) loads.push({ faculty_id: fid, course_count: count });
    });

    if (!loads.length) { alert('No valid loads to save.'); return; }

    const btn        = document.getElementById('saveAllBtn');
    const statusEl   = document.getElementById('saveStatus');
    btn.disabled     = true;
    btn.textContent  = 'Saving…';
    statusEl.className   = 'save-status saving';
    statusEl.textContent = 'Saving…';

    try {
        const fd = new FormData();
        fd.append('action',        'save_all');
        fd.append('academic_year', FILTER_YEAR);
        fd.append('semester',      FILTER_SEMESTER);
        fd.append('loads',         JSON.stringify(loads));

        const res    = await fetch('manage_faculty_loads.php', { method: 'POST', body: fd });
        const result = await res.json();

        if (result.success) {
            statusEl.className   = 'save-status saved';
            statusEl.textContent = `✔ Saved ${result.saved} record(s)`;
            document.querySelectorAll('.course-input').forEach(inp => {
                inp.dataset.original = inp.value;
                inp.classList.remove('changed');
                inp.classList.add('saved');
            });
            // Update all status badges
            document.querySelectorAll('#loadsTable tbody tr').forEach(row => {
                const count = parseInt(row.querySelector('.course-input').value, 10) || 0;
                const badge = row.querySelector('.set-badge, .unset-badge');
                if (badge) {
                    badge.className   = count > 0 ? 'set-badge'  : 'unset-badge';
                    badge.textContent = count > 0 ? '✔ Set' : 'Not Set';
                }
            });
        } else {
            statusEl.className   = 'save-status error';
            statusEl.textContent = result.message || 'Save failed.';
        }
    } catch (err) {
        statusEl.className   = 'save-status error';
        statusEl.textContent = 'Network error.';
        console.error(err);
    } finally {
        btn.disabled    = false;
        btn.textContent = '💾 Save All Loads';
        setTimeout(() => { statusEl.className = 'save-status'; }, 4000);
    }
}

// Warn before leaving with unsaved changes
window.addEventListener('beforeunload', e => {
    const dirty = document.querySelector('.course-input.changed');
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
});
</script>
</body>
</html>
