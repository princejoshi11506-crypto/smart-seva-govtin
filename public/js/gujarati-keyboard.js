/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Gujarati Virtual Touch Keyboard & Auto-Transliteration Engine
 * Converts Gujarati (ગુજરાતી) -> English (Latin) in real time
 */

// =========================================================================
// 1. TRANSLITERATION DICTIONARY & RULE-BASED ENGINE
// =========================================================================

const GUJ_NAME_VOCAB = {
  // Common Gujarati Suffixes & Honorifics
  'ભાઈ': 'bhai',
  'બેન': 'ben',
  'બહેન': 'ben',
  'કુમાર': 'kumar',
  'લાલ': 'lal',
  'ચંદ્ર': 'chandra',
  'કાંત': 'kant',
  'સિંહ': 'sinh',
  'રાય': 'rai',
  'પ્રસાદ': 'prasad',
  'દાસ': 'das',

  // Common First Names
  'રમેશ': 'ramesh',
  'સુરેશ': 'suresh',
  'મહેશ': 'mahesh',
  'દિનેશ': 'dinesh',
  'કલ્પેશ': 'kalpesh',
  'હરેશ': 'haresh',
  'મુકેશ': 'mukesh',
  'પ્રવિણ': 'pravin',
  'પ્રવીણ': 'pravin',
  'અરવિંદ': 'arvind',
  'ગીતા': 'gita',
  'ભારતી': 'bharati',
  'કિશોર': 'kishor',
  'વિનોદ': 'vinod',
  'રાજેશ': 'rajesh',
  'અશોક': 'ashok',
  'મનોજ': 'manoj',
  'જયેશ': 'jayesh',
  'નીલેશ': 'nilesh',
  'ભાવેશ': 'bhavesh',
  'સંજય': 'sanjay',
  'અજય': 'ajay',
  'વિજય': 'vijay',
  'જગદીશ': 'jagdish',
  'હસમુખ': 'hasmukh',
  'હિતેશ': 'hitesh',
  'પરેશ': 'paresh',
  'ભરત': 'bharat',
  'નરેન્દ્ર': 'narendra',
  'રોહિત': 'rohit',
  'વિપુલ': 'vipul',
  'ધર્મેન્દ્ર': 'dharmendra',
  'જીતેન્દ્ર': 'jitendra',
  'મોહન': 'mohan',
  'બાબુ': 'babu',
  'ચંપક': 'champak',
  'કાંતિ': 'kanti',
  'શાંતા': 'shanta',
  'મીના': 'meena',
  'રેખા': 'rekha',
  'પુષ્પા': 'pushpa',
  'ભાવના': 'bhavna',
  'વંદના': 'vandana',
  'આશા': 'asha',
  'જયા': 'jaya',
  'ઉષા': 'usha',
  'સરલા': 'sarla',
  'મંજુલા': 'manjula',
  'કોકિલા': 'kokila',

  // Common Gujarati Surnames / Castes
  'પટેલ': 'patel',
  'શાહ': 'shah',
  'દેસાઈ': 'desai',
  'પરમાર': 'parmar',
  'સોલંકી': 'solanki',
  'પ્રજાપતિ': 'prajapati',
  'ચૌહાણ': 'chauhan',
  'વાઘેલા': 'vaghela',
  'જોષી': 'joshi',
  'જોશી': 'joshi',
  'રાવલ': 'raval',
  'મકવાણા': 'makwana',
  'ઠક્કર': 'thakkar',
  'ત્રિવેદી': 'trivedi',
  'પંડ્યા': 'pandya',
  'દવે': 'dave',
  'રાઠોડ': 'rathod',
  'ઝાલા': 'zhala',
  'જાડેજા': 'jadeja',
  'ગોહિલ': 'gohil',
  'મેહતા': 'mehta',
  'સોની': 'soni',
  'મોદી': 'modi',
  'ગાંધી': 'gandhi',
  'પંચાલ': 'panchal',
  'સુથાર': 'suthar',
  'લુહાર': 'luhar',
  'દરજી': 'darji',
  'ગજ્જર': 'gajjar',
  'વ્યાસ': 'vyas',
  'ભટ્ટ': 'bhatt',
  'શુક્લ': 'shukla',
  'ઉપાધ્યાય': 'upadhyay',
  'જાની': 'jani',
  'બારોટ': 'barot',
  'ગઢવી': 'gadhavi',
  'આહિર': 'ahir',
  'ભરવાડ': 'bharwad',
  'રબારી': 'rabari',
  'કોળી': 'koli',
  'ઠાકોર': 'thakor',
  'ક્ષત્રિય': 'kshatriya'
};

