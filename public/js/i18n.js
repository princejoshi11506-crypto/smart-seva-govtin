/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Gujarati (Primary) & English Localization Dictionary
 * With Kiosk Voice Assistance (Web Speech API)
 */

const translations = {
  gu: {
    // Header & Navigation
    portalTitle: 'સ્માર્ટ સેવા કેન્દ્ર / કિઓસ્ક',
    portalSubtitle: 'તાલુકા સેવા સદન - મહેસૂલ & નાગરિક સેવા પોર્ટલ',
    govtGujarat: 'ગુજરાત સરકાર - નાગરિક ડિજિટલ સેવાઓ',
    navKiosk: 'નાગરિક કિઓસ્ક (નવી અરજી)',
    navTrack: 'અરજી સ્થિતિ ટ્રેકિંગ',
    navOperator: 'સરકારી અધિકારી / ઓપરેટર પોર્ટલ',
    voiceHelp: 'અવાજ સહાય',
    langToggle: 'English',

    // Kiosk Step 1: Service Hub
    step1Title: '૧. ઉપલબ્ધ સરકારી સેવા પસંદ કરો',
    step1Subtitle: 'તમારે જે સેવા માટે અરજી કરવી હોય તેના પર ટચ / ક્લિક કરો.',
    categoryAll: 'બધી સેવાઓ',
    categoryAadhaar: 'આધાર કાર્ડ સેવાઓ',
    categoryRevenue: 'મહેસૂલ અને પ્રમાણપત્રો',
    categoryCivilSupplies: 'અન્ન & પુરવઠા સેવાઓ',
    feeLabel: 'સરકારી ફી',
    slaLabel: 'નિકાલ સમય',
    freeFee: 'નિ:શુલ્ક (મફત)',
    hours: 'કલાક',
    days: 'દિવસ',
    btnSelect: 'સેવા પસંદ કરો →',

    // Kiosk Step 2: Dynamic Document Checklist
    step2Title: '૨. જરૂરી દસ્તાવેજોની ચકાસણી યાદી',
    step2Subtitle: 'અરજી કરતા પહેલા ખાતરી કરો કે તમારી પાસે નીચે મુજબના અસલ દસ્તાવેજો ઉપલબ્ધ છે.',
    mandatoryDocNotice: 'નોંધ: નીચે દર્શાવેલ પૈકી કોઈપણ એક માન્ય અસલ પુરાવો સ્કેન કરવો ફરજિયાત છે.',
    chkConfirmDocs: 'મારી પાસે ઉપરોક્ત તમામ માન્ય દસ્તાવેજો ઉપલબ્ધ છે અને હું આગળ વધવા માંગુ છું.',
    btnProceedForm: 'અરજી ફોર્મ ભરો →',
    btnBack: '← પાછા જાઓ',

    // Kiosk Step 3: Smart Form & Upload
    step3Title: '૩. નાગરિક વિગતો અને દસ્તાવેજ અપલોડ',
    step3Subtitle: 'સરળ વિગતો ભરો અને પુરાવાનો ફોટો સ્કેન / અપલોડ કરો.',
    secCitizenDetails: 'નાગરિકની મૂળભૂત વિગતો',
    lblNameGu: 'અરજદારનું પૂરું નામ (ગુજરાતીમાં)',
    lblNameEn: 'અરજદારનું પૂરું નામ (અંગ્રેજીમાં)',
    lblMobile: 'સક્રિય ૧૦-અંકનો મોબાઈલ નંબર',
    lblMobileVerified: '✓ ચકાસાયેલ (+91 Verified)',
    btnSendOtp: 'OTP મોકલો',
    btnSendingOtp: 'મોકલી રહ્યા છીએ...',
    btnVerifyOtp: 'OTP ચકાસો ✓',
    btnVerifyingOtp: 'ચકાસી રહ્યા છીએ...',
    btnResendOtp: 'ફરીથી OTP મોકલો',
    btnChangeMobile: 'નંબર બદલો',
    otpModalTitle: 'મોબાઈલ નંબર ચકાસણી (OTP Verification)',
    otpModalSubtitle: 'સુરક્ષા અને દસ્તાવેજ પ્રમાણીકરણ માટે તમારા મોબાઈલ પર ૬-અંકનો OTP મોકલવામાં આવ્યો છે.',
    otpTargetMobile: 'OTP મોકલેલ નંબર',
    otpEnterLabel: '૬-અંકનો સુરક્ષિત OTP દાખલ કરો',
    otpResendIn: 'સેકન્ડમાં ફરીથી મોકલી શકશો',
    otpAttemptsRemaining: 'બાકી રહેલા પ્રયાસો',
    otpInvalidFormat: 'માન્ય ૧૦-અંકનો ભારતીય મોબાઈલ નંબર (૬-૯ થી શરૂ થતો) દાખલ કરો.',
    otpVerifyRequired: 'અરજી સબમિટ કરતા પહેલા મોબાઈલ નંબર ચકાસણી (OTP) પૂર્ણ કરવી અનિવાર્ય છે.',
    lblAadhaar: '૧૨-અંકનો આધાર કાર્ડ નંબર',
    lblTaluka: 'તાલુકા સેવા સદન કચેરી',
    secServiceFields: 'સેવા માટે સુધારવાની વિગતો',
    secDocUpload: 'પુરાવાનો દસ્તાવેજ સ્કેન / અપલોડ કરો',
    tabFileUpload: '📁 ફાઇલ પસંદ કરો (PDF, JPG, PNG)',
    tabCameraScan: '📸 કિઓસ્ક કેમેરા સ્કેનર',
    cameraStart: 'કેમેરા શરૂ કરો',
    cameraCapture: 'દસ્તાવેજનો ફોટો પાડો',
    cameraRetake: 'ફરીથી ફોટો પાડો',
    docHelpText: 'મહત્તમ કદ: 10MB. દસ્તાવેજ સ્પષ્ટ અને વાંચી શકાય તેવો હોવો જોઈએ.',
    btnSubmitApplication: 'અરજી સબમિટ કરો અને ટોકન મેળવો ✓',
    submitting: 'અરજી નોંધાઈ રહી છે... કૃપા કરીને પ્રતીક્ષા કરો.',

    // Multiple Documents Management & Kiosk Scanning (Gujarati)
    docPanelTitle: '૩. બહુવિધ દસ્તાવેજ અપલોડ, સ્કેનિંગ અને વ્યવસ્થાપન',
    docPanelSubtitle: 'અરજી માટે જરૂરી તમામ દસ્તાવેજો અપલોડ કરો અથવા કિઓસ્ક કેમેરાથી સ્કેન કરો.',
    docCounterLabel: 'જરૂરી દસ્તાવેજોની સ્થિતિ:',
    docCounterUploaded: 'અપલોડ થયેલ',
    docCounterRequired: 'જરૂરી પૈકી',
    docProgressComplete: 'તમામ ફરજિયાત દસ્તાવેજો સફળતાપૂર્વક અપલોડ થયા છે ✓',
    docProgressPending: 'ધ્યાન આપો: હજુ ફરજિયાત દસ્તાવેજો ખૂટે છે ⚠️',
    filterAll: 'બધા દસ્તાવેજો',
    filterRequired: 'ફરજિયાત',
    filterUploaded: 'અપલોડ થયેલ',
    filterMissing: 'ખૂટે છે',
    filterUnderReview: 'ચકાસણી હેઠળ',
    filterVerified: 'ચકાસાયેલ',
    filterRejected: 'નામંજૂર',
    lblSelectCategory: 'દસ્તાવેજની શ્રેણી પસંદ કરો (Category):',
    dragDropText: 'અહીં ફાઇલો ખેંચીને મૂકો (Drag & Drop) અથવા નીચે ક્લિક કરો',
    btnBrowseFiles: '📁 ફાઇલો પસંદ કરો (Browse Files)',
    btnScanDocument: '📸 દસ્તાવેજ સ્કેન કરો (Scan Document)',
    supportedFormatsNotice: 'સ્વીકાર્ય ફોર્મેટ: PDF, JPG, JPEG, PNG (મહત્તમ 10MB પ્રતિ ફાઇલ)',
    uploadingFiles: 'ફાઇલ અપલોડ થઈ રહી છે... કૃપા કરીને પ્રતીક્ષા કરો.',
    uploadSuccess: 'દસ્તાવેજ સફળતાપૂર્વક અપલોડ થયો!',
    duplicateFileError: 'આ દસ્તાવેજ પહેલેથી જ અપલોડ થયેલ છે! (Duplicate Document)',
    fileTooLargeError: 'ફાઇલનું કદ 10MB કરતાં વધુ છે. કૃપા કરીને નાની ફાઇલ પસંદ કરો.',
    invalidFileTypeError: 'અમાન્ય ફાઇલ પ્રકાર. માત્ર PDF, JPG, JPEG અને PNG ફાઇલો જ સ્વીકાર્ય છે.',
    scanModalTitle: 'કિઓસ્ક બહુવિધ-પાના કેમેરા સ્કેનર (Multi-Page Scanner)',
    scanModalSubtitle: 'અસલ દસ્તાવેજના પાના એક પછી એક કેમેરા સામે રાખી ફોટો પાડો અને સંયુક્ત PDF બનાવો.',
    btnCapturePage: '📸 પાનું કેપ્ચર કરો',
    btnAddNextPage: '➕ આગળનું પાનું ઉમેરો (Add Next Page)',
    btnCombineAndSave: '📄 સંયુક્ત PDF બનાવો & સાચવો (Save as PDF)',
    btnDownloadScanned: '📥 સ્કેન કરેલ PDF ડાઉનલોડ કરો',
    btnRetakePage: '🔄 ફરીથી ફોટો પાડો',
    btnRotatePage: '🔁 ૯૦° ફેરવો (Rotate)',
    btnDeletePage: '🗑️ પાનું કાઢી નાખો',
    pageNumberBadge: 'પાનું',
    pagesCapturedBadge: 'સ્કેન કરેલ પાના:',
    scannerNotDetected: 'કિઓસ્ક સાથે કોઈ ભૌતિક સ્કેનર જોડાણ મળ્યું નથી. કૃપા કરીને કેમેરા સ્કેનર અથવા ફાઇલ અપલોડ વિકલ્પ વાપરો.',
    btnPreview: '👁️ પ્રીવ્યૂ (Preview)',
    btnDownload: '📥 ડાઉનલોડ (Download)',
    btnReplace: '🔄 બદલો (Replace)',
    btnDelete: '🗑️ કાઢી નાખો (Delete)',
    confirmDeleteDoc: 'શું તમે ખરેખર આ દસ્તાવેજ કાઢી નાખવા માંગો છો?',
    statusMissing: 'ખૂટે છે (Missing)',
    statusUploaded: 'અપલોડ થયેલ (Uploaded)',
    statusProcessing: 'પ્રક્રિયા હેઠળ (Processing)',
    statusUnderReview: 'ચકાસણી હેઠળ (Under Review)',
    statusVerified: 'ચકાસાયેલ (Verified ✓)',
    statusRejected: 'નામંજૂર (Rejected ✖)',
    ocrAssistanceNotice: '✨ AI સહાયક નોંધ: OCR ટેક્સ્ટ ઓળખ માત્ર સહાય માટે છે - સત્તાવાર દસ્તાવેજ ચકાસણી ઓપરેટર દ્વારા થશે.',
    missingRequiredDocsWarning: 'અરજી સબમિટ કરવા માટે નીચે દર્શાવેલ ફરજિયાત દસ્તાવેજો અપલોડ કરવા અનિવાર્ય છે:',

    // Kiosk Payment & Service Charges
    secPaymentTitle: 'ચુકવણી અને સેવા શુલ્ક (Payment & Service Charges)',
    secPaymentSubtitle: 'સરકાર માન્ય પારદર્શક શુલ્ક ગણતરી અને ડિજિટલ રસીદ સુવિધા',
    lblServiceRef: 'સેવા સંદર્ભ:',
    lblApplicant: 'અરજદારનું નામ:',
    lblRefId: 'ઓર્ડર / સંદર્ભ આઈડી:',
    thDescription: 'વિગત (Charge Description)',
    thAmount: 'રકમ (Amount ₹)',
    thTotalPayable: 'કુલ ચૂકવવાપાત્ર રકમ (Total Payable):',
    lblSelectPayMethod: 'ચુકવણી પદ્ધતિ પસંદ કરો (Select Payment Method):',
    btnPayNow: 'હમણાં ચૂકવો',
    btnPayAndSubmit: 'ચુકવણી કરો અને અરજી જમા કરો ✓',
    btnFreeSubmit: 'અરજી સબમિટ કરો (નિ:શુલ્ક સેવા) ✓',
    statusPaid: 'ચુકવાયેલ (Paid ✓)',
    statusPending: 'ચુકવણી બાકી (Pending)',
    statusProcessing: 'પ્રક્રિયા હેઠળ (Processing)',
    statusFailed: 'ચુકવણી નિષ્ફળ (Failed)',
    btnCheckPaymentStatus: 'ચુકવણી સ્થિતિ ચકાસો (Check Status)',
    btnViewReceipt: 'સત્તાવાર રસીદ જુઓ',
    btnPrintReceipt: 'રસીદ પ્રિન્ટ કરો',
    btnDownloadReceipt: 'રસીદ ડાઉનલોડ કરો',
    payModalTitle: 'સુરક્ષિત ડિજિટલ ચુકવણી (Secure Payment)',
    payModalSubtitle: 'UPI, QR કોડ અથવા કાર્ડ દ્વારા સુરક્ષિત ચુકવણી પૂર્ણ કરો.',

    // Kiosk Step 4: Acknowledgement Slip & URN
    step4Title: '૪. અરજી સફળ! સ્વીકૃતિ પાવતી',
    step4Subtitle: 'તમારી અરજી તાલુકા સેવા સદન ખાતે સફળતાપૂર્વક નોંધાઈ ગઈ છે.',
    urnLabel: 'અરજી સંદર્ભ નંબર (URN)',
    tokenLabel: 'દૈનિક ટોકન નંબર',
    citizenName: 'અરજદારનું નામ',
    serviceName: 'સેવાનું નામ',
    statusPending: 'પ્રક્રિયા હેઠળ (ચકાસણી પેન્ડિંગ)',
    estDate: 'અપેક્ષિત નિકાલ તારીખ',
    btnPrintSlip: '🖨️ થર્મલ સ્લિપ પ્રિન્ટ કરો',
    btnDownloadA4: '📄 સત્તાવાર A4 પાવતી ડાઉનલોડ કરો',
    btnNewApp: 'નવી અરજી કરો',
    trackSmsNotice: 'તમારા રજિસ્ટર્ડ મોબાઈલ નંબર પર એસએમએસ (SMS) મોકલવામાં આવ્યો છે.',

    // Tracker View
    trackHeader: 'અરજી સ્થિતિ ટ્રેકિંગ સિસ્ટમ',
    trackInputPlaceholder: 'URN નંબર (દા.ત. GUJ-TSS-2026-894102) અથવા મોબાઈલ નં. દાખલ કરો',
    btnTrack: 'સ્થિતિ તપાસો →',
    trackTimeline: 'પ્રક્રિયા સમયરેખા',
    trackDocsAttached: 'જોડેલા દસ્તાવેજો',
    trackRemarks: 'ઓપરેટર / અધિકારીની નોંધ',

    // Operator Panel
    opTitle: 'તાલુકા સેવા સદન - અધિકારી ચકાસણી પોર્ટલ',
    opLoginHeader: 'અધિકારી લૉગિન',
    opUsername: 'યુઝરનેમ',
    opPassword: 'પાસવર્ડ',
    btnLogin: 'લૉગિન કરો',
    btnLogout: 'લૉગઆઉટ',
    opQueueTitle: 'નાગરિક અરજીઓની લાઈવ કતાર (Live Queue)',
    colUrn: 'URN / ટોકન',
    colCitizen: 'નાગરિકનું નામ & મોબાઈલ',
    colService: 'સેવા',
    colDocs: 'દસ્તાવેજ',
    colStatus: 'સ્થિતિ',
    colAction: 'ચકાસણી ક્રિયા',
    btnOpenVerify: 'દસ્તાવેજ ચકાસો',
    
    // Split screen
    splitTitle: 'વિભાજિત ચકાસણી પેનલ (Split-Screen Verification)',
    leftCitizenData: 'અરજદાર વિગતો & દસ્તાવેજ વ્યૂઅર',
    rightOperatorAction: 'ઓપરેટર નિર્ણય કન્સોલ',
    currentData: 'હાલની વિગત (જુની)',
    requestedData: 'સુધારવા માટેની નવી વિગત',
    chkPoiValid: 'ઓળખ / સરનામાનો પુરાવો કાયદેસર અને માન્ય છે',
    chkDetailsMatch: 'ફોર્મમાં ભરેલી વિગત દસ્તાવેજ સાથે પૂર્ણ સુસંગત છે',
    chkLegible: 'દસ્તાવેજની ઝાંખી વગરની સ્પષ્ટ નકલ છે',
    btnApprove: 'મંજૂર કરો (Approve)',
    btnReject: 'નામંજૂર કરો (Reject)',
    btnSendBack: 'પુનઃ સુધારણા માટે પરત (Send Back)',
    rejReasonSelect: 'નામંજૂર કરવાનું સત્તાવાર કારણ પસંદ કરો:',
    opRemarksPlaceholder: 'અધિકારી નોંધ / રિમાર્ક્સ દાખલ કરો...',
    btnConfirmDecision: 'નિર્ણય સબમિટ કરો',
    btnClose: 'બંધ કરો',

    // Authentication System
    navLogin: 'નાગરિક લૉગિન / નોંધણી',
    navLogout: 'લૉગઆઉટ',
    navProfile: 'મારું પ્રોફાઇલ',
    loginHeader: 'નાગરિક & અધિકારી લૉગિન',
    loginSubheader: 'ડિજિટલ સેવા પોર્ટલ - તાલુકા સેવા સદન (ગુજરાત સરકાર)',
    tabCitizen: '👤 નાગરિક લૉગિન',
    tabOfficer: '🛡️ સરકારી અધિકારી',
    lblEmailOrUsername: 'ઈમેલ એડ્રેસ અથવા યુઝરનેમ',
    lblPassword: 'પાસવર્ડ',
    lblRememberMe: 'મને યાદ રાખો (Remember Me)',
    linkForgotPwd: 'પાસવર્ડ ભૂલી ગયા છો?',
    btnSignIn: 'લૉગિન કરો →',
    btnContinueGoogle: 'Google વડે આગળ વધો',
    promptNoAccount: 'ખાતું નથી? નવી નોંધણી કરો',
    promptHasAccount: 'પહેલેથી જ ખાતું છે? લૉગિન કરો',
    registerHeader: 'નવા નાગરિક એકાઉન્ટની નોંધણી',
    registerSubheader: 'સ્માર્ટ સેવા કેન્દ્ર પર ડિજિટલ અરજીઓ અને ટ્રેકિંગ માટે ખાતું બનાવો',
    lblFullName: 'પૂરું નામ (Full Name)',
    lblEmail: 'ઈમેલ એડ્રેસ (Email Address)',
    lblConfirmPassword: 'કન્ફર્મ પાસવર્ડ (Confirm Password)',
    passwordStrength: 'પાસવર્ડ મજબૂતાઈ',
    pwdWeak: 'નબળો',
    pwdFair: 'સાધારણ',
    pwdGood: 'સારો',
    pwdStrong: 'અતિ મજબૂત',
    chkTerms: 'હું ગુજરાત સરકારના ડિજિટલ સેવા નિયમો અને ગોપનીયતા નીતિ સ્વીકારું છું.',
    btnRegister: 'ખાતું બનાવો (Create Account) ✓',
    forgotHeader: 'પાસવર્ડ રીસેટ વિનંતી',
    forgotSubheader: 'તમારું રજિસ્ટર્ડ ઈમેલ એડ્રેસ દાખલ કરો. અમે તમને પાસવર્ડ રીસેટ કરવાની લિંક મોકલીશું.',
    btnSendResetLink: 'રીસેટ લિંક મોકલો →',
    backToLogin: '← લૉગિન પર પાછા જાઓ',
    lblNewPassword: 'નવો પાસવર્ડ',
    btnSetPassword: 'પાસવર્ડ સાચવો (Update Password)',

    // Ayushman Bharat PM-JAY Module
    navAyushman: 'આયુષ્માન PM-JAY સેવાઓ',
    ayushmanTitle: 'આયુષ્માન કાર્ડ & દસ્તાવેજ સેવાઓ',
    ayushmanSubtitle: 'PM-JAY કાર્ડ સુધારણા, e-KYC સહાય & દસ્તાવેજ વ્યવસ્થાપન પોર્ટલ',
    ayushmanGovtNote: 'નોંધ: આ પોર્ટલ કિઓસ્ક સહાય પ્રદાન કરે છે. વાસ્તવિક કાર્ડ સુધારો NHA સત્તાવાર મંજૂરી બાદ થાય છે.',
    ayuServicesHeading: 'આયુષ્માન ભારત ઉપલબ્ધ સેવાઓ (૧૨ સેવાઓ)',
    ayuOfficialBadge: 'સત્તાવાર પોર્ટલ લિંક',
    ayuAssistedBadge: 'ઓપરેટર સહાય જરૂરી',
    ayuStartCorrection: 'સુધારણા માટે અરજી કરો →',
    ayuStep1: 'અરજદાર વિગતો',
    ayuStep2: 'સુધારણા પસંદગી',
    ayuStep3: 'દસ્તાવેજ અપલોડ',
    ayuStep4: 'સમીક્ષા & સબમિટ',
    ayuApplicantName: 'દસ્તાવેજ મુજબ પૂરું નામ *',
    ayuMobile: 'નોંધાયેલ ૧૦-અંકનો મોબાઈલ નંબર (+91) *',
    ayuEmail: 'ઈમેલ એડ્રેસ (વૈકલ્પિક)',
    ayuDistrict: 'જિલ્લો *',
    ayuTaluka: 'તાલુકો *',
    ayuVillage: 'ગામ / શહેર *',
    ayuPmjayId: 'હાલનો PM-JAY આયુષ્માન ID (જો હોય તો)',
    ayuAadhaarLast4: 'આધાર કાર્ડના છેલ્લા ૪-અંક *',
    ayuPrefLang: 'પસંદગીની ભાષા *',
    ayuSelectCorrectionsNotice: 'જે વિગતો સુધારવી હોય તે પસંદ કરો (એક અથવા વધુ):',
    ayuCorrName: 'નામ સુધારણા',
    ayuCorrDob: 'જન્મ તારીખ સુધારણા',
    ayuCorrGender: 'જાતિ / લિંગ સુધારણા',
    ayuCorrAddress: 'સરનામું / મોબાઈલ અપડેટ',
    ayuCorrAadhaar: 'આધાર લિંકિંગ & e-KYC',
    ayuCorrPhoto: 'તાજો ફોટો / પુનઃ e-KYC',
    ayuCorrFamily: 'કુટુંબના નવા સભ્ય ઉમેરો',
    ayuCurrentVal: 'હાલની વિગત',
    ayuRequestedVal: 'સુધારેલ નવી વિગત',
    ayuReason: 'સુધારણાનું કારણ',
    ayuUploadDocNotice: 'માન્ય ફોર્મેટ: JPG, PNG, PDF (મહત્તમ ૫ MB). અસલ દસ્તાવેજનો સ્પષ્ટ ફોટો અપલોડ કરો.',
    ayuConsentText: 'હું આથી ઘોષણા કરું છું કે આપેલ તમામ વિગતો અને પુરાવા સાચા છે. હું મારા ઓળખ દસ્તાવેજોના પ્રોસેસિંગ માટે સંમતિ આપું છું.',
    ayuBtnSubmit: 'સુધારણા અરજી સબમિટ કરો ✓',
    ayuReceiptTitle: 'આયુષ્માન કાર્ડ સુધારણા સહાય પાવતી',
    ayuTrackTitle: 'આયુષ્માન અરજી લાઈવ ટ્રેકિંગ',
    ayuTrackPlaceholder: 'AYU-GUJ-... અથવા ૧૦-અંકનો મોબાઈલ દાખલ કરો',
    ayuBtnTrack: 'સ્થિતિ તપાસો →',
    officialPortalBtn: 'સત્તાવાર PM-JAY પોર્ટલ ખોલો (beneficiary.nha.gov.in) ↗'
  },

  en: {
    // Header & Navigation
    portalTitle: 'Smart Seva Kiosk / Portal',
    portalSubtitle: 'Taluka Seva Sadan - Revenue & Citizen Services Portal',
    govtGujarat: 'Government of Gujarat - Citizen Digital Services',
    navKiosk: 'Citizen Kiosk (New Application)',
    navTrack: 'Application Status Tracking',
    navOperator: 'Govt Operator / Desk Portal',
    voiceHelp: 'Voice Help',
    langToggle: 'ગુજરાતી',

    // Kiosk Step 1: Service Hub
    step1Title: '1. Select Available Government Service',
    step1Subtitle: 'Touch or click the service you wish to update or apply for.',
    categoryAll: 'All Services',
    categoryAadhaar: 'Aadhaar Services',
    categoryRevenue: 'Revenue & Certificates',
    categoryCivilSupplies: 'Civil Supplies',
    feeLabel: 'Official Fee',
    slaLabel: 'Turnaround Time',
    freeFee: 'Free (No Fee)',
    hours: 'Hours',
    days: 'Days',
    btnSelect: 'Select Service →',

    // Kiosk Step 2: Dynamic Document Checklist
    step2Title: '2. Required Document Checklist',
    step2Subtitle: 'Before proceeding, ensure you have valid original supporting documents.',
    mandatoryDocNotice: 'Note: Scanning at least one valid original proof from the list below is mandatory.',
    chkConfirmDocs: 'I confirm that I possess the required valid documents and wish to proceed.',
    btnProceedForm: 'Fill Application Form →',
    btnBack: '← Go Back',

    // Kiosk Step 3: Smart Form & Upload
    step3Title: '3. Citizen Details & Document Upload',
    step3Subtitle: 'Fill simple details and scan/upload your supporting document proof.',
    secCitizenDetails: 'Citizen Basic Details',
    lblNameGu: 'Applicant Full Name (in Gujarati)',
    lblNameEn: 'Applicant Full Name (in English)',
    lblMobile: 'Active 10-Digit Mobile Number',
    lblMobileVerified: '✓ Verified (+91)',
    btnSendOtp: 'Send OTP',
    btnSendingOtp: 'Sending...',
    btnVerifyOtp: 'Verify OTP ✓',
    btnVerifyingOtp: 'Verifying...',
    btnResendOtp: 'Resend OTP',
    btnChangeMobile: 'Change Number',
    otpModalTitle: 'Mobile Number Verification (OTP)',
    otpModalSubtitle: 'A 6-digit OTP has been dispatched to your mobile number for identity verification.',
    otpTargetMobile: 'OTP Sent To Mobile',
    otpEnterLabel: 'Enter 6-Digit Secure OTP',
    otpResendIn: 'Resend available in',
    otpAttemptsRemaining: 'Attempts remaining',
    otpInvalidFormat: 'Please enter a valid 10-digit Indian mobile number starting with 6-9.',
    otpVerifyRequired: 'Mobile OTP verification is mandatory before submitting your application.',
    lblAadhaar: '12-Digit Aadhaar Card Number',
    lblTaluka: 'Taluka Seva Sadan Office',
    secServiceFields: 'Requested Service Update Details',
    secDocUpload: 'Scan / Upload Supporting Document Proof',
    tabFileUpload: '📁 Upload File (PDF, JPG, PNG)',
    tabCameraScan: '📸 Kiosk Camera Scanner',
    cameraStart: 'Start Camera',
    cameraCapture: 'Capture Document Photo',
    cameraRetake: 'Retake Photo',
    docHelpText: 'Max size: 10MB. Document must be clear and legible.',
    btnSubmitApplication: 'Submit Application & Get Token ✓',
    submitting: 'Registering application... Please wait.',

    // Multiple Documents Management & Kiosk Scanning (English)
    docPanelTitle: '3. Multiple Documents Upload, Scanning & Management',
    docPanelSubtitle: 'Upload or scan all required documents for your application via Kiosk terminal.',
    docCounterLabel: 'Required Documents Status:',
    docCounterUploaded: 'Uploaded',
    docCounterRequired: 'of Required',
    docProgressComplete: 'All mandatory documents uploaded successfully ✓',
    docProgressPending: 'Action Needed: Mandatory documents are still missing ⚠️',
    filterAll: 'All Documents',
    filterRequired: 'Required',
    filterUploaded: 'Uploaded',
    filterMissing: 'Missing',
    filterUnderReview: 'Under Review',
    filterVerified: 'Verified',
    filterRejected: 'Rejected',
    lblSelectCategory: 'Select Document Category:',
    dragDropText: 'Drag and drop files here, or click Browse below',
    btnBrowseFiles: '📁 Browse Files',
    btnScanDocument: '📸 Scan Document',
    supportedFormatsNotice: 'Supported formats: PDF, JPG, JPEG, PNG (Max 10MB per file)',
    uploadingFiles: 'Uploading document... Please wait.',
    uploadSuccess: 'Document uploaded successfully!',
    duplicateFileError: 'Duplicate Document! This file is already uploaded.',
    fileTooLargeError: 'File size exceeds 10MB limit. Please choose a smaller file.',
    invalidFileTypeError: 'Invalid file format. Only PDF, JPG, JPEG, and PNG files are accepted.',
    scanModalTitle: 'Kiosk Multi-Page Camera Scanner',
    scanModalSubtitle: 'Capture document pages sequentially using terminal camera and combine into a single PDF.',
    btnCapturePage: '📸 Capture Page',
    btnAddNextPage: '➕ Add Next Page',
    btnCombineAndSave: '📄 Combine into PDF & Save',
    btnDownloadScanned: '📥 Download Scanned PDF',
    btnRetakePage: '🔄 Retake Photo',
    btnRotatePage: '🔁 Rotate 90°',
    btnDeletePage: '🗑️ Delete Page',
    pageNumberBadge: 'Page',
    pagesCapturedBadge: 'Pages captured:',
    scannerNotDetected: 'No physical hardware scanner detected. Please use camera scan or file upload.',
    btnPreview: '👁️ Preview',
    btnDownload: '📥 Download',
    btnReplace: '🔄 Replace',
    btnDelete: '🗑️ Delete',
    confirmDeleteDoc: 'Are you sure you want to remove this document?',
    statusMissing: 'Missing',
    statusUploaded: 'Uploaded',
    statusProcessing: 'Processing',
    statusUnderReview: 'Under Review',
    statusVerified: 'Verified ✓',
    statusRejected: 'Rejected ✖',
    ocrAssistanceNotice: '✨ AI Assistant Note: OCR text detection is for assistance only - official verification is performed by desk operators.',
    missingRequiredDocsWarning: 'The following mandatory documents must be uploaded before submitting:',

    // Kiosk Payment & Service Charges
    secPaymentTitle: 'Payment & Service Charges',
    secPaymentSubtitle: 'Government-authorized transparent fee calculation & official receipt',
    lblServiceRef: 'Service Reference:',
    lblApplicant: 'Applicant Name:',
    lblRefId: 'Order / Reference ID:',
    thDescription: 'Charge Description',
    thAmount: 'Amount (₹)',
    thTotalPayable: 'Total Payable Amount:',
    lblSelectPayMethod: 'Select Payment Method:',
    btnPayNow: 'Pay Now',
    btnPayAndSubmit: 'Pay & Submit Application ✓',
    btnFreeSubmit: 'Submit Application (Free Service) ✓',
    statusPaid: 'Paid ✓',
    statusPending: 'Payment Pending',
    statusProcessing: 'Processing',
    statusFailed: 'Payment Failed',
    btnCheckPaymentStatus: 'Check Payment Status',
    btnViewReceipt: 'View Official Receipt',
    btnPrintReceipt: 'Print Receipt',
    btnDownloadReceipt: 'Download Receipt',
    payModalTitle: 'Secure Digital Payment Gateway',
    payModalSubtitle: 'Complete payment securely via UPI QR, Debit/Credit Card, or Net Banking.',

    // Kiosk Step 4: Acknowledgement Slip & URN
    step4Title: '4. Application Successful! Acknowledgement Slip',
    step4Subtitle: 'Your application has been registered at Taluka Seva Sadan.',
    urnLabel: 'Update Request Number (URN)',
    tokenLabel: 'Daily Queue Token No',
    citizenName: 'Applicant Name',
    serviceName: 'Service Name',
    statusPending: 'Under Process (Pending Verification)',
    estDate: 'Estimated Completion Date',
    btnPrintSlip: '🖨️ Print Thermal Slip',
    btnDownloadA4: '📄 Download Official A4 Receipt',
    btnNewApp: 'Apply For Another Service',
    trackSmsNotice: 'An SMS confirmation has been dispatched to your mobile number.',

    // Tracker View
    trackHeader: 'Application Status Tracking System',
    trackInputPlaceholder: 'Enter URN (e.g. GUJ-TSS-2026-894102) or 10-digit mobile number',
    btnTrack: 'Check Status →',
    trackTimeline: 'Processing Timeline',
    trackDocsAttached: 'Attached Supporting Documents',
    trackRemarks: 'Officer Remarks & Notes',

    // Operator Panel
    opTitle: 'Taluka Seva Sadan - Officer Verification Portal',
    opLoginHeader: 'Operator & Supervisor Login',
    opUsername: 'Username',
    opPassword: 'Password',
    btnLogin: 'Login',
    btnLogout: 'Logout',
    opQueueTitle: 'Citizen Application Live Queue',
    colUrn: 'URN / Token',
    colCitizen: 'Citizen Name & Mobile',
    colService: 'Service',
    colDocs: 'Document',
    colStatus: 'Status',
    colAction: 'Verification Action',
    btnOpenVerify: 'Verify Documents',
    
    // Split screen
    splitTitle: 'Split-Screen Verification Panel',
    leftCitizenData: 'Applicant Details & Document Viewer',
    rightOperatorAction: 'Operator Decision Console',
    currentData: 'Current Details (Old)',
    requestedData: 'Requested New Details',
    chkPoiValid: 'Proof of Identity / Address is valid and legitimate',
    chkDetailsMatch: 'Entered details match supporting document exactly',
    chkLegible: 'Document scan is sharp and clearly readable',
    btnApprove: 'Approve (મંજૂર કરો)',
    btnReject: 'Reject (નામંજૂર કરો)',
    btnSendBack: 'Send Back for Correction',
    rejReasonSelect: 'Select Standard Rejection Reason:',
    opRemarksPlaceholder: 'Enter official remarks / instructions...',
    btnConfirmDecision: 'Submit Decision',
    btnClose: 'Close',

    // Authentication System
    navLogin: 'Citizen Login / Register',
    navLogout: 'Logout',
    navProfile: 'My Profile',
    loginHeader: 'Citizen & Officer Login',
    loginSubheader: 'Digital Seva Portal - Taluka Seva Sadan (Govt of Gujarat)',
    tabCitizen: '👤 Citizen Login',
    tabOfficer: '🛡️ Government Officer',
    lblEmailOrUsername: 'Email Address or Username',
    lblPassword: 'Password',
    lblRememberMe: 'Remember Me',
    linkForgotPwd: 'Forgot Password?',
    btnSignIn: 'Sign In →',
    btnContinueGoogle: 'Continue with Google',
    promptNoAccount: "Don't have an account? Sign Up",
    promptHasAccount: 'Already have an account? Log In',
    registerHeader: 'Citizen Account Registration',
    registerSubheader: 'Create an account for digital governance applications and live tracking',
    lblFullName: 'Full Name',
    lblEmail: 'Email Address',
    lblConfirmPassword: 'Confirm Password',
    passwordStrength: 'Password Strength',
    pwdWeak: 'Weak',
    pwdFair: 'Fair',
    pwdGood: 'Good',
    pwdStrong: 'Strong',
    chkTerms: 'I accept the Digital Gujarat Terms of Service and Privacy Policy.',
    btnRegister: 'Create Account ✓',
    forgotHeader: 'Password Reset Request',
    forgotSubheader: 'Enter your registered email address to receive a secure password recovery link.',
    btnSendResetLink: 'Send Reset Link →',
    backToLogin: '← Back to Login',
    lblNewPassword: 'New Password',
    btnSetPassword: 'Update Password',

    // Ayushman Bharat PM-JAY Module
    navAyushman: 'Ayushman PM-JAY Services',
    ayushmanTitle: 'Ayushman Card & Document Services',
    ayushmanSubtitle: 'PM-JAY Card Correction, e-KYC Assistance & Document Management Portal',
    ayushmanGovtNote: 'Note: This portal provides kiosk assistance. Official card changes occur after NHA authorized verification.',
    ayuServicesHeading: 'Ayushman Bharat Available Services (12 Services)',
    ayuOfficialBadge: 'Official Portal Referral',
    ayuAssistedBadge: 'Operator Assistance Required',
    ayuStartCorrection: 'Apply for Correction →',
    ayuStep1: 'Applicant Details',
    ayuStep2: 'Select Corrections',
    ayuStep3: 'Upload Documents',
    ayuStep4: 'Review & Submit',
    ayuApplicantName: 'Full Name as per Proof *',
    ayuMobile: 'Registered 10-Digit Mobile (+91) *',
    ayuEmail: 'Email Address (Optional)',
    ayuDistrict: 'District *',
    ayuTaluka: 'Taluka / Sub-District *',
    ayuVillage: 'Village / City *',
    ayuPmjayId: 'Current PM-JAY Ayushman ID (If Available)',
    ayuAadhaarLast4: 'Last 4 Digits of Aadhaar *',
    ayuPrefLang: 'Preferred Language *',
    ayuSelectCorrectionsNotice: 'Select the details to correct (one or more):',
    ayuCorrName: 'Name Correction',
    ayuCorrDob: 'Date of Birth (DOB) Correction',
    ayuCorrGender: 'Gender Correction',
    ayuCorrAddress: 'Address / Contact Update',
    ayuCorrAadhaar: 'Aadhaar Linking & e-KYC',
    ayuCorrPhoto: 'Latest Photo / Re-e-KYC',
    ayuCorrFamily: 'Add Eligible Family Member',
    ayuCurrentVal: 'Current Information',
    ayuRequestedVal: 'Requested Corrected Information',
    ayuReason: 'Reason for Correction',
    ayuUploadDocNotice: 'Accepted formats: JPG, PNG, PDF (Max 5 MB). Upload clear scanned copies of original proofs.',
    ayuConsentText: 'I hereby declare that all provided details and proofs are genuine. I consent to processing my identity documents for Ayushman assistance.',
    ayuBtnSubmit: 'Submit Correction Request ✓',
    ayuReceiptTitle: 'Ayushman Card Assistance Acknowledgement Slip',
    ayuTrackTitle: 'Live Ayushman Application Tracking',
    ayuTrackPlaceholder: 'Enter AYU-GUJ-... or 10-digit mobile',
    ayuBtnTrack: 'Track Status →',
    officialPortalBtn: 'Open Official PM-JAY Portal (beneficiary.nha.gov.in) ↗'
  },

  hi: {
    // Header & Navigation
    portalTitle: 'स्मार्ट सेवा केंद्र / कियोस्क',
    portalSubtitle: 'तालुका सेवा सदन - राजस्व एवं नागरिक सेवा पोर्टल',
    govtGujarat: 'गुजरात सरकार - नागरिक डिजिटल सेवाएं',
    navKiosk: 'नागरिक कियोस्क (नया आवेदन)',
    navTrack: 'आवेदन स्थिति ट्रैकिंग',
    navOperator: 'शासकीय अधिकारी / ऑपरेटर पोर्टल',
    voiceHelp: 'ध्वनि सहायता',
    langToggle: 'English / ગુજરાતી',

    // Ayushman Bharat PM-JAY Module
    navAyushman: 'आयुष्मान PM-JAY सेवाएं',
    ayushmanTitle: 'आयुष्मान कार्ड एवं दस्तावेज़ सेवाएं',
    ayushmanSubtitle: 'PM-JAY कार्ड सुधार, e-KYC सहायता एवं दस्तावेज़ प्रबंधन पोर्टल',
    ayushmanGovtNote: 'सूचना: यह पोर्टल कियोस्क सहायता प्रदान करता है। वास्तविक कार्ड संशोधन NHA अधिकृत सत्यापन के बाद होता है।',
    ayuServicesHeading: 'आयुष्मान भारत उपलब्ध सेवाएं (१२ सेवाएं)',
    ayuOfficialBadge: 'आधिकारिक पोर्टल लिंक',
    ayuAssistedBadge: 'ऑपरेटर सहायता आवश्यक',
    ayuStartCorrection: 'सुधार हेतु आवेदन करें →',
    ayuStep1: 'आवेदक विवरण',
    ayuStep2: 'सुधार चयन',
    ayuStep3: 'दस्तावेज़ अपलोड',
    ayuStep4: 'समीक्षा एवं सबमिट',
    ayuApplicantName: 'दस्तावेज़ अनुसार पूरा नाम *',
    ayuMobile: 'पंजीकृत १०-अंकीय मोबाइल नंबर (+91) *',
    ayuEmail: 'ईमेल पता (वैकल्पिक)',
    ayuDistrict: 'जिला *',
    ayuTaluka: 'तालुका / तहसील *',
    ayuVillage: 'गाँव / शहर *',
    ayuPmjayId: 'मौजूदा PM-JAY आयुष्मान ID (यदि उपलब्ध हो)',
    ayuAadhaarLast4: 'आधार कार्ड के अंतिम ४ अंक *',
    ayuPrefLang: 'पसंदीदा भाषा *',
    ayuSelectCorrectionsNotice: 'जो विवरण सुधारना चाहते हैं उन्हें चुनें (एक या अधिक):',
    ayuCorrName: 'नाम सुधार',
    ayuCorrDob: 'जन्म तिथि (DOB) सुधार',
    ayuCorrGender: 'लिंग (Gender) सुधार',
    ayuCorrAddress: 'पता / मोबाइल अपडेट',
    ayuCorrAadhaar: 'आधार लिंकिंग एवं e-KYC',
    ayuCorrPhoto: 'नवीनतम फोटो / पुनः e-KYC',
    ayuCorrFamily: 'पात्र परिवार सदस्य जोड़ें',
    ayuCurrentVal: 'वर्तमान विवरण',
    ayuRequestedVal: 'सुधार हेतु नया विवरण',
    ayuReason: 'सुधार का कारण',
    ayuUploadDocNotice: 'स्वीकृत प्रारूप: JPG, PNG, PDF (अधिकतम ५ MB)। मूल प्रमाण की स्पष्ट प्रति अपलोड करें।',
    ayuConsentText: 'मैं घोषणा करता हूँ कि दिए गए सभी विवरण एवं प्रमाण सत्य हैं। मैं पहचान दस्तावेज़ों के प्रसंस्करण हेतु सहमति देता हूँ।',
    ayuBtnSubmit: 'सुधार अनुरोध सबमिट करें ✓',
    ayuReceiptTitle: 'आयुष्मान कार्ड सुधार सहायता पावती',
    ayuTrackTitle: 'आयुष्मान आवेदन लाइव ट्रैकिंग',
    ayuTrackPlaceholder: 'AYU-GUJ-... अथवा १०-अंकीय मोबाइल दर्ज करें',
    ayuBtnTrack: 'स्थिति जांचें →',
    officialPortalBtn: 'आधिकारिक PM-JAY पोर्टल खोलें (beneficiary.nha.gov.in) ↗',

    // Multiple Documents Management & Kiosk Scanning (Hindi)
    docPanelTitle: '३. बहु-दस्तावेज़ अपलोड, स्कैनिंग एवं प्रबंधन',
    docPanelSubtitle: 'आवेदन हेतु आवश्यक सभी दस्तावेज़ अपलोड करें अथवा कियोस्क कैमरे से स्कैन करें।',
    docCounterLabel: 'आवश्यक दस्तावेज़ स्थिति:',
    docCounterUploaded: 'अपलोड किए गए',
    docCounterRequired: 'अनिवार्य में से',
    docProgressComplete: 'सभी अनिवार्य दस्तावेज़ सफलतापूर्वक अपलोड किए गए ✓',
    docProgressPending: 'ध्यान दें: अभी अनिवार्य दस्तावेज़ शेष हैं ⚠️',
    filterAll: 'सभी दस्तावेज़',
    filterRequired: 'अनिवार्य',
    filterUploaded: 'अपलोड किए गए',
    filterMissing: 'अनुपलब्ध',
    filterUnderReview: 'समीक्षाधीन',
    filterVerified: 'सत्यापित',
    filterRejected: 'अस्वीकृत',
    lblSelectCategory: 'दस्तावेज़ श्रेणी चुनें (Category):',
    dragDropText: 'फ़ाइलें यहाँ खींचें या नीचे ब्राउज़ पर क्लिक करें',
    btnBrowseFiles: '📁 फ़ाइलें चुनें (Browse Files)',
    btnScanDocument: '📸 दस्तावेज़ स्कैन करें (Scan Document)',
    supportedFormatsNotice: 'स्वीकार्य प्रारूप: PDF, JPG, JPEG, PNG (अधिकतम 10MB प्रति फ़ाइल)',
    uploadingFiles: 'फ़ाइल अपलोड हो रही है... कृपया प्रतीक्षा करें।',
    uploadSuccess: 'दस्तावेज़ सफलतापूर्वक अपलोड हुआ!',
    duplicateFileError: 'यह दस्तावेज़ पहले ही अपलोड किया जा चुका है! (Duplicate)',
    fileTooLargeError: 'फ़ाइल का आकार 10MB से अधिक है। कृपया छोटी फ़ाइल चुनें।',
    invalidFileTypeError: 'अमान्य फ़ाइल प्रकार। केवल PDF, JPG, JPEG और PNG फ़ाइलें ही मान्य हैं।',
    scanModalTitle: 'कियोस्क बहु-पृष्ठ कैमरा स्कैनर (Multi-Page Scanner)',
    scanModalSubtitle: 'मूल दस्तावेज़ के पृष्ठ एक-एक करके कैमरे के समक्ष रखें और संयुक्त PDF बनाएं।',
    btnCapturePage: '📸 पृष्ठ कैप्चर करें',
    btnAddNextPage: '➕ अगला पृष्ठ जोड़ें (Add Next Page)',
    btnCombineAndSave: '📄 संयुक्त PDF बनाएं एवं सहेजें',
    btnDownloadScanned: '📥 स्कैन PDF डाउनलोड करें',
    btnRetakePage: '🔄 पुनः फोटो लें',
    btnRotatePage: '🔁 ९०° घुमाएं',
    btnDeletePage: '🗑️ पृष्ठ हटाएं',
    pageNumberBadge: 'पृष्ठ',
    pagesCapturedBadge: 'स्कैन किए गए पृष्ठ:',
    scannerNotDetected: 'कियोस्क से कोई भौतिक स्कैनर कनेक्ट नहीं मिला। कृपया कैमरा या फ़ाइल अपलोड का उपयोग करें।',
    btnPreview: '👁️ पूर्वावलोकन (Preview)',
    btnDownload: '📥 डाउनलोड (Download)',
    btnReplace: '🔄 बदलें (Replace)',
    btnDelete: '🗑️ हटाएं (Delete)',
    confirmDeleteDoc: 'क्या आप वास्तव में इस दस्तावेज़ को हटाना चाहते हैं?',
    statusMissing: 'अनुपलब्ध (Missing)',
    statusUploaded: 'अपलोड हुआ (Uploaded)',
    statusProcessing: 'प्रसंस्करण (Processing)',
    statusUnderReview: 'समीक्षाधीन (Under Review)',
    statusVerified: 'सत्यापित (Verified ✓)',
    statusRejected: 'अस्वीकृत (Rejected ✖)',
    ocrAssistanceNotice: '✨ AI सहायता: OCR पहचान केवल सहायता हेतु है - आधिकारिक सत्यापन डेस्क ऑपरेटर द्वारा होगा।',
    missingRequiredDocsWarning: 'आवेदन सबमिट करने से पहले निम्न अनिवार्य दस्तावेज़ अपलोड करना आवश्यक है:',

    // Kiosk Payment & Service Charges
    secPaymentTitle: 'भुगतान एवं सेवा शुल्क (Payment & Service Charges)',
    secPaymentSubtitle: 'सरकार अधिकृत पारदर्शी शुल्क गणना एवं डिजिटल रसीद सुविधा',
    lblServiceRef: 'सेवा संदर्भ:',
    lblApplicant: 'आवेदक का नाम:',
    lblRefId: 'ऑर्डर / संदर्भ ID:',
    thDescription: 'विवरण (शुल्क विवरण)',
    thAmount: 'राशि (₹)',
    thTotalPayable: 'कुल देय राशि (Total Payable):',
    lblSelectPayMethod: 'भुगतान विधि चुनें (Select Payment Method):',
    btnPayNow: 'अभी भुगतान करें',
    btnPayAndSubmit: 'भुगतान करें और आवेदन जमा करें ✓',
    btnFreeSubmit: 'आवेदन सबमिट करें (नि:शुल्क सेवा) ✓',
    statusPaid: 'भुगतान सफल (Paid ✓)',
    statusPending: 'भुगतान लंबित (Pending)',
    statusProcessing: 'प्रक्रियाधीन (Processing)',
    statusFailed: 'भुगतान विफल (Failed)',
    btnCheckPaymentStatus: 'भुगतान स्थिति जांचें (Check Status)',
    btnViewReceipt: 'आधिकारिक रसीद देखें',
    btnPrintReceipt: 'रसीद प्रिंट करें',
    btnDownloadReceipt: 'रसीद डाउनलोड करें',
    payModalTitle: 'सुरक्षित डिजिटल भुगतान (Secure Payment)',
    payModalSubtitle: 'UPI QR, कार्ड अथवा नेट बैंकिंग द्वारा सुरक्षित भुगतान पूरा करें।'
  }
};

