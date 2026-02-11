<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

requireAdmin();

$order_id = $_GET['id'] ?? 0;
if (!$order_id) {
    header('Location: orders.php');
    exit();
}

// Get order details
$stmt = $conn->prepare("SELECT o.*, u.username, u.email, u.phone, u.full_name 
                       FROM orders o
                       LEFT JOIN users u ON o.user_id = u.id
                       WHERE o.id = ?");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
    header('Location: orders.php');
    exit();
}

// Get order items
$items_stmt = $conn->prepare("SELECT oi.*, p.name, p.sku, p.image_url 
                             FROM order_items oi
                             LEFT JOIN products p ON oi.product_id = p.id
                             WHERE oi.order_id = ?");
$items_stmt->bind_param("i", $order_id);
$items_stmt->execute();
$order_items = $items_stmt->get_result();

// Get order history
$history_stmt = $conn->prepare("SELECT * FROM order_history WHERE order_id = ? ORDER BY created_at DESC");
$history_stmt->bind_param("i", $order_id);
$history_stmt->execute();
$order_history = $history_stmt->get_result();

// Handle status update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $tracking_number = $_POST['tracking_number'] ?? '';
    $admin_notes = $_POST['admin_notes'] ?? '';
    
    $stmt = $conn->prepare("UPDATE orders SET status = ?, tracking_number = ?, admin_notes = ? WHERE id = ?");
    $stmt->bind_param("sssi", $new_status, $tracking_number, $admin_notes, $order_id);
    
    if ($stmt->execute()) {
        // Log status change
        $history_stmt = $conn->prepare("INSERT INTO order_history (order_id, status, notes, created_by) VALUES (?, ?, ?, ?)");
        $history_stmt->bind_param("issi", $order_id, $new_status, $admin_notes, $_SESSION['user_id']);
        $history_stmt->execute();
        
        // Send notification if shipped
        if ($new_status == 'shipped' && !empty($tracking_number)) {
            $this->sendShippingNotification($order_id, $tracking_number);
        }
        
        $_SESSION['success'] = "Order status updated";
        header("Location: order_view.php?id=$order_id");
        exit();
    }
}

