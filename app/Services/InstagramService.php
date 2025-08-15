<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * Instagram Service
 * 
 * Handles Instagram API integration using RapidAPI
 * Supports SAFE_MODE for testing without making real API calls
 */
class InstagramService
{
    private Client $client;
    private LoggerService $logger;
    private bool $safeMode;
    private string $rapidApiKey;
    private string $commentsHost;
    private string $metadataHost;
    private ?string $proxyUrl;

    public function __construct()
    {
        $this->logger = LoggerService::getInstance();
        $this->safeMode = $_ENV['SAFE_MODE'] === 'true';
        $this->rapidApiKey = $_ENV['RAPIDAPI_KEY'] ?? '';
        $this->commentsHost = $_ENV['IG_HOST_COMMENTS'] ?? 'instagram-scraper-stable-api.p.rapidapi.com';
        $this->metadataHost = $_ENV['IG_HOST_METADATA'] ?? 'instagram-scraper-stable-api.p.rapidapi.com';
        $this->proxyUrl = $_ENV['PROXY_URL'] ?? null;

        $clientConfig = [
            'timeout' => 30,
            'headers' => [
                'Content-Type' => 'application/json'
            ]
        ];

        if ($this->proxyUrl) {
            $clientConfig['proxy'] = $this->proxyUrl;
        }

        $this->client = new Client($clientConfig);
    }