const GUJ_VOWELS = {
  'અ': 'a', 'આ': 'aa', 'ઇ': 'i', 'ઈ': 'i', 'ઉ': 'u', 'ઊ': 'u',
  'ઋ': 'ru', 'એ': 'e', 'ઐ': 'ai', 'ઓ': 'o', 'ઔ': 'au', 'અં': 'an', 'અઃ': 'ah'
};

const GUJ_MATRAS = {
  'ા': 'a', 'િ': 'i', 'ી': 'i', 'ુ': 'u', 'ૂ': 'u',
  'ૃ': 'ru', 'ે': 'e', 'ૈ': 'ai', 'ો': 'o', 'ૌ': 'au', 'ં': 'n', 'ઃ': 'h'
};

const GUJ_CONSONANTS = {
  'ક': 'k', 'ખ': 'kh', 'ગ': 'g', 'ઘ': 'gh', 'ઙ': 'ng',
  'ચ': 'ch', 'છ': 'chh', 'જ': 'j', 'ઝ': 'z', 'ઞ': 'ny',
  'ટ': 't', 'ઠ': 'th', 'ડ': 'd', 'ઢ': 'dh', 'ણ': 'n',
  'ત': 't', 'થ': 'th', 'દ': 'd', 'ધ': 'dh', 'ન': 'n',
  'પ': 'p', 'ફ': 'f', 'બ': 'b', 'ભ': 'bh', 'મ': 'm',
  'ય': 'y', 'ર': 'r', 'લ': 'l', 'વ': 'v',
  'શ': 'sh', 'ષ': 'sh', 'સ': 's', 'હ': 'h', 'ળ': 'l',
  'ક્ષ': 'ksh', 'જ્ઞ': 'gn', 'ત્ર': 'tr', 'શ્ર': 'shr'
};

const GUJ_NUMERALS = {
  '૦': '0', '૧': '1', '૨': '2', '૩': '3', '૪': '4',
  '૫': '5', '૬': '6', '૭': '7', '૮': '8', '૯': '9'
};

/**
 * Transliterates a single Gujarati word to English
 */
function transliterateGujaratiWord(word) {
  if (!word || word.trim() === '') return '';
  word = word.trim();

  // 1. Direct dictionary lookup for common names/surnames
  if (GUJ_NAME_VOCAB[word]) {
    return capitalize(GUJ_NAME_VOCAB[word]);
  }

  // 2. Check compound endings e.g. "રમેશકુમાર" = "રમેશ" + "કુમાર"
  for (const [suffixGu, suffixEn] of Object.entries(GUJ_NAME_VOCAB)) {
    if (word.length > suffixGu.length && word.endsWith(suffixGu)) {
      const stem = word.slice(0, -suffixGu.length);
      const stemTrans = transliterateGujaratiWord(stem);
      return stemTrans + suffixEn;
    }
  }

  // 3. Rule-based phonetic parser
  let result = '';
  const chars = Array.from(word);
  const n = chars.length;

  for (let i = 0; i < n; i++) {
    const ch = chars[i];
    const next = i + 1 < n ? chars[i + 1] : null;

    // A. Gujarati Numerals
    if (GUJ_NUMERALS[ch]) {
      result += GUJ_NUMERALS[ch];
      continue;
    }

    // B. Independent Vowels
    if (GUJ_VOWELS[ch]) {
      result += GUJ_VOWELS[ch];
      continue;
    }

    // C. Consonants
    if (GUJ_CONSONANTS[ch]) {
      const cEn = GUJ_CONSONANTS[ch];

      if (next === '્') {
        // Halant (virama): suppress inherent vowel, conjunct consonant
        result += cEn;
        i++; // skip halant
      } else if (next && GUJ_MATRAS[next]) {
        // Followed by matra
        result += cEn + GUJ_MATRAS[next];
        i++; // skip matra
      } else {
        // Consonant without explicit matra
        // In Gujarati names, final consonant usually has silent 'a' (e.g. રમેશ -> ramesh, not ramesha)
        // Middle consonants have inherent 'a' (e.g. કરણ -> karan)
        const isLastChar = (i === n - 1);
        if (isLastChar) {
          result += cEn;
        } else {
          result += cEn + 'a';
        }
      }
      continue;
    }

    // D. Standalone Matra (e.g. leading anusvara)
    if (GUJ_MATRAS[ch]) {
      result += GUJ_MATRAS[ch];
      continue;
    }

    // E. Latin letters or punctuation pass through
    result += ch;
  }

  return capitalize(result);
}

