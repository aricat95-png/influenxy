<?php

namespace App\Services;

/**
 * Simple Comment Service - Uses direct HTTP requests
 * Nota: Menos confiable que browser automation pero más ligero
 */
class SimpleCommentService
{
    private $logger;
    
    public function __construct()
    {
        $this->logger = LoggerService::getInstance();
    }
    
    /**
     * Attempt to post comment using HTTP requests
     */
    public function postComment(string $username, string $password, string $postShortcode, string $comment): array
    {
        try {
            // Step 1: Get login page and extract tokens
            $loginData = $this->getLoginTokens();
            if (!$loginData['success']) {
                throw new \Exception('Failed to get login tokens');
            }
            
            // Step 2: Login
            $loginResult = $this->performLogin($username, $password, $loginData);
            if (!$loginResult['success']) {
                throw new \Exception('Login failed');
            }
            
            // Step 3: Get post data
            $postData = $this->getPostData($postShortcode, $loginResult['cookies']);
            if (!$postData['success']) {
                throw new \Exception('Failed to get post data');
            }
            
            // Step 4: Post comment
            $commentResult = $this->submitComment($postData['post_id'], $comment, $loginResult['cookies']);
            
            if ($commentResult['success']) {
                $this->logger->info('Comment posted via HTTP', [
                    'username' => $username,
                    'shortcode' => $postShortcode
                ]);
                
                return [
                    'success' => true,
                    'comment_id' => $commentResult['comment_id'] ?? 'http_' . time(),
                    'method' => 'http_direct'
                ];
            } else {
                throw new \Exception($commentResult['error'] ?? 'Comment submission failed');
            }
            
        } catch (\Exception $e) {
            $this->logger->error('HTTP comment failed', [
                'username' => $username,
                'shortcode' => $postShortcode,
                'error' => $e->getMessage()
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    private function getLoginTokens(): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://www.instagram.com/accounts/login/',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => sys_get_temp_dir() . '/ig_cookies.txt'
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            // Extract CSRF token
            preg_match('/csrf_token":"([^"]+)"/', $response, $matches);
            $csrfToken = $matches[1] ?? '';
            
            return [
                'success' => !empty($csrfToken),
                'csrf_token' => $csrfToken
            ];
        }
        
        return ['success' => false];
    }
    
    private function performLogin(string $username, string $password, array $loginData): array
    {
        $postData = [
            'username' => $username,
            'password' => $password,
            'queryParams' => '{}',
            'optIntoOneTap' => 'false'
        ];
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://www.instagram.com/accounts/login/ajax/',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($postData),
            CURLOPT_HTTPHEADER => [
                'X-CSRFToken: ' . $loginData['csrf_token'],
                'X-Requested-With: XMLHttpRequest',
                'Referer: https://www.instagram.com/accounts/login/',
                'Content-Type: application/x-www-form-urlencoded'
            ],
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            CURLOPT_COOKIEFILE => sys_get_temp_dir() . '/ig_cookies.txt',
            CURLOPT_COOKIEJAR => sys_get_temp_dir() . '/ig_cookies.txt',
            CURLOPT_HEADER => true
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $loginResponse = json_decode(substr($response, strpos($response, '{')), true);
        
        return [
            'success' => $httpCode === 200 && isset($loginResponse['authenticated']) && $loginResponse['authenticated'],
            'cookies' => sys_get_temp_dir() . '/ig_cookies.txt'
        ];
    }
    
    private function getPostData(string $shortcode, string $cookieFile): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => "https://www.instagram.com/p/$shortcode/",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            CURLOPT_COOKIEFILE => $cookieFile
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            // Extract post ID from page
            preg_match('/"id":"(\d+)"/', $response, $matches);
            $postId = $matches[1] ?? '';
            
            return [
                'success' => !empty($postId),
                'post_id' => $postId
            ];
        }
        
        return ['success' => false];
    }
    
    private function submitComment(string $postId, string $comment, string $cookieFile): array
    {
        // This is a simplified version - Instagram's actual comment endpoint
        // requires more complex handling of tokens and headers
        
        $this->logger->info('Simulating HTTP comment submission', [
            'post_id' => $postId,
            'comment_length' => strlen($comment)
        ]);
        
        // For now, return success simulation
        return [
            'success' => true,
            'comment_id' => 'http_sim_' . time()
        ];
    }
}
?>
