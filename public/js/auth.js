/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Universal Authentication Client Library
 */

let currentUser = null;

document.addEventListener('DOMContentLoaded', () => {
  initAuthNavigation();
});

// Initialize authentication status in header across all pages
async function initAuthNavigation() {
  try {
    const res = await fetch('/backend/api/auth.php?action=me');
    const data = await res.json();

    if (data.success && data.logged_in && data.user) {
      currentUser = data.user;
      renderAuthenticatedNav(data.user);

      // If on Kiosk form, pre-populate citizen information
      prefillKioskForm(data.user);
    } else {
      currentUser = null;
      renderGuestNav();
    }
  } catch (err) {
    console.warn('Auth session check notice:', err);
    renderGuestNav();
  }
}

function renderAuthenticatedNav(user) {
  const container = document.getElementById('userAuthNavContainer');
  if (!container) return;

  const roleLabels = {
    'citizen': currentLang === 'gu' ? 'નાગરિક' : 'Citizen',
    'operator': currentLang === 'gu' ? 'કાઉન્ટર ઓપરેટર' : 'Operator',
    'supervisor': currentLang === 'gu' ? 'મામલતદાર' : 'Supervisor',
    'admin': 'Admin'
  };

  const displayName = user.full_name || user.username;
  const roleName = roleLabels[user.role] || user.role;
  const avatarImg = user.avatar_url 
    ? `<img src="${user.avatar_url}" class="w-8 h-8 rounded-full border border-amber-400 object-cover" alt="Avatar">`
    : `<div class="w-8 h-8 rounded-full bg-amber-500 text-slate-900 font-black flex items-center justify-center text-sm shadow-sm">${displayName.charAt(0).toUpperCase()}</div>`;

  container.innerHTML = `
    <div class="relative group">
      <button class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white border border-slate-700 text-xs sm:text-sm font-bold transition-all shadow-sm">
        ${avatarImg}
        <div class="text-left hidden sm:block">
          <div class="leading-tight text-slate-100 font-bold truncate max-w-[130px]">${displayName}</div>
          <div class="text-[10px] text-amber-400 font-semibold leading-tight">${roleName}</div>
        </div>
        <span class="text-xs text-slate-400">▼</span>
      </button>

      <!-- Dropdown Menu -->
      <div class="hidden group-hover:block absolute right-0 top-full pt-1.5 z-50 w-52">
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 py-2 text-slate-800 text-sm overflow-hidden">
          <div class="px-4 py-2 border-b border-slate-100 bg-slate-50">
            <div class="font-bold text-slate-900 truncate">${displayName}</div>
            <div class="text-xs text-slate-500 truncate">${user.email || user.username}</div>
          </div>
          <a href="index.html" class="flex items-center gap-2 px-4 py-2 hover:bg-blue-50 hover:text-blue-900 font-semibold transition-colors">
            <span>🖥️</span> <span>${t('navKiosk')}</span>
          </a>
          <a href="track.html" class="flex items-center gap-2 px-4 py-2 hover:bg-blue-50 hover:text-blue-900 font-semibold transition-colors">
            <span>🔍</span> <span>${t('navTrack')}</span>
          </a>
          ${user.role !== 'citizen' ? `
            <a href="operator.html" class="flex items-center gap-2 px-4 py-2 hover:bg-blue-50 hover:text-blue-900 font-semibold transition-colors">
              <span>🛡️</span> <span>${t('navOperator')}</span>
            </a>
          ` : ''}
          <div class="border-t border-slate-100 my-1"></div>
          <button onclick="handleLogout()" class="w-full text-left flex items-center gap-2 px-4 py-2 hover:bg-red-50 text-red-700 font-bold transition-colors">
            <span>🚪</span> <span>${t('navLogout')}</span>
          </button>
        </div>
      </div>
    </div>
  `;
}

function renderGuestNav() {
  const container = document.getElementById('userAuthNavContainer');
  if (!container) return;
  container.innerHTML = '';
}

function prefillKioskForm(user) {
  if (user.role !== 'citizen') return;

  const nameInputGu = document.querySelector('input[name="citizen_name_gu"]');
  const nameInputEn = document.querySelector('input[name="citizen_name_en"]');
  const emailInput = document.querySelector('input[name="email"]');
  const mobileInput = document.getElementById('kioskMobileInput');

  if (nameInputGu && !nameInputGu.value) {
    nameInputGu.value = user.full_name;
  }
  if (nameInputEn && !nameInputEn.value) {
    nameInputEn.value = user.full_name;
  }
  if (emailInput && !emailInput.value && user.email) {
    emailInput.value = user.email;
  }
  if (mobileInput && !mobileInput.value && user.mobile) {
    mobileInput.value = user.mobile;
    if (typeof initiateMobileVerification === 'function') {
      // Trigger verify state if user has verified mobile
    }
  }

  if (typeof updateApplicantNameDisplay === 'function') {
    updateApplicantNameDisplay();
  }
}

async function handleLogout() {
  try {
    const res = await fetch('/backend/api/auth.php?action=logout', { method: 'POST' });
    const data = await res.json();
    if (data.success) {
      window.location.href = 'login.html';
    }
  } catch (err) {
    window.location.href = 'login.html';
  }
}

// Show/Hide password toggle utility
function togglePasswordVisibility(inputId, btnEl) {
  const input = document.getElementById(inputId);
  if (!input) return;

  if (input.type === 'password') {
    input.type = 'text';
    btnEl.innerHTML = '🙈';
    btnEl.setAttribute('title', 'Hide Password');
  } else {
    input.type = 'password';
    btnEl.innerHTML = '👁️';
    btnEl.setAttribute('title', 'Show Password');
  }
}

// Real-time visual password strength evaluator
function evaluatePasswordStrength(password) {
  let score = 0;
  if (!password) return { score: 0, label: '', percent: 0, color: 'bg-slate-200' };

  if (password.length >= 8) score++;
  if (password.length >= 12) score++;
  if (/[A-Z]/.test(password) && /[a-z]/.test(password)) score++;
  if (/[0-9]/.test(password)) score++;
  if (/[^A-Za-z0-9]/.test(password)) score++;

  if (score <= 1) {
    return { score: 1, label: t('pwdWeak'), percent: 25, color: 'bg-red-500' };
  } else if (score === 2) {
    return { score: 2, label: t('pwdFair'), percent: 50, color: 'bg-amber-500' };
  } else if (score === 3 || score === 4) {
    return { score: 3, label: t('pwdGood'), percent: 75, color: 'bg-blue-600' };
  } else {
    return { score: 4, label: t('pwdStrong'), percent: 100, color: 'bg-emerald-600' };
  }
}

function updatePasswordStrengthMeter(password, barElId, labelElId) {
  const bar = document.getElementById(barElId);
  const label = document.getElementById(labelElId);
  const res = evaluatePasswordStrength(password);

  if (bar) {
    bar.style.width = res.percent + '%';
    bar.className = `h-2 rounded-full transition-all duration-300 ${res.color}`;
  }
  if (label) {
    label.textContent = res.label;
    label.className = `text-xs font-bold ${res.score <= 1 ? 'text-red-600' : (res.score === 2 ? 'text-amber-600' : 'text-emerald-700')}`;
  }
}

// Google OAuth Login trigger
function initiateGoogleLogin() {
  window.location.href = '/backend/api/auth.php?action=google-auth';
}
