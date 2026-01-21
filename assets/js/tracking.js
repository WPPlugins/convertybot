/**
 * ConvertyBot Basic Tracking Script
 * This works alongside the enhanced engagement-tracking-sdk.js
 * Provides basic AJAX-based tracking for compatibility with class-user-tracking.php
 */

(function($) {
    'use strict';

    // Check if tracking config exists
    if (typeof convertyBotTracking === 'undefined') {
        console.log('[ConvertyBot Tracking] Config not available, skipping basic tracking');
        return;
    }

    var TrackingModule = {
        sessionId: null,
        startTime: Date.now(),
        maxScrollDepth: 0,
        lastScrollTime: 0,
        initialized: false,

        init: function() {
            if (this.initialized) return;
            this.initialized = true;

            console.log('[ConvertyBot Tracking] Initializing basic tracking...');

            // Get session ID from cookie or storage
            this.sessionId = this.getSessionId();

            if (!this.sessionId) {
                console.log('[ConvertyBot Tracking] No session ID found, waiting for chatbot to initialize');
                // Listen for chatbot session
                $(document).on('convertybot_session_started', function(e, data) {
                    TrackingModule.sessionId = data.sessionId;
                    TrackingModule.trackPageView();
                });
                return;
            }

            // Track initial page view
            this.trackPageView();

            // Setup event listeners
            this.setupScrollTracking();
            this.setupClickTracking();
            this.setupTimeTracking();

            console.log('[ConvertyBot Tracking] Basic tracking initialized', {
                sessionId: this.sessionId,
                pageType: convertyBotTracking.currentPage?.type
            });
        },

        getSessionId: function() {
            // Try cookie first
            var match = document.cookie.match(/convertybot_session_id=([^;]+)/);
            if (match) return match[1];

            // Try localStorage
            var stored = localStorage.getItem('convertybot_session');
            if (stored) {
                try {
                    var data = JSON.parse(stored);
                    return data.sessionId || null;
                } catch (e) {
                    return null;
                }
            }

            // Try sessionStorage
            return sessionStorage.getItem('convertybot_session_id');
        },

        trackPageView: function() {
            if (!this.sessionId) return;

            var pageData = {
                url: window.location.href,
                title: document.title,
                type: convertyBotTracking.currentPage?.type || 'page',
                product_id: convertyBotTracking.currentPage?.productId || null,
                category_id: convertyBotTracking.currentPage?.categoryId || null,
                referrer: document.referrer,
                user_agent: navigator.userAgent,
                screen_resolution: screen.width + 'x' + screen.height,
                viewport_size: window.innerWidth + 'x' + window.innerHeight
            };

            this.sendTrackingData('convertybot_track_page_view', {
                session_id: this.sessionId,
                page_data: pageData
            });
        },

        setupScrollTracking: function() {
            var self = this;

            if (!convertyBotTracking.settings?.trackScrollDepth) return;

            $(window).on('scroll', function() {
                var now = Date.now();
                // Throttle to once per second
                if (now - self.lastScrollTime < 1000) return;
                self.lastScrollTime = now;

                var scrollTop = $(window).scrollTop();
                var docHeight = $(document).height();
                var winHeight = $(window).height();
                var scrollPercent = Math.round((scrollTop / (docHeight - winHeight)) * 100);

                if (scrollPercent > self.maxScrollDepth) {
                    self.maxScrollDepth = scrollPercent;

                    // Track significant scroll milestones (25%, 50%, 75%, 100%)
                    if (scrollPercent >= 25 && scrollPercent < 50 && self.maxScrollDepth < 50) {
                        self.trackScroll(25);
                    } else if (scrollPercent >= 50 && scrollPercent < 75 && self.maxScrollDepth < 75) {
                        self.trackScroll(50);
                    } else if (scrollPercent >= 75 && scrollPercent < 100 && self.maxScrollDepth < 100) {
                        self.trackScroll(75);
                    } else if (scrollPercent >= 100) {
                        self.trackScroll(100);
                    }
                }
            });
        },

        trackScroll: function(percentage) {
            if (!this.sessionId) return;

            this.sendTrackingData('convertybot_track_scroll', {
                session_id: this.sessionId,
                product_id: convertyBotTracking.currentPage?.productId || 0,
                scroll_percentage: percentage
            });
        },

        setupClickTracking: function() {
            var self = this;

            if (!convertyBotTracking.settings?.trackClicks) return;

            $(document).on('click', '[data-product-id], .product a, .add_to_cart_button, .product-card', function(e) {
                var $el = $(this);
                var productId = $el.data('product-id') || $el.closest('[data-product-id]').data('product-id') || 0;

                self.trackClick({
                    product_id: productId,
                    element_type: e.target.tagName.toLowerCase(),
                    element_text: $el.text().substring(0, 100),
                    element_id: $el.attr('id') || '',
                    element_class: $el.attr('class') || '',
                    click_x: e.pageX,
                    click_y: e.pageY
                });
            });
        },

        trackClick: function(clickData) {
            if (!this.sessionId) return;

            this.sendTrackingData('convertybot_track_click', {
                session_id: this.sessionId,
                product_id: clickData.product_id,
                click_data: clickData
            });
        },

        setupTimeTracking: function() {
            var self = this;

            if (!convertyBotTracking.settings?.trackTimeOnPage) return;

            // Track time on page every 10 seconds
            var sendInterval = convertyBotTracking.settings?.sendInterval || 10000;

            setInterval(function() {
                self.trackTimeSpent();
            }, sendInterval);

            // Also track on page unload
            $(window).on('beforeunload', function() {
                self.trackTimeSpent();
            });
        },

        trackTimeSpent: function() {
            if (!this.sessionId) return;

            var timeSpent = Math.round((Date.now() - this.startTime) / 1000); // seconds

            this.sendTrackingData('convertybot_track_time', {
                session_id: this.sessionId,
                product_id: convertyBotTracking.currentPage?.productId || 0,
                time_spent: timeSpent
            });
        },

        sendTrackingData: function(action, data) {
            data.nonce = convertyBotTracking.nonce;
            data.action = action;

            $.ajax({
                url: convertyBotTracking.ajaxUrl,
                type: 'POST',
                data: data,
                success: function(response) {
                    if (response.success) {
                        console.log('[ConvertyBot Tracking] ' + action + ' tracked successfully');
                    }
                },
                error: function(xhr, status, error) {
                    console.warn('[ConvertyBot Tracking] Failed to track ' + action, error);
                }
            });
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        // Small delay to allow other scripts to initialize
        setTimeout(function() {
            TrackingModule.init();
        }, 500);
    });

})(jQuery);
