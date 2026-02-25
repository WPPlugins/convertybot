/**
 * ConvertyBot Proactive Engagement Engine
 *
 * Monitors visitor behavioral signals and triggers proactive engagement
 * based on the configured engagement level (1-7).
 *
 * Level mapping:
 *   1 = Ghost        — No proactive actions
 *   2 = Observer     — Animated entrance + online dot + hover tooltip
 *   3 = Zen          — Teaser bubble at 25s, auto-hide at 5s, badge "1"
 *   4 = Smart Seller — Scroll 60% + 2+ pages + 30s hesitation + exit-intent + returning visitor
 *   5 = Advisor      — Auto-open at 18s OR scroll 50%
 *   6 = Hunter       — Auto-open at 12s, followup at 25s, exit overlay
 *   7 = Blitz        — Immediate open, rapid messages, re-open on exit-intent
 */
(function($) {
    'use strict';

    // Guard: jQuery must be available
    if (typeof $ === 'undefined' || !$) {
        if (typeof console !== 'undefined') {
            console.warn('ConvertyBot Proactive: jQuery not available, skipping initialization.');
        }
        return;
    }

    // --- Safe Storage Helpers ---
    // Safari private browsing and some browsers throw on storage access
    function storageGet(storage, key) {
        try { return storage.getItem(key); } catch (e) { return null; }
    }
    function storageSet(storage, key, value) {
        try { storage.setItem(key, value); } catch (e) { /* silent */ }
    }

    window.ConvertyBotProactive = {

        // --- State ---
        level: 1,
        triggered: false,        // Has a proactive trigger fired this session?
        chatOpened: false,        // Has the chat been opened (by user or proactively)?
        initialized: false,
        timers: [],
        listeners: [],

        // Behavioral signal values
        timeOnPage: 0,
        scrollDepth: 0,
        pageViewCount: 0,
        isReturningVisitor: false,
        exitIntentFired: false,

        // Level 7 re-open cooldown tracking
        _reopenCount: 0,
        _reopenCooldownActive: false,
        _maxReopens: 3,            // Max re-opens per session
        _reopenCooldownMs: 30000,  // 30s cooldown between re-opens

        // Concurrency guard for triggerProactiveOpen
        _proactiveOpenInFlight: false,

        // Last trigger type (used by teaser click to fetch contextual message)
        _lastTriggerType: null,

        // Smart followup timers (cleared when visitor responds or chat closes)
        _followupTimers: [],
        _visitorResponded: false,

        // Re-engagement tracking (for levels 4+, after visitor closes chat)
        _reEngageCount: 0,
        _maxReEngages: 2,
        _reEngageCooldownMs: 45000, // 45s cooldown between re-engagements

        // Unread message counter (for badge when chat is closed)
        _unreadCount: 0,

        // Teaser bubble state: prevent auto-open while teaser is visible
        _teaserCurrentlyVisible: false,
        _teaserShowTimestamp: 0,
        _teaserMinReadMs: 5000,  // 5s minimum before auto-open can dismiss teaser

        // Message dedup: prevent exact same followup from appearing twice in a row
        _lastInjectedMessage: '',

        // Behavior watcher state
        _behaviorMessageCount: 0,
        _maxBehaviorMessages: 4,
        _lastBehaviorTime: 0,
        _behaviorCooldownMs: 30000,   // 30s min between behavior messages
        _pendingBehaviorFetch: false,
        _behaviorWatcherActive: false,
        _productDwellTimer: null,
        _cartIdleTimer: null,
        _deepScrollFired: false,
        _productComparisonFired: false,
        _categoryBrowsingFired: false,

        // Config from backend
        config: {},
        pageType: 'other',
        productName: '',
        productId: '',

        // --- Level Configurations ---
        levelConfigs: {
            1: { name: 'Ghost',        triggers: [] },
            2: { name: 'Observer',     triggers: ['entrance_animation', 'online_dot', 'hover_tooltip'] },
            3: { name: 'Zen',          triggers: ['timed_teaser'], teaserDelay: 25, teaserDuration: 5 },
            4: { name: 'Smart Seller', triggers: ['scroll_depth', 'multi_page', 'hesitation', 'exit_intent', 'returning_visitor'],
                 scrollThreshold: 60, pageThreshold: 2, hesitationTime: 30,
                 followupDelay: 18, followupCount: 2, oncePerSession: true },
            5: { name: 'Advisor',      triggers: ['timed_open', 'scroll_depth'],
                 openDelay: 18, scrollThreshold: 50,
                 followupDelay: 15, followupCount: 2, oncePerSession: true },
            6: { name: 'Hunter',       triggers: ['timed_open', 'exit_overlay'],
                 openDelay: 12, followupDelay: 20, followupCount: 2, oncePerSession: false },
            7: { name: 'Blitz',        triggers: ['immediate_open', 'exit_reopen', 'scroll_reopen'],
                 followupDelay: 10, followupCount: 3, oncePerSession: false }
        },

        // --- Teaser Messages (generic, overridden by Phase 2 API) ---
        teaserMessages: {
            default:    null,
            product:    null,
            cart:       null,
            exit:       null,
            returning:  null
        },

        // =====================================================================
        // Initialization
        // =====================================================================
        init: function() {
            if (this.initialized) return;
            if (typeof convertyBotConfig === 'undefined') return;

            // Legacy auto_open takes precedence — skip proactive engine
            if (convertyBotConfig.autoOpen) return;

            this.config   = convertyBotConfig;
            this.level    = Math.max(1, Math.min(7, parseInt(convertyBotConfig.engagementLevel, 10) || 4));
            this.pageType = convertyBotConfig.pageType || this._detectPageType();
            this.productName = convertyBotConfig.productName || this._detectProductName();
            this.productId   = convertyBotConfig.productId || this._detectProductId();

            // Set up teaser messages from config
            var chatbotName = this.config.chatbotName || 'AI Assistant';
            this.teaserMessages.default   = this._t('needHelp', chatbotName);
            this.teaserMessages.product   = this.productName
                ? this._t('productQuestion', this.productName)
                : this._t('needHelp', chatbotName);
            this.teaserMessages.cart      = this._t('cartHelp');
            this.teaserMessages.exit      = this._t('exitOffer');
            this.teaserMessages.returning = this._t('welcomeBack', chatbotName);

            // Read session state
            this._loadSessionState();

            // If already triggered this session (and level enforces once-per-session), stop
            var cfg = this.levelConfigs[this.level] || this.levelConfigs[1];
            if (this.triggered && cfg.oncePerSession) {
                this.initialized = true;
                return;
            }

            // Level 1 = Ghost: nothing to do
            if (this.level <= 1) {
                this.initialized = true;
                return;
            }

            // Start behavioral monitoring
            this._startTimeTracker();
            this._startScrollTracker();
            this._trackPageViews();
            this._detectReturningVisitor();
            this._bindAccessibilityHandlers();
            this._applyLevelBehavior();

            // Listen for visitor messages to stop followups when they engage
            var self = this;
            $(document).on('convertybot:message-sent.proactive', function() {
                self.onVisitorMessage();
            });

            this.initialized = true;
        },

        // =====================================================================
        // Simple i18n helper
        // =====================================================================
        _t: function(key, arg) {
            var strings = {
                needHelp:        'Need help finding something? I\'m here for you!',
                productQuestion: 'Have questions about ' + (arg || 'this product') + '?',
                cartHelp:        'Need help completing your order?',
                exitOffer:       'Wait! Before you go — can I help you find something?',
                welcomeBack:     'Welcome back! ' + (arg || 'I') + ' missed you.',
                followup:        'I noticed you\'re browsing — want personalized recommendations?',
                blitzOpen:       'Hi! Let me help you find exactly what you need today.',
                blitzFollowup:   'I can suggest products based on what you\'re looking at!'
            };
            return strings[key] || key;
        },

        // =====================================================================
        // Level Behaviors
        // =====================================================================
        _applyLevelBehavior: function() {
            var self = this;
            var cfg  = this.levelConfigs[this.level];
            if (!cfg) return;

            // Activate behavior watcher for levels 4+
            if (this.level >= 4) {
                this._startBehaviorWatcher();
            }

            cfg.triggers.forEach(function(trigger) {
                switch (trigger) {
                    // --- Level 2: Observer ---
                    case 'entrance_animation':
                        self._addPulseToButton();
                        break;
                    case 'online_dot':
                        self._showOnlineIndicator();
                        break;
                    case 'hover_tooltip':
                        self._addHoverTooltip();
                        break;

                    // --- Level 3: Zen ---
                    case 'timed_teaser':
                        self._scheduleTeaserBubble(cfg.teaserDelay || 25, cfg.teaserDuration || 5);
                        break;

                    // --- Level 4: Smart Seller ---
                    case 'scroll_depth':
                        self._watchScrollDepth(cfg.scrollThreshold || 60);
                        break;
                    case 'multi_page':
                        self._watchPageViews(cfg.pageThreshold || 2);
                        break;
                    case 'hesitation':
                        self._watchHesitation(cfg.hesitationTime || 30);
                        break;
                    case 'exit_intent':
                        self._watchExitIntent(false);
                        break;
                    case 'returning_visitor':
                        self._handleReturningVisitor();
                        break;

                    // --- Level 5: Advisor ---
                    case 'timed_open':
                        self._scheduleAutoOpen(cfg.openDelay || 18);
                        break;

                    // --- Level 6: Hunter ---
                    case 'followup':
                        self._scheduleFollowup(cfg.followupDelay || 25);
                        break;
                    case 'exit_overlay':
                        self._watchExitIntent(true);
                        break;

                    // --- Level 7: Blitz ---
                    case 'immediate_open':
                        self._immediateOpen();
                        break;
                    case 'rapid_messages':
                        self._scheduleRapidMessages();
                        break;
                    case 'exit_reopen':
                        self._watchExitReopen();
                        break;
                    case 'scroll_reopen':
                        self._watchScrollReopen();
                        break;
                }
            });
        },

        // =====================================================================
        // Level 2: Observer behaviors
        // =====================================================================
        _addPulseToButton: function() {
            $('#convertybot-chat-button').addClass('has-pulse');
        },

        _showOnlineIndicator: function() {
            var $btn = $('#convertybot-chat-button');
            if (!$btn.find('.convertybot-online-indicator').length) {
                $btn.append('<span class="convertybot-online-indicator"></span>');
            }
        },

        _addHoverTooltip: function() {
            var $btn = $('#convertybot-chat-button');
            if (!$btn.find('.convertybot-hover-tooltip').length) {
                $btn.append('<span class="convertybot-hover-tooltip">' + this._escHtml(this.config.chatbotName || 'AI') + ' is online</span>');
            }
        },

        // =====================================================================
        // Level 3: Timed teaser bubble
        // =====================================================================
        _scheduleTeaserBubble: function(delaySec, durationSec) {
            var self = this;
            var t = setTimeout(function() {
                if (self.chatOpened || self.triggered) return;
                var msg = self.pageType === 'product' ? self.teaserMessages.product
                        : self.pageType === 'cart'    ? self.teaserMessages.cart
                        : self.isReturningVisitor     ? self.teaserMessages.returning
                        : self.teaserMessages.default;
                self.showTeaserBubble(msg);
                self._markTriggered('timed_teaser');

                // Auto-hide after duration
                var t2 = setTimeout(function() {
                    self.hideTeaserBubble();
                    // Only show badge if user hasn't opened chat
                    if (!self.chatOpened) {
                        self.updateBadge(1);
                    }
                }, durationSec * 1000);
                self.timers.push(t2);
            }, delaySec * 1000);
            this.timers.push(t);
        },

        // =====================================================================
        // Level 4: Smart Seller behaviors
        // =====================================================================
        _watchScrollDepth: function(threshold) {
            var self = this;
            var handler = function() {
                if (self.chatOpened || self._isOnceBlocked()) return;
                if (self.scrollDepth >= threshold) {
                    self._fireProactiveTrigger('scroll_depth');
                    self._removeListener('scroll_depth');
                }
            };
            this._addListener('scroll', handler, 'scroll_depth');
        },

        _watchPageViews: function(threshold) {
            if (this.pageViewCount >= threshold && !this._isOnceBlocked()) {
                this._fireProactiveTrigger('multi_page');
            }
        },

        _watchHesitation: function(seconds) {
            var self = this;
            // Only on product pages
            if (this.pageType !== 'product') return;
            var t = setTimeout(function() {
                if (self.chatOpened || self._isOnceBlocked()) return;
                self._fireProactiveTrigger('hesitation');
            }, seconds * 1000);
            this.timers.push(t);
        },

        _watchExitIntent: function(showOverlay) {
            // Desktop only — mouseleave on document where clientY < 0
            if ('ontouchstart' in window) return;
            var self = this;
            var handler = function(e) {
                if (e.clientY > 0) return;
                if (self.exitIntentFired) return;
                self.exitIntentFired = true;

                if (showOverlay) {
                    self.showExitOverlay();
                } else if (!self.chatOpened && !self._isOnceBlocked()) {
                    self._fireProactiveTrigger('exit_intent');
                }
            };
            this._addListener('mouseleave', handler, 'exit_intent', document.documentElement);
        },

        _handleReturningVisitor: function() {
            if (this.isReturningVisitor && !this._isOnceBlocked()) {
                var self = this;
                // Slight delay to let page render
                var t = setTimeout(function() {
                    if (self.chatOpened) return;
                    // Route through _fireProactiveTrigger so Level 4+ auto-opens
                    self._fireProactiveTrigger('returning_visitor');
                }, 3000);
                this.timers.push(t);
            }
        },

        // =====================================================================
        // Level 5: Advisor — Timed auto-open
        // =====================================================================
        _scheduleAutoOpen: function(delaySec) {
            var self = this;
            var t = setTimeout(function() {
                if (self.chatOpened || self._isOnceBlocked()) return;
                self.triggerProactiveOpen('timed_open');
            }, delaySec * 1000);
            this.timers.push(t);
        },

        // =====================================================================
        // Level 6: Hunter — Followup + exit overlay
        // =====================================================================
        _scheduleFollowup: function(delaySec) {
            var self = this;
            var t = setTimeout(function() {
                if (self._visitorResponded) return;
                // AI-first: try backend, fall back to hardcoded
                self._fetchContextualFollowup('followup', 0, function(msg) {
                    if (!msg || self._visitorResponded) return;
                    self._injectFollowupMessage(msg);
                });
            }, delaySec * 1000);
            this._followupTimers.push(t);
        },

        // =====================================================================
        // Level 7: Blitz — Immediate open + rapid messages
        // =====================================================================
        _immediateOpen: function() {
            var self = this;
            // Small delay so the page actually renders first
            var t = setTimeout(function() {
                self.triggerProactiveOpen('immediate_open');
            }, 500);
            this.timers.push(t);
        },

        _scheduleRapidMessages: function() {
            var self = this;
            var delays = [8000, 18000, 30000];
            delays.forEach(function(delay, index) {
                var t = setTimeout(function() {
                    if (self._visitorResponded) return;
                    self._fetchContextualFollowup('rapid', index, function(msg) {
                        if (!msg || self._visitorResponded) return;
                        self._injectFollowupMessage(msg);
                    });
                }, delay);
                self._followupTimers.push(t);
            });
        },

        /**
         * Level 7: Re-open chat on exit intent
         * FIXED: Added cooldown (30s) and max re-open count (3) to prevent infinite cycle
         */
        _watchExitReopen: function() {
            if ('ontouchstart' in window) return;
            var self = this;
            var handler = function(e) {
                if (e.clientY > 0) return;
                if (self._reopenCooldownActive) return;
                if (self._reopenCount >= self._maxReopens) return;
                if (!self.chatOpened && window.ConvertyBotChat && !window.ConvertyBotChat.isOpen) {
                    self._reopenCount++;
                    self._reopenCooldownActive = true;
                    self.triggerProactiveOpen('exit_reopen');
                    // Cooldown timer
                    var t = setTimeout(function() {
                        self._reopenCooldownActive = false;
                    }, self._reopenCooldownMs);
                    self.timers.push(t);
                }
            };
            this._addListener('mouseleave', handler, 'exit_reopen', document.documentElement);
        },

        /**
         * Level 7: Re-open chat on significant scroll-up
         * FIXED: Added cooldown (30s) and max re-open count (shared with exit reopen)
         */
        _watchScrollReopen: function() {
            var self = this;
            var lastScroll = window.scrollY || window.pageYOffset || 0;
            var handler = function() {
                var current = window.scrollY || window.pageYOffset || 0;
                // If user scrolled back up significantly (200px+) and chat is closed
                if (lastScroll - current > 200) {
                    if (self._reopenCooldownActive) { lastScroll = current; return; }
                    if (self._reopenCount >= self._maxReopens) { lastScroll = current; return; }
                    if (!self.chatOpened && window.ConvertyBotChat && !window.ConvertyBotChat.isOpen) {
                        self._reopenCount++;
                        self._reopenCooldownActive = true;
                        self.triggerProactiveOpen('scroll_reopen');
                        var t = setTimeout(function() {
                            self._reopenCooldownActive = false;
                        }, self._reopenCooldownMs);
                        self.timers.push(t);
                    }
                }
                lastScroll = current;
            };
            this._addListener('scroll', handler, 'scroll_reopen');
        },

        // =====================================================================
        // Core Trigger Actions
        // =====================================================================
        _fireProactiveTrigger: function(triggerType) {
            if (this.chatOpened) return;

            // Levels 1-3: passive (teaser bubble only). Levels 4+: active (auto-open chat and talk)
            if (this.level <= 3) {
                var msg = this._getTeaserForTrigger(triggerType);
                this.showTeaserBubble(msg);
                this._markTriggered(triggerType);
                var self = this;
                var t = setTimeout(function() {
                    self.hideTeaserBubble();
                    if (!self.chatOpened) {
                        self.updateBadge(1);
                    }
                }, 6000);
                this.timers.push(t);
            } else {
                this.triggerProactiveOpen(triggerType);
            }
        },

        _getTeaserForTrigger: function(triggerType) {
            switch (triggerType) {
                case 'scroll_depth':
                    return this.pageType === 'product' ? this.teaserMessages.product : this.teaserMessages.default;
                case 'exit_intent':
                    return this.teaserMessages.exit;
                case 'returning_visitor':
                    return this.teaserMessages.returning;
                case 'multi_page':
                case 'hesitation':
                default:
                    return this.teaserMessages.default;
            }
        },

        // =====================================================================
        // UI Actions
        // =====================================================================
        showTeaserBubble: function(message) {
            var $bubble = $('#convertybot-teaser-bubble');
            if (!$bubble.length) return;
            // Don't show if chat is already open
            if (this.chatOpened) return;

            $bubble.find('.teaser-bubble-text').text(message || this.teaserMessages.default);
            // Update bot name from config (in case template rendered before config was ready)
            var chatbotName = this.config.chatbotName || 'AI Assistant';
            var $name = $bubble.find('.teaser-bubble-name');
            if ($name.length) $name.text(chatbotName);

            $bubble.addClass('visible');
            this._teaserCurrentlyVisible = true;
            this._teaserShowTimestamp = Date.now();
            this._trackProactiveEvent('proactive_shown', { type: 'teaser' });
        },

        hideTeaserBubble: function() {
            $('#convertybot-teaser-bubble').removeClass('visible');
            this._teaserCurrentlyVisible = false;
        },

        updateBadge: function(count) {
            var $badge = $('.convertybot-badge');
            if ($badge.length) {
                $badge.text(count).addClass('active').show();
            }
        },

        showExitOverlay: function() {
            var $overlay = $('#convertybot-exit-overlay');
            if (!$overlay.length) return;

            var msg = this.teaserMessages.exit;
            $overlay.find('.exit-overlay-text').text(msg);
            $overlay.addClass('visible');
            // Trap focus inside overlay
            $overlay.attr('aria-hidden', 'false');
            $overlay.find('.exit-overlay-chat-btn').focus();
            this._markTriggered('exit_overlay');
            this._trackProactiveEvent('proactive_shown', { type: 'exit_overlay' });
        },

        hideExitOverlay: function() {
            var $overlay = $('#convertybot-exit-overlay');
            $overlay.removeClass('visible');
            $overlay.attr('aria-hidden', 'true');
        },

        triggerProactiveOpen: function(triggerType) {
            if (!window.ConvertyBotChat) return;
            // Concurrency guard — prevent overlapping open attempts
            if (this._proactiveOpenInFlight) return;

            // If a teaser bubble is currently visible and hasn't been up long enough,
            // delay the auto-open so the visitor can read the teaser first
            if (this._teaserCurrentlyVisible) {
                var elapsed = Date.now() - this._teaserShowTimestamp;
                if (elapsed < this._teaserMinReadMs) {
                    var self = this;
                    var remaining = this._teaserMinReadMs - elapsed;
                    var t = setTimeout(function() {
                        self.hideTeaserBubble();
                        self.triggerProactiveOpen(triggerType);
                    }, remaining);
                    this.timers.push(t);
                    return;
                }
                // Teaser has been up long enough, hide it and proceed
                this.hideTeaserBubble();
            }

            this._proactiveOpenInFlight = true;

            this._markTriggered(triggerType);
            this._visitorResponded = false;
            this._clearFollowupTimers();

            // Try to get contextual message from backend (Phase 2)
            var self = this;
            this._fetchContextualMessage(triggerType, function(contextualMsg) {
                self._proactiveOpenInFlight = false;

                // If user already opened chat manually while we were fetching, skip
                if (self.chatOpened) return;

                var message = contextualMsg || self._getTeaserForTrigger(triggerType);

                // Store as the welcome message for when user opens chat
                storageSet(sessionStorage, 'convertybot_proactive_welcome', message);
                if (window.ConvertyBotChat) {
                    window.ConvertyBotChat._proactiveWelcomeMessage = message;
                }

                // Show teaser bubble (non-intrusive — doesn't open the chat)
                self.showTeaserBubble(message);

                // Update badge to indicate an unread message
                self._unreadCount = Math.max(self._unreadCount, 1);
                self.updateBadge(self._unreadCount);

                // Auto-hide teaser after 8s — badge stays visible
                var hideTimer = setTimeout(function() {
                    self.hideTeaserBubble();
                }, 8000);
                self.timers.push(hideTimer);

                // Schedule smart followup messages if visitor doesn't respond
                self._scheduleSmartFollowups(triggerType);

                self._trackProactiveEvent('proactive_shown', { type: 'teaser_notification', trigger: triggerType });
            });
        },

        /**
         * Replace the first bot message with a contextual proactive message.
         * FIXED: Uses polling (up to 2s) to wait for the welcome message DOM element,
         * since openChat() may render the message asynchronously.
         */
        _replaceWelcomeMessage: function(newMessage) {
            var maxAttempts = 10;
            var attempt = 0;
            var escapedMsg = this._escHtml(newMessage);

            // Persist the contextual message so it survives page navigation
            storageSet(sessionStorage, 'convertybot_proactive_welcome', newMessage);
            if (window.ConvertyBotChat) {
                window.ConvertyBotChat._proactiveWelcomeMessage = newMessage;
            }

            function tryReplace() {
                var $firstBotMsg = $('#convertybot-chat-messages .convertybot-message.bot:first .message-bubble');
                if ($firstBotMsg.length) {
                    // Replace the welcome message text with the contextual AI message
                    $firstBotMsg.html(escapedMsg);
                    // Remove suggestion chips from the welcome message (they don't match the contextual message)
                    $firstBotMsg.closest('.convertybot-message').find('.message-suggestions').remove();
                    return;
                }
                attempt++;
                if (attempt < maxAttempts) {
                    setTimeout(tryReplace, 200);
                } else {
                    // Fallback: if no bot message found after all attempts, inject one directly
                    if (window.ConvertyBotChat && typeof window.ConvertyBotChat.addMessage === 'function') {
                        window.ConvertyBotChat.addMessage(newMessage, 'bot');
                    }
                }
            }
            tryReplace();
        },

        _injectFollowupMessage: function(message) {
            if (!window.ConvertyBotChat) return;
            if (!message) return;

            // Dedup: don't inject the exact same message twice in a row
            if (message === this._lastInjectedMessage) return;
            this._lastInjectedMessage = message;

            // If chat is open, inject directly
            if (window.ConvertyBotChat.isOpen) {
                window.ConvertyBotChat.addMessage(message, 'bot');
                return;
            }

            // If chat is closed, still add the message to DOM + history so it shows when reopened
            // and update badge to notify visitor of unread messages
            if (typeof window.ConvertyBotChat.addMessage === 'function') {
                window.ConvertyBotChat.addMessage(message, 'bot');
            }

            // Show badge with unread count
            this._unreadCount = (this._unreadCount || 0) + 1;
            this.updateBadge(this._unreadCount);
        },

        /**
         * Fetch an AI-generated followup message. Falls back to hardcoded on failure/timeout.
         */
        _fetchContextualFollowup: function(triggerType, index, callback) {
            var self = this;
            var followupTrigger = 'followup_' + triggerType;

            if (!this.config.apiUrl || !this.config.apiKey) {
                callback(this._getFollowupMessage(triggerType, index));
                return;
            }

            var payload = this._buildEnrichedPayload(followupTrigger);
            payload.followupIndex = index;

            var timedOut = false;
            var timeout = setTimeout(function() {
                timedOut = true;
                callback(self._getFollowupMessage(triggerType, index));
            }, 2000);

            $.ajax({
                url: this.config.apiUrl + '/proactive/message',
                type: 'POST',
                contentType: 'application/json',
                headers: { 'X-API-Key': this.config.apiKey },
                data: JSON.stringify(payload),
                success: function(response) {
                    clearTimeout(timeout);
                    if (!timedOut && response && response.success && response.data && response.data.message) {
                        callback(response.data.message);
                    } else if (!timedOut) {
                        callback(self._getFollowupMessage(triggerType, index));
                    }
                },
                error: function() {
                    clearTimeout(timeout);
                    if (!timedOut) {
                        callback(self._getFollowupMessage(triggerType, index));
                    }
                }
            });
        },

        /**
         * Schedule smart followup messages after proactive open.
         * Tries AI-generated messages first, falls back to hardcoded.
         * Respects level config: followupDelay (seconds between each) and followupCount (max messages).
         */
        _scheduleSmartFollowups: function(triggerType) {
            var self = this;
            var cfg = this.levelConfigs[this.level];
            var count = (cfg && cfg.followupCount) || 0;
            var delay = (cfg && cfg.followupDelay) || 20;

            if (count <= 0) return;

            for (var i = 0; i < count; i++) {
                (function(index) {
                    var t = setTimeout(function() {
                        if (!window.ConvertyBotChat) return;
                        if (self._visitorResponded) return;

                        // Try AI-generated followup first, fall back to hardcoded
                        self._fetchContextualFollowup(triggerType, index, function(msg) {
                            if (!msg) return;
                            if (self._visitorResponded) return;

                            self._injectFollowupMessage(msg);
                            self._trackProactiveEvent('proactive_followup', {
                                type: 'smart_followup',
                                index: index,
                                trigger: triggerType
                            });
                        });
                    }, delay * 1000 * (index + 1));
                    self._followupTimers.push(t);
                })(i);
            }
        },

        /**
         * Generate contextual followup messages based on page type and trigger.
         */
        _getFollowupMessage: function(triggerType, index) {
            var productName = this.productName;
            var messages;

            if (this.pageType === 'product' && productName) {
                messages = [
                    'I can tell you more about ' + productName + ' \u2014 pricing, availability, or similar options. Just ask!',
                    'Customers who viewed ' + productName + ' also loved our best sellers. Want me to show you?'
                ];
            } else if (this.pageType === 'cart') {
                messages = [
                    'Need help with your order? I can assist with shipping, payments, or finding the right size.',
                    'Looking for a discount? Ask me about current promotions!'
                ];
            } else if (triggerType === 're_engage') {
                messages = [
                    'Still browsing? Let me know if I can help you find something!',
                    'I can suggest products based on what you\'re looking at. Just ask!'
                ];
            } else {
                messages = [
                    'I can suggest products based on what you\'re browsing. Want personalized recommendations?',
                    'Looking for something specific? Tell me what you need and I\'ll help you find it.'
                ];
            }

            return messages[Math.min(index, messages.length - 1)];
        },

        /**
         * Cancel all scheduled followup timers.
         */
        _clearFollowupTimers: function() {
            this._followupTimers.forEach(function(t) { clearTimeout(t); });
            this._followupTimers = [];
        },

        // =====================================================================
        // Accessibility Handlers
        // =====================================================================
        _bindAccessibilityHandlers: function() {
            var self = this;
            // Escape key closes exit overlay
            $(document).on('keydown.convertybot-proactive', function(e) {
                if (e.key === 'Escape' || e.keyCode === 27) {
                    var $overlay = $('#convertybot-exit-overlay');
                    if ($overlay.hasClass('visible')) {
                        self.hideExitOverlay();
                        self._trackProactiveEvent('proactive_dismissed', { type: 'exit_overlay', method: 'keyboard' });
                        // Return focus to chat button
                        $('#convertybot-chat-button').focus();
                    }
                    var $bubble = $('#convertybot-teaser-bubble');
                    if ($bubble.hasClass('visible')) {
                        self.hideTeaserBubble();
                        self._trackProactiveEvent('proactive_dismissed', { type: 'teaser', method: 'keyboard' });
                    }
                }
            });

            // Trap focus within exit overlay when it's visible
            $(document).on('keydown.convertybot-focus-trap', function(e) {
                if (e.key !== 'Tab' && e.keyCode !== 9) return;
                var $overlay = $('#convertybot-exit-overlay');
                if (!$overlay.hasClass('visible')) return;

                var $focusable = $overlay.find('button:visible, [tabindex]:not([tabindex="-1"])');
                if ($focusable.length === 0) return;

                var $first = $focusable.first();
                var $last = $focusable.last();

                if (e.shiftKey) {
                    if ($(document.activeElement).is($first) || !$overlay.has(document.activeElement).length) {
                        e.preventDefault();
                        $last.focus();
                    }
                } else {
                    if ($(document.activeElement).is($last) || !$overlay.has(document.activeElement).length) {
                        e.preventDefault();
                        $first.focus();
                    }
                }
            });
        },

        // =====================================================================
        // Behavioral Signal Trackers
        // =====================================================================
        _startTimeTracker: function() {
            var self = this;
            var t = setInterval(function() {
                self.timeOnPage++;
            }, 1000);
            this.timers.push(t);
        },

        _startScrollTracker: function() {
            var self = this;
            var handler = function() {
                var scrollTop  = window.pageYOffset || document.documentElement.scrollTop;
                var docHeight  = Math.max(
                    document.body.scrollHeight, document.documentElement.scrollHeight,
                    document.body.offsetHeight, document.documentElement.offsetHeight
                );
                var winHeight  = window.innerHeight;
                var scrollable = docHeight - winHeight;
                if (scrollable > 0) {
                    self.scrollDepth = Math.round((scrollTop / scrollable) * 100);
                }
            };
            this._addListener('scroll', handler, 'scroll_tracker');
        },

        _trackPageViews: function() {
            var key = 'convertybot_page_views';
            var count = parseInt(storageGet(sessionStorage, key) || '0', 10);
            count++;
            storageSet(sessionStorage, key, count.toString());
            this.pageViewCount = count;

            // Track product URLs for comparison detection (capped at 50)
            if (this.pageType === 'product' && this.productId) {
                var productsKey = 'convertybot_viewed_products';
                var raw = storageGet(sessionStorage, productsKey);
                var viewed = [];
                try { viewed = JSON.parse(raw || '[]'); } catch (e) { viewed = []; }
                if (!Array.isArray(viewed)) viewed = [];
                if (viewed.indexOf(this.productId) === -1) {
                    if (viewed.length >= 50) {
                        viewed.shift();
                    }
                    viewed.push(this.productId);
                    storageSet(sessionStorage, productsKey, JSON.stringify(viewed));
                }
            }

            // Track page history (array of {type, title, ts}, capped at 20)
            var historyKey = 'convertybot_page_history';
            var rawHistory = storageGet(sessionStorage, historyKey);
            var pageHistory = [];
            try { pageHistory = JSON.parse(rawHistory || '[]'); } catch (e) { pageHistory = []; }
            if (!Array.isArray(pageHistory)) pageHistory = [];
            if (pageHistory.length >= 20) {
                pageHistory.shift();
            }
            pageHistory.push({
                type: this.pageType,
                title: (document.title || '').substring(0, 200),
                ts: Date.now()
            });
            storageSet(sessionStorage, historyKey, JSON.stringify(pageHistory));

            // Track consecutive category page count (reset on non-category visit)
            var catKey = 'convertybot_cat_page_count';
            var isCategory = (this.pageType === 'category' || this.pageType === 'shop' || this.pageType === 'collection');
            if (isCategory) {
                var catCount = parseInt(storageGet(sessionStorage, catKey) || '0', 10);
                catCount++;
                storageSet(sessionStorage, catKey, catCount.toString());
            } else {
                storageSet(sessionStorage, catKey, '0');
            }
        },

        _detectReturningVisitor: function() {
            var key = 'convertybot_last_visit';
            var lastVisit = storageGet(localStorage, key);
            if (lastVisit) {
                var daysSince = (Date.now() - parseInt(lastVisit, 10)) / (1000 * 60 * 60 * 24);
                this.isReturningVisitor = (daysSince >= 0.01 && daysSince <= 30); // At least ~15min ago
            }
            storageSet(localStorage, key, Date.now().toString());
        },

        // =====================================================================
        // Session State Management
        // =====================================================================
        _loadSessionState: function() {
            var stateKey = 'convertybot_proactive_state';
            var state = storageGet(sessionStorage, stateKey);
            if (state) {
                try {
                    var parsed = JSON.parse(state);
                    this.triggered = !!parsed.triggered;
                } catch (e) {
                    this.triggered = false;
                }
            }
        },

        _markTriggered: function(triggerType) {
            this.triggered = true;
            this._lastTriggerType = triggerType;
            var stateKey = 'convertybot_proactive_state';
            storageSet(sessionStorage, stateKey, JSON.stringify({
                triggered: true,
                triggerType: triggerType,
                timestamp: Date.now()
            }));
        },

        _isOnceBlocked: function() {
            var cfg = this.levelConfigs[this.level];
            return cfg && cfg.oncePerSession && this.triggered;
        },

        // =====================================================================
        // Phase 2: Contextual Message Fetch (backend integration)
        // =====================================================================
        /**
         * Build an enriched payload shared by all API calls.
         * Collects session data: viewed products, page history, dwell times, user info.
         */
        _buildEnrichedPayload: function(triggerType, extraFields) {
            // Viewed products (last 10)
            var viewedRaw = storageGet(sessionStorage, 'convertybot_viewed_products');
            var viewedProducts = [];
            try { viewedProducts = JSON.parse(viewedRaw || '[]'); } catch (e) { viewedProducts = []; }
            if (!Array.isArray(viewedProducts)) viewedProducts = [];
            viewedProducts = viewedProducts.slice(-10);

            // Page history (last 5)
            var historyRaw = storageGet(sessionStorage, 'convertybot_page_history');
            var pageHistory = [];
            try { pageHistory = JSON.parse(historyRaw || '[]'); } catch (e) { pageHistory = []; }
            if (!Array.isArray(pageHistory)) pageHistory = [];
            pageHistory = pageHistory.slice(-5);

            // Category page count
            var catPageCount = parseInt(storageGet(sessionStorage, 'convertybot_cat_page_count') || '0', 10);

            // User info (if available from config or page)
            var isLoggedIn = !!(this.config.isLoggedIn || (window.convertyBotConfig && window.convertyBotConfig.isLoggedIn));
            var userName = this.config.userName || (window.convertyBotConfig && window.convertyBotConfig.userName) || '';

            var pageContext = {
                pageType: this.pageType,
                productName: this.productName,
                productId: this.productId,
                pageUrl: window.location.href,
                pageTitle: document.title,
                scrollDepth: this.scrollDepth,
                timeOnPage: this.timeOnPage,
                pageViews: this.pageViewCount,
                isReturning: this.isReturningVisitor,
                viewedProducts: viewedProducts,
                pageHistory: pageHistory,
                categoryPageCount: catPageCount,
                isLoggedIn: isLoggedIn,
                userName: userName
            };

            // Merge extra fields (e.g. productDwellTime, cartIdleTime)
            if (extraFields) {
                for (var k in extraFields) {
                    if (extraFields.hasOwnProperty(k)) {
                        pageContext[k] = extraFields[k];
                    }
                }
            }

            return {
                triggerType: triggerType,
                pageContext: pageContext,
                engagementLevel: this.level
            };
        },

        _fetchContextualMessage: function(triggerType, callback, extraPayloadFields) {
            // Check if API is available and we have the necessary config
            if (!this.config.apiUrl || !this.config.apiKey) {
                callback(null);
                return;
            }

            var payload = this._buildEnrichedPayload(triggerType, extraPayloadFields);

            // 2-second timeout for API call
            var timedOut = false;
            var timeout = setTimeout(function() {
                timedOut = true;
                callback(null); // Fall back to generic message
            }, 2000);

            $.ajax({
                url: this.config.apiUrl + '/proactive/message',
                type: 'POST',
                contentType: 'application/json',
                headers: { 'X-API-Key': this.config.apiKey },
                data: JSON.stringify(payload),
                success: function(response) {
                    clearTimeout(timeout);
                    if (!timedOut && response && response.success && response.data && response.data.message) {
                        callback(response.data.message);
                    } else if (!timedOut) {
                        callback(null);
                    }
                },
                error: function() {
                    clearTimeout(timeout);
                    if (!timedOut) {
                        callback(null);
                    }
                }
            });
        },

        // =====================================================================
        // Behavior Watcher — Action-Based Triggers (levels 4+)
        // =====================================================================

        /**
         * Start monitoring real-time visitor actions for behavior-based triggers.
         * Activated for levels 4+ in _applyLevelBehavior().
         */
        _startBehaviorWatcher: function() {
            if (this._behaviorWatcherActive) return;
            this._behaviorWatcherActive = true;

            var self = this;

            // --- Product Dwell: 45s on a product page without action ---
            if (this.pageType === 'product') {
                this._productDwellTimer = setTimeout(function() {
                    if (self._visitorResponded || self.chatOpened) return;
                    self._fireBehaviorTrigger('product_dwell', { productDwellTime: 45 });
                }, 45000);
                this.timers.push(this._productDwellTimer);
            }

            // --- Cart Idle: 60s idle on cart page ---
            if (this.pageType === 'cart' || this.pageType === 'checkout') {
                this._cartIdleTimer = setTimeout(function() {
                    if (self._visitorResponded || self.chatOpened) return;
                    self._fireBehaviorTrigger('cart_idle', { cartIdleTime: 60 });
                }, 60000);
                this.timers.push(this._cartIdleTimer);
            }

            // --- Deep Scroll: scroll past 80% ---
            var deepScrollHandler = function() {
                if (self._deepScrollFired) return;
                if (self._visitorResponded || self.chatOpened) return;
                if (self.scrollDepth >= 80) {
                    self._deepScrollFired = true;
                    self._fireBehaviorTrigger('deep_scroll');
                    self._removeListener('behavior_deep_scroll');
                }
            };
            this._addListener('scroll', deepScrollHandler, 'behavior_deep_scroll');

            // --- Product Comparison: 3+ unique products viewed ---
            if (!this._productComparisonFired) {
                var productsRaw = storageGet(sessionStorage, 'convertybot_viewed_products');
                var viewed = [];
                try { viewed = JSON.parse(productsRaw || '[]'); } catch (e) { viewed = []; }
                if (Array.isArray(viewed) && viewed.length >= 3 && this.pageType === 'product') {
                    this._productComparisonFired = true;
                    // Small delay to not conflict with page load triggers
                    var compTimer = setTimeout(function() {
                        if (self._visitorResponded || self.chatOpened) return;
                        self._fireBehaviorTrigger('product_comparison');
                    }, 3000);
                    this.timers.push(compTimer);
                }
            }

            // --- Category Browsing: 3+ category pages without picking a product ---
            if (!this._categoryBrowsingFired) {
                var catCount = parseInt(storageGet(sessionStorage, 'convertybot_cat_page_count') || '0', 10);
                var isCategory = (this.pageType === 'category' || this.pageType === 'shop' || this.pageType === 'collection');
                if (isCategory && catCount >= 3) {
                    this._categoryBrowsingFired = true;
                    var catTimer = setTimeout(function() {
                        if (self._visitorResponded || self.chatOpened) return;
                        self._fireBehaviorTrigger('category_browsing');
                    }, 2000);
                    this.timers.push(catTimer);
                }
            }

            // --- Coupon Eligibility: check if visitor qualifies for a coupon rule ---
            this._checkCouponEligibility();
        },

        /**
         * Check if the visitor meets coupon rule conditions and proactively offer a discount.
         * Reads coupon rules from config (if exposed by backend) and matches against session data.
         */
        _checkCouponEligibility: function() {
            var self = this;
            // Coupon rules can be provided in convertyBotConfig.couponRules (array)
            var rules = this.config.couponRules || (window.convertyBotConfig && window.convertyBotConfig.couponRules);
            if (!rules || !Array.isArray(rules) || rules.length === 0) return;

            var viewedRaw = storageGet(sessionStorage, 'convertybot_viewed_products');
            var viewedProducts = [];
            try { viewedProducts = JSON.parse(viewedRaw || '[]'); } catch (e) { viewedProducts = []; }
            if (!Array.isArray(viewedProducts)) viewedProducts = [];

            var alreadyOffered = storageGet(sessionStorage, 'convertybot_coupon_offered');
            if (alreadyOffered) return; // Only offer once per session

            for (var i = 0; i < rules.length; i++) {
                var rule = rules[i];
                if (!rule || !rule.active) continue;

                var matched = false;

                // Match by page views threshold
                if (rule.condition === 'page_views' && this.pageViewCount >= (rule.threshold || 3)) {
                    matched = true;
                }
                // Match by time on site
                if (rule.condition === 'time_on_site' && this.timeOnPage >= (rule.threshold || 60)) {
                    matched = true;
                }
                // Match by products viewed count
                if (rule.condition === 'products_viewed' && viewedProducts.length >= (rule.threshold || 3)) {
                    matched = true;
                }
                // Match by specific category browsing
                if (rule.condition === 'category_visit' && rule.category) {
                    // Check from PHP config or detect from URL (Shopify: /collections/slug, WooCommerce: /product-category/slug)
                    var currentCatSlug = this.config.categorySlug || '';
                    if (!currentCatSlug) {
                        var catMatch = window.location.pathname.match(/\/(?:collections|product-category)\/([^\/\?#]+)/);
                        if (catMatch) currentCatSlug = catMatch[1];
                    }
                    if (this.pageType === 'category' && currentCatSlug === rule.category) {
                        matched = true;
                    }
                }
                // Match by specific product page
                if (rule.condition === 'product_visit' && rule.productId) {
                    if (this.productId === rule.productId) {
                        matched = true;
                    }
                }
                // Match by cart page visit
                if (rule.condition === 'cart_visit' && (this.pageType === 'cart' || this.pageType === 'checkout')) {
                    matched = true;
                }
                // Match by returning visitor
                if (rule.condition === 'returning_visitor' && this.isReturningVisitor) {
                    matched = true;
                }

                if (matched) {
                    storageSet(sessionStorage, 'convertybot_coupon_offered', 'true');
                    var couponInfo = {
                        couponCode: rule.couponCode || '',
                        discountType: rule.discountType || 'percentage',
                        discountValue: rule.discountValue || 10,
                        targetProduct: rule.targetProduct || '',
                        targetCategory: rule.targetCategory || ''
                    };

                    // Fire as a behavior trigger with coupon context
                    (function(info) {
                        var timer = setTimeout(function() {
                            if (self._visitorResponded) return;
                            self._fireBehaviorTrigger('coupon_eligible', {
                                couponCode: info.couponCode,
                                discountType: info.discountType,
                                discountValue: info.discountValue,
                                targetProduct: info.targetProduct,
                                targetCategory: info.targetCategory
                            });
                        }, 5000); // 5s delay after page load
                        self.timers.push(timer);
                    })(couponInfo);

                    break; // Only offer one coupon per session
                }
            }
        },

        /**
         * Throttled behavior trigger dispatcher.
         * - 30s minimum between any two behavior messages
         * - Max 4 behavior messages per session
         * - Prevents concurrent API calls
         * - Stops if visitor responded
         */
        _fireBehaviorTrigger: function(behaviorType, extraFields) {
            // Guard: stop if visitor responded
            if (this._visitorResponded) return;

            // Guard: max behavior messages per session
            if (this._behaviorMessageCount >= this._maxBehaviorMessages) return;

            // Guard: cooldown between messages
            var now = Date.now();
            if (now - this._lastBehaviorTime < this._behaviorCooldownMs) return;

            // Guard: prevent concurrent API calls
            if (this._pendingBehaviorFetch) return;
            this._pendingBehaviorFetch = true;

            var self = this;

            // Try AI message first, fall back to hardcoded
            this._fetchContextualMessage(behaviorType, function(aiMessage) {
                self._pendingBehaviorFetch = false;

                // Re-check guards after async call
                if (self._visitorResponded) return;
                if (self._behaviorMessageCount >= self._maxBehaviorMessages) return;

                var message = aiMessage || self._getBehaviorFallbackMessage(behaviorType);
                if (!message) return;

                self._behaviorMessageCount++;
                self._lastBehaviorTime = Date.now();

                if (self.chatOpened) {
                    // Chat is open: inject message directly into the conversation
                    self._injectFollowupMessage(message);
                } else {
                    // Chat is closed: add message to history + update badge (non-intrusive)
                    if (window.ConvertyBotChat && typeof window.ConvertyBotChat.addMessage === 'function') {
                        window.ConvertyBotChat.addMessage(message, 'bot');
                    }
                    self._unreadCount++;
                    self.updateBadge(self._unreadCount);
                    self._markTriggered(behaviorType);
                }

                self._trackProactiveEvent('proactive_behavior', {
                    type: behaviorType,
                    aiGenerated: !!aiMessage,
                    count: self._behaviorMessageCount
                });
            }, extraFields);
        },

        /**
         * Hardcoded fallback messages for behavior triggers (safety net).
         */
        _getBehaviorFallbackMessage: function(behaviorType) {
            var productName = this.productName;
            var messages = {
                product_dwell: productName
                    ? 'Still thinking about ' + productName + '? I can help with any questions!'
                    : 'Need help deciding? I\'m here for you!',
                deep_scroll: 'Doing your research? Let me know if you have questions!',
                product_comparison: 'Comparing options? I can help you find the perfect fit!',
                cart_idle: 'Need help completing your order? I\'m here to assist!',
                category_browsing: 'Looking for something specific? Tell me and I\'ll help you find it!',
                coupon_eligible: 'I have a special offer for you! Want to hear about it?'
            };
            return messages[behaviorType] || 'Need help? I\'m here for you!';
        },

        // =====================================================================
        // Analytics Tracking
        // =====================================================================
        _trackProactiveEvent: function(eventName, data) {
            if (window.ConvertyBotChat && typeof window.ConvertyBotChat.trackEvent === 'function') {
                window.ConvertyBotChat.trackEvent(eventName, $.extend({
                    engagementLevel: this.level,
                    pageType: this.pageType
                }, data || {}));
            }
        },

        // =====================================================================
        // Chat State Callbacks (called from frontend.js)
        // =====================================================================
        onChatOpened: function() {
            this.chatOpened = true;
            this._unreadCount = 0;
            this.hideTeaserBubble();
            this.hideExitOverlay();
            // Clear badge
            $('.convertybot-badge').removeClass('active').hide();
            this._trackProactiveEvent('proactive_clicked');
        },

        onChatClosed: function() {
            this.chatOpened = false;
            this._visitorResponded = false;
            this._clearFollowupTimers();

            // Schedule re-engagement for levels 4+ (if not maxed out)
            if (this.level >= 4 && this._reEngageCount < this._maxReEngages) {
                var self = this;
                // Longer cooldown for less aggressive levels
                var cooldown = this.level >= 6 ? 30000 : this.level >= 5 ? 40000 : 50000;
                var t = setTimeout(function() {
                    // Don't re-engage if visitor opened chat manually
                    if (self.chatOpened) return;
                    self._reEngageCount++;

                    // All levels: non-intrusive re-engagement (AI message + badge)
                    self._fetchContextualFollowup('re_engage', 0, function(msg) {
                        if (self.chatOpened || !msg) return;
                        // Add message to chat history so it shows when reopened
                        if (window.ConvertyBotChat && typeof window.ConvertyBotChat.addMessage === 'function') {
                            window.ConvertyBotChat.addMessage(msg, 'bot');
                        }
                        self._unreadCount++;
                        self.updateBadge(self._unreadCount);
                    });

                    self._trackProactiveEvent('proactive_re_engage', {
                        level: self.level,
                        attempt: self._reEngageCount
                    });
                }, cooldown);
                self.timers.push(t);
            }
        },

        /**
         * Called when the visitor sends a message.
         * Stops all followup messages (visitor is now engaged).
         */
        onVisitorMessage: function() {
            this._visitorResponded = true;
            this._lastInjectedMessage = '';
            this._clearFollowupTimers();
        },

        // =====================================================================
        // Event Listener Management
        // =====================================================================
        /**
         * Add an event listener with optional throttling for scroll events.
         * FIXED: Correctly captures context and arguments in throttle closure.
         */
        _addListener: function(event, handler, id, target) {
            target = target || window;
            var wrappedHandler = handler;
            if (event === 'scroll') {
                var throttleTimer = null;
                wrappedHandler = function(evt) {
                    if (throttleTimer) return;
                    var ctx = this;
                    var args = arguments;
                    throttleTimer = setTimeout(function() {
                        throttleTimer = null;
                        handler.apply(ctx, args);
                    }, 150);
                };
            }
            target.addEventListener(event, wrappedHandler, { passive: true });
            this.listeners.push({ event: event, handler: wrappedHandler, id: id, target: target });
        },

        _removeListener: function(id) {
            this.listeners = this.listeners.filter(function(l) {
                if (l.id === id) {
                    l.target.removeEventListener(l.event, l.handler);
                    return false;
                }
                return true;
            });
        },

        // =====================================================================
        // Cleanup
        // =====================================================================
        destroy: function() {
            this.timers.forEach(function(t) { clearTimeout(t); clearInterval(t); });
            this.timers = [];
            this._clearFollowupTimers();
            this.listeners.forEach(function(l) {
                l.target.removeEventListener(l.event, l.handler);
            });
            this.listeners = [];
            // Reset behavior watcher state
            this._behaviorWatcherActive = false;
            this._pendingBehaviorFetch = false;
            this._deepScrollFired = false;
            this._productComparisonFired = false;
            this._categoryBrowsingFired = false;
            if (this._productDwellTimer) { clearTimeout(this._productDwellTimer); this._productDwellTimer = null; }
            if (this._cartIdleTimer) { clearTimeout(this._cartIdleTimer); this._cartIdleTimer = null; }
            // Unbind keyboard and message handlers
            $(document).off('.convertybot-proactive');
            $(document).off('.convertybot-focus-trap');
            $(document).off('convertybot:message-sent.proactive');
            this.initialized = false;
        },

        // =====================================================================
        // Client-Side Page Detection (Shopify + fallback for any platform)
        // =====================================================================

        /**
         * Detect page type from URL and DOM when not provided by server config.
         * Works for Shopify, WooCommerce, and generic e-commerce sites.
         */
        _detectPageType: function() {
            var path = window.location.pathname.toLowerCase();
            var url = window.location.href.toLowerCase();

            // Shopify patterns
            if (/\/products\/[^\/]+/.test(path)) return 'product';
            if (/\/collections\/[^\/]+/.test(path) && !/\/products\//.test(path)) return 'category';
            if (/\/collections\/?$/.test(path)) return 'shop';
            if (/\/cart\/?/.test(path)) return 'cart';
            if (/\/checkouts?\//.test(path)) return 'checkout';

            // WooCommerce patterns (fallback)
            if (/\/product\/[^\/]+/.test(path)) return 'product';
            if (/\/product-category\//.test(path)) return 'category';
            if (/\/shop\/?$/.test(path)) return 'shop';
            if (/\/cart\/?$/.test(path)) return 'cart';
            if (/\/checkout\/?/.test(path)) return 'checkout';

            // DOM-based detection
            if ($('meta[property="og:type"][content="product"]').length) return 'product';
            if ($('.product-single, .product-template, [data-product-id]').length) return 'product';
            if ($('.collection-products, .category-products').length) return 'category';

            // Home page
            if (path === '/' || path === '') return 'home';

            return 'other';
        },

        /**
         * Detect product name from DOM when not provided by server config.
         */
        _detectProductName: function() {
            if (this._detectPageType() !== 'product' && (this.pageType !== 'product')) return '';

            // Shopify product page
            var $shopifyTitle = $('h1.product-single__title, h1.product__title, [data-product-title]');
            if ($shopifyTitle.length) return $shopifyTitle.first().text().trim().substring(0, 200);

            // WooCommerce product page
            var $wooTitle = $('h1.product_title, .product-title h1');
            if ($wooTitle.length) return $wooTitle.first().text().trim().substring(0, 200);

            // Generic: og:title or page h1
            var ogTitle = $('meta[property="og:title"]').attr('content');
            if (ogTitle) return ogTitle.trim().substring(0, 200);

            var $h1 = $('h1').first();
            if ($h1.length) return $h1.text().trim().substring(0, 200);

            return '';
        },

        /**
         * Detect product ID from DOM/URL when not provided by server config.
         */
        _detectProductId: function() {
            if (this._detectPageType() !== 'product' && (this.pageType !== 'product')) return '';

            // Shopify: data attribute
            var $shopifyProduct = $('[data-product-id]');
            if ($shopifyProduct.length) return $shopifyProduct.first().attr('data-product-id') || '';

            // Shopify: meta tag
            var $shopifyMeta = $('meta[name="product-id"]');
            if ($shopifyMeta.length) return $shopifyMeta.attr('content') || '';

            // URL-based: /products/product-handle or /product/product-slug
            var match = window.location.pathname.match(/\/products?\/([^\/\?#]+)/);
            if (match) return match[1];

            // WooCommerce: body class
            var bodyClass = $('body').attr('class') || '';
            var wcMatch = bodyClass.match(/postid-(\d+)/);
            if (wcMatch) return wcMatch[1];

            return '';
        },

        // =====================================================================
        // Utility
        // =====================================================================
        _escHtml: function(str) {
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(str || ''));
            return div.innerHTML;
        }
    };

    // --- Teaser Bubble Click Handlers (delegated) ---
    $(document).on('click', '#convertybot-teaser-bubble', function(e) {
        // Don't trigger if close button was clicked
        if ($(e.target).closest('.convertybot-teaser-close').length) return;
        ConvertyBotProactive.hideTeaserBubble();
        if (window.ConvertyBotChat) {
            // The proactive welcome message is already stored — chat will use it
            window.ConvertyBotChat.openChat();
            ConvertyBotProactive._trackProactiveEvent('proactive_clicked', { type: 'teaser' });
        }
    });

    $(document).on('click', '.convertybot-teaser-close', function(e) {
        e.stopPropagation();
        ConvertyBotProactive.hideTeaserBubble();
        ConvertyBotProactive._trackProactiveEvent('proactive_dismissed', { type: 'teaser' });
    });

    // --- Exit Overlay Handlers ---
    $(document).on('click', '.exit-overlay-chat-btn', function() {
        ConvertyBotProactive.hideExitOverlay();
        if (window.ConvertyBotChat) {
            window.ConvertyBotChat.openChat();
            // Fetch contextual message for exit intent
            ConvertyBotProactive._fetchContextualMessage('exit_intent', function(contextualMsg) {
                if (contextualMsg) {
                    ConvertyBotProactive._replaceWelcomeMessage(contextualMsg);
                }
            });
            ConvertyBotProactive._trackProactiveEvent('proactive_clicked', { type: 'exit_overlay' });
        }
    });

    $(document).on('click', '.exit-overlay-close', function() {
        ConvertyBotProactive.hideExitOverlay();
        ConvertyBotProactive._trackProactiveEvent('proactive_dismissed', { type: 'exit_overlay' });
    });

    // Close exit overlay when clicking the backdrop (not the card)
    $(document).on('click', '#convertybot-exit-overlay', function(e) {
        if ($(e.target).is('#convertybot-exit-overlay')) {
            ConvertyBotProactive.hideExitOverlay();
            ConvertyBotProactive._trackProactiveEvent('proactive_dismissed', { type: 'exit_overlay', method: 'backdrop' });
        }
    });

})(jQuery);
