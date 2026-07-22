<?php
require_once 'session_config.php';
include("database.php");

// Check if the user is logged in and is faculty
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Fetch user info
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
    // User not found — force logout
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}

$stmt->close();

// Only faculty can access this page
if($user_role !== 'faculty') {
    header("Location: dashboard.php");
    exit;
}

// Check if requirement ID is provided
if(!isset($_GET['id'])){
    header("Location: faculty_view_all_requirements.php");
    exit;
}

$requirement_id = intval($_GET['id']);

// Pick up the course number (1-based); default to 1
$course_number = isset($_GET['course']) ? max(1, intval($_GET['course'])) : 1;

// Fetch requirement details
$req_stmt = $conn->prepare("SELECT * FROM requirements_deadlines WHERE id = ?");
$req_stmt->bind_param("i", $requirement_id);
$req_stmt->execute();
$req_result = $req_stmt->get_result();

if($req_result->num_rows == 0) {
    header("Location: faculty_view_all_requirements.php");
    exit;
}

$requirement = $req_result->fetch_assoc();
$req_stmt->close();

// Check if faculty already has a submission for this specific course number
$sub_stmt = $conn->prepare("SELECT * FROM faculty_submissions WHERE requirement_id = ? AND faculty_id = ? AND course_number = ? AND submission_type = 'requirement'");
$sub_stmt->bind_param("isi", $requirement_id, $faculty_id, $course_number);
$sub_stmt->execute();
$sub_result = $sub_stmt->get_result();
$existing_submission = $sub_result->fetch_assoc();
$sub_stmt->close();

