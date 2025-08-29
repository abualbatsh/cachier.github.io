<?php
/**
 * Categories Management System
 * 
 * SECURITY FEATURE: Only administrators can manage categories.
 * Regular users can only view categories.
 * 
 * This ensures data integrity and prevents unauthorized modifications
 * to the category structure.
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
    $message = 'You are in view-only mode. Only administrators can modify categories.';
    $message_type = 'info';
}

// Handle category addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    if (!$is_admin) {
        $message = 'Access denied: Only administrators can add categories';
        $message_type = 'error';
    } else {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $parent_id = !empty($_POST['parent_id']) ? intval($_POST['parent_id']) : null;
        $sort_order = intval($_POST['sort_order'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        
        $errors = [];
        if (empty($name)) {
            $errors[] = 'Category name is required';
        } elseif (strlen($name) < 2) {
            $errors[] = 'Category name must be at least 2 characters long';
        }
        
        if (strlen($name) > 100) {
            $errors[] = 'Category name cannot exceed 100 characters';
        }
        
        if (empty($errors)) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM categories WHERE name = ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "s", $name);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    if (mysqli_num_rows($result) > 0) {
                        $message = 'Category with this name already exists';
                        $message_type = 'warning';
                    } else {
                        $stmt = mysqli_prepare($conn, "
                            INSERT INTO categories (name, description, parent_id, sort_order, status, created_at) 
                            VALUES (?, ?, ?, ?, ?, NOW())
                        ");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "ssiis", $name, $description, $parent_id, $sort_order, $status);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Category added successfully';
                                $message_type = 'success';
                                $_POST = array();
                            } else {
                                $message = 'Error adding category: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error adding category: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error adding category: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error adding category: Database connection failed';
                $message_type = 'error';
            }
        } else {
            $message = implode(', ', $errors);
            $message_type = 'error';
        }
    }
}

// Handle category update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    if (!$is_admin) {
        $message = 'Access denied: Only administrators can edit categories';
        $message_type = 'error';
    } else {
        $category_id = intval($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $parent_id = !empty($_POST['parent_id']) ? intval($_POST['parent_id']) : null;
        $sort_order = intval($_POST['sort_order'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        
        $errors = [];
        if ($category_id <= 0) {
            $errors[] = 'Invalid category ID';
        }
        
        if (empty($name)) {
            $errors[] = 'Category name is required';
        } elseif (strlen($name) < 2) {
            $errors[] = 'Category name must be at least 2 characters long';
        }
        
        if (strlen($name) > 100) {
            $errors[] = 'Category name cannot exceed 100 characters';
        }
        
        // Prevent self-referencing parent
        if ($parent_id == $category_id) {
            $errors[] = 'Category cannot be its own parent';
        }
        
        if (empty($errors)) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM categories WHERE name = ? AND id != ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "si", $name, $category_id);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    if (mysqli_num_rows($result) > 0) {
                        $message = 'Category with this name already exists';
                        $message_type = 'warning';
                    } else {
                        $stmt = mysqli_prepare($conn, "
                            UPDATE categories 
                            SET name = ?, description = ?, parent_id = ?, sort_order = ?, status = ?, updated_at = NOW()
                            WHERE id = ?
                        ");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "ssiisi", $name, $description, $parent_id, $sort_order, $status, $category_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $message = 'Category updated successfully';
                                $message_type = 'success';
                                // Reload page to refresh data
                                header('Location: categories.php');
                                exit;
                            } else {
                                $message = 'Error updating category: Database execution failed';
                                $message_type = 'error';
                            }
                        } else {
                            $message = 'Error updating category: Database preparation failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error updating category: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error updating category: Database connection failed';
                $message_type = 'error';
            }
        } else {
            $message = implode(', ', $errors);
            $message_type = 'error';
        }
    }
}

// Handle category deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!$is_admin) {
        $message = 'Access denied: Only administrators can delete categories';
        $message_type = 'error';
    } else {
        $category_id = intval($_POST['category_id'] ?? 0);
        
        if ($category_id > 0) {
            // Check if category has products
            $stmt = mysqli_prepare($conn, "SELECT COUNT(*) as product_count FROM products WHERE category_id = ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "i", $category_id);
                if (mysqli_stmt_execute($stmt)) {
                    $result = mysqli_stmt_get_result($stmt);
                    $product_count = mysqli_fetch_assoc($result)['product_count'];
                    
                    if ($product_count > 0) {
                        $message = "Cannot delete category: It contains {$product_count} product(s). Please reassign or delete the products first.";
                        $message_type = 'warning';
                    } else {
                        // Check if category has subcategories
                        $stmt = mysqli_prepare($conn, "SELECT COUNT(*) as sub_count FROM categories WHERE parent_id = ?");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "i", $category_id);
                            if (mysqli_stmt_execute($stmt)) {
                                $result = mysqli_stmt_get_result($stmt);
                                $sub_count = mysqli_fetch_assoc($result)['sub_count'];
                                
                                if ($sub_count > 0) {
                                    $message = "Cannot delete category: It has {$sub_count} subcategory(ies). Please delete or reassign the subcategories first.";
                                    $message_type = 'warning';
                                } else {
                                    $stmt = mysqli_prepare($conn, "DELETE FROM categories WHERE id = ?");
                                    if ($stmt) {
                                        mysqli_stmt_bind_param($stmt, "i", $category_id);
                                        if (mysqli_stmt_execute($stmt)) {
                                            $message = 'Category deleted successfully';
                                            $message_type = 'success';
                                            // Reload page to refresh data
                                            header('Location: categories.php');
                                            exit;
                                        } else {
                                            $message = 'Error deleting category: Database execution failed';
                                            $message_type = 'error';
                                        }
                                    } else {
                                        $message = 'Error deleting category: Database preparation failed';
                                        $message_type = 'error';
                                    }
                                }
                            } else {
                                $message = 'Error deleting category: Database query failed';
                                $message_type = 'error';
                            }
                            mysqli_stmt_close($stmt);
                        } else {
                            $message = 'Error deleting category: Database connection failed';
                            $message_type = 'error';
                        }
                    }
                } else {
                    $message = 'Error deleting category: Database query failed';
                    $message_type = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = 'Error deleting category: Database connection failed';
                $message_type = 'error';
            }
        } else {
            $message = 'Invalid category ID';
            $message_type = 'error';
        }
    }
}

// Handle category edit form load
$edit_category = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit']) && !empty($_GET['edit'])) {
    if (!$is_admin) {
        header('Location: categories.php');
        exit;
    }
    
    $category_id = intval($_GET['edit']);
    if ($category_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT id, name, description, parent_id, sort_order, status
            FROM categories 
            WHERE id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $category_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $edit_category = mysqli_fetch_assoc($result);
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Handle category details view
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['view']) && !empty($_GET['view'])) {
    $category_id = intval($_GET['view']);
    if ($category_id > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT c.*, p.name as parent_name,
                   (SELECT COUNT(*) FROM products WHERE category_id = c.id) as product_count,
                   (SELECT COUNT(*) FROM categories WHERE parent_id = c.id) as subcategory_count
            FROM categories c
            LEFT JOIN categories p ON c.parent_id = p.id
            WHERE c.id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $category_id);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if (mysqli_num_rows($result) > 0) {
                    $view_category = mysqli_fetch_assoc($result);
                    // Format dates
                    if ($view_category['created_at']) {
                        $view_category['created_at'] = date('M d, Y H:i', strtotime($view_category['created_at']));
                    }
                    if ($view_category['updated_at']) {
                        $view_category['updated_at'] = date('M d, Y H:i', strtotime($view_category['updated_at']));
                    }
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Fetch all categories for display
$categories = [];
$search = trim($_GET['search'] ?? '');

$query = "
    SELECT c.*, p.name as parent_name,
           (SELECT COUNT(*) FROM products WHERE category_id = c.id) as product_count,
           (SELECT COUNT(*) FROM categories WHERE parent_id = c.id) as subcategory_count
    FROM categories c
    LEFT JOIN categories p ON c.parent_id = p.id
";

if (!empty($search)) {
    $query .= " WHERE c.name LIKE ? OR c.description LIKE ?";
    $search_param = "%$search%";
    $stmt = mysqli_prepare($conn, $query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ss", $search_param, $search_param);
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($result)) {
                $categories[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
} else {
    $query .= " ORDER BY c.sort_order ASC, c.name ASC";
    $result = mysqli_query($conn, $query);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $categories[] = $row;
        }
    }
}

// Fetch categories for forms (excluding current category when editing)
$form_categories = [];
$cat_query = "SELECT id, name FROM categories WHERE status = 'active' ORDER BY name";
if (isset($edit_category)) {
    $cat_query .= " AND id != " . $edit_category['id'];
}
$cat_result = mysqli_query($conn, $cat_query);
if ($cat_result) {
    while ($cat = mysqli_fetch_assoc($cat_result)) {
        $form_categories[] = $cat;
    }
}

$page_title = "Categories Management - Point of Sale System";
include 'header.php';
?>

<div class="main-content">
    <!-- Page Header -->
    <div class="page-header">
        <div class="page-header-content">
            <div class="page-header-left">
                <h1>Categories Management</h1>
                <p>Add, edit, and delete categories</p>
            </div>
            <div class="page-header-right">
                <?php if ($is_admin): ?>
                    <button type="button" onclick="showAddModal()" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Category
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
        <form method="GET" action="" class="search-form">
            <div class="search-input-group">
                <input type="text" name="search" placeholder="Search by category name or description..." 
                       value="<?php echo htmlspecialchars($search); ?>" class="search-input">
            </div>
            <button type="submit" class="search-btn">
                <i class="fas fa-search"></i>
            </button>
        </form>
    </div>

    <!-- Categories Table -->
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Description</th>
                    <th>Parent Category</th>
                    <th>Products</th>
                    <th>Subcategories</th>
                    <th>Status</th>
                    <th>Sort Order</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($categories)): ?>
                    <?php foreach ($categories as $category): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($category['name']); ?></td>
                            <td><?php echo htmlspecialchars($category['description'] ?: 'No description'); ?></td>
                            <td>
                                <?php if ($category['parent_name']): ?>
                                    <?php echo htmlspecialchars($category['parent_name']); ?>
                                <?php else: ?>
                                    <span class="text-muted">Main Category</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $category['product_count']; ?></td>
                            <td><?php echo $category['subcategory_count']; ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $category['status']; ?>">
                                    <?php echo ucfirst($category['status']); ?>
                                </span>
                            </td>
                            <td><?php echo $category['sort_order']; ?></td>
                            <td class="actions">
                                    <a href="?view=<?php echo $category['id']; ?>" 
                                       class="btn btn-info btn-sm" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <?php if ($is_admin): ?>
                                        <a href="?edit=<?php echo $category['id']; ?>" 
                                           class="btn btn-warning btn-sm" title="Edit Category">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        
                                        <form method="POST" action="" style="display: inline;" 
                                              onsubmit="return confirm('Are you sure you want to delete this category? This action cannot be undone.')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="category_id" value="<?php echo $category['id']; ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" title="Delete Category">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="no-data">
                            <div class="no-data-content">
                                <i class="fas fa-tags"></i>
                                <p>
                                    <?php if (!empty($search)): ?>
                                        No categories found matching your search criteria.
                                    <?php else: ?>
                                        No categories found. <?php if ($is_admin): ?><a href="#" onclick="showAddModal()">Add the first category</a><?php endif; ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal-overlay" id="addCategoryModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">
                <i class="fas fa-plus"></i>
                Add New Category
            </h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        
        <div class="modal-body">
            <form method="POST" action="categories.php">
            <input type="hidden" name="action" value="add">
            
                                <div class="form-group">
                        <label class="form-label">Category Name</label>
                        <input type="text" id="name" name="name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Description</label>
                        <textarea id="description" name="description" maxlength="500" class="form-textarea" rows="4" 
                                  placeholder="Enter category description..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Parent Category</label>
                            <select id="parent_id" name="parent_id" class="form-select">
                                <option value="">Main Category</option>
                                <?php foreach ($form_categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>" <?php echo (isset($_POST['parent_id']) && $_POST['parent_id'] == $category['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Sort Order</label>
                            <input type="number" id="sort_order" name="sort_order" min="0" 
                                   value="<?php echo htmlspecialchars($_POST['sort_order'] ?? '0'); ?>" class="form-input-large">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select id="status" name="status" class="form-select">
                            <option value="active" <?php echo (isset($_POST['status']) && $_POST['status'] === 'active') ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo (isset($_POST['status']) && $_POST['status'] === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add Category
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
    </div>
</div>

<!-- Edit Category Modal -->
<?php if (isset($edit_category)): ?>
<div class="modal-overlay" id="editCategoryModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">
                <i class="fas fa-edit"></i>
                Edit Category
            </h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        
        <div class="modal-body">
            <form method="POST" action="categories.php">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="category_id" value="<?php echo $edit_category['id']; ?>">
            
                                <div class="form-group">
                        <label class="form-label">Category Name</label>
                        <input type="text" id="edit_name" name="name" required minlength="2" maxlength="100" 
                               value="<?php echo htmlspecialchars($edit_category['name']); ?>" class="form-input-large">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Description</label>
                        <textarea id="edit_description" name="description" maxlength="500" class="form-textarea" rows="4" 
                                  placeholder="Enter category description..."><?php echo htmlspecialchars($edit_category['description']); ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Parent Category</label>
                            <select id="edit_parent_id" name="parent_id" class="form-select">
                                <option value="">Main Category</option>
                                <?php foreach ($form_categories as $category): ?>
                                    <?php if ($category['id'] != $edit_category['id']): ?>
                                    <option value="<?php echo $category['id']; ?>" <?php echo $edit_category['parent_id'] == $category['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['name']); ?>
                                    </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Sort Order</label>
                            <input type="number" id="edit_sort_order" name="sort_order" min="0" 
                                   value="<?php echo $edit_category['sort_order']; ?>" class="form-input-large">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select id="edit_status" name="status" class="form-select">
                            <option value="active" <?php echo $edit_category['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $edit_category['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Category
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

<!-- View Category Details Modal -->
<?php if (isset($view_category)): ?>
<div class="modal-overlay" id="viewCategoryModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">
                <i class="fas fa-eye"></i>
                Category Details
            </h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        
        <div class="modal-body">
            <div class="modal-table">
                <table>
                    <tr>
                        <th><i class="fas fa-tag"></i> Name</th>
                        <td><?php echo htmlspecialchars($view_category['name']); ?></td>
                    </tr>
                    <tr>
                        <th><i class="fas fa-align-left"></i> Description</th>
                        <td><?php echo htmlspecialchars($view_category['description'] ?: 'No description'); ?></td>
                    </tr>
                    <tr>
                        <th><i class="fas fa-sitemap"></i> Parent Category</th>
                        <td><?php echo $view_category['parent_name'] ? htmlspecialchars($view_category['parent_name']) : 'Main Category'; ?></td>
                    </tr>
                    <tr>
                        <th><i class="fas fa-boxes"></i> Products Count</th>
                        <td><?php echo $view_category['product_count']; ?> product(s)</td>
                    </tr>
                    <tr>
                        <th><i class="fas fa-sitemap"></i> Subcategories Count</th>
                        <td><?php echo $view_category['subcategory_count']; ?> subcategory(ies)</td>
                    </tr>
                    <tr>
                        <th><i class="fas fa-toggle-on"></i> Status</th>
                        <td><?php echo ucfirst($view_category['status']); ?></td>
                    </tr>
                    <tr>
                        <th><i class="fas fa-sort-numeric-down"></i> Sort Order</th>
                        <td><?php echo $view_category['sort_order']; ?></td>
                    </tr>
                    <tr>
                        <th><i class="fas fa-calendar-plus"></i> Created</th>
                        <td><?php echo htmlspecialchars($view_category['created_at']); ?></td>
                    </tr>
                    <?php if ($view_category['updated_at']): ?>
                    <tr>
                        <th><i class="fas fa-calendar-check"></i> Last Updated</th>
                        <td><?php echo htmlspecialchars($view_category['updated_at']); ?></td>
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
    $('#addCategoryModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showEditModal() {
    $('#editCategoryModal').addClass('active');
    $('body').css('overflow', 'hidden');
}

function showViewModal() {
    $('#viewCategoryModal').addClass('active');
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
