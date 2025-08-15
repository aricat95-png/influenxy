<?php

namespace App\Services;

/**
 * Avatar Service
 * 
 * Generates default avatars and manages profile pictures
 */
class AvatarService
{
    /**
     * Generate SVG avatar with user's initial
     */
    public static function generateInitialAvatar(string $name, int $size = 150): string
    {
        $initial = strtoupper(substr(trim($name), 0, 1));
        $colors = [
            '#FF6B6B', '#4ECDC4', '#45B7D1', '#96CEB4', '#FFEAA7',
            '#DDA0DD', '#98D8C8', '#F7DC6F', '#BB8FCE', '#85C1E9'
        ];
        
        // Use name hash to consistently pick the same color
        $colorIndex = abs(crc32($name)) % count($colors);
        $backgroundColor = $colors[$colorIndex];
        
        $svg = '<?xml version="1.0" encoding="UTF-8"?>
        <svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '" xmlns="http://www.w3.org/2000/svg">
            <circle cx="' . ($size/2) . '" cy="' . ($size/2) . '" r="' . ($size/2) . '" fill="' . $backgroundColor . '"/>
            <text x="' . ($size/2) . '" y="' . ($size/2 + $size/6) . '" 
                  font-family="Arial, sans-serif" 
                  font-size="' . ($size/2) . '" 
                  font-weight="bold" 
                  fill="white" 
                  text-anchor="middle" 
                  dominant-baseline="middle">' . $initial . '</text>
        </svg>';
        
        return $svg;
    }
    
    /**
     * Save SVG avatar to file
     */
    public static function saveInitialAvatar(string $name, int $userId): string
    {
        $uploadsDir = 'uploads/avatars/';
        if (!file_exists($uploadsDir)) {
            mkdir($uploadsDir, 0755, true);
        }
        
        $filename = "default_user_{$userId}_" . time() . ".svg";
        $filePath = $uploadsDir . $filename;
        
        $svg = self::generateInitialAvatar($name);
        file_put_contents($filePath, $svg);
        
        return $filePath;
    }
    
    /**
     * Get avatar URL (with fallback to initial)
     */
    public static function getAvatarUrl(?string $avatarPath, string $userName, int $userId): string
    {
        if ($avatarPath && file_exists($avatarPath)) {
            return '/' . $avatarPath;
        }
        
        // Generate SVG as data URL for instant display
        $svg = self::generateInitialAvatar($userName);
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
