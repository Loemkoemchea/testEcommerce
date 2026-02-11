<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';

if (!isLoggedIn() && empty($_SESSION['temp_cart'])) {
    header('Location: ../index.php');
    exit();
}

$page_title = "Shopping Cart";
require_once '../includes/header.php';

// Handle cart updates
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_cart'])) {
        foreach ($_POST['quantity'] as $product_id => $quantity) {
            if ($quantity <= 0) {
                // Remove item
                if (isLoggedIn()) {
                    $stmt = $conn->prepare("DELETE FROM cart WHERE user_id = ? AND product_id = ?");
                    $stmt->bind_param("ii", $_SESSION['user_id'], $product_id);
                    $stmt->execute();
                } else {
                    unset($_SESSION['temp_cart'][$product_id]);
                }
            } else {
                // Update quantity
                if (isLoggedIn()) {
                    $stmt = $conn->prepare("UPDATE cart SET quantity = ? WHERE user_id = ? AND product_id = ?");
                    $stmt->bind_param("iii", $quantity, $_SESSION['user_id'], $product_id);
                    $stmt->execute();
                } else {
                    $_SESSION['temp_cart'][$product_id] = $quantity;
                }
            }
        }
    } elseif (isset($_POST['remove_item'])) {
        $product_id = $_POST['product_id'];
        if (isLoggedIn()) {
            $stmt = $conn->prepare("DELETE FROM cart WHERE user_id = ? AND product_id = ?");
            $stmt->bind_param("ii", $_SESSION['user_id'], $product_id);
            $stmt->execute();
        } else {
            unset($_SESSION['temp_cart'][$product_id]);
        }
    }
}

// Get cart items
$cart_items = [];
$subtotal = 0;
$shipping = 0;
$tax_rate = 0.08; // 8% tax

if (isLoggedIn()) {
    $result = getCartItems();
    while ($item = $result->fetch_assoc()) {
        $cart_items[] = $item;
        $subtotal += $item['price'] * $item['quantity'];
    }
} else {
    foreach ($_SESSION['temp_cart'] as $product_id => $quantity) {
        $product = getProduct($product_id);
        if ($product) {
            $product['quantity'] = $quantity;
            $cart_items[] = $product;
            $subtotal += $product['price'] * $quantity;
        }
    }
}

$tax = $subtotal * $tax_rate;
$shipping = ($subtotal > 50) ? 0 : 5.99; // Free shipping over $50
$total = $subtotal + $tax + $shipping;
?>

<div class="container">
    <h1 class="mb-4">Shopping Cart</h1>
    
    <?php if (empty($cart_items)): ?>
        <div class="alert alert-info">
            Your cart is empty. <a href="../products/">Continue Shopping</a>
        </div>
    <?php else: ?>
        <form method="POST" action="">
            <div class="row">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-body">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Price</th>
                                        <th>Quantity</th>
                                        <th>Total</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cart_items as $item): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <img src="<?php echo $item['image_url'] ?: 'https://via.placeholder.com/80x80'; ?>" 
                                                     class="img-thumbnail me-3" style="width: 80px; height: 80px;">
                                                <div>
                                                    <h6 class="mb-0"><?php echo htmlspecialchars($item['name']); ?></h6>
                                                    <small class="text-muted">SKU: <?php echo $item['id']; ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo formatPrice($item['price']); ?></td>
                                        <td>
                                            <input type="number" name="quantity[<?php echo $item['id']; ?>]" 
                                                   value="<?php echo $item['quantity']; ?>" min="1" max="10" 
                                                   class="form-control" style="width: 80px;">
                                        </td>
                                        <td><?php echo formatPrice($item['price'] * $item['quantity']); ?></td>
                                        <td>
                                            <button type="submit" name="remove_item" value="1" 
                                                    class="btn btn-danger btn-sm" onclick="return confirm('Remove this item?')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                            <input type="hidden" name="product_id" value="<?php echo $item['id']; ?>">
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <div class="d-flex justify-content-between">
                                <a href="../products/" class="btn btn-outline-primary">
                                    <i class="fas fa-arrow-left"></i> Continue Shopping
                                </a>
                                <button type="submit" name="update_cart" class="btn btn-primary">
                                    <i class="fas fa-sync"></i> Update Cart
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">Order Summary</h5>
                            <table class="table">
                                <tr>
                                    <td>Subtotal</td>
                                    <td class="text-end"><?php echo formatPrice($subtotal); ?></td>
                                </tr>
                                <tr>
                                    <td>Tax (8%)</td>
                                    <td class="text-end"><?php echo formatPrice($tax); ?></td>
                                </tr>
                                <tr>
                                    <td>Shipping</td>
                                    <td class="text-end">
                                        <?php if ($shipping == 0): ?>
                                            <span class="text-success">FREE</span>
                                        <?php else: ?>
                                            <?php echo formatPrice($shipping); ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr class="table-active">
                                    <th>Total</th>
                                    <th class="text-end"><?php echo formatPrice($total); ?></th>
                                </tr>
                            </table>
                            <div class="d-grid gap-2">
                                <?php if (isLoggedIn()): ?>
                                    <a href="../checkout/" class="btn btn-success btn-lg">
                                        <i class="fas fa-lock"></i> Proceed to Checkout
                                    </a>
                                <?php else: ?>
                                    <a href="../account/login.php?redirect=checkout" class="btn btn-warning btn-lg">
                                        <i class="fas fa-sign-in-alt"></i> Login to Checkout
                                    </a>
                                    <a href="../account/register.php" class="btn btn-outline-primary">
                                        Create Account
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($subtotal < 50): ?>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-shipping-fast"></i> Add <?php echo formatPrice(50 - $subtotal); ?> more to get FREE shipping!
                        </div>
                    <?php else: ?>
                        <div class="alert alert-success mt-3">
                            <i class="fas fa-check-circle"></i> Congratulations! You get FREE shipping!
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>