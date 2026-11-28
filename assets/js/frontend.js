/**
 * ConvertyBot Chatbot - Frontend JavaScript
 */

(function($) {
    'use strict';

    // Track page load time for engagement tracking
    if (!window.pageLoadTime) {
        window.pageLoadTime = Date.now();
    }

    // Chat Manager Object
    window.ConvertyBotChat = {
        sessionId: null,
        guestId: null,
        isOpen: false,
        isTyping: false,
        messageQueue: [],
        messageHistory: [],
        sessionKey: null,
        _proactiveWelcomeMessage: null, // Contextual AI message from proactive engine (persists across pages)

        // Initialize the chat
        init: function() {
            // Check if config exists
            if (typeof convertyBotConfig === 'undefined') {
                return;
            }

            // One-shot legacy purge. The pre-2.4.0 builds wrote an encrypted
            // blob that decryptData silently failed on (UTF-8 edge cases),
            // causing the first-refresh-after-cold-start to wipe the chat
            // history. The new code uses plain JSON. If a visitor still has
            // the old blob in localStorage from before the upgrade,
            // JSON.parse will throw and we eagerly drop it on the FIRST
            // init after upgrade so the next save uses the new format from
            // a clean slate. The migration marker prevents this from
            // re-firing on every subsequent visit.
            try {
                if (!localStorage.getItem('convertybot_migrated_v240')) {
                    var stableKey = this.generateStableSessionKey
                        ? this.generateStableSessionKey()
                        : null;
                    if (stableKey) {
                        var legacyKey = 'convertybot_session_' + stableKey;
                        var legacyVal = localStorage.getItem(legacyKey);
                        if (legacyVal && legacyVal.length > 0) {
                            try {
                                JSON.parse(legacyVal);
                            } catch (parseErr) {
                                localStorage.removeItem(legacyKey);
                            }
                        }
                    }
                    localStorage.setItem('convertybot_migrated_v240', '1');
                }
            } catch (e) { /* localStorage unavailable — best-effort migration */ }

            // Load proactive welcome message from sessionStorage (set by proactive engine)
            try {
                this._proactiveWelcomeMessage = sessionStorage.getItem('convertybot_proactive_welcome') || null;
            } catch (e) { this._proactiveWelcomeMessage = null; }

            // Initialize persistent guest ID. Use global guest ID if available
            // (set by guest-id-cookie.js), otherwise generate one.
            if (window.convertyBotGuestId) {
                this.guestId = window.convertyBotGuestId;
            } else {
                this.guestId = this.getOrCreateGuestId();
            }

            // Generate stable session key
            this.sessionKey = 'convertybot_session_' + this.generateStableSessionKey();

            // v2.4.3 — adopt the survival-cookie sessionId BEFORE loadSession
            // runs. Previously, loadSession could fail (rare race / storage
            // eviction), createNewLocalSession would mint a brand-new
            // temp id, and the chat history that the backend had stored
            // under the cookie's sessionId became unreachable. Adopting the
            // cookie up front means even when localStorage is empty, the
            // server-side rehydration call below uses the canonical id and
            // the conversation comes back. The cookie was set by every
            // saveSession() in v2.3.3+, so any returning visitor has it.
            try {
                var sessionCookieMatch = document.cookie.match(/(?:^|;\s*)convertybot_session_id=([^;]+)/);
                if (sessionCookieMatch) {
                    this.sessionId = decodeURIComponent(sessionCookieMatch[1]);
                }
            } catch (e) { /* cookies unavailable */ }

            const hasExistingSession = this.loadSession();

            // Handle autoOpen setting
            if (convertyBotConfig.autoOpen) {
                $('#convertybot-widget').attr('data-chat-open', 'true');
                $('#convertybot-chat-button').addClass('convertybot-hidden').hide();
                $('#convertybot-chat-window').addClass('convertybot-visible').css('display', 'flex');
                this.isOpen = true;
            } else {
                $('#convertybot-chat-button').show();
            }

            // Show the widget
            $('#convertybot-widget').show();

            // V2: respect Powered-by branding flag from localized config
            this.applyBrandingPreference();

            // Start session (will only create backend session if no local session exists)
            this.startSession();

            // If no existing session was loaded, create a new local one
            if (!hasExistingSession && !this.sessionId) {
                this.createNewLocalSession();
            }

            // v2.4.0 — server-side rehydration ALWAYS runs on init (not just
            // when localStorage was empty). The chat backend persists every
            // message via ChatService → MongoDB; localStorage is just a
            // perf cache. If localStorage somehow lost the first exchange
            // (legacy encrypted-data migration failure, race between
            // multiple saveSession calls, browser eviction), the cookie
            // still has the canonical sessionId and the server still has
            // the history. Best-effort, async, idempotent.
            this.loadSessionFromServer();

            // Bind events
            this.bindEvents();

            // Auto-open: focus input after a short delay (chat is already open)
            if (convertyBotConfig.autoOpen) {
                setTimeout(() => {
                    $('#convertybot-message-input').focus();
                    this.trackEvent('chat_opened');
                }, 500);
            }

            // CRITICAL: Check if guest needs migration to logged-in user
            this.checkAndTriggerMigration();

            // Initialize proactive engagement engine (if available and not in legacy auto_open mode)
            if (window.ConvertyBotProactive && !convertyBotConfig.autoOpen) {
                window.ConvertyBotProactive.init();
            }
        },

        /**
         * ✅ CRITICAL: Check if logged-in user has guest data to migrate
         * This is a backup mechanism - primary migration happens on PHP login hooks
         */
        checkAndTriggerMigration: function() {
            // Only proceed if user is logged in
            if (!convertyBotConfig.isLoggedIn || !convertyBotConfig.userId) {
                return;
            }

            // Check if we have a guest ID cookie
            const guestId = this.getCookie('convertybot_guest_id');
            if (!guestId) {
                return;
            }

            // Check if migration was already done for this user
            const migrationKey = 'convertybot_migrated_' + convertyBotConfig.userId;
            if (localStorage.getItem(migrationKey) === guestId) {
                return;
            }

            // Trigger migration via AJAX
            $.ajax({
                url: convertyBotConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_migrate_guest_data',
                    nonce: convertyBotConfig.nonce,
                    migrationData: JSON.stringify({
                        guestId: guestId,
                        userId: convertyBotConfig.userId,
                        userEmail: convertyBotConfig.userEmail,
                        userName: convertyBotConfig.userName
                    })
                },
                success: (response) => {
                    if (response.success) {
                        // Mark migration as done
                        localStorage.setItem(migrationKey, guestId);
                        // Note: Backend MongoDB migration is handled by the PHP AJAX handler
                    } else {
                        console.error('Guest data migration failed:', response.data);
                    }
                },
                error: (xhr, status, error) => {
                    console.error('Guest data migration AJAX error:', error);
                }
            });
        },

        /**
         * Get cookie value by name
         */
        getCookie: function(name) {
            const value = '; ' + document.cookie;
            const parts = value.split('; ' + name + '=');
            if (parts.length === 2) {
                return parts.pop().split(';').shift();
            }
            return null;
        },
        
        // Start chat session
        startSession: function() {
            // Only start a new backend session if we don't have a local session
            if (!this.sessionId) {
                // ✅ FIX Bug 2: Include user info in session start
                const sessionData = {
                    action: 'convertybot_start_session',
                    nonce: convertyBotConfig.nonce
                };

                // Add logged-in user info if available
                if (convertyBotConfig.isLoggedIn && convertyBotConfig.userId) {
                    sessionData.user_id = convertyBotConfig.userId;
                    sessionData.user_email = convertyBotConfig.userEmail;
                    sessionData.user_name = convertyBotConfig.userName;
                    sessionData.is_logged_in = true;
                }

                $.ajax({
                    url: convertyBotConfig.ajaxUrl,
                    type: 'POST',
                    data: sessionData,
                    success: (response) => {
                        // v2.4.0 — only adopt the server-generated session_id
                        // when we don't already have one client-side. The
                        // previous version unconditionally overwrote
                        // this.sessionId with the PHP UUID even if a local
                        // session id had already been used to send the first
                        // user message. That created a split: the first
                        // exchange was persisted under the temp/local id on
                        // both client and backend, but every subsequent save
                        // (including this very callback's saveSession) wrote
                        // localStorage under the new PHP id — orphaning the
                        // first pair on every refresh because loadSession
                        // restored under the new id while the messages had
                        // been associated with the old one.
                        if (response.success && response.data && response.data.session_id && !this.sessionId) {
                            this.sessionId = response.data.session_id;
                            this.saveSession();
                        }
                    },
                    error: (xhr, status, error) => {
                        console.error('Failed to start chat session:', error);
                    }
                });
            }
        },
        
        // Bind UI events
        bindEvents: function() {
            // Open chat button
            $('#convertybot-chat-button').on('click', () => {
                this.toggleChat();
            });
            
            // Close button - use event delegation for reliability
            const self = this;
            $(document).on('click', '.convertybot-close', function(e) {
                e.preventDefault();
                e.stopPropagation();
                self.closeChat();
            });

            // Minimize button - use event delegation for reliability
            $(document).on('click', '.convertybot-minimize', function(e) {
                e.preventDefault();
                e.stopPropagation();
                self.closeChat();
            });
            
            // Send message form
            $('#convertybot-chat-form').on('submit', (e) => {
                e.preventDefault();
                this.sendMessage();
            });
            
            // Suggestion chips
            $(document).on('click', '.suggestion-chip', function() {
                const message = $(this).data('message');
                $('#convertybot-message-input').val(message);
                ConvertyBotChat.sendMessage();
            });
            
            // Product cards - handle both old and new formats (but not inline cards)
            $(document).on('click', '.product-card:not(.ai-product-card-inline)', function(e) {
                // Don't trigger if clicking on a link inside the card
                if ($(e.target).closest('a, button').length > 0) {
                    return;
                }
                
                const productUrl = $(this).data('url');
                if (productUrl) {
                    // Save session before navigation
                    ConvertyBotChat.saveSession();
                    window.location.href = productUrl; // Open in same page
                }
            });
            
            // Handle inline product links - now opens in new tab via target="_blank"
            $(document).on('click', '.product-inline-link', function(e) {
                // Don't prevent default - let the link open naturally with target="_blank"
                // Just stop propagation to prevent card click
                e.stopPropagation();

                const link = $(this);

                // Prevent double clicks
                if (link.hasClass('clicked')) {
                    e.preventDefault();
                    return false;
                }

                // Mark as clicked temporarily
                link.addClass('clicked');

                // Save session (non-blocking)
                ConvertyBotChat.saveSession();

                // Reset after 1 second
                setTimeout(() => {
                    link.removeClass('clicked');
                }, 1000);

                // Let the browser handle the link with target="_blank"
            });
            
            // v2.4.5 — "Add to cart" icon on product cards. The products window stops click
            // propagation (modal-content onclick), so it gets its own delegated handler.
            const onCartIcon = function(e) {
                e.preventDefault();
                e.stopPropagation();
                ConvertyBotChat.addToCart($(this));
            };
            $(document).on('click', '.cb-add-to-cart', onCartIcon);
            $('#modal-products-grid').on('click', '.cb-add-to-cart', onCartIcon);
            // Floating label on hover/focus, attached to <body> so no chat container can clip it.
            $(document).on('mouseenter focusin', '.cb-add-to-cart', function() { ConvertyBotChat.showCartTip($(this)); });
            $(document).on('mouseleave focusout', '.cb-add-to-cart', function() { ConvertyBotChat.hideCartTip(); });
            $('#convertybot-chat-messages, #convertybot-products-modal .modal-body').on('scroll', () => ConvertyBotChat.hideCartTip());

            // Handle "More Products" button
            $(document).on('click', '.ai-more-products-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();

                ConvertyBotChat.showAllProducts();
            });

            // Handle coupon copy button
            $(document).on('click', '.coupon-copy-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();

                const code = $(this).data('code');
                if (code) {
                    ConvertyBotChat.copyCouponCode(code);
                    ConvertyBotChat.trackEvent('coupon_copied', { code: code });
                }
            });

            // Handle modal product links - now opens in new tab via target="_blank"
            $(document).on('click', '.btn-view-product-modal', function(e) {
                // Don't prevent default - let the link open naturally with target="_blank"
                e.stopPropagation();

                const link = $(this);

                // Prevent double clicks
                if (link.hasClass('clicked')) {
                    e.preventDefault();
                    return false;
                }

                // Mark as clicked temporarily
                link.addClass('clicked');

                // Save session (non-blocking)
                ConvertyBotChat.saveSession();

                // Reset after 1 second
                setTimeout(() => {
                    link.removeClass('clicked');
                }, 1000);

                // Let the browser handle the link with target="_blank"
            });
            
            // Close modal when clicking outside
            $(document).on('click', '#convertybot-products-modal', function(e) {
                if (e.target === this) {
                    ConvertyBotChat.closeProductsModal();
                }
            });
            
            // Close modal with close button
            $(document).on('click', '.modal-close', function(e) {
                e.preventDefault();
                ConvertyBotChat.closeProductsModal();
            });
            
            // Enter key in input (Enter sends, Shift+Enter for new line)
            $('#convertybot-message-input').on('keypress', (e) => {
                if (e.which === 13 && !e.shiftKey) {
                    e.preventDefault();
                    this.sendMessage();
                }
            });

            // Auto-resize textarea
            $('#convertybot-message-input').on('input', function() {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 100) + 'px';
            });

            // Reset textarea height after sending
            $(document).on('convertybot:message-sent', function() {
                const textarea = document.getElementById('convertybot-message-input');
                if (textarea) {
                    textarea.style.height = 'auto';
                }
            });
        },
        
        // Toggle chat window
        toggleChat: function() {
            if (this.isOpen) {
                this.closeChat();
            } else {
                this.openChat();
            }
        },
        
        // Open chat window
        openChat: function() {
            const widget = $('#convertybot-widget');
            const chatWindow = $('#convertybot-chat-window');
            const chatButton = $('#convertybot-chat-button');

            // Set data attribute for CSS targeting
            widget.attr('data-chat-open', 'true');

            // Show chat window
            chatWindow.addClass('convertybot-visible').css('display', 'flex');

            // Hide button
            chatButton.addClass('convertybot-hidden').hide();

            this.isOpen = true;

            // Ensure welcome message is visible (safety net for cleared containers)
            if ($('#convertybot-chat-messages .convertybot-message').length === 0) {
                this._injectWelcomeMessage();
            }

            // Notify proactive engine
            if (window.ConvertyBotProactive) {
                window.ConvertyBotProactive.onChatOpened();
            }

            // Focus input
            setTimeout(() => {
                $('#convertybot-message-input').focus();
            }, 300);

            // Track event
            this.trackEvent('chat_opened');
        },

        // Close chat window
        closeChat: function() {
            const widget = $('#convertybot-widget');
            const chatWindow = $('#convertybot-chat-window');
            const chatButton = $('#convertybot-chat-button');

            // Remove data attribute
            widget.attr('data-chat-open', 'false');

            // Hide chat window
            chatWindow.removeClass('convertybot-visible').css('display', 'none');

            // Show button - clear ALL inline styles that might have been set by PHP auto_open
            chatButton.removeClass('convertybot-hidden')
                .css({
                    'display': '',
                    'visibility': '',
                    'opacity': '',
                    'width': '',
                    'height': '',
                    'position': '',
                    'left': '',
                    'overflow': '',
                    'pointer-events': ''
                })
                .show();

            this.isOpen = false;

            // Notify proactive engine
            if (window.ConvertyBotProactive) {
                window.ConvertyBotProactive.onChatClosed();
            }

            // Track event
            this.trackEvent('chat_closed');
        },
        
        // Send message
        sendMessage: function() {
            const input = $('#convertybot-message-input');
            const message = input.val().trim();
            
            if (!message) {
                return;
            }
            
            if (!this.sessionId) {
                console.error('No chat session available');
                this.startSession();
                return;
            }
            
            // Clear input and reset textarea height
            input.val('').focus();
            input[0].style.height = 'auto';
            $(document).trigger('convertybot:message-sent');

            // Clear proactive welcome — visitor is now engaged in real conversation
            this._proactiveWelcomeMessage = null;
            try { sessionStorage.removeItem('convertybot_proactive_welcome'); } catch (e) { /* silent */ }

            // Add user message to chat
            this.addMessage(message, 'user');
            
            // Show typing indicator
            this.showTyping();
            
            // Collect engagement data before sending
            const engagementData = this.collectEngagementData();

            // Send to backend
            // ✅ FIX: For logged-in users, use their userId, NOT guest_id
            const isLoggedIn = convertyBotConfig.isLoggedIn && convertyBotConfig.userId;
            const effectiveUserId = isLoggedIn ? convertyBotConfig.userId : this.guestId;

            $.ajax({
                url: convertyBotConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_chat',
                    nonce: convertyBotConfig.nonce,
                    session_id: this.sessionId,
                    // ✅ FIX: Only send guest_id for actual guests, not for logged-in users
                    guest_id: isLoggedIn ? null : this.guestId,
                    message: message,
                    // ✅ FIX: Use proper user identifier based on login status
                    userIdentifier: effectiveUserId,
                    effective_user_id: effectiveUserId,
                    userName: convertyBotConfig.userName || null,
                    userEmail: convertyBotConfig.userEmail || null,
                    context: {
                        currentUrl: window.location.href,
                        pageTitle: document.title,
                        shopUrl: convertyBotConfig.shopUrl,
                        shopName: convertyBotConfig.shopName,
                        // ✅ FIX: Add engagement data
                        ...engagementData,
                        // ✅ FIX: Add user info for session creation
                        user_data: isLoggedIn ? {
                            userId: convertyBotConfig.userId,
                            userName: convertyBotConfig.userName,
                            userEmail: convertyBotConfig.userEmail,
                            isLoggedIn: true
                        } : null
                    }
                },
                success: (response) => {
                    this.hideTyping();

                    if (response.success && response.data) {
                        // Add AI response
                        if (response.data.ai_response && response.data.ai_response.message) {
                            // Extract products FIRST before adding message
                            let products = null;
                            if (response.data.ai_response.products && response.data.ai_response.products.length > 0) {
                                products = response.data.ai_response.products;
                            } else if (response.data.ai_response.metadata && response.data.ai_response.metadata.products) {
                                products = response.data.ai_response.metadata.products;
                            }

                            // Extract coupons from response (check direct path first, then metadata)
                            let coupons = null;
                            if (response.data.ai_response.coupons && response.data.ai_response.coupons.length > 0) {
                                coupons = response.data.ai_response.coupons;
                            } else if (response.data.ai_response.metadata && response.data.ai_response.metadata.coupons && response.data.ai_response.metadata.coupons.length > 0) {
                                coupons = response.data.ai_response.metadata.coupons;
                            }

                            // Store products BEFORE adding message (critical for persistence)
                            if (products && products.length > 0) {
                                this.lastProductsData = products;
                                this.allProducts = products;
                            } else {
                                // Clear products if no products in this response
                                this.lastProductsData = null;
                            }

                            // Store coupons BEFORE adding message (for persistence like products)
                            if (coupons && coupons.length > 0) {
                                this.lastCouponsData = coupons;
                            } else {
                                this.lastCouponsData = null;
                            }

                            // Now add the message (it will save products AND coupons from lastProductsData/lastCouponsData)
                            this.addMessage(response.data.ai_response.message, 'bot');

                            // Show coupons inline if available (show BEFORE products for better visibility)
                            if (coupons) {
                                this.showCoupons(coupons);
                            }

                            // Show products inline if available
                            if (products) {
                                this.showProducts(products);
                            }

                            // Add suggestions if available
                            if (response.data.ai_response.metadata && response.data.ai_response.metadata.suggestions) {
                                this.addSuggestions(response.data.ai_response.metadata.suggestions);
                            }
                        }
                    } else {
                        this.addMessage('Sorry, I encountered an error. Please try again.', 'bot');
                    }
                },
                error: (xhr, status, error) => {
                    this.hideTyping();
                    console.error('Chat error:', error);

                    // V2: detect subscription_inactive (403) / quota_exceeded (429) and react.
                    var code = null;
                    var msg = null;
                    try {
                        if (xhr.responseJSON && xhr.responseJSON.data) {
                            code = xhr.responseJSON.data.code || null;
                            msg = xhr.responseJSON.data.message || null;
                        }
                    } catch (e) { /* no-op */ }

                    if (xhr.status === 403 || code === 'subscription_inactive') {
                        this.handleSubscriptionInactive();
                        return;
                    }
                    if (xhr.status === 429 || code === 'quota_exceeded') {
                        this.handleQuotaExceeded(msg);
                        return;
                    }

                    this.addMessage('Sorry, I\'m having trouble connecting. Please try again later.', 'bot');
                }
            });

            // Track event
            this.trackEvent('message_sent', { message: message });
        },

        /**
         * V2: Subscription inactive — hide the widget completely.
         * Triggered by 403 subscription_inactive from backend.
         */
        handleSubscriptionInactive: function() {
            try {
                $('#convertybot-widget').hide().attr('data-inactive', 'true');
                $('#convertybot-chat-button').hide();
                $('#convertybot-chat-window').hide();
                if (window.ConvertyBotProactive && typeof window.ConvertyBotProactive.stop === 'function') {
                    window.ConvertyBotProactive.stop();
                }
            } catch (e) { /* silent */ }
        },

        /**
         * V2: Quota exceeded — replace chat interface with a fallback message.
         * Triggered by 429 quota_exceeded from backend.
         */
        handleQuotaExceeded: function(backendMessage) {
            var email = (convertyBotConfig && convertyBotConfig.supportEmail) || 'support@example.com';
            var fallback = backendMessage
                || ("We're currently unavailable. Please email us at " + email + " and we'll get back to you shortly.");

            var $window = $('#convertybot-chat-window');
            if (!$window.length) { return; }

            // Remove input + products + typing to keep a static fallback panel
            $window.find('.convertybot-chat-input').hide();
            $window.find('.convertybot-products').hide();
            $window.find('.convertybot-typing').hide();
            $window.find('.convertybot-chat-messages').html(
                '<div class="convertybot-message bot convertybot-quota-fallback">'
                + '  <div class="message-content">'
                + '    <div class="message-bubble">' + this.escapeHtml(fallback)
                + '      <br><br><a href="mailto:' + this.escapeHtml(email) + '" class="convertybot-mailto-cta">' + this.escapeHtml(email) + '</a>'
                + '    </div>'
                + '  </div>'
                + '</div>'
            );
        },

        /**
         * V2: Honour `convertybot_branding` flag from localized config — hide the
         * "Powered by ConvertyBot" footer when the merchant has paid for branding removal.
         * The current widget template doesn't include a branding footer yet, but we
         * future-proof by hiding any node flagged `.convertybot-branding`.
         */
        applyBrandingPreference: function() {
            var branded = !convertyBotConfig || convertyBotConfig.convertybot_branding !== false;
            if (!branded) {
                $('.convertybot-branding, .convertybot-powered-by, [data-cb-branding]').hide();
            }
        },
        
        // Add message to chat
        addMessage: function(message, type) {
            const messagesContainer = $('#convertybot-chat-messages');
            const timestamp = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

            // v2.3.3 — use the merchant's custom bot avatar when set
            // (Configuration → Appearance → Custom branding). Plan-gated
            // server-side; will be empty for shops without custom_branding.
            const customAvatar = (window.convertyBotConfig && window.convertyBotConfig.customAvatarUrl) || '';
            const botAvatarHtml = customAvatar
                ? '<img src="' + customAvatar.replace(/"/g, '&quot;') + '" alt="" class="convertybot-msg-avatar-img">'
                : '<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.2"/><path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="currentColor"/></svg>';
            const userAvatarHtml = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M12 12C14.21 12 16 10.21 16 8C16 5.79 14.21 4 12 4C9.79 4 8 5.79 8 8C8 10.21 9.79 12 12 12ZM12 14C9.33 14 4 15.34 4 18V20H20V18C20 15.34 14.67 14 12 14Z" fill="currentColor"/></svg>';

            const messageHtml = `
                <div class="convertybot-message ${type}">
                    <div class="message-avatar">
                        ${type === 'bot' ? botAvatarHtml : userAvatarHtml}
                    </div>
                    <div class="message-content">
                        <div class="message-bubble">${type === 'bot' ? this.formatMarkdown(message) : this.escapeHtml(message)}</div>
                        ${convertyBotConfig.showTimestamps ? `<div class="message-time">${timestamp}</div>` : ''}
                    </div>
                </div>
            `;

            messagesContainer.append(messageHtml);

            // Add message to history and save session
            const historyItem = {
                content: this.sanitizeMessageContent(message),
                type: type,
                timestamp: timestamp,
                id: Date.now() + '_' + Math.random().toString(36).substr(2, 9)
            };

            // If this is a bot message, check if we have products to save with it
            if (type === 'bot' && this.lastProductsData && this.lastProductsData.length > 0) {
                historyItem.products = this.lastProductsData;
            }

            // ✅ FIX: Also save coupons with the message for restoration
            if (type === 'bot' && this.lastCouponsData && this.lastCouponsData.length > 0) {
                historyItem.coupons = this.lastCouponsData;
            }

            this.messageHistory.push(historyItem);
            this.saveSession();

            // Scroll behavior: for bot messages, scroll to the START of the message so user can read from beginning
            const lastAddedMessage = messagesContainer.find('.convertybot-message').last();
            if (type === 'bot' && lastAddedMessage.length) {
                // Scroll to the top of the new bot message
                const messageTop = lastAddedMessage[0].offsetTop - 10; // 10px padding
                messagesContainer.scrollTop(messageTop);
            } else {
                // For user messages, scroll to bottom as usual
                messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
            }
            
            // Play sound if enabled
            if (convertyBotConfig.soundEnabled && type === 'bot') {
                this.playSound();
            }
        },
        
        // Add suggestions
        addSuggestions: function(suggestions) {
            const messagesContainer = $('#convertybot-chat-messages');
            const lastMessage = messagesContainer.find('.convertybot-message.bot').last();
            
            if (lastMessage.length && suggestions && suggestions.length > 0) {
                let suggestionsHtml = '<div class="message-suggestions">';
                suggestions.forEach(suggestion => {
                    suggestionsHtml += `<button class="suggestion-chip" data-message="${this.escapeHtml(suggestion)}">${this.escapeHtml(suggestion)}</button>`;
                });
                suggestionsHtml += '</div>';
                
                lastMessage.find('.message-content').append(suggestionsHtml);
            }
        },
        
        // Store all products for modal
        allProducts: [],
        
        // Show products INSIDE the message bubble
        showProducts: function(products) {
            if (!products || products.length === 0) {
                return;
            }

            // Store all products for modal and for persistence
            this.allProducts = products;
            this.lastProductsData = products;

            // Find the latest bot message
            const lastBotMessage = $('.convertybot-message.bot').last();
            const messageBubble = lastBotMessage.find('.message-bubble');

            if (messageBubble.length === 0) {
                return;
            }

            // Show only first 3 products inline
            const displayProducts = products.slice(0, 3);
            
            // Create products HTML to insert INSIDE the message bubble
            let productsHtml = '<div class="ai-products-inline">';
            
            displayProducts.forEach(product => {
                productsHtml += `
                    <div class="ai-product-card-inline">
                        <div class="product-inline-content">
                            <div class="product-inline-header">
                                ${this.safeUrl(product.image) !== '#' ? `<img src="${this.escapeHtml(this.safeUrl(product.image))}" alt="${this.escapeHtml(product.name)}" class="product-inline-image" loading="lazy" />` : '<div class="product-inline-image no-image">📦</div>'}
                                <div class="product-inline-title">
                                    <h5>${this.escapeHtml(product.name)}</h5>
                                </div>
                            </div>
                            <div class="product-inline-details">
                                ${product.rating ? `
                                    <div class="product-inline-rating">
                                        <span class="stars">${'★'.repeat(Math.round(product.rating))}${'☆'.repeat(5 - Math.round(product.rating))}</span>
                                        ${product.reviewCount ? `<span class="reviews">(${this.escapeHtml(this.t('reviews', product.reviewCount))})</span>` : `<span class="reviews">(${this.escapeHtml(this.t('noReviews'))})</span>`}
                                    </div>
                                ` : `<div class="product-inline-rating"><span class="stars">★★★★☆</span><span class="reviews">(${this.escapeHtml(this.t('noReviews'))})</span></div>`}
                                ${this.stripTags(product.shortDescription || product.description) ? `<p class="product-inline-description">${this.escapeHtml(this.stripTags(product.shortDescription || product.description))}</p>` : ''}
                            </div>
                            <div class="product-inline-footer">
                                <div class="product-inline-price">${product.price_html ? this.sanitizePriceHtml(product.price_html) : this.escapeHtml(this.formatPrice(product.price))}</div>
                                <div class="cb-inline-actions">
                                    <a href="${this.escapeHtml(this.safeUrl(product.url))}" class="product-inline-link" target="_blank" rel="noopener noreferrer">${this.escapeHtml(this.t('viewProduct'))}</a>
                                    ${this.cartButtonHtml(product)}
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            // Add "See More Products" button if there are more than 3 products
            if (products.length > 3) {
                productsHtml += `
                    <div class="ai-more-products-section">
                        <button class="ai-more-products-btn" data-total="${products.length}">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M7 14l5-5 5 5z"/>
                            </svg>
                            ${this.escapeHtml(this.t('moreProducts', products.length - 3))}
                        </button>
                    </div>
                `;
            }
            
            productsHtml += '</div>';
            
            // Append products HTML INSIDE the message bubble
            messageBubble.append(productsHtml);
            messageBubble.find('[data-cb-options]').closest('.ai-product-card-inline').addClass('cb-has-options');
            this.refreshCartButtons(messageBubble);

            // Hide the separate products container
            $('#convertybot-products').hide();

            // Scroll to the START of the bot message so user can read from beginning
            const messagesContainer = $('#convertybot-chat-messages');
            const lastBotMsg = messagesContainer.find('.convertybot-message.bot').last();
            if (lastBotMsg.length) {
                const messageTop = lastBotMsg[0].offsetTop - 10; // 10px padding
                messagesContainer.scrollTop(messageTop);
            }
        },
        
        // Show all products in modal
        showAllProducts: function() {
            if (!this.allProducts || this.allProducts.length === 0) {
                return;
            }

            const modal = $('#convertybot-products-modal');
            const grid = $('#modal-products-grid');

            grid.empty();

            const initialDisplayCount = 8; // Show 8 products initially
            const totalProducts = this.allProducts.length;

            // Show products (initially 8, or all if less than 8)
            this.allProducts.forEach((product, index) => {
                const isHidden = index >= initialDisplayCount;
                const productHtml = `
                    <div class="modal-product-card ${isHidden ? 'hidden' : ''}" data-product-index="${index}">
                        ${this.safeUrl(product.image) !== '#' ? `<img src="${this.escapeHtml(this.safeUrl(product.image))}" alt="${this.escapeHtml(product.name)}" loading="lazy" />` : '<div class="no-image">📦</div>'}
                        <div class="product-info">
                            <h5>${this.escapeHtml(product.name)}</h5>
                            ${product.rating ? `
                                <div class="product-rating">
                                    <span class="stars">${'★'.repeat(Math.round(product.rating))}${'☆'.repeat(5 - Math.round(product.rating))}</span>
                                    <span class="reviews">(${this.escapeHtml(product.reviewCount ? this.t('reviews', product.reviewCount) : this.t('noReviews'))})</span>
                                </div>
                            ` : `<div class="product-rating"><span class="stars">★★★★☆</span> <span class="reviews">(${this.escapeHtml(this.t('noReviews'))})</span></div>`}
                            <div class="price">${product.price_html ? this.sanitizePriceHtml(product.price_html) : this.escapeHtml(this.formatPrice(product.price))}</div>
                            ${this.stripTags(product.shortDescription || product.description) ? `<div class="product-description">${this.escapeHtml(this.stripTags(product.shortDescription || product.description))}</div>` : ''}
                            <div class="product-actions">
                                <a href="${this.escapeHtml(this.safeUrl(product.url))}" target="_blank" rel="noopener noreferrer" class="btn-view-product-modal">
                                    ${this.escapeHtml(this.t('viewProduct'))}
                                </a>
                                ${this.cartButtonHtml(product)}
                            </div>
                        </div>
                    </div>
                `;
                grid.append(productHtml);
            });

            // Add "Show More" button if there are more than 8 products
            if (totalProducts > initialDisplayCount) {
                const remainingCount = totalProducts - initialDisplayCount;
                const showMoreBtn = `
                    <button class="ai-show-more-btn" id="ai-show-more-products">
                        ${this.escapeHtml(this.t('showMore', remainingCount))}
                    </button>
                `;
                grid.after(showMoreBtn);

                // Handle show more click
                $('#ai-show-more-products').off('click').on('click', function() {
                    $('.modal-product-card.hidden').removeClass('hidden');
                    $(this).remove();
                });
            }

            grid.find('[data-cb-options]').closest('.modal-product-card').addClass('cb-has-options');
            this.refreshCartButtons(grid);

            // Add class to body to dim chat widget
            $('body').addClass('ai-modal-open');

            modal.fadeIn(300);
        },

        // Close products modal
        closeProductsModal: function() {
            $('#convertybot-products-modal').fadeOut(300);
            // Remove class from body
            $('body').removeClass('ai-modal-open');
        },

        // Show coupons
        showCoupons: function(coupons) {
            if (!coupons || coupons.length === 0) {
                return;
            }

            // Find the latest bot message
            const lastBotMessage = $('.convertybot-message.bot').last();
            const messageBubble = lastBotMessage.find('.message-bubble');

            if (messageBubble.length === 0) {
                console.error('No message bubble found for coupon - cannot display');
                return;
            }

            // Use shared generateCouponHtml function to avoid code duplication
            const couponsHtml = this.generateCouponHtml(coupons);

            // Append coupon HTML INSIDE the message bubble
            messageBubble.append(couponsHtml);

            // Scroll to show new content
            const messagesContainer = $('#convertybot-chat-messages');
            messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
        },

        // Copy coupon code to clipboard
        copyCouponCode: function(code) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(() => {
                    // Show a brief success message
                    const btn = $(`.coupon-copy-btn[data-code="${code}"]`);
                    const originalHtml = btn.html();
                    btn.html('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>');
                    btn.addClass('copied');
                    setTimeout(() => {
                        btn.html(originalHtml);
                        btn.removeClass('copied');
                    }, 2000);
                }).catch(err => {
                    console.error('Failed to copy coupon code:', err);
                    this.fallbackCopyCode(code);
                });
            } else {
                this.fallbackCopyCode(code);
            }
        },

        // Fallback copy method for older browsers
        fallbackCopyCode: function(code) {
            const textArea = document.createElement('textarea');
            textArea.value = code;
            textArea.style.position = 'fixed';
            textArea.style.left = '-999999px';
            document.body.appendChild(textArea);
            textArea.select();
            try {
                document.execCommand('copy');
            } catch (err) {
                console.error('Failed to copy:', err);
            }
            document.body.removeChild(textArea);
        },

        // v2.4.5 — translated chat texts (from PHP, English fallbacks). %d is replaced by n.
        t: function(key, n) {
            const fallback = {
                viewProduct: 'View product', addToCart: 'Add to cart', added: 'Added to your cart', viewCart: 'View cart',
                chooseOptions: 'Choose options →', outOfStock: 'Out of stock', tryAgain: 'Try again',
                reviews: '%d reviews', noReviews: 'No reviews yet', priceOnRequest: 'Price on request', moreProducts: 'See %d more products', showMore: 'Show more (%d products)'
            };
            const i18n = (window.convertyBotConfig && window.convertyBotConfig.i18n) || {};
            const one = { reviews: 'oneReview', moreProducts: 'oneMoreProduct', showMore: 'showOneMore' };
            if (n === 1 && one[key]) {
                const oneFallback = { oneReview: '1 review', oneMoreProduct: 'See 1 more product', showOneMore: 'Show 1 more product' };
                return i18n[one[key]] || oneFallback[one[key]];
            }
            const text = i18n[key] || fallback[key] || key;
            return n === undefined ? text : text.replace('%d', n);
        },

        // v2.4.5 — only http(s) links from the backend, anything else becomes '#'.
        safeUrl: function(url) {
            if (!url) return '#';
            try {
                const u = new URL(String(url), window.location.href);
                return (u.protocol === 'https:' || u.protocol === 'http:') ? u.href : '#';
            } catch (e) {
                return '#';
            }
        },

        // v2.4.5 — WooCommerce price HTML from the backend: keep price markup and text, drop everything else.
        sanitizePriceHtml: function(html) {
            const allowed = ['SPAN', 'BDI', 'DEL', 'INS', 'SMALL', 'STRONG', 'B', 'SUP', 'SUB'];
            const doc = new DOMParser().parseFromString(String(html), 'text/html');
            const clean = function(node) {
                let out = '';
                node.childNodes.forEach(child => {
                    if (child.nodeType === 3) {
                        out += ConvertyBotChat.escapeHtml(child.textContent);
                    } else if (child.nodeType === 1 && allowed.indexOf(child.tagName) !== -1) {
                        const cls = child.getAttribute('class');
                        const tag = child.tagName.toLowerCase();
                        out += `<${tag}${cls ? ` class="${ConvertyBotChat.escapeHtml(cls)}"` : ''}>${clean(child)}</${tag}>`;
                    } else if (child.nodeType === 1) {
                        out += clean(child);
                    }
                });
                return out;
            };
            return clean(doc.body);
        },

        // v2.4.5 — product descriptions arrive as HTML from the backend; cards show plain text.
        stripTags: function(html) {
            if (!html) return '';
            const doc = new DOMParser().parseFromString(String(html), 'text/html');
            return (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
        },

        // v2.4.5 — cart icon (simple, in stock), "Choose options" link (variants) or "Out of stock" label.
        cartButtonHtml: function(product) {
            if (product.inStock === false) {
                return `<span class="cb-out-of-stock">${this.escapeHtml(this.t('outOfStock'))}</span>`;
            }
            if (Array.isArray(product.variants) && product.variants.length > 0) {
                return `<a data-cb-options="1" data-product-id="${this.escapeHtml(String(product.id || ''))}" data-product-url="${this.escapeHtml(this.safeUrl(product.url) === '#' ? '' : this.safeUrl(product.url))}" href="${this.escapeHtml(this.safeUrl(product.url))}" class="cb-choose-options" target="_blank" rel="noopener noreferrer">${this.escapeHtml(this.t('chooseOptions'))}</a>`;
            }
            const label = this.escapeHtml(this.t('addToCart'));
            return `<button type="button" class="cb-add-to-cart" data-product-id="${this.escapeHtml(String(product.id || ''))}" data-product-url="${this.escapeHtml(this.safeUrl(product.url) === '#' ? '' : this.safeUrl(product.url))}" aria-label="${label}" data-tip="${label}">`
                + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6"/><circle cx="10" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/></svg>'
                + '<span class="cb-plus" aria-hidden="true">+</span></button>';
        },

        // v2.4.5 — the backend does not say which products have options, so ask the shop once per
        // set of cards and turn icons into "Choose options" / "Out of stock" before anyone clicks.
        cartStatusCache: {},
        refreshCartButtons: function($scope) {
            const self = this;
            const buttons = $scope.find('.cb-add-to-cart, a[data-cb-options]').toArray().map(el => $(el)); // options links too, for their price (2.4.6)
            const apply = function($btn, st) {
                if (!st) return;
                // v2.4.6 — the backend sends 0 for products with options: show the shop's own price
                // ("À partir de 899,00 €") for those, and for any card whose backend price has no digit but 0.
                if (st.price_html) {
                    const $price = $btn.closest('.ai-product-card-inline, .modal-product-card').find('.product-inline-price, .product-info .price').first();
                    if ($price.length && (st.status === 'needs_options' || !/[1-9]/.test($price.text()))) {
                        $price.html(self.sanitizePriceHtml(st.price_html));
                    }
                }
                if (st.status === 'addable') return;
                if ($btn.is('.cb-add-to-cart')) self.hideCartTip(); // the icon is about to go: never leave its label behind
                if (st.status === 'needs_options') {
                    $btn.closest('.ai-product-card-inline, .modal-product-card').addClass('cb-has-options');
                    $btn.replaceWith(`<a href="${self.escapeHtml(self.safeUrl(st.url || $btn.attr('data-product-url')))}" class="cb-choose-options" target="_blank" rel="noopener noreferrer">${self.escapeHtml(self.t('chooseOptions'))}</a>`);
                } else if (st.status === 'out_of_stock') {
                    $btn.replaceWith(`<span class="cb-out-of-stock">${self.escapeHtml(self.t('outOfStock'))}</span>`);
                } else if (st.status === 'not_found') {
                    $btn.remove();
                }
            };
            const key = $btn => String($btn.attr('data-product-id') || '') + '|' + String($btn.attr('data-product-url') || '');
            const unknown = buttons.filter($btn => !(key($btn) in self.cartStatusCache));
            buttons.filter($btn => key($btn) in self.cartStatusCache).forEach($btn => apply($btn, self.cartStatusCache[key($btn)]));
            if (!unknown.length) return;
            $.ajax({
                url: convertyBotConfig.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'convertybot_cart_status',
                    nonce: convertyBotConfig.nonce,
                    products: unknown.map($btn => ({ id: String($btn.attr('data-product-id') || ''), url: String($btn.attr('data-product-url') || '') }))
                }
            }).done(function(response) {
                if (!response || !response.success || !Array.isArray(response.data)) return;
                unknown.forEach(($btn, i) => { self.cartStatusCache[key($btn)] = response.data[i]; apply($btn, response.data[i]); });
            });
        },

        // v2.4.5 — floating "Add to cart" label above the icon.
        showCartTip: function($btn, text) {
            this.hideCartTip();
            const el = $btn && $btn[0];
            if (!el || !document.body.contains(el)) return;
            if (!text && $btn.hasClass('cb-busy')) return; // no label over the spinner or the tick
            const tip = document.createElement('div');
            tip.className = 'cb-tooltip';
            tip.setAttribute('role', 'tooltip');
            tip.textContent = text || $btn.attr('data-tip') || this.t('addToCart');
            document.body.appendChild(tip);
            const r = el.getBoundingClientRect();
            const w = tip.offsetWidth, h = tip.offsetHeight;
            const left = Math.max(8, Math.min(window.innerWidth - w - 8, r.left + r.width / 2 - w / 2));
            const top = r.top - h - 8 >= 8 ? r.top - h - 8 : r.bottom + 8;
            tip.style.left = left + 'px';
            tip.style.top = top + 'px';
        },
        hideCartTip: function() {
            document.querySelectorAll('.cb-tooltip').forEach(t => t.remove());
        },

        // v2.4.5 — adds the product to the WooCommerce cart without leaving the chat.
        addToCart: function($btn) {
            // A busy flag, not the disabled attribute: themes often fade disabled buttons.
            if (!$btn || !$btn.length || $btn.hasClass('cb-busy')) return;
            const self = this;
            const original = $btn.html();
            const card = $btn.closest('.ai-product-card-inline, .modal-product-card');
            const restore = function(tip) {
                $btn.removeClass('cb-loading cb-busy').removeAttr('aria-busy').html(original);
                if (tip) {
                    self.showCartTip($btn, tip);
                    setTimeout(() => self.hideCartTip(), 2500);
                }
            };
            this.hideCartTip();
            $btn.addClass('cb-loading cb-busy').attr('aria-busy', 'true').html('<span class="cb-spinner" aria-hidden="true"></span>');
            $.ajax({
                url: convertyBotConfig.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'convertybot_add_to_cart',
                    nonce: convertyBotConfig.nonce,
                    product_id: String($btn.attr('data-product-id') || ''),
                    product_url: String($btn.attr('data-product-url') || '')
                }
            }).done(function(response) {
                const data = (response && response.data) || {};
                if (response && response.success && data.status === 'added') {
                    // Empty jQuery as the button: themes/mini-carts refresh, but WooCommerce does not
                    // insert its own "View cart" button next to our icon (we show our own note).
                    // Apply the fragments ourselves: WooCommerce's listeners are only there when its
                    // AJAX add-to-cart script is enabled on the shop.
                    $.each(data.fragments || {}, function(selector, html) { $(selector).replaceWith(html); });
                    $(document.body).trigger('added_to_cart', [data.fragments || {}, data.cart_hash || '', $()]);
                    $btn.removeClass('cb-loading').addClass('cb-added').html('✓');
                    card.find('.cb-added-note').remove();
                    card.append(`<div class="cb-added-note" role="status">✓ ${self.escapeHtml(self.t('added'))} · <a href="${self.escapeHtml(data.cart_url || '#')}">${self.escapeHtml(self.t('viewCart'))}</a></div>`);
                    self.trackEvent('chat_add_to_cart', { product_id: String($btn.attr('data-product-id') || '') });
                    setTimeout(() => { $btn.removeClass('cb-added'); restore(); }, 3000);
                } else if (data.status === 'needs_options' && data.url) {
                    self.hideCartTip();
                    card.addClass('cb-has-options');
                    $btn.replaceWith(`<a href="${self.escapeHtml(self.safeUrl(data.url))}" class="cb-choose-options" target="_blank" rel="noopener noreferrer">${self.escapeHtml(self.t('chooseOptions'))}</a>`);
                } else if (data.status === 'out_of_stock') {
                    self.hideCartTip();
                    $btn.replaceWith(`<span class="cb-out-of-stock">${self.escapeHtml(self.t('outOfStock'))}</span>`);
                } else {
                    // WooCommerce's or another plugin's reason (e.g. "Engraving required"), else "Try again":
                    // on the icon for a moment, and as a line under the product so it is not missed.
                    const reason = data.message ? String(data.message) : self.t('tryAgain');
                    restore(reason);
                    card.find('.cb-added-note').remove();
                    card.append(`<div class="cb-added-note cb-error-note" role="alert">${self.escapeHtml(reason)}</div>`);
                }
            }).fail(function() {
                restore(self.t('tryAgain'));
                card.find('.cb-added-note').remove();
                card.append(`<div class="cb-added-note cb-error-note" role="alert">${self.escapeHtml(self.t('tryAgain'))}</div>`);
            });
        },
        
        // Show typing indicator
        showTyping: function() {
            $('#convertybot-typing').show();
            const messagesContainer = $('#convertybot-chat-messages');
            messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
        },
        
        // Hide typing indicator
        hideTyping: function() {
            $('#convertybot-typing').hide();
        },
        
        // Track event
        trackEvent: function(eventType, eventData) {
            $.ajax({
                url: convertyBotConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_track_event',
                    nonce: convertyBotConfig.nonce,
                    event_type: eventType,
                    event_data: eventData || {},
                    session_id: this.sessionId
                }
            });
        },
        
        // Play notification sound
        playSound: function() {
            if (convertyBotConfig.soundEnabled) {
                try {
                    // Use a web-based notification sound or create one programmatically
                    const audioContext = new (window.AudioContext || window.webkitAudioContext)();
                    
                    // Create a simple notification beep
                    this.createNotificationBeep(audioContext);
                } catch (error) {
                    // Fallback to web URL sound
                    try {
                        const audio = new Audio('data:audio/wav;base64,UklGRnoGAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQoGAACBhYqFbF1fdJivrJBhNjVgodDbq2EcBj+a2/LDciUFLIHO8tiJNwgZaLvt559NEAxQp+PwtmMcBjiR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1/LMeSwFJHfH8N2QQAoUXrTp66hVFApGn+DyvmEaBjyR1fU=');
                        audio.volume = convertyBotConfig.soundVolume || 0.3;
                        audio.play().catch(() => {
                            convertyBotConfig.soundEnabled = false;
                        });
                    } catch (fallbackError) {
                        convertyBotConfig.soundEnabled = false;
                    }
                }
            }
        },
        
        // Create notification beep programmatically
        createNotificationBeep: function(audioContext) {
            if (!audioContext) return;
            
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();
            
            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);
            
            // Pleasant notification tone
            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(800, audioContext.currentTime);
            oscillator.frequency.exponentialRampToValueAtTime(400, audioContext.currentTime + 0.1);
            
            gainNode.gain.setValueAtTime(convertyBotConfig.soundVolume || 0.3, audioContext.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.3);
            
            oscillator.start(audioContext.currentTime);
            oscillator.stop(audioContext.currentTime + 0.3);
        },
        
        // Escape HTML
        escapeHtml: function(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return String(text === undefined || text === null ? '' : text).replace(/[&<>"']/g, m => map[m]);
        },

        // Format price with currency symbol (fix EUR120 -> 120,00 €)
        formatPrice: function(priceData) {
            // If already HTML formatted (from WooCommerce), use it
            if (typeof priceData === 'string' && (priceData.includes('<span') || priceData.includes('€') || priceData.includes('$'))) {
                return priceData;
            }

            // Extract numeric value from string like "EUR120" or "120" or "120.00"
            let numericPrice = priceData;
            if (typeof priceData === 'string') {
                // Remove currency codes (EUR, USD, etc.) and extract number
                numericPrice = priceData.replace(/[A-Z]{3}/gi, '').replace(/[^\d.,]/g, '').trim();
            }

            // Parse the number
            const price = parseFloat(numericPrice);
            if (isNaN(price)) {
                return priceData || this.t('priceOnRequest');
            }

            // v2.4.5 — format in the shop's language and currency (en-US: €29.00, fr-FR: 29,00 €).
            if (window.Intl && convertyBotConfig.currency) {
                try {
                    return new Intl.NumberFormat(convertyBotConfig.locale || undefined, { style: 'currency', currency: convertyBotConfig.currency }).format(price);
                } catch (e) { /* unknown locale or currency: fall back below */ }
            }

            // Format with locale (French style: 120,00 €)
            const currencySymbol = convertyBotConfig.currencySymbol || '€';
            const formattedNumber = price.toLocaleString('fr-FR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });

            // Return price with symbol after (European style)
            return `${formattedNumber} ${currencySymbol}`;
        },

        // Format markdown to HTML (safe - escapes HTML first, then converts markdown)
        formatMarkdown: function(text) {
            try {
                if (!text) return '';
                if (typeof text !== 'string') {
                    text = String(text);
                }

                // First escape HTML to prevent XSS
                let formatted = this.escapeHtml(text);

                // Convert markdown to HTML (order matters!)

                // 1. Bold: **text** or __text__ (must be before italic)
                formatted = formatted.replace(/\*\*([^*]+?)\*\*/g, '<strong>$1</strong>');
                formatted = formatted.replace(/__([^_]+?)__/g, '<strong>$1</strong>');

                // 2. Italic: *text* (after bold conversion, remaining single * are italic)
                // Since ** is already converted to <strong>, remaining *text* patterns are italic
                formatted = formatted.replace(/\*([^*\n]+?)\*/g, '<em>$1</em>');

                // 3. Inline code: `code`
                formatted = formatted.replace(/`([^`]+?)`/g, '<code>$1</code>');

                // 4. Bullet lists: lines starting with - or * (before line breaks conversion)
                const lines = formatted.split('\n');
                let inList = false;
                const processedLines = [];

                for (let i = 0; i < lines.length; i++) {
                    const line = lines[i];
                    const listMatch = line.match(/^[\-\*]\s+(.+)$/);

                    if (listMatch) {
                        if (!inList) {
                            processedLines.push('<ul>');
                            inList = true;
                        }
                        processedLines.push('<li>' + listMatch[1] + '</li>');
                    } else {
                        if (inList) {
                            processedLines.push('</ul>');
                            inList = false;
                        }
                        processedLines.push(line);
                    }
                }

                if (inList) {
                    processedLines.push('</ul>');
                }

                formatted = processedLines.join('\n');

                // 5. Line breaks: \n to <br> (but not inside lists)
                formatted = formatted.replace(/\n(?!<\/?[uo]l|<\/?li)/g, '<br>');
                formatted = formatted.replace(/\n/g, '');

                return formatted;
            } catch (error) {
                console.error('formatMarkdown error:', error);
                // Fallback: just escape HTML and convert newlines
                return this.escapeHtml(text).replace(/\n/g, '<br>');
            }
        },

        // Encryption utilities
        encryptData: function(data) {
            try {
                // Simple encryption using a site-specific key
                const key = this.generateEncryptionKey();
                const jsonString = JSON.stringify(data);
                
                // Convert to UTF-8 safe base64
                const utf8String = unescape(encodeURIComponent(jsonString + key));
                const encrypted = btoa(utf8String);
                return encrypted;
            } catch (error) {
                console.error('Encryption failed:', error);
                return null;
            }
        },

        decryptData: function(encryptedData) {
            try {
                // Simple decryption
                const key = this.generateEncryptionKey();
                const decrypted = atob(encryptedData);
                const utf8String = decodeURIComponent(escape(decrypted));
                const jsonString = utf8String.replace(key, '');
                return JSON.parse(jsonString);
            } catch (error) {
                console.error('Decryption failed:', error);
                return null;
            }
        },

        generateEncryptionKey: function() {
            // Generate a site-specific key based on domain
            const domain = window.location.hostname;
            const salt = 'convertybot_chat_' + domain;
            return btoa(salt).substring(0, 16);
        },

        generateStableSessionKey: function() {
            // Generate a stable session key based on domain and user agent
            const domain = window.location.hostname;
            const userAgent = navigator.userAgent;
            const stableKey = btoa(domain + userAgent).substring(0, 16);
            return stableKey;
        },

        getOrCreateGuestId: function() {
            // Get or create a persistent guest ID that survives browser restarts
            const GUEST_ID_KEY = 'convertybot_guest_id';

            try {
                // Try to get existing guest ID from localStorage
                let guestId = localStorage.getItem(GUEST_ID_KEY);

                if (!guestId) {
                    // Generate new guest ID
                    guestId = 'guest_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
                    localStorage.setItem(GUEST_ID_KEY, guestId);
                }

                // IMPORTANT: Also store in cookie so PHP can read it for purchase tracking
                // Cookie expires in 1 year
                const expiryDate = new Date();
                expiryDate.setFullYear(expiryDate.getFullYear() + 1);

                // Build cookie string with Secure flag for HTTPS
                const isHttps = window.location.protocol === 'https:';
                const secureFlag = isHttps ? '; Secure' : '';
                document.cookie = 'convertybot_guest_id=' + guestId +
                    '; expires=' + expiryDate.toUTCString() +
                    '; path=/' +
                    '; SameSite=Lax' +
                    secureFlag;

                return guestId;
            } catch (error) {
                // Fallback if localStorage is not available
                return 'guest_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            }
        },

        // ✅ FIX: Collect engagement data for backend
        collectEngagementData: function() {
            const data = {
                timeOnPage: 0,
                productInfo: null,
                hasProductId: false
            };

            // Calculate time spent on current page
            if (window.pageLoadTime) {
                data.timeOnPage = Math.floor((Date.now() - window.pageLoadTime) / 1000);
            }

            // Try to detect product from WooCommerce page
            const productData = this.detectWooCommerceProduct();
            if (productData) {
                data.productInfo = productData;
                data.hasProductId = true;
                data.currentProductId = productData.id;
                data.currentProductName = productData.name;
            }

            // Check if engagement SDK has data
            if (window.convertyBotEngagement && typeof window.convertyBotEngagement.getSessionData === 'function') {
                try {
                    const sdkData = window.convertyBotEngagement.getSessionData();
                    if (sdkData) {
                        Object.assign(data, sdkData);
                    }
                } catch (e) {
                    // Silently handle SDK data retrieval errors
                }
            }

            return data;
        },

        // Detect WooCommerce product from page
        detectWooCommerceProduct: function() {
            // Check if we're on a product page
            const productElement = $('.product, .single-product, .woocommerce-product');
            if (productElement.length === 0) {
                return null;
            }

            // Try to extract product info
            const productId = $('body').attr('class')?.match(/postid-(\d+)/)?.[1];
            const productName = $('.product_title, .entry-title').first().text().trim();
            const productPrice = $('.price .amount, .price').first().text().trim();
            const productImage = $('.woocommerce-product-gallery__image img, .product-image img').first().attr('src');

            if (!productName) {
                return null;
            }

            const product = {
                id: productId || 'unknown',
                name: productName,
                price: productPrice,
                image: productImage,
                url: window.location.href
            };

            return product;
        },

        sanitizeMessageContent: function(content) {
            // Clean message content to avoid encoding issues
            if (typeof content !== 'string') {
                return String(content);
            }

            // Remove problematic control characters BUT PRESERVE newlines (\n = \u000A) and tabs (\t = \u0009)
            // Control chars: \u0000-\u0008, \u000B-\u000C, \u000E-\u001F, \u007F-\u009F
            return content
                .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F-\u009F]/g, '') // Remove control chars except \t, \n, \r
                .replace(/\r\n/g, '\n') // Normalize Windows line endings
                .replace(/\r/g, '\n')   // Normalize old Mac line endings
                .replace(/\u2028/g, '\n') // Replace line separator with newline
                .replace(/\u2029/g, '\n\n') // Replace paragraph separator with double newline
                .trim();
        },

        // Session management methods
        //
        // v2.4.0 — chat persistence rewrite. The previous version round-tripped
        // session data through a btoa/escape "encryption" that occasionally
        // failed silently for sessions containing UTF-8 (French accents, smart
        // quotes), causing decryptData to return null. loadSession then wiped
        // localStorage and returned false, so the first conversation after a
        // cold start was lost on the very first refresh — exactly the symptom
        // observed in production logs (sessionId rotated to a fresh PHP UUID,
        // messages array empty, despite a clean ~19 s gap between save+reload).
        //
        // The "encryption" provided zero security to begin with: the key was
        // a 16-char btoa('convertybot_chat_' + window.location.hostname), so
        // anyone reading the localStorage could trivially derive it. We now
        // store plain JSON, gated by JSON.parse to detect tampering, and
        // additionally fall back to a server-side fetch of the conversation
        // history if localStorage is empty/corrupt but a session-id cookie
        // survives — restoring the chat across browser/storage edge cases
        // (private windows, ITP eviction, iframe storage partitioning).
        loadSession: function() {
            try {
                const sessionData = localStorage.getItem(this.sessionKey);
                const lastHeartbeat = localStorage.getItem('convertybot_heartbeat');
                const now = Date.now();

                // Set heartbeat for this tab (updated every time a tab is active)
                localStorage.setItem('convertybot_heartbeat', now.toString());

                if (!sessionData) {
                    return false;
                }

                var session = null;
                try {
                    session = JSON.parse(sessionData);
                } catch (parseErr) {
                    // Migration path: legacy sessions were stored as encrypted
                    // base64. Try the old decryptData once; if that also fails,
                    // wipe and start fresh.
                    if (typeof this.decryptData === 'function') {
                        session = this.decryptData(sessionData);
                    }
                    if (!session) {
                        localStorage.removeItem(this.sessionKey);
                        return false;
                    }
                }

                if (!session || typeof session !== 'object') {
                    localStorage.removeItem(this.sessionKey);
                    return false;
                }

                var lastActivity = Number(session.lastActivity) || Number(session.createdAt) || 0;
                var inactivityTime = lastActivity > 0 ? (now - lastActivity) : Infinity;
                var sessionTimeout = 30 * 60 * 1000; // 30 minutes

                // Heartbeat is informational only (kept for cross-tab "browser
                // closed" detection downstream). It MUST NOT gate session
                // restore on its own — a stale heartbeat after a refresh used
                // to combine with a perfectly fresh lastActivity to silently
                // drop the conversation.
                var heartbeatAge = lastHeartbeat ? (now - parseInt(lastHeartbeat, 10)) : Infinity;
                var browserWasClosed = heartbeatAge > 60000;

                if (inactivityTime >= sessionTimeout) {
                    // Session timed out (browser closed or inactive 30+ min).
                    localStorage.removeItem(this.sessionKey);
                    return false;
                }

                // Session is fresh — restore in-memory state and re-render.
                this.sessionId = session.sessionId || null;
                this.sessionCreatedAt = Number(session.createdAt) || now;
                this.messageHistory = Array.isArray(session.messages) ? session.messages : [];
                this.restoreMessages();
                return true;

            } catch (error) {
                console.error('[ConvertyBot] loadSession error:', error);
                return false;
            }
        },

        /**
         * v2.4.0 — server-side fallback: if localStorage was wiped (private
         * window first refresh, ITP eviction, iframe storage partition) but a
         * session-id cookie survived, fetch the conversation history from the
         * backend and re-hydrate the widget. Best-effort; failures are silent.
         */
        loadSessionFromServer: function() {
            try {
                // Resolve the session id(s) to query the backend with. Prefer
                // a survival cookie from a previous visit (it points at the
                // canonical backend ChatSession that already has the
                // history). Fall back to the in-memory id from loadSession /
                // createNewLocalSession. Querying the freshly-minted local
                // id alone would always come back empty on the first visit.
                var cookieMatch = document.cookie.match(/(?:^|;\s*)convertybot_session_id=([^;]+)/);
                var cookieSessionId = cookieMatch ? decodeURIComponent(cookieMatch[1]) : null;
                var serverSessionId = cookieSessionId || this.sessionId || null;
                if (!serverSessionId) return;

                var self = this;
                var localCount = (this.messageHistory && this.messageHistory.length) || 0;

                $.ajax({
                    url: convertyBotConfig.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'convertybot_get_session_history',
                        nonce: convertyBotConfig.nonce,
                        session_id: serverSessionId,
                    },
                    success: function (resp) {
                        if (!resp || !resp.success || !resp.data || !Array.isArray(resp.data.messages)) return;
                        var serverMsgs = resp.data.messages;
                        // Only adopt server history when it strictly contains
                        // more messages than the local copy. Prevents
                        // overwriting unsaved-yet messages and avoids
                        // round-tripping the same data on every refresh.
                        if (serverMsgs.length <= localCount) return;
                        self.sessionId = serverSessionId;
                        self.messageHistory = serverMsgs.map(function (m) {
                            return {
                                content: m.content || '',
                                type: m.role === 'assistant' || m.type === 'bot' ? 'bot' : 'user',
                                timestamp: m.timestamp || '',
                                id: m.id || (Date.now() + '_' + Math.random().toString(36).substr(2, 9)),
                            };
                        });
                        self.restoreMessages();
                        self.saveSession();
                    },
                    error: function () { /* silent — fallback only */ },
                });
            } catch (e) { /* silent */ }
        },

        saveSession: function() {
            // v2.4.0 — plain JSON persistence (see loadSession comment).
            try {
                var now = Date.now();

                // Update heartbeat to show this browser is still active
                localStorage.setItem('convertybot_heartbeat', now.toString());

                var sessionData = {
                    sessionId: this.sessionId,
                    messages: this.messageHistory,
                    createdAt: this.sessionCreatedAt || now,
                    lastActivity: now
                };

                if (!this.sessionCreatedAt) {
                    this.sessionCreatedAt = sessionData.createdAt;
                }

                localStorage.setItem(this.sessionKey, JSON.stringify(sessionData));

                // v2.3.3 — also stamp the raw session id into a cookie so
                // server-side PHP (the thank-you page's
                // woocommerce_order_status_completed hook) can read it and
                // attribute the WooCommerce order to the chat session. Without
                // this, ChatSession.conversion.orderValue never landed and the
                // Analytics dashboard's Avg Order Value + Conversion Rate
                // stayed at 0 even though the Shop-level revenue counter
                // showed the real money.
                if (this.sessionId) {
                    try {
                        const sevenDays = 7 * 24 * 60 * 60;
                        document.cookie = 'convertybot_session_id=' + encodeURIComponent(this.sessionId) +
                            '; Max-Age=' + sevenDays + '; Path=/; SameSite=Lax';
                    } catch (e) { /* cookie write can fail under strict privacy modes — safe to ignore */ }
                }
            } catch (error) {
                console.error('Error saving session:', error);
            }
        },

        restoreMessages: function() {
            const messagesContainer = $('#convertybot-chat-messages');

            // Clear current messages (including PHP-rendered welcome message)
            messagesContainer.empty();

            // ALWAYS re-inject the welcome message first
            this._injectWelcomeMessage(messagesContainer);

            // Then add stored conversation history
            if (this.messageHistory.length > 0) {
                this.messageHistory.forEach(message => {
                    this.addMessageToUI(message);
                });
            }

            // Scroll to bottom
            messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
        },

        /**
         * Inject the admin-configured welcome message into the chat container.
         * This ensures the welcome message is always visible as the first bot message,
         * regardless of whether the PHP-rendered HTML was cleared by restoreMessages().
         */
        _injectWelcomeMessage: function(container) {
            const messagesContainer = container || $('#convertybot-chat-messages');
            // Use proactive contextual message if available, otherwise default welcome
            const welcomeMsg = this._proactiveWelcomeMessage || convertyBotConfig.welcomeMessage || "Hi! How can I help you today?";
            // Don't show suggestion chips when using proactive contextual message
            const useProactive = !!this._proactiveWelcomeMessage;

            // Skip suggestion chips when using proactive contextual message
            const suggestionsHtml = (!useProactive && convertyBotConfig.responseSuggestions) ? `
                <div class="message-suggestions">
                    <button class="suggestion-chip" data-message="Show me your best sellers">Best Sellers</button>
                    <button class="suggestion-chip" data-message="I need help finding a product">Help me find</button>
                    <button class="suggestion-chip" data-message="What are today's deals?">Today's Deals</button>
                </div>` : '';

            const messageHtml = `
                <div class="convertybot-message bot convertybot-welcome-message">
                    <div class="message-avatar">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.2"/><path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="currentColor"/></svg>
                    </div>
                    <div class="message-content">
                        <div class="message-bubble">${this.formatMarkdown(welcomeMsg)}</div>
                        ${suggestionsHtml}
                    </div>
                </div>
            `;
            messagesContainer.prepend(messageHtml);
        },

        createNewLocalSession: function() {
            this.sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            this.saveSession();
        },

        addMessageToUI: function(message) {
            const messagesContainer = $('#convertybot-chat-messages');

            const messageHtml = `
                <div class="convertybot-message ${message.type}">
                    <div class="message-avatar">
                        ${message.type === 'bot' ?
                            '<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.2"/><path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="currentColor"/></svg>' :
                            '<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M12 12C14.21 12 16 10.21 16 8C16 5.79 14.21 4 12 4C9.79 4 8 5.79 8 8C8 10.21 9.79 12 12 12ZM12 14C9.33 14 4 15.34 4 18V20H20V18C20 15.34 14.67 14 12 14Z" fill="currentColor"/></svg>'
                        }
                    </div>
                    <div class="message-content">
                        <div class="message-bubble">${message.type === 'bot' ? this.formatMarkdown(message.content) : this.escapeHtml(message.content)}</div>
                        ${convertyBotConfig.showTimestamps ? `<div class="message-time">${message.timestamp}</div>` : ''}
                    </div>
                </div>
            `;

            messagesContainer.append(messageHtml);

            // Get reference to the just-added message bubble
            const justAddedMessage = messagesContainer.find('.convertybot-message').last();
            const messageBubble = justAddedMessage.find('.message-bubble');

            // If message has coupons, render them DIRECTLY into the message bubble
            // (Don't use showCoupons which uses a general selector that might fail during rapid restoration)
            if (message.coupons && message.coupons.length > 0 && messageBubble.length > 0) {
                const couponHtml = this.generateCouponHtml(message.coupons);
                messageBubble.append(couponHtml);
            }

            // If message has products, render them
            if (message.products && message.products.length > 0) {
                // Store products for modal use
                this.lastProductsData = message.products;
                this.allProducts = message.products;

                // Render products inline
                this.showProducts(message.products);
            }
        },

        // ✅ NEW: Generate coupon HTML (used by both showCoupons and addMessageToUI)
        generateCouponHtml: function(coupons) {
            if (!coupons || coupons.length === 0) return '';

            let html = '<div class="ai-coupons-container">';

            coupons.forEach(coupon => {
                const discountText = coupon.discountType === 'percentage'
                    ? `${coupon.amount}% OFF`
                    : `${coupon.amount}€ OFF`;

                const expiryDate = coupon.expiresAt
                    ? new Date(coupon.expiresAt).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
                    : 'Valable pour une durée limitée';

                html += `
                    <div class="ai-coupon-card">
                        <div class="coupon-badge">${discountText}</div>
                        <div class="coupon-content">
                            <h4 class="coupon-title">Offre spéciale pour vous !</h4>
                            <p class="coupon-description">${this.escapeHtml(coupon.description || 'Profitez de cette remise exclusive')}</p>
                            <div class="coupon-code-container">
                                <span class="coupon-label">Code promo :</span>
                                <span class="coupon-code" data-code="${coupon.code}">${coupon.code}</span>
                                <button class="coupon-copy-btn" data-code="${coupon.code}" title="Copier le code">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                    </svg>
                                </button>
                            </div>
                            <p class="coupon-expiry">📅 ${expiryDate}</p>
                        </div>
                    </div>
                `;
            });

            html += '</div>';
            return html;
        },

        // Store last products data for persistence
        lastProductsData: null,

        // ✅ FIX: Store last coupons data for persistence
        lastCouponsData: null
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        if ($('#convertybot-widget').length > 0) {
            ConvertyBotChat.init();
        }
    });
    
})(jQuery);