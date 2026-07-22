<?php
require_once 'session_config.php';

// ✅ If already logged in, redirect to dashboard
if(isset($_SESSION["user_id"])){
    header("Location: dashboard.php");
    exit();
}

include("database.php");

// ✅ Get error message from session (if exists)
$message = "";
if(isset($_SESSION['login_error'])){
    $message = $_SESSION['login_error'];
    unset($_SESSION['login_error']); // Clear it after displaying
}

// Cookie expiration: 30 days
$cookie_expiration_time = time() + (86400 * 30);

// If cookies exist, auto-login
if (!empty($_COOKIE["remember_me_email"]) && !empty($_COOKIE["remember_me_token"])) {
    $email = $_COOKIE["remember_me_email"];
    $token = $_COOKIE["remember_me_token"];

    $stmt = mysqli_prepare($conn, "SELECT id, remember_token, firstname, lastname, faculty_id, role FROM users WHERE email = ?");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($row = mysqli_fetch_assoc($result)) {
        if ($row["remember_token"] && password_verify($token, $row["remember_token"])) {
            session_regenerate_id(true);
            $_SESSION["user_id"]    = $row["id"];
            $_SESSION["role"]       = $row["role"];
            $_SESSION["faculty_id"] = $row["faculty_id"];
            $_SESSION["firstname"]  = $row["firstname"];
            $_SESSION["lastname"]   = $row["lastname"];
            $_SESSION["email"]      = $email;
            $_SESSION["login_time"] = time();
            header("Location: dashboard.php");
            exit;
        }
    }
    mysqli_stmt_close($stmt);
}

// If user submits login form
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF validation
    if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['login_error'] = "Invalid request. Please try again.";
        header("Location: index.php");
        exit;
    }

    // Brute-force protection: max 10 attempts, then lock for 15 minutes
    $attempts   = $_SESSION['login_attempts'] ?? 0;
    $locked_until = $_SESSION['login_locked_until'] ?? 0;
    if ($locked_until > time()) {
        $wait = ceil(($locked_until - time()) / 60);
        $_SESSION['login_error'] = "Too many failed attempts. Please wait {$wait} minute(s) before trying again.";
        header("Location: index.php");
        exit;
    }

    $email = filter_input(INPUT_POST, "email", FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    $stmt = mysqli_prepare($conn, "SELECT id, password, firstname, lastname, faculty_id, role FROM users WHERE email = ?");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($row = mysqli_fetch_assoc($result)) {
        if (password_verify($password, $row['password'])) {
            // Successful login — clear attempt counters
            unset($_SESSION['login_attempts']);
            unset($_SESSION['login_locked_until']);

            session_regenerate_id(true);
            
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['email'] = $email;
            $_SESSION['firstname'] = $row['firstname'];
            $_SESSION['lastname'] = $row['lastname'];
            $_SESSION['faculty_id'] = $row['faculty_id'];
            $_SESSION['role'] = $row['role'];
            $_SESSION['login_time'] = time();
            $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];

            if (!empty($_POST["rememberMe"])) {
                $token = bin2hex(random_bytes(16));
                $tokenHash = password_hash($token, PASSWORD_DEFAULT);

                $update = mysqli_prepare($conn, "UPDATE users SET remember_token = ? WHERE id = ?");
                mysqli_stmt_bind_param($update, "si", $tokenHash, $row['id']);
                mysqli_stmt_execute($update);
                mysqli_stmt_close($update);

                $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                setcookie("remember_me_email", $email, $cookie_expiration_time, "/", "", $is_https, true);
                setcookie("remember_me_token", $token, $cookie_expiration_time, "/", "", $is_https, true);
            }

            header("Location: dashboard.php");
            exit;
        } else {
            // Wrong password — increment attempts
            $_SESSION['login_attempts'] = $attempts + 1;
            if ($_SESSION['login_attempts'] >= 10) {
                $_SESSION['login_locked_until'] = time() + 900; // 15-minute lockout
                $_SESSION['login_attempts'] = 0;
                $_SESSION['login_error'] = "Too many failed attempts. Your account is locked for 15 minutes.";
            } else {
                $_SESSION['login_error'] = "Incorrect password. (" . (10 - $_SESSION['login_attempts']) . " attempt(s) remaining)";
            }
            $_SESSION['login_email'] = $email;
            header("Location: index.php");
            exit;
        }
    } else {
        // No account with that email — count as attempt too (prevents bypassing by using wrong email)
        $_SESSION['login_attempts'] = $attempts + 1;
        if ($_SESSION['login_attempts'] >= 10) {
            $_SESSION['login_locked_until'] = time() + 900;
            $_SESSION['login_attempts'] = 0;
            $_SESSION['login_error'] = "Too many failed attempts. Please wait 15 minutes.";
        } else {
            $_SESSION['login_error'] = "No account found with that email.";
        }
        $_SESSION['login_email'] = $email;
        header("Location: index.php");
        exit;
    }
    mysqli_stmt_close($stmt);
}

