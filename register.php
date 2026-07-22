<?php
require_once __DIR__ . '/config.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
//Target PHPMailer directory
require __DIR__ . '/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';

require_once 'session_config.php';

// Redirect already-logged-in users
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}
include("database.php");
$message = "";

// CSRF token generation (run on every page load)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Password strength checker function
function is_strong_password($password) {
    // At least 8 characters, one uppercase, one lowercase, one number, one special character
    return preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\d]).{8,}$/', $password);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF token check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid CSRF token. Please reload the page and try again.";
    } else {
        $firstName = filter_input(INPUT_POST, "firstName", FILTER_SANITIZE_SPECIAL_CHARS);
        $lastName = filter_input(INPUT_POST, "lastName", FILTER_SANITIZE_SPECIAL_CHARS);
        $faculty_id = filter_input(INPUT_POST, "faculty_id", FILTER_SANITIZE_SPECIAL_CHARS);
        $program = filter_input(INPUT_POST, "program", FILTER_SANITIZE_SPECIAL_CHARS);
        $email = filter_input(INPUT_POST, "email", FILTER_SANITIZE_EMAIL);
        $phone_number = preg_replace('/\D/', '', $_POST['phone_number'] ?? '');
        $password = $_POST['password'];
        $confirmPassword = $_POST['confirmPassword'];

        if (empty($firstName)) {
            $message = "Please enter your first name.";
        } elseif (empty($lastName)) {
            $message = "Please enter your last name.";
        } elseif (empty($faculty_id)) {
            $message = "Please enter your faculty ID.";
        } elseif (!preg_match('/^[A-Z0-9][A-Z0-9\-]{2,19}$/', $faculty_id)) {
            $message = "Invalid Faculty ID format.";
        } elseif (empty($program)) {
            $message = "Please enter your program.";
        } elseif (!preg_match('/^[A-Z]{2,10}$/', $program)) {
            $message = "Program must be 2-10 uppercase letters (e.g., BSED, BEED, BSIT).";
        } elseif (empty($email)) {
            $message = "Please enter your email.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Invalid email format.";
        } elseif (!preg_match('/@antiquespride\.edu\.ph$/i', $email)) {
            $message = "Registration is restricted to official @antiquespride.edu.ph email addresses.";
        } elseif (!empty($_POST['phone_number']) && !preg_match('/^(09\d{9}|639\d{9}|\+639\d{9})$/', preg_replace('/\s/', '', $_POST['phone_number']))) {
            $message = "Invalid phone number. Use format: 09XXXXXXXXX";
        } elseif (empty($password)) {
            $message = "Please enter your password.";
        } elseif (!is_strong_password($password)) {
            $message = "Password must be at least 8 characters and include uppercase, lowercase, number, and special character.";
        } elseif ($password !== $confirmPassword) {
            $message = "Passwords do not match.";
        } else {
            // Check for existing email
            $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            if (mysqli_num_rows($result) > 0) {
                $message = "Email already exists.";
            } else {
                // Check for existing faculty ID
                $stmt2 = mysqli_prepare($conn, "SELECT id FROM users WHERE faculty_id = ?");
                mysqli_stmt_bind_param($stmt2, "s", $faculty_id);
                mysqli_stmt_execute($stmt2);
                $result2 = mysqli_stmt_get_result($stmt2);

                if (mysqli_num_rows($result2) > 0) {
                    $message = "Faculty ID already exists.";
                } else {
                    // Store temporary data in session
                    $_SESSION['pending_firstName'] = $firstName;
                    $_SESSION['pending_lastName'] = $lastName;
                    $_SESSION['pending_faculty_id'] = $faculty_id;
                    $_SESSION['pending_program'] = $program;
                    $_SESSION['pending_email'] = $email;
                    $_SESSION['pending_phone'] = $phone_number;
                    $_SESSION['pending_password'] = password_hash($password, PASSWORD_DEFAULT);
                    $_SESSION['otp_attempts'] = 0;
                    $_SESSION['otp_resend_count'] = 0;

                    // Generate OTP and expiration (cryptographically secure)
                    $otp = random_int(100000, 999999);
                    $_SESSION['otp'] = $otp;
                    $_SESSION['otp_expiration'] = time() + 300; // valid for 5 minutes

                    // Send OTP email with PHPMailer
                    $mail = new PHPMailer(true);

                    try {
                        $mail->isSMTP();
                        $mail->Host = MAIL_HOST;
                        $mail->SMTPAuth = true;
                        $mail->Username = MAIL_USERNAME;
                        $mail->Password = MAIL_PASSWORD;
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port = MAIL_PORT;

                        // Sender and receiver
                        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
                        $mail->addAddress($email);

                        // Email content
                        $mail->isHTML(true);
                        $mail->Subject = 'Please verify your email';
                        $mail->Body = "
                            <!DOCTYPE html>
                            <html>
                            <head>
                                <style>
                                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                                    .header { background-color: #3b82f6; color: white; padding: 20px; text-align: center; }
                                    .content { background-color: #f9f9f9; padding: 30px; border: 1px solid #ddd; }
                                    .otp-code { 
                                        font-size: 32px; 
                                        font-weight: bold; 
                                        letter-spacing: 8px; 
                                        color: #3b82f6; 
                                        text-align: center; 
                                        padding: 20px;
                                        background: white;
                                        border: 2px dashed #3b82f6;
                                        margin: 20px 0;
                                    }
                                    .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; }
                                </style>
                            </head>
                            <body>
                                <div class='container'>
                                    <div class='header'>
                                        <h1>Email Verification</h1>
                                    </div>
                                    <div class='content'>
                                        <h2>Hello,</h2>
                                        <p>Thank you for registering with NotiFi! Please verify your email address to complete your registration.</p>
                                        <p>Your verification code is:</p>
                                        <div class='otp-code'>$otp</div>
                                        <p><strong>⏰ This code will expire in 5 minutes.</strong></p>
                                        <p>If you didn't create an account with NotiFi, please ignore this email.</p>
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
                        $mail->AltBody = "Your NotiFi verification code is: $otp\n\nThis code will expire in 5 minutes.\n\nIf you didn't create an account, please ignore this email.";

                        $mail->send();
                        $message = 'OTP sent successfully! Please check your email.';
                        
                        // redirect to OTP verification page
                        header("Location: email_otp.php");
                        exit();

                    } catch (Exception $e) {
                        $message = "Failed to send OTP. Error: {$mail->ErrorInfo}";
                    }
                }
                mysqli_stmt_close($stmt2);
            }

            mysqli_stmt_close($stmt);
            mysqli_close($conn);
        }

    }
}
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
    <link rel="stylesheet" href="register.css">
    <script src="register.js" defer></script>
    <title>NotiFi - sign up</title>
