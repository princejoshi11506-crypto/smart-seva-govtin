<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Smart Seva AI - Digital Government Services Assistance Engine
 * Multilingual (Gujarati, Hindi, English) with Real AI API & Grounded Expert Engine
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/sms_provider.php';

loadEnv();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$pdo = Database::getConnection();
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

/**
 * Safe server-side diagnostic logging without storing sensitive citizen PII
 */
function logAiDiagnostic(string $level, string $message, array $context = []): void {
    try {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $logFile = $logDir . '/ai_diagnostic.log';
        $timestamp = date('Y-m-d H:i:s');
        $safeContext = json_encode($context, JSON_UNESCAPED_UNICODE);
        $entry = "[{$timestamp}] [{$level}] {$message} | {$safeContext}\n";
        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    } catch (\Throwable $e) {
        // non-blocking
    }
}

/**
 * Send JSON response and exit
 */
function sendAiJson(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Support preflight / OPTIONS
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    sendAiJson(['success' => true]);
}

// Rate limiting: 40 requests per 10 minutes per IP
function checkAiRateLimit(PDO $pdo, string $ip): bool {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM otp_rate_limits 
            WHERE identifier = :ident AND action = 'ai_chat' 
            AND requested_at >= datetime('now', '-10 minutes', 'localtime')
        ");
        $stmt->execute([':ident' => "ip:$ip"]);
        $count = (int)$stmt->fetchColumn();
        return $count < 40;
    } catch (\Throwable $e) {
        return true;
    }
}

function recordAiRateLimit(PDO $pdo, string $ip): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO otp_rate_limits (identifier, action, requested_at)
            VALUES (:ident, 'ai_chat', datetime('now', 'localtime'))
        ");
        $stmt->execute([':ident' => "ip:$ip"]);
    } catch (\Throwable $e) {
        // non-blocking
    }
}

if (!checkAiRateLimit($pdo, $clientIp)) {
    logAiDiagnostic('WARNING', 'Rate limit exceeded', ['ip' => $clientIp]);
    sendAiJson([
        'success' => false,
        'error_code' => 'RATE_LIMIT_EXCEEDED',
        'error' => 'પ્રશ્ન પૂછવાની મર્યાદા ઓળંગાઈ ગઈ છે. કૃપા કરીને થોડીવાર પછી પ્રયાસ કરો. (Rate limit exceeded. Please wait a moment.)',
        'reply' => "તમે થોડા સમયમાં વધુ પડતા પ્રશ્નો પૂછ્યા છે. સુરક્ષા ખાતર કૃપા કરીને થોડી મિનિટો પછી ફરી પ્રયાસ કરો. 😊\n\nYou have reached the chat limit. Please try again after a few minutes."
    ], 429);
}

// Handle GET for health/capabilities or POST for chat
$action = $_GET['action'] ?? $_POST['action'] ?? 'chat';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'status') {
    $geminiKey = env('GEMINI_API_KEY') ?: env('AI_API_KEY');
    $openaiKey = env('OPENAI_API_KEY');
    $providerSetting = env('AI_PROVIDER', 'auto');
    $hasKey = !empty($geminiKey) || !empty($openaiKey);

    sendAiJson([
        'success' => true,
        'assistant_name' => 'Smart Seva AI',
        'tagline' => 'તમારી સમસ્યા, અમારું સ્માર્ટ સમાધાન',
        'status' => 'online',
        'ai_provider' => $providerSetting,
        'has_api_key' => $hasKey,
        'active_engine' => $hasKey ? ($geminiKey ? 'gemini' : 'openai') : 'kiosk_knowledge_engine',
        'supported_languages' => ['gu', 'hi', 'en'],
        'voice_supported' => true
    ]);
}

// Read and decode input
$rawBody = file_get_contents('php://input');
$inputData = json_decode($rawBody, true) ?: $_POST;

$userMessage = trim((string)($inputData['message'] ?? ''));
$clientLang = trim((string)($inputData['language'] ?? 'auto')); // gu, hi, en, auto
$conversationHistory = is_array($inputData['history'] ?? null) ? $inputData['history'] : [];
$currentPage = trim((string)($inputData['current_page'] ?? 'index.html'));

if (empty($userMessage)) {
    sendAiJson([
        'success' => false,
        'error_code' => 'EMPTY_MESSAGE',
        'error' => 'કૃપા કરીને તમારો પ્રશ્ન અથવા સમસ્યા લખો. (Please enter your message.)'
    ], 400);
}

if (mb_strlen($userMessage) > 1000) {
    $userMessage = mb_substr($userMessage, 0, 1000);
}

// Record hit for rate limiter
recordAiRateLimit($pdo, $clientIp);

// Mask any raw 12-digit Aadhaar or 6-digit OTP from logs & external LLM
function sanitizeUserQuery(string $text): string {
    $text = preg_replace('/\b\d{4}\s?\d{4}\s?\d{4}\b/', 'XXXX-XXXX-XXXX', $text);
    $text = preg_replace('/\b(otp|કોડ|ઓટીપી)\s*[:=]?\s*\d{6}\b/i', '$1: XXXXXX', $text);
    return trim($text);
}

$sanitizedUserMessage = sanitizeUserQuery($userMessage);

/**
 * Detect Language (Gujarati, Hindi, or English)
 */
function detectLanguage(string $text, string $hint = 'auto'): string {
    if (in_array($hint, ['gu', 'hi', 'en'], true)) {
        return $hint;
    }
    // Gujarati Unicode block: 0A80 - 0AFF
    if (preg_match('/[\x{0A80}-\x{0AFF}]/u', $text)) {
        return 'gu';
    }
    // Devanagari (Hindi) Unicode block: 0900 - 097F
    if (preg_match('/[\x{0900}-\x{097F}]/u', $text)) {
        return 'hi';
    }
    return 'en';
}

$detectedLang = detectLanguage($userMessage, $clientLang);

// Log incoming request diagnostics (PII safe: length, detected language, and IP)
logAiDiagnostic('INFO', 'AI request received', [
    'lang' => $detectedLang,
    'length' => mb_strlen($userMessage),
    'ip' => $clientIp
]);

/**
 * Fetch Live Government Services Catalog from Database
 */
function getServicesCatalog(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT id, code, category_gu, category_en, title_gu, title_en, description_gu, description_en, fee, sla_days, required_docs_json FROM services WHERE is_active = 1 ORDER BY id ASC");
        $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($services as &$s) {
            $s['required_docs'] = json_decode($s['required_docs_json'] ?? '[]', true) ?: [];
            unset($s['required_docs_json']);
        }
        return $services;
    } catch (\Throwable $e) {
        return [];
    }
}

$catalog = getServicesCatalog($pdo);

/**
 * Real-time Application Tracking Lookup if user provides a URN or Mobile
 */
