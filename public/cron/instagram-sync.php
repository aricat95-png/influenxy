<?php
/**
 * Endpoint Web para Sincronización de Instagram
 * 
 * URL: https://influenxy.befamex.com/cron/instagram-sync.php
 * Frecuencia recomendada: Cada 30 minutos
 * Para usar en cron-job.org
 */

// Security check - only allow specific user agents or tokens
$allowedUserAgents = ['cron-job.org', 'curl', 'wget'];
$validToken = $_GET['token'] ?? '';
$expectedToken = 'influenxy_cron_2024'; // Simple security token

$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$isValidUserAgent = false;

foreach ($allowedUserAgents as $allowed) {
    if (stripos($userAgent, $allowed) !== false) {
        $isValidUserAgent = true;
        break;
    }
}

if (!$isValidUserAgent && $validToken !== $expectedToken) {
    http_response_code(403);
    echo "Access denied";
    exit;
}

// Set content type and disable browser caching
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Start output buffering for clean response
ob_start();

echo "=== INFLUENXY INSTAGRAM SYNC ===\n";
echo "Started: " . date('Y-m-d H:i:s') . " UTC\n";
echo "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n";
echo "User-Agent: " . ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown') . "\n\n";

try {
    // Include the worker script
    $workerPath = __DIR__ . '/../workers/instagram_sync.php';
    
    if (!file_exists($workerPath)) {
        throw new Exception("Worker script not found: $workerPath");
    }
    
    // Capture the worker output
    ob_start();
    $startTime = microtime(true);
    
    // Execute the worker by including it
    include $workerPath;
    
    $workerOutput = ob_get_contents();
    ob_end_clean();
    
    $duration = round(microtime(true) - $startTime, 2);
    
    echo "SUCCESS: Instagram sync completed in {$duration}s\n";
    echo "Worker output:\n";
    echo $workerOutput;
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
    http_response_code(500);
}

echo "\nFinished: " . date('Y-m-d H:i:s') . " UTC\n";
echo "=== END INSTAGRAM SYNC ===\n";

// Send the output
$output = ob_get_contents();
ob_end_clean();
echo $output;

// Log this execution
error_log("[CRON] Instagram Sync executed from " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
?>
