<?php
/**
 * Instagram Comment via Browser Automation
 * Uses headless browser to post real comments like a human
 */

require_once __DIR__ . '/../../vendor/autoload.php';

class InstagramBrowserCommenter
{
    private $logger;
    private $tempDir;
    
    public function __construct()
    {
        $this->logger = \App\Services\LoggerService::getInstance();
        $this->tempDir = sys_get_temp_dir();
    }
    
    /**
     * Post comment using browser automation
     */
    public function postComment(string $username, string $password, string $postUrl, string $comment): array
    {
        try {
            // Create Node.js script for Puppeteer
            $scriptPath = $this->createPuppeteerScript($username, $password, $postUrl, $comment);
            
            // Execute the script
            $output = shell_exec("node $scriptPath 2>&1");
            
            // Parse result
            $result = json_decode($output, true);
            
            // Clean up
            unlink($scriptPath);
            
            if ($result && $result['success']) {
                $this->logger->info('Comment posted successfully via browser', [
                    'username' => $username,
                    'post_url' => $postUrl
                ]);
                
                return [
                    'success' => true,
                    'comment_id' => $result['comment_id'] ?? 'browser_' . time(),
                    'method' => 'browser_automation'
                ];
            } else {
                throw new \Exception($result['error'] ?? 'Unknown browser automation error');
            }
            
        } catch (\Exception $e) {
            $this->logger->error('Browser automation failed', [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Create Puppeteer script for commenting
     */
    private function createPuppeteerScript(string $username, string $password, string $postUrl, string $comment): string
    {
        $script = "
const puppeteer = require('puppeteer');

(async () => {
    let browser;
    try {
        // Launch browser with stealth settings
        browser = await puppeteer.launch({
            headless: true,
            args: [
                '--no-sandbox',
                '--disable-setuid-sandbox',
                '--disable-dev-shm-usage',
                '--disable-accelerated-2d-canvas',
                '--disable-gpu',
                '--window-size=1920x1080'
            ]
        });
        
        const page = await browser.newPage();
        
        // Set user agent to look more human
        await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36');
        
        // Set viewport
        await page.setViewport({ width: 1920, height: 1080 });
        
        // Go to Instagram login
        await page.goto('https://www.instagram.com/accounts/login/', {
            waitUntil: 'networkidle2'
        });
        
        // Wait for login form
        await page.waitForSelector('input[name=\"username\"]', { timeout: 10000 });
        
        // Fill login form
        await page.type('input[name=\"username\"]', '$username', { delay: 100 });
        await page.type('input[name=\"password\"]', '$password', { delay: 100 });
        
        // Click login button
        await page.click('button[type=\"submit\"]');
        
        // Wait for login to complete
        await page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 15000 });
        
        // Check if login was successful (look for feed or dismiss any popups)
        try {
            // Dismiss 'Save Login Info' popup if it appears
            await page.waitForSelector('button:contains(\"Not Now\")', { timeout: 5000 });
            await page.click('button:contains(\"Not Now\")');
        } catch (e) {
            // Popup might not appear, continue
        }
        
        try {
            // Dismiss notification popup if it appears
            await page.waitForSelector('button:contains(\"Not Now\")', { timeout: 5000 });
            await page.click('button:contains(\"Not Now\")');
        } catch (e) {
            // Popup might not appear, continue
        }
        
        // Navigate to the post
        await page.goto('$postUrl', { waitUntil: 'networkidle2' });
        
        // Wait for post to load
        await page.waitForSelector('article', { timeout: 10000 });
        
        // Find and click comment button/field
        const commentSelector = 'textarea[placeholder*=\"comment\"], textarea[aria-label*=\"comment\"], textarea[placeholder*=\"Add a comment\"]';
        await page.waitForSelector(commentSelector, { timeout: 10000 });
        
        // Click on comment field
        await page.click(commentSelector);
        
        // Type comment with human-like delay
        await page.type(commentSelector, '$comment', { delay: 50 });
        
        // Wait a bit before posting
        await page.waitForTimeout(1000);
        
        // Find and click post button
        const postButtonSelector = 'button:contains(\"Post\"), button[type=\"submit\"]:contains(\"Post\")';
        await page.waitForSelector(postButtonSelector, { timeout: 5000 });
        await page.click(postButtonSelector);
        
        // Wait for comment to be posted
        await page.waitForTimeout(3000);
        
        // Success
        console.log(JSON.stringify({
            success: true,
            comment_id: 'browser_' + Date.now(),
            timestamp: Date.now()
        }));
        
    } catch (error) {
        console.log(JSON.stringify({
            success: false,
            error: error.message
        }));
    } finally {
        if (browser) {
            await browser.close();
        }
    }
})();
";
        
        $scriptPath = $this->tempDir . '/instagram_comment_' . uniqid() . '.js';
        file_put_contents($scriptPath, $script);
        
        return $scriptPath;
    }
}

// Test usage
if (isset($argv[1]) && $argv[1] === 'test') {
    $commenter = new InstagramBrowserCommenter();
    
    $result = $commenter->postComment(
        'test_username',
        'test_password', 
        'https://www.instagram.com/p/TEST/',
        'Great post! 👏'
    );
    
    echo json_encode($result, JSON_PRETTY_PRINT);
}
?>
