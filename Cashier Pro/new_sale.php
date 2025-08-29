<?php
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

require_once 'config/connection.php';

// Currency formatting functions (inline)
function formatCurrency($amount, $currency = 'JOD') {
    if ($amount === null || $amount === '') {
        return '0.00 JOD';
    }
    return number_format(floatval($amount), 2) . ' JOD';
}

$message = '';
$message_type = '';

// Fetch products and customers
$stmt = mysqli_query($conn, "SELECT id, name, price, stock_quantity FROM products WHERE stock_quantity > 0 ORDER BY name");
if ($stmt) {
    $products = mysqli_fetch_all($stmt, MYSQLI_ASSOC);
} else {
    $products = [];
}

$stmt = mysqli_query($conn, "SELECT id, name, phone FROM customers ORDER BY name");
if ($stmt) {
    $customers = mysqli_fetch_all($stmt, MYSQLI_ASSOC);
} else {
    $customers = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_sale') {
    $customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $notes = trim($_POST['notes'] ?? '');
    $items = $_POST['items'] ?? [];
    
    if (empty($items)) {
        $message = 'Please add at least one product';
        $message_type = 'error';
    } else {
        mysqli_begin_transaction($conn);
        
        $invoice_number = 'INV-' . date('Ymd') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += floatval($item['quantity']) * floatval($item['price']);
        }
        $discount_amount = floatval($_POST['discount'] ?? 0);
        $total_amount = $subtotal - $discount_amount;
        
        $stmt = mysqli_prepare($conn, "
            INSERT INTO sales (sale_number, subtotal, discount_amount, total_amount, payment_method, customer_id, user_id, notes) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "sdddsiis", $invoice_number, $subtotal, $discount_amount, $total_amount, $payment_method, $customer_id, $_SESSION['user_id'], $notes);
            if (mysqli_stmt_execute($stmt)) {
                $sale_id = mysqli_insert_id($conn);
                
                $itemsInserted = true;
                foreach ($items as $item) {
                    $product_id = intval($item['product_id']);
                    $quantity = intval($item['quantity']);
                    $price = floatval($item['price']);
                    $total_price = $quantity * $price;
                    
                    // Get product details for additional fields
                    $product_stmt = mysqli_prepare($conn, "SELECT name, cost_price FROM products WHERE id = ?");
                    if ($product_stmt) {
                        mysqli_stmt_bind_param($product_stmt, "i", $product_id);
                        mysqli_stmt_execute($product_stmt);
                        $product_result = mysqli_stmt_get_result($product_stmt);
                        $product_data = mysqli_fetch_assoc($product_result);
                        mysqli_stmt_close($product_stmt);
                        
                        $product_name = $product_data['name'] ?? '';
                        $cost_price = $product_data['cost_price'] ?? $price; // Use price as fallback if cost_price is null
                    } else {
                        $product_name = '';
                        $cost_price = $price; // Use price as fallback
                    }
                    
                    $stmt = mysqli_prepare($conn, "
                        INSERT INTO sale_items (sale_id, product_id, product_name, quantity, unit_price, cost_price, total_price, discount_percent, discount_amount, final_price, tax_amount) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    if ($stmt) {
                        $discount_percent = 0;
                        $discount_amount = 0;
                        $final_price = $total_price;
                        $tax_amount = 0;
                        
                        mysqli_stmt_bind_param($stmt, "iisdddddddd", $sale_id, $product_id, $product_name, $quantity, $price, $cost_price, $total_price, $discount_percent, $discount_amount, $final_price, $tax_amount);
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
                        $message = 'Sale created successfully! Invoice: ' . $invoice_number;
                        $message_type = 'success';
                        $_POST = array();
                    } else {
                        mysqli_rollback($conn);
                        $message = 'Error creating sale: Failed to commit transaction';
                        $message_type = 'error';
                    }
                } else {
                    mysqli_rollback($conn);
                    $message = 'Error creating sale: Failed to insert sale items or update stock';
                    $message_type = 'error';
                }
            } else {
                mysqli_rollback($conn);
                $message = 'Error creating sale: Failed to insert sale record';
                $message_type = 'error';
            }
        } else {
            mysqli_rollback($conn);
            $message = 'Error creating sale: Failed to prepare sale statement';
            $message_type = 'error';
        }
    }
}

$page_title = "Create New Sale - Point of Sale System";
include 'header.php';
?>

