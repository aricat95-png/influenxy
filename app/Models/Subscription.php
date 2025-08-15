<?php

namespace App\Models;

/**
 * Subscription Model
 * 
 * Handles user subscriptions with PayPal integration
 */
class Subscription extends BaseModel
{
    protected string $table = 'subscriptions';
    
    protected array $fillable = [
        'user_id', 'plan', 'amount', 'status', 'paypal_order_id',
        'current_period_start', 'current_period_end', 'cancelled_at'
    ];
    
    protected array $casts = [
        'user_id' => 'integer',
        'amount' => 'float',
        'current_period_start' => 'datetime',
        'current_period_end' => 'datetime',
        'cancelled_at' => 'datetime'
    ];

    /**
     * Find active subscription by user ID
     */
    public function findActiveByUserId(int $userId): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} 
             WHERE user_id = ? AND status = 'active' 
             AND current_period_end > NOW()
             ORDER BY created_at DESC LIMIT 1",
            [$userId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Find subscription by PayPal order ID
     */
    public function findByPayPalOrderId(string $orderId): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE paypal_order_id = ? LIMIT 1",
            [$orderId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Create subscription from PayPal order
     */
    public function createFromPayPalOrder(array $orderData): array
    {
        $planPrices = [
            'basic' => 9.99,
            'pro' => 19.99,
            'vip' => 39.99
        ];

        $subscriptionData = [
            'user_id' => $orderData['user_id'],
            'plan' => $orderData['plan'],
            'amount' => $planPrices[$orderData['plan']] ?? 0,
            'status' => 'active',
            'paypal_order_id' => $orderData['order_id'],
            'current_period_start' => date('Y-m-d H:i:s'),
            'current_period_end' => date('Y-m-d H:i:s', strtotime('+1 month'))
        ];
        
        return $this->create($subscriptionData);
    }

    /**
     * Cancel subscription
     */
    public function cancelSubscription(int $subscriptionId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'cancelled', cancelled_at = NOW(), updated_at = NOW()
             WHERE id = ?",
            [$subscriptionId]
        );
        
        return $result > 0;
    }

    /**
     * Reactivate subscription
     */
    public function reactivateSubscription(int $subscriptionId, string $newOrderId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'active', paypal_order_id = ?, cancelled_at = NULL,
                 current_period_start = NOW(), 
                 current_period_end = DATE_ADD(NOW(), INTERVAL 1 MONTH),
                 updated_at = NOW()
             WHERE id = ?",
            [$newOrderId, $subscriptionId]
        );
        
        return $result > 0;
    }

    /**
     * Update subscription status
     */
    public function updateStatus(int $subscriptionId, string $status): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = ?, updated_at = NOW()
             WHERE id = ?",
            [$status, $subscriptionId]
        );
        
        return $result > 0;
    }

    /**
     * Extend subscription period
     */
    public function extendPeriod(int $subscriptionId, int $months = 1): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET current_period_end = DATE_ADD(current_period_end, INTERVAL {$months} MONTH),
                 updated_at = NOW()
             WHERE id = ?",
            [$subscriptionId]
        );
        
        return $result > 0;
    }

    /**
     * Get subscriptions by status
     */
    public function getSubscriptionsByStatus(string $status, int $limit = 100): array
    {
        return $this->db->exec(
            "SELECT s.*, u.name as user_name, u.email as user_email
             FROM {$this->table} s
             INNER JOIN users u ON s.user_id = u.id
             WHERE s.status = ?
             ORDER BY s.created_at DESC
             LIMIT {$limit}",
            [$status]
        );
    }

    /**
     * Get expiring subscriptions
     */
    public function getExpiringSubscriptions(int $days = 7): array
    {
        return $this->db->exec(
            "SELECT s.*, u.name as user_name, u.email as user_email
             FROM {$this->table} s
             INNER JOIN users u ON s.user_id = u.id
             WHERE s.status = 'active' 
             AND s.current_period_end <= DATE_ADD(NOW(), INTERVAL {$days} DAY)
             AND s.current_period_end > NOW()
             ORDER BY s.current_period_end ASC"
        );
    }

    /**
     * Get expired subscriptions
     */
    public function getExpiredSubscriptions(): array
    {
        return $this->db->exec(
            "SELECT s.*, u.name as user_name, u.email as user_email
             FROM {$this->table} s
             INNER JOIN users u ON s.user_id = u.id
             WHERE s.status = 'active' 
             AND s.current_period_end < NOW()
             ORDER BY s.current_period_end ASC"
        );
    }

    /**
     * Mark expired subscriptions as past due
     */
    public function markExpiredAsPastDue(): int
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'past_due', updated_at = NOW()
             WHERE status = 'active' AND current_period_end < NOW()"
        );
        
        return $result;
    }

    /**
     * Get subscription statistics
     */
    public function getSubscriptionStats(): array
    {
        $stats = $this->db->exec(
            "SELECT 
                COUNT(*) as total_subscriptions,
                COUNT(CASE WHEN status = 'active' THEN 1 END) as active_subscriptions,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_subscriptions,
                COUNT(CASE WHEN status = 'past_due' THEN 1 END) as past_due_subscriptions,
                COUNT(CASE WHEN plan = 'basic' AND status = 'active' THEN 1 END) as basic_active,
                COUNT(CASE WHEN plan = 'pro' AND status = 'active' THEN 1 END) as pro_active,
                COUNT(CASE WHEN plan = 'vip' AND status = 'active' THEN 1 END) as vip_active,
                SUM(CASE WHEN status = 'active' THEN amount ELSE 0 END) as monthly_recurring_revenue
             FROM {$this->table}"
        );

        return $stats[0] ?? [];
    }

    /**
     * Get subscription growth by month
     */
    public function getSubscriptionGrowth(int $months = 12): array
    {
        return $this->db->exec(
            "SELECT 
                DATE_FORMAT(created_at, '%Y-%m') as month,
                COUNT(*) as new_subscriptions,
                COUNT(CASE WHEN plan = 'basic' THEN 1 END) as new_basic,
                COUNT(CASE WHEN plan = 'pro' THEN 1 END) as new_pro,
                COUNT(CASE WHEN plan = 'vip' THEN 1 END) as new_vip,
                SUM(amount) as monthly_revenue
             FROM {$this->table}
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$months} MONTH)
             GROUP BY DATE_FORMAT(created_at, '%Y-%m')
             ORDER BY month DESC"
        );
    }

    /**
     * Get user's subscription history
     */
    public function getUserSubscriptionHistory(int $userId): array
    {
        return $this->db->exec(
            "SELECT * FROM {$this->table} 
             WHERE user_id = ? 
             ORDER BY created_at DESC",
            [$userId]
        );
    }

    /**
     * Check if user can access feature based on plan
     */
    public function canAccessFeature(int $userId, string $feature): bool
    {
        $subscription = $this->findActiveByUserId($userId);
        
        if (!$subscription) {
            return false;
        }

        $features = [
            'basic' => ['comment_exchange', 'basic_campaigns', 'basic_support'],
            'pro' => ['comment_exchange', 'all_campaigns', 'priority_support', 'analytics'],
            'vip' => ['comment_exchange', 'all_campaigns', 'vip_support', 'analytics', 'custom_campaigns', 'api_access']
        ];

        $plan = $subscription['plan'];
        return in_array($feature, $features[$plan] ?? []);
    }

    /**
     * Get plan features
     */
    public function getPlanFeatures(string $plan): array
    {
        $features = [
            'basic' => [
                'name' => 'Plan Básico',
                'price' => 9.99,
                'features' => [
                    'Intercambio de comentarios automático',
                    'Acceso a campañas básicas',
                    'Soporte por email',
                    'Dashboard básico'
                ]
            ],
            'pro' => [
                'name' => 'Plan Pro',
                'price' => 19.99,
                'features' => [
                    'Todo del plan básico',
                    'Acceso a todas las campañas',
                    'Soporte prioritario',
                    'Analytics avanzados',
                    'Configuraciones personalizadas'
                ]
            ],
            'vip' => [
                'name' => 'Plan VIP',
                'price' => 39.99,
                'features' => [
                    'Todo del plan pro',
                    'Soporte VIP 24/7',
                    'Campañas exclusivas',
                    'API access',
                    'Manager personal',
                    'Reportes personalizados'
                ]
            ]
        ];

        return $features[$plan] ?? [];
    }

    /**
     * Upgrade/Downgrade subscription
     */
    public function changePlan(int $subscriptionId, string $newPlan, string $newOrderId): bool
    {
        $planPrices = [
            'basic' => 9.99,
            'pro' => 19.99,
            'vip' => 39.99
        ];

        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET plan = ?, amount = ?, paypal_order_id = ?, updated_at = NOW()
             WHERE id = ?",
            [$newPlan, $planPrices[$newPlan] ?? 0, $newOrderId, $subscriptionId]
        );
        
        return $result > 0;
    }

    /**
     * Get revenue metrics
     */
    public function getRevenueMetrics(): array
    {
        $metrics = $this->db->exec(
            "SELECT 
                SUM(CASE WHEN status = 'active' THEN amount ELSE 0 END) as mrr,
                SUM(amount) as total_revenue,
                AVG(amount) as average_revenue_per_user,
                COUNT(CASE WHEN status = 'active' THEN 1 END) as paying_customers,
                COUNT(CASE WHEN status = 'cancelled' AND cancelled_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH) THEN 1 END) as monthly_churn
             FROM {$this->table}"
        );

        $result = $metrics[0] ?? [];
        
        // Calculate churn rate
        if ($result['paying_customers'] > 0) {
            $result['churn_rate'] = round(($result['monthly_churn'] / $result['paying_customers']) * 100, 2);
        } else {
            $result['churn_rate'] = 0;
        }

        return $result;
    }
}