    /**
     * Connect Instagram account (test login and save credentials)
     */
    public function connectAccount(string $username, string $password): array
    {
        if ($this->safeMode) {
            return $this->getMockConnectionResponse($username);
        }

        try {
            // Try to get user profile using the correct endpoint
            $profileResponse = $this->client->post("https://{$this->metadataHost}/ig_get_fb_profile.php", [
                'form_params' => [
                    'username_or_url' => $username
                ],
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'x-rapidapi-host' => $this->metadataHost,
                    'x-rapidapi-key' => $this->rapidApiKey
                ]
            ]);

            $profileData = json_decode($profileResponse->getBody()->getContents(), true);
            
            if (!$profileData || !isset($profileData['username'])) {
                throw new \RuntimeException('Instagram username not found or invalid');
            }

            // For this API, we'll simulate a successful connection since we can't actually login
            // In a real scenario, you'd use Instagram's official OAuth flow
            $this->logger->info("Instagram account validated successfully", [
                'username' => $username
            ]);
            
            return [
                'success' => true,
                'user_id' => $profileData['data']['id'] ?? null,
                'session_token' => 'validated_' . time(),
                'profile' => $profileData['data'] ?? []
            ];

        } catch (RequestException $e) {
            $this->logger->error("Instagram connection failed", [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            
            throw new \RuntimeException('Failed to connect Instagram account: ' . $e->getMessage());
        }
    }

    /**
     * Get recent posts from user's feed
     */
    public function getRecentPosts(string $username, int $limit = 3): array
    {
        if ($this->safeMode) {
            return $this->getMockPostsResponse($username, $limit);
        }

        try {
            $response = $this->client->post("https://{$this->metadataHost}/get_ig_user_posts.php", [
                'form_params' => [
                    'username_or_url' => $username
                ],
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'x-rapidapi-host' => $this->metadataHost,
                    'x-rapidapi-key' => $this->rapidApiKey
                ]
            ]);

            $data = json_decode($response->getBody()->getContents(), true);
            
            if ($data && isset($data['posts']) && is_array($data['posts'])) {
                $posts = [];
                foreach (array_slice($data['posts'], 0, $limit) as $item) {
                    $node = $item['node'] ?? $item;
                    
                    // Extract caption using optimized method
                    $caption = $this->extractCaptionOptimized($node, $item);
                    
                    // Determine media type and URL
                    $media_type = 'image';
                    $media_url = '';
                    
                    if (isset($node['video_versions']) && !empty($node['video_versions'])) {
                        $media_type = 'video';
                        $media_url = $node['video_versions'][0]['url'] ?? '';
                    } elseif (isset($node['image_versions2']['candidates'][0]['url'])) {
                        $media_type = 'image';
                        $media_url = $node['image_versions2']['candidates'][0]['url'];
                    }
                    
                    $posts[] = [
                        'id' => $node['id'] ?? '',
                        'shortcode' => $node['code'] ?? $node['shortcode'] ?? '',
                        'caption' => $caption,
                        'media_url' => $media_url,
                        'permalink' => "https://www.instagram.com/p/" . ($node['code'] ?? $node['shortcode'] ?? ''),
                        'media_type' => $media_type,
                        'timestamp' => $node['taken_at'] ?? $node['taken_at_timestamp'] ?? time(),
                        'like_count' => $node['like_count'] ?? 0,
                        'comment_count' => $node['comment_count'] ?? 0
                    ];
                }
                
                $this->logger->info("Retrieved recent posts", [
                    'username' => $username,
                    'count' => count($posts)
                ]);
                
                return $posts;
            }

            throw new \RuntimeException($data['message'] ?? 'Failed to fetch posts');

        } catch (RequestException $e) {
            $this->logger->error("Failed to fetch posts", [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            
            throw new \RuntimeException('Failed to fetch posts: ' . $e->getMessage());
        }
    }

    /**
     * Post a comment on an Instagram post
     */
    public function postComment(string $commenterUsername, string $commenterPassword, string $postShortcode, string $comment): array
    {
        if ($this->safeMode) {
            return $this->getMockCommentResponse($commenterUsername, $postShortcode, $comment);
        }

        try {
            // Use browser automation for real commenting
            return $this->postCommentViaBrowser($commenterUsername, $commenterPassword, $postShortcode, $comment);

        } catch (RequestException $e) {
            $this->logger->error("Failed to post comment", [
                'commenter' => $commenterUsername,
                'shortcode' => $postShortcode,
                'error' => $e->getMessage()
            ]);
            
            throw new \RuntimeException('Failed to post comment: ' . $e->getMessage());
        }
    }

    /**
     * Post comment using browser automation
     */
    private function postCommentViaBrowser(string $username, string $password, string $shortcode, string $comment): array
    {
        try {
            // Convert shortcode to full URL
            $postUrl = "https://www.instagram.com/p/$shortcode/";
            
            // Create and execute browser automation script
            $scriptContent = $this->createCommentScript($username, $password, $postUrl, $comment);
            $scriptPath = sys_get_temp_dir() . '/ig_comment_' . uniqid() . '.js';
            
            file_put_contents($scriptPath, $scriptContent);
            
            // Execute with timeout
            $output = shell_exec("timeout 60 node $scriptPath 2>&1");
            
            // Clean up
            unlink($scriptPath);
            
            // Parse result
            $result = json_decode($output, true);
            
            if ($result && $result['success']) {
                $this->logger->info("Real comment posted successfully", [
                    'commenter' => $username,
                    'shortcode' => $shortcode,
                    'method' => 'browser_automation'
                ]);
                
                return [
                    'success' => true,
                    'comment_id' => $result['comment_id'] ?? 'browser_' . time(),
                    'timestamp' => time(),
                    'method' => 'browser_automation'
                ];
            } else {
                throw new \RuntimeException($result['error'] ?? 'Browser automation failed');
            }
            
        } catch (\Exception $e) {
            $this->logger->error("Browser comment failed", [
                'commenter' => $username,
                'shortcode' => $shortcode,
                'error' => $e->getMessage()
            ]);
            
            throw new \RuntimeException('Browser commenting failed: ' . $e->getMessage());
        }
    }

    /**
     * Create Puppeteer script for commenting
     */
    private function createCommentScript(string $username, string $password, string $postUrl, string $comment): string
    {
        $escapedUsername = addslashes($username);
        $escapedPassword = addslashes($password);
        $escapedComment = addslashes($comment);
        
        return "
const puppeteer = require('puppeteer');

(async () => {
    let browser;
    try {
        browser = await puppeteer.launch({
            headless: true,
            args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage']
        });
        
        const page = await browser.newPage();
        await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        
        // Login to Instagram
        await page.goto('https://www.instagram.com/accounts/login/');
        await page.waitForSelector('input[name=\"username\"]', { timeout: 10000 });
        
        await page.type('input[name=\"username\"]', '$escapedUsername', { delay: 100 });
        await page.type('input[name=\"password\"]', '$escapedPassword', { delay: 100 });
        await page.click('button[type=\"submit\"]');
        
        await page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 20000 });
        
        // Navigate to post
        await page.goto('$postUrl');
        await page.waitForSelector('article', { timeout: 10000 });
        
        // Find comment field and post comment
        const commentField = 'textarea[placeholder*=\"comment\"], textarea[aria-label*=\"comment\"]';
        await page.waitForSelector(commentField, { timeout: 10000 });
        await page.click(commentField);
        await page.type(commentField, '$escapedComment', { delay: 50 });
        
        // Click post button
        await page.keyboard.press('Enter');
        await page.waitForTimeout(3000);
        
        console.log(JSON.stringify({
            success: true,
            comment_id: 'browser_' + Date.now()
        }));
        
    } catch (error) {
        console.log(JSON.stringify({
            success: false,
            error: error.message
        }));
    } finally {
        if (browser) await browser.close();
    }
})();
";
    }

