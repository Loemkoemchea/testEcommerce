<?php
require_once '../includes/config.php';
require_once '../includes/database.php';

// Clean expired sessions
$conn->query("DELETE FROM cart WHERE added_at < DATE_SUB(NOW(), INTERVAL 7 DAY) AND user_id IS NULL");

// Clean expired password reset tokens
$conn->query("UPDATE users SET reset_token = NULL, reset_token_expires = NULL 
              WHERE reset_token_expires < NOW()");

// Update product sale status
$conn->query("UPDATE products SET is_on_sale = FALSE 
              WHERE is_on_sale = TRUE AND sale_end_date < CURDATE()");

// Update new product status (products older than 30 days are not new)
$conn->query("UPDATE products SET is_new = FALSE 
              WHERE is_new = TRUE AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");

// Clean old notifications (older than 30 days)
$conn->query("DELETE FROM notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");

// Archive old orders (older than 1 year)
// $conn->query("INSERT INTO orders_archive SELECT * FROM orders WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)");
// $conn->query("DELETE FROM orders WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)");

echo "Cleanup completed at " . date('Y-m-d H:i:s');
?>