<?php
require_once 'session_config.php';
include("database.php");

// Redirect if no verified password reset
if (!isset($_SESSION['pending_email']) || empty($_SESSION['reset_otp_verified'])) {
    header("Location: forgot_password.php");
    exit;
}

// Handle password reset submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (empty($_POST["csrf_token"]) || $_POST["csrf_token"] !== ($_SESSION["csrf_token"] ?? "")) {
        $error = "Invalid request. Please try again.";
    } else {
    $newPassword = trim($_POST["password"]);
    $confirmPassword = trim($_POST["confirm_password"]);
    
    // Validate passwords match
    if ($newPassword !== $confirmPassword) {
        $error = "Passwords do not match.";
    }
    // Validate password strength (same rules as registration)
    elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\d]).{8,}$/', $newPassword)) {
        $error = "Password must be at least 8 characters and include uppercase, lowercase, number, and special character.";
    }
    else {
        $email = $_SESSION['pending_email'];
        
        // Check if new password is different from old password
        $stmt = mysqli_prepare($conn, "SELECT password FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        
        // Verify new password is not the same as old password
        if ($user && password_verify($newPassword, $user['password'])) {
            $error = "New password cannot be the same as your old password.";
        } else {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            
            // Update password in database
            $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE email = ?");
            mysqli_stmt_bind_param($stmt, "ss", $hashedPassword, $email);
            
            if (mysqli_stmt_execute($stmt)) {
                // Clear all session variables
                session_unset();
                session_destroy();
                
                // Show success message and redirect
                echo "<script>
                    alert('Password reset successfully! You can now log in with your new password.');
                    window.location.href='index.php';
                </script>";
                exit;
            } else {
                $error = "Error updating password. Please try again.";
            }
            
            mysqli_stmt_close($stmt);
        }
    }
    } // end else (csrf ok)
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png"  sizes="192x192" href="assets/images/android-chrome-192x192.png">
    <link rel="icon" type="image/png"  sizes="512x512" href="assets/images/android-chrome-512x512.png">
    <link rel="icon" type="image/png" href="assets/images/favicon-32x32.png" sizes="32x32">
    <link rel="icon" type="image/png" href="assets/images/favicon-16x16.png" sizes="16x16">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
    <link rel="stylesheet" href="forgot_password.css">
</head>
<body>

    <div class="form--container">
        <form class="form" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"] ?? ""); ?>">
            <div class="title--container">
                <div class="icon--wrapper">
                    <i class="fas fa-lock"></i>
                </div>
                <h1 class="form--title">Reset Password</h1>
                <p class="form--subtitle">Enter your new password below.</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="message error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <div class="input--container">
                <div class="email--container">
                    <i class="fas fa-lock input--icon"></i>
                    <input type="password" id="password" name="password" placeholder="New password" required minlength="8">
                </div>
            </div>

            <div class="input--container">
                <div class="email--container">
                    <i class="fas fa-lock input--icon"></i>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm new password" required minlength="8">
                </div>
            </div>

            <div class="info--box">
                <i class="fas fa-info-circle"></i>
                <strong>Note:</strong> Password must be at least 8 characters with uppercase, lowercase, number, and special character — and different from your old password.
            </div>

            <input type="submit" value="Reset Password">
        </form>
    </div>
</body>
</html>