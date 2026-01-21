/**
 * Predictive Analytics and Forecasting Engine
 * Advanced AI-powered predictions for business intelligence
 */

class PredictiveAnalyticsEngine {
    constructor(config = {}) {
        this.config = {
            apiEndpoint: window.convertyBotFrontend?.analyticsUrl || window.ajaxurl,
            nonce: window.convertyBotFrontend?.nonce || '',
            forecastModels: ['linear', 'polynomial', 'exponential', 'seasonal', 'arima'],
            predictionTypes: ['revenue', 'customers', 'churn', 'ltv', 'demand', 'trends'],
            confidenceIntervals: [0.80, 0.90, 0.95],
            maxForecastPeriods: 365,
            defaultForecastPeriods: 90,
            ...config
        };

        this.models = {};
        this.predictions = {};
        this.forecasts = {};
        this.charts = {};
        this.trainingData = {};
        this.modelPerformance = {};

        this.init();
    }

    /**
     * Initialize predictive analytics engine
     */
    init() {
        this.setupPredictiveUI();
        this.loadHistoricalData();
        this.setupModelTraining();
        this.setupEventListeners();
    }

    /**
     * Setup predictive analytics UI
     */
    setupPredictiveUI() {
        const container = document.getElementById('predictive-analytics-container');
        if (!container) return;

        container.innerHTML = `
            <div class="predictive-analytics-engine">
                <div class="engine-header">
                    <h2>Predictive Analytics & Forecasting</h2>
                    <div class="engine-controls">
                        <div class="model-status">
                            <div class="status-indicator" id="model-status">
                                <span class="status-dot"></span>
                                <span class="status-text">Models Loading...</span>
                            </div>
                        </div>
                        <div class="engine-actions">
                            <button class="retrain-models" title="Retrain Models">
                                <span class="dashicons dashicons-update"></span>
                                Retrain Models
                            </button>
                            <button class="export-predictions" title="Export Predictions">
                                <span class="dashicons dashicons-download"></span>
                                Export
                            </button>
                        </div>
                    </div>
                </div>

                <div class="prediction-dashboard">
                    <!-- Quick Insights Panel -->
                    <div class="insights-panel">
                        <h3>AI Insights & Predictions</h3>
                        <div class="insight-cards">
                            <div class="insight-card revenue-forecast">
                                <div class="card-icon">
                                    <span class="dashicons dashicons-chart-line"></span>
                                </div>
                                <div class="card-content">
                                    <h4>Revenue Forecast</h4>
                                    <div class="prediction-value" id="revenue-prediction">
                                        <span class="value">$47,230</span>
                                        <span class="confidence">95% confidence</span>
                                    </div>
                                    <div class="prediction-change">
                                        <span class="change-indicator positive">↗</span>
                                        <span class="change-text">15% increase expected</span>
                                    </div>
                                </div>
                            </div>

                            <div class="insight-card customer-forecast">
                                <div class="card-icon">
                                    <span class="dashicons dashicons-groups"></span>
                                </div>
                                <div class="card-content">
                                    <h4>Customer Growth</h4>
                                    <div class="prediction-value" id="customer-prediction">
                                        <span class="value">+127</span>
                                        <span class="confidence">87% confidence</span>
                                    </div>
                                    <div class="prediction-change">
                                        <span class="change-indicator positive">↗</span>
                                        <span class="change-text">New customers next month</span>
                                    </div>
                                </div>
                            </div>

                            <div class="insight-card churn-forecast">
                                <div class="card-icon">
                                    <span class="dashicons dashicons-warning"></span>
                                </div>
                                <div class="card-content">
                                    <h4>Churn Risk</h4>
                                    <div class="prediction-value" id="churn-prediction">
                                        <span class="value">23</span>
                                        <span class="confidence">92% confidence</span>
                                    </div>
                                    <div class="prediction-change">
                                        <span class="change-indicator negative">↘</span>
                                        <span class="change-text">At-risk customers</span>
                                    </div>
                                </div>
                            </div>

                            <div class="insight-card ai-forecast">
                                <div class="card-icon">
                                    <span class="dashicons dashicons-superhero"></span>
                                </div>
                                <div class="card-content">
                                    <h4>AI Performance</h4>
                                    <div class="prediction-value" id="ai-prediction">
                                        <span class="value">94.2%</span>
                                        <span class="confidence">91% confidence</span>
                                    </div>
                                    <div class="prediction-change">
                                        <span class="change-indicator positive">↗</span>
                                        <span class="change-text">Accuracy improvement</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Advanced Forecasting Tools -->
                    <div class="forecasting-tools">
                        <div class="tool-tabs">
                            <button class="tool-tab active" data-tool="revenue">Revenue Forecasting</button>
                            <button class="tool-tab" data-tool="demand">Demand Prediction</button>
                            <button class="tool-tab" data-tool="churn">Churn Analysis</button>
                            <button class="tool-tab" data-tool="trends">Trend Analysis</button>
                            <button class="tool-tab" data-tool="scenarios">Scenario Planning</button>
                        </div>

                        <!-- Revenue Forecasting Tool -->
                        <div class="tool-content active" id="revenue-forecasting">
                            <div class="forecasting-controls">
                                <div class="control-group">
                                    <label>Forecast Period</label>
                                    <select id="revenue-forecast-period">
                                        <option value="30">Next 30 days</option>
                                        <option value="90" selected>Next 90 days</option>
                                        <option value="180">Next 6 months</option>
                                        <option value="365">Next year</option>
                                    </select>
                                </div>
                                <div class="control-group">
                                    <label>Model Type</label>
                                    <select id="revenue-forecast-model">
                                        <option value="auto">Auto Select</option>
                                        <option value="linear">Linear Regression</option>
                                        <option value="polynomial">Polynomial</option>
                                        <option value="seasonal">Seasonal ARIMA</option>
                                        <option value="ensemble">Ensemble Model</option>
                                    </select>
                                </div>
                                <div class="control-group">
                                    <label>Confidence Level</label>
                                    <select id="revenue-confidence">
                                        <option value="0.80">80%</option>
                                        <option value="0.90" selected>90%</option>
                                        <option value="0.95">95%</option>
                                    </select>
                                </div>
                                <button class="generate-forecast">Generate Forecast</button>
                            </div>
                            
                            <div class="forecast-visualization">
                                <div class="chart-container">
                                    <canvas id="revenue-forecast-chart"></canvas>
                                </div>
                                <div class="forecast-summary" id="revenue-forecast-summary">
                                    <!-- Forecast summary will be populated here -->
                                </div>
                            </div>

                            <div class="forecast-accuracy">
                                <h4>Model Performance</h4>
                                <div class="accuracy-metrics" id="revenue-accuracy-metrics">
                                    <!-- Accuracy metrics will be populated here -->
                                </div>
                            </div>
                        </div>

                        <!-- Demand Prediction Tool -->
                        <div class="tool-content" id="demand-prediction">
                            <div class="demand-controls">
                                <div class="product-selector">
                                    <label>Select Products</label>
                                    <div class="product-multiselect" id="demand-products">
                                        <!-- Product options will be populated here -->
                                    </div>
                                </div>
                                <div class="seasonality-controls">
                                    <label>
                                        <input type="checkbox" id="include-seasonality" checked>
                                        Include Seasonal Patterns
                                    </label>
                                    <label>
                                        <input type="checkbox" id="include-events" checked>
                                        Include Marketing Events
                                    </label>
                                </div>
                                <button class="predict-demand">Predict Demand</button>
                            </div>

                            <div class="demand-visualization">
                                <div class="demand-heatmap">
                                    <canvas id="demand-heatmap-chart"></canvas>
                                </div>
                                <div class="demand-insights" id="demand-insights">
                                    <!-- Demand insights will be populated here -->
                                </div>
                            </div>
                        </div>

                        <!-- Churn Analysis Tool -->
                        <div class="tool-content" id="churn-analysis">
                            <div class="churn-controls">
                                <div class="churn-timeframe">
                                    <label>Prediction Window</label>
                                    <select id="churn-window">
                                        <option value="30">Next 30 days</option>
                                        <option value="60">Next 60 days</option>
                                        <option value="90" selected>Next 90 days</option>
                                    </select>
                                </div>
                                <div class="risk-threshold">
                                    <label>Risk Threshold</label>
                                    <input type="range" id="churn-threshold" min="0" max="1" step="0.1" value="0.7">
                                    <span id="churn-threshold-value">70%</span>
                                </div>
                                <button class="analyze-churn">Analyze Churn Risk</button>
                            </div>

                            <div class="churn-visualization">
                                <div class="risk-distribution">
                                    <canvas id="churn-risk-chart"></canvas>
                                </div>
                                <div class="at-risk-customers">
                                    <h4>High-Risk Customers</h4>
                                    <div class="customers-list" id="high-risk-customers">
                                        <!-- High-risk customers will be populated here -->
                                    </div>
                                </div>
                            </div>

                            <div class="churn-recommendations">
                                <h4>Retention Strategies</h4>
                                <div class="strategies-list" id="retention-strategies">
                                    <!-- Retention strategies will be populated here -->
                                </div>
                            </div>
                        </div>

                        <!-- Trend Analysis Tool -->
                        <div class="tool-content" id="trend-analysis">
                            <div class="trend-controls">
                                <div class="trend-metrics">
                                    <label>Select Metrics</label>
                                    <div class="metrics-selector">
                                        <label><input type="checkbox" value="sessions" checked> Sessions</label>
                                        <label><input type="checkbox" value="conversions" checked> Conversions</label>
                                        <label><input type="checkbox" value="revenue" checked> Revenue</label>
                                        <label><input type="checkbox" value="aov" checked> Average Order Value</label>
                                        <label><input type="checkbox" value="clv" checked> Customer Lifetime Value</label>
                                    </div>
                                </div>
                                <div class="trend-period">
                                    <label>Analysis Period</label>
                                    <select id="trend-period">
                                        <option value="90">Last 90 days</option>
                                        <option value="180">Last 6 months</option>
                                        <option value="365" selected>Last year</option>
                                    </select>
                                </div>
                                <button class="analyze-trends">Analyze Trends</button>
                            </div>

                            <div class="trend-visualization">
                                <div class="trends-chart">
                                    <canvas id="trends-analysis-chart"></canvas>
                                </div>
                                <div class="trend-insights">
                                    <div class="trend-summary" id="trend-summary">
                                        <!-- Trend summary will be populated here -->
                                    </div>
                                    <div class="anomalies-detected" id="anomalies-detected">
                                        <!-- Detected anomalies will be populated here -->
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Scenario Planning Tool -->
                        <div class="tool-content" id="scenario-planning">
                            <div class="scenario-builder">
                                <h4>Build Scenarios</h4>
                                <div class="scenarios-list" id="scenarios-list">
                                    <div class="scenario-item">
                                        <div class="scenario-header">
                                            <h5>Baseline Scenario</h5>
                                            <div class="scenario-actions">
                                                <button class="duplicate-scenario">Duplicate</button>
                                                <button class="delete-scenario">Delete</button>
                                            </div>
                                        </div>
                                        <div class="scenario-parameters">
                                            <div class="parameter-group">
                                                <label>Marketing Spend Change</label>
                                                <input type="range" class="scenario-param" data-param="marketing_spend" min="-50" max="100" value="0">
                                                <span class="param-value">0%</span>
                                            </div>
                                            <div class="parameter-group">
                                                <label>Price Change</label>
                                                <input type="range" class="scenario-param" data-param="price_change" min="-30" max="30" value="0">
                                                <span class="param-value">0%</span>
                                            </div>
                                            <div class="parameter-group">
                                                <label>Product Launch Impact</label>
                                                <input type="range" class="scenario-param" data-param="product_impact" min="0" max="50" value="0">
                                                <span class="param-value">0%</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <button class="add-scenario">Add Scenario</button>
                            </div>

                            <div class="scenario-results">
                                <div class="scenarios-comparison">
                                    <canvas id="scenarios-comparison-chart"></canvas>
                                </div>
                                <div class="scenario-summary" id="scenario-summary">
                                    <!-- Scenario comparison summary will be populated here -->
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Model Performance Dashboard -->
                    <div class="model-performance-dashboard">
                        <h3>Model Performance & Accuracy</h3>
                        <div class="performance-grid">
                            <div class="performance-card">
                                <h4>Revenue Forecasting</h4>
                                <div class="performance-metrics">
                                    <div class="metric">
                                        <span class="metric-label">MAPE</span>
                                        <span class="metric-value" id="revenue-mape">8.2%</span>
                                    </div>
                                    <div class="metric">
                                        <span class="metric-label">R²</span>
                                        <span class="metric-value" id="revenue-r2">0.94</span>
                                    </div>
                                    <div class="metric">
                                        <span class="metric-label">Last Updated</span>
                                        <span class="metric-value" id="revenue-updated">2h ago</span>
                                    </div>
                                </div>
                                <div class="accuracy-trend">
                                    <canvas id="revenue-accuracy-trend"></canvas>
                                </div>
                            </div>

                            <div class="performance-card">
                                <h4>Churn Prediction</h4>
                                <div class="performance-metrics">
                                    <div class="metric">
                                        <span class="metric-label">Precision</span>
                                        <span class="metric-value" id="churn-precision">89.5%</span>
                                    </div>
                                    <div class="metric">
                                        <span class="metric-label">Recall</span>
                                        <span class="metric-value" id="churn-recall">92.1%</span>
                                    </div>
                                    <div class="metric">
                                        <span class="metric-label">F1 Score</span>
                                        <span class="metric-value" id="churn-f1">0.907</span>
                                    </div>
                                </div>
                                <div class="confusion-matrix">
                                    <canvas id="churn-confusion-matrix"></canvas>
                                </div>
                            </div>

                            <div class="performance-card">
                                <h4>Demand Prediction</h4>
                                <div class="performance-metrics">
                                    <div class="metric">
                                        <span class="metric-label">MAE</span>
                                        <span class="metric-value" id="demand-mae">12.3</span>
                                    </div>
                                    <div class="metric">
                                        <span class="metric-label">RMSE</span>
                                        <span class="metric-value" id="demand-rmse">18.7</span>
                                    </div>
                                    <div class="metric">
                                        <span class="metric-label">Accuracy</span>
                                        <span class="metric-value" id="demand-accuracy">87.4%</span>
                                    </div>
                                </div>
                            </div>

                            <div class="performance-card">
                                <h4>Overall AI Health</h4>
                                <div class="ai-health-score">
                                    <div class="health-circle">
                                        <svg viewBox="0 0 36 36" class="circular-chart">
                                            <path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
                                            <path class="circle" stroke-dasharray="87, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
                                            <text x="18" y="20.35" class="percentage">87%</text>
                                        </svg>
                                    </div>
                                    <div class="health-status">Excellent</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;

        this.setupEventListeners();
    }

    /**
     * Setup event listeners
     */
    setupEventListeners() {
        // Tool tab switching
        document.querySelectorAll('.tool-tab').forEach(tab => {
            tab.addEventListener('click', (e) => {
                this.switchTool(e.target.dataset.tool);
            });
        });

        // Forecast generation
        document.querySelector('.generate-forecast')?.addEventListener('click', () => {
            this.generateRevenueForecast();
        });

        // Demand prediction
        document.querySelector('.predict-demand')?.addEventListener('click', () => {
            this.predictDemand();
        });

        // Churn analysis
        document.querySelector('.analyze-churn')?.addEventListener('click', () => {
            this.analyzeChurn();
        });

        // Trend analysis
        document.querySelector('.analyze-trends')?.addEventListener('click', () => {
            this.analyzeTrends();
        });

        // Model retraining
        document.querySelector('.retrain-models')?.addEventListener('click', () => {
            this.retrainModels();
        });

        // Export predictions
        document.querySelector('.export-predictions')?.addEventListener('click', () => {
            this.exportPredictions();
        });

        // Scenario parameters
        document.querySelectorAll('.scenario-param').forEach(param => {
            param.addEventListener('input', (e) => {
                this.updateScenarioParam(e.target);
            });
        });

        // Churn threshold
        document.getElementById('churn-threshold')?.addEventListener('input', (e) => {
            document.getElementById('churn-threshold-value').textContent = 
                Math.round(e.target.value * 100) + '%';
        });
    }

    /**
     * Load historical data for model training
     */
    async loadHistoricalData() {
        try {
            const response = await this.makeApiRequest('get_historical_data', {
                period: '365' // Get last year of data
            });

            if (response.success) {
                this.trainingData = response.data;
                this.updateModelStatus('ready', 'Models Ready');
                await this.initializeModels();
            }
        } catch (error) {
            console.error('Error loading historical data:', error);
            this.updateModelStatus('error', 'Data Loading Failed');
        }
    }

    /**
     * Initialize predictive models
     */
    async initializeModels() {
        try {
            this.updateModelStatus('training', 'Training Models...');

            const response = await this.makeApiRequest('initialize_models', {
                training_data: JSON.stringify(this.trainingData)
            });

            if (response.success) {
                this.models = response.data.models;
                this.modelPerformance = response.data.performance;
                this.updateModelStatus('ready', 'Models Ready');
                this.updatePerformanceMetrics();
                this.generateInitialPredictions();
            }
        } catch (error) {
            console.error('Error initializing models:', error);
            this.updateModelStatus('error', 'Model Training Failed');
        }
    }

    /**
     * Switch between prediction tools
     */
    switchTool(toolName) {
        // Update tab buttons
        document.querySelectorAll('.tool-tab').forEach(tab => {
            tab.classList.toggle('active', tab.dataset.tool === toolName);
        });

        // Update content sections
        document.querySelectorAll('.tool-content').forEach(content => {
            const isActive = content.id === `${toolName.replace('_', '-')}`;
            content.classList.toggle('active', isActive);
        });

        // Load tool-specific data
        this.loadToolData(toolName);
    }

    /**
     * Generate revenue forecast
     */
    async generateRevenueForecast() {
        const period = document.getElementById('revenue-forecast-period')?.value || '90';
        const model = document.getElementById('revenue-forecast-model')?.value || 'auto';
        const confidence = document.getElementById('revenue-confidence')?.value || '0.90';

        try {
            const response = await this.makeApiRequest('generate_revenue_forecast', {
                period,
                model,
                confidence_level: confidence
            });

            if (response.success) {
                this.renderRevenueForecast(response.data);
                this.updateForecastSummary(response.data);
                this.updateAccuracyMetrics(response.data.performance);
            }
        } catch (error) {
            console.error('Error generating revenue forecast:', error);
        }
    }

    /**
     * Render revenue forecast chart
     */
    renderRevenueForecast(forecastData) {
        const canvas = document.getElementById('revenue-forecast-chart');
        if (!canvas) return;

        if (this.charts.revenueForecast) {
            this.charts.revenueForecast.destroy();
        }

        const historical = forecastData.historical || [];
        const predictions = forecastData.predictions || [];
        const upperBound = forecastData.upper_bound || [];
        const lowerBound = forecastData.lower_bound || [];

        this.charts.revenueForecast = new Chart(canvas, {
            type: 'line',
            data: {
                labels: [...historical.map(h => h.date), ...predictions.map(p => p.date)],
                datasets: [
                    {
                        label: 'Historical Revenue',
                        data: historical.map(h => ({ x: h.date, y: h.value })),
                        borderColor: '#007cba',
                        backgroundColor: 'transparent',
                        pointRadius: 2,
                        borderWidth: 2
                    },
                    {
                        label: 'Predicted Revenue',
                        data: predictions.map(p => ({ x: p.date, y: p.value })),
                        borderColor: '#28a745',
                        backgroundColor: 'transparent',
                        borderDash: [5, 5],
                        pointRadius: 3,
                        borderWidth: 2
                    },
                    {
                        label: 'Upper Bound',
                        data: upperBound.map(u => ({ x: u.date, y: u.value })),
                        borderColor: 'rgba(40, 167, 69, 0.3)',
                        backgroundColor: 'rgba(40, 167, 69, 0.1)',
                        fill: '+1',
                        pointRadius: 0,
                        borderWidth: 1
                    },
                    {
                        label: 'Lower Bound',
                        data: lowerBound.map(l => ({ x: l.date, y: l.value })),
                        borderColor: 'rgba(40, 167, 69, 0.3)',
                        backgroundColor: 'transparent',
                        pointRadius: 0,
                        borderWidth: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index'
                },
                plugins: {
                    title: {
                        display: true,
                        text: 'Revenue Forecast with Confidence Intervals'
                    },
                    legend: {
                        display: true,
                        position: 'top'
                    }
                },
                scales: {
                    x: {
                        type: 'time',
                        time: {
                            unit: 'day'
                        },
                        title: {
                            display: true,
                            text: 'Date'
                        }
                    },
                    y: {
                        title: {
                            display: true,
                            text: 'Revenue ($)'
                        },
                        ticks: {
                            callback: (value) => `$${value.toLocaleString()}`
                        }
                    }
                }
            }
        });
    }

    /**
     * Predict product demand
     */
    async predictDemand() {
        const selectedProducts = this.getSelectedProducts();
        const includeSeasonality = document.getElementById('include-seasonality')?.checked;
        const includeEvents = document.getElementById('include-events')?.checked;

        try {
            const response = await this.makeApiRequest('predict_demand', {
                products: JSON.stringify(selectedProducts),
                include_seasonality: includeSeasonality,
                include_events: includeEvents
            });

            if (response.success) {
                this.renderDemandHeatmap(response.data);
                this.updateDemandInsights(response.data);
            }
        } catch (error) {
            console.error('Error predicting demand:', error);
        }
    }

    /**
     * Analyze churn risk
     */
    async analyzeChurn() {
        const window = document.getElementById('churn-window')?.value || '90';
        const threshold = document.getElementById('churn-threshold')?.value || '0.7';

        try {
            const response = await this.makeApiRequest('analyze_churn', {
                prediction_window: window,
                risk_threshold: threshold
            });

            if (response.success) {
                this.renderChurnRiskChart(response.data);
                this.updateHighRiskCustomers(response.data.high_risk_customers);
                this.generateRetentionStrategies(response.data.strategies);
            }
        } catch (error) {
            console.error('Error analyzing churn:', error);
        }
    }

    /**
     * Analyze trends and anomalies
     */
    async analyzeTrends() {
        const selectedMetrics = this.getSelectedMetrics();
        const period = document.getElementById('trend-period')?.value || '365';

        try {
            const response = await this.makeApiRequest('analyze_trends', {
                metrics: JSON.stringify(selectedMetrics),
                period: period
            });

            if (response.success) {
                this.renderTrendsChart(response.data);
                this.updateTrendSummary(response.data.summary);
                this.highlightAnomalies(response.data.anomalies);
            }
        } catch (error) {
            console.error('Error analyzing trends:', error);
        }
    }

    /**
     * Update model status indicator
     */
    updateModelStatus(status, message) {
        const statusIndicator = document.getElementById('model-status');
        if (!statusIndicator) return;

        const dot = statusIndicator.querySelector('.status-dot');
        const text = statusIndicator.querySelector('.status-text');

        // Remove all status classes
        dot.className = 'status-dot';
        
        // Add appropriate status class
        switch (status) {
            case 'ready':
                dot.classList.add('ready');
                break;
            case 'training':
                dot.classList.add('training');
                break;
            case 'error':
                dot.classList.add('error');
                break;
            default:
                dot.classList.add('loading');
        }

        text.textContent = message;
    }

    /**
     * Generate initial predictions for insight cards
     */
    async generateInitialPredictions() {
        try {
            const response = await this.makeApiRequest('get_initial_predictions');
            
            if (response.success) {
                this.updateInsightCards(response.data);
            }
        } catch (error) {
            console.error('Error generating initial predictions:', error);
        }
    }

    /**
     * Update insight cards with prediction data
     */
    updateInsightCards(predictions) {
        // Update revenue prediction
        const revenuePrediction = document.getElementById('revenue-prediction');
        if (revenuePrediction && predictions.revenue) {
            revenuePrediction.querySelector('.value').textContent = 
                `$${predictions.revenue.value.toLocaleString()}`;
            revenuePrediction.querySelector('.confidence').textContent = 
                `${Math.round(predictions.revenue.confidence * 100)}% confidence`;
        }

        // Update customer prediction
        const customerPrediction = document.getElementById('customer-prediction');
        if (customerPrediction && predictions.customers) {
            customerPrediction.querySelector('.value').textContent = 
                `+${predictions.customers.value.toLocaleString()}`;
            customerPrediction.querySelector('.confidence').textContent = 
                `${Math.round(predictions.customers.confidence * 100)}% confidence`;
        }

        // Update churn prediction
        const churnPrediction = document.getElementById('churn-prediction');
        if (churnPrediction && predictions.churn) {
            churnPrediction.querySelector('.value').textContent = 
                predictions.churn.high_risk_count.toString();
            churnPrediction.querySelector('.confidence').textContent = 
                `${Math.round(predictions.churn.confidence * 100)}% confidence`;
        }

        // Update AI prediction
        const aiPrediction = document.getElementById('ai-prediction');
        if (aiPrediction && predictions.ai_performance) {
            aiPrediction.querySelector('.value').textContent = 
                `${predictions.ai_performance.predicted_accuracy.toFixed(1)}%`;
            aiPrediction.querySelector('.confidence').textContent = 
                `${Math.round(predictions.ai_performance.confidence * 100)}% confidence`;
        }
    }

    /**
     * Update performance metrics
     */
    updatePerformanceMetrics() {
        if (!this.modelPerformance) return;

        // Revenue forecasting metrics
        if (this.modelPerformance.revenue) {
            document.getElementById('revenue-mape').textContent = 
                `${this.modelPerformance.revenue.mape.toFixed(1)}%`;
            document.getElementById('revenue-r2').textContent = 
                this.modelPerformance.revenue.r_squared.toFixed(3);
        }

        // Churn prediction metrics
        if (this.modelPerformance.churn) {
            document.getElementById('churn-precision').textContent = 
                `${(this.modelPerformance.churn.precision * 100).toFixed(1)}%`;
            document.getElementById('churn-recall').textContent = 
                `${(this.modelPerformance.churn.recall * 100).toFixed(1)}%`;
            document.getElementById('churn-f1').textContent = 
                this.modelPerformance.churn.f1_score.toFixed(3);
        }

        // Demand prediction metrics
        if (this.modelPerformance.demand) {
            document.getElementById('demand-mae').textContent = 
                this.modelPerformance.demand.mae.toFixed(1);
            document.getElementById('demand-rmse').textContent = 
                this.modelPerformance.demand.rmse.toFixed(1);
            document.getElementById('demand-accuracy').textContent = 
                `${(this.modelPerformance.demand.accuracy * 100).toFixed(1)}%`;
        }
    }

    /**
     * Retrain all models
     */
    async retrainModels() {
        this.updateModelStatus('training', 'Retraining Models...');

        try {
            const response = await this.makeApiRequest('retrain_models');
            
            if (response.success) {
                this.models = response.data.models;
                this.modelPerformance = response.data.performance;
                this.updateModelStatus('ready', 'Models Updated');
                this.updatePerformanceMetrics();
                this.generateInitialPredictions();
            }
        } catch (error) {
            console.error('Error retraining models:', error);
            this.updateModelStatus('error', 'Retraining Failed');
        }
    }

    /**
     * Export predictions data
     */
    exportPredictions() {
        if (window.analyticsExportManager) {
            window.analyticsExportManager.quickExport('excel', 'predictions');
        }
    }

    /**
     * Get selected products for demand prediction
     */
    getSelectedProducts() {
        const checkboxes = document.querySelectorAll('#demand-products input:checked');
        return Array.from(checkboxes).map(cb => cb.value);
    }

    /**
     * Get selected metrics for trend analysis
     */
    getSelectedMetrics() {
        const checkboxes = document.querySelectorAll('.metrics-selector input:checked');
        return Array.from(checkboxes).map(cb => cb.value);
    }

    /**
     * Update scenario parameter
     */
    updateScenarioParam(input) {
        const value = input.value;
        const valueSpan = input.nextElementSibling;
        valueSpan.textContent = `${value}%`;
        
        // Update scenario calculation
        this.calculateScenarioImpact();
    }

    /**
     * Calculate scenario impact
     */
    async calculateScenarioImpact() {
        const scenarios = this.gatherScenarioData();
        
        try {
            const response = await this.makeApiRequest('calculate_scenario_impact', {
                scenarios: JSON.stringify(scenarios)
            });
            
            if (response.success) {
                this.renderScenarioComparison(response.data);
            }
        } catch (error) {
            console.error('Error calculating scenario impact:', error);
        }
    }

    /**
     * Gather scenario data from UI
     */
    gatherScenarioData() {
        const scenarios = [];
        const scenarioItems = document.querySelectorAll('.scenario-item');
        
        scenarioItems.forEach((item, index) => {
            const params = {};
            const paramInputs = item.querySelectorAll('.scenario-param');
            
            paramInputs.forEach(input => {
                params[input.dataset.param] = parseFloat(input.value);
            });
            
            scenarios.push({
                id: index,
                name: item.querySelector('h5').textContent,
                parameters: params
            });
        });
        
        return scenarios;
    }

    /**
     * Load tool-specific data
     */
    async loadToolData(toolName) {
        switch (toolName) {
            case 'demand':
                this.loadProductsForDemand();
                break;
            case 'churn':
                // Churn analysis data is loaded on demand
                break;
            case 'trends':
                // Trend analysis is triggered by user action
                break;
            case 'scenarios':
                // Scenario planning is interactive
                break;
        }
    }

    /**
     * Load products for demand prediction
     */
    async loadProductsForDemand() {
        try {
            const response = await this.makeApiRequest('get_products_for_demand');
            
            if (response.success) {
                this.renderProductSelector(response.data.products);
            }
        } catch (error) {
            console.error('Error loading products:', error);
        }
    }

    /**
     * Render product selector for demand prediction
     */
    renderProductSelector(products) {
        const container = document.getElementById('demand-products');
        if (!container) return;

        container.innerHTML = products.map(product => `
            <label class="product-option">
                <input type="checkbox" value="${product.id}" ${product.selected ? 'checked' : ''}>
                <span class="product-name">${product.name}</span>
                <span class="product-sales">${product.sales} sales</span>
            </label>
        `).join('');
    }

    /**
     * Make API request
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

        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }

        return await response.json();
    }

    /**
     * Clean up resources
     */
    destroy() {
        Object.values(this.charts).forEach(chart => {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        });
        
        this.charts = {};
        this.models = {};
        this.predictions = {};
        this.forecasts = {};
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('predictive-analytics-container')) {
        window.predictiveAnalytics = new PredictiveAnalyticsEngine();
    }
});

// Export for global access
window.PredictiveAnalyticsEngine = PredictiveAnalyticsEngine;