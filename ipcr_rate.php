<?php
/**
 * ipcr_rate.php
 * Admin/Secretary page to enter and view Q/E/T IPCR ratings per faculty.
 *
 * URL: ipcr_rate.php?faculty_id=T124
 *
 * Features:
 *  - Lists all covered requirements grouped by SA
 *  - E score auto-calculated from submission stats where possible
 *  - T score auto-calculated from submission date vs. semester_dates setting
 *  - Q score entered manually (1–5 with rubric tooltip)
 *  - Final IPCR rating calculated live and on save
 */

require_once 'session_config.php';
require_once 'ipcr_rating_helper.php';
include("database.php");

if (!isset($_SESSION["user_id"])) { header("Location: index.php"); exit; }
$user_id = $_SESSION["user_id"];

// Auth check
$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_role = $stmt->get_result()->fetch_assoc()['role'];
$stmt->close();
if (!in_array($user_role, ['admin', 'secretary'])) { header("Location: dashboard.php"); exit; }

// Get target faculty
$fac_id = isset($_GET['faculty_id']) ? trim($_GET['faculty_id']) : '';
if (!$fac_id) { header("Location: rating.php"); exit; }

$stmt = $conn->prepare("SELECT faculty_id, CONCAT(first_name,' ',last_name) as full_name, program FROM users WHERE faculty_id = ? AND role = 'faculty'");
$stmt->bind_param("s", $fac_id);
$stmt->execute();
$faculty = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$faculty) { header("Location: rating.php"); exit; }

// Active semester
$active_s   = $conn->query("SELECT setting_value FROM settings WHERE setting_key='active_semester'")->fetch_assoc();
$active_dec = $active_s ? (json_decode($active_s['setting_value'], true) ?? []) : [];
$active_year = $active_dec['academic_year'] ?? '';
$active_sem  = $active_dec['semester']      ?? '';

// Semester dates
$sem_dates = ipcr_get_semester_dates($conn);

// Faculty course load
$load_stmt = $conn->prepare("SELECT course_count FROM faculty_loads WHERE faculty_id = ? AND academic_year = ? AND semester = ?");
$load_stmt->bind_param("sss", $fac_id, $active_year, $active_sem);
$load_stmt->execute();
$load_row = $load_stmt->get_result()->fetch_assoc();
$load_stmt->close();
$course_count = $load_row ? (int)$load_row['course_count'] : 0;

// Existing ipcr_ratings
$existing_ratings = [];
if ($active_year && $active_sem) {
    $r_stmt = $conn->prepare("SELECT requirement_name, sa_key, score_quality, score_efficiency, score_timeliness, avg_score, notes FROM ipcr_ratings WHERE faculty_id=? AND academic_year=? AND semester=?");
    $r_stmt->bind_param("sss", $fac_id, $active_year, $active_sem);
    $r_stmt->execute();
    $r_res = $r_stmt->get_result();
    while ($rr = $r_res->fetch_assoc()) {
        $existing_ratings[$rr['requirement_name']] = $rr;
    }
    $r_stmt->close();
}

