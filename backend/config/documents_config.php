<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Document Management & Security Configuration Layer
 * 
 * Compliant with Gujarat IT Department, Indian IT Act 2000,
 * and CERT-In Security Guidelines for Digital Governance Portals.
 */

declare(strict_types=1);

require_once __DIR__ . '/env.php';
loadEnv();

class DocumentConfig {
    public const MAX_FILE_SIZE_BYTES = 10485760; // 10 MB Default
    public const MAX_BATCH_SIZE_BYTES = 52428800; // 50 MB Total batch
    public const MAX_DOCUMENTS_PER_APP = 12;

    public static function getMaxFileSizeBytes(): int {
        return (int)env('DOC_MAX_FILE_SIZE_BYTES', (string)self::MAX_FILE_SIZE_BYTES);
    }

    public static function getMaxBatchSizeBytes(): int {
        return (int)env('DOC_MAX_BATCH_SIZE_BYTES', (string)self::MAX_BATCH_SIZE_BYTES);
    }

    public static function getAllowedMimeTypes(): array {
        $envMimes = env('DOC_ALLOWED_MIME_TYPES', '');
        if (!empty($envMimes)) {
            return array_map('trim', explode(',', $envMimes));
        }
        return [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp'
        ];
    }

    public static function getAllowedExtensions(): array {
        $envExts = env('DOC_ALLOWED_EXTENSIONS', '');
        if (!empty($envExts)) {
            return array_map('trim', explode(',', strtolower($envExts)));
        }
        return ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    }

