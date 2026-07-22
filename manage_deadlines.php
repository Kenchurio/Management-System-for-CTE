<?php
require_once 'session_config.php';
include("database.php");

// Check if user is logged in and is secretary
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}
if(!in_array($_SESSION["role"] ?? '', ['admin', 'secretary'])){
    header("Location: dashboard.php");
    exit();
}
$user_role = $_SESSION["role"];

// Handle delete (POST only + CSRF to prevent CSRF attacks)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['delete_message'] = "Invalid request. Please try again.";
        header("Location: manage_deadlines.php");
        exit();
    }
    $delete_id = intval($_POST['delete_id']);
    $del_stmt = $conn->prepare("DELETE FROM requirements_deadlines WHERE id = ?");
    $del_stmt->bind_param("i", $delete_id);
    if ($del_stmt->execute()) {
        $_SESSION['delete_message'] = "Deadline deleted successfully!";
    }
    $del_stmt->close();
    header("Location: manage_deadlines.php");
    exit();
}

// Handle group delete (POST only + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_group_id'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['delete_message'] = "Invalid request. Please try again.";
        header("Location: manage_deadlines.php");
        exit();
    }
    $group_id = intval($_POST['delete_group_id']);
    $del_stmt = $conn->prepare("DELETE FROM deadline_requirement_groups WHERE id = ?");
    $del_stmt->bind_param("i", $group_id);
    if ($del_stmt->execute()) {
        $_SESSION['delete_message'] = "Deadline group deleted successfully!";
    }
    $del_stmt->close();
    header("Location: manage_deadlines.php");
    exit();
}

// Get messages from session
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : '';
$delete_message = isset($_SESSION['delete_message']) ? $_SESSION['delete_message'] : '';

// Clear messages after reading
unset($_SESSION['success_message']);
unset($_SESSION['delete_message']);

$selected_year = isset($_GET['year']) ? mysqli_real_escape_string($conn, $_GET['year']) : '';
$selected_semester = isset($_GET['semester']) ? mysqli_real_escape_string($conn, $_GET['semester']) : '';

// Build where clause
$where_conditions = [];

if (!empty($selected_year)) {
    $where_conditions[] = "drg.academic_year = '$selected_year'";
}
if (!empty($selected_semester)) {
    $where_conditions[] = "drg.semester = '$selected_semester'";
}

$where_clause = !empty($where_conditions) 
    ? "WHERE " . implode(" AND ", $where_conditions) 
    : "";


// FIXED: Fetch deadline groups with submission status
$group_query = "
    SELECT 
        drg.*,
        COUNT(DISTINCT rd.id) as total_requirements,
        COUNT(DISTINCT CASE WHEN fs.status = 'approved' THEN rd.id END) as approved_requirements
    FROM deadline_requirement_groups drg
    LEFT JOIN requirements_deadlines rd ON drg.id = rd.group_id
    LEFT JOIN faculty_submissions fs ON rd.id = fs.requirement_id AND fs.submission_type = 'requirement'
    $where_clause
    GROUP BY drg.id
    ORDER BY
        (drg.deadline_date < CURDATE()) ASC,
        CASE
            WHEN COUNT(DISTINCT CASE WHEN fs.status = 'approved' THEN rd.id END) = 0 THEN 0
            WHEN COUNT(DISTINCT CASE WHEN fs.status = 'approved' THEN rd.id END) < COUNT(DISTINCT rd.id) THEN 1
            ELSE 2
        END ASC,
        drg.deadline_date ASC
";
$group_result = mysqli_query($conn, $group_query);

// Generate academic years for filter
$current_year = date('Y');
$current_month = date('n');
$base_year = ($current_month >= 7) ? $current_year : $current_year - 1;

$academic_years = [];
for($i = -2; $i <= 5; $i++) {
    $start_year = $base_year + $i;
    $end_year = $start_year + 1;
    $academic_years[] = "{$start_year}-{$end_year}";
}

$default_year = "{$base_year}-" . ($base_year + 1);

