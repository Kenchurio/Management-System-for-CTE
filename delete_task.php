<?php
require_once 'session_config.php';
include("database.php");

// Check if user is logged in and is admin
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION["user_id"];

// Fetch user info including role
$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $user_role = $row['role'];
} else {
    header("Location: dashboard.php");
    exit();
}
$stmt->close();

// Only admin can delete tasks
if($user_role !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Get task ID from URL
if(!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$task_id = intval($_GET['id']);

// Check if this is a POST confirmation (CSRF-protected)
$confirm = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Invalid request. Please try again.";
        header("Location: view_task.php?id=" . $task_id);
        exit();
    }
    $confirm = true;
}

// Fetch task details for display
$task_stmt = $conn->prepare("SELECT * FROM tasks WHERE id = ?");
$task_stmt->bind_param("i", $task_id);
$task_stmt->execute();
$task_result = $task_stmt->get_result();

if($task_result->num_rows === 0) {
    $_SESSION['error_message'] = "Task not found.";
    header("Location: dashboard.php");
    exit();
}

$task = $task_result->fetch_assoc();
$task_stmt->close();

// Check if there are submissions for this task
$sub_stmt = $conn->prepare("SELECT COUNT(*) as submission_count, file_path FROM task_submissions WHERE task_id = ?");
$sub_stmt->bind_param("i", $task_id);
$sub_stmt->execute();
$sub_result = $sub_stmt->get_result();
$submission_data = $sub_result->fetch_assoc();
$has_submission = $submission_data['submission_count'] > 0;
$submission_file = $submission_data['file_path'];
$sub_stmt->close();

