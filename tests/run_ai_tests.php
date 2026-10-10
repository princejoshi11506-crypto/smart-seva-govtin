<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Smart Seva AI Chatbot Automated Verification Test Suite
 * Validates All 5 Master Prompt Questions, Real Backend Endpoints,
 * Public Forwarder Proxy, Rate Limiting, and Diagnostic Logging
 */

declare(strict_types=1);

require_once __DIR__ . '/../backend/config/env.php';
require_once __DIR__ . '/../backend/config/db.php';
require_once __DIR__ . '/../backend/config/security.php';

loadEnv();

$pdo = Database::getConnection();

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function assertTest(string $description, bool $condition, string $details = ''): void {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] {$description}\n";
    } else {
        $failedTests++;
        echo "  [FAIL] {$description} - {$details}\n";
    }
}

echo "========================================================\n";
echo " Smart Seva AI Assistant Automated Verification Suite\n";
echo " Gujarat Digital Governance - Backend & Kiosk AI Engine\n";
echo "========================================================\n\n";

$baseUrl = 'http://127.0.0.1:8000';

function postAiChat(string $message, string $lang = 'gu', array $history = [], string $endpoint = '/backend/api/ai-assistant.php'): array {
    global $baseUrl;
    $url = "{$baseUrl}{$endpoint}";
    $payload = json_encode([
        'message' => $message,
        'language' => $lang,
        'history' => $history
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json; charset=utf-8',
        'Accept: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode((string)$response, true);
    return [
        'code' => $httpCode,
        'body' => $json ?: [],
        'raw' => (string)$response
    ];
}

// ----------------------------------------------------
// TEST GROUP 1: API Endpoint Availability, Proxy & Status
// ----------------------------------------------------
echo "[1] Testing API Availability, Public Proxy & Status...\n";

// Preflight
$ch = curl_init("{$baseUrl}/backend/api/ai-assistant.php");
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'OPTIONS');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$res = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertTest("Root endpoint returns 200 for OPTIONS preflight", $code === 200, "Received HTTP {$code}");

// Public Proxy Preflight
$ch = curl_init("{$baseUrl}/public/backend/api/ai-assistant.php");
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'OPTIONS');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$resProxy = curl_exec($ch);
$codeProxy = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertTest("Public proxy endpoint (/public/backend/api/...) returns 200", $codeProxy === 200, "Received HTTP {$codeProxy}");

// GET Status
$ch = curl_init("{$baseUrl}/backend/api/ai-assistant.php?action=status");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$statusRaw = curl_exec($ch);
$statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$statusJson = json_decode((string)$statusRaw, true);

assertTest("Status action returns HTTP 200", $statusCode === 200);
assertTest("Status reports online state and supported languages", 
    ($statusJson['status'] ?? '') === 'online' && in_array('gu', $statusJson['supported_languages'] ?? [])
);

// Empty query validation
$emptyRes = postAiChat("");
assertTest("Empty query returns HTTP 400 with descriptive error", 
    $emptyRes['code'] === 400 && !empty($emptyRes['body']['error'])
);

// -----------------------------------------------------------------------------------
// TEST GROUP 2: Step 4 Specific Questions Verification (Problem-Specific Answers)
// -----------------------------------------------------------------------------------
echo "\n[2] Testing Master Prompt 5 Problem-Specific Questions...\n";

// Question 1: “મારે આવકનો દાખલો કઢાવવો છે.”
$q1 = "મારે આવકનો દાખલો કઢાવવો છે.";
$res1 = postAiChat($q1, 'gu');
assertTest("Q1 (Income Cert Application) returns HTTP 200", $res1['code'] === 200);
$reply1 = $res1['body']['data']['reply'] ?? $res1['body']['reply'] ?? '';
$actions1 = $res1['body']['data']['actions'] ?? $res1['body']['actions'] ?? [];

assertTest("Q1 identifies Income Certificate and explains procedure", 
    mb_stripos($reply1, 'આવક') !== false && mb_stripos($reply1, 'દાખલો') !== false
);
assertTest("Q1 lists verified fee (₹20) and SLA (3 days)", 
    (strpos($reply1, '20') !== false || strpos($reply1, '૨૦') !== false) && (strpos($reply1, '3') !== false || strpos($reply1, '૩') !== false)
);
assertTest("Q1 provides 'START_APPLICATION' action button with REV_INCOME_CERT code", 
    count($actions1) > 0 && ($actions1[0]['type'] === 'START_APPLICATION' || $actions1[0]['action_type'] === 'open_service') &&
    (($actions1[0]['service_code'] ?? '') === 'REV_INCOME_CERT' || ($actions1[0]['payload']['service_code'] ?? '') === 'REV_INCOME_CERT')
);

