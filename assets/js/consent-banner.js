/**
 * ConvertyBot Cookie Consent Banner
 * GDPR/CCPA Compliant
 */

(function($) {
    'use strict';

    class ConsentBanner {
        constructor() {
            this.banner = null;
            this.settingsBtn = null;
            this.init();
        }

        init() {
            console.log('🍪 [ConsentBanner] Initializing...');

            this.banner = $('#convertybot-consent-banner');
            this.settingsBtn = $('#ai-consent-settings-btn');

            if (this.banner.length === 0) {
                console.log('🍪 [ConsentBanner] Banner not found, consent already given');
                return;
            }

            this.bindEvents();
            console.log('✅ [ConsentBanner] Initialized successfully');
        }

        bindEvents() {
            // Accept all button
            $('#ai-consent-accept').on('click', () => {
                console.log('✅ [ConsentBanner] User accepted all cookies');
                this.saveConsent({
                    essential: true,
                    functional: true,
                    analytics: true,
                    marketing: true,
                    personalization: true,
                    advertising: true
                });
            });

            // Reject non-essential button
            $('#ai-consent-reject').on('click', () => {
                console.log('❌ [ConsentBanner] User rejected non-essential cookies');
                this.saveConsent({
                    essential: true,
                    functional: false,
                    analytics: false,
                    marketing: false,
                    personalization: false,
                    advertising: false
                });
            });

            // Save custom preferences button
            $('#ai-consent-save').on('click', () => {
                console.log('💾 [ConsentBanner] User saving custom preferences');
                const preferences = {
                    essential: true, // Always true
                    functional: $('#consent-functional').is(':checked'),
                    analytics: $('#consent-analytics').is(':checked'),
                    marketing: $('#consent-marketing').is(':checked'),
                    personalization: $('#consent-personalization').is(':checked'),
                    advertising: false // Not shown in UI yet
                };
                console.log('📋 [ConsentBanner] Custom preferences:', preferences);
                this.saveConsent(preferences);
            });

            // Settings button (to re-open banner)
            this.settingsBtn.on('click', () => {
                console.log('⚙️ [ConsentBanner] Opening consent settings');
                this.showBanner();
            });

            // Close on overlay click (optional)
            $('.ai-consent-overlay').on('click', (e) => {
                if ($(e.target).hasClass('ai-consent-overlay')) {
                    console.log('ℹ️ [ConsentBanner] User clicked overlay, showing reject prompt');
                    // Don't close without action - prompt user to make a choice
                    this.showRejectPrompt();
                }
            });
        }

        saveConsent(preferences) {
            console.log('📤 [ConsentBanner] Sending consent to server...', preferences);

            $.ajax({
                url: convertyBotConsent.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_save_consent',
                    nonce: convertyBotConsent.nonce,
                    ...preferences
                },
                success: (response) => {
                    if (response.success) {
                        console.log('✅ [ConsentBanner] Consent saved successfully', response.data);
                        this.hideBanner();
                        this.notifyConsentChange(preferences);

                        // Show success message
                        this.showToast('Cookie preferences saved!', 'success');

                        // Reload page to apply consent changes
                        setTimeout(() => {
                            console.log('🔄 [ConsentBanner] Reloading page to apply consent...');
                            window.location.reload();
                        }, 1000);
                    } else {
                        console.error('❌ [ConsentBanner] Failed to save consent', response);
                        this.showToast('Failed to save preferences. Please try again.', 'error');
                    }
                },
                error: (xhr, status, error) => {
                    console.error('❌ [ConsentBanner] AJAX error:', error);
                    this.showToast('Network error. Please try again.', 'error');
                }
            });
        }

        showBanner() {
            console.log('👁️ [ConsentBanner] Showing banner');
            this.banner.removeClass('hidden').css('display', 'flex');
            $('body').css('overflow', 'hidden'); // Prevent scrolling
        }

        hideBanner() {
            console.log('🙈 [ConsentBanner] Hiding banner');
            this.banner.addClass('hidden');
            $('body').css('overflow', ''); // Restore scrolling
        }

        showRejectPrompt() {
            // Highlight the reject button
            const rejectBtn = $('#ai-consent-reject');
            rejectBtn.css({
                'animation': 'pulse 0.5s ease-in-out 3',
                'transform': 'scale(1.05)'
            });
            setTimeout(() => {
                rejectBtn.css({
                    'animation': '',
                    'transform': ''
                });
            }, 1500);
        }

        notifyConsentChange(preferences) {
            // Trigger custom event for other scripts to listen to
            const event = new CustomEvent('convertyBotConsentChanged', {
                detail: preferences
            });
            window.dispatchEvent(event);

            console.log('📢 [ConsentBanner] Consent change event dispatched', preferences);

            // Update global tracking SDK if available
            if (window.convertyBotTracker && window.convertyBotTracker.updateConsent) {
                const consentData = {
                    consentGiven: true,
                    consentDetails: preferences,
                    consentTimestamp: new Date().toISOString()
                };
                window.convertyBotTracker.updateConsent(consentData);
                console.log('✅ [ConsentBanner] Updated tracking SDK with new consent');
            }
        }

        showToast(message, type = 'info') {
            // Create toast element
            const toast = $('<div>')
                .addClass('ai-consent-toast ai-consent-toast-' + type)
                .text(message)
                .css({
                    'position': 'fixed',
                    'bottom': '80px',
                    'left': '50%',
                    'transform': 'translateX(-50%)',
                    'background': type === 'success' ? '#10b981' : '#ef4444',
                    'color': '#ffffff',
                    'padding': '12px 24px',
                    'border-radius': '8px',
                    'box-shadow': '0 4px 12px rgba(0, 0, 0, 0.15)',
                    'font-size': '14px',
                    'font-weight': '600',
                    'z-index': '1000000',
                    'animation': 'slideUpFade 0.3s ease-out'
                });

            $('body').append(toast);

            // Remove after 3 seconds
            setTimeout(() => {
                toast.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 3000);
        }
    }

    // Initialize when DOM is ready
    $(document).ready(function() {
        new ConsentBanner();
    });

    // Add animation keyframes
    $('<style>')
        .text(`
            @keyframes pulse {
                0%, 100% { opacity: 1; }
                50% { opacity: 0.7; }
            }
            @keyframes slideUpFade {
                from {
                    opacity: 0;
                    transform: translateX(-50%) translateY(20px);
                }
                to {
                    opacity: 1;
                    transform: translateX(-50%) translateY(0);
                }
            }
        `)
        .appendTo('head');

})(jQuery);