// Flag attendance auto-score
$flag_score_auto = null;
if ($active_year && $active_sem) {
    $fa_q = $conn->prepare("
        SELECT COUNT(*) as total,
               SUM(CASE WHEN fra.status='present' THEN 1 ELSE 0 END) as present
        FROM flag_raising_events fe
        LEFT JOIN flag_raising_attendance fra ON fra.event_id=fe.id AND fra.faculty_id=?
        WHERE fe.academic_year=? AND fe.semester=?
    ");
    $fa_q->bind_param("sss", $fac_id, $active_year, $active_sem);
    $fa_q->execute();
    $fa = $fa_q->get_result()->fetch_assoc();
    $fa_q->close();
    if ($fa && $fa['total'] > 0) {
        $flag_pct = ($fa['present'] / $fa['total']) * 100;
        $flag_score_auto = ipcr_efficiency_flag($flag_pct);
    }
}

// Auto-timeliness: get latest approved submission date per requirement for this faculty
$sub_dates = [];
if ($active_year && $active_sem) {
    $sd_q = $conn->prepare("
        SELECT rl.requirement_name, MAX(fs.submission_date) as sub_date
        FROM faculty_submissions fs
        JOIN requirements_deadlines rd ON rd.id = fs.requirement_id
        JOIN requirement_library rl ON rl.id = rd.requirement_library_id
        WHERE fs.faculty_id=? AND fs.status='approved'
          AND rd.academic_year=? AND rd.semester=?
        GROUP BY rl.requirement_name
    ");
    $sd_q->bind_param("sss", $fac_id, $active_year, $active_sem);
    $sd_q->execute();
    $sd_r = $sd_q->get_result();
    while ($sd = $sd_r->fetch_assoc()) {
        $sub_dates[$sd['requirement_name']] = substr($sd['sub_date'], 0, 10);
    }
    $sd_q->close();
}

// Compute auto E and T scores
function auto_efficiency(string $req_name, int $course_count, array $sub_counts): int {
    // sub_counts[$req_name] = number of approved submissions
    $n = $sub_counts[$req_name] ?? 0;
    if ($course_count <= 0) return 0;
    if (in_array($req_name, ['Instructional Materials'])) {
        return ipcr_efficiency_im($n, $course_count);
    }
    return ipcr_efficiency_pct($n, $course_count);
}

function auto_timeliness(string $req_name, array $sub_dates, array $sem_dates): ?int {
    $sub = $sub_dates[$req_name] ?? null;
    if (!$sub) return null;
    $ooc = $sem_dates['opening_of_classes'] ?? '';
    $mid = $sem_dates['midterm_exam_date']  ?? '';
    $fin = $sem_dates['final_exam_date']    ?? '';
    $eos = $sem_dates['end_of_semester']    ?? '';

    switch ($req_name) {
        case 'Course Syllabus':
        case 'Faculty Individual Load':
        case 'Faculty Profile':
            return $ooc ? ipcr_timeliness_ooc($sub, $ooc) : null;
        case 'Midterm Exams':
        case 'TOS - Midterm':
            return $mid ? ipcr_timeliness_coe($sub, $mid) : null;
        case 'Final Exams':
        case 'TOS - Final':
            return $fin ? ipcr_timeliness_coe($sub, $fin) : null;
        case 'Item Analysis':
            return $fin ? ipcr_timeliness_item_analysis($sub, $fin) : null;
        case 'Grade Sheets':
            return $fin ? ipcr_timeliness_grade_sheet($sub, $fin) : null;
        case 'Sample Student Projects':
            return $eos ? ipcr_timeliness_projects($sub, $eos) : null;
        case 'Instructional Materials':
            return null; // timeliness = revision count, must be entered manually
        default:
            return null;
    }
}

// Count approved submissions per requirement
$approved_counts = [];
if ($active_year && $active_sem) {
    $ac_q = $conn->prepare("
        SELECT rl.requirement_name, COUNT(DISTINCT fs.id) as cnt
        FROM faculty_submissions fs
        JOIN requirements_deadlines rd ON rd.id = fs.requirement_id
        JOIN requirement_library rl ON rl.id = rd.requirement_library_id
        WHERE fs.faculty_id=? AND fs.status='approved'
          AND rd.academic_year=? AND rd.semester=?
        GROUP BY rl.requirement_name
    ");
    $ac_q->bind_param("sss", $fac_id, $active_year, $active_sem);
    $ac_q->execute();
    $ac_r = $ac_q->get_result();
    while ($ac = $ac_r->fetch_assoc()) {
        $approved_counts[$ac['requirement_name']] = (int)$ac['cnt'];
    }
    $ac_q->close();
}

// Handle SAVE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_ipcr'])) {
    if ($_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = 'Invalid request. Please try again.';
        header('Location: ipcr_rate.php' . (isset($_GET['id']) ? '?id=' . intval($_GET['id']) : ''));
        exit;
    }

    $reqs = $_POST['req'] ?? [];
    foreach ($reqs as $req_name => $scores) {
        $req_name = trim($req_name);
        if (!isset(IPCR_REQUIREMENT_MAP[$req_name])) continue;
        $map = IPCR_REQUIREMENT_MAP[$req_name];
        $sa_key = $map['sub'];

        $q = isset($scores['q']) && $scores['q'] !== '' ? (int)$scores['q'] : null;
        $e = isset($scores['e']) && $scores['e'] !== '' ? (int)$scores['e'] : null;
        $t = isset($scores['t']) && $scores['t'] !== '' ? (int)$scores['t'] : null;
        $notes = trim($scores['notes'] ?? '');

        // Special: flag raising — E is auto, Q and T are N/A
        if ($req_name === 'Flag Raising Attendance') {
            $e = $flag_score_auto;
            $q = null; $t = null;
        }

        // Manual admin entry: no submission_id. Use submission_id=0 as the sentinel
        // so the unique key (faculty_id, academic_year, semester, submission_id) fires
        // correctly and doesn't collide with auto-rated per-submission rows (id > 0).
        $submission_id_manual = 0;
        $ins = $conn->prepare("
            INSERT INTO ipcr_ratings (faculty_id, academic_year, semester, requirement_name, sa_key,
                score_quality, score_efficiency, score_timeliness, notes, rated_by,
                submission_id, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())
            ON DUPLICATE KEY UPDATE
                score_quality=VALUES(score_quality), score_efficiency=VALUES(score_efficiency),
                score_timeliness=VALUES(score_timeliness), notes=VALUES(notes),
                rated_by=VALUES(rated_by), updated_at=NOW()
        ");
        // sssss iii si i = faculty_id(s) year(s) sem(s) req_name(s) sa_key(s)
        //                   q(i) e(i) t(i) notes(s) rated_by(i) submission_id(i)
        $ins->bind_param("sssssiiisii", $fac_id, $active_year, $active_sem, $req_name, $sa_key,
            $q, $e, $t, $notes, $user_id, $submission_id_manual);
        $ins->execute();
        $ins->close();
    }
    header("Location: ipcr_rate.php?faculty_id=$fac_id&saved=1");
    exit;
}

$ipcr = ipcr_calculate_all($conn, $fac_id, $active_year, $active_sem);

// Group requirements by SA for display
$grouped = [];
foreach (IPCR_REQUIREMENT_MAP as $req_name => $info) {
    $sa = $info['sa'];
    if (!isset($grouped[$sa])) $grouped[$sa] = [];
    $ex = $existing_ratings[$req_name] ?? [];
    $auto_e = auto_efficiency($req_name, $course_count, $approved_counts);
    $auto_t = auto_timeliness($req_name, $sub_dates, $sem_dates);
    $grouped[$sa][] = [
        'name'   => $req_name,
        'sub'    => $info['sub'],
        'label'  => $info['label'],
        'q'      => $ex['score_quality']    ?? null,
        'e'      => ($req_name === 'Flag Raising Attendance') ? $flag_score_auto
                    : ($ex['score_efficiency']  ?? ($auto_e ?: null)),
        't'      => ($req_name === 'Flag Raising Attendance') ? null
                    : ($ex['score_timeliness'] ?? $auto_t),
        'e_auto' => ($req_name !== 'Flag Raising Attendance') && !isset($ex['score_efficiency']) && $auto_e,
        't_auto' => ($req_name !== 'Flag Raising Attendance') && !isset($ex['score_timeliness']) && $auto_t,
        'avg'    => (function($q, $e, $t, $is_flag) {
                        // For Flag Raising: only E counts (Q and T are N/A)
                        if ($is_flag) return $e !== null ? (float)$e : null;
                        // For all others: average over non-null values
                        $vals = array_filter([$q, $e, $t], fn($v) => $v !== null);
                        return count($vals) > 0 ? round(array_sum($vals) / count($vals), 2) : null;
                    })(
                        $ex['score_quality']    ?? null,
                        ($req_name === 'Flag Raising Attendance') ? $flag_score_auto : ($ex['score_efficiency'] ?? ($auto_e ?: null)),
                        ($req_name === 'Flag Raising Attendance') ? null               : ($ex['score_timeliness'] ?? $auto_t),
                        $req_name === 'Flag Raising Attendance'
                    ),
        'notes'  => $ex['notes'] ?? '',
        'is_flag' => $req_name === 'Flag Raising Attendance',
        'is_im'   => $req_name === 'Instructional Materials',
    ];
}

$sa_labels = [
    'SA1' => 'Strategic Activity No. 1 — Plan & Prepare Instructional Materials',
    'SA2' => 'Strategic Activity No. 2 — Organize Classroom Instruction',
    'SA4' => 'Strategic Activity No. 4 — Conduct Assessment Activities',
    'SA5' => 'Strategic Activity No. 5 — Flag Raising Ceremony',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>IPCR Rating — <?= htmlspecialchars($faculty['full_name']) ?></title>
<style>
:root {
    --primary: #1e3a5f;
    --accent:  #2563eb;
    --border:  #e2e8f0;
    --bg:      #f8fafc;
    --card:    #ffffff;
    --text:    #1e293b;
    --muted:   #64748b;
    --green:   #10b981;
    --yellow:  #f59e0b;
    --red:     #ef4444;
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', system-ui, sans-serif; background: var(--bg); color: var(--text); }
.wrap { max-width: 1000px; margin: 0 auto; padding: 32px 20px; }
h1 { font-size: 22px; font-weight: 700; color: var(--primary); margin-bottom: 4px; }
.sub { color: var(--muted); font-size: 14px; margin-bottom: 28px; }
.sa-block { margin-bottom: 32px; }
.sa-title { font-size: 13px; font-weight: 700; text-transform: uppercase;
            letter-spacing: .06em; color: var(--primary); background: #e8f0fe;
            padding: 8px 14px; border-radius: 6px 6px 0 0; border-left: 4px solid var(--accent); }
.req-table { width: 100%; border-collapse: collapse; background: var(--card);
             border: 1px solid var(--border); border-top: none; border-radius: 0 0 6px 6px; overflow: hidden; }
.req-table th { background: #f1f5f9; font-size: 11px; font-weight: 600;
                text-transform: uppercase; color: var(--muted); padding: 8px 12px;
                text-align: left; border-bottom: 1px solid var(--border); }
.req-table td { padding: 10px 12px; border-bottom: 1px solid var(--border); font-size: 13px; vertical-align: middle; }
.req-table tr:last-child td { border-bottom: none; }
.req-name { font-weight: 600; color: var(--text); }
.req-sub  { font-size: 11px; color: var(--muted); margin-top: 2px; }
input[type=number] {
    width: 56px; padding: 5px 8px; border: 1.5px solid var(--border); border-radius: 5px;
    font-size: 13px; text-align: center; background: var(--bg);
    transition: border-color .15s;
}
input[type=number]:focus { outline: none; border-color: var(--accent); }
input[type=number][readonly] { background: #f0fdf4; color: var(--green); border-color: #bbf7d0; cursor: default; }
.auto-label { font-size: 10px; color: var(--green); display: block; margin-top: 2px; }
.na-cell { color: var(--muted); font-size: 12px; font-style: italic; }
.avg-cell { font-weight: 700; font-size: 15px; color: var(--accent); }
.notes-input { width: 100%; padding: 5px 8px; border: 1.5px solid var(--border); border-radius: 5px; font-size: 12px; }
.summary-card { background: var(--card); border: 1px solid var(--border); border-radius: 10px;
                padding: 24px; margin-bottom: 32px; display: flex; align-items: center; gap: 24px; }
.final-num { font-size: 56px; font-weight: 800; line-height: 1; }
.perf-badge { display: inline-block; padding: 4px 14px; border-radius: 20px;
              font-size: 13px; font-weight: 600; color: #fff; margin-top: 6px; }
.sa-breakdown { display: flex; flex-wrap: wrap; gap: 12px; margin-left: auto; }
.sa-chip { background: #f1f5f9; border-radius: 8px; padding: 10px 16px; text-align: center; min-width: 80px; }
.sa-chip .sa-score { font-size: 22px; font-weight: 700; color: var(--primary); }
.sa-chip .sa-name  { font-size: 10px; color: var(--muted); margin-top: 2px; }
.btn-save { background: var(--accent); color: #fff; border: none; padding: 12px 32px;
            border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
.btn-save:hover { background: #1d4ed8; }
.alert-saved { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0;
               padding: 10px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; }
.rubric-tip { cursor: help; border-bottom: 1px dashed var(--muted); }
</style>
</head>
<body>
<div class="wrap">

<?php if (isset($_GET['saved'])): ?>
<div class="alert-saved">✓ IPCR ratings saved successfully.</div>
<?php endif; ?>

<h1>IPCR Rating — <?= htmlspecialchars($faculty['full_name']) ?></h1>
<div class="sub">
    Faculty ID: <?= htmlspecialchars($fac_id) ?>  |
    Program: <?= htmlspecialchars($faculty['program'] ?? '—') ?>  |
    <?= htmlspecialchars($active_year) ?> <?= htmlspecialchars($active_sem) ?> Semester  |
    Course Load: <strong><?= $course_count ?> courses</strong>
    <?php if ($sem_dates['opening_of_classes']): ?>
    | OOC: <strong><?= $sem_dates['opening_of_classes'] ?></strong>
    <?php endif; ?>
</div>

<!-- Summary -->
<div class="summary-card">
    <div>
        <div class="final-num" style="color:<?= $ipcr['color'] ?>"><?= $ipcr['final_rating'] !== null ? number_format($ipcr['final_rating'], 2) : '—' ?></div>
        <div><span class="perf-badge" style="background:<?= $ipcr['color'] ?>"><?= htmlspecialchars($ipcr['performance']) ?></span></div>
        <?php if (!empty($ipcr['calculation'])): ?>
        <details style="margin-top:10px;font-size:12px;color:#64748b;">
            <summary style="cursor:pointer;color:#2563eb;font-weight:600;">▸ Show calculation</summary>
            <pre style="margin-top:6px;white-space:pre-wrap;line-height:1.6;"><?= htmlspecialchars($ipcr['calculation']) ?></pre>
        </details>
        <?php endif; ?>
    </div>
    <div class="sa-breakdown">
        <?php foreach (IPCR_SA_WEIGHTS as $sa => $w): ?>
        <div class="sa-chip">
            <div class="sa-score"><?= isset($ipcr['sa_breakdown'][$sa]) ? $ipcr['sa_breakdown'][$sa] : '—' ?></div>
            <div class="sa-name"><?= $sa ?> <span style="color:#94a3b8">(<?= ($w*100) ?>%)</span></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<form method="POST">
<input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
<input type="hidden" name="save_ipcr" value="1">

<?php foreach ($grouped as $sa => $reqs): ?>
<div class="sa-block">
    <div class="sa-title"><?= $sa_labels[$sa] ?? $sa ?></div>
    <table class="req-table">
        <thead>
            <tr>
                <th style="width:34%">Requirement</th>
                <th style="width:12%;text-align:center">Quality (Q)</th>
                <th style="width:12%;text-align:center">Efficiency (E)</th>
                <th style="width:12%;text-align:center">Timeliness (T)</th>
                <th style="width:10%;text-align:center">Average</th>
                <th>Notes / Remarks</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($reqs as $r):
            $avg_live = null;
            $vals = array_filter([$r['q'], $r['e'], $r['t']], fn($v) => $v !== null);
            if ($r['is_flag']) {
                $avg_live = $r['e'];
            } elseif (count($vals) > 0) {
                $avg_live = round(array_sum($vals) / count($vals), 2);
            }
        ?>
        <tr>
            <td>
                <div class="req-name"><?= htmlspecialchars($r['name']) ?></div>
                <div class="req-sub"><?= htmlspecialchars($r['sub']) ?> — <?= htmlspecialchars($r['label']) ?></div>
            </td>
            <!-- Q -->
            <td style="text-align:center">
                <?php if ($r['is_flag']): ?>
                    <span class="na-cell">N/A</span>
                <?php else: ?>
                    <input type="number" name="req[<?= htmlspecialchars($r['name']) ?>][q]"
                           min="1" max="5" value="<?= htmlspecialchars($r['q'] ?? '') ?>"
                           placeholder="1–5">
                <?php endif; ?>
            </td>
            <!-- E -->
            <td style="text-align:center">
                <?php if ($r['is_flag']): ?>
                    <input type="number" value="<?= $r['e'] ?? '' ?>" readonly>
                    <span class="auto-label">auto</span>
                <?php else: ?>
                    <input type="number" name="req[<?= htmlspecialchars($r['name']) ?>][e]"
                           min="1" max="5" value="<?= htmlspecialchars($r['e'] ?? '') ?>"
                           <?= $r['e_auto'] ? 'readonly' : '' ?> placeholder="1–5">
                    <?php if ($r['e_auto']): ?><span class="auto-label">auto</span><?php endif; ?>
                <?php endif; ?>
            </td>
            <!-- T -->
            <td style="text-align:center">
                <?php if ($r['is_flag']): ?>
                    <span class="na-cell">N/A</span>
                <?php elseif ($r['is_im']): ?>
                    <input type="number" name="req[<?= htmlspecialchars($r['name']) ?>][t]"
                           min="1" max="5" value="<?= htmlspecialchars($r['t'] ?? '') ?>"
                           placeholder="1–5" title="5=No revision, 4=1 revision, 3=2 revisions, 2=3 revisions, 1=4+ revisions">
                    <span class="auto-label" style="color:var(--muted)">revisions</span>
                <?php else: ?>
                    <input type="number" name="req[<?= htmlspecialchars($r['name']) ?>][t]"
                           min="0" max="5" value="<?= htmlspecialchars($r['t'] ?? '') ?>"
                           <?= $r['t_auto'] ? 'readonly' : '' ?> placeholder="1–5">
                    <?php if ($r['t_auto']): ?><span class="auto-label">auto</span><?php endif; ?>
                <?php endif; ?>
            </td>
            <!-- Average -->
            <td style="text-align:center" class="avg-cell">
                <?= $avg_live !== null ? $avg_live : '—' ?>
            </td>
            <!-- Notes -->
            <td>
                <?php if (!$r['is_flag']): ?>
                <input type="text" class="notes-input"
                       name="req[<?= htmlspecialchars($r['name']) ?>][notes]"
                       value="<?= htmlspecialchars($r['notes']) ?>" placeholder="Optional remark">
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endforeach; ?>

<div style="margin-top:8px">
    <button type="submit" class="btn-save">💾 Save IPCR Ratings</button>
    <a href="faculty_details.php?id=<?= urlencode($fac_id) ?>"
       style="margin-left:16px;color:var(--muted);font-size:14px;">← Back to Faculty</a>
</div>
</form>

</div><!-- /wrap -->
</body>
</html>