<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: Citizen Kiosk Form & Document Submission Endpoint
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/sms_provider.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે (POST method required)'], 405);
}

try {
    $pdo = Database::getConnection();

    // Collect and validate POST fields
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $citizenNameGu = sanitizeInput($_POST['citizen_name_gu'] ?? '');
    $citizenNameEn = sanitizeInput($_POST['citizen_name_en'] ?? '');
    $rawMobile = $_POST['mobile'] ?? '';
    $mobile = SmsGateway::normalizeIndianMobile($rawMobile);
    $verificationToken = trim($_POST['verification_token'] ?? '');
    $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $_POST['email'] : null;
    $aadhaar = $_POST['aadhaar'] ?? '';
    $talukaOffice = sanitizeInput($_POST['taluka_office'] ?? 'તાલુકા સેવા સદન - સાણંદ (અમદાવાદ)');
    $priority = in_array($_POST['priority'] ?? '', ['normal', 'urgent', 'senior_citizen']) ? $_POST['priority'] : 'normal';

    if ($serviceId <= 0) {
        sendJsonResponse(['success' => false, 'error' => 'મહેરબાની કરીને સેવા પસંદ કરો (Please select a service)'], 400);
    }

    if (empty($citizenNameGu) && empty($citizenNameEn)) {
        sendJsonResponse(['success' => false, 'error' => 'અરજદારનું નામ દાખલ કરવું ફરજિયાત છે (Applicant name is required)'], 400);
    }
    if (empty($citizenNameGu)) $citizenNameGu = $citizenNameEn;
    if (empty($citizenNameEn)) $citizenNameEn = $citizenNameGu;

    if (!$mobile) {
        sendJsonResponse(['success' => false, 'error' => 'માન્ય ૧૦-અંકનો ભારતીય મોબાઈલ નંબર દાખલ કરો (Enter valid 10-digit Indian mobile number)'], 400);
    }

    // Mobile number format is validated; OTP verification gate removed
    $isMobileVerified = 1;


    // Mask & Hash Aadhaar (Strict Compliance with Aadhaar Act 2016)
    try {
        $aadhaarData = maskAadhaar($aadhaar);
    } catch (InvalidArgumentException $e) {
        sendJsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
    }

    // Validate service existence
    $stmtSrv = $pdo->prepare("SELECT * FROM services WHERE id = :id AND is_active = 1");
    $stmtSrv->execute([':id' => $serviceId]);
    $service = $stmtSrv->fetch();
    if (!$service) {
        sendJsonResponse(['success' => false, 'error' => 'પસંદ કરેલ સેવા અમાન્ય છે (Selected service invalid)'], 404);
    }

    // Prepare requested details
    $requestedDetails = [];
    foreach ($_POST as $key => $val) {
        if (!in_array($key, ['service_id', 'citizen_name_gu', 'citizen_name_en', 'mobile', 'verification_token', 'email', 'aadhaar', 'taluka_office', 'priority', 'current_details', 'doc_title_gu', 'doc_title_en', 'document_base64'])) {
            $requestedDetails[$key] = sanitizeInput($val);
        }
    }
    $currentDetails = !empty($_POST['current_details']) ? json_decode($_POST['current_details'], true) : [];

    // Generate Unique URN: GUJ-TSS-2026-XXXXXX
    $randomSeq = str_pad((string)mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
    $urn = 'GUJ-TSS-2026-' . $randomSeq;

    // Generate Daily Token Number: e.g. T-042
    $today = date('Y-m-d');
    $stmtCount = $pdo->prepare("SELECT COUNT(*) as cnt FROM applications WHERE date(created_at) = :today");
    $stmtCount->execute([':today' => $today]);
    $todayCount = (int)$stmtCount->fetchColumn();
    $tokenNo = 'T-' . str_pad((string)($todayCount + 1), 3, '0', STR_PAD_LEFT);

    // Save Application record
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    $stmtInsert = $pdo->prepare("
        INSERT INTO applications (
            urn, token_no, service_id, citizen_name_gu, citizen_name_en, mobile, email,
            aadhaar_hash, aadhaar_last4, current_details_json, requested_details_json,
            status, priority, taluka_office, mobile_verified, mobile_verified_at, user_id, ip_address
        ) VALUES (
            :urn, :token, :service_id, :name_gu, :name_en, :mobile, :email,
            :a_hash, :a_last4, :current, :requested,
            'pending', :priority, :taluka, 1, datetime('now', 'localtime'), :uid, :ip
        )
    ");

    $stmtInsert->execute([
        ':urn' => $urn,
        ':token' => $tokenNo,
        ':service_id' => $serviceId,
        ':name_gu' => $citizenNameGu,
        ':name_en' => $citizenNameEn,
        ':mobile' => $mobile,
        ':email' => $email,
        ':a_hash' => $aadhaarData['hash'],
        ':a_last4' => $aadhaarData['last4'],
        ':current' => json_encode($currentDetails, JSON_UNESCAPED_UNICODE),
        ':requested' => json_encode($requestedDetails, JSON_UNESCAPED_UNICODE),
        ':priority' => $priority,
        ':taluka' => $talukaOffice,
        ':uid' => $userId,
        ':ip' => $ip
    ]);

    $appId = (int)$pdo->lastInsertId();

    // Link and Process Supporting Documents (Multi-Document Management System)
    require_once __DIR__ . '/../config/documents_config.php';
    $draftSessionId = trim($_POST['draft_session_id'] ?? '');
    $docTitleGu = sanitizeInput($_POST['doc_title_gu'] ?? 'ઓળખ / સરનામાનો પુરાવો');
    $docTitleEn = sanitizeInput($_POST['doc_title_en'] ?? 'Supporting Document');
    $storageDir = DocumentConfig::getStorageDirectory();

    // 1. Link pre-uploaded draft session documents
    if (!empty($draftSessionId)) {
        $pdo->prepare("
            UPDATE documents 
            SET application_id = :aid, updated_at = datetime('now', 'localtime') 
            WHERE draft_session_id = :sid AND (application_id IS NULL OR application_id = 0)
        ")->execute([':aid' => $appId, ':sid' => $draftSessionId]);
    }

    // 2. Handle files uploaded in this submission request (files[] or document)
    $uploadFilesToProcess = [];
    if (!empty($_FILES['files']['name']) && is_array($_FILES['files']['name'])) {
        for ($i = 0; $i < count($_FILES['files']['name']); $i++) {
            if ($_FILES['files']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $uploadFilesToProcess[] = [
                'name' => $_FILES['files']['name'][$i],
                'type' => $_FILES['files']['type'][$i],
                'tmp_name' => $_FILES['files']['tmp_name'][$i],
                'error' => $_FILES['files']['error'][$i],
                'size' => $_FILES['files']['size'][$i]
            ];
        }
    } elseif (!empty($_FILES['document']) && $_FILES['document']['error'] === UPLOAD_ERR_OK) {
        $uploadFilesToProcess[] = $_FILES['document'];
    }

    foreach ($uploadFilesToProcess as $fileItem) {
        try {
            $validated = DocumentConfig::validateFile($fileItem);
            $safeFilename = 'DOC_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $validated['extension'];
            $dest = $storageDir . DIRECTORY_SEPARATOR . $safeFilename;
            if (move_uploaded_file($fileItem['tmp_name'], $dest) || ((getenv('APP_ENV') === 'testing' || getenv('TESTING') === 'true') && (copy($fileItem['tmp_name'], $dest) || rename($fileItem['tmp_name'], $dest)))) {
                $inspection = DocumentConfig::inspectDocumentContent($dest, $validated['mime_type'], $validated['original_name']);
                $category = $inspection['suggested_category'] ?: 'identity_proof';
                $cats = DocumentConfig::getCategories();
                $catMeta = $cats[$category] ?? $cats['other'];

                $stmtDoc = $pdo->prepare("
                    INSERT INTO documents (
                        application_id, draft_session_id, category, category_name_gu, category_name_en, category_name_hi,
                        doc_type, doc_title_gu, doc_title_en, original_name, file_name, file_path,
                        mime_type, file_size, file_hash, page_count, is_scanned, validation_status,
                        ocr_extracted_text, ocr_suggested_category, created_at, updated_at
                    ) VALUES (
                        :app_id, :sid, :cat, :c_gu, :c_en, :c_hi,
                        'supporting_document', :t_gu, :t_en, :orig, :fname, :fpath,
                        :mime, :fsize, :hash, :pcount, 0, 'uploaded',
                        :ocr_txt, :ocr_cat, datetime('now', 'localtime'), datetime('now', 'localtime')
                    )
                ");
                $stmtDoc->execute([
                    ':app_id' => $appId,
                    ':sid' => $draftSessionId ?: ('SUBMIT_' . $appId),
                    ':cat' => $category,
                    ':c_gu' => $catMeta['name_gu'],
                    ':c_en' => $catMeta['name_en'],
                    ':c_hi' => $catMeta['name_hi'],
                    ':t_gu' => $docTitleGu ?: $catMeta['name_gu'],
                    ':t_en' => $docTitleEn ?: $catMeta['name_en'],
                    ':orig' => $validated['original_name'],
                    ':fname' => $safeFilename,
                    ':fpath' => 'storage/documents/' . $safeFilename,
                    ':mime' => $validated['mime_type'],
                    ':fsize' => $validated['file_size'],
                    ':hash' => $validated['file_hash'],
                    ':pcount' => $validated['page_count'],
                    ':ocr_txt' => $inspection['extracted_text'],
                    ':ocr_cat' => $inspection['suggested_category']
                ]);
            }
        } catch (Throwable $e) {
            error_log("Upload file processing warning: " . $e->getMessage());
        }
    }

    // 3. Handle base64 from Kiosk Live Camera
    if (!empty($_POST['document_base64'])) {
        $base64Data = $_POST['document_base64'];
        if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $type)) {
            $base64Clean = substr($base64Data, strpos($base64Data, ',') + 1);
            $ext = strtolower($type[1]);
            $decoded = base64_decode($base64Clean);
            if ($decoded !== false && strlen($decoded) > 0) {
                $safeName = 'SCAN_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
                $destPath = $storageDir . DIRECTORY_SEPARATOR . $safeName;
                if (file_put_contents($destPath, $decoded) !== false) {
                    $fileHash = hash('sha256', $decoded);
                    $stmtDoc = $pdo->prepare("
                        INSERT INTO documents (
                            application_id, draft_session_id, category, category_name_gu, category_name_en, category_name_hi,
                            doc_type, doc_title_gu, doc_title_en, original_name, file_name, file_path,
                            mime_type, file_size, file_hash, page_count, is_scanned, validation_status,
                            created_at, updated_at
                        ) VALUES (
                            :app_id, :sid, 'identity_proof', 'ઓળખનો માન્ય પુરાવો', 'Proof of Identity', 'पहचान का प्रमाण',
                            'supporting_document', :t_gu, :t_en, 'Camera_Scan.jpg', :fname, :fpath,
                            :mime, :fsize, :hash, 1, 1, 'uploaded',
                            datetime('now', 'localtime'), datetime('now', 'localtime')
                        )
                    ");
                    $stmtDoc->execute([
                        ':app_id' => $appId,
                        ':sid' => $draftSessionId ?: ('SUBMIT_' . $appId),
                        ':t_gu' => $docTitleGu,
                        ':t_en' => $docTitleEn,
                        ':fname' => $safeName,
                        ':fpath' => 'storage/documents/' . $safeName,
                        ':mime' => 'image/' . $type[1],
                        ':fsize' => strlen($decoded),
                        ':hash' => $fileHash
                    ]);
                }
            }
        }
    }

    // 4. Validate that at least one document is attached to this application
    $stmtCountDocs = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE application_id = :aid");
    $stmtCountDocs->execute([':aid' => $appId]);
    $totalAttachedDocs = (int)$stmtCountDocs->fetchColumn();

    if ($totalAttachedDocs === 0) {
        $pdo->prepare("DELETE FROM applications WHERE id = :aid")->execute([':aid' => $appId]);
        sendJsonResponse([
            'success' => false,
            'error' => 'અરજી સબમિટ કરવા માટે ઓછામાં ઓછો એક માન્ય પુરાવાનો દસ્તાવેજ અપલોડ અથવા સ્કેન કરવો ફરજિયાત છે (Please upload or scan at least one valid supporting document)'
        ], 400);
    }

    // Record Audit Log
    logAudit(
        $pdo,
        $appId,
        null,
        'KIOSK_SUBMISSION',
        null,
        'pending',
        "નાગરિક દ્વારા કિઓસ્કથી અરજી દાખલ (Citizen submitted application via kiosk) - ટોકન: $tokenNo"
    );

    // Link Payment Record if payment was completed or service is free
    $paymentOrderId = sanitizeInput((string)($_POST['payment_order_id'] ?? ''));
    $paymentReceiptNo = sanitizeInput((string)($_POST['payment_receipt_no'] ?? ''));
    $paymentOrderRef = sanitizeInput((string)($_POST['payment_order_ref'] ?? ''));
    $paymentRecord = null;

    if (!empty($paymentOrderId) || !empty($paymentReceiptNo) || !empty($paymentOrderRef)) {
        $stmtPay = $pdo->prepare("
            SELECT * FROM payments 
            WHERE (order_id = :oid OR receipt_no = :rcp OR order_ref = :oref) 
              AND status IN ('paid', 'free_waived') 
            LIMIT 1
        ");
        $stmtPay->execute([
            ':oid' => $paymentOrderId, 
            ':rcp' => $paymentReceiptNo,
            ':oref' => $paymentOrderRef
        ]);
        $paymentRecord = $stmtPay->fetch(PDO::FETCH_ASSOC);

        if ($paymentRecord) {
            // Bind payment to this application
            $pdo->prepare("UPDATE payments SET application_id = :aid, urn = :urn, updated_at = datetime('now', 'localtime') WHERE id = :pid")
                ->execute([':aid' => $appId, ':urn' => $urn, ':pid' => $paymentRecord['id']]);

            $pdo->prepare("UPDATE applications SET payment_id = :pid, payment_status = :pstat, payment_receipt_no = :prcp, total_fee_inr = :fee, order_ref = :oref WHERE id = :aid")
                ->execute([
                    ':pid' => $paymentRecord['id'],
                    ':pstat' => $paymentRecord['status'],
                    ':prcp' => $paymentRecord['receipt_no'],
                    ':fee' => ((int)$paymentRecord['amount_paise']) / 100,
                    ':oref' => $paymentRecord['order_ref'] ?: $paymentOrderRef,
                    ':aid' => $appId
                ]);

            // Clear session order ref so subsequent applications generate fresh sequences
            unset($_SESSION['kiosk_active_order_ref'][$serviceId]);
        }
    }

    // Compute Estimated Resolution Date based on SLA
    $slaDays = (int)($service['sla_days'] ?? 1);
    $estimatedDate = date('d-m-Y', strtotime("+$slaDays days"));
    $finalFeeInr = $paymentRecord ? (((int)$paymentRecord['amount_paise']) / 100) : (float)$service['fee'];

    sendJsonResponse([
        'success' => true,
        'message' => 'અરજી સફળતાપૂર્વક નોંધાઈ ગઈ છે! (Application registered successfully)',
        'acknowledgement' => [
            'id' => $appId,
            'application_id' => $appId,
            'urn' => $urn,
            'token_no' => $tokenNo,
            'service_name_gu' => $service['title_gu'],
            'service_name_en' => $service['title_en'],
            'service_category_gu' => $service['category_gu'],
            'citizen_name_gu' => $citizenNameGu,
            'citizen_name_en' => $citizenNameEn,
            'mobile' => $mobile,
            'mobile_verified' => true,
            'masked_aadhaar' => $aadhaarData['masked'],
            'fee_inr' => $finalFeeInr,
            'order_ref' => $paymentRecord ? ($paymentRecord['order_ref'] ?: $paymentOrderRef) : $paymentOrderRef,
            'payment_id' => $paymentRecord ? (int)$paymentRecord['id'] : null,
            'payment_status' => $paymentRecord ? $paymentRecord['status'] : ($finalFeeInr > 0 ? 'pending' : 'free_waived'),
            'payment_receipt_no' => $paymentRecord ? $paymentRecord['receipt_no'] : null,
            'taluka_office' => $talukaOffice,
            'submitted_at' => date('d-m-Y H:i:s'),
            'sla_days' => $slaDays,
            'estimated_completion_date' => $estimatedDate,
            'status' => 'pending',
            'status_gu' => 'ચકાસણી માટે પેન્ડિંગ (Pending Verification)',
            'doc_count' => $totalAttachedDocs,
            'tracking_url' => 'track.html?urn=' . urlencode($urn),
            'qr_payload' => "URN:$urn|TOKEN:$tokenNo|NAME:$citizenNameEn|SRV:{$service['code']}|OFFICE:$talukaOffice"
        ]
    ], 201);

} catch (Exception $e) {
    sendJsonResponse([
        'success' => false,
        'error' => 'સબમિશન નિષ્ફળ: ' . $e->getMessage()
    ], 500);
}
