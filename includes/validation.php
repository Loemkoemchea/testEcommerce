<?php
class Validation {
    
    // Validate email
    public static function validateEmail($email) {
        if (empty($email)) return "Email is required";
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return "Invalid email format";
        if (strlen($email) > 100) return "Email is too long";
        return true;
    }
    
    // Validate password
    public static function validatePassword($password, $confirm_password = null) {
        if (empty($password)) return "Password is required";
        if (strlen($password) < 8) return "Password must be at least 8 characters";
        if (!preg_match('/[A-Z]/', $password)) return "Password must contain at least one uppercase letter";
        if (!preg_match('/[a-z]/', $password)) return "Password must contain at least one lowercase letter";
        if (!preg_match('/[0-9]/', $password)) return "Password must contain at least one number";
        
        if ($confirm_password !== null && $password !== $confirm_password) {
            return "Passwords do not match";
        }
        
        return true;
    }
    
    // Validate phone number
    public static function validatePhone($phone) {
        if (empty($phone)) return true; // Phone is optional
        
        // Remove all non-digit characters
        $clean_phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Check length (adjust for your country)
        if (strlen($clean_phone) < 10 || strlen($clean_phone) > 15) {
            return "Invalid phone number";
        }
        
        return true;
    }
    
    // Validate name
    public static function validateName($name, $field = "Name") {
        if (empty($name)) return "$field is required";
        if (strlen($name) > 100) return "$field is too long";
        if (!preg_match('/^[a-zA-Z\s\-\'\.]+$/', $name)) return "$field contains invalid characters";
        return true;
    }
    
    // Validate address
    public static function validateAddress($address) {
        if (empty($address)) return "Address is required";
        if (strlen($address) > 255) return "Address is too long";
        return true;
    }
    
    // Validate city
    public static function validateCity($city) {
        if (empty($city)) return "City is required";
        if (strlen($city) > 50) return "City is too long";
        if (!preg_match('/^[a-zA-Z\s\-]+$/', $city)) return "City contains invalid characters";
        return true;
    }
    
    // Validate ZIP code
    public static function validateZip($zip) {
        if (empty($zip)) return "ZIP code is required";
        if (!preg_match('/^[0-9a-zA-Z\s\-]+$/', $zip)) return "Invalid ZIP code";
        return true;
    }
    
