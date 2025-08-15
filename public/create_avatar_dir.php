<?php
/**
 * Quick script to create avatar directory
 */

$avatarDir = __DIR__ . '/uploads/avatars';

if (!is_dir($avatarDir)) {
    if (mkdir($avatarDir, 0755, true)) {
        echo "✅ Avatar directory created: $avatarDir\n";
    } else {
        echo "❌ Failed to create avatar directory: $avatarDir\n";
    }
} else {
    echo "✅ Avatar directory already exists: $avatarDir\n";
}

// Check permissions
if (is_writable($avatarDir)) {
    echo "✅ Directory is writable\n";
} else {
    echo "❌ Directory is not writable\n";
    echo "Run: chmod 755 $avatarDir\n";
}
?>
