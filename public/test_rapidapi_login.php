<?php
/**
 * Test RapidAPI Instagram Login Endpoints
 * Direct testing of various RapidAPI endpoints for real login validation
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Load environment
try {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
} catch (\Exception $e) {
    echo "⚠️ Could not load .env file\n";
}

echo "<h1>🔌 RapidAPI Instagram Login Test</h1>\n";
echo "<style>
body{font-family:Arial;padding:20px;background:#f5f5f5}
.success{color:green;background:#e8f5e8;padding:10px;margin:5px 0;border-radius:5px}
.error{color:red;background:#ffe8e8;padding:10px;margin:5px 0;border-radius:5px}
.info{color:blue;background:#e8f0ff;padding:10px;margin:5px 0;border-radius:5px}
.warning{color:orange;background:#fff3e0;padding:10px;margin:5px 0;border-radius:5px}
pre{background:#f0f0f0;padding:15px;border-radius:5px;overflow-x:auto}
.endpoint{background:white;padding:20px;margin:20px 0;border-radius:10px;box-shadow:0 2px 5px rgba(0,0,0,0.1)}
</style>\n";

// Test credentials (you can modify these)
$testUsername = $_GET['username'] ?? 'flamefoxstudio'; // User 1 from your DB
$testPassword = $_GET['password'] ?? ''; // We'll decrypt from DB

echo "<div class='info'>🎯 Testing with username: <strong>$testUsername</strong></div>\n";

// Load Fat-Free and get real password from DB
try {
    require_once __DIR__ . '/../vendor/autoload.php';
    $f3 = \Base::instance();
    $f3->set('DB', new \DB\SQL(
        'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8mb4',
        $_ENV['DB_USER'],
        $_ENV['DB_PASS'],
        [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
    ));
    
    $db = $f3->get('DB');
    $userModel = new \App\Models\User();
    
    // Get credentials for the test user
    $user = $db->exec("SELECT * FROM users WHERE ig_username = ? LIMIT 1", [$testUsername]);
    
    if ($user && $user[0]['ig_connected']) {
        $credentials = $userModel->getInstagramCredentials($user[0]['id']);
        if ($credentials) {
            $testPassword = $credentials['password'];
            echo "<div class='success'>✅ Retrieved real password from database</div>\n";
        }
    }
    
    if (empty($testPassword)) {
        echo "<div class='error'>❌ No password found. Please add ?username=your_ig_username to URL</div>\n";
        exit;
    }
    
} catch (\Exception $e) {
    echo "<div class='error'>❌ Database error: " . $e->getMessage() . "</div>\n";
    if (empty($testPassword)) {
        echo "<div class='warning'>⚠️ Please add ?username=your_ig_username&password=your_password to URL for manual testing</div>\n";
        exit;
    }
}

$rapidApiKey = $_ENV['RAPIDAPI_KEY'] ?? '';
$rapidApiHost = 'instagram-scraper-stable-api.p.rapidapi.com';

if (empty($rapidApiKey)) {
    echo "<div class='error'>❌ RapidAPI key not found in environment</div>\n";
    exit;
}

echo "<div class='info'>🔑 RapidAPI Key: " . substr($rapidApiKey, 0, 10) . "..." . substr($rapidApiKey, -5) . "</div>\n";

// Function to make API calls
function testEndpoint($endpoint, $params, $method = 'POST') {
    global $rapidApiKey, $rapidApiHost;
    
    echo "<div class='endpoint'>\n";
    echo "<h3>🌐 Testing: $endpoint</h3>\n";
    echo "<div class='info'>Method: $method</div>\n";
    echo "<div class='info'>Parameters: " . json_encode($params, JSON_PRETTY_PRINT) . "</div>\n";
    
    $url = "https://$rapidApiHost/$endpoint";
    
    $ch = curl_init();
    
    $headers = [
        "X-RapidAPI-Key: $rapidApiKey",
        "X-RapidAPI-Host: $rapidApiHost",
    ];
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_FOLLOWLOCATION => true
    ]);
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        $headers[] = "Content-Type: application/x-www-form-urlencoded";
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    } else {
        $url .= '?' . http_build_query($params);
        curl_setopt($ch, CURLOPT_URL, $url);
    }
    
    $startTime = microtime(true);
    $response = curl_exec($ch);
    $endTime = microtime(true);
    
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    $responseTime = round(($endTime - $startTime) * 1000, 2);
    
    echo "<div class='info'>⏱️ Response time: {$responseTime}ms</div>\n";
    echo "<div class='info'>📊 HTTP Code: $httpCode</div>\n";
    
    if ($error) {
        echo "<div class='error'>❌ cURL Error: $error</div>\n";
        echo "</div>\n";
        return false;
    }
    
    if ($httpCode !== 200) {
        echo "<div class='error'>❌ HTTP Error: $httpCode</div>\n";
        echo "<pre>$response</pre>\n";
        echo "</div>\n";
        return false;
    }
    
    echo "<div class='success'>✅ Request successful</div>\n";
    echo "<h4>📄 Raw Response:</h4>\n";
    echo "<pre>" . htmlspecialchars($response) . "</pre>\n";
    
    $jsonData = json_decode($response, true);
    if ($jsonData) {
        echo "<h4>🔍 Parsed JSON:</h4>\n";
        echo "<pre>" . json_encode($jsonData, JSON_PRETTY_PRINT) . "</pre>\n";
        
        // Analyze response for login indicators
        if (isset($jsonData['error'])) {
            echo "<div class='error'>❌ API Error: " . $jsonData['error'] . "</div>\n";
        } elseif (isset($jsonData['success']) && $jsonData['success']) {
            echo "<div class='success'>✅ Success indicator found</div>\n";
        } elseif (isset($jsonData['authenticated']) || isset($jsonData['logged_in'])) {
            $authStatus = $jsonData['authenticated'] ?? $jsonData['logged_in'];
            if ($authStatus) {
                echo "<div class='success'>✅ Authentication successful!</div>\n";
            } else {
                echo "<div class='error'>❌ Authentication failed</div>\n";
            }
        } elseif (isset($jsonData['user_id']) || isset($jsonData['username'])) {
            echo "<div class='success'>✅ User data returned - login likely successful</div>\n";
        } else {
            echo "<div class='warning'>⚠️ Unclear authentication status</div>\n";
        }
    }
    
    echo "</div>\n";
    return $jsonData;
}

// Test different endpoints that might support login
$endpoints = [
    [
        'name' => 'ig_get_fb_profile_v3.php',
        'params' => [
            'username_or_url' => $testUsername,
            'password' => $testPassword
        ]
    ],
    [
        'name' => 'ig_get_fb_profile.php',
        'params' => [
            'username_or_url' => $testUsername,
            'password' => $testPassword
        ]
    ],
    [
        'name' => 'get_ig_user_posts.php',
        'params' => [
            'username_or_url' => $testUsername,
            'password' => $testPassword
        ]
    ],
    // Try different parameter names
    [
        'name' => 'ig_get_fb_profile_v3.php',
        'params' => [
            'username' => $testUsername,
            'password' => $testPassword
        ]
    ],
    // Try login-specific endpoints (might exist)
    [
        'name' => 'ig_login.php',
        'params' => [
            'username' => $testUsername,
            'password' => $testPassword
        ]
    ],
    [
        'name' => 'instagram_login.php', 
        'params' => [
            'username' => $testUsername,
            'password' => $testPassword
        ]
    ]
];

echo "<h2>🚀 Starting API Tests</h2>\n";

$successfulLogins = [];
$failedLogins = [];

foreach ($endpoints as $test) {
    echo "<hr>\n";
    $result = testEndpoint($test['name'], $test['params']);
    
    if ($result && !isset($result['error'])) {
        $successfulLogins[] = $test['name'];
    } else {
        $failedLogins[] = $test['name'];
    }
    
    // Be respectful to the API
    sleep(1);
}

// Summary
echo "<hr>\n";
echo "<div class='endpoint'>\n";
echo "<h2>📊 Test Summary</h2>\n";

if (!empty($successfulLogins)) {
    echo "<div class='success'>✅ Successful endpoints:</div>\n";
    foreach ($successfulLogins as $endpoint) {
        echo "<div class='success'>• $endpoint</div>\n";
    }
} else {
    echo "<div class='error'>❌ No endpoints returned successful login responses</div>\n";
}

echo "<div class='info'>💡 <strong>Next Steps:</strong></div>\n";
echo "<div class='info'>1. Review the responses above to see which endpoints might support real login</div>\n";
echo "<div class='info'>2. Look for patterns that indicate successful authentication</div>\n";
echo "<div class='info'>3. Test with different parameter combinations if needed</div>\n";
echo "<div class='info'>4. Consider that some endpoints might require session management</div>\n";

echo "</div>\n";

echo "<hr><p><a href='/test_real_login_and_comment.php'>🧪 Run Full Login Test</a> | <a href='/ig/status'>🔗 Instagram Status</a></p>\n";
?>
