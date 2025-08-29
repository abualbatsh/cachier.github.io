<?php
/**
 * Customer Management System
 * 
 * SECURITY FEATURE: Only administrators can add, edit, or delete customers.
 * Regular users (cashiers, managers) can only view customers.
 * 
 * This ensures data integrity and prevents unauthorized modifications
 * to customer records.
 */
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

require_once 'config/connection.php';

// Check user role and set appropriate message
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';

$message = '';
$message_type = '';

// Show info message for non-admin users
if (!$is_admin) {
    $message = 'You are in view-only mode. Only administrators can modify customers.';
    $message_type = 'info';
}

// Handle customer addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    // Check if user is admin
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $message = 'Access denied: Only administrators can add customers';
        $message_type = 'error';
    } else {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');
        
        $errors = [];
        if (empty($name)) {
            $errors[] = 'Customer name is required';
        } elseif (strlen($name) < 2) {
            $errors[] = 'Customer name must be at least 2 characters long';
        }
        
        if (empty($phone)) {
            $errors[] = 'Phone number is required';
        } elseif (strlen($phone) < 8) {
            $errors[] = 'Phone number must be at least 8 characters long';
        }
        
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address';
        }
        
        if (empty($errors)) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM customers WHERE phone = ? OR (email = ? AND email != '')");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "ss", $phone, $email);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    if (mysqli_num_rows($result) > 0) {
                        $message = 'Customer with this phone number or email already exists';
                        $message_type = 'warning';
                    } else {
                        $stmt = mysqli_prepare($conn, "
                            INSERT INTO customers (name, phone, email, address, created_at) 
                            VALUES (?, ?, ?, ?, NOW())
                        ");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "ssss", $name, $phone, $email, $address);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Customer added successfully';
                                $message_type = 'success';
                                $_POST = array();
                            } else {
                                $message = 'Error adding customer: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error adding customer: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error adding customer: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error adding customer: Database connection failed';
                $message_type = 'error';
            }
        } else {
            $message = implode(', ', $errors);
            $message_type = 'error';
        }
    }
}

// Handle customer deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $message = 'Access denied: Only administrators can delete customers';
        $message_type = 'error';
    } else {
        $customer_id = intval($_POST['customer_id'] ?? 0);
        
        if ($customer_id > 0) {
            $stmt = mysqli_prepare($conn, "SELECT name FROM customers WHERE id = ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "i", $customer_id);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    $customer = mysqli_fetch_assoc($result);
                    
                    if (!$customer) {
                        $message = 'Customer not found';
                        $message_type = 'error';
                    } else {
                        $stmt = mysqli_prepare($conn, "DELETE FROM customers WHERE id = ?");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "i", $customer_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Customer "' . htmlspecialchars($customer['name']) . '" deleted successfully';
                                $message_type = 'success';
                            } else {
                                $message = 'Error deleting customer: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error deleting customer: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error deleting customer: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error deleting customer: Database connection failed';
                $message_type = 'error';
            }
        }
    }
}

// Handle customer editing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $message = 'Access denied: Only administrators can edit customers';
        $message_type = 'error';
    } else {
        $customer_id = intval($_POST['customer_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');
        
        $errors = [];
        if (empty($name)) {
            $errors[] = 'Customer name is required';
        } elseif (strlen($name) < 2) {
            $errors[] = 'Customer name must be at least 2 characters long';
        }
        
        if (empty($phone)) {
            $errors[] = 'Phone number is required';
        } elseif (strlen($phone) < 8) {
            $errors[] = 'Phone number must be at least 8 characters long';
        }
        
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address';
        }
        
        if (empty($errors)) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM customers WHERE (phone = ? OR (email = ? AND email != '')) AND id != ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "ssi", $phone, $email, $customer_id);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    if (mysqli_num_rows($result) > 0) {
                        $message = 'Customer with this phone number or email already exists';
                        $message_type = 'warning';
                    } else {
                        $stmt = mysqli_prepare($conn, "
                            UPDATE customers 
                            SET name = ?, phone = ?, email = ?, address = ?, updated_at = NOW()
                            WHERE id = ?
                        ");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "ssssi", $name, $phone, $email, $address, $customer_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Customer updated successfully';
                                $message_type = 'success';
                                $_POST = array();
                            } else {
                                $message = 'Error updating customer: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error updating customer: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error updating customer: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error updating customer: Database connection failed';
                $message_type = 'error';
            }
        } else {
            $message = implode(', ', $errors);
            $message_type = 'error';
        }
    }
}

