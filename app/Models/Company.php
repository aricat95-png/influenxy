<?php

namespace App\Models;

/**
 * Company Model
 * 
 * Handles company/brand data operations
 */
class Company extends BaseModel
{
    protected string $table = 'companies';
    
    protected array $fillable = [
        'user_id', 'company_name', 'industry', 'website', 'description',
        'company_size', 'phone', 'country', 'logo', 'status'
    ];
    
    protected array $casts = [
        'user_id' => 'integer'
    ];

    /**
     * Find company by user ID
     */
    public function findByUserId(int $userId): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE user_id = ? LIMIT 1",
            [$userId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Find company by name
     */
    public function findByName(string $companyName): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE company_name = ? LIMIT 1",
            [$companyName]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Get company with user information
     */
    public function getCompanyWithUser(int $companyId): ?array
    {
        $result = $this->db->exec(
            "SELECT c.*, u.name as contact_name, u.email as contact_email, u.status as user_status
             FROM {$this->table} c
             INNER JOIN users u ON c.user_id = u.id
             WHERE c.id = ? LIMIT 1",
            [$companyId]
        );
        
        return $result ? $result[0] : null;
    }

    /**
     * Get companies by status
     */
    public function getCompaniesByStatus(string $status, int $limit = 50): array
    {
        return $this->db->exec(
            "SELECT c.*, u.name as contact_name, u.email as contact_email
             FROM {$this->table} c
             INNER JOIN users u ON c.user_id = u.id
             WHERE c.status = ?
             ORDER BY c.created_at DESC
             LIMIT {$limit}",
            [$status]
        );
    }

    /**
     * Get active companies for campaigns
     */
    public function getActiveCompanies(int $limit = 100): array
    {
        return $this->db->exec(
            "SELECT c.id, c.company_name, c.industry, c.website, c.logo, c.description,
                    COUNT(cam.id) as total_campaigns,
                    SUM(CASE WHEN cam.status = 'open' THEN 1 ELSE 0 END) as active_campaigns
             FROM {$this->table} c
             LEFT JOIN campaigns cam ON c.id = cam.company_id
             WHERE c.status = 'active'
             GROUP BY c.id
             ORDER BY total_campaigns DESC, c.created_at DESC
             LIMIT {$limit}"
        );
    }

    /**
     * Search companies by name or industry
     */
    public function search(string $query, int $limit = 50): array
    {
        $searchTerm = "%{$query}%";
        
        return $this->db->exec(
            "SELECT c.*, u.name as contact_name
             FROM {$this->table} c
             INNER JOIN users u ON c.user_id = u.id
             WHERE (c.company_name LIKE ? OR c.industry LIKE ? OR c.description LIKE ?)
             AND c.status = 'active'
             ORDER BY c.company_name
             LIMIT {$limit}",
            [$searchTerm, $searchTerm, $searchTerm]
        );
    }

    /**
     * Update company status
     */
    public function updateStatus(int $companyId, string $status): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET status = ?, updated_at = NOW() WHERE id = ?",
            [$status, $companyId]
        );
        
