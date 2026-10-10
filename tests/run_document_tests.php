<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Automated Comprehensive Test Suite for Multiple Documents System
 */

putenv('APP_ENV=testing');

require_once __DIR__ . '/../backend/config/db.php';
require_once __DIR__ . '/../backend/config/security.php';
require_once __DIR__ . '/../backend/config/documents_config.php';
require_once __DIR__ . '/../backend/config/payment_provider.php';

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
            echo "         Details: {$details}\n";
        }
    }
}

echo "\n{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "{$BOLD}SMART SEVA KIOSK - MULTIPLE DOCUMENTS SYSTEM TEST SUITE{$RESET}\n";
echo "Taluka Seva Sadan, Gujarat - Storage, Validation, Scanning & Lifecycle\n";
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n\n";

$pdo = Database::getConnection();

// Helper to create a minimal valid JPEG binary (1x1 pixel)
function createMinimalJpeg(): string {
    return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x01\x00H\x00H\x00\x00\xFF\xDB\x00C\x00\x08\x06\x06\x07\x06\x05\x08\x07\x07\x07\t\t\x08\n\x0C\x14\r\x0C\x0B\x0B\x0C\x19\x12\x13\x0F\x14\x1D\x1A\x1F\x1E\x1D\x1A\x1C\x1C $.' \",#\x1C\x1C(7),01444\x1F'9=82<.342\xFF\xC0\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00\xFF\xC4\x00\x1F\x00\x00\x01\x05\x01\x01\x01\x01\x01\x01\x00\x00\x00\x00\x00\x00\x00\x00\x01\x02\x03\x04\x05\x06\x07\x08\t\n\x0B\xFF\xDA\x00\x08\x01\x01\x00\x00?\x00\xBF\x00\xFF\xD9";
}

// Helper to create a minimal valid PDF binary
function createMinimalPdf(): string {
    return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 300 300 ] >>\nendobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n";
}

// Helper to invoke an API endpoint via PHP CLI runner
function callApiCli(string $scriptPath, array $get = [], array $post = [], array $files = [], ?string $rawBody = null): array {
    $runnerScript = tempnam(sys_get_temp_dir(), 'test_runner_') . '.php';

    $preScript = "<?php\n";
    $preScript .= "error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);\n";
    $preScript .= "putenv('APP_ENV=testing');\n";
    $preScript .= "\$_GET = " . var_export($get, true) . ";\n";
    $preScript .= "\$_POST = " . var_export($post, true) . ";\n";
    $preScript .= "\$_FILES = " . var_export($files, true) . ";\n";
    $preScript .= "\$_SERVER['REQUEST_METHOD'] = " . var_export((!empty($post) || !empty($files) || $rawBody !== null) ? 'POST' : 'GET', true) . ";\n";
    $preScript .= "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n";

    if ($rawBody !== null) {
        $preScript .= "\$GLOBALS['RAW_INPUT'] = " . var_export($rawBody, true) . ";\n";
    }

    $preScript .= "require " . var_export(realpath($scriptPath), true) . ";\n";

    file_put_contents($runnerScript, $preScript);
    $cmd = '"C:\\xampp\\php\\php.exe" ' . escapeshellarg($runnerScript) . ' 2>&1';
    $output = shell_exec($cmd);
    @unlink($runnerScript);

    // Extract JSON from output
    $json = null;
    $start = strpos((string)$output, '{');
    $end = strrpos((string)$output, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $jsonStr = substr((string)$output, $start, $end - $start + 1);
        $json = json_decode($jsonStr, true);
    }

    return [
        'raw' => (string)$output,
        'json' => $json
    ];
}

// -----------------------------------------------------------------------------
// SUITE 1: Configuration, Categories & Magic Signature Validation
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 1] Configuration, Categories & Magic Signature Validation{$RESET}\n";

$categories = DocumentConfig::getCategories();
assertTest('Standard 10 document categories configured', count($categories) === 10);
assertTest('Category identity_proof exists with Gujarati name', isset($categories['identity_proof']) && !empty($categories['identity_proof']['name_gu']));
assertTest('Category address_proof exists with English name', isset($categories['address_proof']) && !empty($categories['address_proof']['name_en']));
assertTest('Category income_cert exists with Hindi name', isset($categories['income_cert']) && !empty($categories['income_cert']['name_hi']));

$maxSize = DocumentConfig::getMaxFileSizeBytes();
assertTest('Configured max file size is 10MB', $maxSize === 10 * 1024 * 1024);

