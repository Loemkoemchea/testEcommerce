<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

requireAdmin();

$page_title = "Admin Dashboard";
$ecommerce = new Ecommerce();
$stats = $ecommerce->getDashboardStats();
$recent_orders = $ecommerce->getRecentOrders(5);

// Get monthly revenue data for chart
$revenue_data = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $stmt = $conn->prepare("SELECT SUM(total_amount) as revenue FROM orders 
                           WHERE DATE_FORMAT(created_at, '%Y-%m') = ? AND status = 'delivered'");
    $stmt->bind_param("s", $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $revenue = $result->fetch_assoc()['revenue'] ?: 0;
    $revenue_data[$month] = $revenue;
}

// Get top selling products
$top_products = $conn->query("
    SELECT p.name, SUM(oi.quantity) as total_sold, p.price
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    JOIN orders o ON oi.order_id = o.id
    WHERE o.status = 'delivered'
    GROUP BY p.id
    ORDER BY total_sold DESC
    LIMIT 5
");

// Get recent customers
$recent_customers = $conn->query("
    SELECT u.username, u.email, u.created_at, COUNT(o.id) as order_count
    FROM users u
    LEFT JOIN orders o ON u.id = o.user_id
    WHERE u.role = 'customer'
    GROUP BY u.id
    ORDER BY u.created_at DESC
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Admin Panel</title>
    <?php include 'includes/admin_header.php'; ?>
</head>
<body class="sb-nav-fixed">
    <?php include 'includes/admin_navbar.php'; ?>
    
    <div id="layoutSidenav">
        <?php include 'includes/admin_sidebar.php'; ?>
        
        <div id="layoutSidenav_content">
            <main>
                <div class="container-fluid px-4">
                    <h1 class="mt-4">Dashboard</h1>
                    <ol class="breadcrumb mb-4">
                        <li class="breadcrumb-item active">Dashboard</li>
                    </ol>
                    
                    <!-- Stats Cards -->
                    <div class="row">
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-primary text-white mb-4">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-title">Total Revenue</h6>
                                            <h2 class="mb-0">$<?php echo number_format($stats['total_revenue'], 2); ?></h2>
                                        </div>
                                        <i class="fas fa-dollar-sign fa-3x opacity-50"></i>
                                    </div>
                                </div>
                                <div class="card-footer d-flex align-items-center justify-content-between">
                                    <a class="small text-white stretched-link" href="orders.php">View Orders</a>
                                    <div class="small text-white"><i class="fas fa-angle-right"></i></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-warning text-white mb-4">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-title">Total Orders</h6>
                                            <h2 class="mb-0"><?php echo number_format($stats['total_orders']); ?></h2>
                                        </div>
                                        <i class="fas fa-shopping-cart fa-3x opacity-50"></i>
                                    </div>
                                </div>
                                <div class="card-footer d-flex align-items-center justify-content-between">
                                    <a class="small text-white stretched-link" href="orders.php">View Details</a>
                                    <div class="small text-white"><i class="fas fa-angle-right"></i></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-success text-white mb-4">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-title">Total Customers</h6>
                                            <h2 class="mb-0"><?php echo number_format($stats['total_customers']); ?></h2>
                                        </div>
                                        <i class="fas fa-users fa-3x opacity-50"></i>
                                    </div>
                                </div>
                                <div class="card-footer d-flex align-items-center justify-content-between">
                                    <a class="small text-white stretched-link" href="customers.php">View Customers</a>
                                    <div class="small text-white"><i class="fas fa-angle-right"></i></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-danger text-white mb-4">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-title">Low Stock</h6>
                                            <h2 class="mb-0"><?php echo number_format($stats['low_stock_products']); ?></h2>
                                        </div>
                                        <i class="fas fa-exclamation-triangle fa-3x opacity-50"></i>
                                    </div>
                                </div>
                                <div class="card-footer d-flex align-items-center justify-content-between">
                                    <a class="small text-white stretched-link" href="products.php?filter=low_stock">View Products</a>
                                    <div class="small text-white"><i class="fas fa-angle-right"></i></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Charts Row -->
                    <div class="row">
                        <div class="col-xl-8">
                            <div class="card mb-4">
                                <div class="card-header">
                                    <i class="fas fa-chart-area me-1"></i>
                                    Monthly Revenue
                                </div>
                                <div class="card-body">
                                    <canvas id="revenueChart" width="100%" height="40"></canvas>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-4">
                            <div class="card mb-4">
                                <div class="card-header">
                                    <i class="fas fa-chart-pie me-1"></i>
                                    Order Status
                                </div>
                                <div class="card-body">
                                    <canvas id="orderStatusChart" width="100%" height="40"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Orders & Top Products -->
                    <div class="row">
                        <div class="col-xl-6">
                            <div class="card mb-4">
                                <div class="card-header">
                                    <i class="fas fa-table me-1"></i>
                                    Recent Orders
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Order #</th>
                                                    <th>Customer</th>
                                                    <th>Amount</th>
                                                    <th>Status</th>
                                                    <th>Date</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php while($order = $recent_orders->fetch_assoc()): ?>
                                                <tr>
                                                    <td><a href="order_view.php?id=<?php echo $order['id']; ?>"><?php echo $order['order_number']; ?></a></td>
                                                    <td><?php echo $order['username'] ?: $order['guest_name']; ?></td>
                                                    <td>$<?php echo number_format($order['total_amount'], 2); ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php 
                                                            switch($order['status']) {
                                                                case 'pending': echo 'warning'; break;
                                                                case 'processing': echo 'info'; break;
                                                                case 'shipped': echo 'primary'; break;
                                                                case 'delivered': echo 'success'; break;
                                                                default: echo 'secondary';
                                                            }
                                                        ?>">
                                                            <?php echo ucfirst($order['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo date('M d', strtotime($order['created_at'])); ?></td>
                                                </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-xl-6">
                            <div class="card mb-4">
                                <div class="card-header">
                                    <i class="fas fa-chart-bar me-1"></i>
                                    Top Selling Products
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Product</th>
                                                    <th>Sold</th>
                                                    <th>Revenue</th>
                                                    <th>Stock</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php while($product = $top_products->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars(substr($product['name'], 0, 30)) . '...'; ?></td>
                                                    <td><?php echo $product['total_sold']; ?></td>
                                                    <td>$<?php echo number_format($product['total_sold'] * $product['price'], 2); ?></td>
                                                    <td>
                                                        <?php 
                                                        $stock_stmt = $conn->prepare("SELECT stock_quantity FROM products WHERE name = ?");
                                                        $stock_stmt->bind_param("s", $product['name']);
                                                        $stock_stmt->execute();
                                                        $stock = $stock_stmt->get_result()->fetch_assoc()['stock_quantity'];
                                                        $class = $stock <= 5 ? 'text-danger' : ($stock <= 10 ? 'text-warning' : 'text-success');
                                                        ?>
                                                        <span class="<?php echo $class; ?>"><?php echo $stock; ?></span>
                                                    </td>
                                                </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Customers -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <i class="fas fa-users me-1"></i>
                            Recent Customers
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <?php while($customer = $recent_customers->fetch_assoc()): ?>
                                <div class="col-xl-3 col-md-6 mb-4">
                                    <div class="card border-start border-primary border-4 h-100 py-2">
                                        <div class="card-body">
                                            <div class="row no-gutters align-items-center">
                                                <div class="col mr-2">
                                                    <div class="text-xs fw-bold text-primary text-uppercase mb-1">
                                                        <?php echo htmlspecialchars($customer['username']); ?>
                                                    </div>
                                                    <div class="h6 mb-0 fw-bold text-gray-800"><?php echo $customer['email']; ?></div>
                                                    <div class="text-xs text-muted">
                                                        Joined: <?php echo date('M d, Y', strtotime($customer['created_at'])); ?><br>
                                                        Orders: <?php echo $customer['order_count']; ?>
                                                    </div>
                                                </div>
                                                <div class="col-auto">
                                                    <i class="fas fa-user fa-2x text-gray-300"></i>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
            
            <?php include 'includes/admin_footer.php'; ?>
        </div>
    </div>
    
    <!-- JavaScript for Charts -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    // Revenue Chart
    const revenueCtx = document.getElementById('revenueChart').getContext('2d');
    const revenueChart = new Chart(revenueCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_keys($revenue_data)); ?>,
            datasets: [{
                label: 'Revenue ($)',
                data: <?php echo json_encode(array_values($revenue_data)); ?>,
                borderColor: 'rgb(75, 192, 192)',
                backgroundColor: 'rgba(75, 192, 192, 0.2)',
                tension: 0.1,
                fill: true
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    display: true
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '$' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
    
    // Order Status Chart
    const statusCtx = document.getElementById('orderStatusChart').getContext('2d');
    const statusChart = new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'],
            datasets: [{
                data: [
                    <?php echo $conn->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetch_row()[0]; ?>,
                    <?php echo $conn->query("SELECT COUNT(*) FROM orders WHERE status = 'processing'")->fetch_row()[0]; ?>,
                    <?php echo $conn->query("SELECT COUNT(*) FROM orders WHERE status = 'shipped'")->fetch_row()[0]; ?>,
                    <?php echo $conn->query("SELECT COUNT(*) FROM orders WHERE status = 'delivered'")->fetch_row()[0]; ?>,
                    <?php echo $conn->query("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'")->fetch_row()[0]; ?>
                ],
                backgroundColor: [
                    'rgb(255, 205, 86)',
                    'rgb(54, 162, 235)',
                    'rgb(153, 102, 255)',
                    'rgb(75, 192, 192)',
                    'rgb(255, 99, 132)'
                ]
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom',
                }
            }
        }
    });
    </script>
</body>
</html>