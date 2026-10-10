# Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
### Digital Governance Portal for Taluka Seva Sadan / Jan Seva Kendra (Gujarat, India)

**Smart Seva Kiosk / Portal** is a high-speed, touch-optimized digital governance system designed for local government offices (Taluka Seva Sadan / Jan Seva Kendra / Mamlatdar Kacheri) in Gujarat. It eliminates physical queues and paperwork bottlenecks by enabling citizens to self-service Aadhaar updates, certificates, and demographic changes in seconds, while empowering desk operators with a lightning-fast split-screen verification console.

---

## 🌟 Key Features

### 1. Citizen Self-Service Kiosk Mode (Public Interface)
- **Primary Gujarati Interface (શુદ્ધ ગુજરાતી UI)**: Authentic Gujarati terminology with full Unicode support (`Noto Sans Gujarati`) and an instant English toggle.
- **Audio Voice Guidance (અવાજ સહાય)**: Web Speech API synthesis reads out instructions in Gujarati/Indian voice for elderly and rural citizens.
- **Dynamic Document Checklist**: Before opening form inputs, citizens see mandatory valid supporting documents (POI/POA - Voter ID, Light Bill, LC, etc.) and must confirm possession.
- **Touch-Friendly Smart Form**: Large inputs, auto-validation, and virtual keyboard support.
- **Integrated WebCam Scanner & File Upload**: Real-time live camera capture for scanning physical documents directly at the kiosk terminal, alongside PDF/JPG/PNG upload.
- **Instant Acknowledgement & URN Generation**: Generates unique Update Request Number (e.g. `GUJ-TSS-2026-894102`), daily queue token (e.g. `T-014`), and printable thermal / A4 receipts with QR codes and barcodes.

### 2. Citizen Application Status Tracking
- Query by URN or 10-digit mobile number.
- 4-step live milestone timeline:
  1. અરજી સબમિશન (Kiosk Submission)
  2. દસ્તાવેજ ચકાસણી (Operator Desk)
  3. સક્ષમ અધિકારી મંજૂરી (Mamlatdar Approval)
  4. સેવા પૂર્ણ / ડિજિટલ સ્લિપ (Completed)
- Instant receipt reprint option.

### 3. Government Desk Operator & Supervisor Portal
- **Secure Role-Based Login (RBAC)**: Supports Counter Operators and Mamlatdars / Supervisors.
- **Real-Time Request Queue**: Live counters for Pending, Today Approved, Today Rejected, and Total. Auto-sorted by timestamp and priority (e.g. Senior Citizen priority flagging).
- **Split-Screen Verification Panel (વિભાજિત ચકાસણી પેનલ)**:
  - **Left Half**: Citizen demographic details + side-by-side comparison of old vs new requested details + **Interactive Document Viewer** (with Zoom In/Out, Rotate 90°, Pan/Drag, and Fullscreen).
  - **Right Half**: Operator action console with verification checklist, Quick Approve (મંજૂર કરો), Send Back for Correction (પરત મોકલો), and Reject (નામંજૂર કરો) with standardized Gujarati dropdown reasons.

### 4. Government Security & Data Privacy Compliance
- **Aadhaar Act 2016 Compliant**: Never stores plaintext 12-digit Aadhaar. Converts to salted SHA-256 hash and masked `XXXXXXXX1234` display format.
- **Tamper-Proof Audit Trail**: Complete append-only audit log tracking every user action, IP address, and status transition.
- **Document Vault Security**: Restricts direct execution of scripts inside uploads directory via `.htaccess` and verifies binary MIME types.

---

## 🚀 Quick Start Guide

### Option 1: 1-Click Launch (Windows)
Double-click `run-server.bat` in the project root:
```cmd
run-server.bat
```
This initializes the SQLite database and starts the server at `http://127.0.0.1:8000`.

