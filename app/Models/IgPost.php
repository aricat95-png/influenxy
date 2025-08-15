<?php

namespace App\Models;

/**
 * Instagram Post Model
 * 
 * Handles Instagram posts data and comment job creation
 */
class IgPost extends BaseModel
{
    protected string $table = 'ig_posts';
    
    protected array $fillable = [
        'author_user_id', 'media_id', 'shortcode', 'permalink', 'caption',
        'media_type', 'likes_count', 'comments_count', 'posted_at',
        'fetched_at', 'last_commented_at', 'comment_jobs_created'
    ];
    
    protected array $casts = [
        'author_user_id' => 'integer',
        'likes_count' => 'integer',
        'comments_count' => 'integer',
        'comment_jobs_created' => 'boolean',
        'posted_at' => 'datetime',
        'fetched_at' => 'datetime',
        'last_commented_at' => 'datetime'
    ];

    /**
     * Find post by media ID
     */
    public function findByMediaId(string $mediaId): ?array
    {
        return $this->findWhere(['media_id' => $mediaId]);
    }

    /**
     * Find post by shortcode
     */
    public function findByShortcode(string $shortcode): ?array
    {
        return $this->findWhere(['shortcode' => $shortcode]);
    }

    /**
     * Get user's recent posts
     */
    public function getUserPosts(int $userId, int $limit = 20): array
    {
        return $this->findAll(
            ['author_user_id' => $userId],
            'posted_at DESC',
            $limit
        );
    }

    /**
     * Get posts that need comment jobs created
     */
    public function getPostsNeedingCommentJobs(int $limit = 50): array
    {
        $sql = "SELECT p.*, u.ig_username, u.subscription_status
                FROM {$this->table} p
                INNER JOIN users u ON p.author_user_id = u.id
                WHERE p.comment_jobs_created = 0
                AND u.subscription_status = 'active'
                AND u.ig_connected = 1
                AND p.posted_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                ORDER BY p.posted_at DESC
                LIMIT ?";
        
        return $this->db->exec($sql, [$limit]);
    }

    /**
     * Create or update post from Instagram data
     */
    public function createOrUpdateFromInstagram(int $userId, array $igData): array
    {
        $existingPost = $this->findByMediaId($igData['media_id']);
        
        $postData = [
            'author_user_id' => $userId,
            'media_id' => $igData['media_id'],
            'shortcode' => $igData['shortcode'] ?? '',
            'permalink' => $igData['permalink'] ?? $igData['url'] ?? '',
            'caption' => $igData['caption'] ?? '',
            'media_type' => $this->determineMediaType($igData),
            'likes_count' => $igData['likes_count'] ?? $igData['like_count'] ?? 0,
            'comments_count' => $igData['comments_count'] ?? $igData['comment_count'] ?? 0,
            'posted_at' => $this->parseInstagramDate($igData['timestamp'] ?? $igData['taken_at'] ?? null),
            'fetched_at' => date('Y-m-d H:i:s')
        ];

        if ($existingPost) {
            // Update existing post (don't change comment_jobs_created)
            unset($postData['author_user_id'], $postData['media_id']); // Don't update these
            return $this->update($existingPost['id'], $postData);
        } else {
            // Create new post
            $postData['comment_jobs_created'] = false;
            return $this->create($postData);
        }
    }

    /**
     * Mark post as having comment jobs created
     */
    public function markCommentJobsCreated(int $postId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET comment_jobs_created = 1 WHERE id = ?",
            [$postId]
        );
        
        return $result > 0;
    }

    /**
     * Update last commented timestamp
     */
    public function updateLastCommented(int $postId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET last_commented_at = NOW() WHERE id = ?",
            [$postId]
        );
        
        return $result > 0;
    }

    /**
     * Get posts with engagement stats
     */
    public function getPostsWithEngagement(int $userId, int $days = 30): array
    {
        $sql = "SELECT 
                    p.*,
                    COALESCE(cj.comment_count, 0) as received_comments,
                    CASE 
                        WHEN p.likes_count + p.comments_count > 0 
                        THEN ((p.likes_count + p.comments_count) / GREATEST(u.followers_count, 1)) * 100 
                        ELSE 0 
                    END as engagement_rate
                FROM {$this->table} p
                LEFT JOIN (
                    SELECT post_id, COUNT(*) as comment_count
                    FROM comment_jobs 
                    WHERE status = 'completed'
                    GROUP BY post_id
                ) cj ON p.id = cj.post_id
                INNER JOIN users u ON p.author_user_id = u.id
                WHERE p.author_user_id = ? 
                AND p.posted_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                ORDER BY p.posted_at DESC";
        
        return $this->db->exec($sql, [$userId, $days]);
    }

    /**
     * Determine media type from Instagram data
     */
    private function determineMediaType(array $igData): string
    {
        if (isset($igData['media_type'])) {
            return strtolower($igData['media_type']);
        }
        
        if (isset($igData['is_video']) && $igData['is_video']) {
            return 'video';
        }
        
        if (isset($igData['children']) && count($igData['children']) > 1) {
            return 'carousel';
        }
        
        return 'image';
    }

    /**
     * Parse Instagram timestamp to MySQL datetime
     */
    private function parseInstagramDate(?string $timestamp): ?string
    {
        if (!$timestamp) {
            return null;
        }
        
        // Handle Unix timestamp
        if (is_numeric($timestamp)) {
            return date('Y-m-d H:i:s', (int)$timestamp);
        }
        
        // Handle ISO date string
        try {
            $date = new \DateTime($timestamp);
            return $date->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Clean up old posts
     */
    public function cleanupOldPosts(int $daysToKeep = 90): int
    {
        $result = $this->db->exec(
            "DELETE FROM {$this->table} WHERE fetched_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$daysToKeep]
        );
        
        return $result;
    }
}
