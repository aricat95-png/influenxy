<?php
/**
 * Restore User Avatars from Instagram
 * Recreates missing avatar files by downloading them from Instagram
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Load Fat-Free Framework
require_once __DIR__ . '/../vendor/autoload.php';

// Initialize Fat-Free Framework
$f3 = \Base::instance();

// Load configuration files if they exist
$configPath = __DIR__ . '/../config';
if (file_exists($configPath . '/app.php')) {
    require_once $configPath . '/app.php';
}
if (file_exists($configPath . '/database.php')) {
    $f3->config($configPath . '/database.php');
}

// Load environment
try {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
} catch (\Exception $e) {
    echo "⚠️ Could not load .env file\n";
}

// Configure database connection
$f3->set('DB', new \DB\SQL(
    'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8mb4',
    $_ENV['DB_USER'],
    $_ENV['DB_PASS'],
    [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC
    ]
));

// Services
$instagram = new \App\Services\InstagramService();
$logger = \App\Services\LoggerService::getInstance();

echo "<h1>🔄 Restore User Avatars from Instagram</h1>\n";
echo "<style>body{font-family:Arial;background:#f5f5f5;padding:20px}h1{color:#333}.success{color:green}.error{color:red}.info{color:blue}</style>\n";

try {
    $db = $f3->get('DB');
    
    // Create uploads/avatars directory if it doesn't exist
    $avatarDir = __DIR__ . '/uploads/avatars';
    if (!is_dir($avatarDir)) {
        if (!mkdir($avatarDir, 0755, true)) {
            throw new \Exception("Failed to create avatars directory: $avatarDir");
        }
        echo "<p class='success'>✅ Created avatars directory: $avatarDir</p>\n";
    }
    
    // Get all users with Instagram connections
    $users = $db->exec(
        "SELECT id, name, ig_username, avatar FROM users 
         WHERE ig_connected = 1 AND ig_username IS NOT NULL AND ig_username != ''"
    );
    
    echo "<p class='info'>📋 Found " . count($users) . " users with Instagram connections</p>\n";
    
    $updated = 0;
    $errors = 0;
    $skipped = 0;
    
    foreach ($users as $user) {
        echo "<hr><h3>👤 Processing: {$user['name']} (@{$user['ig_username']})</h3>\n";
        
        try {
            // Check if avatar file exists
            $avatarPath = null;
            if ($user['avatar']) {
                $fullAvatarPath = __DIR__ . '/' . $user['avatar'];
                if (file_exists($fullAvatarPath)) {
                    echo "<p class='info'>✅ Avatar file already exists: {$user['avatar']}</p>\n";
                    $skipped++;
                    continue;
                }
                $avatarPath = $user['avatar'];
            }
            
            // Get Instagram credentials
            $credentials = $db->exec(
                "SELECT ig_username FROM users WHERE id = ?",
                [$user['id']]
            );
            
            if (!$credentials) {
                echo "<p class='error'>❌ No credentials found</p>\n";
                $errors++;
                continue;
            }
            
            // Get profile data from Instagram
            echo "<p class='info'>🔍 Fetching Instagram profile data...</p>\n";
            $profileData = $instagram->getUserProfile($user['ig_username']);
            
            if (!$profileData || empty($profileData['profile_pic_url'])) {
                echo "<p class='error'>❌ No profile picture URL found in Instagram data</p>\n";
                $errors++;
                continue;
            }
            
            $profilePicUrl = $profileData['profile_pic_url'];
            echo "<p class='info'>📷 Found profile picture: " . substr($profilePicUrl, 0, 80) . "...</p>\n";
            
            // Download and save avatar
            $avatarFilename = "user_{$user['id']}_{$user['ig_username']}_" . time() . ".jpg";
            $avatarRelativePath = "uploads/avatars/$avatarFilename";
            $avatarFullPath = __DIR__ . "/$avatarRelativePath";
            
            echo "<p class='info'>⬇️ Downloading avatar...</p>\n";
            
            // Download image using cURL
            $ch = curl_init($profilePicUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
            
            $imageData = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            
            if ($imageData === false || $httpCode !== 200) {
                echo "<p class='error'>❌ Failed to download image. HTTP: $httpCode, Error: $error</p>\n";
                $errors++;
                continue;
            }
            
            // Save image file
            if (file_put_contents($avatarFullPath, $imageData) === false) {
                echo "<p class='error'>❌ Failed to save image to: $avatarFullPath</p>\n";
                $errors++;
                continue;
            }
            
            echo "<p class='success'>💾 Saved avatar: $avatarRelativePath (" . strlen($imageData) . " bytes)</p>\n";
            
            // Update database
            $db->exec(
                "UPDATE users SET avatar = ?, updated_at = NOW() WHERE id = ?",
                [$avatarRelativePath, $user['id']]
            );
            
            echo "<p class='success'>✅ Updated database record</p>\n";
            $updated++;
            
            // Small delay to be nice to Instagram's servers
            usleep(500000); // 0.5 seconds
            
        } catch (\Exception $e) {
            echo "<p class='error'>❌ Error processing user {$user['id']}: " . $e->getMessage() . "</p>\n";
            $logger->error("Avatar restore error for user {$user['id']}: " . $e->getMessage());
            $errors++;
        }
    }
    
    echo "<hr><h2>📊 Final Results</h2>\n";
    echo "<p class='success'>✅ <strong>Updated:</strong> $updated avatars</p>\n";
    echo "<p class='info'>⏭️ <strong>Skipped:</strong> $skipped (already exist)</p>\n";
    echo "<p class='error'>❌ <strong>Errors:</strong> $errors</p>\n";
    
    if ($updated > 0) {
        echo "<p class='success'>🎉 <strong>Avatar restoration completed successfully!</strong></p>\n";
    }
    
} catch (\Exception $e) {
    echo "<p class='error'>💥 Fatal error: " . $e->getMessage() . "</p>\n";
    $logger->error("Avatar restore script failed: " . $e->getMessage());
}

echo "<hr><p><a href='/ig/status'>🔗 Back to Instagram Status</a> | <a href='/dashboard'>🏠 Dashboard</a></p>\n";
?>
