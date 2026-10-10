<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * SMS Gateway & OTP Engine
 * Supports MSG91, 2Factor, Twilio, Fast2SMS and Secure Local/Mock Gateway
 */

require_once __DIR__ . '/env.php';

class SmsGateway {
    /**
     * Normalize Indian mobile number to 10 digits.
     * Rejects numbers not matching the Indian standard (starts with 6,7,8,9 and exactly 10 digits).
     */
    public static function normalizeIndianMobile(string $input): ?string {
        $clean = preg_replace('/\D/', '', $input);
        
        // Handle +91 or 91 prefix
        if (strlen($clean) === 12 && str_starts_with($clean, '91')) {
            $clean = substr($clean, 2);
        } elseif (strlen($clean) === 11 && str_starts_with($clean, '0')) {
            $clean = substr($clean, 1);
        }

        // Indian mobile numbers must be 10 digits starting with 6, 7, 8, or 9
        if (preg_match('/^[6-9]\d{9}$/', $clean)) {
            return $clean;
        }

        return null;
    }

    /**
     * Formats normalized 10-digit mobile to E.164 format (+91XXXXXXXXXX)
     */
    public static function formatE164(string $normalized): string {
        return '+91' . $normalized;
    }

    /**
     * Generates a cryptographically secure 6-digit OTP
     */
    public static function generateSecureOtp(): string {
        return (string)random_int(100000, 999999);
    }

    /**
     * Securely hash OTP with unique salt using SHA-256
     */
    public static function hashOtp(string $otp, string $salt): string {
        $serverPepper = env('OTP_PEPPER_SECRET', 'SmartSevaGujarat_GSDC_OTP_Secret_2026');
        return hash('sha256', $salt . $otp . $serverPepper);
    }

    /**
     * Generates a unique cryptographic salt
     */
    public static function generateSalt(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * Generates a cryptographic verification token for successful OTP session binding
     */
    public static function generateVerificationToken(string $mobile): string {
        $serverPepper = env('OTP_PEPPER_SECRET', 'SmartSevaGujarat_GSDC_OTP_Secret_2026');
        $timestamp = time();
        $randomNonce = bin2hex(random_bytes(12));
        $payload = "$mobile|$timestamp|$randomNonce";
        $signature = hash_hmac('sha256', $payload, $serverPepper);
        return base64_encode("$payload|$signature");
    }

    /**
     * Validates a verification token
     */
    public static function validateVerificationToken(string $token, string $expectedMobile, int $maxAgeSeconds = 3600): bool {
        $decoded = base64_decode($token, true);
        if (!$decoded) return false;

        $parts = explode('|', $decoded);
        if (count($parts) !== 4) return false;

        [$mobile, $timestamp, $randomNonce, $signature] = $parts;
        if ($mobile !== $expectedMobile) return false;

        $now = time();
        $age = $now - (int)$timestamp;
        if ($age < 0 || $age > $maxAgeSeconds) return false;

        $serverPepper = env('OTP_PEPPER_SECRET', 'SmartSevaGujarat_GSDC_OTP_Secret_2026');
        $expectedSignature = hash_hmac('sha256', "$mobile|$timestamp|$randomNonce", $serverPepper);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Sends the SMS message through configured provider.
     * Returns array: ['success' => bool, 'provider' => string, 'message_id' => ?string, 'error' => ?string]
     */
    public static function sendOtpSms(string $mobile10, string $otp): array {
        $provider = strtolower((string)env('SMS_PROVIDER', 'mock'));
        $e164 = self::formatE164($mobile10);
        $smsText = sprintf(
            (string)env('SMS_OTP_TEMPLATE', 'તમારો સ્માર્ટ સેવા કેન્દ્ર (Smart Seva) ચકાસણી OTP %s છે. આ કોડ ૫ મિનિટ માટે માન્ય છે. કોઈની સાથે શેર કરશો નહીં. (Do not share this OTP)'),
            $otp
        );

        // In automated test mode or mock mode, avoid sending live telecom SMS
        if (env('SMS_MOCK_DELIVERY', false) === true || $provider === 'mock' || $provider === 'log') {
            return self::sendViaMock($mobile10, $e164, $otp, $smsText);
        }

        switch ($provider) {
            case 'msg91':
                return self::sendViaMsg91($mobile10, $otp);
            case '2factor':
                return self::sendVia2Factor($mobile10, $otp);
            case 'twilio':
                return self::sendViaTwilio($e164, $smsText);
            case 'fast2sms':
                return self::sendViaFast2Sms($mobile10, $otp);
            default:
                return self::sendViaMock($mobile10, $e164, $otp, $smsText);
        }
    }

    /**
     * Mock / Local development delivery handler
     */
    private static function sendViaMock(string $mobile10, string $e164, string $otp, string $text): array {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $logFile = $logDir . '/sms_audit.log';
        $timestamp = date('Y-m-d H:i:s');
        
        // Mask mobile in log for privacy: 98****2345
        $maskedMobile = substr($mobile10, 0, 2) . '******' . substr($mobile10, -2);
        
        // In local development / test mode, write delivery record
        $entry = sprintf("[%s] [MOCK_SMS] To: %s (%s) Provider: MOCK status: DELIVERED\n", $timestamp, $maskedMobile, $e164);
        @file_put_contents($logFile, $entry, FILE_APPEND);

        // Store latest mock OTP in session or temporary debug file strictly in development if configured
        if (env('APP_ENV') === 'development' || env('SMS_MOCK_EXPOSE_DEBUG', false) === true) {
            @file_put_contents($logDir . '/last_dev_otp.json', json_encode([
                'mobile' => $mobile10,
                'otp' => $otp,
                'time' => $timestamp
            ]));
        }

        return [
            'success' => true,
            'provider' => 'mock',
            'message_id' => 'MOCK_' . bin2hex(random_bytes(8)),
            'error' => null
        ];
    }

    /**
     * MSG91 India API integration
     */
    private static function sendViaMsg91(string $mobile10, string $otp): array {
        $authKey = (string)env('MSG91_AUTH_KEY', '');
        $templateId = (string)env('MSG91_TEMPLATE_ID', '');

        if (empty($authKey)) {
            return ['success' => false, 'provider' => 'msg91', 'error' => 'MSG91_AUTH_KEY is not configured'];
        }

        $url = "https://control.msg91.com/api/v5/otp?template_id=" . urlencode($templateId) . "&mobile=" . urlencode("91" . $mobile10) . "&otp=" . urlencode($otp);
        $headers = [
            "authkey: $authKey",
            "Content-Type: application/json"
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'provider' => 'msg91', 'error' => 'MSG91 connection error: ' . $curlErr];
        }

        $json = json_decode((string)$response, true);
        if ($httpCode >= 200 && $httpCode < 300 && ($json['type'] ?? '') === 'success') {
            return [
                'success' => true,
                'provider' => 'msg91',
                'message_id' => $json['message'] ?? 'MSG91_OK',
                'error' => null
            ];
        }

        return [
            'success' => false,
            'provider' => 'msg91',
            'error' => $json['message'] ?? 'SMS gateway returned error code ' . $httpCode
        ];
    }

    /**
     * 2Factor.in India API integration
     */
    private static function sendVia2Factor(string $mobile10, string $otp): array {
        $apiKey = (string)env('TWOFACTOR_API_KEY', '');
        if (empty($apiKey)) {
            return ['success' => false, 'provider' => '2factor', 'error' => 'TWOFACTOR_API_KEY is not configured'];
        }

        $template = urlencode((string)env('TWOFACTOR_TEMPLATE_NAME', 'SmartSevaOTP'));
        $url = "https://2factor.in/API/V1/{$apiKey}/SMS/{$mobile10}/{$otp}/{$template}";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'provider' => '2factor', 'error' => '2Factor connection error: ' . $curlErr];
        }

