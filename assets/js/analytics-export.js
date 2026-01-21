/**
 * Analytics Data Export System
 * Comprehensive export functionality supporting PDF, Excel, CSV, and JSON formats
 */

class AnalyticsExportManager {
    constructor(config = {}) {
        this.config = {
            apiEndpoint: window.convertyBotFrontend?.analyticsUrl || window.ajaxurl,
            nonce: window.convertyBotFrontend?.nonce || '',
            maxRetries: 3,
            retryDelay: 2000,
            chunkSize: 1000,
            ...config
        };

        this.activeExports = new Map();
        this.exportQueue = [];
        this.isProcessing = false;

        this.init();
    }

    init() {
        this.setupEventListeners();
        this.initializeExportUI();
    }

    /**
     * Setup event listeners for export functionality
     */
    setupEventListeners() {
        // Export modal triggers
        document.addEventListener('click', (e) => {
            if (e.target.matches('.export-trigger, .export-trigger *')) {
                e.preventDefault();
                const button = e.target.closest('.export-trigger');
                this.showExportModal(button.dataset.exportType);
            }
        });

        // Quick export buttons
        document.addEventListener('click', (e) => {
            if (e.target.matches('.quick-export')) {
                e.preventDefault();
                const format = e.target.dataset.format;
                const type = e.target.dataset.type || 'dashboard';
                this.quickExport(format, type);
            }
        });

        // Scheduled export setup
        document.addEventListener('click', (e) => {
            if (e.target.matches('.schedule-export')) {
                e.preventDefault();
                this.showScheduleExportModal();
            }
        });
    }

    /**
     * Initialize export UI components
     */
    initializeExportUI() {
        this.createExportModal();
        this.createProgressModal();
        this.createNotificationContainer();
    }