    /**
     * Get user profile information
     */
    public function getUserProfile(string $username): array
    {
        if ($this->safeMode) {
            return $this->getMockProfileResponse($username);
        }

        try {
            $response = $this->client->post("https://{$this->metadataHost}/ig_get_fb_profile.php", [
                'form_params' => [
                    'username_or_url' => $username
                ],
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'x-rapidapi-host' => $this->metadataHost,
                    'x-rapidapi-key' => 'd86553f0e3mshe5c87d62ad918abp11a4bejsnef8e16b05083'
                ]
            ]);

            $data = json_decode($response->getBody()->getContents(), true);
            
            if ($data && isset($data['username'])) {
                // Map the API response to our expected format (data is directly in root)
                return [
                    'username' => $data['username'] ?? $username,
                    'full_name' => $data['full_name'] ?? '',
                    'bio' => $data['biography'] ?? '',
                    'website' => $data['external_url'] ?? '',
                    'followers_count' => $data['follower_count'] ?? 0,
                    'following_count' => $data['following_count'] ?? 0,
                    'posts_count' => $data['media_count'] ?? 0,
                    'profile_pic_url' => $data['profile_pic_url'] ?? '',
                    'is_private' => $data['is_private'] ?? false,
                    'is_verified' => $data['is_verified'] ?? false
                ];
            }

            throw new \RuntimeException('Invalid response from Instagram API');

        } catch (RequestException $e) {
            $this->logger->error("Failed to fetch profile", [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            
            throw new \RuntimeException('Failed to fetch profile: ' . $e->getMessage());
        }
    }

    /**
     * Mock responses for SAFE_MODE
     */
    private function getMockConnectionResponse(string $username): array
    {
        $this->logger->info("Mock Instagram connection", ['username' => $username]);
        
        return [
            'success' => true,
            'user_id' => 'mock_user_' . md5($username),
            'session_token' => 'mock_session_' . bin2hex(random_bytes(16)),
            'profile' => $this->getMockProfileResponse($username)
        ];
    }

    private function getMockPostsResponse(string $username, int $limit): array
    {
        $posts = [];
        
        for ($i = 0; $i < min($limit, 5); $i++) {
            $posts[] = [
                'id' => 'mock_post_' . $i,
                'shortcode' => 'MOCK' . strtoupper(substr(md5($username . $i), 0, 8)),
                'permalink' => "https://instagram.com/p/MOCK{$i}/",
                'caption' => "Mock post {$i} for {$username} #mock #testing",
                'media_type' => ['image', 'video', 'carousel'][array_rand(['image', 'video', 'carousel'])],
                'likes_count' => rand(100, 5000),
                'comments_count' => rand(10, 200),
                'timestamp' => time() - ($i * 3600)
            ];
        }
        
        $this->logger->info("Mock posts generated", [
            'username' => $username,
            'count' => count($posts)
        ]);
        
        return $posts;
    }

    private function getMockCommentResponse(string $commenter, string $shortcode, string $comment): array
    {
        $this->logger->info("Mock comment posted", [
            'commenter' => $commenter,
            'shortcode' => $shortcode,
            'comment_length' => strlen($comment)
        ]);
        
        return [
            'success' => true,
            'comment_id' => 'mock_comment_' . bin2hex(random_bytes(8)),
            'timestamp' => time()
        ];
    }

    /**
     * Extract caption from Instagram post data structure
     */
    private function extractCaption(array $item): string
    {
        // Try different possible caption locations
        if (isset($item['node']['edge_media_to_caption']['edges'][0]['node']['text'])) {
            return $item['node']['edge_media_to_caption']['edges'][0]['node']['text'];
        }
        if (isset($item['caption']['text'])) {
            return $item['caption']['text'];
        }
        if (isset($item['caption']) && is_string($item['caption'])) {
            return $item['caption'];
        }
        return '';
    }

    /**
     * Extract caption from node structure (for new API format)
     */
    private function extractCaptionFromNode(array $item): string
    {
        // For new API response structure
        if (isset($item['node']['edge_media_to_caption']['edges'][0]['node']['text'])) {
            return $item['node']['edge_media_to_caption']['edges'][0]['node']['text'];
        }
        if (isset($item['node']['caption'])) {
            return is_string($item['node']['caption']) ? $item['node']['caption'] : '';
        }
        if (isset($item['caption']['text'])) {
            return $item['caption']['text'];
        }
        if (isset($item['caption']) && is_string($item['caption'])) {
            return $item['caption'];
        }
        return '';
    }

    /**
     * Optimized caption extraction that handles arrays
     */
    private function extractCaptionOptimized(array $node, array $post): string
    {
        // Check if caption is an array (new format)
        if (!empty($node['caption']) && is_array($node['caption'])) {
            if (isset($node['caption']['text'])) {
                return trim($node['caption']['text']);
            } elseif (isset($node['caption'][0]['text'])) {
                return trim($node['caption'][0]['text']);
            } elseif (isset($node['caption'][0])) {
                return trim($node['caption'][0]);
            } else {
                return trim(implode(' ', array_filter($node['caption'], 'is_string')));
            }
        } elseif (!empty($node['caption']) && is_string($node['caption'])) {
            return trim($node['caption']);
        } elseif (isset($node['edge_media_to_caption']['edges'][0]['node']['text'])) {
            return trim($node['edge_media_to_caption']['edges'][0]['node']['text']);
        } elseif (isset($post['caption']['text'])) {
            return trim($post['caption']['text']);
        } elseif (isset($post['caption']) && is_string($post['caption'])) {
            return trim($post['caption']);
        }
        
        return '';
    }

    /**
     * Sync posts to database keeping only the 3 most recent
     */
    public function syncPostsToDatabase(int $userId, string $username): array
    {
        try {
            $f3 = \Base::instance();
            $db = $f3->get('DB');
            
            // Get recent posts from API
            $apiPosts = $this->getRecentPosts($username, 3);
            
            $syncedCount = 0;
            $updatedCount = 0;
            
            foreach ($apiPosts as $post) {
                if (empty($post['id']) || empty($post['shortcode']) || empty($post['media_url'])) {
                    continue;
                }
                
                // Check if post exists
                $existingPost = $db->exec(
                    "SELECT id FROM ig_posts WHERE media_id = ? AND author_user_id = ?",
                    [$post['id'], $userId]
                );
                
                if ($existingPost) {
                    // Update existing post
                    $db->exec(
                        "UPDATE ig_posts SET caption = ?, media_url = ?, media_type = ?, likes_count = ?, comments_count = ?, fetched_at = NOW() WHERE media_id = ? AND author_user_id = ?",
                        [
                            $post['caption'],
                            $post['media_url'],
                            $post['media_type'],
                            $post['like_count'],
                            $post['comment_count'],
                            $post['id'],
                            $userId
                        ]
                    );
                    $updatedCount++;
                } else {
                    // Insert new post
                    $db->exec(
                        "INSERT INTO ig_posts (author_user_id, media_id, shortcode, permalink, caption, media_type, media_url, likes_count, comments_count, posted_at, fetched_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                        [
                            $userId,
                            $post['id'],
                            $post['shortcode'],
                            $post['permalink'],
                            $post['caption'],
                            $post['media_type'],
                            $post['media_url'],
                            $post['like_count'],
                            $post['comment_count'],
                            date('Y-m-d H:i:s', $post['timestamp'])
                        ]
                    );
                    $syncedCount++;
                }
            }
            
            // Clean up: Keep only the 3 most recent posts
            $db->exec(
                "DELETE FROM ig_posts WHERE author_user_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM ig_posts WHERE author_user_id = ? ORDER BY posted_at DESC, fetched_at DESC LIMIT 3) AS recent_posts)",
                [$userId, $userId]
            );
            
            $this->logger->info("Instagram posts synced", [
                'user_id' => $userId,
                'username' => $username,
                'synced' => $syncedCount,
                'updated' => $updatedCount
            ]);
            
            return [
                'success' => true,
                'synced' => $syncedCount,
                'updated' => $updatedCount,
                'total_posts' => count($apiPosts)
            ];
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to sync Instagram posts: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    private function getMockProfileResponse(string $username): array
    {
        return [
            'username' => $username,
            'full_name' => ucfirst($username) . ' User',
            'bio' => "Mock bio for {$username}",
            'followers_count' => rand(1000, 100000),
            'following_count' => rand(100, 5000),
            'posts_count' => rand(50, 1000),
            'profile_pic_url' => "https://via.placeholder.com/150x150?text=" . urlencode($username),
            'is_private' => false,
            'is_verified' => rand(0, 1) === 1
        ];
    }

    /**
     * Check if Instagram API is available
     */
    public function isApiAvailable(): bool
    {
        if ($this->safeMode) {
            return true;
        }

        try {
            $response = $this->client->get("https://{$this->metadataHost}/health");
            return $response->getStatusCode() === 200;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get rate limit information
     */
    public function getRateLimitInfo(): array
    {
        if ($this->safeMode) {
            return [
                'requests_remaining' => 1000,
                'reset_time' => time() + 3600,
                'limit' => 1000
            ];
        }

        // Implementation depends on RapidAPI rate limit headers
        return [
            'requests_remaining' => 100,
            'reset_time' => time() + 3600,
            'limit' => 100
        ];
    }

    /**
     * Get user posts from Instagram API
     */
    public function getUserPosts(string $username): array
    {
        try {
            $curl = curl_init();
            
            curl_setopt_array($curl, [
                CURLOPT_URL => "https://instagram-scraper-stable-api.p.rapidapi.com/get_ig_user_posts.php",
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => "",
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => "POST",
                CURLOPT_POSTFIELDS => "username_or_url=" . urlencode($username),
                CURLOPT_HTTPHEADER => [
                    "Content-Type: application/x-www-form-urlencoded",
                    "x-rapidapi-host: instagram-scraper-stable-api.p.rapidapi.com",
                    "x-rapidapi-key: d86553f0e3mshe5c87d62ad918abp11a4bejsnef8e16b05083"
                ],
            ]);
            
            $response = curl_exec($curl);
            $err = curl_error($curl);
            curl_close($curl);
            
            if ($err) {
                $this->logger->error('Instagram posts API error: ' . $err);
                return [];
            }
            
            $data = json_decode($response, true);
            
            // Debug logging
            error_log("INSTAGRAM API DEBUG for posts:");
            error_log("- Username: " . $username);
            error_log("- Response: " . substr($response, 0, 200));
            error_log("- Data isset: " . (isset($data['data']) ? 'YES' : 'NO'));
            
            if (isset($data['posts']) && is_array($data['posts'])) {
                $posts = [];
                foreach (array_slice($data['posts'], 0, 3) as $item) {
                    // Map the API response to consistent format
                    $posts[] = [
                        'id' => $item['node']['id'] ?? $item['pk'] ?? '',
                        'shortcode' => $item['node']['code'] ?? $item['shortcode'] ?? '',
                        'caption' => $this->extractCaptionFromNode($item),
                        'media_url' => $item['node']['display_url'] ?? $item['display_url'] ?? '',
                        'permalink' => "https://www.instagram.com/p/" . ($item['node']['code'] ?? $item['shortcode'] ?? ''),
                        'media_type' => ($item['node']['is_video'] ?? $item['is_video'] ?? false) ? 'video' : 'image',
                        'timestamp' => $item['node']['taken_at_timestamp'] ?? $item['taken_at'] ?? time(),
                        'like_count' => $item['node']['edge_liked_by']['count'] ?? $item['like_count'] ?? 0,
                        'comment_count' => $item['node']['edge_media_to_comment']['count'] ?? $item['comment_count'] ?? 0
                    ];
                }
                error_log("- Posts found and mapped: " . count($posts));
                return $posts;
            }
            
            error_log("- No posts found in response, returning empty array");
            return [];
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to get Instagram posts: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Get user reels from Instagram API  
     */
    public function getUserReels(string $username): array
    {
        try {
            $curl = curl_init();
            
            curl_setopt_array($curl, [
                CURLOPT_URL => "https://instagram-scraper-stable-api.p.rapidapi.com/get_ig_user_reels.php",
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => "",
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => "POST",
                CURLOPT_POSTFIELDS => "username_or_url=" . urlencode($username),
                CURLOPT_HTTPHEADER => [
                    "Content-Type: application/x-www-form-urlencoded",
                    "x-rapidapi-host: instagram-scraper-stable-api.p.rapidapi.com",
                    "x-rapidapi-key: " . $_ENV['RAPIDAPI_KEY']
                ],
            ]);
            
            $response = curl_exec($curl);
            $err = curl_error($curl);
            curl_close($curl);
            
            if ($err) {
                $this->logger->error('Instagram reels API error: ' . $err);
                return [];
            }
            
            $data = json_decode($response, true);
            
            if (isset($data['data']) && is_array($data['data'])) {
                return array_slice($data['data'], 0, 3); // Return only first 3 reels
            }
            
            return [];
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to get Instagram reels: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Validate Instagram credentials
     * 
     * NOTE: Current RapidAPI endpoints don't support password validation.
     * We can only verify that the username exists and is accessible.
     */
    public function validateCredentials(string $username, string $password): array
    {
        try {
            // Remove @ if present
            $cleanUsername = ltrim($username, '@');
            
            // Validate that username exists (public check)
            $profileData = $this->getUserProfile($cleanUsername);
            if (empty($profileData)) {
                return [
                    'valid' => false,
                    'error' => 'Instagram username not found'
                ];
            }
            
            // Validate password is not empty
            if (empty($password)) {
                return [
                    'valid' => false,
                    'error' => 'Password is required'
                ];
            }
            
            // Basic password validation (minimum requirements)
            if (strlen($password) < 6) {
                return [
                    'valid' => false,
                    'error' => 'Password must be at least 6 characters long'
                ];
            }
            
            // Log validation attempt
            $this->logger->info('Instagram credentials validation attempted', [
                'username' => $cleanUsername,
                'profile_found' => !empty($profileData),
                'note' => 'Password validation not available with current API'
            ]);
            
            return [
                'valid' => true,
                'message' => 'Username exists and password format is valid',
                'profile_data' => $profileData,
                'validation_method' => 'username_verification',
                'limitation' => 'Password validation not available - API limitation'
            ];
            
        } catch (\Exception $e) {
            $this->logger->error('Instagram credentials validation failed', [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            
            return [
                'valid' => false,
                'error' => 'Could not validate Instagram account: ' . $e->getMessage()
            ];
        }
    }
}