    public static function getStorageDirectory(): string {
        $dir = realpath(__DIR__ . '/../storage/documents');
        if ($dir && is_dir($dir) && is_writable($dir)) {
            return $dir;
        }
        $fallback = __DIR__ . '/../storage/documents';
        if (!is_dir($fallback)) {
            @mkdir($fallback, 0755, true);
        }
        if (is_dir($fallback) && is_writable($fallback)) {
            return $fallback;
        }
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'smart_seva_documents';
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0777, true);
        }
        return $tmpDir;
    }

    /**
     * Standard Verified Document Categories
     */
    public static function getCategories(): array {
        return [
            'identity_proof' => [
                'code' => 'identity_proof',
                'name_gu' => 'ઓળખનો માન્ય પુરાવો (POI - ચૂંટણી કાર્ડ / પાન / પાસપોર્ટ)',
                'name_en' => 'Proof of Identity (POI - Voter ID / PAN / Passport)',
                'name_hi' => 'पहचान का मान्य प्रमाण (POI - वोटर कार्ड / पैन / पासपोर्ट)',
                'icon' => '🪪',
                'allow_multiple' => true,
                'description_gu' => 'ચૂંટણી કાર્ડ, પાન કાર્ડ, પાસપોર્ટ અથવા ડ્રાઇવિંગ લાઇસન્સ',
                'description_en' => 'Voter ID, PAN Card, Passport or Driving License'
            ],
            'address_proof' => [
                'code' => 'address_proof',
                'name_gu' => 'સરનામાનો માન્ય પુરાવો (POA - લાઇટ બિલ / વેરા બિલ / ભાડા કરાર)',
                'name_en' => 'Proof of Address (POA - Electricity Bill / Tax Bill / Rent Agreement)',
                'name_hi' => 'निवास का मान्य प्रमाण (POA - बिजली बिल / टैक्स बिल / किराया अनुबंध)',
                'icon' => '🏠',
                'allow_multiple' => true,
                'description_gu' => 'છેલ્લા ૩ માસનું લાઇટ બિલ, વેરા પહોંચ અથવા રજીસ્ટર્ડ ભાડા કરાર',
                'description_en' => 'Recent electricity bill, municipal tax receipt or registered rent deed'
            ],
            'income_cert' => [
                'code' => 'income_cert',
                'name_gu' => 'આવકનું પ્રમાણપત્ર / આવકનો પુરાવો (તલાટી રિપોર્ટ)',
                'name_en' => 'Income Certificate / Proof (Talati Report / Salary Slip)',
                'name_hi' => 'आय प्रमाण पत्र / आय प्रमाण (तलाटी रिपोर्ट / वेतन पर्ची)',
                'icon' => '💰',
                'allow_multiple' => false,
                'description_gu' => 'મામલતદાર કચેરી અથવા તલાટી દ્વારા જારી કરાયેલ આવકનો દાખલો',
                'description_en' => 'Income certificate issued by Mamlatdar / Talati or employer salary slip'
            ],
            'caste_cert' => [
                'code' => 'caste_cert',
                'name_gu' => 'જાતિનું પ્રમાણપત્ર (Caste Certificate / પેઢીનામું)',
                'name_en' => 'Caste Certificate / Pedigree Certificate',
                'name_hi' => 'जाति प्रमाण पत्र / वंशावली प्रमाण पत्र',
                'icon' => '📜',
                'allow_multiple' => false,
                'description_gu' => 'સક્ષમ અધિકારી દ્વારા જારી કરાયેલ SC/ST/SEBC/EWS જાતિ દાખલો',
                'description_en' => 'Official SC/ST/SEBC/EWS caste certificate issued by competent authority'
            ],
            'birth_cert' => [
                'code' => 'birth_cert',
                'name_gu' => 'જન્મ પ્રમાણપત્ર (Birth Certificate)',
                'name_en' => 'Birth Certificate (Official Nagar Palika / Panchayat)',
                'name_hi' => 'जन्म प्रमाण पत्र (नगर पालिका / पंचायत)',
                'icon' => '👶',
                'allow_multiple' => false,
                'description_gu' => 'નગર પાલિકા, મહાનગર પાલિકા અથવા ગ્રામ પંચાયત જન્મ દાખલો',
                'description_en' => 'Official Birth Certificate issued by Municipality or Gram Panchayat'
            ],
            'school_lc' => [
                'code' => 'school_lc',
                'name_gu' => 'શાળા છોડ્યાનું પ્રમાણપત્ર (School Leaving Certificate - LC)',
                'name_en' => 'School Leaving Certificate (LC)',
                'name_hi' => 'स्कूल छोड़ने का प्रमाण पत्र (LC)',
                'icon' => '🏫',
                'allow_multiple' => false,
                'description_gu' => 'માન્ય શાળા દ્વારા જારી કરાયેલ મૂળ શાળા છોડ્યાનું પ્રમાણપત્ર',
                'description_en' => 'School Leaving Certificate issued by recognized educational institution'
            ],
            'photo' => [
                'code' => 'photo',
                'name_gu' => 'પાસપોર્ટ સાઇઝનો તાજો ફોટો (Passport Photograph)',
                'name_en' => 'Recent Passport-size Photograph',
                'name_hi' => 'नवीनतम पासपोर्ट साइज फोटो',
                'icon' => '👤',
                'allow_multiple' => false,
                'description_gu' => 'સફેદ બેકગ્રાઉન્ડ સાથેનો સ્પષ્ટ તાજો ફોટોગ્રાફ',
                'description_en' => 'Clear recent passport-size photograph with light background'
            ],
            'signature' => [
                'code' => 'signature',
                'name_gu' => 'સહી / અંગૂઠાનું નિશાન (Signature / Thumb Impression)',
                'name_en' => 'Signature / Thumb Impression',
                'name_hi' => 'हस्ताक्षर / अंगूठे का निशान',
                'icon' => '✍️',
                'allow_multiple' => false,
                'description_gu' => 'સફેદ કાગળ પર કાળી અથવા વાદળી શાહીથી કરેલ સહી',
                'description_en' => 'Signature or thumb impression on plain white paper'
            ],
            'bank_passbook' => [
                'code' => 'bank_passbook',
                'name_gu' => 'બેંક પાસબુક (પ્રથમ પાનું / સિક્કા સાથે)',
                'name_en' => 'Bank Passbook (First Page with Photo & Bank Seal)',
                'name_hi' => 'बैंक पासबुक (प्रथम पृष्ठ / बैंक मुहर सहित)',
                'icon' => '🏦',
                'allow_multiple' => true,
                'description_gu' => 'ખાતા નંબર અને IFSC કોડ સ્પષ્ટ દર્શાવતી પાસબુક અથવા કેન્સલ ચેક',
                'description_en' => 'Passbook first page with legible Account No and IFSC, or cancelled cheque'
            ],
            'other' => [
                'code' => 'other',
                'name_gu' => 'અન્ય સહાયક દસ્તાવેજ / સોગંદનામું',
                'name_en' => 'Other Supporting Document / Affidavit',
                'name_hi' => 'अन्य समर्थक दस्तावेज़ / शपथ पत्र',
                'icon' => '📑',
                'allow_multiple' => true,
                'description_gu' => 'અરજી સાથે જોડાયેલ અન્ય કોઈ પૂરક કાગળ અથવા એફિડેવિટ',
                'description_en' => 'Any other relevant supplementary proof or notarized affidavit'
            ]
        ];
    }

    /**
     * Strict Server-Side File Validation & Magic Signature Detection
     * Never trusts client-supplied extensions or Content-Type headers alone.
     */
    public static function validateFile(array $file): array {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            $errorMap = [
                UPLOAD_ERR_INI_SIZE => 'ફાઇલનું કદ સર્વર મર્યાદા કરતાં વધુ છે (File exceeds php.ini upload_max_filesize)',
                UPLOAD_ERR_FORM_SIZE => 'ફાઇલનું કદ ફોર્મ મર્યાદા કરતાં વધુ છે (File exceeds MAX_FILE_SIZE)',
                UPLOAD_ERR_PARTIAL => 'ફાઇલ અધૂરી અપલોડ થઈ છે (File upload was interrupted)',
                UPLOAD_ERR_NO_FILE => 'કોઈ ફાઇલ પસંદ કરવામાં આવી નથી (No file uploaded)',
                UPLOAD_ERR_NO_TMP_DIR => 'સર્વર ટેમ્પરરી ડિરેક્ટરી ખૂટે છે (Missing temporary folder)',
                UPLOAD_ERR_CANT_WRITE => 'ડિસ્ક પર ફાઇલ સાચવવામાં નિષ્ફળ (Failed to write file to disk)',
                UPLOAD_ERR_EXTENSION => 'સર્વર એક્સટેન્શને અપલોડ અટકાવ્યું (Upload stopped by PHP extension)'
            ];
            $msg = $errorMap[$errorCode] ?? "ફાઇલ અપલોડ નિષ્ફળ (Upload error code: $errorCode)";
            throw new InvalidArgumentException($msg);
        }

        $tmpPath = $file['tmp_name'];
        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new InvalidArgumentException("અપલોડ કરેલ ફાઇલ અસ્તિત્વમાં નથી (Uploaded file temp path unreadable)");
        }

        $fileSize = (int)$file['size'];
        if ($fileSize <= 0) {
            throw new InvalidArgumentException("ખાલી ફાઇલ સ્વીકાર્ય નથી (Empty or 0-byte file rejected)");
        }

        $maxSize = self::getMaxFileSizeBytes();
        if ($fileSize > $maxSize) {
            $maxMb = round($maxSize / (1024 * 1024), 1);
            throw new InvalidArgumentException("ફાઇલનું કદ {$maxMb}MB કરતાં વધુ ન હોવું જોઈએ (File size exceeds limit of {$maxMb}MB)");
        }

        // Detect verified MIME type using PHP fileinfo
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpPath);

        $allowedMimes = self::getAllowedMimeTypes();
        if (!in_array($detectedMime, $allowedMimes, true)) {
            throw new InvalidArgumentException("અમાન્ય ફાઇલ પ્રકાર: '{$detectedMime}'. માત્ર PDF, JPG, PNG અથવા WebP જ સ્વીકાર્ય છે (Invalid file MIME type)");
        }

        // Inspect Binary Magic Signatures to prevent disguised files
        $handle = fopen($tmpPath, 'rb');
        $magicBytes = fread($handle, 16);
        fclose($handle);

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $validSignature = false;

        if ($detectedMime === 'application/pdf') {
            // PDF must start with '%PDF-'
            if (str_starts_with($magicBytes, "%PDF-")) {
                $validSignature = true;
            }
        } elseif ($detectedMime === 'image/jpeg') {
            // JPEG starts with FF D8 FF
            if (str_starts_with($magicBytes, "\xFF\xD8\xFF")) {
                $validSignature = true;
            }
        } elseif ($detectedMime === 'image/png') {
            // PNG starts with 89 50 4E 47 0D 0A 1A 0A
            if (str_starts_with($magicBytes, "\x89PNG\r\n\x1a\n")) {
                $validSignature = true;
            }
        } elseif ($detectedMime === 'image/webp') {
            // WebP has RIFF....WEBP
            if (str_starts_with($magicBytes, "RIFF") && strpos($magicBytes, "WEBP") !== false) {
                $validSignature = true;
            }
        }

        if (!$validSignature) {
            throw new InvalidArgumentException("ફાઇલ સિગ્નેચર અમાન્ય છે. દસ્તાવેજ ક્ષતિગ્રસ્ત અથવા નકલી હોઈ શકે છે (Invalid file binary header signature)");
        }

        // Calculate cryptographic SHA-256 hash
        $fileHash = hash_file('sha256', $tmpPath);

        // Estimate or count pages
        $pageCount = 1;
        if ($detectedMime === 'application/pdf') {
            $pageCount = self::countPdfPages($tmpPath);
        }

        return [
            'original_name' => sanitizeInput($file['name']),
            'mime_type' => $detectedMime,
            'file_size' => $fileSize,
            'file_hash' => $fileHash,
            'extension' => $ext,
            'page_count' => max(1, $pageCount)
        ];
    }

    /**
     * Efficiently extracts page count from standard PDF without external heavy binaries
     */
    public static function countPdfPages(string $pdfPath): int {
        try {
            $content = file_get_contents($pdfPath);
            if ($content === false) return 1;
            
            // Match /Type /Page (excluding /Pages)
            preg_match_all("/\/Type\s*\/Page[^s]/", $content, $matches);
            $count = count($matches[0]);
            if ($count > 0) return $count;

            // Alternative /Count N in Pages dictionary
            if (preg_match("/\/Pages\b[^\/]*\/Count\s+(\d+)/s", $content, $m)) {
                return (int)$m[1];
            }
        } catch (Throwable $e) {}
        return 1;
    }

    /**
     * Lightweight Text Extraction & Heuristic Category Suggestion
     * Disclaimers: Never used alone for official verification.
     */
    public static function inspectDocumentContent(string $filePath, string $mime, string $origName): array {
        $extractedText = '';
        $suggestedCategory = null;

        if ($mime === 'application/pdf') {
            // Read stream content if plain text is present
            $raw = @file_get_contents($filePath);
            if ($raw) {
                // Strip PDF stream compression markers and find text strings
                preg_match_all('/\((.*?)\)\s*Tj/', $raw, $matches);
                if (!empty($matches[1])) {
                    $extractedText = substr(implode(' ', $matches[1]), 0, 500);
                }
            }
        }

        $searchText = strtoupper($origName . ' ' . $extractedText);

        if (strpos($searchText, 'AADHAAR') !== false || strpos($searchText, 'VOTER') !== false || strpos($searchText, 'PAN') !== false || strpos($searchText, 'ELECTION') !== false) {
            $suggestedCategory = 'identity_proof';
        } elseif (strpos($searchText, 'LIGHT') !== false || strpos($searchText, 'ELECTRICITY') !== false || strpos($searchText, 'BILL') !== false || strpos($searchText, 'RENT') !== false || strpos($searchText, 'TAX') !== false) {
            $suggestedCategory = 'address_proof';
        } elseif (strpos($searchText, 'INCOME') !== false || strpos($searchText, 'SALARY') !== false || strpos($searchText, 'AVAK') !== false || strpos($searchText, 'TALATI') !== false) {
            $suggestedCategory = 'income_cert';
        } elseif (strpos($searchText, 'CASTE') !== false || strpos($searchText, 'JATI') !== false || strpos($searchText, 'PEDHI') !== false) {
            $suggestedCategory = 'caste_cert';
        } elseif (strpos($searchText, 'BIRTH') !== false || strpos($searchText, 'JANMA') !== false) {
            $suggestedCategory = 'birth_cert';
        } elseif (strpos($searchText, 'LC') !== false || strpos($searchText, 'SCHOOL') !== false || strpos($searchText, 'LEAVING') !== false) {
            $suggestedCategory = 'school_lc';
        } elseif (strpos($searchText, 'PHOTO') !== false || strpos($searchText, 'IMAGE') !== false || strpos($searchText, 'PIC') !== false) {
            $suggestedCategory = 'photo';
        } elseif (strpos($searchText, 'SIGN') !== false) {
            $suggestedCategory = 'signature';
        } elseif (strpos($searchText, 'BANK') !== false || strpos($searchText, 'PASSBOOK') !== false || strpos($searchText, 'CHEQUE') !== false) {
            $suggestedCategory = 'bank_passbook';
        }

        return [
            'extracted_text' => $extractedText,
            'suggested_category' => $suggestedCategory,
            'is_official_verification' => false
        ];
    }
}
