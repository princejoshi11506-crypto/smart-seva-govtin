<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Security, Privacy, RBAC, CSRF, and Aadhaar Masking Layer
 * Compliant with Aadhaar Act 2016, Indian IT Act 2000 & CERT-In Guidelines
 */

declare(strict_types=1);

// Apply defensive HTTP security headers to all responses
function applySecurityHeaders(): void {
    if (headers_sent()) return;

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), camera=(self), microphone=()');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Managed CORS policy protecting authenticated sessions from wildcard origins
function applyCorsHeaders(?string $explicitOrigin = null): void {
    if (headers_sent()) return;

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowedOrigins = [
        'http://127.0.0.1:8000',
        'http://localhost:8000',
        'http://127.0.0.1:3000',
        'http://localhost:3000'
    ];
    if (function_exists('env')) {
        $appUrl = env('APP_URL');
        if ($appUrl && !in_array($appUrl, $allowedOrigins, true)) {
            $allowedOrigins[] = rtrim($appUrl, '/');
        }
    }

    if (!empty($origin) && in_array(rtrim($origin, '/'), $allowedOrigins, true)) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
    } elseif ($explicitOrigin !== null) {
        header("Access-Control-Allow-Origin: $explicitOrigin");
    } else {
        header('Access-Control-Allow-Origin: ' . (!empty($origin) ? $origin : '*'));
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-CSRF-Token');
}

// Ensure secure, hardened session settings
function ensureSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        if (!headers_sent()) {
            $sessPath = session_save_path() ?: sys_get_temp_dir();
            if (!is_dir($sessPath) || !is_writable($sessPath)) {
                @session_save_path(sys_get_temp_dir());
            }
            @ini_set('session.cookie_httponly', '1');
            @ini_set('session.use_only_cookies', '1');
            @ini_set('session.use_trans_sid', '0');
            if ($isHttps) {
                @ini_set('session.cookie_secure', '1');
            }

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }

        @session_start();
    }
}

// Enable UTF-8 JSON response headers with full security protection
function sendJsonResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    applySecurityHeaders();
    applyCorsHeaders();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Handle preflight OPTIONS request
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    applySecurityHeaders();
    applyCorsHeaders();
    header('Access-Control-Max-Age: 86400');
    exit(0);
}

// Aadhaar Masking & Hashing helper
function maskAadhaar(string $aadhaar): array {
    $clean = preg_replace('/\D/', '', $aadhaar);
    if (strlen($clean) !== 12) {
        throw new InvalidArgumentException("અમાન્ય આધાર નંબર (Invalid 12-digit Aadhaar number)");
    }
    
    // Store only SHA-256 hash for deduplication/lookup
    $salt = "SmartSevaGujarat_GSDC_2026";
    $aadhaarHash = hash('sha256', $clean . $salt);
    
    // Last 4 digits for verification slip display: XXXXXXXX1234
    $last4 = substr($clean, -4);
    $masked = 'XXXXXXXX' . $last4;

    return [
        'hash' => $aadhaarHash,
        'last4' => $last4,
        'masked' => $masked
    ];
}

// Sanitize user text inputs
function sanitizeInput(?string $data): string {
    if ($data === null) return '';
    $data = trim($data);
    $data = stripslashes($data);
    return htmlspecialchars($data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Audit trail logger
function logAudit(PDO $pdo, int $applicationId, ?int $userId, string $action, ?string $prevStatus, string $newStatus, string $remarks = ''): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (application_id, user_id, action, previous_status, new_status, remarks, ip_address, created_at)
        VALUES (:app_id, :user_id, :action, :prev_status, :new_status, :remarks, :ip, datetime('now', 'localtime'))
    ");
    $stmt->execute([
        ':app_id' => $applicationId,
        ':user_id' => $userId,
        ':action' => $action,
        ':prev_status' => $prevStatus,
        ':new_status' => $newStatus,
        ':remarks' => $remarks,
        ':ip' => $ip
    ]);
}

// Anti-CSRF Token Generation and Verification
function getCsrfToken(): string {
    ensureSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token = null): bool {
    ensureSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }
    if ($token === null) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
    }
    return hash_equals($_SESSION['csrf_token'], (string)$token);
}

