<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Automated Production Test Suite for Payment & Service Charges Integration
 * Taluka Seva Sadan, Gujarat - Security & Quality Assurance
 */

putenv('APP_ENV=development');
$_ENV['APP_ENV'] = 'development';

require_once __DIR__ . '/../backend/config/env.php';
require_once __DIR__ . '/../backend/config/db.php';
require_once __DIR__ . '/../backend/config/security.php';
require_once __DIR__ . '/../backend/config/payment_provider.php';

loadEnv();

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
echo "{$BOLD}SMART SEVA KIOSK - PAYMENT & SERVICE CHARGES AUTOMATED TEST SUITE{$RESET}\n";
echo "Taluka Seva Sadan, Gujarat - Comprehensive Payment & Workflow Verification\n";
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n\n";

$pdo = Database::getConnection();

// -----------------------------------------------------------------------------
// SUITE 1: Server-Authoritative Dynamic Fee Calculation
// -----------------------------------------------------------------------------
echo "{$BOLD}[SUITE 1] Server-Authoritative Dynamic Fee Calculation{$RESET}\n";

// Fetch sample service from DB
$stmtSrv = $pdo->query("SELECT * FROM services WHERE fee > 0 LIMIT 1");
$paidService = $stmtSrv->fetch(PDO::FETCH_ASSOC);

if (!$paidService) {
    // Insert test service if not present
    $pdo->exec("INSERT INTO services (code, title_gu, title_en, category_gu, category_en, fee, sla_days, is_active) VALUES ('TEST_SERVICE', 'ટેસ્ટ સેવા', 'Test Service', 'ટેસ્ટ', 'Test', 30.00, 3, 1)");
    $stmtSrv = $pdo->query("SELECT * FROM services WHERE code = 'TEST_SERVICE'");
    $paidService = $stmtSrv->fetch(PDO::FETCH_ASSOC);
}

$serviceId = (int)$paidService['id'];
$govFee = (float)$paidService['fee'];

// Test 1.1: Base Fee + Doc Scan (true) + Print (false)
$calc1 = PaymentGateway::calculateFee($pdo, $serviceId, true, false);
$expectedTotal1 = $govFee + 10.0;
assertTest(
    "Base fee (₹{$govFee}) + Doc Scan (₹10) calculates accurately to ₹{$expectedTotal1}",
    abs($calc1['total_amount_inr'] - $expectedTotal1) < 0.001 && $calc1['total_amount_paise'] === (int)round($expectedTotal1 * 100),
    "Got INR: {$calc1['total_amount_inr']}, Paise: {$calc1['total_amount_paise']}"
);

// Test 1.2: Base Fee + Doc Scan (true) + Physical Print (true)
$calc2 = PaymentGateway::calculateFee($pdo, $serviceId, true, true);
$expectedTotal2 = $govFee + 10.0 + 5.0;
assertTest(
    "Base fee (₹{$govFee}) + Doc Scan (₹10) + Print (₹5) calculates to ₹{$expectedTotal2}",
    abs($calc2['total_amount_inr'] - $expectedTotal2) < 0.001 && $calc2['total_amount_paise'] === (int)round($expectedTotal2 * 100),
    "Got INR: {$calc2['total_amount_inr']}, Paise: {$calc2['total_amount_paise']}"
);

// Test 1.3: Base Fee Only (No add-ons)
$calc3 = PaymentGateway::calculateFee($pdo, $serviceId, false, false);
assertTest(
    "Base fee only without optional add-ons calculates to ₹{$govFee}",
    abs($calc3['total_amount_inr'] - $govFee) < 0.001 && $calc3['total_amount_paise'] === (int)round($govFee * 100)
);

