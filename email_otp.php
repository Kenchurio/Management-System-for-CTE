<?php
require_once 'session_config.php';
include("database.php");

// Redirect if no pending registration
if (!isset($_SESSION['pending_email'])) {
    header("Location: register.php");
    exit;
}

// Handle OTP submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $userOtp = trim($_POST["otp"]);

    if (!isset($_SESSION['otp']) || !isset($_SESSION['pending_email'])) {
        header("Location: register.php");
        exit;
    }

    // Check OTP expiration — preserve pending data so user doesn't have to retype everything
    if (time() > $_SESSION['otp_expiration']) {
        unset($_SESSION['otp']);
        unset($_SESSION['otp_expiration']);
        unset($_SESSION['otp_attempts']);
        unset($_SESSION['otp_resend_count']);
        echo "<script>alert('OTP expired. Please request a new code.'); window.location.href='register.php';</script>";
        exit;
    }

    // Validate OTP
    if (hash_equals((string)$_SESSION['otp'], (string)$userOtp)) {
        $firstName  = $_SESSION['pending_firstName'];
        $lastName   = $_SESSION['pending_lastName'];
        $faculty_id = $_SESSION['pending_faculty_id'];
        $program    = $_SESSION['pending_program'];
        $email      = $_SESSION['pending_email'];
        $password   = $_SESSION['pending_password']; // Already hashed in register.php
        $phone      = $_SESSION['pending_phone'] ?? '';

        // Insert user with program and phone_number
        $stmt = mysqli_prepare($conn, "INSERT INTO users (firstname, lastname, faculty_id, program, email, password, role, phone_number) VALUES (?, ?, ?, ?, ?, ?, 'faculty', ?)");
        mysqli_stmt_bind_param($stmt, "sssssss", $firstName, $lastName, $faculty_id, $program, $email, $password, $phone);

        if (mysqli_stmt_execute($stmt)) {
            // Clean up session data
            unset($_SESSION['pending_firstName']);
            unset($_SESSION['pending_lastName']);
            unset($_SESSION['pending_faculty_id']);
            unset($_SESSION['pending_program']);
            unset($_SESSION['pending_email']);
            unset($_SESSION['pending_phone']);
            unset($_SESSION['pending_password']);
            unset($_SESSION['otp']);
            unset($_SESSION['otp_expiration']);
            unset($_SESSION['otp_attempts']);
            unset($_SESSION['otp_resend_count']);

            echo "<script>alert('Email verified successfully! You can now log in.'); window.location.href='index.php';</script>";
        } else {
            error_log("Registration DB error: " . mysqli_error($conn));
            echo "<script>alert('Registration failed. Please try again.'); window.location.href='register.php';</script>";
        }

        mysqli_stmt_close($stmt);
        mysqli_close($conn);
        exit;
    } else {
        // Brute-force protection: max 5 wrong attempts
        $_SESSION['otp_attempts'] = ($_SESSION['otp_attempts'] ?? 0) + 1;
        if ($_SESSION['otp_attempts'] > 5) {
            unset($_SESSION['otp']);
            unset($_SESSION['otp_expiration']);
            unset($_SESSION['otp_attempts']);
            unset($_SESSION['otp_resend_count']);
            echo "<script>alert('Too many wrong attempts. Please register again.'); window.location.href='register.php';</script>";
            exit;
        }
        $attempts_left = max(0, 5 - $_SESSION['otp_attempts']);
        $otp_error = "Invalid OTP. Please try again. ($attempts_left attempt(s) remaining)";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="email_otp.css">
    <link rel="icon" type="image/png" href="assets/images/NotiFi-Logo.svg">
</head>
<body>

    <div class="form--container">
        <form class="form" action="email_otp.php" method="POST">
            <div class="title--container">
                <div class="icon--wrapper">
                    <i class="fas fa-envelope-open-text"></i>
                </div>
                <h2 class="form--title">Email Verification</h2>
                <p class="form--subtitle">An OTP has been sent to <strong><?php echo htmlspecialchars($_SESSION['pending_email'] ?? ''); ?></strong>. Please enter it below.</p>
            </div>

            <?php if (!empty($otp_error)): ?>
                <div style="color:#dc2626; background:#fee2e2; border:1px solid #fca5a5; border-radius:8px; padding:10px 14px; margin-bottom:12px; font-size:14px;">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($otp_error); ?>
                </div>
            <?php endif; ?>

            <div class="input--container">
                <div class="otp--container">
                    <i class="fas fa-key input--icon"></i>
                    <input 
                        type="text" 
                        id="otp" 
                        name="otp" 
                        placeholder="Enter 6-digit code" 
                        required 
                        maxlength="6"
                        pattern="[0-9]{6}"
                        title="Please enter the 6-digit code sent to your email"
                        autocomplete="off"
                    >
                </div>
            </div>

            <button type="submit" class="button">Verify Email</button>

            <div class="resend--container">
                <span>Didn't get the code?</span>
                <?php
                $resend_count = $_SESSION['otp_resend_count'] ?? 0;
                if ($resend_count >= 3): ?>
                    <span class="resend--link" style="color:#94a3b8; cursor:not-allowed;">Resend limit reached</span>
                <?php else: ?>
                    <a href="resend_otp.php" class="resend--link">Resend OTP (<?php echo 3 - $resend_count; ?> left)</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <script>
        document.getElementById('otp').focus();
        document.getElementById('otp').addEventListener('input', function(e) {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    </script>
</body>
</html>
