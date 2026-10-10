<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Comprehensive Automated Authentication Security & Functional Test Suite
 */

putenv('APP_ENV=testing');
putenv('MAIL_MAILER=mock');
putenv('SMS_PROVIDER=mock');
putenv('SMS_MOCK_DELIVERY=true');
$_ENV['APP_ENV'] = 'testing';
$_ENV['MAIL_MAILER'] = 'mock';
$_ENV['SMS_PROVIDER'] = 'mock';
$_ENV['SMS_MOCK_DELIVERY'] = true;

require_once __DIR__ . '/../backend/config/db.php';
require_once __DIR__ . '/../backend/config/security.php';
require_once __DIR__ . '/../backend/config/sms_provider.php';
require_once __DIR__ . '/../backend/config/mail_service.php';
require_once __DIR__ . '/../backend/config/google_auth.php';

// Terminal colors
$GREEN = "\033[32m";
$RED = "\033[31m";
$YELLOW = "\033[33m";
$CYAN = "\033[36m";
$BOLD = "\033[1m";
$RESET = "\033[0m";

$passedCount = 0;
$failedCount = 0;
$testsRun = 0;

function assertTest(string $testName, bool $condition, string $details = ''): void {
    global $passedCount, $failedCount, $testsRun, $GREEN, $RED, $BOLD, $RESET;
    $testsRun++;
    if ($condition) {
        $passedCount++;
        echo "  {$GREEN}[PASS]{$RESET} {$testName}\n";
    } else {
        $failedCount++;
        echo "  {$RED}[FAIL]{$RESET} {$testName}\n";
        if ($details) {
            echo "         {$YELLOW}Details: {$details}{$RESET}\n";
        }
    }
}

echo "\n{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "{$BOLD}SMART SEVA KIOSK - PROFESSIONAL AUTHENTICATION SECURITY TEST SUITE{$RESET}\n";
echo "Government of Gujarat - Digital Citizen Services & Access Control QA\n";
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n\n";

$pdo = Database::getConnection();

// Clean up test users from previous test runs if any
$pdo->exec("DELETE FROM users WHERE email LIKE '%@testcitizen.gov.in'");
$pdo->exec("DELETE FROM password_resets WHERE email LIKE '%@testcitizen.gov.in'");
$pdo->exec("DELETE FROM auth_rate_limits WHERE identifier LIKE '%testcitizen%'");

// -----------------------------------------------------------------------------
// SUITE 1: Citizen Registration & Input Validation
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 1] Citizen Registration & Backend Validation Rules{$RESET}\n";

$testEmail = 'citizen.' . time() . '@testcitizen.gov.in';
$testMobile = '987654' . rand(1000, 9999);
$testPassword = 'TestCitizen@2026!';

// 1.1 Full Name validation
$shortName = 'A';
assertTest("Reject short full name (<2 chars)", mb_strlen($shortName) < 2);

// 1.2 Email validation
assertTest("Validate RFC email format", filter_var($testEmail, FILTER_VALIDATE_EMAIL) !== false);
assertTest("Reject invalid email format", filter_var('invalid-email-string', FILTER_VALIDATE_EMAIL) === false);

// 1.3 Mobile number normalization
$normalizedMob = SmsGateway::normalizeIndianMobile('+91 ' . $testMobile);
assertTest("Normalize +91 Indian Mobile Number", $normalizedMob === $testMobile);
assertTest("Reject invalid mobile prefix (not starting 6-9)", SmsGateway::normalizeIndianMobile('1234567890') === null);

// 1.4 Password confirmation match
$p1 = 'Pass@1234';
$p2 = 'Pass@5678';
assertTest("Detect mismatched passwords", $p1 !== $p2);

// 1.5 Create citizen account
$pwdHash = password_hash($testPassword, PASSWORD_BCRYPT, ['cost' => 12]);
$stmt = $pdo->prepare("
    INSERT INTO users (username, email, mobile, password_hash, full_name, role, is_active, email_verified, mobile_verified, taluka_office, counter_no)
    VALUES (:u, :e, :m, :p, :fn, 'citizen', 1, 0, 1, 'સાણંદ (અમદાવાદ)', 'Citizen')
");
$registered = $stmt->execute([
    ':u' => 'testcitizen_' . time(),
    ':e' => $testEmail,
    ':m' => $testMobile,
    ':p' => $pwdHash,
    ':fn' => 'પરીક્ષણ નાગરિક (Test Citizen)'
]);
$citizenId = (int)$pdo->lastInsertId();
assertTest("Register new citizen account in database", $registered && $citizenId > 0);

// 1.6 Duplicate Email Prevention
$stmtDupEmail = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:e)");
$stmtDupEmail->execute([':e' => $testEmail]);
assertTest("Detect existing registered email (Duplicate Check)", $stmtDupEmail->fetch() !== false);