    /**
     * Create the main export modal
     */
    createExportModal() {
        const modal = document.createElement('div');
        modal.id = 'analytics-export-modal';
        modal.className = 'analytics-modal export-modal';
        modal.style.display = 'none';

        modal.innerHTML = `
            <div class="modal-overlay"></div>
            <div class="modal-content export-modal-content">
                <div class="modal-header">
                    <h3>Export Analytics Data</h3>
                    <button class="modal-close" aria-label="Close">
                        <span class="dashicons dashicons-no"></span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="export-wizard">
                        <!-- Step 1: Format Selection -->
                        <div class="export-step active" data-step="1">
                            <h4>Choose Export Format</h4>
                            <div class="format-options">
                                <div class="format-option" data-format="pdf">
                                    <div class="format-icon">
                                        <span class="dashicons dashicons-media-document"></span>
                                    </div>
                                    <div class="format-info">
                                        <h5>PDF Report</h5>
                                        <p>Formatted report with charts and visualizations</p>
                                        <div class="format-features">
                                            <span class="feature">Visual Charts</span>
                                            <span class="feature">Professional Layout</span>
                                            <span class="feature">Print Ready</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="format-option" data-format="excel">
                                    <div class="format-icon">
                                        <span class="dashicons dashicons-media-spreadsheet"></span>
                                    </div>
                                    <div class="format-info">
                                        <h5>Excel Workbook</h5>
                                        <p>Detailed data with multiple sheets and formulas</p>
                                        <div class="format-features">
                                            <span class="feature">Multiple Sheets</span>
                                            <span class="feature">Formulas</span>
                                            <span class="feature">Pivot Tables</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="format-option" data-format="csv">
                                    <div class="format-icon">
                                        <span class="dashicons dashicons-media-text"></span>
                                    </div>
                                    <div class="format-info">
                                        <h5>CSV Data</h5>
                                        <p>Raw data in comma-separated values format</p>
                                        <div class="format-features">
                                            <span class="feature">Lightweight</span>
                                            <span class="feature">Universal Format</span>
                                            <span class="feature">Easy Import</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="format-option" data-format="json">
                                    <div class="format-icon">
                                        <span class="dashicons dashicons-media-code"></span>
                                    </div>
                                    <div class="format-info">
                                        <h5>JSON Data</h5>
                                        <p>Structured data for API integration</p>
                                        <div class="format-features">
                                            <span class="feature">API Ready</span>
                                            <span class="feature">Hierarchical</span>
                                            <span class="feature">Machine Readable</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 2: Data Selection -->
                        <div class="export-step" data-step="2">
                            <h4>Select Data to Export</h4>
                            <div class="data-selection">
                                <div class="data-categories">
                                    <div class="data-category">
                                        <label class="category-header">
                                            <input type="checkbox" id="select-all-summary" checked>
                                            <strong>Executive Summary</strong>
                                        </label>
                                        <div class="category-items">
                                            <label><input type="checkbox" name="data_items" value="key_metrics" checked> Key Metrics</label>
                                            <label><input type="checkbox" name="data_items" value="performance_overview" checked> Performance Overview</label>
                                            <label><input type="checkbox" name="data_items" value="trend_analysis" checked> Trend Analysis</label>
                                        </div>
                                    </div>
                                    <div class="data-category">
                                        <label class="category-header">
                                            <input type="checkbox" id="select-all-chatbot" checked>
                                            <strong>AI Chatbot Performance</strong>
                                        </label>
                                        <div class="category-items">
                                            <label><input type="checkbox" name="data_items" value="conversation_stats" checked> Conversation Statistics</label>
                                            <label><input type="checkbox" name="data_items" value="ai_accuracy" checked> AI Accuracy Metrics</label>
                                            <label><input type="checkbox" name="data_items" value="user_satisfaction" checked> User Satisfaction</label>
                                            <label><input type="checkbox" name="data_items" value="learning_progress" checked> Learning Progress</label>
                                        </div>
                                    </div>
                                    <div class="data-category">
                                        <label class="category-header">
                                            <input type="checkbox" id="select-all-sales" checked>
                                            <strong>Sales Analytics</strong>
                                        </label>
                                        <div class="category-items">
                                            <label><input type="checkbox" name="data_items" value="revenue_data" checked> Revenue Data</label>
                                            <label><input type="checkbox" name="data_items" value="conversion_funnel" checked> Conversion Funnel</label>
                                            <label><input type="checkbox" name="data_items" value="product_performance" checked> Product Performance</label>
                                            <label><input type="checkbox" name="data_items" value="coupon_analytics" checked> Coupon Analytics</label>
                                        </div>
                                    </div>
                                    <div class="data-category">
                                        <label class="category-header">
                                            <input type="checkbox" id="select-all-customers">
                                            <strong>Customer Insights</strong>
                                        </label>
                                        <div class="category-items">
                                            <label><input type="checkbox" name="data_items" value="customer_segments"> Customer Segmentation</label>
                                            <label><input type="checkbox" name="data_items" value="clv_analysis"> Lifetime Value Analysis</label>
                                            <label><input type="checkbox" name="data_items" value="retention_data"> Retention Data</label>
                                            <label><input type="checkbox" name="data_items" value="cohort_analysis"> Cohort Analysis</label>
                                        </div>
                                    </div>
                                    <div class="data-category">
                                        <label class="category-header">
                                            <input type="checkbox" id="select-all-engagement">
                                            <strong>User Engagement</strong>
                                        </label>
                                        <div class="category-items">
                                            <label><input type="checkbox" name="data_items" value="session_data"> Session Analytics</label>
                                            <label><input type="checkbox" name="data_items" value="behavioral_patterns"> Behavioral Patterns</label>
                                            <label><input type="checkbox" name="data_items" value="heatmap_data"> Interaction Heatmaps</label>
                                            <label><input type="checkbox" name="data_items" value="journey_analysis"> Customer Journey</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 3: Date Range and Options -->
                        <div class="export-step" data-step="3">
                            <h4>Export Options</h4>
                            <div class="export-options">
                                <div class="option-group">
                                    <label for="export-date-range">Date Range</label>
                                    <select id="export-date-range" name="date_range">
                                        <option value="today">Today</option>
                                        <option value="7">Last 7 days</option>
                                        <option value="30" selected>Last 30 days</option>
                                        <option value="90">Last 90 days</option>
                                        <option value="365">Last year</option>
                                        <option value="custom">Custom range</option>
                                    </select>
                                </div>
                                <div class="option-group custom-date-range" style="display: none;">
                                    <div class="date-inputs">
                                        <div>
                                            <label for="export-start-date">Start Date</label>
                                            <input type="date" id="export-start-date" name="start_date">
                                        </div>
                                        <div>
                                            <label for="export-end-date">End Date</label>
                                            <input type="date" id="export-end-date" name="end_date">
                                        </div>
                                    </div>
                                </div>
                                <div class="option-group">
                                    <label for="export-comparison">Include Comparison</label>
                                    <select id="export-comparison" name="comparison">
                                        <option value="none">No comparison</option>
                                        <option value="previous_period" selected>Previous period</option>
                                        <option value="last_year">Same period last year</option>
                                    </select>
                                </div>
                                <div class="option-group format-specific-options">
                                    <!-- Format-specific options will be populated here -->
                                </div>
                                <div class="option-group">
                                    <label>
                                        <input type="checkbox" name="include_charts" checked>
                                        Include charts and visualizations
                                    </label>
                                </div>
                                <div class="option-group">
                                    <label>
                                        <input type="checkbox" name="include_raw_data">
                                        Include raw data
                                    </label>
                                </div>
                                <div class="option-group">
                                    <label for="export-filename">Filename</label>
                                    <input type="text" id="export-filename" name="filename" 
                                           placeholder="analytics-report-{date}" 
                                           value="analytics-report-{date}">
                                </div>
                            </div>
                        </div>

                        <!-- Step 4: Delivery Options -->
                        <div class="export-step" data-step="4">
                            <h4>Delivery Options</h4>
                            <div class="delivery-options">
                                <div class="delivery-method active" data-method="download">
                                    <div class="method-icon">
                                        <span class="dashicons dashicons-download"></span>
                                    </div>
                                    <div class="method-info">
                                        <h5>Direct Download</h5>
                                        <p>Download the file immediately after generation</p>
                                    </div>
                                </div>
                                <div class="delivery-method" data-method="email">
                                    <div class="method-icon">
                                        <span class="dashicons dashicons-email"></span>
                                    </div>
                                    <div class="method-info">
                                        <h5>Email Delivery</h5>
                                        <p>Send the report to specified email addresses</p>
                                        <div class="email-inputs" style="display: none;">
                                            <input type="email" placeholder="Enter email address" name="email_recipients">
                                            <textarea placeholder="Optional message" name="email_message" rows="3"></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="delivery-method" data-method="schedule">
                                    <div class="method-icon">
                                        <span class="dashicons dashicons-clock"></span>
                                    </div>
                                    <div class="method-info">
                                        <h5>Scheduled Export</h5>
                                        <p>Schedule regular exports at specified intervals</p>
                                        <div class="schedule-inputs" style="display: none;">
                                            <select name="schedule_frequency">
                                                <option value="daily">Daily</option>
                                                <option value="weekly">Weekly</option>
                                                <option value="monthly">Monthly</option>
                                            </select>
                                            <input type="time" name="schedule_time" value="09:00">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="wizard-navigation">
                        <button type="button" class="button button-secondary wizard-prev" disabled>Previous</button>
                        <div class="step-indicator">
                            <span class="current-step">1</span> of <span class="total-steps">4</span>
                        </div>
                        <button type="button" class="button button-primary wizard-next">Next</button>
                        <button type="button" class="button button-primary export-execute" style="display: none;">Generate Export</button>
                    </div>
                </div>
            </div>
        `;

        document.body.appendChild(modal);
        this.exportModal = modal;
        this.setupExportModalEvents();
    }

