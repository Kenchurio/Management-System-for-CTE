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
    $id               = isset($_POST['id'])               ? (int)$_POST['id']                : 0;
    $requirement_name = isset($_POST['requirement_name']) ? trim($_POST['requirement_name'])  : '';
    $category         = isset($_POST['category'])         ? trim($_POST['category'])          : null;
    $weight           = isset($_POST['weight'])           ? (float)$_POST['weight']           : null;

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID']);
        exit();
    }

    if (empty($requirement_name)) {
        echo json_encode(['success' => false, 'message' => 'Requirement name is required']);
        exit();
    }

    // Check if name already exists (excluding current item)
    $check_stmt = $conn->prepare("SELECT id FROM requirement_library WHERE requirement_name = ? AND id != ?");
    $check_stmt->bind_param("si", $requirement_name, $id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'This requirement name already exists']);
        $check_stmt->close();
        exit();
    }
    $check_stmt->close();

    // Update library item with category and weight
    $update_stmt = $conn->prepare("UPDATE requirement_library SET requirement_name = ?, category = ?, weight = ? WHERE id = ?");
    $update_stmt->bind_param("ssdi", $requirement_name, $category, $weight, $id);

    if ($update_stmt->execute()) {
        if ($update_stmt->affected_rows >= 0) {
            echo json_encode([
                'success'  => true,
                'id'       => $id,
                'name'     => $requirement_name,
                'category' => $category,
                'weight'   => $weight
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'No changes made or requirement not found']);
        }
    } else {
        error_log('edit_requirement DB error: ' . $conn->error);
        echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again.']);
    }
    $update_stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

mysqli_close($conn);
?>