<?php
require_once 'session_config.php';

// ✅ Check if user is logged in
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}

include("database.php");

// ========================================
// 🔄 AUTO-UPDATE TASK STATUSES
// ========================================

$overdue_query = "UPDATE tasks 
                  SET status = 'Overdue' 
                  WHERE due_date < CURDATE() 
                  AND status NOT IN ('Completed', 'In Progress')";
mysqli_query($conn, $overdue_query);

$in_progress_query = "UPDATE tasks t
                      INNER JOIN (
                          SELECT DISTINCT task_id 
                          FROM task_submissions 
                          WHERE is_final = 0
                      ) ts ON t.id = ts.task_id
                      SET t.status = 'In Progress'
                      WHERE t.status = 'Pending'";
mysqli_query($conn, $in_progress_query);

$completed_query = "UPDATE tasks t
                    INNER JOIN (
                        SELECT DISTINCT task_id 
                        FROM task_submissions 
                        WHERE is_final = 1
                    ) ts ON t.id = ts.task_id
                    SET t.status = 'Completed'
                    WHERE t.status != 'Completed'";
mysqli_query($conn, $completed_query);

// ========================================
// FETCH DEADLINES AND ALARMS
// ========================================

$deadline_query = "SELECT requirement_name, deadline_date
                    FROM requirements_deadlines
                    WHERE deadline_date >= CURDATE()
                    ORDER BY deadline_date ASC
                    LIMIT 1";

$deadline_result = mysqli_query($conn, $deadline_query);

if($deadline_result && mysqli_num_rows($deadline_result) > 0)
{
    $next_deadline = mysqli_fetch_assoc($deadline_result);
    $deadline_name = $next_deadline['requirement_name'];
    $deadline_date = date('M d, Y', strtotime($next_deadline['deadline_date']));  
} else {
    $deadline_name = "No upcoming deadlines";
    $deadline_date = "";
}

$alarm_title = "No upcoming alarms";
$alarm_date = "";

$alarm_query = "SELECT title, alarm_date
                FROM alarms
                WHERE alarm_date >= NOW()
                ORDER BY alarm_date ASC
                LIMIT 1";
$alarm_result = mysqli_query($conn, $alarm_query);

if ($alarm_result && mysqli_num_rows($alarm_result) > 0) {
    $next_alarm = mysqli_fetch_assoc($alarm_result);
    $alarm_title = $next_alarm['title'];
    $alarm_date = date('M d, Y H:i', strtotime($next_alarm['alarm_date']));
} else {
    $deadline_query = "SELECT requirement_name AS title, deadline_date AS alarm_date
                        FROM requirements_deadlines
                        WHERE deadline_date >= NOW()
                        ORDER BY deadline_date ASC
                        LIMIT 1";
    $deadline_result = mysqli_query($conn, $deadline_query);

    if ($deadline_result && mysqli_num_rows($deadline_result) > 0) {
        $next_deadline = mysqli_fetch_assoc($deadline_result);
        $alarm_title = $next_deadline['title'];
        $alarm_date = date('M d, Y H:i', strtotime($next_deadline['alarm_date']));
    }
}

// ========================================
// FETCH USER INFORMATION
// ========================================

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare("SELECT firstname, role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname = $row['firstname'];
    $user_role = $row['role'];
    $user_faculty_id = $row['faculty_id'];
} else {
    $firstname = "User";
    $user_role = "faculty";
    $user_faculty_id = "";
}

$stmt->close();

// ========================================
// FETCH NOTIFICATIONS (FOR FACULTY) - ENHANCED VERSION
// ========================================

$unread_notifications = 0;
$recent_notifications = [];