// Magic byte signature detection & validation via DocumentConfig::validateFile()
$fakePdfPath = sys_get_temp_dir() . '/test_spoofed.pdf';
file_put_contents($fakePdfPath, 'This is plain text pretending to be a PDF document');

$spoofedFile = [
    'name' => 'document.pdf',
    'tmp_name' => $fakePdfPath,
    'size' => filesize($fakePdfPath),
    'error' => UPLOAD_ERR_OK
];

$spoofedRejected = false;
try {
    DocumentConfig::validateFile($spoofedFile);
} catch (InvalidArgumentException $e) {
    $spoofedRejected = true;
}
assertTest('Rejects spoofed plain text file with .pdf extension', $spoofedRejected === true);
@unlink($fakePdfPath);

// Valid PDF validation
$realPdfPath = sys_get_temp_dir() . '/test_real.pdf';
file_put_contents($realPdfPath, createMinimalPdf());
$realPdfFile = [
    'name' => 'genuine_aadhaar.pdf',
    'tmp_name' => $realPdfPath,
    'size' => filesize($realPdfPath),
    'error' => UPLOAD_ERR_OK
];
$realPdfMeta = DocumentConfig::validateFile($realPdfFile);
assertTest('Validates genuine PDF magic bytes (%PDF-)', $realPdfMeta['mime_type'] === 'application/pdf');
assertTest('Computes 64-char SHA-256 hash', strlen($realPdfMeta['file_hash']) === 64);
@unlink($realPdfPath);

// Valid JPEG validation
$realJpegPath = sys_get_temp_dir() . '/test_real.jpg';
file_put_contents($realJpegPath, createMinimalJpeg());
$realJpegFile = [
    'name' => 'ration_card.jpg',
    'tmp_name' => $realJpegPath,
    'size' => filesize($realJpegPath),
    'error' => UPLOAD_ERR_OK
];
$realJpegMeta = DocumentConfig::validateFile($realJpegFile);
assertTest('Validates genuine JPEG magic bytes (\xFF\xD8\xFF)', $realJpegMeta['mime_type'] === 'image/jpeg');
@unlink($realJpegPath);

// -----------------------------------------------------------------------------
// SUITE 2: Storage Directory & Security Controls
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 2] Storage Directory & Security Controls{$RESET}\n";

$storageDir = DocumentConfig::getStorageDirectory();
assertTest('Protected documents storage directory exists', is_dir($storageDir));
assertTest('Protected directory has .htaccess blocking direct web access', file_exists($storageDir . '/.htaccess'));

$htaccessContent = file_get_contents($storageDir . '/.htaccess');
assertTest('.htaccess contains Deny from all', strpos($htaccessContent, 'Deny from all') !== false);

// -----------------------------------------------------------------------------
// SUITE 3: Draft Session Document Upload & Duplicate Prevention
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 3] Draft Session Document Upload & Duplicate Detection{$RESET}\n";

$testDraftId = 'test_draft_' . bin2hex(random_bytes(6));
$documentsScript = __DIR__ . '/../backend/api/documents.php';

// Upload 1: Valid Aadhaar Identity Proof PDF
$tempDoc1 = sys_get_temp_dir() . '/test_aadhaar.pdf';
file_put_contents($tempDoc1, createMinimalPdf());

$resUpload1 = callApiCli(
    $documentsScript,
    ['action' => 'upload'],
    [
        'draft_session_id' => $testDraftId,
        'category' => 'identity_proof',
        'service_id' => 1
    ],
    [
        'document' => [
            'name' => 'aadhaar_card_original.pdf',
            'type' => 'application/pdf',
            'tmp_name' => $tempDoc1,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tempDoc1)
        ]
    ]
);

$json1 = $resUpload1['json'];
assertTest('Draft document 1 (Aadhaar PDF) uploaded successfully', isset($json1['success']) && $json1['success'] === true);
assertTest('Uploaded document assigned unique document ID', isset($json1['document']['id']) && $json1['document']['id'] > 0);
assertTest('Assigned category is identity_proof', isset($json1['document']['category']) && $json1['document']['category'] === 'identity_proof');
$doc1Id = $json1['document']['id'] ?? 0;

// Upload 2: Attempt Duplicate Upload of the exact same file in same session
$resDup = callApiCli(
    $documentsScript,
    ['action' => 'upload'],
    [
        'draft_session_id' => $testDraftId,
        'category' => 'identity_proof',
        'service_id' => 1
    ],
    [
        'document' => [
            'name' => 'aadhaar_duplicate_copy.pdf',
            'type' => 'application/pdf',
            'tmp_name' => $tempDoc1,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tempDoc1)
        ]
    ]
);
@unlink($tempDoc1);

