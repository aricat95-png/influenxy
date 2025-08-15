<?php

namespace App\Controllers;

use App\Models\CommentJob;

/**
 * Comment Task Controller
 * 
 * Handles the hybrid comment system interface
 */
class CommentTaskController extends BaseController
{
    private CommentJob $commentJobModel;

    public function __construct()
    {
        parent::__construct();
        $this->commentJobModel = new CommentJob();
    }

    /**
     * Show pending comment tasks for current user
     * GET /comment-tasks
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            // Get pending comment jobs for this user
            $pendingTasks = $this->commentJobModel->getPendingJobs(20);
            
            // Get user task stats
            $taskStats = $this->commentJobModel->getUserStats($user['id']);

            echo $this->render('comment-tasks/index.twig', [
                'title' => 'Comment Tasks - ' . $_ENV['APP_NAME'],
                'pending_tasks' => $pendingTasks,
                'task_stats' => $taskStats,
                'user' => $user
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to load comment tasks', [
                'user_id' => $user['id'],
                'error' => $e->getMessage()
            ]);

            $_SESSION['errors'] = ['Error loading comment tasks. Please try again.'];
            $this->redirect('/dashboard');
        }
    }

    /**
     * Mark task as completed
     * POST /comment-tasks/{id}/complete
     */
    public function complete(\Base $f3): void
    {
        $user = $this->requireAuth();
        $taskId = (int) $f3->get('PARAMS.id');

        try {
            $this->validateCSRF();

            if ($this->commentTaskService->markTaskCompleted($taskId, $user['id'])) {
                $_SESSION['success'] = '¡Comentario marcado como completado! 🎉';
            } else {
                $_SESSION['errors'] = ['No se pudo marcar la tarea como completada.'];
            }

        } catch (\Exception $e) {
            $_SESSION['errors'] = [$e->getMessage()];
        }

        $this->redirect('/comment-tasks');
    }

    /**
     * Skip a task
     * POST /comment-tasks/{id}/skip
     */
    public function skip(\Base $f3): void
    {
        $user = $this->requireAuth();
        $taskId = (int) $f3->get('PARAMS.id');

        try {
            $this->validateCSRF();

            if ($this->commentTaskService->skipTask($taskId, $user['id'])) {
                $_SESSION['success'] = 'Tarea omitida correctamente.';
            } else {
                $_SESSION['errors'] = ['No se pudo omitir la tarea.'];
            }

        } catch (\Exception $e) {
            $_SESSION['errors'] = [$e->getMessage()];
        }

        $this->redirect('/comment-tasks');
    }

    /**
     * Get comment URL for 1-click commenting
     * GET /comment-tasks/{id}/comment-url
     */
    public function getCommentUrl(\Base $f3): void
    {
        $user = $this->requireAuth();
        $taskId = (int) $f3->get('PARAMS.id');

        try {
            // Get task details
            $task = $this->db->exec(
                "SELECT * FROM comment_jobs WHERE id = ? AND commenter_user_id = ? AND status = 'pending'",
                [$taskId, $user['id']]
            );

            if (empty($task)) {
                throw new \RuntimeException('Task not found or already completed');
            }

            $taskData = $task[0];
            
            // Generate Instagram comment URL
            $instagramUrl = "https://www.instagram.com/p/{$taskData['shortcode']}/";
            
            // Prepare comment text (URL encoded for sharing)
            $commentText = urlencode($taskData['comment_text']);

            $this->json([
                'success' => true,
                'instagram_url' => $instagramUrl,
                'comment_text' => $taskData['comment_text'],
                'encoded_comment' => $commentText,
                'target_username' => $taskData['target_username'],
                'instructions' => [
                    '1. Haz clic para abrir Instagram',
                    '2. Copia el comentario sugerido',
                    '3. Pégalo en Instagram y envía',
                    '4. Regresa y marca como completado'
                ]
            ]);

        } catch (\Exception $e) {
            $this->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }
}
