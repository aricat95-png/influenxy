<?php

namespace App\Services;

use App\Models\User;
use App\Models\IgPost;
use App\Models\CommentJob;

/**
 * Auto Comment Exchange Service
 * 
 * Sistema de intercambio automático de comentarios entre usuarios registrados
 * Los usuarios reciben comentarios automáticos a cambio de dar comentarios a otros
 * Funciona como RealSite pero usando las cuentas reales de los usuarios
 */
class AutoCommentService
{
    private LoggerService $logger;
    private CommentGeneratorService $commentGenerator;
    private InstagramService $instagram;
    private \DB\SQL $db;
    private array $config;

    public function __construct()
    {
        $f3 = \Base::instance();
        $this->logger = LoggerService::getInstance();
        $this->commentGenerator = new CommentGeneratorService();
        $this->instagram = new InstagramService();
        $this->db = $f3->get('DB');
        
        $this->config = [
            'comments_per_post' => [2, 4], // Min-Max comments por post
            'delay_between_comments' => [60, 300], // 1-5 minutos entre comentarios
            'comment_probability' => 0.9, // 90% de posts reciben comentarios
            'daily_comment_limit' => 50, // Máximo 50 comentarios por día por usuario
            'credit_system' => true, // Sistema de créditos por comentar
            'smart_matching' => true, // Matching inteligente por nicho
            'natural_timing' => true, // Comentar en horarios naturales
            'balance_threshold' => 10 // Diferencia máxima entre dar/recibir
        ];
    }

