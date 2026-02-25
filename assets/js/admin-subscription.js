jQuery(document).ready(function($) {
    // Modern Modal Function
    function showModal(type, title, message, onClose) {
        var modal = $('#subscription-modal');
        var icon = modal.find('.modal-icon');
        var iconSpan = icon.find('.dashicons');

        // Set type (success or error)
        icon.removeClass('success error confirm').addClass(type);

        // Set icon
        if (type === 'success') {
            iconSpan.removeClass().addClass('dashicons dashicons-yes-alt');
        } else if (type === 'error') {
            iconSpan.removeClass().addClass('dashicons dashicons-warning');
        } else if (type === 'confirm') {
            iconSpan.removeClass().addClass('dashicons dashicons-info');
        }

        // Set content
        modal.find('.modal-title').text(title);
        modal.find('.modal-message').text(message);
        modal.find('.modal-plan-details').empty().hide();

        // Show/hide buttons based on type
        if (type === 'confirm') {
            modal.find('.modal-ok-btn').hide();
            modal.find('.modal-buttons').show();
        } else {
            modal.find('.modal-ok-btn').show();
            modal.find('.modal-buttons').hide();
        }

        // Show modal
        modal.addClass('show');

        // OK button handler (for success/error)
        modal.find('.modal-ok-btn').off('click').on('click', function() {
            modal.removeClass('show');
            if (onClose && typeof onClose === 'function') {
                onClose();
            }
        });

        // Close on overlay click
        modal.find('.modal-overlay').off('click').on('click', function() {
            modal.removeClass('show');
        });
    }

    // Confirmation Modal Function
    function showConfirmModal(title, message, planDetails, onConfirm, onCancel, isDanger) {
        var modal = $('#subscription-modal');
        var icon = modal.find('.modal-icon');
        var iconSpan = icon.find('.dashicons');

        // Set confirm type
        icon.removeClass('success error confirm').addClass('confirm');
        iconSpan.removeClass().addClass('dashicons dashicons-info');

        // Set content
        modal.find('.modal-title').text(title);
        modal.find('.modal-message').text(message);

        // Show plan details if provided
        var detailsContainer = modal.find('.modal-plan-details');
        if (planDetails) {
            var detailsHtml = '<div class="modal-plan-info">';
            if (planDetails.currentPlan) {
                detailsHtml += '<div class="plan-row"><span class="plan-label">' + convertyBotSubscription.strings.currentPlanLabel + '</span><span class="plan-value">' + planDetails.currentPlan + '</span></div>';
            }
            if (planDetails.newPlan) {
                detailsHtml += '<div class="plan-row"><span class="plan-label">' + convertyBotSubscription.strings.newPlanLabel + '</span><span class="plan-value">' + planDetails.newPlan + '</span></div>';
            }
            if (planDetails.billingPeriod) {
                detailsHtml += '<div class="plan-row"><span class="plan-label">' + convertyBotSubscription.strings.billingLabel + '</span><span class="plan-value">' + planDetails.billingPeriod + '</span></div>';
            }
            if (planDetails.price) {
                detailsHtml += '<div class="plan-row"><span class="plan-label">' + convertyBotSubscription.strings.priceLabel + '</span><span class="plan-value">' + planDetails.price + '</span></div>';
            }
            detailsHtml += '</div>';
            detailsContainer.html(detailsHtml).show();
        } else {
            detailsContainer.empty().hide();
        }

        // Show confirmation buttons, hide OK button
        modal.find('.modal-ok-btn').hide();
        modal.find('.modal-buttons').show();

        // Set danger style if downgrade
        var confirmBtn = modal.find('.modal-confirm-btn');
        if (isDanger) {
            confirmBtn.addClass('danger');
        } else {
            confirmBtn.removeClass('danger');
        }

        // Show modal
        modal.addClass('show');

        // Confirm button handler
        confirmBtn.off('click').on('click', function() {
            modal.removeClass('show');
            if (onConfirm && typeof onConfirm === 'function') {
                onConfirm();
            }
        });

        // Cancel button handler
        modal.find('.modal-cancel-btn').off('click').on('click', function() {
            modal.removeClass('show');
            if (onCancel && typeof onCancel === 'function') {
                onCancel();
            }
        });

        // Close on overlay click
        modal.find('.modal-overlay').off('click').on('click', function() {
            modal.removeClass('show');
            if (onCancel && typeof onCancel === 'function') {
                onCancel();
            }
        });
    }

    // Make functions available globally
    window.showSubscriptionModal = showModal;
    window.showConfirmModal = showConfirmModal;

    // Copy API Key
    $('#copy-api-key').on('click', function() {
        var apiKey = $('#api-key-field').val();

        // Modern clipboard API
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(apiKey).then(function() {
                var button = $('#copy-api-key');
                var originalText = button.html();

                button.html('<span class="dashicons dashicons-yes"></span> ' + convertyBotSubscription.strings.copied);
                button.css('background', '#00a32a');

                setTimeout(function() {
                    button.html(originalText);
                    button.css('background', '');
                }, 2000);
            }).catch(function(err) {
                showModal('error', convertyBotSubscription.strings.error, convertyBotSubscription.strings.failedToCopyApiKey);
            });
        } else {
            // Fallback for older browsers
            var tempInput = $('<input>');
            $('body').append(tempInput);
            tempInput.val(apiKey).select();
            document.execCommand('copy');
            tempInput.remove();

            var button = $('#copy-api-key');
            var originalText = button.html();

            button.html('<span class="dashicons dashicons-yes"></span> ' + convertyBotSubscription.strings.copied);
            button.css('background', '#00a32a');

            setTimeout(function() {
                button.html(originalText);
                button.css('background', '');
            }, 2000);
        }
    });

    // Save API URL & auto re-register
    $('#save-api-url').on('click', function() {
        var button = $(this);
        var result = $('#register-result');
        var newUrl = $('#api-url-field').val().replace(/\/+$/, '');

        if (!newUrl) {
            result.css('color', '#d63638').text('Please enter a valid API URL.');
            return;
        }

        button.prop('disabled', true).html('<span class="spinner is-active" style="float:none;margin:0;"></span> Saving...');
        result.css('color', '#2271b1').text('');

        // Step 1: Save the new API URL (uses admin nonce)
        $.ajax({
            url: convertyBotSubscription.ajaxUrl,
            method: 'POST',
            data: {
                action: 'convertybot_save_settings',
                nonce: convertyBotSubscription.adminNonce,
                api_url: newUrl
            },
            success: function(saveResp) {
                if (!saveResp.success) {
                    result.css('color', '#d63638').text('Failed to save URL: ' + (saveResp.data || 'Unknown error'));
                    button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & Re-register');
                    return;
                }

                // Step 2: Auto re-register with backend
                result.css('color', '#2271b1').text('URL saved. Re-registering with backend...');
                $.ajax({
                    url: convertyBotSubscription.ajaxUrl,
                    method: 'POST',
                    data: {
                        action: 'convertybot_register_shop',
                        nonce: convertyBotSubscription.adminNonce
                    },
                    success: function(regResp) {
                        if (regResp.success) {
                            result.css('color', '#00a32a').text('API URL saved & shop registered successfully!');
                            setTimeout(function() { window.location.reload(); }, 1500);
                        } else {
                            result.css('color', '#dba617').text('URL saved but registration failed: ' + (regResp.data || 'Backend unreachable. Check the URL.'));
                        }
                        button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & Re-register');
                    },
                    error: function() {
                        result.css('color', '#dba617').text('URL saved but could not reach backend for registration.');
                        button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & Re-register');
                    }
                });
            },
            error: function() {
                result.css('color', '#d63638').text('Failed to save settings.');
                button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & Re-register');
            }
        });
    });

    // Manage Subscription (Stripe Customer Portal)
    $('#manage-subscription').on('click', function() {
        var button = $(this);
        var buttonText = button.html();

        // Disable button and show loading state
        button.prop('disabled', true).html('<span class="spinner is-active" style="float:none;"></span> ' + convertyBotSubscription.strings.loading);

        // Call WordPress AJAX endpoint (which proxies to backend)
        $.ajax({
            url: convertyBotSubscription.ajaxUrl,
            method: 'POST',
            data: {
                action: 'convertybot_customer_portal',
                nonce: convertyBotSubscription.nonce
            },
            success: function(response) {
                if (response.success && response.data && response.data.portalUrl) {
                    // Redirect to Stripe Customer Portal
                    window.location.href = response.data.portalUrl;
                } else {
                    var errorMsg = (response.data && response.data.error) ? response.data.error : convertyBotSubscription.strings.failedToOpenPortal;
                    showModal('error', convertyBotSubscription.strings.error, errorMsg);
                    button.prop('disabled', false).html(buttonText);
                }
            },
            error: function(xhr) {
                var error = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : convertyBotSubscription.strings.unknownError;
                showModal('error', convertyBotSubscription.strings.error, error);
                button.prop('disabled', false).html(buttonText);
            }
        });
    });

    // Billing Period Toggle
    // Function to update plan buttons based on current selection
    function updatePlanButtons() {
        var isYearly = $('#billing-period-toggle').is(':checked');
        var selectedPeriod = isYearly ? 'yearly' : 'monthly';

        $('.plan-action-button').each(function() {
            var button = $(this);
            var cardTier = button.data('tier');
            var currentTier = button.data('current-tier');
            var currentPeriod = button.data('current-period') || 'monthly';

            // Check if this is the current plan (both tier AND billing period match)
            var isCurrentPlan = (cardTier === currentTier && selectedPeriod === currentPeriod);

            if (isCurrentPlan) {
                // This is the current plan
                button.prop('disabled', true)
                    .removeClass('button-primary')
                    .addClass('button-disabled');
                button.find('.dashicons').removeClass('dashicons-arrow-up-alt').addClass('dashicons-yes');
                button.find('.button-text').text(convertyBotSubscription.strings.currentPlan);
            } else {
                // This is an upgrade option
                button.prop('disabled', false)
                    .removeClass('button-disabled')
                    .addClass('button-primary');
                button.find('.dashicons').removeClass('dashicons-yes').addClass('dashicons-arrow-up-alt');
                button.find('.button-text').text(convertyBotSubscription.strings.upgradeNow);
            }
        });
    }

    // Update prices and buttons when billing period changes
    $('#billing-period-toggle').on('change', function() {
        var isYearly = $(this).is(':checked');

        $('.plan-price').each(function() {
            var priceEl = $(this);
            var monthlyPrice = priceEl.data('monthly');
            var yearlyPrice = priceEl.data('yearly');
            var period = priceEl.data('period');

            if (isYearly) {
                priceEl.find('.price').text(yearlyPrice);
                priceEl.find('.period').text(period === '14 days' || period === 'pricing' ? period : '/year');
                priceEl.find('.yearly-savings').fadeIn();
            } else {
                priceEl.find('.price').text(monthlyPrice);
                priceEl.find('.period').text(period);
                priceEl.find('.yearly-savings').fadeOut();
            }
        });

        // Update buttons after changing period
        updatePlanButtons();
    });

    // Initialize buttons on page load
    updatePlanButtons();

    // Tier names and prices for confirmation modal
    var tierInfo = {
        'free': { name: convertyBotSubscription.strings.freeTrial, monthlyPrice: '$0', yearlyPrice: '$0' },
        'starter': { name: convertyBotSubscription.strings.starter, monthlyPrice: '$49/month', yearlyPrice: '$490/year' },
        'professional': { name: convertyBotSubscription.strings.professional, monthlyPrice: '$149/month', yearlyPrice: '$1,490/year' },
        'enterprise': { name: convertyBotSubscription.strings.enterprise, monthlyPrice: 'Custom', yearlyPrice: 'Custom' }
    };

    var currentTier = convertyBotSubscription.currentTier;

    // Function to process upgrade after confirmation
    function processUpgrade(button, tier, billingPeriod, buttonText) {
        // Disable button and show loading state
        button.prop('disabled', true).html('<span class="spinner is-active" style="float:none;"></span> ' + convertyBotSubscription.strings.processing);

        // Call WordPress AJAX endpoint (which proxies to backend)
        $.ajax({
            url: convertyBotSubscription.ajaxUrl,
            method: 'POST',
            data: {
                action: 'convertybot_create_checkout',
                nonce: convertyBotSubscription.nonce,
                tier: tier,
                billingPeriod: billingPeriod
            },
            success: function(response) {
                if (response.success && response.data) {
                    if (response.data.upgraded) {
                        // Subscription updated directly (existing customer)
                        showModal(
                            'success',
                            convertyBotSubscription.strings.success,
                            convertyBotSubscription.strings.subscriptionUpdated,
                            function() {
                                window.location.reload();
                            }
                        );
                    } else if (response.data.checkoutUrl) {
                        // Redirect to Stripe checkout (new customer)
                        window.location.href = response.data.checkoutUrl;
                    } else {
                        var errorMsg = convertyBotSubscription.strings.unexpectedResponse;
                        showModal('error', convertyBotSubscription.strings.error, errorMsg);
                        button.prop('disabled', false).html(buttonText);
                    }
                } else {
                    var errorMsg = (response.data && response.data.error) ? response.data.error : convertyBotSubscription.strings.failedToProcessUpgrade;
                    showModal('error', convertyBotSubscription.strings.error, errorMsg);
                    button.prop('disabled', false).html(buttonText);
                }
            },
            error: function(xhr) {
                var error = convertyBotSubscription.strings.unknownError;

                if (xhr.responseJSON && xhr.responseJSON.error) {
                    error = xhr.responseJSON.error;
                } else if (xhr.responseText) {
                    error = xhr.responseText;
                } else if (xhr.status === 0) {
                    error = convertyBotSubscription.strings.cannotConnectToBackend;
                } else {
                    error = convertyBotSubscription.strings.httpError + ' ' + xhr.status + ': ' + xhr.statusText;
                }

                showModal(
                    'error',
                    convertyBotSubscription.strings.connectionError,
                    error + ' ' + convertyBotSubscription.strings.checkBrowserConsole
                );
                button.prop('disabled', false).html(buttonText);
            }
        });
    }

    // Upgrade Plan with Confirmation
    $('.upgrade-plan').on('click', function() {
        var button = $(this);
        var tier = button.data('tier');
        var buttonText = button.html();
        var billingPeriod = $('#billing-period-toggle').is(':checked') ? 'yearly' : 'monthly';

        // Get tier info for display
        var newTierInfo = tierInfo[tier] || { name: tier, monthlyPrice: '', yearlyPrice: '' };
        var currentTierInfo = tierInfo[currentTier] || { name: currentTier, monthlyPrice: '', yearlyPrice: '' };
        var newPrice = billingPeriod === 'yearly' ? newTierInfo.yearlyPrice : newTierInfo.monthlyPrice;
        var billingLabel = billingPeriod === 'yearly' ? convertyBotSubscription.strings.yearly : convertyBotSubscription.strings.monthly;

        // Determine if this is a downgrade
        var tierOrder = ['free', 'starter', 'professional', 'enterprise'];
        var currentIndex = tierOrder.indexOf(currentTier);
        var newIndex = tierOrder.indexOf(tier);
        var isDowngrade = newIndex < currentIndex;

        // Build confirmation message
        var confirmTitle, confirmMessage;
        if (isDowngrade) {
            confirmTitle = convertyBotSubscription.strings.confirmDowngrade;
            confirmMessage = convertyBotSubscription.strings.downgradeWarning;
        } else {
            confirmTitle = convertyBotSubscription.strings.confirmUpgrade;
            confirmMessage = convertyBotSubscription.strings.upgradeConfirmMessage;
        }

        // Show confirmation modal
        showConfirmModal(
            confirmTitle,
            confirmMessage,
            {
                currentPlan: currentTierInfo.name,
                newPlan: newTierInfo.name,
                billingPeriod: billingLabel,
                price: newPrice
            },
            function() {
                // On confirm - process the upgrade
                processUpgrade(button, tier, billingPeriod, buttonText);
            },
            function() {
                // On cancel - do nothing
            },
            isDowngrade // isDanger flag for styling
        );
    });
});
