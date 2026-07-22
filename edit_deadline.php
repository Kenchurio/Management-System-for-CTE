<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"] ?? '', ['admin', 'secretary'])){
    header("Location: index.php");
    exit();
}

// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get deadline ID - use intval to prevent SQL injection
if(!isset($_GET['id'])) {
    header("Location: manage_deadlines.php");
    exit();
}
$id = intval($_GET['id']);

// Handle form submission
if($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = 'Invalid request. Please try again.';
        header('Location: manage_deadlines.php');
        exit;
    }

    $requirement_name = trim($_POST['requirement_name'] ?? '');
    $deadline_date    = trim($_POST['deadline_date'] ?? '');
    $description      = trim($_POST['description'] ?? '');

    $stmt = $conn->prepare("UPDATE requirements_deadlines SET requirement_name=?, deadline_date=?, description=? WHERE id=?");
    $stmt->bind_param("sssi", $requirement_name, $deadline_date, $description, $id);

    if($stmt->execute()) {
        $stmt->close();
        $_SESSION['success_message'] = "Deadline updated successfully!";
        header("Location: manage_deadlines.php?updated=1");
        exit();
    } else {
        $error_message = "Error updating deadline.";
        $stmt->close();
    }
}

// Fetch existing deadline data
$stmt = $conn->prepare("SELECT * FROM requirements_deadlines WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows == 0) {
    header("Location: manage_deadlines.php");
    exit();
}
$deadline = $result->fetch_assoc();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assign_task.css">
    <link rel="stylesheet" href="form.css">
    <title>Edit Deadline</title>
</head>
<body>
    <div class="form-container">
        <div class="form-card">
            <div class="form-header">
                <h2>Edit Requirement Deadline</h2>
                <p>Update deadline information</p>
            </div>
            
            <?php if(isset($error_message)): ?>
                <div class="alert alert-error">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="15" y1="9" x2="9" y2="15"></line>
                        <line x1="9" y1="9" x2="15" y2="15"></line>
                    </svg>
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="deadline-form">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <div class="form-group">
                    <label for="requirement_name" class="form-label">
                        Requirement Name <span class="required">*</span>
                    </label>
                    <input 
                        type="text" 
                        id="requirement_name" 
                        name="requirement_name" 
                        value="<?php echo htmlspecialchars($deadline['requirement_name']); ?>"
                        required
                        class="form-input"
                        placeholder="e.g., Submit Course Syllabus"
                    >
                </div>
                
                <div class="form-group">
                    <label for="deadline_date" class="form-label">
                        Deadline Date <span class="required">*</span>
                    </label>
                    <input 
                        type="date" 
                        id="deadline_date" 
                        name="deadline_date" 
                        value="<?php echo htmlspecialchars($deadline['deadline_date']); ?>"
                        required
                        class="form-input"
                        min="<?php echo date('Y-m-d'); ?>"
                    >
                </div>
                
                <div class="form-group">
                    <label for="description" class="form-label">Description</label>
                    <textarea 
                        id="description" 
                        name="description" 
                        rows="4" 
                        class="form-textarea"
                        placeholder="Provide detailed description of the requirement"
                    ><?php echo htmlspecialchars($deadline['description']); ?></textarea>
                </div>
                
                <div class="info-box">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
                    </svg>
                    <p><strong>Note:</strong> Status is automatically set to "Pending" and will be marked "Completed" after faculty submit their requirements.</p>
                </div>
                
                <div class="form-actions">
                    <a href="manage_deadlines.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: middle;">
                            <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"></path>
                            <polyline points="17 21 17 13 7 13 7 21"></polyline>
                            <polyline points="7 3 7 8 15 8"></polyline>
                        </svg>
                        Update Deadline
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>