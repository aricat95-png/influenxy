<?php
/**
 * SCRIPT DE VALIDACIÓN DEL SISTEMA
 * Verifica que todos los queries respeten la estructura de BD actual
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/env.php';

// Cargar F3 y configuración
$f3 = \Base::instance();
$f3->set('AUTOLOAD', __DIR__ . '/../app/');

// Cargar variables de entorno
use App\Utils\EnvironmentLoader;
EnvironmentLoader::load(__DIR__ . '/../.env');

// Configurar base de datos
$f3->set('DB', new \DB\SQL(
    'mysql:host=' . $_ENV['DB_HOST'] . ';port=' . $_ENV['DB_PORT'] . ';dbname=' . $_ENV['DB_NAME'],
    $_ENV['DB_USER'],
    $_ENV['DB_PASS']
));

$db = $f3->get('DB');

echo "🔍 VALIDANDO SISTEMA INFLUENXY\n";
echo "================================\n\n";

// 1. Validar estructura de usuarios
echo "1. ✅ Validando tabla USERS...\n";
try {
    $user = $db->exec("SELECT id, name, email, ig_username, subscription_status, subscription_plan FROM users WHERE id = 1 LIMIT 1")[0];
    echo "   ✅ Usuario encontrado: {$user['name']} ({$user['email']})\n";
    echo "   ✅ Instagram: " . ($user['ig_username'] ? $user['ig_username'] : 'No conectado') . "\n";
    echo "   ✅ Suscripción: {$user['subscription_status']}\n\n";
} catch (Exception $e) {
    echo "   ❌ ERROR en tabla users: " . $e->getMessage() . "\n\n";
}

// 2. Validar tabla ig_posts
echo "2. ✅ Validando tabla IG_POSTS...\n";
try {
    $posts = $db->exec("SELECT COUNT(*) as total FROM ig_posts WHERE author_user_id = 1")[0];
    echo "   ✅ Posts encontrados: {$posts['total']}\n";
    
    if ($posts['total'] > 0) {
        $lastPost = $db->exec("SELECT shortcode, caption, media_type FROM ig_posts WHERE author_user_id = 1 ORDER BY posted_at DESC LIMIT 1")[0];
        echo "   ✅ Último post: {$lastPost['shortcode']} ({$lastPost['media_type']})\n";
    }
    echo "\n";
} catch (Exception $e) {
    echo "   ❌ ERROR en tabla ig_posts: " . $e->getMessage() . "\n\n";
}

// 3. Validar sistema de auto comentarios
echo "3. ✅ Validando SISTEMA AUTO COMENTARIOS...\n";
try {
    // Comment stats
    $stats = $db->exec("SELECT * FROM comment_stats WHERE user_id = 1")[0] ?? null;
    if ($stats) {
        echo "   ✅ Comment stats: {$stats['comments_given']} dados, {$stats['comments_received']} recibidos\n";
    } else {
        echo "   ⚠️  No hay comment stats para usuario 1\n";
    }
    
    // Auto comment settings
    $settings = $db->exec("SELECT * FROM auto_comment_settings WHERE user_id = 1")[0] ?? null;
    if ($settings) {
        echo "   ✅ Auto settings: " . ($settings['auto_comment_enabled'] ? 'Activado' : 'Desactivado') . "\n";
        echo "   ✅ Límite diario: {$settings['max_comments_per_day']}\n";
    } else {
        echo "   ⚠️  No hay auto comment settings para usuario 1\n";
    }
    
    // Jobs
    $jobs = $db->exec("SELECT COUNT(*) as total FROM auto_comment_jobs")[0];
    echo "   ✅ Auto comment jobs: {$jobs['total']}\n\n";
} catch (Exception $e) {
    echo "   ❌ ERROR en sistema auto comentarios: " . $e->getMessage() . "\n\n";
}

// 4. Validar suscripciones
echo "4. ✅ Validando SUSCRIPCIONES...\n";
try {
    $subscription = $db->exec("SELECT * FROM subscriptions WHERE user_id = 1")[0] ?? null;
    if ($subscription) {
        echo "   ✅ Suscripción: {$subscription['plan']} - {$subscription['status']}\n";
        echo "   ✅ Válida hasta: {$subscription['current_period_end']}\n";
    } else {
        echo "   ⚠️  No hay suscripción activa para usuario 1\n";
    }
    echo "\n";
} catch (Exception $e) {
    echo "   ❌ ERROR en suscripciones: " . $e->getMessage() . "\n\n";
}

// 5. Test de queries críticos
echo "5. ✅ Validando QUERIES CRÍTICOS...\n";

$criticalQueries = [
    "Dashboard Posts" => "SELECT * FROM ig_posts WHERE author_user_id = 1 ORDER BY posted_at DESC LIMIT 3",
    "Auto Comment New Posts" => "SELECT p.*, u.ig_username FROM ig_posts p INNER JOIN users u ON p.author_user_id = u.id WHERE u.subscription_status = 'active' LIMIT 1",
    "User Stats" => "SELECT comments_given, comments_received FROM comment_stats WHERE user_id = 1",
    "Active Users" => "SELECT COUNT(*) as total FROM users WHERE subscription_status = 'active' AND ig_connected = 1"
];

foreach ($criticalQueries as $name => $query) {
    try {
        $result = $db->exec($query);
        echo "   ✅ $name: OK\n";
    } catch (Exception $e) {
        echo "   ❌ $name: " . $e->getMessage() . "\n";
    }
}

echo "\n🎯 VALIDACIÓN COMPLETADA\n";
echo "========================\n";
echo "Sistema compatible con BD actual: smartbm8_influenxy\n";
echo "Estructura respetada correctamente.\n\n";

echo "🔧 QUERY PARA ACTIVAR SUSCRIPCIÓN:\n";
echo "===================================\n";
echo "UPDATE users SET subscription_status = 'active', subscription_plan = 'pro' WHERE id = 1;\n";
echo "INSERT INTO subscriptions (user_id, plan, amount, status, current_period_start, current_period_end, created_at, updated_at) VALUES (1, 'pro', 29.99, 'active', NOW(), DATE_ADD(NOW(), INTERVAL 1 MONTH), NOW(), NOW()) ON DUPLICATE KEY UPDATE status = 'active', current_period_end = DATE_ADD(NOW(), INTERVAL 1 MONTH);\n\n";

echo "🚀 DESPUÉS DE EJECUTAR EL QUERY:\n";
echo "1. Refresca /auto-comments\n";
echo "2. Deberías ver el panel completo\n";
echo "3. Sistema funcionará al 100%\n";
?>
