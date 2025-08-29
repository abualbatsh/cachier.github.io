<?php
/**
 * Sales Management System
 * 
 * SECURITY FEATURE: Only administrators can edit or delete sales.
 * Regular users (cashiers, managers) can only view sales.
 * 
 * This ensures data integrity and prevents unauthorized modifications
 * to sales records.
 */
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

require_once 'config/connection.php';
// Currency formatting functions (inline)
function formatCurrency($amount, $currency = 'JOD') {
    if ($amount === null || $amount === '') {
        return '0.00 jod';
    }
    return number_format(floatval($amount), 2) . ' jod';
}

        // Check user role and set appropriate message
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
if (!$is_admin) {
    $message = 'You are in view-only mode. Only administrators can modify sales.';
    $message_type = 'info';
}

// Handle sale edit form load
$edit_sale = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_sale']) && !empty($_GET['edit_sale'])) {
    if (!$is_admin) {
        header('Location: sales.php');
        exit;
    }
    
    $sale_id = intval($_GET['edit_sale']);
    if ($sale_id > 0) {
        // Fetch sale data
        $stmt = mysqli_prepare($conn, "
            SELECT s.*, c.name as customer_name, c.phone as customer_phone, c.email as customer_email
            FROM sales s
            LEFT JOIN customers c ON s.customer_id = c.id
            WHERE s.id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $sale_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $edit_sale = mysqli_fetch_assoc($result);
                    
                    // Fetch sale items
                    $stmt_items = mysqli_prepare($conn, "
                        SELECT si.*, p.name as product_name, p.price as product_price
                        FROM sale_items si
                        JOIN products p ON si.product_id = p.id
                        WHERE si.sale_id = ?
                    ");
                    if ($stmt_items) {
                        mysqli_stmt_bind_param($stmt_items, 'i', $sale_id);
                        if (mysqli_stmt_execute($stmt_items)) {
                            $result_items = mysqli_stmt_get_result($stmt_items);
                            $edit_sale['items'] = mysqli_fetch_all($result_items, MYSQLI_ASSOC);
                        }
                        mysqli_stmt_close($stmt_items);
                    }
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

        // Handle sale update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_sale') {
            // Check if user is admin
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $error = 'Access denied: Only administrators can update sales';
    } else {
        $sale_id = intval($_POST['sale_id'] ?? 0);
        $customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
        $payment_method = $_POST['payment_method'] ?? 'cash';
        $notes = trim($_POST['notes'] ?? '');
        $discount = floatval($_POST['discount'] ?? 0);
        
        if ($sale_id > 0) {
            mysqli_begin_transaction($conn);
            
            // Update sale record
            $stmt = mysqli_prepare($conn, "
                UPDATE sales 
                SET customer_id = ?, payment_method = ?, notes = ?, discount_value = ?, 
                    discount_amount = ?, updated_at = NOW()
                WHERE id = ?
            ");
            if ($stmt) {
                $discount_amount = 0;
                if ($discount > 0) {
                    // Calculate discount amount based on subtotal
                    $stmt_subtotal = mysqli_prepare($conn, "
                        SELECT SUM(si.quantity * si.unit_price) as subtotal
                        FROM sale_items si
                        WHERE si.sale_id = ?
                    ");
                    if ($stmt_subtotal) {
                        mysqli_stmt_bind_param($stmt_subtotal, 'i', $sale_id);
                        if (mysqli_stmt_execute($stmt_subtotal)) {
                            $result_subtotal = mysqli_stmt_get_result($stmt_subtotal);
                            $subtotal_data = mysqli_fetch_assoc($result_subtotal);
                            $subtotal = floatval($subtotal_data['subtotal'] ?? 0);
                            $discount_amount = ($subtotal * $discount) / 100;
                        }
                        mysqli_stmt_close($stmt_subtotal);
                    }
                }
                
                mysqli_stmt_bind_param($stmt, 'issddi', $customer_id, $payment_method, $notes, $discount, $discount_amount, $sale_id);
                if (mysqli_stmt_execute($stmt)) {
                    if (mysqli_commit($conn)) {
                        $success = 'Sale updated successfully';
                        // Reload page to refresh data
                        header('Location: sales.php');
                        exit;
                    } else {
                        mysqli_rollback($conn);
                        $error = 'Error updating sale: Failed to commit transaction';
                    }
                } else {
                    mysqli_rollback($conn);
                    $error = 'Error updating sale: Failed to update sale record';
                }
                mysqli_stmt_close($stmt);
            } else {
                mysqli_rollback($conn);
                $error = 'Error updating sale: Failed to prepare update statement';
            }
        } else {
            $error = 'Invalid sale ID';
        }
    }
}

        // Handle sale deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
            // Check if user is admin
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $error = 'Access denied: Only administrators can delete sales';
    } else {
        $sale_id = intval($_POST['sale_id'] ?? 0);
        
        if ($sale_id > 0) {
            $stmt = mysqli_prepare($conn, "SELECT * FROM sales WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $sale_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                $sale = mysqli_fetch_assoc($result);
                
                if (!$sale) {
                    $error = 'Sale not found';
                } else {
                    mysqli_begin_transaction($conn);
                    $stmt = mysqli_prepare($conn, "SELECT product_id, quantity FROM sale_items WHERE sale_id = ?");
                    mysqli_stmt_bind_param($stmt, "i", $sale_id);
                    if (mysqli_stmt_execute($stmt)) {
                        $result = mysqli_stmt_get_result($stmt);
                        $sale_items = mysqli_fetch_all($result, MYSQLI_ASSOC);
                        
                        $stockRestored = true;
                        foreach ($sale_items as $item) {
                            $stmt = mysqli_prepare($conn, "
                                UPDATE products 
                                SET stock_quantity = stock_quantity + ? 
                                WHERE id = ?
                            ");
                            mysqli_stmt_bind_param($stmt, "ii", $item['quantity'], $item['product_id']);
                            if (!mysqli_stmt_execute($stmt)) {
                                $stockRestored = false;
                                break;
                            }
                        }
                        
                        if ($stockRestored) {
                            $stmt = mysqli_prepare($conn, "DELETE FROM sale_items WHERE sale_id = ?");
                            mysqli_stmt_bind_param($stmt, "i", $sale_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $stmt = mysqli_prepare($conn, "DELETE FROM sales WHERE id = ?");
                                mysqli_stmt_bind_param($stmt, "i", $sale_id);
                                if (mysqli_stmt_execute($stmt)) {
                                    if (mysqli_commit($conn)) {
                                        $success = 'Sale deleted successfully and stock restored';
                                        // Reload page to refresh data
                                        header('Location: sales.php');
                                        exit;
                                    } else {
                                        mysqli_rollback($conn);
                                        $error = 'Error deleting sale: Failed to commit transaction';
                                    }
                                } else {
                                    mysqli_rollback($conn);
                                    $error = 'Error deleting sale: Failed to delete sale record';
                                }
                            } else {
                                mysqli_rollback($conn);
                                $error = 'Error deleting sale: Failed to delete sale items';
                            }
                        } else {
                            mysqli_rollback($conn);
                            $error = 'Error deleting sale: Failed to restore stock';
                        }
                    } else {
                        mysqli_rollback($conn);
                        $error = 'Error deleting sale: Failed to fetch sale items';
                    }
                }
            } else {
                $error = 'Error deleting sale: Failed to check sale existence';
            }
        }
    }
}

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

if ($search) {
    $searchTerm = "%$search%";
    $countStmt = mysqli_prepare($conn, "
        SELECT COUNT(*) FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.id
        WHERE s.sale_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?
    ");
    mysqli_stmt_bind_param($countStmt, "sss", $searchTerm, $searchTerm, $searchTerm);
    if (mysqli_stmt_execute($countStmt)) {
        $result = mysqli_stmt_get_result($countStmt);
        $totalSales = $result->fetch_row()[0];
    } else {
        $totalSales = 0;
    }
    
    $stmt = mysqli_prepare($conn, "
        SELECT s.*, c.name as customer_name, c.phone as customer_phone,
               u.full_name as cashier_name
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.id
        LEFT JOIN users u ON s.user_id = u.id
        WHERE s.sale_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?
        ORDER BY s.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    mysqli_stmt_bind_param($stmt, "sssii", $searchTerm, $searchTerm, $searchTerm, $per_page, $offset);
    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);
        $sales = mysqli_fetch_all($result, MYSQLI_ASSOC);
    } else {
        $sales = [];
    }
} else {
    $countStmt = mysqli_query($conn, "SELECT COUNT(*) FROM sales");
    if ($countStmt) {
        $totalSales = mysqli_fetch_row($countStmt)[0];
    } else {
        $totalSales = 0;
    }
    
    $stmt = mysqli_prepare($conn, "
        SELECT s.*, c.name as customer_name, c.phone as customer_phone,
               u.full_name as cashier_name
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.id
        LEFT JOIN users u ON s.user_id = u.id
        ORDER BY s.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    mysqli_stmt_bind_param($stmt, "ii", $per_page, $offset);
    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);
        $sales = mysqli_fetch_all($result, MYSQLI_ASSOC);
    } else {
        $sales = [];
    }
}

$totalPages = ceil($totalSales / $per_page);

// Get sale details if view_sale parameter is set
$selected_sale = null;
$sale_items = [];
if (isset($_GET['view_sale']) && !empty($_GET['view_sale'])) {
    $sale_id = intval($_GET['view_sale']);
    
    // Fetch sale details
    $stmt = mysqli_prepare($conn, "
        SELECT s.*, c.name as customer_name, c.phone as customer_phone, c.email as customer_email,
               u.full_name as cashier_name
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.id
        LEFT JOIN users u ON s.user_id = u.id
        WHERE s.id = ?
    ");
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $sale_id);
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            $selected_sale = mysqli_fetch_assoc($result);
            
            if ($selected_sale) {
                // Fetch sale items
                $stmt = mysqli_prepare($conn, "
                    SELECT si.*, p.name as product_name, p.description as product_description
                    FROM sale_items si
                    JOIN products p ON si.product_id = p.id
                    WHERE si.sale_id = ?
                    ORDER BY si.id
                ");
                
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "i", $sale_id);
                    if (mysqli_stmt_execute($stmt)) {
                        $result = mysqli_stmt_get_result($stmt);
                        $sale_items = mysqli_fetch_all($result, MYSQLI_ASSOC);
                    }
                }
            }
        }
    }
}