// If confirmed, delete the task
if($confirm) {
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Delete associated submissions first (if any)
        if($has_submission) {
            // Delete the file from server
            if(!empty($submission_file) && file_exists($submission_file)) {
                unlink($submission_file);
            }
            
            // Delete submission record
            $del_sub_stmt = $conn->prepare("DELETE FROM task_submissions WHERE task_id = ?");
            $del_sub_stmt->bind_param("i", $task_id);
            $del_sub_stmt->execute();
            $del_sub_stmt->close();
        }
        
        // Delete the task
        $del_task_stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
        $del_task_stmt->bind_param("i", $task_id);
        $del_task_stmt->execute();
        $del_task_stmt->close();
        
        // Commit transaction
        $conn->commit();
        
        $_SESSION['success_message'] = "Task deleted successfully.";
        header("Location: dashboard.php");
        exit();
        
    } catch (Exception $e) {
        // Rollback on error
        $conn->rollback();
        $_SESSION['error_message'] = "Error deleting task: " . $e->getMessage();
        header("Location: view_task.php?id=" . $task_id);
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Delete Task - CTE Department</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background-color: #f5f7fa;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }

        .container {
            max-width: 600px;
            width: 100%;
            background: white;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.1);
        }

        .warning-icon {
            text-align: center;
            margin-bottom: 24px;
        }

        .warning-icon i {
            font-size: 64px;
            color: #dc2626;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.6;
            }
        }

        h1 {
            color: #1e293b;
            text-align: center;
            margin-bottom: 12px;
            font-size: 28px;
        }

        .subtitle {
            color: #64748b;
            text-align: center;
            margin-bottom: 32px;
            font-size: 15px;
        }

        .task-info {
            background-color: #fef2f2;
            border: 1px solid #fecaca;
            border-left: 4px solid #dc2626;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 24px;
        }

        .task-info-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #fecaca;
        }

        .task-info-item:last-child {
            border-bottom: none;
        }

        .task-info-label {
            font-weight: 600;
            color: #991b1b;
        }

        .task-info-value {
            color: #7f1d1d;
        }

        .warning-box {
            background-color: #fff7ed;
            border: 1px solid #fed7aa;
            border-left: 4px solid #f59e0b;
            border-radius: 8px;
            padding: 16px 18px;
            margin-bottom: 24px;
            display: flex;
            align-items: start;
            gap: 12px;
        }

        .warning-box i {
            color: #f59e0b;
            font-size: 20px;
            margin-top: 2px;
        }

        .warning-box-content {
            flex: 1;
        }

        .warning-box strong {
            color: #92400e;
            display: block;
            margin-bottom: 6px;
        }

        .warning-box p {
            color: #92400e;
            margin: 0;
            line-height: 1.5;
        }

        .consequences {
            background-color: #fef2f2;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 24px;
        }

        .consequences h3 {
            color: #991b1b;
            font-size: 16px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .consequences ul {
            list-style: none;
            padding-left: 0;
        }

        .consequences li {
            color: #7f1d1d;
            padding: 6px 0;
            display: flex;
            align-items: start;
            gap: 8px;
        }

        .consequences li i {
            color: #dc2626;
            margin-top: 4px;
        }

        .button-group {
            display: flex;
            gap: 12px;
            margin-top: 32px;
        }

        .delete-task-btn {
            flex: 1;
            padding: 14px 24px;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }

        .delete-task-btn-danger {
            background-color: #dc2626;
            color: white;
        }

        .delete-task-btn-danger:hover {
            background-color: #b91c1c;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }

        .delete-task-btn-secondary {
            background-color: #e2e8f0;
            color: #334155;
        }

        .delete-task-btn-secondary:hover {
            background-color: #cbd5e1;
        }

        @media (max-width: 768px) {
            .container {
                padding: 24px;
            }

            .button-group {
                flex-direction: column-reverse;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="warning-icon">
            <i class="fas fa-exclamation-triangle"></i>
        </div>

        <h1>Delete Task</h1>
        <p class="subtitle">Are you sure you want to delete this task?</p>

        <div class="task-info">
            <div class="task-info-item">
                <span class="task-info-label">Task Title:</span>
                <span class="task-info-value"><?php echo htmlspecialchars($task['title'] ?? 'N/A'); ?></span>
            </div>
            <div class="task-info-item">
                <span class="task-info-label">Faculty:</span>
                <span class="task-info-value"><?php echo htmlspecialchars($task['faculty_name'] ?? 'N/A'); ?></span>
            </div>
            <div class="task-info-item">
                <span class="task-info-label">Program:</span>
                <span class="task-info-value"><?php echo htmlspecialchars($task['program'] ?? 'N/A'); ?></span>
            </div>
            <div class="task-info-item">
                <span class="task-info-label">Due Date:</span>
                <span class="task-info-value"><?php echo isset($task['due_date']) ? date('F d, Y', strtotime($task['due_date'])) : 'N/A'; ?></span>
            </div>
            <div class="task-info-item">
                <span class="task-info-label">Status:</span>
                <span class="task-info-value"><?php echo htmlspecialchars($task['status'] ?? 'N/A'); ?></span>
            </div>
        </div>

        <?php if($has_submission): ?>
        <div class="warning-box">
            <i class="fas fa-exclamation-circle"></i>
            <div class="warning-box-content">
                <strong>Submission Detected</strong>
                <p>This task has an associated faculty submission. Deleting this task will also permanently delete the submitted file.</p>
            </div>
        </div>
        <?php endif; ?>

        <div class="consequences">
            <h3>
                <i class="fas fa-info-circle"></i>
                This action will:
            </h3>
            <ul>
                <li>
                    <i class="fas fa-times-circle"></i>
                    <span>Permanently delete the task from the system</span>
                </li>
                <?php if($has_submission): ?>
                <li>
                    <i class="fas fa-times-circle"></i>
                    <span>Delete all associated submissions and files</span>
                </li>
                <?php endif; ?>
                <li>
                    <i class="fas fa-times-circle"></i>
                    <span>Remove the task from faculty's task list</span>
                </li>
                <li>
                    <i class="fas fa-times-circle"></i>
                    <span><strong>This action cannot be undone</strong></span>
                </li>
            </ul>
        </div>

        <div class="button-group">
            <a href="view_task.php?id=<?php echo $task_id; ?>" class="delete-task-btn delete-task-btn-secondary">
                <i class="fas fa-arrow-left"></i> Cancel
            </a>
            <form method="POST" action="delete_task.php?id=<?php echo $task_id; ?>" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="confirm_delete" value="1">
                <button type="submit" class="delete-task-btn delete-task-btn-danger">
                    <i class="fas fa-trash"></i> Yes, Delete Task
                </button>
            </form>
        </div>
    </div>
</body>
</html>

<?php
mysqli_close($conn);
?>