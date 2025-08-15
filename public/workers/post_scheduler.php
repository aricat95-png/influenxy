<?php
/**
 * Post Scheduler Worker
 * 
 * Detects new Instagram posts from users and creates comment jobs
 * Run this periodically (every 15-30 minutes) via cron job
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// Load environment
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
$commentExchange = new \App\Services\CommentExchangeService();
$userModel = new \App\Models\User();

$logger->info('Post scheduler worker started');

try {
    // Get users with active subscriptions and Instagram connected
    $activeUsers = $userModel->getUsersBySubscription('active');
    $logger->info('Found ' . count($activeUsers) . ' active users with subscriptions');

    $totalPostsProcessed = 0;
    $totalJobsCreated = 0;

    foreach ($activeUsers as $user) {
        if (!$user['ig_connected']) {
            continue;
        }

        try {
            $logger->info("Processing user: {$user['name']} (@{$user['ig_username']})", [
                'user_id' => $user['id']
            ]);

            // Get user's Instagram credentials
            $credentials = $userModel->getInstagramCredentials($user['id']);
            if (!$credentials) {
                $logger->warning("No Instagram credentials found for user {$user['id']}");
                continue;
            }

            // Fetch recent posts from Instagram (limit to 3 for faster processing)
            $recentPosts = $instagram->getRecentPosts($credentials['username'], 3);
            $logger->info("Fetched " . count($recentPosts) . " recent posts for @{$user['ig_username']}");

            foreach ($recentPosts as $post) {
                // Check if post already exists in database
                $db = $f3->get('DB');
                $existingPost = $db->exec(
                    'SELECT id, comment_jobs_created FROM ig_posts WHERE media_id = ?',
                    [$post['id']]
                );

                if ($existingPost && $existingPost[0]['comment_jobs_created']) {
                    // Post already processed, skip
                    continue;
                }

                if (!$existingPost) {
                    // Insert new post with media_url
                    $db->exec(
                        'INSERT INTO ig_posts (author_user_id, media_id, shortcode, permalink, caption, media_type, media_url, likes_count, comments_count, posted_at, fetched_at) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                        [
                            $user['id'],
                            $post['id'],
                            $post['shortcode'],
                            $post['permalink'],
                            $post['caption'] ?? '',
                            $post['media_type'] ?? 'image',
                            $post['media_url'] ?? '',
                            $post['like_count'] ?? 0,
                            $post['comment_count'] ?? 0,
                            date('Y-m-d H:i:s', $post['timestamp'] ?? time())
                        ]
                    );
                    $postId = $db->lastInsertId();
                    
                    $logger->info("Inserted new post: {$post['shortcode']}", [
                        'post_id' => $postId,
                        'user_id' => $user['id']
                    ]);
                } else {
                    $postId = $existingPost[0]['id'];
                }

                // Create comment jobs for this post
                $postData = [
                    'id' => $postId,
                    'shortcode' => $post['shortcode'],
                    'permalink' => $post['permalink'],
                    'caption' => $post['caption'] ?? '',
                    'media_type' => $post['media_type'] ?? 'image',
                    'likes_count' => $post['like_count'] ?? $post['likes_count'] ?? 0,
                    'comments_count' => $post['comment_count'] ?? $post['comments_count'] ?? 0,
                ];

                $jobs = $commentExchange->createCommentJobsForPost($postData, $user['id']);
                $totalJobsCreated += count($jobs);

                // Mark post as processed
                $db->exec(
                    'UPDATE ig_posts SET comment_jobs_created = 1, last_commented_at = NOW() WHERE id = ?',
                    [$postId]
                );

                $totalPostsProcessed++;
                $logger->info("Created " . count($jobs) . " comment jobs for post {$post['shortcode']}");

                // Add small delay to be respectful
                usleep(500000); // 0.5 seconds instead of 2
            }

            // Update user's Instagram stats
            if (!empty($recentPosts)) {
                $userProfile = $instagram->getUserProfile($credentials['username']);
                if ($userProfile) {
                    $userModel->updateInstagramStats($user['id'], [
                        'followers_count' => $userProfile['followers_count'] ?? $user['followers_count'],
                        'following_count' => $userProfile['following_count'] ?? $user['following_count'],
                        'posts_count' => $userProfile['posts_count'] ?? $user['posts_count']
                    ]);
                }
            }

            // Clean up: Keep only the 3 most recent posts for this user
            $recentPostsIds = $db->exec(
                "SELECT id FROM ig_posts WHERE author_user_id = ? ORDER BY posted_at DESC, fetched_at DESC LIMIT 3",
                [$user['id']]
            );
            
            if (!empty($recentPostsIds)) {
                $idsToKeep = array_column($recentPostsIds, 'id');
                $placeholders = str_repeat('?,', count($idsToKeep) - 1) . '?';
                $db->exec(
                    "DELETE FROM ig_posts WHERE author_user_id = ? AND id NOT IN ({$placeholders})",
                    array_merge([$user['id']], $idsToKeep)
                );
            }

            // Add delay between users
            usleep(1000000); // 1 second instead of 5

        } catch (\Exception $e) {
            $logger->error("Error processing user {$user['id']}: " . $e->getMessage(), [
                'user_id' => $user['id'],
                'username' => $user['ig_username']
            ]);
            continue;
        }
    }

    $logger->info('Post scheduler completed', [
        'users_processed' => count($activeUsers),
        'posts_processed' => $totalPostsProcessed,
        'jobs_created' => $totalJobsCreated
    ]);

    // Clean up old processed posts (older than 7 days)
    $db = $f3->get('DB');
    $cleanedPosts = $db->exec(
        'DELETE FROM ig_posts WHERE fetched_at < DATE_SUB(NOW(), INTERVAL 7 DAY)'
    );
    
    if ($cleanedPosts > 0) {
        $logger->info("Cleaned up {$cleanedPosts} old posts");
    }

} catch (\Exception $e) {
    $logger->error('Post scheduler failed: ' . $e->getMessage(), [
        'trace' => $e->getTraceAsString()
    ]);
    exit(1);
}

$logger->info('Post scheduler worker finished successfully');
exit(0);
