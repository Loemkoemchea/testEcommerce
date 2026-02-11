<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

if (!isLoggedIn()) {
    header('Location: ../account/login.php?redirect=checkout');
    exit();
}

// Check if cart is empty
$user_id = $_SESSION['user_id'];
$cart_stmt = $conn->prepare("SELECT COUNT(*) FROM cart WHERE user_id = ?");
$cart_stmt->bind_param("i", $user_id);
$cart_stmt->execute();
if ($cart_stmt->get_result()->fetch_row()[0] == 0) {
    header('Location: ../cart/');
    exit();
}

// Get shipping information from session
$shipping_info = $_SESSION['checkout_shipping'] ?? null;
if (!$shipping_info) {
    header('Location: index.php');
    exit();
}

// Calculate totals
$ecommerce = new Ecommerce();
$subtotal = $ecommerce->getCartTotal($user_id, null);
$tax_rate = $ecommerce->getSetting('tax_rate', 8);
$tax_amount = $subtotal * ($tax_rate / 100);
$shipping_amount = $ecommerce->calculateShipping($shipping_info['method'], $subtotal, $shipping_info['address']);
$total = $subtotal + $tax_amount + $shipping_amount;

// Handle coupon application
$coupon_error = '';
$coupon_success = '';
$discount_amount = 0;
$coupon_code = $_SESSION['coupon_code'] ?? '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['apply_coupon'])) {
        $coupon_code = trim($_POST['coupon_code']);
        
        if ($coupon_code) {
            $coupon_stmt = $conn->prepare("SELECT * FROM coupons WHERE code = ? AND is_active = TRUE 
                                          AND (valid_from IS NULL OR valid_from <= NOW())
                                          AND (valid_to IS NULL OR valid_to >= NOW())
                                          AND (usage_limit IS NULL OR usage_limit > 0)");
            $coupon_stmt->bind_param("s", $coupon_code);
            $coupon_stmt->execute();
            $coupon = $coupon_stmt->get_result()->fetch_assoc();
            
            if ($coupon) {
                // Check if user already used this coupon
                $usage_stmt = $conn->prepare("SELECT COUNT(*) FROM coupon_usage WHERE coupon_id = ? AND user_id = ?");
                $usage_stmt->bind_param("ii", $coupon['id'], $user_id);
                $usage_stmt->execute();
                $usage_count = $usage_stmt->get_result()->fetch_row()[0];
                
                if ($usage_count >= $coupon['per_user_limit']) {
                    $coupon_error = "You have already used this coupon";
                } elseif ($subtotal < $coupon['minimum_cart_amount']) {
                    $coupon_error = "Minimum cart amount is $" . number_format($coupon['minimum_cart_amount'], 2);
                } else {
                    // Calculate discount
                    switch ($coupon['discount_type']) {
                        case 'percentage':
                            $discount_amount = $subtotal * ($coupon['discount_value'] / 100);
                            if ($coupon['maximum_discount_amount'] && $discount_amount > $coupon['maximum_discount_amount']) {
                                $discount_amount = $coupon['maximum_discount_amount'];
                            }
                            break;
                        case 'fixed_amount':
                            $discount_amount = $coupon['discount_value'];
                            break;
                        case 'free_shipping':
                            $discount_amount = $shipping_amount;
                            break;
                    }
                    
                    $total -= $discount_amount;
                    $_SESSION['coupon_code'] = $coupon_code;
                    $_SESSION['discount_amount'] = $discount_amount;
                    $coupon_success = "Coupon applied successfully!";
                }
            } else {
                $coupon_error = "Invalid coupon code";
            }
        }
    }
    
    if (isset($_POST['remove_coupon'])) {
        unset($_SESSION['coupon_code']);
        unset($_SESSION['discount_amount']);
        $coupon_code = '';
        $discount_amount = 0;
    }
    
    if (isset($_POST['place_order'])) {
        // Store payment info in session
        $_SESSION['checkout_payment'] = [
            'method' => $_POST['payment_method'],
            'card_name' => $_POST['card_name'] ?? '',
            'card_number' => $_POST['card_number'] ?? '',
            'card_expiry' => $_POST['card_expiry'] ?? '',
            'card_cvv' => $_POST['card_cvv'] ?? ''
        ];
        
        // Redirect to process payment
        header('Location: process.php');
        exit();
    }
}