// Read current active semester from settings
$conn->query("
    CREATE TABLE IF NOT EXISTS settings (
        setting_key   VARCHAR(100) PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at    DATETIME NOT NULL
    )
");
$active_setting = $conn->query("SELECT setting_value, updated_at FROM settings WHERE setting_key = 'active_semester'")->fetch_assoc();
$active_year_set     = '';
$active_semester_set = '';
$active_updated_at   = '';
if ($active_setting) {
    $dec = json_decode($active_setting['setting_value'], true);
    $active_year_set     = $dec['academic_year'] ?? '';
    $active_semester_set = $dec['semester']      ?? '';
    $active_updated_at   = $active_setting['updated_at'];
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png"  sizes="192x192" href="assets/images/android-chrome-192x192.png">
    <link rel="icon" type="image/png"  sizes="512x512" href="assets/images/android-chrome-512x512.png">
    <link rel="icon" type="image/png" href="assets/images/favicon-32x32.png" sizes="32x32">
    <link rel="icon" type="image/png" href="assets/images/favicon-16x16.png" sizes="16x16">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
    <link rel="stylesheet" href="manage_deadlines.css">
    <title>Manage Deadlines</title>
</head>
<body>
    <!-- Success/Delete Messages -->
    <?php if(!empty($success_message)): ?>
        <div class="alert alert-success">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                <polyline points="22 4 12 14.01 9 11.01"></polyline>
            </svg>
            <?php echo htmlspecialchars($success_message); ?>
        </div>
    <?php endif; ?>
    
    <?php if(!empty($delete_message)): ?>
        <div class="alert alert-success">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                <polyline points="22 4 12 14.01 9 11.01"></polyline>
            </svg>
            <?php echo htmlspecialchars($delete_message); ?>
        </div>
    <?php endif; ?>

    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle" id="mobileMenuToggle">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"></line>
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <line x1="3" y1="18" x2="21" y2="18"></line>
        </svg>
    </button>

    <div class="manage-deadlines-container">
    <?php $nav_active = 'manage-deadlines'; include 'nav_sidebar.php'; ?>

    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle" id="mobileMenuToggle">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"></line>
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <line x1="3" y1="18" x2="21" y2="18"></line>
        </svg>
    </button>

    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header">
            <div>
                <h1>Manage Requirement Deadlines</h1>
                <p>View and manage requirement deadlines by academic year and semester</p>
            </div>
            <a href="add_deadline.php" class="btn btn-primary">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5" y1="12" x2="19" y2="12"/>
                </svg>
                Add New Requirement 
            </a>
        </div>


        <!-- Active Semester Card -->
        <div class="filter-card" style="margin-bottom: 16px;">
            <div class="filter-header">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                </svg>
                <h3>Active Semester for Dashboard Chart</h3>
            </div>

            <?php if ($active_year_set && $active_semester_set): ?>
                <div style="margin-bottom:14px; padding:10px 14px; background:#eff6ff; border-radius:8px; border:1px solid #bfdbfe; font-size:13px; color:#1e40af; display:flex; align-items:center; gap:8px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    Currently showing: <strong><?php echo htmlspecialchars($active_year_set); ?> &mdash; <?php echo htmlspecialchars($active_semester_set); ?> Semester</strong>
                    &nbsp;<span style="color:#64748b; font-size:12px;">Last updated: <?php echo date('M d, Y g:i A', strtotime($active_updated_at)); ?></span>
                </div>
            <?php else: ?>
                <div style="margin-bottom:14px; padding:10px 14px; background:#fef9c3; border-radius:8px; border:1px solid #fde68a; font-size:13px; color:#92400e; display:flex; align-items:center; gap:8px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    No active semester set yet. The dashboard chart will not display data until you set one.
                </div>
            <?php endif; ?>

            <div class="filter-controls" id="activeSemesterForm">
                <select id="activeSemYear" class="filter-select">
                    <option value="">Select Academic Year</option>
                    <?php foreach($academic_years as $year): ?>
                        <option value="<?php echo htmlspecialchars($year); ?>" <?php echo ($year === $active_year_set) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($year); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="activeSemSemester" class="filter-select">
                    <option value="">Select Semester</option>
                    <option value="1st"     <?php echo ($active_semester_set === '1st')     ? 'selected' : ''; ?>>1st Semester</option>
                    <option value="2nd"     <?php echo ($active_semester_set === '2nd')     ? 'selected' : ''; ?>>2nd Semester</option>
                </select>

                <button type="button" class="btn btn-primary" id="setActiveSemBtn">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    Set as Active
                </button>
            </div>

            <div id="activeSemMsg" style="display:none; margin-top:10px; padding:8px 14px; border-radius:8px; font-size:13px;"></div>
        </div>

        <!-- Filter Section -->
        <div class="filter-card">
            <div class="filter-header">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
                </svg>
                <h3>Filter Deadlines</h3>
            </div>
            <form method="GET" action="" class="filter-controls">
                <select name="year" class="filter-select">
                    <option value="">All Academic Years</option>
                    <?php foreach($academic_years as $year): ?>
                        <option value="<?php echo htmlspecialchars($year); ?>" <?php echo ($year == $selected_year) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($year); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <select name="semester" class="filter-select">
                    <option value="">All Semesters</option>
                    <option value="1st"     <?php echo ($selected_semester == '1st')     ? 'selected' : ''; ?>>1st Semester</option>
                    <option value="2nd"     <?php echo ($selected_semester == '2nd')     ? 'selected' : ''; ?>>2nd Semester</option>
                </select>
                
                <button type="submit" class="btn btn-filter">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="m21 21-4.35-4.35"></path>
                    </svg>
                    Apply Filter
                </button>
                
                <?php if(!empty($selected_year) || !empty($selected_semester)): ?>
                    <a href="manage_deadlines.php" class="btn btn-clear">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Deadline Groups -->
        <div class="deadlines-grid">
            <?php 
            if(mysqli_num_rows($group_result) > 0) {
                while($group = mysqli_fetch_assoc($group_result)) {
                    // Fetch requirements for this group
                    $group_id = $group['id'];
                    $req_query = "SELECT * FROM requirements_deadlines WHERE group_id = $group_id ORDER BY (deadline_date < CURDATE() AND status NOT IN ('completed','approved')) DESC, (status = 'rejected') DESC, (status = 'pending') DESC, (status = 'approved') DESC, requirement_name ASC";
                    $req_result = mysqli_query($conn, $req_query);
                    $req_count = mysqli_num_rows($req_result);
                    
                    // FIXED: Determine dynamic status based on approvals
                    $total_reqs = (int)$group['total_requirements'];
                    $approved_reqs = (int)$group['approved_requirements'];
                    
                    if ($total_reqs > 0 && $approved_reqs >= $total_reqs) {
                        $dynamic_status = 'completed';
                    } elseif ($approved_reqs > 0) {
                        $dynamic_status = 'in-progress';
                    } else {
                        $dynamic_status = 'pending';
                    }
            ?>
            <div class="deadline-card">
                <div class="card-header">
                    <div class="card-title-row">
                        <h3 class="deadline-date"><?php echo date('F d, Y', strtotime($group['deadline_date'])); ?></h3>
                        <button class="btn-icon btn-icon-delete" 
                                onclick="confirmDelete(<?php echo $group['id']; ?>, '<?php echo addslashes($selected_year); ?>', '<?php echo addslashes($selected_semester); ?>')">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="3 6 5 6 21 6"/>
                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                            </svg>
                        </button>
                    </div>
                    
                    <div class="card-badges">
                        <span class="badge badge-year"><?php echo htmlspecialchars($group['academic_year']); ?></span>
                        <span class="badge badge-semester"><?php echo htmlspecialchars($group['semester']); ?> Semester</span>
                        <span class="badge badge-status badge-<?php echo $dynamic_status; ?>">
                            <?php echo ucfirst(str_replace('-', ' ', $dynamic_status)); ?>
                        </span>
                    </div>
                    
                    <?php if(!empty($group['description'])): ?>
                        <p class="card-description"><?php echo htmlspecialchars($group['description']); ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="card-stats">
                    <div class="stat-item">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z"></path>
                        </svg>
                        <span><strong><?php echo $req_count; ?></strong> Requirement<?php echo $req_count != 1 ? 's' : ''; ?></span>
                    </div>
                    
                    <?php if ($total_reqs > 0): ?>
                    <div class="stat-item stat-approved">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                        <span><strong><?php echo $approved_reqs; ?>/<?php echo $total_reqs; ?></strong> Approved</span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="requirements-list">
                    <?php 
                    if($req_count > 0) {
                        while($req = mysqli_fetch_assoc($req_result)) {
                    ?>
                        <div class="requirement-item">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="9 11 12 14 22 4"></polyline>
                                <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                            </svg>
                            <span><?php echo htmlspecialchars($req['requirement_name']); ?></span>
                        </div>
                    <?php 
                        }
                    } else {
                        echo '<p class="no-requirements">No requirements in this group</p>';
                    }
                    ?>
                </div>
            </div>
            <?php 
                }
            } else {
            ?>
            <div class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <h3>No Deadlines Found</h3>
                <p>Click "Add New Requirement" to create one.</p>
            </div>
            <?php } ?>
        </div>
    </div>

    <script>
    // Auto-hide alerts after 3 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            alert.style.transition = "opacity 0.5s ease";
            alert.style.opacity = "0";
            setTimeout(() => {
                alert.remove();
            }, 500);
        });
    }, 3000);

    // Mobile menu toggle
    const mobileMenuToggle = document.getElementById('mobileMenuToggle');
    const sidebar = document.getElementById('sidebar');

    if (mobileMenuToggle && sidebar) {
        mobileMenuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(e.target) && !mobileMenuToggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
    }

    // Confirm delete function
    function confirmDelete(groupId, selectedYear, selectedSemester) {
        if (confirm('Are you sure you want to delete this deadline group and all its requirements?')) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'manage_deadlines.php';
            const fields = {
                'delete_group_id': groupId,
                'csrf_token': '<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>'
            };
            if (selectedYear) fields['year'] = selectedYear;
            if (selectedSemester) fields['semester'] = selectedSemester;
            for (const [name, value] of Object.entries(fields)) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            }
            document.body.appendChild(form);
            form.submit();
        }
    }
    </script>

    <script>
