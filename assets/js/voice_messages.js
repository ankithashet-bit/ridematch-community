/**
 * RideMatch - Voice Announcements Translations & Speech Engine
 * Multilingual browser SpeechSynthesis for Passenger & Driver events
 * Languages: English (en), Kannada (kn), Hindi (hi)
 */

const VOICE_MESSAGES = {
    en: {
        ride_requested: "Your ride request has been placed. Finding optimal driver.",
        ride_accepted: "Your driver {driver_name} has accepted your ride.",
        driver_arriving: "Your driver {driver_name} is arriving.",
        driver_arrived: "Your driver has arrived at the pickup location.",
        ride_started: "Your trip to {drop_text} has started.",
        ride_completed: "Your trip is completed. Total fare is {fare} rupees. Thank you for riding with RideMatch.",
        reassignment: "Your driver was unavailable, we are finding another driver for you.",
        ride_cancelled: "Your ride has been cancelled.",
        // Driver App Events (For future driver portal)
        new_request: "New ride request. Distance {distance} kilometres, fare {fare} rupees.",
        request_timeout: "Ride request timed out.",
        ride_cancelled_by_passenger: "The passenger has cancelled this ride request."
    },
    kn: {
        ride_requested: "ನಿಮ್ಮ ಸವಾರಿ ವಿನಂತಿಯನ್ನು ಸಲ್ಲಿಸಲಾಗಿದೆ. ಚಾಲಕರನ್ನು ಹುಡುಕಲಾಗುತ್ತಿದೆ.",
        ride_accepted: "ನಿಮ್ಮ ಚಾಲಕ {driver_name} ನಿಮ್ಮ ಸವಾರಿಯನ್ನು ಸ್ವೀಕರಿಸಿದ್ದಾರೆ.",
        driver_arriving: "ನಿಮ್ಮ ಚಾಲಕ {driver_name} ಬರುತ್ತಿದ್ದಾರೆ.",
        driver_arrived: "ನಿಮ್ಮ ಚಾಲಕರು ಪಿಕಪ್ ಸ್ಥಳಕ್ಕೆ ತಲುಪಿದ್ದಾರೆ.",
        ride_started: "ನಿಮ್ಮ ಪ್ರಯಾಣ ಪ್ರಾರಂಭವಾಗಿದೆ.",
        ride_completed: "ನಿಮ್ಮ ಪ್ರಯಾಣ ಪೂರ್ಣಗೊಂಡಿದೆ. ಒಟ್ಟು ಮೊತ್ತ {fare} ರೂಪಾಯಿಗಳು. ಧನ್ಯವಾದಗಳು.",
        reassignment: "ನಿಮ್ಮ ಚಾಲಕ ಲಭ್ಯವಿಲ್ಲ, ನಾವು ಇನ್ನೊಬ್ಬ ಚಾಲಕರನ್ನು ಹುಡುಕುತ್ತಿದ್ದೇವೆ.",
        ride_cancelled: "ನಿಮ್ಮ ಸವಾರಿ ರದ್ದುಗೊಂಡಿದೆ.",
        new_request: "ಹೊಸ ಸವಾರಿ ವಿನಂತಿ ಬಂದಿದೆ. ದೂರ {distance} ಕಿಲೋಮೀಟರ್, ದರ {fare} ರೂಪಾಯಿ.",
        request_timeout: "ಸವಾರಿ ವಿನಂತಿಯ ಸಮಯ ಮೀರಿದೆ.",
        ride_cancelled_by_passenger: "ಪ್ರಯಾಣಿಕರು ಸವಾರಿಯನ್ನು ರದ್ದುಗೊಳಿಸಿದ್ದಾರೆ."
    },
    hi: {
        ride_requested: "आपकी राइड का अनुरोध दर्ज कर लिया गया है। ड्राइवर खोजा जा रहा है।",
        ride_accepted: "आपके ड्राइवर {driver_name} ने आपकी राइड स्वीकार कर ली है।",
        driver_arriving: "आपके ड्राइवर {driver_name} आ रहे हैं।",
        driver_arrived: "आपके ड्राइवर पिकअप लोकेशन पर पहुंच चुके हैं।",
        ride_started: "आपकी यात्रा शुरू हो गई है।",
        ride_completed: "आपकी यात्रा पूरी हो गई है। कुल किराया {fare} रुपये है। राइडमैच चुनने के लिए धन्यवाद।",
        reassignment: "आपके ड्राइवर उपलब्ध नहीं थे, हम दूसरे ड्राइवर को ढूंढ रहे हैं।",
        ride_cancelled: "आपकी राइड रद्द कर दी गई है।",
        new_request: "नया राइड अनुरोध। दूरी {distance} किलोमीटर, किराया {fare} रुपये।",
        request_timeout: "राइड अनुरोध का समय समाप्त हो गया है।",
        ride_cancelled_by_passenger: "यात्री ने यह राइड रद्द कर दी है।"
    }
};

