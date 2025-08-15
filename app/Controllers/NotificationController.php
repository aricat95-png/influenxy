<?php

namespace App\Controllers;

use App\Services\NotificationService;

/**
 * Notification Controller
 * 
 * Handles notification management via API
 */
class NotificationController extends BaseController
{
    private NotificationService $notificationService;

    public function __construct()
    {
        parent::__construct();
        $this->notificationService = new NotificationService();
    }

    /**
     * Get user notifications
     * GET /api/notifications
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            $limit = (int)($f3->get('GET.limit') ?? 20);
            $limit = min(max($limit, 1), 100); // Between 1 and 100

            $notifications = $this->notificationService->getAllNotifications($user['id'], $limit);
            $unreadCount = $this->notificationService->getUnreadCriticalCount($user['id']);

            $this->json([
                'success' => true,
                'notifications' => $notifications,
                'unread_count' => $unreadCount,
                'total' => count($notifications)
            ]);

        } catch (\Exception $e) {
            $this->json([
                'success' => false,
                'error' => 'Failed to fetch notifications'
            ], 500);
        }
    }

    /**
     * Mark notification as read
     * POST /api/notifications/@id/read
     */
    public function markAsRead(\Base $f3, array $params): void
    {
        $user = $this->requireAuth();
        $notificationId = (int)$params['id'];

        try {
            $this->validateCSRF();

            $success = $this->notificationService->markAsRead($notificationId, $user['id']);

            if ($success) {
                $this->json([
                    'success' => true,
                    'message' => 'Notification marked as read'
                ]);
            } else {
                $this->json([
                    'success' => false,
                    'error' => 'Notification not found or unauthorized'
                ], 404);
            }

        } catch (\Exception $e) {
            $this->json([
                'success' => false,
                'error' => 'Failed to mark notification as read'
            ], 500);
        }
    }

    /**
     * Mark notification as resolved
     * POST /api/notifications/@id/resolve
     */
    public function markAsResolved(\Base $f3, array $params): void
    {
        $user = $this->requireAuth();
        $notificationId = (int)$params['id'];

        try {
            $this->validateCSRF();

            $success = $this->notificationService->markAsResolved($notificationId, $user['id']);

            if ($success) {
                $this->json([
                    'success' => true,
                    'message' => 'Notification marked as resolved'
                ]);
            } else {
                $this->json([
                    'success' => false,
                    'error' => 'Notification not found or unauthorized'
                ], 404);
            }

        } catch (\Exception $e) {
            $this->json([
                'success' => false,
                'error' => 'Failed to mark notification as resolved'
            ], 500);
        }
    }

    /**
     * Get notification statistics
     * GET /api/notifications/stats
     */
    public function stats(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            $unreadCount = $this->notificationService->getUnreadCriticalCount($user['id']);
            $recentNotifications = $this->notificationService->getUnreadNotifications($user['id'], 5);

            $this->json([
                'success' => true,
                'unread_count' => $unreadCount,
                'has_critical' => $unreadCount > 0,
                'recent' => $recentNotifications
            ]);

        } catch (\Exception $e) {
            $this->json([
                'success' => false,
                'error' => 'Failed to fetch notification stats'
            ], 500);
        }
    }
}
?>
