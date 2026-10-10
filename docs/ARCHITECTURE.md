# Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
## System Architecture & Government Data Security Specifications

Designed for **Taluka Seva Sadan / Jan Seva Kendra** under the Revenue Department, Government of Gujarat.

---

## 1. High-Level System Architecture

```mermaid
flowchart TD
    subgraph Public_Touch_Kiosk ["Public Citizen Kiosk (Touch Terminal)"]
        UI1["1. Service Hub (સેવા પસંદગી)"]
        UI2["2. Document Checklist (POI/POA)"]
        UI3["3. Smart Form & WebCam Scanner"]
        UI4["4. Instant Receipt & URN (QR/Barcode)"]
    end

    subgraph Govt_Office ["Taluka Seva Sadan Counter Network (LAN/GSWAN)"]
        OP1["Desk Operator Verification Panel"]
        OP2["Split-Screen Document Viewer (Pan/Zoom)"]
        OP3["Mamlatdar / Supervisor Approval Console"]
    end

    subgraph Application_Layer ["Backend Application Server (PHP 8.2 / REST API)"]
        API_AUTH["/api/auth.php (RBAC Session)"]
        API_SRV["/api/services.php (Catalog)"]
        API_SUB["/api/submit.php (Ingestion & Masking)"]
        API_VER["/api/verify.php (Approval Engine)"]
        API_TRK["/api/track.php (Public Status)"]
    end

    subgraph Secure_Storage ["GSDC / Secure Storage Layer"]
        DB[(Relational DB: SQLite / MySQL)]
        VAULT["Sanitized Document Vault (/uploads)"]
        AUDIT["Immutable Audit Trail (SHA-256 Log)"]
    end

    UI1 --> UI2 --> UI3 --> UI4
    UI3 -->|POST Encrypted Payload| API_SUB
    API_SUB --> DB
    API_SUB --> VAULT
    API_SUB --> AUDIT

    OP1 --> API_AUTH
    OP1 --> API_VER
    API_VER --> DB
    API_VER --> AUDIT

    UI4 -->|Scan QR / Enter URN| API_TRK
    API_TRK --> DB
```

---

## 2. Citizen Self-Service Workflow (Sequence Diagram)

```mermaid
sequenceDiagram
    autonumber
    actor Citizen as નાગરિક (Citizen)
    participant Kiosk as કિઓસ્ક મશીન (Touch Kiosk)
    participant API as સ્માર્ટ સેવા Backend
    participant Storage as ડેટાબેઝ & ઓડિટ
    actor Operator as સરકારી ઓપરેટર / મામલતદાર

    Citizen->>Kiosk: સેવા પસંદ કરે છે (દા.ત. નામ સુધારણા)
    Kiosk->>Citizen: જરૂરી અસલ દસ્તાવેજોનું ચેકલિસ્ટ દર્શાવે છે (POI/POA)
    Citizen->>Kiosk: પુષ્ટિ આપે છે & ફોર્મ ભરે છે
    Citizen->>Kiosk: કેમેરાથી દસ્તાવેજ સ્કેન કરે છે
    Kiosk->>API: POST /api/submit.php (Aadhaar, Form, Document)
    Note over API: Aadhaar 12-અંક માસ્ક (XXXXXXXX1234)<br/>SHA-256 Salting
    API->>Storage: રેકોર્ડ સાચવે છે & ટોકન જનરેટ કરે છે
    API-->>Kiosk: 201 Created (URN, Token, QR Payload)
    Kiosk-->>Citizen: તાત્કાલિક સ્વીકૃતિ પાવતી & થર્મલ ટોકન પ્રિન્ટ

    Operator->>API: GET /api/applications.php (Live Queue)
    API-->>Operator: પેન્ડિંગ અરજીઓ દર્શાવે છે
    Operator->>API: સ્પ્લિટ-સ્ક્રીનમાં દસ્તાવેજ ચકાસે છે (Zoom/Pan)
    Operator->>API: POST /api/verify.php (મંજૂર / નામંજૂર)
    API->>Storage: Status Update & Audit Log Record
    Citizen->>Kiosk: URN દાખલ કરીને સ્થિતિ ચકાસે છે (Track)
    API-->>Citizen: મંજૂર સ્થિતિ & ડિજિટલ સ્લિપ દર્શાવે છે
```

