<?php
require_once 'session_config.php';
include("database.php");

header('Content-Type: application/json');

// Check if user is logged in and is admin
if(!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"] ?? '', ['admin', 'secretary'])){
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
        exit();
    }
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID']);
        exit();
    }
    
    // Check if requirement is being used in deadlines
    $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM requirements_deadlines WHERE requirement_library_id = ?");
    $check_stmt->bind_param("i", $id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $row = $check_result->fetch_assoc();
    $check_stmt->close();
    
    if ($row['count'] > 0) {
        echo json_encode([
            'success' => false, 
            'message' => 'Cannot delete: This requirement is used in ' . $row['count'] . ' requirement(s)'
        ]);
        exit();
    }
    
    // Delete from library
    $delete_stmt = $conn->prepare("DELETE FROM requirement_library WHERE id = ?");
    $delete_stmt->bind_param("i", $id);
    
    if ($delete_stmt->execute()) {
        if ($delete_stmt->affected_rows > 0) {
            echo json_encode([
                'success' => true, 
                'message' => 'Requirement deleted successfully'
            ]);
        } else {
            echo json_encode([
                'success' => false, 
                'message' => 'Requirement not found'
            ]);
        }
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'Failed to delete requirement'
        ]);
    }
    $delete_stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

mysqli_close($conn);
?>