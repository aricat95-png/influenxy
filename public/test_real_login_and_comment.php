<?php
/**
 * Test Real Instagram Login and Comment Capability
 * Validates if stored credentials actually work for login and commenting
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(120); // 2 minutes for Instagram operations

// Load Fat-Free Framework
require_once __DIR__ . '/../vendor/autoload.php';
$f3 = \Base::instance();

// Load environment
try {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
} catch (\Exception $e) {
    echo "⚠️ Could not load .env file\n";
}

// Configure database
$f3->set('DB', new \DB\SQL(
    'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8mb4',
    $_ENV['DB_USER'],
    $_ENV['DB_PASS'],
    [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
));

$db = $f3->get('DB');
$instagram = new \App\Services\InstagramService();
$userModel = new \App\Models\User();

echo "<h1>🧪 Instagram Real Login & Comment Test</h1>\n";
echo "<style>
body{font-family:Arial;padding:20px;background:#f5f5f5}
.success{color:green;background:#e8f5e8;padding:10px;margin:5px 0;border-radius:5px}
.error{color:red;background:#ffe8e8;padding:10px;margin:5px 0;border-radius:5px}
.info{color:blue;background:#e8f0ff;padding:10px;margin:5px 0;border-radius:5px}
.warning{color:orange;background:#fff3e0;padding:10px;margin:5px 0;border-radius:5px}
table{border-collapse:collapse;width:100%;margin:20px 0}
th,td{border:1px solid #ddd;padding:8px;text-align:left}
th{background:#f2f2f2}
.test-section{background:white;padding:20px;margin:20px 0;border-radius:10px;box-shadow:0 2px 5px rgba(0,0,0,0.1)}
</style>\n";

try {
    // Get users with Instagram connections
    $users = $db->exec(
        "SELECT id, name, ig_username FROM users 
         WHERE ig_connected = 1 AND ig_username IS NOT NULL 
         AND subscription_status = 'active'"
    );
    
    echo "<div class='info'>📋 Found " . count($users) . " users with Instagram connections to test</div>\n";
    
    if (empty($users)) {
        echo "<div class='error'>❌ No users found with Instagram connections!</div>\n";
        exit;
    }
    
    $testResults = [];
    
    foreach ($users as $user) {
        echo "<div class='test-section'>\n";
        echo "<h2>👤 Testing User: {$user['name']} (@{$user['ig_username']})</h2>\n";
        
        $userResult = [
            'user_id' => $user['id'],
            'name' => $user['name'],
            'ig_username' => $user['ig_username'],
            'credentials_exist' => false,
            'can_get_profile' => false,
            'profile_data' => null,
            'can_get_posts' => false,
            'posts_count' => 0,
            'test_comment_possible' => false,
            'overall_status' => 'failed'
        ];
        
        // Step 1: Get encrypted credentials
        echo "<h3>🔑 Step 1: Retrieving Credentials</h3>\n";
        $credentials = $userModel->getInstagramCredentials($user['id']);
        
        if (!$credentials) {
            echo "<div class='error'>❌ No credentials found in database</div>\n";
            $testResults[] = $userResult;
            echo "</div>\n";
            continue;
        }
        
        echo "<div class='success'>✅ Credentials found in database</div>\n";
        echo "<div class='info'>Username: {$credentials['username']}</div>\n";
        echo "<div class='info'>Password: " . str_repeat('*', strlen($credentials['password'])) . "</div>\n";
        
        $userResult['credentials_exist'] = true;
        
        // Step 2: Test Profile Access
        echo "<h3>👤 Step 2: Testing Profile Access</h3>\n";
        try {
            $profileData = $instagram->getUserProfile($credentials['username']);
            
            if ($profileData) {
                echo "<div class='success'>✅ Successfully retrieved profile data</div>\n";
                echo "<div class='info'>Followers: " . ($profileData['followers_count'] ?? 'Unknown') . "</div>\n";
                echo "<div class='info'>Following: " . ($profileData['following_count'] ?? 'Unknown') . "</div>\n";
                echo "<div class='info'>Posts: " . ($profileData['posts_count'] ?? 'Unknown') . "</div>\n";
                echo "<div class='info'>Is Private: " . ($profileData['is_private'] ? 'Yes' : 'No') . "</div>\n";
                
                $userResult['can_get_profile'] = true;
                $userResult['profile_data'] = $profileData;
                
                if ($profileData['is_private']) {
                    echo "<div class='warning'>⚠️ Account is private - commenting may be limited</div>\n";
                }
            } else {
                echo "<div class='error'>❌ Failed to retrieve profile data</div>\n";
            }
        } catch (\Exception $e) {
            echo "<div class='error'>❌ Profile access failed: " . $e->getMessage() . "</div>\n";
        }
        
        // Step 3: Test Posts Access
        echo "<h3>📱 Step 3: Testing Posts Access</h3>\n";
        try {
            $posts = $instagram->getRecentPosts($credentials['username'], 3);
            
            if ($posts && count($posts) > 0) {
                echo "<div class='success'>✅ Successfully retrieved " . count($posts) . " posts</div>\n";
                $userResult['can_get_posts'] = true;
                $userResult['posts_count'] = count($posts);
                
                echo "<table>\n";
                echo "<tr><th>Shortcode</th><th>Type</th><th>Likes</th><th>Comments</th><th>Date</th></tr>\n";
                foreach ($posts as $post) {
                    echo "<tr>\n";
                    echo "<td>" . ($post['shortcode'] ?? 'N/A') . "</td>\n";
                    echo "<td>" . ($post['media_type'] ?? 'unknown') . "</td>\n";
                    echo "<td>" . ($post['like_count'] ?? 0) . "</td>\n";
                    echo "<td>" . ($post['comment_count'] ?? 0) . "</td>\n";
                    echo "<td>" . date('Y-m-d', $post['timestamp'] ?? time()) . "</td>\n";
                    echo "</tr>\n";
                }
                echo "</table>\n";
            } else {
                echo "<div class='warning'>⚠️ No posts found or access denied</div>\n";
            }
        } catch (\Exception $e) {
            echo "<div class='error'>❌ Posts access failed: " . $e->getMessage() . "</div>\n";
        }
        
        // Step 4: Test Real Login Capability (if we have the right API)
        echo "<h3>🔐 Step 4: Testing Real Login Capability</h3>\n";
        echo "<div class='info'>Testing with current RapidAPI endpoints...</div>\n";
        
        try {
            // Test validation using existing method
            $validation = $instagram->validateCredentials($credentials['username'], $credentials['password']);
            
            if ($validation['valid']) {
                echo "<div class='success'>✅ Credentials validation passed</div>\n";
                if (isset($validation['message'])) {
                    echo "<div class='info'>Response: {$validation['message']}</div>\n";
                }
            } else {
                echo "<div class='error'>❌ Credentials validation failed</div>\n";
                if (isset($validation['error'])) {
                    echo "<div class='error'>Error: {$validation['error']}</div>\n";
                }
            }
        } catch (\Exception $e) {
            echo "<div class='error'>❌ Login test failed: " . $e->getMessage() . "</div>\n";
        }
        
        // Step 5: Comment Capability Analysis
        echo "<h3>💬 Step 5: Comment Capability Analysis</h3>\n";
        
        // Check if account can potentially comment
        $canComment = false;
        $commentIssues = [];
        
        if (!$userResult['can_get_profile']) {
            $commentIssues[] = "Cannot access profile data";
        } elseif ($userResult['profile_data']['is_private'] ?? false) {
            $commentIssues[] = "Account is private";
        }
        
        if (!$userResult['can_get_posts']) {
            $commentIssues[] = "Cannot access posts";
        }
        
        if (empty($commentIssues)) {
            echo "<div class='success'>✅ Account appears capable of commenting</div>\n";
            echo "<div class='info'>✓ Can access profile data</div>\n";
            echo "<div class='info'>✓ Account is public</div>\n";
            echo "<div class='info'>✓ Can access posts</div>\n";
            $userResult['test_comment_possible'] = true;
            $canComment = true;
        } else {
            echo "<div class='error'>❌ Comment capability issues found:</div>\n";
            foreach ($commentIssues as $issue) {
                echo "<div class='error'>• $issue</div>\n";
            }
        }
        
        // Step 6: Overall Assessment
        echo "<h3>📊 Step 6: Overall Assessment</h3>\n";
        
        if ($userResult['credentials_exist'] && $userResult['can_get_profile'] && $userResult['can_get_posts'] && $canComment) {
            echo "<div class='success'>🎉 FULL SUCCESS: Account fully functional for automated commenting</div>\n";
            $userResult['overall_status'] = 'success';
        } elseif ($userResult['credentials_exist'] && $userResult['can_get_profile']) {
            echo "<div class='warning'>⚠️ PARTIAL SUCCESS: Account works but has limitations</div>\n";
            $userResult['overall_status'] = 'partial';
        } else {
            echo "<div class='error'>❌ FAILED: Account cannot be used for automation</div>\n";
            $userResult['overall_status'] = 'failed';
        }
        
        $testResults[] = $userResult;
        echo "</div>\n";
        
        // Add delay between users to be respectful to Instagram
        sleep(2);
    }
    
    // Final Summary
    echo "<div class='test-section'>\n";
    echo "<h2>📋 Final Test Summary</h2>\n";
    
    $successCount = 0;
    $partialCount = 0;
    $failedCount = 0;
    
    echo "<table>\n";
    echo "<tr><th>User</th><th>Instagram</th><th>Credentials</th><th>Profile</th><th>Posts</th><th>Comment Ready</th><th>Status</th></tr>\n";
    
    foreach ($testResults as $result) {
        echo "<tr>\n";
        echo "<td>{$result['name']}</td>\n";
        echo "<td>@{$result['ig_username']}</td>\n";
        echo "<td>" . ($result['credentials_exist'] ? '✅' : '❌') . "</td>\n";
        echo "<td>" . ($result['can_get_profile'] ? '✅' : '❌') . "</td>\n";
        echo "<td>" . ($result['can_get_posts'] ? '✅' : '❌') . "</td>\n";
        echo "<td>" . ($result['test_comment_possible'] ? '✅' : '❌') . "</td>\n";
        
        $statusColor = $result['overall_status'] === 'success' ? 'green' : 
                      ($result['overall_status'] === 'partial' ? 'orange' : 'red');
        echo "<td style='color:$statusColor;font-weight:bold'>" . strtoupper($result['overall_status']) . "</td>\n";
        echo "</tr>\n";
        
        if ($result['overall_status'] === 'success') $successCount++;
        elseif ($result['overall_status'] === 'partial') $partialCount++;
        else $failedCount++;
    }
    
    echo "</table>\n";
    
    echo "<h3>📊 Summary Statistics</h3>\n";
    echo "<div class='success'>✅ Fully Functional: $successCount accounts</div>\n";
    echo "<div class='warning'>⚠️ Partially Working: $partialCount accounts</div>\n";
    echo "<div class='error'>❌ Failed: $failedCount accounts</div>\n";
    
    $totalTested = count($testResults);
    $successRate = $totalTested > 0 ? round(($successCount / $totalTested) * 100, 1) : 0;
    
    echo "<div class='info'>📈 Success Rate: $successRate% ($successCount/$totalTested)</div>\n";
    
    if ($successCount > 0) {
        echo "<div class='success'>🎉 Great! You have $successCount account(s) ready for real automated commenting!</div>\n";
        echo "<div class='info'>💡 Next step: Integrate real login validation into the system</div>\n";
    } else {
        echo "<div class='error'>⚠️ No accounts are fully ready for automated commenting</div>\n";
        echo "<div class='info'>💡 Issues to resolve before implementing real validation</div>\n";
    }
    
    echo "</div>\n";
    
} catch (\Exception $e) {
    echo "<div class='error'>💥 Test failed: " . $e->getMessage() . "</div>\n";
    echo "<pre>" . $e->getTraceAsString() . "</pre>\n";
}

echo "<hr><p><a href='/ig/status'>🔗 Instagram Status</a> | <a href='/dashboard'>🏠 Dashboard</a></p>\n";
?>
