/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Government Operator Portal & Split-Screen Document Verifier
 */

let currentUser = null;
let currentQueue = [];
let activeApplication = null;
let currentZoom = 1;
let currentRotation = 0;
let panX = 0;
let panY = 0;
let isDragging = false;
let startX = 0;
let startY = 0;

document.addEventListener('DOMContentLoaded', () => {
  applyLanguage(currentLang);
  checkAuth();
  setupPanZoomHandlers();
});

async function checkAuth() {
  try {
    const res = await fetch('/backend/api/auth.php?action=me');
    const data = await res.json();
    if (data.success && data.logged_in) {
      currentUser = data.user;
      if (data.csrf_token) {
        window.csrfToken = data.csrf_token;
      }
      renderAuthUser(currentUser);
      loadQueue();
      loadAyushmanStats();
    } else {
      showLoginModal();
    }
  } catch (err) {
    showLoginModal();
  }
}

function showLoginModal() {
  document.getElementById('loginModal').classList.remove('hidden');
}

function hideLoginModal() {
  document.getElementById('loginModal').classList.add('hidden');
}

function fillDemoAccount(role) {
  if (role === 'operator') {
    document.getElementById('loginUsername').value = 'operator1';
    document.getElementById('loginPassword').value = 'Seva@2026';
  } else {
    document.getElementById('loginUsername').value = 'mamlatdar1';
    document.getElementById('loginPassword').value = 'Officer@2026';
  }
}

async function handleLogin(e) {
  e.preventDefault();
  const form = document.getElementById('loginForm');
  const formData = new FormData(form);
  formData.append('action', 'login');

  const btn = document.getElementById('btnLoginSubmit');
  btn.disabled = true;
  btn.textContent = 'ચકાસણી ચાલુ છે...';

  try {
    const res = await fetch('/backend/api/auth.php', {
      method: 'POST',
      body: formData
    });
    const data = await res.json();

    if (data.success) {
      currentUser = data.user;
      if (data.csrf_token) {
        window.csrfToken = data.csrf_token;
      }
      hideLoginModal();
      renderAuthUser(currentUser);
      loadQueue();
      loadAyushmanStats();
    } else {
      alert(data.error || 'Login failed');
    }
  } catch (err) {
    alert('સર્વર કનેક્શન ક્ષતિ (Connection error)');
  } finally {
    btn.disabled = false;
    btn.textContent = t('btnLogin');
  }
}

async function handleLogout() {
  await fetch('/backend/api/auth.php?action=logout');
  currentUser = null;
  location.reload();
}

function renderAuthUser(user) {
  document.getElementById('operatorNameBadge').textContent = user.full_name;
  document.getElementById('operatorRoleBadge').textContent = user.role === 'supervisor' ? 'સક્ષમ અધિકારી (Supervisor)' : 'ડેસ્ક ઓપરેટર (Counter)';
  document.getElementById('operatorTalukaBadge').textContent = user.taluka_office;
  document.getElementById('operatorCounterBadge').textContent = user.counter_no;
  document.getElementById('authHeaderSection').classList.remove('hidden');
}

async function loadQueue() {
  const statusFilter = document.querySelector('input[name="queueStatus"]:checked')?.value || 'pending';
  const search = document.getElementById('queueSearchInput')?.value || '';

  try {
    const url = `/backend/api/applications.php?status=${encodeURIComponent(statusFilter)}&search=${encodeURIComponent(search)}`;
    const res = await fetch(url);
    const data = await res.json();

    if (data.success) {
      currentQueue = data.applications;
      renderQueue(currentQueue);
      if (data.stats) {
        renderStats(data.stats);
      }
    }
  } catch (err) {
    console.error('Queue load failed:', err);
  }
}

function renderStats(stats) {
  document.getElementById('statPendingCount').textContent = stats.pending_count || 0;
  document.getElementById('statTodayApproved').textContent = stats.today_approved || 0;
  document.getElementById('statTodayRejected').textContent = stats.today_rejected || 0;
  document.getElementById('statGrandTotal').textContent = stats.grand_total || 0;
}

