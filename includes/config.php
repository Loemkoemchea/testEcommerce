<?php
session_start();

define('SITE_NAME', 'E-Shop');
define('SITE_URL', 'http://localhost/ecommerce-project');
define('ADMIN_EMAIL', 'admin@eshop.com');

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'shop');

// Telegram bot configuration
define('TELEGRAM_BOT_TOKEN', '8581941364:AAGS9iL46AWJ3Bfa0TVPnn9RrLNihJ8eubY');
define('TELEGRAM_CHAT_ID', '1299806559');

// Timezone
date_default_timezone_set('America/New_York');

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>