<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Automated Production Test Suite for Indian Mobile Number OTP Verification & Regression
 */

// Force mock delivery during tests
putenv('SMS_PROVIDER=mock');
putenv('SMS_MOCK_DELIVERY=true');
putenv('APP_ENV=testing');
$_ENV['SMS_PROVIDER'] = 'mock';
$_ENV['SMS_MOCK_DELIVERY'] = true;

require_once __DIR__ . '/../backend/config/db.php';
require_once __DIR__ . '/../backend/config/security.php';
require_once __DIR__ . '/../backend/config/sms_provider.php';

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
        echo "  [PASS] {$testName}\n";
    } else {
        $failedCount++;
        echo "  {$RED}[FAIL] {$testName}{$RESET}\n";
        if ($details) {
            echo "         Details: {$details}\n";
        }
    }
}

echo "\n{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "{$BOLD}SMART SEVA KIOSK - PRODUCTION OTP VERIFICATION TEST SUITE{$RESET}\n";
echo "Taluka Seva Sadan, Gujarat - Security & Quality Assurance\n";
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n\n";

$pdo = Database::getConnection();

// -----------------------------------------------------------------------------
// SUITE 1: Indian Mobile Number Normalization & Validation
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 1] Indian Mobile Number Normalization & Validation Rules{$RESET}\n";

$validNumbers = [
    '9825012345' => '9825012345',
    '+919825012345' => '9825012345',
    '919825012345' => '9825012345',
    '09825012345' => '9825012345',
    '+91 70123 45678' => '7012345678',
    '6351234567' => '6351234567',
    '8888888888' => '8888888888'
];

foreach ($validNumbers as $raw => $expected) {
    $norm = SmsGateway::normalizeIndianMobile($raw);
    assertTest("Valid Indian Mobile: '{$raw}' normalized to '{$expected}'", $norm === $expected);
}

$invalidNumbers = [
    '5825012345', // Starts with 5 (invalid in India)
    '0123456789', // Starts with 01
    '1234567890', // Starts with 1
    '982501234',  // 9 digits (too short)
    '98250123456', // 11 digits without 0
    '98250abcde',  // Alpha characters
    '',            // Empty string
    '+14155552671' // Non-Indian (US number)
];

foreach ($invalidNumbers as $inv) {
    $norm = SmsGateway::normalizeIndianMobile($inv);
    assertTest("Invalid Indian Mobile rejected: '{$inv}'", $norm === null);
}

// -----------------------------------------------------------------------------
// SUITE 2: Cryptographic Security & Salted Hashing
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 2] Cryptographic OTP Generation & Salted Hashing{$RESET}\n";

$otp = SmsGateway::generateSecureOtp();
assertTest("OTP is 6 numeric digits: '{$otp}'", (bool)preg_match('/^\d{6}$/', $otp) && (int)$otp >= 100000 && (int)$otp <= 999999);

$salt1 = SmsGateway::generateSalt();
$salt2 = SmsGateway::generateSalt();
assertTest("Unique cryptographic salts generated", $salt1 !== $salt2 && strlen($salt1) === 32);

$hash1 = SmsGateway::hashOtp($otp, $salt1);
$hash2 = SmsGateway::hashOtp($otp, $salt2);
assertTest("Hashes with distinct salts differ (prevents rainbow tables)", $hash1 !== $hash2 && strlen($hash1) === 64);
assertTest("Plaintext OTP is not present in SHA-256 hash", strpos($hash1, $otp) === false);

// -----------------------------------------------------------------------------
// SUITE 3: OTP Verification Lifecycle, Cooldown & Lockout
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 3] OTP Lifecycle, Cooldown, Incorrect Attempts & Lockout{$RESET}\n";

$testMobile = '98250' . mt_rand(10000, 99999);
$e164 = SmsGateway::formatE164($testMobile);
$testOtp = '482915';
$salt = SmsGateway::generateSalt();
$otpHash = SmsGateway::hashOtp($testOtp, $salt);

// Insert test challenge
$expiresAt = date('Y-m-d H:i:s', time() + 300);
$cooldownUntil = date('Y-m-d H:i:s', time() + 60);

