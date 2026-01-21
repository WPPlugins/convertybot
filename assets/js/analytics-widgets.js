/**
 * Modular Analytics Widgets
 * Individual, reusable analytics components for flexible dashboard composition
 */

class AnalyticsWidgetBase {
    constructor(containerId, config = {}) {
        this.containerId = containerId;
        this.container = document.getElementById(containerId);
        this.config = {
            refreshInterval: 30000,
            enableRealTime: true,
            apiEndpoint: window.convertyBotFrontend?.analyticsUrl || window.ajaxurl,
            nonce: window.convertyBotFrontend?.nonce || '',
            ...config
        };
        
        this.data = {};
        this.chart = null;
        this.refreshTimer = null;
        this.isDestroyed = false;
        
        if (!this.container) {
            console.error(`Widget container not found: ${containerId}`);
            return;
        }
        
        this.init();
    }
    
    init() {
        this.render();
        this.setupEventListeners();
        this.loadData();
        
        if (this.config.enableRealTime) {
            this.startAutoRefresh();
        }
    }
    
    render() {
        // Override in child classes
    }
    
    setupEventListeners() {
        // Override in child classes
    }
    
    async loadData() {
        try {
            const response = await this.makeApiRequest(`get_${this.getWidgetType()}_data`);
            if (response.success) {
                this.data = response.data;
                this.updateContent();
            }
        } catch (error) {
            console.error(`Error loading ${this.getWidgetType()} data:`, error);
        }
    }
    
    updateContent() {
        // Override in child classes
    }
    
    getWidgetType() {
        return 'base';
    }
    
    startAutoRefresh() {
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
        }
        
        this.refreshTimer = setInterval(() => {
            if (!this.isDestroyed) {
                this.loadData();
            }
        }, this.config.refreshInterval);
    }
    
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
    
    destroy() {
        this.isDestroyed = true;
        
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
        }
        
        if (this.chart && typeof this.chart.destroy === 'function') {
            this.chart.destroy();
        }
        
        if (this.container) {
            this.container.innerHTML = '';
        }
    }
}

/**
 * Real-time Metrics Widget
 * Displays key performance indicators with live updates
 */
class RealTimeMetricsWidget extends AnalyticsWidgetBase {
    constructor(containerId, config = {}) {
        super(containerId, {
            metrics: ['activeUsers', 'activeChats', 'todayRevenue', 'conversionRate'],
            ...config
        });
    }
    
    getWidgetType() {
        return 'realtime_metrics';
    }
    
    render() {
        this.container.innerHTML = `
            <div class="realtime-metrics-widget">
                <div class="widget-header">
                    <h3>Live Metrics</h3>
                    <div class="status-indicator">
                        <span class="status-dot active"></span>
                        <span class="status-text">Live</span>
                    </div>
                </div>
                <div class="metrics-grid" id="${this.containerId}-metrics">
                    ${this.renderMetricsGrid()}
                </div>
                <div class="last-update">
                    Last updated: <span id="${this.containerId}-last-update">--</span>
                </div>
            </div>
        `;
    }
    
    renderMetricsGrid() {
        return this.config.metrics.map(metric => `
            <div class="metric-item" data-metric="${metric}">
                <div class="metric-icon">
                    <span class="dashicons dashicons-${this.getMetricIcon(metric)}"></span>
                </div>
                <div class="metric-content">
                    <div class="metric-value" id="${this.containerId}-${metric}">--</div>
                    <div class="metric-label">${this.getMetricLabel(metric)}</div>
                </div>
            </div>
        `).join('');
    }
    
    getMetricIcon(metric) {
        const icons = {
            activeUsers: 'groups',
            activeChats: 'format-chat',
            todayRevenue: 'money-alt',
            conversionRate: 'chart-line'
        };
        return icons[metric] || 'analytics';
    }
    
    getMetricLabel(metric) {
        const labels = {
            activeUsers: 'Active Users',
            activeChats: 'Live Chats',
            todayRevenue: 'Today\'s Revenue',
            conversionRate: 'Conversion Rate'
        };
        return labels[metric] || metric;
    }
    
    updateContent() {
        this.config.metrics.forEach(metric => {
            const element = document.getElementById(`${this.containerId}-${metric}`);
            if (element && this.data[metric] !== undefined) {
                this.animateValue(element, this.data[metric], this.getMetricFormat(metric));
            }
        });
        
        // Update timestamp
        const timestampElement = document.getElementById(`${this.containerId}-last-update`);
        if (timestampElement) {
            timestampElement.textContent = new Date().toLocaleTimeString();
        }
    }
    
