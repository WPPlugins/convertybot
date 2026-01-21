/**
 * Sound Manager for ConvertyBot Chatbot
 */
class AIChatbotSoundManager {
    constructor(options = {}) {
        this.enabled = options.soundEnabled !== false;
        this.volume = options.soundVolume || 0.5;
        this.sounds = {};
        this.init();
    }

    init() {
        if (!this.enabled) return;
        
        // Create sound files using Web Audio API
        this.createSounds();
    }

    createSounds() {
        // Create notification sound using Web Audio API
        this.sounds.notification = this.createTone(800, 0.1, 'sine');
        this.sounds.message = this.createTone(600, 0.1, 'sine');
        this.sounds.typing = this.createTone(400, 0.05, 'square');
        this.sounds.send = this.createTone(1000, 0.1, 'triangle');
        this.sounds.error = this.createTone(300, 0.2, 'sawtooth');
    }

    createTone(frequency, duration, type = 'sine') {
        return () => {
            if (!this.enabled) return;
            
            const audioContext = new (window.AudioContext || window.webkitAudioContext)();
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();

            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);

            oscillator.frequency.setValueAtTime(frequency, audioContext.currentTime);
            oscillator.type = type;

            gainNode.gain.setValueAtTime(0, audioContext.currentTime);
            gainNode.gain.linearRampToValueAtTime(this.volume * 0.1, audioContext.currentTime + 0.01);
            gainNode.gain.exponentialRampToValueAtTime(0.001, audioContext.currentTime + duration);

            oscillator.start(audioContext.currentTime);
            oscillator.stop(audioContext.currentTime + duration);
        };
    }

    play(soundName) {
        if (this.enabled && this.sounds[soundName]) {
            try {
                this.sounds[soundName]();
            } catch (error) {
                console.warn('Failed to play sound:', soundName, error);
            }
        }
    }

    setVolume(volume) {
        this.volume = Math.max(0, Math.min(1, volume));
    }

    toggleSound() {
        this.enabled = !this.enabled;
        return this.enabled;
    }
}

// Export for use in main frontend script
window.AIChatbotSoundManager = AIChatbotSoundManager;