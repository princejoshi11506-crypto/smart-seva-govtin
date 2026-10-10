# 📱 Indian Mobile Number OTP Verification Architecture & Production Guide

### Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
**Taluka Seva Sadan / Jan Seva Kendra / Mamlatdar Kacheri (Gujarat, India)**

---

## 🏛️ 1. Architecture Overview

The Smart Seva Kiosk project features a high-security, production-ready Indian Mobile Verification Subsystem designed in compliance with the **Indian Information Technology Act 2000**, **Telecom Regulatory Authority of India (TRAI) Distributed Ledger Technology (DLT) Guidelines**, and **UIDAI / Aadhaar Act 2016** privacy mandates.

### Core Security Guarantees:
1. **Server-Controlled Verification**: The client browser can never dictate verification status. Unverified mobile numbers are strictly prohibited from generating queue tokens or registering citizen applications (`HTTP 403 Forbidden`).
2. **Cryptographically Secure OTP Generation**: Generated on the backend using CSPRNG (`random_int(100000, 999999)`). Never generated or exposed on the client side.
3. **Zero Plaintext Storage**: OTPs are hashed using salted SHA-256 with per-challenge cryptographic salts and a server pepper secret (`OTP_PEPPER_SECRET`). Plaintext OTPs never touch the database or API responses.
4. **Replay & Re-use Prevention**: Upon successful verification, the challenge is atomically invalidated, `otp_hash` is purged, and a signed cryptographic HMAC token is issued.
5. **Brute-Force & Denial-of-Service Defense**:
   - Maximum 5 attempts allowed per challenge before permanent lockout.
   - 60-second cooldown between resends enforced at both backend and database level.
   - Dual rate-limiting: Max 15 OTP requests per 15 minutes per IP address; Max 5 requests per hour per mobile number.
6. **Strict Indian Number Format (+91)**: Normalized to 10 digits starting with `[6-9]`. International numbers, landlines, and invalid formats are rejected.

---

## 🔄 2. Complete User Verification Flow

```
[ Citizen enters 10-digit Mobile ] 
               │
               ▼
[ Client & Server Validate (+91 & ^[6-9]\d{9}$) ]
               │
               ▼
[ Rate Limit & Cooldown Check ] ──(Exceeded)──► [ Return 429 Too Many Requests ]
               │ (Pass)
               ▼
[ Generate 6-Digit CSPRNG OTP ]
               │
               ▼
[ Salt + Pepper SHA-256 Hash -> Store in DB (5 min expiry) ]
               │
               ▼
[ Dispatch SMS via MSG91 / 2Factor / Twilio / Fast2SMS ]
               │
               ▼
[ Dedicated 6-Digit Kiosk UI Modal Opens with Countdown ]
               │
               ▼
[ Citizen enters OTP / Paste across boxes ]
               │
               ▼
[ Constant-Time Hash Comparison (hash_equals) ]
         │                               │
       (Match)                        (Mismatch)
         │                               │
         ▼                               ▼
[ Issue Cryptographic Token,    [ Decrement attempts (Remaining / 5) ]
  Clear OTP Hash, Bind Session ]         │
         │                              (0 left)
         ▼                               ▼
[ Mark +91 Verified Badge,      [ Lock challenge, require fresh OTP ]
  Enable Application Submission ]
```

---

## 📡 3. REST API Specification

### Endpoints Supported:

| Method | Endpoint | Action | Parameters |
|---|---|---|---|
| `POST` | `/backend/api/mobile_verify.php?action=send-otp` | Request new 6-digit OTP | `mobile` (10-digit Indian mobile) |
| `POST` | `/backend/api/mobile_verify.php?action=verify-otp` | Verify entered OTP | `mobile`, `otp` (6 digits) |
| `POST` | `/backend/api/mobile_verify.php?action=resend-otp` | Resend fresh OTP after cooldown | `mobile` |
| `GET/POST`| `/backend/api/mobile_verify.php?action=verification-status`| Query verification state | `mobile`, `token` (optional) |

*Alternative direct routes are also enabled under `/api/mobile/send-otp`, `/api/mobile/verify-otp`, `/api/mobile/resend-otp`, and `/api/mobile/verification-status`.*

#### 1. Send OTP Request
**Request:**
```http
POST /backend/api/mobile_verify.php?action=send-otp HTTP/1.1
Host: 127.0.0.1:8000
Content-Type: application/x-www-form-urlencoded

mobile=9825012345
```
**Response (Success):**
```json
{
    "success": true,
    "message": "OTP તમારા મોબાઈલ નંબર પર મોકલી દેવાયો છે. (OTP sent successfully to +91 98******45)",
    "mobile": "9825012345",
    "phone_e164": "+919825012345",
    "resend_cooldown": 60,
    "expires_in": 300
}
```