    /**
     * Create the progress modal for tracking export generation
     */
    createProgressModal() {
        const modal = document.createElement('div');
        modal.id = 'export-progress-modal';
        modal.className = 'analytics-modal progress-modal';
        modal.style.display = 'none';

        modal.innerHTML = `
            <div class="modal-overlay"></div>
            <div class="modal-content progress-modal-content">
                <div class="modal-header">
                    <h3>Generating Export</h3>
                </div>
                <div class="modal-body">
                    <div class="export-progress">
                        <div class="progress-info">
                            <div class="progress-status" id="export-status">Preparing export...</div>
                            <div class="progress-details" id="export-details">Please wait while we prepare your report</div>
                        </div>
                        <div class="progress-bar-container">
                            <div class="progress-bar">
                                <div class="progress-fill" id="export-progress-fill" style="width: 0%;"></div>
                            </div>
                            <div class="progress-percentage" id="export-progress-percentage">0%</div>
                        </div>
                        <div class="progress-steps" id="export-progress-steps">
                            <div class="progress-step active">
                                <span class="step-icon">1</span>
                                <span class="step-label">Collecting data</span>
                            </div>
                            <div class="progress-step">
                                <span class="step-icon">2</span>
                                <span class="step-label">Processing analytics</span>
                            </div>
                            <div class="progress-step">
                                <span class="step-icon">3</span>
                                <span class="step-label">Generating charts</span>
                            </div>
                            <div class="progress-step">
                                <span class="step-icon">4</span>
                                <span class="step-label">Creating document</span>
                            </div>
                            <div class="progress-step">
                                <span class="step-icon">5</span>
                                <span class="step-label">Finalizing export</span>
                            </div>
                        </div>
                        <div class="export-metadata">
                            <div class="metadata-item">
                                <span class="metadata-label">Format:</span>
                                <span class="metadata-value" id="export-format-info">-</span>
                            </div>
                            <div class="metadata-item">
                                <span class="metadata-label">Date Range:</span>
                                <span class="metadata-value" id="export-range-info">-</span>
                            </div>
                            <div class="metadata-item">
                                <span class="metadata-label">Estimated Size:</span>
                                <span class="metadata-value" id="export-size-info">-</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="button button-secondary cancel-export">Cancel</button>
                </div>
            </div>
        `;

        document.body.appendChild(modal);
        this.progressModal = modal;
        this.setupProgressModalEvents();
    }

