jQuery(document).ready(function($) {
    // Initialize the enhanced analytics dashboard
    const dashboard = new EnhancedAnalyticsDashboard({
        dateRange: convertyBotAnalyticsDashboard.dateRange,
        comparisonPeriod: convertyBotAnalyticsDashboard.comparisonPeriod,
        apiEndpoint: ajaxurl,
        nonce: convertyBotAdmin?.nonce || '',
        dashboardData: convertyBotAnalyticsDashboard.dashboardData
    });

    dashboard.init();
});

// Enhanced Analytics Dashboard Class
class EnhancedAnalyticsDashboard {
    constructor(options) {
        this.config = options;  // Changed from this.options to this.config
        this.charts = {};
        this.currentView = 'cards';
        this.currentTimeframe = 'weekly'; // Default to weekly for better visualization (monthly often has only 1 point)
        this.isLoading = false;

        // Bind methods
        this.init = this.init.bind(this);
        this.setupEventListeners = this.setupEventListeners.bind(this);
        this.initializeCharts = this.initializeCharts.bind(this);
    }

    init() {
        this.setupEventListeners();
        this.initializeCharts();
        this.updateLastUpdateTime();

        // DEBUG: Log all dashboard data for charts
        console.log('═══════════════════════════════════════════════════════════');
        console.log('📊 Enhanced Analytics Dashboard initialized');
        console.log('═══════════════════════════════════════════════════════════');
        console.log('📊 [FULL DATA] All dashboard data received from backend:', this.config.dashboardData);
        console.log('📊 [Session Stats]:', this.config.dashboardData?.session_stats);
        console.log('📊 [Comparison Data]:', this.config.dashboardData?.comparison_data);
        console.log('📊 [Hourly Pattern] Records:', this.config.dashboardData?.hourly_pattern?.length || 0);
        console.log('📊 [Hourly Pattern] Sample:', this.config.dashboardData?.hourly_pattern?.slice(0, 3));
        console.log('📊 [Conversion Funnel]:', this.config.dashboardData?.conversion_funnel);
        console.log('📊 [Device Breakdown]:', this.config.dashboardData?.device_breakdown);
        console.log('📊 [Top Products] Count:', this.config.dashboardData?.top_products?.length || 0);
        console.log('═══════════════════════════════════════════════════════════');
    }

    setupEventListeners() {
        const $ = jQuery;

        // Date range changes
        $('#date-range-select').on('change', (e) => this.handleDateRangeChange(e.target.value));
        $('#comparison-select').on('change', (e) => this.handleComparisonChange(e.target.value));

        // Custom date range
        $('#date-range-select').on('change', function() {
            const customRange = $('#custom-date-range');
            if ($(this).val() === 'custom') {
                customRange.slideDown();
            } else {
                customRange.slideUp();
            }
        });

        $('#apply-custom-range').on('click', () => this.applyCustomDateRange());

        // Action buttons
        $('#refresh-analytics').on('click', () => this.refreshDashboard());
        $('#export-analytics').on('click', () => this.showExportModal());
        $('#fullscreen-toggle').on('click', () => this.toggleFullscreen());

        // View toggles - use currentTarget to ensure we get the button element
        $('.view-toggle').on('click', (e) => {
            const view = $(e.currentTarget).data('view');
            if (view) {
                this.switchView(view);
            }
        });

        // Chart controls - use currentTarget to ensure we get the button element
        $('.chart-control').on('click', (e) => {
            const timeframe = $(e.currentTarget).data('timeframe');
            if (timeframe) {
                this.updateChartTimeframe(timeframe);
            }
        });
        $('#revenue-chart-metric').on('change', (e) => this.updateRevenueChart(e.target.value));
        $('.heatmap-view').on('click', (e) => {
            const view = $(e.currentTarget).data('view');
            if (view) {
                this.updateHeatmapView(view);
            }
        });

        // Table interactions
        $('.sortable').on('click', (e) => this.handleTableSort(e.currentTarget));
        $('.action-btn').on('click', (e) => this.handleTableAction(e.currentTarget));

        // Modal handling
        $('.modal-close, .modal-cancel').on('click', () => this.closeModals());
        $('.modal-overlay').on('click', () => this.closeModals());
        $('#generate-export').on('click', () => this.generateExport());
        $('#export-this-product').on('click', () => {
            if (this.currentProduct) {
                this.exportProductData(this.currentProduct.product_id);
            }
        });

        // Export all products button
        $('#export-all-products').on('click', () => this.exportAllProducts());

        // View All button - shows all products in a modal
        $('.view-all-btn').on('click', (e) => {
            const tableType = $(e.currentTarget).data('table');
            if (tableType === 'products') {
                this.showAllProductsModal();
            }
        });

        // Chart export button - exports Performance Analytics data
        $('.chart-export').on('click', () => this.exportChartData());

        // Category filter
        $('#product-category-filter').on('change', (e) => {
            this.filterProductsByCategory(e.target.value);
        });

        // Populate category filter with actual categories from products
        this.populateCategoryFilter();

        // Real-time updates
        this.setupRealTimeUpdates();

        // Keyboard shortcuts
        $(document).on('keydown', (e) => this.handleKeyboardShortcuts(e));
    }

    initializeCharts() {
        if (typeof Chart === 'undefined') {
            console.warn('Chart.js not loaded');
            return;
        }

        // Configure Chart.js defaults
        Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        Chart.defaults.font.size = 12;
        Chart.defaults.color = '#6c757d';

        // Destroy existing charts to prevent canvas reuse errors
        this.destroyExistingCharts();

        // Initialize all charts with error handling
        try {
            this.initRevenueChart();
            this.initFunnelChart();
            this.initAIGaugeChart();
            this.initDeviceChart();
            this.initHeatmapChart();
            this.initMiniTrendCharts();
            console.log('Charts initialized successfully');
        } catch (error) {
            console.error('Error initializing charts:', error);
            this.showNotification('Some charts failed to load', 'warning');
        }
    }

    destroyExistingCharts() {
        // Destroy existing charts to prevent canvas reuse errors
        Object.keys(this.charts).forEach(key => {
            if (this.charts[key] && typeof this.charts[key].destroy === 'function') {
                try {
                    this.charts[key].destroy();
                    delete this.charts[key];
                } catch (error) {
                    console.warn(`Failed to destroy chart ${key}:`, error);
                }
            }
        });
    }

