/**
 * Modern Analytics Dashboard JavaScript
 * Complete rewrite with advanced features, real-time updates, and enhanced UX
 * Designed for the ConvertyBot Chatbot analytics page
 */

'use strict';

// Global namespace to prevent conflicts
window.ConvertyBotAnalytics = window.ConvertyBotAnalytics || {};

/**
 * Main Analytics Dashboard Class
 */
class AnalyticsDashboard {
    constructor(options = {}) {
        this.options = {
            apiEndpoint: options.apiEndpoint || ajaxurl,
            nonce: options.nonce || '',
            refreshInterval: options.refreshInterval || 30000, // 30 seconds
            dateRange: options.dateRange || '30',
            comparisonPeriod: options.comparisonPeriod || 'previous_period',
            realTimeEnabled: options.realTimeEnabled !== false,
            websocketUrl: options.websocketUrl || null,
            chartColors: {
                primary: '#007cba',
                primaryDark: '#005a87',
                secondary: '#28a745',
                accent: '#ffc107',
                danger: '#dc3545',
                info: '#17a2b8',
                success: '#28a745',
                warning: '#fd7e14',
                light: '#f8f9fa',
                dark: '#343a40'
            },
            ...options
        };

        // Internal state
        this.charts = new Map();
        this.websocket = null;
        this.refreshTimer = null;
        this.currentView = 'cards';
        this.isLoading = false;
        this.dashboardData = {};
        this.sortState = {};
        this.filterState = {};

        // Touch interaction state
        this.touchStartX = 0;
        this.touchStartY = 0;
        this.isSwipeGesture = false;

        // Accessibility features
        this.announcer = null;
        this.keyboardNavigation = true;
        
        // Performance monitoring
        this.performanceMetrics = {
            chartLoadTimes: {},
            apiResponseTimes: {},
            renderTimes: {}
        };

        // Initialize immediately
        this.init();
    }

    /**
     * Initialize the dashboard
     */
    init() {
        try {
            this.setupDOM();
            this.setupEventListeners();
            this.setupAccessibility();
            this.initializeCharts();
            this.loadDashboardData();
            this.setupRealTimeUpdates();
            this.setupTouchInteractions();
            this.setupKeyboardNavigation();
            
            console.log('✅ Analytics Dashboard initialized successfully');
            this.announceToScreenReader('Analytics dashboard loaded successfully');
        } catch (error) {
            console.error('❌ Failed to initialize Analytics Dashboard:', error);
            this.showNotification('Failed to initialize dashboard', 'error');
        }
    }

    /**
     * Setup DOM references and initial states
     */
    setupDOM() {
        this.elements = {
            // Main containers
            dashboard: document.querySelector('.convertybot-analytics-redesigned'),
            metricsGrid: document.querySelector('.metrics-grid'),
            chartsGrid: document.querySelector('.charts-grid'),
            tablesContainer: document.querySelector('.tables-container'),

            // Header controls
            dateRangeSelect: document.getElementById('date-range-select'),
            comparisonSelect: document.getElementById('comparison-select'),
            customDateRange: document.getElementById('custom-date-range'),
            refreshBtn: document.getElementById('refresh-analytics'),
            exportBtn: document.getElementById('export-analytics'),
            fullscreenBtn: document.getElementById('fullscreen-toggle'),

            // Status elements
            statusIndicator: document.querySelector('.status-dot'),
            statusText: document.querySelector('.status-text'),
            lastUpdateTime: document.getElementById('last-update-time'),
            connectionIndicator: document.getElementById('connection-indicator'),

            // Modals
            exportModal: document.getElementById('export-modal'),
            loadingOverlay: document.getElementById('loading-overlay'),

            // Tables
            productsTable: document.getElementById('products-table'),
            tableSearch: document.getElementById('table-search'),

            // Charts
            revenueChart: document.getElementById('revenueChart'),
            funnelChart: document.getElementById('funnelChart'),
            aiAccuracyGauge: document.getElementById('aiAccuracyGauge'),
            deviceChart: document.getElementById('deviceChart'),
            activityHeatmap: document.getElementById('activityHeatmap')
        };

        // Validate required elements
        if (!this.elements.dashboard) {
            throw new Error('Dashboard container not found');
        }
    }

    /**
     * Setup all event listeners
     */
    setupEventListeners() {
        const $ = jQuery;

        // Date range controls
        this.addEventListenerSafely(this.elements.dateRangeSelect, 'change', (e) => {
            this.handleDateRangeChange(e.target.value);
        });

        this.addEventListenerSafely(this.elements.comparisonSelect, 'change', (e) => {
            this.handleComparisonChange(e.target.value);
        });

        // Custom date range
        this.addEventListenerSafely(document.getElementById('apply-custom-range'), 'click', () => {
            this.applyCustomDateRange();
        });

        // Header action buttons
        this.addEventListenerSafely(this.elements.refreshBtn, 'click', () => this.refreshDashboard());
        this.addEventListenerSafely(this.elements.exportBtn, 'click', () => this.showExportModal());
        this.addEventListenerSafely(this.elements.fullscreenBtn, 'click', () => this.toggleFullscreen());

        // View toggles
        document.querySelectorAll('.view-toggle').forEach(btn => {
            this.addEventListenerSafely(btn, 'click', (e) => {
                this.switchView(e.target.dataset.view);
            });
        });

        // Chart controls
        document.querySelectorAll('.chart-control').forEach(btn => {
            this.addEventListenerSafely(btn, 'click', (e) => {
                this.updateChartTimeframe(e.target.dataset.timeframe);
            });
        });

        // Chart metric selectors
        this.addEventListenerSafely(document.getElementById('revenue-chart-metric'), 'change', (e) => {
            this.updateRevenueChart(e.target.value);
        });

        // Table interactions
        document.querySelectorAll('.sortable').forEach(header => {
            this.addEventListenerSafely(header, 'click', (e) => {
                this.handleTableSort(e.currentTarget);
            });
        });

        document.querySelectorAll('.action-btn').forEach(btn => {
            this.addEventListenerSafely(btn, 'click', (e) => {
                this.handleTableAction(e.currentTarget);
            });
        });

        // Search functionality
        this.addEventListenerSafely(this.elements.tableSearch, 'input', 
            this.debounce((e) => this.handleTableSearch(e.target.value), 300)
        );

        // Modal handling
        document.querySelectorAll('.modal-close, .modal-cancel').forEach(btn => {
            this.addEventListenerSafely(btn, 'click', () => this.closeModals());
        });

        document.querySelectorAll('.modal-overlay').forEach(overlay => {
            this.addEventListenerSafely(overlay, 'click', () => this.closeModals());
        });

        this.addEventListenerSafely(document.getElementById('generate-export'), 'click', () => {
            this.generateExport();
        });

        // Metric card clicks for drill-down
        document.querySelectorAll('.metric-card').forEach(card => {
            this.addEventListenerSafely(card, 'click', (e) => {
                if (!e.target.closest('.card-menu')) {
                    this.handleMetricCardClick(card);
                }
            });
        });

        // Window events
        window.addEventListener('resize', this.debounce(() => this.handleResize(), 250));
        window.addEventListener('beforeunload', () => this.cleanup());

        // Performance monitoring
        window.addEventListener('load', () => {
            this.measurePerformance('initial_load', performance.now());
        });

        console.log('📋 Event listeners setup complete');
    }

