-- =====================================================================
-- Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
-- Production Relational Database Schema (MySQL 8.0+ / MariaDB 10.5+)
-- Charset: utf8mb4 (Full Gujarati Unicode & Emojis)
-- Compliance: Aadhaar Act 2016, Indian IT Act 2000, CERT-In Guidelines
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+05:30';

CREATE DATABASE IF NOT EXISTS `smart_seva_db` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `smart_seva_db`;

-- 1. Government Services Catalog
CREATE TABLE IF NOT EXISTS `services` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Unique code e.g. AADHAAR_NAME',
  `category_gu` VARCHAR(100) NOT NULL COMMENT 'Gujarati category',
  `category_en` VARCHAR(100) NOT NULL COMMENT 'English category',
  `title_gu` VARCHAR(255) NOT NULL COMMENT 'Gujarati service title',
  `title_en` VARCHAR(255) NOT NULL COMMENT 'English service title',
  `description_gu` TEXT COMMENT 'Gujarati description',
  `description_en` TEXT COMMENT 'English description',
  `icon` VARCHAR(50) DEFAULT 'file-alt',
  `fee` DECIMAL(8,2) DEFAULT 0.00 COMMENT 'Official fee in INR',
  `sla_days` INT UNSIGNED DEFAULT 1 COMMENT 'Citizen charter delivery timeline in days',
  `required_docs_json` JSON NOT NULL COMMENT 'Checklist of valid documents POI/POA',
  `form_fields_json` JSON NOT NULL COMMENT 'Dynamic fields required for service',
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_services_active` (`is_active`),
  INDEX `idx_services_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Citizens, Operators, Verification Officers & Supervisors
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) DEFAULT NULL UNIQUE,
  `email` VARCHAR(150) DEFAULT NULL UNIQUE,
  `mobile` VARCHAR(15) DEFAULT NULL,
  `password_hash` VARCHAR(255) DEFAULT NULL COMMENT 'Null for pure Google OAuth users',
  `full_name` VARCHAR(100) NOT NULL,
  `role` ENUM('citizen', 'operator', 'supervisor', 'admin') NOT NULL DEFAULT 'citizen',
  `taluka_office` VARCHAR(150) DEFAULT 'તાલુકા સેવા સદન - સાણંદ (અમદાવાદ)',
  `counter_no` VARCHAR(50) DEFAULT 'નાગરિક પોર્ટલ / Citizen',
  `email_verified` TINYINT(1) DEFAULT 0,
  `email_verified_at` DATETIME DEFAULT NULL,
  `mobile_verified` TINYINT(1) DEFAULT 0,
  `mobile_verified_at` DATETIME DEFAULT NULL,
  `google_id` VARCHAR(100) DEFAULT NULL UNIQUE,
  `avatar_url` TEXT DEFAULT NULL,
  `remember_token` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_users_role` (`role`),
  INDEX `idx_users_email` (`email`),
  INDEX `idx_users_google` (`google_id`),
  INDEX `idx_users_office` (`taluka_office`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Citizen Applications & Tracking
CREATE TABLE IF NOT EXISTS `applications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `urn` VARCHAR(30) NOT NULL UNIQUE COMMENT 'Update Request Number e.g. GUJ-TSS-2026-894102',
  `token_no` VARCHAR(20) NOT NULL COMMENT 'Daily counter queue token e.g. T-042',
  `service_id` INT UNSIGNED NOT NULL,
  `citizen_name_gu` VARCHAR(150) NOT NULL,
  `citizen_name_en` VARCHAR(150) NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `aadhaar_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 salted hash - NEVER store 12 digits plain',
  `aadhaar_last4` CHAR(4) NOT NULL COMMENT 'Masked display last 4 digits',
  `current_details_json` JSON DEFAULT NULL,
  `requested_details_json` JSON NOT NULL,
  `status` ENUM('pending', 'approved', 'rejected', 'send_back') NOT NULL DEFAULT 'pending',
  `priority` ENUM('normal', 'urgent', 'senior_citizen') DEFAULT 'normal',
  `taluka_office` VARCHAR(150) NOT NULL,
  `operator_id` INT UNSIGNED DEFAULT NULL,
  `decision_date` DATETIME DEFAULT NULL,
  `rejection_reason_gu` TEXT DEFAULT NULL,
  `rejection_reason_en` TEXT DEFAULT NULL,
  `operator_remarks` TEXT DEFAULT NULL,
  `mobile_verified` TINYINT(1) DEFAULT 0 COMMENT '1 if verified via Indian OTP SMS',
  `mobile_verified_at` DATETIME DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_app_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_app_operator` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  INDEX `idx_app_urn` (`urn`),
  INDEX `idx_app_mobile` (`mobile`),
  INDEX `idx_app_status` (`status`),
  INDEX `idx_app_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Scanned Supporting Documents & Multi-Document Management System
CREATE TABLE IF NOT EXISTS `documents` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT UNSIGNED DEFAULT NULL,
  `draft_session_id` VARCHAR(100) DEFAULT NULL COMMENT 'Kiosk draft session reference before submission',
  `category` VARCHAR(50) DEFAULT 'other' COMMENT 'identity_proof, address_proof, income_cert, etc.',
  `category_name_gu` VARCHAR(150) DEFAULT NULL,
  `category_name_en` VARCHAR(150) DEFAULT NULL,
  `category_name_hi` VARCHAR(150) DEFAULT NULL,
  `doc_type` VARCHAR(50) NOT NULL DEFAULT 'supporting_document',
  `doc_title_gu` VARCHAR(150) DEFAULT NULL,
  `doc_title_en` VARCHAR(150) DEFAULT NULL,
  `original_name` VARCHAR(255) DEFAULT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `file_hash` CHAR(64) DEFAULT NULL COMMENT 'SHA-256 hash for deduplication',
  `page_count` INT UNSIGNED DEFAULT 1,
  `is_scanned` TINYINT(1) DEFAULT 0,
  `validation_status` ENUM('missing', 'uploaded', 'processing', 'under_review', 'verified', 'rejected') DEFAULT 'uploaded',
  `validation_notes` TEXT DEFAULT NULL,
  `ocr_extracted_text` TEXT DEFAULT NULL,
  `ocr_suggested_category` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_doc_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  INDEX `idx_doc_app` (`application_id`),
  INDEX `idx_doc_draft` (`draft_session_id`),
  INDEX `idx_doc_hash` (`file_hash`),
  INDEX `idx_doc_category` (`category`),
  INDEX `idx_doc_status` (`validation_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Government Audit Trail & Tamper-Proof Logs
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(50) NOT NULL COMMENT 'SUBMITTED, REVIEWED, APPROVED, REJECTED, SENT_BACK',
  `previous_status` VARCHAR(30) DEFAULT NULL,
  `new_status` VARCHAR(30) NOT NULL,
  `remarks` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_audit_app` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  INDEX `idx_audit_app` (`application_id`),
  INDEX `idx_audit_user` (`user_id`),
  INDEX `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Indian Mobile Number OTP Verification Challenges