        return $result > 0;
    }

    /**
     * Get company statistics
     */
    public function getCompanyStats(int $companyId): array
    {
        // Campaign statistics
        $campaignStats = $this->db->exec(
            "SELECT 
                COUNT(*) as total_campaigns,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as active_campaigns,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_campaigns,
                SUM(budget) as total_budget,
                SUM(CASE WHEN status = 'completed' THEN budget ELSE 0 END) as spent_budget
             FROM campaigns WHERE company_id = ?",
            [$companyId]
        );

        // Application statistics
        $applicationStats = $this->db->exec(
            "SELECT 
                COUNT(ca.id) as total_applications,
                SUM(CASE WHEN ca.status = 'accepted' THEN 1 ELSE 0 END) as accepted_applications,
                SUM(CASE WHEN ca.status = 'completed' THEN 1 ELSE 0 END) as completed_applications,
                COUNT(CASE WHEN ca.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as new_applications
             FROM campaigns c
             LEFT JOIN campaign_applications ca ON c.id = ca.campaign_id
             WHERE c.company_id = ?",
            [$companyId]
        );

        $stats = array_merge(
            $campaignStats[0] ?? [],
            $applicationStats[0] ?? []
        );

        // Calculate ROI (simple version)
        $totalBudget = floatval($stats['total_budget'] ?? 0);
        $spentBudget = floatval($stats['spent_budget'] ?? 0);
        $stats['roi'] = $spentBudget > 0 ? round(($totalBudget / $spentBudget - 1) * 100, 1) : 0;

        return $stats;
    }

    /**
     * Get recent applications for company
     */
    public function getRecentApplications(int $companyId, int $limit = 10): array
    {
        return $this->db->exec(
            "SELECT ca.*, c.title as campaign_title,
                    u.name as influencer_name, u.ig_username, u.followers_count
             FROM campaigns c
             INNER JOIN campaign_applications ca ON c.id = ca.campaign_id
             INNER JOIN users u ON ca.user_id = u.id
             WHERE c.company_id = ?
             ORDER BY ca.created_at DESC
             LIMIT {$limit}",
            [$companyId]
        );
    }

    /**
     * Get companies by industry
     */
    public function getCompaniesByIndustry(string $industry, int $limit = 20): array
    {
        return $this->db->exec(
            "SELECT c.*, COUNT(cam.id) as campaign_count
             FROM {$this->table} c
             LEFT JOIN campaigns cam ON c.id = cam.company_id
             WHERE c.industry = ? AND c.status = 'active'
             GROUP BY c.id
             ORDER BY campaign_count DESC, c.created_at DESC
             LIMIT {$limit}",
            [$industry]
        );
    }

    /**
     * Get top companies by campaign activity
     */
    public function getTopCompanies(int $limit = 10): array
    {
        return $this->db->exec(
            "SELECT c.id, c.company_name, c.industry, c.logo,
                    COUNT(cam.id) as total_campaigns,
                    SUM(cam.budget) as total_budget,
                    AVG(
                        CASE WHEN cam.status = 'completed' 
                        THEN (SELECT COUNT(*) FROM campaign_applications WHERE campaign_id = cam.id AND status = 'completed')
                        ELSE 0 END
                    ) as avg_completions
             FROM {$this->table} c
             LEFT JOIN campaigns cam ON c.id = cam.company_id
             WHERE c.status = 'active'
             AND cam.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
             GROUP BY c.id
             HAVING total_campaigns > 0
             ORDER BY total_campaigns DESC, total_budget DESC
             LIMIT {$limit}"
        );
    }

    /**
     * Update company logo
     */
    public function updateLogo(int $companyId, string $logoPath): bool
    {
        $result = $this->db->exec(
            "UPDATE {$this->table} SET logo = ?, updated_at = NOW() WHERE id = ?",
            [$logoPath, $companyId]
        );
        
        return $result > 0;
    }

    /**
     * Check if company name is available
     */
    public function isCompanyNameAvailable(string $companyName, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) as count FROM {$this->table} WHERE company_name = ?";
        $params = [$companyName];
        
        if ($excludeId) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
        
        $result = $this->db->exec($sql, $params);
        return (int) $result[0]['count'] === 0;
    }

    /**
     * Get companies pending approval
     */
    public function getPendingApprovals(int $limit = 50): array
    {
        return $this->db->exec(
            "SELECT c.*, u.name as contact_name, u.email as contact_email, u.created_at as registration_date
             FROM {$this->table} c
             INNER JOIN users u ON c.user_id = u.id
             WHERE c.status = 'pending'
             ORDER BY c.created_at ASC
             LIMIT {$limit}"
        );
    }

    /**
     * Approve company
     */
    public function approve(int $companyId): bool
    {
        $this->db->begin();
        
        try {
            // Update company status
            $this->db->exec(
                "UPDATE {$this->table} SET status = 'active', updated_at = NOW() WHERE id = ?",
                [$companyId]
            );
            
            // Update user status
            $this->db->exec(
                "UPDATE users SET status = 'active' WHERE id = (SELECT user_id FROM {$this->table} WHERE id = ?)",
                [$companyId]
            );
            
            $this->db->commit();
            return true;
            
        } catch (\Exception $e) {
            $this->db->rollback();
            return false;
        }
    }

    /**
     * Reject company
     */
    public function reject(int $companyId, string $reason = ''): bool
    {
        $this->db->begin();
        
        try {
            // Update company status
            $this->db->exec(
                "UPDATE {$this->table} SET status = 'rejected', updated_at = NOW() WHERE id = ?",
                [$companyId]
            );
            
            // Update user status
            $this->db->exec(
                "UPDATE users SET status = 'rejected' WHERE id = (SELECT user_id FROM {$this->table} WHERE id = ?)",
                [$companyId]
            );
            
            // TODO: Send rejection email with reason
            
            $this->db->commit();
            return true;
            
        } catch (\Exception $e) {
            $this->db->rollback();
            return false;
        }
    }
}