$dupJson = $resDup['json'];
assertTest('Duplicate file upload in same draft session is rejected', isset($dupJson['success']) && $dupJson['success'] === false);
assertTest('Duplicate rejection returns clear warning message', isset($dupJson['error']) && (strpos($dupJson['error'], 'પહેલેથી જ અપલોડ') !== false || strpos($dupJson['error'], 'Duplicate') !== false));

// Upload 3: Valid Light Bill Address Proof JPEG
$tempDoc2 = sys_get_temp_dir() . '/test_lightbill.jpg';
file_put_contents($tempDoc2, createMinimalJpeg());

$resUpload2 = callApiCli(
    $documentsScript,
    ['action' => 'upload'],
    [
        'draft_session_id' => $testDraftId,
        'category' => 'address_proof',
        'service_id' => 1
    ],
    [
        'document' => [
            'name' => 'light_bill_september.jpg',
            'type' => 'image/jpeg',
            'tmp_name' => $tempDoc2,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tempDoc2)
        ]
    ]
);
@unlink($tempDoc2);

$json2 = $resUpload2['json'];
assertTest('Draft document 2 (Light Bill JPEG) uploaded successfully', isset($json2['success']) && $json2['success'] === true);
$doc2Id = $json2['document']['id'] ?? 0;

// -----------------------------------------------------------------------------
// SUITE 4: Document Listing, Replacement & Secure HMAC Tokens
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 4] Document Listing, Replacement & Secure Tokens{$RESET}\n";

// List documents for this draft session
$resList = callApiCli(
    $documentsScript,
    [
        'action' => 'list',
        'draft_session_id' => $testDraftId
    ]
);
$listJson = $resList['json'];
assertTest('List endpoint returns success for draft session', isset($listJson['success']) && $listJson['success'] === true);
assertTest('Draft session has exactly 2 uploaded documents', isset($listJson['documents']) && count($listJson['documents']) === 2);

$listedDoc1 = $listJson['documents'][0] ?? [];
assertTest('Document list item contains secure preview_url', !empty($listedDoc1['preview_url']));
assertTest('Document list item contains secure download_url', !empty($listedDoc1['download_url']));

// Replace Document 2 with updated scan
$tempDoc2Replace = sys_get_temp_dir() . '/test_lightbill_v2.jpg';
file_put_contents($tempDoc2Replace, createMinimalJpeg());

$resReplace = callApiCli(
    $documentsScript,
    ['action' => 'replace'],
    [
        'id' => $doc2Id,
        'draft_session_id' => $testDraftId
    ],
    [
        'document' => [
            'name' => 'light_bill_october_updated.jpg',
            'type' => 'image/jpeg',
            'tmp_name' => $tempDoc2Replace,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tempDoc2Replace)
        ]
    ]
);
@unlink($tempDoc2Replace);

$replaceJson = $resReplace['json'];
assertTest('Replace document endpoint succeeds', isset($replaceJson['success']) && $replaceJson['success'] === true);
assertTest('Document original name updated in database', isset($replaceJson['document']['original_name']) && $replaceJson['document']['original_name'] === 'light_bill_october_updated.jpg');

// -----------------------------------------------------------------------------
// SUITE 5: Multi-Page Scanner & Pure PHP PDF Generation (combine-scan)
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 5] Multi-Page Scanner & Pure PHP PDF Compiler{$RESET}\n";

$jpegDataUrl = 'data:image/jpeg;base64,' . base64_encode(createMinimalJpeg());

$combinePayload = json_encode([
    'draft_session_id' => $testDraftId,
    'category' => 'income_cert',
    'service_id' => 1,
    'pages' => [$jpegDataUrl, $jpegDataUrl, $jpegDataUrl]
]);

$resCombine = callApiCli(
    $documentsScript,
    ['action' => 'combine-scan'],
    [],
    [],
    $combinePayload
);

$combineJson = $resCombine['json'];
assertTest('Combine-scan endpoint responds with success', isset($combineJson['success']) && $combineJson['success'] === true);
assertTest('Compiled multi-page document has page_count = 3', isset($combineJson['document']['page_count']) && (int)$combineJson['document']['page_count'] === 3);
assertTest('Compiled document is flagged as is_scanned = 1', isset($combineJson['document']['is_scanned']) && (int)$combineJson['document']['is_scanned'] === 1);
$scannedDocId = $combineJson['document']['id'] ?? 0;

// -----------------------------------------------------------------------------
// SUITE 6: Service Document Checklist Validation
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 6] Service Document Checklist Validation{$RESET}\n";