$page_title = "Payment";
require_once '../includes/header.php';
?>

<div class="container py-5">
    <!-- Checkout Steps -->
    <div class="row mb-5">
        <div class="col-12">
            <div class="steps">
                <div class="step completed">
                    <div class="step-circle">1</div>
                    <div class="step-label">Cart</div>
                </div>
                <div class="step completed">
                    <div class="step-circle">2</div>
                    <div class="step-label">Shipping</div>
                </div>
                <div class="step active">
                    <div class="step-circle">3</div>
                    <div class="step-label">Payment</div>
                </div>
                <div class="step">
                    <div class="step-circle">4</div>
                    <div class="step-label">Confirmation</div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Payment Form -->
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header">
                    <h4 class="mb-0"><i class="fas fa-credit-card me-2"></i> Payment Method</h4>
                </div>
                <div class="card-body">
                    <form method="POST" id="paymentForm">
                        <div class="mb-4">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="payment_method" 
                                       id="credit_card" value="credit_card" checked>
                                <label class="form-check-label" for="credit_card">
                                    <i class="far fa-credit-card me-2"></i> Credit/Debit Card
                                </label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="payment_method" 
                                       id="paypal" value="paypal">
                                <label class="form-check-label" for="paypal">
                                    <i class="fab fa-paypal me-2"></i> PayPal
                                </label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="payment_method" 
                                       id="cod" value="cod">
                                <label class="form-check-label" for="cod">
                                    <i class="fas fa-money-bill-wave me-2"></i> Cash on Delivery
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="payment_method" 
                                       id="bank_transfer" value="bank_transfer">
                                <label class="form-check-label" for="bank_transfer">
                                    <i class="fas fa-university me-2"></i> Bank Transfer
                                </label>
                            </div>
                        </div>
                        
                        <!-- Credit Card Details (shown when selected) -->
                        <div id="creditCardFields" class="payment-fields">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Name on Card</label>
                                    <input type="text" class="form-control" name="card_name" 
                                           placeholder="John Doe">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Card Number</label>
                                    <input type="text" class="form-control" name="card_number" 
                                           placeholder="1234 5678 9012 3456" maxlength="19">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Expiry Date</label>
                                    <input type="text" class="form-control" name="card_expiry" 
                                           placeholder="MM/YY" maxlength="5">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">CVV</label>
                                    <input type="text" class="form-control" name="card_cvv" 
                                           placeholder="123" maxlength="4">
                                </div>
                            </div>
                        </div>
                        
                        <!-- PayPal Info -->
                        <div id="paypalFields" class="payment-fields" style="display: none;">
                            <div class="alert alert-info">
                                <p>You will be redirected to PayPal to complete your payment.</p>
                                <p><i class="fab fa-paypal me-2"></i> Pay securely with PayPal</p>
                            </div>
                        </div>
                        
                        <!-- COD Info -->
                        <div id="codFields" class="payment-fields" style="display: none;">
                            <div class="alert alert-warning">
                                <p>Pay with cash when your order is delivered.</p>
                                <p><i class="fas fa-info-circle me-2"></i> Additional $2.00 fee applies</p>
                            </div>
                        </div>
                        
                        <!-- Bank Transfer Info -->
                        <div id="bankTransferFields" class="payment-fields" style="display: none;">
                            <div class="alert alert-info">
                                <h6>Bank Transfer Details:</h6>
                                <p><strong>Bank:</strong> Example Bank</p>
                                <p><strong>Account Name:</strong> E-Shop Store</p>
                                <p><strong>Account Number:</strong> 1234 5678 9012</p>
                                <p><strong>Routing Number:</strong> 021000021</p>
                                <p class="mb-0">Please include your order number as reference.</p>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Shipping Address Review -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-shipping-fast me-2"></i> Shipping Information</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Shipping Address</h6>
                            <p class="mb-1"><strong><?php echo htmlspecialchars($shipping_info['address']['name']); ?></strong></p>
                            <p class="mb-1"><?php echo htmlspecialchars($shipping_info['address']['address']); ?></p>
                            <p class="mb-1">
                                <?php echo htmlspecialchars($shipping_info['address']['city']); ?>,
                                <?php echo htmlspecialchars($shipping_info['address']['state']); ?>
                                <?php echo htmlspecialchars($shipping_info['address']['zip']); ?>
                            </p>
                            <p class="mb-0"><?php echo htmlspecialchars($shipping_info['address']['country']); ?></p>
                            <p class="mb-0">
                                <i class="fas fa-phone me-1"></i>
                                <?php echo htmlspecialchars($shipping_info['address']['phone']); ?>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <h6>Shipping Method</h6>
                            <p class="mb-2">
                                <strong><?php echo ucfirst($shipping_info['method']); ?> Shipping</strong>
                            </p>
                            <p class="mb-0">
                                Estimated delivery: 
                                <?php 
                                $delivery_days = $shipping_info['method'] == 'express' ? '1-2' : '3-5';
                                echo $delivery_days . ' business days';
                                ?>
                            </p>
                        </div>
                    </div>
                    <div class="mt-3">
                        <a href="index.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-edit me-1"></i> Change Shipping
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Order Summary -->
        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Order Summary</h5>
                </div>
                <div class="card-body">
                    <!-- Order Items -->
                    <div class="order-items mb-3">
                        <?php
                        $cart_items = $ecommerce->getCart($user_id, null);
                        while ($item = $cart_items->fetch_assoc()):
                        ?>
                        <div class="order-item d-flex justify-content-between mb-2">
                            <div>
                                <div class="fw-bold"><?php echo htmlspecialchars($item['name']); ?></div>
                                <small class="text-muted">Qty: <?php echo $item['quantity']; ?></small>
                            </div>
                            <div>$<?php echo number_format($item['final_price'] * $item['quantity'], 2); ?></div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                    
                    <!-- Coupon Section -->
                    <div class="coupon-section mb-3">
                        <?php if ($coupon_success): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <?php echo $coupon_success; ?>
                                <button type="submit" name="remove_coupon" class="btn-close"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($coupon_error): ?>
                            <div class="alert alert-danger"><?php echo $coupon_error; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" class="input-group">
                            <input type="text" class="form-control" name="coupon_code" 
                                   placeholder="Coupon code" value="<?php echo htmlspecialchars($coupon_code); ?>">
                            <button type="submit" name="apply_coupon" class="btn btn-outline-primary">
                                Apply
                            </button>
                        </form>
                    </div>
                    
                    <!-- Totals -->
                    <div class="totals">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Subtotal</span>
                            <span>$<?php echo number_format($subtotal, 2); ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Tax (<?php echo $tax_rate; ?>%)</span>
                            <span>$<?php echo number_format($tax_amount, 2); ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Shipping</span>
                            <span>
                                <?php if ($shipping_amount == 0): ?>
                                    <span class="text-success">FREE</span>
                                <?php else: ?>
                                    $<?php echo number_format($shipping_amount, 2); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php if ($discount_amount > 0): ?>
                        <div class="d-flex justify-content-between mb-2 text-success">
                            <span>Discount</span>
                            <span>-$<?php echo number_format($discount_amount, 2); ?></span>
                        </div>
                        <?php endif; ?>
                        <hr>
                        <div class="d-flex justify-content-between mb-3">
                            <strong>Total</strong>
                            <strong class="h5">$<?php echo number_format($total, 2); ?></strong>
                        </div>
                    </div>
                    
                    <!-- Place Order Button -->
                    <form method="POST">
                        <button type="submit" name="place_order" class="btn btn-success btn-lg w-100">
                            <i class="fas fa-lock me-2"></i> Place Order
                        </button>
                        <p class="text-center small mt-2 text-muted">
                            By placing your order, you agree to our 
                            <a href="/terms.php">Terms & Conditions</a>
                        </p>
                    </form>
                </div>
            </div>
            
            <!-- Security Info -->
            <div class="card">
                <div class="card-body text-center">
                    <i class="fas fa-shield-alt fa-2x text-success mb-3"></i>
                    <h6>Secure Checkout</h6>
                    <p class="small text-muted mb-2">
                        <i class="fas fa-lock me-1"></i> 256-bit SSL Encryption
                    </p>
                    <p class="small text-muted mb-2">
                        <i class="fas fa-credit-card me-1"></i> Your payment information is secure
                    </p>
                    <p class="small text-muted mb-0">
                        <i class="fas fa-user-shield me-1"></i> We never store your card details
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.steps {
    display: flex;
    justify-content: space-between;
    position: relative;
}
.steps:before {
    content: '';
    position: absolute;
    top: 15px;
    left: 0;
    right: 0;
    height: 2px;
    background: #dee2e6;
    z-index: 1;
}
.step {
    position: relative;
    z-index: 2;
    text-align: center;
    flex: 1;
}
.step-circle {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: #dee2e6;
    color: #6c757d;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 10px;
    font-weight: bold;
}
.step.active .step-circle {
    background: #0d6efd;
    color: white;
}
.step.completed .step-circle {
    background: #198754;
    color: white;
}
.step-label {
    font-size: 14px;
    color: #6c757d;
}
.step.active .step-label {
    color: #0d6efd;
    font-weight: bold;
}
.step.completed .step-label {
    color: #198754;
}
.payment-fields {
    padding: 20px;
    border: 1px solid #dee2e6;
    border-radius: 5px;
    margin-top: 20px;
}
</style>

