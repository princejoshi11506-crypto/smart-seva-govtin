<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Ayushman Bharat PM-JAY Card & Document Management System API
 * 
 * Compliant with National Health Authority (NHA) PM-JAY Guidelines,
 * Digital Personal Data Protection (DPDP) Act, and Gujarat Health Dept. Standards.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/sms_provider.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$pdo = Database::getConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// Secret key for HMAC signed document preview links
$STORAGE_DIR = realpath(__DIR__ . '/../storage/ayushman_docs') ?: (__DIR__ . '/../storage/ayushman_docs');
$HMAC_SECRET = (string)env('OTP_PEPPER_SECRET', 'SmartSevaGujarat_Ayushman_Document_Secret_2026!');

function sendJson(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function auditAyushmanAction(PDO $pdo, ?int $appId, ?int $operatorId, string $action, array $details, string $ip): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO ayushman_audit_logs (application_id, operator_id, action, details_json, ip_address, created_at)
            VALUES (:app, :op, :act, :det, :ip, datetime('now', 'localtime'))
        ");
        $stmt->execute([
            ':app' => $appId,
            ':op' => $operatorId,
            ':act' => $action,
            ':det' => json_encode($details, JSON_UNESCAPED_UNICODE),
            ':ip' => $ip
        ]);
    } catch (Exception $e) {
        // Prevent audit log errors from blocking main flow
    }
}

function requireOperatorSession(): array {
    $role = $_SESSION['role'] ?? '';
    if (!in_array($role, ['operator', 'supervisor', 'admin'])) {
        sendJson(['success' => false, 'error' => 'અનધિકૃત પ્રવેશ. માત્ર સત્તાવાર ઓપરેટર માટે. (Unauthorized access. Operators only.)'], 401);
    }
    return [
        'id' => (int)($_SESSION['user_id'] ?? 0),
        'role' => $role,
        'username' => $_SESSION['username'] ?? 'operator',
        'full_name' => $_SESSION['full_name'] ?? 'Officer'
    ];
}

