<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * SQLite Schema Initializer & Gujarati Data Seeder
 */

function initializeDatabase(PDO $pdo): void {
    // 1. Create Services Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS services (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE NOT NULL,
            category_gu TEXT NOT NULL,
            category_en TEXT NOT NULL,
            title_gu TEXT NOT NULL,
            title_en TEXT NOT NULL,
            description_gu TEXT,
            description_en TEXT,
            icon TEXT,
            fee REAL DEFAULT 0.00,
            sla_days INTEGER DEFAULT 1,
            required_docs_json TEXT NOT NULL,
            form_fields_json TEXT NOT NULL,
            is_active INTEGER DEFAULT 1,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");

    // 2. Create Users / Government Operators Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            full_name TEXT NOT NULL,
            role TEXT NOT NULL CHECK(role IN ('operator', 'supervisor', 'admin')),
            taluka_office TEXT NOT NULL,
            counter_no TEXT DEFAULT 'કાઉન્ટર ૧',
            is_active INTEGER DEFAULT 1,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");

    // 3. Create Applications Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            urn TEXT UNIQUE NOT NULL,
            token_no TEXT NOT NULL,
            service_id INTEGER NOT NULL REFERENCES services(id),
            citizen_name_gu TEXT NOT NULL,
            citizen_name_en TEXT NOT NULL,
            mobile TEXT NOT NULL,
            email TEXT,
            aadhaar_hash TEXT NOT NULL,
            aadhaar_last4 TEXT NOT NULL,
            current_details_json TEXT,
            requested_details_json TEXT NOT NULL,
            status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'approved', 'rejected', 'send_back')),
            priority TEXT DEFAULT 'normal',
            taluka_office TEXT NOT NULL,
            operator_id INTEGER REFERENCES users(id),
            decision_date TEXT,
            rejection_reason_gu TEXT,
            rejection_reason_en TEXT,
            operator_remarks TEXT,
            ip_address TEXT,
            created_at TEXT DEFAULT (datetime('now', 'localtime')),
            updated_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");

    // 4. Create Documents Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER NOT NULL REFERENCES applications(id) ON DELETE CASCADE,
            doc_type TEXT NOT NULL,
            doc_title_gu TEXT NOT NULL,
            doc_title_en TEXT NOT NULL,
            file_name TEXT NOT NULL,
            file_path TEXT NOT NULL,
            mime_type TEXT NOT NULL,
            file_size INTEGER NOT NULL,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");

    // 5. Create Audit Logs Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER NOT NULL REFERENCES applications(id),
            user_id INTEGER REFERENCES users(id),
            action TEXT NOT NULL,
            previous_status TEXT,
            new_status TEXT NOT NULL,
            remarks TEXT,
            ip_address TEXT,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");

    // 6. Create OTP Verifications & Rate Limits Tables
    require_once __DIR__ . '/migrate.php';
    runMigrations($pdo);

    // Seed Services
    $stmtService = $pdo->prepare("
        INSERT OR IGNORE INTO services (code, category_gu, category_en, title_gu, title_en, description_gu, description_en, icon, fee, sla_days, required_docs_json, form_fields_json)
        VALUES (:code, :cat_gu, :cat_en, :title_gu, :title_en, :desc_gu, :desc_en, :icon, :fee, :sla, :docs, :fields)
    ");

    $services = [
        [
            'code' => 'AADHAAR_NAME',
            'cat_gu' => 'આધાર સેવાઓ',
            'cat_en' => 'Aadhaar Services',
            'title_gu' => 'નામ સુધારણા (નામ બદલવું)',
            'title_en' => 'Name Correction / Update',
            'desc_gu' => 'આધાર કાર્ડમાં અરજદારના નામની જોડણી અથવા લગ્ન પછીનું નામ બદલવા માટેની અરજી.',
            'desc_en' => 'Update or correct spelling of applicant name or change surname post marriage.',
            'icon' => 'user-edit',
            'fee' => 50.00,
            'sla' => 2,
            'docs' => json_encode([
                [
                    'name_gu' => 'ઓળખનો માન્ય પુરાવો (POI)',
                    'name_en' => 'Proof of Identity (POI)',
                    'mandatory' => true,
                    'options' => ['ચૂંટણી ઓળખકાર્ડ (Voter ID)', 'પાસપોર્ટ (Passport)', 'પાન કાર્ડ (PAN Card)', 'ડ્રાઇવિંગ લાઇસન્સ (Driving License)', 'ગેઝેટ નોટિફિકેશન (Gazette Notification)']
                ],
                [
                    'name_gu' => 'પાસપોર્ટ સાઇઝનો તાજો ફોટો',
                    'name_en' => 'Recent Passport Photograph',
                    'mandatory' => true,
                    'options' => ['ડિજિટલ ફોટોગ્રાફ / કેમેરા સ્કેન']
                ]
            ], JSON_UNESCAPED_UNICODE),
            'fields' => json_encode([
                ['name' => 'existing_name', 'label_gu' => 'આધાર મુજબ હાલનું પૂરું નામ', 'label_en' => 'Current Name as per Aadhaar', 'type' => 'text', 'required' => true],
                ['name' => 'new_name', 'label_gu' => 'સુધારેલ નવું પૂરું નામ', 'label_en' => 'New Full Name to Update', 'type' => 'text', 'required' => true],
                ['name' => 'reason', 'label_gu' => 'સુધારણાનું કારણ', 'label_en' => 'Reason for Correction', 'type' => 'select', 'options' => ['જોડણી સુધારો (Spelling)', 'લગ્ન બાદ અટક ફેરફાર (Surname change)', 'કાયદેસર નામ બદલવું (Gazette change)']]
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'code' => 'AADHAAR_ADDRESS',
            'cat_gu' => 'આધાર સેવાઓ',
            'cat_en' => 'Aadhaar Services',
            'title_gu' => 'સરનામું બદલવું (રહેઠાણ સુધારણા)',
            'title_en' => 'Address Update / Change',
            'desc_gu' => 'નવા રહેઠાણનું સરનામું, ગામ, તાલુકો અથવા પિનકોડ બદલવા માટેની સત્તાવાર અરજી.',
            'desc_en' => 'Change permanent or present residential address, taluka or pincode in Aadhaar.',
            'icon' => 'home',
            'fee' => 50.00,
            'sla' => 1,
            'docs' => json_encode([
                [
                    'name_gu' => 'સરનામાનો માન્ય પુરાવો (POA)',
                    'name_en' => 'Proof of Address (POA)',
                    'mandatory' => true,
                    'options' => ['લાઇટ બિલ (છેલ્લા ૩ માસનું)', 'વેરા બિલ / મકાન વેરો પહોંચ', 'બેંક પાસબુક (સિક્કા સાથે)', 'રજીસ્ટર્ડ ભાડા કરાર', 'ચૂંટણી ઓળખકાર્ડ']
                ]
            ], JSON_UNESCAPED_UNICODE),
            'fields' => json_encode([
                ['name' => 'house_no', 'label_gu' => 'ઘર / ફ્લેટ નં. અને સોસાયટી', 'label_en' => 'House/Flat No & Society', 'type' => 'text', 'required' => true],
                ['name' => 'village_town', 'label_gu' => 'ગામ / શહેર / વિસ્તાર', 'label_en' => 'Village / City / Area', 'type' => 'text', 'required' => true],
                ['name' => 'taluka', 'label_gu' => 'તાલુકો', 'label_en' => 'Taluka', 'type' => 'text', 'required' => true],
                ['name' => 'district', 'label_gu' => 'જિલ્લો', 'label_en' => 'District', 'type' => 'text', 'required' => true],
                ['name' => 'pincode', 'label_gu' => 'પિનકોડ', 'label_en' => 'Pincode (6-digit)', 'type' => 'number', 'required' => true]
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'code' => 'AADHAAR_DOB',
            'cat_gu' => 'આધાર સેવાઓ',
            'cat_en' => 'Aadhaar Services',
            'title_gu' => 'જન્મ તારીખ સુધારણા (DOB Correction)',
            'title_en' => 'Date of Birth (DOB) Correction',
            'desc_gu' => 'આધાર કાર્ડમાં સાચી જન્મ તારીખ નોંધવા માટે માન્ય જન્મ દાખલા સાથેની અરજી.',
            'desc_en' => 'Update verified Date of Birth in Aadhaar using official Birth Certificate.',
            'icon' => 'calendar-alt',
            'fee' => 50.00,
            'sla' => 2,
            'docs' => json_encode([
                [
                    'name_gu' => 'જન્મ તારીખનો પ્રમાણિત પુરાવો',
                    'name_en' => 'Proof of Date of Birth (DOB Proof)',
                    'mandatory' => true,
                    'options' => ['જન્મ પ્રમાણપત્ર (Birth Certificate)', 'શાળા છોડ્યાનું પ્રમાણપત્ર (School LC)', 'પાસપોર્ટ (Passport)', 'સરકારી સર્વિસ બુક']
                ]
            ], JSON_UNESCAPED_UNICODE),
            'fields' => json_encode([
                ['name' => 'current_dob', 'label_gu' => 'હાલની જન્મ તારીખ', 'label_en' => 'Current DOB as per card', 'type' => 'date', 'required' => true],
                ['name' => 'new_dob', 'label_gu' => 'સાચી નવી જન્મ તારીખ', 'label_en' => 'New Correct DOB', 'type' => 'date', 'required' => true]
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'code' => 'AADHAAR_MOBILE',
            'cat_gu' => 'આધાર સેવાઓ',
            'cat_en' => 'Aadhaar Services',
            'title_gu' => 'મોબાઈલ નંબર & ઈમેલ લિંક કરવો',
            'title_en' => 'Mobile Number & Email Link',
            'desc_gu' => 'ઓટીપી (OTP) તથા સરકારી ઓનલાઇન સેવાઓ મેળવવા માટે સક્રિય મોબાઈલ લિંક કરવો.',
            'desc_en' => 'Link active mobile number and email ID for instant OTP and e-governance verifications.',
            'icon' => 'phone-alt',
            'fee' => 50.00,
            'sla' => 1,
            'docs' => json_encode([
                [
                    'name_gu' => 'અસલ આધાર કાર્ડ / ફોટો ઓળખકાર્ડ',
                    'name_en' => 'Original Aadhaar or Photo ID',
                    'mandatory' => true,
                    'options' => ['અસલ આધાર કાર્ડ', 'ચૂંટણી કાર્ડ']
                ]
            ], JSON_UNESCAPED_UNICODE),
            'fields' => json_encode([
                ['name' => 'new_mobile', 'label_gu' => 'નવો લિંક કરવાનો મોબાઈલ નંબર', 'label_en' => 'New 10-Digit Mobile Number', 'type' => 'tel', 'required' => true],
                ['name' => 'email', 'label_gu' => 'ઈમેલ આઈડી (વૈકલ્પિક)', 'label_en' => 'Email Address (Optional)', 'type' => 'email', 'required' => false]
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'code' => 'REV_INCOME_CERT',
            'cat_gu' => 'મહેસૂલ અને પ્રમાણપત્ર સેવાઓ',
            'cat_en' => 'Revenue & Certificates',
            'title_gu' => 'આવકનો દાખલો (Income Certificate)',
            'title_en' => 'Income Certificate (Mamlatdar)',
            'desc_gu' => 'મામલતદાર કચેરી દ્વારા જારી કરાતો પરિવારની વાર્ષિક આવકનો પ્રમાણપત્ર દાખલો.',
            'desc_en' => 'Official family annual income certificate issued by the Mamlatdar office.',
            'icon' => 'file-invoice-dollar',
            'fee' => 20.00,
            'sla' => 3,
            'docs' => json_encode([
                [
                    'name_gu' => 'આવકનો આધાર પુરાવો',
                    'name_en' => 'Proof of Income',
                    'mandatory' => true,
                    'options' => ['તલાટી મંત્રીનો આવક રિપોર્ટ', 'પગાર સ્લિપ / ફોર્મ ૧૬', 'આઈટી રિટર્ન (ITR)', 'આવક અંગેનું એફિડેવિટ']
                ],
                [
                    'name_gu' => 'રેશન કાર્ડ અને લાઈટ બિલ',
                    'name_en' => 'Ration Card & Electricity Bill',
                    'mandatory' => true,
                    'options' => ['રેશન કાર્ડની નકલ', 'વીજળી બિલ']
                ]
            ], JSON_UNESCAPED_UNICODE),
            'fields' => json_encode([
                ['name' => 'annual_income', 'label_gu' => 'કુલ વાર્ષિક આવક (રૂપિયામાં)', 'label_en' => 'Total Annual Income (INR)', 'type' => 'number', 'required' => true],
                ['name' => 'occupation', 'label_gu' => 'મુખ્ય વ્યવસાય / ધંધો', 'label_en' => 'Primary Occupation / Trade', 'type' => 'text', 'required' => true],
                ['name' => 'purpose', 'label_gu' => 'દાખલાની જરૂરિયાતનો હેતુ', 'label_en' => 'Purpose (Scholarship, Scheme, etc.)', 'type' => 'text', 'required' => true]
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'code' => 'CASTE_CERT',
            'cat_gu' => 'મહેસૂલ અને પ્રમાણપત્ર સેવાઓ',
            'cat_en' => 'Revenue & Certificates',
            'title_gu' => 'જાતિનો દાખલો (Caste Certificate)',
            'title_en' => 'Caste Certificate (SEBC/SC/ST/EWS)',
            'desc_gu' => 'સામાજિક અને શૈક્ષણિક પછાત વર્ગ (SEBC/OBC/SC/ST/EWS) જાતિનું પ્રમાણપત્ર.',
            'desc_en' => 'Official caste and community status certificate for education and reservations.',
            'icon' => 'id-card',
            'fee' => 20.00,
            'sla' => 3,
            'docs' => json_encode([
                [
                    'name_gu' => 'પિતા/કાકાનું શાળા છોડ્યાનું પ્રમાણપત્ર (LC)',
                    'name_en' => 'Father / Uncle School Leaving Certificate (LC)',
                    'mandatory' => true,
                    'options' => ['પિતાનું એલ.સી. (જેમાં જાતિ દર્શાવેલ હોય)', 'દાદાનું એલ.સી. અથવા પેઢીનામું']
                ],
                [
                    'name_gu' => 'અરજદારનું શાળા છોડ્યાનું પ્રમાણપત્ર',
                    'name_en' => 'Applicant School Leaving Certificate',
                    'mandatory' => true,
                    'options' => ['અરજદારનું એલ.સી.']
                ]
            ], JSON_UNESCAPED_UNICODE),
            'fields' => json_encode([
                ['name' => 'category', 'label_gu' => 'વર્ગ / કેટેગરી', 'label_en' => 'Category', 'type' => 'select', 'options' => ['SEBC / સા.શૈ.પ.વ.', 'SC / અનુસૂચિત જાતિ', 'ST / અનુસૂચિત જનજાતિ', 'EWS / આર્થિક નબળો વર્ગ']],
                ['name' => 'sub_caste', 'label_gu' => 'પેટા જ્ઞાતિ (Sub-caste)', 'label_en' => 'Sub-Caste', 'type' => 'text', 'required' => true]
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'code' => 'RATION_MEMBER',
            'cat_gu' => 'અન્ન અને નાગરિક પુરવઠા સેવાઓ',
            'cat_en' => 'Food & Civil Supplies',
            'title_gu' => 'રેશન કાર્ડમાં નામ ઉમેરવું / કમી કરવું',
            'title_en' => 'Ration Card: Add / Remove Member',
            'desc_gu' => 'નવા જન્મેલા બાળક અથવા નવી પરણેલી પુત્રવધૂનું નામ રેશન કાર્ડમાં ઉમેરવાની સેવા.',
            'desc_en' => 'Add newly born child or newly married daughter-in-law to existing ration card.',
            'icon' => 'users',
            'fee' => 0.00,
            'sla' => 2,
            'docs' => json_encode([
                [
                    'name_gu' => 'અસલ રેશન કાર્ડ અને પુરાવો',
                    'name_en' => 'Original Ration Card & Relation Proof',
                    'mandatory' => true,
                    'options' => ['અસલ રેશન કાર્ડની નકલ', 'બાળકનો જન્મ દાખલો / લગ્ન નોંધણી દાખલો']
                ]
            ], JSON_UNESCAPED_UNICODE),
            'fields' => json_encode([
                ['name' => 'ration_card_no', 'label_gu' => 'રેશન કાર્ડ નંબર', 'label_en' => 'Ration Card Number', 'type' => 'text', 'required' => true],
                ['name' => 'member_name', 'label_gu' => 'ઉમેરવા/કમી કરવા વાળા સભ્યનું નામ', 'label_en' => 'Member Full Name', 'type' => 'text', 'required' => true],
                ['name' => 'relation', 'label_gu' => 'કુટુંબના વડા સાથે સંબંધ', 'label_en' => 'Relation to Head of Family', 'type' => 'text', 'required' => true]
            ], JSON_UNESCAPED_UNICODE)
        ]
    ];

    foreach ($services as $srv) {
        $stmtService->execute([
            ':code' => $srv['code'],
            ':cat_gu' => $srv['cat_gu'],
            ':cat_en' => $srv['cat_en'],
            ':title_gu' => $srv['title_gu'],
            ':title_en' => $srv['title_en'],
            ':desc_gu' => $srv['desc_gu'],
            ':desc_en' => $srv['desc_en'],
            ':icon' => $srv['icon'],
            ':fee' => $srv['fee'],
            ':sla' => $srv['sla'],
            ':docs' => $srv['docs'],
            ':fields' => $srv['fields']
        ]);
    }

    // Seed Operators & Supervisors
    $stmtUser = $pdo->prepare("
        INSERT OR IGNORE INTO users (username, password_hash, full_name, role, taluka_office, counter_no)
        VALUES (:username, :password, :name, :role, :office, :counter)
    ");

    $users = [
        [
            'username' => 'operator1',
            'password' => password_hash('Seva@2026', PASSWORD_BCRYPT),
            'name' => 'હરેશભાઈ પટેલ (Desk Operator)',
            'role' => 'operator',
            'office' => 'તાલુકા સેવા સદન - સાણંદ (અમદાવાદ)',
            'counter' => 'કાઉન્ટર નં. ૩ (નાગરિક સહાય)'
        ],
        [
            'username' => 'mamlatdar1',
            'password' => password_hash('Officer@2026', PASSWORD_BCRYPT),
            'name' => 'શ્રી પી. કે. જોષી (નાયબ મામલતદાર)',
            'role' => 'supervisor',
            'office' => 'તાલુકા સેવા સદન - સાણંદ (અમદાવાદ)',
            'counter' => 'ચકાસણી & મંજૂરી કક્ષ'
        ]
    ];

    foreach ($users as $u) {
        $stmtUser->execute([
            ':username' => $u['username'],
            ':password' => $u['password'],
            ':name' => $u['name'],
            ':role' => $u['role'],
            ':office' => $u['office'],
            ':counter' => $u['counter']
        ]);
    }

    // Seed Sample Citizen Applications for Demo & Verification
    $salt = "SmartSevaGujarat_GSDC_2026";
    $sampleApps = [
        [
            'urn' => 'GUJ-TSS-2026-894102',
            'token_no' => 'T-014',
            'service_id' => 1, // Name change
            'citizen_name_gu' => 'રમેશકુમાર પ્રવિણચંદ્ર પરમાર',
            'citizen_name_en' => 'Rameshkumar Pravinchandra Parmar',
            'mobile' => '9825012345',
            'email' => 'ramesh.parmar@example.com',
            'aadhaar_raw' => '452187965412',
            'current' => json_encode(['name' => 'રમેશ પી. પરમાર', 'spelling' => 'Ramesh P Parmar']),
            'requested' => json_encode(['new_name' => 'રમેશકુમાર પ્રવિણચંદ્ર પરમાર', 'reason' => 'જોડણી સુધારો']),
            'status' => 'pending',
            'priority' => 'normal',
            'taluka' => 'તાલુકા સેવા સદન - સાણંદ',
            'doc_title_gu' => 'ચૂંટણી ઓળખકાર્ડ (Voter ID)',
            'doc_title_en' => 'Voter Identity Card',
            'file_name' => 'sample_voter_id.svg',
            'created_at' => date('Y-m-d H:i:s', strtotime('-45 minutes'))
        ],
        [
            'urn' => 'GUJ-TSS-2026-894103',
            'token_no' => 'T-015',
            'service_id' => 2, // Address change
            'citizen_name_gu' => 'ગીતાબેન અરવિંદભાઈ સોલંકી',
            'citizen_name_en' => 'Gitaben Arvindbhai Solanki',
            'mobile' => '9898123456',
            'email' => 'gitaben.solanki@example.com',
            'aadhaar_raw' => '784512369854',
            'current' => json_encode(['old_address' => '૪૨, પટેલ વાસ, મોડાસા, સાબરકાંઠા']),
            'requested' => json_encode(['house_no' => 'બી-૧૪, શ્રીનાથજી સોસાયટી', 'village_town' => 'સાણંદ', 'taluka' => 'સાણંદ', 'district' => 'અમદાવાદ', 'pincode' => '382110']),
            'status' => 'pending',
            'priority' => 'senior_citizen',
            'taluka' => 'તાલુકા સેવા સદન - સાણંદ',
            'doc_title_gu' => 'વીજળી બિલ (યુજીવીસીએલ - UGVCL)',
            'doc_title_en' => 'Electricity Bill',
            'file_name' => 'sample_light_bill.svg',
            'created_at' => date('Y-m-d H:i:s', strtotime('-25 minutes'))
        ],
        [
            'urn' => 'GUJ-TSS-2026-894088',
            'token_no' => 'T-008',
            'service_id' => 5, // Income cert
            'citizen_name_gu' => 'કલ્પેશભાઈ મોહનભાઈ દેસાઈ',
            'citizen_name_en' => 'Kalpeshbhai Mohanbhai Desai',
            'mobile' => '9712345678',
            'email' => 'kalpesh.desai@example.com',
            'aadhaar_raw' => '965412387410',
            'current' => json_encode(['last_income' => '₹ 80,000']),
            'requested' => json_encode(['annual_income' => '120000', 'occupation' => 'ખેતી અને પશુપાલન', 'purpose' => 'વિદ્યાર્થી સ્કોલરશીપ સહાય']),
            'status' => 'approved',
            'priority' => 'normal',
            'taluka' => 'તાલુકા સેવા સદન - સાણંદ',
            'doc_title_gu' => 'તલાટી મંત્રીનો પંચનામા રિપોર્ટ',
            'doc_title_en' => 'Talati Panchnama Report',
            'file_name' => 'sample_income_report.svg',
            'created_at' => date('Y-m-d H:i:s', strtotime('-3 hours'))
        ]
    ];

    $stmtApp = $pdo->prepare("
        INSERT OR IGNORE INTO applications (urn, token_no, service_id, citizen_name_gu, citizen_name_en, mobile, email, aadhaar_hash, aadhaar_last4, current_details_json, requested_details_json, status, priority, taluka_office, created_at, updated_at)
        VALUES (:urn, :token, :service_id, :name_gu, :name_en, :mobile, :email, :a_hash, :a_last4, :current, :requested, :status, :priority, :taluka, :created, :created)
    ");

    $stmtDoc = $pdo->prepare("
        INSERT OR IGNORE INTO documents (application_id, doc_type, doc_title_gu, doc_title_en, file_name, file_path, mime_type, file_size)
        VALUES (:app_id, :doc_type, :title_gu, :title_en, :name, :path, :mime, :size)
    ");

    $stmtAudit = $pdo->prepare("
        INSERT OR IGNORE INTO audit_logs (application_id, user_id, action, previous_status, new_status, remarks, ip_address, created_at)
        VALUES (:app_id, :user_id, :action, :prev, :new, :remarks, '127.0.0.1', :created)
    ");

    foreach ($sampleApps as $app) {
        $aHash = hash('sha256', $app['aadhaar_raw'] . $salt);
        $aLast4 = substr($app['aadhaar_raw'], -4);

        $stmtApp->execute([
            ':urn' => $app['urn'],
            ':token' => $app['token_no'],
            ':service_id' => $app['service_id'],
            ':name_gu' => $app['citizen_name_gu'],
            ':name_en' => $app['citizen_name_en'],
            ':mobile' => $app['mobile'],
            ':email' => $app['email'],
            ':a_hash' => $aHash,
            ':a_last4' => $aLast4,
            ':current' => $app['current'],
            ':requested' => $app['requested'],
            ':status' => $app['status'],
            ':priority' => $app['priority'],
            ':taluka' => $app['taluka'],
            ':created' => $app['created_at']
        ]);

        $appId = (int)$pdo->lastInsertId();
        if ($appId > 0) {
            // Add document
            $stmtDoc->execute([
                ':app_id' => $appId,
                ':doc_type' => 'identity_proof',
                ':title_gu' => $app['doc_title_gu'],
                ':title_en' => $app['doc_title_en'],
                ':name' => $app['file_name'],
                ':path' => 'uploads/' . $app['file_name'],
                ':mime' => 'image/png',
                ':size' => 245600
            ]);

            // Add initial audit log
            $stmtAudit->execute([
                ':app_id' => $appId,
                ':user_id' => null,
                ':action' => 'KIOSK_SUBMITTED',
                ':prev' => null,
                ':new' => 'pending',
                ':remarks' => 'નાગરિક દ્વારા કિઓસ્ક મશીનથી સફળ સબમિશન (Citizen submitted via Kiosk)',
                ':created' => $app['created_at']
            ]);

            if ($app['status'] === 'approved') {
                $stmtAudit->execute([
                    ':app_id' => $appId,
                    ':user_id' => 2,
                    ':action' => 'APPROVED',
                    ':prev' => 'pending',
                    ':new' => 'approved',
                    ':remarks' => 'તમામ આધાર પુરાવા યોગ્ય હોવાથી અરજી મંજૂર કરવામાં આવી. (Approved by Mamlatdar)',
                    ':created' => date('Y-m-d H:i:s', strtotime('-1 hour'))
                ]);
            }
        }
    }
}