### Option 2: Command Line (PHP Built-in Server)
```bash
# From smart-seva-kiosk folder
php -S 127.0.0.1:8000
```
Then open in your browser:
- **Citizen Kiosk**: [http://127.0.0.1:8000/public/index.html](http://127.0.0.1:8000/public/index.html)
- **Citizen Tracking**: [http://127.0.0.1:8000/public/track.html](http://127.0.0.1:8000/public/track.html)
- **Govt Operator Portal**: [http://127.0.0.1:8000/public/operator.html](http://127.0.0.1:8000/public/operator.html)

---

## 🔑 Demo Login Accounts

| Role | Username | Password | Assigned Office |
|---|---|---|---|
| **Desk Operator (કાઉન્ટર ૩)** | `operator1` | `Seva@2026` | તાલુકા સેવા સદન - સાણંદ (અમદાવાદ) |
| **નાયબ મામલતદાર (Supervisor)** | `mamlatdar1` | `Officer@2026` | તાલુકા સેવા સદન - સાણંદ (અમદાવાદ) |

*(The login screen also features quick 1-click demographic fill buttons for instant testing).*

---

## 📁 Project Directory Structure

```
smart-seva-kiosk/
├── backend/
│   ├── api/
│   │   ├── services.php        # GET services list & dynamic document requirements
│   │   ├── submit.php          # POST new citizen application & document upload
│   │   ├── track.php           # GET tracking details by URN / mobile
│   │   ├── applications.php    # GET operator queue (with filters, pagination)
│   │   ├── verify.php          # POST operator decision (approve/reject/send-back)
│   │   ├── auth.php            # POST operator login/session check/logout
│   │   └── stats.php           # GET dashboard metrics
│   ├── config/
│   │   ├── db.php              # PDO Database connection (SQLite default / MySQL ready)
│   │   └── security.php        # Aadhaar masking, input sanitization, CSRF, auth check
│   ├── database/
│   │   ├── schema.sql          # Production MySQL / MariaDB schema
│   │   ├── init_sqlite.php     # Auto-seeder with Gujarati services & demo test records
│   │   └── smart_seva.db       # SQLite database file (auto-generated)
│   └── uploads/                # Document storage with .htaccess protection
├── public/
│   ├── index.html              # Citizen Self-Service Kiosk Hub (with Smart Seva AI)
│   ├── operator.html           # Government Operator & Verification Dashboard
│   ├── track.html              # Dedicated Citizen Tracking Portal
│   ├── ayushman.html           # Ayushman Bharat PM-JAY & Document Services
│   ├── receipt.html            # Thermal & A4 Official Receipt Generator
│   ├── css/
│   │   ├── style.css           # Custom styles, kiosk touch optimizations, print styles
│   │   └── chatbot.css         # Smart Seva AI floating widget, touch panel & animations
│   └── js/
│       ├── i18n.js             # Comprehensive Gujarati & English dictionary & switcher
│       ├── chatbot.js          # Smart Seva AI voice STT/TTS, conversation & kiosk actions
│       ├── kiosk.js            # Kiosk step-by-step logic, webcam scanner, submission
│       ├── operator.js         # Split-screen verifier, live queue, pan/zoom viewer
│       └── tracker.js          # Live tracking timeline & receipt reprint
├── docs/
│   ├── ARCHITECTURE.md         # Full system architecture, sequence diagrams, security specs
│   └── API_REFERENCE.md        # Complete REST API documentation
├── run-server.bat              # Quick 1-click startup script for Windows using PHP
└── README.md                   # Complete documentation
```

---

## 🤖 Smart Seva AI Assistance Chatbot (સ્માર્ટ સેવા AI)

Smart Seva Kiosk includes an intelligent, multilingual digital assistant (**Smart Seva AI — “તમારી સમસ્યા, અમારું સ્માર્ટ સમાધાન”**) designed to assist citizens, rural users, and first-time digital applicants in Gujarati, Hindi, and English.

### Key Capabilities:
1. **Multilingual Problem Understanding**: Understands colloquial problem statements (e.g. “મારે આવકનો દાખલો કઢાવવો છે”, “મારા રેશન કાર્ડમાં સભ્ય ઉમેરવો છે”, “મારી અરજી રિજેક્ટ થઈ ગઈ છે”) and matches them to official services.
2. **Interactive Kiosk Actions**: Generates clickable action buttons directly inside chat bubbles:
   - **અરજી શરૂ કરો (Start Application)**: Seamlessly opens and transitions to the relevant service form.
   - **સંપૂર્ણ ટ્રેકિંગ પેજ (Track Application)**: Directs to real-time status with pre-filled URN.
   - **આયુષ્માન પોર્ટલ (Ayushman Portal)**: Opens PM-JAY updates and verification workflow.
   - **ઓપરેટર સહાય (Operator Desk)**: Guidance to contact Taluka Seva Sadan helpdesk (1800-233-5500).
3. **Live Database Status Lookup**: Resolves active URNs (`GUJ-TSS-...`, `AYU-GUJ-...`) directly against live records and explains the reviewer's remarks, pending milestones, and corrective actions.
4. **Voice Assistance (Web Speech API)**:
   - **Speech-to-Text (STT)**: Microphone button to dictate problems in Gujarati (`gu-IN`), Hindi (`hi-IN`), or English (`en-IN`).
   - **Text-to-Speech (TTS)**: Reads out answers with an animated speaking avatar and voice wave banner.
5. **Real AI Backend with Grounded Fallback**:
   - Secure server-side PHP endpoint at `backend/api/ai-assistant.php`.
   - Supports Google Gemini API (`GEMINI_API_KEY`) and OpenAI API (`OPENAI_API_KEY`).
   - Grounded in local verified Gujarat government rules with an offline expert knowledge engine that never hallucinates fake fees or requirements.
   - PII protection (automatic masking of 12-digit Aadhaar and 6-digit OTPs).
   - Built-in rate limiting (40 queries per 10 minutes).

### AI Configuration (`backend/.env`):
```env
# Optional external AI providers (falls back gracefully to Expert Knowledge Engine if unset)
GEMINI_API_KEY=your_gemini_api_key_here
AI_MODEL=gemini-1.5-flash

# Or OpenAI
# OPENAI_API_KEY=your_openai_api_key_here
# AI_MODEL=gpt-4o-mini

# Provider selection: auto | gemini | openai | offline
AI_PROVIDER=auto
```

### Running Test Suites:
```bash
# Run AI Chatbot Test Suite (26 tests)
php tests/run_ai_tests.php

# Run Full Test Suites (146 tests total, 100% pass)
php tests/run_tests.php
php tests/run_auth_tests.php
php tests/run_ayushman_tests.php
php tests/run_ai_tests.php
```

---

## 🏛️ Production Deployment
- **Database**: Run `backend/database/schema.sql` on MySQL 8.0+ or MariaDB 10.5+ at Gujarat State Data Centre (GSDC).
- **Environment**: Supports Linux/Apache/Nginx or Windows Server.