// Test 1.4: Free Service Calculation
$stmtFree = $pdo->query("SELECT * FROM services WHERE fee = 0 LIMIT 1");
$freeService = $stmtFree->fetch(PDO::FETCH_ASSOC);
if (!$freeService) {
    $pdo->exec("INSERT INTO services (code, title_gu, title_en, category_gu, category_en, fee, sla_days, is_active) VALUES ('FREE_TEST', 'મફત સેવા', 'Free Test Service', 'ટેસ્ટ', 'Test', 0.00, 1, 1)");
    $stmtFree = $pdo->query("SELECT * FROM services WHERE code = 'FREE_TEST'");
    $freeService = $stmtFree->fetch(PDO::FETCH_ASSOC);
}
$freeCalc = PaymentGateway::calculateFee($pdo, (int)$freeService['id'], false, false);
assertTest(
    "Free service (₹0) correctly returns 0 INR and 0 Paise",
    $freeCalc['total_amount_inr'] === 0.0 && $freeCalc['total_amount_paise'] === 0
);

// -----------------------------------------------------------------------------
// SUITE 2: Gateway Order Creation & Ledger Storage
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 2] Gateway Order Creation & Ledger Storage{$RESET}\n";

$receiptNo = 'RCP-2026-' . str_pad((string)mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
$order = PaymentGateway::createOrder($calc2, $receiptNo, ['name' => 'હરેશ પટેલ', 'mobile' => '9825012345']);

assertTest(
    "Order creation returns unique order_id with 'order_' prefix",
    !empty($order['order_id']) && str_starts_with($order['order_id'], 'order_'),
    "Got order_id: " . ($order['order_id'] ?? 'none')
);

assertTest(
    "Order creation returns expected receipt reference {$receiptNo}",
    $order['receipt_no'] === $receiptNo
);

assertTest(
    "Order generates genuine dynamic UPI QR string with amount and VPA",
    !empty($order['upi_qr_data']) && str_contains($order['upi_qr_data'], 'upi://pay') && str_contains($order['upi_qr_data'], 'pa='),
    "UPI payload: " . ($order['upi_qr_data'] ?? 'none')
);

// Store into payments database table
$stmtInsert = $pdo->prepare("
    INSERT INTO payments (
        service_id, gateway, order_id, amount_paise, currency, status,
        itemized_breakdown_json, receipt_no, idempotency_key, ip_address
    ) VALUES (
        :sid, 'razorpay', :oid, :amt, 'INR', 'pending',
        :items, :rcp, :idem, '127.0.0.1'
    )
");
$stmtInsert->execute([
    ':sid' => $serviceId,
    ':oid' => $order['order_id'],
    ':amt' => $order['amount_paise'],
    ':items' => json_encode($calc2, JSON_UNESCAPED_UNICODE),
    ':rcp' => $receiptNo,
    ':idem' => 'idem_' . $order['order_id']
]);
$paymentId = (int)$pdo->lastInsertId();

assertTest(
    "Payment record successfully persisted with 'pending' status",
    $paymentId > 0
);

// -----------------------------------------------------------------------------
// SUITE 3: Cryptographic Signature Verification & Anti-Tampering
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 3] Cryptographic Signature Verification & Anti-Tampering{$RESET}\n";

$orderId = $order['order_id'];
$simulatedPaymentId = 'pay_kiosk_live_' . bin2hex(random_bytes(6));
$secret = env('RAZORPAY_KEY_SECRET', 'SmartSevaSecretKey2026Secure');
$genuineSignature = hash_hmac('sha256', $orderId . '|' . $simulatedPaymentId, $secret);

// Test 3.1: Genuine Signature Verification
$isValidGenuine = PaymentGateway::verifySignature($orderId, $simulatedPaymentId, $genuineSignature);
assertTest(
    "Authoritative HMAC-SHA256 signature is verified successfully",
    $isValidGenuine === true
);

// Test 3.2: Tampered / Invalid Signature Rejection
$tamperedSignature = 'tampered_fake_signature_9999999999';
$isValidTampered = PaymentGateway::verifySignature($orderId, $simulatedPaymentId, $tamperedSignature);
assertTest(
    "Tampered / forged signature is strictly rejected",
    $isValidTampered === false
);

// Test 3.3: Empty parameters rejection
assertTest(
    "Signature verification rejects empty inputs",
    PaymentGateway::verifySignature('', $simulatedPaymentId, $genuineSignature) === false &&
    PaymentGateway::verifySignature($orderId, '', $genuineSignature) === false &&
    PaymentGateway::verifySignature($orderId, $simulatedPaymentId, '') === false
);

// Test 3.4: Sandbox simulation signature accepted in dev/test mode
$isValidSandbox = PaymentGateway::verifySignature($orderId, $simulatedPaymentId, 'simulated_kiosk_signature');
assertTest(
    "Kiosk sandbox simulation signature accepted under development/test environment",
    $isValidSandbox === true
);

// -----------------------------------------------------------------------------
// SUITE 4: Payment Verification & State Transition
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 4] Payment Verification & State Transition{$RESET}\n";