$resChecklist = callApiCli(
    $documentsScript,
    [
        'action' => 'validate-checklist',
        'draft_session_id' => $testDraftId,
        'service_id' => 1
    ]
);

$checkJson = $resChecklist['json'];
assertTest('Checklist validation endpoint responds with success', isset($checkJson['success']) && $checkJson['success'] === true);
assertTest('Checklist reports readiness status based on mandatory proofs', isset($checkJson['is_ready']));
assertTest('Checklist reports uploaded documents count >= 3', isset($checkJson['uploaded_count']) && $checkJson['uploaded_count'] >= 3);

// -----------------------------------------------------------------------------
// SUITE 7: Application Submission & Document Binding
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 7] Application Submission & Document Binding{$RESET}\n";

$submitScript = __DIR__ . '/../backend/api/submit.php';
$testMobile = '98250' . rand(10000, 99999);
$testAadhaar = '12345678' . rand(1000, 9999);

$resSubmit = callApiCli(
    $submitScript,
    [],
    [
        'service_id' => 1,
        'citizen_name_gu' => 'રમેશભાઈ બાબુભાઈ પટેલ',
        'citizen_name_en' => 'Rameshbhai Babubhai Patel',
        'mobile' => $testMobile,
        'aadhaar' => $testAadhaar,
        'address' => 'મકાન નં. ૧૨, સરદાર પટેલ ચોક, માણસા',
        'draft_session_id' => $testDraftId
    ]
);

$submitJson = $resSubmit['json'];
assertTest('Application submitted successfully with draft_session_id', isset($submitJson['success']) && $submitJson['success'] === true);
assertTest('Application assigned unique URN (GUJ-TSS-2026-XXXXXX)', isset($submitJson['acknowledgement']['urn']) && preg_match('/^GUJ-TSS-2026-[A-Z0-9]+$/', $submitJson['acknowledgement']['urn']) === 1);

$appId = $submitJson['acknowledgement']['id'] ?? 0;
$stmt = $pdo->prepare("SELECT COUNT(*) as count FROM documents WHERE application_id = ?");
$stmt->execute([$appId]);
$boundDocsCount = (int)$stmt->fetch()['count'];

assertTest("Draft documents successfully linked to created application ID (count: {$boundDocsCount})", $boundDocsCount >= 3);

// Verify draft session documents are now bound and draft_session_id is cleared
$stmtDraft = $pdo->prepare("SELECT COUNT(*) as count FROM documents WHERE draft_session_id = ? AND (application_id IS NULL OR application_id = 0)");
$stmtDraft->execute([$testDraftId]);
$remainingDrafts = (int)$stmtDraft->fetch()['count'];
assertTest('Draft session documents successfully bound to application', $remainingDrafts === 0);

// -----------------------------------------------------------------------------
// SUITE 8: Billable Scanning Pricing Integration
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 8] Billable Scanning Pricing Integration{$RESET}\n";

// Pure upload (0 scanned pages) -> Scanning fee must be 0
$feeUploadOnly = PaymentGateway::calculateFee($pdo, 1, false, false, 0);
assertTest('Pure file upload (0 scanned pages) has 0 scanning charge', $feeUploadOnly['scanning_fee_inr'] === 0.0);

// 3 scanned pages with scanning active -> Scanning fee charged per page
$feeWithScans = PaymentGateway::calculateFee($pdo, 1, true, false, 3);
assertTest('3 scanned pages incurs transparent scanning charge', $feeWithScans['scanning_fee_inr'] > 0.0);
assertTest('Total fee equals government fee plus billable scanning pages', $feeWithScans['total_amount_inr'] === ($feeWithScans['govt_fee_inr'] + $feeWithScans['scanning_fee_inr']));

// Cleanup test records
$pdo->prepare("DELETE FROM audit_logs WHERE application_id = ?")->execute([$appId]);
$pdo->prepare("DELETE FROM documents WHERE application_id = ?")->execute([$appId]);
$pdo->prepare("DELETE FROM applications WHERE id = ?")->execute([$appId]);

// -----------------------------------------------------------------------------
// SUMMARY
// -----------------------------------------------------------------------------
echo "\n{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "{$BOLD}TEST EXECUTION SUMMARY:{$RESET}\n";
echo "Total Tests Run:  {$testsRun}\n";
echo "Passed:           {$GREEN}{$passedCount}{$RESET}\n";
echo "Failed:           " . ($failedCount > 0 ? "{$RED}{$failedCount}{$RESET}" : "0") . "\n";
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n";

if ($failedCount > 0) {
    exit(1);
}
exit(0);
