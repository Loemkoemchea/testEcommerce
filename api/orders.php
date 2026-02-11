<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

$method = $_SERVER['REQUEST_METHOD'];
$ecommerce = new Ecommerce();

// Get user from token
$headers = getallheaders();
$token = $headers['Authorization'] ?? '';
$user_id = $this->getUserIdFromToken($token);

switch ($method) {
    case 'GET':
        $order_id = $_GET['id'] ?? null;
        
        if ($order_id) {
            // Get single order
            $order = $this->getOrderDetails($order_id, $user_id);
            if ($order) {
                echo json_encode(['success' => true, 'data' => $order]);
            } else {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Order not found']);
            }
        } else {
            // Get user's orders
            $page = intval($_GET['page'] ?? 1);
            $limit = intval($_GET['limit'] ?? 10);
            $status = $_GET['status'] ?? null;
            
            $offset = ($page - 1) * $limit;
            
            $sql = "SELECT o.* FROM orders o WHERE o.user_id = ?";
            $params = [$user_id];
            $types = "i";
            
            if ($status) {
                $sql .= " AND o.status = ?";
                $params[] = $status;
                $types .= "s";
            }
            
            $sql .= " ORDER BY o.created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            $types .= "ii";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $orders = [];
            while ($row = $result->fetch_assoc()) {
                $orders[] = [
                    'id' => $row['id'],
                    'order_number' => $row['order_number'],
                    'status' => $row['status'],
                    'total_amount' => floatval($row['total_amount']),
                    'payment_status' => $row['payment_status'],
                    'created_at' => $row['created_at'],
                    'items_count' => $this->getOrderItemsCount($row['id'])
                ];
            }
            
            // Get total count
            $count_sql = "SELECT COUNT(*) as total FROM orders WHERE user_id = ?";
            if ($status) {
                $count_sql .= " AND status = ?";
            }
            
            $count_stmt = $conn->prepare($count_sql);
            if ($status) {
                $count_stmt->bind_param("is", $user_id, $status);
            } else {
                $count_stmt->bind_param("i", $user_id);
            }
            $count_stmt->execute();
            $total_result = $count_stmt->get_result();
            $total = $total_result->fetch_assoc()['total'];
            
            echo json_encode([
                'success' => true,
                'data' => $orders,
                'meta' => [
                    'total' => $total,
                    'page' => $page,
                    'total_pages' => ceil($total / $limit),
                    'limit' => $limit
                ]
            ]);
        }
        break;
        
    case 'POST':
        // Create new order
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$user_id) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Authentication required']);
            break;
        }
        
        // Validate required fields
        $required = ['shipping_address', 'payment_method'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => "Missing field: $field"]);
                exit;
            }
        }
        
        // Prepare order data
        $order_data = [
            'user_id' => $user_id,
            'session_id' => session_id(),
            'shipping_address' => $data['shipping_address'],
            'billing_address' => $data['billing_address'] ?? $data['shipping_address'],
            'shipping_method' => $data['shipping_method'] ?? 'standard',
            'payment_method' => $data['payment_method'],
            'coupon_code' => $data['coupon_code'] ?? null,
            'notes' => $data['notes'] ?? ''
        ];
        
        $result = $ecommerce->createOrder($order_data);
        
        if ($result['success']) {
            echo json_encode([
                'success' => true,
                'order_id' => $result['order_id'],
                'order_number' => $result['order_number'],
                'message' => 'Order created successfully'
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $result['error']]);
        }
        break;
        
    case 'PUT':
        // Update order status (admin only)
        $order_id = $_GET['id'] ?? null;
        if (!$order_id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Order ID required']);
            break;
        }
        
        // Validate admin token
        if (!$this->validateAdminToken($token)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'] ?? null;
        $tracking_number = $data['tracking_number'] ?? null;
        
        if (!$status && !$tracking_number) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'No update data provided']);
            break;
        }
        
        $updates = [];
        $params = [];
        $types = "";
        
        if ($status) {
            $updates[] = "status = ?";
            $params[] = $status;
            $types .= "s";
        }
        
        if ($tracking_number) {
            $updates[] = "tracking_number = ?";
            $params[] = $tracking_number;
            $types .= "s";
        }
        
        $params[] = $order_id;
        $types .= "i";
        
        $sql = "UPDATE orders SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            // If order is shipped, send notification
            if ($status == 'shipped' && $tracking_number) {
                $this->sendShippingNotification($order_id, $tracking_number);
            }
            
            echo json_encode(['success' => true, 'message' => 'Order updated']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Update failed']);
        }
        break;
        
    case 'OPTIONS':
        http_response_code(200);
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}

function getUserIdFromToken($token) {
    global $conn;
    
    if (empty($token)) return null;
    
    // In real implementation, decode JWT or check session
    // Simplified version: token is user_id
    if (is_numeric($token)) {
        return intval($token);
    }
    
    // Check session token
    $stmt = $conn->prepare("SELECT user_id FROM user_sessions WHERE token = ? AND expires_at > NOW()");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        return $result->fetch_assoc()['user_id'];
    }
    
    return null;
}

function getOrderDetails($order_id, $user_id) {
    global $conn;
    
    $sql = "SELECT o.*, u.username, u.email, u.phone 
            FROM orders o
            JOIN users u ON o.user_id = u.id
            WHERE o.id = ? AND (o.user_id = ? OR ? = 0)";
    
    $stmt = $conn->prepare($sql);
    $is_admin = $this->validateAdminToken($_SERVER['HTTP_AUTHORIZATION'] ?? '') ? 1 : 0;
    $stmt->bind_param("iii", $order_id, $user_id, $is_admin);
    $stmt->execute();
    $result = $stmt->get_result();
    $order = $result->fetch_assoc();
    
    if (!$order) return null;
    
    // Get order items
    $order['items'] = $this->getOrderItems($order_id);
    
    // Get order status history
    $order['history'] = $this->getOrderHistory($order_id);
    
    return $order;
}

function getOrderItems($order_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT oi.*, p.name, p.image_url 
                           FROM order_items oi
                           JOIN products p ON oi.product_id = p.id
                           WHERE oi.order_id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = [
            'product_id' => $row['product_id'],
            'product_name' => $row['product_name'],
            'quantity' => $row['quantity'],
            'price' => floatval($row['price']),
            'total_price' => floatval($row['total_price']),
            'image' => $row['image_url']
        ];
    }
    
    return $items;
}

function getOrderItemsCount($order_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM order_items WHERE order_id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc()['count'];
}

function getOrderHistory($order_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT * FROM order_history WHERE order_id = ? ORDER BY created_at DESC");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    return $stmt->get_result();
}

function sendShippingNotification($order_id, $tracking_number) {
    global $conn;
    
    // Get order details
    $stmt = $conn->prepare("SELECT o.order_number, u.email, u.username FROM orders o 
                           JOIN users u ON o.user_id = u.id WHERE o.id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    
    if ($order) {
        $ecommerce = new Ecommerce();
        $ecommerce->sendEmail(
            $order['email'],
            "Your Order #{$order['order_number']} Has Been Shipped!",
            'shipping_confirmation',
            [
                'order_number' => $order['order_number'],
                'tracking_number' => $tracking_number,
                'username' => $order['username']
            ]
        );
    }
}
?>