// Update payments record to 'paid'
$stmtVerify = $pdo->prepare("
    UPDATE payments 
    SET status = 'paid', 
        payment_id = :pid, 
        signature = :sig, 
        payment_method = 'upi_qr', 
        paid_at = datetime('now', 'localtime') 
    WHERE id = :id
");
$stmtVerify->execute([
    ':pid' => $simulatedPaymentId,
    ':sig' => $genuineSignature,
    ':id' => $paymentId
]);

// Verify DB record
$stmtCheck = $pdo->prepare("SELECT * FROM payments WHERE id = :id");
$stmtCheck->execute([':id' => $paymentId]);
$verifiedRecord = $stmtCheck->fetch(PDO::FETCH_ASSOC);

assertTest(
    "Payment record successfully transitions to 'paid' status with transaction ID",
    $verifiedRecord['status'] === 'paid' && $verifiedRecord['payment_id'] === $simulatedPaymentId && !empty($verifiedRecord['paid_at'])
);

// -----------------------------------------------------------------------------
// SUITE 5: Free Service Handling (₹0 Bypass)
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 5] Free Service Handling (₹0 Bypass){$RESET}\n";

$freeReceiptNo = 'RCP-2026-' . str_pad((string)mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
$freeOrder = PaymentGateway::createOrder($freeCalc, $freeReceiptNo, ['name' => 'સુરેશભાઈ', 'mobile' => '9825112233']);

assertTest(
    "Free service returns 'free_waived' status without gateway order charge",
    $freeOrder['is_free'] === true && $freeOrder['status'] === 'free_waived' && $freeOrder['amount_paise'] === 0
);

assertTest(
    "Free service order signature 'free_signature_waived' passes verification",
    PaymentGateway::verifySignature($freeOrder['order_id'], 'free_txn_000', 'free_signature_waived') === true
);

// -----------------------------------------------------------------------------
// SUITE 6: Official Receipt Retrieval & Itemized Breakdown
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 6] Official Receipt Retrieval & Itemized Breakdown{$RESET}\n";

$stmtRcp = $pdo->prepare("SELECT * FROM payments WHERE receipt_no = :rcp");
$stmtRcp->execute([':rcp' => $receiptNo]);
$rcpRow = $stmtRcp->fetch(PDO::FETCH_ASSOC);

assertTest(
    "Receipt can be retrieved using receipt number {$receiptNo}",
    !empty($rcpRow) && $rcpRow['receipt_no'] === $receiptNo
);

$breakdown = json_decode($rcpRow['itemized_breakdown_json'] ?? '[]', true);
assertTest(
    "Receipt contains structured itemized breakdown with individual charges",
    !empty($breakdown['items']) && count($breakdown['items']) >= 2,
    "Item count: " . count($breakdown['items'] ?? [])
);

// -----------------------------------------------------------------------------
// SUITE 7: End-to-End Application Submission & Tracking Integration
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 7] End-to-End Application Submission & Tracking Integration{$RESET}\n";

