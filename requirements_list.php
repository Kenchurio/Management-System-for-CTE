<?php
require_once 'session_config.php';
include("database.php");

// Check if the user is logged in
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Fetch user info including role
$stmt = $conn->prepare("SELECT firstname, role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname = $row['firstname'];
    $user_role = $row['role'];
} else {
    // User not found in DB (e.g. deleted account) — force logout
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}

if($user_role !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

// FIXED: Get total number of faculty members
$faculty_count_query = "SELECT COUNT(*) as total_faculty FROM users WHERE role = 'faculty'";
$faculty_count_result = mysqli_query($conn, $faculty_count_query);
$faculty_count_row = mysqli_fetch_assoc($faculty_count_result);
$total_faculty = (int)$faculty_count_row['total_faculty'];

// Filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Build query that checks faculty_submissions for submission and approval status.
// approved_faculty_count = distinct faculty members who have at least one approved submission.
// submitted_count        = total raw submission rows (used to detect in-progress).
$requirements_query = "
    SELECT 
        rd.id,
        rd.requirement_name,
        rd.description,
        rd.deadline_date,
        rd.status,
        rd.started_at,
        rd.completed_at,
        COUNT(DISTINCT CASE WHEN fs.status = 'approved' THEN fs.faculty_id END) as approved_faculty_count,
        COUNT(fs.id) as submitted_count
    FROM requirements_deadlines rd
    LEFT JOIN faculty_submissions fs ON rd.id = fs.requirement_id 
        AND fs.submission_type = 'requirement'
    WHERE 1=1
";

if($status_filter) {
    if($status_filter == 'overdue') {
        $requirements_query .= " AND rd.deadline_date < CURDATE() AND rd.status != 'completed'";
    } else {
        $requirements_query .= " AND rd.status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
    }
}

$requirements_query .= " GROUP BY rd.id ORDER BY (rd.deadline_date < CURDATE() AND rd.status != 'completed') DESC, (rd.status = 'rejected') DESC, rd.deadline_date ASC";
$requirements_result = mysqli_query($conn, $requirements_query);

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
    <title>NotiFi - List of Requirements</title>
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

        .requirements-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 24px;
            margin-top: 24px;
        }

        .requirement-card-modern {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .requirement-card-modern:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.12);
            border-color: #3b82f6;
        }

        .requirement-top {
            display: flex;
            align-items: start;
            gap: 16px;
        }

        .requirement-icon {
            width: 56px;
            height: 56px;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }

        .requirement-icon svg {
            width: 28px;
            height: 28px;
            color: white;
        }

        .requirement-header-content {
            flex: 1;
            min-width: 0;
        }

        .requirement-header-content h3 {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 6px;
            line-height: 1.3;
        }

        .requirement-description {
            font-size: 13px;
            color: #64748b;
            line-height: 1.5;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .requirement-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 12px;
        }

        .stat-box {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .stat-box-label {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-box-value {
            font-size: 15px;
            font-weight: 600;
            color: #0f172a;
        }

        .stat-box-value.danger {
            color: #dc2626;
        }

        .stat-box-value.success {
            color: #16a34a;
        }

        .stat-box-value.warning {
            color: #f59e0b;
        }

        .requirement-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
        }

        .status-badge-modern {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-pending {
            background: rgba(245, 158, 11, 0.15);
            color: #d97706;
        }

        .status-progress {
            background: rgba(59, 130, 246, 0.15);
            color: #2563eb;
        }

        .status-completed {
            background: rgba(34, 197, 94, 0.15);
            color: #16a34a;
        }

        .status-overdue {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
        }

        .btn-view-modern {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            background: #3b82f6;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-view-modern:hover {
            background: #2563eb;
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }

        .btn-view-modern svg {
            width: 16px;
            height: 16px;
        }

        .requirements-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .requirements-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .requirements-title h2 {
            font-size: 24px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .requirements-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 12px;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
        }

        .search-bar-requirements {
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
        }

        .search-bar-requirements:focus-within {
            background: #fff;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .search-bar-requirements .search-icon {
            color: #94a3b8;
            flex-shrink: 0;
            transition: color 0.3s ease;
        }

        .search-bar-requirements:focus-within .search-icon {
            color: #3b82f6;
        }

        .search-input-requirements {
            border: none;
            background: transparent;
            outline: none;
            font-size: 14px;
            color: #1e293b;
            width: 100%;
            padding-right: 36px;
        }

        .search-input-requirements::placeholder {
            color: #94a3b8;
        }

        .search-input-requirements::-webkit-search-cancel-button {
            display: none;
        }

        .search-input-requirements::-ms-clear {
            display: none;
        }

        .clear-search-requirements {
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

        .clear-search-requirements:hover {
            color: #ef4444;
            background: #fee2e2;
        }

        .clear-search-requirements.visible {
            display: flex;
        }

        .empty-state-modern {
            text-align: center;
            padding: 100px 20px;
            color: #94a3b8;
        }

        .empty-state-modern svg {
            margin: 0 auto 24px;
            opacity: 0.4;
        }

        .empty-state-modern h3 {
            font-size: 20px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 8px;
        }

        .empty-state-modern p {
            font-size: 15px;
            color: #94a3b8;
        }

        @media (max-width: 768px) {
            .requirements-grid {
                grid-template-columns: 1fr;
            }

            .requirements-header {
                flex-direction: column;
                align-items: stretch;
                gap: 16px;
            }

            .search-bar-requirements {
                min-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php $nav_active = 'requirements-list'; include 'nav_sidebar.php'; ?>

        <header class="welcome-header">
            <h1>Requirements Management</h1>
            <span class="welcome-subtitle">Track and manage all department requirements and deadlines</span>    
        </header>

        <main class="main-content">
            <section class="requirements-section">
                <div class="requirements-header">
                    <div class="requirements-title">
                        <h2>All Requirements</h2>
                        <span class="requirements-count"><?php echo mysqli_num_rows($requirements_result); ?></span>
                    </div>
                    <div class="search-bar-requirements">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="search-icon">
                            <circle cx="11" cy="11" r="8"/>
                            <path d="m21 21-4.35-4.35"/>
                        </svg>
                        <input class="search-input-requirements" type="search" placeholder="Search requirements...">
                        <button class="clear-search-requirements" type="button" aria-label="Clear search">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"/>
                                <line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <?php if(mysqli_num_rows($requirements_result) > 0) { ?>
                <div class="requirements-grid">
                    <?php while($requirement = mysqli_fetch_assoc($requirements_result)) { 
                        $deadline = new DateTime($requirement['deadline_date']);
                        $today = new DateTime();
                        
                        // Determine status:
                        // Completed  = all faculty approved
                        // In Progress = at least one faculty submitted (pending review OR approved)
                        // Pending    = nobody has submitted yet
                        $approved_faculty_count = (int)$requirement['approved_faculty_count'];
                        $submitted_count        = (int)$requirement['submitted_count'];
                        $approved_count         = $approved_faculty_count; // alias for status checks below

                        if ($approved_faculty_count >= $total_faculty && $total_faculty > 0) {
                            $status = 'completed';
                        } elseif ($submitted_count > 0) {
                            $status = 'in-progress';
                        } else {
                            $status = 'pending';
                        }

                        // Overdue check - only if not completed
                        $is_overdue = ($deadline < $today && $status != 'completed');

                        // Assign CSS class for status badge
                        $statusClass = '';
                        switch($status) {
                            case 'in-progress': $statusClass = 'status-progress'; break;
                            case 'completed': $statusClass = 'status-completed'; break;
                            case 'pending': $statusClass = 'status-pending'; break;
                        }
                        if($is_overdue) {
                            $statusClass = 'status-overdue';
                        }
                    ?>
                    <div class="requirement-card-modern">
                        <div class="requirement-top">
                            <div class="requirement-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                    <line x1="16" y1="13" x2="8" y2="13"/>
                                    <line x1="16" y1="17" x2="8" y2="17"/>
                                </svg>
                            </div>
                            <div class="requirement-header-content">
                                <h3><?php echo htmlspecialchars($requirement['requirement_name']); ?></h3>
                                <?php if($requirement['description']) { ?>
                                <p class="requirement-description"><?php echo htmlspecialchars($requirement['description']); ?></p>
                                <?php } ?>
                            </div>
                        </div>

                        <div class="requirement-stats">
                            <div class="stat-box">
                                <span class="stat-box-label">Deadline</span>
                                <span class="stat-box-value <?php echo $is_overdue ? 'danger' : 'success'; ?>">
                                    <?php echo date('M d, Y', strtotime($requirement['deadline_date'])); ?>
                                </span>
                            </div>
                            <div class="stat-box">
                                <span class="stat-box-label">Faculty Approved</span>
                                <span class="stat-box-value <?php echo ($approved_faculty_count >= $total_faculty) ? 'success' : (($approved_faculty_count > 0) ? 'warning' : ''); ?>">
                                    <?php echo $approved_faculty_count; ?> / <?php echo $total_faculty; ?> Faculty
                                </span>
                            </div>
                        </div>

                        <div class="requirement-footer">
                            <span class="status-badge-modern <?php echo $statusClass; ?>">
                                <?php 
                                if($is_overdue) {
                                    echo '● Overdue';
                                } else {
                                    echo '● ' . ucfirst(str_replace('-', ' ', $status));
                                }
                                ?>
                            </span>
                            <a href="view_requirement.php?id=<?php echo $requirement['id']; ?>" class="btn-view-modern">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                                View
                            </a>
                        </div>
                    </div>
                    <?php } ?>
                </div>
                <?php } else { ?>
                <div class="empty-state-modern">
                    <svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    <h3>No Requirements Found</h3>
                    <p>There are currently no requirements matching your filters.</p>
                </div>
                <?php } ?>
            </section>
        </main>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.querySelector('.search-input-requirements');
        const clearButton = document.querySelector('.clear-search-requirements');
        const requirementCards = document.querySelectorAll('.requirement-card-modern');
        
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
                
                requirementCards.forEach(card => {
                    const title = card.querySelector('h3')?.textContent.toLowerCase() || '';
                    const description = card.querySelector('.requirement-description')?.textContent.toLowerCase() || '';
                    const status = card.querySelector('.status-badge-modern')?.textContent.toLowerCase() || '';
                    const deadline = card.querySelector('.stat-box-value')?.textContent.toLowerCase() || '';
                    
                    const cardText = `${title} ${description} ${status} ${deadline}`;
                    
                    if (cardText.includes(searchTerm)) {
                        card.style.display = '';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });
                
                const grid = document.querySelector('.requirements-grid');
                let noResultsMsg = document.querySelector('.no-results-message');
                
                if (visibleCount === 0 && searchTerm !== '') {
                    if (!noResultsMsg) {
                        noResultsMsg = document.createElement('div');
                        noResultsMsg.className = 'empty-state-modern no-results-message';
                        noResultsMsg.innerHTML = `
                            <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="m21 21-4.35-4.35"/>
                            </svg>
                            <h3>No Requirements Found</h3>
                            <p>No requirements match your search "${searchTerm}"</p>
                        `;
                        grid.parentElement.appendChild(noResultsMsg);
                    } else {
                        noResultsMsg.style.display = '';
                        noResultsMsg.querySelector('p').textContent = `No requirements match your search "${searchTerm}"`;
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
    const STORAGE_KEY = 'req_per_page';
    let perPage = parseInt(localStorage.getItem(STORAGE_KEY)) || 6;
    let currentPage = 1;
    let allCards = [];
    let filteredCards = [];

    function init() {
        const grid = document.querySelector('.requirements-grid');
        if (!grid) return;

        allCards = Array.from(grid.querySelectorAll('.requirement-card-modern'));
        filteredCards = [...allCards];

        const section = document.querySelector('.requirements-section');
        const header = document.querySelector('.requirements-header');

        // Per-page selector next to search bar
        const perPageWrap = document.createElement('div');
        perPageWrap.style.cssText = 'display:flex;align-items:center;gap:8px;';
        perPageWrap.innerHTML = `
            <span style="font-size:13px;color:#64748b;font-weight:500;">Show:</span>
            <select class="per-page-select" id="perPageSelect">
                <option value="3">3</option>
                <option value="6">6</option>
                <option value="9">9</option>
                <option value="12">12</option>
                <option value="999">All</option>
            </select>
        `;
        header.appendChild(perPageWrap);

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

        // Hook search
        const searchInput = document.querySelector('.search-input-requirements');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const term = this.value.toLowerCase().trim();
                filteredCards = term === '' ? [...allCards] : allCards.filter(card => {
                    const t = card.querySelector('h3')?.textContent.toLowerCase() || '';
                    const s = card.querySelector('.status-badge-modern')?.textContent.toLowerCase() || '';
                    return `${t} ${s}`.includes(term);
                });
                currentPage = 1;
                render();
            });
        }

        render();
    }

    function render() {
        const grid = document.querySelector('.requirements-grid');
        const total = filteredCards.length;
        const totalPages = perPage >= 999 ? 1 : Math.ceil(total / perPage);
        currentPage = Math.min(currentPage, totalPages || 1);

        const start = perPage >= 999 ? 0 : (currentPage - 1) * perPage;
        const end   = perPage >= 999 ? total : start + perPage;

        allCards.forEach(c => c.style.display = 'none');
        filteredCards.forEach((c, i) => {
            c.style.display = (i >= start && i < end) ? '' : 'none';
        });

        // Update count badge
        const badge = document.querySelector('.requirements-count');
        if (badge) badge.textContent = total;

        const pag = document.getElementById('paginationWrapper');
        if (!pag) return;
        if (totalPages <= 1) { pag.style.display = 'none'; return; }
        pag.style.display = 'flex';

        let btns = '';
        btns += `<button class="page-btn ${currentPage===1?'disabled':''}" onclick="goPage(${currentPage-1})">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
        </button>`;

        getPageRange(currentPage, totalPages).forEach(p => {
            btns += p === '...'
                ? `<span class="page-btn disabled" style="cursor:default;">…</span>`
                : `<button class="page-btn ${p===currentPage?'active':''}" onclick="goPage(${p})">${p}</button>`;
        });

        btns += `<button class="page-btn ${currentPage===totalPages?'disabled':''}" onclick="goPage(${currentPage+1})">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
        </button>`;

        pag.innerHTML = `
            <span class="pagination-info">Showing <strong>${start+1}–${Math.min(end,total)}</strong> of <strong>${total}</strong> requirements</span>
            <div class="pagination-controls">${btns}</div>`;
    }

    function getPageRange(cur, total) {
        if (total <= 7) return Array.from({length: total}, (_, i) => i + 1);
        if (cur <= 4) return [1,2,3,4,5,'...',total];
        if (cur >= total - 3) return [1,'...',total-4,total-3,total-2,total-1,total];
        return [1,'...',cur-1,cur,cur+1,'...',total];
    }

    window.goPage = function(p) {
        const totalPages = Math.ceil(filteredCards.length / perPage);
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
$stmt->close();
$conn->close();
?>