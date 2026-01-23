/**
 * ConvertyBot Engagement Tracking SDK
 * Comprehensive user engagement tracking with privacy compliance
 * 
 * Features:
 * - Real-time user activity monitoring
 * - Product interaction tracking
 * - Privacy-compliant data collection
 * - A/B testing integration
 * - Churn prediction signals
 * - Customer lifetime value indicators
 */

(function(window, document) {
    'use strict';

    // SDK Configuration
    const DEFAULT_CONFIG = {
        apiEndpoint: '/wp-json/convertybot/v1',
        trackingEnabled: true,
        respectDoNotTrack: true,
        enableCookieless: true,
        batchSize: 10,
        flushInterval: 30000, // 30 seconds
        sessionTimeout: 1800000, // 30 minutes
        enableHeatmap: true,
        enableScrollTracking: true,
        enableClickTracking: true,
        enableHoverTracking: true,
        enableFormTracking: true,
        enablePerformanceTracking: true,
        privacyCompliance: {
            respectConsent: true,
            enableGDPR: true,
            enableCCPA: true,
            anonymizeIP: true
        },
        debug: false
    };

    class EngagementTrackingSDK {
        constructor(config = {}) {
            this.config = { ...DEFAULT_CONFIG, ...config };
            this.sessionId = null;
            // ✅ FIX: Check window.convertyBotGuestId if config.userId is null (race condition fix)
            this.userId = this.config.userId || window.convertyBotGuestId || null;
            this.siteId = this.config.siteId || null;  // Initialize from config

            this.eventBuffer = [];
            this.isTrackingEnabled = false;
            this.consentStatus = null;
            this.deviceInfo = null;
            this.abTestAssignments = {};
            
            // Performance tracking
            this.performanceMetrics = {
                startTime: performance.now(),
                navigationStart: performance.timing.navigationStart
            };

            // Interaction tracking state
            this.lastActivity = Date.now();
            this.isIdle = false;
            this.idleTimer = null;
            this.mouseTracking = {
                lastPosition: { x: 0, y: 0 },
                movements: []
            };

            this.init();
        }

        async init() {
            try {
                // Check privacy compliance
                await this.checkPrivacyCompliance();

                if (!this.isTrackingEnabled) {
                    return;
                }

                // Initialize session
                await this.initializeSession();

                // Get A/B test assignments
                await this.getABTestAssignments();

                // Start tracking
                this.setupEventListeners();
                this.startPeriodicFlush();
                this.trackPageView();

            } catch (error) {
                console.error('[EngagementSDK] Failed to initialize', error);
            }
        }

        async checkPrivacyCompliance() {
            // Check Do Not Track
            if (this.config.respectDoNotTrack && navigator.doNotTrack === '1') {
                this.isTrackingEnabled = false;
                return;
            }

            // Enable tracking by default (backend Node.js doesn't have /privacy/consent-status endpoint)
            this.isTrackingEnabled = this.config.trackingEnabled !== false;

            // Skip consent check if pointing to backend Node.js API
            if (this.config.apiEndpoint && !this.config.apiEndpoint.includes('/wp-json')) {
                return;
            }

            // Check consent status (only for WordPress REST API)
            try {
                const response = await this.makeRequest('/privacy/consent-status', {
                    method: 'GET'
                });

                this.consentStatus = response.data;

                if (this.config.privacyCompliance.respectConsent) {
                    this.isTrackingEnabled = this.consentStatus && 
                        this.consentStatus.consentGiven && 
                        this.consentStatus.consentDetails.analytics;
                } else {
                    this.isTrackingEnabled = true;
                }

            } catch (error) {
                // If consent check fails, default based on configuration
                this.isTrackingEnabled = !this.config.privacyCompliance.respectConsent;
            }
        }

        async initializeSession() {
            try {
                // Get existing session or create new one
                const existingSession = this.getSessionFromStorage();

                if (existingSession) {
                    // Update session with current userId and siteId from config if they're missing
                    if (!existingSession.userId && this.userId) {
                        existingSession.userId = this.userId;
                    }
                    if (!existingSession.siteId && this.siteId) {
                        existingSession.siteId = this.siteId;
                    }

                    var sessionData = existingSession;
                } else {
                    var sessionData = await this.createNewSession();
                }

                // Use sessionData values, but preserve userId and siteId from config if available
                this.sessionId = sessionData.sessionId;
                this.userId = sessionData.userId || this.userId;
                this.siteId = sessionData.siteId || this.siteId;

                this.saveSessionToStorage(sessionData);

                // Start real-time tracking
                await this.startRealTimeTracking();

            } catch (error) {
                console.error('[EngagementSDK] Failed to initialize session', error);
                throw error;
            }
        }

        async createNewSession() {
            const deviceInfo = this.getDeviceInfo();

            const response = await this.makeRequest('/tracking/session', {
                method: 'POST',
                data: {
                    userId: this.userId,  // Send userId from cookie
                    siteId: this.config.siteId,
                    // ✅ FIX: Send user info for visitor journey display
                    userName: this.config.userName || null,
                    userEmail: this.config.userEmail || null,
                    userAgent: navigator.userAgent,
                    deviceInfo,
                    fingerprint: this.generateFingerprint(),
                    referrer: document.referrer,
                    url: window.location.href,
                    timestamp: new Date().toISOString()
                }
            });

            return response.data;
        }

        generateFingerprint() {
            // Simple fingerprinting based on browser characteristics
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            ctx.textBaseline = 'top';
            ctx.font = '14px Arial';
            ctx.fillText('fingerprint', 2, 2);
            const canvasData = canvas.toDataURL();

            const fingerprint = {
                userAgent: navigator.userAgent,
                language: navigator.language,
                platform: navigator.platform,
                screen: `${screen.width}x${screen.height}`,
                timezone: new Date().getTimezoneOffset(),
                canvasHash: this.simpleHash(canvasData)
            };

            return this.simpleHash(JSON.stringify(fingerprint));
        }

        simpleHash(str) {
            let hash = 0;
            for (let i = 0; i < str.length; i++) {
                const char = str.charCodeAt(i);
                hash = ((hash << 5) - hash) + char;
                hash = hash & hash;
            }
            return Math.abs(hash).toString(36);
        }

        getSessionFromStorage() {
            try {
                const sessionData = localStorage.getItem('convertybot_session');
                if (sessionData) {
                    const parsed = JSON.parse(sessionData);
                    // Check if session is still valid (not expired)
                    if (Date.now() - parsed.lastActivity < this.config.sessionTimeout) {
                        return parsed;
                    }
                }
            } catch (error) {
                // Silent fail for storage retrieval
            }
            return null;
        }

        saveSessionToStorage(sessionData) {
            try {
                const dataToStore = {
                    ...sessionData,
                    lastActivity: Date.now()
                };
                localStorage.setItem('convertybot_session', JSON.stringify(dataToStore));
            } catch (error) {
                // Silent fail for storage save
            }
        }

        async getABTestAssignments() {
            try {
                const response = await this.makeRequest('/ab-tests/assignments', {
                    method: 'POST',
                    data: {
                        sessionId: this.sessionId,
                        userId: this.userId,
                        siteId: this.siteId
                    }
                });

                this.abTestAssignments = response.data || {};

                // Store assignments for consistent experience
                localStorage.setItem('convertybot_ab_tests', JSON.stringify(this.abTestAssignments));

            } catch (error) {
                // Try to load from storage
                try {
                    const stored = localStorage.getItem('convertybot_ab_tests');
                    this.abTestAssignments = stored ? JSON.parse(stored) : {};
                } catch (e) {
                    this.abTestAssignments = {};
                }
            }
        }

        setupEventListeners() {
            if (!this.isTrackingEnabled) return;

            // Mouse tracking
            if (this.config.enableClickTracking || this.config.enableHeatmap) {
                document.addEventListener('click', (e) => this.handleClick(e), true);
            }

            if (this.config.enableHoverTracking || this.config.enableHeatmap) {
                document.addEventListener('mouseover', (e) => this.handleHover(e), true);
                document.addEventListener('mousemove', (e) => this.handleMouseMove(e), true);
            }

            // Scroll tracking
            if (this.config.enableScrollTracking) {
                window.addEventListener('scroll', this.throttle((e) => this.handleScroll(e), 250));
            }

            // Form tracking
            if (this.config.enableFormTracking) {
                document.addEventListener('submit', (e) => this.handleFormSubmit(e), true);
                document.addEventListener('change', (e) => this.handleFormChange(e), true);
            }

            // Focus/Visibility tracking
            document.addEventListener('visibilitychange', (e) => this.handleVisibilityChange(e));
            window.addEventListener('focus', (e) => this.handleFocus(e));
            window.addEventListener('blur', (e) => this.handleBlur(e));

            // Page lifecycle
            window.addEventListener('beforeunload', (e) => this.handleBeforeUnload(e));
            window.addEventListener('pagehide', (e) => this.handlePageHide(e));

            // Performance tracking
            if (this.config.enablePerformanceTracking) {
                window.addEventListener('load', (e) => this.handlePageLoad(e));
            }

            // Product-specific tracking
            this.setupProductTracking();
            this.setupCartTracking();
            this.setupCheckoutTracking();

            // Idle detection
            this.setupIdleDetection();
        }

        handleClick(event) {
            const element = event.target;
            const elementInfo = this.getElementInfo(element);
            
            this.trackEvent({
                type: 'click',
                element: elementInfo.tagName,
                elementSelector: elementInfo.selector,
                coordinates: {
                    x: event.clientX,
                    y: event.clientY
                },
                viewportSize: {
                    width: window.innerWidth,
                    height: window.innerHeight
                },
                metadata: {
                    ...elementInfo,
                    productId: this.extractProductId(element),
                    url: window.location.href,
                    timestamp: Date.now()
                }
            });

            // Track specific interactions
            if (elementInfo.isProductLink) {
                this.trackProductInteraction(elementInfo.productId, 'click');
            }

            if (elementInfo.isAddToCart) {
                this.trackProductInteraction(elementInfo.productId, 'add_to_cart');
            }

            this.updateActivity();
        }

        handleHover(event) {
            const element = event.target;
            const elementInfo = this.getElementInfo(element);
            
            if (elementInfo.isProductElement) {
                // Start hover timer
                const hoverStartTime = Date.now();
                
                const handleMouseLeave = () => {
                    const hoverDuration = Date.now() - hoverStartTime;
                    
                    if (hoverDuration > 500) { // Only track significant hovers
                        this.trackEvent({
                            type: 'hover',
                            element: elementInfo.tagName,
                            elementSelector: elementInfo.selector,
                            coordinates: {
                                x: event.clientX,
                                y: event.clientY
                            },
                            metadata: {
                                ...elementInfo,
                                hoverDuration,
                                productId: elementInfo.productId,
                                url: window.location.href
                            }
                        });

                        this.trackProductInteraction(elementInfo.productId, 'hover', hoverDuration);
                    }
                    
                    element.removeEventListener('mouseleave', handleMouseLeave);
                };

                element.addEventListener('mouseleave', handleMouseLeave, { once: true });
            }
        }

        handleMouseMove(event) {
            const now = Date.now();
            
            // Throttle mouse movements
            if (now - this.lastActivity < 100) return;

            this.mouseTracking.lastPosition = { x: event.clientX, y: event.clientY };
            this.mouseTracking.movements.push({
                x: event.clientX,
                y: event.clientY,
                timestamp: now
            });

            // Keep only recent movements (last 10 seconds)
            this.mouseTracking.movements = this.mouseTracking.movements.filter(
                movement => now - movement.timestamp < 10000
            );

            this.updateActivity();
        }

        handleScroll(event) {
            const scrollPercentage = this.calculateScrollPercentage();
            
            this.trackEvent({
                type: 'scroll',
                scrollPosition: {
                    x: window.scrollX,
                    y: window.scrollY,
                    percentage: scrollPercentage
                },
                viewportSize: {
                    width: window.innerWidth,
                    height: window.innerHeight
                },
                metadata: {
                    url: window.location.href,
                    documentHeight: document.documentElement.scrollHeight
                }
            });

            this.updateActivity();
        }

        handleFormSubmit(event) {
            const form = event.target;
            const formInfo = this.getFormInfo(form);
            
            this.trackEvent({
                type: 'form_submit',
                element: 'form',
                elementSelector: this.getElementSelector(form),
                metadata: {
                    ...formInfo,
                    url: window.location.href
                }
            });

            // Track conversion if it's a checkout form
            if (formInfo.isCheckout) {
                this.trackConversion({
                    type: 'form_submission',
                    formType: 'checkout',
                    value: formInfo.orderValue
                });
            }
        }

        handleVisibilityChange(event) {
            const isVisible = !document.hidden;
            
            this.trackEvent({
                type: 'visibility_change',
                metadata: {
                    isVisible,
                    visibilityState: document.visibilityState,
                    url: window.location.href
                }
            });

            if (!isVisible) {
                this.flush(); // Save data before tab becomes hidden
            }
        }

        handleFocus(event) {
            this.trackEvent({
                type: 'focus',
                metadata: {
                    url: window.location.href
                }
            });
            this.setActiveState(true);
        }

        handleBlur(event) {
            this.trackEvent({
                type: 'blur',
                metadata: {
                    url: window.location.href
                }
            });
            this.setActiveState(false);
        }

        handleBeforeUnload(event) {
            this.flush();
            this.endSession();
        }

        handlePageHide(event) {
            // Called when page is being hidden (mobile browsers, tab close)
            this.flush();
            this.endSession();
        }

        handleFormChange(event) {
            // Track form field changes
            if (event.target && (event.target.tagName === 'INPUT' || event.target.tagName === 'SELECT' || event.target.tagName === 'TEXTAREA')) {
                this.trackEvent({
                    type: 'form_change',
                    element: event.target.name || event.target.id || 'unnamed',
                    metadata: {
                        fieldType: event.target.type,
                        fieldName: event.target.name,
                        url: window.location.href
                    }
                });
            }
        }

        handlePageLoad(event) {
            if (this.config.enablePerformanceTracking) {
                const perfData = this.getPerformanceMetrics();
                
                this.trackEvent({
                    type: 'page_load',
                    metadata: {
                        ...perfData,
                        url: window.location.href
                    }
                });
            }
        }

        setupProductTracking() {
            // Track product views
            const productElements = document.querySelectorAll('[data-product-id]');
            
            productElements.forEach(element => {
                const productId = element.getAttribute('data-product-id');
                
                // Use Intersection Observer to track when products come into view
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            this.trackProductInteraction(productId, 'view');
                            observer.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.5 });

                observer.observe(element);
            });
        }

        setupCartTracking() {
            // Monitor cart changes
            if (window.wc) {
                // WooCommerce cart events
                document.addEventListener('added_to_cart', (event) => {
                    this.trackProductInteraction(event.detail.product_id, 'add_to_cart', event.detail.quantity);
                });

                document.addEventListener('removed_from_cart', (event) => {
                    this.trackProductInteraction(event.detail.product_id, 'remove_from_cart');
                });
            }
        }

        setupCheckoutTracking() {
            // Track checkout steps
            const checkoutSteps = document.querySelectorAll('.woocommerce-checkout-step');
            
            checkoutSteps.forEach((step, index) => {
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            this.trackCheckoutStep(index + 1, step.getAttribute('data-step-name'));
                            observer.unobserve(entry.target);
                        }
                    });
                });

                observer.observe(step);
            });
        }

        setupIdleDetection() {
            const idleTimeout = 300000; // 5 minutes
            
            this.idleTimer = setTimeout(() => {
                this.setIdleState(true);
            }, idleTimeout);
        }

        trackEvent(eventData) {
            if (!this.isTrackingEnabled) {
                return;
            }

            const event = {
                id: this.generateId(),
                sessionId: this.sessionId,
                siteId: this.siteId,
                userId: this.userId,
                timestamp: new Date().toISOString(),
                ...eventData
            };

            this.eventBuffer.push(event);

            // Flush if buffer is full
            if (this.eventBuffer.length >= this.config.batchSize) {
                this.flush();
            }
        }

        trackPageView() {
            this.trackEvent({
                type: 'page_view',
                metadata: {
                    url: window.location.href,
                    title: document.title,
                    referrer: document.referrer,
                    timestamp: Date.now()
                }
            });
        }

        trackProductInteraction(productId, interactionType, value = null) {
            if (!productId) return;

            this.makeRequest('/tracking/product-interaction', {
                method: 'POST',
                data: {
                    sessionId: this.sessionId,
                    siteId: this.siteId,
                    userId: this.userId,
                    productId,
                    interactionType,
                    value,
                    timestamp: new Date().toISOString(),
                    url: window.location.href,
                    userAgent: navigator.userAgent
                }
            }).catch(() => {
                // Silent fail for product interaction tracking
            });
        }

        trackConversion(conversionData) {
            this.makeRequest('/tracking/conversion', {
                method: 'POST',
                data: {
                    sessionId: this.sessionId,
                    siteId: this.siteId,
                    userId: this.userId,
                    timestamp: new Date().toISOString(),
                    ...conversionData
                }
            }).catch(() => {
                // Silent fail for conversion tracking
            });
        }

        trackCheckoutStep(step, stepName) {
            this.trackEvent({
                type: 'checkout_step',
                metadata: {
                    step,
                    stepName,
                    url: window.location.href
                }
            });
        }

        async startRealTimeTracking() {
            if (!this.isTrackingEnabled) return;

            try {
                await this.makeRequest('/tracking/realtime/start', {
                    method: 'POST',
                    data: {
                        sessionId: this.sessionId,
                        userId: this.userId,
                        timestamp: new Date().toISOString()
                    }
                });
            } catch (error) {
                // Silent fail for real-time tracking start
            }
        }

        async flush() {
            if (this.eventBuffer.length === 0) return;

            const events = this.eventBuffer.splice(0);

            try {
                await this.makeRequest('/tracking/events/batch', {
                    method: 'POST',
                    data: {
                        events,
                        sessionId: this.sessionId,
                        siteId: this.siteId,
                        userId: this.userId,  // ✅ FIX: Pass userId (guestId) for engagement query
                        timestamp: new Date().toISOString()
                    }
                });

            } catch (error) {
                // Re-add events to buffer for retry
                this.eventBuffer.unshift(...events);
            }
        }

        startPeriodicFlush() {
            setInterval(() => {
                this.flush();
            }, this.config.flushInterval);
        }

        updateActivity() {
            this.lastActivity = Date.now();
            
            if (this.isIdle) {
                this.setIdleState(false);
            }

            // Reset idle timer
            if (this.idleTimer) {
                clearTimeout(this.idleTimer);
            }
            
            this.idleTimer = setTimeout(() => {
                this.setIdleState(true);
            }, 300000); // 5 minutes
        }

        setIdleState(isIdle) {
            if (this.isIdle !== isIdle) {
                this.isIdle = isIdle;
                
                this.trackEvent({
                    type: isIdle ? 'idle' : 'active',
                    metadata: {
                        url: window.location.href,
                        idleDuration: isIdle ? Date.now() - this.lastActivity : 0
                    }
                });
            }
        }

        setActiveState(isActive) {
            this.trackEvent({
                type: isActive ? 'active' : 'inactive',
                metadata: {
                    url: window.location.href
                }
            });
        }

        endSession() {
            this.makeRequest('/tracking/session/end', {
                method: 'POST',
                data: {
                    sessionId: this.sessionId,
                    endTime: new Date().toISOString(),
                    finalUrl: window.location.href
                }
            });
        }

        // Utility methods
        getDeviceInfo() {
            const ua = navigator.userAgent;
            
            return {
                type: this.getDeviceType(),
                browser: this.getBrowserInfo(),
                os: this.getOSInfo(),
                screenResolution: `${screen.width}x${screen.height}`,
                viewportSize: `${window.innerWidth}x${window.innerHeight}`,
                colorDepth: screen.colorDepth,
                pixelRatio: window.devicePixelRatio || 1,
                timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
                language: navigator.language
            };
        }

        getDeviceType() {
            const ua = navigator.userAgent.toLowerCase();
            if (/tablet|ipad/.test(ua)) return 'tablet';
            if (/mobile|android|iphone/.test(ua)) return 'mobile';
            return 'desktop';
        }

        getBrowserInfo() {
            const ua = navigator.userAgent;
            if (ua.includes('Chrome')) return 'Chrome';
            if (ua.includes('Firefox')) return 'Firefox';
            if (ua.includes('Safari')) return 'Safari';
            if (ua.includes('Edge')) return 'Edge';
            if (ua.includes('Opera')) return 'Opera';
            return 'Unknown';
        }

        getOSInfo() {
            const ua = navigator.userAgent;
            if (ua.includes('Windows')) return 'Windows';
            if (ua.includes('Mac')) return 'macOS';
            if (ua.includes('Linux')) return 'Linux';
            if (ua.includes('Android')) return 'Android';
            if (ua.includes('iOS')) return 'iOS';
            return 'Unknown';
        }

        getElementInfo(element) {
            return {
                tagName: element.tagName.toLowerCase(),
                id: element.id,
                className: element.className,
                selector: this.getElementSelector(element),
                text: element.textContent ? element.textContent.substring(0, 100) : '',
                href: element.href,
                isProductLink: element.hasAttribute('data-product-id') || 
                              element.closest('[data-product-id]') !== null,
                isProductElement: element.hasAttribute('data-product-id') || 
                                 element.closest('.product') !== null,
                isAddToCart: element.classList.contains('add_to_cart_button') || 
                            element.closest('.add_to_cart_button') !== null,
                productId: this.extractProductId(element)
            };
        }

        getElementSelector(element) {
            if (element.id) return `#${element.id}`;

            let selector = element.tagName.toLowerCase();

            // Handle className - can be string (HTML) or SVGAnimatedString (SVG)
            if (element.className) {
                const className = typeof element.className === 'string'
                    ? element.className
                    : element.className.baseVal || '';

                if (className && className.trim()) {
                    selector += `.${className.trim().split(/\s+/).join('.')}`;
                }
            }

            return selector;
        }

        extractProductId(element) {
            // Try to find product ID from element or parent elements
            let current = element;
            while (current && current !== document) {
                if (current.hasAttribute && current.hasAttribute('data-product-id')) {
                    return current.getAttribute('data-product-id');
                }
                current = current.parentElement;
            }
            return null;
        }

        getFormInfo(form) {
            const formData = new FormData(form);
            const fields = {};
            
            for (let [key, value] of formData.entries()) {
                fields[key] = typeof value === 'string' ? value.substring(0, 100) : '[FILE]';
            }

            return {
                action: form.action,
                method: form.method,
                fieldCount: Object.keys(fields).length,
                hasEmailField: 'email' in fields,
                hasPhoneField: 'phone' in fields || 'tel' in fields,
                isCheckout: form.classList.contains('checkout') || 
                           form.querySelector('input[name="payment_method"]') !== null,
                isContactForm: form.classList.contains('contact-form') || 
                              form.querySelector('textarea[name*="message"]') !== null,
                orderValue: this.extractOrderValue(form)
            };
        }

        extractOrderValue(form) {
            // Try to extract order value from checkout forms
            const totalElement = form.querySelector('.order-total .amount') || 
                                document.querySelector('.order-total .amount');
            
            if (totalElement) {
                const text = totalElement.textContent;
                const match = text.match(/[\d,]+\.?\d*/);
                return match ? parseFloat(match[0].replace(',', '')) : 0;
            }
            
            return 0;
        }

        calculateScrollPercentage() {
            const scrollTop = window.scrollY;
            const documentHeight = document.documentElement.scrollHeight;
            const windowHeight = window.innerHeight;
            const scrollable = documentHeight - windowHeight;
            
            return scrollable > 0 ? Math.round((scrollTop / scrollable) * 100) : 100;
        }

        getPerformanceMetrics() {
            if (!performance.timing) return {};

            const timing = performance.timing;
            const navigation = performance.navigation;

            return {
                navigationStart: timing.navigationStart,
                loadTime: timing.loadEventEnd - timing.navigationStart,
                domReady: timing.domContentLoadedEventEnd - timing.navigationStart,
                firstPaint: performance.getEntriesByType('paint')
                           .find(entry => entry.name === 'first-paint')?.startTime || 0,
                firstContentfulPaint: performance.getEntriesByType('paint')
                                     .find(entry => entry.name === 'first-contentful-paint')?.startTime || 0,
                navigationtype: navigation.type,
                redirectCount: navigation.redirectCount
            };
        }

        async makeRequest(endpoint, options = {}) {
            const url = this.config.apiEndpoint + endpoint;
            const defaultOptions = {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json',
                },
            };

            // Add API key if configured
            if (this.config.apiKey) {
                defaultOptions.headers['X-API-Key'] = this.config.apiKey;
            }

            // Add Site ID if configured
            if (this.config.siteId) {
                defaultOptions.headers['X-Site-ID'] = this.config.siteId;
            }

            if (options.data) {
                defaultOptions.body = JSON.stringify(options.data);
            }

            const response = await fetch(url, { ...defaultOptions, ...options });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            return response.json();
        }

        throttle(func, delay) {
            let timeoutId;
            let lastExecTime = 0;
            
            return function (...args) {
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

        generateId() {
            return 'xxxx-xxxx-xxxx'.replace(/[x]/g, () =>
                (Math.random() * 16 | 0).toString(16)
            );
        }

        // Public API methods
        updateConsent(consentData) {
            this.consentStatus = consentData;
            this.isTrackingEnabled = consentData.consentGiven && 
                                    consentData.consentDetails.analytics;
            
            if (!this.isTrackingEnabled) {
                this.eventBuffer = [];
            }
        }

        getABTestVariant(testId) {
            return this.abTestAssignments[testId] || null;
        }

        setUserId(userId) {
            this.userId = userId;
            const sessionData = this.getSessionFromStorage();
            if (sessionData) {
                sessionData.userId = userId;
                this.saveSessionToStorage(sessionData);
            }
        }

        trackCustomEvent(eventName, eventData = {}) {
            this.trackEvent({
                type: 'custom',
                customEventName: eventName,
                metadata: {
                    ...eventData,
                    url: window.location.href
                }
            });
        }

        getSessionId() {
            return this.sessionId;
        }

        getSessionData() {
            return {
                sessionId: this.sessionId,
                userId: this.userId,
                siteId: this.siteId,
                abTestAssignments: this.abTestAssignments,
                deviceInfo: this.deviceInfo,
                isTrackingEnabled: this.isTrackingEnabled
            };
        }
    }

    // Export SDK
    window.EngagementTrackingSDK = EngagementTrackingSDK;

    // Auto-initialize if configuration is provided
    if (window.convertyBotTrackingConfig) {
        window.convertyBotTracker = new EngagementTrackingSDK(window.convertyBotTrackingConfig);
    }

})(window, document);