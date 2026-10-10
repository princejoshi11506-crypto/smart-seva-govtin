<?php
/**
 * Smart Seva Kiosk - Ayushman Bharat PM-JAY & Document Update Module
 * Comprehensive Automated Test Suite
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$baseUrl = 'http://127.0.0.1:8000';
$passed = 0;
$failed = 0;
$total = 0;

function runTest(string $name, callable $fn): void {
    global $passed, $failed, $total;
    $total++;
    try {
        $result = $fn();
        if ($result === true) {
            echo "  [PASS] {$name}\n";
            $passed++;
        } else {
            echo "  [FAIL] {$name} - Expected true, got " . json_encode($result) . "\n";
            $failed++;
        }
    } catch (\Throwable $e) {
        echo "  [FAIL] {$name} - Exception: " . $e->getMessage() . "\n";
        $failed++;
    }
}

function httpPost(string $url, array $data = [], array $headers = [], ?string $cookieJar = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    if ($cookieJar) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode((string)$body, true)];
}

function httpGet(string $url, array $headers = [], ?string $cookieJar = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    if ($cookieJar) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode((string)$body, true)];
}

function httpPostMultipart(string $url, array $fields, array $files, ?string $cookieJar = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    
    $postFields = $fields;
    foreach ($files as $field => $file) {
        $postFields[$field] = new CURLFile($file['path'], $file['type'], $file['name']);
    }
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    if ($cookieJar) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode((string)$body, true)];
}

$cookieJar = tempnam(sys_get_temp_dir(), 'ayu_test_cookie_');

echo "\n======================================================\n";
echo " Smart Seva Kiosk - Ayushman Bharat Module Test Suite \n";
echo "======================================================\n\n";

// --- TEST GROUP 1: Service Catalog & Metadata ---
echo "[1] Service Catalog & Official Distinction\n";

runTest("Catalog returns exactly 12 official & assisted services", function() use ($baseUrl) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=get-services");
    if ($res['code'] !== 200 || empty($res['json']['success'])) return false;
    $services = $res['json']['services'];
    return count($services) === 12;
});

runTest("Catalog contains name_correction with document requirements", function() use ($baseUrl) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=get-services");
    if ($res['code'] !== 200 || empty($res['json']['services'])) return false;
    $services = $res['json']['services'];
    $found = false;
    foreach ($services as $s) {
        if ($s['id'] === 'name_correction') {
            $found = (!empty($s['required_docs']) && $s['requires_gov_approval'] === true);
            break;
        }
    }
    return $found;
});

runTest("Catalog contains add_family_member and marks it operator_assisted", function() use ($baseUrl) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=get-services");
    if ($res['code'] !== 200 || empty($res['json']['services'])) return false;
    $services = $res['json']['services'];
    $found = false;
    foreach ($services as $s) {
        if ($s['id'] === 'add_family_member') {
            $found = ($s['service_type'] === 'operator_assisted' || $s['type'] === 'assisted');
            break;
        }
    }
    return $found;
});

// --- TEST GROUP 2: Application Submission Validation ---
echo "\n[2] Multi-Step Application Submission & Validation\n";

runTest("Reject submission missing applicant name", function() use ($baseUrl) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=submit-application", [
        'mobile_number' => '9876543210',
        'consent' => '1',
        'corrections' => json_encode([['service_id' => 'name_correction', 'new_value' => 'Test']])
    ]);
    return $res['code'] === 400 && str_contains($res['json']['error'], 'નામ');
});

runTest("Reject submission with invalid Indian mobile number", function() use ($baseUrl) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=submit-application", [
        'applicant_name' => 'Rameshbhai Patel',
        'mobile_number' => '12345',
        'consent' => '1',
        'corrections' => json_encode([['service_id' => 'name_correction', 'new_value' => 'Test']])
    ]);
    return $res['code'] === 400 && str_contains($res['json']['error'], 'મોબાઈલ');
});

runTest("Reject submission without explicit applicant consent", function() use ($baseUrl) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=submit-application", [
        'applicant_name' => 'Rameshbhai Patel',
        'mobile_number' => '9876543210',
        'consent' => '0',
        'corrections' => json_encode([['service_id' => 'name_correction', 'new_value' => 'Test']])
    ]);
    return $res['code'] === 400 && str_contains($res['json']['error'], 'સંમતિ');
});

$testUrn = '';
$testAppId = 0;

runTest("Successful submission generates unique URN with prefix AYU-GUJ", function() use ($baseUrl, &$testUrn, &$testAppId) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=submit-application", [
        'applicant_name' => 'Rameshbhai Somabhai Patel',
        'mobile_number' => '9825123456',
        'email_address' => 'ramesh.patel@test.gov.in',
        'state' => 'Gujarat',
        'district' => 'Gandhinagar',
        'village_city' => 'Mansa',
        'existing_card_number' => 'PMJAY-GUJ-99887766',
        'aadhaar_last_four' => '4321',
        'preferred_language' => 'gu',
        'consent' => '1',
        'corrections' => json_encode([
            [
                'service_id' => 'name_correction',
                'existing_value' => 'Ramesh S Patel',
                'new_value' => 'Rameshbhai Somabhai Patel',
                'reason' => 'આધાર કાર્ડ મુજબ પૂરું નામ કરવું છે'
            ],
            [
                'service_id' => 'dob_correction',
                'existing_value' => '01/01/1982',
                'new_value' => '15/08/1980',
                'reason' => 'જન્મ તારીખમાં વર્ષની ભૂલ સુધારવી છે'
            ]
        ])
    ]);
    if ($res['code'] !== 200 || empty($res['json']['success'])) return false;
    $testUrn = $res['json']['reference_number'];
    $testAppId = $res['json']['application_id'];
    return (str_starts_with($testUrn, 'AYU-GUJ-') && $testAppId > 0 && !empty($res['json']['tracking_url']));
});

// --- TEST GROUP 3: Supporting Document Upload & Validation ---
echo "\n[3] Document Upload, Security & Non-Public Storage\n";

$tempTextFile = tempnam(sys_get_temp_dir(), 'test_txt_');
file_put_contents($tempTextFile, "Hello World plain text");

$tempExeFile = tempnam(sys_get_temp_dir(), 'test_exe_');
file_put_contents($tempExeFile, "MZ simulated executable code");

$tempJpgFile = tempnam(sys_get_temp_dir(), 'test_jpg_') . '.jpg';
// Write valid JPEG header and minimal body
file_put_contents($tempJpgFile, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x01\x00`\x00`\x00\x00\xFF\xDB\x00C\x00\x08\x06\x06\x07\x06\x05\x08\x07\x07\x07\t\t\x08\n\x0c\x14\r\x0c\x0b\x0b\x0c\x19\x12\x13\x0f\x14\x1d\x1a\x1f\x1e\x1d\x1a\x1c\x1c $.' \",#\x1c\x1c(7),01444\x1f'9=82<.342\xFF\xC0\x00\x0b\x08\x00\x01\x00\x01\x01\x01\x11\x00\xFF\xDA\x00\x08\x01\x01\x00\x00?\x00\xbf\x00\xFF\xD9");

$tempPdfFile = tempnam(sys_get_temp_dir(), 'test_pdf_') . '.pdf';
file_put_contents($tempPdfFile, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >>\nendobj\nxref\n0 4\n0000000000 65535 f \n0000000010 00000 n \n0000000060 00000 n \n0000000117 00000 n \ntrailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF");

runTest("Reject disallowed document extension (.txt)", function() use ($baseUrl, $testAppId, $tempTextFile) {
    $res = httpPostMultipart("{$baseUrl}/backend/api/ayushman.php?action=upload-document", [
        'application_id' => (string)$testAppId,
        'category' => 'aadhaar'
    ], [
        'document' => ['path' => $tempTextFile, 'type' => 'text/plain', 'name' => 'note.txt']
    ]);
    return $res['code'] === 400 && (str_contains($res['json']['error'], 'JPG') || str_contains($res['json']['error'], 'ફાઇ'));
});

runTest("Reject fake JPG with executable content", function() use ($baseUrl, $testAppId, $tempExeFile) {
    $res = httpPostMultipart("{$baseUrl}/backend/api/ayushman.php?action=upload-document", [
        'application_id' => (string)$testAppId,
        'category' => 'aadhaar'
    ], [
        'document' => ['path' => $tempExeFile, 'type' => 'image/jpeg', 'name' => 'virus.jpg']
    ]);
    return $res['code'] === 400;
});

$uploadedDocId = 0;
$uploadedPreviewUrl = '';
runTest("Upload valid supporting JPG document", function() use ($baseUrl, $testAppId, $tempJpgFile, &$uploadedDocId, &$uploadedPreviewUrl) {
    $res = httpPostMultipart("{$baseUrl}/backend/api/ayushman.php?action=upload-document", [
        'application_id' => (string)$testAppId,
        'category' => 'aadhaar'
    ], [
        'document' => ['path' => $tempJpgFile, 'type' => 'image/jpeg', 'name' => 'aadhaar_card.jpg']
    ]);
    if ($res['code'] !== 200 || empty($res['json']['success'])) return false;
    $uploadedDocId = $res['json']['document_id'];
    $uploadedPreviewUrl = $res['json']['preview_url'];
    return ($uploadedDocId > 0 && !empty($uploadedPreviewUrl));
});

runTest("Upload valid supporting PDF document", function() use ($baseUrl, $testAppId, $tempPdfFile) {
    $res = httpPostMultipart("{$baseUrl}/backend/api/ayushman.php?action=upload-document", [
        'application_id' => (string)$testAppId,
        'category' => 'birth_certificate'
    ], [
        'document' => ['path' => $tempPdfFile, 'type' => 'application/pdf', 'name' => 'birth_cert.pdf']
    ]);
    return ($res['code'] === 200 && !empty($res['json']['success']) && $res['json']['document_id'] > 0);
});

// --- TEST GROUP 4: Application Tracking & Privacy ---
echo "\n[4] Application Tracking & Masked Privacy\n";

runTest("Track application by URN returns timeline and masked PII", function() use ($baseUrl, $testUrn) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=track&urn=" . urlencode($testUrn));
    if ($res['code'] !== 200 || empty($res['json']['success'])) return false;
    $app = $res['json']['application'];
    
    // Masking check: phone should be masked e.g. 98XXXXXX56
    $isMaskedMobile = str_contains($app['masked_mobile'], 'XXXX');
    $hasTimeline = count($res['json']['timeline']) >= 1;
    $hasCorrections = count($res['json']['corrections']) === 2;
    $hasDisclaimer = !empty($res['json']['disclaimer']);
    
    return $isMaskedMobile && $hasTimeline && $hasCorrections && $hasDisclaimer;
});

runTest("Fallback tracking via main /backend/api/track.php resolves Ayushman URN", function() use ($baseUrl, $testUrn) {
    $res = httpGet("{$baseUrl}/backend/api/track.php?urn=" . urlencode($testUrn));
    if ($res['code'] !== 200 || empty($res['json']['applications'])) return false;
    return str_contains($res['json']['applications'][0]['service_title_gu'], 'આયુષ્માન');
});

// --- TEST GROUP 5: Operator RBAC, Review & Lifecycle ---
echo "\n[5] Operator RBAC, Status Transitions & Notes\n";

runTest("Unauthenticated request to get-applications returns 401", function() use ($baseUrl) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=get-applications");
    return $res['code'] === 401;
});

runTest("Operator login with operator1/Seva@2026 succeeds", function() use ($baseUrl, $cookieJar) {
    $res = httpPost("{$baseUrl}/backend/api/auth.php", [
        'action' => 'login',
        'username' => 'operator1',
        'password' => 'Seva@2026'
    ], [], $cookieJar);
    return ($res['code'] === 200 && !empty($res['json']['success']) && $res['json']['user']['username'] === 'operator1');
});

runTest("Authenticated operator can list applications", function() use ($baseUrl, $cookieJar, $testUrn) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=get-applications&limit=50", [], $cookieJar);
    if ($res['code'] !== 200 || empty($res['json']['success'])) return false;
    $apps = $res['json']['applications'];
    $found = false;
    foreach ($apps as $a) {
        if ($a['reference_number'] === $testUrn) {
            $found = true;
            break;
        }
    }
    return $found;
});

runTest("Authenticated operator can get full application detail with signed doc preview", function() use ($baseUrl, $cookieJar, $testAppId) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=get-application-detail&id={$testAppId}", [], $cookieJar);
    if ($res['code'] !== 200 || empty($res['json']['success'])) return false;
    $docs = $res['json']['documents'];
    return (count($docs) >= 2 && !empty($docs[0]['preview_url']) && str_contains($docs[0]['preview_url'], 'sig='));
});

runTest("Operator verifies individual document checklist item", function() use ($baseUrl, $cookieJar, $uploadedDocId) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=verify-document", [
        'doc_id' => (string)$uploadedDocId,
        'verification_status' => 'verified',
        'remarks' => 'આધાર કાર્ડ ચકાસાયેલ છે'
    ], [], $cookieJar);
    return ($res['code'] === 200 && !empty($res['json']['success']));
});

runTest("Operator requests additional documents from citizen", function() use ($baseUrl, $cookieJar, $testAppId) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=request-additional-doc", [
        'application_id' => (string)$testAppId,
        'requested_documents' => 'રેશનકાર્ડ પેજ ૧ અને ૨',
        'instructions' => 'કૃપા કરીને રેશનકાર્ડની સ્પષ્ટ સ્કેન કરેલી નકલ અપલોડ કરો.'
    ], [], $cookieJar);
    return ($res['code'] === 200 && !empty($res['json']['success']) && $res['json']['new_status'] === 'additional_docs_required');
});

runTest("Operator adds public verification note", function() use ($baseUrl, $cookieJar, $testAppId) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=add-note", [
        'application_id' => (string)$testAppId,
        'note_text' => 'નાગરિકને ફોન દ્વારા સંપર્ક કરી વિગત સમજાવાઈ.',
        'is_public' => '1'
    ], [], $cookieJar);
    return ($res['code'] === 200 && !empty($res['json']['success']));
});

runTest("Operator transitions status to forwarded_to_authorized_channel with official ref", function() use ($baseUrl, $cookieJar, $testAppId) {
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=update-status", [
        'application_id' => (string)$testAppId,
        'status' => 'forwarded_to_authorized_channel',
        'official_ref' => 'NHA-GRV-2026-9911',
        'remarks' => 'સત્તાવાર PM-JAY બેનિફિશિયરી પોર્ટલ પર વિનંતી મોકલાઈ.'
    ], [], $cookieJar);
    return ($res['code'] === 200 && !empty($res['json']['success']) && $res['json']['new_status'] === 'forwarded_to_authorized_channel');
});

runTest("Supervisor mamlatdar1 can approve after official verification", function() use ($baseUrl, $testAppId) {
    $supCookie = tempnam(sys_get_temp_dir(), 'sup_cookie_');
    httpPost("{$baseUrl}/backend/api/auth.php", [
        'action' => 'login',
        'username' => 'mamlatdar1',
        'password' => 'Officer@2026'
    ], [], $supCookie);
    
    $res = httpPost("{$baseUrl}/backend/api/ayushman.php?action=update-status", [
        'application_id' => (string)$testAppId,
        'status' => 'approved',
        'official_ref' => 'NHA-GRV-2026-9911-ACK',
        'remarks' => 'સત્તાવાર પોર્ટલ પર સુધારો પૂર્ણ થયેલ છે.'
    ], [], $supCookie);
    @unlink($supCookie);
    return ($res['code'] === 200 && !empty($res['json']['success']) && $res['json']['new_status'] === 'approved');
});

// --- TEST GROUP 6: Secure Document Streaming & Tamper Protection ---
echo "\n[6] Document Streaming Security & HMAC Protection\n";

runTest("Direct unauthenticated document request without signature is blocked (403)", function() use ($baseUrl, $uploadedDocId) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=view-doc&doc_id={$uploadedDocId}");
    return $res['code'] === 403;
});

runTest("Document request with tampered HMAC signature is blocked (403)", function() use ($baseUrl, $uploadedDocId) {
    $exp = time() + 3600;
    $badSig = 'invalid_tampered_signature_123456';
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=view-doc&doc_id={$uploadedDocId}&exp={$exp}&sig={$badSig}");
    return $res['code'] === 403;
});

runTest("Document request with expired timestamp is blocked (403)", function() use ($baseUrl, $uploadedDocId) {
    $exp = time() - 3600; // expired 1 hour ago
    $secret = 'SmartSevaGujarat_Ayushman_Document_Secret_2026!';
    $sig = hash_hmac('sha256', $uploadedDocId . $exp, $secret);
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=view-doc&doc_id={$uploadedDocId}&exp={$exp}&sig={$sig}");
    return $res['code'] === 403;
});

runTest("Valid signed document request serves image bytes inline", function() use ($baseUrl, &$uploadedPreviewUrl) {
    if (empty($uploadedPreviewUrl)) return false;
    $res = httpGet("{$baseUrl}{$uploadedPreviewUrl}");
    return ($res['code'] === 200 && strlen($res['body']) > 50 && str_starts_with($res['body'], "\xFF\xD8\xFF"));
});

// --- TEST GROUP 7: Export Operational Report ---
echo "\n[7] Operational Report CSV Export\n";

runTest("Authenticated operator can export operational CSV without sensitive data", function() use ($baseUrl, $cookieJar) {
    $res = httpGet("{$baseUrl}/backend/api/ayushman.php?action=export-report", [], $cookieJar);
    if ($res['code'] !== 200) return false;
    $csv = $res['body'];
    $hasHeader = str_contains($csv, 'Reference No') && str_contains($csv, 'Applicant Name');
    $hasNoAadhaarSecret = !str_contains($csv, 'password') && !str_contains($csv, 'otp');
    return $hasHeader && $hasNoAadhaarSecret;
});

// --- TEST GROUP 8: Non-Regression of Existing Features ---
echo "\n[8] Regression Tests for Existing Kiosk Features\n";

runTest("Existing General Services catalog is unaffected", function() use ($baseUrl) {
    $res = httpGet("{$baseUrl}/backend/api/services.php");
    return ($res['code'] === 200 && !empty($res['json']['services']) && count($res['json']['services']) >= 7);
});

runTest("Existing General Kiosk queue loads normally for operator", function() use ($baseUrl, $cookieJar) {
    $res = httpGet("{$baseUrl}/backend/api/applications.php", [], $cookieJar);
    return ($res['code'] === 200 && !empty($res['json']['success']));
});

runTest("Existing Auth API session check (/action=me) succeeds", function() use ($baseUrl, $cookieJar) {
    $res = httpGet("{$baseUrl}/backend/api/auth.php?action=me", [], $cookieJar);
    return ($res['code'] === 200 && !empty($res['json']['logged_in']));
});

// Cleanup
@unlink($cookieJar);
@unlink($tempTextFile);
@unlink($tempExeFile);
@unlink($tempJpgFile);
@unlink($tempPdfFile);

echo "\n======================================================\n";
echo " TEST RESULTS: {$passed} / {$total} Passed (" . round(($passed / $total) * 100, 1) . "%)\n";
if ($failed > 0) {
    echo " {$failed} Tests FAILED!\n";
} else {
    echo " ALL TESTS PASSED SUCCESSFULLY! 🚀\n";
}
echo "======================================================\n\n";

exit($failed > 0 ? 1 : 0);