if($user_role === 'faculty') {
    // Get unread count
    $unread_stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE faculty_id = ? AND is_read = 0");
    $unread_stmt->bind_param("s", $user_faculty_id);
    $unread_stmt->execute();
    $unread_result = $unread_stmt->get_result();
    if($unread_row = $unread_result->fetch_assoc()) {
        $unread_notifications = $unread_row['count'];
    }
    $unread_stmt->close();
    
    // Get recent notifications (last 5) for dropdown preview
    $recent_notif_stmt = $conn->prepare("
        SELECT n.*, t.title as task_title 
        FROM notifications n
        LEFT JOIN tasks t ON n.task_id = t.id
        WHERE n.faculty_id = ?
        ORDER BY n.created_at DESC
        LIMIT 5
    ");
    $recent_notif_stmt->bind_param("s", $user_faculty_id);
    $recent_notif_stmt->execute();
    $recent_notif_result = $recent_notif_stmt->get_result();
    
    while($notif = $recent_notif_result->fetch_assoc()) {
        $recent_notifications[] = $notif;
    }
    $recent_notif_stmt->close();
}

// Helper function to format time ago
function timeAgo($datetime) {
    $timestamp = strtotime($datetime);
    $current_time = time();
    $difference = $current_time - $timestamp;
    
    // Debug: Uncomment to see the time difference
    // error_log("Notification time: $datetime | Current time: " . date('Y-m-d H:i:s', $current_time) . " | Difference: $difference seconds");
    
    if ($difference < 60) {
        return "Just now";
    } elseif ($difference < 3600) {
        $minutes = floor($difference / 60);
        return $minutes . " minute" . ($minutes > 1 ? "s" : "") . " ago";
    } elseif ($difference < 86400) {
        $hours = floor($difference / 3600);
        return $hours . " hour" . ($hours > 1 ? "s" : "") . " ago";
    } elseif ($difference < 172800) {
        return "Yesterday";
    } else {
        return date('M d, Y g:i A', $timestamp);
    }
}

// ========================================
// FETCH ACTIVE TASKS
// ========================================

if($user_role === 'admin') {
    $tasks_query = "SELECT * FROM tasks ORDER BY due_date ASC LIMIT 10";
    $tasks_result = mysqli_query($conn, $tasks_query);
} elseif($user_role === 'secretary') {
    $tasks_result = null; // Secretary does not have tasks
} else {
    $tasks_stmt = $conn->prepare("SELECT * FROM tasks WHERE faculty_id = ? ORDER BY due_date ASC LIMIT 10");
    $tasks_stmt->bind_param("s", $user_faculty_id);
    $tasks_stmt->execute();
    $tasks_result = $tasks_stmt->get_result();
}

// ========================================
// FETCH UPCOMING DEADLINES
// ========================================

$thresholdDays = 3;
$today = new DateTime();
$upcomingDeadlines = [];
$today = new DateTime('now', new DateTimeZone('Asia/Manila'));

$deadline_query = "SELECT requirement_name, deadline_date FROM requirements_deadlines WHERE deadline_date >= NOW() ORDER BY deadline_date ASC";
$deadline_result = mysqli_query($conn, $deadline_query);

while($row = mysqli_fetch_assoc($deadline_result)) {
    $dueDate = new DateTime($row['deadline_date'], new DateTimeZone('Asia/Manila'));
    $dueDate->setTime(0, 0, 0);

    $upcomingDeadlines[] = [
        'name' => $row['requirement_name'],
        'date' => $dueDate->format('Y-m-d H:i:s')
    ];
}

if($user_role === 'admin') {
    $admin_unread = $conn->query("
        SELECT COUNT(*) as cnt 
        FROM notifications 
        WHERE accepted = 1 AND is_seen_by_admin = 0
    ")->fetch_assoc()['cnt'];

    $admin_acks = $conn->query("
        SELECT n.*, u.firstname, u.lastname 
        FROM notifications n
        LEFT JOIN users u ON u.faculty_id = n.faculty_id
        WHERE n.accepted = 1
        ORDER BY n.accepted_at DESC
        LIMIT 10
    ");
} else {
    $admin_unread = 0;
    $admin_acks = null;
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
    <link rel="stylesheet" href="dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>const userRole = "<?php echo $user_role; ?>"; const CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;</script>
    <script src="chart.js" defer></script>
    <script src="dashboard.js" defer></script>
    <title>NotiFi - Dashboard</title>
    <style>
        .search-bar {
            position: relative;
            transition: all 0.3s ease;
        }

        .clear-search {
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

        .clear-search:hover {
            color: #ef4444;
            background: #fee2e2;
        }

        .clear-search.visible {
            display: flex;
        }

        .search-input {
            padding-right: 36px;
        }
        .notification-bell-container {
            position: relative;
        }

        .notification-bell {
            position: relative;
            width: 40px;
            height: 40px;
            background: #e4e6eb;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.2s ease;
            border: none;
        }

        .notification-bell:hover {
            background: #d8dadf;
        }

        .notification-bell.active {
            background: #e7f3ff;
        }

        .notification-bell i {
            font-size: 20px;
            color: #050505;
        }

        .notification-bell.active i {
            color: #1877f2;
        }

        .notification-count {
            position: absolute;
            top: -4px;
            right: -4px;
            background: #f02849;
            color: white;
            border-radius: 10px;
            padding: 2px 6px;
            font-size: 11px;
            font-weight: 600;
            min-width: 18px;
            text-align: center;
            border: 2px solid white;
        }

        /* Notification Dropdown */
        .notification-dropdown {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 360px;
            max-height: 480px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.15);
            display: none;
            flex-direction: column;
            z-index: 1000;
            overflow: hidden;
        }

        .notification-dropdown.show {
            display: flex;
            animation: slideDown 0.2s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dropdown-header {
            padding: 16px 16px 8px;
            border-bottom: 1px solid #e4e6eb;
        }

        .dropdown-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .dropdown-title h2 {
            font-size: 24px;
            font-weight: 700;
            color: #050505;
        }

        .mark-all-read {
            background: none;
            border: none;
            color: #1877f2;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 4px;
            transition: background 0.2s ease;
        }

        .mark-all-read:hover {
            background: #e7f3ff;
        }

        .dropdown-tabs {
            display: flex;
            gap: 8px;
            margin-top: 12px;
        }

        .tab-btn {
            flex: 1;
            padding: 8px 12px;
            background: none;
            border: none;
            border-radius: 6px;
            font-size: 15px;
            font-weight: 600;
            color: #65676b;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .tab-btn:hover {
            background: #f0f2f5;
        }

        .tab-btn.active {
            background: #e7f3ff;
            color: #1877f2;
        }

        .notifications-list {
            flex: 1;
            overflow-y: auto;
            max-height: 400px;
        }

        .notifications-list::-webkit-scrollbar {
            width: 8px;
        }

        .notifications-list::-webkit-scrollbar-track {
            background: #f0f2f5;
        }

        .notifications-list::-webkit-scrollbar-thumb {
            background: #bcc0c4;
            border-radius: 4px;
        }

        .notification-item {
            display: flex;
            gap: 12px;
            padding: 12px 16px;
            cursor: pointer;
            transition: background 0.2s ease;
            border-left: 3px solid transparent;
            text-decoration: none;
            color: inherit;
        }

        .notification-item:hover {
            background: #f0f2f5;
        }

        .notification-item.unread {
            background: #e7f3ff;
            border-left-color: #1877f2;
        }

        .notification-item.unread:hover {
            background: #d8ebff;
        }

        .notification-avatar {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 18px;
            flex-shrink: 0;
            position: relative;
        }

        .notification-icon {
            position: absolute;
            bottom: -2px;
            right: -2px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
        }

        .notification-icon.task {
            background: #1877f2;
            color: white;
        }

        .notification-icon.deadline {
            background: #f02849;
            color: white;
        }

        .notification-content {
            flex: 1;
            min-width: 0;
        }

        .notification-text {
            font-size: 14px;
            line-height: 1.4;
            color: #050505;
            margin-bottom: 4px;
        }

        .notification-text strong {
            font-weight: 600;
        }

        .notification-time {
            font-size: 13px;
            color: #65676b;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .unread-dot {
            width: 8px;
            height: 8px;
            background: #1877f2;
            border-radius: 50%;
            margin-left: 8px;
        }

        .dropdown-footer {
            padding: 12px 16px;
            border-top: 1px solid #e4e6eb;
            text-align: center;
        }

        .see-all-link {
            display: inline-block;
            padding: 8px 16px;
            color: #1877f2;
            text-decoration: none;
            font-size: 15px;
            font-weight: 600;
            border-radius: 6px;
            transition: background 0.2s ease;
        }

        .see-all-link:hover {
            background: #e7f3ff;
        }

        .empty-state {
            padding: 48px 24px;
            text-align: center;
            color: #65676b;
        }

        .empty-state i {
            font-size: 48px;
            color: #bcc0c4;
            margin-bottom: 12px;
        }

        .notification-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: transparent;
            display: none;
            z-index: 999;
        }

        .notification-overlay.show {
            display: block;
        }
    </style>
</head>
<body>
    <?php if(isset($_SESSION['success_message'])): ?>
    <div class="session-alert session-alert-success" id="successAlert">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
            <polyline points="22 4 12 14.01 9 11.01"></polyline>
        </svg>
        <span><?php echo htmlspecialchars($_SESSION['success_message']); ?></span>
        <button onclick="this.parentElement.remove()" class="alert-close">&times;</button>
    </div>
    <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>

    <?php if(isset($_SESSION['error_message'])): ?>
    <div class="session-alert session-alert-error" id="errorAlert">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="15" y1="9" x2="9" y2="15"></line>
            <line x1="9" y1="9" x2="15" y2="15"></line>
        </svg>
        <span><?php echo htmlspecialchars($_SESSION['error_message']); ?></span>
        <button onclick="this.parentElement.remove()" class="alert-close">&times;</button>
    </div>
    <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php $nav_active = 'dashboard'; include 'nav_sidebar.php'; ?>

        <!-- Header with Welcome and Notification Bell -->
         <header class="welcome-header">
        <div class="header-content">
            <div class="welcome-text">
                <h1>Welcome, <?php echo htmlspecialchars($firstname);?></h1>
                <span class="welcome-subtitle">Here's what's happening with your repository today</span>
            </div>
            
            <div class="notification-bell-container">
    <?php if($user_role === 'admin'): ?>
    <button class="notification-bell <?php echo $admin_unread > 0 ? 'active' : ''; ?>" id="notificationBell">
        <i class="fas fa-bell"></i>
        <?php if($admin_unread > 0): ?>
            <span class="notification-count" id="notificationCount"><?php echo $admin_unread; ?></span>
        <?php endif; ?>
    </button>

    <div class="notification-dropdown" id="notificationDropdown">
        <div class="dropdown-header">
            <div class="dropdown-title">
                <h2>Acknowledgements</h2>
                <button class="mark-all-read" id="markAllRead">Mark all seen</button>
            </div>
            <div class="dropdown-tabs">
                <button class="tab-btn active" data-tab="all">All</button>
                <button class="tab-btn" data-tab="unread">New</button>
            </div>
        </div>
        <div class="notifications-list" id="notificationsList">
            <?php if($admin_acks->num_rows > 0):
                while($ack = $admin_acks->fetch_assoc()): 
                    $name = trim($ack['firstname'] . ' ' . $ack['lastname']);
                    $initials = strtoupper(substr($ack['firstname'], 0, 1) . substr($ack['lastname'], 0, 1));
                    $type_label = match(true) {
                        in_array($ack['type'], ['task_assigned', 'task_updated'])       => 'Task',
                        in_array($ack['type'], ['deadline_added', 'deadline_updated'])  => 'Deadline',
                        $ack['type'] === 'submission' && (
                            str_contains($ack['title'] ?? '', 'Resubmission') ||
                            str_contains($ack['message'] ?? '', 'needs revision')
                        )                                                                => 'Resubmission',
                        $ack['type'] === 'submission' && (
                            str_contains($ack['title'] ?? '', 'Approved') ||
                            str_contains($ack['message'] ?? '', 'has been approved')
                        )                                                                => 'Approved',
                        $ack['type'] === 'submission'                                   => 'Submission',
                        $ack['type'] === 'announcement'                                 => 'Announcement',
                        default                                                          => 'Announcement'
                    };
            ?>
                <div class="notification-item <?php echo !$ack['is_seen_by_admin'] ? 'unread' : ''; ?>">
                    <div class="notification-avatar">
                        <?php echo $initials; ?>
                        <div class="notification-icon task">
                            <i class="fas fa-check" style="font-size:9px;"></i>
                        </div>
                    </div>
                    <div class="notification-content">
                        <div class="notification-text">
                            <strong><?php echo htmlspecialchars($name); ?></strong>
                            acknowledged "<?php echo htmlspecialchars($ack['title']); ?>"
                            <?php
                            $badge_style = match($type_label) {
                                'Resubmission' => 'background:#fff7ed;color:#ea580c;',
                                'Approved'     => 'background:#f0fdf4;color:#16a34a;',
                                'Task'         => 'background:#eff6ff;color:#2563eb;',
                                'Deadline'     => 'background:#fef2f2;color:#dc2626;',
                                default        => 'background:#f5f3ff;color:#7c3aed;',
                            };
                            ?>
                            <span style="font-size:.7rem;<?php echo $badge_style; ?>padding:1px 6px;border-radius:4px;margin-left:4px;font-weight:600;"><?php echo $type_label; ?></span>
                        </div>
                        <div class="notification-time">
                            <i class="far fa-clock"></i>
                            <?php echo $ack['accepted_at'] ? timeAgo($ack['accepted_at']) : timeAgo($ack['created_at']); ?>
                            <?php if(!$ack['is_seen_by_admin']): ?>
                                <span class="unread-dot"></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endwhile; else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>No acknowledgements yet</h3>
                    <p>Faculty acknowledgements will appear here</p>
                </div>
            <?php endif; ?>
        </div>
        <div class="dropdown-footer">
            <a href="admin_acknowledgements.php" class="see-all-link">See all acknowledgements</a>
        </div>
    </div>

    <?php elseif($user_role === 'secretary'): ?>
    <div style="width:40px;"></div>

    <?php elseif($user_role === 'faculty'): ?>
<button class="notification-bell <?php echo $unread_notifications > 0 ? 'active' : ''; ?>" id="notificationBell">
    <i class="fas fa-bell"></i>
    <?php if($unread_notifications > 0): ?>
        <span class="notification-count" id="notificationCount"><?php echo $unread_notifications; ?></span>
    <?php endif; ?>
</button>

<div class="notification-dropdown" id="notificationDropdown">
    <div class="dropdown-header">
        <div class="dropdown-title">
            <h2>Notifications</h2>
            <button class="mark-all-read" id="markAllRead">Mark all read</button>
        </div>
        <div class="dropdown-tabs">
            <button class="tab-btn active" data-tab="all">All</button>
            <button class="tab-btn" data-tab="unread">Unread</button>
        </div>
    </div>
    <div class="notifications-list" id="notificationsList">
        <?php if(!empty($recent_notifications)): ?>
            <?php foreach($recent_notifications as $notif): ?>
            <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>">
                <div class="notification-avatar">
                    <?php echo strtoupper(substr($firstname, 0, 1)); ?>
                    <div class="notification-icon task">
                        <i class="fas fa-bell" style="font-size:9px;"></i>
                    </div>
                </div>
                <div class="notification-content">
                    <div class="notification-text"><?php echo htmlspecialchars($notif['message']); ?></div>
                    <div class="notification-time">
                        <i class="far fa-clock"></i>
                        <?php echo timeAgo($notif['created_at']); ?>
                        <?php if(!$notif['is_read']): ?>
                            <span class="unread-dot"></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-bell-slash"></i>
                <h3>No notifications</h3>
                <p>You're all caught up!</p>
            </div>
        <?php endif; ?>
    </div>
    <div class="dropdown-footer">
        <a href="faculty_notifications.php" class="see-all-link">See all notifications</a>
    </div>
</div>
<?php endif; ?>
</div>
    </header>
 <!-- Overlay -->
    <div class="notification-overlay" id="notificationOverlay"></div>
        <!-- Main Content Area -->
        <main class="main-content">
            <section class="submission-rate">
                <canvas id="submissionChart"></canvas>
            </section>

            <section class="deadlines-section">
                <?php if($user_role === 'secretary'): ?>
                <div class="deadline-card" style="cursor: default; pointer-events: none;">
                <?php else: ?>
                <a href="<?php echo ($user_role === 'admin') ? 'requirements_list.php' : 'faculty_view_all_requirements.php'; ?>" class="deadline-card">
                <?php endif; ?>
                    <div class="deadlines">
                        <div class="card-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" 
                                fill="none" 
                                viewBox="0 0 24 24" 
                                stroke-width="1.5" 
                                stroke="currentColor" 
                                class="size-6">
                                <path stroke-linecap="round" 
                                stroke-linejoin="round" 
                                d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z" />
                            </svg>
                        </div>

                        <h4 class="card-title">Submission Deadline</h4>

                        <div class="deadline-info">
                            <span class="deadline-label">Due Date</span>
                            <span class="deadline-date"><?php echo $deadline_date; ?></span>
                        </div>

                        <?php if($user_role !== 'secretary'): ?>
                        <div class="card-footer">
                            Click to view all deadlines &rarr;
                        </div>
                        <?php endif; ?>
                    </div>
                <?php if($user_role === 'secretary'): ?>
                </div>
                <?php else: ?>
                </a>
                <?php endif; ?>
            </section>
                
            <section class="alarm">
    <div class="alarm-card">
        <div class="alarm-card-inner">
            <div class="alarm-icon-wrap">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                </svg>
            </div>
            <div class="alarm-content">
                <span class="alarm-label">Upcoming Deadline</span>
                <span class="alarm-title">
                    <?php echo htmlspecialchars($deadline_name); ?>
                </span>
                <?php if($deadline_date): ?>
                    <span class="alarm-date">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                        </svg>
                        Due <?php echo $deadline_date; ?>
                    </span>
                <?php else: ?>
                    <span class="alarm-date" style="opacity:0.7;">No upcoming deadlines</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

            <?php if($user_role !== 'secretary'): ?>
            <section class="tasks">
                <div class="tasks-header">
                    <div class="tasks-title">
                        <h3>Active Tasks</h3>
                    </div>
                    
                    <div class="search-bar">
    <svg xmlns="http://www.w3.org/2000/svg" 
        width="18" height="18" 
        viewBox="0 0 24 24" 
        fill="none" 
        stroke="currentColor" 
        stroke-width="2" 
        stroke-linecap="round" 
        stroke-linejoin="round" 
        class="search-icon">
        <circle cx="11" cy="11" r="8"/>
        <path d="m21 21-4.35-4.35"/>
    </svg>
    <input id="searchInput" class="search-input" type="search" placeholder="Search by ID, name, title, priority, or status…">
    <button id="clearBtn" type="button" aria-label="Clear search">
        <svg xmlns="http://www.w3.org/2000/svg" 
            width="16" height="16"
            viewBox="0 0 24 24" 
            fill="none" 
            stroke="currentColor" 
            stroke-width="2" 
            stroke-linecap="round" 
            stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"/>
            <line x1="6" y1="6" x2="18" y2="18"/>
        </svg>
    </button>
</div>
                    
                    <?php if($user_role === 'admin'): ?>
                    <a href="assign_task.php" class="btn-create-task">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        Create Task
                    </a>
                    <?php endif; ?>
                </div>

                <div class="table-container">
                    <table class="active-tasks">
    <thead>
        <tr>
            <th>Faculty ID</th>
            <th>Faculty</th>
            <th>Title</th>
            <th>Priority</th>
            <th>Status</th>
            <th>Due Date</th>
            <th>Program</th>
            <th>Actions</th>
        </tr>
    </thead>
            <tbody>
                <?php 
                if(mysqli_num_rows($tasks_result) > 0) {
                    while($task = mysqli_fetch_assoc($tasks_result)) { 
                        // Status class
                        $statusClass = '';
                        switch($task['status']) {
                            case 'In Progress': $statusClass = 'status-progress'; break;
                            case 'Completed': $statusClass = 'status-completed'; break;
                            case 'Pending': $statusClass = 'status-pending'; break;
                            case 'Overdue': $statusClass = 'status-overdue'; break;
                        }
                        
                        // Handle priority - with fallback calculation if missing
                        $priority = !empty($task['priority']) ? strtoupper(trim($task['priority'])) : '';
                        
                        // If priority is empty or invalid, calculate it from due date
                        if (!in_array($priority, ['HIGH', 'MODERATE', 'LOW'])) {
                            $today = new DateTime();
                            $today->setTime(0, 0, 0);
                            $dueDate = new DateTime($task['due_date']);
                            $dueDate->setTime(0, 0, 0);
                            $interval = $today->diff($dueDate);
                            $days_until_due = (int)$interval->format('%r%a');
                            
                            if ($days_until_due < 0) {
                                $priority = 'HIGH';
                            } elseif ($days_until_due <= 7) {
                                $priority = 'HIGH';
                            } elseif ($days_until_due <= 14) {
                                $priority = 'MODERATE';
                            } else {
                                $priority = 'LOW';
                            }
                        }
                        
                        // Set priority class
                        $priorityClass = '';
                        switch($priority) {
                            case 'HIGH': $priorityClass = 'priority-high'; break;
                            case 'MODERATE': $priorityClass = 'priority-moderate'; break;
                            case 'LOW': $priorityClass = 'priority-low'; break;
                            default: $priorityClass = 'priority-moderate'; break;
                        }
                ?>
                <tr>
                    <td><span class="faculty-id"><?php echo htmlspecialchars($task['faculty_id']); ?></span></td>
                    <td>
                        <div class="faculty-info">
                            <div class="faculty-avatar">
                                <?php 
                                    $initials = '';
                                    $names = explode(' ', $task['faculty_name']);
                                    foreach($names as $name) {
                                        $initials .= substr($name, 0, 1);
                                    }
                                    echo strtoupper($initials);
                                ?>
                            </div>
                            <span class="faculty-name"><?php echo htmlspecialchars($task['faculty_name']); ?></span>
                        </div>
                    </td>
                    <td><?php echo htmlspecialchars($task['title']); ?></td>
                    <td>
                        <span class="priority-badge <?php echo $priorityClass; ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="8" x2="12" y2="12"/>
                                <line x1="12" y1="16" x2="12.01" y2="16"/>
                            </svg>
                            <?php echo htmlspecialchars($priority); ?>
                        </span>
                    </td>
                    <td>
                        <span class="status-badge <?php echo $statusClass; ?>">
                            <?php echo htmlspecialchars($task['status']); ?>
                        </span>
                    </td>
                    <td><?php echo date('m/d/Y', strtotime($task['due_date'])); ?></td>
                    <td>
                        <span class="program-badge"><?php echo htmlspecialchars($task['program']); ?></span>
                    </td>
                    <td>
                        <a href="view_task.php?id=<?php echo $task['id']; ?>" class="btn-view">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            View
                        </a>
                    </td>
                </tr>
                <?php 
                    }
                } else {
                    echo '<tr><td colspan="8" style="text-align: center; padding: 40px; color: #64748b;">No active tasks found</td></tr>';
                }
                ?>
            </tbody>
        </table>
                </div>
            </section>
            <?php endif; ?>
        </main>
    </div>

    <?php
        $conn->close();
    ?>

    <script>
    const upcomingDeadlines = <?php echo json_encode($upcomingDeadlines); ?>;

    function requestAndNotify() {
        if (!("Notification" in window)) return;

        const now = new Date();

        if (Notification.permission !== "granted") {
            Notification.requestPermission().then(permission => {
                if (permission === "granted") showNotifications();
            });
        } else {
            showNotifications();
        }

        function showNotifications() {
            upcomingDeadlines.forEach(dl => {
                const deadlineDate = new Date(dl.date);
                if (deadlineDate >= now) {
                    new Notification("Upcoming Deadline!", {
                        body: `${dl.name} is due on ${deadlineDate.toLocaleString('en-PH', {
                            year: 'numeric',
                            month: 'short',
                            day: 'numeric',
                            hour: 'numeric',
                            minute: 'numeric',
                            hour12: true
                        })}`,
                        icon: "assets/images/bucket.svg"
                    });
                }
            });
        }
    }

    requestAndNotify();
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const alerts = document.querySelectorAll('.session-alert');
        alerts.forEach(alert => {
            setTimeout(() => {
                alert.style.opacity = '0';
                alert.style.transform = 'translateX(400px)';
                setTimeout(() => alert.remove(), 300);
            }, 5000);
        });
    });
    </script>

        <script>
        // Notification Dropdown Functionality
        const notificationBell = document.getElementById('notificationBell');
        const notificationDropdown = document.getElementById('notificationDropdown');
        const notificationOverlay = document.getElementById('notificationOverlay');
        const markAllReadBtn = document.getElementById('markAllRead');
        const tabBtns = document.querySelectorAll('.tab-btn');

        if (notificationBell) {
            // Toggle dropdown
            notificationBell.addEventListener('click', (e) => {
                e.stopPropagation();
                const isOpen = notificationDropdown.classList.contains('show');
                
                if (isOpen) {
                    closeDropdown();
                } else {
                    openDropdown();
                }
            });

            function openDropdown() {
                notificationDropdown.classList.add('show');
                notificationOverlay.classList.add('show');
                notificationBell.classList.add('active');
            }

            function closeDropdown() {
                notificationDropdown.classList.remove('show');
                notificationOverlay.classList.remove('show');
                notificationBell.classList.remove('active');
            }

            // Close when clicking overlay
            notificationOverlay.addEventListener('click', closeDropdown);

            // Prevent dropdown from closing when clicking inside
            notificationDropdown.addEventListener('click', (e) => {
                e.stopPropagation();
            });

            // Mark all as read
           if (markAllReadBtn) {
                    markAllReadBtn.addEventListener('click', () => {
                        const endpoint = '<?php echo $user_role; ?>' === 'admin' 
                            ? 'mark_admin_seen.php' 
                            : 'mark_all_read.php';

                        fetch(endpoint, { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'csrf_token=' + encodeURIComponent(CSRF_TOKEN) })
                        .then(r => r.json())
                        .then(data => {
                            if (data.success) {
                                document.querySelectorAll('.notification-item.unread').forEach(el => {
                                    el.classList.remove('unread');
                                    el.querySelector('.unread-dot')?.remove();
                                });
                                const badge = document.getElementById('notificationCount');
                                if (badge) badge.remove();
                                document.getElementById('notificationBell')?.classList.remove('active');
                            }
                        });
                    });
                }

            // Tab switching
            tabBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    tabBtns.forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    
                    const tab = btn.dataset.tab;
                    const allItems = document.querySelectorAll('.notification-item');
                    
                    if (tab === 'unread') {
                        allItems.forEach(item => {
                            if (item.classList.contains('unread')) {
                                item.style.display = 'flex';
                            } else {
                                item.style.display = 'none';
                            }
                        });
                    } else {
                        allItems.forEach(item => {
                            item.style.display = 'flex';
                        });
                    }
                });
            });
        }
    </script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchInput');
    const clearBtn = document.getElementById('clearBtn');
    const tableRows = document.querySelectorAll('.active-tasks tbody tr');
    const filterLinks = document.querySelectorAll('.filter-list a');
    
    // Function to smoothly scroll to the tasks table
    function scrollToTasksTable() {
        const tasksSection = document.querySelector('.tasks');
        
        if (tasksSection) {
            const headerHeight = document.querySelector('.welcome-header')?.offsetHeight || 0;
            const offset = 20; // Additional spacing from top
            const elementPosition = tasksSection.getBoundingClientRect().top + window.pageYOffset;
            const offsetPosition = elementPosition - headerHeight - offset;
            
            window.scrollTo({
                top: offsetPosition,
                behavior: 'smooth'
            });
        }
    }
    
    // Function to scroll to first visible row
    function scrollToFirstVisibleRow() {
        const firstVisibleRow = Array.from(tableRows).find(row => 
            row.style.display !== 'none' && window.getComputedStyle(row).display !== 'none'
        );
        
        if (firstVisibleRow) {
            const headerHeight = document.querySelector('.welcome-header')?.offsetHeight || 0;
            const tasksHeader = document.querySelector('.tasks-header')?.offsetHeight || 0;
            const offset = 20;
            const elementPosition = firstVisibleRow.getBoundingClientRect().top + window.pageYOffset;
            const offsetPosition = elementPosition - headerHeight - tasksHeader - offset;
            
            window.scrollTo({
                top: offsetPosition,
                behavior: 'smooth'
            });
        }
    }
    
    // Toggle clear button visibility
    function toggleClearButton() {
        if (searchInput && searchInput.value.trim() !== '') {
            clearBtn.classList.add('visible');
        } else {
            clearBtn.classList.remove('visible');
        }
    }
    
    // Clear search function
    function clearSearch() {
        if (searchInput) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
            searchInput.focus();
            toggleClearButton();
        }
    }
    
    // Clear button click handler
    if (clearBtn) {
        clearBtn.addEventListener('click', clearSearch);
    }
    
    // Search functionality with auto-scroll
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase().trim();
            toggleClearButton();
            
            let visibleCount = 0;
            
            tableRows.forEach(row => {
                // Skip the "no tasks" row
                if (row.querySelector('td[colspan]')) {
                    return;
                }
                
                const facultyId = row.querySelector('.faculty-id')?.textContent.toLowerCase() || '';
                const facultyName = row.querySelector('.faculty-name')?.textContent.toLowerCase() || '';
                const title = row.cells[2]?.textContent.toLowerCase() || '';
                const priority = row.querySelector('.priority-badge')?.textContent.toLowerCase() || '';
                const status = row.querySelector('.status-badge')?.textContent.toLowerCase() || '';
                const program = row.querySelector('.program-badge')?.textContent.toLowerCase() || '';
                
                const rowText = `${facultyId} ${facultyName} ${title} ${priority} ${status} ${program}`;
                
                if (rowText.includes(searchTerm)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Auto-scroll to first search result
            if (searchTerm !== '') {
                setTimeout(() => {
                    scrollToFirstVisibleRow();
                }, 50);
            }
            
            // Show "no results" message if no matches found
            const tbody = document.querySelector('.active-tasks tbody');
            let noResultsRow = tbody.querySelector('.no-results-row');
            
            if (visibleCount === 0 && searchTerm !== '') {
                if (!noResultsRow) {
                    noResultsRow = document.createElement('tr');
                    noResultsRow.className = 'no-results-row';
                    noResultsRow.innerHTML = `
                        <td colspan="8" style="text-align: center; padding: 40px; color: #64748b;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom: 12px; opacity: 0.5;">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="m21 21-4.35-4.35"/>
                            </svg>
                            <div>No tasks match your search "${searchTerm}"</div>
                        </td>
                    `;
                    tbody.appendChild(noResultsRow);
                } else {
                    noResultsRow.style.display = '';
                    noResultsRow.querySelector('div').textContent = `No tasks match your search "${searchTerm}"`;
                }
            } else {
                if (noResultsRow) {
                    noResultsRow.style.display = 'none';
                }
            }
        });
        
        // Clear search on Escape key
        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                clearSearch();
            }
        });
    }
    
    // Filter functionality with auto-scroll
    filterLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Remove active class from all filters
            filterLinks.forEach(l => l.parentElement.classList.remove('active'));
            
            // Add active class to clicked filter
            this.parentElement.classList.add('active');
            
            // Get filter type
            const filterType = this.classList.contains('all-status') ? 'all' :
                              this.classList.contains('overdue') ? 'overdue' :
                              this.classList.contains('pending') ? 'pending' :
                              this.classList.contains('in-progress') ? 'in-progress' :
                              this.classList.contains('checkmark') ? 'completed' : 'all';
            
            let visibleCount = 0;
            
            // Filter table rows
            tableRows.forEach(row => {
                // Skip the "no tasks" row
                if (row.querySelector('td[colspan]')) {
                    row.style.display = 'none';
                    return;
                }
                
                const statusBadge = row.querySelector('.status-badge');
                const status = statusBadge?.textContent.trim().toLowerCase() || '';
                
                if (filterType === 'all') {
                    row.style.display = '';
                    visibleCount++;
                } else if (filterType === 'in-progress' && status === 'in progress') {
                    row.style.display = '';
                    visibleCount++;
                } else if (status === filterType) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Auto-scroll to tasks section after filtering
            setTimeout(() => {
                if (visibleCount > 0) {
                    scrollToFirstVisibleRow();
                } else {
                    scrollToTasksTable();
                }
            }, 100);
            
            // Show "no results" message if no matches found
            const tbody = document.querySelector('.active-tasks tbody');
            let noResultsRow = tbody.querySelector('.no-results-row');
            
            if (visibleCount === 0) {
                if (!noResultsRow) {
                    noResultsRow = document.createElement('tr');
                    noResultsRow.className = 'no-results-row';
                    noResultsRow.innerHTML = `
                        <td colspan="8" style="text-align: center; padding: 40px; color: #64748b;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom: 12px; opacity: 0.5;">
                                <path d="M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z"/>
                            </svg>
                            <div>No ${filterType === 'all' ? '' : filterType} tasks found</div>
                        </td>
                    `;
                    tbody.appendChild(noResultsRow);
                } else {
                    noResultsRow.style.display = '';
                    noResultsRow.querySelector('div').textContent = `No ${filterType === 'all' ? '' : filterType} tasks found`;
                }
            } else {
                if (noResultsRow) {
                    noResultsRow.style.display = 'none';
                }
            }
        });
    });
});
</script>

