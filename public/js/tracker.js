/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Citizen Application Tracking Script
 */

document.addEventListener('DOMContentLoaded', () => {
  applyLanguage(currentLang);

  // Check URL query params for direct URN search e.g. track.html?urn=... or track.html?query=...
  const params = new URLSearchParams(window.location.search);
  const urn = params.get('urn') || params.get('query');
  if (urn) {
    document.getElementById('trackQueryInput').value = urn;
    trackApplication();
  }
  window.trackApplication = trackApplication;
});

async function trackApplication() {
  const input = document.getElementById('trackQueryInput');
  const q = input.value.trim();

  if (!q) {
    alert(currentLang === 'gu' ? 'મહેરબાની કરીને URN અથવા મોબાઈલ નંબર દાખલ કરો.' : 'Please enter URN or mobile number.');
    return;
  }

  const btn = document.getElementById('btnTrackSubmit');
  btn.disabled = true;
  btn.innerHTML = `<span class="animate-spin inline-block mr-2">🔄</span> શોધાઈ રહ્યું છે...`;

  const resultsBox = document.getElementById('trackResultsBox');
  const errorBox = document.getElementById('trackErrorBox');
  resultsBox.classList.add('hidden');
  errorBox.classList.add('hidden');

  try {
    const res = await fetch(`/backend/api/track.php?q=${encodeURIComponent(q)}`);
    const data = await res.json();

    if (data.success && data.applications && data.applications.length > 0) {
      renderTrackResults(data.applications);
      resultsBox.classList.remove('hidden');
    } else {
      document.getElementById('trackErrorText').textContent = data.error || 'અરજી મળી નથી.';
      errorBox.classList.remove('hidden');
    }
  } catch (err) {
    document.getElementById('trackErrorText').textContent = 'સર્વર જોડાણમાં ક્ષતિ આવી. ફરી પ્રયાસ કરો.';
    errorBox.classList.remove('hidden');
  } finally {
    btn.disabled = false;
    btn.textContent = t('btnTrack');
  }
}

