<?php
require_once 'database.php';

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getUser($id = null) {
    global $conn;
    $user_id = $id ?: $_SESSION['user_id'];
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc();
}

function getProducts($limit = null, $category = null) {
    global $conn;
    
    $sql = "SELECT p.*, c.name as category_name FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            WHERE p.stock_quantity > 0";
    
    if ($category) {
        $sql .= " AND p.category_id = ?";
    }
    
    $sql .= " ORDER BY p.created_at DESC";
    
    if ($limit) {
        $sql .= " LIMIT ?";
    }
    
    $stmt = $conn->prepare($sql);
    
    if ($category && $limit) {
        $stmt->bind_param("ii", $category, $limit);
    } elseif ($category) {
        $stmt->bind_param("i", $category);
    } elseif ($limit) {
        $stmt->bind_param("i", $limit);
    }
    
    $stmt->execute();
    return $stmt->get_result();
}

function getProduct($id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT p.*, c.name as category_name FROM products p 
                           LEFT JOIN categories c ON p.category_id = c.id 
                           WHERE p.id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc();
}

function addToCart($product_id, $quantity = 1) {
    if (!isLoggedIn()) {
        $_SESSION['temp_cart'][$product_id] = isset($_SESSION['temp_cart'][$product_id]) 
            ? $_SESSION['temp_cart'][$product_id] + $quantity 
            : $quantity;
        return true;
    }
    
    global $conn;
    $user_id = $_SESSION['user_id'];
    
    // Check if product already in cart
    $stmt = $conn->prepare("SELECT * FROM cart WHERE user_id = ? AND product_id = ?");
    $stmt->bind_param("ii", $user_id, $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE cart SET quantity = quantity + ? WHERE user_id = ? AND product_id = ?");
        $stmt->bind_param("iii", $quantity, $user_id, $product_id);
    } else {
        $stmt = $conn->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
        $stmt->bind_param("iii", $user_id, $product_id, $quantity);
    }
    
    return $stmt->execute();
}

function getCartItems() {
    if (!isLoggedIn()) {
        return isset($_SESSION['temp_cart']) ? $_SESSION['temp_cart'] : [];
    }
    
    global $conn;
    $user_id = $_SESSION['user_id'];
    
    $stmt = $conn->prepare("SELECT c.*, p.name, p.price, p.image_url FROM cart c 
                           JOIN products p ON c.product_id = p.id 
                           WHERE c.user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    return $stmt->get_result();
}

function getCartTotal() {
    $total = 0;
    
    if (!isLoggedIn()) {
        if (!empty($_SESSION['temp_cart'])) {
            foreach ($_SESSION['temp_cart'] as $product_id => $quantity) {
                $product = getProduct($product_id);
                if ($product) {
                    $total += $product['price'] * $quantity;
                }
            }
        }
    } else {
        $cart_items = getCartItems();
        while ($item = $cart_items->fetch_assoc()) {
            $total += $item['price'] * $item['quantity'];
        }
    }
    
    return $total;
}

function sendTelegramNotification($message) {
    $url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/sendMessage";
    $data = [
        'chat_id' => TELEGRAM_CHAT_ID,
        'text' => $message,
        'parse_mode' => 'HTML'
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    curl_close($ch);
}

function formatPrice($price) {
    return '$' . number_format($price, 2);
}
function getCartCount() {
    $count = 0;
    if (!isLoggedIn()) {
        if (!empty($_SESSION['temp_cart'])) {
            $count = array_sum($_SESSION['temp_cart']);
        }
    } else {
        global $conn;
        $user_id = $_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $count = $result->fetch_row()[0] ?? 0;
    }
    return (int)$count;
}
?>