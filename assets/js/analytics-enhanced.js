/**
 * Enhanced Analytics and Engagement Tracking System
 * Features: Real-time user behavior tracking, Advanced engagement metrics,
 * Conversion tracking, A/B testing support, Privacy-compliant analytics
 */

(function() {
    'use strict';
    
    class AdvancedAnalytics {
        constructor(config = {}) {
            this.config = {
                enableHeatmaps: config.enableHeatmaps ?? true,
                enableScrollTracking: config.enableScrollTracking ?? true,
                enableClickTracking: config.enableClickTracking ?? true,
                enableConversionTracking: config.enableConversionTracking ?? true,
                enableABTesting: config.enableABTesting ?? false,
                enablePrivacyMode: config.enablePrivacyMode ?? false,
                sampleRate: config.sampleRate ?? 1.0, // 100% by default
                sessionTimeout: config.sessionTimeout ?? 30 * 60 * 1000, // 30 minutes
                batchSize: config.batchSize ?? 20,
                flushInterval: config.flushInterval ?? 10000, // 10 seconds
                ...config
            };
            
            this.sessionId = this.generateSessionId();
            this.userId = this.getUserId();
            this.events = [];
            this.metrics = {};
            this.heatmapData = [];
            this.experiments = {};
            this.isTracking = false;
            this.startTime = Date.now();
            this.lastActivity = Date.now();
            
            // Performance tracking
            this.performanceMetrics = {
                pageLoadTime: 0,
                chatInitTime: 0,
                firstInteractionTime: 0,
                totalInteractions: 0,
                errorCount: 0
            };
            
            // Conversion funnel tracking
            this.conversionFunnel = {
                'page_view': { step: 1, completed: false },
                'chat_opened': { step: 2, completed: false },
                'message_sent': { step: 3, completed: false },
                'product_viewed': { step: 4, completed: false },
                'add_to_cart': { step: 5, completed: false },
                'checkout_started': { step: 6, completed: false },
                'purchase_completed': { step: 7, completed: false }
            };
            
            this.init();
        }
        
        init() {
            if (!this.shouldTrack()) {
                console.log('Analytics: Tracking disabled due to sampling or privacy settings');
                return;
            }
            
            this.isTracking = true;
            this.setupEventListeners();
            this.startSession();
            this.initializeABTesting();
            this.trackPageLoad();
            this.startPeriodicFlush();
            
            console.log('Analytics: Advanced tracking initialized');
        }
        
        shouldTrack() {
            // Respect Do Not Track header
            if (navigator.doNotTrack === '1' || this.config.enablePrivacyMode) {
                return false;
            }
            
            // Sample rate check
            return Math.random() < this.config.sampleRate;
        }
        
        generateSessionId() {
            return 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
        }
        
        getUserId() {
            // Try to get from various sources
            const sources = [
                () => window.convertyBotFrontend?.user?.id,
                () => localStorage.getItem('convertybot_user_id'),
                () => this.getCookie('convertybot_user_id')
            ];
            
            for (const source of sources) {
                const id = source();
                if (id) return id;
            }
            
            // Generate anonymous ID
            const anonymousId = 'anon_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            localStorage.setItem('convertybot_user_id', anonymousId);
            return anonymousId;
        }
        
        getCookie(name) {
            const value = `; ${document.cookie}`;
            const parts = value.split(`; ${name}=`);
            if (parts.length === 2) return parts.pop().split(';').shift();
        }
        
        setupEventListeners() {
            // Page visibility
            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    this.track('page_hidden', { duration: Date.now() - this.lastActivity });
                } else {
                    this.track('page_visible');
                    this.lastActivity = Date.now();
                }
            });
            
            // Window focus/blur
            window.addEventListener('focus', () => {
                this.track('window_focus');
                this.lastActivity = Date.now();
            });
            
            window.addEventListener('blur', () => {
                this.track('window_blur', { duration: Date.now() - this.lastActivity });
            });
            
            // Mouse tracking for heatmaps
            if (this.config.enableHeatmaps) {
                this.setupHeatmapTracking();
            }
            
            // Scroll tracking
            if (this.config.enableScrollTracking) {
                this.setupScrollTracking();
            }
            
            // Click tracking
            if (this.config.enableClickTracking) {
                this.setupClickTracking();
            }
            
            // Form interactions
            this.setupFormTracking();
            
            // Error tracking
            this.setupErrorTracking();
            
            // Unload tracking
            window.addEventListener('beforeunload', () => {
                this.endSession();
            });
            
            // Page hide (better than beforeunload for mobile)
            document.addEventListener('pagehide', () => {
                this.endSession();
            });
        }
        
        setupHeatmapTracking() {
            let mouseMoveTimeout;
            
            document.addEventListener('mousemove', (e) => {
                clearTimeout(mouseMoveTimeout);
                mouseMoveTimeout = setTimeout(() => {
                    if (this.heatmapData.length > 1000) {
                        this.heatmapData.shift(); // Remove oldest point
                    }
                    
                    this.heatmapData.push({
                        x: e.clientX,
                        y: e.clientY,
                        timestamp: Date.now(),
                        viewport: {
                            width: window.innerWidth,
                            height: window.innerHeight
                        }
                    });
                }, 100); // Throttle to every 100ms
            });
            
            // Track clicks for heatmap
            document.addEventListener('click', (e) => {
                this.heatmapData.push({
                    x: e.clientX,
                    y: e.clientY,
                    timestamp: Date.now(),
                    type: 'click',
                    viewport: {
                        width: window.innerWidth,
                        height: window.innerHeight
                    }
                });
            });
        }
        
        setupScrollTracking() {
            let scrollTimeout;
            let maxScroll = 0;
            
            window.addEventListener('scroll', () => {
                const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
                const windowHeight = window.innerHeight;
                const documentHeight = document.documentElement.scrollHeight;
                
                const scrollPercentage = Math.round((scrollTop + windowHeight) / documentHeight * 100);
                maxScroll = Math.max(maxScroll, scrollPercentage);
                
                clearTimeout(scrollTimeout);
                scrollTimeout = setTimeout(() => {
                    this.updateMetric('max_scroll_depth', maxScroll);
                    this.track('scroll_depth', {
                        percentage: scrollPercentage,
                        maxDepth: maxScroll,
                        scrollTop: scrollTop
                    });
                }, 250);
            });
        }
        
        setupClickTracking() {
            document.addEventListener('click', (e) => {
                const element = e.target;
                const tagName = element.tagName.toLowerCase();
                const className = element.className;
                const id = element.id;
                const text = element.textContent?.substring(0, 100);
                
                // Track specific elements of interest
                let eventType = 'click';
                let elementData = {
                    tagName,
                    className,
                    id,
                    text,
                    position: {
                        x: e.clientX,
                        y: e.clientY
                    }
                };
                
                // Enhanced tracking for specific elements
                if (element.closest('.ai-chatbot-widget')) {
                    eventType = 'chatbot_click';
                    elementData.chatbotElement = true;
                } else if (element.closest('.product-card, .product-inline')) {
                    eventType = 'product_click';
                    elementData.productId = element.closest('[data-product-id]')?.dataset.productId;
                } else if (element.closest('form')) {
                    eventType = 'form_element_click';
                    elementData.formId = element.closest('form').id;
                } else if (tagName === 'a') {
                    eventType = 'link_click';
                    elementData.href = element.href;
                    elementData.isExternal = element.href && !element.href.startsWith(window.location.origin);
                }
                
                this.track(eventType, elementData);
                this.performanceMetrics.totalInteractions++;
                
                // Track first interaction
                if (!this.performanceMetrics.firstInteractionTime) {
                    this.performanceMetrics.firstInteractionTime = Date.now() - this.startTime;
                }
            });
        }
        
        setupFormTracking() {
            // Track form field focus
            document.addEventListener('focusin', (e) => {
                if (e.target.matches('input, textarea, select')) {
                    this.track('form_field_focus', {
                        fieldType: e.target.type || e.target.tagName.toLowerCase(),
                        fieldName: e.target.name,
                        fieldId: e.target.id,
                        formId: e.target.closest('form')?.id
                    });
                }
            });
            
            // Track form submissions
            document.addEventListener('submit', (e) => {
                const form = e.target;
                this.track('form_submit', {
                    formId: form.id,
                    formAction: form.action,
                    formMethod: form.method,
                    fieldCount: form.elements.length
                });
            });
        }
        
        setupErrorTracking() {
            window.addEventListener('error', (e) => {
                this.trackError('javascript_error', {
                    message: e.message,
                    filename: e.filename,
                    lineno: e.lineno,
                    colno: e.colno,
                    stack: e.error?.stack
                });
                this.performanceMetrics.errorCount++;
            });
            
            window.addEventListener('unhandledrejection', (e) => {
                this.trackError('promise_rejection', {
                    reason: e.reason?.toString(),
                    stack: e.reason?.stack
                });
                this.performanceMetrics.errorCount++;
            });
        }
        
        trackPageLoad() {
            // Track page load performance
            if ('performance' in window) {
                const navigation = performance.getEntriesByType('navigation')[0];
                if (navigation) {
                    this.performanceMetrics.pageLoadTime = navigation.loadEventEnd - navigation.fetchStart;
                    
                    this.track('page_performance', {
                        loadTime: this.performanceMetrics.pageLoadTime,
                        domContentLoaded: navigation.domContentLoadedEventEnd - navigation.fetchStart,
                        firstPaint: this.getFirstPaintTime(),
                        firstContentfulPaint: this.getFirstContentfulPaintTime()
                    });
                }
            }
            
            // Track page view
            this.track('page_view', {
                url: window.location.href,
                title: document.title,
                referrer: document.referrer,
                userAgent: navigator.userAgent,
                viewport: {
                    width: window.innerWidth,
                    height: window.innerHeight
                },
                screen: {
                    width: screen.width,
                    height: screen.height,
                    colorDepth: screen.colorDepth
                }
            });
            
            this.updateConversionFunnel('page_view');
        }
        
        getFirstPaintTime() {
            const paintEntries = performance.getEntriesByType('paint');
            const firstPaint = paintEntries.find(entry => entry.name === 'first-paint');
            return firstPaint ? firstPaint.startTime : null;
        }
        
        getFirstContentfulPaintTime() {
            const paintEntries = performance.getEntriesByType('paint');
            const firstContentfulPaint = paintEntries.find(entry => entry.name === 'first-contentful-paint');
            return firstContentfulPaint ? firstContentfulPaint.startTime : null;
        }
        
        startSession() {
            this.track('session_start', {
                sessionId: this.sessionId,
                userId: this.userId,
                timestamp: this.startTime
            });
        }
        
        endSession() {
            if (!this.isTracking) return;
            
            const sessionDuration = Date.now() - this.startTime;
            
            this.track('session_end', {
                sessionId: this.sessionId,
                duration: sessionDuration,
                interactions: this.performanceMetrics.totalInteractions,
                errors: this.performanceMetrics.errorCount,
                maxScrollDepth: this.metrics.max_scroll_depth || 0,
                heatmapPoints: this.heatmapData.length
            });
            
            // Send final batch
            this.flush(true);
        }
        
        track(eventType, properties = {}) {
            if (!this.isTracking) return;
            
            const event = {
                type: eventType,
                properties: {
                    ...properties,
                    timestamp: Date.now(),
                    sessionId: this.sessionId,
                    userId: this.userId,
                    sessionTime: Date.now() - this.startTime,
                    url: window.location.href,
                    userAgent: navigator.userAgent
                }
            };
            
            // Add A/B test variants
            if (Object.keys(this.experiments).length > 0) {
                event.properties.experiments = this.experiments;
            }
            
            this.events.push(event);
            this.lastActivity = Date.now();
            
            // Auto-flush if batch size reached
            if (this.events.length >= this.config.batchSize) {
                this.flush();
            }
            
            console.log('Analytics: Event tracked', eventType, properties);
        }
        
        trackError(errorType, details) {
            this.track('error', {
                errorType,
                ...details
            });
        }
        
        trackConversion(conversionType, value = null, properties = {}) {
            if (!this.config.enableConversionTracking) return;
            
            this.track('conversion', {
                conversionType,
                value,
                ...properties
            });
            
            this.updateConversionFunnel(conversionType);
        }
        
        updateConversionFunnel(eventType) {
            if (this.conversionFunnel[eventType] && !this.conversionFunnel[eventType].completed) {
                this.conversionFunnel[eventType].completed = true;
                this.conversionFunnel[eventType].timestamp = Date.now();
                
                this.track('funnel_step', {
                    step: this.conversionFunnel[eventType].step,
                    eventType,
                    funnelState: { ...this.conversionFunnel }
                });
            }
        }
        
        updateMetric(key, value) {
            this.metrics[key] = value;
        }
        
        incrementMetric(key, amount = 1) {
            this.metrics[key] = (this.metrics[key] || 0) + amount;
        }
        
        initializeABTesting() {
            if (!this.config.enableABTesting) return;
            
            // Get A/B test configurations from server or local storage
            const abTests = this.getABTestConfigs();
            
            abTests.forEach(test => {
                const variant = this.assignVariant(test);
                this.experiments[test.name] = variant;
                
                this.track('ab_test_assigned', {
                    testName: test.name,
                    variant: variant,
                    testId: test.id
                });
            });
        }
        
        getABTestConfigs() {
            // This would typically come from your server
            // For demo purposes, returning empty array
            return [];
        }
        
        assignVariant(test) {
            // Simple hash-based assignment for consistent variants per user
            const hash = this.hashString(this.userId + test.name);
            const variants = test.variants || ['A', 'B'];
            return variants[hash % variants.length];
        }
        
        hashString(str) {
            let hash = 0;
            for (let i = 0; i < str.length; i++) {
                const char = str.charCodeAt(i);
                hash = ((hash << 5) - hash) + char;
                hash = hash & hash; // Convert to 32-bit integer
            }
            return Math.abs(hash);
        }
        
        startPeriodicFlush() {
            setInterval(() => {
                if (this.events.length > 0) {
                    this.flush();
                }
            }, this.config.flushInterval);
        }
        
        flush(force = false) {
            if (!this.isTracking || (!force && this.events.length === 0)) return;
            
            const eventsToSend = [...this.events];
            const metricsToSend = { ...this.metrics };
            const heatmapToSend = force ? [...this.heatmapData] : [];
            
            // Clear local storage
            this.events = [];
            if (force) {
                this.heatmapData = [];
            }
            
            // Send to server
            this.sendAnalyticsData({
                events: eventsToSend,
                metrics: metricsToSend,
                heatmap: heatmapToSend,
                performance: this.performanceMetrics,
                funnel: this.conversionFunnel
            }, force);
        }
        
        async sendAnalyticsData(data, isBeacon = false) {
            // Skip if no data to send
            if (!data || (!data.events || data.events.length === 0)) {
                return;
            }

            const endpoint = window.convertyBotFrontend?.analyticsUrl || window.ajaxurl;
            const nonce = window.convertyBotFrontend?.nonce || window.convertyBotAdmin?.nonce || '';
            
            // Skip if no nonce available (indicates WordPress context issues)
            if (!nonce) {
                console.warn('Analytics: No nonce available, skipping analytics data send');
                return;
            }

            const payload = {
                action: 'convertybot_analytics',
                data: JSON.stringify(data),
                nonce: nonce
            };
            
            try {
                if (isBeacon && 'sendBeacon' in navigator) {
                    // Use sendBeacon for reliable delivery on page unload
                    const formData = new FormData();
                    Object.keys(payload).forEach(key => {
                        if (payload[key] !== undefined) {
                            formData.append(key, payload[key]);
                        }
                    });
                    const sent = navigator.sendBeacon(endpoint, formData);
                    if (!sent) {
                        throw new Error('sendBeacon failed');
                    }
                } else {
                    // Regular fetch request with timeout
                    const controller = new AbortController();
                    const timeoutId = setTimeout(() => controller.abort(), 10000); // 10 second timeout
                    
                    const response = await fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: new URLSearchParams(payload),
                        signal: controller.signal
                    });
                    
                    clearTimeout(timeoutId);
                    
                    if (!response.ok) {
                        // Handle specific error codes
                        if (response.status === 404) {
                            throw new Error(`Analytics endpoint not found (404). Check if the plugin is properly activated.`);
                        } else if (response.status === 403) {
                            throw new Error(`Analytics request forbidden (403). Check nonce validity.`);
                        } else {
                            throw new Error(`Analytics request failed: ${response.status} ${response.statusText}`);
                        }
                    }
                    
                    const result = await response.json();
                    if (result && !result.success && result.data) {
                        console.warn('Analytics: Server returned error:', result.data);
                    }
                }
                
                console.log('Analytics: Data sent successfully', data.events?.length || 0, 'events');
            } catch (error) {
                // Different handling based on error type
                if (error.name === 'AbortError') {
                    console.warn('Analytics: Request timed out');
                } else if (error.message.includes('404')) {
                    console.warn('Analytics: Endpoint not available, data will be stored for retry');
                } else {
                    console.error('Analytics: Failed to send data', error.message);
                }
                
                // Store failed events in localStorage for retry (but limit storage)
                if (!isBeacon && data.events && data.events.length > 0) {
                    this.storeFailedEvents(data.events);
                }
            }
        }
        
        storeFailedEvents(events) {
            try {
                const stored = localStorage.getItem('convertybot_failed_events');
                const failedEvents = stored ? JSON.parse(stored) : [];
                failedEvents.push(...events);
                
                // Limit stored events to prevent localStorage overflow
                if (failedEvents.length > 500) {
                    failedEvents.splice(0, failedEvents.length - 500);
                }
                
                localStorage.setItem('convertybot_failed_events', JSON.stringify(failedEvents));
            } catch (error) {
                console.error('Analytics: Failed to store events', error);
            }
        }
        
        retryFailedEvents() {
            try {
                const stored = localStorage.getItem('convertybot_failed_events');
                if (!stored) return;
                
                const failedEvents = JSON.parse(stored);
                if (failedEvents.length === 0) return;
                
                console.log('Analytics: Retrying', failedEvents.length, 'failed events');
                
                this.sendAnalyticsData({ events: failedEvents, metrics: {}, heatmap: [], performance: {}, funnel: {} });
                localStorage.removeItem('convertybot_failed_events');
            } catch (error) {
                console.error('Analytics: Failed to retry events', error);
            }
        }
        
        // Public API methods
        identify(userId, traits = {}) {
            this.userId = userId;
            this.track('identify', {
                userId,
                traits
            });
        }
        
        page(name, properties = {}) {
            this.track('page_view', {
                name,
                ...properties
            });
        }
        
        // Utility methods for external use
        getSessionMetrics() {
            return {
                sessionId: this.sessionId,
                duration: Date.now() - this.startTime,
                events: this.events.length,
                interactions: this.performanceMetrics.totalInteractions,
                errors: this.performanceMetrics.errorCount,
                metrics: this.metrics
            };
        }
        
        getExperiments() {
            return { ...this.experiments };
        }
        
        isInExperiment(testName, variant = null) {
            const userVariant = this.experiments[testName];
            return variant ? userVariant === variant : !!userVariant;
        }
    }
    
    // Auto-initialize analytics when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeAnalytics);
    } else {
        initializeAnalytics();
    }
    
    function initializeAnalytics() {
        // Get configuration from global settings
        const config = window.convertyBotAnalyticsConfig || {};
        
        // Create global analytics instance
        window.convertyBotAnalytics = new AdvancedAnalytics(config);
        
        // Retry any failed events from previous sessions
        setTimeout(() => {
            window.convertyBotAnalytics.retryFailedEvents();
        }, 5000);
        
        // Expose convenience methods
        window.aiTrack = (event, properties) => {
            window.convertyBotAnalytics.track(event, properties);
        };
        
        window.aiIdentify = (userId, traits) => {
            window.convertyBotAnalytics.identify(userId, traits);
        };
        
        window.aiConversion = (type, value, properties) => {
            window.convertyBotAnalytics.trackConversion(type, value, properties);
        };
        
        console.log('Analytics: Advanced system initialized');
    }
    
})();