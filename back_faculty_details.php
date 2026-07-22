<?php
require_once 'session_config.php';
include("database.php");

// Check if user is logged in
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION["user_id"];

// Fetch user info including role
$stmt = $conn->prepare("SELECT firstname, lastname, role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname = $row['firstname'];
    $user_role = $row['role'];
    $user_faculty_id = $row['faculty_id'];
} else {
    // User not found — force logout
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}
$stmt->close();

// Get task ID from URL
if(!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$task_id = intval($_GET['id']);

// Fetch task details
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

// Check permissions - faculty can only view their own tasks
if($user_role === 'faculty' && $task['faculty_id'] !== $user_faculty_id) {
    header("Location: dashboard.php");
    exit();
}

// Check if task has been submitted (for faculty) - USE task_submissions table
$submission = null;
if($user_role === 'faculty') {
    $sub_stmt = $conn->prepare("SELECT * FROM task_submissions WHERE task_id = ? AND faculty_id = ? ORDER BY submission_date DESC LIMIT 1");
    $sub_stmt->bind_param("is", $task_id, $user_faculty_id);
    $sub_stmt->execute();
    $sub_result = $sub_stmt->get_result();
    if($sub_result->num_rows > 0) {
        $submission = $sub_result->fetch_assoc();
    }
    $sub_stmt->close();
}

// Check if task has been submitted (for admin view) - USE task_submissions table
if($user_role === 'admin' || $user_role === 'secretary') {
    $sub_stmt = $conn->prepare("SELECT * FROM task_submissions WHERE task_id = ? ORDER BY submission_date DESC LIMIT 1");
    $sub_stmt->bind_param("i", $task_id);
    $sub_stmt->execute();
    $sub_result = $sub_stmt->get_result();
    if($sub_result->num_rows > 0) {
        $submission = $sub_result->fetch_assoc();
    }
    $sub_stmt->close();
}

// Handle status update (for faculty)
$message = "";
$success = false;

if ($_SERVER["REQUEST_METHOD"] == "POST" && $user_role === 'faculty') {
    $new_status = mysqli_real_escape_string($conn, $_POST['status']);
    
    $update_stmt = $conn->prepare("UPDATE tasks SET status = ? WHERE id = ?");
    $update_stmt->bind_param("si", $new_status, $task_id);
    
    if($update_stmt->execute()) {
        $success = true;
        $message = "Task status updated successfully!";
        // Refresh task data
        $task['status'] = $new_status;
    } else {
        error_log("back_faculty_details DB error: " . $conn->error);
        $message = "An error occurred. Please try again.";
    }
    $update_stmt->close();
}

// Determine if task is overdue
$is_overdue = (strtotime($task['due_date']) < strtotime('today') && $task['status'] != 'Completed');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Task Details - <?php echo htmlspecialchars($task['title']); ?></title>
    <link rel="stylesheet" href="view_task.css">
</head>
<body>

<?php
// Determine back link based on role
if ($user_role === 'faculty') {
    $back_href  = 'faculty_view_all_requirements.php';
    $back_label = 'My requirements';
} elseif ($user_role === 'secretary') {
    $back_href  = 'admin_review_submissions.php';
    $back_label = 'Review submissions';
} else {
    $back_href  = 'rating.php';
    $back_label = 'Performance rating';
}
?>

<style>
.top-nav-bfd {
    position: sticky; top: 0; z-index: 100;
    display: flex; align-items: center; gap: 12px;
    padding: 0 24px; height: 52px;
    background: #fff; border-bottom: 1px solid #e5e7eb;
}
.top-nav-bfd .nav-back-bfd {
    display: flex; align-items: center; gap: 6px;
    font-size: 13px; font-weight: 600; color: #374151;
    text-decoration: none; padding: 6px 10px;
    border-radius: 6px; transition: background .15s;
}
.top-nav-bfd .nav-back-bfd:hover { background: #f3f4f6; }
.top-nav-bfd .nav-back-bfd svg { width: 16px; height: 16px; }
.top-nav-bfd .nav-sep { flex: 1; }
.top-nav-bfd .nav-crumbs { font-size: 12px; color: #6b7280; display: flex; align-items: center; gap: 6px; }
.top-nav-bfd .nav-crumbs .bold { color: #111827; font-weight: 600; }
.top-nav-bfd .nav-right { display: flex; align-items: center; gap: 10px; }
.top-nav-bfd .nav-name { font-size: 13px; color: #374151; }
.top-nav-bfd .nav-avatar { width: 32px; height: 32px; border-radius: 50%; background: #3b82f6; color: #fff; font-size: 13px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
</style>

<nav class="top-nav-bfd">
    <a href="<?php echo $back_href; ?>" class="nav-back-bfd">
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M10 3L5 8l5 5"/>
        </svg>
        <?php echo $back_label; ?>
    </a>
    <div class="nav-sep"></div>
    <div class="nav-crumbs">
        <span><?php echo $back_label; ?></span>
        <span>›</span>
        <span class="bold"><?php echo htmlspecialchars($task['title']); ?></span>
    </div>
    <div class="nav-right">
        <span class="nav-name"><?php echo htmlspecialchars($firstname); ?></span>
        <div class="nav-avatar"><?php echo strtoupper(substr($firstname, 0, 1)); ?></div>
    </div>
</nav>

    <div class="container">
        <div class="task-card">
            <div class="task-header">
                <h1><?php echo htmlspecialchars($task['title']); ?></h1>
                <div class="task-meta">
                    <div class="task-meta-item">
                        <i class="fas fa-user"></i>
                        <span><?php echo htmlspecialchars($task['faculty_name']); ?> (<?php echo htmlspecialchars($task['faculty_id']); ?>)</span>
                    </div>
                    <div class="task-meta-item">
                        <i class="fas fa-graduation-cap"></i>
                        <span><?php echo htmlspecialchars($task['program']); ?></span>
                    </div>
                    <div class="task-meta-item">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Due: <?php echo date('F d, Y', strtotime($task['due_date'])); ?></span>
                    </div>
                </div>
            </div>

            <div class="task-body">
                <?php if(!empty($message)): ?>
                    <div class="alert <?php echo $success ? 'alert-success' : 'alert-error'; ?>">
                        <i class="fas <?php echo $success ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>
                
                <?php if(isset($_SESSION['success_message'])): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <?php echo htmlspecialchars($_SESSION['success_message']); ?>
                    </div>
                    <?php unset($_SESSION['success_message']); ?>
                <?php endif; ?>
                
                <?php if(isset($_SESSION['error_message'])): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo htmlspecialchars($_SESSION['error_message']); ?>
                    </div>
                    <?php unset($_SESSION['error_message']); ?>
                <?php endif; ?>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Priority</div>
                        <div class="info-value priority-<?php echo strtolower($task['priority']); ?>">
                            <i class="fas fa-flag"></i> <?php echo htmlspecialchars($task['priority']); ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Status</div>
                        <div class="info-value">
                            <?php 
                            $status_class = 'status-' . strtolower(str_replace(' ', '-', $task['status']));
                            if ($is_overdue && $task['status'] != 'Completed') {
                                $status_class = 'status-overdue';
                            }
                            ?>
                            <span class="status-badge <?php echo $status_class; ?>">
                                <?php echo $is_overdue && $task['status'] != 'Completed' ? 'Overdue' : htmlspecialchars($task['status']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Created On</div>
                        <div class="info-value">
                            <i class="fas fa-clock"></i> <?php echo date('M d, Y', strtotime($task['created_at'])); ?>
                        </div>
                    </div>
                </div>

                <?php if(!empty($task['custom_message'])): ?>
                    <div class="custom-message-box">
                        <div class="label">
                            <i class="fas fa-envelope"></i> Message from Admin
                        </div>
                        <div class="message">
                            <?php echo nl2br(htmlspecialchars($task['custom_message'])); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-align-left"></i> Task Description
                    </div>
                    <div class="section-content">
                        <?php echo nl2br(htmlspecialchars($task['description'])); ?>
                    </div>
                </div>

                <?php if($user_role === 'faculty'): ?>
                    <?php if($submission): ?>
                        <!-- Show submitted file info -->
                        <div class="submission-section">
                            <h3 class="section-title">
                                <i class="fas fa-check-circle"></i> Your Submission
                            </h3>
                            <div class="submission-info">
                                <div class="info-item" style="border-left-color: #28a745;">
                                    <div class="info-label">Submitted On</div>
                                    <div class="info-value">
                                        <i class="fas fa-calendar-check"></i> 
                                        <?php echo date('F d, Y g:i A', strtotime($submission['submission_date'])); ?>
                                    </div>
                                </div>
                                <div class="info-item" style="border-left-color: #28a745;">
                                    <div class="info-label">File Name</div>
                                    <div class="info-value">
                                        <i class="fas fa-file"></i> 
                                        <?php echo htmlspecialchars($submission['file_name']); ?>
                                    </div>
                                </div>
                                <div class="info-item" style="border-left-color: #28a745;">
                                    <div class="info-label">Submission Type</div>
                                    <div class="info-value">
                                        <?php if($submission['is_final'] == 1): ?>
                                            <span style="color: #28a745; font-weight: 600;">
                                                <i class="fas fa-check-double"></i> Final Submission
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #ffc107; font-weight: 600;">
                                                <i class="fas fa-pencil-alt"></i> Draft
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if(!empty($submission['comments'])): ?>
                                <div class="info-item" style="border-left-color: #28a745; grid-column: 1 / -1;">
                                    <div class="info-label">Your Notes</div>
                                    <div class="info-value">
                                        <?php echo nl2br(htmlspecialchars($submission['comments'])); ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div style="margin-top: 16px;">
                                <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" 
                                   download class="btn-secondary" style="display: inline-block; text-decoration: none;">
                                    <i class="fas fa-download"></i> Download Your Submission
                                </a>
                            </div>
                        </div>
                        
                        <!-- Allow resubmission -->
                        <div class="submission-section" style="margin-top: 24px;">
                            <h3 class="section-title">
                                <i class="fas fa-redo"></i> Resubmit Your Work
                            </h3>
                            <div class="upload-area">
                                <p style="color: #6c757d; margin-bottom: 16px;">
                                    <i class="fas fa-info-circle"></i> You can update your submission by uploading a new file.
                                </p>
                                <form action="submit_requirement.php" method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                    
                                    <div class="form-group">
                                        <label for="task_file">Upload New File (PDF, DOC, DOCX) *</label>
                                        <input type="file" name="task_file" id="task_file" required 
                                               accept=".pdf,.doc,.docx"
                                               style="width: 100%; padding: 12px; border: 1px solid #ced4da; border-radius: 6px; background: white; font-size: 0.95rem;">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="notes">Notes (Optional)</label>
                                        <textarea name="notes" id="notes" 
                                                  placeholder="Add any notes or comments about your submission..."
                                                  style="width: 100%; padding: 12px; border: 1px solid #ced4da; border-radius: 6px; font-size: 0.95rem; min-height: 120px; resize: vertical;"></textarea>
                                    </div>
                                    
                                    <!-- ✅ Checkbox for marking as final submission -->
                                    <div class="form-group" style="margin: 20px 0;">
                                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                            <input type="checkbox" name="is_final" value="1" 
                                                   style="width: 18px; height: 18px; cursor: pointer;">
                                            <span style="font-weight: 500; color: #2c3e50;">
                                                Mark as Final Submission
                                                <small style="display: block; color: #6c757d; font-weight: normal; margin-top: 4px;">
                                                    Check this box only when you're submitting your final version. 
                                                    Leave unchecked for draft submissions.
                                                </small>
                                            </span>
                                        </label>
                                    </div>
                                    
                                    <button type="submit" class="btn-primary">
                                        <i class="fas fa-redo"></i> Resubmit Task
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php else: ?>
                        <!-- First time submission -->
                        <div class="submission-section">
                            <h3 class="section-title">
                                <i class="fas fa-upload"></i> Submit Your Work
                            </h3>
                            <div class="upload-area">
                                <form action="submit_requirement.php" method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                    
                                    <div class="form-group">
                                        <label for="task_file">Upload File (PDF, DOC, DOCX) *</label>
                                        <input type="file" name="task_file" id="task_file" required 
                                               accept=".pdf,.doc,.docx"
                                               style="width: 100%; padding: 12px; border: 1px solid #ced4da; border-radius: 6px; background: white; font-size: 0.95rem;">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="notes">Notes (Optional)</label>
                                        <textarea name="notes" id="notes" 
                                                  placeholder="Add any notes or comments about your submission..."
                                                  style="width: 100%; padding: 12px; border: 1px solid #ced4da; border-radius: 6px; font-size: 0.95rem; min-height: 120px; resize: vertical;"></textarea>
                                    </div>
                                    
                                    <!-- ✅ Checkbox for marking as final submission -->
                                    <div class="form-group" style="margin: 20px 0;">
                                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                            <input type="checkbox" name="is_final" value="1" 
                                                   style="width: 18px; height: 18px; cursor: pointer;">
                                            <span style="font-weight: 500; color: #2c3e50;">
                                                Mark as Final Submission
                                                <small style="display: block; color: #6c757d; font-weight: normal; margin-top: 4px;">
                                                    Check this box only when you're submitting your final version. 
                                                    Leave unchecked for draft submissions.
                                                </small>
                                            </span>
                                        </label>
                                    </div>
                                    
                                    <button type="submit" class="btn-primary">
                                        <i class="fas fa-paper-plane"></i> Submit Task
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if($user_role === 'admin'): ?>
                    <?php if($submission): ?>
                        <!-- Show faculty submission to admin -->
                        <div class="submission-section">
                            <h3 class="section-title">
                                <i class="fas fa-check-circle"></i> Faculty Submission
                            </h3>
                            <div class="submission-info">
                                <div class="info-item" style="border-left-color: #28a745;">
                                    <div class="info-label">Submitted By</div>
                                    <div class="info-value">
                                        <i class="fas fa-user"></i> 
                                        <?php echo htmlspecialchars($task['faculty_name']); ?>
                                    </div>
                                </div>
                                <div class="info-item" style="border-left-color: #28a745;">
                                    <div class="info-label">Submitted On</div>
                                    <div class="info-value">
                                        <i class="fas fa-calendar-check"></i> 
                                        <?php echo date('F d, Y g:i A', strtotime($submission['submission_date'])); ?>
                                    </div>
                                </div>
                                <div class="info-item" style="border-left-color: #28a745;">
                                    <div class="info-label">File Name</div>
                                    <div class="info-value">
                                        <i class="fas fa-file"></i> 
                                        <?php echo htmlspecialchars($submission['file_name']); ?>
                                    </div>
                                </div>
                                <div class="info-item" style="border-left-color: #28a745;">
                                    <div class="info-label">Submission Type</div>
                                    <div class="info-value">
                                        <?php if($submission['is_final'] == 1): ?>
                                            <span style="color: #28a745; font-weight: 600;">
                                                <i class="fas fa-check-double"></i> Final Submission
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #ffc107; font-weight: 600;">
                                                <i class="fas fa-pencil-alt"></i> Draft
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if(!empty($submission['comments'])): ?>
                                <div class="info-item" style="border-left-color: #28a745; grid-column: 1 / -1;">
                                    <div class="info-label">Faculty Notes</div>
                                    <div class="info-value">
                                        <?php echo nl2br(htmlspecialchars($submission['comments'])); ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div style="margin-top: 16px;">
                                <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" 
                                   download class="btn-secondary" style="display: inline-block; text-decoration: none;">
                                    <i class="fas fa-download"></i> Download Submission
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="custom-message-box" style="background: #fff3cd; border-left-color: #ffc107;">
                            <div class="label" style="color: #856404;">
                                <i class="fas fa-exclamation-triangle"></i> No Submission Yet
                            </div>
                            <div class="message" style="color: #856404;">
                                The faculty member has not submitted this task yet.
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <div class="admin-actions">
                        <h3><i class="fas fa-tools"></i> Admin Actions</h3>
                        <button onclick="if(confirm('Are you sure you want to delete this task?')) window.location.href='delete_task.php?id=<?php echo $task['id']; ?>'" class="btn-danger">
                            <i class="fas fa-trash"></i> Delete Task
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Back Button -->
        <div class="back-button-container">
            <a href="<?php echo $back_href; ?>" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back to <?php echo $back_label; ?>
            </a>
        </div>
    </div>
</body>
</html>

<?php
mysqli_close($conn);
?>