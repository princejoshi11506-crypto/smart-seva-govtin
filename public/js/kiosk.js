/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Citizen Kiosk Workflow Logic & Camera Scanner
 */

let allServices = [];
let selectedService = null;
let webcamStream = null;
let capturedDocumentDataUrl = null;
let activeKioskStep = 1;

// Mobile OTP Verification State
let verifiedMobileNumber = null;
let verificationToken = null;

// Kiosk Payment & Service Charges State
let kioskPaymentState = {
  feeData: null,
  orderId: null,
  orderRef: null,
  receiptNo: null,
  isPaid: false,
  selectedMethod: 'upi_qr',
  docScan: true,
  physicalPrint: false,
  timerInterval: null
};

// Multiple Documents Management & Scanner State
let kioskDocumentsState = {
  draftSessionId: null,
  documents: [],
  activeFilter: 'all',
  scannedPages: [], // array of { dataUrl: string, rotation: number }
  scannerFilter: 'normal',
  scannerStream: null,
  scannerFacingMode: 'environment',
  isScanning: false,
  activePreviewDoc: null,
  previewZoom: 1,
  previewRotation: 0,
  previewPanX: 0,
  previewPanY: 0,
  isDraggingPreview: false,
  dragStartX: 0,
  dragStartY: 0,
  replacingDocId: null,
  isUploading: false,
  maxFileSize: 10 * 1024 * 1024,
  allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png', 'webp']
};


document.addEventListener('DOMContentLoaded', () => {
  applyLanguage(currentLang);
  fetchServices();
  setupEventListeners();
  updateClock();
  setInterval(updateClock, 1000);
});

function updateClock() {
  const el = document.getElementById('liveClock');
  if (el) {
    const now = new Date();
    el.textContent = now.toLocaleDateString(currentLang === 'gu' ? 'gu-IN' : 'en-IN', {
      weekday: 'long',
      year: 'numeric',
      month: 'short',
      day: 'numeric'
    }) + ' | ' + now.toLocaleTimeString();
  }
}

async function fetchServices() {
  try {
    const res = await fetch('/backend/api/services.php');
    const data = await res.json();
    if (data.success) {
      allServices = data.services;
      window.servicesData = allServices;
      window.selectService = selectService;
      renderServices(allServices);

      // Auto-open service if requested via URL (e.g. from AI assistant)
      const urlParams = new URLSearchParams(window.location.search);
      const reqService = urlParams.get('service');
      if (reqService) {
        const found = allServices.find(s => s.code === reqService);
        if (found) {
          setTimeout(() => selectService(found), 150);
        }
      }
    }
  } catch (err) {
    console.error('Failed to load services:', err);
  }
}

function renderServices(services) {
  const grid = document.getElementById('servicesGrid');
  if (!grid) return;
  grid.innerHTML = '';

  const catIcons = {
    'AADHAAR_NAME': '👤',
    'AADHAAR_ADDRESS': '🏠',
    'AADHAAR_DOB': '📅',
    'AADHAAR_MOBILE': '📱',
    'REV_INCOME_CERT': '💰',
    'CASTE_CERT': '🪪',
    'RATION_MEMBER': '👨‍👩‍👧‍👦'
  };

  services.forEach(srv => {
    const icon = catIcons[srv.code] || '📄';
    const card = document.createElement('div');
    card.className = 'service-card group';
    card.onclick = () => selectService(srv);

    const title = currentLang === 'gu' ? srv.title_gu : srv.title_en;
    const category = currentLang === 'gu' ? srv.category_gu : srv.category_en;
    const desc = currentLang === 'gu' ? srv.description_gu : srv.description_en;
    const feeText = srv.fee > 0 ? `₹ ${srv.fee}` : (currentLang === 'gu' ? 'નિ:શુલ્ક' : 'Free');
    const slaText = `${srv.sla_days} ${currentLang === 'gu' ? 'દિવસ' : 'Days'}`;

    card.innerHTML = `
      <div class="flex items-start justify-between">
        <div class="service-icon-box bg-blue-50 text-blue-900 border border-blue-100 group-hover:bg-blue-600 group-hover:text-white transition-colors">
          ${icon}
        </div>
        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
          ${slaText}
        </span>
      </div>
      <div class="mt-2 text-xs font-semibold uppercase tracking-wider text-amber-700">
        ${category}
      </div>
      <h3 class="text-xl font-bold text-slate-900 mt-1 mb-2 group-hover:text-blue-700 transition-colors">
        ${title}
      </h3>
      <p class="text-sm text-slate-600 line-clamp-2 mb-4">
        ${desc}
      </p>
      <div class="mt-auto pt-3 border-t border-slate-100 flex items-center justify-between">
        <div class="text-sm">
          <span class="text-slate-500 font-medium">${t('feeLabel')}:</span>
          <span class="font-bold text-slate-800 ml-1 text-base">${feeText}</span>
        </div>
        <button class="px-4 py-2 bg-blue-50 text-blue-800 hover:bg-blue-700 hover:text-white rounded-lg font-bold text-sm transition-colors flex items-center gap-1">
          <span>${t('btnSelect')}</span>
        </button>
      </div>
    `;
    grid.appendChild(card);
  });
}

function filterServices(category) {
  document.querySelectorAll('.cat-filter-btn').forEach(b => {
    b.classList.remove('bg-blue-800', 'text-white');
    b.classList.add('bg-white', 'text-slate-700');
  });
  event.target.classList.remove('bg-white', 'text-slate-700');
  event.target.classList.add('bg-blue-800', 'text-white');

  if (category === 'all') {
    renderServices(allServices);
  } else {
    const filtered = allServices.filter(s => s.category_en.toLowerCase().includes(category.toLowerCase()));
    renderServices(filtered);
  }
}

function selectService(service) {
  selectedService = service;
  activeKioskStep = 2;
  renderChecklistStep();
  goToStep(2);

  // Audio voice prompt for step 2
  speakInstruction(
    `તમે ${service.title_gu} પસંદ કર્યું છે. કૃપા કરીને જરૂરી અસલ દસ્તાવેજોની યાદી તપાસો.`,
    `You have selected ${service.title_en}. Please verify required supporting documents.`
  );
}

function renderChecklistStep() {
  const container = document.getElementById('checklistContainer');
  if (!container || !selectedService) return;

  const title = currentLang === 'gu' ? selectedService.title_gu : selectedService.title_en;
  document.getElementById('checklistServiceTitle').textContent = title;

  let docsHtml = '';
  selectedService.required_docs.forEach((doc, idx) => {
    const docName = currentLang === 'gu' ? doc.name_gu : doc.name_en;
    const optionsHtml = doc.options.map(opt => `<li class="flex items-center gap-2 text-slate-700"><span class="text-emerald-600 font-bold">✔</span> ${opt}</li>`).join('');

    docsHtml += `
      <div class="bg-slate-50 border border-slate-200 rounded-xl p-5 mb-4 shadow-sm">
        <div class="flex items-center justify-between mb-2">
          <h4 class="text-lg font-bold text-slate-900 flex items-center gap-2">
            <span class="w-7 h-7 bg-blue-700 text-white rounded-full flex items-center justify-center text-sm font-bold">${idx + 1}</span>
            ${docName}
          </h4>
          <span class="px-2.5 py-1 text-xs font-bold rounded-md ${doc.mandatory ? 'bg-red-100 text-red-800' : 'bg-slate-200 text-slate-700'}">
            ${doc.mandatory ? (currentLang === 'gu' ? 'ફરજિયાત અસલ પુરાવો' : 'Mandatory Original') : 'વૈકલ્પિક'}
          </span>
        </div>
        <p class="text-sm text-slate-600 mb-2 font-medium">${t('mandatoryDocNotice')}</p>
        <ul class="space-y-1.5 pl-2 text-sm bg-white p-3 rounded-lg border border-slate-200">
          ${optionsHtml}
        </ul>
      </div>
    `;
  });

  container.innerHTML = docsHtml;
  document.getElementById('confirmDocsCheckbox').checked = false;
  document.getElementById('btnProceedToForm').disabled = true;
}

function onDocCheckboxChange() {
  const chk = document.getElementById('confirmDocsCheckbox');
  const btn = document.getElementById('btnProceedToForm');
  btn.disabled = !chk.checked;
  if (chk.checked) {
    btn.classList.remove('opacity-50', 'cursor-not-allowed');
  } else {
    btn.classList.add('opacity-50', 'cursor-not-allowed');
  }
}

function proceedToForm() {
  activeKioskStep = 3;
  renderFormFields();
  initKioskPaymentSection();
  initKioskDocumentsSystem();
  goToStep(3);

  speakInstruction(
    "કૃપા કરીને અરજદારનું નામ, આધાર નંબર અને મોબાઈલ નંબર દાખલ કરો, અને જરૂરી અસલ દસ્તાવેજો અપલોડ અથવા સ્કેન કરો.",
    "Please enter applicant name, Aadhaar and mobile number, then scan or upload your required documents."
  );
}

function renderFormFields() {
  const container = document.getElementById('dynamicServiceFields');
  if (!container || !selectedService) return;

  document.getElementById('formServiceTitle').textContent = currentLang === 'gu' ? selectedService.title_gu : selectedService.title_en;

  let fieldsHtml = '';
  selectedService.form_fields.forEach(f => {
    const label = currentLang === 'gu' ? f.label_gu : f.label_en;
    if (f.type === 'select') {
      const opts = f.options.map(o => `<option value="${o}">${o}</option>`).join('');
      fieldsHtml += `
        <div>
          <label class="block text-base font-bold text-slate-800 mb-1.5">${label} ${f.required ? '<span class="text-red-500">*</span>' : ''}</label>
          <select name="${f.name}" ${f.required ? 'required' : ''} class="w-full text-lg px-4 py-3 bg-white border-2 border-slate-300 rounded-xl focus:border-blue-700 focus:outline-none">
            ${opts}
          </select>
        </div>
      `;
    } else {
      const showKbBtn = (f.type === 'text');
      fieldsHtml += `
        <div>
          <div class="flex items-center justify-between mb-1.5">
            <label class="block text-base font-bold text-slate-800">${label} ${f.required ? '<span class="text-red-500">*</span>' : ''}</label>
            ${showKbBtn ? `<button type="button" onclick="window.gujKeyboard.openFor(document.querySelector('input[name=\\'${f.name}\\']'))" class="text-xs text-amber-800 bg-amber-100 hover:bg-amber-200 px-2 py-0.5 rounded font-bold border border-amber-300">⌨️ કીબોર્ડ</button>` : ''}
          </div>
          <input type="${f.type}" name="${f.name}" ${f.required ? 'required' : ''} placeholder="${label}" class="w-full text-lg px-4 py-3 bg-white border-2 border-slate-300 rounded-xl focus:border-blue-700 focus:outline-none">
        </div>
      `;
    }
  });

  container.innerHTML = fieldsHtml;
}

// Live Camera Scanner
async function startWebcam() {
  try {
    const video = document.getElementById('webcamVideo');
    const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: 1280, height: 720 } });
    webcamStream = stream;
    video.srcObject = stream;
    video.play();
    document.getElementById('webcamControls').classList.remove('hidden');
    document.getElementById('btnStartCamera').classList.add('hidden');
  } catch (err) {
    alert(currentLang === 'gu' ? 'કિઓસ્ક કેમેરા ઉપલબ્ધ નથી અથવા પરવાનગી નકારી. ફાઇલ અપલોડ વિકલ્પનો ઉપયોગ કરો.' : 'Camera not available or access denied. Please use file upload.');
  }
}

function captureWebcamPhoto() {
  const video = document.getElementById('webcamVideo');
  const canvas = document.createElement('canvas');
  canvas.width = video.videoWidth || 640;
  canvas.height = video.videoHeight || 480;
  const ctx = canvas.getContext('2d');
  ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

  capturedDocumentDataUrl = canvas.toDataURL('image/jpeg', 0.85);

  // Stop camera
  if (webcamStream) {
    webcamStream.getTracks().forEach(t => t.stop());
    webcamStream = null;
  }

  // Show captured preview
  document.getElementById('cameraPreviewImg').src = capturedDocumentDataUrl;
  document.getElementById('cameraPreviewBox').classList.remove('hidden');
  document.getElementById('cameraStreamBox').classList.add('hidden');
}

function retakeWebcamPhoto() {
  capturedDocumentDataUrl = null;
  document.getElementById('cameraPreviewBox').classList.add('hidden');
  document.getElementById('cameraStreamBox').classList.remove('hidden');
  document.getElementById('btnStartCamera').classList.remove('hidden');
  document.getElementById('webcamControls').classList.add('hidden');
  startWebcam();
}

