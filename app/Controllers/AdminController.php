<?php

namespace App\Controllers;

use App\Models\User;
use App\Models\Campaign;
use App\Models\ActivityLog;

/**
 * Admin Controller
 * 
 * Handles administrative functionality for admin users
 */
class AdminController extends BaseController
{
    private User $userModel;
    private Campaign $campaignModel;
    private ActivityLog $activityLogModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
        $this->campaignModel = new Campaign();
        $this->activityLogModel = new ActivityLog();
    }

    /**
     * Admin dashboard
     * GET /admin
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();

        // Check if user is admin
        if ($user['role'] !== 'admin') {
            $this->setError('Access denied. Admin privileges required.');
            $this->redirect('/dashboard');
        }

        try {
            // Get system stats
            $totalUsers = $this->userModel->count();
            $totalCampaigns = $this->campaignModel->count();
            $activeUsers = $this->userModel->count(['status' => 'active']);
            
            // Get recent activity
            $recentActivity = $this->activityLogModel->findAll([], 'created_at DESC', 10);

            // Get user registrations by day (last 7 days)
            $registrationStats = $this->getUserRegistrationStats();

            echo $this->render('admin/index.twig', [
                'title' => 'Admin Dashboard - ' . $_ENV['APP_NAME'],
                'total_users' => $totalUsers,
                'total_campaigns' => $totalCampaigns,
                'active_users' => $activeUsers,
                'recent_activity' => $recentActivity,
                'registration_stats' => $registrationStats
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error loading admin dashboard: ' . $e->getMessage());
            $this->setError('Error loading admin dashboard. Please try again.');
            $this->redirect('/dashboard');
        }
    }

    /**
     * User management
     * GET /admin/users
     */
    public function users(\Base $f3): void
    {
        $user = $this->requireAuth();

        // Check if user is admin
        if ($user['role'] !== 'admin') {
            $this->setError('Access denied. Admin privileges required.');
            $this->redirect('/dashboard');
        }

        try {
            // Get all users with pagination
            $page = max(1, intval($f3->get('GET.page') ?? 1));
            $limit = 20;
            $offset = ($page - 1) * $limit;

            $users = $this->userModel->findAll([], 'created_at DESC', $limit, $offset);
            $totalUsers = $this->userModel->count();

            echo $this->render('admin/users.twig', [
                'title' => 'User Management - ' . $_ENV['APP_NAME'],
                'users' => $users,
                'total_users' => $totalUsers,
                'current_page' => $page,
                'total_pages' => ceil($totalUsers / $limit)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error loading admin users: ' . $e->getMessage());
            $this->setError('Error loading users. Please try again.');
            $this->redirect('/admin');
        }
    }

    /**
     * System settings
     * GET /admin/settings
     */
    public function settings(\Base $f3): void
    {
        $user = $this->requireAuth();

        // Check if user is admin
        if ($user['role'] !== 'admin') {
            $this->setError('Access denied. Admin privileges required.');
            $this->redirect('/dashboard');
        }

        echo $this->render('admin/settings.twig', [
            'title' => 'System Settings - ' . $_ENV['APP_NAME']
        ]);
    }

    /**
     * Get user registration statistics for the last 7 days
     */
    private function getUserRegistrationStats(): array
    {
        $stats = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $count = $this->userModel->count([
                'DATE(created_at)' => $date
            ]);
            
            $stats[] = [
                'date' => $date,
                'count' => $count,
                'day' => date('D', strtotime($date))
            ];
        }

        return $stats;
    }
}