CREATE TABLE IF NOT EXISTS `otp_verifications` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `mobile` VARCHAR(15) NOT NULL COMMENT '10-digit normalized Indian mobile e.g. 9825012345',
  `phone_e164` VARCHAR(20) NOT NULL COMMENT 'E.164 format +919825012345',
  `otp_hash` CHAR(64) NOT NULL COMMENT 'Salted SHA-256 hash of 6-digit OTP - NEVER store plaintext',
  `otp_salt` VARCHAR(64) NOT NULL COMMENT 'Unique cryptographic salt per challenge',
  `expires_at` DATETIME NOT NULL COMMENT 'Strict 5-minute validity window',
  `attempts_left` TINYINT UNSIGNED DEFAULT 5 COMMENT 'Max 5 attempts before challenge lockout',
  `resend_cooldown_until` DATETIME NOT NULL COMMENT '60-second cooldown timestamp',
  `is_verified` TINYINT(1) DEFAULT 0 COMMENT '1 once successfully verified',
  `verified_at` DATETIME DEFAULT NULL,
  `verification_token` VARCHAR(255) DEFAULT NULL COMMENT 'Cryptographic HMAC session token',
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_otp_mobile` (`mobile`),
  INDEX `idx_otp_token` (`verification_token`),
  INDEX `idx_otp_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Rate Limiter Table (Anti-Abuse, SMS Bombing & Brute-Force Protection)