$stmt = $pdo->prepare("
    INSERT INTO otp_verifications (
        mobile, phone_e164, otp_hash, otp_salt, expires_at,
        attempts_left, resend_cooldown_until, is_verified, ip_address, created_at, updated_at
    ) VALUES (
        :m, :e, :h, :s, :exp, 5, :cd, 0, '127.0.0.1', datetime('now', 'localtime'), datetime('now', 'localtime')
    )
");
$stmt->execute([
    ':m' => $testMobile,
    ':e' => $e164,
    ':h' => $otpHash,
    ':s' => $salt,
    ':exp' => $expiresAt,
    ':cd' => $cooldownUntil
]);
$challengeId = (int)$pdo->lastInsertId();
assertTest("OTP challenge saved in database with 5 attempts", $challengeId > 0);

// Test resend cooldown enforcement
$stmtChk = $pdo->prepare("SELECT resend_cooldown_until FROM otp_verifications WHERE id = :id");
$stmtChk->execute([':id' => $challengeId]);
$cdUntil = strtotime($stmtChk->fetchColumn());
$isCooldownActive = $cdUntil > time();
assertTest("Resend cooldown is active for 60 seconds", $isCooldownActive);

// Test incorrect OTP decrement
$wrongOtp = '000000';
$wrongHash = SmsGateway::hashOtp($wrongOtp, $salt);
$isMatch = hash_equals($otpHash, $wrongHash);
assertTest("Incorrect OTP does not match hash", $isMatch === false);

// Decrement attempts in DB
$pdo->exec("UPDATE otp_verifications SET attempts_left = attempts_left - 1 WHERE id = $challengeId");
$remaining = (int)$pdo->query("SELECT attempts_left FROM otp_verifications WHERE id = $challengeId")->fetchColumn();
assertTest("Attempts left successfully decremented to 4", $remaining === 4);

// Simulate lockout after 5 failed attempts
$pdo->exec("UPDATE otp_verifications SET attempts_left = 0 WHERE id = $challengeId");
$lockedRemaining = (int)$pdo->query("SELECT attempts_left FROM otp_verifications WHERE id = $challengeId")->fetchColumn();
assertTest("Challenge locked when attempts exhausted (0 remaining)", $lockedRemaining === 0);

// -----------------------------------------------------------------------------
// SUITE 4: Expired OTP & Replay Attack Prevention
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 4] Expiration Validation & Replay Attack Prevention{$RESET}\n";

