<?php
require_once 'session_config.php';

// Redirect already-logged-in users
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}
include("database.php");

// PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Invalid request. Please try again.";
    } else {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    
    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        // Check if email exists
        $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($row = mysqli_fetch_assoc($result)) {
            // Generate OTP (cryptographically secure)
            $otp = random_int(100000, 999999);
            $_SESSION['pending_email'] = $email;
            $_SESSION['reset_otp'] = $otp;
            $_SESSION['reset_otp_expiry'] = time() + 300; // 5 minutes
            
            // SEND OTP EMAIL
            $mail = new PHPMailer(true);
            
            try {
                // Server settings
                $mail->isSMTP();
                $mail->Host       = MAIL_HOST;
                $mail->SMTPAuth   = true;
                $mail->Username   = MAIL_USERNAME;
                $mail->Password   = MAIL_PASSWORD;
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = MAIL_PORT;
                
                // Optional: Enable debugging (comment out after fixing)
                // $mail->SMTPDebug = 2; // 0 = off, 1 = client, 2 = client and server
                // $mail->Debugoutput = 'html';
                
                // Recipients
                $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
                $mail->addAddress($email);
                $mail->addReplyTo(MAIL_FROM, MAIL_FROM_NAME);
                
                // Content
                $mail->isHTML(true);
                $mail->Subject = 'Your password reset OTP for NotiFi';
                $mail->Body    = "
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <style>
                            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                            .header { background-color: #ff6600; color: white; padding: 20px; text-align: center; }
                            .content { background-color: #f9f9f9; padding: 30px; border: 1px solid #ddd; }
                            .otp-code { 
                                font-size: 32px; 
                                font-weight: bold; 
                                letter-spacing: 8px; 
                                color: #ff6600; 
                                text-align: center; 
                                padding: 20px;
                                background: white;
                                border: 2px dashed #ff6600;
                                margin: 20px 0;
                            }
                            .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; }
                        </style>
                    </head>
                    <body>
                        <div class='container'>
                            <div class='header'>
                                <h1>Password reset request</h1>
                            </div>
                            <div class='content'>
                                <h2>Hello,</h2>
                                <p>You requested to reset your password for your NotiFi account.</p>
                                <p>Your verification code is:</p>
                                <div class='otp-code'>$otp</div>
                                <p><strong>⏰ This code will expire in 5 minutes.</strong></p>
                                <p>If you didn't request this password reset, please ignore this email.</p>
                            </div>
                            <div class='footer'>
                                <p>© 2025 NotiFi. All rights reserved.</p>
                                <p>This is an automated email. Please do not reply.</p>
                            </div>
                        </div>
                    </body>
                    </html>
                ";
                
                // Plain text alternative
                $mail->AltBody = "Your password reset verification code is: $otp\n\nThis code will expire in 5 minutes.\n\nIf you didn't request this, please ignore this email.";
                
                $mail->send();
                header("Location: password_reset_otp.php");
                exit;
                
            } catch (Exception $e) {
                $error = "Failed to send OTP. Please try again later.";
                // Log the actual error for debugging (remove in production)
                error_log("Mailer Error: " . $mail->ErrorInfo);
            }
        } else {
            // Security: Don't reveal if email exists or not
            $error = "If this email is registered, you will receive an OTP shortly.";
            // Or use: $error = "No account found with that email.";
        }
        
        mysqli_stmt_close($stmt);
    }
    } // end CSRF else
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - CTE System</title>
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
        <form class="form" method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <a href="index.php" class="back--button">
                <i class="fas fa-arrow-left"></i>
                Back to Login
            </a>

            <div class="title--container">
                <div class="icon--wrapper">
                    <i class="fas fa-key"></i>
                </div>
                <h1 class="form--title">Forgot Password?</h1>
                <p class="form--subtitle">No worries! Enter your email address and we'll send you a verification code to reset your password.</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="message error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <div class="input--container">
                <div class="email--container">
                    <i class="fas fa-envelope input--icon"></i>
                    <input type="email" id="email" name="email" placeholder="Enter your registered email" required autocomplete="email">
                </div>
            </div>

            <div class="info--box">
                <i class="fas fa-info-circle"></i>
                <strong>Note:</strong> The verification code will expire in 5 minutes. Please check your spam folder if you don't receive it.
            </div>

            <input type="submit" value="Send Verification Code">
        </form>
    </div>
</body>
</html>