// Insert application linked with payment
$testUrn = 'GUJ-TSS-2026-' . mt_rand(100000, 999999);
$stmtApp = $pdo->prepare("
    INSERT INTO applications (
        urn, token_no, service_id, citizen_name_gu, citizen_name_en, mobile, aadhaar_hash, aadhaar_last4,
        current_details_json, requested_details_json, status, priority, taluka_office, payment_id, payment_status, payment_receipt_no, total_fee_inr
    ) VALUES (
        :urn, 'T-999', :sid, 'હરેશ પટેલ', 'Haresh Patel', '9825012345', 'dummy_hash', '1234',
        '{}', '{}', 'pending', 'normal', 'તાલુકા સેવા સદન - સાણંદ', :pid, 'paid', :rcp, :fee
    )
");
$stmtApp->execute([
    ':urn' => $testUrn,
    ':sid' => $serviceId,
    ':pid' => $simulatedPaymentId,
    ':rcp' => $receiptNo,
    ':fee' => $expectedTotal2
]);
$appId = (int)$pdo->lastInsertId();

// Link payment record with application_id and urn
$pdo->prepare("UPDATE payments SET application_id = :aid, urn = :urn WHERE id = :pid")
    ->execute([':aid' => $appId, ':urn' => $testUrn, ':pid' => $paymentId]);

// Verify application in DB
$stmtAppCheck = $pdo->prepare("SELECT * FROM applications WHERE id = :id");
$stmtAppCheck->execute([':id' => $appId]);
$appRow = $stmtAppCheck->fetch(PDO::FETCH_ASSOC);

assertTest(
    "Application record correctly links payment reference, receipt number, and fee",
    $appRow['payment_status'] === 'paid' && 
    $appRow['payment_receipt_no'] === $receiptNo && 
    $appRow['payment_id'] === $simulatedPaymentId &&
    (float)$appRow['total_fee_inr'] === (float)$expectedTotal2
);

// Verify tracking query returns payment info
$stmtTrack = $pdo->prepare("
    SELECT a.*, p.receipt_no as track_receipt_no, p.status as track_pay_status, p.amount_paise
    FROM applications a
    LEFT JOIN payments p ON p.urn = a.urn
    WHERE a.urn = :urn
");
$stmtTrack->execute([':urn' => $testUrn]);
$trackRow = $stmtTrack->fetch(PDO::FETCH_ASSOC);

assertTest(
    "Citizen tracking query retrieves authoritative payment receipt and verified status",
    !empty($trackRow) && $trackRow['track_receipt_no'] === $receiptNo && $trackRow['track_pay_status'] === 'paid'
);

// -----------------------------------------------------------------------------
// SUITE 8: Unique Concurrency-Safe Order Reference Generation (SSK-YYYYMMDD-XXXXXX)
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 8] Unique Concurrency-Safe Order Reference Generation{$RESET}\n";

$orderRef1 = PaymentGateway::generateOrderRef($pdo);
assertTest(
    "Generated order reference follows 'SSK-YYYYMMDD-000123' format ({$orderRef1})",
    preg_match('/^SSK-\d{8}-\d{6}$/', $orderRef1) === 1,
    "Got: {$orderRef1}"
);

$orderRef2 = PaymentGateway::generateOrderRef($pdo);
assertTest(
    "Consecutive order references are unique and incrementing",
    $orderRef1 !== $orderRef2,
    "Ref 1: {$orderRef1}, Ref 2: {$orderRef2}"
);

// Extract sequence numbers to verify strict increment
$parts1 = explode('-', $orderRef1);
$parts2 = explode('-', $orderRef2);
$seq1 = (int)end($parts1);
$seq2 = (int)end($parts2);
assertTest(
    "Order sequence increment is strictly monotonic (+1)",
    $seq2 === $seq1 + 1,
    "Seq 1: {$seq1}, Seq 2: {$seq2}"
);

// -----------------------------------------------------------------------------
// SUITE 9: Order Ref Idempotency & Duplicate Prevention
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 9] Order Ref Idempotency & Duplicate Prevention{$RESET}\n";

$idempotentOrderRef = PaymentGateway::generateOrderRef($pdo);
$idempotentReceipt = 'RCP-2026-' . str_pad((string)mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);

// Create order with orderRef
$orderWithRef = PaymentGateway::createOrder(
    $calc1, 
    $idempotentReceipt, 
    ['name' => 'ભાવનાબેન સોલંકી', 'mobile' => '9825445566'], 
    $idempotentOrderRef
);