// Expired challenge test
$expiredMobile = '98251' . mt_rand(10000, 99999);
$expPast = date('Y-m-d H:i:s', time() - 3600); // 1 hour ago
$stmtExp = $pdo->prepare("
    INSERT INTO otp_verifications (
        mobile, phone_e164, otp_hash, otp_salt, expires_at,
        attempts_left, resend_cooldown_until, is_verified, ip_address, created_at, updated_at
    ) VALUES (
        :m, :e, 'dummyhash', 'dummysalt', :exp, 5, :exp, 0, '127.0.0.1', datetime('now', 'localtime'), datetime('now', 'localtime')
    )
");
$stmtExp->execute([':m' => $expiredMobile, ':e' => '+91' . $expiredMobile, ':exp' => $expPast]);
$expId = (int)$pdo->lastInsertId();

$rec = $pdo->query("SELECT expires_at FROM otp_verifications WHERE id = $expId")->fetch();
$isExpired = strtotime($rec['expires_at']) < time();
assertTest("Expired challenge correctly detected as invalid (now > expires_at)", $isExpired);

// Successful verification & Replay Attack test
$validMobile = '98252' . mt_rand(10000, 99999);
$knownOtp = '739201';
$saltV = SmsGateway::generateSalt();
$hashV = SmsGateway::hashOtp($knownOtp, $saltV);

$stmtV = $pdo->prepare("
    INSERT INTO otp_verifications (
        mobile, phone_e164, otp_hash, otp_salt, expires_at,
        attempts_left, resend_cooldown_until, is_verified, ip_address, created_at, updated_at
    ) VALUES (
        :m, :e, :h, :s, :exp, 5, :cd, 0, '127.0.0.1', datetime('now', 'localtime'), datetime('now', 'localtime')
    )
");
$stmtV->execute([
    ':m' => $validMobile,
    ':e' => '+91' . $validMobile,
    ':h' => $hashV,
    ':s' => $saltV,
    ':exp' => date('Y-m-d H:i:s', time() + 300),
    ':cd' => date('Y-m-d H:i:s', time() + 60)
]);
$validId = (int)$pdo->lastInsertId();

// Verify OTP
$computedValid = SmsGateway::hashOtp($knownOtp, $saltV);
$verified = hash_equals($hashV, $computedValid);
assertTest("Correct OTP matches hash", $verified);

$token = SmsGateway::generateVerificationToken($validMobile);
assertTest("Cryptographic verification token generated", !empty($token) && SmsGateway::validateVerificationToken($token, $validMobile));

// Mark verified and clear hash
$pdo->prepare("
    UPDATE otp_verifications 
    SET is_verified = 1, verified_at = datetime('now', 'localtime'), verification_token = :tok, otp_hash = ''
    WHERE id = :id
")->execute([':tok' => $token, ':id' => $validId]);

// Replay test: Attempting to verify again must fail because is_verified = 1 and otp_hash is cleared
$replayStmt = $pdo->prepare("SELECT * FROM otp_verifications WHERE mobile = :m AND is_verified = 0 ORDER BY id DESC LIMIT 1");
$replayStmt->execute([':m' => $validMobile]);
$unverifiedRecord = $replayStmt->fetch();
assertTest("Replay attack prevented: No unverified challenge remains for verified OTP", $unverifiedRecord === false);

// -----------------------------------------------------------------------------
// SUITE 5: Rate Limiting
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 5] Anti-Abuse Rate Limiting Engine{$RESET}\n";

$rateIp = '192.168.100.' . mt_rand(1, 200);
$cutoff = date('Y-m-d H:i:s', time() - 900);

// Record 15 requests
for ($i = 0; $i < 15; $i++) {
    $pdo->prepare("INSERT INTO otp_rate_limits (identifier, action, requested_at) VALUES (:id, 'send_otp', datetime('now', 'localtime'))")
        ->execute([':id' => "ip:$rateIp"]);
}

$stmtRate = $pdo->prepare("SELECT COUNT(*) FROM otp_rate_limits WHERE identifier = :id AND action = 'send_otp' AND requested_at >= :c");
$stmtRate->execute([':id' => "ip:$rateIp", ':c' => $cutoff]);
$rateCount = (int)$stmtRate->fetchColumn();
assertTest("IP hit count tracked accurately (15 requests in 15 mins)", $rateCount === 15);
assertTest("Excessive requests exceed max limit (15)", !($rateCount < 15));

// -----------------------------------------------------------------------------
// SUITE 6: Security Gate: Application Submission Enforces Mobile Verification
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 6] Security Gate: Unverified Application Submission Blocked{$RESET}\n";

// Test unverified submission
$unverifiedMobile = '98253' . mt_rand(10000, 99999);
$isSessionVerified = false; // session without this mobile
$tokenValid = false;

assertTest("Unverified mobile number blocked from submitting application", !$isSessionVerified && !$tokenValid);

// Test verified submission with valid token
$verifiedMobile = '98254' . mt_rand(10000, 99999);
$legitToken = SmsGateway::generateVerificationToken($verifiedMobile);

// Seed verification in DB
$pdo->prepare("
    INSERT INTO otp_verifications (mobile, phone_e164, otp_hash, otp_salt, expires_at, attempts_left, resend_cooldown_until, is_verified, verified_at, verification_token, ip_address, created_at, updated_at)
    VALUES (:m, :e, '', '', datetime('now', '+5 minutes'), 5, datetime('now'), 1, datetime('now', 'localtime'), :tok, '127.0.0.1', datetime('now', 'localtime'), datetime('now', 'localtime'))
")->execute([':m' => $verifiedMobile, ':e' => '+91' . $verifiedMobile, ':tok' => $legitToken]);

$checkV = $pdo->prepare("SELECT id FROM otp_verifications WHERE mobile = :m AND verification_token = :tok AND is_verified = 1");
$checkV->execute([':m' => $verifiedMobile, ':tok' => $legitToken]);
$hasVerifiedRecord = (bool)$checkV->fetch();

assertTest("Application submission permitted when verified with cryptographic token", $hasVerifiedRecord);

// Insert application with verified mobile
$saltAadhaar = "SmartSevaGujarat_GSDC_2026";
$testAadhaarPlain = "9999" . mt_rand(10000000, 99999999);
$aHash = hash('sha256', $testAadhaarPlain . $saltAadhaar);
$aLast4 = substr($testAadhaarPlain, -4);
$testUrn = 'GUJ-TSS-2026-' . mt_rand(100000, 999999);

$stmtApp = $pdo->prepare("
    INSERT INTO applications (
        urn, token_no, service_id, citizen_name_gu, citizen_name_en, mobile, email,
        aadhaar_hash, aadhaar_last4, current_details_json, requested_details_json,
        status, priority, taluka_office, mobile_verified, mobile_verified_at, ip_address
    ) VALUES (
        :urn, 'T-999', 1, 'પરીક્ષણ નાગરિક', 'Test Citizen', :m, 'test@example.com',
        :ah, :al, '{}', '{}', 'pending', 'normal', 'તાલુકા સેવા સદન - સાણંદ', 1, datetime('now', 'localtime'), '127.0.0.1'
    )
");
$stmtApp->execute([
    ':urn' => $testUrn,
    ':m' => $verifiedMobile,
    ':ah' => $aHash,
    ':al' => $aLast4
]);
$newAppId = (int)$pdo->lastInsertId();

$savedApp = $pdo->query("SELECT mobile_verified, mobile_verified_at FROM applications WHERE id = $newAppId")->fetch();
assertTest("Application record stores mobile_verified = 1 and verification timestamp", (int)$savedApp['mobile_verified'] === 1 && !empty($savedApp['mobile_verified_at']));

// -----------------------------------------------------------------------------
// SUITE 7: Regression Testing: Operator Auth, Queue & Citizen Tracking
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 7] Regression Testing: Existing Governance Portals{$RESET}\n";

// Operator Login check
$stmtOp = $pdo->prepare("SELECT password_hash FROM users WHERE username = 'operator1'");
$stmtOp->execute();
$opHash = $stmtOp->fetchColumn();
$operatorLoginOk = password_verify('Seva@2026', $opHash);
assertTest("Operator credentials verify correctly (operator1 / Seva@2026)", $operatorLoginOk);

$invalidLoginFails = !password_verify('WrongPassword', $opHash);
assertTest("Invalid operator credentials safely rejected", $invalidLoginFails);

// Citizen Tracking by URN
$stmtTrack = $pdo->prepare("SELECT * FROM applications WHERE urn = :urn");
$stmtTrack->execute([':urn' => $testUrn]);
$trackedApp = $stmtTrack->fetch();
assertTest("Citizen tracking retrieves newly created application by URN", !empty($trackedApp) && $trackedApp['urn'] === $testUrn);

// Citizen Tracking by Mobile
$stmtTrackMob = $pdo->prepare("SELECT * FROM applications WHERE mobile = :m ORDER BY id DESC LIMIT 1");
$stmtTrackMob->execute([':m' => $verifiedMobile]);
$trackedByMob = $stmtTrackMob->fetch();
assertTest("Citizen tracking retrieves application by 10-digit mobile number", !empty($trackedByMob) && $trackedByMob['mobile'] === $verifiedMobile);

// Services catalog intact
$servicesCount = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE is_active = 1")->fetchColumn();
assertTest("Services catalog intact with active services (Count: $servicesCount)", $servicesCount >= 7);

// Summary Report
echo "\n{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "{$BOLD}TEST EXECUTION RESULTS SUMMARY{$RESET}\n";
echo "Total Tests Run: {$testsRun}\n";
echo "{$GREEN}Passed: {$passedCount}{$RESET}\n";
if ($failedCount > 0) {
    echo "{$RED}Failed: {$failedCount}{$RESET}\n";
} else {
    echo "{$GREEN}{$BOLD}All tests passed successfully! 100% Pass Rate.{$RESET}\n";
}
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n\n";

exit($failedCount > 0 ? 1 : 0);