</head>
<body>
    <div class="form--container">
        <form class="form" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <div class="title--container">
            <h2 class="register--title">Create a new account</h2>
            <span class="register--subtitle">Just a few steps to get started</span>
        </div>
         <div id="name--container">
             <input type="text" id="firstName" name="firstName" placeholder="First name" required value="<?php echo htmlspecialchars($firstName ?? ''); ?>">
             <input type="text" id="lastName" name="lastName" placeholder="Last name" required value="<?php echo htmlspecialchars($lastName ?? ''); ?>">
         </div>
         <div class="form-group">
            <input 
                type="text" 
                name="faculty_id" 
                placeholder="Faculty ID"
                required
                pattern="[A-Z0-9][A-Z0-9\-]{2,19}"
                title="Faculty ID must contain only uppercase letters, numbers, and hyphens"
                class="input-field faculty-id-input"
                value="<?php echo htmlspecialchars($faculty_id ?? ''); ?>"
            >
        </div>

      <div class="form-group">
    <input 
        type="text" 
        name="program" 
        placeholder="Program (e.g., BSED, BEED, BSIT)"
        required
        pattern="[A-Z]{2,10}"
        title="Program must be 2-10 uppercase letters"
        class="input-field program-input"
        style="padding: 12px 16px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 14px; width: 100%;"
        value="<?php echo htmlspecialchars($program ?? ''); ?>"
        oninput="this.value = this.value.toUpperCase()"
    >
    </div>

        <input 
            type="email"
            name="email"
            id="email" 
            pattern="[a-zA-Z0-9._%+-]+@antiquespride\.edu\.ph$" 
            title="Must be a valid @antiquespride.edu.ph email address"
            required value="<?php echo htmlspecialchars($email ?? ''); ?>"
            placeholder="yourname@antiquespride.edu.ph">
        <small style="display:block;color:#64748b;margin-top:4px;">Use your official @antiquespride.edu.ph email address.</small>

        <div class="form-group">
            <input 
                type="tel"
                name="phone_number"
                id="phone_number"
                placeholder="Phone number (e.g., 09XXXXXXXXX)"
                pattern="(09|\+639|639)\d{9}"
                title="Philippine mobile number, e.g. 09171234567"
                class="input-field"
                style="padding: 12px 16px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 14px; width: 100%;"
                value="<?php echo htmlspecialchars($_POST['phone_number'] ?? ''); ?>"
            >
            <small style="color:#64748b; font-size:12px;">Optional — used for SMS notifications</small>
        </div>
        <div class="password--container">
            <input type="password" id="password" name="password" placeholder="Enter your password" required >
                <button type="button" class="password-toggle" id="togglePassword">
        <i id="eyeOpen" class="fa-solid fa-eye"></i>
        <i id="eyeClosed" class="fa-solid fa-eye-slash" style="display:none;"></i>
                </button>
        </div>
            <div class="password--container">
                <input type="password" id="confirmPassword" name="confirmPassword" placeholder="Confirm your password">
                    <button type="button" class="password-toggle" id="toggleConfirmPassword">
                <i id="eyeOpenConfirm" class="fa-solid fa-eye"></i>
                <i id="eyeClosedConfirm" class="fa-solid fa-eye-slash" style="display:none;"></i>
                    </button>
            </div>


        <input type="submit" value="Register"></input>
        <?php if(!empty($message)): ?>
            <div class="message" style="color:red; margin-top:10px;"> <?php echo htmlspecialchars($message); ?> </div>
        <?php endif; ?>

            <div class="divider">
                <span class="divider-text">or</span>
            </div>
            
        <div class="login--container">
            <span class="login--text">Already have an account?</span><a class="login--link" href="index.php">Log in</a>
        </div>
    </form>
    </div>
    
</body>
</html>