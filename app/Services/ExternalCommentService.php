<?php

namespace App\Services;

/**
 * External Comment Service - Uses third-party automation services
 */
class ExternalCommentService
{
    private $logger;
    private $apiKey;
    private $baseUrl;
    
    public function __construct()
    {
        $this->logger = LoggerService::getInstance();
        // Usar servicios como ScrapingBee, Browserless.io, etc.
        $this->apiKey = $_ENV['BROWSERLESS_API_KEY'] ?? '';
        $this->baseUrl = 'https://chrome.browserless.io';
    }
    
    /**
     * Post comment using external browser automation service
     */
    public function postComment(string $username, string $password, string $postUrl, string $comment): array
    {
        try {
            $script = $this->createCommentScript($username, $password, $postUrl, $comment);
            
            $payload = [
                'code' => $script,
                'context' => [
                    'username' => $username,
                    'postUrl' => $postUrl,
                    'comment' => $comment
                ]
            ];
            
            $response = $this->makeRequest('/content', $payload);
            
            if ($response['success']) {
                $this->logger->info('Comment posted via external service', [
                    'username' => $username,
                    'post_url' => $postUrl
                ]);
                
                return [
                    'success' => true,
                    'comment_id' => 'ext_' . time(),
                    'method' => 'external_service'
                ];
            } else {
                throw new \Exception($response['error'] ?? 'External service failed');
            }
            
        } catch (\Exception $e) {
            $this->logger->error('External comment service failed', [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    private function createCommentScript(string $username, string $password, string $postUrl, string $comment): string
    {
        return "
module.exports = async (context) => {
    const { page } = context;
    
    try {
        // Set user agent
        await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        
        // Go to Instagram login
        await page.goto('https://www.instagram.com/accounts/login/');
        await page.waitForSelector('input[name=\"username\"]', { timeout: 10000 });
        
        // Login
        await page.type('input[name=\"username\"]', '$username');
        await page.type('input[name=\"password\"]', '$password');
        await page.click('button[type=\"submit\"]');
        
        await page.waitForNavigation({ waitUntil: 'networkidle0' });
        
        // Go to post
        await page.goto('$postUrl');
        await page.waitForSelector('article');
        
        // Comment
        const commentField = 'textarea[aria-label*=\"comment\"]';
        await page.waitForSelector(commentField);
        await page.click(commentField);
        await page.type(commentField, '$comment');
        await page.keyboard.press('Enter');
        
        await page.waitForTimeout(3000);
        
        return { success: true };
        
    } catch (error) {
        return { success: false, error: error.message };
    }
};
";
    }
    
    private function makeRequest(string $endpoint, array $data): array
    {
        $url = $this->baseUrl . $endpoint . '?token=' . $this->apiKey;
        
        $options = [
            'http' => [
                'header' => "Content-type: application/json\r\n",
                'method' => 'POST',
                'content' => json_encode($data)
            ]
        ];
        
        $context = stream_context_create($options);
        $result = file_get_contents($url, false, $context);
        
        return json_decode($result, true) ?? ['success' => false, 'error' => 'Invalid response'];
    }
}
?>
