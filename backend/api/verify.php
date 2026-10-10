<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: Operator Verification Decision (Approve / Reject / Send Back)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે (POST method required)'], 405);
}

$operator = requireRole(['operator', 'supervisor', 'admin']);

// Validate CSRF token when provided
if (!empty($_POST['csrf_token']) || !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
    if (!verifyCsrfToken()) {
        sendJsonResponse([
            'success' => false,
            'error' => 'સુરક્ષા ટોકન (CSRF) અમાન્ય છે. (Invalid CSRF token)',
            'code' => 'CSRF_INVALID'
        ], 403);
    }
}

try {
    $pdo = Database::getConnection();

    $appId = (int)($_POST['application_id'] ?? 0);
    $decision = trim($_POST['decision'] ?? ''); // 'approve', 'reject', 'send_back'
    $rejectionReasonGu = sanitizeInput($_POST['rejection_reason_gu'] ?? '');
    $rejectionReasonEn = sanitizeInput($_POST['rejection_reason_en'] ?? '');
    $remarks = sanitizeInput($_POST['operator_remarks'] ?? '');

    if ($appId <= 0) {
        sendJsonResponse(['success' => false, 'error' => 'અમાન્ય અરજી આઈડી (Invalid application ID)'], 400);
    }

    if (!in_array($decision, ['approve', 'reject', 'send_back'])) {
        sendJsonResponse(['success' => false, 'error' => 'અમાન્ય નિર્ણય (Invalid decision action: approve, reject, or send_back)'], 400);
    }

    // Fetch existing application
    $stmt = $pdo->prepare("SELECT * FROM applications WHERE id = :id");
    $stmt->execute([':id' => $appId]);
    $currentApp = $stmt->fetch();

    if (!$currentApp) {
        sendJsonResponse(['success' => false, 'error' => 'અરજી મળી નથી (Application not found)'], 404);
    }

    $oldStatus = $currentApp['status'];
    $newStatus = ($decision === 'approve') ? 'approved' : (($decision === 'reject') ? 'rejected' : 'send_back');

    if ($decision === 'reject' && empty($rejectionReasonGu) && empty($rejectionReasonEn)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'અરજી નામંજૂર કરવા માટે કારણ દર્શાવવું ફરજિયાત છે (Rejection reason is mandatory)'
        ], 400);
    }

    // Default rejection translations if only one language provided
    if (empty($rejectionReasonGu) && !empty($rejectionReasonEn)) {
        $rejectionReasonGu = $rejectionReasonEn;
    }
    if (empty($rejectionReasonEn) && !empty($rejectionReasonGu)) {
        $rejectionReasonEn = $rejectionReasonGu;
    }

    // Update Application
    $now = date('Y-m-d H:i:s');
    $stmtUpdate = $pdo->prepare("
        UPDATE applications SET 
            status = :status,
            operator_id = :operator_id,
            decision_date = :dec_date,
            rejection_reason_gu = :rej_gu,
            rejection_reason_en = :rej_en,
            operator_remarks = :remarks,
            updated_at = :now
        WHERE id = :id
    ");

    $stmtUpdate->execute([
        ':status' => $newStatus,
        ':operator_id' => $operator['user_id'],
        ':dec_date' => $now,
        ':rej_gu' => ($decision !== 'approve') ? $rejectionReasonGu : null,
        ':rej_en' => ($decision !== 'approve') ? $rejectionReasonEn : null,
        ':remarks' => $remarks,
        ':now' => $now,
        ':id' => $appId
    ]);

    // Record Audit Log
    $actionMap = [
        'approve' => 'APPROVED',
        'reject' => 'REJECTED',
        'send_back' => 'SENT_BACK'
    ];
    $actionName = $actionMap[$decision];

    $logRemarks = ($decision === 'approve') 
        ? "અધિકારી {$operator['full_name']} દ્વારા અરજી મંજૂર કરવામાં આવી. (Approved by {$operator['full_name']})" 
        : "કારણ: $rejectionReasonGu | રિમાર્ક્સ: $remarks";

    logAudit($pdo, $appId, $operator['user_id'], $actionName, $oldStatus, $newStatus, $logRemarks);

    $statusMsg = [
        'approve' => 'અરજી સફળતાપૂર્વક મંજૂર કરવામાં આવી! (Application Approved)',
        'reject' => 'અરજી નામંજૂર કરવામાં આવી (Application Rejected)',
        'send_back' => 'અરજી સુધારણા માટે પરત મોકલાઈ (Sent Back for Correction)'
    ];

    sendJsonResponse([
        'success' => true,
        'message' => $statusMsg[$decision],
        'application_id' => $appId,
        'urn' => $currentApp['urn'],
        'new_status' => $newStatus,
        'operator_name' => $operator['full_name'],
        'decision_date' => $now
    ]);

} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
}