    getMetricFormat(metric) {
        const formats = {
            activeUsers: 'number',
            activeChats: 'number',
            todayRevenue: 'currency',
            conversionRate: 'percentage'
        };
        return formats[metric] || 'number';
    }
    
    animateValue(element, value, format) {
        const currentValue = parseFloat(element.textContent.replace(/[^\d.-]/g, '')) || 0;
        const targetValue = parseFloat(value);
        const duration = 1000;
        const startTime = Date.now();
        
        const updateValue = () => {
            const elapsed = Date.now() - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const current = currentValue + (targetValue - currentValue) * this.easeOutQuart(progress);
            
            switch (format) {
                case 'currency':
                    element.textContent = `$${Math.round(current).toLocaleString()}`;
                    break;
                case 'percentage':
                    element.textContent = `${current.toFixed(1)}%`;
                    break;
                default:
                    element.textContent = Math.round(current).toLocaleString();
            }
            
            if (progress < 1) {
                requestAnimationFrame(updateValue);
            }
        };
        
        requestAnimationFrame(updateValue);
    }
    
    easeOutQuart(t) {
        return 1 - (--t) * t * t * t;
    }
}

/**
 * Conversion Funnel Widget
 * Visual representation of the customer conversion process
 */
class ConversionFunnelWidget extends AnalyticsWidgetBase {
    getWidgetType() {
        return 'conversion_funnel';
    }
    
    render() {
        this.container.innerHTML = `
            <div class="conversion-funnel-widget">
                <div class="widget-header">
                    <h3>Conversion Funnel</h3>
                    <div class="widget-controls">
                        <select id="${this.containerId}-period">
                            <option value="7">Last 7 days</option>
                            <option value="30" selected>Last 30 days</option>
                            <option value="90">Last 90 days</option>
                        </select>
                    </div>
                </div>
                <div class="funnel-container">
                    <canvas id="${this.containerId}-chart"></canvas>
                </div>
                <div class="funnel-stats" id="${this.containerId}-stats">
                    <!-- Stats will be populated here -->
                </div>
            </div>
        `;
    }
    
    setupEventListeners() {
        const periodSelect = document.getElementById(`${this.containerId}-period`);
        if (periodSelect) {
            periodSelect.addEventListener('change', (e) => {
                this.config.period = e.target.value;
                this.loadData();
            });
        }
    }
    
    updateContent() {
        this.updateChart();
        this.updateStats();
    }
    
