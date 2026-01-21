/**
 * Enhanced Frontend JavaScript for ConvertyBot Chatbot
 * Features: Advanced Socket.io integration, Real-time engagement tracking,
 * Progressive Web App capabilities, Mobile-first responsive design,
 * Advanced product recommendations, Dynamic coupon generation
 */

(function($) {
    'use strict';
    
    class ConvertyBotChatbot {
        constructor() {
            // Core properties
            this.sessionId = null;
            this.socket = null;
            this.isConnected = false;
            this.isReconnecting = false;
            this.reconnectAttempts = 0;
            this.maxReconnectAttempts = 5;
            
            // Message handling
            this.messageQueue = [];
            this.messageHistory = [];
            this.templates = {};
            this.sessionKey = 'convertybot_session_' + this.generateSessionId();
            this.isTyping = false;
            this.typingUsers = new Set();
            this.lastMessageId = null;
            
            // UI state
            this.currentRating = 0;
            this.isMinimized = false;
            this.unreadCount = 0;
            this.currentTheme = 'light';
            this.soundEnabled = convertyBotConfig.soundEnabled || false;
            
            // Advanced features
            // Use the new EngagementTrackingSDK if available, otherwise fall back to old tracker
            if (window.convertyBotTracker) {
                console.log('🔗 [Frontend] Using EngagementTrackingSDK', {
                    sessionId: window.convertyBotTracker.sessionId,
                    isTrackingEnabled: window.convertyBotTracker.isTrackingEnabled
                });
                this.engagementTracker = window.convertyBotTracker;

                // Add compatibility wrapper methods to match old API
                if (!this.engagementTracker._compatibilityWrapped) {
                    console.log('🔧 [Frontend] Adding compatibility wrapper to SDK');
                    const originalTrackEvent = this.engagementTracker.trackEvent.bind(this.engagementTracker);

                    // Wrap trackEvent to accept both old (type, data) and new (eventData) signatures
                    this.engagementTracker.trackEvent = function(typeOrData, data = {}) {
                        if (typeof typeOrData === 'string') {
                            // Old API: trackEvent('event_type', { data })
                            console.log('🔄 [Frontend] Tracking event (old API)', {
                                type: typeOrData,
                                data: data
                            });
                            originalTrackEvent({
                                type: typeOrData,
                                metadata: data
                            });
                        } else {
                            // New API: trackEvent({ type: 'event_type', metadata: {} })
                            console.log('🔄 [Frontend] Tracking event (new API)', typeOrData);
                            originalTrackEvent(typeOrData);
                        }
                    };

                    // Add startSession compatibility method
                    this.engagementTracker.startSession = function(sessionId) {
                        console.log('📊 [Frontend] Session started with ID:', sessionId);
                        // SDK auto-manages sessions, just log for compatibility
                    };

                    // Add sendFinalStats compatibility method
                    this.engagementTracker.sendFinalStats = function() {
                        console.log('📊 [Frontend] Sending final stats...');
                        // Force flush any pending events
                        if (this.flush) {
                            console.log('📤 [Frontend] Flushing pending events');
                            this.flush();
                        }
                    };

                    this.engagementTracker._compatibilityWrapped = true;
                    console.log('✅ [Frontend] Compatibility wrapper added successfully');
                }
            } else {
                console.warn('⚠️ [Frontend] EngagementTrackingSDK not found, using AdvancedEngagementTracker fallback');
                this.engagementTracker = new AdvancedEngagementTracker();
            }
            this.productShowcase = new ProductShowcase();
            this.couponManager = new CouponManager();
            this.conversationFlow = new ConversationFlow();
            this.userPreferences = new UserPreferences();
            
            // Performance monitoring
            this.performanceMetrics = {
                connectionTime: 0,
                averageResponseTime: 0,
                totalMessages: 0,
                failedMessages: 0
            };
            
            // Mobile detection
            this.isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
            this.isTablet = /iPad|Android|Tablet/i.test(navigator.userAgent) && !this.isMobile;
            this.isTouchDevice = 'ontouchstart' in window;
            
            // Initialize immediately
            this.init();
        }

        async init() {
            try {
                // Load user preferences first
                await this.userPreferences.load();
                
                // Load existing session if available
                await this.loadSession();
                
                // Initialize components
                this.loadTemplates();
                this.setupTheme();
                this.setupAccessibility();
                this.bindEvents();
                this.setupTouchGestures();
                this.setupKeyboardNavigation();
                this.setupServiceWorker();
                
                // Initialize advanced features
                this.engagementTracker.init();
                this.productShowcase.init();
                this.couponManager.init();
                this.conversationFlow.init();
                
                // Start connection
                await this.initSocket();
                await this.startSession();
                
                // Show widget with animation
                this.showWidget();
                
                // Auto-open logic
                if (convertyBotFrontend.options.autoOpen && !this.userPreferences.get('hasSeenChat')) {
                    setTimeout(() => {
                        this.openChat();
                        this.userPreferences.set('hasSeenChat', true);
                    }, convertyBotFrontend.options.autoOpenDelay || 3000);
                }
                
                // Setup performance monitoring
                this.startPerformanceMonitoring();
                
                console.log('ConvertyBot Chatbot initialized successfully');
                
            } catch (error) {
                console.error('Failed to initialize chatbot:', error);
                this.showError('Failed to initialize chat. Please refresh the page.');
            }
        }
        
        showWidget() {
            const $widget = $('#convertybot-chatbot');
            $widget.addClass('fade-in').show();
            
            // Add entrance animation
            setTimeout(() => {
                $widget.find('.chatbot-toggle').addClass('bounce-in');
            }, 500);
        }

        setupTheme() {
            const savedTheme = this.userPreferences.get('theme') || 'light';
            this.setTheme(savedTheme);
            
            // Listen for system theme changes
            if (window.matchMedia) {
                window.matchMedia('(prefers-color-scheme: dark)').addListener((e) => {
                    if (!this.userPreferences.get('theme')) {
                        this.setTheme(e.matches ? 'dark' : 'light');
                    }
                });
            }
        }

        setTheme(theme) {
            this.currentTheme = theme;
            $('#convertybot-chatbot').attr('data-theme', theme);
            this.userPreferences.set('theme', theme);
        }

        setupAccessibility() {
            // Add ARIA labels
            $('#chatbot-toggle').attr({
                'aria-label': convertyBotFrontend.strings.toggle_chat || 'Toggle chat window',
                'role': 'button',
                'tabindex': '0'
            });
            
            $('#chat-message-input').attr({
                'aria-label': convertyBotFrontend.strings.message_input || 'Type your message'
            });
            
            // Add keyboard navigation
            $('#chatbot-messages').attr({
                'role': 'log',
                'aria-live': 'polite',
                'aria-label': 'Chat messages'
            });
        }

        setupKeyboardNavigation() {
            // ESC to close chat
            $(document).on('keydown', (e) => {
                if (e.key === 'Escape' && $('#chatbot-window').hasClass('active')) {
                    this.closeChat();
                }
            });
            
            // Enter on toggle button
            $('#chatbot-toggle').on('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    this.toggleChat();
                }
            });
        }

        setupTouchGestures() {
            if (!this.isTouchDevice) return;
            
            let startY, currentY, isDragging = false;
            const $window = $('#chatbot-window');
            
            // Swipe down to minimize on mobile
            $window.on('touchstart', (e) => {
                startY = e.touches[0].clientY;
                isDragging = true;
            });
            
            $window.on('touchmove', (e) => {
                if (!isDragging) return;
                currentY = e.touches[0].clientY;
                const deltaY = currentY - startY;
                
                if (deltaY > 50 && Math.abs(deltaY) > 30) {
                    this.minimizeChat();
                    isDragging = false;
                }
            });
            
            $window.on('touchend', () => {
                isDragging = false;
            });
        }

        setupServiceWorker() {
            if ('serviceWorker' in navigator && convertyBotFrontend.options.enablePWA) {
                navigator.serviceWorker.register(convertyBotFrontend.serviceWorkerUrl)
                    .then((registration) => {
                        console.log('Service Worker registered:', registration);
                    })
                    .catch((error) => {
                        console.log('Service Worker registration failed:', error);
                    });
            }
        }

        async initSocket() {
            if (!convertyBotFrontend.socketUrl) {
                console.warn('ConvertyBot: Socket URL not configured');
                return;
            }
            
            try {
                const connectionStart = performance.now();
                
                // Enhanced socket configuration
                this.socket = io(convertyBotFrontend.socketUrl, {
                    transports: ['websocket', 'polling'],
                    timeout: 10000,
                    reconnection: true,
                    reconnectionDelay: 1000,
                    reconnectionAttempts: this.maxReconnectAttempts,
                    auth: {
                        token: convertyBotFrontend.authToken || null
                    },
                    query: {
                        siteId: convertyBotFrontend.siteId,
                        sessionId: this.sessionId,
                        userAgent: navigator.userAgent,
                        viewport: `${window.innerWidth}x${window.innerHeight}`,
                        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone
                    }
                });
                
                // Connection events
                this.socket.on('connect', () => {
                    const connectionTime = performance.now() - connectionStart;
                    this.performanceMetrics.connectionTime = connectionTime;
                    
                    console.log(`ConvertyBot: Connected in ${connectionTime.toFixed(2)}ms`);
                    this.isConnected = true;
                    this.isReconnecting = false;
                    this.reconnectAttempts = 0;
                    this.updateConnectionStatus('online');
                    this.processMessageQueue();
                    
                    // Play connection sound
                    this.playSound('connect');
                });
                
                this.socket.on('disconnect', (reason) => {
                    console.log('ConvertyBot: Disconnected -', reason);
                    this.isConnected = false;
                    this.updateConnectionStatus('offline');
                    
                    if (reason === 'io server disconnect') {
                        this.showError('Connection closed by server');
                    } else {
                        this.attemptReconnection();
                    }
                });
                
                this.socket.on('connect_error', (error) => {
                    console.error('Connection error:', error);
                    this.handleConnectionError(error);
                });
                
                this.socket.on('reconnect_attempt', (attemptNumber) => {
                    this.reconnectAttempts = attemptNumber;
                    this.updateConnectionStatus('reconnecting', attemptNumber);
                });
                
                this.socket.on('reconnect_failed', () => {
                    this.isReconnecting = false;
                    this.updateConnectionStatus('failed');
                    this.showError('Failed to reconnect. Please refresh the page.');
                });
                
                // Enhanced message handling
                this.socket.on('message:received', (data) => {
                    this.handleIncomingMessage(data);
                });
                
                this.socket.on('typing:start', (data) => {
                    this.handleTypingStart(data);
                });
                
                this.socket.on('typing:stop', (data) => {
                    this.handleTypingStop(data);
                });
                
                this.socket.on('typing:user_start', (data) => {
                    this.handleUserTypingStart(data);
                });
                
                this.socket.on('typing:user_stop', (data) => {
                    this.handleUserTypingStop(data);
                });
                
                // Product and coupon events
                this.socket.on('products:show', (data) => {
                    this.productShowcase.showProducts(data.products);
                });
                
                this.socket.on('coupon:generated', (data) => {
                    this.couponManager.showCoupon(data.coupon);
                });
                
                // Session events
                this.socket.on('session:info', (data) => {
                    this.handleSessionInfo(data);
                });
                
                this.socket.on('session:ended', (data) => {
                    this.handleSessionEnd(data);
                });
                
                this.socket.on('session:transfer_requested', (data) => {
                    this.handleTransferRequest(data);
                });
                
                // Error handling
                this.socket.on('error', (error) => {
                    console.error('Socket error:', error);
                    this.showError(error.message || 'Connection error occurred');
                });
                
                this.socket.on('message:error', (error) => {
                    this.handleMessageError(error);
                });
                
            } catch (error) {
                console.error('ConvertyBot: Failed to initialize socket connection', error);
                this.showError('Failed to establish connection');
            }
        }

        handleConnectionError(error) {
            console.error('Connection error:', error.message);
            this.updateConnectionStatus('error');
            
            if (this.reconnectAttempts < this.maxReconnectAttempts) {
                this.attemptReconnection();
            } else {
                this.showError('Cannot connect to chat service. Please check your internet connection.');
            }
        }

        attemptReconnection() {
            if (this.isReconnecting) return;
            
            this.isReconnecting = true;
            this.updateConnectionStatus('reconnecting', this.reconnectAttempts + 1);
            
            // Use exponential backoff
            const delay = Math.min(1000 * Math.pow(2, this.reconnectAttempts), 30000);
            
            setTimeout(() => {
                if (this.socket) {
                    this.socket.connect();
                }
            }, delay);
        }

        loadTemplates() {
            $('script[type="text/template"]').each((index, element) => {
                const $element = $(element);
                const id = $element.attr('id');
                this.templates[id] = $element.html();
            });
        }
        
        bindEvents() {
            // Enhanced chat controls
            $('#chatbot-toggle').on('click', () => this.toggleChat());
            $('#close-chat').on('click', () => this.closeChat());
            $('#minimize-chat').on('click', () => this.minimizeChat());
            
            // Enhanced message sending
            $('#send-message-btn').on('click', () => this.sendMessage());
            $('#chat-message-input').on('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    this.sendMessage();
                } else if (e.key === 'Enter' && e.shiftKey) {
                    // Allow new line
                    return;
                }
            });
            
            // Enhanced input handling
            $('#chat-message-input').on('input', (e) => {
                this.autoResizeTextarea(e.target);
                this.handleTyping();
            });
            
            $('#chat-message-input').on('focus', () => {
                this.engagementTracker.trackEvent('input_focus');
            });
            
            // Advanced UI interactions
            $(document).on('click', '.message-text', (e) => {
                this.handleMessageClick(e);
            });
            
            $(document).on('click', '.quick-action-btn', (e) => {
                this.handleQuickAction($(e.target).data('action'));
            });
            
            // Product interactions
            $(document).on('click', '.product-card, .product-inline', (e) => {
                const productId = $(e.currentTarget).data('product-id');
                this.handleProductClick(productId, e);
            });
            
            // Handle product links to save session before navigation
            $(document).on('click', '.product-card a, .product-inline a, .btn-view, .btn-view-modern', (e) => {
                // Save session before navigation
                this.saveSession();
                console.log('💾 Session saved before product navigation');
            });
            
            $(document).on('click', '.add-to-cart-btn', (e) => {
                e.stopPropagation();
                const productId = $(e.target).data('product-id');
                this.addToCart(productId);
            });
            
            // Coupon interactions
            $(document).on('click', '.copy-code-btn', (e) => {
                e.stopPropagation();
                const code = $(e.target).data('code');
                this.copyCouponCode(code);
            });
            
            $(document).on('click', '.apply-coupon-btn', (e) => {
                e.stopPropagation();
                const code = $(e.target).data('code');
                this.applyCoupon(code);
            });
            
            // Rating system
            $('#rating-stars .star').on('click', (e) => {
                const rating = parseInt($(e.target).data('rating'));
                this.setRating(rating);
            });
            
            $('#rating-stars .star').on('mouseenter', (e) => {
                const rating = parseInt($(e.target).data('rating'));
                this.previewRating(rating);
            });
            
            $('#rating-stars').on('mouseleave', () => {
                this.previewRating(this.currentRating);
            });
            
            $('#submit-rating').on('click', () => this.submitRating());
            $('#skip-rating').on('click', () => this.skipRating());
            
            // Showcase controls
            $('#close-showcase').on('click', () => this.productShowcase.hide());
            $('#showcase-filter').on('input', (e) => {
                this.productShowcase.filter(e.target.value);
            });
            
            // Window events
            $(window).on('resize', () => this.handleResize());
            $(window).on('beforeunload', () => this.handleBeforeUnload());
            $(window).on('focus', () => this.handleWindowFocus());
            $(window).on('blur', () => this.handleWindowBlur());
            
            // Intersection observer for engagement tracking
            this.setupIntersectionObserver();
        }

        setupIntersectionObserver() {
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.target.id === 'convertybot-chatbot') {
                            if (entry.isIntersecting) {
                                this.engagementTracker.trackEvent('widget_visible');
                            } else {
                                this.engagementTracker.trackEvent('widget_hidden');
                            }
                        }
                    });
                }, { threshold: 0.1 });
                
                observer.observe(document.getElementById('convertybot-chatbot'));
            }
        }

        async startSession() {
            const userData = {
                user_email: convertyBotFrontend.user.email,
                current_page: convertyBotFrontend.currentPage,
                nonce: convertyBotFrontend.nonce,
                device_info: {
                    isMobile: this.isMobile,
                    isTablet: this.isTablet,
                    isTouchDevice: this.isTouchDevice,
                    viewport: `${window.innerWidth}x${window.innerHeight}`,
                    userAgent: navigator.userAgent,
                    language: navigator.language,
                    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone
                },
                preferences: await this.userPreferences.getAll()
            };
            
            try {
                const response = await $.ajax({
                    url: convertyBotFrontend.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'convertybot_start_chat_session',
                        ...userData
                    }
                });
                
                if (response.success) {
                    this.sessionId = response.data.session_id;
                    console.log('ConvertyBot: Session started', this.sessionId);
                    
                    // Join socket room if connected
                    if (this.socket && this.isConnected) {
                        this.socket.emit('join_session', {
                            session_id: this.sessionId
                        });
                    }
                    
                    // Start engagement tracking
                    this.engagementTracker.startSession(this.sessionId);
                    
                    // Load conversation history
                    await this.loadConversationHistory();
                    
                } else {
                    throw new Error(response.data || 'Failed to start session');
                }
                
            } catch (error) {
                console.error('Failed to start session:', error);
                this.showError('Failed to start chat session');
            }
        }

        async loadConversationHistory() {
            if (!this.sessionId || !this.socket || !this.isConnected) return;
            
            try {
                this.socket.emit('messages:history', { limit: 20 }, (response) => {
                    if (response.success && response.messages) {
                        response.messages.reverse().forEach(message => {
                            this.addMessageToHistory(message);
                        });
                        this.scrollToBottom();
                    }
                });
            } catch (error) {
                console.error('Failed to load conversation history:', error);
            }
        }

        addMessageToHistory(message) {
            const timestamp = new Date(message.timestamp).toLocaleTimeString([], {
                hour: '2-digit', 
                minute: '2-digit'
            });
            
            const templateId = message.type === 'user' ? 'user-message-template' : 'bot-message-template';
            const messageHtml = this.renderTemplate(templateId, {
                message: message.content,
                time: timestamp,
                messageId: message.id
            });
            
            $('#chatbot-messages').append(messageHtml);
            this.messageHistory.push(message);
            
            // Save session after adding message
            this.saveSession();
        }

        toggleChat() {
            const $window = $('#chatbot-window');
            
            if ($window.hasClass('active')) {
                this.closeChat();
            } else {
                this.openChat();
            }
        }
        
        openChat() {
            $('#chatbot-window').addClass('active');
            $('#chatbot-toggle').addClass('active');
            this.resetUnreadCount();
            this.isMinimized = false;
            
            // Focus input with delay for animation
            setTimeout(() => {
                $('#chat-message-input').focus();
            }, 300);
            
            // Track engagement
            this.engagementTracker.trackEvent('chat_opened');
            this.playSound('open');
            
            // Trigger welcome flow if needed
            this.conversationFlow.onChatOpen();
        }
        
        closeChat() {
            $('#chatbot-window').removeClass('active');
            $('#chatbot-toggle').removeClass('active');
            this.productShowcase.hide();
            this.couponManager.hideAll();
            
            // Show rating modal if session has messages and feedback hasn't been handled for this conversation
            if (this.shouldShowRatingModal()) {
                setTimeout(() => {
                    this.showRatingModal();
                }, 500);
            }
            
            this.engagementTracker.trackEvent('chat_closed');
            this.conversationFlow.onChatClose();
        }
        
        minimizeChat() {
            this.closeChat();
            this.isMinimized = true;
            this.engagementTracker.trackEvent('chat_minimized');
        }

        shouldShowRatingModal() {
            const messageCount = this.getMessageCount();
            
            // Don't show modal if there aren't enough messages for meaningful interaction
            if (messageCount < 3) {
                return false;
            }
            
            // Check if feedback has already been handled for this session
            if (this.sessionId && this.isFeedbackHandled(this.sessionId)) {
                return false;
            }
            
            // Check global rating cooldown (optional: respect user's general feedback frequency preference)
            const lastRating = this.userPreferences.get('lastRatingDate');
            const daysSinceRating = lastRating ? 
                (Date.now() - new Date(lastRating).getTime()) / (1000 * 60 * 60 * 24) : 999;
            
            // If user gave feedback recently, respect a longer cooldown period
            if (daysSinceRating < 1) {
                return false;
            }
            
            return true;
        }

        /**
         * Check if feedback has been handled (submitted or declined) for a specific conversation
         */
        isFeedbackHandled(sessionId) {
            if (!sessionId) return false;
            
            try {
                const handledFeedback = JSON.parse(localStorage.getItem('convertybot_handled_feedback') || '{}');
                return handledFeedback[sessionId] || false;
            } catch (error) {
                console.warn('Failed to check feedback status:', error);
                return false;
            }
        }

        /**
         * Mark feedback as handled for a specific conversation
         */
        markFeedbackHandled(sessionId, action = 'completed') {
            if (!sessionId) return;
            
            try {
                const handledFeedback = JSON.parse(localStorage.getItem('convertybot_handled_feedback') || '{}');
                handledFeedback[sessionId] = {
                    handled: true,
                    action: action, // 'submitted', 'skipped'
                    timestamp: Date.now(),
                    date: new Date().toISOString()
                };
                
                // Cleanup old entries (keep only last 50 sessions to prevent storage bloat)
                const entries = Object.entries(handledFeedback);
                if (entries.length > 50) {
                    // Sort by timestamp and keep newest 50
                    const sortedEntries = entries
                        .sort(([,a], [,b]) => (b.timestamp || 0) - (a.timestamp || 0))
                        .slice(0, 50);
                    
                    const cleanedFeedback = Object.fromEntries(sortedEntries);
                    localStorage.setItem('convertybot_handled_feedback', JSON.stringify(cleanedFeedback));
                } else {
                    localStorage.setItem('convertybot_handled_feedback', JSON.stringify(handledFeedback));
                }
                
                console.log(`Feedback marked as handled for session ${sessionId} (${action})`);
            } catch (error) {
                console.warn('Failed to mark feedback as handled:', error);
            }
        }

        handleTyping() {
            if (this.socket && this.isConnected) {
                // Emit typing start
                this.socket.emit('typing:start');
                
                // Clear existing timeout
                clearTimeout(this.typingTimeout);
                
                // Set timeout to stop typing
                this.typingTimeout = setTimeout(() => {
                    if (this.socket && this.isConnected) {
                        this.socket.emit('typing:stop');
                    }
                }, 1000);
            }
        }

        sendMessage() {
            const $input = $('#chat-message-input');
            const message = $input.val().trim();
            
            if (!message || !this.sessionId) {
                return;
            }
            
            if (message.length > 2000) {
                this.showError('Message is too long. Please keep it under 2000 characters.');
                return;
            }
            
            // Clear input and stop typing
            $input.val('');
            this.autoResizeTextarea($input[0]);
            
            if (this.socket && this.isConnected) {
                this.socket.emit('typing:stop');
            }
            
            // Add user message immediately
            const timestamp = new Date();
            const userMessage = {
                id: 'temp_' + Date.now(),
                type: 'user',
                content: message,
                timestamp: timestamp,
                status: 'sending'
            };
            
            this.addMessage(userMessage);
            this.engagementTracker.trackEvent('message_sent', { length: message.length });
            
            // Disable send button temporarily
            this.setSendButtonState(false);
            
            // Send via socket or fallback to AJAX
            const messageData = {
                content: message,
                metadata: {
                    timestamp: timestamp.toISOString(),
                    device: this.isMobile ? 'mobile' : 'desktop'
                }
            };
            
            const requestStart = performance.now();
            
            if (this.socket && this.isConnected) {
                this.socket.emit('message:send', messageData, (response) => {
                    const responseTime = performance.now() - requestStart;
                    this.updatePerformanceMetrics('response_time', responseTime);
                    
                    if (response.error) {
                        this.handleMessageError(response.error, userMessage.id);
                    } else {
                        this.updateMessageStatus(userMessage.id, 'sent');
                    }
                    
                    this.setSendButtonState(true);
                });
            } else {
                // Fallback to AJAX
                this.sendMessageAjax(messageData, userMessage.id, requestStart);
            }
        }

        sendMessageAjax(messageData, tempMessageId, requestStart) {
            $.ajax({
                url: convertyBotFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_send_message',
                    session_id: this.sessionId,
                    nonce: convertyBotFrontend.nonce,
                    ...messageData
                },
                success: (response) => {
                    const responseTime = performance.now() - requestStart;
                    this.updatePerformanceMetrics('response_time', responseTime);
                    
                    if (response.success) {
                        this.updateMessageStatus(tempMessageId, 'sent');
                        this.handleIncomingMessage({
                            ...response.data,
                            sender: 'ai-bot'
                        });
                    } else {
                        this.handleMessageError(response.data || 'Failed to send message', tempMessageId);
                    }
                },
                error: (xhr, status, error) => {
                    console.error('AJAX message failed:', error);
                    this.handleMessageError(convertyBotFrontend.strings.connection_error, tempMessageId);
                },
                complete: () => {
                    this.setSendButtonState(true);
                }
            });
        }

        handleIncomingMessage(data) {
            // Extract AI response content from backend response structure
            let content = data.content;
            let metadata = data.metadata || {};
            
            if (data.ai_response && data.ai_response.message) {
                content = data.ai_response.message;
                
                // CRITICAL FIX: Clean any embedded template HTML from message content
                // The backend should not send template HTML in message content
                content = this.cleanMessageContent(content);
                
                // Extract metadata from AI response, but avoid double-merging products
                if (data.ai_response.metadata) {
                    metadata = { ...metadata, ...data.ai_response.metadata };
                }
            }
            
            // SPECIFIC FIX: If this is a welcome message, don't add products
            const isWelcomeMessage = content && (
                content.includes("personal shopping assistant") ||
                content.includes("How can I help you find the perfect product today") ||
                (metadata && metadata.welcome === true)
            );
            
            if (isWelcomeMessage) {
                console.log('🚫 Welcome message detected - removing products');
                metadata.products = [];
            }
            
            // Consolidate products from all sources to prevent duplication
            let allProducts = [];
            
            // Collect products from different sources
            if (metadata.products && Array.isArray(metadata.products)) {
                allProducts = allProducts.concat(metadata.products);
            }
            if (data.ai_response && data.ai_response.products && Array.isArray(data.ai_response.products)) {
                allProducts = allProducts.concat(data.ai_response.products);
            }
            if (metadata.product_recommendations && Array.isArray(metadata.product_recommendations)) {
                allProducts = allProducts.concat(metadata.product_recommendations);
            }
            
            // Remove duplicates and set single products array
            if (allProducts.length > 0) {
                const uniqueProducts = allProducts.filter((product, index, array) => 
                    array.findIndex(p => (p.id || p.product_id) === (product.id || product.product_id)) === index
                );
                
                // Clear individual product arrays to prevent duplication
                metadata = {
                    ...metadata,
                    products: uniqueProducts
                };
                
                // Remove duplicate fields
                delete metadata.product_recommendations;
                if (data.ai_response) {
                    delete data.ai_response.products;
                }
            }
            
            const message = {
                id: data.id || data.ai_response?.id || 'bot_' + Date.now(),
                type: data.sender === 'ai-bot' ? 'bot' : 'user',
                content: content,
                timestamp: new Date(data.timestamp || data.ai_response?.timestamp || Date.now()),
                metadata: metadata
            };
            
            // Add message to UI
            this.addMessage(message);
            
            // Handle special message types from the consolidated metadata
            // CRITICAL: Only process if there are actually products in metadata
            // This prevents duplication when content was already cleaned
            if (metadata && metadata.products && metadata.products.length > 0) {
                this.handleMessageMetadata(metadata, message);
            }
            
            // Play notification sound if chat is minimized
            if (this.isMinimized || !document.hasFocus()) {
                this.playSound('message');
                this.incrementUnreadCount();
            }
            
            // Update conversation flow
            this.conversationFlow.onMessageReceived(message);
        }

        handleMessageMetadata(metadata, message) {
            // Handle products - only render once, avoid duplication
            if (metadata.products && metadata.products.length > 0) {
                // Always render products using enhanced templates for better visibility
                this.renderProductsInMessage(metadata.products, message);
            }
            
            // Handle coupons
            if (metadata.coupons && metadata.coupons.length > 0) {
                metadata.coupons.forEach(coupon => {
                    this.couponManager.addCouponToChat(coupon);
                });
            }
            
            // Handle typing indicators
            if (metadata.typing) {
                this.showTypingIndicator();
            } else {
                this.hideTypingIndicator();
            }
        }
        
        renderProductsInMessage(products, message) {
            if (products.length === 0) return;
            
            // Remove duplicates based on product ID
            const uniqueProducts = products.filter((product, index, array) => 
                array.findIndex(p => p.id === product.id) === index
            );
            
            // Show max 5 products inline for better UX
            const displayProducts = uniqueProducts.slice(0, 5);
            const hasMoreProducts = uniqueProducts.length > 5;
            
            let productHtml = '';
            
            // Use enhanced product cards for better visual appeal
            displayProducts.forEach(product => {
                // Ensure all required data is available with proper fallbacks
                const productData = this.normalizeProductData(product);
                productHtml += this.renderTemplate('product-card-enhanced-inline-template', productData);
            });
            
            // Add "See More" button if there are more products
            let seeMoreButton = '';
            if (hasMoreProducts) {
                const remainingCount = uniqueProducts.length - 5;
                // Store products for later access
                this.currentProducts = uniqueProducts;
                
                seeMoreButton = `
                    <div class="see-more-products">
                        <button class="see-more-btn">
                            <span class="emoji" draggable="false" role="img" aria-label="Search">🔍</span>
                            <span>See ${remainingCount} More</span>
                        </button>
                    </div>
                `;
            }
            
            // Append products and see more button to the message
            const $lastMessage = $('#chatbot-messages .message:last-child .message-content');
            $lastMessage.append(`
                <div class="products-showcase-inline">
                    <div class="products-grid-inline">
                        ${productHtml}
                    </div>
                    ${seeMoreButton}
                </div>
            `);
            
            // Bind click event for "See More" button
            if (hasMoreProducts) {
                this.bindSeeMoreProductsEvent();
            }
        }

        normalizeProductData(product) {
            // Normalize product data with proper fallbacks and formatting
            const price = product.price || product.regular_price || 0;
            const salePrice = product.sale_price;
            
            // Generate proper price HTML with currency
            const currency = product.currency || 'USD';
            let priceHtml = '';
            if (salePrice && parseFloat(salePrice) < parseFloat(price)) {
                priceHtml = `<span class="price-sale">${currency}${salePrice}</span> <span class="price-regular">${currency}${price}</span>`;
            } else if (price > 0) {
                priceHtml = `<span class="current-price">${currency}${price}</span>`;
            } else {
                priceHtml = '<span class="price-request">Price on request</span>';
            }
            
            // Generate star rating HTML
            const rating = parseFloat(product.rating || product.average_rating || 0);
            let ratingHtml = '';
            for (let i = 1; i <= 5; i++) {
                if (i <= rating) {
                    ratingHtml += '★';
                } else if (i - rating < 1) {
                    ratingHtml += '☆'; // Half star approximation
                } else {
                    ratingHtml += '☆';
                }
            }
            
            // Properly format all product fields
            const normalizedProduct = {
                ...product,
                // Essential IDs
                product_id: product.id || product.product_id || 'unknown',
                id: product.id || product.product_id || 'unknown',
                
                // Basic info
                name: product.name || product.title || 'Product Name',
                image_url: product.image_url || product.image || product.featured_image || '/wp-content/uploads/woocommerce-placeholder.png',
                
                // Pricing
                price: price,
                price_html: priceHtml,
                currency: currency,
                sale_price: salePrice,
                regular_price: price,
                on_sale: salePrice && parseFloat(salePrice) < parseFloat(price),
                
                // Rating & Reviews  
                rating: rating,
                rating_html: ratingHtml,
                review_count: product.review_count || product.rating_count || 0,
                
                // Availability
                in_stock: product.in_stock !== false && product.stock_status !== 'outofstock',
                stock_status: product.stock_status || (product.in_stock !== false ? 'instock' : 'outofstock'),
                availability_text: product.availability_text || (product.in_stock !== false ? 'In Stock' : 'Out of Stock'),
                
                // Additional info
                short_description: product.short_description || product.excerpt || product.description || '',
                permalink: product.permalink || product.url || '#',
                categories: product.categories || (product.category_list ? product.category_list.join(', ') : ''),
                badge: product.badge || (salePrice && parseFloat(salePrice) < parseFloat(price) ? 'Sale' : ''),
            };
            
            console.log('🔧 Normalized product:', normalizedProduct.name, {
                price_html: normalizedProduct.price_html,
                rating_html: normalizedProduct.rating_html,
                availability_text: normalizedProduct.availability_text
            });
            
            return normalizedProduct;
        }
        
        bindSeeMoreProductsEvent() {
            $(document).off('click', '.see-more-btn').on('click', '.see-more-btn', (e) => {
                e.preventDefault();
                
                // Use the stored products data instead of parsing from HTML
                if (this.currentProducts && Array.isArray(this.currentProducts)) {
                    this.showProductsShowcasePage(this.currentProducts);
                } else {
                    console.error('No products data available');
                }
            });
        }
        
        showProductsShowcasePage(products) {
            // Create modal/overlay for product showcase
            const showcaseHtml = this.createProductsShowcaseModal(products);
            $('body').append(showcaseHtml);
            
            // Show with animation
            setTimeout(() => {
                $('.products-showcase-modal').addClass('active');
            }, 10);
            
            // Bind close events
            this.bindShowcaseModalEvents();
        }
        
        createProductsShowcaseModal(products) {
            // Generate product cards HTML with normalized data
            let productsHtml = '';
            products.forEach(product => {
                const productData = this.normalizeProductData(product);
                productsHtml += this.renderTemplate('product-card-enhanced-template', productData);
            });
            
            return `
                <div class="products-showcase-modal">
                    <div class="showcase-modal-overlay"></div>
                    <div class="showcase-modal-container">
                        <div class="showcase-modal-header">
                            <h2 class="showcase-title">
                                <span class="title-icon">🛍️</span>
                                Product Recommendations
                                <span class="product-count">${products.length} items found</span>
                            </h2>
                            <button class="showcase-close-btn" aria-label="Close">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <line x1="18" y1="6" x2="6" y2="18"></line>
                                    <line x1="6" y1="6" x2="18" y2="18"></line>
                                </svg>
                            </button>
                        </div>
                        <div class="showcase-modal-content">
                            <div class="products-grid">
                                ${productsHtml}
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }
        
        bindShowcaseModalEvents() {
            // Close on overlay click or close button
            $(document).off('click', '.showcase-modal-overlay, .showcase-close-btn')
                      .on('click', '.showcase-modal-overlay, .showcase-close-btn', (e) => {
                if (e.target === e.currentTarget || $(e.target).closest('.showcase-close-btn').length) {
                    this.closeProductsShowcaseModal();
                }
            });
            
            // Close on escape key
            $(document).off('keydown.showcase').on('keydown.showcase', (e) => {
                if (e.key === 'Escape') {
                    this.closeProductsShowcaseModal();
                }
            });
        }
        
        closeProductsShowcaseModal() {
            $('.products-showcase-modal').removeClass('active');
            setTimeout(() => {
                $('.products-showcase-modal').remove();
                $(document).off('keydown.showcase');
            }, 300);
        }

        showInlineProducts(products, messageId) {
            const $message = $(`.message[data-message-id="${messageId}"] .message-text`);
            
            products.forEach(product => {
                const productHtml = this.renderTemplate('product-inline-template', {
                    ...product,
                    product_id: product.id,
                    image_url: product.image || product.featured_image,
                    price: product.price_html || product.price,
                    permalink: product.url || product.permalink
                });
                $message.append(productHtml);
            });
        }

        showQuickActions(actions) {
            const $container = $('#quick-actions');
            $container.empty();
            
            actions.forEach(action => {
                const $button = $(`
                    <button class="quick-action-btn" data-action="${action.id}">
                        ${action.icon ? `<span class="action-icon">${action.icon}</span>` : ''}
                        ${action.text}
                    </button>
                `);
                $container.append($button);
            });
            
            $container.show();
        }

        handleQuickAction(actionId) {
            this.engagementTracker.trackEvent('quick_action', { action: actionId });
            
            // Send action as message
            const actionText = $(`[data-action="${actionId}"]`).text().trim();
            $('#chat-message-input').val(actionText);
            this.sendMessage();
            
            // Hide quick actions
            $('#quick-actions').hide();
        }

        addMessage(message) {
            const timestamp = new Date(message.timestamp).toLocaleTimeString([], {
                hour: '2-digit', 
                minute: '2-digit'
            });
            
            const templateId = message.type === 'user' ? 'user-message-template' : 'bot-message-template';
            const messageHtml = this.renderTemplate(templateId, {
                message: message.content,
                time: timestamp,
                messageId: message.id,
                status: message.status || 'sent'
            });
            
            $('#chatbot-messages').append(messageHtml);
            this.scrollToBottom();
            this.messageHistory.push(message);
            
            // Save session after adding message
            this.saveSession();
            
            // Update performance metrics
            this.performanceMetrics.totalMessages++;
        }

        updateMessageStatus(messageId, status) {
            $(`.message[data-message-id="${messageId}"]`)
                .attr('data-status', status)
                .find('.message-status')
                .removeClass('sending sent failed')
                .addClass(status);
        }

        handleMessageError(error, messageId) {
            console.error('Message error:', error);
            
            if (messageId) {
                this.updateMessageStatus(messageId, 'failed');
            }
            
            this.showError(error);
            this.performanceMetrics.failedMessages++;
        }

        handleTypingStart(data) {
            if (data.userId !== 'ai-bot') return;
            this.showTypingIndicator();
        }

        handleTypingStop(data) {
            if (data.userId !== 'ai-bot') return;
            this.hideTypingIndicator();
        }

        handleUserTypingStart(data) {
            this.typingUsers.add(data.userId);
            this.updateTypingIndicator();
        }

        handleUserTypingStop(data) {
            this.typingUsers.delete(data.userId);
            this.updateTypingIndicator();
        }

        updateTypingIndicator() {
            const typingCount = this.typingUsers.size;
            const $indicator = $('#typing-users-indicator');
            
            if (typingCount > 0) {
                let text = '';
                if (typingCount === 1) {
                    text = 'Someone is typing...';
                } else {
                    text = `${typingCount} people are typing...`;
                }
                $indicator.text(text).show();
            } else {
                $indicator.hide();
            }
        }

        showTypingIndicator() {
            if (!this.isTyping) {
                $('#typing-indicator').show();
                this.scrollToBottom();
                this.isTyping = true;
            }
        }
        
        hideTypingIndicator() {
            $('#typing-indicator').hide();
            this.isTyping = false;
        }

        renderTemplate(templateId, data) {
            let template = this.templates[templateId];
            if (!template) {
                console.error('Template not found:', templateId);
                return '';
            }
            
            // Enhanced template processing with Handlebars/Mustache-like syntax
            return this.processTemplate(template, data);
        }
        
        /**
         * Process template with Handlebars/Mustache-like syntax
         */
        processTemplate(template, data) {
            let output = template;
            
            // Process conditional blocks {{#condition}} ... {{/condition}}
            output = output.replace(/\{\{#(\w+)\}\}(.*?)\{\{\/\1\}\}/gs, (match, condition, content) => {
                const value = this.getNestedValue(data, condition);
                if (value && value !== '' && value !== false && value !== null && value !== undefined) {
                    return this.processTemplate(content, data);
                }
                return '';
            });
            
            // Process inverse conditional blocks {{^condition}} ... {{/condition}}
            output = output.replace(/\{\{\^(\w+)\}\}(.*?)\{\{\/\1\}\}/gs, (match, condition, content) => {
                const value = this.getNestedValue(data, condition);
                if (!value || value === '' || value === false || value === null || value === undefined) {
                    return this.processTemplate(content, data);
                }
                return '';
            });
            
            // Process triple-brace variables (unescaped HTML) {{{variable}}}
            output = output.replace(/\{\{\{(\w+(?:\.\w+)*)\}\}\}/g, (match, key) => {
                const value = this.getNestedValue(data, key);
                return value || '';
            });
            
            // Process double-brace variables (escaped) {{variable}}
            output = output.replace(/\{\{(\w+(?:\.\w+)*)\}\}/g, (match, key) => {
                const value = this.getNestedValue(data, key);
                return this.escapeHtml(value || '');
            });
            
            return output;
        }

        escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        getNestedValue(obj, path) {
            return path.split('.').reduce((current, key) => current?.[key], obj);
        }

        cleanMessageContent(content) {
            // CRITICAL: Remove ALL product-related HTML from message content
            // Products should ONLY be added via metadata, never embedded in message text
            
            if (typeof content !== 'string') return content;
            
            console.log('🧹 Cleaning message content. Original length:', content.length);
            
            // Remove ALL product card HTML completely - use more aggressive regex
            // This regex will match everything from opening <div class="product-card to the last </div>
            content = content.replace(/<div class="product-card-enhanced-inline"[\s\S]*?(?:<\/div>\s*){1,}/g, '');
            
            // Backup: remove any remaining product-related divs
            content = content.replace(/<div[^>]*class="[^"]*product[^"]*"[^>]*>[\s\S]*?<\/div>/gi, '');
            
            // Remove see-more containers completely
            content = content.replace(/<div[^>]*class="[^"]*see-more[^"]*"[^>]*>[\s\S]*?<\/div>/gi, '');
            
            // Remove template variables completely
            content = content.replace(/\{\{[^}]*\}\}/g, '');
            content = content.replace(/\{\{\{[^}]*\}\}\}/g, '');
            content = content.replace(/\{\{#[^}]*\}\}[\s\S]*?\{\{\/[^}]*\}\}/g, '');
            content = content.replace(/\{\{\^[^}]*\}\}[\s\S]*?\{\{\/[^}]*\}\}/g, '');
            
            // Remove data attributes with JSON
            content = content.replace(/data-[^=]*="[^"]*"/gi, '');
            
            // Clean whitespace and normalize
            content = content.replace(/\s+/g, ' ').replace(/\s*\n\s*/g, ' ').trim();
            
            console.log('✅ Cleaned message content. New length:', content.length);
            console.log('🔍 Final content:', content.substring(0, 200) + '...');
            
            return content;
        }

        updateConnectionStatus(status, attemptNumber) {
            const $statusText = $('#bot-status .status-text');
            const $statusIndicator = $('#bot-status .status-indicator');
            
            let text, color;
            
            switch (status) {
                case 'online':
                    text = convertyBotFrontend.strings.online || 'Online';
                    color = '#4ade80';
                    break;
                case 'offline':
                    text = 'Offline';
                    color = '#f87171';
                    break;
                case 'reconnecting':
                    text = `Reconnecting... (${attemptNumber}/${this.maxReconnectAttempts})`;
                    color = '#fbbf24';
                    break;
                case 'failed':
                    text = 'Connection failed';
                    color = '#ef4444';
                    break;
                case 'error':
                    text = 'Connection error';
                    color = '#f87171';
                    break;
                default:
                    text = 'Unknown';
                    color = '#9ca3af';
            }
            
            $statusText.text(text);
            $statusIndicator.css('background', color);
            
            // Add pulsing animation for reconnecting
            if (status === 'reconnecting') {
                $statusIndicator.addClass('pulse');
            } else {
                $statusIndicator.removeClass('pulse');
            }
        }

        processMessageQueue() {
            while (this.messageQueue.length > 0 && this.socket && this.isConnected) {
                const messageData = this.messageQueue.shift();
                this.socket.emit('message:send', messageData);
            }
        }

        playSound(type) {
            if (!this.soundEnabled || !convertyBotConfig.sounds || !convertyBotConfig.sounds[type]) {
                return;
            }
            
            try {
                const audio = new Audio(convertyBotConfig.sounds[type]);
                audio.volume = convertyBotConfig.soundVolume || 0.5;
                audio.play().catch(e => {
                    // Ignore autoplay policy errors
                    console.log('Could not play sound:', e.message);
                });
            } catch (error) {
                console.log('Sound playback failed:', error.message);
            }
        }

        showError(message) {
            this.addMessage({
                id: 'error_' + Date.now(),
                type: 'bot',
                content: `❌ ${message}`,
                timestamp: new Date(),
                isError: true
            });
        }

        showToast(message, type = 'info', duration = 3000) {
            const $toast = $(`
                <div class="ai-toast ai-toast-${type}" role="alert" aria-live="polite">
                    <div class="toast-content">${message}</div>
                    <button class="toast-close" aria-label="Close">&times;</button>
                </div>
            `);
            
            $('body').append($toast);
            
            // Show toast
            setTimeout(() => $toast.addClass('show'), 100);
            
            // Auto-hide
            const hideToast = () => {
                $toast.removeClass('show');
                setTimeout(() => $toast.remove(), 300);
            };
            
            setTimeout(hideToast, duration);
            
            // Manual close
            $toast.find('.toast-close').on('click', hideToast);
        }

        copyCouponCode(code) {
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(code).then(() => {
                    this.showToast(convertyBotFrontend.strings.coupon_copied || 'Coupon code copied!', 'success');
                }).catch(() => {
                    this.fallbackCopy(code);
                });
            } else {
                this.fallbackCopy(code);
            }
            
            this.engagementTracker.trackEvent('coupon_copied', { code });
        }

        fallbackCopy(text) {
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.opacity = '0';
            document.body.appendChild(textArea);
            textArea.select();
            
            try {
                document.execCommand('copy');
                this.showToast(convertyBotFrontend.strings.coupon_copied || 'Coupon code copied!', 'success');
            } catch (err) {
                this.showToast('Failed to copy coupon code', 'error');
            }
            
            document.body.removeChild(textArea);
        }

        applyCoupon(code) {
            // Trigger coupon application
            this.engagementTracker.trackEvent('coupon_applied', { code });
            
            // Send message to indicate coupon application
            $('#chat-message-input').val(`Apply coupon code: ${code}`);
            this.sendMessage();
            
            this.showToast('Applying coupon...', 'info');
        }

        addToCart(productId) {
            // Show loading state
            const $button = $(`.add-to-cart-btn[data-product-id="${productId}"]`);
            const originalText = $button.text();
            $button.prop('disabled', true).text('Adding...');
            
            $.ajax({
                url: wc_add_to_cart_params?.ajax_url || convertyBotFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'woocommerce_add_to_cart',
                    product_id: productId,
                    quantity: 1,
                    nonce: convertyBotFrontend.nonce
                },
                success: (response) => {
                    if (response.error || !response.success) {
                        this.showToast('Failed to add product to cart', 'error');
                    } else {
                        this.showToast('Product added to cart!', 'success');
                        this.engagementTracker.trackEvent('add_to_cart', { productId });
                        this.updateCartCount();
                    }
                },
                error: () => {
                    this.showToast('Failed to add product to cart', 'error');
                },
                complete: () => {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        }

        updateCartCount() {
            // Update cart count display
            $.ajax({
                url: convertyBotFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_get_cart_count',
                    nonce: convertyBotFrontend.nonce
                },
                success: (response) => {
                    if (response.success) {
                        $('.cart-count, .cart-contents-count').text(response.data.count);
                        
                        // Trigger cart update event
                        $(document.body).trigger('wc_fragment_refresh');
                    }
                }
            });
        }

        handleProductClick(productId, event) {
            this.engagementTracker.trackEvent('product_click', { 
                productId,
                source: 'chat',
                position: $(event.currentTarget).index()
            });
            
            // Add visual feedback
            $(event.currentTarget).addClass('clicked');
            setTimeout(() => {
                $(event.currentTarget).removeClass('clicked');
            }, 200);
            
            // Save session before navigation
            this.saveSession();
        }

        // Rating system methods
        setRating(rating) {
            this.currentRating = rating;
            this.previewRating(rating);
        }

        previewRating(rating) {
            $('#rating-stars .star').each(function(index) {
                if (index < rating) {
                    $(this).addClass('active');
                } else {
                    $(this).removeClass('active');
                }
            });
        }

        showRatingModal() {
            $('#rating-modal').fadeIn(300);
            this.engagementTracker.trackEvent('rating_modal_shown');
        }
        
        hideRatingModal() {
            $('#rating-modal').fadeOut(300);
        }

        submitRating() {
            if (this.currentRating === 0) {
                this.showToast('Please select a rating', 'warning');
                return;
            }
            
            const feedback = $('#rating-feedback').val().trim();
            
            const data = {
                action: 'convertybot_rate_session',
                session_id: this.sessionId,
                rating: this.currentRating,
                feedback: feedback,
                nonce: convertyBotFrontend.nonce
            };
            
            // Mark feedback as handled immediately to prevent re-showing
            this.markFeedbackHandled(this.sessionId, 'submitted');
            
            // Emit via socket if available
            if (this.socket && this.isConnected) {
                this.socket.emit('session:rate', {
                    rating: this.currentRating,
                    comment: feedback
                }, (response) => {
                    if (response.success) {
                        this.showToast(convertyBotFrontend.strings.thank_you || 'Thank you for your feedback!', 'success');
                        this.hideRatingModal();
                        this.userPreferences.set('lastRatingDate', new Date().toISOString());
                    } else {
                        this.showToast('Failed to submit rating', 'error');
                    }
                });
            } else {
                // Fallback to AJAX
                $.ajax({
                    url: convertyBotFrontend.ajaxUrl,
                    type: 'POST',
                    data: data,
                    success: (response) => {
                        if (response.success) {
                            this.showToast(convertyBotFrontend.strings.thank_you || 'Thank you for your feedback!', 'success');
                            this.hideRatingModal();
                            this.userPreferences.set('lastRatingDate', new Date().toISOString());
                        } else {
                            this.showToast('Failed to submit rating', 'error');
                        }
                    },
                    error: () => {
                        this.showToast('Failed to submit rating', 'error');
                    }
                });
            }
            
            this.engagementTracker.trackEvent('rating_submitted', {
                rating: this.currentRating,
                hasFeedback: !!feedback
            });
        }
        
        skipRating() {
            // Mark feedback as handled to prevent re-showing for this conversation
            this.markFeedbackHandled(this.sessionId, 'skipped');
            
            this.hideRatingModal();
            this.engagementTracker.trackEvent('rating_skipped');
        }

        // Utility methods
        autoResizeTextarea(textarea) {
            textarea.style.height = 'auto';
            const maxHeight = this.isMobile ? 60 : 80;
            textarea.style.height = Math.min(textarea.scrollHeight, maxHeight) + 'px';
        }
        
        scrollToBottom(smooth = true) {
            const $messages = $('#chatbot-messages');
            const scrollHeight = $messages[0].scrollHeight;
            
            if (smooth && $messages[0].scrollTo) {
                $messages[0].scrollTo({
                    top: scrollHeight,
                    behavior: 'smooth'
                });
            } else {
                $messages.scrollTop(scrollHeight);
            }
        }
        
        setSendButtonState(enabled) {
            $('#send-message-btn').prop('disabled', !enabled);
        }

        getMessageCount() {
            return this.messageHistory.length;
        }

        resetUnreadCount() {
            this.unreadCount = 0;
            $('#notification-badge').hide();
            $('#chatbot-toggle').removeClass('has-unread');
        }

        incrementUnreadCount() {
            this.unreadCount++;
            $('#notification-badge .badge-count').text(this.unreadCount);
            $('#notification-badge').show();
            $('#chatbot-toggle').addClass('has-unread');
        }

        // Performance monitoring
        startPerformanceMonitoring() {
            // Monitor memory usage
            if (performance.memory) {
                setInterval(() => {
                    const memoryInfo = {
                        used: Math.round(performance.memory.usedJSHeapSize / 1048576),
                        total: Math.round(performance.memory.totalJSHeapSize / 1048576),
                        limit: Math.round(performance.memory.jsHeapSizeLimit / 1048576)
                    };
                    
                    if (memoryInfo.used > 50) { // 50MB threshold
                        console.warn('High memory usage detected:', memoryInfo);
                    }
                }, 30000);
            }
        }

        updatePerformanceMetrics(type, value) {
            switch (type) {
                case 'response_time':
                    const count = this.performanceMetrics.totalMessages || 1;
                    this.performanceMetrics.averageResponseTime = 
                        (this.performanceMetrics.averageResponseTime * (count - 1) + value) / count;
                    break;
            }
        }

        // Event handlers
        handleResize() {
            // Update viewport info
            if (this.socket && this.isConnected) {
                this.socket.emit('viewport_changed', {
                    viewport: `${window.innerWidth}x${window.innerHeight}`,
                    isMobile: window.innerWidth < 768
                });
            }
        }

        handleBeforeUnload() {
            // Save preferences and send disconnect
            this.userPreferences.save();
            
            if (this.socket && this.isConnected) {
                this.socket.emit('session:end');
            }
            
            this.engagementTracker.sendFinalStats();
        }

        handleWindowFocus() {
            this.resetUnreadCount();
            this.engagementTracker.trackEvent('window_focus');
        }

        handleWindowBlur() {
            this.engagementTracker.trackEvent('window_blur');
        }

        handleSessionInfo(data) {
            console.log('Session info received:', data);
            // Update UI with session information
        }

        handleSessionEnd(data) {
            this.showToast('Chat session ended', 'info');
            this.closeChat();
        }

        handleTransferRequest(data) {
            this.showToast('Transferring to human agent...', 'info');
            this.addMessage({
                id: 'transfer_' + Date.now(),
                type: 'bot',
                content: `🔄 ${data.reason || 'Transferring you to a human agent...'}`,
                timestamp: new Date()
            });
        }

        handleMessageClick(event) {
            const $message = $(event.currentTarget).closest('.message');
            const messageId = $message.data('message-id');
            
            // Add message interaction tracking
            this.engagementTracker.trackEvent('message_clicked', { messageId });
        }

        // Public API methods
        destroy() {
            // Clean up event listeners
            $(document).off('.convertybot-chatbot');
            $(window).off('.convertybot-chatbot');
            
            // Disconnect socket
            if (this.socket) {
                this.socket.disconnect();
            }
            
            // Clean up timers
            clearTimeout(this.typingTimeout);
            
            // Remove DOM elements
            $('#convertybot-chatbot').remove();
        }

        // External API for developers
        sendCustomMessage(message, metadata = {}) {
            if (typeof message === 'string' && message.trim()) {
                $('#chat-message-input').val(message);
                this.sendMessage();
            }
        }

        getCurrentSession() {
            return {
                sessionId: this.sessionId,
                isConnected: this.isConnected,
                messageCount: this.getMessageCount(),
                performanceMetrics: this.performanceMetrics
            };
        }

        // Session management methods
        generateSessionId() {
            return 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
        },

        async loadSession() {
            try {
                // Check if we have an existing session
                const sessionData = sessionStorage.getItem(this.sessionKey);
                if (sessionData) {
                    const session = JSON.parse(sessionData);
                    
                    // Check if session is still valid (less than 24 hours old)
                    const sessionAge = Date.now() - session.createdAt;
                    const maxAge = 24 * 60 * 60 * 1000; // 24 hours
                    
                    if (sessionAge < maxAge) {
                        console.log('🔄 Loading existing session:', session.sessionId);
                        this.sessionId = session.sessionId;
                        this.messageHistory = session.messages || [];
                        
                        // Restore messages to UI
                        this.restoreMessages();
                        return true;
                    } else {
                        console.log('⏰ Session expired, creating new one');
                        sessionStorage.removeItem(this.sessionKey);
                    }
                }
                
                // Create new session
                this.sessionId = this.generateSessionId();
                console.log('🆕 Creating new session:', this.sessionId);
                return false;
                
            } catch (error) {
                console.error('❌ Error loading session:', error);
                this.sessionId = this.generateSessionId();
                return false;
            }
        },

        saveSession() {
            try {
                const sessionData = {
                    sessionId: this.sessionId,
                    messages: this.messageHistory,
                    createdAt: Date.now(),
                    lastActivity: Date.now()
                };
                
                sessionStorage.setItem(this.sessionKey, JSON.stringify(sessionData));
                console.log('💾 Session saved:', this.sessionId);
            } catch (error) {
                console.error('❌ Error saving session:', error);
            }
        },

        restoreMessages() {
            if (this.messageHistory.length > 0) {
                console.log('📱 Restoring', this.messageHistory.length, 'messages');
                
                // Clear current messages
                $('#chatbot-messages').empty();
                
                // Add each message back to the UI
                this.messageHistory.forEach(message => {
                    this.addMessageToUI(message);
                });
                
                // Scroll to bottom
                this.scrollToBottom();
            }
        }
    }

    // User Preferences Management
    class UserPreferences {
        constructor() {
            this.storage = localStorage;
            this.prefix = 'convertybot_';
            this.preferences = {};
        }

        async load() {
            try {
                const stored = this.storage.getItem(this.prefix + 'preferences');
                this.preferences = stored ? JSON.parse(stored) : {};
            } catch (error) {
                console.warn('Failed to load preferences:', error);
                this.preferences = {};
            }
        }

        get(key, defaultValue = null) {
            return this.preferences[key] !== undefined ? this.preferences[key] : defaultValue;
        }

        set(key, value) {
            this.preferences[key] = value;
            this.save();
        }

        getAll() {
            return { ...this.preferences };
        }

        save() {
            try {
                this.storage.setItem(this.prefix + 'preferences', JSON.stringify(this.preferences));
            } catch (error) {
                console.warn('Failed to save preferences:', error);
            }
        }
    }

    // Advanced Engagement Tracker
    class AdvancedEngagementTracker {
        constructor() {
            this.sessionId = null;
            this.events = [];
            this.startTime = Date.now();
            this.lastActivity = Date.now();
            this.productInteractions = new Map();
            this.scrollDepth = 0;
            this.heatmapData = [];
        }

        init() {
            this.bindEvents();
            this.startTracking();
        }

        bindEvents() {
            // Mouse movement tracking (throttled)
            $(document).on('mousemove', this.throttle((e) => {
                this.trackMousePosition(e.clientX, e.clientY);
            }, 1000));
            
            // Scroll tracking
            $(window).on('scroll', this.throttle(() => {
                this.trackScrollDepth();
            }, 500));
            
            // Click tracking
            $(document).on('click', (e) => {
                this.trackClick(e.target, e.clientX, e.clientY);
            });
            
            // Visibility API
            if (typeof document.hidden !== 'undefined') {
                document.addEventListener('visibilitychange', () => {
                    this.trackEvent(document.hidden ? 'page_hidden' : 'page_visible');
                });
            }
        }

        startSession(sessionId) {
            this.sessionId = sessionId;
            this.trackEvent('session_started');
        }

        trackEvent(eventType, data = {}) {
            const event = {
                type: eventType,
                timestamp: Date.now(),
                sessionTime: Date.now() - this.startTime,
                data: data
            };
            
            this.events.push(event);
            this.lastActivity = Date.now();
            
            // Send events in batches
            if (this.events.length >= 10) {
                this.sendEvents();
            }
        }

        trackMousePosition(x, y) {
            this.heatmapData.push({ x, y, timestamp: Date.now() });
            
            // Limit heatmap data size
            if (this.heatmapData.length > 100) {
                this.heatmapData.shift();
            }
        }

        trackScrollDepth() {
            const scrollTop = $(window).scrollTop();
            const docHeight = $(document).height();
            const winHeight = $(window).height();
            const scrollPercent = Math.round(scrollTop / (docHeight - winHeight) * 100);
            
            this.scrollDepth = Math.max(this.scrollDepth, scrollPercent);
        }

        trackClick(element, x, y) {
            this.trackEvent('click', {
                element: element.tagName,
                className: element.className,
                id: element.id,
                text: $(element).text().substring(0, 50),
                position: { x, y }
            });
        }

        startTracking() {
            // Send events periodically
            setInterval(() => {
                if (this.events.length > 0) {
                    this.sendEvents();
                }
            }, 30000);
            
            // Track idle time
            setInterval(() => {
                const idleTime = Date.now() - this.lastActivity;
                if (idleTime > 60000) { // 1 minute idle
                    this.trackEvent('idle_detected', { idleTime });
                }
            }, 60000);
        }

        sendEvents() {
            if (!this.sessionId || this.events.length === 0) return;
            
            const payload = {
                action: 'convertybot_track_engagement',
                session_id: this.sessionId,
                events: [...this.events],
                scroll_depth: this.scrollDepth,
                heatmap_data: [...this.heatmapData],
                nonce: convertyBotFrontend.nonce
            };
            
            // Send via AJAX (fire and forget)
            $.ajax({
                url: convertyBotFrontend.ajaxUrl,
                type: 'POST',
                data: payload,
                async: true
            });
            
            // Clear events
            this.events = [];
            this.heatmapData = [];
        }

        sendFinalStats() {
            this.trackEvent('session_ended', {
                totalTime: Date.now() - this.startTime,
                finalScrollDepth: this.scrollDepth
            });
            this.sendEvents();
        }

        throttle(func, delay) {
            let timeoutId;
            let lastExecTime = 0;
            return function(...args) {
                const currentTime = Date.now();
                
                if (currentTime - lastExecTime > delay) {
                    func.apply(this, args);
                    lastExecTime = currentTime;
                } else {
                    clearTimeout(timeoutId);
                    timeoutId = setTimeout(() => {
                        func.apply(this, args);
                        lastExecTime = Date.now();
                    }, delay - (currentTime - lastExecTime));
                }
            };
        }
    }

    // Product Showcase Manager
    class ProductShowcase {
        constructor() {
            this.isVisible = false;
            this.currentProducts = [];
            this.filterText = '';
        }

        init() {
            this.bindEvents();
        }

        bindEvents() {
            $('#showcase-filter').on('input', (e) => {
                this.filter(e.target.value);
            });
            
            $('#showcase-sort').on('change', (e) => {
                this.sort(e.target.value);
            });
        }

        showProducts(products, explanation = '') {
            this.currentProducts = products;
            const $showcase = $('#product-showcase');
            const $content = $('#showcase-content');
            
            // Clear and populate
            $content.empty();
            
            if (explanation) {
                $content.append(`<div class="showcase-explanation">${explanation}</div>`);
            }
            
            // Add filter and sort controls
            this.addControls($content);
            
            // Add products
            this.renderProducts(products, $content);
            
            // Show with animation
            $showcase.addClass('active');
            this.isVisible = true;
            
            // Track showcase view
            if (window.convertyBotChatbot?.engagementTracker) {
                window.convertyBotChatbot.engagementTracker.trackEvent('showcase_opened', {
                    productCount: products.length
                });
            }
        }

        addControls($container) {
            const controlsHtml = `
                <div class="showcase-controls">
                    <input type="text" id="showcase-filter" placeholder="Filter products..." class="showcase-filter">
                    <select id="showcase-sort" class="showcase-sort">
                        <option value="default">Sort by</option>
                        <option value="price_asc">Price: Low to High</option>
                        <option value="price_desc">Price: High to Low</option>
                        <option value="name_asc">Name: A to Z</option>
                        <option value="name_desc">Name: Z to A</option>
                    </select>
                </div>
            `;
            $container.append(controlsHtml);
        }

        renderProducts(products, $container) {
            const $productsGrid = $('<div class="products-grid"></div>');
            
            products.forEach(product => {
                const productHtml = this.renderProductCard(product);
                $productsGrid.append(productHtml);
            });
            
            $container.append($productsGrid);
        }

        renderProductCard(product) {
            // Use enhanced template with rich formatting
            return window.convertyBotChatbot?.renderTemplate('product-card-enhanced-template', {
                ...product,
                product_id: product.id,
                image_url: product.image_url || product.image || product.featured_image || '/wp-content/uploads/woocommerce-placeholder.png',
                price: product.price_html || `$${product.price}`,
                permalink: product.url || product.permalink,
                short_description: product.short_description || product.excerpt || '',
                rating: product.rating || 0,
                rating_html: product.rating_html || '☆☆☆☆☆',
                review_count: product.review_count || 0,
                availability_text: product.availability_text || (product.in_stock ? 'In Stock' : 'Out of Stock'),
                badge: product.badge || '',
                categories: product.categories || ''
            }) || '';
        }

        filter(text) {
            this.filterText = text.toLowerCase();
            this.applyFilters();
        }

        sort(sortBy) {
            let sortedProducts = [...this.currentProducts];
            
            switch (sortBy) {
                case 'price_asc':
                    sortedProducts.sort((a, b) => parseFloat(a.price || 0) - parseFloat(b.price || 0));
                    break;
                case 'price_desc':
                    sortedProducts.sort((a, b) => parseFloat(b.price || 0) - parseFloat(a.price || 0));
                    break;
                case 'name_asc':
                    sortedProducts.sort((a, b) => (a.name || '').localeCompare(b.name || ''));
                    break;
                case 'name_desc':
                    sortedProducts.sort((a, b) => (b.name || '').localeCompare(a.name || ''));
                    break;
            }
            
            this.renderProducts(sortedProducts, $('#showcase-content'));
        }

        applyFilters() {
            $('.product-card').each((index, element) => {
                const $card = $(element);
                const productName = $card.find('.product-name').text().toLowerCase();
                const productDesc = $card.find('.product-description').text().toLowerCase();
                
                const matches = productName.includes(this.filterText) || 
                               productDesc.includes(this.filterText);
                
                $card.toggle(matches);
            });
        }

        hide() {
            $('#product-showcase').removeClass('active');
            this.isVisible = false;
            
            if (window.convertyBotChatbot?.engagementTracker) {
                window.convertyBotChatbot.engagementTracker.trackEvent('showcase_closed');
            }
        }
    }

    // Coupon Manager
    class CouponManager {
        constructor() {
            this.activeCoupons = new Map();
            this.expiryTimers = new Map();
        }

        init() {
            // Check for existing coupons in storage
            this.loadSavedCoupons();
        }

        showCoupon(coupon, messageId = null) {
            const couponId = coupon.code || 'coupon_' + Date.now();
            this.activeCoupons.set(couponId, coupon);
            
            // Add coupon to message if messageId provided
            if (messageId) {
                this.addCouponToMessage(coupon, messageId);
            } else {
                this.addCouponToChat(coupon);
            }
            
            // Set expiry timer if coupon has expiry
            if (coupon.expiry) {
                this.setExpiryTimer(couponId, new Date(coupon.expiry));
            }
            
            // Track coupon shown
            if (window.convertyBotChatbot?.engagementTracker) {
                window.convertyBotChatbot.engagementTracker.trackEvent('coupon_shown', {
                    code: coupon.code,
                    discount: coupon.discount
                });
            }
            
            this.saveCoupons();
        }

        addCouponToMessage(coupon, messageId) {
            const $message = $(`.message[data-message-id="${messageId}"] .message-text`);
            const couponHtml = this.renderCouponCard(coupon);
            $message.append(couponHtml);
        }

        addCouponToChat(coupon) {
            const couponHtml = this.renderCouponCard(coupon);
            $('#chatbot-messages').append(`
                <div class="message bot-message coupon-message">
                    <div class="message-avatar">
                        <span class="coupon-avatar">🎫</span>
                    </div>
                    <div class="message-content">
                        ${couponHtml}
                        <div class="message-time">${new Date().toLocaleTimeString()}</div>
                    </div>
                </div>
            `);
            
            if (window.convertyBotChatbot) {
                window.convertyBotChatbot.scrollToBottom();
            }
        }

        renderCouponCard(coupon) {
            const expiryDate = coupon.expiry ? new Date(coupon.expiry) : null;
            const timeLeft = expiryDate ? this.getTimeLeft(expiryDate) : null;
            
            return `
                <div class="coupon-card" data-coupon-code="${coupon.code}">
                    <div class="coupon-header">
                        <div class="coupon-icon">🎫</div>
                        <div class="coupon-info">
                            <div class="coupon-title">${coupon.title || 'Special Offer'}</div>
                            <div class="coupon-description">${coupon.description || ''}</div>
                        </div>
                    </div>
                    <div class="coupon-body">
                        <div class="coupon-code-container">
                            <code class="coupon-code">${coupon.code}</code>
                            <button class="copy-code-btn" data-code="${coupon.code}" title="Copy code">
                                📋
                            </button>
                        </div>
                        <div class="coupon-discount">${coupon.discount || ''}</div>
                        ${timeLeft ? `<div class="coupon-expiry">
                            <span class="expiry-text">Expires in:</span>
                            <span class="countdown-timer" data-expiry="${expiryDate.toISOString()}">
                                ${timeLeft}
                            </span>
                        </div>` : ''}
                    </div>
                    <div class="coupon-actions">
                        <button class="apply-coupon-btn" data-code="${coupon.code}">
                            Apply Now
                        </button>
                    </div>
                </div>
            `;
        }

        getTimeLeft(expiryDate) {
            const now = new Date();
            const timeDiff = expiryDate.getTime() - now.getTime();
            
            if (timeDiff <= 0) {
                return 'Expired';
            }
            
            const hours = Math.floor(timeDiff / (1000 * 60 * 60));
            const minutes = Math.floor((timeDiff % (1000 * 60 * 60)) / (1000 * 60));
            
            if (hours > 24) {
                const days = Math.floor(hours / 24);
                return `${days} day${days !== 1 ? 's' : ''}`;
            } else if (hours > 0) {
                return `${hours}h ${minutes}m`;
            } else {
                return `${minutes}m`;
            }
        }

        setExpiryTimer(couponId, expiryDate) {
            const timeLeft = expiryDate.getTime() - Date.now();
            
            if (timeLeft > 0) {
                const timerId = setTimeout(() => {
                    this.expireCoupon(couponId);
                }, timeLeft);
                
                this.expiryTimers.set(couponId, timerId);
                
                // Update countdown every minute
                const countdownInterval = setInterval(() => {
                    this.updateCountdown(couponId, expiryDate);
                }, 60000);
            }
        }

        updateCountdown(couponId, expiryDate) {
            const $countdown = $(`.coupon-card[data-coupon-code="${couponId}"] .countdown-timer`);
            if ($countdown.length) {
                const timeLeft = this.getTimeLeft(expiryDate);
                $countdown.text(timeLeft);
                
                if (timeLeft === 'Expired') {
                    this.expireCoupon(couponId);
                }
            }
        }

        expireCoupon(couponId) {
            const $couponCard = $(`.coupon-card[data-coupon-code="${couponId}"]`);
            $couponCard.addClass('expired');
            $couponCard.find('.apply-coupon-btn').prop('disabled', true).text('Expired');
            
            this.activeCoupons.delete(couponId);
            this.expiryTimers.delete(couponId);
            this.saveCoupons();
        }

        hideAll() {
            $('.coupon-message').fadeOut();
        }

        saveCoupons() {
            try {
                const couponsData = Array.from(this.activeCoupons.entries());
                localStorage.setItem('convertybot_coupons', JSON.stringify(couponsData));
            } catch (error) {
                console.warn('Failed to save coupons:', error);
            }
        }

        loadSavedCoupons() {
            try {
                const saved = localStorage.getItem('convertybot_coupons');
                if (saved) {
                    const couponsData = JSON.parse(saved);
                    this.activeCoupons = new Map(couponsData);
                    
                    // Restore expiry timers
                    for (const [couponId, coupon] of this.activeCoupons) {
                        if (coupon.expiry) {
                            this.setExpiryTimer(couponId, new Date(coupon.expiry));
                        }
                    }
                }
            } catch (error) {
                console.warn('Failed to load saved coupons:', error);
            }
        }
    }

    // Conversation Flow Manager
    class ConversationFlow {
        constructor() {
            this.currentFlow = null;
            this.flowState = {};
            this.conversationSteps = [];
        }

        init() {
            // Initialize conversation flows
        }

        onChatOpen() {
            // Handle chat open event
            this.trackFlowEvent('chat_opened');
        }

        onChatClose() {
            // Handle chat close event
            this.trackFlowEvent('chat_closed');
        }

        onMessageReceived(message) {
            // Analyze message for flow progression
            this.analyzeMessage(message);
        }

        analyzeMessage(message) {
            // Basic intent detection for flow management
            const content = message.content.toLowerCase();
            
            if (content.includes('help') || content.includes('support')) {
                this.startFlow('support');
            } else if (content.includes('product') || content.includes('buy')) {
                this.startFlow('product_inquiry');
            } else if (content.includes('refund') || content.includes('return')) {
                this.startFlow('refund');
            }
        }

        startFlow(flowType) {
            this.currentFlow = flowType;
            this.flowState = { step: 0, data: {} };
            this.trackFlowEvent('flow_started', { flowType });
        }

        trackFlowEvent(eventType, data = {}) {
            if (window.convertyBotChatbot?.engagementTracker) {
                window.convertyBotChatbot.engagementTracker.trackEvent('conversation_flow', {
                    eventType,
                    currentFlow: this.currentFlow,
                    flowState: this.flowState,
                    ...data
                });
            }
        }
    }

    // Initialize chatbot when DOM is ready
    $(document).ready(function() {
        // Check if we should load the chatbot
        if (typeof convertyBotFrontend !== 'undefined') {
            window.convertyBotChatbot = new ConvertyBotChatbot();
            
            // Expose public API
            window.ConvertyBot = {
                sendMessage: (message, metadata) => window.convertyBotChatbot.sendCustomMessage(message, metadata),
                openChat: () => window.convertyBotChatbot.openChat(),
                closeChat: () => window.convertyBotChatbot.closeChat(),
                getSession: () => window.convertyBotChatbot.getCurrentSession(),
                setTheme: (theme) => window.convertyBotChatbot.setTheme(theme)
            };
            
            // Fire ready event
            $(document).trigger('convertybot-ready', [window.convertyBotChatbot]);
        }
    });
    
    // Enhanced toast styles
    $('<style>')
        .prop('type', 'text/css')
        .html(`
            .ai-toast {
                position: fixed;
                bottom: 100px;
                right: 20px;
                min-width: 250px;
                max-width: 350px;
                background: #333;
                color: white;
                padding: 16px 20px;
                border-radius: 12px;
                font-size: 14px;
                font-weight: 500;
                z-index: 1000000;
                transform: translateY(100px);
                opacity: 0;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
                backdrop-filter: blur(10px);
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
            }
            .ai-toast.show {
                transform: translateY(0);
                opacity: 1;
            }
            .ai-toast-success {
                background: linear-gradient(135deg, #10b981, #059669);
            }
            .ai-toast-error {
                background: linear-gradient(135deg, #ef4444, #dc2626);
            }
            .ai-toast-warning {
                background: linear-gradient(135deg, #f59e0b, #d97706);
            }
            .ai-toast-info {
                background: linear-gradient(135deg, #3b82f6, #2563eb);
            }
            .toast-content {
                flex: 1;
                line-height: 1.4;
            }
            .toast-close {
                background: none;
                border: none;
                color: white;
                font-size: 18px;
                cursor: pointer;
                opacity: 0.7;
                transition: opacity 0.2s;
                width: 24px;
                height: 24px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 4px;
            }
            .toast-close:hover {
                opacity: 1;
                background: rgba(255, 255, 255, 0.1);
            }
            
            /* Mobile responsive toasts */
            @media (max-width: 480px) {
                .ai-toast {
                    right: 10px;
                    left: 10px;
                    bottom: 80px;
                    min-width: auto;
                    max-width: none;
                }
            }
            
            /* Enhanced animations */
            .fade-in {
                animation: fadeInUp 0.6s cubic-bezier(0.4, 0, 0.2, 1);
            }
            
            .bounce-in {
                animation: bounceIn 0.8s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            }
            
            @keyframes fadeInUp {
                from {
                    opacity: 0;
                    transform: translateY(20px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            @keyframes bounceIn {
                0% {
                    opacity: 0;
                    transform: scale(0.3);
                }
                50% {
                    opacity: 1;
                    transform: scale(1.1);
                }
                100% {
                    opacity: 1;
                    transform: scale(1);
                }
            }
            
            /* Pulse animation for connection status */
            .pulse {
                animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
            }
            
            @keyframes pulse {
                0%, 100% {
                    opacity: 1;
                }
                50% {
                    opacity: 0.5;
                }
            }
            
            /* Product interaction feedback */
            .product-card.clicked, .product-inline.clicked {
                transform: scale(0.98);
                transition: transform 0.1s ease;
            }
            
            /* Coupon card animations */
            .coupon-card {
                animation: slideInLeft 0.5s ease-out;
            }
            
            @keyframes slideInLeft {
                from {
                    opacity: 0;
                    transform: translateX(-20px);
                }
                to {
                    opacity: 1;
                    transform: translateX(0);
                }
            }
            
            /* Expired coupon styling */
            .coupon-card.expired {
                opacity: 0.6;
                filter: grayscale(50%);
            }
            
            /* Message status indicators */
            .message-status {
                font-size: 12px;
                opacity: 0.7;
                margin-left: 8px;
            }
            
            .message-status.sending::after {
                content: "⏳";
            }
            
            .message-status.sent::after {
                content: "✓";
            }
            
            .message-status.failed::after {
                content: "❌";
                color: #ef4444;
            }
        `)
        .appendTo('head');
        
})(jQuery);