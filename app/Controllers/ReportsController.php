<?php

namespace App\Controllers;

use App\Models\User;
use App\Models\CommentJob;
use App\Models\CampaignApplication;
use App\Models\ActivityLog;

/**
 * Reports Controller
 * 
 * Handles analytics and reporting functionality
 */
class ReportsController extends BaseController
{
    private User $userModel;
    private CommentJob $commentJobModel;
    private CampaignApplication $campaignApplicationModel;
    private ActivityLog $activityLogModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
        $this->commentJobModel = new CommentJob();
        $this->campaignApplicationModel = new CampaignApplication();
        $this->activityLogModel = new ActivityLog();
    }

    /**
     * Main reports dashboard
     * GET /reports
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            // Get user stats for last 30 days
            $commentStats = $this->commentJobModel->getUserStats($user['id'], 30);
            $campaignStats = $this->campaignApplicationModel->getUserEarnings($user['id']);
            $successRate = $this->activityLogModel->getUserSuccessRate($user['id'], 30);

            // Get additional detailed stats
            $weekCommentStats = $this->commentJobModel->getUserStats($user['id'], 7);
            $monthCampaignStats = $this->getCampaignStatsThisMonth($user['id']);
            
            // Enhanced comment stats with weekly data
            $commentStats['week_jobs'] = $weekCommentStats['total_jobs'] ?? 0;
            $commentStats['week_success_rate'] = $weekCommentStats['success_rate'] ?? 0;
            
            // Enhanced campaign stats
            $campaignStats['month_earnings'] = $monthCampaignStats['month_earnings'] ?? 0;
            $campaignStats['applications_count'] = $campaignStats['total_applications'] ?? 0;

            // Get weekly stats for chart (last 4 weeks)
            $weeklyStats = $this->getWeeklyStats($user['id']);

            // Get recent activity
            $recentActivity = $this->activityLogModel->getUserActivity($user['id'], 20);

            // Get monthly breakdown
            $monthlyBreakdown = $this->getMonthlyBreakdown($user['id']);

            echo $this->render('reports/index.twig', [
                'title' => 'Analytics & Reports - ' . $_ENV['APP_NAME'],
                'comment_stats' => $commentStats,
                'campaign_stats' => $campaignStats,
                'success_rate' => $successRate,
                'weekly_stats' => $weeklyStats,
                'recent_activity' => $recentActivity,
                'monthly_breakdown' => $monthlyBreakdown
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error loading reports: ' . $e->getMessage());
            $this->setError('Error loading reports. Please try again.');
            $this->redirect('/dashboard');
        }
    }

    /**
     * Get weekly statistics for charts
     */
    private function getWeeklyStats(int $userId): array
    {
        $weeks = [];
        for ($i = 3; $i >= 0; $i--) {
            $startDate = date('Y-m-d', strtotime("-{$i} weeks"));
            $endDate = date('Y-m-d', strtotime("-{$i} weeks + 6 days"));
            
            // Get comment stats for this week
            $sql = "SELECT 
                        COUNT(*) as total_comments,
                        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as successful_comments
                    FROM comment_jobs 
                    WHERE commenter_user_id = ? 
                    AND DATE(created_at) BETWEEN ? AND ?";
            
            $result = $this->commentJobModel->query($sql, [$userId, $startDate, $endDate]);
            
            $weeks[] = [
                'week' => 'Week ' . (4 - $i),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'total_comments' => $result[0]['total_comments'] ?? 0,
                'successful_comments' => $result[0]['successful_comments'] ?? 0,
                'success_rate' => $result[0]['total_comments'] > 0 
                    ? round(($result[0]['successful_comments'] / $result[0]['total_comments']) * 100, 1)
                    : 0
            ];
        }

        return $weeks;
    }

    /**
     * Get monthly breakdown of earnings and activity
     */
    private function getMonthlyBreakdown(int $userId): array
    {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = date('Y-m-01', strtotime("-{$i} months"));
            $monthName = date('M Y', strtotime($date));
            
            // Get campaign earnings for this month
            $sql = "SELECT 
                        COUNT(*) as applications,
                        SUM(CASE WHEN status = 'completed' THEN agreed_fee ELSE 0 END) as earnings
                    FROM campaign_applications 
                    WHERE user_id = ? 
                    AND DATE_FORMAT(applied_at, '%Y-%m') = ?";
            
            $result = $this->campaignApplicationModel->query($sql, [$userId, date('Y-m', strtotime($date))]);
            
            $months[] = [
                'month' => $monthName,
                'applications' => $result[0]['applications'] ?? 0,
                'earnings' => floatval($result[0]['earnings'] ?? 0)
            ];
        }

        return $months;
    }

    /**
     * Get campaign statistics for this month
     */
    private function getCampaignStatsThisMonth(int $userId): array
    {
        $db = \Base::instance()->get('DB');
        $sql = "SELECT 
                    SUM(CASE WHEN status = 'completed' THEN agreed_fee ELSE 0 END) as month_earnings
                FROM campaign_applications 
                WHERE user_id = ? 
                AND applied_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        
        $result = $db->exec($sql, [$userId]);
        
        return [
            'month_earnings' => $result[0]['month_earnings'] ?? 0
        ];
    }

    /**
     * Export data (future functionality)
     * GET /reports/export
     */
    public function export(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        // For now, just redirect back
        $this->setSuccess('Export functionality coming soon!');
        $this->redirect('/reports');
    }
}