class VoiceEngine {
    constructor() {
        this.synth = window.speechSynthesis || null;
        this.currentLang = localStorage.getItem('ridematch_voice_lang') || 'en';
        this.isMuted = localStorage.getItem('ridematch_voice_muted') === 'true';
        this.voices = [];
        this.lastSpokenStatus = null;
        this.speechQueue = [];
        this.isSpeaking = false;

        if (this.synth) {
            // Load voices
            this.loadVoices();
            if (speechSynthesis.onvoiceschanged !== undefined) {
                speechSynthesis.onvoiceschanged = () => this.loadVoices();
            }
        }
    }

    loadVoices() {
        if (!this.synth) return;
        this.voices = this.synth.getVoices();
    }

    getLanguage() {
        return this.currentLang;
    }

    setLanguage(lang) {
        if (VOICE_MESSAGES[lang]) {
            this.currentLang = lang;
            localStorage.setItem('ridematch_voice_lang', lang);
        }
    }

    getMuted() {
        return this.isMuted;
    }

    setMuted(muted) {
        this.isMuted = Boolean(muted);
        localStorage.setItem('ridematch_voice_muted', this.isMuted ? 'true' : 'false');
        if (this.isMuted && this.synth) {
            this.synth.cancel();
            this.speechQueue = [];
        }
    }

    toggleMute() {
        this.setMuted(!this.isMuted);
        return this.isMuted;
    }

    speakEvent(eventKey, params = {}) {
        if (this.isMuted || !this.synth) {
            return;
        }

        const langDict = VOICE_MESSAGES[this.currentLang] || VOICE_MESSAGES['en'];
        let template = langDict[eventKey] || VOICE_MESSAGES['en'][eventKey];

        if (!template) {
            return;
        }

        // Replace placeholders
        let message = template;
        Object.keys(params).forEach(key => {
            message = message.replaceAll(`{${key}}`, params[key]);
        });

        this.enqueue(message, this.currentLang);
    }

    enqueue(text, langCode) {
        this.speechQueue.push({ text, lang: langCode });
        this.processQueue();
    }

    processQueue() {
        if (this.isSpeaking || this.speechQueue.length === 0 || !this.synth) {
            return;
        }

        const item = this.speechQueue.shift();
        this.isSpeaking = true;

        const utterance = new SpeechSynthesisUtterance(item.text);

        // Voice resolution
        const targetPrefix = item.lang.toLowerCase();
        let matchedVoice = this.voices.find(v => v.lang.toLowerCase().startsWith(targetPrefix));

        if (!matchedVoice && targetPrefix !== 'en') {
            // Fallback to English voice if device lacks Kannada/Hindi TTS pack
            matchedVoice = this.voices.find(v => v.lang.toLowerCase().startsWith('en'));
            if (typeof window.showVoiceNotice === 'function') {
                const langNames = { kn: 'Kannada', hi: 'Hindi' };
                window.showVoiceNotice(`${langNames[item.lang] || item.lang} voice pack is not installed on your OS/browser. Using default voice.`);
            }
        }

        if (matchedVoice) {
            utterance.voice = matchedVoice;
        }

        utterance.lang = matchedVoice ? matchedVoice.lang : (item.lang === 'kn' ? 'kn-IN' : (item.lang === 'hi' ? 'hi-IN' : 'en-US'));
        utterance.rate = 1.0;
        utterance.pitch = 1.0;

        utterance.onend = () => {
            this.isSpeaking = false;
            // Short pause between queued utterances
            setTimeout(() => this.processQueue(), 250);
        };

        utterance.onerror = (e) => {
            console.warn('SpeechSynthesis error:', e);
            this.isSpeaking = false;
            this.processQueue();
        };

        this.synth.speak(utterance);
    }
}

// Global instance
window.VoiceAnnouncer = new VoiceEngine();
