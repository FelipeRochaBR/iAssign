<?php
/**
 * Database Configuration for iFractions
 * LInE - Free Education, Private Data
 */

// Database credentials
require_once __DIR__ . '/env_loader.php';
define('DB_HOST', ifr_env('DB_HOST', 'localhost'));
define('DB_USER', ifr_env('DB_USER', 'ifracoes_app'));
define('DB_PASSWORD', ifr_env('DB_PASS', ''));
define('DB_NAME', ifr_env('DB_NAME', 'db_ifraction'));

// Disable strict exception mode — compatibility with PHP 7.x and 8.x
mysqli_report(MYSQLI_REPORT_OFF);

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

// Check connection
if ($conn->connect_error) {
    error_log("iFrações DB connection failed: " . $conn->connect_error);
    http_response_code(500);
    die("Erro interno do servidor. Tente novamente mais tarde.");
}

// Set charset to utf8mb4
$conn->set_charset("utf8mb4");

// Define API response functions
function sendJsonResponse($success, $message, $data = null, $statusCode = 200) {
    header('Content-Type: application/json');
    http_response_code($statusCode);
    
    $response = [
        'success' => $success,
        'message' => $message
    ];
    
    if ($data !== null) {
        $response['data'] = $data;
    }
    
    echo json_encode($response);
    exit;
}

// Security function to prevent SQL injection
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

?>
