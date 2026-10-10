 <?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: Citizen Application Status Tracking
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

try {
    $pdo = Database::getConnection();

    $query = trim($_GET['q'] ?? $_GET['urn'] ?? $_GET['mobile'] ?? '');

    if (empty($query)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'મહેરબાની કરીને URN નંબર અથવા ૧૦-અંકનો મોબાઈલ નંબર દાખલ કરો (Please enter URN or 10-digit mobile number)'
        ], 400);
    }

    $isMobile = preg_match('/^\d{10}$/', $query);
    
    if ($isMobile) {
        $stmt = $pdo->prepare("
            SELECT a.*, s.title_gu as service_title_gu, s.title_en as service_title_en, s.category_gu, s.sla_days, s.fee
            FROM applications a
            JOIN services s ON a.service_id = s.id
            WHERE a.mobile = :q
            ORDER BY a.id DESC
        ");
        $stmt->execute([':q' => $query]);
        $apps = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare("
            SELECT a.*, s.title_gu as service_title_gu, s.title_en as service_title_en, s.category_gu, s.sla_days, s.fee
            FROM applications a
            JOIN services s ON a.service_id = s.id
            WHERE UPPER(a.urn) = UPPER(:q)
            LIMIT 1
        ");
        $stmt->execute([':q' => $query]);
        $apps = $stmt->fetchAll();
    }

    if (empty($apps)) {
        // Also check Ayushman applications for seamless tracking across the portal
        $stmtAyu = $pdo->prepare("
            SELECT id, ref_no as urn, 'AYU' as token_no, 999 as service_id, applicant_name as citizen_name_gu, applicant_name as citizen_name_en,
                   mobile, email, 'MASKED' as aadhaar_hash, COALESCE(aadhaar_last4, 'XXXX') as aadhaar_last4, 
                   '{}' as current_details_json, '{}' as requested_details_json,
                   status, 'normal' as priority, taluka as taluka_office, assigned_operator_id as operator_id,
                   NULL as decision_date, NULL as rejection_reason_gu, NULL as rejection_reason_en, NULL as operator_remarks,
                   '127.0.0.1' as ip_address, created_at, created_at as submission_date, updated_at,
                   'આયુષ્માન PM-JAY કાર્ડ સુધારણા' as service_title_gu, 'Ayushman PM-JAY Card Assistance' as service_title_en,
                   'આયુષ્માન ભારત' as category_gu, 3 as sla_days, 0.00 as fee
            FROM ayushman_applications
            WHERE (UPPER(ref_no) = UPPER(:q) OR mobile = :q)
            ORDER BY id DESC LIMIT 5
        ");
        $stmtAyu->execute([':q' => $query]);
        $apps = $stmtAyu->fetchAll();
    }

    if (empty($apps)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'આ વિગતો સાથે કોઈ અરજી મળી નથી. કૃપા કરીને સાચો URN દાખલ કરો. (No application found with these details)'
        ], 404);
    }

    $results = [];
    foreach ($apps as $app) {
        // Fetch attached documents with multi-document metadata
        $stmtDoc = $pdo->prepare("
            SELECT id, category, category_name_gu, category_name_en, category_name_hi, 
                   doc_type, doc_title_gu, doc_title_en, original_name, file_name, file_path, 
                   mime_type, file_size, page_count, is_scanned, validation_status, created_at 
            FROM documents 
            WHERE application_id = :app_id 
            ORDER BY id ASC
        ");
        $stmtDoc->execute([':app_id' => $app['id']]);
        $rawDocs = $stmtDoc->fetchAll(PDO::FETCH_ASSOC);

        $docSecret = (string)env('OTP_PEPPER_SECRET', 'SmartSevaGujarat_DocSecKey_2026!');
        $docs = [];
        foreach ($rawDocs as $d) {
            $token = hash_hmac('sha256', "doc_{$d['id']}_{$d['file_name']}", $docSecret);
            $d['token'] = $token;
            $d['preview_url'] = "/backend/api/documents.php?action=preview&id={$d['id']}&token={$token}";
            $d['download_url'] = "/backend/api/documents.php?action=download&id={$d['id']}&token={$token}";
            $d['file_size_formatted'] = round(((int)$d['file_size']) / 1024, 1) . ' KB';
            $d['category_name_gu'] = $d['category_name_gu'] ?: ($d['doc_title_gu'] ?: 'દસ્તાવેજ');
            $d['category_name_en'] = $d['category_name_en'] ?: ($d['doc_title_en'] ?: 'Document');
            $d['validation_status'] = $d['validation_status'] ?: 'uploaded';
            $docs[] = $d;
        }

        // Fetch audit timeline
        $stmtLogs = $pdo->prepare("SELECT action, previous_status, new_status, remarks, created_at FROM audit_logs WHERE application_id = :app_id ORDER BY id ASC");
        $stmtLogs->execute([':app_id' => $app['id']]);
        $logs = $stmtLogs->fetchAll();

        // Build human-friendly timeline steps
        $timeline = [
            [
                'step' => 1,
                'title_gu' => 'અરજી સબમિશન (કિઓસ્ક)',
                'title_en' => 'Application Submitted (Kiosk)',
                'date' => $app['created_at'],
                'completed' => true
            ],
            [
                'step' => 2,
                'title_gu' => 'દસ્તાવેજ ચકાસણી (ઓપરેટર)',
                'title_en' => 'Document Verification (Operator Desk)',
                'date' => in_array($app['status'], ['approved', 'rejected', 'send_back']) ? $app['updated_at'] : null,
                'completed' => in_array($app['status'], ['approved', 'rejected'])
            ],
            [
                'step' => 3,
                'title_gu' => 'અંતિમ મંજૂરી (મામલતદાર / સક્ષમ અધિકારી)',
                'title_en' => 'Final Approval (Mamlatdar / Competent Authority)',
                'date' => $app['status'] === 'approved' ? $app['decision_date'] ?? $app['updated_at'] : null,
                'completed' => ($app['status'] === 'approved')
            ],
            [
                'step' => 4,
                'title_gu' => 'ડિજિટલ પ્રમાણપત્ર / સેવા પૂર્ણ',
                'title_en' => 'Digital Certificate / Service Dispatched',
                'date' => $app['status'] === 'approved' ? $app['updated_at'] : null,
                'completed' => ($app['status'] === 'approved')
            ]
        ];

        $statusLabels = [
            'pending' => ['gu' => 'ચકાસણી હેઠળ (પ્રક્રિયામાં)', 'en' => 'Under Verification', 'badge' => 'warning'],
            'approved' => ['gu' => 'મંજૂર કરેલ (સફળ)', 'en' => 'Approved & Completed', 'badge' => 'success'],
            'rejected' => ['gu' => 'નામંજૂર (રદ)', 'en' => 'Rejected', 'badge' => 'danger'],
            'send_back' => ['gu' => 'પુનઃ ચકાસણી / સુધારણા માટે પરત', 'en' => 'Sent Back for Correction', 'badge' => 'info']
        ];

        $results[] = [
            'id' => (int)$app['id'],
            'urn' => $app['urn'],
            'token_no' => $app['token_no'],
            'service_title_gu' => $app['service_title_gu'],
            'service_title_en' => $app['service_title_en'],
            'citizen_name_gu' => $app['citizen_name_gu'],
            'citizen_name_en' => $app['citizen_name_en'],
            'mobile' => $app['mobile'],
            'masked_aadhaar' => 'XXXXXXXX' . $app['aadhaar_last4'],
            'status' => $app['status'],
            'status_label' => $statusLabels[$app['status']] ?? ['gu' => $app['status'], 'en' => $app['status'], 'badge' => 'secondary'],
            'taluka_office' => $app['taluka_office'],
            'submission_date' => $app['created_at'],
            'decision_date' => $app['decision_date'],
            'rejection_reason_gu' => $app['rejection_reason_gu'],
            'rejection_reason_en' => $app['rejection_reason_en'],
            'operator_remarks' => $app['operator_remarks'],
            'current_details' => json_decode($app['current_details_json'], true) ?: [],
            'requested_details' => json_decode($app['requested_details_json'], true) ?: [],
            'documents' => $docs,
            'timeline' => $timeline,
            'audit_trail' => $logs
        ];
    }

    sendJsonResponse([
        'success' => true,
        'count' => count($results),
        'applications' => $results
    ]);

} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
}