$is_resubmit = !empty($existing_submission);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard.css">
    <title>NotiFi - Submit Requirement</title>
    <style>
        .submit-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .submit-header {
            margin-bottom: 32px;
            padding-bottom: 24px;
            border-bottom: 2px solid #e2e8f0;
        }

        .submit-header h2 {
            font-size: 24px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 8px;
        }

        .submit-header p {
            color: #64748b;
            font-size: 14px;
        }

        .requirement-info-box {
            background: #f8fafc;
            border-left: 4px solid #3b82f6;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 32px;
        }

        .requirement-info-box h3 {
            font-size: 18px;
            font-weight: 600;
            color: #0f172a;
            margin-bottom: 12px;
        }

        .requirement-info-box p {
            color: #475569;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 16px;
        }

        .deadline-info {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
        }

        .deadline-info svg {
            color: #3b82f6;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
            margin-bottom: 8px;
        }

        .form-label.required::after {
            content: " *";
            color: #ef4444;
        }

        .file-upload-area {
            border: 2px dashed #cbd5e1;
            border-radius: 12px;
            padding: 32px;
            text-align: center;
            background: #f8fafc;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .file-upload-area:hover {
            border-color: #3b82f6;
            background: #eff6ff;
        }

        .file-upload-area.drag-over {
            border-color: #3b82f6;
            background: #dbeafe;
        }

        .file-upload-icon {
            margin-bottom: 16px;
        }

        .file-upload-text {
            font-size: 14px;
            color: #475569;
            margin-bottom: 8px;
        }

        .file-upload-hint {
            font-size: 12px;
            color: #94a3b8;
        }

        .file-input {
            display: none;
        }

        .selected-file {
            display: none;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 16px;
            margin-top: 16px;
            align-items: center;
            gap: 12px;
        }

        .selected-file.show {
            display: flex;
        }

        .file-icon {
            width: 40px;
            height: 40px;
            background: #dbeafe;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .file-info {
            flex: 1;
        }

        .file-name {
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
            margin-bottom: 4px;
        }

        .file-size {
            font-size: 12px;
            color: #64748b;
        }

        .remove-file {
            background: #fee2e2;
            color: #dc2626;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .remove-file:hover {
            background: #fecaca;
        }

        .form-textarea {
            width: 100%;
            min-height: 120px;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            resize: vertical;
            transition: all 0.2s ease;
        }

        .form-textarea:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .form-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            padding-top: 24px;
            border-top: 1px solid #e2e8f0;
        }

        .btn {
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            border: none;
        }

        .btn-primary {
            background: #3b82f6;
            color: white;
        }

        .btn-primary:hover {
            background: #2563eb;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }

        .btn-primary:disabled {
            background: #cbd5e1;
            cursor: not-allowed;
            transform: none;
        }

        .btn-secondary {
            background: #f1f5f9;
            color: #475569;
        }

        .btn-secondary:hover {
            background: #e2e8f0;
        }

        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-warning {
            background: #fef3c7;
            border-left: 4px solid #f59e0b;
            color: #92400e;
        }

        .existing-submission-info {
            background: #eff6ff;
            border-left: 4px solid #3b82f6;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
        }

        .existing-submission-info h4 {
            font-size: 14px;
            font-weight: 600;
            color: #1e40af;
            margin-bottom: 8px;
        }

        .existing-submission-info p {
            font-size: 13px;
            color: #1e3a8a;
            margin-bottom: 12px;
        }

        .existing-file-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 12px;
            background: white;
            border-radius: 6px;
            color: #3b82f6;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .existing-file-link:hover {
            background: #dbeafe;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php $nav_active = 'my-requirements'; include 'nav_sidebar.php'; ?>

        <header class="welcome-header">
            <h1><?php echo $is_resubmit ? 'Resubmit' : 'Submit'; ?> Requirement</h1>
            <span class="welcome-subtitle">Upload your requirement submission</span>    
        </header>

        <main class="main-content">
            <div class="submit-container">
                <div class="submit-header">
                    <h2><?php echo htmlspecialchars($requirement['requirement_name']); ?></h2>
                    <p><?php 
                        $course_label = $course_number > 1 ? " — Course $course_number" : (isset($_GET['course']) ? " — Course $course_number" : "");
                        echo ($is_resubmit ? 'Update your previous submission' : 'Submit your work for this requirement') . $course_label; 
                    ?></p>
                </div>

                <?php if($is_resubmit && $existing_submission['status'] == 'rejected'): ?>
                <div class="alert alert-warning">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                        <line x1="12" y1="9" x2="12" y2="13"/>
                        <line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                    <div>
                        <strong>Previous submission was rejected.</strong> Please review the feedback and resubmit.
                        <?php if(!empty($existing_submission['admin_feedback'])): ?>
                        <br><em>Feedback: <?php echo htmlspecialchars($existing_submission['admin_feedback']); ?></em>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if($is_resubmit): ?>
                <div class="existing-submission-info">
                    <h4>Current Submission</h4>
                    <p>Submitted on: <?php echo date('F d, Y', strtotime($existing_submission['submission_date'])); ?></p>
                    <?php if(!empty($existing_submission['file_path'])): ?>
                    <a href="<?php echo htmlspecialchars($existing_submission['file_path']); ?>" class="existing-file-link" target="_blank">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        View Current File
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="requirement-info-box">
                    <h3>Requirement Details</h3>
                    <?php if(!empty($requirement['description'])): ?>
                    <p><?php echo nl2br(htmlspecialchars($requirement['description'])); ?></p>
                    <?php endif; ?>
                    <div class="deadline-info">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        Deadline: <?php echo date('F d, Y', strtotime($requirement['deadline_date'])); ?>
                    </div>
                </div>

                <form action="process_submission.php" method="POST" enctype="multipart/form-data" id="submitForm">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="requirement_id" value="<?php echo $requirement_id; ?>">
                    <input type="hidden" name="course_number" value="<?php echo $course_number; ?>">
                    
                    <div class="form-group">
                        <label class="form-label required">Upload File</label>
                        <div class="file-upload-area" id="fileUploadArea">
                            <div class="file-upload-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="17 8 12 3 7 8"/>
                                    <line x1="12" y1="3" x2="12" y2="15"/>
                                </svg>
                            </div>
                            <div class="file-upload-text">
                                <strong>Click to upload</strong> or drag and drop
                            </div>
                            <div class="file-upload-hint">
                                PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, ZIP, RAR, JPG, PNG (Max 10MB)
                            </div>
                        </div>
                        <input type="file" name="requirement_file" id="fileInput" class="file-input" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.rar,.jpg,.jpeg,.png" required>
                        
                        <div class="selected-file" id="selectedFile">
                            <div class="file-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#3b82f6" stroke-width="2">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                </svg>
                            </div>
                            <div class="file-info">
                                <div class="file-name" id="fileName"></div>
                                <div class="file-size" id="fileSize"></div>
                            </div>
                            <button type="button" class="remove-file" id="removeFile">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <line x1="18" y1="6" x2="6" y2="18"/>
                                    <line x1="6" y1="6" x2="18" y2="18"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="notes">Additional Notes (Optional)</label>
                        <textarea name="notes" id="notes" class="form-textarea" placeholder="Add any notes or comments about your submission..."><?php echo $is_resubmit ? htmlspecialchars($existing_submission['notes']) : ''; ?></textarea>
                    </div>

                    <div class="form-actions">
                        <a href="faculty_view_all_requirements.php" class="btn btn-secondary">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M19 12H5M12 19l-7-7 7-7"/>
                            </svg>
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" y1="3" x2="12" y2="15"/>
                            </svg>
                            <?php echo $is_resubmit ? 'Resubmit' : 'Submit'; ?> Requirement
                        </button>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script>
        const fileInput = document.getElementById('fileInput');
        const fileUploadArea = document.getElementById('fileUploadArea');
        const selectedFile = document.getElementById('selectedFile');
        const fileName = document.getElementById('fileName');
        const fileSize = document.getElementById('fileSize');
        const removeFile = document.getElementById('removeFile');
        const submitBtn = document.getElementById('submitBtn');

        // Click to upload
        fileUploadArea.addEventListener('click', () => {
            fileInput.click();
        });

        // Drag and drop
        fileUploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            fileUploadArea.classList.add('drag-over');
        });

        fileUploadArea.addEventListener('dragleave', () => {
            fileUploadArea.classList.remove('drag-over');
        });

        fileUploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            fileUploadArea.classList.remove('drag-over');
            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                handleFileSelect();
            }
        });

        // File input change
        fileInput.addEventListener('change', handleFileSelect);

        function handleFileSelect() {
            const file = fileInput.files[0];
            if (file) {
                fileName.textContent = file.name;
                fileSize.textContent = formatFileSize(file.size);
                selectedFile.classList.add('show');
                fileUploadArea.style.display = 'none';
            }
        }

        // Remove file
        removeFile.addEventListener('click', () => {
            fileInput.value = '';
            selectedFile.classList.remove('show');
            fileUploadArea.style.display = 'block';
        });

        // Format file size
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }

        // Form validation
        document.getElementById('submitForm').addEventListener('submit', (e) => {
            if (!fileInput.files.length) {
                e.preventDefault();
                alert('Please select a file to upload.');
                return;
            }

            const file = fileInput.files[0];
            const maxSize = 10 * 1024 * 1024; // 10MB

            if (file.size > maxSize) {
                e.preventDefault();
                alert('File size exceeds 10MB. Please choose a smaller file.');
                return;
            }

            // Disable submit button to prevent double submission
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg> Submitting...';
        });
    </script>
</body>
</html>

<?php
$conn->close();
?>