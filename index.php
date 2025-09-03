<?php
// Handle OPTIONS requests first
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    http_response_code(200);
    exit();
}

// Get request URI and method
$requestUri = $_SERVER['REQUEST_URI'];
$requestMethod = $_SERVER['REQUEST_METHOD'];

// Remove query string from URI
$uri = parse_url($requestUri, PHP_URL_PATH);

// Remove base path if running in subdirectory
$basePath = dirname($_SERVER['SCRIPT_NAME']);
if ($basePath !== '/') {
    $uri = str_replace($basePath, '', $uri);
}

// Handle static assets directly
if (strpos($uri, '/assets/') === 0) {
    $file = './dist/public' . $uri;
    if (file_exists($file)) {
        $ext = pathinfo($file, PATHINFO_EXTENSION);
        $mimeTypes = [
            'css' => 'text/css',
            'js' => 'application/javascript',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
        ];
        $mimeType = $mimeTypes[$ext] ?? 'application/octet-stream';
        
        header('Content-Type: ' . $mimeType);
        header('Access-Control-Allow-Origin: *');
        readfile($file);
        exit();
    } else {
        http_response_code(404);
        exit();
    }
}

require_once 'config/database.php';
require_once 'models/Database.php';
require_once 'controllers/ApiController.php';

// Initialize database
$database = new Database();
$db = $database->getConnection();

// Initialize API controller
$api = new ApiController($db);

// Route the request
$api->handleRequest($requestMethod, $uri);
?>