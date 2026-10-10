<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: Operator Application Queue & Detail Endpoint
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

$auth = requireAuth();

try {
    $pdo = Database::getConnection();

    // Check if requesting single application by ID
    $appId = isset($_GET['id']) ? (int)$_GET['id'] : null;

    if ($appId) {
        $stmt = $pdo->prepare("
            SELECT a.*, s.title_gu as service_title_gu, s.title_en as service_title_en, s.category_gu, s.category_en, s.fee, s.sla_days, s.code as service_code,
                   u.full_name as operator_name
            FROM applications a
            JOIN services s ON a.service_id = s.id
            LEFT JOIN users u ON a.operator_id = u.id
            WHERE a.id = :id
        ");
        $stmt->execute([':id' => $appId]);
        $app = $stmt->fetch();

        if (!$app) {
            sendJsonResponse(['success' => false, 'error' => 'અરજી મળી નથી (Application not found)'], 404);
        }

        // RBAC: Citizens can only inspect their own application records
        if ($auth['role'] === 'citizen') {
            if (empty($app['user_id']) || (int)$app['user_id'] !== (int)$auth['user_id']) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'તમને આ અરજી જોવાની પરવાનગી નથી. (Access forbidden: not your application)',
                    'code' => 'FORBIDDEN_APPLICATION'
                ], 403);
            }
        }

        // Fetch documents with secure tokens and formatted attributes
        require_once __DIR__ . '/../config/documents_config.php';
        $docSecret = (string)env('OTP_PEPPER_SECRET', 'SmartSevaGujarat_DocSecKey_2026!');
        $stmtDocs = $pdo->prepare("SELECT * FROM documents WHERE application_id = :id ORDER BY id ASC");
        $stmtDocs->execute([':id' => $appId]);
        $rawDocs = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);

        $app['documents'] = [];
        foreach ($rawDocs as $d) {
            $token = hash_hmac('sha256', "doc_{$d['id']}_{$d['file_name']}", $docSecret);
            $d['token'] = $token;
            $d['preview_url'] = "/backend/api/documents.php?action=preview&id={$d['id']}&token={$token}";
            $d['download_url'] = "/backend/api/documents.php?action=download&id={$d['id']}&token={$token}";
            $d['file_size_formatted'] = round(((int)$d['file_size']) / 1024, 1) . ' KB';
            $d['page_count'] = (int)($d['page_count'] ?: 1);
            $d['is_scanned'] = (int)($d['is_scanned'] ?: 0);
            $d['validation_status'] = $d['validation_status'] ?: 'uploaded';
            $d['category_name_gu'] = $d['category_name_gu'] ?: ($d['doc_title_gu'] ?: 'દસ્તાવેજ');
            $d['category_name_en'] = $d['category_name_en'] ?: ($d['doc_title_en'] ?: 'Document');
            $app['documents'][] = $d;
        }

        // Fetch audit logs
        $stmtLogs = $pdo->prepare("
            SELECT l.*, u.full_name as user_full_name 
            FROM audit_logs l 
            LEFT JOIN users u ON l.user_id = u.id 
            WHERE l.application_id = :id 
            ORDER BY l.id ASC
        ");
        $stmtLogs->execute([':id' => $appId]);
        $app['audit_logs'] = $stmtLogs->fetchAll();

        $app['current_details'] = json_decode($app['current_details_json'], true) ?: [];
        $app['requested_details'] = json_decode($app['requested_details_json'], true) ?: [];

        sendJsonResponse(['success' => true, 'application' => $app]);
    }

    // Otherwise, List queue (Strictly restricted to counter staff / supervisors)
    if (!in_array($auth['role'], ['operator', 'supervisor', 'admin'], true)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'કતાર જોવાની પરવાનગી માત્ર ઓપરેટર અને સુપરવાઈઝર માટે છે. (Access forbidden: operator role required for queue)',
            'code' => 'FORBIDDEN_ROLE'
        ], 403);
    }

    $status = $_GET['status'] ?? 'pending';
    $search = trim($_GET['search'] ?? '');
    $serviceFilter = isset($_GET['service_id']) && $_GET['service_id'] !== '' ? (int)$_GET['service_id'] : null;
    $priorityFilter = trim($_GET['priority'] ?? '');

    $where = ["1=1"];
    $params = [];

    if ($status !== 'all') {
        $where[] = "a.status = :status";
        $params[':status'] = $status;
    }

    if (!empty($search)) {
        $where[] = "(a.urn LIKE :search OR a.citizen_name_gu LIKE :search OR a.citizen_name_en LIKE :search OR a.mobile LIKE :search OR a.token_no LIKE :search)";
        $params[':search'] = "%$search%";
    }

    if ($serviceFilter) {
        $where[] = "a.service_id = :service_id";
        $params[':service_id'] = $serviceFilter;
    }

    if (!empty($priorityFilter)) {
        $where[] = "a.priority = :priority";
        $params[':priority'] = $priorityFilter;
    }

    $whereSql = implode(' AND ', $where);

    $sql = "
        SELECT a.id, a.urn, a.token_no, a.service_id, a.citizen_name_gu, a.citizen_name_en, a.mobile, a.aadhaar_last4,
               a.status, a.priority, a.taluka_office, a.created_at, a.updated_at, a.decision_date,
               s.title_gu as service_title_gu, s.title_en as service_title_en, s.category_gu, s.sla_days,
               (SELECT COUNT(*) FROM documents d WHERE d.application_id = a.id) as doc_count
        FROM applications a
        JOIN services s ON a.service_id = s.id
        WHERE $whereSql
        ORDER BY 
            CASE WHEN a.priority = 'senior_citizen' THEN 0 WHEN a.priority = 'urgent' THEN 1 ELSE 2 END ASC,
            a.id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    // Summary statistics for badges
    $statsSql = "
        SELECT 
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN status = 'approved' AND date(decision_date) = date('now') THEN 1 END) as today_approved,
            COUNT(CASE WHEN status = 'rejected' AND date(decision_date) = date('now') THEN 1 END) as today_rejected,
            COUNT(CASE WHEN date(created_at) = date('now') THEN 1 END) as today_total,
            COUNT(*) as grand_total
        FROM applications
    ";
    $stats = $pdo->query($statsSql)->fetch();

    sendJsonResponse([
        'success' => true,
        'count' => count($items),
        'stats' => $stats,
        'applications' => $items
    ]);

} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
}