let currentLang = localStorage.getItem('smart_seva_lang') || 'gu';

function t(key) {
  if (translations[currentLang] && translations[currentLang][key]) {
    return translations[currentLang][key];
  }
  if (translations['en'] && translations['en'][key]) {
    return translations['en'][key];
  }
  return key;
}

function setLanguage(lang) {
  if (translations[lang]) {
    currentLang = lang;
    localStorage.setItem('smart_seva_lang', currentLang);
    applyLanguage(currentLang);
    if (typeof onLanguageChanged === 'function') {
      onLanguageChanged(currentLang);
    }
  }
}

function toggleLanguage() {
  if (currentLang === 'gu') {
    currentLang = 'hi';
  } else if (currentLang === 'hi') {
    currentLang = 'en';
  } else {
    currentLang = 'gu';
  }
  localStorage.setItem('smart_seva_lang', currentLang);
  applyLanguage(currentLang);
  if (typeof onLanguageChanged === 'function') {
    onLanguageChanged(currentLang);
  }
}

function applyLanguage(lang) {
  document.querySelectorAll('[data-i18n]').forEach(el => {
    const key = el.getAttribute('data-i18n');
    if (translations[lang] && translations[lang][key]) {
      if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
        el.setAttribute('placeholder', translations[lang][key]);
      } else {
        el.textContent = translations[lang][key];
      }
    }
  });

  const toggleBtn = document.getElementById('btnLangToggle');
  if (toggleBtn) {
    const nextLabels = {
      'gu': '🌐 हिंदी / EN',
      'hi': '🌐 English / ગુજ',
      'en': '🌐 ગુજરાતી / हिं'
    };
    toggleBtn.innerHTML = `<span>${nextLabels[lang] || '🌐 Language'}</span>`;
  }
}

// Web Speech API Voice Guidance in Gujarati / Hindi / English
function speakInstruction(textGu, textEn, textHi = '') {
  if (!('speechSynthesis' in window)) return;
  window.speechSynthesis.cancel();
  
  let text = textGu;
  let voiceLang = 'gu-IN';

  if (currentLang === 'hi') {
    text = textHi || textGu;
    voiceLang = 'hi-IN';
  } else if (currentLang === 'en') {
    text = textEn;
    voiceLang = 'en-IN';
  }

  const utterance = new SpeechSynthesisUtterance(text);
  utterance.lang = voiceLang;
  utterance.rate = 0.95;

  const voices = window.speechSynthesis.getVoices();
  const matchedVoice = voices.find(v => v.lang.includes(voiceLang.slice(0, 2)));
  if (matchedVoice) utterance.voice = matchedVoice;

  window.speechSynthesis.speak(utterance);
}
