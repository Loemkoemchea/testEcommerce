<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

$method = $_SERVER['REQUEST_METHOD'];
$ecommerce = new Ecommerce();

// Get user from token/session
$user_id = null;
$session_id = session_id();

switch ($method) {
    case 'GET':
        // Get cart items
        $cart = $ecommerce->getCart($user_id, $session_id);
        $items = [];
        $subtotal = 0;
        
        while ($item = $cart->fetch_assoc()) {
            $items[] = [
                'id' => $item['id'],
                'product_id' => $item['product_id'],
                'variant_id' => $item['variant_id'],
                'name' => $item['name'],
                'sku' => $item['final_sku'],
                'quantity' => $item['quantity'],
                'price' => floatval($item['final_price']),
                'total' => floatval($item['final_price'] * $item['quantity']),
                'image' => $item['image'],
                'stock' => $item['variant_id'] ? $item['variant_stock'] : $item['product_stock'],
                'attributes' => json_decode($item['attributes'] ?? '[]', true)
            ];
            $subtotal += $item['final_price'] * $item['quantity'];
        }
        
        // Calculate totals
        $tax_rate = $ecommerce->getSetting('tax_rate', 8);
        $tax_amount = $subtotal * ($tax_rate / 100);
        $shipping_amount = $ecommerce->calculateShipping('standard', $subtotal, []);
        $discount_amount = 0; // Would calculate based on coupons
        $total = $subtotal + $tax_amount + $shipping_amount - $discount_amount;
        
        echo json_encode([
            'success' => true,
            'data' => [
                'items' => $items,
                'summary' => [
                    'subtotal' => floatval($subtotal),
                    'tax_amount' => floatval($tax_amount),
                    'shipping_amount' => floatval($shipping_amount),
                    'discount_amount' => floatval($discount_amount),
                    'total' => floatval($total)
                ],
                'count' => count($items)
            ]
        ]);
        break;
        
    case 'POST':
        // Add item to cart
        $data = json_decode(file_get_contents('php://input'), true);
        
        $product_id = $data['product_id'] ?? null;
        $variant_id = $data['variant_id'] ?? null;
        $quantity = $data['quantity'] ?? 1;
        $attributes = $data['attributes'] ?? [];
        
        if (!$product_id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Product ID required']);
            break;
        }
        
        $result = $ecommerce->addToCart($product_id, $quantity, $variant_id, $attributes);
        
        if ($result['success']) {
            echo json_encode([
                'success' => true,
                'message' => 'Item added to cart',
                'cart_count' => $result['cart_count']
            ]);
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $result['error']]);
        }
        break;
        
    case 'PUT':
        // Update cart item quantity
        $cart_item_id = $_GET['id'] ?? null;
        $data = json_decode(file_get_contents('php://input'), true);
        $quantity = $data['quantity'] ?? 1;
        
        if (!$cart_item_id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Cart item ID required']);
            break;
        }
        
        $stmt = $conn->prepare("UPDATE cart SET quantity = ? WHERE id = ? AND (user_id = ? OR (user_id IS NULL AND session_id = ?))");
        $stmt->bind_param("iiis", $quantity, $cart_item_id, $user_id, $session_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Cart updated']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Update failed']);
        }
        break;
        
    case 'DELETE':
        // Remove item from cart
        $cart_item_id = $_GET['id'] ?? null;
        
        if (!$cart_item_id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Cart item ID required']);
            break;
        }
        
        $stmt = $conn->prepare("DELETE FROM cart WHERE id = ? AND (user_id = ? OR (user_id IS NULL AND session_id = ?))");
        $stmt->bind_param("iis", $cart_item_id, $user_id, $session_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Item removed from cart']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Delete failed']);
        }
        break;
        
    case 'OPTIONS':
        http_response_code(200);
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}
?>