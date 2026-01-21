/**
 * Advanced Customer Segmentation and Cohort Analysis
 * Provides sophisticated customer analytics and behavioral insights
 */

class CustomerSegmentationAnalyzer {
    constructor(config = {}) {
        this.config = {
            apiEndpoint: window.convertyBotFrontend?.analyticsUrl || window.ajaxurl,
            nonce: window.convertyBotFrontend?.nonce || '',
            segmentationMethods: ['rfm', 'behavioral', 'demographic', 'psychographic'],
            cohortPeriods: ['daily', 'weekly', 'monthly'],
            defaultCohortPeriod: 'monthly',
            maxCohortPeriods: 12,
            ...config
        };

        this.segmentData = {};
        this.cohortData = {};
        this.charts = {};
        this.activeAnalysis = null;

        this.init();
    }

    /**
     * Initialize segmentation analyzer
     */
    init() {
        this.setupSegmentationUI();
        this.loadSegmentationData();
        this.setupEventListeners();
    }

    /**
     * Setup segmentation analysis UI
     */
    setupSegmentationUI() {
        const container = document.getElementById('customer-segmentation-container');
        if (!container) return;

        container.innerHTML = `
            <div class="segmentation-analyzer">
                <div class="analyzer-header">
                    <h2>Customer Segmentation & Cohort Analysis</h2>
                    <div class="analyzer-controls">
                        <div class="analysis-tabs">
                            <button class="analysis-tab active" data-analysis="rfm">RFM Analysis</button>
                            <button class="analysis-tab" data-analysis="behavioral">Behavioral</button>
                            <button class="analysis-tab" data-analysis="cohort">Cohort Analysis</button>
                            <button class="analysis-tab" data-analysis="advanced">Advanced</button>
                        </div>
                        <div class="analyzer-actions">
                            <button class="refresh-analysis" title="Refresh Analysis">
                                <span class="dashicons dashicons-update"></span>
                            </button>
                            <button class="export-segments" title="Export Segments">
                                <span class="dashicons dashicons-download"></span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- RFM Analysis -->
                <div class="analysis-content active" id="rfm-analysis">
                    <div class="rfm-overview">
                        <div class="rfm-metrics">
                            <div class="rfm-metric">
                                <div class="metric-icon recency">R</div>
                                <div class="metric-info">
                                    <h4>Recency</h4>
                                    <p>Days since last purchase</p>
                                    <div class="metric-range" id="recency-range">1-365 days</div>
                                </div>
                            </div>
                            <div class="rfm-metric">
                                <div class="metric-icon frequency">F</div>
                                <div class="metric-info">
                                    <h4>Frequency</h4>
                                    <p>Number of purchases</p>
                                    <div class="metric-range" id="frequency-range">1-50+ orders</div>
                                </div>
                            </div>
                            <div class="rfm-metric">
                                <div class="metric-icon monetary">M</div>
                                <div class="metric-info">
                                    <h4>Monetary</h4>
                                    <p>Total spend amount</p>
                                    <div class="metric-range" id="monetary-range">$10-$10,000+</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rfm-visualization">
                        <div class="rfm-3d-cube">
                            <canvas id="rfm-3d-chart" width="500" height="400"></canvas>
                        </div>
                        <div class="rfm-segments">
                            <h3>Customer Segments</h3>
                            <div class="segments-grid" id="rfm-segments-grid">
                                <!-- RFM segments will be populated here -->
                            </div>
                        </div>
                    </div>

                    <div class="rfm-details">
                        <div class="segment-breakdown">
                            <h3>Segment Breakdown</h3>
                            <div class="breakdown-chart">
                                <canvas id="rfm-breakdown-chart"></canvas>
                            </div>
                        </div>
                        <div class="segment-recommendations">
                            <h3>Recommended Actions</h3>
                            <div class="recommendations-list" id="rfm-recommendations">
                                <!-- Recommendations will be populated here -->
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Behavioral Analysis -->
                <div class="analysis-content" id="behavioral-analysis">
                    <div class="behavioral-filters">
                        <div class="filter-group">
                            <label>Behavior Type</label>
                            <select id="behavior-type">
                                <option value="engagement">Engagement Patterns</option>
                                <option value="journey">Customer Journey</option>
                                <option value="interaction">Interaction Style</option>
                                <option value="channel">Channel Preference</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label>Time Period</label>
                            <select id="behavior-period">
                                <option value="30">Last 30 days</option>
                                <option value="90">Last 90 days</option>
                                <option value="180">Last 6 months</option>
                                <option value="365">Last year</option>
                            </select>
                        </div>
                    </div>

                    <div class="behavioral-visualization">
                        <div class="behavior-clusters">
                            <canvas id="behavioral-clusters-chart"></canvas>
                        </div>
                        <div class="behavior-patterns">
                            <div class="pattern-analysis" id="behavior-patterns-list">
                                <!-- Behavior patterns will be populated here -->
                            </div>
                        </div>
                    </div>

                    <div class="behavioral-insights">
                        <div class="journey-flow">
                            <h3>Customer Journey Flow</h3>
                            <div class="flow-diagram" id="journey-flow-diagram">
                                <!-- Journey flow will be rendered here -->
                            </div>
                        </div>
                        <div class="engagement-heatmap">
                            <h3>Engagement Heatmap</h3>
                            <div class="heatmap-container" id="engagement-heatmap">
                                <!-- Engagement heatmap will be rendered here -->
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cohort Analysis -->
                <div class="analysis-content" id="cohort-analysis">
                    <div class="cohort-controls">
                        <div class="cohort-settings">
                            <div class="setting-group">
                                <label>Cohort Period</label>
                                <select id="cohort-period">
                                    <option value="weekly">Weekly Cohorts</option>
                                    <option value="monthly" selected>Monthly Cohorts</option>
                                    <option value="quarterly">Quarterly Cohorts</option>
                                </select>
                            </div>
                            <div class="setting-group">
                                <label>Metric</label>
                                <select id="cohort-metric">
                                    <option value="retention">Retention Rate</option>
                                    <option value="revenue">Revenue per Cohort</option>
                                    <option value="frequency">Purchase Frequency</option>
                                    <option value="ltv">Lifetime Value</option>
                                </select>
                            </div>
                            <div class="setting-group">
                                <label>Periods to Show</label>
                                <select id="cohort-periods">
                                    <option value="6">6 Periods</option>
                                    <option value="12" selected>12 Periods</option>
                                    <option value="24">24 Periods</option>
                                </select>
                            </div>
                        </div>
                        <div class="cohort-actions">
                            <button class="generate-cohort">Generate Analysis</button>
                        </div>
                    </div>

                    <div class="cohort-heatmap-container">
                        <div class="cohort-heatmap" id="cohort-retention-heatmap">
                            <!-- Cohort heatmap will be rendered here -->
                        </div>
                        <div class="cohort-legend">
                            <div class="legend-title">Retention Rate</div>
                            <div class="color-scale">
                                <div class="scale-item" style="background: #f7fbff;">0%</div>
                                <div class="scale-item" style="background: #deebf7;">25%</div>
                                <div class="scale-item" style="background: #c6dbef;">50%</div>
                                <div class="scale-item" style="background: #9ecae1;">75%</div>
                                <div class="scale-item" style="background: #08519c;">100%</div>
                            </div>
                        </div>
                    </div>

                    <div class="cohort-insights">
                        <div class="cohort-summary">
                            <div class="summary-metrics">
                                <div class="summary-metric">
                                    <div class="metric-value" id="avg-retention-30">--%</div>
                                    <div class="metric-label">30-Day Retention</div>
                                </div>
                                <div class="summary-metric">
                                    <div class="metric-value" id="avg-retention-90">--%</div>
                                    <div class="metric-label">90-Day Retention</div>
                                </div>
                                <div class="summary-metric">
                                    <div class="metric-value" id="avg-ltv">$--</div>
                                    <div class="metric-label">Avg LTV</div>
                                </div>
                                <div class="summary-metric">
                                    <div class="metric-value" id="best-cohort">--</div>
                                    <div class="metric-label">Best Performing Cohort</div>
                                </div>
                            </div>
                        </div>
                        <div class="cohort-trends">
                            <canvas id="cohort-trends-chart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Advanced Analysis -->
                <div class="analysis-content" id="advanced-analysis">
                    <div class="advanced-tools">
                        <div class="tool-group">
                            <h3>Predictive Segmentation</h3>
                            <div class="predictive-controls">
                                <select id="prediction-model">
                                    <option value="churn">Churn Prediction</option>
                                    <option value="ltv">Lifetime Value Prediction</option>
                                    <option value="next_purchase">Next Purchase Prediction</option>
                                    <option value="upsell">Upsell Opportunity</option>
                                </select>
                                <button class="run-prediction">Run Analysis</button>
                            </div>
                            <div class="prediction-results" id="prediction-results">
                                <!-- Prediction results will be displayed here -->
                            </div>
                        </div>

                        <div class="tool-group">
                            <h3>Custom Segmentation</h3>
                            <div class="custom-segment-builder">
                                <div class="criteria-builder" id="segment-criteria">
                                    <div class="criterion">
                                        <select class="criterion-field">
                                            <option value="total_spent">Total Spent</option>
                                            <option value="order_count">Order Count</option>
                                            <option value="avg_order_value">Avg Order Value</option>
                                            <option value="days_since_last_order">Days Since Last Order</option>
                                            <option value="product_categories">Product Categories</option>
                                        </select>
                                        <select class="criterion-operator">
                                            <option value="gt">Greater than</option>
                                            <option value="lt">Less than</option>
                                            <option value="eq">Equal to</option>
                                            <option value="between">Between</option>
                                            <option value="in">In list</option>
                                        </select>
                                        <input type="text" class="criterion-value" placeholder="Value">
                                        <button class="remove-criterion">×</button>
                                    </div>
                                </div>
                                <div class="criteria-actions">
                                    <button class="add-criterion">Add Criterion</button>
                                    <button class="preview-segment">Preview Segment</button>
                                    <button class="save-segment">Save Segment</button>
                                </div>
                            </div>
                            <div class="segment-preview" id="custom-segment-preview">
                                <!-- Custom segment preview will be shown here -->
                            </div>
                        </div>

                        <div class="tool-group">
                            <h3>Segment Comparison</h3>
                            <div class="comparison-tool">
                                <div class="segment-selectors">
                                    <select id="compare-segment-1">
                                        <option value="">Select Segment A</option>
                                    </select>
                                    <select id="compare-segment-2">
                                        <option value="">Select Segment B</option>
                                    </select>
                                    <button class="compare-segments">Compare</button>
                                </div>
                                <div class="comparison-results" id="segment-comparison-results">
                                    <!-- Comparison results will be displayed here -->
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
     * Setup event listeners for segmentation UI
     */
    setupEventListeners() {
        // Analysis tab switching
        document.querySelectorAll('.analysis-tab').forEach(tab => {
            tab.addEventListener('click', (e) => {
                this.switchAnalysisTab(e.target.dataset.analysis);
            });
        });

        // Refresh analysis
        document.querySelector('.refresh-analysis')?.addEventListener('click', () => {
            this.refreshAnalysis();
        });

        // Export segments
        document.querySelector('.export-segments')?.addEventListener('click', () => {
            this.exportSegments();
        });

        // Behavioral analysis filters
        document.getElementById('behavior-type')?.addEventListener('change', (e) => {
            this.updateBehavioralAnalysis(e.target.value);
        });

        // Cohort analysis controls
        document.querySelector('.generate-cohort')?.addEventListener('click', () => {
            this.generateCohortAnalysis();
        });

        // Advanced analysis tools
        document.querySelector('.run-prediction')?.addEventListener('click', () => {
            this.runPredictiveAnalysis();
        });

        document.querySelector('.add-criterion')?.addEventListener('click', () => {
            this.addSegmentCriterion();
        });

        document.querySelector('.preview-segment')?.addEventListener('click', () => {
            this.previewCustomSegment();
        });

        document.querySelector('.compare-segments')?.addEventListener('click', () => {
            this.compareSegments();
        });
    }

    /**
     * Load segmentation data from API
     */
    async loadSegmentationData() {
        try {
            const response = await this.makeApiRequest('get_customer_segmentation');
            
            if (response.success) {
                this.segmentData = response.data;
                this.updateRFMAnalysis();
                this.updateBehavioralAnalysis();
            }
        } catch (error) {
            console.error('Error loading segmentation data:', error);
        }
    }

    /**
     * Switch between analysis tabs
     */
    switchAnalysisTab(analysisType) {
        // Update tab buttons
        document.querySelectorAll('.analysis-tab').forEach(tab => {
            tab.classList.toggle('active', tab.dataset.analysis === analysisType);
        });

        // Update content sections
        document.querySelectorAll('.analysis-content').forEach(content => {
            content.classList.toggle('active', content.id === `${analysisType}-analysis`);
        });

        this.activeAnalysis = analysisType;

        // Load specific analysis data if needed
        switch (analysisType) {
            case 'cohort':
                this.loadCohortData();
                break;
            case 'advanced':
                this.loadAdvancedAnalysisData();
                break;
        }
    }

    /**
     * Update RFM Analysis display
     */
    updateRFMAnalysis() {
        if (!this.segmentData.rfm) return;

        this.updateRFMMetrics();
        this.renderRFMSegments();
        this.renderRFMChart();
        this.generateRFMRecommendations();
    }

    /**
     * Update RFM metrics display
     */
    updateRFMMetrics() {
        const rfmData = this.segmentData.rfm;
        
        document.getElementById('recency-range').textContent = 
            `${rfmData.recency.min}-${rfmData.recency.max} days`;
        document.getElementById('frequency-range').textContent = 
            `${rfmData.frequency.min}-${rfmData.frequency.max} orders`;
        document.getElementById('monetary-range').textContent = 
            `$${rfmData.monetary.min.toLocaleString()}-$${rfmData.monetary.max.toLocaleString()}`;
    }

    /**
     * Render RFM segments grid
     */
    renderRFMSegments() {
        const segmentsGrid = document.getElementById('rfm-segments-grid');
        if (!segmentsGrid || !this.segmentData.rfm.segments) return;

        const segments = this.segmentData.rfm.segments;
        
        segmentsGrid.innerHTML = segments.map(segment => `
            <div class="rfm-segment ${segment.priority}" data-segment="${segment.id}">
                <div class="segment-header">
                    <h4>${segment.name}</h4>
                    <div class="segment-score">${segment.rfm_score}</div>
                </div>
                <div class="segment-details">
                    <div class="segment-size">${segment.customer_count.toLocaleString()} customers</div>
                    <div class="segment-revenue">$${segment.total_revenue.toLocaleString()}</div>
                    <div class="segment-percentage">${segment.percentage.toFixed(1)}% of base</div>
                </div>
                <div class="segment-characteristics">
                    <div class="rfm-scores">
                        <span class="r-score" title="Recency">R${segment.recency_score}</span>
                        <span class="f-score" title="Frequency">F${segment.frequency_score}</span>
                        <span class="m-score" title="Monetary">M${segment.monetary_score}</span>
                    </div>
                </div>
                <div class="segment-actions">
                    <button class="view-customers" data-segment="${segment.id}">View Customers</button>
                    <button class="create-campaign" data-segment="${segment.id}">Create Campaign</button>
                </div>
            </div>
        `).join('');

        // Add click handlers for segment actions
        segmentsGrid.querySelectorAll('.view-customers').forEach(btn => {
            btn.addEventListener('click', (e) => {
                this.viewSegmentCustomers(e.target.dataset.segment);
            });
        });

        segmentsGrid.querySelectorAll('.create-campaign').forEach(btn => {
            btn.addEventListener('click', (e) => {
                this.createSegmentCampaign(e.target.dataset.segment);
            });
        });
    }

    /**
     * Render RFM 3D visualization
     */
    renderRFMChart() {
        const canvas = document.getElementById('rfm-3d-chart');
        if (!canvas || !this.segmentData.rfm) return;

        // For now, we'll create a 2D scatter plot representing RFM segments
        // In a real implementation, you might use a 3D visualization library
        if (this.charts.rfm3D) {
            this.charts.rfm3D.destroy();
        }

        const ctx = canvas.getContext('2d');
        const segments = this.segmentData.rfm.segments;

        this.charts.rfm3D = new Chart(ctx, {
            type: 'scatter',
            data: {
                datasets: segments.map(segment => ({
                    label: segment.name,
                    data: [{
                        x: segment.frequency_score,
                        y: segment.monetary_score,
                        r: Math.sqrt(segment.customer_count) // Bubble size based on customer count
                    }],
                    backgroundColor: this.getSegmentColor(segment.priority),
                    borderColor: this.getSegmentColor(segment.priority, 0.8),
                    borderWidth: 2
                }))
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Frequency Score'
                        },
                        min: 1,
                        max: 5
                    },
                    y: {
                        title: {
                            display: true,
                            text: 'Monetary Score'
                        },
                        min: 1,
                        max: 5
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            title: (context) => {
                                const segmentIndex = context[0].datasetIndex;
                                return segments[segmentIndex].name;
                            },
                            label: (context) => {
                                const segmentIndex = context.datasetIndex;
                                const segment = segments[segmentIndex];
                                return [
                                    `Customers: ${segment.customer_count.toLocaleString()}`,
                                    `Revenue: $${segment.total_revenue.toLocaleString()}`,
                                    `RFM: ${segment.rfm_score}`
                                ];
                            }
                        }
                    }
                }
            }
        });
    }

    /**
     * Generate RFM recommendations
     */
    generateRFMRecommendations() {
        const recommendationsContainer = document.getElementById('rfm-recommendations');
        if (!recommendationsContainer || !this.segmentData.rfm.segments) return;

        const segments = this.segmentData.rfm.segments;
        const recommendations = [];

        segments.forEach(segment => {
            const recommendation = this.generateSegmentRecommendation(segment);
            if (recommendation) {
                recommendations.push(recommendation);
            }
        });

        recommendationsContainer.innerHTML = recommendations.map(rec => `
            <div class="recommendation-item ${rec.priority}">
                <div class="recommendation-icon">
                    <span class="dashicons dashicons-${rec.icon}"></span>
                </div>
                <div class="recommendation-content">
                    <h4>${rec.title}</h4>
                    <p>${rec.description}</p>
                    <div class="recommendation-impact">
                        <strong>Expected Impact:</strong> ${rec.impact}
                    </div>
                </div>
                <div class="recommendation-actions">
                    <button class="implement-action" data-action="${rec.action}">
                        ${rec.actionLabel}
                    </button>
                </div>
            </div>
        `).join('');
    }

    /**
     * Generate recommendation for a segment
     */
    generateSegmentRecommendation(segment) {
        const recommendations = {
            'champions': {
                title: 'Reward Champions',
                description: 'Your best customers deserve VIP treatment. Consider loyalty programs and exclusive offers.',
                impact: 'Increased retention and advocacy',
                icon: 'star-filled',
                priority: 'high',
                action: 'create_vip_program',
                actionLabel: 'Create VIP Program'
            },
            'loyal_customers': {
                title: 'Upsell to Loyal Customers',
                description: 'These customers buy regularly but spend less. Focus on increasing order value.',
                impact: 'Higher AOV and revenue',
                icon: 'arrow-up-alt',
                priority: 'medium',
                action: 'create_upsell_campaign',
                actionLabel: 'Create Upsell Campaign'
            },
            'at_risk': {
                title: 'Win Back At-Risk Customers',
                description: 'These customers are slipping away. Implement targeted retention campaigns.',
                impact: 'Reduced churn rate',
                icon: 'warning',
                priority: 'high',
                action: 'create_winback_campaign',
                actionLabel: 'Create Win-back Campaign'
            },
            'cant_lose_them': {
                title: 'Urgent: Save High-Value Customers',
                description: 'Your highest-value customers haven\'t purchased recently. Act immediately!',
                impact: 'Prevent high-value churn',
                icon: 'sos',
                priority: 'urgent',
                action: 'emergency_retention',
                actionLabel: 'Emergency Outreach'
            }
        };

        return recommendations[segment.category] || null;
    }

    /**
     * Update behavioral analysis
     */
    updateBehavioralAnalysis(behaviorType = 'engagement') {
        if (!this.segmentData.behavioral) return;

        this.renderBehavioralClusters(behaviorType);
        this.renderBehaviorPatterns(behaviorType);
        this.renderJourneyFlow();
        this.renderEngagementHeatmap();
    }

    /**
     * Render behavioral clusters chart
     */
    renderBehavioralClusters(behaviorType) {
        const canvas = document.getElementById('behavioral-clusters-chart');
        if (!canvas) return;

        if (this.charts.behavioralClusters) {
            this.charts.behavioralClusters.destroy();
        }

        const clusterData = this.segmentData.behavioral.clusters[behaviorType] || [];

        this.charts.behavioralClusters = new Chart(canvas, {
            type: 'scatter',
            data: {
                datasets: clusterData.map((cluster, index) => ({
                    label: cluster.name,
                    data: cluster.customers.map(customer => ({
                        x: customer.x,
                        y: customer.y
                    })),
                    backgroundColor: this.getClusterColor(index),
                    borderColor: this.getClusterColor(index, 0.8),
                    pointRadius: 4,
                    pointHoverRadius: 6
                }))
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: `${behaviorType.charAt(0).toUpperCase() + behaviorType.slice(1)} Clusters`
                    },
                    tooltip: {
                        callbacks: {
                            title: (context) => {
                                const clusterIndex = context[0].datasetIndex;
                                return clusterData[clusterIndex].name;
                            },
                            label: (context) => {
                                return [
                                    `Score: (${context.parsed.x.toFixed(2)}, ${context.parsed.y.toFixed(2)})`,
                                    `Customer ID: ${context.raw.customer_id || 'N/A'}`
                                ];
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Engagement Score'
                        }
                    },
                    y: {
                        title: {
                            display: true,
                            text: 'Value Score'
                        }
                    }
                }
            }
        });
    }

    /**
     * Load and display cohort data
     */
    async loadCohortData() {
        try {
            const period = document.getElementById('cohort-period')?.value || 'monthly';
            const metric = document.getElementById('cohort-metric')?.value || 'retention';
            const periods = document.getElementById('cohort-periods')?.value || '12';

            const response = await this.makeApiRequest('get_cohort_analysis', {
                period,
                metric,
                periods
            });

            if (response.success) {
                this.cohortData = response.data;
                this.renderCohortHeatmap();
                this.updateCohortSummary();
                this.renderCohortTrends();
            }
        } catch (error) {
            console.error('Error loading cohort data:', error);
        }
    }

    /**
     * Render cohort retention heatmap
     */
    renderCohortHeatmap() {
        const container = document.getElementById('cohort-retention-heatmap');
        if (!container || !this.cohortData.heatmap) return;

        const heatmapData = this.cohortData.heatmap;
        const cohorts = heatmapData.cohorts;
        const periods = heatmapData.periods;

        // Create table structure for heatmap
        const table = document.createElement('table');
        table.className = 'cohort-heatmap-table';

        // Create header
        const headerRow = document.createElement('tr');
        headerRow.innerHTML = `
            <th class="cohort-label">Cohort</th>
            <th class="period-label">Size</th>
            ${periods.map((period, index) => 
                `<th class="period-label">Period ${index}</th>`
            ).join('')}
        `;
        table.appendChild(headerRow);

        // Create data rows
        cohorts.forEach(cohort => {
            const row = document.createElement('tr');
            row.innerHTML = `
                <td class="cohort-name">${cohort.name}</td>
                <td class="cohort-size">${cohort.size.toLocaleString()}</td>
                ${cohort.values.map(value => {
                    const intensity = value / 100; // Assuming values are percentages
                    const color = this.getHeatmapColor(intensity);
                    return `<td class="heatmap-cell" style="background-color: ${color}" 
                               title="${cohort.name} - ${value.toFixed(1)}%">
                               ${value > 0 ? value.toFixed(0) + '%' : '-'}
                           </td>`;
                }).join('')}
            `;
            table.appendChild(row);
        });

        container.innerHTML = '';
        container.appendChild(table);
    }

    /**
     * Get heatmap color based on intensity (0-1)
     */
    getHeatmapColor(intensity) {
        const colors = [
            '#f7fbff', '#deebf7', '#c6dbef', '#9ecae1', 
            '#6baed6', '#4292c6', '#2171b5', '#08519c'
        ];
        
        const index = Math.floor(intensity * (colors.length - 1));
        return colors[Math.min(index, colors.length - 1)];
    }

    /**
     * Run predictive analysis
     */
    async runPredictiveAnalysis() {
        const model = document.getElementById('prediction-model')?.value;
        if (!model) return;

        const resultsContainer = document.getElementById('prediction-results');
        resultsContainer.innerHTML = '<div class="loading">Running predictive analysis...</div>';

        try {
            const response = await this.makeApiRequest('run_predictive_analysis', {
                model,
                segments: Object.keys(this.segmentData.rfm?.segments || {})
            });

            if (response.success) {
                this.renderPredictionResults(response.data, model);
            }
        } catch (error) {
            console.error('Error running predictive analysis:', error);
            resultsContainer.innerHTML = '<div class="error">Failed to run analysis. Please try again.</div>';
        }
    }

    /**
     * Render prediction results
     */
    renderPredictionResults(data, model) {
        const container = document.getElementById('prediction-results');
        
        let html = `<div class="prediction-summary">
            <h4>${this.getPredictionTitle(model)}</h4>
            <div class="prediction-metrics">`;

        switch (model) {
            case 'churn':
                html += `
                    <div class="prediction-metric">
                        <div class="metric-value high-risk">${data.high_risk_count}</div>
                        <div class="metric-label">High Risk Customers</div>
                    </div>
                    <div class="prediction-metric">
                        <div class="metric-value medium-risk">${data.medium_risk_count}</div>
                        <div class="metric-label">Medium Risk Customers</div>
                    </div>
                    <div class="prediction-metric">
                        <div class="metric-value">${data.accuracy.toFixed(1)}%</div>
                        <div class="metric-label">Model Accuracy</div>
                    </div>
                `;
                break;
            case 'ltv':
                html += `
                    <div class="prediction-metric">
                        <div class="metric-value">$${data.predicted_ltv.toLocaleString()}</div>
                        <div class="metric-label">Avg Predicted LTV</div>
                    </div>
                    <div class="prediction-metric">
                        <div class="metric-value">${data.high_value_count}</div>
                        <div class="metric-label">High Value Prospects</div>
                    </div>
                `;
                break;
        }

        html += `</div></div>`;

        if (data.recommendations) {
            html += `<div class="prediction-recommendations">
                <h5>Recommended Actions</h5>
                <ul>
                    ${data.recommendations.map(rec => `<li>${rec}</li>`).join('')}
                </ul>
            </div>`;
        }

        container.innerHTML = html;
    }

    /**
     * Get segment color based on priority
     */
    getSegmentColor(priority, alpha = 0.6) {
        const colors = {
            urgent: `rgba(220, 53, 69, ${alpha})`,
            high: `rgba(255, 193, 7, ${alpha})`,
            medium: `rgba(40, 167, 69, ${alpha})`,
            low: `rgba(108, 117, 125, ${alpha})`
        };
        
        return colors[priority] || colors.low;
    }

    /**
     * Get cluster color based on index
     */
    getClusterColor(index, alpha = 0.6) {
        const colors = [
            `rgba(0, 124, 186, ${alpha})`,
            `rgba(40, 167, 69, ${alpha})`,
            `rgba(255, 193, 7, ${alpha})`,
            `rgba(220, 53, 69, ${alpha})`,
            `rgba(111, 66, 193, ${alpha})`,
            `rgba(23, 162, 184, ${alpha})`
        ];
        
        return colors[index % colors.length];
    }

    /**
     * Get prediction title based on model
     */
    getPredictionTitle(model) {
        const titles = {
            churn: 'Churn Prediction Results',
            ltv: 'Lifetime Value Prediction',
            next_purchase: 'Next Purchase Prediction',
            upsell: 'Upsell Opportunity Analysis'
        };
        
        return titles[model] || 'Prediction Results';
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
     * Export segments data
     */
    exportSegments() {
        if (window.analyticsExportManager) {
            window.analyticsExportManager.quickExport('excel', 'segments');
        }
    }

    /**
     * Refresh analysis data
     */
    refreshAnalysis() {
        this.loadSegmentationData();
        if (this.activeAnalysis === 'cohort') {
            this.loadCohortData();
        }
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
        this.segmentData = {};
        this.cohortData = {};
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('customer-segmentation-container')) {
        window.customerSegmentation = new CustomerSegmentationAnalyzer();
    }
});

// Export for global access
window.CustomerSegmentationAnalyzer = CustomerSegmentationAnalyzer;