        $json = json_decode((string)$response, true);
        if ($httpCode === 200 && ($json['Status'] ?? '') === 'Success') {
            return [
                'success' => true,
                'provider' => '2factor',
                'message_id' => $json['Details'] ?? null,
                'error' => null
            ];
        }

        return [
            'success' => false,
            'provider' => '2factor',
            'error' => $json['Details'] ?? '2Factor gateway error ' . $httpCode
        ];
    }

    /**
     * Twilio International SMS integration
     */
    private static function sendViaTwilio(string $e164, string $body): array {
        $sid = (string)env('TWILIO_ACCOUNT_SID', '');
        $token = (string)env('TWILIO_AUTH_TOKEN', '');
        $from = (string)env('TWILIO_FROM_NUMBER', '');

        if (empty($sid) || empty($token) || empty($from)) {
            return ['success' => false, 'provider' => 'twilio', 'error' => 'Twilio credentials not configured'];
        }

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";
        $data = [
            'From' => $from,
            'To' => $e164,
            'Body' => $body
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_USERPWD, "{$sid}:{$token}");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'provider' => 'twilio', 'error' => 'Twilio network error: ' . $curlErr];
        }

        $json = json_decode((string)$response, true);
        if ($httpCode >= 200 && $httpCode < 300 && !empty($json['sid'])) {
            return [
                'success' => true,
                'provider' => 'twilio',
                'message_id' => $json['sid'],
                'error' => null
            ];
        }

        return [
            'success' => false,
            'provider' => 'twilio',
            'error' => $json['message'] ?? 'Twilio API failed with code ' . $httpCode
        ];
    }

    /**
     * Fast2SMS India Quick OTP API integration
     */
    private static function sendViaFast2Sms(string $mobile10, string $otp): array {
        $apiKey = (string)env('FAST2SMS_API_KEY', '');
        if (empty($apiKey)) {
            return ['success' => false, 'provider' => 'fast2sms', 'error' => 'FAST2SMS_API_KEY is not configured'];
        }

        $url = "https://www.fast2sms.com/dev/bulkV2";
        $data = [
            'variables_values' => $otp,
            'route' => 'otp',
            'numbers' => $mobile10
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "authorization: {$apiKey}",
            "Content-Type: application/x-www-form-urlencoded"
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'provider' => 'fast2sms', 'error' => 'Fast2SMS network error: ' . $curlErr];
        }

        $json = json_decode((string)$response, true);
        if ($httpCode === 200 && ($json['return'] ?? false) === true) {
            return [
                'success' => true,
                'provider' => 'fast2sms',
                'message_id' => $json['request_id'] ?? null,
                'error' => null
            ];
        }

        return [
            'success' => false,
            'provider' => 'fast2sms',
            'error' => $json['message'][0] ?? 'Fast2SMS error ' . $httpCode
        ];
    }
}
