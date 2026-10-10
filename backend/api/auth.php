<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Complete Production Authentication API
 * Supports Citizen & Operator Login, Sign-Up, Google OAuth 2.0, Password Recovery, and Persistent Sessions
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/mail_service.php';
require_once __DIR__ . '/../config/google_auth.php';
require_once __DIR__ . '/../config/sms_provider.php';

ensureSecureSession();

$action = $_GET['action'] ?? $_POST['action'] ?? 'login';
$pdo = Database::getConnection();
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// Rate Limiting Helper for Authentication
function checkAuthRateLimit(PDO $pdo, string $action, string $identifier, int $maxAttempts = 5, int $lockoutSeconds = 600): array {
    $now = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare("SELECT * FROM auth_rate_limits WHERE action = :act AND identifier = :id");
    $stmt->execute([':act' => $action, ':id' => $identifier]);
    $rec = $stmt->fetch();

    if ($rec) {
        if (!empty($rec['locked_until']) && strtotime($rec['locked_until']) > time()) {
            $remaining = strtotime($rec['locked_until']) - time();
            return [
                'allowed' => false,
                'retry_after' => $remaining,
                'message' => "ઘણા ખોટા પ્રયાસો થયા છે. કૃપા કરીને {$remaining} સેકન્ડ પછી પ્રયાસ કરો. (Too many failed attempts. Try again in {$remaining}s.)"
            ];
        }

        // If lockout expired, reset
        if (!empty($rec['locked_until']) && strtotime($rec['locked_until']) <= time()) {
            $pdo->prepare("DELETE FROM auth_rate_limits WHERE id = :id")->execute([':id' => $rec['id']]);
            return ['allowed' => true];
        }

        if ((int)$rec['hit_count'] >= $maxAttempts) {
            $lockUntil = date('Y-m-d H:i:s', time() + $lockoutSeconds);
            $pdo->prepare("UPDATE auth_rate_limits SET locked_until = :l WHERE id = :id")->execute([':l' => $lockUntil, ':id' => $rec['id']]);
            return [
                'allowed' => false,
                'retry_after' => $lockoutSeconds,
                'message' => "સુરક્ષા કારણોસર એકાઉન્ટ લૉક કરવામાં આવ્યું છે. થોડા સમય બાદ પ્રયાસ કરો. (Account locked temporarily for security.)"
            ];
        }
    }

    return ['allowed' => true];
}

function recordAuthFailure(PDO $pdo, string $action, string $identifier): void {
    $stmt = $pdo->prepare("SELECT id, hit_count FROM auth_rate_limits WHERE action = :act AND identifier = :id");
    $stmt->execute([':act' => $action, ':id' => $identifier]);
    $rec = $stmt->fetch();

    if ($rec) {
        $pdo->prepare("UPDATE auth_rate_limits SET hit_count = hit_count + 1, last_attempt_at = datetime('now', 'localtime') WHERE id = :id")
            ->execute([':id' => $rec['id']]);
    } else {
        $pdo->prepare("INSERT INTO auth_rate_limits (action, identifier, hit_count, first_attempt_at, last_attempt_at) VALUES (:act, :id, 1, datetime('now', 'localtime'), datetime('now', 'localtime'))")
            ->execute([':act' => $action, ':id' => $identifier]);
    }
}

function clearAuthFailures(PDO $pdo, string $action, string $identifier): void {
    $stmt = $pdo->prepare("DELETE FROM auth_rate_limits WHERE action = :act AND identifier = :id");
    $stmt->execute([':act' => $action, ':id' => $identifier]);
}

