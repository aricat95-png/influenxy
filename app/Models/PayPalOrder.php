<?php

namespace App\Models;

/**
 * PayPal Order Model
 * 
 * Handles PayPal order tracking and payments
 */
class PayPalOrder extends BaseModel
{
    protected string $table = 'paypal_orders';
    
    protected array $fillable = [
        'user_id', 'order_id', 'plan', 'type', 'amount', 'status',
        'capture_id', 'refund_id', 'completed_at', 'refunded_at'
    ];
    
    protected array $casts = [
        'user_id' => 'integer',
        'amount' => 'float',
        'completed_at' => 'datetime',
        'refunded_at' => 'datetime'
    ];

    /**
     * Find order by PayPal order ID
     */
    public function findByOrderId(string $orderId): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE order_id = ? LIMIT 1",
            [$orderId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Find order by capture ID
     */
    public function findByCaptureId(string $captureId): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE capture_id = ? LIMIT 1",
            [$captureId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Create new PayPal order
     */
    public function createOrder(array $data): array
    {
        $orderData = [
            'user_id' => $data['user_id'],
            'order_id' => $data['order_id'],
            'plan' => $data['plan'] ?? null,
            'type' => $data['type'] ?? 'subscription',
            'amount' => $data['amount'],
            'status' => 'created'
        ];
        
        return $this->create($orderData);
    }

    /**
     * Mark order as completed
     */
    public function markCompleted(string $orderId, string $captureId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'completed', capture_id = ?, completed_at = NOW(), updated_at = NOW()
             WHERE order_id = ?",
            [$captureId, $orderId]
        );
        
        return $result > 0;
    }

    /**
     * Mark order as cancelled
     */
    public function markCancelled(string $orderId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'cancelled', updated_at = NOW()
             WHERE order_id = ?",
            [$orderId]
        );
        
        return $result > 0;
    }

    /**
     * Mark order as refunded
     */
    public function markRefunded(string $orderId, string $refundId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'refunded', refund_id = ?, refunded_at = NOW(), updated_at = NOW()
             WHERE order_id = ?",
            [$refundId, $orderId]
        );
        
        return $result > 0;
    }

    /**
     * Get orders by user
     */
    public function getOrdersByUser(int $userId, int $limit = 50): array
    {
        return $this->db->exec(
            "SELECT * FROM {$this->table} 
             WHERE user_id = ? 
             ORDER BY created_at DESC 
             LIMIT {$limit}",
            [$userId]
        );
    }

    /**
     * Get orders by status
     */
    public function getOrdersByStatus(string $status, int $limit = 100): array
    {
        return $this->db->exec(
            "SELECT po.*, u.name as user_name, u.email as user_email
             FROM {$this->table} po
             INNER JOIN users u ON po.user_id = u.id
             WHERE po.status = ?
             ORDER BY po.created_at DESC
             LIMIT {$limit}",
            [$status]
        );
    }

    /**
     * Get subscription orders
     */
    public function getSubscriptionOrders(int $userId): array
    {
        return $this->db->exec(
            "SELECT * FROM {$this->table} 
             WHERE user_id = ? AND type = 'subscription'
             ORDER BY created_at DESC",
            [$userId]
        );
    }

    /**
     * Get campaign payment orders
     */
    public function getCampaignPaymentOrders(int $userId): array
    {
        return $this->db->exec(
            "SELECT * FROM {$this->table} 
             WHERE user_id = ? AND type = 'campaign_payment'
             ORDER BY created_at DESC",
            [$userId]
        );
    }

    /**
     * Get order statistics
     */
    public function getOrderStats(): array
    {
        $stats = $this->db->exec(
            "SELECT 
                COUNT(*) as total_orders,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_orders,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_orders,
                COUNT(CASE WHEN status = 'refunded' THEN 1 END) as refunded_orders,
                SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as total_revenue,
                SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0 END) as total_refunded,
                COUNT(CASE WHEN type = 'subscription' AND status = 'completed' THEN 1 END) as subscription_orders,
                COUNT(CASE WHEN type = 'campaign_payment' AND status = 'completed' THEN 1 END) as campaign_payment_orders
             FROM {$this->table}"
        );

        return $stats[0] ?? [];
    }

    /**
     * Get monthly revenue
     */
    public function getMonthlyRevenue(int $months = 12): array
    {
        return $this->db->exec(
            "SELECT 
                DATE_FORMAT(completed_at, '%Y-%m') as month,
                COUNT(*) as order_count,
                SUM(amount) as revenue,
                COUNT(CASE WHEN type = 'subscription' THEN 1 END) as subscription_count,
                COUNT(CASE WHEN type = 'campaign_payment' THEN 1 END) as campaign_payment_count
             FROM {$this->table}
             WHERE status = 'completed' 
             AND completed_at >= DATE_SUB(NOW(), INTERVAL {$months} MONTH)
             GROUP BY DATE_FORMAT(completed_at, '%Y-%m')
             ORDER BY month DESC"
        );
    }

    /**
     * Get pending orders older than specified minutes
     */
    public function getPendingOrdersOlderThan(int $minutes = 30): array
    {
        return $this->db->exec(
            "SELECT * FROM {$this->table} 
             WHERE status = 'created' 
             AND created_at < DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)
             ORDER BY created_at ASC"
        );
    }

    /**
     * Clean up old pending orders
     */
    public function cleanupOldPendingOrders(int $hours = 24): int
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'cancelled', updated_at = NOW()
             WHERE status = 'created' 
             AND created_at < DATE_SUB(NOW(), INTERVAL {$hours} HOUR)"
        );
        
        return $result;
    }

    /**
     * Get orders for a specific plan
     */
    public function getOrdersByPlan(string $plan, int $limit = 100): array
    {
        return $this->db->exec(
            "SELECT po.*, u.name as user_name, u.email as user_email
             FROM {$this->table} po
             INNER JOIN users u ON po.user_id = u.id
             WHERE po.plan = ? AND po.type = 'subscription'
             ORDER BY po.created_at DESC
             LIMIT {$limit}",
            [$plan]
        );
    }

    /**
     * Check if user has completed order for plan
     */
    public function hasCompletedOrderForPlan(int $userId, string $plan): bool
    {
        $result = $this->db->exec(
            "SELECT COUNT(*) as count FROM {$this->table} 
             WHERE user_id = ? AND plan = ? AND status = 'completed'",
            [$userId, $plan]
        );
        
        return (int) $result[0]['count'] > 0;
    }

    /**
     * Get latest completed order for user
     */
    public function getLatestCompletedOrder(int $userId): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} 
             WHERE user_id = ? AND status = 'completed'
             ORDER BY completed_at DESC 
             LIMIT 1",
            [$userId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Update order amount
     */
    public function updateAmount(int $orderId, float $amount): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET amount = ?, updated_at = NOW() 
             WHERE id = ?",
            [$amount, $orderId]
        );
        
        return $result > 0;
    }
}