#### 2. Verify OTP Request
**Request:**
```http
POST /backend/api/mobile_verify.php?action=verify-otp HTTP/1.1
Host: 127.0.0.1:8000
Content-Type: application/x-www-form-urlencoded

mobile=9825012345&otp=491823
```
**Response (Success):**
```json
{
    "success": true,
    "message": "મોબાઈલ નંબર સફળતાપૂર્વક ચકાસાયેલ છે! (Mobile number verified successfully)",
    "mobile": "9825012345",
    "phone_e164": "+919825012345",
    "verification_token": "OTgyNTAxMjM0NXwxNzYwMTI4OTIxfDAzYzQ1OGJkY2MxNnxiMDM5ZTI0ODVkY2IyODQ4...",
    "verified_at": "2026-10-10 08:30:00"
}
```

---

## 🔑 4. SMS Provider Configuration

The SMS engine is modular (`backend/config/sms_provider.php`) and configured exclusively through environment variables (`.env`).

### Option A: MSG91 (India DLT Compliant)
1. Register entity on [Vilpower / Jio / Airtel DLT Portal](https://www.vilpower.in/).
2. Obtain Header/Sender ID (e.g. `GUJGOV`) and Template ID (DLT Registration ID).
3. Set in `.env`:
```env
SMS_PROVIDER=msg91
MSG91_AUTH_KEY=your_msg91_auth_key
MSG91_TEMPLATE_ID=your_dlt_template_id
MSG91_SENDER_ID=GUJGOV
```

### Option B: 2Factor.in (India Direct OTP Gateway)
1. Sign up on [2Factor.in](https://2factor.in/).
2. Set in `.env`:
```env
SMS_PROVIDER=2factor
TWOFACTOR_API_KEY=your_2factor_api_key
TWOFACTOR_TEMPLATE_NAME=SmartSevaOTP
```

### Option C: Twilio (Global & India +91)
1. Obtain Account SID and Auth Token from Twilio Console.
2. Set in `.env`:
```env
SMS_PROVIDER=twilio
TWILIO_ACCOUNT_SID=ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX
TWILIO_AUTH_TOKEN=your_twilio_auth_token
TWILIO_FROM_NUMBER=+1234567890
```

### Option D: Fast2SMS (India Quick Gateway)
```env
SMS_PROVIDER=fast2sms
FAST2SMS_API_KEY=your_fast2sms_api_key
```

### Option E: Local Development / Mock Mode
When developing locally or running automated test suites:
```env
SMS_PROVIDER=mock
SMS_MOCK_DELIVERY=true
```
In mock mode, outgoing OTP deliveries are safely recorded in `backend/logs/sms_audit.log` without consuming telecom SMS credits.

---

## 🗄️ 5. Database Schema & Migration

Database updates are **100% idempotent** and executed automatically on startup by `backend/database/migrate.php`.

### Tables Created:
```sql
-- 1. Challenges table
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

-- 2. Anti-Abuse Rate Limits table
CREATE TABLE IF NOT EXISTS otp_rate_limits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    identifier TEXT NOT NULL,
    action TEXT NOT NULL,
    requested_at TEXT DEFAULT (datetime('now', 'localtime'))
);

-- 3. Application link
ALTER TABLE applications ADD COLUMN mobile_verified INTEGER DEFAULT 0;
ALTER TABLE applications ADD COLUMN mobile_verified_at TEXT;
```

---

## 🧪 6. Automated Testing

Run the automated test suite directly using the PHP CLI:
```bash
php tests/run_tests.php
```

### Test Coverage (38 Assertions):
- ✅ Valid and invalid Indian mobile numbers (+91, 0 prefix, 91 prefix, spaces, length).
- ✅ Rejection of invalid starting digits (0-5) and non-numeric characters.
- ✅ CSPRNG 6-digit randomness check.
- ✅ Salted SHA-256 cryptographic hashing (zero plaintext in DB).
- ✅ 60-second resend cooldown timer enforcement.
- ✅ Attempt decrement and challenge lockout after 5 failed attempts.
- ✅ Expiration validation after 5 minutes.
- ✅ Replay attack prevention (clearing hash upon verification).
- ✅ Anti-abuse IP and mobile rate limiting.
- ✅ Security gate: rejection of unverified submissions (`HTTP 403`).
- ✅ Acceptance of verified submissions with cryptographic HMAC token.
- ✅ Regression testing: Operator authentication, Queue, and Citizen tracking.

---

## 🔒 7. Production Deployment & Security Best Practices

1. **HTTPS Enforcement**: Always deploy with TLS 1.3 certificate (Let's Encrypt / DigiCert) at Gujarat State Data Centre (GSDC).
2. **Environment Variable Protection**: Keep `.env` outside the public web server document root or block access via web server config:
   ```apache
   <Files ".env*">
       Require all denied
   </Files>
   ```
3. **Session Cookie Security**: In production PHP config (`php.ini`):
   ```ini
   session.cookie_httponly = 1
   session.cookie_secure = 1
   session.cookie_samesite = "Strict"
   ```
4. **TRAI DLT Compliance**: Ensure SMS template text matches registered DLT principal entity format exactly to avoid telecom blocking.
