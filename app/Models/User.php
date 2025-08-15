<?php

namespace App\Models;

use App\Services\EncryptionService;

/**
 * User Model
 * 
 * Handles user data operations including Instagram credentials encryption
 */
class User extends BaseModel
{
    protected string $table = 'users';
    
    protected array $fillable = [
        'name', 'email', 'password', 'user_type', 'role', 'ig_username', 'ig_pass_enc',
        'ig_connected', 'phone', 'gender', 'avatar', 'bio', 'country', 'language',
        'followers_count', 'following_count', 'posts_count', 'last_activity', 'status',
        'email_verified_at', 'subscription_status', 'subscription_plan', 'location',
        'website', 'birthdate', 'paypal_email', 'ig_bio', 'ig_website'
    ];
    
    protected array $hidden = [
        'password', 'ig_pass_enc'
    ];
    
    protected array $casts = [
        'ig_connected' => 'boolean',
        'followers_count' => 'integer',
        'following_count' => 'integer',
        'posts_count' => 'integer',
        'email_verified_at' => 'datetime',
        'last_activity' => 'datetime'
    ];

    /**
     * Transform record to add computed fields
     */
    protected function transformRecord(array $record): array
    {
        $record = parent::transformRecord($record);
        
        // Add avatar_url computed field
        if (!empty($record['avatar'])) {
            $record['avatar_url'] = '/' . ltrim($record['avatar'], '/');
        } else {
            $record['avatar_url'] = null;
        }
        
        return $record;
    }

    /**
     * Find user by email
     */
    public function findByEmail(string $email): ?array
    {
        return $this->findWhere(['email' => $email]);
    }

    /**
     * Find user by email with password (for authentication)
     */
    public function findByEmailWithPassword(string $email): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE email = ? LIMIT 1",
            [$email]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Find user by name (username) with password for authentication
     */
    public function findByNameWithPassword(string $name): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE name = ? LIMIT 1",
            [$name]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Find user by Instagram username with password for authentication
     */
    public function findByInstagramUsernameWithPassword(string $igUsername): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE ig_username = ? LIMIT 1",
            [$igUsername]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Find user by Instagram username
     */
    public function findByInstagramUsername(string $igUsername): ?array
    {
        return $this->findWhere(['ig_username' => $igUsername]);
    }

