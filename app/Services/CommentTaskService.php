<?php

namespace App\Services;

use App\Models\CommentJob;
use App\Models\User;
use App\Models\IgPost;

/**
 * Comment Task Service
 * 
 * Manages the hybrid comment system - creates tasks for users to comment
 */
class CommentTaskService
{
    private CommentJob $commentJobModel;
    private User $userModel;
    private IgPost $igPostModel;
    private CommentGeneratorService $commentGenerator;
    private LoggerService $logger;
    private $db;

    public function __construct()
    {
        $this->commentJobModel = new CommentJob();
        $this->userModel = new User();
        $this->igPostModel = new IgPost();
        $this->commentGenerator = new \App\Services\CommentGeneratorService();
        $this->logger = LoggerService::getInstance();
        $this->db = \Base::instance()->get('DB');
    }

    /**
     * Create comment tasks for new posts
     */
    public function createCommentTasksForPost(int $postId, int $authorUserId): int
    {
        try {
            // Get the post details
            $post = $this->igPostModel->findById($postId);
            if (!$post) {
                throw new \RuntimeException('Post not found');
            }

            // Get active users (excluding the post author)
            $activeUsers = $this->getActiveUsersForCommenting($authorUserId);
            
            if (empty($activeUsers)) {
                $this->logger->info('No active users available for commenting', [
                    'post_id' => $postId,
                    'author_id' => $authorUserId
                ]);
                return 0;
            }

            $tasksCreated = 0;
            
            foreach ($activeUsers as $user) {
                // Generate intelligent comment for this post
                $commentText = $this->commentGenerator->generateComment($post['caption'] ?? '');
                
                // Create comment task
                $taskData = [
                    'post_id' => $postId,
                    'commenter_user_id' => $user['id'],
                    'target_username' => $post['author_username'] ?? '',
                    'shortcode' => $post['shortcode'] ?? '',
                    'comment_text' => $commentText,
                    'status' => 'pending',
                    'task_type' => 'hybrid_comment',
                    'scheduled_at' => date('Y-m-d H:i:s', time() + rand(300, 3600)), // 5 min to 1 hour delay
                    'created_at' => date('Y-m-d H:i:s')
                ];

                if ($this->commentJobModel->create($taskData)) {
                    $tasksCreated++;
                    
                    $this->logger->info('Comment task created', [
                        'post_id' => $postId,
                        'commenter_id' => $user['id'],
                        'target_username' => $taskData['target_username']
                    ]);
                }
            }

            return $tasksCreated;

        } catch (\Exception $e) {
            $this->logger->error('Failed to create comment tasks', [
                'post_id' => $postId,
                'author_id' => $authorUserId,
                'error' => $e->getMessage()
            ]);
            
            return 0;
        }
    }

    /**
     * Get pending comment tasks for a user
     */
    public function getPendingTasksForUser(int $userId, int $limit = 10): array
    {
        $sql = "SELECT cj.*, ip.caption, ip.media_url, ip.permalink 
                FROM comment_jobs cj
                LEFT JOIN ig_posts ip ON cj.post_id = ip.id
                WHERE cj.commenter_user_id = ? 
                AND cj.status = 'pending' 
                AND cj.task_type = 'hybrid_comment'
                AND cj.scheduled_at <= NOW()
                ORDER BY cj.scheduled_at ASC 
                LIMIT ?";
        
        return $this->db->exec($sql, [$userId, $limit]);
    }

    /**
     * Mark task as completed
     */
    public function markTaskCompleted(int $taskId, int $userId): bool
    {
        try {
            $result = $this->db->exec(
                "UPDATE comment_jobs 
                 SET status = 'completed', 
                     executed_at = NOW(),
                     updated_at = NOW()
                 WHERE id = ? AND commenter_user_id = ? AND status = 'pending'",
                [$taskId, $userId]
            );

            if ($result > 0) {
                $this->logger->info('Comment task marked as completed', [
                    'task_id' => $taskId,
                    'user_id' => $userId
                ]);
                return true;
            }

            return false;

        } catch (\Exception $e) {
            $this->logger->error('Failed to mark task as completed', [
                'task_id' => $taskId,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            
            return false;
        }
    }

    /**
     * Skip a task (user chooses not to comment)
     */
    public function skipTask(int $taskId, int $userId): bool
    {
        try {
            $result = $this->db->exec(
                "UPDATE comment_jobs 
                 SET status = 'skipped', 
                     updated_at = NOW()
                 WHERE id = ? AND commenter_user_id = ? AND status = 'pending'",
                [$taskId, $userId]
            );

            return $result > 0;

        } catch (\Exception $e) {
            $this->logger->error('Failed to skip task', [
                'task_id' => $taskId,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            
            return false;
        }
    }

    /**
     * Get active users for commenting (excluding post author)
     */
    private function getActiveUsersForCommenting(int $excludeUserId): array
    {
        $sql = "SELECT id, name, ig_username 
                FROM users 
                WHERE id != ? 
                AND ig_connected = 1 
                AND status = 'active'
                AND (subscription_status = 'active' OR user_type = 'premium')
                ORDER BY RAND() 
                LIMIT 10"; // Max 10 users per post
        
        return $this->db->exec($sql, [$excludeUserId]);
    }

    /**
     * Get comment task statistics for user
     */
    public function getUserTaskStats(int $userId): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_tasks,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_tasks,
                    SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) as skipped_tasks
                FROM comment_jobs 
                WHERE commenter_user_id = ? 
                AND task_type = 'hybrid_comment'
                AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        
        $result = $this->db->exec($sql, [$userId]);
        
        return $result[0] ?? [
            'total_tasks' => 0,
            'completed_tasks' => 0,
            'pending_tasks' => 0,
            'skipped_tasks' => 0
        ];
    }
}