function switchUploadTab(type) {
  if (type === 'file') {
    document.getElementById('fileUploadSection').classList.remove('hidden');
    document.getElementById('cameraScanSection').classList.add('hidden');
    document.getElementById('tabBtnFile').classList.add('bg-blue-800', 'text-white');
    document.getElementById('tabBtnCamera').classList.remove('bg-blue-800', 'text-white');
    if (webcamStream) {
      webcamStream.getTracks().forEach(t => t.stop());
      webcamStream = null;
    }
  } else {
    document.getElementById('fileUploadSection').classList.add('hidden');
    document.getElementById('cameraScanSection').classList.remove('hidden');
    document.getElementById('tabBtnCamera').classList.add('bg-blue-800', 'text-white');
    document.getElementById('tabBtnFile').classList.remove('bg-blue-800', 'text-white');
  }
}

// ============================================================================
// MOBILE NUMBER OTP VERIFICATION WORKFLOW (INDIAN STANDARDS & SECURITY)
// ============================================================================

function showMobileValidationError(msg) {
  const errEl = document.getElementById('mobileErrorText');
  const helpEl = document.getElementById('mobileHelpText');
  if (errEl) {
    errEl.textContent = msg;
    errEl.classList.remove('hidden');
    if (helpEl) helpEl.classList.add('hidden');
  }
}

function clearMobileValidationError() {
  const errEl = document.getElementById('mobileErrorText');
  const helpEl = document.getElementById('mobileHelpText');
  if (errEl) {
    errEl.textContent = '';
    errEl.classList.add('hidden');
    if (helpEl) helpEl.classList.remove('hidden');
  }
}

// ============================================================================
// PAYMENT & SERVICE CHARGES WORKFLOW (Menu Item 3: Form and Scanning)
// ============================================================================

function getApplicantName() {
  const guInput = document.querySelector('input[name="citizen_name_gu"]');
  const enInput = document.querySelector('input[name="citizen_name_en"]');
  const genericInput = document.querySelector('input[name="citizen_name"]');

  const guVal = guInput ? guInput.value.trim() : '';
  const enVal = enInput ? enInput.value.trim() : '';
  const genVal = genericInput ? genericInput.value.trim() : '';

  if (guVal) return guVal;
  if (enVal) return enVal;
  if (genVal) return genVal;

  if (typeof currentUser !== 'undefined' && currentUser && currentUser.full_name) {
    return currentUser.full_name.trim();
  }

  return '';
}

function focusApplicantNameInput() {
  const guInput = document.querySelector('input[name="citizen_name_gu"]') || 
                 document.querySelector('input[name="citizen_name_en"]') || 
                 document.querySelector('input[name="citizen_name"]');
  if (guInput) {
    guInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
    guInput.focus();
  }
}

function updateApplicantNameDisplay() {
  const summaryApp = document.getElementById('paySummaryApplicant');
  if (!summaryApp) return;

  const name = getApplicantName();
  if (name) {
    summaryApp.innerHTML = `<span class="font-bold text-slate-900">${escapeHtml(name)}</span>`;
  } else {
    summaryApp.innerHTML = `
      <button type="button" onclick="focusApplicantNameInput()" 
              class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 font-bold text-xs transition-colors group cursor-pointer" 
              title="${currentLang === 'gu' ? 'અરજદારનું નામ દાખલ કરવા માટે અહીં ક્લિક કરો' : 'Click to enter applicant name'}">
        <span class="text-amber-600">⚠️</span>
        <span class="underline underline-offset-2">${currentLang === 'gu' ? 'અરજદારનું નામ દાખલ કરો' : 'Enter Applicant Name'}</span>
        <span class="text-[10px] text-amber-600 group-hover:translate-x-0.5 transition-transform">✍️</span>
      </button>
    `;
  }
}

function bindApplicantNameListeners() {
  const inputs = [
    document.querySelector('input[name="citizen_name_gu"]'),
    document.querySelector('input[name="citizen_name_en"]'),
    document.querySelector('input[name="citizen_name"]')
  ].filter(Boolean);

  inputs.forEach(input => {
    input.removeEventListener('input', updateApplicantNameDisplay);
    input.removeEventListener('change', updateApplicantNameDisplay);
    input.removeEventListener('keyup', updateApplicantNameDisplay);

    input.addEventListener('input', updateApplicantNameDisplay);
    input.addEventListener('change', updateApplicantNameDisplay);
    input.addEventListener('keyup', updateApplicantNameDisplay);
  });
}

function initKioskPaymentSection() {
  if (!selectedService) return;

  const srvEl = document.getElementById('paySummaryService');
  if (srvEl) {
    srvEl.textContent = currentLang === 'gu' ? selectedService.title_gu : selectedService.title_en;
  }

  // Reset payment state for new order unless active in sessionStorage
  kioskPaymentState.isPaid = false;
  kioskPaymentState.orderId = null;
  kioskPaymentState.receiptNo = null;

  const sessionOrderRef = sessionStorage.getItem('kiosk_active_order_ref_' + selectedService.id);
  if (sessionOrderRef) {
    kioskPaymentState.orderRef = sessionOrderRef;
  }

  const orderIdInput = document.getElementById('paymentOrderIdInput');
  if (orderIdInput) orderIdInput.value = '';
  const orderRefInput = document.getElementById('paymentOrderRefInput');
  if (orderRefInput) orderRefInput.value = kioskPaymentState.orderRef || '';
  const receiptNoInput = document.getElementById('paymentReceiptNoInput');
  if (receiptNoInput) receiptNoInput.value = '';

  const summaryOrderId = document.getElementById('paySummaryOrderId');
  if (summaryOrderId) {
    summaryOrderId.textContent = kioskPaymentState.orderRef || '-- ઓર્ડર તૈયાર થઈ રહ્યો છે... --';
  }

  // Bind live applicant name listeners and update display
  bindApplicantNameListeners();
  updateApplicantNameDisplay();

  recalculateKioskFee();
}

async function recalculateKioskFee() {
  if (!selectedService) return;

  const chkScan = document.getElementById('chkDocScan');
  const chkPrint = document.getElementById('chkPhysicalPrint');
  kioskPaymentState.docScan = chkScan ? chkScan.checked : true;
  kioskPaymentState.physicalPrint = chkPrint ? chkPrint.checked : false;

  try {
    const scannedPages = getBillableScannedPageCount();
    const orderRefParam = kioskPaymentState.orderRef ? `&order_ref=${encodeURIComponent(kioskPaymentState.orderRef)}` : '';
    const url = `/backend/api/payment.php?action=calculate-fee&service_id=${selectedService.id}&doc_scan=${kioskPaymentState.docScan ? '1' : '0'}&physical_print=${kioskPaymentState.physicalPrint ? '1' : '0'}&scanned_pages=${scannedPages}${orderRefParam}`;
    const res = await fetch(url);
    const result = await res.json();

    if (result.success && result.data) {
      kioskPaymentState.feeData = result.data;

      // Handle order reference from server
      if (result.data.order_ref) {
        kioskPaymentState.orderRef = result.data.order_ref;
        sessionStorage.setItem('kiosk_active_order_ref_' + selectedService.id, result.data.order_ref);
        const summaryOrderId = document.getElementById('paySummaryOrderId');
        if (summaryOrderId) {
          summaryOrderId.textContent = result.data.order_ref;
        }
        const orderRefInput = document.getElementById('paymentOrderRefInput');
        if (orderRefInput) {
          orderRefInput.value = result.data.order_ref;
        }
      }

      // Handle applicant name returned by server session if form is currently empty
      if (result.data.applicant_name) {
        const guInput = document.querySelector('input[name="citizen_name_gu"]');
        const enInput = document.querySelector('input[name="citizen_name_en"]');
        if (guInput && !guInput.value) guInput.value = result.data.applicant_name;
        if (enInput && !enInput.value) enInput.value = result.data.applicant_name;
      }
      updateApplicantNameDisplay();

      renderFeeBreakdownTable(result.data);
    }
  } catch (err) {
    console.error('Failed to calculate fees:', err);
  }
}

function renderFeeBreakdownTable(feeData) {
  const tbody = document.getElementById('paymentItemizedTbody');
  const totalDisplay = document.getElementById('payTotalAmountDisplay');
  const submitBtnText = document.getElementById('btnSubmitFormText');
  const payNowBtnText = document.getElementById('btnPayNowInlineText');
  const badgeLabel = document.getElementById('paymentStatusLabel');
  const badgeDot = document.getElementById('paymentStatusDot');
  const badge = document.getElementById('paymentStatusBadge');

  if (!tbody || !totalDisplay) return;

  tbody.innerHTML = '';
  if (Array.isArray(feeData.items)) {
    feeData.items.forEach(item => {
      const tr = document.createElement('tr');
      const label = currentLang === 'gu' ? item.item_gu : (currentLang === 'hi' ? (item.item_hi || item.item_en) : item.item_en);
      const amtStr = item.amount_inr > 0 ? `₹ ${item.amount_inr.toFixed(2)}` : (currentLang === 'gu' ? '₹ 0.00 (નિ:શુલ્ક)' : '₹ 0.00 (Free)');
      
      tr.innerHTML = `
        <td class="py-2.5 px-4 text-slate-800 font-medium">${label}</td>
        <td class="py-2.5 px-4 text-right font-bold text-slate-900 font-mono">${amtStr}</td>
      `;
      tbody.appendChild(tr);
    });
  }

  const totalInr = feeData.total_amount_inr || 0;
  totalDisplay.textContent = `₹ ${totalInr.toFixed(2)}`;

  if (totalInr === 0) {
    // Free service (No payment required)
    kioskPaymentState.isPaid = true;
    if (badge) {
      badge.className = 'self-start sm:self-auto px-3.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-900 border border-emerald-300 flex items-center gap-1.5 shadow-sm';
    }
    if (badgeDot) {
      badgeDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
    }
    if (badgeLabel) {
      badgeLabel.textContent = currentLang === 'gu' ? 'નિ:શુલ્ક સેવા (Free Service)' : 'Free Service';
    }
    if (submitBtnText) {
      submitBtnText.textContent = currentLang === 'gu' ? 'અરજી જમા કરો ✓' : 'Submit Application ✓';
    }
    const payNotice = document.getElementById('paymentActionNotice');
    if (payNotice) payNotice.classList.add('hidden');
    const methodsBox = document.getElementById('paymentMethodsSelectionBox');
    if (methodsBox) methodsBox.classList.add('hidden');
  } else {
    const payNotice = document.getElementById('paymentActionNotice');
    if (payNotice) payNotice.classList.remove('hidden');
    const methodsBox = document.getElementById('paymentMethodsSelectionBox');
    if (methodsBox) methodsBox.classList.remove('hidden');

    if (kioskPaymentState.isPaid) {
      if (badge) {
        badge.className = 'self-start sm:self-auto px-3.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-900 border border-emerald-300 flex items-center gap-1.5 shadow-sm';
      }
      if (badgeDot) badgeDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
      if (badgeLabel) badgeLabel.textContent = currentLang === 'gu' ? 'ચુકવાયેલ (Paid ✓)' : 'Paid ✓';
      if (submitBtnText) submitBtnText.textContent = currentLang === 'gu' ? 'અરજી જમા કરો ✓' : 'Submit Application ✓';
    } else {
      if (badge) {
        badge.className = 'self-start sm:self-auto px-3.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300 flex items-center gap-1.5 shadow-sm';
      }
      if (badgeDot) badgeDot.className = 'w-2 h-2 rounded-full bg-amber-500 animate-pulse';
      if (badgeLabel) badgeLabel.textContent = currentLang === 'gu' ? 'ચુકવણી બાકી (Pending)' : 'Payment Pending';
      if (submitBtnText) submitBtnText.textContent = `₹${totalInr.toFixed(2)} ${currentLang === 'gu' ? 'ચૂકવો અને અરજી જમા કરો ✓' : 'Pay & Submit Application ✓'}`;
      if (payNowBtnText) payNowBtnText.textContent = `₹${totalInr.toFixed(2)} ${t('btnPayNow')}`;
    }
  }
}

function onPaymentMethodChanged(method) {
  kioskPaymentState.selectedMethod = method;
  document.querySelectorAll('.pay-method-card').forEach(card => {
    const radio = card.querySelector('input[type="radio"]');
    if (radio && radio.value === method) {
      card.className = 'pay-method-card flex flex-col items-center justify-center p-3 rounded-xl border-2 border-blue-600 bg-blue-50 text-blue-900 cursor-pointer transition-all shadow-sm';
    } else {
      card.className = 'pay-method-card flex flex-col items-center justify-center p-3 rounded-xl border-2 border-slate-200 bg-white text-slate-700 hover:border-slate-300 cursor-pointer transition-all';
    }
  });
}

