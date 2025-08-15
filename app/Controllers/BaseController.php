<?php

namespace App\Controllers;

use App\Services\LoggerService;
use App\Services\EncryptionService;

/**
 * Base Controller
 * 
 * Abstract base class for all controllers providing common functionality
 */
abstract class BaseController
{
    protected LoggerService $logger;
    protected EncryptionService $encryption;

    public function __construct()
    {
        // Ensure environment is loaded
        if (!isset($_ENV['APP_KEY'])) {
            require_once __DIR__ . '/../../config/env.php';
        }
        
        $this->logger = LoggerService::getInstance();
        $this->encryption = new EncryptionService($_ENV['APP_KEY']);
    }

    /**
     * Render view with Twig
     */
    protected function render(string $template, array $data = []): string
    {
        $f3 = \Base::instance();
        
        // Initialize Twig if not already done
        if (!$f3->exists('twig')) {
            $loader = new \Twig\Loader\FilesystemLoader($f3->get('UI'));
            $twig = new \Twig\Environment($loader, [
                'cache' => $_ENV['APP_ENV'] === 'production' ? $f3->get('TEMP') . 'twig/' : false,
                'debug' => $_ENV['APP_DEBUG'] === 'true',
                'auto_reload' => $_ENV['APP_ENV'] !== 'production'
            ]);
            
            // Add global variables
            $twig->addGlobal('app_name', $_ENV['APP_NAME'] ?? 'Influenxy');
            $twig->addGlobal('app_url', $_ENV['APP_URL'] ?? 'http://localhost');
            $twig->addGlobal('safe_mode', $_ENV['SAFE_MODE'] === 'true');
            
            // Add current user if logged in
            if (isset($_SESSION['user_id'])) {
                $userModel = new \App\Models\User();
                $user = $userModel->find($_SESSION['user_id']);
                $twig->addGlobal('current_user', $user);
            }
            
            // Add CSRF token
            $twig->addGlobal('csrf_token', $this->encryption->generateCSRFToken());
            
            $f3->set('twig', $twig);
        }
        
        $twig = $f3->get('twig');
        
        // Add global template variables
        $currentUser = $this->getCurrentUser();
        
        $globalData = [
            'current_user' => $currentUser,
            'csrf_token' => $this->encryption->generateCSRFToken(),
            'errors' => $_SESSION['errors'] ?? [],
            'old' => $_SESSION['old'] ?? [],
            'success' => $_SESSION['success'] ?? null
        ];
        
        // Add avatar URL for current user
        if ($currentUser && is_array($currentUser)) {
            $globalData['current_user']['avatar_url'] = \App\Services\AvatarService::getAvatarUrl(
                $currentUser['avatar'] ?? null,
                $currentUser['name'] ?? 'User',
                $currentUser['id'] ?? 0
            );
        }
        
        // Clear flash messages after retrieving them
        unset($_SESSION['errors'], $_SESSION['old'], $_SESSION['success']);
        
        // Merge with provided data (provided data takes precedence)
        $templateData = array_merge($globalData, $data);
        
        return $twig->render($template, $templateData);
    }