    aggregateByDay(hourlyMetrics) {
        const dayMap = new Map();

        hourlyMetrics.forEach(metric => {
            const date = new Date(metric.date);
            const dayKey = date.toISOString().split('T')[0]; // YYYY-MM-DD

            if (!dayMap.has(dayKey)) {
                dayMap.set(dayKey, {
                    label: date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
                    revenue: 0,
                    sessions: 0,
                    conversions: 0,
                    count: 0
                });
            }

            const day = dayMap.get(dayKey);
            day.revenue += metric.revenue || 0;
            day.sessions += metric.sessions || 0;
            day.conversions += metric.conversions || 0;
            day.count++;
        });

        return Array.from(dayMap.values());
    }

    aggregateByWeek(hourlyMetrics) {
        const weekMap = new Map();

        hourlyMetrics.forEach(metric => {
            const date = new Date(metric.date);
            const weekNum = Math.floor((date - new Date(date.getFullYear(), 0, 1)) / 604800000); // Week number
            const weekKey = `${date.getFullYear()}-W${weekNum}`;

            if (!weekMap.has(weekKey)) {
                weekMap.set(weekKey, {
                    label: `Week ${weekNum + 1}`,
                    revenue: 0,
                    sessions: 0,
                    conversions: 0,
                    count: 0
                });
            }

            const week = weekMap.get(weekKey);
            week.revenue += metric.revenue || 0;
            week.sessions += metric.sessions || 0;
            week.conversions += metric.conversions || 0;
            week.count++;
        });

        return Array.from(weekMap.values());
    }

    aggregateByMonth(hourlyMetrics) {
        const monthMap = new Map();

        hourlyMetrics.forEach(metric => {
            const date = new Date(metric.date);
            const monthKey = `${date.getFullYear()}-${date.getMonth()}`;

            if (!monthMap.has(monthKey)) {
                monthMap.set(monthKey, {
                    label: date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' }),
                    revenue: 0,
                    sessions: 0,
                    conversions: 0,
                    count: 0
                });
            }

            const month = monthMap.get(monthKey);
            month.revenue += metric.revenue || 0;
            month.sessions += metric.sessions || 0;
            month.conversions += metric.conversions || 0;
            month.count++;
        });

        return Array.from(monthMap.values());
    }