async function initiatePaymentFlow() {
  if (!selectedService) {
    alert(currentLang === 'gu' ? 'કૃપા કરીને સેવા પસંદ કરો' : 'Please select a service');
    return;
  }

  // 1. Validate Form Fields Before Opening Gateway
  const citizenName = getApplicantName();
  if (!citizenName) {
    alert(currentLang === 'gu' ? 'કૃપા કરીને અરજદારનું નામ દાખલ કરો.' : 'Please enter citizen/applicant name.');
    focusApplicantNameInput();
    return;
  }

  const mobileInput = document.getElementById('kioskMobileInput');
  const cleanMobile = (mobileInput ? mobileInput.value : '').replace(/\D/g, '');
  if (!/^[6-9]\d{9}$/.test(cleanMobile)) {
    showMobileValidationError(currentLang === 'gu' ? 'કૃપા કરીને માન્ય ૧૦-અંકનો ભારતીય મોબાઈલ નંબર દાખલ કરો.' : 'Please enter a valid 10-digit Indian mobile number.');
    if (mobileInput) {
      mobileInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
      mobileInput.focus();
    }
    return;
  }

  const aadhaarInput = document.querySelector('input[name="aadhaar"]');
  const cleanAadhaar = (aadhaarInput ? aadhaarInput.value : '').replace(/\D/g, '');
  if (cleanAadhaar.length !== 12) {
    alert(currentLang === 'gu' ? 'કૃપા કરીને માન્ય ૧૨-અંકનો આધાર નંબર દાખલ કરો.' : 'Please enter a valid 12-digit Aadhaar number.');
    if (aadhaarInput) {
      aadhaarInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
      aadhaarInput.focus();
    }
    return;
  }

  if (!validateKioskDocumentsReadiness(true)) {
    return;
  }

  // 2. Check if fee is 0 (Free Service)
  const totalAmount = kioskPaymentState.feeData ? kioskPaymentState.feeData.total_amount_inr : selectedService.fee;
  if (totalAmount === 0) {
    kioskPaymentState.isPaid = true;
    submitKioskFormDirectly();
    return;
  }

  const btnPayNow = document.getElementById('btnPayNowInline');
  if (btnPayNow) {
    btnPayNow.disabled = true;
    btnPayNow.innerHTML = `<span class="animate-spin inline-block mr-1">🔄</span> ${currentLang === 'gu' ? 'ઓર્ડર પ્રક્રિયા...' : 'Creating Order...'}`;
  }

  try {
    const res = await fetch('/backend/api/payment.php?action=create-order', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        service_id: selectedService.id,
        doc_scan: kioskPaymentState.docScan,
        physical_print: kioskPaymentState.physicalPrint,
        scanned_pages: getBillableScannedPageCount(),
        citizen_name: citizenName,
        mobile: cleanMobile,
        payment_method: kioskPaymentState.selectedMethod,
        order_ref: kioskPaymentState.orderRef
      })
    });

    const result = await res.json();

    if (!result.success || !result.order) {
      alert(result.error || 'Failed to initialize payment gateway order');
      return;
    }

    const order = result.order;
    kioskPaymentState.orderId = order.order_id;
    if (order.order_ref) {
      kioskPaymentState.orderRef = order.order_ref;
      sessionStorage.setItem('kiosk_active_order_ref_' + selectedService.id, order.order_ref);
    }
    kioskPaymentState.receiptNo = order.receipt_no;

    const orderInput = document.getElementById('paymentOrderIdInput');
    if (orderInput) orderInput.value = order.order_id;
    const orderRefInput = document.getElementById('paymentOrderRefInput');
    if (orderRefInput) orderRefInput.value = kioskPaymentState.orderRef || '';
    const rcpInput = document.getElementById('paymentReceiptNoInput');
    if (rcpInput) rcpInput.value = order.receipt_no;
    const summaryOrderId = document.getElementById('paySummaryOrderId');
    if (summaryOrderId) summaryOrderId.textContent = kioskPaymentState.orderRef || order.order_id;

    // Check if card/netbanking with live Razorpay Checkout SDK
    if ((kioskPaymentState.selectedMethod === 'card' || kioskPaymentState.selectedMethod === 'netbanking') 
        && typeof Razorpay !== 'undefined' 
        && order.key_id 
        && !order.key_id.includes('SmartSeva')) {
      
      const rzp = new Razorpay({
        key: order.key_id,
        amount: order.amount_paise,
        currency: order.currency || 'INR',
        name: 'Smart Seva Kiosk (Govt of Gujarat)',
        description: `${selectedService.title_gu} - ${order.receipt_no}`,
        order_id: order.order_id,
        prefill: {
          name: citizenName,
          contact: cleanMobile
        },
        theme: { color: '#1e3a8a' },
        handler: async function(response) {
          await verifyPaymentWithBackend(
            response.razorpay_order_id || order.order_id,
            response.razorpay_payment_id,
            response.razorpay_signature,
            kioskPaymentState.selectedMethod
          );
        }
      });
      rzp.open();
    } else {
      // Open Dedicated Kiosk UPI QR & Payment Modal
      openPaymentGatewayModal(order);
    }
  } catch (err) {
    console.error('Payment initiation error:', err);
    alert(currentLang === 'gu' ? 'ચુકવણી ગેટવે સર્વર સાથે સંપર્ક થઈ શકતો નથી.' : 'Unable to connect to payment gateway.');
  } finally {
    if (btnPayNow) {
      btnPayNow.disabled = false;
      btnPayNow.innerHTML = `<span>💳</span> <span>${t('btnPayNow')}</span>`;
    }
  }
}

function openPaymentGatewayModal(order) {
  const modal = document.getElementById('paymentGatewayModal');
  if (!modal) return;

  const amt = order.amount_inr || (order.amount_paise / 100);
  document.getElementById('modalPayAmount').textContent = `₹ ${amt.toFixed(2)}`;
  const displayOrderId = order.order_ref ? `${order.order_ref} (${order.order_id})` : order.order_id;
  document.getElementById('modalOrderId').textContent = displayOrderId;
  document.getElementById('modalUpiVpa').textContent = order.upi_vpa || 'smartseva.kiosk@sbi';

  const alertEl = document.getElementById('modalPayAlert');
  if (alertEl) {
    alertEl.className = 'hidden';
    alertEl.textContent = '';
  }

  // Draw dynamic QR code on canvas
  renderUpiQrCode(order.upi_qr_data || `upi://pay?pa=smartseva.kiosk@sbi&pn=Smart%20Seva%20Kiosk&am=${amt}&cu=INR`);

  // Start 5 minute timer
  startUpiTimer(300);

  modal.classList.remove('hidden');
}

function renderUpiQrCode(text) {
  const canvas = document.getElementById('upiQrCanvas');
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  canvas.width = 180;
  canvas.height = 180;

  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, 180, 180);
  ctx.fillStyle = '#0f172a';

  drawQrFinder(ctx, 12, 12, 38);
  drawQrFinder(ctx, 130, 12, 38);
  drawQrFinder(ctx, 12, 130, 38);

  for (let x = 14; x < 166; x += 8) {
    for (let y = 14; y < 166; y += 8) {
      if ((x < 56 && y < 56) || (x > 120 && y < 56) || (x < 56 && y > 120)) continue;
      const seed = Math.sin(x * 17 + y * 11 + text.length * 3);
      if (seed > 0.02) {
        ctx.fillRect(x, y, 6, 6);
      }
    }
  }
}

function startUpiTimer(durationSeconds = 300) {
  if (kioskPaymentState.timerInterval) {
    clearInterval(kioskPaymentState.timerInterval);
  }
  let remaining = durationSeconds;
  const timerEl = document.getElementById('modalPayTimer');

  function updateTimerText() {
    const mins = String(Math.floor(remaining / 60)).padStart(2, '0');
    const secs = String(remaining % 60).padStart(2, '0');
    if (timerEl) timerEl.textContent = `${mins}:${secs}`;
  }
  updateTimerText();

  kioskPaymentState.timerInterval = setInterval(() => {
    remaining--;
    if (remaining <= 0) {
      clearInterval(kioskPaymentState.timerInterval);
      kioskPaymentState.timerInterval = null;
      if (timerEl) timerEl.textContent = '00:00 (કાલક્ષેપ)';
      const alertEl = document.getElementById('modalPayAlert');
      if (alertEl) {
        alertEl.textContent = currentLang === 'gu' ? '⚠️ QR કોડનો સમય સમાપ્ત થયો છે. કૃપા કરીને નવો QR જનરેટ કરો.' : '⚠️ QR Code expired. Please refresh.';
        alertEl.className = 'p-3 rounded-xl text-xs font-bold border bg-red-50 text-red-800 border-red-200 block';
      }
    } else {
      updateTimerText();
    }
  }, 1000);
}

function closePaymentModal() {
  const modal = document.getElementById('paymentGatewayModal');
  if (modal) modal.classList.add('hidden');
  if (kioskPaymentState.timerInterval) {
    clearInterval(kioskPaymentState.timerInterval);
    kioskPaymentState.timerInterval = null;
  }
}

function copyUpiVpa() {
  const vpaEl = document.getElementById('modalUpiVpa');
  const vpa = vpaEl ? vpaEl.textContent.trim() : 'smartseva.kiosk@sbi';
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(vpa);
  }
  alert(currentLang === 'gu' ? 'UPI VPA કોપી કરવામાં આવ્યો છે: ' + vpa : 'UPI VPA copied: ' + vpa);
}

async function checkCurrentPaymentStatus() {
  if (!kioskPaymentState.orderId) return;

  const btn = document.getElementById('btnVerifyPayStatus');
  const alertEl = document.getElementById('modalPayAlert');
  if (btn) btn.disabled = true;

  try {
    const res = await fetch(`/backend/api/payment.php?action=status&order_id=${encodeURIComponent(kioskPaymentState.orderId)}`);
    const data = await res.json();

    if (data.success && data.payment) {
      const p = data.payment;
      if (p.status === 'paid') {
        kioskPaymentState.isPaid = true;
        kioskPaymentState.receiptNo = p.receipt_no;
        if (alertEl) {
          alertEl.textContent = currentLang === 'gu' ? '✓ ચુકવણી સફળતાપૂર્વક ચકાસાઈ ગઈ છે! અરજી નોંધાઈ રહી છે...' : '✓ Payment verified successfully! Submitting application...';
          alertEl.className = 'p-3.5 rounded-xl text-sm font-bold border bg-emerald-50 text-emerald-900 border-emerald-300 block';
        }
        setTimeout(() => {
          closePaymentModal();
          renderFeeBreakdownTable(kioskPaymentState.feeData);
          submitKioskFormDirectly();
        }, 1200);
        return;
      }
    }

    if (alertEl) {
      alertEl.textContent = currentLang === 'gu' ? '⏳ ચુકવણી હજુ બેંક તરફથી પ્રાપ્ત થઈ નથી. કૃપા કરીને UPI એપ્લિકેશનમાંથી મંજૂરી આપો.' : '⏳ Payment pending from bank. Please approve in your UPI app.';
      alertEl.className = 'p-3 rounded-xl text-xs font-bold border bg-amber-50 text-amber-900 border-amber-300 block';
    }
  } catch (err) {
    console.error('Status check error:', err);
  } finally {
    if (btn) btn.disabled = false;
  }
}

async function simulateKioskPaymentCompletion() {
  if (!kioskPaymentState.orderId) {
    alert('ઓર્ડર ઉપલબ્ધ નથી');
    return;
  }

  const fakePaymentId = 'pay_kiosk_sim_' + Math.random().toString(36).substring(2, 10);
  const fakeSignature = 'simulated_kiosk_signature';

  const alertEl = document.getElementById('modalPayAlert');
  if (alertEl) {
    alertEl.textContent = 'કિઓસ્ક સિમ્યુલેશન પ્રક્રિયા ચાલુ છે...';
    alertEl.className = 'p-3 rounded-xl text-xs font-bold border bg-blue-50 text-blue-900 border-blue-200 block';
  }

  await verifyPaymentWithBackend(
    kioskPaymentState.orderId,
    fakePaymentId,
    fakeSignature,
    kioskPaymentState.selectedMethod
  );
}

async function verifyPaymentWithBackend(orderId, paymentId, signature, method) {
  try {
    const res = await fetch('/backend/api/payment.php?action=verify-payment', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        razorpay_order_id: orderId,
        razorpay_payment_id: paymentId,
        razorpay_signature: signature,
        payment_method: method
      })
    });

    const data = await res.json();

    if (data.success && data.payment) {
      kioskPaymentState.isPaid = true;
      if (data.payment.receipt_no) {
        kioskPaymentState.receiptNo = data.payment.receipt_no;
        const rcpInput = document.getElementById('paymentReceiptNoInput');
        if (rcpInput) rcpInput.value = data.payment.receipt_no;
      }

      closePaymentModal();
      renderFeeBreakdownTable(kioskPaymentState.feeData);

      // Auto submit application after authorized verification
      submitKioskFormDirectly();
      return true;
    } else {
      alert(data.error || 'Payment verification failed');
      return false;
    }
  } catch (err) {
    console.error('Payment verification error:', err);
    alert(currentLang === 'gu' ? 'ચુકવણી ચકાસવામાં ક્ષતિ આવી.' : 'Payment verification error.');
    return false;
  }
}

