<?php

namespace App\Models;

/**
 * Campaign Model
 * 
 * Handles campaign data operations for the marketplace
 */
class Campaign extends BaseModel
{
    protected string $table = 'campaigns';
    
    protected array $fillable = [
        'company_id', 'title', 'description', 'budget', 'fee_percent', 'requirements',
        'deliverables', 'deadline', 'status', 'max_applications',
        'applications_count', 'image'
    ];
    
    protected array $casts = [
        'budget' => 'float',
        'fee_percent' => 'integer',
        'max_applications' => 'integer',
        'applications_count' => 'integer',
        'requirements' => 'json',
        'deadline' => 'date'
    ];

    /**
     * Get campaigns with company information
     */
    public function getCampaignsWithCompany(array $filters = [], int $limit = 20, int $offset = 0): array
    {
        $sql = "SELECT c.*, co.company_name, co.logo as company_logo 
                FROM {$this->table} c 
                INNER JOIN companies co ON c.company_id = co.id 
                WHERE 1=1";
        
        $params = [];
        
        // Apply filters
        if (isset($filters['status'])) {
            $sql .= " AND c.status = ?";
            $params[] = $filters['status'];
        }
        
        if (isset($filters['min_budget'])) {
            $sql .= " AND c.budget >= ?";
            $params[] = $filters['min_budget'];
        }
        
        if (isset($filters['max_budget'])) {
            $sql .= " AND c.budget <= ?";
            $params[] = $filters['max_budget'];
        }
        
        if (isset($filters['niche'])) {
            $sql .= " AND JSON_CONTAINS(c.target_niches, ?)";
            $params[] = json_encode([$filters['niche']]);
        }
        
        if (isset($filters['country'])) {
            $sql .= " AND JSON_CONTAINS(c.target_countries, ?)";
            $params[] = json_encode([$filters['country']]);
        }
        
        if (isset($filters['min_followers'])) {
            $sql .= " AND c.min_followers <= ?";
            $params[] = $filters['min_followers'];
        }
        
        $sql .= " ORDER BY c.created_at DESC LIMIT {$limit} OFFSET {$offset}";
        
        return $this->query($sql, $params);
    }

    /**
     * Get open campaigns suitable for a user
     */
    public function getOpenCampaignsForUser(int $userId): array
    {
        // Get user's profile info
        $userModel = new User();
        $user = $userModel->find($userId);
        
        if (!$user) {
            return [];
        }
        
        $sql = "SELECT c.*, co.company_name, co.logo as company_logo,
                       (SELECT COUNT(*) FROM campaign_applications ca 
                        WHERE ca.campaign_id = c.id AND ca.user_id = ?) as has_applied
                FROM {$this->table} c 
                INNER JOIN companies co ON c.company_id = co.id 
                WHERE c.status = 'open'
                AND (c.max_applications IS NULL OR c.applications_count < c.max_applications)";
        
        $params = [$userId];
        
        // Filter by follower count if user has Instagram connected
        if ($user['ig_connected'] && $user['followers_count'] > 0) {
            $sql .= " AND c.min_followers <= ?";
            $params[] = $user['followers_count'];
            
            $sql .= " AND (c.max_followers IS NULL OR c.max_followers >= ?)";
            $params[] = $user['followers_count'];
        }
        
        $sql .= " ORDER BY c.budget DESC, c.created_at DESC";
        
        return $this->query($sql, $params);
    }

    /**
     * Get campaigns by company
     */
    public function getCampaignsByCompany(int $companyId, string $status = null): array
    {
        $conditions = ['company_id' => $companyId];
        
        if ($status) {
            $conditions['status'] = $status;
        }
        
        return $this->findAll($conditions, 'created_at DESC');
    }

    /**
     * Create campaign
     */
    public function createCampaign(array $data): array
    {
        // Ensure applications_count starts at 0
        $data['applications_count'] = 0;
        
        return $this->create($data);
    }

