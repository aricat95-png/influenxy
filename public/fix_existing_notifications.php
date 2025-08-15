<?php
/**
 * Fix existing private account notifications by updating their data structure
 * and resolving them if the account is now public
 */

require_once '../vendor/autoload.php';

// Load environment
$envFile = '../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

// Database connection
try {
    $dsn = "mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4";
    $pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    
    echo "<h1>🔧 Fix Existing Private Account Notifications</h1>";
    echo "<p>Updating notification data structure and resolving if account is public...</p>";
    echo "<hr>";
    
    // Initialize Instagram service to check current account status
    $f3 = \Base::instance();
    $f3->set('AUTOLOAD', __DIR__ . '/../app/');
    $instagram = new \App\Services\InstagramService();
    
    // Get all unresolved private account notifications
    $stmt = $pdo->prepare("
        SELECT n.*, u.ig_username, u.ig_connected 
        FROM user_notifications n
        INNER JOIN users u ON n.user_id = u.id
        WHERE n.type = 'account_private' AND n.is_resolved = 0
        ORDER BY n.created_at DESC
    ");
    $stmt->execute();
    $notifications = $stmt->fetchAll();
    
    echo "<h2>📋 Private Account Notifications Found:</h2>";
    if (empty($notifications)) {
        echo "<p>✅ No unresolved private account notifications found.</p>";
    } else {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr style='background: #f0f0f0;'><th>ID</th><th>User ID</th><th>Instagram</th><th>Connected</th><th>Data</th><th>Created</th></tr>";
        foreach ($notifications as $notif) {
            echo "<tr>";
            echo "<td>{$notif['id']}</td>";
            echo "<td>{$notif['user_id']}</td>";
            echo "<td>@{$notif['ig_username']}</td>";
            echo "<td>" . ($notif['ig_connected'] ? '✅ YES' : '❌ NO') . "</td>";
            echo "<td><small>" . substr($notif['data'] ?? 'NULL', 0, 50) . "...</small></td>";
            echo "<td>{$notif['created_at']}</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        $updatedCount = 0;
        $resolvedCount = 0;
        
        foreach ($notifications as $notif) {
            try {
                // Check current account status via API
                $isPrivate = null;
                $accountStatus = 'unknown';
                
                if ($notif['ig_connected'] && $notif['ig_username']) {
                    try {
                        $profileData = $instagram->getUserProfile($notif['ig_username']);
                        $isPrivate = $profileData['is_private'] ?? null;
                        $accountStatus = $isPrivate ? 'private' : 'public';
                        
                        echo "<p>🔍 Checked @{$notif['ig_username']}: <strong>{$accountStatus}</strong></p>";
                    } catch (\Exception $e) {
                        echo "<p>⚠️ Could not check @{$notif['ig_username']}: {$e->getMessage()}</p>";
                    }
                }
                
                // Update notification data to include action_url
                $data = json_decode($notif['data'] ?? '{}', true);
                if (!is_array($data)) $data = [];
                
                $data['action_url'] = '/ig/status';
                $data['last_checked'] = date('Y-m-d H:i:s');
                $data['account_status'] = $accountStatus;
                
                $stmt = $pdo->prepare("
                    UPDATE user_notifications 
                    SET data = ? 
                    WHERE id = ?
                ");
                $stmt->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $notif['id']]);
                $updatedCount++;
                
                // If account is public, resolve the notification
                if ($isPrivate === false) {
                    $stmt = $pdo->prepare("
                        UPDATE user_notifications 
                        SET is_resolved = 1, resolved_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$notif['id']]);
                    $resolvedCount++;
                    echo "<p style='color: green;'>✅ Resolved notification for @{$notif['ig_username']} (account is public)</p>";
                }
                
            } catch (\Exception $e) {
                echo "<p style='color: red;'>❌ Error processing notification {$notif['id']}: {$e->getMessage()}</p>";
            }
        }
        
        echo "<h2>🛠️ Update Results:</h2>";
        echo "<p style='color: blue;'>📊 <strong>{$updatedCount}</strong> notification(s) updated with action_url</p>";
        echo "<p style='color: green;'>✅ <strong>{$resolvedCount}</strong> notification(s) resolved (accounts are public)</p>";
    }
    
    // Show final status
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total,
               SUM(CASE WHEN is_resolved = 0 THEN 1 ELSE 0 END) as unresolved,
               SUM(CASE WHEN is_resolved = 1 THEN 1 ELSE 0 END) as resolved
        FROM user_notifications 
        WHERE type = 'account_private'
    ");
    $stmt->execute();
    $stats = $stmt->fetch();
    
    echo "<h2>📊 Final Statistics:</h2>";
    echo "<ul>";
    echo "<li><strong>Total private account notifications:</strong> {$stats['total']}</li>";
    echo "<li><strong>Unresolved:</strong> {$stats['unresolved']}</li>";
    echo "<li><strong>Resolved:</strong> {$stats['resolved']}</li>";
    echo "</ul>";
    
    echo "<hr>";
    echo "<p><strong>Next Steps:</strong></p>";
    echo "<ul>";
    echo "<li>🔄 Refresh <a href='/ig/status' target='_blank'>/ig/status</a></li>";
    echo "<li>🔄 Refresh <a href='/dashboard' target='_blank'>/dashboard</a></li>";
    echo "<li>✅ Notifications should now resolve correctly when accounts are public</li>";
    echo "</ul>";
    
} catch (\Exception $e) {
    echo "<h2 style='color: red;'>❌ Error:</h2>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

?>
