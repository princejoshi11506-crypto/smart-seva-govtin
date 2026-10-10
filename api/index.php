<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Vercel Serverless Master API Router & Dispatcher
 */

declare(strict_types=1);

// Normalize requested endpoint
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$endpoint = $_GET['endpoint'] ?? '';

if (empty($endpoint)) {
    if (preg_match('#(?:/backend/api/|/api/)([^/?#]+)#', $uri, $matches)) {
        $endpoint = $matches[1];
    }
}

// Clean up helper query parameter
unset($_GET['endpoint']);

// Handle mobile sub-routes (e.g. /api/mobile/send-otp.php)
if (strpos($uri, 'mobile/') !== false || strpos($endpoint, 'mobile/') !== false) {
    $mobileAction = basename(str_replace('.php', '', $endpoint));
    if (in_array($mobileAction, ['send-otp', 'verify-otp', 'resend-otp', 'verification-status'], true)) {
        $_GET['action'] = $mobileAction;
        $targetFile = dirname(__DIR__) . '/backend/api/mobile_verify.php';
        if (file_exists($targetFile)) {
            require $targetFile;
            exit;
        }
    }
}

$endpoint = basename($endpoint);
if (!str_ends_with($endpoint, '.php') && !empty($endpoint)) {
    $endpoint .= '.php';
}

$backendFile = dirname(__DIR__) . '/backend/api/' . $endpoint;

if (!empty($endpoint) && file_exists($backendFile)) {
    try {
        require $backendFile;
    } catch (\Throwable $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => 'Server error: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Default response if no specific endpoint matched
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => true,
    'portal' => 'Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)',
    'status' => 'API Gateway Online',
    'timestamp' => date('c'),
    'endpoints' => [
        'services' => '/backend/api/services.php',
        'submit' => '/backend/api/submit.php',
        'track' => '/backend/api/track.php',
        'auth' => '/backend/api/auth.php',
        'applications' => '/backend/api/applications.php',
        'verify' => '/backend/api/verify.php',
        'ayushman' => '/backend/api/ayushman.php',
        'payment' => '/backend/api/payment.php',
        'documents' => '/backend/api/documents.php',
        'stats' => '/backend/api/stats.php',
        'ai_assistant' => '/backend/api/ai-assistant.php',
        'mobile_verify' => '/backend/api/mobile_verify.php'
    ]
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit;
