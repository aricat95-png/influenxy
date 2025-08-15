<?php

namespace App\Controllers;

/**
 * Dashboard Controller - COMPLETAMENTE REHECHO
 * Lógica simple basada en BD real
 */
class DashboardController extends BaseController
{
    /**
     * Dashboard principal
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            // 1. OBTENER DATOS DEL USUARIO (directo de BD)
            $db = $f3->get('DB');
            $userData = $db->exec(
                "SELECT * FROM users WHERE id = ?",
                [$user['id']]
            )[0];
            
            // 2. VERIFICAR CONEXIÓN INSTAGRAM (super simple)
            $igConnected = !empty($userData['ig_username']);
            
            // 3. OBTENER POSTS DE INSTAGRAM
            $recentPosts = [];
            if ($igConnected) {
                $recentPosts = $db->exec(
                    "SELECT * FROM ig_posts WHERE author_user_id = ? ORDER BY posted_at DESC LIMIT 3",
                    [$user['id']]
                );
            }
            
            // 4. CALCULAR EARNINGS DE CAMPAÑAS
            $earningsData = $db->exec(
                "SELECT 
                    COUNT(*) as total_applications,
                    COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_applications,
                    COALESCE(SUM(CASE WHEN status = 'completed' THEN agreed_fee ELSE 0 END), 0) as total_earned,
                    COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN agreed_fee ELSE 0 END), 0) as total_paid
                FROM campaign_applications 
                WHERE user_id = ?",
                [$user['id']]
            )[0] ?? [
                'total_applications' => 0,
                'completed_applications' => 0, 
                'total_earned' => '0.00',
                'total_paid' => '0.00'
            ];
            
            // 5. STATS DE COMENTARIOS
            $commentStats = $db->exec(
                "SELECT 
                    COUNT(*) as total_comments,
                    COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_comments,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_comments,
                    COUNT(CASE WHEN DATE(created_at) = CURDATE() THEN 1 END) as today_comments
                FROM comment_jobs 
                WHERE commenter_user_id = ?",
                [$user['id']]
            )[0] ?? [
                'total_comments' => 0,
                'completed_comments' => 0,
                'failed_comments' => 0,
                'today_comments' => 0
            ];
            
            // 6. CALCULAR SUCCESS RATE
            $successRate = $commentStats['total_comments'] > 0 
                ? round(($commentStats['completed_comments'] / $commentStats['total_comments']) * 100, 1)
                : 0;
            
            // 7. CAMPAÑAS DISPONIBLES
            $availableCampaigns = $db->exec(
                "SELECT COUNT(*) as count FROM campaigns WHERE status = 'open'",
                []
            )[0]['count'] ?? 0;
            
            // 8. ACTIVIDAD RECIENTE
            $recentActivity = $db->exec(
                "SELECT * FROM activity_logs 
                WHERE user_id = ? 
                ORDER BY created_at DESC 
                LIMIT 5",
                [$user['id']]
            );
            
            // 9. COMENTARIOS RECIENTES
            $recentComments = $db->exec(
                "SELECT cj.*, ip.shortcode 
                FROM comment_jobs cj 
                LEFT JOIN ig_posts ip ON ip.id = cj.post_id 
                WHERE cj.commenter_user_id = ? 
                ORDER BY cj.created_at DESC 
                LIMIT 5",
                [$user['id']]
            );
            
            // 10. RENDERIZAR VISTA
            echo $this->render('dashboard/index.twig', [
                'title' => 'Dashboard - ' . $_ENV['APP_NAME'],
                'user' => $userData,
                'current_user' => $userData,
                'ig_connected' => $igConnected,
                'recent_posts' => $recentPosts,
                'earnings' => $earningsData,
                'comment_stats' => array_merge($commentStats, ['success_rate' => $successRate]),
                'available_campaigns' => $availableCampaigns,
                'recent_activity' => $recentActivity,
                'recent_comments' => $recentComments,
                'subscription' => ['status' => $userData['subscription_status']],
                'has_active_subscription' => ($userData['subscription_status'] === 'active')
            ]);
            
        } catch (\Exception $e) {
            error_log("Dashboard error: " . $e->getMessage());
            
            // Vista de error simple
            echo $this->render('dashboard/index.twig', [
                'title' => 'Dashboard - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'current_user' => $user,
                'ig_connected' => false,
                'recent_posts' => [],
                'earnings' => ['total_earned' => '0.00'],
                'comment_stats' => ['total_comments' => 0, 'success_rate' => 0],
                'available_campaigns' => 0,
                'recent_activity' => [],
                'recent_comments' => [],
                'subscription' => ['status' => 'inactive'],
                'has_active_subscription' => false
            ]);
        }
    }
}
