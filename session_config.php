<?php
// Set application timezone once here so all date() calls are consistent
date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    // Use secure cookies when on HTTPS (production), allow HTTP for local dev
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);

    session_start([
        'cookie_lifetime' => 86400,
        'cookie_secure'   => $is_https,   // true on HTTPS, false on HTTP
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}

// Session timeout: 30 minutes of inactivity (applies to all protected pages)
if (isset($_SESSION["user_id"])) {
    $timeout_duration = 1800;
    if (isset($_SESSION["login_time"]) && (time() - $_SESSION["login_time"]) >= $timeout_duration) {
        session_unset();
        session_destroy();
        header("Location: index.php?timeout=1");
        exit();
    }
    $_SESSION["login_time"] = time();
}

// Auto-fetch and set role if user is logged in but role is not set
if (isset($_SESSION["user_id"]) && !isset($_SESSION["role"])) {
    include_once __DIR__ . '/database.php';
    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->bind_param("i", $_SESSION["user_id"]);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    if ($user) {
        $_SESSION["role"] = $user['role'];
    }
    $stmt->close();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