    initRevenueChart() {
        const canvas = document.getElementById('revenueChart');
        if (!canvas) return;

        // Show loading
        document.getElementById('revenue-chart-loading').style.display = 'flex';

        // Get real data from backend
        const hourlyMetrics = this.config.dashboardData.hourly_pattern || [];

        // DEBUG: Log raw data from backend
        console.log('📊 [Revenue Chart] Raw hourly_pattern data:', {
            totalRecords: hourlyMetrics.length,
            sampleData: hourlyMetrics.slice(0, 5),
            allData: hourlyMetrics,
            currentTimeframe: this.currentTimeframe
        });

        // Aggregate data based on current timeframe
        let aggregatedData;
        let labels;

        if (this.currentTimeframe === 'daily') {
            // Group by day
            const dailyData = this.aggregateByDay(hourlyMetrics);
            aggregatedData = dailyData;
            labels = dailyData.map(d => d.label);
        } else if (this.currentTimeframe === 'weekly') {
            // Group by week
            const weeklyData = this.aggregateByWeek(hourlyMetrics);
            aggregatedData = weeklyData;
            labels = weeklyData.map(d => d.label);
        } else if (this.currentTimeframe === 'monthly') {
            // Group by month (use original hourly for now as fallback)
            const monthlyData = this.aggregateByMonth(hourlyMetrics);
            aggregatedData = monthlyData;
            labels = monthlyData.map(d => d.label);
        } else {
            // Hourly (default)
            aggregatedData = hourlyMetrics;
            labels = hourlyMetrics.map((h, i) => {
                if (h.hour !== undefined) {
                    return `${h.hour}:00`;
                }
                const date = new Date();
                date.setHours(date.getHours() - (hourlyMetrics.length - i));
                return date.toLocaleString('en-US', { month: 'short', day: 'numeric' });
            });
        }

        const revenueData = aggregatedData.map(d => d.revenue || 0);
        const conversionData = aggregatedData.map(d => {
            const rate = d.sessions > 0 ? (d.conversions / d.sessions) * 100 : 0;
            return Math.round(rate * 10) / 10;
        });

        // DEBUG: Log aggregated data with actual values
        console.log('📊 [Revenue Chart] Aggregated data:', {
            timeframe: this.currentTimeframe,
            labels: labels,
            revenueDataValues: JSON.stringify(revenueData),
            conversionDataValues: JSON.stringify(conversionData),
            aggregatedRecords: aggregatedData.length,
            totalRevenue: revenueData.reduce((a, b) => a + b, 0),
            totalSessions: aggregatedData.reduce((a, b) => a + (b.sessions || 0), 0),
            rawAggregated: JSON.stringify(aggregatedData)
        });

        // Destroy existing revenue chart if exists
        if (this.charts.revenue) {
            console.log('📊 [Revenue Chart] Destroying existing chart');
            this.charts.revenue.destroy();
            this.charts.revenue = null;
        }

        setTimeout(() => {
            console.log('📊 [Revenue Chart] Creating new chart with', revenueData.length, 'data points');

            // Get sessions data - this is now the default
            const sessionsData = aggregatedData.map(d => d.sessions || 0);
            const hasRevenue = revenueData.some(v => v > 0);
            const hasSessions = sessionsData.some(v => v > 0);

            console.log('📊 [Revenue Chart] Data check:', {
                hasRevenue,
                hasSessions,
                revenueSum: revenueData.reduce((a, b) => a + b, 0),
                sessionsSum: sessionsData.reduce((a, b) => a + b, 0)
            });

            // Use sessions data as primary (default selection)
            const primaryData = sessionsData;
            const primaryLabel = 'Sessions';
            const primaryColor = '#667eea';

            this.charts.revenue = new Chart(canvas, {
                type: 'line',
                data: {
                    labels: labels.length > 0 ? labels : this.generateDateLabels(30),
                    datasets: [{
                        label: primaryLabel,
                        data: primaryData.length > 0 ? primaryData : [0],
                        borderColor: primaryColor,
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        fill: true,
                        tension: 0.4,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: primaryColor
                    }, {
                        label: 'Conversion Rate (%)',
                        data: conversionData.length > 0 ? conversionData : [0],
                        borderColor: '#ffc107',
                        backgroundColor: 'transparent',
                        yAxisID: 'y1',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#ffc107'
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
                            display: false
                        },
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.8)',
                            titleColor: 'white',
                            bodyColor: 'white',
                            borderColor: '#007cba',
                            borderWidth: 1
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false }
                        },
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Sessions'
                            },
                            ticks: {
                                callback: (value) => value.toLocaleString()
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            title: {
                                display: true,
                                text: 'Conversion Rate (%)'
                            },
                            grid: { drawOnChartArea: false },
                            ticks: {
                                callback: (value) => value + '%'
                            }
                        }
                    },
                    animation: {
                        duration: 1000,
                        easing: 'easeOutQuart'
                    }
                }
            });

            document.getElementById('revenue-chart-loading').style.display = 'none';
        }, 500);
    }

    generateDateLabels(days) {
        const labels = [];
        for (let i = days - 1; i >= 0; i--) {
            const date = new Date();
            date.setDate(date.getDate() - i);
            labels.push(date.toLocaleDateString());
        }
        return labels;
    }

    generateRevenueData(days) {
        const data = [];
        let current = 1000;
        for (let i = 0; i < days; i++) {
            current += (Math.random() - 0.4) * 200;
            current = Math.max(500, current);
            data.push(Math.round(current));
        }
        return data;
    }

    generateConversionData(days) {
        const data = [];
        let current = 3.5;
        for (let i = 0; i < days; i++) {
            current += (Math.random() - 0.5) * 0.5;
            current = Math.max(1, Math.min(8, current));
            data.push(Math.round(current * 10) / 10);
        }
        return data;
    }

    initFunnelChart() {
        const canvas = document.getElementById('funnelChart');
        if (!canvas) {
            console.warn('Funnel chart canvas not found');
            return;
        }

        try {
            // Get real conversion funnel data from backend
            const funnel = this.config.dashboardData.conversion_funnel || {};

            // DEBUG: Log funnel data
            console.log('📊 [Funnel Chart] Raw conversion_funnel data:', {
                rawFunnel: funnel,
                sessions: funnel.sessions,
                chat_initiated: funnel.chat_initiated,
                products_viewed: funnel.products_viewed,
                add_to_cart: funnel.add_to_cart,
                purchases: funnel.purchases
            });

            const data = {
                labels: ['Visitors', 'Chat Initiated', 'Products Viewed', 'Add to Cart', 'Purchases'],
                values: [
                    funnel.sessions || 0,
                    funnel.chat_initiated || 0,
                    funnel.products_viewed || 0,
                    funnel.add_to_cart || 0,
                    funnel.purchases || 0
                ]
            };

            console.log('📊 [Funnel Chart] Processed values:', data.values);

            this.charts.funnel = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [{
                        data: data.values,
                        backgroundColor: [
                            '#007cba',
                            '#1e88e5',
                            '#28a745',
                            '#ffc107',
                            '#8e24aa',
                            '#dc3545'
                        ],
                        borderRadius: 8
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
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
                    }
                }
            });
        } catch (error) {
            console.error('Error initializing funnel chart:', error);
        }
    }

    initAIGaugeChart() {
        const canvas = document.getElementById('aiAccuracyGauge');
        if (!canvas) {
            console.warn('AI Gauge chart canvas not found');
            return;
        }

        try {
            // Get real AI performance accuracy from backend
            const aiPerformance = this.config.dashboardData.ai_performance || {};
            const accuracy = Math.round(aiPerformance.accuracy || 0);

            this.charts.aiGauge = new Chart(canvas, {
                type: 'doughnut',
                data: {
                    datasets: [{
                        data: [accuracy, 100 - accuracy],
                        backgroundColor: ['#007cba', '#e9ecef'],
                        borderWidth: 0,
                        cutout: '75%'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { enabled: false }
                    }
                }
            });

            // Update the gauge text
            const gaugeText = document.querySelector('.gauge-text .gauge-value');
            if (gaugeText) {
                gaugeText.textContent = accuracy + '%';
            }
        } catch (error) {
            console.error('Error initializing AI gauge chart:', error);
        }
    }

    initDeviceChart() {
        const canvas = document.getElementById('deviceChart');
        if (!canvas) {
            console.warn('Device chart canvas not found');
            return;
        }

        try {
            // Get real device breakdown data from backend
            const deviceBreakdown = this.config.dashboardData.device_breakdown || {};
            const data = {
                labels: ['Mobile', 'Desktop', 'Tablet'],
                values: [
                    deviceBreakdown.mobile?.percentage || 0,
                    deviceBreakdown.desktop?.percentage || 0,
                    deviceBreakdown.tablet?.percentage || 0
                ]
            };

            this.charts.device = new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels: data.labels,
                    datasets: [{
                        data: data.values,
                        backgroundColor: ['#007cba', '#28a745', '#ffc107'],
                        borderWidth: 2,
                        borderColor: '#fff',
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
                                    return `${context.label}: ${context.raw}%`;
                                }
                            }
                        }
                    }
                }
            });
        } catch (error) {
            console.error('Error initializing device chart:', error);
        }
    }

    initHeatmapChart() {
        const canvas = document.getElementById('activityHeatmap');
        if (!canvas) {
            console.warn('Heatmap chart canvas not found');
            return;
        }

        try {
            // Get real hourly data from backend
            const hourlyMetrics = this.config.dashboardData.hourly_pattern || [];
            const hours = Array.from({ length: 24 }, (_, i) => `${i}:00`);
            const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

            // DEBUG: Log heatmap data
            console.log('📊 [Heatmap Chart] Raw hourly_pattern data:', {
                totalRecords: hourlyMetrics.length,
                sampleData: hourlyMetrics.slice(0, 10),
                hasHourField: hourlyMetrics.length > 0 ? hourlyMetrics[0].hour !== undefined : false,
                hasDayField: hourlyMetrics.length > 0 ? hourlyMetrics[0].day !== undefined : false
            });

            // Group hourly metrics by day of week and hour
            const hourlyByDay = {};
            hourlyMetrics.forEach(metric => {
                if (metric.hour !== undefined && metric.day !== undefined) {
                    const dayKey = metric.day % 7; // 0-6 for Sun-Sat
                    if (!hourlyByDay[dayKey]) {
                        hourlyByDay[dayKey] = Array(24).fill(0);
                    }
                    hourlyByDay[dayKey][metric.hour] = metric.sessions || 0;
                }
            });

            const datasets = days.map((day, index) => ({
                label: day,
                data: hourlyByDay[index] || Array(24).fill(0),
                backgroundColor: `hsla(${index * 51}, 70%, 50%, 0.7)`,
                borderWidth: 1,
                borderColor: '#fff'
            }));

            this.charts.heatmap = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: hours,
                    datasets: datasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: (context) => {
                                    const day = days[context[0].datasetIndex];
                                    const hour = context[0].label;
                                    return `${day} at ${hour}`;
                                },
                                label: (context) => `Activity: ${context.parsed.y} events`
                            }
                        }
                    }
                }
            });
        } catch (error) {
            console.error('Error initializing heatmap chart:', error);
        }
    }

    initMiniTrendCharts() {
        const miniChartIds = [
            'revenue-trend-mini',
            'conversations-trend-mini',
            'aov-trend-mini'
        ];

        // Get real hourly data from backend
        const hourlyMetrics = this.config.dashboardData.hourly_pattern || [];
        const last7Days = hourlyMetrics.slice(-7);

        miniChartIds.forEach((chartId, index) => {
            const canvas = document.getElementById(chartId);
            if (canvas) {
                try {
                    // Choose data based on chart type
                    let chartData;
                    if (chartId.includes('revenue')) {
                        chartData = last7Days.map(h => h.revenue || 0);
                    } else if (chartId.includes('conversations')) {
                        chartData = last7Days.map(h => h.sessions || 0);
                    } else if (chartId.includes('aov')) {
                        chartData = last7Days.map(h => {
                            return h.conversions > 0 ? (h.revenue / h.conversions) : 0;
                        });
                    } else {
                        chartData = last7Days.map(h => h.sessions || 0);
                    }

                    const data = {
                        labels: last7Days.map((h, i) => `Day ${i + 1}`),
                        values: chartData.length > 0 ? chartData : [0, 0, 0, 0, 0, 0, 0]
                    };

                    this.charts[chartId] = new Chart(canvas, {
                        type: 'line',
                        data: {
                            labels: data.labels,
                            datasets: [{
                                data: data.values,
                                borderColor: '#007cba',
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
                } catch (error) {
                    console.error(`Error initializing mini chart ${chartId}:`, error);
                }
            }
        });
    }

    generateMiniChartData(days) {
        const labels = [];
        const values = [];

        for (let i = days - 1; i >= 0; i--) {
            const date = new Date();
            date.setDate(date.getDate() - i);
            labels.push(date.toLocaleDateString());
            values.push(Math.floor(Math.random() * 100) + 20);
        }

        return { labels, values };
    }

    showNotification(message, type = 'info') {
        // Create a simple notification system
        const notification = document.createElement('div');
        notification.className = `notice notice-${type} is-dismissible`;
        notification.innerHTML = `<p><strong>${message}</strong></p>`;
        notification.style.cssText = 'position: fixed; top: 32px; right: 20px; z-index: 10000; max-width: 400px;';

        document.body.appendChild(notification);

        // Auto-remove after 4 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 4000);

        console.log(`${type.toUpperCase()}: ${message}`);
    }

    showExportModal() {
        document.getElementById('export-modal').style.display = 'block';
    }

    closeModals() {
        document.querySelectorAll('.analytics-modal').forEach(modal => {
            modal.style.display = 'none';
        });
    }

    refreshDashboard() {
        if (this.isLoading) return;

        this.isLoading = true;
        const loadingOverlay = document.getElementById('loading-overlay');
        if (loadingOverlay) {
            loadingOverlay.style.display = 'flex';
        }

        // Try to load dashboard data, fallback to reload
        this.loadDashboardData().then(() => {
            this.showNotification('Dashboard refreshed successfully', 'success');
        }).catch((error) => {
            console.error('Failed to refresh dashboard:', error);
            this.showNotification('Refreshing page...', 'info');
            // Fallback to page reload if AJAX fails
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        }).finally(() => {
            this.isLoading = false;
            if (loadingOverlay) {
                loadingOverlay.style.display = 'none';
            }
        });
    }

    async loadDashboardData() {
        // Try to load dashboard data from API
        try {
            const response = await this.makeApiRequest('get_dashboard_data', {
                date_range: '30',
                nonce: window.convertyBotAdmin?.nonce || ''
            });

            if (response && response.success) {
                // Update dashboard with new data
                this.updateDashboardMetrics(response.data);
                this.updateLastUpdateTime();
                return response.data;
            } else {
                throw new Error(response?.message || 'API request failed');
            }
        } catch (error) {
            console.warn('API request failed, using fallback data:', error);
            // Use mock data as fallback
            this.updateLastUpdateTime();
            return this.getMockDashboardData();
        }
    }

    async makeApiRequest(action, data = {}) {
        const apiEndpoint = window.ajaxurl;

        try {
            const formData = new FormData();
            formData.append('action', `convertybot_${action}`);

            Object.keys(data).forEach(key => {
                formData.append(key, data[key]);
            });

            const response = await fetch(apiEndpoint, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const result = await response.json();
            return result;
        } catch (error) {
            console.error(`API request failed for ${action}:`, error);
            throw error;
        }
    }

    updateDashboardMetrics(data) {
        // Update metric cards if data is provided
        if (data && typeof data === 'object') {
            Object.keys(data).forEach(key => {
                const metricCard = document.querySelector(`[data-metric="${key}"]`);
                if (metricCard) {
                    const valueElement = metricCard.querySelector('.metric-value');
                    if (valueElement && data[key] !== undefined) {
                        valueElement.textContent = data[key];
                    }
                }
            });
        }
    }

    getMockDashboardData() {
        // Return mock data for demonstration
        return {
            total_revenue: '$12,450',
            total_conversations: '1,234',
            conversion_rate: '3.2%',
            avg_order_value: '$89.50',
            active_sessions: '45',
            ai_accuracy: '87%'
        };
    }

    updateLastUpdateTime() {
        const timeElement = document.getElementById('last-update-time');
        if (timeElement) {
            timeElement.textContent = new Date().toLocaleTimeString();
        }
    }

    setupRealTimeUpdates() {
        // Update time every minute
        setInterval(() => {
            this.updateLastUpdateTime();
        }, 60000);
    }

    handleKeyboardShortcuts(e) {
        if (e.ctrlKey || e.metaKey) {
            switch (e.key) {
                case 'r':
                    e.preventDefault();
                    this.refreshDashboard();
                    break;
                case 'e':
                    e.preventDefault();
                    this.showExportModal();
                    break;
            }
        }
    }

    handleDateRangeChange(dateRange) {
        const customRange = document.getElementById('custom-date-range');
        if (dateRange === 'custom' && customRange) {
            jQuery(customRange).slideDown();
        } else if (customRange) {
            jQuery(customRange).slideUp();
        }

        if (dateRange !== 'custom') {
            // Reload page with new date range parameter
            const url = new URL(window.location.href);
            url.searchParams.set('range', dateRange);
            window.location.href = url.toString();
        }
    }

    handleComparisonChange(comparisonPeriod) {
        // Reload page with new comparison parameter
        const url = new URL(window.location.href);
        url.searchParams.set('comparison', comparisonPeriod);
        window.location.href = url.toString();
    }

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

        // Check if date range is in the past (before ConvertyBot was installed)
        const today = new Date();
        const daysDiff = Math.ceil((today - start) / (1000 * 60 * 60 * 24));

        if (daysDiff > 365) {
            this.showNotification('Note: Data may be limited for dates before ConvertyBot was installed', 'warning');
        }

        // Reload page with custom date parameters
        const url = new URL(window.location.href);
        url.searchParams.set('range', 'custom');
        url.searchParams.set('start_date', startDate);
        url.searchParams.set('end_date', endDate);
        window.location.href = url.toString();
    }

    switchView(viewMode) {
        this.currentView = viewMode;

        // Update view toggle buttons
        document.querySelectorAll('.view-toggle').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.view === viewMode);
        });

        // Update metrics grid class
        const metricsGrid = document.querySelector('.metrics-grid');
        if (metricsGrid) {
            metricsGrid.className = `metrics-grid view-${viewMode}`;
        }
    }

    updateChartTimeframe(timeframe) {
        console.log('📊 [Timeframe Change] Switching from', this.currentTimeframe, 'to', timeframe);

        // Update active button
        document.querySelectorAll('.chart-control').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.timeframe === timeframe);
        });

        // Store the new timeframe
        this.currentTimeframe = timeframe;

        // Reinitialize charts with new timeframe
        console.log('📊 [Timeframe Change] Reinitializing charts...');
        this.initializeCharts();

        this.showNotification(`Switched to ${timeframe} view`, 'info');
    }

    updateRevenueChart(metric) {
        console.log('📊 [Revenue Chart] Switching metric to:', metric);

        // Update the revenue chart to show different metrics
        if (!this.charts.revenue) {
            console.warn('Revenue chart not initialized');
            return;
        }

        const hourlyMetrics = this.config.dashboardData.hourly_pattern || [];

        // Aggregate data based on current timeframe
        let aggregatedData;
        if (this.currentTimeframe === 'daily') {
            aggregatedData = this.aggregateByDay(hourlyMetrics);
        } else if (this.currentTimeframe === 'weekly') {
            aggregatedData = this.aggregateByWeek(hourlyMetrics);
        } else if (this.currentTimeframe === 'monthly') {
            aggregatedData = this.aggregateByMonth(hourlyMetrics);
        } else {
            aggregatedData = hourlyMetrics;
        }

        let newData;
        let label;
        let borderColor;

        switch(metric) {
            case 'conversions':
                newData = aggregatedData.map(h => h.conversions || 0);
                label = 'Conversions';
                borderColor = '#007cba';
                break;
            case 'sessions':
                newData = aggregatedData.map(h => h.sessions || 0);
                label = 'Sessions';
                borderColor = '#1e88e5';
                break;
            case 'aov':
                newData = aggregatedData.map(h => {
                    return h.conversions > 0 ? (h.revenue / h.conversions) : 0;
                });
                label = 'Average Order Value';
                borderColor = '#ffc107';
                break;
            default: // revenue
                newData = aggregatedData.map(h => h.revenue || 0);
                label = 'Revenue';
                borderColor = '#28a745';
        }

        console.log('📊 [Revenue Chart] New data for', metric, ':', {
            dataLength: newData.length,
            values: JSON.stringify(newData),
            sum: newData.reduce((a, b) => a + b, 0)
        });

        // Update the first dataset (revenue/main metric)
        this.charts.revenue.data.datasets[0].data = newData.length > 0 ? newData : [0];
        this.charts.revenue.data.datasets[0].label = label;
        this.charts.revenue.data.datasets[0].borderColor = borderColor;
        this.charts.revenue.data.datasets[0].backgroundColor = `${borderColor}20`;
        this.charts.revenue.data.datasets[0].pointBackgroundColor = borderColor;

        this.charts.revenue.update('active');
        console.log('📊 [Revenue Chart] Updated to show:', label);
    }

    updateHeatmapView(view) {
        // Update active button
        document.querySelectorAll('.heatmap-view').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.view === view);
        });

        // Destroy existing heatmap chart first to prevent canvas reuse error
        if (this.charts.heatmap) {
            try {
                this.charts.heatmap.destroy();
                delete this.charts.heatmap;
            } catch (error) {
                console.warn('Failed to destroy heatmap chart:', error);
            }
        }

        // Show notification and reinitialize
        const viewLabel = view.charAt(0).toUpperCase() + view.slice(1);
        this.showNotification(`Switched to ${viewLabel} view`, 'info');

        // Reinitialize the heatmap chart
        this.initHeatmapChart();
    }

    handleTableSort(headerElement) {
        const sortKey = headerElement.dataset.sort;
        const table = headerElement.closest('table');

        if (!sortKey || !table) return;

        // Simple visual feedback for sorting
        table.querySelectorAll('.sortable').forEach(th => {
            th.classList.remove('sorted', 'sort-asc', 'sort-desc');
        });

        headerElement.classList.add('sorted', 'sort-asc');
        this.showNotification(`Table sorted by ${sortKey}`, 'info');
    }

    handleTableAction(button) {
        const action = button.classList.contains('view-details') ? 'view' : 'export';
        const productId = button.dataset.product || button.dataset.item;

        if (action === 'view') {
            this.showProductDetails(productId);
        } else if (action === 'export') {
            this.exportProductData(productId);
        }
    }

    showProductDetails(productId) {
        // Find product in dashboard data
        const products = this.config.dashboardData?.top_products || [];
        const product = products.find(p => p.product_id == productId);

        if (!product) {
            this.showNotification('Product not found', 'error');
            return;
        }

        // Build detailed content HTML
        const detailsHTML = `
            <div class="product-details-grid">
                <div class="detail-section">
                    <h4>Product Information</h4>
                    <div class="detail-row">
                        <span class="detail-label">Product ID:</span>
                        <span class="detail-value">${product.product_id}</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Product Name:</span>
                        <span class="detail-value">${product.product_name || 'N/A'}</span>
                    </div>
                </div>

                <div class="detail-section">
                    <h4>Performance Metrics</h4>
                    <div class="detail-row">
                        <span class="detail-label">Total Revenue:</span>
                        <span class="detail-value highlight">$${(product.revenue || 0).toFixed(2)}</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Total Orders:</span>
                        <span class="detail-value">${product.orders || 0}</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Sessions:</span>
                        <span class="detail-value">${product.sessions || 0}</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Conversion Rate:</span>
                        <span class="detail-value">${(product.conversion_rate || 0).toFixed(1)}%</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Avg Time Spent:</span>
                        <span class="detail-value">${Math.floor((product.avg_time_spent || 0) / 60)}m ${Math.floor((product.avg_time_spent || 0) % 60)}s</span>
                    </div>
                </div>

                <div class="detail-section">
                    <h4>Insights</h4>
                    <div class="insights-list">
                        ${product.conversion_rate > 5 ? '<div class="insight positive">✓ High conversion rate</div>' : ''}
                        ${product.revenue > 500 ? '<div class="insight positive">✓ Top revenue generator</div>' : ''}
                        ${product.sessions > 10 ? '<div class="insight positive">✓ High customer interest</div>' : ''}
                        ${product.conversion_rate < 2 ? '<div class="insight warning">⚠ Low conversion rate - consider optimization</div>' : ''}
                        ${product.avg_time_spent > 120 ? '<div class="insight positive">✓ High engagement time</div>' : ''}
                    </div>
                </div>
            </div>
        `;

        // Insert content and show modal
        document.getElementById('product-details-content').innerHTML = detailsHTML;
        document.querySelector('#product-details-modal .modal-header h3').textContent = 'Product Details';
        document.getElementById('product-details-modal').style.display = 'block';

        // Show the "Export This Product" button when viewing a single product
        const exportThisProductBtn = document.getElementById('export-this-product');
        if (exportThisProductBtn) {
            exportThisProductBtn.style.display = 'inline-flex';
        }

        // Store current product for export button
        this.currentProduct = product;
    }

    exportProductData(productId) {
        // Find product in dashboard data
        const products = this.config.dashboardData?.top_products || [];
        const product = products.find(p => p.product_id == productId);

        if (!product) {
            this.showNotification('Product not found', 'error');
            return;
        }

        // Create CSV content
        const csvContent = [
            ['Metric', 'Value'],
            ['Product ID', product.product_id],
            ['Product Name', product.product_name || 'N/A'],
            ['Revenue', `$${(product.revenue || 0).toFixed(2)}`],
            ['Orders', product.orders || 0],
            ['Sessions', product.sessions || 0],
            ['Conversion Rate', `${(product.conversion_rate || 0).toFixed(2)}%`],
            ['Avg Time Spent', `${Math.floor((product.avg_time_spent || 0) / 60)}m ${Math.floor((product.avg_time_spent || 0) % 60)}s`]
        ].map(row => row.join(',')).join('\n');

        // Create download
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);

        link.setAttribute('href', url);
        link.setAttribute('download', `product_${productId}_${new Date().toISOString().split('T')[0]}.csv`);
        link.style.visibility = 'hidden';

        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        this.showNotification('Product data exported successfully', 'success');
    }

    exportAllProducts() {
        const products = this.config.dashboardData?.top_products || [];

        if (!products.length) {
            this.showNotification('No products to export', 'warning');
            return;
        }

        // Create CSV headers
        const headers = ['Rank', 'Product ID', 'Product Name', 'Revenue', 'Orders', 'Sessions', 'Conversion Rate', 'Avg Time Spent'];

        // Create CSV rows
        const rows = products.map((product, index) => [
            index + 1,
            product.product_id,
            `"${(product.product_name || 'N/A').replace(/"/g, '""')}"`,
            `$${(product.revenue || 0).toFixed(2)}`,
            product.orders || 0,
            product.sessions || 0,
            `${(product.conversion_rate || 0).toFixed(2)}%`,
            `${Math.floor((product.avg_time_spent || 0) / 60)}m ${Math.floor((product.avg_time_spent || 0) % 60)}s`
        ]);

        // Combine headers and rows
        const csvContent = [headers.join(','), ...rows.map(row => row.join(','))].join('\n');

        // Create download
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);

        link.setAttribute('href', url);
        link.setAttribute('download', `all_products_${new Date().toISOString().split('T')[0]}.csv`);
        link.style.visibility = 'hidden';

        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        this.showNotification(`Exported ${products.length} products successfully`, 'success');
    }

    // Export Performance Analytics chart data
    exportChartData() {
        const hourlyMetrics = this.config.dashboardData?.hourly_pattern || [];

        if (!hourlyMetrics.length) {
            this.showNotification('No chart data to export', 'warning');
            return;
        }

        // Aggregate data based on current timeframe
        let aggregatedData;
        let timeframeLabel;

        switch (this.currentTimeframe) {
            case 'daily':
                aggregatedData = this.aggregateByDay(hourlyMetrics);
                timeframeLabel = 'Daily';
                break;
            case 'weekly':
                aggregatedData = this.aggregateByWeek(hourlyMetrics);
                timeframeLabel = 'Weekly';
                break;
            case 'monthly':
                aggregatedData = this.aggregateByMonth(hourlyMetrics);
                timeframeLabel = 'Monthly';
                break;
            default:
                aggregatedData = hourlyMetrics;
                timeframeLabel = 'Hourly';
        }

        // Create CSV headers
        const headers = ['Period', 'Sessions', 'Revenue ($)', 'Conversions', 'AOV ($)'];

        // Create CSV rows
        const rows = aggregatedData.map(data => {
            const aov = data.conversions > 0 ? (data.revenue / data.conversions).toFixed(2) : '0.00';
            return [
                data.label || data.date || 'N/A',
                data.sessions || 0,
                (data.revenue || 0).toFixed(2),
                data.conversions || 0,
                aov
            ];
        });

        // Add totals row
        const totals = aggregatedData.reduce((acc, data) => {
            acc.sessions += data.sessions || 0;
            acc.revenue += data.revenue || 0;
            acc.conversions += data.conversions || 0;
            return acc;
        }, { sessions: 0, revenue: 0, conversions: 0 });

        rows.push([
            'TOTAL',
            totals.sessions,
            totals.revenue.toFixed(2),
            totals.conversions,
            totals.conversions > 0 ? (totals.revenue / totals.conversions).toFixed(2) : '0.00'
        ]);

        // Combine headers and rows
        const csvContent = [headers.join(','), ...rows.map(row => row.join(','))].join('\n');

        // Create download
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);

        link.setAttribute('href', url);
        link.setAttribute('download', `performance_analytics_${timeframeLabel.toLowerCase()}_${new Date().toISOString().split('T')[0]}.csv`);
        link.style.visibility = 'hidden';

        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        this.showNotification(`Exported ${timeframeLabel} performance data successfully`, 'success');
    }

    // Show all products in a modal with full table
    showAllProductsModal() {
        const products = this.config.dashboardData?.top_products || [];

        if (!products.length) {
            this.showNotification('No products to display', 'warning');
            return;
        }

        // Build table HTML for all products
        const tableHTML = `
            <div class="all-products-table-wrapper">
                <div class="modal-table-header">
                    <h4>All Products (${products.length} total)</h4>
                    <div class="modal-table-actions">
                        <input type="text" id="modal-product-search" placeholder="Search products..." class="modal-search-input">
                        <button class="modal-export-btn" onclick="window.analyticsInstance.exportAllProducts()">
                            <span class="dashicons dashicons-download"></span> Export All
                        </button>
                    </div>
                </div>
                <table class="analytics-data-table modal-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Revenue</th>
                            <th>Sessions</th>
                            <th>Conversion Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${products.map((product, index) => `
                            <tr data-product-id="${product.product_id}">
                                <td>${index + 1}</td>
                                <td>
                                    <div class="product-name-cell">
                                        <strong>${product.product_name || 'Product #' + product.product_id}</strong>
                                        <span class="product-id-small">ID: ${product.product_id}</span>
                                    </div>
                                </td>
                                <td><span class="category-badge">${product.category || 'Uncategorized'}</span></td>
                                <td class="numeric">$${(product.revenue || 0).toFixed(2)}</td>
                                <td class="numeric">${product.sessions || 0}</td>
                                <td class="numeric">
                                    <span class="conversion-rate-badge ${product.conversion_rate > 5 ? 'high' : (product.conversion_rate > 2 ? 'medium' : 'low')}">
                                        ${(product.conversion_rate || 0).toFixed(1)}%
                                    </span>
                                </td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
        `;

        // Show in product details modal (reuse existing modal)
        document.getElementById('product-details-content').innerHTML = tableHTML;
        document.querySelector('#product-details-modal .modal-header h3').textContent = 'All Products';
        document.getElementById('product-details-modal').style.display = 'block';

        // Hide the "Export This Product" button when viewing all products
        const exportThisProductBtn = document.getElementById('export-this-product');
        if (exportThisProductBtn) {
            exportThisProductBtn.style.display = 'none';
        }

        // Clear current product reference
        this.currentProduct = null;

        // Add search functionality
        setTimeout(() => {
            const searchInput = document.getElementById('modal-product-search');
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    const searchTerm = e.target.value.toLowerCase();
                    const rows = document.querySelectorAll('.modal-table tbody tr');
                    rows.forEach(row => {
                        const text = row.textContent.toLowerCase();
                        row.style.display = text.includes(searchTerm) ? '' : 'none';
                    });
                });
            }
        }, 100);

        // Store reference for export button
        window.analyticsInstance = this;
    }

    // Filter products table by category
    filterProductsByCategory(category) {
        const rows = document.querySelectorAll('#products-table tbody tr');

        rows.forEach(row => {
            if (category === 'all') {
                row.style.display = '';
                return;
            }

            const categoryCell = row.querySelector('.product-category');
            const productCategory = categoryCell ? categoryCell.textContent.toLowerCase() : '';

            if (productCategory.includes(category.toLowerCase())) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });

        // Show notification
        const visibleRows = Array.from(rows).filter(r => r.style.display !== 'none').length;
        this.showNotification(`Showing ${visibleRows} products`, 'info');
    }

    // Populate category filter with actual categories from products
    populateCategoryFilter() {
        const products = this.config.dashboardData?.top_products || [];
        const categorySelect = document.getElementById('product-category-filter');

        if (!categorySelect) return;

        // Save the "All Categories" text before clearing
        const allCategoriesText = categorySelect.options[0]?.text || 'All Categories';

        // Extract unique categories from products
        const categories = [...new Set(products
            .map(p => p.category)
            .filter(c => c && c !== 'Unknown' && c !== 'order' && c !== 'Uncategorized')
        )].sort();

        // Clear existing options and add "All Categories" first
        categorySelect.innerHTML = `<option value="all">${allCategoriesText}</option>`;

        // Add dynamic categories
        categories.forEach(category => {
            const option = document.createElement('option');
            option.value = category.toLowerCase();
            option.textContent = category;
            categorySelect.appendChild(option);
        });

        // If no categories found, hide the filter entirely
        if (categories.length === 0) {
            const filterContainer = categorySelect.closest('.table-filters');
            if (filterContainer) {
                filterContainer.style.display = 'none';
            }
        }
    }

    toggleFullscreen() {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen?.().catch(err => {
                console.error('Error attempting to enable fullscreen:', err);
                this.showNotification('Fullscreen not supported', 'warning');
            });
        } else {
            document.exitFullscreen?.();
        }
    }

    generateExport() {
        const format = jQuery('input[name="export_format"]:checked').val();
        const includeMetrics = jQuery('input[name="include_metrics"]').is(':checked');
        const includeCharts = jQuery('input[name="include_charts"]').is(':checked');
        const includeProducts = jQuery('input[name="include_products"]').is(':checked');
        const includeAI = jQuery('input[name="include_ai_performance"]').is(':checked');

        const dashboardData = this.config.dashboardData || {};
        const sessionStats = dashboardData.session_stats || {};
        const comparisonData = dashboardData.comparison_data || {};

        // Build export data
        let exportData = [];
        let filename = `analytics_report_${new Date().toISOString().split('T')[0]}`;

        // Add metrics section
        if (includeMetrics) {
            exportData.push(['=== KEY METRICS ===']);
            exportData.push(['Metric', 'Value', 'Change']);
            exportData.push(['Total Sessions', sessionStats.total_sessions || 0, `${(comparisonData.sessions_change || 0).toFixed(1)}%`]);
            exportData.push(['Total Revenue', `$${(sessionStats.total_revenue || 0).toFixed(2)}`, `${(comparisonData.revenue_change || 0).toFixed(1)}%`]);
            exportData.push(['Conversion Rate', `${(sessionStats.conversion_rate || 0).toFixed(2)}%`, `${(comparisonData.conversion_change || 0).toFixed(1)}%`]);
            exportData.push(['Average Order Value', `$${(sessionStats.average_order_value || 0).toFixed(2)}`, `${(comparisonData.aov_change || 0).toFixed(1)}%`]);
            exportData.push(['']);
        }

        // Add AI performance section
        if (includeAI) {
            const aiPerformance = dashboardData.ai_performance || {};
            const satisfactionMetrics = dashboardData.satisfaction_metrics || {};
            exportData.push(['=== AI PERFORMANCE ===']);
            exportData.push(['Metric', 'Value']);
            exportData.push(['AI Accuracy', `${(aiPerformance.accuracy || 0).toFixed(1)}%`]);
            exportData.push(['Average Rating', `${(satisfactionMetrics.average_rating || 0).toFixed(1)}/5`]);
            exportData.push(['Total Conversions', sessionStats.total_conversions || 0]);
            exportData.push(['']);
        }

        // Add products section
        if (includeProducts) {
            const products = dashboardData.top_products || [];
            exportData.push(['=== TOP PRODUCTS ===']);
            exportData.push(['Rank', 'Product ID', 'Product Name', 'Revenue', 'Sessions', 'Conversion Rate']);
            products.forEach((product, index) => {
                exportData.push([
                    index + 1,
                    product.product_id,
                    `"${(product.product_name || 'N/A').replace(/"/g, '""')}"`,
                    `$${(product.revenue || 0).toFixed(2)}`,
                    product.sessions || 0,
                    `${(product.conversion_rate || 0).toFixed(2)}%`
                ]);
            });
            exportData.push(['']);
        }

        // Add charts data section (hourly metrics)
        if (includeCharts) {
            const hourlyMetrics = dashboardData.hourly_pattern || dashboardData.revenue_trends || [];
            if (hourlyMetrics.length > 0) {
                exportData.push(['=== ACTIVITY DATA ===']);
                exportData.push(['Hour/Day', 'Sessions', 'Conversions', 'Revenue']);
                hourlyMetrics.forEach(metric => {
                    exportData.push([
                        metric._id || metric.hour || metric.date || 'N/A',
                        metric.sessions || metric.totalSessions || 0,
                        metric.conversions || metric.totalConversions || 0,
                        `$${(metric.revenue || metric.totalRevenue || 0).toFixed(2)}`
                    ]);
                });
            }

            // Add device breakdown
            const deviceBreakdown = dashboardData.device_breakdown || {};
            if (Object.keys(deviceBreakdown).length > 0) {
                exportData.push(['']);
                exportData.push(['=== DEVICE BREAKDOWN ===']);
                exportData.push(['Device', 'Count', 'Percentage']);
                Object.entries(deviceBreakdown).forEach(([device, data]) => {
                    if (data && typeof data === 'object') {
                        exportData.push([
                            device.charAt(0).toUpperCase() + device.slice(1),
                            data.count || 0,
                            `${(data.percentage || 0).toFixed(1)}%`
                        ]);
                    }
                });
            }

            // Add conversion funnel
            const funnel = dashboardData.conversion_funnel || {};
            if (funnel.sessions || funnel.chat_initiated) {
                exportData.push(['']);
                exportData.push(['=== CONVERSION FUNNEL ===']);
                exportData.push(['Stage', 'Users']);
                exportData.push(['Sessions', funnel.sessions || 0]);
                exportData.push(['Chat Initiated', funnel.chat_initiated || 0]);
                exportData.push(['Products Viewed', funnel.products_viewed || 0]);
                exportData.push(['Add to Cart', funnel.add_to_cart || 0]);
                exportData.push(['Purchases', funnel.purchases || 0]);
            }
        }

        // Generate CSV content
        const csvContent = exportData.map(row => Array.isArray(row) ? row.join(',') : row).join('\n');

        // Create download based on format
        if (format === 'csv' || format === 'excel') {
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);

            link.setAttribute('href', url);
            link.setAttribute('download', `${filename}.csv`);
            link.style.visibility = 'hidden';

            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);

            this.showNotification('Analytics report exported successfully', 'success');
        } else if (format === 'pdf') {
            // For PDF, create a printable HTML and trigger print
            const printContent = `
                <html>
                <head>
                    <title>Analytics Report</title>
                    <style>
                        body { font-family: Arial, sans-serif; padding: 20px; }
                        h1 { color: #667eea; }
                        h2 { color: #764ba2; margin-top: 30px; }
                        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        th { background: #667eea; color: white; }
                        tr:nth-child(even) { background: #f9f9f9; }
                    </style>
                </head>
                <body>
                    <h1>Analytics Report</h1>
                    <p>Generated on: ${new Date().toLocaleString()}</p>
                    <pre>${csvContent.replace(/===/g, '\n===')}</pre>
                </body>
                </html>
            `;
            const printWindow = window.open('', '_blank');
            printWindow.document.write(printContent);
            printWindow.document.close();
            printWindow.print();

            this.showNotification('PDF report opened for printing', 'success');
        }

        this.closeModals();
    }
}