function lookupApplicationLive(PDO $pdo, string $message): ?array {
    // 1. Look for Ayushman URN (AYU-GUJ-...)
    if (preg_match('/(AYU-GUJ-\d{8}-\d{6})/i', $message, $m)) {
        $urn = strtoupper($m[1]);
        $stmt = $pdo->prepare("SELECT * FROM ayushman_applications WHERE UPPER(ref_no) = :urn LIMIT 1");
        $stmt->execute([':urn' => $urn]);
        $app = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($app) {
            return [
                'type' => 'ayushman',
                'urn' => $app['ref_no'],
                'applicant_name' => $app['applicant_name'],
                'status' => $app['status'],
                'created_at' => $app['created_at'],
                'official_ref_no' => $app['official_ref_no'],
                'service_title' => 'આયુષ્માન ભારત (PM-JAY) કાર્ડ સહાય'
            ];
        }
    }

    // 2. Look for General Kiosk URN (GUJ-TSS-... or GUJ-...)
    if (preg_match('/(GUJ-[A-Z0-9-]+)/i', $message, $m)) {
        $urn = strtoupper($m[1]);
        $stmt = $pdo->prepare("
            SELECT a.*, s.title_gu, s.title_en 
            FROM applications a 
            LEFT JOIN services s ON a.service_id = s.id 
            WHERE UPPER(a.urn) = :urn LIMIT 1
        ");
        $stmt->execute([':urn' => $urn]);
        $app = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($app) {
            return [
                'type' => 'kiosk',
                'urn' => $app['urn'],
                'applicant_name' => $app['citizen_name_gu'] ?: $app['citizen_name_en'],
                'status' => $app['status'],
                'created_at' => $app['created_at'],
                'decision_date' => $app['decision_date'],
                'rejection_reason' => $app['rejection_reason_gu'] ?: $app['rejection_reason_en'],
                'operator_remarks' => $app['operator_remarks'],
                'service_title' => $app['title_gu'] ?: $app['title_en']
            ];
        }
    }

    // 3. Look for 10-digit mobile number specifically asking about status
    if (preg_match('/\b([6-9]\d{9})\b/', $message, $m) && preg_match('/(સ્ટેટસ|status|ટ્રેક|track|ચેક|check|અરજી|application)/i', $message)) {
        $mob = $m[1];
        // Check kiosk
        $stmt = $pdo->prepare("
            SELECT a.*, s.title_gu, s.title_en 
            FROM applications a 
            LEFT JOIN services s ON a.service_id = s.id 
            WHERE a.mobile = :mob ORDER BY a.id DESC LIMIT 1
        ");
        $stmt->execute([':mob' => $mob]);
        $app = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($app) {
            return [
                'type' => 'kiosk',
                'urn' => $app['urn'],
                'applicant_name' => $app['citizen_name_gu'] ?: $app['citizen_name_en'],
                'status' => $app['status'],
                'created_at' => $app['created_at'],
                'rejection_reason' => $app['rejection_reason_gu'],
                'service_title' => $app['title_gu']
            ];
        }

        // Check ayushman
        $stmtAyu = $pdo->prepare("SELECT * FROM ayushman_applications WHERE mobile = :mob ORDER BY id DESC LIMIT 1");
        $stmtAyu->execute([':mob' => $mob]);
        $appAyu = $stmtAyu->fetch(PDO::FETCH_ASSOC);
        if ($appAyu) {
            return [
                'type' => 'ayushman',
                'urn' => $appAyu['ref_no'],
                'applicant_name' => $appAyu['applicant_name'],
                'status' => $appAyu['status'],
                'created_at' => $appAyu['created_at'],
                'service_title' => 'આયુષ્માન ભારત (PM-JAY) કાર્ડ સહાય'
            ];
        }
    }

    return null;
}

$trackedApp = lookupApplicationLive($pdo, $userMessage);

/**
 * Standardized Action Item Factory
 */
function buildAiAction(string $type, string $label, array $payload = []): array {
    $actionTypeMap = [
        'START_APPLICATION' => 'open_service',
        'VIEW_CHECKLIST' => 'view_docs',
        'TRACK_APPLICATION' => 'open_url',
        'AYUSHMAN_SERVICES' => 'open_url',
        'TALK_OPERATOR' => 'operator_contact'
    ];
    return [
        'type' => $type,
        'action_type' => $actionTypeMap[$type] ?? 'open_url',
        'title' => $label,
        'label' => $label,
        'service_code' => $payload['service_code'] ?? null,
        'url' => $payload['url'] ?? null,
        'payload' => $payload
    ];
}

/**
 * Intelligent Offline Domain Expert Engine
 * Delivers grounded, step-by-step guidance, document checklists, and interactive action buttons.
 */
function generateExpertResponse(string $query, string $lang, array $catalog, ?array $trackedApp): array {
    $qLower = mb_strtolower($query);

    // 1. Live Tracking Result Explained (When a specific URN or Mobile was found)
    if ($trackedApp) {
        $st = $trackedApp['status'];
        $urn = $trackedApp['urn'];
        $name = $trackedApp['applicant_name'];
        $srv = $trackedApp['service_title'];

        $statusTextMap = [
            'pending' => ['gu' => 'ચકાસણી હેઠળ પેન્ડિંગ છે (Pending Verification)', 'hi' => 'सत्यापन प्रक्रिया में लंबित है', 'en' => 'Under Verification (Pending)'],
            'submitted' => ['gu' => 'સફળતાપૂર્વક સબમિટ થયેલ છે (Submitted)', 'hi' => 'सफलतापूर्वक जमा हो चुका है', 'en' => 'Successfully Submitted'],
            'awaiting_doc_verification' => ['gu' => 'ઓપરેટર દ્વારા દસ્તાવેજ ચકાસણી ચાલુ છે', 'hi' => 'દસ્તાવેઝ सत्यापन प्रक्रियाधीन है', 'en' => 'Awaiting Document Verification'],
            'under_operator_review' => ['gu' => 'ઓપરેટર સમીક્ષા હેઠળ છે', 'hi' => 'ऑपरेटर समीक्षा में है', 'en' => 'Under Operator Review'],
            'forwarded_to_authorized_channel' => ['gu' => 'સત્તાવાર સરકારી ચેનલમાં મોકલાયેલ છે', 'hi' => 'आधिकारिक चैनल को भेजा गया है', 'en' => 'Forwarded to Official Channel'],
            'approved' => ['gu' => 'મંજૂર થયેલ છે! આપનું પ્રમાણપત્ર / કાર્ડ તૈયાર છે. 🎉', 'hi' => 'स्वीकृत हो चुका है! प्रमाण पत्र तैयार है। 🎉', 'en' => 'Approved! Your certificate/card is ready. 🎉'],
            'rejected' => ['gu' => 'અરજી નામંજૂર (Rejected) થયેલ છે.', 'hi' => 'आवेदन अस्वीकृत (Rejected) किया गया है।', 'en' => 'Application Rejected.'],
            'additional_docs_required' => ['gu' => 'વધારાના દસ્તાવેજો અપલોડ કરવા જરૂરી છે.', 'hi' => 'अतिरिक्त दस्तावेज़ अपलोड करना आवश्यक है।', 'en' => 'Additional Documents Required.']
        ];

        $stText = $statusTextMap[$st][$lang] ?? $statusTextMap[$st]['gu'] ?? $st;

        if ($lang === 'gu') {
            $reply = "🔍 **અરજી સ્થિતિ રિપોર્ટ:**\n\n";
            $reply .= "• **સંદર્ભ ક્રમાંક (URN):** `{$urn}`\n";
            $reply .= "• **અરજદારનું નામ:** {$name}\n";
            $reply .= "• **સેવા:** {$srv}\n";
            $reply .= "• **હાલનું સ્ટેટસ:** **{$stText}**\n\n";

            if ($st === 'rejected' && !empty($trackedApp['rejection_reason'])) {
                $reply .= "⚠️ **નામંજૂર થવાનું કારણ:** {$trackedApp['rejection_reason']}\n";
                $reply .= "**આગળનું પગલું:** આપ જરૂરી સાચા દસ્તાવેજો સાથે નવી સુધારેલી અરજી સબમિટ કરી શકો છો અથવા કચેરીના કાઉન્ટર ઓપરેટરનો સંપર્ક કરી શકો છો.\n";
            } elseif ($st === 'approved') {
                $reply .= "✅ આપનું પ્રમાણપત્ર/કાર્ડ સફળતાપૂર્વક માન્ય થયેલ છે. આપ નીચેના બટન પર ક્લિક કરીને વિગતો ડાઉનલોડ અથવા પ્રિન્ટ કરી શકો છો.\n";
            } else {
                $reply .= "ℹ️ આપની અરજી સામાન્ય રીતે ૨ થી ૩ દિવસમાં પૂર્ણ થઈ જશે. કોઈ વધારાની વિગતની જરૂર હશે તો SMS દ્વારા જાણ કરવામાં આવશે.\n";
            }
        } elseif ($lang === 'hi') {
            $reply = "🔍 **आवेदन स्थिति रिपोर्ट:**\n\n";
            $reply .= "• **संदर्भ संख्या (URN):** `{$urn}`\n";
            $reply .= "• **आवेदक का नाम:** {$name}\n";
            $reply .= "• **सेवा:** {$srv}\n";
            $reply .= "• **वर्तमान स्थिति:** **{$stText}**\n\n";
            if ($st === 'rejected' && !empty($trackedApp['rejection_reason'])) {
                $reply .= "⚠️ **अस्वीकृति का कारण:** {$trackedApp['rejection_reason']}\n";
            }
        } else {
            $reply = "🔍 **Application Tracking Summary:**\n\n";
            $reply .= "• **Reference Number (URN):** `{$urn}`\n";
            $reply .= "• **Applicant Name:** {$name}\n";
            $reply .= "• **Service:** {$srv}\n";
            $reply .= "• **Current Status:** **{$stText}**\n\n";
            if ($st === 'rejected' && !empty($trackedApp['rejection_reason'])) {
                $reply .= "⚠️ **Reason for Rejection:** {$trackedApp['rejection_reason']}\n";
            }
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('TRACK_APPLICATION', $lang === 'gu' ? '🔍 સંપૂર્ણ ટ્રેકિંગ પેજ જુઓ' : ($lang === 'hi' ? '🔍 पूरा ट्रैकिंग पेज देखें' : '🔍 View Full Tracking Page'), [
                    'urn' => $urn,
                    'url' => 'track.html?urn=' . urlencode($urn)
                ])
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'બીજી કોઈ અરજી ચેક કરવી છે?' : ($lang === 'hi' ? 'क्या अन्य आवेदन देखना है?' : 'Check another application?'),
                $lang === 'gu' ? 'નવી સેવા માટે અરજી કરવી છે?' : ($lang === 'hi' ? 'नई सेवा के लिए आवेदन करना है?' : 'Apply for a new service?')
            ]
        ];
    }

    // 2. Income Certificate Specific Documents Query (મારે આવકના દાખલા માટે કયા ડોક્યુમેન્ટ જોઈએ?)
    if (preg_match('/(આવક|income|aavak)/iu', $qLower) && preg_match('/(ડોક્યુમેન્ટ|દસ્તાવેજ|કાગળ|પુરાવા|કાગળો|documents?|proofs?|require)/iu', $qLower)) {
        if ($lang === 'gu') {
            $reply = "📋 **આવકના દાખલા (Income Certificate) માટે જરૂરી આધાર-પુરાવાની યાદી:**\n\n";
            $reply .= "મામલતદાર કચેરીના નિયમ મુજબ નીચે દર્શાવેલ ૪ અસલ દસ્તાવેજો રજૂ કરવાના રહેશે:\n\n";
            $reply .= "1️⃣ **આવકનો પુરાવો (કોઈપણ એક):**\n";
            $reply .= "   • તલાટી મંત્રીનો આવક અંગેનો પંચનામા રિપોર્ટ\n";
            $reply .= "   • નોકરી કરતા હોય તો છેલ્લા ૩ માસની પગાર સ્લિપ (Salary Slip) અથવા ફોર્મ-૧૬\n";
            $reply .= "   • આવકવેરા રિટર્ન (ITR) ની નકલ\n\n";
            $reply .= "2️⃣ **રહેઠાણનો પુરાવો:**\n";
            $reply .= "   • વીજળી બિલ (લાઇટ બિલ - છેલ્લા ૩ માસનું) અથવા મ્યુનિસિપલ/પંચાયત વેરા પહોંચ\n\n";
            $reply .= "3️⃣ **ઓળખનો પુરાવો & કુટુંબ વિગત:**\n";
            $reply .= "   • અસલ રેશન કાર્ડની નકલ\n";
            $reply .= "   • અરજદારનું આધાર કાર્ડ અથવા ચૂંટણી ઓળખપત્ર (Voter ID)\n\n";
            $reply .= "💰 **સરકારી ફી:** **₹ ૨૦.૦૦** | ⏱️ **નિકાલ સમય:** **૩ દિવસ**\n\n";
            $reply .= "તમારી પાસે આ પુરાવા ઉપલબ્ધ હોય તો નીચે આપેલ બટનથી અરજી શરૂ કરી શકો છો.";
        } elseif ($lang === 'hi') {
            $reply = "📋 **आय प्रमाण पत्र (Income Certificate) हेतु आवश्यक दस्तावेज़:**\n\n";
            $reply .= "1️⃣ **आय का प्रमाण:** तलाटी पंचनामा रिपोर्ट / वेतन पर्ची (Salary Slip) / ITR कॉपी\n";
            $reply .= "2️⃣ **निवास का प्रमाण:** बिजली बिल (Electricity Bill) अथवा गृह कर रसीद\n";
            $reply .= "3️⃣ **पहचान एवं परिवार विवरण:** राशन कार्ड और आवेदक का आधार कार्ड\n";
            $reply .= "💰 **सरकारी शुल्क:** ₹ २०.०० | ⏱️ **समय:** ३ कार्य दिवस";
        } else {
            $reply = "📋 **Required Supporting Documents for Income Certificate:**\n\n";
            $reply .= "As per Revenue Department norms, prepare the following verified proofs:\n\n";
            $reply .= "1️⃣ **Proof of Income (Any One):**\n";
            $reply .= "   • Talati Mantri Income Inquiry Panchnama Report\n";
            $reply .= "   • Latest 3 Months Salary Slip or Form-16 (for salaried persons)\n";
            $reply .= "   • Income Tax Return (ITR) Acknowledgement copy\n\n";
            $reply .= "2️⃣ **Proof of Residence:**\n";
            $reply .= "   • Electricity Bill (last 3 months) or Municipal Property Tax receipt\n\n";
            $reply .= "3️⃣ **Identity & Family Details:**\n";
            $reply .= "   • Original Ration Card copy\n";
            $reply .= "   • Applicant's Aadhaar Card or Voter ID\n\n";
            $reply .= "💰 **Govt Fee:** **₹ 20.00** | ⏱️ **Disposal SLA:** **3 Working Days**";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('START_APPLICATION', $lang === 'gu' ? '📝 આવક દાખલાની અરજી શરૂ કરો' : ($lang === 'hi' ? '📝 आवेदन प्रारंभ करें' : '📝 Start Income Application'), [
                    'service_code' => 'REV_INCOME_CERT'
                ]),
                buildAiAction('VIEW_CHECKLIST', $lang === 'gu' ? '📋 ચેકલિસ્ટ તપાસો' : ($lang === 'hi' ? '📋 दस्तावेज़ सूची' : '📋 View Checklist'), [
                    'service_code' => 'REV_INCOME_CERT'
                ])
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'તલાટીનો આવક રિપોર્ટ ક્યાંથી કઢાવવો?' : 'Where to obtain Talati report?',
                $lang === 'gu' ? 'દાખલો કેટલા વર્ષ માન્ય રહેશે?' : 'Validity period of certificate?'
            ]
        ];
    }

    // 3. Income Certificate General Application (મારે આવકનો દાખલો કઢાવવો છે.)
    if (preg_match('/(આવક|income|aavak|aavakno dakhlo|દાખલો.*આવક|आय प्रमाण)/iu', $qLower)) {
        if ($lang === 'gu') {
            $reply = "📄 **આવકનો દાખલો (Income Certificate) કઢાવવા માટેની સત્તાવાર પ્રક્રિયા:**\n\n";
            $reply .= "તાલુકા મામલતદાર કચેરી દ્વારા આવકનો દાખલો મેળવવા માટે નીચે મુજબનાં સરળ પગલાં અનુસરો:\n\n";
            $reply .= "1️⃣ **જરૂરી મુખ્ય દસ્તાવેજો:**\n";
            $reply .= "   • તલાટી મંત્રીનો આવક પંચનામા રિપોર્ટ / પગાર સ્લિપ / ફોર્મ-૧૬\n";
            $reply .= "   • રેશન કાર્ડની નકલ\n";
            $reply .= "   • વીજળી બિલ (લાઇટ બિલ) અથવા વેરા પહોંચ\n";
            $reply .= "   • અરજદારનું ચૂંટણી કાર્ડ / આધાર કાર્ડ\n\n";
            $reply .= "2️⃣ **સરકારી ફી & સમય મર્યાદા:**\n";
            $reply .= "   • સરકારી ફી: **₹ ૨૦.૦૦**\n";
            $reply .= "   • નિકાલ સમય (Citizen SLA): **૩ કામકાજી દિવસ**\n\n";
            $reply .= "3️⃣ **ઓનલાઇન અરજી:** નીચે આપેલ **'અરજી શરૂ કરો'** બટન દબાવી આપની વિગત ભરો અને અસલ પુરાવાનો ફોટો સ્કેન કરો.";
        } elseif ($lang === 'hi') {
            $reply = "📄 **आय प्रमाण पत्र (Income Certificate) आवेदन प्रक्रिया:**\n\n";
            $reply .= "मामलतदार कार्यालय से आय प्रमाण पत्र प्राप्त करने हेतु आवश्यक विवरण:\n\n";
            $reply .= "1️⃣ **आवश्यक दस्तावेज़:** तलाटी पंचनामा रिपोर्ट / वेतन पर्ची, राशन कार्ड, बिजली बिल एवं आधार कार्ड।\n";
            $reply .= "2️⃣ **शुल्क एवं समय:** ₹ २०.०० | ३ कार्य दिवस।\n";
            $reply .= "3️⃣ **आवेदन:** नीचे दिए गए बटन पर क्लिक करके सीधे आवेदन प्रारंभ करें।";
        } else {
            $reply = "📄 **Family Income Certificate Application Guidance:**\n\n";
            $reply .= "Follow these simple steps to obtain your official Mamlatdar Income Certificate:\n\n";
            $reply .= "1️⃣ **Mandatory Supporting Proofs:**\n";
            $reply .= "   • Talati Mantri Income Inquiry Report / Salary Slip / Form-16\n";
            $reply .= "   • Ration Card copy\n";
            $reply .= "   • Recent Electricity Bill or Municipal Tax receipt\n";
            $reply .= "   • Applicant Aadhaar Card / Voter ID\n\n";
            $reply .= "2️⃣ **Govt Fee & Processing Timeline:**\n";
            $reply .= "   • Govt Fee: **₹ 20.00**\n";
            $reply .= "   • Citizen SLA Timeline: **3 Working Days**\n\n";
            $reply .= "3️⃣ **Next Action:** Click the **'Start Application'** button below to open the form and scan your documents.";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('START_APPLICATION', $lang === 'gu' ? '📝 અરજી શરૂ કરો (Income Certificate)' : ($lang === 'hi' ? '📝 आवेदन प्रारंभ करें' : '📝 Start Application'), [
                    'service_code' => 'REV_INCOME_CERT'
                ]),
                buildAiAction('VIEW_CHECKLIST', $lang === 'gu' ? '📋 દસ્તાવેજ યાદી તપાસો' : ($lang === 'hi' ? '📋 दस्तावेज़ सूची' : '📋 View Checklist'), [
                    'service_code' => 'REV_INCOME_CERT'
                ])
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'તલાટીનો આવક રિપોર્ટ ક્યાંથી મળે?' : 'Where do I get Talati report?',
                $lang === 'gu' ? 'દાખલાની માન્યતા કેટલા વર્ષ રહે છે?' : 'What is certificate validity?'
            ]
        ];
    }

    // 4. General Application Tracking Guidance (How can I track my application? / અરજી સ્ટેટસ કેવી રીતે ચેક કરવું?)
    if (preg_match('/(ટ્રેક|track|સ્ટેટસ|status|ચેક કર|કઈ રીતે ચેક|how to track|how can i track|check.*application|status.*check)/iu', $qLower)) {
        if ($lang === 'gu') {
            $reply = "🔍 **અરજી સ્થિતિ ટ્રેક (Application Tracking) કરવાની પદ્ધતિ:**\n\n";
            $reply .= "આપ નીચે મુજબનાં ૩ સરળ પગલાંમાં અરજીનું લાઈવ સ્ટેટસ જાણી શકો છો:\n\n";
            $reply .= "1️⃣ **સંદર્ભ નંબર મેળવો:**\n";
            $reply .= "   • આપની સ્વીકૃતિ પાવતી (Acknowledgement Slip) પર દર્શાવેલ **૧૫-અંકનો URN** (દા.ત. `GUJ-TSS-2026-XXXXXX` અથવા `AYU-GUJ-...`) અથવા આપનો રજિસ્ટર્ડ ૧૦-અંકનો મોબાઈલ નંબર સાથે રાખો.\n\n";
            $reply .= "2️⃣ **ટ્રેકિંગ સિસ્ટમ:**\n";
            $reply .= "   • નીચે આપેલ **'અરજી ટ્રેક કરો'** બટન પર ક્લિક કરો અથવા પોર્ટલના **'અરજી સ્થિતિ ટ્રેકિંગ'** પેજ પર જાઓ.\n\n";
            $reply .= "3️⃣ **લાઈવ ટાઈમલાઈન:**\n";
            $reply .= "   • અરજી સબમિશન ➔ ઓપરેટર ચકાસણી ➔ મામલતદાર મંજૂરી ➔ ડિજિટલ સર્ટિફિકેટ.";
        } elseif ($lang === 'hi') {
            $reply = "🔍 **आवेदन स्थिति (Application Status) ट्रैक करने की प्रक्रिया:**\n\n";
            $reply .= "आप ३ सरल चरणों में अपने आवेदन की स्थिति जान सकते हैं:\n\n";
            $reply .= "1️⃣ अपनी पावती पर्ची से **URN नंबर** (उदा. `GUJ-TSS-2026-XXXXXX`) अथवा पंजीकृत मोबाइल नंबर दर्ज करें।\n";
            $reply .= "2️⃣ नीचे दिए गए **'आवेदन ट्रैक करें'** बटन पर क्लिक करें।\n";
            $reply .= "3️⃣ सत्यापन से लेकर प्रमाण पत्र जारी होने तक की 4-चरणीय लाइव टाइमलाइन देखें।";
        } else {
            $reply = "🔍 **How to Track Your Application Status:**\n\n";
            $reply .= "You can check the real-time status of your government application in 3 simple steps:\n\n";
            $reply .= "1️⃣ **Find Your URN or Mobile:**\n";
            $reply .= "   • Locate your 15-digit Application Reference Number (URN) e.g., `GUJ-TSS-2026-XXXXXX` or `AYU-GUJ-...` on your acknowledgement slip, or use your 10-digit registered mobile number.\n\n";
            $reply .= "2️⃣ **Open Tracking Console:**\n";
            $reply .= "   • Click the **'Track Application'** button below or visit the portal Tracking page.\n\n";
            $reply .= "3️⃣ **Live Milestone Timeline:**\n";
            $reply .= "   • View the 4 progress stages: Kiosk Submission ➔ Desk Operator Review ➔ Competent Authority (Mamlatdar) Approval ➔ Digital Certificate Ready.";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('TRACK_APPLICATION', $lang === 'gu' ? '🔍 અરજી ટ્રેક કરો' : ($lang === 'hi' ? '🔍 आवेदन ट्रैक करें' : '🔍 Track Application Now'), [
                    'url' => 'track.html'
                ]),
                buildAiAction('TALK_OPERATOR', $lang === 'gu' ? '📞 સહાયતા ડેસ્ક' : '📞 Contact Helpdesk')
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'URN નંબર ક્યાંથી મળે?' : 'Where do I find my URN?',
                $lang === 'gu' ? 'અરજી રિજેક્ટ થાય તો શું કરવું?' : 'What if my application is rejected?'
            ]
        ];
    }

    // 5. Application Rejection Help (મારી અરજી રિજેક્ટ થઈ ગઈ છે, હવે શું કરવું?)
    if (preg_match('/(રિજેક્ટ|reject|નામંજૂર|રદ|કેન્સલ|cancel|નામંજુર|गलती)/iu', $qLower)) {
        if ($lang === 'gu') {
            $reply = "⚠️ **અરજી નામંજૂર (Reject) થઈ હોય તો શું કરવું?**\n\n";
            $reply .= "સરકારી અરજી સામાન્ય રીતે નીચેના મુખ્ય કારણોસર નામંજૂર થતી હોય છે:\n\n";
            $reply .= "1. **દસ્તાવેજનો ફોટો ઝાંખો હોવો:** કેમેરા અથવા સ્કેનરમાંથી અપલોડ કરેલ કાગળ વંચાય તેવો ન હોવો.\n";
            $reply .= "2. **અધૂરો પુરાવો:** સરનામાનો અથવા આવકનો સત્તાવાર પુરાવો પૂરો ન હોવો.\n";
            $reply .= "3. **નામ/જન્મ તારીખમાં વિસંગતતા:** આધાર કાર્ડ અને અરજી ફોર્મમાં નામ અથવા વિગતો અલગ હોવી.\n\n";
            $reply .= "💡 **આગળનાં પગલાં (નિવારણ):**\n";
            $reply .= "• આપના URN સાથે **'અરજી ટ્રેકિંગ'** માં અધિકારીનો ચોક્કસ શેરો (Reason) વાંચો.\n";
            $reply .= "• સાચો અને સ્પષ્ટ પુરાવો જોડી સુધારેલી અરજી ફરીથી સબમિટ કરો.\n";
            $reply .= "• વધુ સહાય માટે તાલુકા સેવા સદનના કાઉન્ટર ઓપરેટરનો સંપર્ક કરો.";
        } elseif ($lang === 'hi') {
            $reply = "⚠️ **आवेदन अस्वीकृत (Reject) होने पर क्या करें?**\n\n";
            $reply .= "आवेदन अस्वीकृति के मुख्य कारण:\n";
            $reply .= "1. दस्तावेज़ की फोटो अस्पष्ट या पढ़ने योग्य न होना।\n";
            $reply .= "2. निवास अथवा आय का अधूरा प्रमाण पत्र।\n";
            $reply .= "3. आधार कार्ड और फॉर्म के नाम में भिन्नता।\n\n";
            $reply .= "💡 **समाधान:** ट्रैकिंग पेज पर अधिकारी का नोट देखें, सही दस्तावेज़ संलग्न करके पुनः आवेदन करें अथवा ऑपरेटर से संपर्क करें।";
        } else {
            $reply = "⚠️ **What to do if your application is rejected?**\n\n";
            $reply .= "Common reasons for application rejection include:\n\n";
            $reply .= "1. **Illegible Documents:** The scanned image was blurry, dark, or unreadable.\n";
            $reply .= "2. **Incomplete Proofs:** Address or income proof was outdated or missing authorized stamp.\n";
            $reply .= "3. **Demographic Mismatch:** Name or Date of Birth differed from Aadhaar database.\n\n";
            $reply .= "💡 **Action Steps:**\n";
            $reply .= "• Open Tracking to check the official reviewer's remarks.\n";
            $reply .= "• Re-apply with clean, verified original documents.\n";
            $reply .= "• Visit the Taluka Seva Sadan operator desk for counter assistance.";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('TRACK_APPLICATION', $lang === 'gu' ? '🔍 રિજેક્શન શેરો તપાસો (Track)' : ($lang === 'hi' ? '🔍 अस्वीकृति का कारण देखें' : '🔍 Check Rejection Details'), [
                    'url' => 'track.html'
                ]),
                buildAiAction('TALK_OPERATOR', $lang === 'gu' ? '📞 તાલુકા કચેરી હેલ્પલાઇન 1800-233-5500' : '📞 Helpline 1800-233-5500')
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'નવી અરજી કેવી રીતે કરવી?' : 'How to submit fresh application?',
                $lang === 'gu' ? 'ઓપરેટર સાથે રૂબરૂ મુલાકાત ક્યારે લેવાય?' : 'When can I meet the desk operator?'
            ]
        ];
    }

    // 6. Caste Certificate (જાતિનો દાખલો)
    if (preg_match('/(જાતિ|caste|jati|sebc|obc|ews|sc|st|દાખલો.*જાતિ|जाति प्रमाण)/iu', $qLower)) {
        if ($lang === 'gu') {
            $reply = "🪪 **જાતિનો દાખલો (Caste Certificate - SEBC/SC/ST/EWS):**\n\n";
            $reply .= "સરકારી શૈક્ષણિક અને અનામત હેતુ માટે જાતિનું પ્રમાણપત્ર મેળવવાની માહિતી:\n\n";
            $reply .= "1️⃣ **જરૂરી મુખ્ય દસ્તાવેજો:**\n";
            $reply .= "   • પિતા અથવા કાકાનું શાળા છોડ્યાનું પ્રમાણપત્ર (LC) - જેમાં જાતિ દર્શાવેલ હોય\n";
            $reply .= "   • અરજદારનું શાળા છોડ્યાનું પ્રમાણપત્ર (LC)\n";
            $reply .= "   • રેશન કાર્ડ અને રહેઠાણનો પુરાવો (લાઇટ બિલ)\n";
            $reply .= "   • આધાર કાર્ડની નકલ\n\n";
            $reply .= "2️⃣ **સરકારી ફી & નિકાલ સમય:**\n";
            $reply .= "   • સરકારી ફી: **₹ ૨૦.૦૦**\n";
            $reply .= "   • નિકાલ સમય (SLA): **૩ દિવસ**\n\n";
            $reply .= "3️⃣ **કેટેગરી:** SEBC (બક્ષીપંચ), SC, ST અથવા EWS માટે અરજી કરી શકાય છે.";
        } elseif ($lang === 'hi') {
            $reply = "🪪 **जाति प्रमाण पत्र (Caste Certificate) मार्गदर्शन:**\n\n";
            $reply .= "1️⃣ **आवश्यक दस्तावेज़:** पिता/चाचा का स्कूल LC, आवेदक का LC, राशन कार्ड एवं आधार कार्ड।\n";
            $reply .= "2️⃣ **शुल्क एवं समय:** ₹ २०.०० | ३ कार्य दिवस।";
        } else {
            $reply = "🪪 **Caste Certificate (SEBC / SC / ST / EWS) Guidance:**\n\n";
            $reply .= "1️⃣ **Mandatory Supporting Proofs:** Father/Uncle LC with caste, Applicant LC, Ration card, Aadhaar card.\n";
            $reply .= "2️⃣ **Fee & SLA:** ₹ 20.00 | 3 Working Days.";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('START_APPLICATION', $lang === 'gu' ? '📝 જાતિના દાખલા માટે અરજી કરો' : ($lang === 'hi' ? '📝 जाति प्रमाण पत्र आवेदन' : '📝 Apply for Caste Certificate'), [
                    'service_code' => 'CASTE_CERT'
                ]),
                buildAiAction('VIEW_CHECKLIST', $lang === 'gu' ? '📋 દસ્તાવેજ યાદી તપાસો' : '📋 View Checklist', [
                    'service_code' => 'CASTE_CERT'
                ])
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'નોન-ક્રીમીલેયર સર્ટીફિકેટ કેવી રીતે મેળવવું?' : 'How to get Non-Creamy Layer?'
            ]
        ];
    }

    // 7. Ayushman Bharat PM-JAY Card (આયુષ્માન કાર્ડ)
    if (preg_match('/(આયુષ્માન|ayushman|pmjay|pm-jay|ગોલ્ડન કાર્ડ|golden card|આરોગ્ય|health card)/iu', $qLower)) {
        if ($lang === 'gu') {
            $reply = "🏥 **આયુષ્માન ભારત (PM-JAY) કાર્ડ સહાય કેન્દ્ર:**\n\n";
            $reply .= "આયુષ્માન કાર્ડ હેઠળ વાર્ષિક **₹ ૫ થી ૧૦ લાખ સુધીની મફત હોસ્પિટલ સારવાર** મળે છે.\n\n";
            $reply .= "આપ આ કિઓસ્ક પરથી નીચેની સેવાઓ મેળવી શકો છો:\n";
            $reply .= "• કાર્ડમાં નામ, જન્મ તારીખ, લિંગ અથવા સરનામું સુધારવું\n";
            $reply .= "• આધાર લિંકિંગ અને e-KYC સહાય\n";
            $reply .= "• પરિવારના નવા સભ્ય ઉમેરવા\n";
            $reply .= "• કાર્ડ સ્થિતિ તપાસવી અથવા મંજૂર કાર્ડ ડાઉનલોડ કરવું\n\n";
            $reply .= "ℹ️ વાસ્તવિક કાર્ડ સુધારો ભારત સરકારના સત્તાવાર પોર્ટલ (beneficiary.nha.gov.in) દ્વારા જ થાય છે.";
        } elseif ($lang === 'hi') {
            $reply = "🏥 **आयुष्मान भारत PM-JAY कार्ड सहायता केंद्र:**\n\n";
            $reply .= "प्रति वर्ष ₹ 5 से 10 लाख तक का निःशुल्क उपचार कवरेज।\n";
            $reply .= "कियोस्क पर उपलब्ध सेवाएँ: नाम/पता सुधार, e-KYC एवं नया परिवार सदस्य जोड़ना।";
        } else {
            $reply = "🏥 **Ayushman Bharat PM-JAY Card Assistance:**\n\n";
            $reply .= "Get ₹ 5-10 Lakhs annual cashless medical healthcare coverage.\n";
            $reply .= "Services supported: Name/DOB/Gender/Address correction, Aadhaar e-KYC, and Status Tracking.";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('AYUSHMAN_SERVICES', $lang === 'gu' ? '🏥 આયુષ્માન પોર્ટલ ખોલો' : ($lang === 'hi' ? '🏥 आयुष्मान पोर्टल खोलें' : '🏥 Open Ayushman Portal'), [
                    'url' => 'ayushman.html',
                    'sub_service' => 'name_correction'
                ]),
                buildAiAction('AYUSHMAN_SERVICES', $lang === 'gu' ? '🏛️ સત્તાવાર NHA પોર્ટલ ↗' : '🏛️ Official NHA Portal ↗', [
                    'url' => 'https://beneficiary.nha.gov.in/'
                ])
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'આયુષ્માન કાર્ડ માટે કોણ પાત્ર છે?' : 'Who is eligible for PM-JAY?'
            ]
        ];
    }

    // 8. Aadhaar Services (નામ, સરનામું, જન્મ તારીખ, મોબાઈલ લિંક)
    if (preg_match('/(આધાર|aadhaar|adhar|સરનામું|address|મોબાઈલ.*લિંક|mobile link|નામ સુધાર|dob correction)/iu', $qLower)) {
        if (preg_match('/(સરનામ|address)/iu', $qLower)) {
            $code = 'AADHAAR_ADDRESS';
            $srvName = $lang === 'gu' ? 'આધાર સરનામું સુધારણા' : 'Aadhaar Address Update';
            $docReq = $lang === 'gu' ? 'લાઇટ બિલ (છેલ્લા ૩ માસનું) / વેરા પહોંચ / બેંક પાસબુક' : 'Electricity Bill / Property Tax / Bank Passbook';
        } elseif (preg_match('/(જન્મ|dob|તારીખ|birth)/iu', $qLower)) {
            $code = 'AADHAAR_DOB';
            $srvName = $lang === 'gu' ? 'આધાર જન્મ તારીખ સુધારણા' : 'Aadhaar DOB Correction';
            $docReq = $lang === 'gu' ? 'નગરપાલિકા/પંચાયતનું જન્મ પ્રમાણપત્ર (Birth Certificate) અથવા સ્કૂલ એલ.સી.' : 'Official Birth Certificate or School LC';
        } elseif (preg_match('/(મોબાઈલ|mobile|phone|ફોન)/iu', $qLower)) {
            $code = 'AADHAAR_MOBILE';
            $srvName = $lang === 'gu' ? 'આધારમાં મોબાઈલ & ઈમેલ લિંક' : 'Aadhaar Mobile Link';
            $docReq = $lang === 'gu' ? 'અસલ આધાર કાર્ડ / ફોટો ઓળખકાર્ડ' : 'Original Aadhaar or Photo ID';
        } else {
            $code = 'AADHAAR_NAME';
            $srvName = $lang === 'gu' ? 'આધાર નામ સુધારણા' : 'Aadhaar Name Correction';
            $docReq = $lang === 'gu' ? 'ચૂંટણી ઓળખકાર્ડ (Voter ID) / પાસપોર્ટ / પાન કાર્ડ / ડ્રાઇવિંગ લાઇસન્સ' : 'Voter ID / Passport / PAN Card / Driving License';
        }

        if ($lang === 'gu') {
            $reply = "🏛️ **{$srvName} માટેની સત્તાવાર પ્રક્રિયા:**\n\n";
            $reply .= "• **જરૂરી અસલ પુરાવો:** {$docReq}\n";
            $reply .= "• **સરકારી ફી:** **₹ ૫૦.૦૦**\n";
            $reply .= "• **પ્રોસેસિંગ સમય:** **૧ થી ૨ દિવસ**\n\n";
            $reply .= "આપ આ કિઓસ્ક પર અરજી નોંધી શકો છો. ઓપરેટર દ્વારા પુરાવા ચકાસી આપની વિનંતી પૂર્ણ કરવામાં આવશે.";
        } else {
            $reply = "🏛️ **{$srvName} Official Kiosk Process:**\n\n";
            $reply .= "• **Required Valid Document:** {$docReq}\n";
            $reply .= "• **Govt Fee:** **₹ 50.00** | SLA: **1 to 2 Working Days**\n\n";
            $reply .= "You can submit this request right here at the kiosk counter.";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('START_APPLICATION', $lang === 'gu' ? "📝 {$srvName} અરજી કરો" : "📝 Start {$srvName}", [
                    'service_code' => $code
                ]),
                buildAiAction('VIEW_CHECKLIST', $lang === 'gu' ? "📋 દસ્તાવેજ તપાસો" : "📋 Check Documents", [
                    'service_code' => $code
                ])
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'આધાર કાર્ડ ઓનલાઇન કેવી રીતે ડાઉનલોડ થાય?' : 'How to download e-Aadhaar?'
            ]
        ];
    }

    // 9. Ration Card Services (રેશન કાર્ડ)
    if (preg_match('/(રેશન|રાશન|ration|સભ્ય|member|નામ ઉમેર|કમી)/iu', $qLower)) {
        if ($lang === 'gu') {
            $reply = "👨‍👩‍👧‍👦 **રેશન કાર્ડમાં નામ ઉમેરવું અથવા કમી કરવાની પ્રક્રિયા:**\n\n";
            $reply .= "અન્ન અને નાગરિક પુરવઠા વિભાગ હેઠળ રેશન કાર્ડમાં સભ્ય ફેરફાર માટે:\n\n";
            $reply .= "• **જરૂરી દસ્તાવેજો:** અસલ રેશન કાર્ડની નકલ, નવા સભ્યનો જન્મ દાખલો/લગ્ન નોંધણી, આધાર કાર્ડ.\n";
            $reply .= "• **સરકારી ફી:** **નિ:શુલ્ક (₹ ૦.૦૦ - મફત)**\n";
            $reply .= "• **સમય મર્યાદા:** **૨ દિવસ**";
        } else {
            $reply = "👨‍👩‍👧‍👦 **Ration Card Member Management Service:**\n\n";
            $reply .= "• **Required Documents:** Original Ration Card, Birth/Marriage Certificate, Aadhaar card.\n";
            $reply .= "• **Govt Fee:** **FREE (₹ 0.00)** | SLA: **2 Working Days**";
        }

        return [
            'reply' => $reply,
            'actions' => [
                buildAiAction('START_APPLICATION', $lang === 'gu' ? '📝 રેશન કાર્ડ અરજી શરૂ કરો' : '📝 Apply for Ration Card', [
                    'service_code' => 'RATION_MEMBER'
                ])
            ],
            'follow_ups' => [
                $lang === 'gu' ? 'રેશન કાર્ડ અલગ (વિભાજન) કેવી રીતે કરવું?' : 'How to split ration card?'
            ]
        ];
    }

    // 10. Greetings & General Capability Overview (Hello, how can you help me?)
    if ($lang === 'gu') {
        $reply = "નમસ્તે! હું **Smart Seva AI** છું. 😊 તમારી સેવા માટે હું ઉપલબ્ધ છું.\n\n";
        $reply .= "હું તમને નીચેની બાબતોમાં મદદ કરી શકું છું:\n";
        $reply .= "• **આવકનો દાખલો** અથવા **જાતિનો દાખલો** કઢાવવો\n";
        $reply .= "• **આધાર કાર્ડ** માં નામ, સરનામું, જન્મ તારીખ અથવા મોબાઈલ સુધારવો\n";
        $reply .= "• **રેશન કાર્ડ** માં સભ્ય ઉમેરવો\n";
        $reply .= "• **આયુષ્માન કાર્ડ (PM-JAY)** સુધારણા અને ડાઉનલોડ\n";
        $reply .= "• આપની સબમિટ કરેલી અરજીનું **લાઈવ સ્ટેટસ ટ્રેક કરવું**\n\n";
        $reply .= "કૃપા કરીને આપની સમસ્યા થોડી વિગતવાર જણાવો અથવા નીચે આપેલા વિકલ્પોમાંથી પસંદ કરો:";
    } elseif ($lang === 'hi') {
        $reply = "नमस्ते! मैं **Smart Seva AI** हूँ। आपकी सहायता के लिए तैयार हूँ। 😊\n\n";
        $reply .= "मैं निम्नलिखित सरकारी सेवाओं में आपकी मदद कर सकता हूँ:\n";
        $reply .= "• आय प्रमाण पत्र (Income Certificate) या जाति प्रमाण पत्र (Caste Certificate)\n";
        $reply .= "• आधार कार्ड विवरण सुधार (नाम, पता, जन्म तिथि, मोबाइल लिंक)\n";
        $reply .= "• राशन कार्ड सेवाएँ एवं आयुष्मान भारत PM-JAY कार्ड\n";
        $reply .= "• आवेदन स्थिति (Status) ट्रैकिंग\n\n";
        $reply .= "कृपया अपनी समस्या लिखें अथवा नीचे दिए गए विकल्पों में से चुनें:";
    } else {
        $reply = "Hello! I am **Smart Seva AI**, your digital Gujarat government services assistant. 😊\n\n";
        $reply .= "I can help you with:\n";
        $reply .= "• **Income Certificate** & **Caste Certificate** issuance\n";
        $reply .= "• **Aadhaar Updates** (Name, Address, DOB, Mobile link)\n";
        $reply .= "• **Ration Card** member management\n";
        $reply .= "• **Ayushman Bharat (PM-JAY)** card corrections\n";
        $reply .= "• Real-time **Application Tracking** and Rejection troubleshooting\n\n";
        $reply .= "Please describe your requirement or pick from the suggested topics below:";
    }

    return [
        'reply' => $reply,
        'actions' => [
            buildAiAction('START_APPLICATION', $lang === 'gu' ? '💰 આવકનો દાખલો' : ($lang === 'hi' ? '💰 आय प्रमाण पत्र' : '💰 Income Certificate'), [
                'service_code' => 'REV_INCOME_CERT'
            ]),
            buildAiAction('TRACK_APPLICATION', $lang === 'gu' ? '🔍 અરજી ટ્રેક કરો' : ($lang === 'hi' ? '🔍 आवेदन ट्रैक करें' : '🔍 Track Application'), [
                'url' => 'track.html'
            ]),
            buildAiAction('AYUSHMAN_SERVICES', $lang === 'gu' ? '🏥 આયુષ્માન સેવાઓ' : ($lang === 'hi' ? '🏥 आयुष्मान सेवाएँ' : '🏥 Ayushman Services'), [
                'url' => 'ayushman.html'
            ])
        ],
        'follow_ups' => [
            $lang === 'gu' ? 'મને યોગ્ય સેવા શોધવામાં મદદ કરો' : 'Help me find the right service',
            $lang === 'gu' ? 'કયા પુરાવા જરૂરી છે?' : 'Which documents are required?'
        ]
    ];
}