    /**
     * Safely add event listener with error handling
     */
    addEventListenerSafely(element, event, handler) {
        if (element && typeof handler === 'function') {
            element.addEventListener(event, (e) => {
                try {
                    handler(e);
                } catch (error) {
                    console.error(`Error in ${event} handler:`, error);
                }
            });
        }
    }

    /**
     * Setup accessibility features
     */
    setupAccessibility() {
        // Create screen reader announcer
        this.announcer = document.createElement('div');
        this.announcer.setAttribute('aria-live', 'polite');
        this.announcer.setAttribute('aria-atomic', 'true');
        this.announcer.className = 'sr-only';
        document.body.appendChild(this.announcer);

        // Add ARIA labels to interactive elements
        this.addAriaLabels();

        // Setup focus management
        this.setupFocusManagement();

        // Check for accessibility preferences
        this.checkAccessibilityPreferences();

        console.log('♿ Accessibility features setup complete');
    }

    /**
     * Add appropriate ARIA labels to elements
     */
    addAriaLabels() {
        // Metric cards
        document.querySelectorAll('.metric-card').forEach((card, index) => {
            const label = card.querySelector('.metric-label')?.textContent;
            const value = card.querySelector('.metric-value')?.textContent;
            if (label && value) {
                card.setAttribute('role', 'button');
                card.setAttribute('tabindex', '0');
                card.setAttribute('aria-label', `${label}: ${value}. Click for details.`);
            }
        });

        // Charts
        document.querySelectorAll('canvas').forEach(canvas => {
            if (!canvas.getAttribute('aria-label')) {
                const chartTitle = canvas.closest('.chart-container')?.querySelector('h3')?.textContent;
                if (chartTitle) {
                    canvas.setAttribute('aria-label', `Chart: ${chartTitle}`);
                    canvas.setAttribute('role', 'img');
                }
            }
        });

        // Tables
        document.querySelectorAll('.sortable').forEach(th => {
            const currentLabel = th.getAttribute('aria-label') || th.textContent.trim();
            th.setAttribute('aria-label', `${currentLabel}. Click to sort.`);
            th.setAttribute('role', 'button');
        });
    }

    /**
     * Setup focus management for keyboard navigation
     */
    setupFocusManagement() {
        // Focus trap for modals
        document.querySelectorAll('.analytics-modal').forEach(modal => {
            const focusableElements = modal.querySelectorAll(
                'button, input, select, textarea, [tabindex]:not([tabindex="-1"])'
            );
            
            if (focusableElements.length > 0) {
                const firstElement = focusableElements[0];
                const lastElement = focusableElements[focusableElements.length - 1];

                modal.addEventListener('keydown', (e) => {
                    if (e.key === 'Tab') {
                        if (e.shiftKey && document.activeElement === firstElement) {
                            e.preventDefault();
                            lastElement.focus();
                        } else if (!e.shiftKey && document.activeElement === lastElement) {
                            e.preventDefault();
                            firstElement.focus();
                        }
                    }
                });
            }
        });
    }

    /**
     * Check for user accessibility preferences
     */
    checkAccessibilityPreferences() {
        // Reduced motion
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.body.classList.add('reduced-motion');
            // Disable chart animations
            if (typeof Chart !== 'undefined') {
                Chart.defaults.animation = false;
            }
        }

        // High contrast
        if (window.matchMedia('(prefers-contrast: high)').matches) {
            document.body.classList.add('high-contrast');
        }

