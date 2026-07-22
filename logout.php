<?php
require_once 'session_config.php';

// Only allow POST to prevent CSRF logout via GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit();
}

// CSRF check
if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    header("Location: dashboard.php");
    exit();
}

// Clear remember token from database before destroying session
if(isset($_SESSION['user_id'])) {
    include("database.php");
    $user_id = $_SESSION['user_id'];
    $stmt = mysqli_prepare($conn, "UPDATE users SET remember_token = NULL WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($conn);
}

// Unset all session variables
$_SESSION = array();

// Destroy the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Clear "Remember Me" cookies
if (isset($_COOKIE['remember_me_email'])) {
    setcookie('remember_me_email', '', time() - 3600, '/', '', false, true);
}
if (isset($_COOKIE['remember_me_token'])) {
    setcookie('remember_me_token', '', time() - 3600, '/', '', false, true);
}

// Destroy the session
session_destroy();

// Redirect to login
header("Location: index.php?logout=1");
exit();
?>