    /**
     * Create user with hashed password
     */
    public function createUser(array $data): array
    {
        if (isset($data['password'])) {
            // En la BD real el campo se llama 'password', no 'password_hash'
            $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        
        return $this->create($data);
    }

    /**
     * Verify user password
     */
    public function verifyPassword(int $userId, string $password): bool
    {
        $result = $this->db->exec(
            "SELECT password FROM {$this->table} WHERE id = ?",
            [$userId]
        );
        
        if (empty($result)) {
            return false;
        }
        
        return password_verify($password, $result[0]['password']);
    }

    /**
     * Update password
     */
    public function updatePassword(int $userId, string $newPassword): bool
    {
        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        
        $result = $this->db->exec(
            "UPDATE {$this->table} SET password = ? WHERE id = ?",
            [$passwordHash, $userId]
        );
        
        return $result > 0;
    }

    /**
     * Connect Instagram account
     */
    public function connectInstagram(int $userId, string $igUsername, string $igPassword): bool
    {
        try {
            $encryption = new EncryptionService($_ENV['APP_KEY']);
            $encryptedCredentials = $encryption->encryptInstagramCredentials($igUsername, $igPassword);
            
            $result = $this->db->exec(
                "UPDATE {$this->table} SET ig_username = ?, ig_pass_enc = ?, ig_connected = 1 WHERE id = ?",
                [$igUsername, $encryptedCredentials, $userId]
            );
            
            return $result > 0;
            
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Disconnect Instagram account and reset all IG stats
     */
    public function disconnectInstagram(int $userId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET 
                ig_username = NULL, 
                ig_pass_enc = NULL, 
                ig_connected = 0,
                followers_count = 0,
                following_count = 0,
                posts_count = 0,
                avatar = NULL
            WHERE id = ?",
            [$userId]
        );
        
        return $result > 0;
    }

    /**
     * Get Instagram credentials (decrypted)
     */
    public function getInstagramCredentials(int $userId): ?array
    {
        $result = $this->db->exec(
            "SELECT ig_username, ig_pass_enc FROM {$this->table} WHERE id = ? AND ig_connected = 1",
            [$userId]
        );
        
        if (empty($result)) {
            return null;
        }
        
        $user = $result[0];
        
        if (!isset($user['ig_pass_enc']) || empty($user['ig_pass_enc'])) {
            return null;
        }
        
        try {
            $encryption = new EncryptionService($_ENV['APP_KEY']);
            $credentials = $encryption->decryptInstagramCredentials($user['ig_pass_enc']);
            
            return [
                'username' => $user['ig_username'],
                'password' => $credentials['password']
            ];
            
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Update Instagram profile stats
     */
    public function updateInstagramStats(int $userId, array $stats): bool
    {
        $allowedStats = ['followers_count', 'following_count', 'posts_count', 'ig_bio', 'ig_website'];
        $updateData = array_intersect_key($stats, array_flip($allowedStats));
        
        if (empty($updateData)) {
            return false;
        }
        
        $setClauses = [];
        $params = [];
        
        foreach ($updateData as $field => $value) {
            $setClauses[] = "{$field} = ?";
            $params[] = $value;
        }
        
        $params[] = $userId;
        
        $result = $this->db->exec(
            "UPDATE {$this->table} SET " . implode(', ', $setClauses) . " WHERE id = ?",
            $params
        );
        
        return $result > 0;
    }

    /**
     * Update last activity
     */
    public function updateLastActivity(int $userId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET last_activity = NOW() WHERE id = ?",
            [$userId]
        );
        
        return $result > 0;
    }

    /**
     * Update user avatar
     */
    public function updateAvatar(int $userId, string $avatarPath): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET avatar = ? WHERE id = ?",
            [$avatarPath, $userId]
        );
        
        return $result > 0;
    }

    /**
     * Update Instagram connection status
     */
    public function updateInstagramStatus(int $userId, string $status): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET ig_status = ? WHERE id = ?",
            [$status, $userId]
        );
        
        return $result > 0;
    }

    /**
     * Get user subscription
     */
    public function getSubscription(int $userId): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM subscriptions WHERE user_id = ? ORDER BY created_at DESC LIMIT 1",
            [$userId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Check if user has active subscription
     */
    public function hasActiveSubscription(int $userId): bool
    {
        $result = $this->db->exec(
            "SELECT COUNT(*) as count FROM subscriptions 
             WHERE user_id = ? AND status = 'active' AND current_period_end > NOW()",
            [$userId]
        );
        
        return $result && $result[0]['count'] > 0;
    }

    /**
     * Get active users with Instagram connected
     */
    public function getActiveUsersWithInstagram(): array
    {
        return $this->query(
            "SELECT id, name, ig_username, followers_count, following_count, posts_count 
             FROM {$this->table} 
             WHERE status = 'active' AND ig_connected = 1"
        );
    }

    /**
     * Get users by subscription status
     */
    public function getUsersBySubscription(string $status = 'active'): array
    {
        return $this->query(
            "SELECT u.id, u.name, u.email, u.ig_username, u.ig_connected, u.followers_count, u.following_count, u.posts_count, 
                    s.plan, s.status as subscription_status
             FROM {$this->table} u
             INNER JOIN subscriptions s ON u.id = s.user_id
             WHERE u.status = 'active' AND s.status = ?
             ORDER BY s.created_at DESC",
            [$status]
        );
    }

    /**
     * Search users by name or email
     */
    public function search(string $query, int $limit = 50): array
    {
        $searchTerm = "%{$query}%";
        
        return $this->query(
            "SELECT id, name, email, ig_username, followers_count, status
             FROM {$this->table}
             WHERE (name LIKE ? OR email LIKE ? OR ig_username LIKE ?)
             AND status != 'suspended'
             ORDER BY followers_count DESC
             LIMIT {$limit}",
            [$searchTerm, $searchTerm, $searchTerm]
        );
    }

}