---

## 3. Database Schema Entity-Relationship (ER Diagram)

```mermaid
erDiagram
    SERVICES ||--o{ APPLICATIONS : "categorizes"
    USERS ||--o{ APPLICATIONS : "verifies"
    APPLICATIONS ||--o{ DOCUMENTS : "attaches"
    APPLICATIONS ||--o{ AUDIT_LOGS : "tracks"
    USERS ||--o{ AUDIT_LOGS : "performs"

    SERVICES {
        int id PK
        string code UK
        string category_gu
        string title_gu
        string title_en
        decimal fee
        int sla_days
        json required_docs_json
        json form_fields_json
    }

    USERS {
        int id PK
        string username UK
        string password_hash
        string full_name
        string role "operator | supervisor | admin"
        string taluka_office
        string counter_no
    }

    APPLICATIONS {
        int id PK
        string urn UK "GUJ-TSS-2026-XXXXXX"
        string token_no "T-042"
        int service_id FK
        string citizen_name_gu
        string citizen_name_en
        string mobile
        string aadhaar_hash "Salted SHA-256"
        string aadhaar_last4 "Last 4 digits"
        json current_details_json
        json requested_details_json
        string status "pending | approved | rejected | send_back"
        string priority "normal | urgent | senior_citizen"
        datetime decision_date
        string rejection_reason_gu
        string operator_remarks
    }

    DOCUMENTS {
        int id PK
        int application_id FK
        string doc_type "poi | poa | dob_proof"
        string doc_title_gu
        string file_name
        string file_path
        string mime_type
        int file_size
    }

    AUDIT_LOGS {
        int id PK
        int application_id FK
        int user_id FK
        string action "SUBMITTED | APPROVED | REJECTED"
        string previous_status
        string new_status
        string remarks
        string ip_address
        datetime created_at
    }
```

---

## 4. Government Data Security & Privacy Compliance

Government applications handling identity tokens and citizen demographic information must adhere to stringent national and state standards:

### A. Aadhaar Act 2016 & UIDAI Regulations Compliance
1. **Zero Raw Aadhaar Storage**:
   - The application **NEVER stores the plaintext 12-digit Aadhaar number** on disk or in the database.
   - Aadhaar numbers are immediately converted at ingestion into:
     - `aadhaar_last4`: Display masked token (e.g. `XXXXXXXX1234`).
     - `aadhaar_hash`: Salted SHA-256 cryptographic hash (`hash('sha256', $aadhaar . $salt)`) strictly used for deduplication checks.
2. **Masked Acknowledgements**:
   - All printed kiosk slips, thermal receipts, and screen previews show only masked numbers (`XXXXXXXX1234`).

### B. Indian Information Technology (IT) Act 2000 & CERT-In Directives
1. **Tamper-Proof Audit Trail**:
   - Every single state transition (Citizen Submission, Operator View, Approval, Rejection, Correction) is permanently logged in `audit_logs` with the operator ID, timestamp, IP address, and previous vs new status.
   - Logs are append-only.
2. **Role-Based Access Control (RBAC)**:
   - Desk operators are restricted to their assigned counter and verification duties.
   - Higher privilege actions (Supervisor / Mamlatdar overrides) require supervisory authentication.
3. **Document Sanitization**:
   - File uploads are validated via binary MIME inspection (`FILEINFO_MIME_TYPE`), not just file extensions.
   - Execution permissions are blocked inside `/uploads` via `.htaccess` (`Order Deny,Allow`, `Deny from all` for script executions).
   - Randomized cryptographic file naming prevents file traversal and enumeration attacks.

### C. Gujarat State Data Centre (GSDC) & GSWAN Architecture
- Application is optimized to run over **GSWAN (Gujarat State Wide Area Network)** intranet connections with minimal latency.
- Optimized lightweight payload sizes (< 30KB initial payload) ensure rapid loading even on remote rural Taluka connectivity.