<script>
    // Real-time notification checking
    <?php if($user_role === 'faculty'): ?>
    
    // Request permission on page load
    if ("Notification" in window && Notification.permission === "default") {
        Notification.requestPermission();
    }

    // Check for new notifications every 30 seconds
    setInterval(checkNewNotifications, 30000);

    // Also check immediately when page loads
    setTimeout(checkNewNotifications, 2000);

    function checkNewNotifications() {
        fetch('check_notifications.php')
            .then(response => response.json())
            .then(data => {
                if (data.new_notifications > 0) {
                    // Update badge count
                    const badge = document.getElementById('notificationCount');
                    if (badge) {
                        badge.textContent = data.total_unread;
                        badge.style.display = 'block';
                    } else if (data.total_unread > 0) {
                        // Create badge if it doesn't exist
                        const bell = document.getElementById('notificationBell');
                        if (bell && !badge) {
                            const newBadge = document.createElement('span');
                            newBadge.className = 'notification-count';
                            newBadge.id = 'notificationCount';
                            newBadge.textContent = data.total_unread;
                            bell.appendChild(newBadge);
                        }
                    }
                    
                    // Show browser notification for most recent
                    if (Notification.permission === "granted" && data.latest) {
                        new Notification(data.latest.title, {
                            body: data.latest.message,
                            icon: "assets/images/bucket.svg",
                            tag: 'notifi-' + data.latest.id
                        });
                    }
                }
            })
            .catch(error => console.error('Error checking notifications:', error));
    }
    
    <?php endif; ?>

    <?php if($user_role === 'admin'): ?>
setInterval(() => {
    fetch('check_admin_notifications.php')
    .then(r => r.json())
    .then(data => {
        const badge = document.getElementById('notificationCount');
        const bell = document.getElementById('notificationBell');
        if (data.unread > 0) {
            if (badge) badge.textContent = data.unread;
            else if (bell) {
                const span = document.createElement('span');
                span.className = 'notification-count';
                span.id = 'notificationCount';
                span.textContent = data.unread;
                bell.appendChild(span);
            }
            bell?.classList.add('active');
        }
    });
}, 30000);
<?php endif; ?>
    </script>

</body>
</html>