/**
 * Transliterates full multi-word Gujarati string to English
 * e.g. "રમેશકુમાર પ્રવિણચંદ્ર પરમાર" -> "Rameshkumar Pravinchandra Parmar"
 */
function transliterateGujaratiToEnglish(text) {
  if (!text) return '';
  return text
    .split(/\s+/)
    .map(w => transliterateGujaratiWord(w))
    .join(' ');
}

function capitalize(str) {
  if (!str) return '';
  return str.charAt(0).toUpperCase() + str.slice(1);
}

// =========================================================================
// 2. VIRTUAL GUJARATI KEYBOARD COMPONENT
// =========================================================================

class GujaratiVirtualKeyboard {
  constructor() {
    this.activeInput = null;
    this.targetEnglishInput = null;
    this.isOpen = false;
    this.activeTab = 'consonants'; // 'consonants', 'vowels', 'numbers'
    this.initDOM();
  }

  initDOM() {
    // Avoid double creation
    if (document.getElementById('gujVirtualKeyboardContainer')) return;

    const wrapper = document.createElement('div');
    wrapper.id = 'gujVirtualKeyboardContainer';
    wrapper.className = 'fixed inset-x-0 bottom-0 z-50 transform translate-y-full transition-transform duration-200 ease-out shadow-2xl bg-slate-900/95 backdrop-blur-md border-t-4 border-amber-500 text-white select-none max-w-5xl mx-auto rounded-t-3xl';
    wrapper.innerHTML = `
      <!-- Keyboard Top Header Bar -->
      <div class="px-4 py-2.5 bg-slate-950 flex items-center justify-between border-b border-slate-800 rounded-t-3xl">
        <div class="flex items-center gap-2">
          <span class="text-xl">⌨️</span>
          <span class="text-sm font-black text-amber-400">ગુજરાતી ટચ કીબોર્ડ (Gujarati Touch Keyboard)</span>
          <span class="text-xs text-slate-400 hidden sm:inline">• અંગ્રેજી નામ આપોઆપ લખાશે (Auto-English Transliteration)</span>
        </div>
        <div class="flex items-center gap-2">
          <!-- Quick Layout Tabs -->
          <button type="button" onclick="window.gujKeyboard.setTab('consonants')" id="kTabConsonants" class="px-3 py-1 text-xs font-bold rounded-lg bg-blue-700 text-white">
            વ્યંજન (ક થી જ્ઞ)
          </button>
          <button type="button" onclick="window.gujKeyboard.setTab('vowels')" id="kTabVowels" class="px-3 py-1 text-xs font-bold rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700">
            સ્વર & માત્રા
          </button>
          <button type="button" onclick="window.gujKeyboard.setTab('numbers')" id="kTabNumbers" class="px-3 py-1 text-xs font-bold rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700">
            ૧ ૨ ૩
          </button>
          <button type="button" onclick="window.gujKeyboard.close()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-red-700 text-white font-bold flex items-center justify-center transition-colors ml-2" title="બંધ કરો">
            ✕
          </button>
        </div>
      </div>

      <!-- Quick Honorifics Suffix Bar (Super useful for Gujarat names) -->
      <div class="px-3 py-1.5 bg-slate-900 border-b border-slate-800 flex items-center gap-2 overflow-x-auto text-xs">
        <span class="text-amber-400 font-bold whitespace-nowrap pl-1">ઝડપી અટક/સંબોધન:</span>
        <button type="button" onclick="window.gujKeyboard.insertText('ભાઈ')" class="px-3 py-1 bg-amber-600 hover:bg-amber-500 rounded-lg font-bold text-white shadow-sm">+ભાઈ</button>
        <button type="button" onclick="window.gujKeyboard.insertText('બેન')" class="px-3 py-1 bg-amber-600 hover:bg-amber-500 rounded-lg font-bold text-white shadow-sm">+બેન</button>
        <button type="button" onclick="window.gujKeyboard.insertText('કુમાર')" class="px-3 py-1 bg-amber-600 hover:bg-amber-500 rounded-lg font-bold text-white shadow-sm">+કુમાર</button>
        <button type="button" onclick="window.gujKeyboard.insertText('ચંદ્ર')" class="px-3 py-1 bg-amber-600 hover:bg-amber-500 rounded-lg font-bold text-white shadow-sm">+ચંદ્ર</button>
        <button type="button" onclick="window.gujKeyboard.insertText('લાલ')" class="px-3 py-1 bg-amber-600 hover:bg-amber-500 rounded-lg font-bold text-white shadow-sm">+લાલ</button>
        <button type="button" onclick="window.gujKeyboard.insertText('કાંત')" class="px-3 py-1 bg-amber-600 hover:bg-amber-500 rounded-lg font-bold text-white shadow-sm">+કાંત</button>
        <button type="button" onclick="window.gujKeyboard.insertText('પટેલ')" class="px-3 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg font-bold text-slate-200">પટેલ</button>
        <button type="button" onclick="window.gujKeyboard.insertText('શાહ')" class="px-3 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg font-bold text-slate-200">શાહ</button>
        <button type="button" onclick="window.gujKeyboard.insertText('દેસાઈ')" class="px-3 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg font-bold text-slate-200">દેસાઈ</button>
        <button type="button" onclick="window.gujKeyboard.insertText('પરમાર')" class="px-3 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg font-bold text-slate-200">પરમાર</button>
      </div>

      <!-- Main Touch Keys Surface -->
      <div id="gujKeyboardKeysArea" class="p-3 max-h-64 sm:max-h-72 overflow-y-auto">
        <!-- Rendered based on active tab -->
      </div>

      <!-- Bottom Controls Bar -->
      <div class="px-3 py-2 bg-slate-950 border-t border-slate-800 flex items-center justify-between gap-3 text-sm">
        <button type="button" onclick="window.gujKeyboard.clearInput()" class="px-4 py-2.5 bg-red-900/80 hover:bg-red-800 text-red-200 rounded-xl font-bold flex items-center gap-1">
          <span>🗑️</span> <span class="hidden sm:inline">સાફ કરો (Clear)</span>
        </button>

        <button type="button" onclick="window.gujKeyboard.insertText(' ')" class="flex-grow py-3 bg-slate-800 hover:bg-slate-700 active:bg-blue-800 rounded-xl font-bold text-base shadow border border-slate-700 flex items-center justify-center gap-2">
          <span>␣</span> <span>સ્પેસ (Space)</span>
        </button>

        <button type="button" onclick="window.gujKeyboard.backspace()" class="px-5 py-2.5 bg-amber-700 hover:bg-amber-600 active:bg-amber-800 text-white rounded-xl font-bold flex items-center gap-1.5 shadow">
          <span>⌫</span> <span class="hidden sm:inline">બેકસ્પેસ</span>
        </button>

        <button type="button" onclick="window.gujKeyboard.close()" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white rounded-xl font-black flex items-center gap-1.5 shadow-lg">
          <span>✓</span> <span>પૂર્ણ (Done)</span>
        </button>
      </div>
    `;

    document.body.appendChild(wrapper);
    this.container = wrapper;
    this.renderKeys();
  }

