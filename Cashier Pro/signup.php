<?php
session_start();

if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: dashboard.php');
    exit;
}

$message = '';
$message_type = '';

if (isset($_POST['submit'])) {
    require_once 'config/connection.php';
    
    $username = trim($_POST['username']);
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $cpassword = $_POST['cpassword'];
    $role = 'cashier'; // Default role - only admin can change this later

    // Validate input
    if (empty($username) || empty($full_name) || empty($email) || empty($password)) {
        $message = 'All fields are required!';
        $message_type = 'error';
    } elseif (strlen($username) < 3) {
        $message = 'Username must be at least 3 characters long!';
        $message_type = 'error';
    } elseif (strlen($password) < 6) {
        $message = 'Password must be at least 6 characters long!';
        $message_type = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address!';
        $message_type = 'error';
    } else {
        // Check if user exists
        $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE username = ? OR email = ?");
        mysqli_stmt_bind_param($stmt, "ss", $username, $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (mysqli_num_rows($result) > 0) {
            $message = 'Username or email already exists!';
            $message_type = 'error';
        } else {
            if ($password != $cpassword) {
                $message = 'Confirm password not matched!';
                $message_type = 'error';
            } else {
                // Encrypt password using MD5 with salt
                $salt = 'CashierPro2024!@#';
                $hashedPassword = md5($password . $salt);
                
                // Insert new user with pending status
                $stmt = mysqli_prepare($conn, "INSERT INTO users (username, full_name, email, password, role, status, created_at) VALUES (?, ?, ?, ?, ?, 'pending', NOW())");
                mysqli_stmt_bind_param($stmt, "sssss", $username, $full_name, $email, $hashedPassword, $role);
                
                if (mysqli_stmt_execute($stmt)) {
                    $user_id = mysqli_insert_id($conn);
                    $message = 'Account created successfully! Please wait for manager approval before you can login.';
                    $message_type = 'success';
                } else {
                    $message = 'Error creating account. Please try again.';
                    $message_type = 'error';
                }
            }
        }
        
        mysqli_stmt_close($stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Account - Cashier Pro</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-header">
            <i class="fas fa-user-plus"></i>
            <h1>Join Cashier Pro</h1>
            <p>Create your account and start managing your business efficiently</p>
        </div>
        
        <?php if ($message): ?>
            <div class="message <?php echo isset($message_type) ? $message_type : 'error'; ?>">
                <i class="fas fa-<?php echo isset($message_type) && $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <form class="auth-form" action="" method="post">
            <!-- All form fields are present: Username, Full Name, Email, Password, Confirm Password -->
            <div class="form-group">
                <label for="username" class="form-label">Username</label>
                <div class="input-wrapper">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" name="username" id="username" class="form-input" 
                           placeholder="Enter your username" required minlength="3"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label for="full_name" class="form-label">Full Name</label>
                <div class="input-wrapper">
                    <i class="fas fa-id-card input-icon"></i>
                    <input type="text" name="full_name" id="full_name" class="form-input" 
                           placeholder="Enter your full name" required
                           value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <div class="input-wrapper">
                    <i class="fas fa-envelope input-icon"></i>
                    <input type="email" name="email" id="email" class="form-input" 
                           placeholder="Enter your email address" required
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" name="password" id="password" class="form-input" 
                           placeholder="Create a password" required minlength="6">
                </div>
            </div>
            
            <div class="form-group">
                <label for="cpassword" class="form-label">Confirm Password</label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" name="cpassword" id="cpassword" class="form-input" 
                           placeholder="Confirm your password" required minlength="6">
                </div>
            </div>
            
            <button type="submit" name="submit" class="auth-btn">
                <i class="fas fa-user-plus"></i>
                <span>Register Now</span>
            </button>
        </form>
        
        <div class="auth-footer">
            <p>Already have an account? <a href="index.php">Login Now</a></p>
            <p>All rights reserved &copy; 2024</p>
        </div>
    </div>
    
    <script>
        $(document).ready(function() {
            // Add loading state to register button
            $('button[name="submit"]').on('click', function() {
                $(this).addClass('loading');
                $(this).find('span').text('Creating Account...');
            });
            
            // Auto-focus on username field
            $('#username').focus();
            
            // Add smooth transitions for form inputs
            $('.form-input').on('focus', function() {
                $(this).parent().addClass('focused');
            }).on('blur', function() {
                if (!$(this).val()) {
                    $(this).parent().removeClass('focused');
                }
            });
        });
    </script>
</body>
</html>