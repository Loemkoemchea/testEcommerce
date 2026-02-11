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

// JWT Authentication (if using)
$headers = getallheaders();
$auth_token = $headers['Authorization'] ?? '';

switch ($method) {
    case 'GET':
        $id = $_GET['id'] ?? null;
        
        if ($id) {
            // Get single product
            $product = $ecommerce->getProductDetails($id);
            if ($product) {
                echo json_encode(['success' => true, 'data' => $product]);
            } else {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Product not found']);
            }
        } else {
            // Get product list with filters
            $page = intval($_GET['page'] ?? 1);
            $limit = intval($_GET['limit'] ?? 20);
            $category = $_GET['category'] ?? null;
            $brand = $_GET['brand'] ?? null;
            $min_price = $_GET['min_price'] ?? null;
            $max_price = $_GET['max_price'] ?? null;
            $search = $_GET['search'] ?? '';
            $sort_by = $_GET['sort_by'] ?? 'newest';
            $in_stock = $_GET['in_stock'] ?? null;
            $on_sale = $_GET['on_sale'] ?? null;
            
            $filters = [
                'category' => $category,
                'brand' => $brand,
                'min_price' => $min_price,
                'max_price' => $max_price,
                'search' => $search,
                'on_sale' => $on_sale,
                'featured' => $_GET['featured'] ?? null,
                'bestseller' => $_GET['bestseller'] ?? null,
                'new' => $_GET['new'] ?? null
            ];
            
            $result = $ecommerce->getProducts($filters, $page, $limit);
            
            $products = [];
            while ($row = $result['products']->fetch_assoc()) {
                $products[] = [
                    'id' => $row['id'],
                    'sku' => $row['sku'],
                    'name' => $row['name'],
                    'slug' => $row['slug'],
                    'description' => $row['short_description'],
                    'price' => floatval($row['price']),
                    'compare_price' => floatval($row['compare_price']),
                    'sale_price' => floatval($row['sale_price']),
                    'is_on_sale' => boolval($row['is_on_sale']),
                    'stock_quantity' => intval($row['stock_quantity']),
                    'image' => $row['main_image'],
                    'category' => [
                        'id' => $row['category_id'],
                        'name' => $row['category_name']
                    ],
                    'brand' => [
                        'id' => $row['brand_id'],
                        'name' => $row['brand_name']
                    ],
                    'rating' => floatval($row['rating']),
                    'review_count' => intval($row['review_count']),
                    'view_count' => intval($row['view_count']),
                    'is_featured' => boolval($row['is_featured']),
                    'is_new' => boolval($row['is_new']),
                    'created_at' => $row['created_at']
                ];
            }
            
            echo json_encode([
                'success' => true,
                'data' => $products,
                'meta' => [
                    'total' => $result['total'],
                    'page' => $result['current_page'],
                    'total_pages' => $result['total_pages'],
                    'limit' => $limit
                ]
            ]);
        }
        break;
        
    case 'POST':
        // Add new product (admin only)
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validate admin token
        if (!$this->validateAdminToken($auth_token)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            break;
        }
        
        // Validate required fields
        $required = ['name', 'sku', 'price', 'category_id'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => "Missing field: $field"]);
                exit;
            }
        }
        
        // Insert product
        $sql = "INSERT INTO products (sku, name, slug, short_description, long_description, price, 
                compare_price, category_id, brand_id, stock_quantity, is_active) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $slug = $this->generateSlug($data['name']);
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssddiiii",
            $data['sku'],
            $data['name'],
            $slug,
            $data['short_description'] ?? '',
            $data['long_description'] ?? '',
            $data['price'],
            $data['compare_price'] ?? 0,
            $data['category_id'],
            $data['brand_id'] ?? null,
            $data['stock_quantity'] ?? 0,
            $data['is_active'] ?? 1
        );
        
        if ($stmt->execute()) {
            $product_id = $stmt->insert_id;
            echo json_encode(['success' => true, 'product_id' => $product_id]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Database error']);
        }
        break;
        
    case 'PUT':
        // Update product
        $id = $_GET['id'] ?? null;
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Product ID required']);
            break;
        }
        
        // Validate admin token
        if (!$this->validateAdminToken($auth_token)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        $updates = [];
        $params = [];
        $types = "";
        
        foreach (['name', 'sku', 'price', 'stock_quantity', 'is_active'] as $field) {
            if (isset($data[$field])) {
                $updates[] = "$field = ?";
                $params[] = $data[$field];
                $types .= $this->getParamType($data[$field]);
            }
        }
        
        if (empty($updates)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'No fields to update']);
            break;
        }
        
        $params[] = $id;
        $types .= "i";
        
        $sql = "UPDATE products SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Product updated']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Update failed']);
        }
        break;
        
    case 'DELETE':
        // Delete product (soft delete)
        $id = $_GET['id'] ?? null;
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Product ID required']);
            break;
        }
        
        // Validate admin token
        if (!$this->validateAdminToken($auth_token)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            break;
        }
        
        $stmt = $conn->prepare("UPDATE products SET is_active = FALSE WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Product deleted']);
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

function validateAdminToken($token) {
    global $conn;
    
    if (empty($token)) return false;
    
    // Remove 'Bearer ' prefix if present
    $token = str_replace('Bearer ', '', $token);
    
    // In real implementation, validate JWT or session
    // For simplicity, checking if token exists in admin_sessions table
    $stmt = $conn->prepare("SELECT user_id FROM admin_sessions WHERE token = ? AND expires_at > NOW()");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->num_rows > 0;
}

function getParamType($value) {
    if (is_int($value)) return 'i';
    if (is_double($value)) return 'd';
    return 's';
}

function generateSlug($text) {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    
    if (empty($text)) {
        return 'n-a';
    }
    
    return $text;
}
?>