    updateChart() {
        const canvas = document.getElementById(`${this.containerId}-chart`);
        if (!canvas || !this.data.funnel) return;
        
        if (this.chart) {
            this.chart.destroy();
        }
        
        const funnelData = this.data.funnel;
        const labels = Object.keys(funnelData);
        const values = Object.values(funnelData);
        
        this.chart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels.map(label => this.formatFunnelLabel(label)),
                datasets: [{
                    data: values,
                    backgroundColor: this.generateFunnelColors(labels.length),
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
                                const total = values[0];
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
    
    updateStats() {
        const statsContainer = document.getElementById(`${this.containerId}-stats`);
        if (!statsContainer || !this.data.funnel) return;
        
        const funnelData = this.data.funnel;
        const labels = Object.keys(funnelData);
        const values = Object.values(funnelData);
        const total = values[0];
        
        statsContainer.innerHTML = labels.map((label, index) => {
            const value = values[index];
            const percentage = ((value / total) * 100).toFixed(1);
            const dropOff = index > 0 ? (((values[index - 1] - value) / values[index - 1]) * 100).toFixed(1) : 0;
            
            return `
                <div class="funnel-stat">
                    <div class="stat-label">${this.formatFunnelLabel(label)}</div>
                    <div class="stat-value">${value.toLocaleString()}</div>
                    <div class="stat-percentage">${percentage}% of total</div>
                    ${index > 0 ? `<div class="stat-dropoff">${dropOff}% drop-off</div>` : ''}
                </div>
            `;
        }).join('');
    }
    
    formatFunnelLabel(label) {
        const labels = {
            sessions: 'Sessions',
            chat_started: 'Chat Started',
            product_viewed: 'Product Viewed',
            add_to_cart: 'Added to Cart',
            checkout: 'Checkout',
            purchase: 'Purchase'
        };
        return labels[label] || label.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
    }
    
    generateFunnelColors(count) {
        const baseColor = '#007cba';
        const colors = [];
        
        for (let i = 0; i < count; i++) {
            const opacity = 1 - (i / count) * 0.6;
            colors.push(`${baseColor}${Math.round(opacity * 255).toString(16).padStart(2, '0')}`);
        }
        
        return colors;
    }
}

/**
 * Customer Insights Widget
 * Customer segmentation and behavior analysis
 */
class CustomerInsightsWidget extends AnalyticsWidgetBase {
    constructor(containerId, config = {}) {
        super(containerId, {
            showSegmentation: true,
            showLifetimeValue: true,
            showRetention: true,
            ...config
        });
    }
    
    getWidgetType() {
        return 'customer_insights';
    }
    
    render() {
        this.container.innerHTML = `
            <div class="customer-insights-widget">
                <div class="widget-header">
                    <h3>Customer Insights</h3>
                    <div class="widget-tabs">
                        <button class="tab-btn active" data-tab="segmentation">Segments</button>
                        <button class="tab-btn" data-tab="clv">Lifetime Value</button>
                        <button class="tab-btn" data-tab="retention">Retention</button>
                    </div>
                </div>
                <div class="insights-content">
                    <div class="tab-content active" id="${this.containerId}-segmentation">
                        <div class="segmentation-chart">
                            <canvas id="${this.containerId}-segments-chart"></canvas>
                        </div>
                        <div class="segments-breakdown" id="${this.containerId}-segments-list">
                            <!-- Segments will be populated here -->
                        </div>
                    </div>
                    <div class="tab-content" id="${this.containerId}-clv">
                        <div class="clv-overview" id="${this.containerId}-clv-overview">
                            <!-- CLV overview will be populated here -->
                        </div>
                        <div class="clv-chart">
                            <canvas id="${this.containerId}-clv-chart"></canvas>
                        </div>
                    </div>
                    <div class="tab-content" id="${this.containerId}-retention">
                        <div class="retention-metrics" id="${this.containerId}-retention-metrics">
                            <!-- Retention metrics will be populated here -->
                        </div>
                        <div class="cohort-heatmap" id="${this.containerId}-cohort-heatmap">
                            <!-- Cohort heatmap will be populated here -->
                        </div>
                    </div>
                </div>
            </div>
        `;
    }
    
    setupEventListeners() {
        const tabs = this.container.querySelectorAll('.tab-btn');
        tabs.forEach(tab => {
            tab.addEventListener('click', (e) => {
                this.switchTab(e.target.dataset.tab);
            });
        });
    }
    
    switchTab(tabName) {
        // Update tab buttons
        this.container.querySelectorAll('.tab-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.tab === tabName);
        });
        
        // Update tab content
        this.container.querySelectorAll('.tab-content').forEach(content => {
            content.classList.toggle('active', content.id.includes(tabName));
        });
        
        // Update chart if needed
        setTimeout(() => {
            this.updateTabContent(tabName);
        }, 100);
    }
    
    updateContent() {
        this.updateSegmentation();
        this.updateCLV();
        this.updateRetention();
    }
    
    updateSegmentation() {
        if (!this.data.segments) return;
        
        this.updateSegmentationChart();
        this.updateSegmentsList();
    }
    
    updateSegmentationChart() {
        const canvas = document.getElementById(`${this.containerId}-segments-chart`);
        if (!canvas || !this.data.segments) return;
        
        if (this.segmentsChart) {
            this.segmentsChart.destroy();
        }
        
        const segments = this.data.segments;
        const labels = segments.map(s => s.name);
        const values = segments.map(s => s.count);
        const colors = ['#007cba', '#28a745', '#ffc107', '#dc3545', '#6f42c1'];
        
        this.segmentsChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: colors.slice(0, labels.length),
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
                                const total = values.reduce((a, b) => a + b, 0);
                                const percentage = ((context.raw / total) * 100).toFixed(1);
                                return `${context.label}: ${context.raw} (${percentage}%)`;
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
    
    updateSegmentsList() {
        const listContainer = document.getElementById(`${this.containerId}-segments-list`);
        if (!listContainer || !this.data.segments) return;
        
        const segments = this.data.segments;
        const total = segments.reduce((sum, s) => sum + s.count, 0);
        
        listContainer.innerHTML = segments.map((segment, index) => {
            const percentage = ((segment.count / total) * 100).toFixed(1);
            const colors = ['#007cba', '#28a745', '#ffc107', '#dc3545', '#6f42c1'];
            
            return `
                <div class="segment-item">
                    <div class="segment-color" style="background: ${colors[index]}"></div>
                    <div class="segment-info">
                        <div class="segment-name">${segment.name}</div>
                        <div class="segment-stats">
                            <span class="segment-count">${segment.count.toLocaleString()} customers</span>
                            <span class="segment-percentage">${percentage}%</span>
                        </div>
                    </div>
                    <div class="segment-revenue">
                        $${(segment.revenue || 0).toLocaleString()}
                    </div>
                </div>
            `;
        }).join('');
    }
    
    updateCLV() {
        if (!this.data.clv) return;
        
        this.updateCLVOverview();
        this.updateCLVChart();
    }
    
    updateCLVOverview() {
        const overview = document.getElementById(`${this.containerId}-clv-overview`);
        if (!overview || !this.data.clv) return;
        
        const clvData = this.data.clv;
        
        overview.innerHTML = `
            <div class="clv-summary">
                <div class="clv-primary">
                    <div class="clv-value">$${(clvData.average || 0).toLocaleString()}</div>
                    <div class="clv-label">Average Customer Lifetime Value</div>
                </div>
                <div class="clv-metrics">
                    <div class="clv-metric">
                        <div class="metric-value">${(clvData.avgOrders || 0).toFixed(1)}</div>
                        <div class="metric-label">Avg Orders</div>
                    </div>
                    <div class="clv-metric">
                        <div class="metric-value">${(clvData.avgLifetime || 0)}</div>
                        <div class="metric-label">Days Active</div>
                    </div>
                    <div class="clv-metric">
                        <div class="metric-value">$${(clvData.avgOrderValue || 0).toLocaleString()}</div>
                        <div class="metric-label">Avg Order Value</div>
                    </div>
                </div>
            </div>
        `;
    }
    
    updateCLVChart() {
        const canvas = document.getElementById(`${this.containerId}-clv-chart`);
        if (!canvas || !this.data.clv || !this.data.clv.distribution) return;
        
        if (this.clvChart) {
            this.clvChart.destroy();
        }
        
        const distribution = this.data.clv.distribution;
        const labels = distribution.map(d => d.range);
        const values = distribution.map(d => d.count);
        
        this.clvChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: '#007cba',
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
    
    updateRetention() {
        if (!this.data.retention) return;
        
        this.updateRetentionMetrics();
        this.updateCohortHeatmap();
    }
    
    updateRetentionMetrics() {
        const metrics = document.getElementById(`${this.containerId}-retention-metrics`);
        if (!metrics || !this.data.retention) return;
        
        const retention = this.data.retention;
        
        metrics.innerHTML = `
            <div class="retention-overview">
                <div class="retention-metric">
                    <div class="metric-value">${(retention.day30 || 0).toFixed(1)}%</div>
                    <div class="metric-label">30-Day Retention</div>
                </div>
                <div class="retention-metric">
                    <div class="metric-value">${(retention.day90 || 0).toFixed(1)}%</div>
                    <div class="metric-label">90-Day Retention</div>
                </div>
                <div class="retention-metric">
                    <div class="metric-value">${(retention.day180 || 0).toFixed(1)}%</div>
                    <div class="metric-label">180-Day Retention</div>
                </div>
            </div>
        `;
    }
    
    updateCohortHeatmap() {
        const heatmap = document.getElementById(`${this.containerId}-cohort-heatmap`);
        if (!heatmap || !this.data.retention || !this.data.retention.cohorts) return;
        
        // For now, show a placeholder for cohort heatmap
        // This would typically be implemented with a specialized library like D3.js
        heatmap.innerHTML = `
            <div class="heatmap-placeholder">
                <div class="placeholder-icon">
                    <span class="dashicons dashicons-chart-area"></span>
                </div>
                <p>Cohort heatmap visualization</p>
                <p class="placeholder-note">Interactive heatmap showing customer retention by cohort</p>
            </div>
        `;
    }
    
    updateTabContent(tabName) {
        if (this[`${tabName}Chart`]) {
            this[`${tabName}Chart`].resize();
        }
    }
    
    destroy() {
        super.destroy();
        
        if (this.segmentsChart) this.segmentsChart.destroy();
        if (this.clvChart) this.clvChart.destroy();
    }
}

/**
 * AI Performance Widget
 * Monitors AI chatbot performance and learning progress
 */
class AIPerformanceWidget extends AnalyticsWidgetBase {
    getWidgetType() {
        return 'ai_performance';
    }
    
    render() {
        this.container.innerHTML = `
            <div class="ai-performance-widget">
                <div class="widget-header">
                    <h3>AI Performance</h3>
                    <div class="performance-score" id="${this.containerId}-overall-score">
                        <div class="score-circle">
                            <svg viewBox="0 0 36 36" class="circular-chart">
                                <path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
                                <path class="circle" stroke-dasharray="0, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
                                <text x="18" y="20.35" class="percentage">--%</text>
                            </svg>
                        </div>
                        <div class="score-label">Overall Performance</div>
                    </div>
                </div>
                <div class="performance-metrics">
                    <div class="metric-item">
                        <div class="metric-name">Response Accuracy</div>
                        <div class="metric-bar">
                            <div class="metric-progress" data-metric="accuracy" style="width: 0%;"></div>
                        </div>
                        <div class="metric-value" id="${this.containerId}-accuracy">--%</div>
                    </div>
                    <div class="metric-item">
                        <div class="metric-name">Response Time</div>
                        <div class="metric-bar">
                            <div class="metric-progress" data-metric="response_time" style="width: 0%;"></div>
                        </div>
                        <div class="metric-value" id="${this.containerId}-response-time">--s</div>
                    </div>
                    <div class="metric-item">
                        <div class="metric-name">User Satisfaction</div>
                        <div class="metric-bar">
                            <div class="metric-progress" data-metric="satisfaction" style="width: 0%;"></div>
                        </div>
                        <div class="metric-value" id="${this.containerId}-satisfaction">--/5</div>
                    </div>
                    <div class="metric-item">
                        <div class="metric-name">Conversation Success</div>
                        <div class="metric-bar">
                            <div class="metric-progress" data-metric="success_rate" style="width: 0%;"></div>
                        </div>
                        <div class="metric-value" id="${this.containerId}-success-rate">--%</div>
                    </div>
                </div>
                <div class="learning-progress">
                    <h4>Learning Progress</h4>
                    <canvas id="${this.containerId}-learning-chart"></canvas>
                </div>
                <div class="ai-insights" id="${this.containerId}-insights">
                    <!-- AI insights will be populated here -->
                </div>
            </div>
        `;
    }
    
    updateContent() {
        if (!this.data) return;
        
        this.updateOverallScore();
        this.updateMetrics();
        this.updateLearningChart();
        this.updateInsights();
    }
    
    updateOverallScore() {
        const scoreCircle = this.container.querySelector('.circle');
        const scoreText = this.container.querySelector('.percentage');
        
        if (scoreCircle && scoreText && this.data.overall_score) {
            const score = this.data.overall_score;
            scoreCircle.style.strokeDasharray = `${score}, 100`;
            scoreText.textContent = `${score}%`;
        }
    }
    
    updateMetrics() {
        const metrics = ['accuracy', 'response_time', 'satisfaction', 'success_rate'];
        
        metrics.forEach(metric => {
            const progressBar = this.container.querySelector(`[data-metric="${metric}"]`);
            const valueElement = document.getElementById(`${this.containerId}-${metric.replace('_', '-')}`);
            
            if (progressBar && valueElement && this.data[metric] !== undefined) {
                const value = this.data[metric];
                
                // Calculate width percentage based on metric type
                let widthPercent = 0;
                let displayValue = '';
                
                switch (metric) {
                    case 'accuracy':
                    case 'success_rate':
                        widthPercent = value;
                        displayValue = `${value}%`;
                        break;
                    case 'response_time':
                        // Assuming response time is in seconds, lower is better
                        widthPercent = Math.max(0, 100 - (value * 20)); // 5s = 0%, 0s = 100%
                        displayValue = `${value}s`;
                        break;
                    case 'satisfaction':
                        widthPercent = (value / 5) * 100;
                        displayValue = `${value}/5`;
                        break;
                }
                
                this.animateProgressBar(progressBar, widthPercent);
                valueElement.textContent = displayValue;
            }
        });
    }
    
    updateLearningChart() {
        const canvas = document.getElementById(`${this.containerId}-learning-chart`);
        if (!canvas || !this.data.learning_history) return;
        
        if (this.learningChart) {
            this.learningChart.destroy();
        }
        
        const history = this.data.learning_history;
        
        this.learningChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: history.dates || [],
                datasets: [{
                    label: 'Accuracy',
                    data: history.accuracy || [],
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
                        min: 70,
                        max: 100,
                        ticks: {
                            callback: (value) => `${value}%`
                        }
                    }
                },
                plugins: {
                    legend: { display: false },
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
    
    updateInsights() {
        const insights = document.getElementById(`${this.containerId}-insights`);
        if (!insights || !this.data.insights) return;
        
        insights.innerHTML = this.data.insights.map(insight => `
            <div class="ai-insight ${insight.type}">
                <div class="insight-icon">
                    <span class="dashicons dashicons-${this.getInsightIcon(insight.type)}"></span>
                </div>
                <div class="insight-content">
                    <div class="insight-title">${insight.title}</div>
                    <div class="insight-description">${insight.description}</div>
                    ${insight.action ? `<div class="insight-action">${insight.action}</div>` : ''}
                </div>
            </div>
        `).join('');
    }
    
    getInsightIcon(type) {
        const icons = {
            improvement: 'arrow-up-alt',
            warning: 'warning',
            suggestion: 'lightbulb',
            achievement: 'awards'
        };
        return icons[type] || 'info';
    }
    
    animateProgressBar(element, targetWidth) {
        const currentWidth = parseFloat(element.style.width) || 0;
        const duration = 1000;
        const startTime = Date.now();
        
        const updateWidth = () => {
            const elapsed = Date.now() - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const width = currentWidth + (targetWidth - currentWidth) * this.easeOutQuart(progress);
            
            element.style.width = `${width}%`;
            
            if (progress < 1) {
                requestAnimationFrame(updateWidth);
            }
        };
        
        requestAnimationFrame(updateWidth);
    }
    
    easeOutQuart(t) {
        return 1 - (--t) * t * t * t;
    }
    
    destroy() {
        super.destroy();
        
        if (this.learningChart) {
            this.learningChart.destroy();
        }
    }
}

/**
 * Activity Feed Widget
 * Real-time stream of user activities and events
 */
class ActivityFeedWidget extends AnalyticsWidgetBase {
    constructor(containerId, config = {}) {
        super(containerId, {
            maxItems: 50,
            showTypes: ['chat', 'purchase', 'view', 'interaction'],
            ...config
        });
    }
    
    getWidgetType() {
        return 'activity_feed';
    }
    
    render() {
        this.container.innerHTML = `
            <div class="activity-feed-widget">
                <div class="widget-header">
                    <h3>Activity Feed</h3>
                    <div class="feed-controls">
                        <select id="${this.containerId}-filter">
                            <option value="all">All Activities</option>
                            <option value="chat">Chat Sessions</option>
                            <option value="purchase">Purchases</option>
                            <option value="view">Page Views</option>
                        </select>
                        <button class="refresh-btn" id="${this.containerId}-refresh">
                            <span class="dashicons dashicons-update"></span>
                        </button>
                    </div>
                </div>
                <div class="activity-list" id="${this.containerId}-list">
                    <!-- Activities will be populated here -->
                </div>
                <div class="feed-footer">
                    <button class="load-more-btn" id="${this.containerId}-load-more">Load More</button>
                </div>
            </div>
        `;
    }
    
    setupEventListeners() {
        const filterSelect = document.getElementById(`${this.containerId}-filter`);
        const refreshBtn = document.getElementById(`${this.containerId}-refresh`);
        const loadMoreBtn = document.getElementById(`${this.containerId}-load-more`);
        
        if (filterSelect) {
            filterSelect.addEventListener('change', (e) => {
                this.config.filter = e.target.value;
                this.loadData();
            });
        }
        
        if (refreshBtn) {
            refreshBtn.addEventListener('click', () => this.loadData());
        }
        
        if (loadMoreBtn) {
            loadMoreBtn.addEventListener('click', () => this.loadMoreActivities());
        }
    }
    
    updateContent() {
        this.updateActivityList();
    }
    
    updateActivityList() {
        const listContainer = document.getElementById(`${this.containerId}-list`);
        if (!listContainer || !this.data.activities) return;
        
        listContainer.innerHTML = this.data.activities.map(activity => 
            this.renderActivityItem(activity)
        ).join('');
    }
    
    renderActivityItem(activity) {
        const timeAgo = this.getTimeAgo(new Date(activity.timestamp));
        const icon = this.getActivityIcon(activity.type);
        const iconClass = this.getActivityIconClass(activity.type);
        
        return `
            <div class="activity-item ${activity.type}" data-activity-id="${activity.id}">
                <div class="activity-icon ${iconClass}">
                    <span class="dashicons dashicons-${icon}"></span>
                </div>
                <div class="activity-content">
                    <div class="activity-title">${activity.title}</div>
                    <div class="activity-description">${activity.description}</div>
                    <div class="activity-meta">
                        <span class="activity-time">${timeAgo}</span>
                        ${activity.user ? `<span class="activity-user">${activity.user}</span>` : ''}
                        ${activity.value ? `<span class="activity-value">${activity.value}</span>` : ''}
                    </div>
                </div>
                <div class="activity-actions">
                    <button class="view-details" title="View Details">
                        <span class="dashicons dashicons-visibility"></span>
                    </button>
                </div>
            </div>
        `;
    }
    
    getActivityIcon(type) {
        const icons = {
            chat: 'format-chat',
            purchase: 'cart',
            view: 'visibility',
            interaction: 'admin-users',
            signup: 'plus-alt',
            error: 'warning'
        };
        return icons[type] || 'marker';
    }
    
    getActivityIconClass(type) {
        const classes = {
            chat: 'chat-icon',
            purchase: 'purchase-icon',
            view: 'view-icon',
            interaction: 'interaction-icon',
            signup: 'signup-icon',
            error: 'error-icon'
        };
        return classes[type] || 'default-icon';
    }
    
    getTimeAgo(date) {
        const now = new Date();
        const diffMs = now - date;
        const diffMins = Math.floor(diffMs / 60000);
        const diffHours = Math.floor(diffMs / 3600000);
        const diffDays = Math.floor(diffMs / 86400000);
        
        if (diffMins < 1) return 'Just now';
        if (diffMins < 60) return `${diffMins}m ago`;
        if (diffHours < 24) return `${diffHours}h ago`;
        if (diffDays < 7) return `${diffDays}d ago`;
        
        return date.toLocaleDateString();
    }
    
    addNewActivity(activity) {
        const listContainer = document.getElementById(`${this.containerId}-list`);
        if (!listContainer) return;
        
        // Add new activity at the top
        const newActivityHtml = this.renderActivityItem(activity);
        listContainer.insertAdjacentHTML('afterbegin', newActivityHtml);
        
        // Add animation class
        const newElement = listContainer.firstChild;
        newElement.classList.add('new-activity');
        
        // Remove animation class after animation completes
        setTimeout(() => {
            newElement.classList.remove('new-activity');
        }, 1000);
        
        // Remove oldest activities if we exceed maxItems
        const items = listContainer.querySelectorAll('.activity-item');
        if (items.length > this.config.maxItems) {
            for (let i = this.config.maxItems; i < items.length; i++) {
                items[i].remove();
            }
        }
    }
    
    async loadMoreActivities() {
        const loadMoreBtn = document.getElementById(`${this.containerId}-load-more`);
        if (loadMoreBtn) {
            loadMoreBtn.textContent = 'Loading...';
            loadMoreBtn.disabled = true;
        }
        
        try {
            const response = await this.makeApiRequest('get_more_activities', {
                offset: this.data.activities ? this.data.activities.length : 0,
                filter: this.config.filter || 'all'
            });
            
            if (response.success && response.data.activities) {
                this.data.activities = [...(this.data.activities || []), ...response.data.activities];
                this.updateActivityList();
            }
        } catch (error) {
            console.error('Error loading more activities:', error);
        } finally {
            if (loadMoreBtn) {
                loadMoreBtn.textContent = 'Load More';
                loadMoreBtn.disabled = false;
            }
        }
    }
}

// Export widgets for global access
window.AnalyticsWidgets = {
    RealTimeMetricsWidget,
    ConversionFunnelWidget,
    CustomerInsightsWidget,
    AIPerformanceWidget,
    ActivityFeedWidget
};

// Utility function to create widget instances
window.createAnalyticsWidget = function(type, containerId, config) {
    const WidgetClass = window.AnalyticsWidgets[type];
    if (WidgetClass) {
        return new WidgetClass(containerId, config);
    } else {
        console.error(`Unknown widget type: ${type}`);
        return null;
    }
};