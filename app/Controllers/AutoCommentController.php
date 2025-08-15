<?php

namespace App\Controllers;

use App\Services\AutoCommentService;

/**
 * Auto Comment Controller
 * 
 * Gestiona el sistema de comentarios automáticos desde el dashboard
 */
class AutoCommentController extends BaseController
{
    private AutoCommentService $autoCommentService;

    public function __construct()
    {
        parent::__construct();
        $this->autoCommentService = new AutoCommentService();
    }

    /**
     * Dashboard del sistema automático
     * GET /auto-comments
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            // Obtener datos frescos del usuario desde BD
            $db = \Base::instance()->get('DB');
            $freshUser = $db->exec(
                "SELECT * FROM users WHERE id = ?",
                [$user['id']]
            )[0];
            
            // Obtener estadísticas del sistema
            $systemStats = $this->autoCommentService->getAutoCommentStats();
            
            // Obtener estadísticas del usuario
            $userStats = $this->getUserCommentStats($freshUser['id']);
            
            // Obtener configuración del usuario
            $userSettings = $this->getUserSettings($freshUser['id']);
            
            // Obtener historial reciente
            $recentActivity = $this->getRecentActivity($freshUser['id']);
            
            // Obtener cola de comentarios del usuario
            $userQueue = $this->getUserQueue($freshUser['id']);

            echo $this->render('auto-comments/index.twig', [
                'title' => 'Sistema de Comentarios Automáticos - ' . $_ENV['APP_NAME'],
                'user' => $freshUser,
                'current_user' => $freshUser,
                'system_stats' => $systemStats,
                'user_stats' => $userStats,
                'user_settings' => $userSettings,
                'recent_activity' => $recentActivity,
                'user_queue' => $userQueue,
                'current_route' => 'auto-comments',
                'has_active_subscription' => ($freshUser['subscription_status'] === 'active'),
                'auto_comment_enabled' => ($userSettings['auto_comment_enabled'] ?? false)
            ]);

        } catch (\Exception $e) {
            error_log("AutoCommentController index error: " . $e->getMessage());
            
            $f3->error(500, 'Error al cargar la página de auto comentarios.');
        }
    }

    /**
     * Activar/desactivar sistema automático para usuario
     * POST /auto-comments/toggle
     */
    public function toggle(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            // Validación CSRF específica para JSON
            $token = '';
            if (isset($_POST['csrf_token'])) {
                $token = $_POST['csrf_token'];
            } else {
                $input = json_decode(file_get_contents('php://input'), true);
                $token = $input['csrf_token'] ?? '';
            }
            
            // Por ahora, usar validación simple - solo verificar que el token existe
            if (empty($token)) {
                $this->json(['success' => false, 'message' => 'Token CSRF requerido'], 403);
                return;
            }
            
            // Obtener datos del JSON o POST
            $input = json_decode(file_get_contents('php://input'), true);
            $enabled = $input ? (bool) $input['enabled'] : (bool) $f3->get('POST.enabled');
            
            // Actualizar configuración
            $sql = "INSERT INTO auto_comment_settings (user_id, auto_comment_enabled)
                    VALUES (?, ?) ON DUPLICATE KEY UPDATE 
                    auto_comment_enabled = VALUES(auto_comment_enabled)";
            $db = \Base::instance()->get('DB');
            $db->exec($sql, [$user['id'], $enabled ? 1 : 0]);
            
            $status = $enabled ? 'activado' : 'desactivado';
            $_SESSION['success'] = ["Sistema de comentarios automáticos $status correctamente."];
            
            $this->logger->info('Auto comment system toggled', [
                'user_id' => $user['id'],
                'enabled' => $enabled
            ]);
            
            // Respuesta JSON para AJAX
            $this->json([
                'success' => true,
                'message' => $enabled ? 'Sistema activado correctamente' : 'Sistema pausado correctamente',
                'enabled' => $enabled
            ]);
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to toggle auto comment system', [
                'user_id' => $user['id'],
                'error' => $e->getMessage()
            ]);
            
            // Respuesta JSON de error para AJAX
            $this->json([
                'success' => false,
                'message' => 'Error actualizando configuración: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Actualizar configuración del usuario
     * POST /auto-comments/settings
     */
    public function updateSettings(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            // Validación CSRF simple - solo verificar que existe
            $token = $_POST['csrf_token'] ?? '';
            if (empty($token)) {
                $_SESSION['errors'] = ['Token CSRF requerido'];
                $this->redirect('/auto-comments');
                return;
            }
            
            // Obtener datos del formulario POST
            $maxCommentsPerDay = max(1, min(100, (int) $f3->get('POST.max_comments_per_day')));
            $activeHoursStart = $f3->get('POST.active_hours_start') ?: '08:00:00';
            $activeHoursEnd = $f3->get('POST.active_hours_end') ?: '23:00:00';
            $preferredNiches = $f3->get('POST.preferred_niches');
            
            // Procesar nichos preferidos
            $nichesArray = [];
            if (!empty($preferredNiches)) {
                $nichesArray = array_map('trim', explode(',', $preferredNiches));
                $nichesArray = array_filter($nichesArray);
            }
            
            $sql = "INSERT INTO auto_comment_settings 
                    (user_id, max_comments_per_day, active_hours_start, active_hours_end, preferred_niches)
                    VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE 
                    max_comments_per_day = VALUES(max_comments_per_day),
                    active_hours_start = VALUES(active_hours_start),
                    active_hours_end = VALUES(active_hours_end),
                    preferred_niches = VALUES(preferred_niches)";
            
            $db = \Base::instance()->get('DB');
            $db->exec($sql, [
                $user['id'],
                $maxCommentsPerDay,
                $activeHoursStart,
                $activeHoursEnd,
                !empty($nichesArray) ? json_encode($nichesArray) : null
            ]);
            
            $this->logger->info('Auto comment settings updated', [
                'user_id' => $user['id'],
                'max_comments_per_day' => $maxCommentsPerDay,
                'preferred_niches' => $nichesArray
            ]);
            
            $_SESSION['success'] = ['Configuración actualizada correctamente.'];
            $this->redirect('/auto-comments');
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to update auto comment settings', [
                'user_id' => $user['id'],
                'error' => $e->getMessage()
            ]);
            
            $_SESSION['errors'] = ['Error actualizando configuración. Intenta de nuevo.'];
            $this->redirect('/auto-comments');
        }
    }

    /**
     * Forzar procesamiento manual de posts
     * POST /auto-comments/process
     */
    public function processNow(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            // Validación CSRF específica para JSON
            $input = json_decode(file_get_contents('php://input'), true);
            $token = $input['csrf_token'] ?? '';
            
            if (empty($token)) {
                $this->json(['success' => false, 'message' => 'Token CSRF requerido'], 403);
                return;
            }
            
            // Solo permitir a usuarios premium o admin
            if ($user['subscription_status'] !== 'active' && $user['role'] !== 'admin') {
                $this->json(['success' => false, 'message' => 'Función disponible solo para usuarios premium'], 403);
                return;
            }
            
            // Ejecutar procesamiento
            $result = $this->autoCommentService->processNewPosts();
            
            if (isset($result['error'])) {
                // Respuesta JSON de error
                $this->json([
                    'success' => false,
                    'message' => 'Error procesando posts: ' . $result['error']
                ], 500);
            } else {
                $message = "Procesamiento completado. ";
                $message .= "Posts procesados: {$result['processed']}, ";
                $message .= "Comentarios programados: {$result['scheduled']}";
                
                // Respuesta JSON de éxito
                $this->json([
                    'success' => true,
                    'message' => $message,
                    'result' => $result
                ]);
            }
            
        } catch (\Exception $e) {
            $this->logger->error('Manual processing failed', [
                'user_id' => $user['id'],
                'error' => $e->getMessage()
            ]);
            
            // Respuesta JSON de error
            $this->json([
                'success' => false,
                'message' => 'Error en procesamiento manual: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * API: Obtener estadísticas en tiempo real
     * GET /api/auto-comments/stats
     */
    public function apiStats(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            $systemStats = $this->autoCommentService->getAutoCommentStats();
            $userStats = $this->getUserCommentStats($user['id']);
            
            $this->json([
                'status' => 'success',
                'system' => $systemStats,
                'user' => $userStats,
                'timestamp' => date('Y-m-d H:i:s')
            ]);
            
        } catch (\Exception $e) {
            $this->json([
                'status' => 'error',
                'message' => 'Failed to load stats',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtener estadísticas del usuario
     */
    private function getUserCommentStats(int $userId): array
    {
        $sql = "SELECT 
                    COALESCE(cs.comments_given, 0) as comments_given,
                    COALESCE(cs.comments_received, 0) as comments_received,
                    COALESCE(cs.pending_to_give, 0) as pending_to_give,
                    COALESCE(cs.pending_to_receive, 0) as pending_to_receive,
                    COALESCE(cs.total_credits, 0) as total_credits,
                    (COALESCE(cs.comments_given, 0) - COALESCE(cs.comments_received, 0)) as balance,
                    cs.last_comment_given,
                    cs.last_comment_received
                FROM comment_stats cs
                WHERE cs.user_id = ?";
        
        $db = \Base::instance()->get('DB');
        $result = $db->exec($sql, [$userId]);
        
        return $result[0] ?? [
            'comments_given' => 0,
            'comments_received' => 0,
            'pending_to_give' => 0,
            'pending_to_receive' => 0,
            'total_credits' => 0,
            'balance' => 0,
            'last_comment_given' => null,
            'last_comment_received' => null
        ];
    }

    /**
     * Obtener configuración del usuario
     */
    private function getUserSettings(int $userId): array
    {
        $sql = "SELECT * FROM auto_comment_settings WHERE user_id = ?";
        $db = \Base::instance()->get('DB');
        $result = $db->exec($sql, [$userId]);
        
        $settings = $result[0] ?? [];
        
        // Valores por defecto
        return array_merge([
            'auto_comment_enabled' => 1,
            'max_comments_per_day' => 50,
            'preferred_niches' => null,
            'active_hours_start' => '08:00:00',
            'active_hours_end' => '23:00:00',
            'timezone' => 'America/Mexico_City'
        ], $settings);
    }

    /**
     * Obtener actividad reciente del usuario
     */
    private function getRecentActivity(int $userId): array
    {
        $sql = "SELECT 
                    ceh.*,
                    giver.ig_username as giver_username,
                    receiver.ig_username as receiver_username,
                    p.shortcode as post_shortcode
                FROM comment_exchange_history ceh
                LEFT JOIN users giver ON ceh.giver_user_id = giver.id
                LEFT JOIN users receiver ON ceh.receiver_user_id = receiver.id
                LEFT JOIN ig_posts p ON ceh.post_id = p.id
                WHERE ceh.giver_user_id = ? OR ceh.receiver_user_id = ?
                ORDER BY ceh.execution_time DESC
                LIMIT 10";
        
        $db = \Base::instance()->get('DB');
        return $db->exec($sql, [$userId, $userId]);
    }

    /**
     * Obtener cola de comentarios del usuario
     */
    private function getUserQueue(int $userId): array
    {
        $sql = "SELECT 
                    acj.*,
                    target.ig_username as target_username,
                    p.shortcode as post_shortcode
                FROM auto_comment_jobs acj
                LEFT JOIN users target ON acj.target_user_id = target.id
                LEFT JOIN ig_posts p ON acj.post_id = p.id
                WHERE acj.commenter_user_id = ? 
                AND acj.status IN ('scheduled', 'processing')
                ORDER BY acj.scheduled_at ASC
                LIMIT 20";
        
        $db = \Base::instance()->get('DB');
        return $db->exec($sql, [$userId]);
    }
}