function submitKioskFormDirectly() {
  const form = document.getElementById('kioskCitizenForm');
  if (form) {
    // Dispatch submit event
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
    } else {
      form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
    }
  }
}

// Form Submission
async function submitKioskForm(event) {
  event.preventDefault();
  const form = document.getElementById('kioskCitizenForm');

  // Validate 10-digit Indian mobile number
  const mobileInput = document.getElementById('kioskMobileInput');
  const cleanMobile = (mobileInput ? mobileInput.value : '').replace(/\D/g, '');

  if (!/^[6-9]\d{9}$/.test(cleanMobile)) {
    showMobileValidationError(currentLang === 'gu' ? 'કૃપા કરીને માન્ય ૧૦-અંકનો ભારતીય મોબાઈલ નંબર દાખલ કરો.' : 'Please enter a valid 10-digit Indian mobile number.');
    if (mobileInput) {
      mobileInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
      mobileInput.focus();
    }
    return;
  }

  // Validate document checklist readiness
  if (!validateKioskDocumentsReadiness(true)) {
    return;
  }

  // Intercept if payment is required and not yet completed
  const totalAmount = kioskPaymentState.feeData ? kioskPaymentState.feeData.total_amount_inr : (selectedService ? selectedService.fee : 0);
  if (!kioskPaymentState.isPaid && totalAmount > 0) {
    initiatePaymentFlow();
    return;
  }

  const formData = new FormData(form);
  formData.append('service_id', selectedService.id);
  if (verificationToken) {
    formData.append('verification_token', verificationToken);
  }

  if (kioskPaymentState.orderId) {
    formData.append('payment_order_id', kioskPaymentState.orderId);
  }
  if (kioskPaymentState.orderRef) {
    formData.append('payment_order_ref', kioskPaymentState.orderRef);
  }
  if (kioskPaymentState.receiptNo) {
    formData.append('payment_receipt_no', kioskPaymentState.receiptNo);
  }

  // Bind draft session ID for multiple documents
  if (kioskDocumentsState.draftSessionId) {
    formData.append('draft_session_id', kioskDocumentsState.draftSessionId);
  }

  if (capturedDocumentDataUrl) {
    formData.append('document_base64', capturedDocumentDataUrl);
  }

  const fileInput = document.getElementById('docFileInput');
  const hasUploadedDocs = kioskDocumentsState.documents && kioskDocumentsState.documents.length > 0;
  if (!hasUploadedDocs && !capturedDocumentDataUrl && (!fileInput || !fileInput.files || fileInput.files.length === 0)) {
    alert(currentLang === 'gu' ? 'મહેરબાની કરીને દસ્તાવેજનો ફોટો પાડો અથવા ફાઇલ અપલોડ કરો.' : 'Please capture or upload at least one document.');
    return;
  }

  const submitBtn = document.getElementById('btnSubmitForm');
  submitBtn.disabled = true;
  submitBtn.innerHTML = `<span class="animate-spin inline-block mr-2">🔄</span> ${t('submitting')}`;

  try {
    const res = await fetch('/backend/api/submit.php', {
      method: 'POST',
      body: formData
    });

    const result = await res.json();

    if (result.success) {
      if (selectedService) {
        sessionStorage.removeItem('kiosk_active_order_ref_' + selectedService.id);
      }
      kioskPaymentState.orderRef = null;

      renderAcknowledgement(result.acknowledgement);
      goToStep(4);

      speakInstruction(
        `તમારી અરજી સફળતાપૂર્વક નોંધાઈ ગઈ છે. તમારો યુ.આર.એન. નંબર ${result.acknowledgement.urn} છે. કૃપા કરીને સ્લિપ સાચવી રાખો.`,
        `Application submitted successfully. Your URN is ${result.acknowledgement.urn}. Please keep your slip safe.`
      );
    } else {
      alert(result.error || 'Submission failed');
    }
  } catch (err) {
    console.error('Submission error:', err);
    alert(currentLang === 'gu' ? 'સર્વર જોડાણમાં ક્ષતિ આવી. કૃપા કરીને ફરી પ્રયાસ કરો.' : 'Server connection failed. Please retry.');
  } finally {
    submitBtn.disabled = false;
    submitBtn.innerHTML = t('btnSubmitApplication');
  }
}

function renderAcknowledgement(ack) {
  document.getElementById('ackUrn').textContent = ack.urn;
  document.getElementById('ackToken').textContent = ack.token_no;
  document.getElementById('ackCitizenName').textContent = currentLang === 'gu' ? ack.citizen_name_gu : ack.citizen_name_en;
  document.getElementById('ackService').textContent = currentLang === 'gu' ? ack.service_name_gu : ack.service_name_en;
  document.getElementById('ackMobile').textContent = ack.mobile;
  document.getElementById('ackAadhaar').textContent = ack.masked_aadhaar;
  document.getElementById('ackOffice').textContent = ack.taluka_office;
  document.getElementById('ackDate').textContent = ack.submitted_at;
  
  const displayFee = ack.total_fee_inr !== undefined ? ack.total_fee_inr : ack.fee_inr;
  document.getElementById('ackFee').textContent = displayFee > 0 ? `₹ ${displayFee}` : (currentLang === 'gu' ? 'નિ:શુલ્ક' : 'Free');
  document.getElementById('ackEstDate').textContent = ack.estimated_completion_date;

  const rcpEl = document.getElementById('ackReceiptNo');
  if (rcpEl) {
    rcpEl.textContent = ack.payment_receipt_no || (kioskPaymentState.receiptNo || 'N/A');
  }

  const payStatusEl = document.getElementById('ackPayStatus');
  if (payStatusEl) {
    const status = ack.payment_status || (kioskPaymentState.isPaid ? 'paid' : 'pending');
    payStatusEl.textContent = (status === 'paid' || status === 'free_waived') ? (currentLang === 'gu' ? 'ચુકવાયેલ (Paid ✓)' : 'Paid ✓') : status;
  }

  // Render QR Code Canvas
  renderQrCode(ack.qr_payload);
  renderBarcode(ack.urn);

  // Store ack for reprint
  sessionStorage.setItem('last_ack', JSON.stringify(ack));
}

function renderQrCode(text) {
  const canvas = document.getElementById('ackQrCanvas');
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  canvas.width = 160;
  canvas.height = 160;

  // Simple High-contrast QR-pattern placeholder representation
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, 160, 160);
  ctx.fillStyle = '#0f172a';

  // Corner markers
  drawQrFinder(ctx, 10, 10, 36);
  drawQrFinder(ctx, 114, 10, 36);
  drawQrFinder(ctx, 10, 114, 36);

  // Pseudo Data Blocks
  for (let x = 12; x < 148; x += 8) {
    for (let y = 12; y < 148; y += 8) {
      if ((x < 55 && y < 55) || (x > 105 && y < 55) || (x < 55 && y > 105)) continue;
      const seed = Math.sin(x * 12 + y * 7 + text.length);
      if (seed > 0.05) {
        ctx.fillRect(x, y, 6, 6);
      }
    }
  }
}

function drawQrFinder(ctx, x, y, size) {
  ctx.fillStyle = '#000000';
  ctx.fillRect(x, y, size, size);
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(x + 5, y + 5, size - 10, size - 10);
  ctx.fillStyle = '#000000';
  ctx.fillRect(x + 10, y + 10, size - 20, size - 20);
}

function renderBarcode(code) {
  const canvas = document.getElementById('ackBarcodeCanvas');
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  canvas.width = 280;
  canvas.height = 50;

  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, 280, 50);
  ctx.fillStyle = '#000000';

  let currentX = 20;
  for (let i = 0; i < code.length; i++) {
    const val = code.charCodeAt(i) % 5 + 1;
    ctx.fillRect(currentX, 5, val, 35);
    currentX += val + (i % 2 === 0 ? 2 : 4);
  }
}

function printSlip() {
  window.print();
}

function printA4() {
  const ack = sessionStorage.getItem('last_ack');
  if (ack) {
    const data = JSON.parse(ack);
    window.open(`receipt.html?urn=${encodeURIComponent(data.urn)}&mode=a4`, '_blank');
  } else {
    window.print();
  }
}

function resetKiosk() {
  if (selectedService) {
    sessionStorage.removeItem('kiosk_active_order_ref_' + selectedService.id);
  }
  selectedService = null;
  capturedDocumentDataUrl = null;
  resetMobileVerificationUI();
  resetKioskDocumentsState();
  
  if (kioskPaymentState.timerInterval) {
    clearInterval(kioskPaymentState.timerInterval);
  }
  kioskPaymentState = {
    feeData: null,
    orderId: null,
    orderRef: null,
    receiptNo: null,
    isPaid: false,
    selectedMethod: 'upi_qr',
    docScan: true,
    physicalPrint: false,
    timerInterval: null
  };

  const orderInput = document.getElementById('paymentOrderIdInput');
  if (orderInput) orderInput.value = '';
  const orderRefInput = document.getElementById('paymentOrderRefInput');
  if (orderRefInput) orderRefInput.value = '';
  const rcpInput = document.getElementById('paymentReceiptNoInput');
  if (rcpInput) rcpInput.value = '';

  const summaryOrderId = document.getElementById('paySummaryOrderId');
  if (summaryOrderId) summaryOrderId.textContent = '-- નવો ઓર્ડર --';
  const summaryApp = document.getElementById('paySummaryApplicant');
  if (summaryApp) summaryApp.textContent = '-';

  document.getElementById('kioskCitizenForm').reset();
  goToStep(1);
}