CREATE TABLE IF NOT EXISTS `otp_rate_limits` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `identifier` VARCHAR(100) NOT NULL COMMENT 'e.g. mobile:9825012345 or ip:127.0.0.1',
  `action` VARCHAR(50) NOT NULL DEFAULT 'send_otp',
  `requested_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_rate_ident` (`identifier`, `requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Password Resets (Secure Single-Use Token Hashes with Expiry)
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `email` VARCHAR(150) NOT NULL,
  `token_hash` CHAR(64) NOT NULL COMMENT 'Salted SHA-256 hash of single-use token',
  `expires_at` DATETIME NOT NULL COMMENT 'Strict 15-30 minute window',
  `used_at` DATETIME DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_pw_reset_email` (`email`),
  INDEX `idx_pw_reset_token` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Email Verifications
CREATE TABLE IF NOT EXISTS `email_verifications` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `otp_code` VARCHAR(10) DEFAULT NULL,
  `expires_at` DATETIME NOT NULL,
  `verified_at` DATETIME DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_email_verif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  INDEX `idx_email_verif_token` (`token_hash`),
  INDEX `idx_email_verif_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Authentication Rate Limiter (Brute-Force & Enumeration Protection)
CREATE TABLE IF NOT EXISTS `auth_rate_limits` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `action` VARCHAR(50) NOT NULL COMMENT 'login, register, forgot_password',
  `identifier` VARCHAR(150) NOT NULL COMMENT 'ip:127.0.0.1 or email:user@example.com',
  `hit_count` INT UNSIGNED DEFAULT 1,
  `first_attempt_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `last_attempt_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `locked_until` DATETIME DEFAULT NULL,
  INDEX `idx_auth_rate` (`action`, `identifier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Persistent User Sessions (Secure Split Selector/Validator Remember-Me)
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `selector` VARCHAR(64) NOT NULL UNIQUE,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_user_sess_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  INDEX `idx_user_sess_sel` (`selector`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 9. AYUSHMAN BHARAT PM-JAY APPLICATIONS TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ayushman_applications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ref_no` VARCHAR(60) NOT NULL UNIQUE,
  `user_id` INT DEFAULT NULL,
  `applicant_name` VARCHAR(150) NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `state` VARCHAR(60) DEFAULT 'ગુજરાત (Gujarat)',
  `district` VARCHAR(60) NOT NULL,
  `taluka` VARCHAR(60) NOT NULL,
  `village_city` VARCHAR(100) NOT NULL,
  `existing_pmjay_id` VARCHAR(50) DEFAULT NULL,
  `aadhaar_last4` VARCHAR(4) DEFAULT NULL,
  `preferred_lang` VARCHAR(10) DEFAULT 'gu',
  `status` ENUM('draft', 'submitted', 'awaiting_doc_verification', 'additional_docs_required', 'under_operator_review', 'forwarded_to_authorized_channel', 'pending_official_approval', 'approved', 'rejected', 'closed') DEFAULT 'submitted',
  `stage` VARCHAR(50) DEFAULT 'verification',
  `declaration_accepted` TINYINT(1) DEFAULT 1,
  `assigned_operator_id` INT DEFAULT NULL,
  `official_ref_no` VARCHAR(80) DEFAULT NULL,
  `official_portal_status` VARCHAR(80) DEFAULT 'Not Linked',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ayu_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ayu_operator` FOREIGN KEY (`assigned_operator_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  INDEX `idx_ayu_ref` (`ref_no`),
  INDEX `idx_ayu_mobile` (`mobile`),
  INDEX `idx_ayu_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 10. AYUSHMAN CORRECTIONS TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ayushman_corrections` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT NOT NULL,
  `correction_type` VARCHAR(50) NOT NULL,
  `current_value` TEXT DEFAULT NULL,
  `requested_value` TEXT NOT NULL,
  `reason` TEXT NOT NULL,
  `supporting_doc_type` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ayu_corr_app` FOREIGN KEY (`application_id`) REFERENCES `ayushman_applications` (`id`) ON DELETE CASCADE,
  INDEX `idx_ayu_corr_app` (`application_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 11. AYUSHMAN DOCUMENTS METADATA TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ayushman_documents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT NOT NULL,
  `doc_type` VARCHAR(80) NOT NULL,
  `doc_title` VARCHAR(150) NOT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `stored_filename` VARCHAR(255) NOT NULL,
  `file_size` INT NOT NULL,
  `mime_type` VARCHAR(80) NOT NULL,
  `verification_status` ENUM('pending', 'verified', 'rejected', 'reupload_needed') DEFAULT 'pending',
  `verification_note` TEXT DEFAULT NULL,
  `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ayu_doc_app` FOREIGN KEY (`application_id`) REFERENCES `ayushman_applications` (`id`) ON DELETE CASCADE,
  INDEX `idx_ayu_doc_app` (`application_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 12. AYUSHMAN STATUS HISTORY TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ayushman_status_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT NOT NULL,
  `from_status` VARCHAR(50) DEFAULT NULL,
  `to_status` VARCHAR(50) NOT NULL,
  `remarks` TEXT DEFAULT NULL,
  `operator_id` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ayu_hist_app` FOREIGN KEY (`application_id`) REFERENCES `ayushman_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ayu_hist_op` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  INDEX `idx_ayu_hist_app` (`application_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 13. AYUSHMAN OPERATOR NOTES TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ayushman_notes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT NOT NULL,
  `operator_id` INT DEFAULT NULL,
  `note_text` TEXT NOT NULL,
  `is_internal` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ayu_notes_app` FOREIGN KEY (`application_id`) REFERENCES `ayushman_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ayu_notes_op` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  INDEX `idx_ayu_notes_app` (`application_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 14. AYUSHMAN AUDIT LOGS TABLE
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ayushman_audit_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT DEFAULT NULL,
  `operator_id` INT DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `details_json` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ayu_audit_app` FOREIGN KEY (`application_id`) REFERENCES `ayushman_applications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ayu_audit_op` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  INDEX `idx_ayu_audit_app` (`application_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



