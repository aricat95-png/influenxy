<?php
/**
 * Environment Configuration Loader
 * 
 * Loads environment variables from .env file with fallbacks
 */

class EnvironmentLoader 
{
    private static $loaded = false;
    
    public static function load($envFile = null) 
    {
        if (self::$loaded) {
            return;
        }
        
        // Try different locations for .env file
        $possiblePaths = [
            $envFile,
            __DIR__ . '/../.env',
            __DIR__ . '/../../.env',
            getcwd() . '/.env',
            $_SERVER['DOCUMENT_ROOT'] . '/.env',
            $_SERVER['DOCUMENT_ROOT'] . '/../.env'
        ];
        
        $envPath = null;
        foreach ($possiblePaths as $path) {
            if ($path && file_exists($path)) {
                $envPath = $path;
                break;
            }
        }
        
        if (!$envPath) {
            // Fallback to env_example.txt if .env doesn't exist
            $examplePaths = [
                __DIR__ . '/../env_example.txt',
                __DIR__ . '/../../env_example.txt',
                getcwd() . '/env_example.txt',
                $_SERVER['DOCUMENT_ROOT'] . '/env_example.txt',
                $_SERVER['DOCUMENT_ROOT'] . '/../env_example.txt'
            ];
            
            foreach ($examplePaths as $path) {
                if (file_exists($path)) {
                    $envPath = $path;
                    break;
                }
            }
        }
        
        if ($envPath && file_exists($envPath)) {
            self::loadFromFile($envPath);
        }
        
        // Set critical defaults if not loaded
        self::setDefaults();
        
        self::$loaded = true;
    }
    
    private static function loadFromFile($filePath) 
    {
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach ($lines as $line) {
            $line = trim($line);
            
            // Skip comments and empty lines
            if (empty($line) || $line[0] === '#') {
                continue;
            }
            
            // Parse KEY=VALUE
            if (strpos($line, '=') !== false) {
                list($name, $value) = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value);
                
                // Remove quotes if present
                if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
                    (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
                    $value = substr($value, 1, -1);
                }
                
                // Set in $_ENV and putenv
                $_ENV[$name] = $value;
                putenv("$name=$value");
            }
        }
    }
    
    private static function setDefaults() 
    {
        $defaults = [
            'APP_NAME' => 'Influenxy',
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://influenxy.befamex.com',
            'APP_KEY' => 'f7a8b9c2d4e6f1a3b8c5d9e2f6a4b7c9',
            'DB_HOST' => 'localhost',
            'DB_NAME' => 'smartbm8_influenxy',
            'DB_USER' => 'smartbm8_mnrchis',
            'DB_PASS' => 'TMwv1v0YR4wQ!',
            'DB_CHARSET' => 'utf8mb4',
            'DB_PORT' => '3306',
            'SAFE_MODE' => 'false',
            'RAPIDAPI_KEY' => 'd86553f0e3mshe5c87d62ad918abp11a4bejsnef8e16b05083',
            'IG_HOST_COMMENTS' => 'instagram-scraper-stable-api.p.rapidapi.com',
            'IG_HOST_METADATA' => 'instagram-scraper-stable-api.p.rapidapi.com'
        ];
        
        foreach ($defaults as $key => $value) {
            if (!isset($_ENV[$key])) {
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
    
    public static function get($key, $default = null) 
    {
        return $_ENV[$key] ?? getenv($key) ?? $default;
    }
}

// Auto-load environment
EnvironmentLoader::load();
?>