function goToStep(step) {
  activeKioskStep = step;
  for (let i = 1; i <= 4; i++) {
    const el = document.getElementById(`stepSection${i}`);
    if (el) {
      if (i === step) el.classList.remove('hidden');
      else el.classList.add('hidden');
    }
    const indicator = document.getElementById(`stepIndicator${i}`);
    if (indicator) {
      if (i === step) {
        indicator.classList.remove('bg-slate-200', 'text-slate-600');
        indicator.classList.add('bg-blue-800', 'text-white', 'shadow-md');
      } else if (i < step) {
        indicator.classList.remove('bg-blue-800');
        indicator.classList.add('bg-emerald-600', 'text-white');
      } else {
        indicator.classList.remove('bg-blue-800', 'bg-emerald-600', 'text-white');
        indicator.classList.add('bg-slate-200', 'text-slate-600');
      }
    }
  }
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function setupEventListeners() {
  const chk = document.getElementById('confirmDocsCheckbox');
  if (chk) chk.addEventListener('change', onDocCheckboxChange);

  const form = document.getElementById('kioskCitizenForm');
  if (form) form.addEventListener('submit', submitKioskForm);

  // File upload preview
  const fileInput = document.getElementById('docFileInput');
  if (fileInput) {
    fileInput.addEventListener('change', (e) => {
      const file = e.target.files[0];
      if (file) {
        const preview = document.getElementById('fileUploadPreview');
        preview.textContent = `✔ પસંદ કરેલ ફાઇલ: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
        preview.classList.remove('hidden');
      }
    });
  }

  // Mobile number input formatting and verification handlers
  const mobInput = document.getElementById('kioskMobileInput');
  if (mobInput) {
    mobInput.addEventListener('input', (e) => {
      e.target.value = e.target.value.replace(/\D/g, '').slice(0, 10);
      clearMobileValidationError();
    });
    mobInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        const aadhaarInput = document.querySelector('input[name="aadhaar"]');
        if (aadhaarInput) aadhaarInput.focus();
      }
    });
  }

  // Setup Document Management Drag & Drop, File Picker & Pan/Zoom
  setupKioskDocumentsEventListeners();
}

function onLanguageChanged(lang) {
  if (allServices.length > 0) {
    renderServices(allServices);
  }
  if (selectedService && activeKioskStep === 2) {
    renderChecklistStep();
  }
  if (selectedService && activeKioskStep === 3) {
    recalculateKioskFee();
  }
}

// ============================================================================
// OFFICIAL GOVERNMENT PAYMENT RECEIPT MODAL
// ============================================================================

async function openPaymentReceiptModal() {
  const modal = document.getElementById('paymentReceiptModal');
  if (!modal) return;

  const ackData = sessionStorage.getItem('last_ack');
  const ack = ackData ? JSON.parse(ackData) : null;
  const rcpNo = kioskPaymentState.receiptNo || (ack ? ack.payment_receipt_no : null);
  const urn = ack ? ack.urn : null;

  try {
    let url = '/backend/api/payment.php?action=receipt';
    if (rcpNo) {
      url += `&receipt_no=${encodeURIComponent(rcpNo)}`;
    } else if (urn) {
      url += `&urn=${encodeURIComponent(urn)}`;
    }

    const res = await fetch(url);
    const data = await res.json();

    if (data.success && data.receipt) {
      const r = data.receipt;
      document.getElementById('rcpModalReceiptNo').textContent = r.receipt_no || (rcpNo || 'RCP-2026-000000');
      document.getElementById('rcpModalDate').textContent = r.payment_date || (r.created_at || (ack ? ack.submitted_at : '-'));
      document.getElementById('rcpModalCitizenName').textContent = currentLang === 'gu' ? (r.citizen_name_gu || r.citizen_name) : r.citizen_name;
      document.getElementById('rcpModalServiceName').textContent = currentLang === 'gu' ? (r.service_title_gu || r.service_title) : r.service_title;
      document.getElementById('rcpModalUrn').textContent = r.urn || (ack ? ack.urn : '-');
      document.getElementById('rcpModalTokenNo').textContent = ack ? ack.token_no : 'T-001';
      document.getElementById('rcpModalPaymentId').textContent = r.payment_id || (r.order_id || 'N/A');
      
      const statusText = (r.status === 'paid' || r.status === 'free_waived') ? (currentLang === 'gu' ? 'ચુકવાયેલ (Paid ✓)' : 'Paid ✓') : r.status;
      document.getElementById('rcpModalStatus').textContent = statusText;

      const tbody = document.getElementById('rcpModalLineItemsTbody');
      tbody.innerHTML = '';

      if (r.breakdown && Array.isArray(r.breakdown.items)) {
        r.breakdown.items.forEach(item => {
          const tr = document.createElement('tr');
          const title = currentLang === 'gu' ? item.item_gu : (currentLang === 'hi' ? (item.item_hi || item.item_en) : item.item_en);
          tr.innerHTML = `
            <td class="py-2.5 px-3 font-medium text-slate-800">${title}</td>
            <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">₹ ${item.amount_inr.toFixed(2)}</td>
          `;
          tbody.appendChild(tr);
        });
      } else {
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td class="py-2.5 px-3 font-medium text-slate-800">સરકારી સેવા શુલ્ક</td>
          <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">₹ ${(r.amount_inr || 0).toFixed(2)}</td>
        `;
        tbody.appendChild(tr);
      }

      document.getElementById('rcpModalTotalDisplay').textContent = `₹ ${(r.amount_inr || (r.amount_paise / 100)).toFixed(2)}`;
    }
  } catch (err) {
    console.error('Failed to load official receipt:', err);
  }

  modal.classList.remove('hidden');
}

function closePaymentReceiptModal() {
  const modal = document.getElementById('paymentReceiptModal');
  if (modal) modal.classList.add('hidden');
}

// ============================================================================
// MULTIPLE DOCUMENTS MANAGEMENT, SCANNING, PREVIEW & VALIDATION SYSTEM
// ============================================================================

const STANDARD_DOC_CATEGORIES = [
  { code: 'identity_proof', name_gu: 'ઓળખનો પુરાવો (આધાર / ચૂંટણીકાર્ડ / પાન)', name_en: 'Identity Proof (Aadhaar / Voter ID / PAN)', name_hi: 'पहचान प्रमाण (आधार / वोटर आईडी)' },
  { code: 'address_proof', name_gu: 'સરનામાનો પુરાવો (લાઇટ બિલ / વેરા બિલ)', name_en: 'Address Proof (Electricity / Tax Bill)', name_hi: 'पता प्रमाण (बिजली / टैक्स बिल)' },
  { code: 'income_cert', name_gu: 'આવકનો દાખલો / પ્રમાણપત્ર', name_en: 'Income Certificate', name_hi: 'आय प्रमाण पत्र' },
  { code: 'caste_cert', name_gu: 'જાતિ પ્રમાણપત્ર (Caste Certificate)', name_en: 'Caste Certificate', name_hi: 'जाति प्रमाण पत्र' },
  { code: 'birth_cert', name_gu: 'જન્મ પ્રમાણપત્ર (Birth Certificate)', name_en: 'Birth Certificate', name_hi: 'जन्म प्रमाण पत्र' },
  { code: 'school_lc', name_gu: 'શાળા છોડ્યાનું પ્રમાણપત્ર (LC)', name_en: 'School Leaving Certificate (LC)', name_hi: 'स्कूल छोड़ने का प्रमाण पत्र (LC)' },
  { code: 'photo', name_gu: 'પાસપોર્ટ સાઇઝ રંગીન ફોટોગ્રાફ', name_en: 'Passport Size Photograph', name_hi: 'पासपोर्ट साइज फोटो' },
  { code: 'signature', name_gu: 'અરજદારની સહી / અંગૂઠાનું નિશાન', name_en: 'Applicant Signature / Thumb Impression', name_hi: 'आवेदक के हस्ताक्षर / अंगूठे का निशान' },
  { code: 'bank_passbook', name_gu: 'બેંક પાસબુક પ્રથમ પાનું / રદ ચેક', name_en: 'Bank Passbook Front Page / Cancelled Cheque', name_hi: 'बैंक पासबुक प्रथम पृष्ठ / चेक' },
  { code: 'other', name_gu: 'અન્ય આધાર પુરાવો (Other Document)', name_en: 'Other Supporting Document', name_hi: 'अन्य सहायक दस्तावेज' }
];

function getCategoryName(code, lang = currentLang) {
  const cat = STANDARD_DOC_CATEGORIES.find(c => c.code === code);
  if (!cat) return code;
  if (lang === 'gu') return cat.name_gu;
  if (lang === 'hi') return cat.name_hi || cat.name_en;
  return cat.name_en;
}

function resolveCategoryCodeFromItem(docItem) {
  if (docItem && docItem.category) return docItem.category;
  const str = ((docItem && docItem.name_en ? docItem.name_en : '') + ' ' + (docItem && docItem.name_gu ? docItem.name_gu : '')).toLowerCase();
  if (str.includes('aadhaar') || str.includes('identity') || str.includes('ઓળખ')) return 'identity_proof';
  if (str.includes('address') || str.includes('light bill') || str.includes('સરનામ')) return 'address_proof';
  if (str.includes('income') || str.includes('આવક')) return 'income_cert';
  if (str.includes('caste') || str.includes('જાતિ')) return 'caste_cert';
  if (str.includes('birth') || str.includes('જન્મ')) return 'birth_cert';
  if (str.includes('leaving') || str.includes('school') || str.includes('શાળા')) return 'school_lc';
  if (str.includes('photo') || str.includes('ફોટો')) return 'photo';
  if (str.includes('signature') || str.includes('સહી')) return 'signature';
  if (str.includes('bank') || str.includes('બેંક')) return 'bank_passbook';
  return 'other';
}

function getBillableScannedPageCount() {
  if (!kioskDocumentsState || !kioskDocumentsState.documents) return 0;
  return kioskDocumentsState.documents.reduce((sum, d) => {
    const isScanned = parseInt(d.is_scanned, 10) === 1;
    if (isScanned) {
      const p = parseInt(d.page_count, 10);
      return sum + (p > 0 ? p : 1);
    }
    return sum;
  }, 0);
}

function resetKioskDocumentsState() {
  if (kioskDocumentsState.scannerStream) {
    kioskDocumentsState.scannerStream.getTracks().forEach(t => t.stop());
    kioskDocumentsState.scannerStream = null;
  }
  kioskDocumentsState.draftSessionId = null;
  kioskDocumentsState.documents = [];
  kioskDocumentsState.activeFilter = 'all';
  kioskDocumentsState.scannedPages = [];
  kioskDocumentsState.replacingDocId = null;
  sessionStorage.removeItem('kiosk_draft_session_id');

  const draftInput = document.getElementById('kioskDraftSessionIdInput');
  if (draftInput) draftInput.value = '';
  renderDocumentCards();
}

function initKioskDocumentsSystem() {
  let sessionId = sessionStorage.getItem('kiosk_draft_session_id');
  if (!sessionId) {
    sessionId = 'ssk_draft_' + Date.now().toString(36) + '_' + Math.random().toString(36).substring(2, 9);
    sessionStorage.setItem('kiosk_draft_session_id', sessionId);
  }
  kioskDocumentsState.draftSessionId = sessionId;

  const draftInput = document.getElementById('kioskDraftSessionIdInput');
  if (draftInput) draftInput.value = sessionId;

  populateDocumentCategorySelector();
  loadDraftDocuments();
}

function populateDocumentCategorySelector() {
  const select = document.getElementById('docCategorySelect');
  if (!select) return;
  const currentVal = select.value;
  select.innerHTML = '';

  const checklist = (selectedService && selectedService.required_docs) ? selectedService.required_docs : [];

  if (checklist.length > 0) {
    const reqGroup = document.createElement('optgroup');
    reqGroup.label = currentLang === 'gu' ? '★ સેવા ચેકલિસ્ટ દસ્તાવેજો (Service Checklist)' : '★ Service Checklist Documents';
    checklist.forEach(doc => {
      const code = resolveCategoryCodeFromItem(doc);
      const opt = document.createElement('option');
      opt.value = code;
      const docName = currentLang === 'gu' ? doc.name_gu : (currentLang === 'hi' ? (doc.name_hi || doc.name_en) : doc.name_en);
      opt.textContent = `${docName} ${doc.mandatory ? (currentLang === 'gu' ? '(ફરજિયાત)' : '(Mandatory)') : ''}`;
      reqGroup.appendChild(opt);
    });
    select.appendChild(reqGroup);
  }

  const otherGroup = document.createElement('optgroup');
  otherGroup.label = currentLang === 'gu' ? 'સામાન્ય / સહાયક દસ્તાવેજો (Other Categories)' : 'Standard / Supporting Categories';
  STANDARD_DOC_CATEGORIES.forEach(cat => {
    const alreadyInChecklist = checklist.some(c => resolveCategoryCodeFromItem(c) === cat.code);
    if (!alreadyInChecklist) {
      const opt = document.createElement('option');
      opt.value = cat.code;
      opt.textContent = getCategoryName(cat.code, currentLang);
      otherGroup.appendChild(opt);
    }
  });
  select.appendChild(otherGroup);

  if (currentVal && Array.from(select.options).some(o => o.value === currentVal)) {
    select.value = currentVal;
  }
}

async function loadDraftDocuments() {
  if (!kioskDocumentsState.draftSessionId) return;

  try {
    const res = await fetch(`/backend/api/documents.php?action=list&draft_session_id=${encodeURIComponent(kioskDocumentsState.draftSessionId)}`);
    const data = await res.json();
    if (data.success) {
      kioskDocumentsState.documents = data.documents || [];
      updateDocCounterAndProgress();
      renderDocumentCards();
      recalculateKioskFee();
    }
  } catch (err) {
    console.error('Failed to load draft documents:', err);
  }
}

function updateDocCounterAndProgress() {
  const checklist = (selectedService && selectedService.required_docs) ? selectedService.required_docs : [];
  const mandatoryDocs = checklist.filter(d => d.mandatory !== false);
  const totalMandatory = mandatoryDocs.length;
  const uploadedDocs = kioskDocumentsState.documents || [];

  const validUploadedDocs = uploadedDocs.filter(d => d.validation_status !== 'rejected');
  const uploadedCategories = new Set(validUploadedDocs.map(d => d.category));

  const missingMandatory = mandatoryDocs.filter(doc => {
    const catCode = resolveCategoryCodeFromItem(doc);
    return !uploadedCategories.has(catCode);
  });

  const uploadedMandatoryCount = totalMandatory - missingMandatory.length;

  // 1. Counter Badge
  const counterBadge = document.getElementById('docUploadCounterBadge');
  if (counterBadge) {
    if (totalMandatory > 0) {
      const text = currentLang === 'gu' 
        ? `${totalMandatory} માંથી ${uploadedMandatoryCount} ફરજિયાત દસ્તાવેજ અપલોડ થયા`
        : (currentLang === 'hi' 
            ? `${totalMandatory} में से ${uploadedMandatoryCount} अनिवार्य दस्तावेज अपलोड किए गए`
            : `${uploadedMandatoryCount} of ${totalMandatory} required documents uploaded`);
      counterBadge.textContent = text;
      counterBadge.className = uploadedMandatoryCount >= totalMandatory
        ? 'px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-900 border border-emerald-300 shadow-sm'
        : 'px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300 shadow-sm';
    } else {
      counterBadge.textContent = `${uploadedDocs.length} ${currentLang === 'gu' ? 'દસ્તાવેજો' : 'documents'}`;
    }
  }

  // 2. Progress Bar
  const progressBar = document.getElementById('docUploadProgressBar');
  const progressText = document.getElementById('docUploadProgressText');
  const pct = totalMandatory > 0 ? Math.min(100, Math.round((uploadedMandatoryCount / totalMandatory) * 100)) : (uploadedDocs.length > 0 ? 100 : 0);
  if (progressBar) progressBar.style.width = pct + '%';
  if (progressText) progressText.textContent = `${pct}% ${currentLang === 'gu' ? 'પૂર્ણ' : 'Complete'}`;

  // 3. Missing Mandatory Alert Notice
  const missingNotice = document.getElementById('missingMandatoryDocsNotice');
  const missingList = document.getElementById('missingMandatoryDocsList');
  if (missingNotice && missingList) {
    if (missingMandatory.length > 0) {
      missingList.innerHTML = '';
      missingMandatory.forEach(item => {
        const li = document.createElement('li');
        const docName = currentLang === 'gu' ? item.name_gu : (currentLang === 'hi' ? (item.name_hi || item.name_en) : item.name_en);
        const catCode = resolveCategoryCodeFromItem(item);
        li.className = 'flex items-center justify-between text-xs py-1.5 border-b border-amber-200/60 last:border-0';
        li.innerHTML = `
          <span class="font-bold text-amber-900 flex items-center gap-1.5">
            <span class="text-red-500 font-black">●</span> ${docName}
          </span>
          <button type="button" onclick="selectCategoryAndBrowse('${catCode}')" class="px-2.5 py-1 bg-amber-200 hover:bg-amber-300 text-amber-900 rounded-lg font-bold text-xs transition-colors">
            ${currentLang === 'gu' ? 'અપલોડ કરો ⇡' : 'Upload ⇡'}
          </button>
        `;
        missingList.appendChild(li);
      });
      missingNotice.classList.remove('hidden');
    } else {
      missingNotice.classList.add('hidden');
    }
  }

  // 4. Update Filter Pills Counts
  const countAll = document.getElementById('filterCountAll');
  if (countAll) countAll.textContent = uploadedDocs.length;

  const countReq = document.getElementById('filterCountRequired');
  if (countReq) {
    const reqCodes = new Set(mandatoryDocs.map(d => resolveCategoryCodeFromItem(d)));
    countReq.textContent = uploadedDocs.filter(d => reqCodes.has(d.category)).length;
  }

  const countUp = document.getElementById('filterCountUploaded');
  if (countUp) countUp.textContent = validUploadedDocs.length;

  const countMiss = document.getElementById('filterCountMissing');
  if (countMiss) countMiss.textContent = missingMandatory.length;

  const countRev = document.getElementById('filterCountReview');
  if (countRev) countRev.textContent = uploadedDocs.filter(d => d.validation_status === 'under_review' || d.review_status === 'under_review').length;

  const countVer = document.getElementById('filterCountVerified');
  if (countVer) countVer.textContent = uploadedDocs.filter(d => d.validation_status === 'verified').length;
}

function selectCategoryAndBrowse(categoryCode) {
  const select = document.getElementById('docCategorySelect');
  if (select) select.value = categoryCode;
  const fileInput = document.getElementById('multiDocFileInput');
  if (fileInput) fileInput.click();
}

function validateKioskDocumentsReadiness(showAlert = true) {
  if (!selectedService) return true;
  const checklist = selectedService.required_docs || [];
  const mandatoryDocs = checklist.filter(d => d.mandatory !== false);
  const uploadedDocs = kioskDocumentsState.documents || [];

  if (mandatoryDocs.length > 0) {
    const validUploadedDocs = uploadedDocs.filter(d => d.validation_status !== 'rejected');
    const uploadedCats = new Set(validUploadedDocs.map(d => d.category));
    const missing = mandatoryDocs.filter(d => !uploadedCats.has(resolveCategoryCodeFromItem(d)));

    if (missing.length > 0) {
      if (showAlert) {
        const names = missing.map(d => currentLang === 'gu' ? d.name_gu : (currentLang === 'hi' ? (d.name_hi || d.name_en) : d.name_en)).join(', ');
        const msg = currentLang === 'gu'
          ? `કૃપા કરીને નીચેના ફરજિયાત દસ્તાવેજો અપલોડ કરો:\n\n• ${names}`
          : (currentLang === 'hi'
              ? `कृपया निम्नलिखित अनिवार्य दस्तावेज अपलोड करें:\n\n• ${names}`
              : `Please upload the following required documents:\n\n• ${names}`);
        alert(msg);
        const section = document.getElementById('kioskDocumentsManagementSection');
        if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      return false;
    }
  } else {
    if (uploadedDocs.length === 0 && !capturedDocumentDataUrl) {
      const fileInput = document.getElementById('docFileInput');
      if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
        if (showAlert) {
          alert(currentLang === 'gu' ? 'મહેરબાની કરીને ઓછામાં ઓછો એક દસ્તાવેજ અપલોડ અથવા સ્કેન કરો.' : 'Please upload or scan at least one document.');
          const section = document.getElementById('kioskDocumentsManagementSection');
          if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        return false;
      }
    }
  }

  const rejectedDocs = uploadedDocs.filter(d => d.validation_status === 'rejected');
  if (rejectedDocs.length > 0) {
    if (showAlert) {
      alert(currentLang === 'gu' 
        ? 'એક અથવા વધુ દસ્તાવેજો અમાન્ય (Rejected) છે. કૃપા કરીને તે દસ્તાવેજ બદલો (Replace) અથવા ફરી સ્કેન કરો.' 
        : 'One or more documents are rejected. Please replace or rescan the invalid document.');
      const section = document.getElementById('kioskDocumentsManagementSection');
      if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    return false;
  }

  return true;
}

// Drag & Drop Handlers
function handleDocDragOver(e) {
  e.preventDefault();
  e.stopPropagation();
  const zone = document.getElementById('dragDropUploadZone');
  if (zone) zone.classList.add('border-blue-600', 'bg-blue-100/60');
}

function handleDocDragLeave(e) {
  e.preventDefault();
  e.stopPropagation();
  const zone = document.getElementById('dragDropUploadZone');
  if (zone) zone.classList.remove('border-blue-600', 'bg-blue-100/60');
}

function handleDocDrop(e) {
  e.preventDefault();
  e.stopPropagation();
  const zone = document.getElementById('dragDropUploadZone');
  if (zone) zone.classList.remove('border-blue-600', 'bg-blue-100/60');
  if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
    handleMultipleFilesSelected(e.dataTransfer.files);
  }
}

// Multiple Files Selection & Upload
async function handleMultipleFilesSelected(files) {
  if (!files || files.length === 0) return;
  if (!kioskDocumentsState.draftSessionId) initKioskDocumentsSystem();

  const categorySelect = document.getElementById('docCategorySelect');
  const selectedCat = categorySelect ? categorySelect.value : 'identity_proof';

  const progressBox = document.getElementById('docUploadProgressBox');
  const progressBar = document.getElementById('docUploadProgressInnerBar');
  const progressPercent = document.getElementById('docUploadProgressPercent');
  const progressStatus = document.getElementById('docUploadProgressStatus');

  if (progressBox) progressBox.classList.remove('hidden');

  let uploadedCount = 0;
  const total = files.length;

  for (let i = 0; i < total; i++) {
    const file = files[i];
    const ext = file.name.split('.').pop().toLowerCase();

    if (!kioskDocumentsState.allowedExtensions.includes(ext)) {
      alert(currentLang === 'gu' 
        ? `ફાઇલ "${file.name}" અમાન્ય છે. માત્ર PDF, JPG, JPEG, PNG સ્વીકાર્ય છે.`
        : `File "${file.name}" is invalid. Only PDF, JPG, JPEG, PNG are supported.`);
      continue;
    }

    if (file.size > kioskDocumentsState.maxFileSize) {
      alert(currentLang === 'gu'
        ? `ફાઇલ "${file.name}" બહુ મોટી છે. મહત્તમ કદ 10MB છે.`
        : `File "${file.name}" exceeds the maximum size limit of 10MB.`);
      continue;
    }

    if (progressStatus) {
      progressStatus.textContent = `${currentLang === 'gu' ? 'અપલોડ થઈ રહ્યું છે' : 'Uploading'} (${i + 1}/${total}): ${file.name}...`;
    }

    const pct = Math.round(((i) / total) * 100);
    if (progressBar) progressBar.style.width = pct + '%';
    if (progressPercent) progressPercent.textContent = pct + '%';

    try {
      const formData = new FormData();
      formData.append('draft_session_id', kioskDocumentsState.draftSessionId);
      formData.append('category', selectedCat);
      if (selectedService) formData.append('service_id', selectedService.id);
      formData.append('document', file);

      const res = await fetch('/backend/api/documents.php?action=upload', {
        method: 'POST',
        body: formData
      });
      const result = await res.json();

      if (result.success) {
        uploadedCount++;
      } else {
        alert(result.error || `Upload failed for ${file.name}`);
      }
    } catch (err) {
      console.error(`Error uploading ${file.name}:`, err);
      alert(currentLang === 'gu' ? `સર્વર જોડાણમાં ભૂલ આવી: ${file.name}` : `Network error uploading ${file.name}`);
    }
  }

  if (progressBar) progressBar.style.width = '100%';
  if (progressPercent) progressPercent.textContent = '100%';
  setTimeout(() => {
    if (progressBox) progressBox.classList.add('hidden');
    if (progressBar) progressBar.style.width = '0%';
    if (progressPercent) progressPercent.textContent = '0%';
  }, 600);

  const multiInput = document.getElementById('multiDocFileInput');
  if (multiInput) multiInput.value = '';

  await loadDraftDocuments();
}

function triggerReplaceDoc(docId) {
  kioskDocumentsState.replacingDocId = docId;
  let replaceInput = document.getElementById('singleDocReplaceInput');
  if (!replaceInput) {
    replaceInput = document.createElement('input');
    replaceInput.type = 'file';
    replaceInput.id = 'singleDocReplaceInput';
    replaceInput.accept = '.pdf,.jpg,.jpeg,.png';
    replaceInput.className = 'hidden';
    replaceInput.onchange = (e) => handleReplaceFileSelected(e.target.files);
    document.body.appendChild(replaceInput);
  }
  replaceInput.click();
}

async function handleReplaceFileSelected(files) {
  if (!files || files.length === 0 || !kioskDocumentsState.replacingDocId) return;
  const file = files[0];
  const docId = kioskDocumentsState.replacingDocId;
  kioskDocumentsState.replacingDocId = null;

  const ext = file.name.split('.').pop().toLowerCase();
  if (!kioskDocumentsState.allowedExtensions.includes(ext) || file.size > kioskDocumentsState.maxFileSize) {
    alert(currentLang === 'gu' ? 'અમાન્ય ફાઇલ પ્રકાર અથવા કદ 10MB કરતા વધારે છે.' : 'Invalid file type or size exceeds 10MB.');
    return;
  }

  try {
    const formData = new FormData();
    formData.append('id', docId);
    formData.append('draft_session_id', kioskDocumentsState.draftSessionId);
    formData.append('document', file);

    const res = await fetch('/backend/api/documents.php?action=replace', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      await loadDraftDocuments();
    } else {
      alert(result.error || 'Failed to replace document');
    }
  } catch (err) {
    console.error('Failed to replace document:', err);
    alert(currentLang === 'gu' ? 'દસ્તાવેજ બદલવામાં ક્ષતિ આવી.' : 'Error replacing document.');
  }
}

async function deleteDocument(docId) {
  const confirmMsg = currentLang === 'gu'
    ? 'શું તમે ખરેખર આ દસ્તાવેજ કાઢી નાખવા માંગો છો?'
    : (currentLang === 'hi' ? 'क्या आप वाकई इस दस्तावेज़ को हटाना चाहते हैं?' : 'Are you sure you want to delete this document?');
  if (!confirm(confirmMsg)) return;

  try {
    const res = await fetch('/backend/api/documents.php?action=delete', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id: docId,
        draft_session_id: kioskDocumentsState.draftSessionId
      })
    });
    const result = await res.json();
    if (result.success) {
      await loadDraftDocuments();
    } else {
      alert(result.error || 'Failed to delete document');
    }
  } catch (err) {
    console.error('Failed to delete document:', err);
  }
}