    /**
     * Create notification container for export updates
     */
    createNotificationContainer() {
        const container = document.createElement('div');
        container.id = 'export-notifications';
        container.className = 'export-notifications';
        document.body.appendChild(container);
        this.notificationContainer = container;
    }

    /**
     * Setup export modal event handlers
     */
    setupExportModalEvents() {
        const modal = this.exportModal;

        // Close modal
        modal.querySelector('.modal-close').addEventListener('click', () => this.closeExportModal());
        modal.querySelector('.modal-overlay').addEventListener('click', () => this.closeExportModal());

        // Format selection
        modal.querySelectorAll('.format-option').forEach(option => {
            option.addEventListener('click', () => {
                modal.querySelectorAll('.format-option').forEach(opt => opt.classList.remove('selected'));
                option.classList.add('selected');
                this.selectedFormat = option.dataset.format;
                this.updateFormatSpecificOptions();
            });
        });

        // Category select all
        modal.querySelectorAll('.category-header input[type="checkbox"]').forEach(checkbox => {
            checkbox.addEventListener('change', (e) => {
                const category = e.target.closest('.data-category');
                const itemCheckboxes = category.querySelectorAll('.category-items input[type="checkbox"]');
                itemCheckboxes.forEach(item => item.checked = e.target.checked);
            });
        });

        // Date range handling
        modal.querySelector('#export-date-range').addEventListener('change', (e) => {
            const customRange = modal.querySelector('.custom-date-range');
            if (e.target.value === 'custom') {
                customRange.style.display = 'block';
            } else {
                customRange.style.display = 'none';
            }
        });

        // Delivery method selection
        modal.querySelectorAll('.delivery-method').forEach(method => {
            method.addEventListener('click', () => {
                modal.querySelectorAll('.delivery-method').forEach(m => m.classList.remove('active'));
                method.classList.add('active');
                
                // Show/hide method-specific inputs
                modal.querySelectorAll('.email-inputs, .schedule-inputs').forEach(input => input.style.display = 'none');
                const inputs = method.querySelector('.email-inputs, .schedule-inputs');
                if (inputs) inputs.style.display = 'block';
            });
        });

        // Wizard navigation
        modal.querySelector('.wizard-prev').addEventListener('click', () => this.previousWizardStep());
        modal.querySelector('.wizard-next').addEventListener('click', () => this.nextWizardStep());
        modal.querySelector('.export-execute').addEventListener('click', () => this.executeExport());

        // Set default format
        modal.querySelector('.format-option[data-format="pdf"]').click();
    }

    /**
     * Setup progress modal event handlers
     */
    setupProgressModalEvents() {
        const modal = this.progressModal;
        
        modal.querySelector('.cancel-export').addEventListener('click', () => this.cancelCurrentExport());
    }

    /**
     * Show export modal
     */
    showExportModal(exportType = 'dashboard') {
        this.exportType = exportType;
        this.exportModal.style.display = 'block';
        this.currentWizardStep = 1;
        this.updateWizardStep();
        
        // Focus on first format option for accessibility
        this.exportModal.querySelector('.format-option').focus();
    }