function renderQueue(apps) {
  const tbody = document.getElementById('queueTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';

  if (apps.length === 0) {
    tbody.innerHTML = `
      <tr>
        <td colspan="7" class="text-center py-10 text-slate-500">
          <p class="text-xl">📭 કતારમાં હાલમાં કોઈ અરજીઓ નથી</p>
          <p class="text-sm">નવી અરજીઓ કિઓસ્કથી સબમિટ થતાં અહીં આપોઆપ દેખાશે.</p>
        </td>
      </tr>
    `;
    return;
  }

  apps.forEach((app, idx) => {
    const tr = document.createElement('tr');
    tr.className = 'hover:bg-slate-50 transition-colors border-b border-slate-200';

    const statusBadge = getStatusBadge(app.status);
    const citizenName = currentLang === 'gu' ? app.citizen_name_gu : app.citizen_name_en;
    const serviceName = currentLang === 'gu' ? app.service_title_gu : app.service_title_en;

    let priorityBadge = '';
    if (app.priority === 'senior_citizen') {
      priorityBadge = `<span class="px-2 py-0.5 text-xs rounded bg-purple-100 text-purple-800 font-bold ml-1">👵 વરિષ્ઠ નાગરિક</span>`;
    }

    tr.innerHTML = `
      <td class="px-4 py-3 font-semibold text-slate-600 text-sm">
        #${idx + 1}
      </td>
      <td class="px-4 py-3">
        <span class="font-mono font-bold text-blue-900 block text-base">${app.urn}</span>
        <span class="inline-block px-2 py-0.5 rounded text-xs font-bold bg-amber-100 text-amber-900">${app.token_no}</span>
        ${priorityBadge}
      </td>
      <td class="px-4 py-3">
        <div class="font-bold text-slate-900">${citizenName}</div>
        <div class="text-xs text-slate-500 flex items-center flex-wrap gap-1 mt-0.5">
          <span>📞 +91 ${app.mobile}</span>
          ${Number(app.mobile_verified) === 1 
            ? '<span class="inline-flex items-center text-[10px] font-bold text-emerald-800 bg-emerald-100 px-1.5 py-0.5 rounded border border-emerald-300">✓ OTP Verified</span>' 
            : ''}
          <span>| આધાર: XXXXXXXX${app.aadhaar_last4}</span>
        </div>
      </td>
      <td class="px-4 py-3">
        <div class="font-semibold text-slate-800">${serviceName}</div>
        <div class="text-xs text-slate-500">SLA: ${app.sla_days} દિવસ | ${app.created_at}</div>
      </td>
      <td class="px-4 py-3">
        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200">
          📄 ${app.doc_count || 1} દસ્તાવેજ
        </span>
      </td>
      <td class="px-4 py-3">
        ${statusBadge}
      </td>
      <td class="px-4 py-3 text-right">
        <button onclick="openVerificationModal(${app.id})" class="px-4 py-2 bg-blue-700 hover:bg-blue-800 text-white rounded-lg text-sm font-bold shadow-sm transition-all flex items-center gap-1.5 ml-auto">
          <span>🔍</span>
          <span>${t('btnOpenVerify')}</span>
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });
}

function getStatusBadge(status) {
  switch (status) {
    case 'approved':
      return `<span class="px-2.5 py-1 rounded-full text-xs font-bold badge-approved">✔ મંજૂર (Approved)</span>`;
    case 'rejected':
      return `<span class="px-2.5 py-1 rounded-full text-xs font-bold badge-rejected">✖ નામંજૂર (Rejected)</span>`;
    case 'send_back':
      return `<span class="px-2.5 py-1 rounded-full text-xs font-bold badge-sendback">↩ પરત (Sent Back)</span>`;
    default:
      return `<span class="px-2.5 py-1 rounded-full text-xs font-bold badge-pending">⏳ પેન્ડિંગ (Pending)</span>`;
  }
}

// Split Screen Modal Logic
async function openVerificationModal(appId) {
  try {
    const res = await fetch(`/backend/api/applications.php?id=${appId}`);
    const data = await res.json();

    if (data.success) {
      activeApplication = data.application;
      renderSplitScreen(activeApplication);
      document.getElementById('splitScreenModal').classList.remove('hidden');
    }
  } catch (err) {
    alert('અરજી લોડ કરવામાં ક્ષતિ આવી');
  }
}

function closeVerificationModal() {
  document.getElementById('splitScreenModal').classList.add('hidden');
  activeApplication = null;
}

function renderSplitScreen(app) {
  // Left Side: Demographics
  document.getElementById('splitUrn').textContent = app.urn;
  document.getElementById('splitToken').textContent = app.token_no;
  document.getElementById('splitCitizenName').textContent = `${app.citizen_name_gu} (${app.citizen_name_en})`;
  const verifiedBadge = Number(app.mobile_verified) === 1 
    ? ' <span class="px-2 py-0.5 text-xs rounded-full bg-emerald-100 text-emerald-800 font-bold ml-1 border border-emerald-300">✓ OTP Verified</span>' 
    : '';
  document.getElementById('splitMobile').innerHTML = `+91 ${app.mobile}${verifiedBadge}`;
  document.getElementById('splitAadhaar').textContent = 'XXXXXXXX' + app.aadhaar_last4;
  document.getElementById('splitService').textContent = app.service_title_gu;
  document.getElementById('splitSubmittedAt').textContent = app.created_at;

  // Comparison Grid
  const currentBox = document.getElementById('splitCurrentDataBox');
  const reqBox = document.getElementById('splitRequestedDataBox');

  let curHtml = '';
  if (app.current_details && Object.keys(app.current_details).length > 0) {
    for (const [k, v] of Object.entries(app.current_details)) {
      curHtml += `<div class="mb-1 text-sm"><span class="text-slate-500 font-medium">${k}:</span> <span class="font-bold text-slate-800">${v}</span></div>`;
    }
  } else {
    curHtml = `<div class="text-sm text-slate-500 italic">હાલનો રેકોર્ડ ઉપલબ્ધ નથી</div>`;
  }
  currentBox.innerHTML = curHtml;

  let reqHtml = '';
  if (app.requested_details && Object.keys(app.requested_details).length > 0) {
    for (const [k, v] of Object.entries(app.requested_details)) {
      reqHtml += `<div class="mb-1 text-sm bg-emerald-50 p-1.5 rounded border border-emerald-200"><span class="text-emerald-800 font-semibold">${k}:</span> <span class="font-bold text-emerald-950">${v}</span></div>`;
    }
  } else {
    reqHtml = `<div class="text-sm text-slate-500 italic">વિગત ઉપલબ્ધ નથી</div>`;
  }
  reqBox.innerHTML = reqHtml;

  // Multi-Document Tabs & Viewer
  renderOperatorDocTabs(app);


  // Reset Right Panel Inputs
  document.getElementById('chkVerify1').checked = false;
  document.getElementById('chkVerify2').checked = false;
  document.getElementById('chkVerify3').checked = false;
  document.getElementById('operatorRemarksInput').value = '';
}

let currentOperatorApp = null;
let currentOperatorDocIndex = 0;

function renderOperatorDocTabs(app) {
  currentOperatorApp = app;
  currentOperatorDocIndex = 0;
  const tabsContainer = document.getElementById('viewerDocTabs');
  if (!tabsContainer) return;
  tabsContainer.innerHTML = '';

  const docs = app.documents || [];
  if (docs.length === 0) {
    tabsContainer.innerHTML = '<span class="text-xs text-slate-500 italic p-1">કોઈ દસ્તાવેજ અપલોડ કરેલ નથી</span>';
    selectOperatorDoc(0, app);
    return;
  }

  docs.forEach((doc, idx) => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 ${idx === 0 ? 'bg-blue-800 text-white shadow-sm' : 'bg-white text-slate-700 hover:bg-slate-200 border border-slate-300'}`;
    btn.id = `opDocTabBtn_${idx}`;
    btn.onclick = () => selectOperatorDoc(idx, app);

    const isPdf = (doc.mime_type === 'application/pdf') || (doc.file_name && doc.file_name.toLowerCase().endsWith('.pdf'));
    const icon = isPdf ? '📄' : (parseInt(doc.is_scanned, 10) === 1 ? '📸' : '🖼️');
    const label = doc.category_name_gu || doc.doc_title_gu || doc.category || `દસ્તાવેજ ${idx + 1}`;

    btn.innerHTML = `<span>${icon}</span> <span>${label}</span>`;
    tabsContainer.appendChild(btn);
  });

  selectOperatorDoc(0, app);
}

function selectOperatorDoc(idx, app) {
  currentOperatorDocIndex = idx;
  const docs = app ? (app.documents || []) : [];
  const doc = docs[idx] || null;

  docs.forEach((_, i) => {
    const b = document.getElementById(`opDocTabBtn_${i}`);
    if (b) {
      if (i === idx) {
        b.className = 'px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 bg-blue-800 text-white shadow-sm';
      } else {
        b.className = 'px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 bg-white text-slate-700 hover:bg-slate-200 border border-slate-300';
      }
    }
  });

  const docTitleEl = document.getElementById('viewerDocTitle');
  const imgViewer = document.getElementById('viewerImage');
  const pdfIframe = document.getElementById('viewerPdfIframe');
  const toolbar = document.getElementById('operatorViewerToolbar');
  const dlBtn = document.getElementById('operatorDocDownloadBtn');

  if (!doc) {
    if (docTitleEl) docTitleEl.textContent = 'કોઈ દસ્તાવેજ અપલોડ કરેલ નથી';
    if (imgViewer) { imgViewer.src = ''; imgViewer.classList.add('hidden'); }
    if (pdfIframe) { pdfIframe.src = ''; pdfIframe.classList.add('hidden'); }
    if (toolbar) toolbar.classList.add('hidden');
    if (dlBtn) dlBtn.classList.add('hidden');
    return;
  }

  const titleText = `${doc.category_name_gu || doc.doc_title_gu || 'દસ્તાવેજ'} (${doc.original_name || doc.file_name})`;
  if (docTitleEl) docTitleEl.textContent = titleText;

  const fileUrl = doc.preview_url || (doc.file_path ? `/backend/${doc.file_path}` : '');
  const isPdf = (doc.mime_type === 'application/pdf') || (doc.file_name && doc.file_name.toLowerCase().endsWith('.pdf'));

  if (dlBtn) {
    dlBtn.href = doc.download_url || fileUrl;
    dlBtn.classList.remove('hidden');
    dlBtn.classList.add('flex');
  }

  if (isPdf) {
    if (imgViewer) { imgViewer.src = ''; imgViewer.classList.add('hidden'); }
    if (toolbar) toolbar.classList.add('hidden');
    if (pdfIframe) {
      pdfIframe.src = fileUrl;
      pdfIframe.classList.remove('hidden');
    }
  } else {
    if (pdfIframe) { pdfIframe.src = ''; pdfIframe.classList.add('hidden'); }
    if (toolbar) toolbar.classList.remove('hidden');
    if (imgViewer) {
      imgViewer.src = fileUrl;
      imgViewer.classList.remove('hidden');
    }
    resetDocTransform();
  }
}

// Pan & Zoom Interactive Viewer Controls
function setupPanZoomHandlers() {
  const container = document.getElementById('docViewerBox');
  const img = document.getElementById('viewerImage');
  if (!container || !img) return;

  container.addEventListener('mousedown', (e) => {
    isDragging = true;
    startX = e.clientX - panX;
    startY = e.clientY - panY;
  });

  window.addEventListener('mousemove', (e) => {
    if (!isDragging) return;
    panX = e.clientX - startX;
    panY = e.clientY - startY;
    updateImgTransform();
  });

  window.addEventListener('mouseup', () => {
    isDragging = false;
  });

  container.addEventListener('wheel', (e) => {
    e.preventDefault();
    if (e.deltaY < 0) {
      zoomInDoc();
    } else {
      zoomOutDoc();
    }
  });
}

function zoomInDoc() {
  currentZoom = Math.min(currentZoom + 0.25, 4);
  updateImgTransform();
}

function zoomOutDoc() {
  currentZoom = Math.max(currentZoom - 0.25, 0.5);
  updateImgTransform();
}

function rotateDoc() {
  currentRotation = (currentRotation + 90) % 360;
  updateImgTransform();
}

function resetDocTransform() {
  currentZoom = 1;
  currentRotation = 0;
  panX = 0;
  panY = 0;
  updateImgTransform();
}

function updateImgTransform() {
  const img = document.getElementById('viewerImage');
  if (img) {
    img.style.transform = `translate(${panX}px, ${panY}px) scale(${currentZoom}) rotate(${currentRotation}deg)`;
  }
}

// Operator Decision Workflows
async function submitDecision(decision) {
  if (!activeApplication) return;

  const remarks = document.getElementById('operatorRemarksInput').value.trim();

  let rejReasonGu = '';
  let rejReasonEn = '';

  if (decision === 'reject') {
    const reasonSelect = document.getElementById('rejectionReasonSelect');
    rejReasonGu = reasonSelect.value;
    rejReasonEn = reasonSelect.options[reasonSelect.selectedIndex].text;
    if (!rejReasonGu) {
      alert('નામંજૂર કરવા માટે કારણ પસંદ કરવું ફરજિયાત છે.');
      return;
    }
  }

  if (decision === 'approve') {
    const chk1 = document.getElementById('chkVerify1').checked;
    const chk2 = document.getElementById('chkVerify2').checked;
    if (!chk1 || !chk2) {
      if (!confirm('ચકાસણી ચેકબોક્સ ટીક કર્યા વગર અરજી મંજૂર કરવી છે?')) {
        return;
      }
    }
  }

  const formData = new FormData();
  formData.append('application_id', activeApplication.id);
  formData.append('decision', decision);
  formData.append('operator_remarks', remarks);
  formData.append('rejection_reason_gu', rejReasonGu);
  formData.append('rejection_reason_en', rejReasonEn);
  if (window.csrfToken) {
    formData.append('csrf_token', window.csrfToken);
  }

  try {
    const res = await fetch('/backend/api/verify.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();

    if (result.success) {
      showToast(result.message, 'success');
      closeVerificationModal();
      loadQueue();
    } else {
      alert(result.error || 'Decision failed');
    }
  } catch (err) {
    alert('નિર્ણય મોકલવામાં ક્ષતિ આવી');
  }
}

function showRejectReasonModal() {
  document.getElementById('rejectReasonSection').classList.remove('hidden');
}

function hideRejectReasonModal() {
  document.getElementById('rejectReasonSection').classList.add('hidden');
}

function showToast(msg, type = 'info') {
  const toast = document.createElement('div');
  toast.className = `fixed bottom-6 right-6 z-50 px-6 py-4 rounded-xl text-white font-bold shadow-2xl flex items-center gap-3 transition-all ${type === 'success' ? 'bg-emerald-600' : 'bg-red-600'}`;
  toast.innerHTML = `<span>✔</span><span>${msg}</span>`;
  document.body.appendChild(toast);
  setTimeout(() => {
    toast.remove();
  }, 4000);
}

/* ========================================================
 * AYUSHMAN BHARAT (PM-JAY) OPERATOR MODULE EXTENSION
 * ======================================================== */

let currentOperatorModule = 'kiosk';
let currentAyushmanAppId = null;
let currentAyushmanData = null;

function switchOperatorModule(mod) {
  currentOperatorModule = mod;
  const tabKiosk = document.getElementById('tabBtnKiosk');
  const tabAyu = document.getElementById('tabBtnAyushman');
  const secKiosk = document.getElementById('sectionKioskQueue');
  const secAyu = document.getElementById('sectionAyushmanQueue');

  if (mod === 'ayushman') {
    tabAyu.className = 'flex-1 py-3 px-5 rounded-xl font-black text-sm flex items-center justify-center gap-2 transition-all bg-emerald-800 text-white shadow-md';
    tabKiosk.className = 'flex-1 py-3 px-5 rounded-xl font-bold text-sm flex items-center justify-center gap-2 transition-all bg-slate-100 text-slate-700 hover:bg-slate-200';
    secKiosk.classList.add('hidden');
    secAyu.classList.remove('hidden');
    loadAyushmanQueue();
    loadAyushmanStats();
  } else {
    tabKiosk.className = 'flex-1 py-3 px-5 rounded-xl font-black text-sm flex items-center justify-center gap-2 transition-all bg-blue-900 text-white shadow-md';
    tabAyu.className = 'flex-1 py-3 px-5 rounded-xl font-bold text-sm flex items-center justify-center gap-2 transition-all bg-slate-100 text-slate-700 hover:bg-slate-200';
    secKiosk.classList.remove('hidden');
    secAyu.classList.add('hidden');
    loadQueue();
  }
}

async function loadAyushmanStats() {
  try {
    const res = await fetch('/backend/api/ayushman.php?action=stats');
    const data = await res.json();
    if (data.success && data.stats) {
      const s = data.stats;
      const total = s.total_applications || 0;
      const pending = s.pending_verification || 0;
      const forwarded = s.forwarded_official || 0;
      const approved = s.approved || 0;
      const rejected = s.rejected || 0;

      const badge = document.getElementById('badgeAyuPending');
      if (badge) badge.textContent = pending;

      const statTotal = document.getElementById('statAyuTotal');
      if (statTotal) statTotal.textContent = total;

      const statPending = document.getElementById('statAyuPending');
      if (statPending) statPending.textContent = pending;

      const statFwd = document.getElementById('statAyuForwarded');
      if (statFwd) statFwd.textContent = forwarded;

      const statApp = document.getElementById('statAyuApproved');
      if (statApp) statApp.textContent = approved;

      const statRej = document.getElementById('statAyuRejected');
      if (statRej) statRej.textContent = rejected;
    }
  } catch (err) {
    console.warn('Failed to load Ayushman stats', err);
  }
}

async function loadAyushmanQueue() {
  const statusEl = document.getElementById('ayuStatusFilter');
  const searchEl = document.getElementById('ayuSearchInput');
  const status = statusEl ? statusEl.value : 'all';
  const search = searchEl ? searchEl.value.trim() : '';

  const tbody = document.getElementById('ayuTableBody');
  if (tbody) {
    tbody.innerHTML = `<tr><td colspan="6" class="p-8 text-center text-slate-400">કતાર લોડ થઈ રહી છે...</td></tr>`;
  }

  try {
    const params = new URLSearchParams({
      action: 'get-applications',
      status: status,
      search: search,
      limit: '50'
    });
    const res = await fetch(`/backend/api/ayushman.php?${params.toString()}`);
    const data = await res.json();

    if (data.success) {
      renderAyushmanTable(data.applications || []);
      loadAyushmanStats();
    } else {
      if (tbody) {
        tbody.innerHTML = `<tr><td colspan="6" class="p-6 text-center text-red-500 font-bold">${data.error || 'ડેટા લોડ કરવામાં ક્ષતિ આવી'}</td></tr>`;
      }
    }
  } catch (err) {
    if (tbody) {
      tbody.innerHTML = `<tr><td colspan="6" class="p-6 text-center text-red-500 font-bold">સર્વર કનેક્શન ક્ષતિ</td></tr>`;
    }
  }
}

function applyAyushmanFilters() {
  loadAyushmanQueue();
}

function renderAyushmanTable(apps) {
  const tbody = document.getElementById('ayuTableBody');
  if (!tbody) return;

  if (apps.length === 0) {
    tbody.innerHTML = `<tr><td colspan="6" class="p-8 text-center text-slate-400 font-medium">આ કેટેગરીમાં કોઈ અરજીઓ ઉપલબ્ધ નથી</td></tr>`;
    return;
  }

  tbody.innerHTML = apps.map(app => {
    const badge = getAyuStatusBadge(app.status);
    const dateStr = app.created_at ? new Date(app.created_at).toLocaleString('gu-IN', {
      day: 'numeric',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit'
    }) : '-';

    const corrBadges = (app.corrections_summary || '').split(',').filter(Boolean).map(c => 
      `<span class="inline-block bg-slate-100 text-slate-700 text-[10px] font-bold px-1.5 py-0.5 rounded border border-slate-200 mr-1 mb-1">${escapeHtml(c.trim())}</span>`
    ).join('') || '<span class="text-slate-400">-</span>';

    return `
      <tr class="hover:bg-slate-50 transition-colors">
        <td class="px-4 py-3">
          <div class="font-mono font-bold text-blue-900">${escapeHtml(app.reference_number)}</div>
          <div class="text-[10px] text-slate-400">${dateStr}</div>
        </td>
        <td class="px-4 py-3">
          <div class="font-bold text-slate-900">${escapeHtml(app.applicant_name)}</div>
          <div class="font-mono text-slate-500 text-[11px]">📱 ${escapeHtml(app.mobile_number)}</div>
          <div class="text-[10px] text-slate-400">${escapeHtml(app.village_city || '')}, ${escapeHtml(app.district || '')}</div>
        </td>
        <td class="px-4 py-3 max-w-xs">
          <div class="flex flex-wrap">${corrBadges}</div>
        </td>
        <td class="px-4 py-3">
          <span class="inline-flex items-center gap-1 font-bold text-slate-700 bg-slate-100 px-2 py-0.5 rounded text-[11px] border border-slate-200">
            <span>📎</span>
            <span>${app.document_count || 0} દસ્તાવેજ</span>
          </span>
        </td>
        <td class="px-4 py-3">
          ${badge}
        </td>
        <td class="px-4 py-3 text-right">
          <button type="button" onclick="openAyushmanModal(${app.id})" 
                  class="px-3 py-1.5 bg-blue-900 hover:bg-blue-800 text-white rounded-lg font-bold text-xs shadow-sm transition-all inline-flex items-center gap-1">
            <span>🔍</span>
            <span>ચકાસો</span>
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

function getAyuStatusBadge(status) {
  const map = {
    'draft': { bg: 'bg-slate-100 text-slate-700 border-slate-300', label: 'ડ્રાફ્ટ' },
    'submitted': { bg: 'bg-blue-100 text-blue-800 border-blue-300', label: 'નવી અરજી' },
    'awaiting_doc_verification': { bg: 'bg-amber-100 text-amber-800 border-amber-300', label: 'દસ્તાવેજ ચકાસણી બાકી' },
    'additional_docs_required': { bg: 'bg-red-100 text-red-800 border-red-300', label: 'વધારાના દસ્તાવેજ જરૂરી' },
    'under_operator_review': { bg: 'bg-purple-100 text-purple-800 border-purple-300', label: 'ઓપરેટર સમીક્ષા હેઠળ' },
    'forwarded_to_authorized_channel': { bg: 'bg-indigo-100 text-indigo-800 border-indigo-300', label: 'સત્તાવાર પોર્ટલ પર મોકલેલ' },
    'pending_official_approval': { bg: 'bg-yellow-100 text-yellow-800 border-yellow-300', label: 'સરકારી મંજૂરી બાકી' },
    'approved': { bg: 'bg-emerald-100 text-emerald-800 border-emerald-300', label: 'મંજૂર (Approved)' },
    'rejected': { bg: 'bg-rose-100 text-rose-800 border-rose-300', label: 'નામંજૂર' },
    'closed': { bg: 'bg-slate-200 text-slate-800 border-slate-300', label: 'બંધ (Closed)' }
  };
  const cfg = map[status] || { bg: 'bg-slate-100 text-slate-700 border-slate-300', label: status };
  return `<span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${cfg.bg}">${cfg.label}</span>`;
}

async function openAyushmanModal(appId) {
  currentAyushmanAppId = appId;
  const modal = document.getElementById('ayushmanReviewModal');
  modal.classList.remove('hidden');

  try {
    const res = await fetch(`/backend/api/ayushman.php?action=get-application-detail&id=${appId}`);
    const data = await res.json();
    if (!data.success) {
      alert(data.error || 'અરજી લોડ થઈ શકી નથી');
      closeAyushmanModal();
      return;
    }

    currentAyushmanData = data;
    const app = data.application;

    document.getElementById('ayuModalUrn').textContent = app.reference_number;
    document.getElementById('ayuModalStatusBadge').innerHTML = getAyuStatusBadge(app.status);
    document.getElementById('ayuModalApplicantName').textContent = app.applicant_name;
    document.getElementById('ayuModalMobile').textContent = app.mobile_number;
    document.getElementById('ayuModalAadhaar').textContent = app.masked_aadhaar || 'XXXX-XXXX-****';
    document.getElementById('ayuModalLocation').textContent = `${app.village_city || '-'}, ${app.district || '-'}`;
    document.getElementById('ayuModalExistingNumber').textContent = app.existing_card_number || 'ઉપલબ્ધ નથી';
    document.getElementById('ayuModalLanguage').innerHTML = `ભાષા: <span class="font-bold text-slate-800">${escapeHtml(app.preferred_language || 'gu')}</span>`;

    // Populate requested corrections
    const corrBox = document.getElementById('ayuModalCorrectionsList');
    if (data.corrections && data.corrections.length > 0) {
      corrBox.innerHTML = data.corrections.map(c => `
        <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs space-y-1.5">
          <div class="flex items-center justify-between">
            <span class="font-black text-blue-900">${escapeHtml(c.correction_type.toUpperCase())}</span>
            <span class="text-[10px] text-slate-400 font-mono">${escapeHtml(c.created_at || '')}</span>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px]">
            <div class="bg-red-50 p-2 rounded border border-red-200">
              <span class="font-bold text-red-800 block">હાલની વિગત (Existing):</span>
              <span class="text-slate-800 font-mono">${escapeHtml(c.existing_value || '-')}</span>
            </div>
            <div class="bg-emerald-50 p-2 rounded border border-emerald-200">
              <span class="font-bold text-emerald-800 block">વિનંતી કરેલ નવી વિગત (Requested):</span>
              <span class="text-slate-800 font-mono font-bold">${escapeHtml(c.requested_value || '-')}</span>
            </div>
          </div>
          <div class="text-[11px] text-slate-600">
            <strong>સુધારાનું કારણ:</strong> ${escapeHtml(c.reason || 'નિયમિત સુધારો')}
          </div>
        </div>
      `).join('');
    } else {
      corrBox.innerHTML = `<div class="text-xs text-slate-400">કોઈ સુધારા વિગતો નથી</div>`;
    }

    // Populate supporting documents
    const docsBox = document.getElementById('ayuModalDocsList');
    if (data.documents && data.documents.length > 0) {
      docsBox.innerHTML = data.documents.map(d => {
        let vBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">ચકાસણી બાકી</span>';
        if (d.verification_status === 'verified') {
          vBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">✓ માન્ય (Verified)</span>';
        } else if (d.verification_status === 'rejected') {
          vBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-800">✖ અમાન્ય</span>';
        } else if (d.verification_status === 'reupload_needed') {
          vBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">↩ ફરી અપલોડ જરૂરી</span>';
        }

        const sizeKb = Math.round((d.file_size || 0) / 1024);
        return `
          <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
            <div>
              <div class="font-bold text-slate-800">${escapeHtml(d.document_category)}</div>
              <div class="text-[11px] text-slate-500 font-mono">${escapeHtml(d.file_name)} (${sizeKb} KB)</div>
              <div class="mt-1">${vBadge}</div>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 pt-2 sm:pt-0">
              <button type="button" onclick="viewAyushmanDoc('${d.preview_url}', '${d.mime_type}', '${escapeHtml(d.file_name)}')"
                      class="px-2.5 py-1.5 bg-blue-100 hover:bg-blue-200 text-blue-900 rounded font-bold text-xs flex items-center gap-1">
                <span>👁️</span>
                <span>જુઓ</span>
              </button>
              <button type="button" onclick="verifyAyushmanDoc(${d.id}, 'verified')"
                      class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded font-bold text-xs">
                ✓ માન્ય
              </button>
              <button type="button" onclick="verifyAyushmanDoc(${d.id}, 'rejected')"
                      class="px-2.5 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded font-bold text-xs">
                ✖ અમાન્ય
              </button>
              <button type="button" onclick="verifyAyushmanDoc(${d.id}, 'reupload_needed')"
                      class="px-2.5 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded font-bold text-xs">
                ↩ ફરી મંગાવો
              </button>
            </div>
          </div>
        `;
      }).join('');
    } else {
      docsBox.innerHTML = `<div class="text-xs text-slate-400">કોઈ દસ્તાવેજ અપલોડ કરેલ નથી</div>`;
    }

    // Populate timeline and notes
    const timeBox = document.getElementById('ayuModalHistoryTimeline');
    const items = [...(data.status_history || [])];
    if (items.length > 0) {
      timeBox.innerHTML = items.map(h => `
        <div class="border-l-2 border-blue-500 pl-3 py-1 space-y-0.5">
          <div class="flex items-center justify-between">
            <span class="font-bold text-slate-800">${escapeHtml(h.new_status)}</span>
            <span class="text-[10px] text-slate-400">${new Date(h.created_at).toLocaleString('gu-IN')}</span>
          </div>
          <div class="text-[11px] text-slate-600">${escapeHtml(h.remarks || 'સ્ટેટસ અપડેટ')}</div>
          <div class="text-[10px] text-slate-400 font-mono">દ્વારા: ${escapeHtml(h.changed_by_name || 'System')}</div>
        </div>
      `).join('');
    } else {
      timeBox.innerHTML = `<div class="text-xs text-slate-400">કોઈ હિસ્ટ્રી ઉપલબ્ધ નથી</div>`;
    }

    // Pre-populate console
    document.getElementById('ayuNewStatusSelect').value = app.status;
    document.getElementById('ayuOfficialRefInput').value = app.official_ref_number || '';
    document.getElementById('ayuRemarksInput').value = '';

  } catch (err) {
    alert('વિગતો મેળવવામાં ક્ષતિ આવી');
    closeAyushmanModal();
  }
}

function closeAyushmanModal() {
  document.getElementById('ayushmanReviewModal').classList.add('hidden');
  currentAyushmanAppId = null;
  currentAyushmanData = null;
}

function viewAyushmanDoc(url, mimeType, fileName) {
  const modal = document.getElementById('ayuDocPreviewModal');
  const title = document.getElementById('ayuDocPreviewTitle');
  const container = document.getElementById('ayuDocPreviewContainer');

  title.textContent = fileName || 'Document Preview';
  modal.classList.remove('hidden');

  if (mimeType.includes('pdf')) {
    container.innerHTML = `<iframe src="${url}" class="w-full h-[75vh] rounded-xl border border-slate-300"></iframe>`;
  } else {
    container.innerHTML = `<img src="${url}" alt="દસ્તાવેજ" class="max-w-full max-h-[75vh] object-contain rounded-xl shadow-lg border border-slate-300">`;
  }
}

function closeDocPreviewModal() {
  const modal = document.getElementById('ayuDocPreviewModal');
  const container = document.getElementById('ayuDocPreviewContainer');
  modal.classList.add('hidden');
  container.innerHTML = '';
}

async function verifyAyushmanDoc(docId, status) {
  const remarks = prompt(status === 'verified' ? 'માન્ય નોંધ (Optional):' : 'અમાન્ય અથવા પુનઃ અપલોડનું કારણ લખો:') || '';

  try {
    const formData = new FormData();
    formData.append('doc_id', docId);
    formData.append('verification_status', status);
    formData.append('remarks', remarks);

    const res = await fetch('/backend/api/ayushman.php?action=verify-document', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      showToast('દસ્તાવેજ ચકાસણી સાચવી લેવાઈ', 'success');
      if (currentAyushmanAppId) {
        openAyushmanModal(currentAyushmanAppId);
      }
    } else {
      alert(result.error || 'ચકાસણી નિષ્ફળ રહી');
    }
  } catch (err) {
    alert('સર્વર ક્ષતિ આવી');
  }
}

async function submitAyushmanStatusUpdate() {
  if (!currentAyushmanAppId) return;

  const status = document.getElementById('ayuNewStatusSelect').value;
  const officialRef = document.getElementById('ayuOfficialRefInput').value.trim();
  const remarks = document.getElementById('ayuRemarksInput').value.trim();

  const btn = document.getElementById('btnUpdateAyuStatus');
  btn.disabled = true;
  btn.textContent = 'સાચવી રહ્યું છે...';

  try {
    const formData = new FormData();
    formData.append('application_id', currentAyushmanAppId);
    formData.append('status', status);
    formData.append('official_ref', officialRef);
    formData.append('remarks', remarks);

    const res = await fetch('/backend/api/ayushman.php?action=update-status', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();

    if (result.success) {
      showToast(result.message || 'સ્ટેટસ સફળતાપૂર્વક અપડેટ થયું', 'success');
      closeAyushmanModal();
      loadAyushmanQueue();
    } else {
      alert(result.error || 'સ્ટેટસ અપડેટ થઈ શક્યું નથી');
    }
  } catch (err) {
    alert('સર્વર કનેક્શન ક્ષતિ આવી');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<span>✓</span><span>સ્ટેટસ અપડેટ સાચવો (Save Status)</span>';
  }
}

async function promptRequestAdditionalDoc() {
  if (!currentAyushmanAppId) return;
  const docs = prompt('જરૂરી વધારાના દસ્તાવેજોના નામ લખો (દા.ત. રેશનકાર્ડની સ્પષ્ટ નકલ, જન્મ પ્રમાણપત્ર):');
  if (!docs) return;
  const inst = prompt('નાગરિક માટે વિશેષ સૂચના:') || '';

  try {
    const formData = new FormData();
    formData.append('application_id', currentAyushmanAppId);
    formData.append('requested_documents', docs);
    formData.append('instructions', inst);

    const res = await fetch('/backend/api/ayushman.php?action=request-additional-doc', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      showToast('વધારાના દસ્તાવેજની વિનંતી મોકલાઈ', 'success');
      openAyushmanModal(currentAyushmanAppId);
      loadAyushmanQueue();
    } else {
      alert(result.error || 'વિનંતી મોકલવામાં ક્ષતિ');
    }
  } catch (err) {
    alert('સર્વર ક્ષતિ આવી');
  }
}

async function promptAddInternalNote() {
  if (!currentAyushmanAppId) return;
  const note = prompt('ઓપરેટર નોંધ લખો:');
  if (!note) return;
  const isPub = confirm('આ નોંધ નાગરિક ટ્રેકિંગમાં પણ દર્શાવવી છે? (OK = હા, Cancel = માત્ર આંતરિક)');

  try {
    const formData = new FormData();
    formData.append('application_id', currentAyushmanAppId);
    formData.append('note_text', note);
    formData.append('is_public', isPub ? '1' : '0');

    const res = await fetch('/backend/api/ayushman.php?action=add-note', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      showToast('નોંધ સાચવી લેવાઈ', 'success');
      openAyushmanModal(currentAyushmanAppId);
    } else {
      alert(result.error || 'નોંધ સાચવવામાં ક્ષતિ');
    }
  } catch (err) {
    alert('સર્વર ક્ષતિ આવી');
  }
}

function exportAyushmanCSV() {
  const status = document.getElementById('ayuStatusFilter') ? document.getElementById('ayuStatusFilter').value : 'all';
  window.open(`/backend/api/ayushman.php?action=export-report&status=${encodeURIComponent(status)}`, '_blank');
}