$page_title = "Sales Management - Point of Sale System";
include 'header.php';
?>

    <div class="main-content">
        <?php if (isset($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($message) && !$is_admin): ?>
            <div class="view-only-message">
                <div class="message-icon">
                    <i class="fas fa-info-circle"></i>
                </div>
                <div class="message-content">
                    <div class="message-title">View-Only Mode</div>
                    <div class="message-text"><?php echo htmlspecialchars($message); ?></div>
                </div>
            </div>
        <?php endif; ?>
        


        <div class="page-header">
            <div class="page-header-content">
                <div class="page-header-left">
                    <h1>Sales Management</h1>
                    <p>View and manage all sales transactions</p>
                </div>
                <div class="page-header-right">
                    <a href="new_sale.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> New Sale
                    </a>
                </div>
            </div>
        </div>

            <!-- Search and Filter Section -->
    <div class="search-filter-bar">
        <form method="GET" action="" class="search-form">
            <div class="search-input-group">
                <input type="text" name="search" placeholder="Search by invoice number, customer name, or phone number..."
                value="<?php echo htmlspecialchars($search); ?>" class="search-input">
            </div>
            <button type="submit" class="search-btn">
                <i class="fas fa-search"></i>
            </button>
        </form>
    </div>

        <!-- Sales Table -->
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Customer</th>
                        <th>Cashier</th>
                        <th>Amount</th>
                        <th>Payment Method</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sales)): ?>
                        <tr>
                            <td colspan="7" class="no-data">
                                <div class="no-data-content">
                                    <i class="fas fa-receipt"></i>
                                    <p>No sales found</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sales as $sale): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($sale['sale_number']); ?></strong>
                                </td>
                                <td>
                                    <?php if ($sale['customer_name']): ?>
                                        <div class="customer-info">
                                            <div class="customer-name"><?php echo htmlspecialchars($sale['customer_name']); ?></div>
                                            <div class="customer-phone"><?php echo htmlspecialchars($sale['customer_phone']); ?></div>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">Regular Customer</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($sale['cashier_name']); ?></td>
                                <td>
                                    <span class="amount"><?php echo formatCurrency($sale['total_amount']); ?></span>
                                </td>
                                <td>
                                    <span class="payment-method payment-<?php echo $sale['payment_method']; ?>">
                                        <?php echo ucfirst($sale['payment_method']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y H:i', strtotime($sale['created_at'])); ?></td>
                                <td>
                                    <div class="actions">
                                        <button type="button" onclick="openSaleDetails(<?php echo $sale['id']; ?>)"
                                                class="btn btn-info btn-sm" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        
                                        <?php if ($is_admin): ?>
                                            <a href="?edit_sale=<?php echo $sale['id']; ?>" 
                                               class="btn btn-warning btn-sm" title="Edit Sale">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            
                                            <form method="POST" action="" style="display: inline;" 
                                                  onsubmit="return confirm('Are you sure you want to delete this sale? This action cannot be undone.')">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="sale_id" value="<?php echo $sale['id']; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm" title="Delete Sale">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" 
                       class="page-link">&laquo; Previous</a>
                <?php endif; ?>
                
                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <a href="?page=<?php echo $i; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" 
                       class="page-link <?php echo $i === $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" 
                       class="page-link">Next &raquo;</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Sale Details Modal -->
    <div id="saleDetailsModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-receipt"></i> Sale Details</h3>
                <button type="button" class="modal-close" onclick="closeSaleModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div id="saleDetailsContent">
                    <!-- Sale details will be loaded here via AJAX -->
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeSaleModal()">Close</button>
                <button type="button" class="btn btn-primary" onclick="printSaleDetails()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
        </div>
    </div>

    <!-- Edit Sale Modal -->
    <?php if (isset($edit_sale)): ?>
    <div id="editSaleModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-edit"></i> Edit Sale</h3>
                <button type="button" class="modal-close" onclick="closeEditSaleModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form method="POST" class="modal-form">
                <input type="hidden" name="action" value="update_sale">
                <input type="hidden" name="sale_id" value="<?php echo $edit_sale['id']; ?>">
                
                <div class="modal-section">
                    <h4><i class="fas fa-receipt"></i> Sale Information</h4>
                    <div class="modal-details">
                        <div class="modal-details-row">
                            <strong><i class="fas fa-hashtag"></i> Sale Number</strong>
                            <span><?php echo htmlspecialchars($edit_sale['sale_number'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="modal-details-row">
                            <strong><i class="fas fa-calendar"></i> Sale Date</strong>
                            <span><?php echo $edit_sale['created_at'] ? date('M d, Y H:i', strtotime($edit_sale['created_at'])) : 'N/A'; ?></span>
                        </div>
                    </div>
                </div>

                <div class="modal-section">
                    <h4><i class="fas fa-user"></i> Customer Information</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_id">
                                <i class="fas fa-user"></i> Customer
                            </label>
                            <select name="customer_id" id="customer_id" class="form-input">
                                <option value="">Select Customer</option>
                                <?php
                                $customers_query = "SELECT id, name, phone FROM customers ORDER BY name";
                                $customers_result = mysqli_query($conn, $customers_query);
                                while ($customer = mysqli_fetch_assoc($customers_result)):
                                ?>
                                    <option value="<?php echo $customer['id']; ?>" 
                                        <?php echo (isset($edit_sale['customer_id']) && $edit_sale['customer_id'] == $customer['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($customer['name']); ?> - <?php echo htmlspecialchars($customer['phone']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            <small class="form-help">Select the customer for this sale</small>
                        </div>
                    </div>
                </div>

                <div class="modal-section">
                    <h4><i class="fas fa-shopping-cart"></i> Current Products</h4>
                    <div class="selected-products">
                        <?php if (isset($edit_sale['items']) && !empty($edit_sale['items'])): ?>
                            <div class="modal-list">
                                <?php foreach ($edit_sale['items'] as $item): ?>
                                    <div class="modal-list-item">
                                        <div class="modal-list-info">
                                            <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                            <small>Qty: <?php echo $item['quantity']; ?> × <?php echo formatCurrency($item['unit_price']); ?></small>
                                        </div>
                                        <div class="modal-list-details">
                                            <span><?php echo formatCurrency($item['total_price']); ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-muted">No products found for this sale.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="modal-section">
                    <h4><i class="fas fa-calculator"></i> Sale Summary</h4>
                    <div class="modal-details">
                        <div class="modal-details-row">
                            <strong><i class="fas fa-receipt"></i> Subtotal</strong>
                            <span><?php echo formatCurrency($edit_sale['subtotal'] ?? 0); ?></span>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="discount">
                                    <i class="fas fa-percentage"></i> Discount (%)
                                </label>
                                <input type="number" name="discount" id="discount" step="0.01" min="0" max="100" 
                                       value="<?php echo htmlspecialchars($edit_sale['discount_value'] ?? 0); ?>" 
                                       class="form-input">
                                <small class="form-help">Enter discount percentage (0-100)</small>
                            </div>
                        </div>
                        
                        <div class="modal-details-row total">
                            <strong><i class="fas fa-dollar-sign"></i> Total Amount</strong>
                            <span><?php echo formatCurrency($edit_sale['total_amount'] ?? 0); ?></span>
                        </div>
                    </div>
                </div>

                <div class="modal-section">
                    <h4><i class="fas fa-credit-card"></i> Payment Information</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="payment_method">
                                <i class="fas fa-credit-card"></i> Payment Method
                            </label>
                            <select name="payment_method" id="payment_method" class="form-input" required>
                                <option value="cash" <?php echo (isset($edit_sale['payment_method']) && $edit_sale['payment_method'] === 'cash') ? 'selected' : ''; ?>>Cash</option>
                                <option value="card" <?php echo (isset($edit_sale['payment_method']) && $edit_sale['payment_method'] === 'card') ? 'selected' : ''; ?>>Card</option>
                                <option value="transfer" <?php echo (isset($edit_sale['payment_method']) && $edit_sale['payment_method'] === 'transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                            </select>
                            <small class="form-help">Select the payment method used</small>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="notes">
                                <i class="fas fa-sticky-note"></i> Notes
                            </label>
                            <textarea name="notes" id="notes" rows="3" class="form-textarea" 
                                      placeholder="Additional notes about the sale..."><?php echo htmlspecialchars($edit_sale['notes'] ?? ''); ?></textarea>
                            <small class="form-help">Enter any additional notes or comments</small>
                        </div>
                    </div>
                </div>

                <div class="modal-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Sale
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="closeEditSaleModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

<script>
$(document).ready(function() {
    // Show modals based on URL parameters
    const urlParams = new URLSearchParams(window.location.search);
    
    if (urlParams.get('edit')) {
        showEditModal();
    }
    
    if (urlParams.get('edit_sale')) {
        $('#editSaleModal').addClass('active');
        $('body').css('overflow', 'hidden');
    }
    
    if (urlParams.get('view_sale')) {
        openSaleDetails(urlParams.get('view_sale'));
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

// Function to open sale details modal
function openSaleDetails(saleId) {
    // Show loading state
    $('#saleDetailsContent').html('<div class="loading-spinner"><i class="fas fa-spinner fa-spin"></i> Loading sale details...</div>');
    $('#saleDetailsModal').addClass('active');
    $('body').css('overflow', 'hidden');
    
    // Fetch sale details via AJAX
    $.ajax({
        url: 'get_sale_details.php',
        method: 'GET',
        data: { sale_id: saleId },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                displaySaleDetails(response.sale);
            } else {
                $('#saleDetailsContent').html('<div class="error-message"><i class="fas fa-exclamation-circle"></i> ' + response.message + '</div>');
            }
        },
        error: function() {
            $('#saleDetailsContent').html('<div class="error-message"><i class="fas fa-exclamation-circle"></i> Error loading sale details</div>');
        }
    });
}

// Function to display sale details
function displaySaleDetails(sale) {
    let html = `
        <div class="sale-details-content">
            <div class="sale-header">
                <h3>Invoice: ${sale.sale_number}</h3>
                <p class="sale-date">Date: ${new Date(sale.sale_date).toLocaleString()}</p>
            </div>
            
            <div class="customer-section">
                <h4><i class="fas fa-user"></i> Customer Information</h4>
                <div class="customer-details">
                    <p><strong>Name:</strong> ${sale.customer_name || 'Regular Customer'}</p>
                    <p><strong>Phone:</strong> ${sale.customer_phone || 'N/A'}</p>
                    <p><strong>Email:</strong> ${sale.customer_email || 'N/A'}</p>
                </div>
            </div>
            
            <div class="sale-summary">
                <h4><i class="fas fa-calculator"></i> Sale Summary</h4>
                <div class="summary-row">
                    <span>Subtotal:</span>
                    <span>${parseFloat(sale.subtotal).toFixed(2)} JOD</span>
                </div>
                <div class="summary-row">
                    <span>Discount:</span>
                    <span>${parseFloat(sale.discount_amount || 0).toFixed(2)} JOD</span>
                </div>
                <div class="summary-row">
                    <span>Tax:</span>
                    <span>${parseFloat(sale.tax_amount || 0).toFixed(2)} JOD</span>
                </div>
                <div class="summary-row total">
                    <span><strong>Total Amount:</strong></span>
                    <span><strong>${parseFloat(sale.total_amount).toFixed(2)} JOD</strong></span>
                </div>
            </div>
            
            <div class="items-section">
                <h4><i class="fas fa-boxes"></i> Items</h4>
                <div class="items-list">
    `;
    
    if (sale.items && sale.items.length > 0) {
        sale.items.forEach(item => {
            html += `
                <div class="item-row">
                    <div class="item-info">
                        <strong>${item.product_name}</strong>
                        <small>${item.product_description || ''}</small>
                    </div>
                    <div class="item-details">
                        <span>Qty: ${item.quantity}</span>
                        <span>Price: ${parseFloat(item.unit_price).toFixed(2)} JOD</span>
                        <span>Total: ${parseFloat(item.total_price).toFixed(2)} JOD</span>
                    </div>
                </div>
            `;
        });
    } else {
        html += '<p class="text-muted">No items found for this sale.</p>';
    }
    
    html += `
                </div>
            </div>
            
            <div class="payment-section">
                <h4><i class="fas fa-credit-card"></i> Payment Information</h4>
                <div class="payment-details">
                    <p><strong>Method:</strong> ${sale.payment_method ? sale.payment_method.charAt(0).toUpperCase() + sale.payment_method.slice(1) : 'N/A'}</p>
                    <p><strong>Status:</strong> <span class="status-${sale.payment_status}">${sale.payment_status ? sale.payment_status.charAt(0).toUpperCase() + sale.payment_status.slice(1) : 'N/A'}</span></p>
                    <p><strong>Cashier:</strong> ${sale.cashier_name || 'N/A'}</p>
                </div>
            </div>
        </div>
    `;
    
    $('#saleDetailsContent').html(html);
}

// Function to close sale modal
function closeSaleModal() {
    $('#saleDetailsModal').removeClass('active');
    $('body').css('overflow', 'auto');
}

// Function to show edit modal
function showEditModal() {
    $('#editSaleModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

// Function to close modal
function closeModal() {
    $('.modal-overlay').removeClass('active');
    $('body').css('overflow', 'auto');
    
    // Clear URL parameters
    if (window.history.replaceState) {
        const url = new URL(window.location);
        url.searchParams.delete('edit');
        window.history.replaceState({}, '', url);
    }
}

// Function to close edit sale modal
function closeEditSaleModal() {
    $('#editSaleModal').removeClass('active');
    $('body').css('overflow', 'auto');
    
    // Clear URL parameters
    if (window.history.replaceState) {
        const url = new URL(window.location);
        url.searchParams.delete('edit_sale');
        window.history.replaceState({}, '', url);
    }
}

// Function to print sale details
function printSaleDetails() {
    const printContent = $('#saleDetailsContent').html();
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
            <head>
                <title>Sale Details</title>
                <style>
                    body { font-family: Arial, sans-serif; margin: 20px; }
                    .sale-header { text-align: center; margin-bottom: 20px; }
                    .customer-section, .sale-summary, .items-section, .payment-section { margin-bottom: 20px; }
                    .summary-row { display: flex; justify-content: space-between; margin: 5px 0; }
                    .item-row { border-bottom: 1px solid #eee; padding: 10px 0; }
                    .total { font-weight: bold; font-size: 1.1em; }
                </style>
            </head>
            <body>
                ${printContent}
            </body>
        </html>
    `);
    printWindow.document.close();
    printWindow.print();
}

// Make functions globally available
window.openSaleDetails = openSaleDetails;
window.closeSaleModal = closeSaleModal;
window.showEditModal = showEditModal;
window.closeModal = closeModal;
window.closeEditSaleModal = closeEditSaleModal;
window.printSaleDetails = printSaleDetails;
</script>

<?php include 'footer.php'; ?>