<div class="main-content">
    <!-- Page Header -->
    <div class="data-table">
        <div class="table-header">
            <div>
                <h2><i class="fas fa-plus"></i> Create New Sale</h2>
                <p>Create a new sale transaction</p>
            </div>
            <div class="table-actions">
                <a href="sales.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Sales
                </a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'error' ? 'exclamation-circle' : 'exclamation-triangle'); ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Sale Form Container -->
    <div class="form-container">
        <form id="saleForm" method="POST" action="">
            <input type="hidden" name="action" value="create_sale">
            
            <!-- Customer Information Section -->
            <div class="form-section">
                <h3 style="color: var(--primary-blue); margin-bottom: 1.5rem;">
                    <i class="fas fa-user" style="margin-right: 0.5rem;"></i> Customer Information
                </h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="customer_id" class="form-label">Customer (Optional)</label>
                        <select name="customer_id" id="customer_id" class="form-control">
                            <option value="">Select Customer</option>
                            <?php foreach ($customers as $customer): ?>
                                <option value="<?php echo $customer['id']; ?>">
                                    <?php echo htmlspecialchars($customer['name']); ?> - <?php echo htmlspecialchars($customer['phone']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="payment_method" class="form-label">Payment Method</label>
                        <select name="payment_method" id="payment_method" class="form-control" required>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="transfer">Bank Transfer</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea name="notes" id="notes" rows="2" placeholder="Additional notes about the sale..." class="form-control"></textarea>
                </div>
            </div>

            <!-- Products Section -->
            <div class="form-section">
                <h3 style="color: var(--primary-purple); margin-bottom: 1.5rem;">
                    <i class="fas fa-shopping-cart" style="margin-right: 0.5rem;"></i> Products
                </h3>
                
                <div class="product-selection" style="background: var(--gray-50); padding: 1.5rem; border-radius: var(--radius-lg); margin-bottom: 1.5rem;">
                    <div class="form-row">
                        <div class="form-group" style="flex: 2;">
                            <label for="product_select" class="form-label">Select Product</label>
                            <select id="product_select" class="form-control">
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
                            <label for="quantity" class="form-label">Quantity</label>
                            <input type="number" id="quantity" min="1" value="1" class="form-control">
                        </div>
                        
                        <div class="form-group">
                            <label for="unit_price" class="form-label">Unit Price</label>
                            <input type="number" id="unit_price" step="0.01" min="0.01" readonly class="form-control">
                        </div>
                        
                        <div class="form-group" style="display: flex; align-items: end;">
                            <button type="button" id="addProductBtn" class="btn btn-success">
                                <i class="fas fa-plus"></i> Add
                            </button>
                        </div>
                    </div>
                </div>

                <div class="selected-products">
                    <h4 style="color: var(--gray-700); margin-bottom: 1rem;">Selected Products</h4>
                    <div id="productsList" class="products-list" style="min-height: 100px; border: 2px dashed var(--gray-200); border-radius: var(--radius-lg); padding: 1rem; background: var(--gray-50);">
                        <div style="text-align: center; color: var(--gray-500); padding: 2rem;">
                            <i class="fas fa-shopping-cart" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                            No products selected yet. Use the form above to add products.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sale Summary Section -->
            <div class="form-section">
                <h3 style="color: var(--success); margin-bottom: 1.5rem;">
                    <i class="fas fa-calculator" style="margin-right: 0.5rem;"></i> Sale Summary
                </h3>
                
                <div class="sale-summary" style="background: linear-gradient(135deg, var(--gray-50) 0%, var(--white) 100%); padding: 2rem; border-radius: var(--radius-lg); border: 1px solid var(--gray-200);">
                    <div class="summary-row" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding: 0.75rem; background: var(--white); border-radius: var(--radius-md);">
                        <span class="summary-label" style="font-weight: 600; color: var(--gray-700);">Subtotal:</span>
                        <span class="summary-value" id="subtotal" style="font-weight: 700; color: var(--primary-blue); font-size: 1.1rem;">0.00 JOD</span>
                    </div>
                    
                    <div class="summary-row" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding: 0.75rem; background: var(--white); border-radius: var(--radius-md);">
                        <label for="discount" class="form-label" style="margin-bottom: 0; font-weight: 600; color: var(--gray-700);">Discount:</label>
                        <input type="number" name="discount" id="discount" step="0.01" min="0" value="0" 
                               onchange="calculateTotal()" class="form-control" style="width: 120px; text-align: right;">
                    </div>
                    
                    <div class="summary-row total-row" style="display: flex; justify-content: space-between; align-items: center; padding: 1rem; background: linear-gradient(135deg, var(--primary-blue) 0%, var(--primary-purple) 100%); border-radius: var(--radius-md); color: white;">
                        <span class="summary-label" style="font-weight: 600;">Total Amount:</span>
                        <span class="summary-value" id="totalAmount" style="font-weight: 700; font-size: 1.25rem;">0.00 JOD</span>
                    </div>
                </div>
            </div>

            <!-- Form Actions -->
            <div class="form-actions" style="display: flex; gap: 1rem; justify-content: center; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--gray-200);">
                <button type="submit" class="btn btn-primary btn-lg" id="createSaleBtn">
                    <i class="fas fa-save"></i> Create Sale
                </button>
                <button type="button" class="btn btn-secondary btn-lg" onclick="resetForm()">
                    <i class="fas fa-undo"></i> Reset
                </button>
            </div>
        </form>
    </div>
</div>

<?php include 'footer.php'; ?>

<script>
$(document).ready(function() {
    let selectedProducts = [];
    let productCounter = 0;

    // Initialize product selection
    $('#product_select').on('change', function() {
        const selectedOption = this.options[this.selectedIndex];
        const price = selectedOption.dataset.price;
        const stock = selectedOption.dataset.stock;
        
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
        const productSelect = $('#product_select')[0];
        const quantity = $('#quantity').val();
        const unitPrice = $('#unit_price').val();
        
        if (!productSelect.value || !quantity || !unitPrice) {
            alert('Please select a product and enter quantity and price');
            return;
        }
        
        const selectedOption = productSelect.options[productSelect.selectedIndex];
        const productName = selectedOption.text;
        const productId = productSelect.value;
        const stock = parseInt(selectedOption.dataset.stock);
        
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
        $('#product_select').val('');
        $('#quantity').val(1);
        $('#unit_price').val('');
    });

    function addProductToList(product) {
        const productsList = $('#productsList')[0];
        
        // Clear the placeholder message if it exists
        if (productsList.children.length === 1 && productsList.children[0].classList.contains('placeholder')) {
            $(productsList).empty();
        }
        
        const productDiv = $('<div>').addClass('product-item').css({
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            padding: '1rem',
            background: 'var(--white)',
            border: '1px solid var(--gray-200)',
            borderRadius: 'var(--radius-md)',
            marginBottom: '0.75rem',
            boxShadow: 'var(--shadow-sm)',
            transition: 'all var(--transition-fast)'
        });
        
        productDiv.html(`
            <div class="product-info" style="flex: 1;">
                <div style="font-weight: 600; color: var(--gray-900); margin-bottom: 0.25rem;">${product.name}</div>
                <div style="font-size: 0.875rem; color: var(--gray-600);">
                    Qty: ${product.quantity} × ${product.price.toFixed(2)} JOD
                </div>
            </div>
            <div class="product-total" style="font-weight: 700; color: var(--success); font-size: 1.1rem; margin: 0 1rem;">
                ${product.total.toFixed(2)} JOD
            </div>
            <button type="button" class="btn btn-danger btn-sm remove-product" 
                    data-product-id="${product.id}" style="min-width: 40px;">
                <i class="fas fa-trash"></i>
            </button>
            
            <input type="hidden" name="items[${product.id}][product_id]" value="${product.product_id}">
            <input type="hidden" name="items[${product.id}][quantity]" value="${product.quantity}">
            <input type="hidden" name="items[${product.id}][price]" value="${product.price}">
        `);
        
        $('#productsList').append(productDiv);
    }

    function removeProduct(productId) {
        selectedProducts = selectedProducts.filter(p => p.id !== productId);
        updateProductsList();
        updateSummary();
    }

    function updateProductsList() {
        $('#productsList').empty();
        
        if (selectedProducts.length === 0) {
            $('#productsList').html(`
                <div style="text-align: center; color: var(--gray-500); padding: 2rem;">
                    <i class="fas fa-shopping-cart" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                    No products selected yet. Use the form above to add products.
                </div>
            `);
            return;
        }
        
        selectedProducts.forEach(product => {
            addProductToList(product);
        });
    }

    function updateSummary() {
        const subtotal = selectedProducts.reduce((sum, product) => sum + product.total, 0);
        const discount = parseFloat($('#discount').val()) || 0;
        const total = subtotal - discount;
        
        $('#subtotal').text(subtotal.toFixed(2) + ' JOD');
        $('#totalAmount').text(total.toFixed(2) + ' JOD');
    }

    function calculateTotal() {
        updateSummary();
    }

    function resetForm() {
        selectedProducts = [];
        productCounter = 0;
        $('#productsList').html(`
            <div style="text-align: center; color: var(--gray-500); padding: 2rem;">
                <i class="fas fa-shopping-cart" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                No products selected yet. Use the form above to add products.
            </div>
        `);
        $('#saleForm')[0].reset();
        updateSummary();
    }

    // Form validation
    $('#saleForm').on('submit', function(e) {
        if (selectedProducts.length === 0) {
            e.preventDefault();
            alert('Please add at least one product to the sale');
            return;
        }
        
        // Update hidden inputs with current product data
        selectedProducts.forEach((product, index) => {
            const productIdInput = $(`input[name="items[${product.id}][product_id]"]`);
            const quantityInput = $(`input[name="items[${product.id}][quantity]"]`);
            const priceInput = $(`input[name="items[${product.id}][price]"]`);
            
            if (productIdInput.length) productIdInput.val(product.product_id);
            if (quantityInput.length) quantityInput.val(product.quantity);
            if (priceInput.length) priceInput.val(product.price);
        });
        
        // Show loading state
        $('#createSaleBtn').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Creating Sale...');
    });

    // Handle remove product button clicks
    $(document).on('click', '.remove-product', function() {
        const productId = parseInt($(this).data('product-id'));
        removeProduct(productId);
    });

    // Make functions globally available
    window.calculateTotal = calculateTotal;
    window.resetForm = resetForm;

    // Initialize summary
    updateSummary();
});
</script>




