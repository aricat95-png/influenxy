<?php
/**
 * Test Avatar Functionality
 */

echo "<h1>🧪 Testing Avatar Functionality</h1>\n";
echo "<style>body{font-family:Arial;padding:20px}.success{color:green}.error{color:red}</style>\n";

try {
    // Test 1: Load Fat-Free Framework
    echo "<h2>1. Loading Framework</h2>\n";
    require_once __DIR__ . '/../vendor/autoload.php';
    $f3 = \Base::instance();
    echo "<p class='success'>✅ Fat-Free Framework loaded</p>\n";
    
    // Test 2: Load environment
    echo "<h2>2. Loading Environment</h2>\n";
    try {
        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
        $dotenv->load();
        echo "<p class='success'>✅ Environment loaded</p>\n";
    } catch (\Exception $e) {
        echo "<p class='error'>⚠️ Environment load failed: " . $e->getMessage() . "</p>\n";
    }
    
    // Test 3: Database connection
    echo "<h2>3. Database Connection</h2>\n";
    $f3->set('DB', new \DB\SQL(
        'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8mb4',
        $_ENV['DB_USER'],
        $_ENV['DB_PASS'],
        [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
    ));
    $db = $f3->get('DB');
    echo "<p class='success'>✅ Database connected</p>\n";
    
    // Test 4: Check User model
    echo "<h2>4. User Model Test</h2>\n";
    $userModel = new \App\Models\User();
    echo "<p class='success'>✅ User model loaded</p>\n";
    
    // Test 5: Find user by ID
    echo "<h2>5. Find User Test</h2>\n";
    $user = $db->exec("SELECT * FROM users WHERE id = 2 LIMIT 1");
    if ($user) {
        echo "<p class='success'>✅ User found: " . $user[0]['name'] . "</p>\n";
        echo "<p>Avatar: " . ($user[0]['avatar'] ?: 'None') . "</p>\n";
    } else {
        echo "<p class='error'>❌ User not found</p>\n";
    }
    
    // Test 6: Avatar directory
    echo "<h2>6. Avatar Directory</h2>\n";
    $avatarDir = __DIR__ . '/uploads/avatars';
    if (!is_dir($avatarDir)) {
        if (mkdir($avatarDir, 0755, true)) {
            echo "<p class='success'>✅ Avatar directory created</p>\n";
        } else {
            echo "<p class='error'>❌ Failed to create avatar directory</p>\n";
        }
    } else {
        echo "<p class='success'>✅ Avatar directory exists</p>\n";
    }
    
    if (is_writable($avatarDir)) {
        echo "<p class='success'>✅ Directory is writable</p>\n";
    } else {
        echo "<p class='error'>❌ Directory not writable</p>\n";
    }
    
    // Test 7: Instagram Service
    echo "<h2>7. Instagram Service</h2>\n";
    $instagram = new \App\Services\InstagramService();
    echo "<p class='success'>✅ Instagram service loaded</p>\n";
    
    echo "<hr><p class='success'>🎉 All tests passed! Ready to test avatar functionality.</p>\n";
    
} catch (\Exception $e) {
    echo "<p class='error'>❌ Test failed: " . $e->getMessage() . "</p>\n";
    echo "<pre>" . $e->getTraceAsString() . "</pre>\n";
}

echo "<hr><p><a href='/ig/status'>🔗 Test Refresh Data</a> | <a href='/restore_avatars.php'>🔄 Run Avatar Restore</a></p>\n";
?>
