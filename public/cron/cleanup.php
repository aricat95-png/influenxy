<?php
/**
 * Endpoint Web para Limpieza de Datos
 * 
 * URL: https://influenxy.befamex.com/cron/cleanup.php
 * Frecuencia recomendada: Una vez al día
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

echo "=== INFLUENXY DATABASE CLEANUP ===\n";
echo "Started: " . date('Y-m-d H:i:s') . " UTC\n";
echo "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n\n";

try {
    // Load environment and initialize database
    require_once __DIR__ . '/../vendor/autoload.php';
    
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
    
    $f3 = \Base::instance();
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
    
    $db = $f3->get('DB');
    $startTime = microtime(true);
    
    echo "Database connected successfully\n\n";
    
    // Clean old activity logs (older than 30 days)
    $cleaned = $db->exec(
        'DELETE FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)'
    );
    echo "✅ Cleaned $cleaned old activity logs (30+ days)\n";
    
    // Clean old failed comment jobs (older than 7 days)
    $cleaned = $db->exec(
        'DELETE FROM comment_jobs WHERE status = "failed" AND updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)'
    );
    echo "✅ Cleaned $cleaned old failed comment jobs (7+ days)\n";
    
    // Clean old successful comment jobs (older than 14 days)
    $cleaned = $db->exec(
        'DELETE FROM comment_jobs WHERE status = "completed" AND executed_at < DATE_SUB(NOW(), INTERVAL 14 DAY)'
    );
    echo "✅ Cleaned $cleaned old completed comment jobs (14+ days)\n";
    
    // Clean old Instagram posts (older than 60 days)
    $cleaned = $db->exec(
        'DELETE FROM ig_posts WHERE fetched_at < DATE_SUB(NOW(), INTERVAL 60 DAY)'
    );
    echo "✅ Cleaned $cleaned old Instagram posts (60+ days)\n";
    
    // Clean old rate limit records (older than 7 days)
    $cleaned = $db->exec(
        'DELETE FROM user_rate_limits WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY)'
    );
    echo "✅ Cleaned $cleaned old rate limit records (7+ days)\n";
    
    // Optimize important tables
    $tables = ['activity_logs', 'comment_jobs', 'ig_posts', 'users', 'campaigns'];
    foreach ($tables as $table) {
        try {
            $db->exec("OPTIMIZE TABLE $table");
            echo "🔧 Optimized table: $table\n";
        } catch (Exception $e) {
            echo "⚠️ Failed to optimize table $table: " . $e->getMessage() . "\n";
        }
    }
    
    // Get database size info
    $sizeInfo = $db->exec(
        "SELECT 
            ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS total_mb,
            COUNT(*) AS total_tables
         FROM information_schema.TABLES 
         WHERE table_schema = ?",
        [$_ENV['DB_NAME']]
    );
    
    if (!empty($sizeInfo)) {
        echo "\n📊 Database size: " . $sizeInfo[0]['total_mb'] . " MB\n";
        echo "📊 Total tables: " . $sizeInfo[0]['total_tables'] . "\n";
    }
    
    $duration = round(microtime(true) - $startTime, 2);
    echo "\nSUCCESS: Database cleanup completed in {$duration}s\n";
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
    http_response_code(500);
}

echo "\nFinished: " . date('Y-m-d H:i:s') . " UTC\n";
echo "=== END DATABASE CLEANUP ===\n";

$output = ob_get_contents();
ob_end_clean();
echo $output;

error_log("[CRON] Database Cleanup executed from " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
?>