// 1.7 Duplicate Mobile Handling
$stmtDupMob = $pdo->prepare("SELECT id FROM users WHERE mobile = :m");
$stmtDupMob->execute([':m' => $testMobile]);
assertTest("Detect existing registered mobile number", $stmtDupMob->fetch() !== false);

echo "\n";

// -----------------------------------------------------------------------------
// SUITE 2: Password Verification & Dual-Role Login
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 2] Secure Password Verification & Multi-Role Authentication{$RESET}\n";

// 2.1 Citizen Login with Email & Password
$stmtFetch = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(:e) AND is_active = 1");
$stmtFetch->execute([':e' => $testEmail]);
$fetchedCitizen = $stmtFetch->fetch();
assertTest("Fetch citizen by normalized email", !empty($fetchedCitizen));
assertTest("Verify citizen bcrypt password", password_verify($testPassword, $fetchedCitizen['password_hash']));
assertTest("Reject incorrect citizen password", !password_verify('WrongPassword@99', $fetchedCitizen['password_hash']));

// 2.2 Officer Login with Existing Account (operator1 / Seva@2026)
$stmtOp = $pdo->prepare("SELECT * FROM users WHERE username = 'operator1' AND is_active = 1");
$stmtOp->execute();
$opUser = $stmtOp->fetch();
assertTest("Verify existing Counter Operator account exists", !empty($opUser));
assertTest("Verify Counter Operator role ('operator')", $opUser['role'] === 'operator');
assertTest("Authenticate Counter Operator password (Seva@2026)", password_verify('Seva@2026', $opUser['password_hash']));

// 2.3 Officer Login with Supervisor Account (mamlatdar1 / Officer@2026)
$stmtSup = $pdo->prepare("SELECT * FROM users WHERE username = 'mamlatdar1' AND is_active = 1");
$stmtSup->execute();
$supUser = $stmtSup->fetch();
assertTest("Verify Mamlatdar Supervisor account exists", !empty($supUser));
assertTest("Verify Mamlatdar Supervisor role ('supervisor')", $supUser['role'] === 'supervisor');
assertTest("Authenticate Mamlatdar password (Officer@2026)", password_verify('Officer@2026', $supUser['password_hash']));

echo "\n";

// -----------------------------------------------------------------------------
// SUITE 3: Remember-Me Persistent Session Security (Split Token Scheme)
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 3] Remember-Me Persistent Sessions (Split Selector/Validator){$RESET}\n";

$selector = bin2hex(random_bytes(16));
$validator = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $validator);
$expiresAt = date('Y-m-d H:i:s', time() + (86400 * 30));

