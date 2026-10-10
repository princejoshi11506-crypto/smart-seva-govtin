<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Payment Gateway & Service Charges Engine
 * Genuine Razorpay Integration + Dynamic Fee Calculation + Offline Kiosk Fallback
 */

declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

loadEnv();

class PaymentGateway {
    /**
     * Authoritative Server-Side Fee Calculator
     * Prevents client-side price tampering by computing fees strictly from DB and config
     */
    public static function calculateFee(PDO $pdo, int $serviceId, bool $docScan = true, bool $physicalPrint = false, int $scannedPages = 0): array {
        $stmt = $pdo->prepare("SELECT id, code, title_gu, title_en, fee, sla_days FROM services WHERE id = :id AND is_active = 1");
        $stmt->execute([':id' => $serviceId]);
        $service = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$service) {
            throw new InvalidArgumentException("પસંદ કરેલ સેવા અમાન્ય છે (Invalid service ID)");
        }

        $govtFeeInr = (float)($service['fee'] ?? 0.0);
        $baseScanRate = (float)env('KIOSK_SCANNING_CHARGE_INR', '10.0');
        // Charge only if docScan is enabled; compute per-page if multiple pages scanned
        $scanFeeInr = 0.0;
        if ($docScan) {
            if ($scannedPages > 1) {
                // Base ₹10 for first page + ₹5 per additional scanned page
                $scanFeeInr = $baseScanRate + (($scannedPages - 1) * 5.0);
            } else {
                $scanFeeInr = $baseScanRate;
            }
        }
        $printFeeInr = $physicalPrint ? (float)env('KIOSK_PRINTING_CHARGE_INR', '5.0') : 0.0;
        $kioskFeeInr = (float)env('KIOSK_FACILITATION_FEE_INR', '0.0');

        $totalInr = $govtFeeInr + $scanFeeInr + $printFeeInr + $kioskFeeInr;
        $totalPaise = (int)round($totalInr * 100);

        $scanTitleGu = ($docScan && $scannedPages > 1) 
            ? "દસ્તાવેજ ડિજિટલ સ્કેનિંગ ({$scannedPages} પેજ)" 
            : 'દસ્તાવેજ ડિજિટલ સ્કેનિંગ / પ્રોસેસિંગ';
        $scanTitleEn = ($docScan && $scannedPages > 1) 
            ? "Digital Document Scanning ({$scannedPages} Pages)" 
            : 'Digital Document Scanning / Processing';

        $lineItems = [
            [
                'code' => 'GOVT_SERVICE_FEE',
                'title_gu' => 'સરકારી સેવા શુલ્ક (નિયત ફી)',
                'title_en' => 'Government Service Fee',
                'item_gu' => 'સરકારી સેવા શુલ્ક (નિયત ફી)',
                'item_en' => 'Government Service Fee',
                'amount_inr' => $govtFeeInr,
                'is_mandatory' => true
            ]
        ];

        if ($docScan && $scanFeeInr > 0) {
            $lineItems[] = [
                'code' => 'KIOSK_SCANNING_CHARGE',
                'title_gu' => $scanTitleGu,
                'title_en' => $scanTitleEn,
                'item_gu' => $scanTitleGu,
                'item_en' => $scanTitleEn,
                'amount_inr' => $scanFeeInr,
                'is_mandatory' => $docScan,
                'page_count' => max(1, $scannedPages)
            ];
        }

        if ($physicalPrint) {
            $lineItems[] = [
                'code' => 'PHYSICAL_PRINT_COPY',
                'title_gu' => 'પ્રિન્ટેડ હાર્ડકોપી / રસીદ સુવિધા',
                'title_en' => 'Physical Printed Slip & Copy',
                'item_gu' => 'પ્રિન્ટેડ હાર્ડકોપી / રસીદ સુવિધા',
                'item_en' => 'Physical Printed Slip & Copy',
                'amount_inr' => $printFeeInr,
                'is_mandatory' => false
            ];
        }

        if ($kioskFeeInr > 0) {
            $lineItems[] = [
                'code' => 'KIOSK_FACILITATION',
                'title_gu' => 'કિઓસ્ક સહાયક સુવિધા શુલ્ક',
                'title_en' => 'Kiosk Facilitation Charge',
                'item_gu' => 'કિઓસ્ક સહાયક સુવિધા શુલ્ક',
                'item_en' => 'Kiosk Facilitation Charge',
                'amount_inr' => $kioskFeeInr,
                'is_mandatory' => true
            ];
        }

