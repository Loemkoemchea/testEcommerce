<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

requireAdmin();

$page_title = "Product Management";
$ecommerce = new Ecommerce();

// Handle actions
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'delete':
            if (isset($_GET['id'])) {
                $stmt = $conn->prepare("UPDATE products SET is_active = FALSE WHERE id = ?");
                $stmt->bind_param("i", $_GET['id']);
                if ($stmt->execute()) {
                    $_SESSION['success'] = "Product deleted successfully";
                } else {
                    $_SESSION['error'] = "Failed to delete product";
                }
            }
            break;
            
        case 'toggle_featured':
            if (isset($_GET['id'])) {
                $stmt = $conn->prepare("UPDATE products SET is_featured = NOT is_featured WHERE id = ?");
                $stmt->bind_param("i", $_GET['id']);
                $stmt->execute();
            }
            break;
            
        case 'toggle_active':
            if (isset($_GET['id'])) {
                $stmt = $conn->prepare("UPDATE products SET is_active = NOT is_active WHERE id = ?");
                $stmt->bind_param("i", $_GET['id']);
                $stmt->execute();
            }
            break;
    }
    header("Location: products.php");
    exit();
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_action'])) {
    if (!empty($_POST['selected_products'])) {
        $ids = implode(',', array_map('intval', $_POST['selected_products']));
        
        switch ($_POST['bulk_action']) {
            case 'delete':
                $conn->query("UPDATE products SET is_active = FALSE WHERE id IN ($ids)");
                $_SESSION['success'] = "Products deleted successfully";
                break;
                
            case 'activate':
                $conn->query("UPDATE products SET is_active = TRUE WHERE id IN ($ids)");
                $_SESSION['success'] = "Products activated successfully";
                break;
                
            case 'deactivate':
                $conn->query("UPDATE products SET is_active = FALSE WHERE id IN ($ids)");
                $_SESSION['success'] = "Products deactivated successfully";
                break;
                
            case 'feature':
                $conn->query("UPDATE products SET is_featured = TRUE WHERE id IN ($ids)");
                $_SESSION['success'] = "Products marked as featured";
                break;
                
            case 'unfeature':
                $conn->query("UPDATE products SET is_featured = FALSE WHERE id IN ($ids)");
                $_SESSION['success'] = "Products unfeatured successfully";
                break;
        }
    }
    header("Location: products.php");
    exit();
}

// Get filters
$category_filter = isset($_GET['category']) ? intval($_GET['category']) : null;
$brand_filter = isset($_GET['brand']) ? intval($_GET['brand']) : null;
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;

// Build query
$where = "WHERE 1=1";
$params = [];
$types = "";

if ($category_filter) {
    $where .= " AND p.category_id = ?";
    $params[] = $category_filter;
    $types .= "i";
}

if ($brand_filter) {
    $where .= " AND p.brand_id = ?";
    $params[] = $brand_filter;
    $types .= "i";
}

if ($status_filter) {
    switch ($status_filter) {
        case 'active':
            $where .= " AND p.is_active = TRUE";
            break;
        case 'inactive':
            $where .= " AND p.is_active = FALSE";
            break;
        case 'featured':
            $where .= " AND p.is_featured = TRUE";
            break;
        case 'low_stock':
            $where .= " AND p.stock_quantity <= p.low_stock_threshold";
            break;
        case 'out_of_stock':
            $where .= " AND p.stock_quantity <= 0";
            break;
    }
}

if ($search) {
    $where .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.description LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "sss";
}

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM products p $where";
$count_stmt = $conn->prepare($count_sql);
if ($params) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_result = $count_stmt->get_result();
$total = $total_result->fetch_assoc()['total'];
$total_pages = ceil($total / $per_page);

// Get products
$offset = ($page - 1) * $per_page;
$sql = "SELECT p.*, c.name as category_name, b.name as brand_name,
               (SELECT image_url FROM product_images WHERE product_id = p.id AND is_main = TRUE LIMIT 1) as main_image
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN brands b ON p.brand_id = b.id
        $where
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?";
        
$params[] = $per_page;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result();

