/**
 * Guest ID Cookie Manager
 *
 * This script MUST load on ALL pages (including checkout) to ensure
 * the guest_id cookie is always available for PHP tracking.
 *
 * Loads BEFORE the main chatbot to guarantee cookie availability.
 */

(function() {
    'use strict';

    const GUEST_ID_KEY = 'convertybot_guest_id';
    const COOKIE_NAME = 'convertybot_guest_id';

    /**
     * Get guest ID from cookie
     */
    function getCookie(name) {
        const value = '; ' + document.cookie;
        const parts = value.split('; ' + name + '=');
        if (parts.length === 2) {
            return parts.pop().split(';').shift();
        }
        return null;
    }

    /**
     * Set cookie with proper flags
     */
    function setCookie(name, value, days) {
        const expiryDate = new Date();
        expiryDate.setTime(expiryDate.getTime() + (days * 24 * 60 * 60 * 1000));

        // Build cookie string with all necessary flags
        const isHttps = window.location.protocol === 'https:';
        const secureFlag = isHttps ? '; Secure' : '';

        const cookieString = name + '=' + value +
            '; expires=' + expiryDate.toUTCString() +
            '; path=/' +
            '; SameSite=Lax' +
            secureFlag;

        document.cookie = cookieString;

        // Verify cookie was set
        const verification = getCookie(name);
        return verification === value;
    }

    /**
     * Get or create guest ID
     */
    function ensureGuestId() {
        try {
            // Step 1: Try to get from cookie first (most reliable)
            let guestId = getCookie(COOKIE_NAME);

            if (guestId) {
                // Also sync to localStorage
                try {
                    localStorage.setItem(GUEST_ID_KEY, guestId);
                } catch (e) {
                    // Silent fail for localStorage
                }

                return guestId;
            }

            // Step 2: Try to get from localStorage
            try {
                guestId = localStorage.getItem(GUEST_ID_KEY);
                if (guestId) {
                    // Create cookie from localStorage value
                    setCookie(COOKIE_NAME, guestId, 365);
                    return guestId;
                }
            } catch (e) {
                // Silent fail for localStorage
            }

            // Step 3: Generate new guest ID
            guestId = 'guest_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);

            // Save to both cookie and localStorage
            setCookie(COOKIE_NAME, guestId, 365);

            try {
                localStorage.setItem(GUEST_ID_KEY, guestId);
            } catch (e) {
                // Silent fail for localStorage
            }

            return guestId;

        } catch (error) {
            // Return a session-based fallback
            return 'guest_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
        }
    }

    /**
     * Refresh cookie on page load
     * This ensures the cookie stays fresh and doesn't expire
     */
    function refreshCookie() {
        const guestId = ensureGuestId();

        // Double-check cookie exists
        const cookieValue = getCookie(COOKIE_NAME);
        if (cookieValue !== guestId) {
            setCookie(COOKIE_NAME, guestId, 365);
        }

        // Make guest ID globally available
        window.convertyBotGuestId = guestId;
    }

    // Execute immediately when script loads
    refreshCookie();

    // Also refresh on DOM ready (in case cookies were cleared)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refreshCookie);
    } else {
        // DOM already loaded
        refreshCookie();
    }

    // Refresh on visibility change (when user returns to tab)
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            refreshCookie();
        }
    });

})();