function requireCsrfToken(): void {
    if (!verifyCsrfToken()) {
        sendJsonResponse([
            'success' => false,
            'error' => 'સુરક્ષા ટોકન (CSRF) અમાન્ય અથવા ગેરહાજર છે. (Invalid or missing CSRF token)',
            'code' => 'CSRF_INVALID'
        ], 403);
    }
}

// Session authentication & Role-Based Access Control (RBAC) check
function requireAuth(?array $allowedRoles = null): array {
    ensureSecureSession();

    if (empty($_SESSION['user_id'])) {
        sendJsonResponse([
            'success' => false,
            'error' => 'પ્રવેશ અમાન્ય છે. મહેરબાની કરીને ફરી લોગિન કરો. (Unauthorized session)',
            'code' => 'AUTH_REQUIRED'
        ], 401);
    }

    // Session inactivity timeout check (30 minutes default)
    $maxIdleSeconds = 1800;
    if (!empty($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity'] > $maxIdleSeconds)) {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        @session_destroy();
        sendJsonResponse([
            'success' => false,
            'error' => 'સત્ર સમાપ્ત થઈ ગયું છે. સુરક્ષા કારણોસર ફરીથી લોગિન કરો. (Session expired due to inactivity)',
            'code' => 'SESSION_EXPIRED'
        ], 401);
    }
    $_SESSION['last_activity'] = time();

    $role = (string)($_SESSION['role'] ?? 'citizen');

    // Role-based authorization gate
    if ($allowedRoles !== null && !in_array($role, $allowedRoles, true)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'આ ક્રિયા માટે તમને પરવાનગી નથી. (Access forbidden: insufficient role permissions)',
            'code' => 'FORBIDDEN_ROLE',
            'required_roles' => $allowedRoles,
            'current_role' => $role
        ], 403);
    }

    return [
        'user_id' => (int)$_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'role' => $role,
        'full_name' => $_SESSION['full_name'] ?? '',
        'taluka' => $_SESSION['taluka'] ?? 'ગાંધીનગર / Sanand'
    ];
}

// Convenience wrapper for single or multiple role requirements
function requireRole(array|string $roles): array {
    $rolesArray = is_array($roles) ? $roles : [$roles];
    return requireAuth($rolesArray);
}

// Check role without throwing unauthorized error
function hasRole(array|string $roles): bool {
    ensureSecureSession();
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    $rolesArray = is_array($roles) ? $roles : [$roles];
    return in_array($_SESSION['role'] ?? '', $rolesArray, true);
}

// File upload validator and handler
function handleFileUpload(array $file, string $targetDir): array {
    $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf', 'image/webp'];
    $maxSize = 10 * 1024 * 1024; // 10 MB

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException("ફાઇલ અપલોડમાં ક્ષતિ આવી (Upload error code: " . $file['error'] . ")");
    }

    if ($file['size'] > $maxSize) {
        throw new RuntimeException("ફાઇલનું કદ 10MB કરતાં વધુ ન હોવું જોઈએ (File size exceeds 10MB limit)");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!in_array($mime, $allowedTypes)) {
        throw new RuntimeException("માત્ર PDF, JPG, PNG અથવા WebP ફાઇલો જ સ્વીકાર્ય છે (Invalid file type: $mime)");
    }

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $safeName = 'DOC_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . strtolower($ext);
    $destPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $safeName;

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        throw new RuntimeException("ફાઇલ સાચવવામાં અસમર્થ (Failed to save uploaded file)");
    }

    return [
        'file_name' => $safeName,
        'file_path' => 'uploads/' . $safeName,
        'mime_type' => $mime,
        'file_size' => $file['size']
    ];
}
