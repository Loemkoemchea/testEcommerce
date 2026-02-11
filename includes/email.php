<?php
require_once 'config.php';

class EmailService {
    private $smtp_host;
    private $smtp_port;
    private $smtp_username;
    private $smtp_password;
    private $from_email;
    private $from_name;
    
    public function __construct() {
        $this->smtp_host = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
        $this->smtp_port = getenv('SMTP_PORT') ?: 587;
        $this->smtp_username = getenv('SMTP_USERNAME') ?: '';
        $this->smtp_password = getenv('SMTP_PASSWORD') ?: '';
        $this->from_email = getenv('FROM_EMAIL') ?: SITE_EMAIL;
        $this->from_name = getenv('FROM_NAME') ?: SITE_NAME;
    }
    
    public function send($to, $subject, $template, $data = []) {
        // Load template
        $template_path = __DIR__ . "/../emails/{$template}.php";
        if (!file_exists($template_path)) {
            error_log("Email template not found: {$template}");
            return false;
        }
        
        // Extract data for template
        extract($data);
        
        // Capture output
        ob_start();
        include $template_path;
        $body = ob_get_clean();
        
        // Send using PHPMailer if available, otherwise use mail()
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            return $this->sendWithPHPMailer($to, $subject, $body);
        } else {
            return $this->sendWithMail($to, $subject, $body);
        }
    }
    
    private function sendWithPHPMailer($to, $subject, $body) {
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            
            // Server settings
            $mail->isSMTP();
            $mail->Host = $this->smtp_host;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtp_username;
            $mail->Password = $this->smtp_password;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->smtp_port;
            
            // Recipients
            $mail->setFrom($this->from_email, $this->from_name);
            $mail->addAddress($to);
            
            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->AltBody = strip_tags($body);
            
            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Email sending failed: " . $mail->ErrorInfo);
            return false;
        }
    }
    
    private function sendWithMail($to, $subject, $body) {
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: " . $this->from_name . " <" . $this->from_email . ">\r\n";
        $headers .= "Reply-To: " . $this->from_email . "\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();
        
        return mail($to, $subject, $body, $headers);
    }
    
    public function sendOrderConfirmation($order_id) {
        global $conn;
        
        // Get order details
        $stmt = $conn->prepare("SELECT o.*, u.email, u.username FROM orders o 
                               JOIN users u ON o.user_id = u.id 
                               WHERE o.id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        
        if (!$order) return false;
        
        // Get order items
        $items_stmt = $conn->prepare("SELECT oi.*, p.name FROM order_items oi 
                                     JOIN products p ON oi.product_id = p.id 
                                     WHERE oi.order_id = ?");
        $items_stmt->bind_param("i", $order_id);
        $items_stmt->execute();
        $items = $items_stmt->get_result();
        
        $data = [
            'order' => $order,
            'items' => $items,
            'site_name' => SITE_NAME,
            'site_url' => SITE_URL
        ];
        
        return $this->send(
            $order['email'],
            "Order Confirmation #" . $order['order_number'],
            'order_confirmation',
            $data
        );
    }
    
    public function sendWelcomeEmail($user_id) {
        global $conn;
        
        $stmt = $conn->prepare("SELECT email, username FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        
        if (!$user) return false;
        
        $data = [
            'username' => $user['username'],
            'site_name' => SITE_NAME,
            'site_url' => SITE_URL
        ];
        
        return $this->send(
            $user['email'],
            "Welcome to " . SITE_NAME . "!",
            'welcome',
            $data
        );
    }
    
    public function sendPasswordReset($email, $reset_token) {
        $reset_link = SITE_URL . "/account/reset-password.php?token=" . $reset_token;
        
        $data = [
            'reset_link' => $reset_link,
            'site_name' => SITE_NAME
        ];
        
        return $this->send(
            $email,
            "Password Reset Request",
            'password_reset',
            $data
        );
    }
    
    public function sendShippingNotification($order_id, $tracking_number) {
        global $conn;
        
        $stmt = $conn->prepare("SELECT o.*, u.email FROM orders o 
                               JOIN users u ON o.user_id = u.id 
                               WHERE o.id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        
        if (!$order) return false;
        
        $data = [
            'order_number' => $order['order_number'],
            'tracking_number' => $tracking_number,
            'shipping_method' => $order['shipping_method'],
            'site_name' => SITE_NAME
        ];
        
        return $this->send(
            $order['email'],
            "Your Order #" . $order['order_number'] . " Has Shipped!",
            'shipping_notification',
            $data
        );
    }
    
    public function sendLowStockAlert($product_id) {
        global $conn;
        
        $stmt = $conn->prepare("SELECT p.name, p.sku, p.stock_quantity, p.low_stock_threshold 
                               FROM products p WHERE p.id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $product = $stmt->get_result()->fetch_assoc();
        
        if (!$product) return false;
        
        // Get admin emails
        $admin_stmt = $conn->query("SELECT email FROM users WHERE role = 'admin' AND email_verified = TRUE");
        $admins = [];
        while ($admin = $admin_stmt->fetch_assoc()) {
            $admins[] = $admin['email'];
        }
        
        if (empty($admins)) return false;
        
        $data = [
            'product_name' => $product['name'],
            'sku' => $product['sku'],
            'stock_quantity' => $product['stock_quantity'],
            'low_stock_threshold' => $product['low_stock_threshold']
        ];
        
        $subject = "Low Stock Alert: " . $product['name'];
        
        // Send to all admins
        $success = true;
        foreach ($admins as $admin_email) {
            if (!$this->send($admin_email, $subject, 'low_stock_alert', $data)) {
                $success = false;
            }
        }
        
        return $success;
    }
    
    public function sendNewsletter($subscribers, $subject, $content) {
        // Send newsletter to multiple subscribers
        $success_count = 0;
        $total_count = count($subscribers);
        
        foreach ($subscribers as $subscriber) {
            if ($this->send($subscriber['email'], $subject, 'newsletter', [
                'content' => $content,
                'unsubscribe_link' => SITE_URL . "/unsubscribe.php?token=" . $subscriber['token']
            ])) {
                $success_count++;
            }
            
            // Rate limiting
            usleep(100000); // 0.1 second delay
        }
        
        return [
            'success' => $success_count,
            'total' => $total_count
        ];
    }
}
?>