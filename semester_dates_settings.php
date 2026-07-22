<?php
/**
 * semester_dates_settings.php
 * Admin page to configure the key dates that drive auto-timeliness scoring.
 */

require_once 'session_config.php';
require_once 'ipcr_rating_helper.php';
require_once 'ipcr_auto_rate.php';
include("database.php");

if (!isset($_SESSION["user_id"])) { header("Location: index.php"); exit; }
$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$role = $stmt->get_result()->fetch_assoc()['role'];
$stmt->close();
$user_role = $role;
if ($role !== 'admin') { header("Location: dashboard.php"); exit; }

$active_s   = $conn->query("SELECT setting_value FROM settings WHERE setting_key='active_semester'")->fetch_assoc();
$active_dec = $active_s ? (json_decode($active_s['setting_value'], true) ?? []) : [];
$active_year = $active_dec['academic_year'] ?? '';
$active_sem  = $active_dec['semester']      ?? '';

$sem_dates = ipcr_get_semester_dates($conn, $active_year, $active_sem);
$saved = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = 'Invalid request. Please try again.';
        header('Location: semester_dates_settings.php');
        exit;
    }
    $new = [
        'academic_year'      => $active_year,
        'semester'           => $active_sem,
        'opening_of_classes' => trim($_POST['opening_of_classes'] ?? '') ?: null,
        'midterm_exam_date'  => trim($_POST['midterm_exam_date']  ?? '') ?: null,
        'final_exam_date'    => trim($_POST['final_exam_date']    ?? '') ?: null,
        'end_of_semester'    => trim($_POST['end_of_semester']    ?? '') ?: null,
    ];

    // FIX 3 — Write to dedicated semester_dates table (one row per AY+semester).
    // This prevents old semesters' dates from being overwritten and ensures
    // ipcr_get_semester_dates() always finds the correct row when scoring.
    // The legacy settings key is also updated for backwards compatibility with
    // any code that has not yet been updated to read the new table.

    // Ensure the table exists (idempotent — runs if migration not applied yet)
    $conn->query("
        CREATE TABLE IF NOT EXISTS `semester_dates` (
            `id`                 int(11)           NOT NULL AUTO_INCREMENT,
            `academic_year`      varchar(20)       NOT NULL,
            `semester`           enum('1st','2nd') NOT NULL,
            `opening_of_classes` date              DEFAULT NULL,
            `midterm_exam_date`  date              DEFAULT NULL,
            `final_exam_date`    date              DEFAULT NULL,
            `end_of_semester`    date              DEFAULT NULL,
            `created_at`         timestamp         NOT NULL DEFAULT current_timestamp(),
            `updated_at`         timestamp         NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_semester` (`academic_year`, `semester`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $upd = $conn->prepare("
        INSERT INTO semester_dates
            (academic_year, semester, opening_of_classes, midterm_exam_date, final_exam_date, end_of_semester)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            opening_of_classes = VALUES(opening_of_classes),
            midterm_exam_date  = VALUES(midterm_exam_date),
            final_exam_date    = VALUES(final_exam_date),
            end_of_semester    = VALUES(end_of_semester),
            updated_at         = NOW()
    ");
    $upd->bind_param("ssssss",
        $new['academic_year'], $new['semester'],
        $new['opening_of_classes'], $new['midterm_exam_date'],
        $new['final_exam_date'], $new['end_of_semester']
    );
    $upd->execute();
    $upd->close();

    // Also mirror into the legacy settings key so older code and the patch SQL
    // continue to work without modification.
    $legacy_json = json_encode([
        'academic_year'      => $new['academic_year'],
        'semester'           => $new['semester'],
        'opening_of_classes' => $new['opening_of_classes'] ?? '',
        'midterm_exam_date'  => $new['midterm_exam_date']  ?? '',
        'final_exam_date'    => $new['final_exam_date']    ?? '',
        'end_of_semester'    => $new['end_of_semester']    ?? '',
    ]);
    $leg = $conn->prepare("INSERT INTO settings (setting_key, setting_value, updated_at) VALUES ('semester_dates',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()");
    $leg->bind_param("s", $legacy_json);
    $leg->execute();
    $leg->close();

    $sem_dates = $new;

    // ── Retroactively re-rate all approved submissions for the active semester ──
    // Now that dates are set, Timeliness scores that were stored as NULL can be
    // calculated correctly. We re-run ipcr_auto_rate_on_approval() for every
    // approved submission in the active semester. It uses UPSERT so it is safe
    // to call multiple times.
    $retro_count = 0;
    $retro_errors = 0;
    if ($active_year && $active_sem) {
        $retro_stmt = $conn->prepare("
            SELECT fs.id
            FROM faculty_submissions fs
            JOIN requirements_deadlines rd ON rd.id = fs.requirement_id
            WHERE fs.status = 'approved'
              AND fs.submission_type = 'requirement'
              AND rd.academic_year = ?
              AND rd.semester = ?
            ORDER BY fs.id ASC
        ");
        $retro_stmt->bind_param('ss', $active_year, $active_sem);
        $retro_stmt->execute();
        $retro_rows = $retro_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $retro_stmt->close();

        foreach ($retro_rows as $row) {
            try {
                ipcr_auto_rate_on_approval($conn, (int)$row['id']);
                $retro_count++;
            } catch (Throwable $e) {
                $retro_errors++;
                error_log("semester_dates retro-rate error for submission {$row['id']}: " . $e->getMessage());
            }
        }
    }

    $saved = true;
}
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
    <title>NotiFi — Semester Dates</title>
    <style>
        .dates-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 28px;
        }
        @media (max-width: 700px) { .dates-grid { grid-template-columns: 1fr; } }

        .date-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 22px 24px;
            transition: border-color .2s;
        }
        .date-card:focus-within { border-color: #3b82f6; }

        .date-card-header {
            display: flex; align-items: center; gap: 10px; margin-bottom: 14px;
        }
        .date-icon {
            width: 36px; height: 36px; border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .icon-blue   { background: #dbeafe; color: #1d4ed8; }
        .icon-amber  { background: #fef3c7; color: #b45309; }
        .icon-red    { background: #fee2e2; color: #b91c1c; }
        .icon-green  { background: #d1fae5; color: #065f46; }

        .date-card-header h3 {
            font-size: 14px; font-weight: 700; color: #0f172a; margin: 0 0 2px;
        }
        .date-card-header p {
            font-size: 12px; color: #64748b; margin: 0;
        }

        .date-input {
            width: 100%; padding: 10px 14px;
            border: 1.5px solid #e2e8f0; border-radius: 8px;
            font-size: 14px; color: #0f172a; background: #f8fafc;
            transition: border-color .2s, background .2s;
        }
        .date-input:focus { outline: none; border-color: #3b82f6; background: #fff; }
        .date-input.is-set { border-color: #10b981; background: #f0fdf4; }

        .scale-list {
            margin-top: 12px; padding: 0; list-style: none;
            border-top: 1px solid #f1f5f9; padding-top: 12px;
        }
        .scale-list li {
            display: flex; align-items: center; gap: 8px;
            font-size: 12px; color: #64748b; margin-bottom: 5px;
        }
        .scale-list li:last-child { margin-bottom: 0; }
        .star-badge {
            display: inline-flex; align-items: center; justify-content: center;
            width: 22px; height: 22px; border-radius: 6px;
            font-size: 11px; font-weight: 700; flex-shrink: 0;
        }
        .s5 { background: #d1fae5; color: #065f46; }
        .s4 { background: #dbeafe; color: #1e40af; }
        .s3 { background: #fef3c7; color: #92400e; }
        .s2 { background: #fed7aa; color: #9a3412; }
        .s1 { background: #fee2e2; color: #991b1b; }

        .uses-tag {
            display: inline-block; margin-top: 10px;
            font-size: 11px; font-weight: 600; color: #6366f1;
            background: #eef2ff; border-radius: 20px; padding: 3px 10px;
        }

        .alert-banner {
            display: flex; align-items: center; gap: 12px;
            padding: 14px 20px; border-radius: 10px; margin-bottom: 24px;
            font-size: 14px; font-weight: 500;
        }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
        .alert-warning { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }

        .save-bar {
            display: flex; align-items: center; justify-content: space-between;
            background: #fff; border: 1px solid #e2e8f0;
            border-radius: 12px; padding: 18px 24px;
            flex-wrap: wrap; gap: 12px;
        }
        .save-bar p { font-size: 13px; color: #64748b; margin: 0; }
        .btn-save {
            padding: 11px 28px; background: #3b82f6; color: #fff;
            border: none; border-radius: 8px; font-size: 14px; font-weight: 600;
            cursor: pointer; transition: background .2s;
        }
        .btn-save:hover { background: #2563eb; }

        .sem-badge {
            display: inline-block; padding: 3px 12px; border-radius: 20px;
            font-size: 13px; font-weight: 700; background: #e0e7ff; color: #3730a3;
            margin-left: 6px;
        }
    </style>
</head>
<body>
<div class="dashboard-container">
    <?php $nav_active = 'semester-dates'; include 'nav_sidebar.php'; ?>

    <header class="welcome-header">
        <h1>Semester Dates</h1>
        <span class="welcome-subtitle">Set the key dates that drive automatic timeliness (T) scoring in the IPCR rating</span>
    </header>

    <main class="main-content">

        <?php if ($saved): ?>
        <div class="alert-banner alert-success">
            ✓ Semester dates saved successfully for
            <strong><?= htmlspecialchars($active_year) ?> — <?= htmlspecialchars($active_sem) ?> Semester</strong>.
            <?php if (isset($retro_count) && $retro_count > 0): ?>
            &nbsp;·&nbsp; ♻️ Retroactively re-rated <strong><?= $retro_count ?></strong> approved submission<?= $retro_count !== 1 ? 's' : '' ?> with updated Timeliness scores.
            <?php if ($retro_errors > 0): ?> <em>(<?= $retro_errors ?> skipped due to errors — check server logs.)</em><?php endif; ?>
            <?php elseif (isset($retro_count)): ?>
            &nbsp;·&nbsp; No existing approved submissions found to re-rate.
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!$active_year): ?>
        <div class="alert-banner alert-warning">
            ⚠️ No active semester is set. Go to <strong>Manage Requirements</strong> to activate a semester first.
        </div>
        <?php endif; ?>

        <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <!-- Active semester indicator -->
        <div style="margin-bottom:20px;font-size:14px;color:#64748b;">
            Configuring dates for active semester:
            <span class="sem-badge"><?= htmlspecialchars($active_year ?: '(not set)') ?> <?= htmlspecialchars($active_sem) ?></span>
        </div>

        <div class="dates-grid">

            <!-- Opening of Classes -->
            <div class="date-card">
                <div class="date-card-header">
                    <div class="date-icon icon-blue">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </div>
                    <div>
                        <h3>Opening of Classes</h3>
                        <p>OOC — start of the semester</p>
                    </div>
                </div>
                <input type="date" class="date-input <?= !empty($sem_dates['opening_of_classes']) ? 'is-set' : '' ?>"
                       id="ooc" name="opening_of_classes"
                       value="<?= htmlspecialchars($sem_dates['opening_of_classes']) ?>">
                <div class="uses-tag">Used for: Course Syllabus · Faculty Profile · Faculty Load</div>
                <ul class="scale-list">
                    <li><span class="star-badge s5">5</span> ≥4 days before OOC</li>
                    <li><span class="star-badge s4">4</span> 1–3 days before OOC</li>
                    <li><span class="star-badge s3">3</span> On OOC day</li>
                    <li><span class="star-badge s2">2</span> 1–3 days after OOC</li>
                    <li><span class="star-badge s1">1</span> ≥4 days after OOC</li>
                </ul>
            </div>

            <!-- Midterm Exam Date -->
            <div class="date-card">
                <div class="date-card-header">
                    <div class="date-icon icon-amber">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </div>
                    <div>
                        <h3>Midterm Exam Date</h3>
                        <p>COE — conduct of midterm exams</p>
                    </div>
                </div>
                <input type="date" class="date-input <?= !empty($sem_dates['midterm_exam_date']) ? 'is-set' : '' ?>"
                       id="mid" name="midterm_exam_date"
                       value="<?= htmlspecialchars($sem_dates['midterm_exam_date']) ?>">
                <div class="uses-tag">Used for: Midterm Exams · TOS – Midterm</div>
                <ul class="scale-list">
                    <li><span class="star-badge s5">5</span> ≥7 days before exam</li>
                    <li><span class="star-badge s4">4</span> 5–6 days before exam</li>
                    <li><span class="star-badge s3">3</span> 3–4 days before exam</li>
                    <li><span class="star-badge s2">2</span> 2 days before exam</li>
                    <li><span class="star-badge s1">1</span> 1 day or less</li>
                </ul>
            </div>

            <!-- Final Exam Date -->
            <div class="date-card">
                <div class="date-card-header">
                    <div class="date-icon icon-red">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </div>
                    <div>
                        <h3>Final Exam Date</h3>
                        <p>COE — conduct of final exams</p>
                    </div>
                </div>
                <input type="date" class="date-input <?= !empty($sem_dates['final_exam_date']) ? 'is-set' : '' ?>"
                       id="fin" name="final_exam_date"
                       value="<?= htmlspecialchars($sem_dates['final_exam_date']) ?>">
                <div class="uses-tag">Used for: Final Exams · TOS – Final · Item Analysis · Grade Sheets</div>
                <ul class="scale-list">
                    <li><span class="star-badge s5">5</span> ≥7 days before exam</li>
                    <li><span class="star-badge s4">4</span> 5–6 days before exam</li>
                    <li><span class="star-badge s3">3</span> 3–4 days before exam</li>
                    <li><span class="star-badge s2">2</span> 2 days before exam</li>
                    <li><span class="star-badge s1">1</span> 1 day or less</li>
                </ul>
            </div>

            <!-- End of Semester -->
            <div class="date-card">
                <div class="date-card-header">
                    <div class="date-icon icon-green">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    </div>
                    <div>
                        <h3>End of Semester</h3>
                        <p>Final deadline for all submissions</p>
                    </div>
                </div>
                <input type="date" class="date-input <?= !empty($sem_dates['end_of_semester']) ? 'is-set' : '' ?>"
                       id="eos" name="end_of_semester"
                       value="<?= htmlspecialchars($sem_dates['end_of_semester']) ?>">
                <div class="uses-tag">Used for: Sample Student Projects</div>
                <ul class="scale-list">
                    <li><span class="star-badge s5">5</span> Submitted before end of semester</li>
                    <li><span class="star-badge s4">4</span> On the last day</li>
                    <li><span class="star-badge s3">3</span> 1–3 days after</li>
                    <li><span class="star-badge s2">2</span> 4–7 days after</li>
                    <li><span class="star-badge s1">1</span> More than 7 days after</li>
                </ul>
            </div>

        </div>

        <!-- Save Bar -->
        <div class="save-bar">
            <p>⚠️ Saving will immediately <strong>retroactively recalculate Timeliness (T) scores</strong> for all approved submissions in the active semester.</p>
            <button type="submit" class="btn-save">Save Dates</button>
        </div>

        </form>
    </main>
</div>

<script>
document.querySelectorAll('.date-input').forEach(input => {
    input.addEventListener('change', function() {
        this.classList.toggle('is-set', this.value !== '');
    });
});
</script>
</body>
</html>