    /**
     * Close export modal
     */
    closeExportModal() {
        this.exportModal.style.display = 'none';
    }

    /**
     * Navigate to next wizard step
     */
    nextWizardStep() {
        if (this.validateCurrentStep()) {
            this.currentWizardStep++;
            this.updateWizardStep();
        }
    }

    /**
     * Navigate to previous wizard step
     */
    previousWizardStep() {
        if (this.currentWizardStep > 1) {
            this.currentWizardStep--;
            this.updateWizardStep();
        }
    }

    /**
     * Update wizard step display
     */
    updateWizardStep() {
        const modal = this.exportModal;
        const totalSteps = 4;

        // Update step indicator
        modal.querySelector('.current-step').textContent = this.currentWizardStep;
        modal.querySelector('.total-steps').textContent = totalSteps;

        // Show/hide steps
        modal.querySelectorAll('.export-step').forEach((step, index) => {
            step.classList.toggle('active', index + 1 === this.currentWizardStep);
        });

        // Update navigation buttons
        const prevBtn = modal.querySelector('.wizard-prev');
        const nextBtn = modal.querySelector('.wizard-next');
        const executeBtn = modal.querySelector('.export-execute');

        prevBtn.disabled = this.currentWizardStep === 1;
        
        if (this.currentWizardStep === totalSteps) {
            nextBtn.style.display = 'none';
            executeBtn.style.display = 'inline-block';
        } else {
            nextBtn.style.display = 'inline-block';
            executeBtn.style.display = 'none';
        }
    }

    /**
     * Validate current wizard step
     */
    validateCurrentStep() {
        switch (this.currentWizardStep) {
            case 1:
                if (!this.selectedFormat) {
                    this.showNotification('Please select an export format', 'error');
                    return false;
                }
                break;
            case 2:
                const selectedItems = this.exportModal.querySelectorAll('input[name="data_items"]:checked');
                if (selectedItems.length === 0) {
                    this.showNotification('Please select at least one data item to export', 'error');
                    return false;
                }
                break;
            case 3:
                const dateRange = this.exportModal.querySelector('#export-date-range').value;
                if (dateRange === 'custom') {
                    const startDate = this.exportModal.querySelector('#export-start-date').value;
                    const endDate = this.exportModal.querySelector('#export-end-date').value;
                    if (!startDate || !endDate) {
                        this.showNotification('Please select start and end dates', 'error');
                        return false;
                    }
                    if (new Date(startDate) > new Date(endDate)) {
                        this.showNotification('Start date cannot be after end date', 'error');
                        return false;
                    }
                }
                break;
        }
        return true;
    }

    /**
     * Update format-specific options
     */
    updateFormatSpecificOptions() {
        const optionsContainer = this.exportModal.querySelector('.format-specific-options');
        let optionsHtml = '';

        switch (this.selectedFormat) {
            case 'pdf':
                optionsHtml = `
                    <label for="pdf-layout">Page Layout</label>
                    <select id="pdf-layout" name="pdf_layout">
                        <option value="portrait">Portrait</option>
                        <option value="landscape">Landscape</option>
                    </select>
                    <label for="pdf-size">Page Size</label>
                    <select id="pdf-size" name="pdf_size">
                        <option value="letter">Letter</option>
                        <option value="a4" selected>A4</option>
                        <option value="legal">Legal</option>
                    </select>
                `;
                break;
            case 'excel':
                optionsHtml = `
                    <label>
                        <input type="checkbox" name="excel_pivot_tables" checked>
                        Include pivot tables
                    </label>
                    <label>
                        <input type="checkbox" name="excel_charts" checked>
                        Include charts in worksheets
                    </label>
                    <label>
                        <input type="checkbox" name="excel_formulas" checked>
                        Include calculated formulas
                    </label>
                `;
                break;
            case 'csv':
                optionsHtml = `
                    <label for="csv-delimiter">Delimiter</label>
                    <select id="csv-delimiter" name="csv_delimiter">
                        <option value="comma" selected>Comma (,)</option>
                        <option value="semicolon">Semicolon (;)</option>
                        <option value="tab">Tab</option>
                    </select>
                    <label>
                        <input type="checkbox" name="csv_headers" checked>
                        Include column headers
                    </label>
                `;
                break;
            case 'json':
                optionsHtml = `
                    <label>
                        <input type="checkbox" name="json_pretty" checked>
                        Pretty formatting (human readable)
                    </label>
                    <label>
                        <input type="checkbox" name="json_metadata" checked>
                        Include metadata
                    </label>
                `;
                break;
        }

        optionsContainer.innerHTML = optionsHtml;
    }

