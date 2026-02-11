<?php
require_once 'config.php';

class StripePayment {
    private $secret_key;
    private $public_key;
    private $webhook_secret;
    
    public function __construct() {
        $this->secret_key = getenv('STRIPE_SECRET_KEY') ?: 'sk_test_...';
        $this->public_key = getenv('STRIPE_PUBLIC_KEY') ?: 'pk_test_...';
        $this->webhook_secret = getenv('STRIPE_WEBHOOK_SECRET') ?: 'whsec_...';
        
        \Stripe\Stripe::setApiKey($this->secret_key);
        \Stripe\Stripe::setApiVersion('2023-10-16');
    }
    
    public function createPaymentIntent($amount, $currency = 'usd', $metadata = []) {
        try {
            $intent = \Stripe\PaymentIntent::create([
                'amount' => $this->formatAmount($amount, $currency),
                'currency' => $currency,
                'metadata' => $metadata,
                'automatic_payment_methods' => [
                    'enabled' => true,
                ],
            ]);
            
            return [
                'success' => true,
                'client_secret' => $intent->client_secret,
                'payment_intent_id' => $intent->id,
                'public_key' => $this->public_key
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            error_log("Stripe Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function createCheckoutSession($order_data) {
        try {
            $line_items = [];
            foreach ($order_data['items'] as $item) {
                $line_items[] = [
                    'price_data' => [
                        'currency' => $order_data['currency'] ?? 'usd',
                        'product_data' => [
                            'name' => $item['name'],
                            'description' => $item['description'] ?? '',
                            'images' => $item['images'] ?? [],
                        ],
                        'unit_amount' => $this->formatAmount($item['price'], $order_data['currency'] ?? 'usd'),
                    ],
                    'quantity' => $item['quantity'],
                ];
            }
            
            // Add shipping if applicable
            if ($order_data['shipping_amount'] > 0) {
                $line_items[] = [
                    'price_data' => [
                        'currency' => $order_data['currency'] ?? 'usd',
                        'product_data' => [
                            'name' => 'Shipping',
                            'description' => $order_data['shipping_method'] ?? 'Standard Shipping',
                        ],
                        'unit_amount' => $this->formatAmount($order_data['shipping_amount'], $order_data['currency'] ?? 'usd'),
                    ],
                    'quantity' => 1,
                ];
            }
            
            // Add tax if applicable
            if ($order_data['tax_amount'] > 0) {
                $line_items[] = [
                    'price_data' => [
                        'currency' => $order_data['currency'] ?? 'usd',
                        'product_data' => [
                            'name' => 'Tax',
                            'description' => 'Sales Tax',
                        ],
                        'unit_amount' => $this->formatAmount($order_data['tax_amount'], $order_data['currency'] ?? 'usd'),
                    ],
                    'quantity' => 1,
                ];
            }
            
            $session_params = [
                'payment_method_types' => ['card'],
                'line_items' => $line_items,
                'mode' => 'payment',
                'success_url' => SITE_URL . '/checkout/success.php?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => SITE_URL . '/checkout/',
                'customer_email' => $order_data['customer_email'] ?? null,
                'client_reference_id' => $order_data['order_id'] ?? null,
                'metadata' => [
                    'order_id' => $order_data['order_id'],
                    'user_id' => $order_data['user_id'] ?? null
                ]
            ];
            
            // Add shipping address collection if needed
            if ($order_data['collect_shipping'] ?? true) {
                $session_params['shipping_address_collection'] = [
                    'allowed_countries' => ['US', 'CA', 'GB', 'AU'],
                ];
            }
            
            $session = \Stripe\Checkout\Session::create($session_params);
            
            return [
                'success' => true,
                'session_id' => $session->id,
                'url' => $session->url,
                'session' => $session
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            error_log("Stripe Checkout Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function createCustomer($email, $name = null, $metadata = []) {
        try {
            $customer = \Stripe\Customer::create([
                'email' => $email,
                'name' => $name,
                'metadata' => $metadata
            ]);
            
            return [
                'success' => true,
                'customer_id' => $customer->id,
                'customer' => $customer
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function createSubscription($customer_id, $price_id, $metadata = []) {
        try {
            $subscription = \Stripe\Subscription::create([
                'customer' => $customer_id,
                'items' => [[
                    'price' => $price_id,
                ]],
                'payment_behavior' => 'default_incomplete',
                'expand' => ['latest_invoice.payment_intent'],
                'metadata' => $metadata
            ]);
            
            return [
                'success' => true,
                'subscription_id' => $subscription->id,
                'client_secret' => $subscription->latest_invoice->payment_intent->client_secret,
                'subscription' => $subscription
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function handleWebhook() {
        $payload = @file_get_contents('php://input');
        $sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'];
        
        try {
            $event = \Stripe\Webhook::constructEvent(
                $payload, $sig_header, $this->webhook_secret
            );
            
            return $this->processWebhookEvent($event);
        } catch(\UnexpectedValueException $e) {
            error_log("Invalid Stripe webhook payload: " . $e->getMessage());
            return ['success' => false, 'error' => 'Invalid payload'];
        } catch(\Stripe\Exception\SignatureVerificationException $e) {
            error_log("Invalid Stripe webhook signature: " . $e->getMessage());
            return ['success' => false, 'error' => 'Invalid signature'];
        }
    }
    
    private function processWebhookEvent($event) {
        global $conn;
        
        switch ($event->type) {
            case 'checkout.session.completed':
                $session = $event->data->object;
                return $this->handleCheckoutSessionCompleted($session);
                
            case 'payment_intent.succeeded':
                $payment_intent = $event->data->object;
                return $this->handlePaymentIntentSucceeded($payment_intent);
                
            case 'payment_intent.payment_failed':
                $payment_intent = $event->data->object;
                return $this->handlePaymentIntentFailed($payment_intent);
                
            case 'charge.refunded':
                $charge = $event->data->object;
                return $this->handleChargeRefunded($charge);
                
            case 'invoice.payment_succeeded':
                $invoice = $event->data->object;
                return $this->handleInvoicePaymentSucceeded($invoice);
                
            case 'customer.subscription.deleted':
                $subscription = $event->data->object;
                return $this->handleSubscriptionDeleted($subscription);
                
            default:
                return ['success' => true, 'message' => 'Event not handled'];
        }
    }
    
    private function handleCheckoutSessionCompleted($session) {
        global $conn;
        
        $order_id = $session->metadata->order_id ?? null;
        $user_id = $session->metadata->user_id ?? null;
        
        if (!$order_id) {
            return ['success' => false, 'error' => 'No order ID in metadata'];
        }
        
        // Update order status
        $stmt = $conn->prepare("UPDATE orders SET 
                               payment_status = 'paid',
                               payment_id = ?,
                               transaction_id = ?,
                               status = 'confirmed',
                               payment_method = 'stripe'
                               WHERE id = ?");
        
        $payment_id = $session->payment_intent;
        $transaction_id = $session->id;
        
        $stmt->bind_param("ssi", $payment_id, $transaction_id, $order_id);
        $stmt->execute();
        
        // Record payment
        $stmt = $conn->prepare("INSERT INTO payments 
                               (order_id, payment_method, payment_id, transaction_id, amount, status, gateway_response)
                               VALUES (?, 'stripe', ?, ?, ?, 'completed', ?)");
        
        $amount = $session->amount_total / 100;
        $response_json = json_encode($session);
        
        $stmt->bind_param("issdss", $order_id, $payment_id, $transaction_id, $amount, $response_json);
        $stmt->execute();
        
        // Send confirmation email
        $this->sendOrderConfirmation($order_id);
        
        return ['success' => true, 'order_id' => $order_id];
    }
    
    private function handlePaymentIntentSucceeded($payment_intent) {
        global $conn;
        
        $order_id = $payment_intent->metadata->order_id ?? null;
        
        if ($order_id) {
            $stmt = $conn->prepare("UPDATE orders SET 
                                   payment_status = 'paid',
                                   payment_id = ?,
                                   transaction_id = ?,
                                   status = 'confirmed'
                                   WHERE id = ?");
            
            $transaction_id = $payment_intent->charges->data[0]->id ?? $payment_intent->id;
            
            $stmt->bind_param("ssi", $payment_intent->id, $transaction_id, $order_id);
            $stmt->execute();
        }
        
        return ['success' => true];
    }
    
    private function handlePaymentIntentFailed($payment_intent) {
        global $conn;
        
        $order_id = $payment_intent->metadata->order_id ?? null;
        
        if ($order_id) {
            $stmt = $conn->prepare("UPDATE orders SET 
                                   payment_status = 'failed',
                                   payment_id = ?,
                                   status = 'pending'
                                   WHERE id = ?");
            $stmt->bind_param("si", $payment_intent->id, $order_id);
            $stmt->execute();
            
            // Log payment failure
            $stmt = $conn->prepare("INSERT INTO payment_logs 
                                   (order_id, payment_method, payment_id, status, error_message)
                                   VALUES (?, 'stripe', ?, 'failed', ?)");
            $error = $payment_intent->last_payment_error->message ?? 'Payment failed';
            $stmt->bind_param("iss", $order_id, $payment_intent->id, $error);
            $stmt->execute();
        }
        
        return ['success' => true];
    }
    
    private function handleChargeRefunded($charge) {
        global $conn;
        
        $payment_id = $charge->payment_intent;
        $refund_amount = $charge->amount_refunded / 100;
        
        // Find order for this payment
        $stmt = $conn->prepare("SELECT order_id FROM payments WHERE payment_id = ?");
        $stmt->bind_param("s", $payment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $payment = $result->fetch_assoc();
            $order_id = $payment['order_id'];
            
            // Update order status
            if ($refund_amount == $charge->amount / 100) {
                // Full refund
                $stmt = $conn->prepare("UPDATE orders SET 
                                       payment_status = 'refunded',
                                       status = 'cancelled'
                                       WHERE id = ?");
                $stmt->bind_param("i", $order_id);
                $stmt->execute();
            } else {
                // Partial refund
                $stmt = $conn->prepare("UPDATE orders SET 
                                       payment_status = 'partially_refunded'
                                       WHERE id = ?");
                $stmt->bind_param("i", $order_id);
                $stmt->execute();
            }
            
            // Update payment record
            $stmt = $conn->prepare("UPDATE payments SET 
                                   refund_amount = ?,
                                   status = 'refunded'
                                   WHERE payment_id = ?");
            $stmt->bind_param("ds", $refund_amount, $payment_id);
            $stmt->execute();
        }
        
        return ['success' => true];
    }
    
    private function handleInvoicePaymentSucceeded($invoice) {
        // Handle subscription payment
        $subscription_id = $invoice->subscription;
        $customer_id = $invoice->customer;
        $amount = $invoice->amount_paid / 100;
        
        // Record subscription payment
        $stmt = $conn->prepare("INSERT INTO subscription_payments 
                               (subscription_id, customer_id, invoice_id, amount, status)
                               VALUES (?, ?, ?, ?, 'paid')");
        $stmt->bind_param("sssd", $subscription_id, $customer_id, $invoice->id, $amount);
        $stmt->execute();
        
        return ['success' => true];
    }
    
    private function handleSubscriptionDeleted($subscription) {
        $subscription_id = $subscription->id;
        
        // Update subscription status
        $stmt = $conn->prepare("UPDATE subscriptions SET 
                               status = 'cancelled',
                               cancelled_at = NOW()
                               WHERE stripe_subscription_id = ?");
        $stmt->bind_param("s", $subscription_id);
        $stmt->execute();
        
        return ['success' => true];
    }
    
    public function refundPayment($payment_intent_id, $amount = null, $reason = 'requested_by_customer') {
        try {
            $refund_params = [
                'payment_intent' => $payment_intent_id,
                'reason' => $reason
            ];
            
            if ($amount !== null) {
                $refund_params['amount'] = $this->formatAmount($amount);
            }
            
            $refund = \Stripe\Refund::create($refund_params);
            
            return [
                'success' => true,
                'refund_id' => $refund->id,
                'amount' => $refund->amount / 100,
                'status' => $refund->status
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function getPaymentIntent($payment_intent_id) {
        try {
            $payment_intent = \Stripe\PaymentIntent::retrieve($payment_intent_id);
            return [
                'success' => true,
                'payment_intent' => $payment_intent
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function getCustomer($customer_id) {
        try {
            $customer = \Stripe\Customer::retrieve($customer_id);
            return [
                'success' => true,
                'customer' => $customer
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function createPaymentMethod($card_details) {
        try {
            $payment_method = \Stripe\PaymentMethod::create([
                'type' => 'card',
                'card' => [
                    'number' => $card_details['number'],
                    'exp_month' => $card_details['exp_month'],
                    'exp_year' => $card_details['exp_year'],
                    'cvc' => $card_details['cvc'],
                ],
                'billing_details' => [
                    'name' => $card_details['name'],
                    'email' => $card_details['email'] ?? null,
                    'phone' => $card_details['phone'] ?? null,
                ]
            ]);
            
            return [
                'success' => true,
                'payment_method_id' => $payment_method->id,
                'payment_method' => $payment_method
            ];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function attachPaymentMethodToCustomer($payment_method_id, $customer_id) {
        try {
            $payment_method = \Stripe\PaymentMethod::retrieve($payment_method_id);
            $payment_method->attach(['customer' => $customer_id]);
            
            return ['success' => true];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function getPublicKey() {
        return $this->public_key;
    }
    
    private function formatAmount($amount, $currency = 'usd') {
        // Stripe amounts are in cents
        $zero_decimal_currencies = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 
                                   'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 
                                   'XOF', 'XPF'];
        
        if (in_array(strtoupper($currency), $zero_decimal_currencies)) {
            return intval($amount);
        }
        
        return intval($amount * 100);
    }
    
    private function sendOrderConfirmation($order_id) {
        global $conn;
        
        $stmt = $conn->prepare("SELECT o.*, u.email, u.username FROM orders o 
                               JOIN users u ON o.user_id = u.id 
                               WHERE o.id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        
        if ($order) {
            $ecommerce = new Ecommerce();
            $ecommerce->sendEmail(
                $order['email'],
                "Order Confirmation #{$order['order_number']}",
                'order_confirmation',
                ['order' => $order]
            );
        }
    }
}
?>