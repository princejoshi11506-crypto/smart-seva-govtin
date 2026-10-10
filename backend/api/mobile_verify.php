<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: Production Indian Mobile OTP Verification Endpoint
 * Compliant with Indian IT Act, TRAI DLT Guidelines & Kiosk Security Standards
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/sms_provider.php';

$pdo = Database::getConnection();

// Determine requested action
$action = $_GET['action'] ?? $_POST['action'] ?? '';
if (empty($action)) {
    // If route is /api/mobile/{action}
    $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (str_contains($path, 'send-otp')) {
        $action = 'send-otp';
    } elseif (str_contains($path, 'verify-otp')) {
        $action = 'verify-otp';
    } elseif (str_contains($path, 'resend-otp')) {
        $action = 'resend-otp';
    } elseif (str_contains($path, 'verification-status')) {
        $action = 'verification-status';
    }
}

$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// Rate Limiting Helpers
function checkRateLimit(PDO $pdo, string $identifier, string $action, int $maxRequests, int $windowSeconds): bool {
    $cutoff = date('Y-m-d H:i:s', time() - $windowSeconds);
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM otp_rate_limits 
        WHERE identifier = :ident AND action = :act AND requested_at >= :cutoff
    ");
    $stmt->execute([
        ':ident' => $identifier,
        ':act' => $action,
        ':cutoff' => $cutoff
    ]);
    $count = (int)$stmt->fetchColumn();
    return $count < $maxRequests;
}