// Handle customer details view
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['view']) && !empty($_GET['view'])) {
    $customer_id = intval($_GET['view']);
    if ($customer_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT id, name, phone, email, address, created_at, updated_at
            FROM customers 
            WHERE id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $customer_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $view_customer = mysqli_fetch_assoc($result);
                    // Format dates
                    if ($view_customer['created_at']) {
                        $view_customer['created_at'] = date('M d, Y H:i', strtotime($view_customer['created_at']));
                    }
                    if ($view_customer['updated_at']) {
                        $view_customer['updated_at'] = date('M d, Y H:i', strtotime($view_customer['updated_at']));
                    }
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Handle customer edit form load
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit']) && !empty($_GET['edit'])) {
    $customer_id = intval($_GET['edit']);
    if ($customer_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT id, name, phone, email, address
            FROM customers 
            WHERE id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $customer_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $edit_customer = mysqli_fetch_assoc($result);
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Fetch all customers for display
$customers = [];
$search = trim($_GET['search'] ?? '');
$sort_by = $_GET['sort'] ?? 'name';
$sort_order = $_GET['order'] ?? 'ASC';

// Validate sort parameters
$allowed_sort_fields = ['name', 'phone', 'email', 'created_at'];
if (!in_array($sort_by, $allowed_sort_fields)) {
    $sort_by = 'name';
}
$sort_order = strtoupper($sort_order) === 'DESC' ? 'DESC' : 'ASC';

$query = "SELECT id, name, phone, email, address, created_at FROM customers";
$params = [];
$types = "";

if (!empty($search)) {
    $query .= " WHERE name LIKE ? OR phone LIKE ? OR email LIKE ?";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param];
    $types = "sss";
}

$query .= " ORDER BY $sort_by $sort_order";

$stmt = mysqli_prepare($conn, $query);
if ($stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $customers[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
}

$page_title = "Customer Management - Point of Sale System";
include 'header.php';
?>

<div class="main-content">
    <!-- Page Header -->
    <div class="page-header">
        <div class="page-header-content">
            <div class="page-header-left">
                <h1>Customer Management</h1>
                <p>Add, edit, and delete customer data</p>
            </div>
            <div class="page-header-right">
                <?php if ($is_admin): ?>
                <button class="btn btn-primary" onclick="document.getElementById('addCustomerBtn').click()">
                    <i class="fas fa-plus"></i>
                    Add New Customer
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
                <input type="text" name="search" placeholder="Search by customer name, phone, or email..." value="<?php echo htmlspecialchars($search); ?>" class="search-input">
            </div>
            <button type="submit" class="search-btn">
                <i class="fas fa-search"></i>
            </button>
        </form>
    </div>

    <!-- Customers Table -->
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Phone</th>
                    <th>Email</th>
                    <th>Address</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr>
                        <td colspan="6" class="no-data">
                            <div class="no-data-content">
                                <i class="fas fa-users"></i>
                                <p>No customers found</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($customers as $customer): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($customer['name']); ?></td>
                            <td><?php echo htmlspecialchars($customer['phone']); ?></td>
                            <td><?php echo htmlspecialchars($customer['email'] ?: '-'); ?></td>
                            <td><?php echo htmlspecialchars($customer['address'] ?: '-'); ?></td>
                            <td><?php echo date('M d, Y', strtotime($customer['created_at'])); ?></td>
                            <td class="actions">
                                <a href="?view=<?php echo $customer['id']; ?>" class="btn btn-info btn-sm" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($is_admin): ?>
                                <a href="?edit=<?php echo $customer['id']; ?>" class="btn btn-warning btn-sm" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this customer?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Add Customer Modal -->
    <div class="modal-overlay" id="addCustomerModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-plus"></i>
                    Add New Customer
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <div class="modal-body">
                <form method="POST" action="customers.php">
                <input type="hidden" name="action" value="add">
                
                    <div class="form-group">
                        <label class="form-label">Customer Name</label>
                        <input type="text" id="name" name="name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" id="email" name="email" maxlength="100" 
                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" id="phone" name="phone" maxlength="20" 
                                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" class="form-input-large">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Address</label>
                            <input type="text" id="address" name="address" maxlength="200" 
                                   value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>" class="form-input-large">
                        </div>
                    </div>
                    

                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add Customer
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Customer Modal -->
    <?php if (isset($edit_customer)): ?>
    <div class="modal-overlay" id="editCustomerModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-edit"></i>
                    Edit Customer
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <div class="modal-body">
                <form method="POST" action="customers.php">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="customer_id" value="<?php echo $edit_customer['id']; ?>">
                
                    <div class="form-group">
                        <label class="form-label">Customer Name</label>
                        <input type="text" id="edit_name" name="name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($edit_customer['name']); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" id="edit_phone" name="phone" required minlength="8" maxlength="20" 
                               value="<?php echo htmlspecialchars($edit_customer['phone']); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" id="edit_email" name="email" maxlength="100" 
                               value="<?php echo htmlspecialchars($edit_customer['email']); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Address</label>
                        <textarea id="edit_address" name="address" maxlength="255" class="form-textarea" rows="3" 
                                  placeholder="Enter customer address..."><?php echo htmlspecialchars($edit_customer['address']); ?></textarea>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Customer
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

    <!-- View Customer Details Modal -->
    <?php if (isset($view_customer)): ?>
    <div class="modal-overlay" id="viewCustomerModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-eye"></i>
                    Customer Details
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <div class="modal-body">
                <div class="modal-table">
                    <table>
                        <tr>
                            <th><i class="fas fa-user"></i> Name</th>
                            <td><?php echo htmlspecialchars($view_customer['name']); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-phone"></i> Phone</th>
                            <td><?php echo htmlspecialchars($view_customer['phone']); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-envelope"></i> Email</th>
                            <td><?php echo htmlspecialchars($view_customer['email'] ?: 'No email'); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-map-marker-alt"></i> Address</th>
                            <td><?php echo htmlspecialchars($view_customer['address'] ?: 'No address'); ?></td>
                        </tr>
                        <tr>
                            <th><i class="fas fa-calendar-plus"></i> Created</th>
                            <td><?php echo htmlspecialchars($view_customer['created_at']); ?></td>
                        </tr>
                        <?php if ($view_customer['updated_at']): ?>
                        <tr>
                            <th><i class="fas fa-calendar-check"></i> Last Updated</th>
                            <td><?php echo htmlspecialchars($view_customer['updated_at']); ?></td>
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
<button id="addCustomerBtn" style="display: none;" onclick="showAddModal()"></button>

<script>
$(document).ready(function() {
    // Show modals based on URL parameters
    const urlParams = new URLSearchParams(window.location.search);
    
    if (urlParams.get('add') === '1') {
        showAddModal();
    } else if (urlParams.get('edit')) {
        showEditModal();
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
    $('#addCustomerModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showEditModal() {
    $('#editCustomerModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showViewModal() {
    $('#viewCustomerModal').addClass('active');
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
        url.searchParams.delete('view');
        window.history.replaceState({}, '', url);
    }
}

// Make functions globally available
window.showAddModal = showAddModal;
window.showEditModal = showEditModal;
window.showViewModal = showViewModal;
window.closeModal = closeModal;
</script>

<?php include 'footer.php'; ?>