function filterDocumentCards(filterName) {
  kioskDocumentsState.activeFilter = filterName;
  document.querySelectorAll('.doc-filter-btn').forEach(btn => {
    if (btn.getAttribute('data-filter') === filterName) {
      btn.className = 'doc-filter-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-800 text-white shadow-sm border border-slate-300';
    } else {
      btn.className = 'doc-filter-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-700 hover:bg-slate-100 border border-slate-300';
    }
  });
  renderDocumentCards();
}

function renderDocumentCards() {
  const grid = document.getElementById('documentsCardsGrid');
  if (!grid) return;
  grid.innerHTML = '';

  const docs = kioskDocumentsState.documents || [];
  const filter = kioskDocumentsState.activeFilter;

  const checklist = (selectedService && selectedService.required_docs) ? selectedService.required_docs : [];
  const mandatoryDocs = checklist.filter(d => d.mandatory !== false);
  const reqCodes = new Set(mandatoryDocs.map(d => resolveCategoryCodeFromItem(d)));

  // Filter docs
  let filteredDocs = docs;
  if (filter === 'required') {
    filteredDocs = docs.filter(d => reqCodes.has(d.category));
  } else if (filter === 'uploaded') {
    filteredDocs = docs.filter(d => d.validation_status !== 'rejected');
  } else if (filter === 'under_review') {
    filteredDocs = docs.filter(d => d.validation_status === 'under_review' || d.review_status === 'under_review');
  } else if (filter === 'verified') {
    filteredDocs = docs.filter(d => d.validation_status === 'verified');
  } else if (filter === 'missing') {
    filteredDocs = []; // Only missing placeholders will show
  }

  // If filter is 'missing', or 'all'/'required' when docs are missing, render missing reminder cards
  if (filter === 'missing' || filter === 'all' || filter === 'required') {
    const validUploadedCats = new Set(docs.filter(d => d.validation_status !== 'rejected').map(d => d.category));
    const missingDocs = mandatoryDocs.filter(d => !validUploadedCats.has(resolveCategoryCodeFromItem(d)));

    missingDocs.forEach(item => {
      const catCode = resolveCategoryCodeFromItem(item);
      const docName = currentLang === 'gu' ? item.name_gu : (currentLang === 'hi' ? (item.name_hi || item.name_en) : item.name_en);
      const card = document.createElement('div');
      card.className = 'p-4 rounded-2xl border-2 border-dashed border-amber-300 bg-amber-50/60 flex flex-col justify-between shadow-sm hover:shadow transition-all';
      card.innerHTML = `
        <div>
          <div class="flex items-start justify-between gap-2 mb-2">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300">
              <span class="text-red-500 font-black">!</span> ${currentLang === 'gu' ? 'ખૂટતો ફરજિયાત દસ્તાવેજ' : 'Missing Required Document'}
            </span>
            <span class="text-xs font-mono font-bold text-red-600 bg-red-100 px-2 py-0.5 rounded">
              ${currentLang === 'gu' ? 'બાકી' : 'Pending'}
            </span>
          </div>
          <h4 class="font-bold text-slate-900 text-base mb-1">${docName}</h4>
          <p class="text-xs text-slate-600 mb-3">${currentLang === 'gu' ? 'આ સેવા માટે આ અસલ પ્રમાણપત્ર અથવા પુરાવો જોડવો ફરજિયાત છે.' : 'This original proof is mandatory for this service.'}</p>
        </div>
        <div class="flex items-center gap-2 pt-3 border-t border-amber-200/60 mt-auto">
          <button type="button" onclick="selectCategoryAndBrowse('${catCode}')" class="flex-1 px-3 py-2 bg-amber-700 hover:bg-amber-600 text-white rounded-xl text-xs font-bold transition-colors flex items-center justify-center gap-1.5 shadow-sm">
            <span>📂</span>
            <span>${currentLang === 'gu' ? 'ફાઇલ પસંદ કરો' : 'Browse File'}</span>
          </button>
          <button type="button" onclick="openMultiPageScannerModalForCategory('${catCode}')" class="flex-1 px-3 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-bold transition-colors flex items-center justify-center gap-1.5 shadow-sm">
            <span>📷</span>
            <span>${currentLang === 'gu' ? 'સ્કેન કરો' : 'Scan'}</span>
          </button>
        </div>
      `;
      grid.appendChild(card);
    });
  }

  // Render actual uploaded document cards
  filteredDocs.forEach(doc => {
    const card = document.createElement('div');
    card.className = 'p-4 rounded-2xl border-2 border-slate-200 bg-white flex flex-col justify-between shadow-sm hover:border-blue-400 hover:shadow-md transition-all';

    const isPdf = (doc.mime_type === 'application/pdf') || (doc.file_name && doc.file_name.toLowerCase().endsWith('.pdf'));
    const isScanned = parseInt(doc.is_scanned, 10) === 1;
    const catName = currentLang === 'gu' ? (doc.category_name_gu || getCategoryName(doc.category, 'gu')) : (doc.category_name_en || getCategoryName(doc.category, 'en'));
    const fileSizeKb = (doc.file_size / 1024).toFixed(1);
    const sizeStr = doc.file_size > 1048576 ? `${(doc.file_size / 1048576).toFixed(2)} MB` : `${fileSizeKb} KB`;

    // Status styling & localized badge
    let statusClass = 'bg-blue-100 text-blue-900 border-blue-200';
    let statusLabel = currentLang === 'gu' ? 'અપલોડ થયેલ' : 'Uploaded';
    if (doc.validation_status === 'verified') {
      statusClass = 'bg-emerald-100 text-emerald-900 border-emerald-300';
      statusLabel = currentLang === 'gu' ? 'ચકાસાયેલ (Verified ✓)' : 'Verified ✓';
    } else if (doc.validation_status === 'under_review' || doc.review_status === 'under_review') {
      statusClass = 'bg-amber-100 text-amber-900 border-amber-300';
      statusLabel = currentLang === 'gu' ? 'ચકાસણી હેઠળ (Review)' : 'Under Review';
    } else if (doc.validation_status === 'rejected') {
      statusClass = 'bg-red-100 text-red-900 border-red-300';
      statusLabel = currentLang === 'gu' ? 'અમાન્ય (Rejected ✕)' : 'Rejected ✕';
    }

    const iconStr = isPdf ? '📄 PDF' : (isScanned ? '📸 SCAN' : '🖼️ IMG');

    // OCR Heuristic Notice if present
    let ocrNoticeHtml = '';
    if (doc.ocr_suggested_category && doc.ocr_suggested_category !== doc.category) {
      ocrNoticeHtml = `
        <div class="mt-2 p-1.5 bg-blue-50/70 border border-blue-100 rounded text-[11px] text-blue-800 flex items-center gap-1">
          <span>🤖</span>
          <span>AI સૂચન: આ દસ્તાવેજ <strong>${getCategoryName(doc.ocr_suggested_category, currentLang)}</strong> જેવો જણાય છે.</span>
        </div>
      `;
    }

    card.innerHTML = `
      <div>
        <div class="flex items-start justify-between gap-2 mb-2">
          <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-xs font-bold ${statusClass} border">
            ${statusLabel}
          </span>
          <span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-slate-100 text-slate-700">
            ${iconStr}${doc.page_count > 1 ? ` (${doc.page_count}p)` : ''}
          </span>
        </div>
        <div class="flex items-center gap-2 mb-1">
          <span class="text-xs font-bold px-2 py-0.5 bg-blue-50 text-blue-800 rounded border border-blue-100">
            ${catName}
          </span>
          ${isScanned ? `<span class="text-[10px] font-bold px-1.5 py-0.5 bg-purple-100 text-purple-800 rounded">કિઓસ્ક સ્કેન</span>` : ''}
        </div>
        <h4 class="font-bold text-slate-900 text-sm truncate" title="${doc.original_name || doc.file_name}">
          ${doc.original_name || doc.file_name}
        </h4>
        <div class="text-xs text-slate-500 mt-1 flex items-center gap-3">
          <span>📏 ${sizeStr}</span>
          <span>🕒 ${doc.created_at ? doc.created_at.slice(0, 16) : '-'}</span>
        </div>
        ${ocrNoticeHtml}
      </div>

      <!-- Card Action Buttons -->
      <div class="flex items-center gap-1.5 pt-3 border-t border-slate-100 mt-3">
        <button type="button" onclick="openDocPreviewModal('${doc.id}')" class="flex-1 py-1.5 px-2 bg-blue-50 hover:bg-blue-100 text-blue-800 rounded-lg text-xs font-bold transition-colors flex items-center justify-center gap-1">
          <span>👁️</span>
          <span>${currentLang === 'gu' ? 'પ્રીવ્યૂ' : 'Preview'}</span>
        </button>
        <a href="${doc.download_url}" download class="py-1.5 px-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-bold transition-colors flex items-center justify-center" title="ડાઉનલોડ">
          <span>📥</span>
        </a>
        <button type="button" onclick="triggerReplaceDoc('${doc.id}')" class="py-1.5 px-2.5 bg-slate-100 hover:bg-amber-100 hover:text-amber-900 text-slate-700 rounded-lg text-xs font-bold transition-colors flex items-center justify-center" title="બદલો (Replace)">
          <span>🔄</span>
        </button>
        <button type="button" onclick="deleteDocument('${doc.id}')" class="py-1.5 px-2.5 bg-slate-100 hover:bg-red-100 hover:text-red-900 text-slate-700 rounded-lg text-xs font-bold transition-colors flex items-center justify-center" title="કાઢી નાખો">
          <span>🗑️</span>
        </button>
      </div>
    `;
    grid.appendChild(card);
  });

  // Empty placeholder if no cards rendered at all
  if (grid.children.length === 0) {
    grid.innerHTML = `
      <div class="col-span-full p-8 text-center bg-white rounded-2xl border-2 border-dashed border-slate-200 text-slate-500">
        <div class="text-3xl mb-2">📄</div>
        <div class="font-bold text-slate-700 text-sm">${currentLang === 'gu' ? 'પસંદ કરેલ ફિલ્ટરમાં કોઈ દસ્તાવેજ મળ્યો નથી' : 'No documents match this filter'}</div>
        <div class="text-xs text-slate-400 mt-1">${currentLang === 'gu' ? 'ઉપરના બટનથી ફાઇલો પસંદ કરો અથવા કિઓસ્ક કેમેરાથી સ્કેન કરો.' : 'Browse files or use camera scanner above.'}</div>
      </div>
    `;
  }
}