/**
 * Call External Gemini API if Key Configured
 */
function callGeminiApi(string $apiKey, string $userMessage, array $history, string $lang, array $catalog, ?array $trackedApp): ?array {
    $model = env('AI_MODEL', 'gemini-1.5-flash');
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);

    $catalogSummary = "";
    foreach ($catalog as $s) {
        $catalogSummary .= "- {$s['code']}: {$s['title_gu']} ({$s['title_en']}) | Fee: ₹{$s['fee']} | SLA: {$s['sla_days']} days\n";
    }

    $systemInstruction = "You are Smart Seva AI (સ્માર્ટ સેવા AI), digital government assistant for Gujarat Taluka Seva Sadan.
Reply in the requested language: '{$lang}' (Gujarati, Hindi, or English).
Tone: polite, respectful, clear, step-by-step, simple for rural citizens.
Rules:
1. ONLY use verified government information. Never fabricate schemes or document lists.
2. If the user asks about an existing application status, explain the verified details.
3. Available services catalog:\n{$catalogSummary}";

    if ($trackedApp) {
        $systemInstruction .= "\nLive Application Tracking details: " . json_encode($trackedApp, JSON_UNESCAPED_UNICODE);
    }

    $contents = [];
    $recentHistory = array_slice($history, -4);
    foreach ($recentHistory as $item) {
        $role = ($item['role'] ?? 'user') === 'user' ? 'user' : 'model';
        $contents[] = [
            'role' => $role,
            'parts' => [['text' => (string)($item['text'] ?? $item['content'] ?? '')]]
        ];
    }
    $contents[] = [
        'role' => 'user',
        'parts' => [['text' => $userMessage]]
    ];

    $payload = [
        'systemInstruction' => [
            'parts' => [['text' => $systemInstruction]]
        ],
        'contents' => $contents,
        'generationConfig' => [
            'temperature' => 0.3,
            'maxOutputTokens' => 800
        ]
    ];

    $startTime = microtime(true);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $elapsed = round((microtime(true) - $startTime) * 1000);

    if ($httpCode === 200 && $response) {
        $json = json_decode($response, true);
        $replyText = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!empty($replyText)) {
            logAiDiagnostic('INFO', 'Gemini response generated successfully', ['model' => $model, 'elapsed_ms' => $elapsed]);
            return [
                'reply' => $replyText,
                'provider' => 'gemini'
            ];
        }
    }

    logAiDiagnostic('ERROR', 'Gemini API call failed', [
        'http_code' => $httpCode,
        'error' => $curlErr ?: substr((string)$response, 0, 200),
        'elapsed_ms' => $elapsed
    ]);

    return null;
}

