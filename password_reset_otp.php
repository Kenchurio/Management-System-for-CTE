<?php
require_once 'session_config.php';

// Redirect if no pending password reset
if (!isset($_SESSION['pending_email']) || !isset($_SESSION['reset_otp'])) {
    header("Location: forgot_password.php");
    exit;
}

// Handle OTP submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $userOtp = trim($_POST["otp"]);

    // Check OTP expiration
    if (time() > $_SESSION['reset_otp_expiry']) {
        unset($_SESSION['reset_otp']);
        unset($_SESSION['reset_otp_expiry']);
        unset($_SESSION['reset_otp_attempts']);
        $error = "OTP expired. Please request a new one.";
    } elseif (hash_equals((string)$_SESSION['reset_otp'], (string)$userOtp)) {
        // OTP is correct — mark as verified and go to reset page
        $_SESSION['reset_otp_verified'] = true;
        header("Location: reset_password.php");
        exit;
    } else {
        // Brute-force protection: max 5 wrong attempts
        $_SESSION['reset_otp_attempts'] = ($_SESSION['reset_otp_attempts'] ?? 0) + 1;
        if ($_SESSION['reset_otp_attempts'] > 5) {
            unset($_SESSION['reset_otp']);
            unset($_SESSION['reset_otp_expiry']);
            unset($_SESSION['reset_otp_attempts']);
            unset($_SESSION['pending_email']);
            $error = "Too many wrong attempts. Please start the password reset process again.";
        } else {
            $attempts_left = max(0, 5 - $_SESSION['reset_otp_attempts']);
            $error = "Invalid OTP. Please try again. ($attempts_left attempt(s) remaining)";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Password Reset</title>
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
            <a href="forgot_password.php" class="back--button">
                <i class="fas fa-arrow-left"></i>
                Back
            </a>

            <div class="title--container">
                <div class="icon--wrapper">
                    <i class="fas fa-envelope-open-text"></i>
                </div>
                <h1 class="form--title">Email Verification</h1>
                <p class="form--subtitle">An OTP has been sent to <strong><?= htmlspecialchars($_SESSION['pending_email'] ?? '') ?></strong>. Please enter it below.</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="message error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <div class="input--container">
                <div class="email--container">
                    <i class="fas fa-key input--icon"></i>
                    <input type="text" id="otp" name="otp" placeholder="Enter verification code" required maxlength="6" autofocus autocomplete="off">
                </div>
            </div>

            <div class="info--box">
                <i class="fas fa-info-circle"></i>
                <strong>Note:</strong> The verification code will expire in 5 minutes.
            </div>

            <input type="submit" value="Verify Code">

            <div style="text-align:center; margin-top:14px; font-size:14px;">
                <span style="color:#64748b;">Didn't receive it?</span>
                <a href="resend_reset_otp.php" style="color:#2563eb; font-weight:600; margin-left:6px;">Resend OTP</a>
            </div>
        </form>
    </div>

    <script>
        document.getElementById('otp').addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    </script>
</body>
</html>