function renderTrackResults(apps) {
  const container = document.getElementById('trackCardsList');
  container.innerHTML = '';

  apps.forEach(app => {
    const card = document.createElement('div');
    card.className = 'bg-white border-2 border-slate-200 rounded-2xl p-6 shadow-sm mb-6';

    const citizenName = currentLang === 'gu' ? app.citizen_name_gu : app.citizen_name_en;
    const serviceName = currentLang === 'gu' ? app.service_title_gu : app.service_title_en;

    let badgeClass = 'badge-pending';
    if (app.status === 'approved') badgeClass = 'badge-approved';
    if (app.status === 'rejected') badgeClass = 'badge-rejected';
    if (app.status === 'send_back') badgeClass = 'badge-sendback';

    const statusText = currentLang === 'gu' ? app.status_label.gu : app.status_label.en;

    // Timeline Steps HTML
    let timelineHtml = '<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mt-6 pt-6 border-t border-slate-200">';
    app.timeline.forEach(step => {
      const isDone = step.completed;
      const stepTitle = currentLang === 'gu' ? step.title_gu : step.title_en;
      timelineHtml += `
        <div class="flex md:flex-col items-center md:items-start gap-3">
          <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm ${isDone ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-500'}">
            ${isDone ? '✓' : step.step}
          </div>
          <div>
            <h5 class="text-sm font-bold ${isDone ? 'text-slate-900' : 'text-slate-500'}">${stepTitle}</h5>
            ${step.date ? `<p class="text-xs text-slate-500 mt-0.5">${step.date}</p>` : `<p class="text-xs text-slate-400 italic">પ્રતીક્ષા હેઠળ</p>`}
          </div>
        </div>
      `;
    });
    timelineHtml += '</div>';

    // Rejection or Remarks Alert if present
    let remarksAlert = '';
    if (app.status === 'rejected' && (app.rejection_reason_gu || app.rejection_reason_en)) {
      const reason = currentLang === 'gu' ? (app.rejection_reason_gu || app.rejection_reason_en) : (app.rejection_reason_en || app.rejection_reason_gu);
      remarksAlert = `
        <div class="mt-4 p-4 bg-red-50 border border-red-200 rounded-xl text-red-900 text-sm">
          <p class="font-bold">⚠️ નામંજૂર કરવાનું કારણ:</p>
          <p class="mt-1">${reason}</p>
          ${app.operator_remarks ? `<p class="mt-1 italic text-red-800">અધિકારી નોંધ: ${app.operator_remarks}</p>` : ''}
        </div>
      `;
    } else if (app.operator_remarks) {
      remarksAlert = `
        <div class="mt-4 p-4 bg-blue-50 border border-blue-200 rounded-xl text-blue-900 text-sm">
          <p class="font-bold">ℹ️ કચેરી નોંધ:</p>
          <p class="mt-1">${app.operator_remarks}</p>
        </div>
      `;
    }

    // Attached Documents List HTML
    let docsHtml = '';
    if (app.documents && app.documents.length > 0) {
      docsHtml = `
        <div class="mt-4 pt-4 border-t border-slate-200">
          <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-2.5 flex items-center gap-1.5">
            <span>📎</span>
            <span>જોડેલા દસ્તાવેજો (Supporting Documents - ${app.documents.length}):</span>
          </h4>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
      `;
      app.documents.forEach(doc => {
        const isPdf = (doc.mime_type === 'application/pdf') || (doc.file_name && doc.file_name.toLowerCase().endsWith('.pdf'));
        const icon = isPdf ? '📄' : (parseInt(doc.is_scanned, 10) === 1 ? '📸' : '🖼️');
        const docName = doc.original_name || doc.file_name || doc.doc_title_gu || 'દસ્તાવેજ';
        const docCat = doc.category_name_gu || doc.doc_title_gu || doc.category || '';
        
        let statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-900">અપલોડ થયેલ</span>';
        if (doc.validation_status === 'verified') {
          statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-900 border border-emerald-300">ચકાસાયેલ ✓</span>';
        } else if (doc.validation_status === 'rejected') {
          statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-900 border border-red-300">અમાન્ય ✕</span>';
        } else if (doc.validation_status === 'under_review' || doc.review_status === 'under_review') {
          statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">ચકાસણી હેઠળ</span>';
        }

        const viewUrl = doc.preview_url || (doc.file_path ? `/backend/${doc.file_path}` : '#');
        const dlUrl = doc.download_url || viewUrl;

        docsHtml += `
          <div class="p-2.5 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between gap-2 shadow-sm">
            <div class="flex items-center gap-2 overflow-hidden">
              <span class="text-xl flex-shrink-0">${icon}</span>
              <div class="overflow-hidden">
                <div class="text-xs font-bold text-slate-800 truncate" title="${docName}">${docName}</div>
                <div class="text-[11px] text-slate-500 truncate">${docCat}</div>
              </div>
            </div>
            <div class="flex items-center gap-1.5 flex-shrink-0">
              ${statusBadge}
              <a href="${viewUrl}" target="_blank" class="p-1 hover:bg-slate-200 text-blue-700 rounded text-xs font-bold" title="જુઓ">👁️</a>
              <a href="${dlUrl}" download class="p-1 hover:bg-slate-200 text-slate-700 rounded text-xs font-bold" title="ડાઉનલોડ">📥</a>
            </div>
          </div>
        `;
      });
      docsHtml += `</div></div>`;
    }

    card.innerHTML = `
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <div class="flex items-center gap-3">
            <span class="font-mono text-xl font-bold text-blue-900">${app.urn}</span>
            <span class="px-2.5 py-0.5 rounded text-xs font-bold bg-amber-100 text-amber-900">${app.token_no}</span>
            <span class="px-3 py-1 rounded-full text-xs font-bold ${badgeClass}">${statusText}</span>
          </div>
          <h3 class="text-lg font-bold text-slate-900 mt-2">${citizenName}</h3>
          <p class="text-sm text-slate-600">સેવા: <span class="font-semibold text-slate-800">${serviceName}</span> | કચેરી: ${app.taluka_office}</p>
        </div>
        <button onclick="reprintSlip('${app.urn}')" class="px-4 py-2 border-2 border-slate-300 hover:border-blue-700 bg-white text-slate-800 hover:text-blue-700 rounded-xl font-bold text-sm transition-all flex items-center gap-2">
          <span>🖨️</span>
          <span>પાવતી જુઓ / પ્રિન્ટ કરો</span>
        </button>
      </div>

      ${remarksAlert}
      ${timelineHtml}
      ${docsHtml}
    `;

    container.appendChild(card);
  });
}

function reprintSlip(urn) {
  window.open(`receipt.html?urn=${encodeURIComponent(urn)}`, '_blank');
}
