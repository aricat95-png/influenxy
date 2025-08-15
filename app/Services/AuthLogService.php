<?php

namespace App\Services;

/**
 * Authentication Log Service
 * 
 * Logs authentication attempts and detects credential issues
 */
class AuthLogService
{
    private $db;
    private $logger;
    private $notificationService;

    public function __construct()
    {
        $this->db = \Base::instance()->get('DB');
        $this->logger = \App\Services\LoggerService::getInstance();
        $this->notificationService = new NotificationService();
    }

    /**
     * Log an authentication attempt
     */
    public function logAuthAttempt(
        int $userId,
        string $service,
        string $attemptType,
        string $status,
        string $errorCode = null,
        string $errorMessage = null,
        array $responseData = null
    ): bool {
        try {
            // Log the attempt
            $this->db->exec(
                "INSERT INTO auth_attempt_logs 
                 (user_id, service, attempt_type, status, error_code, error_message, response_data, ip_address, user_agent) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $userId,
                    $service,
                    $attemptType,
                    $status,
                    $errorCode,
                    $errorMessage,
                    $responseData ? json_encode($responseData) : null,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    $_SERVER['HTTP_USER_AGENT'] ?? null
                ]
            );

            // Update user's Instagram status
            $this->updateUserInstagramStatus($userId, $status, $errorMessage);

            // Check if we need to create notifications
            if ($status === 'failed' || $status === 'error') {
                $this->handleAuthFailure($userId, $service, $errorMessage, $errorCode);
            } else if ($status === 'success') {
                $this->handleAuthSuccess($userId, $service);
            }

            return true;

        } catch (\Exception $e) {
            $this->logger->error('Failed to log auth attempt', [
                'user_id' => $userId,
                'service' => $service,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Update user's Instagram status based on auth attempt
     */
    private function updateUserInstagramStatus(int $userId, string $status, string $errorMessage = null): void
    {
        try {
            $igStatus = $status === 'success' ? 'connected' : 'error';
            
            if ($status === 'success') {
                // Reset error count on success
                $this->db->exec(
                    "UPDATE users SET 
                     ig_last_auth_success = NOW(),
                     ig_last_auth_attempt = NOW(),
                     ig_auth_error_count = 0,
                     ig_status = ?,
                     ig_error_message = NULL
                     WHERE id = ?",
                    [$igStatus, $userId]
                );
            } else {
                // Increment error count on failure
                $this->db->exec(
                    "UPDATE users SET 
                     ig_last_auth_attempt = NOW(),
                     ig_auth_error_count = ig_auth_error_count + 1,
                     ig_status = ?,
                     ig_error_message = ?
                     WHERE id = ?",
                    [$igStatus, $errorMessage, $userId]
                );
            }

        } catch (\Exception $e) {
            $this->logger->error('Failed to update user IG status', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Handle authentication failure
     */
    private function handleAuthFailure(int $userId, string $service, string $errorMessage = null, string $errorCode = null): void
    {
        // Get current error count
        $userData = $this->db->exec(
            "SELECT ig_auth_error_count, name, ig_username FROM users WHERE id = ?",
            [$userId]
        )[0] ?? null;

        if (!$userData) return;

        $errorCount = (int)($userData['ig_auth_error_count'] ?? 0);

        // Determine if we should notify based on error patterns
        $shouldNotify = false;
        $notificationMessage = '';

        // Check for specific Instagram error patterns
        if ($errorMessage) {
            $errorLower = strtolower($errorMessage);
            
            if (strpos($errorLower, 'password') !== false || 
                strpos($errorLower, 'incorrect') !== false ||
                strpos($errorLower, 'invalid') !== false ||
                strpos($errorLower, 'login') !== false ||
                strpos($errorLower, 'authentication') !== false) {
                
                $shouldNotify = true;
                $notificationMessage = 'Your Instagram password appears to be incorrect. Please reconnect with the right credentials.';
                
            } else if (strpos($errorLower, 'suspended') !== false ||
                       strpos($errorLower, 'disabled') !== false ||
                       strpos($errorLower, 'blocked') !== false) {
                
                $shouldNotify = true;
                $notificationMessage = 'Your Instagram account appears to be suspended or restricted. Please check your account status.';
                
            } else if (strpos($errorLower, 'rate limit') !== false ||
                       strpos($errorLower, 'too many') !== false) {
                
                if ($errorCount >= 3) { // Only notify on repeated rate limits
                    $shouldNotify = true;
                    $notificationMessage = 'Instagram is rate limiting our requests. Your account connection will be retried later.';
                }
            }
        }

        // Notify on persistent failures (3+ consecutive errors)
        if ($errorCount >= 3 && !$shouldNotify) {
            $shouldNotify = true;
            $notificationMessage = 'Multiple failed attempts to access your Instagram account. Please check your credentials and reconnect.';
        }

        if ($shouldNotify) {
            $this->notificationService->notifyInstagramAuthError(
                $userId,
                $notificationMessage,
                [
                    'error_count' => $errorCount,
                    'error_code' => $errorCode,
                    'original_error' => $errorMessage,
                    'username' => $userData['ig_username']
                ]
            );

            $this->logger->warning('Instagram auth notification sent', [
                'user_id' => $userId,
                'username' => $userData['ig_username'],
                'error_count' => $errorCount,
                'error_message' => $errorMessage
            ]);
        }
    }

    /**
     * Handle authentication success
     */
    private function handleAuthSuccess(int $userId, string $service): void
    {
        // Mark any existing credential error notifications as resolved
        $this->db->exec(
            "UPDATE user_notifications 
             SET is_resolved = 1, resolved_at = NOW() 
             WHERE user_id = ? AND type = 'credential_error' AND is_resolved = 0",
            [$userId]
        );

        $this->logger->info('Instagram auth success, notifications resolved', [
            'user_id' => $userId
        ]);
    }

    /**
     * Get recent auth attempts for a user
     */
    public function getRecentAuthAttempts(int $userId, int $limit = 10): array
    {
        try {
            return $this->db->exec(
                "SELECT * FROM auth_attempt_logs 
                 WHERE user_id = ? 
                 ORDER BY attempted_at DESC 
                 LIMIT ?",
                [$userId, $limit]
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to get auth attempts', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Check if user has recent auth failures
     */
    public function hasRecentAuthFailures(int $userId, int $hoursBack = 24): bool
    {
        try {
            $result = $this->db->exec(
                "SELECT COUNT(*) as count FROM auth_attempt_logs 
                 WHERE user_id = ? AND status IN ('failed', 'error') 
                 AND attempted_at > DATE_SUB(NOW(), INTERVAL ? HOUR)",
                [$userId, $hoursBack]
            );
            
            return ((int)($result[0]['count'] ?? 0)) > 0;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get users with authentication issues
     */
    public function getUsersWithAuthIssues(): array
    {
        try {
            return $this->db->exec(
                "SELECT u.id, u.name, u.ig_username, u.ig_auth_error_count, 
                        u.ig_last_auth_attempt, u.ig_error_message
                 FROM users u 
                 WHERE u.ig_connected = 1 
                 AND u.ig_status = 'error' 
                 AND u.ig_auth_error_count >= 3
                 ORDER BY u.ig_last_auth_attempt DESC"
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to get users with auth issues', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
}
?>
