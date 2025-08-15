<?php
/**
 * Instagram Sync Worker
 * 
 * Actualiza periódicamente los datos de perfil e importa posts de usuarios conectados
 * Ejecutar cada 30 minutos para mantener datos actualizados
 * 
 * Uso: php workers/instagram_sync.php [--force] [--user-id=123]
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// Parse command line arguments
$options = getopt('', ['force', 'user-id::']);
$forceUpdate = isset($options['force']);
$specificUserId = isset($options['user-id']) ? (int)$options['user-id'] : null;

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
$instagram = new \App\Services\InstagramService();
$userModel = new \App\Models\User();
$db = $f3->get('DB');

$logger->info('Instagram sync worker started', [
    'force_update' => $forceUpdate,
    'specific_user' => $specificUserId
]);

try {
    // Get users with Instagram connected
    if ($specificUserId) {
        $users = $db->exec(
            'SELECT * FROM users WHERE id = ? AND ig_connected = 1 AND ig_username IS NOT NULL',
            [$specificUserId]
        );
    } else {
        // Get all users with Instagram connected, prioritizing those not updated recently
        $users = $db->exec(
            'SELECT * FROM users 
             WHERE ig_connected = 1 AND ig_username IS NOT NULL 
             ORDER BY updated_at ASC 
             LIMIT 50'
        );
    }

    $logger->info('Found ' . count($users) . ' users with Instagram connected');

    $usersUpdated = 0;
    $postsImported = 0;
    $errors = 0;

    foreach ($users as $user) {
        try {
            $logger->info("Syncing data for user: {$user['name']} (@{$user['ig_username']})", [
                'user_id' => $user['id']
            ]);

            // Skip if user was updated recently (unless forced)
            if (!$forceUpdate) {
                $lastUpdate = new DateTime($user['updated_at']);
                $now = new DateTime();
                $hoursSinceUpdate = $now->diff($lastUpdate)->h + ($now->diff($lastUpdate)->days * 24);
                
                if ($hoursSinceUpdate < 2) { // Skip if updated less than 2 hours ago
                    $logger->info("Skipping user {$user['id']} - updated {$hoursSinceUpdate} hours ago");
                    continue;
                }
            }

            // 1. Update profile data
            try {
                $profileData = $instagram->getUserProfile($user['ig_username']);
                
                if ($profileData) {
                    $userModel->updateInstagramStats($user['id'], [
                        'followers_count' => $profileData['followers_count'],
                        'following_count' => $profileData['following_count'],
                        'posts_count' => $profileData['posts_count'],
                        'ig_bio' => $profileData['bio'],
                        'ig_website' => $profileData['website']
                    ]);

                    $logger->info("Updated profile for @{$user['ig_username']}", [
                        'followers' => $profileData['followers_count'],
                        'posts' => $profileData['posts_count'],
                        'is_private' => $profileData['is_private'] ?? 'unknown'
                    ]);
                    
                    // Check if account is private and handle notifications
                    try {
                        $notificationService = new \App\Services\NotificationService();
                        
                        if (!empty($profileData['is_private']) && $profileData['is_private']) {
                            // Account is private - create or update notification
                            $notificationService->createNotification(
                                $user['id'],
                                'account_private',
                                'Instagram Account is Private',
                                'Your Instagram account is set to private. For the comment exchange system to work properly, your account needs to be public so other users can view and comment on your posts. Please change your account to public in your Instagram settings. After making it public, wait 1-5 minutes for the system to automatically detect the change.',
                                'high',
                                [
                                    'action_required' => true,
                                    'instagram_username' => $user['ig_username'],
                                    'solution' => 'Change your Instagram account to public in your privacy settings',
                                    'detected_by' => 'cron_sync',
                                    'action_url' => '/ig/status',
                                    'wait_time' => '1-5 minutes for automatic detection'
                                ]
                            );
                            
                            $logger->warning("Private account detected for @{$user['ig_username']}", [
                                'user_id' => $user['id'],
                                'notification_created' => true
                            ]);
                        } else {
                            // Account is public - resolve any existing private account notifications
                            $result = $db->exec(
                                "UPDATE user_notifications 
                                 SET is_resolved = 1, resolved_at = NOW() 
                                 WHERE user_id = ? AND type = 'account_private' AND is_resolved = 0",
                                [$user['id']]
                            );
                            
                            if ($result > 0) {
                                $logger->info("Resolved private account notifications for @{$user['ig_username']}", [
                                    'user_id' => $user['id'],
                                    'notifications_resolved' => $result
                                ]);
                            }
                        }
                    } catch (\Exception $e) {
                        $logger->warning("Failed to handle private account notification for user {$user['id']}", [
                            'error' => $e->getMessage()
                        ]);
                    }
                    
                    $usersUpdated++;
                }
            } catch (\Exception $e) {
                $logger->error("Failed to update profile for user {$user['id']}: " . $e->getMessage());
                $errors++;
            }

            // 2. Import recent posts (only if not done recently)
            try {
                $lastPostCheck = $db->exec(
                    'SELECT MAX(fetched_at) as last_check FROM ig_posts WHERE author_user_id = ?',
                    [$user['id']]
                );
                
                $shouldCheckPosts = $forceUpdate;
                if (!$shouldCheckPosts && $lastPostCheck && $lastPostCheck[0]['last_check']) {
                    $lastCheck = new DateTime($lastPostCheck[0]['last_check']);
                    $hoursSinceCheck = $now->diff($lastCheck)->h + ($now->diff($lastCheck)->days * 24);
                    $shouldCheckPosts = $hoursSinceCheck >= 1; // Check posts every hour
                }

                if ($shouldCheckPosts) {
                    // Use the optimized sync method that handles captions and media URLs correctly
                    $syncResult = $instagram->syncPostsToDatabase($user['id'], $user['ig_username']);
                    
                    if ($syncResult['success']) {
                        $postsImported += $syncResult['synced'];
                        $logger->info("Posts synced for @{$user['ig_username']}", [
                            'synced' => $syncResult['synced'],
                            'updated' => $syncResult['updated'],
                            'total_posts' => $syncResult['total_posts']
                        ]);
                    } else {
                        $logger->error("Failed to sync posts for @{$user['ig_username']}: {$syncResult['error']}");
                    }
                }
            } catch (\Exception $e) {
                $logger->error("Failed to import posts for user {$user['id']}: " . $e->getMessage());
                $errors++;
            }

            // 3. Update user's last sync time
            $db->exec(
                'UPDATE users SET updated_at = NOW() WHERE id = ?',
                [$user['id']]
            );

            // Add delay to be respectful to the API
            sleep(3);

        } catch (\Exception $e) {
            $logger->error("Error syncing user {$user['id']}: " . $e->getMessage(), [
                'user_id' => $user['id'],
                'username' => $user['ig_username'] ?? 'unknown'
            ]);
            $errors++;
            continue;
        }
    }

    // Clean up old posts (keep only last 30 days)
    $cleanedPosts = $db->exec(
        'DELETE FROM ig_posts WHERE fetched_at < DATE_SUB(NOW(), INTERVAL 30 DAY)'
    );
    
    if ($cleanedPosts > 0) {
        $logger->info("Cleaned up {$cleanedPosts} old posts (older than 30 days)");
    }

    $logger->info('Instagram sync completed successfully', [
        'users_processed' => count($users),
        'users_updated' => $usersUpdated,
        'posts_imported' => $postsImported,
        'errors' => $errors
    ]);

    // Exit with appropriate code
    exit($errors > 0 ? 1 : 0);

} catch (\Exception $e) {
    $logger->error('Instagram sync worker failed: ' . $e->getMessage(), [
        'trace' => $e->getTraceAsString()
    ]);
    exit(1);
}
