<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Database Migrations Layer
 * Automatically executes schema updates idempotently
 */

function runMigrations(PDO $pdo): void {
    // 1. Create otp_verifications table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS otp_verifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            mobile TEXT NOT NULL,
            phone_e164 TEXT NOT NULL,
            otp_hash TEXT NOT NULL,
            otp_salt TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            attempts_left INTEGER DEFAULT 5,
            resend_cooldown_until TEXT NOT NULL,
            is_verified INTEGER DEFAULT 0,
            verified_at TEXT,
            verification_token TEXT,
            ip_address TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now', 'localtime')),
            updated_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_otp_mobile ON otp_verifications(mobile);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_otp_token ON otp_verifications(verification_token);");

    // 2. Create otp_rate_limits table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS otp_rate_limits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            identifier TEXT NOT NULL,
            action TEXT NOT NULL,
            requested_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rate_ident ON otp_rate_limits(identifier, requested_at);");

    // 3. Ensure applications table has mobile_verified columns
    try {
        $cols = $pdo->query("PRAGMA table_info(applications);")->fetchAll(PDO::FETCH_ASSOC);
        $colNames = array_column($cols, 'name');

        if (!in_array('mobile_verified', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN mobile_verified INTEGER DEFAULT 0;");
        }
        if (!in_array('mobile_verified_at', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN mobile_verified_at TEXT;");
        }
        if (!in_array('user_id', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN user_id INTEGER;");
        }
        if (!in_array('payment_id', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN payment_id INTEGER;");
        }
        if (!in_array('payment_status', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN payment_status TEXT DEFAULT 'pending';");
        }
        if (!in_array('payment_receipt_no', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN payment_receipt_no TEXT;");
        }
        if (!in_array('total_fee_inr', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN total_fee_inr REAL DEFAULT 0.00;");
        }
        if (!in_array('order_ref', $colNames)) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN order_ref TEXT;");
        }
    } catch (Exception $e) {
        // Table might not exist yet if being initialized
    }

    // 4. Ensure users table supports citizen auth, email, google_id & remember token
    try {
        $colsUsers = $pdo->query("PRAGMA table_info(users);")->fetchAll(PDO::FETCH_ASSOC);
        $userCols = array_column($colsUsers, 'name');

        if (!in_array('email', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN email TEXT;");
        }
        if (!in_array('mobile', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN mobile TEXT;");
        }
        if (!in_array('email_verified', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN email_verified INTEGER DEFAULT 0;");
        }
        if (!in_array('email_verified_at', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN email_verified_at TEXT;");
        }
        if (!in_array('mobile_verified', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN mobile_verified INTEGER DEFAULT 0;");
        }
        if (!in_array('mobile_verified_at', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN mobile_verified_at TEXT;");
        }
        if (!in_array('google_id', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN google_id TEXT;");
        }
        if (!in_array('avatar_url', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN avatar_url TEXT;");
        }
        if (!in_array('remember_token', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN remember_token TEXT;");
        }
        if (!in_array('updated_at', $userCols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN updated_at TEXT;");
        }

        // Check if users table CHECK constraint needs upgrading to support 'citizen'
        $tableSql = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
        if ($tableSql && !str_contains($tableSql, "'citizen'")) {
            $pdo->exec("PRAGMA foreign_keys = OFF;");
            $pdo->exec("
                CREATE TABLE users_v2 (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username TEXT UNIQUE NOT NULL,
                    password_hash TEXT,
                    full_name TEXT NOT NULL,
                    role TEXT NOT NULL CHECK(role IN ('citizen', 'operator', 'supervisor', 'admin')),
                    taluka_office TEXT DEFAULT 'સાણંદ (અમદાવાદ)',
                    counter_no TEXT DEFAULT 'Citizen',
                    is_active INTEGER DEFAULT 1,
                    email TEXT,
                    mobile TEXT,
                    email_verified INTEGER DEFAULT 0,
                    email_verified_at TEXT,
                    mobile_verified INTEGER DEFAULT 0,
                    mobile_verified_at TEXT,
                    google_id TEXT,
                    avatar_url TEXT,
                    remember_token TEXT,
                    created_at TEXT DEFAULT (datetime('now', 'localtime')),
                    updated_at TEXT DEFAULT (datetime('now', 'localtime'))
                );
            ");
            
            $colsNow = $pdo->query("PRAGMA table_info(users);")->fetchAll(PDO::FETCH_ASSOC);
            $nowColNames = array_column($colsNow, 'name');
            $commonCols = array_intersect(
                ['id', 'username', 'password_hash', 'full_name', 'role', 'taluka_office', 'counter_no', 'is_active', 'email', 'mobile', 'email_verified', 'email_verified_at', 'mobile_verified', 'mobile_verified_at', 'google_id', 'avatar_url', 'remember_token', 'created_at', 'updated_at'],
                $nowColNames
            );
            $colList = implode(', ', $commonCols);

            $pdo->exec("INSERT INTO users_v2 ({$colList}) SELECT {$colList} FROM users;");
            $pdo->exec("DROP TABLE users;");
            $pdo->exec("ALTER TABLE users_v2 RENAME TO users;");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_users_email ON users(email);");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_users_google ON users(google_id);");
            $pdo->exec("PRAGMA foreign_keys = ON;");
        }

        // Backfill demo operator emails if empty
        $pdo->exec("UPDATE users SET email = 'operator1@gujarat.gov.in', email_verified = 1 WHERE username = 'operator1' AND (email IS NULL OR email = '');");
        $pdo->exec("UPDATE users SET email = 'mamlatdar1@gujarat.gov.in', email_verified = 1 WHERE username = 'mamlatdar1' AND (email IS NULL OR email = '');");

        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_users_email ON users(email);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_users_google ON users(google_id);");
    } catch (Exception $e) {
        // Handle exception safely
    }

    // 5. Create password_resets table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            token_hash TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            used_at TEXT,
            ip_address TEXT,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pw_reset_email ON password_resets(email);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pw_reset_token ON password_resets(token_hash);");

    // 6. Create email_verifications table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS email_verifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            email TEXT NOT NULL,
            token_hash TEXT NOT NULL,
            otp_code TEXT,
            expires_at TEXT NOT NULL,
            verified_at TEXT,
            ip_address TEXT,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_verif_token ON email_verifications(token_hash);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email_verif_user ON email_verifications(user_id);");

    // 7. Create auth_rate_limits table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS auth_rate_limits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            action TEXT NOT NULL,
            identifier TEXT NOT NULL,
            hit_count INTEGER DEFAULT 1,
            first_attempt_at TEXT DEFAULT (datetime('now', 'localtime')),
            last_attempt_at TEXT DEFAULT (datetime('now', 'localtime')),
            locked_until TEXT
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_auth_rate ON auth_rate_limits(action, identifier);");

    // 8. Create user_sessions table (for Remember Me persistent tokens)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            selector TEXT NOT NULL UNIQUE,
            token_hash TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            ip_address TEXT,
            user_agent TEXT,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_user_sess_sel ON user_sessions(selector);");

    // 9. Create ayushman_applications table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ayushman_applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ref_no TEXT UNIQUE NOT NULL,
            user_id INTEGER REFERENCES users(id),
            applicant_name TEXT NOT NULL,
            mobile TEXT NOT NULL,
            email TEXT,
            state TEXT DEFAULT 'ગુજરાત (Gujarat)',
            district TEXT NOT NULL,
            taluka TEXT NOT NULL,
            village_city TEXT NOT NULL,
            existing_pmjay_id TEXT,
            aadhaar_last4 TEXT,
            preferred_lang TEXT DEFAULT 'gu',
            status TEXT DEFAULT 'submitted' CHECK(status IN ('draft', 'submitted', 'awaiting_doc_verification', 'additional_docs_required', 'under_operator_review', 'forwarded_to_authorized_channel', 'pending_official_approval', 'approved', 'rejected', 'closed')),
            stage TEXT DEFAULT 'verification',
            declaration_accepted INTEGER DEFAULT 1,
            assigned_operator_id INTEGER REFERENCES users(id),
            official_ref_no TEXT,
            official_portal_status TEXT DEFAULT 'Not Linked',
            created_at TEXT DEFAULT (datetime('now', 'localtime')),
            updated_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_ref ON ayushman_applications(ref_no);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_mobile ON ayushman_applications(mobile);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_status ON ayushman_applications(status);");

    // 10. Create ayushman_corrections table (multi-correction support)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ayushman_corrections (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER NOT NULL REFERENCES ayushman_applications(id) ON DELETE CASCADE,
            correction_type TEXT NOT NULL,
            current_value TEXT,
            requested_value TEXT NOT NULL,
            reason TEXT NOT NULL,
            supporting_doc_type TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_corr_app ON ayushman_corrections(application_id);");

    // 11. Create ayushman_documents table (secure document metadata)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ayushman_documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER NOT NULL REFERENCES ayushman_applications(id) ON DELETE CASCADE,
            doc_type TEXT NOT NULL,
            doc_title TEXT NOT NULL,
            original_filename TEXT NOT NULL,
            stored_filename TEXT NOT NULL,
            file_size INTEGER NOT NULL,
            mime_type TEXT NOT NULL,
            verification_status TEXT DEFAULT 'pending' CHECK(verification_status IN ('pending', 'verified', 'rejected', 'reupload_needed')),
            verification_note TEXT,
            uploaded_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_doc_app ON ayushman_documents(application_id);");

    // 12. Create ayushman_status_history table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ayushman_status_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER NOT NULL REFERENCES ayushman_applications(id) ON DELETE CASCADE,
            from_status TEXT,
            to_status TEXT NOT NULL,
            remarks TEXT,
            operator_id INTEGER REFERENCES users(id),
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_hist_app ON ayushman_status_history(application_id);");

    // 13. Create ayushman_notes table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ayushman_notes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER NOT NULL REFERENCES ayushman_applications(id) ON DELETE CASCADE,
            operator_id INTEGER REFERENCES users(id),
            note_text TEXT NOT NULL,
            is_internal INTEGER DEFAULT 1,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_notes_app ON ayushman_notes(application_id);");

    // 14. Create ayushman_audit_logs table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ayushman_audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER REFERENCES ayushman_applications(id),
            operator_id INTEGER REFERENCES users(id),
            action TEXT NOT NULL,
            details_json TEXT,
            ip_address TEXT,
            created_at TEXT DEFAULT (datetime('now', 'localtime'))
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ayu_audit_app ON ayushman_audit_logs(application_id);");

    // Initialize secure storage directory outside public document root
    $secureStorageDir = __DIR__ . '/../storage/ayushman_docs';
    if (!is_dir($secureStorageDir)) {
        mkdir($secureStorageDir, 0755, true);
        file_put_contents($secureStorageDir . '/.htaccess', "Deny from all\n");
    }

    // 15. Create payments table (Official Government Kiosk Payment Ledger)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_id INTEGER REFERENCES applications(id) ON DELETE SET NULL,
            urn TEXT,
            service_id INTEGER NOT NULL REFERENCES services(id),
            user_id INTEGER REFERENCES users(id),
            gateway TEXT NOT NULL DEFAULT 'razorpay',
            order_id TEXT NOT NULL UNIQUE,
            order_ref TEXT UNIQUE,
            payment_id TEXT,
            signature TEXT,
            amount_paise INTEGER NOT NULL,
            currency TEXT NOT NULL DEFAULT 'INR',
            status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending', 'processing', 'paid', 'failed', 'refunded', 'free_waived')),
            payment_method TEXT,
            itemized_breakdown_json TEXT NOT NULL,
            receipt_no TEXT UNIQUE,
            idempotency_key TEXT,
            ip_address TEXT,
            created_at TEXT DEFAULT (datetime('now', 'localtime')),
            updated_at TEXT DEFAULT (datetime('now', 'localtime')),
            paid_at TEXT
        );
    ");

    // Ensure order_ref column exists on existing payments table
    try {
        $colsPay = $pdo->query("PRAGMA table_info(payments);")->fetchAll(PDO::FETCH_ASSOC);
        $colNamesPay = array_column($colsPay, 'name');
        if (!in_array('order_ref', $colNamesPay)) {
            $pdo->exec("ALTER TABLE payments ADD COLUMN order_ref TEXT;");
        }
    } catch (Exception $e) {}

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pay_order ON payments(order_id);");
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_pay_order_ref ON payments(order_ref);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pay_payment ON payments(payment_id);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pay_urn ON payments(urn);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pay_receipt ON payments(receipt_no);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pay_status ON payments(status);");

    // 16. Create order_sequences table (Concurrency-safe sequence counter for SSK-YYYYMMDD-XXXXXX)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS order_sequences (
            order_date TEXT PRIMARY KEY,
            last_seq INTEGER NOT NULL DEFAULT 0
        );
    ");

    // 17. Multi-Document Management System (Kiosk Drafts, Categories, Scans, Metadata & Security)
    try {
        $docCols = $pdo->query("PRAGMA table_info(documents);")->fetchAll(PDO::FETCH_ASSOC);
        $docColNames = array_column($docCols, 'name');

        // Check if application_id is nullable (needed for pre-submission draft documents)
        $appIdCol = array_filter($docCols, fn($c) => $c['name'] === 'application_id');
        $appIdCol = reset($appIdCol);
        $needsRecreate = ($appIdCol && !empty($appIdCol['notnull']));

        if ($needsRecreate) {
            $pdo->exec("PRAGMA foreign_keys = OFF;");
            $pdo->exec("
                CREATE TABLE documents_v2 (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    application_id INTEGER REFERENCES applications(id) ON DELETE CASCADE,
                    draft_session_id TEXT,
                    category TEXT DEFAULT 'other',
                    category_name_gu TEXT,
                    category_name_en TEXT,
                    category_name_hi TEXT,
                    doc_type TEXT DEFAULT 'supporting_document',
                    doc_title_gu TEXT,
                    doc_title_en TEXT,
                    original_name TEXT,
                    file_name TEXT NOT NULL,
                    file_path TEXT NOT NULL,
                    mime_type TEXT NOT NULL,
                    file_size INTEGER NOT NULL,
                    file_hash TEXT,
                    page_count INTEGER DEFAULT 1,
                    is_scanned INTEGER DEFAULT 0,
                    validation_status TEXT DEFAULT 'uploaded',
                    validation_notes TEXT,
                    ocr_extracted_text TEXT,
                    ocr_suggested_category TEXT,
                    created_at TEXT DEFAULT (datetime('now', 'localtime')),
                    updated_at TEXT DEFAULT (datetime('now', 'localtime'))
                );
            ");

            // Copy existing columns
            $commonCols = array_intersect(
                ['id', 'application_id', 'doc_type', 'doc_title_gu', 'doc_title_en', 'file_name', 'file_path', 'mime_type', 'file_size', 'created_at'],
                $docColNames
            );
            $colList = implode(', ', $commonCols);
            $pdo->exec("INSERT INTO documents_v2 ({$colList}) SELECT {$colList} FROM documents;");
            $pdo->exec("DROP TABLE documents;");
            $pdo->exec("ALTER TABLE documents_v2 RENAME TO documents;");
            $pdo->exec("PRAGMA foreign_keys = ON;");
        } else {
            // Add columns individually if not present
            $newColumns = [
                'draft_session_id' => 'TEXT',
                'category' => "TEXT DEFAULT 'other'",
                'category_name_gu' => 'TEXT',
                'category_name_en' => 'TEXT',
                'category_name_hi' => 'TEXT',
                'original_name' => 'TEXT',
                'file_hash' => 'TEXT',
                'page_count' => 'INTEGER DEFAULT 1',
                'is_scanned' => 'INTEGER DEFAULT 0',
                'validation_status' => "TEXT DEFAULT 'uploaded'",
                'validation_notes' => 'TEXT',
                'ocr_extracted_text' => 'TEXT',
                'ocr_suggested_category' => 'TEXT',
                'updated_at' => "TEXT DEFAULT (datetime('now', 'localtime'))"
            ];

            foreach ($newColumns as $col => $type) {
                if (!in_array($col, $docColNames)) {
                    $pdo->exec("ALTER TABLE documents ADD COLUMN {$col} {$type};");
                }
            }
        }

        // Create indexes for high-speed document operations
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_app ON documents(application_id);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_draft ON documents(draft_session_id);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_hash ON documents(file_hash);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_category ON documents(category);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_doc_status ON documents(validation_status);");

    } catch (Exception $e) {
        error_log("Document migration warning: " . $e->getMessage());
    }

    // Initialize Protected Document Vault Directory
    $docVaultDir = __DIR__ . '/../storage/documents';
    if (!is_dir($docVaultDir)) {
        @mkdir($docVaultDir, 0755, true);
    }
    // Protect direct web access to uploaded documents if directory is writable
    if (is_dir($docVaultDir) && is_writable($docVaultDir)) {
        @file_put_contents($docVaultDir . '/.htaccess', "Deny from all\nOptions -Indexes\n");
        if (!file_exists($docVaultDir . '/index.html')) {
            @file_put_contents($docVaultDir . '/index.html', '<!DOCTYPE html><html><head><title>Access Forbidden</title></head><body><h1>403 Forbidden</h1></body></html>');
        }
    }
}
