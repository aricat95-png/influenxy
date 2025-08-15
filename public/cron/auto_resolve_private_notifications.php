<?php
/**
 * Auto-resolve private account notifications for accounts that are now public
 * Runs every 5 minutes to check if previously private accounts are now public
 */

// Verificación de token de seguridad
$expectedToken = 'influenxy_cron_2024';
$providedToken = $_GET['token'] ?? '';

if ($providedToken !== $expectedToken) {
    http_response_code(403);
    die('Access denied');
}

require_once '../../vendor/autoload.php';

echo "=== INFLUENXY AUTO-RESOLVE PRIVATE NOTIFICATIONS ===\n";
echo "Started: " . date('Y-m-d H:i:s') . " UTC\n";
echo "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'CLI') . "\n\n";

try {
    // Load environment
    $envFile = '../../.env';
    if (file_exists($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $_ENV[trim($key)] = trim($value);
            }
        }
    }

    // Initialize F3 and services
    $f3 = \Base::instance();
    $f3->set('AUTOLOAD', __DIR__ . '/../../app/');
    
    // Database connection
    $dsn = "mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4";
    $pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    
    // Initialize Instagram service
    $instagram = new \App\Services\InstagramService();
    $logger = \App\Services\LoggerService::getInstance();
    
    echo "📋 Checking unresolved private account notifications...\n";
    
    // Get all unresolved private account notifications
    $stmt = $pdo->prepare("
        SELECT n.*, u.ig_username, u.ig_connected 
        FROM user_notifications n
        INNER JOIN users u ON n.user_id = u.id
        WHERE n.type = 'account_private' 
        AND n.is_resolved = 0 
        AND u.ig_connected = 1
        ORDER BY n.created_at ASC
    ");
    $stmt->execute();
    $notifications = $stmt->fetchAll();
    
    if (empty($notifications)) {
        echo "✅ No unresolved private account notifications found.\n";
        echo "=== COMPLETED ===\n";
        exit;
    }
    
    echo "🔍 Found " . count($notifications) . " unresolved notification(s) to check.\n\n";
    
    $resolved = 0;
    $errors = 0;
    $stillPrivate = 0;
    
    foreach ($notifications as $notification) {
        $userId = $notification['user_id'];
        $username = $notification['ig_username'];
        $notificationId = $notification['id'];
        
        echo "🔍 Checking @{$username} (User ID: {$userId})...\n";
        
        try {
            // Check current account status via API
            $profileData = $instagram->getUserProfile($username);
            $isPrivate = $profileData['is_private'] ?? null;
            
            if ($isPrivate === false) {
                // Account is now public - resolve the notification
                $stmt = $pdo->prepare("
                    UPDATE user_notifications 
                    SET is_resolved = 1, resolved_at = NOW() 
                    WHERE id = ?
                ");
                $result = $stmt->execute([$notificationId]);
                
                if ($result) {
                    echo "✅ RESOLVED: @{$username} is now public (Notification ID: {$notificationId})\n";
                    $resolved++;
                    
                    $logger->info("Auto-resolved private account notification", [
                        'user_id' => $userId,
                        'username' => $username,
                        'notification_id' => $notificationId,
                        'resolved_by' => 'cron_auto_resolve'
                    ]);
                } else {
                    echo "❌ Failed to update notification {$notificationId} for @{$username}\n";
                    $errors++;
                }
            } elseif ($isPrivate === true) {
                echo "🔒 Still private: @{$username}\n";
                $stillPrivate++;
            } else {
                echo "❓ Unknown status for @{$username} (API returned null)\n";
                $errors++;
            }
            
        } catch (\Exception $e) {
            echo "❌ Error checking @{$username}: " . $e->getMessage() . "\n";
            $errors++;
            
            $logger->error("Failed to check account privacy status", [
                'user_id' => $userId,
                'username' => $username,
                'error' => $e->getMessage()
            ]);
        }
        
        // Small delay to avoid rate limiting
        usleep(500000); // 0.5 seconds
    }
    
    echo "\n=== SUMMARY ===\n";
    echo "📊 Notifications checked: " . count($notifications) . "\n";
    echo "✅ Resolved (now public): {$resolved}\n";
    echo "🔒 Still private: {$stillPrivate}\n";
    echo "❌ Errors: {$errors}\n";
    echo "=== COMPLETED at " . date('Y-m-d H:i:s') . " UTC ===\n";
    
    // Log summary
    $logger->info("Auto-resolve private notifications completed", [
        'total_checked' => count($notifications),
        'resolved' => $resolved,
        'still_private' => $stillPrivate,
        'errors' => $errors
    ]);
    
} catch (\Exception $e) {
    echo "💥 CRITICAL ERROR: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    
    if (isset($logger)) {
        $logger->error("Auto-resolve cron failed", [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
    }
    
    http_response_code(500);
}
?>
