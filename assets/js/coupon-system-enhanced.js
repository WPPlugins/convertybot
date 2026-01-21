/**
 * Enhanced Coupon Management System
 * Features: Dynamic coupon generation, Countdown timers, Attractive animations,
 * Progressive disclosure, Gamification elements, Personalized offers
 */

(function($) {
    'use strict';
    
    class EnhancedCouponSystem {
        constructor(config = {}) {
            this.config = {
                enableAnimations: config.enableAnimations ?? true,
                enableCountdowns: config.enableCountdowns ?? true,
                enablePersistence: config.enablePersistence ?? true,
                enableGamification: config.enableGamification ?? false,
                enablePersonalization: config.enablePersonalization ?? true,
                defaultExpiryHours: config.defaultExpiryHours || 24,
                maxActiveCoupons: config.maxActiveCoupons || 5,
                autoApplyBest: config.autoApplyBest ?? true,
                ...config
            };
            
            this.activeCoupons = new Map();
            this.expiredCoupons = new Map();
            this.countdownTimers = new Map();
            this.animationQueue = [];
            this.userStats = {
                couponsGenerated: 0,
                couponsUsed: 0,
                totalSavings: 0,
                streakDays: 0
            };
            
            // Coupon types and templates
            this.couponTypes = {
                percentage: { icon: '🎯', color: '#ef4444', animation: 'bounce' },
                fixed: { icon: '💰', color: '#10b981', animation: 'pulse' },
                shipping: { icon: '🚚', color: '#3b82f6', animation: 'slide' },
                bogo: { icon: '🎁', color: '#8b5cf6', animation: 'flip' },
                seasonal: { icon: '🎉', color: '#f59e0b', animation: 'confetti' }
            };
            
            this.gamificationLevels = {
                bronze: { threshold: 1, icon: '🥉', reward: 5 },
                silver: { threshold: 5, icon: '🥈', reward: 10 },
                gold: { threshold: 10, icon: '🥇', reward: 15 },
                platinum: { threshold: 20, icon: '💎', reward: 25 }
            };
            
            this.init();
        }
        
        init() {
            this.loadUserStats();
            this.loadActiveCoupons();
            this.setupEventListeners();
            this.initializeGamification();
            
            // Clean up expired coupons on startup
            this.cleanupExpiredCoupons();
            
            console.log('Enhanced Coupon System initialized');
        }
        
        loadUserStats() {
            if (!this.config.enablePersistence) return;
            
            try {
                const stored = localStorage.getItem('convertybot_coupon_stats');
                if (stored) {
                    this.userStats = { ...this.userStats, ...JSON.parse(stored) };
                }
            } catch (error) {
                console.error('Failed to load coupon stats:', error);
            }
        }
        
        saveUserStats() {
            if (!this.config.enablePersistence) return;
            
            try {
                localStorage.setItem('convertybot_coupon_stats', JSON.stringify(this.userStats));
            } catch (error) {
                console.error('Failed to save coupon stats:', error);
            }
        }
        
        loadActiveCoupons() {
            if (!this.config.enablePersistence) return;
            
            try {
                const stored = localStorage.getItem('convertybot_active_coupons');
                if (stored) {
                    const coupons = JSON.parse(stored);
                    coupons.forEach(coupon => {
                        if (new Date(coupon.expiresAt) > new Date()) {
                            this.activeCoupons.set(coupon.code, coupon);
                            this.startCountdown(coupon);
                        }
                    });
                }
            } catch (error) {
                console.error('Failed to load active coupons:', error);
            }
        }
        
        saveActiveCoupons() {
            if (!this.config.enablePersistence) return;
            
            try {
                const coupons = Array.from(this.activeCoupons.values());
                localStorage.setItem('convertybot_active_coupons', JSON.stringify(coupons));
            } catch (error) {
                console.error('Failed to save active coupons:', error);
            }
        }
        
        setupEventListeners() {
            // Copy coupon codes
            $(document).on('click', '.copy-coupon-btn', (e) => {
                e.stopPropagation();
                const code = $(e.target).data('code');
                this.copyCouponCode(code);
            });
            
            // Apply coupons
            $(document).on('click', '.apply-coupon-btn', (e) => {
                e.stopPropagation();
                const code = $(e.target).data('code');
                this.applyCoupon(code);
            });
            
            // Show coupon details
            $(document).on('click', '.coupon-card', (e) => {
                if (!$(e.target).closest('button').length) {
                    const code = $(e.currentTarget).data('coupon-code');
                    this.showCouponDetails(code);
                }
            });
            
            // Close coupon overlays
            $(document).on('click', '.close-coupon-overlay', () => {
                this.hideCouponOverlay();
            });
            
            // Gamification interactions
            if (this.config.enableGamification) {
                $(document).on('click', '.coupon-wheel-spin', () => {
                    this.spinCouponWheel();
                });
                
                $(document).on('click', '.claim-daily-reward', () => {
                    this.claimDailyReward();
                });
            }
        }
        
        initializeGamification() {
            if (!this.config.enableGamification) return;
            
            this.checkDailyReward();
            this.updateGamificationUI();
        }
        
        generateCoupon(config = {}) {
            const coupon = {
                code: config.code || this.generateCouponCode(),
                type: config.type || 'percentage',
                value: config.value || 10,
                title: config.title || this.generateCouponTitle(config),
                description: config.description || this.generateCouponDescription(config),
                minOrder: config.minOrder || 0,
                maxDiscount: config.maxDiscount || null,
                expiresAt: config.expiresAt || this.getDefaultExpiry(),
                isPersonalized: config.isPersonalized || false,
                applicableProducts: config.applicableProducts || [],
                usageLimit: config.usageLimit || 1,
                usageCount: 0,
                metadata: config.metadata || {},
                createdAt: new Date(),
                id: 'coupon_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9)
            };
            
            // Add to active coupons
            this.activeCoupons.set(coupon.code, coupon);
            this.saveActiveCoupons();
            
            // Update user stats
            this.userStats.couponsGenerated++;
            this.saveUserStats();
            
            // Check for gamification rewards
            if (this.config.enableGamification) {
                this.checkGamificationMilestone();
            }
            
            return coupon;
        }
        
        generateCouponCode() {
            const prefixes = ['SAVE', 'GET', 'DEAL', 'OFFER', 'SALE'];
            const prefix = prefixes[Math.floor(Math.random() * prefixes.length)];
            const suffix = Math.random().toString(36).substr(2, 6).toUpperCase();
            return `${prefix}${suffix}`;
        }
        
        generateCouponTitle(config) {
            const titles = {
                percentage: `${config.value}% Off Your Order`,
                fixed: `$${config.value} Off`,
                shipping: 'Free Shipping',
                bogo: 'Buy One Get One Free',
                seasonal: 'Special Seasonal Offer'
            };
            return titles[config.type] || 'Special Discount';
        }
        
        generateCouponDescription(config) {
            const descriptions = {
                percentage: `Save ${config.value}% on your entire order`,
                fixed: `Get $${config.value} off when you spend $${config.minOrder || 50} or more`,
                shipping: 'Free shipping on all orders, no minimum required',
                bogo: 'Buy one item and get another one absolutely free',
                seasonal: 'Limited time seasonal discount - don\'t miss out!'
            };
            return descriptions[config.type] || 'Special discount offer just for you';
        }
        
        getDefaultExpiry() {
            return new Date(Date.now() + this.config.defaultExpiryHours * 60 * 60 * 1000);
        }
        
        showCoupon(coupon, messageId = null, options = {}) {
            const enhancedCoupon = coupon.code ? coupon : this.generateCoupon(coupon);
            
            // Prevent too many active coupons
            if (this.activeCoupons.size >= this.config.maxActiveCoupons) {
                this.removeOldestCoupon();
            }
            
            // Create coupon display
            const displayMode = options.displayMode || 'inline';
            
            switch (displayMode) {
                case 'overlay':
                    this.showCouponOverlay(enhancedCoupon);
                    break;
                case 'toast':
                    this.showCouponToast(enhancedCoupon);
                    break;
                case 'inline':
                default:
                    this.showCouponInline(enhancedCoupon, messageId);
                    break;
            }
            
            // Start countdown if enabled
            if (this.config.enableCountdowns) {
                this.startCountdown(enhancedCoupon);
            }
            
            // Play generation animation
            if (this.config.enableAnimations) {
                this.playGenerationAnimation(enhancedCoupon);
            }
            
            // Track analytics
            if (window.aiTrack) {
                window.aiTrack('coupon_generated', {
                    code: enhancedCoupon.code,
                    type: enhancedCoupon.type,
                    value: enhancedCoupon.value,
                    displayMode: displayMode
                });
            }
        }
        
        showCouponInline(coupon, messageId) {
            const couponHtml = this.renderCouponCard(coupon);
            
            if (messageId) {
                const $message = $(`.message[data-message-id="${messageId}"] .message-text`);
                $message.append(couponHtml);
            } else {
                this.addCouponToChat(couponHtml);
            }
        }
        
        showCouponOverlay(coupon) {
            const overlayHtml = this.renderCouponOverlay(coupon);
            $('body').append(overlayHtml);
            
            setTimeout(() => {
                $('#coupon-overlay').addClass('active');
            }, 100);
            
            // Auto-hide after 10 seconds unless user interacts
            setTimeout(() => {
                if ($('#coupon-overlay').hasClass('active') && !$('#coupon-overlay').data('user-interacted')) {
                    this.hideCouponOverlay();
                }
            }, 10000);
        }
        
        showCouponToast(coupon) {
            const toastHtml = this.renderCouponToast(coupon);
            $('body').append(toastHtml);
            
            const $toast = $('.coupon-toast').last();
            
            setTimeout(() => {
                $toast.addClass('show');
            }, 100);
            
            setTimeout(() => {
                $toast.removeClass('show');
                setTimeout(() => {
                    $toast.remove();
                }, 300);
            }, 5000);
        }
        
        addCouponToChat(couponHtml) {
            const messageHtml = `
                <div class="message bot-message coupon-message">
                    <div class="message-avatar">
                        <span class="coupon-avatar">🎫</span>
                    </div>
                    <div class="message-content">
                        ${couponHtml}
                        <div class="message-time">${new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</div>
                    </div>
                </div>
            `;
            
            $('#chatbot-messages').append(messageHtml);
            
            if (window.convertyBotChatbot) {
                window.convertyBotChatbot.scrollToBottom();
            }
        }
        
        renderCouponCard(coupon) {
            const typeConfig = this.couponTypes[coupon.type] || this.couponTypes.percentage;
            const timeLeft = this.getTimeLeft(new Date(coupon.expiresAt));
            const urgencyClass = this.getUrgencyClass(timeLeft);
            
            return `
                <div class="coupon-card enhanced ${coupon.type}-coupon ${urgencyClass}" 
                     data-coupon-code="${coupon.code}" 
                     data-coupon-type="${coupon.type}"
                     style="border-left: 4px solid ${typeConfig.color}">
                    
                    <div class="coupon-background">
                        <div class="coupon-pattern"></div>
                    </div>
                    
                    <div class="coupon-header">
                        <div class="coupon-icon" style="color: ${typeConfig.color}">
                            ${typeConfig.icon}
                        </div>
                        <div class="coupon-info">
                            <h4 class="coupon-title">${coupon.title}</h4>
                            <p class="coupon-description">${coupon.description}</p>
                        </div>
                        ${coupon.isPersonalized ? '<div class="personalized-badge">✨ Just for you</div>' : ''}
                    </div>
                    
                    <div class="coupon-body">
                        <div class="coupon-value">
                            <span class="value-text">${this.formatCouponValue(coupon)}</span>
                            <span class="value-label">${this.getCouponValueLabel(coupon)}</span>
                        </div>
                        
                        <div class="coupon-code-section">
                            <div class="coupon-code-container">
                                <code class="coupon-code">${coupon.code}</code>
                                <button class="copy-coupon-btn" data-code="${coupon.code}" title="Copy code">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                                        <rect x="9" y="9" width="13" height="13" rx="2" ry="2" stroke="currentColor" stroke-width="2"/>
                                        <path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1" stroke="currentColor" stroke-width="2"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                        
                        ${timeLeft.isValid ? `
                            <div class="coupon-countdown ${urgencyClass}">
                                <span class="countdown-label">Expires in:</span>
                                <div class="countdown-timer" data-expires="${coupon.expiresAt}">
                                    ${this.formatTimeLeft(timeLeft)}
                                </div>
                                <div class="countdown-progress">
                                    <div class="progress-bar" style="background: ${typeConfig.color}"></div>
                                </div>
                            </div>
                        ` : ''}
                        
                        ${coupon.minOrder ? `
                            <div class="coupon-conditions">
                                <small>Minimum order: $${coupon.minOrder}</small>
                            </div>
                        ` : ''}
                    </div>
                    
                    <div class="coupon-actions">
                        <button class="apply-coupon-btn primary" data-code="${coupon.code}">
                            Apply Coupon
                        </button>
                        <button class="coupon-details-btn secondary" data-code="${coupon.code}">
                            Details
                        </button>
                    </div>
                    
                    <div class="coupon-savings" style="display: none;">
                        <div class="savings-text">You'll save: <strong class="savings-amount">$0</strong></div>
                    </div>
                </div>
            `;
        }
        
        renderCouponOverlay(coupon) {
            const typeConfig = this.couponTypes[coupon.type] || this.couponTypes.percentage;
            
            return `
                <div class="coupon-overlay" id="coupon-overlay">
                    <div class="overlay-backdrop"></div>
                    <div class="coupon-modal">
                        <button class="close-coupon-overlay">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                                <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2"/>
                            </svg>
                        </button>
                        
                        <div class="modal-content">
                            <div class="celebration-animation">
                                <div class="confetti"></div>
                                <div class="sparkles"></div>
                            </div>
                            
                            <div class="coupon-hero">
                                <div class="hero-icon" style="color: ${typeConfig.color}">
                                    ${typeConfig.icon}
                                </div>
                                <h2 class="hero-title">Congratulations!</h2>
                                <p class="hero-subtitle">You've earned a special discount</p>
                            </div>
                            
                            ${this.renderCouponCard(coupon)}
                            
                            <div class="modal-actions">
                                <button class="apply-coupon-btn large primary" data-code="${coupon.code}">
                                    Apply & Save Now
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }
        
        renderCouponToast(coupon) {
            const typeConfig = this.couponTypes[coupon.type] || this.couponTypes.percentage;
            
            return `
                <div class="coupon-toast ${coupon.type}-toast" style="border-color: ${typeConfig.color}">
                    <div class="toast-icon" style="color: ${typeConfig.color}">
                        ${typeConfig.icon}
                    </div>
                    <div class="toast-content">
                        <div class="toast-title">${coupon.title}</div>
                        <div class="toast-code">Code: <strong>${coupon.code}</strong></div>
                    </div>
                    <div class="toast-actions">
                        <button class="copy-coupon-btn" data-code="${coupon.code}">Copy</button>
                        <button class="apply-coupon-btn" data-code="${coupon.code}">Apply</button>
                    </div>
                </div>
            `;
        }
        
        formatCouponValue(coupon) {
            switch (coupon.type) {
                case 'percentage':
                    return `${coupon.value}%`;
                case 'fixed':
                    return `$${coupon.value}`;
                case 'shipping':
                    return 'FREE';
                case 'bogo':
                    return '1+1';
                default:
                    return coupon.value;
            }
        }
        
        getCouponValueLabel(coupon) {
            switch (coupon.type) {
                case 'percentage':
                    return 'OFF';
                case 'fixed':
                    return 'OFF';
                case 'shipping':
                    return 'SHIPPING';
                case 'bogo':
                    return 'FREE';
                default:
                    return 'OFF';
            }
        }
        
        startCountdown(coupon) {
            if (!this.config.enableCountdowns) return;
            
            const updateCountdown = () => {
                const timeLeft = this.getTimeLeft(new Date(coupon.expiresAt));
                const $elements = $(`.countdown-timer[data-expires="${coupon.expiresAt}"]`);
                
                if (timeLeft.isValid && timeLeft.totalMs > 0) {
                    $elements.text(this.formatTimeLeft(timeLeft));
                    
                    // Update progress bar
                    const progressPercentage = this.calculateCountdownProgress(coupon);
                    $elements.siblings('.countdown-progress').find('.progress-bar').css('width', `${progressPercentage}%`);
                    
                    // Update urgency class
                    const urgencyClass = this.getUrgencyClass(timeLeft);
                    $elements.closest('.coupon-card').removeClass('high-urgency medium-urgency low-urgency').addClass(urgencyClass);
                    
                } else {
                    // Coupon expired
                    this.expireCoupon(coupon.code);
                }
            };
            
            // Update immediately
            updateCountdown();
            
            // Set interval for updates
            const timerId = setInterval(updateCountdown, 1000);
            this.countdownTimers.set(coupon.code, timerId);
        }
        
        getTimeLeft(expiryDate) {
            const now = new Date();
            const totalMs = expiryDate.getTime() - now.getTime();
            
            if (totalMs <= 0) {
                return { isValid: false, totalMs: 0 };
            }
            
            const days = Math.floor(totalMs / (1000 * 60 * 60 * 24));
            const hours = Math.floor((totalMs % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((totalMs % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((totalMs % (1000 * 60)) / 1000);
            
            return {
                isValid: true,
                totalMs,
                days,
                hours,
                minutes,
                seconds
            };
        }
        
        formatTimeLeft(timeLeft) {
            if (!timeLeft.isValid) return 'Expired';
            
            if (timeLeft.days > 0) {
                return `${timeLeft.days}d ${timeLeft.hours}h`;
            } else if (timeLeft.hours > 0) {
                return `${timeLeft.hours}h ${timeLeft.minutes}m`;
            } else if (timeLeft.minutes > 0) {
                return `${timeLeft.minutes}m ${timeLeft.seconds}s`;
            } else {
                return `${timeLeft.seconds}s`;
            }
        }
        
        getUrgencyClass(timeLeft) {
            if (!timeLeft.isValid) return 'expired';
            
            const totalHours = timeLeft.totalMs / (1000 * 60 * 60);
            
            if (totalHours < 1) {
                return 'high-urgency';
            } else if (totalHours < 6) {
                return 'medium-urgency';
            } else {
                return 'low-urgency';
            }
        }
        
        calculateCountdownProgress(coupon) {
            const createdAt = new Date(coupon.createdAt);
            const expiresAt = new Date(coupon.expiresAt);
            const now = new Date();
            
            const totalDuration = expiresAt.getTime() - createdAt.getTime();
            const elapsed = now.getTime() - createdAt.getTime();
            
            return Math.max(0, 100 - (elapsed / totalDuration * 100));
        }
        
        expireCoupon(code) {
            const coupon = this.activeCoupons.get(code);
            if (!coupon) return;
            
            // Move to expired coupons
            this.expiredCoupons.set(code, { ...coupon, expiredAt: new Date() });
            this.activeCoupons.delete(code);
            
            // Clear countdown timer
            const timerId = this.countdownTimers.get(code);
            if (timerId) {
                clearInterval(timerId);
                this.countdownTimers.delete(code);
            }
            
            // Update UI
            $(`.coupon-card[data-coupon-code="${code}"]`).addClass('expired');
            $(`.coupon-card[data-coupon-code="${code}"] .apply-coupon-btn`).prop('disabled', true).text('Expired');
            
            // Save changes
            this.saveActiveCoupons();
            
            // Analytics
            if (window.aiTrack) {
                window.aiTrack('coupon_expired', {
                    code: code,
                    type: coupon.type,
                    value: coupon.value
                });
            }
        }
        
        copyCouponCode(code) {
            const coupon = this.activeCoupons.get(code);
            if (!coupon) return;
            
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(code).then(() => {
                    this.showCopySuccess(code);
                }).catch(() => {
                    this.fallbackCopy(code);
                });
            } else {
                this.fallbackCopy(code);
            }
            
            // Update UI feedback
            const $button = $(`.copy-coupon-btn[data-code="${code}"]`);
            const originalText = $button.html();
            
            $button.html('✓ Copied!').addClass('success');
            setTimeout(() => {
                $button.html(originalText).removeClass('success');
            }, 2000);
            
            // Track analytics
            if (window.aiTrack) {
                window.aiTrack('coupon_copied', {
                    code: code,
                    type: coupon.type,
                    value: coupon.value
                });
            }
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
                this.showCopySuccess(text);
            } catch (err) {
                this.showCopyError();
            }
            
            document.body.removeChild(textArea);
        }
        
        showCopySuccess(code) {
            if (window.convertyBotChatbot?.showToast) {
                window.convertyBotChatbot.showToast(`Coupon code ${code} copied to clipboard!`, 'success');
            }
        }
        
        showCopyError() {
            if (window.convertyBotChatbot?.showToast) {
                window.convertyBotChatbot.showToast('Failed to copy coupon code', 'error');
            }
        }
        
        applyCoupon(code) {
            const coupon = this.activeCoupons.get(code);
            if (!coupon) return;
            
            // Check if coupon is still valid
            if (new Date(coupon.expiresAt) <= new Date()) {
                this.expireCoupon(code);
                return;
            }
            
            // Check usage limit
            if (coupon.usageCount >= coupon.usageLimit) {
                if (window.convertyBotChatbot?.showToast) {
                    window.convertyBotChatbot.showToast('This coupon has reached its usage limit', 'warning');
                }
                return;
            }
            
            // Show application in progress
            const $button = $(`.apply-coupon-btn[data-code="${code}"]`);
            const originalText = $button.text();
            
            $button.text('Applying...').prop('disabled', true);
            
            // Simulate coupon application
            setTimeout(() => {
                this.processCouponApplication(coupon);
                
                $button.text('Applied!').addClass('success');
                setTimeout(() => {
                    $button.text(originalText).removeClass('success').prop('disabled', false);
                }, 3000);
            }, 1000);
            
            // Update usage count
            coupon.usageCount++;
            this.saveActiveCoupons();
            
            // Update user stats
            this.userStats.couponsUsed++;
            this.userStats.totalSavings += this.calculateSavings(coupon);
            this.saveUserStats();
            
            // Track analytics
            if (window.aiTrack) {
                window.aiTrack('coupon_applied', {
                    code: code,
                    type: coupon.type,
                    value: coupon.value,
                    savings: this.calculateSavings(coupon)
                });
            }
        }
        
        processCouponApplication(coupon) {
            // This would integrate with your cart/checkout system
            console.log('Applying coupon:', coupon);
            
            // Show success message
            if (window.convertyBotChatbot?.showToast) {
                const savings = this.calculateSavings(coupon);
                window.convertyBotChatbot.showToast(`Coupon applied! You saved $${savings}`, 'success');
            }
            
            // Update coupon card to show savings
            const $card = $(`.coupon-card[data-coupon-code="${coupon.code}"]`);
            const $savings = $card.find('.coupon-savings');
            const $savingsAmount = $savings.find('.savings-amount');
            
            $savingsAmount.text(`$${this.calculateSavings(coupon)}`);
            $savings.slideDown();
        }
        
        calculateSavings(coupon) {
            // This would calculate based on current cart
            // For demo purposes, returning estimated savings
            switch (coupon.type) {
                case 'percentage':
                    return (100 * coupon.value / 100).toFixed(2); // Assuming $100 cart
                case 'fixed':
                    return coupon.value.toFixed(2);
                case 'shipping':
                    return '9.99'; // Typical shipping cost
                case 'bogo':
                    return '25.00'; // Estimated item value
                default:
                    return '10.00';
            }
        }
        
        showCouponDetails(code) {
            const coupon = this.activeCoupons.get(code);
            if (!coupon) return;
            
            const detailsHtml = this.renderCouponDetails(coupon);
            
            // Show in modal or expand card
            const $card = $(`.coupon-card[data-coupon-code="${code}"]`);
            $card.data('user-interacted', true);
            
            // Create details overlay
            $('body').append(`
                <div class="coupon-details-overlay">
                    <div class="details-backdrop"></div>
                    <div class="details-modal">
                        <button class="close-details">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                                <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2"/>
                            </svg>
                        </button>
                        ${detailsHtml}
                    </div>
                </div>
            `);
            
            $('.coupon-details-overlay').addClass('active');
            
            // Close on backdrop click
            $('.details-backdrop').on('click', () => {
                $('.coupon-details-overlay').removeClass('active');
                setTimeout(() => {
                    $('.coupon-details-overlay').remove();
                }, 300);
            });
            
            $('.close-details').on('click', () => {
                $('.details-backdrop').click();
            });
        }
        
        renderCouponDetails(coupon) {
            const typeConfig = this.couponTypes[coupon.type] || this.couponTypes.percentage;
            
            return `
                <div class="coupon-details">
                    <div class="details-header">
                        <div class="details-icon" style="color: ${typeConfig.color}">
                            ${typeConfig.icon}
                        </div>
                        <h3>${coupon.title}</h3>
                    </div>
                    
                    <div class="details-content">
                        <div class="detail-item">
                            <strong>Code:</strong> ${coupon.code}
                        </div>
                        <div class="detail-item">
                            <strong>Discount:</strong> ${this.formatCouponValue(coupon)} ${this.getCouponValueLabel(coupon)}
                        </div>
                        <div class="detail-item">
                            <strong>Description:</strong> ${coupon.description}
                        </div>
                        ${coupon.minOrder ? `
                            <div class="detail-item">
                                <strong>Minimum Order:</strong> $${coupon.minOrder}
                            </div>
                        ` : ''}
                        ${coupon.maxDiscount ? `
                            <div class="detail-item">
                                <strong>Maximum Discount:</strong> $${coupon.maxDiscount}
                            </div>
                        ` : ''}
                        <div class="detail-item">
                            <strong>Expires:</strong> ${new Date(coupon.expiresAt).toLocaleString()}
                        </div>
                        <div class="detail-item">
                            <strong>Usage:</strong> ${coupon.usageCount}/${coupon.usageLimit}
                        </div>
                        ${coupon.applicableProducts.length ? `
                            <div class="detail-item">
                                <strong>Applicable Products:</strong> 
                                <ul class="product-list">
                                    ${coupon.applicableProducts.map(p => `<li>${p}</li>`).join('')}
                                </ul>
                            </div>
                        ` : ''}
                    </div>
                    
                    <div class="details-actions">
                        <button class="copy-coupon-btn secondary" data-code="${coupon.code}">
                            Copy Code
                        </button>
                        <button class="apply-coupon-btn primary" data-code="${coupon.code}">
                            Apply Coupon
                        </button>
                    </div>
                </div>
            `;
        }
        
        hideCouponOverlay() {
            $('#coupon-overlay').removeClass('active');
            setTimeout(() => {
                $('#coupon-overlay').remove();
            }, 300);
        }
        
        playGenerationAnimation(coupon) {
            if (!this.config.enableAnimations) return;
            
            const typeConfig = this.couponTypes[coupon.type] || this.couponTypes.percentage;
            const animation = typeConfig.animation || 'bounce';
            
            const $card = $(`.coupon-card[data-coupon-code="${coupon.code}"]`);
            $card.addClass(`animate-${animation}`);
            
            setTimeout(() => {
                $card.removeClass(`animate-${animation}`);
            }, 1000);
        }
        
        removeOldestCoupon() {
            if (this.activeCoupons.size === 0) return;
            
            // Find the oldest coupon
            let oldestCode = null;
            let oldestDate = new Date();
            
            for (const [code, coupon] of this.activeCoupons.entries()) {
                const createdAt = new Date(coupon.createdAt);
                if (createdAt < oldestDate) {
                    oldestDate = createdAt;
                    oldestCode = code;
                }
            }
            
            if (oldestCode) {
                this.removeCoupon(oldestCode);
            }
        }
        
        removeCoupon(code) {
            this.activeCoupons.delete(code);
            
            // Clear countdown timer
            const timerId = this.countdownTimers.get(code);
            if (timerId) {
                clearInterval(timerId);
                this.countdownTimers.delete(code);
            }
            
            // Remove from UI
            $(`.coupon-card[data-coupon-code="${code}"]`).fadeOut(300, function() {
                $(this).remove();
            });
            
            this.saveActiveCoupons();
        }
        
        cleanupExpiredCoupons() {
            const now = new Date();
            
            for (const [code, coupon] of this.activeCoupons.entries()) {
                if (new Date(coupon.expiresAt) <= now) {
                    this.expireCoupon(code);
                }
            }
        }
        
        // Gamification methods
        checkGamificationMilestone() {
            if (!this.config.enableGamification) return;
            
            const couponsGenerated = this.userStats.couponsGenerated;
            
            for (const [level, config] of Object.entries(this.gamificationLevels)) {
                if (couponsGenerated === config.threshold) {
                    this.showGamificationReward(level, config);
                    break;
                }
            }
        }
        
        showGamificationReward(level, config) {
            const rewardCoupon = this.generateCoupon({
                type: 'percentage',
                value: config.reward,
                title: `${level.toUpperCase()} Achievement Reward!`,
                description: `Congratulations! You've unlocked ${level} status and earned ${config.reward}% off`,
                isPersonalized: true
            });
            
            this.showCoupon(rewardCoupon, null, { displayMode: 'overlay' });
        }
        
        checkDailyReward() {
            if (!this.config.enableGamification) return;
            
            const lastClaim = localStorage.getItem('convertybot_last_daily_claim');
            const today = new Date().toDateString();
            
            if (lastClaim !== today) {
                this.showDailyRewardOption();
            }
        }
        
        showDailyRewardOption() {
            // Add daily reward UI to chatbot
            const rewardHtml = `
                <div class="daily-reward-prompt">
                    <div class="reward-icon">🎁</div>
                    <div class="reward-text">
                        <h4>Daily Reward Available!</h4>
                        <p>Claim your daily coupon now</p>
                    </div>
                    <button class="claim-daily-reward">Claim</button>
                </div>
            `;
            
            // Add to chat or show as notification
            this.addCouponToChat(rewardHtml);
        }
        
        claimDailyReward() {
            const today = new Date().toDateString();
            localStorage.setItem('convertybot_last_daily_claim', today);
            
            // Generate daily reward coupon
            const rewardCoupon = this.generateCoupon({
                type: 'percentage',
                value: Math.floor(Math.random() * 15) + 5, // 5-20% off
                title: 'Daily Reward Coupon',
                description: 'Your daily reward for being a valued customer',
                isPersonalized: true
            });
            
            this.showCoupon(rewardCoupon, null, { displayMode: 'overlay' });
            
            // Update streak
            this.userStats.streakDays++;
            this.saveUserStats();
            
            // Remove daily reward prompt
            $('.daily-reward-prompt').fadeOut();
        }
        
        updateGamificationUI() {
            if (!this.config.enableGamification) return;
            
            // Update gamification stats in UI
            const currentLevel = this.getCurrentGamificationLevel();
            const progress = this.getGamificationProgress();
            
            // This would update a gamification widget in the UI
            console.log('Gamification Status:', {
                level: currentLevel,
                progress: progress,
                stats: this.userStats
            });
        }
        
        getCurrentGamificationLevel() {
            const couponsGenerated = this.userStats.couponsGenerated;
            let currentLevel = 'bronze';
            
            for (const [level, config] of Object.entries(this.gamificationLevels)) {
                if (couponsGenerated >= config.threshold) {
                    currentLevel = level;
                }
            }
            
            return currentLevel;
        }
        
        getGamificationProgress() {
            const couponsGenerated = this.userStats.couponsGenerated;
            const levels = Object.entries(this.gamificationLevels);
            
            for (let i = 0; i < levels.length; i++) {
                const [level, config] = levels[i];
                if (couponsGenerated < config.threshold) {
                    const prevThreshold = i > 0 ? levels[i - 1][1].threshold : 0;
                    const progress = (couponsGenerated - prevThreshold) / (config.threshold - prevThreshold);
                    return {
                        currentLevel: i > 0 ? levels[i - 1][0] : 'none',
                        nextLevel: level,
                        progress: Math.round(progress * 100),
                        needed: config.threshold - couponsGenerated
                    };
                }
            }
            
            return {
                currentLevel: 'platinum',
                nextLevel: null,
                progress: 100,
                needed: 0
            };
        }
        
        // Public API methods
        getActiveCoupons() {
            return Array.from(this.activeCoupons.values());
        }
        
        getExpiredCoupons() {
            return Array.from(this.expiredCoupons.values());
        }
        
        getUserStats() {
            return { ...this.userStats };
        }
        
        clearAllCoupons() {
            // Clear all active coupons
            this.activeCoupons.forEach((coupon, code) => {
                this.removeCoupon(code);
            });
            
            // Clear storage
            if (this.config.enablePersistence) {
                localStorage.removeItem('convertybot_active_coupons');
            }
        }
        
        // Cleanup method
        destroy() {
            // Clear all timers
            this.countdownTimers.forEach(timerId => clearInterval(timerId));
            this.countdownTimers.clear();
            
            // Remove event listeners
            $(document).off('.coupon-system');
            
            // Clear overlays
            $('.coupon-overlay, .coupon-details-overlay').remove();
        }
    }
    
    // Make it available globally
    window.EnhancedCouponSystem = EnhancedCouponSystem;
    
})(jQuery);