(function() {
    const STORAGE_KEY = 'deadlines_per_page';
    let perPage = parseInt(localStorage.getItem(STORAGE_KEY)) || 6;
    let currentPage = 1;
    let allCards = [];

    function init() {
        const grid = document.querySelector('.deadlines-grid');
        if (!grid) return;

        allCards = Array.from(grid.querySelectorAll('.deadline-card'));
        if (allCards.length === 0) return;

        // ── Meta bar — inject BEFORE the grid ──
        const meta = document.createElement('div');
        meta.className = 'deadlines-meta';
        meta.innerHTML = `
            <span class="deadlines-meta-label" id="deadlineLabel"></span>
            <div class="per-page-wrap">
                <span class="per-page-label">Show:</span>
                <select class="per-page-select" id="perPageSelect">
                    <option value="3">3 per page</option>
                    <option value="6">6 per page</option>
                    <option value="9">9 per page</option>
                    <option value="999">All</option>
                </select>
            </div>
        `;
        grid.parentNode.insertBefore(meta, grid);

        // ── Pagination — inject AFTER the grid ──
        const pag = document.createElement('div');
        pag.id = 'paginationWrapper';
        pag.className = 'pagination-wrapper';
        pag.style.display = 'none';
        grid.parentNode.insertBefore(pag, grid.nextSibling);

        // Set saved value
        const sel = document.getElementById('perPageSelect');
        if (sel) {
            sel.value = String(perPage);
            sel.addEventListener('change', function () {
                perPage = parseInt(this.value);
                localStorage.setItem(STORAGE_KEY, perPage);
                currentPage = 1;
                render();
            });
        }

        render();
    }

    function render() {
        const total      = allCards.length;
        const totalPages = perPage >= 999 ? 1 : Math.ceil(total / perPage);
        currentPage      = Math.max(1, Math.min(currentPage, totalPages || 1));

        const start = perPage >= 999 ? 0 : (currentPage - 1) * perPage;
        const end   = perPage >= 999 ? total : Math.min(start + perPage, total);

        allCards.forEach((c, i) => {
            c.style.display = (i >= start && i < end) ? '' : 'none';
        });

        // Label
        const label = document.getElementById('deadlineLabel');
        if (label) {
            label.innerHTML = total === 0
                ? 'No deadlines found'
                : `Showing <strong>${start + 1}–${end}</strong> of <strong>${total}</strong> deadline groups`;
        }

        // Pagination bar
        const pag = document.getElementById('paginationWrapper');
        if (!pag) return;

        if (totalPages <= 1) {
            pag.style.display = 'none';
            return;
        }
        pag.style.display = 'flex';

        const prevDisabled = currentPage === 1 ? 'disabled' : '';
        const nextDisabled = currentPage === totalPages ? 'disabled' : '';

        let pageButtons = '';
        getPageRange(currentPage, totalPages).forEach(p => {
            if (p === '...') {
                pageButtons += `<span class="page-btn disabled" style="cursor:default;pointer-events:none;">…</span>`;
            } else {
                pageButtons += `<button class="page-btn${p === currentPage ? ' active' : ''}" onclick="goPage(${p})">${p}</button>`;
            }
        });

        pag.innerHTML = `
            <span class="pagination-info">
                Page <strong>${currentPage}</strong> of <strong>${totalPages}</strong>
            </span>
            <div class="pagination-controls">
                <button class="page-btn ${prevDisabled}" onclick="goPage(${currentPage - 1})">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="15 18 9 12 15 6"/>
                    </svg>
                </button>
                ${pageButtons}
                <button class="page-btn ${nextDisabled}" onclick="goPage(${currentPage + 1})">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="9 18 15 12 9 6"/>
                    </svg>
                </button>
            </div>
        `;
    }

    function getPageRange(cur, total) {
        if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
        if (cur <= 4)          return [1, 2, 3, 4, 5, '...', total];
        if (cur >= total - 3)  return [1, '...', total-4, total-3, total-2, total-1, total];
        return [1, '...', cur - 1, cur, cur + 1, '...', total];
    }

    window.goPage = function (p) {
        const totalPages = perPage >= 999 ? 1 : Math.ceil(allCards.length / perPage);
        if (p < 1 || p > totalPages) return;
        currentPage = p;
        render();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    // Run after DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>


<script>
document.getElementById('setActiveSemBtn')?.addEventListener('click', function() {
    const year     = document.getElementById('activeSemYear').value;
    const semester = document.getElementById('activeSemSemester').value;
    const msgBox   = document.getElementById('activeSemMsg');

    if (!year || !semester) {
        msgBox.style.display = 'block';
        msgBox.style.background = '#fef2f2';
        msgBox.style.border = '1px solid #fecaca';
        msgBox.style.color = '#991b1b';
        msgBox.textContent = 'Please select both an academic year and a semester.';
        return;
    }

    const btn = this;
    btn.disabled = true;
    btn.textContent = 'Saving…';

    const form = new FormData();
    form.append('academic_year', year);
    form.append('semester', semester);
    form.append('csrf_token', '<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>');

    fetch('set_active_semester.php', { method: 'POST', body: form })
        .then(r => r.json())
        .then(data => {
            msgBox.style.display = 'block';
            if (data.success) {
                msgBox.style.background = '#f0fdf4';
                msgBox.style.border = '1px solid #bbf7d0';
                msgBox.style.color = '#166534';
                msgBox.textContent = '✓ ' + data.message + ' The dashboard chart will now show this semester.';
                // Refresh page after 1.5s so the status badge updates
                setTimeout(() => location.reload(), 1500);
            } else {
                msgBox.style.background = '#fef2f2';
                msgBox.style.border = '1px solid #fecaca';
                msgBox.style.color = '#991b1b';
                msgBox.textContent = '✗ ' + data.message;
                btn.disabled = false;
                btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Set as Active`;
            }
        })
        .catch(() => {
            msgBox.style.display = 'block';
            msgBox.style.background = '#fef2f2';
            msgBox.style.border = '1px solid #fecaca';
            msgBox.style.color = '#991b1b';
            msgBox.textContent = 'Network error. Please try again.';
            btn.disabled = false;
        });
});
</script>

</body>
</html>

<?php mysqli_close($conn); ?>