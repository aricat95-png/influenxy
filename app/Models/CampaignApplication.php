<?php

namespace App\Models;

/**
 * Campaign Application Model
 * 
 * Handles influencer applications to campaigns
 */
class CampaignApplication extends BaseModel
{
    protected string $table = 'campaign_applications';
    
    protected array $fillable = [
        'campaign_id', 'user_id', 'agreed_fee', 'status', 'application_message',
        'rejection_reason', 'completion_proof', 'completion_date', 'payment_status',
        'paid_at', 'reviewed_at', 'notes'
    ];
    
    protected array $casts = [
        'campaign_id' => 'integer',
        'user_id' => 'integer',
        'agreed_fee' => 'float',
        'completion_date' => 'datetime',
        'paid_at' => 'datetime',
        'applied_at' => 'datetime',
        'reviewed_at' => 'datetime'
    ];

    /**
     * Find application by campaign and user
     */
    public function findByUserAndCampaign(int $userId, int $campaignId): ?array
    {
        return $this->findWhere([
            'user_id' => $userId,
            'campaign_id' => $campaignId
        ]);
    }

    /**
     * Get user's applications with campaign details
     */
    public function getUserApplicationsWithCampaigns(int $userId): array
    {
        $sql = "SELECT 
                    ca.*,
                    c.title as campaign_title,
                    c.description as campaign_description,
                    c.budget as campaign_budget,
                    c.deadline as campaign_deadline,
                    c.status as campaign_status,
                    co.company_name,
                    co.logo as company_logo
                FROM {$this->table} ca
                INNER JOIN campaigns c ON ca.campaign_id = c.id
                INNER JOIN companies co ON c.company_id = co.id
                WHERE ca.user_id = ?
                ORDER BY ca.applied_at DESC";
        
        return $this->db->exec($sql, [$userId]);
    }

    /**
     * Get campaign applications for company
     */
    public function getCampaignApplications(int $campaignId): array
    {
        $sql = "SELECT 
                    ca.*,
                    u.name as influencer_name,
                    u.email as influencer_email,
                    u.ig_username,
                    u.followers_count,
                    u.avatar as influencer_avatar
                FROM {$this->table} ca
                INNER JOIN users u ON ca.user_id = u.id
                WHERE ca.campaign_id = ?
                ORDER BY ca.applied_at DESC";
        
        return $this->db->exec($sql, [$campaignId]);
    }

    /**
     * Apply to campaign
     */
    public function applyToCampaign(int $userId, int $campaignId, float $agreedFee, string $message): array
    {
        // Check if already applied
        $existing = $this->findByUserAndCampaign($userId, $campaignId);
        if ($existing) {
            throw new \Exception('Ya has aplicado a esta campaña');
        }

        return $this->create([
            'campaign_id' => $campaignId,
            'user_id' => $userId,
            'agreed_fee' => $agreedFee,
            'status' => 'pending',
            'application_message' => $message,
            'applied_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Accept application
     */
    public function acceptApplication(int $applicationId, ?string $notes = null): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'accepted', reviewed_at = NOW(), notes = ?
             WHERE id = ?",
            [$notes, $applicationId]
        );
        
        return $result > 0;
    }

    /**
     * Reject application
     */
    public function rejectApplication(int $applicationId, string $reason): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'rejected', rejection_reason = ?, reviewed_at = NOW()
             WHERE id = ?",
            [$reason, $applicationId]
        );
        
        return $result > 0;
    }

    /**
     * Mark application as completed
     */
    public function markCompleted(int $applicationId, string $completionProof): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET status = 'completed', completion_proof = ?, completion_date = NOW()
             WHERE id = ? AND status = 'accepted'",
            [$completionProof, $applicationId]
        );
        
        return $result > 0;
    }

    /**
     * Mark payment as completed
     */
    public function markPaymentCompleted(int $applicationId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} 
             SET payment_status = 'paid', paid_at = NOW()
             WHERE id = ? AND status = 'completed'",
            [$applicationId]
        );
        
        return $result > 0;
    }

    /**
     * Get earnings statistics for user
     */
    public function getUserEarnings(int $userId): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_applications,
                    SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted_count,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count,
                    SUM(CASE WHEN status = 'completed' THEN agreed_fee ELSE 0 END) as total_earned,
                    SUM(CASE WHEN status = 'completed' AND payment_status = 'paid' THEN agreed_fee ELSE 0 END) as total_paid,
                    AVG(CASE WHEN status IN ('accepted', 'completed') THEN agreed_fee END) as avg_fee
                FROM {$this->table}
                WHERE user_id = ?";
        
        $result = $this->db->exec($sql, [$userId]);
        
        return $result ? $result[0] : [
            'total_applications' => 0,
            'accepted_count' => 0,
            'completed_count' => 0,
            'total_earned' => 0,
            'total_paid' => 0,
            'avg_fee' => 0
        ];
    }

    /**
     * Get pending payments
     */
    public function getPendingPayments(int $companyId = null): array
    {
        $sql = "SELECT 
                    ca.*,
                    c.title as campaign_title,
                    c.fee_percent,
                    c.budget as campaign_budget,
                    u.name as influencer_name,
                    u.paypal_email,
                    co.company_name
                FROM {$this->table} ca
                INNER JOIN campaigns c ON ca.campaign_id = c.id
                INNER JOIN companies co ON c.company_id = co.id
                INNER JOIN users u ON ca.user_id = u.id
                WHERE ca.status = 'completed' 
                AND ca.payment_status = 'pending'";
        
        $params = [];
        if ($companyId) {
            $sql .= " AND co.id = ?";
            $params[] = $companyId;
        }
        
        $sql .= " ORDER BY ca.completion_date ASC";
        
        return $this->db->exec($sql, $params);
    }

    /**
     * Calculate success rate for user
     */
    public function getUserSuccessRate(int $userId): float
    {
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status IN ('accepted', 'completed') THEN 1 ELSE 0 END) as successful
                FROM {$this->table}
                WHERE user_id = ?";
        
        $result = $this->db->exec($sql, [$userId]);
        
        if (empty($result) || $result[0]['total'] == 0) {
            return 0.0;
        }
        
        return ($result[0]['successful'] / $result[0]['total']) * 100;
    }


}
