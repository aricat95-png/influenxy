<?php

namespace App\Services;

use App\Models\User;
use App\Models\Campaign;

/**
 * Comment Exchange Service
 * 
 * Handles intelligent comment exchange between users
 * Implements natural timing, rate limiting, and contextual commenting
 */
class CommentExchangeService
{
    private LoggerService $logger;
    private CommentGeneratorService $commentGenerator;
    private InstagramService $instagram;
    private \DB\SQL $db;

    public function __construct()
    {
        $f3 = \Base::instance();
        $this->logger = LoggerService::getInstance();
        $this->commentGenerator = new \App\Services\CommentGeneratorService();
        $this->instagram = new \App\Services\InstagramService();
        $this->db = $f3->get('DB');
    }

    /**
     * Create comment jobs for a new post
     * This is called when a user's new posts are detected
     */
    public function createCommentJobsForPost(array $post, int $authorUserId): array
    {
        try {
            // Get eligible commenters (users with active subscriptions)
            $eligibleCommenters = $this->getEligibleCommenters($authorUserId);
            
            if (empty($eligibleCommenters)) {
                $this->logger->info('No eligible commenters found for post', [
                    'post_id' => $post['id'],
                    'author_user_id' => $authorUserId
                ]);
                return [];
            }

            // Determine how many comments to schedule (2-5 comments per post)
            $commentCount = $this->calculateOptimalCommentCount($post, count($eligibleCommenters));
            
            // Select random commenters
            $selectedCommenters = $this->selectCommenters($eligibleCommenters, $commentCount);
            
            $jobs = [];
            
            foreach ($selectedCommenters as $commenter) {
                // Check rate limits for this commenter
                if (!$this->checkCommenterRateLimit($commenter['id'])) {
                    continue;
                }
                
                // Generate contextual comment
                $comment = $this->commentGenerator->generateComment($post, $commenter);
                
                // Calculate realistic delay (30 minutes to 8 hours)
                $delay = $this->calculateCommentDelay($commenter, $post);
                
                // Create the job
                $job = $this->createCommentJob($post['id'], $commenter['id'], $comment, $delay);
                $jobs[] = $job;
                
                $this->logger->info('Comment job created', [
                    'job_id' => $job['id'],
                    'post_id' => $post['id'],
                    'commenter_id' => $commenter['id'],
                    'delay_minutes' => round($delay / 60)
                ]);
            }

            return $jobs;

        } catch (\Exception $e) {
            $this->logger->error('Failed to create comment jobs: ' . $e->getMessage(), [
                'post_id' => $post['id'] ?? 'unknown',
                'author_user_id' => $authorUserId
            ]);
            return [];
        }
    }

    /**
     * Process pending comment jobs
     * This is called by the worker to execute scheduled comments
     */
    public function processPendingJobs(int $maxJobs = 10): array
    {
        $results = [];
        
        try {
            // Get jobs ready to be executed
            $jobs = $this->getPendingJobs($maxJobs);
            
            foreach ($jobs as $job) {
                $result = $this->executeCommentJob($job);
                $results[] = $result;
                
                // Add random delay between jobs (10-60 seconds)
                if (count($results) < count($jobs)) {
                    sleep(rand(10, 60));
                }
            }

        } catch (\Exception $e) {
            $this->logger->error('Failed to process comment jobs: ' . $e->getMessage());
        }

        return $results;
    }

    /**
     * Get eligible commenters for a post
     */
    private function getEligibleCommenters(int $authorUserId): array
    {
        // Get users with active subscriptions, connected Instagram, and not the author
        $sql = "SELECT u.id, u.name, u.ig_username, u.followers_count, u.following_count, 
                       u.posts_count, u.bio, s.plan
                FROM users u
                INNER JOIN subscriptions s ON u.id = s.user_id
                WHERE u.id != ? 
                AND u.status = 'active'
                AND u.ig_connected = 1
                AND s.status = 'active'
                AND s.current_period_end > NOW()";
        
        return $this->db->exec($sql, [$authorUserId]);
    }

    /**
     * Calculate optimal number of comments for a post
     */
    private function calculateOptimalCommentCount(array $post, int $availableCommenters): int
    {
        $baseCount = 2; // Minimum comments
        $maxCount = min(5, $availableCommenters); // Maximum 5 comments or available commenters
        
        // Adjust based on post popularity
        $likesCount = $post['likes_count'] ?? 0;
        $commentsCount = $post['comments_count'] ?? 0;
        
        if ($likesCount > 1000 || $commentsCount > 50) {
            $maxCount = min(7, $availableCommenters);
        }
        
        // Add randomness to seem natural
        return rand($baseCount, $maxCount);
    }