// ✅ Get saved email if exists
$saved_email = isset($_SESSION['login_email']) ? $_SESSION['login_email'] : '';
unset($_SESSION['login_email']); // Clear after using

mysqli_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:ital,wght@0,300..800;1,300..800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png"  sizes="192x192" href="assets/images/android-chrome-192x192.png">
    <link rel="icon" type="image/png"  sizes="512x512" href="assets/images/android-chrome-512x512.png">
    <link rel="icon" type="image/png" href="assets/images/favicon-32x32.png" sizes="32x32">
    <link rel="icon" type="image/png" href="assets/images/favicon-16x16.png" sizes="16x16">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
    <link rel="stylesheet" href="login.css">
    <script src="login.js" defer></script>
    <title>NotiFi - log in or sign up</title>
</head>
<body>

    <div class="form--container">
        <form class="form" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            
            <div class="title--container">
                <h2 class="form--title">Welcome Back</h2>
                <span class="form--subtitle">Access your account to continue.</span>
            </div>

            <div class="input--container">
                <div class="email--container">
                    <i class="fa-regular fa-envelope input--icon" aria-hidden="true"></i>
                    <input 
                        type="email"
                        name="email"
                        id="email" 
                        pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$"
                        placeholder="Email Address"
                        value="<?php echo htmlspecialchars($saved_email); ?>"
                        required>
                </div>
            </div>
            
            <div class="input--container">
                <div class="password--container">
                    <i class="fa-solid fa-key input--icon" aria-hidden="true"></i>
                    <input 
                        type="password"
                        name="password" 
                        id="password"
                        placeholder="Password"
                        required>
                    <button type="button" class="password-toggle" id="togglePassword">
                        <i id="eyeOpen" class="fa-solid fa-eye" style="display:inline; font-size:22px;"></i>
                        <i id="eyeClosed" class="fa-solid fa-eye-slash" style="display:none; font-size:22px;"></i>
                    </button>
                </div>
            </div>

            <div class="login--options">
                <label class="remember--me">
                    <input type="checkbox" id="rememberMe" name="rememberMe" style="width: 15px">
                    <span class="remember--me">Remember me</span>
                </label>
                <a class="forgot--pw" href="forgot_password.php">Forgot password?</a>
            </div>  
                
            <div class="form--links">
                <input type="submit" value="Log in" name="login">
                
                <!-- ✅ ERROR MESSAGE (WILL DISAPPEAR ON REFRESH) -->
                <?php if(!empty($message)): ?>
                    <div class="error-message">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <span><?php echo htmlspecialchars($message); ?></span>
                    </div>
                <?php endif; ?>

                <div class="divider">
                    <span class="divider-text">or</span>
                </div>

                <div class="register--container">
                    <span class="register--text">Don't have an account?</span>
                    <a href="register.php" class="register--link">Register</a>
                </div>
            </div>
        </form>
    </div>
</body>
</html>