/**
 * Call OpenAI API if Configured
 */
function callOpenAiApi(string $apiKey, string $userMessage, array $history, string $lang, array $catalog, ?array $trackedApp): ?array {
    $url = env('OPENAI_BASE_URL', 'https://api.openai.com/v1/chat/completions');
    $model = env('AI_MODEL', 'gpt-4o-mini');

    $catalogSummary = "";
    foreach ($catalog as $s) {
        $catalogSummary .= "- {$s['code']}: {$s['title_gu']} ({$s['title_en']}) | Fee: ₹{$s['fee']} | SLA: {$s['sla_days']} days\n";
    }

    $messages = [
        [
            'role' => 'system',
            'content' => "You are Smart Seva AI, Gujarat Digital Government Kiosk Assistant. Reply in language '{$lang}'. Use verified catalog:\n{$catalogSummary}"
        ]
    ];

    if ($trackedApp) {
        $messages[] = [
            'role' => 'system',
            'content' => "Live database tracking record: " . json_encode($trackedApp, JSON_UNESCAPED_UNICODE)
        ];
    }

    $recent = array_slice($history, -4);
    foreach ($recent as $h) {
        $messages[] = [
            'role' => ($h['role'] ?? 'user') === 'user' ? 'user' : 'assistant',
            'content' => (string)($h['content'] ?? '')
        ];
    }
    $messages[] = ['role' => 'user', 'content' => $userMessage];

    $startTime = microtime(true);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'model' => $model,
        'messages' => $messages,
        'temperature' => 0.4,
        'max_tokens' => 800
    ]));
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $elapsed = round((microtime(true) - $startTime) * 1000);

    if ($httpCode === 200 && $response) {
        $json = json_decode($response, true);
        $replyText = $json['choices'][0]['message']['content'] ?? null;
        if (!empty($replyText)) {
            logAiDiagnostic('INFO', 'OpenAI response generated successfully', ['model' => $model, 'elapsed_ms' => $elapsed]);
            return [
                'reply' => $replyText,
                'provider' => 'openai'
            ];
        }
    }

    logAiDiagnostic('ERROR', 'OpenAI API call failed', [
        'http_code' => $httpCode,
        'error' => $curlErr ?: substr((string)$response, 0, 200),
        'elapsed_ms' => $elapsed
    ]);

    return null;
}

