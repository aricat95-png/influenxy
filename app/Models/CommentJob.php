<?php

namespace App\Models;

/**
 * Comment Job Model
 * 
 * Handles comment scheduling and execution jobs
 */
class CommentJob extends BaseModel
{
    protected string $table = 'comment_jobs';
    
    protected array $fillable = [
        'post_id', 'commenter_user_id', 'target_user_id', 'comment_text',
        'scheduled_at', 'executed_at', 'status', 'error_message',
        'retry_count', 'max_retries', 'priority'
    ];
    
    protected array $casts = [
        'post_id' => 'integer',
        'commenter_user_id' => 'integer',
        'target_user_id' => 'integer',
        'retry_count' => 'integer',
        'max_retries' => 'integer',
        'priority' => 'integer',
        'scheduled_at' => 'datetime',
        'executed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Get pending jobs ready to execute
     */
    public function getPendingJobs(int $limit = 10): array
    {
        $sql = "SELECT cj.*, p.permalink as post_url, 
                       u1.ig_username as commenter_username,
                       u2.ig_username as target_username
                FROM {$this->table} cj
                INNER JOIN ig_posts p ON cj.post_id = p.id
                INNER JOIN users u1 ON cj.commenter_user_id = u1.id
                INNER JOIN users u2 ON cj.target_user_id = u2.id
                WHERE cj.status = 'pending' 
                AND cj.scheduled_at <= NOW()
                AND u1.ig_connected = 1
                AND u1.subscription_status = 'active'
                ORDER BY cj.priority DESC, cj.scheduled_at ASC
                LIMIT ?";
        
        return $this->db->exec($sql, [$limit]);
    }

    /**
     * Create comment job
     */
    public function createJob(int $postId, int $commenterUserId, int $targetUserId, string $commentText, string $scheduledAt): array
    {
        return $this->create([
            'post_id' => $postId,
            'commenter_user_id' => $commenterUserId,
            'target_user_id' => $targetUserId,
            'comment_text' => $commentText,
            'scheduled_at' => $scheduledAt,
            'status' => 'pending',
            'retry_count' => 0,
            'max_retries' => 3,
            'priority' => 5
        ]);
    }

    /**
     * Mark job as completed
     */
    public function markCompleted(int $jobId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET status = 'completed', executed_at = NOW() WHERE id = ?",
            [$jobId]
        );
        
        return $result > 0;
    }

    /**
     * Mark job as failed and handle retries
     */
    public function markFailed(int $jobId, string $errorMessage): bool
    {
        // Get current job
        $job = $this->find($jobId);
        if (!$job) {
            return false;
        }

        $newRetryCount = $job['retry_count'] + 1;
        $newStatus = ($newRetryCount >= $job['max_retries']) ? 'failed' : 'pending';
        
        // If retrying, schedule for later (exponential backoff)
        $nextScheduled = null;
        if ($newStatus === 'pending') {
            $backoffMinutes = min(60, pow(2, $newRetryCount) * 5); // 5, 10, 20, 40, 60 minutes
            $nextScheduled = date('Y-m-d H:i:s', strtotime("+{$backoffMinutes} minutes"));
        }

        $sql = "UPDATE {$this->table} 
                SET status = ?, retry_count = ?, error_message = ?" .
                ($nextScheduled ? ", scheduled_at = ?" : "") .
                " WHERE id = ?";
        
        $params = [$newStatus, $newRetryCount, $errorMessage];
        if ($nextScheduled) {
            $params[] = $nextScheduled;
        }
        $params[] = $jobId;
        
        $result = $this->db->exec($sql, $params);
        
        return $result > 0;
    }

    /**
     * Get user's comment statistics
     */
    public function getUserStats(int $userId, int $days = 30): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_jobs,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                    AVG(CASE WHEN status = 'completed' THEN TIMESTAMPDIFF(MINUTE, scheduled_at, executed_at) END) as avg_execution_delay
                FROM {$this->table} 
                WHERE commenter_user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        
        $result = $this->db->exec($sql, [$userId, $days]);
        
        return $result ? $result[0] : [
            'total_jobs' => 0,
            'completed' => 0,
            'failed' => 0,
            'pending' => 0,
            'avg_execution_delay' => 0
        ];
    }

    /**
     * Cancel all pending jobs for a user
     */
    public function cancelUserJobs(int $userId): int
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET status = 'cancelled' WHERE commenter_user_id = ? AND status = 'pending'",
            [$userId]
        );
        
        return $result;
    }
}