    /**
     * Select commenters with intelligent distribution
     */
    private function selectCommenters(array $commenters, int $count): array
    {
        // Shuffle to add randomness
        shuffle($commenters);
        
        // Prefer users with different follower ranges for variety
        usort($commenters, function($a, $b) {
            // Add randomness while considering engagement potential
            $aScore = $a['followers_count'] + rand(0, 10000);
            $bScore = $b['followers_count'] + rand(0, 10000);
            return $bScore <=> $aScore;
        });
        
        return array_slice($commenters, 0, $count);
    }

    /**
     * Check if commenter can post more comments (rate limiting)
     */
    private function checkCommenterRateLimit(int $userId): bool
    {
        $maxCommentsPerHour = $_ENV['MAX_COMMENTS_PER_HOUR'] ?? 10;
        $maxCommentsPerDay = $_ENV['MAX_COMMENTS_PER_DAY'] ?? 100;
        
        // Check hourly limit
        $hourlyCount = $this->db->exec(
            "SELECT COUNT(*) as count FROM comment_jobs 
             WHERE commenter_user_id = ? 
             AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
             AND status IN ('pending', 'processing', 'done')",
            [$userId]
        );
        
        if ($hourlyCount[0]['count'] >= $maxCommentsPerHour) {
            return false;
        }
        
        // Check daily limit
        $dailyCount = $this->db->exec(
            "SELECT COUNT(*) as count FROM comment_jobs 
             WHERE commenter_user_id = ? 
             AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)
             AND status IN ('pending', 'processing', 'done')",
            [$userId]
        );
        
