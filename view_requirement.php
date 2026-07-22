<?php
require_once 'session_config.php';
include("database.php");

// Check if the user is logged in
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

// Check if ID is provided
if(!isset($_GET['id'])){
    header("Location: dashboard.php");
    exit;
}

$requirement_id = intval($_GET['id']);
$course_number = isset($_GET['course']) ? max(1, intval($_GET['course'])) : null; // null = any course (legacy)
$user_id = $_SESSION["user_id"];

// FIXED: Fetch user's info including faculty_id
$stmt = $conn->prepare("SELECT firstname, lastname, role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname = $row['firstname'];
    $lastname = $row['lastname'];
    $user_role = $row['role'];
    $faculty_id = $row['faculty_id'];
} else {
    $firstname = "User";
    $lastname = "";
    $user_role = "faculty";
    $faculty_id = null;
}

$stmt->close();

// Determine the back URL based on user role
if($user_role === 'faculty') {
    $back_url = 'faculty_view_all_requirements.php';
} elseif($user_role === 'secretary') {
    $back_url = 'manage_deadlines.php';
} else {
    $back_url = 'requirements_list.php';
}

// Fetch requirement details
$requirement_query = "SELECT * FROM requirements_deadlines WHERE id = $requirement_id";
$requirement_result = mysqli_query($conn, $requirement_query);

if(!$requirement_result || mysqli_num_rows($requirement_result) == 0) {
    header("Location: $back_url");
    exit;
}

$requirement = mysqli_fetch_assoc($requirement_result);

// FIXED: For faculty, check their submission status to determine overdue
$my_status = null;
$is_overdue = false;

$my_submission = null;
if($user_role === 'faculty' && $faculty_id) {
    // Get faculty's submission status + file info
    // Scope to specific course if provided, otherwise get any submission (legacy/single-course)
    if ($course_number !== null) {
        $submission_query = "SELECT id, status, file_path, submission_date, admin_feedback FROM faculty_submissions WHERE requirement_id = ? AND faculty_id = ? AND course_number = ? AND submission_type = 'requirement'";
        $sub_stmt = $conn->prepare($submission_query);
        $sub_stmt->bind_param("isi", $requirement_id, $faculty_id, $course_number);
    } else {
        $submission_query = "SELECT id, status, file_path, submission_date, admin_feedback FROM faculty_submissions WHERE requirement_id = ? AND faculty_id = ? AND submission_type = 'requirement' LIMIT 1";
        $sub_stmt = $conn->prepare($submission_query);
        $sub_stmt->bind_param("is", $requirement_id, $faculty_id);
    }
    $sub_stmt->execute();
    $sub_result = $sub_stmt->get_result();
    
    if($sub_row = $sub_result->fetch_assoc()) {
        $my_status = $sub_row['status'];
        $my_submission = $sub_row;
    }
    $sub_stmt->close();
}

// Calculate if overdue
$deadline = new DateTime($requirement['deadline_date']);
$today = new DateTime();

// FIXED: Overdue logic considers faculty submission status
if($user_role === 'faculty') {
    // For faculty: overdue only if deadline passed AND not approved
    $is_overdue = ($deadline < $today && $my_status != 'approved');
} else {
    // For admin: overdue if deadline passed and not completed
    $is_overdue = ($deadline < $today && $requirement['status'] != 'completed');
}

// Get status class
$statusClass = '';
if($user_role === 'faculty' && $my_status) {
    // Show faculty's personal status
    switch($my_status) {
        case 'approved': $statusClass = 'status-completed'; break;
        case 'pending': $statusClass = 'status-progress'; break;
        case 'rejected': $statusClass = 'status-overdue'; break;
    }
} else {
    // Show requirement status for admin
    switch($requirement['status']) {
        case 'in-progress': $statusClass = 'status-progress'; break;
        case 'completed': $statusClass = 'status-completed'; break;
        case 'pending': $statusClass = 'status-pending'; break;
    }
}

if($is_overdue) {
    $statusClass = 'status-overdue';
}

// Calculate days until/past deadline
$interval = $today->diff($deadline);
$days_difference = $interval->days;

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard.css">
    <title>NotiFi - View Requirement</title>
</head>
<body>

