<?php
/**
 * Fix inconsistent ig_status values
 * Sets ig_status = 'connected' where ig_connected = 1
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Load Fat-Free Framework
require_once __DIR__ . '/../vendor/autoload.php';
$f3 = \Base::instance();

// Load environment
try {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
} catch (\Exception $e) {
    echo "⚠️ Could not load .env file\n";
}

// Configure database
$f3->set('DB', new \DB\SQL(
    'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8mb4',
    $_ENV['DB_USER'],
    $_ENV['DB_PASS'],
    [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
));

$db = $f3->get('DB');

echo "<h1>🔧 Fix Instagram Status Inconsistencies</h1>\n";
echo "<style>body{font-family:Arial;padding:20px}.success{color:green}.error{color:red}</style>\n";

try {
    // Find users with inconsistent status
    $inconsistentUsers = $db->exec(
        "SELECT id, name, ig_username, ig_connected, ig_status 
         FROM users 
         WHERE ig_connected = 1 AND ig_status != 'connected'"
    );
    
    echo "<h2>📋 Users with Inconsistent Status</h2>\n";
    echo "<p>Found " . count($inconsistentUsers) . " users with inconsistent ig_status</p>\n";
    
    if (empty($inconsistentUsers)) {
        echo "<p class='success'>✅ All users have consistent status!</p>\n";
    } else {
        echo "<table border='1' style='border-collapse:collapse;margin:20px 0'>\n";
        echo "<tr><th>ID</th><th>Name</th><th>IG Username</th><th>ig_connected</th><th>ig_status</th></tr>\n";
        
        foreach ($inconsistentUsers as $user) {
            echo "<tr>\n";
            echo "<td>{$user['id']}</td>\n";
            echo "<td>{$user['name']}</td>\n";
            echo "<td>{$user['ig_username']}</td>\n";
            echo "<td>" . ($user['ig_connected'] ? 'YES' : 'NO') . "</td>\n";
            echo "<td>{$user['ig_status']}</td>\n";
            echo "</tr>\n";
        }
        echo "</table>\n";
        
        // Fix the inconsistencies
        echo "<h2>🔧 Fixing Status</h2>\n";
        $result = $db->exec(
            "UPDATE users 
             SET ig_status = 'connected' 
             WHERE ig_connected = 1 AND ig_status != 'connected'"
        );
        
        echo "<p class='success'>✅ Updated {$result} user(s) to 'connected' status</p>\n";
        
        // Also update disconnected users
        $result2 = $db->exec(
            "UPDATE users 
             SET ig_status = 'disconnected' 
             WHERE ig_connected = 0 AND ig_status != 'disconnected'"
        );
        
        echo "<p class='success'>✅ Updated {$result2} user(s) to 'disconnected' status</p>\n";
    }
    
    // Show final status
    echo "<h2>📊 Final Status Report</h2>\n";
    $finalStatus = $db->exec(
        "SELECT 
            ig_status,
            COUNT(*) as count
         FROM users 
         GROUP BY ig_status"
    );
    
    echo "<table border='1' style='border-collapse:collapse;margin:20px 0'>\n";
    echo "<tr><th>Status</th><th>Count</th></tr>\n";
    foreach ($finalStatus as $status) {
        echo "<tr><td>{$status['ig_status']}</td><td>{$status['count']}</td></tr>\n";
    }
    echo "</table>\n";
    
    echo "<p class='success'>🎉 Instagram status fix completed!</p>\n";
    
} catch (\Exception $e) {
    echo "<p class='error'>❌ Error: " . $e->getMessage() . "</p>\n";
}

echo "<hr><p><a href='/ig/status'>🔗 Check Instagram Status</a> | <a href='/dashboard'>🏠 Dashboard</a></p>\n";
?>