        return $dailyCount[0]['count'] < $maxCommentsPerDay;
    }

    /**
     * Calculate realistic delay for comment
     */
    private function calculateCommentDelay(array $commenter, array $post): int
    {
        $minDelayMinutes = $_ENV['COMMENT_DELAY_MIN'] ?? 30;
        $maxDelayMinutes = $_ENV['COMMENT_DELAY_MAX'] ?? 360;
        
        // Base delay with randomness
        $baseDelay = rand($minDelayMinutes, $maxDelayMinutes);
        
        // Adjust based on commenter's follower count (more followers = potentially more active)
        $followerCount = $commenter['followers_count'] ?? 0;
        if ($followerCount > 50000) {
            // High-follower accounts might comment sooner
            $baseDelay = (int)max($minDelayMinutes, $baseDelay * 0.7);
        } elseif ($followerCount < 5000) {
            // Smaller accounts might take longer
            $baseDelay = (int)min($maxDelayMinutes, $baseDelay * 1.2);
        }
        
        // Add time-of-day consideration
        $hour = date('H');
        if ($hour >= 22 || $hour <= 6) {
            // Night time - longer delays
            $baseDelay = (int)min($maxDelayMinutes, $baseDelay * 1.5);
        } elseif ($hour >= 9 && $hour <= 17) {
            // Business hours - moderate delays
            $baseDelay = (int)($baseDelay * 1.1);
        }
        
        // Add final randomness (±20%)
        $variation = (int)($baseDelay * 0.2);
        $finalDelay = $baseDelay + rand(-$variation, $variation);
        
        // Convert to seconds and ensure minimum
        return (int)max($minDelayMinutes * 60, $finalDelay * 60);
    }

    /**
     * Create a comment job in the database
     */
    private function createCommentJob(int $postId, int $commenterUserId, string $comment, int $delaySeconds): array
    {
        $scheduledAt = date('Y-m-d H:i:s', time() + $delaySeconds);
        
        $this->db->exec(
            "INSERT INTO comment_jobs (post_id, commenter_user_id, comment_text, scheduled_at, status, priority) 
             VALUES (?, ?, ?, ?, 'pending', ?)",
            [
                $postId,
                $commenterUserId,
                $comment,
                $scheduledAt,
                rand(3, 7) // Random priority 3-7 (5 is default)
            ]
        );
        
        $jobId = $this->db->lastInsertId();
        
        return [
            'id' => $jobId,
            'post_id' => $postId,
            'commenter_user_id' => $commenterUserId,
            'comment_text' => $comment,
            'scheduled_at' => $scheduledAt,
            'status' => 'pending'
        ];
    }

    /**
     * Get pending jobs ready for execution
     */
    private function getPendingJobs(int $limit): array
    {
        return $this->db->exec(
            "SELECT cj.*, p.shortcode, p.permalink, u.ig_username as commenter_username
             FROM comment_jobs cj
             INNER JOIN ig_posts p ON cj.post_id = p.id
             INNER JOIN users u ON cj.commenter_user_id = u.id
             WHERE cj.status = 'pending'
             AND cj.scheduled_at <= NOW()
             AND cj.retry_count < cj.max_retries
             ORDER BY cj.priority DESC, cj.scheduled_at ASC
             LIMIT ?",
            [$limit]
        );
    }

    /**
     * Execute a single comment job
     */
    private function executeCommentJob(array $job): array
    {
        $jobId = $job['id'];
        $result = [
            'job_id' => $jobId,
            'success' => false,
            'message' => '',
            'retry' => false
        ];

        try {
            // Update job status to processing
            $this->updateJobStatus($jobId, 'processing');
            
            // Get commenter's Instagram credentials
            $userModel = new User();
            $credentials = $userModel->getInstagramCredentials($job['commenter_user_id']);
            
            if (!$credentials) {
                throw new \RuntimeException('Instagram credentials not found for user');
            }
            
            // Post the comment
            $commentResult = $this->instagram->postComment(
                $credentials['username'],
                $credentials['password'],
                $job['shortcode'],
                $job['comment_text']
            );
            
            if ($commentResult['success']) {
                // Success
                $this->updateJobStatus($jobId, 'done', null, $commentResult);
                $this->logCommentActivity($job['commenter_user_id'], $jobId, 'success');
                
                $result['success'] = true;
                $result['message'] = 'Comment posted successfully';
                
                $this->logger->info('Comment posted successfully', [
                    'job_id' => $jobId,
                    'commenter_id' => $job['commenter_user_id'],
                    'post_shortcode' => $job['shortcode']
                ]);
                
            } else {
                throw new \RuntimeException('Instagram API returned failure');
            }

        } catch (\Exception $e) {
            // Handle failure
            $errorMessage = $e->getMessage();
            $retryCount = $job['retry_count'] + 1;
            
            if ($retryCount >= $job['max_retries']) {
                // Max retries reached
                $this->updateJobStatus($jobId, 'failed', $errorMessage);
                $this->logCommentActivity($job['commenter_user_id'], $jobId, 'failed', $errorMessage);
                
                $result['message'] = "Failed after {$job['max_retries']} retries: {$errorMessage}";
            } else {
                // Schedule retry with exponential backoff
                $retryDelay = $this->calculateRetryDelay($retryCount);
                $newScheduledAt = date('Y-m-d H:i:s', time() + $retryDelay);
                
                $this->db->exec(
                    "UPDATE comment_jobs SET status = 'pending', retry_count = ?, scheduled_at = ?, error_message = ? WHERE id = ?",
                    [$retryCount, $newScheduledAt, $errorMessage, $jobId]
                );
                
                $result['retry'] = true;
                $result['message'] = "Retry #{$retryCount} scheduled in " . round($retryDelay / 60) . " minutes";
            }
            
            $this->logger->error('Comment job failed', [
                'job_id' => $jobId,
                'error' => $errorMessage,
                'retry_count' => $retryCount
            ]);
        }

        return $result;
    }

    /**
     * Update job status in database
     */
    private function updateJobStatus(int $jobId, string $status, ?string $errorMessage = null, ?array $result = null): void
    {
        $params = [$status];
        $sql = "UPDATE comment_jobs SET status = ?";
        
        if ($status === 'done') {
            $sql .= ", executed_at = NOW()";
        }
        
        if ($errorMessage) {
            $sql .= ", error_message = ?";
            $params[] = $errorMessage;
        }
        
        $sql .= " WHERE id = ?";
        $params[] = $jobId;
        
        $this->db->exec($sql, $params);
    }

    /**
     * Calculate retry delay with exponential backoff
     */
    private function calculateRetryDelay(int $retryCount): int
    {
        // Exponential backoff: 5min, 15min, 45min
        $baseDelay = 5 * 60; // 5 minutes
        $delay = $baseDelay * pow(3, $retryCount - 1);
        
        // Add randomness to prevent thundering herd
        $jitter = rand(0, $delay * 0.1);
        
        return $delay + $jitter;
    }

    /**
     * Log comment activity
     */
    private function logCommentActivity(int $userId, int $jobId, string $status, ?string $errorMessage = null): void
    {
        $this->logger->logActivity(
            $userId,
            'comment',
            $status,
            $jobId,
            [],
            $errorMessage
        );
    }

    /**
     * Get comment exchange statistics
     */
    public function getStats(int $userId = null): array
    {
        $whereClause = $userId ? "WHERE commenter_user_id = ?" : "";
        $params = $userId ? [$userId] : [];
        
        // Overall stats
        $overall = $this->db->exec(
            "SELECT 
                COUNT(*) as total_jobs,
                COUNT(CASE WHEN status = 'done' THEN 1 END) as successful_comments,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_comments,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_comments,
                COUNT(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as today_jobs
             FROM comment_jobs {$whereClause}",
            $params
        );
        
        // Success rate
        $total = $overall[0]['total_jobs'];
        $successful = $overall[0]['successful_comments'];
        $successRate = $total > 0 ? round(($successful / $total) * 100, 2) : 0;
        
        return [
            'total_jobs' => $total,
            'successful_comments' => $successful,
            'failed_comments' => $overall[0]['failed_comments'],
            'pending_comments' => $overall[0]['pending_comments'],
            'today_jobs' => $overall[0]['today_jobs'],
            'success_rate' => $successRate
        ];
    }
}
