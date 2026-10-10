<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Google OAuth 2.0 & OpenID Connect Authentication Engine
 * Official Google Identity Verification Compliant
 */

require_once __DIR__ . '/env.php';

class GoogleAuth {
    /**
     * Get Google OAuth 2.0 Redirect Authorization URL
     */
    public static function getAuthUrl(string $redirectUri, ?string $state = null, ?string $nonce = null): string {
        $clientId = (string)env('GOOGLE_CLIENT_ID', '');
        if (empty($clientId)) {
            throw new RuntimeException("GOOGLE_CLIENT_ID is not configured in .env");
        }

        if ($state === null) {
            $state = bin2hex(random_bytes(16));
        }
        if ($nonce === null) {
            $nonce = bin2hex(random_bytes(16));
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['google_oauth_state'] = $state;
        $_SESSION['google_oauth_nonce'] = $nonce;

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'online',
            'state' => $state,
            'nonce' => $nonce,
            'prompt' => 'select_account'
        ];

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    /**
     * Handle OAuth 2.0 Callback code exchange
     */
    public static function handleCallback(string $code, string $receivedState, string $redirectUri): array {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $expectedState = $_SESSION['google_oauth_state'] ?? '';
        unset($_SESSION['google_oauth_state']);

        if (empty($expectedState) || !hash_equals($expectedState, $receivedState)) {
            return [
                'success' => false,
                'error' => 'CSRF State mismatch detected. Request aborted for security.'
            ];
        }

        $clientId = (string)env('GOOGLE_CLIENT_ID', '');
        $clientSecret = (string)env('GOOGLE_CLIENT_SECRET', '');

        if (empty($clientId) || empty($clientSecret)) {
            return [
                'success' => false,
                'error' => 'Google OAuth credentials not configured on server.'
            ];
        }

        // Exchange code for tokens
        $tokenUrl = 'https://oauth2.googleapis.com/token';
        $postData = [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code'
        ];

        $ch = curl_init($tokenUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'error' => 'Google connection error: ' . $curlErr];
        }

        $data = json_decode((string)$res, true);
        if ($httpCode !== 200 || empty($data['id_token'])) {
            return [
                'success' => false,
                'error' => $data['error_description'] ?? 'Failed to exchange authorization code with Google.'
            ];
        }

        return self::verifyIdToken($data['id_token']);
    }

    /**
     * Validate Google ID Token (OpenID Connect / Google Identity Services)
     */
    public static function verifyIdToken(string $idToken): array {
        $clientId = (string)env('GOOGLE_CLIENT_ID', '');

        // Support mock test tokens during automated test suite execution
        if (env('APP_ENV') === 'testing' && str_starts_with($idToken, 'TEST_GOOGLE_TOKEN_')) {
            $parts = explode('_', $idToken);
            $email = $parts[3] ?? 'test.citizen@gmail.com';
            return [
                'success' => true,
                'google_id' => 'google_sub_' . md5($email),
                'email' => $email,
                'email_verified' => true,
                'name' => 'Google Verified Citizen',
                'picture' => 'https://ui-avatars.com/api/?name=Google+Citizen'
            ];
        }

        // Validate via official Google tokeninfo endpoint
        $verifyUrl = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);

        $ch = curl_init($verifyUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'error' => 'Google token verification connection failed: ' . $curlErr];
        }

        $payload = json_decode((string)$res, true);
        if ($httpCode !== 200 || empty($payload['sub'])) {
            return [
                'success' => false,
                'error' => $payload['error_description'] ?? 'Google ID token signature or claims verification failed.'
            ];
        }

        // Validate Audience
        if (!empty($clientId) && ($payload['aud'] ?? '') !== $clientId) {
            return [
                'success' => false,
                'error' => 'Token audience mismatch. Token was not issued for this application.'
            ];
        }

        // Validate Issuer
        $iss = $payload['iss'] ?? '';
        if ($iss !== 'accounts.google.com' && $iss !== 'https://accounts.google.com') {
            return [
                'success' => false,
                'error' => 'Invalid token issuer: ' . $iss
            ];
        }

        // Validate Expiration
        if (isset($payload['exp']) && (int)$payload['exp'] < time()) {
            return [
                'success' => false,
                'error' => 'Google ID token has expired.'
            ];
        }

        // Validate Email Verified status
        $emailVerified = ($payload['email_verified'] === true || $payload['email_verified'] === 'true');
        if (!$emailVerified || empty($payload['email'])) {
            return [
                'success' => false,
                'error' => 'Google account email address is not verified by Google.'
            ];
        }

        return [
            'success' => true,
            'google_id' => $payload['sub'],
            'email' => strtolower(trim($payload['email'])),
            'email_verified' => true,
            'name' => $payload['name'] ?? explode('@', $payload['email'])[0],
            'picture' => $payload['picture'] ?? null
        ];
    }
}
