<?php

namespace App\Controllers;

use App\Models\User;
use App\Services\InstagramService;

/**
 * Instagram Controller
 * 
 * Handles Instagram account connection and management
 */
class InstagramController extends BaseController
{
    private User $userModel;
    private InstagramService $instagram;
    private $db;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
        $this->instagram = new InstagramService();
        $this->db = \Base::instance()->get('DB');
    }

    /**
     * Instagram connection status page
     * GET /ig/status
     */
    public function status(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        // Get fresh user data to check connection status
        $freshUser = $this->userModel->find($user['id']);
        $igCredentials = $this->userModel->getInstagramCredentials($user['id']);
        $igConnected = !empty($freshUser['ig_username']) && $freshUser['ig_connected'] == 1;
        
        // Get Instagram stats if connected
        $igStats = [
            'posts_this_month' => 0,
            'comments_sent' => 0,
            'success_rate' => 0,
            'last_activity' => null
        ];
        
        if ($igConnected) {
            // Get posts count for this month
            $postsThisMonth = $this->db->exec(
                "SELECT COUNT(*) as count FROM ig_posts 
                 WHERE author_user_id = ? AND fetched_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
                [$user['id']]
            );
            $igStats['posts_this_month'] = $postsThisMonth[0]['count'] ?? 0;
            
            // Get comments sent
            $commentStats = $this->db->exec(
                "SELECT COUNT(*) as total, 
                        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as successful,
                        MAX(executed_at) as last_activity
                 FROM comment_jobs 
                 WHERE commenter_user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
                [$user['id']]
            );
            
            if (!empty($commentStats[0])) {
                $stats = $commentStats[0];
                $igStats['comments_sent'] = $stats['total'] ?? 0;
                $igStats['success_rate'] = $stats['total'] > 0 ? 
                    round(($stats['successful'] / $stats['total']) * 100) : 0;
                $igStats['last_activity'] = $stats['last_activity'];
            }
        }
        
        // Get recent posts if connected (OPTIMIZED: Use DB first, then API fallback)
        $recentPosts = [];
        if ($igConnected && !empty($user['ig_username'])) {
            // First, try to get posts from database
            $dbPosts = $this->db->exec(
                "SELECT id, shortcode, permalink, caption, media_type, media_url, likes_count, comments_count, posted_at, fetched_at
                 FROM ig_posts 
                 WHERE author_user_id = ? 
                 ORDER BY posted_at DESC, fetched_at DESC 
                 LIMIT 6",
                [$user['id']]
            );
            
            if (!empty($dbPosts)) {
                // Format database posts for template
                foreach ($dbPosts as $post) {
                    $recentPosts[] = [
                        'media_id' => $post['shortcode'], // Use shortcode as the unique identifier for the modal
                        'shortcode' => $post['shortcode'],
                        'permalink' => $post['permalink'],
                        'caption' => $post['caption'],
                        'media_type' => $post['media_type'],
                        'media_url' => $post['media_url'],
                        'likes_count' => $post['likes_count'], // Match the modal property names
                        'comments_count' => $post['comments_count'], // Match the modal property names
                        'like_count' => $post['likes_count'], // Keep both for compatibility
                        'comment_count' => $post['comments_count'], // Keep both for compatibility
                        'timestamp' => strtotime($post['posted_at'] ?? $post['fetched_at']),
                        'posted_at' => $post['posted_at']
                    ];
                }
            } else {
                // Fallback to API if no posts in database
                try {
                    // Use getRecentPosts (Guzzle) since it works better
                    $apiPosts = $this->instagram->getRecentPosts($freshUser['ig_username'], 6);
                    foreach ($apiPosts as $post) {
                        $recentPosts[] = [
                            'shortcode' => $post['shortcode'],
                            'permalink' => $post['permalink'],
                            'caption' => $post['caption'],
                            'media_type' => $post['media_type'],
                            'media_url' => $post['media_url'],
                            'like_count' => $post['like_count'],
                            'comment_count' => $post['comment_count'],
                            'timestamp' => $post['timestamp'],
                            'posted_at' => date('Y-m-d H:i:s', $post['timestamp'])
                        ];
                    }
                } catch (\Exception $e) {
                    $this->logger->warning('Failed to fetch Instagram posts for status page', [
                        'username' => $freshUser['ig_username'],
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }
        
        // Get notifications for this user
        $notifications = [];
        try {
            $notificationService = new \App\Services\NotificationService();
            $notifications = $notificationService->getUnresolvedNotifications($user['id'], 10);
        } catch (\Exception $e) {
            // Notification system not installed yet, ignore
        }

        echo $this->render('instagram/status.twig', [
            'title' => 'Instagram Connection - ' . $_ENV['APP_NAME'],
            'user' => $freshUser, // Use fresh user data with latest Instagram info
            'current_user' => $freshUser, // Ensure template has current_user variable
            'ig_connected' => $igConnected,
            'ig_credentials' => $igCredentials,
            'ig_stats' => $igStats,
            'recent_posts' => $recentPosts,
            'notifications' => $notifications,
            'safe_mode' => $_ENV['SAFE_MODE'] === 'true'
        ]);
        
        // Clear session messages after displaying them
        unset($_SESSION['success'], $_SESSION['error']);
    }

    /**
     * Connect Instagram account
     * POST /ig/connect
     */
    public function connect(\Base $f3): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $user = $this->requireAuth();
            
            echo $this->render('instagram/connect.twig', [
                'title' => 'Connect Instagram - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'safe_mode' => $_ENV['SAFE_MODE'] === 'true'
            ]);
            return;
        }

        $user = $this->requireAuth();
        
        try {
            $data = $this->getParams();
            $this->validateCSRF();

            $username = trim($data['ig_username'] ?? '');
            $password = trim($data['ig_password'] ?? '');

            if (empty($username) || empty($password)) {
                throw new \RuntimeException('Instagram username and password are required');
            }

            // Remove @ symbol if present
            $username = ltrim($username, '@');

            // Check if username is already taken by another user
            $existingUser = $this->userModel->findByInstagramUsername($username);
            if ($existingUser && $existingUser['id'] !== $user['id']) {
                throw new \RuntimeException('This Instagram username is already connected to another account');
            }

            // Test Instagram connection
            $connectionResult = $this->instagram->connectAccount($username, $password);
            
            if (!$connectionResult['success']) {
                throw new \RuntimeException('Failed to connect to Instagram: Invalid credentials or account issues');
            }

            // First, validate credentials by attempting to use them
            try {
                $validationResult = $this->instagram->validateCredentials($username, $password);
                if (!$validationResult['valid']) {
                    throw new \RuntimeException($validationResult['error'] ?? 'Invalid Instagram credentials');
                }
            } catch (\Exception $e) {
                $this->logger->warning('Instagram credentials validation failed', [
                    'username' => $username,
                    'error' => $e->getMessage()
                ]);
                throw new \RuntimeException('Could not validate Instagram credentials. Please check your username and password.');
            }

            // Save encrypted credentials (only after validation)
            if ($this->userModel->connectInstagram($user['id'], $username, $password)) {
                
                // Update ig_status to connected
                $this->userModel->updateInstagramStatus($user['id'], 'connected');
                // Get fresh profile data from Instagram
                try {
                    $profileData = $this->instagram->getUserProfile($username);
                    
                    if (!empty($profileData)) {
                        // Update Instagram stats with real data
                        $this->userModel->updateInstagramStats($user['id'], [
                            'followers_count' => $profileData['followers_count'] ?? 0,
                            'following_count' => $profileData['following_count'] ?? 0,
                            'posts_count' => $profileData['posts_count'] ?? 0,
                            'ig_bio' => $profileData['bio'] ?? '',
                            'ig_website' => $profileData['website'] ?? ''
                        ]);
                        
                        // Check if account is private and create notification
                        if (!empty($profileData['is_private']) && $profileData['is_private']) {
                            try {
                                $notificationService = new \App\Services\NotificationService();
                                $notificationService->createNotification(
                                    $user['id'],
                                    'account_private',
                                    'Instagram Account is Private',
                                    'Your Instagram account is set to private. For the comment exchange system to work properly, your account needs to be public so other users can view and comment on your posts. Please change your account to public in your Instagram settings.',
                                    'high',
                                    [
                                        'action_required' => true,
                                        'instagram_username' => $username,
                                        'solution' => 'Change your Instagram account to public in your privacy settings'
                                    ]
                                );
                            } catch (\Exception $e) {
                                // Notification creation failed, but don't break the connection
                                $this->logger->warning('Failed to create private account notification', [
                                    'user_id' => $user['id'],
                                    'error' => $e->getMessage()
                                ]);
                            }
                        }
                        
                        // Download and save profile picture
                        if (!empty($profileData['profile_pic_url'])) {
                            $avatarPath = $this->downloadProfilePicture($profileData['profile_pic_url'], $user['id'], $username);
                            if ($avatarPath) {
                                $this->userModel->updateAvatar($user['id'], $avatarPath);
                            }
                        }
                    }
                } catch (\Exception $e) {
                    $this->logger->warning('Failed to fetch Instagram profile data', [
                        'username' => $username,
                        'error' => $e->getMessage()
                    ]);
                    // Continue with connection even if profile fetch fails
                }

                // Log successful connection
                $this->logActivity($user['id'], 'connect_ig', 'success', null, [
                    'username' => $username
                ]);

                $_SESSION['success'] = 'Instagram account connected successfully!';
                $this->redirect('/dashboard');
            } else {
                throw new \RuntimeException('Failed to save Instagram credentials');
            }

        } catch (\Exception $e) {
            $this->logger->error('Instagram connection failed: ' . $e->getMessage(), [
                'user_id' => $user['id'],
                'username' => $username ?? 'unknown'
            ]);

            $this->logActivity($user['id'], 'connect_ig', 'failed', null, [], $e->getMessage());

            $_SESSION['errors'] = [$e->getMessage()];
            $_SESSION['old'] = [
                'ig_username' => $username ?? '',
            ];
            echo $this->render('instagram/connect.twig', [
                'title' => 'Connect Instagram - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'safe_mode' => $_ENV['SAFE_MODE'] === 'true'
            ]);
        }
    }

    /**
     * Disconnect Instagram account
     * POST /ig/disconnect
     */
    public function disconnect(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            $this->validateCSRF();

            // Delete avatar file if it exists
            if (!empty($user['avatar']) && file_exists($user['avatar'])) {
                unlink($user['avatar']);
                $this->logger->info('Avatar file deleted', [
                    'user_id' => $user['id'],
                    'avatar_path' => $user['avatar']
                ]);
            }

            if ($this->userModel->disconnectInstagram($user['id'])) {
                // Update ig_status to disconnected
                $this->userModel->updateInstagramStatus($user['id'], 'disconnected');
                
                $this->logActivity($user['id'], 'disconnect_ig', 'success');

                $_SESSION['success'] = 'Instagram account disconnected successfully. All Instagram data has been removed.';
                $this->redirect('/dashboard');
            } else {
                throw new \RuntimeException('Failed to disconnect Instagram account');
            }

        } catch (\Exception $e) {
            $this->logger->error('Instagram disconnection failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $_SESSION['errors'] = [$e->getMessage()];
            $this->redirect('/ig/status');
        }
    }

    /**
     * Refresh Instagram profile data
     * POST /ig/refresh-profile  
     */
    public function refreshProfile(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            if (empty($user['ig_username'])) {
                throw new \RuntimeException('No Instagram account connected');
            }
            
            // Get fresh profile data
            $profileData = $this->instagram->getUserProfile($user['ig_username']);
            
            if (!empty($profileData)) {
                // Update stats
                $this->userModel->updateInstagramStats($user['id'], [
                    'followers_count' => $profileData['followers_count'] ?? 0,
                    'following_count' => $profileData['following_count'] ?? 0,
                    'posts_count' => $profileData['posts_count'] ?? 0,
                    'ig_bio' => $profileData['bio'] ?? '',
                    'ig_website' => $profileData['website'] ?? ''
                ]);
                
                // Update profile picture if changed
                if (!empty($profileData['profile_pic_url'])) {
                    $avatarPath = $this->downloadProfilePicture($profileData['profile_pic_url'], $user['id'], $user['ig_username']);
                    if ($avatarPath) {
                        $this->userModel->updateAvatar($user['id'], $avatarPath);
                    }
                }
                
                $_SESSION['success'] = 'Instagram profile data updated successfully!';
            } else {
                throw new \RuntimeException('Failed to fetch Instagram profile data');
            }
            
        } catch (\Exception $e) {
            $_SESSION['errors'] = [$e->getMessage()];
        }
        
        $this->redirect('/dashboard');
    }

    /**
     * Refresh Instagram posts
     * POST /ig/refresh
     */
    public function refresh(\Base $f3): void
    {
        $user = $this->requireAuth(); // Only require authentication, not subscription
        
        try {
            $this->validateCSRF();

            // Check rate limit
            if (!$this->checkRateLimit($user['id'], 'post_fetch', 3, 60)) {
                throw new \RuntimeException('Too many refresh attempts. Please wait before trying again.');
            }

            $credentials = $this->userModel->getInstagramCredentials($user['id']);
            if (!$credentials) {
                throw new \RuntimeException('Instagram account not connected');
            }

            // First, get fresh profile data and update it regardless of privacy status
            $profileData = $this->instagram->getUserProfile($credentials['username']);
            
            // Always update profile data first (even for private accounts)
            if (!empty($profileData)) {
                $this->userModel->updateInstagramStats($user['id'], [
                    'followers_count' => $profileData['followers_count'] ?? 0,
                    'following_count' => $profileData['following_count'] ?? 0,
                    'posts_count' => $profileData['posts_count'] ?? 0,
                    'ig_bio' => $profileData['bio'] ?? '',
                    'ig_website' => $profileData['website'] ?? ''
                ]);
                
                // Update profile picture/avatar if available
                if (!empty($profileData['profile_pic_url'])) {
                    try {
                        $avatarPath = $this->downloadProfilePicture($profileData['profile_pic_url'], $user['id'], $credentials['username']);
                        if ($avatarPath) {
                            $this->userModel->updateAvatar($user['id'], $avatarPath);
                            $this->logger->info('Updated Instagram avatar', [
                                'user_id' => $user['id'],
                                'avatar_path' => $avatarPath
                            ]);
                        }
                    } catch (\Exception $e) {
                        $this->logger->warning('Failed to update avatar during refresh', [
                            'user_id' => $user['id'],
                            'error' => $e->getMessage()
                        ]);
                        // Don't throw error, continue with profile update
                    }
                }
                
                $this->logger->info('Updated Instagram profile stats', [
                    'user_id' => $user['id'],
                    'followers' => $profileData['followers_count'] ?? 0,
                    'following' => $profileData['following_count'] ?? 0,
                    'posts' => $profileData['posts_count'] ?? 0,
                    'is_private' => $profileData['is_private'] ?? false
                ]);
            }
            
            // Now check if account is private
            if (!empty($profileData['is_private']) && $profileData['is_private']) {
                // Create or update private account notification
                try {
                    $notificationService = new \App\Services\NotificationService();
                    $notificationService->createNotification(
                        $user['id'],
                        'account_private',
                        'Instagram Account is Private',
                        'Your Instagram account is set to private. For the comment exchange system to work properly, your account needs to be public so other users can view and comment on your posts. Please change your account to public in your Instagram settings. After making it public, wait 1-5 minutes before clicking "Check Again" to allow the system to detect the change.',
                        'high',
                        [
                            'action_required' => true,
                            'instagram_username' => $credentials['username'],
                            'solution' => 'Change your Instagram account to public in your privacy settings',
                            'action_url' => '/ig/status',
                            'wait_time' => '1-5 minutes after making account public'
                        ]
                    );
                } catch (\Exception $e) {
                    $this->logger->warning('Failed to create private account notification', [
                        'user_id' => $user['id'],
                        'error' => $e->getMessage()
                    ]);
                }
                throw new \RuntimeException('Your Instagram account is private. Please make it public in your Instagram settings to sync posts.');
            }

            // Resolve any private account notifications since account is now public
            try {
                $notificationService = new \App\Services\NotificationService();
                $db = $f3->get('DB');
                
                $this->logger->info('Resolving private account notifications', [
                    'user_id' => $user['id'],
                    'account_is_private' => $profileData['is_private'] ?? 'unknown'
                ]);
                
                $result = $db->exec(
                    "UPDATE user_notifications 
                     SET is_resolved = 1, resolved_at = NOW() 
                     WHERE user_id = ? AND type = 'account_private' AND is_resolved = 0",
                    [$user['id']]
                );
                
                $this->logger->info('Notification resolution result', [
                    'user_id' => $user['id'],
                    'notifications_resolved' => $result
                ]);
                
                // If we resolved notifications, it means account was private before
                if ($result > 0) {
                    $_SESSION['success'] = '🎉 Great! Your account is now public. Profile updated and posts can be synced now!';
                } else {
                    $_SESSION['success'] = 'Profile data updated successfully!';
                }
            } catch (\Exception $e) {
                $this->logger->warning('Failed to resolve private account notifications', [
                    'user_id' => $user['id'],
                    'error' => $e->getMessage()
                ]);
                $_SESSION['success'] = 'Profile data updated successfully!';
            }

            // Fetch recent posts
            $recentPosts = $this->instagram->getRecentPosts($credentials['username'], 10);
            
            $newPosts = 0;
            $db = $f3->get('DB');

            foreach ($recentPosts as $post) {
                try {
                    // Check if post already exists by shortcode (more reliable)
                    $existing = $db->exec(
                        'SELECT id FROM ig_posts WHERE shortcode = ? AND author_user_id = ?',
                        [$post['shortcode'], $user['id']]
                    );

                    if (!$existing) {
                        // Insert new post with media_url
                        $db->exec(
                            'INSERT INTO ig_posts (author_user_id, media_id, shortcode, permalink, caption, media_type, likes_count, comments_count, posted_at, fetched_at, media_url) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)',
                            [
                                $user['id'],
                                $post['id'] ?? $post['shortcode'], // Use shortcode as fallback
                                $post['shortcode'],
                                $post['permalink'],
                                $post['caption'] ?? '',
                                $post['media_type'] ?? 'image',
                                $post['like_count'] ?? $post['likes_count'] ?? 0,
                                $post['comment_count'] ?? $post['comments_count'] ?? 0,
                                date('Y-m-d H:i:s', $post['timestamp'] ?? time()),
                                $post['media_url'] ?? ''
                            ]
                        );
                        $newPosts++;
                        
                        $this->logger->info('New Instagram post imported', [
                            'user_id' => $user['id'],
                            'shortcode' => $post['shortcode'],
                            'media_type' => $post['media_type'] ?? 'image'
                        ]);
                    }
                } catch (\Exception $e) {
                    $this->logger->error('Failed to import Instagram post', [
                        'user_id' => $user['id'],
                        'shortcode' => $post['shortcode'] ?? 'unknown',
                        'error' => $e->getMessage()
                    ]);
                }
            }

            $this->logActivity($user['id'], 'post_fetch', 'success', null, [
                'posts_found' => count($recentPosts),
                'new_posts' => $newPosts
            ]);

            // Check if this is an AJAX request
            if ($this->isJsonRequest()) {
                $this->json([
                    'success' => true,
                    'message' => "Found {$newPosts} new posts out of " . count($recentPosts) . " recent posts",
                    'data' => [
                        'total_posts' => count($recentPosts),
                        'new_posts' => $newPosts,
                        'profile_updated' => !empty($userProfile)
                    ]
                ]);
            } else {
                // Standard form submission - redirect back to status page
                if ($newPosts > 0) {
                    $_SESSION['success'] = "Successfully synced {$newPosts} new posts!";
                } else {
                    $_SESSION['success'] = "Profile data updated. No new posts found.";
                }
                header('Location: /ig/status');
                exit;
            }

        } catch (\Exception $e) {
            $this->logger->error('Instagram refresh failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $this->logActivity($user['id'], 'post_fetch', 'failed', null, [], $e->getMessage());

            if ($this->isJsonRequest()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 400);
            } else {
                $_SESSION['error'] = $e->getMessage();
                header('Location: /ig/status');
                exit;
            }
        }
    }

    /**
     * Test Instagram connection
     * POST /ig/test
     */
    public function test(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            $credentials = $this->userModel->getInstagramCredentials($user['id']);
            if (!$credentials) {
                throw new \RuntimeException('Instagram account not connected');
            }

            // Test connection by fetching profile
            $profile = $this->instagram->getUserProfile($credentials['username']);
            
            $this->json([
                'success' => true,
                'message' => 'Instagram connection is working',
                'data' => [
                    'username' => $credentials['username'],
                    'profile' => $profile,
                    'api_available' => $this->instagram->isApiAvailable()
                ]
            ]);

        } catch (\Exception $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Download and save Instagram profile picture
     */
    private function downloadProfilePicture(string $imageUrl, int $userId, string $username): ?string
    {
        try {
            // Skip download for placeholder/mock URLs or in safe mode
            if (strpos($imageUrl, 'placeholder.com') !== false || strpos($imageUrl, 'via.placeholder.com') !== false) {
                $this->logger->info('Skipping placeholder image download', [
                    'user_id' => $userId,
                    'username' => $username,
                    'url' => $imageUrl
                ]);
                return null;
            }

            // Get current user to check for existing avatar
            $currentUser = $this->userModel->find($userId);
            
            // Create uploads directory if it doesn't exist
            $uploadsDir = 'uploads/avatars/';
            if (!file_exists($uploadsDir)) {
                mkdir($uploadsDir, 0755, true);
            }

            // Generate unique filename
            $extension = 'jpg'; // Instagram profile pics are usually JPG
            $filename = "user_{$userId}_{$username}_" . time() . ".{$extension}";
            $filePath = $uploadsDir . $filename;

            // Create context for file_get_contents with timeout
            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
                ]
            ]);

            // Download the image
            $imageData = file_get_contents($imageUrl, false, $context);
            if ($imageData === false) {
                throw new \Exception('Failed to download image from URL');
            }

            // Validate that we got actual image data
            if (strlen($imageData) < 100) {
                throw new \Exception('Downloaded data too small to be a valid image');
            }

            // Save the image
            if (file_put_contents($filePath, $imageData) === false) {
                throw new \Exception('Failed to save image to disk');
            }

            // Delete old avatar file if it exists (only after successful new download)
            if (!empty($currentUser['avatar']) && file_exists($currentUser['avatar'])) {
                if (unlink($currentUser['avatar'])) {
                    $this->logger->info('Deleted old avatar file', [
                        'user_id' => $userId,
                        'old_avatar' => $currentUser['avatar']
                    ]);
                } else {
                    $this->logger->warning('Failed to delete old avatar file', [
                        'user_id' => $userId,
                        'old_avatar' => $currentUser['avatar']
                    ]);
                }
            }

            // Return relative path for database storage
            return $filePath;

        } catch (\Exception $e) {
            $this->logger->warning('Failed to download profile picture', [
                'user_id' => $userId,
                'username' => $username,
                'image_url' => $imageUrl,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
}