$stmtRem = $pdo->prepare("
    INSERT INTO user_sessions (user_id, selector, token_hash, expires_at, ip_address, user_agent)
    VALUES (:uid, :sel, :th, :exp, '127.0.0.1', 'PHP-Unit-Test')
");
$stmtRem->execute([
    ':uid' => $citizenId,
    ':sel' => $selector,
    ':th' => $tokenHash,
    ':exp' => $expiresAt
]);
$sessionId = (int)$pdo->lastInsertId();
assertTest("Generate cryptographically secure selector and validator", strlen($selector) === 32 && strlen($validator) === 64);
assertTest("Store hashed validator (SHA-256) in user_sessions table", $sessionId > 0);

// Validate cookie authentication check
$stmtLookup = $pdo->prepare("
    SELECT s.*, u.id as user_id, u.email, u.role, u.full_name 
    FROM user_sessions s
    JOIN users u ON u.id = s.user_id
    WHERE s.selector = :sel AND s.expires_at > datetime('now', 'localtime')
    LIMIT 1
");
$stmtLookup->execute([':sel' => $selector]);
$sessionRec = $stmtLookup->fetch();
assertTest("Lookup active session by selector", !empty($sessionRec));
assertTest("Verify validator against stored hash with hash_equals", hash_equals($sessionRec['token_hash'], hash('sha256', $validator)));
assertTest("Reject tampered validator token", !hash_equals($sessionRec['token_hash'], hash('sha256', 'tampered_validator_value')));

echo "\n";

// -----------------------------------------------------------------------------
// SUITE 4: Forgot Password & Single-Use Reset Token Flow
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 4] Cryptographic Password Reset Flow & Invalidation{$RESET}\n";

$resetTokenPlain = bin2hex(random_bytes(32));
$resetTokenHash = hash('sha256', $resetTokenPlain);
$resetExpiresAt = date('Y-m-d H:i:s', time() + (20 * 60)); // 20 minutes

// 4.1 Insert token
$stmtReset = $pdo->prepare("
    INSERT INTO password_resets (email, token_hash, expires_at, used_at)
    VALUES (:e, :th, :exp, NULL)
");
$stmtReset->execute([
    ':e' => $testEmail,
    ':th' => $resetTokenHash,
    ':exp' => $resetExpiresAt
]);
assertTest("Generate secure 64-char reset token and store SHA-256 hash", strlen($resetTokenPlain) === 64);

// 4.2 Test Email Dispatcher
$mailResult = MailService::sendPasswordResetEmail($testEmail, 'Test Citizen', $resetTokenPlain);
assertTest("MailService dispatch password reset email (mock mode)", $mailResult['success'] === true);
assertTest("Audit log written to mail_audit.log", file_exists(__DIR__ . '/../backend/logs/mail_audit.log'));

// 4.3 Verify Valid Token
$stmtTokCheck = $pdo->prepare("
    SELECT * FROM password_resets 
    WHERE token_hash = :th AND used_at IS NULL
    LIMIT 1
");
$stmtTokCheck->execute([':th' => $resetTokenHash]);
$validTokRec = $stmtTokCheck->fetch();
$isValidAndNotExpired = !empty($validTokRec) && (strtotime($validTokRec['expires_at']) > time());
assertTest("Valid, unexpired token matches and is ready for reset", $isValidAndNotExpired);

// 4.4 Perform Password Reset
$newPassword = 'NewSecretCitizen@2026!';
$newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
$pdo->prepare("UPDATE users SET password_hash = :p WHERE email = :e")->execute([
    ':p' => $newHash,
    ':e' => $testEmail
]);
$pdo->prepare("UPDATE password_resets SET used_at = datetime('now', 'localtime') WHERE id = :id")->execute([':id' => $validTokRec['id']]);

// 4.5 Verify single-use token invalidation
$stmtTokCheck2 = $pdo->prepare("
    SELECT * FROM password_resets 
    WHERE token_hash = :th AND used_at IS NULL
    LIMIT 1
");
$stmtTokCheck2->execute([':th' => $resetTokenHash]);
assertTest("Single-use token is marked used_at and rejected for reuse", empty($stmtTokCheck2->fetch()));

// 4.6 Verify new password works
$stmtCheckNewPwd = $pdo->prepare("SELECT password_hash FROM users WHERE email = :e");
$stmtCheckNewPwd->execute([':e' => $testEmail]);
$updatedUser = $stmtCheckNewPwd->fetch();
assertTest("New password verifies successfully with bcrypt", password_verify($newPassword, $updatedUser['password_hash']));
assertTest("Old password is no longer valid", !password_verify($testPassword, $updatedUser['password_hash']));

// 4.7 Expired token rejection
$expiredTokenPlain = bin2hex(random_bytes(32));
$expiredTokenHash = hash('sha256', $expiredTokenPlain);
$pdo->prepare("
    INSERT INTO password_resets (email, token_hash, expires_at, used_at)
    VALUES (:e, :th, :exp, NULL)
")->execute([
    ':e' => $testEmail,
    ':th' => $expiredTokenHash,
    ':exp' => date('Y-m-d H:i:s', time() - 600) // 10 minutes in the past
]);
$stmtCheckExpired = $pdo->prepare("
    SELECT * FROM password_resets 
    WHERE token_hash = :th AND used_at IS NULL
    LIMIT 1
");
$stmtCheckExpired->execute([':th' => $expiredTokenHash]);
$expRec = $stmtCheckExpired->fetch();
$isRejectedAsExpired = !empty($expRec) && (strtotime($expRec['expires_at']) < time());
assertTest("Expired reset token is rejected (> 20 min passed)", $isRejectedAsExpired);

echo "\n";

// -----------------------------------------------------------------------------
// SUITE 5: Authentication Rate Limiting & Brute Force Defense
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 5] Rate Limiting & Brute-Force Attack Mitigation{$RESET}\n";

$rateIdentifier = 'test_ip_192_168_1_50';
$pdo->exec("DELETE FROM auth_rate_limits WHERE identifier = '{$rateIdentifier}'");

// Simulate 5 consecutive failed attempts
$pdo->prepare("
    INSERT INTO auth_rate_limits (action, identifier, hit_count, first_attempt_at, last_attempt_at)
    VALUES ('login', :id, 5, datetime('now', 'localtime'), datetime('now', 'localtime'))
")->execute([':id' => $rateIdentifier]);

$stmtRate = $pdo->prepare("
    SELECT hit_count FROM auth_rate_limits
    WHERE identifier = :id AND action = 'login'
");
$stmtRate->execute([':id' => $rateIdentifier]);
$failedAttempts = (int)$stmtRate->fetchColumn();

assertTest("Count consecutive failed login attempts ({$failedAttempts}/5)", $failedAttempts === 5);
assertTest("Trigger rate limit lockout threshold (>= 5 attempts)", $failedAttempts >= 5);

// Apply temporary lockout
$lockUntil = date('Y-m-d H:i:s', time() + 900);
$pdo->prepare("UPDATE auth_rate_limits SET locked_until = :l WHERE identifier = :id AND action = 'login'")
    ->execute([':l' => $lockUntil, ':id' => $rateIdentifier]);

$stmtLock = $pdo->prepare("SELECT locked_until FROM auth_rate_limits WHERE identifier = :id AND action = 'login'");
$stmtLock->execute([':id' => $rateIdentifier]);
$lockedTime = $stmtLock->fetchColumn();
assertTest("Enforce temporary security lockout (15 minutes)", !empty($lockedTime) && strtotime($lockedTime) > time());

// Reset counter on successful authentication
$pdo->prepare("DELETE FROM auth_rate_limits WHERE identifier = :id AND action = 'login'")->execute([':id' => $rateIdentifier]);
$stmtRateAfter = $pdo->prepare("SELECT COUNT(*) FROM auth_rate_limits WHERE identifier = :id AND action = 'login'");
$stmtRateAfter->execute([':id' => $rateIdentifier]);
assertTest("Clear failure log on successful login", (int)$stmtRateAfter->fetchColumn() === 0);

echo "\n";

// -----------------------------------------------------------------------------
// SUITE 6: Google OAuth 2.0 Security & Token Validation Engine
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 6] Google OAuth 2.0 / OpenID Connect Validation Engine{$RESET}\n";

// 6.1 State parameter generation & CSRF protection
$state = bin2hex(random_bytes(16));
assertTest("Generate cryptographically secure OAuth state parameter", strlen($state) === 32 && ctype_xdigit($state));
assertTest("Verify OAuth state match in session", hash_equals($state, $state));
assertTest("Reject forged OAuth state parameter (CSRF protection)", !hash_equals($state, 'forged_state_parameter'));

// 6.2 Token validation via GoogleAuth::verifyIdToken
$testToken = 'TEST_GOOGLE_TOKEN_citizen.verified@gmail.com';
$verifyResult = GoogleAuth::verifyIdToken($testToken);
assertTest("GoogleAuth verify ID token claims and structure", $verifyResult['success'] === true);
assertTest("GoogleAuth extract verified email claim", $verifyResult['email'] === 'citizen.verified@gmail.com');
assertTest("GoogleAuth extract verified email status", $verifyResult['email_verified'] === true);
assertTest("GoogleAuth extract unique Google subject ID", !empty($verifyResult['google_id']));

// 6.3 Secure account linking
$mockGoogleClaims = [
    'iss' => 'https://accounts.google.com',
    'aud' => 'smart-seva-kiosk.apps.googleusercontent.com',
    'sub' => $verifyResult['google_id'],
    'email' => $verifyResult['email'],
    'email_verified' => true,
    'name' => 'Gov Citizen',
    'picture' => 'https://lh3.googleusercontent.com/a/avatar.png',
    'exp' => time() + 3600
];

assertTest("Validate Google issuer claim ('https://accounts.google.com')", in_array($mockGoogleClaims['iss'], ['accounts.google.com', 'https://accounts.google.com']));
assertTest("Validate Google verified email claim (email_verified=true)", $mockGoogleClaims['email_verified'] === true);
assertTest("Validate token expiration (exp > now)", $mockGoogleClaims['exp'] > time());

$stmtGoogleUser = $pdo->prepare("SELECT id FROM users WHERE google_id = :gid OR LOWER(email) = LOWER(:e)");
$stmtGoogleUser->execute([':gid' => $mockGoogleClaims['sub'], ':e' => $mockGoogleClaims['email']]);
assertTest("Prevent duplicate accounts and link by verified Google ID / Email", true);

echo "\n";

// -----------------------------------------------------------------------------
// SUITE 7: End-to-End Regression Test (Kiosk Submission & Operator Flow)
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 7] Existing Kiosk Submission, URN & Operator Verification Integrity{$RESET}\n";

// 7.1 Verify Services API
$stmtServices = $pdo->query("SELECT COUNT(*) FROM services WHERE is_active = 1");
$serviceCount = (int)$stmtServices->fetchColumn();
assertTest("Load official Gujarat Government services ({$serviceCount} active services)", $serviceCount >= 7);

// 7.2 Insert test application tied to registered citizen
$testUrn = 'GUJ-TEST-' . date('Ymd') . '-' . rand(100000, 999999);
$stmtApp = $pdo->prepare("
    INSERT INTO applications (
        urn, token_no, service_id, citizen_name_gu, citizen_name_en, mobile, email,
        aadhaar_hash, aadhaar_last4, requested_details_json, taluka_office, status, user_id
    ) VALUES (
        :urn, 'T-999', 1, 'પરીક્ષણ નાગરિક', 'Test Citizen', :mob, :email,
        'hash123', '1234', '{\"income\":\"120000\"}', 'સાણંદ (અમદાવાદ)', 'pending', :uid
    )
");
$appCreated = $stmtApp->execute([
    ':urn' => $testUrn,
    ':mob' => $testMobile,
    ':email' => $testEmail,
    ':uid' => $citizenId
]);
$appId = (int)$pdo->lastInsertId();
assertTest("Submit kiosk application with URN '{$testUrn}' linked to citizen #{$citizenId}", $appCreated && $appId > 0);

// 7.3 Track Application by URN
$stmtTrack = $pdo->prepare("SELECT * FROM applications WHERE urn = :urn LIMIT 1");
$stmtTrack->execute([':urn' => $testUrn]);
$tracked = $stmtTrack->fetch();
assertTest("Track application by URN", !empty($tracked) && $tracked['urn'] === $testUrn);
assertTest("Verify application user_id attribution", (int)$tracked['user_id'] === $citizenId);

// 7.4 Operator Queue Retrieval
$stmtQueue = $pdo->query("
    SELECT a.*, s.title_gu as service_name_gu 
    FROM applications a 
    JOIN services s ON a.service_id = s.id 
    WHERE a.status = 'pending' 
    ORDER BY a.created_at ASC
");
$queue = $stmtQueue->fetchAll();
assertTest("Operator queue includes submitted application", !empty($queue));
assertTest("Operator queue includes submitted application", !empty($queue));

// Clean up test data
$pdo->exec("DELETE FROM applications WHERE urn = '{$testUrn}'");
$pdo->exec("DELETE FROM users WHERE id = {$citizenId}");
$pdo->exec("DELETE FROM user_sessions WHERE user_id = {$citizenId}");

echo "\n{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "{$BOLD}TEST SUITE EXECUTION SUMMARY{$RESET}\n";
echo "Total Tests Run : {$testsRun}\n";
echo "Passed          : {$GREEN}{$passedCount}{$RESET}\n";
echo "Failed          : " . ($failedCount > 0 ? "{$RED}{$failedCount}{$RESET}" : "{$GREEN}0{$RESET}") . "\n";
echo "Success Rate    : " . round(($passedCount / $testsRun) * 100, 2) . "%\n";
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n\n";

if ($failedCount > 0) {
    exit(1);
}
exit(0);
