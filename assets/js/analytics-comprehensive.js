/**
 * Comprehensive Analytics Dashboard JavaScript
 * Features: Real-time data visualization, Interactive charts, Export functionality,
 * WebSocket connections, Touch interactions, and accessibility support
 */

class ComprehensiveAnalyticsDashboard {
    constructor() {
        this.config = {
            apiEndpoint: window.convertyBotFrontend?.analyticsUrl || window.ajaxurl,
            nonce: window.convertyBotFrontend?.nonce || '',
            refreshInterval: 30000, // 30 seconds
            chartColors: {
                primary: '#007cba',
                secondary: '#005a87',
                success: '#28a745',
                warning: '#ffc107',
                danger: '#dc3545',
                info: '#17a2b8',
                light: '#f8f9fa',
                dark: '#333333'
            },
            realTimeEnabled: true,
            websocketUrl: window.convertyBotFrontend?.websocketUrl || null
        };

        this.charts = {};
        this.websocket = null;
        this.refreshTimer = null;
        this.currentTab = 'overview';
        this.dateRange = '30';
        this.comparisonRange = 'previous_period';
        this.dashboardData = {};
        this.isExporting = false;

        // Accessibility and interaction handlers
        this.touchStartX = 0;
        this.touchStartY = 0;
        this.keyboardNavigation = true;

        this.init();
    }

    /**
     * Initialize the dashboard
     */
    init() {
        this.setupEventListeners();
        this.initializeCharts();
        this.loadDashboardData();
        this.setupRealTimeUpdates();
        this.setupKeyboardNavigation();
        this.setupTouchInteractions();
        this.setupAccessibilityFeatures();

        console.log('Comprehensive Analytics Dashboard initialized');
    }

    /**
     * Setup event listeners for all interactive elements
     */
    setupEventListeners() {
        const $ = jQuery;

        // Date range and comparison selectors
        $('#date-range').on('change', (e) => {
            this.dateRange = e.target.value;
            this.updateDashboard();
        });

        $('#comparison').on('change', (e) => {
            this.comparisonRange = e.target.value;
            this.updateDashboard();
        });

        // Header action buttons
        $('#refresh-dashboard').on('click', () => this.refreshDashboard());
        $('#export-dashboard').on('click', () => this.showExportModal());
        $('#customize-dashboard').on('click', () => this.showCustomizeModal());
        $('#toggle-real-time').on('click', (e) => this.toggleRealTime(e.target));

        // Tab navigation
        $('.tab-button').on('click', (e) => {
            const tabId = e.target.getAttribute('data-tab');
            this.switchTab(tabId);
        });

        // Chart metric selector
        $('#trend-metric').on('change', (e) => {
            this.updateTrendChart(e.target.value);
        });

        // Heatmap page selector
        $('#heatmap-page').on('change', (e) => {
            this.updateHeatmap(e.target.value);
        });

        // Modal handling
        $('.modal-close, .modal-cancel').on('click', () => this.closeModals());
        $('.modal-overlay').on('click', () => this.closeModals());

        // Export functionality
        $('.export-generate').on('click', () => this.generateExport());
        $('.save-layout').on('click', () => this.saveDashboardLayout());

        // Widget menu handling
        $('.widget-menu').on('click', (e) => this.showWidgetMenu(e.target));

        // Metric card clicks for drill-down
        $('.metric-card').on('click', (e) => this.handleMetricCardClick(e.currentTarget));

        // Window resize handler
        $(window).on('resize', _.debounce(() => {
            this.handleResize();
        }, 250));

        // Prevent modal close on content click
        $('.modal-content').on('click', (e) => e.stopPropagation());

        console.log('Event listeners setup complete');
    }

    /**
     * Initialize all charts with Chart.js
     */
    initializeCharts() {
        // Set global Chart.js defaults
        Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        Chart.defaults.font.size = 12;
        Chart.defaults.color = '#6c757d';
        Chart.defaults.plugins.legend.display = false;

        // Initialize trend charts in metric cards
        this.initializeMetricTrendCharts();

        // Initialize main dashboard charts
        this.initializeFunnelChart();
        this.initializePerformanceTrendChart();
        this.initializeConversationCategoriesChart();
        this.initializeAILearningChart();
        this.initializeRevenueAttributionChart();
        this.initializeSalesVelocityChart();
        this.initializeCouponPerformanceChart();
        this.initializeCustomerSegmentationChart();
        this.initializeCLVChart();
        this.initializeProductMatrixChart();
        this.initializeCategoryPerformanceChart();
        this.initializeBehavioralPatternsChart();
        this.initializeForecastChart();

        console.log('Charts initialization complete');
    }