try {
    switch ($action) {
        // ====================================================================
        // 1. LOGIN (Citizens & Operators / Supervisors)
        // ====================================================================
        case 'login':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'POST પદ્ધતિ જરૂરી છે'], 405);
            }

            $loginInput = trim($_POST['email'] ?? $_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $rememberMe = !empty($_POST['remember_me']);

            if (empty($loginInput) || empty($password)) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'ઈમેલ / યુઝરનેમ અને પાસવર્ડ દાખલ કરો (Email/Username and password required)'
                ], 400);
            }

            // Rate Limit check
            $rateCheck = checkAuthRateLimit($pdo, 'login', "ip:$clientIp", 7, 900);
            if (!$rateCheck['allowed']) {
                sendJsonResponse(['success' => false, 'error' => $rateCheck['message'], 'locked' => true], 429);
            }

            // Find user by username OR email
            $stmt = $pdo->prepare("
                SELECT * FROM users 
                WHERE (LOWER(username) = LOWER(:u) OR LOWER(email) = LOWER(:u)) 
                AND is_active = 1 
                LIMIT 1
            ");
            $stmt->execute([':u' => $loginInput]);
            $user = $stmt->fetch();

            if (!$user || empty($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
                recordAuthFailure($pdo, 'login', "ip:$clientIp");
                recordAuthFailure($pdo, 'login', "user:$loginInput");
                sendJsonResponse([
                    'success' => false,
                    'error' => 'ખોટો ઈમેલ અથવા પાસવર્ડ. કૃપા કરીને ફરી પ્રયાસ કરો. (Invalid credentials)'
                ], 401);
            }

            // Authentication succeeded: clear failures and rotate session ID
            clearAuthFailures($pdo, 'login', "ip:$clientIp");
            clearAuthFailures($pdo, 'login', "user:$loginInput");
            session_regenerate_id(true);

            // Populate Session
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = $user['username'] ?? explode('@', $user['email'] ?? 'citizen')[0];
            $_SESSION['email'] = $user['email'] ?? '';
            $_SESSION['role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['mobile'] = $user['mobile'] ?? '';
            $_SESSION['avatar_url'] = $user['avatar_url'] ?? '';
            $_SESSION['taluka'] = $user['taluka_office'] ?? 'સાણંદ (અમદાવાદ)';
            $_SESSION['counter_no'] = $user['counter_no'] ?? 'Citizen';

            // Handle Remember Me (Split Selector/Validator token)
            if ($rememberMe) {
                $selector = bin2hex(random_bytes(16));
                $validator = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $validator);
                $expiresAt = date('Y-m-d H:i:s', time() + (86400 * 30)); // 30 days

                $pdo->prepare("
                    INSERT INTO user_sessions (user_id, selector, token_hash, expires_at, ip_address, user_agent)
                    VALUES (:uid, :sel, :th, :exp, :ip, :ua)
                ")->execute([
                    ':uid' => $user['id'],
                    ':sel' => $selector,
                    ':th' => $tokenHash,
                    ':exp' => $expiresAt,
                    ':ip' => $clientIp,
                    ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)
                ]);

                // Set cookie: selector:validator
                $cookieValue = $selector . ':' . $validator;
                setcookie('smart_seva_remember', $cookieValue, [
                    'expires' => time() + (86400 * 30),
                    'path' => '/',
                    'domain' => '',
                    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }

            $redirectUrl = in_array($user['role'], ['operator', 'supervisor', 'admin']) 
                ? 'operator.html' 
                : 'index.html';

            $_SESSION['last_activity'] = time();
            $csrfToken = getCsrfToken();

            sendJsonResponse([
                'success' => true,
                'message' => 'સફળતાપૂર્વક લૉગિન થયું (Login successful)',
                'redirect_url' => $redirectUrl,
                'csrf_token' => $csrfToken,
                'user' => [
                    'id' => (int)$user['id'],
                    'username' => $_SESSION['username'],
                    'email' => $user['email'],
                    'full_name' => $user['full_name'],
                    'mobile' => $user['mobile'],
                    'role' => $user['role'],
                    'avatar_url' => $user['avatar_url']
                ]
            ]);
            break;

        // ====================================================================
        // 2. REGISTER (Citizen Sign-Up)
        // ====================================================================
        case 'register':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે'], 405);
            }

            $fullName = sanitizeInput($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $rawMobile = $_POST['mobile'] ?? '';
            $mobile = SmsGateway::normalizeIndianMobile($rawMobile);
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            $termsAccepted = !empty($_POST['terms_accepted']);
            $mobileToken = trim($_POST['mobile_verification_token'] ?? '');

            // Field Validations
            if (empty($fullName) || mb_strlen($fullName) < 2) {
                sendJsonResponse(['success' => false, 'error' => 'કૃપા કરીને પૂરું નામ દાખલ કરો (Full name required)'], 400);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                sendJsonResponse(['success' => false, 'error' => 'માન્ય ઈમેલ એડ્રેસ દાખલ કરો (Valid email address required)'], 400);
            }

            if (!$mobile) {
                sendJsonResponse(['success' => false, 'error' => 'માન્ય ૧૦-અંકનો ભારતીય મોબાઈલ નંબર દાખલ કરો (Valid 10-digit Indian mobile required)'], 400);
            }

            if (strlen($password) < 8) {
                sendJsonResponse(['success' => false, 'error' => 'પાસવર્ડ ઓછામાં ઓછા ૮ અક્ષરનો હોવો જોઈએ (Password must be at least 8 characters)'], 400);
            }

            if ($password !== $confirmPassword) {
                sendJsonResponse(['success' => false, 'error' => 'પાસવર્ડ અને કન્ફર્મ પાસવર્ડ મેળ ખાતા નથી (Passwords do not match)'], 400);
            }

            if (!$termsAccepted) {
                sendJsonResponse(['success' => false, 'error' => 'કૃપા કરીને નિયમો અને શરતો સ્વીકારો (Please accept terms & conditions)'], 400);
            }

            // Check Duplicate Email
            $stmtCheckEmail = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:e)");
            $stmtCheckEmail->execute([':e' => $email]);
            if ($stmtCheckEmail->fetch()) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'આ ઈમેલ એડ્રેસ પહેલેથી જ નોંધાયેલું છે. કૃપા કરીને લૉગિન કરો. (Email is already registered. Please log in.)'
                ], 409);
            }

            // Check Duplicate Mobile
            $stmtCheckMob = $pdo->prepare("SELECT id FROM users WHERE mobile = :m");
            $stmtCheckMob->execute([':m' => $mobile]);
            if ($stmtCheckMob->fetch()) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'આ મોબાઈલ નંબર પહેલેથી જ નોંધાયેલો છે. કૃપા કરીને લૉગિન કરો. (Mobile number is already registered.)'
                ], 409);
            }

            // Check if mobile verified via OTP token
            $isMobileVerified = 0;
            $mobileVerifiedAt = null;
            if (!empty($mobileToken) && SmsGateway::validateVerificationToken($mobileToken, $mobile)) {
                $isMobileVerified = 1;
                $mobileVerifiedAt = date('Y-m-d H:i:s');
            }

            // Hash Password using standard secure bcrypt
            $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $username = strtolower(explode('@', $email)[0]) . '_' . mt_rand(100, 999);

            // Insert new user
            $stmtInsert = $pdo->prepare("
                INSERT INTO users (
                    username, email, mobile, password_hash, full_name, role,
                    email_verified, email_verified_at, mobile_verified, mobile_verified_at,
                    is_active, created_at, updated_at
                ) VALUES (
                    :u, :e, :m, :ph, :fn, 'citizen',
                    0, NULL, :mv, :mvat,
                    1, datetime('now', 'localtime'), datetime('now', 'localtime')
                )
            ");
            $stmtInsert->execute([
                ':u' => $username,
                ':e' => $email,
                ':m' => $mobile,
                ':ph' => $passwordHash,
                ':fn' => $fullName,
                ':mv' => $isMobileVerified,
                ':mvat' => $mobileVerifiedAt
            ]);
            $newUserId = (int)$pdo->lastInsertId();

            // Generate single-use Email Verification Token
            $emailToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $emailToken);
            $expiresAt = date('Y-m-d H:i:s', time() + (86400 * 2)); // 48 hours

            $pdo->prepare("
                INSERT INTO email_verifications (user_id, email, token_hash, expires_at, ip_address)
                VALUES (:uid, :e, :th, :exp, :ip)
            ")->execute([
                ':uid' => $newUserId,
                ':e' => $email,
                ':th' => $tokenHash,
                ':exp' => $expiresAt,
                ':ip' => $clientIp
            ]);

            // Dispatch Verification Email
            $baseUrl = rtrim((string)env('APP_URL', 'http://127.0.0.1:8000'), '/');
            $verifyLink = "{$baseUrl}/backend/api/auth.php?action=verify-email&token={$emailToken}&email=" . urlencode($email);
            MailService::sendEmailVerificationEmail($email, $fullName, $verifyLink);

            // Auto-login registered citizen
            session_regenerate_id(true);
            $_SESSION['user_id'] = $newUserId;
            $_SESSION['username'] = $username;
            $_SESSION['email'] = $email;
            $_SESSION['role'] = 'citizen';
            $_SESSION['full_name'] = $fullName;
            $_SESSION['mobile'] = $mobile;
            $_SESSION['avatar_url'] = null;
            $_SESSION['taluka'] = 'સાણંદ (અમદાવાદ)';
            $_SESSION['counter_no'] = 'Citizen';

            sendJsonResponse([
                'success' => true,
                'message' => 'ખાતું સફળતાપૂર્વક બની ગયું! (Account registered successfully)',
                'redirect_url' => 'index.html',
                'user' => [
                    'id' => $newUserId,
                    'email' => $email,
                    'full_name' => $fullName,
                    'mobile' => $mobile,
                    'role' => 'citizen',
                    'email_verified' => false,
                    'mobile_verified' => (bool)$isMobileVerified
                ]
            ], 201);
            break;

        // ====================================================================
        // 3. GOOGLE OAUTH 2.0 / OPENID CONNECT
        // ====================================================================
        case 'google-auth':
        case 'google-redirect':
            $baseUrl = rtrim((string)env('APP_URL', 'http://127.0.0.1:8000'), '/');
            $callbackUrl = "{$baseUrl}/backend/api/auth.php?action=google-callback";
            try {
                $authUrl = GoogleAuth::getAuthUrl($callbackUrl);
                header("Location: {$authUrl}");
                exit;
            } catch (Exception $e) {
                header("Location: /public/login.html?error=" . urlencode($e->getMessage()));
                exit;
            }
            break;

        case 'google-callback':
            $baseUrl = rtrim((string)env('APP_URL', 'http://127.0.0.1:8000'), '/');
            $callbackUrl = "{$baseUrl}/backend/api/auth.php?action=google-callback";

            if (!empty($_GET['error'])) {
                header("Location: /public/login.html?error=cancelled");
                exit;
            }

            $code = $_GET['code'] ?? '';
            $state = $_GET['state'] ?? '';

            if (empty($code)) {
                header("Location: /public/login.html?error=invalid_request");
                exit;
            }

            $googleData = GoogleAuth::handleCallback($code, $state, $callbackUrl);
            if (!$googleData['success']) {
                header("Location: /public/login.html?error=" . urlencode($googleData['error']));
                exit;
            }

            // Google Token verified successfully! Handle account linking / creation
            $user = handleGoogleAccountLogin($pdo, $googleData);

            // Setup session
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = $user['username'] ?? explode('@', $user['email'])[0];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['mobile'] = $user['mobile'] ?? '';
            $_SESSION['avatar_url'] = $user['avatar_url'] ?? '';
            $_SESSION['taluka'] = $user['taluka_office'] ?? 'સાણંદ (અમદાવાદ)';

            $redirect = in_array($user['role'], ['operator', 'supervisor', 'admin']) 
                ? '/public/operator.html' 
                : '/public/index.html?login=google_success';
            header("Location: {$redirect}");
            exit;
            break;

        case 'google-credential':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'POST method required'], 405);
            }

            $idToken = $_POST['credential'] ?? '';
            if (empty($idToken)) {
                sendJsonResponse(['success' => false, 'error' => 'Missing Google credential token'], 400);
            }

            $googleData = GoogleAuth::verifyIdToken($idToken);
            if (!$googleData['success']) {
                sendJsonResponse(['success' => false, 'error' => $googleData['error']], 401);
            }

            $user = handleGoogleAccountLogin($pdo, $googleData);

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = $user['username'] ?? explode('@', $user['email'])[0];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['mobile'] = $user['mobile'] ?? '';
            $_SESSION['avatar_url'] = $user['avatar_url'] ?? '';
            $_SESSION['taluka'] = $user['taluka_office'] ?? 'સાણંદ (અમદાવાદ)';

            $redirectUrl = in_array($user['role'], ['operator', 'supervisor', 'admin']) ? 'operator.html' : 'index.html';

            sendJsonResponse([
                'success' => true,
                'message' => 'Google વડે સફળતાપૂર્વક લૉગિન થયું!',
                'redirect_url' => $redirectUrl,
                'user' => [
                    'id' => (int)$user['id'],
                    'email' => $user['email'],
                    'full_name' => $user['full_name'],
                    'role' => $user['role'],
                    'avatar_url' => $user['avatar_url']
                ]
            ]);
            break;

        // ====================================================================
        // 4. FORGOT PASSWORD (Safe Generic Recovery Link)
        // ====================================================================
        case 'forgot-password':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'POST method required'], 405);
            }

            $email = strtolower(trim($_POST['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                sendJsonResponse(['success' => false, 'error' => 'માન્ય ઈમેલ એડ્રેસ દાખલ કરો'], 400);
            }

            // Rate Limit (Max 4 requests per 15 minutes)
            $rateCheck = checkAuthRateLimit($pdo, 'forgot_pw', "ip:$clientIp", 4, 900);
            if (!$rateCheck['allowed']) {
                sendJsonResponse(['success' => false, 'error' => $rateCheck['message']], 429);
            }

            $stmtUser = $pdo->prepare("SELECT id, full_name, email FROM users WHERE LOWER(email) = LOWER(:e) AND is_active = 1");
            $stmtUser->execute([':e' => $email]);
            $user = $stmtUser->fetch();

            if ($user) {
                // Generate secure single-use token
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);
                $expiresAt = date('Y-m-d H:i:s', time() + (20 * 60)); // 20 minutes expiration

                $pdo->prepare("
                    INSERT INTO password_resets (email, token_hash, expires_at, ip_address)
                    VALUES (:e, :th, :exp, :ip)
                ")->execute([
                    ':e' => $user['email'],
                    ':th' => $tokenHash,
                    ':exp' => $expiresAt,
                    ':ip' => $clientIp
                ]);

                $baseUrl = rtrim((string)env('APP_URL', 'http://127.0.0.1:8000'), '/');
                $resetLink = "{$baseUrl}/public/reset-password.html?token={$rawToken}&email=" . urlencode($user['email']);

                MailService::sendPasswordResetEmail($user['email'], $user['full_name'], $resetLink, 20);
            } else {
                recordAuthFailure($pdo, 'forgot_pw', "ip:$clientIp");
            }

            // Always return a generic success message to prevent user enumeration
            sendJsonResponse([
                'success' => true,
                'message' => 'જો આ ઈમેલ નોંધાયેલું હશે, તો પાસવર્ડ રીસેટ કરવાની લિંક મોકલવામાં આવી છે. કૃપા કરીને તમારું ઇનબોક્સ તપાસો. (If this email is registered, a password reset link has been sent.)'
            ]);
            break;

        // ====================================================================
        // 5. RESET PASSWORD
        // ====================================================================
        case 'reset-password':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'POST method required'], 405);
            }

            $email = strtolower(trim($_POST['email'] ?? ''));
            $rawToken = trim($_POST['token'] ?? '');
            $newPassword = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (empty($rawToken)) {
                sendJsonResponse(['success' => false, 'error' => 'અમાન્ય અથવા અધૂરી વિનંતી (Invalid reset token)'], 400);
            }

            if (strlen($newPassword) < 8) {
                sendJsonResponse(['success' => false, 'error' => 'પાસવર્ડ ઓછામાં ઓછા ૮ અક્ષરનો હોવો જોઈએ (Password min 8 chars)'], 400);
            }

            if ($newPassword !== $confirmPassword) {
                sendJsonResponse(['success' => false, 'error' => 'પાસવર્ડ મેળ ખાતા નથી (Passwords do not match)'], 400);
            }

            $tokenHash = hash('sha256', $rawToken);

            if (!empty($email)) {
                $stmtReset = $pdo->prepare("
                    SELECT * FROM password_resets 
                    WHERE LOWER(email) = LOWER(:e) AND token_hash = :th AND used_at IS NULL
                    ORDER BY id DESC LIMIT 1
                ");
                $stmtReset->execute([':e' => $email, ':th' => $tokenHash]);
            } else {
                $stmtReset = $pdo->prepare("
                    SELECT * FROM password_resets 
                    WHERE token_hash = :th AND used_at IS NULL
                    ORDER BY id DESC LIMIT 1
                ");
                $stmtReset->execute([':th' => $tokenHash]);
            }
            $resetRecord = $stmtReset->fetch();

            if (!$resetRecord) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'આ લિંક અમાન્ય છે અથવા તેનો ઉપયોગ થઈ ચૂક્યો છે. (Invalid or already used reset link)'
                ], 400);
            }

            if (strtotime($resetRecord['expires_at']) < time()) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'આ પાસવર્ડ રીસેટ લિંકની મુદત (૨૦ મિનિટ) પૂરી થઈ ગઈ છે. ફરી વિનંતી કરો. (Reset link has expired.)'
                ], 400);
            }

            // Token is valid! Update user password
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare("
                UPDATE users 
                SET password_hash = :ph, updated_at = datetime('now', 'localtime') 
                WHERE LOWER(email) = LOWER(:e)
            ")->execute([':ph' => $newHash, ':e' => $email]);

            // Invalidate the reset token
            $pdo->prepare("
                UPDATE password_resets 
                SET used_at = datetime('now', 'localtime') 
                WHERE id = :id
            ")->execute([':id' => $resetRecord['id']]);

            // Invalidate all existing remember-me sessions for this user
            $pdo->prepare("DELETE FROM user_sessions WHERE user_id = (SELECT id FROM users WHERE LOWER(email) = LOWER(:e))")
                ->execute([':e' => $email]);

            sendJsonResponse([
                'success' => true,
                'message' => 'પાસવર્ડ સફળતાપૂર્વક બદલાયો છે! હવે નવા પાસવર્ડ વડે લૉગિન કરો. (Password has been reset successfully! Please log in.)'
            ]);
            break;

        // ====================================================================
        // 6. VERIFY EMAIL
        // ====================================================================
        case 'verify-email':
            $rawToken = trim($_GET['token'] ?? $_POST['token'] ?? '');
            $email = strtolower(trim($_GET['email'] ?? $_POST['email'] ?? ''));

            if (empty($rawToken)) {
                sendJsonResponse(['success' => false, 'error' => 'અમાન્ય ટોકન'], 400);
            }

            $tokenHash = hash('sha256', $rawToken);
            $stmtV = $pdo->prepare("
                SELECT * FROM email_verifications 
                WHERE token_hash = :th AND verified_at IS NULL
                ORDER BY id DESC LIMIT 1
            ");
            $stmtV->execute([':th' => $tokenHash]);
            $vRecord = $stmtV->fetch();

            if (!$vRecord || strtotime($vRecord['expires_at']) < time()) {
                if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                    header("Location: /public/login.html?error=verify_link_expired");
                    exit;
                }
                sendJsonResponse(['success' => false, 'error' => 'વેરિફિકેશન લિંક અમાન્ય અથવા સમાપ્ત થઈ ગઈ છે.'], 400);
            }

            // Mark user email verified
            $pdo->prepare("UPDATE users SET email_verified = 1, email_verified_at = datetime('now', 'localtime') WHERE id = :uid")
                ->execute([':uid' => $vRecord['user_id']]);
            $pdo->prepare("UPDATE email_verifications SET verified_at = datetime('now', 'localtime') WHERE id = :id")
                ->execute([':id' => $vRecord['id']]);

            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                header("Location: /public/login.html?email_verified=1");
                exit;
            }

            sendJsonResponse(['success' => true, 'message' => 'ઈમેલ સફળતાપૂર્વક ચકાસાયેલ છે! (Email verified successfully)']);
            break;

        // ====================================================================
        // 7. CURRENT USER (Session check & Remember Me restoration)
        // ====================================================================
        case 'me':
            // 1. If active in session
            if (!empty($_SESSION['user_id'])) {
                $_SESSION['last_activity'] = time();
                sendJsonResponse([
                    'success' => true,
                    'logged_in' => true,
                    'csrf_token' => getCsrfToken(),
                    'user' => [
                        'id' => $_SESSION['user_id'],
                        'username' => $_SESSION['username'],
                        'email' => $_SESSION['email'] ?? '',
                        'full_name' => $_SESSION['full_name'],
                        'mobile' => $_SESSION['mobile'] ?? '',
                        'role' => $_SESSION['role'],
                        'avatar_url' => $_SESSION['avatar_url'] ?? '',
                        'taluka_office' => $_SESSION['taluka'] ?? '',
                        'counter_no' => $_SESSION['counter_no'] ?? ''
                    ]
                ]);
            }

            // 2. Try restoring from persistent Remember Me cookie
            if (!empty($_COOKIE['smart_seva_remember'])) {
                $parts = explode(':', $_COOKIE['smart_seva_remember']);
                if (count($parts) === 2) {
                    [$selector, $validator] = $parts;
                    $stmtSess = $pdo->prepare("SELECT * FROM user_sessions WHERE selector = :sel AND expires_at > datetime('now', 'localtime') LIMIT 1");
                    $stmtSess->execute([':sel' => $selector]);
                    $sessionRecord = $stmtSess->fetch();

                    if ($sessionRecord && hash_equals($sessionRecord['token_hash'], hash('sha256', $validator))) {
                        // Valid Remember Me token! Fetch user and restore session
                        $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = :id AND is_active = 1");
                        $stmtUser->execute([':id' => $sessionRecord['user_id']]);
                        $u = $stmtUser->fetch();

                        if ($u) {
                            session_regenerate_id(true);
                            $_SESSION['user_id'] = (int)$u['id'];
                            $_SESSION['username'] = $u['username'] ?? explode('@', $u['email'])[0];
                            $_SESSION['email'] = $u['email'];
                            $_SESSION['role'] = $u['role'];
                            $_SESSION['full_name'] = $u['full_name'];
                            $_SESSION['mobile'] = $u['mobile'] ?? '';
                            $_SESSION['avatar_url'] = $u['avatar_url'] ?? '';
                            $_SESSION['taluka'] = $u['taluka_office'] ?? '';
                            $_SESSION['counter_no'] = $u['counter_no'] ?? '';
                            $_SESSION['last_activity'] = time();

                            sendJsonResponse([
                                'success' => true,
                                'logged_in' => true,
                                'csrf_token' => getCsrfToken(),
                                'user' => [
                                    'id' => (int)$u['id'],
                                    'username' => $_SESSION['username'],
                                    'email' => $u['email'],
                                    'full_name' => $u['full_name'],
                                    'mobile' => $u['mobile'],
                                    'role' => $u['role'],
                                    'avatar_url' => $u['avatar_url'],
                                    'taluka_office' => $u['taluka_office'],
                                    'counter_no' => $u['counter_no']
                                ]
                            ]);
                        }
                    }
                }
            }

            sendJsonResponse(['success' => true, 'logged_in' => false, 'csrf_token' => getCsrfToken()]);
            break;

        case 'csrf-token':
            sendJsonResponse([
                'success' => true,
                'csrf_token' => getCsrfToken()
            ]);
            break;

        // ====================================================================
        // 8. LOGOUT
        // ====================================================================
        case 'logout':
            // Clear Remember Me session if cookie exists
            if (!empty($_COOKIE['smart_seva_remember'])) {
                $parts = explode(':', $_COOKIE['smart_seva_remember']);
                if (count($parts) === 2) {
                    $pdo->prepare("DELETE FROM user_sessions WHERE selector = :sel")->execute([':sel' => $parts[0]]);
                }
                setcookie('smart_seva_remember', '', time() - 3600, '/', '', false, true);
            }

            $_SESSION = [];
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $params["path"], $params["domain"],
                    $params["secure"], $params["httponly"]
                );
            }
            session_destroy();

            sendJsonResponse(['success' => true, 'message' => 'સફળતાપૂર્વક લૉગઆઉટ થયું (Logged out)']);
            break;

        default:
            sendJsonResponse(['success' => false, 'error' => 'અમાન્ય ક્રિયા (Invalid action)'], 400);
    }

} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => 'સર્વર ક્ષતિ: ' . $e->getMessage()], 500);
}

