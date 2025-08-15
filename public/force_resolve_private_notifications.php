<?php
/**
 * Force resolve private account notifications for accounts that are actually public
 * Use this when the API has a delay in detecting privacy changes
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
    
    echo "<h1>🔧 Force Resolve Private Account Notifications</h1>";
    echo "<p><strong>⚠️ Use this when you KNOW your account is public but the API still shows it as private</strong></p>";
    echo "<hr>";
    
    // Get all unresolved private account notifications
    $stmt = $pdo->prepare("
        SELECT n.*, u.name, u.ig_username 
        FROM user_notifications n
        INNER JOIN users u ON n.user_id = u.id
        WHERE n.type = 'account_private' AND n.is_resolved = 0
        ORDER BY n.created_at DESC
    ");
    $stmt->execute();
    $notifications = $stmt->fetchAll();
    
    if (empty($notifications)) {
        echo "<h2>✅ No unresolved private account notifications found!</h2>";
        echo "<p>All notifications are already resolved.</p>";
    } else {
        echo "<h2>📋 Unresolved Private Account Notifications:</h2>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 20px 0;'>";
        echo "<tr style='background: #f0f0f0;'>";
        echo "<th>ID</th><th>User</th><th>Instagram</th><th>Message</th><th>Created</th><th>Action</th>";
        echo "</tr>";
        
        foreach ($notifications as $notif) {
            echo "<tr>";
            echo "<td>{$notif['id']}</td>";
            echo "<td>{$notif['name']}</td>";
            echo "<td>@{$notif['ig_username']}</td>";
            echo "<td>" . substr($notif['message'], 0, 60) . "...</td>";
            echo "<td>{$notif['created_at']}</td>";
            echo "<td>";
            echo "<a href='?resolve={$notif['id']}' style='background: #28a745; color: white; padding: 5px 10px; text-decoration: none; border-radius: 3px;'>Force Resolve</a>";
            echo "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        // Check if resolving a specific notification
        if (isset($_GET['resolve']) && is_numeric($_GET['resolve'])) {
            $notificationId = (int)$_GET['resolve'];
            
            // Verify the notification exists and is unresolved
            $stmt = $pdo->prepare("
                SELECT n.*, u.name, u.ig_username 
                FROM user_notifications n
                INNER JOIN users u ON n.user_id = u.id
                WHERE n.id = ? AND n.type = 'account_private' AND n.is_resolved = 0
            ");
            $stmt->execute([$notificationId]);
            $notification = $stmt->fetch();
            
            if ($notification) {
                // Force resolve the notification
                $stmt = $pdo->prepare("
                    UPDATE user_notifications 
                    SET is_resolved = 1, resolved_at = NOW() 
                    WHERE id = ?
                ");
                $result = $stmt->execute([$notificationId]);
                
                if ($result) {
                    echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
                    echo "<h3>✅ Notification Resolved Successfully!</h3>";
                    echo "<p><strong>User:</strong> {$notification['name']} (@{$notification['ig_username']})</p>";
                    echo "<p><strong>Notification ID:</strong> {$notificationId}</p>";
                    echo "<p><strong>Resolved at:</strong> " . date('Y-m-d H:i:s') . "</p>";
                    echo "</div>";
                    
                    echo "<script>setTimeout(function(){ window.location.reload(); }, 2000);</script>";
                } else {
                    echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
                    echo "<h3>❌ Failed to resolve notification</h3>";
                    echo "</div>";
                }
            } else {
                echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
                echo "<h3>⚠️ Notification not found or already resolved</h3>";
                echo "</div>";
            }
        }
        
        echo "<h3>📝 Instructions:</h3>";
        echo "<ol>";
        echo "<li><strong>First verify</strong> that your Instagram account is actually public</li>";
        echo "<li>Click <strong>'Force Resolve'</strong> next to your notification</li>";
        echo "<li>The notification will be immediately resolved</li>";
        echo "<li>Refresh <a href='/ig/status' target='_blank'>/ig/status</a> and <a href='/dashboard' target='_blank'>/dashboard</a></li>";
        echo "</ol>";
    }
    
    // Show current statistics
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total,
               SUM(CASE WHEN is_resolved = 0 THEN 1 ELSE 0 END) as unresolved,
               SUM(CASE WHEN is_resolved = 1 THEN 1 ELSE 0 END) as resolved
        FROM user_notifications 
        WHERE type = 'account_private'
    ");
    $stmt->execute();
    $stats = $stmt->fetch();
    
    echo "<hr>";
    echo "<h2>📊 Current Statistics:</h2>";
    echo "<ul>";
    echo "<li><strong>Total private account notifications:</strong> {$stats['total']}</li>";
    echo "<li><strong>Unresolved:</strong> {$stats['unresolved']}</li>";
    echo "<li><strong>Resolved:</strong> {$stats['resolved']}</li>";
    echo "</ul>";
    
    if ($stats['unresolved'] == 0) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
        echo "<h3>🎉 All notifications are resolved!</h3>";
        echo "<p>You can now refresh your dashboard and Instagram status pages.</p>";
        echo "</div>";
    }
    
} catch (\Exception $e) {
    echo "<h2 style='color: red;'>❌ Error:</h2>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

?>

<style>
body { font-family: Arial, sans-serif; margin: 20px; }
table { border-collapse: collapse; width: 100%; }
th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
th { background-color: #f0f0f0; }
a { text-decoration: none; }
a:hover { opacity: 0.8; }
</style>
