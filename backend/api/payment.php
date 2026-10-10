<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Payment Controller & API Endpoint Layer
 * Actions: calculate-fee | create-order | verify-payment | status | receipt | webhook
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/payment_provider.php';

loadEnv();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$pdo = Database::getConnection();
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// Support CORS / OPTIONS preflight
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['success' => true]);
    exit;
}

function sendPaymentJson(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Read raw body if JSON was posted
$rawInput = file_get_contents('php://input');
$bodyJson = json_decode($rawInput, true) ?: [];
if (empty($action) && !empty($bodyJson['action'])) {
    $action = $bodyJson['action'];
}

try {
    switch ($action) {
        // ====================================================================
        // 1. CALCULATE FEE (Server-Authoritative Price Calculation)
        // ====================================================================
        case 'calculate-fee':
            $serviceId = (int)($_GET['service_id'] ?? $_POST['service_id'] ?? $bodyJson['service_id'] ?? 0);
            $docScan = filter_var($_GET['doc_scan'] ?? $_POST['doc_scan'] ?? $bodyJson['doc_scan'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $physicalPrint = filter_var($_GET['physical_print'] ?? $_POST['physical_print'] ?? $bodyJson['physical_print'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $scannedPages = (int)($_GET['scanned_pages'] ?? $_POST['scanned_pages'] ?? $bodyJson['scanned_pages'] ?? 0);
            $reqOrderRef = trim((string)($_GET['order_ref'] ?? $_POST['order_ref'] ?? $bodyJson['order_ref'] ?? ''));

            if ($serviceId <= 0) {
                sendPaymentJson(['success' => false, 'error' => 'કૃપા કરીને સેવા પસંદ કરો (Please provide valid service ID)'], 400);
            }

            $feeData = PaymentGateway::calculateFee($pdo, $serviceId, $docScan, $physicalPrint, $scannedPages);

            // Fetch authenticated applicant name if logged in
            $authenticatedApplicantName = '';
            $isLoggedIn = !empty($_SESSION['user_id']);
            if ($isLoggedIn) {
                $stmtUser = $pdo->prepare("SELECT full_name FROM users WHERE id = :uid LIMIT 1");
                $stmtUser->execute([':uid' => (int)$_SESSION['user_id']]);
                $authenticatedApplicantName = (string)($stmtUser->fetchColumn() ?: ($_SESSION['full_name'] ?? ''));
            }

            // Concurrency-safe Order Reference Management (Format: SSK-YYYYMMDD-000123)
            $orderRef = null;
            if (!empty($reqOrderRef) && preg_match('/^SSK-\d{8}-\d{6}$/', $reqOrderRef)) {
                // Verify if this order_ref was already completed/paid in database
                $stmtCheckRef = $pdo->prepare("SELECT id, status FROM payments WHERE order_ref = :oref LIMIT 1");
                $stmtCheckRef->execute([':oref' => $reqOrderRef]);
                $existingPay = $stmtCheckRef->fetch(PDO::FETCH_ASSOC);

                if ($existingPay && in_array($existingPay['status'], ['paid', 'free_waived'], true)) {
                    // Previous order finalized; generate genuinely new order reference
                    $orderRef = PaymentGateway::generateOrderRef($pdo);
                } else {
                    // Reuse the existing active uncompleted order reference
                    $orderRef = $reqOrderRef;
                }
            } elseif (!empty($_SESSION['kiosk_active_order_ref'][$serviceId])) {
                $sessRef = $_SESSION['kiosk_active_order_ref'][$serviceId];
                $stmtCheckSess = $pdo->prepare("SELECT id, status FROM payments WHERE order_ref = :oref LIMIT 1");
                $stmtCheckSess->execute([':oref' => $sessRef]);
                $sessPay = $stmtCheckSess->fetch(PDO::FETCH_ASSOC);

                if (!$sessPay || !in_array($sessPay['status'], ['paid', 'free_waived'], true)) {
                    $orderRef = $sessRef;
                } else {
                    $orderRef = PaymentGateway::generateOrderRef($pdo);
                }
            } else {
                $orderRef = PaymentGateway::generateOrderRef($pdo);
            }

            if (!isset($_SESSION['kiosk_active_order_ref'])) {
                $_SESSION['kiosk_active_order_ref'] = [];
            }
            $_SESSION['kiosk_active_order_ref'][$serviceId] = $orderRef;

            $feeData['order_ref'] = $orderRef;
            $feeData['applicant_name'] = $authenticatedApplicantName;
            $feeData['is_logged_in'] = $isLoggedIn;

            sendPaymentJson([
                'success' => true,
                'data' => $feeData
            ]);
            break;

        // ====================================================================
        // 2. CREATE ORDER (Initiate Gateway Transaction)
        // ====================================================================
        case 'create-order':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendPaymentJson(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે (POST method required)'], 405);
            }

            $serviceId = (int)($_POST['service_id'] ?? $bodyJson['service_id'] ?? 0);
            $docScan = filter_var($_POST['doc_scan'] ?? $bodyJson['doc_scan'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $physicalPrint = filter_var($_POST['physical_print'] ?? $bodyJson['physical_print'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $scannedPages = (int)($_POST['scanned_pages'] ?? $bodyJson['scanned_pages'] ?? 0);
            $citizenName = sanitizeInput((string)($_POST['citizen_name'] ?? $bodyJson['citizen_name'] ?? ''));
            $mobile = sanitizeInput((string)($_POST['mobile'] ?? $bodyJson['mobile'] ?? ''));
            $idempotencyKey = sanitizeInput((string)($_POST['idempotency_key'] ?? $bodyJson['idempotency_key'] ?? ''));
            $orderRef = trim((string)($_POST['order_ref'] ?? $bodyJson['order_ref'] ?? ''));

            if ($serviceId <= 0) {
                sendPaymentJson(['success' => false, 'error' => 'સેવા પસંદ કરવી ફરજિયાત છે (Service ID is required)'], 400);
            }

            // Ensure valid server order reference (SSK-YYYYMMDD-000123)
            if (empty($orderRef) || !preg_match('/^SSK-\d{8}-\d{6}$/', $orderRef)) {
                $orderRef = $_SESSION['kiosk_active_order_ref'][$serviceId] ?? PaymentGateway::generateOrderRef($pdo);
            }

            // Check if order reference or idempotency key already exists in payments ledger
            $stmtExisting = $pdo->prepare("
                SELECT * FROM payments 
                WHERE (order_ref = :oref OR (idempotency_key IS NOT NULL AND idempotency_key = :key)) 
                  AND status IN ('pending', 'paid', 'free_waived') 
                ORDER BY id DESC LIMIT 1
            ");
            $stmtExisting->execute([
                ':oref' => $orderRef,
                ':key' => $idempotencyKey ?: $orderRef
            ]);
            $existingPayment = $stmtExisting->fetch(PDO::FETCH_ASSOC);

            if ($existingPayment) {
                $breakdown = json_decode($existingPayment['itemized_breakdown_json'] ?? '[]', true);
                sendPaymentJson([
                    'success' => true,
                    'message' => 'હાલનો ઓર્ડર પુનઃપ્રાપ્ત થયો (Retrieved existing order)',
                    'order' => [
                        'order_id' => $existingPayment['order_id'],
                        'order_ref' => $existingPayment['order_ref'] ?: $orderRef,
                        'receipt_no' => $existingPayment['receipt_no'],
                        'amount_paise' => (int)$existingPayment['amount_paise'],
                        'amount_inr' => ((int)$existingPayment['amount_paise']) / 100,
                        'currency' => $existingPayment['currency'],
                        'key_id' => env('RAZORPAY_KEY_ID', 'rzp_test_SmartSeva2026'),
                        'status' => $existingPayment['status'],
                        'is_free' => ($existingPayment['status'] === 'free_waived')
                    ],
                    'fee_data' => $breakdown
                ]);
            }

            // Calculate fees strictly on the server
            $feeData = PaymentGateway::calculateFee($pdo, $serviceId, $docScan, $physicalPrint, $scannedPages);
            $feeData['order_ref'] = $orderRef;

            // Generate unique official Receipt Reference: RCP-2026-XXXXXX
            $receiptNumber = 'RCP-2026-' . str_pad((string)mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);

            // Create gateway order with server-generated order reference
            $orderResult = PaymentGateway::createOrder($feeData, $receiptNumber, [
                'name' => $citizenName,
                'mobile' => $mobile
            ], $orderRef);

            $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $initialStatus = $orderResult['is_free'] ? 'free_waived' : 'pending';
            $paidAt = $orderResult['is_free'] ? date('Y-m-d H:i:s') : null;

            // Store in payments ledger
            $stmtInsert = $pdo->prepare("
                INSERT INTO payments (
                    service_id, user_id, gateway, order_id, order_ref, amount_paise, currency, status,
                    itemized_breakdown_json, receipt_no, idempotency_key, ip_address, paid_at
                ) VALUES (
                    :sid, :uid, 'razorpay', :oid, :oref, :amt, :curr, :status,
                    :items, :rcp, :idem, :ip, :paid_at
                )
            ");
            $stmtInsert->execute([
                ':sid' => $serviceId,
                ':uid' => $userId,
                ':oid' => $orderResult['order_id'],
                ':oref' => $orderRef,
                ':amt' => $orderResult['amount_paise'],
                ':curr' => $orderResult['currency'],
                ':status' => $initialStatus,
                ':items' => json_encode($feeData, JSON_UNESCAPED_UNICODE),
                ':rcp' => $receiptNumber,
                ':idem' => $idempotencyKey ?: $orderRef,
                ':ip' => $clientIp,
                ':paid_at' => $paidAt
            ]);
            $paymentInternalId = (int)$pdo->lastInsertId();

            sendPaymentJson([
                'success' => true,
                'payment_id' => $paymentInternalId,
                'order' => $orderResult,
                'fee_data' => $feeData
            ], 201);
            break;

        // ====================================================================
        // 3. VERIFY PAYMENT (Cryptographic Signature Verification)
        // ====================================================================
        case 'verify-payment':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendPaymentJson(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે'], 405);
            }

            $orderId = trim((string)($_POST['razorpay_order_id'] ?? $bodyJson['razorpay_order_id'] ?? $_POST['order_id'] ?? $bodyJson['order_id'] ?? ''));
            $paymentId = trim((string)($_POST['razorpay_payment_id'] ?? $bodyJson['razorpay_payment_id'] ?? $_POST['payment_id'] ?? $bodyJson['payment_id'] ?? ''));
            $signature = trim((string)($_POST['razorpay_signature'] ?? $bodyJson['razorpay_signature'] ?? $_POST['signature'] ?? $bodyJson['signature'] ?? ''));
            $paymentMethod = sanitizeInput((string)($_POST['payment_method'] ?? $bodyJson['payment_method'] ?? 'upi'));

            if (empty($orderId) || empty($paymentId)) {
                sendPaymentJson(['success' => false, 'error' => 'ઓર્ડર આઈડી અને પેમેન્ટ આઈડી જરૂરી છે (Order ID and Payment ID are required)'], 400);
            }

            // Lookup order in payments database
            $stmtOrder = $pdo->prepare("SELECT * FROM payments WHERE order_id = :oid LIMIT 1");
            $stmtOrder->execute([':oid' => $orderId]);
            $paymentRecord = $stmtOrder->fetch(PDO::FETCH_ASSOC);

            if (!$paymentRecord) {
                sendPaymentJson(['success' => false, 'error' => 'પેમેન્ટ ઓર્ડર મળ્યો નથી (Payment order not found)'], 404);
            }

            // Prevent duplicate verification
            if ($paymentRecord['status'] === 'paid') {
                sendPaymentJson([
                    'success' => true,
                    'message' => 'પેમેન્ટ પહેલેથી જ ચકાસાઈ ગયેલ છે (Payment already verified)',
                    'payment' => $paymentRecord
                ]);
            }

            // Verify genuine cryptographic signature
            $isValidSignature = PaymentGateway::verifySignature($orderId, $paymentId, $signature);

            if (!$isValidSignature) {
                // Log failed attempt
                $pdo->prepare("UPDATE payments SET status = 'failed', updated_at = datetime('now', 'localtime') WHERE id = :id")
                    ->execute([':id' => $paymentRecord['id']]);

                sendPaymentJson([
                    'success' => false,
                    'error_code' => 'INVALID_PAYMENT_SIGNATURE',
                    'error' => 'પેમેન્ટ સહી અમાન્ય છે. ચુકવણી ચકાસવામાં નિષ્ફળતા. (Invalid payment signature. Verification failed.)'
                ], 400);
            }

            // Mark as authoritatively paid
            $stmtSuccess = $pdo->prepare("
                UPDATE payments 
                SET status = 'paid', 
                    payment_id = :pid, 
                    signature = :sig, 
                    payment_method = :pm, 
                    paid_at = datetime('now', 'localtime'),
                    updated_at = datetime('now', 'localtime')
                WHERE id = :id
            ");
            $stmtSuccess->execute([
                ':pid' => $paymentId,
                ':sig' => $signature,
                ':pm' => $paymentMethod,
                ':id' => $paymentRecord['id']
            ]);

            // Re-fetch updated record
            $stmtUpdated = $pdo->prepare("SELECT * FROM payments WHERE id = :id");
            $stmtUpdated->execute([':id' => $paymentRecord['id']]);
            $updatedRecord = $stmtUpdated->fetch(PDO::FETCH_ASSOC);

            sendPaymentJson([
                'success' => true,
                'message' => 'ચુકવણી સફળતાપૂર્વક ચકાસાઈ ગઈ છે! (Payment successfully verified)',
                'payment' => $updatedRecord
            ]);
            break;

        // ====================================================================
        // 4. PAYMENT STATUS
        // ====================================================================
        case 'status':
            $queryParam = trim((string)($_GET['query'] ?? $_GET['order_id'] ?? $_GET['order_ref'] ?? $_GET['receipt_no'] ?? $_GET['urn'] ?? ''));
            if (empty($queryParam)) {
                sendPaymentJson(['success' => false, 'error' => 'ચકાસણી માટે ઓર્ડર આઈડી, ઓર્ડર સંદર્ભ અથવા રસીદ નંબર દાખલ કરો'], 400);
            }

            $stmtStatus = $pdo->prepare("
                SELECT p.*, s.title_gu as service_title_gu, s.title_en as service_title_en 
                FROM payments p
                LEFT JOIN services s ON p.service_id = s.id
                WHERE p.order_id = :q OR p.order_ref = :q OR p.receipt_no = :q OR p.payment_id = :q OR p.urn = :q
                ORDER BY p.id DESC LIMIT 1
            ");
            $stmtStatus->execute([':q' => $queryParam]);
            $statusRecord = $stmtStatus->fetch(PDO::FETCH_ASSOC);

            if (!$statusRecord) {
                sendPaymentJson(['success' => false, 'error' => 'પેમેન્ટ રેકોર્ડ મળ્યો નથી (Payment record not found)'], 404);
            }

            // Authorization / Privacy Protection
            if (!empty($statusRecord['user_id']) && !empty($_SESSION['user_id'])) {
                $currentUserId = (int)$_SESSION['user_id'];
                $paymentUserId = (int)$statusRecord['user_id'];
                $userRole = (string)($_SESSION['role'] ?? 'citizen');

                if ($userRole === 'citizen' && $currentUserId !== $paymentUserId) {
                    sendPaymentJson([
                        'success' => false,
                        'error' => 'અનધિકૃત ઍક્સેસ. તમે અન્ય નાગરિકની વિગતો જોઈ શકતા નથી. (Unauthorized access)'
                    ], 403);
                }
            }

            $statusRecord['itemized_breakdown'] = json_decode($statusRecord['itemized_breakdown_json'] ?? '[]', true);
            unset($statusRecord['itemized_breakdown_json']);

            sendPaymentJson([
                'success' => true,
                'data' => $statusRecord
            ]);
            break;

        // ====================================================================
        // 5. OFFICIAL PAYMENT RECEIPT
        // ====================================================================
        case 'receipt':
            $ref = trim((string)($_GET['receipt_no'] ?? $_GET['order_id'] ?? $_GET['order_ref'] ?? $_GET['payment_id'] ?? $_GET['urn'] ?? ''));
            if (empty($ref)) {
                sendPaymentJson(['success' => false, 'error' => 'રસીદ નંબર આપવો જરૂરી છે (Receipt reference is required)'], 400);
            }

            $stmtRcp = $pdo->prepare("
                SELECT p.*, 
                       s.title_gu as service_title_gu, s.title_en as service_title_en, s.code as service_code,
                       a.citizen_name_gu, a.citizen_name_en, a.token_no, a.taluka_office, a.created_at as application_date
                FROM payments p
                LEFT JOIN services s ON p.service_id = s.id
                LEFT JOIN applications a ON p.application_id = a.id OR (p.urn IS NOT NULL AND p.urn = a.urn)
                WHERE p.receipt_no = :r OR p.order_id = :r OR p.order_ref = :r OR p.payment_id = :r OR p.urn = :r
                LIMIT 1
            ");
            $stmtRcp->execute([':r' => $ref]);
            $rcpData = $stmtRcp->fetch(PDO::FETCH_ASSOC);

            if (!$rcpData) {
                sendPaymentJson(['success' => false, 'error' => 'રસીદ મળી નથી (Receipt not found)'], 404);
            }

            // Authorization / Privacy Protection: citizens cannot access another user's receipts
            if (!empty($rcpData['user_id']) && !empty($_SESSION['user_id'])) {
                $currentUserId = (int)$_SESSION['user_id'];
                $paymentUserId = (int)$rcpData['user_id'];
                $userRole = (string)($_SESSION['role'] ?? 'citizen');

                if ($userRole === 'citizen' && $currentUserId !== $paymentUserId) {
                    sendPaymentJson([
                        'success' => false,
                        'error' => 'અનધિકૃત ઍક્સેસ. તમે અન્ય નાગરિકની અરજી અથવા ચુકવણી વિગતો જોઈ શકતા નથી. (Unauthorized: Access denied to other citizen\'s payment record)'
                    ], 403);
                }
            }

            // Only issue official paid receipt if status is 'paid' or 'free_waived'
            if (!in_array($rcpData['status'], ['paid', 'free_waived'], true)) {
                sendPaymentJson([
                    'success' => false,
                    'error' => 'આ વ્યવહાર હજુ પેન્ડિંગ અથવા અપૂર્ણ છે. રસીદ માત્ર સફળ વ્યવહારો માટે જ ઉપલબ્ધ છે. (Receipt available only for successful payments)',
                    'status' => $rcpData['status']
                ], 403);
            }

            $breakdown = json_decode($rcpData['itemized_breakdown_json'] ?? '[]', true);

            $itemsList = $breakdown['items'] ?? $breakdown['line_items'] ?? [];
            $citizenName = $rcpData['citizen_name_gu'] ?: ($rcpData['citizen_name_en'] ?: 'નાગરિક');
            $serviceTitle = $rcpData['service_title_gu'] ?: ($rcpData['service_title_en'] ?: 'સરકારી સેવા');

            sendPaymentJson([
                'success' => true,
                'receipt' => [
                    'portal_title' => 'સ્માર્ટ સેવા કેન્દ્ર - તાલુકા સેવા સદન (ગુજરાત સરકાર)',
                    'portal_title_en' => 'Smart Seva Kiosk - Taluka Seva Sadan (Govt of Gujarat)',
                    'receipt_no' => $rcpData['receipt_no'],
                    'order_ref' => $rcpData['order_ref'] ?: $rcpData['order_id'],
                    'order_id' => $rcpData['order_id'],
                    'payment_id' => $rcpData['payment_id'] ?: 'N/A (Free Service)',
                    'urn' => $rcpData['urn'] ?: 'URN-PENDING',
                    'token_no' => $rcpData['token_no'] ?: 'T-000',
                    'service_name_gu' => $rcpData['service_title_gu'],
                    'service_name_en' => $rcpData['service_title_en'],
                    'service_title' => $serviceTitle,
                    'service_title_gu' => $rcpData['service_title_gu'],
                    'service_title_en' => $rcpData['service_title_en'],
                    'service_code' => $rcpData['service_code'],
                    'citizen_name' => $citizenName,
                    'citizen_name_gu' => $rcpData['citizen_name_gu'] ?: 'નાગરિક',
                    'citizen_name_en' => $rcpData['citizen_name_en'] ?: 'Citizen',
                    'office' => $rcpData['taluka_office'] ?: 'તાલુકા સેવા સદન - સાણંદ (અમદાવાદ)',
                    'amount_inr' => ((int)$rcpData['amount_paise']) / 100,
                    'currency' => $rcpData['currency'],
                    'status' => $rcpData['status'],
                    'status_label' => ($rcpData['status'] === 'free_waived') ? 'નિ:શુલ્ક (Waived)' : 'ચુકવાયેલ (Paid ✓)',
                    'payment_method' => strtoupper($rcpData['payment_method'] ?: 'UPI / QR'),
                    'paid_at' => $rcpData['paid_at'] ?: $rcpData['created_at'],
                    'payment_date' => $rcpData['paid_at'] ?: $rcpData['created_at'],
                    'itemized_breakdown' => $itemsList,
                    'breakdown' => [
                        'items' => $itemsList,
                        'total_amount_inr' => ((int)$rcpData['amount_paise']) / 100
                    ],
                    'helpline' => '1800-233-5500',
                    'website' => 'digitalgujarat.gov.in'
                ]
            ]);
            break;

        // ====================================================================
        // 6. RAZORPAY WEBHOOK (Idempotent Server-to-Server Verification)
        // ====================================================================
        case 'webhook':
            $webhookSignature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';
            $webhookSecret = env('RAZORPAY_WEBHOOK_SECRET', env('RAZORPAY_KEY_SECRET', 'SmartSevaSecretKey2026Secure'));

            if (!empty($webhookSignature)) {
                $computedSig = hash_hmac('sha256', $rawInput, $webhookSecret);
                if (!hash_equals($computedSig, $webhookSignature)) {
                    sendPaymentJson(['success' => false, 'error' => 'Invalid webhook signature'], 400);
                }
            }

            $eventData = json_decode($rawInput, true);
            $event = $eventData['event'] ?? '';

            if (in_array($event, ['payment.captured', 'order.paid'], true)) {
                $payloadPayment = $eventData['payload']['payment']['entity'] ?? [];
                $payOrderId = $payloadPayment['order_id'] ?? '';
                $payId = $payloadPayment['id'] ?? '';
                $payMethod = $payloadPayment['method'] ?? 'online';

                if (!empty($payOrderId)) {
                    $pdo->prepare("
                        UPDATE payments 
                        SET status = 'paid', payment_id = :pid, payment_method = :pm, paid_at = datetime('now', 'localtime')
                        WHERE order_id = :oid AND status != 'paid'
                    ")->execute([':pid' => $payId, ':pm' => $payMethod, ':oid' => $payOrderId]);
                }
            }

            sendPaymentJson(['success' => true, 'event' => $event]);
            break;

        default:
            sendPaymentJson([
                'success' => false,
                'error' => "અમાન્ય એક્શન (Invalid payment action: '{$action}')",
                'supported_actions' => ['calculate-fee', 'create-order', 'verify-payment', 'status', 'receipt', 'webhook']
            ], 400);
    }
} catch (Throwable $e) {
    sendPaymentJson([
        'success' => false,
        'error' => 'આંતરિક સર્વર ક્ષતિ: ' . $e->getMessage()
    ], 500);
}
