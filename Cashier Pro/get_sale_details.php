<?php
/**
 * Get Sale Details for Modal Display
 * 
 * This file retrieves detailed information about a specific sale
 * and returns it in JSON format for AJAX requests.
 */

session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once 'config/connection.php';

if (!isset($_GET['sale_id']) || empty($_GET['sale_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Sale ID is required']);
    exit;
}

$sale_id = intval($_GET['sale_id']);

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
        $sale = mysqli_fetch_assoc($result);
        
        if ($sale) {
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
                    
                    $sale['items'] = $sale_items;
                    
                    echo json_encode([
                        'success' => true,
                        'sale' => $sale
                    ]);
                } else {
                    echo json_encode([
                        'success' => false,
                        'message' => 'Error fetching sale items'
                    ]);
                }
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Error preparing sale items statement'
                ]);
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Sale not found'
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Error executing sale query'
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Error preparing sale statement'
    ]);
}
?>
