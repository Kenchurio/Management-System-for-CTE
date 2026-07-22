<?php
require_once 'session_config.php';
include('database.php');

if(!isset($_SESSION["user_id"])) { header("Location: index.php"); exit; }

$stmt = $conn->prepare("SELECT firstname, role FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$firstname = $row['firstname'];
$user_role = $row['role'];
$stmt->close();

if($user_role !== 'admin') { header("Location: dashboard.php"); exit; }

// Mark all as seen when page loads
$conn->query("UPDATE notifications SET is_seen_by_admin = 1 WHERE accepted = 1");

// Fetch all acknowledgements with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$total_row = $conn->query("SELECT COUNT(*) as cnt FROM notifications WHERE accepted = 1")->fetch_assoc();
$total = (int)$total_row['cnt'];
$total_pages = ceil($total / $per_page);

$acks = $conn->query("
    SELECT n.*, u.firstname, u.lastname, u.faculty_id as fac_id
    FROM notifications n
    LEFT JOIN users u ON u.faculty_id = n.faculty_id
    WHERE n.accepted = 1
    ORDER BY n.accepted_at DESC
    LIMIT $per_page OFFSET $offset
");

function timeAgo($datetime) {
    date_default_timezone_set('Asia/Manila');
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return "Just now";
    if ($diff < 3600) { $m = floor($diff/60); return "$m minute".($m>1?"s":"")." ago"; }
    if ($diff < 86400) { $h = floor($diff/3600); return "$h hour".($h>1?"s":"")." ago"; }
    if ($diff < 172800) return "Yesterday";
    return date('M d, Y g:i A', strtotime($datetime));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>NotiFi - Acknowledgements</title>
    <style>
        .ack-page-header { margin-bottom: 28px; }
        .ack-page-header h1 { font-size: 28px; font-weight: 700; color: #0f172a; }
        .ack-page-header p  { color: #64748b; margin-top: 4px; }

        .ack-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }
        .ack-stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
            border-left: 4px solid #3b82f6;
        }
        .ack-stat-card.green { border-left-color: #22c55e; }
        .ack-stat-card.amber { border-left-color: #f59e0b; }
        .ack-stat-label { font-size: 12px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 6px; }
        .ack-stat-value { font-size: 28px; font-weight: 700; color: #0f172a; }

        .ack-table-wrap {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        .ack-table-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px 24px;
            border-bottom: 1px solid #f1f5f9;
        }
        .ack-table-header h2 { font-size: 18px; font-weight: 700; color: #0f172a; }

        .ack-search {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 14px;
            min-width: 260px;
        }
        .ack-search:focus-within { border-color: #3b82f6; background: #fff; box-shadow: 0 0 0 3px rgba(59,130,246,.1); }
        .ack-search input { border: none; background: transparent; outline: none; font-size: 14px; color: #1e293b; width: 100%; }

        table.ack-tbl { width: 100%; border-collapse: collapse; }
        table.ack-tbl thead tr { background: #f8fafc; }
        table.ack-tbl th { padding: 12px 20px; text-align: left; font-size: 12px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid #e2e8f0; }
        table.ack-tbl td { padding: 16px 20px; border-bottom: 1px solid #f1f5f9; font-size: 14px; color: #374151; vertical-align: middle; }
        table.ack-tbl tbody tr:hover { background: #f8fafc; }
        table.ack-tbl tbody tr:last-child td { border-bottom: none; }

        .faculty-avatar-sm {
            width: 36px; height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
            flex-shrink: 0;
        }
        .faculty-cell { display: flex; align-items: center; gap: 10px; }
        .faculty-cell-info strong { display: block; font-weight: 600; color: #0f172a; font-size: 14px; }
        .faculty-cell-info span  { font-size: 12px; color: #64748b; }

        .type-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .type-task     { background: #eff6ff; color: #2563eb; }
        .type-deadline { background: #fef2f2; color: #dc2626; }
        .type-announce { background: #f0fdf4; color: #16a34a; }

        .ack-time { font-size: 13px; color: #64748b; }

        .ack-empty { text-align: center; padding: 60px 20px; color: #94a3b8; }
        .ack-empty i { font-size: 48px; margin-bottom: 16px; color: #cbd5e1; }
        .ack-empty h3 { font-size: 18px; font-weight: 600; color: #475569; margin-bottom: 6px; }

        .ack-pagination {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 24px;
            border-top: 1px solid #f1f5f9;
            flex-wrap: wrap;
            gap: 12px;
        }
        .ack-pagination-info { font-size: 13px; color: #64748b; }
        .ack-pagination-info strong { color: #0f172a; }
        .ack-pagination-btns { display: flex; gap: 6px; }
        .ack-pg-btn {
            width: 34px; height: 34px;
            border: 1px solid #e2e8f0;
            background: #fff;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all .2s;
        }
        .ack-pg-btn:hover { border-color: #3b82f6; color: #3b82f6; }
        .ack-pg-btn.active { background: #3b82f6; border-color: #3b82f6; color: #fff; }
        .ack-pg-btn.disabled { opacity: .35; pointer-events: none; }

        .type-resubmit { background: #fff7ed; color: #ea580c; }
    </style>
</head>
<body>
<div class="dashboard-container">
    <?php $nav_active = ''; include 'nav_sidebar.php'; ?>

    <header class="welcome-header">
        <div class="header-content">
            <div class="welcome-text">
                <h1>Acknowledgements</h1>
                <span class="welcome-subtitle">Faculty who have read and acknowledged their notifications</span>
            </div>
        </div>
    </header>

    <main class="main-content">
        <?php
        // Quick stats
        $total_acks   = $conn->query("SELECT COUNT(*) as c FROM notifications WHERE accepted = 1")->fetch_assoc()['c'];
        $today_acks   = $conn->query("SELECT COUNT(*) as c FROM notifications WHERE accepted = 1 AND DATE(accepted_at) = CURDATE()")->fetch_assoc()['c'];
        $unique_fac   = $conn->query("SELECT COUNT(DISTINCT faculty_id) as c FROM notifications WHERE accepted = 1")->fetch_assoc()['c'];
        ?>
        <div class="ack-stats">
            <div class="ack-stat-card">
                <div class="ack-stat-label">Total Acknowledgements</div>
                <div class="ack-stat-value"><?php echo $total_acks; ?></div>
            </div>
            <div class="ack-stat-card green">
                <div class="ack-stat-label">Today</div>
                <div class="ack-stat-value"><?php echo $today_acks; ?></div>
            </div>
            <div class="ack-stat-card amber">
                <div class="ack-stat-label">Faculty Who Responded</div>
                <div class="ack-stat-value"><?php echo $unique_fac; ?></div>
            </div>
        </div>

        <div class="ack-table-wrap">
            <div class="ack-table-header">
                <h2>All Acknowledgements</h2>
                <div class="ack-search">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                    <input type="search" id="ackSearch" placeholder="Search by name, title, type…">
                </div>
            </div>

            <?php if($acks && $acks->num_rows > 0): ?>
            <table class="ack-tbl">
                <thead>
                    <tr>
                        <th>Faculty</th>
                        <th>Notification</th>
                        <th>Type</th>
                        <th>Acknowledged</th>
                    </tr>
                </thead>
                <tbody id="ackTbody">
                <?php while($ack = $acks->fetch_assoc()):
                    $name     = trim($ack['firstname'] . ' ' . $ack['lastname']);
                    $initials = strtoupper(substr($ack['firstname'],0,1) . substr($ack['lastname'],0,1));
                    $type_label = match($ack['type'] ?? '') {
                    'task_assigned','task_updated' => ['Task', 'type-task'],
                    'deadline_added','deadline_updated' => ['Requirement', 'type-deadline'],
                    'submission' => ['Resubmission', 'type-resubmit'],  
                    default => ['Announcement', 'type-announce']
                };
                    $ack_time = $ack['accepted_at'] ?? $ack['created_at'];
                ?>
                <tr>
                    <td>
                        <div class="faculty-cell">
                            <div class="faculty-avatar-sm"><?php echo $initials; ?></div>
                            <div class="faculty-cell-info">
                                <strong><?php echo htmlspecialchars($name); ?></strong>
                                <span><?php echo htmlspecialchars($ack['faculty_id']); ?></span>
                            </div>
                        </div>
                    </td>
                    <td><?php echo htmlspecialchars($ack['title'] ?? 'N/A'); ?></td>
                    <td><span class="type-badge <?php echo $type_label[1]; ?>"><?php echo $type_label[0]; ?></span></td>
                    <td class="ack-time">
                        <?php echo $ack_time ? timeAgo($ack_time) : '—'; ?>
                        <?php if($ack_time): ?>
                        <div style="font-size:11px;color:#cbd5e1;margin-top:2px;">
                            <?php echo date('M d, Y g:i A', strtotime($ack_time)); ?>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>

            <?php if($total_pages > 1): ?>
            <div class="ack-pagination">
                <span class="ack-pagination-info">
                    Page <strong><?php echo $page; ?></strong> of <strong><?php echo $total_pages; ?></strong>
                    &nbsp;·&nbsp; <strong><?php echo $total; ?></strong> total
                </span>
                <div class="ack-pagination-btns">
                    <a href="?page=<?php echo $page-1; ?>" class="ack-pg-btn <?php echo $page<=1?'disabled':''; ?>">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
                    </a>
                    <?php for($p=1;$p<=$total_pages;$p++): ?>
                    <a href="?page=<?php echo $p; ?>" class="ack-pg-btn <?php echo $p==$page?'active':''; ?>"><?php echo $p; ?></a>
                    <?php endfor; ?>
                    <a href="?page=<?php echo $page+1; ?>" class="ack-pg-btn <?php echo $page>=$total_pages?'disabled':''; ?>">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <?php else: ?>
            <div class="ack-empty">
                <i class="fas fa-inbox"></i>
                <h3>No acknowledgements yet</h3>
                <p>Faculty acknowledgements will appear here once they read their notifications.</p>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<script>
document.getElementById('ackSearch')?.addEventListener('input', function() {
    const term = this.value.toLowerCase().trim();
    document.querySelectorAll('#ackTbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(term) ? '' : 'none';
    });
});
</script>
</body>
</html>
<?php $conn->close(); ?>