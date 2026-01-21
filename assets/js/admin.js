/**
 * Admin JavaScript for ConvertyBot Chatbot
 */

jQuery(document).ready(function($) {
    'use strict';
    
    /**
     * Setup Wizard functionality
     */
    if ($('.convertybot-setup').length) {
        initSetupWizard();
    }

    /**
     * Dashboard functionality
     */
    if ($('.convertybot-dashboard').length) {
        initDashboard();
    }

    /**
     * Configuration page functionality
     */
    if ($('.convertybot-config').length) {
        initConfiguration();
    }

    /**
     * Analytics page functionality
     */
    if ($('.convertybot-analytics').length) {
        initAnalytics();
    }

    /**
     * Coupon rules functionality
     */
    if ($('.convertybot-coupons').length) {
        initCouponRules();
    }
    
    /**
     * Initialize Setup Wizard
     */
    function initSetupWizard() {
        // API Connection Test
        $('#test-connection').on('click', function() {
            const button = $(this);
            const result = $('#connection-result');
            const apiUrl = $('#api_url').val();
            const apiKey = $('#api_key').val();
            
            if (!apiUrl || !apiKey) {
                showNotice(result, 'error', 'Please enter both API URL and API Key');
                return;
            }
            
            button.prop('disabled', true).text('Testing...');
            showNotice(result, 'info', 'Testing connection...');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'convertybot_test_connection',
                    nonce: convertyBotAdmin.nonce,
                    api_url: apiUrl,
                    api_key: apiKey
                },
                success: function(response) {
                    if (response.success) {
                        showNotice(result, 'success', response.data);
                        $('#next-step-2').prop('disabled', false);
                        
                        // Save settings
                        saveSettings({
                            api_url: apiUrl,
                            api_key: apiKey
                        });
                    } else {
                        showNotice(result, 'error', response.data);
                    }
                },
                error: function() {
                    showNotice(result, 'error', 'Connection failed. Please check your settings.');
                },
                complete: function() {
                    button.prop('disabled', false).text('Test Connection');
                }
            });
        });
        
        // ✅ FIX Bug 3: Design preview updates - enhanced for real-time color updates
        $('#background_color, #secondary_color, #accent_color').on('input change', function() {
            updateChatbotPreview();
        });
        $('#header_text, #button_text').on('input', function() {
            updateChatbotPreview();
        });

        // Navigation buttons
        $('#next-step-2').on('click', function() {
            // Save design settings before proceeding
            const formData = {
                background_color: $('#background_color').val(),
                secondary_color: $('#secondary_color').val(),
                accent_color: $('#accent_color').val(),
                header_text: $('#header_text').val(),
                button_text: $('#button_text').val()
            };

            saveSettings(formData, function() {
                window.location.href = getSetupUrl(3);
            });
        });
        
        // Note: next-step-3 no longer exists as we removed the API step
        
        // Product export
        $('#start-export').on('click', function() {
            startProductExport();
        });
        
        $('#skip-export').on('click', function() {
            window.location.href = getSetupUrl(4);
        });
    }
    
    /**
     * Initialize Dashboard
     */
    function initDashboard() {
        // Refresh status
        $('#refresh-status').on('click', function() {
            const button = $(this);
            button.prop('disabled', true).text('Refreshing...');
            
            // Check API status
            checkApiStatus();
            
            setTimeout(function() {
                button.prop('disabled', false).text('Refresh Status');
            }, 2000);
        });
        
        // Auto-refresh stats every 30 seconds
        setInterval(function() {
            refreshDashboardStats();
        }, 30000);
        
        // Initial API status check
        checkApiStatus();
    }
    
    /**
     * Initialize Configuration
     */
    function initConfiguration() {
        // Tab switching functionality
        $('.nav-tab').on('click', function(e) {
            e.preventDefault();
            
            const target = $(this).attr('href');
            
            // Update nav tabs
            $('.nav-tab').removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');
            
            // Update tab content
            $('.tab-content').removeClass('active');
            $(target).addClass('active');
        });
        
        // ✅ FIX Bug 3: Color picker changes - include accent_color
        $('#background_color, #secondary_color, #accent_color').on('change input', function() {
            updateConfigPreview();
        });
        
        // Text input changes
        $('#header_text, #button_text').on('input', function() {
            updateConfigPreview();
        });
        
        // Save settings form
        $('#config-form').on('submit', function(e) {
            e.preventDefault();
            saveConfigurationSettings();
        });
        
        // Add event handlers for toggle changes to provide immediate feedback
        $('#chatbot_enabled, #auto_open, #engagement_tracking, #show_cookie_consent, #sound_enabled, #show_timestamps, #show_typing_indicator, #conversation_persistence, #emoji_reactions, #show_online_status, #response_suggestions').on('change', function() {
            updateToggleStates();
        });
        
        // Test connection
        $('#test-api-connection').on('click', function() {
            testApiConnection();
        });
        
        // Initial preview update
        updateConfigPreview();
        
        // Initial toggle state update
        updateToggleStates();
    }
    
    /**
     * Initialize Analytics
     */
    function initAnalytics() {
        // Load charts
        loadAnalyticsCharts();
        
        // Date range filter
        $('#date-range').on('change', function() {
            const range = $(this).val();
            loadAnalyticsData(range);
        });
        
        // Export data
        $('#export-analytics').on('click', function() {
            exportAnalyticsData();
        });
        
        // Refresh data
        $('#refresh-analytics').on('click', function() {
            loadAnalyticsCharts();
        });
    }
    
    /**
     * Initialize Coupon Rules
     * ⚠️ ALL HANDLERS DISABLED - Now handled inline in coupons.php to prevent double execution
     */
    function initCouponRules() {
        // Add new rule
        // ⚠️ DISABLED - This handler is now in coupons.php inline
        // $('#add-coupon-rule').on('click', function() {
        //     showCouponRuleModal();
        // });

        // Edit rule
        // ⚠️ DISABLED - This handler is now in coupons.php inline to prevent double execution
        // $('.edit-rule').on('click', function() {
        //     const ruleId = $(this).data('rule-id');
        //     editCouponRule(ruleId);
        // });

        // Delete rule
        // ⚠️ DISABLED - This handler is now in coupons.php inline to prevent double alerts
        // $('.delete-rule').on('click', function() {
        //     const ruleId = $(this).data('rule-id');
        //     if (confirm('Are you sure you want to delete this rule?')) {
        //         deleteCouponRule(ruleId);
        //     }
        // });

        // Toggle rule status
        // ⚠️ DISABLED - This handler is now in coupons.php inline to prevent double execution
        // $('.toggle-rule-status').on('change', function() {
        //     const ruleId = $(this).data('rule-id');
        //     const isActive = $(this).is(':checked');
        //     toggleCouponRuleStatus(ruleId, isActive);
        // });
    }
    
    /**
     * Update chatbot preview
     */
    function updateChatbotPreview() {
        const backgroundColor = $('#background_color').val() || '#ffffff';
        const primaryColor = $('#secondary_color').val() || '#040404';
        const accentColor = $('#accent_color').val() || '#2a2a2a';
        const headerText = $('#header_text').val();
        const buttonText = $('#button_text').val();

        const preview = $('#chatbot-preview');
        const gradient = 'linear-gradient(135deg, ' + primaryColor + ' 0%, ' + accentColor + ' 100%)';

        // ✅ FIX: Update background on preview AND inner elements
        // Inner elements (.chatbot-body, .chatbot-footer) have their own white backgrounds
        preview.css('background-color', backgroundColor);
        preview.find('.chatbot-body').css('background-color', backgroundColor);
        preview.find('.chatbot-footer').css('background-color', backgroundColor);

        preview.find('.chatbot-header').css('background', gradient);
        preview.find('.chat-button').css('background', gradient);
        preview.find('.header-text').text(headerText);
        preview.find('.message-text').text(headerText);
        preview.find('.chat-button').text(buttonText);

        // Update CSS variables
        document.documentElement.style.setProperty('--preview-primary', primaryColor);
        document.documentElement.style.setProperty('--preview-accent', accentColor);
    }
    
    /**
     * Update configuration preview (for config page)
     */
    function updateConfigPreview() {
        const backgroundColor = $('#background_color').val() || '#ffffff';
        const primaryColor = $('#secondary_color').val() || '#040404';
        const accentColor = $('#accent_color').val() || '#2a2a2a';
        const headerText = $('#header_text').val();
        const buttonText = $('#button_text').val();

        if ($('#chatbot-preview').length) {
            const preview = $('#chatbot-preview');
            const gradient = 'linear-gradient(135deg, ' + primaryColor + ' 0%, ' + accentColor + ' 100%)';

            // ✅ FIX: Update background on preview AND inner elements
            // Inner elements (.chatbot-body, .chatbot-footer) have their own white backgrounds
            preview.css('background-color', backgroundColor);
            preview.find('.chatbot-body').css('background-color', backgroundColor);
            preview.find('.chatbot-footer').css('background-color', backgroundColor);

            // Update header with gradient and text
            preview.find('.chatbot-header').css('background', gradient);
            preview.find('.header-text').text(headerText);
            preview.find('.message-text').text(headerText);

            // Update button with gradient and text
            preview.find('.chat-button').css('background', gradient).text(buttonText);

            // Update CSS variables
            document.documentElement.style.setProperty('--preview-primary', primaryColor);
            document.documentElement.style.setProperty('--preview-accent', accentColor);
        }
    }
    
    /**
     * Start product export process
     */
    function startProductExport() {
        const button = $('#start-export');
        const progress = $('.export-progress');
        const progressFill = $('.progress-fill');
        const progressPercentage = $('#progress-percentage');
        const progressStatus = $('#progress-status');
        const result = $('.export-result');
        
        button.prop('disabled', true).text('Exporting...');
        progress.show();
        
        exportBatch(0);
        
        function exportBatch(offset) {
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'convertybot_export_products',
                    nonce: convertyBotAdmin.nonce,
                    offset: offset
                },
                success: function(response) {
                    if (response.success) {
                        const data = response.data;
                        
                        if (data.completed) {
                            progressFill.css('width', '100%');
                            progressPercentage.text('100%');
                            progressStatus.text('Export completed!');
                            showNotice(result, 'success', data.message);
                            
                            setTimeout(function() {
                                window.location.href = getSetupUrl(4);
                            }, 2000);
                        } else {
                            progressFill.css('width', data.progress + '%');
                            progressPercentage.text(data.progress + '%');
                            progressStatus.text(data.message);
                            exportBatch(data.offset);
                        }
                    } else {
                        showNotice(result, 'error', response.data);
                        button.prop('disabled', false).text('Retry Export');
                    }
                },
                error: function() {
                    showNotice(result, 'error', 'Export failed. Please try again.');
                    button.prop('disabled', false).text('Retry Export');
                }
            });
        }
    }
    
    /**
     * Check API status
     */
    function checkApiStatus() {
        const statusElement = $('#api-status');
        
        // Get current settings
        const apiUrl = $('input[name="api_url"]').val() || convertyBotAdmin.apiUrl;
        const apiKey = $('input[name="api_key"]').val() || convertyBotAdmin.apiKey;
        
        if (!apiUrl || !apiKey) {
            statusElement.html('<span class="status-value inactive">Not Configured</span>');
            return;
        }
        
        statusElement.html('<span class="status-checking">Checking...</span>');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_test_connection',
                nonce: convertyBotAdmin.nonce,
                api_url: apiUrl,
                api_key: apiKey
            },
            success: function(response) {
                if (response.success) {
                    statusElement.html('<span class="status-value active">Connected</span>');
                } else {
                    statusElement.html('<span class="status-value inactive">Error</span>');
                }
            },
            error: function() {
                statusElement.html('<span class="status-value inactive">Disconnected</span>');
            }
        });
    }
    
    /**
     * Save settings
     */
    function saveSettings(data, callback) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_save_settings',
                nonce: convertyBotAdmin.nonce,
                ...data
            },
            success: function(response) {
                if (response.success) {
                    if (callback) callback();
                } else {
                    alert('Failed to save settings: ' + response.data);
                }
            },
            error: function() {
                alert('Failed to save settings. Please try again.');
            }
        });
    }
    
    /**
     * Load analytics charts
     */
    function loadAnalyticsCharts() {
        if (typeof Chart === 'undefined') {
            console.warn('Chart.js not loaded');
            return;
        }
        
        // Sessions chart
        loadSessionsChart();
        
        // Conversions chart
        loadConversionsChart();
        
        // Performance metrics
        loadPerformanceMetrics();
    }
    
    function loadSessionsChart() {
        const ctx = document.getElementById('sessionsChart');
        if (!ctx) return;
        
        // Mock data - replace with actual AJAX call
        const data = {
            labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
            datasets: [{
                label: 'Chat Sessions',
                data: [12, 19, 3, 5, 2, 3, 9],
                backgroundColor: 'rgba(0, 124, 186, 0.2)',
                borderColor: 'rgba(0, 124, 186, 1)',
                borderWidth: 2,
                fill: true
            }]
        };
        
        new Chart(ctx, {
            type: 'line',
            data: data,
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }
    
    function loadConversionsChart() {
        const ctx = document.getElementById('conversionsChart');
        if (!ctx) return;
        
        // Mock data - replace with actual AJAX call
        const data = {
            labels: ['Products Viewed', 'Added to Cart', 'Purchased'],
            datasets: [{
                data: [300, 150, 45],
                backgroundColor: [
                    '#36A2EB',
                    '#FFCE56',
                    '#FF6384'
                ]
            }]
        };
        
        new Chart(ctx, {
            type: 'doughnut',
            data: data,
            options: {
                responsive: true
            }
        });
    }
    
    /**
     * Utility functions
     */
    function showNotice(container, type, message) {
        const noticeClass = 'notice-' + type;
        const notice = `<div class="notice ${noticeClass}"><p>${message}</p></div>`;
        container.html(notice).show();
    }
    
    function getSetupUrl(step) {
        return convertyBotAdmin.setupUrl + '&step=' + step;
    }
    
    function refreshDashboardStats() {
        // Refresh dashboard statistics
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_get_dashboard_stats',
                nonce: convertyBotAdmin.nonce
            },
            success: function(response) {
                if (response.success) {
                    updateDashboardStats(response.data);
                }
            }
        });
    }
    
    function updateDashboardStats(stats) {
        // Update stat cards
        $('.stat-card').each(function() {
            const statType = $(this).data('stat-type');
            if (stats[statType]) {
                $(this).find('h3').text(stats[statType]);
            }
        });
    }
    
    /**
     * Configuration page functions
     */
    function saveConfigurationSettings() {
        const formData = $('#config-form').serialize();
        const submitButton = $('#config-form input[type="submit"]');
        
        // Disable submit button during save
        submitButton.prop('disabled', true).val('Saving...');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData + '&action=convertybot_save_settings&nonce=' + convertyBotAdmin.nonce,
            success: function(response) {
                if (response.success) {
                    showNotice($('#config-result'), 'success', convertyBotAdmin.strings.settings_saved);
                    
                    // Update any status indicators based on saved settings
                    updateToggleStates();
                } else {
                    showNotice($('#config-result'), 'error', response.data);
                }
            },
            error: function() {
                showNotice($('#config-result'), 'error', 'Failed to save settings');
            },
            complete: function() {
                // Re-enable submit button
                submitButton.prop('disabled', false).val('Save Configuration');
            }
        });
    }
    
    /**
     * Update toggle states to reflect current values
     */
    function updateToggleStates() {
        // Update any status indicators if they exist
        const chatbotEnabled = $('#chatbot_enabled').is(':checked');
        
        // Update status message if it exists
        if ($('#chatbot-status-indicator').length) {
            $('#chatbot-status-indicator')
                .removeClass('status-enabled status-disabled')
                .addClass(chatbotEnabled ? 'status-enabled' : 'status-disabled')
                .text(chatbotEnabled ? 'Enabled' : 'Disabled');
        }
        
        // Log the current state for debugging
        console.log('AI Chatbot Toggle State:', {
            chatbot_enabled: chatbotEnabled,
            auto_open: $('#auto_open').is(':checked'),
            engagement_tracking: $('#engagement_tracking').is(':checked'),
            sound_enabled: $('#sound_enabled').is(':checked')
        });
    }
    
    function testApiConnection() {
        const apiUrl = $('input[name="api_url"]').val();
        const apiKey = $('input[name="api_key"]').val();
        const button = $('#test-api-connection');
        
        if (!apiKey) {
            showNotice($('#connection-test-result'), 'error', 'Please enter an API key');
            return;
        }
        
        button.prop('disabled', true).text('Testing...');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_test_connection',
                nonce: convertyBotAdmin.nonce,
                api_key: apiKey
            },
            success: function(response) {
                const resultElement = $('#connection-test-result');
                if (response.success) {
                    showNotice(resultElement, 'success', response.data);
                } else {
                    showNotice(resultElement, 'error', response.data);
                }
            },
            error: function() {
                showNotice($('#connection-test-result'), 'error', 'Connection test failed');
            },
            complete: function() {
                button.prop('disabled', false).text('Test Connection');
            }
        });
    }
    
    /**
     * Coupon rules functions
     */
    function showCouponRuleModal(ruleData = null) {
        // Create or show modal for adding/editing coupon rules
        const modal = $('#coupon-rule-modal');
        
        if (ruleData) {
            // Editing existing rule
            populateCouponRuleForm(ruleData);
        } else {
            // Adding new rule
            clearCouponRuleForm();
        }
        
        modal.show();
    }
    
    function editCouponRule(ruleId) {
        // Load rule data and show modal
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_get_coupon_rule',
                nonce: convertyBotAdmin.nonce,
                rule_id: ruleId
            },
            success: function(response) {
                if (response.success) {
                    showCouponRuleModal(response.data);
                }
            }
        });
    }
    
    function deleteCouponRule(ruleId) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_delete_coupon_rule',
                nonce: convertyBotAdmin.nonce,
                rule_id: ruleId
            },
            success: function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert('Failed to delete rule: ' + response.data);
                }
            }
        });
    }
    
    function toggleCouponRuleStatus(ruleId, isActive) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_toggle_coupon_rule',
                nonce: convertyBotAdmin.nonce,
                rule_id: ruleId,
                is_active: isActive ? 1 : 0
            },
            success: function(response) {
                if (!response.success) {
                    alert('Failed to update rule status: ' + response.data);
                    // Revert toggle
                    $(`input[data-rule-id="${ruleId}"]`).prop('checked', !isActive);
                }
            }
        });
    }
    
    /**
     * Clear and reset the coupon rule form
     */
    function clearCouponRuleForm() {
        // Reset the entire form to its initial state
        const form = $('#coupon-rule-form');
        if (form.length) {
            form[0].reset();
        }
        
        // Clear the hidden rule ID field
        $('#rule-id').val('');
        
        // Hide conditional target fields
        $('#target-products-field, #target-categories-field').hide();
        
        // Clear selected items preview areas
        const noSelectionText = 'No selection made';
        $('#selected-products-preview').html(`<div class="no-selection">${noSelectionText}</div>`);
        $('#selected-categories-preview').html(`<div class="no-selection">${noSelectionText}</div>`);
        
        // Clear target ID fields
        $('#target-ids, #target-category-ids').val('');
        
        // Reset any form validation states
        form.find('.error').removeClass('error');
        form.find('.is-invalid').removeClass('is-invalid');
        form.find('.invalid-feedback').remove();
        
        // Reset select fields to their default values
        $('#rule-type').val('cart_total');
        $('#discount-type').val('percentage');
        
        // Reset numeric fields to default values
        $('#usage-limit').val('1');
        $('#expiry-hours').val('24');
        $('#min-cart-amount').val('0');
        
        // Clear all condition fields
        $('#min-engagement-score, #min-time-spent, #min-clicks, #min-messages, #max-discount').val('');
    }
    
    /**
     * Populate the coupon rule form with existing data for editing
     */
    function populateCouponRuleForm(data) {
        if (!data) return;
        
        // Populate basic fields
        $('#rule-id').val(data.id || '');
        $('#rule-name').val(data.rule_name || '');
        $('#rule-type').val(data.rule_type || 'cart_total');
        $('#discount-type').val(data.discount_type || 'percentage');
        $('#discount-value').val(data.discount_value || '');
        $('#max-discount').val(data.max_discount || '');
        $('#min-cart-amount').val(data.min_cart_amount || '0');
        $('#usage-limit').val(data.usage_limit || '1');
        $('#expiry-hours').val(data.expiry_hours || '24');
        
        // Show/hide conditional fields based on rule type
        const ruleType = data.rule_type || 'cart_total';
        $('#target-products-field, #target-categories-field').hide();
        
        if (ruleType === 'product') {
            $('#target-products-field').show();
        } else if (ruleType === 'category') {
            $('#target-categories-field').show();
        }
        
        // Populate target IDs if available
        if (data.target_ids) {
            $('#target-ids, #target-category-ids').val(data.target_ids);
            
            // Update selected items preview
            const targetIds = data.target_ids.split(',').map(id => parseInt(id.trim())).filter(id => !isNaN(id));
            if (targetIds.length > 0) {
                if (ruleType === 'product') {
                    updateSelectedProductsPreview(targetIds);
                } else if (ruleType === 'category') {
                    updateSelectedCategoriesPreview(targetIds);
                }
            }
        }
        
        // Populate eligibility conditions
        // ✅ FIX: Read from direct fields first, fallback to legacy conditions JSON
        if (data.min_engagement_score !== undefined) {
            // New format: direct fields in database
            $('#min-engagement-score').val(data.min_engagement_score || '');
            $('#min-time-spent').val(data.min_time_spent || '');
            $('#min-clicks').val(data.min_clicks || '');
            $('#min-messages').val(data.min_messages || '');
        } else if (data.conditions) {
            // Legacy format: conditions JSON
            let conditions;
            try {
                conditions = typeof data.conditions === 'string' ? JSON.parse(data.conditions) : data.conditions;
            } catch (e) {
                console.warn('Failed to parse conditions JSON:', data.conditions);
                conditions = {};
            }

            $('#min-engagement-score').val(conditions.min_engagement_score || '');
            $('#min-time-spent').val(conditions.min_time_spent || '');
            $('#min-clicks').val(conditions.min_clicks || '');
            $('#min-messages').val(conditions.min_messages || '');
        }
    }
    
    /**
     * Update selected products preview with given product IDs
     */
    function updateSelectedProductsPreview(productIds) {
        if (!productIds || productIds.length === 0) {
            $('#selected-products-preview').html('<div class="no-selection">No products selected</div>');
            return;
        }
        
        // Show loading state
        $('#selected-products-preview').html('<div class="loading">Loading selected products...</div>');
        
        // This would ideally make an AJAX call to get product details
        // For now, just show the IDs as a simple preview
        const preview = productIds.map(id => `<div class="selected-item-simple">Product ID: ${id}</div>`).join('');
        $('#selected-products-preview').html(preview);
    }
    
    /**
     * Update selected categories preview with given category IDs
     */
    function updateSelectedCategoriesPreview(categoryIds) {
        if (!categoryIds || categoryIds.length === 0) {
            $('#selected-categories-preview').html('<div class="no-selection">No categories selected</div>');
            return;
        }
        
        // Show loading state
        $('#selected-categories-preview').html('<div class="loading">Loading selected categories...</div>');
        
        // This would ideally make an AJAX call to get category details
        // For now, just show the IDs as a simple preview
        const preview = categoryIds.map(id => `<div class="selected-item-simple">Category ID: ${id}</div>`).join('');
        $('#selected-categories-preview').html(preview);
    }
    
    /**
     * Form validation
     */
    function validateForm(formId) {
        let isValid = true;
        
        $(`#${formId} [required]`).each(function() {
            const field = $(this);
            const value = field.val().trim();
            
            if (!value) {
                field.addClass('error');
                isValid = false;
            } else {
                field.removeClass('error');
            }
        });
        
        return isValid;
    }
    
    /**
     * Add error styling for validation
     */
    $('<style>')
        .prop('type', 'text/css')
        .html(`
            .error {
                border-color: #dc3545 !important;
                box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25) !important;
            }
        `)
        .appendTo('head');
});