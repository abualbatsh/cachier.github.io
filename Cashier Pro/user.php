<?php
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

// Check if user is admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: dashboard.php');
    exit;
}

require_once 'config/connection.php';

// Check user role and set appropriate message
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'add':
            $username = trim($_POST['username'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? 'cashier';
            $status = $_POST['status'] ?? 'approved';
            
            $errors = [];
            
            if (empty($username) || strlen($username) < 3) {
                $errors[] = 'Username must be at least 3 characters long';
            }
            
            if (empty($full_name) || strlen($full_name) < 2) {
                $errors[] = 'Full name must be at least 2 characters long';
            }
            
            if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address';
            }
            
            if (empty($password) || strlen($password) < 6) {
                $errors[] = 'Password must be at least 6 characters long';
            }
            
            if (empty($errors)) {
                // Check if username already exists
                $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "s", $username);
                    if (mysqli_stmt_execute($stmt)) {
                        $result = mysqli_stmt_get_result($stmt);
                        if (mysqli_num_rows($result) > 0) {
                            $message = 'Username already exists';
                            $message_type = 'warning';
                        } else {
                            $salt = 'CashierPro2024!@#';
                            $hashedPassword = md5($password . $salt);
                            $stmt = mysqli_prepare($conn, "
                                INSERT INTO users (username, full_name, email, password, role, status, created_at) 
                                VALUES (?, ?, ?, ?, ?, ?, NOW())
                            ");
                            if ($stmt) {
                                mysqli_stmt_bind_param($stmt, "ssssss", $username, $full_name, $email, $hashedPassword, $role, $status);
                                if (mysqli_stmt_execute($stmt)) {
                                    $message = 'User added successfully';
                                    $message_type = 'success';
                                    $_POST = array();
                                } else {
                                    $message = 'Error adding user: Database execution failed';
                                    $message_type = 'error';
                                }
                            } else {
                                $message = 'Error adding user: Database preparation failed';
                                $message_type = 'error';
                            }
                        }
                    } else {
                        $message = 'Error adding user: Database query failed';
                        $message_type = 'error';
                    }
                    mysqli_stmt_close($stmt);
                } else {
                    $message = 'Error adding user: Database connection failed';
                    $message_type = 'error';
                }
            } else {
                $message = implode('<br>', $errors);
                $message_type = 'error';
            }
            break;
            
        case 'edit':
            $user_id = intval($_POST['user_id'] ?? 0);
            $username = trim($_POST['username'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? 'cashier';
            $status = $_POST['status'] ?? 'approved';
            
            $errors = [];
            
            if ($user_id <= 0) {
                $errors[] = 'Invalid user ID';
            }
            
            if (empty($username) || strlen($username) < 3) {
                $errors[] = 'Username must be at least 3 characters long';
            }
            
            if (empty($full_name) || strlen($full_name) < 2) {
                $errors[] = 'Full name must be at least 2 characters long';
            }
            
            if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address';
            }
            
            if (!empty($password) && strlen($password) < 6) {
                $errors[] = 'Password must be at least 6 characters long';
            }
            
            if (empty($errors)) {
                // Check if username already exists for other users
                $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ? AND id != ?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "si", $username, $user_id);
                    if (mysqli_stmt_execute($stmt)) {
                        $result = mysqli_stmt_get_result($stmt);
                        if (mysqli_num_rows($result) > 0) {
                            $message = 'Username or email already exists';
                            $message_type = 'warning';
                        } else {
                            if (!empty($password)) {
                                $salt = 'CashierPro2024!@#';
                                $hashedPassword = md5($password . $salt);
                                $stmt = mysqli_prepare($conn, "
                                    UPDATE users 
                                    SET username = ?, full_name = ?, email = ?, password = ?, role = ?, status = ?, updated_at = NOW()
                                    WHERE id = ?
                                ");
                                mysqli_stmt_bind_param($stmt, "ssssssi", $username, $full_name, $email, $hashedPassword, $role, $status, $user_id);
                            } else {
                                $stmt = mysqli_prepare($conn, "
                                    UPDATE users 
                                    SET username = ?, full_name = ?, email = ?, role = ?, status = ?, updated_at = NOW()
                                    WHERE id = ?
                                ");
                                mysqli_stmt_bind_param($stmt, "sssssi", $username, $full_name, $email, $role, $status, $user_id);
                            }
                            
                            if ($stmt) {
                                if (mysqli_stmt_execute($stmt)) {
                                    $message = 'User updated successfully';
                                    $message_type = 'success';
                                    $_POST = array();
                                } else {
                                    $message = 'Error updating user: Database execution failed';
                                    $message_type = 'error';
                                }
                            } else {
                                $message = 'Error updating user: Database preparation failed';
                                $message_type = 'error';
                            }
                        }
                    } else {
                        $message = 'Error updating user: Database query failed';
                        $message_type = 'error';
                    }
                    mysqli_stmt_close($stmt);
                } else {
                    $message = 'Error updating user: Database connection failed';
                    $message_type = 'error';
                }
            } else {
                $message = implode('<br>', $errors);
                $message_type = 'error';
            }
            break;
            
        case 'delete':
            $user_id = intval($_POST['user_id'] ?? 0);
            
            if ($user_id > 0) {
                // Prevent admin from deleting themselves
                if ($user_id == $_SESSION['user_id']) {
                    $message = 'You cannot delete your own account';
                    $message_type = 'error';
                } else {
                    $stmt = mysqli_prepare($conn, "SELECT username FROM users WHERE id = ?");
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, "i", $user_id);
                        if (mysqli_stmt_execute($stmt)) {
                            $result = mysqli_stmt_get_result($stmt);
                            $user = mysqli_fetch_assoc($result);
                            
                            if (!$user) {
                                $message = 'User not found';
                                $message_type = 'error';
                            } else {
                                $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id = ?");
                                if ($stmt) {
                                    mysqli_stmt_bind_param($stmt, "i", $user_id);
                                    if (mysqli_stmt_execute($stmt)) {
                                        $message = 'User "' . htmlspecialchars($user['username']) . '" deleted successfully';
                                        $message_type = 'success';
                                    } else {
                                        $message = 'Error deleting user: Database execution failed';
                                        $message_type = 'error';
                                    }
                                } else {
                                    $message = 'Error deleting user: Database preparation failed';
                                    $message_type = 'error';
                                }
                            }
                        } else {
                            $message = 'Error deleting user: Database query failed';
                            $message_type = 'error';
                        }
                        mysqli_stmt_close($stmt);
                    } else {
                        $message = 'Error deleting user: Database connection failed';
                        $message_type = 'error';
                    }
                }
            } else {
                $message = 'Invalid user ID';
                $message_type = 'error';
            }
            break;
            
        case 'change_password':
            $user_id = intval($_POST['user_id'] ?? 0);
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            if (empty($new_password) || empty($confirm_password)) {
                $message = 'Both password fields are required';
                $message_type = 'error';
            } elseif ($new_password !== $confirm_password) {
                $message = 'Passwords do not match';
                $message_type = 'error';
            } elseif (strlen($new_password) < 6) {
                $message = 'Password must be at least 6 characters long';
                $message_type = 'error';
            } else {
                $salt = 'CashierPro2024!@#';
                $hashedPassword = md5($new_password . $salt);
                $stmt = mysqli_prepare($conn, "UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "si", $hashedPassword, $user_id);
                    if (mysqli_stmt_execute($stmt)) {
                        $message = 'Password changed successfully';
                        $message_type = 'success';
                    } else {
                        $message = 'Error changing password: Database execution failed';
                        $message_type = 'error';
                    }
                } else {
                    $message = 'Error changing password: Database preparation failed';
                    $message_type = 'error';
                }
            }
            break;
    }
}

