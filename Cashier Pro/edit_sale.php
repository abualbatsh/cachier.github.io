<?php
/**
 * Edit Sale Management
 * 
 * SECURITY FEATURE: Only administrators can edit sales.
 * Regular users (cashiers, managers) cannot access this page.
 * 
 * This ensures data integrity and prevents unauthorized modifications
 * to sales records.
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// Debug: Log session data
error_log('Session data: ' . print_r($_SESSION, true));

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    error_log('User not logged in, redirecting to index.php');
    header('Location: index.php');
    exit;
}

// Check if user is admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    error_log('User not admin, role: ' . ($_SESSION['role'] ?? 'undefined'));
    header('Location: sales.php');
    exit;
}

error_log('User authenticated as admin');

require_once 'config/connection.php';

// Debug: Check database connection
if (!$conn) {
    error_log('Database connection failed');
    die('Database connection failed');
} else {
    error_log('Database connection successful');
}

// Check if sales table exists
$table_exists = mysqli_query($conn, "SHOW TABLES LIKE 'sales'");
if (!$table_exists || mysqli_num_rows($table_exists) == 0) {
    error_log('Sales table does not exist');
    die('Sales table does not exist');
} else {
    error_log('Sales table exists');
}

// Debug: Check sales table structure
$table_check = mysqli_query($conn, "DESCRIBE sales");
if ($table_check) {
    $columns = mysqli_fetch_all($table_check, MYSQLI_ASSOC);
    error_log('Sales table columns: ' . print_r($columns, true));
    
    // Check if required columns exist
    $required_columns = ['id', 'invoice_number', 'customer_id', 'payment_method', 'notes', 'created_at'];
    $existing_columns = array_column($columns, 'Field');
    
    foreach ($required_columns as $col) {
        if (!in_array($col, $existing_columns)) {
            error_log('Missing required column: ' . $col);
        }
    }
} else {
    error_log('Failed to get sales table structure: ' . mysqli_error($conn));
}

// Currency formatting functions (inline)
function formatCurrency($amount, $currency = 'JOD') {
    if ($amount === null || $amount === '') {
        return '0.00 jod';
    }
    return number_format(floatval($amount), 2) . ' jod';
}

$message = '';
$message_type = '';
$sale = null;
$sale_items = [];
$products = [];
$customers = [];

// Initialize default values for sale
$default_sale = [
    'sale_number' => '',
    'discount_value' => 0,
    'discount_amount' => 0,
    'subtotal' => 0,
    'total_amount' => 0,
    'payment_method' => 'cash',
    'customer_id' => null,
    'notes' => '',
    'customer_name' => '',
    'customer_phone' => '',
    'sale_date' => date('Y-m-d H:i:s')
];

$sale_id = intval($_GET['id'] ?? 0);

// Debug: Log sale ID
error_log('Sale ID from GET parameter: ' . $sale_id);
error_log('Raw GET parameter: ' . ($_GET['id'] ?? 'undefined'));

if ($sale_id <= 0) {
    error_log('Invalid sale ID, redirecting to sales.php');
    header('Location: sales.php');
    exit;
}

error_log('Valid sale ID: ' . $sale_id);

// Fetch sale details
$query = "
    SELECT s.*, c.name as customer_name, c.phone as customer_phone
    FROM sales s
    LEFT JOIN customers c ON s.customer_id = c.id
    WHERE s.id = ?
";
error_log('Sale query: ' . $query);

$stmt = mysqli_prepare($conn, $query);

if (!$stmt) {
    error_log('Failed to prepare sale query: ' . mysqli_error($conn));
    header('Location: sales.php');
    exit;
}

if ($stmt) {
    error_log('Sale query prepared successfully');
    mysqli_stmt_bind_param($stmt, "i", $sale_id);
    error_log('Sale query parameter bound: ' . $sale_id);
    
    if (mysqli_stmt_execute($stmt)) {
        error_log('Sale query executed successfully');
        $result = mysqli_stmt_get_result($stmt);
        
        if (!$result) {
            error_log('Failed to get result set: ' . mysqli_error($conn));
            header('Location: sales.php');
            exit;
        }
        
        $sale = mysqli_fetch_assoc($result);
        
        if (!$sale) {
            error_log('No sale found with ID: ' . $sale_id);
            header('Location: sales.php');
            exit;
        }
        
        // Debug: Log raw sale data
        error_log('Raw sale data: ' . print_r($sale, true));
        error_log('Raw sale data keys: ' . implode(', ', array_keys($sale)));
        
        // Ensure all required fields are present
        $sale = array_merge($default_sale, $sale);
        
        // Debug: Log merged sale data
        error_log('Merged sale data: ' . print_r($sale, true));
        error_log('Merged sale data keys: ' . implode(', ', array_keys($sale)));
        
        // Fetch sale items
        $stmt = mysqli_prepare($conn, "
            SELECT si.*, p.name as product_name
            FROM sale_items si
            JOIN products p ON si.product_id = p.id
            WHERE si.sale_id = ?
            ORDER BY si.id
        ");
        
        if ($stmt) {
            error_log('Sale items query prepared successfully');
            mysqli_stmt_bind_param($stmt, "i", $sale_id);
            error_log('Sale items query parameter bound: ' . $sale_id);
            
            if (mysqli_stmt_execute($stmt)) {
                error_log('Sale items query executed successfully');
                $result = mysqli_stmt_get_result($stmt);
                $sale_items = mysqli_fetch_all($result, MYSQLI_ASSOC);
                error_log('Sale items fetched: ' . count($sale_items));
                error_log('Sale items data: ' . print_r($sale_items, true));
            } else {
                error_log('Sale items query execution failed: ' . mysqli_stmt_error($stmt));
            }
        } else {
            error_log('Sale items query preparation failed: ' . mysqli_error($conn));
        }
    }
}

// Fetch available products and customers
$stmt = mysqli_query($conn, "SELECT id, name, price, stock_quantity FROM products ORDER BY name");
if ($stmt) {
    $products = mysqli_fetch_all($stmt, MYSQLI_ASSOC);
}

$stmt = mysqli_query($conn, "SELECT id, name, phone FROM customers ORDER BY name");
if ($stmt) {
    $customers = mysqli_fetch_all($stmt, MYSQLI_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_sale') {
    $customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $notes = trim($_POST['notes'] ?? '');
    $items = $_POST['items'] ?? [];
    
    if (empty($items)) {
        $message = 'Please add at least one product';
        $message_type = 'error';
    } else {
        mysqli_begin_transaction($conn);
        
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += floatval($item['quantity']) * floatval($item['price']);
        }
        $discount = floatval($_POST['discount'] ?? 0);
        $total_amount = $subtotal - $discount;
        
        // Update sale record
        $stmt = mysqli_prepare($conn, "
            UPDATE sales 
            SET subtotal = ?, discount_value = ?, discount_amount = ?, total_amount = ?, payment_method = ?, 
                customer_id = ?, notes = ?, updated_at = NOW()
            WHERE id = ?
        ");
        
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ddddsssi", $subtotal, $discount, $discount, $total_amount, $payment_method, $customer_id, $notes, $sale_id);
            if (mysqli_stmt_execute($stmt)) {
                // Delete existing sale items
                $stmt = mysqli_prepare($conn, "DELETE FROM sale_items WHERE sale_id = ?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "i", $sale_id);
                    if (mysqli_stmt_execute($stmt)) {
                        // Restore original stock quantities
                        $stmt = mysqli_prepare($conn, "
                            UPDATE products p
                            JOIN sale_items si ON p.id = si.product_id
                            SET p.stock_quantity = p.stock_quantity + si.quantity
                            WHERE si.sale_id = ?
                        ");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "i", $sale_id);
                            mysqli_stmt_execute($stmt);
                        }
                        
                        // Insert new sale items and update stock
                        $itemsInserted = true;
                        foreach ($items as $item) {
                            $product_id = intval($item['product_id']);
                            $quantity = intval($item['quantity']);
                            $price = floatval($item['price']);
                            $total_price = $quantity * $price;
                            
                            $stmt = mysqli_prepare($conn, "
                                INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, total_price) 
                                VALUES (?, ?, ?, ?, ?)
                            ");
                            if ($stmt) {
                                mysqli_stmt_bind_param($stmt, "iiddd", $sale_id, $product_id, $quantity, $price, $total_price);
                                if (!mysqli_stmt_execute($stmt)) {
                                    $itemsInserted = false;
                                    break;
                                }
                            } else {
                                $itemsInserted = false;
                                break;
                            }
                            
                            $stmt = mysqli_prepare($conn, "
                                UPDATE products 
                                SET stock_quantity = stock_quantity - ? 
                                WHERE id = ?
                            ");
                            if ($stmt) {
                                mysqli_stmt_bind_param($stmt, "ii", $quantity, $product_id);
                                if (!mysqli_stmt_execute($stmt)) {
                                    $itemsInserted = false;
                                    break;
                                }
                            } else {
                                $itemsInserted = false;
                                break;
                            }
                        }
                        
                        if ($itemsInserted) {
                            if (mysqli_commit($conn)) {
                                $message = 'Sale updated successfully!';
                                $message_type = 'success';
                                
                                // Refresh sale data
                                header('Location: edit_sale.php?id=' . $sale_id);
                                exit;
                            } else {
                                mysqli_rollback($conn);
                                $message = 'Error updating sale: Failed to commit transaction';
                                $message_type = 'error';
                            }
                        } else {
                            mysqli_rollback($conn);
                            $message = 'Error updating sale: Failed to insert sale items or update stock';
                            $message_type = 'error';
                        }
                    } else {
                        mysqli_rollback($conn);
                        $message = 'Error updating sale: Failed to delete existing items';
                        $message_type = 'error';
                    }
                } else {
                    mysqli_rollback($conn);
                    $message = 'Error updating sale: Failed to prepare delete statement';
                    $message_type = 'error';
                }
            } else {
                mysqli_rollback($conn);
                $message = 'Error updating sale: Failed to update sale record';
                $message_type = 'error';
            }
        } else {
            mysqli_rollback($conn);
            $message = 'Error updating sale: Failed to prepare update statement';
            $message_type = 'error';
        }
    }
}

$page_title = "Edit Sale - Point of Sale System";
include 'header.php';
?>

    <div class="main-content">
        <div class="page-header">
            <h1><i class="fas fa-edit"></i> Edit Sale</h1>
            <div class="header-actions">
                <a href="sales.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Sales
                </a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <div class="message-content">
                    <div class="message-text">
                        <?php if ($message_type === 'success'): ?>
                            <i class="fas fa-check-circle"></i>
                        <?php elseif ($message_type === 'error'): ?>
                            <i class="fas fa-exclamation-circle"></i>
                        <?php elseif ($message_type === 'warning'): ?>
                            <i class="fas fa-exclamation-triangle"></i>
                        <?php endif; ?>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="sale-edit-container">
            <form id="editSaleForm" method="POST" action="">
                <input type="hidden" name="action" value="update_sale">
                
                <div class="form-section">
                    <h3><i class="fas fa-receipt"></i> Sale Information</h3>
                    <div class="sale-info">
                        <div class="info-row">
                            <span class="info-label">Sale Number:</span>
                            <span class="info-value"><?php echo htmlspecialchars($sale['sale_number'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Sale Date:</span>
                            <span class="info-value"><?php echo $sale['sale_date'] ? date('M d, Y H:i', strtotime($sale['sale_date'])) : 'N/A'; ?></span>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h3><i class="fas fa-user"></i> Customer Information</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_id">Customer</label>
                            <select name="customer_id" id="customer_id">
                                <option value="">Select Customer</option>
                                <?php foreach ($customers as $customer): ?>
                                                                    <option value="<?php echo $customer['id']; ?>" 
                                        <?php echo (isset($sale['customer_id']) && $sale['customer_id'] == $customer['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($customer['name']); ?> - <?php echo htmlspecialchars($customer['phone']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="payment_method">Payment Method</label>
                            <select name="payment_method" id="payment_method" required>
                                <option value="cash" <?php echo (isset($sale['payment_method']) && $sale['payment_method'] === 'cash') ? 'selected' : ''; ?>>Cash</option>
                                <option value="card" <?php echo (isset($sale['payment_method']) && $sale['payment_method'] === 'card') ? 'selected' : ''; ?>>Card</option>
                                <option value="transfer" <?php echo (isset($sale['payment_method']) && $sale['payment_method'] === 'transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">Notes</label>
                        <textarea name="notes" id="notes" rows="2" placeholder="Additional notes about the sale..."><?php echo htmlspecialchars($sale['notes'] ?? ''); ?></textarea>
                    </div>
                </div>

                <div class="form-section">
                    <h3><i class="fas fa-shopping-cart"></i> Products</h3>
                    
                    <div class="product-selection">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="product_select">Select Product</label>
                                <select id="product_select">
                                    <option value="">Choose a product...</option>
                                    <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>" 
                                                data-price="<?php echo $product['price']; ?>"
                                                data-stock="<?php echo $product['stock_quantity']; ?>">
                                            <?php echo htmlspecialchars($product['name']); ?> 
                                            (Stock: <?php echo $product['stock_quantity']; ?>) - 
                                            <?php echo formatCurrency($product['price']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="quantity">Quantity</label>
                                <input type="number" id="quantity" min="1" value="1">
                            </div>
                            
                            <div class="form-group">
                                <label for="unit_price">Unit Price</label>
                                <input type="number" id="unit_price" step="0.01" min="0.01" readonly>
                            </div>
                            
                            <div class="form-group">
                                <button type="button" id="addProductBtn" class="btn btn-success">
                                    <i class="fas fa-plus"></i> Add
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="selected-products">
                        <h4>Current Products</h4>
                        <div id="productsList" class="products-list">
                            <!-- Products will be loaded here -->
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h3><i class="fas fa-calculator"></i> Sale Summary</h3>
                    
                    <div class="sale-summary">
                        <div class="summary-row">
                            <span class="summary-label">Subtotal:</span>
                            <span class="summary-value" id="subtotal">0.00 JOD</span>
                        </div>
                        
                        <div class="summary-row">
                            <label for="discount">Discount:</label>
                            <?php 
                            $discount_value = isset($sale['discount_value']) ? $sale['discount_value'] : 0;
                            $discount_value = is_numeric($discount_value) ? $discount_value : 0;
                            ?>
                            <input type="number" name="discount" id="discount" step="0.01" min="0" 
                                   value="<?php echo htmlspecialchars($discount_value, ENT_QUOTES, 'UTF-8'); ?>" 
                                   data-debug="discount-input">
                        </div>
                        
                        <div class="summary-row total-row">
                            <span class="summary-label">Total Amount:</span>
                            <span class="summary-value" id="totalAmount">0.00 JOD</span>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" id="updateSaleBtn">
                        <i class="fas fa-save"></i> Update Sale
                    </button>
                    <button type="button" class="btn btn-secondary" id="resetFormBtn">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </form>
        </div>
    </div>

<?php include 'footer.php'; ?>

<!-- jQuery Library -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script>
console.log('Script section loaded');

// Global error handler
$(window).on('error', function(e) {
    console.error('Global error:', e.error);
    console.error('Error message:', e.message);
    console.error('Error filename:', e.filename);
    console.error('Error line number:', e.lineno);
});

let selectedProducts = [];
let productCounter = 0;

// Load existing sale items
$(document).ready(function() {
    try {
        <?php foreach ($sale_items as $item): ?>
        const product = {
            id: productCounter++,
            product_id: <?php echo $item['product_id']; ?>,
            name: '<?php echo addslashes($item['product_name']); ?>',
            quantity: <?php echo $item['quantity']; ?>,
            price: <?php echo $item['unit_price']; ?>,
            total: <?php echo $item['total_price']; ?>
        };
        selectedProducts.push(product);
        addProductToList(product);
        <?php endforeach; ?>
        
        updateSummary();
        
        // Verify discount input is properly bound
        const $discountInput = $('#discount');
        if ($discountInput.length) {
            console.log('Discount input found during initialization');
            console.log('Discount input attributes:', $discountInput[0].attributes);
            console.log('Discount input value:', $discountInput.val());
            
            $discountInput.on('change', function() {
                console.log('Discount input change event triggered');
                calculateTotal();
            });
            
            // Also add input event for real-time updates
            $discountInput.on('input', function() {
                console.log('Discount input input event triggered, value:', $(this).val());
            });
        } else {
            console.error('Discount input not found during initialization');
            
            // Try to find it by other means
            const $allInputs = $('input');
            console.log('All inputs found:', $allInputs);
            
            const $discountInputs = $('[data-debug="discount-input"]');
            console.log('Discount inputs by data attribute:', $discountInputs);
        }
    } catch (error) {
        console.error('Error loading sale items:', error);
    }
});

// Initialize product selection
$('#product_select').on('change', function() {
    const $selectedOption = $(this).find('option:selected');
    const price = $selectedOption.data('price');
    const stock = $selectedOption.data('stock');
    
    $('#unit_price').val(price || '');
    $('#quantity').attr('max', stock || 1);
    
    if (stock <= 0) {
        alert('This product is out of stock!');
        $(this).val('');
        $('#unit_price').val('');
        $('#quantity').val(1);
    }
});

// Add product to list
$('#addProductBtn').on('click', function() {
    const $productSelect = $('#product_select');
    const quantity = $('#quantity').val();
    const unitPrice = $('#unit_price').val();
    
    if (!$productSelect.val() || !quantity || !unitPrice) {
        alert('Please select a product and enter quantity and price');
        return;
    }
    
    const $selectedOption = $productSelect.find('option:selected');
    const productName = $selectedOption.text();
    const productId = $productSelect.val();
    const stock = parseInt($selectedOption.data('stock'));
    
    if (parseInt(quantity) > stock) {
        alert('Quantity cannot exceed available stock!');
        return;
    }
    
    // Check if product already added
    const existingProduct = selectedProducts.find(p => p.product_id === productId);
    if (existingProduct) {
        alert('This product is already in the list!');
        return;
    }
    
    const product = {
        id: productCounter++,
        product_id: productId,
        name: productName,
        quantity: parseInt(quantity),
        price: parseFloat(unitPrice),
        total: parseInt(quantity) * parseFloat(unitPrice)
    };
    
    selectedProducts.push(product);
    addProductToList(product);
    updateSummary();
    
    // Reset selection
    $productSelect.val('');
    $('#quantity').val(1);
    $('#unit_price').val('');
});

function addProductToList(product) {
    const $productsList = $('#productsList');
    
    const $productDiv = $('<div>', {
        class: 'product-item'
    }).html(`
        <div class="product-info">
            <span class="product-name">${product.name}</span>
            <span class="product-details">
                Qty: ${product.quantity} × ${product.price.toFixed(2)} JOD
            </span>
        </div>
        <div class="product-total">
            ${product.total.toFixed(2)} JOD
        </div>
        <button type="button" class="btn btn-sm btn-danger remove-product" 
                data-product-id="${product.id}">
            <i class="fas fa-trash"></i>
        </button>
        
        <input type="hidden" name="items[${product.id}][product_id]" value="${product.product_id}">
        <input type="hidden" name="items[${product.id}][quantity]" value="${product.quantity}">
        <input type="hidden" name="items[${product.id}][price]" value="${product.price}">
    `);
    
    $productsList.append($productDiv);
    $productDiv.hide().fadeIn(300);
}

function removeProduct(productId) {
    selectedProducts = selectedProducts.filter(p => p.id !== productId);
    updateProductsList();
    updateSummary();
}

// Event delegation for remove product buttons
$(document).on('click', '.remove-product', function() {
    const productId = parseInt($(this).data('product-id'));
    $(this).closest('.product-item').fadeOut(300, function() {
        removeProduct(productId);
    });
});

function updateProductsList() {
    $('#productsList').empty();
    
    selectedProducts.forEach(product => {
        addProductToList(product);
    });
}

function updateSummary() {
    try {
        console.log('updateSummary function called');
        console.log('Selected products:', selectedProducts);
        
        const subtotal = selectedProducts.reduce((sum, product) => sum + product.total, 0);
        console.log('Subtotal calculated:', subtotal);
        
        const $discountInput = $('#discount');
        if (!$discountInput.length) {
            console.error('Discount input not found in updateSummary');
            return;
        }
        
        const discount = parseFloat($discountInput.val()) || 0;
        console.log('Discount value:', discount);
        
        const total = subtotal - discount;
        console.log('Total calculated:', total);
        
        const $subtotalElement = $('#subtotal');
        const $totalAmountElement = $('#totalAmount');
        
        if ($subtotalElement.length) {
            $subtotalElement.text(subtotal.toFixed(2) + ' JOD');
            console.log('Subtotal updated');
        } else {
            console.error('Subtotal element not found');
        }
        
        if ($totalAmountElement.length) {
            $totalAmountElement.text(total.toFixed(2) + ' JOD');
            console.log('Total amount updated');
        } else {
            console.error('Total amount element not found');
        }
    } catch (error) {
        console.error('Error in updateSummary:', error);
    }
}

function calculateTotal() {
    try {
        console.log('calculateTotal function called');
        const $discountInput = $('#discount');
        if ($discountInput.length) {
            console.log('Discount input found, value:', $discountInput.val());
        } else {
            console.error('Discount input not found');
        }
        updateSummary();
    } catch (error) {
        console.error('Error in calculateTotal:', error);
    }
}

// Verify function is defined
console.log('calculateTotal function defined:', typeof calculateTotal);

// Additional jQuery enhancements
$(document).ready(function() {
    // Add smooth animations
    $('.product-item').hide().fadeIn(300);
    
    // Add loading states
    $('button[type="submit"]').on('click', function() {
        $(this).addClass('loading');
    });
    
    // Add form validation feedback
    $('input, select, textarea').on('blur', function() {
        if ($(this).val() === '') {
            $(this).addClass('error');
        } else {
            $(this).removeClass('error');
        }
    });
    
    // Add keyboard shortcuts
$(document).on('keydown', function(e) {
    if (e.ctrlKey && e.key === 's') {
        e.preventDefault();
        $('#editSaleForm').submit();
    }
    if (e.key === 'Escape') {
        $('#resetFormBtn').click();
    }
});
    
    // Add confirmation for form reset
$('#resetFormBtn').on('click', function() {
    if (confirm('Are you sure you want to reset the form? All changes will be lost.')) {
        resetForm();
    }
});

// Add auto-save functionality
let autoSaveTimer;
$('input, select, textarea').on('change', function() {
    clearTimeout(autoSaveTimer);
    autoSaveTimer = setTimeout(function() {
        console.log('Auto-save triggered');
        // Here you can implement auto-save functionality
    }, 2000);
});
});

function resetForm() {
    location.reload();
}

// Form validation
$('#editSaleForm').on('submit', function(e) {
    try {
        console.log('Form submission started');
        
        if (selectedProducts.length === 0) {
            e.preventDefault();
            alert('Please add at least one product to the sale');
            return;
        }
        
        // Update hidden inputs with current product data
        selectedProducts.forEach((product, index) => {
            const $productIdInput = $(`input[name="items[${product.id}][product_id]"]`);
            const $quantityInput = $(`input[name="items[${product.id}][quantity]"]`);
            const $priceInput = $(`input[name="items[${product.id}][price]"]`);
            
            if ($productIdInput.length) $productIdInput.val(product.product_id);
            if ($quantityInput.length) $quantityInput.val(product.quantity);
            if ($priceInput.length) $priceInput.val(product.price);
        });
        
        // Show loading state
        const $updateBtn = $('#updateSaleBtn');
        if ($updateBtn.length) {
            $updateBtn.prop('disabled', true);
            $updateBtn.html('<i class="fas fa-spinner fa-spin"></i> Updating Sale...');
        }
        
        console.log('Form submission completed successfully');
    } catch (error) {
        console.error('Error in form submission:', error);
        e.preventDefault();
        alert('An error occurred while submitting the form. Please check the console for details.');
    }
});
</script>
