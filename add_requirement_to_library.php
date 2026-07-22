<?php
/**
 * add_requirement_to_library.php  (REDESIGNED)
 *
 * CHANGES FROM ORIGINAL:
 *  - Removed user-selectable SA category dropdown
 *  - SA key is now auto-mapped from requirement name via IPCR_REQUIREMENT_MAP
 *  - Weight is now fixed per SA (no user input for weight)
 *  - Only requirements that exist in IPCR_REQUIREMENT_MAP are allowed
 */

require_once 'session_config.php';
require_once 'ipcr_rating_helper.php';
include("database.php");

header('Content-Type: application/json');

if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"] ?? '', ['admin', 'secretary'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
        exit();
    }

    $requirement_name = isset($_POST['requirement_name']) ? trim($_POST['requirement_name']) : '';

    if (empty($requirement_name)) {
        echo json_encode(['success' => false, 'message' => 'Requirement name is required']);
        exit();
    }

    // Auto-resolve SA mapping (no user-selected category needed)
    $sa_info  = IPCR_REQUIREMENT_MAP[$requirement_name] ?? null;
    $sa_key   = $sa_info ? $sa_info['sub']  : null;   // e.g. "SA1", "SA2", "SA4", "SA5"
    $sa_group = $sa_info ? $sa_info['sa']   : null;   // e.g. "SA1"
    // Derive legacy category string from sa_group for backward compatibility
    $category_map = [
        'SA1' => 'SA1_instructional_materials',
        'SA2' => 'SA2_classroom_instruction',
        'SA4' => 'SA4_assessment',
        'SA5' => 'SA5_flag_raising',
    ];
    $category = $sa_group ? ($category_map[$sa_group] ?? null) : null;
    $weight   = $sa_group ? ((IPCR_SA_WEIGHTS[$sa_group] ?? 0) * 100) : null; // store as percent (e.g. 15.00)
    // SA1 and SA4 require one submission per course taught; SA2/SA5 are single per semester
    $is_per_course = in_array($sa_group, ['SA1', 'SA4']) ? 1 : 0;

    // Check duplicate
    $check = $conn->prepare("SELECT id FROM requirement_library WHERE requirement_name = ?");
    $check->bind_param("s", $requirement_name);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'This requirement already exists in the library']);
        $check->close();
        exit();
    }
    $check->close();

    // Insert with auto-resolved SA
    $insert = $conn->prepare("INSERT INTO requirement_library (requirement_name, sa_key, category, weight, is_per_course, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    $insert->bind_param("sssdi", $requirement_name, $sa_key, $category, $weight, $is_per_course);

    if ($insert->execute()) {
        $new_id = $insert->insert_id;
        echo json_encode([
            'success'          => true,
            'id'               => $new_id,
            'name'             => $requirement_name,
            'sa_key'           => $sa_key,
            'sa_label'         => $sa_info ? $sa_info['label'] : null,
            'category'         => $category,
            'weight'           => $weight,
            'is_per_course'    => $is_per_course,
            'message'          => 'Requirement added to library successfully',
        ]);
    } else {
        error_log('add_requirement_to_library DB error: ' . $conn->error);
        echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again.']);
    }
    $insert->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

mysqli_close($conn);
?>