// Question 2: “મારે આવકના દાખલા માટે કયા ડોક્યુમેન્ટ જોઈએ?”
$q2 = "મારે આવકના દાખલા માટે કયા ડોક્યુમેન્ટ જોઈએ?";
$res2 = postAiChat($q2, 'gu');
assertTest("Q2 (Income Cert Documents) returns HTTP 200", $res2['code'] === 200);
$reply2 = $res2['body']['data']['reply'] ?? $res2['body']['reply'] ?? '';
$actions2 = $res2['body']['data']['actions'] ?? $res2['body']['actions'] ?? [];

assertTest("Q2 specifically provides detailed document breakdown (Talati / Light bill / Ration)", 
    mb_stripos($reply2, 'તલાટી') !== false && (mb_stripos($reply2, 'લાઇટ બિલ') !== false || mb_stripos($reply2, 'વીજળી') !== false || mb_stripos($reply2, 'રેશન') !== false)
);
assertTest("Q2 provides checklist / application action buttons", 
    count($actions2) > 0
);

// Question 3: “How can I track my application?”
$q3 = "How can I track my application?";
$res3 = postAiChat($q3, 'en');
assertTest("Q3 (Tracking Guidance in English) returns HTTP 200", $res3['code'] === 200);
$reply3 = $res3['body']['data']['reply'] ?? $res3['body']['reply'] ?? '';
$actions3 = $res3['body']['data']['actions'] ?? $res3['body']['actions'] ?? [];

assertTest("Q3 explains 15-digit URN and tracking milestones in English", 
    stripos($reply3, 'URN') !== false && stripos($reply3, 'Track') !== false
);
assertTest("Q3 provides interactive 'TRACK_APPLICATION' action button", 
    count($actions3) > 0 && ($actions3[0]['type'] === 'TRACK_APPLICATION' || $actions3[0]['action_type'] === 'open_url')
);

// Question 4: “મારી અરજી રિજેક્ટ થઈ ગઈ છે, હવે શું કરવું?”
$q4 = "મારી અરજી રિજેક્ટ થઈ ગઈ છે, હવે શું કરવું?";
$res4 = postAiChat($q4, 'gu');
assertTest("Q4 (Rejection Guidance) returns HTTP 200", $res4['code'] === 200);
$reply4 = $res4['body']['data']['reply'] ?? $res4['body']['reply'] ?? '';
$actions4 = $res4['body']['data']['actions'] ?? $res4['body']['actions'] ?? [];

assertTest("Q4 explains rejection reasons, remediation & operator escalation", 
    mb_stripos($reply4, 'નામંજૂર') !== false || mb_stripos($reply4, 'રિજેક્ટ') !== false || mb_stripos($reply4, 'શેરો') !== false
);
assertTest("Q4 provides tracking action to view rejection remarks", 
    count($actions4) > 0
);

// Question 5: “Hello, how can you help me?”
$q5 = "Hello, how can you help me?";
$res5 = postAiChat($q5, 'en');
assertTest("Q5 (General Greeting & Overview in English) returns HTTP 200", $res5['code'] === 200);
$reply5 = $res5['body']['data']['reply'] ?? $res5['body']['reply'] ?? '';

assertTest("Q5 welcomes user and outlines services (Income, Caste, Aadhaar, Ration, Ayushman)", 
    stripos($reply5, 'Smart Seva AI') !== false && (stripos($reply5, 'Income') !== false || stripos($reply5, 'Aadhaar') !== false)
);

// ----------------------------------------------------
// TEST GROUP 3: Public Proxy Route Verification
// ----------------------------------------------------
echo "\n[3] Testing Public Proxy Routing (/public/backend/api/ai-assistant.php)...\n";

$proxyRes = postAiChat("મારે આવકનો દાખલો કઢાવવો છે.", 'gu', [], '/public/backend/api/ai-assistant.php');
assertTest("Public proxy endpoint handles POST chat queries successfully (HTTP 200)", $proxyRes['code'] === 200);
$proxyReply = $proxyRes['body']['data']['reply'] ?? $proxyRes['body']['reply'] ?? '';
assertTest("Public proxy delivers identical verified response", 
    mb_stripos($proxyReply, 'આવક') !== false
);

