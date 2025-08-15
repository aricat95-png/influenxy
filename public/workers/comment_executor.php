<?php
/**
 * Comment Executor Worker
 * 
 * Executes pending comment jobs at their scheduled times
 * Run this frequently (every 5-10 minutes) via cron job
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// Load environment
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
$dotenv->load();

// Initialize F3
$f3 = \Base::instance();
$f3->set('AUTOLOAD', __DIR__ . '/../../app/');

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

// Initialize services
$logger = \App\Services\LoggerService::getInstance();
$commentExchange = new \App\Services\CommentExchangeService();

$logger->info('Comment executor worker started');

try {
    // Process pending comment jobs
    $maxJobs = 20; // Process max 20 jobs per run to avoid overloading
    $results = $commentExchange->processPendingJobs($maxJobs);
    
    $successful = 0;
    $failed = 0;
    $retries = 0;

    foreach ($results as $result) {
        if ($result['success']) {
            $successful++;
        } elseif ($result['retry']) {
            $retries++;
        } else {
            $failed++;
        }
    }

    $logger->info('Comment executor batch completed', [
        'total_processed' => count($results),
        'successful' => $successful,
        'failed' => $failed,
        'retries_scheduled' => $retries
    ]);

    // Clean up old failed jobs (older than 24 hours)
    $db = $f3->get('DB');
    $cleanedJobs = $db->exec(
        "DELETE FROM comment_jobs 
         WHERE status = 'failed' 
         AND updated_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
    );
    
    if ($cleanedJobs > 0) {
        $logger->info("Cleaned up {$cleanedJobs} old failed jobs");
    }

    // Clean up very old successful jobs (older than 7 days) to keep DB size manageable
    $cleanedSuccessful = $db->exec(
        "DELETE FROM comment_jobs 
         WHERE status = 'completed' 
         AND executed_at < DATE_SUB(NOW(), INTERVAL 7 DAY)"
    );
    
    if ($cleanedSuccessful > 0) {
        $logger->info("Cleaned up {$cleanedSuccessful} old successful jobs");
    }

    // Check for stuck jobs (processing for more than 30 minutes)
    $stuckJobs = $db->exec(
        "UPDATE comment_jobs 
         SET status = 'pending', retry_count = retry_count + 1 
         WHERE status = 'processing' 
         AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)
         AND retry_count < max_retries"
    );

    if ($stuckJobs > 0) {
        $logger->warning("Reset {$stuckJobs} stuck jobs back to pending");
    }

    // Mark jobs as failed if they've exceeded max retries
    $expiredJobs = $db->exec(
        "UPDATE comment_jobs 
         SET status = 'failed', error_message = 'Max retries exceeded' 
         WHERE status = 'processing' 
         AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)
         AND retry_count >= max_retries"
    );

    if ($expiredJobs > 0) {
        $logger->warning("Marked {$expiredJobs} jobs as failed due to max retries exceeded");
    }

} catch (\Exception $e) {
    $logger->error('Comment executor failed: ' . $e->getMessage(), [
        'trace' => $e->getTraceAsString()
    ]);
    exit(1);
}

$logger->info('Comment executor worker finished successfully');
exit(0);
