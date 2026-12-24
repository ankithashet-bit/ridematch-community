/**
 * RideMatch - Ride Assistant Chatbot (Voice & Text)
 * Upgraded End-to-End Conversational Assistant
 *
 * Capabilities:
 * - Never silent: < 1s typing indicator, 8s timeout with Retry button & error logging
 * - Shared RideActions module: Bi-directional sync with booking page & map
 * - Multi-lingual (English, Kannada, Hindi) with STT & TTS
 * - One-sentence multi-slot booking parser
 * - Interactive in-chat Fare Cards (Bike, Auto, Cab, SUV with live surge)
 * - In-chat Simulated UPI Payment Sheet (GPay, PhonePe, Paytm, Custom ID)
 * - Live Ride Tracking, Driver Contact, Cancellation, Trip Sharing & SOS
 * - Elderly Mode (larger typography, 0.8x speech rate, hands-free auto-listening)
 */

(function () {
    'use strict';

    let chatbotState = {
        step: 'idle',
        pickup: null,
        destination: null,
        vehicle_type: 'cab',
        women_only: false,
        is_pooled: false,
        payment_method: 'Cash',
        payment_status: 'pending',
        payment_ref: null,
        fare_cards: null
    };

    let currentLang = localStorage.getItem('ridematch_chat_lang') || 'en';
    let isElderlyMode = localStorage.getItem('ridematch_elderly_mode') === 'true';
    let isMuted = localStorage.getItem('ridematch_chat_muted') === 'true';
    let isListening = false;
    let recognition = null;
    let lastSentMessage = '';
    let lastSentAction = 'chat';

    // -------------------------------------------------------------------------
    // 1. Initialization on DOM Load
    // -------------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', () => {
        injectChatbotUI();
        initSpeechRecognition();
        initRideActionsSync();
        renderInitialGreeting();
    });

    function injectChatbotUI() {
        if (document.getElementById('global-chatbot-btn')) return;

        // Floating Trigger Button
        const btn = document.createElement('button');
        btn.id = 'global-chatbot-btn';
        btn.className = 'global-chatbot-btn';
        btn.setAttribute('aria-label', 'Open Ride Assistant');
        btn.innerHTML = `
            <div class="bot-icon-wrap"><i class="fa-solid fa-robot"></i></div>
            <span>Ride Assistant</span>
        `;
        document.body.appendChild(btn);

        // Slide-over Chatbot Panel
        const panel = document.createElement('div');
        panel.id = 'chatbot-panel';
        panel.className = `chatbot-panel ${isElderlyMode ? 'elderly-mode' : ''}`;
        panel.innerHTML = `
            <!-- Header -->
            <div class="chatbot-header">
                <div class="chatbot-header-title">
                    <i class="fa-solid fa-robot" style="color: var(--primary);"></i>
                    <span>Ride Assistant</span>
                    <span style="font-size: 0.65rem; background: #ecfdf5; color: #065f46; padding: 0.15rem 0.45rem; border-radius: 9999px; font-weight: 700; border: 1px solid #a7f3d0;">AI Online</span>
                </div>
                <div class="chatbot-header-actions">
                    <!-- Language Select -->
                    <select id="chat-lang-select" class="chatbot-lang-select" aria-label="Select language">
                        <option value="en" ${currentLang === 'en' ? 'selected' : ''}>English</option>
                        <option value="kn" ${currentLang === 'kn' ? 'selected' : ''}>ಕನ್ನಡ</option>
                        <option value="hi" ${currentLang === 'hi' ? 'selected' : ''}>हिन्दी</option>
                    </select>

                    <!-- Mute Toggle -->
                    <button type="button" id="chat-btn-mute" class="chatbot-btn-icon" title="${isMuted ? 'Unmute voice' : 'Mute voice'}">
                        <i class="fa-solid ${isMuted ? 'fa-volume-xmark' : 'fa-volume-high'}"></i>
                    </button>

                    <!-- Close Button -->
                    <button type="button" id="chat-btn-close" class="chatbot-btn-icon" title="Close Assistant">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <!-- Options Bar (Elderly Mode & Clear) -->
            <div class="chatbot-options-bar" style="display: flex; justify-content: space-between; align-items: center; padding: 0.4rem 0.85rem; background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: 0.75rem;">
                <label class="elderly-toggle-label" style="display: flex; align-items: center; gap: 0.4rem; cursor: pointer; color: #475569; font-weight: 600;">
                    <input type="checkbox" id="chat-chk-elderly" ${isElderlyMode ? 'checked' : ''}>
                    <span><i class="fa-solid fa-glasses"></i> Elderly Mode (Slow &amp; Large)</span>
                </label>
                <button type="button" id="chat-btn-clear" class="btn-text-link" style="color: #64748b; font-size: 0.725rem; background: none; border: none; cursor: pointer;">
                    <i class="fa-solid fa-trash-can"></i> Clear Chat
                </button>
            </div>

            <!-- Messages Area -->
            <div class="chatbot-messages" id="chat-messages-container" role="log" aria-live="polite">
                <!-- Messages appended dynamically -->
            </div>

            <!-- Quick Replies Chips Row -->
            <div class="chatbot-chips" id="chat-chips-container" style="padding: 0.4rem 0.75rem; display: flex; gap: 0.4rem; overflow-x: auto; white-space: nowrap; border-top: 1px solid #f1f5f9;">
                <!-- Chips injected here -->
            </div>

            <!-- Input Bar -->
            <form id="chat-input-form" class="chatbot-input-bar">
                <button type="button" id="chat-btn-mic" class="btn-mic-toggle" title="Speak message">
                    <i class="fa-solid fa-microphone"></i>
                </button>
                <input type="text" id="chat-input-text" class="chatbot-input" placeholder="Type a request (e.g. 'Mysore Palace to Station by Auto')..." autocomplete="off">
                <button type="submit" id="chat-btn-send" class="btn-chat-send" title="Send message">
                    <i class="fa-solid fa-paper-plane"></i>
                </button>
            </form>
        `;
        document.body.appendChild(panel);

        // Event Listeners
        btn.addEventListener('click', toggleChatbotPanel);
        document.getElementById('chat-btn-close').addEventListener('click', toggleChatbotPanel);

        document.getElementById('chat-lang-select').addEventListener('change', (e) => {
            currentLang = e.target.value;
            localStorage.setItem('ridematch_chat_lang', currentLang);
            updateRecognitionLang();
            sendChatMessage('', 'greet');
        });

        document.getElementById('chat-btn-mute').addEventListener('click', () => {
            isMuted = !isMuted;
            localStorage.setItem('ridematch_chat_muted', isMuted);
            const icon = document.querySelector('#chat-btn-mute i');
            if (isMuted) {
                icon.className = 'fa-solid fa-volume-xmark';
                window.speechSynthesis?.cancel();
            } else {
                icon.className = 'fa-solid fa-volume-high';
            }
        });

        document.getElementById('chat-chk-elderly').addEventListener('change', (e) => {
            isElderlyMode = e.target.checked;
            localStorage.setItem('ridematch_elderly_mode', isElderlyMode);
            panel.classList.toggle('elderly-mode', isElderlyMode);
            showToast(isElderlyMode ? 'Elderly Mode activated: larger font, slower speech.' : 'Elderly Mode deactivated.', 'info');
        });

        document.getElementById('chat-btn-clear').addEventListener('click', () => {
            sendChatMessage('', 'clear_history');
        });

        document.getElementById('chat-input-form').addEventListener('submit', (e) => {
            e.preventDefault();
            const textInput = document.getElementById('chat-input-text');
            const msg = textInput.value.trim();
            if (!msg) return;
            textInput.value = '';
            appendMessage('user', msg);
            sendChatMessage(msg, 'chat');
        });

        document.getElementById('chat-btn-mic').addEventListener('click', toggleSpeechRecognition);
    }

    function toggleChatbotPanel() {
        const panel = document.getElementById('chatbot-panel');
        if (!panel) return;
        const isActive = panel.classList.toggle('active');
        if (isActive) {
            document.getElementById('chat-input-text')?.focus();
            scrollToBottom();
        } else {
            window.speechSynthesis?.cancel();
            if (isListening && recognition) recognition.stop();
        }
    }

    // -------------------------------------------------------------------------
    // 2. Synchronize with Shared RideActions Module
    // -------------------------------------------------------------------------
    function initRideActionsSync() {
        if (!window.RideActions) return;

        window.RideActions.subscribe((pageState, changedKey) => {
            if (pageState.pickup)       chatbotState.pickup = pageState.pickup;
            if (pageState.destination)  chatbotState.destination = pageState.destination;
            if (pageState.vehicle_type) chatbotState.vehicle_type = pageState.vehicle_type;
            if (pageState.is_pooled !== undefined) chatbotState.is_pooled = pageState.is_pooled;
            if (pageState.women_only !== undefined) chatbotState.women_only = pageState.women_only;
            if (pageState.payment_method) chatbotState.payment_method = pageState.payment_method;
            if (pageState.payment_status) chatbotState.payment_status = pageState.payment_status;
            if (pageState.payment_ref) chatbotState.payment_ref = pageState.payment_ref;
        });
    }

    // -------------------------------------------------------------------------
    // 3. Communications & Robust Fail-Loud Fetching (8s Timeout)
    // -------------------------------------------------------------------------
    async function sendChatMessage(messageText, action = 'chat') {
        lastSentMessage = messageText;
        lastSentAction = action;

        // Guarantee instant feedback: typing indicator displayed within 1 second
        showTypingIndicator();

        const baseUrl = typeof BASE_URL !== 'undefined' ? BASE_URL : '';
        const endpoint = `${baseUrl}/api/chatbot.php`;
        const csrf = document.getElementById('csrf_token')?.value || (typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '');

        const payload = {
            action: action,
            message: messageText,
            lang: currentLang,
            state: chatbotState,
            elderly_mode: isElderlyMode,
            csrf_token: csrf
        };

        // 8-second AbortController timeout (Requirement 0)
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 8000);

        try {
            const resp = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify(payload),
                signal: controller.signal
            });
            clearTimeout(timeoutId);

            const data = await resp.json();
            hideTypingIndicator();

            if (data.success && data.data) {
                const res = data.data;
                chatbotState = res.state || chatbotState;

                if (res.reply) {
                    appendMessage('bot', res.reply);
                }

                if (res.speak_text && !isMuted) {
                    speakText(res.speak_text, currentLang);
                }

                if (res.quick_replies && Array.isArray(res.quick_replies)) {
                    renderQuickChips(res.quick_replies);
                }

                if (res.actions && Array.isArray(res.actions)) {
                    res.actions.forEach(executeWhitelistedAction);
                }
            } else {
                appendErrorWithRetry(data.error || "I couldn't process that. Tap to retry.");
            }
        } catch (err) {
            clearTimeout(timeoutId);
            hideTypingIndicator();
            console.error('Chatbot request error:', err);
            appendErrorWithRetry("I couldn't reach the server. Tap to retry.");
        }
    }

    function appendErrorWithRetry(msg) {
        const container = document.getElementById('chat-messages-container');
        if (!container) return;

        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble bot-bubble error-bubble';
        bubble.style.cssText = 'background: #fef2f2; border: 1.5px solid #fecaca; color: #991b1b; padding: 0.75rem 1rem; border-radius: 12px; margin-bottom: 0.6rem; font-size: 0.85rem;';
        bubble.innerHTML = `
            <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.35rem;">
                <i class="fa-solid fa-triangle-exclamation" style="color: #ef4444;"></i>
                <strong>Connection Alert</strong>
            </div>
            <div>${msg}</div>
            <div style="margin-top: 0.5rem;">
                <button type="button" class="btn-retry-chat" style="background: #ef4444; color: #fff; border: none; padding: 0.35rem 0.75rem; border-radius: 6px; font-weight: 700; font-size: 0.75rem; cursor: pointer;">
                    <i class="fa-solid fa-rotate-right"></i> Retry
                </button>
            </div>
        `;

        bubble.querySelector('.btn-retry-chat').addEventListener('click', () => {
            bubble.remove();
            sendChatMessage(lastSentMessage, lastSentAction);
        });

        container.appendChild(bubble);
        scrollToBottom();
    }

    // -------------------------------------------------------------------------
    // 4. Whitelisted Actions Execution
    // -------------------------------------------------------------------------
    function executeWhitelistedAction(action) {
        if (!action || !action.type) return;

        switch (action.type) {
            case 'set_pickup':
                if (window.RideActions && action.payload) {
                    window.RideActions.setPickup(action.payload.lat, action.payload.lng, action.payload.name);
                }
                break;

            case 'set_destination':
                if (window.RideActions && action.payload) {
                    window.RideActions.setDestination(action.payload.lat, action.payload.lng, action.payload.name);
                }
                break;

            case 'set_vehicle':
                if (window.RideActions && action.payload) {
                    window.RideActions.setVehicle(action.payload.vehicle_type);
                }
                break;

            case 'fare_cards':
                if (action.payload) {
                    renderFareCardsInChat(action.payload);
                }
                break;

            case 'show_upi_sheet':
                if (action.payload) {
                    renderUpiPaymentSheet(action.payload);
                }
                break;

            case 'request_ride':
                if (window.RideActions) {
                    executeBookingRequest(action.payload);
                }
                break;

            case 'call_driver':
                if (action.payload?.phone) {
                    window.location.href = `tel:${action.payload.phone}`;
                }
                break;

            case 'ride_cancelled':
                if (typeof window.showToast === 'function') {
                    window.showToast('Ride cancelled via Assistant.', 'info');
                }
                break;

            case 'trigger_sos':
                if (typeof window.triggerEmergencyFromAssistant === 'function') {
                    window.triggerEmergencyFromAssistant(action.payload?.sos_type || 'medical');
                } else if (typeof window.triggerGlobalSOS === 'function') {
                    window.triggerGlobalSOS();
                }
                break;

            case 'clear_ui':
                const container = document.getElementById('chat-messages-container');
                if (container) container.innerHTML = '';
                renderInitialGreeting();
                break;
        }
    }

    async function executeBookingRequest(payload) {
        showTypingIndicator();
        try {
            const data = await window.RideActions.requestRide(payload);
            hideTypingIndicator();
            appendMessage('bot', `🎉 Driver matched! Vehicle: ${data.driver?.vehicle_model || 'Vehicle'} (${data.driver?.plate || 'KA-09'}). Redirecting to live tracking...`);
            setTimeout(() => {
                const baseUrl = typeof BASE_URL !== 'undefined' ? BASE_URL : '';
                window.location.href = data.redirect || `${baseUrl}/passenger/ride.php?id=${data.ride_id}`;
            }, 800);
        } catch (err) {
            hideTypingIndicator();
            appendErrorWithRetry(`Booking failed: ${err.message}`);
        }
    }

    // -------------------------------------------------------------------------
    // 5. In-Chat Interactive UI Components
    // -------------------------------------------------------------------------

    // 4-Tier Vehicle Fare Card in Chat
    function renderFareCardsInChat(cards) {
        const container = document.getElementById('chat-messages-container');
        if (!container) return;

        const cardWrap = document.createElement('div');
        cardWrap.className = 'chat-interactive-card';
        cardWrap.style.cssText = 'background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 0.75rem; margin-bottom: 0.75rem; box-shadow: 0 2px 4px rgba(0,0,0,0.04);';

        let html = `
            <div style="font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #475569; margin-bottom: 0.5rem; display: flex; justify-content: space-between;">
                <span><i class="fa-solid fa-car" style="color: var(--primary);"></i> Available Vehicles</span>
                <span>Tap to choose</span>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem;">
        `;

        const typeIcons = {
            bike: 'fa-motorcycle',
            auto: 'fa-taxi',
            cab: 'fa-car',
            suv: 'fa-van-shuttle'
        };

        for (const [key, c] of Object.entries(cards)) {
            html += `
                <div class="chat-vehicle-tile" data-vtype="${key}" style="border: 1px solid #cbd5e1; border-radius: 8px; padding: 0.5rem; cursor: pointer; transition: all 0.2s; background: #f8fafc; text-align: center;">
                    <div style="font-size: 1.1rem; color: #1e293b; margin-bottom: 0.2rem;"><i class="fa-solid ${typeIcons[key] || 'fa-car'}"></i></div>
                    <div style="font-weight: 800; font-size: 0.8rem; color: #0f172a;">${c.label}</div>
                    <div style="font-size: 0.95rem; font-weight: 800; color: #059669; margin: 0.15rem 0;">₹${parseFloat(c.fare).toFixed(2)}</div>
                    <div style="font-size: 0.675rem; color: #64748b;">~${c.eta_min}m away &bull; ${c.drivers} idle</div>
                </div>
            `;
        }
        html += `</div>`;
        cardWrap.innerHTML = html;

        cardWrap.querySelectorAll('.chat-vehicle-tile').forEach(tile => {
            tile.addEventListener('click', () => {
                const vt = tile.dataset.vtype;
                appendMessage('user', `Selected ${vt.toUpperCase()}`);
                sendChatMessage(vt, 'chat');
            });
        });

        container.appendChild(cardWrap);
        scrollToBottom();
    }

    // In-Chat Simulated UPI Payment Sheet
    function renderUpiPaymentSheet(payload) {
        const container = document.getElementById('chat-messages-container');
        if (!container) return;

        const sheet = document.createElement('div');
        sheet.className = 'chat-interactive-card upi-sheet';
        sheet.style.cssText = 'background: linear-gradient(135deg, #f0fdf4, #ecfdf5); border: 1.5px solid #a7f3d0; border-radius: 12px; padding: 0.85rem; margin-bottom: 0.75rem;';

        const amt = parseFloat(payload.amount).toFixed(2);

        sheet.innerHTML = `
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem;">
                <span style="font-size: 0.75rem; font-weight: 800; color: #065f46; text-transform: uppercase;">
                    <i class="fa-solid fa-qrcode" style="color: #10b981;"></i> Simulated UPI Payment
                </span>
                <span style="font-size: 0.65rem; background: #dcfce7; color: #166534; padding: 0.1rem 0.4rem; border-radius: 4px; font-weight: 700;">Demo Only</span>
            </div>
            <div style="font-size: 1.35rem; font-weight: 900; color: #065f46; margin-bottom: 0.5rem;">
                ₹${amt}
            </div>
            <div style="font-size: 0.75rem; color: #047857; margin-bottom: 0.6rem;">
                Select payment app or enter UPI VPA:
            </div>
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.4rem; margin-bottom: 0.6rem;">
                <button type="button" class="btn-upi-app" data-app="Google Pay" style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 0.4rem; font-size: 0.75rem; font-weight: 700; cursor: pointer;">
                    <i class="fa-brands fa-google-pay" style="color: #4285f4; font-size: 1.2rem;"></i><br>GPay
                </button>
                <button type="button" class="btn-upi-app" data-app="PhonePe" style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 0.4rem; font-size: 0.75rem; font-weight: 700; cursor: pointer;">
                    <i class="fa-solid fa-mobile-screen-button" style="color: #6739b7; font-size: 1.1rem;"></i><br>PhonePe
                </button>
                <button type="button" class="btn-upi-app" data-app="Paytm" style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 0.4rem; font-size: 0.75rem; font-weight: 700; cursor: pointer;">
                    <i class="fa-solid fa-wallet" style="color: #00b9f5; font-size: 1.1rem;"></i><br>Paytm
                </button>
            </div>
            <div style="display: flex; gap: 0.4rem; margin-bottom: 0.6rem;">
                <input type="text" id="upi-vpa-input" value="passenger@upi" style="flex: 1; border: 1px solid #cbd5e1; border-radius: 6px; padding: 0.35rem 0.5rem; font-size: 0.775rem;">
            </div>
            <button type="button" id="btn-authorize-upi" style="width: 100%; background: #10b981; color: #ffffff; border: none; border-radius: 6px; padding: 0.55rem; font-weight: 800; font-size: 0.825rem; cursor: pointer;">
                <i class="fa-solid fa-lock"></i> Authorize Payment ₹${amt}
            </button>
            <div id="upi-spinner" style="display: none; text-align: center; padding: 0.5rem; color: #047857; font-size: 0.8rem; font-weight: 600;">
                <i class="fa-solid fa-spinner fa-spin"></i> Contacting UPI Gateway...
            </div>
        `;

        sheet.querySelectorAll('.btn-upi-app').forEach(b => {
            b.addEventListener('click', () => {
                const vpaInput = sheet.querySelector('#upi-vpa-input');
                if (vpaInput) vpaInput.value = `passenger@${b.dataset.app.toLowerCase().replace(/\s+/g, '')}`;
            });
        });

        const authBtn = sheet.querySelector('#btn-authorize-upi');
        const spinner = sheet.querySelector('#upi-spinner');

        authBtn.addEventListener('click', () => {
            authBtn.disabled = true;
            authBtn.style.display = 'none';
            spinner.style.display = 'block';

            setTimeout(() => {
                const txRef = 'UPI-MYSR-' + Math.random().toString(16).substr(2, 8).toUpperCase();
                chatbotState.payment_method = 'UPI';
                chatbotState.payment_status = 'paid';
                chatbotState.payment_ref = txRef;

                if (window.RideActions) {
                    window.RideActions.setPayment('UPI', 'paid', txRef);
                }

                sheet.innerHTML = `
                    <div style="text-align: center; padding: 0.5rem;">
                        <div style="width: 42px; height: 42px; border-radius: 50%; background: #10b981; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; margin: 0 auto 0.4rem auto;">
                            <i class="fa-solid fa-check"></i>
                        </div>
                        <div style="font-weight: 800; color: #065f46; font-size: 0.95rem;">Payment Successful</div>
                        <div style="font-size: 0.775rem; color: #047857; margin-top: 0.2rem;">Transaction Ref: <code>${txRef}</code></div>
                        <div style="font-size: 0.7rem; color: #64748b; margin-top: 0.25rem;">(Simulated, no real money moves)</div>
                    </div>
                `;

                // Proceed with confirmation
                sendChatMessage('UPI payment authorized', 'chat');
            }, 1500);
        });

        container.appendChild(sheet);
        scrollToBottom();
    }

    // -------------------------------------------------------------------------
    // 6. Speech Recognition (STT) & Synthesis (TTS)
    // -------------------------------------------------------------------------
    function initSpeechRecognition() {
        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SpeechRec) {
            const micBtn = document.getElementById('chat-btn-mic');
            if (micBtn) {
                micBtn.title = 'Speech recognition not supported in this browser';
                micBtn.style.opacity = '0.5';
            }
            return;
        }

        recognition = new SpeechRec();
        recognition.continuous = false;
        recognition.interimResults = false;
        updateRecognitionLang();

        recognition.onstart = () => {
            isListening = true;
            const micBtn = document.getElementById('chat-btn-mic');
            if (micBtn) {
                micBtn.classList.add('listening');
                micBtn.style.color = '#ef4444';
            }
        };

        recognition.onresult = (e) => {
            const text = e.results[0][0].transcript;
            if (text) {
                appendMessage('user', text);
                sendChatMessage(text, 'chat');
            }
        };

        recognition.onerror = (e) => {
            console.warn('Speech error:', e.error);
            isListening = false;
            resetMicBtn();
        };

        recognition.onend = () => {
            isListening = false;
            resetMicBtn();
        };
    }

    function updateRecognitionLang() {
        if (!recognition) return;
        const langMap = { en: 'en-IN', kn: 'kn-IN', hi: 'hi-IN' };
        recognition.lang = langMap[currentLang] || 'en-IN';
    }

    function toggleSpeechRecognition() {
        if (!recognition) {
            showToast('Voice typing is not supported by your browser. Please type your message.', 'warning');
            return;
        }
        if (isListening) {
            recognition.stop();
        } else {
            window.speechSynthesis?.cancel();
            try {
                recognition.start();
            } catch (err) {}
        }
    }

    function resetMicBtn() {
        const micBtn = document.getElementById('chat-btn-mic');
        if (micBtn) {
            micBtn.classList.remove('listening');
            micBtn.style.color = '';
        }
    }

    function speakText(text, lang) {
        if (isMuted || !('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();

        const cleanText = text.replace(/[•\*\#\_\~]/g, '').replace(/https?:\/\/\S+/g, 'link');
        const utterance = new SpeechSynthesisUtterance(cleanText);

        const langMap = { en: 'en-IN', kn: 'kn-IN', hi: 'hi-IN' };
        utterance.lang = langMap[lang] || 'en-IN';

        // Elderly mode: slower, clearer voice rate (Requirement 1)
        utterance.rate = isElderlyMode ? 0.8 : 1.0;
        utterance.pitch = 1.0;

        utterance.onend = () => {
            // Hands-free voice in elderly mode: listen again after speaking (Requirement 1)
            if (isElderlyMode && recognition && !isListening) {
                setTimeout(() => {
                    try { recognition.start(); } catch (e) {}
                }, 500);
            }
        };

        window.speechSynthesis.speak(utterance);
    }

    // -------------------------------------------------------------------------
    // 7. Message Rendering Helpers
    // -------------------------------------------------------------------------
    function appendMessage(sender, text) {
        const container = document.getElementById('chat-messages-container');
        if (!container) return;

        const bubble = document.createElement('div');
        bubble.className = `chat-bubble ${sender}-bubble`;
        bubble.style.cssText = sender === 'user'
            ? 'background: var(--primary); color: #fff; margin-left: auto; border-radius: 14px 14px 2px 14px; padding: 0.6rem 0.9rem; max-width: 82%; font-size: 0.85rem; margin-bottom: 0.5rem; word-break: break-word;'
            : 'background: #ffffff; color: #1e293b; margin-right: auto; border-radius: 14px 14px 14px 2px; padding: 0.65rem 0.95rem; max-width: 86%; font-size: 0.85rem; border: 1px solid #e2e8f0; margin-bottom: 0.5rem; box-shadow: 0 1px 2px rgba(0,0,0,0.04); white-space: pre-wrap; word-break: break-word;';

        bubble.textContent = text;
        container.appendChild(bubble);
        scrollToBottom();
    }

    function renderQuickChips(chips) {
        const container = document.getElementById('chat-chips-container');
        if (!container) return;
        container.innerHTML = '';

        chips.forEach(chipText => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'chat-chip';
            chip.style.cssText = 'background: #ffffff; border: 1px solid #cbd5e1; color: #334155; font-size: 0.75rem; font-weight: 600; padding: 0.3rem 0.65rem; border-radius: 9999px; cursor: pointer; transition: all 0.2s; white-space: nowrap;';
            chip.textContent = chipText;

            chip.addEventListener('click', () => {
                appendMessage('user', chipText);
                sendChatMessage(chipText, 'chat');
            });

            container.appendChild(chip);
        });
    }

    function showTypingIndicator() {
        hideTypingIndicator();
        const container = document.getElementById('chat-messages-container');
        if (!container) return;

        const ind = document.createElement('div');
        ind.id = 'chat-typing-indicator';
        ind.className = 'chat-bubble bot-bubble typing-bubble';
        ind.style.cssText = 'background: #f1f5f9; color: #64748b; font-size: 0.775rem; padding: 0.4rem 0.75rem; border-radius: 12px; margin-bottom: 0.4rem; display: inline-flex; align-items: center; gap: 0.35rem;';
        ind.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Assistant is typing...`;
        container.appendChild(ind);
        scrollToBottom();
    }

    function hideTypingIndicator() {
        const ind = document.getElementById('chat-typing-indicator');
        if (ind) ind.remove();
    }

    function scrollToBottom() {
        const container = document.getElementById('chat-messages-container');
        if (container) {
            container.scrollTop = container.scrollHeight;
        }
    }

    function renderInitialGreeting() {
        const greetings = {
            en: 'Hello! I am your Ride Assistant. Tell me where you would like to go (e.g. "Take me from Mysore Palace to Railway Station by Auto"), or pick an action below.',
            kn: 'ನಮಸ್ಕಾರ! ನಾನು ನಿಮ್ಮ ರೈಡ್ ಅಸಿಸ್ಟೆಂಟ್. ನೀವು ಎಲ್ಲಿಗೆ ಹೋಗಬೇಕು ಎಂದು ತಿಳಿಸಿ (ಉದಾ: "ಮೈಸೂರು ಅರಮನೆಯಿಂದ ರೈಲ್ವೆ ನಿಲ್ದಾಣಕ್ಕೆ ಆಟೋ ಬುಕ್ ಮಾಡಿ"), ಅಥವಾ ಕೆಳಗಿನ ಆಯ್ಕೆ ಬಳಸಿ.',
            hi: 'नमस्ते! मैं आपका राइड असिस्टेंट हूँ। आप कहाँ जाना चाहते हैं, बताएं (जैसे "मैसूर पैलेस से रेलवे स्टेशन ऑटो से ले चलो"), या नीचे दिए विकल्प चुनें।'
        };

        const chips = {
            en: ['Book a Cab', 'Book an Auto', 'Where is my driver?', 'Show Past Rides', 'Help'],
            kn: ['ಕ್ಯಾಬ್ ಬುಕ್ ಮಾಡಿ', 'ಆಟೋ ಬುಕ್ ಮಾಡಿ', 'ನನ್ನ ಸವಾರಿ ಎಲ್ಲಿದೆ?', 'ಹಿಂದಿನ ಸವಾರಿ', 'ಸಹಾಯ'],
            hi: ['कैब बुक करें', 'ऑटो बुक करें', 'मेरी सवारी कहाँ है?', 'पिछली सवारी', 'मदद']
        };

        appendMessage('bot', greetings[currentLang] || greetings.en);
        renderQuickChips(chips[currentLang] || chips.en);
    }
})();
