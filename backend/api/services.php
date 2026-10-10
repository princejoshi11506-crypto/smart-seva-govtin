<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: Get Government Services Catalog & Document Checklist
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

try {
    $pdo = Database::getConnection();
    
    $serviceId = isset($_GET['id']) ? (int)$_GET['id'] : null;
    $category = isset($_GET['category']) ? trim($_GET['category']) : null;

function enrichDocChecklist(array $docs): array {
    foreach ($docs as &$d) {
        if (empty($d['category_code'])) {
            $upper = strtoupper(($d['name_en'] ?? '') . ' ' . ($d['name_gu'] ?? ''));
            if (strpos($upper, 'POI') !== false || strpos($upper, 'IDENTITY') !== false) {
                $d['category_code'] = 'identity_proof';
            } elseif (strpos($upper, 'POA') !== false || strpos($upper, 'ADDRESS') !== false || strpos($upper, 'સરનામા') !== false) {
                $d['category_code'] = 'address_proof';
            } elseif (strpos($upper, 'INCOME') !== false || strpos($upper, 'આવક') !== false) {
                $d['category_code'] = 'income_cert';
            } elseif (strpos($upper, 'CASTE') !== false || strpos($upper, 'જાતિ') !== false) {
                $d['category_code'] = 'caste_cert';
            } elseif (strpos($upper, 'DOB') !== false || strpos($upper, 'BIRTH') !== false || strpos($upper, 'જન્મ') !== false) {
                $d['category_code'] = 'birth_cert';
            } elseif (strpos($upper, 'LC') !== false || strpos($upper, 'LEAVING') !== false || strpos($upper, 'શાળા') !== false) {
                $d['category_code'] = 'school_lc';
            } elseif (strpos($upper, 'PHOTO') !== false || strpos($upper, 'ફોટો') !== false) {
                $d['category_code'] = 'photo';
            } else {
                $d['category_code'] = 'other';
            }
        }
    }
    return $docs;
}

if ($serviceId) {
    $stmt = $pdo->prepare("SELECT * FROM services WHERE id = :id AND is_active = 1");
    $stmt->execute([':id' => $serviceId]);
    $service = $stmt->fetch();

    if (!$service) {
        sendJsonResponse(['success' => false, 'error' => 'સેવા ઉપલબ્ધ નથી (Service not found)'], 404);
    }

    $service['required_docs'] = enrichDocChecklist(json_decode($service['required_docs_json'], true) ?: []);
    $service['form_fields'] = json_decode($service['form_fields_json'], true) ?: [];
    unset($service['required_docs_json'], $service['form_fields_json']);

    sendJsonResponse(['success' => true, 'service' => $service]);
}

$sql = "SELECT id, code, category_gu, category_en, title_gu, title_en, description_gu, description_en, icon, fee, sla_days, required_docs_json, form_fields_json FROM services WHERE is_active = 1 ORDER BY id ASC";
$stmt = $pdo->query($sql);
$services = $stmt->fetchAll();

foreach ($services as &$srv) {
    $srv['required_docs'] = enrichDocChecklist(json_decode($srv['required_docs_json'], true) ?: []);
    $srv['form_fields'] = json_decode($srv['form_fields_json'], true) ?: [];
    unset($srv['required_docs_json'], $srv['form_fields_json']);
}

    sendJsonResponse([
        'success' => true,
        'count' => count($services),
        'services' => $services
    ]);

} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
}