    /**
     * Update campaign applications count
     */
    public function updateApplicationsCount(int $campaignId): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET applications_count = (
                SELECT COUNT(*) FROM campaign_applications WHERE campaign_id = ?
            ) WHERE id = ?",
            [$campaignId, $campaignId]
        );
        
        return $result > 0;
    }

    /**
     * Check if campaign can accept more applications
     */
    public function canAcceptApplications(int $campaignId): bool
    {
        $campaign = $this->find($campaignId);
        
        if (!$campaign || $campaign['status'] !== 'open') {
            return false;
        }
        
        if ($campaign['max_applications'] && $campaign['applications_count'] >= $campaign['max_applications']) {
            return false;
        }
        
        return true;
    }

    /**
     * Get campaign statistics
     */
    public function getCampaignStats(int $campaignId): array
    {
        $stats = $this->db->exec(
            "SELECT 
                COUNT(*) as total_applications,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_applications,
                COUNT(CASE WHEN status = 'accepted' THEN 1 END) as accepted_applications,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_applications,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_applications,
                AVG(agreed_fee) as avg_agreed_fee,
                SUM(CASE WHEN status = 'completed' THEN agreed_fee ELSE 0 END) as total_paid
             FROM campaign_applications 
             WHERE campaign_id = ?",
            [$campaignId]
        );
        
        return $stats ? $stats[0] : [];
    }

    /**
     * Close campaign
     */
    public function closeCampaign(int $campaignId): bool
    {
        return $this->update($campaignId, ['status' => 'closed']) !== null;
    }

    /**
     * Complete campaign
     */
    public function completeCampaign(int $campaignId): bool
    {
        return $this->update($campaignId, ['status' => 'completed']) !== null;
    }

    /**
     * Get trending campaigns (most applications)
     */
    public function getTrendingCampaigns(int $limit = 10): array
    {
        return $this->query(
            "SELECT c.*, co.company_name, co.logo as company_logo
             FROM {$this->table} c 
             INNER JOIN companies co ON c.company_id = co.id 
             WHERE c.status = 'open'
             ORDER BY c.applications_count DESC, c.budget DESC
             LIMIT {$limit}"
        );
    }

    /**
     * Get campaigns by budget range
     */
    public function getCampaignsByBudgetRange(float $minBudget, float $maxBudget = null): array
    {
        $sql = "SELECT c.*, co.company_name 
                FROM {$this->table} c 
                INNER JOIN companies co ON c.company_id = co.id 
                WHERE c.status = 'open' AND c.budget >= ?";
        
        $params = [$minBudget];
        
        if ($maxBudget) {
            $sql .= " AND c.budget <= ?";
            $params[] = $maxBudget;
        }
        
        $sql .= " ORDER BY c.budget DESC";
        
        return $this->query($sql, $params);
    }

    /**
     * Search campaigns
     */
    public function searchCampaigns(string $query, array $filters = []): array
    {
        $searchTerm = "%{$query}%";
        
        $sql = "SELECT c.*, co.company_name, co.logo as company_logo
                FROM {$this->table} c 
                INNER JOIN companies co ON c.company_id = co.id 
                WHERE c.status = 'open'
                AND (c.title LIKE ? OR c.description LIKE ? OR co.company_name LIKE ?)";
        
        $params = [$searchTerm, $searchTerm, $searchTerm];
        
        // Apply additional filters
        if (isset($filters['min_budget'])) {
            $sql .= " AND c.budget >= ?";
            $params[] = $filters['min_budget'];
        }
        
        if (isset($filters['niche'])) {
            $sql .= " AND JSON_CONTAINS(c.target_niches, ?)";
            $params[] = json_encode([$filters['niche']]);
        }
        
        $sql .= " ORDER BY c.budget DESC, c.created_at DESC";
        
        return $this->query($sql, $params);
    }
}