// Get categories and brands for filters
$categories = $conn->query("SELECT * FROM categories WHERE is_active = TRUE ORDER BY name");
$brands = $conn->query("SELECT * FROM brands ORDER BY name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products | Admin Panel</title>
    <?php include 'includes/admin_header.php'; ?>
</head>
<body class="sb-nav-fixed">
    <?php include 'includes/admin_navbar.php'; ?>
    
    <div id="layoutSidenav">
        <?php include 'includes/admin_sidebar.php'; ?>
        
        <div id="layoutSidenav_content">
            <main>
                <div class="container-fluid px-4">
                    <h1 class="mt-4">Products</h1>
                    <ol class="breadcrumb mb-4">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Products</li>
                    </ol>
                    
                    <!-- Messages -->
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Filters and Actions -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <i class="fas fa-filter me-1"></i>
                                    Filters
                                </div>
                                <a href="product_add.php" class="btn btn-sm btn-primary">
                                    <i class="fas fa-plus me-1"></i> Add New Product
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <form method="GET" class="row g-3">
                                <div class="col-md-3">
                                    <select name="category" class="form-select">
                                        <option value="">All Categories</option>
                                        <?php while($cat = $categories->fetch_assoc()): ?>
                                        <option value="<?php echo $cat['id']; ?>" <?php echo ($category_filter == $cat['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat['name']); ?>
                                        </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <select name="brand" class="form-select">
                                        <option value="">All Brands</option>
                                        <?php while($brand = $brands->fetch_assoc()): ?>
                                        <option value="<?php echo $brand['id']; ?>" <?php echo ($brand_filter == $brand['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($brand['name']); ?>
                                        </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <select name="status" class="form-select">
                                        <option value="">All Status</option>
                                        <option value="active" <?php echo ($status_filter == 'active') ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?php echo ($status_filter == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                        <option value="featured" <?php echo ($status_filter == 'featured') ? 'selected' : ''; ?>>Featured</option>
                                        <option value="low_stock" <?php echo ($status_filter == 'low_stock') ? 'selected' : ''; ?>>Low Stock</option>
                                        <option value="out_of_stock" <?php echo ($status_filter == 'out_of_stock') ? 'selected' : ''; ?>>Out of Stock</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <input type="text" name="search" class="form-control" placeholder="Search products..." 
                                           value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- Products Table -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <i class="fas fa-table me-1"></i>
                                    Product List (<?php echo $total; ?> products)
                                </div>
                                <div>
                                    <form method="POST" class="d-inline" id="bulkForm">
                                        <div class="input-group input-group-sm">
                                            <select name="bulk_action" class="form-select form-select-sm" style="width: auto;">
                                                <option value="">Bulk Actions</option>
                                                <option value="delete">Delete</option>
                                                <option value="activate">Activate</option>
                                                <option value="deactivate">Deactivate</option>
                                                <option value="feature">Mark as Featured</option>
                                                <option value="unfeature">Remove Featured</option>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Apply</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover table-sm">
                                    <thead>
                                        <tr>
                                            <th width="30">
                                                <input type="checkbox" id="selectAll">
                                            </th>
                                            <th>Product</th>
                                            <th>SKU</th>
                                            <th>Category</th>
                                            <th>Brand</th>
                                            <th>Price</th>
                                            <th>Stock</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($products->num_rows > 0): ?>
                                            <?php while($product = $products->fetch_assoc()): ?>
                                            <tr>
                                                <td>
                                                    <input type="checkbox" name="selected_products[]" value="<?php echo $product['id']; ?>" form="bulkForm">
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <?php if ($product['main_image']): ?>
                                                        <img src="<?php echo htmlspecialchars($product['main_image']); ?>" 
                                                             class="rounded me-2" width="40" height="40" style="object-fit: cover;">
                                                        <?php else: ?>
                                                        <div class="bg-light rounded me-2 d-flex align-items-center justify-content-center" 
                                                             style="width: 40px; height: 40px;">
                                                            <i class="fas fa-image text-muted"></i>
                                                        </div>
                                                        <?php endif; ?>
                                                        <div>
                                                            <div class="fw-bold"><?php echo htmlspecialchars($product['name']); ?></div>
                                                            <small class="text-muted">
                                                                <?php if ($product['is_featured']): ?>
                                                                    <span class="badge bg-warning me-1">Featured</span>
                                                                <?php endif; ?>
                                                                <?php if ($product['is_new']): ?>
                                                                    <span class="badge bg-success me-1">New</span>
                                                                <?php endif; ?>
                                                                <?php if ($product['is_on_sale']): ?>
                                                                    <span class="badge bg-danger me-1">Sale</span>
                                                                <?php endif; ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($product['sku']); ?></td>
                                                <td><?php echo htmlspecialchars($product['category_name']); ?></td>
                                                <td><?php echo htmlspecialchars($product['brand_name']); ?></td>
                                                <td>
                                                    <div class="fw-bold">$<?php echo number_format($product['price'], 2); ?></div>
                                                    <?php if ($product['compare_price'] > 0): ?>
                                                    <div class="text-muted text-decoration-line-through">
                                                        $<?php echo number_format($product['compare_price'], 2); ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                    $stock_class = $product['stock_quantity'] <= 0 ? 'text-danger' : 
                                                                  ($product['stock_quantity'] <= $product['low_stock_threshold'] ? 'text-warning' : 'text-success');
                                                    ?>
                                                    <span class="<?php echo $stock_class; ?> fw-bold">
                                                        <?php echo $product['stock_quantity']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($product['is_active']): ?>
                                                        <span class="badge bg-success">Active</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm" role="group">
                                                        <a href="../products/view.php?id=<?php echo $product['id']; ?>" 
                                                           class="btn btn-outline-primary" target="_blank" title="View">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <a href="product_edit.php?id=<?php echo $product['id']; ?>" 
                                                           class="btn btn-outline-secondary" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="?action=toggle_featured&id=<?php echo $product['id']; ?>" 
                                                           class="btn btn-outline-<?php echo $product['is_featured'] ? 'warning' : 'dark'; ?>" title="Featured">
                                                            <i class="fas fa-star"></i>
                                                        </a>
                                                        <a href="?action=toggle_active&id=<?php echo $product['id']; ?>" 
                                                           class="btn btn-outline-<?php echo $product['is_active'] ? 'danger' : 'success'; ?>" title="Status">
                                                            <i class="fas fa-power-off"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="9" class="text-center py-4">
                                                    <i class="fas fa-box-open fa-3x text-muted mb-3"></i>
                                                    <h5>No products found</h5>
                                                    <p class="text-muted">Try changing your filters or add a new product</p>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation">
                                <ul class="pagination justify-content-center mb-0">
                                    <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page-1; ?>&category=<?php echo $category_filter; ?>&brand=<?php echo $brand_filter; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">
                                            Previous
                                        </a>
                                    </li>
                                    <?php endif; ?>
                                    
                                    <?php
                                    $start = max(1, $page - 2);
                                    $end = min($total_pages, $page + 2);
                                    
                                    for ($i = $start; $i <= $end; $i++):
                                    ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&category=<?php echo $category_filter; ?>&brand=<?php echo $brand_filter; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page+1; ?>&category=<?php echo $category_filter; ?>&brand=<?php echo $brand_filter; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">
                                            Next
                                        </a>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </main>
            
            <?php include 'includes/admin_footer.php'; ?>
        </div>
    </div>
    
    <script>
    // Select All checkbox
    document.getElementById('selectAll').addEventListener('change', function() {
        const checkboxes = document.querySelectorAll('input[name="selected_products[]"]');
        checkboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });
    
    // Confirm bulk actions
    document.getElementById('bulkForm').addEventListener('submit', function(e) {
        const action = this.querySelector('select[name="bulk_action"]').value;
        const checked = document.querySelectorAll('input[name="selected_products[]"]:checked').length;
        
        if (!action) {
            e.preventDefault();
            alert('Please select a bulk action');
            return false;
        }
        
        if (checked === 0) {
            e.preventDefault();
            alert('Please select at least one product');
            return false;
        }
        
        if (action === 'delete') {
            if (!confirm(`Are you sure you want to delete ${checked} product(s)?`)) {
                e.preventDefault();
                return false;
            }
        }
    });
    </script>
</body>
</html>