<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Secure Development Server Router
 * Blocks direct unauthorized HTTP access to .env, database files, logs, and sensitive configurations
 */

declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$normalizedPath = strtolower(str_replace('\\', '/', $uri));

// 1. Strictly block direct access to secrets, database files, logs, and configuration directories
$blockedPatterns = [
    '/\.env',
    '/\.git',
    '\.db$',
    '\.sqlite$',
    '\.log$',
    '\.sql$',
    '^/backend/database/',
    '^/backend/config/',
    '^/backend/logs/',
    '^/backend/storage/(?!.*preview|.*download)',
    '^/tests/'
];

foreach ($blockedPatterns as $pattern) {
    if (preg_match('#' . $pattern . '#i', $normalizedPath)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        echo json_encode([
            'success' => false,
            'error' => 'પ્રવેશ નિષેધ: સુરક્ષિત ફાઇલ અથવા ડિરેક્ટરીની સીધી ઍક્સેસ પ્રતિબંધિત છે. (Forbidden: Access to sensitive file or directory is denied.)',
            'code' => 'FORBIDDEN_FILE_ACCESS'
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}

// 2. Route root request to citizen portal
if ($uri === '/' || $uri === '') {
    header('Location: /public/index.html');
    exit;
}

$docRoot = realpath(__DIR__) ?: __DIR__;
$filePath = realpath($docRoot . $uri);

// Prevent path traversal out of document root
if ($filePath && strpos($filePath, $docRoot) === 0) {
    // If it's a directory, look for index.html or index.php
    if (is_dir($filePath)) {
        if (file_exists($filePath . DIRECTORY_SEPARATOR . 'index.html')) {
            $filePath = $filePath . DIRECTORY_SEPARATOR . 'index.html';
        } elseif (file_exists($filePath . DIRECTORY_SEPARATOR . 'index.php')) {
            require $filePath . DIRECTORY_SEPARATOR . 'index.php';
            exit;
        }
    }

    // Execute PHP scripts
    if (pathinfo($filePath, PATHINFO_EXTENSION) === 'php') {
        require $filePath;
        exit;
    }

    // For static files (HTML, CSS, JS, Images, etc.), let PHP built-in server handle them
    return false;
}

// 404 Not Found fallback
http_response_code(404);
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => false,
    'error' => 'રિસોર્સ મળ્યો નથી (Resource not found)',
    'code' => 'NOT_FOUND'
], JSON_UNESCAPED_UNICODE);
exit;
