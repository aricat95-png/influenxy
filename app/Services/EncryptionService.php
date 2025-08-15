<?php

namespace App\Services;

/**
 * Encryption Service
 * 
 * Handles AES-256-GCM encryption for sensitive data like Instagram credentials
 * Uses APP_KEY from environment for encryption/decryption
 */
class EncryptionService
{
    private string $key;
    private string $method = 'aes-256-gcm';

    public function __construct(string $key)
    {
        if (strlen($key) !== 32) {
            throw new \InvalidArgumentException('Encryption key must be exactly 32 characters long');
        }
        $this->key = $key;
    }

    /**
     * Encrypt data using AES-256-GCM
     */
    public function encrypt(string $data): string
    {
        try {
            // Generate random IV
            $iv = random_bytes(16);
            
            // Encrypt the data
            $encrypted = openssl_encrypt($data, $this->method, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
            
            if ($encrypted === false) {
                throw new \RuntimeException('Encryption failed');
            }
            
            // Combine IV + tag + encrypted data and encode
            return base64_encode($iv . $tag . $encrypted);
            
        } catch (\Exception $e) {
            throw new \RuntimeException('Encryption error: ' . $e->getMessage());
        }
    }

    /**
     * Decrypt data using AES-256-GCM
     */
    public function decrypt(string $encryptedData): string
    {
        try {
            // Decode the data
            $data = base64_decode($encryptedData);
            
            if ($data === false || strlen($data) < 32) {
                throw new \RuntimeException('Invalid encrypted data format');
            }
            
            // Extract components
            $iv = substr($data, 0, 16);
            $tag = substr($data, 16, 16);
            $encrypted = substr($data, 32);
            
            // Decrypt the data
            $decrypted = openssl_decrypt($encrypted, $this->method, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
            
            if ($decrypted === false) {
                throw new \RuntimeException('Decryption failed');
            }
            
            return $decrypted;
            
        } catch (\Exception $e) {
            throw new \RuntimeException('Decryption error: ' . $e->getMessage());
        }
    }

    /**
     * Hash password using bcrypt
     */
    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Verify password against hash
     */
    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Generate secure random token
     */
    public function generateToken(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Generate CSRF token
     */
    public function generateCSRFToken(): string
    {
        $token = $this->generateToken(16);
        
        // Store in session
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_time'] = time();
        
        return $token;
    }

    /**
     * Verify CSRF token
     */
    public function verifyCSRFToken(string $token): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (!isset($_SESSION['csrf_token']) || !isset($_SESSION['csrf_time'])) {
            return false;
        }
        
        // Check token match
        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            return false;
        }
        
        // Check expiration (default 1 hour)
        $ttl = $_ENV['CSRF_TOKEN_TTL'] ?? 3600;
        if (time() - $_SESSION['csrf_time'] > $ttl) {
            unset($_SESSION['csrf_token'], $_SESSION['csrf_time']);
            return false;
        }
        
        return true;
    }

    /**
     * Encrypt Instagram credentials for database storage
     */
    public function encryptInstagramCredentials(string $username, string $password): string
    {
        $credentials = json_encode([
            'username' => $username,
            'password' => $password,
            'timestamp' => time()
        ]);
        
        return $this->encrypt($credentials);
    }

    /**
     * Decrypt Instagram credentials from database
     */
    public function decryptInstagramCredentials(string $encryptedCredentials): array
    {
        $decrypted = $this->decrypt($encryptedCredentials);
        $credentials = json_decode($decrypted, true);
        
        if (!$credentials || !isset($credentials['username']) || !isset($credentials['password'])) {
            throw new \RuntimeException('Invalid credentials format');
        }
        
        return [
            'username' => $credentials['username'],
            'password' => $credentials['password'],
            'timestamp' => $credentials['timestamp'] ?? null
        ];
    }
}