    /**
     * Execute the export based on current settings
     */
    async executeExport() {
        const exportConfig = this.gatherExportConfig();
        
        this.closeExportModal();
        this.showProgressModal(exportConfig);
        
        try {
            const exportId = this.generateExportId();
            this.activeExports.set(exportId, {
                config: exportConfig,
                startTime: Date.now(),
                status: 'processing'
            });

            const result = await this.processExport(exportId, exportConfig);
            
            if (result.success) {
                this.handleExportSuccess(exportId, result);
            } else {
                this.handleExportError(exportId, result.error);
            }
        } catch (error) {
            console.error('Export error:', error);
            this.handleExportError(null, error.message);
        }
    }

    /**
     * Gather export configuration from modal
     */
    gatherExportConfig() {
        const modal = this.exportModal;
        const config = {};

        // Format
        config.format = this.selectedFormat;

        // Data items
        config.dataItems = Array.from(modal.querySelectorAll('input[name="data_items"]:checked'))
            .map(input => input.value);

        // Date range
        config.dateRange = modal.querySelector('#export-date-range').value;
        if (config.dateRange === 'custom') {
            config.startDate = modal.querySelector('#export-start-date').value;
            config.endDate = modal.querySelector('#export-end-date').value;
        }

        // Comparison
        config.comparison = modal.querySelector('#export-comparison').value;

        // Options
        config.includeCharts = modal.querySelector('input[name="include_charts"]').checked;
        config.includeRawData = modal.querySelector('input[name="include_raw_data"]').checked;
        config.filename = modal.querySelector('#export-filename').value || 'analytics-report';

        // Delivery method
        const activeDelivery = modal.querySelector('.delivery-method.active');
        config.deliveryMethod = activeDelivery.dataset.method;

        // Format-specific options
        this.gatherFormatSpecificOptions(config);

        // Delivery-specific options
        this.gatherDeliverySpecificOptions(config);

        return config;
    }

    /**
     * Gather format-specific options
     */
    gatherFormatSpecificOptions(config) {
        const modal = this.exportModal;

        switch (config.format) {
            case 'pdf':
                config.pdfLayout = modal.querySelector('#pdf-layout')?.value || 'portrait';
                config.pdfSize = modal.querySelector('#pdf-size')?.value || 'a4';
                break;
            case 'excel':
                config.excelPivotTables = modal.querySelector('input[name="excel_pivot_tables"]')?.checked || false;
                config.excelCharts = modal.querySelector('input[name="excel_charts"]')?.checked || false;
                config.excelFormulas = modal.querySelector('input[name="excel_formulas"]')?.checked || false;
                break;
            case 'csv':
                config.csvDelimiter = modal.querySelector('#csv-delimiter')?.value || 'comma';
                config.csvHeaders = modal.querySelector('input[name="csv_headers"]')?.checked || true;
                break;
            case 'json':
                config.jsonPretty = modal.querySelector('input[name="json_pretty"]')?.checked || false;
                config.jsonMetadata = modal.querySelector('input[name="json_metadata"]')?.checked || false;
                break;
        }
    }

    /**
     * Gather delivery-specific options
     */
    gatherDeliverySpecificOptions(config) {
        const modal = this.exportModal;

        switch (config.deliveryMethod) {
            case 'email':
                config.emailRecipients = modal.querySelector('input[name="email_recipients"]')?.value || '';
                config.emailMessage = modal.querySelector('textarea[name="email_message"]')?.value || '';
                break;
            case 'schedule':
                config.scheduleFrequency = modal.querySelector('select[name="schedule_frequency"]')?.value || 'weekly';
                config.scheduleTime = modal.querySelector('input[name="schedule_time"]')?.value || '09:00';
                break;
        }
    }

