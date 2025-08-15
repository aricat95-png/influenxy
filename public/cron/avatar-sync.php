<?php
/**
 * Avatar Sync Cron Job
 * Updates user avatars from Instagram periodically
 * Runs every 6 hours to keep avatars fresh without overloading API
 */

// Set execution time limit
set_time_limit(300); // 5 minutes max

// Suppress output buffering for real-time output
if (ob_get_level()) {
    ob_end_clean();
}

echo "=== INFLUENXY AVATAR SYNC ===\n";
echo "Started: " . date('Y-m-d H:i:s') . " UTC\n";
echo "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'CLI') . "\n\n";

// Security check
$expectedToken = 'influenxy_cron_2024';
$providedToken = $_GET['token'] ?? '';

if ($providedToken !== $expectedToken) {
    http_response_code(401);
    die("❌ Unauthorized: Invalid cron token\n");
}

try {
    // Load Fat-Free Framework
    require_once __DIR__ . '/../../vendor/autoload.php';
    
    // Initialize Fat-Free Framework
    $f3 = \Base::instance();
    
    // Load environment with fallback
    try {
        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
        $dotenv->load();
    } catch (\Exception $e) {
        // Fallback to direct .env file loading
        $envFile = __DIR__ . '/../../.env';
        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                if (strpos($line, '=') !== false) {
                    list($key, $value) = explode('=', $line, 2);
                    $_ENV[trim($key)] = trim($value);
                }
            }
        }
    }
    
    // Configure database connection
    
    // Configure database
    $f3->set('DB', new \DB\SQL(
        'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=' . ($_ENV['DB_CHARSET'] ?? 'utf8mb4'),
        $_ENV['DB_USER'],
        $_ENV['DB_PASS'],
        [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4'
        ]
    ));
    
    $db = $f3->get('DB');
    $instagram = new \App\Services\InstagramService();
    $logger = \App\Services\LoggerService::getInstance();
    
    $logger->info("Avatar sync cron started");
    
    // Create avatars directory if needed
    $avatarDir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($avatarDir)) {
        if (!mkdir($avatarDir, 0755, true)) {
            throw new \Exception("Failed to create avatars directory");
        }
        echo "📁 Created avatars directory\n";
    }
    
    // Get users that need avatar updates
    // Priority: users with no avatar or old avatars (older than 7 days)
    $users = $db->exec(
        "SELECT id, name, ig_username, avatar, updated_at
         FROM users 
         WHERE ig_connected = 1 
         AND ig_username IS NOT NULL 
         AND ig_username != ''
         AND subscription_status = 'active'
         AND (
             avatar IS NULL 
             OR avatar = '' 
             OR updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
         )
         ORDER BY 
             CASE WHEN avatar IS NULL OR avatar = '' THEN 0 ELSE 1 END,
             updated_at ASC
         LIMIT 10"
    );
    
    echo "👥 Found " . count($users) . " users needing avatar updates\n\n";
    
    if (empty($users)) {
        echo "✅ All avatars are up to date!\n";
        $logger->info("Avatar sync completed - no updates needed");
        exit(0);
    }
    
    $updated = 0;
    $errors = 0;
    
    foreach ($users as $user) {
        echo "📸 Processing: {$user['name']} (@{$user['ig_username']})\n";
        
        try {
            // Get profile data from Instagram API
            $profileData = $instagram->getUserProfile($user['ig_username']);
            
            if (!$profileData || empty($profileData['profile_pic_url'])) {
                echo "⚠️  No profile picture found\n";
                continue;
            }
            
            $profilePicUrl = $profileData['profile_pic_url'];
            
            // Check if this is the same URL as current avatar (to avoid unnecessary downloads)
            $needsUpdate = true;
            if ($user['avatar'] && file_exists(__DIR__ . '/../' . $user['avatar'])) {
                // For now, always update if older than 7 days
                // Could implement URL comparison later for optimization
                echo "🔄 Updating existing avatar\n";
            } else {
                echo "➕ Creating new avatar\n";
            }
            
            if ($needsUpdate) {
                // Generate new filename
                $timestamp = time();
                $avatarFilename = "user_{$user['id']}_{$user['ig_username']}_{$timestamp}.jpg";
                $avatarRelativePath = "uploads/avatars/$avatarFilename";
                $avatarFullPath = __DIR__ . "/../$avatarRelativePath";
                
                // Download image
                $ch = curl_init($profilePicUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
                
                $imageData = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($imageData === false || $httpCode !== 200) {
                    echo "❌ Failed to download (HTTP: $httpCode)\n";
                    $errors++;
                    continue;
                }
                
                // Save new avatar
                if (file_put_contents($avatarFullPath, $imageData) === false) {
                    echo "❌ Failed to save avatar file\n";
                    $errors++;
                    continue;
                }
                
                // Delete old avatar if exists
                if ($user['avatar'] && file_exists(__DIR__ . '/../' . $user['avatar'])) {
                    unlink(__DIR__ . '/../' . $user['avatar']);
                }
                
                // Update database
                $db->exec(
                    "UPDATE users SET avatar = ?, updated_at = NOW() WHERE id = ?",
                    [$avatarRelativePath, $user['id']]
                );
                
                echo "✅ Avatar updated successfully (" . round(strlen($imageData)/1024, 1) . " KB)\n";
                $updated++;
                
                $logger->info("Avatar updated for user {$user['id']} (@{$user['ig_username']})");
            }
            
            // Rate limiting: small delay between requests
            usleep(750000); // 0.75 seconds
            
        } catch (\Exception $e) {
            echo "❌ Error: " . $e->getMessage() . "\n";
            $logger->error("Avatar sync error for user {$user['id']}: " . $e->getMessage());
            $errors++;
        }
        
        echo "\n";
    }
    
    echo "📊 SUMMARY:\n";
    echo "✅ Updated: $updated avatars\n";
    echo "❌ Errors: $errors\n";
    echo "⏱️  Completed: " . date('Y-m-d H:i:s') . " UTC\n";
    
    $logger->info("Avatar sync completed", [
        'updated' => $updated,
        'errors' => $errors,
        'total_processed' => count($users)
    ]);
    
} catch (\Exception $e) {
    echo "💥 FATAL ERROR: " . $e->getMessage() . "\n";
    if (isset($logger)) {
        $logger->error("Avatar sync cron failed: " . $e->getMessage());
    }
    exit(1);
}
?>
