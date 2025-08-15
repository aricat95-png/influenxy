<?php
/**
 * Instagram Image Proxy
 * Serves Instagram images to avoid CORS issues
 */

// Security: Only allow specific domains and patterns
$allowedDomains = [
    'scontent-ams4-1.cdninstagram.com',
    'scontent.cdninstagram.com',
    'instagram.com',
    'cdninstagram.com'
];

// Get the image URL from query parameter
$imageUrl = $_GET['url'] ?? '';

if (empty($imageUrl)) {
    http_response_code(400);
    echo 'Missing image URL';
    exit;
}

// Validate URL
if (!filter_var($imageUrl, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    echo 'Invalid URL';
    exit;
}

// Parse URL and check domain
$parsedUrl = parse_url($imageUrl);
$domain = $parsedUrl['host'] ?? '';

// Check if domain is allowed
$domainAllowed = false;
foreach ($allowedDomains as $allowedDomain) {
    if (strpos($domain, $allowedDomain) !== false) {
        $domainAllowed = true;
        break;
    }
}

if (!$domainAllowed) {
    http_response_code(403);
    echo 'Domain not allowed';
    exit;
}

// Create cURL context to fetch the image
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $imageUrl,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 3,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
    CURLOPT_HTTPHEADER => [
        'Accept: image/webp,image/apng,image/*,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
        'Accept-Encoding: gzip, deflate, br',
        'Connection: keep-alive',
        'Upgrade-Insecure-Requests: 1'
    ]
]);

$imageData = curl_exec($ch);
$contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($imageData === false || $httpCode !== 200) {
    http_response_code(404);
    echo 'Image not found';
    exit;
}

// Validate content type
$allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
if (!in_array($contentType, $allowedTypes)) {
    http_response_code(400);
    echo 'Invalid image type';
    exit;
}

// Set appropriate headers
header('Content-Type: ' . $contentType);
header('Content-Length: ' . strlen($imageData));
header('Cache-Control: public, max-age=3600'); // Cache for 1 hour
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

// Output the image
echo $imageData;
?>
