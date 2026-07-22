<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Fetch user role
$stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    // User not found in DB — force logout
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}
$user_role = $user['role'];

if($user_role !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

// Filter parameters
$program_filter = isset($_GET['program']) ? $_GET['program'] : '';
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'name';

// Get programs
$programs_query = "SELECT DISTINCT program FROM users WHERE role = 'faculty' AND program IS NOT NULL AND program != '' ORDER BY program ASC";
$programs_result = mysqli_query($conn, $programs_query);

// Fetch faculties with requirement-based stats
$faculty_query = "
    SELECT
        u.faculty_id,
        CONCAT(u.firstname, ' ', u.lastname) as faculty_name,
        u.program,
        u.email,

        -- Total requirements applicable to this faculty's program
        (SELECT COUNT(DISTINCT rd2.id)
         FROM requirements_deadlines rd2
         WHERE rd2.program IS NULL OR rd2.program = '' OR rd2.program = u.program
        ) as total_requirements,

        -- Submitted and approved
        COUNT(DISTINCT CASE
            WHEN fs.submission_type = 'requirement' AND fs.status = 'approved' THEN rd.id
        END) as completed_requirements,

        -- Submitted but not yet approved
        COUNT(DISTINCT CASE
            WHEN fs.submission_type = 'requirement' AND fs.status = 'submitted' THEN rd.id
        END) as pending_requirements,

        -- Past deadline and not approved
        COUNT(DISTINCT CASE
            WHEN rd.deadline_date < NOW()
            AND (fs.status IS NULL OR fs.status != 'approved')
            AND (rd.program IS NULL OR rd.program = '' OR rd.program = u.program)
            THEN rd.id
        END) as overdue_requirements

    FROM users u
    LEFT JOIN requirements_deadlines rd
        ON (rd.program IS NULL OR rd.program = '' OR rd.program = u.program)
    LEFT JOIN faculty_submissions fs
        ON u.faculty_id = fs.faculty_id
        AND rd.id = fs.requirement_id
        AND fs.submission_type = 'requirement'
    WHERE u.role = 'faculty'
";

if($program_filter) {
    $faculty_query .= " AND u.program = '" . mysqli_real_escape_string($conn, $program_filter) . "'";
}

$faculty_query .= " GROUP BY u.id, u.faculty_id, u.firstname, u.lastname, u.program, u.email";

$faculties_result = mysqli_query($conn, $faculty_query);

if(!$faculties_result) {
    error_log("faculties_list query failed: " . mysqli_error($conn));
    $_SESSION['error_message'] = 'An error occurred loading faculty data. Please try again.';
    header('Location: dashboard.php');
    exit;
}

// Store faculties in array
$faculties = [];
while($faculty = mysqli_fetch_assoc($faculties_result)) {
    $total = (int)$faculty['total_requirements'];
    $completed = (int)$faculty['completed_requirements'];
    $faculty['completion_rate'] = $total > 0 ? round(($completed / $total) * 100) : 0;
    $faculties[] = $faculty;
}

// Sort faculties
usort($faculties, function($a, $b) use ($sort_by) {
    switch($sort_by) {
        case 'completion':
            return $b['completion_rate'] <=> $a['completion_rate'];
        case 'tasks':
            return $b['total_requirements'] <=> $a['total_requirements'];
        default: // name
            return strcmp($a['faculty_name'], $b['faculty_name']);
    }
});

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
    <link rel="stylesheet" href="dashboard.css">
    <title>NotiFi - Faculty List</title>
    <style>

        /* ── Pagination ── */
.pagination-wrapper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 32px;
    padding: 20px 24px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    border: 1px solid #f1f5f9;
    flex-wrap: wrap;
    gap: 12px;
}
.pagination-info {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.pagination-info strong { color: #0f172a; }
.pagination-controls {
    display: flex;
    align-items: center;
    gap: 6px;
}
.page-btn {
    width: 36px; height: 36px;
    border: 1px solid #e2e8f0;
    background: white;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    color: #64748b;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    transition: all 0.2s;
    text-decoration: none;
}
.page-btn:hover { border-color: #3b82f6; color: #3b82f6; background: #eff6ff; }
.page-btn.active { background: #3b82f6; border-color: #3b82f6; color: white; box-shadow: 0 2px 8px rgba(59,130,246,0.3); }
.page-btn:disabled, .page-btn.disabled { opacity: 0.4; cursor: not-allowed; pointer-events: none; }
.page-btn svg { width: 14px; height: 14px; }
.per-page-select {
    padding: 8px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 500;
    color: #374151;
    background: #f8fafc;
    cursor: pointer;
}
.per-page-select:focus { outline: none; border-color: #3b82f6; }

/* Grid count badge */
.section-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 20px;
    flex-wrap: wrap;
    gap: 12px;
}
.results-label {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.results-label strong { color: #0f172a; }

        .filter-section {
            background: white;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }

        .filter-section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 24px;
        }

        .filter-controls {
            display: flex;
            gap: 16px;
            align-items: center;
            flex-wrap: wrap;
            flex: 1;
        }

        .search-bar-faculty {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 16px;
            min-width: 320px;
            position: relative;
            transition: all 0.3s ease;
            flex: 1;
            max-width: 400px;
        }

        .search-bar-faculty:focus-within {
            background: #fff;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .search-bar-faculty .search-icon {
            color: #94a3b8;
            flex-shrink: 0;
            transition: color 0.3s ease;
        }

        .search-bar-faculty:focus-within .search-icon {
            color: #3b82f6;
        }

        .search-input-faculty {
            border: none;
            background: transparent;
            outline: none;
            font-size: 14px;
            color: #1e293b;
            width: 100%;
            padding-right: 36px;
        }

        .search-input-faculty::placeholder {
            color: #94a3b8;
        }

        .search-input-faculty::-webkit-search-cancel-button {
            display: none;
        }

        .search-input-faculty::-ms-clear {
            display: none;
        }

        .clear-search-faculty {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            padding: 4px;
            display: none;
            align-items: center;
            justify-content: center;
            border-radius: 4px;
            transition: all 0.2s ease;
        }

        .clear-search-faculty:hover {
            color: #ef4444;
            background: #fee2e2;
        }

        .clear-search-faculty.visible {
            display: flex;
        }

        .program-filter {
            padding: 10px 16px;
            border: 1px solid #e2e8f0;
            background: white;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            color: #334155;
            font-weight: 500;
            transition: all 0.2s;
            min-width: 180px;
        }

        .program-filter:hover {
            border-color: #cbd5e1;
        }

        .program-filter:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .sort-controls {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .sort-label {
            font-size: 14px;
            color: #64748b;
            font-weight: 500;
            margin-right: 8px;
        }

        .sort-btn {
            padding: 10px 18px;
            border: 1px solid #e2e8f0;
            background: white;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
            text-decoration: none;
            color: #64748b;
            font-weight: 500;
        }

        .sort-btn:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #334155;
        }

        .sort-btn.active {
            background: #3b82f6;
            color: white;
            border-color: #3b82f6;
            box-shadow: 0 1px 3px rgba(59, 130, 246, 0.3);
        }

        .view-ratings-btn {
            padding: 12px 24px;
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 1px 3px rgba(59, 130, 246, 0.3);
        }

        .view-ratings-btn:hover {
            background: #2563eb;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }

        .view-ratings-btn:active {
            transform: translateY(0);
        }

        .view-ratings-btn svg {
            width: 18px;
            height: 18px;
        }

        .faculties-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
            gap: 20px;
            margin-top: 0;
        }

        .faculty-card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            transition: all 0.3s;
            border: 1px solid #f1f5f9;
        }

        .faculty-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
            border-color: #e2e8f0;
        }

        .faculty-card-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #f1f5f9;
        }

        .faculty-avatar-large {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            font-weight: 700;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
        }

        .faculty-card-info {
            flex: 1;
            min-width: 0;
        }

        .faculty-id-badge {
            display: inline-block;
            background: #eff6ff;
            color: #3b82f6;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .faculty-card-info h3 {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin: 0 0 6px 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .program-badge {
            display: inline-block;
            background: #f1f5f9;
            color: #64748b;
            padding: 4px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
        }

        .faculty-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .stat-item {
            background: #f8fafc;
            padding: 12px 16px;
            border-radius: 8px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .stat-label {
            font-size: 12px;
            color: #64748b;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: #1e293b;
        }

        .stat-success {
            color: #10b981;
        }

        .stat-warning {
            color: #f59e0b;
        }

        .stat-danger {
            color: #ef4444;
        }

        .completion-progress {
            margin-bottom: 20px;
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }

        .progress-header span:first-child {
            font-size: 13px;
            color: #64748b;
            font-weight: 500;
        }

        .progress-percentage {
            font-size: 14px;
            font-weight: 700;
            color: #1e293b;
        }

        .progress-bar {
            height: 8px;
            background: #f1f5f9;
            border-radius: 4px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981 0%, #059669 100%);
            border-radius: 4px;
            transition: width 0.3s ease;
        }

        .btn-view-full {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 12px;
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-view-full:hover {
            background: #2563eb;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }

        .btn-view-full:active {
            transform: translateY(0);
        }

        .empty-state {
            background: white;
            border-radius: 12px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .empty-state svg {
            color: #cbd5e1;
            margin-bottom: 16px;
        }

        .empty-state h3 {
            font-size: 20px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: #64748b;
            font-size: 16px;
            font-weight: 500;
            margin: 0;
        }

        @media (max-width: 768px) {
            .filter-section {
                margin-bottom: 20px;
            }

            .filter-section-header {
                flex-direction: column;
                align-items: stretch;
                gap: 16px;
            }

            .filter-controls {
                flex-direction: column;
                align-items: stretch;
                gap: 12px;
            }

            .search-bar-faculty {
                min-width: 100%;
                max-width: 100%;
            }

            .sort-controls {
                justify-content: center;
            }

            .view-ratings-btn {
                width: 100%;
                justify-content: center;
            }

            .faculties-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php $nav_active = 'faculty-list'; include 'nav_sidebar.php'; ?>

        <header class="welcome-header">
            <h1>Faculty Overview</h1>
            <span class="welcome-subtitle">Manage and monitor all faculty members</span>    
        </header>

        <main class="main-content">
            <!-- Filter Section -->
            <div class="filter-section">
                <div class="filter-section-header">
                    <div class="filter-controls">
                        <!-- Search Bar -->
                        <div class="search-bar-faculty">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="search-icon">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="m21 21-4.35-4.35"/>
                            </svg>
                            <input class="search-input-faculty" type="search" placeholder="Search by name or faculty ID...">
                            <button class="clear-search-faculty" type="button" aria-label="Clear search">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="18" y1="6" x2="6" y2="18"/>
                                    <line x1="6" y1="6" x2="18" y2="18"/>
                                </svg>
                            </button>
                        </div>

                        <!-- Program Filter -->
                        <form method="GET" class="filter-form">
                            <select name="program" class="program-filter" onchange="this.form.submit()">
                                <option value="">All Programs</option>
                                <?php 
                                mysqli_data_seek($programs_result, 0);
                                while($program = mysqli_fetch_assoc($programs_result)) { 
                                ?>
                                <option value="<?php echo htmlspecialchars($program['program']); ?>" 
                                    <?php echo ($program_filter == $program['program']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($program['program']); ?>
                                </option>
                                <?php } ?>
                            </select>
                            <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort_by); ?>">
                        </form>
                        
                        <!-- Sort Controls -->
                        <div class="sort-controls">
                            <span class="sort-label">Sort by:</span>
                            <a href="?sort=name<?php echo $program_filter ? '&program='.$program_filter : ''; ?>" 
                               class="sort-btn <?php echo $sort_by == 'name' ? 'active' : ''; ?>">Name</a>
                            <a href="?sort=tasks<?php echo $program_filter ? '&program='.$program_filter : ''; ?>" 
                               class="sort-btn <?php echo $sort_by == 'tasks' ? 'active' : ''; ?>">Requirements</a>
                            <a href="?sort=completion<?php echo $program_filter ? '&program='.$program_filter : ''; ?>" 
                               class="sort-btn <?php echo $sort_by == 'completion' ? 'active' : ''; ?>">Completion</a>
                        </div>
                    </div>

                    <?php if ($user_role === 'admin'): ?>
                    <a href="rating.php" class="view-ratings-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                        </svg>
                        View Performance Ratings
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Faculty List Section -->
            <section class="faculties-section">
                <?php if(count($faculties) > 0) { ?>
                <div class="faculties-grid">
                    <?php foreach($faculties as $faculty) { 
                        $initials = '';
                        $names = explode(' ', $faculty['faculty_name']);
                        foreach($names as $name) {
                            if(!empty($name)) {
                                $initials .= substr($name, 0, 1);
                            }
                        }
                    ?>
                    <div class="faculty-card">
                        <div class="faculty-card-header">
                            <div class="faculty-avatar-large">
                                <?php echo strtoupper($initials); ?>
                            </div>
                            <div class="faculty-card-info">
                                <span class="faculty-id-badge"><?php echo htmlspecialchars($faculty['faculty_id']); ?></span>
                                <h3><?php echo htmlspecialchars($faculty['faculty_name']); ?></h3>
                                <span class="program-badge"><?php echo htmlspecialchars($faculty['program']); ?></span>
                            </div>
                        </div>

                        <div class="faculty-stats">
                            <div class="stat-item">
                                <span class="stat-label">Total Requirements</span>
                                <span class="stat-value"><?php echo $faculty['total_requirements']; ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Completed</span>
                                <span class="stat-value stat-success"><?php echo $faculty['completed_requirements']; ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Pending</span>
                                <span class="stat-value stat-warning"><?php echo $faculty['pending_requirements']; ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Overdue</span>
                                <span class="stat-value stat-danger"><?php echo $faculty['overdue_requirements']; ?></span>
                            </div>
                        </div>

                        <div class="completion-progress">
                            <div class="progress-header">
                                <span>Completion Rate</span>
                                <span class="progress-percentage"><?php echo $faculty['completion_rate']; ?>%</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo $faculty['completion_rate']; ?>%"></div>
                            </div>
                        </div>

                        <a href="faculty_details.php?id=<?php echo urlencode($faculty['faculty_id']); ?>" class="btn-view-full">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            View Full Details
                        </a>
                    </div>
                    <?php } ?>
                </div>
                <?php } else { ?>
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    <h3>No Faculties Found</h3>
                    <p>No faculties found matching your criteria</p>
                </div>
                <?php } ?>
            </section>
        </main>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.querySelector('.search-input-faculty');
        const clearButton = document.querySelector('.clear-search-faculty');
        const facultyCards = document.querySelectorAll('.faculty-card');
        
        function toggleClearButton() {
            if (searchInput.value.trim() !== '') {
                clearButton.classList.add('visible');
            } else {
                clearButton.classList.remove('visible');
            }
        }
        
        function clearSearch() {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
            searchInput.focus();
            toggleClearButton();
        }
        
        clearButton.addEventListener('click', clearSearch);
        
        if (searchInput) {
            searchInput.addEventListener('input', function(e) {
                const searchTerm = e.target.value.toLowerCase().trim();
                toggleClearButton();
                
                let visibleCount = 0;
                
                facultyCards.forEach(card => {
                    const name = card.querySelector('h3')?.textContent.toLowerCase() || '';
                    const facultyId = card.querySelector('.faculty-id-badge')?.textContent.toLowerCase() || '';
                    const program = card.querySelector('.program-badge')?.textContent.toLowerCase() || '';
                    
                    const cardText = `${name} ${facultyId} ${program}`;
                    
                    if (cardText.includes(searchTerm)) {
                        card.style.display = '';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });
                
                const grid = document.querySelector('.faculties-grid');
                let noResultsMsg = document.querySelector('.no-results-message');
                
                if (visibleCount === 0 && searchTerm !== '') {
                    if (!noResultsMsg) {
                        noResultsMsg = document.createElement('div');
                        noResultsMsg.className = 'empty-state no-results-message';
                        noResultsMsg.innerHTML = `
                            <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="m21 21-4.35-4.35"/>
                            </svg>
                            <h3>No Faculties Found</h3>
                            <p>No faculties match your search "${searchTerm}"</p>
                        `;
                        grid.parentElement.appendChild(noResultsMsg);
                    } else {
                        noResultsMsg.style.display = '';
                        noResultsMsg.querySelector('p').textContent = `No faculties match your search "${searchTerm}"`;
                    }
                    grid.style.display = 'none';
                } else {
                    if (noResultsMsg) {
                        noResultsMsg.style.display = 'none';
                    }
                    grid.style.display = 'grid';
                }
            });
            
            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    clearSearch();
                }
            });
        }
    });
    </script>

    <script>
(function() {
    const STORAGE_KEY = 'faculty_per_page';
    let perPage = parseInt(localStorage.getItem(STORAGE_KEY)) || 8;
    let currentPage = 1;
    let allCards = [];
    let filteredCards = [];

    function init() {
        const grid = document.querySelector('.faculties-grid');
        if (!grid) return;

        allCards = Array.from(grid.querySelectorAll('.faculty-card'));
        filteredCards = [...allCards];

        // Inject section meta above grid
        const section = document.querySelector('.faculties-section');
        const meta = document.createElement('div');
        meta.className = 'section-meta';
        meta.innerHTML = `
            <span class="results-label" id="resultsLabel"></span>
            <div style="display:flex;align-items:center;gap:8px;">
                <span style="font-size:13px;color:#64748b;font-weight:500;">Show:</span>
                <select class="per-page-select" id="perPageSelect">
                    <option value="4">4 per page</option>
                    <option value="8">8 per page</option>
                    <option value="12">12 per page</option>
                    <option value="16">16 per page</option>
                    <option value="999">All</option>
                </select>
            </div>
        `;
        section.insertBefore(meta, grid);

        // Inject pagination below grid
        const pag = document.createElement('div');
        pag.className = 'pagination-wrapper';
        pag.id = 'paginationWrapper';
        section.appendChild(pag);

        const sel = document.getElementById('perPageSelect');
        sel.value = perPage;
        sel.addEventListener('change', function() {
            perPage = parseInt(this.value);
            localStorage.setItem(STORAGE_KEY, perPage);
            currentPage = 1;
            render();
        });

        // Hook into existing search
        const searchInput = document.querySelector('.search-input-faculty');
        if (searchInput) {
            const origHandler = searchInput.oninput;
            searchInput.addEventListener('input', function() {
                const term = this.value.toLowerCase().trim();
                if (term === '') {
                    filteredCards = [...allCards];
                } else {
                    filteredCards = allCards.filter(card => {
                        const name = card.querySelector('h3')?.textContent.toLowerCase() || '';
                        const id = card.querySelector('.faculty-id-badge')?.textContent.toLowerCase() || '';
                        const prog = card.querySelector('.program-badge')?.textContent.toLowerCase() || '';
                        return `${name} ${id} ${prog}`.includes(term);
                    });
                }
                currentPage = 1;
                render();
                // Hide/show empty state
                const emptyMsg = document.querySelector('.no-results-message');
                if (emptyMsg) emptyMsg.style.display = 'none';
            });
        }

        render();
    }

    function render() {
        const grid = document.querySelector('.faculties-grid');
        const total = filteredCards.length;
        const totalPages = perPage >= 999 ? 1 : Math.ceil(total / perPage);
        currentPage = Math.min(currentPage, totalPages || 1);

        const start = perPage >= 999 ? 0 : (currentPage - 1) * perPage;
        const end   = perPage >= 999 ? total : start + perPage;

        allCards.forEach(c => c.style.display = 'none');
        filteredCards.forEach((c, i) => {
            c.style.display = (i >= start && i < end) ? '' : 'none';
        });

        // Update label
        const label = document.getElementById('resultsLabel');
        if (label) {
            const showing = Math.min(end, total) - start;
            label.innerHTML = total === 0
                ? 'No faculty found'
                : `Showing <strong>${start + 1}–${Math.min(end, total)}</strong> of <strong>${total}</strong> faculty`;
        }

        // Render pagination controls
        const pag = document.getElementById('paginationWrapper');
        if (!pag) return;

        if (totalPages <= 1 && total > 0) { pag.style.display = 'none'; return; }
        pag.style.display = 'flex';

        const infoText = total === 0 ? '' :
            `Page <strong>${currentPage}</strong> of <strong>${totalPages}</strong>`;

        let btns = '';
        // Prev
        btns += `<button class="page-btn ${currentPage===1?'disabled':''}" onclick="goPage(${currentPage-1})">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
        </button>`;

        // Page numbers with ellipsis
        const range = getPageRange(currentPage, totalPages);
        range.forEach(p => {
            if (p === '...') {
                btns += `<span class="page-btn disabled" style="cursor:default;">…</span>`;
            } else {
                btns += `<button class="page-btn ${p===currentPage?'active':''}" onclick="goPage(${p})">${p}</button>`;
            }
        });

        // Next
        btns += `<button class="page-btn ${currentPage===totalPages?'disabled':''}" onclick="goPage(${currentPage+1})">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
        </button>`;

        pag.innerHTML = `<span class="pagination-info">${infoText}</span><div class="pagination-controls">${btns}</div>`;
    }

    function getPageRange(cur, total) {
        if (total <= 7) return Array.from({length: total}, (_, i) => i + 1);
        if (cur <= 4) return [1,2,3,4,5,'...',total];
        if (cur >= total - 3) return [1,'...',total-4,total-3,total-2,total-1,total];
        return [1,'...',cur-1,cur,cur+1,'...',total];
    }

    window.goPage = function(p) {
        const total = filteredCards.length;
        const totalPages = perPage >= 999 ? 1 : Math.ceil(total / perPage);
        if (p < 1 || p > totalPages) return;
        currentPage = p;
        render();
        window.scrollTo({top: 0, behavior: 'smooth'});
    };

    document.addEventListener('DOMContentLoaded', init);
})();
</script>

</body>
</html>

<?php
$conn->close();
?>