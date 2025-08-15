<?php
/**
 * Subscription Manager Worker
 * 
 * Gestiona automáticamente el vencimiento de suscripciones
 * Debe ejecutarse cada hora via cron para verificar expirados
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// Inicializar Fat-Free Framework
$f3 = \Base::instance();

// Cargar configuración de entorno
$envPath = __DIR__ . '/../../config/env.php';
if (!file_exists($envPath)) {
    die("ERROR: No se encontró config/env.php en: $envPath\n");
}
require_once $envPath;

$dotenvPath = __DIR__ . '/../../.env';
if (!file_exists($dotenvPath)) {
    die("ERROR: No se encontró .env en: $dotenvPath\n");
}
EnvironmentLoader::load($dotenvPath);

// Configurar autoload para el app
$f3->set('AUTOLOAD', __DIR__ . '/../../app/');

// Configure database
$f3->set('DB', new \DB\SQL(
    'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=' . $_ENV['DB_CHARSET'],
    $_ENV['DB_USER'],
    $_ENV['DB_PASS'],
    [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        \PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4'
    ]
));

// Initialize services
$logger = \App\Services\LoggerService::getInstance();
$subscriptionModel = new \App\Models\Subscription();

echo "💳 SUBSCRIPTION MANAGER WORKER INICIADO\n";
echo "⏰ " . date('Y-m-d H:i:s') . "\n\n";

$logger->info('Subscription manager worker started');

try {
    $db = $f3->get('DB');
    $processed = 0;
    $expired = 0;
    $notified = 0;

    // 1. ACTUALIZAR SUSCRIPCIONES EXPIRADAS
    echo "🔍 Buscando suscripciones expiradas...\n";
    
    $expiredSubscriptions = $subscriptionModel->getExpiredSubscriptions();
    echo "📋 Encontradas " . count($expiredSubscriptions) . " suscripciones expiradas\n";

    foreach ($expiredSubscriptions as $subscription) {
        try {
            // Marcar como expirada
            $db->exec(
                "UPDATE subscriptions 
                 SET status = 'expired', updated_at = NOW() 
                 WHERE id = ?",
                [$subscription['id']]
            );

            // Actualizar estado del usuario
            $db->exec(
                "UPDATE users 
                 SET subscription_status = 'inactive', updated_at = NOW() 
                 WHERE id = ?",
                [$subscription['user_id']]
            );

            echo "❌ Expirada: {$subscription['user_name']} - Plan {$subscription['plan']}\n";
            
            $logger->info('Subscription expired', [
                'subscription_id' => $subscription['id'],
                'user_id' => $subscription['user_id'],
                'user_name' => $subscription['user_name'],
                'plan' => $subscription['plan'],
                'expired_at' => $subscription['current_period_end']
            ]);

            $expired++;

        } catch (\Exception $e) {
            $logger->error('Error expiring subscription: ' . $e->getMessage(), [
                'subscription_id' => $subscription['id']
            ]);
        }
    }

    // 2. NOTIFICAR SUSCRIPCIONES QUE VENCEN PRONTO
    echo "\n🔔 Verificando suscripciones próximas a vencer...\n";
    
    $expiringSubscriptions = $subscriptionModel->getExpiringSubscriptions(3); // 3 días antes
    echo "📋 Encontradas " . count($expiringSubscriptions) . " suscripciones próximas a vencer\n";

    foreach ($expiringSubscriptions as $subscription) {
        try {
            // Verificar si ya se envió notificación
            $notificationSent = $db->exec(
                "SELECT COUNT(*) as count FROM notification_logs 
                 WHERE user_id = ? AND type = 'subscription_expiring' 
                 AND DATE(created_at) = CURDATE()",
                [$subscription['user_id']]
            );

            if (($notificationSent[0]['count'] ?? 0) == 0) {
                // Enviar notificación (aquí puedes agregar email/SMS)
                $db->exec(
                    "INSERT INTO notification_logs (user_id, type, message, created_at)
                     VALUES (?, ?, ?, NOW())",
                    [
                        $subscription['user_id'],
                        'subscription_expiring',
                        "Tu suscripción {$subscription['plan']} vence el " . date('d/m/Y', strtotime($subscription['current_period_end']))
                    ]
                );

                echo "🔔 Notificación enviada: {$subscription['user_name']}\n";
                $notified++;
            }

        } catch (\Exception $e) {
            $logger->error('Error sending expiration notification: ' . $e->getMessage(), [
                'subscription_id' => $subscription['id']
            ]);
        }
    }

    // 3. LIMPIAR TRABAJOS DE COMENTARIOS DE USUARIOS EXPIRADOS
    echo "\n🧹 Limpiando comentarios automáticos de usuarios expirados...\n";
    
    $cancelledJobs = $db->exec(
        "UPDATE auto_comment_jobs acj
         INNER JOIN users u ON acj.commenter_user_id = u.id
         SET acj.status = 'cancelled', acj.updated_at = NOW()
         WHERE acj.status IN ('scheduled', 'processing')
         AND u.subscription_status != 'active'"
    );

    if ($cancelledJobs > 0) {
        echo "❌ Cancelados $cancelledJobs trabajos de comentarios automáticos\n";
        $logger->info("Cancelled $cancelledJobs auto comment jobs for expired users");
    }

    // 4. ESTADÍSTICAS DEL SISTEMA
    echo "\n📊 Estadísticas de suscripciones:\n";
    $stats = $subscriptionModel->getSubscriptionStats();
    
    echo "┌─────────────────────────────────────┐\n";
    echo "│ 💳 SUSCRIPCIONES ACTIVAS            │\n";
    echo "├─────────────────────────────────────┤\n";
    echo "│ Total activas:   " . str_pad($stats['active_subscriptions'] ?? 0, 18) . "│\n";
    echo "│ Plan Basic:      " . str_pad($stats['basic_active'] ?? 0, 18) . "│\n";
    echo "│ Plan Pro:        " . str_pad($stats['pro_active'] ?? 0, 18) . "│\n";
    echo "│ Plan VIP:        " . str_pad($stats['vip_active'] ?? 0, 18) . "│\n";
    echo "│ MRR Total:      $" . str_pad(number_format($stats['monthly_recurring_revenue'] ?? 0, 2), 17) . "│\n";
    echo "└─────────────────────────────────────┘\n";

    // 5. RESUMEN DE EJECUCIÓN
    echo "\n✅ PROCESAMIENTO COMPLETADO:\n";
    echo "🔄 Suscripciones procesadas: " . count($expiredSubscriptions) . "\n";
    echo "❌ Marcadas como expiradas: $expired\n";
    echo "🔔 Notificaciones enviadas: $notified\n";
    echo "🧹 Trabajos cancelados: $cancelledJobs\n";

    $logger->info('Subscription manager completed successfully', [
        'subscriptions_processed' => count($expiredSubscriptions),
        'expired_count' => $expired,
        'notifications_sent' => $notified,
        'jobs_cancelled' => $cancelledJobs
    ]);

} catch (\Exception $e) {
    echo "💥 ERROR CRÍTICO: " . $e->getMessage() . "\n";
    $logger->error('Subscription manager failed: ' . $e->getMessage(), [
        'trace' => $e->getTraceAsString()
    ]);
    exit(1);
}

echo "\n🎉 Worker completado exitosamente\n";
exit(0);
?>
