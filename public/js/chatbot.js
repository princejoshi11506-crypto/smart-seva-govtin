/**
 * Smart Seva AI Assistance Chatbot Client (સ્માર્ટ સેવા AI)
 * Digital Government Services Assistant for Gujarat Kiosk & Portal
 * Multilingual (Gujarati, Hindi, English), Voice STT/TTS, Real API & Kiosk Actions
 */

(function () {
  'use strict';

  // State Management
  const ChatbotState = {
    isOpen: false,
    isMinimized: false,
    isFullscreen: false,
    currentLang: 'gu', // 'gu', 'hi', 'en'
    isListening: false,
    isSpeaking: false,
    voiceMuted: false,
    history: [], // [{ role: 'user'|'assistant', text: string, timestamp: string }]
    speechRecognition: null,
    currentUtterance: null
  };

  // Localized UI Strings
  const ChatbotI18n = {
    gu: {
      assistantName: 'સ્માર્ટ સેવા AI',
      tagline: 'તમારી સમસ્યા, અમારું સ્માર્ટ સમાધાન',
      statusOnline: 'AI સહાયક ઉપલબ્ધ છે',
      welcomeMessage: 'નમસ્તે! હું સ્માર્ટ સેવા AI સહાયક છું. આપની સેવા માટે સદાય તત્પર. સરકારી સેવાઓ, દસ્તાવેજો અથવા અરજી સ્થિતિ અંગે તમે કોઈપણ પ્રશ્ન પૂછી શકો છો. હું તમને કેવી રીતે મદદ કરી શકું?',
      inputPlaceholder: 'તમારી સમસ્યા અથવા પ્રશ્ન અહીં લખો...',
      btnSend: 'મોકલો',
      btnClear: 'નવી વાતચીત',
      voiceStop: 'અવાજ બંધ કરો',
      listening: 'સાંભળી રહ્યા છીએ... કૃપા કરીને બોલો',
      micError: 'માઈક્રોફોન સુવિધા ઉપલબ્ધ નથી અથવા પરવાનગી નામંજૂર થઈ છે.',
      rateLimitError: 'ક્ષમા કરશો, થોડીવારમાં વધુ વિનંતીઓ થઈ ગઈ છે. કૃપા કરીને થોડીવાર પછી પ્રયાસ કરો.',
      serverError: 'AI સર્વર સાથે સંપર્ક થઈ શક્યો નથી. કૃપા કરીને ફરી પ્રયાસ કરો અથવા ટોલ-ફ્રી હેલ્પલાઇન 1800-233-5500 પર સંપર્ક કરો.',
      chips: [
        { label: 'આવકનો દાખલો કઢાવવો છે', query: 'મારે આવકનો દાખલો કઢાવવો છે.' },
        { label: 'અરજી સ્ટેટસ ચેક કરો', query: 'મારું અરજી સ્ટેટસ કેવી રીતે ચેક કરું?' },
        { label: 'કયા ડોક્યુમેન્ટ જોઈએ?', query: 'સેવાઓ માટે કયા ડોક્યુમેન્ટ અપલોડ કરવાના છે?' },
        { label: 'અરજી રિજેક્ટ થઈ ગઈ છે', query: 'મારી અરજી રિજેક્ટ થઈ ગઈ છે, હવે શું કરવું?' },
        { label: 'આયુષ્માન કાર્ડ અપડેટ', query: 'આયુષ્માન ભારત કાર્ડમાં સુધારો કરાવવો છે.' },
        { label: 'ઓપરેટર સાથે વાત કરો', query: 'મારે સરકારી અધિકારી અથવા ઓપરેટર સાથે વાત કરવી છે.' }
      ]
    },
    hi: {
      assistantName: 'स्मार्ट सेवा AI',
      tagline: 'आपकी समस्या, हमारा स्मार्ट समाधान',
      statusOnline: 'AI सहायक उपलब्ध है',
      welcomeMessage: 'नमस्ते! मैं स्मार्ट सेवा AI सहायक हूँ। सरकारी सेवाओं, दस्तावेजों या आवेदन स्थिति के संबंध में आप कोई भी प्रश्न पूछ सकते हैं। मैं आपकी क्या मदद कर सकता हूँ?',
      inputPlaceholder: 'अपनी समस्या या प्रश्न यहाँ लिखें...',
      btnSend: 'भेजें',
      btnClear: 'नई बातचीत',
      voiceStop: 'आवाज़ बंद करें',
      listening: 'सुन रहे हैं... कृपया बोलिए',
      micError: 'माइक्रोफोन सेवा उपलब्ध नहीं है या अनुमति अस्वीकृत की गई है।',
      rateLimitError: 'क्षमा करें, अनुरोध सीमा समाप्त हो गई है। कृपया कुछ देर बाद प्रयास करें।',
      serverError: 'AI सर्वर से संपर्क नहीं हो पाया। कृपया पुनः प्रयास करें या हेल्पलाइन 1800-233-5500 पर संपर्क करें।',
      chips: [
        { label: 'आय प्रमाण पत्र चाहिए', query: 'मुझे आय प्रमाण पत्र बनवाना है।' },
        { label: 'आवेदन स्थिति जांचें', query: 'मैं अपने आवेदन की स्थिति कैसे जांचूं?' },
        { label: 'कौन से दस्तावेज चाहिए?', query: 'आवेदन के लिए कौन से दस्तावेज अपलोड करने होंगे?' },
        { label: 'आवेदन खारिज हो गया', query: 'मेरा आवेदन रिजेक्ट हो गया है, अब क्या करूं?' },
        { label: 'आयुष्मान कार्ड अपडेट', query: 'आयुष्मान कार्ड में नाम या जन्मतिथि सुधारना है।' },
        { label: 'ऑपरेटर से बात करें', query: 'मुझे सरकारी अधिकारी या ऑपरेटर से बात करनी है।' }
      ]
    },
    en: {
      assistantName: 'Smart Seva AI',
      tagline: 'Your Problem, Our Smart Solution',
      statusOnline: 'AI Assistance Available',
      welcomeMessage: 'Hello! I am Smart Seva AI assistant. I can help you find government services, understand required documents, guide you through applications, and track application status. How may I help you today?',
      inputPlaceholder: 'Explain your question or problem here...',
      btnSend: 'Send',
      btnClear: 'Clear Chat',
      voiceStop: 'Stop Voice',
      listening: 'Listening... Please speak now',
      micError: 'Microphone is unavailable or permission was denied.',
      rateLimitError: 'Too many queries in a short time. Please wait a moment and try again.',
      serverError: 'Unable to reach the AI server. Please try again or call toll-free helpline 1800-233-5500.',
      chips: [
        { label: 'Income Certificate', query: 'I need an Income Certificate.' },
        { label: 'Track Application', query: 'How do I check my application status?' },
        { label: 'Required Documents', query: 'Which documents do I need to submit?' },
        { label: 'Application Rejected', query: 'My application got rejected, what should I do?' },
        { label: 'Ayushman Card Update', query: 'I want to update my Ayushman Bharat PM-JAY card.' },
        { label: 'Talk to Operator', query: 'I want to talk to a human operator or government officer.' }
      ]
    }
  };

  /**
   * Initialize Chatbot Widget
   */
  function initSmartSevaChatbot() {
    if (document.getElementById('smartAiLauncher')) return;

    // Detect language from page i18n if active
    if (window.currentLang && ['gu', 'hi', 'en'].includes(window.currentLang)) {
      ChatbotState.currentLang = window.currentLang;
    } else {
      const stored = localStorage.getItem('smart_seva_lang');
      if (stored && ['gu', 'hi', 'en'].includes(stored)) {
        ChatbotState.currentLang = stored;
      }
    }

    createChatbotDOMElements();
    setupEventListeners();
    initSpeechRecognition();
    restoreChatSession();

    // Check URL parameters for auto-open or inquiry
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('ai_open') === '1') {
      openChatPanel();
      const prompt = urlParams.get('ai_prompt');
      if (prompt) {
        sendMessage(prompt);
      }
    }
  }

  /**
   * Create HTML elements dynamically
   */
  function createChatbotDOMElements() {
    // 1. Floating Launcher
    const launcher = document.createElement('div');
    launcher.id = 'smartAiLauncher';
    launcher.className = 'smart-ai-launcher';
    launcher.setAttribute('role', 'button');
    launcher.setAttribute('tabindex', '0');
    launcher.setAttribute('aria-label', 'Open Smart Seva AI Assistant');
    launcher.innerHTML = `
      <div class="smart-ai-launcher-avatar">
        <div class="smart-ai-pulse-ring"></div>
        <span>🤖</span>
        <div class="smart-ai-launcher-status-dot"></div>
      </div>
      <div class="smart-ai-launcher-text">
        <span class="smart-ai-launcher-title" id="smartAiLauncherTitle">Smart Seva AI</span>
        <span class="smart-ai-launcher-subtitle" id="smartAiLauncherSubtitle">તમારી સમસ્યા, અમારું સમાધાન</span>
      </div>
    `;
    document.body.appendChild(launcher);

    // 2. Chat Panel
    const panel = document.createElement('div');
    panel.id = 'smartAiPanel';
    panel.className = 'smart-ai-panel closed';
    panel.innerHTML = `
      <!-- Header -->
      <div class="smart-ai-header">
        <div class="smart-ai-header-left">
          <div class="smart-ai-avatar" id="smartAiHeaderAvatar">
            <span>🤖</span>
          </div>
          <div class="smart-ai-header-info">
            <div class="smart-ai-name">
              <span id="smartAiHeaderName">Smart Seva AI</span>
              <span style="font-size:11px; background:#f59e0b; color:#78350f; padding:1px 6px; border-radius:4px; font-weight:800;">સરકારી AI</span>
            </div>
            <div class="smart-ai-tagline" id="smartAiHeaderTagline">તમારી સમસ્યા, અમારું સ્માર્ટ સમાધાન</div>
            <div class="smart-ai-status-row">
              <span class="smart-ai-status-light"></span>
              <span id="smartAiStatusText">AI સહાયક ઉપલબ્ધ છે</span>
            </div>
          </div>
        </div>
        <div class="smart-ai-header-actions">
          <button class="smart-ai-btn-icon" id="btnAiFullscreen" title="મોટી સ્ક્રીન (Fullscreen)">⛶</button>
          <button class="smart-ai-btn-icon" id="btnAiMinimize" title="મિનિમાઇઝ (Minimize)">—</button>
          <button class="smart-ai-btn-icon" id="btnAiClose" title="બંધ કરો (Close)">✕</button>
        </div>
      </div>

      <!-- Language & Controls Sub-bar -->
      <div class="smart-ai-lang-bar">
        <div class="smart-ai-lang-pills">
          <button class="smart-ai-lang-pill ${ChatbotState.currentLang === 'gu' ? 'active' : ''}" data-lang="gu">ગુજરાતી</button>
          <button class="smart-ai-lang-pill ${ChatbotState.currentLang === 'hi' ? 'active' : ''}" data-lang="hi">हिंदी</button>
          <button class="smart-ai-lang-pill ${ChatbotState.currentLang === 'en' ? 'active' : ''}" data-lang="en">English</button>
        </div>
        <div style="display:flex; align-items:center; gap:8px;">
          <button class="smart-ai-tts-mute-btn" id="btnAiVoiceToggle" title="સ્પીકર અવાજ ચાલુ/બંધ">
            <span id="aiVoiceIcon">🔊</span>
            <span id="aiVoiceLabel">અવાજ</span>
          </button>
          <button class="smart-ai-tts-mute-btn" id="btnAiClearChat" title="નવી વાતચીત શરૂ કરો">
            <span>🔄</span>
            <span id="aiClearLabel">નવી વાતચીત</span>
          </button>
        </div>
      </div>

      <!-- Voice Speaking Wave Banner (Visible when TTS speaking) -->
      <div class="smart-ai-voice-banner" id="smartAiVoiceBanner" style="display: none;">
        <div style="display:flex; align-items:center; gap:8px;">
          <div class="smart-ai-voice-wave">
            <div class="smart-ai-wave-bar"></div>
            <div class="smart-ai-wave-bar"></div>
            <div class="smart-ai-wave-bar"></div>
            <div class="smart-ai-wave-bar"></div>
          </div>
          <span>AI અવાજ સહાય સક્રિય છે...</span>
        </div>
        <button class="smart-ai-btn-stop-audio" id="btnAiStopAudio">અવાજ બંધ કરો ✕</button>
      </div>

      <!-- Messages Stream -->
      <div class="smart-ai-messages" id="smartAiMessages">
        <!-- Suggestions Carousel / Chips Box -->
        <div class="smart-ai-suggestions-box" id="smartAiSuggestionsBox">
          <div class="smart-ai-suggestions-title">
            <span>💡</span>
            <span id="smartAiSuggestionsTitleText">ઝડપી પ્રશ્નો (Quick Questions)</span>
          </div>
          <div class="smart-ai-chips-list" id="smartAiChipsContainer"></div>
        </div>
      </div>

      <!-- Input Footer -->
      <div class="smart-ai-footer">
        <div class="smart-ai-input-row">
          <button class="smart-ai-mic-btn" id="btnAiMic" title="બોલીને પ્રશ્ન પૂછો (Speech-to-Text)">
            🎙️
          </button>
          <input type="text" id="smartAiInput" class="smart-ai-input" placeholder="તમારી સમસ્યા અથવા પ્રશ્ન અહીં લખો..." autocomplete="off">
          <button class="smart-ai-send-btn" id="btnAiSend" title="મોકલો (Send)">
            ➤
          </button>
        </div>
        <div class="smart-ai-disclaimer">
          <span>🛡️</span>
          <span>સુરક્ષિત સરકારી AI. OTP કે પાસવર્ડ ક્યારેય કોઈ સાથે શેર કરશો નહીં.</span>
        </div>
      </div>
    `;
    document.body.appendChild(panel);

    updateLocalizedUI();
  }

  /**
   * Setup Event Listeners
   */
  function setupEventListeners() {
    const launcher = document.getElementById('smartAiLauncher');
    const panel = document.getElementById('smartAiPanel');
    const btnClose = document.getElementById('btnAiClose');
    const btnMinimize = document.getElementById('btnAiMinimize');
    const btnFullscreen = document.getElementById('btnAiFullscreen');
    const btnSend = document.getElementById('btnAiSend');
    const input = document.getElementById('smartAiInput');
    const btnMic = document.getElementById('btnAiMic');
    const btnVoiceToggle = document.getElementById('btnAiVoiceToggle');
    const btnClearChat = document.getElementById('btnAiClearChat');
    const btnStopAudio = document.getElementById('btnAiStopAudio');

    // Launcher open
    launcher.addEventListener('click', toggleChatPanel);

    // Header buttons
    btnClose.addEventListener('click', closeChatPanel);
    btnMinimize.addEventListener('click', toggleMinimize);
    btnFullscreen.addEventListener('click', toggleFullscreen);

    // Send on button click or Enter key
    btnSend.addEventListener('click', handleUserSubmit);
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        handleUserSubmit();
      }
    });

    // Voice & Mic controls
    btnMic.addEventListener('click', toggleSpeechRecognition);
    btnVoiceToggle.addEventListener('click', toggleVoiceMute);
    btnStopAudio.addEventListener('click', stopSpeaking);

    // Clear chat
    btnClearChat.addEventListener('click', clearChatSession);

    // Language pills
    document.querySelectorAll('.smart-ai-lang-pill').forEach(btn => {
      btn.addEventListener('click', (e) => {
        const lang = e.currentTarget.getAttribute('data-lang');
        setChatbotLanguage(lang);
      });
    });

    // Listen to global i18n change if available
    window.addEventListener('storage', (e) => {
      if (e.key === 'smart_seva_lang' && e.newValue) {
        setChatbotLanguage(e.newValue);
      }
    });
  }

  /**
   * Language Switcher
   */
  function setChatbotLanguage(lang) {
    if (!['gu', 'hi', 'en'].includes(lang)) return;
    ChatbotState.currentLang = lang;

    // Update active pill
    document.querySelectorAll('.smart-ai-lang-pill').forEach(pill => {
      pill.classList.toggle('active', pill.getAttribute('data-lang') === lang);
    });

    // If global i18n exists, synchronize language
    if (typeof window.applyLanguage === 'function' && window.currentLang !== lang) {
      window.currentLang = lang;
      localStorage.setItem('smart_seva_lang', lang);
      window.applyLanguage(lang);
    }

    updateLocalizedUI();
  }

  /**
   * Update Localized Strings in UI
   */
  function updateLocalizedUI() {
    const texts = ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu;

    document.getElementById('smartAiHeaderName').textContent = texts.assistantName;
    document.getElementById('smartAiLauncherTitle').textContent = texts.assistantName;
    document.getElementById('smartAiHeaderTagline').textContent = texts.tagline;
    document.getElementById('smartAiLauncherSubtitle').textContent = texts.tagline;
    document.getElementById('smartAiStatusText').textContent = texts.statusOnline;
    document.getElementById('smartAiInput').placeholder = texts.inputPlaceholder;
    document.getElementById('aiClearLabel').textContent = texts.btnClear;
    document.getElementById('btnAiStopAudio').textContent = `${texts.voiceStop} ✕`;

    // Render chips
    const chipsContainer = document.getElementById('smartAiChipsContainer');
    if (chipsContainer) {
      chipsContainer.innerHTML = '';
      texts.chips.forEach(chip => {
        const chipBtn = document.createElement('button');
        chipBtn.className = 'smart-ai-chip';
        chipBtn.innerHTML = `<span>💬</span> <span>${escapeHtml(chip.label)}</span>`;
        chipBtn.addEventListener('click', () => {
          sendMessage(chip.query);
        });
        chipsContainer.appendChild(chipBtn);
      });
    }

    // If chat is empty, insert welcome message
    const messagesContainer = document.getElementById('smartAiMessages');
    const existingAssistantMsgs = messagesContainer.querySelectorAll('.smart-ai-msg-assistant');
    if (existingAssistantMsgs.length === 0) {
      renderAssistantMessage(texts.welcomeMessage, [], false);
    }
  }

  /**
   * Panel Toggles
   */
  function toggleChatPanel() {
    if (ChatbotState.isOpen) {
      closeChatPanel();
    } else {
      openChatPanel();
    }
  }

  function openChatPanel() {
    const panel = document.getElementById('smartAiPanel');
    const launcher = document.getElementById('smartAiLauncher');
    panel.classList.remove('closed');
    launcher.classList.add('hidden');
    ChatbotState.isOpen = true;
    ChatbotState.isMinimized = false;
    panel.classList.remove('minimized');

    setTimeout(() => {
      document.getElementById('smartAiInput').focus();
      scrollMessagesToBottom();
    }, 200);
  }

  function closeChatPanel() {
    const panel = document.getElementById('smartAiPanel');
    const launcher = document.getElementById('smartAiLauncher');
    panel.classList.add('closed');
    panel.classList.remove('fullscreen');
    launcher.classList.remove('hidden');
    ChatbotState.isOpen = false;
    ChatbotState.isFullscreen = false;
    stopSpeaking();
  }

  function toggleMinimize() {
    const panel = document.getElementById('smartAiPanel');
    ChatbotState.isMinimized = !ChatbotState.isMinimized;
    panel.classList.toggle('minimized', ChatbotState.isMinimized);
  }

  function toggleFullscreen() {
    const panel = document.getElementById('smartAiPanel');
    ChatbotState.isFullscreen = !ChatbotState.isFullscreen;
    panel.classList.toggle('fullscreen', ChatbotState.isFullscreen);
    const btn = document.getElementById('btnAiFullscreen');
    btn.textContent = ChatbotState.isFullscreen ? '🗗' : '⛶';
  }

  /**
   * Resolve correct backend AI endpoint based on current page location
   */
  function getAiApiEndpoint() {
    const path = window.location.pathname;
    if (path.includes('/public/')) {
      const root = path.substring(0, path.indexOf('/public/'));
      return (root || '') + '/backend/api/ai-assistant.php';
    }
    return '/backend/api/ai-assistant.php';
  }

  /**
   * Handle User Submission
   */
  function handleUserSubmit() {
    if (ChatbotState.isSubmitting) return;
    const input = document.getElementById('smartAiInput');
    const query = input.value.trim();
    if (!query) return;

    input.value = '';
    sendMessage(query);
  }

  /**
   * Send Message to AI Backend
   */
  async function sendMessage(text) {
    if (!text || text.trim() === '') return;
    if (ChatbotState.isSubmitting) return;

    ChatbotState.isSubmitting = true;

    const input = document.getElementById('smartAiInput');
    const sendBtn = document.getElementById('btnAiSend');
    if (input) input.disabled = true;
    if (sendBtn) {
      sendBtn.disabled = true;
      sendBtn.innerHTML = '⏳';
    }

    // Render User Message in UI
    renderUserMessage(text);

    // Show Typing Indicator
    showTypingIndicator();

    try {
      const endpoint = getAiApiEndpoint();
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify({
          message: text,
          language: ChatbotState.currentLang,
          history: ChatbotState.history.slice(-8)
        })
      });

      removeTypingIndicator();

      let data = null;
      try {
        data = await response.json();
      } catch (jsonErr) {
        console.warn('Response was not JSON:', jsonErr);
      }

      if (!response.ok) {
        let errorMsg = null;
        if (data && data.error) {
          errorMsg = data.error;
        } else if (response.status === 429) {
          errorMsg = (ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu).rateLimitError;
        } else if (response.status === 503) {
          errorMsg = (data && data.error) || 'AI સેવા હાલમાં ઉપલબ્ધ નથી (Service Unavailable). કૃપા કરીને થોડીવાર પછી પ્રયાસ કરો.';
        } else {
          errorMsg = (data && data.error) || (ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu).serverError;
        }

        renderAssistantMessage(errorMsg, [], true);
        return;
      }

      if (data && (data.success || data.reply || (data.data && data.data.reply))) {
        const aiReply = data.reply || (data.data && data.data.reply) || 'માફ કરશો, જવાબ તૈયાર કરવામાં ક્ષતિ થઈ.';
        const actions = data.actions || (data.data && data.data.actions) || [];
        const detectedLang = data.detected_language || (data.data && data.data.detected_language);

        // Sync language pill if AI auto-detected a specific language
        if (detectedLang && ['gu', 'hi', 'en'].includes(detectedLang) && detectedLang !== ChatbotState.currentLang) {
          ChatbotState.currentLang = detectedLang;
          document.querySelectorAll('.smart-ai-lang-pill').forEach(pill => {
            pill.classList.toggle('active', pill.getAttribute('data-lang') === detectedLang);
          });
        }

        renderAssistantMessage(aiReply, actions, true);

        // Save into history
        ChatbotState.history.push({ role: 'user', text: text });
        ChatbotState.history.push({ role: 'assistant', text: aiReply });
        saveChatSession();

        // Trigger TTS voice if enabled
        if (!ChatbotState.voiceMuted) {
          speakResponse(aiReply, ChatbotState.currentLang);
        }
      } else {
        const err = (data && data.error) || (ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu).serverError;
        renderAssistantMessage(err, [], true);
      }
    } catch (err) {
      removeTypingIndicator();
      console.error('AI chat request failed:', err);
      const fallbackText = (ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu).serverError;
      renderAssistantMessage(fallbackText, [], true);
    } finally {
      ChatbotState.isSubmitting = false;
      if (input) {
        input.disabled = false;
        setTimeout(() => input.focus(), 100);
      }
      if (sendBtn) {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '➤';
      }
    }
  }

  /**
   * Render User Message
   */
  function renderUserMessage(text) {
    const messages = document.getElementById('smartAiMessages');
    const msgDiv = document.createElement('div');
    msgDiv.className = 'smart-ai-msg smart-ai-msg-user';
    msgDiv.innerHTML = `
      <div class="smart-ai-msg-avatar">👤</div>
      <div>
        <div class="smart-ai-msg-bubble">
          <div>${escapeHtml(text)}</div>
        </div>
        <span class="smart-ai-msg-time">${formatTime()}</span>
      </div>
    `;
    messages.appendChild(msgDiv);
    scrollMessagesToBottom();
  }

  /**
   * Render Assistant Message
   */
  function renderAssistantMessage(markdownText, actions = [], allowVoice = true) {
    const messages = document.getElementById('smartAiMessages');
    const msgDiv = document.createElement('div');
    msgDiv.className = 'smart-ai-msg smart-ai-msg-assistant';

    // Parse simple markdown
    const formattedHtml = formatMarkdown(markdownText);

    // Build Actions HTML
    let actionsHtml = '';
    if (actions && actions.length > 0) {
      actionsHtml = `
        <div class="smart-ai-action-buttons">
          ${actions.map((act, idx) => `
            <button class="smart-ai-action-btn ${act.style === 'primary' ? 'primary' : (act.style === 'success' ? 'success' : 'secondary')}"
                    data-action-type="${escapeHtml(act.type || '')}"
                    data-action-payload="${escapeHtml(JSON.stringify(act.payload || {}))}">
              <span>${escapeHtml(act.title || 'આગળ વધો')}</span>
            </button>
          `).join('')}
        </div>
      `;
    }

    msgDiv.innerHTML = `
      <div class="smart-ai-msg-avatar">🤖</div>
      <div style="flex:1;">
        <div class="smart-ai-msg-bubble">
          <div class="smart-ai-content">${formattedHtml}</div>
          ${actionsHtml}
        </div>
        <span class="smart-ai-msg-time">${formatTime()}</span>
      </div>
    `;

    // Attach click events to action buttons
    msgDiv.querySelectorAll('.smart-ai-action-btn').forEach(btn => {
      btn.addEventListener('click', (e) => {
        const type = btn.getAttribute('data-action-type');
        let payload = {};
        try {
          payload = JSON.parse(btn.getAttribute('data-action-payload') || '{}');
        } catch (_) {}
        handleActionClick(type, payload);
      });
    });

    messages.appendChild(msgDiv);
    scrollMessagesToBottom();
  }

  /**
   * Action Button Click Handler (Integrates directly into Kiosk & Portal)
   */
  function handleActionClick(actionType, payload) {
    switch (actionType) {
      case 'START_APPLICATION':
        if (payload.service_code) {
          // If already on index.html with selectService function
          if (typeof window.selectService === 'function' && Array.isArray(window.servicesData)) {
            const svc = window.servicesData.find(s => s.code === payload.service_code);
            if (svc) {
              window.selectService(svc);
              closeChatPanel();
              return;
            }
          }
          // Otherwise redirect to kiosk with service parameter
          window.location.href = `index.html?service=${encodeURIComponent(payload.service_code)}`;
        } else {
          window.location.href = 'index.html';
        }
        break;

      case 'TRACK_APPLICATION':
        const urn = payload.urn || '';
        // If already on track.html
        if (window.location.pathname.includes('track.html')) {
          const input = document.getElementById('trackQueryInput');
          if (input) {
            input.value = urn;
            if (typeof window.trackApplication === 'function') {
              window.trackApplication();
            }
          }
        } else {
          window.location.href = `track.html?query=${encodeURIComponent(urn)}`;
        }
        break;

      case 'VIEW_CHECKLIST':
        if (payload.service_code && typeof window.selectService === 'function' && Array.isArray(window.servicesData)) {
          const svc = window.servicesData.find(s => s.code === payload.service_code);
          if (svc) {
            window.selectService(svc);
            closeChatPanel();
            return;
          }
        }
        window.location.href = `index.html?service=${encodeURIComponent(payload.service_code || '')}`;
        break;

      case 'AYUSHMAN_SERVICES':
        const subService = payload.sub_service || '';
        window.location.href = `ayushman.html${subService ? '?service=' + encodeURIComponent(subService) : ''}`;
        break;

      case 'TALK_OPERATOR':
        alert('તાલુકા સેવા સદન સહાયતા કેન્દ્ર:\nટોલ-ફ્રી હેલ્પલાઇન: 1800-233-5500\nઓપરેટર ડેસ્ક રૂમ નં. ૪, સોમવાર થી શનિવાર (સવારે ૧૦:૩૦ થી સાંજે ૬:૧૦)');
        break;

      case 'CUSTOM_QUERY':
        if (payload.query) {
          sendMessage(payload.query);
        }
        break;

      default:
        console.warn('Unknown action type:', actionType);
    }
  }

  /**
   * Typing Indicator
   */
  function showTypingIndicator() {
    removeTypingIndicator();
    const messages = document.getElementById('smartAiMessages');
    const indicator = document.createElement('div');
    indicator.id = 'smartAiTypingIndicator';
    indicator.className = 'smart-ai-msg smart-ai-msg-assistant';
    indicator.innerHTML = `
      <div class="smart-ai-msg-avatar">🤖</div>
      <div class="smart-ai-msg-bubble smart-ai-typing">
        <div class="smart-ai-dot"></div>
        <div class="smart-ai-dot"></div>
        <div class="smart-ai-dot"></div>
      </div>
    `;
    messages.appendChild(indicator);
    scrollMessagesToBottom();
  }

  function removeTypingIndicator() {
    const indicator = document.getElementById('smartAiTypingIndicator');
    if (indicator) indicator.remove();
  }

  /**
   * Speech Recognition (Speech-to-Text)
   */
  function initSpeechRecognition() {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) return;

    try {
      const recognition = new SpeechRecognition();
      recognition.continuous = false;
      recognition.interimResults = false;

      recognition.onstart = () => {
        ChatbotState.isListening = true;
        const btnMic = document.getElementById('btnAiMic');
        btnMic.classList.add('listening');
        const input = document.getElementById('smartAiInput');
        input.placeholder = (ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu).listening;
      };

      recognition.onresult = (event) => {
        const transcript = event.results[0][0].transcript;
        const input = document.getElementById('smartAiInput');
        input.value = transcript;
        setTimeout(() => {
          handleUserSubmit();
        }, 300);
      };

      recognition.onerror = (event) => {
        console.warn('Speech recognition error:', event.error);
        stopSpeechRecognition();
      };

      recognition.onend = () => {
        stopSpeechRecognition();
      };

      ChatbotState.speechRecognition = recognition;
    } catch (e) {
      console.warn('Could not initialize SpeechRecognition:', e);
    }
  }

  function toggleSpeechRecognition() {
    if (!ChatbotState.speechRecognition) {
      alert((ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu).micError);
      return;
    }

    if (ChatbotState.isListening) {
      stopSpeechRecognition();
    } else {
      // Set recognition language
      const langMap = {
        gu: 'gu-IN',
        hi: 'hi-IN',
        en: 'en-IN'
      };
      ChatbotState.speechRecognition.lang = langMap[ChatbotState.currentLang] || 'gu-IN';
      try {
        ChatbotState.speechRecognition.start();
      } catch (err) {
        console.warn('Recognition start failed:', err);
      }
    }
  }

  function stopSpeechRecognition() {
    ChatbotState.isListening = false;
    const btnMic = document.getElementById('btnAiMic');
    if (btnMic) btnMic.classList.remove('listening');
    const input = document.getElementById('smartAiInput');
    if (input) {
      input.placeholder = (ChatbotI18n[ChatbotState.currentLang] || ChatbotI18n.gu).inputPlaceholder;
    }
    if (ChatbotState.speechRecognition) {
      try {
        ChatbotState.speechRecognition.stop();
      } catch (_) {}
    }
  }

  /**
   * Text-to-Speech (Voice Output)
   */
  function speakResponse(text, lang) {
    if (!('speechSynthesis' in window) || ChatbotState.voiceMuted) return;

    window.speechSynthesis.cancel();

    // Clean markdown characters for pleasant speech
    const cleanText = text
      .replace(/[*#_`>]/g, '')
      .replace(/\[([^\]]+)\]\([^)]+\)/g, '$1')
      .replace(/[🏛️🤖📋🔍🏥💡⚠️✓]/g, '')
      .trim();

    const langCode = lang === 'hi' ? 'hi-IN' : (lang === 'en' ? 'en-IN' : 'gu-IN');
    const utterance = new SpeechSynthesisUtterance(cleanText);
    utterance.lang = langCode;
    utterance.rate = 0.95;

    const voices = window.speechSynthesis.getVoices();
    const matched = voices.find(v => v.lang.startsWith(langCode.slice(0, 2)));
    if (matched) utterance.voice = matched;

    const avatar = document.getElementById('smartAiHeaderAvatar');
    const voiceBanner = document.getElementById('smartAiVoiceBanner');

    utterance.onstart = () => {
      ChatbotState.isSpeaking = true;
      if (avatar) avatar.classList.add('is-speaking');
      if (voiceBanner) voiceBanner.style.display = 'flex';
    };

    utterance.onend = () => {
      ChatbotState.isSpeaking = false;
      if (avatar) avatar.classList.remove('is-speaking');
      if (voiceBanner) voiceBanner.style.display = 'none';
    };

    utterance.onerror = () => {
      ChatbotState.isSpeaking = false;
      if (avatar) avatar.classList.remove('is-speaking');
      if (voiceBanner) voiceBanner.style.display = 'none';
    };

    ChatbotState.currentUtterance = utterance;
    window.speechSynthesis.speak(utterance);
  }

  function stopSpeaking() {
    if ('speechSynthesis' in window) {
      window.speechSynthesis.cancel();
    }
    ChatbotState.isSpeaking = false;
    const avatar = document.getElementById('smartAiHeaderAvatar');
    if (avatar) avatar.classList.remove('is-speaking');
    const voiceBanner = document.getElementById('smartAiVoiceBanner');
    if (voiceBanner) voiceBanner.style.display = 'none';
  }

  function toggleVoiceMute() {
    ChatbotState.voiceMuted = !ChatbotState.voiceMuted;
    const icon = document.getElementById('aiVoiceIcon');
    const label = document.getElementById('aiVoiceLabel');
    if (ChatbotState.voiceMuted) {
      stopSpeaking();
      icon.textContent = '🔇';
      label.textContent = 'શાંત';
    } else {
      icon.textContent = '🔊';
      label.textContent = 'અવાજ';
    }
  }

  /**
   * Session Storage & History
   */
  function saveChatSession() {
    try {
      sessionStorage.setItem('smart_seva_ai_history', JSON.stringify(ChatbotState.history));
    } catch (_) {}
  }

  function restoreChatSession() {
    try {
      const saved = sessionStorage.getItem('smart_seva_ai_history');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) {
          ChatbotState.history = parsed;
          parsed.forEach(msg => {
            if (msg.role === 'user') {
              renderUserMessage(msg.text);
            } else if (msg.role === 'assistant') {
              renderAssistantMessage(msg.text, [], false);
            }
          });
        }
      }
    } catch (_) {}
  }

  function clearChatSession() {
    ChatbotState.history = [];
    sessionStorage.removeItem('smart_seva_ai_history');
    stopSpeaking();
    const messages = document.getElementById('smartAiMessages');
    messages.innerHTML = `
      <div class="smart-ai-suggestions-box" id="smartAiSuggestionsBox">
        <div class="smart-ai-suggestions-title">
          <span>💡</span>
          <span id="smartAiSuggestionsTitleText">ઝડપી પ્રશ્નો (Quick Questions)</span>
        </div>
        <div class="smart-ai-chips-list" id="smartAiChipsContainer"></div>
      </div>
    `;
    updateLocalizedUI();
  }

  /**
   * Markdown Formatter Helper
   */
  function formatMarkdown(text) {
    if (!text) return '';
    let html = escapeHtml(text);

    // Bold
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');

    // Bullet points
    html = html.replace(/^\s*[-•]\s+(.+)$/gm, '<li>$1</li>');
    html = html.replace(/(<li>.*<\/li>)/gs, '<ul>$1</ul>');

    // Numbered lists
    html = html.replace(/^\s*(\d+)\.\s+(.+)$/gm, '<li>$2</li>');
    html = html.replace(/(<li>.*<\/li>)/gs, '<ol>$1</ol>');

    // Line breaks to paragraphs
    html = html.replace(/\n{2,}/g, '</p><p>');
    html = html.replace(/\n/g, '<br>');

    return `<p>${html}</p>`;
  }

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str || '';
    return div.innerHTML;
  }

  function formatTime() {
    const now = new Date();
    return now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  function scrollMessagesToBottom() {
    const messages = document.getElementById('smartAiMessages');
    if (messages) {
      messages.scrollTop = messages.scrollHeight;
    }
  }

  // Auto-boot on DOMContentLoaded
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSmartSevaChatbot);
  } else {
    initSmartSevaChatbot();
  }

  // Expose global controller
  window.SmartSevaChatbot = {
    open: openChatPanel,
    close: closeChatPanel,
    toggle: toggleChatPanel,
    sendMessage: sendMessage,
    setLanguage: setChatbotLanguage,
    clear: clearChatSession
  };
})();