    /**
     * Procesar posts nuevos para comentarios automáticos
     */
    public function processNewPosts(): array
    {
        try {
            // 1. Obtener posts nuevos sin comentarios automáticos
            $newPosts = $this->getNewPostsForCommenting();
            
            if (empty($newPosts)) {
                $this->logger->info('No new posts found for auto commenting');
                return ['processed' => 0, 'scheduled' => 0];
            }

            // 2. Obtener usuarios disponibles para comentar
            $commentingUsers = $this->getAvailableCommentingUsers();
            
            if (empty($commentingUsers)) {
                $this->logger->error('No commenting users available');
                return ['processed' => 0, 'scheduled' => 0, 'error' => 'No users available'];
            }

            $processed = 0;
            $scheduled = 0;

            foreach ($newPosts as $post) {
                // Determinar si este post recibirá comentarios (probabilidad)
                if (rand(1, 100) > ($this->config['comment_probability'] * 100)) {
                    continue;
                }

                $postScheduled = $this->scheduleCommentsForPost($post, $commentingUsers);
                $processed++;
                $scheduled += $postScheduled;
            }

            $this->logger->info('Auto comment processing completed', [
                'posts_processed' => $processed,
                'comments_scheduled' => $scheduled
            ]);

            return [
                'processed' => $processed,
                'scheduled' => $scheduled
            ];

        } catch (\Exception $e) {
            $this->logger->error('Error in auto comment processing: ' . $e->getMessage());
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Ejecutar comentarios programados
     */
    public function executeScheduledComments(): array
    {
        try {
            // Obtener comentarios listos para ejecutar
            $readyComments = $this->getReadyComments();
            
            if (empty($readyComments)) {
                return ['executed' => 0, 'failed' => 0];
            }

            $executed = 0;
            $failed = 0;

            foreach ($readyComments as $comment) {
                $result = $this->executeComment($comment);
                
                if ($result['success']) {
                    $executed++;
                } else {
                    $failed++;
                }
                
                // Delay natural entre comentarios
                sleep(rand(5, 15));
            }

            $this->logger->info('Auto comment execution completed', [
                'executed' => $executed,
                'failed' => $failed
            ]);

            return [
                'executed' => $executed,
                'failed' => $failed
            ];

        } catch (\Exception $e) {
            $this->logger->error('Error executing comments: ' . $e->getMessage());
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Obtener posts nuevos que necesitan comentarios
     */
    private function getNewPostsForCommenting(): array
    {
        $sql = "
            SELECT p.*, p.author_user_id as user_id, u.ig_username, u.followers_count, u.ig_bio,
                   COUNT(acj.id) as existing_auto_comments
            FROM ig_posts p
            INNER JOIN users u ON p.author_user_id = u.id
            LEFT JOIN auto_comment_jobs acj ON p.id = acj.post_id
            WHERE p.posted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            AND u.ig_connected = 1
            AND u.subscription_status = 'active'
            GROUP BY p.id
            HAVING existing_auto_comments = 0
            ORDER BY p.posted_at DESC
            LIMIT 50
        ";
        
        return $this->db->exec($sql);
    }

    /**
     * Obtener usuarios disponibles para comentar (usuarios registrados)
     */
    private function getAvailableCommentingUsers(): array
    {
        $sql = "
            SELECT u.*, 
                   COUNT(acj.id) as daily_comments,
                   MAX(acj.executed_at) as last_comment_time,
                   COALESCE(cs.comments_given, 0) as comments_given,
                   COALESCE(cs.comments_received, 0) as comments_received,
                   (COALESCE(cs.comments_given, 0) - COALESCE(cs.comments_received, 0)) as balance
            FROM users u
            LEFT JOIN auto_comment_jobs acj ON u.id = acj.commenter_user_id 
                AND DATE(acj.executed_at) = CURDATE()
            LEFT JOIN comment_stats cs ON u.id = cs.user_id
            WHERE u.status = 'active'
            AND u.ig_connected = 1
            AND u.subscription_status = 'active'
            AND u.ig_username IS NOT NULL
            AND u.ig_pass_enc IS NOT NULL
            GROUP BY u.id
            HAVING daily_comments < ?
            AND (balance > ? OR comments_given < 5) -- Permitir nuevos usuarios o con balance positivo
            ORDER BY balance DESC, daily_comments ASC, last_comment_time ASC
        ";
        
        return $this->db->exec($sql, [
            $this->config['daily_comment_limit'],
            -$this->config['balance_threshold']
        ]);
    }

    /**
     * Programar comentarios para un post específico usando usuarios registrados
     */
    private function scheduleCommentsForPost(array $post, array $users): int
    {
        // Determinar cuántos comentarios programar basado en engagement del post
        $commentCount = $this->calculateOptimalCommentCount($post);
        
        // Matching inteligente: seleccionar usuarios más compatibles
        $selectedUsers = $this->smartMatchUsers($users, $post, $commentCount);
        
        $scheduled = 0;
        $baseTime = time();

        foreach ($selectedUsers as $index => $user) {
            // Generar comentario contextual y personalizado
            $commentText = $this->commentGenerator->generateComment($post, $user);
            
            // Calcular tiempo de ejecución (distribución natural)
            $executionTime = $this->calculateExecutionTime($baseTime, $index);
            
            // Crear job de comentario automático
            $jobData = [
                'post_id' => $post['id'],
                'post_shortcode' => $post['shortcode'],
                'post_permalink' => $post['permalink'],
                'target_user_id' => $post['author_user_id'],
                'commenter_user_id' => $user['id'],
                'comment_text' => $commentText,
                'scheduled_at' => date('Y-m-d H:i:s', $executionTime),
                'status' => 'scheduled',
                'created_at' => date('Y-m-d H:i:s'),
                'matching_score' => $user['matching_score'] ?? 0
            ];
            
            $insertSql = "
                INSERT INTO auto_comment_jobs 
                (post_id, post_shortcode, post_permalink, target_user_id, commenter_user_id, 
                 comment_text, scheduled_at, status, created_at, matching_score)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";
            
            $this->db->exec($insertSql, array_values($jobData));
            $scheduled++;
            
            // Actualizar créditos del usuario que va a comentar
            $this->updateUserCredits($user['id'], 'will_comment');
        }

        // Actualizar créditos del usuario que recibe comentarios
        $this->updateUserCredits($post['user_id'], 'will_receive', $scheduled);

        return $scheduled;
    }

    /**
     * Calcular número óptimo de comentarios basado en el post
     */
    private function calculateOptimalCommentCount(array $post): int
    {
        $base = $this->config['comments_per_post'];
        $min = $base[0];
        $max = $base[1];
        
        // Ajustar basado en followers del usuario
        $followers = $post['followers_count'] ?? 0;
        
        if ($followers > 10000) {
            $max += 1; // Cuentas grandes reciben más comentarios
        } elseif ($followers < 1000) {
            $min = (int)max(1, $min - 1); // Cuentas pequeñas reciben menos
        }
        
        return rand($min, $max);
    }

    /**
     * Matching inteligente de usuarios basado en compatibilidad
     */
    private function smartMatchUsers(array $users, array $post, int $count): array
    {
                    if (!$this->config['smart_matching']) {
            return $this->selectRandomUsers($users, $count, $post['author_user_id']);
        }

        // Calcular score de compatibilidad para cada usuario
        foreach ($users as &$user) {
            $user['matching_score'] = $this->calculateMatchingScore($user, $post);
        }

        // Ordenar por score de compatibilidad
        usort($users, function($a, $b) {
            return $b['matching_score'] <=> $a['matching_score'];
        });

        // Seleccionar los mejores matches
        $selected = [];
        $attempts = 0;
        $maxAttempts = count($users);

        foreach ($users as $user) {
            if (count($selected) >= $count || $attempts >= $maxAttempts) {
                break;
            }

            // No comentar en posts propios
            if ($user['id'] == $post['author_user_id']) {
                $attempts++;
                continue;
            }

            // Verificar que no haya comentado ya este post
            if ($this->hasUserCommentedPost($user['id'], $post['id'])) {
                $attempts++;
                continue;
            }

            $selected[] = $user;
            $attempts++;
        }

        return $selected;
    }

    /**
     * Calcular score de compatibilidad entre usuario y post
     */
    private function calculateMatchingScore(array $user, array $post): float
    {
        $score = 0;

        // 1. Compatibilidad de nicho (basado en bio)
        $nicheScore = $this->calculateNicheCompatibility($user['ig_bio'] ?? '', $post['caption'] ?? '');
        $score += $nicheScore * 0.4;

        // 2. Tamaño de audiencia similar
        $audienceScore = $this->calculateAudienceCompatibility($user['followers_count'] ?? 0, $post['followers_count'] ?? 0);
        $score += $audienceScore * 0.2;

        // 3. Balance de dar/recibir comentarios
        $balanceScore = $this->calculateBalanceScore($user);
        $score += $balanceScore * 0.3;

        // 4. Actividad reciente
        $activityScore = $this->calculateActivityScore($user);
        $score += $activityScore * 0.1;

        return round($score, 2);
    }

    /**
     * Compatibilidad de nicho basada en palabras clave
     */
    private function calculateNicheCompatibility(string $userBio, string $postCaption): float
    {
        $userWords = $this->extractKeywords($userBio);
        $postWords = $this->extractKeywords($postCaption);
        
        if (empty($userWords) || empty($postWords)) {
            return 0.5; // Score neutral
        }

        $intersection = array_intersect($userWords, $postWords);
        $union = array_unique(array_merge($userWords, $postWords));
        
        return count($intersection) / count($union);
    }

    /**
     * Compatibilidad de audiencia
     */
    private function calculateAudienceCompatibility(int $userFollowers, int $postFollowers): float
    {
        if ($userFollowers == 0 || $postFollowers == 0) {
            return 0.5;
        }

        $ratio = min($userFollowers, $postFollowers) / max($userFollowers, $postFollowers);
        return $ratio;
    }

    /**
     * Score de balance de comentarios
     */
    private function calculateBalanceScore(array $user): float
    {
        $balance = $user['balance'] ?? 0;
        
        // Usuarios con balance negativo (deben más comentarios) tienen prioridad
        if ($balance < 0) {
            return 1.0;
        } elseif ($balance == 0) {
            return 0.8;
        } else {
            return max(0.2, 1.0 - ($balance * 0.1));
        }
    }

    /**
     * Score de actividad reciente
     */
    private function calculateActivityScore(array $user): float
    {
        $lastActivity = strtotime($user['last_activity'] ?? '0');
        $daysSinceActivity = (time() - $lastActivity) / (24 * 60 * 60);
        
        if ($daysSinceActivity <= 1) return 1.0;
        if ($daysSinceActivity <= 3) return 0.8;
        if ($daysSinceActivity <= 7) return 0.6;
        return 0.3;
    }

    /**
     * Extraer palabras clave de texto
     */
    private function extractKeywords(string $text): array
    {
        $text = strtolower($text);
        
        // Palabras clave relevantes por categorías
        $keywords = [
            'fitness', 'gym', 'workout', 'health', 'training',
            'food', 'cooking', 'recipe', 'chef', 'delicious',
            'travel', 'adventure', 'explore', 'vacation',
            'fashion', 'style', 'outfit', 'designer',
            'beauty', 'makeup', 'skincare', 'cosmetics',
            'tech', 'technology', 'gadget', 'innovation',
            'business', 'entrepreneur', 'marketing', 'success',
            'art', 'creative', 'design', 'photography',
            'music', 'artist', 'musician', 'concert',
            'lifestyle', 'inspiration', 'motivation', 'wellness'
        ];

        $foundKeywords = [];
        foreach ($keywords as $keyword) {
            if (strpos($text, $keyword) !== false) {
                $foundKeywords[] = $keyword;
            }
        }

        return $foundKeywords;
    }

    /**
     * Verificar si un usuario ya comentó un post
     */
    private function hasUserCommentedPost(int $userId, int $postId): bool
    {
        $sql = "SELECT COUNT(*) as count FROM auto_comment_jobs 
                WHERE commenter_user_id = ? AND post_id = ?";
        $result = $this->db->exec($sql, [$userId, $postId]);
        return ($result[0]['count'] ?? 0) > 0;
    }

    /**
     * Actualizar créditos del usuario
     */
    private function updateUserCredits(int $userId, string $action, int $amount = 1): void
    {
        switch ($action) {
            case 'will_comment':
                $sql = "INSERT INTO comment_stats (user_id, pending_to_give)
                        VALUES (?, ?) ON DUPLICATE KEY UPDATE 
                        pending_to_give = pending_to_give + VALUES(pending_to_give)";
                break;
                
            case 'will_receive':
                $sql = "INSERT INTO comment_stats (user_id, pending_to_receive)
                        VALUES (?, ?) ON DUPLICATE KEY UPDATE 
                        pending_to_receive = pending_to_receive + VALUES(pending_to_receive)";
                break;
                
            case 'completed_comment':
                $sql = "UPDATE comment_stats SET 
                        comments_given = comments_given + ?,
                        pending_to_give = GREATEST(0, pending_to_give - ?),
                        total_credits = total_credits + ?,
                        last_comment_given = NOW()
                        WHERE user_id = ?";
                $this->db->exec($sql, [$amount, $amount, $amount, $userId]);
                return;
                
            case 'received_comment':
                $sql = "UPDATE comment_stats SET 
                        comments_received = comments_received + ?,
                        pending_to_receive = GREATEST(0, pending_to_receive - ?),
                        last_comment_received = NOW()
                        WHERE user_id = ?";
                $this->db->exec($sql, [$amount, $amount, $userId]);
                return;
                
            default:
                return;
        }
        
        $this->db->exec($sql, [$userId, $amount]);
    }

    /**
     * Seleccionar usuarios aleatoriamente evitando conflictos (fallback)
     */
    private function selectRandomUsers(array $users, int $count, int $excludeUserId): array
    {
        // Filtrar usuarios que no pueden comentar este post
        $eligibleUsers = array_filter($users, function($user) use ($excludeUserId) {
            return $user['id'] != $excludeUserId; // No comentar en posts propios
        });
        
        // Shuffle y tomar la cantidad necesaria
        shuffle($eligibleUsers);
        return array_slice($eligibleUsers, 0, $count);
    }

    /**
     * Calcular tiempo de ejecución con distribución natural
     */
    private function calculateExecutionTime(int $baseTime, int $index): int
    {
        if (!$this->config['natural_timing']) {
            return $baseTime + ($index * rand($this->config['delay_between_comments'][0], $this->config['delay_between_comments'][1]));
        }

        // Distribución natural: más comentarios en horas activas
        $hour = date('H', $baseTime);
        $isActiveHour = ($hour >= 8 && $hour <= 12) || ($hour >= 19 && $hour <= 23);
        
        if ($isActiveHour) {
            // Comentar más rápido en horas activas
            $delay = rand(60, 900); // 1-15 minutos
        } else {
            // Comentar más lento en horas inactivas
            $delay = rand(900, 3600); // 15 minutos - 1 hora
        }
        
        return $baseTime + $delay + ($index * rand(30, 120));
    }

    /**
     * Obtener comentarios listos para ejecutar
     */
    private function getReadyComments(): array
    {
        $sql = "
            SELECT acj.*, u.ig_username as commenter_username, 
                   u.ig_pass_enc as commenter_password,
                   target.ig_username as target_username
            FROM auto_comment_jobs acj
            INNER JOIN users u ON acj.commenter_user_id = u.id
            INNER JOIN users target ON acj.target_user_id = target.id
            WHERE acj.status = 'scheduled'
            AND acj.scheduled_at <= NOW()
            AND u.status = 'active'
            AND u.ig_connected = 1
            AND u.subscription_status = 'active'
            ORDER BY acj.scheduled_at ASC
            LIMIT 20
        ";
        
        return $this->db->exec($sql);
    }

    /**
     * Ejecutar un comentario específico
     */
    private function executeComment(array $comment): array
    {
        try {
            // Actualizar estado a "processing"
            $this->updateCommentStatus($comment['id'], 'processing');
            
            // Usar API/método para comentar
            $result = $this->postCommentToInstagram($comment);
            
            if ($result['success']) {
                // Log successful authentication
                $authLogService = new \App\Services\AuthLogService();
                $authLogService->logAuthAttempt(
                    $comment['commenter_user_id'],
                    'instagram',
                    'comment',
                    'success'
                );
                
                $this->updateCommentStatus($comment['id'], 'completed', [
                    'executed_at' => date('Y-m-d H:i:s'),
                    'instagram_comment_id' => $result['comment_id'] ?? null
                ]);
                
                $this->logger->info('Auto comment posted successfully', [
                    'job_id' => $comment['id'],
                    'post_shortcode' => $comment['post_shortcode'],
                    'commenter' => $comment['commenter_username']
                ]);
                
                return ['success' => true];
            } else {
                // Log authentication failure
                $authLogService = new \App\Services\AuthLogService();
                $authLogService->logAuthAttempt(
                    $comment['commenter_user_id'],
                    'instagram',
                    'comment',
                    'failed',
                    $result['error_code'] ?? null,
                    $result['error'] ?? 'Unknown error'
                );
                
                $this->updateCommentStatus($comment['id'], 'failed', [
                    'error_message' => $result['error'] ?? 'Unknown error',
                    'retry_count' => ($comment['retry_count'] ?? 0) + 1
                ]);
                
                return ['success' => false, 'error' => $result['error']];
            }

        } catch (\Exception $e) {
            // Log authentication error
            $authLogService = new \App\Services\AuthLogService();
            $authLogService->logAuthAttempt(
                $comment['commenter_user_id'],
                'instagram',
                'comment',
                'error',
                null,
                $e->getMessage()
            );
            
            $this->updateCommentStatus($comment['id'], 'failed', [
                'error_message' => $e->getMessage(),
                'retry_count' => ($comment['retry_count'] ?? 0) + 1
            ]);
            
            $this->logger->error('Error executing auto comment', [
                'job_id' => $comment['id'],
                'error' => $e->getMessage()
            ]);
            
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Publicar comentario en Instagram usando API/método disponible
     */
    private function postCommentToInstagram(array $comment): array
    {
        // MÉTODO 1: Usando Instagram Private API (más directo pero riesgoso)
        return $this->postCommentViaPrivateAPI($comment);
        
        // MÉTODO 2: Usando selenium/puppeteer (más lento pero más seguro)
        // return $this->postCommentViaBrowser($comment);
        
        // MÉTODO 3: Usando servicio externo como RealSite
        // return $this->postCommentViaService($comment);
    }

    /**
     * Método 1: API Privada de Instagram
     */
    private function postCommentViaPrivateAPI(array $comment): array
    {
        try {
            // Usar biblioteca como mgp25/Instagram-API
            // NOTA: Este es un ejemplo - necesitarías instalar la biblioteca real
            
            $instagram = new \InstagramAPI\Instagram();
            
            // Login con cuenta del pool
            $username = $comment['commenter_username'];
            $password = $this->decryptPassword($comment['commenter_password']);
            
            $instagram->login($username, $password);
            
            // Comentar en el post
            $mediaId = $this->getMediaIdFromShortcode($comment['post_shortcode']);
            $response = $instagram->media->comment($mediaId, $comment['comment_text']);
            
            return [
                'success' => true,
                'comment_id' => $response->getId()
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Método 2: Usando navegador automatizado
     */
    private function postCommentViaBrowser(array $comment): array
    {
        try {
            // Usar puppeteer/selenium para automatizar navegador
            // Esto sería más lento pero más seguro contra detección
            
            $script = "
                const puppeteer = require('puppeteer');
                
                async function commentOnPost() {
                    const browser = await puppeteer.launch({headless: true});
                    const page = await browser.newPage();
                    
                    // Login a Instagram
                    await page.goto('https://instagram.com/accounts/login/');
                    await page.type('input[name=\"username\"]', '{$comment['commenter_username']}');
                    await page.type('input[name=\"password\"]', '{$this->decryptPassword($comment['commenter_password'])}');
                    await page.click('button[type=\"submit\"]');
                    
                    // Ir al post
                    await page.goto('https://instagram.com/p/{$comment['post_shortcode']}/');
                    
                    // Comentar
                    await page.type('textarea[aria-label=\"Add a comment…\"]', '{$comment['comment_text']}');
                    await page.click('button[type=\"submit\"]');
                    
                    await browser.close();
                    return {success: true};
                }
                
                commentOnPost();
            ";
            
            // Ejecutar script
            $result = shell_exec("node -e \"$script\"");
            
            return ['success' => true];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Método 3: Usando servicio externo
     */
    private function postCommentViaService(array $comment): array
    {
        try {
            // Usar API de servicios como RealSite
            $apiKey = $_ENV['REALSITE_API_KEY'] ?? '';
            $serviceUrl = $_ENV['COMMENT_SERVICE_URL'] ?? '';
            
            $data = [
                'post_url' => $comment['post_permalink'],
                'comment_text' => $comment['comment_text'],
                'account_id' => $comment['commenter_account_id']
            ];
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $serviceUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode === 200) {
                return ['success' => true];
            } else {
                return ['success' => false, 'error' => 'Service API error: ' . $httpCode];
            }

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Actualizar estado del comentario
     */
    private function updateCommentStatus(int $jobId, string $status, array $additionalData = []): void
    {
        $updateFields = ['status' => $status];
        $updateFields = array_merge($updateFields, $additionalData);
        
        $setParts = [];
        $values = [];
        
        foreach ($updateFields as $field => $value) {
            $setParts[] = "$field = ?";
            $values[] = $value;
        }
        
        $values[] = $jobId;
        
        $sql = "UPDATE auto_comment_jobs SET " . implode(', ', $setParts) . " WHERE id = ?";
        $this->db->exec($sql, $values);
    }

    /**
     * Desencriptar contraseña
     */
    private function decryptPassword(string $encryptedPassword): string
    {
        $key = $_ENV['ENCRYPTION_KEY'] ?? 'default-key';
        return openssl_decrypt($encryptedPassword, 'AES-256-CBC', $key);
    }

    /**
     * Obtener media ID de Instagram desde shortcode
     */
    private function getMediaIdFromShortcode(string $shortcode): string
    {
        // Convertir shortcode a media ID (algoritmo de Instagram)
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        $id = 0;
        
        for ($i = 0; $i < strlen($shortcode); $i++) {
            $id = $id * 64 + strpos($alphabet, $shortcode[$i]);
        }
        
        return $id;
    }

    /**
     * Obtener estadísticas del sistema automático
     */
    public function getAutoCommentStats(): array
    {
        $stats = [
            'today_scheduled' => 0,
            'today_executed' => 0,
            'today_failed' => 0,
            'active_accounts' => 0,
            'queue_pending' => 0
        ];

        // Comentarios de hoy
        $sql = "SELECT 
                    COUNT(CASE WHEN status = 'scheduled' THEN 1 END) as scheduled,
                    COUNT(CASE WHEN status = 'completed' THEN 1 END) as executed,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed
                FROM auto_comment_jobs 
                WHERE DATE(created_at) = CURDATE()";
        
        $result = $this->db->exec($sql);
        if (!empty($result)) {
            $stats['today_scheduled'] = $result[0]['scheduled'];
            $stats['today_executed'] = $result[0]['executed'];
            $stats['today_failed'] = $result[0]['failed'];
        }

        // Usuarios activos en el sistema automático
        $sql = "SELECT COUNT(*) as count FROM users u 
                INNER JOIN auto_comment_settings acs ON u.id = acs.user_id
                WHERE u.status = 'active' AND u.ig_connected = 1 
                AND acs.auto_comment_enabled = 1";
        $result = $this->db->exec($sql);
        $stats['active_accounts'] = $result[0]['count'] ?? 0;

        // Cola pendiente
        $sql = "SELECT COUNT(*) as count FROM auto_comment_jobs WHERE status = 'scheduled'";
        $result = $this->db->exec($sql);
        $stats['queue_pending'] = $result[0]['count'] ?? 0;

        return $stats;
    }
}