    /**
     * Show progress modal
     */
    showProgressModal(config) {
        const modal = this.progressModal;
        modal.style.display = 'block';

        // Update metadata
        modal.querySelector('#export-format-info').textContent = config.format.toUpperCase();
        modal.querySelector('#export-range-info').textContent = this.formatDateRange(config);
        modal.querySelector('#export-size-info').textContent = 'Calculating...';

        this.resetProgressModal();
    }

    /**
     * Close progress modal
     */
    closeProgressModal() {
        this.progressModal.style.display = 'none';
    }

    /**
     * Reset progress modal to initial state
     */
    resetProgressModal() {
        const modal = this.progressModal;
        
        modal.querySelector('#export-status').textContent = 'Preparing export...';
        modal.querySelector('#export-details').textContent = 'Please wait while we prepare your report';
        modal.querySelector('#export-progress-fill').style.width = '0%';
        modal.querySelector('#export-progress-percentage').textContent = '0%';
        
        modal.querySelectorAll('.progress-step').forEach((step, index) => {
            step.classList.toggle('active', index === 0);
            step.classList.remove('completed');
        });
    }

    /**
     * Process the export request
     */
    async processExport(exportId, config) {
        try {
            // Update progress
            this.updateExportProgress(0, 'Initializing export process');

            // Make API request to start export
            const response = await this.makeApiRequest('start_export', {
                export_id: exportId,
                config: JSON.stringify(config)
            });

            if (!response.success) {
                throw new Error(response.message || 'Failed to start export');
            }

            // Poll for progress updates
            return await this.pollExportProgress(exportId);

        } catch (error) {
            console.error('Export processing error:', error);
            throw error;
        }
    }

    /**
     * Poll for export progress updates
     */
    async pollExportProgress(exportId) {
        return new Promise(async (resolve, reject) => {
            const pollInterval = setInterval(async () => {
                try {
                    const response = await this.makeApiRequest('get_export_progress', {
                        export_id: exportId
                    });

                    if (!response.success) {
                        clearInterval(pollInterval);
                        reject(new Error(response.message));
                        return;
                    }

                    const progress = response.data;
                    this.updateExportProgress(progress.percentage, progress.status, progress.step);

                    if (progress.completed) {
                        clearInterval(pollInterval);
                        resolve({
                            success: true,
                            data: progress.result
                        });
                    } else if (progress.error) {
                        clearInterval(pollInterval);
                        reject(new Error(progress.error));
                    }

                } catch (error) {
                    clearInterval(pollInterval);
                    reject(error);
                }
            }, 2000); // Poll every 2 seconds

            // Set timeout for export (10 minutes)
            setTimeout(() => {
                clearInterval(pollInterval);
                reject(new Error('Export timeout - please try again with smaller date range'));
            }, 600000);
        });
    }

    /**
     * Update export progress display
     */
    updateExportProgress(percentage, status, currentStep = null) {
        const modal = this.progressModal;
        
        modal.querySelector('#export-progress-fill').style.width = `${percentage}%`;
        modal.querySelector('#export-progress-percentage').textContent = `${Math.round(percentage)}%`;
        modal.querySelector('#export-status').textContent = status;

        if (currentStep) {
            // Update step indicators
            modal.querySelectorAll('.progress-step').forEach((step, index) => {
                const stepNumber = index + 1;
                if (stepNumber < currentStep) {
                    step.classList.add('completed');
                    step.classList.remove('active');
                } else if (stepNumber === currentStep) {
                    step.classList.add('active');
                    step.classList.remove('completed');
                } else {
                    step.classList.remove('active', 'completed');
                }
            });
        }
    }

    /**
     * Handle successful export
     */
    handleExportSuccess(exportId, result) {
        this.closeProgressModal();
        
        const config = this.activeExports.get(exportId)?.config;
        
        if (config?.deliveryMethod === 'download') {
            this.downloadFile(result.download_url, result.filename);
        } else if (config?.deliveryMethod === 'email') {
            this.showNotification('Export sent successfully to your email', 'success');
        }

        this.showNotification('Export completed successfully!', 'success');
        this.activeExports.delete(exportId);
    }

    /**
     * Handle export error
     */
    handleExportError(exportId, error) {
        this.closeProgressModal();
        this.showNotification(`Export failed: ${error}`, 'error');
        
        if (exportId) {
            this.activeExports.delete(exportId);
        }
    }