  setTab(tab) {
    this.activeTab = tab;
    ['kTabConsonants', 'kTabVowels', 'kTabNumbers'].forEach(id => {
      const btn = document.getElementById(id);
      if (btn) {
        btn.classList.remove('bg-blue-700', 'text-white');
        btn.classList.add('bg-slate-800', 'text-slate-300');
      }
    });

    if (tab === 'consonants') {
      document.getElementById('kTabConsonants')?.classList.add('bg-blue-700', 'text-white');
    } else if (tab === 'vowels') {
      document.getElementById('kTabVowels')?.classList.add('bg-blue-700', 'text-white');
    } else if (tab === 'numbers') {
      document.getElementById('kTabNumbers')?.classList.add('bg-blue-700', 'text-white');
    }
    this.renderKeys();
  }

  renderKeys() {
    const area = document.getElementById('gujKeyboardKeysArea');
    if (!area) return;

    if (this.activeTab === 'consonants') {
      // Consonants + Primary Matras on the side
      const consonants = [
        ['ક', 'ખ', 'ગ', 'ઘ', 'ઙ', 'ચ', 'છ', 'જ', 'ઝ', 'ઞ'],
        ['ટ', 'ઠ', 'ડ', 'ઢ', 'ણ', 'ત', 'થ', 'દ', 'ધ', 'ન'],
        ['પ', 'ફ', 'બ', 'ભ', 'મ', 'ય', 'ર', 'લ', 'વ', 'શ'],
        ['ષ', 'સ', 'હ', 'ળ', 'ક્ષ', 'જ્ઞ', 'ત્ર', 'શ્ર']
      ];
      const matras = ['ા', 'િ', 'ી', 'ુ', 'ૂ', 'ૃ', 'ે', 'ૈ', 'ો', 'ૌ', 'ં', '્'];

      let html = '<div class="space-y-2">';

      // Consonant rows
      consonants.forEach(row => {
        html += '<div class="flex justify-center gap-1.5 sm:gap-2 flex-wrap">';
        row.forEach(char => {
          html += `<button type="button" onclick="window.gujKeyboard.insertText('${char}')" class="w-10 sm:w-12 h-11 sm:h-12 bg-slate-800 hover:bg-blue-700 active:bg-blue-900 rounded-xl text-lg sm:text-xl font-bold flex items-center justify-center border border-slate-700 shadow transition-transform active:scale-95">${char}</button>`;
        });
        html += '</div>';
      });

      // Quick Matras Row (Always accessible)
      html += '<div class="mt-2 pt-2 border-t border-slate-800 flex justify-center gap-1.5 sm:gap-2 flex-wrap">';
      matras.forEach(m => {
        const preview = (m === '્') ? 'હલંત ્' : `કા ${m}`;
        html += `<button type="button" onclick="window.gujKeyboard.insertText('${m}')" class="px-2.5 sm:px-3 h-11 bg-indigo-900/80 hover:bg-indigo-700 active:bg-indigo-950 text-amber-300 rounded-xl text-lg sm:text-xl font-bold flex items-center justify-center border border-indigo-700 shadow transition-transform active:scale-95" title="${m}">${m}</button>`;
      });
      html += '</div>';

      html += '</div>';
      area.innerHTML = html;

    } else if (this.activeTab === 'vowels') {
      const vowels = ['અ', 'આ', 'ઇ', 'ઈ', 'ઉ', 'ઊ', 'ઋ', 'એ', 'ઐ', 'ઓ', 'ઔ', 'અં', 'અઃ'];
      const matras = ['ા', 'િ', 'ી', 'ુ', 'ૂ', 'ૃ', 'ે', 'ૈ', 'ો', 'ૌ', 'ં', 'ઃ', '્'];

      let html = '<div class="space-y-4">';
      html += '<div><span class="text-xs text-amber-400 font-bold block mb-1.5">સ્વરો (Independent Vowels):</span><div class="flex justify-center gap-2 flex-wrap">';
      vowels.forEach(v => {
        html += `<button type="button" onclick="window.gujKeyboard.insertText('${v}')" class="w-12 h-12 bg-slate-800 hover:bg-blue-700 active:bg-blue-900 rounded-xl text-xl font-bold flex items-center justify-center border border-slate-700 shadow">${v}</button>`;
      });
      html += '</div></div>';

      html += '<div><span class="text-xs text-indigo-300 font-bold block mb-1.5">માત્રાઓ (Dependent Signs):</span><div class="flex justify-center gap-2 flex-wrap">';
      matras.forEach(m => {
        html += `<button type="button" onclick="window.gujKeyboard.insertText('${m}')" class="w-12 h-12 bg-indigo-900 hover:bg-indigo-700 active:bg-indigo-950 text-amber-300 rounded-xl text-2xl font-bold flex items-center justify-center border border-indigo-700 shadow">${m}</button>`;
      });
      html += '</div></div>';
      html += '</div>';

      area.innerHTML = html;

    } else if (this.activeTab === 'numbers') {
      const gujNums = ['૦', '૧', '૨', '૩', '૪', '૫', '૬', '૭', '૮', '૯'];
      const engNums = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

      let html = '<div class="space-y-3">';
      html += '<div><span class="text-xs text-amber-400 font-bold block mb-1">ગુજરાતી અંકો:</span><div class="flex justify-center gap-2 flex-wrap">';
      gujNums.forEach(n => {
        html += `<button type="button" onclick="window.gujKeyboard.insertText('${n}')" class="w-12 h-12 bg-slate-800 hover:bg-blue-700 rounded-xl text-xl font-bold flex items-center justify-center border border-slate-700 shadow">${n}</button>`;
      });
      html += '</div></div>';

      html += '<div><span class="text-xs text-slate-400 font-bold block mb-1">અંગ્રેજી અંકો:</span><div class="flex justify-center gap-2 flex-wrap">';
      engNums.forEach(n => {
        html += `<button type="button" onclick="window.gujKeyboard.insertText('${n}')" class="w-12 h-12 bg-slate-800 hover:bg-slate-700 rounded-xl text-xl font-bold flex items-center justify-center border border-slate-700 shadow">${n}</button>`;
      });
      html += '</div></div>';
      html += '</div>';

      area.innerHTML = html;
    }
  }