/**
 * Handle account lookup and creation for Google OAuth
 */
function handleGoogleAccountLogin(PDO $pdo, array $googleData): array {
    $googleId = $googleData['google_id'];
    $email = strtolower($googleData['email']);
    $name = $googleData['name'];
    $avatar = $googleData['picture'];

    // 1. Check if user with this google_id already exists
    $stmt = $pdo->prepare("SELECT * FROM users WHERE google_id = :gid AND is_active = 1");
    $stmt->execute([':gid' => $googleId]);
    $user = $stmt->fetch();

    if ($user) {
        // Update avatar if changed
        if (!empty($avatar) && $user['avatar_url'] !== $avatar) {
            $pdo->prepare("UPDATE users SET avatar_url = :av WHERE id = :id")->execute([':av' => $avatar, ':id' => $user['id']]);
            $user['avatar_url'] = $avatar;
        }
        return $user;
    }

    // 2. Check if user with this verified email already exists
    $stmtEmail = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(:e) AND is_active = 1");
    $stmtEmail->execute([':e' => $email]);
    $userEmail = $stmtEmail->fetch();

    if ($userEmail) {
        // Securely link Google account
        $pdo->prepare("
            UPDATE users 
            SET google_id = :gid, email_verified = 1, avatar_url = COALESCE(avatar_url, :av), updated_at = datetime('now', 'localtime')
            WHERE id = :id
        ")->execute([
            ':gid' => $googleId,
            ':av' => $avatar,
            ':id' => $userEmail['id']
        ]);
        $userEmail['google_id'] = $googleId;
        $userEmail['avatar_url'] = $userEmail['avatar_url'] ?: $avatar;
        return $userEmail;
    }

    // 3. Brand new Citizen account via Google
    $username = strtolower(explode('@', $email)[0]) . '_' . mt_rand(100, 999);
    $stmtInsert = $pdo->prepare("
        INSERT INTO users (
            username, email, password_hash, full_name, role,
            email_verified, email_verified_at, google_id, avatar_url,
            is_active, created_at, updated_at
        ) VALUES (
            :u, :e, NULL, :fn, 'citizen',
            1, datetime('now', 'localtime'), :gid, :av,
            1, datetime('now', 'localtime'), datetime('now', 'localtime')
        )
    ");
    $stmtInsert->execute([
        ':u' => $username,
        ':e' => $email,
        ':fn' => $name,
        ':gid' => $googleId,
        ':av' => $avatar
    ]);

    $newId = (int)$pdo->lastInsertId();
    $stmtNew = $pdo->prepare("SELECT * FROM users WHERE id = :id");
    $stmtNew->execute([':id' => $newId]);
    return $stmtNew->fetch();
}
