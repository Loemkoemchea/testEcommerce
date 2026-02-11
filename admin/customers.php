<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

requireAdmin();

$page_title = "Customer Management";
$ecommerce = new Ecommerce();

// Handle actions
if (isset($_GET['action'])) {
    $id = $_GET['id'] ?? 0;
    
    switch ($_GET['action']) {
        case 'toggle_active':
            $stmt = $conn->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ? AND role = 'customer'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            break;
            
        case 'delete':
            $stmt = $conn->prepare("UPDATE users SET is_active = FALSE WHERE id = ? AND role = 'customer'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $_SESSION['success'] = "Customer deactivated";
            break;
    }
    header("Location: customers.php");
    exit();
}

// Get filters
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;

// Build query
$where = "WHERE role = 'customer'";
$params = [];
$types = "";

if ($search) {
    $where .= " AND (username LIKE ? OR email LIKE ? OR full_name LIKE ? OR phone LIKE ?)";
    $search_term = "%$search%";
    $params = array_fill(0, 4, $search_term);
    $types = "ssss";
}

if ($status) {
    if ($status == 'active') {
        $where .= " AND is_active = TRUE";
    } elseif ($status == 'inactive') {
        $where .= " AND is_active = FALSE";
    } elseif ($status == 'verified') {
        $where .= " AND email_verified = TRUE";
    } elseif ($status == 'unverified') {
        $where .= " AND email_verified = FALSE";
    }
}

if ($date_from) {
    $where .= " AND created_at >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if ($date_to) {
    $where .= " AND created_at <= ?";
    $params[] = $date_to . ' 23:59:59';
    $types .= "s";
}

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM users $where";
$count_stmt = $conn->prepare($count_sql);
if ($params) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_result = $count_stmt->get_result();
$total = $total_result->fetch_assoc()['total'];
$total_pages = ceil($total / $per_page);

// Get customers
$offset = ($page - 1) * $per_page;
$sql = "SELECT u.*, 
        (SELECT COUNT(*) FROM orders WHERE user_id = u.id) as order_count,
        (SELECT SUM(total_amount) FROM orders WHERE user_id = u.id AND status = 'delivered') as total_spent
        FROM users u
        $where
        ORDER BY u.created_at DESC
        LIMIT ? OFFSET ?";
        
$params[] = $per_page;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$customers = $stmt->get_result();

include 'includes/admin_header.php';
?>

<div class="container-fluid px-4">
    <h1 class="mt-4">Customers</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
        <li class="breadcrumb-item active">Customers</li>
    </ol>
    
    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-header">
            <i class="fas fa-filter me-1"></i>
            Filters
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <input type="text" name="search" class="form-control" placeholder="Search..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="active" <?php echo $status == 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $status == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        <option value="verified" <?php echo $status == 'verified' ? 'selected' : ''; ?>>Verified</option>
                        <option value="unverified" <?php echo $status == 'unverified' ? 'selected' : ''; ?>>Unverified</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="date" name="date_from" class="form-control" 
                           value="<?php echo htmlspecialchars($date_from); ?>" placeholder="From Date">
                </div>
                <div class="col-md-2">
                    <input type="date" name="date_to" class="form-control" 
                           value="<?php echo htmlspecialchars($date_to); ?>" placeholder="To Date">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                    <?php if ($search || $status || $date_from || $date_to): ?>
                        <a href="customers.php" class="btn btn-outline-secondary w-100 mt-2">Clear</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Customers Table -->
    <div class="card mb-4">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-table me-1"></i>
                    Customers (<?php echo $total; ?>)
                </div>
                <div>
                    <a href="customer_export.php" class="btn btn-sm btn-outline-success">
                        <i class="fas fa-download"></i> Export
                    </a>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover table-sm">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Orders</th>
                            <th>Total Spent</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($customers->num_rows > 0): ?>
                            <?php while($customer = $customers->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <?php if ($customer['avatar_url']): ?>
                                        <img src="<?php echo htmlspecialchars($customer['avatar_url']); ?>" 
                                             class="rounded-circle me-2" width="40" height="40">
                                        <?php else: ?>
                                        <div class="rounded-circle bg-light me-2 d-flex align-items-center justify-content-center" 
                                             style="width: 40px; height: 40px;">
                                            <i class="fas fa-user text-muted"></i>
                                        </div>
                                        <?php endif; ?>
                                        <div>
                                            <div class="fw-bold"><?php echo htmlspecialchars($customer['full_name'] ?: $customer['username']); ?></div>
                                            <small class="text-muted">@<?php echo htmlspecialchars($customer['username']); ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="small"><?php echo htmlspecialchars($customer['email']); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($customer['phone']); ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?php echo $customer['order_count']; ?></span>
                                </td>
                                <td>
                                    <span class="fw-bold">$<?php echo number_format($customer['total_spent'] ?? 0, 2); ?></span>
                                </td>
                                <td>
                                    <?php if ($customer['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                    <?php if ($customer['email_verified']): ?>
                                        <span class="badge bg-info">Verified</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">Unverified</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($customer['created_at'])); ?>
                                </td>
                                <td>
                                    <div class="btn-group btn-group-sm">
                                        <a href="customer_view.php?id=<?php echo $customer['id']; ?>" 
                                           class="btn btn-outline-primary" title="View">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="customer_edit.php?id=<?php echo $customer['id']; ?>" 
                                           class="btn btn-outline-secondary" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="?action=toggle_active&id=<?php echo $customer['id']; ?>" 
                                           class="btn btn-outline-<?php echo $customer['is_active'] ? 'warning' : 'success'; ?>" 
                                           title="<?php echo $customer['is_active'] ? 'Deactivate' : 'Activate'; ?>">
                                            <i class="fas fa-power-off"></i>
                                        </a>
                                        <button type="button" class="btn btn-outline-danger" 
                                                onclick="confirmDelete(<?php echo $customer['id']; ?>, '<?php echo htmlspecialchars($customer['username']); ?>')"
                                                title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4">
                                    <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                    <h5>No customers found</h5>
                                    <p class="text-muted">Try changing your filters</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo $status; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">
                            Previous
                        </a>
                    </li>
                    <?php endif; ?>
                    
                    <?php for($i = max(1, $page-2); $i <= min($total_pages, $page+2); $i++): ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo $status; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo $status; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">
                            Next
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Statistics -->
    <div class="row">
        <div class="col-xl-3 col-md-6">
            <div class="card bg-primary text-white mb-4">
                <div class="card-body">
                    <h6 class="card-title">Total Customers</h6>
                    <h2 class="mb-0"><?php echo $total; ?></h2>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card bg-success text-white mb-4">
                <div class="card-body">
                    <h6 class="card-title">Active Customers</h6>
                    <h2 class="mb-0">
                        <?php 
                        $active_stmt = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'customer' AND is_active = TRUE");
                        echo $active_stmt->fetch_row()[0];
                        ?>
                    </h2>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card bg-info text-white mb-4">
                <div class="card-body">
                    <h6 class="card-title">New This Month</h6>
                    <h2 class="mb-0">
                        <?php 
                        $month_stmt = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'customer' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
                        echo $month_stmt->fetch_row()[0];
                        ?>
                    </h2>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card bg-warning text-white mb-4">
                <div class="card-body">
                    <h6 class="card-title">Average Order Value</h6>
                    <h2 class="mb-0">
                        <?php
                        $avg_stmt = $conn->query("SELECT AVG(total_amount) FROM orders WHERE status = 'delivered'");
                        $avg = $avg_stmt->fetch_row()[0];
                        echo $avg ? '$' . number_format($avg, 2) : '$0.00';
                        ?>
                    </h2>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDelete(id, name) {
    if (confirm(`Are you sure you want to delete customer "${name}"? This will deactivate their account.`)) {
        window.location.href = `?action=delete&id=${id}`;
    }
}
</script>

<?php include 'includes/admin_footer.php'; ?>