// ============================================================================
// MULTI-PAGE KIOSK CAMERA SCANNER SYSTEM
// ============================================================================

function openMultiPageScannerModalForCategory(categoryCode) {
  const select = document.getElementById('docCategorySelect');
  if (select) select.value = categoryCode;
  openMultiPageScannerModal();
}

async function openMultiPageScannerModal() {
  const modal = document.getElementById('kioskScannerModal');
  if (!modal) return;

  kioskDocumentsState.scannedPages = [];
  kioskDocumentsState.scannerFilter = 'normal';
  setScannerFilter('normal');
  renderScannerCarousel();

  modal.classList.remove('hidden');
  await startScannerCamera();
}

async function startScannerCamera() {
  const video = document.getElementById('kioskScannerVideo');
  if (!video) return;

  // Stop previous tracks if open
  if (kioskDocumentsState.scannerStream) {
    kioskDocumentsState.scannerStream.getTracks().forEach(t => t.stop());
    kioskDocumentsState.scannerStream = null;
  }

  try {
    const stream = await navigator.mediaDevices.getUserMedia({
      video: {
        facingMode: kioskDocumentsState.scannerFacingMode,
        width: { ideal: 1920 },
        height: { ideal: 1080 }
      }
    });
    kioskDocumentsState.scannerStream = stream;
    video.srcObject = stream;
    video.play();
  } catch (err) {
    console.warn('Camera stream error, trying fallback constraints:', err);
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: true });
      kioskDocumentsState.scannerStream = stream;
      video.srcObject = stream;
      video.play();
    } catch (fallbackErr) {
      alert(currentLang === 'gu' 
        ? 'કિઓસ્ક કેમેરા ઉપલબ્ધ નથી અથવા ઍક્સેસ નકારી. કૃપા કરીને ફાઇલ અપલોડ વિકલ્પનો ઉપયોગ કરો.'
        : 'Kiosk camera is not available or access denied. Please use the file browse option.');
      closeMultiPageScannerModal();
    }
  }
}

function switchScannerFacingMode() {
  kioskDocumentsState.scannerFacingMode = (kioskDocumentsState.scannerFacingMode === 'environment') ? 'user' : 'environment';
  startScannerCamera();
}

