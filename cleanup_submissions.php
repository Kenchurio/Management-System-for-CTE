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
$user_data   = $user_result->fetch_assoc();
$user_stmt->close();

if(!in_array($user_data['role'], ['admin', 'secretary'])) {
    header("Location: dashboard.php");
    exit;
}
$user_role = $user_data['role'];

// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success_msg = "";
$error_msg   = "";

// Handle cleanup action
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cleanup'])) {

    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_msg = "Invalid CSRF token. Please reload the page and try again.";
    } else {
        $months          = intval($_POST['months']);
        $delete_files    = isset($_POST['delete_files']);
        $date_threshold  = date('Y-m-d H:i:s', strtotime("-{$months} months"));

        // Fetch submissions to delete
        $select_stmt = $conn->prepare(
            "SELECT id, file_path FROM faculty_submissions
             WHERE submission_date < ? AND status = 'approved'"
        );
        $select_stmt->bind_param("s", $date_threshold);
        $select_stmt->execute();
        $rows        = $select_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $select_stmt->close();

        $deleted_count = 0;
        $file_errors   = [];
        $ids_to_delete = [];

        foreach($rows as $row) {
            // Try to delete the physical file first (if option checked)
            if($delete_files && !empty($row['file_path'])) {
                if(file_exists($row['file_path'])) {
                    if(!unlink($row['file_path'])) {
                        $file_errors[] = basename($row['file_path']);
                        // Still mark for DB deletion even if file removal failed
                    }
                }
            }
            $ids_to_delete[] = (int)$row['id'];
            $deleted_count++;
        }

        // Delete DB records only if we have IDs
        if(!empty($ids_to_delete)) {
            $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));
            $types        = str_repeat('i', count($ids_to_delete));
            $del_stmt     = $conn->prepare(
                "DELETE FROM faculty_submissions WHERE id IN ($placeholders)"
            );
            $del_stmt->bind_param($types, ...$ids_to_delete);
            $del_stmt->execute();
            $del_stmt->close();
        }

        if($deleted_count > 0) {
            $success_msg = "Successfully cleaned up {$deleted_count} old submission(s).";
            if(!empty($file_errors)) {
                $success_msg .= " Warning: " . count($file_errors) . " file(s) could not be deleted from disk.";
            }
        } else {
            $success_msg = "No submissions matched the selected time period.";
        }
    }
}