  attach(gujInputSelector, engInputSelector) {
    const input = document.querySelector(gujInputSelector);
    if (!input) return;

    this.activeInput = input;
    if (engInputSelector) {
      this.targetEnglishInput = document.querySelector(engInputSelector);
    }

    // Real-time synchronization when typing via physical keyboard
    input.addEventListener('input', () => {
      this.syncTransliteration();
    });

    // Provide keyboard launcher icon button next to input
    this.addLauncherButton(input);
  }

  addLauncherButton(input) {
    if (input.parentNode.querySelector('.guj-keyboard-trigger')) return;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'guj-keyboard-trigger mt-1.5 px-3 py-1.5 bg-blue-100 hover:bg-blue-200 text-blue-900 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 transition-colors border border-blue-300';
    btn.innerHTML = '<span>⌨️</span> <span>ગુજરાતી ટચ કીબોર્ડ ખોલો</span>';
    btn.onclick = () => {
      this.openFor(input);
    };

    input.parentNode.appendChild(btn);
  }

  openFor(input) {
    this.activeInput = input;
    this.isOpen = true;
    this.container.classList.remove('translate-y-full');
    this.container.classList.add('translate-y-0');
    input.focus();
  }

  close() {
    this.isOpen = false;
    this.container.classList.remove('translate-y-0');
    this.container.classList.add('translate-y-full');
  }