try {
    switch ($action) {

        // ====================================================================
        // 1. GET AYUSHMAN SERVICES (All 12 Official & Assisted Services)
        // ====================================================================
        case 'get-services':
            $services = [
                [
                    'id' => 'name_correction',
                    'title_gu' => 'આયુષ્માન કાર્ડ નામ સુધારણા વિનંતી',
                    'title_hi' => 'आयुष्मान कार्ड नाम सुधार अनुरोध',
                    'title_en' => 'Ayushman Card Name Correction Request',
                    'desc_gu' => 'આધાર કાર્ડ અથવા અન્ય માન્ય દસ્તાવેજ મુજબ નામની જોડણી અથવા અટક સુધારણા સહાય.',
                    'desc_hi' => 'आधार या अन्य मान्य दस्तावेज़ के अनुसार नाम की वर्तनी अथवा उपनाम सुधार सहायता।',
                    'desc_en' => 'Name spelling or surname correction assistance based on Aadhaar or identity proof.',
                    'service_type' => 'operator_assisted',
                    'category' => 'correction',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'ઓપરેટર સહાય & સરકારી મંજૂરી જરૂરી',
                    'badge_hi' => 'ऑपरेटर सहायता एवं सरकारी स्वीकृति आवश्यक',
                    'badge_en' => 'Operator Assisted & Approval Required',
                    'fee' => 0.00,
                    'sla_days' => 3,
                    'required_docs' => ['aadhaar', 'existing_card', 'supporting_certificate']
                ],
                [
                    'id' => 'dob_correction',
                    'title_gu' => 'જન્મ તારીખ (DOB) સુધારણા વિનંતી',
                    'title_hi' => 'जन्म तिथि (DOB) सुधार अनुरोध',
                    'title_en' => 'Date of Birth (DOB) Correction Request',
                    'desc_gu' => 'જન્મ પ્રમાણપત્ર અથવા આધાર કાર્ડ મુજબ જન્મ તારીખ અથવા જન્મ વર્ષ સુધારણા.',
                    'desc_hi' => 'जन्म प्रमाण पत्र अथवा आधार के अनुसार जन्म तिथि या जन्म वर्ष सुधार।',
                    'desc_en' => 'Correction of birth date or birth year as per birth certificate or Aadhaar.',
                    'service_type' => 'operator_assisted',
                    'category' => 'correction',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'ઓપરેટર સહાય & સરકારી મંજૂરી જરૂરી',
                    'badge_hi' => 'ऑपरेटर सहायता एवं सरकारी स्वीकृति आवश्यक',
                    'badge_en' => 'Operator Assisted & Approval Required',
                    'fee' => 0.00,
                    'sla_days' => 3,
                    'required_docs' => ['birth_cert', 'aadhaar', 'existing_card']
                ],
                [
                    'id' => 'gender_correction',
                    'title_gu' => 'જાતિ / લિંગ (Gender) સુધારણા વિનંતી',
                    'title_hi' => 'लिंग (Gender) सुधार अनुरोध',
                    'title_en' => 'Gender Correction Request (Where Supported)',
                    'desc_gu' => 'સરકારી રેકોર્ડ અને ઓળખ પુરાવા મુજબ જાતિ/લિંગ વિગત સુધારણા સહાય.',
                    'desc_hi' => 'सरकारी रिकॉर्ड एवं पहचान प्रमाण के अनुसार लिंग विवरण सुधार सहायता।',
                    'desc_en' => 'Gender record correction assistance aligned with official identity proof.',
                    'service_type' => 'operator_assisted',
                    'category' => 'correction',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'ઓપરેટર સહાય & સરકારી મંજૂરી જરૂરી',
                    'badge_hi' => 'ऑपरेटर सहायता एवं सरकारी स्वीकृति आवश्यक',
                    'badge_en' => 'Operator Assisted & Approval Required',
                    'fee' => 0.00,
                    'sla_days' => 3,
                    'required_docs' => ['aadhaar', 'existing_card']
                ],
                [
                    'id' => 'address_contact_update',
                    'title_gu' => 'સરનામું અને સંપર્ક વિગતો અપડેટ',
                    'title_hi' => 'पता एवं संपर्क विवरण अपडेट',
                    'title_en' => 'Address and Contact Details Update',
                    'desc_gu' => 'સ્થાયી રહેઠાણનું સરનામું, પિનકોડ અથવા નોંધાયેલ મોબાઈલ નંબર અપડેટ સહાય.',
                    'desc_hi' => 'स्थायी निवास का पता, पिनकोड अथवा पंजीकृत मोबाइल नंबर अपडेट सहायता।',
                    'desc_en' => 'Assistance with permanent address, pincode or registered mobile updates.',
                    'service_type' => 'operator_assisted',
                    'category' => 'update',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'ઓપરેટર સહાય & સરકારી મંજૂરી જરૂરી',
                    'badge_hi' => 'ऑपरेटर सहायता एवं सरकारी स्वीकृति आवश्यक',
                    'badge_en' => 'Operator Assisted & Approval Required',
                    'fee' => 0.00,
                    'sla_days' => 2,
                    'required_docs' => ['address_proof', 'aadhaar', 'existing_card']
                ],
                [
                    'id' => 'aadhaar_ekyc_link',
                    'title_gu' => 'આધાર લિંકિંગ અને e-KYC સહાય',
                    'title_hi' => 'आधार लिंकिंग एवं e-KYC सहायता',
                    'title_en' => 'Aadhaar Linking and e-KYC Assistance',
                    'desc_gu' => 'લાભાર્થીના આયુષ્માન એકાઉન્ટ સાથે આધાર કાર્ડ લિંક કરવા અને બાયોમેટ્રિક/OTP e-KYC માટે માર્ગદર્શન.',
                    'desc_hi' => 'लाभार्थी के आयुष्मान खाते से आधार कार्ड लिंक करने और e-KYC हेतु मार्गदर्शन।',
                    'desc_en' => 'Guidance and verification assistance for linking Aadhaar and completing official e-KYC.',
                    'service_type' => 'operator_assisted',
                    'category' => 'ekyc',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'કિઓસ્ક સહાય & NHA પોર્ટલ પ્રક્રિયા',
                    'badge_hi' => 'कियोस्क सहायता एवं NHA पोर्टल प्रक्रिया',
                    'badge_en' => 'Kiosk Guidance & NHA Verification',
                    'fee' => 0.00,
                    'sla_days' => 1,
                    'required_docs' => ['aadhaar', 'ration_card']
                ],
                [
                    'id' => 'photo_re_ekyc',
                    'title_gu' => 'તાજો ફોટોગ્રાફ / ફરીથી e-KYC સહાય',
                    'title_hi' => 'नवीनतम फोटो / पुनः e-KYC सहायता',
                    'title_en' => 'Latest Photograph or Re-e-KYC Assistance',
                    'desc_gu' => 'આયુષ્માન કાર્ડમાં સ્પષ્ટ ઓળખ માટે તાજો ફોટો અપડેટ કરવા અથવા ફરીથી e-KYC ચકાસણી.',
                    'desc_hi' => 'आयुष्मान कार्ड में स्पष्ट पहचान हेतु नवीनतम फोटो या पुनः e-KYC सत्यापन सहायता।',
                    'desc_en' => 'Assistance for updating photo and completing re-e-KYC on the PM-JAY beneficiary portal.',
                    'service_type' => 'operator_assisted',
                    'category' => 'ekyc',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'ઓપરેટર સહાય & સરકારી ચકાસણી',
                    'badge_hi' => 'ऑपरेटर सहायता एवं सरकारी सत्यापन',
                    'badge_en' => 'Operator Assisted & Government Verified',
                    'fee' => 0.00,
                    'sla_days' => 2,
                    'required_docs' => ['aadhaar', 'existing_card']
                ],
                [
                    'id' => 'ration_family_verify',
                    'title_gu' => 'રેશનકાર્ડ & કુટુંબ વિગતો ચકાસણી',
                    'title_hi' => 'राशन कार्ड एवं पारिवारिक विवरण सत्यापन',
                    'title_en' => 'Ration Card and Family Details Verification',
                    'desc_gu' => 'NFSA રેશનકાર્ડ ડેટાબેઝ સાથે લાભાર્થી કુટુંબના સભ્યોની પાત્રતા ચકાસણી.',
                    'desc_hi' => 'NFSA राशन कार्ड डेटाबेस से लाभार्थी परिवार के सदस्यों की पात्रता सत्यापन।',
                    'desc_en' => 'Verification of beneficiary family eligibility against the NFSA Gujarat database.',
                    'service_type' => 'operator_assisted',
                    'category' => 'verification',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'સરકારી ડેટાબેઝ ચકાસણી',
                    'badge_hi' => 'सरकारी डेटाबेस सत्यापन',
                    'badge_en' => 'Government Database Verification',
                    'fee' => 0.00,
                    'sla_days' => 2,
                    'required_docs' => ['ration_card', 'aadhaar']
                ],
                [
                    'id' => 'add_family_member',
                    'title_gu' => 'પાત્ર કુટુંબના સભ્ય ઉમેરવાની વિનંતી',
                    'title_hi' => 'पात्र परिवार सदस्य जोड़ने का अनुरोध',
                    'title_en' => 'Add Eligible Family Member Request',
                    'desc_gu' => 'નવા જન્મેલા બાળક અથવા લગ્ન પછી નવી આવેલી પત્નીનું નામ આયુષ્માન કાર્ડમાં ઉમેરવાની સહાય.',
                    'desc_hi' => 'नवजात शिशु अथवा विवाह उपरांत पत्नी का नाम आयुष्मान योजना में जोड़ने की सहायता।',
                    'desc_en' => 'Assistance request to add newborn or newly married spouse to eligible family unit.',
                    'service_type' => 'operator_assisted',
                    'category' => 'addition',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => true,
                    'badge_gu' => 'મામલતદાર / કમિશનર મંજૂરી જરૂરી',
                    'badge_hi' => 'मामलतदार / नोडल अधिकारी स्वीकृति आवश्यक',
                    'badge_en' => 'Officer Approval Required',
                    'fee' => 0.00,
                    'sla_days' => 5,
                    'required_docs' => ['ration_card', 'relationship_proof', 'birth_cert', 'aadhaar']
                ],
                [
                    'id' => 'doc_replacement',
                    'title_gu' => 'દસ્તાવેજ બદલવો અને ફરી અપલોડ',
                    'title_hi' => 'दस्तावेज़ प्रतिस्थापन एवं पुनः अपलोड',
                    'title_en' => 'Document Replacement and Re-upload',
                    'desc_gu' => 'અગાઉ અસ્વીકૃત થયેલ અથવા અસ્પષ્ટ દસ્તાવેજના સ્થાને નવો સ્પષ્ટ દસ્તાવેજ અપલોડ કરવો.',
                    'desc_hi' => 'पूर्व में अस्वीकृत या अस्पष्ट दस्तावेज़ के स्थान पर नया स्पष्ट दस्तावेज़ अपलोड।',
                    'desc_en' => 'Replace blurred, incorrect, or rejected documents with validated copies.',
                    'service_type' => 'operator_assisted',
                    'category' => 'upload',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => false,
                    'badge_gu' => 'ત્વરિત કિઓસ્ક દસ્તાવેજ પ્રોસેસિંગ',
                    'badge_hi' => 'त्वरित कियोस्क दस्तावेज़ प्रोसेसिंग',
                    'badge_en' => 'Instant Kiosk Document Processing',
                    'fee' => 0.00,
                    'sla_days' => 1,
                    'required_docs' => ['existing_card', 'aadhaar']
                ],
                [
                    'id' => 'status_check',
                    'title_gu' => 'આયુષ્માન કાર્ડ સ્થિતિ ચકાસણી',
                    'title_hi' => 'आयुष्मान कार्ड स्थिति जांच',
                    'title_en' => 'Ayushman Card Status Checking',
                    'desc_gu' => 'સત્તાવાર NHA પોર્ટલ પર તમારું આયુષ્માન કાર્ડ મંજૂર થયેલ છે કે કેમ તે જાણો.',
                    'desc_hi' => 'आधिकारिक NHA पोर्टल पर अपना आयुष्मान कार्ड स्वीकृत है या नहीं जांचें।',
                    'desc_en' => 'Check whether PM-JAY Ayushman Card is approved or pending on the official NHA portal.',
                    'service_type' => 'official_supported',
                    'category' => 'inquiry',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => false,
                    'badge_gu' => 'સત્તાવાર પોર્ટલ પર રીઅલ-ટાઇમ ઉપલબ્ધ',
                    'badge_hi' => 'आधिकारिक पोर्टल पर रियल-टाइम उपलब्ध',
                    'badge_en' => 'Real-Time on Official Portal',
                    'fee' => 0.00,
                    'sla_days' => 0,
                    'required_docs' => ['aadhaar']
                ],
                [
                    'id' => 'card_download',
                    'title_gu' => 'મંજૂર થયેલ કાર્ડ ડાઉનલોડ & પ્રિન્ટ',
                    'title_hi' => 'स्वीकृत कार्ड डाउनलोड एवं प्रिंट',
                    'title_en' => 'Download Approved Card (When Available)',
                    'desc_gu' => 'સત્તાવાર NHA પોર્ટલ પરથી આધાર OTP ચકાસણી દ્વારા મંજૂર આયુષ્માન કાર્ડ ડાઉનલોડ કરવા માર્ગદર્શન.',
                    'desc_hi' => 'आधिकारिक NHA पोर्टल से आधार OTP सत्यापन द्वारा स्वीकृत कार्ड डाउनलोड मार्गदर्शन।',
                    'desc_en' => 'Guidance and download support for approved cards directly from the official NHA portal.',
                    'service_type' => 'official_supported',
                    'category' => 'download',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => false,
                    'badge_gu' => 'સત્તાવાર NHA પોર્ટલ ડાઉનલોડ',
                    'badge_hi' => 'आधिकारिक NHA पोर्टल डाउनलोड',
                    'badge_en' => 'Official NHA Portal Referral',
                    'fee' => 0.00,
                    'sla_days' => 0,
                    'required_docs' => ['aadhaar']
                ],
                [
                    'id' => 'track_requests',
                    'title_gu' => 'સબમિટ કરેલ વિનંતીઓનું ટ્રેકિંગ',
                    'title_hi' => 'प्रस्तुत अनुरोधों की ट्रैकिंग',
                    'title_en' => 'Track Submitted Correction Requests',
                    'desc_gu' => 'કિઓસ્ક દ્વારા સબમિટ કરેલ તમામ આયુષ્માન સુધારણા અરજીઓનું લાઈવ સ્ટેટ્સ ટ્રેકિંગ.',
                    'desc_hi' => 'कियोस्क द्वारा प्रस्तुत सभी आयुष्मान सुधार आवेदनों की लाइव स्टेटस ट्रैकिंग।',
                    'desc_en' => 'Real-time timeline and status tracking of all assistance requests submitted at this kiosk.',
                    'service_type' => 'official_supported',
                    'category' => 'tracking',
                    'official_portal_link' => 'https://beneficiary.nha.gov.in/',
                    'requires_gov_approval' => false,
                    'badge_gu' => 'સ્માર્ટ સેવા રીઅલ-ટાઇમ ટ્રેકિંગ',
                    'badge_hi' => 'स्मार्ट सेवा रियल-टाइम ट्रैकिंग',
                    'badge_en' => 'Smart Seva Real-Time Tracking',
                    'fee' => 0.00,
                    'sla_days' => 0,
                    'required_docs' => []
                ]
            ];
            foreach ($services as &$s) {
                $s['type'] = ($s['service_type'] === 'official_supported') ? 'official' : 'assisted';
            }
            unset($s);

            sendJson(['success' => true, 'services' => $services]);
            break;

        // ====================================================================
        // 2. SUBMIT APPLICATION (Multi-Step Form Handler)
        // ====================================================================
        case 'submit-application':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJson(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે'], 405);
            }

            $applicantName = sanitizeInput($_POST['applicant_name'] ?? '');
            $rawMobile = $_POST['mobile'] ?? $_POST['mobile_number'] ?? '';
            $mobile = SmsGateway::normalizeIndianMobile($rawMobile);
            $email = strtolower(trim($_POST['email'] ?? $_POST['email_address'] ?? ''));
            $state = sanitizeInput($_POST['state'] ?? 'ગુજરાત (Gujarat)');
            $district = sanitizeInput($_POST['district'] ?? 'ગાંધીનગર (Gandhinagar)');
            $taluka = sanitizeInput($_POST['taluka'] ?? 'માણસા (Mansa)');
            $villageCity = sanitizeInput($_POST['village_city'] ?? 'માણસા');
            $existingPmjayId = sanitizeInput($_POST['existing_pmjay_id'] ?? $_POST['existing_card_number'] ?? '');
            $rawAadhaarLast4 = preg_replace('/[^0-9]/', '', $_POST['aadhaar_last4'] ?? $_POST['aadhaar_last_four'] ?? '');
            $preferredLang = in_array($_POST['preferred_lang'] ?? $_POST['preferred_language'] ?? '', ['gu', 'hi', 'en']) ? ($_POST['preferred_lang'] ?? $_POST['preferred_language']) : 'gu';
            
            $consentVal = $_POST['declaration_accepted'] ?? $_POST['consent'] ?? null;
            $declarationAccepted = ($consentVal === '1' || $consentVal === 1 || $consentVal === true || $consentVal === 'true');

            // Parse corrections array
            $correctionsRaw = $_POST['corrections'] ?? '[]';
            $corrections = is_string($correctionsRaw) ? json_decode($correctionsRaw, true) : (array)$correctionsRaw;

            // Validations
            if (empty($applicantName) || mb_strlen($applicantName) < 2) {
                sendJson(['success' => false, 'error' => 'કૃપા કરીને અરજદારનું પૂરું નામ દાખલ કરો (Applicant full name required)'], 400);
            }

            if (!$mobile) {
                sendJson(['success' => false, 'error' => 'માન્ય ૧૦-અંકનો ભારતીય મોબાઈલ નંબર દાખલ કરો (Valid 10-digit mobile required)'], 400);
            }

            if (empty($district) || empty($taluka) || empty($villageCity)) {
                sendJson(['success' => false, 'error' => 'જિલ્લો, તાલુકો અને ગામ/શહેર દાખલ કરવું ફરજિયાત છે (Location details required)'], 400);
            }

            if (!$declarationAccepted) {
                sendJson(['success' => false, 'error' => 'કૃપા કરીને સંમતિ અને ઘોષણા સ્વીકારો (Consent declaration is required)'], 400);
            }

            if (empty($corrections) || !is_array($corrections)) {
                sendJson(['success' => false, 'error' => 'ઓછામાં ઓછી એક સુધારણા અથવા સહાય સેવા પસંદ કરવી જરૂરી છે (Select at least one update service)'], 400);
            }

            $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $aadhaarLast4 = strlen($rawAadhaarLast4) >= 4 ? substr($rawAadhaarLast4, -4) : null;

            // Generate unique Reference Number: AYU-GUJ-YYYYMMDD-XXXXXX
            $refNo = 'AYU-GUJ-' . date('Ymd') . '-' . mt_rand(100000, 999999);

            $pdo->beginTransaction();

            try {
                // Insert into ayushman_applications
                $stmtApp = $pdo->prepare("
                    INSERT INTO ayushman_applications (
                        ref_no, user_id, applicant_name, mobile, email, state, district, taluka, village_city,
                        existing_pmjay_id, aadhaar_last4, preferred_lang, status, stage, declaration_accepted,
                        created_at, updated_at
                    ) VALUES (
                        :ref, :uid, :name, :mob, :email, :state, :dist, :tal, :vc,
                        :pmjay, :aadh, :lang, 'submitted', 'verification', 1,
                        datetime('now', 'localtime'), datetime('now', 'localtime')
                    )
                ");

                $stmtApp->execute([
                    ':ref' => $refNo,
                    ':uid' => $userId,
                    ':name' => $applicantName,
                    ':mob' => $mobile,
                    ':email' => !empty($email) ? $email : null,
                    ':state' => $state,
                    ':dist' => $district,
                    ':tal' => $taluka,
                    ':vc' => $villageCity,
                    ':pmjay' => !empty($existingPmjayId) ? $existingPmjayId : null,
                    ':aadh' => $aadhaarLast4,
                    ':lang' => $preferredLang
                ]);

                $applicationId = (int)$pdo->lastInsertId();

                // Insert requested corrections
                $stmtCorr = $pdo->prepare("
                    INSERT INTO ayushman_corrections (
                        application_id, correction_type, current_value, requested_value, reason, supporting_doc_type, created_at
                    ) VALUES (
                        :app_id, :type, :curr, :req, :reason, :doc_type, datetime('now', 'localtime')
                    )
                ");

                foreach ($corrections as $corr) {
                    $cType = sanitizeInput($corr['correction_type'] ?? $corr['service_id'] ?? 'general');
                    $cCurr = sanitizeInput($corr['current_value'] ?? $corr['existing_value'] ?? '');
                    $cReq = sanitizeInput($corr['requested_value'] ?? $corr['new_value'] ?? '');
                    $cReason = sanitizeInput($corr['reason'] ?? 'વિગતોની સુધારણા');
                    $cDoc = sanitizeInput($corr['supporting_doc_type'] ?? $corr['supporting_document'] ?? 'આધાર કાર્ડ');

                    $stmtCorr->execute([
                        ':app_id' => $applicationId,
                        ':type' => $cType,
                        ':curr' => $cCurr,
                        ':req' => $cReq,
                        ':reason' => $cReason,
                        ':doc_type' => $cDoc
                    ]);
                }

                // Initial Status History Record
                $stmtHist = $pdo->prepare("
                    INSERT INTO ayushman_status_history (
                        application_id, from_status, to_status, remarks, operator_id, created_at
                    ) VALUES (
                        :app_id, NULL, 'submitted', 'સ્માર્ટ સેવા કેન્દ્ર પરથી સફળતાપૂર્વક અરજી સબમિટ થઈ. (Application submitted successfully at kiosk)', NULL, datetime('now', 'localtime')
                    )
                ");
                $stmtHist->execute([':app_id' => $applicationId]);

                // Audit Log
                auditAyushmanAction($pdo, $applicationId, null, 'SUBMIT_APPLICATION', [
                    'ref_no' => $refNo,
                    'applicant' => $applicantName,
                    'corrections_count' => count($corrections)
                ], $clientIp);

                $pdo->commit();

                sendJson([
                    'success' => true,
                    'message' => 'આયુષ્માન કાર્ડ સુધારણા સહાય અરજી સફળતાપૂર્વક નોંધાઈ છે!',
                    'ref_no' => $refNo,
                    'reference_number' => $refNo,
                    'application_id' => $applicationId,
                    'tracking_url' => '/ayushman.html?track=' . urlencode($refNo),
                    'submission_date' => date('d-m-Y H:i'),
                    'disclaimer' => 'આ સબમિશન માત્ર કિઓસ્ક સહાય વિનંતી છે. સત્તાવાર આયુષ્માન કાર્ડમાં સુધારો સક્ષમ સરકારી ઓથોરિટીની ચકાસણી બાદ થશે.'
                ]);

            } catch (Exception $e) {
                $pdo->rollBack();
                sendJson(['success' => false, 'error' => 'અરજી સબમિટ કરવામાં ક્ષતિ: ' . $e->getMessage()], 500);
            }
            break;

        // ====================================================================
        // 3. UPLOAD SUPPORTING DOCUMENT (Secure Non-Public Storage)
        // ====================================================================
        case 'upload-document':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJson(['success' => false, 'error' => 'માત્ર POST પદ્ધતિ સ્વીકાર્ય છે'], 405);
            }

            $refNo = trim($_POST['ref_no'] ?? $_POST['reference_number'] ?? '');
            if (empty($refNo) && !empty($_POST['application_id'])) {
                $stmtRef = $pdo->prepare("SELECT ref_no FROM ayushman_applications WHERE id = :id");
                $stmtRef->execute([':id' => (int)$_POST['application_id']]);
                $refNo = (string)($stmtRef->fetchColumn() ?: '');
            }
            $docType = sanitizeInput($_POST['doc_type'] ?? $_POST['category'] ?? 'other');
            $docTitle = sanitizeInput($_POST['doc_title'] ?? $_POST['title'] ?? 'સહાયક પુરાવો');

            if (empty($refNo)) {
                sendJson(['success' => false, 'error' => 'અરજી રેફરન્સ નંબર જરૂરી છે (Reference number required)'], 400);
            }

            $stmtApp = $pdo->prepare("SELECT id, status FROM ayushman_applications WHERE ref_no = :ref LIMIT 1");
            $stmtApp->execute([':ref' => $refNo]);
            $app = $stmtApp->fetch();

            if (!$app) {
                sendJson(['success' => false, 'error' => 'આ રેફરન્સ નંબર સાથે કોઈ અરજી મળી નથી (Application not found)'], 404);
            }

            $file = $_FILES['document_file'] ?? $_FILES['document'] ?? null;
            if (!$file) {
                sendJson(['success' => false, 'error' => 'કૃપા કરીને ફાઇલ પસંદ કરો (No file provided)'], 400);
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                sendJson(['success' => false, 'error' => 'ફાઇલ અપલોડમાં ક્ષતિ (Upload error code: ' . $file['error'] . ')'], 400);
            }

            // Size limit: 5 MB (5 * 1024 * 1024)
            $maxBytes = 5 * 1024 * 1024;
            if ($file['size'] > $maxBytes) {
                sendJson(['success' => false, 'error' => 'ફાઇલનું કદ ૫ MB કરતાં ઓછું હોવું જોઈએ (File exceeds 5MB limit)'], 400);
            }

            // Extension check
            $origName = basename($file['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'pdf'];
            if (!in_array($ext, $allowedExts)) {
                sendJson(['success' => false, 'error' => 'માત્ર JPG, JPEG, PNG અથવા PDF ફાઇલો સ્વીકાર્ય છે (Allowed formats: JPG, PNG, PDF)'], 400);
            }

            // Real MIME type check via finfo
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);
            $allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];
            if (!in_array($mimeType, $allowedMimes)) {
                sendJson(['success' => false, 'error' => 'અમાન્ય ફાઇલ કન્ટેન્ટ (Invalid MIME type detected: ' . $mimeType . ')'], 400);
            }

            // Extra image header check for jpg/png to block polyglot malware
            if (in_array($mimeType, ['image/jpeg', 'image/png'])) {
                if (@getimagesize($file['tmp_name']) === false) {
                    sendJson(['success' => false, 'error' => 'દૂષિત અથવા અમાન્ય ફોટો ફાઇલ (Corrupted image content)'], 400);
                }
            } elseif ($mimeType === 'application/pdf') {
                $handle = fopen($file['tmp_name'], 'r');
                $header = fread($handle, 4);
                fclose($handle);
                if ($header !== '%PDF') {
                    sendJson(['success' => false, 'error' => 'અમાન્ય PDF ફોર્મેટ (Invalid PDF magic header)'], 400);
                }
            }

            // Ensure destination directory exists
            if (!is_dir($STORAGE_DIR)) {
                mkdir($STORAGE_DIR, 0755, true);
                file_put_contents($STORAGE_DIR . '/.htaccess', "Deny from all\n");
            }

            // Unique secure filename
            $randomHex = bin2hex(random_bytes(16));
            $storedFilename = 'ayu_' . $app['id'] . '_' . $randomHex . '.' . $ext;
            $targetPath = $STORAGE_DIR . '/' . $storedFilename;

            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                sendJson(['success' => false, 'error' => 'ફાઇલ સાચવવામાં નિષ્ફળતા (Failed to store uploaded document)'], 500);
            }

            // Save metadata in database
            $stmtDoc = $pdo->prepare("
                INSERT INTO ayushman_documents (
                    application_id, doc_type, doc_title, original_filename, stored_filename, file_size, mime_type,
                    verification_status, uploaded_at
                ) VALUES (
                    :app_id, :dtype, :dtitle, :orig, :stored, :size, :mime, 'pending', datetime('now', 'localtime')
                )
            ");

            $stmtDoc->execute([
                ':app_id' => $app['id'],
                ':dtype' => $docType,
                ':dtitle' => $docTitle,
                ':orig' => $origName,
                ':stored' => $storedFilename,
                ':size' => (int)$file['size'],
                ':mime' => $mimeType
            ]);

            $docId = (int)$pdo->lastInsertId();

            auditAyushmanAction($pdo, (int)$app['id'], null, 'UPLOAD_DOCUMENT', [
                'doc_id' => $docId,
                'doc_type' => $docType,
                'file_size' => $file['size']
            ], $clientIp);

            $exp = time() + 3600;
            $sig = hash_hmac('sha256', $docId . $exp, $HMAC_SECRET);
            $previewUrl = "/backend/api/ayushman.php?action=view-doc&doc_id={$docId}&exp={$exp}&sig={$sig}";

            sendJson([
                'success' => true,
                'message' => 'દસ્તાવેજ સુરક્ષિત રીતે અપલોડ થયો છે! (Document uploaded securely)',
                'document_id' => $docId,
                'preview_url' => $previewUrl,
                'document' => [
                    'id' => $docId,
                    'doc_type' => $docType,
                    'doc_title' => $docTitle,
                    'original_filename' => $origName,
                    'file_size_formatted' => round($file['size'] / 1024, 1) . ' KB',
                    'preview_url' => $previewUrl
                ]
            ]);
            break;

        // ====================================================================
        // 4. TRACK APPLICATION (Live Status & Timeline)
        // ====================================================================
        case 'track':
            $query = trim($_GET['query'] ?? $_POST['query'] ?? $_GET['urn'] ?? $_POST['urn'] ?? '');
            if (empty($query)) {
                sendJson(['success' => false, 'error' => 'કૃપા કરીને અરજી રેફરન્સ નંબર અથવા મોબાઈલ નંબર દાખલ કરો'], 400);
            }

            // Check if query is 10-digit mobile or Reference Number
            $cleanMobile = SmsGateway::normalizeIndianMobile($query);

            if ($cleanMobile) {
                $stmt = $pdo->prepare("
                    SELECT a.*, u.full_name as operator_name 
                    FROM ayushman_applications a
                    LEFT JOIN users u ON a.assigned_operator_id = u.id
                    WHERE a.mobile = :q 
                    ORDER BY a.id DESC LIMIT 1
                ");
                $stmt->execute([':q' => $cleanMobile]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT a.*, u.full_name as operator_name 
                    FROM ayushman_applications a
                    LEFT JOIN users u ON a.assigned_operator_id = u.id
                    WHERE UPPER(a.ref_no) = UPPER(:q) 
                    LIMIT 1
                ");
                $stmt->execute([':q' => $query]);
            }

            $app = $stmt->fetch();
            if (!$app) {
                sendJson([
                    'success' => false,
                    'error' => 'આ વિગતો સાથે કોઈ આયુષ્માન અરજી મળી નથી. કૃપા કરીને રેફરન્સ નંબર તપાસો. (No application found for this reference/mobile)'
                ], 404);
            }

            // Fetch corrections
            $stmtCorr = $pdo->prepare("SELECT * FROM ayushman_corrections WHERE application_id = :id");
            $stmtCorr->execute([':id' => $app['id']]);
            $corrections = $stmtCorr->fetchAll();

            // Fetch documents
            $stmtDocs = $pdo->prepare("
                SELECT id, doc_type, doc_title, original_filename, file_size, mime_type, verification_status, verification_note, uploaded_at 
                FROM ayushman_documents 
                WHERE application_id = :id
            ");
            $stmtDocs->execute([':id' => $app['id']]);
            $documents = $stmtDocs->fetchAll();

            // Fetch Timeline History
            $stmtHist = $pdo->prepare("
                SELECT h.*, u.full_name as operator_name 
                FROM ayushman_status_history h
                LEFT JOIN users u ON h.operator_id = u.id
                WHERE h.application_id = :id 
                ORDER BY h.id ASC
            ");
            $stmtHist->execute([':id' => $app['id']]);
            $history = $stmtHist->fetchAll();

            // Public Notes
            $stmtNotes = $pdo->prepare("
                SELECT n.*, u.full_name as operator_name 
                FROM ayushman_notes n
                LEFT JOIN users u ON n.operator_id = u.id
                WHERE n.application_id = :id AND n.is_internal = 0
                ORDER BY n.id DESC
            ");
            $stmtNotes->execute([':id' => $app['id']]);
            $publicNotes = $stmtNotes->fetchAll();

            // Determine Next Steps based on current status
            $nextStepsMap = [
                'submitted' => [
                    'gu' => 'આપની અરજી સ્વીકારાઈ છે. તાલુકા કેન્દ્રના ઓપરેટર દ્વારા દસ્તાવેજોની ચકાસણી કરવામાં આવશે.',
                    'hi' => 'आपका आवेदन प्राप्त हो चुका है। ऑपरेटर द्वारा दस्तावेज़ सत्यापन किया जाएगा।',
                    'en' => 'Application received. Documents will be reviewed by the authorized desk operator.'
                ],
                'awaiting_doc_verification' => [
                    'gu' => 'ઓપરેટર દ્વારા આપના અપલોડ કરેલ દસ્તાવેજોની સત્યતા તપાસાઈ રહી છે.',
                    'hi' => 'ऑपरेटर द्वारा आपके अपलोड किए गए दस्तावेज़ों का परीक्षण किया जा रहा है।',
                    'en' => 'Your uploaded proofs are currently being verified against official parameters.'
                ],
                'additional_docs_required' => [
                    'gu' => 'ધ્યાન આપો: ચકાસણી માટે વધારાનો પુરાવો જરૂરી છે. કૃપા કરીને કિઓસ્ક પર જઈને દસ્તાવેજ ફરી અપલોડ કરો.',
                    'hi' => 'ध्यान दें: सत्यापन हेतु अतिरिक्त दस्तावेज़ आवश्यक है। कृपया पुनः अपलोड करें।',
                    'en' => 'Action Required: Additional document required. Please re-upload the requested proof.'
                ],
                'under_operator_review' => [
                    'gu' => 'ઓપરેટર સમીક્ષા પૂર્ણ કરી રહ્યા છે અને NHA અધિકૃત ચેનલમાં આગળ ધપાવી રહ્યા છે.',
                    'hi' => 'ऑपरेटर समीक्षा कर रहे हैं और NHA अधिकृत चैनल को अग्रसारित कर रहे हैं।',
                    'en' => 'Desk operator is conducting final verification review before dispatch.'
                ],
                'forwarded_to_authorized_channel' => [
                    'gu' => 'અરજી સત્તાવાર PM-JAY પોર્ટલ / જિલ્લા આરોગ્ય વિભાગને અગ્રસિત કરવામાં આવી છે.',
                    'hi' => 'आवेदन आधिकारिक PM-JAY पोर्टल / जिला स्वास्थ्य विभाग को अग्रेषित किया गया है।',
                    'en' => 'Application has been forwarded to the official PM-JAY State Health Agency channel.'
                ],
                'pending_official_approval' => [
                    'gu' => 'સરકારી આરોગ્ય અધિકારી (NHA/SHA) દ્વારા આખરી મંજૂરી પ્રક્રિયા હેઠળ છે.',
                    'hi' => 'सरकारी स्वास्थ्य अधिकारी (NHA/SHA) द्वारा अंतिम अनुमोदन प्रक्रियाधीन है।',
                    'en' => 'Awaiting final government clearance on the National Health Authority portal.'
                ],
                'approved' => [
                    'gu' => 'અભિનંદન! આપની વિનંતી સત્તાવાર રીતે મંજૂર કરવામાં આવી છે. હવે આપ નવું કાર્ડ ડાઉનલોડ કરી શકો છો.',
                    'hi' => 'बधाई! आपका अनुरोध आधिकारिक रूप से स्वीकृत हो चुका है। अब आप नया कार्ड डाउनलोड कर सकते हैं।',
                    'en' => 'Verified Approval: Request officially approved. You can now download your updated Ayushman Card.'
                ],
                'rejected' => [
                    'gu' => 'અરજી અમાન્ય અથવા અયોગ્ય દસ્તાવેજોના કારણે નામંજૂર કરવામાં આવી છે. કૃપા કરીને શેરો વાંચો.',
                    'hi' => 'अमान्य अथवा अपर्याप्त दस्तावेज़ों के कारण आवेदन अस्वीकृत किया गया है।',
                    'en' => 'Request could not be approved due to insufficient or mismatched documentation.'
                ],
                'closed' => [
                    'gu' => 'આ વિનંતી પૂર્ણ થઈ ચૂકી છે.',
                    'hi' => 'यह अनुरोध पूर्ण हो चुका है।',
                    'en' => 'This assistance request workflow is completed and closed.'
                ]
            ];

            $currStatus = $app['status'];
            $nextSteps = $nextStepsMap[$currStatus] ?? $nextStepsMap['submitted'];

            sendJson([
                'success' => true,
                'application' => [
                    'id' => (int)$app['id'],
                    'ref_no' => $app['ref_no'],
                    'reference_number' => $app['ref_no'],
                    'applicant_name' => $app['applicant_name'],
                    'mobile_masked' => substr($app['mobile'], 0, 2) . 'XXXXXX' . substr($app['mobile'], -2),
                    'masked_mobile' => substr($app['mobile'], 0, 2) . 'XXXXXX' . substr($app['mobile'], -2),
                    'district' => $app['district'],
                    'taluka' => $app['taluka'],
                    'village_city' => $app['village_city'],
                    'existing_pmjay_id' => !empty($app['existing_pmjay_id']) ? $app['existing_pmjay_id'] : 'લાગુ નથી (N/A)',
                    'aadhaar_masked' => !empty($app['aadhaar_last4']) ? 'XXXX-XXXX-' . $app['aadhaar_last4'] : 'N/A',
                    'masked_aadhaar' => !empty($app['aadhaar_last4']) ? 'XXXX-XXXX-' . $app['aadhaar_last4'] : 'N/A',
                    'status' => $app['status'],
                    'stage' => $app['stage'],
                    'official_ref_no' => $app['official_ref_no'] ?? null,
                    'official_portal_status' => $app['official_portal_status'] ?? 'Not Linked',
                    'submission_date' => $app['created_at'],
                    'last_updated' => $app['updated_at'],
                    'corrections' => $corrections,
                    'documents' => $documents,
                    'history' => $history,
                    'public_notes' => $publicNotes,
                    'next_steps' => $nextSteps,
                    'disclaimer' => 'આ માહિતી તાલુકા સ્માર્ટ સેવા કેન્દ્રની સ્થાનિક સહાય સ્થિતિ દર્શાવે છે. વાસ્તવિક સરકારનું અંતિમ સ્ટેટસ સત્તાવાર beneficiary.nha.gov.in પોર્ટલ પરથી ચકાસવું.'
                ],
                'timeline' => $history,
                'corrections' => $corrections,
                'documents' => $documents,
                'disclaimer' => 'આ માહિતી તાલુકા સ્માર્ટ સેવા કેન્દ્રની સ્થાનિક સહાય સ્થિતિ દર્શાવે છે. વાસ્તવિક સરકારનું અંતિમ સ્ટેટસ સત્તાવાર beneficiary.nha.gov.in પોર્ટલ પરથી ચકાસવું.'
            ]);
            break;

        // ====================================================================
        // 5. OPERATOR: GET APPLICATIONS (Filtered List with Summary)
        // ====================================================================
        case 'get-applications':
            $operator = requireOperatorSession();

            $statusFilter = trim($_GET['status'] ?? '');
            $search = trim($_GET['search'] ?? '');
            $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
            $page = max(1, (int)($_GET['page'] ?? 1));
            $offset = ($page - 1) * $limit;

            $whereSql = "WHERE 1=1";
            $params = [];

            if (!empty($statusFilter) && $statusFilter !== 'all') {
                $whereSql .= " AND a.status = :st";
                $params[':st'] = $statusFilter;
            }

            if (!empty($search)) {
                $whereSql .= " AND (a.ref_no LIKE :s OR a.applicant_name LIKE :s OR a.mobile LIKE :s OR a.district LIKE :s)";
                $params[':s'] = '%' . $search . '%';
            }

            // Summary metrics
            $statsStmt = $pdo->query("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) as submitted_count,
                    SUM(CASE WHEN status = 'awaiting_doc_verification' THEN 1 ELSE 0 END) as awaiting_count,
                    SUM(CASE WHEN status = 'additional_docs_required' THEN 1 ELSE 0 END) as corrections_needed_count,
                    SUM(CASE WHEN status = 'forwarded_to_authorized_channel' OR status = 'pending_official_approval' THEN 1 ELSE 0 END) as forwarded_count,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_count
                FROM ayushman_applications
            ");
            $metrics = $statsStmt->fetch();

            // Total matching count
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM ayushman_applications a {$whereSql}");
            $stmtCount->execute($params);
            $totalFiltered = (int)$stmtCount->fetchColumn();

            // Paginated items
            $stmtList = $pdo->prepare("
                SELECT a.*, 
                       (SELECT COUNT(*) FROM ayushman_documents d WHERE d.application_id = a.id) as doc_count,
                       (SELECT COUNT(*) FROM ayushman_corrections c WHERE c.application_id = a.id) as corr_count
                FROM ayushman_applications a
                {$whereSql}
                ORDER BY a.id DESC
                LIMIT {$limit} OFFSET {$offset}
            ");
            $stmtList->execute($params);
            $applications = $stmtList->fetchAll();

            foreach ($applications as &$appItem) {
                $appItem['reference_number'] = $appItem['ref_no'];
                $appItem['mobile_number'] = $appItem['mobile'];
                $appItem['document_count'] = (int)($appItem['doc_count'] ?? 0);
            }
            unset($appItem);

            sendJson([
                'success' => true,
                'metrics' => [
                    'total' => (int)($metrics['total'] ?? 0),
                    'submitted' => (int)($metrics['submitted_count'] ?? 0),
                    'awaiting' => (int)($metrics['awaiting_count'] ?? 0),
                    'corrections_needed' => (int)($metrics['corrections_needed_count'] ?? 0),
                    'forwarded' => (int)($metrics['forwarded_count'] ?? 0),
                    'approved' => (int)($metrics['approved_count'] ?? 0),
                    'rejected' => (int)($metrics['rejected_count'] ?? 0)
                ],
                'applications' => $applications,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total_records' => $totalFiltered,
                    'total_pages' => ceil($totalFiltered / $limit)
                ]
            ]);
            break;

        // ====================================================================
        // 6. OPERATOR: GET APPLICATION DETAIL
        // ====================================================================
        case 'get-application-detail':
            $operator = requireOperatorSession();
            $appId = (int)($_GET['id'] ?? 0);

            if ($appId <= 0) {
                sendJson(['success' => false, 'error' => 'માન્ય અરજી ID દાખલ કરો'], 400);
            }

            $stmtApp = $pdo->prepare("
                SELECT a.*, u.full_name as operator_name 
                FROM ayushman_applications a
                LEFT JOIN users u ON a.assigned_operator_id = u.id
                WHERE a.id = :id
            ");
            $stmtApp->execute([':id' => $appId]);
            $app = $stmtApp->fetch();

            if (!$app) {
                sendJson(['success' => false, 'error' => 'અરજી મળી નથી'], 404);
            }

            // Corrections
            $stmtCorr = $pdo->prepare("SELECT * FROM ayushman_corrections WHERE application_id = :id");
            $stmtCorr->execute([':id' => $appId]);
            $corrections = $stmtCorr->fetchAll();

            // Documents with Signed Preview URLs
            $stmtDocs = $pdo->prepare("SELECT * FROM ayushman_documents WHERE application_id = :id");
            $stmtDocs->execute([':id' => $appId]);
            $rawDocs = $stmtDocs->fetchAll();

            $docsWithUrls = [];
            foreach ($rawDocs as $d) {
                $exp = time() + 3600; // 1 hour token
                $sig = hash_hmac('sha256', $d['id'] . $exp, $HMAC_SECRET);
                $previewUrl = "/backend/api/ayushman.php?action=view-doc&doc_id={$d['id']}&exp={$exp}&sig={$sig}";
                
                $d['preview_url'] = $previewUrl;
                $d['file_size_formatted'] = round($d['file_size'] / 1024, 1) . ' KB';
                $docsWithUrls[] = $d;
            }

            // History
            $stmtHist = $pdo->prepare("
                SELECT h.*, u.full_name as operator_name 
                FROM ayushman_status_history h
                LEFT JOIN users u ON h.operator_id = u.id
                WHERE h.application_id = :id 
                ORDER BY h.id ASC
            ");
            $stmtHist->execute([':id' => $appId]);
            $history = $stmtHist->fetchAll();

            // Notes
            $stmtNotes = $pdo->prepare("
                SELECT n.*, u.full_name as operator_name 
                FROM ayushman_notes n
                LEFT JOIN users u ON n.operator_id = u.id
                WHERE n.application_id = :id 
                ORDER BY n.id DESC
            ");
            $stmtNotes->execute([':id' => $appId]);
            $notes = $stmtNotes->fetchAll();

            // Audit Logs
            $stmtAudit = $pdo->prepare("
                SELECT l.*, u.full_name as operator_name 
                FROM ayushman_audit_logs l
                LEFT JOIN users u ON l.operator_id = u.id
                WHERE l.application_id = :id 
                ORDER BY l.id DESC LIMIT 20
            ");
            $stmtAudit->execute([':id' => $appId]);
            $auditLogs = $stmtAudit->fetchAll();

            sendJson([
                'success' => true,
                'application' => $app,
                'corrections' => $corrections,
                'documents' => $docsWithUrls,
                'history' => $history,
                'notes' => $notes,
                'audit_logs' => $auditLogs
            ]);
            break;

        // ====================================================================
        // 7. OPERATOR: UPDATE APPLICATION STATUS & WORKFLOW
        // ====================================================================
        case 'update-status':
            $operator = requireOperatorSession();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJson(['success' => false, 'error' => 'POST method required'], 405);
            }

            $appId = (int)($_POST['application_id'] ?? 0);
            $newStatus = trim($_POST['status'] ?? '');
            $remarks = sanitizeInput($_POST['remarks'] ?? '');
            $officialRef = sanitizeInput($_POST['official_ref_no'] ?? '');

            $validStatuses = [
                'draft', 'submitted', 'awaiting_doc_verification', 'additional_docs_required',
                'under_operator_review', 'forwarded_to_authorized_channel', 'pending_official_approval',
                'approved', 'rejected', 'closed'
            ];

            if ($appId <= 0 || !in_array($newStatus, $validStatuses)) {
                sendJson(['success' => false, 'error' => 'અમાન્ય અરજી ID અથવા સ્ટેટ્સ (Invalid status or ID)'], 400);
            }

            $stmtApp = $pdo->prepare("SELECT * FROM ayushman_applications WHERE id = :id LIMIT 1");
            $stmtApp->execute([':id' => $appId]);
            $currentApp = $stmtApp->fetch();

            if (!$currentApp) {
                sendJson(['success' => false, 'error' => 'અરજી મળી નથી'], 404);
            }

            $fromStatus = $currentApp['status'];

            // Update application
            $stmtUpdate = $pdo->prepare("
                UPDATE ayushman_applications 
                SET status = :st, 
                    official_ref_no = COALESCE(NULLIF(:oref, ''), official_ref_no),
                    assigned_operator_id = :op,
                    updated_at = datetime('now', 'localtime')
                WHERE id = :id
            ");
            $stmtUpdate->execute([
                ':st' => $newStatus,
                ':oref' => $officialRef,
                ':op' => $operator['id'],
                ':id' => $appId
            ]);

            // Add to status history
            $stmtHist = $pdo->prepare("
                INSERT INTO ayushman_status_history (
                    application_id, from_status, to_status, remarks, operator_id, created_at
                ) VALUES (
                    :id, :from_st, :to_st, :rem, :op, datetime('now', 'localtime')
                )
            ");
            $stmtHist->execute([
                ':id' => $appId,
                ':from_st' => $fromStatus,
                ':to_st' => $newStatus,
                ':rem' => !empty($remarks) ? $remarks : "સ્ટેટ્સ બદલાયું: {$fromStatus} -> {$newStatus}",
                ':op' => $operator['id']
            ]);

            auditAyushmanAction($pdo, $appId, $operator['id'], 'UPDATE_STATUS', [
                'from_status' => $fromStatus,
                'to_status' => $newStatus,
                'remarks' => $remarks,
                'official_ref_no' => $officialRef
            ], $clientIp);

            sendJson([
                'success' => true,
                'message' => "અરજીનું સ્ટેટ્સ સફળતાપૂર્વક અપડેટ થયું: {$newStatus}",
                'status' => $newStatus,
                'new_status' => $newStatus
            ]);
            break;

        // ====================================================================
        // 8. OPERATOR: VERIFY INDIVIDUAL DOCUMENT
        // ====================================================================
        case 'verify-document':
            $operator = requireOperatorSession();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJson(['success' => false, 'error' => 'POST method required'], 405);
            }

            $docId = (int)($_POST['doc_id'] ?? 0);
            $vStatus = trim($_POST['verification_status'] ?? '');
            $vNote = sanitizeInput($_POST['verification_note'] ?? $_POST['remarks'] ?? '');

            if ($docId <= 0 || !in_array($vStatus, ['pending', 'verified', 'rejected', 'reupload_needed'])) {
                sendJson(['success' => false, 'error' => 'અમાન્ય દસ્તાવેજ અથવા સ્ટેટ્સ'], 400);
            }

            $stmtDoc = $pdo->prepare("SELECT * FROM ayushman_documents WHERE id = :id");
            $stmtDoc->execute([':id' => $docId]);
            $doc = $stmtDoc->fetch();

            if (!$doc) {
                sendJson(['success' => false, 'error' => 'દસ્તાવેજ મળ્યો નથી'], 404);
            }

            $stmtUpd = $pdo->prepare("
                UPDATE ayushman_documents 
                SET verification_status = :st, verification_note = :note 
                WHERE id = :id
            ");
            $stmtUpd->execute([
                ':st' => $vStatus,
                ':note' => $vNote,
                ':id' => $docId
            ]);

            auditAyushmanAction($pdo, (int)$doc['application_id'], $operator['id'], 'VERIFY_DOCUMENT', [
                'doc_id' => $docId,
                'status' => $vStatus,
                'note' => $vNote
            ], $clientIp);

            sendJson([
                'success' => true,
                'message' => "દસ્તાવેજ ચકાસણી સાચવી લેવામાં આવી: {$vStatus}",
                'verification_status' => $vStatus
            ]);
            break;

        // ====================================================================
        // 9. OPERATOR: REQUEST ADDITIONAL DOCUMENTS
        // ====================================================================
        case 'request-additional-doc':
            $operator = requireOperatorSession();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJson(['success' => false, 'error' => 'POST method required'], 405);
            }

            $appId = (int)($_POST['application_id'] ?? 0);
            $requiredDocName = sanitizeInput($_POST['required_doc_name'] ?? $_POST['requested_documents'] ?? '');
            $reason = sanitizeInput($_POST['reason'] ?? $_POST['instructions'] ?? 'ચકાસણી માટે જરૂરી');

            if ($appId <= 0 || empty($requiredDocName)) {
                sendJson(['success' => false, 'error' => 'દસ્તાવેજનું નામ અને કારણ આપવું જરૂરી છે'], 400);
            }

            $stmtApp = $pdo->prepare("SELECT * FROM ayushman_applications WHERE id = :id");
            $stmtApp->execute([':id' => $appId]);
            $app = $stmtApp->fetch();

            if (!$app) {
                sendJson(['success' => false, 'error' => 'અરજી મળી નથી'], 404);
            }

            $fromStatus = $app['status'];

            // Update status to additional_docs_required
            $pdo->prepare("
                UPDATE ayushman_applications 
                SET status = 'additional_docs_required', updated_at = datetime('now', 'localtime') 
                WHERE id = :id
            ")->execute([':id' => $appId]);

            $remarks = "વધારાના દસ્તાવેજની માંગણી: {$requiredDocName}. કારણ: {$reason}";

            // Insert into history
            $pdo->prepare("
                INSERT INTO ayushman_status_history (
                    application_id, from_status, to_status, remarks, operator_id, created_at
                ) VALUES (
                    :id, :from_st, 'additional_docs_required', :rem, :op, datetime('now', 'localtime')
                )
            ")->execute([
                ':id' => $appId,
                ':from_st' => $fromStatus,
                ':rem' => $remarks,
                ':op' => $operator['id']
            ]);

            // Add public note visible to citizen in tracking
            $pdo->prepare("
                INSERT INTO ayushman_notes (
                    application_id, operator_id, note_text, is_internal, created_at
                ) VALUES (
                    :id, :op, :note, 0, datetime('now', 'localtime')
                )
            ")->execute([
                ':id' => $appId,
                ':op' => $operator['id'],
                ':note' => "ઓપરેટર સૂચના: કૃપા કરીને '{$requiredDocName}' સત્વરે અપલોડ કરો. વિગત: {$reason}"
            ]);

            auditAyushmanAction($pdo, $appId, $operator['id'], 'REQUEST_ADDITIONAL_DOC', [
                'doc_name' => $requiredDocName,
                'reason' => $reason
            ], $clientIp);

            sendJson([
                'success' => true,
                'message' => 'વધારાના દસ્તાવેજ માટે વિનંતી સફળતાપૂર્વક નોંધાઈ છે.',
                'new_status' => 'additional_docs_required'
            ]);
            break;

        // ====================================================================
        // 10. OPERATOR: ADD INTERNAL OR PUBLIC NOTE
        // ====================================================================
        case 'add-note':
            $operator = requireOperatorSession();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendJson(['success' => false, 'error' => 'POST method required'], 405);
            }

            $appId = (int)($_POST['application_id'] ?? 0);
            $noteText = sanitizeInput($_POST['note_text'] ?? '');
            $isInternal = isset($_POST['is_internal']) ? (!empty($_POST['is_internal']) ? 1 : 0) : (!empty($_POST['is_public']) ? 0 : 1);

            if ($appId <= 0 || empty($noteText)) {
                sendJson(['success' => false, 'error' => 'નોંધ લખવી જરૂરી છે (Note text required)'], 400);
            }

            $stmtNote = $pdo->prepare("
                INSERT INTO ayushman_notes (application_id, operator_id, note_text, is_internal, created_at)
                VALUES (:id, :op, :txt, :int, datetime('now', 'localtime'))
            ");
            $stmtNote->execute([
                ':id' => $appId,
                ':op' => $operator['id'],
                ':txt' => $noteText,
                ':int' => $isInternal
            ]);

            auditAyushmanAction($pdo, $appId, $operator['id'], 'ADD_NOTE', [
                'is_internal' => $isInternal
            ], $clientIp);

            sendJson(['success' => true, 'message' => 'નોંધ સાચવી લેવામાં આવી છે.']);
            break;

        // ====================================================================
        // 11. SECURE DOCUMENT STREAMING (Authenticated or Signed Token)
        // ====================================================================
        case 'view-doc':
            $docId = (int)($_GET['doc_id'] ?? 0);
            $exp = (int)($_GET['exp'] ?? 0);
            $sig = $_GET['sig'] ?? '';

            $isAuth = false;

            // 1. Check logged-in Operator session
            if (isset($_SESSION['role']) && in_array($_SESSION['role'], ['operator', 'supervisor', 'admin'])) {
                $isAuth = true;
            }

            // 2. Or verify single-use signed HMAC link
            if (!$isAuth) {
                if (!empty($sig) && $exp > time()) {
                    $expectedSig = hash_hmac('sha256', $docId . $exp, $HMAC_SECRET);
                    if (hash_equals($expectedSig, $sig)) {
                        $isAuth = true;
                    }
                }
            }

            if (!$isAuth) {
                http_response_code(403);
                echo "Unauthorized: Access to sensitive verification document is protected by security controls.";
                exit;
            }

            $stmtDoc = $pdo->prepare("SELECT * FROM ayushman_documents WHERE id = :id");
            $stmtDoc->execute([':id' => $docId]);
            $doc = $stmtDoc->fetch();

            if (!$doc) {
                http_response_code(404);
                echo "Document record not found.";
                exit;
            }

            $filePath = $STORAGE_DIR . '/' . $doc['stored_filename'];
            if (!file_exists($filePath)) {
                http_response_code(404);
                echo "File not found on secure storage disk.";
                exit;
            }

            auditAyushmanAction($pdo, (int)$doc['application_id'], $_SESSION['user_id'] ?? null, 'VIEW_DOCUMENT', [
                'doc_id' => $docId,
                'doc_title' => $doc['doc_title']
            ], $clientIp);

            // Stream file with inline content disposition
            header('Content-Type: ' . $doc['mime_type']);
            header('Content-Length: ' . filesize($filePath));
            header('Content-Disposition: inline; filename="' . basename($doc['original_filename']) . '"');
            header('Cache-Control: private, max-age=300');
            readfile($filePath);
            exit;

        // ====================================================================
        // 12. EXPORT SANITIZED OPERATIONAL REPORT (CSV)
        // ====================================================================
        case 'export-report':
            $operator = requireOperatorSession();

            $status = trim($_GET['status'] ?? '');
            $whereSql = "WHERE 1=1";
            $params = [];
            if (!empty($status) && $status !== 'all') {
                $whereSql .= " AND status = :st";
                $params[':st'] = $status;
            }

            $stmt = $pdo->prepare("
                SELECT ref_no, applicant_name, state, district, taluka, village_city, 
                       status, stage, official_ref_no, created_at, updated_at 
                FROM ayushman_applications 
                {$whereSql} 
                ORDER BY id DESC
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="ayushman_applications_report_' . date('Ymd_His') . '.csv"');

            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Excel in Gujarati/Hindi
            fputs($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Reference No', 'Applicant Name', 'State', 'District', 'Taluka', 'Village/City', 'Status', 'Stage', 'Official Portal Ref', 'Submission Date', 'Last Updated']);

            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['ref_no'],
                    $r['applicant_name'],
                    $r['state'],
                    $r['district'],
                    $r['taluka'],
                    $r['village_city'],
                    $r['status'],
                    $r['stage'],
                    $r['official_ref_no'] ?? 'N/A',
                    $r['created_at'],
                    $r['updated_at']
                ]);
            }
            fclose($out);
            exit;

        // ====================================================================
        // 13. STATS (Kiosk Summary Metrics)
        // ====================================================================
        case 'stats':
            $stmt = $pdo->query("
                SELECT 
                    COUNT(*) as total_requests,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as verified_approved,
                    SUM(CASE WHEN status = 'forwarded_to_authorized_channel' OR status = 'pending_official_approval' THEN 1 ELSE 0 END) as official_forwarded,
                    SUM(CASE WHEN status = 'submitted' OR status = 'awaiting_doc_verification' THEN 1 ELSE 0 END) as in_verification
                FROM ayushman_applications
            ");
            $metrics = $stmt->fetch();

            sendJson([
                'success' => true,
                'stats' => [
                    'total_requests' => (int)($metrics['total_requests'] ?? 0),
                    'verified_approved' => (int)($metrics['verified_approved'] ?? 0),
                    'official_forwarded' => (int)($metrics['official_forwarded'] ?? 0),
                    'in_verification' => (int)($metrics['in_verification'] ?? 0)
                ]
            ]);
            break;

        default:
            sendJson(['success' => false, 'error' => 'અમાન્ય ક્રિયા (Invalid action)'], 400);
    }
} catch (Exception $e) {
    sendJson(['success' => false, 'error' => 'સર્વર ક્ષતિ: ' . $e->getMessage()], 500);
}
