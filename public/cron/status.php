<?php
/**
 * Status de Cron Jobs - Monitoreo y Verificación
 * 
 * URL: https://influenxy.befamex.com/cron/status.php
 * Para verificar el estado del sistema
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

// Allow browser access for admin monitoring
$isBrowser = strpos($userAgent, 'Mozilla') !== false;

if (!$isValidUserAgent && $validToken !== $expectedToken && !$isBrowser) {
    http_response_code(403);
    echo "Access denied";
    exit;
}

if ($isBrowser) {
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html><html><head><title>Influenxy Cron Status</title>";
    echo "<style>body{font-family:monospace;background:#f5f5f5;padding:20px;} .success{color:green;} .error{color:red;} .info{color:blue;} .warning{color:orange;}</style>";
    echo "</head><body>";
    echo "<h1>🚀 Influenxy Cron Jobs Status</h1>";
} else {
    header('Content-Type: text/plain; charset=utf-8');
}

header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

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
    
    echo ($isBrowser ? "<h2>📊 System Status</h2>" : "=== SYSTEM STATUS ===\n");
    echo ($isBrowser ? "<p>Checked: " . date('Y-m-d H:i:s') . " UTC</p>" : "Checked: " . date('Y-m-d H:i:s') . " UTC\n\n");
    
    // Check database connection
    echo ($isBrowser ? "<p class='success'>✅ Database: Connected</p>" : "✅ Database: Connected\n");
    
    // Check users with Instagram connected
    $igUsers = $db->exec('SELECT COUNT(*) as count FROM users WHERE ig_connected = 1');
    $igCount = $igUsers[0]['count'] ?? 0;
    echo ($isBrowser ? "<p class='info'>👥 Users with Instagram: $igCount</p>" : "👥 Users with Instagram: $igCount\n");
    
    // Check recent activity
    $recentActivity = $db->exec(
        'SELECT COUNT(*) as count FROM activity_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    );
    $activityCount = $recentActivity[0]['count'] ?? 0;
    echo ($isBrowser ? "<p class='info'>📊 Activity (24h): $activityCount events</p>" : "📊 Activity (24h): $activityCount events\n");
    
    // Check comment jobs status
    $pendingJobs = $db->exec('SELECT COUNT(*) as count FROM comment_jobs WHERE status = "pending"');
    $pendingCount = $pendingJobs[0]['count'] ?? 0;
    
    $completedJobs = $db->exec(
        'SELECT COUNT(*) as count FROM comment_jobs WHERE status = "completed" AND executed_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    );
    $completedCount = $completedJobs[0]['count'] ?? 0;
    
    echo ($isBrowser ? "<p class='info'>⏳ Pending comment jobs: $pendingCount</p>" : "⏳ Pending comment jobs: $pendingCount\n");
    echo ($isBrowser ? "<p class='success'>✅ Completed jobs (24h): $completedCount</p>" : "✅ Completed jobs (24h): $completedCount\n");
    
    // Check Instagram posts
    $recentPosts = $db->exec(
        'SELECT COUNT(*) as count FROM ig_posts WHERE fetched_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    );
    $postsCount = $recentPosts[0]['count'] ?? 0;
    echo ($isBrowser ? "<p class='info'>📷 Posts imported (24h): $postsCount</p>" : "📷 Posts imported (24h): $postsCount\n");
    
    // Check for stuck jobs
    $stuckJobs = $db->exec(
        'SELECT COUNT(*) as count FROM comment_jobs WHERE status = "processing" AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)'
    );
    $stuckCount = $stuckJobs[0]['count'] ?? 0;
    
    if ($stuckCount > 0) {
        echo ($isBrowser ? "<p class='warning'>⚠️ Stuck jobs detected: $stuckCount</p>" : "⚠️ Stuck jobs detected: $stuckCount\n");
    } else {
        echo ($isBrowser ? "<p class='success'>✅ No stuck jobs</p>" : "✅ No stuck jobs\n");
    }
    
    // Check worker files
    echo ($isBrowser ? "<h3>🔧 Worker Files Status</h3>" : "\n🔧 Worker Files Status:\n");
    
    $workers = [
        'instagram_sync.php' => 'Instagram Sync',
        'comment_executor.php' => 'Comment Executor',
        'post_scheduler.php' => 'Post Scheduler'
    ];
    
    foreach ($workers as $file => $name) {
        $path = __DIR__ . "/../workers/$file";
        if (file_exists($path)) {
            echo ($isBrowser ? "<p class='success'>✅ $name: Available</p>" : "✅ $name: Available\n");
        } else {
            echo ($isBrowser ? "<p class='error'>❌ $name: Missing</p>" : "❌ $name: Missing\n");
        }
    }
    
    // Cron endpoints status
    echo ($isBrowser ? "<h3>🌐 Cron Endpoints</h3>" : "\n🌐 Cron Endpoints:\n");
    
    $endpoints = [
        'comments.php' => 'Comment Processing (every 5 min)',
        'instagram-sync.php' => 'Instagram Sync (every 30 min)',
        'posts.php' => 'Post Detection (hourly)',
        'cleanup.php' => 'Database Cleanup (daily)'
    ];
    
    foreach ($endpoints as $file => $desc) {
        $url = "https://influenxy.befamex.com/cron/$file?token=influenxy_cron_2024";
        echo ($isBrowser ? 
            "<p class='info'>🔗 <a href='$url' target='_blank'>$desc</a></p>" : 
            "🔗 $desc: https://influenxy.befamex.com/cron/$file?token=influenxy_cron_2024\n"
        );
    }
    
    // System recommendations
    echo ($isBrowser ? "<h3>💡 Recommendations</h3>" : "\n💡 Recommendations:\n");
    
    if ($igCount == 0) {
        echo ($isBrowser ? "<p class='warning'>⚠️ No users have connected Instagram accounts</p>" : "⚠️ No users have connected Instagram accounts\n");
    }
    
    if ($pendingCount > 50) {
        echo ($isBrowser ? "<p class='warning'>⚠️ High number of pending jobs - consider increasing comment processing frequency</p>" : "⚠️ High number of pending jobs - consider increasing frequency\n");
    }
    
    if ($postsCount == 0) {
        echo ($isBrowser ? "<p class='warning'>⚠️ No posts imported in last 24h - check Instagram sync</p>" : "⚠️ No posts imported in last 24h - check Instagram sync\n");
    }
    
} catch (Exception $e) {
    echo ($isBrowser ? "<p class='error'>ERROR: " . htmlspecialchars($e->getMessage()) . "</p>" : "ERROR: " . $e->getMessage() . "\n");
    http_response_code(500);
}

if ($isBrowser) {
    echo "<hr><p><small>Last updated: " . date('Y-m-d H:i:s') . " UTC | Refresh page for latest status</small></p>";
    echo "</body></html>";
} else {
    echo "\n=== END STATUS ===\n";
}
?>