$page_title = "Order #" . $order['order_number'];
include 'includes/admin_header.php';
?>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4">Order #<?php echo $order['order_number']; ?></h1>
        <div>
            <a href="orders.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> Back to Orders
            </a>
            <button class="btn btn-outline-primary" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </div>
    
    <div class="row">
        <!-- Order Summary -->
        <div class="col-xl-8">
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-shopping-bag me-1"></i>
                    Order Items (<?php echo $order_items->num_rows; ?>)
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>SKU</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($item = $order_items->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <?php if ($item['image_url']): ?>
                                            <img src="<?php echo $item['image_url']; ?>" class="rounded me-2" width="50" height="50">
                                            <?php endif; ?>
                                            <div>
                                                <div class="fw-bold"><?php echo htmlspecialchars($item['name']); ?></div>
                                                <small class="text-muted">ID: <?php echo $item['product_id']; ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo $item['sku']; ?></td>
                                    <td>$<?php echo number_format($item['price'], 2); ?></td>
                                    <td><?php echo $item['quantity']; ?></td>
                                    <td class="fw-bold">$<?php echo number_format($item['total_price'], 2); ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4" class="text-end"><strong>Subtotal:</strong></td>
                                    <td><strong>$<?php echo number_format($order['subtotal'], 2); ?></strong></td>
                                </tr>
                                <tr>
                                    <td colspan="4" class="text-end"><strong>Tax:</strong></td>
                                    <td><strong>$<?php echo number_format($order['tax_amount'], 2); ?></strong></td>
                                </tr>
                                <tr>
                                    <td colspan="4" class="text-end"><strong>Shipping:</strong></td>
                                    <td><strong>$<?php echo number_format($order['shipping_amount'], 2); ?></strong></td>
                                </tr>
                                <?php if ($order['discount_amount'] > 0): ?>
                                <tr>
                                    <td colspan="4" class="text-end"><strong>Discount:</strong></td>
                                    <td><strong class="text-danger">-$<?php echo number_format($order['discount_amount'], 2); ?></strong></td>
                                </tr>
                                <?php endif; ?>
                                <tr class="table-active">
                                    <td colspan="4" class="text-end"><strong>Total:</strong></td>
                                    <td><strong>$<?php echo number_format($order['total_amount'], 2); ?></strong></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Order History -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-history me-1"></i>
                    Order History
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php if ($order_history->num_rows > 0): ?>
                            <?php while($history = $order_history->fetch_assoc()): ?>
                            <div class="timeline-item mb-3">
                                <div class="timeline-badge bg-<?php echo getStatusColor($history['status']); ?>"></div>
                                <div class="timeline-content">
                                    <h6 class="mb-1"><?php echo ucfirst($history['status']); ?></h6>
                                    <p class="text-muted mb-1"><?php echo $history['notes']; ?></p>
                                    <small class="text-muted"><?php echo date('M d, Y H:i', strtotime($history['created_at'])); ?></small>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <p class="text-muted">No history available</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Order Details Sidebar -->
        <div class="col-xl-4">
            <!-- Order Status Update -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-edit me-1"></i>
                    Update Status
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="pending" <?php echo $order['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="confirmed" <?php echo $order['status'] == 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                <option value="processing" <?php echo $order['status'] == 'processing' ? 'selected' : ''; ?>>Processing</option>
                                <option value="shipped" <?php echo $order['status'] == 'shipped' ? 'selected' : ''; ?>>Shipped</option>
                                <option value="delivered" <?php echo $order['status'] == 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                                <option value="cancelled" <?php echo $order['status'] == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tracking Number</label>
                            <input type="text" name="tracking_number" class="form-control" 
                                   value="<?php echo htmlspecialchars($order['tracking_number'] ?? ''); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Admin Notes</label>
                            <textarea name="admin_notes" class="form-control" rows="3"></textarea>
                        </div>
                        <button type="submit" name="update_status" class="btn btn-primary w-100">
                            <i class="fas fa-save"></i> Update Status
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Customer Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-user me-1"></i>
                    Customer Information
                </div>
                <div class="card-body">
                    <?php if ($order['user_id']): ?>
                        <h6><?php echo htmlspecialchars($order['full_name']); ?></h6>
                        <p class="mb-1">
                            <i class="fas fa-envelope me-1"></i>
                            <?php echo htmlspecialchars($order['email']); ?>
                        </p>
                        <p class="mb-1">
                            <i class="fas fa-phone me-1"></i>
                            <?php echo htmlspecialchars($order['phone']); ?>
                        </p>
                        <p class="mb-0">
                            <i class="fas fa-id-card me-1"></i>
                            User ID: <?php echo $order['user_id']; ?>
                        </p>
                    <?php else: ?>
                        <h6>Guest Checkout</h6>
                        <p class="mb-1"><?php echo htmlspecialchars($order['guest_name']); ?></p>
                        <p class="mb-0"><?php echo htmlspecialchars($order['guest_email']); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Shipping Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-truck me-1"></i>
                    Shipping Information
                </div>
                <div class="card-body">
                    <?php 
                    $shipping_address = json_decode($order['shipping_address'], true);
                    if ($shipping_address):
                    ?>
                        <p class="mb-1"><strong><?php echo htmlspecialchars($shipping_address['name'] ?? ''); ?></strong></p>
                        <p class="mb-1"><?php echo htmlspecialchars($shipping_address['address'] ?? ''); ?></p>
                        <p class="mb-1">
                            <?php echo htmlspecialchars($shipping_address['city'] ?? ''); ?>,
                            <?php echo htmlspecialchars($shipping_address['state'] ?? ''); ?>
                            <?php echo htmlspecialchars($shipping_address['zip'] ?? ''); ?>
                        </p>
                        <p class="mb-0"><?php echo htmlspecialchars($shipping_address['country'] ?? ''); ?></p>
                        <p class="mb-0">
                            <i class="fas fa-phone me-1"></i>
                            <?php echo htmlspecialchars($shipping_address['phone'] ?? ''); ?>
                        </p>
                    <?php else: ?>
                        <p class="text-muted">No shipping information</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Payment Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-credit-card me-1"></i>
                    Payment Information
                </div>
                <div class="card-body">
                    <p class="mb-1">
                        <strong>Method:</strong> 
                        <?php echo ucfirst($order['payment_method']); ?>
                    </p>
                    <p class="mb-1">
                        <strong>Status:</strong>
                        <span class="badge bg-<?php echo $order['payment_status'] == 'paid' ? 'success' : 'warning'; ?>">
                            <?php echo ucfirst($order['payment_status']); ?>
                        </span>
                    </p>
                    <?php if ($order['payment_id']): ?>
                        <p class="mb-1">
                            <strong>Payment ID:</strong>
                            <?php echo $order['payment_id']; ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($order['coupon_code']): ?>
                        <p class="mb-0">
                            <strong>Coupon:</strong>
                            <span class="badge bg-info"><?php echo $order['coupon_code']; ?></span>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.timeline {
    position: relative;
    padding-left: 20px;
}
.timeline:before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #dee2e6;
}
.timeline-item {
    position: relative;
}
.timeline-badge {
    position: absolute;
    left: -24px;
    top: 0;
    width: 10px;
    height: 10px;
    border-radius: 50%;
}
.timeline-content {
    margin-left: 10px;
}
</style>

<?php
function getStatusColor($status) {
    switch($status) {
        case 'pending': return 'warning';
        case 'confirmed': return 'info';
        case 'processing': return 'primary';
        case 'shipped': return 'secondary';
        case 'delivered': return 'success';
        case 'cancelled': return 'danger';
        default: return 'secondary';
    }
}
?>

<?php include 'includes/admin_footer.php'; ?>