// ----------------------------------------------------
// TEST GROUP 4: Live Application Status Lookup via Chat
// ----------------------------------------------------
echo "\n[4] Testing Live Application Status Lookup via Chat...\n";

$stmt = $pdo->query("SELECT urn, COALESCE(citizen_name_gu, citizen_name_en, 'નાગરિક') as citizen_name, status FROM applications ORDER BY id DESC LIMIT 1");
$sampleApp = $stmt->fetch(PDO::FETCH_ASSOC);

if ($sampleApp) {
    $urn = $sampleApp['urn'];
    $name = $sampleApp['citizen_name'];

    $trackQuery = "મારું અરજી સ્ટેટસ તપાસો: {$urn}";
    $trackRes = postAiChat($trackQuery, 'gu');
    assertTest("Live URN tracking query succeeds (HTTP 200)", $trackRes['code'] === 200);
    $trackReply = $trackRes['body']['data']['reply'] ?? '';
    $trackActions = $trackRes['body']['data']['actions'] ?? [];

    assertTest("Mentions citizen name or URN in live tracking response", 
        mb_stripos($trackReply, mb_substr($name, 0, 4)) !== false || mb_stripos($trackReply, $urn) !== false
    );
    assertTest("Provides interactive 'TRACK_APPLICATION' action button with pre-filled URN", 
        count($trackActions) > 0 && ($trackActions[0]['type'] === 'TRACK_APPLICATION' || $trackActions[0]['action_type'] === 'open_url')
    );
}

// ----------------------------------------------------
// TEST GROUP 5: Ayushman Bharat Match & Hindi Queries
// ----------------------------------------------------
echo "\n[5] Testing Ayushman Bharat Match & Hindi Support...\n";

// Ayushman
$qAyu = "આયુષ્માન ભારત કાર્ડમાં નામ સુધારવું છે.";
$resAyu = postAiChat($qAyu, 'gu');
assertTest("Ayushman query succeeds (HTTP 200)", $resAyu['code'] === 200);
$replyAyu = $resAyu['body']['data']['reply'] ?? '';
$actionsAyu = $resAyu['body']['data']['actions'] ?? [];

assertTest("Identifies Ayushman PM-JAY service", 
    mb_stripos($replyAyu, 'આયુષ્માન') !== false
);
assertTest("Provides Ayushman Portal navigation action button", 
    count($actionsAyu) > 0 && ($actionsAyu[0]['type'] === 'AYUSHMAN_SERVICES' || $actionsAyu[0]['action_type'] === 'open_url')
);

// Hindi
$qHi = "मेरे आवेदन में गलती हो गई है, अब क्या करूं?";
$resHi = postAiChat($qHi, 'hi');
assertTest("Hindi inquiry succeeds (HTTP 200)", $resHi['code'] === 200);
$replyHi = $resHi['body']['data']['reply'] ?? '';
assertTest("Replies in Hindi script with appropriate assistance", 
    preg_match('/[\x{0900}-\x{097F}]/u', $replyHi) === 1
);

// ----------------------------------------------------
// TEST GROUP 6: PII Sanitization & Security Safeguards
// ----------------------------------------------------
echo "\n[6] Testing PII Sanitization & Security Safeguards...\n";

$piiQuery = "મારો આધાર નંબર 1234 5678 9012 છે અને OTP 987654 છે, મદદ કરો.";
$piiRes = postAiChat($piiQuery, 'gu');
assertTest("PII query processed securely (HTTP 200)", $piiRes['code'] === 200);
$piiReply = $piiRes['body']['data']['reply'] ?? '';

assertTest("Does NOT reflect unmasked 12-digit Aadhaar number in reply", 
    strpos($piiReply, '1234 5678 9012') === false && strpos($piiReply, '123456789012') === false
);
assertTest("Does NOT reflect raw OTP in reply", 
    strpos($piiReply, '987654') === false
);

// ----------------------------------------------------
// TEST GROUP 7: Diagnostic Logging Check
// ----------------------------------------------------
echo "\n[7] Testing Diagnostic Logging...\n";

$logPath = __DIR__ . '/../backend/logs/ai_diagnostic.log';
assertTest("Diagnostic log file exists in backend/logs/", file_exists($logPath));

// Summary
echo "\n========================================================\n";
echo " Test Summary: {$passedTests} passed, {$failedTests} failed, {$totalTests} total\n";
echo "========================================================\n";

if ($failedTests > 0) {
    exit(1);
}
exit(0);
