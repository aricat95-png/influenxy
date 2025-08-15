<?php

namespace App\Services;

/**
 * Notification Service
 * 
 * Manages user notifications for authentication errors and system alerts
 */
class NotificationService
{
    private $db;
    private $logger;

    public function __construct()
    {
        $this->db = \Base::instance()->get('DB');
        $this->logger = \App\Services\LoggerService::getInstance();
    }

    /**
     * Create a new notification for a user
     */
    public function createNotification(
        int $userId, 
        string $type, 
        string $title, 
        string $message, 
        string $severity = 'medium', 
        array $data = null
    ): bool {
        try {
            // Check if similar notification already exists (avoid spam)
            $existing = $this->db->exec(
                "SELECT id FROM user_notifications 
                 WHERE user_id = ? AND type = ? AND is_resolved = 0 
                 AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
                 LIMIT 1",
                [$userId, $type]
            );

            if (!empty($existing)) {
                // Update existing notification instead of creating duplicate
                $this->db->exec(
                    "UPDATE user_notifications 
                     SET message = ?, data = ?, created_at = NOW() 
                     WHERE id = ?",
                    [$message, $data ? json_encode($data) : null, $existing[0]['id']]
                );
                return true;
            }

            // Create new notification
            $this->db->exec(
                "INSERT INTO user_notifications 
                 (user_id, type, title, message, severity, data) 
                 VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $userId, 
                    $type, 
                    $title, 
                    $message, 
                    $severity, 
                    $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null
                ]
            );

            $this->logger->info('Notification created', [
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'severity' => $severity
            ]);

            return true;

        } catch (\Exception $e) {
            $this->logger->error('Failed to create notification', [
                'user_id' => $userId,
                'type' => $type,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Create Instagram authentication error notification
     */
    public function notifyInstagramAuthError(int $userId, string $errorMessage, array $errorData = []): bool
    {
        $title = 'Instagram Connection Problem';
        $message = "We couldn't access your Instagram account. Error: {$errorMessage}. Please reconnect your account with the correct credentials.";
        
        return $this->createNotification(
            $userId, 
            'credential_error', 
            $title, 
            $message, 
            'high',
            array_merge($errorData, [
                'action_required' => true,
                'action_url' => '/ig/connect',
                'error_type' => 'authentication'
            ])
        );
    }

    /**
     * Create Instagram connection lost notification
     */
    public function notifyConnectionLost(int $userId, string $reason = ''): bool
    {
        $title = 'Instagram Connection Lost';
        $message = "Your Instagram connection has been lost. " . ($reason ? "Reason: {$reason}. " : "") . "Please reconnect your account.";
        
        return $this->createNotification(
            $userId, 
            'connection_lost', 
            $title, 
            $message, 
            'high',
            [
                'action_required' => true,
                'action_url' => '/ig/connect',
                'reconnect_needed' => true
            ]
        );
    }

    /**
     * Get unread notifications for a user
     */
    public function getUnreadNotifications(int $userId, int $limit = 10): array
    {
        try {
            return $this->db->exec(
                "SELECT * FROM user_notifications 
                 WHERE user_id = ? AND is_read = 0 
                 ORDER BY created_at DESC 
                 LIMIT ?",
                [$userId, $limit]
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to get notifications', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get all notifications for a user
     */
    public function getAllNotifications(int $userId, int $limit = 50): array
    {
        try {
            return $this->db->exec(
                "SELECT * FROM user_notifications 
                 WHERE user_id = ? 
                 ORDER BY created_at DESC 
                 LIMIT ?",
                [$userId, $limit]
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to get all notifications', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get unresolved notifications for a user
     */
    public function getUnresolvedNotifications(int $userId, int $limit = 10): array
    {
        try {
            return $this->db->exec(
                "SELECT * FROM user_notifications 
                 WHERE user_id = ? AND is_resolved = 0 
                 ORDER BY created_at DESC 
                 LIMIT ?",
                [$userId, $limit]
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to get unresolved notifications', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(int $notificationId, int $userId): bool
    {
        try {
            $result = $this->db->exec(
                "UPDATE user_notifications 
                 SET is_read = 1, read_at = NOW() 
                 WHERE id = ? AND user_id = ?",
                [$notificationId, $userId]
            );
            
            return $result > 0;
        } catch (\Exception $e) {
            $this->logger->error('Failed to mark notification as read', [
                'notification_id' => $notificationId,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Mark notification as resolved
     */
    public function markAsResolved(int $notificationId, int $userId): bool
    {
        try {
            $result = $this->db->exec(
                "UPDATE user_notifications 
                 SET is_resolved = 1, resolved_at = NOW() 
                 WHERE id = ? AND user_id = ?",
                [$notificationId, $userId]
            );
            
            return $result > 0;
        } catch (\Exception $e) {
            $this->logger->error('Failed to mark notification as resolved', [
                'notification_id' => $notificationId,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get count of unread critical notifications
     */
    public function getUnreadCriticalCount(int $userId): int
    {
        try {
            $result = $this->db->exec(
                "SELECT COUNT(*) as count FROM user_notifications 
                 WHERE user_id = ? AND is_read = 0 AND severity IN ('high', 'critical')",
                [$userId]
            );
            
            return (int)($result[0]['count'] ?? 0);
        } catch (\Exception $e) {
            $this->logger->error('Failed to get critical notification count', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Clean old resolved notifications
     */
    public function cleanOldNotifications(int $daysOld = 30): int
    {
        try {
            $result = $this->db->exec(
                "DELETE FROM user_notifications 
                 WHERE is_resolved = 1 AND resolved_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
                [$daysOld]
            );
            
            $this->logger->info('Cleaned old notifications', [
                'deleted_count' => $result,
                'days_old' => $daysOld
            ]);
            
            return $result;
        } catch (\Exception $e) {
            $this->logger->error('Failed to clean old notifications', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
}
?>
