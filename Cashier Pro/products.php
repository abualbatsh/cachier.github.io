<?php
/**
 * Product Management System
 * 
 * SECURITY FEATURE: Only administrators can add, edit, or delete products.
 * Regular users (cashiers, managers) can only view products.
 * 
 * This ensures data integrity and prevents unauthorized modifications
 * to the product catalog.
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

$message = '';
$message_type = '';

// Show info message for non-admin users
if (!$is_admin) {
    $message = 'You are in view-only mode. Only administrators can modify products.';
    $message_type = 'info';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    // Check if user is admin
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $message = 'Access denied: Only administrators can add products';
        $message_type = 'error';
    } else {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $stock_quantity = intval($_POST['stock_quantity'] ?? 0);
        $category_id = intval($_POST['category_id'] ?? 0);
        
        $errors = [];
        if (empty($name)) {
            $errors[] = 'Product name is required';
        } elseif (strlen($name) < 2) {
            $errors[] = 'Product name must be at least 2 characters long';
        }
        
        if ($price <= 0) {
            $errors[] = 'Price must be greater than zero';
        }
        
        if ($stock_quantity < 0) {
            $errors[] = 'Stock quantity cannot be negative';
        }
        
        if ($category_id <= 0) {
            $category_id = null; // Allow null for uncategorized products
        }
        
        if (empty($errors)) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM products WHERE name = ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "s", $name);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    if (mysqli_num_rows($result) > 0) {
                        $message = 'Product with this name already exists';
                        $message_type = 'warning';
                    } else {
                        $stmt = mysqli_prepare($conn, "
                            INSERT INTO products (name, description, price, stock_quantity, category_id, created_at) 
                            VALUES (?, ?, ?, ?, ?, NOW())
                        ");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "ssdis", $name, $description, $price, $stock_quantity, $category_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Product added successfully';
                                $message_type = 'success';
                                $_POST = array();
                            } else {
                                $message = 'Error adding product: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error adding product: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error adding product: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error adding product: Database connection failed';
                $message_type = 'error';
            }
        } else {
            $message = implode(', ', $errors);
            $message_type = 'error';
        }
    }
}

// Handle product deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $message = 'Access denied: Only administrators can delete products';
        $message_type = 'error';
    } else {
        $product_id = intval($_POST['product_id'] ?? 0);
        
        if ($product_id > 0) {
            $stmt = mysqli_prepare($conn, "SELECT name FROM products WHERE id = ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "i", $product_id);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    $product = mysqli_fetch_assoc($result);
                    
                    if (!$product) {
                        $message = 'Product not found';
                        $message_type = 'error';
                    } else {
                        $stmt = mysqli_prepare($conn, "DELETE FROM products WHERE id = ?");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "i", $product_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Product "' . htmlspecialchars($product['name']) . '" deleted successfully';
                                $message_type = 'success';
                            } else {
                                $message = 'Error deleting product: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error deleting product: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error deleting product: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error deleting product: Database connection failed';
                $message_type = 'error';
            }
        }
    }
}

// Handle product editing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        $message = 'Access denied: Only administrators can edit products';
        $message_type = 'error';
    } else {
        $product_id = intval($_POST['product_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $stock_quantity = intval($_POST['stock_quantity'] ?? 0);
        $category_id = intval($_POST['category_id'] ?? 0);
        
        $errors = [];
        if (empty($name)) {
            $errors[] = 'Product name is required';
        } elseif (strlen($name) < 2) {
            $errors[] = 'Product name must be at least 2 characters long';
        }
        
        if ($price <= 0) {
            $errors[] = 'Price must be greater than zero';
        }
        
        if ($stock_quantity < 0) {
            $errors[] = 'Stock quantity cannot be negative';
        }
        
        if ($category_id <= 0) {
            $category_id = null; // Allow null for uncategorized products
        }
        
        if (empty($errors)) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM products WHERE name = ? AND id != ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "si", $name, $product_id);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    if (mysqli_num_rows($result) > 0) {
                        $message = 'Product with this name already exists';
                        $message_type = 'warning';
                    } else {
                        $stmt = mysqli_prepare($conn, "
                            UPDATE products 
                            SET name = ?, description = ?, price = ?, stock_quantity = ?, category_id = ?, updated_at = NOW()
                            WHERE id = ?
                        ");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "ssdisi", $name, $description, $price, $stock_quantity, $category_id, $product_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Product updated successfully';
                                $message_type = 'success';
                            } else {
                                $message = 'Error updating product: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error updating product: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error updating product: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error updating product: Database connection failed';
                $message_type = 'error';
            }
        } else {
            $message = implode(', ', $errors);
            $message_type = 'error';
        }
    }
}

// Handle product details view
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['view']) && !empty($_GET['view'])) {
    $product_id = intval($_GET['view']);
    if ($product_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT p.id, p.name, p.description, p.price, p.stock_quantity, p.category_id, 
                   p.created_at, p.updated_at, c.name as category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $product_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $view_product = mysqli_fetch_assoc($result);
                    // Format dates
                    if ($view_product['created_at']) {
                        $view_product['created_at'] = date('M d, Y H:i', strtotime($view_product['created_at']));
                    }
                    if ($view_product['updated_at']) {
                        $view_product['updated_at'] = date('M d, Y H:i', strtotime($view_product['updated_at']));
                    }
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Handle product edit form load
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit']) && !empty($_GET['edit'])) {
    $product_id = intval($_GET['edit']);
    if ($product_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT id, name, description, price, stock_quantity, category_id
            FROM products 
            WHERE id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $product_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $edit_product = mysqli_fetch_assoc($result);
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Fetch all products for display
$products = [];
$search = trim($_GET['search'] ?? '');

$query = "
    SELECT p.id, p.name, p.description, p.price, p.stock_quantity, p.category_id, 
           p.created_at, c.name as category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
";
$params = [];
$types = "";

if (!empty($search)) {
    $query .= " WHERE p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ?";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param];
    $types = "sss";
}

$query .= " ORDER BY p.name ASC";

$stmt = mysqli_prepare($conn, $query);
if ($stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $products[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
}

// Fetch categories for forms
$categories = [];
$cat_stmt = mysqli_query($conn, "SELECT id, name FROM categories ORDER BY name");
if ($cat_stmt) {
    while ($cat = mysqli_fetch_assoc($cat_stmt)) {
        $categories[] = $cat;
    }
    mysqli_free_result($cat_stmt);
}

$page_title = "Product Management - Point of Sale System";
include 'header.php';
?>

<div class="main-content">
    <!-- View-Only Mode Message -->
    <?php if (!$is_admin): ?>
        <div class="view-only-message">
            <div class="message-icon">
                <i class="fas fa-info-circle"></i>
            </div>
            <div class="message-content">
                <div class="message-title">View-Only Mode</div>
                <div class="message-text">You are in view-only mode. Only administrators can modify products.</div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="page-header">
        <div class="page-header-content">
            <div class="page-header-left">
                <h1>Product Management</h1>
                <p>Add, edit, and delete products</p>
            </div>
            <div class="page-header-right">
                <?php if ($is_admin): ?>
                <button class="btn btn-primary" onclick="document.getElementById('addProductBtn').click()">
                    <i class="fas fa-plus"></i>
                    Add New Product
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Messages -->
    <?php if ($message && $is_admin): ?>
        <div class="message <?php echo $message_type; ?>">
            <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'error' ? 'exclamation-circle' : 'info-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- Search and Filter Bar -->
    <div class="search-filter-bar">
        <form method="GET" class="search-form">
            <div class="search-input-group">
                <input type="text" name="search" placeholder="Search by product name, description, or category..." value="<?php echo htmlspecialchars($search); ?>" class="search-input">
            </div>
            <button type="submit" class="search-btn">
                <i class="fas fa-search"></i>
            </button>
        </form>
    </div>

    <!-- Products Table -->
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>Description</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Category</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="7" class="no-data">
                            <div class="no-data-content">
                                <i class="fas fa-box"></i>
                                <p>No products found</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($product['name']); ?></td>
                            <td><?php echo htmlspecialchars($product['description'] ?: '-'); ?></td>
                            <td><?php echo formatCurrency($product['price']); ?></td>
                            <td>
                                <span class="stock <?php 
                                    if ($product['stock_quantity'] <= 0) {
                                        echo 'out-of-stock';
                                    } elseif ($product['stock_quantity'] <= 5) {
                                        echo 'critical';
                                    } elseif ($product['stock_quantity'] <= 10) {
                                        echo 'low-stock';
                                    } else {
                                        echo 'normal';
                                    }
                                ?>">
                                    <?php echo $product['stock_quantity']; ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($product['category_name'] ?: 'No Category'); ?></td>
                            <td><?php echo date('M d, Y', strtotime($product['created_at'])); ?></td>
                            <td class="actions">
                                <a href="?view=<?php echo $product['id']; ?>" class="btn btn-info btn-sm" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($is_admin): ?>
                                <a href="?edit=<?php echo $product['id']; ?>" class="btn btn-warning btn-sm" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this product?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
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

    <!-- Add Product Modal -->
    <div class="modal-overlay" id="addProductModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-plus"></i>
                    Add New Product
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <div class="modal-body">
                <form method="POST" action="products.php">
                <input type="hidden" name="action" value="add">
                
                    <div class="form-group">
                        <label class="form-label">Product Name</label>
                        <input type="text" id="name" name="name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Description</label>
                        <textarea id="description" name="description" maxlength="500" class="form-textarea" rows="4" 
                                  placeholder="Enter product description..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Price</label>
                            <div class="input-with-icon">
                                <span class="currency-symbol">$</span>
                                <input type="number" id="price" name="price" required min="0" step="0.01" 
                                       value="<?php echo htmlspecialchars($_POST['price'] ?? ''); ?>" class="form-input-large">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Stock Quantity</label>
                            <input type="number" id="stock_quantity" name="stock_quantity" required min="0" 
                                   value="<?php echo htmlspecialchars($_POST['stock_quantity'] ?? ''); ?>" class="form-input-large">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Category</label>
                        <select id="category_id" name="category_id" class="form-select">
                            <option value="">No Category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo $category['id']; ?>" <?php echo (isset($_POST['category_id']) && $_POST['category_id'] == $category['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add Product
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <?php if (isset($edit_product)): ?>
    <div id="editProductModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-edit"></i> Edit Product</h3>
                <button type="button" class="modal-close" onclick="closeModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form method="POST" class="modal-form">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="product_id" value="<?php echo $edit_product['id']; ?>">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_name">
                            <i class="fas fa-tag"></i> Product Name *
                        </label>
                        <input type="text" id="edit_name" name="name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($edit_product['name']); ?>" class="form-input">
                        <small class="form-help">Enter a descriptive name for the product</small>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_description">
                            <i class="fas fa-align-left"></i> Description
                        </label>
                        <textarea id="edit_description" name="description" maxlength="500" class="form-textarea" rows="4" 
                                  placeholder="Enter product description..."><?php echo htmlspecialchars($edit_product['description']); ?></textarea>
                        <small class="form-help">Describe the product features and details (optional)</small>
                    </div>
                </div>
                
                <div class="form-row form-row-2">
                    <div class="form-group">
                        <label for="edit_price">
                            <i class="fas fa-dollar-sign"></i> Price *
                        </label>
                        <div class="input-with-icon">
                            <span class="currency-symbol">$</span>
                            <input type="number" id="edit_price" name="price" required min="0" step="0.01" 
                                   value="<?php echo htmlspecialchars($edit_product['price']); ?>" class="form-input">
                        </div>
                        <small class="form-help">Set the product price</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_stock_quantity">
                            <i class="fas fa-boxes"></i> Stock Quantity *
                        </label>
                        <input type="number" id="edit_stock_quantity" name="stock_quantity" required min="0" 
                               value="<?php echo htmlspecialchars($edit_product['stock_quantity']); ?>" class="form-input">
                        <small class="form-help">Available units in stock</small>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_category_id">
                            <i class="fas fa-folder"></i> Category
                        </label>
                        <select id="edit_category_id" name="category_id" class="form-select">
                            <option value="">No Category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo $category['id']; ?>" <?php echo $edit_product['category_id'] == $category['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-help">Select a category to organize the product</small>
                    </div>
                </div>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Product
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- View Product Details Modal -->
    <?php if (isset($view_product)): ?>
    <div id="viewProductModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-tag"></i> Product Details</h3>
                <button type="button" class="modal-close" onclick="closeModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="modal-details">
                    <div class="modal-details-row">
                        <strong><i class="fas fa-tag"></i> Name</strong>
                        <span><?php echo htmlspecialchars($view_product['name']); ?></span>
                    </div>
                    <div class="modal-details-row">
                        <strong><i class="fas fa-align-left"></i> Description</strong>
                        <span><?php echo htmlspecialchars($view_product['description'] ?: 'No description'); ?></span>
                    </div>
                    <div class="modal-details-row">
                        <strong><i class="fas fa-dollar-sign"></i> Price</strong>
                        <span><?php echo formatCurrency($view_product['price']); ?></span>
                    </div>
                    <div class="modal-details-row">
                        <strong><i class="fas fa-boxes"></i> Stock</strong>
                        <span class="stock <?php 
                            if ($view_product['stock_quantity'] <= 0) {
                                echo 'out-of-stock';
                            } elseif ($view_product['stock_quantity'] <= 5) {
                                echo 'critical';
                            } elseif ($view_product['stock_quantity'] <= 10) {
                                echo 'low-stock';
                            } else {
                                echo 'normal';
                            }
                        ?>">
                            <?php echo htmlspecialchars($view_product['stock_quantity']); ?>
                        </span>
                    </div>
                    <div class="modal-details-row">
                        <strong><i class="fas fa-folder"></i> Category</strong>
                        <span><?php echo htmlspecialchars($view_product['category_name'] ?: 'No Category'); ?></span>
                    </div>
                    <div class="modal-details-row">
                        <strong><i class="fas fa-calendar-plus"></i> Created Date</strong>
                        <span><?php echo htmlspecialchars($view_product['created_at']); ?></span>
                    </div>
                    <?php if ($view_product['updated_at']): ?>
                    <div class="modal-details-row">
                        <strong><i class="fas fa-calendar-check"></i> Last Updated</strong>
                        <span><?php echo htmlspecialchars($view_product['updated_at']); ?></span>
                    </div>
                    <?php endif; ?>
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
<button id="addProductBtn" style="display: none;" onclick="showAddModal()"></button>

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
    $('#addProductModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showEditModal() {
    $('#editProductModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showViewModal() {
    $('#viewProductModal').addClass('active');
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
