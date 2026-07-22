<?php
require_once 'session_config.php';
require_once 'config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require __DIR__ . '/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';

if (!isset($_SESSION['pending_email'])) {
    header("Location: forgot_password.php");
    exit;
}

// Rate limit: max 3 resends
$resend_count = $_SESSION['reset_resend_count'] ?? 0;
if ($resend_count >= 3) {
    echo "<script>alert('Maximum resend limit reached. Please restart the password reset process.'); window.location.href='forgot_password.php';</script>";
    exit;
}

$_SESSION['reset_resend_count'] = $resend_count + 1;
$_SESSION['reset_otp_attempts'] = 0;

$otp = random_int(100000, 999999);
$_SESSION['reset_otp'] = $otp;
$_SESSION['reset_otp_expiry'] = time() + 300;

$email = $_SESSION['pending_email'];

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
    $mail->addAddress($email);

    $mail->isHTML(true);
    $mail->Subject = 'Your new NotiFi password reset code';
    $mail->Body = "
        <!DOCTYPE html><html><head><style>
        body{font-family:Arial,sans-serif;line-height:1.6;color:#333;}
        .container{max-width:600px;margin:0 auto;padding:20px;}
        .header{background-color:#ff6600;color:white;padding:20px;text-align:center;}
        .content{background-color:#f9f9f9;padding:30px;border:1px solid #ddd;}
        .otp-code{font-size:32px;font-weight:bold;letter-spacing:8px;color:#ff6600;text-align:center;padding:20px;background:white;border:2px dashed #ff6600;margin:20px 0;}
        .footer{text-align:center;padding:20px;font-size:12px;color:#666;}
        </style></head><body>
        <div class='container'>
        <div class='header'><h1>Password Reset</h1></div>
        <div class='content'>
        <h2>New Reset Code</h2>
        <p>Your new password reset verification code is:</p>
        <div class='otp-code'>$otp</div>
        <p><strong>⏰ This code will expire in 5 minutes.</strong></p>
        <p>If you did not request this, please ignore this email.</p>
        </div>
        <div class='footer'><p>© 2025 NotiFi. All rights reserved.</p></div>
        </div></body></html>
    ";
    $mail->AltBody = "Your new NotiFi password reset code is: $otp\n\nThis code expires in 5 minutes.";

    $mail->send();
    echo "<script>alert('A new OTP has been sent to your email.'); window.location.href='password_reset_otp.php';</script>";

} catch (Exception $e) {
    echo "<script>alert('Failed to send OTP. Please try again.'); window.location.href='password_reset_otp.php';</script>";
}
?>