    // Validate credit card number (Luhn algorithm)
    public static function validateCreditCard($number) {
        $number = preg_replace('/\D/', '', $number);
        
        if (strlen($number) < 13 || strlen($number) > 19) {
            return "Invalid credit card number";
        }
        
        // Luhn algorithm
        $sum = 0;
        $alt = false;
        for ($i = strlen($number) - 1; $i >= 0; $i--) {
            $n = intval($number[$i]);
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n = ($n % 10) + 1;
                }
            }
            $sum += $n;
            $alt = !$alt;
        }
        
        if ($sum % 10 != 0) {
            return "Invalid credit card number";
        }
        
        return true;
    }
    
    // Validate expiry date
    public static function validateExpiry($expiry) {
        if (empty($expiry)) return "Expiry date is required";
        
        $expiry = trim($expiry);
        if (!preg_match('/^(0[1-9]|1[0-2])\/?([0-9]{2})$/', $expiry, $matches)) {
            return "Invalid expiry date format (MM/YY)";
        }
        
        $month = intval($matches[1]);
        $year = intval($matches[2]) + 2000;
        
        $current_year = intval(date('Y'));
        $current_month = intval(date('m'));
        
        if ($year < $current_year || ($year == $current_year && $month < $current_month)) {
            return "Card has expired";
        }
        
        return true;
    }
    
    // Validate CVV
    public static function validateCVV($cvv) {
        if (empty($cvv)) return "CVV is required";
        if (!preg_match('/^[0-9]{3,4}$/', $cvv)) return "Invalid CVV";
        return true;
    }
    
    // Validate file upload
    public static function validateFile($file, $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'pdf'], $max_size = 5242880) {
        if (!isset($file['error']) || $file['error'] == UPLOAD_ERR_NO_FILE) {
            return "No file uploaded";
        }
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors = [
                UPLOAD_ERR_INI_SIZE => "File exceeds upload_max_filesize directive",
                UPLOAD_ERR_FORM_SIZE => "File exceeds MAX_FILE_SIZE directive",
                UPLOAD_ERR_PARTIAL => "File was only partially uploaded",
                UPLOAD_ERR_NO_FILE => "No file was uploaded",
                UPLOAD_ERR_NO_TMP_DIR => "Missing a temporary folder",
                UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk",
                UPLOAD_ERR_EXTENSION => "A PHP extension stopped the file upload"
            ];
            return $errors[$file['error']] ?? "Unknown upload error";
        }
        
        // Check file size
        if ($file['size'] > $max_size) {
            $max_mb = $max_size / 1024 / 1024;
            return "File size exceeds maximum allowed size of {$max_mb}MB";
        }
        
        // Check file type
        $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($file_ext, $allowed_types)) {
            $allowed_str = implode(', ', $allowed_types);
            return "Invalid file type. Allowed types: {$allowed_str}";
        }
        
        // Check MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        $allowed_mimes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf'
        ];
        
        if (!in_array($mime_type, $allowed_mimes)) {
            return "Invalid file MIME type";
        }
        
        // Check for malicious content in images
        if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif'])) {
            $image_info = getimagesize($file['tmp_name']);
            if ($image_info === false) {
                return "Invalid image file";
            }
        }
        
        return true;
    }
    
    // Validate URL
    public static function validateURL($url) {
        if (empty($url)) return true;
        
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return "Invalid URL";
        }
        
        // Check for allowed protocols
        $allowed_protocols = ['http', 'https'];
        $url_parts = parse_url($url);
        if (!in_array($url_parts['scheme'], $allowed_protocols)) {
            return "URL must use HTTP or HTTPS protocol";
        }
        
        return true;
    }
    
    // Validate numeric range
    public static function validateNumeric($value, $min = null, $max = null) {
        if (!is_numeric($value)) {
            return "Must be a number";
        }
        
        $value = floatval($value);
        
        if ($min !== null && $value < $min) {
            return "Must be at least {$min}";
        }
        
        if ($max !== null && $value > $max) {
            return "Must be at most {$max}";
        }
        
        return true;
    }
    
    // Validate integer
    public static function validateInteger($value, $min = null, $max = null) {
        if (!filter_var($value, FILTER_VALIDATE_INT)) {
            return "Must be an integer";
        }
        
        $value = intval($value);
        
        if ($min !== null && $value < $min) {
            return "Must be at least {$min}";
        }
        
        if ($max !== null && $value > $max) {
            return "Must be at most {$max}";
        }
        
        return true;
    }
    
    // Validate date
    public static function validateDate($date, $format = 'Y-m-d') {
        $d = DateTime::createFromFormat($format, $date);
        if (!$d || $d->format($format) !== $date) {
            return "Invalid date format (expected: {$format})";
        }
        
        // Check if date is in the future/past if needed
        $input_date = new DateTime($date);
        $today = new DateTime();
        
        if ($input_date > $today) {
            return "Date cannot be in the future";
        }
        
        return true;
    }
    
    // Validate array of items
    public static function validateArray($array, $validation_rules) {
        $errors = [];
        
        foreach ($validation_rules as $field => $rules) {
            $value = $array[$field] ?? null;
            
            foreach ($rules as $rule => $params) {
                if ($rule === 'required' && empty($value)) {
                    $errors[$field] = ucfirst($field) . " is required";
                    break;
                }
                
                if (!empty($value)) {
                    switch ($rule) {
                        case 'email':
                            $result = self::validateEmail($value);
                            if ($result !== true) $errors[$field] = $result;
                            break;
                            
                        case 'min_length':
                            if (strlen($value) < $params) {
                                $errors[$field] = ucfirst($field) . " must be at least {$params} characters";
                            }
                            break;
                            
                        case 'max_length':
                            if (strlen($value) > $params) {
                                $errors[$field] = ucfirst($field) . " must be at most {$params} characters";
                            }
                            break;
                            
                        case 'numeric':
                            $result = self::validateNumeric($value, $params['min'] ?? null, $params['max'] ?? null);
                            if ($result !== true) $errors[$field] = $result;
                            break;
                            
                        case 'regex':
                            if (!preg_match($params, $value)) {
                                $errors[$field] = ucfirst($field) . " format is invalid";
                            }
                            break;
                    }
                }
            }
        }
        
        return empty($errors) ? true : $errors;
    }
    
    // Sanitize input
    public static function sanitize($input) {
        if (is_array($input)) {
            foreach ($input as $key => $value) {
                $input[$key] = self::sanitize($value);
            }
            return $input;
        }
        
        // Remove whitespace
        $input = trim($input);
        
        // Convert special characters to HTML entities
        $input = htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        // Remove control characters
        $input = preg_replace('/[\x00-\x1F\x7F]/', '', $input);
        
        return $input;
    }
    
    // Validate and sanitize
    public static function cleanInput($input, $validation_rules = null) {
        $sanitized = self::sanitize($input);
        
        if ($validation_rules) {
            $validation_result = self::validateArray($sanitized, $validation_rules);
            if ($validation_result !== true) {
                return [
                    'success' => false,
                    'errors' => $validation_result,
                    'data' => $sanitized
                ];
            }
        }
        
        return [
            'success' => true,
            'data' => $sanitized
        ];
    }
    
    // Generate CSRF token
    public static function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    // Validate CSRF token
    public static function validateCSRFToken($token) {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}
?>