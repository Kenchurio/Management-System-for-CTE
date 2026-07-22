<?php
require_once 'session_config.php';
include("database.php");

if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare("SELECT firstname, lastname, role, faculty_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $firstname       = $row['firstname'];
    $lastname        = $row['lastname'];
    $user_role       = $row['role'];
    $user_faculty_id = $row['faculty_id'];
} else {
    // User not found — force logout
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}
$stmt->close();

if($user_role !== 'faculty') {
    header("Location: dashboard.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $_SESSION['success_message'] = "Invalid request.";
        header("Location: faculty_notifications.php"); exit();
    }
    if (isset($_POST['mark_all_read'])) {
        $s = $conn->prepare("UPDATE notifications SET is_read=1, accepted=1, accepted_at=NOW() WHERE faculty_id=? AND is_read=0");
        $s->bind_param("s", $user_faculty_id);
        $s->execute(); $s->close();
        $_SESSION['success_message'] = "All notifications marked as read!";
        header("Location: faculty_notifications.php"); exit();
    }
    if (isset($_POST['accept_id']) && !empty($_POST['accept_id'])) {
        $nid = intval($_POST['accept_id']);
        $s = $conn->prepare("UPDATE notifications SET is_read=1, accepted=1, accepted_at=NOW() WHERE id=? AND faculty_id=?");
        $s->bind_param("is", $nid, $user_faculty_id);
        $s->execute(); $s->close();
        $_SESSION['success_message'] = "Notification accepted!";
        header("Location: faculty_notifications.php"); exit();
    }
    if (isset($_POST['delete_id']) && !empty($_POST['delete_id'])) {
        $nid = intval($_POST['delete_id']);
        $s = $conn->prepare("DELETE FROM notifications WHERE id=? AND faculty_id=?");
        $s->bind_param("is", $nid, $user_faculty_id);
        $s->execute(); $s->close();
        $_SESSION['success_message'] = "Notification deleted.";
        header("Location: faculty_notifications.php"); exit();
    }
}

$per_page = 10;
$page     = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset   = ($page - 1) * $per_page;

$c = $conn->prepare("SELECT COUNT(*) as total FROM notifications WHERE faculty_id=?");
$c->bind_param("s", $user_faculty_id);
$c->execute();
$total = $c->get_result()->fetch_assoc()['total'];
$c->close();
$total_pages = ceil($total / $per_page);

$ns = $conn->prepare("SELECT n.*, t.title as task_title FROM notifications n LEFT JOIN tasks t ON n.task_id=t.id WHERE n.faculty_id=? ORDER BY n.created_at DESC LIMIT ? OFFSET ?");
$ns->bind_param("sii", $user_faculty_id, $per_page, $offset);
$ns->execute();
$notifications_result = $ns->get_result();

$u = $conn->prepare("SELECT COUNT(*) as c FROM notifications WHERE faculty_id=? AND is_read=0");
$u->bind_param("s", $user_faculty_id);
$u->execute();
$unread_count = $u->get_result()->fetch_assoc()['c'];
$u->close();