<?php if(isset($_SESSION['success_message'])): ?>
<div class="session-alert session-alert-success">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
        <polyline points="22 4 12 14.01 9 11.01"></polyline>
    </svg>
    <span><?php echo htmlspecialchars($_SESSION['success_message']); ?></span>
    <button onclick="this.parentElement.remove()" class="alert-close">&times;</button>
</div>
<?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<?php if(isset($_SESSION['error_message'])): ?>
<div class="session-alert session-alert-error">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="10"></circle>
        <line x1="15" y1="9" x2="9" y2="15"></line>
        <line x1="9" y1="9" x2="15" y2="15"></line>
    </svg>
    <span><?php echo htmlspecialchars($_SESSION['error_message']); ?></span>
    <button onclick="this.parentElement.remove()" class="alert-close">&times;</button>
</div>
<?php unset($_SESSION['error_message']); ?>
<?php endif; ?>

    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php $nav_active = ($user_role === 'faculty') ? 'my-requirements' : ($user_role === 'secretary' ? 'manage-deadlines' : 'requirements-list'); include 'nav_sidebar.php'; ?>

        <header class="welcome-header">
            <h1>Requirement Details</h1>
            <span class="welcome-subtitle">View complete requirement information</span>    
        </header>

        <main class="main-content">
            <!-- Requirement Details Section -->
            <section class="details-container">
                <div class="details-header">
                    <div style="display: flex; align-items: center; gap: 20px;">
                        <div style="width: 80px; height: 80px; border-radius: 20px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                                <line x1="16" y1="13" x2="8" y2="13"/>
                                <line x1="16" y1="17" x2="8" y2="17"/>
                            </svg>
                        </div>
                        <div style="flex: 1;">
                            <span class="faculty-id-badge" style="font-size: 12px; margin-bottom: 8px; display: inline-block;">
                                ID: #<?php echo $requirement['id']; ?>
                            </span>
                            <div class="details-title">
                                <h2><?php echo htmlspecialchars($requirement['requirement_name']); ?></h2>
                                <?php if(!empty($requirement['program'])): ?>
                                <span class="program-badge" style="font-size: 14px; margin-top: 8px; display: inline-block;">
                                    <?php echo htmlspecialchars($requirement['program']); ?>
                                </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 12px; align-items: flex-end;">
                        <span class="status-badge <?php echo $statusClass; ?>" style="font-size: 14px; padding: 8px 16px;">
                            <?php 
                            if($is_overdue) {
                                echo 'Overdue';
                            } elseif($user_role === 'faculty' && $my_status) {
                                switch($my_status) {
                                    case 'approved': echo 'Approved'; break;
                                    case 'pending': echo 'Pending Review'; break;
                                    case 'rejected': echo 'Rejected'; break;
                                    default: echo ucfirst($my_status);
                                }
                            } else {
                                echo ucfirst(str_replace('-', ' ', $requirement['status']));
                            }
                            ?>
                        </span>
                        <a href="<?php echo $back_url; ?>" class="btn-back">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M19 12H5M12 19l-7-7 7-7"/>
                            </svg>
                            Back to List
                        </a>
                    </div>
                </div>
                
                <!-- Details Grid -->
                <div class="details-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));">
                    <div class="detail-card">
                        <div class="detail-label">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline; vertical-align: middle; margin-right: 6px;">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                <line x1="16" y1="2" x2="16" y2="6"/>
                                <line x1="8" y1="2" x2="8" y2="6"/>
                                <line x1="3" y1="10" x2="21" y2="10"/>
                            </svg>
                            Deadline Date
                        </div>
                        <div class="detail-value <?php echo $is_overdue ? 'danger' : 'success'; ?>">
                            <?php echo date('F d, Y', strtotime($requirement['deadline_date'])); ?>
                        </div>
                    </div>
                    
                    <div class="detail-card">
                        <div class="detail-label">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline; vertical-align: middle; margin-right: 6px;">
                                <circle cx="12" cy="12" r="10"/>
                                <path d="M12 6v6l4 2"/>
                            </svg>
                            <?php echo $is_overdue ? 'Days Overdue' : 'Days Until Deadline'; ?>
                        </div>
                        <div class="detail-value <?php echo $is_overdue ? 'danger' : ''; ?>" style="font-size: 32px;">
                            <?php echo $days_difference; ?>
                        </div>
                        <div style="font-size: 12px; color: #64748b; margin-top: 4px;">
                            <?php echo $is_overdue ? 'days past deadline' : 'days remaining'; ?>
                        </div>
                    </div>
                    
                    <div class="detail-card">
                        <div class="detail-label">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline; vertical-align: middle; margin-right: 6px;">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                <polyline points="22 4 12 14.01 9 11.01"/>
                            </svg>
                            <?php echo $user_role === 'faculty' ? 'My Status' : 'Overall Status'; ?>
                        </div>
                        <div class="detail-value">
                            <?php 
                            if($is_overdue) {
                                echo 'Overdue';
                            } elseif($user_role === 'faculty' && $my_status) {
                                switch($my_status) {
                                    case 'approved': echo 'Approved'; break;
                                    case 'pending': echo 'Pending Review'; break;
                                    case 'rejected': echo 'Rejected'; break;
                                    default: echo ucfirst($my_status);
                                }
                            } else {
                                echo ucfirst(str_replace('-', ' ', $requirement['status']));
                            }
                            ?>
                        </div>
                    </div>
                </div>
                
                <!-- Description Section -->
                <div class="description-section">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline; vertical-align: middle; margin-right: 8px;">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                            <line x1="16" y1="13" x2="8" y2="13"/>
                            <line x1="16" y1="17" x2="8" y2="17"/>
                        </svg>
                        Description
                    </h3>
                    <div class="description-text">
                        <?php 
                        if(!empty($requirement['description'])) {
                            echo nl2br(htmlspecialchars($requirement['description']));
                        } else {
                            echo '<em style="color: #94a3b8;">No description provided</em>';
                        }
                        ?>
                    </div>
                </div>

                <?php if($user_role === 'faculty' && $my_submission): 
                    $file_path  = $my_submission['file_path'] ?? '';
                    $file_ext   = $file_path ? strtolower(pathinfo($file_path, PATHINFO_EXTENSION)) : '';
                    $file_name  = $file_path ? basename($file_path) : '';
                    $submitted_at = $my_submission['submission_date'] ?? '';
                    $feedback     = $my_submission['admin_feedback'] ?? '';
                ?>
                <!-- My Submission Section -->
                <div class="description-section" style="margin-top: 24px;">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline; vertical-align: middle; margin-right: 8px;">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="17 8 12 3 7 8"/>
                            <line x1="12" y1="3" x2="12" y2="15"/>
                        </svg>
                        My Submission
                        <?php if($submitted_at): ?>
                        <span style="font-size:13px; font-weight:400; color:#64748b; margin-left:10px;">
                            Submitted <?php echo date('M d, Y h:i A', strtotime($submitted_at)); ?>
                        </span>
                        <?php endif; ?>
                    </h3>

                    <?php if(!empty($feedback)): ?>
                    <div style="background:#fef3c7; border-left:4px solid #f59e0b; border-radius:8px; padding:14px 18px; margin-bottom:16px;">
                        <div style="font-size:12px; font-weight:600; color:#92400e; text-transform:uppercase; letter-spacing:.5px; margin-bottom:6px;">Admin Feedback</div>
                        <div style="color:#78350f; font-size:14px; line-height:1.6;"><?php echo nl2br(htmlspecialchars($feedback)); ?></div>
                    </div>
                    <?php endif; ?>

                    <?php if($file_path && file_exists($file_path)): ?>
                    <div style="border:1px solid #e2e8f0; border-radius:12px; overflow:hidden; background:#f8fafc;">
                        <!-- File header bar -->
                        <div style="display:flex; align-items:center; justify-content:space-between; padding:14px 18px; background:#fff; border-bottom:1px solid #e2e8f0; gap:12px;">
                            <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                                <?php
                                $icon_color = '#6366f1';
                                $icon_label = 'FILE';
                                if($file_ext === 'pdf')        { $icon_color = '#ef4444'; $icon_label = 'PDF'; }
                                elseif(in_array($file_ext, ['doc','docx'])) { $icon_color = '#2b579a'; $icon_label = 'DOC'; }
                                elseif(in_array($file_ext, ['xls','xlsx'])) { $icon_color = '#217346'; $icon_label = 'XLS'; }
                                elseif(in_array($file_ext, ['jpg','jpeg','png','gif'])) { $icon_color = '#0ea5e9'; $icon_label = 'IMG'; }
                                ?>
                                <div style="width:36px; height:36px; background:<?php echo $icon_color; ?>; border-radius:8px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                                    <span style="color:#fff; font-size:10px; font-weight:700; letter-spacing:.5px;"><?php echo $icon_label; ?></span>
                                </div>
                                <div style="min-width:0;">
                                    <div style="font-size:14px; font-weight:600; color:#1e293b; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="<?php echo htmlspecialchars($file_name); ?>">
                                        <?php echo htmlspecialchars($file_name); ?>
                                    </div>
                                    <div style="font-size:12px; color:#94a3b8;"><?php echo strtoupper($file_ext); ?> &bull; <?php echo round(filesize($file_path)/1024, 1); ?> KB</div>
                                </div>
                            </div>
                            <a href="<?php echo htmlspecialchars($file_path); ?>" download
                               style="display:inline-flex; align-items:center; gap:6px; padding:8px 14px; background:#3b82f6; color:#fff; border-radius:8px; font-size:13px; font-weight:600; text-decoration:none; white-space:nowrap; flex-shrink:0;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                Download
                            </a>
                        </div>

                        <!-- Inline preview area -->
                        <?php if($file_ext === 'pdf'): ?>
                        <div style="background:#525659;">
                            <iframe src="<?php echo htmlspecialchars($file_path); ?>#toolbar=0&view=FitH"
                                    style="width:100%; height:600px; border:none; display:block;"
                                    title="PDF Preview"></iframe>
                        </div>

                        <?php elseif(in_array($file_ext, ['jpg','jpeg','png','gif'])): ?>
                        <div style="text-align:center; padding:24px; background:#f1f5f9;">
                            <img src="<?php echo htmlspecialchars($file_path); ?>"
                                 alt="Submitted file"
                                 style="max-width:100%; max-height:600px; border-radius:8px; box-shadow:0 4px 12px rgba(0,0,0,.1);">
                        </div>

                        <?php elseif(in_array($file_ext, ['doc','docx'])): ?>
                        <div style="padding:20px; text-align:center; background:#f8fafc;">
                            <div style="display:inline-flex; align-items:center; gap:8px; color:#64748b; font-size:14px; margin-bottom:16px;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                Word documents cannot be previewed directly in the browser. Download the file to view it.
                            </div>
                            <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                                <a href="<?php echo htmlspecialchars($file_path); ?>" download
                                   style="display:inline-flex; align-items:center; gap:6px; padding:10px 20px; background:#2b579a; color:#fff; border-radius:8px; font-size:14px; font-weight:600; text-decoration:none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                    Download Document
                                </a>
                            </div>
                        </div>

                        <?php elseif(in_array($file_ext, ['xls','xlsx'])): ?>
                        <div style="padding:20px; text-align:center; background:#f8fafc;">
                            <div style="display:inline-flex; align-items:center; gap:8px; color:#64748b; font-size:14px; margin-bottom:16px;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                Spreadsheet files cannot be previewed directly in the browser. Download the file to view it.
                            </div>
                            <a href="<?php echo htmlspecialchars($file_path); ?>" download
                               style="display:inline-flex; align-items:center; gap:6px; padding:10px 20px; background:#217346; color:#fff; border-radius:8px; font-size:14px; font-weight:600; text-decoration:none;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                Download Spreadsheet
                            </a>
                        </div>

                        <?php else: ?>
                        <div style="padding:20px; text-align:center; background:#f8fafc;">
                            <div style="color:#64748b; font-size:14px; margin-bottom:14px;">Preview not available for this file type.</div>
                            <a href="<?php echo htmlspecialchars($file_path); ?>" download
                               style="display:inline-flex; align-items:center; gap:6px; padding:10px 20px; background:#3b82f6; color:#fff; border-radius:8px; font-size:14px; font-weight:600; text-decoration:none;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                Download File
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php else: ?>
                    <div style="padding:20px; color:#94a3b8; font-size:14px; background:#f8fafc; border-radius:10px; text-align:center;">
                        <em>No file found for this submission.</em>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            </section>
        </main>
    </div>

<script>
// Auto-remove alerts after 5 seconds
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.session-alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            alert.style.transform = 'translateX(400px)';
            setTimeout(() => alert.remove(), 300);
        }, 5000);
    });
});
</script>

<?php
$conn->close();
?>

</body>
</html>