function recordRateLimit(PDO $pdo, string $identifier, string $action): void {
    $stmt = $pdo->prepare("
        INSERT INTO otp_rate_limits (identifier, action, requested_at)
        VALUES (:ident, :act, datetime('now', 'localtime'))
    ");
    $stmt->execute([
        ':ident' => $identifier,
        ':act' => $action
    ]);
}

try {
    switch ($action) {
        // ====================================================================
        // 1. SEND OTP
        // ====================================================================
        case 'send-otp':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે (POST method required)'], 405);
            }

            $rawMobile = $_POST['mobile'] ?? '';
            $mobile = SmsGateway::normalizeIndianMobile($rawMobile);

            if (!$mobile) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'માન્ય ૧૦-અંકનો ભારતીય મોબાઈલ નંબર દાખલ કરો (Please enter a valid 10-digit Indian mobile number starting with 6-9)'
                ], 400);
            }

            // Rate Limit 1: IP-based (Max 15 requests per 15 minutes)
            if (!checkRateLimit($pdo, "ip:$clientIp", 'send_otp', 15, 900)) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'તમારા નેટવર્ક પરથી વધુ પડતી વિનંતીઓ થઈ છે. થોડીવાર પછી પ્રયાસ કરો. (Too many requests from your IP. Please try again later.)'
                ], 429);
            }

            // Rate Limit 2: Mobile-based (Max 5 requests per 60 minutes)
            if (!checkRateLimit($pdo, "mobile:$mobile", 'send_otp', 5, 3600)) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'આ નંબર માટે દૈનિક/કલાકની OTP મર્યાદા પૂર્ણ થઈ છે. થોડા સમય બાદ પ્રયાસ કરો. (Hourly OTP limit reached for this mobile number.)'
                ], 429);
            }

            // Check active challenge & 60-second cooldown
            $stmtCheck = $pdo->prepare("
                SELECT * FROM otp_verifications 
                WHERE mobile = :mobile AND is_verified = 0 
                ORDER BY id DESC LIMIT 1
            ");
            $stmtCheck->execute([':mobile' => $mobile]);
            $existing = $stmtCheck->fetch();

            if ($existing) {
                $now = time();
                $cooldownTime = strtotime($existing['resend_cooldown_until']);
                if ($cooldownTime > $now) {
                    $waitSec = $cooldownTime - $now;
                    sendJsonResponse([
                        'success' => false,
                        'error' => "કૃપા કરીને {$waitSec} સેકન્ડ પ્રતીક્ષા કરો (Please wait {$waitSec}s before requesting a new OTP)",
                        'cooldown_remaining' => $waitSec
                    ], 429);
                }
            }

            // Generate cryptographically secure OTP & unique salt
            $otp = SmsGateway::generateSecureOtp();
            $salt = SmsGateway::generateSalt();
            $otpHash = SmsGateway::hashOtp($otp, $salt);
            $e164 = SmsGateway::formatE164($mobile);

            $expiresAt = date('Y-m-d H:i:s', time() + 300); // 5 minutes validity
            $cooldownUntil = date('Y-m-d H:i:s', time() + 60); // 60 seconds cooldown

            // Save OTP challenge to database
            $stmtInsert = $pdo->prepare("
                INSERT INTO otp_verifications (
                    mobile, phone_e164, otp_hash, otp_salt, expires_at,
                    attempts_left, resend_cooldown_until, is_verified, ip_address, created_at, updated_at
                ) VALUES (
                    :mobile, :e164, :hash, :salt, :expires,
                    5, :cooldown, 0, :ip, datetime('now', 'localtime'), datetime('now', 'localtime')
                )
            ");
            $stmtInsert->execute([
                ':mobile' => $mobile,
                ':e164' => $e164,
                ':hash' => $otpHash,
                ':salt' => $salt,
                ':expires' => $expiresAt,
                ':cooldown' => $cooldownUntil,
                ':ip' => $clientIp
            ]);

            // Record rate limit hit
            recordRateLimit($pdo, "ip:$clientIp", 'send_otp');
            recordRateLimit($pdo, "mobile:$mobile", 'send_otp');

            // Dispatch SMS via configured provider
            $smsResult = SmsGateway::sendOtpSms($mobile, $otp);

            if (!$smsResult['success']) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'એસએમએસ સેવા સાથે જોડાણમાં ક્ષતિ આવી. કૃપા કરીને થોડીવાર પછી ફરી પ્રયાસ કરો. (Failed to deliver SMS. Please try again.)'
                ], 502);
            }

            sendJsonResponse([
                'success' => true,
                'message' => 'OTP તમારા મોબાઈલ નંબર પર મોકલી દેવાયો છે. (OTP sent successfully to +91 ' . substr($mobile, 0, 2) . '******' . substr($mobile, -2) . ')',
                'mobile' => $mobile,
                'phone_e164' => $e164,
                'resend_cooldown' => 60,
                'expires_in' => 300
            ]);
            break;

        // ====================================================================
        // 2. VERIFY OTP
        // ====================================================================
        case 'verify-otp':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે (POST method required)'], 405);
            }

            $rawMobile = $_POST['mobile'] ?? '';
            $submittedOtp = trim($_POST['otp'] ?? '');
            $mobile = SmsGateway::normalizeIndianMobile($rawMobile);

            if (!$mobile) {
                sendJsonResponse(['success' => false, 'error' => 'અમાન્ય મોબાઈલ નંબર (Invalid mobile number)'], 400);
            }

            if (!preg_match('/^\d{6}$/', $submittedOtp)) {
                sendJsonResponse(['success' => false, 'error' => 'માન્ય ૬-અંકનો OTP દાખલ કરો (Enter a valid 6-digit OTP)'], 400);
            }

            // Retrieve latest unverified challenge for this mobile
            $stmt = $pdo->prepare("
                SELECT * FROM otp_verifications 
                WHERE mobile = :mobile AND is_verified = 0 
                ORDER BY id DESC LIMIT 1
            ");
            $stmt->execute([':mobile' => $mobile]);
            $challenge = $stmt->fetch();

            if (!$challenge) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'કોઈ સક્રિય OTP વિનંતી મળી નથી અથવા મુદત પૂરી થઈ ગઈ છે. નવો OTP મેળવો. (No active OTP challenge found. Please request a new OTP.)'
                ], 400);
            }

            // Check expiration
            $now = time();
            $expiresTime = strtotime($challenge['expires_at']);
            if ($now > $expiresTime) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'OTP ની માન્યતા (૫ મિનિટ) પૂર્ણ થઈ ગઈ છે. કૃપા કરીને નવો OTP મેળવો. (OTP has expired. Please request a new OTP.)',
                    'expired' => true
                ], 400);
            }

            // Check remaining attempts
            $attemptsLeft = (int)$challenge['attempts_left'];
            if ($attemptsLeft <= 0) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'મહત્તમ પ્રયાસો પૂર્ણ થયા છે. સુરક્ષા કારણોસર નવો OTP મેળવો. (Maximum attempts exceeded. Please request a new OTP.)',
                    'locked' => true
                ], 429);
            }

            // Verify submitted OTP using constant-time comparison
            $computedHash = SmsGateway::hashOtp($submittedOtp, $challenge['otp_salt']);
            if (hash_equals($challenge['otp_hash'], $computedHash)) {
                // SUCCESS: Mark as verified and issue token
                $verificationToken = SmsGateway::generateVerificationToken($mobile);
                $verifiedAt = date('Y-m-d H:i:s');

                $stmtUpdate = $pdo->prepare("
                    UPDATE otp_verifications 
                    SET is_verified = 1,
                        verified_at = :vat,
                        verification_token = :token,
                        otp_hash = '',
                        updated_at = datetime('now', 'localtime')
                    WHERE id = :id
                ");
                $stmtUpdate->execute([
                    ':vat' => $verifiedAt,
                    ':token' => $verificationToken,
                    ':id' => $challenge['id']
                ]);

                // Bind strictly to session
                $_SESSION['verified_mobile'] = $mobile;
                $_SESSION['verification_token'] = $verificationToken;
                $_SESSION['verified_at'] = time();

                sendJsonResponse([
                    'success' => true,
                    'message' => 'મોબાઈલ નંબર સફળતાપૂર્વક ચકાસાયેલ છે! (Mobile number verified successfully)',
                    'mobile' => $mobile,
                    'phone_e164' => SmsGateway::formatE164($mobile),
                    'verification_token' => $verificationToken,
                    'verified_at' => $verifiedAt
                ]);
            } else {
                // FAILED: Decrement remaining attempts
                $newAttempts = $attemptsLeft - 1;
                $stmtDec = $pdo->prepare("
                    UPDATE otp_verifications 
                    SET attempts_left = :attempts,
                        updated_at = datetime('now', 'localtime')
                    WHERE id = :id
                ");
                $stmtDec->execute([
                    ':attempts' => $newAttempts,
                    ':id' => $challenge['id']
                ]);

                if ($newAttempts <= 0) {
                    sendJsonResponse([
                        'success' => false,
                        'error' => 'ખોટો OTP. બધા પ્રયાસો સમાપ્ત થયા. નવો OTP મેળવો. (Invalid OTP. All attempts exhausted. Request a new OTP.)',
                        'attempts_left' => 0,
                        'locked' => true
                    ], 400);
                } else {
                    sendJsonResponse([
                        'success' => false,
                        'error' => "ખોટો OTP કોડ. બાકી રહેલા પ્રયાસો: {$newAttempts} (Incorrect OTP. Attempts remaining: {$newAttempts})",
                        'attempts_left' => $newAttempts
                    ], 400);
                }
            }
            break;

        // ====================================================================
        // 3. RESEND OTP
        // ====================================================================
        case 'resend-otp':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJsonResponse(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે'], 405);
            }

            $rawMobile = $_POST['mobile'] ?? '';
            $mobile = SmsGateway::normalizeIndianMobile($rawMobile);

            if (!$mobile) {
                sendJsonResponse(['success' => false, 'error' => 'અમાન્ય મોબાઈલ નંબર'], 400);
            }

            // Check rate limits & cooldown
            if (!checkRateLimit($pdo, "ip:$clientIp", 'send_otp', 15, 900) ||
                !checkRateLimit($pdo, "mobile:$mobile", 'send_otp', 5, 3600)) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'OTP વિનંતી મર્યાદા ઓળંગાઈ ગઈ છે. કૃપા કરીને થોડા સમય બાદ પ્રયાસ કરો. (Rate limit exceeded. Please try again later.)'
                ], 429);
            }

            // Check active cooldown
            $stmtCheck = $pdo->prepare("
                SELECT * FROM otp_verifications 
                WHERE mobile = :mobile AND is_verified = 0 
                ORDER BY id DESC LIMIT 1
            ");
            $stmtCheck->execute([':mobile' => $mobile]);
            $existing = $stmtCheck->fetch();

            if ($existing) {
                $now = time();
                $cooldownTime = strtotime($existing['resend_cooldown_until']);
                if ($cooldownTime > $now) {
                    $waitSec = $cooldownTime - $now;
                    sendJsonResponse([
                        'success' => false,
                        'error' => "કૃપા કરીને {$waitSec} સેકન્ડ પ્રતીક્ષા કરો (Please wait {$waitSec}s)",
                        'cooldown_remaining' => $waitSec
                    ], 429);
                }
            }

            // Generate fresh OTP
            $otp = SmsGateway::generateSecureOtp();
            $salt = SmsGateway::generateSalt();
            $otpHash = SmsGateway::hashOtp($otp, $salt);
            $e164 = SmsGateway::formatE164($mobile);

            $expiresAt = date('Y-m-d H:i:s', time() + 300);
            $cooldownUntil = date('Y-m-d H:i:s', time() + 60);

            $stmtInsert = $pdo->prepare("
                INSERT INTO otp_verifications (
                    mobile, phone_e164, otp_hash, otp_salt, expires_at,
                    attempts_left, resend_cooldown_until, is_verified, ip_address, created_at, updated_at
                ) VALUES (
                    :mobile, :e164, :hash, :salt, :expires,
                    5, :cooldown, 0, :ip, datetime('now', 'localtime'), datetime('now', 'localtime')
                )
            ");
            $stmtInsert->execute([
                ':mobile' => $mobile,
                ':e164' => $e164,
                ':hash' => $otpHash,
                ':salt' => $salt,
                ':expires' => $expiresAt,
                ':cooldown' => $cooldownUntil,
                ':ip' => $clientIp
            ]);

            recordRateLimit($pdo, "ip:$clientIp", 'send_otp');
            recordRateLimit($pdo, "mobile:$mobile", 'send_otp');

            $smsResult = SmsGateway::sendOtpSms($mobile, $otp);
            if (!$smsResult['success']) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'એસએમએસ સેવા સાથે જોડાણમાં ક્ષતિ આવી. (SMS dispatch failed.)'
                ], 502);
            }

            sendJsonResponse([
                'success' => true,
                'message' => 'નવો OTP સફળતાપૂર્વક મોકલવામાં આવ્યો છે. (New OTP sent successfully)',
                'mobile' => $mobile,
                'resend_cooldown' => 60,
                'expires_in' => 300
            ]);
            break;

        // ====================================================================
        // 4. VERIFICATION STATUS
        // ====================================================================
        case 'verification-status':
            $rawMobile = $_GET['mobile'] ?? $_POST['mobile'] ?? '';
            $token = $_GET['token'] ?? $_POST['token'] ?? '';
            $mobile = SmsGateway::normalizeIndianMobile($rawMobile);

            if (!$mobile) {
                sendJsonResponse(['success' => false, 'error' => 'અમાન્ય મોબાઈલ નંબર'], 400);
            }

            $isVerified = false;
            $verifiedAt = null;

            // Check session
            if (!empty($_SESSION['verified_mobile']) && $_SESSION['verified_mobile'] === $mobile) {
                $isVerified = true;
                $verifiedAt = date('Y-m-d H:i:s', $_SESSION['verified_at'] ?? time());
            }

            // Check via token if token passed
            if (!$isVerified && !empty($token)) {
                if (SmsGateway::validateVerificationToken($token, $mobile)) {
                    $stmt = $pdo->prepare("
                        SELECT * FROM otp_verifications 
                        WHERE mobile = :mobile AND verification_token = :token AND is_verified = 1
                        ORDER BY id DESC LIMIT 1
                    ");
                    $stmt->execute([':mobile' => $mobile, ':token' => $token]);
                    $rec = $stmt->fetch();
                    if ($rec) {
                        $isVerified = true;
                        $verifiedAt = $rec['verified_at'];
                    }
                }
            }

            sendJsonResponse([
                'success' => true,
                'mobile' => $mobile,
                'is_verified' => $isVerified,
                'verified_at' => $verifiedAt
            ]);
            break;

        default:
            sendJsonResponse([
                'success' => false,
                'error' => 'અમાન્ય ક્રિયા (Invalid action). Available: send-otp, verify-otp, resend-otp, verification-status'
            ], 400);
    }
} catch (Exception $e) {
    sendJsonResponse([
        'success' => false,
        'error' => 'સર્વર ક્ષતિ: ' . $e->getMessage()
    ], 500);
}
