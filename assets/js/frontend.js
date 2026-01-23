/**
 * ConvertyBot Chatbot - Frontend JavaScript
 */

(function($) {
    'use strict';

    // ✅ FIX Bug 6: Disable console logs in production mode
    // Set convertyBotConfig.debug = true to enable logs
    const isDebugMode = typeof convertyBotConfig !== 'undefined' && convertyBotConfig.debug === true;
    if (!isDebugMode) {
        // Store original console methods for potential restoration
        const originalConsole = {
            log: console.log,
            warn: console.warn,
            info: console.info,
            debug: console.debug
        };
        // Silence non-error logs in production
        console.log = function() {};
        console.info = function() {};
        console.debug = function() {};
        // Keep console.warn and console.error for important issues
        // Restore console for debugging: window.restoreConsole = function() { Object.assign(console, originalConsole); }
        window._originalConsole = originalConsole;
    }

    // ✅ FIX: Track page load time for engagement tracking
    if (!window.pageLoadTime) {
        window.pageLoadTime = Date.now();
        console.log('⏱️ Page load time tracked:', window.pageLoadTime);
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

        // Initialize the chat
        init: function() {
            console.log('Initializing ConvertyBot Chatbot...');

            // Check if config exists
            if (typeof convertyBotConfig === 'undefined') {
                console.error('ConvertyBot Chat: Configuration not found');
                return;
            }

            // Initialize persistent guest ID
            // Use global guest ID if available (set by guest-id-cookie.js)
            if (window.convertyBotGuestId) {
                this.guestId = window.convertyBotGuestId;
                console.log('👤 Guest ID (from global):', this.guestId);
            } else {
                this.guestId = this.getOrCreateGuestId();
                console.log('👤 Guest ID (created):', this.guestId);
            }

            // Generate stable session key
            this.sessionKey = 'convertybot_session_' + this.generateStableSessionKey();

            // ✅ FIXED: Re-enabled session caching now that language bug is resolved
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

            // Start session (will only create backend session if no local session exists)
            this.startSession();

            // If no existing session was loaded, create a new local one
            if (!hasExistingSession && !this.sessionId) {
                this.createNewLocalSession();
            }

            // Bind events
            this.bindEvents();

            // Auto-open: focus input after a short delay (chat is already open)
            if (convertyBotConfig.autoOpen) {
                setTimeout(() => {
                    $('#convertybot-message-input').focus();
                    this.trackEvent('chat_opened');
                }, 500);
            }

            // ✅ CRITICAL: Check if guest needs migration to logged-in user
            this.checkAndTriggerMigration();

            console.log('ConvertyBot Chatbot initialized successfully');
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
                console.log('No guest ID cookie found, migration not needed');
                return;
            }

            // Check if migration was already done for this user
            const migrationKey = 'convertybot_migrated_' + convertyBotConfig.userId;
            if (localStorage.getItem(migrationKey) === guestId) {
                console.log('Migration already completed for this user/guest combination');
                return;
            }

            console.log('🔄 Triggering guest-to-user migration...', {
                guestId: guestId,
                userId: convertyBotConfig.userId
            });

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
                        console.log('✅ Guest data migration successful:', response.data);
                        // Mark migration as done
                        localStorage.setItem(migrationKey, guestId);
                        // Note: Backend MongoDB migration is handled by the PHP AJAX handler
                    } else {
                        console.error('❌ Guest data migration failed:', response.data);
                    }
                },
                error: (xhr, status, error) => {
                    console.error('❌ Guest data migration AJAX error:', error);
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
                        if (response.success && response.data.session_id) {
                            this.sessionId = response.data.session_id;
                            console.log('Chat session started:', this.sessionId, convertyBotConfig.isLoggedIn ? '(logged-in user)' : '(guest)');
                            // Save the session with the new backend session ID
                            this.saveSession();
                        }
                    },
                    error: (xhr, status, error) => {
                        console.error('Failed to start chat session:', error);
                    }
                });
            } else {
                console.log('Using existing session:', this.sessionId);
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
                console.log('Close button clicked');
                self.closeChat();
            });

            // Minimize button - use event delegation for reliability
            $(document).on('click', '.convertybot-minimize', function(e) {
                e.preventDefault();
                e.stopPropagation();
                console.log('Minimize button clicked');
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
                    console.log('💾 Session saved before product navigation');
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
                console.log('💾 Session saved, opening in new tab');

                // Reset after 1 second
                setTimeout(() => {
                    link.removeClass('clicked');
                }, 1000);

                // Let the browser handle the link with target="_blank"
            });
            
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
                console.log('💾 Session saved, opening in new tab from modal');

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
            console.log('Opening chat...');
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

            // Focus input
            setTimeout(() => {
                $('#convertybot-message-input').focus();
            }, 300);

            // Track event
            this.trackEvent('chat_opened');
        },

        // Close chat window
        closeChat: function() {
            console.log('Closing chat...');
            const widget = $('#convertybot-widget');
            const chatWindow = $('#convertybot-chat-window');
            const chatButton = $('#convertybot-chat-button');

            // Remove data attribute
            widget.attr('data-chat-open', 'false');

            // Hide chat window
            chatWindow.removeClass('convertybot-visible').css('display', 'none');

            // Show button
            chatButton.removeClass('convertybot-hidden').show();

            this.isOpen = false;

            // Track event
            this.trackEvent('chat_closed');
            console.log('Chat closed, button shown');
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

            // Add user message to chat
            this.addMessage(message, 'user');
            
            // Show typing indicator
            this.showTyping();
            
            // ✅ FIX: Collect engagement data before sending
            const engagementData = this.collectEngagementData();

            console.log('📊 Engagement data collected:', engagementData);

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

                    console.log('========================================');
                    console.log('🔍 RESPONSE RECEIVED FROM BACKEND');
                    console.log('========================================');
                    console.log('Full response:', response);
                    console.log('response.success:', response.success);
                    console.log('response.data exists?', !!response.data);

                    if (response.success && response.data) {
                        console.log('✅ Response is successful and has data');
                        console.log('response.data.ai_response exists?', !!response.data.ai_response);

                        if (response.data.ai_response) {
                            console.log('📊 AI Response structure:');
                            console.log('- message exists?', !!response.data.ai_response.message);
                            console.log('- products exists?', !!response.data.ai_response.products);
                            console.log('- coupons exists?', !!response.data.ai_response.coupons);
                            console.log('- metadata exists?', !!response.data.ai_response.metadata);
                        }

                        // Add AI response
                        if (response.data.ai_response && response.data.ai_response.message) {
                            // Extract products FIRST before adding message
                            let products = null;
                            if (response.data.ai_response.products && response.data.ai_response.products.length > 0) {
                                products = response.data.ai_response.products;
                                console.log('📦 Products found (direct path):', products.length);
                            } else if (response.data.ai_response.metadata && response.data.ai_response.metadata.products) {
                                products = response.data.ai_response.metadata.products;
                                console.log('📦 Products found (metadata):', products.length);
                            }

                            // Extract coupons from response (check direct path first, then metadata)
                            console.log('🎟️ CHECKING FOR COUPONS...');
                            console.log('- response.data.ai_response.coupons:', response.data.ai_response.coupons);
                            console.log('- Is array?', Array.isArray(response.data.ai_response.coupons));
                            console.log('- Length:', response.data.ai_response.coupons ? response.data.ai_response.coupons.length : 0);

                            let coupons = null;
                            if (response.data.ai_response.coupons && response.data.ai_response.coupons.length > 0) {
                                coupons = response.data.ai_response.coupons;
                                console.log('✅ 🎟️ Coupons received (DIRECT PATH):', coupons.length);
                                console.log('Coupon details:', coupons);
                            } else if (response.data.ai_response.metadata && response.data.ai_response.metadata.coupons && response.data.ai_response.metadata.coupons.length > 0) {
                                coupons = response.data.ai_response.metadata.coupons;
                                console.log('✅ 🎟️ Coupons received (METADATA PATH):', coupons.length);
                                console.log('Coupon details:', coupons);
                            } else {
                                console.warn('⚠️ NO COUPONS FOUND in response');
                                console.log('Checked paths:');
                                console.log('1. response.data.ai_response.coupons:', response.data.ai_response.coupons);
                                console.log('2. response.data.ai_response.metadata.coupons:', response.data.ai_response.metadata?.coupons);
                            }

                            // Store products BEFORE adding message (critical for persistence)
                            if (products && products.length > 0) {
                                console.log('Storing products for persistence:', products.length);
                                this.lastProductsData = products;
                                this.allProducts = products;
                            } else {
                                // Clear products if no products in this response
                                this.lastProductsData = null;
                            }

                            // ✅ FIX: Store coupons BEFORE adding message (for persistence like products)
                            if (coupons && coupons.length > 0) {
                                console.log('Storing coupons for persistence:', coupons.length);
                                this.lastCouponsData = coupons;
                            } else {
                                this.lastCouponsData = null;
                            }

                            // Now add the message (it will save products AND coupons from lastProductsData/lastCouponsData)
                            this.addMessage(response.data.ai_response.message, 'bot');

                            // Show coupons inline if available (show BEFORE products for better visibility)
                            console.log('🎯 About to display coupons...');
                            console.log('- coupons variable:', coupons);
                            console.log('- coupons is truthy?', !!coupons);
                            if (coupons) {
                                console.log('✅ Calling showCoupons() with', coupons.length, 'coupons');
                                this.showCoupons(coupons);
                                console.log('✅ showCoupons() called successfully');
                            } else {
                                console.warn('❌ NOT calling showCoupons() because coupons variable is', coupons);
                            }

                            // Show products inline if available
                            if (products) {
                                console.log('Showing products:', products.length);
                                this.showProducts(products);
                            }

                            console.log('========================================');
                            console.log('✅ RESPONSE PROCESSING COMPLETE');
                            console.log('========================================');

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
                    this.addMessage('Sorry, I\'m having trouble connecting. Please try again later.', 'bot');
                }
            });
            
            // Track event
            this.trackEvent('message_sent', { message: message });
        },
        
        // Add message to chat
        addMessage: function(message, type) {
            const messagesContainer = $('#convertybot-chat-messages');
            const timestamp = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            
            const messageHtml = `
                <div class="convertybot-message ${type}">
                    <div class="message-avatar">
                        ${type === 'bot' ? 
                            '<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.2"/><path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="currentColor"/></svg>' :
                            '<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M12 12C14.21 12 16 10.21 16 8C16 5.79 14.21 4 12 4C9.79 4 8 5.79 8 8C8 10.21 9.79 12 12 12ZM12 14C9.33 14 4 15.34 4 18V20H20V18C20 15.34 14.67 14 12 14Z" fill="currentColor"/></svg>'
                        }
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
                console.log('⚠️ No products to show');
                return;
            }

            console.log('📦 Showing products:', products.length, 'total');

            // Store all products for modal and for persistence
            this.allProducts = products;
            this.lastProductsData = products;

            // Find the latest bot message
            const lastBotMessage = $('.convertybot-message.bot').last();
            const messageBubble = lastBotMessage.find('.message-bubble');

            if (messageBubble.length === 0) {
                console.log('⚠️ No message bubble found');
                return;
            }

            // Show only first 3 products inline
            const displayProducts = products.slice(0, 3);
            console.log('📦 Displaying', displayProducts.length, 'products inline');
            
            // Create products HTML to insert INSIDE the message bubble
            let productsHtml = '<div class="ai-products-inline">';
            
            displayProducts.forEach(product => {
                productsHtml += `
                    <div class="ai-product-card-inline">
                        <div class="product-inline-content">
                            <div class="product-inline-header">
                                ${product.image ? `<img src="${product.image}" alt="${this.escapeHtml(product.name)}" class="product-inline-image" loading="lazy" />` : '<div class="product-inline-image no-image">📦</div>'}
                                <div class="product-inline-title">
                                    <h5>${this.escapeHtml(product.name)}</h5>
                                </div>
                            </div>
                            <div class="product-inline-details">
                                ${product.rating ? `
                                    <div class="product-inline-rating">
                                        <span class="stars">${'★'.repeat(Math.round(product.rating))}${'☆'.repeat(5 - Math.round(product.rating))}</span>
                                        ${product.reviewCount ? `<span class="reviews">(${product.reviewCount} avis)</span>` : '<span class="reviews">(Pas encore d\'avis)</span>'}
                                    </div>
                                ` : '<div class="product-inline-rating"><span class="stars">★★★★☆</span><span class="reviews">(Pas encore d\'avis)</span></div>'}
                                ${product.shortDescription || product.description ? `<p class="product-inline-description">${this.escapeHtml(product.shortDescription || product.description)}</p>` : ''}
                            </div>
                            <div class="product-inline-footer">
                                <div class="product-inline-price">${product.price_html || this.formatPrice(product.price)}</div>
                                <a href="${product.url || '#'}" class="product-inline-link" target="_blank" rel="noopener noreferrer">
                                    ${convertyBotConfig.viewProductText || 'Voir le produit'}
                                </a>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            // Add "See More Products" button if there are more than 3 products
            if (products.length > 3) {
                console.log('✅ Adding "Voir plus" button for', products.length - 3, 'more products');
                productsHtml += `
                    <div class="ai-more-products-section">
                        <button class="ai-more-products-btn" data-total="${products.length}">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M7 14l5-5 5 5z"/>
                            </svg>
                            Voir ${products.length - 3} autres produits
                        </button>
                    </div>
                `;
            } else {
                console.log('ℹ️ Only', products.length, 'products, no "Voir plus" button needed');
            }
            
            productsHtml += '</div>';
            
            // Append products HTML INSIDE the message bubble
            messageBubble.append(productsHtml);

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
                        ${product.image ? `<img src="${product.image}" alt="${this.escapeHtml(product.name)}" loading="lazy" />` : '<div class="no-image">Pas d\'image</div>'}
                        <div class="product-info">
                            <h5>${this.escapeHtml(product.name)}</h5>
                            ${product.rating ? `
                                <div class="product-rating">
                                    <span class="stars">${'★'.repeat(Math.round(product.rating))}${'☆'.repeat(5 - Math.round(product.rating))}</span>
                                    ${product.reviewCount ? `<span class="reviews">(${product.reviewCount} avis)</span>` : '<span class="reviews">(0 avis)</span>'}
                                </div>
                            ` : '<div class="product-rating"><span class="stars">★★★★☆</span> <span class="reviews">(Pas encore d\'avis)</span></div>'}
                            <div class="price">${product.price_html || this.formatPrice(product.price)}</div>
                            <div class="product-description">${product.shortDescription || product.description ? this.escapeHtml(product.shortDescription || product.description) : 'Excellent produit recommandé pour vous'}</div>
                            <div class="product-actions">
                                <a href="${product.url || '#'}" target="_blank" rel="noopener noreferrer" class="btn-view-product-modal">
                                    ${convertyBotConfig.viewProductText || 'Voir le produit'}
                                </a>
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
                        Afficher plus (${remainingCount} produits)
                    </button>
                `;
                grid.after(showMoreBtn);

                // Handle show more click
                $('#ai-show-more-products').off('click').on('click', function() {
                    $('.modal-product-card.hidden').removeClass('hidden');
                    $(this).remove();
                });
            }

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
            console.log('========================================');
            console.log('🎟️ showCoupons() FUNCTION CALLED');
            console.log('========================================');
            console.log('Coupons parameter:', coupons);
            console.log('Coupons type:', typeof coupons);
            console.log('Is array?', Array.isArray(coupons));
            console.log('Length:', coupons ? coupons.length : 'N/A');

            if (!coupons || coupons.length === 0) {
                console.warn('❌ No coupons to show (empty or null)');
                return;
            }

            console.log('✅ Coupons validation passed, proceeding with', coupons.length, 'coupon(s)');

            // Find the latest bot message
            console.log('🔍 Looking for latest bot message...');
            const lastBotMessage = $('.convertybot-message.bot').last();
            console.log('Last bot message found?', lastBotMessage.length > 0);

            const messageBubble = lastBotMessage.find('.message-bubble');
            console.log('Message bubble found?', messageBubble.length > 0);

            if (messageBubble.length === 0) {
                console.error('❌ No message bubble found for coupon - cannot display');
                return;
            }

            console.log('✅ Message bubble ready, creating coupon HTML...');

            // ✅ FIX: Use shared generateCouponHtml function to avoid code duplication
            const couponsHtml = this.generateCouponHtml(coupons);

            console.log('📝 Coupon HTML created, length:', couponsHtml.length, 'characters');
            console.log('HTML preview:', couponsHtml.substring(0, 200) + '...');

            // Append coupon HTML INSIDE the message bubble
            console.log('📌 Appending coupon HTML to message bubble...');
            messageBubble.append(couponsHtml);
            console.log('✅ Coupon HTML appended successfully');

            // Scroll to show new content
            const messagesContainer = $('#convertybot-chat-messages');
            messagesContainer.scrollTop(messagesContainer[0].scrollHeight);

            console.log('========================================');
            console.log('✅ COUPONS DISPLAYED SUCCESSFULLY');
            console.log('========================================');
        },

        // Copy coupon code to clipboard
        copyCouponCode: function(code) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(() => {
                    console.log('✅ Coupon code copied:', code);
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
                console.log('✅ Coupon code copied (fallback):', code);
            } catch (err) {
                console.error('Failed to copy:', err);
            }
            document.body.removeChild(textArea);
        },

        // Add to cart functionality
        addToCart: function(productId) {
            // This would integrate with WooCommerce cart
            console.log('Adding product to cart:', productId);
            // You can customize this based on your e-commerce platform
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
                            console.debug('Notification sound disabled - could not play');
                            convertyBotConfig.soundEnabled = false;
                        });
                    } catch (fallbackError) {
                        console.debug('Audio notifications not supported');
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
            return text.replace(/[&<>"']/g, m => map[m]);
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
                return priceData || 'Prix sur demande';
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
                    console.log('🆕 Created new persistent guest ID:', guestId);
                } else {
                    console.log('📌 Using existing guest ID:', guestId);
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

                console.log('🍪 Guest ID saved to cookie for PHP access (HTTPS: ' + isHttps + ')');

                return guestId;
            } catch (error) {
                // Fallback if localStorage is not available
                console.warn('localStorage not available, using session-based guest ID');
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
                    console.warn('Could not get engagement SDK data:', e);
                }
            }

            console.log('📊 Collected engagement data:', data);
            return data;
        },

        // ✅ FIX: Detect WooCommerce product from page
        detectWooCommerceProduct: function() {
            // Check if we're on a product page
            const productElement = $('.product, .single-product, .woocommerce-product');
            if (productElement.length === 0) {
                console.log('❌ Not a product page');
                return null;
            }

            // Try to extract product info
            const productId = $('body').attr('class')?.match(/postid-(\d+)/)?.[1];
            const productName = $('.product_title, .entry-title').first().text().trim();
            const productPrice = $('.price .amount, .price').first().text().trim();
            const productImage = $('.woocommerce-product-gallery__image img, .product-image img').first().attr('src');

            if (!productName) {
                console.log('❌ Could not detect product name');
                return null;
            }

            const product = {
                id: productId || 'unknown',
                name: productName,
                price: productPrice,
                image: productImage,
                url: window.location.href
            };

            console.log('✅ Product detected:', product);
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
        loadSession: function() {
            try {
                // ✅ FIXED APPROACH: localStorage for cross-tab sharing
                // Key insight: sessionStorage is NOT shared between tabs!
                // So we use localStorage timestamps to detect browser close/reopen

                const sessionData = localStorage.getItem(this.sessionKey);
                const lastHeartbeat = localStorage.getItem('convertybot_heartbeat');
                const now = Date.now();

                // Set heartbeat for this tab (updated every time a tab is active)
                localStorage.setItem('convertybot_heartbeat', now.toString());

                if (sessionData) {
                    // Try to decrypt the data
                    const session = this.decryptData(sessionData);
                    if (!session) {
                        console.log('❌ Failed to decrypt session, creating new one');
                        localStorage.removeItem(this.sessionKey);
                        return false;
                    }

                    const lastActivity = session.lastActivity || session.createdAt;
                    const inactivityTime = now - lastActivity;
                    const sessionTimeout = 30 * 60 * 1000; // 30 minutes

                    // Check if this is a NEW browser session (browser was closed and reopened)
                    // A new browser session is detected when:
                    // 1. Session data exists but is older than 30 minutes (timeout)
                    // 2. AND there was no recent heartbeat (browser was closed)
                    const heartbeatAge = lastHeartbeat ? (now - parseInt(lastHeartbeat)) : Infinity;
                    const browserWasClosed = heartbeatAge > 60000; // No heartbeat for 1+ minute = browser was closed

                    if (inactivityTime >= sessionTimeout && browserWasClosed) {
                        // Session expired AND browser was closed - start fresh
                        console.log('🆕 New browser session detected (timeout + browser was closed)');
                        localStorage.removeItem(this.sessionKey);
                        return false;
                    }

                    if (inactivityTime < sessionTimeout) {
                        // Session is still valid - load it (works across tabs!)
                        console.log('🔄 Loading existing session:', session.sessionId, '(shared across tabs)');
                        this.sessionId = session.sessionId;
                        this.messageHistory = session.messages || [];

                        // Restore messages to UI
                        this.restoreMessages();
                        return true;
                    } else {
                        // Session timed out but browser wasn't closed
                        // This means user was inactive for 30+ min but kept browser open
                        console.log('⏰ Session expired (inactive for', Math.round(inactivityTime / 60000), 'minutes)');
                        localStorage.removeItem(this.sessionKey);
                        return false;
                    }
                }

                // No existing session found
                console.log('🆕 No existing session found, will create new one');
                return false;

            } catch (error) {
                console.error('❌ Error loading session:', error);
                return false;
            }
        },

        saveSession: function() {
            // ✅ FIX: Use localStorage for cross-tab persistence with activity tracking
            try {
                const now = Date.now();

                // Update heartbeat to show this browser is still active
                localStorage.setItem('convertybot_heartbeat', now.toString());

                const sessionData = {
                    sessionId: this.sessionId,
                    messages: this.messageHistory,
                    createdAt: this.sessionCreatedAt || now,
                    lastActivity: now // Track last activity for session timeout
                };

                // Store creation time for future saves
                if (!this.sessionCreatedAt) {
                    this.sessionCreatedAt = sessionData.createdAt;
                }

                // Encrypt the session data before saving
                const encryptedData = this.encryptData(sessionData);
                if (encryptedData) {
                    localStorage.setItem(this.sessionKey, encryptedData);
                    console.log('🔒 Session saved (shared across tabs):', this.sessionId);
                } else {
                    console.error('❌ Failed to encrypt session data');
                }
            } catch (error) {
                console.error('❌ Error saving session:', error);
            }
        },

        restoreMessages: function() {
            if (this.messageHistory.length > 0) {
                console.log('📱 Restoring', this.messageHistory.length, 'messages');
                
                // Clear current messages
                $('#convertybot-chat-messages').empty();
                
                // Add each message back to the UI
                this.messageHistory.forEach(message => {
                    this.addMessageToUI(message);
                });
                
                // Scroll to bottom
                const messagesContainer = $('#convertybot-chat-messages');
                messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
            }
        },

        createNewLocalSession: function() {
            this.sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            console.log('🆕 Created new local session:', this.sessionId);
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

            // ✅ FIX: If message has coupons, render them DIRECTLY into the message bubble
            // (Don't use showCoupons which uses a general selector that might fail during rapid restoration)
            if (message.coupons && message.coupons.length > 0 && messageBubble.length > 0) {
                console.log('📱 Restoring coupons directly:', message.coupons.length);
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