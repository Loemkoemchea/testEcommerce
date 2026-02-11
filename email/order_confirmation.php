<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #007bff; color: white; padding: 20px; text-align: center; }
        .content { background: #f9f9f9; padding: 30px; }
        .order-details { background: white; border: 1px solid #ddd; padding: 20px; margin: 20px 0; }
        .footer { background: #f1f1f1; padding: 20px; text-align: center; font-size: 12px; color: #666; }
        .button { display: inline-block; background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Thank You for Your Order!</h1>
            <p>Order #<?php echo $order['order_number']; ?></p>
        </div>
        
        <div class="content">
            <p>Dear <?php echo htmlspecialchars($order['guest_name']); ?>,</p>
            <p>Thank you for shopping with us! Your order has been received and is now being processed.</p>
            
            <div class="order-details">
                <h2>Order Details</h2>
                <table>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Price</th>
                        <th>Total</th>
                    </tr>
                    <?php 
                    // Simulating order items - in real app, you would pass order items
                    $items = [
                        ['name' => 'Sample Product', 'quantity' => 1, 'price' => 99.99]
                    ];
                    foreach($items as $item): 
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['name']); ?></td>
                        <td><?php echo $item['quantity']; ?></td>
                        <td>$<?php echo number_format($item['price'], 2); ?></td>
                        <td>$<?php echo number_format($item['price'] * $item['quantity'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td colspan="3" style="text-align: right;"><strong>Subtotal:</strong></td>
                        <td><strong>$<?php echo number_format($order['subtotal'], 2); ?></strong></td>
                    </tr>
                    <tr>
                        <td colspan="3" style="text-align: right;"><strong>Shipping:</strong></td>
                        <td><strong>$<?php echo number_format($order['shipping_amount'], 2); ?></strong></td>
                    </tr>
                    <tr>
                        <td colspan="3" style="text-align: right;"><strong>Tax:</strong></td>
                        <td><strong>$<?php echo number_format($order['tax_amount'], 2); ?></strong></td>
                    </tr>
                    <tr>
                        <td colspan="3" style="text-align: right;"><strong>Total:</strong></td>
                        <td><strong>$<?php echo number_format($order['total_amount'], 2); ?></strong></td>
                    </tr>
                </table>
            </div>
            
            <div style="margin: 30px 0; text-align: center;">
                <a href="<?php echo SITE_URL; ?>/account/orders.php" class="button">View Your Order</a>
            </div>
            
            <p>We'll send you a shipping confirmation email when your order is on its way.</p>
            <p>If you have any questions, please contact our customer service.</p>
        </div>
        
        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.</p>
            <p>This email was sent to <?php echo $order['guest_email']; ?>.</p>
        </div>
    </div>
</body>
</html>