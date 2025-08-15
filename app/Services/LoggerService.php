<?php

namespace App\Services;

use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Formatter\LineFormatter;

/**
 * Logger Service
 * 
 * Centralized logging service using Monolog
 * Handles application logging with rotation and proper formatting
 */
class LoggerService
{
    private static $instance = null;
    private Logger $logger;

    private function __construct()
    {
        $this->logger = new Logger('influenxy');
        
        // Configure log level from environment
        $logLevel = $_ENV['LOG_LEVEL'] ?? 'info';
        $level = match(strtolower($logLevel)) {
            'debug' => Logger::DEBUG,
            'info' => Logger::INFO,
            'notice' => Logger::NOTICE,
            'warning' => Logger::WARNING,
            'error' => Logger::ERROR,
            'critical' => Logger::CRITICAL,
            'alert' => Logger::ALERT,
            'emergency' => Logger::EMERGENCY,
            default => Logger::INFO
        };

        // File handler with rotation
        $logFile = $_ENV['LOG_FILE'] ?? 'logs/app.log';
        $fileHandler = new RotatingFileHandler($logFile, 0, $level);
        
        // Custom formatter
        $formatter = new LineFormatter(
            "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n",
            'Y-m-d H:i:s'
        );
        $fileHandler->setFormatter($formatter);
        
        $this->logger->pushHandler($fileHandler);

        // Console handler for debug mode
        if ($_ENV['APP_DEBUG'] === 'true') {
            $consoleHandler = new StreamHandler('php://stdout', Logger::DEBUG);
            $consoleHandler->setFormatter($formatter);
            $this->logger->pushHandler($consoleHandler);
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function debug(string $message, array $context = []): void
    {
        $this->logger->debug($message, $this->sanitizeContext($context));
    }

    public function info(string $message, array $context = []): void
    {
        $this->logger->info($message, $this->sanitizeContext($context));
    }

    public function notice(string $message, array $context = []): void
    {
        $this->logger->notice($message, $this->sanitizeContext($context));
    }

    public function warning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $this->sanitizeContext($context));
    }

    public function error(string $message, array $context = []): void
    {
        $this->logger->error($message, $this->sanitizeContext($context));
    }

    public function critical(string $message, array $context = []): void
    {
        $this->logger->critical($message, $this->sanitizeContext($context));
    }

    public function alert(string $message, array $context = []): void
    {
        $this->logger->alert($message, $this->sanitizeContext($context));
    }

    public function emergency(string $message, array $context = []): void
    {
        $this->logger->emergency($message, $this->sanitizeContext($context));
    }

    /**
     * Sanitize context to remove sensitive information
     */
    private function sanitizeContext(array $context): array
    {
        $sensitiveKeys = [
            'password', 'pass', 'token', 'secret', 'key', 'auth',
            'ig_pass', 'ig_password', 'stripe_key', 'rapidapi_key'
        ];

        array_walk_recursive($context, function (&$value, $key) use ($sensitiveKeys) {
            foreach ($sensitiveKeys as $sensitiveKey) {
                if (stripos($key, $sensitiveKey) !== false) {
                    $value = '[REDACTED]';
                    break;
                }
            }
        });

        return $context;
    }

    /**
     * Log activity to database
     */
    public function logActivity(int $userId, string $action, string $status, ?int $jobId = null, array $details = [], ?string $errorMessage = null): void
    {
        try {
            $f3 = \Base::instance();
            $db = $f3->get('DB');
            
            $db->exec(
                'INSERT INTO activity_logs (user_id, job_id, action, status, ip_address, user_agent, details, error_message) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    $jobId,
                    $action,
                    $status,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    $_SERVER['HTTP_USER_AGENT'] ?? null,
                    json_encode($details),
                    $errorMessage
                ]
            );
            
            $this->info("Activity logged for user {$userId}: {$action} - {$status}", [
                'user_id' => $userId,
                'action' => $action,
                'status' => $status,
                'details' => $details
            ]);
            
        } catch (\Exception $e) {
            $this->error('Failed to log activity to database: ' . $e->getMessage(), [
                'user_id' => $userId,
                'action' => $action,
                'status' => $status
            ]);
        }
    }
}