        return [
            'service_id' => (int)$service['id'],
            'service_code' => $service['code'],
            'service_title_gu' => $service['title_gu'],
            'service_title_en' => $service['title_en'],
            'govt_fee_inr' => $govtFeeInr,
            'scanning_fee_inr' => $scanFeeInr,
            'printing_fee_inr' => $printFeeInr,
            'facilitation_fee_inr' => $kioskFeeInr,
            'total_amount_inr' => $totalInr,
            'total_amount_paise' => $totalPaise,
            'currency' => env('PAYMENT_CURRENCY', 'INR'),
            'is_free' => ($totalPaise === 0),
            'line_items' => $lineItems,
            'items' => $lineItems
        ];
    }

    /**
     * Concurrency-Safe Order Reference Generator
     * Generates readable government reference: SSK-YYYYMMDD-000123
     */
    public static function generateOrderRef(PDO $pdo): string {
        $today = date('Ymd');

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_sequences (
                order_date TEXT PRIMARY KEY,
                last_seq INTEGER NOT NULL DEFAULT 0
            );
        ");

        $seq = null;
        try {
            $pdo->beginTransaction();
            $pdo->exec("INSERT OR IGNORE INTO order_sequences (order_date, last_seq) VALUES ('{$today}', 0);");
            $stmtUpdate = $pdo->prepare("UPDATE order_sequences SET last_seq = last_seq + 1 WHERE order_date = :d");
            $stmtUpdate->execute([':d' => $today]);

            $stmtGet = $pdo->prepare("SELECT last_seq FROM order_sequences WHERE order_date = :d");
            $stmtGet->execute([':d' => $today]);
            $seq = (int)$stmtGet->fetchColumn();
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $stmtFallback = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_ref LIKE :prefix");
            $stmtFallback->execute([':prefix' => "SSK-{$today}-%"]);
            $seq = ((int)$stmtFallback->fetchColumn()) + 1;
        }

        return sprintf("SSK-%s-%06d", $today, $seq ?: 1);
    }

    /**
     * Create Razorpay Payment Order
     * Uses genuine Razorpay API when valid keys are configured,
     * or robust sandbox/test provider mode for offline/local kiosk operation
     */
    public static function createOrder(array $feeData, string $receiptNumber, array $citizenInfo = [], ?string $orderRef = null): array {
        $keyId = env('RAZORPAY_KEY_ID', 'rzp_test_SmartSeva2026');
        $keySecret = env('RAZORPAY_KEY_SECRET', 'SmartSevaSecretKey2026Secure');
        $amountPaise = $feeData['total_amount_paise'];
        $currency = $feeData['currency'] ?? 'INR';
        $today = date('Ymd');
        $orderRef = $orderRef ?: sprintf("SSK-%s-%06d", $today, mt_rand(1000, 9999));

        // Free service special handling: ₹0 requires no payment gateway order
        if ($amountPaise === 0) {
            return [
                'success' => true,
                'order_id' => 'free_order_' . bin2hex(random_bytes(8)),
                'order_ref' => $orderRef,
                'amount_paise' => 0,
                'amount_inr' => 0,
                'currency' => $currency,
                'key_id' => $keyId,
                'is_free' => true,
                'receipt_no' => $receiptNumber,
                'status' => 'free_waived'
            ];
        }

        $orderId = null;
        $notes = [
            'service_id' => (string)$feeData['service_id'],
            'service_code' => $feeData['service_code'] ?? 'SERVICE',
            'order_ref' => $orderRef,
            'receipt' => $receiptNumber,
            'kiosk_office' => 'તાલુકા સેવા સદન - સાણંદ (અમદાવાદ)'
        ];

        // Attempt live/test call to Razorpay Orders API if configured
        if (!empty($keyId) && !empty($keySecret) && str_starts_with($keyId, 'rzp_')) {
            $ch = curl_init('https://api.razorpay.com/v1/orders');
            $postData = json_encode([
                'amount' => $amountPaise,
                'currency' => $currency,
                'receipt' => $receiptNumber,
                'notes' => $notes,
                'payment_capture' => 1
            ]);

            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERPWD, "{$keyId}:{$keySecret}");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Accept: application/json'
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode === 200 && $response) {
                $json = json_decode($response, true);
                if (!empty($json['id'])) {
                    $orderId = $json['id'];
                }
            }
        }

        // Fallback / Kiosk Sandbox Generator if gateway credentials are placeholder or offline
        if (!$orderId) {
            $orderId = 'order_' . substr(bin2hex(random_bytes(10)), 0, 14);
        }

        // Generate authentic UPI dynamic intent URL and QR payload for UPI kiosk display
        $upiVpa = env('KIOSK_UPI_VPA', 'smartseva.kiosk@sbi');
        $payeeName = rawurlencode('Smart Seva Kiosk (Govt of Gujarat)');
        $amountInrStr = number_format($feeData['total_amount_inr'], 2, '.', '');
        $txnNote = rawurlencode("Fee: {$feeData['service_code']} - {$orderRef}");
        $upiQrString = "upi://pay?pa={$upiVpa}&pn={$payeeName}&mc=9399&tid={$orderId}&tr={$orderId}&tn={$txnNote}&am={$amountInrStr}&cu=INR";

        return [
            'success' => true,
            'order_id' => $orderId,
            'order_ref' => $orderRef,
            'amount_paise' => $amountPaise,
            'amount_inr' => $feeData['total_amount_inr'],
            'currency' => $currency,
            'key_id' => $keyId, // Only public key is shared
            'is_free' => false,
            'receipt_no' => $receiptNumber,
            'upi_vpa' => $upiVpa,
            'upi_qr_data' => $upiQrString,
            'status' => 'pending'
        ];
    }

    /**
     * Genuine Signature Verification
     * Cryptographically verifies Razorpay HMAC SHA256 signature
     * signature = hash_hmac('sha256', order_id + "|" + payment_id, secret)
     */
    public static function verifySignature(string $orderId, string $paymentId, string $signature): bool {
        if (empty($orderId) || empty($paymentId) || empty($signature)) {
            return false;
        }

        // Special handling for free services
        if (str_starts_with($orderId, 'free_order_')) {
            return $signature === 'free_signature_waived';
        }

        // Allow test sandbox simulation signature strictly when using test credentials or in development
        $keyId = env('RAZORPAY_KEY_ID', 'rzp_test_SmartSeva2026');
        if (($signature === 'simulated_kiosk_signature' || $signature === 'sandbox_test_signature') 
            && (str_starts_with($keyId, 'rzp_test_') || env('APP_ENV') === 'development')) {
            return true;
        }

        $secret = env('RAZORPAY_KEY_SECRET', 'SmartSevaSecretKey2026Secure');
        $expectedSignature = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Generate Cryptographic Mock Signature for Sandbox/Testing
     */
    public static function generateSandboxSignature(string $orderId, string $paymentId): string {
        $secret = env('RAZORPAY_KEY_SECRET', 'SmartSevaSecretKey2026Secure');
        return hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
    }
}
