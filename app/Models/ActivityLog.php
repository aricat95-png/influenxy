<?php

namespace App\Models;

/**
 * Activity Log Model
 * 
 * Handles user activity logging
 */
class ActivityLog extends BaseModel
{
    protected string $table = 'activity_logs';
    
    protected array $fillable = [
        'user_id', 'job_id', 'action', 'status', 'ip_address', 
        'user_agent', 'details', 'error_message'
    ];
    
    protected array $casts = [
        'user_id' => 'integer',
        'job_id' => 'integer',
        'details' => 'json',
        'created_at' => 'datetime'
    ];

    /**
     * Log user activity
     */
    public function logActivity(int $userId, string $action, string $status, array $details = [], ?string $errorMessage = null): array
    {
        return $this->create([
            'user_id' => $userId,
            'action' => $action,
            'status' => $status,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'details' => $details,
            'error_message' => $errorMessage
        ]);
    }

    /**
     * Get user's recent activity
     */
    public function getUserActivity(int $userId, int $limit = 20): array
    {
        return $this->findAll(
            ['user_id' => $userId],
            'created_at DESC',
            $limit
        );
    }

    /**
     * Get user's success rate for a period
     */
    public function getUserSuccessRate(int $userId, int $days = 30): float
    {
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as successful
                FROM {$this->table} 
                WHERE user_id = ? 
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        
        $result = $this->db->exec($sql, [$userId, $days]);
        
        if (empty($result) || $result[0]['total'] == 0) {
            return 0.0;
        }
        
        return round(($result[0]['successful'] / $result[0]['total']) * 100, 1);
    }

    /**
     * Get activity by action type
     */
    public function getActivityByAction(string $action, int $limit = 50): array
    {
        return $this->findAll(
            ['action' => $action],
            'created_at DESC',
            $limit
        );
    }

}
