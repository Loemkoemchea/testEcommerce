<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';
require_once '../includes/stripe_payment.php';

if (!isLoggedIn()) {
    header('Location: ../account/login.php?redirect=checkout');
    exit();
}

$user_id = $_SESSION['user_id'];
$ecommerce = new Ecommerce();
$stripe = new StripePayment();

// Check for required session data
if (!isset($_SESSION['checkout_shipping']) || !isset($_SESSION['checkout_payment'])) {
    header('Location: index.php');
    exit();
}

$shipping_info = $_SESSION['checkout_shipping'];
$payment_info = $_SESSION['checkout_payment'];

// Get cart items
$cart_items = $ecommerce->getCart($user_id, null);
$cart_data = [];
$subtotal = 0;

while ($item = $cart_items->fetch_assoc()) {
    $cart_data[] = [
        'id' => $item['product_id'],
        'name' => $item['name'],
        'price' => $item['final_price'],
        'quantity' => $item['quantity'],
        'image' => $item['image']
    ];
    $subtotal += $item['final_price'] * $item['quantity'];
}

if (empty($cart_data)) {
    header('Location: ../cart/');
    exit();
}

// Calculate totals
$tax_rate = $ecommerce->getSetting('tax_rate', 8);
$tax_amount = $subtotal * ($tax_rate / 100);
$shipping_amount = $ecommerce->calculateShipping($shipping_info['method'], $subtotal, $shipping_info['address']);
$discount_amount = $_SESSION['discount_amount'] ?? 0;
$total = $subtotal + $tax_amount + $shipping_amount - $discount_amount;

// Process payment based on method
switch ($payment_info['method']) {
    case 'credit_card':
        // Process via Stripe
        $metadata = [
            'order_id' => 'temp', // Will be updated after order creation
            'user_id' => $user_id,
            'customer_email' => $_SESSION['user_email']
        ];
        
        $payment_result = $stripe->createPaymentIntent($total, 'usd', $metadata);
        
        if ($payment_result['success']) {
            // Store payment intent ID in session
            $_SESSION['payment_intent_id'] = $payment_result['payment_intent_id'];
            $_SESSION['payment_client_secret'] = $payment_result['client_secret'];
            
            // Create order first (with pending status)
            $order_result = $ecommerce->createOrder([
                'user_id' => $user_id,
                'session_id' => session_id(),
                'shipping_address' => json_encode($shipping_info['address']),
                'billing_address' => json_encode($shipping_info['address']), // Same as shipping for now
                'shipping_method' => $shipping_info['method'],
                'payment_method' => 'stripe',
                'coupon_code' => $_SESSION['coupon_code'] ?? null,
                'notes' => $_POST['notes'] ?? ''
            ]);
            
            if ($order_result['success']) {
                // Update payment intent metadata with real order ID
                $update_result = $stripe->updatePaymentIntentMetadata(
                    $payment_result['payment_intent_id'],
                    ['order_id' => $order_result['order_id']]
                );
                
                // Redirect to payment page
                header('Location: stripe_payment.php?client_secret=' . $payment_result['client_secret']);
                exit();
            } else {
                $error = "Failed to create order: " . $order_result['error'];
            }
        } else {
            $error = "Payment initialization failed: " . $payment_result['error'];
        }
        break;
        
    case 'paypal':
        // Redirect to PayPal
        header('Location: paypal_payment.php');
        exit();
        break;
        
    case 'cod':
        // Create order with COD status
        $order_result = $ecommerce->createOrder([
            'user_id' => $user_id,
            'session_id' => session_id(),
            'shipping_address' => json_encode($shipping_info['address']),
            'billing_address' => json_encode($shipping_info['address']),
            'shipping_method' => $shipping_info['method'],
            'payment_method' => 'cod',
            'coupon_code' => $_SESSION['coupon_code'] ?? null,
            'notes' => $_POST['notes'] ?? ''
        ]);
        
        if ($order_result['success']) {
            // Clear session data
            unset($_SESSION['checkout_shipping']);
            unset($_SESSION['checkout_payment']);
            unset($_SESSION['coupon_code']);
            unset($_SESSION['discount_amount']);
            
            // Redirect to success page
            header('Location: success.php?order_id=' . $order_result['order_id']);
            exit();
        } else {
            $error = "Failed to create order: " . $order_result['error'];
        }
        break;
        
    case 'bank_transfer':
        // Create order with bank transfer status
        $order_result = $ecommerce->createOrder([
            'user_id' => $user_id,
            'session_id' => session_id(),
            'shipping_address' => json_encode($shipping_info['address']),
            'billing_address' => json_encode($shipping_info['address']),
            'shipping_method' => $shipping_info['method'],
            'payment_method' => 'bank_transfer',
            'coupon_code' => $_SESSION['coupon_code'] ?? null,
            'notes' => $_POST['notes'] ?? ''
        ]);
        
        if ($order_result['success']) {
            // Send email with bank details
            $this->sendBankTransferInstructions($order_result['order_id']);
            
            // Clear session data
            unset($_SESSION['checkout_shipping']);
            unset($_SESSION['checkout_payment']);
            unset($_SESSION['coupon_code']);
            unset($_SESSION['discount_amount']);
            
            // Redirect to bank transfer instructions page
            header('Location: bank_transfer.php?order_id=' . $order_result['order_id']);
            exit();
        } else {
            $error = "Failed to create order: " . $order_result['error'];
        }
        break;
        
    default:
        $error = "Invalid payment method";
}

// If we get here, there was an error
$page_title = "Payment Error";
require_once '../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card border-danger">
                <div class="card-header bg-danger text-white">
                    <h4 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i> Payment Error</h4>
                </div>
                <div class="card-body text-center">
                    <i class="fas fa-times-circle fa-5x text-danger mb-4"></i>
                    <h3 class="text-danger mb-3">Payment Failed</h3>
                    <p class="mb-4"><?php echo htmlspecialchars($error); ?></p>
                    
                    <div class="d-grid gap-2">
                        <a href="payment.php" class="btn btn-primary">
                            <i class="fas fa-arrow-left me-2"></i> Try Again
                        </a>
                        <a href="/cart/" class="btn btn-outline-secondary">
                            <i class="fas fa-shopping-cart me-2"></i> Return to Cart
                        </a>
                        <a href="/contact.php" class="btn btn-outline-danger">
                            <i class="fas fa-headset me-2"></i> Contact Support
                        </a>
                    </div>
                </div>
            </div>
            
            <div class="card mt-4">
                <div class="card-body">
                    <h5>Need Help?</h5>
                    <p class="mb-2"><i class="fas fa-phone me-2"></i> Call us: 1-800-123-4567</p>
                    <p class="mb-2"><i class="fas fa-envelope me-2"></i> Email: support@eshop.com</p>
                    <p class="mb-0"><i class="fas fa-clock me-2"></i> Support hours: Mon-Fri 9am-6pm EST</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>