// Handle user details view
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['view']) && !empty($_GET['view'])) {
    $user_id = intval($_GET['view']);
    if ($user_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT id, username, full_name, email, role, status, created_at, updated_at
            FROM users 
            WHERE id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $user_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $view_user = mysqli_fetch_assoc($result);
                    // Format dates
                    if ($view_user['created_at']) {
                        $view_user['created_at'] = date('M d, Y H:i', strtotime($view_user['created_at']));
                    }
                    if ($view_user['updated_at']) {
                        $view_user['updated_at'] = date('M d, Y H:i', strtotime($view_user['updated_at']));
                    }
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Handle user edit form load
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit']) && !empty($_GET['edit'])) {
    $user_id = intval($_GET['edit']);
    if ($user_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT id, username, full_name, email, role, status
            FROM users 
            WHERE id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $user_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $edit_user = mysqli_fetch_assoc($result);
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Handle change password form load
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['password']) && !empty($_GET['password'])) {
    $user_id = intval($_GET['password']);
    if ($user_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT id, username, full_name
            FROM users 
            WHERE id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $user_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $password_user = mysqli_fetch_assoc($result);
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Fetch users with pagination
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

if ($search) {
    $searchTerm = "%$search%";
    $countStmt = mysqli_prepare($conn, "
        SELECT COUNT(*) FROM users 
        WHERE username LIKE ? OR full_name LIKE ? OR email LIKE ? OR role LIKE ?
    ");
    if ($countStmt) {
        mysqli_stmt_bind_param($countStmt, "ssss", $searchTerm, $searchTerm, $searchTerm, $searchTerm);
        if (mysqli_stmt_execute($countStmt)) {
            $result = mysqli_stmt_get_result($countStmt);
            $totalUsers = mysqli_fetch_row($result)[0];
        } else {
            $totalUsers = 0;
        }
        mysqli_stmt_close($countStmt);
    } else {
        $totalUsers = 0;
    }
    
    $stmt = mysqli_prepare($conn, "
        SELECT * FROM users 
        WHERE username LIKE ? OR full_name LIKE ? OR email LIKE ? OR role LIKE ?
        ORDER BY created_at DESC 
        LIMIT ? OFFSET ?
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ssssii", $searchTerm, $searchTerm, $searchTerm, $searchTerm, $per_page, $offset);
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            $users = mysqli_fetch_all($result, MYSQLI_ASSOC);
        } else {
            $users = [];
        }
        mysqli_stmt_close($stmt);
    } else {
        $users = [];
    }
} else {
    $countStmt = mysqli_query($conn, "SELECT COUNT(*) FROM users");
    if ($countStmt) {
        $totalUsers = mysqli_fetch_row($countStmt)[0];
    } else {
        $totalUsers = 0;
    }
    
    $stmt = mysqli_prepare($conn, "SELECT * FROM users ORDER BY created_at DESC LIMIT ? OFFSET ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ii", $per_page, $offset);
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            $users = mysqli_fetch_all($result, MYSQLI_ASSOC);
        } else {
            $users = [];
        }
        mysqli_stmt_close($stmt);
    } else {
        $users = [];
    }
}

$totalPages = ceil($totalUsers / $per_page);

$page_title = "User Management - Point of Sale System";
include 'header.php';
?>

<div class="main-content">
    <!-- Page Header -->
    <div class="page-header">
        <div class="page-header-content">
            <div class="page-header-left">
                <h1>User Management</h1>
                <p>Add, edit, and delete user accounts</p>
            </div>
            <div class="page-header-right">
                <?php if ($is_admin): ?>
                <button class="btn btn-primary" onclick="document.getElementById('addUserBtn').click()">
                    <i class="fas fa-plus"></i>
                    Add New User
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Messages -->
    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'error' ? 'exclamation-circle' : 'info-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- Search and Filter Bar -->
    <div class="search-filter-bar">
        <form method="GET" class="search-form">
            <div class="search-input-group">
                <input type="text" name="search" placeholder="Search by username, full name, or email..." value="<?php echo htmlspecialchars($search); ?>" class="search-input">
            </div>
            <button type="submit" class="search-btn">
                <i class="fas fa-search"></i>
            </button>
        </form>
    </div>

    <!-- Users Table -->
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="7" class="no-data">
                            <div class="no-data-content">
                                <i class="fas fa-users"></i>
                                <p>No users found</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($user['email'] ?: '-'); ?></td>
                            <td>
                                <span class="role-badge role-<?php echo $user['role']; ?>">
                                    <?php echo ucfirst($user['role']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $user['status']; ?>">
                                    <?php echo ucfirst($user['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                            <td class="actions">
                                <a href="?view=<?php echo $user['id']; ?>" class="btn btn-info btn-sm" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($is_admin): ?>
                                <a href="?edit=<?php echo $user['id']; ?>" class="btn btn-warning btn-sm" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="?password=<?php echo $user['id']; ?>" class="btn btn-secondary btn-sm" title="Change Password">
                                    <i class="fas fa-key"></i>
                                </a>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this user?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Add User Modal -->
    <div class="modal-overlay" id="addUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-plus"></i>
                    Add New User
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <div class="modal-body">
                <form method="POST" action="user.php">
                <input type="hidden" name="action" value="add">
                
                    <div class="form-group">
                        <label class="form-label">Username</label>
                        <input type="text" id="username" name="username" required minlength="3" maxlength="50" 
                               value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input type="text" id="full_name" name="full_name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" id="email" name="email" maxlength="100" 
                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Password</label>
                        <input type="password" id="password" name="password" required minlength="6" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Role</label>
                        <select id="role" name="role" required class="form-select">
                            <option value="">Select Role</option>
                            <option value="admin" <?php echo (isset($_POST['role']) && $_POST['role'] === 'admin') ? 'selected' : ''; ?>>Administrator</option>
                            <option value="manager" <?php echo (isset($_POST['role']) && $_POST['role'] === 'manager') ? 'selected' : ''; ?>>Manager</option>
                            <option value="cashier" <?php echo (isset($_POST['role']) && $_POST['role'] === 'cashier') ? 'selected' : ''; ?>>Cashier</option>
                        </select>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add User
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <?php if (isset($edit_user)): ?>
    <div class="modal-overlay" id="editUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-edit"></i>
                    Edit User
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="user.php">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="user_id" value="<?php echo $edit_user['id']; ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Username</label>
                        <input type="text" id="edit_username" name="username" required minlength="3" maxlength="50" 
                               value="<?php echo htmlspecialchars($edit_user['username']); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input type="text" id="edit_full_name" name="full_name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($edit_user['full_name']); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" id="edit_email" name="email" maxlength="100" 
                               value="<?php echo htmlspecialchars($edit_user['email']); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">New Password</label>
                        <input type="password" id="edit_password" name="password" minlength="6" class="form-input-large" 
                               placeholder="Leave empty to keep current password">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Role</label>
                        <select id="edit_role" name="role" required class="form-select">
                            <option value="">Select Role</option>
                            <option value="admin" <?php echo $edit_user['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                            <option value="manager" <?php echo $edit_user['role'] === 'manager' ? 'selected' : ''; ?>>Manager</option>
                            <option value="cashier" <?php echo $edit_user['role'] === 'cashier' ? 'selected' : ''; ?>>Cashier</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select id="edit_status" name="status" required class="form-select">
                            <option value="">Select Status</option>
                            <option value="approved" <?php echo $edit_user['status'] === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="pending" <?php echo $edit_user['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="rejected" <?php echo $edit_user['status'] === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update User
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Change Password Modal -->
    <?php if (isset($password_user)): ?>
    <div class="modal-overlay" id="changePasswordModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-key"></i>
                    Change Password
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="user.php">
                    <input type="hidden" name="action" value="change_password">
                    <input type="hidden" name="user_id" value="<?php echo $password_user['id']; ?>">
                    
                    <div class="form-group">
                        <label class="form-label">User</label>
                        <div class="user-info">
                            <strong><?php echo htmlspecialchars($password_user['full_name']); ?></strong>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">New Password</label>
                        <input type="password" id="new_password" name="new_password" required minlength="6" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="6" class="form-input-large">
                    </div>
                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-key"></i> Change Password
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- View User Details Modal -->
    <?php if (isset($view_user)): ?>
    <div class="modal-overlay" id="viewUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-eye"></i>
                    User Details
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <div class="modal-body">
                <div class="modal-table">
                    <table>
                        <tr>
                            <th><i class="fas fa-user"></i> Username</th>
                            <td><?php echo htmlspecialchars($view_user['username']); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-id-card"></i> Full Name</th>
                            <td><?php echo htmlspecialchars($view_user['full_name']); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-envelope"></i> Email</th>
                            <td><?php echo htmlspecialchars($view_user['email'] ?: 'No email'); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-user-tag"></i> Role</th>
                            <td><?php echo ucfirst(htmlspecialchars($view_user['role'])); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-circle"></i> Status</th>
                            <td><?php echo ucfirst(htmlspecialchars($view_user['status'])); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-calendar-plus"></i> Created</th>
                            <td><?php echo htmlspecialchars($view_user['created_at']); ?></td>
                        </tr>
                        <?php if ($view_user['updated_at']): ?>
                        <tr>
                            <th><i class="fas fa-calendar-check"></i> Last Updated</th>
                            <td><?php echo htmlspecialchars($view_user['updated_at']); ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Hidden button to trigger modal -->
<button id="addUserBtn" style="display: none;" onclick="showAddModal()"></button>

<script>
$(document).ready(function() {
    // Show modals based on URL parameters
    const urlParams = new URLSearchParams(window.location.search);
    
    if (urlParams.get('add') === '1') {
        showAddModal();
    } else if (urlParams.get('edit')) {
        showEditModal();
    } else if (urlParams.get('password')) {
        showChangePasswordModal();
    } else if (urlParams.get('view')) {
        showViewModal();
    }
    
    // Close modal when clicking outside
    $(document).on('click', '.modal-overlay', function(event) {
        if (event.target === this) {
            closeModal();
        }
    });
    
    // Close modal with ESC key
    $(document).on('keydown', function(event) {
        if (event.key === 'Escape') {
            closeModal();
        }
    });
});

function showAddModal() {
    $('#addUserModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showEditModal() {
    $('#editUserModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showChangePasswordModal() {
    $('#changePasswordModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showViewModal() {
    $('#viewUserModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function closeModal() {
    $('.modal-overlay').removeClass('active');
    $('body').css('overflow', 'auto');
    
    // Clear URL parameters
    if (window.history.replaceState) {
        const url = new URL(window.location);
        url.searchParams.delete('add');
        url.searchParams.delete('edit');
        url.searchParams.delete('password');
        url.searchParams.delete('view');
        window.history.replaceState({}, '', url);
    }
}

// Make functions globally available
window.showAddModal = showAddModal;
window.showEditModal = showEditModal;
window.showChangePasswordModal = showChangePasswordModal;
window.showViewModal = showViewModal;
window.closeModal = closeModal;
</script>

<?php include 'footer.php'; ?>