        // Color scheme preference
        if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.body.classList.add('dark-theme');
        }
    }

    /**
     * Initialize all charts
     */
    async initializeCharts() {
        if (typeof Chart === 'undefined') {
            console.warn('Chart.js not loaded, charts will not be available');
            return;
        }

        const startTime = performance.now();

        try {
            // Configure Chart.js defaults
            this.configureChartDefaults();

            // Initialize charts in parallel for better performance
            const chartPromises = [
                this.initRevenueChart(),
                this.initFunnelChart(),
                this.initAIGaugeChart(),
                this.initDeviceChart(),
                this.initActivityHeatmap(),
                this.initMiniTrendCharts()
            ];

            await Promise.allSettled(chartPromises);
            
            const loadTime = performance.now() - startTime;
            this.measurePerformance('charts_init', loadTime);
            
            console.log(`📊 Charts initialized in ${loadTime.toFixed(2)}ms`);
        } catch (error) {
            console.error('Failed to initialize charts:', error);
            this.showNotification('Some charts failed to load', 'warning');
        }
    }

    /**
     * Configure Chart.js global defaults
     */
    configureChartDefaults() {
        Chart.defaults.font.family = this.options.fontFamily || 
            '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        Chart.defaults.font.size = 12;
        Chart.defaults.color = '#6c757d';
        Chart.defaults.plugins.legend.display = false;
        Chart.defaults.responsive = true;
        Chart.defaults.maintainAspectRatio = false;
        
        // Animation settings based on user preferences
        if (!document.body.classList.contains('reduced-motion')) {
            Chart.defaults.animation.duration = 800;
            Chart.defaults.animation.easing = 'easeOutQuart';
        }
    }

    /**
     * Initialize revenue trend chart
     */
    async initRevenueChart() {
        const canvas = this.elements.revenueChart;
        if (!canvas) return;

        this.showChartLoading('revenue-chart-loading', true);

        try {
            const data = await this.generateChartData('revenue', 30);
            
            const chart = new Chart(canvas, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Revenue',
                        data: data.revenue,
                        borderColor: this.options.chartColors.secondary,
                        backgroundColor: this.options.chartColors.secondary + '20',
                        fill: true,
                        tension: 0.4,
                        pointRadius: 0,
                        pointHoverRadius: 6,
                        pointHoverBorderWidth: 3,
                        pointHoverBorderColor: '#fff'
                    }, {
                        label: 'Conversion Rate',
                        data: data.conversionRate,
                        borderColor: this.options.chartColors.primary,
                        backgroundColor: 'transparent',
                        yAxisID: 'y1',
                        tension: 0.4,
                        pointRadius: 0,
                        pointHoverRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    },
                    plugins: {
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.9)',
                            titleColor: 'white',
                            bodyColor: 'white',
                            borderColor: this.options.chartColors.primary,
                            borderWidth: 1,
                            cornerRadius: 8,
                            displayColors: true,
                            callbacks: {
                                title: (context) => {
                                    const date = new Date(context[0].label);
                                    return date.toLocaleDateString('en-US', { 
                                        weekday: 'short', 
                                        month: 'short', 
                                        day: 'numeric' 
                                    });
                                },
                                label: (context) => {
                                    if (context.dataset.label === 'Revenue') {
                                        return `Revenue: $${context.parsed.y.toLocaleString()}`;
                                    } else {
                                        return `Conversion: ${context.parsed.y.toFixed(1)}%`;
                                    }
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: {
                                maxTicksLimit: 7,
                                callback: (value, index, values) => {
                                    const date = new Date(this.labels[index]);
                                    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                                }
                            }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(0, 0, 0, 0.1)' },
                            ticks: {
                                callback: (value) => '$' + value.toLocaleString()
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            grid: { drawOnChartArea: false },
                            ticks: {
                                callback: (value) => value.toFixed(1) + '%'
                            }
                        }
                    }
                }
            });

            this.charts.set('revenue', chart);
            console.log('📈 Revenue chart initialized');
        } finally {
            this.showChartLoading('revenue-chart-loading', false);
        }
    }

    /**
     * Initialize conversion funnel chart
     */
    async initFunnelChart() {
        const canvas = this.elements.funnelChart;
        if (!canvas) return;

        try {
            const data = this.getFunnelData();
            
            const chart = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [{
                        data: data.values,
                        backgroundColor: [
                            this.options.chartColors.primary,
                            '#1e88e5',
                            this.options.chartColors.secondary,
                            this.options.chartColors.accent,
                            '#8e24aa',
                            this.options.chartColors.danger
                        ],
                        borderRadius: 8,
                        borderSkipped: false
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: (context) => {
                                    const total = context.dataset.data[0];
                                    const percentage = ((context.raw / total) * 100).toFixed(1);
                                    return `${context.raw.toLocaleString()} (${percentage}%)`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            grid: { display: false },
                            ticks: {
                                callback: (value) => value.toLocaleString()
                            }
                        },
                        y: {
                            grid: { display: false }
                        }
                    }
                }
            });

            this.charts.set('funnel', chart);
            console.log('🔽 Funnel chart initialized');
        } catch (error) {
            console.error('Failed to initialize funnel chart:', error);
        }
    }

    /**
     * Initialize AI accuracy gauge chart
     */
    async initAIGaugeChart() {
        const canvas = this.elements.aiAccuracyGauge;
        if (!canvas) return;

        try {
            const accuracy = 87; // This would come from API data
            
            const chart = new Chart(canvas, {
                type: 'doughnut',
                data: {
                    datasets: [{
                        data: [accuracy, 100 - accuracy],
                        backgroundColor: [
                            this.options.chartColors.primary,
                            '#e9ecef'
                        ],
                        borderWidth: 0,
                        cutout: '75%'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        tooltip: { enabled: false }
                    }
                }
            });

            this.charts.set('aiGauge', chart);
            console.log('🎯 AI Gauge chart initialized');
        } catch (error) {
            console.error('Failed to initialize AI gauge chart:', error);
        }
    }

    /**
     * Initialize device breakdown chart
     */
    async initDeviceChart() {
        const canvas = this.elements.deviceChart;
        if (!canvas) return;

        try {
            const data = this.getDeviceData();
            
            const chart = new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels: data.labels,
                    datasets: [{
                        data: data.values,
                        backgroundColor: [
                            this.options.chartColors.primary,
                            this.options.chartColors.secondary,
                            this.options.chartColors.accent,
                            this.options.chartColors.info
                        ],
                        borderWidth: 2,
                        borderColor: '#fff',
                        cutout: '60%'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: (context) => {
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = ((context.raw / total) * 100).toFixed(1);
                                    return `${context.label}: ${percentage}%`;
                                }
                            }
                        }
                    }
                }
            });

            this.charts.set('device', chart);
            console.log('📱 Device chart initialized');
        } catch (error) {
            console.error('Failed to initialize device chart:', error);
        }
    }

    /**
     * Initialize activity heatmap
     */
    async initActivityHeatmap() {
        const canvas = this.elements.activityHeatmap;
        if (!canvas) return;

        try {
            const data = this.generateHeatmapData();
            
            const chart = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: data.timeLabels,
                    datasets: data.dayDatasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            grid: { display: false }
                        },
                        y: {
                            beginAtZero: true,
                            stacked: true,
                            ticks: {
                                callback: (value) => {
                                    const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                                    return days[value] || value;
                                }
                            }
                        }
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                title: (context) => {
                                    const day = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][context[0].datasetIndex];
                                    const hour = context[0].label;
                                    return `${day} at ${hour}`;
                                },
                                label: (context) => `Activity: ${context.parsed.y} events`
                            }
                        }
                    }
                }
            });

            this.charts.set('heatmap', chart);
            console.log('🔥 Heatmap initialized');
        } catch (error) {
            console.error('Failed to initialize heatmap:', error);
        }
    }

    /**
     * Initialize mini trend charts in metric cards
     */
    async initMiniTrendCharts() {
        const miniChartIds = [
            'revenue-trend-mini',
            'conversations-trend-mini',
            'aov-trend-mini'
        ];

        for (const chartId of miniChartIds) {
            const canvas = document.getElementById(chartId);
            if (canvas) {
                try {
                    const data = this.generateMiniChartData(7);
                    
                    const chart = new Chart(canvas, {
                        type: 'line',
                        data: {
                            labels: data.labels,
                            datasets: [{
                                data: data.values,
                                borderColor: this.options.chartColors.primary,
                                backgroundColor: 'transparent',
                                borderWidth: 2,
                                pointRadius: 0,
                                tension: 0.4
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                x: { display: false },
                                y: { display: false }
                            },
                            plugins: {
                                legend: { display: false },
                                tooltip: { enabled: false }
                            }
                        }
                    });

                    this.charts.set(chartId, chart);
                } catch (error) {
                    console.error(`Failed to initialize mini chart ${chartId}:`, error);
                }
            }
        }
    }

    /**
     * Load dashboard data from server
     */
    async loadDashboardData() {
        const startTime = performance.now();
        
        try {
            this.showLoading(true);
            
            const response = await this.makeApiRequest('get_dashboard_data', {
                date_range: this.options.dateRange,
                comparison_period: this.options.comparisonPeriod
            });

            if (response.success) {
                this.dashboardData = response.data;
                this.updateDashboardMetrics();
                this.updateChartData();
                this.updateLastUpdateTime();
                
                const loadTime = performance.now() - startTime;
                this.measurePerformance('data_load', loadTime);
                
                console.log(`💾 Dashboard data loaded in ${loadTime.toFixed(2)}ms`);
            } else {
                throw new Error(response.message || 'Failed to load dashboard data');
            }
        } catch (error) {
            console.error('Error loading dashboard data:', error);
            this.showNotification('Failed to load dashboard data', 'error');
        } finally {
            this.showLoading(false);
        }
    }

    /**
     * Update dashboard metrics with latest data
     */
    updateDashboardMetrics() {
        // Update metric cards with animation
        document.querySelectorAll('.metric-card').forEach(card => {
            const metricType = card.getAttribute('data-metric');
            if (metricType && this.dashboardData[metricType]) {
                this.animateMetricValue(card, this.dashboardData[metricType]);
            }
        });

        // Update comparison indicators
        this.updateComparisonIndicators();
        
        console.log('📊 Dashboard metrics updated');
    }

    /**
     * Animate metric value changes
     */
    animateMetricValue(card, newData) {
        const valueElement = card.querySelector('.metric-value');
        if (!valueElement) return;

        const currentValue = this.parseMetricValue(valueElement.textContent);
        const newValue = newData.value || newData;
        
        if (currentValue !== newValue) {
            this.animateValue(valueElement, currentValue, newValue, newData.format || 'number');
        }
    }

    /**
     * Animate numeric value changes with easing
     */
    animateValue(element, startValue, endValue, format = 'number') {
        const duration = 1200;
        const startTime = Date.now();
        
        const formatValue = (value) => {
            switch (format) {
                case 'currency':
                    return '$' + Math.round(value).toLocaleString();
                case 'percentage':
                    return value.toFixed(1) + '%';
                case 'decimal':
                    return value.toFixed(1);
                default:
                    return Math.round(value).toLocaleString();
            }
        };

        const animate = () => {
            const elapsed = Date.now() - startTime;
            const progress = Math.min(elapsed / duration, 1);
            
            // Easing function (easeOutQuart)
            const eased = 1 - Math.pow(1 - progress, 4);
            const currentValue = startValue + (endValue - startValue) * eased;
            
            element.textContent = formatValue(currentValue);
            
            if (progress < 1) {
                requestAnimationFrame(animate);
            } else {
                // Ensure final value is exactly correct
                element.textContent = formatValue(endValue);
            }
        };

        requestAnimationFrame(animate);
    }

    /**
     * Setup real-time updates
     */
    setupRealTimeUpdates() {
        if (!this.options.realTimeEnabled) return;

        // Try WebSocket first, fall back to polling
        if (this.options.websocketUrl) {
            this.setupWebSocket();
        } else {
            this.setupPolling();
        }
    }

    /**
     * Setup WebSocket connection for real-time updates
     */
    setupWebSocket() {
        try {
            this.websocket = new WebSocket(this.options.websocketUrl);

            this.websocket.onopen = () => {
                console.log('🔌 WebSocket connected');
                this.updateConnectionStatus(true);
                this.announceToScreenReader('Real-time updates connected');
            };

            this.websocket.onmessage = (event) => {
                try {
                    const data = JSON.parse(event.data);
                    this.handleRealTimeUpdate(data);
                } catch (error) {
                    console.error('Error parsing WebSocket message:', error);
                }
            };

            this.websocket.onclose = (event) => {
                console.log('🔌 WebSocket disconnected:', event.code);
                this.updateConnectionStatus(false);
                
                // Attempt to reconnect after delay
                if (event.code !== 1000) { // Not a normal closure
                    setTimeout(() => {
                        if (this.websocket.readyState === WebSocket.CLOSED) {
                            this.setupWebSocket();
                        }
                    }, 5000);
                }
            };

            this.websocket.onerror = (error) => {
                console.error('WebSocket error:', error);
                this.updateConnectionStatus(false);
                // Fallback to polling
                this.setupPolling();
            };

        } catch (error) {
            console.error('Failed to setup WebSocket:', error);
            this.setupPolling();
        }
    }

    /**
     * Setup polling for real-time updates
     */
    setupPolling() {
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
        }

        this.refreshTimer = setInterval(() => {
            if (!this.isLoading) {
                this.updateRealTimeMetrics();
            }
        }, this.options.refreshInterval);

        this.updateConnectionStatus(true);
        console.log('⏰ Polling setup complete');
    }

    /**
     * Handle real-time data updates
     */
    handleRealTimeUpdate(data) {
        switch (data.type) {
            case 'metrics_update':
                this.updateMetricValues(data.metrics);
                break;
            case 'new_activity':
                this.addActivityFeedItem(data.activity);
                break;
            case 'chart_update':
                this.updateChartWithNewData(data.chartId, data.data);
                break;
            case 'notification':
                this.showNotification(data.message, data.level || 'info');
                break;
            default:
                console.log('Unknown real-time update type:', data.type);
        }
    }

    /**
     * Update real-time metrics
     */
    async updateRealTimeMetrics() {
        try {
            const response = await this.makeApiRequest('get_real_time_metrics');
            if (response.success) {
                this.updateMetricValues(response.data);
                this.updateLastUpdateTime();
            }
        } catch (error) {
            console.error('Error updating real-time metrics:', error);
        }
    }

    /**
     * Update connection status indicator
     */
    updateConnectionStatus(isConnected) {
        if (this.elements.statusIndicator) {
            this.elements.statusIndicator.classList.toggle('active', isConnected);
        }
        
        if (this.elements.statusText) {
            this.elements.statusText.textContent = isConnected ? 
                'Live updates active' : 'Connection lost';
        }
        
        if (this.elements.connectionIndicator) {
            this.elements.connectionIndicator.textContent = isConnected ? 
                'Connected' : 'Disconnected';
            this.elements.connectionIndicator.className = isConnected ? 
                'connected' : 'disconnected';
        }
    }

    /**
     * Handle date range changes
     */
    handleDateRangeChange(dateRange) {
        if (dateRange === 'custom') {
            this.showCustomDateRange(true);
            return;
        }

        this.showCustomDateRange(false);
        this.options.dateRange = dateRange;
        this.refreshDashboard();
        
        // Track analytics
        this.trackEvent('date_range_changed', { range: dateRange });
    }

    /**
     * Handle comparison period changes
     */
    handleComparisonChange(comparisonPeriod) {
        this.options.comparisonPeriod = comparisonPeriod;
        this.refreshDashboard();
        
        this.trackEvent('comparison_changed', { comparison: comparisonPeriod });
    }

    /**
     * Show/hide custom date range picker
     */
    showCustomDateRange(show) {
        if (this.elements.customDateRange) {
            if (show) {
                jQuery(this.elements.customDateRange).slideDown(300);
            } else {
                jQuery(this.elements.customDateRange).slideUp(300);
            }
        }
    }

    /**
     * Apply custom date range
     */
    applyCustomDateRange() {
        const startDate = document.getElementById('start-date')?.value;
        const endDate = document.getElementById('end-date')?.value;
        
        if (!startDate || !endDate) {
            this.showNotification('Please select both start and end dates', 'warning');
            return;
        }

        const start = new Date(startDate);
        const end = new Date(endDate);
        
        if (start > end) {
            this.showNotification('Start date must be before end date', 'error');
            return;
        }

        this.options.customStartDate = startDate;
        this.options.customEndDate = endDate;
        this.refreshDashboard();
        
        this.announceToScreenReader(`Custom date range applied: ${startDate} to ${endDate}`);
    }

    /**
     * Switch view mode (cards/compact)
     */
    switchView(viewMode) {
        this.currentView = viewMode;
        
        // Update view toggle buttons
        document.querySelectorAll('.view-toggle').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.view === viewMode);
        });
        
        // Update metrics grid class
        if (this.elements.metricsGrid) {
            this.elements.metricsGrid.className = `metrics-grid view-${viewMode}`;
        }
        
        // Trigger layout recalculation for charts
        setTimeout(() => this.handleResize(), 100);
        
        this.trackEvent('view_switched', { view: viewMode });
    }

    /**
     * Update chart timeframe
     */
    updateChartTimeframe(timeframe) {
        // Update active button
        document.querySelectorAll('.chart-control').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.timeframe === timeframe);
        });
        
        // Update charts with new timeframe
        this.reloadChartsWithTimeframe(timeframe);
        
        this.trackEvent('timeframe_changed', { timeframe });
    }

    /**
     * Handle table sorting
     */
    handleTableSort(headerElement) {
        const sortKey = headerElement.dataset.sort;
        const table = headerElement.closest('table');
        
        if (!sortKey || !table) return;

        // Toggle sort direction
        const currentDirection = this.sortState[sortKey] || 'asc';
        const newDirection = currentDirection === 'asc' ? 'desc' : 'asc';
        this.sortState[sortKey] = newDirection;

        // Update header classes
        table.querySelectorAll('.sortable').forEach(th => {
            th.classList.remove('sorted', 'sort-asc', 'sort-desc');
        });
        
        headerElement.classList.add('sorted', `sort-${newDirection}`);
        
        // Sort table rows
        this.sortTableRows(table, sortKey, newDirection);
        
        // Update ARIA labels
        headerElement.setAttribute('aria-sort', newDirection === 'asc' ? 'ascending' : 'descending');
        
        this.announceToScreenReader(`Table sorted by ${sortKey} in ${newDirection}ending order`);
    }

    /**
     * Sort table rows
     */
    sortTableRows(table, sortKey, direction) {
        const tbody = table.querySelector('tbody');
        if (!tbody) return;

        const rows = Array.from(tbody.querySelectorAll('tr'));
        
        rows.sort((a, b) => {
            const aVal = this.getTableCellValue(a, sortKey);
            const bVal = this.getTableCellValue(b, sortKey);
            
            let comparison = 0;
            if (typeof aVal === 'number' && typeof bVal === 'number') {
                comparison = aVal - bVal;
            } else {
                comparison = String(aVal).localeCompare(String(bVal));
            }
            
            return direction === 'desc' ? -comparison : comparison;
        });

        // Re-append sorted rows
        rows.forEach(row => tbody.appendChild(row));
    }

    /**
     * Get sortable value from table cell
     */
    getTableCellValue(row, sortKey) {
        const cell = row.querySelector(`[data-sort="${sortKey}"], .${sortKey}-cell`);
        if (!cell) return '';

        const text = cell.textContent.trim();
        
        // Try to parse as number
        const num = parseFloat(text.replace(/[$,%]/g, ''));
        if (!isNaN(num)) return num;
        
        return text;
    }

    /**
     * Handle table search
     */
    handleTableSearch(query) {
        const tables = document.querySelectorAll('.analytics-data-table');
        
        tables.forEach(table => {
            const rows = table.querySelectorAll('tbody tr');
            let visibleCount = 0;
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                const matches = !query || text.includes(query.toLowerCase());
                
                row.style.display = matches ? '' : 'none';
                if (matches) visibleCount++;
            });
            
            // Update no results state
            this.updateTableNoResults(table, visibleCount === 0 && query);
        });
    }

    /**
     * Update table no results state
     */
    updateTableNoResults(table, show) {
        let noResultsRow = table.querySelector('.no-results-row');
        
        if (show && !noResultsRow) {
            noResultsRow = document.createElement('tr');
            noResultsRow.className = 'no-results-row';
            noResultsRow.innerHTML = `
                <td colspan="100%" style="text-align: center; padding: 2rem; color: #6c757d;">
                    <div class="no-results-message">
                        <span class="dashicons dashicons-search"></span>
                        <p>No results found for your search.</p>
                    </div>
                </td>
            `;
            table.querySelector('tbody').appendChild(noResultsRow);
        } else if (!show && noResultsRow) {
            noResultsRow.remove();
        }
    }

    /**
     * Handle table action buttons
     */
    handleTableAction(button) {
        const action = button.classList.contains('view-details') ? 'view' : 'export';
        const itemId = button.dataset.product || button.dataset.item;
        
        if (action === 'view') {
            this.showItemDetails(itemId);
        } else if (action === 'export') {
            this.exportItemData(itemId);
        }
    }

    /**
     * Handle metric card clicks for drill-down
     */
    handleMetricCardClick(card) {
        const metricType = card.dataset.metric;
        if (!metricType) return;

        // Add click animation
        card.style.transform = 'scale(0.98)';
        setTimeout(() => {
            card.style.transform = '';
        }, 150);

        this.showMetricDrillDown(metricType);
        this.trackEvent('metric_card_clicked', { metric: metricType });
    }

    /**
     * Show export modal
     */
    showExportModal() {
        if (this.elements.exportModal) {
            this.elements.exportModal.style.display = 'block';
            
            // Focus first input for accessibility
            const firstInput = this.elements.exportModal.querySelector('input');
            if (firstInput) {
                setTimeout(() => firstInput.focus(), 100);
            }
            
            this.announceToScreenReader('Export options dialog opened');
        }
    }

    /**
     * Close all modals
     */
    closeModals() {
        document.querySelectorAll('.analytics-modal').forEach(modal => {
            modal.style.display = 'none';
        });
        
        // Return focus to trigger element if available
        if (this.lastFocusedElement) {
            this.lastFocusedElement.focus();
            this.lastFocusedElement = null;
        }
    }

    /**
     * Generate export report
     */
    async generateExport() {
        if (this.isLoading) return;

        const exportButton = document.getElementById('generate-export');
        if (!exportButton) return;

        this.isLoading = true;
        const originalText = exportButton.textContent;
        exportButton.textContent = 'Generating...';
        exportButton.disabled = true;

        try {
            const options = this.getExportOptions();
            const response = await this.makeApiRequest('export_dashboard', options);

            if (response.success) {
                this.downloadFile(response.data.download_url, response.data.filename);
                this.showNotification('Export generated successfully', 'success');
                this.closeModals();
                
                this.trackEvent('report_exported', { 
                    format: options.format,
                    sections: Object.keys(options.sections).filter(k => options.sections[k])
                });
            } else {
                throw new Error(response.message || 'Export failed');
            }
        } catch (error) {
            console.error('Export error:', error);
            this.showNotification('Failed to generate export', 'error');
        } finally {
            this.isLoading = false;
            exportButton.textContent = originalText;
            exportButton.disabled = false;
        }
    }

    /**
     * Get export options from form
     */
    getExportOptions() {
        const modal = this.elements.exportModal;
        if (!modal) return {};

        const formData = new FormData(modal.querySelector('form'));
        
        return {
            format: formData.get('export_format') || 'pdf',
            sections: {
                metrics: formData.get('include_metrics') === 'on',
                charts: formData.get('include_charts') === 'on',
                products: formData.get('include_products') === 'on',
                ai_performance: formData.get('include_ai_performance') === 'on'
            },
            date_range: this.options.dateRange,
            custom_start_date: this.options.customStartDate,
            custom_end_date: this.options.customEndDate
        };
    }

    /**
     * Toggle fullscreen mode
     */
    toggleFullscreen() {
        if (!document.fullscreenElement) {
            this.elements.dashboard.requestFullscreen().catch(err => {
                console.error('Error attempting to enable fullscreen:', err);
            });
        } else {
            document.exitFullscreen();
        }
    }

    /**
     * Refresh entire dashboard
     */
    refreshDashboard() {
        if (this.isLoading) return;

        // Add visual feedback
        if (this.elements.refreshBtn) {
            this.elements.refreshBtn.classList.add('loading');
        }

        this.loadDashboardData().then(() => {
            this.showNotification('Dashboard refreshed', 'success');
            this.announceToScreenReader('Dashboard data refreshed');
        }).catch(error => {
            this.showNotification('Failed to refresh dashboard', 'error');
        }).finally(() => {
            if (this.elements.refreshBtn) {
                this.elements.refreshBtn.classList.remove('loading');
            }
        });
    }

    /**
     * Setup touch interactions for mobile
     */
    setupTouchInteractions() {
        // Swipe navigation
        this.elements.dashboard.addEventListener('touchstart', (e) => {
            this.touchStartX = e.touches[0].clientX;
            this.touchStartY = e.touches[0].clientY;
            this.isSwipeGesture = false;
        }, { passive: true });

        this.elements.dashboard.addEventListener('touchmove', (e) => {
            if (!this.touchStartX || !this.touchStartY) return;

            const touchEndX = e.touches[0].clientX;
            const touchEndY = e.touches[0].clientY;
            const diffX = this.touchStartX - touchEndX;
            const diffY = this.touchStartY - touchEndY;

            // Detect horizontal swipe
            if (Math.abs(diffX) > Math.abs(diffY) && Math.abs(diffX) > 50) {
                this.isSwipeGesture = true;
                // Handle swipe navigation here if needed
            }
        }, { passive: true });

        // Pull to refresh
        let startY = 0;
        let pullDistance = 0;
        const pullThreshold = 100;

        document.addEventListener('touchstart', (e) => {
            startY = e.touches[0].clientY;
        }, { passive: true });

        document.addEventListener('touchmove', (e) => {
            if (window.scrollY === 0) {
                pullDistance = e.touches[0].clientY - startY;
                
                if (pullDistance > 0 && pullDistance < pullThreshold * 2) {
                    // Visual feedback for pull to refresh
                    this.updatePullToRefreshVisual(pullDistance / pullThreshold);
                }
            }
        }, { passive: true });

        document.addEventListener('touchend', () => {
            if (pullDistance > pullThreshold) {
                this.refreshDashboard();
            }
            
            this.resetPullToRefreshVisual();
            pullDistance = 0;
        }, { passive: true });

        console.log('👆 Touch interactions setup complete');
    }

    /**
     * Setup keyboard navigation
     */
    setupKeyboardNavigation() {
        document.addEventListener('keydown', (e) => {
            if (!this.keyboardNavigation) return;

            // Store last focused element for modal focus management
            if (e.target !== document.body) {
                this.lastFocusedElement = e.target;
            }

            switch (e.key) {
                case 'Escape':
                    this.closeModals();
                    break;
                case 'r':
                    if (e.ctrlKey || e.metaKey) {
                        e.preventDefault();
                        this.refreshDashboard();
                    }
                    break;
                case 'e':
                    if (e.ctrlKey || e.metaKey) {
                        e.preventDefault();
                        this.showExportModal();
                    }
                    break;
                case 'f':
                    if (e.ctrlKey || e.metaKey) {
                        e.preventDefault();
                        const searchInput = this.elements.tableSearch;
                        if (searchInput) {
                            searchInput.focus();
                            searchInput.select();
                        }
                    }
                    break;
            }
        });

        console.log('⌨️ Keyboard navigation setup complete');
    }

    /**
     * Handle window resize
     */
    handleResize() {
        // Debounced resize handler
        this.charts.forEach(chart => {
            if (chart && typeof chart.resize === 'function') {
                chart.resize();
            }
        });

        // Update responsive classes
        this.updateResponsiveClasses();
    }

    /**
     * Update responsive classes based on viewport size
     */
    updateResponsiveClasses() {
        const width = window.innerWidth;
        const dashboard = this.elements.dashboard;
        
        if (dashboard) {
            dashboard.classList.toggle('mobile', width < 768);
            dashboard.classList.toggle('tablet', width >= 768 && width < 1024);
            dashboard.classList.toggle('desktop', width >= 1024);
        }
    }

    /**
     * Show loading state
     */
    showLoading(show) {
        this.isLoading = show;
        
        if (this.elements.loadingOverlay) {
            this.elements.loadingOverlay.style.display = show ? 'flex' : 'none';
        }
        
        // Update dashboard state
        if (this.elements.dashboard) {
            this.elements.dashboard.classList.toggle('loading', show);
        }
    }

    /**
     * Show chart loading state
     */
    showChartLoading(loadingId, show) {
        const loadingElement = document.getElementById(loadingId);
        if (loadingElement) {
            loadingElement.style.display = show ? 'flex' : 'none';
        }
    }

    /**
     * Show notification to user
     */
    showNotification(message, type = 'info', duration = 4000) {
        // Create or get notification container
        let container = document.querySelector('.notification-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'notification-container';
            container.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 10002;
                max-width: 400px;
            `;
            document.body.appendChild(container);
        }

        // Create notification element
        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        notification.style.cssText = `
            background: ${this.getNotificationColor(type)};
            color: white;
            padding: 16px 20px;
            margin-bottom: 10px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            transform: translateX(100%);
            transition: transform 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
        `;

        // Add icon
        const icon = document.createElement('span');
        icon.className = `dashicons ${this.getNotificationIcon(type)}`;
        icon.style.fontSize = '18px';
        notification.appendChild(icon);

        // Add message
        const messageEl = document.createElement('span');
        messageEl.textContent = message;
        messageEl.style.flex = '1';
        notification.appendChild(messageEl);

        // Add close button
        const closeBtn = document.createElement('button');
        closeBtn.innerHTML = '<span class="dashicons dashicons-no"></span>';
        closeBtn.style.cssText = `
            background: none;
            border: none;
            color: white;
            cursor: pointer;
            padding: 4px;
            border-radius: 4px;
            opacity: 0.8;
        `;
        closeBtn.onclick = () => this.removeNotification(notification);
        notification.appendChild(closeBtn);

        container.appendChild(notification);

        // Animate in
        requestAnimationFrame(() => {
            notification.style.transform = 'translateX(0)';
        });

        // Auto-remove after duration
        if (duration > 0) {
            setTimeout(() => this.removeNotification(notification), duration);
        }

        // Announce to screen reader
        this.announceToScreenReader(`${type}: ${message}`);
    }

    /**
     * Remove notification with animation
     */
    removeNotification(notification) {
        notification.style.transform = 'translateX(100%)';
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 300);
    }

    /**
     * Get notification background color
     */
    getNotificationColor(type) {
        const colors = {
            success: this.options.chartColors.success,
            error: this.options.chartColors.danger,
            warning: this.options.chartColors.warning,
            info: this.options.chartColors.info
        };
        return colors[type] || colors.info;
    }

    /**
     * Get notification icon
     */
    getNotificationIcon(type) {
        const icons = {
            success: 'dashicons-yes-alt',
            error: 'dashicons-warning',
            warning: 'dashicons-info',
            info: 'dashicons-info'
        };
        return icons[type] || icons.info;
    }

    /**
     * Announce message to screen readers
     */
    announceToScreenReader(message) {
        if (this.announcer) {
            this.announcer.textContent = message;
            
            // Clear after announcement
            setTimeout(() => {
                this.announcer.textContent = '';
            }, 1000);
        }
    }

    /**
     * Update last update time
     */
    updateLastUpdateTime() {
        if (this.elements.lastUpdateTime) {
            this.elements.lastUpdateTime.textContent = new Date().toLocaleTimeString();
        }
    }

    /**
     * Make API request to server
     */
    async makeApiRequest(action, data = {}) {
        const startTime = performance.now();
        
        try {
            const response = await fetch(this.options.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: `convertybot_${action}`,
                    nonce: this.options.nonce,
                    ...data
                })
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const result = await response.json();
            
            const responseTime = performance.now() - startTime;
            this.measurePerformance(`api_${action}`, responseTime);
            
            return result;
        } catch (error) {
            const responseTime = performance.now() - startTime;
            this.measurePerformance(`api_${action}_error`, responseTime);
            
            throw error;
        }
    }

    /**
     * Track analytics event
     */
    trackEvent(eventName, properties = {}) {
        // Integrate with your analytics service (GA, Mixpanel, etc.)
        if (typeof gtag !== 'undefined') {
            gtag('event', eventName, {
                event_category: 'Analytics Dashboard',
                ...properties
            });
        }
        
        console.log('📊 Event tracked:', eventName, properties);
    }

    /**
     * Measure performance metric
     */
    measurePerformance(metric, value) {
        this.performanceMetrics[metric] = value;
        
        // Report to performance monitoring service if available
        if (typeof performance !== 'undefined' && performance.mark) {
            performance.mark(`analytics_${metric}`);
        }
    }

    /**
     * Get performance summary
     */
    getPerformanceMetrics() {
        return { ...this.performanceMetrics };
    }

    /**
     * Debounce function calls
     */
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    /**
     * Parse metric value from text
     */
    parseMetricValue(text) {
        const cleaned = text.replace(/[$,%]/g, '');
        return parseFloat(cleaned) || 0;
    }

    /**
     * Download file
     */
    downloadFile(url, filename) {
        const link = document.createElement('a');
        link.href = url;
        link.download = filename || 'analytics-report';
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    /**
     * Generate demo data for development
     */
    generateDemoData(days, min = 10, max = 100) {
        return Array.from({ length: days }, () => 
            Math.floor(Math.random() * (max - min) + min)
        );
    }

    /**
     * Generate chart data
     */
    async generateChartData(type, days) {
        // This would typically come from the API
        const labels = this.generateDateLabels(days);
        
        switch (type) {
            case 'revenue':
                return {
                    labels,
                    revenue: this.generateDemoData(days, 1000, 5000),
                    conversionRate: this.generateDemoData(days, 2, 8)
                };
            default:
                return { labels, values: this.generateDemoData(days) };
        }
    }

    /**
     * Generate date labels
     */
    generateDateLabels(days, startOffset = 0) {
        const labels = [];
        for (let i = days - 1; i >= 0; i--) {
            const date = new Date();
            date.setDate(date.getDate() - i - startOffset);
            labels.push(date.toISOString().split('T')[0]);
        }
        return labels;
    }

    /**
     * Get funnel data
     */
    getFunnelData() {
        return {
            labels: ['Sessions', 'Chat Started', 'Product Viewed', 'Added to Cart', 'Checkout', 'Purchase'],
            values: [1000, 750, 600, 400, 250, 180]
        };
    }

    /**
     * Get device breakdown data
     */
    getDeviceData() {
        return {
            labels: ['Mobile', 'Desktop', 'Tablet'],
            values: [62, 32, 6]
        };
    }

    /**
     * Generate heatmap data
     */
    generateHeatmapData() {
        const timeLabels = Array.from({ length: 24 }, (_, i) => `${i}:00`);
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        
        const dayDatasets = days.map((day, dayIndex) => ({
            label: day,
            data: Array.from({ length: 24 }, () => Math.floor(Math.random() * 100)),
            backgroundColor: `hsla(${dayIndex * 51}, 70%, 50%, 0.7)`
        }));

        return { timeLabels, dayDatasets };
    }

    /**
     * Generate mini chart data
     */
    generateMiniChartData(days) {
        return {
            labels: this.generateDateLabels(days),
            values: this.generateDemoData(days, 50, 150)
        };
    }

    /**
     * Cleanup resources
     */
    cleanup() {
        // Close WebSocket connection
        if (this.websocket) {
            this.websocket.close();
            this.websocket = null;
        }

        // Clear timers
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
            this.refreshTimer = null;
        }

        // Destroy charts
        this.charts.forEach(chart => {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        });
        this.charts.clear();

        // Remove screen reader announcer
        if (this.announcer && this.announcer.parentNode) {
            this.announcer.parentNode.removeChild(this.announcer);
        }

        console.log('🧹 Analytics dashboard cleanup complete');
    }

    /**
     * Static method to initialize dashboard
     */
    static init(options = {}) {
        return new AnalyticsDashboard(options);
    }
}

// Export to global namespace
window.ConvertyBotAnalytics.Dashboard = AnalyticsDashboard;

// Auto-initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    // Check if we're on the analytics page
    if (document.querySelector('.convertybot-analytics-redesigned')) {
        // Initialize with WordPress AJAX settings if available
        const options = {
            apiEndpoint: window.ajaxurl,
            nonce: window.convertyBotAdmin?.nonce || '',
            dateRange: new URLSearchParams(window.location.search).get('range') || '30'
        };

        window.ConvertyBotAnalytics.dashboardInstance = AnalyticsDashboard.init(options);
    }
});

// Expose utilities
window.ConvertyBotAnalytics.utils = {
    debounce: (func, wait) => {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    },
    
    formatCurrency: (value) => {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD'
        }).format(value);
    },
    
    formatPercentage: (value) => {
        return new Intl.NumberFormat('en-US', {
            style: 'percent',
            minimumFractionDigits: 1,
            maximumFractionDigits: 1
        }).format(value / 100);
    }
};

console.log('🚀 ConvertyBot Analytics Dashboard JavaScript loaded');