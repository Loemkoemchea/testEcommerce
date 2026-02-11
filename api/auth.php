<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

$method = $_SERVER['REQUEST_METHOD'];
$ecommerce = new Ecommerce();

switch ($method) {
    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (isset($_GET['action'])) {
            switch ($_GET['action']) {
                case 'login':
                    $result = $ecommerce->login($data['username'] ?? '', $data['password'] ?? '');
                    echo json_encode($result);
                    break;
                    
                case 'register':
                    $result = $ecommerce->registerUser($data);
                    echo json_encode($result);
                    break;
                    
                case 'forgot_password':
                    $token = bin2hex(random_bytes(32));
                    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
                    
                    $stmt = $conn->prepare("UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE email = ?");
                    $stmt->bind_param("sss", $token, $expires, $data['email']);
                    $success = $stmt->execute();
                    
                    if ($success) {
                        $reset_link = SITE_URL . "/account/reset-password.php?token=" . $token;
                        $ecommerce->sendEmail($data['email'], "Password Reset", 'password_reset', ['reset_link' => $reset_link]);
                        echo json_encode(['success' => true, 'message' => 'Reset email sent']);
                    } else {
                        echo json_encode(['success' => false, 'error' => 'Email not found']);
                    }
                    break;
            }
        }
        break;
        
    case 'GET':
        if (isset($_GET['action']) && $_GET['action'] == 'verify_token') {
            $token = $_GET['token'] ?? '';
            $stmt = $conn->prepare("SELECT id FROM users WHERE verification_token = ? AND email_verified = FALSE");
            $stmt->bind_param("s", $token);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                $ecommerce->verifyEmail($token);
                echo json_encode(['success' => true, 'user_id' => $user['id']]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Invalid or expired token']);
            }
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