    /**
     * Initialize trend charts for metric cards
     */
    initializeMetricTrendCharts() {
        const trendCharts = [
            'revenue-trend-chart',
            'conversations-trend-chart',
            'conversion-trend-chart',
            'satisfaction-trend-chart',
            'ai-performance-chart',
            'engagement-trend-chart'
        ];

        trendCharts.forEach(chartId => {
            const canvas = document.getElementById(chartId);
            if (canvas) {
                this.charts[chartId] = new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: this.generateDateLabels(7),
                        datasets: [{
                            data: this.generateDemoData(7),
                            borderColor: this.config.chartColors.primary,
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
                        },
                        interaction: { intersect: false },
                        elements: {
                            point: { radius: 0 }
                        }
                    }
                });
            }
        });
    }

    /**
     * Initialize conversion funnel chart
     */
    initializeFunnelChart() {
        const canvas = document.getElementById('funnel-chart');
        if (!canvas) return;

        this.charts['funnel-chart'] = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: ['Sessions', 'Chat Started', 'Product Viewed', 'Added to Cart', 'Checkout', 'Purchase'],
                datasets: [{
                    label: 'Count',
                    data: [1000, 750, 600, 400, 250, 180],
                    backgroundColor: [
                        this.config.chartColors.primary,
                        '#1e88e5',
                        '#43a047',
                        '#fb8c00',
                        '#8e24aa',
                        '#e53935'
                    ],
                    borderRadius: 6,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: { display: false },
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
                        grid: { display: false }
                    },
                    y: {
                        grid: { display: false }
                    }
                },
                animation: {
                    duration: 1000,
                    easing: 'easeOutQuart'
                }
            }
        });
    }

    /**
     * Initialize performance trend chart
     */
    initializePerformanceTrendChart() {
        const canvas = document.getElementById('performance-trend-chart');
        if (!canvas) return;

        this.charts['performance-trend-chart'] = new Chart(canvas, {
            type: 'line',
            data: {
                labels: this.generateDateLabels(30),
                datasets: [{
                    label: 'Revenue',
                    data: this.generateDemoData(30, 1000, 5000),
                    borderColor: this.config.chartColors.success,
                    backgroundColor: this.config.chartColors.success + '20',
                    fill: true,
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
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                        titleColor: 'white',
                        bodyColor: 'white',
                        borderColor: this.config.chartColors.primary,
                        borderWidth: 1,
                        displayColors: false,
                        callbacks: {
                            title: (context) => {
                                const date = new Date(context[0].label);
                                return date.toLocaleDateString();
                            },
                            label: (context) => {
                                return `$${context.raw.toLocaleString()}`;
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => `$${value.toLocaleString()}`
                        }
                    }
                },
                animation: {
                    duration: 1000,
                    easing: 'easeOutQuart'
                }
            }
        });
    }

    /**
     * Initialize conversation categories chart
     */
    initializeConversationCategoriesChart() {
        const canvas = document.getElementById('conversation-categories-chart');
        if (!canvas) return;

        this.charts['conversation-categories-chart'] = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: ['Product Inquiry', 'Support Request', 'Order Status', 'General Chat'],
                datasets: [{
                    data: [42, 28, 18, 12],
                    backgroundColor: [
                        this.config.chartColors.primary,
                        this.config.chartColors.success,
                        this.config.chartColors.warning,
                        this.config.chartColors.danger
                    ],
                    borderWidth: 0,
                    cutout: '60%'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (context) => {
                                return `${context.label}: ${context.parsed}%`;
                            }
                        }
                    }
                },
                animation: {
                    animateRotate: true,
                    duration: 1000
                }
            }
        });
    }

    /**
     * Initialize AI learning progress chart
     */
    initializeAILearningChart() {
        const canvas = document.getElementById('ai-learning-chart');
        if (!canvas) return;

        this.charts['ai-learning-chart'] = new Chart(canvas, {
            type: 'line',
            data: {
                labels: this.generateDateLabels(14),
                datasets: [{
                    label: 'Accuracy',
                    data: this.generateLearningData(14),
                    borderColor: '#667eea',
                    backgroundColor: '#667eea20',
                    fill: true,
                    tension: 0.4,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#667eea',
                    pointBorderColor: 'white',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: false,
                        min: 75,
                        max: 95,
                        ticks: {
                            callback: (value) => `${value}%`
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (context) => `Accuracy: ${context.parsed.y}%`
                        }
                    }
                },
                animation: {
                    duration: 1500,
                    easing: 'easeOutQuart'
                }
            }
        });
    }

    /**
     * Initialize revenue attribution chart
     */
    initializeRevenueAttributionChart() {
        const canvas = document.getElementById('revenue-attribution-chart');
        if (!canvas) return;

        this.charts['revenue-attribution-chart'] = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: ['Direct', 'Assisted', 'Influenced'],
                datasets: [{
                    data: [47230, 18450, 7320],
                    backgroundColor: [
                        this.config.chartColors.success,
                        this.config.chartColors.info,
                        this.config.chartColors.warning
                    ],
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (context) => `$${context.raw.toLocaleString()}`
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => `$${(value / 1000).toFixed(0)}K`
                        }
                    }
                },
                animation: {
                    duration: 1000,
                    easing: 'easeOutBounce'
                }
            }
        });
    }

    /**
     * Initialize sales velocity chart
     */
    initializeSalesVelocityChart() {
        const canvas = document.getElementById('sales-velocity-chart');
        if (!canvas) return;

        this.charts['sales-velocity-chart'] = new Chart(canvas, {
            type: 'line',
            data: {
                labels: this.generateDateLabels(7),
                datasets: [{
                    label: 'Sales Cycle (days)',
                    data: [5.2, 4.8, 4.5, 4.2, 3.9, 4.1, 4.2],
                    borderColor: this.config.chartColors.primary,
                    backgroundColor: this.config.chartColors.primary + '20',
                    fill: true,
                    tension: 0.4,
                    yAxisID: 'y'
                }, {
                    label: 'Win Rate (%)',
                    data: [68, 70, 71, 73, 75, 74, 73],
                    borderColor: this.config.chartColors.success,
                    backgroundColor: 'transparent',
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index'
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Days'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Win Rate (%)'
                        },
                        grid: {
                            drawOnChartArea: false
                        }
                    }
                }
            }
        });
    }

    /**
     * Initialize coupon performance chart
     */
    initializeCouponPerformanceChart() {
        const canvas = document.getElementById('coupon-performance-chart');
        if (!canvas) return;

        this.charts['coupon-performance-chart'] = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: this.generateDateLabels(30),
                datasets: [{
                    label: 'Generated',
                    data: this.generateDemoData(30, 20, 80),
                    backgroundColor: this.config.chartColors.info + '80'
                }, {
                    label: 'Used',
                    data: this.generateDemoData(30, 15, 60),
                    backgroundColor: this.config.chartColors.success + '80'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        stacked: false
                    },
                    y: {
                        stacked: false,
                        beginAtZero: true
                    }
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                }
            }
        });
    }

    /**
     * Initialize customer segmentation chart
     */
    initializeCustomerSegmentationChart() {
        const canvas = document.getElementById('customer-segmentation-chart');
        if (!canvas) return;

        this.charts['customer-segmentation-chart'] = new Chart(canvas, {
            type: 'radar',
            data: {
                labels: ['New Customers', 'Regular Buyers', 'VIP Customers', 'At-Risk', 'Churned'],
                datasets: [{
                    label: 'Customer Distribution',
                    data: [25, 35, 15, 18, 7],
                    borderColor: this.config.chartColors.primary,
                    backgroundColor: this.config.chartColors.primary + '30',
                    pointBackgroundColor: this.config.chartColors.primary,
                    pointBorderColor: 'white',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    r: {
                        beginAtZero: true,
                        max: 40,
                        ticks: {
                            stepSize: 10
                        }
                    }
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    }

    /**
     * Initialize CLV distribution chart
     */
    initializeCLVChart() {
        const canvas = document.getElementById('clv-distribution-chart');
        if (!canvas) return;

        this.charts['clv-distribution-chart'] = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: ['$0-50', '$50-100', '$100-200', '$200-500', '$500+'],
                datasets: [{
                    data: [120, 245, 180, 95, 45],
                    backgroundColor: [
                        '#e3f2fd',
                        '#bbdefb',
                        '#64b5f6',
                        '#1976d2',
                        '#0d47a1'
                    ],
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Customers'
                        }
                    }
                }
            }
        });
    }

    /**
     * Initialize product performance matrix chart
     */
    initializeProductMatrixChart() {
        const canvas = document.getElementById('product-matrix-chart');
        if (!canvas) return;

        this.charts['product-matrix-chart'] = new Chart(canvas, {
            type: 'scatter',
            data: {
                datasets: [{
                    label: 'Products',
                    data: this.generateMatrixData(20),
                    backgroundColor: this.config.chartColors.primary + '60',
                    borderColor: this.config.chartColors.primary,
                    borderWidth: 2,
                    pointRadius: 8,
                    pointHoverRadius: 10
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Conversion Rate (%)'
                        },
                        min: 0,
                        max: 10
                    },
                    y: {
                        title: {
                            display: true,
                            text: 'Revenue ($)'
                        },
                        min: 0,
                        max: 10000
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (context) => {
                                return `Conversion: ${context.parsed.x}%, Revenue: $${context.parsed.y}`;
                            }
                        }
                    }
                }
            }
        });
    }

    /**
     * Initialize category performance chart
     */
    initializeCategoryPerformanceChart() {
        const canvas = document.getElementById('category-performance-chart');
        if (!canvas) return;

        this.charts['category-performance-chart'] = new Chart(canvas, {
            type: 'horizontalBar',
            data: {
                labels: ['Electronics', 'Clothing', 'Home & Garden', 'Sports', 'Beauty'],
                datasets: [{
                    data: [23450, 18230, 12890, 9650, 7420],
                    backgroundColor: [
                        this.config.chartColors.primary,
                        this.config.chartColors.success,
                        this.config.chartColors.info,
                        this.config.chartColors.warning,
                        this.config.chartColors.danger
                    ],
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => `$${(value / 1000).toFixed(0)}K`
                        }
                    }
                }
            }
        });
    }

    /**
     * Initialize behavioral patterns chart
     */
    initializeBehavioralPatternsChart() {
        const canvas = document.getElementById('behavioral-patterns-chart');
        if (!canvas) return;

        this.charts['behavioral-patterns-chart'] = new Chart(canvas, {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Desktop',
                    data: [45, 52, 48, 61, 55, 39, 34],
                    borderColor: this.config.chartColors.primary,
                    backgroundColor: 'transparent'
                }, {
                    label: 'Mobile',
                    data: [55, 48, 52, 39, 45, 61, 66],
                    borderColor: this.config.chartColors.success,
                    backgroundColor: 'transparent'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        ticks: {
                            callback: (value) => `${value}%`
                        }
                    }
                }
            }
        });
    }

    /**
     * Initialize forecast chart
     */
    initializeForecastChart() {
        const canvas = document.getElementById('forecast-chart');
        if (!canvas) return;

        const historicalData = this.generateDemoData(30, 1000, 3000);
        const forecastData = this.generateForecastData(30, historicalData[historicalData.length - 1]);

        this.charts['forecast-chart'] = new Chart(canvas, {
            type: 'line',
            data: {
                labels: [...this.generateDateLabels(30), ...this.generateDateLabels(30, 30)],
                datasets: [{
                    label: 'Historical',
                    data: [...historicalData, ...Array(30).fill(null)],
                    borderColor: this.config.chartColors.primary,
                    backgroundColor: this.config.chartColors.primary + '20',
                    fill: true
                }, {
                    label: 'Forecast',
                    data: [...Array(29).fill(null), historicalData[historicalData.length - 1], ...forecastData],
                    borderColor: this.config.chartColors.warning,
                    backgroundColor: 'transparent',
                    borderDash: [5, 5]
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
                    legend: {
                        display: true,
                        position: 'top'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => `$${value.toLocaleString()}`
                        }
                    }
                }
            }
        });
    }

    /**
     * Load dashboard data from server
     */
    async loadDashboardData() {
        try {
            const response = await this.makeApiRequest('get_dashboard_data', {
                date_range: this.dateRange,
                comparison_range: this.comparisonRange
            });

            if (response.success) {
                this.dashboardData = response.data;
                this.updateDashboardMetrics();
                this.updateChartData();
                this.updateLastUpdateTime();
            } else {
                console.error('Failed to load dashboard data:', response.message);
                this.showNotification('Failed to load dashboard data', 'error');
            }
        } catch (error) {
            console.error('Error loading dashboard data:', error);
            this.showNotification('Error loading dashboard data', 'error');
        }
    }

    /**
     * Update dashboard with new data
     */
    updateDashboard() {
        this.showLoading(true);
        this.loadDashboardData().finally(() => {
            this.showLoading(false);
        });
    }

    /**
     * Refresh dashboard data
     */
    refreshDashboard() {
        const refreshButton = document.getElementById('refresh-dashboard');
        refreshButton.classList.add('loading');
        
        this.updateDashboard();
        
        setTimeout(() => {
            refreshButton.classList.remove('loading');
            this.showNotification('Dashboard refreshed successfully', 'success');
        }, 1000);
    }

    /**
     * Setup real-time updates
     */
    setupRealTimeUpdates() {
        if (!this.config.realTimeEnabled) return;

        // Setup WebSocket connection if available
        if (this.config.websocketUrl) {
            this.setupWebSocket();
        } else {
            // Fallback to polling
            this.setupPolling();
        }
    }

    /**
     * Setup WebSocket connection for real-time updates
     */
    setupWebSocket() {
        try {
            this.websocket = new WebSocket(this.config.websocketUrl);

            this.websocket.onopen = () => {
                console.log('WebSocket connection established');
                this.updateRealTimeStatus(true);
            };

            this.websocket.onmessage = (event) => {
                const data = JSON.parse(event.data);
                this.handleRealTimeUpdate(data);
            };

            this.websocket.onclose = () => {
                console.log('WebSocket connection closed');
                this.updateRealTimeStatus(false);
                // Attempt to reconnect after 5 seconds
                setTimeout(() => this.setupWebSocket(), 5000);
            };

            this.websocket.onerror = (error) => {
                console.error('WebSocket error:', error);
                this.updateRealTimeStatus(false);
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
            this.updateRealTimeMetrics();
        }, this.config.refreshInterval);

        console.log('Polling setup complete');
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
                this.addActivityItem(data.activity);
                break;
            case 'chart_update':
                this.updateChartWithNewData(data.chartId, data.data);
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
     * Toggle real-time updates
     */
    toggleRealTime(button) {
        const isEnabled = button.getAttribute('data-enabled') === 'true';
        const newState = !isEnabled;

        button.setAttribute('data-enabled', newState.toString());
        button.querySelector('.toggle-text').textContent = newState ? 'Real-time ON' : 'Real-time OFF';

        this.config.realTimeEnabled = newState;

        if (newState) {
            this.setupRealTimeUpdates();
            this.updateRealTimeStatus(true);
        } else {
            if (this.websocket) {
                this.websocket.close();
            }
            if (this.refreshTimer) {
                clearInterval(this.refreshTimer);
            }
            this.updateRealTimeStatus(false);
        }
    }

    /**
     * Update real-time status indicator
     */
    updateRealTimeStatus(isActive) {
        const statusDot = document.querySelector('.status-dot');
        const statusText = document.querySelector('.status-text');

        if (statusDot && statusText) {
            if (isActive) {
                statusDot.classList.add('active');
                statusText.textContent = 'Live data updating';
            } else {
                statusDot.classList.remove('active');
                statusText.textContent = 'Real-time disconnected';
            }
        }
    }

    /**
     * Switch between dashboard tabs
     */
    switchTab(tabId) {
        // Remove active class from all tabs and content
        document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));

        // Add active class to selected tab and content
        document.querySelector(`[data-tab="${tabId}"]`).classList.add('active');
        document.getElementById(`${tabId}-tab`).classList.add('active');

        this.currentTab = tabId;

        // Update charts in the active tab
        setTimeout(() => {
            this.updateChartsInTab(tabId);
        }, 100);

        // Track tab switch analytics
        if (window.aiTrack) {
            window.aiTrack('dashboard_tab_switch', { tab: tabId });
        }
    }

    /**
     * Update charts when tab becomes active
     */
    updateChartsInTab(tabId) {
        const tabCharts = {
            'overview': ['funnel-chart', 'performance-trend-chart'],
            'chatbot-performance': ['conversation-categories-chart', 'ai-learning-chart'],
            'sales-analytics': ['revenue-attribution-chart', 'sales-velocity-chart', 'coupon-performance-chart'],
            'customer-insights': ['customer-segmentation-chart', 'clv-distribution-chart'],
            'product-analytics': ['product-matrix-chart', 'category-performance-chart'],
            'engagement': ['behavioral-patterns-chart'],
            'advanced': ['forecast-chart']
        };

        const chartsToUpdate = tabCharts[tabId] || [];
        chartsToUpdate.forEach(chartId => {
            if (this.charts[chartId]) {
                this.charts[chartId].resize();
                this.charts[chartId].update();
            }
        });
    }

    /**
     * Show export modal
     */
    showExportModal() {
        const modal = document.getElementById('export-modal');
        modal.style.display = 'block';
        
        // Focus on first input for accessibility
        const firstInput = modal.querySelector('input[type="radio"]:checked');
        if (firstInput) firstInput.focus();
    }

    /**
     * Show customize modal
     */
    showCustomizeModal() {
        const modal = document.getElementById('customize-modal');
        modal.style.display = 'block';
        this.loadAvailableWidgets();
    }

    /**
     * Close all modals
     */
    closeModals() {
        document.querySelectorAll('.analytics-modal').forEach(modal => {
            modal.style.display = 'none';
        });
    }

    /**
     * Generate export report
     */
    async generateExport() {
        if (this.isExporting) return;

        this.isExporting = true;
        const exportButton = document.querySelector('.export-generate');
        const originalText = exportButton.textContent;
        exportButton.textContent = 'Generating...';
        exportButton.disabled = true;

        try {
            const exportOptions = this.getExportOptions();
            const response = await this.makeApiRequest('export_dashboard', exportOptions);

            if (response.success) {
                // Download the generated file
                this.downloadFile(response.data.download_url, response.data.filename);
                this.showNotification('Export generated successfully', 'success');
                this.closeModals();
            } else {
                this.showNotification('Failed to generate export', 'error');
            }
        } catch (error) {
            console.error('Export error:', error);
            this.showNotification('Error generating export', 'error');
        } finally {
            this.isExporting = false;
            exportButton.textContent = originalText;
            exportButton.disabled = false;
        }
    }

    /**
     * Get export options from form
     */
    getExportOptions() {
        const form = document.getElementById('export-modal');
        const formData = new FormData(form);
        
        return {
            format: formData.get('export_format'),
            sections: {
                summary: formData.get('include_summary') === 'on',
                performance: formData.get('include_performance') === 'on',
                sales: formData.get('include_sales') === 'on',
                customers: formData.get('include_customers') === 'on',
                products: formData.get('include_products') === 'on',
                engagement: formData.get('include_engagement') === 'on'
            },
            date_range: formData.get('export_range') || this.dateRange
        };
    }

    /**
     * Download generated file
     */
    downloadFile(url, filename) {
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    /**
     * Setup keyboard navigation
     */
    setupKeyboardNavigation() {
        document.addEventListener('keydown', (e) => {
            if (!this.keyboardNavigation) return;

            switch (e.key) {
                case 'Tab':
                    // Let browser handle tab navigation
                    break;
                case 'Escape':
                    this.closeModals();
                    break;
                case 'ArrowLeft':
                case 'ArrowRight':
                    if (e.target.classList.contains('tab-button')) {
                        this.handleTabNavigation(e);
                    }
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
            }
        });
    }

    /**
     * Handle tab navigation with arrow keys
     */
    handleTabNavigation(e) {
        e.preventDefault();
        const tabs = document.querySelectorAll('.tab-button');
        const currentIndex = Array.from(tabs).indexOf(e.target);
        
        let nextIndex;
        if (e.key === 'ArrowLeft') {
            nextIndex = currentIndex > 0 ? currentIndex - 1 : tabs.length - 1;
        } else {
            nextIndex = currentIndex < tabs.length - 1 ? currentIndex + 1 : 0;
        }
        
        const nextTab = tabs[nextIndex];
        nextTab.focus();
        this.switchTab(nextTab.getAttribute('data-tab'));
    }

    /**
     * Setup touch interactions for mobile
     */
    setupTouchInteractions() {
        // Swipe navigation between tabs
        const tabNavigation = document.querySelector('.tab-navigation');
        if (tabNavigation) {
            tabNavigation.addEventListener('touchstart', (e) => {
                this.touchStartX = e.touches[0].clientX;
                this.touchStartY = e.touches[0].clientY;
            });

            tabNavigation.addEventListener('touchmove', (e) => {
                if (!this.touchStartX || !this.touchStartY) return;

                const touchEndX = e.touches[0].clientX;
                const touchEndY = e.touches[0].clientY;

                const diffX = this.touchStartX - touchEndX;
                const diffY = this.touchStartY - touchEndY;

                if (Math.abs(diffX) > Math.abs(diffY) && Math.abs(diffX) > 50) {
                    const tabs = document.querySelectorAll('.tab-button');
                    const currentTab = document.querySelector('.tab-button.active');
                    const currentIndex = Array.from(tabs).indexOf(currentTab);

                    if (diffX > 0 && currentIndex < tabs.length - 1) {
                        // Swipe left - next tab
                        this.switchTab(tabs[currentIndex + 1].getAttribute('data-tab'));
                    } else if (diffX < 0 && currentIndex > 0) {
                        // Swipe right - previous tab
                        this.switchTab(tabs[currentIndex - 1].getAttribute('data-tab'));
                    }

                    this.touchStartX = null;
                    this.touchStartY = null;
                }
            });
        }

        // Pull to refresh functionality
        let startY = 0;
        let pullDistance = 0;
        const pullThreshold = 100;

        document.addEventListener('touchstart', (e) => {
            startY = e.touches[0].clientY;
        });

        document.addEventListener('touchmove', (e) => {
            if (window.scrollY === 0) {
                pullDistance = e.touches[0].clientY - startY;
                
                if (pullDistance > 0 && pullDistance < pullThreshold * 2) {
                    // Visual feedback for pull to refresh
                    const statusBar = document.querySelector('.real-time-status-bar');
                    if (statusBar) {
                        const opacity = Math.min(pullDistance / pullThreshold, 1);
                        statusBar.style.transform = `translateY(${pullDistance * 0.5}px)`;
                        statusBar.style.opacity = opacity;
                    }
                }
            }
        });

        document.addEventListener('touchend', () => {
            if (pullDistance > pullThreshold) {
                this.refreshDashboard();
            }
            
            // Reset visual feedback
            const statusBar = document.querySelector('.real-time-status-bar');
            if (statusBar) {
                statusBar.style.transform = '';
                statusBar.style.opacity = '';
            }
            
            pullDistance = 0;
        });
    }

    /**
     * Setup accessibility features
     */
    setupAccessibilityFeatures() {
        // Add ARIA labels and descriptions
        this.addAriaLabels();
        
        // Announce changes to screen readers
        this.setupScreenReaderAnnouncements();
        
        // High contrast mode support
        this.checkHighContrastMode();
        
        // Reduced motion support
        this.checkReducedMotion();
    }

    /**
     * Add ARIA labels for accessibility
     */
    addAriaLabels() {
        // Tab navigation
        document.querySelectorAll('.tab-button').forEach((tab, index) => {
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', tab.classList.contains('active'));
            tab.setAttribute('tabindex', tab.classList.contains('active') ? '0' : '-1');
        });

        // Charts
        document.querySelectorAll('canvas').forEach(canvas => {
            if (!canvas.getAttribute('aria-label')) {
                const chartTitle = canvas.closest('.dashboard-widget')?.querySelector('h3')?.textContent;
                if (chartTitle) {
                    canvas.setAttribute('aria-label', `Chart: ${chartTitle}`);
                    canvas.setAttribute('role', 'img');
                }
            }
        });

        // Metric cards
        document.querySelectorAll('.metric-card').forEach(card => {
            const label = card.querySelector('.metric-label')?.textContent;
            const value = card.querySelector('.metric-value')?.textContent;
            if (label && value) {
                card.setAttribute('aria-label', `${label}: ${value}`);
                card.setAttribute('role', 'button');
                card.setAttribute('tabindex', '0');
            }
        });
    }

    /**
     * Setup screen reader announcements
     */
    setupScreenReaderAnnouncements() {
        // Create announcement element
        const announcer = document.createElement('div');
        announcer.setAttribute('aria-live', 'polite');
        announcer.setAttribute('aria-atomic', 'true');
        announcer.style.position = 'absolute';
        announcer.style.left = '-10000px';
        announcer.style.width = '1px';
        announcer.style.height = '1px';
        announcer.style.overflow = 'hidden';
        document.body.appendChild(announcer);

        this.screenReaderAnnouncer = announcer;
    }

    /**
     * Announce message to screen readers
     */
    announceToScreenReader(message) {
        if (this.screenReaderAnnouncer) {
            this.screenReaderAnnouncer.textContent = message;
            
            // Clear after announcement
            setTimeout(() => {
                this.screenReaderAnnouncer.textContent = '';
            }, 1000);
        }
    }

    /**
     * Check for high contrast mode
     */
    checkHighContrastMode() {
        if (window.matchMedia('(prefers-contrast: high)').matches) {
            document.body.classList.add('high-contrast');
        }
    }

    /**
     * Check for reduced motion preference
     */
    checkReducedMotion() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.body.classList.add('reduced-motion');
            
            // Disable chart animations
            Chart.defaults.animation = false;
        }
    }

    /**
     * Handle window resize
     */
    handleResize() {
        // Update all charts
        Object.values(this.charts).forEach(chart => {
            if (chart && typeof chart.resize === 'function') {
                chart.resize();
            }
        });

        // Update heatmap if visible
        if (this.currentTab === 'engagement') {
            this.updateHeatmap();
        }
    }

    /**
     * Handle metric card clicks for drill-down
     */
    handleMetricCardClick(card) {
        const metricType = card.getAttribute('data-metric');
        if (metricType) {
            this.showMetricDrillDown(metricType);
        }
    }

    /**
     * Show metric drill-down details
     */
    showMetricDrillDown(metricType) {
        // This would typically show a modal with detailed breakdown
        console.log('Showing drill-down for:', metricType);
        
        if (window.aiTrack) {
            window.aiTrack('metric_drill_down', { metric: metricType });
        }
    }

    /**
     * Update metric values with new data
     */
    updateMetricValues(metrics) {
        Object.entries(metrics).forEach(([key, value]) => {
            const element = document.querySelector(`[data-metric="${key}"] .metric-value`);
            if (element) {
                this.animateValue(element, element.textContent, value);
            }
        });
    }

    /**
     * Animate value changes
     */
    animateValue(element, startValue, endValue) {
        const start = parseFloat(startValue.replace(/[^\d.-]/g, ''));
        const end = parseFloat(endValue.toString().replace(/[^\d.-]/g, ''));
        const duration = 1000;
        const startTime = Date.now();

        const updateValue = () => {
            const elapsed = Date.now() - startTime;
            const progress = Math.min(elapsed / duration, 1);
            
            const current = start + (end - start) * this.easeOutQuart(progress);
            
            // Format value based on original format
            if (startValue.includes('$')) {
                element.textContent = '$' + Math.round(current).toLocaleString();
            } else if (startValue.includes('%')) {
                element.textContent = current.toFixed(1) + '%';
            } else {
                element.textContent = Math.round(current).toLocaleString();
            }

            if (progress < 1) {
                requestAnimationFrame(updateValue);
            }
        };

        requestAnimationFrame(updateValue);
    }

    /**
     * Easing function for animations
     */
    easeOutQuart(t) {
        return 1 - (--t) * t * t * t;
    }

    /**
     * Update last update time
     */
    updateLastUpdateTime() {
        const timeElement = document.getElementById('last-update-time');
        if (timeElement) {
            timeElement.textContent = new Date().toLocaleTimeString();
        }
    }

    /**
     * Show loading state
     */
    showLoading(show) {
        const dashboard = document.querySelector('.convertybot-comprehensive-analytics');
        if (dashboard) {
            if (show) {
                dashboard.classList.add('loading');
            } else {
                dashboard.classList.remove('loading');
            }
        }
    }

    /**
     * Show notification to user
     */
    showNotification(message, type = 'info') {
        // Create notification element if it doesn't exist
        let notification = document.querySelector('.analytics-notification');
        if (!notification) {
            notification = document.createElement('div');
            notification.className = 'analytics-notification';
            document.body.appendChild(notification);
        }

        notification.textContent = message;
        notification.className = `analytics-notification ${type} show`;

        // Auto-hide after 3 seconds
        setTimeout(() => {
            notification.classList.remove('show');
        }, 3000);

        // Announce to screen readers
        this.announceToScreenReader(message);
    }

    /**
     * Make API request to server
     */
    async makeApiRequest(action, data = {}) {
        const response = await fetch(this.config.apiEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
                action: `convertybot_${action}`,
                nonce: this.config.nonce,
                ...data
            })
        });

        return await response.json();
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
     * Generate date labels
     */
    generateDateLabels(days, startOffset = 0) {
        const labels = [];
        for (let i = days - 1; i >= 0; i--) {
            const date = new Date();
            date.setDate(date.getDate() - i - startOffset);
            labels.push(date.toLocaleDateString());
        }
        return labels;
    }

    /**
     * Generate AI learning data with upward trend
     */
    generateLearningData(days) {
        const data = [];
        let current = 80;
        
        for (let i = 0; i < days; i++) {
            current += (Math.random() - 0.3) * 2; // Slight upward bias
            current = Math.max(75, Math.min(95, current)); // Clamp between 75-95
            data.push(Math.round(current * 10) / 10);
        }
        
        return data;
    }

    /**
     * Generate forecast data
     */
    generateForecastData(days, startValue) {
        const data = [];
        let current = startValue;
        const trend = 1.02; // 2% growth trend
        
        for (let i = 0; i < days; i++) {
            current *= trend * (0.9 + Math.random() * 0.2); // Add some randomness
            data.push(Math.round(current));
        }
        
        return data;
    }

    /**
     * Generate matrix data for scatter plot
     */
    generateMatrixData(count) {
        return Array.from({ length: count }, () => ({
            x: Math.random() * 10,
            y: Math.random() * 10000
        }));
    }

    /**
     * Clean up resources
     */
    destroy() {
        // Close WebSocket connection
        if (this.websocket) {
            this.websocket.close();
        }

        // Clear timers
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
        }

        // Destroy charts
        Object.values(this.charts).forEach(chart => {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        });

        // Remove event listeners
        document.removeEventListener('keydown', this.handleKeydown);
        window.removeEventListener('resize', this.handleResize);

        console.log('Analytics dashboard destroyed');
    }
}

// Utility function for debouncing
function debounce(func, wait) {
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

// Export for global access
window.ComprehensiveAnalyticsDashboard = ComprehensiveAnalyticsDashboard;