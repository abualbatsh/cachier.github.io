<?php
session_start();

if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: dashboard.php');
    exit;
}

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'config/connection.php';
    
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error_message = 'Please fill in all fields';
    } elseif (strlen($username) < 3) {
        $error_message = 'Username must be at least 3 characters long';
    } elseif (strlen($password) < 6) {
        $error_message = 'Password must be at least 6 characters long';
    } else {
        $stmt = mysqli_prepare($conn, "
            SELECT id, username, password, full_name, role, status 
            FROM users 
            WHERE username = ? OR email = ?
        ");
        mysqli_stmt_bind_param($stmt, "ss", $username, $username);
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($result);
            
            if ($user) {
                // Verify password using MD5 with salt
                $salt = 'CashierPro2024!@#';
                if (md5($password . $salt) === $user['password']) {
                    if ($user['status'] === 'pending') {
                        $error_message = 'Your account is awaiting manager approval. Please wait or contact the manager';
                    } elseif ($user['status'] === 'rejected') {
                        $error_message = 'Your account registration has been rejected. Please contact the manager';
                    } elseif ($user['status'] === 'approved') {
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['logged_in'] = true;
                        
                        header('Location: dashboard.php');
                        exit;
                    } else {
                        $error_message = 'Unknown account status. Please contact the manager';
                    }
                } else {
                    $error_message = 'Invalid username or password';
                }
            } else {
                $error_message = 'Invalid username or password';
            }
        } else {
            $error_message = 'System error: Failed to execute database query';
            error_log("Login error: Failed to execute database query");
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
    <title>Point of Sale System - Cashier Pro</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-header">
            <i class="fas fa-cash-register"></i>
            <h1>Point of Sale System</h1>
            <p>Cashier Pro</p>
        </div>
        
        <?php if ($error_message): ?>
            <div class="message error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success_message): ?>
            <div class="message success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>
        
        <form class="auth-form" method="POST" action="">
            <div class="form-group">
                <label for="username" class="form-label">Username or Email</label>
                <div class="input-wrapper">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" id="username" name="username" class="form-input" required 
                           placeholder="Enter your username or email"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" id="password" name="password" class="form-input" required 
                           placeholder="Enter your password">
                </div>
            </div>
            
            <button type="submit" class="auth-btn" id="loginBtn">
                <i class="fas fa-sign-in-alt"></i>
                <span>Sign In</span>
            </button>
        </form>
        
        <div class="auth-footer">
            <p>Don't have an account? <a href="signup.php">Create new account</a></p>
            <p>All rights reserved &copy; 2024</p>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
        $(document).ready(function() {
            // Add loading state to login button
            $('#loginBtn').on('click', function() {
                $(this).addClass('loading');
                $(this).find('span').text('Signing In...');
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