function timeAgo($dt) {
    date_default_timezone_set('Asia/Manila');
    $diff = time() - strtotime($dt);
    if ($diff < 60)     return "Just now";
    if ($diff < 3600)   { $m = floor($diff/60);  return "$m minute".($m>1?"s":"")." ago"; }
    if ($diff < 86400)  { $h = floor($diff/3600); return "$h hour".($h>1?"s":"")." ago"; }
    if ($diff < 172800) return "Yesterday";
    return date('M d, Y g:i A', strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Notifications</title>
    <style>
        :root {
            --blue-100: #dbeafe;
            --blue-600: #2563eb;
            --blue-700: #1d4ed8;

            --green-100: #d1fae5;
            --green-600: #16a34a;
            --green-700: #15803d;

            --red-100:  #fee2e2;
            --red-500:  #ef4444;
            --red-600:  #dc2626;

            --amber-100: #fef3c7;
            --amber-600: #d97706;

            --slate-50:  #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-300: #cbd5e1;
            --slate-400: #94a3b8;
            --slate-500: #64748b;
            --slate-600: #475569;
            --slate-700: #334155;
            --slate-800: #1e293b;
            --slate-900: #0f172a;

            --purple-50:  #f5f3ff;
            --purple-100: #ede9fe;
            --purple-600: #7c3aed;
            --purple-700: #6d28d9;
            --brand:      #534AB7;
            --brand-dark: #4238a0;

            --shadow-sm: 0 1px 3px rgba(0,0,0,.06);
            --shadow-md: 0 2px 16px rgba(0,0,0,.08);

            --radius-sm:   8px;
            --radius-md:   10px;
            --radius-lg:   12px;
            --radius-xl:   16px;
            --radius-full: 20px;

            --transition: all .18s ease;
            --nav-height: 54px;
        }

        *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--slate-100);
            min-height: 100vh;
            color: var(--slate-800);
            line-height: 1.6;
        }

        /* ── TOP NAV (matches view_task.php exactly) ── */
        .top-nav {
            background: #fff;
            border-bottom: 1px solid var(--slate-200);
            height: var(--nav-height);
            display: flex;
            align-items: center;
            padding: 0 28px;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: var(--shadow-sm);
        }

        .nav-back {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 500;
            color: var(--slate-500);
            text-decoration: none;
            padding: 6px 12px 6px 8px;
            border-radius: var(--radius-sm);
            transition: var(--transition);
            white-space: nowrap;
        }
        .nav-back:hover { background: var(--slate-100); color: var(--slate-900); }
        .nav-back svg   { width:15px; height:15px; flex-shrink:0; }

        .nav-sep {
            width: 1px;
            height: 20px;
            background: var(--slate-200);
            margin: 0 14px;
            flex-shrink: 0;
        }

        .nav-crumbs {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            flex: 1;
            min-width: 0;
            overflow: hidden;
        }
        .nav-crumbs .dim  { color: var(--slate-400); white-space: nowrap; }
        .nav-crumbs .sep  { color: var(--slate-300); }
        .nav-crumbs .bold { font-weight: 700; color: var(--slate-900); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
            margin-left: 12px;
        }

        .nav-name { font-size: 13px; color: var(--slate-500); font-weight: 500; }

        .nav-avatar {
            width: 30px; height: 30px;
            border-radius: 50%;
            background: var(--blue-100);
            color: var(--blue-700);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
            flex-shrink: 0;
        }

        /* ── PAGE WRAPPER ── */
        .wrap {
            max-width: 720px;
            margin: 32px auto 64px;
            padding: 0 24px;
        }

        /* ── ALERT ── */
        .alert {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px 16px;
            border-radius: var(--radius-md);
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 18px;
            border-left: 4px solid var(--green-600);
            background: var(--green-100);
            color: var(--green-600);
        }

        /* ── PAGE HEADING ── */
        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            gap: 10px;
            flex-wrap: wrap;
        }
        .heading-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .page-heading h1 {
            font-size: 20px;
            font-weight: 700;
            color: var(--slate-900);
            display: flex;
            align-items: center;
            gap: 9px;
        }
        .unread-pill {
            font-size: 11px;
            font-weight: 700;
            color: #fff;
            background: var(--brand);
            border-radius: var(--radius-full);
            padding: 3px 10px;
        }

        .btn-mark-all {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 18px;
            background: var(--green-600);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
            white-space: nowrap;
        }
        .btn-mark-all:hover { background: var(--green-700); }

        /* ── NOTIFICATION LIST ── */
        .notif-list { display: flex; flex-direction: column; gap: 12px; }

        /* ── CARD (mirrors view_task card style) ── */
        .notif-card {
            background: #fff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-xl);
            padding: 16px 18px;
            position: relative;
            transition: box-shadow .2s;
            border-left: 4px solid transparent;
            box-shadow: var(--shadow-sm);
        }
        .notif-card:hover { box-shadow: var(--shadow-md); }
        .notif-card.unread       { border-left-color: var(--brand); }
        .notif-card.accepted-card { border-left-color: var(--green-600); }

        /* ── CARD INNER ── */
        .card-inner {
            display: flex;
            gap: 14px;
            align-items: flex-start;
        }

        /* ── ICON ── */
        .notif-icon {
            width: 40px; height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
            margin-top: 2px;
        }
        .notif-icon.sky    { background: #E0F2FE; color: #0369A1; }
        .notif-icon.amber  { background: var(--amber-100); color: #854F0B; }
        .notif-icon.purple { background: var(--purple-100); color: var(--brand); }
        .notif-icon.task   { background: var(--purple-100); color: var(--brand); }

        /* ── CARD CONTENT ── */
        .card-content { flex: 1; min-width: 0; }

        .card-title-row {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 4px;
            padding-right: 30px;
        }
        .unread-dot {
            width: 8px; height: 8px;
            border-radius: 50%;
            background: var(--brand);
            flex-shrink: 0;
        }
        .notif-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--slate-900);
            line-height: 1.3;
        }

        .notif-msg {
            font-size: 13px;
            color: var(--slate-600);
            line-height: 1.55;
            margin-bottom: 10px;
            word-break: break-word;
        }

        .card-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }
        .notif-time {
            font-size: 12px;
            color: var(--slate-400);
            display: flex;
            align-items: center;
            gap: 4px;
        }

        /* ── BADGES ── */
        .type-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 10px;
            border-radius: var(--radius-full);
            font-size: 11px;
            font-weight: 600;
        }
        .badge-announcement { background: var(--purple-100); color: var(--purple-700); }
        .badge-urgent       { background: var(--red-100);    color: var(--red-600); }
        .badge-resubmission { background: var(--amber-100);  color: #854F0B; }
        .badge-submission   { background: var(--green-100);  color: var(--green-700); }
        .badge-requirement  { background: var(--amber-100);  color: #854F0B; }
        .badge-task         { background: var(--purple-100); color: var(--brand); }

        /* Urgent card highlight */
        .notif-card.urgent-card {
            border-left: 3px solid var(--red-500);
        }
        .notif-card.urgent-card .notif-icon.purple {
            background: var(--red-100);
            color: var(--red-600);
        }

        /* Event time line inside notification body */
        .notif-event-time {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12px;
            font-weight: 600;
            color: #374151;
            background: #f1f5f9;
            border-radius: 6px;
            padding: 3px 9px;
            margin-top: 6px;
        }

        /* ── ACTION BUTTONS ── */
        .card-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .btn-act {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 7px 15px;
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-view {
            background: var(--slate-100);
            color: var(--slate-700);
            border-color: var(--slate-200);
        }
        .btn-view:hover { background: var(--slate-200); }

        .btn-accept {
            background: var(--green-600);
            color: #fff;
            border-color: var(--green-600);
        }
        .btn-accept:hover { background: var(--green-700); border-color: var(--green-700); }

        .btn-accepted {
            background: var(--green-100);
            color: var(--green-700);
            border-color: #86efac;
            cursor: default;
        }

        /* ── DELETE BUTTON ── */
        .del-btn {
            position: absolute;
            top: 14px; right: 14px;
            width: 26px; height: 26px;
            border-radius: var(--radius-sm);
            border: 1px solid var(--slate-200);
            background: #fff;
            color: var(--slate-400);
            font-size: 10px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }

        .del-confirm-btn {
            cursor: pointer;
        }
        
        .del-btn:hover { background: var(--red-100); border-color: #fca5a5; color: var(--red-600); }

        /* ── EMPTY STATE ── */
        .empty-state {
            background: #fff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-xl);
            padding: 64px 24px;
            text-align: center;
            box-shadow: var(--shadow-sm);
        }
        .empty-state i  { font-size: 40px; margin-bottom: 14px; display: block; color: var(--slate-300); }
        .empty-state h2 { font-size: 16px; color: var(--slate-600); margin-bottom: 6px; font-weight: 600; }
        .empty-state p  { font-size: 13px; color: var(--slate-400); }

        /* ── PAGINATION ── */
        .pagination {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 24px;
        }
        .pg-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 8px 16px;
            background: #fff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 600;
            color: var(--slate-600);
            text-decoration: none;
            transition: var(--transition);
        }
        .pg-btn:hover:not(.disabled) { border-color: var(--brand); color: var(--brand); }
        .pg-btn.disabled { opacity: .4; pointer-events: none; }
        .pg-info {
            padding: 8px 14px;
            background: var(--slate-50);
            border-radius: var(--radius-sm);
            font-size: 12px;
            color: var(--slate-500);
            font-weight: 600;
        }
        .pg-info strong { color: var(--slate-900); }

        /* ── DELETE MODAL ── */
        .del-modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,.45);
            z-index: 500;
            align-items: center;
            justify-content: center;
        }
        .del-modal.active { display: flex; }
        .del-box {
            background: #fff;
            border-radius: var(--radius-lg);
            padding: 28px;
            width: 90%;
            max-width: 360px;
            box-shadow: 0 20px 60px rgba(0,0,0,.18);
        }
        .del-box h3 { font-size: 16px; font-weight: 700; color: var(--slate-900); margin-bottom: 8px; }
        .del-box p  { font-size: 13px; color: var(--slate-500); margin-bottom: 20px; }
        .del-btns { display: flex; gap: 8px; justify-content: flex-end; }
        .del-cancel      { padding: 8px 18px; background: var(--slate-100); border: none; border-radius: var(--radius-sm); font-size: 13px; font-weight: 600; color: var(--slate-600); cursor: pointer; transition: var(--transition); }
        .del-cancel:hover { background: var(--slate-200); }
        .del-confirm-btn { padding: 8px 18px; background: var(--red-600); border: none; border-radius: var(--radius-sm); font-size: 13px; font-weight: 600; color: #fff; text-decoration: none; transition: var(--transition); }
        .del-confirm-btn:hover { background: var(--red-500); }
    </style>
</head>
<body>

<!-- TOP NAV — matches view_task.php structure -->
<nav class="top-nav">
    <a href="dashboard.php" class="nav-back">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 16 16" stroke="currentColor" stroke-width="2">
            <path d="M10 3L5 8l5 5"/>
        </svg>
        Dashboard
    </a>
    <div class="nav-sep"></div>
    <div class="nav-crumbs">
        <span class="dim">Dashboard</span>
        <span class="sep">›</span>
        <span class="bold">Notifications</span>
    </div>
    <div class="nav-right">
        <?php if($unread_count > 0): ?>
            <span style="font-size:12px;font-weight:700;color:#fff;background:var(--brand);border-radius:var(--radius-full);padding:3px 10px;"><?php echo $unread_count; ?> unread</span>
        <?php endif; ?>
        <span class="nav-name"><?php echo htmlspecialchars($firstname); ?></span>
        <div class="nav-avatar"><?php echo strtoupper(substr($firstname,0,1).substr($lastname,0,1)); ?></div>
    </div>
</nav>

<div class="wrap">

    <?php if(isset($_SESSION['success_message'])): ?>
        <div class="alert">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>

    <div class="page-heading">
        <h1><i class="fas fa-bell"></i> Notifications</h1>
        <?php if($unread_count > 0): ?>
            <form method="POST" action="faculty_notifications.php" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                <input type="hidden" name="mark_all_read" value="1">
                <button type="submit" class="btn-mark-all" style="cursor:pointer;">
                    <i class="fas fa-check-double"></i> Mark all as read
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="notif-list">
    <?php if($notifications_result->num_rows > 0): ?>
        <?php while($n = $notifications_result->fetch_assoc()):
            $type  = $n['type'] ?? '';
            $title = $n['title'] ?? '';
            $msg   = $n['message'] ?? '';

            $is_resub = strpos($title,'Resubmission')!==false || strpos($msg,'needs revision')!==false;
            $is_appr  = strpos($title,'Approved')!==false || strpos($msg,'has been approved')!==false;

            if($type==='urgent') {
                $icon_class = 'purple'; // overridden by urgent-card CSS
                $icon       = 'fa-exclamation-triangle';
            } elseif(strpos($type,'task')!==false) {
                $icon_class = 'task';
                $icon       = 'fa-tasks';
            } elseif($type==='deadline_added'||$type==='deadline_updated') {
                $icon_class = 'amber';
                $icon       = 'fa-file-alt';
            } elseif($type==='submission'||$is_resub||$is_appr) {
                $icon_class = 'sky';
                $icon       = 'fa-paper-plane';
            } else {
                $icon_class = 'purple';
                $icon       = 'fa-bullhorn';
            }

            if($type==='urgent') {
                $bc='badge-urgent'; $bl='<i class="fas fa-exclamation-triangle"></i> Urgent';
            } elseif($type==='submission') {
                if($is_appr) { $bc='badge-submission'; $bl='Approved'; }
                else         { $bc='badge-resubmission'; $bl='Resubmission'; }
            } elseif(strpos($type,'task')!==false) {
                $bc='badge-task'; $bl=ucwords(str_replace('_',' ',$type));
            } elseif($type==='deadline_added'||$type==='deadline_updated') {
                $bc='badge-requirement'; $bl='Requirement';
            } else {
                if($is_resub)    { $bc='badge-resubmission'; $bl='Resubmission'; }
                elseif($is_appr) { $bc='badge-submission';   $bl='Approved'; }
                else             { $bc='badge-announcement';  $bl='<i class="fas fa-bullhorn"></i> Announcement'; }
            }

            $card_class = '';
            if($type==='urgent')   $card_class = (!$n['is_read'] ? 'unread ' : '') . 'urgent-card';
            elseif(!$n['is_read']) $card_class = 'unread';
            elseif($n['accepted']) $card_class = 'accepted-card';
        ?>
        <div class="notif-card <?php echo $card_class; ?>">
            <button class="del-btn" onclick="openDel(<?php echo $n['id']; ?>)" title="Delete">
                <i class="fas fa-times"></i>
            </button>

            <div class="card-inner">
                <div class="notif-icon <?php echo $icon_class; ?>">
                    <i class="fas <?php echo $icon; ?>"></i>
                </div>

                <div class="card-content">
                    <div class="card-title-row">
                        <?php if(!$n['is_read']): ?><span class="unread-dot"></span><?php endif; ?>
                        <span class="notif-title"><?php echo htmlspecialchars($title); ?></span>
                    </div>

                    <div class="notif-msg"><?php echo nl2br(htmlspecialchars($msg)); ?></div>

                    <?php if (!empty($n['event_time'])): ?>
                    <div>
                        <span class="notif-event-time">
                            <i class="fas fa-clock"></i>
                            <?php echo htmlspecialchars($n['event_time']); ?>
                        </span>
                    </div>
                    <?php endif; ?>

                    <div class="card-meta">
                        <span class="notif-time">
                            <i class="fas fa-clock"></i>
                            <?php echo timeAgo($n['created_at']); ?>
                        </span>
                        <span class="type-badge <?php echo $bc; ?>"><?php echo $bl; ?></span>
                    </div>

                    <div class="card-actions">
                        <?php if($n['task_id']): ?>
                            <a href="view_task.php?id=<?php echo $n['task_id']; ?>" class="btn-act btn-view">
                                <i class="fas fa-external-link-alt"></i> View Task
                            </a>
                        <?php endif; ?>
                        <?php if($n['requirement_id']): ?>
                            <a href="faculty_view_all_requirements.php" class="btn-act btn-view">
                                <i class="fas fa-external-link-alt"></i> View Requirements
                            </a>
                        <?php endif; ?>
                        <?php if($n['accepted'] == 0): ?>
                            <form method="POST" action="faculty_notifications.php" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                                <input type="hidden" name="accept_id" value="<?php echo $n['id']; ?>">
                                <button type="submit" class="btn-act btn-accept">
                                    <i class="fas fa-check-circle"></i> Accept &amp; Mark as Read
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="btn-act btn-accepted">
                                <i class="fas fa-check-circle"></i> Accepted
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-bell-slash"></i>
            <h2>No notifications</h2>
            <p>You're all caught up!</p>
        </div>
    <?php endif; ?>
    </div>

    <?php if($total_pages > 1): ?>
    <div class="pagination">
        <a href="?page=<?php echo max(1,$page-1); ?>" class="pg-btn <?php echo $page<=1?'disabled':''; ?>">
            <i class="fas fa-chevron-left"></i> Previous
        </a>
        <div class="pg-info">Page <strong><?php echo $page; ?></strong> of <strong><?php echo $total_pages; ?></strong></div>
        <a href="?page=<?php echo min($total_pages,$page+1); ?>" class="pg-btn <?php echo $page>=$total_pages?'disabled':''; ?>">
            Next <i class="fas fa-chevron-right"></i>
        </a>
    </div>
    <?php endif; ?>

</div>

<!-- DELETE MODAL -->
<div class="del-modal" id="delModal">
    <div class="del-box">
        <h3>Delete notification?</h3>
        <p>This will be permanently deleted and cannot be undone.</p>
        <div class="del-btns">
            <button class="del-cancel" onclick="closeDel()">Cancel</button>
            <form method="POST" action="faculty_notifications.php" id="delForm" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                <input type="hidden" name="delete_id" id="delIdInput" value="">
                <button type="submit" class="del-confirm-btn">Delete</button>
            </form>
        </div>
    </div>
</div>

<script>
    function openDel(id) {
        document.getElementById('delModal').classList.add('active');
        document.getElementById('delIdInput').value = id;
    }
    function closeDel() {
        document.getElementById('delModal').classList.remove('active');
    }
    document.getElementById('delModal').addEventListener('click', function(e) {
        if(e.target === this) closeDel();
    });
    const al = document.querySelector('.alert');
    if(al) setTimeout(() => { al.style.transition='opacity .3s'; al.style.opacity='0'; setTimeout(()=>al.remove(),300); }, 4000);
</script>
</body>
</html>
<?php $ns->close(); mysqli_close($conn); ?>