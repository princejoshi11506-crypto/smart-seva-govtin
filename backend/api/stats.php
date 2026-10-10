<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * API: System Analytics & Taluka Kiosk Live Statistics
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

try {
    $pdo = Database::getConnection();

    // Summary counts
    $stats = $pdo->query("
        SELECT 
            COUNT(*) as total_applications,
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_queue,
            COUNT(CASE WHEN status = 'approved' THEN 1 END) as total_approved,
            COUNT(CASE WHEN status = 'rejected' THEN 1 END) as total_rejected,
            COUNT(CASE WHEN status = 'send_back' THEN 1 END) as total_send_back,
            COUNT(CASE WHEN date(created_at) = date('now') THEN 1 END) as today_registered,
            COUNT(CASE WHEN status = 'approved' AND date(decision_date) = date('now') THEN 1 END) as today_approved
        FROM applications
    ")->fetch();

    // Grouped by services
    $servicesStats = $pdo->query("
        SELECT s.id, s.title_gu, s.title_en, s.category_gu, COUNT(a.id) as count
        FROM services s
        LEFT JOIN applications a ON s.id = a.service_id
        GROUP BY s.id
        ORDER BY count DESC
    ")->fetchAll();

    // Recent activity log
    $recentActivity = $pdo->query("
        SELECT a.urn, a.citizen_name_gu, a.status, s.title_gu as service_title_gu, a.created_at
        FROM applications a
        JOIN services s ON a.service_id = s.id
        ORDER BY a.id DESC
        LIMIT 5
    ")->fetchAll();

    sendJsonResponse([
        'success' => true,
        'taluka_center' => 'તાલુકા સેવા સદન - સાણંદ (અમદાવાદ જિલ્લો)',
        'timestamp' => date('d-m-Y H:i:s'),
        'summary' => $stats,
        'by_service' => $servicesStats,
        'recent_activity' => $recentActivity
    ]);

} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
}