<script>
// Show/hide payment fields based on selected method
document.querySelectorAll('input[name="payment_method"]').forEach(radio => {
    radio.addEventListener('change', function() {
        // Hide all fields
        document.querySelectorAll('.payment-fields').forEach(field => {
            field.style.display = 'none';
        });
        
        // Show selected field
        const fieldId = this.id + 'Fields';
        const field = document.getElementById(fieldId);
        if (field) {
            field.style.display = 'block';
        }
    });
});

// Format card number
document.querySelector('input[name="card_number"]')?.addEventListener('input', function(e) {
    let value = e.target.value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
    let formatted = '';
    for (let i = 0; i < value.length; i++) {
        if (i > 0 && i % 4 == 0) {
            formatted += ' ';
        }
        formatted += value[i];
    }
    e.target.value = formatted.substring(0, 19);
});

// Format expiry date
document.querySelector('input[name="card_expiry"]')?.addEventListener('input', function(e) {
    let value = e.target.value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
    if (value.length >= 2) {
        value = value.substring(0, 2) + '/' + value.substring(2, 4);
    }
    e.target.value = value.substring(0, 5);
});

// Format CVV
document.querySelector('input[name="card_cvv"]')?.addEventListener('input', function(e) {
    e.target.value = e.target.value.replace(/[^0-9]/gi, '').substring(0, 4);
});

// Validate form before submission
document.querySelector('button[name="place_order"]')?.addEventListener('click', function(e) {
    const form = document.getElementById('paymentForm');
    const paymentMethod = document.querySelector('input[name="payment_method"]:checked').value;
    
    if (paymentMethod === 'credit_card') {
        const required = ['card_name', 'card_number', 'card_expiry', 'card_cvv'];
        let isValid = true;
        
        required.forEach(field => {
            const input = document.querySelector(`[name="${field}"]`);
            if (!input.value.trim()) {
                isValid = false;
                input.classList.add('is-invalid');
            } else {
                input.classList.remove('is-invalid');
            }
        });
        
        if (!isValid) {
            e.preventDefault();
            alert('Please fill in all credit card details');
        }
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>