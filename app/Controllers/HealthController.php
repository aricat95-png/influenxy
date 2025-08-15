<?php

namespace App\Controllers;

/**
 * Health Controller
 * 
 * Provides health check endpoints for monitoring and deployment verification
 */
class HealthController extends BaseController
{
    /**
     * Basic health check endpoint
     * GET /healthz
     */
    public function healthz(\Base $f3): void
    {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
    }

    /**
     * Comprehensive self-test endpoint
     * GET /selftest
     */
    public function selftest(\Base $f3): void
    {
        $results = [
            'ok' => true,
            'timestamp' => date('c'),
            'checks' => []
        ];

        try {
            // Database connectivity test
            $dbResult = $this->testDatabase($f3);
            $results['checks']['database'] = $dbResult;
            if (!$dbResult['ok']) {
                $results['ok'] = false;
            }

            // Environment variables test
            $envResult = $this->testEnvironmentVariables();
            $results['checks']['environment'] = $envResult;
            if (!$envResult['ok']) {
                $results['ok'] = false;
            }

            // Instagram API test
            $igResult = $this->testInstagramAPI($f3);
            $results['checks']['instagram_api'] = $igResult;
            // Don't fail overall health if Instagram API is down in safe mode
            if (!$igResult['ok'] && $_ENV['SAFE_MODE'] !== 'true') {
                $results['ok'] = false;
            }

            // File system permissions test
            $fsResult = $this->testFileSystemPermissions();
            $results['checks']['filesystem'] = $fsResult;
            if (!$fsResult['ok']) {
                $results['ok'] = false;
            }

            // Logger test
            $logResult = $this->testLogger($f3);
            $results['checks']['logger'] = $logResult;
            if (!$logResult['ok']) {
                $results['ok'] = false;
            }

        } catch (\Exception $e) {
            $results['ok'] = false;
            $results['error'] = $e->getMessage();
        }

        header('Content-Type: application/json');
        http_response_code($results['ok'] ? 200 : 503);
        echo json_encode($results, JSON_PRETTY_PRINT);
    }

    /**
     * Test database connectivity
     */
    private function testDatabase(\Base $f3): array
    {
        try {
            $db = $f3->get('DB');
            
            if (!$db) {
                return [
                    'ok' => false,
                    'message' => 'Database connection not initialized'
                ];
            }

            // Test basic query
            $result = $db->exec('SELECT 1 as test');
            
            if (!$result || $result[0]['test'] != 1) {
                return [
                    'ok' => false,
                    'message' => 'Database query failed'
                ];
            }

            // Test table existence
            $tables = $db->exec("SHOW TABLES LIKE 'users'");
            if (empty($tables)) {
                return [
                    'ok' => false,
                    'message' => 'Required tables not found'
                ];
            }

            return [
                'ok' => true,
                'message' => 'Database connection successful'
            ];

        } catch (\Exception $e) {
            return [
                'ok' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Test environment variables
     */
    private function testEnvironmentVariables(): array
    {
        $required = [
            'APP_NAME',
            'APP_KEY',
            'DB_HOST',
            'DB_NAME',
            'DB_USER',
            'DB_PASS'
        ];

        $missing = [];
        foreach ($required as $var) {
            if (empty($_ENV[$var])) {
                $missing[] = $var;
            }
        }

        $optional = [
            'RAPIDAPI_KEY',
            'STRIPE_SECRET_KEY',
            'SAFE_MODE'
        ];

        $warnings = [];
        foreach ($optional as $var) {
            if (empty($_ENV[$var])) {
                $warnings[] = $var;
            }
        }

        return [
            'ok' => empty($missing),
            'message' => empty($missing) ? 'All required environment variables present' : 'Missing required variables',
            'missing_required' => $missing,
            'missing_optional' => $warnings
        ];
    }

    /**
     * Test Instagram API connectivity
     */
    private function testInstagramAPI(\Base $f3): array
    {
        try {
            $instagram = new \App\Services\InstagramService();
            
            if (!$instagram) {
                return [
                    'ok' => false,
                    'message' => 'Instagram service not initialized'
                ];
            }

            $isAvailable = $instagram->isApiAvailable();
            
            return [
                'ok' => $isAvailable,
                'message' => $isAvailable ? 'Instagram API available' : 'Instagram API unavailable',
                'safe_mode' => $_ENV['SAFE_MODE'] === 'true'
            ];

        } catch (\Exception $e) {
            return [
                'ok' => false,
                'message' => 'Instagram API error: ' . $e->getMessage(),
                'safe_mode' => $_ENV['SAFE_MODE'] === 'true'
            ];
        }
    }

    /**
     * Test file system permissions
     */
    private function testFileSystemPermissions(): array
    {
        $directories = ['logs', 'tmp', 'public/uploads'];
        $issues = [];

        foreach ($directories as $dir) {
            if (!is_dir($dir)) {
                $issues[] = "Directory '{$dir}' does not exist";
                continue;
            }

            if (!is_writable($dir)) {
                $issues[] = "Directory '{$dir}' is not writable";
            }
        }

        return [
            'ok' => empty($issues),
            'message' => empty($issues) ? 'All directories have correct permissions' : 'Permission issues found',
            'issues' => $issues
        ];
    }

    /**
     * Test logger functionality
     */
    private function testLogger(\Base $f3): array
    {
        try {
            $logger = $f3->get('logger');
            
            if (!$logger) {
                return [
                    'ok' => false,
                    'message' => 'Logger service not initialized'
                ];
            }

            // Test log write
            $logger->info('Health check test log entry');
            
            return [
                'ok' => true,
                'message' => 'Logger functional'
            ];

        } catch (\Exception $e) {
            return [
                'ok' => false,
                'message' => 'Logger error: ' . $e->getMessage()
            ];
        }
    }
}
