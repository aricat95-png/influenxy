<?php
/**
 * Avatar Sync Worker
 * Background worker for updating Instagram profile pictures
 * Optimized for minimal API usage and efficient processing
 */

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

// Database configuration handled below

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

try {
    $logger->info("Avatar sync worker started");
    
    // Ensure avatar directory exists
    $avatarDir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($avatarDir)) {
        if (!mkdir($avatarDir, 0755, true)) {
            throw new \Exception("Cannot create avatars directory: $avatarDir");
        }
        $logger->info("Created avatars directory");
    }
    
    // Get users needing avatar updates (batch processing)
    $users = $db->exec(
        "SELECT id, name, ig_username, avatar, updated_at
         FROM users 
         WHERE ig_connected = 1 
         AND ig_username IS NOT NULL 
         AND subscription_status = 'active'
         AND (
             avatar IS NULL 
             OR avatar = '' 
             OR updated_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
         )
         ORDER BY 
             CASE WHEN avatar IS NULL OR avatar = '' THEN 0 ELSE 1 END,
             updated_at ASC
         LIMIT 5"
    );
    
    $logger->info("Found " . count($users) . " users for avatar sync");
    
    if (empty($users)) {
        $logger->info("No avatar updates needed");
        exit(0);
    }
    
    $updated = 0;
    $errors = 0;
    
    foreach ($users as $user) {
        try {
            $logger->info("Processing avatar for user {$user['id']} (@{$user['ig_username']})");
            
            // Get fresh profile data
            $profileData = $instagram->getUserProfile($user['ig_username']);
            
            if (!$profileData || empty($profileData['profile_pic_url'])) {
                $logger->warning("No profile picture found for @{$user['ig_username']}");
                continue;
            }
            
            $profilePicUrl = $profileData['profile_pic_url'];
            
            // Generate new avatar filename
            $timestamp = time();
            $avatarFilename = "user_{$user['id']}_{$user['ig_username']}_{$timestamp}.jpg";
            $avatarRelativePath = "uploads/avatars/$avatarFilename";
            $avatarFullPath = __DIR__ . "/../$avatarRelativePath";
            
            // Download avatar image
            $context = stream_context_create([
                'http' => [
                    'timeout' => 30,
                    'user_agent' => 'Mozilla/5.0 (compatible; InfluenxyBot/1.0)',
                    'follow_location' => true
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false
                ]
            ]);
            
            $imageData = file_get_contents($profilePicUrl, false, $context);
            
            if ($imageData === false) {
                $logger->error("Failed to download avatar for @{$user['ig_username']}");
                $errors++;
                continue;
            }
            
            // Validate image data
            if (strlen($imageData) < 1000) { // Probably not a valid image
                $logger->error("Invalid image data for @{$user['ig_username']} (too small)");
                $errors++;
                continue;
            }
            
            // Save avatar file
            if (file_put_contents($avatarFullPath, $imageData) === false) {
                $logger->error("Failed to save avatar file for @{$user['ig_username']}");
                $errors++;
                continue;
            }
            
            // Remove old avatar file
            if ($user['avatar'] && file_exists(__DIR__ . '/../' . $user['avatar'])) {
                unlink(__DIR__ . '/../' . $user['avatar']);
                $logger->info("Removed old avatar file: {$user['avatar']}");
            }
            
            // Update database
            $db->exec(
                "UPDATE users SET avatar = ?, updated_at = NOW() WHERE id = ?",
                [$avatarRelativePath, $user['id']]
            );
            
            $fileSize = round(strlen($imageData) / 1024, 1);
            $logger->info("Avatar updated for @{$user['ig_username']} ({$fileSize} KB)");
            $updated++;
            
            // Rate limiting: delay between downloads
            usleep(1000000); // 1 second delay
            
        } catch (\Exception $e) {
            $logger->error("Avatar sync error for user {$user['id']}: " . $e->getMessage());
            $errors++;
        }
    }
    
    $logger->info("Avatar sync completed", [
        'updated' => $updated,
        'errors' => $errors,
        'processed' => count($users)
    ]);
    
} catch (\Exception $e) {
    $logger->error("Avatar sync worker failed: " . $e->getMessage());
    throw $e;
}
?>