// Get statistics for different time periods
$periods = ['3' => 0, '6' => 0, '12' => 0, '24' => 0];
foreach($periods as $months => &$count) {
    $threshold  = date('Y-m-d H:i:s', strtotime("-{$months} months"));
    $stat_stmt  = $conn->prepare(
        "SELECT COUNT(*) FROM faculty_submissions
         WHERE submission_date < ? AND status = 'approved'"
    );
    $stat_stmt->bind_param("s", $threshold);
    $stat_stmt->execute();
    $stat_stmt->bind_result($count);
    $stat_stmt->fetch();
    $stat_stmt->close();
}
unset($count);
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
    <title>Cleanup Submissions</title>
    <style>
        /* ── page layout (mirrors add_deadlines.php) ── */
        .page-wrapper {
            display: flex;
            min-height: 100vh;
        }

        .page-header { margin-bottom: 32px; }
        .page-header h1 { font-size: 28px; font-weight: 700; color: #0f172a; margin-bottom: 6px; }
        .page-header p  { color: #64748b; font-size: 14px; }

        /* ── stats grid ── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }
        .stat-card {
            background: #fff;
            padding: 20px;
            border-radius: 12px;
            border-left: 4px solid #3b82f6;
            box-shadow: 0 1px 3px rgba(0,0,0,.08);
        }
        .stat-card.warning { border-left-color: #f59e0b; }
        .stat-card.danger  { border-left-color: #ef4444; }
        .stat-number { font-size: 32px; font-weight: 700; color: #0f172a; margin: 8px 0 4px; }
        .stat-label  { font-size: 13px; color: #64748b; }

        /* ── form container ── */
        .form-container {
            background: #fff;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
            border: 1px solid #e2e8f0;
            margin-bottom: 24px;
        }
        .form-container h2 {
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 8px;
        }

        /* ── warning box ── */
        .warning-box {
            background: #fffbeb;
            border: 1px solid #f59e0b;
            border-radius: 10px;
            padding: 16px 20px;
            margin: 20px 0;
        }
        .warning-box h3 { color: #92400e; margin: 0 0 8px; font-size: 15px; }
        .warning-box ul { margin: 0; padding-left: 20px; color: #78350f; font-size: 13px; line-height: 1.8; }

        /* ── form fields ── */
        .cleanup-form { margin-top: 20px; }
        .form-row { margin-bottom: 20px; }
        .form-row label {
            display: block; margin-bottom: 8px;
            font-weight: 600; color: #1e293b; font-size: 14px;
        }
        .form-row select {
            width: 100%; padding: 12px 16px;
            background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 10px;
            font-size: 14px; color: #1e293b; transition: all .2s;
        }
        .form-row select:focus {
            outline: none; border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59,130,246,.1);
        }
        .checkbox-wrapper {
            display: flex; align-items: center; gap: 10px;
        }
        .checkbox-wrapper input[type="checkbox"] {
            width: 18px; height: 18px; cursor: pointer; accent-color: #3b82f6;
        }
        .checkbox-wrapper label { margin: 0; font-weight: normal; font-size: 14px; color: #374151; }

        /* ── action buttons ── */
        .form-actions {
            display: flex; gap: 12px;
            padding-top: 24px; border-top: 2px solid #e2e8f0;
            margin-top: 8px;
        }
        .btn-danger {
            padding: 14px 28px;
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: #fff; border: none; border-radius: 10px;
            font-size: 15px; font-weight: 600; cursor: pointer;
            transition: all .2s; box-shadow: 0 2px 8px rgba(239,68,68,.3);
            display: inline-flex; align-items: center; gap: 8px;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            transform: translateY(-2px); box-shadow: 0 6px 16px rgba(239,68,68,.4);
        }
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
        .alert-success {
            background: #d1fae5; color: #065f46;
            border: 1px solid #6ee7b7;
        }
        .alert-error {
            background: rgba(239,68,68,.1); color: #dc2626;
            border: 1px solid rgba(239,68,68,.2);
        }

        @media (max-width: 768px) {
            .main-content { padding: 20px 16px; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .form-actions { flex-direction: column; }
        }

        .mobile-menu-toggle {
            display: none;
        }

        @media (max-width: 768px) {
            .mobile-menu-toggle {
                display: block;
            }
        }
    </style>
</head>
<body>
    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle" id="mobileMenuToggle">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"/>
            <line x1="3" y1="6"  x2="21" y2="6"/>
            <line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
    </button>

    <div class="manage-deadlines-container">
        <!-- Sidebar -->
        <?php $nav_active = 'review-submissions'; include 'nav_sidebar.php'; ?>

        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>Cleanup Old Submissions</h1>
                <p>Remove approved submissions older than a chosen period to keep your database clean</p>
            </div>

            <?php if(!empty($success_msg)): ?>
                <div class="alert alert-success">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    <?php echo htmlspecialchars($success_msg); ?>
                </div>
            <?php endif; ?>

            <?php if(!empty($error_msg)): ?>
                <div class="alert alert-error">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="15" y1="9" x2="9" y2="15"/>
                        <line x1="9"  y1="9" x2="15" y2="15"/>
                    </svg>
                    <?php echo htmlspecialchars($error_msg); ?>
                </div>
            <?php endif; ?>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Older than 3 months</div>
                    <div class="stat-number"><?php echo $periods['3']; ?></div>
                </div>
                <div class="stat-card warning">
                    <div class="stat-label">Older than 6 months</div>
                    <div class="stat-number"><?php echo $periods['6']; ?></div>
                </div>
                <div class="stat-card warning">
                    <div class="stat-label">Older than 1 year</div>
                    <div class="stat-number"><?php echo $periods['12']; ?></div>
                </div>
                <div class="stat-card danger">
                    <div class="stat-label">Older than 2 years</div>
                    <div class="stat-number"><?php echo $periods['24']; ?></div>
                </div>
            </div>

            <!-- Cleanup Form -->
            <div class="form-container">
                <h2>Cleanup Configuration</h2>

                <div class="warning-box">
                    <h3>⚠️ Important Notes</h3>
                    <ul>
                        <li>Only <strong>approved</strong> submissions will be deleted</li>
                        <li>Pending / submitted items will be preserved</li>
                        <li>This action cannot be undone</li>
                        <li>Consider backing up your database before cleanup</li>
                        <li><strong>Recommended:</strong> Keep submissions for at least 12 months for audit purposes</li>
                    </ul>
                </div>

                <form method="POST" action="" id="cleanup-form" class="cleanup-form"
                      onsubmit="return confirm('Are you sure you want to delete these submissions? This action cannot be undone!');">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <div class="form-row">
                        <label for="months">Delete approved submissions older than:</label>
                        <select name="months" id="months" required>
                            <option value="">-- Select Time Period --</option>
                            <option value="3">3 months  (<?php echo $periods['3'];  ?> submissions)</option>
                            <option value="6">6 months  (<?php echo $periods['6'];  ?> submissions)</option>
                            <option value="12">1 year   (<?php echo $periods['12']; ?> submissions) — Recommended</option>
                            <option value="18">1.5 years</option>
                            <option value="24">2 years  (<?php echo $periods['24']; ?> submissions)</option>
                            <option value="36">3 years</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="checkbox-wrapper">
                            <input type="checkbox" name="delete_files" id="delete_files" value="1">
                            <label for="delete_files">Also delete physical files from server (saves disk space)</label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="cleanup" class="btn-danger">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="3 6 5 6 21 6"/>
                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                            </svg>
                            Execute Cleanup
                        </button>
                        <a href="admin_review_submissions.php" class="btn-cancel">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Mobile sidebar toggle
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
    </script>
</body>
</html>
<?php mysqli_close($conn); ?>