<?php
/**
 * nav_sidebar.php — Shared sidebar navigation include
 * 
 * Requires $user_role and $nav_active to be set before including.
 * $nav_active: 'dashboard' | 'faculty-list' | 'requirements-list' | 'rating' |
 *              'send-announcement' | 'review-submissions' | 'manage-deadlines' | 'my-requirements' |
 *              'submissions-archive' | 'flag-attendance' | 'faculty-loads'
 *
 * Admin nav:     Dashboard, Faculty Overview, View Requirements, Performance Rating, Faculty Course Loads, Send Announcement, Submissions Archive
 * Secretary nav: Dashboard, Send Announcement, Review Submissions, Manage Requirements, Submissions Archive
 * Faculty nav:   Dashboard, My Requirements
 */

$nav_active = $nav_active ?? '';

// Dashboard SVG
$svg_dashboard = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor" class="dashboard-icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M9 3a2 2 0 0 1 2 2v6a2 2 0 0 1 -2 2h-4a2 2 0 0 1 -2 -2v-6a2 2 0 0 1 2 -2zm0 12a2 2 0 0 1 2 2v2a2 2 0 0 1 -2 2h-4a2 2 0 0 1 -2 -2v-2a2 2 0 0 1 2 -2zm10 -4a2 2 0 0 1 2 2v6a2 2 0 0 1 -2 2h-4a2 2 0 0 1 -2 -2v-6a2 2 0 0 1 2 -2zm0 -8a2 2 0 0 1 2 2v2a2 2 0 0 1 -2 2h-4a2 2 0 0 1 -2 -2v-2a2 2 0 0 1 2 -2z" /></svg>';

$svg_faculty = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';

$svg_requirements = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>';

$svg_rating = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';

$svg_announce = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>';

$svg_review = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>';

$svg_manage = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';

$svg_myrequirements = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>';

$svg_archive = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>';

$svg_flag = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>';

$svg_loads = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>';

$svg_semdates = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><circle cx="8" cy="15" r="1" fill="currentColor"/><circle cx="12" cy="15" r="1" fill="currentColor"/><circle cx="16" cy="15" r="1" fill="currentColor"/></svg>';

function nav_link($href, $class, $active_key, $nav_active, $svg, $label) {
    $active = ($nav_active === $active_key) ? ' active' : '';
    return "<li><a href=\"{$href}\" class=\"{$class}{$active}\">{$svg}<span>{$label}</span></a></li>\n";
}
?>
<aside class="dashboard">
    <div class="title-container">
        <img class="repo-logo" src="assets/images/bucket.svg" alt="Repository logo">
        <div class="dashboard-title">
            <h2><?php echo $user_role === 'admin' ? 'Admin Dashboard' : ($user_role === 'secretary' ? 'Secretary Dashboard' : 'Faculty Dashboard'); ?></h2>
            <span class="dashboard-subtitle">Task Management</span>
        </div>
    </div>

    <nav class="navigation-section">
        <h4>Navigation</h4>
        <ul>
            <?php echo nav_link('dashboard.php', 'nav-dashboard', 'dashboard', $nav_active, $svg_dashboard, 'Dashboard'); ?>

            <?php if ($user_role === 'admin'): ?>
                <?php echo nav_link('faculties_list.php',         'faculty-list',      'faculty-list',         $nav_active, $svg_faculty,       'Faculty Overview'); ?>
                <?php echo nav_link('requirements_list.php',      'requirements-list', 'requirements-list',    $nav_active, $svg_requirements,  'View Requirements'); ?>
                <?php echo nav_link('rating.php',                 'faculty-list',      'rating',               $nav_active, $svg_rating,        'Performance Rating'); ?>
                <?php echo nav_link('manage_faculty_loads.php',   'faculty-loads',     'faculty-loads',        $nav_active, $svg_loads,         'Faculty Course Loads'); ?>
                <?php echo nav_link('semester_dates_settings.php','semester-dates',    'semester-dates',       $nav_active, $svg_semdates,      'Semester Dates'); ?>
                <?php echo nav_link('send_announcement.php',      'send-announcement', 'send-announcement',    $nav_active, $svg_announce,      'Send Announcement'); ?>
                <?php echo nav_link('submissions_archive.php',    'faculty-list',      'submissions-archive',  $nav_active, $svg_archive,       'Submissions Archive'); ?>
                <?php echo nav_link('flag_attendance.php',        'faculty-list',      'flag-attendance',      $nav_active, $svg_flag,          'Flag Attendance'); ?>
            <?php elseif ($user_role === 'secretary'): ?>
                <?php echo nav_link('send_announcement.php',      'send-announcement', 'send-announcement',    $nav_active, $svg_announce,      'Send Announcement'); ?>
                <?php echo nav_link('admin_review_submissions.php','review-submissions','review-submissions',   $nav_active, $svg_review,        'Review Submissions'); ?>
                <?php echo nav_link('manage_deadlines.php',       'manage-deadlines',  'manage-deadlines',     $nav_active, $svg_manage,        'Manage Requirements'); ?>
                <?php echo nav_link('manage_faculty_loads.php',   'faculty-loads',     'faculty-loads',        $nav_active, $svg_loads,         'Faculty Course Loads'); ?>
                <?php echo nav_link('submissions_archive.php',    'submissions-archive', 'submissions-archive',  $nav_active, $svg_archive,       'Submissions Archive'); ?>
                <?php echo nav_link('flag_attendance.php',        'flag-attendance',   'flag-attendance',      $nav_active, $svg_flag,          'Flag Attendance'); ?>
            <?php elseif ($user_role === 'faculty'): ?>
                <?php echo nav_link('faculty_view_all_requirements.php','my-requirements','my-requirements',$nav_active, $svg_myrequirements,'My Requirements'); ?>
            <?php endif; ?>
        </ul>
    </nav>

    <div id="logout">
        <form action="logout.php" method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
            <button type="submit" class="logout-btn">Logout</button>
        </form>
    </div>
</aside>
