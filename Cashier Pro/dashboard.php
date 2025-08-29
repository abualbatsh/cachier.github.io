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
        return '0.00 jod';
    }
    return number_format(floatval($amount), 2) . ' jod';
}

$todaySales = 0;
$todayRevenue = 0;
$lowStock = 0;
$totalCustomers = 0;

$today = date('Y-m-d');

$result = mysqli_query($conn, "SELECT COUNT(*) FROM products");
if ($result) {
    $totalProducts = mysqli_fetch_row($result)[0];
}

$stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM sales WHERE DATE(created_at) = ?");
mysqli_stmt_bind_param($stmt, "s", $today);
if (mysqli_stmt_execute($stmt)) {
    $result = mysqli_stmt_get_result($stmt);
    $todaySales = $result->fetch_row()[0];
}

$stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE DATE(created_at) = ?");
mysqli_stmt_bind_param($stmt, "s", $today);
if (mysqli_stmt_execute($stmt)) {
    $result = mysqli_stmt_get_result($stmt);
    $todayRevenue = $result->fetch_row()[0];
}

$result = mysqli_query($conn, "SELECT COUNT(*) FROM products WHERE stock_quantity <= 10");
if ($result) {
    $lowStock = mysqli_fetch_row($result)[0];
}

$result = mysqli_query($conn, "SELECT COUNT(*) FROM customers");
if ($result) {
    $totalCustomers = mysqli_fetch_row($result)[0];
}

$result = mysqli_query($conn, "SELECT COUNT(*) FROM categories WHERE status = 'active'");
if ($result) {
    $totalCategories = mysqli_fetch_row($result)[0];
}

$page_title = "Dashboard - Point of Sale System";
include 'header.php';
?>

<div class="main-content">
    <!-- Welcome Section -->
    <div class="welcome-section">
        <h1>Welcome, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></h1>
        <p>Welcome to Point of Sale System - Dashboard</p>
    </div>

    <!-- Dashboard Cards Grid -->
    <div class="dashboard-grid">
        <!-- Total Products Card -->
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <div class="dashboard-card-icon products">
                    <i class="fas fa-box"></i>
                </div>
                <div>
                    <div class="dashboard-card-title">Total Products</div>
                </div>
            </div>
            <div class="dashboard-card-value"><?php echo $totalProducts; ?></div>
            <div class="dashboard-card-description">Total products in the system</div>
        </div>

        <!-- Today's Sales Card -->
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <div class="dashboard-card-icon sales">
                    <i class="fas fa-shopping-cart"></i>
                </div>
                <div>
                    <div class="dashboard-card-title">Today's Sales</div>
                </div>
            </div>
            <div class="dashboard-card-value"><?php echo $todaySales; ?></div>
            <div class="dashboard-card-description">Number of sales today</div>
        </div>

        <!-- Today's Revenue Card -->
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <div class="dashboard-card-icon revenue">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div>
                    <div class="dashboard-card-title">Today's Revenue</div>
                </div>
            </div>
            <div class="dashboard-card-value"><?php echo formatCurrency($todayRevenue); ?></div>
            <div class="dashboard-card-description">Total sales revenue today</div>
        </div>

        <!-- Low Stock Alert Card -->
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <div class="dashboard-card-icon alert">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div>
                    <div class="dashboard-card-title">Low Stock Alert</div>
                </div>
            </div>
            <div class="dashboard-card-value"><?php echo $lowStock; ?></div>
            <div class="dashboard-card-description">Products with low stock</div>
        </div>

        <!-- Total Customers Card -->
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <div class="dashboard-card-icon customers">
                    <i class="fas fa-users"></i>
                </div>
                <div>
                    <div class="dashboard-card-title">Total Customers</div>
                </div>
            </div>
            <div class="dashboard-card-value"><?php echo $totalCustomers; ?></div>
            <div class="dashboard-card-description">Registered customers</div>
        </div>

        <!-- Total Categories Card -->
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <div class="dashboard-card-icon categories">
                    <i class="fas fa-tags"></i>
                </div>
                <div>
                    <div class="dashboard-card-title">Total Categories</div>
                </div>
            </div>
            <div class="dashboard-card-value"><?php echo $totalCategories; ?></div>
            <div class="dashboard-card-description">Active product categories</div>
        </div>


    </div>


</div>

<?php include 'footer.php'; ?>