function setScannerFilter(filterMode) {
  kioskDocumentsState.scannerFilter = filterMode;
  const video = document.getElementById('kioskScannerVideo');
  if (video) {
    if (filterMode === 'grayscale') {
      video.style.filter = 'grayscale(100%) contrast(120%)';
    } else if (filterMode === 'contrast') {
      video.style.filter = 'contrast(160%) brightness(105%)';
    } else {
      video.style.filter = 'none';
    }
  }

  ['normal', 'grayscale', 'contrast'].forEach(m => {
    const btn = document.getElementById(`scannerFilterBtn_${m}`);
    if (btn) {
      if (m === filterMode) {
        btn.className = 'px-3 py-1 rounded-lg text-xs font-bold bg-blue-800 text-white shadow-sm border border-blue-600';
      } else {
        btn.className = 'px-3 py-1 rounded-lg text-xs font-bold bg-slate-800 text-slate-300 hover:text-white border border-slate-700';
      }
    }
  });
}

function captureScannerPage() {
  const video = document.getElementById('kioskScannerVideo');
  if (!video || !video.videoWidth) return;

  const canvas = document.createElement('canvas');
  canvas.width = video.videoWidth || 1280;
  canvas.height = video.videoHeight || 720;
  const ctx = canvas.getContext('2d');

  // Apply active filter to capture context
  if (kioskDocumentsState.scannerFilter === 'grayscale') {
    ctx.filter = 'grayscale(100%) contrast(120%)';
  } else if (kioskDocumentsState.scannerFilter === 'contrast') {
    ctx.filter = 'contrast(160%) brightness(105%)';
  } else {
    ctx.filter = 'none';
  }

  ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
  const dataUrl = canvas.toDataURL('image/jpeg', 0.88);

  kioskDocumentsState.scannedPages.push({
    dataUrl: dataUrl,
    rotation: 0
  });

  // Visual shutter feedback
  const overlay = document.createElement('div');
  overlay.className = 'absolute inset-0 bg-white opacity-80 z-20 pointer-events-none transition-opacity duration-150';
  const container = video.parentElement;
  if (container) {
    container.appendChild(overlay);
    setTimeout(() => overlay.remove(), 120);
  }

  renderScannerCarousel();
}

function renderScannerCarousel() {
  const carousel = document.getElementById('scannedPagesCarousel');
  const countBadge = document.getElementById('scannedPageCountBadge');
  const emptyNotice = document.getElementById('scannedPagesEmptyNotice');
  const saveBtn = document.getElementById('btnSaveCombinedPdf');

  const pages = kioskDocumentsState.scannedPages;
  if (countBadge) countBadge.textContent = pages.length;
  if (saveBtn) saveBtn.disabled = (pages.length === 0);

  if (!carousel) return;
  carousel.innerHTML = '';

  if (pages.length === 0) {
    if (emptyNotice) emptyNotice.classList.remove('hidden');
    return;
  }
  if (emptyNotice) emptyNotice.classList.add('hidden');

  pages.forEach((pg, idx) => {
    const item = document.createElement('div');
    item.className = 'relative flex-shrink-0 w-24 h-32 rounded-xl border-2 border-slate-600 bg-slate-800 overflow-hidden flex flex-col group';

    item.innerHTML = `
      <div class="relative flex-grow bg-slate-900 flex items-center justify-center overflow-hidden">
        <img src="${pg.dataUrl}" alt="Page ${idx + 1}" style="transform: rotate(${pg.rotation}deg)" class="max-h-full max-w-full object-contain">
        <span class="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-black/70 text-white font-mono text-[10px] font-bold">P${idx + 1}</span>
      </div>
      <div class="flex items-center justify-between p-1 bg-slate-800 text-[10px]">
        <button type="button" onclick="rotateScannerPage(${idx})" class="p-1 hover:bg-slate-700 text-slate-300 rounded" title="રોટેટ ૯૦°">↻</button>
        <button type="button" onclick="deleteScannerPage(${idx})" class="p-1 hover:bg-red-900/60 text-red-400 rounded" title="કાઢી નાખો">✕</button>
      </div>
    `;
    carousel.appendChild(item);
  });
}

function rotateScannerPage(idx) {
  if (kioskDocumentsState.scannedPages[idx]) {
    kioskDocumentsState.scannedPages[idx].rotation = (kioskDocumentsState.scannedPages[idx].rotation + 90) % 360;
    renderScannerCarousel();
  }
}

function deleteScannerPage(idx) {
  kioskDocumentsState.scannedPages.splice(idx, 1);
  renderScannerCarousel();
}

async function saveCombinedScannedPdf() {
  const pages = kioskDocumentsState.scannedPages;
  if (!pages || pages.length === 0) {
    alert(currentLang === 'gu' ? 'કૃપા કરીને ઓછામાં ઓછું ૧ પાનું સ્કેન કરો.' : 'Please capture at least 1 page before saving.');
    return;
  }

  const categorySelect = document.getElementById('docCategorySelect');
  const selectedCat = categorySelect ? categorySelect.value : 'identity_proof';

  const saveBtn = document.getElementById('btnSaveCombinedPdf');
  if (saveBtn) {
    saveBtn.disabled = true;
    saveBtn.innerHTML = `<span class="animate-spin inline-block mr-1">🔄</span> ${currentLang === 'gu' ? 'PDF બની રહ્યું છે...' : 'Compiling PDF...'}`;
  }

  try {
    // Process rotated pages to real canvas images before combining
    const processedPageUrls = pages.map(pg => {
      if (pg.rotation === 0) return pg.dataUrl;
      const img = new Image();
      img.src = pg.dataUrl;
      const c = document.createElement('canvas');
      if (pg.rotation === 90 || pg.rotation === 270) {
        c.width = img.naturalHeight || 720;
        c.height = img.naturalWidth || 1280;
      } else {
        c.width = img.naturalWidth || 1280;
        c.height = img.naturalHeight || 720;
      }
      const ctx = c.getContext('2d');
      ctx.translate(c.width / 2, c.height / 2);
      ctx.rotate((pg.rotation * Math.PI) / 180);
      ctx.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
      return c.toDataURL('image/jpeg', 0.88);
    });

    const res = await fetch('/backend/api/documents.php?action=combine-scan', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        draft_session_id: kioskDocumentsState.draftSessionId,
        category: selectedCat,
        service_id: selectedService ? selectedService.id : null,
        pages: processedPageUrls
      })
    });

    const result = await res.json();
    if (result.success) {
      closeMultiPageScannerModal();
      await loadDraftDocuments();
      alert(currentLang === 'gu' 
        ? `સ્કેન કરેલ દસ્તાવેજ (${pages.length} પાનાની PDF) સફળતાપૂર્વક જોડાયો છે.`
        : `Scanned document (${pages.length}-page PDF) saved successfully.`);
    } else {
      alert(result.error || 'Failed to combine scanned PDF');
    }
  } catch (err) {
    console.error('Error combining scanned PDF:', err);
    alert(currentLang === 'gu' ? 'PDF બનાવવામાં ભૂલ આવી. ફરી પ્રયાસ કરો.' : 'Failed to generate PDF.');
  } finally {
    if (saveBtn) {
      saveBtn.disabled = false;
      saveBtn.innerHTML = `<span>✓</span> <span>${currentLang === 'gu' ? 'PDF તરીકે સાચવો અને જોડો' : 'Save & Attach PDF'}</span>`;
    }
  }
}

function downloadCurrentScannedPdf() {
  const pages = kioskDocumentsState.scannedPages;
  if (!pages || pages.length === 0) return;
  // Trigger quick download of first page or ask to save
  const a = document.createElement('a');
  a.href = pages[0].dataUrl;
  a.download = `scanned_page_1_${Date.now()}.jpg`;
  a.click();
}

function closeMultiPageScannerModal() {
  if (kioskDocumentsState.scannerStream) {
    kioskDocumentsState.scannerStream.getTracks().forEach(t => t.stop());
    kioskDocumentsState.scannerStream = null;
  }
  const modal = document.getElementById('kioskScannerModal');
  if (modal) modal.classList.add('hidden');
}

// ============================================================================
// DOCUMENT PREVIEW MODAL & PAN/ZOOM INTERACTION
// ============================================================================

function openDocPreviewModal(docId) {
  const doc = kioskDocumentsState.documents.find(d => String(d.id) === String(docId));
  if (!doc) return;

  kioskDocumentsState.activePreviewDoc = doc;
  resetPreviewDocTransform();

  const modal = document.getElementById('docPreviewModal');
  const titleEl = document.getElementById('previewDocModalTitle');
  const catEl = document.getElementById('previewDocModalCategory');
  const sizeEl = document.getElementById('previewDocModalSize');
  const dlBtn = document.getElementById('previewDocDownloadBtn');

  if (titleEl) titleEl.textContent = doc.original_name || doc.file_name;
  if (catEl) catEl.textContent = currentLang === 'gu' ? (doc.category_name_gu || getCategoryName(doc.category, 'gu')) : (doc.category_name_en || getCategoryName(doc.category, 'en'));
  if (sizeEl) sizeEl.textContent = (doc.file_size > 1048576) ? `${(doc.file_size / 1048576).toFixed(2)} MB` : `${(doc.file_size / 1024).toFixed(1)} KB`;
  if (dlBtn) dlBtn.href = doc.download_url;

  const isPdf = (doc.mime_type === 'application/pdf') || (doc.file_name && doc.file_name.toLowerCase().endsWith('.pdf'));
  const iframe = document.getElementById('previewDocIframe');
  const imageBox = document.getElementById('previewDocImageBox');
  const img = document.getElementById('previewDocImg');
  const controlsBar = document.getElementById('previewDocControlsBar');

  if (isPdf) {
    if (imageBox) imageBox.classList.add('hidden');
    if (controlsBar) controlsBar.classList.add('hidden');
    if (iframe) {
      iframe.classList.remove('hidden');
      iframe.src = doc.preview_url;
    }
  } else {
    if (iframe) {
      iframe.classList.add('hidden');
      iframe.src = '';
    }
    if (controlsBar) controlsBar.classList.remove('hidden');
    if (imageBox && img) {
      imageBox.classList.remove('hidden');
      img.src = doc.preview_url;
    }
  }

  if (modal) modal.classList.remove('hidden');
}

function zoomInPreviewDoc() {
  kioskDocumentsState.previewZoom = Math.min(3.5, kioskDocumentsState.previewZoom + 0.25);
  applyPreviewDocTransform();
}

function zoomOutPreviewDoc() {
  kioskDocumentsState.previewZoom = Math.max(0.5, kioskDocumentsState.previewZoom - 0.25);
  applyPreviewDocTransform();
}

function rotatePreviewDoc() {
  kioskDocumentsState.previewRotation = (kioskDocumentsState.previewRotation + 90) % 360;
  applyPreviewDocTransform();
}

function resetPreviewDocTransform() {
  kioskDocumentsState.previewZoom = 1;
  kioskDocumentsState.previewRotation = 0;
  kioskDocumentsState.previewPanX = 0;
  kioskDocumentsState.previewPanY = 0;
  applyPreviewDocTransform();
}

function applyPreviewDocTransform() {
  const img = document.getElementById('previewDocImg');
  if (img) {
    img.style.transform = `translate(${kioskDocumentsState.previewPanX}px, ${kioskDocumentsState.previewPanY}px) scale(${kioskDocumentsState.previewZoom}) rotate(${kioskDocumentsState.previewRotation}deg)`;
  }
}

function closeDocPreviewModal() {
  const modal = document.getElementById('docPreviewModal');
  const iframe = document.getElementById('previewDocIframe');
  const img = document.getElementById('previewDocImg');

  if (iframe) iframe.src = '';
  if (img) img.src = '';
  if (modal) modal.classList.add('hidden');
  kioskDocumentsState.activePreviewDoc = null;
}

function setupKioskDocumentsEventListeners() {
  const imgBox = document.getElementById('previewDocImageBox');
  if (imgBox) {
    imgBox.addEventListener('mousedown', (e) => {
      kioskDocumentsState.isDraggingPreview = true;
      kioskDocumentsState.dragStartX = e.clientX - kioskDocumentsState.previewPanX;
      kioskDocumentsState.dragStartY = e.clientY - kioskDocumentsState.previewPanY;
    });

    window.addEventListener('mousemove', (e) => {
      if (!kioskDocumentsState.isDraggingPreview) return;
      kioskDocumentsState.previewPanX = e.clientX - kioskDocumentsState.dragStartX;
      kioskDocumentsState.previewPanY = e.clientY - kioskDocumentsState.dragStartY;
      applyPreviewDocTransform();
    });

    window.addEventListener('mouseup', () => {
      kioskDocumentsState.isDraggingPreview = false;
    });

    imgBox.addEventListener('wheel', (e) => {
      e.preventDefault();
      if (e.deltaY < 0) {
        zoomInPreviewDoc();
      } else {
        zoomOutPreviewDoc();
      }
    }, { passive: false });
  }

  // Close modals on Escape key
  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeDocPreviewModal();
      closeMultiPageScannerModal();
    }
  });
}

