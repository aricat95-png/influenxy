<?php
/**
 * Endpoint Web para Detección de Posts
 * 
 * URL: https://influenxy.befamex.com/cron/posts.php
 * Frecuencia recomendada: Cada hora
 * Para usar en cron-job.org
 */

// Security check
$allowedUserAgents = ['cron-job.org', 'curl', 'wget'];
$validToken = $_GET['token'] ?? '';
$expectedToken = 'influenxy_cron_2024';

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

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

ob_start();

echo "=== INFLUENXY POST DETECTION ===\n";
echo "Started: " . date('Y-m-d H:i:s') . " UTC\n";
echo "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n\n";

try {
    $workerPath = __DIR__ . '/../workers/post_scheduler.php';
    
    if (!file_exists($workerPath)) {
        throw new Exception("Worker script not found: $workerPath");
    }
    
    ob_start();
    $startTime = microtime(true);
    
    include $workerPath;
    
    $workerOutput = ob_get_contents();
    ob_end_clean();
    
    $duration = round(microtime(true) - $startTime, 2);
    
    echo "SUCCESS: Post detection completed in {$duration}s\n";
    echo "Worker output:\n";
    echo $workerOutput;
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
    http_response_code(500);
}

echo "\nFinished: " . date('Y-m-d H:i:s') . " UTC\n";
echo "=== END POST DETECTION ===\n";

$output = ob_get_contents();
ob_end_clean();
echo $output;

error_log("[CRON] Post Detection executed from " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
?>
