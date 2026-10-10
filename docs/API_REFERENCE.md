# Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
## REST API Reference Documentation

Base URL: `http://localhost:8000/backend/api`

---

## 1. Services Catalog & Dynamic Requirements
### `GET /services.php`
Fetches all active government services or a single service with its dynamic document checklist and form requirements.

#### Query Parameters:
- `id` (optional): Specific service ID (e.g. `1`).

#### Sample Response (`200 OK`):
```json
{
  "success": true,
  "count": 7,
  "services": [
    {
      "id": 1,
      "code": "AADHAAR_NAME",
      "category_gu": "આધાર સેવાઓ",
      "category_en": "Aadhaar Services",
      "title_gu": "નામ સુધારણા (નામ બદલવું)",
      "title_en": "Name Correction / Update",
      "fee": 50.00,
      "sla_days": 2,
      "required_docs": [
        {
          "name_gu": "ઓળખનો માન્ય પુરાવો (POI)",
          "name_en": "Proof of Identity (POI)",
          "mandatory": true,
          "options": [
            "ચૂંટણી ઓળખકાર્ડ (Voter ID)",
            "પાસપોર્ટ (Passport)",
            "પાન કાર્ડ (PAN Card)"
          ]
        }
      ]
    }
  ]
}
```

---

## 2. Citizen Kiosk Application Submission
### `POST /submit.php`
Registers a new citizen application from the kiosk touch interface. Handles document upload, camera snapshot, Aadhaar masking, and generates URN & daily token number.

#### Headers:
`Content-Type: multipart/form-data`

#### Request Parameters:
| Field | Type | Description |
|---|---|---|
| `service_id` | integer | Target service ID |
| `citizen_name_gu` | string | Full name in Gujarati |
| `citizen_name_en` | string | Full name in English |
| `mobile` | string (10 digits) | Active citizen mobile number |
| `aadhaar` | string (12 digits) | Raw Aadhaar (masked automatically) |
| `taluka_office` | string | Government center name |
| `document` | file (binary) | Uploaded PDF, JPG, or PNG document |
| `document_base64` | string (optional) | WebCam captured image data URL |

#### Sample Response (`201 Created`):
```json
{
  "success": true,
  "message": "અરજી સફળતાપૂર્વક નોંધાઈ ગઈ છે! (Application registered successfully)",
  "acknowledgement": {
    "application_id": 4,
    "urn": "GUJ-TSS-2026-894104",
    "token_no": "T-016",
    "service_name_gu": "નામ સુધારણા (નામ બદલવું)",
    "citizen_name_gu": "રમેશકુમાર પ્રવિણચંદ્ર પરમાર",
    "mobile": "9825012345",
    "masked_aadhaar": "XXXXXXXX5412",
    "fee_inr": 50.0,
    "taluka_office": "તાલુકા સેવા સદન - સાણંદ (અમદાવાદ)",
    "submitted_at": "06-10-2026 15:40:22",
    "estimated_completion_date": "08-10-2026",
    "status": "pending",
    "qr_payload": "URN:GUJ-TSS-2026-894104|TOKEN:T-016|NAME:Rameshkumar|OFFICE:Sanand"
  }
}
```

---

## 3. Citizen Status Tracking
### `GET /track.php`
Allows citizens to track status using URN or mobile number.

#### Query Parameters:
- `q`: URN string (e.g. `GUJ-TSS-2026-894102`) or 10-digit mobile number.

#### Sample Response (`200 OK`):
```json
{
  "success": true,
  "count": 1,
  "applications": [
    {
      "id": 1,
      "urn": "GUJ-TSS-2026-894102",
      "token_no": "T-014",
      "status": "pending",
      "status_label": {
        "gu": "ચકાસણી હેઠળ (પ્રક્રિયામાં)",
        "en": "Under Verification",
        "badge": "warning"
      },
      "timeline": [
        { "step": 1, "title_gu": "અરજી સબમિશન (કિઓસ્ક)", "completed": true },
        { "step": 2, "title_gu": "દસ્તાવેજ ચકાસણી (ઓપરેટર)", "completed": false },
        { "step": 3, "title_gu": "અંતિમ મંજૂરી (મામલતદાર)", "completed": false },
        { "step": 4, "title_gu": "સેવા પૂર્ણ", "completed": false }
      ]
    }
  ]
}
```

---

## 4. Government Operator Live Queue & Details
### `GET /applications.php`
Fetches the queue of pending requests with real-time stats for operators.

#### Query Parameters:
- `status` (optional): `pending`, `approved`, `rejected`, `send_back`, `all` (default: `pending`)
- `search` (optional): Search by URN, Citizen Name, or Mobile
- `id` (optional): Fetch full detail of a single application (includes uploaded documents & audit log)

---

## 5. Verification Decision (Approve / Reject / Send Back)
### `POST /verify.php`
Records the operator/supervisor decision on an application.

#### Request Parameters:
| Parameter | Type | Required | Description |
|---|---|---|---|
| `application_id` | integer | Yes | Application ID |
| `decision` | string | Yes | `approve`, `reject`, or `send_back` |
| `rejection_reason_gu` | string | For reject | Standardized Gujarati reason |
| `rejection_reason_en` | string | Optional | English translation |
| `operator_remarks` | string | Optional | Officer remarks |

#### Sample Response (`200 OK`):
```json
{
  "success": true,
  "message": "અરજી સફળતાપૂર્વક મંજૂર કરવામાં આવી! (Application Approved)",
  "application_id": 1,
  "urn": "GUJ-TSS-2026-894102",
  "new_status": "approved",
  "operator_name": "હરેશભાઈ પટેલ (Desk Operator)",
  "decision_date": "2026-10-06 15:52:10"
}
```

---

## 6. Authentication & Session
### `POST /auth.php`
- `action=login`: Authenticate with `username` and `password`.
- `action=me`: Retrieve current session user info.
- `action=logout`: Invalidate session.
