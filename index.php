<?php
/**
 * Influenxy - Instagram Comment Exchange Platform
 * 
 * Bootstrap file for Fat-Free Framework application
 * Handles all incoming requests and initializes the application
 */

// Set error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Set default timezone
date_default_timezone_set('UTC');

// Autoload dependencies
require_once 'vendor/autoload.php';

// Load environment variables
require_once 'config/env.php';

// Initialize Fat-Free Framework
$f3 = \Base::instance();

// Set basic configuration
$f3->set('AUTOLOAD', 'app/');
$f3->set('UI', 'app/Views/');
$f3->set('UPLOADS', 'public/uploads/');
$f3->set('LOGS', 'logs/');
$f3->set('TEMP', 'tmp/');

// Set debug mode based on environment
$f3->set('DEBUG', $_ENV['APP_DEBUG'] === 'true' ? 3 : 0);

// Configure database
$f3->set('DB', new \DB\SQL(
    'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=' . $_ENV['DB_CHARSET'],
    $_ENV['DB_USER'],
    $_ENV['DB_PASS'],
    [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        \PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4'
    ]
));

// Configure session
ini_set('session.gc_maxlifetime', $_ENV['SESSION_EXPIRE'] ?? 86400);
session_set_cookie_params([
    'lifetime' => $_ENV['SESSION_EXPIRE'] ?? 86400,
    'path' => '/',
    'domain' => '',
    'secure' => isset($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Initialize application
try {
    // Load routes
    require_once 'config/routes.php';
    
    // Initialize services
    $f3->set('logger', \App\Services\LoggerService::getInstance());
    $f3->set('instagram', new \App\Services\InstagramService());
    $f3->set('encryption', new \App\Services\EncryptionService($_ENV['APP_KEY']));
    
    // Set global variables
    $f3->set('APP_NAME', $_ENV['APP_NAME'] ?? 'Influenxy');
    $f3->set('APP_URL', $_ENV['APP_URL'] ?? 'http://localhost');
    $f3->set('SAFE_MODE', $_ENV['SAFE_MODE'] === 'true');
    
    // Run the application
    $f3->run();
    
} catch (\Exception $e) {
    // Show detailed error for debugging
    http_response_code(500);
    echo "<!DOCTYPE html><html><head><title>Error</title></head><body>";
    echo "<h1>Application Error</h1>";
    echo "<p><strong>Message:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><strong>File:</strong> " . htmlspecialchars($e->getFile()) . "</p>";
    echo "<p><strong>Line:</strong> " . $e->getLine() . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
    echo "</body></html>";
}