  insertText(char) {
    if (!this.activeInput) return;

    const el = this.activeInput;
    const start = el.selectionStart || el.value.length;
    const end = el.selectionEnd || el.value.length;
    const val = el.value;

    el.value = val.substring(0, start) + char + val.substring(end);
    el.selectionStart = el.selectionEnd = start + char.length;
    el.focus();

    this.syncTransliteration();
  }

  backspace() {
    if (!this.activeInput) return;

    const el = this.activeInput;
    const start = el.selectionStart;
    const end = el.selectionEnd;
    const val = el.value;

    if (start === end) {
      if (start > 0) {
        el.value = val.substring(0, start - 1) + val.substring(end);
        el.selectionStart = el.selectionEnd = start - 1;
      }
    } else {
      el.value = val.substring(0, start) + val.substring(end);
      el.selectionStart = el.selectionEnd = start;
    }
    el.focus();
    this.syncTransliteration();
  }

  clearInput() {
    if (!this.activeInput) return;
    this.activeInput.value = '';
    this.syncTransliteration();
    this.activeInput.focus();
  }

  syncTransliteration() {
    if (!this.activeInput || !this.targetEnglishInput) return;

    const gujText = this.activeInput.value;
    const engText = transliterateGujaratiToEnglish(gujText);

    this.targetEnglishInput.value = engText;

    // Visual pulse effect on English field so citizen notices automatic sync
    this.targetEnglishInput.classList.add('bg-emerald-50', 'border-emerald-500');
    setTimeout(() => {
      this.targetEnglishInput.classList.remove('bg-emerald-50', 'border-emerald-500');
    }, 400);
  }
}

// Global instance initialization on load
document.addEventListener('DOMContentLoaded', () => {
  window.gujKeyboard = new GujaratiVirtualKeyboard();

  // Automatically attach to citizen_name_gu and citizen_name_en in kiosk form
  window.gujKeyboard.attach('input[name="citizen_name_gu"]', 'input[name="citizen_name_en"]');
});