    /**
     * Return JSON response
     */
    protected function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data);
    }

    /**
     * Redirect to URL
     */
    protected function redirect(string $url, int $status = 302): void
    {
        http_response_code($status);
        header("Location: {$url}");
        exit;
    }

    /**
     * Get current authenticated user
     */
    protected function getCurrentUser(): ?array
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }

        $userModel = new \App\Models\User();
        return $userModel->findWhere(['id' => $_SESSION['user_id']]);
    }

    /**
     * Require authentication
     */
    protected function requireAuth(): array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $this->getCurrentUser();
        if (!$user) {
            $this->redirect('/login');
        }

        return $user;
    }

    /**
     * Require specific role
     */
    protected function requireRole(string $role): array
    {
        $user = $this->requireAuth();
        
        if ($user['role'] !== $role) {
            $this->error(403, 'Insufficient permissions');
        }

        return $user;
    }

    /**
     * Require active subscription
     */
    protected function requireSubscription(): array
    {
        $user = $this->requireAuth();
        $userModel = new \App\Models\User();
        
        if (!$userModel->hasActiveSubscription($user['id'])) {
            $this->redirect('/subscription?required=1');
        }

        return $user;
    }

    /**
     * Validate CSRF token (supports JSON requests)
     */
    protected function validateCSRF(): void
    {
        $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
        
        // For JSON requests, check the request body
        if (empty($token)) {
            $input = json_decode(file_get_contents('php://input'), true);
            $token = $input['csrf_token'] ?? '';
        }
        
        if (!$this->encryption->verifyCSRFToken($token)) {
            $this->error(403, 'Invalid CSRF token');
        }
    }

    /**
     * Check if request expects JSON response
     */
    protected function isJsonRequest(): bool
    {
        // Check Accept header
        $acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '';
        if (strpos($acceptHeader, 'application/json') !== false) {
            return true;
        }
        
        // Check Content-Type header
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (strpos($contentType, 'application/json') !== false) {
            return true;
        }
        
        // Check for AJAX requests
        $requestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        if (strtolower($requestedWith) === 'xmlhttprequest') {
            return true;
        }
        
        return false;
    }

    /**
     * Sanitize input data
     */
    protected function sanitize(array $data): array
    {
        return array_map(function($value) {
            if (is_string($value)) {
                return trim(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'));
            }
            return $value;
        }, $data);
    }

    /**
     * Validate email
     */
    protected function validateEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validate password strength
     */
    protected function validatePassword(string $password): array
    {
        $errors = [];
        
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long';
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter';
        }
        
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter';
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number';
        }
        
        return $errors;
    }

    /**
     * Handle application errors
     */
    protected function error(int $code, string $message = ''): void
    {
        $f3 = \Base::instance();
        
        $this->logger->error("Application error {$code}: {$message}", [
            'code' => $code,
            'url' => $_SERVER['REQUEST_URI'] ?? '',
            'user_id' => $_SESSION['user_id'] ?? null
        ]);
        
        $f3->error($code, $message);
    }

    /**
     * Log user activity
     */
    protected function logActivity(int $userId, string $action, string $status, ?int $jobId = null, array $details = [], ?string $errorMessage = null): void
    {
        $this->logger->logActivity($userId, $action, $status, $jobId, $details, $errorMessage);
    }

    /**
     * Get request parameters
     */
    protected function getParams(): array
    {
        $f3 = \Base::instance();
        $method = $_SERVER['REQUEST_METHOD'];
        
        if ($method === 'POST') {
            return $this->sanitize($_POST);
        } elseif ($method === 'GET') {
            return $this->sanitize($_GET);
        }
        
        return [];
    }

    /**
     * Check rate limits
     */
    protected function checkRateLimit(int $userId, string $action, int $maxAttempts, int $windowMinutes = 60): bool
    {
        $f3 = \Base::instance();
        $db = $f3->get('DB');
        
        $windowStart = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));
        
        // Clean expired entries
        $db->exec(
            "DELETE FROM user_rate_limits WHERE expires_at < NOW()"
        );
        
        // Check current count
        $result = $db->exec(
            "SELECT count FROM user_rate_limits 
             WHERE user_id = ? AND action_type = ? AND window_start >= ?",
            [$userId, $action, $windowStart]
        );
        
        $currentCount = $result ? $result[0]['count'] : 0;
        
        if ($currentCount >= $maxAttempts) {
            return false;
        }
        
        // Update or insert rate limit record
        $expiresAt = date('Y-m-d H:i:s', time() + ($windowMinutes * 60));
        
        if ($result) {
            $db->exec(
                "UPDATE user_rate_limits SET count = count + 1, expires_at = ? 
                 WHERE user_id = ? AND action_type = ? AND window_start >= ?",
                [$expiresAt, $userId, $action, $windowStart]
            );
        } else {
            $db->exec(
                "INSERT INTO user_rate_limits (user_id, action_type, count, window_start, expires_at) 
                 VALUES (?, ?, 1, NOW(), ?)",
                [$userId, $action, $expiresAt]
            );
        }
        
        return true;
    }
}
