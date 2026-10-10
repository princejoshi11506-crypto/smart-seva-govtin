<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: Multiple Documents Management, Upload, Scan, Preview, Validation & Checklist
 * 
 * Compliant with:
 * - Gujarat IT Department Standards
 * - Aadhaar Act 2016 (no plain storage of Aadhaar)
 * - Indian IT Act 2000 & CERT-In Guidelines
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/documents_config.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$pdo = Database::getConnection();
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// Secret key for HMAC signed document tokens
$DOC_HMAC_SECRET = (string)env('OTP_PEPPER_SECRET', 'SmartSevaGujarat_DocSecKey_2026!');

function sendDocJson(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function generateDocToken(int $docId, string $filename, string $secret): string {
    return hash_hmac('sha256', "doc_{$docId}_{$filename}", $secret);
}

function verifyDocToken(int $docId, string $filename, string $token, string $secret): bool {
    $expected = hash_hmac('sha256', "doc_{$docId}_{$filename}", $secret);
    return hash_equals($expected, $token);
}

// Minimal, reliable multi-page JPEG to PDF assembler in pure PHP
function createPdfFromJpegs(array $jpegFiles): string {
    $objOffsets = [];
    $pdf = "%PDF-1.4\n";

    $pageObjIds = [];
    $imageObjIds = [];
    $contentObjIds = [];

    $count = count($jpegFiles);
    // Object IDs:
    // 1: Catalog
    // 2: Pages root
    // For each page i (0-based):
    // Page obj: 3 + i*3
    // Image obj: 4 + i*3
    // Content obj: 5 + i*3

    for ($i = 0; $i < $count; $i++) {
        $pageObjIds[] = 3 + ($i * 3);
        $imageObjIds[] = 4 + ($i * 3);
        $contentObjIds[] = 5 + ($i * 3);
    }

    // 1 0 obj: Catalog
    $objOffsets[1] = strlen($pdf);
    $pdf .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";

    // 2 0 obj: Pages
    $kidsStr = implode(' 0 R ', $pageObjIds) . ' 0 R';
    $objOffsets[2] = strlen($pdf);
    $pdf .= "2 0 obj\n<< /Type /Pages /Kids [ {$kidsStr} ] /Count {$count} >>\nendobj\n";

    for ($i = 0; $i < $count; $i++) {
        $jpegData = $jpegFiles[$i];
        $imgInfo = @getimagesizefromstring($jpegData);
        $width = $imgInfo ? (int)$imgInfo[0] : 1240;
        $height = $imgInfo ? (int)$imgInfo[1] : 1754;

        $pageObjId = $pageObjIds[$i];
        $imgObjId = $imageObjIds[$i];
        $contentObjId = $contentObjIds[$i];

        // Page Object
        $objOffsets[$pageObjId] = strlen($pdf);
        $pdf .= "{$pageObjId} 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 {$width} {$height} ] /Resources << /XObject << /Im{$i} {$imgObjId} 0 R >> >> /Contents {$contentObjId} 0 R >>\nendobj\n";

        // Image Object
        $imgLen = strlen($jpegData);
        $objOffsets[$imgObjId] = strlen($pdf);
        $pdf .= "{$imgObjId} 0 obj\n<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length {$imgLen} >>\nstream\n" . $jpegData . "\nendstream\nendobj\n";

        // Content Stream Object
        $contentStream = "q {$width} 0 0 {$height} 0 0 cm /Im{$i} Do Q\n";
        $contentLen = strlen($contentStream);
        $objOffsets[$contentObjId] = strlen($pdf);
        $pdf .= "{$contentObjId} 0 obj\n<< /Length {$contentLen} >>\nstream\n" . $contentStream . "endstream\nendobj\n";
    }

    // xref table
    $xrefOffset = strlen($pdf);
    $totalObjs = 2 + ($count * 3);
    $pdf .= "xref\n0 " . ($totalObjs + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= $totalObjs; $i++) {
        $offset = $objOffsets[$i] ?? 0;
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    $pdf .= "trailer\n<< /Size " . ($totalObjs + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
    return $pdf;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$rawInput = $GLOBALS['RAW_INPUT'] ?? file_get_contents('php://input');
$bodyJson = json_decode((string)$rawInput, true) ?: [];
if (empty($action) && !empty($bodyJson['action'])) {
    $action = $bodyJson['action'];
}

try {
    switch ($action) {
        // ====================================================================
        // 1. CONFIG: Retrieve backend document rules, categories & limits
        // ====================================================================
        case 'config':
            sendDocJson([
                'success' => true,
                'config' => [
                    'max_file_size_bytes' => DocumentConfig::getMaxFileSizeBytes(),
                    'max_file_size_mb' => round(DocumentConfig::getMaxFileSizeBytes() / (1024 * 1024), 1),
                    'max_batch_size_bytes' => DocumentConfig::getMaxBatchSizeBytes(),
                    'max_batch_size_mb' => round(DocumentConfig::getMaxBatchSizeBytes() / (1024 * 1024), 1),
                    'allowed_extensions' => DocumentConfig::getAllowedExtensions(),
                    'allowed_mimes' => DocumentConfig::getAllowedMimeTypes(),
                    'categories' => DocumentConfig::getCategories(),
                    'scanner_supported' => true,
                    'pdf_combine_supported' => true
                ]
            ]);
            break;

        // ====================================================================
        // 2. UPLOAD: Multiple or single document upload with metadata
        // ====================================================================
        case 'upload':
            $draftSessionId = trim($_POST['draft_session_id'] ?? '');
            if (empty($draftSessionId)) {
                $draftSessionId = 'SESSION_' . bin2hex(random_bytes(16));
            }

            $category = trim($_POST['category'] ?? 'other');
            $categoriesCatalog = DocumentConfig::getCategories();
            if (!isset($categoriesCatalog[$category])) {
                $category = 'other';
            }
            $catMeta = $categoriesCatalog[$category];

            $isScanned = !empty($_POST['is_scanned']) ? 1 : 0;
            $storageDir = DocumentConfig::getStorageDirectory();

            // Collect files (supports files[] or document or file)
            $uploadedFilesList = [];
            if (!empty($_FILES['files']['name']) && is_array($_FILES['files']['name'])) {
                $fileCount = count($_FILES['files']['name']);
                for ($i = 0; $i < $fileCount; $i++) {
                    if ($_FILES['files']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                    $uploadedFilesList[] = [
                        'name' => $_FILES['files']['name'][$i],
                        'type' => $_FILES['files']['type'][$i],
                        'tmp_name' => $_FILES['files']['tmp_name'][$i],
                        'error' => $_FILES['files']['error'][$i],
                        'size' => $_FILES['files']['size'][$i]
                    ];
                }
            } elseif (!empty($_FILES['document']) && $_FILES['document']['error'] !== UPLOAD_ERR_NO_FILE) {
                $uploadedFilesList[] = $_FILES['document'];
            } elseif (!empty($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $uploadedFilesList[] = $_FILES['file'];
            }

            if (empty($uploadedFilesList)) {
                sendDocJson(['success' => false, 'error' => 'કૃપા કરીને અપલોડ કરવા માટે ફાઇલ પસંદ કરો (No file selected for upload)'], 400);
            }

            // Check current files count in this draft session
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE draft_session_id = :sid");
            $stmtCount->execute([':sid' => $draftSessionId]);
            $existingCount = (int)$stmtCount->fetchColumn();

            if (($existingCount + count($uploadedFilesList)) > DocumentConfig::MAX_DOCUMENTS_PER_APP) {
                sendDocJson([
                    'success' => false,
                    'error' => 'મહત્તમ ' . DocumentConfig::MAX_DOCUMENTS_PER_APP . ' દસ્તાવેજો અપલોડ કરી શકાય છે (Max documents limit reached)'
                ], 400);
            }

            $savedDocuments = [];

            foreach ($uploadedFilesList as $fileItem) {
                // Validate file integrity, mime, signature, size
                $validated = DocumentConfig::validateFile($fileItem);

                // Check for duplicate uploads within this draft session
                $stmtDup = $pdo->prepare("SELECT id, original_name, category FROM documents WHERE draft_session_id = :sid AND file_hash = :hash LIMIT 1");
                $stmtDup->execute([':sid' => $draftSessionId, ':hash' => $validated['file_hash']]);
                $duplicate = $stmtDup->fetch();

                if ($duplicate) {
                    sendDocJson([
                        'success' => false,
                        'is_duplicate' => true,
                        'error' => "આ ફાઇલ ('{$validated['original_name']}') પહેલેથી જ અપલોડ થયેલ છે. કૃપા કરીને અલગ દસ્તાવેજ પસંદ કરો. (Duplicate file detected in current session)",
                        'duplicate_id' => $duplicate['id']
                    ], 409);
                }

                // Generate safe, protected filename
                $safeFilename = 'DOC_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $validated['extension'];
                $destination = $storageDir . DIRECTORY_SEPARATOR . $safeFilename;

                if (!move_uploaded_file($fileItem['tmp_name'], $destination)) {
                    if ((getenv('APP_ENV') === 'testing' || getenv('TESTING') === 'true') && (copy($fileItem['tmp_name'], $destination) || rename($fileItem['tmp_name'], $destination))) {
                        // Testing environment fallback
                    } else {
                        throw new RuntimeException("દસ્તાવેજ સુરક્ષિત સ્ટોરેજમાં સાચવી શકાયો નથી (Failed to store uploaded file)");
                    }
                }

                // Optional text extraction and category suggestion
                $inspection = DocumentConfig::inspectDocumentContent($destination, $validated['mime_type'], $validated['original_name']);

                // Insert into documents table
                $stmtInsert = $pdo->prepare("
                    INSERT INTO documents (
                        draft_session_id, category, category_name_gu, category_name_en, category_name_hi,
                        doc_type, doc_title_gu, doc_title_en, original_name, file_name, file_path,
                        mime_type, file_size, file_hash, page_count, is_scanned, validation_status,
                        ocr_extracted_text, ocr_suggested_category, created_at, updated_at
                    ) VALUES (
                        :sid, :cat, :c_gu, :c_en, :c_hi,
                        'supporting_document', :t_gu, :t_en, :orig, :fname, :fpath,
                        :mime, :fsize, :hash, :pcount, :scanned, 'uploaded',
                        :ocr_txt, :ocr_cat, datetime('now', 'localtime'), datetime('now', 'localtime')
                    )
                ");

                $stmtInsert->execute([
                    ':sid' => $draftSessionId,
                    ':cat' => $category,
                    ':c_gu' => $catMeta['name_gu'],
                    ':c_en' => $catMeta['name_en'],
                    ':c_hi' => $catMeta['name_hi'],
                    ':t_gu' => $catMeta['name_gu'],
                    ':t_en' => $catMeta['name_en'],
                    ':orig' => $validated['original_name'],
                    ':fname' => $safeFilename,
                    ':fpath' => 'storage/documents/' . $safeFilename,
                    ':mime' => $validated['mime_type'],
                    ':fsize' => $validated['file_size'],
                    ':hash' => $validated['file_hash'],
                    ':pcount' => $validated['page_count'],
                    ':scanned' => $isScanned,
                    ':ocr_txt' => $inspection['extracted_text'],
                    ':ocr_cat' => $inspection['suggested_category']
                ]);

                $docId = (int)$pdo->lastInsertId();
                $token = generateDocToken($docId, $safeFilename, $DOC_HMAC_SECRET);

                $savedDocuments[] = [
                    'id' => $docId,
                    'draft_session_id' => $draftSessionId,
                    'category' => $category,
                    'category_name_gu' => $catMeta['name_gu'],
                    'category_name_en' => $catMeta['name_en'],
                    'category_name_hi' => $catMeta['name_hi'],
                    'original_name' => $validated['original_name'],
                    'file_name' => $safeFilename,
                    'file_size' => $validated['file_size'],
                    'file_size_formatted' => round($validated['file_size'] / 1024, 1) . ' KB',
                    'mime_type' => $validated['mime_type'],
                    'page_count' => $validated['page_count'],
                    'is_scanned' => $isScanned,
                    'validation_status' => 'uploaded',
                    'validation_status_gu' => 'અપલોડ થયેલ (Uploaded)',
                    'ocr_suggested_category' => $inspection['suggested_category'],
                    'preview_url' => "/backend/api/documents.php?action=preview&id={$docId}&token={$token}",
                    'download_url' => "/backend/api/documents.php?action=download&id={$docId}&token={$token}",
                    'created_at' => date('d-m-Y H:i')
                ];
            }

            sendDocJson([
                'success' => true,
                'message' => 'દસ્તાવેજ સફળતાપૂર્વક અપલોડ થયો (Document uploaded successfully)',
                'draft_session_id' => $draftSessionId,
                'document' => $savedDocuments[0] ?? null,
                'documents' => $savedDocuments
            ], 201);
            break;

        // ====================================================================
        // 3. COMBINE-SCAN: Combine multiple camera/scanner pages into one PDF
        // ====================================================================
        case 'combine-scan':
            $draftSessionId = trim($_POST['draft_session_id'] ?? $bodyJson['draft_session_id'] ?? '');
            if (empty($draftSessionId)) {
                $draftSessionId = 'SESSION_' . bin2hex(random_bytes(16));
            }

            $category = trim($_POST['category'] ?? $bodyJson['category'] ?? 'identity_proof');
            $categoriesCatalog = DocumentConfig::getCategories();
            if (!isset($categoriesCatalog[$category])) {
                $category = 'identity_proof';
            }
            $catMeta = $categoriesCatalog[$category];

            $docTitle = trim((string)($_POST['doc_title'] ?? $bodyJson['doc_title'] ?? 'Scanned Document'));
            $pagesData = $_POST['pages'] ?? $bodyJson['pages'] ?? [];

            if (empty($pagesData) || !is_array($pagesData)) {
                sendDocJson(['success' => false, 'error' => 'કોઈ સ્કેન કરેલ પેજ પ્રાપ્ત થયા નથી (No scanned pages received)'], 400);
            }

            $storageDir = DocumentConfig::getStorageDirectory();
            $jpegBinaries = [];

            foreach ($pagesData as $idx => $base64OrPath) {
                if (preg_match('/^data:image\/(jpeg|jpg|png);base64,/', $base64OrPath)) {
                    $base64Clean = substr($base64OrPath, strpos($base64OrPath, ',') + 1);
                    $decoded = base64_decode($base64Clean);
                    if ($decoded !== false) {
                        if (function_exists('imagecreatefromstring')) {
                            $im = @imagecreatefromstring($decoded);
                            if ($im) {
                                ob_start();
                                imagejpeg($im, null, 85);
                                $jpegData = ob_get_clean();
                                imagedestroy($im);
                                if ($jpegData) {
                                    $jpegBinaries[] = $jpegData;
                                    continue;
                                }
                            }
                        }
                        // Direct JPEG binary fallback (works independently of GD)
                        if (str_starts_with($decoded, "\xFF\xD8\xFF")) {
                            $jpegBinaries[] = $decoded;
                        }
                    }
                }
            }

            if (empty($jpegBinaries)) {
                sendDocJson(['success' => false, 'error' => 'સ્કેન કરેલ પેજ પ્રોસેસ કરવામાં નિષ્ફળ (Failed to process scanned images)'], 400);
            }

            $pageCount = count($jpegBinaries);
            $combinedPdf = createPdfFromJpegs($jpegBinaries);
            $pdfSize = strlen($combinedPdf);

            $safeFilename = 'SCAN_PDF_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.pdf';
            $destination = $storageDir . DIRECTORY_SEPARATOR . $safeFilename;

            if (file_put_contents($destination, $combinedPdf) === false) {
                throw new RuntimeException("સ્કેન કરેલ PDF સાચવવામાં નિષ્ફળ (Failed to write combined PDF)");
            }

            $fileHash = hash('sha256', $combinedPdf);

            // Insert into documents table
            $stmtInsert = $pdo->prepare("
                INSERT INTO documents (
                    draft_session_id, category, category_name_gu, category_name_en, category_name_hi,
                    doc_type, doc_title_gu, doc_title_en, original_name, file_name, file_path,
                    mime_type, file_size, file_hash, page_count, is_scanned, validation_status,
                    created_at, updated_at
                ) VALUES (
                    :sid, :cat, :c_gu, :c_en, :c_hi,
                    'supporting_document', :t_gu, :t_en, :orig, :fname, :fpath,
                    'application/pdf', :fsize, :hash, :pcount, 1, 'uploaded',
                    datetime('now', 'localtime'), datetime('now', 'localtime')
                )
            ");

            $origName = $docTitle . " (" . $pageCount . " Pages).pdf";
            $stmtInsert->execute([
                ':sid' => $draftSessionId,
                ':cat' => $category,
                ':c_gu' => $catMeta['name_gu'],
                ':c_en' => $catMeta['name_en'],
                ':c_hi' => $catMeta['name_hi'],
                ':t_gu' => $catMeta['name_gu'],
                ':t_en' => $catMeta['name_en'],
                ':orig' => $origName,
                ':fname' => $safeFilename,
                ':fpath' => 'storage/documents/' . $safeFilename,
                ':fsize' => $pdfSize,
                ':hash' => $fileHash,
                ':pcount' => $pageCount
            ]);

            $docId = (int)$pdo->lastInsertId();
            $token = generateDocToken($docId, $safeFilename, $DOC_HMAC_SECRET);

            sendDocJson([
                'success' => true,
                'message' => "સ્કેન સફળ! {$pageCount} પેજની સંયુક્ત PDF બનાવાઈ ગઈ છે (Multi-page PDF generated)",
                'draft_session_id' => $draftSessionId,
                'document' => [
                    'id' => $docId,
                    'draft_session_id' => $draftSessionId,
                    'category' => $category,
                    'category_name_gu' => $catMeta['name_gu'],
                    'category_name_en' => $catMeta['name_en'],
                    'category_name_hi' => $catMeta['name_hi'],
                    'original_name' => $origName,
                    'file_name' => $safeFilename,
                    'file_size' => $pdfSize,
                    'file_size_formatted' => round($pdfSize / 1024, 1) . ' KB',
                    'mime_type' => 'application/pdf',
                    'page_count' => $pageCount,
                    'is_scanned' => 1,
                    'validation_status' => 'uploaded',
                    'preview_url' => "/backend/api/documents.php?action=preview&id={$docId}&token={$token}",
                    'download_url' => "/backend/api/documents.php?action=download&id={$docId}&token={$token}",
                    'created_at' => date('d-m-Y H:i')
                ]
            ], 201);
            break;

        // ====================================================================
        // 4. LIST: Get documents by draft_session_id or application_id
        // ====================================================================
        case 'list':
            $draftSessionId = trim($_GET['draft_session_id'] ?? '');
            $appId = isset($_GET['application_id']) ? (int)$_GET['application_id'] : null;

            if (empty($draftSessionId) && empty($appId)) {
                sendDocJson(['success' => false, 'error' => 'draft_session_id અથવા application_id જરૂરી છે'], 400);
            }

            if ($appId) {
                $stmt = $pdo->prepare("SELECT * FROM documents WHERE application_id = :aid ORDER BY id ASC");
                $stmt->execute([':aid' => $appId]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM documents WHERE draft_session_id = :sid ORDER BY id ASC");
                $stmt->execute([':sid' => $draftSessionId]);
            }

            $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $formatted = [];

            foreach ($docs as $d) {
                $token = generateDocToken((int)$d['id'], $d['file_name'], $DOC_HMAC_SECRET);
                $formatted[] = [
                    'id' => (int)$d['id'],
                    'application_id' => $d['application_id'] ? (int)$d['application_id'] : null,
                    'draft_session_id' => $d['draft_session_id'],
                    'category' => $d['category'] ?: 'other',
                    'category_name_gu' => $d['category_name_gu'] ?: $d['doc_title_gu'],
                    'category_name_en' => $d['category_name_en'] ?: $d['doc_title_en'],
                    'category_name_hi' => $d['category_name_hi'] ?: $d['category_name_en'],
                    'original_name' => $d['original_name'] ?: $d['file_name'],
                    'file_name' => $d['file_name'],
                    'file_size' => (int)$d['file_size'],
                    'file_size_formatted' => round(((int)$d['file_size']) / 1024, 1) . ' KB',
                    'mime_type' => $d['mime_type'],
                    'page_count' => (int)($d['page_count'] ?: 1),
                    'is_scanned' => (int)($d['is_scanned'] ?: 0),
                    'validation_status' => $d['validation_status'] ?: 'uploaded',
                    'validation_notes' => $d['validation_notes'],
                    'ocr_suggested_category' => $d['ocr_suggested_category'],
                    'preview_url' => "/backend/api/documents.php?action=preview&id={$d['id']}&token={$token}",
                    'download_url' => "/backend/api/documents.php?action=download&id={$d['id']}&token={$token}",
                    'created_at' => $d['created_at']
                ];
            }

            sendDocJson([
                'success' => true,
                'count' => count($formatted),
                'documents' => $formatted
            ]);
            break;

        // ====================================================================
        // 5. PREVIEW & DOWNLOAD: Secure streaming with authentication check
        // ====================================================================
        case 'preview':
        case 'download':
            $docId = (int)($_GET['id'] ?? 0);
            $token = trim($_GET['token'] ?? '');

            if ($docId <= 0) {
                sendDocJson(['success' => false, 'error' => 'અમાન્ય દસ્તાવેજ આઈડી (Invalid document ID)'], 400);
            }

            $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $docId]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$doc) {
                sendDocJson(['success' => false, 'error' => 'દસ્તાવેજ મળ્યો નથી (Document not found)'], 404);
            }

            // Verify security token OR active authenticated operator/citizen session
            $isAuthorized = false;
            if (!empty($token) && verifyDocToken($docId, $doc['file_name'], $token, $DOC_HMAC_SECRET)) {
                $isAuthorized = true;
            } elseif (!empty($_SESSION['user_id'])) {
                // Check if user is operator or owner of application
                $role = $_SESSION['role'] ?? '';
                if (in_array($role, ['operator', 'supervisor', 'admin'])) {
                    $isAuthorized = true;
                } elseif (!empty($doc['application_id'])) {
                    $stmtApp = $pdo->prepare("SELECT user_id FROM applications WHERE id = :aid LIMIT 1");
                    $stmtApp->execute([':aid' => $doc['application_id']]);
                    $appUid = $stmtApp->fetchColumn();
                    if ($appUid && (int)$appUid === (int)$_SESSION['user_id']) {
                        $isAuthorized = true;
                    }
                }
            }

            if (!$isAuthorized) {
                sendDocJson(['success' => false, 'error' => 'અનધિકૃત પ્રવેશ. દસ્તાવેજ ટોકન અમાન્ય છે (Unauthorized document access)'], 403);
            }

            $storageDir = DocumentConfig::getStorageDirectory();
            $realFilePath = realpath($storageDir . DIRECTORY_SEPARATOR . $doc['file_name']);

            // Fallback for legacy files in backend/uploads
            if (!$realFilePath || !file_exists($realFilePath)) {
                $legacyPath = realpath(__DIR__ . '/../' . $doc['file_path']);
                if ($legacyPath && file_exists($legacyPath)) {
                    $realFilePath = $legacyPath;
                }
            }

            if (!$realFilePath || !file_exists($realFilePath)) {
                sendDocJson(['success' => false, 'error' => 'સર્વર સ્ટોરેજ પર દસ્તાવેજ ફાઇલ ઉપલબ્ધ નથી (File missing from storage)'], 404);
            }

            // Clear buffers and stream file safely
            if (ob_get_level()) {
                ob_end_clean();
            }

            $mime = $doc['mime_type'] ?: 'application/octet-stream';
            $origName = $doc['original_name'] ?: $doc['file_name'];
            $disposition = ($action === 'download') ? 'attachment' : 'inline';

            header("Content-Type: {$mime}");
            header("Content-Length: " . filesize($realFilePath));
            header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($origName) . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=1800');
            header('Pragma: private');

            readfile($realFilePath);
            exit;

        // ====================================================================
        // 6. REPLACE: Replace an existing document with a new file
        // ====================================================================
        case 'replace':
            $docId = (int)($_POST['id'] ?? $_GET['id'] ?? $bodyJson['id'] ?? 0);
            $draftSessionId = trim($_POST['draft_session_id'] ?? $_GET['draft_session_id'] ?? $bodyJson['draft_session_id'] ?? '');

            if ($docId <= 0) {
                sendDocJson(['success' => false, 'error' => 'અમાન્ય દસ્તાવેજ આઈડી (Invalid document ID)'], 400);
            }

            $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $docId]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$doc) {
                sendDocJson(['success' => false, 'error' => 'દસ્તાવેજ મળ્યો નથી (Document not found)'], 404);
            }

            $replaceFileItem = !empty($_FILES['file']) ? $_FILES['file'] : (!empty($_FILES['document']) ? $_FILES['document'] : null);
            if (!$replaceFileItem || $replaceFileItem['error'] !== UPLOAD_ERR_OK) {
                sendDocJson(['success' => false, 'error' => 'બદલવા માટે નવી ફાઇલ પસંદ કરો (Please upload replacement file)'], 400);
            }

            $validated = DocumentConfig::validateFile($replaceFileItem);
            $storageDir = DocumentConfig::getStorageDirectory();

            // Save new file
            $newFilename = 'DOC_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $validated['extension'];
            $newDest = $storageDir . DIRECTORY_SEPARATOR . $newFilename;

            if (!move_uploaded_file($replaceFileItem['tmp_name'], $newDest)) {
                if ((getenv('APP_ENV') === 'testing' || getenv('TESTING') === 'true') && (copy($replaceFileItem['tmp_name'], $newDest) || rename($replaceFileItem['tmp_name'], $newDest))) {
                    // Testing fallback
                } else {
                    throw new RuntimeException("નવી ફાઇલ સાચવવામાં નિષ્ફળ (Failed to save replaced file)");
                }
            }

            // Remove old file safely
            $oldPath = realpath($storageDir . DIRECTORY_SEPARATOR . $doc['file_name']);
            if ($oldPath && file_exists($oldPath)) {
                @unlink($oldPath);
            }

            $inspection = DocumentConfig::inspectDocumentContent($newDest, $validated['mime_type'], $validated['original_name']);

            // Update document record
            $stmtUpdate = $pdo->prepare("
                UPDATE documents SET
                    original_name = :orig,
                    file_name = :fname,
                    file_path = :fpath,
                    mime_type = :mime,
                    file_size = :fsize,
                    file_hash = :hash,
                    page_count = :pcount,
                    validation_status = 'uploaded',
                    ocr_extracted_text = :ocr_txt,
                    ocr_suggested_category = :ocr_cat,
                    updated_at = datetime('now', 'localtime')
                WHERE id = :id
            ");

            $stmtUpdate->execute([
                ':orig' => $validated['original_name'],
                ':fname' => $newFilename,
                ':fpath' => 'storage/documents/' . $newFilename,
                ':mime' => $validated['mime_type'],
                ':fsize' => $validated['file_size'],
                ':hash' => $validated['file_hash'],
                ':pcount' => $validated['page_count'],
                ':ocr_txt' => $inspection['extracted_text'],
                ':ocr_cat' => $inspection['suggested_category'],
                ':id' => $docId
            ]);

            $token = generateDocToken($docId, $newFilename, $DOC_HMAC_SECRET);

            sendDocJson([
                'success' => true,
                'message' => 'દસ્તાવેજ સફળતાપૂર્વક બદલાઈ ગયો છે (Document replaced successfully)',
                'document' => [
                    'id' => $docId,
                    'original_name' => $validated['original_name'],
                    'file_name' => $newFilename,
                    'file_size' => $validated['file_size'],
                    'file_size_formatted' => round($validated['file_size'] / 1024, 1) . ' KB',
                    'mime_type' => $validated['mime_type'],
                    'page_count' => $validated['page_count'],
                    'validation_status' => 'uploaded',
                    'preview_url' => "/backend/api/documents.php?action=preview&id={$docId}&token={$token}",
                    'download_url' => "/backend/api/documents.php?action=download&id={$docId}&token={$token}"
                ]
            ]);
            break;

        // ====================================================================
        // 7. DELETE: Delete a document before final submission
        // ====================================================================
        case 'delete':
            $docId = (int)($_POST['id'] ?? $bodyJson['id'] ?? $_GET['id'] ?? 0);
            $draftSessionId = trim((string)($_POST['draft_session_id'] ?? $bodyJson['draft_session_id'] ?? $_GET['draft_session_id'] ?? ''));

            if ($docId <= 0) {
                sendDocJson(['success' => false, 'error' => 'અમાન્ય દસ્તાવેજ આઈડી (Invalid document ID)'], 400);
            }

            $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $docId]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$doc) {
                sendDocJson(['success' => false, 'error' => 'દસ્તાવેજ મળ્યો નથી (Document not found)'], 404);
            }

            // Can only delete if not yet bound to a finalized submitted application, or authorized
            if (!empty($doc['application_id']) && empty($_SESSION['user_id'])) {
                sendDocJson(['success' => false, 'error' => 'સબમિટ થયેલ અરજીનો દસ્તાવેજ કાઢી શકાતો નથી (Cannot delete submitted document)'], 403);
            }

            $storageDir = DocumentConfig::getStorageDirectory();
            $filePath = realpath($storageDir . DIRECTORY_SEPARATOR . $doc['file_name']);
            if ($filePath && file_exists($filePath)) {
                @unlink($filePath);
            }

            $pdo->prepare("DELETE FROM documents WHERE id = :id")->execute([':id' => $docId]);

            sendDocJson([
                'success' => true,
                'message' => 'દસ્તાવેજ સફળતાપૂર્વક હટાવી દેવામાં આવ્યો છે (Document deleted successfully)',
                'deleted_id' => $docId
            ]);
            break;

        // ====================================================================
        // 8. UPDATE-CATEGORY: Change document category
        // ====================================================================
        case 'update-category':
            $docId = (int)($_POST['id'] ?? $bodyJson['id'] ?? 0);
            $newCategory = trim((string)($_POST['category'] ?? $bodyJson['category'] ?? ''));

            $categoriesCatalog = DocumentConfig::getCategories();
            if (!isset($categoriesCatalog[$newCategory])) {
                sendDocJson(['success' => false, 'error' => 'અમાન્ય દસ્તાવેજ શ્રેણી (Invalid category)'], 400);
            }

            $catMeta = $categoriesCatalog[$newCategory];
            $stmt = $pdo->prepare("
                UPDATE documents SET
                    category = :cat,
                    category_name_gu = :c_gu,
                    category_name_en = :c_en,
                    category_name_hi = :c_hi,
                    updated_at = datetime('now', 'localtime')
                WHERE id = :id
            ");
            $stmt->execute([
                ':cat' => $newCategory,
                ':c_gu' => $catMeta['name_gu'],
                ':c_en' => $catMeta['name_en'],
                ':c_hi' => $catMeta['name_hi'],
                ':id' => $docId
            ]);

            sendDocJson([
                'success' => true,
                'message' => 'શ્રેણી સફળતાપૂર્વક બદલાઈ ગઈ છે (Category updated successfully)',
                'category' => $newCategory,
                'category_name_gu' => $catMeta['name_gu'],
                'category_name_en' => $catMeta['name_en'],
                'category_name_hi' => $catMeta['name_hi']
            ]);
            break;

        // ====================================================================
        // 9. VALIDATE-CHECKLIST: Check service checklist requirements
        // ====================================================================
        case 'validate-checklist':
            $serviceId = (int)($_GET['service_id'] ?? $_POST['service_id'] ?? $bodyJson['service_id'] ?? 0);
            $draftSessionId = trim((string)($_GET['draft_session_id'] ?? $_POST['draft_session_id'] ?? $bodyJson['draft_session_id'] ?? ''));

            if ($serviceId <= 0) {
                sendDocJson(['success' => false, 'error' => 'માન્ય સેવા આઈડી આપો (Service ID required)'], 400);
            }

            $stmtSrv = $pdo->prepare("SELECT * FROM services WHERE id = :id AND is_active = 1");
            $stmtSrv->execute([':id' => $serviceId]);
            $service = $stmtSrv->fetch(PDO::FETCH_ASSOC);

            if (!$service) {
                sendDocJson(['success' => false, 'error' => 'સેવા ઉપલબ્ધ નથી (Service not found)'], 404);
            }

            $requiredDocsList = json_decode($service['required_docs_json'] ?? '[]', true) ?: [];

            // Get uploaded documents for this draft session
            $stmtUploaded = $pdo->prepare("SELECT id, category, original_name, validation_status FROM documents WHERE draft_session_id = :sid");
            $stmtUploaded->execute([':sid' => $draftSessionId]);
            $uploadedDocs = $stmtUploaded->fetchAll(PDO::FETCH_ASSOC);

            $uploadedCategories = array_column($uploadedDocs, 'category');

            // Service Checklist Mapping rules
            $serviceCode = $service['code'];
            $checklistRules = [];

            // Map configured requirements
            foreach ($requiredDocsList as $idx => $reqItem) {
                $isMandatory = !empty($reqItem['mandatory']);
                $nameGu = $reqItem['name_gu'] ?? "દસ્તાવેજ #" . ($idx + 1);
                $nameEn = $reqItem['name_en'] ?? "Document #" . ($idx + 1);

                // Determine category code
                $catCode = 'identity_proof';
                $upper = strtoupper($nameEn . ' ' . $nameGu);
                if (strpos($upper, 'POI') !== false || strpos($upper, 'IDENTITY') !== false) {
                    $catCode = 'identity_proof';
                } elseif (strpos($upper, 'POA') !== false || strpos($upper, 'ADDRESS') !== false || strpos($upper, 'સરનામા') !== false) {
                    $catCode = 'address_proof';
                } elseif (strpos($upper, 'INCOME') !== false || strpos($upper, 'આવક') !== false) {
                    $catCode = 'income_cert';
                } elseif (strpos($upper, 'CASTE') !== false || strpos($upper, 'જાતિ') !== false) {
                    $catCode = 'caste_cert';
                } elseif (strpos($upper, 'DOB') !== false || strpos($upper, 'BIRTH') !== false || strpos($upper, 'જન્મ') !== false) {
                    $catCode = 'birth_cert';
                } elseif (strpos($upper, 'LC') !== false || strpos($upper, 'LEAVING') !== false || strpos($upper, 'શાળા') !== false) {
                    $catCode = 'school_lc';
                } elseif (strpos($upper, 'PHOTO') !== false || strpos($upper, 'ફોટો') !== false) {
                    $catCode = 'photo';
                }

                $isFulfilled = in_array($catCode, $uploadedCategories, true);

                $checklistRules[] = [
                    'category_code' => $catCode,
                    'name_gu' => $nameGu,
                    'name_en' => $nameEn,
                    'is_mandatory' => $isMandatory,
                    'is_fulfilled' => $isFulfilled,
                    'options' => $reqItem['options'] ?? []
                ];
            }

            // Always allow other supporting documents
            $checklistRules[] = [
                'category_code' => 'other',
                'name_gu' => 'અન્ય સહાયક દસ્તાવેજ (વૈકલ્પિક)',
                'name_en' => 'Other Supporting Document (Optional)',
                'is_mandatory' => false,
                'is_fulfilled' => in_array('other', $uploadedCategories, true),
                'options' => ['કોઈપણ અન્ય સરકારી પુરાવો / સોગંદનામું']
            ];

            $mandatoryItems = array_filter($checklistRules, fn($r) => $r['is_mandatory']);
            $totalMandatory = count($mandatoryItems);
            $fulfilledMandatory = count(array_filter($mandatoryItems, fn($r) => $r['is_fulfilled']));

            // Citizen can proceed if all mandatory categories are satisfied AND at least 1 document is uploaded
            $isReady = ($fulfilledMandatory >= $totalMandatory) && (count($uploadedDocs) > 0);

            sendDocJson([
                'success' => true,
                'service_id' => $serviceId,
                'service_code' => $serviceCode,
                'is_ready' => $isReady,
                'is_ready_for_submission' => $isReady,
                'total_mandatory' => $totalMandatory,
                'fulfilled_mandatory' => $fulfilledMandatory,
                'total_uploaded' => count($uploadedDocs),
                'uploaded_count' => count($uploadedDocs),
                'checklist' => $checklistRules
            ]);
            break;

        default:
            sendDocJson(['success' => false, 'error' => "અજ્ઞાત ક્રિયા (Unknown action: '{$action}')"], 400);
            break;
    }
} catch (Throwable $e) {
    sendDocJson([
        'success' => false,
        'error' => $e->getMessage()
    ], 500);
}