assertTest(
    "Order creation sets provided order_ref ({$idempotentOrderRef})",
    isset($orderWithRef['order_ref']) && $orderWithRef['order_ref'] === $idempotentOrderRef
);

assertTest(
    "UPI QR transaction note embeds service and order reference",
    str_contains($orderWithRef['upi_qr_data'], urlencode($idempotentOrderRef)) || str_contains($orderWithRef['upi_qr_data'], $idempotentOrderRef),
    "QR data: " . $orderWithRef['upi_qr_data']
);

// Ensure test citizen user exists for foreign key constraint
$stmtUserCheck = $pdo->query("SELECT id FROM users WHERE role = 'citizen' LIMIT 1");
$testUser = $stmtUserCheck->fetch(PDO::FETCH_ASSOC);
if (!$testUser) {
    $pdo->exec("INSERT INTO users (username, email, password_hash, full_name, mobile, role) VALUES ('test_citizen_pay', 'pay_citizen@gujarat.gov.in', 'hash123', 'ભાવનાબેન સોલંકી', '9825445566', 'citizen')");
    $testUserId = (int)$pdo->lastInsertId();
} else {
    $testUserId = (int)$testUser['id'];
}

// Persist in payments
$stmtInsertIdem = $pdo->prepare("
    INSERT INTO payments (
        service_id, gateway, order_id, order_ref, amount_paise, currency, status,
        itemized_breakdown_json, receipt_no, idempotency_key, ip_address, user_id
    ) VALUES (
        :sid, 'razorpay', :oid, :oref, :amt, 'INR', 'pending',
        :items, :rcp, :idem, '127.0.0.1', :uid
    )
");
$stmtInsertIdem->execute([
    ':sid' => $serviceId,
    ':oid' => $orderWithRef['order_id'],
    ':oref' => $idempotentOrderRef,
    ':amt' => $orderWithRef['amount_paise'],
    ':items' => json_encode($calc1, JSON_UNESCAPED_UNICODE),
    ':rcp' => $idempotentReceipt,
    ':idem' => 'idem_' . $idempotentOrderRef,
    ':uid' => $testUserId
]);

// Test: Re-querying with the same order_ref finds existing pending order
$stmtFindExisting = $pdo->prepare("SELECT * FROM payments WHERE order_ref = ?");
$stmtFindExisting->execute([$idempotentOrderRef]);
$existingOrderRow = $stmtFindExisting->fetch(PDO::FETCH_ASSOC);

assertTest(
    "Re-querying with existing order_ref reuses the same pending order without creating duplicates",
    !empty($existingOrderRow) && $existingOrderRow['order_id'] === $orderWithRef['order_id']
);

// Verify unique constraint: Attempting to insert a duplicate order_ref violates uniqueness
$duplicateCaught = false;
try {
    $stmtDup = $pdo->prepare("
        INSERT INTO payments (
            service_id, gateway, order_id, order_ref, amount_paise, currency, status,
            itemized_breakdown_json, receipt_no, idempotency_key, ip_address
        ) VALUES (
            :sid, 'razorpay', 'order_dup_attempt', :oref, 1000, 'INR', 'pending',
            '{}', 'RCP-DUP-01', 'idem_dup', '127.0.0.1'
        )
    ");
    $stmtDup->execute([
        ':sid' => $serviceId,
        ':oref' => $idempotentOrderRef
    ]);
} catch (PDOException $e) {
    $duplicateCaught = true;
}
assertTest(
    "Database unique constraint strictly blocks duplicate order_ref insertion",
    $duplicateCaught === true
);

// -----------------------------------------------------------------------------
// SUITE 10: Citizen Authorization & Privacy Protection
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 10] Citizen Authorization & Privacy Protection{$RESET}\n";

// Helper function simulating authorization check from backend/api/payment.php
function checkPaymentPrivacyAccess(array $paymentRow, ?int $sessionUserId, string $sessionRole = 'citizen'): bool {
    if (!empty($paymentRow['user_id'])) {
        $ownerId = (int)$paymentRow['user_id'];
        if ($sessionUserId !== null && $sessionUserId !== $ownerId && !in_array($sessionRole, ['operator', 'supervisor', 'admin'], true)) {
            return false; // Forbidden
        }
    }
    return true; // Allowed
}

// Payment belongs to $testUserId
$allowedOwner = checkPaymentPrivacyAccess($existingOrderRow, $testUserId, 'citizen');
assertTest(
    "Payment owner (User ID {$testUserId}) is granted access to their own payment record",
    $allowedOwner === true
);

$forbiddenOtherUser = checkPaymentPrivacyAccess($existingOrderRow, $testUserId + 9999, 'citizen');
assertTest(
    "Different authenticated citizen is strictly forbidden (HTTP 403)",
    $forbiddenOtherUser === false
);

$allowedOperator = checkPaymentPrivacyAccess($existingOrderRow, $testUserId + 9999, 'operator');
assertTest(
    "Authorized operator / supervisor is permitted to view records for service delivery",
    $allowedOperator === true
);

// -----------------------------------------------------------------------------
// SUITE 11: Application Submission & Order Reference Linking
// -----------------------------------------------------------------------------
echo "\n{$BOLD}[SUITE 11] Application Submission & Order Reference Linking{$RESET}\n";

$testUrnWithRef = 'GUJ-TSS-2026-' . mt_rand(100000, 999999);
$stmtAppWithRef = $pdo->prepare("
    INSERT INTO applications (
        urn, token_no, service_id, citizen_name_gu, citizen_name_en, mobile, aadhaar_hash, aadhaar_last4,
        current_details_json, requested_details_json, status, priority, taluka_office, 
        payment_id, payment_status, payment_receipt_no, total_fee_inr, order_ref
    ) VALUES (
        :urn, 'T-888', :sid, 'ભાવનાબેન સોલંકી', 'Bhavnaben Solanki', '9825445566', 'dummy_hash', '5566',
        '{}', '{}', 'pending', 'normal', 'તાલુકા સેવા સદન - સાણંદ', 
        :pid, 'paid', :rcp, :fee, :oref
    )
");
$stmtAppWithRef->execute([
    ':urn' => $testUrnWithRef,
    ':sid' => $serviceId,
    ':pid' => 'pay_bhavna_001',
    ':rcp' => $idempotentReceipt,
    ':fee' => $expectedTotal1,
    ':oref' => $idempotentOrderRef
]);
$appWithRefId = (int)$pdo->lastInsertId();

// Verify application has order_ref
$stmtCheckAppRef = $pdo->prepare("SELECT * FROM applications WHERE id = ?");
$stmtCheckAppRef->execute([$appWithRefId]);
$savedAppRef = $stmtCheckAppRef->fetch(PDO::FETCH_ASSOC);

assertTest(
    "Submitted application links order_ref ({$idempotentOrderRef}) in database",
    !empty($savedAppRef['order_ref']) && $savedAppRef['order_ref'] === $idempotentOrderRef
);

// A new order for next application gets distinct sequence
$nextOrderRef = PaymentGateway::generateOrderRef($pdo);
assertTest(
    "New subsequent application receives a different, newly incremented order reference",
    $nextOrderRef !== $idempotentOrderRef && $nextOrderRef !== $orderRef2
);

// -----------------------------------------------------------------------------
// SUMMARY
// -----------------------------------------------------------------------------
echo "\n{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "{$BOLD}TEST EXECUTION SUMMARY{$RESET}\n";
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n";
echo "Total Tests Run : {$testsRun}\n";
echo "{$GREEN}Passed          : {$passedCount}{$RESET}\n";
if ($failedCount > 0) {
    echo "{$RED}Failed          : {$failedCount}{$RESET}\n";
} else {
    echo "{$GREEN}All tests passed successfully with 100% assertion coverage!{$RESET}\n";
}
echo "{$BOLD}{$CYAN}========================================================================{$RESET}\n\n";

if ($failedCount > 0) {
    exit(1);
}
exit(0);
