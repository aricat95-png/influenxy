<?php
/**
 * Worker de Comentarios Automáticos
 * 
 * Ejecuta comentarios programados usando las cuentas de usuarios registrados
 * Este worker debe ejecutarse cada 5-10 minutos para procesar la cola
 */

// Cargar dependencias
require_once __DIR__ . '/../../vendor/autoload.php';

// Inicializar Fat-Free Framework
$f3 = \Base::instance();

// Load environment
try {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
    $dotenv->load();
} catch (\Exception $e) {
    // Fallback to direct .env file loading
    $envFile = __DIR__ . '/../../.env';
    if (file_exists($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $_ENV[trim($key)] = trim($value);
            }
        }
    } else {
        die("ERROR: No se encontró .env en: $envFile\n");
    }
}

// Configurar autoload para el app
$f3->set('AUTOLOAD', __DIR__ . '/../../app/');

// Configurar base de datos
$f3->set('DB', new \DB\SQL(
    'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=' . ($_ENV['DB_CHARSET'] ?? 'utf8mb4'),
    $_ENV['DB_USER'],
    $_ENV['DB_PASS'],
    [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        \PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4'
    ]
));

use App\Services\AutoCommentService;
use App\Services\LoggerService;

class AutoCommentWorker 
{
    private AutoCommentService $autoCommentService;
    private LoggerService $logger;
    private int $startTime;

    public function __construct()
    {
        $this->autoCommentService = new AutoCommentService();
        $this->logger = LoggerService::getInstance();
        $this->startTime = time();
        
        echo "🤖 AUTO COMMENT WORKER INICIADO\n";
        echo "⏰ " . date('Y-m-d H:i:s') . "\n\n";
    }

