<?php

namespace App\Controllers;

use App\Models\User;

/**
 * Authentication Controller
 * 
 * Handles user authentication, registration, and password management
 */
class AuthController extends BaseController
{
    private User $userModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
    }

    /**
     * Login page and handler
     * GET|POST /login
     */
    public function login(\Base $f3): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // If already logged in, redirect to dashboard
        if (isset($_SESSION['user_id'])) {
            $this->redirect('/dashboard');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleLogin();
        } else {
            echo $this->render('auth/login.twig', [
                'title' => 'Login - ' . $_ENV['APP_NAME'],
                'current_user' => null // Explicitly set to null for guest pages
            ]);
        }
    }

    /**
     * Registration page and handler
     * GET|POST /signup
     */
    public function signup(\Base $f3): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // If already logged in, redirect to dashboard
        if (isset($_SESSION['user_id'])) {
            $this->redirect('/dashboard');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleSignup();
        } else {
            echo $this->render('auth/signup.twig', [
                'title' => 'Sign Up - ' . $_ENV['APP_NAME'],
                'current_user' => null // Explicitly set to null for guest pages
            ]);
        }
    }

    /**
     * Logout handler
     * GET /logout
     */
    public function logout(\Base $f3): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $userId = $_SESSION['user_id'] ?? null;

        // Log activity
        if ($userId) {
            $this->logActivity($userId, 'logout', 'success');
        }

        // Destroy session
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();

        $this->redirect('/login?logout=1');
    }

    /**
     * Password reset request
     * GET|POST /password/reset
     */
    public function resetPassword(\Base $f3): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePasswordResetRequest();
        } else {
            echo $this->render('auth/reset-password.twig', [
                'title' => 'Reset Password - ' . $_ENV['APP_NAME']
            ]);
        }
    }

    /**
     * Password reset confirmation
     * GET|POST /password/reset/@token
     */
    public function resetPasswordConfirm(\Base $f3, array $params): void
    {
        $token = $params['token'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePasswordReset($token);
        } else {
            // Validate token
            if (!$this->isValidResetToken($token)) {
                echo $this->render('auth/reset-invalid.twig', [
                    'title' => 'Invalid Reset Link - ' . $_ENV['APP_NAME']
                ]);
                return;
            }

            echo $this->render('auth/reset-confirm.twig', [
                'title' => 'Set New Password - ' . $_ENV['APP_NAME'],
                'token' => $token
            ]);
        }
    }

    /**
     * Handle login form submission
     */
    private function handleLogin(): void
    {
        try {
            $data = $this->getParams();
            $email = $data['email'] ?? '';
            $password = $data['password'] ?? '';
            $remember = isset($data['remember']);

            // Validate CSRF
            $this->validateCSRF();

            // Validate input
            if (empty($email) || empty($password)) {
                throw new \RuntimeException('Por favor, completa todos los campos requeridos.');
            }

            // Try to find user by email or instagram username
            $user = null;
            
            // First try by email if it looks like an email
            if ($this->validateEmail($email)) {
                $user = $this->userModel->findByEmailWithPassword($email);
            }
            
            // If not found and not an email format, try by name (username)
            if (!$user && !$this->validateEmail($email)) {
                $user = $this->userModel->findByNameWithPassword($email);
            }
            
            // If still not found and it looked like email, try as name anyway
            if (!$user && $this->validateEmail($email)) {
                $user = $this->userModel->findByNameWithPassword($email);
            }
            
            if (!$user) {
                throw new \RuntimeException('Email o username no encontrado en nuestro sistema.');
            }

            // Check account status
            if ($user['status'] !== 'active') {
                throw new \RuntimeException('Tu cuenta está suspendida o inactiva. Contacta soporte.');
            }

            // Verify password directly (since we have it from findByEmailWithPassword)
            if (!password_verify($password, $user['password'])) {
                // Log failed attempt
                $this->logActivity($user['id'], 'login', 'failed', null, [], 'Invalid password');
                throw new \RuntimeException('La contraseña ingresada es incorrecta.');
            }

            // Check rate limiting
            if (!$this->checkRateLimit($user['id'], 'login_attempt', 5, 60)) {
                throw new \RuntimeException('Demasiados intentos de login. Intenta de nuevo en unos minutos.');
            }

            // Successful login
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_name'] = $user['name'];

            // Set remember me cookie if requested
            if ($remember) {
                $token = $this->encryption->generateToken();
                setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', true, true);
                // TODO: Store token in database for validation
            }

            // Update last activity
            $this->userModel->updateLastActivity($user['id']);

            // Log successful login
            $this->logActivity($user['id'], 'login', 'success');

            // Redirect based on role
            $redirectUrl = $user['role'] === 'admin' ? '/admin' : '/dashboard';
            $this->redirect($redirectUrl);

        } catch (\Exception $e) {
            $this->logger->warning('Login attempt failed', [
                'email' => $email ?? 'unknown',
                'error' => $e->getMessage(),
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);

            // Set error message and old input
            $_SESSION['errors'] = [$e->getMessage()];
            $_SESSION['old'] = ['email' => $email ?? ''];

            // Render login page with error
            echo $this->render('auth/login.twig', [
                'title' => 'Login - ' . $_ENV['APP_NAME'],
                'current_user' => null
            ]);
        }
    }

    /**
     * Handle signup form submission
     */
    private function handleSignup(): void
    {
        try {
            $data = $this->sanitize($this->getParams());

            // Validate CSRF
            $this->validateCSRF();

            // Required fields
            $requiredFields = ['name', 'email', 'password', 'password_confirm', 'gender', 'phone'];
            foreach ($requiredFields as $field) {
                if (empty($data[$field])) {
                    throw new \RuntimeException("Field '{$field}' is required");
                }
            }

            // Validate email
            if (!$this->validateEmail($data['email'])) {
                throw new \RuntimeException('Invalid email format');
            }

            // Check if email exists
            if ($this->userModel->findByEmail($data['email'])) {
                throw new \RuntimeException('Email address is already registered');
            }

            // Validate password
            if ($data['password'] !== $data['password_confirm']) {
                throw new \RuntimeException('Passwords do not match');
            }

            $passwordErrors = $this->validatePassword($data['password']);
            if (!empty($passwordErrors)) {
                throw new \RuntimeException(implode('. ', $passwordErrors));
            }

            // Validate phone format (basic)
            if (!preg_match('/^\+?[1-9]\d{1,14}$/', str_replace([' ', '-', '(', ')'], '', $data['phone']))) {
                throw new \RuntimeException('Invalid phone number format');
            }

            // Create user
            $userData = [
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'], // Will be hashed in createUser method
                'role' => 'user',
                'phone' => $data['phone'],
                'gender' => $data['gender'],
                'country' => $data['country'] ?? null,
                'language' => $data['language'] ?? 'es',
                'status' => 'active',
                'email_verified_at' => date('Y-m-d H:i:s') // Auto-verify for now
            ];

            $user = $this->userModel->createUser($userData);

            // Auto-login after registration
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_name'] = $user['name'];

            // Log successful registration
            $this->logActivity($user['id'], 'signup', 'success');

            $this->logger->info('New user registered', [
                'user_id' => $user['id'],
                'email' => $user['email'],
                'phone' => $user['phone']
            ]);

            // Check if request expects JSON response
            if ($this->isJsonRequest()) {
                $this->json([
                    'success' => true,
                    'message' => 'Account created successfully!',
                    'redirect' => '/dashboard'
                ]);
            } else {
                // Standard form submission - redirect to dashboard
                $_SESSION['success'] = 'Account created successfully! Welcome to Influenxy!';
                $this->redirect('/dashboard');
            }

        } catch (\Exception $e) {
            $this->logger->warning('Registration failed', [
                'email' => $data['email'] ?? 'unknown',
                'error' => $e->getMessage(),
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);

            // Check if request expects JSON response
            if ($this->isJsonRequest()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 400);
            } else {
                // Standard form submission - show error on same page
                $_SESSION['errors'] = [$e->getMessage()];
                $_SESSION['old'] = $data;
                $this->redirect('/signup');
            }
        }
    }

    /**
     * Handle password reset request
     */
    private function handlePasswordResetRequest(): void
    {
        try {
            $data = $this->getParams();
            $email = $data['email'] ?? '';

            // Validate CSRF
            $this->validateCSRF();

            if (empty($email) || !$this->validateEmail($email)) {
                throw new \RuntimeException('Valid email address is required');
            }

            // Find user
            $user = $this->userModel->findByEmail($email);
            if (!$user) {
                // Don't reveal if email exists or not
                $this->json([
                    'success' => true,
                    'message' => 'If the email exists, you will receive reset instructions.'
                ]);
                return;
            }

            // Generate reset token
            $token = $this->encryption->generateToken();
            $expiresAt = date('Y-m-d H:i:s', time() + 3600); // 1 hour

            // Store token in database
            $f3 = \Base::instance();
            $db = $f3->get('DB');
            
            $db->exec(
                "INSERT INTO password_reset_tokens (email, token, expires_at) VALUES (?, ?, ?)",
                [$email, $token, $expiresAt]
            );

            // TODO: Send email with reset link
            // For now, just log the token (in production, send email)
            $this->logger->info('Password reset requested', [
                'email' => $email,
                'token' => $token // Remove in production
            ]);

            $this->json([
                'success' => true,
                'message' => 'Password reset instructions sent to your email.',
                'reset_link' => $_ENV['APP_URL'] . "/password/reset/{$token}" // Remove in production
            ]);

        } catch (\Exception $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Handle password reset with token
     */
    private function handlePasswordReset(string $token): void
    {
        try {
            $data = $this->getParams();
            $password = $data['password'] ?? '';
            $passwordConfirm = $data['password_confirm'] ?? '';

            // Validate CSRF
            $this->validateCSRF();

            // Validate token
            if (!$this->isValidResetToken($token)) {
                throw new \RuntimeException('Invalid or expired reset token');
            }

            // Validate password
            if (empty($password) || $password !== $passwordConfirm) {
                throw new \RuntimeException('Passwords do not match');
            }

            $passwordErrors = $this->validatePassword($password);
            if (!empty($passwordErrors)) {
                throw new \RuntimeException(implode('. ', $passwordErrors));
            }

            // Get email from token
            $f3 = \Base::instance();
            $db = $f3->get('DB');
            
            $tokenData = $db->exec(
                "SELECT email FROM password_reset_tokens WHERE token = ? AND used_at IS NULL AND expires_at > NOW()",
                [$token]
            );

            if (empty($tokenData)) {
                throw new \RuntimeException('Invalid or expired reset token');
            }

            $email = $tokenData[0]['email'];

            // Find user and update password
            $user = $this->userModel->findByEmail($email);
            if (!$user) {
                throw new \RuntimeException('User not found');
            }

            // Update password
            if (!$this->userModel->updatePassword($user['id'], $password)) {
                throw new \RuntimeException('Failed to update password');
            }

            // Mark token as used
            $db->exec(
                "UPDATE password_reset_tokens SET used_at = NOW() WHERE token = ?",
                [$token]
            );

            // Log activity
            $this->logActivity($user['id'], 'password_reset', 'success');

            $this->json([
                'success' => true,
                'message' => 'Password updated successfully. You can now log in.',
                'redirect' => '/login'
            ]);

        } catch (\Exception $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Validate password reset token
     */
    private function isValidResetToken(string $token): bool
    {
        $f3 = \Base::instance();
        $db = $f3->get('DB');
        
        $result = $db->exec(
            "SELECT COUNT(*) as count FROM password_reset_tokens 
             WHERE token = ? AND used_at IS NULL AND expires_at > NOW()",
            [$token]
        );

        return $result && $result[0]['count'] > 0;
    }
}