// -----------------------------------------------------------------------------
// Engine Execution Flow:
// 1. Check AI Provider Setting and Keys
// 2. Call Gemini / OpenAI if configured
// 3. Fallback gracefully to Expert Knowledge Engine
// -----------------------------------------------------------------------------

$geminiKey = env('GEMINI_API_KEY') ?: env('AI_API_KEY');
$openaiKey = env('OPENAI_API_KEY');
$aiProviderSetting = env('AI_PROVIDER', 'auto');

// Handle explicit provider request with missing API key
if ($aiProviderSetting === 'gemini' && empty($geminiKey)) {
    logAiDiagnostic('ERROR', 'Explicit Gemini provider selected but GEMINI_API_KEY is not configured');
    sendAiJson([
        'success' => false,
        'error_code' => 'AI_API_KEY_MISSING',
        'error' => 'Google Gemini API key is missing. Please set GEMINI_API_KEY in .env file to enable live AI generative responses.',
        'setup_required' => true,
        'provider' => 'gemini'
    ], 503);
}

if ($aiProviderSetting === 'openai' && empty($openaiKey)) {
    logAiDiagnostic('ERROR', 'Explicit OpenAI provider selected but OPENAI_API_KEY is not configured');
    sendAiJson([
        'success' => false,
        'error_code' => 'AI_API_KEY_MISSING',
        'error' => 'OpenAI API key is missing. Please set OPENAI_API_KEY in .env file to enable live AI generative responses.',
        'setup_required' => true,
        'provider' => 'openai'
    ], 503);
}