    /**
     * Ejecutar el worker principal
     */
    public function run(): void
    {
        try {
            // 1. Procesar posts nuevos para comentarios
            echo "📥 Procesando posts nuevos...\n";
            $processResult = $this->autoCommentService->processNewPosts();
            
            if (isset($processResult['error'])) {
                echo "❌ Error procesando posts: " . $processResult['error'] . "\n";
            } else {
                echo "✅ Posts procesados: {$processResult['processed']}\n";
                echo "📝 Comentarios programados: {$processResult['scheduled']}\n";
            }

            // 2. Ejecutar comentarios programados
            echo "\n🚀 Ejecutando comentarios programados...\n";
            $executeResult = $this->autoCommentService->executeScheduledComments();
            
            if (isset($executeResult['error'])) {
                echo "❌ Error ejecutando comentarios: " . $executeResult['error'] . "\n";
            } else {
                echo "✅ Comentarios ejecutados: {$executeResult['executed']}\n";
                if (isset($executeResult['failed']) && $executeResult['failed'] > 0) {
                    echo "⚠️ Comentarios fallidos: {$executeResult['failed']}\n";
                }
            }

            // 3. Mostrar estadísticas
            echo "\n📊 Estadísticas del sistema:\n";
            try {
                $stats = $this->autoCommentService->getAutoCommentStats();
            } catch (\Exception $e) {
                echo "❌ Error obteniendo estadísticas: " . $e->getMessage() . "\n";
                $stats = null;
            }
            
            if ($stats) {
                echo "┌─────────────────────────────────────┐\n";
                echo "│ 📈 ESTADÍSTICAS DIARIAS             │\n";
                echo "├─────────────────────────────────────┤\n";
                echo "│ Programados hoy: " . str_pad($stats['today_scheduled'] ?? 0, 18) . "│\n";
                echo "│ Ejecutados hoy:  " . str_pad($stats['today_executed'] ?? 0, 18) . "│\n";
                echo "│ Fallidos hoy:    " . str_pad($stats['today_failed'] ?? 0, 18) . "│\n";
                echo "│ Usuarios activos:" . str_pad($stats['active_accounts'] ?? 0, 17) . "│\n";
                echo "│ Cola pendiente:  " . str_pad($stats['queue_pending'] ?? 0, 18) . "│\n";
                echo "└─────────────────────────────────────┘\n";
            } else {
                echo "⚠️ No se pudieron obtener estadísticas\n";
            }

            // 4. Log del resultado
            $this->logger->info('Auto comment worker completed', [
                'execution_time' => time() - $this->startTime,
                'posts_processed' => $processResult['processed'] ?? 0,
                'comments_scheduled' => $processResult['scheduled'] ?? 0,
                'comments_executed' => $executeResult['executed'] ?? 0,
                'comments_failed' => $executeResult['failed'] ?? 0
            ]);

            echo "\n✅ Worker completado en " . (time() - $this->startTime) . " segundos\n";

        } catch (\Exception $e) {
            echo "💥 ERROR CRÍTICO: " . $e->getMessage() . "\n";
            echo "📍 Stack trace:\n" . $e->getTraceAsString() . "\n";
            
            $this->logger->error('Auto comment worker failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    /**
     * Ejecutar limpieza de datos antiguos
     */
    public function cleanup(): void
    {
        echo "\n🧹 Iniciando limpieza de datos antiguos...\n";
        
        try {
            $f3 = \Base::instance();
            $db = $f3->get('DB');
            
            // Limpiar jobs antiguos completados (más de 7 días)
            $sql = "DELETE FROM auto_comment_jobs 
                    WHERE status IN ('completed', 'failed') 
                    AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)";
            $result = $db->exec($sql);
            echo "🗑️ Jobs antiguos eliminados: " . $db->count() . "\n";
            
            // Cancelar jobs muy viejos que nunca se ejecutaron
            $sql = "UPDATE auto_comment_jobs 
                    SET status = 'cancelled' 
                    WHERE status = 'scheduled' 
                    AND scheduled_at < DATE_SUB(NOW(), INTERVAL 2 DAY)";
            $result = $db->exec($sql);
            echo "❌ Jobs expirados cancelados: " . $db->count() . "\n";
            
            echo "✅ Limpieza completada\n";
            
        } catch (\Exception $e) {
            echo "❌ Error en limpieza: " . $e->getMessage() . "\n";
            $this->logger->error('Cleanup failed: ' . $e->getMessage());
        }
    }

    /**
     * Mostrar ayuda de uso
     */
    public static function showHelp(): void
    {
        echo "🤖 AUTO COMMENT WORKER\n";
        echo "=======================\n\n";
        echo "Uso: php auto_comment_executor.php [comando]\n\n";
        echo "Comandos disponibles:\n";
        echo "  run      - Ejecutar worker principal (procesar + ejecutar)\n";
        echo "  process  - Solo procesar posts nuevos\n";
        echo "  execute  - Solo ejecutar comentarios programados\n";
        echo "  stats    - Mostrar estadísticas del sistema\n";
        echo "  cleanup  - Limpiar datos antiguos\n";
        echo "  help     - Mostrar esta ayuda\n\n";
        echo "Ejemplos:\n";
        echo "  php auto_comment_executor.php run\n";
        echo "  php auto_comment_executor.php stats\n";
        echo "  php auto_comment_executor.php cleanup\n\n";
    }
}

// Ejecutar worker basado en argumentos de línea de comandos
if (isset($_SERVER['REQUEST_METHOD'])) {
    // Llamado desde web - ejecutar worker completo
    $worker = new AutoCommentWorker();
    $worker->run();
} else {
    // Llamado desde línea de comandos
    $command = $argv[1] ?? 'help';
    $worker = new AutoCommentWorker();
    
    switch ($command) {
        case 'run':
            $worker->run();
            break;
            
        case 'process':
            echo "📥 Procesando solo posts nuevos...\n";
            $result = $worker->autoCommentService->processNewPosts();
            print_r($result);
            break;
            
        case 'execute':
            echo "🚀 Ejecutando solo comentarios programados...\n";
            $result = $worker->autoCommentService->executeScheduledComments();
            print_r($result);
            break;
            
        case 'stats':
            echo "📊 Estadísticas del sistema automático:\n";
            $stats = $worker->autoCommentService->getAutoCommentStats();
            print_r($stats);
            break;
            
        case 'cleanup':
            $worker->cleanup();
            break;
            
        case 'help':
        default:
            AutoCommentWorker::showHelp();
            break;
    }
}