    /**
     * Cancel current export
     */
    async cancelCurrentExport() {
        // Find the active export
        const activeExport = Array.from(this.activeExports.entries()).find(([id, export_]) => 
            export_.status === 'processing'
        );

        if (activeExport) {
            const [exportId] = activeExport;
            
            try {
                await this.makeApiRequest('cancel_export', { export_id: exportId });
                this.activeExports.delete(exportId);
                this.showNotification('Export cancelled', 'info');
            } catch (error) {
                console.error('Error cancelling export:', error);
                this.showNotification('Failed to cancel export', 'error');
            }
        }

        this.closeProgressModal();
    }

    /**
     * Quick export functionality
     */
    async quickExport(format, type = 'dashboard') {
        const config = {
            format: format,
            dateRange: '30',
            dataItems: this.getDefaultDataItems(type),
            deliveryMethod: 'download',
            includeCharts: true,
            includeRawData: false,
            filename: `${type}-${format}-${this.formatDate(new Date())}`
        };

        this.showProgressModal(config);

        try {
            const exportId = this.generateExportId();
            const result = await this.processExport(exportId, config);
            
            if (result.success) {
                this.handleExportSuccess(exportId, result);
            } else {
                this.handleExportError(exportId, result.error);
            }
        } catch (error) {
            this.handleExportError(null, error.message);
        }
    }

    /**
     * Get default data items for export type
     */
    getDefaultDataItems(type) {
        const defaults = {
            dashboard: ['key_metrics', 'performance_overview', 'conversion_funnel', 'revenue_data'],
            sales: ['revenue_data', 'conversion_funnel', 'product_performance', 'coupon_analytics'],
            customers: ['customer_segments', 'clv_analysis', 'retention_data'],
            ai: ['conversation_stats', 'ai_accuracy', 'user_satisfaction', 'learning_progress']
        };

        return defaults[type] || defaults.dashboard;
    }

    /**
     * Download generated file
     */
    downloadFile(url, filename) {
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    /**
     * Show notification
     */
    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `export-notification ${type}`;
        
        notification.innerHTML = `
            <div class="notification-icon">
                <span class="dashicons dashicons-${this.getNotificationIcon(type)}"></span>
            </div>
            <div class="notification-content">
                <div class="notification-message">${message}</div>
            </div>
            <button class="notification-close">
                <span class="dashicons dashicons-dismiss"></span>
            </button>
        `;

        // Add close functionality
        notification.querySelector('.notification-close').addEventListener('click', () => {
            notification.remove();
        });

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);

        this.notificationContainer.appendChild(notification);
    }

    /**
     * Get notification icon based on type
     */
    getNotificationIcon(type) {
        const icons = {
            success: 'yes-alt',
            error: 'dismiss',
            warning: 'warning',
            info: 'info'
        };
        return icons[type] || 'info';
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
     * Generate unique export ID
     */
    generateExportId() {
        return 'export_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    /**
     * Format date range for display
     */
    formatDateRange(config) {
        if (config.dateRange === 'custom') {
            return `${config.startDate} to ${config.endDate}`;
        } else {
            const ranges = {
                'today': 'Today',
                '7': 'Last 7 days',
                '30': 'Last 30 days',
                '90': 'Last 90 days',
                '365': 'Last year'
            };
            return ranges[config.dateRange] || config.dateRange;
        }
    }

    /**
     * Format date for filename
     */
    formatDate(date) {
        return date.toISOString().split('T')[0];
    }

    /**
     * Cleanup resources
     */
    destroy() {
        // Cancel active exports
        this.activeExports.forEach(async (exportData, exportId) => {
            if (exportData.status === 'processing') {
                try {
                    await this.makeApiRequest('cancel_export', { export_id: exportId });
                } catch (error) {
                    console.error('Error cancelling export during cleanup:', error);
                }
            }
        });

        // Remove modals
        if (this.exportModal) {
            this.exportModal.remove();
        }
        if (this.progressModal) {
            this.progressModal.remove();
        }
        if (this.notificationContainer) {
            this.notificationContainer.remove();
        }

        // Clear active exports
        this.activeExports.clear();
    }
}

// Initialize export manager when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    window.analyticsExportManager = new AnalyticsExportManager();
});

// Export for global access
window.AnalyticsExportManager = AnalyticsExportManager;