$expertResult = generateExpertResponse($sanitizedUserMessage, $detectedLang, $catalog, $trackedApp);
$finalReply = $expertResult['reply'];
$finalActions = $expertResult['actions'] ?? [];
$finalFollowUps = $expertResult['follow_ups'] ?? [];
$providerUsed = 'expert_knowledge_engine';

if ($aiProviderSetting !== 'offline' && !$trackedApp) {
    if (!empty($geminiKey)) {
        $geminiRes = callGeminiApi((string)$geminiKey, $sanitizedUserMessage, $conversationHistory, $detectedLang, $catalog, $trackedApp);
        if ($geminiRes) {
            $finalReply = $geminiRes['reply'];
            $providerUsed = 'gemini';
        } elseif ($aiProviderSetting === 'gemini') {
            // If Gemini was explicitly configured and failed
            sendAiJson([
                'success' => false,
                'error_code' => 'AI_PROVIDER_ERROR',
                'error' => 'Google Gemini API request failed. Please verify API key validity, network connectivity, and quota limits.',
                'provider' => 'gemini'
            ], 502);
        }
    } elseif (!empty($openaiKey)) {
        $openaiRes = callOpenAiApi((string)$openaiKey, $sanitizedUserMessage, $conversationHistory, $detectedLang, $catalog, $trackedApp);
        if ($openaiRes) {
            $finalReply = $openaiRes['reply'];
            $providerUsed = 'openai';
        } elseif ($aiProviderSetting === 'openai') {
            // If OpenAI was explicitly configured and failed
            sendAiJson([
                'success' => false,
                'error_code' => 'AI_PROVIDER_ERROR',
                'error' => 'OpenAI API request failed. Please verify API key validity, billing status, and network connectivity.',
                'provider' => 'openai'
            ], 502);
         }
    }
}

// Safety check: ensure no passwords, raw OTPs, or Aadhaar leaks in output
$finalReply = sanitizeUserQuery($finalReply);

sendAiJson([
    'success' => true,
    'reply' => $finalReply,
    'actions' => $finalActions,
    'suggested_actions' => $finalActions,
    'follow_up_questions' => $finalFollowUps,
    'detected_language' => $detectedLang,
    'tracking_info' => $trackedApp,
    'provider' => $providerUsed,
    'timestamp' => date('d-m-Y H:i:s'),
    'data' => [
        'reply' => $finalReply,
        'actions' => $finalActions,
        'suggested_actions' => $finalActions,
        'follow_up_questions' => $finalFollowUps,
        'detected_language' => $detectedLang,
        'tracking_info' => $trackedApp,
        'provider' => $providerUsed,
        'timestamp' => date('d-m-Y H:i:s')
    ]
]);
